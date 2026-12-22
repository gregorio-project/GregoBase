-- Write API: besides the editors and admins, only the accounts given access ("power users") may have tokens
ALTER TABLE `gregobase_users`
  ADD COLUMN IF NOT EXISTS `api_access` tinyint(1) NOT NULL DEFAULT 0;
