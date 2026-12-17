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

// Page images of the sources from a PDF (see "Sources" in README.md)
// define('GB_UPLOAD_DIR', '/path/outside/the/site/uploads'); // default: GB_TEX_TMPDIR/gregobase-uploads
// define('GB_PDF_MAX_MB', 1024);                             // largest PDF accepted

// Other optional settings
// define('GB_READONLY', true);                  // see include/readonly.php
// define('GREGORIO_CURRENT_VERSION', '6.2.0');  // see include/gregorio.php
// define('GB_SITE_NOTICE', 'This is a test instance.'); // banner on every page
// define('GB_TEST_INSTANCE', true); // robots.txt asks robots to stay away (default: TEST=1 in /etc/gregobase/sites/<site>.conf)

// Accounts (include/auth.php)
// define('GB_MAIL_FROM', 'noreply@example.org');   // sender of the registration and password e-mails
// define('GB_CONTACT_EMAIL', 'contact@example.org'); // shown in the privacy policy (default: the forum)
// define('GB_REGISTRATION', false);                 // close the registrations
// define('GB_BASE_URL', 'https://gregobase.example.org/'); // for the links in e-mails (default: from the request)
// define('GB_SESSION_PATH', '/path/to/sessions');   // default: $HOME/sessions if it exists
// define('GB_DEBUG', true);                         // show SQL errors on the page

// Write API (include/api_write.php, docs/api-agents.md)
// define('GB_API_WRITE', false);           // close the writes through the API (tokens can still read)
// define('GB_API_AGENT_MODE', 'humans');   // AI agents: 'humans' (they can't write), 'proposals' (reviewed by people), 'direct'
