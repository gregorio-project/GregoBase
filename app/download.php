<?php
/*
 * Download of a chant: download.php?id=N&format=gabc|pdf|svg|eps|png
 *   &elem=N     GABC element of a chant stored as a list (default: the only one)
 *   &1verse=1   first verse only: without gabc_verses; the images have the tex_verses instead, if any (gb_render_verses)
 *   &view=1     show the GABC in the browser instead of downloading it (issue #3)
 *   &sep=-      words of the file name joined by - instead of _
 *   &options=j,lig  spelling of the GABC text: i|j, u|v, lig|nolig, noaccents|accents3 (include/gabc_spelling.php); nonabc: without the neumes; noheights: without the forced heights of the episemata; norhythm: without the rhythmic signs (Vatican edition);
 *                   firstword-none|solesmes|letter|caps|sc: style of the first word, instead of the one of the chant (include/first_word.php)
 */
include('include/db.php');
include('include/txt.php');
include('include/sources.php');
require_once('include/gabc.php');

function download_error($code, $message) {
	http_response_code($code);
	header('Content-Type: text/plain; charset=UTF-8');
	die($message."\n");
}

if(!array_key_exists('id', $_GET)) download_error(400, 'No id');
$id = intval($_GET['id']);
$firstverse = ($_GET['1verse'] ?? '') == '1';
$suffix = $firstverse ? '.1verse' : '';
$sep = ($_GET['sep'] ?? '_') === '-' ? '-' : '_';

$sql1 = 'SELECT * FROM '.db('chants').' WHERE id = ?';
$req1 = db_query($sql1, [intval($id)]);
$c = $req1->fetch();
if(!$c) download_error(404, 'Wrong id');
if($c['copyrighted']) download_error(403, 'This tune is still under copyright.');

$formats = array('png' => 'image/png', 'pdf' => 'application/pdf', 'svg' => 'image/svg+xml', 'eps' => 'image/x-eps');
$f = (string)($_GET['format'] ?? '');
$filename = gb_chant_filename($c, $sep);

if($f == 'gabc') {
	$gabcs = gb_chant_gabcs($c);
	$elem = array_key_exists('elem', $_GET) ? (int)$_GET['elem'] : null;
	if($elem === null && count($gabcs) > 1) download_error(400, 'This chant has '.count($gabcs).' GABC elements: choose one with &elem=1 to '.count($gabcs));
	$options = gb_parse_gabc_options($_GET['options'] ?? '');
	if($options === false) download_error(400, 'Unknown or incompatible options (one of i/j, u/v, lig/nolig, noaccents/accents3, nonabc, noheights/norhythm, firstword-none/firstword-solesmes/firstword-letter/firstword-caps/firstword-sc)');
	$gabc = gb_gabc_file($c, gb_chant_sources($id), $sources, $elem, $firstverse, $options, gb_base_url().'chant/'.$id);
	if($gabc === null) download_error(404, 'No GABC');
	if($elem !== null && count($gabcs) > 1) $suffix = '.'.$elem.$suffix;
	header('Content-Type: text/plain; charset=UTF-8');
	header('Content-Disposition: '.(($_GET['view'] ?? '') == '1' ? 'inline' : 'attachment').'; filename="'.$filename.$suffix.'.gabc"');
	header('Access-Control-Allow-Origin: *');
	echo $gabc;
} elseif(isset($formats[$f])) {
	$file = dirname(__DIR__).'/scores/'.$f.'/'.$id.$suffix.'.'.$f;
	if(!is_file($file)) download_error(404, 'Not rendered yet: open the chant page first');
	header('Content-Type: '.$formats[$f]);
	header('Content-Disposition: attachment; filename="'.$filename.$suffix.'.'.$f.'"');
	header('Content-Length: '.filesize($file));
	readfile($file);
} else {
	download_error(400, 'Unknown format');
}
