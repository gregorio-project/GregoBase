<?php
$sources = array();

foreach(db_all('SELECT * FROM '.db('sources').' ORDER BY year,editor,title') as $s) {
	$pages = json_decode($s['pages'] ?? '');
	if($pages) $pages = array_map('strval', $pages);
	$s['pages'] = $pages;
	$urls = json_decode($s['urls'] ?? '');
	$s['urls'] = $urls;
	$sources[$s['id']] = $s;
}

?>
