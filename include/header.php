<?php
// Top of every page: prepares the menu and the notices, then writes templates/layout/header.php.
// The page sets $title before including this file, and includes include/footer.php at the end.
require_once('include/functions.php');
require_once('include/readonly.php');
require_once('include/template.php');
header('Content-Type: text/html; charset=utf-8');

// Main menu; the current page is highlighted
$here = basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: 'index.php');
$here_page = $here == 'page.php' ? (string)($_GET['p'] ?? '') : '';
$back = urlencode(gb_current_path());
$menu = array(
	array('Scores', 'scores.php', !in_array($here, array('index.php', 'page.php', 'downloads.php', 'pleasefix.php', 'login.php', 'register.php', 'lostpassword.php', 'account.php'))),
	array('Participate', 'page.php?p=participate', $here_page == 'participate'),
	array('Todo', 'page.php?p=todo', $here_page == 'todo'),
	array('About', 'page.php?p=about', $here_page == 'about'),
	array('Summary of GABC', 'page.php?p=gabc', $here_page == 'gabc'),
	array('Open data', 'downloads.php', $here == 'downloads.php'),
);
if($logged_in) {
	$menu[] = array('Account', 'account.php', $here == 'account.php');
	$menu[] = array('Logout', 'logout.php?redirect_to='.$back.'&t='.csrf_token('logout'), false);
} else {
	$menu[] = array('Login', 'login.php?redirect_to='.$back, in_array($here, array('login.php', 'register.php', 'lostpassword.php')));
}
if(db_value('SELECT 1 FROM '.db('pleasefix').' WHERE fixed = 0 LIMIT 1')) {
	$menu[] = array('Please fix', 'pleasefix.php', $here == 'pleasefix.php', 'pleasefix');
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
