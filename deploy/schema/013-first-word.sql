-- Style of the first word of each chant (include/first_word.php): '' as typed, 'letter' (the one after the initial in
-- capitals), 'caps' (the word in capitals), 'sc' (in small capitals). The score itself has the word in lower case.
ALTER TABLE `gregobase_chants`
  ADD COLUMN IF NOT EXISTS `first_word` varchar(8) NOT NULL DEFAULT '' AFTER `initial`;
