<?php
/*
 * Addresses of the site. index.php is the single entry point: Apache sends it every request that
 * isn't an existing file (.htaccess), it finds the page in GB_ROUTES and runs its script in app/.
 *
 *   /chant/132            app/chant.php with $_GET['id'] = 132
 *   /chant/132/edit       ...
 *
 * The former addresses (chant.php?id=132...) are redirected (301) to the new ones (gb_legacy_url).
 * Links are written with u(): u('chant/132') gives the path from the root of the site.
 */

require_once(__DIR__.'/pages.php');

// Pattern of the path (without the leading /) => script in app/, names of the captured parameters
const GB_ROUTES = array(
	'' => array('home'),
	'scores' => array('scores'),
	'search' => array('search'),
	'chant/new' => array('chant_edit'),
	'chant/(\d+)' => array('chant', 'id'),
	'chant/(\d+)/edit' => array('chant_edit', 'id'),
	'chant/(\d+)/editorial' => array('chant_editorial', 'id'),
	'chant/(\d+)/image' => array('chant_img', 'id'),
	'chant/(\d+)/render-status' => array('chant_render_status', 'id'),
	'chant/(\d+)/(gabc|pdf|svg|eps|png)' => array('download', 'id', 'format'),
	'chant/(\d+)/history/(\d+)/(\d+)' => array('history', 'id', 'time', 'user'),
	'incipit(?:/([^/]+))?' => array('incipit', 'letter'),
	'usage/([a-z]+)' => array('usage', 'id'),
	'tag/(\d+)' => array('tag', 'id'),
	'tags' => array('tags'),
	'(tags|versions)/suggestions' => array('suggestions', 'of'),
	'source/(\d+|none)' => array('source', 'id'),
	'source/new' => array('source_edit'),
	'source/(\d+)/edit' => array('source_edit', 'id'),
	'source/(\d+)/import' => array('source_import', 'id'),
	'language/([a-z]{2,3})' => array('language', 'code'),
	'updates' => array('updates'),
	'feed' => array('feed'),
	'robots\.txt' => array('robots'),
	'booklets' => array('booklets'),
	'feature/(mgabc|nabc|euouae)' => array('feature', 'f'),
	'missing' => array('missing'),
	'pleasefix' => array('pleasefix'),
	'proposals' => array('proposals'),
	'upload' => array('upload'),
	'batch/(\d+)' => array('batch', 'id'),
	'gregorio-errors' => array('gregorio-errors'), // moved to data-quality/gregorio
	'data-quality(?:/([a-z0-9-]+))?' => array('quality', 'check'),
	'downloads' => array('downloads'),
	'login' => array('login'),
	'logout' => array('logout'),
	'register' => array('register'),
	'lost-password' => array('lostpassword'),
	'account' => array('account'),
	'admin/accounts' => array('admin_accounts'),
	'(participate|about|gabc|privacy|roles)' => array('page', 'p'),
);

// Path from the root of the site for a page, e.g. u('chant/132', array('v' => 2)) => /chant/132?v=2
function u($path = '', $query = array()) {
	$query = array_filter($query, function($v) { return $v !== null; });
	return gb_base_path().ltrim($path, '/').($query ? '?'.http_build_query($query) : '');
}

// The page of a path: array(script, parameters), or null
function gb_route($path) {
	$path = trim($path, '/');
	if(isset(GB_MOVED_PAGES[$path])) return array('moved', array('to' => GB_MOVED_PAGES[$path][0]));
	foreach(GB_ROUTES as $pattern => $route) {
		if(preg_match('#^'.$pattern.'$#', $path, $m)) {
			$params = array();
			foreach(array_slice($route, 1) as $i => $name) {
				$params[$name] = rawurldecode($m[$i + 1] ?? '');
			}
			return array($route[0], $params);
		}
	}
	return null;
}

// New address of a former one (script name without .php, its query parameters), or null
function gb_legacy_url($script, $get) {
	$id = isset($get['id']) ? (string)$get['id'] : '';
	$rest = $get;
	unset($rest['id']);
	switch($script) {
		case 'index':
			return null; // handled by app/home.php (former WordPress addresses)
		case 'chant':
			return ctype_digit($id) ? u('chant/'.$id, $rest) : u('scores');
		case 'chant_edit':
			return ctype_digit($id) && $id !== '0' ? u('chant/'.$id.'/edit', $rest) : u('chant/new', $rest);
		case 'chant_img':
			return ctype_digit($id) ? u('chant/'.$id.'/image', $rest) : null;
		case 'download':
			$format = (string)($get['format'] ?? '');
			unset($rest['format']);
			return ctype_digit($id) && in_array($format, array('gabc', 'pdf', 'svg', 'eps', 'png'), true) ? u('chant/'.$id.'/'.$format, $rest) : null;
		case 'history':
			$c = explode('|', (string)($get['changeset'] ?? ''));
			return count($c) == 3 ? u('chant/'.intval($c[1]).'/history/'.intval($c[0]).'/'.intval($c[2])) : null;
		case 'incipit':
			$letter = (string)($get['letter'] ?? '');
			unset($rest['letter']);
			return u($letter === '' ? 'incipit' : 'incipit/'.rawurlencode($letter), $rest);
		case 'usage':
		case 'tag':
		case 'source':
			return $id !== '' ? u($script.'/'.rawurlencode($id), $rest) : u('scores');
		case 'page':
			$p = (string)($get['p'] ?? '');
			if(isset(GB_MOVED_PAGES[$p])) return u(GB_MOVED_PAGES[$p][0]);
			return $p === 'news' ? u() : (array_key_exists($p, GB_PAGES) ? u($p) : null);
		case 'mgabc': case 'nabc': case 'euouae':
			return u('feature/'.$script, $get);
		case 'lostpassword':
			return u('lost-password', $get);
		case 'wp-login':
			$action = $get['action'] ?? '';
			if($action === 'register') return u('register');
			if($action === 'logout') return u('scores');
			if($action === 'lostpassword' || $action === 'rp' || $action === 'resetpass') return u('lost-password');
			return u('login', isset($get['redirect_to']) ? array('redirect_to' => $get['redirect_to']) : array());
		case 'gregorio-errors':
			return u('data-quality/gregorio', $get);
		case 'scores': case 'updates': case 'feed': case 'booklets': case 'missing': case 'pleasefix':
		case 'downloads': case 'login': case 'logout': case 'register': case 'account':
			return u($script, $get);
	}
	return null;
}

// Test instance (robots.txt): GB_TEST_INSTANCE in include/config.php, or else TEST=1 in the settings
// of the site (deploy/install.sh), the site being the name of the directory above public/
function gb_is_test_instance() {
	if(is_file(dirname(__DIR__).'/include/config.php')) include_once(dirname(__DIR__).'/include/config.php');
	if(defined('GB_TEST_INSTANCE')) return (bool)GB_TEST_INSTANCE;
	$site = basename(dirname(dirname(__DIR__)));
	foreach(array('/etc/gregobase/sites/'.$site.'.conf', dirname(dirname(__DIR__)).'/.gregobase-install') as $f) {
		$conf = @file_get_contents($f);
		if($conf !== false) return (bool)preg_match('/^TEST=1$/m', $conf);
	}
	return false;
}

// Text of robots.txt
function gb_robots_txt($test) {
	return $test ? "# Test instance of GregoBase: the real site is https://gregobase.net\nUser-agent: *\nDisallow: /\n"
		: "User-agent: *\nDisallow:\n";
}
