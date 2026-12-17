<?php
/*
 * Checks the scores with gregorio, without TeX and without touching their images: the messages
 * of gregorio are stored in gregobase_renderings (check_*) and the scores with errors are listed
 * on /data-quality/gregorio. Every rendering stores the same verdict, so this is only needed for
 * the scores rendered before (e.g. with gregorio 5.2.1) or after an upgrade of gregorio.
 * Without --all nor --id, it does what a refresh of the check "gregorio" asked on /data-quality does
 * in the background (include/quality.php), in the foreground.
 *
 *   php deploy/check-gabc.php [--all] [--id N] [--quiet]
 *
 * Without --all, only the scores not checked yet with the installed version of gregorio.
 * Run it as the site's user, with the environment of the rendering worker, e.g. on ks4:
 *   sudo -u gregobase env HOME=/srv/www/gregobase TMPDIR=/srv/www/gregobase/tmp \
 *     php /srv/www/gregobase/public/deploy/check-gabc.php
 * About 20 minutes for the whole base. It can be stopped and started again: it goes on where it was.
 */

if(PHP_SAPI !== 'cli') exit(1);
$opts = getopt('', array('all', 'id:', 'quiet'));
$quiet = isset($opts['quiet']);
function say($s) { global $quiet; if(!$quiet) echo date('H:i:s '), $s, "\n"; }

$root = dirname(__DIR__);
chdir($root);
require($root.'/include/db.php');
require_once($root.'/include/render.php');
require_once($root.'/include/render_queue.php');
require_once($root.'/include/quality.php');

// Version of gregorio installed: the scores already checked with it are skipped
$version = gb_quality_gregorio_version();
if(!$version) {
	fwrite(STDERR, "gregorio not found\n");
	exit(1);
}
say("gregorio $version");

$where = 'c.gabc IS NOT NULL AND c.gabc != \'\' AND NOT c.copyrighted AND COALESCE(c.duplicateof, 0) = 0';
$params = array();
if(isset($opts['id'])) {
	$where .= ' AND c.id = ?';
	$params[] = intval($opts['id']);
} elseif(!isset($opts['all'])) {
	$where .= ' AND (r.checked_version IS NULL OR r.checked_version != ?)';
	$params[] = $version;
}
$ids = db_column('SELECT c.id FROM '.db('chants').' c LEFT JOIN '.db('renderings').' r ON r.chant_id = c.id WHERE '.$where.' ORDER BY c.id', $params);
say(count($ids).' scores to check');

$n = $errors = 0;
foreach($ids as $id) {
	$c = db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [intval($id)]);
	if(!$c) continue;
	// The same check as a refresh of the check "gregorio" on /data-quality
	$check = gb_quality_refresh_gregorio($c, true);
	if(!$check) continue;
	$n++;
	if($check['errors']) $errors++;
	if($n % 500 == 0) say("$n checked, $errors with errors");
}
say("$n checked, $errors with errors");
