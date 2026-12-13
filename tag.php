<?php
include('include/db.php');

$mode = $_GET['mode'] ?? '';

if(array_key_exists("id", $_GET)) {
	$s = intval($_GET['id']);
} else {
	die('No id');
}

$t = db_row('SELECT * FROM '.db('tags').' WHERE `id` = ?', [$s]);

$title = 'Tag - '.($t['tag'] ?? '');

include('include/header.php');

echo "<h2>".h($title)."</h2>\n";

print_mode_filter($mode, array('id' => $s));

$params = array($s);
$where = mode_where_clause($mode, $params);
$chants = db_all('SELECT c.*
	FROM '.db('chants').' c
	INNER JOIN '.db('chant_tags').' ct
		ON ct.chant_id = c.id
	WHERE ct.tag_id = ?
	  AND c.duplicateof IS NULL'.$where, $params);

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
