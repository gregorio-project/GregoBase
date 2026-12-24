<?php
/* Advanced search (app/search.php). $fields: gb_search_fields(); $criteria: gb_search_criteria(), $words: the search in words;
 * $chants: the chants found, $total: their number (more than those listed), null without a search */
$remove = ' <a class="remove" href="#"><img src="'.u('list-remove.png').'" alt="Remove" /></a>';
$parentheses = function($name, $values, $current) {
	$out = '<select name="'.$name.'[]" class="parentheses" aria-label="Parentheses">';
	foreach($values as $v) $out .= '<option value="'.$v.'"'.selected($v, $current).'>'.$v.'</option>';
	return $out."</select>\n";
};
$select = function($values, $q = '') {
	$out = '<select name="q[]" aria-label="Value"><option value=""></option>';
	foreach($values as $k => $label) $out .= '<option value="'.h($k).'"'.selected($k, $q).'>'.h($label).'</option>';
	return $out.'</select>';
};
?>
<h2>Advanced search</h2>
<form action="<?= u('search') ?>" method="get" class="search">
<?php foreach($criteria as $i => $c): $f = $fields[$c['field']]; ?>
<p class="criterion">
<select name="op[]" aria-label="And, or">
<option value="AND"<?= selected($c['op'], 'AND') ?>>AND</option>
<option value="OR"<?= selected($c['op'], 'OR') ?>>OR</option>
</select>
<?= $parentheses('open', GB_SEARCH_OPEN, $c['open']) ?>
<select name="field[]" aria-label="Field">
<?php foreach($fields as $name => $field): ?>
<option value="<?= h($name) ?>" data-example="<?= h($field['example'] ?? '') ?>"<?php if(isset($field['suggestions'])): ?> data-list="<?= h($field['suggestions']) ?>-suggestions"<?php endif; ?><?= selected($name, $c['field']) ?>><?= h($field['label']) ?></option>
<?php endforeach; ?>
</select>
<?php if(isset($f['values']) && ($c['q'] === '' || isset($f['values'][$c['q']]))): ?>
<?= $select($f['values'], $c['q']) ?>
<?php else: ?>
<input type="text" name="q[]" value="<?= h($c['q']) ?>" placeholder="<?= h($f['example'] ?? '') ?>" aria-label="Text"<?php if(isset($f['suggestions'])): ?> list="<?= h($f['suggestions']) ?>-suggestions" autocomplete="off"<?php endif; ?> />
<?php endif; ?>
<?= $parentheses('close', GB_SEARCH_CLOSE, $c['close']) ?>
<?= $i > 0 ? $remove : '' ?>
</p>
<?php endforeach; ?>
<a href="#" class="add" data-clone=".criterion"><img src="<?= u('list-add.png') ?>" alt="Add a criterion" /></a>
<p><input type="submit" value="Search" /></p>
</form>
<?php foreach($fields as $name => $field): if(isset($field['values'])): ?>
<template data-values="<?= h($name) ?>"><?= $select($field['values']) ?></template>
<?php endif; endforeach; ?>
<datalist id="tags-suggestions" data-src="<?= u('tags/suggestions') ?>"></datalist>
<datalist id="versions-suggestions" data-src="<?= u('versions/suggestions') ?>"></datalist>

<?php if($errors): ?>
<div class="form-errors">
<?php foreach($errors as $e): ?>
<p><?= h($e) ?></p>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php if($total !== null): ?>
<h3><?= $total == 0 ? 'No score found' : ($total == 1 ? '1 score found' : $total.' scores found') ?></h3>
<p class="hint"><?= h($words) ?></p>
<?php if($total > count($chants)): ?>
<p class="hint">Only the first <?= count($chants) ?> are listed: add a criterion to find fewer.</p>
<?php endif; ?>
<ul class="incipit">
<?php foreach($chants as $c):
	$incipit = $c['incipit'] > '' ? format_incipit($c['incipit']) : '░░'.$c['id'].'░░';
	$details = array_filter(array($c['version'], gb_mode_annotation($c)), 'strlen');
?>
<li class="usage-marker <?= h($c['office-part']) ?>"><?php if($c['has_gabc']): ?><a href="<?= u('chant/'.$c['id']) ?>"><?= $incipit ?></a><?php else: ?><span class="todo"><?= $incipit ?></span><?php endif; ?>
 <span class="version"><?= $details ? '('.h(implode(', ', $details)).')' : '' ?><?php if($c['duplicateof'] !== null): ?> <?= $c['duplicateof'] > 0 ? 'duplicate of '.intval($c['duplicateof']) : 'deleted' ?><?php endif; ?></span></li>
<?php endforeach; ?>
</ul>
<?php else: ?>
<ul class="search-help">
<li>A part of the text is enough: <i>quam spon</i> finds <i>Tamquam sponsus</i>. Case, accents, I/J, U/V and æ/ae make no difference, except in the GABC, searched as it is written.</li>
<li>AND goes before OR: <i>A</i> AND <i>B</i> OR <i>C</i> finds the scores with both <i>A</i> and <i>B</i>, and those with <i>C</i>. With parentheses, <i>A</i> AND (<i>B</i> OR <i>C</i>) finds the scores with <i>A</i> and at least one of the two others.</li>
<li>Melody: type the notes in <a href="<?= u('gabc') ?>">GABC</a>, after their clef (c4 if there is none). The scores with the same intervals are found, whatever their clef and their notes: <i>(c4) h j j i j</i> and <i>(f3) f h h g h</i> are the same melody. Bars, episemata and the shapes of the notes make no difference; flats do.</li>
</ul>
<?php endif; ?>
