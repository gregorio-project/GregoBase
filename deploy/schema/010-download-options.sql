-- GABC download options saved by a logged-in user on /account (names of include/gabc.php, "j,lig,noheights"):
-- they are the preselected choices of the "GABC with options" form of the chant pages. No cookie is used.
ALTER TABLE `gregobase_users`
  ADD COLUMN IF NOT EXISTS `gabc_options` varchar(255) NOT NULL DEFAULT '';
