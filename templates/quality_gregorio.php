<?php /* Scores where gregorio reports errors (the check "gregorio" of /data-quality: gb_quality_gregorio_details()) */ ?>
<p>The scores below have errors that <a href="https://gregorio-project.github.io/">gregorio</a> reports when it reads their GABC,
or their last rendering failed. Most were rendered long ago by an older version of gregorio, more tolerant:
their images may look right, but the GABC needs fixing before they can be rendered again.
After a syntax error, gregorio ignores the rest of the score.</p>
<?php if($checked): ?><p class="version">Scores checked by gregorio: <?= $checked ?><?php if($last_check): ?> (last check <?= date('Y-m-d', (int)$last_check) ?>)<?php endif; ?>.</p><?php endif; ?>
<?php foreach($scores as $s): ?>
<h4><a href="<?= u('chant/'.intval($s['id'])) ?>"><?= $s['incipit'] > '' ? format_incipit($s['incipit']) : '░░'.intval($s['id']).'░░' ?></a>
<?php if($s['usage']): ?><span class="version"><?= h($s['usage']) ?></span><?php endif; ?></h4>
<ul class="gregorio-errors">
<?php if($s['failed']): ?><li>The last rendering failed.</li><?php endif; ?>
<?php foreach($s['errors'] as $e => $times): ?>
<li><code><?= h($e) ?></code><?= $times > 1 ? ' (×'.$times.')' : '' ?></li>
<?php endforeach; ?>
<?php if($s['more']): ?><li class="version">and <?= $s['more'] ?> other errors</li><?php endif; ?>
</ul>
<p class="version">Checked with gregorio <?= h($s['checked_version'] ?? '?') ?><?php if($s['images_version'] && $s['images_version'] != $s['checked_version']): ?>; the images shown were made by gregorio <?= h($s['images_version']) ?><?php endif; ?>.</p>
<?php endforeach; ?>
