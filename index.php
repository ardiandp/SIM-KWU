<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
requirePermission('dashboard.view');

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h1>Selamat datang, <?= e(currentUser()['name']) ?></h1>
  <p>Dashboard placeholder. Modul operasional tersedia pada fase berikutnya.</p>
</div>
<div class="grid">
  <div class="card"><strong>Program</strong><div class="stat">—</div></div>
  <div class="card"><strong>Kegiatan</strong><div class="stat">—</div></div>
  <div class="card"><strong>Peserta</strong><div class="stat">—</div></div>
  <div class="card"><strong>Honorarium</strong><div class="stat">—</div></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
