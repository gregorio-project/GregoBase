<?php
include('include/db.php');
include('include/finediff.php');

if(array_key_exists("changeset", $_GET)) {
	$chgset = explode('|',$_GET['changeset']);
} else {
	die('No changeset');
}
$sql1 = 'SELECT * FROM '.db('chants').' WHERE id = '.intval($chgset[1]);
$req1 = $mysqli->query($sql1) or sql_error($sql1);
$c = $req1->fetch_assoc();
$sql1 = 'SELECT * FROM '.db('changesets').' WHERE `chant_id` = '.intval($chgset[1]).' AND `time` > '.intval($chgset[0]).' ORDER BY `time` DESC';
$req1 = $mysqli->query($sql1) or sql_error($sql1);
while($n = $req1->fetch_assoc()) {
	$sql2 = 'SELECT * FROM '.db('changes').' WHERE changeset = "'.$n['time'].'|'.$n['chant_id'].'|'.$n['user_id'].'" ORDER BY field';
	$req2 = $mysqli->query($sql2) or sql_error($sql2);
	while($o = $req2->fetch_assoc()) {
		$c[$o['field']] = $o['changed'];
	}
}

$title = 'History - '.h($c['incipit'] ?? '');
include('include/header.php');
echo "<h2>$title</h2>\n";
$sql1 = 'SELECT * FROM '.db('changesets').' WHERE `user_id` = '.intval($chgset[2]).' AND `chant_id` = '.intval($chgset[1]).' AND `time` = '.intval($chgset[0]);
$req1 = $mysqli->query($sql1) or sql_error($sql1);
$m = $req1->fetch_assoc();
if($m) {
	echo "<h4>".date("M d, Y",$m['time'])." (".user_display_name($m['user_id']).")</h4>\n";
	echo "<p>".h($m['comment'])."</p>\n";
}
// A list of tags as JSON, sorted like chant_edit.php does. Older changesets stored it as an object
// (natcasesort kept the keys), so both sides of the diff are rewritten the same way.
function tags_text($tags) {
	$tags = array_values(array_map('strval', $tags));
	sort($tags, SORT_NATURAL | SORT_FLAG_CASE);
	return json_encode($tags, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
$sql2 = 'SELECT * FROM '.db('changes').' WHERE changeset = "'.$mysqli->real_escape_string($_GET['changeset']).'" ORDER BY field';
$req2 = $mysqli->query($sql2) or sql_error($sql2);
while($f = $req2->fetch_assoc()) {
	echo '<p><i>'.h($f['field'])."</i><br />\n";
	$from_text = $f['changed'];
	if($f['field'] == 'sources') {
		$c_s = array();
		$sql = 'SELECT * FROM '.db('chant_sources').' WHERE chant_id = '.intval($chgset[1]);
		$req = $mysqli->query($sql) or sql_error($sql);
		while ($s = $req->fetch_assoc()) {
			$c_s[] = $s;
		}
		$to_text = json_encode($c_s);
	} elseif($f['field'] == 'tags') {
		$tags = array();
		$sql = 'SELECT * FROM '.db('chant_tags').' WHERE chant_id = '.intval($chgset[1]);
		$req = $mysqli->query($sql) or sql_error($sql);
		while ($t = $req->fetch_assoc()) {
			$sql1 = 'SELECT * FROM '.db('tags').' WHERE id = '.intval($t['tag_id']);
			$req1 = $mysqli->query($sql1) or sql_error($sql1);
			$tt = $req1->fetch_assoc();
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
