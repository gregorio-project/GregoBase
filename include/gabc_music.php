<?php
/*
 * Musical content of a chant, counted sign by sign, so that a write can be refused when it would
 * remove music. An automatic correction that "cleans" a lone (.) or (') can't tell a typo from a
 * text full stop or a lost note: such signs are reported for a person to look at, never deleted.
 *
 *   gb_music_counts($gabc_column, $gabc_verses)   kind of sign => number
 *   gb_music_lost($before, $after)                kind of sign => number removed (only the decreases)
 *
 * Only the GABC inside parentheses counts (not the text, not the TeX elements); attributes [..]
 * count as one sign each, NABC (after |) is counted by its characters.
 */

const GB_MUSIC_KINDS = array(
	'clefs' => 'clefs',
	'notes' => 'notes',
	'episemas' => 'episemas (_ and \')',
	'dots' => 'punctum mora dots (.)',
	'quilismas' => 'quilismas (w)',
	'oriscus' => 'oriscus (o, O)',
	'virgas' => 'virgas (v, V)',
	'strophas' => 'strophas (s)',
	'liquescents' => 'liquescents (~ < >)',
	'accidentals' => 'accidentals (x y #, soft X Y)',
	'bars' => 'bars (, ; : `)',
	'attributes' => 'attributes ([...])',
	'nabc' => 'NABC characters',
);

// Groups in parentheses of a GABC text (the text of the lyrics is left out)
function gb_music_groups($gabc) {
	// Headers end at %%; without it, it's all score
	$p = strpos($gabc, "%%");
	if($p !== false) $gabc = substr($gabc, $p + 2);
	preg_match_all('/\(([^()]*)\)/', $gabc, $m);
	return $m[1];
}

// GABC texts of the gabc column (JSON string or list of [type, content, options]) and of the verses
function gb_music_texts($gabc_column, $gabc_verses = '') {
	$texts = array();
	$g = json_decode((string)$gabc_column, true);
	if(is_string($g)) {
		$texts[] = $g;
	} elseif(is_array($g)) {
		foreach($g as $e) {
			if(is_array($e) && ($e[0] ?? '') === 'gabc') $texts[] = (string)($e[1] ?? '');
		}
	}
	if((string)$gabc_verses !== '') $texts[] = (string)$gabc_verses;
	return $texts;
}

function gb_music_counts($gabc_column, $gabc_verses = '') {
	$n = array_fill_keys(array_keys(GB_MUSIC_KINDS), 0);
	foreach(gb_music_texts($gabc_column, $gabc_verses) as $text) {
		foreach(gb_music_groups($text) as $g) {
			$parts = explode('|', $g);
			$gabc = $parts[0];
			for($i = 1; $i < count($parts); $i++) {
				// Alternating GABC | NABC | GABC...: with nabc-lines 1, odd parts are NABC
				if($i % 2) $n['nabc'] += strlen(preg_replace('/\s+/', '', $parts[$i]));
				else $gabc .= ' '.$parts[$i];
			}
			$n['attributes'] += preg_match_all('/\[[^\]]*\]/', $gabc);
			$gabc = preg_replace('/\[[^\]]*\]/', ' ', $gabc);
			$n['clefs'] += preg_match_all('/(?<![a-z])[cf]b?[1-5]/', $gabc);
			$gabc = preg_replace('/(?<![a-z])[cf]b?[1-5]/', ' ', $gabc);
			$gabc = preg_replace('/z0|[zZ][+-]?/', ' ', $gabc); // custos and line breaks: layout, not counted
			// An accidental is written after its pitch (gx, gy, g#, soft flat gX and natural gY of gregorio 6.1):
			// that letter isn't a note
			$n['accidentals'] += preg_match_all('/[a-np][xyXY#]/', $gabc);
			$gabc = preg_replace('/[a-np][xyXY#]/', ' ', $gabc);
			$n['notes'] += preg_match_all('/[a-npA-NP]/', $gabc);
			$n['episemas'] += preg_match_all('/[_\']/', $gabc);
			$n['dots'] += substr_count($gabc, '.');
			$n['quilismas'] += preg_match_all('/w/', $gabc);
			$n['oriscus'] += preg_match_all('/[oO]/', $gabc);
			$n['virgas'] += preg_match_all('/[vV]/', $gabc);
			$n['strophas'] += preg_match_all('/s/', $gabc);
			$n['liquescents'] += preg_match_all('/[~<>]/', $gabc);
			$n['bars'] += preg_match_all('/[,;:`]/', $gabc);
		}
	}
	return $n;
}

// What would be lost: kind => number removed, for the kinds whose count goes down
function gb_music_lost($before, $after) {
	$lost = array();
	foreach($before as $k => $v) {
		if(($after[$k] ?? 0) < $v) $lost[$k] = $v - ($after[$k] ?? 0);
	}
	return $lost;
}

// The music changed (a sign moved, a pitch changed), even if nothing was removed
function gb_music_changed($old_gabc_column, $old_verses, $new_gabc_column, $new_verses) {
	$a = array();
	foreach(gb_music_texts($old_gabc_column, $old_verses) as $t) $a = array_merge($a, gb_music_groups($t));
	$b = array();
	foreach(gb_music_texts($new_gabc_column, $new_verses) as $t) $b = array_merge($b, gb_music_groups($t));
	return $a !== $b;
}
