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
$login = $logged_in ? '<li class="page_item"><a href="'.wp_logout_url('http'.(empty($_SERVER['HTTPS'])?'':'s').'://'.$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI']).'">Logout</a></li>' : '<li class="page_item"><a href="./wp-login.php?redirect_to='.urlencode('http'.(empty($_SERVER['HTTPS'])?'':'s').'://'.$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI']).'&amp;reauth=1">Login</a></li>';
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
//	<div class="menu"><ul class="sf-menu"><li class="page_item current_page_item"><a href="scores.php">Scores</a></li><li class="page_item"><a href="./?page_id=18">Participate</a></li><li class="page_item"><a href="./?page_id=5">Todo</a></li><li class="page_item"><a href="./?page_id=2">About</a></li><li class="page_item"><a href="./?page_id=53">Summary of GABC</a></li>$login$pleasefix</ul></div>
function special_nav_class($classes, $item){
	if($item->title == "Scores" && strpos($_SERVER['REQUEST_URI'],'?page_id=') === FALSE && strpos($_SERVER['REQUEST_URI'],'pleasefix.php') === FALSE){
		$classes[] = "current_page_item";
	}
	return $classes;
}
add_filter('nav_menu_css_class' , 'special_nav_class' , 10 , 2);
$menu_options = array('container_class' => 'menu',
                      'menu_class' => 'sf-menu',
                      'items_wrap' => '<ul class="sf-menu">%3$s'.$pleasefix.'</ul>');
wp_nav_menu($menu_options);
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
