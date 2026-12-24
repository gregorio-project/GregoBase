-- Advanced search (include/search.php, /search): the lyrics and the melody of each chant, taken from its GABC.
-- Written when a chant is saved; the data quality worker (deploy/quality-worker.php) writes the missing rows.
-- To have them made again after a change of the GABC outside of the site: DELETE their rows (or TRUNCATE the table).
CREATE TABLE IF NOT EXISTS `gregobase_chant_search` (
  `chant_id` int(11) NOT NULL PRIMARY KEY,
  `version` int(11) NOT NULL,             -- GB_SEARCH_VERSION when the row was written
  `lyrics` mediumtext NOT NULL,           -- words in lower case, without punctuation
  `melody` mediumtext CHARACTER SET ascii COLLATE ascii_bin NOT NULL -- intervals in semitones: 0, A (+1), a (-1)...
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
