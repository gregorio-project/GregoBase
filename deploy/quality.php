<?php
/*
 * Refreshes the data quality checks on the whole base (include/quality.php), in the foreground, as an editor's
 * refresh on /data-quality would in the background: after a change of the rules, or on an instance without
 * background worker.
 *
 *   php deploy/quality.php [--check NAME] [--quiet]
 *
 * Without --check, all the checks, the gregorio one included (it runs gregorio on every score: run it then as
 * the site's user, with the environment of the rendering worker, as deploy/check-gabc.php). A refresh already
 * asked on the site and not over yet is taken over instead.
 */
if(PHP_SAPI !== 'cli') exit(1);
$opts = getopt('', array('check:', 'quiet'));
$quiet = isset($opts['quiet']);
function say($s) { global $quiet; if(!$quiet) echo date('H:i:s '), $s, "\n"; }
$root = dirname(__DIR__);
chdir($root);
require($root.'/include/db.php');
require_once($root.'/include/quality.php');

$name = $opts['check'] ?? null;
if($name !== null && !gb_quality_refreshable(gb_quality_checks()[$name] ?? array())) {
	fwrite(STDERR, "No check $name that can be refreshed: ".implode(', ', array_keys(array_filter(gb_quality_checks(), 'gb_quality_refreshable')))."\n");
	exit(1);
}
if(gb_quality_busy()) {
	fwrite(STDERR, "The worker (gregobase-quality@<site>) is running a refresh: see its progress on /data-quality\n");
	exit(1);
}
$run = gb_quality_current_run();
if($run) {
	say('Taking over the refresh '.$run['id'].' asked on the site ('.($run['check_name'] ?? 'all the checks').')');
} else {
	$id = gb_quality_request($name, null);
	$run = db_row('SELECT * FROM '.db('quality_runs').' WHERE id = ?', [$id]);
	say('Refresh '.$id.' ('.($name ?? 'all the checks').')');
}
$n = 0;
while(gb_quality_work(200)) {
	$r = db_row('SELECT * FROM '.db('quality_runs').' WHERE id = ?', [(int)$run['id']]);
	if(++$n % 10 == 0 || $r['status'] == 'done') say($r['done'].' of '.$r['total'].' scores checked');
	if($r['status'] == 'done') break;
}
foreach(gb_quality_counts() as $check => $count) say("$check: {$count[0]} scores fail".($count[1] ? " ({$count[1]} more marked as acceptable)" : ''));
