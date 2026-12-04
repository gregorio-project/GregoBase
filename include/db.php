<?php

// SQL errors: details in the server's error log (or on the page with WP_DEBUG), not shown to visitors
function sql_error($sql) {
	global $mysqli;
	error_log('GregoBase SQL error: '.$mysqli->error.' in: '.$sql);
	if(defined('WP_DEBUG') && WP_DEBUG) {
		die('Erreur SQL !<br />'.htmlspecialchars($sql).'<br />'.htmlspecialchars($mysqli->error));
	}
	if(!headers_sent()) http_response_code(500);
	die('Erreur SQL !');
}

function chant_from_id($c) {
	global $mysqli;
	$sql1 = 'SELECT `office-part`,incipit,gabc,version,duplicateof FROM '.db('chants').' WHERE id = '.$c;
	$req1 = $mysqli->query($sql1) or sql_error($sql1);
	$chants = array();
	$ch = $req1->fetch_assoc();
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
 
// PHP 8.1+ throws exceptions on mysqli errors by default; keep the former behaviour
// so that the existing `or die(...)` error handling keeps working.
mysqli_report(MYSQLI_REPORT_OFF);

$mysqli = new mysqli(HOST, USER, PASSWORD, DATABASE);

$mysqli->query('SET NAMES utf8');

$db_prefix = 'gregobase_';
function db($s) {
	global $db_prefix;
	return $db_prefix.$s;
}

require_once('./wp-blog-header.php');
require_once(__DIR__.'/functions.php');
$current_user = wp_get_current_user();
$logged_in = is_user_logged_in();

// Display name of a WordPress user (HTML-escaped), or '' if the account doesn't exist (anymore)
function user_display_name($id) {
	$user_info = get_userdata($id);
	return $user_info ? esc_html($user_info->display_name) : '';
}

?>
