<?php
include('include/db.php');

$title = 'MGABC';
include('include/header.php');
echo "<h2>$title</h2>\n";

$sql1 = 'SELECT * FROM '.db('chants').' WHERE `gabc` LIKE "[%" ORDER BY incipit ASC';

$req1 = db_query($sql1);
echo "<ul class=\"incipit\">\n";
while($c = $req1->fetch()) {
	$incipit = $c['incipit']?format_incipit($c['incipit']):"===";
	echo '<li class="usage-marker '.h($c['office-part']).'">';
	if($c['gabc'] > '') {
		echo '<a href=\"'.u('chant/'.$c['id']).'\">'.$incipit."</a>";
	} else {
		echo '<span class="todo">'.$incipit.'</span>';
	}
	echo ' <span class="version">('.h($c['version']).")</span></li>\n";
}
echo "</ul>\n";
include('include/footer.php');
?>
