<?php
/*
 * Refreshes the data quality checks on the whole base when an editor asks for it on /data-quality
 * (include/quality.php), a slice of scores at a time, as the site's user. Run by the systemd service
 * gregobase-quality@<site> (deploy/install.sh --quality-only), with the lowest priority (Nice=19, idle CPU
 * and I/O): it only uses what the site and the other workers leave.
 *
 *   php deploy/quality-worker.php [--once] [--quiet]
 *
 * --once: runs the refresh asked, if any, then stops (development, tests). Without it, waits for a refresh
 * and stops after an hour (systemd starts it again), to free its memory. A refresh under way when it stops
 * goes on where it was.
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
require_once($root.'/include/quality.php');

$start = time();
$current = null;
while(true) {
	@touch(gb_quality_heartbeat_file());
	if(GB_READONLY || is_file($root.'/READONLY')) {
		// Read-only site (maintenance, migration): nothing is written, the refresh waits
		if($once) break;
		sleep(10);
		continue;
	}
	$run = gb_quality_current_run();
	if($run && $run['id'] !== $current) {
		$current = $run['id'];
		say('refresh '.$run['id'].' ('.($run['check_name'] ?? 'all the checks').'): '.($run['status'] == 'queued' ? 'started' : 'going on from score '.$run['last_chant']));
	}
	if(!gb_quality_work(100)) {
		if($current !== null) say('refresh '.$current.': done');
		$current = null;
		if($once || time() - $start > 3600) break;
		sleep(5);
		continue;
	}
	if(time() - $start > 3600) break;
}
