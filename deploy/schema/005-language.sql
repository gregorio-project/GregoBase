-- Language of the text of each chant (ISO 639 code, include/language.php): Latin unless said otherwise.
-- deploy/guess-language.php fills it for the chants already there (tags, version, sources, lyrics).
ALTER TABLE `gregobase_chants`
  ADD COLUMN IF NOT EXISTS `language` varchar(8) NOT NULL DEFAULT 'la' AFTER `version`,
  ADD KEY IF NOT EXISTS `language` (`language`);
