<?php
$dir = htmlspecialchars('http'.(empty($_SERVER['HTTPS'])?'':'s').'://'.$_SERVER['HTTP_HOST'].substr($_SERVER['SCRIPT_NAME'],0,-8), ENT_QUOTES | ENT_XML1, 'UTF-8');

include('include/db.php');
require_once('include/functions.php');
header('Content-Type:application/atom+xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="utf-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">

<id>'.$dir.'scores.php</id>
<title>GregoBase</title>
<subtitle>A database of gregorian scores</subtitle>
<link href="'.$dir.'scores.php" />
<link href="'.$dir.'feed.php" rel="self" />
';

$start = array_key_exists('start-index', $_GET)?intval($_GET['start-index']):0;
$max = array_key_exists('max-results', $_GET)?intval($_GET['max-results']):50;
$start = max(0, $start);
$max = min(max(1, $max), 500);

$sql1 = 'SELECT * FROM '.db('changesets').' ORDER BY `time` DESC LIMIT '.$start.','.$max;
$req1 = $mysqli->query($sql1) or sql_error($sql1);

$m = $req1->fetch_assoc();
if($m) {
echo '<updated>'.date(DATE_ATOM,$m['time']).'</updated>

';
echo '<entry>
	<title type="html">'.h(chant_from_id($m['chant_id'])[1] ?? '').'</title>
	<link href="'.$dir.'chant.php?id='.$m['chant_id'].'" />
	<summary>'.htmlspecialchars($m['comment'] ?? '').'</summary>
	<updated>'.date(DATE_ATOM,$m['time']).'</updated>
	<author>
		<name>'.user_display_name($m['user_id']).'</name>
	</author>
	<id>'.$dir.'history.php?changeset='.$m['time'].'%7C'.$m['chant_id'].'%7C'.$m['user_id'].'</id>
</entry>

';
}

while($m = $req1->fetch_assoc()) {
	$t = chant_from_id($m['chant_id']);
	if($t) {
		echo '<entry>
	<title type="html">'.h($t[1]).'</title>
	<link href="'.$dir.'chant.php?id='.$m['chant_id'].'" />
	<summary>'.htmlspecialchars($m['comment'] ?? '').'</summary>
	<updated>'.date(DATE_ATOM,$m['time']).'</updated>
	<author>
		<name>'.user_display_name($m['user_id']).'</name>
	</author>
	<id>'.$dir.'history.php?changeset='.$m['time'].'%7C'.$m['chant_id'].'%7C'.$m['user_id'].'</id>
</entry>
';
	}
}
echo '</feed>';
?>
