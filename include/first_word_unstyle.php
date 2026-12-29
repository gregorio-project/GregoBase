<?php
/*
 * The way back from a first word styled by hand in the GABC (DOmine, EXALTABO, A<sc>l</sc>(f)<sc>le</sc>(g)…) to
 * a word in lower case and its style (include/first_word.php), for deploy/first-word-style.php.
 *
 * The style, put on the new GABC, gives back the text that was typed, except for what the books don't have: accents
 * on the capitals (ALLELÚIA), and capitals on a part of the word only (QUA-si, or E-Go and DUm in a book that doesn't
 * have the style 'letter'). The accent the word lost in its capitals
 * (DOmine for Dómine) is put back from the other places where it is written, in $accents (gb_first_word_accents_add).
 */

require_once(__DIR__.'/first_word.php');

// Words that keep their capital after an initial alone (O Lord), as gb_first_word_key writes them
const GB_FIRST_WORD_NAMES = array('lord', 'god', 'sauiour', 'lamb', 'daniel', 'hippolyte', 'crux', 'crucis');

/*
 * array('class' => …, 'styles' => the styles that give the typed text, 'gabc' => the new GABC, 'notes' => list,
 * 'render' => whether the score looks different), where class is
 *   plain    nothing styled by hand
 *   styled   'gabc' with any of 'styles' gives back the typed text ('solesmes' and 'caps' are the same for "ET" and "DUM")
 *   accents  the same, but for the accents typed on the capitals (ALLELÚIA), which the style doesn't have
 *   part     the first letters in capitals, but not the ones of a style (E-Go, QUA-si, O-CU-lus, DUm): 'solesmes', or 'letter'
 *   mixed    something else (ALLElúIA, a <sc> on a part of the word…): 'gabc' is null
 * With $style, the word gets this one, whatever the one typed by hand ('gabc' is null only for a <sc> beyond the word).
 * $letter: whether the book has the style 'letter' instead of 'solesmes'. DOmine doesn't tell them apart; the word after an
 * initial alone (O Sing) is then read too.
 */
function gb_first_word_unstyle($gabc, $initial, $latin = true, $accents = array(), $style = '', $letter = false) {
	$typed = $gabc;
	$gabc = gb_first_word_close_sc($gabc);
	$parts = gb_spelling_split(strtr($gabc, GB_SPELLING_SP));
	$letter = $letter && intval($initial) > 0;
	$syllables = gb_first_word_syllables($parts, $letter);
	$pieces = array();
	foreach($syllables as $i => $syllable) {
		foreach(gb_first_word_pieces($parts, $syllable) as $p) $pieces[] = $p;
	}
	// The words, as lists of pieces: a syllable may hold the end of one and the start of another
	$words = array();
	$new = true;
	foreach($pieces as $n => $p) {
		if(gb_first_word_is_letter($p)) {
			if($new) $words[] = array();
			$words[count($words) - 1][] = $n;
			$new = false;
		} elseif($p[0] == 'p' || ($p[0] == 'c' && $p[1] != '-')) {
			$new = true;
		}
	}
	$tags = array_values(array_filter(array_column($pieces, 1), fn($t) => $t == '<sc>' || $t == '</sc>'));
	$styled = (bool)$tags;
	foreach($words as $w) {
		foreach(array_slice($w, 1) as $n) $styled = $styled || gb_spelling_is_upper($pieces[$n][1]);
	}
	// O Sing: the letter is in the next word; O Lord has its capital anyway
	$next = $letter && count($words) > 1 && count($words[0]) == 1 && gb_spelling_is_upper($pieces[$words[1][0]][1]);
	$next_name = $next && in_array(gb_first_word_key(array_map(fn($n) => $pieces[$n][1], $words[1]))[0], GB_FIRST_WORD_NAMES, true);
	$styled = $styled || $next;
	if(!$styled && $style == '') return array('class' => 'plain', 'styles' => array(), 'gabc' => $gabc, 'notes' => array(), 'render' => false);
	$mixed = array('class' => 'mixed', 'styles' => array(), 'gabc' => null, 'notes' => array(), 'render' => false);
	// <sc> opened and closed in the word
	foreach($tags as $i => $t) if($t != ($i % 2 ? '</sc>' : '<sc>')) return $mixed;
	if(count($tags) % 2) return $mixed;

	$part = intval($initial) > 0 && !$tags && gb_first_word_is_part($pieces, $words);
	// In lower case, except the first letter, and the capital of another word typed with only this one
	$were_upper = array();
	foreach($words as $i => $w) {
		$upper = array_filter($w, fn($n) => gb_spelling_is_upper($pieces[$n][1]));
		if($i > 0 && $upper === array(0 => $w[0]) && count($w) > 1 && !($i == 1 && $next && !$next_name)) continue;
		foreach($i == 0 ? array_slice($w, 1) : $w as $n) {
			if(gb_spelling_is_upper($pieces[$n][1])) $were_upper[$n] = true;
			$pieces[$n][1] = mb_strtolower($pieces[$n][1]);
		}
	}
	$pieces = array_filter($pieces, fn($p) => $p[1] != '<sc>' && $p[1] != '</sc>');
	$lower = gb_first_word_join($parts, $syllables, $pieces);

	$look = gb_first_word_look($gabc, false, $letter);
	$fold = gb_first_word_look($gabc, true, $letter);
	foreach($styled ? array('styled', 'accents') : array() as $class) {
		$styles = array();
		foreach(array_keys(GB_FIRST_WORD_STYLES) as $s) {
			if(gb_first_word_value($s, $initial) !== $s || $s === '' || $s == ($letter ? 'solesmes' : 'letter')) continue;
			$l = gb_first_word_look(gb_first_word_gabc($lower, $s, $initial, $latin), $class == 'accents', $letter);
			if($l === ($class == 'accents' ? $fold : $look)) $styles[] = $s;
		}
		if(in_array('letter', $styles, true)) $styles = array('letter');
		if($styles) break;
	}
	if(!$styled) {
		$class = 'plain';
	} elseif(!$styles) {
		$class = $part ? 'part' : 'mixed';
		if($part) $styles = array($letter ? 'letter' : 'solesmes');
	}
	if($style > '') $styles = array($style);
	if(!$styles) return $mixed;

	// The accents lost in the capitals: where the style takes them away, or on a capital that becomes a small letter (E-Go)
	$notes = array();
	foreach($latin ? $words : array() as $w) {
		$letters = array_map(fn($n) => $pieces[$n][1], $w);
		if(array_filter($letters, 'gb_spelling_is_accented')) continue;
		$at = gb_first_word_accent($letters, $accents);
		if($at === null) {
			if(count(array_filter($letters, 'gb_spelling_is_vowel')) > 2) $notes[] = 'accent unknown: '.gb_first_word_plain($letters);
			continue;
		}
		if($at <= 0) continue;
		$with = $pieces;
		$with[$w[$at]][1] = gb_first_word_acute($letters[$at]);
		$try = gb_first_word_join($parts, $syllables, $with);
		$word = $letters;
		$word[$at] = $with[$w[$at]][1];
		$same = array_filter($styles, fn($s) => ($class == 'part' && isset($were_upper[$w[$at]]))
			|| gb_first_word_look(gb_first_word_gabc($try, $s, $initial, $latin), false, $letter) === gb_first_word_look(gb_first_word_gabc($lower, $s, $initial, $latin), false, $letter));
		if($same) {
			$pieces = $with;
			$lower = $try;
			$styles = array_values($same);
			$notes[] = 'accent put back: '.gb_first_word_plain($word);
		} else {
			$notes[] = 'accent missing elsewhere: '.gb_first_word_plain($word);
		}
	}
	return array('class' => $class, 'styles' => $styles, 'gabc' => $lower, 'notes' => $notes,
		'render' => gb_first_word_look(gb_first_word_gabc($lower, $styles[0], $initial, $latin), false, $letter) !== gb_first_word_look($typed, false, $letter));
}

// Whether the capitals of the first word are its first letters, two at least, and not all of them
function gb_first_word_is_part($pieces, $words) {
	$w = $words[0] ?? array();
	$upper = array_keys(array_filter($w, fn($n) => gb_spelling_is_upper($pieces[$n][1])));
	return count($upper) > 1 && count($upper) < count($w) && $upper === range(0, count($upper) - 1);
}

// <sc>Vir(f)tu(g)te(h)</sc> ma(g): the </sc> right after the notes hides the space that ends the word, so it is
// put at the end of the syllable
function gb_first_word_close_sc($gabc) {
	$parts = gb_spelling_split($gabc);
	$last = null;
	foreach($parts as $k => $p) {
		if($p[0] != 'text' || $p[1] === '') continue;
		if($last !== null && preg_match('#^</sc>(\s|$)#', $p[1])) {
			$parts[$last][1] .= '</sc>';
			$parts[$k][1] = substr($p[1], 5);
			break;
		}
		$last = $k;
	}
	return implode('', array_column($parts, 1));
}

function gb_first_word_plain($letters) {
	return strtr(implode('', $letters), array("\u{E010}" => 'ǽ', "\u{E014}" => 'ǽ', "\u{E012}" => "œ\u{301}", "\u{E016}" => "œ\u{301}") + GB_SPELLING_SP_BASE);
}

// The GABC again, with the pieces of the syllables of the first word
function gb_first_word_join($parts, $syllables, $pieces) {
	foreach($syllables as $syllable) foreach($syllable as $n) $parts[$n][1] = '';
	foreach($pieces as $p) $parts[$p[2]][1] .= $p[1];
	return strtr(implode('', array_column($parts, 1)), array_flip(GB_SPELLING_SP));
}

// What the first word looks like in the score, whatever the place of its <sc>: a ° after each letter in small capitals.
// $fold: without the accents of the capitals; $next: as for gb_first_word_syllables
function gb_first_word_look($gabc, $fold = false, $next = false) {
	$parts = gb_spelling_split(strtr(gb_first_word_close_sc($gabc), GB_SPELLING_SP));
	$look = '';
	$sc = false;
	foreach(gb_first_word_syllables($parts, $next) as $syllable) {
		foreach(gb_first_word_pieces($parts, $syllable) as $p) {
			if($p[1] == '<sc>' || $p[1] == '</sc>') {
				$sc = $p[1] == '<sc>';
				continue;
			}
			$c = $p[1];
			$small = $sc && $p[0] == 'c' && gb_first_word_is_lower($c);
			if($fold && $p[0] == 'c' && ($small || gb_spelling_is_upper($c))) $c = gb_spelling_deaccent_char($c);
			if(isset(GB_SPELLING_SP_BASE[$c])) $c = gb_spelling_is_accented($c) ? array_flip(GB_SPELLING_ACCENTS)[GB_SPELLING_SP_BASE[$c]] ?? GB_SPELLING_SP_BASE[$c].GB_SPELLING_ACUTE : GB_SPELLING_SP_BASE[$c];
			$look .= $c.($small ? '°' : '');
		}
		$look .= '|';
	}
	return $look;
}

// A letter with its accent; œ́ as gregorio has it (<sp>'oe</sp>), one character for it
function gb_first_word_acute($c) {
	if($c == 'œ' || (isset(GB_SPELLING_SP_BASE[$c]) && GB_SPELLING_SP_BASE[$c] == 'œ')) return "\u{E012}";
	if(isset(GB_SPELLING_SP_BASE[$c])) return "\u{E010}";
	return array_flip(GB_SPELLING_ACCENTS)[$c] ?? $c.GB_SPELLING_ACUTE;
}

// A word to compare, whatever its spelling (Jesu/Iesu, vt/ut, cælum/caelum): array(letters, place of the accent in them or -1,
// place in it of each letter given); the accent of ǽ is on the e
function gb_first_word_key($letters) {
	$key = '';
	$at = -1;
	$places = array();
	foreach($letters as $i => $c) {
		$base = strtr(gb_spelling_base($c), array('æ' => 'ae', 'œ' => 'oe', 'j' => 'i', 'v' => 'u'));
		$key .= $base;
		$places[$i] = mb_strlen($key) - 1;
		if(gb_spelling_is_accented($c)) $at = $at < 0 ? $places[$i] : -2; // two accents: unknown
	}
	return array($key, $at, $places);
}

// Counts the words of a text in $accents: key => place of the accent => times
function gb_first_word_accents_add(&$accents, $gabc) {
	$words = array();
	gb_spelling_apply($gabc, function($chars) use (&$words) {
		foreach($chars as $c) {
			if(gb_spelling_base($c['c']) > '') $words[$c['word']][] = $c['c'];
		}
		return $chars;
	});
	foreach(array_slice($words, 1) as $w) {
		// Words in capitals have lost their accent
		if(count($w) < 4 || gb_spelling_is_upper($w[1])) continue;
		list($key, $at) = gb_first_word_key($w);
		if($at == -2) continue;
		$accents[$key][$at] = ($accents[$key][$at] ?? 0) + 1;
	}
}

// The letter that has the accent in a word, by its number: -1 if the word has none, null if the other scores don't tell
function gb_first_word_accent($letters, $accents) {
	list($key, , $places) = gb_first_word_key($letters);
	$n = $accents[$key] ?? array();
	$total = array_sum($n);
	$none = $n[-1] ?? 0;
	unset($n[-1]);
	if($total == 0) return null;
	if($none > $total / 2) return -1;
	arsort($n);
	// "ínvenit" or "invénit", or seen once only: for a person to decide
	if($total - $none < 2 || reset($n) < 0.8 * ($total - $none)) return null;
	$i = array_search(array_key_first($n), $places, true);
	return $i === false ? null : $i;
}
