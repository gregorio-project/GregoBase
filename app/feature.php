<?php
/*
 * Lists of the scores that use a given GABC feature. Not linked from the menu: for the maintainers.
 *   /feature/mgabc   scores in the former mgabc format of Andrew Hinkley (gabc starting with "["),
 *            https://github.com/ahinkley/mgabc
 *   /feature/nabc    scores with neumes (nabc, after "|")
 *   /feature/euouae  scores with an <eu> (EUOUAE) element
 */
include('include/db.php');

$features = array(
	'mgabc' => array('MGABC', '`duplicateof` IS NULL AND `gabc` LIKE ?', '[%'),
	'nabc' => array('nabc', '`duplicateof` IS NULL AND `gabc` LIKE ?', '%|%'),
	'euouae' => array('euouae', '`gabc` LIKE ?', '%<eu>%'),
);
list($title, $where, $like) = $features[$_GET['f']]; // the route only accepts these names

include('include/header.php');
echo '<h2>'.h($title)."</h2>\n";

$req1 = db_query('SELECT id, incipit, `office-part`, version, gabc > "" AS has_gabc FROM '.db('chants').' WHERE '.$where.' ORDER BY incipit ASC', array($like));
echo "<ul class=\"incipit\">\n";
while($c = $req1->fetch()) {
	$incipit = $c['incipit']?format_incipit($c['incipit']):"===";
	echo '<li class="usage-marker '.h($c['office-part']).'">';
	if($c['has_gabc']) {
		echo '<a href="'.u('chant/'.$c['id']).'">'.$incipit."</a>";
	} else {
		echo '<span class="todo">'.$incipit.'</span>';
	}
	echo ' <span class="version">('.h($c['version']).")</span></li>\n";
}
echo "</ul>\n";
include('include/footer.php');
?>
