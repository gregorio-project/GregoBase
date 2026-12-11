<?php
/*
 * Text pages of the site: Markdown files in pages/, edited by pull request.
 * The first line may give the title: <!-- title: About -->
 * Raw HTML is allowed in them (they are part of the code, not user input).
 */

require_once(__DIR__.'/vendor/Parsedown.php');

// Name in the URL => former WordPress page ID (?page_id=), for redirections and archived comments
const GB_PAGES = array(
	'participate' => 18,
	'todo' => 5,
	'about' => 2,
	'gabc' => 53,
	'privacy' => 223,
	'news' => 0,
);

function gb_page_file($name) {
	if(!is_string($name) || !array_key_exists($name, GB_PAGES)) return null;
	$f = dirname(__DIR__).'/pages/'.$name.'.md';
	return is_readable($f) ? $f : null;
}

// array(title, HTML)
function gb_render_page($name) {
	$f = gb_page_file($name);
	if(!$f) return null;
	$md = file_get_contents($f);
	$title = ucfirst($name);
	if(preg_match('/^<!--\s*title:\s*(.*?)\s*-->\s*\n/', $md, $m)) {
		$title = $m[1];
		$md = substr($md, strlen($m[0]));
	}
	$md = strtr($md, array(
		'{{software}}' => gb_software_versions(),
		'{{contact}}' => defined('GB_CONTACT_EMAIL') && GB_CONTACT_EMAIL > ''
			? '<a href="mailto:'.h(GB_CONTACT_EMAIL).'">'.h(GB_CONTACT_EMAIL).'</a>'
			: '[the forum](https://gregobase.discourse.group)',
	));
	$parsedown = new Parsedown();
	return array($title, $parsedown->text($md));
}

// Markdown list of the programs used for rendering, refreshed once a day
function gb_software_versions() {
	$cache = dirname(__DIR__).'/scores/software_versions.md';
	if(is_readable($cache) && filemtime($cache) > time() - 86400) return file_get_contents($cache);
	$cmds = array(
		'gregorio --version' => '/^(gregorio\s.*)$/mi',
		'luatex --version' => '/^(LuaTeX.*)$/m',
		'gs --version' => '/^(\S+)$/m',
		'pdfcrop --version' => '/^(PDFCROP.*)$/m',
		'mutool -v' => '/(mutool version \S+)/',
	);
	$list = '';
	foreach($cmds as $cmd => $re) {
		$out = array();
		@exec($cmd.' 2>&1 < /dev/null', $out, $status);
		if(preg_match($re, implode("\n", $out), $m)) {
			$v = trim($m[1]);
			if($cmd === 'gs --version') $v = 'Ghostscript '.$v;
			$list .= '* '.$v."\n";
		}
	}
	if($list === '') $list = "* (unknown)\n";
	@file_put_contents($cache, $list);
	return $list;
}

// ---------------------------------------------------------------- archive of the former WordPress site

/*
 * deploy/wp-archive.php writes archive/wordpress.json from the WordPress database when WordPress is
 * removed: the blog posts and the comments of the posts and pages (only approved comments, without
 * e-mail or IP addresses).
 */
function gb_wp_archive() {
	static $archive = null;
	if($archive === null) {
		$f = dirname(__DIR__).'/archive/wordpress.json';
		$archive = is_readable($f) ? json_decode(file_get_contents($f), true) : null;
		if(!is_array($archive)) $archive = array('posts' => array(), 'pages' => array());
	}
	return $archive;
}

function gb_format_date($datetime) {
	$t = strtotime($datetime.' UTC');
	return $t ? gmdate('F j, Y', $t) : h($datetime);
}

?>
