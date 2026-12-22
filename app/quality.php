<?php
/*
 * Data quality (include/quality.php): the rules the scores should follow, with the number of scores failing each,
 * and the scores failing one of them.
 *
 *   /data-quality           the checks
 *   /data-quality/<check>   the scores that fail it, 100 a page (&page=N)
 *
 * Editors (right "quality", see /roles) can ask for a refresh of all the checks, or of one, on the whole base:
 * the background worker runs it. They can also mark the failure of a rule by a score as acceptable (POST action=waive,
 * chant=<id>, back=chant to go back to the page of the score; unwaive cancels it): the score is no longer listed nor
 * counted until it is changed.
 */
include('include/db.php');
include('include/txt.php');
require_once('include/readonly.php');
require_once('include/template.php');
require_once('include/quality.php');

$checks = gb_quality_checks();
$name = (string)($_GET['check'] ?? '');
if($name !== '' && !isset($checks[$name])) {
	http_response_code(404);
	die('No such check');
}
$here = $name !== '' ? 'data-quality/'.$name : 'data-quality';
$can_refresh = $logged_in && !GB_READONLY && gb_can($current_user, 'quality') && ($name === '' || gb_quality_refreshable($checks[$name]));

$can_waive = $logged_in && !GB_READONLY && gb_can($current_user, 'quality') && isset($checks[$name]['chant']);

$errors = array();
$action = (string)($_POST['action'] ?? 'refresh');
$waiving = $action == 'waive' || $action == 'unwaive';
if($_SERVER['REQUEST_METHOD'] === 'POST' && ($action == 'refresh' ? $can_refresh : $waiving && $can_waive)) {
	$chant = intval($_POST['chant'] ?? 0);
	if(!csrf_check($_POST, 'quality')) {
		$errors[] = 'The form has expired. Please try again.';
	} elseif($waiving) {
		if(!gb_quality_waive($name, $chant, $action == 'waive')) $errors[] = 'Score '.$chant.' follows this rule now.';
		else gb_redirect(($_POST['back'] ?? '') === 'chant' ? u('chant/'.$chant) : u($here).($action == 'waive' ? '' : '#chant-'.$chant));
	} elseif(gb_quality_request($name !== '' ? $name : null, $current_user->ID) === null) {
		$errors[] = 'A refresh is already waiting or under way: try again when it is over.';
	} else {
		gb_redirect(u($here));
	}
}

// The refresh waiting or under way
$run = gb_quality_current_run();
if($run) {
	$run['label'] = $run['check_name'] === null ? 'all the checks' : 'the check "'.($checks[$run['check_name']]['title'] ?? $run['check_name']).'"';
	$run['by'] = $run['requested_by'] ? user_display_name($run['requested_by']) : '';
	$run['worker'] = gb_quality_worker_alive();
}

// State of a check: when it was last refreshed on the whole base, and whether its rule changed since
$states = gb_quality_states();
$state = function($n) use ($checks, $states) {
	$check = $checks[$n];
	if(isset($check['failing'])) return array('live' => true, 'refreshed' => $states[$n]['refreshed'] ?? null, 'outdated' => false);
	$s = $states[$n] ?? null;
	return array('live' => false, 'refreshed' => $s ? (int)$s['refreshed'] : null, 'outdated' => $s && (int)$s['version'] !== (int)$check['version']);
};

$title = $name !== '' ? 'Data quality - '.$checks[$name]['title'] : 'Data quality';
include('include/header.php');
if($name === '') {
	$counts = gb_quality_counts();
	$rows = array();
	foreach($checks as $n => $check) {
		$rows[] = array('name' => $n, 'title' => $check['title'], 'description' => $check['description'], 'count' => $counts[$n][0], 'waived' => $counts[$n][1],
			'page' => $check['page'] ?? null) + $state($n);
	}
	template('quality', array('checks' => $rows, 'check' => null, 'run' => $run, 'can_refresh' => $can_refresh, 'errors' => $errors,
		'total' => (int)db_value('SELECT COUNT(*) FROM '.db('chants').' WHERE COALESCE(duplicateof, 0) = 0')));
} else {
	// The scores failing the check, and those marked as acceptable: id, incipit, usage, detail
	$list = function($failing) use ($txt) {
		if(!$failing) return array();
		$scores = array();
		$ids = array_map('intval', array_keys($failing));
		foreach(db_all('SELECT id, incipit, `office-part` FROM '.db('chants').' WHERE id IN ('.db_placeholders($ids).') ORDER BY incipit, id', $ids) as $r) {
			$scores[] = array('id' => $r['id'], 'incipit' => $r['incipit'], 'usage' => $txt['usage'][$r['office-part']] ?? '', 'detail' => $failing[$r['id']]);
		}
		return $scores;
	};
	$check = $checks[$name];
	// A check with its own list (details) doesn't need these; the others, 100 scores a page
	$failing = gb_quality_failing($name);
	$scores = isset($check['details']) ? array() : $list($failing);
	$per_page = 100;
	$pages = max(1, (int)ceil(count($scores) / $per_page));
	$page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
	template('quality', array('check' => array('name' => $name, 'title' => $check['title'], 'description' => $check['description'],
		'page' => $check['page'] ?? null) + $state($name), 'count' => isset($check['details']) ? count($failing) : count($scores), 'scores' => array_slice($scores, ($page - 1) * $per_page, $per_page),
		'page' => $page, 'pages' => $pages, 'waived' => isset($check['details']) ? array() : $list(gb_quality_failing($name, true)),
		'details_html' => isset($check['details']) ? call_user_func($check['details']) : null, 'run' => $run, 'can_refresh' => $can_refresh,
		'can_waive' => $can_waive, 'errors' => $errors));
}
include('include/footer.php');
