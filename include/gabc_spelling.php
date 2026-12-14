<?php
/*
 * Spelling options of the GABC download: I/J, U/V, ligatures æ œ and accents.
 *
 * Only the text of the syllables changes: the notes (between parentheses), the comments (% …),
 * the verbatim TeX (<v>…</v>), the text above the staff (<alt>…</alt>), the special characters
 * (<sp>…</sp>, except the ligatures <sp>ae</sp> and <sp>'ae</sp>…) and the translations ([…]) are kept as they are,
 * and so are the style tags (<b>, <i>, <sc>, <e>, {…}…).
 *
 * The rules work with the syllables of the score: the contributors split the words the way they are sung,
 * so "e(f)ius(g)" tells that the i of "ius" is a consonant (ejus), and "Ma(f)rí(g)a(h)" that it isn't.
 *
 *   j         i → j before a vowel at the start of a syllable or between two vowels (Iesus, eius, cuius, adiutor),
 *             not in allelúia, quia, quiéscit
 *   i         j → i (Jesus → Iesus), except ij. and iij. (repetition of a Kyrie…)
 *   v         u → v before a vowel at the start of a syllable (uos, uenit, nouus, siluae), not in qui, sanguis, suavis
 *   u         v → u (vos → uos)
 *   lig       ae → æ and oe → œ inside a syllable (cǽlum, cœpit), never across syllables (Mi-cha-el, po-é-ta)
 *   nolig     æ → ae and œ → oe (ǽ → aé)
 *   noaccents no accent at all (á é í ó ú ý ǽ œ́ → a e i o u y æ œ)
 *   accents3  accents only on the words of three syllables or more (the usual way of the Solesmes books)
 */

const GB_SPELLING_VOWELS = 'aeiouyæœ';

// Accented letter => letter without its accent
const GB_SPELLING_ACCENTS = array(
	'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ý' => 'y', 'ǽ' => 'æ',
	'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ý' => 'Y', 'Ǽ' => 'Æ',
);
const GB_SPELLING_ACUTE = "\u{0301}";

// The ligatures of gregorio (<sp>'ae</sp>…) are one character of the text while the options work:
// one character of the Unicode private use area for each of them
const GB_SPELLING_SP = array(
	"<sp>'ae</sp>" => "\u{E010}", '<sp>ae</sp>' => "\u{E011}", "<sp>'oe</sp>" => "\u{E012}", '<sp>oe</sp>' => "\u{E013}",
	"<sp>'æ</sp>" => "\u{E014}", '<sp>æ</sp>' => "\u{E015}", "<sp>'œ</sp>" => "\u{E016}", '<sp>œ</sp>' => "\u{E017}",
);
const GB_SPELLING_SP_BASE = array(
	"\u{E010}" => 'æ', "\u{E011}" => 'æ', "\u{E014}" => 'æ', "\u{E015}" => 'æ',
	"\u{E012}" => 'œ', "\u{E013}" => 'œ', "\u{E016}" => 'œ', "\u{E017}" => 'œ',
);
const GB_SPELLING_SP_DEACCENT = array("\u{E010}" => "\u{E011}", "\u{E012}" => "\u{E013}", "\u{E014}" => "\u{E015}", "\u{E016}" => "\u{E017}");

/*
 * The GABC split into parts: array('text', syllable text) or array('raw', kept as is)
 * The raw parts are the notes "(…)" and the comments "% …" up to the end of the line.
 */
function gb_spelling_split($gabc) {
	$parts = array();
	$text = '';
	$n = strlen($gabc);
	$i = 0;
	while($i < $n) {
		$ch = $gabc[$i];
		if($ch == '(') {
			$end = strpos($gabc, ')', $i);
			if($end === false) $end = $n - 1;
			$parts[] = array('text', $text);
			$text = '';
			$parts[] = array('raw', substr($gabc, $i, $end - $i + 1));
			$i = $end + 1;
		} elseif($ch == '%') {
			$end = strcspn($gabc, "\r\n", $i);
			if($text > '') $parts[] = array('text', $text);
			$text = '';
			$parts[] = array('raw', substr($gabc, $i, $end));
			$i += $end;
		} elseif($ch == '<' && preg_match('#\G<(v|alt)>.*?</\1>#s', $gabc, $m, 0, $i)) {
			// May contain parentheses
			$text .= $m[0];
			$i += strlen($m[0]);
		} elseif($ch == '[') {
			$end = strpos($gabc, ']', $i);
			$end = $end === false ? $n - 1 : $end;
			$text .= substr($gabc, $i, $end - $i + 1);
			$i = $end + 1;
		} else {
			$text .= $ch;
			$i++;
		}
	}
	if($text > '') $parts[] = array('text', $text);
	return $parts;
}

/*
 * Pieces of a syllable text: array('c', one character), array('m', a style tag or brace: transparent),
 * array('p', kept as is: <v>, <alt>, <sp>, translation)
 */
function gb_spelling_pieces($text) {
	$pieces = array();
	$re = '#<(v|alt|sp)>.*?</\1>|\[[^\]]*\]?|</?[a-z]+>|[{}]|\X#su';
	preg_match_all($re, $text, $m);
	foreach($m[0] as $s) {
		if(preg_match('#^(<(v|alt|sp)>|\[)#', $s)) {
			$pieces[] = array('p', $s);
		} elseif($s == '{' || $s == '}' || preg_match('#^</?[a-z]+>$#', $s)) {
			$pieces[] = array('m', $s);
		} else {
			$pieces[] = array('c', $s);
		}
	}
	return $pieces;
}

// A character in lower case without accent ('' for what isn't a letter)
function gb_spelling_base($c) {
	if(isset(GB_SPELLING_SP_BASE[$c])) return GB_SPELLING_SP_BASE[$c];
	$c = str_replace(GB_SPELLING_ACUTE, '', $c);
	$c = strtr($c, GB_SPELLING_ACCENTS);
	return preg_match('/^\p{L}$/u', $c) ? mb_strtolower($c) : '';
}

function gb_spelling_is_vowel($c) {
	$b = gb_spelling_base($c);
	return $b > '' && mb_strpos(GB_SPELLING_VOWELS, $b) !== false;
}

function gb_spelling_is_accented($c) {
	return isset(GB_SPELLING_SP_DEACCENT[$c]) || gb_spelling_deaccent_char($c) !== $c;
}

function gb_spelling_deaccent_char($c) {
	if(isset(GB_SPELLING_SP_BASE[$c])) return GB_SPELLING_SP_DEACCENT[$c] ?? $c;
	return strtr(str_replace(GB_SPELLING_ACUTE, '', $c), GB_SPELLING_ACCENTS);
}

function gb_spelling_is_upper($c) {
	return gb_spelling_base($c) > '' && mb_strtolower($c) !== $c;
}

/*
 * The score as a list of characters with their place:
 *   'c' character, 'syl' number of the syllable (text part), 'word' number of the word,
 *   'gap' true if a tag is between it and the previous character of its syllable
 * Applies $fn to it, then puts the GABC back together.
 */
function gb_spelling_apply($gabc, callable $fn) {
	$parts = gb_spelling_split(strtr($gabc, GB_SPELLING_SP));
	$chars = array();
	$refs = array();
	$word = 0;
	foreach($parts as $k => $part) {
		if($part[0] != 'text') continue;
		$parts[$k][1] = gb_spelling_pieces($part[1]);
		$gap = false;
		foreach($parts[$k][1] as $j => $p) {
			if($p[0] != 'c') {
				$gap = true;
				continue;
			}
			if(preg_match('/^\s/u', $p[1])) {
				// A word cut with a hyphen (Fí- lio) goes on
				if(!$chars || end($chars)['c'] !== '-') $word++;
				$gap = true;
				continue;
			}
			$chars[] = array('c' => $p[1], 'syl' => $k, 'word' => $word, 'gap' => $gap);
			$refs[] = array($k, $j);
			$gap = false;
		}
	}
	$chars = $fn($chars, $parts);
	foreach($chars as $n => $ch) {
		$parts[$refs[$n][0]][1][$refs[$n][1]][1] = $ch['c'];
	}
	$out = '';
	foreach($parts as $part) {
		if($part[0] == 'raw') {
			$out .= $part[1];
		} else {
			foreach($part[1] as $p) $out .= $p[1];
		}
	}
	return strtr($out, array_flip(GB_SPELLING_SP));
}

// Same letter as $model, in the case of $model
function gb_spelling_case($letter, $model) {
	return gb_spelling_is_upper($model) ? mb_strtoupper($letter) : $letter;
}

// Previous / next character of the same syllable and word, or null
function gb_spelling_prev($chars, $n) {
	return ($n > 0 && $chars[$n-1]['syl'] == $chars[$n]['syl'] && $chars[$n-1]['word'] == $chars[$n]['word']) ? $chars[$n-1]['c'] : null;
}
function gb_spelling_next($chars, $n) {
	return ($n + 1 < count($chars) && $chars[$n+1]['syl'] == $chars[$n]['syl'] && $chars[$n+1]['word'] == $chars[$n]['word']) ? $chars[$n+1]['c'] : null;
}

// Letters of the syllable before the one of character $n, in the same word ('' if none)
function gb_spelling_prev_syllable($chars, $n) {
	$syl = $chars[$n]['syl'];
	$s = '';
	$prev = null;
	for($k = $n - 1; $k >= 0 && $chars[$k]['word'] == $chars[$n]['word']; $k--) {
		if($chars[$k]['syl'] == $syl) continue;
		if($s > '' && $chars[$k]['syl'] != $prev) break;
		$prev = $chars[$k]['syl'];
		$s = gb_spelling_base($chars[$k]['c']).$s;
	}
	return $s;
}

function gb_spelling_j($gabc) {
	return gb_spelling_apply($gabc, function($chars) {
		foreach($chars as $n => $ch) {
			if($ch['c'] !== 'i' && $ch['c'] !== 'I') continue;
			$next = gb_spelling_next($chars, $n);
			if($next === null || !gb_spelling_is_vowel($next) || gb_spelling_base($next) == 'i') continue;
			$prev = gb_spelling_prev($chars, $n);
			if($prev === null) {
				// allelúia
				if(preg_match('/lu$/', gb_spelling_prev_syllable($chars, $n))) continue;
			} else {
				// eius, but not quia, quiéscit, sanguis
				if(!gb_spelling_is_vowel($prev)) continue;
				if(gb_spelling_base($prev) == 'u' && $n > 1 && in_array(gb_spelling_base($chars[$n-2]['c']), array('q', 'g'), true)) continue;
			}
			$chars[$n]['c'] = $ch['c'] == 'I' ? 'J' : 'j';
		}
		return $chars;
	});
}

function gb_spelling_i($gabc) {
	return gb_spelling_apply($gabc, function($chars) {
		// The words written i…ij (ij., iij.) stay
		$words = array();
		foreach($chars as $ch) $words[$ch['word']] = ($words[$ch['word']] ?? '').gb_spelling_base($ch['c']);
		foreach($chars as $n => $ch) {
			if(preg_match('/^i+j$/', $words[$ch['word']])) continue;
			if($ch['c'] === 'j') $chars[$n]['c'] = 'i';
			if($ch['c'] === 'J') $chars[$n]['c'] = 'I';
		}
		return $chars;
	});
}

function gb_spelling_v($gabc) {
	return gb_spelling_apply($gabc, function($chars) {
		foreach($chars as $n => $ch) {
			if($ch['c'] !== 'u' && $ch['c'] !== 'U') continue;
			if(gb_spelling_prev($chars, $n) !== null) continue;
			$next = gb_spelling_next($chars, $n);
			if($next === null || !gb_spelling_is_vowel($next)) continue;
			$chars[$n]['c'] = $ch['c'] == 'U' ? 'V' : 'v';
		}
		return $chars;
	});
}

function gb_spelling_u($gabc) {
	return gb_spelling_apply($gabc, function($chars) {
		foreach($chars as $n => $ch) {
			if($ch['c'] === 'v') $chars[$n]['c'] = 'u';
			if($ch['c'] === 'V') $chars[$n]['c'] = 'U';
		}
		return $chars;
	});
}

function gb_spelling_lig($gabc) {
	return gb_spelling_apply($gabc, function($chars) {
		for($n = 0; $n + 1 < count($chars); $n++) {
			$a = $chars[$n]['c'];
			$e = $chars[$n+1]['c'];
			$ba = gb_spelling_base($a);
			// Only two letters next to each other in a syllable: Mi(f)cha(g)el(h) stays
			if(!in_array($ba, array('a', 'o'), true) || !in_array($e, array('e', 'E', 'é', 'É', 'e'.GB_SPELLING_ACUTE), true)
				|| $chars[$n+1]['gap'] || gb_spelling_next($chars, $n) === null) continue;
			$l = gb_spelling_case($ba == 'a' ? 'æ' : 'œ', $a);
			if(gb_spelling_is_accented($a) || gb_spelling_is_accented($e)) {
				$l = $l == 'æ' ? 'ǽ' : ($l == 'Æ' ? 'Ǽ' : $l.GB_SPELLING_ACUTE);
			}
			$chars[$n]['c'] = $l;
			$chars[$n+1]['c'] = '';
			$n++;
		}
		return $chars;
	});
}

function gb_spelling_nolig($gabc) {
	return gb_spelling_apply($gabc, function($chars) {
		foreach($chars as $n => $ch) {
			$c = $ch['c'];
			$b = gb_spelling_base($c);
			if($b != 'æ' && $b != 'œ') continue;
			// The accent goes on the e, as the contributors write it (saécula, caélum)
			$first = $b == 'æ' ? 'a' : 'o';
			$e = gb_spelling_is_accented($c) ? 'é' : 'e';
			if(gb_spelling_is_upper($c)) {
				$first = mb_strtoupper($first);
				// PRÆ → PRAE, Præ → Prae
				$other = gb_spelling_next($chars, $n) ?? gb_spelling_prev($chars, $n);
				if($other !== null && gb_spelling_is_upper($other)) $e = mb_strtoupper($e);
			}
			$chars[$n]['c'] = $first.$e;
		}
		return $chars;
	});
}

function gb_spelling_noaccents($gabc) {
	return gb_spelling_apply($gabc, function($chars) {
		foreach($chars as $n => $ch) $chars[$n]['c'] = gb_spelling_deaccent_char($ch['c']);
		return $chars;
	});
}

/*
 * Number of vowels heard in each word: the syllables are not enough, because the psalm verses
 * put several syllables under one note (Gló(h)ria(g) Pa(f)tri(e)).
 * ae, oe, au, the u of qu, gu and su before a vowel, and the consonant i (eius) don't count.
 */
function gb_spelling_word_syllables($chars) {
	$count = array();
	foreach($chars as $n => $ch) {
		$count[$ch['word']] ??= 0;
		if(!gb_spelling_is_vowel($ch['c'])) continue;
		$b = gb_spelling_base($ch['c']);
		$prev = gb_spelling_prev($chars, $n);
		$pb = $prev === null ? '' : gb_spelling_base($prev);
		$next = gb_spelling_next($chars, $n);
		if($pb == 'a' && in_array($b, array('e', 'u'), true) || $pb == 'o' && $b == 'e') continue;
		if($b == 'u' && $next !== null && gb_spelling_is_vowel($next) && $n > 0 && in_array($pb, array('q', 'g', 's'), true)) continue;
		// Consonant i (eius, Iesus), but not after qu (quiéscit)
		if($b == 'i' && $next !== null && gb_spelling_is_vowel($next) && gb_spelling_base($next) != 'i' && ($prev === null || gb_spelling_is_vowel($prev))
			&& !($pb == 'u' && $n > 1 && in_array(gb_spelling_base($chars[$n-2]['c']), array('q', 'g'), true))) continue;
		$count[$ch['word']]++;
	}
	return $count;
}

function gb_spelling_accents3($gabc) {
	return gb_spelling_apply($gabc, function($chars) {
		$count = gb_spelling_word_syllables($chars);
		foreach($chars as $n => $ch) {
			if($count[$ch['word']] < 3) $chars[$n]['c'] = gb_spelling_deaccent_char($ch['c']);
		}
		return $chars;
	});
}

/*
 * Whether the text of a score looks like Latin: these options would spoil a text in English,
 * French or German (John → Iohn, believe → belieue, Dieu → Djeu). GregoBase doesn't store the language
 * of a chant, so the letters and short words that Latin doesn't have tell it.
 */
function gb_spelling_is_latin($gabc) {
	$text = '';
	foreach(gb_spelling_split($gabc) as $p) {
		if($p[0] == 'text') $text .= preg_replace('#<(v|alt)>.*?</\1>|\[[^\]]*\]?|<[^>]*>|[{}]#su', '', $p[1]);
	}
	$text = mb_strtolower($text);
	if(preg_match('/[wßçñèêàùüöäôâîûœ̀]/u', str_replace(array('œ', 'œ'.GB_SPELLING_ACUTE), '', $text))) return false;
	preg_match_all('/\p{L}+/u', $text, $m);
	$foreign = array('the', 'and', 'of', 'to', 'thy', 'thee', 'thou', 'be', 'he', 'him', 'our', 'with', 'for',
		'le', 'la', 'les', 'du', 'au', 'aux', 'sur', 'nous', 'vous', 'il', 'dans', 'pour',
		'und', 'der', 'das', 'ist', 'den', 'dem', 'mit');
	$n = 0;
	foreach($m[0] as $w) {
		if(in_array($w, $foreign, true)) $n++;
	}
	return $n < 2;
}

// The spelling options, for $GB_GABC_OPTIONS: two options of the same group can't be chosen together.
// The order of this list is the order they are applied in, whatever the order of the parameter.
function gb_spelling_options() {
	return array(
		'i' => array('latin' => true, 'group' => 'ij', 'label' => 'I (Iesus, eius)', 'apply' => fn($g, $c) => gb_spelling_i($g)),
		'j' => array('latin' => true, 'group' => 'ij', 'label' => 'J (Jesus, ejus)', 'apply' => fn($g, $c) => gb_spelling_j($g)),
		'u' => array('latin' => true, 'group' => 'uv', 'label' => 'U (uos, nouus)', 'apply' => fn($g, $c) => gb_spelling_u($g)),
		'v' => array('latin' => true, 'group' => 'uv', 'label' => 'V (vos, novus)', 'apply' => fn($g, $c) => gb_spelling_v($g)),
		'lig' => array('latin' => true, 'group' => 'lig', 'label' => 'Æ Œ (cǽlum, cœpit)', 'apply' => fn($g, $c) => gb_spelling_lig($g)),
		'nolig' => array('latin' => true, 'group' => 'lig', 'label' => 'AE OE (caélum, coepit)', 'apply' => fn($g, $c) => gb_spelling_nolig($g)),
		'noaccents' => array('latin' => true, 'group' => 'accents', 'label' => 'No accents', 'apply' => fn($g, $c) => gb_spelling_noaccents($g)),
		'accents3' => array('latin' => true, 'group' => 'accents', 'label' => 'Accents on words of 3 syllables or more', 'apply' => fn($g, $c) => gb_spelling_accents3($g)),
	);
}
