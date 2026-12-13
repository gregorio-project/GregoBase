<?php
/*
 * All the tables of GregoBase in utf8mb4 (run once by deploy/migrate.php, with $db).
 *
 * The first tables were in utf8 (utf8mb3), which can't store the characters outside the Basic
 * Multilingual Plane (some rare signs, emoji): they were refused or cut. The collation becomes
 * utf8mb4_unicode_ci, the same comparison rules as utf8_unicode_ci (accents and case ignored).
 * The site connects in utf8mb4 (include/database.php).
 *
 * A few seconds for the ~20,000 chants; the tables are locked meanwhile: on a busy site,
 * switch to read-only (READONLY file) during the update.
 */

$stmt = $db->prepare("SELECT table_name FROM information_schema.tables
	WHERE table_schema = DATABASE() AND table_name LIKE 'gregobase\\_%' AND table_type = 'BASE TABLE'
	AND table_collation <> 'utf8mb4_unicode_ci'");
$stmt->execute();
foreach($stmt->fetchAll(PDO::FETCH_COLUMN) as $t) {
	say("  $t: utf8mb4");
	$db->exec('ALTER TABLE `'.str_replace('`', '', $t).'` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}
