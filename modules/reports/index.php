<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_once dirname(dirname(__DIR__)) . '/includes/reports.php';

requirePermission('reports.view');

$pdo = databaseConnection();
$types = reportTypes();
$type = (string) ($_GET['type'] ?? 'activities');
authorizeReportType($type);
if (!array_key_exists($type, $types)) {
    $type = 'activities';
}

$filters = [
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
    'activity_id' => filter_input(INPUT_GET, 'activity_id', FILTER_VALIDATE_INT) ?: null,
    'organization_id' => filter_input(INPUT_GET, 'organization_id', FILTER_VALIDATE_INT) ?: null,
    'status' => trim((string) ($_GET['status'] ?? '')),
];

$activities = $pdo->query('SELECT id, activity_code, activity_name FROM activities ORDER BY start_date DESC, activity_code')->fetchAll();
$organizations = $pdo->query('SELECT id, name FROM organizations WHERE is_active = 1 ORDER BY name')->fetchAll();

$result = fetchReportData($pdo, $type, $filters);
$rows = $result['rows'];
$summary = $result['summary'];

$exportQuery = http_build_query(array_filter([
    'type' => $type,
    'from' => $filters['from'],
    'to' => $filters['to'],
    'activity_id' => $filters['activity_id'],
    'organization_id' => $filters['organization_id'],
    'status' => $filters['status'],
], static fn($v) => $v !== null && $v !== ''));

$pageTitle = 'Laporan';
require dirname(dirname(__DIR__)) . '/includes/header.php';
?>
<div class="card">
  <h2>Laporan Operasional &amp; Keuangan</h2>
  <form method="get">
    <div style="display:grid;grid-template-columns:repeat(4,minmax(120px,1fr));gap:10px;">
      <select name="type">
        <?php foreach ($types as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="date" name="from" value="<?= e($filters['from']) ?>" title="Tanggal Mulai">
      <input type="date" name="to" value="<?= e($filters['to']) ?>" title="Tanggal Selesai">
      <select name="activity_id">
        <option value="">Semua Kegiatan</option>
        <?php foreach ($activities as $a): ?>
          <option value="<?= (int) $a['id'] ?>" <?= $filters['activity_id'] === (int) $a['id'] ? 'selected' : '' ?>>
            <?= e($a['activity_code'] . ' - ' . $a['activity_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <select name="organization_id">
        <option value="">Semua Organisasi</option>
        <?php foreach ($organizations as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $filters['organization_id'] === (int) $o['id'] ? 'selected' : '' ?>>
            <?= e($o['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <input name="status" value="<?= e($filters['status']) ?>" placeholder="Filter Status">
    </div>
    <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;">
      <button type="submit">Tampilkan</button>
      <a class="button" href="<?= e(baseUrl('modules/reports/export.php')) ?>?<?= e($exportQuery) ?>">Export CSV</a>
    </div>
  </form>
</div>

<?php if ($type === 'honorarium'): ?>
  <div class="grid">
    <div class="card"><strong>Total Bruto</strong><div class="stat" style="font-size:22px;">Rp <?= number_format((float) ($summary['gross'] ?? 0), 2, ',', '.') ?></div></div>
    <div class="card"><strong>Total PPh 21 / Potongan</strong><div class="stat" style="font-size:22px;">Rp <?= number_format((float) ($summary['tax'] ?? 0), 2, ',', '.') ?></div></div>
    <div class="card"><strong>Total Net</strong><div class="stat" style="font-size:22px;">Rp <?= number_format((float) ($summary['net'] ?? 0), 2, ',', '.') ?></div></div>
  </div>
<?php elseif ($type === 'vouchers' && $summary): ?>
  <div class="grid">
    <div class="card"><strong>Total Voucher</strong><div class="stat"><?= (int) ($summary['total'] ?? 0) ?></div></div>
    <div class="card"><strong>Tersedia</strong><div class="stat"><?= (int) ($summary['tersedia'] ?? 0) ?></div></div>
    <div class="card"><strong>Terpakai</strong><div class="stat"><?= (int) ($summary['terpakai'] ?? 0) ?></div></div>
    <div class="card"><strong>Dibatalkan</strong><div class="stat"><?= (int) ($summary['dibatalkan'] ?? 0) ?></div></div>
  </div>
<?php endif; ?>

<div class="card">
  <h3><?= e($types[$type] ?? 'Laporan') ?> (<?= count($rows) ?> baris)</h3>
  <table>
    <thead>
      <tr>
        <?php if ($rows): ?>
          <?php foreach (array_keys($rows[0]) as $column): ?>
            <th><?= e($column) ?></th>
          <?php endforeach; ?>
        <?php else: ?>
          <th>Hasil</th>
        <?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <?php foreach ($r as $value): ?>
            <td><?= e($value === null ? '' : $value) ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td>Tidak ada data.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
<?php require dirname(dirname(__DIR__)) . '/includes/footer.php'; ?>
