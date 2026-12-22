<?php
/*
 * Read-only JSON API of GregoBase (phase 2 of the modernisation), described in api/openapi.yaml.
 *
 *   /api/                        this list
 *   /api/chants                  chants (filters: usage, mode, language, source, tag, since; page, per_page)
 *   /api/chants/{id}             one chant, with its GABC
 *   /api/chants/{id}/gabc        its GABC file (elem, first_verse, options), as download.php
 *   /api/sources, /api/sources/{id}
 *   /api/tags, /api/tags/{id}
 *   /api/usages
 *   /api/changes?since=          chants changed since a date
 *
 * The routes come from api/.htaccess (?route=), or from the path after index.php (/api/index.php/chants/12).
 * Same records as the nightly export (include/data.php). Anyone can call it, from any site (CORS).
 * As on the site, a duplicate redirects (301) to the chant at the end of its chain of duplicates; a
 * soft-deleted chant is gone (410) (include/duplicates.php). Both stay in the lists with duplicates=1
 * (duplicate_of: N or -1), and in /changes.
 */

define('GB_SUBDIR', 'api');
chdir(dirname(__DIR__));
require('include/db.php');
require('include/sources.php');
require_once('include/data.php');
require_once('include/chant_write.php');
require_once('include/duplicates.php');

const GB_API_VERSION = '1.0';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS'); // the writes (api/write.php) aren't open to other sites' pages
header('Access-Control-Allow-Headers: Content-Type');
if(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
	http_response_code(204);
	exit;
}

$base = gb_base_url();
$api = $base.'api/';

function api_json($data, $code = 200) {
	http_response_code($code);
	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: public, max-age=300');
	echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
	exit;
}

function api_error($code, $message) {
	http_response_code($code);
	header('Content-Type: application/json; charset=UTF-8');
	echo json_encode(array('error' => $message), JSON_UNESCAPED_SLASHES), "\n";
	exit;
}

// Prepared query: returns all the rows, with numbers as numbers (for the JSON)
function api_rows($sql, $params = array()) {
	global $pdo;
	$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
	try {
		return db_all($sql, $params);
	} finally {
		$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
	}
}

// A date: Unix time or anything strtotime() understands (2026-12-01, 2026-12-01T10:00:00Z)
function api_time($v, $name) {
	$v = trim((string)$v);
	if(preg_match('/^\d+$/', $v)) return (int)$v;
	$t = strtotime($v);
	if($t === false) api_error(400, "Wrong date in $name: use a Unix time or an ISO 8601 date");
	return $t;
}

function api_int_param($name, $default, $min, $max) {
	if(!isset($_GET[$name]) || $_GET[$name] === '') return $default;
	if(!preg_match('/^\d+$/', (string)$_GET[$name])) api_error(400, "$name must be a number");
	return max($min, min($max, (int)$_GET[$name]));
}

function api_chant($id) {
	$rows = api_rows('SELECT c.*, r.gregorio_version FROM '.db('chants').' c LEFT JOIN '.db('renderings').' r ON r.chant_id = c.id WHERE c.id = ?', array($id));
	if(!$rows) api_error(404, 'No chant '.$id);
	return $rows[0];
}

function api_chant_tags($id) {
	$tags = array();
	foreach(api_rows('SELECT t.id, t.tag FROM '.db('chant_tags').' ct JOIN '.db('tags').' t ON t.id = ct.tag_id WHERE ct.chant_id = ? ORDER BY t.tag', array($id)) as $t) {
		$tags[] = array((int)$t['id'], $t['tag']);
	}
	return $tags;
}

function api_last_change($id) {
	$r = api_rows('SELECT MAX(time) AS t FROM '.db('changesets').' WHERE chant_id = ?', array($id));
	return $r[0]['t'] ?? null;
}

// ---------------------------------------------------------------- route
$route = (string)($_GET['route'] ?? ($_SERVER['PATH_INFO'] ?? ''));
$parts = array_values(array_filter(explode('/', trim($route, '/')), 'strlen'));
$what = $parts[0] ?? '';
$id = $parts[1] ?? null;

// Writes, and what needs a token: api/write.php
if(!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'), true) || in_array($what, array('me', 'batch', 'batches', 'proposals'), true)) {
	if($id !== null && !preg_match('/^\d+$/', $id)) api_error(404, 'Unknown resource');
	require(__DIR__.'/write.php');
	exit;
}
if($id !== null && !preg_match('/^\d+$/', $id) && !($what === 'usages')) api_error(404, 'Unknown resource');
if(count($parts) > 3 || (count($parts) == 3 && !($what === 'chants' && $parts[2] === 'gabc'))) api_error(404, 'Unknown resource');

switch($what) {
case '':
	api_json(array(
		'name' => 'GregoBase API',
		'version' => GB_API_VERSION,
		'documentation' => $api.'openapi.yaml',
		'license' => GB_DATA_LICENSE,
		'license_url' => GB_DATA_LICENSE_URL,
		'downloads' => $base.'downloads',
		'endpoints' => array(
			'chants' => $api.'chants',
			'chant' => $api.'chants/{id}',
			'chant_gabc' => $api.'chants/{id}/gabc',
			'sources' => $api.'sources',
			'source' => $api.'sources/{id}',
			'tags' => $api.'tags',
			'tag' => $api.'tags/{id}',
			'usages' => $api.'usages',
			'changes' => $api.'changes?since={date}',
		),
	));

case 'chants':
	if($id === null) {
		$where = array();
		$params = array();
		if(($_GET['duplicates'] ?? '') !== '1') $where[] = 'c.duplicateof IS NULL';
		if(isset($_GET['usage']) && $_GET['usage'] !== '') {
			$where[] = 'c.`office-part` = ?'; $params[] = (string)$_GET['usage'];
		}
		if(isset($_GET['mode']) && $_GET['mode'] !== '') {
			$where[] = 'c.mode = ?'; $params[] = (string)$_GET['mode'];
		}
		if(isset($_GET['language']) && $_GET['language'] !== '') {
			$where[] = 'FIND_IN_SET(?, c.language)'; $params[] = (string)$_GET['language'];
		}
		if(isset($_GET['source']) && $_GET['source'] !== '') {
			$where[] = 'EXISTS (SELECT 1 FROM '.db('chant_sources').' cs WHERE cs.chant_id = c.id AND cs.source = ?)';
			$params[] = api_int_param('source', 0, 0, PHP_INT_MAX);
		}
		if(isset($_GET['tag']) && $_GET['tag'] !== '') {
			$where[] = 'EXISTS (SELECT 1 FROM '.db('chant_tags').' ct WHERE ct.chant_id = c.id AND ct.tag_id = ?)';
			$params[] = api_int_param('tag', 0, 0, PHP_INT_MAX);
		}
		if(isset($_GET['since']) && $_GET['since'] !== '') {
			$where[] = 'EXISTS (SELECT 1 FROM '.db('changesets').' ch WHERE ch.chant_id = c.id AND ch.time >= ?)';
			$params[] = api_time($_GET['since'], 'since');
		}
		$w = $where ? ' WHERE '.implode(' AND ', $where) : '';
		$per_page = api_int_param('per_page', 100, 1, 1000);
		$page = api_int_param('page', 1, 1, PHP_INT_MAX);
		$total = (int)api_rows('SELECT COUNT(*) AS n FROM '.db('chants').' c'.$w, $params)[0]['n'];
		$rows = api_rows('SELECT c.id, c.incipit, c.`office-part`, c.mode, c.version, c.language, c.duplicateof FROM '.db('chants').' c'.$w
			.' ORDER BY c.id LIMIT ? OFFSET ?', array_merge($params, array($per_page, ($page - 1) * $per_page)));
		$items = array();
		foreach($rows as $c) {
			$s = gb_chant_summary($c, $base);
			$s['api'] = $api.'chants/'.$s['id'];
			$items[] = $s;
		}
		$query = $_GET;
		unset($query['route']);
		$next = null;
		if($page * $per_page < $total) {
			$query['page'] = $page + 1;
			$next = $api.'chants?'.http_build_query($query);
		}
		api_json(array('total' => $total, 'page' => $page, 'per_page' => $per_page, 'next' => $next, 'items' => $items));
	}
	$id = (int)$id;
	$c = api_chant($id);
	$target = gb_duplicate_target($id, $c['duplicateof']);
	if($target === -1) api_error(410, 'Chant '.$id.' was deleted');
	if($target !== null) {
		$query = $_GET;
		unset($query['route']);
		$to = $api.'chants/'.$target.(isset($parts[2]) ? '/'.$parts[2] : '').($query ? '?'.http_build_query($query) : '');
		header('Location: '.$to, true, 301);
		api_json(array('error' => 'Chant '.$id.' is a duplicate of chant '.$target, 'location' => $to), 301);
	}
	$cs = gb_chant_sources($id);
	if(($parts[2] ?? '') === 'gabc') {
		if(!empty($c['copyrighted'])) api_error(403, 'This tune is still under copyright');
		$gabcs = gb_chant_gabcs($c);
		$elem = isset($_GET['elem']) ? api_int_param('elem', 1, 0, 1000) : null;
		if($elem === null && count($gabcs) > 1) api_error(400, 'This chant has '.count($gabcs).' GABC elements: choose one with ?elem=1 to '.count($gabcs));
		$options = gb_parse_gabc_options($_GET['options'] ?? '');
		if($options === false) api_error(400, 'Unknown or incompatible options (one of i/j, u/v, lig/nolig, noaccents/accents3, nonabc, noheights/norhythm)');
		$g = gb_gabc_file($c, $cs, $sources, $elem, ($_GET['first_verse'] ?? '') === '1', $options, $base.'chant/'.$id);
		if($g === null) api_error(404, 'No GABC');
		header('Content-Type: text/plain; charset=UTF-8');
		header('Cache-Control: public, max-age=300');
		header('Content-Disposition: inline; filename="'.gb_chant_filename($c).($elem !== null && count($gabcs) > 1 ? '.'.$elem : '').'.gabc"');
		echo $g;
		exit;
	}
	$r = gb_chant_record($c, $cs, api_chant_tags($id), $sources, $base, api_last_change($id));
	$r['api'] = $api.'chants/'.$id;
	// To give back with a change (PATCH): refused if the chant has changed since
	$r['revision'] = gb_chant_revision(gb_chant_load($id));
	header('ETag: "'.$r['revision'].'"');
	if($r['gabc']) {
		$n = count(gb_chant_gabcs($c));
		$r['downloads']['gabc_api'] = $api.'chants/'.$id.'/gabc'.($n > 1 ? '?elem={1..'.$n.'}' : '');
	}
	api_json($r);

case 'sources':
	if($id === null) {
		$list = array();
		$counts = array();
		foreach(api_rows('SELECT source, COUNT(DISTINCT chant_id) AS n FROM '.db('chant_sources').' GROUP BY source') as $r) {
			$counts[(int)$r['source']] = (int)$r['n'];
		}
		foreach($sources as $s) {
			$r = gb_source_record($s, $base);
			$r['chants'] = $counts[(int)$s['id']] ?? 0;
			$r['api'] = $api.'sources/'.(int)$s['id'];
			$list[] = $r;
		}
		api_json(array('total' => count($list), 'items' => $list));
	}
	$id = (int)$id;
	if(!isset($sources[$id])) api_error(404, 'No source '.$id);
	$r = gb_source_record($sources[$id], $base);
	$r['pages'] = $sources[$id]['pages'] ?: null;
	$r['chants'] = array();
	foreach(api_rows('SELECT cs.page, cs.sequence, cs.extent, c.id, c.incipit, c.`office-part`, c.mode, c.version, c.duplicateof FROM '
			.db('chant_sources').' cs JOIN '.db('chants').' c ON c.id = cs.chant_id WHERE cs.source = ? ORDER BY cs.sequence, c.id', array($id)) as $c) {
		$s = gb_chant_summary($c, $base);
		$s['api'] = $api.'chants/'.$s['id'];
		$s = array_merge(array('page' => (string)$c['page'], 'sequence' => (int)$c['sequence'], 'extent' => (int)$c['extent']), $s);
		$r['chants'][] = $s;
	}
	api_json($r);

case 'tags':
	if($id === null) {
		$list = array();
		foreach(api_rows('SELECT t.id, t.tag, COUNT(ct.chant_id) AS n FROM '.db('tags').' t LEFT JOIN '.db('chant_tags').' ct ON ct.tag_id = t.id GROUP BY t.id, t.tag ORDER BY t.tag') as $t) {
			$list[] = array('id' => (int)$t['id'], 'tag' => $t['tag'], 'chants' => (int)$t['n'], 'api' => $api.'tags/'.(int)$t['id']);
		}
		api_json(array('total' => count($list), 'items' => $list));
	}
	$id = (int)$id;
	$t = api_rows('SELECT id, tag FROM '.db('tags').' WHERE id = ?', array($id));
	if(!$t) api_error(404, 'No tag '.$id);
	$r = array('id' => (int)$t[0]['id'], 'tag' => $t[0]['tag'], 'url' => $base.'tag/'.(int)$t[0]['id'], 'chants' => array());
	foreach(api_rows('SELECT c.id, c.incipit, c.`office-part`, c.mode, c.version, c.duplicateof FROM '.db('chant_tags').' ct JOIN '
			.db('chants').' c ON c.id = ct.chant_id WHERE ct.tag_id = ? ORDER BY c.id', array($id)) as $c) {
		$s = gb_chant_summary($c, $base);
		$s['api'] = $api.'chants/'.$s['id'];
		$r['chants'][] = $s;
	}
	api_json($r);

case 'usages':
	if($id !== null) api_error(404, 'Unknown resource');
	api_json(array('items' => gb_usages_record()));

case 'changes':
	if($id !== null) api_error(404, 'Unknown resource');
	if(!isset($_GET['since']) || $_GET['since'] === '') api_error(400, 'Give the date with ?since= (Unix time or ISO 8601)');
	$since = api_time($_GET['since'], 'since');
	$limit = api_int_param('limit', 500, 1, 5000);
	// Who made the change isn't given (no personal data); the chant pages show it
	// Next page: ?since=<time of the last change>&after=<its chant id> (several changes can have the same time)
	$after = api_int_param('after', -1, -1, PHP_INT_MAX);
	$rows = api_rows('SELECT chant_id, time, comment FROM '.db('changesets').' WHERE (time > ? OR (time = ? AND chant_id > ?))'
		.' ORDER BY time, chant_id LIMIT ?', array($since, $since, $after, $limit + 1));
	$more = count($rows) > $limit;
	$rows = array_slice($rows, 0, $limit);
	$items = array();
	foreach($rows as $r) {
		$items[] = array('chant_id' => (int)$r['chant_id'], 'time' => gb_iso_time($r['time']), 'comment' => gb_str_or_null($r['comment']),
			'api' => $api.'chants/'.(int)$r['chant_id']);
	}
	$last = end($rows);
	$next = $more ? $api.'changes?since='.(int)$last['time'].'&after='.(int)$last['chant_id'].'&limit='.$limit : null;
	api_json(array('since' => gb_iso_time($since), 'items' => $items, 'next' => $next));

case 'openapi.yaml':
	header('Content-Type: application/yaml; charset=UTF-8');
	readfile(__DIR__.'/openapi.yaml');
	exit;

default:
	api_error(404, 'Unknown resource');
}
