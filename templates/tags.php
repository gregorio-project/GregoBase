<?php /* All the tags, by initial letter (tags.php) */ ?>
<h2>Tags</h2>
<p><?= intval($count) ?> tags. <a href="<?= u('scores') ?>">Other ways to find the chants</a></p>
<p><input type="search" class="list-filter" data-filter="#tag-index" placeholder="Filter the tags" aria-label="Filter the tags" hidden /></p>
<ul class="alphabet">
<?php foreach(array_keys($groups) as $l): ?>
<li><a href="#letter-<?= $l === '#' ? 'other' : h($l) ?>"><?= h($l) ?></a></li>
<?php endforeach; ?>
</ul>
<div id="tag-index">
<?php foreach($groups as $l => $tags): ?>
<section class="letter">
<h3 id="letter-<?= $l === '#' ? 'other' : h($l) ?>"><?= h($l) ?></h3>
<ul class="columns tags">
<?php foreach($tags as $t): ?>
<li><a href="<?= u('tag/'.intval($t['id'])) ?>"><?= h($t['tag']) ?></a> <span class="count"><?= intval($t['n']) ?></span></li>
<?php endforeach; ?>
</ul>
</section>
<?php endforeach; ?>
</div>
