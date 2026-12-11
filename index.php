<?php
// Home page (News), and the addresses of the former WordPress site
require_once('include/pages.php');

// ?page_id=2, ?p=28, ?feed=rss2... (WordPress without "pretty" permalinks)
if(isset($_GET['page_id'])) {
	$name = array_search((int)$_GET['page_id'], GB_PAGES, true);
	header('Location: '.($name !== false && $name !== 'news' ? 'page.php?p='.$name : './'), true, 301);
	exit;
}
if(isset($_GET['p']) || isset($_GET['cat']) || isset($_GET['m']) || isset($_GET['author'])) {
	header('Location: archive.php'.(isset($_GET['p']) ? '?post='.(int)$_GET['p'] : ''), true, 301);
	exit;
}
if(isset($_GET['feed'])) {
	header('Location: feed.php', true, 301);
	exit;
}

include('include/db.php');
list($title, $html) = gb_render_page('news');
include('include/header.php');
echo '<div class="page">'."\n<h2>".h($title)."</h2>\n".$html;
$archive = gb_wp_archive();
if($archive['posts']) {
	echo "<h3>Earlier posts</h3>\n<ul>\n";
	foreach($archive['posts'] as $id => $p) {
		echo '<li><a href="archive.php?post='.(int)$id.'">'.h($p['title']).'</a> <span class="version">('.gb_format_date($p['date']).")</span></li>\n";
	}
	echo "</ul>\n";
}
echo "</div>\n";
include('include/footer.php');
?>
