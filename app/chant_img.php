<?php
/*
 * Image (SVG) of a score, as shown on the chant page.
 *
 * The rendering itself is in include/render.php. When the rendering worker runs
 * (deploy/render-worker.php), a score to render is put in the queue and a placeholder is shown
 * meanwhile; without worker (development), it is rendered here, during the request.
 * A score whose last rendering failed isn't put back in the queue by a mere visit (robots would
 * keep it there): it waits until it is saved again, or rendered again by a logged-in user (force=1).
 *   force=1: render again (logged-in users only: it is expensive)
 *   back=1: then go back to the chant page
 */
include('include/db.php');
require_once('include/readonly.php');
require_once('include/render.php');
require_once('include/render_queue.php');

if(array_key_exists("id", $_GET)) {
	$id = intval($_GET['id']);
} else {
	die('No id');
}

$uri = dirname(__DIR__).'/scores/svg/'.$id.'.svg';
$force = !GB_READONLY && $logged_in && ($_GET['force'] ?? '') == '1';
$back = ($_GET['back'] ?? '') == '1';

if(!is_file($uri) || $force) {
	$c = db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [$id]);
	if(!$c) {
		die('Wrong id');
	}
	if(GB_READONLY) {
		// Nothing is rendered in read-only mode
	} elseif(gb_render_worker_alive()) {
		$job = gb_render_job($id);
		if($force || !$job || !in_array($job['status'], array('queued', 'running', 'error'), true)) {
			gb_render_request($id, $logged_in ? $current_user->ID : null);
		}
		if($back) {
			header('Location: '.u('chant/'.$id));
			exit;
		}
		$job = gb_render_job($id);
		if(!is_file($uri)) {
			placeholder($job && $job['status'] == 'error' ? 'The score could not be rendered' : 'Rendering in progress…');
		}
	} else {
		// No worker: rendered now. The database connection isn't needed meanwhile.
		$pdo = null;
		$result = gb_render_chant($c);
		$pdo = db_connect(HOST, USER, PASSWORD, DATABASE);
		gb_render_record($id, $logged_in ? $current_user->ID : null, $result);
		if($back) {
			header('Location: '.u('chant/'.$id));
			exit;
		}
	}
}
if(!is_file($uri)) {
	error_log('GregoBase rendering of chant '.$id.': no score to show ('.$uri.' is missing)');
	placeholder(GB_READONLY ? 'Not rendered yet' : 'The score could not be rendered', 500);
}
header('Content-Disposition: inline; filename='.$id.'.svg');
header("Content-type: image/svg+xml");
readfile($uri);

// A small SVG with a message, not kept by the browser
function placeholder($text, $code = 200) {
	http_response_code($code);
	header('Content-type: image/svg+xml');
	header('Cache-Control: no-store');
	echo '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="40"><text x="10" y="25" font-family="serif" font-size="16" fill="#888">'
		.htmlspecialchars($text, ENT_XML1).'</text></svg>';
	exit;
}
