<?php
/* Page images of a source from a PDF (source_import.php). $id, $source: the source;
 * $label_count, $image_count: its page labels and images; $last: state of its last import (or null);
 * $busy: an import is under way; $max_mb: largest PDF accepted; $used_labels: labels of the pages
 * of its chants (that a replacement must keep). */
$status_text = array('uploading' => 'being uploaded', 'queued' => 'waiting to be split', 'running' => 'being split',
	'done' => 'done', 'error' => 'failed', 'cancelled' => 'cancelled');
?>
<p><a href="<?= u('source/'.$id) ?>">Source</a> · <a href="<?= u('source/'.$id, array('images' => 1)) ?>">Page images</a> ·
<a href="<?= u('source/'.$id.'/edit') ?>">Edit the source and its page labels</a></p>

<p><?= intval($image_count) ?> page image(s), <?= intval($label_count) ?> page label(s).
<?php if($image_count != $label_count): ?><strong>They should be as many: each label belongs to the image at the same place.</strong><?php endif; ?></p>

<?php if($last): ?>
<div class="import-status" id="import-status" data-status-url="<?= h(u('source/'.$id.'/import', array('status' => 1))) ?>"
	data-running="<?= in_array($last['status'], array('queued', 'running'), true) ? '1' : '0' ?>">
<p><b>Last import</b> (<?= $last['mode'] === 'insert' ? 'insertion' : 'replacement' ?>):
<span class="import-state"><?= h($status_text[$last['status']] ?? $last['status']) ?></span>
<span class="import-pages"><?= $last['pdf_pages'] ? ' — '.intval($last['pages_done']).' / '.intval($last['pdf_pages']).' pages' : '' ?></span>
</p>
<?php if($last['status'] === 'error'): ?><p class="form-errors"><?= h($last['error']) ?></p><?php endif; ?>
<?php if($last['status'] === 'done'): ?><p>Check the page labels in the <a href="<?= u('source/'.$id.'/edit') ?>">form of the source</a> (Roman numbers are added there by hand).</p><?php endif; ?>
<?php if(in_array($last['status'], array('queued', 'running'), true) && !$last['worker']): ?>
<p class="form-warnings">The PDF worker isn't running, so the import is waiting: it will be split as soon as the worker is started
(see "PDF worker" in deploy/README.md).</p>
<?php endif; ?>
<?php if(in_array($last['status'], array('uploading', 'queued'), true)): ?>
<form action="<?= u('source/'.$id.'/import') ?>" method="post"><?= csrf_field('import-'.$id) ?>
<input type="hidden" name="action" value="cancel" /><input type="hidden" name="import" value="<?= intval($last['id']) ?>" />
<p><input type="submit" value="Cancel this import" /></p></form>
<?php endif; ?>
</div>
<?php endif; ?>

<?php if(!$busy): ?>
<h3>Import a PDF</h3>
<form action="<?= u('source/'.$id.'/import') ?>" method="post" class="pdf-import source-edit" data-max-bytes="<?= intval($max_mb) * 1048576 ?>">
<?= csrf_field('import-'.$id) ?>
<h4><label for="import-file">PDF file</label> <span class="hint">(at most <?= intval($max_mb) ?> MB)</span></h4>
<input type="file" id="import-file" name="pdf" accept="application/pdf,.pdf" required="required" />

<h4>The pages of the PDF</h4>
<p><label><input type="radio" name="mode" value="replace" checked="checked" /> replace all the page images<?= $image_count ? ' ('.intval($image_count).' now)' : '' ?></label><br />
<label><input type="radio" name="mode" value="insert" /> are inserted before the image number</label>
<?php $after = max($label_count, $image_count) + 1; ?>
<input type="number" name="before" min="1" max="<?= intval($after) ?>" value="<?= intval($after) ?>" aria-label="Image number" class="narrow" />
<span class="hint">(<?= intval($after) ?>: after the last one)</span></p>
<?php if($used_labels): ?>
<p class="hint">A replacement must keep the labels of the pages of the chants of this source
(<?= h(implode(', ', array_slice($used_labels, 0, 30))) ?><?= count($used_labels) > 30 ? '...' : '' ?>):
otherwise it is refused, as in the form of the source.</p>
<?php endif; ?>

<h4>Page labels</h4>
<p class="hint">For each change of numbering: the page of the PDF where it starts, and the label of that page
(e.g. 1, 1*, &lt;1&gt;, [1], 001). The number goes up by one with each page until the next change; a label without number
is repeated; an empty label or (blank): pages without label. The pages before the first change have no label.
Roman numbers aren't generated: add them by hand in the form of the source afterwards.</p>
<table class="import-rules">
<tr><th>From page of the PDF</th><th>Label of that page</th></tr>
<tr class="clone-rule"><td><input type="number" name="from[]" min="1" value="1" aria-label="Page of the PDF" class="narrow" /></td>
<td><input name="label[]" value="1" aria-label="Label of that page" maxlength="16" /></td></tr>
</table>
<a href="#" class="add" data-clone=".clone-rule"><img src="<?= u('list-add.png') ?>" alt="Add a change of numbering" /></a>

<p><label><input type="checkbox" name="color" value="1" /> images in color (grayscale otherwise)</label></p>
<p><input type="submit" value="Upload and split" /> <span class="import-progress" aria-live="polite"></span></p>
<noscript><p class="form-errors">The upload needs JavaScript.</p></noscript>
</form>
<?php endif; ?>
