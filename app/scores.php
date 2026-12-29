<?php
// Entry points to the chants: incipit, usage, language, notation, source, the most used tags
// (all of them on /tags), with the latest updates
include('include/db.php');
include('include/txt.php');
include('include/sources.php');
require_once('include/readonly.php');
require_once('include/sources_edit.php');
require_once('include/language.php');
require_once('include/tags.php');
$title = 'Home';

$letters = db_column('SELECT DISTINCT UPPER(SUBSTRING(incipit,1,1)) AS letters FROM '.db('chants')." WHERE UPPER(incipit) REGEXP '^[A-ZÆŒ]' ORDER BY letters ASC");

// Usages with chants, by group (Mass, Office, Other uses); an unknown code goes with the other uses
$used = db_column('SELECT DISTINCT `office-part` FROM '.db('chants').' WHERE `office-part` != "" ORDER BY `office-part`');
$usages = array();
foreach($txt['usage_groups'] as $group => $codes) {
	$usages[$group] = array();
	foreach(array_intersect($codes, $used) as $u) $usages[$group][$u] = $txt['usage'][$u];
}
foreach(array_diff($used, array_merge(...array_values($txt['usage_groups']))) as $u) {
	$usages['Other uses'][$u] = $txt['usage'][$u] ?? $u;
}

// Languages other than Latin, with their number of chants (a bilingual chant counts in both)
$languages = gb_language_counts(db_all('SELECT `language`, COUNT(*) AS n FROM '.db('chants').' WHERE `duplicateof` IS NULL GROUP BY `language`'));
unset($languages['la']);

// Notations: the scores with neumes (nabc), same selection as /feature/nabc
$nabc = (int)db_value('SELECT COUNT(*) FROM '.db('chants').' WHERE `duplicateof` IS NULL AND `gabc` LIKE ?', array('%|%'));

// Tags: the most used ones here, all of them on /tags
$tag_count = (int)db_value('SELECT COUNT(DISTINCT ct.tag_id) FROM '.db('chant_tags').' ct JOIN '.db('chants').' c ON c.id = ct.chant_id AND c.duplicateof IS NULL');
$tags = gb_tags_with_counts(GB_HOME_TAGS);

$source_counts = array();
foreach(db_all('SELECT cs.source, COUNT(DISTINCT cs.chant_id) AS n FROM '.db('chant_sources').' cs GROUP BY cs.source') as $r) {
	$source_counts[$r['source']] = (int)$r['n'];
}
$source_list = array();
foreach($sources as $id => $s) {
	if(isset($source_counts[$id]) || $s['pages']) {
		$s['count'] = $source_counts[$id] ?? 0;
		$source_list[$id] = $s;
	}
}
$no_source = (bool)db_value('SELECT 1 FROM '.db('chants').' c WHERE NOT EXISTS (SELECT * FROM '.db('chant_sources').' cs WHERE c.id = cs.chant_id) LIMIT 1');

// The 10 latest changes, by day, without the technical updates (made on many scores at once by a script)
$updates = array();
foreach(db_all('SELECT * FROM '.db('changesets').' WHERE technical = 0 ORDER BY `time` DESC LIMIT 10') as $m) {
	$t = chant_from_id($m['chant_id']);
	if($t) {
		$updates[date("Y-m-d",$m['time'])][] = array('id' => $m['chant_id'], 'incipit' => $t[1], 'comment' => $m['comment'] ?? '');
	}
}

include('include/header.php');
$can_edit_sources = gb_can_edit_sources($current_user);
template('scores', compact('letters', 'usages', 'languages', 'nabc', 'tags', 'tag_count', 'source_list', 'no_source', 'updates', 'can_edit_sources'));
include('include/footer.php');
