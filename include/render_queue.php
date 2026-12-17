<?php
/*
 * Queue of the scores to render.
 *
 * Saving a score asks for its rendering (gb_render_request); deploy/render-worker.php, a systemd
 * service (gregobase-render@<site>), renders the requests one by one in the background, without
 * keeping a database connection open while TeX runs. The chant page shows the state of the request
 * (queued, rendering, error with the log).
 *
 * The worker touches scores/render-worker every few seconds: when this file is older than
 * GB_RENDER_WORKER_TIMEOUT, no worker runs (development, installation without the service) and
 * chant_img.php renders the score itself, as before.
 */

require_once(__DIR__.'/gregorio.php');
require_once(__DIR__.'/router.php');

const GB_RENDER_WORKER_TIMEOUT = 90;

function gb_render_heartbeat_file() {
	return dirname(__DIR__).'/scores/render-worker';
}

function gb_render_worker_alive() {
	$f = gb_render_heartbeat_file();
	clearstatcache(true, $f);
	return is_file($f) && filemtime($f) > time() - GB_RENDER_WORKER_TIMEOUT;
}

// Asks for the rendering of a chant. A request made while it is being rendered is kept
// for a new rendering afterwards (the score may have changed meanwhile).
function gb_render_request($id, $user_id = null) {
	db_exec('INSERT INTO '.db('renderings').' (chant_id, status, requested, requested_by) VALUES (?, \'queued\', ?, ?)
		ON DUPLICATE KEY UPDATE again = (status = \'running\'), status = IF(status = \'running\', status, \'queued\'),
			requested = VALUES(requested), requested_by = VALUES(requested_by)',
		[intval($id), time(), $user_id ? intval($user_id) : null]);
}

// The request of a chant (row of gregobase_renderings), or null
function gb_render_job($id) {
	return db_row('SELECT * FROM '.db('renderings').' WHERE chant_id = ?', [intval($id)]);
}

// Number of requests waiting before this one
function gb_render_position($job) {
	return (int)db_value('SELECT COUNT(*) FROM '.db('renderings').' WHERE status = \'queued\' AND requested < ?', [intval($job['requested'])]);
}

// Takes the oldest request; returns array(chant id, time it was taken), or null
function gb_render_claim() {
	for($i = 0; $i < 5; $i++) {
		$id = db_value('SELECT chant_id FROM '.db('renderings').' WHERE status = \'queued\' ORDER BY requested, chant_id LIMIT 1');
		if($id === null) return null;
		$now = time();
		// Several workers: only one takes it
		if(db_exec('UPDATE '.db('renderings').' SET status = \'running\', again = 0, started = ? WHERE chant_id = ? AND status = \'queued\'', [$now, intval($id)]) == 1) {
			return array(intval($id), $now);
		}
	}
	return null;
}

// Lines of a log as text for the database: valid UTF-8 (gregorio quotes single bytes of the characters it
// doesn't recognize), at most 20,000 bytes
function gb_render_log_text($lines) {
	$log = mb_scrub(implode("\n", $lines), 'UTF-8');
	if(strlen($log) > 20000) $log = mb_strcut($log, 0, 20000, 'UTF-8')."\n[...]";
	return $log;
}

// Result of a rendering (gb_render_chant). A request made during the rendering puts it back in the queue.
function gb_render_store($id, $result) {
	$log = gb_render_log_text($result['log']);
	db_exec('UPDATE '.db('renderings').' SET status = IF(again, \'queued\', ?), again = 0, finished = ?, log = ? WHERE chant_id = ?',
		[$result['ok'] ? (empty($result['gregorio_errors']) ? 'done' : 'warning') : 'error', time(), $log, intval($id)]);
	// A rendering is also a check by gregorio (see gb_check_store)
	if($result['gregorio_version']) {
		gb_check_store($id, array('gregorio_version' => $result['gregorio_version'], 'errors' => !empty($result['gregorio_errors']),
			'log' => $result['gregorio_log'] ?? array()));
	}
	// The version of the images shown: only when new images were made
	if($result['ok'] && $result['gregorio_version']) {
		gregorio_set_current_version($result['gregorio_version']);
		db_exec('UPDATE '.db('renderings').' SET gregorio_version = ? WHERE chant_id = ?', [(string)$result['gregorio_version'], intval($id)]);
	}
}

// Verdict of gregorio on a chant (gb_check_chant, or a rendering)
function gb_check_store($id, $check) {
	$log = gb_render_log_text($check['log']);
	db_exec('INSERT INTO '.db('renderings').' (chant_id, status, checked, checked_version, check_errors, check_log) VALUES (?, \'done\', ?, ?, ?, ?)
		ON DUPLICATE KEY UPDATE checked = VALUES(checked), checked_version = VALUES(checked_version),
			check_errors = VALUES(check_errors), check_log = VALUES(check_log)',
		[intval($id), time(), $check['gregorio_version'], $check['errors'] ? 1 : 0, $log]);
}

// Requests left "running" by a worker that was stopped: back to the queue
function gb_render_recover() {
	return db_exec('UPDATE '.db('renderings').' SET status = \'queued\' WHERE status = \'running\'');
}

// Result of a rendering made outside the queue (chant_img.php without worker)
function gb_render_record($id, $user_id, $result) {
	gb_render_request($id, $user_id);
	db_exec('UPDATE '.db('renderings').' SET status = \'running\', again = 0, started = ? WHERE chant_id = ?', [time(), intval($id)]);
	gb_render_store($id, $result);
}

// Average time of a rendering, in seconds, from the last ones (10 s before any rendering)
function gb_render_average_seconds() {
	$avg = db_value('SELECT AVG(finished - started) FROM (SELECT finished, started FROM '.db('renderings').'
		WHERE started IS NOT NULL AND finished >= started ORDER BY finished DESC LIMIT 50) t');
	return $avg === null ? 10 : max(1, (float)$avg);
}

// State of a request for the chant page and chant/N/render-status: status, position in the queue,
// estimated wait in seconds, and the text shown
function gb_render_state($job) {
	if(!$job) return array('status' => null, 'position' => 0, 'wait' => 0, 'text' => '');
	$status = $job['status'];
	$position = 0;
	$wait = 0;
	if($status == 'queued' || $status == 'running') {
		$avg = gb_render_average_seconds();
		if($status == 'queued') {
			$position = gb_render_position($job);
			$wait = (int)ceil(($position + 1) * $avg);
		} else {
			$wait = (int)max(5, ceil($avg - (time() - (int)$job['started'])));
		}
	}
	return array('status' => $status, 'position' => $position, 'wait' => $wait, 'text' => gb_render_wait_text($status, $position, $wait));
}

// Text of a score waiting or being rendered, e.g. "Waiting to be rendered (12 scores before it, about 3 minutes)…"
function gb_render_wait_text($status, $position, $wait) {
	if($status == 'running') return 'Rendering in progress… This page will reload by itself.';
	if($status != 'queued') return '';
	$parts = array();
	if($position) $parts[] = $position.' score'.($position > 1 ? 's' : '').' before it';
	if($position) $parts[] = gb_duration_text($wait);
	return 'Waiting to be rendered'.($parts ? ' ('.implode(', ', $parts).')' : '').'… This page will reload by itself once it is done.';
}

// Rough duration: "less than a minute", "about 3 minutes", "about 2 hours"
function gb_duration_text($s) {
	if($s < 60) return 'less than a minute';
	if($s < 5400) { $m = (int)round($s / 60); return 'about '.$m.' minute'.($m > 1 ? 's' : ''); }
	if($s < 129600) { $h = (int)round($s / 3600); return 'about '.$h.' hours'; }
	$d = (int)round($s / 86400);
	return 'about '.$d.' days';
}

// A time for the page: in UTC, turned into the reader's local time by gregobase.js
function gb_time_html($t) {
	return '<time class="local-time" datetime="'.gmdate('Y-m-d\\TH:i:s\\Z', $t).'">'.gmdate('Y-m-d H:i', $t).' UTC</time>';
}

// State of the rendering for the chant page (HTML), and the parameter that makes the browser
// fetch the image again after a rendering
function gb_render_status_html($id, $logged_in) {
	$job = gb_render_job($id);
	if(!$job) return '';
	$out = '';
	if(in_array($job['status'], array('queued', 'running'), true)) {
		// gregobase.js asks for the state again (chant/N/render-status) and reloads the page once it is done
		$state = gb_render_state($job);
		$out .= '<p class="render-status" data-render-status="'.h(u('chant/'.intval($id).'/render-status')).'" data-wait="'.intval($state['wait']).'">'
			.h($state['text']).'</p>';
	} elseif($job['status'] == 'warning') {
		$out .= '<p class="render-status render-error">gregorio reported errors in this score: it may not be rendered as intended.</p>';
	} elseif($job['status'] == 'error') {
		$out .= '<p class="render-status render-error">The last rendering failed'
			.(is_file(dirname(__DIR__).'/scores/svg/'.intval($id).'.svg') ? ': the score shown is the previous one.' : '.')
			// Not put back in the queue by a visit (chant_img.php): a logged-in user can try again
			.($logged_in && !GB_READONLY ? ' <a href="'.h(u('chant/'.intval($id).'/image', array('force' => 1, 'back' => 1))).'">Try again</a>' : '')
			.'</p>';
	}
	// Checked by gregorio since the last rendering (deploy/check-gabc.php), with errors
	$checked_after = !empty($job['check_errors']) && (int)$job['checked'] > (int)$job['finished'];
	if($checked_after && $job['status'] == 'done') {
		$out .= '<p class="render-status render-error">gregorio '.h($job['checked_version']).' reports errors in this score:'
			.' if it is rendered again, it may not look as intended (<a href="'.u('data-quality/gregorio').'">all the scores with errors</a>).</p>';
	}
	if($logged_in && !in_array($job['status'], array('queued', 'running'), true)) {
		if($checked_after && trim((string)$job['check_log']) !== '') {
			$out .= '<details class="render-log"><summary>Messages of gregorio '.h($job['checked_version']).' ('.gb_time_html((int)$job['checked']).')</summary><pre>'
				.h($job['check_log']).'</pre></details>';
		} elseif(trim((string)$job['log']) !== '') {
			$out .= '<details class="render-log"><summary>Messages of the last rendering ('.gb_time_html((int)$job['finished']).')</summary><pre>'
				.h($job['log']).'</pre></details>';
		}
	}
	return $out;
}
