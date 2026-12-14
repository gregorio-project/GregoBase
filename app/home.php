<?php
// Home page (News), and the addresses of the former WordPress site
require_once('include/pages.php');

// ?page_id=2, ?p=28, ?feed=rss2... (WordPress without "pretty" permalinks)
if(isset($_GET['page_id'])) {
	$name = array_search((int)$_GET['page_id'], GB_PAGES, true);
	foreach(GB_MOVED_PAGES as $moved) {
		if($moved[1] === (int)$_GET['page_id']) $name = $moved[0];
	}
	header('Location: '.($name !== false && $name !== 'news' ? u($name) : u()), true, 301);
	exit;
}
if(isset($_GET['p']) || isset($_GET['cat']) || isset($_GET['m']) || isset($_GET['author'])) {
	// Blog posts (not kept: discussions are on the forum)
	header('Location: '.u(), true, 301);
	exit;
}
if(isset($_GET['feed'])) {
	header('Location: '.u('feed'), true, 301);
	exit;
}

include('include/db.php');
list($title, $html) = gb_render_page('news');
include('include/header.php');
echo '<div class="page">'."\n<h2>".h($title)."</h2>\n".$html;
echo "</div>\n";
include('include/footer.php');
?>
