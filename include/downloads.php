<?php
// Files of the nightly export (deploy/export.php), listed in downloads/index.json

function gb_downloads_index() {
	static $index = false;
	if($index === false) {
		$f = dirname(__DIR__).'/downloads/index.json';
		$index = is_file($f) ? json_decode(file_get_contents($f), true) : null;
	}
	return $index;
}

function gb_download_file($path) {
	$index = gb_downloads_index();
	foreach($index['files'] ?? array() as $f) {
		if($f['path'] === $path) return $f;
	}
	return null;
}

function gb_human_size($bytes) {
	if($bytes >= 1048576) return round($bytes / 1048576, 1).' MB';
	return max(1, round($bytes / 1024)).' kB';
}

// Link to a file of the export, with its size ('' if it isn't there)
function gb_download_link($path, $label) {
	$f = gb_download_file($path);
	if(!$f) return '';
	return '<a href="'.gb_base_path().'downloads/'.h($f['path']).'">'.h($label).'</a> <small>('.gb_human_size($f['size']).')</small>';
}
