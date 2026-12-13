<?php
/*
 * Version of gregorio installed on the server, compared with the version
 * stored in gregobase_renderings.gregorio_version to offer a re-rendering.
 *
 * chant_img.php writes it to scores/gregorio_version at each rendering, so after
 * an upgrade of gregorio it is up to date from the next rendering on.
 * It can be forced with define('GREGORIO_CURRENT_VERSION', '6.2.0'); in include/config.php.
 */

function gregorio_version_file() {
	return dirname(__DIR__).'/scores/gregorio_version';
}

function gregorio_current_version() {
	if(defined('GREGORIO_CURRENT_VERSION')) return GREGORIO_CURRENT_VERSION;
	$f = gregorio_version_file();
	return is_readable($f) ? trim(file_get_contents($f)) : '';
}

function gregorio_set_current_version($version) {
	if($version > '' && $version != gregorio_current_version()) {
		@file_put_contents(gregorio_version_file(), $version."\n");
	}
}

?>
