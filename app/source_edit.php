<?php
/*
 * Creation, edition and deletion of a source (include/sources_edit.php), for the editors and
 * administrators: /source/new, /source/<id>/edit.
 * The form is handled before any output, so that the redirects after saving always work.
 */
include('include/db.php');
require_once('include/readonly.php');
require_once('include/sources_edit.php');
require_once('include/source_pdf.php');

$id = intval($_GET['id'] ?? 0);
$row = $id ? db_row('SELECT * FROM '.db('sources').' WHERE id = ?', [$id]) : null;
if($id && !$row) {
	http_response_code(404);
	$title = 'Unknown source';
	include('include/header.php');
	echo "<p>There is no source ".intval($id).".</p>\n";
	include('include/footer.php');
	exit;
}

$values = gb_source_form_values($row ?? array());
$errors = array();
$warnings = array();
$orphans = array();
$chant_count = $id ? gb_source_chant_count($id) : 0;
$allowed = gb_can_edit_sources($current_user);

// Sent by gregobase.js when a PDF comes with the form: answered in JSON, then the PDF is uploaded to the import
$ajax = !empty($_POST['ajax']);
function gb_source_edit_json($data, $code = 200) {
	http_response_code($code);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($data);
	exit;
}
if($ajax && (!$allowed || $_SERVER['REQUEST_METHOD'] !== 'POST')) gb_source_edit_json(array('errors' => array('Not allowed.')), 403);

if($allowed && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if(!csrf_check($_POST, 'source-'.$id)) {
		$errors[] = 'Your session has expired or the form is invalid: please send it again.';
	} elseif(isset($_POST['delete'])) {
		$error = gb_source_delete($id);
		if($error === null) {
			header('Location: '.u('scores'), true, 303);
			exit;
		}
		$errors[] = h($error);
	} else {
		list($new, $errors, $warnings) = gb_source_validate($_POST, $row);
		$values = array_intersect_key(array_map(function($v) { return is_string($v) ? $v : ''; }, $_POST), $values) + $values;
		if(!$errors && $id) {
			// Saving is refused if a chant of the source would lose its page label (also when the list is emptied);
			// chants whose label was already missing before don't prevent it
			$before = array_map(function($o) { return $o[0].'|'.$o[1]; }, gb_source_orphaned_links($id, $row['pages']));
			foreach(gb_source_orphaned_links($id, $new['pages']) as $o) {
				if(!in_array($o[0].'|'.$o[1], $before, true)) $orphans[] = $o;
			}
			if($orphans) {
				$errors[] = count($orphans).' chant(s) are on page labels that would no longer be in the list (see below): '
					.'keep these labels, or change the page of these chants first.';
			}
		}
		if(!$errors) {
			$id = gb_source_save($id, $new);
			if($ajax) {
				gb_source_edit_json(array('id' => $id, 'url' => u('source/'.$id), 'import' => u('source/'.$id.'/import'),
					'nonce' => csrf_token('import-'.$id)));
			}
			header('Location: '.u('source/'.$id), true, 303);
			exit;
		}
	}
	if($ajax) {
		foreach(array_slice($orphans, 0, 30) as $o) $errors[] = 'Chant <a href="'.u('chant/'.intval($o[0])).'">'.intval($o[0]).'</a>, page '.h($o[1]).'.';
		gb_source_edit_json(array('errors' => $errors, 'warnings' => $warnings), 400);
	}
}

$title = $id ? 'Edit the source '.$row['title'] : 'New source';
include('include/header.php');
if(GB_READONLY) {
	echo "<p>The site is read-only for now.</p>\n";
} elseif(!$logged_in) {
	echo '<p>Please <a href="'.h(u('login', array('redirect_to' => gb_current_path()))).'">log in</a>.</p>'."\n";
} elseif(!$allowed) {
	echo "<p>Only the editors and administrators can edit the sources.</p>\n";
} else {
	$pages = json_decode($row['pages'] ?? '', true) ?: array();
	$label_count = count($pages);
	$image_count = $id ? gb_source_image_count(dirname(__DIR__), $id) : 0;
	$max_mb = intdiv(gb_pdf_max_bytes(), 1048576);
	$used_labels = $id ? gb_pdf_used_labels($id, $pages) : array();
	template('source_edit', compact('id', 'values', 'errors', 'warnings', 'orphans', 'chant_count', 'label_count', 'image_count', 'max_mb', 'used_labels'));
}
include('include/footer.php');
