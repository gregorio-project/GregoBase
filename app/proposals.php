<?php
/*
 * Proposals of AI agents (GB_API_AGENT_MODE = 'proposals'): every contributor can accept or reject them,
 * except the owner of the token. An accepted proposal is written in the name of the token's account,
 * with the agent and the name of the person who accepted it.
 */
include('include/db.php');
include('include/finediff.php');
require_once('include/readonly.php');
require_once('include/api_write.php');

$message = '';
if($_SERVER['REQUEST_METHOD'] === 'POST' && $logged_in && !GB_READONLY) {
	$pid = (int)($_POST['proposal'] ?? 0);
	if(!csrf_check($_POST, 'proposal-'.$pid)) {
		$message = 'The form has expired. Please try again.';
	} else {
		$r = gb_api_proposal_review($pid, gb_user_by('id', $current_user->ID), ($_POST['decision'] ?? '') === 'accept');
		$message = $r[1];
	}
}

$title = 'Proposals of AI agents';
include('include/header.php');
echo '<h2>'.h($title)."</h2>\n";
if(GB_API_AGENT_MODE !== 'proposals') {
	echo '<p>AI agents '.(GB_API_AGENT_MODE === 'direct' ? 'write directly' : 'can\'t write').' on this site: there are no proposals to review.</p>'."\n";
}
if($message) echo '<p class="message">'.h($message)."</p>\n";
$rows = db_all('SELECT * FROM '.db('api_proposals').' WHERE status = \'pending\' ORDER BY created LIMIT 50');
if(!$rows) echo "<p>No proposal waiting.</p>\n";
foreach($rows as $p) {
	$report = json_decode((string)$p['report'], true) ?: array();
	$chant = $p['chant_id'] ? chant_from_id($p['chant_id']) : null;
	echo '<div class="proposal"><h4>'.($p['chant_id'] ? '<a href="'.u('chant/'.$p['chant_id']).'">'.($chant ? format_incipit($chant[1]) : '#'.intval($p['chant_id'])).'</a>' : 'New score')
		.' <span class="version">('.date('Y-m-d H:i', $p['created']).', '.h(gb_api_author_label($p['user_id'], $p['agent'])).')</span></h4>'."\n";
	echo '<p><i>'.h($p['comment'])."</i></p>\n";
	foreach($report['changes'] ?? array() as $field => $ch) {
		$old = is_array($ch['old']) ? json_encode($ch['old'], JSON_UNESCAPED_UNICODE) : (string)$ch['old'];
		$new = is_array($ch['new']) ? json_encode($ch['new'], JSON_UNESCAPED_UNICODE) : (string)$ch['new'];
		echo '<p><b>'.h($field).'</b></p><p><tt>'.FineDiff::renderDiffToHTMLFromOpcodes($old, FineDiff::getDiffOpcodes($old, $new))."</tt></p>\n";
	}
	if(!empty($report['report']['gregorio'])) {
		$g = $report['report']['gregorio'];
		echo '<p class="version">gregorio: '.intval($g['errors_before']).' error(s) before, '.intval($g['errors_after'])." after</p>\n";
	}
	if($logged_in && !GB_READONLY && (int)$p['user_id'] !== (int)$current_user->ID) {
		foreach(array('accept' => 'Accept', 'reject' => 'Reject') as $d => $label) {
			echo '<form action="'.u('proposals').'" method="post" style="display:inline">'.csrf_field('proposal-'.intval($p['id']))
				.'<input type="hidden" name="proposal" value="'.intval($p['id']).'" /><input type="hidden" name="decision" value="'.$d.'" /><input type="submit" value="'.$label.'" /></form> ';
		}
	} elseif(!$logged_in) {
		echo '<p class="version"><a href="'.h(u('login', array('redirect_to' => u('proposals')))).'">Log in</a> to accept or reject it.</p>';
	}
	echo "</div><hr />\n";
}
include('include/footer.php');
