<?php
require_once __DIR__ . "/../config.php";
$f = flash_get();
$currentPage = basename($_SERVER['PHP_SELF']);
$role = current_role();
$basepath = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false) ? '../' : '';
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= isset($title) ? h($title).' — ' : '' ?>BayanihanHub</title>
  <link rel="stylesheet" href="<?= $basepath ?>style.css?v=<?= time() ?>">
</head>
<?php $isAdminPage = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false); ?>
<body class="<?= $isAdminPage ? 'admin-page' : '' ?>">
<?php require_once __DIR__ . "/navbar.php"; ?>
<main class="container main-pad">
  <?php if ($f): ?><div class="flash <?= h($f['type']) ?>"><?= h($f['msg']) ?></div><?php endif; ?>
