<?php
// All the tags, by initial letter, with their number of chants
include('include/db.php');
require_once('include/tags.php');

$title = 'Tags';
$groups = gb_tags_by_letter(gb_tags_with_counts());
$count = array_sum(array_map('count', $groups));

include('include/header.php');
template('tags', compact('groups', 'count'));
include('include/footer.php');
