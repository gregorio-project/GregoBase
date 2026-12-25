<?php
include('include/db.php');
include('include/sources.php');
require_once('include/readonly.php');
require_once('include/sources_edit.php');

if(array_key_exists("id", $_GET)) {
	$s = ($_GET['id'] === 'none') ? 'none' : intval($_GET['id']);
} else {
	die('No id');
}
$chants = array();
if($s == "none") {
	$sql1 = 'SELECT * FROM '.db('chants').' c WHERE NOT EXISTS (SELECT * FROM '.db('chant_sources').' cs WHERE c.id = cs.chant_id)';
	$req1 = db_query($sql1);
	while($c = $req1->fetch()) {
		$chants[''][] = array($c['id'],1,1);
	}
} else {
	$sql1 = 'SELECT * FROM '.db('chant_sources').' WHERE `source` = ? ORDER BY sequence ASC';
	$req1 = db_query($sql1, [intval($s)]);
	while($c = $req1->fetch()) {
		$chants[$c['page']][] = array($c['chant_id'],$c['sequence'],$c['extent']);
	}
}
if(array_key_exists($s, $sources)) {
	$title = 'Sources - '.($sources[$s]['period']?$sources[$s]['period']:$sources[$s]['year'])." - ".$sources[$s]['editor']." - ".$sources[$s]['title'];
} else {
	$title = 'Sources - no source';
}
include('include/header.php');
require_once('include/downloads.php');
echo "<h2>".h($title)."</h2>\n";
if($s !== 'none' && array_key_exists($s, $sources) && gb_can_edit_sources($current_user)) {
	echo '<p><a href="'.u('source/'.$s.'/edit').'">Edit this source</a> · <a href="'.u('source/'.$s.'/import').'">Import a PDF of its pages</a></p>'."\n";
}
$zip = gb_download_link('gabc/source-'.$s.'.zip', 'Download all the GABC files of this source');
if($zip) echo '<p>'.$zip."</p>\n";
if(array_key_exists('images', $_GET) && $_GET['images'] == '1') {
	$ipp = GB_SOURCE_IMAGES_PER_PAGE;
	if(is_array($sources[$s]['pages'] ?? null)) {
		$urls = $sources[$s]['urls'];
		$np = count($sources[$s]['pages']);
		$start = array_key_exists('index', $_GET) ? intval($_GET['index']*$ipp) : 0;
		if($start > $np) $start = 0;
		$n = [];
		for($i = 0; $i < $np; $i += $ipp) {
			$n[$i] = ($i == $start) ? '' : '<a href="'.h(u('source/'.$s, array('images' => 1, 'index' => $i/$ipp))).'">';
			$n[$i] .= $sources[$s]['pages'][$i].'-'.$sources[$s]['pages'][min($i+$ipp-1, $np-1)];
			$n[$i] .= ($i == $start) ? '' : '</a>';
		}
		echo "<p><b>Pages</b> ".implode(' | ', $n)."</p>\n";
		echo "<p><i>".$sources[$s]['caption']."</i></p>\n";
		echo "<table>\n<tr><th>Page</th><th>Incipit</th></tr>";
		for($i = $start; $i < min($start+$ipp, $np); $i++) {
			$p = $sources[$s]['pages'][$i];
			echo '<tr id="page_'.$i.'"><td>'.h($p)."</td><td>";
			echo "<ul class=\"incipit\">\n";
			// Each chant with its sequence and its extent (issue #95), also on the pages where it goes on
			foreach(gb_source_page_chants($sources[$s]['pages'], $chants, $i) as $c) {
				$t = chant_from_id($c['id']);
				if($t) {
					echo '<li class="usage-marker '.h($t[0]).'">';
					if(!$c['continued'] && $c['sequence'] > 0) echo '<span class="sequence" title="Sequence on the page">'.$c['sequence'].'.</span> ';
					if($c['continued']) echo '<span class="continued" title="Begins on an earlier page">…</span> ';
					if($t[2]) {
						echo '<a href="'.u('chant/'.$c['id']).'">'.format_incipit($t[1])."</a>";
					} else {
						echo '<span class="todo">'.format_incipit($t[1]).'</span>'.(GB_READONLY || $c['continued'] ? '' : ' (<a href="'.u('chant/'.$c['id'].'/edit').'">TODO</a>)');
					}
					if($c['continues']) echo ' <span class="continued" title="Goes on to the next page">…</span>';
					if($c['extent'] > 1) echo ' <span class="extent" title="Page '.$c['part'].' of the '.$c['extent'].' pages of this chant">('.$c['part'].'/'.$c['extent'].')</span>';
					if($c['extent'] < 1) echo ' <span class="extent-missing" title="The extent (number of pages) of this chant is not set">(extent?)</span>';
					echo "</li>\n";
				}
			}
			if(!GB_READONLY) echo '<li class="add-chant"><a href="'.h(u('chant/new', array('source' => $s, 'page' => $p))).'">Add chant</a></li>'."\n";
			echo "</ul>\n";
			echo "</td>\n";
			if(is_dir('./sources/'.$s)) {
				echo '<td>';
				$url = gb_source_page_url($urls, $i);
				if($url) echo '<a target="_new" href="'.h($url).'">';
				echo '<img src="'.u('sources/'.$s.'/'.$i.'.png').'" alt="" />';
				if($url) echo '</a>';
				echo '</td>';
			}
			echo "</tr>\n";
		}
		echo "</table>\n";
		echo "<p><b>Pages</b> ".implode(' | ', $n)."</p>\n";
	}
} else {
	if(is_array($sources[$s]['pages'] ?? null)) {
		echo '<p><a href="'.h(u('source/'.$s, array('images' => 1))).'">Show source images</a></p>'."\n";
	}
	echo "<table>\n<tr>".($s == "none"?"":"<th>Page</th>")."<th>Incipit</th></tr>";
	if(is_array($sources[$s]['pages'] ?? null)) {
		foreach($sources[$s]['pages'] as $p) {
			if(array_key_exists($p,$chants)) {
				echo "<tr>".($s == "none"?"":"<td>".h($p)."</td>")."<td>";
				echo "<ul class=\"incipit\">\n";
				$ch = $chants[$p];
				unset($chants[$p]);
				foreach($ch as $c) {
					$t = chant_from_id($c[0]);
					if($t) {
						echo '<li class="usage-marker '.h($t[0]).'">';
						if($t[2]) {
							echo '<a href="'.u('chant/'.$c[0]).'">'.format_incipit($t[1])."</a>";
						} else {
							echo '<span class="todo">'.format_incipit($t[1]).'</span>';
						}
						echo "</li>\n";
					}
				}
				echo "</ul>\n";
				echo "</td></tr>\n";
			}
		}
	}
	uksort($chants, 'strnatcmp');
	foreach($chants as $p => $ch) {
		echo "<tr>".($s == "none"?"":"<td>".h($p)."</td>")."<td><ul class=\"incipit\">";
		$l = array();
		foreach($ch as $c) {
			$t = chant_from_id($c[0]);
			if(!$t) continue;
			$l[] = $t[1]."=-=".$t[0]."=-=".$c[0]."=-=".$c[1]."=-=".$c[2];
		}
		natcasesort($l);
		foreach($l as $ll) {
			$ll = explode('=-=',$ll);
			echo '<li class="usage-marker '.h($ll[1]).'"><a href="'.u('chant/'.intval($ll[2])).'">'.format_incipit($ll[0])."</a></li>\n";
		}
		echo "</ul></td></tr>\n";
	}
	echo "</table>\n";
}

include('include/footer.php');
?>
