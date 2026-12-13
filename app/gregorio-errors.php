<?php
// Scores where gregorio reports errors (deploy/check-gabc.php, or their last rendering), and failed renderings
include('include/db.php');
include('include/txt.php');
require_once('include/template.php');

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

$title = 'gregorio errors';
include('include/header.php');
template('gregorio_errors', array('scores' => $scores, 'checked' => (int)$checked['n'], 'last_check' => $checked['last']));
include('include/footer.php');
