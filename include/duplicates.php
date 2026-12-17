<?php
/*
 * Duplicates and soft-deleted scores (gregobase_chants.duplicateof, see "Duplicates and soft-deleted scores"
 * in README.md): NULL, a score; N > 0, duplicate of score N; -1, soft-deleted.
 *
 *   gb_duplicate_value($v)                   duplicateof as stored => null, -1 or N > 0 (0 reads as null)
 *   gb_duplicate_chain_end($start, $from)    end of the chain of duplicates from score $start
 *   gb_duplicate_target($id, $dup)           where the page of a score leads: null (itself), N, or -1 (the list)
 *   gb_duplicate_cascade($id, $new, ...)     the scores that led to $id follow it to its new score
 */

function gb_duplicate_value($v) {
	if($v === null || $v === false || $v === '') return null;
	$v = (int)$v;
	return $v === 0 ? null : ($v < 0 ? -1 : $v);
}

/*
 * Follows the chain of duplicates from score $start: array(last score, its value: null or -1), or null if the
 * chain comes back to $from or to a score already seen (a loop), or leads to a score that doesn't exist.
 */
function gb_duplicate_chain_end($start, $from = 0) {
	$seen = $from ? array((int)$from => true) : array();
	$next = (int)$start;
	while(true) {
		if(isset($seen[$next]) || count($seen) > 50) return null;
		$seen[$next] = true;
		$row = db_row('SELECT duplicateof FROM '.db('chants').' WHERE id = ?', [$next]);
		if(!$row) return null;
		$dup = gb_duplicate_value($row['duplicateof']);
		if($dup === null || $dup < 0) return array($next, $dup);
		$next = $dup;
	}
}

/*
 * Where the page of score $id (whose duplicateof is $dup) leads: null, the score itself (not a duplicate,
 * or a chain that loops or leads nowhere: shown as it is); N, the score at the end of the chain; -1, soft-deleted,
 * the list of the scores (also when the chain ends on a soft-deleted score).
 */
function gb_duplicate_target($id, $dup) {
	$dup = gb_duplicate_value($dup);
	if($dup === null) return null;
	if($dup < 0) return -1;
	$end = gb_duplicate_chain_end($dup, $id);
	if($end === null) {
		error_log('GregoBase: chain of duplicates from chant '.$id.' loops or leads to a missing chant');
		return null;
	}
	return $end[1] === -1 ? -1 : $end[0];
}

/*
 * Score $id has just become a duplicate of score $new > 0 (the end of its chain): every score whose chain led
 * to $id now leads directly to $new. Each change is in the history of that score (changeset of $user_id, the
 * former value), with $comment. Not used when a score is soft-deleted: the scores that led to it keep pointing
 * to it (their pages lead to the list of the scores while it is soft-deleted), so that restoring it restores them.
 * Returns the changed scores: list of array(id, incipit, former value, always > 0).
 */
function gb_duplicate_cascade($id, $new, $user_id, $comment) {
	$changed = array();
	$seen = array((int)$id => true);
	$level = array((int)$id);
	while($level) {
		$rows = db_all('SELECT id, incipit, duplicateof FROM '.db('chants').' WHERE duplicateof IN ('.db_placeholders($level).') ORDER BY id', $level);
		$level = array();
		foreach($rows as $r) {
			if(isset($seen[(int)$r['id']])) continue;
			$seen[(int)$r['id']] = true;
			$level[] = (int)$r['id'];
			$changed[] = array((int)$r['id'], $r['incipit'], (int)$r['duplicateof']);
		}
	}
	foreach($changed as $c) {
		$t = time();
		while(db_value('SELECT 1 FROM '.db('changesets').' WHERE user_id = ? AND chant_id = ? AND time = ?', [$user_id, $c[0], $t])) $t++;
		db_exec('INSERT INTO '.db('changesets').' (user_id, chant_id, time, comment) VALUES (?, ?, ?, ?)', [$user_id, $c[0], $t, $comment]);
		db_exec('INSERT INTO '.db('changes').' VALUES (?, ?, ?)', [$t.'|'.$c[0].'|'.$user_id, 'duplicateof', (string)$c[2]]);
		db_exec('UPDATE '.db('chants').' SET duplicateof = ? WHERE id = ?', [(int)$new, $c[0]]);
	}
	return $changed;
}
