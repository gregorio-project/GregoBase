<?php
/*
 * Writing a chant: the one way to add a score or change one, used by the edit form (app/chant_edit.php)
 * and by the write API. Every change goes through a changeset (gregobase_changesets), with the former
 * value of each changed field in gregobase_changes, so the history keeps everything.
 *
 *   gb_chant_load($id)                          the chant, its sources and its tags, as stored
 *   gb_chant_save($id, $input, $user_id, $meta) adds ($id = 0) or changes a chant, in one transaction
 *   gb_chant_revision($loaded)                  short fingerprint of the stored chant, to detect a change
 *
 * $input holds the fields of gregobase_chants that are given (the others are left as they are when
 * changing a chant), plus 'tags' (list of names) and 'sources' (list of source/page/sequence/extent),
 * and 'gabc' already in its stored form (gb_gabc_value()).
 * With $meta['dry_run'], everything is written inside the transaction, then rolled back: the result
 * says exactly what would change, and nothing does.
 */

require_once(__DIR__.'/render_queue.php');
require_once(__DIR__.'/quality.php');
require_once(__DIR__.'/search.php');

// Fields of gregobase_chants a contributor can change (id, copyrighted and duplicateof aside)
const GB_CHANT_FIELDS = array('incipit','cantusid','version','language','office-part','mode','mode_var','commentary','initial','first_word','transcriber','gabc','gabc_verses','tex_verses','remarks');
// Fields whose change needs a new rendering of the score
const GB_CHANT_RENDER_FIELDS = array('office-part','mode','mode_var','commentary','initial','first_word','gabc','gabc_verses','tex_verses');

// The chant $id as stored: array('chant' => row, 'sources' => list of rows, 'tags' => sorted names), or null
function gb_chant_load($id) {
	$c = db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [intval($id)]);
	if(!$c) return null;
	$sources = db_all('SELECT * FROM '.db('chant_sources').' WHERE chant_id = ?', [intval($id)]);
	$tags = db_column('SELECT t.tag FROM '.db('chant_tags').' ct JOIN '.db('tags').' t ON t.id = ct.tag_id WHERE ct.chant_id = ?', [intval($id)]);
	sort($tags, SORT_NATURAL | SORT_FLAG_CASE);
	return array('chant' => $c, 'sources' => $sources, 'tags' => $tags);
}

// Fingerprint of a chant as stored (fields, tags, sources): it changes with any change to the chant.
// A write through the API gives the revision it started from, and is refused if the chant has changed since.
function gb_chant_revision($loaded) {
	$c = $loaded['chant'];
	$fields = array();
	foreach(array_merge(GB_CHANT_FIELDS, array('copyrighted', 'duplicateof')) as $f) $fields[$f] = (string)($c[$f] ?? '');
	$sources = array();
	foreach($loaded['sources'] as $s) $sources[] = array((string)$s['source'], (string)$s['page'], (string)$s['sequence'], (string)$s['extent']);
	sort($sources);
	return substr(hash('sha256', json_encode(array($fields, $loaded['tags'], $sources), JSON_UNESCAPED_UNICODE)), 0, 16);
}

// The chant has changed since the revision a write started from
class GbChantConflict extends RuntimeException {
	public $revision;
	public function __construct($revision) {
		parent::__construct('The chant has changed since the revision you started from (current revision: '.$revision.')');
		$this->revision = $revision;
	}
}

// Stored form of the gabc column, from a list of elements array(type, content):
// NULL when there is none, a JSON string for one GABC alone, else a JSON list of [type, content, {}]
function gb_gabc_value($elements) {
	$gabc = array();
	foreach($elements as $e) {
		if((string)($e[1] ?? '') > '') $gabc[] = array((string)$e[0], (string)$e[1], array());
	}
	if(count($gabc) == 0) return null;
	$v = (count($gabc) == 1 && $gabc[0][0] == 'gabc') ? $gabc[0][1] : $gabc;
	return gb_clean_field(json_encode($v, JSON_UNESCAPED_SLASHES));
}

// A field as it is stored: no carriage returns, an empty JSON object for the options of an element
function gb_clean_field($v) {
	return str_replace('",[]]', '",{}]', str_replace("\r", '', (string)$v));
}

// Tags typed in the form, as tag id => tag name, each tag once. Unknown tags are created.
// Two names are the same tag when MariaDB compares them as equal (the tags table ignores case,
// accents and trailing spaces), so "Sanctus" and "sánctus " give one tag, with its stored name.
// A chant can't have the same tag twice (primary key of chant_tags).
function tag_ids($names) {
	$ids = array();
	foreach($names as $t) {
		$t = trim((string)$t);
		if($t === '') continue;
		$tt = db_row('SELECT * FROM '.db('tags').' WHERE tag = ?', [$t]);
		if(!$tt) {
			db_exec('INSERT into '.db('tags').' (`tag`) VALUES (?)', [$t]);
			$tt = array('id' => db_insert_id(), 'tag' => $t);
		}
		$ids[intval($tt['id'])] = $tt['tag'];
	}
	return $ids;
}

// Sources of a chant as given: rows with a source, as the form sends them; an empty sequence is 0 (not given), an empty extent 1
function gb_chant_sources_input($id, $sources) {
	$s_p = array();
	foreach($sources as $s) {
		if(intval($s['source'] ?? 0) != 0) {
			$s_p[] = array('chant_id' => (string)$id, 'source' => (string)intval($s['source']), 'page' => (string)($s['page'] ?? ''),
				'sequence' => trim((string)($s['sequence'] ?? '')) === '' ? '0' : (string)$s['sequence'],
				'extent' => trim((string)($s['extent'] ?? '')) === '' ? '1' : (string)$s['extent']);
		}
	}
	return $s_p;
}

// Time of a new changeset of $user_id on $chant_id: now, or the next free second
// (a changeset is known by time|chant|user, so two in the same second would collide)
function gb_changeset_time($user_id, $chant_id) {
	$t = time();
	while(db_value('SELECT 1 FROM '.db('changesets').' WHERE user_id = ? AND chant_id = ? AND `time` = ?', [intval($user_id), intval($chant_id), $t])) {
		$t++;
	}
	return $t;
}

// New changeset; $meta may give its comment, and the token, agent and batch of an API write
function gb_changeset_insert($user_id, $chant_id, $comment, $meta = array()) {
	$t = gb_changeset_time($user_id, $chant_id);
	$cols = array('user_id' => intval($user_id), 'chant_id' => intval($chant_id), 'time' => $t, 'comment' => $comment);
	foreach(array('token_id', 'agent', 'batch_id') as $k) {
		if(isset($meta[$k])) $cols[$k] = $meta[$k];
	}
	db_exec('INSERT INTO '.db('changesets').' (`'.implode('`, `', array_keys($cols)).'`) VALUES ('.db_placeholders($cols).')', array_values($cols));
	return $t.'|'.intval($chant_id).'|'.intval($user_id);
}

/*
 * Adds a chant ($id = 0) or changes chant $id, for user $user_id.
 * $meta: 'comment' (of the changeset), 'dry_run', and 'token_id', 'agent', 'batch_id' for the API;
 * 'revision': the write is refused (GbChantConflict) if the chant isn't at this revision any more.
 * Returns array(
 *   'id' => chant id (0 for a new chant in a dry run), 'created' => bool, 'changed' => bool,
 *   'changeset' => 'time|chant|user' or null, 'changes' => field => array('old' => ..., 'new' => ...),
 *   'render' => bool (a new rendering is needed), 'dry_run' => bool)
 *   'revision' => revision of the chant after the write,
 *   'quality' => the data quality checks the chant fails, name => problems (include/quality.php): the write is
 *     made all the same)
 * Throws InvalidArgumentException when chant $id doesn't exist.
 */
function gb_chant_save($id, $input, $user_id, $meta = array()) {
	global $pdo;
	$id = intval($id);
	$dry = !empty($meta['dry_run']);

	foreach(array('gabc_verses', 'tex_verses') as $k) {
		if(array_key_exists($k, $input)) $input[$k] = str_replace("\r", '', (string)$input[$k]);
	}

	$pdo->beginTransaction();
	try {
		$current = null;
		if($id) {
			// The row stays locked until the end of the transaction: no other write in between
			if(!db_value('SELECT id FROM '.db('chants').' WHERE id = ? FOR UPDATE', [$id])) throw new InvalidArgumentException('No chant '.$id);
			$current = gb_chant_load($id);
			if(isset($meta['revision']) && (string)$meta['revision'] !== gb_chant_revision($current)) {
				throw new GbChantConflict(gb_chant_revision($current));
			}
			$input['language'] ??= $current['chant']['language'];
			// Checked together: some styles of the first word need an initial
			$input['initial'] ??= $current['chant']['initial'];
			$input['first_word'] ??= $current['chant']['first_word'];
		}
		$input = validate_chant_fields($input);
		$result = $current ? gb_chant_update($current, $input, $user_id, $meta) : gb_chant_insert($input, $user_id, $meta);
		$result['revision'] = gb_chant_revision(gb_chant_load($result['id']));
		if($dry) {
			$result['quality'] = array_filter(gb_quality_run(db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [$result['id']])));
			// Without a change, the failures marked as acceptable stay so
			if(!$result['changed']) $result['quality'] = array_diff_key($result['quality'], array_flip(db_column('SELECT check_name FROM '.db('quality').' WHERE chant_id = ? AND waived = 1', [$result['id']])));
			$pdo->rollBack();
			if(!$current) {
				$result['id'] = 0;
				$result['revision'] = null;
				foreach($result['changes']['sources']['new'] ?? array() as $i => $s) $result['changes']['sources']['new'][$i]['chant_id'] = '0';
			}
			$result['changeset'] = null;
		} else {
			$pdo->commit();
		}
	} catch(Throwable $e) {
		if($pdo->inTransaction()) $pdo->rollBack();
		throw $e;
	}
	$result['dry_run'] = $dry;
	// Once the chant is saved: a check that fails never stops a write. A change lists again the failures
	// that were marked as acceptable.
	if(!$dry && $result['changed']) gb_quality_unwaive_chant($result['id']);
	if(!$dry) $result['quality'] = gb_quality_check_chant($result['id']);
	if(!$dry && $result['changed']) gb_search_index_chant($result['id']);
	// The check of the sources also concerns the scores on the same pages, before and after a change
	// of its sources or of its incipit
	if(!$dry && (isset($result['changes']['sources']) || isset($result['changes']['incipit']))) {
		$s = $result['changes']['sources'] ?? array('old' => array(), 'new' => gb_chant_load($result['id'])['sources']);
		$rows = array_merge($s['old'], $s['new']);
		foreach(gb_quality_sources_neighbours($result['id'], $rows) as $n) gb_quality_recheck('sources', $n);
	}
	if(!$dry && $result['render'] && gb_render_worker_alive()) gb_render_request($result['id'], $user_id);
	return $result;
}

function gb_chant_insert($input, $user_id, $meta) {
	db_exec('INSERT into '.db('chants').' (`incipit`) VALUES (?)', [(string)($input['incipit'] ?? '')]);
	$id = db_insert_id();
	$changes = array();
	foreach(GB_CHANT_FIELDS as $k) {
		if($k == 'incipit') {
			$changes[$k] = array('old' => null, 'new' => (string)($input[$k] ?? ''));
		} elseif(($input[$k] ?? '') > '' && $input[$k] != "(c4)") {
			db_exec('UPDATE '.db('chants').' SET `'.$k.'` = ? WHERE `id` = ?', [(string)$input[$k], $id]);
			$changes[$k] = array('old' => null, 'new' => (string)$input[$k]);
		}
	}
	$tags = tag_ids($input['tags'] ?? array());
	foreach(array_keys($tags) as $tid) {
		db_exec('INSERT into '.db('chant_tags').' VALUES (?,?)', [$id, intval($tid)]);
	}
	if($tags) $changes['tags'] = array('old' => array(), 'new' => array_values($tags));
	$s_p = gb_chant_sources_input($id, $input['sources'] ?? array());
	foreach($s_p as $s) {
		db_exec('INSERT into '.db('chant_sources').' VALUES (?,?,?,?,?)', [$id, intval($s['source']), (string)$s['page'], intval($s['sequence']), max(1, intval($s['extent']))]);
	}
	if($s_p) $changes['sources'] = array('old' => array(), 'new' => $s_p);
	$chgset = gb_changeset_insert($user_id, $id, $meta['comment'] ?? 'Added to the database', $meta);
	return array('id' => $id, 'created' => true, 'changed' => true, 'changeset' => $chgset, 'changes' => $changes,
		'render' => ($input['gabc'] ?? null) !== null);
}

function gb_chant_update($current, $input, $user_id, $meta) {
	$c = $current['chant'];
	$id = intval($c['id']);
	$tags = $current['tags'];
	$c_s = $current['sources'];

	$new_tag_ids = array_key_exists('tags', $input) ? tag_ids($input['tags']) : null;
	$new_tags = $new_tag_ids === null ? $tags : array_values($new_tag_ids);
	sort($new_tags, SORT_NATURAL | SORT_FLAG_CASE);
	$s_p = array_key_exists('sources', $input) ? gb_chant_sources_input($id, $input['sources']) : $c_s;

	$old = array();
	$new = array();
	foreach(GB_CHANT_FIELDS as $f) {
		if(!array_key_exists($f, $input)) continue;
		$myfield = gb_clean_field($input[$f] ?? '');
		if((string)$c[$f] !== $myfield) {
			$old[$f] = $c[$f];
			$new[$f] = $myfield;
		}
	}
	$result = array('id' => $id, 'created' => false, 'changed' => false, 'changeset' => null, 'changes' => array(), 'render' => false);
	if($c_s == $s_p && $new_tags == $tags && count($old) == 0) return $result;

	$chgset = gb_changeset_insert($user_id, $id, $meta['comment'] ?? null, $meta);
	foreach($old as $k => $v) {
		db_exec('INSERT into '.db('changes').' VALUES (?,?,?)', [$chgset, (string)$k, (string)($v ?? '')]);
		db_exec('UPDATE '.db('chants').' SET `'.$k.'` = ? WHERE `id` = ?', [(string)$new[$k], $id]);
		$result['changes'][$k] = array('old' => $v, 'new' => $new[$k]);
		if(in_array($k, GB_CHANT_RENDER_FIELDS)) $result['render'] = true;
	}
	if($new_tags != $tags) {
		db_exec('DELETE FROM '.db('chant_tags').' WHERE `chant_id` = ?', [$id]);
		foreach(array_keys($new_tag_ids) as $tid) {
			db_exec('INSERT into '.db('chant_tags').' VALUES (?,?)', [$id, intval($tid)]);
		}
		db_exec('INSERT into '.db('changes').' VALUES (?,"tags",?)', [$chgset, (string)json_encode($tags, JSON_UNESCAPED_SLASHES)]);
		$result['changes']['tags'] = array('old' => $tags, 'new' => $new_tags);
	}
	if($c_s != $s_p) {
		db_exec('DELETE FROM '.db('chant_sources').' WHERE `chant_id` = ?', [$id]);
		foreach($s_p as $s) {
			db_exec('INSERT into '.db('chant_sources').' VALUES (?,?,?,?,?)', [$id, intval($s['source']), (string)$s['page'], intval($s['sequence']), intval($s['extent'])]);
		}
		db_exec('INSERT into '.db('changes').' VALUES (?,"sources",?)', [$chgset, (string)json_encode($c_s, JSON_UNESCAPED_SLASHES)]);
		$result['changes']['sources'] = array('old' => $c_s, 'new' => $s_p);
	}
	$result['changed'] = true;
	$result['changeset'] = $chgset;
	return $result;
}
