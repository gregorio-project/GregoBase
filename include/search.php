<?php
/*
 * Advanced search (/search): criteria on the fields of the chants, combined with AND and OR.
 *
 * Every field is searched for a part of its text ("quam spon" finds "Tamquam sponsus"), except the few that only
 * take some values (usage, mode, source...). The fields are listed in gb_search_fields(). AND goes before OR, as
 * usual: "A AND B OR C" is "(A AND B) OR C"; parentheses, at any depth, make it "A AND (B OR C)".
 *
 * Two things can't be searched in the GABC as it is stored, and are kept apart, in gregobase_chant_search
 * (deploy/schema/012-search.sql): the lyrics, and the melody as a sequence of intervals. A row is written when the
 * chant is saved (gb_chant_save). The data quality worker (deploy/quality-worker.php) writes the missing ones, and
 * those made by a former version of the rules below: after a change of these rules, increase GB_SEARCH_VERSION.
 */

require_once(__DIR__.'/txt.php');
require_once(__DIR__.'/gabc.php');
require_once(__DIR__.'/language.php');
require_once(__DIR__.'/functions.php');

const GB_SEARCH_VERSION = 1;
// Number of chants listed, and of criteria in a search, at most
const GB_SEARCH_LIMIT = 200;
const GB_SEARCH_MAX_CRITERIA = 20;
// Parentheses before and after a criterion
const GB_SEARCH_OPEN = array('', '(', '((', '(((');
const GB_SEARCH_CLOSE = array('', ')', '))', ')))');

// ---------------------------------------------------------------- lyrics and melody

// Spellings taken as the same, in lower case: Jesu/Iesu, vt/ut, cælum/caelum (the collation ignores the accents)
const GB_SEARCH_SPELLINGS = array('ǽ' => 'ae', 'æ' => 'ae', 'œ' => 'oe', 'j' => 'i', 'v' => 'u', 'đ' => 'd', "\u{0301}" => '');

function gb_search_fold($s) {
	return strtr(mb_strtolower((string)$s, 'UTF-8'), GB_SEARCH_SPELLINGS);
}

// A text as words separated by one space, without punctuation
function gb_search_words($s) {
	return trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', gb_search_fold($s)));
}

// The lyrics of a chant, one line for each GABC element and one for the verses
function gb_search_lyrics($c) {
	$gabcs = gb_chant_gabcs($c);
	if(($c['gabc_verses'] ?? '') > '') $gabcs[] = $c['gabc_verses'];
	return implode("\n", array_filter(array_map(fn($g) => gb_search_words(gb_gabc_lyrics($g)), $gabcs), 'strlen'));
}

/*
 * The notes of a GABC as heights in semitones from the C of the clef, so that the same melody gives the same
 * intervals under any clef. (c4) is assumed before the first clef.
 * A flat, sharp or natural holds as in the books: up to the next bar or the next word, or another sign on the note.
 * The repeated notes of a strophicus or a bivirga (hss, hvv) count as many times; the custos (f+) isn't a note.
 */
function gb_gabc_heights($gabc) {
	$heights = array();
	$clef = array('c', '', 4);
	$signs = array(); // note => -1, 0 or 1
	$sung = false;    // a note was met since the beginning of the word
	foreach(gb_spelling_split($gabc) as $p) {
		if($p[0] == 'text') {
			// A sign alone before a word, " (ix) Pa(i)", holds for this word
			if($sung && preg_match('/\s/', $p[1])) {
				$signs = array();
				$sung = false;
			}
			continue;
		}
		if($p[1] === '' || $p[1][0] != '(') continue; // header, comment
		$notes = preg_replace(array('/@\[([^\]]*)\]/', '/\[[^\]]*\]?/'), array('$1', ''), $p[1]);
		$notes = implode('', array_filter(explode('|', $notes), fn($i) => $i % 2 == 0, ARRAY_FILTER_USE_KEY)); // no NABC
		preg_match_all('/(?<![a-zA-Z])(?<clef>[cf])(?<flat>b?)(?<line>[1-5])|(?<on>[a-np])(?<sign>[xXyY#])|[a-np]\+|(?<note>[a-npA-NP])(?<repeat>s{2,3}|v{2,3})?|(?<bar>[,;:`])/', $notes, $tokens, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
		foreach($tokens as $t) {
			if($t['clef'] !== null) {
				$clef = array($t['clef'], $t['flat'], (int)$t['line']);
				$signs = array();
			} elseif($t['on'] !== null) {
				$signs[$t['on']] = array('x' => -1, 'y' => 0, '#' => 1)[strtolower($t['sign'])];
			} elseif($t['bar'] !== null) {
				$signs = array();
			} elseif($t['note'] !== null) {
				$note = strtolower($t['note']);
				// The letters go from a to n, then p; the lines of the staff are d, f, h, j and l
				$degree = strpos('abcdefghijklmnp', $note) - strpos('abcdefghijklmnp', 'dfhjl'[$clef[2] - 1]) + ($clef[0] == 'f' ? 3 : 0);
				$octave = (int)floor($degree / 7);
				$name = $degree - 7 * $octave; // 0 to 6: C to B
				$height = 12 * $octave + array(0, 2, 4, 5, 7, 9, 11)[$name] + ($signs[$note] ?? ($clef[1] == 'b' && $name == 6 ? -1 : 0));
				array_push($heights, ...array_fill(0, max(1, strlen((string)$t['repeat'])), $height));
				$sung = true;
			}
		}
	}
	return $heights;
}

// The intervals between heights, one character each: 0 (same note), A (a semitone up), B..., a (a semitone down), b...
function gb_search_intervals($heights) {
	$s = '';
	for($i = 1; $i < count($heights); $i++) {
		$n = max(-26, min(26, $heights[$i] - $heights[$i - 1]));
		$s .= $n == 0 ? '0' : chr($n > 0 ? 64 + $n : 96 - $n);
	}
	return $s;
}

// The melody of a chant, as intervals, one line for each GABC element (the verses follow the last one, with its clef)
function gb_search_melody($c) {
	$gabcs = gb_chant_gabcs($c);
	if(($c['gabc_verses'] ?? '') > '') $gabcs[] = array_pop($gabcs)."\n".$c['gabc_verses'];
	return implode("\n", array_filter(array_map(fn($g) => gb_search_intervals(gb_gabc_heights($g)), $gabcs), 'strlen'));
}

// The intervals of a melody typed in the search: notes alone, "(c4) h j j i j", or a piece of GABC, "(c4) Al(h)le(jj)"
function gb_search_melody_typed($s) {
	if(!preg_match('/\((?!\s*[cf]b?[1-5]\s*\))/', $s)) $s = '('.strtr($s, '()', '  ').')';
	return gb_search_intervals(gb_gabc_heights($s));
}

// Writes the lyrics and the melody of chant $id. The chant stays locked meanwhile, so that a save made at the same
// time by someone else is written after it.
function gb_search_index_chant($id) {
	global $pdo;
	$pdo->beginTransaction();
	$c = db_row('SELECT gabc, gabc_verses FROM '.db('chants').' WHERE id = ? LOCK IN SHARE MODE', [intval($id)]);
	if($c) {
		db_exec('REPLACE INTO '.db('chant_search').' (chant_id, version, lyrics, melody) VALUES (?, ?, ?, ?)',
			[intval($id), GB_SEARCH_VERSION, gb_search_lyrics($c), gb_search_melody($c)]);
	}
	$pdo->commit();
}

// Does the same for at most $limit chants that have no row, or one of another version. Returns their number.
function gb_search_index_missing($limit = 200) {
	$ids = db_column('SELECT c.id FROM '.db('chants').' c LEFT JOIN '.db('chant_search').' s ON s.chant_id = c.id AND s.version = ?
		WHERE s.chant_id IS NULL ORDER BY c.id LIMIT '.intval($limit), [GB_SEARCH_VERSION]);
	foreach($ids as $id) gb_search_index_chant($id);
	return count($ids);
}

// ---------------------------------------------------------------- criteria

/*
 * The fields, by name (in the address: /search?field[]=<name>&q[]=...), each with its label and:
 *   'sql'      function of the text typed giving the condition, array(SQL, parameters), or a message when the text
 *              isn't valid (gregobase_chants is c, gregobase_chant_search is s);
 *   'values'   the values it can take, value => label, for a field that isn't a free text;
 *   'suggestions' the names suggested while typing: tags or versions (app/suggestions.php);
 *   'example'  shown in the empty field.
 * The sources are those of include/sources.php, loaded by the page.
 */
function gb_search_fields() {
	global $txt, $sources;
	// The names of the sources are HTML (<sup>th</sup>)
	$source_labels = array_map(fn($s) => html_entity_decode(strip_tags(($s['period'] ? $s['period'] : $s['year']).' - '.$s['title'].' ('.$s['editor'].')'), ENT_QUOTES, 'UTF-8'), $sources ?? array());
	$text = fn($column) => fn($q) => gb_search_text($column, $q);
	$value = fn($column) => fn($q) => $q === 'none' ? array("COALESCE(c.`$column`, '') = ''", array()) : array("c.`$column` = ?", array($q));
	return array(
		'incipit' => array('label' => 'Incipit', 'sql' => $text('incipit')),
		'lyrics' => array('label' => 'Lyrics', 'example' => 'quam spon', 'sql' => 'gb_search_lyrics_sql'),
		'melody' => array('label' => 'Melody', 'example' => '(c4) h j j i j', 'sql' => 'gb_search_melody_sql'),
		'usage' => array('label' => 'Usage', 'values' => $txt['usage'] + array('none' => 'No usage'), 'sql' => $value('office-part')),
		'mode' => array('label' => 'Mode', 'values' => modes() + array('none' => 'No mode'), 'sql' => $value('mode')),
		'ending' => array('label' => 'Mode ending', 'sql' => $text('mode_var')),
		'version' => array('label' => 'Version', 'suggestions' => 'versions', 'sql' => $text('version')),
		'language' => array('label' => 'Language', 'values' => GB_LANGUAGES, 'sql' => fn($q) => array('FIND_IN_SET(?, c.language)', array($q))),
		'source' => array('label' => 'Source', 'values' => $source_labels + array('none' => 'No source'), 'sql' => 'gb_search_source_sql'),
		'tag' => array('label' => 'Tag', 'suggestions' => 'tags', 'sql' => 'gb_search_tag_sql'),
		'cantusid' => array('label' => 'Cantus ID', 'sql' => $text('cantusid')),
		'commentary' => array('label' => 'Commentary', 'sql' => $text('commentary')),
		'transcriber' => array('label' => 'Transcriber', 'sql' => $text('transcriber')),
		'remarks' => array('label' => 'Remarks', 'sql' => $text('remarks')),
		'gabc' => array('label' => 'GABC', 'example' => 'spon(fg)', 'sql' => 'gb_search_gabc_sql'),
		'gabc-verses' => array('label' => 'Hymn verses (GABC)', 'sql' => fn($q) => array('c.gabc_verses COLLATE utf8mb4_bin LIKE ?', array(gb_search_like($q)))),
		'tex-verses' => array('label' => 'Hymn verses (TeX)', 'sql' => $text('tex_verses')),
		'id' => array('label' => 'Number', 'sql' => fn($q) => ctype_digit($q) ? array('c.id = ?', array((int)$q)) : 'the number of a score has only digits'),
		'duplicateof' => array('label' => 'Duplicate of', 'example' => 'number of a score; -1: deleted',
			'sql' => fn($q) => preg_match('/^(-1|\d+)$/', $q) ? array('c.duplicateof = ?', array((int)$q)) : 'the number of a score, or -1 for the deleted scores'),
		'copyrighted' => array('label' => 'Under copyright', 'values' => array('1' => 'Yes', '0' => 'No'), 'sql' => $value('copyrighted')),
	);
}

// Pattern of LIKE for the texts that contain $q
function gb_search_like($q) {
	return '%'.addcslashes($q, '%_\\').'%';
}

// A column (of the chants, or the one given in SQL) that contains $q, without regard to case, accents and GB_SEARCH_SPELLINGS
function gb_search_text($column, $q, $sql = null) {
	$sql = 'LOWER('.($sql ?? "c.`$column`").')';
	foreach(GB_SEARCH_SPELLINGS as $from => $to) $sql = "REPLACE($sql, '$from', '$to')";
	return array($sql.' LIKE ?', array(gb_search_like(gb_search_fold($q))));
}

function gb_search_source_sql($q) {
	$sql = 'EXISTS (SELECT 1 FROM '.db('chant_sources').' cs WHERE cs.chant_id = c.id';
	return $q === 'none' ? array('NOT '.$sql.')', array()) : array($sql.' AND cs.source = ?)', array((int)$q));
}

function gb_search_tag_sql($q) {
	list($sql, $params) = gb_search_text('tag', $q, 't.tag');
	return array('c.id IN (SELECT ct.chant_id FROM '.db('chant_tags').' ct JOIN '.db('tags').' t ON t.id = ct.tag_id WHERE '.$sql.')', $params);
}

function gb_search_lyrics_sql($q) {
	$words = gb_search_words($q);
	return $words === '' ? 'no word in it' : array('s.lyrics LIKE ?', array(gb_search_like($words)));
}

function gb_search_melody_sql($q) {
	$intervals = gb_search_melody_typed($q);
	return $intervals === '' ? 'type at least two notes in GABC, after their clef: (c4) h j j i j' : array('s.melody LIKE ?', array(gb_search_like($intervals)));
}

/*
 * The GABC as typed (case and accents matter: g and G aren't the same note). The column holds JSON, a string or a
 * list of [type, content, {}] (gb_gabc_value): the list is made into one string, then decoded. The first condition,
 * on the JSON as it is, is true for all the chants found, and for a few others: it only spares decoding them all.
 */
function gb_search_gabc_sql($q) {
	$sql = 'c.gabc';
	foreach(array('[["gabc","' => '"', '[["tex","' => '"', '",{}],["gabc","' => '\n', '",{}],["tex","' => '\n', '",{}]]' => '"') as $from => $to) {
		$sql = "REPLACE($sql, '$from', '".addcslashes($to, '\\')."')";
	}
	$json = substr((string)json_encode($q, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 1, -1);
	return array("(c.gabc COLLATE utf8mb4_bin LIKE ? AND JSON_UNQUOTE($sql) COLLATE utf8mb4_bin LIKE ?)", array(gb_search_like($json), gb_search_like($q)));
}

// The values of a field meant by $q: this value, or else those whose label contains it (typed without JavaScript)
function gb_search_values($values, $q) {
	if(isset($values[$q])) return array($q);
	return array_map('strval', array_keys(array_filter($values, fn($label) => mb_stripos((string)$label, $q) !== false)));
}

/*
 * The criteria of an address, the empty ones included: list of array('op' => 'AND' or 'OR', 'open' => parentheses
 * opened before it, 'field' => name, 'q' => text, 'close' => parentheses closed after it), e.g. '((' or ''.
 */
function gb_search_criteria($get) {
	$criteria = array();
	$fields = gb_search_fields();
	foreach((array)($get['q'] ?? array()) as $i => $q) {
		$c = array();
		foreach(array('op', 'open', 'field', 'close') as $k) $c[$k] = is_string($get[$k][$i] ?? null) ? $get[$k][$i] : '';
		if(!is_string($q) || !isset($fields[$c['field']])) continue;
		$criteria[] = array(
			'op' => $c['op'] === 'OR' ? 'OR' : 'AND',
			'open' => in_array($c['open'], GB_SEARCH_OPEN, true) ? $c['open'] : '',
			'field' => $c['field'],
			'q' => trim(mb_scrub($q, 'UTF-8')),
			'close' => in_array($c['close'], GB_SEARCH_CLOSE, true) ? $c['close'] : '',
		);
	}
	return $criteria;
}

// The condition of one criterion: array(SQL, parameters, the criterion in words), or a message when it isn't valid
function gb_search_condition($name, $q) {
	$field = gb_search_fields()[$name];
	$values = isset($field['values']) ? gb_search_values($field['values'], $q) : array($q);
	if(!$values) return $field['label'].' "'.$q.'": not one of its values.';
	$conditions = array();
	foreach($values as $v) {
		$condition = call_user_func($field['sql'], $v);
		if(!is_array($condition)) return $field['label'].' "'.$q.'": '.$condition.'.';
		$conditions[] = $condition;
	}
	return array('('.implode(' OR ', array_column($conditions, 0)).')', array_merge(...array_column($conditions, 1)),
		$field['label'].' "'.($field['values'][$q] ?? $q).'"');
}

/*
 * Conditions (gb_search_condition) joined by $op, as another one; null when there is none. In the words, only the
 * parentheses that help: around an AND in an OR, and an OR in an AND. The 4th element is the operator it was joined by.
 */
function gb_search_join($op, $conditions) {
	if(count($conditions) < 2) return $conditions[0] ?? null;
	$words = array_map(fn($c) => isset($c[3]) && $c[3] !== $op ? '('.$c[2].')' : $c[2], $conditions);
	return array('('.implode(" $op ", array_column($conditions, 0)).')', array_merge(...array_column($conditions, 1)), implode(" $op ", $words), $op);
}

/*
 * The condition of a search: array(SQL, parameters, errors, the search in words), the SQL being null when there is
 * nothing to search or an error. The criteria without text are left out, but not their parentheses, nor their OR.
 * The duplicates and the soft-deleted chants are left out, as in the other lists, unless a criterion is about them.
 */
function gb_search_where($criteria) {
	$errors = array();
	// The parentheses opened, the whole search being the first one: each is a list of groups (joined by OR) of
	// conditions (joined by AND)
	$stack = array(array(array()));
	$end = function() use (&$stack) {
		$groups = array_map(fn($g) => gb_search_join('AND', $g), array_pop($stack));
		return gb_search_join('OR', array_values(array_filter($groups)));
	};
	$n = 0;
	foreach($criteria as $c) {
		if($c['op'] == 'OR') $stack[array_key_last($stack)][] = array();
		foreach(str_split($c['open']) as $p) if($p === '(') $stack[] = array(array());
		$add = array();
		if($c['q'] !== '') {
			$n++;
			$condition = gb_search_condition($c['field'], $c['q']);
			if(is_array($condition)) $add[] = $condition;
			else $errors[] = $condition;
		}
		foreach(str_split('.'.$c['close']) as $p) {
			if($p === ')') {
				if(count($stack) == 1) {
					$errors[] = 'A parenthesis is closed without having been opened.';
					break 2;
				}
				$add = array_filter(array($end()));
			}
			$top = array_key_last($stack);
			array_push($stack[$top][array_key_last($stack[$top])], ...$add);
		}
	}
	if(!$errors && count($stack) > 1) $errors[] = 'A parenthesis isn\'t closed.';
	if($n > GB_SEARCH_MAX_CRITERIA) $errors[] = 'At most '.GB_SEARCH_MAX_CRITERIA.' criteria.';
	$condition = $errors ? null : $end();
	if(!$condition) return array(null, array(), $errors, '');
	$duplicates = array_filter($criteria, fn($c) => $c['field'] == 'duplicateof' && $c['q'] !== '');
	return array($condition[0].($duplicates ? '' : ' AND c.duplicateof IS NULL'), $condition[1], array(), $condition[2]);
}

// The chants found, the first GB_SEARCH_LIMIT ones by incipit: array(rows, number of all the chants found)
function gb_search($where, $params) {
	$chants = db_all('SELECT c.id, c.incipit, c.version, c.`office-part`, c.mode, c.mode_var, c.duplicateof, c.gabc > \'\' AS has_gabc, COUNT(*) OVER () AS total
		FROM '.db('chants').' c LEFT JOIN '.db('chant_search').' s ON s.chant_id = c.id
		WHERE '.$where.' ORDER BY c.incipit, c.id LIMIT '.GB_SEARCH_LIMIT, $params);
	usort($chants, 'custom_cmp');
	return array($chants, (int)($chants[0]['total'] ?? 0));
}
