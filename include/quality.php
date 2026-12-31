<?php
/*
 * Data quality: the rules the scores should follow, each with its check (/data-quality).
 *
 * The rules are defined here, by name (gb_quality_checks()): adding, changing or removing one needs no migration.
 * Saving a score runs the checks of the score (gb_chant_save): a score that fails some is saved all the same, and
 * the contributor is told. An editor can also refresh a check, or all of them, on the whole base: the worker
 * deploy/quality-worker.php (service gregobase-quality@<site>, with the lowest priority) then checks the scores
 * a slice at a time. In the foreground: php deploy/quality.php.
 *
 * gregobase_quality has a row for each check a score fails; gregobase_quality_checks the time of the last
 * refresh of each check, and the version of its rule then (deploy/schema/011-quality.sql).
 *
 * An editor can mark the failure of a rule by a score as acceptable ('chant' checks only): it is no longer listed
 * nor counted, until the score is changed, which cancels all these marks (gb_chant_save).
 */

require_once(__DIR__.'/gabc.php');
require_once(__DIR__.'/txt.php');
require_once(__DIR__.'/template.php');
require_once(__DIR__.'/language.php');
require_once(__DIR__.'/first_word.php');

/*
 * The checks, by name (in the address /data-quality/<name>). Each has a title and a description of its rule, and:
 *   'chant'   function of a row of gregobase_chants giving the problems found (short texts, none when the score
 *             passes): run when a score is saved and by a refresh, its results are kept in gregobase_quality;
 *   or 'failing' function giving the failing scores, chant id => detail, for a check whose state is kept
 *             elsewhere, with optionally 'refresh', function of a row run on each score by a refresh;
 *   'details' function giving the HTML of the list of the failing scores, in place of the plain list with their
 *             detail (/data-quality/<name>);
 *   'page'    another page with more details, if any;
 *   'version' of the rule: to increase when it changes, so that the results of the former rule show as outdated;
 *   'disabled' true to set the rule aside without removing it: it is then left out everywhere, as if it were
 *             removed (a refresh of all the checks deletes its results).
 */
function gb_quality_checks() {
	return array_filter(gb_quality_all_checks(), function($check) { return empty($check['disabled']); });
}

// All the checks, the disabled ones included
function gb_quality_all_checks() {
	return array(
		'reported' => array(
			'title' => 'Problems reported',
			'description' => 'No problem reported by a user on the page of the score is waiting to be fixed.',
			'failing' => 'gb_quality_reported',
			'page' => 'pleasefix',
			'version' => 1,
		),
		'gregorio' => array(
			'title' => 'gregorio errors',
			'description' => 'gregorio reads the GABC without errors, and the last rendering didn\'t fail. Checked by each rendering; a refresh checks the scores not checked yet with the installed version of gregorio (after an upgrade: long).',
			'failing' => 'gb_quality_gregorio',
			'refresh' => 'gb_quality_refresh_gregorio',
			'details' => 'gb_quality_gregorio_details',
			'version' => 1,
		),
		'clef' => array(
			'title' => 'Clef',
			'description' => 'Each GABC element starts with a clef, inside the parentheses: (c4), not c4().',
			'chant' => 'gb_quality_clef',
			'version' => 1,
		),
		'alterations' => array(
			'title' => 'Flats and naturals',
			'description' => 'Flats (x) and naturals (y) are only on a B or an E, at any octave: with the c4 or f2 clef, on b, e, i or l; c3: c, g, j or n; c2: e, h or l; f3: d, g or k. A natural is also allowed on a C or an F after a sharp (#) on that note earlier in the score.',
			'chant' => 'gb_quality_alterations',
			'version' => 1,
		),
		'usage' => array(
			'title' => 'Usage',
			'description' => 'Every score has a usage (office part: antiphon, introit…), one of the list.',
			'chant' => 'gb_quality_usage',
			'version' => 1,
		),
		'mode' => array(
			'title' => 'Mode',
			'description' => 'An alleluia, antiphon, communion, gradual, hymn, introit, offertory, responsory, sequence or tract has a mode. In these and in the short responsories, the piece ends on a note of its mode, 1 to 8: D or A in modes 1 and 2, E, A or B in 3 and 4, F or C in 5 and 6, G in 7 and 8. A responsory, often transposed, may also end on C in 7 and 8, and, when it has a B flat, on G in 1 and 2; on A in 3 and 4, only with a B flat, and never on B. The end is the last note, or, for a piece with verses, the last one before the first verse, psalm or EUOUAE; a hymn ends with its refrain, or its Amen.',
			'chant' => 'gb_quality_mode',
			'version' => 1,
		),
		'incipit-ascii' => array(
			'title' => 'Incipit in ASCII',
			'description' => 'The incipit of a score in Latin has only ASCII letters, digits, spaces, dots, hyphens, slashes and asterisks: no accents, ligatures (æ, œ), nor other punctuation (, ; !). A dot is for "..." or an abbreviation ("Amen a. d. vobis", "Ps.", "T.P."), not for the end of a sentence ("Venite adoremus."). Anything is allowed inside parentheses (an author, a book), even other parentheses.',
			'chant' => 'gb_quality_incipit_ascii',
			'version' => 2,
		),
		'first-word' => array(
			'title' => 'Capitals of the first word',
			'description' => 'The first word of a score is in lower case, except its first letter, a capital: Dóminus, not DOminus, DÓMINUS nor dóminus. The capitals or small capitals it has in the books are given by the field "First word" of the edit form. When several words are sung on the first notes, only the first letter of each may be a capital.',
			'chant' => 'gb_quality_first_word',
			'version' => 1,
		),
		'tags' => array(
			'title' => 'Tags',
			'description' => 'Each tag opened in the text of the GABC is closed, <i>…</i>, and the tags are nested, not interlaced: <i><c>…</c></i>, not <i><c>…</i></c>. They are in the text, not in the notes, except <nlba>. <clear> has no closing tag.',
			'chant' => 'gb_quality_tags',
			'version' => 1,
		),
		'sources' => array(
			'title' => 'Sequence and extent in the sources',
			'description' => 'In each source of a score, the sequence (its order on the page) and the extent (its number of pages) are whole numbers from 1 up, and no other score has the same sequence on the same page of the same source, unless both have the same incipit up to its first punctuation mark or parenthesis: "Haec dies... Dextera" and "Haec dies... Lapidem", "Te Deum" and "Te Deum (tonus monasticus)".',
			'chant' => 'gb_quality_sources',
			'version' => 3,
		),
		'euouae' => array(
			'title' => 'EUOUAE',
			'description' => 'When the last section between two double bars (::) has EUOUAE for its text (any case, with or without dots or commas), it is between <eu> and </eu>.',
			'chant' => 'gb_quality_euouae',
			'version' => 1,
			// Most of the scores fail it: set aside for now
			'disabled' => true,
		),
	);
}

// ---------------------------------------------------------------- the rules

// Tokens of the notes of a GABC, in order: array('clef', 'c4') or array('note', pitch, alteration),
// the alteration being '' or x (flat), y (natural) or # (sharp). Only what is inside the parentheses, without
// the headers, the comments, <v> and <alt>, the brackets ([alt:…], [ob:…]…) and the neumes (NABC, after |).
function gb_gabc_note_tokens($gabc) {
	if(preg_match('/(?:^|\n)%%[ \t\r]*(?:\n|$)/', $gabc, $m, PREG_OFFSET_CAPTURE)) $gabc = substr($gabc, $m[0][1] + strlen($m[0][0]));
	$gabc = preg_replace('/(?:^|(?<=\n))%[^\n]*/', '', $gabc);
	$tokens = array();
	preg_match_all('#<v>.*?</v>|<alt>.*?</alt>|\(([^()]*)\)#s', $gabc, $groups, PREG_SET_ORDER);
	foreach($groups as $g) {
		if(!isset($g[1])) continue;
		$notes = preg_replace('/\[[^\]]*\]/', '', $g[1]);
		$parts = explode('|', $notes);
		$notes = implode('', array_filter($parts, function($i) { return $i % 2 == 0; }, ARRAY_FILTER_USE_KEY));
		preg_match_all('/(?<![a-zA-Z])([cf])b?([1-5])|([a-np])([xy#]?)|([A-NP])/', $notes, $ts, PREG_SET_ORDER);
		foreach($ts as $t) {
			if(($t[1] ?? '') !== '') $tokens[] = array('clef', $t[1].$t[2]);
			elseif(($t[3] ?? '') !== '') $tokens[] = array('note', $t[3], $t[4] ?? '');
			else $tokens[] = array('note', strtolower($t[5]), '');
		}
	}
	return $tokens;
}

// Name of a pitch letter (a…p) under a clef (c4, f3…): C, D, E, F, G, A or B
function gb_gabc_pitch_name($clef, $pitch) {
	$line = ord('dfhjl'[intval($clef[1]) - 1]) - ord('a'); // pitch of the line of the clef
	$base = $clef[0] == 'c' ? 0 : 3;
	return 'CDEFGAB'[(($base + ord($pitch) - ord('a') - $line) % 7 + 7) % 7];
}

// The GABC elements of a score, by their number among all its elements (from 1, GABC and TeX, as on the edit form)
function gb_quality_gabcs($c) {
	$gabcs = array();
	foreach(gb_chant_content($c)[1] as $k => $e) {
		if($e[0] == 'gabc') $gabcs[$k + 1] = $e[1];
	}
	return $gabcs;
}

// Prefix of a problem found in GABC element $k of a score
function gb_quality_element($k, $c) {
	return count(gb_chant_content($c)[1]) > 1 ? 'element '.$k.': ' : '';
}

function gb_quality_clef($c) {
	$problems = array();
	foreach(gb_quality_gabcs($c) as $k => $gabc) {
		$tokens = gb_gabc_note_tokens($gabc);
		if(!$tokens || $tokens[0][0] == 'clef') continue;
		$problems[] = gb_quality_element($k, $c).(preg_match('/^\s*(?:%[^\n]*\n\s*)*([cf]b?[1-5])\s*\(/', $gabc, $m)
			? 'the clef '.$m[1].' is outside the parentheses: '.$m[1].'()' : 'no clef before the first note');
	}
	return $problems;
}

function gb_quality_alterations($c) {
	$gabcs = gb_quality_gabcs($c);
	// The verses go on with the clef of the last element
	if($gabcs && ($c['gabc_verses'] ?? '') > '') $gabcs[array_key_last($gabcs)] .= "\n".$c['gabc_verses'];
	$found = array();
	$sharps = array(); // C, F: a sharp on that note was met, at any octave: a natural may cancel it
	foreach($gabcs as $k => $gabc) {
		$clef = null;
		foreach(gb_gabc_note_tokens($gabc) as $t) {
			if($t[0] == 'clef') {
				$clef = $t[1];
			} elseif($clef && $t[2] == '#') {
				$sharps[gb_gabc_pitch_name($clef, $t[1])] = true;
			} elseif($clef && ($t[2] == 'x' || $t[2] == 'y') && !in_array($name = gb_gabc_pitch_name($clef, $t[1]), array('B', 'E'))
					&& !($t[2] == 'y' && isset($sharps[$name]) && ($name == 'C' || $name == 'F'))) {
				$p = gb_quality_element($k, $c).$clef.': '.$t[1].$t[2].' ('.$name.($t[2] == 'x' ? '♭' : '♮').')';
				$found[$p] = ($found[$p] ?? 0) + 1;
			}
		}
	}
	$problems = array();
	foreach($found as $p => $times) $problems[] = $p.($times > 1 ? ' ×'.$times : '');
	return $problems;
}

function gb_quality_usage($c) {
	global $txt;
	$u = (string)($c['office-part'] ?? '');
	if($u === '') return array('no usage');
	return isset($txt['usage'][$u]) ? array() : array('unknown usage "'.$u.'"');
}

// Usages whose scores all have a mode
const GB_MODE_USAGES = array('al', 'an', 'co', 'gr', 'hy', 'in', 'of', 're', 'se', 'tr');
// Usages whose scores may have none (short responsories), but end on a note of their mode when they have one
const GB_MODE_OPTIONAL_USAGES = array('rb');
// Usages with verses, after which the first part is sung again: it is the one that ends on a note of the mode
const GB_MODE_REFRAIN_USAGES = array('al', 'an', 'co', 'gr', 'in', 'of', 'rb', 're');
// Last notes of the modes: the final, then the other ones accepted. The scores of modes 1 to 8 end on them
const GB_MODE_FINALS = array(
	1 => array('D', 'A'), 2 => array('D', 'A'),
	3 => array('E', 'A', 'B'), 4 => array('E', 'A', 'B'),
	5 => array('F', 'C'), 6 => array('F', 'C'),
	7 => array('G'), 8 => array('G'),
);
// The same for the responsories, often transposed a fourth or a fifth higher for the sake of their mobile notes. With "b",
// only when the refrain has a B flat: without it, the intervals above that note aren't those of the mode
const GB_MODE_FINALS_RESPONSORY = array(
	1 => array('D', 'A', 'Gb'), 2 => array('D', 'A', 'Gb'),
	3 => array('E', 'Ab'), 4 => array('E', 'Ab'),
	5 => array('F', 'C'), 6 => array('F', 'C'),
	7 => array('G', 'C'), 8 => array('G', 'C'),
);

function gb_quality_mode($c) {
	$usage = (string)($c['office-part'] ?? '');
	$mode = (string)($c['mode'] ?? '');
	if($mode === '') return in_array($usage, GB_MODE_USAGES, true) ? array('no mode') : array();
	if(!isset(GB_MODE_FINALS[$mode]) || !in_array($usage, array_merge(GB_MODE_USAGES, GB_MODE_OPTIONAL_USAGES), true)) return array();
	list($last, $flat) = gb_gabc_last_note(gb_gabc_mode_part($c));
	$finals = $usage == 're' ? GB_MODE_FINALS_RESPONSORY[$mode] : GB_MODE_FINALS[$mode];
	if($last === null || in_array($last, $finals, true) || ($flat && in_array($last.'b', $finals, true))) return array();
	return array('mode '.$mode.', but ends on '.$last);
}

// The groups of notes (gb_gabc_note_groups) of a score up to the note that ends it in its mode
function gb_gabc_mode_part($c) {
	$groups = array();
	foreach(gb_quality_gabcs($c) as $gabc) $groups = array_merge($groups, gb_gabc_note_groups($gabc));
	if(in_array($c['office-part'], GB_MODE_REFRAIN_USAGES, true)) {
		return in_array($c['office-part'], array('an', 'of'), true) && gb_gabc_is_through_composed($groups) ? $groups : gb_gabc_refrain($groups);
	}
	// The verses go on with the clef of the last element
	$groups = array_merge($groups, gb_gabc_note_groups((string)($c['gabc_verses'] ?? '')));
	return $c['office-part'] == 'tr' ? $groups : gb_gabc_hymn($groups);
}

// The groups of notes of a GABC, in order: array(text of the syllable, '(notes)')
function gb_gabc_note_groups($gabc) {
	$groups = array();
	$text = '';
	foreach(gb_spelling_split($gabc) as $p) {
		if($p[0] == 'text') {
			$text .= $p[1];
		} elseif($p[1] > '' && $p[1][0] == '(') {
			$groups[] = array($text, $p[1]);
			$text = '';
		}
	}
	return $groups;
}

// The texts of groups of notes (gb_gabc_note_groups), without tags, TeX nor what isn't sung
function gb_gabc_group_texts($groups) {
	return array_map(function($g) { return preg_replace('#<v>.*?</v>|<alt>.*?</alt>|\[[^\]]*\]|</?[a-z]+>#s', '', $g[0]); }, $groups);
}

// The parts of a score between its double bars, but those without notes: array(text, number of groups up to its end)
function gb_gabc_sections($groups) {
	$sections = array();
	$text = '';
	$notes = false;
	$texts = gb_gabc_group_texts($groups);
	foreach($groups as $i => $g) {
		$text .= $texts[$i];
		if(!$notes) $notes = gb_gabc_last_note(array($g), 'c4')[0] !== null;
		if(strpos($g[1], '::') === false && $i < count($groups) - 1) continue;
		if($notes) $sections[] = array(trim(preg_replace('/\s+/u', ' ', $text)), $i + 1);
		$text = '';
		$notes = false;
	}
	return $sections;
}

// The groups of notes of a hymn or a sequence up to its end: that of its refrain if it has one, else its Amen, before the
// versicle that may follow. The refrain comes before the verse 1, or its first words are given again after a verse.
function gb_gabc_hymn($groups) {
	$sections = gb_gabc_sections($groups);
	$names = array_map(function($s) { return preg_replace('/[^\p{L}]/u', '', mb_strtolower(preg_replace('#[VR]/#', '', $s[0]))); }, $sections);
	foreach($names as $j => $refrain) {
		if(preg_match('/[,;:]$/', $sections[$j][0])) continue; // half a verse
		// Not the next section: Sanctus, Sanctus
		foreach(array_slice($names, $j + 2) as $cue) {
			if(mb_strlen($cue) > 3 && $cue != 'amen' && strpos($refrain, $cue) === 0) return array_slice($groups, 0, $sections[$j][1]);
		}
	}
	// The number or the V/ of a verse may be written with the double bar before it
	$starts = function($mark, $i) use ($sections) { return preg_match('#^\W*'.$mark.'#u', $sections[$i][0]) || preg_match('#'.$mark.'\W*$#u', $sections[$i - 1][0]); };
	for($i = 1; $i < count($sections); $i++) if($starts('(?:V/\W*)?\b1\.', $i)) return array_slice($groups, 0, $sections[$i - 1][1]);
	foreach($names as $i => $name) {
		if($name == 'amen') return array_slice($groups, 0, $sections[$i][1]);
		if($i && $starts('V/', $i)) return array_slice($groups, 0, $sections[$i - 1][1]);
	}
	return $groups;
}

// Whether an antiphon is sung to its end, without coming back to a refrain: it is given again several times in full (Ubi
// caritas, up to its Amen), or has several double bars but no verse (Salve Regina)
function gb_gabc_is_through_composed($groups) {
	$sections = gb_gabc_sections($groups);
	if(count(preg_grep('/^\W*(Ant|Aña)\b/u', array_column($sections, 0))) > 1) return true;
	if(count($sections) < 4 || preg_match('/^Amen\W*$/u', end($sections)[0])) return false; // Amen: versicles and a prayer
	$rest = array_slice($groups, $sections[0][1] - 1);
	return !preg_match('#[VRA]/|℣|\bPs\b|\d|T\. ?P|[*+†‡]|E ?u ?o ?u ?a|Ven[ií]te#iu', implode('', gb_gabc_group_texts($rest)))
		&& !preg_match('/<eu>|\\\\(greheightstar|gre(alt)?cross|star)\b/', implode('', array_column($rest, 0)));
}

// The groups of notes (gb_gabc_note_groups) before the first verse: up to the first double bar, V/, Ps. or EUOUAE.
// A double bar with no other bar before it, with an asterisk or a cross, or inside a sentence (a comma,
// a semicolon or a colon before it, a lower case letter or an asterisk after it), with R/ or before a melisma without
// text (the jubilus of an alleluia), isn't the end of the refrain; nor before the last part of the refrain, when V/ follows.
function gb_gabc_refrain($groups) {
	$texts = gb_gabc_group_texts($groups);
	$bar = $notes = false;
	foreach($groups as $i => $g) {
		if($notes && (preg_match('#V/|℣|\bPs\.#u', $texts[$i]) || strpos($g[0], '<eu>') !== false
			|| preg_match('/^euouae/i', preg_replace('/[^a-z]/i', '', implode('', array_slice($texts, $i, 6)))))) return array_slice($groups, 0, $i);
		if(strpos($g[1], '::') !== false && $bar && !preg_match('/\*|†|\\\\(greheightstar|gre(alt)?cross|star)\b/u', $g[0])
			&& !preg_match('/^\P{L}*\p{Ll}|^\s*[*†]/u', $texts[$i + 1] ?? '') && strpos($texts[$i], 'R/') === false
			&& !preg_match('/[,;:]\s*$/', trim($texts[$i]) === '' && $i ? $texts[$i - 1] : $texts[$i])
			&& !gb_gabc_is_melisma($groups, $i + 1) && !gb_gabc_is_before_verse($groups, $texts, $i + 1)) return array_slice($groups, 0, $i + 1);
		// The small bars of the Dominican books (;1 to ;8), nor a bar between the notes of a group (gvFE;4gh), don't count
		if(preg_match('/[,;:]\'?\s*\)$/', $g[1])) $bar = true;
		if(!$notes) $notes = gb_gabc_last_note(array($g), 'c4')[0] !== null;
	}
	return $groups;
}

// Whether the notes from group $i on are sung without text (a rubric in italics may precede them)
function gb_gabc_is_melisma($groups, $i) {
	for(; isset($groups[$i]); $i++) {
		if(preg_match('/\p{L}|\d/u', preg_replace('#<(v|alt|i)>.*?</\1>|<[^>]*>|\[[^\]]*\]#s', '', $groups[$i][0]))) return false;
		if(gb_gabc_last_note(array($groups[$i]), 'c4')[0] !== null) return true;
	}
	return false;
}

// Whether the notes from group $i on, up to the next double bar, are a new part of the refrain just before the V/ of the
// verse, and not the cue of a part already sung (In manus. V/.)
function gb_gabc_is_before_verse($groups, $texts, $i) {
	for($end = $i; isset($groups[$end]) && strpos($groups[$end][1], '::') === false; $end++);
	if(!isset($groups[$end + 1])) return false;
	$part = implode('', array_slice($texts, $i, $end - $i + 1));
	if(!preg_match('#(V/|℣)\W*$#u', $part) && !preg_match('#^\W*(V/|℣)#u', $texts[$end + 1])) return false;
	$letters = function($text) { return preg_replace('/[^\p{L}]/u', '', mb_strtolower(preg_replace('#[VR]/#', '', $text))); };
	$name = $letters($part);
	return $name !== '' && strpos($letters(implode('', array_slice($texts, 0, $i))), $name) === false;
}

// Name of the last note of groups of notes (gb_gabc_note_groups), null without any, and whether they have a B flat
function gb_gabc_last_note($groups, $clef = null) {
	$last = null;
	$flat = false;
	foreach($groups as $g) {
		$notes = preg_replace('#</?nlba>|[a-np]\+#', '', $g[1]); // f+ is a custos
		if(preg_match('/(?<![a-zA-Z])[cf]b[1-5]/', $notes)) $flat = true;
		foreach(gb_gabc_note_tokens($notes) as $t) {
			if($t[0] == 'clef') $clef = $t[1];
			elseif($clef && $t[2] === '') $last = gb_gabc_pitch_name($clef, $t[1]);
			elseif($clef && $t[2] == 'x' && gb_gabc_pitch_name($clef, $t[1]) == 'B') $flat = true;
		}
	}
	return array($last, $flat);
}

// Abbreviations of the incipits, whose dot doesn't end a sentence (besides single letters and Roman numerals)
const GB_INCIPIT_ABBREVIATIONS = array('all', 'allel', 'ant', 'ben', 'cant', 'cl', 'com', 'comm', 'compl', 'dom', 'ev', 'fer',
	'grad', 'hymn', 'intr', 'inv', 'off', 'offert', 'prim', 'ps', 'resp', 'sabb', 'seq', 'simpl', 'ss', 'tract', 'virg');

function gb_quality_incipit_ascii($c) {
	if(gb_chant_languages($c)[0] !== 'la') return array();
	$incipit = preg_replace('/\((?:[^()]|(?0))*\)/u', ' ', (string)$c['incipit']);
	$problems = array();
	if(preg_match_all('/[^A-Za-z0-9 .\/*-]/u', $incipit, $m)) $problems[] = 'characters '.implode(' ', array_unique($m[0]));
	// A dot ends a sentence, unless it is part of "..." or ends an abbreviation: "Amen a. d. vobis", "T.P.", "Ps."
	preg_match_all('/([A-Za-z0-9]*)\.(?!\.)/', preg_replace('/\.{3,}/', ' ', $incipit), $m);
	$words = array();
	foreach($m[1] as $w) {
		if(strlen($w) == 1 || preg_match('/^([IVXLC]+|[0-9]+)$/', $w) || in_array(strtolower($w), GB_INCIPIT_ABBREVIATIONS, true)) continue;
		$words[$w] = true;
	}
	if($words) $problems[] = 'dot after '.implode(', ', array_map(function($w) { return $w === '' ? 'nothing' : '"'.$w.'"'; }, array_keys($words)));
	return $problems;
}

// The first word, as gregorio has it (gb_first_word_syllables): it may hold several words (O Lord), the first of which
// starts with a capital
function gb_quality_first_word($c) {
	$gabcs = gb_quality_gabcs($c);
	if(!$gabcs) return array();
	$parts = gb_spelling_split(strtr(reset($gabcs), GB_SPELLING_SP));
	$words = array();
	$new = true;
	foreach(gb_first_word_syllables($parts) as $syllable) {
		foreach(gb_first_word_pieces($parts, $syllable) as $p) {
			if(gb_first_word_is_letter($p)) {
				if($new) $words[] = array();
				$words[count($words) - 1][] = $p[1];
				$new = false;
			} elseif(preg_match('#^<v>\\\\textcolor\{\w+\}\{(\p{L})\}</v>$#u', $p[1], $m)) {
				// A coloured initial: <v>\textcolor{red}{A}</v>gnes
				$words[] = array($m[1]);
				$new = false;
			} elseif(preg_match('/^(<alt>|\[)/', $p[1])) {
				continue; // not in the text: a word may go on after it
			} elseif($p[0] == 'p' || ($p[0] == 'c' && $p[1] != '-')) {
				$new = true;
			}
		}
	}
	$problems = array();
	foreach($words as $i => $letters) {
		$word = strtr(implode('', $letters), GB_SPELLING_SP_BASE);
		if($i == 0 && gb_first_word_is_lower($letters[0])) $problems[] = 'no capital at the start of "'.$word.'"';
		if(array_filter(array_slice($letters, 1), 'gb_spelling_is_upper')) $problems[] = 'capitals after the first letter of "'.$word.'"';
	}
	return $problems;
}

// Problems of the tags of a GABC: not closed, not opened, interlaced, or inside the notes. The headers and the comments
// are left out, as is what is inside <v> and <sp>; <alt> may contain parentheses, which aren't notes.
function gb_gabc_tag_problems($gabc) {
	if(preg_match('/(?:^|\n)%%[ \t\r]*(?:\n|$)/', $gabc, $m, PREG_OFFSET_CAPTURE)) $gabc = substr($gabc, $m[0][1] + strlen($m[0][0]));
	$problems = array();
	$open = array();
	preg_match_all('#<(v|sp)>.*?</\1>|<alt>(?<alt>.*?)</alt>|%[^\n]*|\((?<notes>[^()]*)\)|<(?<close>/?)(?<tag>[a-z]+)>#si', $gabc, $tokens, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
	foreach($tokens as $t) {
		if(isset($t['alt'])) {
			// In parentheses, a tag would be taken for one in the notes
			$problems = array_merge($problems, gb_gabc_tag_problems(strtr($t['alt'], '()', '  ')));
		} elseif(isset($t['notes'])) {
			// <nlba> is allowed there (no line break inside a melisma). After a note, <b>, <c>, <e> and <i> may be notes:
			// (f<i>) has two liquescents
			preg_match_all('#</?(?:v|sp|alt|sc|tt|ul|eu|pr|clear)>|^\s*</?[bcei]>#i', $t['notes'], $m);
			foreach($m[0] as $tag) $problems[] = trim($tag).' inside the notes';
		} elseif(isset($t['tag']) && strtolower($t['tag']) != 'clear') {
			$tag = $t['tag'];
			if($t['close'] === '') {
				$open[] = $tag;
			} elseif(!in_array($tag, $open, true)) {
				$problems[] = '</'.$tag.'> without <'.$tag.'> before it';
			} else {
				$k = max(array_keys($open, $tag, true));
				if($k != count($open) - 1) $problems[] = '</'.$tag.'> before the end of <'.implode('>, <', array_slice($open, $k + 1)).'>';
				array_splice($open, $k, 1);
			}
		}
	}
	foreach($open as $tag) $problems[] = '<'.$tag.'> not closed';
	return $problems;
}

function gb_quality_tags($c) {
	$texts = gb_quality_gabcs($c);
	if(($c['gabc_verses'] ?? '') > '') $texts['verses'] = $c['gabc_verses'];
	$problems = array();
	foreach($texts as $k => $gabc) {
		$where = $k === 'verses' ? 'verses: ' : gb_quality_element($k, $c);
		foreach(array_count_values(gb_gabc_tag_problems($gabc)) as $p => $times) $problems[] = $where.$p.($times > 1 ? ' ×'.$times : '');
	}
	return $problems;
}

// Whether two incipits are the same up to their first punctuation mark or parenthesis (any case): what follows is there
// to tell apart the versions of a chant, "Te Deum" and "Te Deum (tonus monasticus)", which may be in the same place of a book
function gb_quality_same_incipit($a, $b) {
	list($a, $b) = array_map(function($i) { return mb_strtolower(trim(preg_replace('/\s+/u', ' ', preg_replace('/\p{P}.*/su', '', (string)$i)))); }, array($a, $b));
	return $a !== '' && $a === $b;
}

// Problems of the sources of a score: $rows are its rows of gregobase_chant_sources, with 'title' (of the source),
// $others the other scores (not duplicates nor soft-deleted, nor with the same incipit) on the same pages:
// "source|page|sequence" => their ids
function gb_quality_sources_problems($rows, $others) {
	$problems = array();
	foreach($rows as $r) {
		$page = trim((string)$r['page']);
		$where = $r['title'].($page === '' ? '' : ', p. '.$page).': ';
		foreach(array('sequence', 'extent') as $f) {
			if($f == 'sequence' && (string)$r[$f] === '0') $problems[] = $where.'sequence not given';
			elseif(!preg_match('/^[1-9][0-9]*$/', (string)$r[$f])) $problems[] = $where.$f.' '.$r[$f].', not a whole number from 1 up';
		}
		// Two scores without a page aren't on the same page
		$same = $page === '' ? array() : $others[$r['source'].'|'.$r['page'].'|'.$r['sequence']] ?? array();
		if($same && (int)$r['sequence'] > 0) {
			sort($same);
			$problems[] = $where.'sequence '.$r['sequence'].' also that of '.(count($same) > 1 ? 'the scores ' : 'the score ').implode(', ', $same);
		}
	}
	return $problems;
}

function gb_quality_sources($c) {
	$rows = db_all('SELECT cs.*, s.title FROM '.db('chant_sources').' cs JOIN '.db('sources').' s ON s.id = cs.source
		WHERE cs.chant_id = ? ORDER BY s.title, cs.page', [intval($c['id'])]);
	$others = array();
	foreach(db_all('SELECT o.source, o.page, o.sequence, o.chant_id, c.incipit FROM '.db('chant_sources').' cs
		JOIN '.db('chant_sources').' o ON o.source = cs.source AND o.page = cs.page AND o.sequence = cs.sequence AND o.chant_id <> cs.chant_id
		JOIN '.db('chants').' c ON c.id = o.chant_id
		WHERE cs.chant_id = ? AND COALESCE(c.duplicateof, 0) = 0', [intval($c['id'])]) as $o) {
		if(!gb_quality_same_incipit($c['incipit'], $o['incipit'])) $others[$o['source'].'|'.$o['page'].'|'.$o['sequence']][] = (int)$o['chant_id'];
	}
	return gb_quality_sources_problems($rows, $others);
}

// The scores that share a page of a source with score $id (before or after a change of its sources or incipit: $rows),
// whose check 'sources' may change with it
function gb_quality_sources_neighbours($id, $rows) {
	$ids = array();
	foreach($rows as $r) {
		if(trim((string)$r['page']) === '') continue;
		$ids = array_merge($ids, db_column('SELECT chant_id FROM '.db('chant_sources').' WHERE source = ? AND page = ? AND chant_id <> ?',
			[intval($r['source']), (string)$r['page'], intval($id)]));
	}
	return array_values(array_unique(array_map('intval', $ids)));
}

// Runs check $name again on score $id and keeps its result (the other checks are left as they are)
function gb_quality_recheck($name, $id) {
	$check = gb_quality_checks()[$name] ?? null;
	$c = db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [intval($id)]);
	if(!$check || !isset($check['chant']) || !$c) return;
	gb_quality_store($id, array($name => array_values(call_user_func($check['chant'], $c))));
}

// Score $id is now a duplicate or soft-deleted, or no longer: checks its sources again, and those of the scores on
// the same pages. (The ones that follow it to its new score, gb_duplicate_cascade(), were duplicates already.)
function gb_quality_recheck_sources($id) {
	$rows = db_all('SELECT source, page FROM '.db('chant_sources').' WHERE chant_id = ?', [intval($id)]);
	foreach(array_merge(array(intval($id)), gb_quality_sources_neighbours($id, $rows)) as $n) gb_quality_recheck('sources', $n);
}

// The GABC of a score cut at its double bars, (::) or a group of notes that ends with :: such as (f.::)
function gb_gabc_double_bar_sections($gabc) {
	return preg_split('/\([^()]*::\s*\)/', $gabc);
}

// $text with everything but the text of the syllables blanked out (same length, so that positions are kept):
// the notes, the tags and their verbatim TeX, <sp>…</sp>, translations […] and braces
function gb_gabc_lyrics_blanked($text) {
	return preg_replace_callback('#<v>.*?</v>|<sp>.*?</sp>|\([^()]*\)|\[[^\]]*\]|<[^>]*>|[{}]#s', function($m) { return str_repeat(' ', strlen($m[0])); }, $text);
}

function gb_quality_euouae($c) {
	$texts = gb_quality_gabcs($c);
	if(($c['gabc_verses'] ?? '') > '') $texts['verses'] = $c['gabc_verses'];
	$problems = array();
	foreach($texts as $k => $gabc) {
		$sections = gb_gabc_double_bar_sections($gabc);
		$n = count($sections);
		if($n < 3) continue;
		$section = $sections[$n - 2];
		$lyrics = gb_gabc_lyrics_blanked($section);
		if(strtolower(preg_replace('/[\s.,]/', '', $lyrics)) !== 'euouae') continue;
		// From the first to the last letter of EUOUAE
		preg_match('/[A-Za-z]/', $lyrics, $first, PREG_OFFSET_CAPTURE);
		preg_match('/[A-Za-z][^A-Za-z]*$/', $lyrics, $last, PREG_OFFSET_CAPTURE);
		// <eu> may be just before the double bar that opens the section, </eu> just after the one that closes it
		$open = strpos($section, '<eu>');
		$opened = ($open !== false && $open < $first[0][1]) || preg_match('/<eu>\s*$/', $sections[$n - 3]);
		$close = strrpos($section, '</eu>');
		$closed = ($close !== false && $close > $last[0][1]) || preg_match('/^\s*<\/eu>/', $sections[$n - 1]);
		if($opened && $closed) continue;
		$where = $k === 'verses' ? 'verses: ' : gb_quality_element($k, $c);
		$problems[] = $where.(!$opened && !$closed ? 'EUOUAE without <eu> </eu>' : (!$opened ? 'EUOUAE without <eu> before it' : 'EUOUAE without </eu> after it'));
	}
	return $problems;
}

// Problems reported on the scores and not fixed yet: the first one of each score
function gb_quality_reported() {
	$failing = array();
	foreach(db_all('SELECT p.chant_id, p.pleasefix FROM '.db('pleasefix').' p JOIN '.db('chants').' c ON c.id = p.chant_id
		WHERE p.fixed = 0 AND COALESCE(c.duplicateof, 0) = 0 ORDER BY p.`time`') as $r) {
		$text = trim(preg_replace('/\s+/', ' ', (string)$r['pleasefix']));
		$failing[$r['chant_id']] ??= mb_strlen($text) > 120 ? mb_substr($text, 0, 120).'…' : $text;
	}
	return $failing;
}

// Scores where gregorio reports errors (its last check, or their last rendering), or whose last rendering failed
function gb_quality_gregorio() {
	$failing = array();
	foreach(db_all('SELECT r.chant_id, r.status, r.check_errors FROM '.db('renderings').' r JOIN '.db('chants').' c ON c.id = r.chant_id
		WHERE (r.check_errors = 1 OR r.status = \'error\') AND NOT c.copyrighted AND COALESCE(c.duplicateof, 0) = 0') as $r) {
		$failing[$r['chant_id']] = $r['check_errors'] ? 'gregorio reports errors'.($r['status'] == 'error' ? ', the last rendering failed' : '') : 'the last rendering failed';
	}
	return $failing;
}

// The list of the scores where gregorio reports errors, with its messages, and the failed renderings
function gb_quality_gregorio_details() {
	global $txt;
	$rows = db_all('SELECT c.id, c.incipit, c.`office-part`, r.status, r.gregorio_version, r.checked, r.checked_version, r.check_errors, r.check_log, r.log
		FROM '.db('renderings').' r JOIN '.db('chants').' c ON c.id = r.chant_id
		WHERE (r.check_errors = 1 OR r.status = \'error\') AND NOT c.copyrighted AND COALESCE(c.duplicateof, 0) = 0
		ORDER BY c.incipit, c.id');
	$scores = array();
	foreach($rows as $r) {
		$log = $r['check_errors'] ? $r['check_log'] : $r['log'];
		// The errors only (gregorio also writes warnings)
		$lines = array_values(array_filter(explode("\n", (string)$log), function($l) { return stripos($l, 'error') !== false || stripos($l, 'failed') !== false || stripos($l, 'stopped') !== false; }));
		$scores[] = array(
			'id' => $r['id'],
			'incipit' => $r['incipit'],
			'usage' => $txt['usage'][$r['office-part']] ?? '',
			'failed' => $r['status'] == 'error',
			'checked_version' => $r['checked_version'],
			'images_version' => $r['gregorio_version'],
			'errors' => array_slice(array_count_values($lines), 0, 5, true), // message => number of times
			'more' => max(0, count(array_unique($lines)) - 5),
		);
	}
	$checked = db_row('SELECT COUNT(*) AS n, MAX(checked) AS last FROM '.db('renderings').' WHERE checked IS NOT NULL');
	return template_html('quality_gregorio', array('scores' => $scores, 'checked' => (int)$checked['n'], 'last_check' => $checked['last']));
}

// Checks a score with gregorio, without TeX and without touching its images, unless it was checked already with the
// installed version ($all: even then). Returns the verdict of gregorio (gb_check_chant), or null when not checked.
// Used by a refresh and by deploy/check-gabc.php.
function gb_quality_refresh_gregorio($c, $all = false) {
	if(!($c['gabc'] > '') || $c['copyrighted'] || (int)$c['duplicateof'] !== 0) return null;
	// Without gregorio (an installation without TeX), nothing to check
	$version = gb_quality_gregorio_version();
	if(!$version) return null;
	require_once(__DIR__.'/render.php');
	require_once(__DIR__.'/render_queue.php');
	if(!$all && db_value('SELECT 1 FROM '.db('renderings').' WHERE chant_id = ? AND checked_version = ?', [intval($c['id']), $version])) return null;
	$check = gb_check_chant($c);
	// gregorio wrote nothing (the score is entirely TeX, or gregorio failed): recorded with the installed version
	if(!$check['gregorio_version']) $check['gregorio_version'] = $version;
	gb_check_store($c['id'], $check);
	return $check;
}

function gb_quality_gregorio_version() {
	static $version = false;
	if($version === false) {
		$out = array();
		exec('gregorio --version 2>&1', $out);
		$version = preg_match('/gregorio (\d+(?:\.\d+)*)/i', implode("\n", $out), $m) ? $m[1] : null;
	}
	return $version;
}

// ---------------------------------------------------------------- results

// The problems of a score for each of the checks run on it ('chant'): name => list of problems (empty: passes).
// A check that fails to run (an error in its code) is left out.
function gb_quality_run($c) {
	$results = array();
	foreach(gb_quality_checks() as $name => $check) {
		if(!isset($check['chant'])) continue;
		try {
			$results[$name] = array_values(call_user_func($check['chant'], $c));
		} catch(Throwable $e) {
			error_log('GregoBase data quality: check '.$name.' on chant '.intval($c['id']).': '.$e->getMessage());
		}
	}
	return $results;
}

// Keeps the results of gb_quality_run() for score $id
function gb_quality_store($id, $results) {
	$t = time();
	foreach($results as $name => $problems) {
		if($problems) {
			db_exec('INSERT INTO '.db('quality').' (check_name, chant_id, detail, checked) VALUES (?, ?, ?, ?)
				ON DUPLICATE KEY UPDATE detail = VALUES(detail), checked = VALUES(checked)', [$name, intval($id), implode('; ', $problems), $t]);
		} else {
			db_exec('DELETE FROM '.db('quality').' WHERE check_name = ? AND chant_id = ?', [$name, intval($id)]);
		}
	}
}

// Runs the checks of score $id and keeps their results; returns the checks it fails and that weren't
// marked as acceptable: name => problems
function gb_quality_check_chant($id) {
	$c = db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [intval($id)]);
	if(!$c) return array();
	$results = gb_quality_run($c);
	gb_quality_store($id, $results);
	$waived = db_column('SELECT check_name FROM '.db('quality').' WHERE chant_id = ? AND waived = 1', [intval($id)]);
	return array_diff_key(array_filter($results), array_flip($waived));
}

// Marks (or not) the failure of check $name by score $id as acceptable. Returns false if it doesn't fail it.
function gb_quality_waive($name, $id, $waived = true) {
	if(!db_value('SELECT 1 FROM '.db('quality').' WHERE check_name = ? AND chant_id = ?', [$name, intval($id)])) return false;
	db_exec('UPDATE '.db('quality').' SET waived = ? WHERE check_name = ? AND chant_id = ?', [$waived ? 1 : 0, $name, intval($id)]);
	return true;
}

// Score $id has changed: its failures marked as acceptable are listed again
function gb_quality_unwaive_chant($id) {
	db_exec('UPDATE '.db('quality').' SET waived = 0 WHERE chant_id = ? AND waived = 1', [intval($id)]);
}

// The checks score $id fails, as kept: name => detail
function gb_quality_of_chant($id) {
	$kept = db_all('SELECT check_name, detail FROM '.db('quality').' WHERE chant_id = ? AND waived = 0', [intval($id)]);
	$details = array_column($kept, 'detail', 'check_name');
	$failing = array();
	foreach(gb_quality_checks() as $name => $check) {
		if(isset($check['chant'], $details[$name])) $failing[$name] = $details[$name];
	}
	return $failing;
}

// Link of an editor to mark the failure of check $name by score $id as acceptable ($waive), or to cancel that:
// a form, posted to /data-quality/<name>, which then goes back to the page of the check or of the score ($back)
function gb_quality_waive_link($name, $id, $waive, $back = false) {
	return '<form class="quality-waive" action="'.u('data-quality/'.$name).'" method="post">'.csrf_field('quality')
		.'<input type="hidden" name="action" value="'.($waive ? 'waive' : 'unwaive').'" /><input type="hidden" name="chant" value="'.intval($id).'" />'
		.($back ? '<input type="hidden" name="back" value="chant" />' : '')
		.'<button type="submit" class="link" title="'.($waive ? 'The score is right as it is: no longer list it for this rule, until it is changed' : 'List the score again for this rule').'">'
		.($waive ? 'mark as acceptable' : 'no longer acceptable').'</button></form>';
}

// HTML list of the checks failed by a score (name => problems or detail): for the contributor who saved it
// ($saved), or on the page of the score, where an editor can mark them as acceptable ($id)
function gb_quality_html($failing, $saved = true, $id = null) {
	if(!$failing) return '';
	$checks = gb_quality_checks();
	$out = '<div class="form-warnings quality"><p>This score doesn\'t follow '.(count($failing) > 1 ? 'some rules' : 'a rule').' of <a href="'.u('data-quality').'">data quality</a>'
		.($saved ? ' (it is saved all the same)' : '').':</p><ul>';
	foreach($failing as $name => $problems) {
		$out .= '<li><a href="'.u('data-quality/'.$name).'">'.h($checks[$name]['title'] ?? $name).'</a>: '.h(is_array($problems) ? implode('; ', $problems) : $problems)
			.($id && isset($checks[$name]['chant']) ? ' · '.gb_quality_waive_link($name, $id, true, true) : '').'</li>';
	}
	return $out."</ul></div>\n";
}

// The scores that fail check $name, not duplicates nor soft-deleted: chant id => detail.
// $waived: those whose failure was marked as acceptable instead.
function gb_quality_failing($name, $waived = false) {
	$check = gb_quality_checks()[$name] ?? null;
	if(!$check) return array();
	if(isset($check['failing'])) return $waived ? array() : call_user_func($check['failing']);
	$failing = array();
	foreach(db_all('SELECT q.chant_id, q.detail FROM '.db('quality').' q JOIN '.db('chants').' c ON c.id = q.chant_id
		WHERE q.check_name = ? AND q.waived = ? AND COALESCE(c.duplicateof, 0) = 0', [$name, $waived ? 1 : 0]) as $r) {
		$failing[$r['chant_id']] = $r['detail'];
	}
	return $failing;
}

// Number of scores failing each check, and of those whose failure was marked as acceptable:
// name => array(failing, marked as acceptable)
function gb_quality_counts() {
	$counts = array();
	$stored = array();
	foreach(db_all('SELECT q.check_name, q.waived, COUNT(*) AS n FROM '.db('quality').' q JOIN '.db('chants').' c ON c.id = q.chant_id
		WHERE COALESCE(c.duplicateof, 0) = 0 GROUP BY q.check_name, q.waived') as $r) {
		$stored[$r['check_name']][(int)$r['waived']] = (int)$r['n'];
	}
	foreach(gb_quality_checks() as $name => $check) {
		$counts[$name] = isset($check['failing']) ? array(count(call_user_func($check['failing'])), 0)
			: array($stored[$name][0] ?? 0, $stored[$name][1] ?? 0);
	}
	return $counts;
}

// Last refresh of each check: name => array('version' => ..., 'refreshed' => time)
function gb_quality_states() {
	$states = array();
	foreach(db_all('SELECT * FROM '.db('quality_checks')) as $r) $states[$r['check_name']] = $r;
	return $states;
}

// The check can be refreshed on the whole base
function gb_quality_refreshable($check) {
	return isset($check['chant']) || isset($check['refresh']);
}

// ---------------------------------------------------------------- refreshes on the whole base

// The worker (deploy/quality-worker.php) touches this file every few seconds
function gb_quality_heartbeat_file() {
	return dirname(__DIR__).'/scores/quality-worker';
}

function gb_quality_worker_alive() {
	$f = gb_quality_heartbeat_file();
	clearstatcache(true, $f);
	return is_file($f) && time() - filemtime($f) < 120;
}

// The refresh waiting or under way, or null
function gb_quality_current_run() {
	return db_row('SELECT * FROM '.db('quality_runs').' WHERE status != \'done\' ORDER BY id LIMIT 1');
}

// The last refresh finished, or null
function gb_quality_last_run() {
	return db_row('SELECT * FROM '.db('quality_runs').' WHERE status = \'done\' ORDER BY id DESC LIMIT 1');
}

// Asks for a refresh of check $name, or of all of them (null). Returns its id, or null if one is already waiting
// or under way (one at a time).
function gb_quality_request($name, $user_id) {
	if($name !== null && !gb_quality_refreshable(gb_quality_checks()[$name] ?? array())) return null;
	// In one statement, so that two requests at the same time don't both pass the check
	if(!db_exec('INSERT INTO '.db('quality_runs').' (check_name, requested, requested_by) SELECT ?, ?, ? FROM DUAL
		WHERE NOT EXISTS (SELECT 1 FROM '.db('quality_runs').' WHERE status != \'done\')', [$name, time(), $user_id ? intval($user_id) : null])) return null;
	return db_insert_id();
}

// Checks of a refresh: name => check
function gb_quality_run_checks($run) {
	$checks = array_filter(gb_quality_checks(), 'gb_quality_refreshable');
	return $run['check_name'] === null ? $checks : array_intersect_key($checks, array($run['check_name'] => 1));
}

// Name of the lock of the database (GET_LOCK) held while a slice of a refresh is checked: one process at a time
// (the worker, deploy/quality.php), not two on the same scores
function gb_quality_lock_name() {
	return 'gregobase-quality-'.db_value('SELECT DATABASE()');
}

// Another process is checking a slice of a refresh
function gb_quality_busy() {
	return !db_value('SELECT IS_FREE_LOCK(?)', [gb_quality_lock_name()]);
}

/*
 * Goes on with the refresh waiting or under way: checks the next $limit scores. Returns false when there is none
 * to go on with, or when another process is at it. The scores are checked by increasing id, from the last one done:
 * the worker can be stopped and started again. A score saved meanwhile is checked when it is saved, whether it was
 * done already or not.
 */
function gb_quality_work($limit = 100) {
	$lock = gb_quality_lock_name();
	if(!db_value('SELECT GET_LOCK(?, 0)', [$lock])) return false;
	try {
		return gb_quality_work_slice($limit);
	} finally {
		db_value('SELECT RELEASE_LOCK(?)', [$lock]);
	}
}

function gb_quality_work_slice($limit) {
	$run = gb_quality_current_run();
	if(!$run) return false;
	$id = (int)$run['id'];
	if($run['status'] == 'queued') {
		$run['started'] = time();
		db_exec('UPDATE '.db('quality_runs').' SET status = \'running\', started = ?, total = (SELECT COUNT(*) FROM '.db('chants').') WHERE id = ?', [$run['started'], $id]);
	}
	$checks = gb_quality_run_checks($run);
	$chants = db_all('SELECT * FROM '.db('chants').' WHERE id > ? ORDER BY id LIMIT '.intval($limit), [(int)$run['last_chant']]);
	foreach($chants as $c) {
		$results = array();
		foreach($checks as $name => $check) {
			try {
				if(isset($check['chant'])) $results[$name] = array_values(call_user_func($check['chant'], $c));
				else call_user_func($check['refresh'], $c);
			} catch(Throwable $e) {
				error_log('GregoBase data quality: check '.$name.' on chant '.intval($c['id']).': '.$e->getMessage());
			}
		}
		gb_quality_store($c['id'], $results);
		db_exec('UPDATE '.db('quality_runs').' SET last_chant = ?, done = done + 1 WHERE id = ?', [(int)$c['id'], $id]);
	}
	if(count($chants) < $limit) gb_quality_finish($run, $checks);
	return true;
}

// End of a refresh: the time and version of each check refreshed; the results of the chants that no longer
// exist, and those of the checks removed from gb_quality_checks(), are deleted
function gb_quality_finish($run, $checks) {
	$started = (int)db_value('SELECT started FROM '.db('quality_runs').' WHERE id = ?', [(int)$run['id']]);
	foreach($checks as $name => $check) {
		db_exec('INSERT INTO '.db('quality_checks').' (check_name, version, refreshed) VALUES (?, ?, ?)
			ON DUPLICATE KEY UPDATE version = VALUES(version), refreshed = VALUES(refreshed)', [$name, (int)$check['version'], $started]);
		if(isset($check['chant'])) db_exec('DELETE FROM '.db('quality').' WHERE check_name = ? AND checked < ?', [$name, $started]);
	}
	if($run['check_name'] === null) {
		$names = array_keys(gb_quality_checks());
		db_exec('DELETE FROM '.db('quality').' WHERE check_name NOT IN ('.db_placeholders($names).')', $names);
		db_exec('DELETE FROM '.db('quality_checks').' WHERE check_name NOT IN ('.db_placeholders($names).')', $names);
	}
	db_exec('UPDATE '.db('quality_runs').' SET status = \'done\', finished = ? WHERE id = ?', [time(), (int)$run['id']]);
}
?>
