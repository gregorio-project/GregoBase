<?php
require_once('include/functions.php');
require_once('include/readonly.php');
header('Content-Type: text/html; charset=utf-8');
echo <<<HEADER1
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
  "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">

<head>
<meta content="text/html; charset=UTF-8" http-equiv="content-type" />
<title>GregoBase - $title</title>
<link rel='stylesheet' type='text/css' href='//fonts.googleapis.com/css?family=Libre+Baskerville:400,700,400italic' />
<link rel="stylesheet" type="text/css" href="style.css" />

HEADER1;
if(isset($custom_header)) {
	echo $custom_header;
}
$sql = 'SELECT * FROM '.db('pleasefix').' WHERE fixed = 0';
$req = $mysqli->query($sql) or sql_error($sql);
if($req->num_rows > 0) {
	$pleasefix = '<li class="page_item'.(basename($_SERVER['REQUEST_URI']) == "pleasefix.php" ? ' current_page_item' : '').'"><a href="pleasefix.php" style="color:red;">Please fix</a></li>';
} else {
	$pleasefix = '';
}
echo <<<HEADER2

</head>

<body>
<div id="header">
<div id="title"><h1><a href="./">GregoBase</a>​</h1></div>
<div id="description">A database of gregorian scores</div>
<div id="access">

HEADER2;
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
	$menu[] = array('Logout', 'logout.php?redirect_to='.$back.'&amp;t='.h(csrf_token('logout')), false);
} else {
	$menu[] = array('Login', 'login.php?redirect_to='.$back, in_array($here, array('login.php', 'register.php', 'lostpassword.php')));
}
echo '<div class="menu"><ul class="sf-menu">';
foreach($menu as $m) {
	echo '<li class="page_item'.($m[2] ? ' current_page_item' : '').'"><a href="'.$m[1].'">'.$m[0].'</a></li>';
}
echo $pleasefix."</ul></div>\n";
// Notices (read-only mode, test instance banner) in a bar at the bottom of the window: #content and
// the score and info columns are positioned absolutely, so a notice inside them would cover the score
$notices = array_filter(array(readonly_notice(),
	defined('GB_SITE_NOTICE') && GB_SITE_NOTICE > '' // e.g. define('GB_SITE_NOTICE', '...'); in include/config.php
		? '<p class="site-notice">'.htmlspecialchars(GB_SITE_NOTICE)."</p>\n" : ''));
$notices_bar = $notices ? '<div id="notices" style="height:'.(3*count($notices)).'em;">'.implode('', $notices)."</div>\n"
	.'<style type="text/css">#content { bottom: '.(3*count($notices))."em; }</style>\n" : '';
echo <<<HEADER3
</div><!-- #access -->
</div>
<div id="header_overlay"></div>
$notices_bar
<div id="content">
HEADER3;
?>
