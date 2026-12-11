<?php
include('include/db.php');
require_once('include/pages.php');

$name = isset($_GET['p']) ? (string)$_GET['p'] : '';
$page = gb_render_page($name);
if(!$page) {
	http_response_code(404);
	$title = 'Page not found';
	include('include/header.php');
	echo "<h2>$title</h2>\n<p><a href=\"./\">Home</a></p>\n";
	include('include/footer.php');
	exit;
}
list($title, $html) = $page;
include('include/header.php');
echo '<div class="page">'."\n<h2>".h($title)."</h2>\n".$html."\n";
// Comments left on the page when it was on WordPress
$archive = gb_wp_archive();
$wp_id = GB_PAGES[$name];
if($wp_id && !empty($archive['pages'][$wp_id]['comments'])) {
	$n = count($archive['pages'][$wp_id]['comments']);
	echo '<p class="archive-link"><a href="archive.php?page='.$wp_id.'">'.$n.' comment'.($n > 1 ? 's' : '').' from the former site</a></p>'."\n";
}
echo "</div>\n";
include('include/footer.php');
?>
