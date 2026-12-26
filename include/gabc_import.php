<?php
/*
 * New scores from .gabc files (deploy/import-gabc.php): the fields from the headers, and the checks
 * before a score is added: gregorio must report no errors, and a score with the same incipit, usage
 * and mode is a possible duplicate.
 *
 *   gb_gabc_file_fields($text)          headers and score of a .gabc file, as the fields of a chant
 *   gb_gabc_book_sources($book)         sources and pages of a "book" header, as GregoBase writes it
 *   gb_gregorio_check($row)             messages of gregorio on a chant row (no TeX, no images)
 *   gb_possible_duplicates($fields)     existing chants with the same incipit, usage and mode
 */

require_once(__DIR__.'/chant_write.php');
require_once(__DIR__.'/render.php');
require_once(__DIR__.'/tags.php');

// Fields of a chant from a .gabc file: incipit (name), office-part (code, or the label as in the
// files GregoBase exports), mode, mode_var (mode-differentia), transcriber, commentary, gabc (stored form)
function gb_gabc_file_fields($text) {
	global $txt;
	$text = str_replace("\r", '', preg_replace('/^\xEF\xBB\xBF/', '', (string)$text));
	if(!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
	$p = strpos($text, "\n%%");
	$headers = '';
	if(substr($text, 0, 2) === '%%') {
		$score = substr($text, 2);
	} elseif($p === false) {
		$score = $text;
	} else {
		$headers = substr($text, 0, $p);
		$score = substr($text, $p + 3);
	}
	$fields = array();
	foreach(explode("\n", $headers) as $line) {
		if(!preg_match('/^\s*([a-z-]+)\s*:\s*(.*?)\s*;?\s*$/i', $line, $m)) continue;
		$v = $m[2];
		switch(strtolower($m[1])) {
			case 'book': $fields['book'] = $v; break;
			case 'name': $fields['incipit'] = $v; break;
			case 'office-part':
				$code = array_search($v, $txt['usage'], true);
				$fields['office-part'] = $code !== false ? $code : $v;
				break;
			case 'mode': $fields['mode'] = $v; break;
			case 'mode-differentia': $fields['mode_var'] = $v; break;
			case 'transcriber': $fields['transcriber'] = $v; break;
			case 'commentary': $fields['commentary'] = $v; break;
		}
	}
	$fields['gabc'] = gb_gabc_value(array(array('gabc', trim($score, "\n"))));
	return $fields;
}

// Sources of a "book" header as GregoBase writes it in its GABC files (include/gabc.php, gb_book_header):
// "The Liber Usualis, 1961, p. 12 & Graduale Romanum, 1974, p. 3". A source is found by its title and year.
// Returns array(list of array(source, page, sequence, extent), list of the parts that match no source).
function gb_gabc_book_sources($book) {
	$found = array();
	$unknown = array();
	foreach(explode(' & ', (string)$book) as $part) {
		$part = trim($part);
		if($part === '') continue;
		if(preg_match('/^(.+?),\s*(\d{3,4})?\s*,\s*p\.\s*(.*)$/u', $part, $m)) {
			$id = db_value('SELECT id FROM '.db('sources').' WHERE title = ? AND IFNULL(year, \'\') = ? ORDER BY id LIMIT 1', [trim($m[1]), (string)($m[2] ?? '')]);
			if($id) {
				$found[] = array('source' => (int)$id, 'page' => trim($m[3]), 'sequence' => 1, 'extent' => 1);
				continue;
			}
		}
		$unknown[] = $part;
	}
	return array($found, $unknown);
}

// Problems of the fields of a new chant: list of messages (empty: it can be added)
function gb_new_chant_problems($fields) {
	global $txt;
	$problems = array();
	if(trim($fields['incipit'] ?? '') === '') $problems[] = 'no incipit (header "name")';
	if(($fields['gabc'] ?? null) === null) $problems[] = 'no score after %%';
	if(($fields['office-part'] ?? '') !== '' && !array_key_exists($fields['office-part'], $txt['usage'])) $problems[] = 'unknown office-part "'.$fields['office-part'].'"';
	if(($fields['mode'] ?? '') !== '' && !array_key_exists($fields['mode'], modes())) $problems[] = 'unknown mode "'.$fields['mode'].'"';
	return $problems;
}

// Messages of gregorio on a chant (row of gregobase_chants): array('errors' => n, 'log' => lines, 'version'),
// or null when gregorio can't be run here
function gb_gregorio_check($row) {
	$row += array('id' => 0, 'gabc' => null, 'gabc_verses' => '', 'tex_verses' => '', 'office-part' => '', 'mode' => '', 'mode_var' => '',
		'commentary' => '', 'initial' => 1, 'first_word' => '', 'incipit' => '', 'language' => 'la');
	$cwd = getcwd();
	try {
		$check = gb_check_chant($row);
	} finally {
		chdir($cwd); // gregorio runs in a working directory, removed since
	}
	if($check['gregorio_version'] === null && !$check['errors']) return null;
	$errors = 0;
	foreach($check['log'] as $l) {
		if(stripos($l, 'error') !== false) $errors++;
	}
	if($check['errors'] && !$errors) $errors = 1;
	return array('errors' => $errors, 'log' => array_slice($check['log'], 0, 30), 'version' => $check['gregorio_version']);
}

// Existing chants that a new one would duplicate: same incipit (case and accents aside), usage and mode
function gb_possible_duplicates($fields) {
	return db_all('SELECT id, incipit FROM '.db('chants').' WHERE incipit = ? AND IFNULL(`office-part`, \'\') = ? AND IFNULL(mode, \'\') = ? AND duplicateof IS NULL LIMIT 10',
		[(string)($fields['incipit'] ?? ''), (string)($fields['office-part'] ?? ''), (string)($fields['mode'] ?? '')]);
}

// Key of a chant for the duplicates inside one import
function gb_duplicate_key($fields) {
	return gb_sort_key($fields['incipit'] ?? '').'|'.($fields['office-part'] ?? '').'|'.($fields['mode'] ?? '');
}
