<?php /* Data quality (app/quality.php): the checks ($checks), or the scores failing one ($check, $scores, or the HTML
   of their list given by the check, $details_html), and those whose failure was acknowledged ($waived) */ ?>
<div class="page">
<?php
// When a check was last run on the whole base
$state_html = function($s) {
	if($s['live']) return 'Always up to date'.($s['refreshed'] ? '; last refresh '.date('Y-m-d', $s['refreshed']) : '');
	if(!$s['refreshed']) return 'Never run on the whole base: only the scores saved since it exists are checked';
	return 'Last run on the whole base '.date('Y-m-d', $s['refreshed']).($s['outdated'] ? ', <strong>with a former version of the rule</strong>' : '')
		.'; the scores saved since are checked when they are saved';
};
?>
<?php if($check === null): ?>
<h2>Data quality</h2>
<p>The rules below are the standards of the community for the scores of GregoBase. They change as the standards do.
A score is checked when it is saved: if it doesn't follow a rule, it is saved all the same, and the contributor is told.
Click on a number to see the scores.</p>
<table class="quality">
<tr><th>Rule</th><th>Scores that don't follow it</th></tr>
<?php foreach($checks as $c): ?>
<tr><td><a href="<?= u('data-quality/'.$c['name']) ?>"><?= h($c['title']) ?></a><br />
<span class="version"><?= h($c['description']) ?><br /><?= $state_html($c) ?></span></td>
<td class="number"><a href="<?= u('data-quality/'.$c['name']) ?>"><?= $c['count'] ?></a><?php if($c['waived']): ?><br /><span class="version">+ <?= $c['waived'] ?> acknowledged</span><?php endif; ?></td></tr>
<?php endforeach; ?>
</table>
<p class="version">Out of <?= $total ?> scores (without the duplicates and the soft-deleted scores).</p>
<?php else: ?>
<h2>Data quality: <?= h($check['title']) ?></h2>
<p><?= h($check['description']) ?></p>
<p class="version"><?= count($scores) ?> scores don't follow this rule<?= $waived ? ', and '.count($waived).' whose exception was acknowledged' : '' ?>. <?= $state_html($check) ?>.
<?php if($check['page']): ?>Details on the page <a href="<?= u($check['page']) ?>"><?= h($check['page']) ?></a>.<?php endif; ?>
<a href="<?= u('data-quality') ?>">All the rules</a>.</p>
<?php endif; ?>

<?= gb_form_errors($errors) ?>
<?php if($run): ?>
<div class="form-message"><p>Refresh of <?= h($run['label']) ?> on the whole base, asked on <?= date('Y-m-d H:i', (int)$run['requested']) ?><?= $run['by'] > '' ? ' by '.$run['by'] : '' ?>:
<?php if($run['status'] == 'running'): ?>
<?= (int)$run['done'] ?> of <?= (int)$run['total'] ?> scores checked.
<?php else: ?>
waiting for the background worker.
<?php endif; ?>
<?php if(!$run['worker']): ?>
<br /><strong>No background worker is running</strong>: the refresh will be made when it runs again.
<?php endif; ?>
</p></div>
<?php elseif($can_refresh): ?>
<form action="<?= u($check === null ? 'data-quality' : 'data-quality/'.$check['name']) ?>" method="post"><?= csrf_field('quality') ?>
<p><input type="submit" value="<?= $check === null ? 'Refresh all the checks' : 'Refresh this check' ?>" />
<span class="version">on the whole base, in the background (editors)<?= $check === null || $check['name'] == 'gregorio' ? '; after an upgrade of gregorio, it checks every score again: it takes a while' : '' ?></span></p>
</form>
<?php endif; ?>

<?php if($check !== null && $details_html !== null): ?>
<?= $details_html ?>
<?php elseif($check !== null): ?>
<?php
// A score of the list, with the button of an editor to acknowledge its failure, or to cancel that
$score_html = function($s, $action) use ($can_waive, $check) {
	$out = '<h4 id="chant-'.intval($s['id']).'"><a href="'.u('chant/'.intval($s['id'])).'">'.($s['incipit'] > '' ? format_incipit($s['incipit']) : '░░'.intval($s['id']).'░░').'</a>'
		.' <span class="version">'.intval($s['id']).($s['usage'] ? ' · '.h($s['usage']) : '').'</span></h4>'."\n";
	$out .= '<p class="quality-detail">'.h($s['detail']);
	if($can_waive) {
		$out .= ' <form class="quality-waive" action="'.u('data-quality/'.$check['name']).'" method="post">'.csrf_field('quality')
			.'<input type="hidden" name="action" value="'.$action.'" /><input type="hidden" name="chant" value="'.intval($s['id']).'" />'
			.'<button type="submit" title="'.($action == 'waive' ? 'This score is right as it is: no longer list it until it is changed' : 'List this score again').'">'
			.($action == 'waive' ? 'Acknowledge' : 'Cancel the acknowledgement').'</button></form>';
	}
	return $out."</p>\n";
};
?>
<?php foreach($scores as $s): ?>
<?= $score_html($s, 'waive') ?>
<?php endforeach; ?>
<?php if($waived): ?>
<details class="quality-waived"><summary>Acknowledged exceptions: <?= count($waived) ?></summary>
<p class="version">These scores don't follow the rule, and an editor acknowledged that they are right as they are.
A change of the score cancels the acknowledgement.</p>
<?php foreach($waived as $s): ?>
<?= $score_html($s, 'unwaive') ?>
<?php endforeach; ?>
</details>
<?php endif; ?>
<?php endif; ?>
</div>
