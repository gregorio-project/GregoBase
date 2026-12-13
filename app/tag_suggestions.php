<?php
/*
 * Suggestions for the tag fields of the edit form (gregobase.js): up to 20 existing tags that contain
 * the typed text (q), as a JSON list of names. The collation of the tags table ignores case and accents;
 * the ligatures æ and œ are also matched by ae and oe (and the other way round), since both spellings are used.
 */
include('include/db.php');
header('Content-Type: application/json; charset=utf-8');

$query = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
if($query === '') {
	echo '[]';
	exit;
}
$ligatures = array('æ' => 'ae', 'Æ' => 'Ae', 'œ' => 'oe', 'Œ' => 'Oe');
$tag = '`tag`';
foreach($ligatures as $l => $s) $tag = "REPLACE($tag, '$l', '$s')";
echo json_encode(db_column('SELECT `tag` FROM '.db('tags').' WHERE LOCATE(?, '.$tag.') > 0 ORDER BY `tag` LIMIT 20',
	[strtr($query, $ligatures)]), JSON_UNESCAPED_UNICODE);
