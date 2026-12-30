<?php
include('include/db.php');
include('include/txt.php');
include('include/sources.php');
require_once('include/readonly.php');
require_once('include/gregorio.php');
require_once('include/gabc.php');
require_once('include/render_queue.php');
require_once('include/duplicates.php');
require_once('include/quality.php');

if(array_key_exists("id", $_GET)) {
	$id = intval($_GET['id']);
} else {
	die('No id');
}
$sql1 = 'SELECT * FROM '.db('chants').' WHERE id = ?';
$req1 = db_query($sql1, [intval($id)]);
$c = $req1->fetch();
if(!$c) {
	die('Wrong id');
}

// Duplicates redirect to the chant at the end of their chain of duplicates, soft-deleted chants to the list
// of the scores (include/duplicates.php). A chain that loops is shown as it is (it used to redirect endlessly).
$target = gb_duplicate_target($id, $c['duplicateof']);
if($target !== null) {
	header('HTTP/1.1 301 Moved Permanently');
	header('Location: '.u($target > 0 ? 'chant/'.$target : 'scores'));
	header('Connection: close');
	exit;
}

$title = $c['incipit'] ? $c['incipit'] : '░░'.$c['id'].'░░';
if(!GB_READONLY && $logged_in && isset($_POST['proofread']) && $_POST['proofread'] == 'Me' && csrf_check($_POST, 'proofread-'.$id)) {
	if(!db_value('SELECT 1 FROM '.db('proofreading').' WHERE chant_id = ? AND user_id = ?', [intval($id), intval($current_user->ID)])) {
		db_exec('INSERT into '.db('proofreading').' VALUES (?, ?, ?)', [intval($id), intval($current_user->ID), time()]);
	}
}

if(!GB_READONLY && $logged_in && isset($_POST['pleasefix']) && $_POST['pleasefix'] > '' && csrf_check($_POST, 'pleasefix-'.$id)) {
	db_exec('INSERT into '.db('pleasefix').' (chant_id,pleasefix,time,user_id) VALUES (?, ?, ?, ?)', [intval($id), (string)$_POST['pleasefix'], time(), intval($current_user->ID)]);
}

$c_p = array();
$sql1 = 'SELECT * FROM '.db('chant_sources').' WHERE chant_id = ? ORDER BY source';
$req1 = db_query($sql1, [intval($id)]);
while ($s = $req1->fetch()) {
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


// The score
$score = array('copyrighted' => (bool)$c['copyrighted'], 'transcribed' => $c['gabc'] > '');
if($score['transcribed'] && !$score['copyrighted']) {
	$job = gb_render_job($id);
	$gv = $job['gregorio_version'] ?? null;
	$current = gregorio_current_version();
	// The version and the time of the rendering in the URL make the browser fetch the image again after a rendering
	$score['img'] = u('chant/'.$id.'/image', array('v' => $gv ?: null, 'r' => $job && $job['finished'] ? intval($job['finished']) : null));
	$score['status_html'] = gb_render_status_html($id, $logged_in);
	$score['gregorio_version'] = $gv;
	$score['render_again'] = $logged_in && !GB_READONLY && $current > '' && $gv != $current ? $current : null;
}

// Problems reported and not fixed yet
$fixes = db_column('SELECT pleasefix FROM '.db('pleasefix').' WHERE chant_id = ? AND fixed = 0', [intval($id)]);

$tags = array();
$sql = 'SELECT t.id, t.tag FROM '.db('chant_tags').' ct JOIN '.db('tags').' t ON t.id = ct.tag_id WHERE ct.chant_id = ?';
foreach(db_all($sql, [intval($id)]) as $t) {
	$tags[$t['id']] = $t['tag'];
}
natcasesort($tags);

// Sources: the list, and the images of the pages with the previous and next chants of each source
$source_list = array();
$source_pages = array();
$cnt = 1;
foreach($c_p as $s) {
	$src = $sources[$s[0]];
	$source_label = "<i>".$src['title'].", ".$src['editor'].", ".($src['period']?$src['period']:$src['year'])."</i>".($s[1]>''?", p. ".h($s[1]):'');
	$urls = $src['urls'];
	if (count($s) > 2) {
		$source_list[] = array('label_html' => $source_label, 'anchor' => 'source_'.$cnt);
		$chants = array();
		$sql1 = 'SELECT * FROM '.db('chant_sources').' WHERE `source` = ? ORDER BY sequence ASC';
		foreach(db_all($sql1, [intval($s[0])]) as $co) {
			$chants[$co['page']][] = array(intval($co['chant_id']),intval($co['sequence']),intval($co['extent']));
		}
		$here = array_search([$id,$s[4],$s[3]], $chants[$s[1]]);
		$prev = false;
		if($here > 0) {
			$prev = $chants[$s[1]][$here-1];
		} elseif(is_array($src['pages'])) {
			$j = $s[2];
			while($j > 0) {
				$j--;
				if(array_key_exists($src['pages'][$j], $chants) && count($chants[$src['pages'][$j]]) > 0) {
					$prev = end($chants[$src['pages'][$j]]);
					break;
				}
			}
		}
		$next = false;
		if(count($chants[$s[1]]) > 1 && $here < count($chants[$s[1]])-1) {
			$next = $chants[$s[1]][$here+1];
		} elseif(is_array($src['pages'])) {
			$j = $s[2];
			while($j < count($src['pages']) - 1) {
				$j++;
				if(array_key_exists($src['pages'][$j], $chants) && count($chants[$src['pages'][$j]]) > 0) {
					$next = $chants[$src['pages'][$j]][0];
					break;
				}
			}
		}
		$images = array();
		for($i = 0; $i < max(1, $s[3]); $i++) {
			$images[] = array(
				'src' => u('sources/'.$s[0].'/'.((int)$s[2]+$i).'.png'),
				'href' => gb_source_page_url($urls, (int)$s[2] + $i),
			);
		}
		// A new chant in this source (issue #14), on the page where this one ends: the form shows its image
		$last_page = is_array($src['pages']) ? ($src['pages'][(int)$s[2] + max(1, $s[3]) - 1] ?? $s[1]) : $s[1];
		$source_pages[] = array('label_html' => $source_label, 'anchor' => 'source_'.$cnt,
			'prev' => $prev ? $prev[0] : null, 'next' => $next ? $next[0] : null, 'images' => $images,
			'add' => GB_READONLY ? null : u('chant/new', array('source' => $s[0], 'page' => $last_page)),
			'context' => is_array($src['pages']) ? gb_source_images_url($s[0], (int)$s[2]) : null);
	} else {
		$source_list[] = array('label_html' => $source_label, 'anchor' => null);
	}
	$cnt += 1;
}

// Proofreading
$proof = array();
$proof_done = false;
foreach(db_all('SELECT * FROM '.db('proofreading').' WHERE chant_id = ? ORDER BY time DESC', [intval($c['id'])]) as $r) {
	$proof[] = array('name' => user_display_name($r['user_id']), 'time' => $r['time']);
	if($logged_in && $r['user_id'] == $current_user->ID) $proof_done = true;
}

// Downloads and external tools
$downloads = null;
if(!$c['copyrighted']) {
	$gabcs = gb_chant_gabcs($c);
	$downloads = array('gabc' => array(), 'formats' => array('pdf','svg','eps','png'), 'first_verse' => array());
	if(count($gabcs) > 1) {
		for($i = 0; $i < count($gabcs); $i++) {
			$downloads['gabc'][] = array('label' => 'Element '.($i+1), 'url' => u('chant/'.$c['id'].'/gabc', array('elem' => $i+1)));
		}
	} elseif($gabcs) {
		$downloads['gabc'][] = array('label' => 'GABC', 'url' => u('chant/'.$c['id'].'/gabc'));
	}
	// Options of the GABC download (include/gabc.php), by group: the spelling ones for the chants in Latin,
	// "without the neumes" for the scores with neumes, "let gregorio place the episemata" for those with forced heights,
	// the style of the first word for all
	$downloads['spelling'] = array();
	$downloads['elements'] = count($gabcs);
	$latin = gb_chant_is_latin($c);
	$all_gabc = implode("\n", $gabcs).($c['gabc_verses'] ?? '');
	foreach($GB_GABC_OPTIONS as $name => $o) {
		if(!isset($o['group'])) continue;
		if(!empty($o['latin']) && !$latin) continue;
		if(isset($o['present']) && !($o['present'])($all_gabc)) continue;
		if(isset($o['style']) && gb_first_word_value($o['style'], $c['initial']) !== $o['style']) continue;
		$downloads['spelling'][$o['group']][$name] = $o['label'];
	}
	// Preselected: the options saved on /account
	$downloads['selected'] = $logged_in ? gb_user_gabc_options(gb_user_by('id', $current_user->ID)) : array();
	$first_word = gb_first_word_value($c['first_word'] ?? '', $c['initial']);
	$downloads['preselected'] = $downloads['selected'];
	if(!array_intersect($downloads['selected'], array_keys($downloads['spelling']['firstword']))) {
		$downloads['preselected'][] = 'firstword-'.($first_word > '' ? $first_word : 'none');
	}
	if($c['gabc_verses'] || $c['tex_verses']) {
		# The GABC without the verses: only when there is a single GABC element (the verses follow the last one)
		$downloads['first_verse'] = ($c['gabc_verses'] && count($gabcs) == 1) ? array('gabc','pdf','svg','eps','png') : array('pdf','svg','eps','png');
	}

	$gabc = (($c['office-part'] && $txt['usage_s'][$c['office-part']] > '')?'annotation: '.$txt['usage_s'][$c['office-part']]."\n":'');
	$mode = '';
	if($c['mode'] > '') {
		if($c['mode'] == 'p') {
			$mode = "T. pereg.";
		} elseif($c['mode'] == 'i') {
			$mode = "T. irreg.";
		} elseif(in_array($c['mode'], array('c','d','e'))) {
			$mode = strtoupper($c['mode']).($c['mode_var']?' '.$c['mode_var']:'');
		} else {
			$mode = $c['mode'].($c['mode_var']?' '.$c['mode_var']:'');
		}
	}
	if($mode) $gabc .= "annotation: $mode\n";
	$gabc .= "%%\n";
	$pure_gabc = '';
	$content = json_decode($c['gabc'] ?? '');
	if(is_string($content)) {
		$pure_gabc .= gb_first_word_gabc($content, $first_word, $c['initial'], $latin)."\n";
	} elseif(is_array($content)) {
		foreach($content as $e) {
			if($e[0] == 'gabc') $pure_gabc .= ($pure_gabc === '' ? gb_first_word_gabc($e[1], $first_word, $c['initial'], $latin) : $e[1])."\n";
		}
	}
	$gabc .= $pure_gabc;
	$downloads['tools'] = array(
		'Source & Summit Editor' => 'https://editor.sourceandsummit.com/alpha/#'.rawurlencode(($c['commentary']?'text-right: '.$c['commentary']."\n":'').$gabc."\n".$c['gabc_verses']),
		'Illuminare Score editor' => 'https://editor.sourceandsummit.com/legacy/#'.rawurlencode(($c['commentary']?'commentary: '.$c['commentary']."\n":'').$gabc."\n".$c['gabc_verses']),
		'Neumz NABC Renderer' => 'https://scrib.io/#q='.rawurlencode($pure_gabc."\n".$c['gabc_verses']),
	);
}

$history = array();
foreach(db_all('SELECT * FROM '.db('changesets').' WHERE chant_id = ? ORDER BY time DESC', [intval($c['id'])]) as $m) {
	$history[] = array('time' => $m['time'], 'comment' => $m['comment'] ?? '', 'name' => user_display_name($m['user_id']),
		'technical' => (bool)$m['technical'], 'url' => u('chant/'.$id.'/history/'.intval($m['time']).'/'.intval($m['user_id'])));
}

include('include/header.php');
template('chant', array(
	'c' => $c,
	'id' => $id,
	'title' => $title,
	'logged_in' => $logged_in,
	'can_edit' => $logged_in && !GB_READONLY,
	'can_editorial' => $logged_in && !GB_READONLY && gb_can($current_user, 'editorial'),
	'score' => $score,
	'fixes' => $fixes,
	// The data quality checks it fails, for the contributors
	'quality' => $logged_in ? gb_quality_of_chant($id) : array(),
	'can_waive_quality' => $logged_in && !GB_READONLY && gb_can($current_user, 'quality'),
	'usage' => $c['office-part'] > '' ? ($txt['usage'][$c['office-part']] ?? $c['office-part']) : '',
	'tags' => $tags,
	'source_list' => $source_list,
	'source_pages' => $source_pages,
	'proof' => $proof,
	'can_proofread' => $logged_in && !$proof_done && !GB_READONLY,
	'downloads' => $downloads,
	'history' => $history,
));
include('include/footer.php');
