-- Changes of the accounts made by an admin on /admin/accounts (role, suspension), with the reason
CREATE TABLE IF NOT EXISTS `gregobase_account_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `time` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `field` varchar(20) NOT NULL,      -- role, active, api_access
  `old_value` varchar(20) NOT NULL,
  `new_value` varchar(20) NOT NULL,
  `reason` varchar(500) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
