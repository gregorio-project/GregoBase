<?php
/*
 * Style of the first word of a chant (gregobase_chants.first_word), chosen on the edit form: the contributors type
 * the first word in lower case (except its initial), and the style gives it the look it has in the books.
 *
 *   ''        no formatting: as typed
 *   solesmes  as in the books of Solesmes: the letter after the initial in capitals, in the same syllable (KYrie, DOminus,
 *             NUnc, but Ego), or the whole word when it has one syllable of three letters at most (DUM, QUI, HÆC):
 *             see gb_first_word_effective; only with an initial
 *   letter    the letter after the initial in capitals, wherever it is: also in the next syllable (E-Go) or word (O Sing), and
 *             alone in a short word (THe, DUm); only with an initial
 *   caps      the first word in capitals (KYRIE)
 *   sc        the first word in small capitals
 *
 * It is made twice, with the same result:
 *   - in TeX for the rendering (PDF, SVG, PNG): the styles firstsyllableinitial and firstword of GregorioTeX
 *     (gb_first_word_tex), the GABC staying as typed; except for 'letter', which GregorioTeX doesn't have: the capital
 *     is put in the GABC (mgabc2tex);
 *   - in the GABC of the downloads (gb_first_word_gabc), with capitals or <sc>, for those who won't have these styles
 *     in their TeX document.
 * The styles only add capitals or small capitals: a word typed in capitals stays so.
 * In a Latin text, the letters that get the style lose their accent, as in the books: Dómine gives DOmine, Exaltábo EXALTABO.
 */

require_once(__DIR__.'/gabc_spelling.php');

// Styles, with their label on the forms
const GB_FIRST_WORD_STYLES = array(
	'' => 'No formatting',
	'solesmes' => 'Solesmes style',
	'letter' => 'One letter after initial',
	'caps' => 'First word in capitals',
	'sc' => 'First word in small capitals',
);
// The ones that need an initial
const GB_FIRST_WORD_WITH_INITIAL = array('solesmes', 'letter');
// Tooltip of the forms
const GB_FIRST_WORD_HELP = 'Solesmes style: the letter after the initial in capitals (DOminus, NUnc), or the whole word if it has only one syllable of up to three letters, æ and œ counting as one (DUM, QUI, HÆC). '
	.'One letter after initial: this letter in capitals, even in the next syllable or word (E-Go, O Sing), and alone in the short words (THe, DUm).';

// A style as it is stored, for a chant with $initial lines of initial: '' for an unknown style,
// and without initial for the ones that need it
function gb_first_word_value($style, $initial) {
	$style = (string)$style;
	if(!isset(GB_FIRST_WORD_STYLES[$style])) return '';
	return (in_array($style, GB_FIRST_WORD_WITH_INITIAL, true) && intval($initial) == 0) ? '' : $style;
}

// The style to make on the first word of a GABC: '', 'letter', 'caps', 'sc', or 'syllable' (the letter after the initial in capitals,
// if it is in the same syllable). 'solesmes' is 'caps' for a word of one syllable and three letters at most (æ and œ, or ae and oe,
// are one), else 'syllable'
function gb_first_word_effective($gabc, $style, $initial) {
	$style = gb_first_word_value($style, $initial);
	if($style != 'solesmes') return $style;
	$parts = gb_spelling_split(strtr($gabc, GB_SPELLING_SP));
	$words = array();
	foreach(gb_first_word_syllables($parts) as $syllable) {
		$text = '';
		foreach(gb_first_word_pieces($parts, $syllable) as $p) {
			$text .= $p[0] == 'c' ? (gb_spelling_base($p[1]) ?: ' ') : ($p[0] == 'p' ? ' ' : '');
		}
		// Several words may be in one syllable
		$words = array_merge($words, preg_split('/ +/', $text, -1, PREG_SPLIT_NO_EMPTY));
	}
	return count($words) == 1 && mb_strlen(strtr($words[0], array('ae' => 'æ', 'oe' => 'œ'))) <= 3 ? 'caps' : 'syllable';
}

// The "?" after the list of the styles, with its tooltip
function gb_first_word_help_html() {
	return '<span class="help" role="note" tabindex="0" title="'.h(GB_FIRST_WORD_HELP).'" aria-label="'.h(GB_FIRST_WORD_HELP).'">?</span>';
}

/*
 * TeX of a style (as gb_first_word_effective gives it; none for 'letter'), for a Latin text or not: array(for the preamble, before the first GABC element, after it).
 * The capitals and small capitals come from the font, not from \MakeUppercase, which fails on what the first word
 * may contain (<c>, <sp>V/</sp>), nor from \scshape, where the font has no ℣.
 */
function gb_first_word_tex($style, $latin = true) {
	if($style == '' || $style == 'letter') return array('', '', '');
	$name = $style == 'syllable' ? 'firstsyllableinitial' : 'firstword';
	// Font features that replace the lower case letters (Latin, Greek, Cyrillic) with their capitals (gbcaps),
	// and that remove the accents: gbnoaccent, and gbnoacute for the letter with a combining accent (œ́)
	$accents = '';
	$noacute = $latin ? '\directlua{
	local data = {}
	for _, c in ipairs({0x152, 0x153, 0xC6, 0xE6}) do data[c] = {c, 0x301} end
	fonts.handlers.otf.addfeature({name = \'gbnoacute\', type = \'ligature\', prepend = true, data = data})
}
' : '';
	if($latin) {
		foreach(GB_SPELLING_ACCENTS as $c => $base) $accents .= '['.mb_ord($c).'] = '.mb_ord($base).', ';
	}
	if($style == 'sc') {
		$feature = $latin ? '+gbnoacute;+gbnoaccent;+smcp' : '+smcp';
		$preamble = $latin ? '\directlua{
	fonts.handlers.otf.addfeature({name = \'gbnoaccent\', type = \'substitution\', prepend = true, data = {'.$accents.'}})
}
' : '';
	} else {
		$feature = $latin ? '+gbnoacute;+gbcaps' : '+gbcaps';
		$preamble = '\directlua{
	local accents = {'.$accents.'}
	local caps = {}
	for _, r in ipairs({{0x41, 0x24F}, {0x370, 0x52F}, {0x1E00, 0x1FFF}}) do
		for c = r[1], r[2] do
			local u = unicode.utf8.byte(unicode.utf8.upper(unicode.utf8.char(accents[c] or c)))
			if u > c or c > u then caps[c] = u end
		end
	end
	fonts.handlers.otf.addfeature({name = \'gbcaps\', type = \'substitution\', prepend = true, data = caps})
}
';
	}
	return array($noacute.$preamble, '\grechangestyle{'.$name.'}{\addfontfeature{RawFeature={'.$feature."}}}\n", '\grechangestyle{'.$name."}{}\n");
}

/*
 * The syllables of the first word of a GABC split by gb_spelling_split(), as gregorio has it: the first syllables, up to
 * a space right after the notes. List of lists of text parts (a comment may cut a syllable), as keys of $parts;
 * empty when the first notes have no text: GregorioTeX gives no style then.
 * $next: with the next word too, when the first one is a single letter (O Sing), for the style 'letter'.
 */
function gb_first_word_syllables($parts, $next = false) {
	$syllables = array();
	$letters = 0;
	$syllable = array();
	foreach($parts as $k => $p) {
		if($p[0] == 'text') {
			// The next word
			if($syllables && !$syllable && preg_match('/^\s/u', $p[1]) && (!$next || $letters > 1)) break;
			if($p[1] > '') $syllable[] = $k;
			continue;
		}
		if($p[1] === '' || $p[1][0] != '(') continue; // a comment
		if(!$syllables) {
			if(preg_match('/^\(\s*[cf]b?[1-5](@[cf]b?[1-5])*\s*\)$/', $p[1])) { // the clef, and what is typed before it
				$syllable = array();
				continue;
			}
			if(trim(implode('', array_map(fn($n) => $parts[$n][1], $syllable))) === '') return array();
		}
		$syllables[] = $syllable;
		foreach(gb_first_word_pieces($parts, $syllable) as $piece) $letters += gb_first_word_is_letter($piece) ? 1 : 0;
		$syllable = array();
	}
	return $syllables;
}

// The pieces (gb_spelling_pieces) of a syllable, each with the key of its text part.
// An accent typed in TeX is a letter: K<v>\'y</v>
function gb_first_word_pieces($parts, $syllable) {
	$pieces = array();
	foreach($syllable as $n) {
		$t = preg_replace_callback('#<v>\{?\\\\\'\{?([aeiouyæœ])\}?\}?</v>#iu',
			fn($m) => array_flip(GB_SPELLING_ACCENTS)[$m[1]] ?? $m[1].GB_SPELLING_ACUTE, $parts[$n][1]);
		foreach(gb_spelling_pieces($t) as $piece) $pieces[] = array($piece[0], $piece[1], $n);
	}
	return $pieces;
}

// Whether a piece is a letter of the text
function gb_first_word_is_letter($piece) {
	return $piece[0] == 'c' && gb_spelling_base($piece[1]) > '';
}

// The GABC with the style in the text of its first word
function gb_first_word_gabc($gabc, $style, $initial, $latin = true) {
	$style = gb_first_word_effective($gabc, $style, $initial);
	if($style == '') return $gabc;
	$parts = gb_spelling_split(strtr($gabc, GB_SPELLING_SP));
	$sc = false; // in a <sc> of the contributor, which may go on over several syllables
	$done = false; // the letter after the initial is found
	foreach(gb_first_word_syllables($parts, $style == 'letter') as $i => $syllable) {
		if($done || ($i > 0 && $style == 'syllable')) break;
		$pieces = gb_first_word_syllable(gb_first_word_pieces($parts, $syllable), $style, $i == 0 && intval($initial) > 0, $latin, $sc, $done);
		foreach($syllable as $n) $parts[$n][1] = '';
		foreach($pieces as $piece) $parts[$piece[2]][1] .= $piece[1];
	}
	return strtr(implode('', array_column($parts, 1)), array_flip(GB_SPELLING_SP));
}

// The pieces of a syllable of the first word (gb_spelling_pieces) with the style; $has_initial: its first character is the initial;
// $done: whether the style 'letter' has found its letter in it
function gb_first_word_syllable($pieces, $style, $has_initial, $latin, &$sc, &$done) {
	// The characters, as gregorio counts them: a <sp> or a <v> is one, and so is a space, except at the start
	$chars = array();
	$brace = false;
	$started = false;
	foreach($pieces as $n => $p) {
		if(!$started && preg_match('/^\s+$/u', $p[1])) continue;
		$started = true;
		if($p[0] == 'm') {
			if(!$chars && $p[1] == '{') $brace = true;
		} elseif(!preg_match('/^(<alt>|\[)/', $p[1])) {
			$chars[] = $n;
		}
	}
	// No initial is taken from a syllable that starts with a brace
	if($has_initial && !$brace) array_shift($chars);
	if($style == 'letter') $chars = array_filter($chars, fn($n) => gb_first_word_is_letter($pieces[$n]));
	if($style == 'letter' || $style == 'syllable') $chars = array_slice($chars, 0, 1);
	$done = $style == 'letter' && $chars;
	if($latin) {
		foreach($chars as $n) {
			if($pieces[$n][0] == 'c') $pieces[$n][1] = gb_spelling_deaccent_char($pieces[$n][1]);
		}
	}
	if($style != 'sc') {
		foreach($chars as $n) {
			if($pieces[$n][0] == 'c') $pieces[$n][1] = gb_first_word_upper($pieces[$n][1]);
		}
		return $pieces;
	}
	// Small capitals: from the first to the last lower case letter, but not across a tag or a character kept as is, nor in a <sc>
	$run = array();
	$runs = array();
	foreach($pieces as $n => $p) {
		$is_brace = $p[1] == '{' || $p[1] == '}';
		if($p[1] == '<sc>' || $p[1] == '</sc>') $sc = $p[1] == '<sc>';
		if($is_brace || ($p[0] == 'c' && in_array($n, $chars, true))) {
			if(!$sc) $run[] = $n;
		} elseif($run) {
			$runs[] = $run;
			$run = array();
		}
	}
	if($run) $runs[] = $run;
	foreach($runs as $run) {
		foreach(gb_first_word_sc_ranges($run, $pieces) as $r) {
			$pieces[$r[0]][1] = '<sc>'.$pieces[$r[0]][1];
			$pieces[$r[1]][1] .= '</sc>';
		}
	}
	return $pieces;
}

// Where to put <sc> in a run of characters and braces: around it from its first to its last lower case letter when the braces
// inside are paired, else around the letters between the braces. List of array(first, last) piece.
function gb_first_word_sc_ranges($run, $pieces) {
	$letters = array_keys(array_filter($run, fn($n) => gb_first_word_is_lower($pieces[$n][1])));
	if(!$letters) return array();
	$from = $letters[0];
	$to = end($letters);
	while($from > 0 && $pieces[$run[$from - 1]][1] == '{') $from--;
	while($to < count($run) - 1 && $pieces[$run[$to + 1]][1] == '}') $to++;
	$braces = '';
	for($i = $from; $i <= $to; $i++) if(in_array($pieces[$run[$i]][1], array('{', '}'), true)) $braces .= $pieces[$run[$i]][1];
	if($braces === '' || $braces === '{}') return array(array($run[$from], $run[$to]));
	$ranges = array();
	$part = array();
	foreach(array_merge($run, array(null)) as $n) {
		if($n !== null && $pieces[$n][1] != '{' && $pieces[$n][1] != '}') {
			$part[] = $n;
			continue;
		}
		if($part) $ranges = array_merge($ranges, gb_first_word_sc_ranges($part, $pieces));
		$part = array();
	}
	return $ranges;
}

function gb_first_word_is_lower($c) {
	return isset(GB_SPELLING_SP_BASE[$c]) || preg_match('/^\p{Ll}/u', $c);
}

// A character in capitals; the ligatures of gregorio (<sp>'ae</sp>) as Unicode characters
function gb_first_word_upper($c) {
	if(isset(GB_SPELLING_SP_BASE[$c])) {
		$c = GB_SPELLING_SP_BASE[$c].(gb_spelling_is_accented($c) ? GB_SPELLING_ACUTE : '');
		if($c === 'æ'.GB_SPELLING_ACUTE) $c = 'ǽ';
	}
	return mb_convert_case($c, MB_CASE_UPPER_SIMPLE, 'UTF-8');
}
