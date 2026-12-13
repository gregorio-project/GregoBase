<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>GregoBase - <?= h($title) ?></title>
<link rel="stylesheet" href="<?= u('style.css') ?>?v=<?= h($asset_version) ?>" />
<script src="<?= u('gregobase.js') ?>?v=<?= h($asset_version) ?>" defer></script>
<?= $head_html ?>
</head>
<body<?php if($notices_html): ?> class="with-notices" style="--notices: <?= 3 * count($notices_html) ?>em;"<?php endif; ?>>
<header id="header">
<div id="title"><h1><a href="<?= u() ?>">GregoBase</a></h1></div>
<div id="description">A database of gregorian scores</div>
<nav id="access">
<ul class="menu">
<?php foreach($menu as $m): ?>
<li class="page_item<?= $m[2] ? ' current_page_item' : '' ?><?= isset($m[3]) ? ' '.$m[3] : '' ?>"><a href="<?= h($m[1]) ?>"<?= $m[2] ? ' aria-current="page"' : '' ?>><?= h($m[0]) ?></a></li>
<?php endforeach; ?>
</ul>
</nav>
</header>
<div id="header_overlay"></div>
<?php if($notices_html): ?>
<div id="notices">
<?= implode('', $notices_html) ?>
</div>
<?php endif; ?>
<main id="content">
