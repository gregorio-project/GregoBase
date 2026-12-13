<?php
/*
 * Connection to the database. In its own file because deploy/migrate.php and deploy/adduser.php
 * also run from root's copy of deploy/ alone (/var/lib/gregobase/run/<site>/deploy, see update.sh),
 * where include/ only holds a generated config.php.
 */
function db_connect($host, $user, $password, $database) {
	return new PDO('mysql:host='.$host.';dbname='.$database.';charset=utf8mb4', $user, $password, array(
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_STRINGIFY_FETCHES => true,
	));
}
