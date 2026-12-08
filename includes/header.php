<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? APP_NAME) ?> - <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(baseUrl('assets/adminlte4/dist/css/adminlte.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/app.css')) ?>">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <div class="brand"><strong>SIM-KWU</strong></div>
    <?php require __DIR__ . '/sidebar.php'; ?>
  </aside>
  <main class="main-content">
    <header class="topbar">
      <div><?= e($pageTitle ?? 'Dashboard') ?></div>
      <div class="topbar-user">
        <span><?= e(currentUser()['name'] ?? '') ?></span>
        <form action="<?= e(baseUrl('logout.php')) ?>" method="post">
          <?= csrfField() ?>
          <button type="submit" class="link-button">Keluar</button>
        </form>
      </div>
    </header>
    <div class="content">
