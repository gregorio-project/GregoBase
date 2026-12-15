<?php
/*
 * Creation, edition and deletion of a source (include/sources_edit.php), for the editors and
 * administrators: /source/new, /source/<id>/edit.
 * The form is handled before any output, so that the redirects after saving always work.
 */
include('include/db.php');
require_once('include/readonly.php');
require_once('include/sources_edit.php');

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

if($allowed && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if(!csrf_check($_POST, 'source-'.$id)) {
		$errors[] = 'Your session has expired or the form is invalid: please send it again.';
	} elseif(isset($_POST['delete'])) {
		if(gb_source_delete($id)) {
			header('Location: '.u('scores'), true, 303);
			exit;
		}
		$errors[] = 'This source can\'t be deleted: '.$chant_count.' chant(s) are linked to it.';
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
			header('Location: '.u('source/'.$id), true, 303);
			exit;
		}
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
	template('source_edit', compact('id', 'values', 'errors', 'warnings', 'orphans', 'chant_count'));
}
include('include/footer.php');
