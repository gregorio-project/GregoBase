<?php
/*
 * Version of gregorio installed on the server, compared with the version
 * stored in gregobase_chants.gregorio_version to offer a re-rendering.
 *
 * Detected with `gregorio -V` and cached for 10 minutes in temp/.
 * It can be forced with define('GREGORIO_CURRENT_VERSION', '6.2.0'); in include/db.php.
 */

function gregorio_current_version() {
	static $version = null;
	if(defined('GREGORIO_CURRENT_VERSION')) return GREGORIO_CURRENT_VERSION;
	if($version !== null) return $version;
	$cache = dirname(__DIR__).'/temp/gregorio_version';
	if(is_file($cache) && filemtime($cache) > time() - 600) {
		$version = trim(file_get_contents($cache));
		return $version;
	}
	$out = array();
	exec('gregorio -V 2>/dev/null', $out);
	# "Gregorio 6.2.0 (kpathsea version 6.4.0)." or "Gregorio 6.2.0."
	if(isset($out[0]) && preg_match('/^Gregorio ([0-9][0-9A-Za-z.\-]*[0-9A-Za-z])/', $out[0], $m)) {
		$version = $m[1];
		@file_put_contents($cache, $version);
	} else {
		$version = '';
	}
	return $version;
}

?>
