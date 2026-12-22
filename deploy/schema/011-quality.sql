-- Data quality (include/quality.php, /data-quality). The rules are defined in the code, by name:
-- adding or changing a rule needs no migration.
-- Scores that fail a check: one row per check and score, none when the score passes
CREATE TABLE IF NOT EXISTS `gregobase_quality` (
  `check_name` varchar(64) NOT NULL,      -- name of the check (gb_quality_checks())
  `chant_id` int(11) NOT NULL,
  `detail` text DEFAULT NULL,        -- what was found, e.g. "c3: ix (D♭) ×2"
  `checked` int(11) NOT NULL,        -- time of the check
  `waived` tinyint(1) NOT NULL DEFAULT 0, -- marked as acceptable by an editor: not listed until the score is changed
  PRIMARY KEY (`check_name`, `chant_id`),
  KEY `chant_id` (`chant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Last refresh of each check on the whole base, and the version of its rule then
CREATE TABLE IF NOT EXISTS `gregobase_quality_checks` (
  `check_name` varchar(64) NOT NULL PRIMARY KEY,
  `version` int(11) NOT NULL,
  `refreshed` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Refreshes asked by the editors, run by the background worker (deploy/quality-worker.php) a slice at a time
CREATE TABLE IF NOT EXISTS `gregobase_quality_runs` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `check_name` varchar(64) DEFAULT NULL,  -- NULL: all the checks
  `status` enum('queued','running','done') NOT NULL DEFAULT 'queued',
  `requested` int(11) NOT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `started` int(11) DEFAULT NULL,
  `finished` int(11) DEFAULT NULL,
  `last_chant` int(11) NOT NULL DEFAULT 0, -- the scores are checked by increasing id: the last one done
  `done` int(11) NOT NULL DEFAULT 0,
  `total` int(11) NOT NULL DEFAULT 0,
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
