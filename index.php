<?php
/*
 * Single entry point of the site: every address that isn't a file (.htaccess) comes here.
 * The page is found in GB_ROUTES (include/router.php) and its script in app/ is run, with the
 * parameters of the path in $_GET. The former addresses (chant.php?id=132...) are redirected.
 *
 * Development server: php -S localhost:8000 index.php
 */

// php -S: existing files (style, images, scores...) are served as they are
if(PHP_SAPI === 'cli-server') {
	$f = __DIR__.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
	if(is_file($f) && !preg_match('#\.php$#', $f)) return false;
	if(preg_match('#^/api(/|$)#', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
		$_SERVER['SCRIPT_NAME'] = '/api/index.php';
		chdir(__DIR__.'/api');
		require __DIR__.'/api/index.php';
		return true;
	}
	$_SERVER['SCRIPT_NAME'] = '/index.php';
}

chdir(__DIR__);
require_once('include/router.php');
require_once('include/auth.php');

$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$base = gb_base_path();
if(strpos($path, $base) === 0) $path = substr($path, strlen($base));

// Former addresses: chant.php?id=132 => /chant/132
if(preg_match('#^([a-z_-]+)\.php$#', $path, $m) && $m[1] !== 'index') {
	$target = gb_legacy_url($m[1], $_GET);
	if($target === null) {
		$route = null;
	} else {
		header('Location: '.$target, true, 301);
		exit;
	}
} elseif($path === 'index.php') {
	$route = array('home', array());
} else {
	$route = gb_route($path);
}

if($route === null) {
	http_response_code(404);
	$route = array('page', array('p' => '404'));
}
// Parameters of the path, for the scripts that read them from $_GET
$_GET = $route[1] + $_GET;
unset($m, $base);
$GB_SCRIPT = $route[0];
require __DIR__.'/app/'.$route[0].'.php';
