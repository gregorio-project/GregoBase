<?php
include('include/db.php');

$mode = $_GET['mode'] ?? '';

if(array_key_exists("letter", $_GET)) {
	$l = (string)$_GET['letter'];
} else {
	die('No letter');
}

$title = 'Incipit - '.$l;

include('include/header.php');

echo "<h2>".h($title)."</h2>\n";

print_mode_filter($mode, array('letter' => $l));

$params = array();
if($l) {
	$params[] = addcslashes($l, '%_\\').'%';
	$where = ' AND `incipit` LIKE ?';
} else {
	$where = " AND (`incipit` LIKE '' OR UPPER(incipit) REGEXP '^[^A-ZÆŒ].*')";
}
$where .= mode_where_clause($mode, $params);
$chants = db_all('SELECT * FROM '.db('chants').' WHERE `duplicateof` IS NULL'.$where.' ORDER BY incipit ASC', $params);

if(count($chants)) {
	usort($chants, "custom_cmp");
}

echo "<ul class=\"incipit\">\n";

foreach($chants as $c) {
	$incipit = $c['incipit']?format_incipit($c['incipit']):'░░'.$c['id'].'░░';

	echo '<li class="usage-marker '.h($c['office-part']).'">';

	if($c['gabc'] > '') {
		echo '<a href="chant.php?id='.$c['id'].'">'.$incipit."</a>";
	} else {
		echo '<span class="todo">'.$incipit.'</span>';
	}

	echo ' <span class="version">('.h($c['version']).")</span></li>\n";
}

echo "</ul>\n";

include('include/footer.php');
?>
