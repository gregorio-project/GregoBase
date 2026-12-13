<?php
/*
 * Database access: PDO with prepared statements. Values never go into the SQL text:
 * they are passed as parameters (? or :name), e.g.
 *   db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [$id])
 * Values are fetched as strings, as they were with mysqli, so that comparisons with
 * the form fields keep working.
 */

// SQL errors: details in the server's error log (or on the page with GB_DEBUG), not shown to visitors
function sql_error($sql, $e = null) {
	$msg = $e ? $e->getMessage() : '';
	error_log('GregoBase SQL error: '.$msg.' in: '.$sql);
	if(defined('GB_DEBUG') && GB_DEBUG) {
		die('Erreur SQL !<br />'.htmlspecialchars($sql).'<br />'.htmlspecialchars($msg));
	}
	if(!headers_sent()) http_response_code(500);
	die('Erreur SQL !');
}

function db_connect($host, $user, $password, $database) {
	return new PDO('mysql:host='.$host.';dbname='.$database.';charset=utf8mb4', $user, $password, array(
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_STRINGIFY_FETCHES => true,
	));
}

// Runs a query with its parameters; integers are bound as such (LIMIT ?, ?)
function db_query($sql, $params = array()) {
	global $pdo;
	try {
		$stmt = $pdo->prepare($sql);
		$list = array_is_list($params);
		foreach($params as $k => $v) {
			$stmt->bindValue($list ? $k + 1 : ':'.ltrim($k, ':'), $v, is_int($v) ? PDO::PARAM_INT : (is_null($v) ? PDO::PARAM_NULL : PDO::PARAM_STR));
		}
		$stmt->execute();
		return $stmt;
	} catch(PDOException $e) {
		sql_error($sql, $e);
	}
}

// All the rows, as associative arrays
function db_all($sql, $params = array()) {
	return db_query($sql, $params)->fetchAll();
}

// The first row, or null
function db_row($sql, $params = array()) {
	$r = db_query($sql, $params)->fetch();
	return $r === false ? null : $r;
}

// The first column of the first row, or null
function db_value($sql, $params = array()) {
	$r = db_query($sql, $params)->fetchColumn();
	return $r === false ? null : $r;
}

// The first column of all the rows
function db_column($sql, $params = array()) {
	return db_query($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
}

// INSERT, UPDATE, DELETE: number of rows changed
function db_exec($sql, $params = array()) {
	return db_query($sql, $params)->rowCount();
}

function db_insert_id() {
	global $pdo;
	return (int)$pdo->lastInsertId();
}

// "?, ?, ?" for an IN (...) of count($values) values
function db_placeholders($values) {
	return implode(', ', array_fill(0, max(1, count($values)), '?'));
}

// Name of a table: db('chants') is gregobase_chants
const GB_DB_PREFIX = 'gregobase_';
function db($s) {
	return GB_DB_PREFIX.$s;
}
