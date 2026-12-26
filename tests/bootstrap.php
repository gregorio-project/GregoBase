<?php
/*
 * Bootstrap of the PHPUnit tests (composer install, then vendor/bin/phpunit).
 * The tests only load the files that work without a database: include/db.php (connection) isn't loaded.
 */

// PHPUnit loads this file inside a function: make the globals of the included files global
global $txt, $days, $hours, $GB_GABC_OPTIONS;

require_once __DIR__.'/../include/database.php';
require_once __DIR__.'/../include/functions.php';
require_once __DIR__.'/../include/txt.php';
require_once __DIR__.'/../include/gabc.php';
require_once __DIR__.'/../include/auth.php';
require_once __DIR__.'/../include/template.php';
require_once __DIR__.'/../include/render_queue.php';
require_once __DIR__.'/../include/render.php';
require_once __DIR__.'/../include/router.php';
require_once __DIR__.'/../include/tags.php';
require_once __DIR__.'/../include/gabc_music.php';
require_once __DIR__.'/../include/sources_edit.php';
require_once __DIR__.'/../include/pages.php';
require_once __DIR__.'/../include/source_pdf.php';
require_once __DIR__.'/../include/quality.php';
require_once __DIR__.'/../include/search.php';
