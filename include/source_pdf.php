<?php
/*
 * Page images of a source from a PDF (app/source_import.php, app/source_edit.php, deploy/pdf-worker.php).
 *
 * 1. The browser uploads the PDF in chunks (gregobase.js), small enough for the limits of PHP
 *    (upload_max_filesize, post_max_size), into the upload directory, out of the web root by default.
 * 2. The import is then queued (gregobase_source_imports). The PDF worker, a service apart from the
 *    rendering of the scores and with a lower priority, splits it with mutool into PNG images 480 pixels
 *    wide (grayscale, or color), the format of the existing images, in a working directory, in the same
 *    sandbox as TeX (GB_TEX_WRAPPER).
 * 3. Once every page is rendered, the images are put in sources/<id>/: they replace all the images, or are
 *    inserted before a given image (the following ones are renumbered); the page labels of the source are
 *    replaced or inserted in the same way, generated from the rules given at the upload. The new set of
 *    images is made in a directory of its own, which then takes the place of the former one (moved to
 *    sources/deleted/): an import that fails leaves the source as it was.
 *    As in the form of the source, a replacement is refused if a chant of the source would lose its page.
 *    Mode "images": the images replace all the images, and the labels of the source are kept.
 *
 * Labels: each rule gives a PDF page and the label of that page, e.g. {from: 5, label: "1"},
 * {from: 300, label: "1*"}, {from: 320, label: "<1>"}: the number in the label goes up by one with each
 * page until the next rule (leading zeros are kept: "001"); a label without number is repeated; the pages
 * before the first rule have no label. Roman numbers aren't generated: such pages are labelled by hand in
 * the form of the source afterwards, as any correction.
 */

require_once(__DIR__.'/functions.php');
require_once(__DIR__.'/sources_edit.php');

const GB_PDF_IMAGE_WIDTH = 480;  // pixels, as the existing page images
const GB_PDF_BATCH = 20;         // pages rendered by one call of mutool
const GB_PDF_STALE = 86400;      // an upload left unfinished for a day is given up

// Directory of the uploaded PDFs, shared by PHP and the PDF worker (GB_UPLOAD_DIR in include/config.php,
// else the temporary directory of TeX, which install.sh sets to the site's own tmp/)
function gb_pdf_upload_dir() {
	$dir = defined('GB_UPLOAD_DIR') ? GB_UPLOAD_DIR
		: (defined('GB_TEX_TMPDIR') ? GB_TEX_TMPDIR : sys_get_temp_dir()).'/gregobase-uploads';
	if(!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
		throw new RuntimeException('Cannot create the upload directory '.$dir);
	}
	// In the web root (a development set-up): never served
	$root = realpath(dirname(__DIR__));
	$real = realpath($dir);
	if($root && $real && strpos($real.'/', $root.'/') === 0 && !is_file($dir.'/.htaccess')) {
		@file_put_contents($dir.'/.htaccess', "Require all denied\n");
	}
	return $dir;
}

function gb_pdf_max_bytes() {
	return (defined('GB_PDF_MAX_MB') ? (int)GB_PDF_MAX_MB : 1024) * 1048576;
}

// Bytes of an ini size ("8M")
function gb_ini_bytes($v) {
	$v = trim((string)$v);
	$n = (int)$v;
	switch(strtoupper(substr($v, -1))) {
		case 'G': $n *= 1024;
		case 'M': $n *= 1024;
		case 'K': $n *= 1024;
	}
	return $n;
}

// Size of the chunks sent by the browser: half of what PHP accepts, between 256 KB and 8 MB
function gb_pdf_chunk_size($upload_max = null, $post_max = null) {
	$limit = min(gb_ini_bytes($upload_max ?? ini_get('upload_max_filesize')), gb_ini_bytes($post_max ?? ini_get('post_max_size')));
	return max(262144, min(8388608, intdiv($limit, 2)));
}

/*
 * Rules of the form (from[], label[]) => array($rules, $errors), rules sorted by PDF page.
 * $pdf_pages: number of pages of the PDF if known (else the pages are only checked later).
 */
function gb_pdf_parse_rules($from, $label, $pdf_pages = null) {
	$rules = array();
	$errors = array();
	foreach((array)$from as $i => $f) {
		$f = trim((string)$f);
		$l = trim((string)(((array)$label)[$i] ?? ''));
		if($f === '' && $l === '') continue;
		if(!preg_match('/^[0-9]+$/', $f) || (int)$f < 1) {
			$errors[] = 'Numbering: "'.h($f).'" isn\'t a page of the PDF.';
			continue;
		}
		if($pdf_pages !== null && (int)$f > $pdf_pages) {
			$errors[] = 'Numbering: the PDF has only '.intval($pdf_pages).' pages (rule at page '.intval($f).').';
			continue;
		}
		if($l === GB_SOURCE_BLANK) $l = '';
		if(mb_strlen($l) > GB_SOURCE_PAGE_MAX) {
			$errors[] = 'Numbering: the label "'.h($l).'" is longer than '.GB_SOURCE_PAGE_MAX.' characters.';
			continue;
		}
		if(isset($rules[(int)$f])) {
			$errors[] = 'Numbering: two rules for the page '.intval($f).' of the PDF.';
			continue;
		}
		$rules[(int)$f] = array('from' => (int)$f, 'label' => $l);
	}
	ksort($rules);
	return array(array_values($rules), $errors);
}

/*
 * Labels of the $n pages of a PDF from the rules (see the top of this file). Labels made of digits are
 * numbers, unless $digits_as_strings (the convention of the source).
 */
function gb_pdf_labels($n, $rules, $digits_as_strings = false) {
	$labels = array_fill(0, max(0, $n), '');
	foreach($rules as $k => $r) {
		$end = isset($rules[$k + 1]) ? $rules[$k + 1]['from'] - 1 : $n;
		$has_number = preg_match('/^(\D*)(\d+)(.*)$/s', $r['label'], $m);
		for($p = $r['from']; $p <= min($end, $n); $p++) {
			if($has_number) {
				$num = (string)((int)$m[2] + $p - $r['from']);
				$l = $m[1].str_pad($num, strlen($m[2]), '0', STR_PAD_LEFT).$m[3];
			} else {
				$l = $r['label'];
			}
			$labels[$p - 1] = (!$digits_as_strings && preg_match('/^[0-9]+$/', $l) && $l[0] !== '0') ? (int)$l : $l;
		}
	}
	return $labels;
}

// Does this list of labels keep its digit labels as strings? (see gb_source_pages_from_text)
function gb_pdf_digits_as_strings($pages) {
	$digits = is_array($pages) ? array_filter($pages, function($p) { return preg_match('/^[0-9]+$/', (string)$p); }) : array();
	return $digits && !array_filter($digits, 'is_int');
}

// Number of places of a source: its images on disk, or its labels if it has more labels than images
function gb_pdf_slots($pages, $image_count) {
	return max(is_array($pages) ? count($pages) : 0, (int)$image_count);
}

// Labels after the insertion of $labels before the image $position (pages without label up to there if needed)
function gb_pdf_insert_labels($pages, $position, $labels) {
	$pages = array_pad(is_array($pages) ? $pages : array(), $position, '');
	array_splice($pages, $position, 0, $labels);
	return $pages;
}

/*
 * Why the labels $labels can't be those of the source (null if they can): too long, or, if they replace
 * all its labels, some chants of the source would lose their page (those already without page don't count).
 */
function gb_pdf_check_labels($source, $mode, $labels) {
	if($mode === 'images') return null; // the labels of the source are kept
	foreach($labels as $l) {
		if(mb_strlen((string)$l) > GB_SOURCE_PAGE_MAX) {
			return 'The generated label "'.$l.'" is longer than '.GB_SOURCE_PAGE_MAX.' characters: change the numbering.';
		}
	}
	if($mode !== 'replace') return null;
	$lost = gb_pdf_lost_labels($source, $labels);
	if(!$lost) return null;
	$chants = count(array_unique(array_merge(...array_values($lost))));
	return $chants.' chant(s) of the source would lose their page, as these labels wouldn\'t be generated: '
		.implode(', ', array_slice(array_keys($lost), 0, 20)).(count($lost) > 20 ? '...' : '')
		.'. Change the numbering, or insert the pages instead of replacing them.';
}

// Labels of a source (in their order) that are the pages of some of its chants
function gb_pdf_used_labels($id, $pages) {
	$linked = array_flip(array_map('strval', db_column('SELECT DISTINCT page FROM '.db('chant_sources').' WHERE source = ?', [intval($id)])));
	$used = array();
	foreach(is_array($pages) ? $pages : array() as $p) {
		if((string)$p !== '' && isset($linked[(string)$p])) $used[(string)$p] = true;
	}
	return array_map('strval', array_keys($used));
}

// Labels of the chants of a source missing from $labels: label => ids of the chants (chants already without page left out)
function gb_pdf_lost_labels($source, $labels) {
	$before = array();
	foreach(gb_source_orphaned_links($source['id'], $source['pages']) as $o) $before[$o[0].'|'.$o[1]] = true;
	$lost = array();
	foreach(gb_source_orphaned_links($source['id'], json_encode(array_values($labels))) as $o) {
		if(!isset($before[$o[0].'|'.$o[1]])) $lost[$o[1]][] = $o[0];
	}
	return $lost;
}

// ---------------------------------------------------------------- imports (database)

function gb_pdf_import($id) {
	return db_row('SELECT * FROM '.db('source_imports').' WHERE id = ?', [intval($id)]);
}

// The import of a source not finished yet (uploading, queued, running), or null
function gb_pdf_current_import($source_id) {
	return db_row('SELECT * FROM '.db('source_imports').' WHERE source_id = ? AND status IN (\'uploading\', \'queued\', \'running\') ORDER BY id DESC LIMIT 1', [intval($source_id)]);
}

function gb_pdf_last_import($source_id) {
	return db_row('SELECT * FROM '.db('source_imports').' WHERE source_id = ? ORDER BY id DESC LIMIT 1', [intval($source_id)]);
}

// Starts an upload; returns its row
function gb_pdf_start($source_id, $user_id, $mode, $position, $rules, $color, $size) {
	$file = bin2hex(random_bytes(16)).'.pdf';
	touch(gb_pdf_upload_dir().'/'.$file);
	db_exec('INSERT INTO '.db('source_imports').' (source_id, user_id, status, mode, position, rules, color, file, size, created) VALUES (?, ?, \'uploading\', ?, ?, ?, ?, ?, ?, ?)',
		[intval($source_id), intval($user_id), $mode, intval($position), json_encode($rules, JSON_UNESCAPED_UNICODE), $color ? 1 : 0, $file, intval($size), time()]);
	return gb_pdf_import(db_insert_id());
}

// Appends a chunk (uploaded file $tmp) at $offset; returns an error message or null
function gb_pdf_append($import, $tmp, $offset) {
	if($import['status'] !== 'uploading') return 'This upload is closed.';
	if((int)$offset !== (int)$import['received']) return 'Chunk out of order (expected at '.intval($import['received']).').';
	$data = file_get_contents($tmp);
	if($data === false || $data === '') return 'Empty chunk.';
	if((int)$offset === 0 && substr($data, 0, 5) !== '%PDF-') return 'This file isn\'t a PDF.';
	if((int)$offset + strlen($data) > min((int)$import['size'], gb_pdf_max_bytes())) return 'The file is larger than announced or than allowed.';
	// The chunk takes its place before being written: of two requests with the same chunk, only one goes on
	if(db_exec('UPDATE '.db('source_imports').' SET received = received + ? WHERE id = ? AND status = \'uploading\' AND received = ?',
		[strlen($data), intval($import['id']), intval($offset)]) != 1) {
		return 'Chunk out of order (sent twice?).';
	}
	$f = @fopen(gb_pdf_upload_dir().'/'.$import['file'], 'c');
	$ok = $f && fseek($f, (int)$offset) === 0 && fwrite($f, $data) === strlen($data);
	if($f) fclose($f);
	if(!$ok) {
		db_exec('UPDATE '.db('source_imports').' SET received = received - ? WHERE id = ?', [strlen($data), intval($import['id'])]);
		return 'Cannot write the file.';
	}
	return null;
}

// All the chunks are there: the import goes to the queue of the PDF worker
function gb_pdf_queue($import) {
	if($import['status'] !== 'uploading') return 'This upload is closed.';
	if((int)$import['received'] !== (int)$import['size']) return 'The upload isn\'t complete ('.intval($import['received']).' bytes of '.intval($import['size']).').';
	db_exec('UPDATE '.db('source_imports').' SET status = \'queued\' WHERE id = ? AND status = \'uploading\'', [intval($import['id'])]);
	return null;
}

function gb_pdf_cancel($import) {
	if(!in_array($import['status'], array('uploading', 'queued'), true)) return false;
	db_exec('UPDATE '.db('source_imports').' SET status = \'cancelled\', finished = ? WHERE id = ? AND status IN (\'uploading\', \'queued\')', [time(), intval($import['id'])]);
	@unlink(gb_pdf_upload_dir().'/'.$import['file']);
	return true;
}

// ---------------------------------------------------------------- PDF worker

function gb_pdf_heartbeat_file() {
	return gb_pdf_upload_dir().'/worker-alive';
}

function gb_pdf_worker_alive() {
	$f = gb_pdf_heartbeat_file();
	return is_file($f) && time() - filemtime($f) < 120;
}

// Takes the next queued import, or null
function gb_pdf_claim() {
	for($try = 0; $try < 3; $try++) {
		$id = db_value('SELECT id FROM '.db('source_imports').' WHERE status = \'queued\' ORDER BY id LIMIT 1');
		if(!$id) return null;
		if(db_exec('UPDATE '.db('source_imports').' SET status = \'running\', started = ? WHERE id = ? AND status = \'queued\'', [time(), intval($id)]) == 1) {
			return gb_pdf_import($id);
		}
	}
	return null;
}

// Interrupted imports (worker stopped) are queued again; unfinished uploads older than a day are given up
function gb_pdf_recover() {
	db_exec('UPDATE '.db('source_imports').' SET status = \'queued\', pages_done = 0 WHERE status = \'running\'');
	foreach(db_all('SELECT * FROM '.db('source_imports').' WHERE status = \'uploading\' AND created < ?', [time() - GB_PDF_STALE]) as $i) {
		gb_pdf_cancel($i);
	}
}

// Runs a command of mutool in $dir, in the sandbox of TeX if any; returns array(ok, output lines)
function gb_pdf_exec($dir, $cmd, $timeout = 600) {
	$wrapper = defined('GB_TEX_WRAPPER') ? GB_TEX_WRAPPER.' ' : '';
	$out = array();
	$status = 0;
	exec('cd '.escapeshellarg($dir).' && timeout -k 10 '.intval($timeout).' '.$wrapper.$cmd.' < /dev/null 2>&1', $out, $status);
	return array($status === 0, $out);
}

function gb_pdf_page_count($dir, $pdf) {
	list($ok, $out) = gb_pdf_exec($dir, 'mutool show '.escapeshellarg($pdf).' trailer/Root/Pages/Count');
	foreach($out as $l) if($ok && preg_match('/^\s*([0-9]+)\s*$/', $l, $m)) return (int)$m[1];
	list($ok, $out) = gb_pdf_exec($dir, 'mutool info '.escapeshellarg($pdf));
	foreach($out as $l) if(preg_match('/^Pages:\s*([0-9]+)/', $l, $m)) return (int)$m[1];
	return 0;
}

/*
 * Splits the PDF of an import (status running) and puts its images and labels in the source.
 * $progress($done, $total) is called after each batch of pages. Returns null, or an error message.
 * The source is changed only once every page is rendered.
 */
function gb_pdf_process($import, $root, $progress = null) {
	$base = defined('GB_TEX_TMPDIR') ? GB_TEX_TMPDIR : sys_get_temp_dir();
	$work = $base.'/gregobase-pdf-'.bin2hex(random_bytes(8));
	if(!mkdir($work, 0700)) return 'Cannot create a working directory.';
	try {
		$pdf = gb_pdf_upload_dir().'/'.$import['file'];
		if(!is_file($pdf) || filesize($pdf) == 0) return 'The uploaded file is missing.';
		// A link or a copy: the upload stays until the import ends (an interrupted import starts again)
		if(!@link($pdf, $work.'/source.pdf') && !copy($pdf, $work.'/source.pdf')) return 'Cannot read the uploaded file.';
		$n = gb_pdf_page_count($work, 'source.pdf');
		if($n < 1) return 'mutool can\'t read this PDF.';
		list($rules, $errors) = gb_pdf_parse_rules(array_column(json_decode($import['rules'], true) ?: array(), 'from'),
			array_column(json_decode($import['rules'], true) ?: array(), 'label'), $n);
		if($errors) return strip_tags(html_entity_decode(implode(' ', $errors)));
		db_exec('UPDATE '.db('source_imports').' SET pdf_pages = ? WHERE id = ?', [$n, intval($import['id'])]);
		// The labels are checked before the pages are rendered (and again when they are published)
		$source = db_row('SELECT * FROM '.db('sources').' WHERE id = ?', [intval($import['source_id'])]);
		if(!$source) return 'The source has been deleted.';
		$pages = json_decode($source['pages'] ?? '', true);
		$error = gb_pdf_check_labels($source, $import['mode'], gb_pdf_labels($n, $rules, gb_pdf_digits_as_strings($pages)));
		if($error) return $error;
		mkdir($work.'/images', 0700);
		$space = $import['color'] ? 'rgb' : 'gray';
		for($a = 1; $a <= $n; $a += GB_PDF_BATCH) {
			$b = min($n, $a + GB_PDF_BATCH - 1);
			list($ok, $out) = gb_pdf_exec($work, 'mutool draw -q -w '.GB_PDF_IMAGE_WIDTH.' -c '.$space.' -o images/%d.png source.pdf '.$a.'-'.$b);
			if(!$ok) return 'mutool failed on the pages '.$a.'-'.$b.': '.implode(' ', array_slice($out, -3));
			for($p = $a; $p <= $b; $p++) {
				if(!is_file($work.'/images/'.$p.'.png')) return 'mutool made no image for the page '.$p.'.';
			}
			if($progress) $progress($b, $n);
		}
		return gb_pdf_publish($import, $root, $work.'/images', $n, $rules);
	} finally {
		gb_pdf_remove_dir($work);
	}
}

/*
 * Puts the $n images (1.png...) of $dir in the source, and its labels; returns null or an error message.
 * The new set of images is made in sources/.import-<id>-*, hard links to the images kept; it then takes
 * the place of sources/<id>, moved to sources/deleted/<id>-<time>. Until then nothing has changed.
 */
function gb_pdf_publish($import, $root, $dir, $n, $rules) {
	$source = db_row('SELECT * FROM '.db('sources').' WHERE id = ?', [intval($import['source_id'])]);
	if(!$source) return 'The source has been deleted.';
	$id = intval($source['id']);
	$pages = json_decode($source['pages'] ?? '', true);
	if(!is_array($pages)) $pages = array();
	$labels = gb_pdf_labels($n, $rules, gb_pdf_digits_as_strings($pages));
	$error = gb_pdf_check_labels($source, $import['mode'], $labels);
	if($error) return $error;
	$images = $root.'/sources/'.$id;
	$existing = gb_source_image_count($root, $id);

	$new = $root.'/sources/.import-'.$id.'-'.bin2hex(random_bytes(4));
	if(!@mkdir($new, 0777, true)) return 'Cannot create '.$new.'.';
	$trash = null;
	try {
		if($import['mode'] === 'replace') {
			$position = 0;
			$pages = $labels;
		} elseif($import['mode'] === 'images') {
			// The images only: the labels of the source are kept (e.g. a source whose labels are there, not its images)
			$position = 0;
		} else {
			// Images without label count too, so that none is left behind
			$position = max(0, min((int)$import['position'], gb_pdf_slots($pages, $existing)));
			$pages = gb_pdf_insert_labels($pages, $position, $labels);
			for($i = 0; $i < $existing; $i++) {
				$from = $images.'/'.$i.'.png';
				$to = $new.'/'.($i < $position ? $i : $i + $n).'.png';
				if(!@link($from, $to) && !@copy($from, $to)) return 'Cannot copy the image '.$i.' of the source.';
			}
		}
		for($p = 1; $p <= $n; $p++) {
			$to = $new.'/'.($position + $p - 1).'.png';
			if(!@rename($dir.'/'.$p.'.png', $to)) return 'Cannot move the image '.$p.'.';
			@chmod($to, 0644);
		}
		// The new directory takes the place of the former one
		if(is_dir($images)) {
			if(!is_dir($root.'/sources/deleted')) @mkdir($root.'/sources/deleted', 0777, true);
			$trash = $root.'/sources/deleted/'.$id.'-'.time();
			for($k = 2; file_exists($trash); $k++) $trash = $root.'/sources/deleted/'.$id.'-'.time().'-'.$k;
			if(!@rename($images, $trash)) {
				$trash = null;
				return 'Cannot move the former images aside.';
			}
		}
		if(!@rename($new, $images)) {
			if($trash) @rename($trash, $images);
			return 'Cannot put the new images in place.';
		}
		try {
			db_exec('UPDATE '.db('sources').' SET pages = ? WHERE id = ?',
				[json_encode($pages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);
		} catch(Throwable $e) {
			// Back to the former images
			if(@rename($images, $new) && $trash) @rename($trash, $images);
			throw $e;
		}
		return null;
	} finally {
		gb_pdf_remove_dir($new);
	}
}

function gb_pdf_remove_dir($dir) {
	if(!is_dir($dir)) return;
	foreach(scandir($dir) ?: array() as $f) {
		if($f === '.' || $f === '..') continue;
		is_dir($dir.'/'.$f) && !is_link($dir.'/'.$f) ? gb_pdf_remove_dir($dir.'/'.$f) : @unlink($dir.'/'.$f);
	}
	@rmdir($dir);
}

// The import is over (done or failed): its upload isn't needed any more
function gb_pdf_finish($import, $error) {
	db_exec('UPDATE '.db('source_imports').' SET status = ?, error = ?, finished = ? WHERE id = ?',
		[$error === null ? 'done' : 'error', $error, time(), intval($import['id'])]);
	@unlink(gb_pdf_upload_dir().'/'.$import['file']);
}

// Number of images of a source on disk (sources/<id>/0.png, 1.png... without gap)
function gb_source_image_count($root, $id) {
	$n = 0;
	while(is_file($root.'/sources/'.intval($id).'/'.$n.'.png')) $n++;
	return $n;
}
