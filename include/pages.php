<?php
/*
 * Text pages of the site: Markdown files in pages/, edited by pull request.
 * The first line may give the title: <!-- title: About -->
 * Raw HTML is allowed in them (they are part of the code, not user input).
 */

require_once(__DIR__.'/vendor/Parsedown.php');

// Name in the URL => former WordPress page ID (?page_id=), for the redirections
const GB_PAGES = array(
	'participate' => 18,
	'about' => 2,
	'gabc' => 53,
	'privacy' => 223,
	'news' => 0,
	'roles' => 0,
);

// Pages removed: name => array(page that replaces it, former WordPress page ID)
// The todo list is on the forum now
const GB_MOVED_PAGES = array(
	'todo' => array('participate', 5),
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
	if(strpos($md, '{{team}}') !== false) $md = str_replace('{{team}}', gb_team_list(), $md);
	$md = strtr($md, array(
		'{{software}}' => gb_software_versions(),
		'{{contact}}' => defined('GB_CONTACT_EMAIL') && GB_CONTACT_EMAIL > ''
			? '<a href="mailto:'.h(GB_CONTACT_EMAIL).'">'.h(GB_CONTACT_EMAIL).'</a>'
			: '[the forum](https://gregobase.discourse.group)',
	));
	$parsedown = new Parsedown();
	return array($title, $parsedown->text($md));
}

// HTML lists of the active administrators and editors, by their display name
function gb_team_list() {
	$rows = db_all('SELECT login, display_name, role FROM '.db('users')
		." WHERE active = 1 AND role IN ('admin', 'editor') ORDER BY display_name, login");
	return gb_team_html($rows);
}

function gb_team_html($rows) {
	$by_role = array('admin' => array(), 'editor' => array());
	foreach($rows as $r) {
		if(!isset($by_role[$r['role']])) continue;
		$by_role[$r['role']][] = trim($r['display_name']) > '' ? trim($r['display_name']) : $r['login'];
	}
	$html = '';
	foreach(array('admin' => 'Administrators', 'editor' => 'Editors') as $role => $label) {
		$html .= '<p><strong>'.$label.'</strong></p>'."\n";
		if(!$by_role[$role]) { $html .= "<p>None for now.</p>\n"; continue; }
		$html .= "<ul>\n";
		foreach($by_role[$role] as $name) $html .= '<li>'.h($name)."</li>\n";
		$html .= "</ul>\n";
	}
	return $html;
}

// Markdown list of the programs used for rendering, refreshed once a day
function gb_software_versions() {
	$cache = dirname(__DIR__).'/scores/software.md';
	if(is_readable($cache) && filemtime($cache) > time() - 86400) return file_get_contents($cache);
	require_once(__DIR__.'/gregorio.php');
	$list = gregorio_current_version() > '' ? '* Gregorio '.gregorio_current_version()."\n" : '';
	// command => array(pattern of its output, format of the line)
	$cmds = array(
		'luatex --version' => array('/(LuaTeX, Version \S+)(?: \((TeX Live [^)]*)\))?/', '%1$s (%2$s)'),
		'gs --version' => array('/^(\d\S*)/m', 'Ghostscript %1$s'),
		'pdfcrop --version' => array('/pdfcrop (\S+) v(\S+)/i', 'PDFCROP %2$s (%1$s)'),
		'mutool -v' => array('/mutool version (\S+)/', 'mutool %1$s'),
	);
	foreach($cmds as $cmd => $c) {
		$out = array();
		@exec($cmd.' 2>&1 < /dev/null', $out);
		if(preg_match($c[0], implode("\n", $out), $m)) {
			$line = vsprintf($c[1], array_pad(array_slice($m, 1), 2, ''));
			$list .= '* '.str_replace(' ()', '', $line)."\n";
		}
	}
	if($list === '') $list = "* (unknown)\n";
	@file_put_contents($cache, $list);
	return $list;
}

?>
