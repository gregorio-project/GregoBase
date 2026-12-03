<?php
include('include/db.php');

$title = 'MGABC';
include('include/header.php');
echo "<h2>$title</h2>\n";

$sql1 = 'SELECT * FROM '.db('chants').' WHERE `gabc` LIKE "[%" ORDER BY incipit ASC';

$req1 = $mysqli->query($sql1) or sql_error($sql1);
echo "<ul class=\"incipit\">\n";
while($c = $req1->fetch_assoc()) {
	$incipit = $c['incipit']?format_incipit($c['incipit']):"===";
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
