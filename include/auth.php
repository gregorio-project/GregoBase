<?php
/*
 * Accounts, sessions and protection of forms (replaces WordPress, see deploy/README.md)
 *
 * Accounts are in gregobase_users. They keep the ID they had in WordPress, so the history,
 * proofreading and "Please fix" reports stay attributed. Passwords imported from WordPress are
 * checked in their original format, then rehashed with password_hash() at the first login.
 *
 * A PHP session is only started for visitors who log in (or fill in an account form):
 * anonymous visitors get no cookie.
 */

const GB_SESSION_NAME = 'gregobase';
const GB_REMEMBER_DAYS = 30;          // "Remember me": the session cookie is kept this long
const GB_PASSWORD_MIN_LENGTH = 8;

// ---------------------------------------------------------------- sessions

function gb_https() {
	return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
}

function gb_cookie_options($lifetime = 0) {
	return array(
		'expires' => $lifetime ? time() + $lifetime : 0,
		'path' => gb_base_path(),
		'secure' => gb_https(),
		'httponly' => true,
		'samesite' => 'Lax',
	);
}

// Path of the site (/ or /gregobase/), for cookies and links in e-mails
function gb_base_path() {
	$dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
	// Scripts in a subdirectory of the site (api/) define GB_SUBDIR
	if(defined('GB_SUBDIR')) $dir = str_replace('\\', '/', dirname($dir));
	return rtrim($dir, '/').'/';
}

function gb_base_url() {
	if(defined('GB_BASE_URL')) return rtrim(GB_BASE_URL, '/').'/';
	return (gb_https() ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? 'localhost').gb_base_path();
}

function gb_session_start() {
	if(session_status() === PHP_SESSION_ACTIVE) return;
	if(PHP_SAPI === 'cli') {
		$_SESSION = $_SESSION ?? array();
		return;
	}
	$o = gb_cookie_options();
	// Sessions last up to GB_REMEMBER_DAYS: they need their own directory, because the cleaning job of
	// Ubuntu (phpsessionclean) deletes the files of the shared directory after 24 minutes.
	$path = defined('GB_SESSION_PATH') ? GB_SESSION_PATH : (getenv('HOME') ? getenv('HOME').'/sessions' : '');
	if($path > '' && is_dir($path) && is_writable($path)) {
		session_save_path($path);
		ini_set('session.gc_probability', '1');
		ini_set('session.gc_divisor', '200');
	}
	session_name(GB_SESSION_NAME);
	session_set_cookie_params(array('lifetime' => 0, 'path' => $o['path'], 'secure' => $o['secure'],
		'httponly' => true, 'samesite' => 'Lax'));
	ini_set('session.use_strict_mode', '1');
	ini_set('session.gc_maxlifetime', (string)(GB_REMEMBER_DAYS * 86400));
	session_start();
}

// Resume the session of a visitor who has a session cookie
function gb_session_resume() {
	if(isset($_COOKIE[GB_SESSION_NAME]) && preg_match('/^[-,a-zA-Z0-9]{22,256}$/', $_COOKIE[GB_SESSION_NAME])) {
		gb_session_start();
	}
}

function gb_session_destroy() {
	if(session_status() !== PHP_SESSION_ACTIVE) return;
	$_SESSION = array();
	if(PHP_SAPI !== 'cli') {
		$o = gb_cookie_options();
		$o['expires'] = time() - 3600;
		setcookie(session_name(), '', $o);
		session_destroy();
	}
}

// ---------------------------------------------------------------- current user

// Same shape as the WordPress object used before: $current_user->ID, ->display_name
function gb_anonymous_user() {
	return (object)array('ID' => 0, 'login' => '', 'email' => '', 'display_name' => '', 'role' => '');
}

function gb_load_current_user() {
	gb_session_resume();
	if(empty($_SESSION['user_id'])) return gb_anonymous_user();
	$u = gb_user_by('id', (int)$_SESSION['user_id']);
	// Suspended account, or password changed in another session: log out
	if(!$u || !$u['active'] || ($_SESSION['pw'] ?? '') !== gb_password_fingerprint($u['password_hash'])) {
		gb_session_destroy();
		return gb_anonymous_user();
	}
	return (object)array('ID' => (int)$u['id'], 'login' => $u['login'], 'email' => $u['email'],
		'display_name' => $u['display_name'], 'role' => $u['role']);
}

function gb_user_by($field, $value) {
	if(!in_array($field, array('id', 'login', 'email'), true)) return null;
	return db_row('SELECT * FROM '.db('users').' WHERE `'.$field.'` = ?', [$field === 'id' ? (int)$value : (string)$value]);
}

// Changes when the password changes, so that the other sessions of the account are closed
function gb_password_fingerprint($hash) {
	return substr(hash('sha256', (string)$hash), 0, 16);
}

function gb_login_user($u, $remember) {
	gb_session_start();
	if(PHP_SAPI !== 'cli') session_regenerate_id(true);
	$_SESSION['user_id'] = (int)$u['id'];
	$_SESSION['pw'] = gb_password_fingerprint($u['password_hash']);
	if($remember && PHP_SAPI !== 'cli') {
		setcookie(session_name(), session_id(), gb_cookie_options(GB_REMEMBER_DAYS * 86400));
	}
	db_exec('UPDATE '.db('users').' SET last_login = ? WHERE id = ?', [time(), (int)$u['id']]);
}

function gb_is_role($user, $roles) {
	return $user && $user->ID && in_array($user->role, (array)$roles, true);
}

// Roles of the accounts, from the least to the most rights (defined on the page /roles, pages/roles.md).
// Each role has the rights of the ones before it.
const GB_ROLES = array(
	'contributor' => 'Contributor', // every account: adds, edits, proofreads and reports scores
	'editor' => 'Editor',           // + editorial decisions: duplicates, copyright; batch upload, write API
	'admin' => 'Administrator',     // + accounts: roles, suspension
);

// What needs more than the contributor role: right => lowest role that has it
const GB_RIGHTS = array(
	'editorial' => 'editor',        // mark a score as a duplicate of another, or as under copyright
	'sources' => 'editor',          // add, edit and delete the sources (/source/new, /source/<id>/edit)
	'upload' => 'editor',           // add many scores at once (/upload)
	'api' => 'editor',              // tokens of the write API (also for the accounts given API access)
	'batches' => 'admin',           // revert the batch of someone else
	'quality' => 'editor',          // refresh the data quality checks on the whole base, mark a failure as acceptable (/data-quality)
	'accounts' => 'admin',          // give a role or API access, suspend an account (/admin/accounts)
);

// $user (the current user, or a row of gregobase_users) has the right $right
function gb_can($user, $right) {
	if(!$user) return false;
	$role = is_array($user) ? ($user['role'] ?? '') : ($user->ID ? $user->role : '');
	if(!isset(GB_ROLES[$role], GB_RIGHTS[$right])) return false;
	$rank = array_flip(array_keys(GB_ROLES));
	return $rank[$role] >= $rank[GB_RIGHTS[$right]];
}

// Display name of an account (HTML-escaped), or '' if the account doesn't exist (anymore)
function user_display_name($id) {
	static $cache = array();
	$id = (int)$id;
	if(!array_key_exists($id, $cache)) {
		$cache[$id] = '';
		if($id > 0) {
			$cache[$id] = (string)db_value('SELECT display_name FROM '.db('users').' WHERE id = ?', [$id]);
		}
	}
	return h($cache[$id]);
}

// Author of a changeset, as HTML: "Olivier Berten via Claude Opus 5.5 (API)" when an AI agent wrote it with
// a token, "bbloomf, prepared with Claude" when a person wrote what an AI prepared (/upload, import --agent)
function gb_author_html($user_id, $agent = null, $token_id = null) {
	$name = user_display_name($user_id);
	if((string)$agent === '') return $name;
	return (int)$token_id > 0 ? $name.' via '.h($agent).' (API)' : $name.', prepared with '.h($agent);
}

// ---------------------------------------------------------------- passwords

// Checks a password against a hash of the current format or one imported from WordPress
function gb_check_password($password, $hash) {
	$hash = (string)$hash;
	if($hash === '' || strlen($password) > 4096) return false;
	if(strlen($hash) <= 32) {
		// Very old WordPress accounts: plain MD5
		return hash_equals($hash, md5($password));
	}
	if(str_starts_with($hash, '$wp')) {
		// WordPress 6.8+: bcrypt of a SHA-384 HMAC of the password, with a "$wp" prefix
		$prehashed = base64_encode(hash_hmac('sha384', $password, 'wp-sha384', true));
		return password_verify($prehashed, substr($hash, 3));
	}
	if(str_starts_with($hash, '$P$') || str_starts_with($hash, '$H$')) {
		return hash_equals($hash, gb_phpass_crypt($password, $hash));
	}
	return password_verify($password, $hash);
}

function gb_hash_password($password) {
	return password_hash($password, PASSWORD_DEFAULT);
}

function gb_password_needs_rehash($hash) {
	return str_starts_with((string)$hash, '$wp') || str_starts_with((string)$hash, '$P$')
		|| str_starts_with((string)$hash, '$H$') || strlen((string)$hash) <= 32
		|| password_needs_rehash($hash, PASSWORD_DEFAULT);
}

// "Portable" hashes of phpass (public domain, by Solar Designer), used by WordPress before 6.8
function gb_phpass_crypt($password, $setting) {
	$itoa64 = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
	$fail = str_starts_with($setting, '*0') ? '*1' : '*0';
	$id = substr($setting, 0, 3);
	if(($id !== '$P$' && $id !== '$H$') || strlen($setting) < 12) return $fail;
	$count_log2 = strpos($itoa64, $setting[3]);
	if($count_log2 === false || $count_log2 < 7 || $count_log2 > 30) return $fail;
	$count = 1 << $count_log2;
	$salt = substr($setting, 4, 8);
	if(strlen($salt) !== 8) return $fail;
	$hash = md5($salt.$password, true);
	do {
		$hash = md5($hash.$password, true);
	} while(--$count);
	// phpass's own base64 encoding
	$out = '';
	$i = 0;
	$n = 16;
	do {
		$value = ord($hash[$i++]);
		$out .= $itoa64[$value & 0x3f];
		if($i < $n) $value |= ord($hash[$i]) << 8;
		$out .= $itoa64[($value >> 6) & 0x3f];
		if($i++ >= $n) break;
		if($i < $n) $value |= ord($hash[$i]) << 16;
		$out .= $itoa64[($value >> 12) & 0x3f];
		if($i++ >= $n) break;
		$out .= $itoa64[($value >> 18) & 0x3f];
	} while($i < $n);
	return substr($setting, 0, 12).$out;
}

// Checks login and password; returns the account, or an error message
function gb_authenticate($login, $password) {
	$login = trim((string)$login);
	if($login === '' || $password === '') return 'Please fill in your username and password.';
	if(gb_throttled('login-ip', gb_client_ip(), 20, 900) || gb_throttled('login', mb_strtolower($login), 5, 900)) {
		return 'Too many failed attempts. Please wait a few minutes before trying again.';
	}
	$u = gb_user_by(str_contains($login, '@') ? 'email' : 'login', $login);
	if(!$u || !gb_check_password($password, $u['password_hash'])) {
		gb_throttle_hit('login-ip', gb_client_ip());
		gb_throttle_hit('login', mb_strtolower($login));
		return 'Wrong username or password.';
	}
	if(!$u['active']) return 'This account is suspended.';
	if(gb_password_needs_rehash($u['password_hash'])) {
		$u['password_hash'] = gb_hash_password($password);
		db_exec('UPDATE '.db('users').' SET password_hash = ? WHERE id = ?', [$u['password_hash'], (int)$u['id']]);
	}
	return $u;
}

function gb_set_password($user_id, $password) {
	$hash = gb_hash_password($password);
	db_exec('UPDATE '.db('users').' SET password_hash = ? WHERE id = ?', [$hash, (int)$user_id]);
	return $hash;
}

function gb_password_problem($password, $login = '') {
	if(mb_strlen($password) < GB_PASSWORD_MIN_LENGTH) return 'The password must have at least '.GB_PASSWORD_MIN_LENGTH.' characters.';
	if(strlen($password) > 4096) return 'The password is too long.';
	if($login !== '' && mb_strtolower($password) === mb_strtolower($login)) return 'The password must differ from the username.';
	return '';
}

// ---------------------------------------------------------------- rate limiting

function gb_client_ip() {
	return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

function gb_throttled($action, $key, $max, $seconds) {
	$n = db_value('SELECT COUNT(*) FROM '.db('throttle').' WHERE action = ? AND `key` = ? AND time > ?', [(string)$action, (string)$key, time() - $seconds]);
	return $n >= $max;
}

function gb_throttle_hit($action, $key) {
	db_exec('INSERT INTO '.db('throttle').' (action, `key`, time) VALUES (?, ?, ?)', [(string)$action, (string)$key, time()]);
	// Housekeeping: nothing is checked over more than a day
	if(random_int(1, 50) === 1) db_exec('DELETE FROM '.db('throttle').' WHERE time < ?', [time() - 86400]);
}

// ---------------------------------------------------------------- one-time tokens (e-mail links)

// Returns the token to put in the link; only its hash is stored
function gb_token_create($purpose, $user_id, $lifetime, $data = null) {
	$token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
	$hash = hash('sha256', $token);
	$expires = time() + $lifetime;
	$json = $data === null ? null : json_encode($data);
	db_exec('INSERT INTO '.db('tokens').' (token_hash, purpose, user_id, data, expires) VALUES (?, ?, ?, ?, ?)', [$hash, (string)$purpose, (int)$user_id, $json, $expires]);
	db_exec('DELETE FROM '.db('tokens').' WHERE expires < ?', [time()]);
	return $token;
}

// Returns the token's row (data decoded) without using it, or null
function gb_token_find($purpose, $token) {
	if(!is_string($token) || !preg_match('/^[-_a-zA-Z0-9]{20,64}$/', $token)) return null;
	$hash = hash('sha256', $token);
	$t = db_row('SELECT * FROM '.db('tokens').' WHERE token_hash = ? AND purpose = ? AND expires >= ?', [$hash, (string)$purpose, time()]);
	if(!$t) return null;
	$t['data'] = $t['data'] === null ? null : json_decode($t['data'], true);
	return $t;
}

function gb_token_use($purpose, $token) {
	$t = gb_token_find($purpose, $token);
	if($t) {
		// Two simultaneous uses: only one wins
		if(db_exec('DELETE FROM '.db('tokens').' WHERE token_hash = ?', [$t['token_hash']]) !== 1) return null;
	}
	return $t;
}

// ---------------------------------------------------------------- CSRF

// Hidden field for a form that changes data. $action ties the token to one form.
function csrf_field($action) {
	return '<input type="hidden" name="gb_nonce" value="'.h(csrf_token($action)).'" />';
}

function csrf_token($action) {
	gb_session_start();
	if(empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
	return hash_hmac('sha256', 'gregobase-'.$action, $_SESSION['csrf']);
}

function csrf_check($post, $action) {
	if(!isset($post['gb_nonce']) || !is_string($post['gb_nonce'])) return false;
	gb_session_resume();
	if(empty($_SESSION['csrf'])) return false;
	return hash_equals(hash_hmac('sha256', 'gregobase-'.$action, $_SESSION['csrf']), $post['gb_nonce']);
}

// ---------------------------------------------------------------- redirections

// Only local paths, so that ?redirect_to= can't send visitors to another site
function gb_safe_redirect_target($url, $default = null) {
	$default = $default ?? gb_base_path().'scores';
	$url = (string)$url;
	if($url === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|\\\\)#i', $url) || preg_match('/[\r\n]/', $url)) {
		// Absolute URL of this site (WordPress used them): keep its path
		$p = parse_url($url);
		if($p && isset($p['host']) && isset($_SERVER['HTTP_HOST']) && strcasecmp($p['host'], preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'])) === 0) {
			return ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
		}
		return $default;
	}
	return $url;
}

function gb_redirect($url, $code = 303) {
	header('Location: '.$url, true, $code);
	exit;
}

// Current page, to come back to it after logging in or out
function gb_current_path() {
	return $_SERVER['REQUEST_URI'] ?? gb_base_path();
}

// ---------------------------------------------------------------- e-mail

/*
 * Sends a plain text e-mail with PHP's mail(), that is through the server's sendmail
 * (e.g. msmtp-mta relaying to an SMTP service, see deploy/README.md).
 * GB_MAIL_FROM (include/config.php) is the sender address.
 */
const GB_MAIL_UNAVAILABLE = 'Sorry, this site can\'t send e-mails at the moment, so this can\'t be done. Please try again later, or tell the administrators on the forum.';

// false when GB_MAIL_FROM is missing: the pages that send e-mails then say so instead of pretending
function gb_mail_configured() {
	return defined('GB_MAIL_FROM') && GB_MAIL_FROM !== '';
}

function gb_mail($to, $subject, $body) {
	if(!gb_mail_configured()) {
		error_log('GregoBase: GB_MAIL_FROM is not set in include/config.php, e-mail to '.$to.' not sent');
		return false;
	}
	if(preg_match('/[\r\n]/', $to.$subject)) return false;
	$headers = array(
		'From' => 'GregoBase <'.GB_MAIL_FROM.'>',
		'MIME-Version' => '1.0',
		'Content-Type' => 'text/plain; charset=UTF-8',
		'Content-Transfer-Encoding' => '8bit',
		'Auto-Submitted' => 'auto-generated',
	);
	$ok = mail($to, mb_encode_mimeheader($subject, 'UTF-8'), str_replace("\n", "\r\n", $body), $headers, '-f'.GB_MAIL_FROM);
	if(!$ok) error_log('GregoBase: e-mail to '.$to.' could not be sent');
	return $ok;
}

// ---------------------------------------------------------------- forms of the account pages

function gb_form_errors($errors) {
	if(!$errors) return '';
	$out = '<div class="form-errors">';
	foreach((array)$errors as $e) $out .= '<p>'.h($e).'</p>';
	return $out."</div>\n";
}

function gb_form_message($m) {
	return $m > '' ? '<div class="form-message"><p>'.$m."</p></div>\n" : '';
}

?>
