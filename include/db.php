<?php
require_once(__DIR__.'/database.php');

function chant_from_id($c) {
	$ch = db_row('SELECT `office-part`,incipit,gabc,version,duplicateof FROM '.db('chants').' WHERE id = ?', [intval($c)]);
	if(!$ch) $ch = array('office-part' => null, 'incipit' => null, 'gabc' => null, 'version' => null, 'duplicateof' => null);
	if($ch['duplicateof']) return false;
	return array($ch['office-part'], $ch['incipit'] > ''?$ch['incipit']:'░░'.$c.'░░', $ch['gabc'] > '', $ch['version']);
}

// Local settings (database connection, rendering sandbox...): include/config.php,
// not versioned, made from include/config.sample.php
if(!is_file(__DIR__.'/config.php')) {
	error_log('GregoBase: include/config.php is missing (copy include/config.sample.php)');
	if(!headers_sent()) http_response_code(500);
	die('GregoBase is not configured.');
}
require_once(__DIR__.'/config.php');

try {
	$pdo = db_connect(HOST, USER, PASSWORD, DATABASE);
} catch(PDOException $e) {
	sql_error('(connection)', $e);
}

require_once(__DIR__.'/functions.php');
require_once(__DIR__.'/auth.php');
$current_user = gb_load_current_user();
$logged_in = $current_user->ID > 0;

?>
