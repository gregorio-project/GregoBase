<?php
include('include/db.php');

$redirect = gb_safe_redirect_target($_GET['redirect_to'] ?? '');
if(preg_match('#(^|/)(account|logout)(\.php)?(\?|$)#', $redirect)) $redirect = u('scores');
// The token keeps other sites from logging visitors out
if($logged_in && csrf_check(array('gb_nonce' => $_GET['t'] ?? ''), 'logout')) {
	gb_session_destroy();
}
gb_redirect($redirect);
?>
