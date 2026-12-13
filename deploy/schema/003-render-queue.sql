-- Queue of the scores to render (include/render_queue.php, deploy/render-worker.php).
-- One row per chant: its last rendering request and its result.
CREATE TABLE IF NOT EXISTS `gregobase_render_queue` (
  `chant_id` int(11) NOT NULL,
  `status` varchar(16) NOT NULL,              -- queued, running, done, warning (gregorio errors), error (not rendered)
  `requested` int(11) NOT NULL,               -- time of the last request
  `requested_by` int(11) DEFAULT NULL,        -- account, NULL for an automatic request
  `again` tinyint(1) NOT NULL DEFAULT 0,      -- requested again during the rendering
  `started` int(11) DEFAULT NULL,
  `finished` int(11) DEFAULT NULL,
  `gregorio_version` varchar(32) DEFAULT NULL,
  `log` text DEFAULT NULL,                    -- errors and messages of gregorio and LuaLaTeX
  PRIMARY KEY (`chant_id`),
  KEY `status_requested` (`status`, `requested`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
