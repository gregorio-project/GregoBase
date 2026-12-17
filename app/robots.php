<?php
/*
 * robots.txt. On a test instance, robots are asked to stay away: the X-Robots-Tag header of its
 * virtual host keeps it out of the search engines, but robots still visited every score, and each
 * score without an image there was put in the render queue (thousands of renderings).
 * A test instance: GB_TEST_INSTANCE in include/config.php, or else TEST=1 in the settings of the site
 * written by deploy/install.sh (/etc/gregobase/sites/<site>.conf).
 */
header('Content-Type: text/plain; charset=utf-8');
echo gb_robots_txt(gb_is_test_instance());
