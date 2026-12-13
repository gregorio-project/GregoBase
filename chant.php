<?php
include('include/db.php');
include('include/txt.php');
include('include/sources.php');
require_once('include/readonly.php');
require_once('include/gregorio.php');
require_once('include/gabc.php');

if(array_key_exists("id", $_GET)) {
	$id = intval($_GET['id']);
} else {
	die('No id');
}
$sql1 = 'SELECT * FROM '.db('chants').' WHERE id = '.$id;
$req1 = $mysqli->query($sql1) or sql_error($sql1);
$c = $req1->fetch_assoc();
if(!$c) {
	die('Wrong id');
}

// Duplicates redirect to the chant they duplicate, following a chain of duplicates to its end.
// A chant marked as a duplicate of itself, or a loop of duplicates, is shown as it is
// (it used to redirect endlessly).
if($c['duplicateof'] > 0) {
	$target = $id;
	$next = intval($c['duplicateof']);
	$seen = array($id => true);
	while($next > 0 && !isset($seen[$next]) && count($seen) < 20) {
		$seen[$next] = true;
		$target = $next;
		$sql2 = 'SELECT duplicateof FROM '.db('chants').' WHERE id = '.$next;
		$req2 = $mysqli->query($sql2) or sql_error($sql2);
		$d = $req2->fetch_assoc();
		$next = $d ? intval($d['duplicateof']) : 0;
	}
	if($next > 0 && isset($seen[$next])) {
		error_log('GregoBase: loop of duplicates from chant '.$id.' ('.implode(', ', array_keys($seen)).')');
		$target = $id;
	}
	if($target != $id) {
		header('HTTP/1.1 301 Moved Permanently');
		header('Location: chant.php?id='.$target);
		header('Connection: close');
		exit;
	}
} elseif($c['duplicateof']) {
	header('HTTP/1.1 301 Moved Permanently');
	header('Location: ./scores.php');
	header('Connection: close');
	exit;
}

$title = $c['incipit']?h($c['incipit']):'░░'.$c['id'].'░░';
$custom_header = <<<HEADER
<script type="text/javascript" src="//ajax.googleapis.com/ajax/libs/jquery/1.9.1/jquery.min.js"></script>
<script type="text/javascript" src="jquery.bpopup.min.js"></script>
<style>
#popup1, #popup2 { 
    background-color:#fff;
    border-radius:15px;
    color:#000;
    display:none; 
    padding:20px;
    min-width:400px;
    min-height: 80px;
}</style>
HEADER;
include('include/header.php');

if(!GB_READONLY && $logged_in && isset($_POST['proofread']) && $_POST['proofread'] == 'Me' && csrf_check($_POST, 'proofread-'.$id)) {
	$req = $mysqli->query('SELECT 1 FROM '.db('proofreading').' WHERE chant_id = '.$id.' AND user_id = '.intval($current_user->ID));
	if($req && $req->num_rows == 0) {
		$mysqli->query('INSERT into '.db('proofreading').' VALUES ('.$id.','.intval($current_user->ID).','.time().')') or sql_error('');
	}
}

if(!GB_READONLY && $logged_in && isset($_POST['pleasefix']) && $_POST['pleasefix'] > '' && csrf_check($_POST, 'pleasefix-'.$id)) {
	$mysqli->query('INSERT into '.db('pleasefix').' (chant_id,pleasefix,time,'.($logged_in ? 'user_id' : 'ip').') VALUES ('.$id.',"'.$mysqli->real_escape_string($_POST['pleasefix']).'",'.time().',"'.($logged_in ? intval($current_user->ID) : $mysqli->real_escape_string($_SERVER['REMOTE_ADDR'])).'")') or sql_error('');
}

$c_p = array();
$sql1 = 'SELECT * FROM '.db('chant_sources').' WHERE chant_id = '.$id.' ORDER BY source';
$req1 = $mysqli->query($sql1) or sql_error($sql1);
while ($s = $req1->fetch_assoc()) {
	$c_s = array($s['source'], $s['page']);
	if(is_dir('./sources/'.$s['source'])) {
		if(is_array($sources[$s['source']]['pages'])) {
			$p = array_search($s['page'],$sources[$s['source']]['pages']);
		} else {
			$p = $s['page'];
		}
		if($p !== false) {
			$c_p[] = array($s['source'], $s['page'], $p, intval($s['extent']), intval($s['sequence']));
		} else {
			$c_p[] = $c_s;
		}
	} else {
		$c_p[] = $c_s;
	}
}

usort($c_p, function($a, $b) {
	global $sources;
	if($sources[$a[0]]['year'] == $sources[$b[0]]['year']) { // Date
		if($a[0] == $b[0]) { // Source
			if(count($a) > 2) {
				if($a[2] == $b[2]) { // Page
					return $a[4] <=> $b[4]; // Sequence
				} else {
					return $a[2] <=> $b[2];
				}
			} else {
				return strnatcasecmp($a[1], $b[1]);
			}
		} else {
			return $a[0] <=> $b[0];
		}
	} else {
		return $sources[$b[0]]['year'] <=> $sources[$a[0]]['year'];
	}
});

echo '<div id="score"><br />';
if($c['copyrighted']) {
	echo 'This tune is still under copyright.';
} elseif($c['gabc'] > '') {
	$gv = $c['gregorio_version'] ?? null;
	# The version in the URL makes the browser fetch the image again after a re-rendering
	echo '<img src="chant_img.php?id='.$id.($gv ? '&amp;v='.urlencode($gv) : '').'" alt="" />';
	$current = gregorio_current_version();
	echo '<br /><small style="color:#888;">Rendered with gregorio '.($gv ? htmlspecialchars($gv) : '(unknown version)');
	if($logged_in && !GB_READONLY && $current > '' && $gv != $current) {
		echo ' · <a href="chant_img.php?id='.$id.'&amp;force=1&amp;back=1">render again with '.htmlspecialchars($current).'</a>';
	}
	echo '</small>';
} else {
	echo 'Yet to be transcribed. ';
	if(GB_READONLY) {
	} elseif($logged_in) {
		echo 'Please do it !';
	} else {
		echo 'Please log-in or register if you would like to do it.';
	}
}
echo '<br />&nbsp;</div>'."\n";
echo '<div id="info">
';
$sql = 'SELECT * FROM '.db('pleasefix').' WHERE chant_id = '.$id.' AND fixed = 0';
$req = $mysqli->query($sql) or sql_error($sql);
echo '<h3>'.($c['incipit'] ? format_incipit($c['incipit']) : $title);
if($req->num_rows > 0) {
	echo '<span id="push2"> <a href="#"><img src="warning.png" alt="Warning!" /></a></span>';
}
if($logged_in && !GB_READONLY) {
	echo ' <span class="edit"><a href="chant_edit.php?id='.$id.'">Edit</a></span>';
}
echo '</h3>
';
if($req->num_rows > 0) {
	echo '<div id="popup2">';
	$count = 0;
	while($fix = $req->fetch_assoc()) {
		if($count > 0) echo "<hr />";
		echo '<p><img src="warning.png" alt="Warning!" /> '.nl2br(htmlspecialchars($fix['pleasefix']))."</p>\n";
		$count++;
	}
	echo '</div>';
}
if($c['cantusid'] > '') echo '<h4>Cantus ID</h4><ul><li><a target="_blank" href="http://cantusindex.org/id/'.h(rawurlencode($c['cantusid'])).'">'.h($c['cantusid'])."</a></li></ul>\n";

if($c['version'] > '') echo '<h4>Version</h4><ul><li>'.h($c['version'])."</li></ul>\n";

if($c['office-part'] > '') echo '<h4>Usage</h4><ul><li><span class="usage '.h($c['office-part']).'">'.h($txt['usage'][$c['office-part']] ?? $c['office-part'])."</span></li></ul>\n";

$tags = array();
$sql = 'SELECT * FROM '.db('chant_tags').' WHERE chant_id = '.$id;
$req = $mysqli->query($sql) or sql_error($sql);
while ($t = $req->fetch_assoc()) {
	$sql1 = 'SELECT * FROM '.db('tags').' WHERE id = '.intval($t['tag_id']);
	$req1 = $mysqli->query($sql1) or sql_error($sql1);
	$tt = $req1->fetch_assoc();
	$tags[$tt['id']] = $tt['tag'];
}
natcasesort($tags);

if(count($tags) > 0) {
	echo "<h4>Tags</h4><ul>\n";
	foreach($tags as $tid => $ttag) echo "<li><a href=\"tag.php?id=".intval($tid)."\">".h($ttag)."</a></li>\n";
	echo "</ul>\n";
}


$sources_img = "";
if(count($c_p) > 0) {
	echo "<h4>Sources</h4>\n<ul>\n";
	$cnt = 1;
	foreach($c_p as $s) {
		$source_label = "<i>".$sources[$s[0]]['title'].", ".$sources[$s[0]]['editor'].", ".($sources[$s[0]]['period']?$sources[$s[0]]['period']:$sources[$s[0]]['year'])."</i>".($s[1]>''?", p. ".h($s[1]):'');
		$urls = $sources[$s[0]]['urls'];
		if (count($s) > 2) {
			echo '<li><a href="#source_'.$cnt.'">'.$source_label."</a></li>\n";
			$sources_img .= '<p><a name="source_'.$cnt.'">'.$source_label."</a> &nbsp;";
			$chants = array();
			$sql1 = 'SELECT * FROM '.db('chant_sources').' WHERE `source` = '.intval($s[0]).' ORDER BY sequence ASC';
			$req1 = $mysqli->query($sql1) or sql_error($sql1);
			while($co = $req1->fetch_assoc()) {
				$chants[$co['page']][] = array(intval($co['chant_id']),intval($co['sequence']),intval($co['extent']));
			}
			$prev = false;
			if(array_search([$id,$s[4],$s[3]], $chants[$s[1]]) > 0) {
				$prev = $chants[$s[1]][array_search([$id,$s[4],$s[3]], $chants[$s[1]])-1];
			} elseif(is_array($sources[$s[0]]['pages'])) {
				$j = $s[2];
				while($j > 0) {
					$j--;
					if(array_key_exists($sources[$s[0]]['pages'][$j], $chants) && count($chants[$sources[$s[0]]['pages'][$j]]) > 0) {
						$prev = end($chants[$sources[$s[0]]['pages'][$j]]);
						break;
					}
				}
			} else {
				uksort($chants, 'strnatcmp');
				// TODO
			}
			if($prev) $sources_img .= ' <a class="prevnext" href="chant.php?id='.$prev[0].'" title="Previous chant in this source" >◀</a>';
			$next = false;
			if(count($chants[$s[1]]) > 1 && array_search([$id,$s[4],$s[3]], $chants[$s[1]]) < count($chants[$s[1]])-1) {
				$next = $chants[$s[1]][array_search([$id,$s[4],$s[3]], $chants[$s[1]])+1];
			} elseif(is_array($sources[$s[0]]['pages'])) {
				$j = $s[2];
				while($j < count($sources[$s[0]]['pages']) - 1) {
					$j++;
					if(array_key_exists($sources[$s[0]]['pages'][$j], $chants) && count($chants[$sources[$s[0]]['pages'][$j]]) > 0) {
						$next = $chants[$sources[$s[0]]['pages'][$j]][0];
						break;
					}
				}
			} else {
				uksort($chants, 'strnatcmp');
				// TODO
			}
			if($next) $sources_img .= ' <a class="prevnext" href="chant.php?id='.$next[0].'" title="Next chant in this source" >▶</a>';
			$sources_img .= "<br />\n";
			for($i = 0; $i < max(1, $s[3]); $i++) {
				if(is_array($urls)) $sources_img .= '<a target="_new" href="'.$urls[0].$urls[1][(int)$s[2]+$i].$urls[2].'">';
				$sources_img .= '<img src="sources/'.$s[0].'/'.((int)$s[2]+$i).'.png" alt="" />';
				if(is_array($urls)) $sources_img .= '</a>';
				$sources_img .= '<br />'."\n";
			}
			$sources_img .= "</p>\n<hr />\n";
		} else {
			echo "<li>".$source_label."</li>\n";
		}
		$cnt += 1;
	}
	echo "</ul>\n";
}

$sql1 = 'SELECT * FROM '.db('proofreading').' WHERE chant_id = '.$c['id'].' ORDER BY time DESC';
$req1 = $mysqli->query($sql1) or sql_error($sql1);
$proof = array();
$proof_done = False;
while ($r = $req1->fetch_assoc()) {
	$proof[] = $r;
	if($logged_in && $r['user_id'] == $current_user->ID) $proof_done = True;
}
if(count($proof) > 0 || $logged_in) {
	echo "<h4>Proofread by:</h4>\n<ul>\n";
}
if($logged_in && !$proof_done && !GB_READONLY) {
	echo '<li><form action="chant.php?id='.$id.'" method="post">'.csrf_field('proofread-'.$id).'<input type="submit" name="proofread" value="Me" /></form></li>'."\n";
}
foreach($proof as $r) {
	echo "<li>".user_display_name($r['user_id'])." (".date("M d, Y",$r['time']).")</li>\n";
}
if(count($proof) > 0 || $logged_in) {
	echo "</ul>\n";
}
if($logged_in && !GB_READONLY) {
	echo '<p id="push1"><a href="#">Report a problem</a></p>';
	$report_form = 	'<form action="chant.php?id='.$id.'" method="post">'.csrf_field('pleasefix-'.$id).'<textarea name="pleasefix" class="gabc"></textarea><br /><input type="submit" /></form>';

	echo <<<POPUP1
<div id="popup1">
Please describe the problem:<br />
$report_form
</div>
POPUP1;
}
if(!$c['copyrighted']) {
	echo "<h4>Download</h4>\n<ul>\n";
	$content = json_decode($c['gabc'] ?? '');
	$gabcs = gb_chant_gabcs($c);
	$view = ' <small>(<a href="%s&amp;view=1" title="Show the GABC in the browser">view</a>)</small>';
	if(count($gabcs) > 1) {
		echo "<li>GABC<ul>";
		for($i = 0; $i < count($gabcs); $i++) {
			$u = 'download.php?id='.$c['id'].'&amp;format=gabc&amp;elem='.($i+1);
			echo '<li><a href="'.$u.'">Element '.($i+1).'</a>'.sprintf($view, $u)."</li>\n";
		}
		echo "</ul></li>\n";
	} elseif($gabcs) {
		$u = 'download.php?id='.$c['id'].'&amp;format=gabc';
		echo '<li><a href="'.$u.'">GABC</a>'.sprintf($view, $u)."</li>\n";
	}
	foreach(array('pdf','svg','eps','png') as $a) {
		echo '<li><a href="download.php?id='.$c['id'].'&amp;format='.$a.'">'.strtoupper($a).'</a></li>'."\n";
	}
	echo "</ul>\n";
	if($c['gabc_verses'] || $c['tex_verses']){
		echo "<ul>\n";
		# The GABC without the verses: only when there is a single GABC element (the verses follow the last one)
		$formats = ($c['gabc_verses'] && count($gabcs) == 1) ? array('gabc','pdf','svg','eps','png') : array('pdf','svg','eps','png');
		foreach($formats as $a) {
			echo '<li><a href="download.php?id='.$c['id'].'&amp;format='.$a.'&amp;1verse=1">'.strtoupper($a).' (1st verse only)</a></li>'."\n";
		}
		echo "</ul>\n";
	}

	echo "<h4>Open with external tool</h4>\n<ul>\n";
	$gabc = (($c['office-part'] && $txt['usage_s'][$c['office-part']] > '')?'annotation: '.$txt['usage_s'][$c['office-part']]."\n":'');
	$mode_r = False;
	$mode = '';
	if($c['mode'] > '') {
		if($c['mode'] == 'p') {
		$mode = "T. pereg.";
		} elseif(in_array($c['mode'], array('c','d','e'))) {
		$mode = strtoupper($c['mode']).($c['mode_var']?' '.$c['mode_var']:'');
		} else {
		$mode = $c['mode'].($c['mode_var']?' '.$c['mode_var']:'');
		}
	}
	if($mode) $gabc .= "annotation: $mode\n";
	$gabc .= "%%\n";
	$pure_gabc = '';
	if(is_string($content)) {
		$pure_gabc .= $content."\n";
	} elseif(is_array($content)) {
		foreach($content as $e) {
			if($e[0] == 'gabc') $pure_gabc .= $e[1]."\n";
		}
	}
	$gabc .= $pure_gabc;
	echo '<li><a href="https://editor.sourceandsummit.com/alpha/#'.rawurlencode(($c['commentary']?'text-right: '.$c['commentary']."\n":'').$gabc."\n".$c['gabc_verses']).'" target="_blank">Source &amp; Summit Editor</a></li>
<li><a href="https://editor.sourceandsummit.com/legacy/#'.rawurlencode(($c['commentary']?'commentary: '.$c['commentary']."\n":'').$gabc."\n".$c['gabc_verses']).'" target="_blank">Illuminare Score editor</a></li>
<li><a href="https://scrib.io/#q='.rawurlencode($pure_gabc."\n".$c['gabc_verses']).'" target="_blank">Neumz NABC Renderer</a></li>
';

	echo "</ul>\n";
}
if($c['remarks'] > '') {
	echo "<h4>Remarks</h4>\n<p class=\"remarks\">".safe_remarks($c['remarks'])."</p>\n";
}
$sql1 = 'SELECT * FROM '.db('changesets').' WHERE chant_id = '.$c['id'].' ORDER BY time DESC';
$req1 = $mysqli->query($sql1) or sql_error($sql1);
if($req1->num_rows > 0 || $c['transcriber'] > '') {
	echo "<h4>History</h4>\n<ul>\n";
}
while ($m = $req1->fetch_assoc()) {
	echo "<li>".date("M d, Y",$m['time']).": ".htmlspecialchars($m['comment'] ?? '')." (".user_display_name($m['user_id']).') <a href="history.php?changeset='.intval($m['time']).'|'.$id.'|'.intval($m['user_id'])."\">?</a></li>\n";
}
if($c['transcriber'] > '') {
	echo "<li>Original transcriber: ".h($c['transcriber'])."</li>\n";
}
if($req1->num_rows > 0 || $c['transcriber'] > '') {
	echo "</ul>\n";
}
echo "<hr />\n";

echo $sources_img;

echo '</div>';

echo <<<SCRIPT
<script type="text/javascript">
    // Semicolon (;) to ensure closing of earlier scripting
    // Encapsulation
    // $ is assigned to jQuery
    ;(function($) {

         // DOM Ready
        $(function() {

            // Binding a click event
            // From jQuery v.1.7.0 use .on() instead of .bind()
            $('#push1').bind('click', function(e) {

                // Prevents the default action to be triggered. 
                e.preventDefault();

                // Triggering bPopup when click event is fired
                $('#popup1').bPopup();

            });
            $('#push2').bind('click', function(e) {

                // Prevents the default action to be triggered. 
                e.preventDefault();

                // Triggering bPopup when click event is fired
                $('#popup2').bPopup();

            });

        });

    })(jQuery);
</script>
SCRIPT;
include('include/footer.php');
?>
