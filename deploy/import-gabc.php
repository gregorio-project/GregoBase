<?php
/*
 * Adds new scores from .gabc files (or .zip archives of them), for the maintainers. A dry run unless --apply:
 * each file is read and checked, and nothing is written.
 *
 *   php deploy/import-gabc.php --user LOGIN --comment "..." [--source ID] [--tags "Tag 1, Tag 2"]
 *       [--page-from-name] [--agent "AI name"] [--allow-duplicates] [--apply] FILE.gabc|FILE.zip...
 *
 *   --user              account the scores are added in the name of (shown in their history)
 *   --comment           comment of every new score, at least 10 characters (e.g. where the files come from)
 *   --source ID         source of the scores whose file has no "book" header (see /api/sources); with
 *                       --page-from-name, the page is the first number of the file name (0123-ave-maria.gabc: page 123)
 *   --tags              tags of all the scores, separated by commas
 *   --agent NAME        the AI that prepared the files (transcribed or corrected them), e.g. "Claude Opus 4":
 *                       the history shows "LOGIN, prepared with NAME" (needs the write API schema, 006)
 *   --allow-duplicates  add a score even if one with the same incipit, usage and mode exists
 *   --apply             write (without it: a dry run)
 *
 * The headers name, office-part (code or label), mode, mode-differentia, transcriber and commentary of each
 * file fill the fields of its score. Its "book" header, as GregoBase writes it ("The Liber Usualis, 1961, p. 12",
 * several joined by " & "), gives its sources and pages: a book that is no GregoBase source is only reported. A file is refused when gregorio reports errors, when it has no name or
 * no score, or when it looks like a score already there (or like another file of the import).
 * On the server, maintainers run it with gregobase-maint import (deploy/maint.sh), else as the site's user:
 *   sudo -u gregobase env HOME=/srv/www/gregobase TMPDIR=/srv/www/gregobase/tmp \
 *     php /srv/www/gregobase/public/deploy/import-gabc.php ...
 * Exit code: 0 when every file could be (or was) added, 1 otherwise.
 */

if(PHP_SAPI !== 'cli') exit(1);
$rest = 0;
$opts = getopt('', array('user:', 'comment:', 'source:', 'tags:', 'agent:', 'page-from-name', 'allow-duplicates', 'apply', 'help'), $rest);
$paths = array_slice($argv, $rest);
function usage($code) {
	fwrite($code ? STDERR : STDOUT, "usage: php deploy/import-gabc.php --user LOGIN --comment TEXT [--source ID] [--tags \"A, B\"] [--page-from-name] [--agent NAME] [--allow-duplicates] [--apply] FILE.gabc|FILE.zip...\n");
	exit($code);
}
if(isset($opts['help'])) usage(0);
if(!isset($opts['user'], $opts['comment']) || !$paths) usage(1);

chdir(dirname(__DIR__));
require('include/db.php');
require('include/txt.php');
require('include/sources.php');
require_once('include/readonly.php');
require_once('include/gabc_import.php');

function fail($s) { fwrite(STDERR, $s."\n"); exit(1); }

if(GB_READONLY) fail('GregoBase is read-only (file READONLY): nothing can be added.');
$user = gb_user_by('login', (string)$opts['user']);
if(!$user || !$user['active']) fail('No active account '.$opts['user']);
$comment = trim((string)$opts['comment']);
if(mb_strlen($comment) < 10) fail('The comment must have at least 10 characters: it is shown in the history of every score.');
$source = isset($opts['source']) ? intval($opts['source']) : 0;
if(isset($opts['source']) && !isset($sources[$source])) fail('No source '.$opts['source']);
$tags = isset($opts['tags']) ? array_values(array_filter(array_map('trim', explode(',', (string)$opts['tags'])), 'strlen')) : array();
$apply = isset($opts['apply']);
$allow_duplicates = isset($opts['allow-duplicates']);
$agent = isset($opts['agent']) ? gb_clean_agent((string)$opts['agent']) : '';
if(isset($opts['agent']) && $agent === '') fail('--agent: the name of the AI');
if($agent !== '' && !db_value('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [db('changesets'), 'agent'])) {
	fail('--agent needs the column agent of the changesets (deploy/schema/006-api-write.sql): run deploy/migrate.php');
}

// The .gabc files: name => text
$files = array();
foreach($paths as $path) {
	if(!is_file($path) || !is_readable($path)) fail('Cannot read '.$path);
	if(preg_match('/\.zip$/i', $path)) {
		$zip = new ZipArchive();
		if($zip->open($path) !== true) fail('Not a valid ZIP file: '.$path);
		for($i = 0; $i < $zip->numFiles; $i++) {
			$entry = $zip->getNameIndex($i);
			if(preg_match('/\.gabc$/i', $entry) && !str_starts_with(basename($entry), '.')) $files[basename($path).':'.$entry] = (string)$zip->getFromIndex($i);
		}
		$zip->close();
	} elseif(preg_match('/\.gabc$/i', $path)) {
		$files[$path] = (string)file_get_contents($path);
	} else {
		fail('Only .gabc and .zip files: '.$path);
	}
}
uksort($files, 'strnatcasecmp');
if(!$files) fail('No .gabc file');

// gregorio must work here, else every file would look wrong
$check = gb_gregorio_check(array('gabc' => gb_gabc_value(array(array('gabc', '(c4) A(f) (::)')))));
if($check === null || $check['errors']) fail("gregorio can't be run here: check the PATH and TMPDIR (see the comment at the top of this script).\n".implode("\n", $check['log'] ?? array()));
$gregorio_version = $check['version'];

$ok = 0;
$failed = 0;
$seen = array();
foreach($files as $name => $text) {
	$fields = gb_gabc_file_fields($text);
	list($book_sources, $book_unknown) = gb_gabc_book_sources($fields['book'] ?? '');
	unset($fields['book']);
	if(!$book_sources && $source) {
		$page = isset($opts['page-from-name']) && preg_match('/\d+/', basename($name), $m) ? (string)intval($m[0]) : '';
		$book_sources[] = array('source' => $source, 'page' => $page, 'sequence' => 0, 'extent' => 1);
	}
	$notes = array();
	foreach($book_unknown as $b) $notes[] = 'book "'.$b.'" is no GregoBase source: left out';
	$where = implode(', ', array_map(function($s) use ($sources) { return $sources[$s['source']]['title'].($s['page'] !== '' ? ' p. '.$s['page'] : ''); }, $book_sources));
	$problems = gb_new_chant_problems($fields);
	if(!$problems) {
		$key = gb_duplicate_key($fields);
		if(isset($seen[$key]) && !$allow_duplicates) $problems[] = 'same incipit, usage and mode as '.$seen[$key];
		$dups = $allow_duplicates ? array() : gb_possible_duplicates($fields);
		if($dups) $problems[] = 'possible duplicate of '.implode(', ', array_map(function($d) { return '#'.$d['id']; }, $dups)).' (--allow-duplicates to add it anyway)';
	}
	if(!$problems) {
		$check = gb_gregorio_check($fields);
		if($check === null) fail('gregorio can\'t be run here: check the PATH and TMPDIR (see the comment at the top of this script).');
		if($check['errors']) $problems[] = 'gregorio reports errors: '.implode(' / ', array_slice($check['log'], 0, 3));
	}
	if(!$problems) $seen[gb_duplicate_key($fields)] = $name;
	$label = sprintf('%-40s %s', mb_strimwidth($name, 0, 40, '…'), mb_strimwidth(($fields['incipit'] ?? '?').(($fields['office-part'] ?? '') > '' ? ' ('.$fields['office-part'].($fields['mode'] ?? '' ? ', '.$fields['mode'] : '').')' : ''), 0, 50, '…'));
	$more = array_merge($where !== '' ? array($where) : array(), $notes);
	if($problems) {
		$failed++;
		echo 'REFUSED  ', $label, "\n         ", implode("\n         ", array_merge($problems, $notes)), "\n";
		continue;
	}
	$ok++;
	if(!$apply) {
		echo 'OK       ', $label, $more ? "\n         ".implode("\n         ", $more) : '', "\n";
		continue;
	}
	$input = $fields + array('tags' => $tags, 'sources' => $book_sources);
	$r = gb_chant_save(0, $input, (int)$user['id'], array('comment' => $comment, 'agent' => $agent !== '' ? $agent : null));
	foreach($r['quality'] as $name => $p) $more[] = 'data quality, '.$name.': '.implode('; ', $p);
	echo 'ADDED    ', $label, "\n         chant/", $r['id'], $more ? "\n         ".implode("\n         ", $more) : '', "\n";
}
echo "\n", count($files), ' file(s): ', $ok, $apply ? ' added' : ' can be added', ', ', $failed, ' refused', ($gregorio_version ? ' (gregorio '.$gregorio_version.')' : ''), ".\n";
if(!$apply && $ok) echo "Dry run: nothing was written. Add --apply to add them, in the name of ", $user['login'], ($agent !== '' ? ', prepared with '.$agent : ''), ".\n";
exit($failed ? 1 : 0);
