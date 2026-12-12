<?php
// Former WordPress login page: links to it still exist (bookmarks, forum, other sites)
$action = (string)($_GET['action'] ?? '');
$target = array('register' => 'register.php', 'lostpassword' => 'lostpassword.php', 'rp' => 'lostpassword.php',
	'resetpass' => 'lostpassword.php', 'logout' => 'scores.php')[$action] ?? 'login.php';
if($target == 'login.php' && isset($_GET['redirect_to'])) $target .= '?redirect_to='.urlencode((string)$_GET['redirect_to']);
header('Location: '.$target, true, 301);
?>
