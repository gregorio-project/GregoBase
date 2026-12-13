<?php /* List of the chants (scores.php) */ ?>
<h2>Chants</h2>
<h4>by incipit</h4>
<ul class="alphabet">
<li><a href="<?= u('incipit') ?>">no incipit</a></li>
<?php foreach($letters as $l): ?>
<li><a href="<?= h(u('incipit/'.rawurlencode($l))) ?>"><?= h($l) ?></a></li>
<?php endforeach; ?>
</ul>

<h4>by usage</h4>
<ul>
<?php foreach($usages as $u => $label): ?>
<li class="usage <?= h($u) ?>"><a href="<?= h(u('usage/'.rawurlencode($u))) ?>"><?= h($label) ?></a></li>
<?php endforeach; ?>
</ul>

<?php if($tags): ?>
<h4>by tag</h4>
<ul>
<?php foreach($tags as $t): ?>
<li><a href="<?= u('tag/'.intval($t['id'])) ?>"><?= h($t['tag']) ?></a></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>

<h4>by source</h4>
<ul class="source-list">
<?php foreach($source_list as $id => $s): ?>
<li><a href="<?= u('source/'.$id) ?>"><?= $s['period'] ? $s['period'] : $s['year'] ?> - <?= $s['editor'] ?> - <?= $s['title'] ?></a>
<?php if($s['description'] > ''): ?><br />
<i><?= $s['description'] ?></i><?php endif; ?></li>
<?php endforeach; ?>
<?php if($no_source): ?>
<li><a href="<?= u('source/none') ?>">No source</a></li>
<?php endif; ?>
</ul>

<div id="updates">
<h4><a href="<?= u('updates') ?>">Latest updates</a></h4>
<?php foreach($updates as $d => $ml): ?>
<?= $d ?>
<ul>
<?php foreach($ml as $m): ?>
<li><a href="<?= u('chant/'.intval($m['id'])) ?>"><?= format_incipit($m['incipit']) ?></a><br />
<i><?= h($m['comment']) ?></i></li>
<?php endforeach; ?>
</ul>
<?php endforeach; ?>
</div>
