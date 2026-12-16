-- Imports of a PDF into the page images of a source (include/source_pdf.php): the PDF is uploaded in
-- chunks, then split into images by the PDF worker (deploy/pdf-worker.php), apart from the rendering of
-- the scores and with a lower priority. One row per import.
CREATE TABLE IF NOT EXISTS `gregobase_source_imports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `source_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `status` varchar(16) NOT NULL,              -- uploading, queued, running, done, error, cancelled
  `mode` varchar(16) NOT NULL,                -- replace: all the images; insert: before the image `position`
  `position` int(11) NOT NULL DEFAULT 0,      -- insert: index (from 0) of the first new image
  `rules` text NOT NULL,                      -- JSON: [{"from": PDF page, "label": first label}, ...]
  `color` tinyint(1) NOT NULL DEFAULT 0,      -- images in color, else in grayscale
  `file` varchar(64) NOT NULL,                -- name of the PDF in the upload directory
  `size` bigint(20) NOT NULL,                 -- size announced by the browser
  `received` bigint(20) NOT NULL DEFAULT 0,   -- bytes received so far
  `pdf_pages` int(11) DEFAULT NULL,
  `pages_done` int(11) NOT NULL DEFAULT 0,
  `error` text DEFAULT NULL,
  `created` int(11) NOT NULL,
  `started` int(11) DEFAULT NULL,
  `finished` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `status` (`status`),
  KEY `source_id` (`source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
