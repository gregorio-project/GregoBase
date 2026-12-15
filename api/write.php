<?php
/*
 * Write side of the API (included by api/index.php), with a personal token: "Authorization: Bearer gb_...".
 * The checks and the writes are in include/api_write.php; this file reads the requests and answers in JSON.
 *
 *   GET   /api/me                          the token: account, agent, permissions, remaining quota
 *   PATCH /api/chants/{id}                 change a chant: {"revision", "comment", "fields": {...}}
 *   POST  /api/chants                      add a chant: {"comment", "fields": {...}} or {"gabc_file": "..."}, "allow_duplicate"
 *   POST  /api/chants/{id}/pleasefix       report a problem: {"text"}
 *   POST  /api/batch                       up to 100 operations: {"operations": [...], "apply", "atomic", "comment"}
 *   GET   /api/batches/{id}                a batch and its changesets
 *   POST  /api/batches/{id}/revert         put back what the chants had before the batch
 *   GET   /api/proposals/{id}              a proposal of an agent (GB_API_AGENT_MODE = proposals)
 *
 * Every write takes ?dry_run=1 (or "dry_run": true): nothing is written, the answer says what would be.
 */

require_once('include/readonly.php');
require_once('include/api_write.php');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = implode('/', $parts);

function api_write_answer($r) {
	$status = $r['status'];
	unset($r['status']);
	if(!$r['ok']) {
		unset($r['ok']);
		api_write_json($r, $status);
	}
	unset($r['ok']);
	api_write_json($r, $status);
}

function api_write_json($data, $code) {
	http_response_code($code);
	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: no-store');
	echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
	exit;
}

function api_write_error($code, $error, $message, $details = array()) {
	api_write_json(array('error' => $error, 'message' => $message) + ($details ? array('details' => $details) : array()), $code);
}

// ---------------------------------------------------------------- authentication
$header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if($header === '' && function_exists('getallheaders')) {
	foreach(getallheaders() as $k => $v) {
		if(strtolower($k) === 'authorization') $header = $v;
	}
}
$auth = gb_api_authenticate($header);
if(is_string($auth)) {
	header('WWW-Authenticate: Bearer realm="GregoBase"');
	api_write_error(401, 'unauthorized', $auth);
}
list($token, $account) = $auth;
$ctx = array('token' => $token, 'user' => $account, 'batch_id' => null);
$is_agent = gb_api_is_agent($token);

if($method === 'GET' && $path === 'me') {
	api_write_json(array(
		'account' => array('id' => (int)$account['id'], 'login' => $account['login'], 'display_name' => $account['display_name'], 'role' => $account['role']),
		'token' => array('id' => (int)$token['id'], 'label' => $token['label'], 'kind' => $token['kind'], 'agent' => $token['agent'],
			'scopes' => $token['scopes'], 'expires' => gb_iso_time($token['expires'])),
		'writes' => GB_API_WRITE && !GB_READONLY,
		'agent_mode' => GB_API_AGENT_MODE,
		'quota' => gb_api_quota($token),
		'rules' => array('min_comment' => GB_API_MIN_COMMENT, 'batch_max' => GB_API_BATCH_MAX, 'agents_may_remove_music' => false),
	), 200);
}

if($method === 'GET' && $what === 'proposals' && $id !== null && count($parts) == 2) {
	$p = db_row('SELECT * FROM '.db('api_proposals').' WHERE id = ? AND user_id = ?', [(int)$id, (int)$account['id']]);
	if(!$p) api_write_error(404, 'not_found', 'No proposal '.(int)$id.' of this account');
	api_write_json(gb_api_proposal_record($p), 200);
}

if($method === 'GET' && $what === 'batches' && $id !== null && count($parts) == 2) {
	$b = gb_api_batch_record((int)$id);
	if(!$b) api_write_error(404, 'not_found', 'No batch '.(int)$id);
	api_write_json($b, 200);
}

// ---------------------------------------------------------------- writes
if(!in_array($method, array('POST', 'PATCH'), true)) api_write_error(405, 'method', 'Use GET to read, POST or PATCH to write');
if(!GB_API_WRITE || GB_READONLY) api_write_error(503, 'read_only', 'Writing through the API is closed for now');
if($is_agent && !gb_api_agents_allowed()) api_write_error(403, 'agents_not_allowed', 'On this site, only people write: AI agents can read but not write');

$raw = file_get_contents('php://input');
if(strlen($raw) > 4 * GB_API_GABC_MAX * GB_API_BATCH_MAX / 10) api_write_error(413, 'too_large', 'The request is too large');
$body = $raw === '' ? array() : json_decode($raw, true);
if(!is_array($body)) api_write_error(400, 'json', 'The body must be a JSON object');
$dry = ($_GET['dry_run'] ?? '') === '1' || !empty($body['dry_run']);

// Which operation
if($method === 'PATCH' && $what === 'chants' && $id !== null && count($parts) == 2) {
	$op = 'edit';
} elseif($method === 'POST' && $what === 'chants' && $id === null) {
	$op = 'create';
} elseif($method === 'POST' && $what === 'chants' && $id !== null && ($parts[2] ?? '') === 'pleasefix') {
	$op = 'fix';
} elseif($method === 'POST' && $what === 'batch' && $id === null) {
	$op = 'batch';
} elseif($method === 'POST' && $what === 'batches' && $id !== null && ($parts[2] ?? '') === 'revert') {
	$op = 'revert';
} else {
	api_write_error(404, 'unknown', 'Unknown write: see '.$api.'openapi.yaml');
}

$n = $op === 'batch' ? max(1, count((array)($body['operations'] ?? array()))) : 1;
$limit = gb_api_over_limit($token, $op === 'batch' ? 'edit' : $op, $dry || ($op === 'batch' && empty($body['apply'])), $n);
if($limit) {
	header('Retry-After: 60');
	api_write_error(429, 'rate_limit', $limit, array('quota' => gb_api_quota($token)));
}

switch($op) {
case 'edit':
	$r = gb_api_edit($ctx, (int)$id, $body, $dry);
	break;
case 'create':
	$r = gb_api_create($ctx, $body, $dry);
	break;
case 'fix':
	$r = gb_api_pleasefix($ctx, (int)$id, $body, $dry);
	break;
case 'batch':
	$r = gb_api_batch($ctx, $body);
	$dry = $r['dry_run'] ?? true;
	break;
case 'revert':
	$b = db_row('SELECT * FROM '.db('api_batches').' WHERE id = ?', [(int)$id]);
	if(!$b) api_write_error(404, 'not_found', 'No batch '.(int)$id);
	if((int)$b['user_id'] !== (int)$account['id'] && $account['role'] !== 'admin') api_write_error(403, 'forbidden', 'Only the author of the batch or an admin can revert it');
	if(!in_array('chants:edit', $token['scopes'], true)) api_write_error(403, 'scope', 'This token can\'t change scores (chants:edit)');
	if($b['reverted'] && !$dry) api_write_error(409, 'reverted', 'This batch has already been reverted');
	$r = array('ok' => true, 'status' => 200) + gb_api_batch_revert((int)$id, (int)$account['id'], (int)$token['id'], $dry, $is_agent ? $token['agent'] : null);
	break;
default:
	api_write_error(404, 'unknown', 'Unknown write');
}
// Operations of an applied batch are logged one by one by gb_api_batch()
if(!($op === 'batch' && !$dry)) {
	gb_api_log($token['id'], $op, $method.' /api/'.$path, $r['status'], $dry, $r['ok'] ? null : $r['message'],
		$r['chant_id'] ?? ($id !== null ? (int)$id : null));
}
api_write_answer($r);
