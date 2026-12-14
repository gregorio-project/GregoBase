<?php
/*
 * First filling of gregobase_chants.language (deploy/schema/005-language.sql): every chant is Latin
 * at first; this script finds the others.
 *
 *   php deploy/guess-language.php [--csv FILE] [--apply]
 *
 * The clues: the version ("Palmer & Burgess", "Annamitice", "English Adaptation"…), the tags,
 * the sources (The plainchant gradual) and the incipit ("(french)"), then the lyrics themselves
 * (gb_guess_language: short words and letters of each language).
 *   - a clue and the lyrics agree, or the lyrics tell nothing: the language of the clue
 *   - no clue, but the lyrics are clearly in another language: that language
 *   - two languages in the lyrics (Latin and its translation): both, the main one first
 *   - a clue and the lyrics disagree: left in Latin, listed as a doubt for a person to decide
 * Without --apply nothing changes: the list of the changes and doubts is written (CSV, --csv)
 * and summed up. Only the chants still in Latin are changed, so a language set by hand stays.
 * No changeset is written: it is the first value of a new field, not an edit of the chant.
 */

if(PHP_SAPI !== 'cli') exit(1);
$opts = getopt('', array('csv:', 'apply'));
chdir(dirname(__DIR__));
require('include/db.php');
require_once('include/gabc.php');
require_once('include/language.php');

// Clues in the names (version, tags, sources, incipit): regular expression => language
const GB_LANGUAGE_CLUES = array(
	'/old english/i' => 'ang',
	'/palmer|english|^EN:|ordinariate|plainchant gradual/i' => 'en',
	'/annamitice|vietnam/i' => 'vi',
	'/bahnar/i' => 'bdq',
	'/^polish|polski/i' => 'pl',
	'/portug|lusitan/i' => 'pt',
	'/spanish|español|espanol|hispanice|argentin/i' => 'es',
	'/french|fran[cç]ais|gallice/i' => 'fr',
	'/italice|italian|italiano/i' => 'it',
	'/german|deutsch|germanice/i' => 'de',
	'/graece|greek/i' => 'el',
	'/sinice|chinese/i' => 'zh',
);

function clues_of($s) {
	$found = array();
	foreach(GB_LANGUAGE_CLUES as $re => $l) {
		if(preg_match($re, (string)$s)) {
			$found[] = $l;
			if($l == 'ang') break; // "Old English" isn't English too
		}
	}
	return $found;
}

$tags = array();
foreach(db_query('SELECT ct.chant_id, t.tag FROM '.db('chant_tags').' ct JOIN '.db('tags').' t ON t.id = ct.tag_id')->fetchAll() as $t) {
	$tags[(int)$t['chant_id']][] = $t['tag'];
}
$sources = array();
foreach(db_query('SELECT cs.chant_id, s.title FROM '.db('chant_sources').' cs JOIN '.db('sources').' s ON s.id = cs.source')->fetchAll() as $s) {
	$sources[(int)$s['chant_id']][] = $s['title'];
}

$rows = array();
$count = array('set' => array(), 'doubt' => 0);
foreach(db_query('SELECT * FROM '.db('chants').' ORDER BY id')->fetchAll() as $c) {
	$id = (int)$c['id'];
	if(($c['language'] ?? 'la') !== 'la') continue;
	$clues = array();
	$where = array();
	foreach(array('version' => array($c['version']), 'tag' => $tags[$id] ?? array(), 'source' => $sources[$id] ?? array()) as $k => $names) {
		foreach($names as $n) {
			foreach(clues_of($n) as $l) {
				$clues[$l] = true;
				$where[] = $k.' "'.$n.'"';
			}
		}
	}
	if(preg_match('/\(([^)]*)\)\s*$/', (string)$c['incipit'], $m)) {
		foreach(clues_of($m[1]) as $l) {
			$clues[$l] = true;
			$where[] = 'incipit "('.$m[1].')"';
		}
	}
	$clues = array_keys($clues);
	$lyrics = gb_gabc_lyrics(implode("\n", gb_chant_gabcs($c))."\n".($c['gabc_verses'] ?? ''));
	list(, $scores) = gb_guess_language($lyrics);
	$guess = gb_guess_languages($lyrics); // one or two codes, or none
	// Old English: the short words are English ones
	if($clues == array('ang') && $guess == array('en')) $guess = array('ang');
	$new = null;
	$doubt = false;
	if(!$clues) {
		if($guess && $guess !== array('la')) {
			$new = implode(',', $guess);
			$where[] = 'lyrics only';
		}
	} elseif(!$guess) {
		if(count($clues) == 1) {
			$new = $clues[0];
		} else {
			$doubt = true; // "English/Spanish Adaptation": which one?
		}
	} elseif(!array_diff($clues, $guess) || !array_diff($guess, $clues)) {
		$new = implode(',', $guess);
	} else {
		$doubt = true;
	}
	if(count(explode(',', (string)$new)) > 2) {
		$new = null;
		$doubt = true;
	}
	if($new === 'la') $new = null;
	if($new === null && !$doubt) continue;
	$top = array_slice(array_filter($scores), 0, 3, true);
	$rows[] = array(
		$id, $c['incipit'], (string)$c['version'], $doubt ? 'doubt' : 'set', $doubt ? '' : $new,
		implode(' ', $clues), implode(',', $guess), implode(' ', array_map(fn($l, $n) => "$l:$n", array_keys($top), $top)), implode('; ', $where),
	);
	if($doubt) {
		$count['doubt']++;
	} else {
		$count['set'][$new] = ($count['set'][$new] ?? 0) + 1;
		if(isset($opts['apply'])) {
			db_exec('UPDATE '.db('chants').' SET language = ? WHERE id = ? AND language = ?', array($new, $id, 'la'));
		}
	}
}

if(isset($opts['csv'])) {
	$f = fopen($opts['csv'], 'w');
	fputcsv($f, array('id', 'incipit', 'version', 'result', 'language', 'clues', 'lyrics', 'scores', 'from'), ',', '"', '');
	foreach($rows as $r) fputcsv($f, $r, ',', '"', '');
	fclose($f);
}
arsort($count['set']);
foreach($count['set'] as $l => $n) echo str_pad($l, 6), ' ', gb_languages_label(explode(',', $l)), ': ', $n, "\n";
echo 'doubts (left in Latin): ', $count['doubt'], "\n";
echo isset($opts['apply']) ? "Applied.\n" : "Nothing changed (dry run): --apply to set them.\n";
