<?php
include('include/db.php');

$mode = $_GET['mode'] ?? '';

if(array_key_exists("letter", $_GET)) {
	$l = (string)$_GET['letter'];
} else {
	die('No letter');
}

$title = 'Incipit - '.h($l);

include('include/header.php');

echo "<h2>$title</h2>\n";

print_mode_filter($mode, array('letter' => $l));

if($l) {
	$sql1 = 'SELECT * FROM '.db('chants')
		.' WHERE `duplicateof` IS NULL'
		.' AND `incipit` LIKE "'.$mysqli->real_escape_string(addcslashes($l, '%_\\')).'%"'
		.mode_where_clause($mode)
		.' ORDER BY incipit ASC';
} else {
	$sql1 = 'SELECT * FROM '.db('chants')
		." WHERE `duplicateof` IS NULL"
		." AND (`incipit` LIKE '' OR UPPER(incipit) REGEXP '^[^A-ZÆŒ].*')"
		.mode_where_clause($mode)
		.' ORDER BY incipit ASC';
}

$req1 = $mysqli->query($sql1) or sql_error($sql1);

$chants = array();

while($c = $req1->fetch_assoc()) {
	$chants[] = $c;
}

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
