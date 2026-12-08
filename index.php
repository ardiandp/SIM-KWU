<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
requirePermission('dashboard.view');

$pdo = databaseConnection();
$programCount = (int) $pdo->query('SELECT COUNT(*) FROM programs WHERE is_active = 1')->fetchColumn();
$activityCount = (int) $pdo->query("SELECT COUNT(*) FROM activities WHERE status <> 'Dibatalkan'")->fetchColumn();
$participantCount = (int) $pdo->query("SELECT COUNT(*) FROM participants WHERE status <> 'Dibatalkan'")->fetchColumn();
$canViewHonorarium = hasPermission('honorarium.view') || hasPermission('honorarium.manage');
$honorariumTotal = $canViewHonorarium
    ? (float) $pdo->query('SELECT COALESCE(SUM(net_amount), 0) FROM honorarium_transactions WHERE is_archived = 0')->fetchColumn()
    : null;

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h1>Selamat datang, <?= e(currentUser()['name']) ?></h1>
  <p>Ringkasan operasional Sistem Informasi Manajemen Pelatihan Kewirausahaan (SIM-KWU).</p>
</div>
<div class="grid">
  <div class="card"><strong>Program Aktif</strong><div class="stat"><?= $programCount ?></div></div>
  <div class="card"><strong>Kegiatan Aktif</strong><div class="stat"><?= $activityCount ?></div></div>
  <div class="card"><strong>Peserta Terdaftar</strong><div class="stat"><?= $participantCount ?></div></div>
  <div class="card">
    <strong>Total Net Honorarium</strong>
    <div class="stat" style="font-size:20px;">
      <?= $honorariumTotal !== null ? e('Rp ' . number_format($honorariumTotal, 2, ',', '.')) : 'Terbatas' ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
