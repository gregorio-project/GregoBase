<?php
/*
 * Import of a PDF into the page images of a source (include/source_pdf.php), for the editors and
 * administrators: /source/<id>/import.
 *   GET            the page: images and labels of the source, state of the last import, upload form
 *   GET ?status=1  state of the last import (JSON), followed by the page while the PDF worker runs
 *   POST action=start, chunk, finish (JSON, sent by gregobase.js, also from the form of the source), cancel (form)
 */
include('include/db.php');
require_once('include/readonly.php');
require_once('include/source_pdf.php');

$id = intval($_GET['id'] ?? 0);
$source = db_row('SELECT * FROM '.db('sources').' WHERE id = ?', [$id]);
$allowed = gb_can_edit_sources($current_user);
$root = dirname(__DIR__);

function gb_import_json($data, $code = 200) {
	http_response_code($code);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($data);
	exit;
}

function gb_import_state($import) {
	if(!$import) return null;
	return array(
		'id' => (int)$import['id'], 'status' => $import['status'], 'mode' => $import['mode'],
		'received' => (int)$import['received'], 'size' => (int)$import['size'],
		'pages_done' => (int)$import['pages_done'], 'pdf_pages' => $import['pdf_pages'] === null ? null : (int)$import['pdf_pages'],
		'error' => $import['error'], 'worker' => gb_pdf_worker_alive(),
	);
}

if($source && $allowed && ($_GET['status'] ?? '') === '1') {
	gb_import_json(gb_import_state(gb_pdf_last_import($id)));
}

$pages = json_decode($source['pages'] ?? '', true);
if(!is_array($pages)) $pages = array();

if($source && $allowed && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = (string)($_POST['action'] ?? '');
	if(!csrf_check($_POST, 'import-'.$id)) {
		if($action === 'cancel') {
			header('Location: '.u('source/'.$id.'/import'), true, 303);
			exit;
		}
		gb_import_json(array('error' => 'Your session has expired: reload the page.'), 403);
	}
	if($action === 'start') {
		if(gb_pdf_current_import($id)) gb_import_json(array('error' => 'An import of this source is already under way.'), 409);
		$mode = in_array($_POST['mode'] ?? '', array('replace', 'images', 'insert'), true) ? $_POST['mode'] : 'replace';
		$position = 0;
		if($mode === 'insert') {
			$before = (int)($_POST['before'] ?? 0); // image number, from 1; count + 1: at the end
			$slots = gb_pdf_slots($pages, gb_source_image_count($root, $id));
			if($before < 1 || $before > $slots + 1) gb_import_json(array('error' => 'Insert before an image between 1 and '.($slots + 1).'.'), 400);
			$position = $before - 1;
		}
		list($rules, $errors) = gb_pdf_parse_rules($_POST['from'] ?? array(), $_POST['label'] ?? array());
		if($errors) gb_import_json(array('error' => html_entity_decode(strip_tags(implode(' ', $errors)))), 400);
		$size = (int)($_POST['size'] ?? 0);
		if($size < 1) gb_import_json(array('error' => 'Choose a PDF file.'), 400);
		if($size > gb_pdf_max_bytes()) gb_import_json(array('error' => 'The PDF is larger than '.intdiv(gb_pdf_max_bytes(), 1048576).' MB.'), 400);
		$import = gb_pdf_start($id, $current_user->ID, $mode, $position, $rules, !empty($_POST['color']), $size);
		gb_import_json(array('id' => (int)$import['id'], 'chunk' => gb_pdf_chunk_size()));
	}
	$import = gb_pdf_import($_POST['import'] ?? 0);
	if(!$import || (int)$import['source_id'] !== $id) gb_import_json(array('error' => 'Unknown import.'), 404);
	if($action === 'chunk') {
		if(!isset($_FILES['chunk']) || $_FILES['chunk']['error'] !== UPLOAD_ERR_OK) gb_import_json(array('error' => 'The chunk didn\'t arrive.'), 400);
		$error = gb_pdf_append($import, $_FILES['chunk']['tmp_name'], (int)($_POST['offset'] ?? -1));
		if($error) {
			gb_pdf_cancel($import);
			gb_import_json(array('error' => $error), 400);
		}
		gb_import_json(array('received' => (int)gb_pdf_import($import['id'])['received']));
	}
	if($action === 'finish') {
		$error = gb_pdf_queue($import);
		if($error) gb_import_json(array('error' => $error), 400);
		gb_import_json(array('queued' => true));
	}
	if($action === 'cancel') {
		gb_pdf_cancel($import);
		header('Location: '.u('source/'.$id.'/import'), true, 303);
		exit;
	}
	gb_import_json(array('error' => 'Unknown action.'), 400);
}

$title = $source ? 'Page images of '.$source['title'] : 'Unknown source';
if(!$source) http_response_code(404);
include('include/header.php');
if(!$source) {
	echo "<p>There is no source ".intval($id).".</p>\n";
} elseif(GB_READONLY) {
	echo "<p>The site is read-only for now.</p>\n";
} elseif(!$logged_in) {
	echo '<p>Please <a href="'.h(u('login', array('redirect_to' => gb_current_path()))).'">log in</a>.</p>'."\n";
} elseif(!$allowed) {
	echo "<p>Only the editors and administrators can change the page images.</p>\n";
} else {
	$last = gb_pdf_last_import($id);
	template('source_import', array(
		'id' => $id,
		'source' => $source,
		'label_count' => count($pages),
		'image_count' => gb_source_image_count($root, $id),
		'last' => gb_import_state($last),
		'busy' => (bool)gb_pdf_current_import($id),
		'max_mb' => intdiv(gb_pdf_max_bytes(), 1048576),
		'used_labels' => gb_pdf_used_labels($id, $pages),
	));
}
include('include/footer.php');
