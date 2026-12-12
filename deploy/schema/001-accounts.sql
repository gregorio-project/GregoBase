-- Accounts of GregoBase (phase 1 of the modernisation: WordPress is no longer used).
-- Applied by deploy/migrate.php, which then copies the contributors' accounts from WordPress.

CREATE TABLE IF NOT EXISTS `gregobase_users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,          -- same as wp_users.ID for the imported accounts
  `login` varchar(60) NOT NULL,
  `email` varchar(100) NOT NULL,
  `display_name` varchar(250) NOT NULL DEFAULT '',
  `password_hash` varchar(255) NOT NULL DEFAULT '', -- password_hash(), or WordPress format until the next login
  `role` enum('contributor','editor','admin') NOT NULL DEFAULT 'contributor',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created` int(11) NOT NULL,
  `last_login` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `login` (`login`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-time links sent by e-mail (registration, password reset, change of e-mail address)
CREATE TABLE IF NOT EXISTS `gregobase_tokens` (
  `token_hash` char(64) NOT NULL,
  `purpose` varchar(20) NOT NULL,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `data` text DEFAULT NULL,
  `expires` int(11) NOT NULL,
  PRIMARY KEY (`token_hash`),
  KEY `expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rate limiting of logins, registrations and e-mails
CREATE TABLE IF NOT EXISTS `gregobase_throttle` (
  `action` varchar(20) NOT NULL,
  `key` varchar(255) NOT NULL,
  `time` int(11) NOT NULL,
  KEY `action_key_time` (`action`,`key`(100),`time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
