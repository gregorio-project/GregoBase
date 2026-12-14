<?php
// The chants in a language (one of the languages of a bilingual chant)
include('include/db.php');
require_once('include/language.php');

$mode = $_GET['mode'] ?? '';
$code = (string)($_GET['code'] ?? '');
if(!array_key_exists($code, GB_LANGUAGES)) {
	http_response_code(404);
	$title = 'Page not found';
	include('include/header.php');
	echo '<h2>'.$title."</h2>\n<p><a href=\"".u('scores')."\">Scores</a></p>\n";
	include('include/footer.php');
	exit;
}

$title = 'Language - '.gb_language_name($code);

include('include/header.php');
echo '<h2>'.h($title)."</h2>\n";
print_mode_filter($mode, array());

$params = array($code);
$where = mode_where_clause($mode, $params);
$chants = db_all('SELECT * FROM '.db('chants').' WHERE `duplicateof` IS NULL AND FIND_IN_SET(?, `language`)'.$where, $params);
usort($chants, 'custom_cmp');

echo "<ul class=\"incipit\">\n";
foreach($chants as $c) {
	$incipit = $c['incipit'] ? format_incipit($c['incipit']) : '░░'.$c['id'].'░░';
	echo '<li class="usage-marker '.h($c['office-part']).'">';
	if($c['gabc'] > '') {
		echo '<a href="'.u('chant/'.$c['id']).'">'.$incipit.'</a>';
	} else {
		echo '<span class="todo">'.$incipit.'</span>';
	}
	$other = array_diff(gb_chant_languages($c), array($code));
	if($other) echo ' <span class="version">(with '.h(gb_languages_label($other)).')</span>';
	if($c['version'] > '') echo ' <span class="version">('.h($c['version']).')</span>';
	echo "</li>\n";
}
echo "</ul>\n";

include('include/footer.php');
