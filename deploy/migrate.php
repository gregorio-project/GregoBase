<?php
/*
 * Database migrations of GregoBase, run by deploy/update.sh and deploy/install.sh after each update.
 *
 *   php deploy/migrate.php [--root] [--wp-db NAME] [--wp-prefix wp_] [--all-accounts]
 *
 * 1. Applies the files deploy/schema/NNN-*.sql that haven't been applied yet (gregobase_schema).
 * 2. Once, when gregobase_users is empty and --wp-db is given: copies the accounts from WordPress.
 *    Only the accounts that contributed (history, proofreading, "Please fix") and the administrators,
 *    or all of them with --all-accounts (test instance). IDs and password hashes are kept.
 * 3. Once, with --wp-db: writes archive/wordpress.json (blog posts and comments, deploy/wp-archive.php).
 *
 * --root connects as the MariaDB root user through the Unix socket (sudo), which can read the
 * WordPress database even if the account of include/config.php can't.
 * Nothing is ever deleted from the WordPress database.
 */

if(PHP_SAPI !== 'cli') exit(1);
$opts = getopt('', array('root', 'wp-db:', 'wp-prefix:', 'all-accounts', 'quiet'));
$root = dirname(__DIR__);
require($root.'/include/config.php');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = isset($opts['root']) ? new mysqli('localhost', 'root', '', DATABASE) : new mysqli(HOST, USER, PASSWORD, DATABASE);
$db->set_charset('utf8mb4');
$quiet = isset($opts['quiet']);
function say($s) { global $quiet; if(!$quiet) echo $s, "\n"; }

// ---------------------------------------------------------------- 1. schema
$db->query('CREATE TABLE IF NOT EXISTS gregobase_schema (
	name varchar(100) NOT NULL PRIMARY KEY,
	applied int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$done = array_column($db->query('SELECT name FROM gregobase_schema')->fetch_all(), 0);
$files = glob(__DIR__.'/schema/[0-9][0-9][0-9]-*.sql');
sort($files);
foreach($files as $f) {
	$name = basename($f, '.sql');
	if(in_array($name, $done, true)) continue;
	say("schema: $name");
	$db->multi_query(file_get_contents($f));
	do {
		if($r = $db->store_result()) $r->free();
	} while($db->more_results() && $db->next_result());
	mark($name);
}

function mark($name) {
	global $db;
	$stmt = $db->prepare('INSERT INTO gregobase_schema (name, applied) VALUES (?, ?)');
	$t = time();
	$stmt->bind_param('si', $name, $t);
	$stmt->execute();
}

function done($name) {
	global $db;
	$stmt = $db->prepare('SELECT 1 FROM gregobase_schema WHERE name = ?');
	$stmt->bind_param('s', $name);
	$stmt->execute();
	return (bool)$stmt->get_result()->fetch_row();
}

if(empty($opts['wp-db']) || (done('wp-accounts') && done('wp-archive'))) exit(0);
$wpdb = $opts['wp-db'];
$p = $opts['wp-prefix'] ?? 'wp_';
if(!preg_match('/^\w+$/', $wpdb) || !preg_match('/^\w*$/', $p)) { fwrite(STDERR, "invalid --wp-db or --wp-prefix\n"); exit(2); }
$exists = $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$wpdb' AND table_name = '{$p}users'")->fetch_row()[0];
if(!$exists) {
	say("no table $wpdb.{$p}users: nothing to import from WordPress");
	exit(0);
}
$wp = "`$wpdb`.`$p";

// ---------------------------------------------------------------- 2. accounts
if(!done('wp-accounts')) {
	$n = $db->query('SELECT COUNT(*) FROM gregobase_users')->fetch_row()[0];
	if($n > 0) {
		say("gregobase_users already has $n accounts: no import");
	} else {
		$contributors = 'SELECT user_id FROM gregobase_changesets
			UNION SELECT user_id FROM gregobase_proofreading
			UNION SELECT user_id FROM gregobase_pleasefix WHERE user_id IS NOT NULL
			UNION SELECT fixed_by FROM gregobase_pleasefix WHERE fixed_by > 0';
		$admins = "SELECT user_id FROM {$wp}usermeta` WHERE meta_key = '{$p}capabilities' AND meta_value LIKE '%\"administrator\"%'";
		$where = isset($opts['all-accounts']) ? '1' : "u.ID IN ($contributors) OR u.ID IN ($admins)";
		$sql = "SELECT u.ID, u.user_login, u.user_email, u.display_name, u.user_pass, UNIX_TIMESTAMP(u.user_registered) AS registered,
				u.ID IN ($admins) AS is_admin
			FROM {$wp}users` u WHERE $where ORDER BY u.ID";
		$res = $db->query($sql)->fetch_all(MYSQLI_ASSOC);
		$ins = $db->prepare('INSERT IGNORE INTO gregobase_users (id, login, email, display_name, password_hash, role, active, created)
			VALUES (?, ?, ?, ?, ?, ?, 1, ?)');
		$imported = 0;
		$skipped = array();
		$db->begin_transaction();
		foreach($res as $u) {
			$email = mb_strtolower(trim($u['user_email']));
			if($email === '') $email = 'user'.$u['ID'].'@invalid';
			$name = trim($u['display_name']) > '' ? $u['display_name'] : $u['user_login'];
			$role = $u['is_admin'] ? 'admin' : 'contributor';
			$created = max(0, (int)$u['registered']);
			$ins->bind_param('isssssi', $u['ID'], $u['user_login'], $email, $name, $u['user_pass'], $role, $created);
			$ins->execute();
			if($ins->affected_rows == 1) {
				$imported++;
			} else {
				// Two accounts with the same e-mail address (or login) apart from the case: the second one is reported
				$skipped[] = $u['ID'].' '.$u['user_login'].' <'.$email.'>';
			}
		}
		$max = (int)$db->query("SELECT MAX(ID) FROM {$wp}users`")->fetch_row()[0];
		// New accounts never reuse the ID of a WordPress account
		$db->query('ALTER TABLE gregobase_users AUTO_INCREMENT = '.($max + 1));
		$db->commit();
		say("accounts: $imported imported from $wpdb (".(isset($opts['all-accounts']) ? 'all' : 'contributors and administrators').')');
		foreach($skipped as $s) say("  NOT imported: $s");
	}
	mark('wp-accounts');
}

// ---------------------------------------------------------------- 3. archive of the blog
if(!done('wp-archive')) {
	require(__DIR__.'/wp-archive.php');
	$file = $root.'/archive/wordpress.json';
	$a = wp_archive($db, $wp);
	if(!is_dir(dirname($file))) mkdir(dirname($file), 0755);
	file_put_contents($file, json_encode($a, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	chmod($file, 0644);
	$nc = 0;
	foreach(array_merge($a['posts'], $a['pages']) as $x) $nc += count($x['comments']);
	say('archive: '.count($a['posts']).' posts, '.count($a['pages'])." pages, $nc comments in archive/wordpress.json");
	mark('wp-archive');
}
?>
