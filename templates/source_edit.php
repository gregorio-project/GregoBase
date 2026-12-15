<?php
/* Edit form of a source (source_edit.php). $id: 0 for a new source; $values: the fields of the form;
 * $errors, $warnings: messages (HTML); $orphans: list of [chant id, page label] that would lose their page;
 * $chant_count: number of chants linked to the source; $label_count, $image_count, $max_mb, $used_labels: for the PDF import. */
?>
<?php if($errors): ?>
<div class="form-errors"><?php foreach($errors as $e): ?><p><?= $e ?></p><?php endforeach; ?></div>
<?php endif; ?>
<?php if($warnings): ?>
<div class="form-warnings"><?php foreach($warnings as $w): ?><p><?= $w ?></p><?php endforeach; ?></div>
<?php endif; ?>

<form action="<?= u($id ? 'source/'.$id.'/edit' : 'source/new') ?>" method="post" class="source-edit">
<?= csrf_field('source-'.$id) ?>
<h4><label for="source-title">Title</label></h4>
<input id="source-title" name="title" value="<?= h($values['title']) ?>" required="required" maxlength="256" />
<h4><label for="source-editor">Editor</label></h4>
<input id="source-editor" name="editor" value="<?= h($values['editor']) ?>" maxlength="128" />
<h4><label for="source-year">Year</label></h4>
<input id="source-year" name="year" value="<?= h($values['year']) ?>" inputmode="numeric" size="6" />
<h4><label for="source-period">Period</label> <span class="hint">(instead of the year, e.g. "12th century")</span></h4>
<input id="source-period" name="period" value="<?= h($values['period']) ?>" maxlength="128" />
<h4><label for="source-description">Description</label></h4>
<textarea id="source-description" name="description"><?= h($values['description']) ?></textarea>
<h4><label for="source-caption">Caption of the page images</label> <span class="hint">(credits; links &lt;a href="https://…"&gt; and &lt;i&gt;, &lt;b&gt; allowed)</span></h4>
<textarea id="source-caption" name="caption"><?= h($values['caption']) ?></textarea>

<h4><label for="source-pages">Page labels</label> <span class="hint">(one per line, in the order of the page images; at most 16 characters; (blank) for a page without label)</span></h4>
<textarea id="source-pages" name="pages" class="pages" rows="12"><?= h($values['pages']) ?></textarea>

<details<?= $values['urls_prefix'] !== '' ? ' open="open"' : '' ?>>
<summary>Links to an external facsimile</summary>
<p class="hint">Each page links to the address made of the start, its part and the end; (blank) for a page without link.
The start may be empty, each part being then a whole address (e.g. a manuscript split between several libraries).</p>
<h4><label for="source-urls_prefix">Start of the address</label></h4>
<input id="source-urls_prefix" name="urls_prefix" value="<?= h($values['urls_prefix']) ?>" placeholder="https://…" />
<h4><label for="source-urls_parts">Part of each page</label> <span class="hint">(one per line, as many as page labels; (blank): no link)</span></h4>
<textarea id="source-urls_parts" name="urls_parts" class="pages" rows="6"><?= h($values['urls_parts']) ?></textarea>
<h4><label for="source-urls_suffix">End of the address</label></h4>
<input id="source-urls_suffix" name="urls_suffix" value="<?= h($values['urls_suffix']) ?>" />
</details>

<details class="pdf-source">
<summary>Page images from a PDF</summary>
<p class="hint">Sent with the form: once the source is saved, the PDF is uploaded, then split by the server
(follow it on the <?= $id ? '<a href="'.u('source/'.$id.'/import').'">page of the import</a>' : 'page of the import' ?>).</p>
<?php template('pdf_fields', array('label_count' => $label_count, 'image_count' => $image_count, 'max_mb' => $max_mb, 'used_labels' => $used_labels, 'in_form' => true)); ?>
</details>

<?php if($orphans): ?>
<h4>Chants whose page label would no longer be in the list</h4>
<ul class="columns">
<?php foreach($orphans as $o): ?>
<li><a href="<?= u('chant/'.intval($o[0])) ?>"><?= intval($o[0]) ?></a>, page <?= h($o[1]) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>

<p><input type="submit" value="<?= $id ? 'Save' : 'Create the source' ?>" /> <span class="import-progress" aria-live="polite"></span>
<?php if($id): ?> <a href="<?= u('source/'.$id) ?>">Cancel</a><?php endif; ?></p>
</form>

<?php if($id): ?>
<h4>Delete this source</h4>
<?php if($chant_count > 0): ?>
<p><?= intval($chant_count) ?> chant(s) are linked to this source: it can't be deleted.</p>
<?php else: ?>
<form action="<?= u('source/'.$id.'/edit') ?>" method="post" class="source-delete">
<?= csrf_field('source-'.$id) ?>
<p>No chant is linked to this source. Its page images are kept aside (sources/deleted/).
<input type="submit" name="delete" value="Delete the source" data-confirm="Delete this source?" /></p>
</form>
<?php endif; ?>
<?php endif; ?>
