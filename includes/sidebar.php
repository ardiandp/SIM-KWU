<nav>
  <a href="<?= e(baseUrl('index.php')) ?>">Dashboard</a>
  <?php if (hasPermission('users.manage')): ?>
    <a href="<?= e(baseUrl('modules/users/index.php')) ?>">Pengguna</a>
  <?php endif; ?>
  <?php if (hasPermission('reports.view')): ?>
    <span class="disabled-link">Laporan (Fase 6)</span>
  <?php endif; ?>
</nav>
