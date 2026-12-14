<?php
/*
 * Language of the text of a chant (gregobase_chants.language, ISO 639 code, 'la' by default).
 * A bilingual chant has two codes, the main one first: 'la,fr'.
 * The spelling options of the GABC download (include/gabc_spelling.php) only apply to Latin.
 */

require_once(__DIR__.'/gabc_spelling.php');

// The languages a chant can have: code => name (in English, as the rest of the site)
const GB_LANGUAGES = array(
	'la' => 'Latin',
	'en' => 'English',
	'fr' => 'French',
	'de' => 'German',
	'es' => 'Spanish',
	'it' => 'Italian',
	'pt' => 'Portuguese',
	'nl' => 'Dutch',
	'pl' => 'Polish',
	'cs' => 'Czech',
	'sk' => 'Slovak',
	'hu' => 'Hungarian',
	'hr' => 'Croatian',
	'sl' => 'Slovenian',
	'fi' => 'Finnish',
	'sv' => 'Swedish',
	'el' => 'Greek',
	'vi' => 'Vietnamese',
	'tl' => 'Tagalog',
	'ang' => 'Old English',
	'bdq' => 'Bahnar',
	'zh' => 'Chinese',
	'ko' => 'Korean',
	'ja' => 'Japanese',
);

function gb_language_name($code) {
	return GB_LANGUAGES[$code] ?? (string)$code;
}

// The languages of a chant, as a list of codes (one or two)
function gb_chant_languages($c) {
	$l = array_values(array_filter(explode(',', (string)($c['language'] ?? 'la'))));
	return $l ?: array('la');
}

// "Latin", "Latin and French"
function gb_languages_label($codes) {
	return implode(' and ', array_map('gb_language_name', (array)$codes));
}

// Whether a chant is in Latin only (the spelling options apply)
function gb_chant_is_latin($c) {
	return gb_chant_languages($c) === array('la');
}

// The language field from a form: one code, or a list of one or two (main first); null if invalid
function gb_language_value($v) {
	$codes = array();
	foreach((array)$v as $code) {
		$code = trim((string)$code);
		if($code === '' || in_array($code, $codes, true)) continue;
		if(!isset(GB_LANGUAGES[$code])) return null;
		$codes[] = $code;
	}
	if(count($codes) > 2) return null;
	return $codes ? implode(',', $codes) : 'la';
}

// The lyrics of a GABC score, as words: the syllables joined, without notes, markup, <v>, <alt>, translations
function gb_gabc_lyrics($gabc) {
	$text = '';
	foreach(gb_spelling_split($gabc) as $p) {
		// <sp>V/</sp>, <sp>R/</sp>, <sp>*</sp>: not words (the ligatures <sp>ae</sp> are letters)
		$t = preg_replace("#<sp>'?(ae|oe|æ|œ)</sp>#u", '$1', $p[1]);
		if($p[0] == 'text') $text .= preg_replace('#<(v|alt|sp)>.*?</\1>|\[[^\]]*\]?|<[^>]*>|[{}]#su', '', $t);
	}
	return $text;
}

/*
 * Guess of the language of a text: array(code or null, scores by code).
 * Short common words of each language, and letters that only some languages have.
 * null when the text is too short or two languages are close.
 */
function gb_guess_language($text) {
	static $words = array(
		'la' => 'o et in est non ad cum qui quae quod de ut me te tu mea meus meum tua tuus nos nobis vos vobis super sicut enim quia ab ex per sunt eius ejus eum ei illi deus dei deo dominus domine domini domino sancti sancte sanctus gloria filio patri spiritui sancto saecula saeculorum sæcula sæculorum oratio ora pro nunc semper autem dixit tibi mihi omnes omnia terra caeli cæli',
		'en' => 'the and of to thy thee thou is his he our with for shall lord god all who unto are be was that this from have hath will my me upon your you we them they let which',
		'fr' => 'le la les des du et à de est dans pour nous vous il elle que qui notre votre seigneur dieu au aux sur par ne pas son sa ses ton ta tes mon ma mes un une',
		'de' => 'und der die das ist nicht ich du er wir ihr herr gott dich dir mich mir den dem des ein eine zu mit auf in von',
		'es' => 'y el los las de que en señor dios a nuestro nuestra con por su sus tu mi para del al es un una',
		'it' => 'il e di che la signore dio per con nel del della lo gli le un una mio tuo nostro è',
		'pt' => 'o os as e de que em senhor deus ao do da dos das com por seu sua meu minha nosso não um uma é',
		'nl' => 'de het en van een is in op zijn heer god wij ons uw mijn',
		'pl' => 'i w z na się nie jest pan panie boże bóg ty mnie nas twoje',
		'cs' => 'a v se na je pane bože bůh nás ty mě',
		'hu' => 'a az és nem isten uram te mi',
		'vi' => 'và của chúa con người trong ngài cho là có không',
		'tl' => 'ang ng sa mga at si ay panginoon diyos',
	);
	static $letters = array(
		'vi' => '/[ơưđạảấầẩẫậắằẳẵặẹẻẽếềểễệỉịọỏốồổỗộớờởỡợụủứừửữựỳỵỷỹ]/u',
		'pl' => '/[ąęłńśźż]/u',
		'cs' => '/[ěčřůšž]/u',
		'hu' => '/[őű]/u',
		'pt' => '/[ãõ]/u',
		'de' => '/[ß]/u',
		'el' => '/[α-ωά-ώ]/u',
		'zh' => '/[\x{4E00}-\x{9FFF}]/u',
		'ko' => '/[\x{AC00}-\x{D7AF}]/u',
		'ja' => '/[\x{3040}-\x{30FF}]/u',
	);
	// Words that are Latin words too (o, et, de, est, si, tu…) tell nothing about the other languages
	static $latin_too = 'a ab ad at da de dei di die do dos e ei en es est et ex i in is his me mea mi ne nos o per que se si sua sum te tu tua vos ut';
	static $lists = null;
	if($lists === null) {
		$skip = array_flip(explode(' ', $latin_too));
		foreach($words as $l => $w) {
			$lists[$l] = array_flip(explode(' ', $w));
			if($l != 'la') $lists[$l] = array_diff_key($lists[$l], $skip);
		}
	}
	$text = mb_strtolower($text);
	// Without accents for the Latin words (Dómine, ǽterna)
	$plain = strtr(str_replace("\u{0301}", '', $text), GB_SPELLING_ACCENTS + array('ǽ' => 'æ', 'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u', 'â' => 'a', 'ê' => 'e', 'î' => 'i', 'ô' => 'o', 'û' => 'u'));
	preg_match_all('/\p{L}+/u', $text, $m);
	preg_match_all('/\p{L}+/u', $plain, $mp);
	$scores = array_fill_keys(array_keys($words), 0);
	foreach($m[0] as $k => $w) {
		foreach($lists as $l => $list) {
			if(isset($list[$w]) || ($l == 'la' && isset($list[$mp[0][$k] ?? '']))) $scores[$l]++;
		}
	}
	foreach($letters as $l => $re) {
		$n = preg_match_all($re, $text);
		if($n) $scores[$l] = ($scores[$l] ?? 0) + 3 * $n;
	}
	arsort($scores);
	$la = $scores['la'];
	unset($scores['la']);
	$best = array_key_first($scores);
	$values = array_values($scores);
	$scores = array('la' => $la) + $scores;
	// Latin unless another language clearly wins; null when it isn't clear
	if($values[0] >= 3 && $values[0] >= 2 * $la && $values[0] >= 1.5 * ($values[1] ?? 0)) return array($best, $scores);
	if($la >= 2 && $la >= 2 * $values[0]) return array('la', $scores);
	return array(null, $scores);
}

/*
 * The languages of a text: a list of one or two codes (the main one first), or an empty list
 * when it isn't clear. Two when the second language has at least 8 words and 40 % of the first one
 * (Latin text with its French translation, bilingual books of the 19th century).
 */
function gb_guess_languages($text) {
	list($one, $scores) = gb_guess_language($text);
	arsort($scores);
	$codes = array_keys($scores);
	$values = array_values($scores);
	if($values[1] >= 8 && $values[1] >= 0.4 * $values[0]) return array($codes[0], $codes[1]);
	return $one === null ? array() : array($one);
}

// Number of chants by language, from rows (language, n) of a GROUP BY on the language field:
// a bilingual chant ('la,fr') counts in both languages. Sorted by number, then by name.
function gb_language_counts($rows) {
	$counts = array();
	foreach($rows as $r) {
		foreach(gb_chant_languages($r) as $code) {
			$counts[$code] = ($counts[$code] ?? 0) + (int)$r['n'];
		}
	}
	uksort($counts, function($a, $b) use ($counts) {
		return $counts[$b] <=> $counts[$a] ?: strcmp(gb_language_name($a), gb_language_name($b));
	});
	return $counts;
}
