-- Write API (batch uploads, scripts and AI agents): personal tokens, batches, log of the requests,
-- and who wrote each changeset through the API.

-- Tokens: each belongs to an account, which answers for it. Only the SHA-256 of the token is kept.
CREATE TABLE IF NOT EXISTS `gregobase_api_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `label` varchar(100) NOT NULL DEFAULT '',
  `kind` enum('script','agent') NOT NULL DEFAULT 'script', -- agent: an AI, named in the history
  `agent` varchar(100) DEFAULT NULL,                        -- name of the agent, set when the token is made
  `scopes` varchar(255) NOT NULL DEFAULT '',                -- comma-separated: chants:edit, chants:create...
  `created` int(11) NOT NULL,
  `expires` int(11) NOT NULL,
  `last_used` int(11) DEFAULT NULL,
  `revoked` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Batches of operations sent to /api/batch, so that they can be reviewed and reverted together
CREATE TABLE IF NOT EXISTS `gregobase_api_batches` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_id` int(11) NOT NULL,
  `created` int(11) NOT NULL,
  `comment` text DEFAULT NULL,
  `operations` int(11) NOT NULL DEFAULT 0,
  `reverted` int(11) DEFAULT NULL,   -- time of the revert
  `reverted_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every write request, dry runs and refusals included (kept 90 days)
CREATE TABLE IF NOT EXISTS `gregobase_api_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `token_id` int(11) NOT NULL,
  `time` int(11) NOT NULL,
  `operation` varchar(16) NOT NULL,                 -- edit, create, fix, batch, revert
  `path` varchar(255) NOT NULL,
  `chant_id` int(11) DEFAULT NULL,
  `batch_id` int(11) DEFAULT NULL,
  `dry_run` tinyint(1) NOT NULL DEFAULT 0,
  `status` smallint(6) NOT NULL,
  `message` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `token_time` (`token_id`,`time`),
  KEY `time` (`time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Writes of AI agents waiting for a person to accept them (GB_API_AGENT_MODE = 'proposals')
CREATE TABLE IF NOT EXISTS `gregobase_api_proposals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `token_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,          -- account of the token
  `agent` varchar(100) DEFAULT NULL,
  `chant_id` int(11) NOT NULL DEFAULT 0, -- 0: a new chant (its id once accepted)
  `revision` varchar(16) DEFAULT NULL, -- revision of the chant the proposal starts from
  `input` mediumtext NOT NULL,         -- fields to write (JSON, as gb_chant_save takes them)
  `comment` text NOT NULL,
  `report` mediumtext DEFAULT NULL,    -- changes and checks at the time of the proposal (JSON)
  `batch_id` int(11) DEFAULT NULL,
  `created` int(11) NOT NULL,
  `status` enum('pending','accepted','rejected','stale') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed` int(11) DEFAULT NULL,
  `changeset` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `status` (`status`, `created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Changesets written through the API: token, agent (empty for a person) and batch
ALTER TABLE `gregobase_changesets`
  ADD COLUMN IF NOT EXISTS `token_id` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `agent` varchar(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `batch_id` int(11) DEFAULT NULL,
  ADD KEY IF NOT EXISTS `batch_id` (`batch_id`);
