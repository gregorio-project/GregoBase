<?php /* Entry points to the chants (scores.php) */ ?>
<div class="scores-hub">
<h2>Chants</h2>
<p><a href="<?= u('search') ?>">Advanced search</a>: lyrics, melody, version, GABC…</p>

<section>
<h3>By incipit</h3>
<ul class="alphabet">
<li><a href="<?= u('incipit') ?>">no incipit</a></li>
<?php foreach($letters as $l): ?>
<li><a href="<?= h(u('incipit/'.rawurlencode($l))) ?>"><?= h($l) ?></a></li>
<?php endforeach; ?>
</ul>
</section>

<section>
<h3>By usage</h3>
<div class="usage-groups">
<?php foreach($usages as $group => $list): ?>
<div>
<h4><?= h($group) ?></h4>
<ul>
<?php foreach($list as $u => $label): ?>
<li class="usage <?= h($u) ?>"><a href="<?= h(u('usage/'.rawurlencode($u))) ?>"><?= h($label) ?></a></li>
<?php endforeach; ?>
</ul>
</div>
<?php endforeach; ?>
</div>
</section>

<div class="hub-row">
<?php if($languages): ?>
<section>
<h3>By language</h3>
<p class="hint">Most chants are in Latin. In other languages:</p>
<ul class="inline">
<?php foreach($languages as $code => $n): ?>
<li><a href="<?= h(u('language/'.$code)) ?>"><?= h(gb_language_name($code)) ?></a> <span class="count"><?= intval($n) ?></span></li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>

<?php if($nabc): ?>
<section>
<h3>By notation</h3>
<ul class="inline">
<li><a href="<?= u('feature/nabc') ?>">With neumes</a> <span class="count"><?= intval($nabc) ?></span>
<br /><span class="hint">St. Gall or Laon neumes above the square notes (nabc)</span></li>
</ul>
</section>
<?php endif; ?>
</div>

<section>
<h3>By source</h3>
<p><input type="search" class="list-filter" data-filter="#source-list" placeholder="Filter the sources" aria-label="Filter the sources" hidden /></p>
<ul class="source-list columns" id="source-list">
<?php foreach($source_list as $id => $s): ?>
<?php /* period, title and editor are HTML (<sup>th</sup>), written by the editors */ ?>
<li<?php if($s['description'] > ''): ?> title="<?= h(html_entity_decode(strip_tags($s['description']), ENT_QUOTES, 'UTF-8')) ?>"<?php endif; ?>><a href="<?= u('source/'.$id) ?>"><span class="year"><?= $s['period'] ? $s['period'] : h($s['year']) ?></span> <?= $s['title'] ?></a> <span class="editor"><?= $s['editor'] ?></span><?php if($s['count']): ?> <span class="count"><?= intval($s['count']) ?></span><?php endif; ?></li>
<?php endforeach; ?>
<?php if($no_source): ?>
<li><a href="<?= u('source/none') ?>">No source</a></li>
<?php endif; ?>
</ul>
<?php if(!empty($can_edit_sources)): ?>
<p><a href="<?= u('source/new') ?>">Add a source</a></p>
<?php endif; ?>
</section>

<?php if($tags): ?>
<section>
<h3>By tag</h3>
<p class="hint">The <?= count($tags) ?> most used tags. <a href="<?= u('tags') ?>">All the <?= intval($tag_count) ?> tags</a></p>
<ul class="inline tags">
<?php foreach($tags as $t): ?>
<li><a href="<?= u('tag/'.intval($t['id'])) ?>"><?= h($t['tag']) ?></a> <span class="count"><?= intval($t['n']) ?></span></li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>
</div>

<div id="updates">
<h4><a href="<?= u('updates') ?>">Latest updates</a></h4>
<?php foreach($updates as $d => $ml): ?>
<?= h($d) ?>
<ul>
<?php foreach($ml as $m): ?>
<li><a href="<?= u('chant/'.intval($m['id'])) ?>"><?= format_incipit($m['incipit']) ?></a><br />
<i><?= h($m['comment']) ?></i></li>
<?php endforeach; ?>
</ul>
<?php endforeach; ?>
</div>
