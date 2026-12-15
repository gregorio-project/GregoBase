<?php
/*
 * Accounts, for administrators (right "accounts", see /roles): find an account, give it a role or
 * access to the write API (include/api_write.php), suspend it or let it in again. Each change is recorded with its reason (gregobase_account_log).
 *
 *   /admin/accounts                 editors and administrators, last changes
 *   /admin/accounts?q=TEXT          accounts whose login, display name or e-mail address contains TEXT
 *   /admin/accounts?user=ID         one account: role, suspension, contributions
 *
 * An administrator can't change their own account here, so that the site always keeps one.
 */
include('include/db.php');
require_once('include/readonly.php');
require_once('include/api_write.php');

if(!$logged_in) gb_redirect(u('login', array('redirect_to' => u('admin/accounts'))));
if(!gb_can($current_user, 'accounts')) {
	http_response_code(403);
	$title = 'Accounts';
	include('include/header.php');
	echo '<div class="page">'."\n<h2>$title</h2>\n".'<p>This page is for administrators (see <a href="'.u('roles').'">roles</a>).</p>'."\n</div>\n";
	include('include/footer.php');
	exit;
}

function accounts_link($u) {
	return '<a href="'.h(u('admin/accounts', array('user' => (int)$u['id']))).'">'.h($u['login']).'</a>'
		.($u['display_name'] !== $u['login'] ? ' ('.h($u['display_name']).')' : '');
}

$errors = array();
$message = '';
$user = isset($_GET['user']) ? gb_user_by('id', (int)$_GET['user']) : null;

if($user && !GB_READONLY && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$role = (string)($_POST['role'] ?? $user['role']);
	$active = !empty($_POST['active']) ? 1 : 0;
	$api = !empty($_POST['api_access']) ? 1 : 0;
	$reason = trim((string)($_POST['reason'] ?? ''));
	if(!csrf_check($_POST, 'accounts-'.$user['id'])) {
		$errors[] = 'The form has expired. Please try again.';
	} elseif((int)$user['id'] === (int)$current_user->ID) {
		$errors[] = 'You can\'t change your own account here: ask another administrator.';
	} elseif(!isset(GB_ROLES[$role])) {
		$errors[] = 'Unknown role.';
	} elseif(mb_strlen($reason) < 5) {
		$errors[] = 'Give the reason of the change: it is kept with it.';
	} else {
		$changes = array();
		if($role !== $user['role']) $changes['role'] = array($user['role'], $role);
		if($active !== (int)$user['active']) $changes['active'] = array((string)(int)$user['active'], (string)$active);
		if($api !== (int)$user['api_access']) $changes['api_access'] = array((string)(int)$user['api_access'], (string)$api);
		if(!$changes) {
			$message = 'No changes made.';
		} else {
			foreach($changes as $f => list($old, $new)) {
				db_exec('UPDATE '.db('users').' SET `'.$f.'` = ? WHERE id = ?', [$f === 'role' ? $new : (int)$new, (int)$user['id']]);
				db_exec('INSERT INTO '.db('account_log').' (time, admin_id, user_id, field, old_value, new_value, reason) VALUES (?, ?, ?, ?, ?, ?, ?)',
					[time(), (int)$current_user->ID, (int)$user['id'], $f, $old, $new, mb_substr($reason, 0, 500)]);
			}
			$user = gb_user_by('id', (int)$user['id']);
			// Tokens of an account that lost its access to the write API (they would be refused anyway)
			if(!gb_api_can_have_tokens($user)) db_exec('UPDATE '.db('api_tokens').' SET revoked = ? WHERE user_id = ? AND revoked IS NULL', [time(), (int)$user['id']]);
			$message = 'Saved.'.(isset($changes['active']) && !$active ? ' The account is logged out, and can no longer log in.' : '');
		}
	}
}

// Text of a change of the log
function accounts_change($l) {
	if($l['field'] === 'active') return $l['new_value'] ? 'let in again' : 'suspended';
	if($l['field'] === 'api_access') return $l['new_value'] ? 'API access given' : 'API access taken back';
	return h(GB_ROLES[$l['old_value']] ?? $l['old_value']).' → '.h(GB_ROLES[$l['new_value']] ?? $l['new_value']);
}
function accounts_log($rows) {
	if(!$rows) return '';
	$html = '<table class="account-log"><tr><th>Date</th><th>Account</th><th>Change</th><th>By</th><th>Reason</th></tr>'."\n";
	foreach($rows as $l) {
		$html .= '<tr><td>'.date('Y-m-d H:i', (int)$l['time']).'</td><td>'.accounts_link(array('id' => $l['user_id'], 'login' => $l['login'] ?? '?', 'display_name' => $l['login'] ?? '?')).'</td>'
			.'<td>'.accounts_change($l).'</td><td>'.user_display_name($l['admin_id']).'</td><td>'.h($l['reason']).'</td></tr>'."\n";
	}
	return $html."</table>\n";
}
$log_sql = 'SELECT l.*, u.login FROM '.db('account_log').' l LEFT JOIN '.db('users').' u ON u.id = l.user_id';

$title = 'Accounts';
include('include/header.php');
echo '<div class="page accounts">'."\n<h2>$title</h2>\n";
echo gb_form_errors($errors).gb_form_message($message);
$q = trim((string)($_GET['q'] ?? ''));
echo '<form action="'.u('admin/accounts').'" method="get"><p><label for="q">Find an account</label> <span class="version">(login, display name or e-mail address)</span><br />'
	.'<input type="search" name="q" id="q" value="'.h($q).'" /> <input type="submit" value="Find" /></p></form>'."\n";

if($user) {
	$uid = (int)$user['id'];
	$n = array(
		'changes' => (int)db_value('SELECT COUNT(*) FROM '.db('changesets').' WHERE user_id = ?', [$uid]),
		'proofreadings' => (int)db_value('SELECT COUNT(*) FROM '.db('proofreading').' WHERE user_id = ?', [$uid]),
		'reports' => (int)db_value('SELECT COUNT(*) FROM '.db('pleasefix').' WHERE user_id = ?', [$uid]),
	);
	echo '<h3>'.h($user['login']).'</h3>'."\n";
	echo '<p>Display name: '.h($user['display_name']).' · E-mail: '.h($user['email']).' · Registered: '.($user['created'] ? date('Y-m-d', (int)$user['created']) : '?')
		.' · Last login: '.($user['last_login'] ? date('Y-m-d', (int)$user['last_login']) : 'never').'</p>'."\n";
	echo '<p>'.$n['changes'].' change(s) (<a href="'.h(u('updates', array('user' => $uid, 'days' => 3650))).'">list</a>), '
		.$n['proofreadings'].' proofreading(s), '.$n['reports'].' report(s)</p>'."\n";
	if($uid === (int)$current_user->ID) {
		echo '<p>Role: '.h(GB_ROLES[$user['role']] ?? $user['role']).'. This is your account: another administrator can change it.</p>'."\n";
	} elseif(GB_READONLY) {
		echo '<p>Role: '.h(GB_ROLES[$user['role']] ?? $user['role']).($user['active'] ? '' : ', suspended').'. GregoBase is read-only for now.</p>'."\n";
	} else {
		echo '<form action="'.h(u('admin/accounts', array('user' => $uid))).'" method="post">'.csrf_field('accounts-'.$uid)."\n<p>Role<br />";
		foreach(GB_ROLES as $k => $label) {
			echo '<label><input type="radio" name="role" value="'.h($k).'"'.($k === $user['role'] ? ' checked="checked"' : '').' /> '.h($label).'</label> ';
		}
		echo '</p>
<p><label><input type="checkbox" name="api_access" value="1"'.($user['api_access'] ? ' checked="checked"' : '').' /> Write API access (tokens), for a contributor who runs scripts; editors and administrators always have it</label></p>
<p><label><input type="checkbox" name="active" value="1"'.($user['active'] ? ' checked="checked"' : '').' /> Active (untick to suspend the account: it is logged out and can no longer log in)</label></p>
<p><label for="reason">Reason</label> <span class="version">(kept with the change)</span><br /><input type="text" name="reason" id="reason" size="60" required="required" /></p>
<p><input type="submit" value="Save" /></p>
</form>
';
	}
	echo accounts_log(db_all($log_sql.' WHERE l.user_id = ? ORDER BY l.time DESC, l.id DESC', [$uid]));
} elseif($q !== '') {
	$like = '%'.str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q).'%';
	$found = db_all('SELECT id, login, display_name, email, role, active FROM '.db('users').' WHERE login LIKE ? OR display_name LIKE ? OR email LIKE ? ORDER BY login LIMIT 50', [$like, $like, $like]);
	if(!$found) echo '<p>No account found.</p>'."\n";
	else {
		echo '<ul>'."\n";
		foreach($found as $f) echo '<li>'.accounts_link($f).' · '.h(GB_ROLES[$f['role']] ?? $f['role']).($f['active'] ? '' : ' · suspended')."</li>\n";
		echo "</ul>\n";
	}
} else {
	echo '<h3>Editors, administrators and API access</h3>'."\n<ul>\n";
	foreach(db_all('SELECT id, login, display_name, role, active, api_access FROM '.db('users').' WHERE role <> \'contributor\' OR api_access = 1 ORDER BY role DESC, login') as $f) {
		echo '<li>'.accounts_link($f).' · '.h(GB_ROLES[$f['role']] ?? $f['role']).($f['role'] === 'contributor' ? ' with API access' : '').($f['active'] ? '' : ' · suspended')."</li>\n";
	}
	echo "</ul>\n";
	$suspended = db_all('SELECT id, login, display_name FROM '.db('users').' WHERE active = 0 ORDER BY login LIMIT 100');
	if($suspended) echo '<h3>Suspended accounts</h3>'."\n<p>".implode(', ', array_map('accounts_link', $suspended))."</p>\n";
	$log = db_all($log_sql.' ORDER BY l.time DESC, l.id DESC LIMIT 50');
	if($log) echo '<h3>Last changes</h3>'."\n".accounts_log($log);
}
echo '<p>What each role can do: <a href="'.u('roles').'">roles</a>.</p>'."\n</div>\n";
include('include/footer.php');
?>
