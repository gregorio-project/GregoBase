<?php
include('include/db.php');

if(array_key_exists("days", $_GET)) {
	$l = intval($_GET['days']);
} else {
	$l = 15;
}

if(array_key_exists("user", $_GET)) {
	$u = intval($_GET['user']);
} else {
	$u = False;
}

// The technical updates (made on many scores at once by a script) only with ?technical=1
$technical = !empty($_GET['technical']);

$title = 'Updates in the last '.$l.' days'.($u?' by '.user_display_name($u):'');
include('include/header.php');
echo "<h2>".h($title)."</h2>\n";
$params = array(time() - intval($l*24*60*60));
if($u) $params[] = intval($u);
$where = ' WHERE `time` > ?'.($u ? ' AND user_id = ?' : '');
$link = array_filter(array('days' => array_key_exists('days', $_GET) ? $l : null, 'user' => $u ? $u : null));
if($technical) {
	echo '<p>With the technical updates (made on many scores at once). <a href="'.h(u('updates', $link)).'">Without them</a></p>'."\n";
} elseif(db_value('SELECT 1 FROM '.db('changesets').$where.' AND technical = 1 LIMIT 1', $params)) {
	echo '<p>Without the technical updates (made on many scores at once). <a href="'.h(u('updates', $link + array('technical' => 1))).'" rel="nofollow">With them</a></p>'."\n";
}
$sql1 = 'SELECT * FROM '.db('changesets').$where.($technical ? '' : ' AND technical = 0').' ORDER BY `time` DESC';
$req1 = db_query($sql1, $params);
$mod = array();
while($m = $req1->fetch()) {
	$d = date("Y-m-d",$m['time']);
	if(!array_key_exists($d,$mod)) $mod[$d] = array();
	$mod[$d][] = $m;
}
foreach($mod as $d => $ml) {
	echo "<h4>".$d."</h4>\n";
	echo "<ul>\n";
	foreach($ml as $m) {
		$t = chant_from_id($m['chant_id']);
		if($t) {
			echo "<li>".' <a href="'.u('chant/'.$m['chant_id']).'">'.format_incipit($t[1])."</a><br />\n";
			echo "<i>".htmlspecialchars($m['comment'] ?? '').'</i>'.($u > ''?"":' <span class="version">(<a href="'.h(u('updates', array('user' => intval($m['user_id'])) + ($technical ? array('technical' => 1) : array()))).'">'.user_display_name($m['user_id'])."</a>)</span>")."</li>\n";
		}
	}
	echo "</ul>\n";
}
include('include/footer.php');
?>
