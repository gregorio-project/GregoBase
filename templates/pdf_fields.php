<?php
/* Fields of an import of a PDF into the page images of a source, in the import page (source_import.php) and in
 * the form of the source (source_edit.php). $label_count, $image_count: page labels and images of the source now
 * (0 for a new source); $max_mb: largest PDF accepted; $used_labels: labels of the pages of its chants (that a
 * replacement must keep); $in_form: in the form of the source. The PDF is sent by gregobase.js, in chunks. */
$in_form = !empty($in_form);
$mode = (!$image_count && $label_count) ? 'images' : 'replace';
$after = max($label_count, $image_count) + 1;
?>
<div class="pdf-fields" data-max-bytes="<?= intval($max_mb) * 1048576 ?>">
<h4><label for="import-file">PDF file</label> <span class="hint">(at most <?= intval($max_mb) ?> MB; split into images 480 pixels wide)</span></h4>
<input type="file" id="import-file" name="pdf" accept="application/pdf,.pdf" />

<h4>The pages of the PDF</h4>
<p><label><input type="radio" name="mode" value="replace"<?= $mode === 'replace' ? ' checked="checked"' : '' ?> />
replace all the page images<?= $image_count ? ' ('.intval($image_count).' now)' : '' ?> and the page labels (made from the numbering below)</label><br />
<?php if($label_count || $in_form): ?>
<label><input type="radio" name="mode" value="images"<?= $mode === 'images' ? ' checked="checked"' : '' ?> />
replace all the page images, and keep <?= $in_form ? 'the page labels of this form' : 'the '.intval($label_count).' page labels' ?></label><br />
<?php endif; ?>
<?php if($label_count || $image_count): ?>
<label><input type="radio" name="mode" value="insert" /> are inserted before the image number</label>
<input type="number" name="before" min="1" max="<?= intval($after) ?>" value="<?= intval($after) ?>" aria-label="Image number" class="narrow" />
<span class="hint">(<?= intval($after) ?>: after the last one), with labels made from the numbering below</span>
<?php endif; ?>
</p>
<?php if(!empty($used_labels)): ?>
<p class="hint">A replacement must keep the labels of the pages of the chants of this source
(<?= h(implode(', ', array_slice($used_labels, 0, 30))) ?><?= count($used_labels) > 30 ? '...' : '' ?>):
otherwise it is refused, as in the form of the source.</p>
<?php endif; ?>

<h4>Numbering of the pages</h4>
<p class="hint">For each change of numbering: the page of the PDF where it starts, and the label of that page
(e.g. 1, 1*, &lt;1&gt;, [1], 001). The number goes up by one with each page until the next change; a label without number
is repeated; an empty label or (blank): pages without label. The pages before the first change have no label.
Roman numbers aren't generated: add them by hand in the page labels afterwards.</p>
<table class="import-rules">
<tr><th>From page of the PDF</th><th>Label of that page</th></tr>
<tr class="clone-rule"><td><input type="number" name="from[]" min="1" value="1" aria-label="Page of the PDF" class="narrow" /></td>
<td><input name="label[]" value="1" aria-label="Label of that page" maxlength="16" /></td></tr>
</table>
<a href="#" class="add" data-clone=".clone-rule"><img src="<?= u('list-add.png') ?>" alt="Add a change of numbering" /></a>

<p><label><input type="checkbox" name="color" value="1" /> images in color (grayscale otherwise)</label></p>
<noscript><p class="form-errors">Sending a PDF needs JavaScript.</p></noscript>
</div>
