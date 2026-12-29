<?php
/*
 * First filling of gregobase_chants.first_word (deploy/schema/013-first-word.sql): the style that each score has by hand
 * in its GABC (DOmine, EXALTABO, A<sc>l</sc>(f)<sc>le</sc>(g)…), the GABC getting its first word in lower case, with
 * the accent it had lost (Dómine).
 *
 *   php deploy/first-word-style.php [--csv FILE] [--sql FILE] [--user ID]
 *
 * The style gives back the text typed by hand: the rendering stays the same, and none is asked for. Except for:
 *   accents  capitals typed with their accent (ALLELÚIA), which the style doesn't have, nor the books
 *   part     other first letters in capitals (E-Go, QUA-si, O-CU-lus, DUm): Solesmes style
 *   the scores whose only source is one of LETTER_SOURCES: "one letter after initial" (DOmine, E-Go, THe, O Sing), as in these
 *            books, when the text was typed so. Elsewhere, DOmine is Solesmes style, and so is E-Go (above), except in the
 *            scores without any source, where E-Go and THe are "one letter after initial" too
 *   the scores whose only source is one of SMALL_CAPS_SOURCES: small capitals, as in these books, whatever was typed
 *   the scores of DECIDED, looked at one by one
 * No new rendering is asked for: the scores that look different keep their present image until they are changed or
 * rendered again.
 * The rest is left as it is, with "No formatting", and listed (--csv), to be corrected by hand:
 *   mixed    no style gives the typed text
 * "solesmes" and "caps" are the same for a short word (ET, DUM): the one of the other scores of its sources is taken.
 *
 * Nothing is written to the database. --sql writes the changes as one transaction, to apply after a backup:
 *   mariadb DATABASE < FILE
 * with a changeset per score by the user ID (a technical update: deploy/schema/015-technical-changesets.sql), the former
 * values in the history. A score that has changed since, or that already has a style, is skipped: the file can be made on
 * a copy of the database, and applied twice without harm.
 */

if(PHP_SAPI !== 'cli') exit(1);
$opts = getopt('', array('csv:', 'sql:', 'accents', 'user:'));
chdir(dirname(__DIR__));
require('include/db.php');
require_once('include/gabc.php');
require_once('include/language.php');
require_once('include/search.php');
require_once('include/chant_write.php');
require_once('include/first_word_unstyle.php');

// Graduale Romanum 1908, Antiphonale Romanum 1912
const SMALL_CAPS_SOURCES = array(1, 9);
// Nocturnale Romanum 2002, The plainchant gradual (Wantage) I & II, III & IV
const LETTER_SOURCES = array(23, 50, 51);
// Style of the scores that the rules don't read right, with the initial when it changes too
const DECIDED = array(
	1851 => array('solesmes'), 11798 => array('solesmes'), // A<sc>l</sc>ma
	8665 => array('solesmes'), // Domine Jesu Christe
	4115 => array('solesmes'), 14736 => array('solesmes'), // put in lower case in December 2026
	15233 => array('sc'), 17235 => array('sc'), // LA<sc>med.</sc>
	19510 => array('solesmes', 1), 19511 => array('solesmes', 1), 19512 => array('solesmes', 1), // ALleluia, without initial
);
const COMMENT = 'First word in lower case, its style in the metadata';
if(isset($opts['sql']) && intval($opts['user'] ?? 0) <= 0) {
	fwrite(STDERR, "--sql needs --user ID, the author of the changesets\n");
	exit(1);
}

$sql = 'SELECT id, incipit, version, language, initial, first_word, gabc, gabc_verses FROM '.db('chants').' WHERE gabc IS NOT NULL ORDER BY id';

// The place of the accent in the words of the Latin scores
$accents = array();
foreach(db_query($sql) as $c) {
	if(!gb_chant_is_latin($c)) continue;
	foreach(gb_chant_gabcs($c) as $g) gb_first_word_accents_add($accents, $g);
}

$sources = array();
foreach(db_query('SELECT chant_id, source FROM '.db('chant_sources')) as $s) $sources[$s['chant_id']][] = $s['source'];

// First reading: the style of each score, and the ones of each source
$found = array();
$by_source = array();
foreach(db_query($sql) as $c) {
	if($c['first_word'] > '') continue;
	$gabcs = gb_chant_gabcs($c);
	if(!$gabcs) continue;
	$from = array_unique($sources[$c['id']] ?? array());
	$letter = $from && !array_diff($from, LETTER_SOURCES);
	$style = count($from) == 1 && in_array(intval(reset($from)), SMALL_CAPS_SOURCES, true) ? 'sc' : '';
	$note = 'small capitals from the source';
	$initial = $c['initial'];
	if(isset(DECIDED[$c['id']])) {
		$style = DECIDED[$c['id']][0];
		$note = 'decided for this score';
		$initial = DECIDED[$c['id']][1] ?? $initial;
	}
	$r = gb_first_word_unstyle($gabcs[0], $initial, gb_chant_is_latin($c), $accents, $style, $letter);
	// Its space before Jesu was missing until December 2026: not in one word
	if($c['id'] == 8665 && $r['class'] == 'mixed') $r = gb_first_word_unstyle($gabcs[0], $initial);
	if($r['class'] == 'plain' && !$r['styles']) continue;
	// Without a source to tell, the style that gives the typed text
	if(!$from && $style == '' && $r['class'] == 'part') {
		$as_letter = gb_first_word_unstyle($gabcs[0], $initial, gb_chant_is_latin($c), $accents, '', true);
		if($as_letter['class'] != 'part' && $as_letter['styles'] == array('letter')) {
			$r = $as_letter;
			$letter = true;
		}
	}
	// A text without any accent, though some of its words should have one: its first word doesn't get one either
	if(array_filter($r['notes'], fn($n) => strpos($n, 'accent put back') === 0) && gb_no_accents($gabcs[0], $accents)) {
		$r = gb_first_word_unstyle($gabcs[0], $initial, gb_chant_is_latin($c), array(), $style, $letter);
		$r['notes'] = array('score without accents');
	}
	if($style > '' && $r['styles']) $r['notes'][] = $note;
	$r['initial'] = $initial;
	$r['letter'] = $letter && intval($initial) > 0;
	$found[$c['id']] = $r;
	if(count($r['styles']) == 1 && $style == '') {
		foreach($sources[$c['id']] ?? array() as $s) $by_source[$s][$r['styles'][0]] = ($by_source[$s][$r['styles'][0]] ?? 0) + 1;
	}
}

$csv = isset($opts['csv']) ? fopen($opts['csv'], 'w') : null;
if($csv) fputcsv($csv, array('id', 'incipit', 'version', 'initial', 'class', 'changed', 'style', 'looks different', 'typed', 'new', 'notes'), ',', '"', '');
$out = isset($opts['sql']) ? fopen($opts['sql'], 'w') : null;
if($out) sql_start($out);
$count = array();
foreach($found as $id => $r) {
	$c = db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [$id]);
	$style = $r['styles'][0] ?? '';
	if(count($r['styles']) > 1) {
		$n = array_fill_keys($r['styles'], 0);
		foreach($sources[$id] ?? array() as $s) foreach($n as $k => $v) $n[$k] += $by_source[$s][$k] ?? 0;
		arsort($n); // the first style when there are as many of both
		$style = array_key_first($n);
	}
	$changed = $r['gabc'] !== null;
	$typed = gb_chant_gabcs($c)[0];
	if($changed) {
		$value = $r['gabc'] === $typed ? $c['gabc'] : gb_new_value($c['gabc'], $r['gabc']);
		// Checked again on what is written
		$new = array('gabc' => $value, 'first_word' => $style, 'initial' => $r['initial']) + $c;
		$back = gb_first_word_gabc(gb_chant_gabcs($new)[0], $style, $r['initial'], gb_chant_is_latin($c));
		if((gb_first_word_look($back, false, $r['letter']) !== gb_first_word_look($typed, false, $r['letter'])) !== $r['render']) throw new RuntimeException('Chant '.$id.': not the first word expected');
		if(gb_letters($back) !== gb_letters($typed)) throw new RuntimeException('Chant '.$id.': not the same text');
		if(gb_search_melody($new) !== gb_search_melody($c)) throw new RuntimeException('Chant '.$id.': not the same notes');
		if($r['initial'] != $c['initial']) $r['render'] = true;
		if($out) sql_row($out, $c, $value, $style, $r['initial'], gb_search_lyrics($new) !== gb_search_lyrics($c));
	}
	$key = array($r['class'], $changed ? $style : '(left as typed)', $r['render'] ? 'looks different' : '');
	$count[implode("\t", $key)] = ($count[implode("\t", $key)] ?? 0) + 1;
	foreach($r['notes'] as $n) {
		$n = 'note: '.preg_replace('/:.*/', '', $n);
		$count[$n] = ($count[$n] ?? 0) + 1;
	}
	if(count($r['styles']) > 1) $count["note: solesmes or caps, from the sources: ".$style] = ($count["note: solesmes or caps, from the sources: ".$style] ?? 0) + 1;
	if($csv) fputcsv($csv, array($id, $c['incipit'], $c['version'], $r['initial'], $r['class'], $changed ? 'yes' : 'no', $style, $r['render'] ? 'yes' : '', gb_start($typed), $r['gabc'] === null ? '' : gb_start($r['gabc']), implode('; ', $r['notes'])), ',', '"', '');
}
if($out) sql_end($out, intval($opts['user']));
ksort($count);
foreach($count as $k => $n) echo str_pad((string)$n, 7, ' ', STR_PAD_LEFT).'  '.$k."\n";

// The first word and the next one of a GABC, for the list
function gb_start($gabc) {
	return mb_substr(preg_replace('/\s+/u', ' ', $gabc), 0, 90);
}

// The text of a GABC without its accents, capitals and <sc>, to compare
function gb_letters($gabc) {
	$text = '';
	// <v>\'o</v> becomes a letter in the first word
	$gabc = preg_replace(array('#</?sc>#', "#<v>\{?\\\\'\{?(\pL)\}?\}?</v>#u"), array('', '$1'), $gabc);
	gb_spelling_apply($gabc, function($chars) use (&$text) {
		foreach($chars as $ch) $text .= gb_spelling_base($ch['c']);
		return $chars;
	});
	return $text;
}

// Whether a score has no accent, though at least two of its words have one elsewhere
function gb_no_accents($gabc, $accents) {
	$missing = 0;
	$seen = false;
	$words = array();
	gb_spelling_apply($gabc, function($chars) use (&$words) {
		foreach($chars as $ch) if(gb_spelling_base($ch['c']) > '') $words[$ch['word']][] = $ch['c'];
		return $chars;
	});
	foreach(array_slice($words, 1) as $w) {
		if(array_filter($w, 'gb_spelling_is_accented')) return false;
		if(gb_first_word_accent($w, $accents) > 0) $missing++;
	}
	return $missing > 1;
}

// The gabc column with $gabc as its first GABC element, the rest as it is
function gb_new_value($stored, $gabc) {
	$v = json_decode($stored);
	if(is_string($v)) return gb_gabc_value(array(array('gabc', $gabc)));
	foreach($v as $i => $e) {
		if($e[0] == 'gabc') {
			$v[$i][1] = $gabc;
			break;
		}
	}
	return gb_clean_field(json_encode($v, JSON_UNESCAPED_SLASHES));
}

function sql_start($out) {
	fwrite($out, "-- Style of the first word (deploy/first-word-style.php), made on ".gmdate('Y-m-d H:i')." UTC\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n"
		."CREATE TEMPORARY TABLE first_word_new (id int NOT NULL PRIMARY KEY, old_md5 char(32) NOT NULL, gabc mediumtext NOT NULL, first_word varchar(8) NOT NULL, initial int NOT NULL, search tinyint NOT NULL)\n"
		."  DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;\n");
}

function sql_row($out, $c, $value, $style, $initial, $search) {
	global $pdo;
	fwrite($out, 'INSERT INTO first_word_new VALUES ('.intval($c['id']).", '".md5($c['gabc'].'|'.$c['initial'].'|'.$c['language'])."', ".$pdo->quote($value).", '".$style."', ".intval($initial).", ".intval($search).");\n");
}

// The same writes as gb_chant_update(), for all the scores that are still as they were
function sql_end($out, $user) {
	$chants = db('chants');
	fwrite($out, "DELETE n FROM first_word_new n LEFT JOIN $chants c ON c.id = n.id\n"
		."  WHERE c.id IS NULL OR c.first_word > '' OR MD5(CONCAT(c.gabc, '|', c.initial, '|', c.language)) <> n.old_md5;\n"
		."SET @t = UNIX_TIMESTAMP();\n"
		.'INSERT INTO '.db('changesets')." (user_id, chant_id, `time`, comment, technical) SELECT $user, id, @t, '".COMMENT."', 1 FROM first_word_new;\n"
		.'INSERT INTO '.db('changes')." SELECT CONCAT(@t, '|', c.id, '|$user'), 'gabc', c.gabc FROM first_word_new n JOIN $chants c ON c.id = n.id WHERE BINARY c.gabc <> BINARY n.gabc;\n"
		.'INSERT INTO '.db('changes')." SELECT CONCAT(@t, '|', id, '|$user'), 'first_word', '' FROM first_word_new;\n"
		.'INSERT INTO '.db('changes')." SELECT CONCAT(@t, '|', c.id, '|$user'), 'initial', c.initial FROM first_word_new n JOIN $chants c ON c.id = n.id WHERE c.initial <> n.initial;\n"
		."UPDATE $chants c JOIN first_word_new n ON n.id = c.id SET c.gabc = n.gabc, c.first_word = n.first_word, c.initial = n.initial;\n"
		// Written again by the quality worker
		.'DELETE FROM '.db('chant_search')." WHERE chant_id IN (SELECT id FROM first_word_new WHERE search = 1);\n"
		."SELECT first_word, COUNT(*) AS changed FROM first_word_new GROUP BY first_word;\n"
		."COMMIT;\n");
}
