<?php
// Templates: plain PHP files in templates/, that only turn prepared data into HTML.
// The page script reads the database and prepares the variables, the template writes the page.
// In a template, every value is written with h() unless it is HTML made on purpose (*_html variables).
require_once(__DIR__.'/functions.php');

const GB_TEMPLATES = __DIR__.'/../templates/';

// Writes templates/<name>.php with the given variables
function template($name, $vars = array()) {
	if(!preg_match('/^[a-z0-9_\/-]+$/', $name)) {
		throw new InvalidArgumentException('Bad template name '.$name);
	}
	(function() {
		extract(func_get_arg(1), EXTR_SKIP);
		include GB_TEMPLATES.func_get_arg(0).'.php';
	})($name, $vars);
}

// Same, but returns the HTML
function template_html($name, $vars = array()) {
	ob_start();
	try {
		template($name, $vars);
	} finally {
		$html = ob_get_clean();
	}
	return $html;
}

// ' selected="selected"' when the two values are equal
function selected($a, $b) {
	return (string)$a === (string)$b ? ' selected="selected"' : '';
}

// Added to the URLs of style.css and gregobase.js, so that browsers fetch them again after an update
function gb_asset_version() {
	$root = dirname(__DIR__);
	return (string)max(@filemtime($root.'/style.css') ?: 0, @filemtime($root.'/gregobase.js') ?: 0);
}
