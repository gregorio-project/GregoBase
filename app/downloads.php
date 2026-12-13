<?php
include('include/db.php');
include('include/txt.php');
include('include/sources.php');
require_once('include/downloads.php');

$title = 'Open data';
include('include/header.php');
$index = gb_downloads_index();

echo '<div class="page">'."\n<h2>Open data</h2>\n";
echo '<p>All the transcriptions of GregoBase are in the public domain (<a href="https://creativecommons.org/publicdomain/zero/1.0/">CC0</a>): '
	."download them all at once, or use them in your own programs through the API.</p>\n";

if(!$index) {
	echo "<p><i>The files haven't been generated yet: they are written every night.</i></p>\n";
} else {
	$g = strtotime($index['generated']);
	echo '<p>Generated on '.gmdate('F j, Y \a\t H:i', $g).' UTC, from '.intval($index['counts']['chants']).' chants ('
		.intval($index['counts']['gabc_files_exported']).' with a GABC, without duplicates nor scores under copyright), '
		.intval($index['counts']['sources']).' sources and '.intval($index['counts']['tags'])." tags. Updated every night.</p>\n";

	echo "<h4>GABC files</h4>\n<ul>\n";
	echo '<li>'.gb_download_link('gabc/gregobase-gabc-by-source.zip', 'All the scores, by source')."</li>\n";
	echo '<li>'.gb_download_link('gabc/gregobase-gabc-by-usage.zip', 'All the scores, by usage')."</li>\n";
	echo "</ul>\n";

	echo "<h4>Database</h4>\n<ul>\n";
	echo '<li>'.gb_download_link('gregobase.sql.gz', 'SQL dump').': scores, sources and tags, for MariaDB or MySQL '
		.'(<code>gunzip &lt; gregobase.sql.gz | mariadb <i>database</i></code>). Without accounts nor history of the changes.</li>'."\n";
	echo '<li>'.gb_download_link('gregobase.json.gz', 'JSON').': the same data, with the same records as the API.</li>'."\n";
	echo "</ul>\n";

	echo "<h4>By source</h4>\n<ul>\n";
	foreach($sources as $id => $s) {
		$l = gb_download_link('gabc/source-'.$id.'.zip', ($s['period'] ?: $s['year']).' - '.$s['editor'].' - '.$s['title']);
		if($l) echo '<li>'.$l."</li>\n";
	}
	$l = gb_download_link('gabc/source-none.zip', 'Chants without source');
	if($l) echo '<li>'.$l."</li>\n";
	echo "</ul>\n";

	echo "<h4>By usage</h4>\n<ul>\n";
	foreach($txt['usage'] as $code => $label) {
		$l = gb_download_link('gabc/usage-'.$code.'.zip', $label);
		if($l) echo '<li>'.$l."</li>\n";
	}
	echo "</ul>\n";
	echo '<p><small>The list of these files, with their SHA-256, is in <a href="'.gb_base_path().'downloads/index.json">index.json</a>.</small></p>'."\n";
}

echo "<h4>API</h4>\n";
echo '<p>A read-only JSON API gives the chants, sources and tags, and the chants changed since a date: '
	.'<a href="api/">api/</a>, described in <a href="api/openapi.yaml">OpenAPI</a>. It can be called from any web page (CORS).</p>'."\n";
echo '<p>Each chant page also links to its GABC file, which can be shown in the browser ("view").</p>'."\n";
echo "</div>\n";
include('include/footer.php');
