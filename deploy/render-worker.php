<?php
/*
 * Renders the scores of the queue (include/render_queue.php), one at a time, as the site's user.
 * Run by the systemd service gregobase-render@<site> (deploy/install.sh --render-only).
 *
 *   php deploy/render-worker.php [--once] [--quiet]
 *
 * --once: renders what is queued, then stops (development, tests). Without it, waits for new
 * requests and stops after an hour or 500 scores (systemd starts it again), to free its memory.
 *
 * No database connection is kept open while TeX runs, nor while waiting.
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
require_once($root.'/include/render.php');
require_once($root.'/include/render_queue.php');

function db_reconnect() {
	global $pdo;
	if(!$pdo) $pdo = db_connect(HOST, USER, PASSWORD, DATABASE);
}
function db_disconnect() {
	global $pdo;
	$pdo = null;
}

if(!$once) {
	$n = gb_render_recover();
	if($n) say("$n interrupted rendering(s) back in the queue");
}
db_disconnect();

// Read-only: set in include/config.php, or the READONLY file (checked again before each score)
$readonly_forced = GB_READONLY && !is_file($root.'/READONLY');
$start = time();
$count = 0;
while(true) {
	@touch(gb_render_heartbeat_file());
	if($readonly_forced || is_file($root.'/READONLY')) {
		// Read-only site (maintenance, migration): nothing is written, the requests wait
		if($once) break;
		sleep(10);
		continue;
	}
	db_reconnect();
	$job = gb_render_claim();
	$c = $job ? db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [$job[0]]) : null;
	if($job && !$c) {
		db_exec('DELETE FROM '.db('render_queue').' WHERE chant_id = ?', [$job[0]]);
	}
	db_disconnect();
	if(!$job) {
		if($once || time() - $start > 3600 || $count >= 500) break;
		sleep(3);
		continue;
	}
	if(!$c) continue;
	$t = microtime(true);
	$result = gb_render_chant($c);
	db_reconnect();
	gb_render_store($job[0], $result);
	db_disconnect();
	$count++;
	say('chant '.$job[0].': '.($result['ok'] ? 'rendered' : 'ERROR').' in '.round(microtime(true) - $t, 1).' s'
		.($result['log'] ? ' ('.count($result['log']).' log lines)' : ''));
}
