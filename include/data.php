<?php
/*
 * Records of the open data (phase 2 of the modernisation): the same JSON structure is served
 * by the API (api/index.php) and written by the nightly export (deploy/export.php, gregobase.json.gz).
 * No personal data: no accounts, no history of who changed what, no IP addresses.
 */

require_once(__DIR__.'/txt.php');
require_once(__DIR__.'/gabc.php');
require_once(__DIR__.'/duplicates.php');

const GB_DATA_LICENSE = 'CC0-1.0';
const GB_DATA_LICENSE_URL = 'https://creativecommons.org/publicdomain/zero/1.0/';

function gb_int_or_null($v) {
	return ($v === null || $v === '') ? null : (int)$v;
}

function gb_str_or_null($v) {
	return ($v === null || $v === '') ? null : (string)$v;
}

function gb_iso_time($t) {
	return $t ? gmdate('Y-m-d\TH:i:s\Z', (int)$t) : null;
}

function gb_usages_record() {
	global $txt;
	$out = array();
	foreach($txt['usage'] as $code => $label) {
		$out[] = array('code' => $code, 'label' => $label, 'annotation' => gb_str_or_null($txt['usage_s'][$code] ?? ''));
	}
	return $out;
}

function gb_source_record($s, $base_url) {
	return array(
		'id' => (int)$s['id'],
		'title' => $s['title'],
		'editor' => gb_str_or_null($s['editor']),
		'year' => gb_int_or_null($s['year']),
		'period' => gb_str_or_null($s['period']),
		'description' => gb_str_or_null($s['description']),
		'url' => $base_url.'source/'.(int)$s['id'],
	);
}

/*
 * Full record of a chant.
 *   $chant_sources: its rows of chant_sources; $tags: list of array(id, tag)
 *   $last_change: time of its latest change (changesets), or null
 * The GABC of the chants under copyright isn't given (as on the site).
 */
function gb_chant_record($c, $chant_sources, $tags, $sources, $base_url, $last_change = null) {
	global $txt;
	$id = (int)$c['id'];
	$copyrighted = !empty($c['copyrighted']);
	list($storage, $elements) = gb_chant_content($c);
	$usage = gb_str_or_null($c['office-part']);
	$r = array(
		'id' => $id,
		'url' => $base_url.'chant/'.$id,
		'incipit' => $c['incipit'],
		'usage' => $usage,
		'usage_label' => $usage !== null ? ($txt['usage'][$usage] ?? null) : null,
		'mode' => gb_str_or_null($c['mode']),
		'mode_var' => gb_str_or_null($c['mode_var']),
		'version' => gb_str_or_null($c['version']),
		'languages' => gb_chant_languages($c),
		'cantus_id' => gb_str_or_null($c['cantusid']),
		'initial' => (int)$c['initial'],
		'first_word' => gb_str_or_null($c['first_word'] ?? null),
		'transcriber' => gb_str_or_null($c['transcriber']),
		'commentary' => gb_str_or_null($c['commentary']),
		'remarks' => gb_str_or_null($c['remarks']),
		'copyrighted' => $copyrighted,
		'duplicate_of' => gb_duplicate_value($c['duplicateof'] ?? null), // null, N > 0 (duplicate of N) or -1 (soft-deleted)
		'gregorio_version' => gb_str_or_null($c['gregorio_version'] ?? null),
		'last_change' => gb_iso_time($last_change),
		'sources' => array(),
		'tags' => array(),
		'gabc' => null,
		'gabc_verses' => null,
		'tex_verses' => null,
		'downloads' => array(),
	);
	foreach($chant_sources as $s) {
		$src = $sources[$s['source']] ?? null;
		$r['sources'][] = array(
			'id' => (int)$s['source'],
			'title' => $src ? $src['title'] : null,
			'year' => $src ? gb_int_or_null($src['year']) : null,
			'page' => (string)$s['page'],
			'sequence' => (int)$s['sequence'],
			'extent' => (int)$s['extent'],
		);
	}
	foreach($tags as $t) {
		$r['tags'][] = array('id' => (int)$t[0], 'tag' => $t[1]);
	}
	if(!$copyrighted && $elements) {
		// "string": a single GABC; "list": GABC and TeX elements, rendered one after the other
		$r['gabc'] = array('storage' => $storage, 'elements' => array());
		foreach($elements as $e) {
			$r['gabc']['elements'][] = array('type' => $e[0], 'content' => $e[1]);
		}
		$r['gabc_verses'] = gb_str_or_null($c['gabc_verses']);
		$r['tex_verses'] = gb_str_or_null($c['tex_verses']);
		$n = count(gb_chant_gabcs($c));
		$d = $base_url.'chant/'.$id.'/';
		if($n == 1) {
			$r['downloads']['gabc'] = $d.'gabc';
		} else {
			for($i = 1; $i <= $n; $i++) $r['downloads']['gabc_'.$i] = $d.'gabc?elem='.$i;
		}
		foreach(array('pdf', 'svg', 'png', 'eps') as $f) $r['downloads'][$f] = $d.$f;
	}
	return $r;
}

// Short record of a chant, for the lists
function gb_chant_summary($c, $base_url) {
	return array(
		'id' => (int)$c['id'],
		'incipit' => $c['incipit'],
		'usage' => gb_str_or_null($c['office-part']),
		'mode' => gb_str_or_null($c['mode']),
		'version' => gb_str_or_null($c['version']),
		'languages' => gb_chant_languages($c),
		'duplicate_of' => gb_duplicate_value($c['duplicateof'] ?? null), // null, N > 0 (duplicate of N) or -1 (soft-deleted)
		'url' => $base_url.'chant/'.(int)$c['id'],
	);
}
