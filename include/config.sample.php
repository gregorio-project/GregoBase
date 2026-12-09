<?php
/*
 * Local settings of a GregoBase installation.
 *
 * Copy this file to include/config.php and fill it in. config.php is ignored by git,
 * so that the site can be updated with `git pull` without losing these settings.
 */

// Database connection
define('HOST', 'localhost'); // The host you want to connect to.
define('USER', '');          // The database username.
define('PASSWORD', '');      // The database password.
define('DATABASE', '');      // The database name.

// Score rendering (see "Security of score rendering" in README.md)
// define('GB_TEX_TMPDIR', '/path/outside/the/site/tmp');
// define('GB_TEX_WRAPPER', 'bwrap ...');

// Other optional settings
// define('GB_READONLY', true);                  // see include/readonly.php
// define('GREGORIO_CURRENT_VERSION', '6.2.0');  // see include/gregorio.php
// define('GB_SITE_NOTICE', 'This is a test instance.'); // banner on every page
