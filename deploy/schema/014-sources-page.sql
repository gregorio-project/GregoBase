-- The scores on a page of a source (data quality rule on the sequence, include/quality.php; images of the sources)
ALTER TABLE `gregobase_chant_sources`
  ADD INDEX IF NOT EXISTS `source_page` (`source`, `page`);
