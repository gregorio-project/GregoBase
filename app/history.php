<?php
include('include/db.php');
include('include/finediff.php');

// /chant/<id>/history/<time>/<user>
if(isset($_GET['id'], $_GET['time'], $_GET['user'])) {
	$chgset = array((string)$_GET['time'], (string)$_GET['id'], (string)$_GET['user']);
} else {
	die('No changeset');
}
$sql1 = 'SELECT * FROM '.db('chants').' WHERE id = ?';
$req1 = db_query($sql1, [intval($chgset[1])]);
$c = $req1->fetch();
$sql1 = 'SELECT * FROM '.db('changesets').' WHERE `chant_id` = ? AND `time` > ? ORDER BY `time` DESC';
$req1 = db_query($sql1, [intval($chgset[1]), intval($chgset[0])]);
while($n = $req1->fetch()) {
	$sql2 = 'SELECT * FROM '.db('changes').' WHERE changeset = ? ORDER BY field';
	$req2 = db_query($sql2, [intval($n['time']).'|'.intval($n['chant_id']).'|'.intval($n['user_id'])]);
	while($o = $req2->fetch()) {
		$c[$o['field']] = $o['changed'];
	}
}

$title = 'History - '.($c['incipit'] ?? '');
include('include/header.php');
echo "<h2>".h($title)."</h2>\n";
$sql1 = 'SELECT * FROM '.db('changesets').' WHERE `user_id` = ? AND `chant_id` = ? AND `time` = ?';
$req1 = db_query($sql1, [intval($chgset[2]), intval($chgset[1]), intval($chgset[0])]);
$m = $req1->fetch();
if($m) {
	echo "<h4>".date("M d, Y",$m['time'])." (".user_display_name($m['user_id']).(($m['agent'] ?? '') > '' ? ' via '.h($m['agent']).' (API)' : '').")</h4>\n";
	if(($m['batch_id'] ?? null) > 0) echo '<p class="version">Part of <a href="'.u('batch/'.intval($m['batch_id'])).'">API batch '.intval($m['batch_id'])."</a></p>\n";
	echo "<p>".h($m['comment'])."</p>\n";
}
// A list of tags as JSON, sorted like chant_edit.php does. Older changesets stored it as an object
// (natcasesort kept the keys), so both sides of the diff are rewritten the same way.
function tags_text($tags) {
	$tags = array_values(array_map('strval', $tags));
	sort($tags, SORT_NATURAL | SORT_FLAG_CASE);
	return json_encode($tags, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
$sql2 = 'SELECT * FROM '.db('changes').' WHERE changeset = ? ORDER BY field';
$req2 = db_query($sql2, [intval($chgset[0]).'|'.intval($chgset[1]).'|'.intval($chgset[2])]);
while($f = $req2->fetch()) {
	echo '<p><i>'.h($f['field'])."</i><br />\n";
	$from_text = $f['changed'];
	if($f['field'] == 'sources') {
		$c_s = array();
		$sql = 'SELECT * FROM '.db('chant_sources').' WHERE chant_id = ?';
		$req = db_query($sql, [intval($chgset[1])]);
		while ($s = $req->fetch()) {
			$c_s[] = $s;
		}
		$to_text = json_encode($c_s);
	} elseif($f['field'] == 'tags') {
		$tags = array();
		$sql = 'SELECT * FROM '.db('chant_tags').' WHERE chant_id = ?';
		$req = db_query($sql, [intval($chgset[1])]);
		while ($t = $req->fetch()) {
			$sql1 = 'SELECT * FROM '.db('tags').' WHERE id = ?';
			$req1 = db_query($sql1, [intval($t['tag_id'])]);
			$tt = $req1->fetch();
			$tags[] = $tt['tag'];
		}
		$to_text = tags_text($tags);
		$from_tags = json_decode($from_text, true);
		if(is_array($from_tags)) $from_text = tags_text($from_tags);
	} else {
		$to_text = $c[$f['field']] ?? '';
	}
	$diff = new FineDiff($from_text, $to_text, FineDiff::$wordGranularity);
	$opcodes = FineDiff::getDiffOpcodes($from_text, $to_text);
	echo '<tt>'.FineDiff::renderDiffToHTMLFromOpcodes($from_text, $opcodes)."</tt></p>\n";
}
echo "</ul>\n";
include('include/footer.php');
?>
