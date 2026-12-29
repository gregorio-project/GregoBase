<?php
/* Edit form of a chant (chant_edit.php). $c: row of gregobase_chants (empty for a new chant);
 * $gabc: list of [type, content]; $tags: list of names; $chant_sources: rows of gregobase_chant_sources */
$remove = ' <a class="remove" href="#"><img src="'.u('list-remove.png').'" alt="Remove" /></a>';
?>
<form action="<?= u($id ? 'chant/'.$id.'/edit' : 'chant/new') ?>" method="post" class="chant-edit">
<?= csrf_field('edit-'.$id) ?>
<div id="score">
<h4>Score</h4>
<?php foreach($gabc as $i => $g): ?>
<p class="clone1">
<select name="type[]" aria-label="Type">
<option value="gabc"<?= selected($g[0], 'gabc') ?>>GABC</option>
<option value="tex"<?= selected($g[0], 'tex') ?>>TeX</option>
</select>
<textarea name="content[]" class="gabc" aria-label="Content"><?= h($g[1]) ?></textarea><?= $i > 0 ? $remove : '' ?>
</p>
<?php endforeach; ?>
<a href="#" class="add" data-clone=".clone1"><img src="<?= u('list-add.png') ?>" alt="Add more" /></a>
<h4><label for="gabc_verses">Hymn verses (GABC)</label></h4>
<textarea id="gabc_verses" name="gabc_verses" class="gabc"><?= h($c['gabc_verses']) ?></textarea>
<h4><label for="tex_verses">Hymn verses (TeX)</label></h4>
<textarea id="tex_verses" name="tex_verses" class="gabc"><?= h($c['tex_verses']) ?></textarea>
</div>

<div id="info">
<h4><label for="incipit">Incipit</label></h4>
<input id="incipit" name="incipit" value="<?= h($c['incipit']) ?>" />
<h4><label for="cantusid">Cantus ID</label></h4>
<input id="cantusid" name="cantusid" value="<?= h($c['cantusid']) ?>" />
<h4><label for="version">Version</label></h4>
<input id="version" name="version" value="<?= h($c['version']) ?>" />
<?php $languages = gb_chant_languages($c); ?>
<h4><label for="language">Language of the text</label></h4>
<select id="language" name="language[]">
<?php foreach(GB_LANGUAGES as $code => $name): ?>
<option value="<?= h($code) ?>"<?= selected($languages[0], $code) ?>><?= h($name) ?></option>
<?php endforeach; ?>
</select>
<label for="language2">and</label> <select id="language2" name="language[]">
<option value="">(no other language)</option>
<?php foreach(GB_LANGUAGES as $code => $name): ?>
<option value="<?= h($code) ?>"<?= selected($languages[1] ?? '', $code) ?>><?= h($name) ?></option>
<?php endforeach; ?>
</select>
<h4><label for="office-part">Usage</label></h4>
<select id="office-part" name="office-part">
<option value="">Choose usage</option>
<?php foreach($usages as $k => $v): ?>
<option value="<?= h($k) ?>"<?= selected($c['office-part'], $k) ?>><?= h($v) ?></option>
<?php endforeach; ?>
</select>
<h4><label for="mode">Mode</label></h4>
<select id="mode" name="mode">
<option value=""></option>
<?php foreach($modes as $k => $v): ?>
<option value="<?= h($k) ?>"<?= selected($c['mode'], $k) ?>><?= h($v) ?></option>
<?php endforeach; ?>
</select>
- <label for="mode_var">Ending</label> <input id="mode_var" name="mode_var" value="<?= h($c['mode_var']) ?>" size="3" />
<h4><label for="commentary">Commentary</label></h4>
<input id="commentary" name="commentary" value="<?= h($c['commentary']) ?>" />
<h4><label for="initial">Initial style</label></h4>
<select id="initial" name="initial">
<option value="0"<?= selected($c['initial'], '0') ?>>No initial</option>
<option value="1"<?= selected($c['initial'] ?? '1', '1') ?>>1-line initial</option>
<option value="2"<?= selected($c['initial'], '2') ?>>2-lines initial</option>
</select>
<h4><label for="first_word">First word</label></h4>
<select id="first_word" name="first_word">
<?php $no_initial = (string)($c['initial'] ?? '1') === '0'; // some styles are for the letter after it
foreach(GB_FIRST_WORD_STYLES as $k => $label): ?>
<option value="<?= h($k) ?>"<?= selected((string)($c['first_word'] ?? ''), (string)$k) ?><?= $no_initial && in_array($k, GB_FIRST_WORD_WITH_INITIAL, true) ? ' disabled="disabled" hidden="hidden"' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
</select> <?= gb_first_word_help_html() ?><br />
<small>Type the first word in lower case, except its first letter: the score and the GABC files get this style.</small>
<h4><label for="transcriber">Original transcriber</label></h4>
<input id="transcriber" name="transcriber" value="<?= h($c['transcriber']) ?>" />

<h4>Tags</h4>
<?php foreach($tags as $i => $t): ?>
<p class="clone3"><input name="tags[]" value="<?= h($t) ?>" aria-label="Tag" list="tags-suggestions" autocomplete="off" /><?= $i > 0 ? $remove : '' ?></p>
<?php endforeach; ?>
<a href="#" class="add" data-clone=".clone3"><img src="<?= u('list-add.png') ?>" alt="Add more" /></a>
<datalist id="tags-suggestions" data-src="<?= u('tags/suggestions') ?>"></datalist>

<h4><label for="remarks">Remarks</label></h4>
<textarea id="remarks" name="remarks" class="gabc"><?= h($c['remarks']) ?></textarea>

<h4>Sources</h4>
<p class="sources-head"><span class="sources">Source</span> <span class="sourcesi">Page</span> <span class="sourcesi" title="Sequence on the page">Seq.</span> <span class="sourcesi" title="Number of pages">Extent</span></p>
<?php foreach($chant_sources as $i => $s): ?>
<p class="clone2">
<select class="sources" name="source[]" aria-label="Source">
<option value="0">Choose source</option>
<?php foreach($source_options as $k => $label): ?>
<option value="<?= $k ?>"<?= selected($s['source'], $k) ?>><?= $label ?></option>
<?php endforeach; ?>
</select>
<input class="sourcesi" name="page[]" value="<?= h($s['page']) ?>" aria-label="Page" placeholder="Page" />
<input class="sourcesi" name="sequence[]" value="<?= h($s['sequence']) ?>" aria-label="Sequence" placeholder="Seq." />
<input class="sourcesi" name="extent[]" value="<?= h($s['extent']) ?>" data-default="1" aria-label="Extent" placeholder="Ext." /><?= $i > 0 ? $remove : '' ?>
</p>
<?php endforeach; ?>
<a href="#" class="add" data-clone=".clone2"><img src="<?= u('list-add.png') ?>" alt="Add more" /></a>

<p><input type="hidden" name="id" value="<?= $id ?>" /><input type="submit" value="Save" /></p>

<?php foreach($source_pages as $s): ?>
<p><?= $s['label_html'] ?><br />
<?php foreach($s['images'] as $src): ?>
<img class="source-page" src="<?= h($src) ?>" alt="" /><br />
<?php endforeach; ?>
</p>
<hr />
<?php endforeach; ?>
</div>
</form>
