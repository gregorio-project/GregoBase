<?php
/*
 * Editing of the sources (app/source_edit.php), for the accounts with the right 'sources' (GB_RIGHTS).
 *
 * A source is a row of gregobase_sources. Its page images are sources/<id>/<n>.png, where n is the
 * position (from 0) of the page label in the JSON list `pages`; the chants give their page by its
 * label (gregobase_chant_sources.page, at most 16 characters). Labels made of digits are stored as
 * numbers (or strings, if the source has them so), the others as strings; a label that isn't changed
 * keeps its former value and type. A page
 * without label (cover, blank page) is written "(blank)" in the form. Two pages may have the same label
 * (manuscripts): it is allowed, but a chant on that label is shown on the first one.
 * `urls`, when set, links each page to an external facsimile: [start, [one part per page], end]
 * (gb_source_page_url). An empty part, "(blank)" in the form, is a page without link; the start may be empty,
 * each part being then a whole address (a manuscript split between several libraries).
 */

require_once(__DIR__.'/functions.php');

const GB_SOURCE_PAGE_MAX = 16; // length of gregobase_chant_sources.page
const GB_SOURCE_BLANK = '(blank)'; // a page without label, in the form

// Can this account edit the sources? (also false on a read-only site)
function gb_can_edit_sources($user) {
	return !(defined('GB_READONLY') && GB_READONLY) && gb_can($user, 'sources');
}

/*
 * One label per line => list of labels. Empty lines are ignored, "(blank)" is a page without label.
 * $former: the former list, whose values are kept where the label is the same at the same place
 * (so that saving a form without changes changes nothing). New labels made of digits are numbers,
 * unless the former labels made of digits are all strings (the convention of that source).
 */
function gb_source_pages_from_text($text, $former = array()) {
	$pages = array();
	$digits = is_array($former) ? array_filter($former, function($p) { return preg_match('/^[0-9]+$/', (string)$p); }) : array();
	$as_string = $digits && !array_filter($digits, 'is_int');
	foreach(preg_split('/\R/u', (string)$text) as $l) {
		$l = trim($l);
		if($l === '') continue;
		if($l === GB_SOURCE_BLANK) $l = '';
		$i = count($pages);
		if(is_array($former) && array_key_exists($i, $former) && (string)$former[$i] === $l) {
			$pages[] = $former[$i];
		} else {
			$pages[] = (preg_match('/^[0-9]+$/', $l) && !$as_string) ? (int)$l : $l;
		}
	}
	return $pages;
}

function gb_source_pages_to_text($pages) {
	if(!is_array($pages)) return '';
	return implode("\n", array_map(function($p) { return (string)$p === '' ? GB_SOURCE_BLANK : (string)$p; }, $pages));
}

// Title, editor, period and caption are shown as HTML (e.g. "XIII<sup>th</sup> c.", credits with a link):
// only the tags allowed in the remarks of the chants (safe_remarks) are accepted
function gb_source_html_ok($html) {
	$s = preg_replace('#</?(i|b|em|strong|sup|sub|u)>|<br ?/?>|<a href="https?://[^\s"<>]*"(?: target="_blank")?>|</a>#i', '', (string)$html);
	return strpos($s, '<') === false;
}

/*
 * Checks the fields of the form ($former_row: the row before, for an existing source).
 * Returns array($row, $errors, $warnings): $row has the columns of
 * gregobase_sources (pages and urls as JSON or NULL), $errors prevent the saving.
 */
function gb_source_validate($post, $former_row = null) {
	$errors = array();
	$warnings = array();
	$str = function($k) use ($post) { return trim((string)($post[$k] ?? '')); };

	$row = array(
		'title' => $str('title'),
		'editor' => $str('editor'),
		'year' => null,
		'period' => $str('period') !== '' ? $str('period') : null,
		'description' => $str('description'),
		'caption' => $str('caption'),
		'pages' => null,
		'urls' => null,
	);
	// A field that isn't changed (but for the spaces around it) keeps its former value
	foreach(array('title', 'editor', 'period', 'description', 'caption') as $f) {
		if($former_row && $row[$f] === trim((string)($former_row[$f] ?? ''))) $row[$f] = $former_row[$f];
	}
	if($row['title'] === '') $errors[] = 'The title is required.';
	if(mb_strlen($row['title']) > 256) $errors[] = 'The title is longer than 256 characters.';
	if(mb_strlen($row['editor']) > 128) $errors[] = 'The editor is longer than 128 characters.';
	if($row['period'] !== null && mb_strlen($row['period']) > 128) $errors[] = 'The period is longer than 128 characters.';
	if($str('year') !== '') {
		if(!preg_match('/^-?[0-9]{1,4}$/', $str('year'))) {
			$errors[] = 'The year must be a number.';
		} else {
			$row['year'] = (int)$str('year');
		}
	}
	if($row['year'] === null && $row['period'] === null) $warnings[] = 'Neither a year nor a period: the source will be listed first.';
	foreach(array('title', 'editor', 'period', 'caption') as $f) {
		if(!gb_source_html_ok($row[$f])) {
			$errors[] = 'The '.$f.' may only contain the tags &lt;i&gt;, &lt;b&gt;, &lt;em&gt;, &lt;strong&gt;, &lt;sup&gt;, &lt;sub&gt;, &lt;u&gt;, &lt;br /&gt; and links &lt;a href="https://…"&gt;.';
		}
	}

	$former_pages = json_decode($former_row['pages'] ?? '', true);
	$former_urls = json_decode($former_row['urls'] ?? '', true);
	$pages = gb_source_pages_from_text($post['pages'] ?? '', $former_pages);
	foreach($pages as $p) {
		if(mb_strlen((string)$p) > GB_SOURCE_PAGE_MAX) {
			$errors[] = 'The page label "'.h($p).'" is longer than '.GB_SOURCE_PAGE_MAX.' characters.';
		}
	}
	if($pages) {
		$row['pages'] = json_encode($pages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$labels = array_map('strval', $pages);
		$twice = array_unique(array_diff_assoc($labels, array_unique($labels)));
		if($twice) $warnings[] = 'Some labels are used for several pages ('.h(implode(', ', array_slice($twice, 0, 10))).(count($twice) > 10 ? '…' : '').'): a chant on such a label is shown on the first of them.';
	}

	$prefix = $str('urls_prefix');
	$parts = gb_source_pages_from_text($post['urls_parts'] ?? '', is_array($former_urls) ? ($former_urls[1] ?? array()) : array());
	$suffix = $str('urls_suffix');
	if($prefix !== '' || $parts || $suffix !== '') {
		if(count($parts) != count($pages)) {
			$errors[] = 'The links to the facsimile need one part per page ((blank) for a page without link): '.count($parts).' parts for '.count($pages).' pages.';
		} else {
			$urls = array($prefix, $parts, $suffix);
			foreach($parts as $i => $part) {
				if((string)$part !== '' && gb_source_page_url($urls, $i) === null) {
					$errors[] = 'The link of the page '.h($pages[$i]).' (line '.($i + 1).'), '.h($prefix.$part.$suffix).', isn\'t an http:// or https:// address.';
					break;
				}
			}
			$row['urls'] = json_encode($urls, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		}
	}
	// Same lists as before: the former JSON is kept as it is (some are written with spaces)
	foreach(array('pages', 'urls') as $f) {
		if($former_row && $row[$f] !== null && json_decode($row[$f], true) === json_decode((string)$former_row[$f], true)) {
			$row[$f] = $former_row[$f];
		}
	}
	return array($row, $errors, $warnings);
}

// Values of the form for a row of gregobase_sources (or an empty form)
function gb_source_form_values($row) {
	$urls = json_decode($row['urls'] ?? '', true);
	return array(
		'title' => $row['title'] ?? '',
		'editor' => $row['editor'] ?? '',
		'year' => $row['year'] ?? '',
		'period' => $row['period'] ?? '',
		'description' => $row['description'] ?? '',
		'caption' => $row['caption'] ?? '',
		'pages' => gb_source_pages_to_text(json_decode($row['pages'] ?? '', true)),
		'urls_prefix' => is_array($urls) ? (string)$urls[0] : '',
		'urls_parts' => is_array($urls) ? gb_source_pages_to_text($urls[1]) : '',
		'urls_suffix' => is_array($urls) ? (string)($urls[2] ?? '') : '',
	);
}

// Chants of a source whose page label isn't in a list of labels (NULL: no label at all): list of array(chant_id, page)
function gb_source_orphaned_links($id, $pages_json) {
	$labels = array_flip(array_map('strval', json_decode((string)$pages_json, true) ?: array()));
	$out = array();
	foreach(db_all('SELECT chant_id, page FROM '.db('chant_sources').' WHERE source = ? ORDER BY sequence', [intval($id)]) as $l) {
		if(!isset($labels[(string)$l['page']])) $out[] = array((int)$l['chant_id'], (string)$l['page']);
	}
	return $out;
}

// Creates (id 0) or updates a source; returns its id
function gb_source_save($id, $row) {
	$cols = array('title', 'editor', 'year', 'period', 'description', 'caption', 'pages', 'urls');
	$values = array_map(function($c) use ($row) { return $row[$c]; }, $cols);
	if($id == 0) {
		db_exec('INSERT INTO '.db('sources').' ('.implode(', ', array_map(function($c) { return '`'.$c.'`'; }, $cols)).') VALUES ('.db_placeholders($cols).')', $values);
		$id = (int)db_insert_id();
	} else {
		db_exec('UPDATE '.db('sources').' SET '.implode(', ', array_map(function($c) { return '`'.$c.'` = ?'; }, $cols)).' WHERE id = ?', array_merge($values, [intval($id)]));
	}
	return $id;
}

// Number of chants linked to a source
function gb_source_chant_count($id) {
	return (int)db_value('SELECT COUNT(DISTINCT chant_id) FROM '.db('chant_sources').' WHERE source = ?', [intval($id)]);
}

/*
 * Deletes a source without chants. Its page images aren't deleted: they are moved to
 * sources/deleted/<id>-<time>/, from where an administrator can bring them back.
 * Returns null, or why it wasn't deleted (chants still linked, images that can't be moved): then nothing changes.
 */
function gb_source_delete($id) {
	$n = gb_source_chant_count($id);
	if($n > 0) return $n.' chant(s) are linked to this source: it can\'t be deleted.';
	if(!db_value('SELECT 1 FROM '.db('sources').' WHERE id = ?', [intval($id)])) return 'This source doesn\'t exist.';
	$dir = dirname(__DIR__).'/sources/'.intval($id);
	if(is_dir($dir)) {
		$trash = dirname(__DIR__).'/sources/deleted';
		$to = $trash.'/'.intval($id).'-'.time();
		for($k = 2; file_exists($to); $k++) $to = $trash.'/'.intval($id).'-'.time().'-'.$k; // two changes in the same second
		if((!is_dir($trash) && !@mkdir($trash, 0775, true)) || !@rename($dir, $to)) {
			error_log('GregoBase: cannot move '.$dir.' to '.$to);
			return 'The page images of this source can\'t be moved aside (sources/deleted/, permissions of the server): nothing was deleted.';
		}
	}
	db_exec('DELETE FROM '.db('sources').' WHERE id = ?', [intval($id)]);
	return null;
}
