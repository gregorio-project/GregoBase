<?php
include('include/db.php');

$redirect = gb_safe_redirect_target($_REQUEST['redirect_to'] ?? '');
if(preg_match('#(^|/)(login|logout|register|lostpassword|lost-password|wp-login)(\.php)?(\?|$)#', $redirect)) $redirect = u('scores');

if($logged_in) gb_redirect($redirect);

$errors = array();
$login = '';
if($_SERVER['REQUEST_METHOD'] === 'POST') {
	$login = trim((string)($_POST['log'] ?? ''));
	if(!csrf_check($_POST, 'login')) {
		$errors[] = 'The form has expired. Please try again.';
	} else {
		$u = gb_authenticate($login, (string)($_POST['pwd'] ?? ''));
		if(is_array($u)) {
			gb_login_user($u, !empty($_POST['rememberme']));
			gb_redirect($redirect);
		}
		$errors[] = $u;
	}
}

$title = 'Login';
include('include/header.php');
echo '<div class="page account-form">'."\n<h2>$title</h2>\n";
if(isset($_GET['registered'])) echo gb_form_message('Your account is ready: you can log in.');
if(isset($_GET['reset'])) echo gb_form_message('Your password has been changed.');
echo gb_form_errors($errors);
echo '<form action="'.u('login').'" method="post">'.csrf_field('login')
	.'<input type="hidden" name="redirect_to" value="'.h($redirect).'" />
<p><label for="log">Username or e-mail address</label><br /><input type="text" name="log" id="log" value="'.h($login).'" autocomplete="username" required="required" autofocus="autofocus" /></p>
<p><label for="pwd">Password</label><br /><input type="password" name="pwd" id="pwd" autocomplete="current-password" required="required" /></p>
<p><label><input type="checkbox" name="rememberme" value="1" checked="checked" /> Remember me</label></p>
<p><input type="submit" value="Log in" /></p>
</form>
<p><a href="'.u('register').'">Register</a> · <a href="'.u('lost-password').'">Lost your password?</a></p>
</div>
';
include('include/footer.php');
?>
