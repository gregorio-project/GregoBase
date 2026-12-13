<?php
/*
 * Lists of the scores that use a given GABC feature. Not linked from the menu: for the maintainers.
 *   /feature/mgabc   scores in the mgabc format inspired by Andrew Hinkley (gabc starting with "["),
 *            https://github.com/ahinkley/mgabc, grouped by kind of content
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

$chants = db_all('SELECT id, incipit, `office-part`, version, gabc FROM '.db('chants').' WHERE '.$where.' ORDER BY incipit ASC', array($like));
// mgabc: one list per kind of content (include/gabc.php)
$groups = array();
if($_GET['f'] == 'mgabc') {
	require_once('include/gabc.php');
	$kinds = array(
		'standard' => 'Usual settings only (linepunctummorashift, clivisalignment), then one GABC',
		'settings' => 'Other gregoriotex settings (spaces, last line, custos…), then one GABC',
		'parts' => 'Several GABC parts',
		'text' => 'TeX with text (rubrics, verses…)',
	);
	foreach($kinds as $k => $label) $groups[$k] = array($label, array());
	foreach($chants as $c) $groups[gb_mgabc_kind($c) ?? 'text'][1][] = $c;
	echo '<ul>';
	foreach($groups as $k => $g) echo '<li><a href="#'.$k.'">'.h($g[0]).'</a> ('.count($g[1]).')</li>';
	echo "</ul>\n";
} else {
	$groups[''] = array(null, $chants);
}
foreach($groups as $k => $g) {
	if($g[0] !== null) echo '<h3 id="'.$k.'">'.h($g[0]).' ('.count($g[1]).")</h3>\n";
	echo "<ul class=\"incipit\">\n";
	foreach($g[1] as $c) {
		$incipit = $c['incipit']?format_incipit($c['incipit']):"===";
		echo '<li class="usage-marker '.h($c['office-part']).'">';
		if($c['gabc'] > '') {
			echo '<a href="'.u('chant/'.$c['id']).'">'.$incipit."</a>";
		} else {
			echo '<span class="todo">'.$incipit.'</span>';
		}
		echo ' <span class="version">('.h($c['version']).")</span></li>\n";
	}
	echo "</ul>\n";
}
include('include/footer.php');
?>
