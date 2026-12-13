<?php
include('include/db.php');
include('include/txt.php');

$mode = $_GET['mode'] ?? '';

if(array_key_exists("id", $_GET)) {
	$id = (string)$_GET['id'];
} else {
	die('No id');
}

if(!array_key_exists($id,$txt['usage'])) {
	die('Wrong id');
}

$title = 'Usage - '.$txt['usage'][$id];

include('include/header.php');

echo "<h2>$title</h2>\n";
require_once('include/downloads.php');
$zip = gb_download_link('gabc/usage-'.$id.'.zip', 'Download all the GABC files of this usage');
if($zip) echo '<p>'.$zip."</p>\n";
print_mode_filter($mode, array('id' => $id));

$sql1 = 'SELECT * FROM '.db('chants')
	.' WHERE `duplicateof` IS NULL'
	.' AND `office-part` = "'.$id.'"'
	.mode_where_clause($mode)
	.' ORDER BY incipit ASC';

$req1 = $mysqli->query($sql1) or sql_error($sql1);

$chants = array();

while($c = $req1->fetch_assoc()) {
	$chants[] = $c;
}

if(count($chants)) {
	usort($chants, "custom_cmp");
}

echo "<ul>\n";

foreach($chants as $c) {
	$incipit = $c['incipit']?format_incipit($c['incipit']):'░░'.$c['id'].'░░';

	echo '<li>';

	if($c['gabc'] > '') {
		echo '<a href="chant.php?id='.$c['id'].'">'.$incipit."</a>";
	} else {
		echo '<span class="todo">'.$incipit.'</span>';
	}
	echo " <span class=\"version\">(".h($c['version']).")</span></li>\n";
}

echo "</ul>\n";

include('include/footer.php');
?>
