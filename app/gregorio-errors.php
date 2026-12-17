<?php
// The scores where gregorio reports errors are a check of data quality now (include/quality.php)
header('Location: '.u('data-quality/gregorio'), true, 301);
exit;
