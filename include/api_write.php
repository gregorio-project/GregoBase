<?php
/*
 * Write API: personal tokens, checks of every write, proposals, batches and their revert.
 * The HTTP side is in api/write.php; the pages are app/account.php (tokens), app/proposals.php, app/batch.php.
 *
 * Every write goes through gb_chant_save() (include/chant_write.php), so it leaves a changeset like an
 * edit on the site, with the token, the agent (for an AI) and the batch. Before it, in this order:
 *   1. the chant must still be at the revision the write started from (else 409)
 *   2. the fields must be valid (unknown fields, values or permissions are refused, never ignored)
 *   3. no token can remove music: notes, signs, bars... (gb_music_lost, include/gabc_music.php)
 *   4. gregorio must not report errors that weren't there before (gregorio alone, no TeX)
 *   5. a new chant that looks like an existing one is refused unless allow_duplicate
 *   6. a comment of at least GB_API_MIN_COMMENT characters, shown in the history
 * With dry_run, nothing is written and the answer says what would be.
 * GB_API_AGENT_MODE (include/config.php) says what AI agents may do:
 *   'humans'    (default) only people write, by hand or with their scripts: agent tokens can't be made, and can only read
 *   'proposals' the writes of agent tokens are kept as proposals that a person accepts or rejects (/proposals)
 *   'direct'    agent tokens write directly, with all the checks below
 */

require_once(__DIR__.'/chant_write.php');
require_once(__DIR__.'/gabc_music.php');
require_once(__DIR__.'/render.php');

// Settings (can be set in include/config.php)
if(!defined('GB_API_WRITE')) define('GB_API_WRITE', true);              // false: no write through the API
if(!defined('GB_API_AGENT_MODE')) define('GB_API_AGENT_MODE', 'humans'); // humans, proposals or direct (see above)
if(!defined('GB_API_GREGORIO_CHECK')) define('GB_API_GREGORIO_CHECK', true); // false only where gregorio isn't installed (tests)
if(!defined('GB_API_LIMITS')) define('GB_API_LIMITS', array(
	// per token: writes a minute, edits a day, new chants a day, dry runs a day
	'script' => array('minute' => 60, 'edit' => 2000, 'create' => 500, 'dry' => 5000),
	'agent' => array('minute' => 20, 'edit' => 300, 'create' => 50, 'dry' => 2000),
));
const GB_API_MIN_COMMENT = 10;
const GB_API_BATCH_MAX = 100;
const GB_API_GABC_MAX = 200000; // bytes, for each of gabc, gabc_verses, tex_verses
const GB_API_TOKEN_DAYS = 90;
const GB_API_TOKEN_MAX_DAYS = 366;
const GB_API_LOG_DAYS = 90;

// What a token can do. chants:sources: change the sources of a chant (the page, the sequence)
const GB_API_SCOPES = array(
	'chants:edit' => 'Change existing scores',
	'chants:create' => 'Add new scores',
	'chants:sources' => 'Change the sources (book, page) of scores',
	'pleasefix' => 'Report problems on scores',
);

// ---------------------------------------------------------------- tokens

// Accounts that have contributed (a change, a proofreading or a report), editors and admins can make tokens
function gb_api_can_have_tokens($user) {
	if(!$user || empty($user->ID)) return false;
	if(gb_is_role($user, array('editor', 'admin'))) return true;
	$id = (int)$user->ID;
	return (bool)db_value('SELECT 1 FROM '.db('changesets').' WHERE user_id = ? LIMIT 1', [$id])
		|| (bool)db_value('SELECT 1 FROM '.db('proofreading').' WHERE user_id = ? LIMIT 1', [$id])
		|| (bool)db_value('SELECT 1 FROM '.db('pleasefix').' WHERE user_id = ? LIMIT 1', [$id]);
}

// Makes a token; returns it (shown once: only its hash is kept)
function gb_api_token_create($user_id, $label, $kind, $agent, $scopes, $days = GB_API_TOKEN_DAYS) {
	$token = 'gb_'.bin2hex(random_bytes(20));
	$kind = $kind === 'agent' ? 'agent' : 'script';
	$scopes = array_values(array_intersect(array_keys(GB_API_SCOPES), (array)$scopes));
	$days = max(1, min(GB_API_TOKEN_MAX_DAYS, intval($days)));
	db_exec('INSERT INTO '.db('api_tokens').' (user_id, token_hash, label, kind, agent, scopes, created, expires) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
		[(int)$user_id, hash('sha256', $token), mb_substr(trim((string)$label), 0, 100), $kind,
		 $kind === 'agent' ? mb_substr(trim((string)$agent), 0, 100) : null, implode(',', $scopes), time(), time() + $days * 86400]);
	return $token;
}

function gb_api_token_revoke($token_id, $user_id = null) {
	$sql = 'UPDATE '.db('api_tokens').' SET revoked = ? WHERE id = ? AND revoked IS NULL';
	$params = [time(), (int)$token_id];
	if($user_id !== null) { $sql .= ' AND user_id = ?'; $params[] = (int)$user_id; }
	return db_exec($sql, $params) > 0;
}

// The tokens of an account, newest first
function gb_api_tokens_of($user_id) {
	return db_all('SELECT * FROM '.db('api_tokens').' WHERE user_id = ? ORDER BY created DESC', [(int)$user_id]);
}

// The token given in "Authorization: Bearer gb_..." (or X-GregoBase-Token): array(token row, user row), or a string saying why not
function gb_api_authenticate($header) {
	if(!preg_match('/^\s*Bearer\s+(gb_[0-9a-f]{40})\s*$/i', (string)$header, $m)) return 'Give your token in the header "Authorization: Bearer gb_..."';
	$t = db_row('SELECT * FROM '.db('api_tokens').' WHERE token_hash = ?', [hash('sha256', strtolower($m[1]))]);
	if(!$t) return 'Unknown token';
	if($t['revoked']) return 'This token has been revoked';
	if($t['expires'] < time()) return 'This token has expired: make a new one on your account page';
	$u = gb_user_by('id', $t['user_id']);
	if(!$u || !$u['active']) return 'The account of this token is not active';
	db_exec('UPDATE '.db('api_tokens').' SET last_used = ? WHERE id = ?', [time(), (int)$t['id']]);
	$t['scopes'] = array_values(array_filter(explode(',', (string)$t['scopes'])));
	return array($t, $u);
}

function gb_api_is_agent($t) {
	return ($t['kind'] ?? '') === 'agent';
}

// Name shown in the history: "Olivier Berten via Claude Opus 5.5 (API)"
function gb_api_author_label($user_id, $agent) {
	$name = html_entity_decode(user_display_name($user_id), ENT_QUOTES, 'UTF-8');
	return $agent > '' ? $name.' via '.$agent.' (API)' : $name;
}

// Agents may write (directly or as proposals)
function gb_api_agents_allowed() {
	return in_array(GB_API_AGENT_MODE, array('proposals', 'direct'), true);
}

// ---------------------------------------------------------------- log and limits

// One line per write request (operation: edit, create, fix, batch, revert)
function gb_api_log($token_id, $operation, $path, $status, $dry, $message = null, $chant_id = null, $batch_id = null) {
	db_exec('INSERT INTO '.db('api_log').' (token_id, time, operation, path, chant_id, batch_id, dry_run, status, message) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
		[(int)$token_id, time(), (string)$operation, mb_substr((string)$path, 0, 255), $chant_id === null ? null : (int)$chant_id,
		 $batch_id === null ? null : (int)$batch_id, $dry ? 1 : 0, (int)$status, $message === null ? null : mb_substr((string)$message, 0, 2000)]);
	if(random_int(1, 200) === 1) db_exec('DELETE FROM '.db('api_log').' WHERE time < ?', [time() - GB_API_LOG_DAYS * 86400]);
}

// Remaining quota of a token: array(name => remaining)
function gb_api_quota($t) {
	$limits = GB_API_LIMITS[gb_api_is_agent($t) ? 'agent' : 'script'];
	$id = (int)$t['id'];
	$count = function($where, $params, $since) use ($id) {
		return (int)db_value('SELECT COUNT(*) FROM '.db('api_log').' WHERE token_id = ? AND time > ? AND status < 300'.$where, array_merge([$id, time() - $since], $params));
	};
	return array(
		'minute' => $limits['minute'] - $count('', array(), 60),
		'edit' => $limits['edit'] - $count(' AND dry_run = 0 AND operation = ?', array('edit'), 86400),
		'create' => $limits['create'] - $count(' AND dry_run = 0 AND operation = ?', array('create'), 86400),
		'dry' => $limits['dry'] - $count(' AND dry_run = 1', array(), 86400),
	);
}

// null, or why the operation is over the limits
function gb_api_over_limit($t, $operation, $dry, $n = 1) {
	$q = gb_api_quota($t);
	if($q['minute'] < $n) return 'Too many requests this minute';
	if($dry) return $q['dry'] < $n ? 'Too many dry runs today' : null;
	if(($operation === 'edit' || $operation === 'create') && $q[$operation] < $n) return 'Too many '.($operation === 'edit' ? 'changes' : 'new scores').' today';
	return null;
}

// ---------------------------------------------------------------- fields

// Error of an operation: HTTP status, short code, message, details
function gb_api_fail($status, $code, $message, $details = array()) {
	return array('ok' => false, 'status' => $status, 'error' => $code, 'message' => $message) + ($details ? array('details' => $details) : array());
}

// The fields of a write, named as in the read API, turned into the input of gb_chant_save().
// Returns array(input, ignored names) or a failure. $current: row of the chant, or null for a new one.
function gb_api_fields_input($fields, $current, $t) {
	global $txt;
	if(!is_array($fields) || array_is_list($fields) && $fields) return gb_api_fail(400, 'bad_fields', '"fields" must be an object');
	$map = array('incipit' => 'incipit', 'usage' => 'office-part', 'mode' => 'mode', 'mode_var' => 'mode_var', 'version' => 'version',
		'cantus_id' => 'cantusid', 'initial' => 'initial', 'transcriber' => 'transcriber', 'commentary' => 'commentary',
		'remarks' => 'remarks', 'gabc_verses' => 'gabc_verses', 'tex_verses' => 'tex_verses');
	// Fields of the read API that can't be written here: ignored when unchanged
	$readonly = array('id', 'url', 'api', 'usage_label', 'gregorio_version', 'last_change', 'downloads', 'revision');
	$input = array();
	$ignored = array();
	foreach($fields as $k => $v) {
		if(isset($map[$k])) {
			if($v !== null && !is_string($v) && !is_int($v)) return gb_api_fail(400, 'bad_field', $k.' must be a string');
			$v = (string)$v;
			if(in_array($k, array('gabc_verses', 'tex_verses'), true) && strlen($v) > GB_API_GABC_MAX) return gb_api_fail(413, 'too_large', $k.' is too large');
			if($k !== 'gabc_verses' && $k !== 'tex_verses' && $k !== 'remarks' && mb_strlen($v) > 256) return gb_api_fail(400, 'bad_field', $k.' is too long');
			$input[$map[$k]] = $v;
		} elseif($k === 'languages') {
			$l = gb_language_value(is_array($v) ? $v : array($v));
			if($l === null) return gb_api_fail(400, 'bad_field', 'languages: one or two codes of include/language.php, the main one first');
			$input['language'] = $l;
		} elseif($k === 'gabc') {
			$g = gb_api_gabc_input($v);
			if(is_array($g) && isset($g['ok'])) return $g;
			$input['gabc'] = $g;
		} elseif($k === 'tags') {
			if(!is_array($v)) return gb_api_fail(400, 'bad_field', 'tags must be a list');
			$input['tags'] = array();
			foreach($v as $tag) {
				$name = is_array($tag) ? ($tag['tag'] ?? null) : $tag;
				if(!is_string($name) || trim($name) === '' || mb_strlen($name) > 100) return gb_api_fail(400, 'bad_field', 'Each tag is a name, or an object with "tag"');
				$input['tags'][] = $name;
			}
		} elseif($k === 'sources') {
			if(!in_array('chants:sources', $t['scopes'], true)) return gb_api_fail(403, 'scope', 'This token can\'t change sources (chants:sources)');
			if(!is_array($v)) return gb_api_fail(400, 'bad_field', 'sources must be a list');
			$input['sources'] = array();
			foreach($v as $s) {
				$sid = intval($s['id'] ?? $s['source'] ?? 0);
				if(!$sid || !db_value('SELECT id FROM '.db('sources').' WHERE id = ?', [$sid])) return gb_api_fail(400, 'bad_field', 'Unknown source '.$sid);
				$input['sources'][] = array('source' => $sid, 'page' => (string)($s['page'] ?? ''), 'sequence' => intval($s['sequence'] ?? 0), 'extent' => max(1, intval($s['extent'] ?? 1)));
			}
		} elseif($k === 'copyrighted' || $k === 'duplicate_of') {
			$now = $k === 'copyrighted' ? !empty($current['copyrighted']) : (($current['duplicateof'] ?? 0) > 0 ? (int)$current['duplicateof'] : null);
			if($v !== $now) return gb_api_fail(403, 'editorial', $k.' can only be changed on the site, by an editor');
			$ignored[] = $k;
		} elseif(in_array($k, $readonly, true)) {
			$ignored[] = $k;
		} else {
			return gb_api_fail(400, 'unknown_field', 'Unknown field: '.$k);
		}
	}
	if(isset($input['office-part']) && $input['office-part'] !== '' && !array_key_exists($input['office-part'], $txt['usage'])) {
		return gb_api_fail(400, 'bad_field', 'Unknown usage "'.$input['office-part'].'" (see /api/usages)');
	}
	if(isset($input['mode']) && $input['mode'] !== '' && !array_key_exists($input['mode'], modes())) {
		return gb_api_fail(400, 'bad_field', 'Unknown mode "'.$input['mode'].'"');
	}
	if(isset($input['initial']) && !in_array($input['initial'], array('0', '1', '2'), true)) {
		return gb_api_fail(400, 'bad_field', 'initial is 0, 1 or 2');
	}
	if(array_key_exists('incipit', $input) && trim($input['incipit']) === '') return gb_api_fail(400, 'bad_field', 'The incipit can\'t be empty');
	return array($input, $ignored);
}

// gabc as the read API gives it ({"storage", "elements": [{"type", "content"}]}), or a GABC string:
// its stored form, or a failure
function gb_api_gabc_input($v) {
	if($v === null) return null;
	if(is_string($v)) {
		if(strlen($v) > GB_API_GABC_MAX) return gb_api_fail(413, 'too_large', 'gabc is too large');
		return gb_gabc_value(array(array('gabc', $v)));
	}
	if(!is_array($v) || !isset($v['elements']) || !is_array($v['elements'])) return gb_api_fail(400, 'bad_field', 'gabc is a GABC string, or {"elements": [{"type": "gabc", "content": "..."}]}');
	$elements = array();
	$size = 0;
	foreach($v['elements'] as $e) {
		$type = $e['type'] ?? null;
		$content = $e['content'] ?? null;
		if(!in_array($type, array('gabc', 'tex'), true) || !is_string($content)) return gb_api_fail(400, 'bad_field', 'Each element of gabc has a type (gabc or tex) and a content');
		$size += strlen($content);
		$elements[] = array($type, $content);
	}
	if($size > GB_API_GABC_MAX) return gb_api_fail(413, 'too_large', 'gabc is too large');
	$g = gb_gabc_value($elements);
	// Kept as a list if it was given as one (else one GABC element is stored as a string)
	if($g !== null && ($v['storage'] ?? '') === 'list' && json_decode($g) !== null && is_string(json_decode($g))) {
		$g = gb_clean_field(json_encode(array(array('gabc', json_decode($g), array())), JSON_UNESCAPED_SLASHES));
	}
	return $g;
}

// A .gabc file (headers, %%, score) as the fields of a new chant
function gb_api_gabc_file_fields($file, &$notes = array()) {
	global $txt;
	$file = str_replace("\r", '', (string)$file);
	$p = strpos($file, "\n%%");
	if(substr($file, 0, 2) === '%%') $p = -1;
	if($p === false) return array('gabc' => trim($file));
	$fields = array();
	foreach(explode("\n", substr($file, 0, max(0, $p))) as $line) {
		if(!preg_match('/^\s*([a-z-]+)\s*:\s*(.*?)\s*;?\s*$/i', $line, $m)) continue;
		$name = strtolower($m[1]);
		$value = $m[2];
		if($name === 'name') $fields['incipit'] = $value;
		elseif($name === 'office-part') $fields['usage'] = array_search($value, $txt['usage']) !== false ? array_search($value, $txt['usage']) : $value;
		elseif($name === 'mode') $fields['mode'] = $value;
		elseif($name === 'mode-differentia') $fields['mode_var'] = $value;
		elseif($name === 'transcriber') $fields['transcriber'] = $value;
		elseif($name === 'commentary') $fields['commentary'] = $value;
		elseif($name === 'book') {
			list($found, $unknown) = gb_api_book_sources($value);
			if($found) $fields['sources'] = $found;
			foreach($unknown as $b) $notes[] = 'book "'.$b.'" is no GregoBase source: left out';
		}
	}
	$fields['gabc'] = ltrim(substr($file, $p + 3), "\n");
	return $fields;
}

// Sources of a "book" header as GregoBase writes it in its GABC files (include/gabc.php, gb_book_header):
// "The Liber Usualis, 1961, p. 12 & Graduale Romanum, 1974, p. 3". A source is found by its title and year.
// Returns array(sources as in the read API, list of the parts that match no source).
function gb_api_book_sources($book) {
	$found = array();
	$unknown = array();
	foreach(explode(' & ', (string)$book) as $part) {
		$part = trim($part);
		if($part === '') continue;
		if(preg_match('/^(.+?),\s*(\d{3,4})?\s*,\s*p\.\s*(.*)$/u', $part, $m)) {
			$id = db_value('SELECT id FROM '.db('sources').' WHERE title = ? AND IFNULL(year, \'\') = ? ORDER BY id LIMIT 1', [trim($m[1]), (string)($m[2] ?? '')]);
			if($id) {
				$found[] = array('id' => (int)$id, 'page' => trim($m[3]), 'sequence' => 0, 'extent' => 1);
				continue;
			}
		}
		$unknown[] = $part;
	}
	return array($found, $unknown);
}

// ---------------------------------------------------------------- checks

// Messages of gregorio on a chant (row of gregobase_chants): array('errors' => n, 'log' => lines, 'version'),
// or null when gregorio can't be run here
function gb_api_gregorio($row) {
	if(!GB_API_GREGORIO_CHECK) return array('errors' => 0, 'log' => array(), 'version' => null, 'skipped' => true);
	if(!gb_music_texts($row['gabc'] ?? '', $row['gabc_verses'] ?? '') && ($row['tex_verses'] ?? '') === '') {
		return array('errors' => 0, 'log' => array(), 'version' => null);
	}
	$cwd = getcwd();
	try {
		$check = gb_check_chant($row);
	} finally {
		chdir($cwd); // gregorio runs in a working directory, removed since
	}
	if($check['gregorio_version'] === null && !$check['errors']) return null;
	$errors = 0;
	foreach($check['log'] as $l) {
		if(stripos($l, 'error') !== false) $errors++;
	}
	if($check['errors'] && !$errors) $errors = 1;
	return array('errors' => $errors, 'log' => array_slice($check['log'], 0, 30), 'version' => $check['gregorio_version']);
}

// The chant row after the write: the current one with the given fields
function gb_api_row_after($current, $input) {
	$row = $current ?: array_fill_keys(array_merge(array('id'), GB_CHANT_FIELDS), null);
	$row['id'] = $row['id'] ?? 0;
	foreach(GB_CHANT_FIELDS as $f) {
		if(array_key_exists($f, $input)) $row[$f] = $input[$f];
	}
	return $row;
}

// Checks 3 and 4 (music, gregorio) of a write; returns null or a failure, and fills $report
function gb_api_check_music($t, $current, $after, &$report) {
	$music_fields = array('gabc', 'gabc_verses', 'tex_verses');
	$changed = false;
	foreach($music_fields as $f) {
		if((string)($current[$f] ?? '') !== (string)($after[$f] ?? '')) $changed = true;
	}
	$report['music_changed'] = $current ? gb_music_changed($current['gabc'] ?? '', $current['gabc_verses'] ?? '', $after['gabc'] ?? '', $after['gabc_verses'] ?? '') : false;
	if(!$changed) return null;
	// No token can remove music, script or agent: a person who must delete a sign does it on the site, one score at a time
	if($current) {
		$lost = gb_music_lost(gb_music_counts($current['gabc'] ?? '', $current['gabc_verses'] ?? ''), gb_music_counts($after['gabc'] ?? '', $after['gabc_verses'] ?? ''));
		if($lost) {
			$named = array();
			foreach($lost as $k => $n) $named[GB_MUSIC_KINDS[$k]] = $n;
			return gb_api_fail(422, 'music_removed', 'The API can\'t remove music from a score. If a sign looks wrong, report it with POST /api/chants/{id}/pleasefix so that a person looks at it; a sign that must go is removed on the site, one score at a time.', array('removed' => $named));
		}
	}
	$after_check = gb_api_gregorio($after);
	if($after_check === null) return gb_api_fail(503, 'gregorio_unavailable', 'gregorio can\'t be run on the server: no write of GABC for now');
	$before_check = $current ? gb_api_gregorio($current) : array('errors' => 0, 'log' => array());
	if($before_check === null) return gb_api_fail(503, 'gregorio_unavailable', 'gregorio can\'t be run on the server: no write of GABC for now');
	$report['gregorio'] = array('version' => $after_check['version'], 'errors_before' => $before_check['errors'], 'errors_after' => $after_check['errors'], 'log' => $after_check['log']);
	if($after_check['errors'] > $before_check['errors']) {
		return gb_api_fail(422, 'gregorio_errors', 'gregorio reports errors in the new GABC'.($before_check['errors'] ? ' (more than before)' : ''), array('gregorio' => $report['gregorio']));
	}
	return null;
}

// Existing chants that a new one would duplicate: same incipit (case and accents aside), usage and mode
function gb_api_possible_duplicates($input) {
	$rows = db_all('SELECT id, incipit, `office-part`, mode FROM '.db('chants').' WHERE incipit = ? AND IFNULL(`office-part`, \'\') = ? AND IFNULL(mode, \'\') = ? AND duplicateof IS NULL LIMIT 10',
		[(string)($input['incipit'] ?? ''), (string)($input['office-part'] ?? ''), (string)($input['mode'] ?? '')]);
	$list = array();
	foreach($rows as $r) $list[] = array('id' => (int)$r['id'], 'incipit' => $r['incipit'], 'url' => gb_base_url().'chant/'.(int)$r['id']);
	return $list;
}

function gb_api_comment($req) {
	$comment = trim((string)($req['comment'] ?? ''));
	if(mb_strlen($comment) < GB_API_MIN_COMMENT) return gb_api_fail(400, 'comment', 'Describe the change in "comment" (at least '.GB_API_MIN_COMMENT.' characters): contributors read it in the history');
	return mb_substr($comment, 0, 1000);
}

// ---------------------------------------------------------------- operations

// Context of the operations of a request: array('token' => row, 'user' => row, 'batch_id' => id or null)

// Changes chant $id. $req: revision, comment, fields. Returns array('ok' => true, 'status' => 200|202, ...) or a failure.
function gb_api_edit($ctx, $id, $req, $dry) {
	$t = $ctx['token'];
	if(!in_array('chants:edit', $t['scopes'], true)) return gb_api_fail(403, 'scope', 'This token can\'t change scores (chants:edit)');
	$loaded = gb_chant_load($id);
	if(!$loaded) return gb_api_fail(404, 'not_found', 'No chant '.intval($id));
	$revision = (string)($req['revision'] ?? '');
	if($revision === '') return gb_api_fail(400, 'revision', 'Give the "revision" of the chant you started from (GET /api/chants/'.intval($id).')');
	if($revision !== gb_chant_revision($loaded)) return gb_api_fail(409, 'conflict', 'The chant has changed since this revision: read it again', array('revision' => gb_chant_revision($loaded)));
	$comment = gb_api_comment($req);
	if(is_array($comment)) return $comment;
	$f = gb_api_fields_input($req['fields'] ?? null, $loaded['chant'], $t);
	if(isset($f['ok'])) return $f;
	list($input, $ignored) = $f;
	$report = array('ignored' => $ignored);
	$after = gb_api_row_after($loaded['chant'], $input);
	$fail = gb_api_check_music($t, $loaded['chant'], $after, $report);
	if($fail) return $fail;
	return gb_api_write($ctx, intval($id), $input, $revision, $comment, $dry, $report);
}

// Adds a chant. $req: comment, fields (or gabc_file), allow_duplicate
function gb_api_create($ctx, $req, $dry) {
	$t = $ctx['token'];
	if(!in_array('chants:create', $t['scopes'], true)) return gb_api_fail(403, 'scope', 'This token can\'t add scores (chants:create)');
	$fields = $req['fields'] ?? array();
	$notes = array();
	if(isset($req['gabc_file'])) {
		if(!is_string($req['gabc_file']) || strlen($req['gabc_file']) > GB_API_GABC_MAX) return gb_api_fail(400, 'bad_field', 'gabc_file is the text of a .gabc file');
		$from_file = gb_api_gabc_file_fields($req['gabc_file'], $notes);
		if(isset($from_file['sources']) && !in_array('chants:sources', $t['scopes'], true)) {
			unset($from_file['sources']);
			$notes[] = 'sources of the book header left out: this token can\'t set sources (chants:sources)';
		}
		$fields = array_merge($from_file, is_array($fields) ? $fields : array());
	}
	$comment = trim((string)($req['comment'] ?? '')) === '' ? 'Added to the database' : gb_api_comment($req);
	if(is_array($comment)) return $comment;
	$f = gb_api_fields_input($fields, null, $t);
	if(isset($f['ok'])) return $f;
	list($input, $ignored) = $f;
	if(($input['incipit'] ?? '') === '') return gb_api_fail(400, 'bad_field', 'A new score needs an incipit');
	if(($input['gabc'] ?? null) === null) return gb_api_fail(400, 'bad_field', 'A new score needs its GABC');
	$dups = gb_api_possible_duplicates($input);
	if($dups && empty($req['allow_duplicate'])) {
		return gb_api_fail(409, 'possible_duplicate', 'A score with the same incipit, usage and mode exists: send "allow_duplicate": true if this one is different', array('chants' => $dups));
	}
	$report = array('ignored' => $ignored, 'notes' => $notes);
	$fail = gb_api_check_music($t, null, gb_api_row_after(null, $input), $report);
	if($fail) return $fail;
	return gb_api_write($ctx, 0, $input, null, $comment, $dry, $report);
}

// Reports a problem (pleasefix). $req: text
function gb_api_pleasefix($ctx, $id, $req, $dry) {
	$t = $ctx['token'];
	if(!in_array('pleasefix', $t['scopes'], true)) return gb_api_fail(403, 'scope', 'This token can\'t report problems (pleasefix)');
	if(!db_value('SELECT id FROM '.db('chants').' WHERE id = ?', [intval($id)])) return gb_api_fail(404, 'not_found', 'No chant '.intval($id));
	$text = trim((string)($req['text'] ?? ''));
	if(mb_strlen($text) < GB_API_MIN_COMMENT) return gb_api_fail(400, 'text', 'Describe the problem in "text" (at least '.GB_API_MIN_COMMENT.' characters)');
	if(gb_api_is_agent($t)) $text .= "\n(reported by ".$t['agent'].' through the API)';
	if($dry) return array('ok' => true, 'status' => 200, 'dry_run' => true, 'chant_id' => intval($id), 'text' => $text);
	db_exec('INSERT into '.db('pleasefix').' (chant_id, pleasefix, time, user_id) VALUES (?, ?, ?, ?)', [intval($id), mb_substr($text, 0, 5000), time(), (int)$ctx['user']['id']]);
	return array('ok' => true, 'status' => 201, 'dry_run' => false, 'chant_id' => intval($id), 'pleasefix_id' => db_insert_id(), 'url' => gb_base_url().'chant/'.intval($id));
}

// The write itself (or the proposal, or the dry run), once the checks are done
function gb_api_write($ctx, $id, $input, $revision, $comment, $dry, $report) {
	$t = $ctx['token'];
	$agent = gb_api_is_agent($t) ? $t['agent'] : null;
	if($agent && !empty($report['music_changed'])) $comment .= ' [music changed]';
	$propose = !$dry && $agent && GB_API_AGENT_MODE === 'proposals';
	$meta = array('comment' => $comment, 'dry_run' => $dry || $propose, 'revision' => $revision,
		'token_id' => $t['id'] ? (int)$t['id'] : null, 'agent' => $agent, 'batch_id' => $ctx['batch_id'] ?? null);
	try {
		$r = gb_chant_save($id, $input, (int)$ctx['user']['id'], $meta);
	} catch(GbChantConflict $e) {
		return gb_api_fail(409, 'conflict', 'The chant has changed since this revision: read it again', array('revision' => $e->revision));
	}
	$out = array('ok' => true, 'status' => $dry ? 200 : ($id ? 200 : 201), 'dry_run' => $dry, 'changed' => $r['changed'],
		'chant_id' => $r['id'] ?: null, 'changes' => $r['changes'], 'music_changed' => !empty($report['music_changed']));
	if(isset($report['gregorio'])) $out['gregorio'] = $report['gregorio'];
	if($report['ignored']) $out['ignored'] = $report['ignored'];
	if(!empty($report['notes'])) $out['notes'] = $report['notes'];
	if(!$r['changed']) return $out;
	if($propose) {
		db_exec('INSERT INTO '.db('api_proposals').' (token_id, user_id, agent, chant_id, revision, input, comment, report, batch_id, created, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\')',
			[(int)$t['id'], (int)$ctx['user']['id'], $agent, $id, $revision, json_encode($input, JSON_UNESCAPED_UNICODE), $comment,
			 json_encode(array('changes' => $r['changes'], 'report' => $report), JSON_UNESCAPED_UNICODE), $ctx['batch_id'] ?? null, time()]);
		$pid = db_insert_id();
		$out['status'] = 202;
		$out['proposal'] = array('id' => $pid, 'status' => 'pending', 'api' => gb_base_url().'api/proposals/'.$pid, 'url' => gb_base_url().'proposals');
		$out['message'] = 'Agents\' writes are reviewed on this site: a person will accept or reject this proposal.';
		return $out;
	}
	if(!$dry) {
		$out['chant_id'] = $r['id'];
		$out['revision'] = $r['revision'];
		$out['changeset'] = $r['changeset'];
		$out['url'] = gb_base_url().'chant/'.$r['id'];
		$cs = explode('|', $r['changeset']);
		$out['history'] = gb_base_url().'chant/'.$r['id'].'/history/'.$cs[0].'/'.$cs[2];
		$out['render'] = $r['render'];
	}
	return $out;
}

// ---------------------------------------------------------------- proposals

// Accepts (or rejects) a pending proposal; $reviewer: row of gregobase_users. Returns array(status, message).
function gb_api_proposal_review($pid, $reviewer, $accept) {
	$p = db_row('SELECT * FROM '.db('api_proposals').' WHERE id = ?', [(int)$pid]);
	if(!$p || $p['status'] !== 'pending') return array('error', 'This proposal is no longer pending.');
	if((int)$p['user_id'] === (int)$reviewer['id']) return array('error', 'A proposal made with your own token must be reviewed by someone else.');
	if(!$accept) {
		db_exec('UPDATE '.db('api_proposals').' SET status = \'rejected\', reviewed_by = ?, reviewed = ? WHERE id = ? AND status = \'pending\'', [(int)$reviewer['id'], time(), (int)$pid]);
		return array('rejected', 'Proposal rejected.');
	}
	$input = json_decode($p['input'], true);
	$meta = array('comment' => $p['comment'].' (accepted by '.$reviewer['display_name'].')', 'revision' => $p['revision'] ?: null,
		'token_id' => (int)$p['token_id'], 'agent' => $p['agent'], 'batch_id' => $p['batch_id'] ?: null);
	try {
		$r = gb_chant_save((int)$p['chant_id'], $input, (int)$p['user_id'], $meta);
	} catch(GbChantConflict $e) {
		db_exec('UPDATE '.db('api_proposals').' SET status = \'stale\', reviewed_by = ?, reviewed = ? WHERE id = ?', [(int)$reviewer['id'], time(), (int)$pid]);
		return array('stale', 'The score has changed since this proposal was made: it can\'t be applied any more.');
	} catch(InvalidArgumentException $e) {
		return array('error', $e->getMessage());
	}
	db_exec('UPDATE '.db('api_proposals').' SET status = \'accepted\', reviewed_by = ?, reviewed = ?, chant_id = ?, changeset = ? WHERE id = ?',
		[(int)$reviewer['id'], time(), (int)$r['id'], $r['changeset'], (int)$pid]);
	return array('accepted', 'Proposal accepted and written.', $r['id']);
}

// A proposal as the API shows it
function gb_api_proposal_record($p) {
	return array('id' => (int)$p['id'], 'status' => $p['status'], 'chant_id' => $p['chant_id'] ? (int)$p['chant_id'] : null,
		'comment' => $p['comment'], 'created' => gb_iso_time($p['created']), 'reviewed' => gb_iso_time($p['reviewed']),
		'changeset' => $p['changeset'], 'batch_id' => $p['batch_id'] ? (int)$p['batch_id'] : null);
}

// ---------------------------------------------------------------- batches

// Context of the batch upload page (app/upload.php): an editor on the site, without a token
function gb_api_site_context($user) {
	return array('token' => array('id' => 0, 'kind' => 'script', 'agent' => null, 'scopes' => array_keys(GB_API_SCOPES)),
		'user' => $user, 'batch_id' => null);
}

// New batch of $user (token 0: from the site); returns its id
function gb_api_batch_start($user_id, $token_id, $comment, $operations) {
	db_exec('INSERT INTO '.db('api_batches').' (user_id, token_id, created, comment, operations) VALUES (?, ?, ?, ?, ?)',
		[(int)$user_id, (int)$token_id, time(), mb_substr(trim((string)$comment), 0, 1000), (int)$operations]);
	return db_insert_id();
}

// Runs the operations of a batch. $req: comment, apply (false: dry run), atomic, operations.
function gb_api_batch($ctx, $req) {
	$ops = $req['operations'] ?? null;
	if(!is_array($ops) || !$ops || !array_is_list($ops)) return gb_api_fail(400, 'operations', '"operations" is a list of operations');
	if(count($ops) > GB_API_BATCH_MAX) return gb_api_fail(400, 'operations', 'At most '.GB_API_BATCH_MAX.' operations in a batch');
	$seen = array();
	foreach($ops as $i => $op) {
		if(!is_array($op) || !in_array($op['op'] ?? '', array('edit', 'create', 'pleasefix'), true)) return gb_api_fail(400, 'operations', 'Operation '.$i.': "op" is edit, create or pleasefix');
		if($op['op'] === 'edit') {
			$cid = intval($op['id'] ?? 0);
			if(isset($seen[$cid])) return gb_api_fail(400, 'operations', 'Chant '.$cid.' is changed twice in this batch: one change per chant');
			$seen[$cid] = true;
		}
	}
	$apply = !empty($req['apply']);
	$run = function($op, $dry) use (&$ctx) {
		switch($op['op']) {
			case 'edit': return gb_api_edit($ctx, intval($op['id'] ?? 0), $op, $dry);
			case 'create': return gb_api_create($ctx, $op, $dry);
			default: return gb_api_pleasefix($ctx, intval($op['id'] ?? 0), $op, $dry);
		}
	};
	$results = array();
	if(!$apply || !empty($req['atomic'])) {
		foreach($ops as $i => $op) $results[$i] = $run($op, true);
		$failed = count(array_filter($results, function($r) { return !$r['ok']; }));
		if(!$apply || $failed) {
			return array('ok' => true, 'status' => 200, 'dry_run' => true, 'applied' => false, 'failed' => $failed,
				'message' => $apply ? 'Nothing was written: '.$failed.' operation(s) would fail (atomic batch)' : 'Dry run: send "apply": true to write', 'results' => $results);
		}
	}
	$ctx['batch_id'] = gb_api_batch_start($ctx['user']['id'], $ctx['token']['id'], $req['comment'] ?? '', count($ops));
	$results = array();
	foreach($ops as $i => $op) {
		$results[$i] = $run($op, false);
		gb_api_log($ctx['token']['id'], $op['op'] === 'pleasefix' ? 'fix' : $op['op'], 'batch', $results[$i]['status'], false,
			$results[$i]['ok'] ? null : $results[$i]['message'], $results[$i]['chant_id'] ?? ($op['id'] ?? null), $ctx['batch_id']);
	}
	$failed = count(array_filter($results, function($r) { return !$r['ok']; }));
	return array('ok' => true, 'status' => 200, 'dry_run' => false, 'applied' => true, 'failed' => $failed, 'batch' => gb_api_batch_record($ctx['batch_id']), 'results' => $results);
}

function gb_api_batch_record($batch_id) {
	$b = db_row('SELECT * FROM '.db('api_batches').' WHERE id = ?', [(int)$batch_id]);
	if(!$b) return null;
	$changesets = array();
	foreach(db_all('SELECT chant_id, time, user_id, comment FROM '.db('changesets').' WHERE batch_id = ? ORDER BY time, chant_id', [(int)$batch_id]) as $c) {
		$changesets[] = array('chant_id' => (int)$c['chant_id'], 'time' => gb_iso_time($c['time']), 'comment' => $c['comment'],
			'history' => gb_base_url().'chant/'.(int)$c['chant_id'].'/history/'.(int)$c['time'].'/'.(int)$c['user_id']);
	}
	return array('id' => (int)$b['id'], 'created' => gb_iso_time($b['created']), 'comment' => gb_str_or_null($b['comment']),
		'operations' => (int)$b['operations'], 'reverted' => gb_iso_time($b['reverted']), 'url' => gb_base_url().'batch/'.(int)$b['id'],
		'api' => gb_base_url().'api/batches/'.(int)$b['id'], 'changesets' => $changesets);
}

// Puts back the values the chants of a batch had before it, by new changesets (the history keeps all).
// A chant changed since by another changeset is left as it is; a chant the batch added is kept (nothing is deleted).
// Returns array('reverted' => [...], 'skipped' => [...]).
function gb_api_batch_revert($batch_id, $user_id, $token_id, $dry, $agent = null) {
	$reverted = array();
	$skipped = array();
	foreach(db_all('SELECT * FROM '.db('changesets').' WHERE batch_id = ? ORDER BY time DESC', [(int)$batch_id]) as $cs) {
		$cid = (int)$cs['chant_id'];
		$later = db_value('SELECT COUNT(*) FROM '.db('changesets').' WHERE chant_id = ? AND time > ? AND IFNULL(batch_id, 0) <> ?', [$cid, (int)$cs['time'], (int)$batch_id]);
		if($later) { $skipped[] = array('chant_id' => $cid, 'reason' => 'changed since: revert it by hand'); continue; }
		$key = (int)$cs['time'].'|'.$cid.'|'.(int)$cs['user_id'];
		$input = array();
		foreach(db_all('SELECT field, changed FROM '.db('changes').' WHERE changeset = ?', [$key]) as $ch) {
			if($ch['field'] === 'tags') {
				$input['tags'] = array_values((array)json_decode($ch['changed'], true));
			} elseif($ch['field'] === 'sources') {
				$input['sources'] = (array)json_decode($ch['changed'], true);
			} elseif(in_array($ch['field'], GB_CHANT_FIELDS, true)) {
				$input[$ch['field']] = $ch['changed'];
			}
		}
		// A changeset without former values added the chant
		if(!$input) { $skipped[] = array('chant_id' => $cid, 'reason' => 'added by the batch: kept (nothing is deleted); an editor can mark it as a duplicate'); continue; }
		$r = gb_chant_save($cid, $input, (int)$user_id, array('comment' => 'Revert of API batch '.(int)$batch_id, 'dry_run' => $dry, 'token_id' => $token_id, 'agent' => $agent));
		$reverted[] = array('chant_id' => $cid, 'changed' => $r['changed'], 'changes' => array_keys($r['changes']));
	}
	if(!$dry) db_exec('UPDATE '.db('api_batches').' SET reverted = ?, reverted_by = ? WHERE id = ?', [time(), (int)$user_id, (int)$batch_id]);
	return array('dry_run' => $dry, 'reverted' => $reverted, 'skipped' => $skipped);
}
