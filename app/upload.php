<?php
/*
 * Batch upload of new scores, for editors and admins: .gabc files (or a .zip of them), with a source,
 * tags and a comment for all. Each file goes through the checks of the write API (include/api_write.php):
 * gregorio must report no errors, a possible duplicate is shown and left out unless chosen.
 *
 *   1. form          files, source, tags, comment
 *   2. check         a dry run of each file: what would be added, and why a file can't be
 *   3. apply         the chosen files are added as one batch (/batch/{id}), which can be reverted
 *
 * Between 2 and 3, the files travel in the form (nothing is kept on the server); everything is checked again at 3.
 */
include('include/db.php');
include('include/txt.php');
require_once('include/tags.php');
include('include/sources.php');
require_once('include/readonly.php');
require_once('include/api_write.php');

$title = 'Batch upload';
$can = $logged_in && gb_can($current_user, 'upload');

// Files of the form: name => text of the .gabc file
function upload_files($files) {
	$list = array();
	$errors = array();
	foreach((array)($files['name'] ?? array()) as $i => $name) {
		if(($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
		if($files['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = $name.': upload failed'; continue; }
		$tmp = $files['tmp_name'][$i];
		if(preg_match('/\.zip$/i', $name) && class_exists('ZipArchive')) {
			$zip = new ZipArchive();
			if($zip->open($tmp) !== true) { $errors[] = $name.': not a valid ZIP file'; continue; }
			for($j = 0; $j < $zip->numFiles; $j++) {
				$entry = $zip->getNameIndex($j);
				if(!preg_match('/\.gabc$/i', $entry) || str_starts_with(basename($entry), '.')) continue;
				if($zip->statIndex($j)['size'] > GB_API_GABC_MAX) { $errors[] = $entry.': too large'; continue; }
				$list[$entry] = (string)$zip->getFromIndex($j);
			}
			$zip->close();
		} elseif(preg_match('/\.gabc$/i', $name)) {
			if(filesize($tmp) > GB_API_GABC_MAX) { $errors[] = $name.': too large'; continue; }
			$list[$name] = (string)file_get_contents($tmp);
		} else {
			$errors[] = $name.': only .gabc and .zip files';
		}
	}
	foreach($list as $name => $text) {
		// BOM, and other encodings than UTF-8
		$text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
		if(!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
		$list[$name] = $text;
	}
	return array($list, $errors);
}

// The operation of one file: a new chant from the .gabc file, with the common settings
// (the "book" header of the file, when it names GregoBase sources, gives them instead of the common source)
function upload_operation($text, $common, $page) {
	$fields = array();
	if($common['tags']) $fields['tags'] = $common['tags'];
	if($common['source'] && !isset(gb_api_gabc_file_fields($text)['sources'])) $fields['sources'] = array(array('id' => $common['source'], 'page' => (string)$page, 'sequence' => 0, 'extent' => 1));
	return array('comment' => $common['comment'], 'gabc_file' => $text, 'fields' => $fields);
}

// Source and page of a file at the check step: from its book header, or the page asked for the common source
function upload_where($row, $common, $i) {
	global $sources;
	if($row['book']) {
		return implode('<br />', array_map(function($s) use ($sources) { return h($sources[$s['id']]['title'].', '.$sources[$s['id']]['year'].($s['page'] !== '' ? ', p. '.$s['page'] : '')); }, $row['book']));
	}
	return $common['source'] ? '<input name="file['.$i.'][page]" size="5" aria-label="Page" />' : '';
}

function upload_common($post) {
	$tags = array_values(array_filter(array_map('trim', explode(',', (string)($post['tags'] ?? ''))), 'strlen'));
	return array('source' => intval($post['source'] ?? 0), 'tags' => $tags, 'comment' => trim((string)($post['comment'] ?? '')),
		'prepared_with' => gb_clean_agent((string)($post['prepared_with'] ?? '')));
}

$errors = array();
$step = 'form';
$rows = array();
$result = null;
if($can && !GB_READONLY && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = (string)($_POST['action'] ?? '');
	$common = upload_common($_POST);
	if(!csrf_check($_POST, 'upload')) {
		$errors[] = 'The form has expired. Please try again.';
	} elseif(mb_strlen($common['comment']) < GB_API_MIN_COMMENT) {
		$errors[] = 'Describe the upload in the comment (at least '.GB_API_MIN_COMMENT.' characters): it is shown in the history of every score.';
	} elseif($common['source'] && !isset($sources[$common['source']])) {
		$errors[] = 'Unknown source.';
	} elseif($action === 'check') {
		list($files, $errors) = upload_files($_FILES['files'] ?? array());
		if(!$files && !$errors) $errors[] = 'Choose .gabc files, or a .zip of them.';
		if(count($files) > GB_API_BATCH_MAX) {
			$errors[] = count($files).' files: at most '.GB_API_BATCH_MAX.' at a time.';
			$files = array();
		}
		$ctx = gb_api_site_context(gb_user_by('id', $current_user->ID));
		ksort($files, SORT_NATURAL | SORT_FLAG_CASE);
		$seen = array(); // incipit|usage|mode of the files that can be added: duplicates inside the upload
		foreach($files as $name => $text) {
			$r = gb_api_create($ctx, upload_operation($text, $common, ''), true);
			$notes = array();
			$fields = gb_api_gabc_file_fields($text, $notes);
			$key = gb_sort_key($fields['incipit'] ?? '').'|'.($fields['usage'] ?? '').'|'.($fields['mode'] ?? '');
			if($r['ok'] && isset($seen[$key])) {
				$r = gb_api_fail(409, 'possible_duplicate', 'Same incipit, usage and mode as '.$seen[$key], array('chants' => array(), 'file' => $seen[$key]));
			} elseif($r['ok']) {
				$seen[$key] = $name;
			}
			$rows[] = array('name' => $name, 'text' => $text, 'result' => $r, 'incipit' => $fields['incipit'] ?? '',
				'usage' => $fields['usage'] ?? '', 'mode' => $fields['mode'] ?? '', 'book' => $fields['sources'] ?? array(), 'notes' => $notes);
		}
		if($files) $step = 'check';
	} elseif($action === 'apply') {
		$chosen = array();
		foreach((array)($_POST['file'] ?? array()) as $i => $f) {
			if(empty($_POST['add'][$i])) continue;
			$text = base64_decode((string)($f['text'] ?? ''), true);
			if($text === false) continue;
			$op = upload_operation($text, $common, (string)($f['page'] ?? ''));
			$op['allow_duplicate'] = !empty($f['duplicate']);
			$chosen[] = array('name' => (string)($f['name'] ?? ''), 'op' => $op);
		}
		if(!$chosen) {
			$errors[] = 'No file chosen.';
		} elseif(count($chosen) > GB_API_BATCH_MAX) {
			$errors[] = 'At most '.GB_API_BATCH_MAX.' files at a time.';
		} else {
			$ctx = gb_api_site_context(gb_user_by('id', $current_user->ID));
			$ctx['batch_id'] = gb_api_batch_start($current_user->ID, 0, $common['comment'], count($chosen), $common['prepared_with']);
			$ctx['prepared_with'] = $common['prepared_with'];
			$result = array('batch' => $ctx['batch_id'], 'added' => 0, 'failed' => array());
			foreach($chosen as $c) {
				$r = gb_api_create($ctx, $c['op'], false);
				if($r['ok']) $result['added']++;
				else $result['failed'][] = array($c['name'], $r['message']);
			}
			$step = 'done';
		}
	}
}

include('include/header.php');
echo '<div class="page upload">'."\n<h2>".h($title)."</h2>\n";
if(!$can) {
	echo $logged_in ? "<p>The batch upload is for editors and admins.</p>\n"
		: '<p>Please <a href="'.h(u('login', array('redirect_to' => u('upload')))).'">log in</a>.</p>'."\n";
	echo "</div>\n";
	include('include/footer.php');
	exit;
}
if(GB_READONLY) {
	echo "<p>GregoBase is read-only for now.</p></div>\n";
	include('include/footer.php');
	exit;
}
echo gb_form_errors($errors);

if($step === 'done') {
	echo '<p>'.intval($result['added']).' score(s) added, as <a href="'.u('batch/'.intval($result['batch'])).'">batch '.intval($result['batch']).'</a>'
		.' (the list of what was added).</p>'."\n";
	if($result['failed']) {
		echo "<p>Not added:</p><ul>\n";
		foreach($result['failed'] as $f) echo '<li>'.h($f[0]).': '.h($f[1])."</li>\n";
		echo "</ul>\n";
	}
	echo '<p><a href="'.u('upload').'">Another upload</a></p>'."\n</div>\n";
	include('include/footer.php');
	exit;
}

$common = upload_common($_POST);
$source_select = function($selected) use ($sources) {
	$html = '<select name="source" id="source"><option value="0">(none)</option>';
	foreach($sources as $k => $s) {
		$html .= '<option value="'.intval($k).'"'.selected($k, $selected).'>'.h(($s['period'] ?: $s['year']).' - '.$s['title'].' ('.$s['editor'].')').'</option>';
	}
	return $html.'</select>';
};

if($step === 'check') {
	$ok = count(array_filter($rows, function($r) { return $r['result']['ok']; }));
	echo '<p>'.count($rows).' file(s) read, '.$ok.' can be added. Nothing has been written yet.</p>'."\n";
	echo '<form action="'.u('upload').'" method="post">'.csrf_field('upload').'<input type="hidden" name="action" value="apply" />'
		.'<input type="hidden" name="source" value="'.intval($common['source']).'" /><input type="hidden" name="tags" value="'.h(implode(', ', $common['tags'])).'" />'
		.'<input type="hidden" name="comment" value="'.h($common['comment']).'" /><input type="hidden" name="prepared_with" value="'.h($common['prepared_with']).'" />'."\n";
	$book = count(array_filter($rows, function($r) { return $r['book']; }));
	$page_column = $common['source'] || $book;
	if($book) echo '<p>'.$book.' file(s) name their source and page in their <tt>book</tt> header: they are used instead of the source chosen.</p>'."\n";
	echo '<table class="upload-check"><tr><th>Add</th><th>File</th><th>Incipit</th><th>Usage</th><th>Mode</th>'.($page_column ? '<th>Source, page</th>' : '').'<th>Check</th></tr>'."\n";
	foreach($rows as $i => $row) {
		$r = $row['result'];
		$dup = !$r['ok'] && $r['error'] === 'possible_duplicate';
		echo '<tr><td><input type="checkbox" name="add['.$i.']" value="1"'.($r['ok'] ? ' checked="checked"' : '').($r['ok'] || $dup ? '' : ' disabled="disabled"').' />'
			.'<input type="hidden" name="file['.$i.'][name]" value="'.h($row['name']).'" /><input type="hidden" name="file['.$i.'][text]" value="'.h(base64_encode($row['text'])).'" />'
			.($dup ? '<input type="hidden" name="file['.$i.'][duplicate]" value="1" />' : '').'</td>'
			.'<td>'.h($row['name']).'</td><td>'.h($row['incipit']).'</td><td>'.h($row['usage']).'</td><td>'.h($row['mode']).'</td>'
			.($page_column ? '<td>'.upload_where($row, $common, $i).'</td>' : '').'<td>';
		foreach($row['notes'] as $n) echo h($n).'<br />';
		if($r['ok']) {
			echo 'OK';
		} elseif($dup) {
			echo 'Possible duplicate of ';
			if(isset($r['details']['file'])) echo h($r['details']['file']);
			foreach($r['details']['chants'] as $k => $c) echo ($k ? ', ' : '').'<a href="'.u('chant/'.intval($c['id'])).'">#'.intval($c['id']).'</a>';
			echo ': tick to add it anyway';
		} else {
			echo h($r['message']);
			if(!empty($r['details']['gregorio']['log'])) echo '<br /><tt>'.nl2br(h(implode("\n", array_slice($r['details']['gregorio']['log'], 0, 5)))).'</tt>';
		}
		echo "</td></tr>\n";
	}
	echo "</table>\n";
	echo '<p>Source: '.($common['source'] ? h($sources[$common['source']]['title']) : 'none').' · Tags: '.h(implode(', ', $common['tags']) ?: 'none').' · Comment: <i>'.h($common['comment']).'</i>'.($common['prepared_with'] > '' ? ' · Prepared with: '.h($common['prepared_with']) : '').'</p>'."\n";
	echo '<p><input type="submit" value="Add the chosen scores" /> <a href="'.u('upload').'">Start again</a></p></form>'."\n</div>\n";
	include('include/footer.php');
	exit;
}

echo '<p>Add up to '.GB_API_BATCH_MAX.' new scores at once from <code>.gabc</code> files, or a <code>.zip</code> of them.
The headers <code>name</code>, <code>office-part</code>, <code>mode</code>, <code>mode-differentia</code>, <code>transcriber</code> and <code>commentary</code> fill the fields of each score.
Each file is checked first (gregorio, possible duplicates); nothing is written before you confirm. The scores added form a batch, listed on one page.</p>
<form action="'.u('upload').'" method="post" enctype="multipart/form-data">'.csrf_field('upload').'<input type="hidden" name="action" value="check" />
<p><label for="files">Files</label><br /><input type="file" name="files[]" id="files" multiple="multiple" accept=".gabc,.zip" required="required" /></p>
<p><label for="source">Source of the scores</label><br />'.$source_select($common['source']).' <span class="version">(the page of each one is asked at the next step; a <tt>book</tt> header as GregoBase writes it, e.g. <tt>book: The Liber Usualis, 1961, p. 12;</tt>, gives the source and page of its file instead)</span></p>
<p><label for="tags">Tags for all the scores</label> <span class="version">(separated by commas)</span><br /><input name="tags" id="tags" value="'.h(implode(', ', $common['tags'])).'" style="width:100%" /></p>
<p><label for="comment">Comment</label> <span class="version">(shown in the history of every score)</span><br /><input name="comment" id="comment" value="'.h($common['comment']).'" required="required" minlength="'.GB_API_MIN_COMMENT.'" style="width:100%" placeholder="Hymns of the Antiphonale monasticum 1934, transcribed by ..." /></p>
<p><label for="prepared_with">Prepared with an AI</label> <span class="version">(if an AI transcribed or corrected these files, its name, e.g. Claude Opus 4: the history shows it beside yours)</span><br /><input name="prepared_with" id="prepared_with" value="'.h($common['prepared_with']).'" maxlength="100" style="width:100%" /></p>
<p><input type="submit" value="Check the files" /></p>
</form>
</div>
';
include('include/footer.php');
