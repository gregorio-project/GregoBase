<?php
/*
 * A batch of the write API: who sent it, the chants it changed (with their history), and its revert
 * (by its author or an admin): every chant gets back its values from before the batch, by a new changeset.
 */
include('include/db.php');
require_once('include/readonly.php');
require_once('include/api_write.php');

$b = db_row('SELECT * FROM '.db('api_batches').' WHERE id = ?', [intval($_GET['id'] ?? 0)]);
if(!$b) {
	http_response_code(404);
	die('No such batch');
}
$token = db_row('SELECT * FROM '.db('api_tokens').' WHERE id = ?', [(int)$b['token_id']]);
$agent = $token && $token['kind'] === 'agent' ? $token['agent'] : null;
$prepared_with = !$agent && ($b['agent'] ?? '') > '' ? $b['agent'] : null; // AI named by the person (/upload)
// A changeset with former values is a change (one without added a chant, which a revert keeps)
$changes = (int)db_value('SELECT COUNT(*) FROM '.db('changesets').' cs WHERE cs.batch_id = ? AND EXISTS (SELECT 1 FROM '.db('changes').' ch WHERE ch.changeset = CONCAT(cs.time, \'|\', cs.chant_id, \'|\', cs.user_id))', [(int)$b['id']]);
$can_revert = $changes > 0 && $logged_in && !GB_READONLY && !$b['reverted'] && ((int)$b['user_id'] === (int)$current_user->ID || gb_can($current_user, 'batches'));

$result = null;
if($_SERVER['REQUEST_METHOD'] === 'POST' && $can_revert && csrf_check($_POST, 'batch-revert-'.intval($b['id']))) {
	$result = gb_api_batch_revert((int)$b['id'], (int)$current_user->ID, null, false);
	$b = db_row('SELECT * FROM '.db('api_batches').' WHERE id = ?', [(int)$b['id']]);
	$can_revert = false;
}

$title = 'API batch '.intval($b['id']);
include('include/header.php');
echo '<h2>'.h($title)."</h2>\n";
echo '<p>Sent on '.date('Y-m-d H:i', $b['created']).' by '.h($agent ? gb_api_author_label($b['user_id'], $agent) : gb_api_author_label($b['user_id'], $prepared_with, 0)).', '.intval($b['operations']).' operation(s).'
	.($b['comment'] > '' ? '<br /><i>'.h($b['comment']).'</i>' : '')."</p>\n";
if($b['reverted']) echo '<p><b>Reverted</b> on '.date('Y-m-d H:i', $b['reverted']).' by '.user_display_name($b['reverted_by']).".</p>\n";
if($result) {
	echo '<p>'.count($result['reverted']).' chant(s) reverted.</p>';
	if($result['skipped']) {
		echo "<p>Left as they are:</p><ul>\n";
		foreach($result['skipped'] as $s) echo '<li><a href="'.u('chant/'.$s['chant_id']).'">#'.intval($s['chant_id']).'</a>: '.h($s['reason'])."</li>\n";
		echo "</ul>\n";
	}
}
echo "<ul>\n";
foreach(db_all('SELECT * FROM '.db('changesets').' WHERE batch_id = ? ORDER BY time, chant_id', [(int)$b['id']]) as $m) {
	$t = chant_from_id($m['chant_id']);
	echo '<li><a href="'.u('chant/'.$m['chant_id']).'">'.($t ? format_incipit($t[1]) : '#'.intval($m['chant_id'])).'</a>: <i>'.h($m['comment'] ?? '').'</i>'
		.' <a href="'.u('chant/'.$m['chant_id'].'/history/'.intval($m['time']).'/'.intval($m['user_id'])).'">changes</a>'."</li>\n";
}
echo "</ul>\n";
if($can_revert) {
	echo '<form action="'.u('batch/'.intval($b['id'])).'" method="post">'.csrf_field('batch-revert-'.intval($b['id']))
		.'<p><input type="submit" value="Revert the whole batch" /> <span class="version">Each chant gets back its values from before the batch (the history keeps everything). Chants changed since are left as they are, and chants added by the batch are kept (nothing is deleted).</span></p></form>'."\n";
}
include('include/footer.php');
