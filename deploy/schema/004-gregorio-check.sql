-- Last verdict of gregorio on each score (deploy/check-gabc.php, and every rendering):
-- the scores with errors are listed by gregorio-errors.php.
ALTER TABLE `gregobase_renderings`
  ADD COLUMN IF NOT EXISTS `checked` int(11) DEFAULT NULL,             -- time of the last check or rendering
  ADD COLUMN IF NOT EXISTS `checked_version` varchar(32) DEFAULT NULL, -- version of gregorio that checked it
  ADD COLUMN IF NOT EXISTS `check_errors` tinyint(1) DEFAULT NULL,     -- 1: gregorio reported errors
  ADD COLUMN IF NOT EXISTS `check_log` text DEFAULT NULL,              -- messages of gregorio
  ADD KEY IF NOT EXISTS `check_errors` (`check_errors`);
