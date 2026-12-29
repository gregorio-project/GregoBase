-- Technical updates: changes made on many scores at once, by a script (deploy/first-word-style.php). They are in the history
-- of each score, but the lists of updates (/updates, /scores, /feed) leave them out unless asked for (technical=1)
ALTER TABLE `gregobase_changesets`
  ADD COLUMN IF NOT EXISTS `technical` tinyint(1) NOT NULL DEFAULT 0;
