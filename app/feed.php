<?php
// The <id> of the feed and of its entries keep the former addresses: feed readers know the entries by them
include('include/db.php');
require_once('include/functions.php');
$dir = htmlspecialchars(gb_base_url(), ENT_QUOTES | ENT_XML1, 'UTF-8');
header('Content-Type:application/atom+xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="utf-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">

<id>'.$dir.'scores.php</id>
<title>GregoBase</title>
<subtitle>A database of gregorian scores</subtitle>
<link href="'.$dir.'scores" />
<link href="'.$dir.'feed" rel="self" />
';

$start = array_key_exists('start-index', $_GET)?intval($_GET['start-index']):0;
$max = array_key_exists('max-results', $_GET)?intval($_GET['max-results']):50;
$start = max(0, $start);
$max = min(max(1, $max), 500);

// The technical updates (made on many scores at once by a script) only with ?technical=1
$sql1 = 'SELECT * FROM '.db('changesets').(empty($_GET['technical']) ? ' WHERE technical = 0' : '').' ORDER BY `time` DESC LIMIT ?,?';
$req1 = db_query($sql1, [intval($start), intval($max)]);

$m = $req1->fetch();
if($m) {
echo '<updated>'.date(DATE_ATOM,$m['time']).'</updated>

';
echo '<entry>
	<title type="html">'.h(chant_from_id($m['chant_id'])[1] ?? '').'</title>
	<link href="'.$dir.'chant/'.$m['chant_id'].'" />
	<summary>'.htmlspecialchars($m['comment'] ?? '').'</summary>
	<updated>'.date(DATE_ATOM,$m['time']).'</updated>
	<author>
		<name>'.user_display_name($m['user_id']).'</name>
	</author>
	<id>'.$dir.'history.php?changeset='.$m['time'].'%7C'.$m['chant_id'].'%7C'.$m['user_id'].'</id>
</entry>

';
}

while($m = $req1->fetch()) {
	$t = chant_from_id($m['chant_id']);
	if($t) {
		echo '<entry>
	<title type="html">'.h($t[1]).'</title>
	<link href="'.$dir.'chant/'.$m['chant_id'].'" />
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
