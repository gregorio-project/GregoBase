<?php
// Top of every page: prepares the menu and the notices, then writes templates/layout/header.php.
// The page sets $title before including this file, and includes include/footer.php at the end.
require_once('include/functions.php');
require_once('include/readonly.php');
require_once('include/template.php');
require_once('include/router.php');
header('Content-Type: text/html; charset=utf-8');

// Main menu; the current page is highlighted. $GB_SCRIPT: page being shown (index.php)
$here = $GB_SCRIPT ?? '';
$here_page = $here == 'page' ? (string)($_GET['p'] ?? '') : '';
$back = gb_current_path();
$menu = array(
	array('Scores', u('scores'), !in_array($here, array('home', 'page', 'downloads', 'pleasefix', 'login', 'register', 'lostpassword', 'account'))),
	array('Participate', u('participate'), $here_page == 'participate'),
	array('Todo', u('todo'), $here_page == 'todo'),
	array('About', u('about'), $here_page == 'about'),
	array('Summary of GABC', u('gabc'), $here_page == 'gabc'),
	array('Open data', u('downloads'), $here == 'downloads'),
);
if($logged_in) {
	$menu[] = array('Account', u('account'), $here == 'account');
	$menu[] = array('Logout', u('logout', array('redirect_to' => $back, 't' => csrf_token('logout'))), false);
} else {
	$menu[] = array('Login', u('login', array('redirect_to' => $back)), in_array($here, array('login', 'register', 'lostpassword')));
}
if(db_value('SELECT 1 FROM '.db('pleasefix').' WHERE fixed = 0 LIMIT 1')) {
	$menu[] = array('Please fix', u('pleasefix'), $here == 'pleasefix', 'pleasefix');
}

// Notices (read-only mode, test instance banner) in a bar at the bottom of the window
$notices = array_values(array_filter(array(readonly_notice(),
	defined('GB_SITE_NOTICE') && GB_SITE_NOTICE > '' // e.g. define('GB_SITE_NOTICE', '...'); in include/config.php
		? '<p class="site-notice">'.htmlspecialchars(GB_SITE_NOTICE)."</p>\n" : '')));

template('layout/header', array(
	'title' => $title ?? '',
	'menu' => $menu,
	'notices_html' => $notices,
	'head_html' => $custom_header ?? '',
	'asset_version' => gb_asset_version(),
));
