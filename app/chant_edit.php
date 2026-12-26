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
require_once('include/chant_write.php');

// The fields of the form, as gb_chant_save() takes them: every field is given (an empty one is emptied),
// with the GABC elements, tags and sources from their lists of inputs
function chant_form_input($post, $c) {
	$input = array();
	foreach(GB_CHANT_FIELDS as $f) {
		if($f != 'gabc') $input[$f] = $post[$f] ?? '';
	}
	if(!isset($post['language'])) $input['language'] = $c['language'];
	if(!isset($post['first_word'])) $input['first_word'] = $c['first_word'];
	$elements = array();
	foreach($post['type'] ?? array() as $i => $type) {
		$elements[] = array($type, $post['content'][$i] ?? '');
	}
	$input['gabc'] = gb_gabc_value($elements);
	$input['tags'] = $post['tags'] ?? array();
	$input['sources'] = array();
	foreach($post['source'] ?? array() as $i => $source) {
		$input['sources'][] = array('source' => $source, 'page' => $post['page'][$i] ?? '', 'sequence' => $post['sequence'][$i] ?? '', 'extent' => $post['extent'][$i] ?? '');
	}
	return $input;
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
	$c = array_fill_keys(array('id','cantusid','version','language','incipit','initial','first_word','office-part','mode','mode_var','transcriber','commentary','headers','gabc','gabc_verses','tex_verses','remarks','copyrighted','duplicateof'), null);
}
$c_s = array();
$sql = 'SELECT * FROM '.db('chant_sources').' WHERE chant_id = ?';
$req = db_query($sql, [intval($id)]);
while ($s = $req->fetch()) {
	$c_s[] = $s;
}
if($id == 0 && array_key_exists('source', $_GET) && array_key_exists('page', $_GET)) {
	$c_s[] = ['source' => intval($_GET['source']), 'page' => trim((string)$_GET['page']), 'sequence' => 1, 'extent' => 1];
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
	$r = gb_chant_save(0, chant_form_input($mypost, $c), intval($current_user->ID));
	header('Location: '.u('chant/'.$r['id']));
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
	$r = gb_chant_save($id, chant_form_input($mypost, $c), intval($current_user->ID));
	if($r['changed']) {
		$chgset = $r['changeset'];
		echo gb_quality_html($r['quality']);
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
		if($r['render'] && !gb_render_worker_alive()) {
			echo '<img src="'.h(u('chant/'.$id.'/image', array('force' => 1))).'" width="1" height="1" alt="" />';
		}
	} else {
		echo "<p>No changes made</p>";
		echo gb_quality_html($r['quality']);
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
		'chant_sources' => $c_s ? $c_s : array(array('source' => '0', 'page' => '', 'sequence' => '1', 'extent' => '1')),
		'source_options' => $source_options,
		'source_pages' => $source_pages,
		'usages' => $txt['usage'],
		'modes' => modes(),
	));
}

include('include/footer.php');
?>
