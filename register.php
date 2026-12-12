<?php
include('include/db.php');
require_once('include/antibot.php');
require_once('include/readonly.php');

if($logged_in) gb_redirect('account.php');

const GB_REGISTER_LIFETIME = 48 * 3600;

$errors = array();
$message = '';
$f = array('login' => '', 'email' => '', 'display_name' => '');

// Registrations can be closed with define('GB_REGISTRATION', false); in include/config.php
$open = !GB_READONLY && (!defined('GB_REGISTRATION') || GB_REGISTRATION);

if($open && isset($_GET['key'])) {
	// Link of the confirmation e-mail: the account is created now
	$t = gb_token_use('register', (string)$_GET['key']);
	if(!$t) {
		$errors[] = 'This link is invalid or has expired (links are valid 48 hours). Please register again.';
	} elseif(gb_user_by('login', $t['data']['login']) || gb_user_by('email', $t['data']['email'])) {
		$errors[] = 'This username or e-mail address has been taken in the meantime. Please register again.';
	} else {
		$d = $t['data'];
		$stmt = $mysqli->prepare('INSERT INTO '.db('users').' (login, email, display_name, password_hash, role, active, created) VALUES (?, ?, ?, ?, \'contributor\', 1, ?)');
		$now = time();
		$stmt->bind_param('ssssi', $d['login'], $d['email'], $d['display_name'], $d['password_hash'], $now);
		if(!$stmt->execute()) sql_error('INSERT user');
		$stmt->close();
		gb_redirect('login.php?registered=1');
	}
} elseif($open && $_SERVER['REQUEST_METHOD'] === 'POST') {
	foreach($f as $k => $v) $f[$k] = trim((string)($_POST[$k] ?? ''));
	$f['email'] = mb_strtolower($f['email']);
	$password = (string)($_POST['password'] ?? '');
	if(!csrf_check($_POST, 'register')) {
		$errors[] = 'The form has expired. Please try again.';
	} elseif($e = antibot_check('register', $_POST)) {
		$errors[] = $e;
	} else {
		if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,39}$/', $f['login'])) {
			$errors[] = 'The username must have 3 to 40 characters: letters without accents, digits, dots, dashes or underscores.';
		} elseif(gb_user_by('login', $f['login'])) {
			$errors[] = 'This username is already taken.';
		}
		if(!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || strlen($f['email']) > 100) {
			$errors[] = 'Please give a valid e-mail address.';
		}
		if($f['display_name'] === '') $f['display_name'] = $f['login'];
		if(mb_strlen($f['display_name']) > 100) $errors[] = 'The display name is too long.';
		if($p = gb_password_problem($password, $f['login'])) $errors[] = $p;
		if($password !== (string)($_POST['password2'] ?? '')) $errors[] = 'The two passwords differ.';
		if(!$errors && (gb_throttled('register-ip', gb_client_ip(), 5, 3600) || gb_throttled('mail', $f['email'], 3, 86400))) {
			$errors[] = 'Too many registrations. Please try again later.';
		}
		if(!$errors) {
			gb_throttle_hit('register-ip', gb_client_ip());
			gb_throttle_hit('mail', $f['email']);
			// The address isn't confirmed yet: an existing account is told by e-mail, not on the page
			if($existing = gb_user_by('email', $f['email'])) {
				gb_mail($f['email'], 'GregoBase: you already have an account',
					"Someone (probably you) tried to register on GregoBase with this e-mail address,\n"
					."which already has an account (username: ".$existing['login'].").\n\n"
					."To log in: ".gb_base_url()."login.php\n"
					."If you forgot your password: ".gb_base_url()."lostpassword.php\n");
			} else {
				$key = gb_token_create('register', 0, GB_REGISTER_LIFETIME, array('login' => $f['login'], 'email' => $f['email'],
					'display_name' => $f['display_name'], 'password_hash' => gb_hash_password($password)));
				gb_mail($f['email'], 'GregoBase: confirm your registration',
					"Welcome to GregoBase!\n\n"
					."To activate your account \"".$f['login']."\", open this link within 48 hours:\n"
					.gb_base_url()."register.php?key=".$key."\n\n"
					."If you didn't register on GregoBase, ignore this e-mail: no account will be created.\n");
			}
			$message = 'Almost done: we sent an e-mail to <b>'.h($f['email']).'</b>. Open the link it contains within 48 hours to activate your account.';
		}
	}
}

$title = 'Register';
include('include/header.php');
echo '<div class="page account-form">'."\n<h2>$title</h2>\n";
echo gb_form_errors($errors);
if(!$open) {
	echo "<p>Registration is currently closed.</p>\n";
} elseif($message) {
	echo gb_form_message($message);
} elseif(!isset($_GET['key'])) {
	echo '<p>With an account, you can add and edit scores, proofread them and report problems. Your display name is shown next to your changes.</p>
<form action="register.php" method="post">'.csrf_field('register').'
<p><label for="login">Username</label><br /><input type="text" name="login" id="login" value="'.h($f['login']).'" autocomplete="username" required="required" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{2,39}" /></p>
<p><label for="email">E-mail address</label><br /><input type="email" name="email" id="email" value="'.h($f['email']).'" autocomplete="email" required="required" maxlength="100" /></p>
<p><label for="display_name">Display name</label> <span class="version">(shown next to your changes; defaults to the username)</span><br /><input type="text" name="display_name" id="display_name" value="'.h($f['display_name']).'" autocomplete="name" maxlength="100" /></p>
<p><label for="password">Password</label> <span class="version">(at least '.GB_PASSWORD_MIN_LENGTH.' characters)</span><br /><input type="password" name="password" id="password" autocomplete="new-password" required="required" minlength="'.GB_PASSWORD_MIN_LENGTH.'" /></p>
<p><label for="password2">Password again</label><br /><input type="password" name="password2" id="password2" autocomplete="new-password" required="required" /></p>
'.antibot_fields('register').'
<p><input type="submit" value="Register" /></p>
</form>
<p>See the <a href="page.php?p=privacy">privacy policy</a>. Already registered? <a href="login.php">Log in</a>.</p>
';
}
echo "</div>\n";
include('include/footer.php');
?>
