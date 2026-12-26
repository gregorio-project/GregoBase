-- AI that prepared the content of a batch written by a person (/upload, deploy/import-gabc.php --agent):
-- a declaration of the person, kept like the agent of a token. Changesets keep it in their column agent.
ALTER TABLE `gregobase_api_batches`
  ADD COLUMN IF NOT EXISTS `agent` varchar(100) DEFAULT NULL;
