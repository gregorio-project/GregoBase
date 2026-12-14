<?php
# This stops WordPress from complaining about array post fields
$mypost = $_POST;
$_POST = array();
#
include('include/db.php');
include('include/txt.php');
include('include/sources.php');
require_once('include/readonly.php');
require_once('include/render_queue.php');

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

if(array_key_exists("id", $_GET)||array_key_exists("id", $mypost)) {
	$id = array_key_exists("id", $_GET)?intval($_GET['id']):intval($mypost['id']);
} else {
	$id = '0';
}
$sql = 'SELECT * FROM '.db('chants').' WHERE id = ?';
$req = db_query($sql, [intval($id)]);
$c = $req->fetch();
if(!$c && $id != '0') {
	die('Wrong id');
}
if(!$c) { // new score: empty fields
	$c = array_fill_keys(array('id','cantusid','version','language','incipit','initial','office-part','mode','mode_var','transcriber','commentary','headers','gabc','gabc_verses','tex_verses','remarks','copyrighted','duplicateof'), null);
}
$c_s = array();
$sql = 'SELECT * FROM '.db('chant_sources').' WHERE chant_id = ?';
$req = db_query($sql, [intval($id)]);
while ($s = $req->fetch()) {
	$c_s[] = $s;
}
if($id == 0 && array_key_exists('source', $_GET) && array_key_exists('page', $_GET)) {
	$c_s[] = ['source' => intval($_GET['source']), 'page' => trim((string)$_GET['page']), 'sequence' => 0, 'extent' => 1];
}
$tags = array();
$sql = 'SELECT * FROM '.db('chant_tags').' WHERE chant_id = ?';
$req = db_query($sql, [intval($id)]);
while ($t = $req->fetch()) {
	$sql1 = 'SELECT * FROM '.db('tags').' WHERE id = ?';
	$req1 = db_query($sql1, [intval($t['tag_id'])]);
	$tt = $req1->fetch();
	$tags[] = $tt['tag'];
}
sort($tags, SORT_NATURAL | SORT_FLAG_CASE);

$title = $c['incipit']?$c['incipit']:'New score';
include('include/header.php');

if(GB_READONLY) {
	echo '<p><a href="'.($id ? u('chant/'.$id) : u('scores')).'">Back</a></p>';
} elseif(!$logged_in) {
	echo '<p>Please <a href="'.h(u('login', array('redirect_to' => gb_current_path()))).'">login</a></p>';
} elseif(count($mypost) > 0 && !csrf_check($mypost, 'edit-'.$id)) {
	echo '<p>Your session has expired or the form is invalid. Please <a href="'.u($id ? 'chant/'.$id.'/edit' : 'chant/new').'">try again</a>.</p>';
} elseif($id == '0' && count($mypost) > 0) {
	$gabc = array();
	for($i=0;$i<count($mypost['type'] ?? array());$i++) {
		if($mypost['content'][$i] > '') {
			$gabc[] = array($mypost['type'][$i],$mypost['content'][$i],array());
		}
	}
	if(count($gabc) == 0) {
		$mypost['gabc'] = NULL;
	} elseif(count($gabc) == 1 && $gabc[0][0] == 'gabc') {
		$mypost['gabc'] = str_replace('",[]]','",{}]', str_replace("\r","",json_encode($gabc[0][1], JSON_UNESCAPED_SLASHES)));
	} else {
		$mypost['gabc'] = str_replace('",[]]','",{}]', str_replace("\r","",json_encode($gabc, JSON_UNESCAPED_SLASHES)));
	}
	unset($mypost['type']);
	unset($mypost['content']);
	$s_p = array();
	for($i=0;$i<count($mypost['source'] ?? array());$i++) {
		if(intval($mypost['source'][$i]) != 0) {
			$s_p[] = array("chant_id" => (string)$id, "source" => (string)intval($mypost['source'][$i]), "page" => $mypost['page'][$i], "sequence" => $mypost['sequence'][$i], "extent" => $mypost['extent'][$i]);
		}
	}
	unset($mypost['source']);
	unset($mypost['page']);
	unset($mypost['sequence']);
	unset($mypost['extent']);
	$mypost['gabc_verses'] = str_replace("\r","",$mypost['gabc_verses'] ?? '');
	$mypost['tex_verses'] = str_replace("\r","",$mypost['tex_verses'] ?? '');
	$mypost = validate_chant_fields($mypost);

	$sql = 'INSERT into '.db('chants').' (`incipit`) VALUES (?)';
	db_exec($sql, [(string)($mypost['incipit'] ?? '')]);
	$id = db_insert_id();
	$mypost['id'] = $id;
	foreach(array('cantusid','version','language','office-part','mode','mode_var','commentary','initial','transcriber','gabc','gabc_verses','tex_verses','remarks') as $k) {
		if(($mypost[$k] ?? '') > '' && $mypost[$k] != "(c4)") {
			$sql = 'UPDATE '.db('chants').' SET `'.$k.'` = ? WHERE `id` = ?';
			db_exec($sql, [(string)($mypost[$k]), intval($id)]);
		}
	}
	foreach(array_keys(tag_ids($mypost['tags'] ?? array())) as $tid) {
		$sql = 'INSERT into '.db('chant_tags').' VALUES (?,?)';
		db_exec($sql, [intval($id), intval($tid)]);
	}
	foreach($s_p as $s) {
		$sql = 'INSERT into '.db('chant_sources').' VALUES (?,?,?,?,?)';
		db_exec($sql, [intval($id), intval($s['source']), (string)($s['page']), intval($s['sequence']), max(1,intval($s['extent']))]);
	}
	$t = time();
	$uid = intval($current_user->ID);
	$sql = 'INSERT into '.db('changesets').' VALUES (?,?,?, "Added to the database")';
	db_exec($sql, [intval($uid), intval($id), intval($t)]);
	if($mypost['gabc'] !== NULL && gb_render_worker_alive()) gb_render_request($id, $current_user->ID);
	header('Location: '.u('chant/'.$id));
} elseif(array_key_exists('comment',$mypost)) {
	$chgset = array_map('intval', explode('|',(string)($mypost['changeset'] ?? '')) + array(0, 0, 0));
	// Only the author of a changeset can describe it, for the chant being edited
	if($chgset[1] != $id || $chgset[2] != intval($current_user->ID)) {
		die('Wrong changeset');
	}
	$sql = 'UPDATE '.db('changesets').' SET `comment` = ?  WHERE `user_id` = ? AND `chant_id` = ? AND `time` = ?';
	db_exec($sql, [(string)($mypost['comment']), intval($chgset[2]), intval($chgset[1]), intval($chgset[0])]);
	foreach($mypost['fix'] ?? array() as $fix) {
		$sql = 'UPDATE '.db('pleasefix').' SET `fixed` = 1, `fixed_by` = ?, `fixed_time` = ?  WHERE `id` = ? AND `chant_id` = ?';
		db_exec($sql, [intval($chgset[2]), intval($chgset[0]), intval($fix), intval($id)]);
	}
	header('Location: '.u('chant/'.$id));
} elseif(count($mypost) > 0) {
	$gabc = array();
	for($i=0;$i<count($mypost['type'] ?? array());$i++) {
		if($mypost['content'][$i] > '') {
			$gabc[] = array($mypost['type'][$i],$mypost['content'][$i],array());
		}
	}
	if(count($gabc) == 0) {
		$mypost['gabc'] = NULL;
	} elseif(count($gabc) == 1 && $gabc[0][0] == 'gabc') {
		$mypost['gabc'] = json_encode($gabc[0][1], JSON_UNESCAPED_SLASHES);
	} else {
		$mypost['gabc'] = json_encode($gabc, JSON_UNESCAPED_SLASHES);
	}
	unset($mypost['type']);
	unset($mypost['content']);
	$s_p = array();
	for($i=0;$i<count($mypost['source'] ?? array());$i++) {
		if(intval($mypost['source'][$i]) != 0) {
			$s_p[] = array("chant_id" => (string)$id, "source" => (string)intval($mypost['source'][$i]), "page" => $mypost['page'][$i], "sequence" => $mypost['sequence'][$i], "extent" => $mypost['extent'][$i]);
		}
	}
	unset($mypost['source']);
	unset($mypost['page']);
	unset($mypost['sequence']);
	unset($mypost['extent']);
	$mypost['language'] ??= $c['language'];
	$mypost = validate_chant_fields($mypost);

	$new_tag_ids = tag_ids($mypost['tags'] ?? array());
	$new_tags = $new_tag_ids;
	sort($new_tags, SORT_NATURAL | SORT_FLAG_CASE); // values only, numbered from 0 like $tags
	unset($mypost['tags']);

	$fields = array('id','incipit','cantusid','version','language','office-part','mode','mode_var','commentary','initial','transcriber','gabc','gabc_verses','tex_verses','remarks');
	$old = array();
	$new = array();
	foreach($fields as $f) {
		$myfield = str_replace('",[]]','",{}]', str_replace("\r","",(string)($mypost[$f] ?? '')));
		if((string)$c[$f] !== (string)$myfield) {
			$old[$f] = $c[$f];
			$new[$f] = $myfield;
		}
	}
	if($c_s != $s_p || $new_tags != $tags || count($old) > 0) {
		$t = time();
		$uid = intval($current_user->ID);
		$chgset = $t.'|'.$id.'|'.$uid;
		$sql = 'INSERT into '.db('changesets').' VALUES (?,?,?, NULL)';
		db_exec($sql, [intval($uid), intval($id), intval($t)]);
		$mod = False;
		foreach($old as $k => $v) {
			$sql = 'INSERT into '.db('changes').' VALUES (?,?,?)';
			db_exec($sql, [(string)$chgset, (string)$k, (string)($v ?? '')]);
			$sql = 'UPDATE '.db('chants').' SET `'.$k.'` = ? WHERE `id` = ?';
			db_exec($sql, [(string)($new[$k]), intval($id)]);
			if(in_array($k, array('office-part','mode','mode_var','commentary','initial','gabc','gabc_verses','tex_verses'))) {
				$mod = True;
			}
		}
		if($new_tags != $tags) {
			$sql = 'DELETE FROM  '.db('chant_tags').' WHERE `chant_id` = ?';
			db_exec($sql, [intval($id)]);
			foreach(array_keys($new_tag_ids) as $tid) {
				$sql = 'INSERT into '.db('chant_tags').' VALUES (?,?)';
				db_exec($sql, [intval($id), intval($tid)]);
			}
			$sql = 'INSERT into '.db('changes').' VALUES (?,"tags",?)';
			db_exec($sql, [(string)$chgset, (string)(json_encode($tags, JSON_UNESCAPED_SLASHES))]);
		}
		if($c_s != $s_p) {
			$sql = 'DELETE FROM  '.db('chant_sources').' WHERE `chant_id` = ?';
			db_exec($sql, [intval($id)]);
			foreach($s_p as $s) {
				$sql = 'INSERT into '.db('chant_sources').' VALUES (?,?,?,?,?)';
				db_exec($sql, [intval($id), intval($s['source']), (string)($s['page']), intval($s['sequence']), intval($s['extent'])]);
			}
			$sql = 'INSERT into '.db('changes').' VALUES (?,"sources",?)';
			db_exec($sql, [(string)$chgset, (string)(json_encode($c_s, JSON_UNESCAPED_SLASHES))]);
		}
		echo '<form action="'.u('chant/'.$id.'/edit').'" method="post">'.csrf_field('edit-'.$id).'<input type="hidden" name="changeset" value="'.h($chgset).'" />';
		echo "<h4>Please describe your changes</h4>\n".'<input name="comment" style="width:640px" />'."<br />\n";
		$sql = 'SELECT * FROM '.db('pleasefix').' WHERE chant_id = ? AND fixed = 0';
		$req = db_query($sql, [intval($id)]);
		if($req->rowCount() > 0) {
			echo "<h4>Does it fix one of these problems?</h4>\n";
			$count = 0;
			while ($fix = $req->fetch()) {
				if($count > 0) echo "<hr />";
				echo '<p><input type="checkbox" name="fix[]" value="'.intval($fix['id']).'"> '.nl2br(htmlspecialchars($fix['pleasefix']))."</p>\n";
				$count++;
			}
		}
		echo '<input type="submit" /></form>';
		if($mod) {
			if(gb_render_worker_alive()) {
				gb_render_request($id, $current_user->ID);
			} else {
				echo '<img src="'.h(u('chant/'.$id.'/image', array('force' => 1))).'" width="1" height="1" alt="" />';
			}
		}
	} else {
		echo "<p>No changes made</p>";
	}
} else {
	$gabc = json_decode($c['gabc'] ?? '');
	if(is_string($gabc)) {
		$gabc = array(array('gabc', $gabc, array()),);
	} elseif(empty($gabc)) {
		$gabc = array(array('gabc', "(c4)", array()),);
	}
	$source_options = array();
	foreach ($sources as $k => $s) {
		$source_options[$k] = ($s['period']?$s['period']:$s['year']).' - '.$s['title'].' ('.$s['editor'].')';
	}
	// Images of the source pages, below the form
	$source_pages = array();
	foreach ($c_s as $s) {
		$src = $sources[$s['source']] ?? null;
		if($src && is_dir('./sources/'.$s['source']) && !(is_array($src['pages']) && !in_array($s['page'],$src['pages']))) {
			$images = array();
			for($i = 0; $i < max(1,$s['extent']); $i++) {
				$images[] = gb_base_path().'sources/'.$s['source'].'/'.((is_array($src['pages']) ? array_search($s['page'],$src['pages']) : null)+$i).'.png';
			}
			$source_pages[] = array('label_html' => "<i>".$src['title'].", ".$src['editor'].", ".$src['year']."</i>".($s['page']>''?", p. ".h($s['page']):''), 'images' => $images);
		}
	}
	template('chant_edit', array(
		'id' => $id,
		'c' => $c,
		'gabc' => $gabc,
		'tags' => $tags ? $tags : array(''),
		'chant_sources' => $c_s ? $c_s : array(array('source' => '0', 'page' => '', 'sequence' => '', 'extent' => '')),
		'source_options' => $source_options,
		'source_pages' => $source_pages,
		'usages' => $txt['usage'],
		'modes' => modes(),
	));
}

include('include/footer.php');
?>
