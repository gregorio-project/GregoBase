<?php
include('include/db.php');
require_once('include/gabc.php');

const GB_EMAIL_CHANGE_LIFETIME = 48 * 3600;

$errors = array();
$message = '';

// Link of the e-mail sent to a new address (works even when logged out)
if(isset($_GET['confirm_email'])) {
	$t = gb_token_use('email', (string)$_GET['confirm_email']);
	if(!$t) {
		$errors[] = 'This link is invalid or has expired. Please ask again for the change of address.';
	} elseif(gb_user_by('email', $t['data']['email'])) {
		$errors[] = 'This e-mail address is already used by another account.';
	} else {
		db_exec('UPDATE '.db('users').' SET email = ? WHERE id = ?', [(string)$t['data']['email'], (int)$t['user_id']]);
		if($logged_in && $current_user->ID == $t['user_id']) $current_user->email = $t['data']['email'];
		$message = 'Your e-mail address is now <b>'.h($t['data']['email']).'</b>.';
	}
}

if(!$logged_in) {
	if($errors || $message) {
		$title = 'Account';
		include('include/header.php');
		echo '<div class="page account-form">'."\n<h2>$title</h2>\n".gb_form_errors($errors).gb_form_message($message)."</div>\n";
		include('include/footer.php');
		exit;
	}
	gb_redirect(u('login', array('redirect_to' => u('account'))));
}

$u = gb_user_by('id', $current_user->ID);
if(isset($_GET['reset'])) $message = 'Your password has been changed.';

if($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = (string)($_POST['action'] ?? '');
	if(!csrf_check($_POST, 'account-'.$action)) {
		$errors[] = 'The form has expired. Please try again.';
	} elseif($action === 'profile') {
		$name = trim((string)($_POST['display_name'] ?? ''));
		if($name === '') $name = $u['login'];
		if(mb_strlen($name) > 100) {
			$errors[] = 'The display name is too long.';
		} else {
			db_exec('UPDATE '.db('users').' SET display_name = ? WHERE id = ?', [$name, (int)$u['id']]);
			$u['display_name'] = $current_user->display_name = $name;
			$message = 'Your display name has been changed.';
		}
	} elseif($action === 'downloads') {
		$options = gb_parse_gabc_options($_POST['options'] ?? array());
		if($options === false) {
			$errors[] = 'Unknown or incompatible options.';
		} else {
			$u['gabc_options'] = implode(',', $options);
			db_exec('UPDATE '.db('users').' SET gabc_options = ? WHERE id = ?', [$u['gabc_options'], (int)$u['id']]);
			$message = $options ? 'Your GABC download options have been saved.' : 'The GABC download options are back to “as is”.';
		}
	} elseif(!gb_check_password((string)($_POST['current_password'] ?? ''), $u['password_hash'])) {
		$errors[] = 'Your current password is wrong.';
	} elseif($action === 'password') {
		$password = (string)($_POST['password'] ?? '');
		if($p = gb_password_problem($password, $u['login'])) {
			$errors[] = $p;
		} elseif($password !== (string)($_POST['password2'] ?? '')) {
			$errors[] = 'The two passwords differ.';
		} else {
			$u['password_hash'] = gb_set_password((int)$u['id'], $password);
			gb_login_user($u, false); // keeps this session, closes the other ones
			$message = 'Your password has been changed.';
		}
	} elseif($action === 'email') {
		$email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
		if(!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
			$errors[] = 'Please give a valid e-mail address.';
		} elseif($email === mb_strtolower($u['email'])) {
			$errors[] = 'This is already your address.';
		} elseif(!gb_mail_configured()) {
			$errors[] = GB_MAIL_UNAVAILABLE;
		} elseif(gb_throttled('mail', $email, 3, 86400)) {
			$errors[] = 'Too many e-mails sent to this address. Please try again tomorrow.';
		} else {
			gb_throttle_hit('mail', $email);
			$sent = true;
			if(!gb_user_by('email', $email)) {
				$k = gb_token_create('email', (int)$u['id'], GB_EMAIL_CHANGE_LIFETIME, array('email' => $email));
				$sent = gb_mail($email, 'GregoBase: confirm your new e-mail address',
					"To use this address for the GregoBase account \"".$u['login']."\", open this link within 48 hours:\n"
					.gb_base_url()."account?confirm_email=".$k."\n\n"
					."If you didn't ask for it, ignore this e-mail.\n");
			}
			if(!$sent) $errors[] = GB_MAIL_UNAVAILABLE;
			else $message = 'An e-mail has been sent to <b>'.h($email).'</b>: open the link it contains to confirm the new address.';
		}
	}
}

$title = 'Account';
include('include/header.php');
echo '<div class="page account-form">'."\n<h2>$title</h2>\n";
echo gb_form_errors($errors).gb_form_message($message);
echo '<p>Username: <b>'.h($u['login']).'</b> · Registered: '.($u['created'] ? date('F j, Y', $u['created']) : '?')
	.' · <a href="'.h(u('updates', array('user' => (int)$u['id'], 'days' => 365))).'">My changes this year</a></p>
<p>Role: <a href="'.u('roles').'">'.h(GB_ROLES[$u['role']] ?? $u['role']).'</a>'.(gb_can($current_user, 'accounts') ? ' · <a href="'.u('admin/accounts').'">Accounts</a>' : '').'</p>

<h3>Display name</h3>
<form action="'.u('account').'" method="post">'.csrf_field('account-profile').'<input type="hidden" name="action" value="profile" />
<p><label for="display_name">Shown next to your changes</label><br /><input type="text" name="display_name" id="display_name" value="'.h($u['display_name']).'" maxlength="100" /> <input type="submit" value="Save" /></p>
</form>

<h3 id="gabc-options">GABC download options</h3>
<form action="'.u('account').'" method="post">'.csrf_field('account-downloads').'<input type="hidden" name="action" value="downloads" />
<p>Preselected in the “GABC with options” form of the chant pages. The spelling options only apply to the chants in Latin.</p>
<p>'.gb_gabc_options_selects(gb_user_gabc_options($u)).'</p>
<p><input type="submit" value="Save" /></p>
</form>

<h3>E-mail address</h3>
<form action="'.u('account').'" method="post">'.csrf_field('account-email').'<input type="hidden" name="action" value="email" />
<p>Current address: <b>'.h($u['email']).'</b></p>
<p><label for="email">New address</label><br /><input type="email" name="email" id="email" maxlength="100" required="required" autocomplete="email" /></p>
<p><label for="pw_email">Current password</label><br /><input type="password" name="current_password" id="pw_email" required="required" autocomplete="current-password" /></p>
<p><input type="submit" value="Change the address" /></p>
</form>

<h3>Password</h3>
<form action="'.u('account').'" method="post">'.csrf_field('account-password').'<input type="hidden" name="action" value="password" />
<input type="text" name="username" value="'.h($u['login']).'" autocomplete="username" hidden="hidden" />
<p><label for="pw_current">Current password</label><br /><input type="password" name="current_password" id="pw_current" required="required" autocomplete="current-password" /></p>
<p><label for="password">New password</label> <span class="version">(at least '.GB_PASSWORD_MIN_LENGTH.' characters)</span><br /><input type="password" name="password" id="password" required="required" minlength="'.GB_PASSWORD_MIN_LENGTH.'" autocomplete="new-password" /></p>
<p><label for="password2">New password again</label><br /><input type="password" name="password2" id="password2" required="required" autocomplete="new-password" /></p>
<p><input type="submit" value="Change the password" /></p>
</form>
<p>To delete your account, see the <a href="'.u('privacy').'">privacy policy</a>.</p>
</div>
';
include('include/footer.php');
?>
