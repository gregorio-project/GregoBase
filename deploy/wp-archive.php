<?php
/*
 * Archive of the former WordPress site, used by deploy/migrate.php: blog posts and approved comments
 * of the posts and pages, as shown by archive.php. Comments keep only the author's name, the date and
 * the text (no e-mail, IP or website). Their HTML is reduced to a few harmless tags.
 */

function wp_archive($db, $wp) {
	$a = array('posts' => array(), 'pages' => array());
	$res = $db->query("SELECT ID, post_type, post_title, post_content, post_date_gmt FROM {$wp}posts`
		WHERE post_status = 'publish' AND post_type IN ('post', 'page') ORDER BY post_date_gmt DESC");
	while($p = $res->fetch_assoc()) {
		$item = array('title' => html_entity_decode($p['post_title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'comments' => array());
		if($p['post_type'] == 'post') {
			$item['date'] = $p['post_date_gmt'];
			$item['content'] = wp_archive_post_html($p['post_content']);
			$a['posts'][(int)$p['ID']] = $item;
		} else {
			$a['pages'][(int)$p['ID']] = $item;
		}
	}
	$res = $db->query("SELECT comment_ID, comment_post_ID, comment_parent, comment_author, comment_date_gmt, comment_content
		FROM {$wp}comments` WHERE comment_approved = '1' AND comment_type IN ('', 'comment') ORDER BY comment_date_gmt");
	while($c = $res->fetch_assoc()) {
		$id = (int)$c['comment_post_ID'];
		$kind = isset($a['posts'][$id]) ? 'posts' : (isset($a['pages'][$id]) ? 'pages' : null);
		if(!$kind) continue;
		$a[$kind][$id]['comments'][] = array(
			'id' => (int)$c['comment_ID'],
			'parent' => (int)$c['comment_parent'],
			'author' => trim($c['comment_author']) > '' ? $c['comment_author'] : 'Anonymous',
			'date' => $c['comment_date_gmt'],
			'content' => wp_archive_comment_html($c['comment_content']),
		);
	}
	return $a;
}

// Posts were written by the site's administrators: their HTML is kept, paragraphs added like WordPress
function wp_archive_post_html($s) {
	$s = preg_replace('/<!--\s*\/?wp:.*?-->/s', '', $s); // block editor markers
	$s = preg_replace('#<(script|style|iframe)\b.*?</\1>#is', '', $s);
	$s = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|\S+)/i', '', $s);
	return wp_archive_autop($s);
}

// Comments: everything escaped, then a few tags restored, links without other attributes
function wp_archive_comment_html($s) {
	$s = htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
	$s = preg_replace('#&lt;(/?)(b|i|em|strong|code|blockquote|del|strike|q|cite|ul|ol|li|pre)&gt;#i', '<$1$2>', $s);
	$s = preg_replace('#&lt;a href=(?:&quot;|&\#039;)(https?://[^\s"<>]*?)(?:&quot;|&\#039;)(?:(?!&gt;).)*&gt;#i', '<a href="$1" rel="nofollow noopener ugc">', $s);
	$s = preg_replace('#&lt;/a&gt;#i', '</a>', $s);
	// Unclosed tags would spill over the next comments
	foreach(array('b', 'i', 'em', 'strong', 'code', 'blockquote', 'del', 'strike', 'q', 'cite', 'ul', 'ol', 'li', 'pre', 'a') as $t) {
		$open = preg_match_all('#<'.$t.'[\s>]#i', $s);
		$close = preg_match_all('#</'.$t.'>#i', $s);
		if($open > $close) $s .= str_repeat('</'.$t.'>', $open - $close);
	}
	return wp_archive_autop($s);
}

// Simplified wpautop(): blank lines separate paragraphs, single line breaks become <br />
function wp_archive_autop($s) {
	$s = str_replace(array("\r\n", "\r"), "\n", trim($s));
	if($s === '') return '';
	$blocks = preg_split('/\n\s*\n/', $s);
	$out = '';
	foreach($blocks as $b) {
		$b = trim($b);
		if($b === '') continue;
		if(preg_match('#^<(p|div|ul|ol|h[1-6]|blockquote|pre|table|figure|hr)\b#i', $b)) {
			$out .= $b."\n";
		} else {
			$out .= '<p>'.nl2br($b, false)."</p>\n";
		}
	}
	return $out;
}
?>
