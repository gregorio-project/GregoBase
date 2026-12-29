<?php
/*
 * Editorial decisions on a score, for editors and admins (right "editorial", see /roles):
 * duplicate of another score, soft-deleted, under copyright. Recorded in the history of the score like any change.
 *
 * gregobase_chants.duplicateof: NULL, not a duplicate; > 0, duplicate of that score (its page leads there,
 * following a chain of duplicates); -1, soft-deleted (its page leads to the list of the scores). Either way the
 * score leaves the lists. See "Duplicates and soft-deleted scores" in README.md.
 * When it becomes a duplicate, the scores that led to it follow it: they become duplicates of the same score
 * (include/duplicates.php), each with its own entry in the history; the page lists them. When it is soft-deleted,
 * they keep pointing to it: their pages lead to the list of the scores too, and to it again if it is restored.
 *
 *   /chant/<id>/editorial
 *
 * This page doesn't redirect duplicates (the score page does), so that a duplicate can be undone here.
 */
include('include/db.php');
require_once('include/readonly.php');
require_once('include/duplicates.php');
require_once('include/quality.php');

$id = intval($_GET['id'] ?? 0);
$c = db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [$id]);
if(!$c) {
	http_response_code(404);
	die('Wrong id');
}
if(!$logged_in) gb_redirect(u('login', array('redirect_to' => u('chant/'.$id.'/editorial'))));
$can = gb_can($current_user, 'editorial');

// The value typed in the field: null (empty: not a duplicate), -1 (soft-deleted), the number of a score
// (or its address), or false if it is none of these
function editorial_parse($text) {
	$text = trim((string)$text);
	if($text === '') return null;
	if($text === '-1') return -1;
	if(preg_match('/^[0-9]+$/', $text) || preg_match('#/chant/([0-9]+)(?:[/?\#].*)?$#', $text, $m)) {
		$n = (int)($m[1] ?? $text);
		return $n > 0 ? $n : false;
	}
	return false;
}

$errors = array();
$message = '';
if($can && !GB_READONLY && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$dup_text = trim((string)($_POST['duplicateof'] ?? ''));
	$dup = editorial_parse($dup_text);
	$copyrighted = !empty($_POST['copyrighted']) ? 1 : 0;
	$comment = trim((string)($_POST['comment'] ?? ''));
	$end = null;
	if($dup > 0 && $dup !== $id && db_value('SELECT id FROM '.db('chants').' WHERE id = ?', [$dup])) $end = gb_duplicate_chain_end($dup, $id);
	if(!csrf_check($_POST, 'editorial-'.$id)) {
		$errors[] = 'The form has expired. Please try again.';
	} elseif(mb_strlen($comment) < 10) {
		$errors[] = 'Give the reason in the comment (at least 10 characters): it is shown in the history of the score.';
	} elseif($dup === false) {
		$errors[] = '"'.$dup_text.'" is neither the number (or address) of a score, nor -1 (soft-deleted), nor empty (not a duplicate).';
	} elseif($dup > 0 && $dup === $id) {
		$errors[] = 'A score can\'t be a duplicate of itself.';
	} elseif($dup > 0 && !db_value('SELECT id FROM '.db('chants').' WHERE id = ?', [$dup])) {
		$errors[] = 'There is no score '.$dup.'.';
	} elseif($dup > 0 && $end === null) {
		$errors[] = 'Score '.$dup.' is itself (through other ones) a duplicate of this one: that would make a loop.';
	} elseif($dup > 0 && $end[1] !== null) {
		$errors[] = 'Score '.$dup.' leads to score '.$end[0].', which is soft-deleted: mark this one as soft-deleted (-1) instead, or give another score.';
	} else {
		// A duplicate of a duplicate: of the end of the chain, so that the page leads there at once
		$notice = '';
		if($dup > 0 && $end[0] !== $dup) {
			$notice = ' Score '.$dup.' being a duplicate of score '.$end[0].', this one is marked as a duplicate of score '.$end[0].'.';
			$dup = $end[0];
		}
		$new = array('duplicateof' => $dup ? (string)$dup : '', 'copyrighted' => (string)$copyrighted);
		$old = array();
		foreach($new as $f => $v) {
			if((string)($c[$f] ?? '') !== $v && !($f === 'copyrighted' && (int)$c[$f] === (int)$v)) $old[$f] = (string)($c[$f] ?? '');
		}
		if(!$old) {
			$message = 'No changes made.'.$notice;
		} else {
			$uid = (int)$current_user->ID;
			$pdo->beginTransaction();
			$t = time();
			while(db_value('SELECT 1 FROM '.db('changesets').' WHERE user_id = ? AND chant_id = ? AND time = ?', [$uid, $id, $t])) $t++;
			db_exec('INSERT INTO '.db('changesets').' (user_id, chant_id, time, comment) VALUES (?, ?, ?, ?)', [$uid, $id, $t, $comment]);
			foreach($old as $f => $v) {
				db_exec('INSERT INTO '.db('changes').' VALUES (?, ?, ?)', [$t.'|'.$id.'|'.$uid, $f, $v]);
				db_exec('UPDATE '.db('chants').' SET `'.$f.'` = ? WHERE id = ?', [$f === 'duplicateof' ? $dup : $copyrighted, $id]);
			}
			// The scores that led to this one follow it to its new score (not when it is soft-deleted: they
			// keep pointing to it, so that restoring it restores them)
			$followers = array();
			if(isset($old['duplicateof']) && $dup > 0) {
				$followers = gb_duplicate_cascade($id, $dup, $uid, 'Score '.$id.' became a duplicate of score '.$dup.': '.$comment);
			}
			$pdo->commit();
			if(isset($old['duplicateof'])) gb_quality_recheck_sources($id);
			$c = db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [$id]);
			$message = 'Saved, in the <a href="'.h(u('chant/'.$id.'/history/'.$t.'/'.$uid)).'">history of the score</a>.'.$notice;
			if($followers) {
				$message .= '<br />'.count($followers).' other score(s) led to this one, and are now duplicates of score <a href="'
					.h(u('chant/'.$dup)).'">'.$dup.'</a> (each in its history): '
					.implode(', ', array_map(function($f) {
						return '<a href="'.h(u('chant/'.$f[0].'/editorial')).'">'.$f[0].' '.h($f[1]).'</a> (was a duplicate of '.$f[2].')';
					}, $followers)).'.';
			}
		}
	}
}

$title = 'Editorial - '.$c['incipit'];
include('include/header.php');
echo '<div class="page account-form">'."\n<h2>".h($title)."</h2>\n";
if(!$can) {
	echo '<p>Only editors and administrators can mark a score as a duplicate or under copyright (see <a href="'.u('roles').'">roles</a>). '
		.'You can <a href="'.u('chant/'.$id).'">report the problem</a> on the page of the score.</p>'."\n</div>\n";
	include('include/footer.php');
	exit;
}
echo gb_form_errors($errors).gb_form_message($message);
echo '<p><a href="'.u('chant/'.$id).'">Score '.$id.'</a>'.($c['duplicateof'] > 0 ? ' (its page leads to <a href="'.u('chant/'.intval($c['duplicateof'])).'">score '.intval($c['duplicateof']).'</a>)'
	: ($c['duplicateof'] ? ' (soft-deleted: its page leads to the <a href="'.u('scores').'">list of the scores</a>)' : '')).'</p>'."\n";
$dups = db_all('SELECT id, incipit FROM '.db('chants').' WHERE duplicateof = ? ORDER BY id', [$id]);
if($dups) {
	echo '<p>Marked as duplicates of this score: '.implode(', ', array_map(function($d) {
		return '<a href="'.u('chant/'.intval($d['id']).'/editorial').'">'.intval($d['id']).' '.h($d['incipit']).'</a>';
	}, $dups)).'</p>'."\n";
}
if(GB_READONLY) {
	echo '<p>GregoBase is read-only for now.</p>'."\n";
} else {
	echo '<form action="'.u('chant/'.$id.'/editorial').'" method="post">'.csrf_field('editorial-'.$id).'
<p><label for="duplicateof">Duplicate of score</label> <span class="version">(its number or address; -1: soft-deleted; empty: not a duplicate)</span><br />
<input type="text" name="duplicateof" id="duplicateof" value="'.($c['duplicateof'] ? intval($c['duplicateof']) : '').'" size="30" /></p>
<p><label><input type="checkbox" name="copyrighted" value="1"'.($c['copyrighted'] ? ' checked="checked"' : '').' /> Under copyright: its GABC and images are not served</label></p>
<p><label for="comment">Reason</label> <span class="version">(shown in the history)</span><br /><input type="text" name="comment" id="comment" size="60" required="required" minlength="10" /></p>
<p><input type="submit" value="Save" /></p>
</form>
';
}
echo "</div>\n";
include('include/footer.php');
?>
