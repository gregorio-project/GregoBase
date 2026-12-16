<?php
/*
 * Nightly export of the open data of GregoBase (phase 2 of the modernisation), run by
 * gregobase-export@<site>.timer as the site's user (deploy/install.sh), or by hand:
 *
 *   sudo -u gregobase php /srv/www/gregobase/public/deploy/export.php [--dir DIR] [--base-url URL] [--quiet]
 *
 * Writes into public/downloads/ (or --dir), served as static files and listed by downloads.php:
 *   gregobase.sql.gz                 SQL dump of the scores, sources and tags (MariaDB/MySQL), to install a copy
 *   gregobase.json.gz                the same data in JSON, with the same records as the API (api/)
 *   gabc/gregobase-gabc-by-source.zip and gabc/gregobase-gabc-by-usage.zip: all the GABC files
 *   gabc/source-<id>.zip, gabc/usage-<code>.zip: the GABC files of one source or one usage
 *   index.json                       list of the files, with their size and SHA-256, read by downloads.php
 *
 * No personal data: the accounts, the history of the changes (who changed what), the "Please fix"
 * requests (with IP addresses) and the proofreading marks aren't exported, only the structure of their
 * tables. As on the site, the GABC of the chants under copyright isn't exported; duplicates and
 * soft-deleted chants (duplicateof > 0 or -1, see README.md) are left out of the GABC archives.
 * The SQL dump and the JSON file keep every chant, so that a copy of the site redirects the same way.
 * The new files are written next to the old ones, then put in place together.
 */

if(PHP_SAPI !== 'cli') exit(1);
$opts = getopt('', array('dir:', 'base-url:', 'quiet'));
$quiet = isset($opts['quiet']);
function say($s) { global $quiet; if(!$quiet) echo $s, "\n"; }
function fail($s) { fwrite(STDERR, "export: $s\n"); exit(1); }

$root = dirname(__DIR__);
chdir($root);
require($root.'/include/db.php');
require($root.'/include/sources.php');
require_once($root.'/include/data.php');

// Address of the site, for the links in the files
$base_url = $opts['base-url'] ?? null;
if(!$base_url && defined('GB_BASE_URL')) $base_url = GB_BASE_URL;
// Settings of the site (deploy/install.sh): /etc/gregobase/sites/<site>.conf, <site> from /srv/www/<site>/public
$site = basename(dirname($root));
foreach(array('/etc/gregobase/sites/'.$site.'.conf', dirname($root).'/.gregobase-install') as $f) {
	if($base_url || !preg_match('/^[a-z][a-z0-9-]{1,30}$/', $site) || !is_readable($f)) continue;
	$state = @parse_ini_file($f, false, INI_SCANNER_RAW);
	if(!empty($state['DOMAIN'])) $base_url = 'https://'.$state['DOMAIN'].'/';
}
if(!$base_url) $base_url = 'https://gregobase.net/';
$base_url = rtrim($base_url, '/').'/';

$dir = rtrim($opts['dir'] ?? $root.'/downloads', '/');
$new = $dir.'.new';
$old = $dir.'.old';
rm_tree($new);
rm_tree($old);
if(!mkdir($new.'/gabc', 0755, true)) fail("cannot create $new");
$generated = time();
$files = array();

function rm_tree($d) {
	if(!file_exists($d) && !is_link($d)) return;
	if(is_dir($d) && !is_link($d)) {
		foreach(scandir($d) as $f) if($f != '.' && $f != '..') rm_tree($d.'/'.$f);
		rmdir($d);
	} else {
		unlink($d);
	}
}

function add_file($path, $description, $extra = array()) {
	global $new, $files;
	$f = $new.'/'.$path;
	$files[] = array_merge(array(
		'path' => $path,
		'size' => filesize($f),
		'sha256' => hash_file('sha256', $f),
		'description' => $description,
	), $extra);
}

// ---------------------------------------------------------------- data
$chants = array();
foreach(db_all('SELECT c.*, r.gregorio_version FROM '.db('chants').' c LEFT JOIN '.db('renderings').' r ON r.chant_id = c.id ORDER BY c.id') as $c) $chants[(int)$c['id']] = $c;
$chant_sources = array();
foreach(db_all('SELECT * FROM '.db('chant_sources').' ORDER BY chant_id, source, sequence') as $s) $chant_sources[(int)$s['chant_id']][] = $s;
$tags = array();
foreach(db_all('SELECT id, tag FROM '.db('tags').' ORDER BY tag') as $t) $tags[(int)$t['id']] = $t['tag'];
$chant_tags = array();
foreach(db_all('SELECT chant_id, tag_id FROM '.db('chant_tags').' ORDER BY chant_id, tag_id') as $t) {
	if(isset($tags[(int)$t['tag_id']])) $chant_tags[(int)$t['chant_id']][] = array((int)$t['tag_id'], $tags[(int)$t['tag_id']]);
}
$last_change = array();
foreach(db_all('SELECT chant_id, MAX(time) AS t FROM '.db('changesets').' GROUP BY chant_id') as $t) $last_change[(int)$t['chant_id']] = (int)$t['t'];
say(count($chants).' chants, '.count($sources).' sources, '.count($tags).' tags');

// ---------------------------------------------------------------- SQL dump
// Tables exported with their rows; for the others only their structure, so that a copy of the site works
$data_tables = array('chants', 'chant_sources', 'chant_tags', 'sources', 'tags');
$structure_tables = array('changes', 'changesets', 'pleasefix', 'proofreading');

function sql_value($v) {
	global $pdo;
	return $v === null ? 'NULL' : $pdo->quote((string)$v);
}

$unbuffered = class_exists('Pdo\\Mysql') ? Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
$gz = gzopen($new.'/gregobase.sql.gz', 'wb6') or fail('cannot write gregobase.sql.gz');
gzwrite($gz, "-- GregoBase: scores, sources and tags (".gmdate('Y-m-d H:i')." UTC), $base_url\n"
	."-- License of the transcriptions: CC0 1.0 (".GB_DATA_LICENSE_URL.")\n"
	."-- Written by deploy/export.php. Without accounts, history of the changes and \"Please fix\" requests\n"
	."-- (structure only), and without the GABC of the chants under copyright.\n"
	."-- Import into an empty database: gunzip < gregobase.sql.gz | mariadb <database>\n\n"
	."SET NAMES utf8mb4;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS = 0;\nSET time_zone = '+00:00';\nSTART TRANSACTION;\n\n");
foreach(array_merge($data_tables, $structure_tables) as $t) {
	$table = db($t);
	try {
		$create = $pdo->query('SHOW CREATE TABLE `'.$table.'`')->fetchColumn(1);
	} catch(PDOException $e) {
		say("(no table $table)");
		continue;
	}
	$create = preg_replace('/ AUTO_INCREMENT=\d+/', '', $create);
	gzwrite($gz, "CREATE TABLE IF NOT EXISTS ".substr($create, strlen('CREATE TABLE '))."; \n\n");
	if(!in_array($t, $data_tables, true)) continue;
	// Unbuffered: the rows are written as they come, without keeping the table in memory
	$pdo->setAttribute($unbuffered, false);
	$req = $pdo->query('SELECT * FROM `'.$table.'`');
	$cols = null;
	$rows = array();
	$n = 0;
	$flush = function() use (&$rows, &$cols, $gz, $table) {
		if(!$rows) return;
		gzwrite($gz, 'INSERT INTO `'.$table.'` ('.implode(', ', array_map(function($c) { return '`'.$c.'`'; }, $cols)).") VALUES\n"
			.implode(",\n", $rows).";\n");
		$rows = array();
	};
	while($row = $req->fetch()) {
		if($t == 'chants' && !empty($row['copyrighted'])) {
			$row['gabc'] = $row['gabc_verses'] = $row['tex_verses'] = null;
		}
		if($cols === null) $cols = array_keys($row);
		$rows[] = '('.implode(', ', array_map('sql_value', $row)).')';
		$n++;
		if(count($rows) >= 200) $flush();
	}
	$flush();
	$req->closeCursor();
	$pdo->setAttribute($unbuffered, true);
	gzwrite($gz, "\n");
	say("sql: $table, $n rows");
}
gzwrite($gz, "COMMIT;\nSET FOREIGN_KEY_CHECKS = 1;\n");
gzclose($gz);
add_file('gregobase.sql.gz', 'SQL dump (MariaDB/MySQL) of the scores, sources and tags');

// ---------------------------------------------------------------- JSON
$gz = gzopen($new.'/gregobase.json.gz', 'wb6') or fail('cannot write gregobase.json.gz');
$json = function($v) { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); };
gzwrite($gz, '{"generated":'.$json(gb_iso_time($generated)).',"site":'.$json($base_url)
	.',"license":'.$json(GB_DATA_LICENSE).',"license_url":'.$json(GB_DATA_LICENSE_URL)
	.",\n\"usages\":".$json(gb_usages_record()));
$list = array();
foreach($sources as $s) $list[] = gb_source_record($s, $base_url);
gzwrite($gz, ",\n\"sources\":".$json($list));
$list = array();
foreach($tags as $id => $t) $list[] = array('id' => $id, 'tag' => $t);
gzwrite($gz, ",\n\"tags\":".$json($list).",\n\"chants\":[\n");
$first = true;
foreach($chants as $id => $c) {
	$r = gb_chant_record($c, $chant_sources[$id] ?? array(), $chant_tags[$id] ?? array(), $sources, $base_url, $last_change[$id] ?? null);
	gzwrite($gz, ($first ? '' : ",\n").$json($r));
	$first = false;
}
gzwrite($gz, "\n]}\n");
gzclose($gz);
add_file('gregobase.json.gz', 'All the data in JSON, with the same records as the API');
say('json: done');

// ---------------------------------------------------------------- GABC archives
if(!class_exists('ZipArchive')) {
	fwrite(STDERR, "export: PHP's zip extension is missing (apt install php-zip): no GABC archives\n");
	$zip_ok = false;
} else {
	$zip_ok = true;
}

// Sortable name of a page: the first number on 4 digits ("12*" -> "0012")
function page_key($p) {
	$p = (string)$p;
	if(preg_match('/^(\D*)(\d+)(.*)$/', $p, $m)) $p = $m[1].sprintf('%04d', $m[2]).$m[3];
	$k = gb_ascii_words($p, '_');
	return $k > '' ? $k : 'p';
}

// The GABC files of the chants: list of array(chant id, file name without extension, content)
$gabc_files = array();
$exported = 0;
foreach($chants as $id => $c) {
	if(!empty($c['copyrighted']) || (int)($c['duplicateof'] ?? 0) !== 0) continue; // duplicates and soft-deleted chants
	$n = count(gb_chant_gabcs($c));
	if($n == 0) continue;
	$exported++;
	for($e = 1; $e <= $n; $e++) {
		$g = gb_gabc_file($c, $chant_sources[$id] ?? array(), $sources, $e, false, array(), $base_url.'chant/'.$id);
		if($g === null) continue;
		$gabc_files[$id][] = array(gb_chant_filename($c).'--'.$id.($n > 1 ? '.'.$e : ''), $g);
	}
}
say("gabc: $exported chants");

$readme = "GABC files of GregoBase ($base_url), ".gmdate('Y-m-d')."\n"
	."License of the transcriptions: CC0 1.0 (".GB_DATA_LICENSE_URL.").\n"
	."Each file starts with the address of its chant. Duplicates, soft-deleted chants and chants under copyright are left out.\n";

function new_zip($path) {
	global $new;
	$z = new ZipArchive();
	if($z->open($new.'/'.$path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) fail("cannot write $path");
	return $z;
}

function source_folder($id) {
	global $sources;
	if(!isset($sources[$id])) return 'no-source';
	$s = $sources[$id];
	return $id.'-'.gb_ascii_words($s['title'], '-').($s['year'] ? '-'.$s['year'] : '');
}

if($zip_ok) {
	global $txt;
	// By source (a chant in several sources is in each of them)
	$by_source = array();
	foreach($gabc_files as $id => $fl) {
		$cs = $chant_sources[$id] ?? array();
		if(!$cs) $by_source['none'][] = array('', $fl);
		foreach($cs as $s) $by_source[(int)$s['source']][] = array(page_key($s['page']).'--', $fl);
	}
	ksort($by_source);
	$all = new_zip('gabc/gregobase-gabc-by-source.zip');
	$all->addFromString('README.txt', $readme."Folders: one per source (id-title-year); files: page--usage--incipit--version--id.gabc\n");
	foreach($by_source as $sid => $entries) {
		$folder = $sid === 'none' ? 'no-source' : source_folder($sid);
		$one = new_zip('gabc/source-'.$sid.'.zip');
		$one->addFromString('README.txt', $readme.'Source: '.($sid === 'none' ? 'chants without source' : $sources[$sid]['title'].', '.$sources[$sid]['year'])."\n");
		$count = 0;
		foreach($entries as $en) {
			foreach($en[1] as $f) {
				$name = $en[0].$f[0].'.gabc';
				$all->addFromString($folder.'/'.$name, $f[1]);
				$one->addFromString($name, $f[1]);
			}
			$count++;
		}
		$one->close();
		add_file('gabc/source-'.$sid.'.zip', 'GABC files of '.($sid === 'none' ? 'the chants without source' : $sources[$sid]['title'].' ('.$sources[$sid]['year'].')'),
			array('source' => $sid === 'none' ? null : $sid, 'chants' => $count));
	}
	$all->close();
	add_file('gabc/gregobase-gabc-by-source.zip', 'All the GABC files, in a folder per source', array('chants' => $exported));

	// By usage
	$by_usage = array();
	foreach($gabc_files as $id => $fl) {
		$u = $chants[$id]['office-part'] ?? '';
		$by_usage[isset($txt['usage'][$u]) ? $u : 'none'][] = $fl;
	}
	ksort($by_usage);
	$all = new_zip('gabc/gregobase-gabc-by-usage.zip');
	$all->addFromString('README.txt', $readme."Folders: one per usage; files: usage--incipit--version--id.gabc\n");
	foreach($by_usage as $u => $entries) {
		$label = $u === 'none' ? 'no usage' : $txt['usage'][$u];
		$folder = $u === 'none' ? 'no-usage' : $u.'-'.gb_ascii_words($label, '-');
		$one = new_zip('gabc/usage-'.$u.'.zip');
		$one->addFromString('README.txt', $readme.'Usage: '.$label."\n");
		foreach($entries as $fl) {
			foreach($fl as $f) {
				$all->addFromString($folder.'/'.$f[0].'.gabc', $f[1]);
				$one->addFromString($f[0].'.gabc', $f[1]);
			}
		}
		$one->close();
		add_file('gabc/usage-'.$u.'.zip', 'GABC files of the usage '.$label, array('usage' => $u === 'none' ? null : $u, 'chants' => count($entries)));
	}
	$all->close();
	add_file('gabc/gregobase-gabc-by-usage.zip', 'All the GABC files, in a folder per usage', array('chants' => $exported));
	say('zip: '.count($by_source).' sources, '.count($by_usage).' usages');
}

// ---------------------------------------------------------------- index and swap
$with_gabc = 0;
foreach($chants as $c) if(empty($c['copyrighted']) && gb_chant_gabcs($c)) $with_gabc++;
file_put_contents($new.'/index.json', json_encode(array(
	'generated' => gb_iso_time($generated),
	'site' => $base_url,
	'license' => GB_DATA_LICENSE,
	'license_url' => GB_DATA_LICENSE_URL,
	'counts' => array('chants' => count($chants), 'chants_with_gabc' => $with_gabc, 'gabc_files_exported' => $exported,
		'sources' => count($sources), 'tags' => count($tags)),
	'files' => $files,
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");

if(is_dir($dir) && !rename($dir, $old)) fail("cannot move $dir aside");
if(!rename($new, $dir)) { if(is_dir($old)) rename($old, $dir); fail("cannot put $new in place"); }
rm_tree($old);
say('export written to '.$dir.' ('.count($files).' files)');
