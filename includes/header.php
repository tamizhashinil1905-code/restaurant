<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? '';
$restaurantName = get_setting('restaurant_name', APP_NAME);
$user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> · <?= e($restaurantName) ?></title>
  <link rel="icon" href="<?= e(base_url('assets/images/favicon.svg')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,560;9..144,650&family=Outfit:wght@340;420;520;650&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(base_url('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body<?= !empty($autoRefresh) ? ' data-autorefresh="' . (int) $autoRefresh . '"' : '' ?>>
<div class="app-shell">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="app-main">
    <header class="topbar">
      <button class="icon-btn" type="button" id="sidebarToggle" aria-label="Open menu">
        <i class="bi bi-list"></i>
      </button>
      <div class="topbar-title">
        <p class="eyebrow"><?= e($restaurantName) ?></p>
        <h1><?= e($pageTitle) ?></h1>
      </div>
      <div class="topbar-user dropdown">
        <button class="user-chip dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
          <span class="avatar"><?= e(strtoupper(substr((string) $user['name'], 0, 1))) ?></span>
          <span>
            <strong><?= e($user['name']) ?></strong>
            <small><?= e($user['role_name']) ?></small>
          </span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><a class="dropdown-item" href="<?= e(base_url('auth/change-password.php')) ?>">Change password</a></li>
          <li><a class="dropdown-item" href="<?= e(base_url('logout.php')) ?>">Log out</a></li>
        </ul>
      </div>
    </header>
    <main class="page-content">
