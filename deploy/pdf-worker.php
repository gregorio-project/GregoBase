<?php
/*
 * Splits the uploaded PDFs into page images of their source (include/source_pdf.php), one at a time,
 * as the site's user. Run by the systemd service gregobase-pdf@<site> (deploy/install.sh --pdf-only),
 * apart from the rendering of the scores and with a lower priority (Nice=15, idle I/O): a long PDF
 * never delays the scores.
 *
 *   php deploy/pdf-worker.php [--once] [--quiet]
 *
 * --once: splits what is queued, then stops (development, tests). Without it, waits for new imports
 * and stops after an hour (systemd starts it again), to free its memory.
 */
if(PHP_SAPI !== 'cli') exit(1);
$opts = getopt('', array('once', 'quiet'));
$once = isset($opts['once']);
$quiet = isset($opts['quiet']);
function say($s) { global $quiet; if(!$quiet) echo date('H:i:s '), $s, "\n"; }
$root = dirname(__DIR__);
chdir($root);
require($root.'/include/db.php');
require_once($root.'/include/readonly.php');
require_once($root.'/include/source_pdf.php');

if(!$once) gb_pdf_recover();
// Read-only: set in include/config.php, or the READONLY file (checked again before each import): the worker may start
// while the file is there, as after an update
$readonly_forced = GB_READONLY && !is_file($root.'/READONLY');
$start = time();
while(true) {
	@touch(gb_pdf_heartbeat_file());
	if($readonly_forced || is_file($root.'/READONLY')) {
		// Read-only site (maintenance, migration): nothing is written, the imports wait
		if($once) break;
		sleep(10);
		continue;
	}
	$import = gb_pdf_claim();
	if(!$import) {
		if($once || time() - $start > 3600) break;
		sleep(5);
		continue;
	}
	$t = microtime(true);
	say('import '.$import['id'].' (source '.$import['source_id'].', '.$import['mode'].'): started');
	$id = (int)$import['id'];
	try {
		$error = gb_pdf_process($import, $root, function($done, $total) use ($id) {
			@touch(gb_pdf_heartbeat_file());
			db_exec('UPDATE '.db('source_imports').' SET pages_done = ?, pdf_pages = ? WHERE id = ?', [$done, $total, $id]);
		});
	} catch(Throwable $e) {
		$error = 'Unexpected error: '.$e->getMessage();
	}
	gb_pdf_finish($import, $error);
	say('import '.$id.': '.($error === null ? 'done' : 'ERROR: '.$error).' in '.round(microtime(true) - $t, 1).' s');
	if($error !== null) error_log('GregoBase PDF import '.$id.': '.$error);
}
