<nav>
  <a href="<?= e(baseUrl('index.php')) ?>">Dashboard</a>
  <?php if (hasPermission('users.manage')): ?>
    <a href="<?= e(baseUrl('modules/users/index.php')) ?>">Pengguna</a>
  <?php endif; ?>
  <?php if (hasPermission('master.manage')): ?>
    <a href="<?= e(baseUrl('modules/master/index.php?entity=programs')) ?>">Program</a>
    <a href="<?= e(baseUrl('modules/master/index.php?entity=organizations')) ?>">Organisasi</a>
    <a href="<?= e(baseUrl('modules/master/index.php?entity=locations')) ?>">Lokasi</a>
    <a href="<?= e(baseUrl('modules/master/index.php?entity=people')) ?>">Person</a>
  <?php endif; ?>
  <?php if (hasPermission('activities.manage')): ?>
    <a href="<?= e(baseUrl('modules/activities/index.php')) ?>">Kegiatan</a>
  <?php endif; ?>
  <?php if (hasPermission('participants.manage')): ?>
    <a href="<?= e(baseUrl('modules/participants/index.php')) ?>">Peserta & Voucher</a>
  <?php endif; ?>
  <?php if (hasPermission('honorarium.view') || hasPermission('honorarium.manage')): ?>
    <a href="<?= e(baseUrl('modules/honorarium/index.php')) ?>">Honorarium</a>
  <?php endif; ?>
  <?php if (hasPermission('banks.manage')): ?>
    <a href="<?= e(baseUrl('modules/master/index.php?entity=banks')) ?>">Bank</a>
  <?php endif; ?>
  <?php if (hasPermission('rates.manage')): ?>
    <a href="<?= e(baseUrl('modules/master/index.php?entity=rates')) ?>">Tarif Honorarium</a>
  <?php endif; ?>
  <?php if (hasPermission('reports.view')): ?>
    <span class="disabled-link">Laporan (Fase 6)</span>
  <?php endif; ?>
</nav>
