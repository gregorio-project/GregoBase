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
<p><b>Last import</b> (<?= h(array('insert' => 'insertion', 'images' => 'images only', 'replace' => 'replacement')[$last['mode']] ?? $last['mode']) ?>):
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
<form action="<?= u('source/'.$id.'/import') ?>" method="post" class="pdf-import source-edit">
<?= csrf_field('import-'.$id) ?>
<?php template('pdf_fields', compact('label_count', 'image_count', 'max_mb', 'used_labels')); ?>
<p><input type="submit" value="Upload and split" /> <span class="import-progress" aria-live="polite"></span></p>
</form>
<?php endif; ?>
