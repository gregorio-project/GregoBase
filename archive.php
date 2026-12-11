<?php
// Blog posts and comments of the former WordPress site (read-only, see deploy/wp-archive.php)
include('include/db.php');
require_once('include/pages.php');

$archive = gb_wp_archive();
$item = null;
if(isset($_GET['post']) && isset($archive['posts'][(int)$_GET['post']])) {
	$item = $archive['posts'][(int)$_GET['post']];
} elseif(isset($_GET['page']) && isset($archive['pages'][(int)$_GET['page']])) {
	$item = $archive['pages'][(int)$_GET['page']];
	$name = array_search((int)$_GET['page'], GB_PAGES, true);
}

function archive_comments($comments, $parent = 0) {
	$out = '';
	foreach($comments as $c) {
		if((int)$c['parent'] !== $parent) continue;
		$out .= '<li id="comment-'.(int)$c['id'].'"><p class="comment-meta"><b>'.h($c['author']).'</b> <span class="version">'
			.gb_format_date($c['date'])."</span></p>\n".'<div class="comment-text">'.$c['content']."</div>\n"
			.archive_comments($comments, (int)$c['id'])."</li>\n";
	}
	return $out > '' ? "<ul class=\"comments\">\n$out</ul>\n" : '';
}

if($item) {
	$title = $item['title'];
	include('include/header.php');
	echo "<div class=\"page\">\n<p class=\"archive-note\">Archive of the former site (".(isset($name) && $name !== false
		? 'current version of this page: <a href="page.php?p='.$name.'">'.h($item['title']).'</a>' : 'comments are closed')
		.").</p>\n<h2>".h($item['title'])."</h2>\n";
	if(isset($item['date'])) echo '<p class="version">'.gb_format_date($item['date'])."</p>\n";
	if(isset($item['content'])) echo $item['content']."\n";
	if($item['comments']) {
		echo '<h3 id="comments">'.count($item['comments']).' comment'.(count($item['comments']) > 1 ? 's' : '')."</h3>\n";
		// Replies to a comment that isn't archived are shown at the first level
		$ids = array_column($item['comments'], 'id');
		foreach($item['comments'] as $k => $c) {
			if($c['parent'] && !in_array($c['parent'], $ids)) $item['comments'][$k]['parent'] = 0;
		}
		echo archive_comments($item['comments']);
	}
	echo "</div>\n";
} else {
	if(isset($_GET['post']) || isset($_GET['page'])) http_response_code(404);
	$title = 'Archive';
	include('include/header.php');
	echo "<div class=\"page\">\n<h2>Archive of the former site</h2>\n";
	echo "<p>Until 2026, GregoBase had a blog with comments. Discussions now take place on the <a href=\"https://gregobase.discourse.group\">forum</a>.</p>\n";
	if($archive['posts']) {
		echo "<h3>Posts</h3>\n<ul>\n";
		foreach($archive['posts'] as $id => $p) {
			echo '<li><a href="archive.php?post='.(int)$id.'">'.h($p['title']).'</a> <span class="version">('.gb_format_date($p['date'])
				.(count($p['comments']) ? ', '.count($p['comments']).' comments' : '').")</span></li>\n";
		}
		echo "</ul>\n";
	}
	$pages = array_filter($archive['pages'], function($p) { return count($p['comments']) > 0; });
	if($pages) {
		echo "<h3>Comments on the pages</h3>\n<ul>\n";
		foreach($pages as $id => $p) {
			echo '<li><a href="archive.php?page='.(int)$id.'">'.h($p['title']).'</a> <span class="version">('.count($p['comments'])." comments)</span></li>\n";
		}
		echo "</ul>\n";
	}
	if(!$archive['posts'] && !$pages) echo "<p>The archive is empty.</p>\n";
	echo "</div>\n";
}
include('include/footer.php');
?>
