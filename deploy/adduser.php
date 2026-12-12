<?php
/*
 * Create an account (or give a new password to an existing one), e.g. the accounts of a test instance.
 *
 *   php deploy/adduser.php [--root] --login NAME --email ADDRESS [--role contributor|editor|admin] [--name "Display name"]
 *
 * Prints the generated password.
 */
if(PHP_SAPI !== 'cli') exit(1);
$o = getopt('', array('root', 'login:', 'email:', 'role:', 'name:'));
if(empty($o['login']) || empty($o['email'])) {
	fwrite(STDERR, "usage: php deploy/adduser.php [--root] --login NAME --email ADDRESS [--role contributor|editor|admin] [--name NAME]\n");
	exit(2);
}
$role = $o['role'] ?? 'contributor';
if(!in_array($role, array('contributor', 'editor', 'admin'), true)) { fwrite(STDERR, "invalid role\n"); exit(2); }
require(dirname(__DIR__).'/include/config.php');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = isset($o['root']) ? new mysqli('localhost', 'root', '', DATABASE) : new mysqli(HOST, USER, PASSWORD, DATABASE);
$db->set_charset('utf8mb4');
$password = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'xy'), '=');
$hash = password_hash($password, PASSWORD_DEFAULT);
$name = $o['name'] ?? $o['login'];
$t = time();
$stmt = $db->prepare('INSERT INTO gregobase_users (login, email, display_name, password_hash, role, active, created) VALUES (?, ?, ?, ?, ?, 1, ?)
	ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = VALUES(role), active = 1');
$stmt->bind_param('sssssi', $o['login'], $o['email'], $name, $hash, $role, $t);
$stmt->execute();
echo $o['login'], ' / ', $password, ' (', $role, ")\n";
