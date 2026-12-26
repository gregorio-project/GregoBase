<?php
require_once(__DIR__.'/language.php');
require_once(__DIR__.'/first_word.php');
// HTML-escape a value coming from the database or the request
function h($s) {
	return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Address of the external facsimile of the page $i of a source (its `urls`: [start, [one part per page], end]),
// or null: no `urls`, an empty part (no link for that page), or not an http(s) address
function gb_source_page_url($urls, $i) {
	if(!is_array($urls) || !isset($urls[1][$i]) || (string)$urls[1][$i] === '') return null;
	$url = $urls[0].$urls[1][$i].($urls[2] ?? '');
	return preg_match('#^https?://[^\s"<>]+$#', $url) ? $url : null;
}

// Pages of source images shown together on source/<id>?images=1
const GB_SOURCE_IMAGES_PER_PAGE = 25;

// Address of the page $i of a source among its images, in context (issue #95)
function gb_source_images_url($source, $i) {
	return u('source/'.$source, array('images' => 1, 'index' => intdiv((int)$i, GB_SOURCE_IMAGES_PER_PAGE))).'#page_'.(int)$i;
}

// Chants shown on the page $i of a source (issue #95): $pages are its page labels, $chants the chants of each
// label (array(chant_id, sequence, extent), in sequence order). The chants begun on an earlier page and still
// running come first, then those that begin here. Each one: array('id', 'sequence', 'extent', 'part' => which of
// its pages this one is (1: it begins here), 'continued' => begun on an earlier page, 'continues' => goes on to
// the next page); an extent of 0 (not set) counts as 1 page.
function gb_source_page_chants($pages, $chants, $i) {
	$max = 1;
	foreach($chants as $ch) foreach($ch as $c) $max = max($max, intval($c[2]));
	$seen = array();
	$out = array();
	for($j = max(0, $i - $max + 1); $j <= $i; $j++) {
		// a label used twice (14 sources): its chants begin on each of these pages
		if($j < $i && (string)$pages[$j] === (string)$pages[$i]) continue;
		foreach($chants[(string)$pages[$j]] ?? array() as $c) {
			$e = max(1, intval($c[2]));
			if($j + $e - 1 < $i || isset($seen[$c[0]])) continue;
			$seen[$c[0]] = true;
			$out[] = array('id' => intval($c[0]), 'sequence' => intval($c[1]), 'extent' => intval($c[2]),
				'part' => $i - $j + 1, 'continued' => $j < $i, 'continues' => $j + $e - 1 > $i);
		}
	}
	return $out;
}

// Remarks may contain a few formatting tags (<i>, <b>, links...): escape everything,
// then restore only these tags. Anything else (<script>, <eu>, <nlba>...) is shown as text.
function safe_remarks($s) {
	$s = h($s);
	$s = preg_replace('#&lt;(/?)(i|b|em|strong|sup|sub|u)&gt;#i', '<$1$2>', $s);
	$s = preg_replace('#&lt;br ?/?&gt;#i', '<br />', $s);
	$s = preg_replace('#&lt;a href=&quot;(https?://[^\s"<>]*?)&quot;(?: target=&quot;_blank&quot;)?&gt;#i', '<a href="$1" rel="nofollow noopener">', $s);
	$s = preg_replace('#&lt;/a&gt;#i', '</a>', $s);
	return nl2br($s);
}

// Fields of the edit form that can only take a few values
function validate_chant_fields($post) {
	global $txt;
	if(isset($post['office-part']) && !array_key_exists((string)$post['office-part'], $txt['usage'])) {
		$post['office-part'] = '';
	}
	if(isset($post['mode']) && !array_key_exists((string)$post['mode'], modes())) {
		$post['mode'] = '';
	}
	if(isset($post['language'])) {
		$post['language'] = gb_language_value($post['language']) ?? 'la';
	}
	if(isset($post['initial']) && !in_array((string)$post['initial'], array('0', '1', '2'), true)) {
		$post['initial'] = '1';
	}
	if(isset($post['first_word'])) {
		$post['first_word'] = gb_first_word_value($post['first_word'], $post['initial'] ?? 1);
	}
	return $post;
}

function format_incipit($incipit) {
	$incipit = h($incipit);
	return $incipit = strtr($incipit, array(' Ps.' => ' <i>Ps.</i>',' cum Alleluia' => ' <i>cum</i> Alleluia',' sine Alleluia' => ' <i>sine</i> Alleluia','('=>'<i>(',')'=>')</i>'));
}

class RomanNumber {
    //array of roman values
    public static $roman_values=array(
        'I' => 1, 'V' => 5, 
        'X' => 10, 'L' => 50,
        'C' => 100, 'D' => 500,
        'M' => 1000,
    );
    //values that should evaluate as 0
    public static $roman_zero=array('N', 'nulla');
    //Regex - checking for valid Roman numerals
    public static $roman_regex='/^M{0,3}(CM|CD|D?C{0,3})(XC|XL|L?X{0,3})(IX|IV|V?I{0,3})$/';

    //Roman numeral validation function - is the string a valid Roman Number?
    static function IsRomanNumber($roman) {
         return preg_match(self::$roman_regex, $roman) > 0;
    }

    //Conversion: Roman Numeral to Integer
    static function Roman2Int ($roman) {
        //checking for zero values
        if (in_array($roman, self::$roman_zero)) {
            return 0;
        }
        //validating string
        if (!self::IsRomanNumber($roman)) {
            return false;
        }

        $values=self::$roman_values;
        $result = 0;
        //iterating through characters LTR
        for ($i = 0, $length = strlen($roman); $i < $length; $i++) {
            //getting value of current char
            $value = $values[$roman[$i]];
            //getting value of next char - null if there is no next char
            $nextvalue = !isset($roman[$i + 1]) ? null : $values[$roman[$i + 1]];
            //adding/subtracting value from result based on $nextvalue
            $result += (!is_null($nextvalue) && $nextvalue > $value) ? -$value : $value;
        }
        return $result;
    }
}

$days = array('sund','sunday','sundays','monday','tuesday','wednesday','thursday','friday','saturday');
$hours = array('matins','lauds','prime','terce','sext','none','vespers','compline');
function modes() {
	return array(1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5, 6 => 6, 7 => 7, 8 => 8, 'c' => 'C', 'd' => 'D', 'e' => 'E', 'p' => 'T. pereg.', 'i' => 'T. irreg.');
}

// A Roman number followed by a, b or c ("IIIa")
function roman_with_letter($s) {
	return strlen($s) > 1 && RomanNumber::IsRomanNumber(substr($s,0,-1)) && in_array(substr($s,-1), array('a','b','c'));
}

// Words and numbers of an incipit, for custom_cmp: "Ps. 109 IIIa" gives Ps, 109, III, a
function custom_split($str) {
	global $days, $hours;
	$test = preg_split('/(?<=\D)(?=\d)|(?<=\d)(?=\D)|[ \.,\(\)]/', $str,0,PREG_SPLIT_NO_EMPTY);
	$i = 1;
	while(count($test) > $i) {
		if(ctype_alpha($test[$i]) && ctype_alpha($test[$i-1]) &&
		   !RomanNumber::IsRomanNumber($test[$i]) && !RomanNumber::IsRomanNumber($test[$i-1]) &&
		   !roman_with_letter($test[$i]) &&
		   !in_array(strtolower($test[$i]),$days) && !in_array(strtolower($test[$i-1]),$days) &&
		   !in_array(strtolower($test[$i]),$hours) && !in_array(strtolower($test[$i-1]),$hours)) {
			$test[$i-1] = $test[$i-1].$test[$i];
			unset($test[$i]);
			$test = array_values($test);
		} elseif(roman_with_letter($test[$i])) {
			array_splice($test, $i+1, 0, array(substr($test[$i],-1))); 
			$test[$i] = substr($test[$i],0,-1);
			$i+=2;
		} else {
			$i++;
		}
	}
	return $test;
}

function custom_cmp($a,$b) {
	global $days, $hours;
	$u = array($a['office-part'],$b['office-part']);
	$v = array($a['version'],$b['version']);
	$a = custom_split($a['incipit']);
	$b = custom_split($b['incipit']);
	for($i = 0; $i < min(count($a),count($b)); $i++) {
		if(RomanNumber::IsRomanNumber($a[$i]) && RomanNumber::IsRomanNumber($b[$i])) {
			$a[$i] = RomanNumber::Roman2Int($a[$i]);
			$b[$i] = RomanNumber::Roman2Int($b[$i]);
		} elseif(in_array(strtolower($a[$i]), $days) && in_array(strtolower($b[$i]), $days)) {
			$a[$i] = array_search(strtolower($a[$i]), $days);
			$b[$i] = array_search(strtolower($b[$i]), $days);
		} elseif(in_array(strtolower($a[$i]), $hours) && in_array(strtolower($b[$i]), $hours)) {
			$a[$i] = array_search(strtolower($a[$i]), $hours);
			$b[$i] = array_search(strtolower($b[$i]), $hours);
		}
		if(strtolower($a[$i]) != strtolower($b[$i])) {
			return (strtolower($a[$i]) < strtolower($b[$i])) ? -1 : 1;
		}
	}
	if($a != $b) { // compare the incipits
		return ($a < $b) ? -1 : 1;
	}
	if($u[0] != $u[1]) { // if incipits are the same, compare office-parts
		return ($u[0] < $u[1]) ? -1 : 1;
	}
	if($v[0] != $v[1]) { // if office-parts are the same, compare versions
		return ($v[0] < $v[1]) ? -1 : 1;
	}
	return 0;
}

function print_mode_filter($current, $params) { // dropdown used in incipit.php, usage.php and tag.php

	echo '<form class="mode-filter" method="get">';

	foreach($params as $k => $v) {
		echo '<input type="hidden" name="'.htmlspecialchars($k).'" value="'.htmlspecialchars($v).'" />';
	}

	echo '<select name="mode" onchange="this.form.submit()">';
	echo '<option value="">All modes</option>';

	echo '<option value="none"'
		.($current == 'none' ? ' selected="selected"' : '')
		.'>No mode</option>';

	foreach(modes() as $k => $v) {
		echo '<option value="'.h($k).'"'
			.($current == (string)$k ? ' selected="selected"' : '')
			.'>'.$v.'</option>';
	}

	echo '</select>';
	echo '</form>';
}

// Additional SQL clause to filter by mode; its parameters are added to $params
function mode_where_clause($mode, &$params) {
	if($mode === '' || $mode === null) {
		return '';
	}
	if($mode === 'none') {
		return ' AND (`mode` IS NULL OR `mode` = "")';
	}
	$params[] = (string)$mode;
	return ' AND `mode` = ?';
}

?>
