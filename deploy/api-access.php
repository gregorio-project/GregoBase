<?php
/*
 * Write API access of an account that is neither editor nor admin (a "power user"), e.g. a developer
 * who runs scripts on the scores. Editors and admins always have it.
 *
 *   php deploy/api-access.php --login NAME on|off
 *   php deploy/api-access.php --list
 *
 * Turning it off also revokes the tokens of the account.
 */
if(PHP_SAPI !== 'cli') exit(1);
$o = getopt('', array('login:', 'list'), $rest);
chdir(dirname(__DIR__));
require('include/db.php');
if(isset($o['list'])) {
	foreach(db_all('SELECT login, display_name, role, api_access FROM '.db('users').' WHERE active = 1 AND (api_access = 1 OR role IN (\'editor\', \'admin\')) ORDER BY role, login') as $u) {
		printf("%-20s %-30s %s\n", $u['login'], $u['display_name'], $u['role'] === 'contributor' ? 'API access' : $u['role']);
	}
	exit(0);
}
$state = $argv[$rest] ?? '';
if(empty($o['login']) || !in_array($state, array('on', 'off'), true)) {
	fwrite(STDERR, "usage: php deploy/api-access.php --login NAME on|off\n       php deploy/api-access.php --list\n");
	exit(2);
}
$u = db_row('SELECT id, login, role FROM '.db('users').' WHERE login = ?', [(string)$o['login']]);
if(!$u) { fwrite(STDERR, 'No account '.$o['login']."\n"); exit(1); }
db_exec('UPDATE '.db('users').' SET api_access = ? WHERE id = ?', [$state === 'on' ? 1 : 0, (int)$u['id']]);
if($state === 'off' && $u['role'] === 'contributor') {
	db_exec('UPDATE '.db('api_tokens').' SET revoked = ? WHERE user_id = ? AND revoked IS NULL', [time(), (int)$u['id']]);
}
echo $u['login'], ': API access ', $state, ($u['role'] !== 'contributor' ? ' (always on as '.$u['role'].')' : ''), "\n";
