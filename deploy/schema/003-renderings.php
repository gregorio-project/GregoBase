<?php
/*
 * Renderings of the scores (run once by deploy/migrate.php, with $db): one row per chant, used as the
 * queue of the scores to render (include/render_queue.php, deploy/render-worker.php) and keeping the
 * result of the last rendering: version of gregorio of the images shown, errors and messages.
 *
 * gregobase_chants.gregorio_version moves here: it isn't data typed by the contributors.
 */

$db->exec("CREATE TABLE IF NOT EXISTS `gregobase_renderings` (
  `chant_id` int(11) NOT NULL,
  `status` varchar(16) NOT NULL,              -- queued, running, done, warning (gregorio errors), error (not rendered)
  `requested` int(11) NOT NULL DEFAULT 0,     -- time of the last request
  `requested_by` int(11) DEFAULT NULL,        -- account, NULL for an automatic request
  `again` tinyint(1) NOT NULL DEFAULT 0,      -- requested again during the rendering
  `started` int(11) DEFAULT NULL,
  `finished` int(11) DEFAULT NULL,            -- end of the last rendering (NULL: before this table)
  `gregorio_version` varchar(32) DEFAULT NULL, -- version of gregorio that made the images shown
  `log` text DEFAULT NULL,                    -- errors and messages of gregorio and LuaLaTeX
  PRIMARY KEY (`chant_id`),
  KEY `status_requested` (`status`, `requested`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$has_column = $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE()
	AND table_name = 'gregobase_chants' AND column_name = 'gregorio_version'")->fetchColumn();
if($has_column) {
	$n = $db->exec("INSERT IGNORE INTO gregobase_renderings (chant_id, status, gregorio_version)
		SELECT id, 'done', gregorio_version FROM gregobase_chants WHERE gregorio_version IS NOT NULL");
	say("  gregorio version of $n chants moved to gregobase_renderings");
	$db->exec('ALTER TABLE gregobase_chants DROP COLUMN gregorio_version');
}
