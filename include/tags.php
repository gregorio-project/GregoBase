<?php
/*
 * Lists of tags: the most used ones on /scores, all of them on /tags (by initial letter).
 */

// Number of tags shown on /scores
const GB_HOME_TAGS = 40;

// Tags used by at least one chant (duplicates aside), with their number of chants: id, tag, n.
// $limit: only the most used ones. Sorted by name.
function gb_tags_with_counts($limit = null) {
	$sql = 'SELECT t.id, t.tag, COUNT(DISTINCT c.id) AS n FROM '.db('tags').' t
		JOIN '.db('chant_tags').' ct ON ct.tag_id = t.id
		JOIN '.db('chants').' c ON c.id = ct.chant_id AND c.duplicateof IS NULL
		GROUP BY t.id, t.tag';
	if($limit) $sql .= ' ORDER BY n DESC, t.tag LIMIT '.intval($limit);
	$tags = db_all($sql);
	usort($tags, function($a, $b) { return gb_sort_key($a['tag']) <=> gb_sort_key($b['tag']); });
	return $tags;
}

// Key to sort names without regard to case, accents and ligatures: "Æterna" with "Aeterna"
function gb_sort_key($s) {
	$s = strtr(mb_strtolower(trim((string)$s), 'UTF-8'), array('æ' => 'ae', 'œ' => 'oe', 'ǽ' => 'ae'));
	if(class_exists('Normalizer')) {
		$s = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($s, Normalizer::FORM_D));
	}
	return $s;
}

// Letter under which a name is listed: A to Z, '#' for the others (digits, signs)
function gb_index_letter($s) {
	$c = substr(gb_sort_key($s), 0, 1);
	return ($c >= 'a' && $c <= 'z') ? strtoupper($c) : '#';
}

// Tags grouped by letter: letter => list of tags
function gb_tags_by_letter($tags) {
	$groups = array();
	foreach($tags as $t) $groups[gb_index_letter($t['tag'])][] = $t;
	uksort($groups, function($a, $b) { return ($b === '#') <=> ($a === '#') ?: strcmp($a, $b); });
	return $groups;
}
