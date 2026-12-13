<?php
# This stops WordPress from complaining about array post fields
$mypost = $_POST;
$_POST = array();
#
include('include/db.php');
include('include/txt.php');
include('include/sources.php');
require_once('include/readonly.php');

// Tags typed in the form, as tag id => tag name, each tag once. Unknown tags are created.
// Two names are the same tag when MariaDB compares them as equal (the tags table ignores case,
// accents and trailing spaces), so "Sanctus" and "sánctus " give one tag, with its stored name.
// A chant can't have the same tag twice (primary key of chant_tags).
function tag_ids($names) {
	global $mysqli;
	$ids = array();
	foreach($names as $t) {
		$t = trim((string)$t);
		if($t === '') continue;
		$sql = 'SELECT * FROM '.db('tags').' WHERE tag = "'.$mysqli->real_escape_string($t).'"';
		$req = $mysqli->query($sql) or sql_error($sql);
		$tt = $req->fetch_assoc();
		if(!$tt) {
			$sql = 'INSERT into '.db('tags').' (`tag`) VALUES ("'.$mysqli->real_escape_string($t).'")';
			$mysqli->query($sql) or sql_error($sql);
			$tt = array('id' => $mysqli->insert_id, 'tag' => $t);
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
$sql = 'SELECT * FROM '.db('chants').' WHERE id = '.$id;
$req = $mysqli->query($sql) or sql_error($sql);
$c = $req->fetch_assoc();
if(!$c && $id != '0') {
	die('Wrong id');
}
if(!$c) { // new score: empty fields
	$c = array_fill_keys(array('id','cantusid','version','incipit','initial','office-part','mode','mode_var','transcriber','commentary','headers','gabc','gabc_verses','tex_verses','remarks','copyrighted','duplicateof'), null);
}
$c_s = array();
$sql = 'SELECT * FROM '.db('chant_sources').' WHERE chant_id = '.$id;
$req = $mysqli->query($sql) or sql_error($sql);
while ($s = $req->fetch_assoc()) {
	$c_s[] = $s;
}
if($id == 0 && array_key_exists('source', $_GET) && array_key_exists('page', $_GET)) {
	$c_s[] = ['source' => intval($_GET['source']), 'page' => (string)$_GET['page'], 'sequence' => 0, 'extent' => 1];
}
$tags = array();
$sql = 'SELECT * FROM '.db('chant_tags').' WHERE chant_id = '.$id;
$req = $mysqli->query($sql) or sql_error($sql);
while ($t = $req->fetch_assoc()) {
	$sql1 = 'SELECT * FROM '.db('tags').' WHERE id = '.intval($t['tag_id']);
	$req1 = $mysqli->query($sql1) or sql_error($sql1);
	$tt = $req1->fetch_assoc();
	$tags[] = $tt['tag'];
}
natcasesort($tags);
$tags = array_values($tags); // natcasesort keeps the keys, which != would compare too

$title = $c['incipit']?$c['incipit']:'New score';
$custom_header = <<<HEADER
<script type="text/javascript" src="//ajax.googleapis.com/ajax/libs/jquery/1.9.1/jquery.min.js"></script>
<script type="text/javascript" src="autoresize.jquery.js"></script>
<script type="text/javascript" src="relCopy.min.js"></script>
<script type="text/javascript">
$(function () {
  // Apply the autoresize plugin to your textarea
  $("textarea").autoresize();
});
</script>
<script type="text/javascript">
$(function(){
  var removeLink = ' <a href="#" onclick="$(this).parent().slideUp(function(){ $(this).remove() }); return false"><img src="list-remove.png" alt="Remove" /></a>';
$('a.add').relCopy({ append: removeLink});	
});
</script>
HEADER;
include('include/header.php');

if(GB_READONLY) {
	echo '<p><a href="'.($id ? 'chant.php?id='.$id : 'scores.php').'">Back</a></p>';
} elseif(!$logged_in) {
	echo '<p>Please <a href="wp-login.php?redirect_to='.urlencode('http'.(empty($_SERVER['HTTPS'])?'':'s').'://'.$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI']).'&amp;reauth=1">login</a></p>';
} elseif(count($mypost) > 0 && !csrf_check($mypost, 'edit-'.$id)) {
	echo '<p>Your session has expired or the form is invalid. Please <a href="chant_edit.php?id='.$id.'">try again</a>.</p>';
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

	$sql = 'INSERT into '.db('chants').' (`incipit`) VALUES ("'.$mysqli->real_escape_string($mypost['incipit'] ?? '').'")';
	$mysqli->query($sql) or sql_error($sql);
	$id = $mysqli->insert_id;
	$mypost['id'] = $id;
	foreach(array('cantusid','version','office-part','mode','mode_var','commentary','initial','transcriber','gabc','gabc_verses','tex_verses','remarks') as $k) {
		if(($mypost[$k] ?? '') > '' && $mypost[$k] != "(c4)") {
			$sql = 'UPDATE '.db('chants').' SET `'.$k.'` = "'.$mysqli->real_escape_string($mypost[$k]).'" WHERE `id` = '.$id;
			$mysqli->query($sql) or sql_error($sql);
		}
	}
	foreach(array_keys(tag_ids($mypost['tags'] ?? array())) as $tid) {
		$sql = 'INSERT into '.db('chant_tags').' VALUES ('.$id.','.$tid.')';
		$mysqli->query($sql) or sql_error($sql);
	}
	foreach($s_p as $s) {
		$sql = 'INSERT into '.db('chant_sources').' VALUES ('.$id.','.intval($s['source']).',"'.$mysqli->real_escape_string($s['page']).'",'.intval($s['sequence']).','.max(1,intval($s['extent'])).')';
		$mysqli->query($sql) or sql_error($sql);
	}
	$t = time();
	$uid = intval($current_user->ID);
	$sql = 'INSERT into '.db('changesets').' VALUES ('.$uid.','.$id.','.$t.', "Added to the database")';
	$mysqli->query($sql) or sql_error($sql);
	header('Location: chant.php?id='.$id);
} elseif(array_key_exists('comment',$mypost)) {
	$chgset = array_map('intval', explode('|',(string)($mypost['changeset'] ?? '')) + array(0, 0, 0));
	// Only the author of a changeset can describe it, for the chant being edited
	if($chgset[1] != $id || $chgset[2] != intval($current_user->ID)) {
		die('Wrong changeset');
	}
	$sql = 'UPDATE '.db('changesets').' SET `comment` = "'.$mysqli->real_escape_string($mypost['comment']).'"  WHERE `user_id` = '.intval($chgset[2]).' AND `chant_id` = '.intval($chgset[1]).' AND `time` = '.intval($chgset[0]);
	$mysqli->query($sql) or sql_error($sql);
	foreach($mypost['fix'] ?? array() as $fix) {
		$sql = 'UPDATE '.db('pleasefix').' SET `fixed` = 1, `fixed_by` = '.intval($chgset[2]).', `fixed_time` = '.intval($chgset[0]).'  WHERE `id` = '.intval($fix).' AND `chant_id` = '.$id;
		$mysqli->query($sql) or sql_error($sql);
	}
	header('Location: chant.php?id='.$id);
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
	$mypost = validate_chant_fields($mypost);

	$new_tag_ids = tag_ids($mypost['tags'] ?? array());
	$new_tags = array_values($new_tag_ids);
	natcasesort($new_tags);
	$new_tags = array_values($new_tags);
	unset($mypost['tags']);

	$fields = array('id','incipit','cantusid','version','office-part','mode','mode_var','commentary','initial','transcriber','gabc','gabc_verses','tex_verses','remarks');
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
		$sql = 'INSERT into '.db('changesets').' VALUES ('.$uid.','.$id.','.$t.', NULL)';
		$mysqli->query($sql) or sql_error($sql);
		$mod = False;
		foreach($old as $k => $v) {
			$sql = 'INSERT into '.db('changes').' VALUES ("'.$chgset.'","'.$k.'","'.$mysqli->real_escape_string($v ?? '').'")';
			$mysqli->query($sql) or sql_error($sql);
			$sql = 'UPDATE '.db('chants').' SET `'.$k.'` = "'.$mysqli->real_escape_string($new[$k]).'" WHERE `id` = '.$id;
			$mysqli->query($sql) or sql_error($sql);
			if(in_array($k, array('office-part','mode','mode_var','commentary','initial','gabc','gabc_verses','tex_verses'))) {
				$mod = True;
			}
		}
		if($new_tags != $tags) {
			$sql = 'DELETE FROM  '.db('chant_tags').' WHERE `chant_id` = '.$id;
			$mysqli->query($sql) or sql_error($sql);
			foreach(array_keys($new_tag_ids) as $tid) {
				$sql = 'INSERT into '.db('chant_tags').' VALUES ('.$id.','.$tid.')';
				$mysqli->query($sql) or sql_error($sql);
			}
			$sql = 'INSERT into '.db('changes').' VALUES ("'.$chgset.'","tags","'.$mysqli->real_escape_string(json_encode($tags, JSON_UNESCAPED_SLASHES)).'")';
			$mysqli->query($sql) or sql_error($sql);
		}
		if($c_s != $s_p) {
			$sql = 'DELETE FROM  '.db('chant_sources').' WHERE `chant_id` = '.$id;
			$mysqli->query($sql) or sql_error($sql);
			foreach($s_p as $s) {
				$sql = 'INSERT into '.db('chant_sources').' VALUES ('.$id.','.intval($s['source']).',"'.$mysqli->real_escape_string($s['page']).'",'.intval($s['sequence']).','.intval($s['extent']).')';
				$mysqli->query($sql) or sql_error($sql);
			}
			$sql = 'INSERT into '.db('changes').' VALUES ("'.$chgset.'","sources","'.$mysqli->real_escape_string(json_encode($c_s, JSON_UNESCAPED_SLASHES)).'")';
			$mysqli->query($sql) or sql_error($sql);
		}
		echo '<form action="chant_edit.php?id='.$id.'" method="post">'.csrf_field('edit-'.$id).'<input type="hidden" name="changeset" value="'.h($chgset).'" />';
		echo "<h4>Please describe your changes</h4>\n".'<input name="comment" style="width:640px" />'."<br />\n";
		$sql = 'SELECT * FROM '.db('pleasefix').' WHERE chant_id = '.$id.' AND fixed = 0';
		$req = $mysqli->query($sql) or sql_error($sql);
		if($req->num_rows > 0) {
			echo "<h4>Does it fix one of these problems?</h4>\n";
			$count = 0;
			while ($fix = $req->fetch_assoc()) {
				if($count > 0) echo "<hr />";
				echo '<p><input type="checkbox" name="fix[]" value="'.intval($fix['id']).'"> '.nl2br(htmlspecialchars($fix['pleasefix']))."</p>\n";
				$count++;
			}
		}
		echo '<input type="submit" /></form>';
		if($mod) {
			echo '<img src="chant_img.php?id='.$id.'&amp;force=1" width="1" height="1" alt="" />';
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
	echo '<form action="chant_edit.php'.($id ? '?id='.$id : '').'" method="post">'.csrf_field('edit-'.$id);
	echo '<div id="score">';
	echo "<h4>Score</h4>";
	$i = 0;
	foreach($gabc as $g) {
		echo '<p class="clone1'.($i>0?' copy'.$i:'').'">';
		echo '<select name="type[]">';
		echo '<option value="gabc"'.($g[0]=='gabc'?' selected="selected"':'').">GABC</option>\n";
		echo '<option value="tex"'.($g[0]=='tex'?' selected="selected"':'').">TeX</option>\n";
		echo "</select>\n";
		echo '<textarea name="content[]" class="gabc">'.h($g[1]).'</textarea>';
		echo ($i>0?' <a class="remove" href="#" onclick="$(this).parent().slideUp(function(){ $(this).remove() }); return false"><img src="list-remove.png" alt="Remove" /></a>':'');
		echo '</p>';
		$i++;
	}
	echo '<a href="#" class="add" rel=".clone1"><img src="list-add.png" alt="Add more" /></a>';
	echo "<h4>Hymn verses (GABC)</h4>\n";
	echo '<textarea name="gabc_verses" class="gabc">'.h($c['gabc_verses'])."</textarea>\n";
	echo "<h4>Hymn verses (TeX)</h4>\n";
	echo '<textarea name="tex_verses" class="gabc">'.h($c['tex_verses'])."</textarea>\n";
	echo '<br />&nbsp;</div>'."\n";
	echo '<div id="info">
	';
	echo '<h4>Incipit</h4><input name="incipit" value="'.h($c['incipit']).'" />'."\n";
	echo '<h4>Cantus ID</h4><input name="cantusid" value="'.h($c['cantusid']).'" />'."\n";
	echo '<h4>Version</h4><input name="version" value="'.h($c['version']).'" />'."\n";
	echo '<h4>Usage</h4><select name="office-part">'."\n";
	echo '<option value="">Choose usage</option>'."\n";
	foreach($txt['usage'] as $k => $v) {
		echo '<option value="'.$k.'"'.($c['office-part']==$k?' selected="selected"':'').'>'.$v.'</option>'."\n";
	}
	echo "</select>\n";

	echo "<h4>Mode</h4>\n";
	echo '<select name="mode">'."\n";
	echo '<option value=""></option>'."\n";
	foreach(modes() as $k => $v) {
		echo '<option value="'.$k.'"'.($c['mode']==$k?' selected="selected"':'').'>'.$v.'</option>'."\n";
	}
	echo "</select>\n";
	echo ' - Ending <input name="mode_var" value="'.h($c['mode_var']).'" size="3" />'."\n";
	echo '<h4>Commentary</h4><input name="commentary" value="'.h($c['commentary']).'" />';
	echo "<h4>Initial style</h4>\n";
	echo '<select name="initial">'."\n";
	echo '<option value="0"'.($c['initial']== '0' ?' selected="selected"':'').'>No initial</option>'."\n";
	echo '<option value="1"'.($c['initial']== '1' || !isset($c['initial'])?' selected="selected"':'').'>1-line initial</option>'."\n";
	echo '<option value="2"'.($c['initial']== '2' ?' selected="selected"':'').'>2-lines initial</option>'."\n";
	echo "</select>\n";

	echo '<h4>Original transcriber</h4><input name="transcriber" value="'.h($c['transcriber']).'" />'."\n";

	echo "<h4>Tags</h4>\n";
	$i = 0;
	foreach ($tags as $t) {
		echo '<p class="clone3'.($i>0?' copy'.$i:'').'">';
		echo '<input name="tags[]" value="'.h($t).'" />';
		echo ($i>0?' <a class="remove" href="#" onclick="$(this).parent().slideUp(function(){ $(this).remove() }); return false"><img src="list-remove.png" alt="Remove" /></a>':'');
		echo '</p>';
		$i++;
	}
	if(count($tags) == 0) {
		echo '<p class="clone3">';
		echo '<input name="tags[]" />';
		echo '</p>';
	}
	echo '<a href="#" class="add" rel=".clone3"><img src="list-add.png" alt="Add more" /></a>';
	
	echo "<h4>Remarks</h4>\n";
	echo '<textarea name="remarks" class="gabc">'.h($c['remarks'])."</textarea>\n";

	function sources_box($so) {
		global $sources;
		$sources_box = '<select class="sources" name="source[]">'."\n";
		$sources_box .= '<option value="0">Choose source</option>'."\n";
		foreach ($sources as $k => $s) {
			$sources_box .= '<option value="'.$k.'"'.($k==$so?' selected="selected"':'').">".($s['period']?$s['period']:$s['year']).' - '.$s['title'].' ('.$s['editor'].")</option>\n";
		}
		$sources_box .= "</select>\n";
		echo $sources_box;
	}
	echo "<h4>Sources</h4>\n";
	echo '<span style="margin-left:295px;">Page</span><span style="margin-left:30px;">Sequence</span><span style="margin-left:10px;">Extent</span>';
	$i = 0;
	foreach ($c_s as $s) {
		echo '<p class="clone2'.($i>0?' copy'.$i:'').'">';
		sources_box($s['source']);
		echo '<input class="sourcesi" name="page[]" value="'.h($s['page']).'" />';
		echo '<input class="sourcesi" name="sequence[]" value="'.h($s['sequence']).'" />';
		echo '<input class="sourcesi" name="extent[]" value="'.h($s['extent']).'" />';
		echo ($i>0?' <a class="remove" href="#" onclick="$(this).parent().slideUp(function(){ $(this).remove() }); return false"><img src="list-remove.png" alt="Remove" /></a>':'');
		echo '</p>';
		$i++;
	}
	if(count($c_s) == 0) {
		echo '<p class="clone2">';
		sources_box('0');
		echo '<input size="2" name="page[]" />';
		echo '<input size="2" name="sequence[]" />';
		echo '<input size="2" name="extent[]" />';
		echo '</p>';
	}
	echo '<a href="#" class="add" rel=".clone2"><img src="list-add.png" alt="Add more" /></a>';
	
	echo '<p><input type="hidden" name="id" value="'.$id.'" /><input type="submit" /></p>';

	foreach ($c_s as $s) {
		if(is_dir('./sources/'.$s['source']) && !(is_array($sources[$s['source']]['pages']) && !in_array($s['page'],$sources[$s['source']]['pages']))) {
			$source_label = "<i>".$sources[$s['source']]['title'].", ".$sources[$s['source']]['editor'].", ".$sources[$s['source']]['year']."</i>".($s['page']>''?", p. ".h($s['page']):'');
			echo '<p>'.$source_label."<br />\n";
			for($i = 0; $i < max(1,$s['extent']); $i++) {
				echo '<img src="sources/'.$s['source'].'/'.((is_array($sources[$s['source']]['pages']) ? array_search($s['page'],$sources[$s['source']]['pages']) : null)+$i).'.png" alt="" /><br />'."\n";
			}
			echo "</p>\n<hr />\n";
		}
	}
	echo "</div>\n";
	echo "</form>\n";
}

include('include/footer.php');
?>
