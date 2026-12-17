<?php
require_once __DIR__ . '/functions.php';
require __DIR__ . '/menu.php';
$page_title = $page_title ?? '';
?><!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($page_title !== '' ? $page_title . ' - ' : '') . $site_name) ?></title>
<link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>">
</head>
<body>
<header class="site-header">
  <div class="wrap bar">
    <a class="brand" href="<?= e(url('/')) ?>">
      <img src="<?= e(url($logo)) ?>" alt="" width="40" height="40">
      <span><strong><?= e($site_name) ?></strong><small><?= e($site_slogan) ?></small></span>
    </a>
    <nav class="gnb" aria-label="주 메뉴">
      <?php foreach ($menu as $m): ?>
        <a href="<?= e(url($m[1])) ?>"<?= (isset($board['id']) && strpos($m[1], 'board=' . $board['id']) !== false) ? ' class="on"' : '' ?>><?= e($m[0]) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</header>
<div class="hero">
  <div class="wrap">
    <h1><?= e($banner_title) ?></h1>
    <p><?= e($banner_sub) ?></p>
  </div>
</div>
<main class="wrap main">
<?php $__flash = flash_get(); if ($__flash !== ''): ?>
  <p class="notice-bar ok flash" role="status"><?= e($__flash) ?></p>
<?php endif; ?>
