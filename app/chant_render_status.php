<?php
/*
 * State of the rendering of a chant, as JSON, for the chant page (gregobase.js): it asks again while
 * the score waits or is rendered, and reloads the page only once it is done.
 *   {"status": "queued", "position": 12, "wait": 140, "text": "Waiting to be rendered..."}
 * status: queued, running, done, warning, error, or null (never rendered); wait: estimated seconds.
 */
include('include/db.php');
require_once('include/render_queue.php');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$job = gb_render_job(intval($_GET['id'] ?? 0));
echo json_encode(gb_render_state($job), JSON_UNESCAPED_UNICODE);
