<?php
/*
 * Suggestions for the tag fields of the edit form, and for the tags and versions of the search (gregobase.js):
 * up to 20 existing names that contain the typed text (q), as a JSON list. The collation of the tables ignores
 * case and accents; the ligatures æ and œ are also matched by ae and oe (and the other way round), since both
 * spellings are used. The versions come with the most used ones first.
 *
 *   /tags/suggestions, /versions/suggestions
 */
include('include/db.php');
header('Content-Type: application/json; charset=utf-8');

$query = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
if($query === '') {
	echo '[]';
	exit;
}
list($table, $column, $order) = array('tags' => array('tags', 'tag', '`tag`'), 'versions' => array('chants', 'version', 'COUNT(*) DESC, `version`'))[$_GET['of']];
$ligatures = array('æ' => 'ae', 'Æ' => 'Ae', 'œ' => 'oe', 'Œ' => 'Oe');
$name = '`'.$column.'`';
foreach($ligatures as $l => $s) $name = "REPLACE($name, '$l', '$s')";
echo json_encode(db_column('SELECT `'.$column.'` FROM '.db($table).' WHERE LOCATE(?, '.$name.') > 0 GROUP BY `'.$column.'` ORDER BY '.$order.' LIMIT 20',
	[strtr($query, $ligatures)]), JSON_UNESCAPED_UNICODE);
