<?php
include('include/db.php');
require_once('include/pages.php');

$name = isset($_GET['p']) ? (string)$_GET['p'] : '';
$page = gb_render_page($name);
if(!$page) {
	http_response_code(404);
	$title = 'Page not found';
	include('include/header.php');
	echo "<h2>$title</h2>\n<p><a href=\"".u()."\">Home</a></p>\n";
	include('include/footer.php');
	exit;
}
list($title, $html) = $page;
include('include/header.php');
echo '<div class="page">'."\n<h2>".h($title)."</h2>\n".$html."\n";
echo "</div>\n";
include('include/footer.php');
?>
