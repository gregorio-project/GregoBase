<?php
/*
 * Rendering of the scores: GABC -> gregorio -> LuaLaTeX -> PDF, PNG, SVG and EPS in scores/.
 *
 * Used by deploy/render-worker.php, which renders the scores of the queue (include/render_queue.php)
 * in the background, and by chant_img.php when no worker runs (development, older installations).
 *
 * Security (see "Security of score rendering" in README.md): each rendering happens in its own
 * private directory outside the web root, removed afterwards; TeX runs without shell escape, with
 * kpathsea restrictions, include/tex_sandbox.lua and GB_TEX_WRAPPER (bubblewrap); every command
 * is stopped after GB_RENDER_TIMEOUT seconds.
 * The files of a score are only replaced once the new PDF exists: a rendering that fails keeps
 * the previous images.
 */

require_once(__DIR__.'/gabc.php');
require_once(__DIR__.'/gregorio.php');

if(!defined('GB_RENDER_TIMEOUT')) define('GB_RENDER_TIMEOUT', 120);

// State of the rendering in progress
$GB_RENDER = array('id' => 0, 'dir' => null, 'log' => array(), 'gregorio_version' => null);

/*
 * Renders a chant (row of gregobase_chants).
 * Returns array('ok' => bool, 'gregorio_version' => string|null, 'log' => list of lines, 'gregorio_errors' => bool):
 * ok is false when the main score couldn't be rendered (its former files are then kept);
 * the log has the errors and the messages of gregorio and LuaLaTeX; gregorio_errors is true when
 * gregorio reported errors (after a syntax error, the rest of the score is missing).
 */
function gb_render_chant($c) {
	global $GB_RENDER;
	$GB_RENDER = array('id' => intval($c['id']), 'dir' => null, 'log' => array(), 'gregorio_version' => null, 'gregorio_errors' => false);
	try {
		$ok = false;
		$tex = mgabc2tex($c);
		if($tex) {
			$ok = makeimgfiles($c['id'], $tex);
		}
		if($c['gabc_verses'] || $c['tex_verses']) {
			$tex = mgabc2tex($c, True);
			if($tex) {
				makeimgfiles($c['id'], $tex, '.1verse');
			}
		}
	} catch(RuntimeException $e) {
		render_error($e->getMessage());
		$ok = false;
	} finally {
		if($GB_RENDER['dir']) remove_workdir($GB_RENDER['dir']);
		$GB_RENDER['dir'] = null;
	}
	return array('ok' => $ok, 'gregorio_version' => $GB_RENDER['gregorio_version'], 'log' => $GB_RENDER['log'],
		'gregorio_errors' => $GB_RENDER['gregorio_errors'], 'gregorio_log' => $GB_RENDER['gregorio_log'] ?? array());
}

/*
 * Checks a chant with gregorio only (no TeX, no new images): the GABC is turned into TeX as for a
 * rendering, and the messages of gregorio are collected.
 * Returns array('gregorio_version' => string|null, 'errors' => bool, 'log' => list of lines).
 */
function gb_check_chant($c) {
	global $GB_RENDER;
	$GB_RENDER = array('id' => intval($c['id']), 'dir' => null, 'log' => array(), 'gregorio_version' => null, 'gregorio_errors' => false);
	try {
		mgabc2tex($c);
		if($c['gabc_verses'] || $c['tex_verses']) {
			mgabc2tex($c, True);
		}
	} catch(RuntimeException $e) {
		render_error($e->getMessage());
	} finally {
		if($GB_RENDER['dir']) remove_workdir($GB_RENDER['dir']);
		$GB_RENDER['dir'] = null;
	}
	// No TeX here: the log only has the messages of gregorio (and failures such as a missing .gtex)
	return array('gregorio_version' => $GB_RENDER['gregorio_version'], 'errors' => $GB_RENDER['gregorio_errors'],
		'log' => array_values(array_diff($GB_RENDER['log'], array('gregorio:'))));
}

// The private directory of the rendering in progress
function workdir() {
	global $GB_RENDER;
	if($GB_RENDER['dir'] === null) {
		$base = defined('GB_TEX_TMPDIR') ? GB_TEX_TMPDIR : sys_get_temp_dir();
		$dir = $base.'/gregobase-'.bin2hex(random_bytes(8));
		if(!mkdir($dir, 0700)) throw new RuntimeException('Cannot create a working directory');
		$GB_RENDER['dir'] = realpath($dir);
	}
	return $GB_RENDER['dir'];
}

function remove_workdir($dir) {
	foreach(scandir($dir) ?: array() as $f) {
		if($f == '.' || $f == '..') continue;
		if(is_dir($dir.'/'.$f) && !is_link($dir.'/'.$f)) {
			remove_workdir($dir.'/'.$f);
		} else {
			@unlink($dir.'/'.$f);
		}
	}
	@rmdir($dir);
}

function mkstemp($suffix) {
	$dir = workdir();
	for($count = 0; $count < 100; ++$count) {
		$randomFile = $dir.'/'.bin2hex(random_bytes(6)).$suffix;
		if( !($fd = @fopen($randomFile, "x+")) )
			continue;
		return array($fd,$randomFile);
	}
	throw new RuntimeException('Cannot create a temporary file');
}

// Run a command of the TeX toolchain in the working directory, with restrictions:
// no shell escape, no writing outside the working directory (kpathsea "paranoid" mode for output),
// no reading of hidden files and, for lualatex, the Lua restrictions of include/tex_sandbox.lua.
// Reading is only "restricted" (openin_any=r), not "paranoid": the paranoid mode refuses the absolute
// paths that luaotfload uses for its own data files (ScriptExtensions.txt), and LuaLaTeX can't start.
// The site's files are hidden from TeX's \input by GB_TEX_WRAPPER (bubblewrap), see README.md.
function tex_exec($cmd, &$out = null, $log_failure = true) {
	$dir = workdir();
	chdir($dir);
	$env = 'shell_escape=f openin_any=r openout_any=p TEXMFOUTPUT='.escapeshellarg($dir)
		.' GB_SANDBOX_SITE='.escapeshellarg(dirname(__DIR__))
		.' GB_SANDBOX_TEMP='.escapeshellarg($dir)
		.' GB_SANDBOX_LUA='.escapeshellarg(__DIR__.'/tex_sandbox.lua');
	$wrapper = defined('GB_TEX_WRAPPER') ? GB_TEX_WRAPPER.' ' : '';
	return run_cmd('env '.$env.' '.$wrapper.$cmd, $out, $log_failure, strtok($cmd, ' '));
}

// Run a command (stopped after GB_RENDER_TIMEOUT seconds); on failure, write the command,
// its exit code and the end of its output to the error log and to the log of the rendering.
// $label: name of the command in the log shown on the chant page (the server's log has the whole command)
function run_cmd($cmd, &$out = null, $log_failure = true, $label = null) {
	global $GB_RENDER;
	$label = $label ?? strtok($cmd, ' ');
	$out = array();
	$status = 0;
	exec('timeout -k 10 '.intval(GB_RENDER_TIMEOUT).' '.$cmd.' < /dev/null 2>&1', $out, $status);
	$GB_RENDER['timed_out'] = ($status == 124 || $status == 137);
	if($GB_RENDER['timed_out']) {
		render_error('stopped after '.intval(GB_RENDER_TIMEOUT).' seconds: '.$cmd, array(), $label.' stopped after '.intval(GB_RENDER_TIMEOUT).' seconds');
	} elseif($status != 0 && $log_failure) {
		render_error('exit code '.$status.' for: '.$cmd, array_slice($out, -15), $label.' failed (exit code '.$status.')');
	}
	return $status == 0;
}

function gb_timed_out() {
	global $GB_RENDER;
	return !empty($GB_RENDER['timed_out']);
}

// An error: in the server's error log, and in the log of the rendering ($short instead of $message there)
function render_error($message, $lines = array(), $short = null) {
	global $GB_RENDER;
	error_log('GregoBase rendering of chant '.intval($GB_RENDER['id']).': '.$message
		.($lines ? "\n  | ".implode("\n  | ", $lines) : ''));
	render_log($short ?? $message, $lines);
}

// The log shown to contributors on the chant page: paths of the server replaced
function render_log($message, $lines = array()) {
	global $GB_RENDER;
	$paths = array_filter(array($GB_RENDER['dir'] ? $GB_RENDER['dir'].'/' : '', dirname(__DIR__).'/'));
	foreach(array_merge(array($message), $lines) as $l) {
		$GB_RENDER['log'][] = str_replace($paths, '', (string)$l);
	}
}

// Errors of a LuaLaTeX log (lines starting with "!" and the two following ones), for the error log
function tex_log_errors($log, $tail_if_none = true) {
	$lines = is_readable($log) ? file($log, FILE_IGNORE_NEW_LINES) : false;
	if(!$lines) return array();
	$errors = array();
	foreach($lines as $i => $l) {
		if(substr($l, 0, 1) == '!' || strpos($l, 'GregoBase:') !== false) {
			$errors = array_merge($errors, array_slice($lines, $i, 3));
		}
	}
	return array_slice($errors ?: ($tail_if_none ? array_slice($lines, -15) : array()), 0, 30);
}

// The characters that no font had (LuaTeX writes "Missing character: There is no X (U+XXXX) in font F!"
// in the log), each once, as "X (U+XXXX) in F1, F2": the font says where the character was asked for
// (the text, or one of the fonts of gregorio)
function tex_log_missing_chars($log) {
	$chars = array();
	foreach(file($log, FILE_IGNORE_NEW_LINES) ?: array() as $l) {
		if(preg_match('/^Missing character: There is no (.+?) \((U\+[0-9A-F]+)\) in font (.*?)!?$/', $l, $m)) {
			// "LibertinusSerif:mode=node;", "[lmroman10-regular]:+tlig;", "greciliae": the name only
			$font = preg_match('/^\[([^\]]*)\]/', $m[3], $b) ? $b[1] : strtok($m[3], ':');
			$font = preg_replace('/\.(otf|ttf|ttc)$/i', '', basename(trim((string)$font, '"')));
			// A character asked for while no font is selected (e.g. a measure in gregoriotex) prints
			// nothing at all, not an empty box: nothing to report
			if($font === 'nullfont') continue;
			$chars[$m[2]]['char'] = $m[1].' ('.$m[2].')';
			if($font > '') $chars[$m[2]]['fonts'][$font] = true;
		}
	}
	$list = array();
	foreach($chars as $c) {
		$list[] = $c['char'].(empty($c['fonts']) ? '' : ' in '.implode(', ', array_keys($c['fonts'])));
	}
	return array_slice($list, 0, 30);
}

function gregorio($s) {
	global $GB_RENDER;
	$f = mkstemp('.gabc');
	fwrite($f[0],"nabc-lines: 1;\n%%\n".$s);
	fclose($f[0]);
	tex_exec('gregorio '.escapeshellarg(basename($f[1])), $out, false);
	// Errors and warnings of gregorio (a syntax error stops the reading of the score there)
	$messages = array_values(array_filter($out, function($l) { return trim($l) !== ''; }));
	if($messages) {
		render_log('gregorio:', array_slice($messages, 0, 30));
		$GB_RENDER['gregorio_log'] = array_merge($GB_RENDER['gregorio_log'] ?? array(), array_slice($messages, 0, 30));
	}
	foreach($messages as $l) {
		if(stripos($l, 'error') !== false) $GB_RENDER['gregorio_errors'] = true;
	}
	unlink($f[1]);
	$gf = substr($f[1],0,-5).'.gtex';
	if(!is_file($gf)) {
		$GB_RENDER['gregorio_errors'] = true;
		render_error('gregorio produced no .gtex file');
		return '';
	}
	$tex = file_get_contents($gf);
	unlink($gf);
	# First line of the .gtex file: "% File generated by gregorio X.Y.Z"
	if(preg_match('/^% File generated by gregorio (\S+)/', $tex, $m)) {
		$GB_RENDER['gregorio_version'] = $m[1];
	}
	$tex = substr($tex,0,-12)."\n\\relax\n";

	return $tex;
}

// Text of a chant that TeX will typeset (GABC, verses, commentary), to look for the scripts it uses
// (the gabc column is JSON, where the characters may be written as \uXXXX)
function gb_chant_text($c) {
	$text = array();
	$gabc = (string)($c['gabc'] ?? '');
	gb_collect_strings(json_decode($gabc) ?? $gabc, $text);
	foreach(array('gabc_verses', 'tex_verses', 'commentary') as $k) $text[] = (string)($c[$k] ?? '');
	return implode("\n", $text);
}

function gb_collect_strings($v, &$text) {
	if(is_array($v)) {
		foreach($v as $x) gb_collect_strings($x, $text);
	} elseif(is_string($v)) {
		$text[] = $v;
	}
}

// Fonts for the characters that Libertinus Serif doesn't have (it covers Latin, Vietnamese, Greek,
// Cyrillic and Hebrew): a luaotfload fallback, only for the chants that need it, since loading a
// CJK font takes time. The Noto CJK fonts come from the fonts-noto-cjk package (deploy/install.sh).
// The Han characters are drawn in the way of the chant's language: Japanese, Korean, or traditional
// Chinese otherwise (the Chinese chants of GregoBase use traditional characters).
function gb_font_fallbacks($c) {
	$fonts = array();
	$text = gb_chant_text($c);
	// Han, kana, bopomofo, hangul, CJK punctuation and full-width forms
	if(preg_match('/[\x{2E80}-\x{2FDF}\x{3000}-\x{30FF}\x{3100}-\x{31FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}\x{F900}-\x{FAFF}\x{FE30}-\x{FE4F}\x{FF00}-\x{FFEF}\x{20000}-\x{3134F}]/u', $text)) {
		$langs = gb_chant_languages($c);
		$variant = in_array('ja', $langs, true) ? 'JP' : (in_array('ko', $langs, true) ? 'KR' : 'TC');
		$fonts[] = 'Noto Serif CJK '.$variant.':mode=node;';
	}
	return $fonts;
}

// \setmainfont, with the fallback fonts the chant needs
function gb_main_font_tex($c) {
	$fonts = gb_font_fallbacks($c);
	if(!$fonts) return '\\setmainfont{Libertinus Serif}';
	$list = implode(', ', array_map(function($f) { return "'".$f."'"; }, $fonts));
	return '\\directlua{luaotfload.add_fallback(\'gbfallback\', {'.$list.'})}'."\n"
		.'\\setmainfont{Libertinus Serif}[RawFeature={fallback=gbfallback}]';
}

/*
 * The verses that follow the first one in a rendering: array(gabc_verses, tex_verses), each '' when left out.
 * The TeX verses are the text of the verses noted in gabc_verses, when a chant has both: the full rendering has
 * the noted verses, the "1st verse only" one the TeX verses. Without gabc_verses, the TeX verses are only in the
 * full rendering.
 */
function gb_render_verses($c, $firstverse = false) {
	$gabc_verses = (string)($c['gabc_verses'] ?? '');
	$tex_verses = (string)($c['tex_verses'] ?? '');
	if($gabc_verses > '') return $firstverse ? array('', $tex_verses) : array($gabc_verses, '');
	return $firstverse ? array('', '') : array('', $tex_verses);
}

function mgabc2tex($c, $firstverse = False) {
	$c['initial'] = in_array((string)$c['initial'], array('0','1','2'), true) ? $c['initial'] : 1;
	# Style of the first word, only for the first GABC element: the next ones are verses or other parts
	$style = gb_first_word_effective(gb_chant_gabcs($c)[0] ?? '', $c['first_word'] ?? '', $c['initial']);
	$latin = gb_chant_is_latin($c);
	$first_word = gb_first_word_tex($style, $latin);
	if($style == 'letter') {
		$first_gabc = fn($gabc) => gb_first_word_gabc($gabc, $style, $c['initial'], $latin);
	} else {
		# œ́ is two characters (combining accent), and gregorio would only give the style to the first one
		$first_gabc = fn($gabc) => $first_word[1] > '' ? strtr($gabc, array("œ\u{301}" => "<sp>'oe</sp>")) : $gabc;
	}
	$first = true;
	#
	#  Document header
	#
	$tex = '% !TEX TS-program = lualatex
% !TEX encoding = UTF-8

\documentclass[12pt]{article}
\usepackage{geometry}
\geometry{paperwidth=16cm,paperheight=575cm}
\usepackage{gregoriotex}
\usepackage{fullpage}
\usepackage{multicol}
\usepackage{paracol}
\usepackage{Tabbing}
\usepackage{longtable}
\usepackage[savepos]{zref}

\let\grelocalleftbox\localleftbox
\let\grelocalrightbox\localrightbox

\usepackage[latin]{babel}

\usepackage{fontspec}
\defaultfontfeatures{Ligatures=TeX}
'.gb_main_font_tex($c).'
'.$first_word[0].'

\pagestyle{empty}
\begin{document}
% No " nor ~ in the Lua code: babel (latin) makes them active in the document
\directlua{dofile(os.getenv(\'GB_SANDBOX_LUA\'))}
\newcommand{\red}[1]{\textcolor{red}{#1}}
\newcommand{\black}[1]{\textcolor{black}{#1}}
\setlength{\parindent}{0pt}
\gresetbracerendering{font}
';

	if($c['initial'] == 1) $tex .= '\grechangestyle{initial}{\fontsize{38}{38}\selectfont}{}
';
	if($c['initial'] == 2) $tex .= '\grechangestyle{initial}{\fontsize{120}{120}\selectfont}{}
\grechangedim{initialraise}{1.2mm}{scalable}
';
	# Same annotations as in the downloaded GABC files (include/gabc.php)
	foreach(array(gb_usage_annotation($c), gb_mode_annotation($c)) as $a) {
		if($a > '') $tex .= '\\greannotation{\\small \\textbf{'.$a."}}\n";
	}
	if($c['commentary']) {
		if(strpos($c['gabc'], '|') === false) {
			$tex .= '\grecommentary{{\small \emph{'.$c['commentary']."}}}\n";
		} else {
			$tex .= '\grecommentary[1em]{{\small \emph{'.$c['commentary']."}}}\n";
		}
	}
	#
	# Parsing gabc
	#
	$g = json_decode($c['gabc'] ?? '');
	if($c['initial'] != 1) $tex .= "\\gresetinitiallines{".$c['initial']."}\n";
	list($gabc_verses, $tex_verses) = gb_render_verses($c, $firstverse);
	if(is_array($g)) {
		# Chant stored as a list: all its elements, the verses after the last GABC element (issue #20)
		$last = -1;
		foreach($g as $k => $l) if(is_array($l) && ($l[0] ?? '') == 'gabc') $last = $k;
		foreach($g as $k => $l) {
			if(!is_array($l) || !isset($l[1])) continue;
			if($l[0] == 'gabc') {
				$score = gregorio(($first ? $first_gabc($l[1]) : $l[1]).(($k == $last && $gabc_verses) ? "\n".$gabc_verses : ''));
				$tex .= $first ? $first_word[1].$score.$first_word[2] : $score;
				$first = false;
			} elseif($l[0] == 'tex') {
				$tex .= "\\vspace{10pt}\n".$l[1]."\\par\n";
			}
		}
	} else {
		$tex .= $first_word[1].gregorio($first_gabc((string)$g).($gabc_verses ? "\n".$gabc_verses : ''));
	}
	if($tex_verses) {
		$tex .= "\\vspace{10pt}\n".$tex_verses."\\par\n";
	}
	#
	#  Document footer
	#
	$tex .= '
\end{document}
';
	return $tex;
}

// Recent mutool versions give the SVG size without unit (px) where older ones used pt,
// which makes the scores 25% smaller in the browser: put the pt back.
function svg_pt_units($file) {
	$svg = @file_get_contents($file);
	if($svg === false) return;
	$svg = preg_replace_callback('/<svg\b[^>]*>/', function($m) {
		return preg_replace('/\b(width|height)="([0-9.]+)"/', '$1="$2pt"', $m[0]);
	}, $svg, 1);
	file_put_contents($file, $svg);
}

// Renders $tex; the files go to scores/ only if the PDF could be made. Returns false otherwise.
function makeimgfiles($id, $tex, $suffix = '') {
	$path = dirname(__DIR__).'/scores/';
	$id = intval($id);
	$f = mkstemp('.tex');
	fwrite($f[0],$tex);
	fclose($f[0]);
	$tf = escapeshellarg(basename($f[1]));
	$texpdf = substr($f[1],0,-4).'.pdf';
	# LuaLaTeX exits with an error code as soon as a score has a TeX error, even if the PDF is fine:
	# only a missing PDF is a failure
	# A second run for the variable line height, unless the first one had to be stopped
	if(tex_exec('lualatex --no-shell-escape --nosocket --interaction=nonstopmode '.$tf, $out, false) || !gb_timed_out()) {
		tex_exec('lualatex --no-shell-escape --nosocket --interaction=nonstopmode '.$tf, $out, false);
	}
	$log = substr($f[1],0,-4).'.log';
	$errors = is_file($log) ? tex_log_errors($log, false) : array();
	if(!is_file($texpdf)) {
		render_error('LuaLaTeX produced no PDF'.($suffix ? ' ('.$suffix.')' : ''),
			gb_timed_out() ? array() : (is_file($log) ? tex_log_errors($log) : array_slice($out, -15)));
		return false;
	}
	if($errors) render_log('LuaLaTeX'.($suffix ? ' ('.$suffix.')' : '').':', $errors);
	$missing = is_file($log) ? tex_log_missing_chars($log) : array();
	if($missing) {
		render_log('Characters missing from the fonts (shown as empty boxes)'.($suffix ? ' ('.$suffix.')' : '').':',
			$missing);
	}
	# The new files are made in the working directory, then moved to scores/
	$out_dir = workdir().'/out';
	if(!is_dir($out_dir)) mkdir($out_dir, 0700);
	$o = $out_dir.'/'.$id.$suffix;
	$pdf = escapeshellarg($o.'.pdf');
	if(!run_cmd('pdfcrop '.escapeshellarg($texpdf).' '.$pdf)) return false;
	$files = array('pdf/'.$id.$suffix.'.pdf' => $o.'.pdf');
	if(run_cmd('mutool draw -F png -r 300 -o '.escapeshellarg($o.'.300.png').' '.$pdf)) $files['png/'.$id.$suffix.'.png'] = $o.'.300.png';
	if(run_cmd('mutool draw -F png -r 100 -o '.escapeshellarg($o.'.png').' '.$pdf)) $files[$id.$suffix.'.png'] = $o.'.png';
	# Recent mutool versions append the page number to SVG file names: name the page explicitly
	$svg_ok = run_cmd('mutool draw -F svg -o '.escapeshellarg($o.'.%d.svg').' '.$pdf.' 1') && is_file($o.'.1.svg');
	if($svg_ok) {
		svg_pt_units($o.'.1.svg');
		$files['svg/'.$id.$suffix.'.svg'] = $o.'.1.svg';
	} else {
		render_error('no SVG file written');
	}
	if(run_cmd('gs -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=eps2write -dCompatibilityLevel=1.3 -dEmbedAllFonts=true -dSubsetFonts=true -sOutputFile='.escapeshellarg($o.'.eps').' '.$pdf)) {
		$files['eps/'.$id.$suffix.'.eps'] = $o.'.eps';
	}
	foreach($files as $dest => $src) {
		@chmod($src, 0666);
		// rename() copies when the working directory is on another file system
		if(!@rename($src, $path.$dest)) render_error('cannot write scores/'.$dest);
	}
	return $svg_ok;
}
