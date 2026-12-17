<?php
include('include/db.php');

$title = 'Reported problems';
include('include/header.php');
echo "<h2>$title</h2>\n";
echo '<p class="version">See also the <a href="'.u('data-quality/gregorio').'">scores where gregorio reports errors</a>, and the other rules of <a href="'.u('data-quality').'">data quality</a>.</p>'."\n";
$sql = 'SELECT * FROM '.db('pleasefix').' WHERE fixed = 0 ORDER BY `time`';
$req = db_query($sql);
if($req->rowCount() > 0) {
	while($fix = $req->fetch()) {
		$t = chant_from_id($fix['chant_id']);
		if($t) {
			echo '<h4><a href="'.u('chant/'.$fix['chant_id']).'">'.format_incipit($t[1])."</a></h4>\n";
			echo "<p><i>".nl2br(htmlspecialchars($fix['pleasefix'])).'</i> <span class="version"> (Reported on '.date("Y-m-d",$fix['time']);
			if($fix['user_id']) {
				echo ' by '.user_display_name($fix['user_id']);
			}
			echo ")</span></p>\n";
		}
	}
} else {
	echo "<p>No problem reported</p>\n";
}
include('include/footer.php');
?>
