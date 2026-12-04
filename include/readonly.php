<?php
/*
 * Read-only mode
 *
 * GregoBase is read-only while a file named READONLY exists at the root of the
 * site (next to scores.php): no edits, new scores, problem reports or
 * proofreading. Everything can still be browsed and downloaded.
 *
 *   touch READONLY   -> read-only
 *   rm READONLY      -> normal
 *
 * If the file isn't empty, its text replaces the default notice shown on every page.
 * The mode can also be forced with define('GB_READONLY', true); in include/config.php.
 */

if(!defined('GB_READONLY')) {
	define('GB_READONLY', is_file(dirname(__DIR__).'/READONLY'));
}

function readonly_notice() {
	if(!GB_READONLY) return '';
	$message = is_readable(dirname(__DIR__).'/READONLY') ? trim(file_get_contents(dirname(__DIR__).'/READONLY')) : '';
	if($message == '') {
		$message = 'GregoBase is temporarily in read-only mode: scores can be browsed and downloaded, but not edited.';
	}
	return '<p class="readonly-notice" style="border:1px solid #c00;background:#fee;padding:.5em 1em;">'.nl2br(htmlspecialchars($message))."</p>\n";
}

?>
