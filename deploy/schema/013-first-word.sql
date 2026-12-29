-- Style of the first word of each chant (include/first_word.php): '' as typed, 'solesmes' (the letter after the
-- initial in capitals, or the whole word if it is short), 'letter' (always the letter after the initial, even in the next
-- syllable or word), 'caps' (the word in capitals), 'sc' (in small capitals). The score itself has the word in lower case.
ALTER TABLE `gregobase_chants`
  ADD COLUMN IF NOT EXISTS `first_word` varchar(8) NOT NULL DEFAULT '' AFTER `initial`;
