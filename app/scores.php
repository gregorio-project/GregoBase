<?php
// List of the chants by incipit, usage, tag and source, with the latest updates
include('include/db.php');
include('include/txt.php');
include('include/sources.php');
$title = 'Home';

$letters = db_column('SELECT DISTINCT UPPER(SUBSTRING(incipit,1,1)) AS letters FROM '.db('chants')." WHERE UPPER(incipit) REGEXP '^[A-ZÆŒ]' ORDER BY letters ASC");

$usages = array();
foreach(db_column('SELECT DISTINCT `office-part` FROM '.db('chants').' WHERE `office-part` != "" ORDER BY `office-part`') as $u) {
	$usages[$u] = $txt['usage'][$u] ?? $u;
}

$tags = db_all('SELECT * FROM '.db('tags').' t WHERE EXISTS (SELECT * FROM '.db('chant_tags').' ts WHERE t.id = ts.tag_id) ORDER BY tag');

$used_sources = db_column('SELECT DISTINCT source FROM '.db('chant_sources'));
$source_list = array();
foreach($sources as $id => $s) {
	if(in_array($id, $used_sources) || $s['pages']) {
		$source_list[$id] = $s;
	}
}
$no_source = (bool)db_value('SELECT 1 FROM '.db('chants').' c WHERE NOT EXISTS (SELECT * FROM '.db('chant_sources').' cs WHERE c.id = cs.chant_id) LIMIT 1');

// The 10 latest changes, by day
$updates = array();
foreach(db_all('SELECT * FROM '.db('changesets').' ORDER BY `time` DESC LIMIT 10') as $m) {
	$t = chant_from_id($m['chant_id']);
	if($t) {
		$updates[date("Y-m-d",$m['time'])][] = array('id' => $m['chant_id'], 'incipit' => $t[1], 'comment' => $m['comment'] ?? '');
	}
}

include('include/header.php');
template('scores', compact('letters', 'usages', 'tags', 'source_list', 'no_source', 'updates'));
include('include/footer.php');
