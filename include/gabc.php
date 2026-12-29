<?php
/*
 * GABC files of the chants, as downloaded (download.php), exported every night (deploy/export.php)
 * and served by the API (api/index.php).
 *
 * The header lines are generated from the chant's metadata, never typed by contributors (issue #18):
 * the annotations are the same as on the rendered score (chant_img.php), so a downloaded file
 * looks like the score on the site (issues #13 and #16).
 */

require_once(__DIR__.'/txt.php');
require_once(__DIR__.'/gabc_spelling.php');
require_once(__DIR__.'/language.php');
require_once(__DIR__.'/first_word.php');

// Annotation of the usage, above the initial: "Ant.", "R. br."... ('' when the usage has none)
function gb_usage_annotation($c) {
	global $txt;
	$u = $txt['usage_s'][$c['office-part'] ?? ''] ?? '';
	return $u > '' ? $u.'.' : '';
}

// Annotation of the mode, with its differentia: "3 b.", "T. pereg.", "T. irreg.", "D." ('' without mode)
function gb_mode_annotation($c) {
	$mode = (string)($c['mode'] ?? '');
	$var = (string)($c['mode_var'] ?? '');
	if($mode === '' && $var === '') return '';
	if($mode == 'p') {
		$m = 'T. pereg.';
	} elseif($mode == 'i') {
		$m = 'T. irreg.';
	} elseif(in_array($mode, array('c', 'd', 'e'))) {
		$m = strtoupper($mode).($var > '' ? ' '.$var : '');
	} else {
		$m = $mode.($var > '' ? ' '.$var : '');
	}
	return rtrim($m, '.').'.';
}

// Content of the gabc column: a GABC string, or a list of ['gabc', ...] and ['tex', ...] elements.
// Returns array('string' or 'list' or null, the elements as a list of array(type, content)).
function gb_chant_content($c) {
	$content = json_decode($c['gabc'] ?? '');
	if(is_string($content)) {
		return array('string', $content > '' ? array(array('gabc', $content)) : array());
	}
	if(is_array($content)) {
		$elements = array();
		foreach($content as $e) {
			if(is_array($e) && count($e) >= 2 && in_array($e[0], array('gabc', 'tex'), true) && is_string($e[1])) {
				$elements[] = array($e[0], $e[1]);
			}
		}
		return array('list', $elements);
	}
	return array(null, array());
}

// The GABC elements of a chant, without the TeX ones
function gb_chant_gabcs($c) {
	$gabcs = array();
	foreach(gb_chant_content($c)[1] as $e) {
		if($e[0] == 'gabc') $gabcs[] = $e[1];
	}
	return $gabcs;
}

// Kind of a chant stored as a list (mgabc), for /feature/mgabc:
//   'standard': one TeX element with only the usual settings (linepunctummorashift, clivisalignment), then one GABC
//   'settings': one TeX element with only gregoriotex settings (spaces, last line, custos…), then one GABC
//   'parts':    several GABC elements, with at most gregoriotex settings between them
//   'text':     TeX elements with text (rubrics, verses…)
// null for a chant stored as a GABC string.
function gb_mgabc_kind($c) {
	list($type, $elements) = gb_chant_content($c);
	if($type !== 'list') return null;
	$standard = array('\\grechangedim{linepunctummorashift}{-0.02 cm}{scalable}', '\\gresetclivisalignment{never}');
	$kinds = array_column($elements, 0);
	$only_standard = $only_settings = true;
	foreach($elements as $e) {
		if($e[0] != 'tex') continue;
		foreach(preg_split('/(?=\\\\gre)/', $e[1], -1, PREG_SPLIT_NO_EMPTY) as $cmd) {
			$cmd = trim($cmd);
			if($cmd === '') continue;
			if(!in_array($cmd, $standard, true)) $only_standard = false;
			if(!preg_match('/^\\\\(grechangedim|gresetclivisalignment|gresetlastline|gresetcustosalteration|grechangestyle|gresetinitiallines|grechangecount|greseteolhyphen|gresetunbreakablesyllablenotes|gresetannotationvalign)\b/', $cmd)) $only_settings = false;
		}
	}
	if(!$only_settings) return 'text';
	$counts = array_count_values($kinds);
	if(($counts['gabc'] ?? 0) == 1 && ($counts['tex'] ?? 0) == 1 && $kinds[0] == 'tex') {
		return $only_standard ? 'standard' : 'settings';
	}
	return 'parts';
}

// The scores with neumes (NABC) have a pipe in their notes; the site renders them with one NABC line
function gb_has_nabc($gabc) {
	return strpos($gabc, '|') !== false;
}

// Text of the "book" header: "Liber usualis, 1961, p. 12 & Graduale romanum, 1974, p. 3"
// $chant_sources: rows of chant_sources (source, page); $sources: include/sources.php
function gb_book_header($chant_sources, $sources) {
	$labels = array();
	foreach($chant_sources as $s) {
		$src = $sources[$s['source']] ?? null;
		if(!$src) continue;
		$labels[] = $src['title'].', '.$src['year'].', p. '.$s['page'];
	}
	return implode(' & ', $labels);
}

// Header lines of a GABC file, as a list of array(name, value).
// $gabc is the score the headers are for (nabc-lines depends on it).
function gb_gabc_headers($c, $chant_sources, $sources, $gabc = '') {
	global $txt;
	$headers = array();
	$headers[] = array('name', $c['incipit']);
	if(($c['office-part'] ?? '') > '' && isset($txt['usage'][$c['office-part']])) {
		$headers[] = array('office-part', $txt['usage'][$c['office-part']]);
	}
	if(($c['mode'] ?? '') > '') {
		$headers[] = array('mode', $c['mode']);
	}
	if(($c['mode_var'] ?? '') > '') {
		$headers[] = array('mode-differentia', $c['mode_var']);
	}
	// The annotations are typeset instead of the mode when they are present (GregorioTeX)
	foreach(array(gb_usage_annotation($c), gb_mode_annotation($c)) as $a) {
		if($a > '') $headers[] = array('annotation', $a);
	}
	$book = gb_book_header($chant_sources, $sources);
	if($book > '') $headers[] = array('book', $book);
	if(($c['transcriber'] ?? '') > '') $headers[] = array('transcriber', $c['transcriber']);
	if(($c['commentary'] ?? '') > '') $headers[] = array('commentary', $c['commentary']);
	if(gb_has_nabc($gabc)) $headers[] = array('nabc-lines', '1');
	return $headers;
}

// A header value on one line, without the characters that would end it
function gb_header_value($v) {
	return trim(preg_replace('/\s*[\r\n]+\s*/', ' ', (string)$v));
}

// Options of the GABC download (download.php?...&options=j,lig, /api/chants/{id}/gabc?options=j,lig).
// Each option has a label and a function that changes the score (the part after %%) and returns it;
// two options of the same 'group' can't be chosen together; 'latin' => true: only applied to the chants in Latin
// (language 'la' only).
// The spelling options (I/J, U/V, ligatures, accents) are in include/gabc_spelling.php.
// 'present' => function($gabc): only offered on the chant page when it returns true for the score
// (the neumes for nonabc, the forced heights for noheights).
// To add one: $GB_GABC_OPTIONS['name'] = array('label' => '...', 'apply' => function($gabc, $c) { return $gabc; });
$GB_GABC_OPTIONS = gb_spelling_options();
$GB_GABC_OPTIONS['nonabc'] = array('present' => 'gb_has_nabc', 'group' => 'nabc', 'label' => 'Without the neumes (square notes only)', 'apply' => fn($g, $c) => gb_gabc_nonabc($g));
$GB_GABC_OPTIONS['noheights'] = array('present' => 'gb_has_forced_heights', 'group' => 'rhythm', 'label' => 'Let gregorio place the episemata (without [oh:h], [uh:l], [ll:1]…)', 'apply' => fn($g, $c) => gb_gabc_noheights($g));
$GB_GABC_OPTIONS['norhythm'] = array('present' => 'gb_has_rhythmic_signs', 'group' => 'rhythm', 'label' => 'Without the rhythmic signs (Vatican edition: no dots or episemata)', 'apply' => fn($g, $c) => gb_gabc_norhythm($g));
// Style of the first word, on the first GABC element only: without any of them, the one of the chant (gb_gabc_file).
// The last ones, so that the letters changed by the other options get it.
foreach(GB_FIRST_WORD_STYLES as $style => $label) {
	$label = 'First word: '.($style == 'solesmes' ? $label : lcfirst(str_replace('First word ', '', $label))); // "First word: in capitals"
	$GB_GABC_OPTIONS['firstword-'.($style == '' ? 'none' : $style)] = array('group' => 'firstword', 'label' => $label, 'style' => $style,
		'apply' => fn($g, $c) => gb_first_word_gabc($g, $style, $c['initial'] ?? 1, gb_chant_is_latin($c)));
}
unset($style, $label);

// Groups of options, in the order of the forms, with the name of their "as is" choice
const GB_GABC_OPTION_GROUPS = array('ij' => 'I/J', 'uv' => 'U/V', 'lig' => 'Æ/AE', 'accents' => 'Accents', 'nabc' => 'Neumes', 'rhythm' => 'Rhythmic signs', 'firstword' => 'First word');
const GB_GABC_SPELLING_GROUPS = array('ij', 'uv', 'lig', 'accents');

/*
 * The options saved by a user on /account (gregobase_users.gabc_options), as gb_parse_gabc_options returns them;
 * an option that no longer exists is left out.
 */
function gb_user_gabc_options($u) {
	global $GB_GABC_OPTIONS;
	$names = array_filter(explode(',', (string)($u['gabc_options'] ?? '')), fn($n) => isset($GB_GABC_OPTIONS[$n]));
	return gb_parse_gabc_options(implode(',', $names)) ?: array();
}

/*
 * The score without the rhythmic signs of Solesmes, as in the Vatican edition: in the GABC notes
 * (not in their NABC snippets, after "|"), the punctum mora (. .0 .1), the vertical episema (' '0 '1),
 * the horizontal episema (_ and its suffixes _0 to _5) and the forced heights of gb_gabc_noheights go.
 * What is between [ ] ([alt:…], [nv:…], /[0.5], [ob:1;6.0mm]…) is kept, except the forced heights.
 */
function gb_gabc_norhythm($gabc) {
	$out = '';
	foreach(gb_spelling_split(gb_gabc_noheights($gabc)) as $p) {
		$s = $p[1];
		if($p[0] == 'raw' && $s > '' && $s[0] == '(') {
			$closed = substr($s, -1) == ')';
			$snippets = explode('|', substr($s, 1, $closed ? -1 : null));
			foreach($snippets as $i => $sn) {
				if($i % 2 == 0) $snippets[$i] = gb_gabc_strip_outside_brackets($sn, "/_[0-5]*|'[01]?|\\.[01]?/");
			}
			$s = '('.implode('|', $snippets).($closed ? ')' : '');
		}
		$out .= $s;
	}
	return $out;
}

function gb_has_rhythmic_signs($gabc) {
	return gb_gabc_norhythm($gabc) !== $gabc;
}

// Removes the matches of $regex in $notes, but not between [ and ]
function gb_gabc_strip_outside_brackets($notes, $regex) {
	$out = '';
	foreach(preg_split('/(\[[^\]]*\]?)/', $notes, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
		$out .= $i % 2 ? $part : preg_replace($regex, '', $part);
	}
	return $out;
}

/*
 * The <select> of each group of options, for a form: all the options, or only those of $offered
 * (group => array(name => label), the options a chant page offers); $selected: names of the preselected options.
 */
function gb_gabc_options_selects($selected = array(), $offered = null) {
	global $GB_GABC_OPTIONS;
	$on_chant = $offered !== null;
	if($offered === null) {
		$offered = array();
		foreach($GB_GABC_OPTIONS as $name => $o) {
			if(isset($o['group'])) $offered[$o['group']][$name] = $o['label'];
		}
	}
	$out = '';
	foreach($offered as $group => $options) {
		$name = GB_GABC_OPTION_GROUPS[$group] ?? $group;
		$out .= '<select name="options[]" aria-label="'.h($name).'">'."\n";
		// On the page of a chant, the style of its first word is preselected
		if($group != 'firstword' || !$on_chant) $out .= '<option value="">'.h($name).': '.($group == 'firstword' ? 'as on the score' : 'as is').'</option>'."\n";
		foreach($options as $name => $label) {
			$out .= '<option value="'.h($name).'"'.(in_array($name, $selected, true) ? ' selected="selected"' : '').'>'.h($label).'</option>'."\n";
		}
		$out .= '</select>'.(isset($options['firstword-solesmes']) ? ' '.gb_first_word_help_html() : '')."<br />\n";
	}
	return $out;
}

/*
 * The forced heights that gregorio would otherwise choose itself (discussed on
 * https://gregobase.discourse.group/t/overriding-default-positioning/27), in the notes only:
 *   [oh:h] [uh:l] [oh:m] [oh:h+2mm] [oh:{] … [oh:}] [oh}] …  height of the horizontal episema, alone or over a range
 *   [hl:0] [hl:1] [ll:0] [ll:1]  space kept for a ledger line between a note and its episema
 * The episema itself (_), the side of the signs (_0, '1, .0…) and the ledger lines drawn ([oll:…], [ull:…]) are kept.
 */
const GB_FORCED_HEIGHTS = '/\[[ou]h(?::[^\]]*|[{}])?\]|\[[hl]l:[01]\]/';

function gb_has_forced_heights($gabc) {
	foreach(gb_spelling_split($gabc) as $p) {
		if($p[0] == 'raw' && $p[1] > '' && $p[1][0] == '(' && preg_match(GB_FORCED_HEIGHTS, $p[1])) return true;
	}
	return false;
}

function gb_gabc_noheights($gabc) {
	$out = '';
	foreach(gb_spelling_split($gabc) as $p) {
		$s = $p[1];
		if($p[0] == 'raw' && $s > '' && $s[0] == '(') $s = preg_replace(GB_FORCED_HEIGHTS, '', $s);
		$out .= $s;
	}
	return $out;
}

/*
 * The score without its neumes (NABC): in the notes, the GABC and NABC snippets alternate
 * after each "|" ("(fg|vi|h|pu)" → "(fgh)", with one NABC line as the site renders them),
 * and a "nabc-lines" header typed before a %% line of the score goes too.
 * The text, the comments, <v>…</v> and <alt>…</alt> are kept as they are.
 */
function gb_gabc_nonabc($gabc) {
	$out = '';
	foreach(gb_spelling_split($gabc) as $n => $p) {
		$s = $p[1];
		if($p[0] == 'raw' && $s > '' && $s[0] == '(') {
			$closed = substr($s, -1) == ')';
			$snippets = explode('|', substr($s, 1, $closed ? -1 : null));
			$gabc_snippets = array();
			foreach($snippets as $i => $sn) {
				if($i % 2 == 0) $gabc_snippets[] = $sn;
			}
			$s = '('.implode('', $gabc_snippets).($closed ? ')' : '');
		} elseif($n == 0 && $p[0] == 'raw' && preg_match('/^%%[ \t]*\r?$/m', $s)) {
			$s = preg_replace('/^[ \t]*nabc-lines[ \t]*:[^\r\n]*\r?\n/mi', '', $s);
		}
		$out .= $s;
	}
	return $out;
}

/*
 * Parse an "options" parameter: "a,b", or a list of them (options[]=a&options[]=b, from a form;
 * empty values are skipped). Returns the option names in the order they are applied,
 * or false if one is unknown or two are of the same group.
 */
function gb_parse_gabc_options($param) {
	global $GB_GABC_OPTIONS;
	$names = array();
	foreach(is_array($param) ? $param : array($param) as $p) {
		if(!is_string($p)) return false;
		foreach(explode(',', $p) as $n) {
			$n = trim($n);
			if($n === '') continue;
			if(!isset($GB_GABC_OPTIONS[$n])) return false;
			$names[$n] = true;
		}
	}
	$groups = array();
	foreach(array_keys($names) as $n) {
		$g = $GB_GABC_OPTIONS[$n]['group'] ?? null;
		if($g === null) continue;
		if(isset($groups[$g])) return false;
		$groups[$g] = true;
	}
	return array_values(array_filter(array_keys($GB_GABC_OPTIONS), fn($n) => isset($names[$n])));
}

/*
 * The GABC file of a chant, or null if there is none.
 *   $elem: number of the GABC element (from 1) of a chant stored as a list; null: the only one
 *   $firstverse: without gabc_verses (the "1st verse only" download)
 *   $options: names of options of $GB_GABC_OPTIONS (gb_parse_gabc_options), applied in this order
 * The verses (gabc_verses) follow the last GABC element (issue #20).
 */
function gb_gabc_file($c, $chant_sources, $sources, $elem = null, $firstverse = false, $options = array(), $url = null) {
	global $GB_GABC_OPTIONS;
	if(!empty($c['copyrighted'])) return null;
	$gabcs = gb_chant_gabcs($c);
	if(!$gabcs) return null;
	if($elem === null) {
		if(count($gabcs) > 1) return null;
		$elem = 1;
	}
	if($elem < 1 || $elem > count($gabcs)) return null;
	$gabc = $gabcs[$elem - 1];
	if($elem == count($gabcs) && !$firstverse && ($c['gabc_verses'] ?? '') > '') {
		$gabc .= "\n".$c['gabc_verses'];
	}
	$skipped = array();
	// The style of the first word: the one of the chant, unless an option gives another one
	if(intval($c['initial'] ?? 1) == 0) $options = array_map(fn($o) => in_array($GB_GABC_OPTIONS[$o]['style'] ?? '', GB_FIRST_WORD_WITH_INITIAL, true) ? 'firstword-none' : $o, $options);
	if($elem > 1) {
		$options = array_values(array_filter($options, fn($o) => !isset($GB_GABC_OPTIONS[$o]['style'])));
	} elseif(!array_filter($options, fn($o) => isset($GB_GABC_OPTIONS[$o]['style']))) {
		$first_word = gb_first_word_value($c['first_word'] ?? '', $c['initial'] ?? 1);
	}
	foreach($options as $o) {
		if(!empty($GB_GABC_OPTIONS[$o]['latin']) && !gb_chant_is_latin($c)) {
			$skipped[] = $o;
			continue;
		}
		$gabc = ($GB_GABC_OPTIONS[$o]['apply'])($gabc, $c);
	}
	if(isset($first_word)) $gabc = gb_first_word_gabc($gabc, $first_word, $c['initial'] ?? 1, gb_chant_is_latin($c));
	$out = '';
	if($url) $out .= '% '.$url."\n";
	if($options) {
		$applied = array_diff($options, $skipped);
		$out .= '% options: '.($applied ? implode(', ', $applied) : 'none');
		if($skipped) $out .= ' (not applied to a text in '.gb_languages_label(gb_chant_languages($c)).': '.implode(', ', $skipped).')';
		$out .= "\n";
	}
	foreach(gb_gabc_headers($c, $chant_sources, $sources, $gabc) as $hd) {
		$out .= $hd[0].': '.gb_header_value($hd[1]).";\n";
	}
	$out .= "%%\n".rtrim($gabc)."\n";
	return $out;
}

// ASCII file name of a chant, without spaces or dots: usage--incipit--version, words joined by $sep (_ or -)
function gb_chant_filename($c, $sep = '_') {
	$parts = array();
	foreach(array($c['office-part'] ?? '', $c['incipit'] ?? '', $c['version'] ?? '') as $p) {
		$p = gb_ascii_words($p, $sep);
		if($p > '') $parts[] = $p;
	}
	return $parts ? implode('--', $parts) : 'chant'.$sep.intval($c['id']);
}

function gb_ascii_words($s, $sep = '_') {
	$s = strtr((string)$s, array('Æ' => 'AE', 'æ' => 'ae', 'Œ' => 'OE', 'œ' => 'oe', 'ß' => 'ss'));
	if(function_exists('transliterator_transliterate')) {
		$t = transliterator_transliterate('Any-Latin; Latin-ASCII', $s);
		if($t !== false) $s = $t;
	} else {
		setlocale(LC_CTYPE, 'C.UTF-8');
		$t = @iconv('UTF-8', 'ASCII//TRANSLIT', $s);
		if($t !== false) $s = $t;
	}
	$s = strtolower($s);
	$s = preg_replace('/[^a-z0-9]+/', ' ', $s);
	return str_replace(' ', $sep, trim($s));
}

// Rows of chant_sources of a chant (source, page, sequence, extent)
function gb_chant_sources($id) {
	return db_all('SELECT * FROM '.db('chant_sources').' WHERE chant_id = ? ORDER BY source, sequence', [intval($id)]);
}
