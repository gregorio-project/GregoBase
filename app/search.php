<?php
// Advanced search: criteria on the fields of the chants, combined with AND and OR (include/search.php)
include('include/db.php');
include('include/txt.php');
include('include/sources.php');
require_once('include/search.php');

$criteria = gb_search_criteria($_GET);
list($where, $params, $errors, $words) = gb_search_where($criteria);
$chants = array();
$total = null;
if($where !== null) list($chants, $total) = gb_search($where, $params);

// Two rows at least in the form
foreach(array('incipit', 'lyrics') as $i => $field) $criteria[$i] ??= array('op' => 'AND', 'open' => '', 'field' => $field, 'q' => '', 'close' => '');

$title = 'Advanced search';
include('include/header.php');
template('search', array('fields' => gb_search_fields(), 'criteria' => $criteria, 'errors' => $errors, 'words' => $words, 'chants' => $chants, 'total' => $total));
include('include/footer.php');
