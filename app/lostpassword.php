<?php
include('include/db.php');
require_once('include/antibot.php');

const GB_RESET_LIFETIME = 3600;

$errors = array();
$message = '';
$key = (string)($_REQUEST['key'] ?? '');

if($key !== '') {
	// Link of the e-mail: choose a new password
	$t = gb_token_find('reset', $key);
	$u = $t ? gb_user_by('id', (int)$t['user_id']) : null;
	if(!$u || !$u['active']) {
		$errors[] = 'This link is invalid or has expired (links are valid one hour). Please ask for a new one.';
		$key = '';
	} elseif($_SERVER['REQUEST_METHOD'] === 'POST') {
		$password = (string)($_POST['password'] ?? '');
		if(!csrf_check($_POST, 'reset')) {
			$errors[] = 'The form has expired. Please try again.';
		} elseif($p = gb_password_problem($password, $u['login'])) {
			$errors[] = $p;
		} elseif($password !== (string)($_POST['password2'] ?? '')) {
			$errors[] = 'The two passwords differ.';
		} elseif(gb_token_use('reset', $key)) {
			$u['password_hash'] = gb_set_password((int)$u['id'], $password);
			// All the reset links of the account are now useless
			db_exec('DELETE FROM '.db('tokens').' WHERE purpose = \'reset\' AND user_id = ?', [(int)$u['id']]);
			gb_login_user($u, false);
			gb_redirect(u('account', array('reset' => 1)));
		} else {
			$errors[] = 'This link has already been used. Please ask for a new one.';
			$key = '';
		}
	}
} elseif($_SERVER['REQUEST_METHOD'] === 'POST') {
	$login = trim((string)($_POST['user_login'] ?? ''));
	if(!csrf_check($_POST, 'lostpassword')) {
		$errors[] = 'The form has expired. Please try again.';
	} elseif($e = antibot_check('lostpassword', $_POST)) {
		$errors[] = $e;
	} elseif(!gb_mail_configured()) {
		// shown below. Checked before looking up the account; a failure of sendmail itself is only
		// logged (include/auth.php): telling it would reveal that the account exists.
	} elseif($login === '') {
		$errors[] = 'Please give your username or e-mail address.';
	} elseif(gb_throttled('reset-ip', gb_client_ip(), 10, 3600)) {
		$errors[] = 'Too many requests. Please try again later.';
	} else {
		gb_throttle_hit('reset-ip', gb_client_ip());
		$u = gb_user_by(str_contains($login, '@') ? 'email' : 'login', $login);
		if($u && $u['active'] && !gb_throttled('mail', mb_strtolower($u['email']), 3, 86400)) {
			gb_throttle_hit('mail', mb_strtolower($u['email']));
			$k = gb_token_create('reset', (int)$u['id'], GB_RESET_LIFETIME);
			gb_mail($u['email'], 'GregoBase: password reset',
				"Someone (probably you) asked to reset the password of the GregoBase account \"".$u['login']."\".\n\n"
				."To choose a new password, open this link within one hour:\n"
				.gb_base_url()."lost-password?key=".$k."\n\n"
				."If you didn't ask for it, ignore this e-mail: your password stays the same.\n");
		}
		// Same answer whether the account exists or not
		$message = 'If this account exists, an e-mail has been sent to its address with a link to choose a new password. The link is valid one hour.';
	}
}

if($key === '' && !gb_mail_configured()) $errors[] = GB_MAIL_UNAVAILABLE;

$title = 'Lost password';
include('include/header.php');
echo '<div class="page account-form">'."\n<h2>$title</h2>\n";
echo gb_form_errors($errors);
if($message) {
	echo gb_form_message($message);
} elseif($key !== '') {
	echo '<form action="'.u('lost-password').'" method="post">'.csrf_field('reset').'<input type="hidden" name="key" value="'.h($key).'" />
<p>Account: <b>'.h($u['login']).'</b></p>
<input type="text" name="username" value="'.h($u['login']).'" autocomplete="username" hidden="hidden" />
<p><label for="password">New password</label> <span class="version">(at least '.GB_PASSWORD_MIN_LENGTH.' characters)</span><br /><input type="password" name="password" id="password" autocomplete="new-password" required="required" minlength="'.GB_PASSWORD_MIN_LENGTH.'" autofocus="autofocus" /></p>
<p><label for="password2">New password again</label><br /><input type="password" name="password2" id="password2" autocomplete="new-password" required="required" /></p>
<p><input type="submit" value="Change the password" /></p>
</form>
';
} elseif(gb_mail_configured()) {
	echo '<p>Give your username or e-mail address: you will receive a link to choose a new password.</p>
<form action="'.u('lost-password').'" method="post">'.csrf_field('lostpassword').'
<p><label for="user_login">Username or e-mail address</label><br /><input type="text" name="user_login" id="user_login" autocomplete="username" required="required" autofocus="autofocus" /></p>
'.antibot_fields('lostpassword').'
<p><input type="submit" value="Get a new password" /></p>
</form>
<p><a href="'.u('login').'">Log in</a> · <a href="'.u('register').'">Register</a></p>
';
}
echo "</div>\n";
include('include/footer.php');
?>
