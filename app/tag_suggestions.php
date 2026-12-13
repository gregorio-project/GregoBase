<?php
/*
 * Suggestions for the tag fields of the edit form (gregobase.js): up to 20 existing tags that contain
 * the typed text (q), as a JSON list of names. The collation of the tags table ignores case and accents.
 */
include('include/db.php');
header('Content-Type: application/json; charset=utf-8');

$query = trim((string)($_GET['q'] ?? ''));
echo json_encode($query === '' ? array()
	: db_column('SELECT `tag` FROM '.db('tags').' WHERE LOCATE(?, `tag`) > 0 ORDER BY `tag` LIMIT 20', [$query]));
