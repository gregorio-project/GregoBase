<?php
/* Page of a chant (chant.php): the score on the left, its information on the right.
 * $c: row of gregobase_chants; $score, $fixes, $quality, $tags, $source_list, $source_pages, $proof, $downloads, $history: see chant.php */
?>
<div class="chant">
<div id="score">
<?php if($score['copyrighted']): ?>
<p>This tune is still under copyright.</p>
<?php elseif($score['transcribed']): ?>
<img class="score" src="<?= h($score['img']) ?>" alt="Score of <?= h($title) ?>" />
<?= $score['status_html'] ?>
<p class="version">Rendered with gregorio <?= $score['gregorio_version'] ? h($score['gregorio_version']) : '(unknown version)' ?>
<?php if($score['render_again']): ?>
 · <a href="<?= h(u('chant/'.$id.'/image', array('force' => 1, 'back' => 1))) ?>">render again with <?= h($score['render_again']) ?></a>
<?php endif; ?>
</p>
<?php else: ?>
<p>Yet to be transcribed.
<?php if(GB_READONLY): ?>
<?php elseif($logged_in): ?>
Please do it !
<?php else: ?>
Please log-in or register if you would like to do it.
<?php endif; ?>
</p>
<?php endif; ?>
</div>

<div id="info">
<h3><?= $c['incipit'] ? format_incipit($c['incipit']) : h($title) ?>
<?php if($fixes): ?>
 <a href="<?= u('chant/'.$id) ?>#popup2" data-dialog="popup2" title="Reported problems"><img src="<?= u('warning.png') ?>" alt="Warning!" /></a>
<?php endif; ?>
<?php if($can_edit): ?>
 <span class="edit"><a href="<?= u('chant/'.$id.'/edit') ?>">Edit</a></span>
<?php endif; ?>
<?php if($can_editorial): ?>
 <span class="edit"><a href="<?= u('chant/'.$id.'/editorial') ?>" title="Duplicate, copyright (editors)">Editorial</a></span>
<?php endif; ?>
</h3>
<?php if($fixes): ?>
<dialog id="popup2" class="popup">
<?php foreach($fixes as $i => $fix): ?>
<?php if($i > 0): ?><hr /><?php endif; ?>
<p><img src="<?= u('warning.png') ?>" alt="Warning!" /> <?= nl2br(h($fix)) ?></p>
<?php endforeach; ?>
<p class="popup-buttons"><button type="button" data-close>Close</button></p>
</dialog>
<?php endif; ?>
<?= gb_quality_html($quality, false, $can_waive_quality ? $id : null) ?>
<?php if($c['cantusid'] > ''): ?>
<h4>Cantus ID</h4>
<ul><li><a target="_blank" href="http://cantusindex.org/id/<?= h(rawurlencode($c['cantusid'])) ?>"><?= h($c['cantusid']) ?></a></li></ul>
<?php endif; ?>
<?php if($c['version'] > ''): ?>
<h4>Version</h4>
<ul><li><?= h($c['version']) ?></li></ul>
<?php endif; ?>
<?php if(!gb_chant_is_latin($c)): ?>
<h4><?= count(gb_chant_languages($c)) > 1 ? 'Languages' : 'Language' ?></h4>
<ul><li><?= h(gb_languages_label(gb_chant_languages($c))) ?></li></ul>
<?php endif; ?>
<?php if($usage > ''): ?>
<h4>Usage</h4>
<ul><li><span class="usage <?= h($c['office-part']) ?>"><?= h($usage) ?></span></li></ul>
<?php endif; ?>
<?php if($tags): ?>
<h4>Tags</h4>
<ul>
<?php foreach($tags as $tid => $tag): ?>
<li><a href="<?= u('tag/'.intval($tid)) ?>"><?= h($tag) ?></a></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if($source_list): ?>
<h4>Sources</h4>
<ul>
<?php foreach($source_list as $s): ?>
<li><?php if($s['anchor']): ?><a href="<?= u('chant/'.$id) ?>#<?= $s['anchor'] ?>"><?= $s['label_html'] ?></a><?php else: ?><?= $s['label_html'] ?><?php endif; ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if($proof || $logged_in): ?>
<h4>Proofread by:</h4>
<ul>
<?php if($can_proofread): ?>
<li><form action="<?= u('chant/'.$id) ?>" method="post"><?= csrf_field('proofread-'.$id) ?><input type="submit" name="proofread" value="Me" /></form></li>
<?php endif; ?>
<?php foreach($proof as $r): ?>
<li><?= h($r['name']) ?> (<?= date('M d, Y', $r['time']) ?>)</li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if($can_edit): ?>
<p><a href="<?= u('chant/'.$id) ?>#popup1" data-dialog="popup1">Report a problem</a></p>
<dialog id="popup1" class="popup">
<form action="<?= u('chant/'.$id) ?>" method="post">
<?= csrf_field('pleasefix-'.$id) ?>
<p><label for="pleasefix">Please describe the problem:</label><br />
<textarea id="pleasefix" name="pleasefix" class="gabc" required></textarea></p>
<p class="popup-buttons"><button type="button" data-close>Cancel</button> <input type="submit" value="Send" /></p>
</form>
</dialog>
<?php endif; ?>
<?php if($downloads): ?>
<h4>Download</h4>
<ul>
<?php if(count($downloads['gabc']) > 1): ?>
<li>GABC<ul>
<?php endif; ?>
<?php foreach($downloads['gabc'] as $g): ?>
<li><a href="<?= h($g['url']) ?>"><?= h($g['label']) ?></a> <small>(<a href="<?= h($g['url'].(strpos($g['url'], '?') ? '&' : '?').'view=1') ?>" title="Show the GABC in the browser">view</a>)</small></li>
<?php endforeach; ?>
<?php if(count($downloads['gabc']) > 1): ?>
</ul></li>
<?php endif; ?>
<?php if($downloads['gabc'] && $downloads['spelling']):
	$spelling_only = !array_diff(array_keys($downloads['spelling']), GB_GABC_SPELLING_GROUPS);
	$has_spelling = (bool)array_intersect(array_keys($downloads['spelling']), GB_GABC_SPELLING_GROUPS);
	$only = count($downloads['spelling']) == 1 ? array_key_first($downloads['spelling']) : null;
	$summary = $spelling_only ? 'GABC with another spelling' : (array('nabc' => 'GABC without the neumes')[$only] ?? 'GABC with options'); ?>
<li><details class="spelling"<?= $downloads['selected'] ? ' open="open"' : '' ?>><summary><?= h($summary) ?></summary>
<form action="<?= h(u('chant/'.$c['id'].'/gabc')) ?>" method="get">
<?php if($downloads['elements'] > 1): ?>
<label>Element <select name="elem"><?php for($i = 1; $i <= $downloads['elements']; $i++): ?><option><?= $i ?></option><?php endfor; ?></select></label><br />
<?php endif; ?>
<?= gb_gabc_options_selects($downloads['selected'], $downloads['spelling']) ?>
<?php if($has_spelling): ?>
<small>The spelling options only change the text of the syllables.</small><br />
<?php endif; ?>
<?php if($logged_in): ?>
<small><a href="<?= u('account') ?>#gabc-options"><?= $downloads['selected'] ? 'Your saved choices' : 'Save your usual choices' ?></a></small><br />
<?php endif; ?>
<button type="submit">Download</button> <button type="submit" name="view" value="1">View</button>
</form>
</details></li>
<?php endif; ?>
<?php foreach($downloads['formats'] as $f): ?>
<li><a href="<?= u('chant/'.$c['id'].'/'.$f) ?>"><?= strtoupper($f) ?></a></li>
<?php endforeach; ?>
</ul>
<?php if($downloads['first_verse']): ?>
<ul>
<?php foreach($downloads['first_verse'] as $f): ?>
<li><a href="<?= h(u('chant/'.$c['id'].'/'.$f, array('1verse' => 1))) ?>"><?= strtoupper($f) ?> (1st verse only)</a></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<h4>Open with external tool</h4>
<ul>
<?php foreach($downloads['tools'] as $label => $url): ?>
<li><a href="<?= h($url) ?>" target="_blank"><?= h($label) ?></a></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if($c['remarks'] > ''): ?>
<h4>Remarks</h4>
<p class="remarks"><?= safe_remarks($c['remarks']) ?></p>
<?php endif; ?>
<?php if($history || $c['transcriber'] > ''): ?>
<h4>History</h4>
<ul>
<?php foreach($history as $m): ?>
<li><?= date('M d, Y', $m['time']) ?>: <?= h($m['comment']) ?> (<?= h($m['name']) ?>) <a href="<?= h($m['url']) ?>">?</a></li>
<?php endforeach; ?>
<?php if($c['transcriber'] > ''): ?>
<li>Original transcriber: <?= h($c['transcriber']) ?></li>
<?php endif; ?>
</ul>
<?php endif; ?>
<hr />
<?php foreach($source_pages as $s): ?>
<p id="<?= $s['anchor'] ?>"><?= $s['label_html'] ?> &nbsp;
<?php if($s['prev']): ?> <a class="prevnext" href="<?= u('chant/'.$s['prev']) ?>" title="Previous chant in this source">◀</a><?php endif; ?>
<?php if($s['add']): ?> <a class="prevnext" href="<?= h($s['add']) ?>" title="Add a chant to this source, on this page">➕</a><?php endif; ?>
<?php if($s['next']): ?> <a class="prevnext" href="<?= u('chant/'.$s['next']) ?>" title="Next chant in this source">▶</a><?php endif; ?>
<br />
<?php foreach($s['images'] as $img): ?>
<?php if($img['href']): ?><a target="_blank" href="<?= h($img['href']) ?>"><?php endif; ?><img class="source-page" src="<?= h($img['src']) ?>" alt="" /><?php if($img['href']): ?></a><?php endif; ?><br />
<?php endforeach; ?>
<?php if($s['context']): ?><a href="<?= h($s['context']) ?>">Show in context</a><?php endif; ?>
</p>
<hr />
<?php endforeach; ?>
</div>
</div>
