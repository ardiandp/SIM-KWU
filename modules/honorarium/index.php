<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_once dirname(dirname(__DIR__)) . '/includes/honorarium.php';

requireHonorariumViewPermission();

$pdo = databaseConnection();
$canManage = hasPermission('honorarium.manage');
$canViewSensitive = hasPermission('people.sensitive.view');

$action = (string) ($_GET['action'] ?? 'list');
$recordId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
$error = flash('error');
$success = flash('success');

$statuses = honorariumStatuses();
$methods = honorariumCalculationMethods();
$roleTypes = honorariumRoleTypes();

if ($action === 'create' && !$canManage) {
    requirePermission('honorarium.manage');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePermission('honorarium.manage');
    requireValidCsrf();
    $postAction = (string) ($_POST['action'] ?? '');

    try {
        $pdo->beginTransaction();

        if ($postAction === 'generate') {
            $activityId = filter_input(INPUT_POST, 'activity_id', FILTER_VALIDATE_INT);
            if (!$activityId) {
                throw new InvalidArgumentException('Pilih kegiatan yang akan digenerate honorariumnya.');
            }
            $result = generateActivityHonorariums($pdo, $activityId, currentUser()['id'] ?? null);
            $pdo->commit();
            $msg = "Generate selesai: {$result['created']} transaksi baru dibuat, {$result['skipped']} sudah ada.";
            if ($result['missing_rate'] > 0) {
                $msg .= " ({$result['missing_rate']} transaksi belum memiliki tarif master sehingga diset Manual).";
            }
            flash('success', $msg);
            redirect(baseUrl('modules/honorarium/index.php?activity_id=' . $activityId));
        }

        if ($postAction === 'manual_create') {
            $activityId = filter_input(INPUT_POST, 'activity_id', FILTER_VALIDATE_INT);
            $personId = filter_input(INPUT_POST, 'person_id', FILTER_VALIDATE_INT);
            $roleType = (string) ($_POST['role_type'] ?? '');
            $method = (string) ($_POST['calculation_method'] ?? 'manual');
            $daysRaw = trim((string) ($_POST['days'] ?? '1'));
            $jpRaw = trim((string) ($_POST['jp'] ?? '0'));
            $qtyRaw = trim((string) ($_POST['quantity'] ?? '1'));
            $rateRaw = trim((string) ($_POST['unit_rate'] ?? '0'));
            $grossRaw = trim((string) ($_POST['gross_amount'] ?? '0'));
            $taxRaw = trim((string) ($_POST['tax_amount'] ?? '0'));
            $taxVerified = !empty($_POST['tax_verified_manual']) ? 1 : 0;
            $taxNotes = trim((string) ($_POST['tax_notes'] ?? '')) ?: null;
            $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
            $allowNegativeNet = !empty($_POST['allow_negative_net']);

            if (!$activityId || !$personId || !array_key_exists($roleType, $roleTypes)) {
                throw new InvalidArgumentException('Kegiatan, person, dan peran wajib dipilih.');
            }
            if (!array_key_exists($method, $methods)) {
                throw new InvalidArgumentException('Metode perhitungan tidak valid.');
            }
            foreach ([$daysRaw, $jpRaw, $qtyRaw, $rateRaw, $grossRaw, $taxRaw] as $num) {
                if ($num === '' || !is_numeric($num)) {
                    throw new InvalidArgumentException('Seluruh kolom numerik harus berisi angka valid.');
                }
            }

            $days = round((float) $daysRaw, 2);
            $jp = round((float) $jpRaw, 2);
            $qty = round((float) $qtyRaw, 2);
            $unitRate = round((float) $rateRaw, 2);
            $taxAmount = round((float) $taxRaw, 2);
            $grossAmount = calculateGrossAmount($method, $jp, $days, $qty, $unitRate, (float) $grossRaw);
            $netAmount = calculateNetAmount($grossAmount, $taxAmount, $allowNegativeNet, (string) $notes);

            $txId = createHonorariumTransaction($pdo, [
                'activity_id' => $activityId,
                'person_id' => $personId,
                'role_type' => $roleType,
                'source_assignment_type' => 'manual',
                'source_assignment_id' => null,
                'rate_id' => null,
                'days' => number_format($days, 2, '.', ''),
                'jp' => number_format($jp, 2, '.', ''),
                'quantity' => number_format($qty, 2, '.', ''),
                'unit_rate' => number_format($unitRate, 2, '.', ''),
                'gross_amount' => number_format($grossAmount, 2, '.', ''),
                'tax_amount' => number_format($taxAmount, 2, '.', ''),
                'tax_verified_manual' => $taxVerified,
                'tax_notes' => $taxNotes,
                'net_amount' => number_format($netAmount, 2, '.', ''),
                'calculation_method' => $method,
                'status' => 'Draft',
                'submitted_reference' => null,
                'notes' => $notes,
            ], currentUser()['id'] ?? null, 'Transaksi honorarium manual dibuat.');

            $pdo->commit();
            flash('success', 'Transaksi honorarium berhasil dibuat.');
            redirect(baseUrl('modules/honorarium/index.php?action=view&id=' . $txId));
        }

        if ($postAction === 'adjust') {
            $txId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$txId) {
                throw new InvalidArgumentException('Transaksi tidak valid.');
            }
            adjustHonorariumTransaction($pdo, $txId, $_POST, currentUser()['id'] ?? null);
            $pdo->commit();
            flash('success', 'Penyesuaian honorarium disimpan dan dicatat dalam riwayat.');
            redirect(baseUrl('modules/honorarium/index.php?action=view&id=' . $txId));
        }

        if ($postAction === 'status') {
            $txId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$txId) {
                throw new InvalidArgumentException('Transaksi tidak valid.');
            }
            changeHonorariumStatus(
                $pdo,
                $txId,
                (string) ($_POST['status'] ?? ''),
                $_POST['submitted_reference'] ?? null,
                $_POST['notes'] ?? null,
                currentUser()['id'] ?? null
            );
            $pdo->commit();
            flash('success', 'Status pengajuan honorarium diperbarui.');
            redirect(baseUrl('modules/honorarium/index.php?action=view&id=' . $txId));
        }

        if ($postAction === 'archive') {
            $txId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$txId) {
                throw new InvalidArgumentException('Transaksi tidak valid.');
            }
            $stmt = $pdo->prepare('SELECT * FROM honorarium_transactions WHERE id = ? AND is_archived = 0');
            $stmt->execute([$txId]);
            $old = $stmt->fetch();
            if (!$old) {
                throw new InvalidArgumentException('Transaksi tidak ditemukan.');
            }
            $pdo->prepare('UPDATE honorarium_transactions SET is_archived = 1 WHERE id = ?')->execute([$txId]);
            auditLog($pdo, currentUser()['id'] ?? null, 'archive', 'honorarium_transaction', (string) $txId, $old, ['is_archived' => 1]);
            $pdo->commit();
            flash('success', 'Transaksi honorarium diarsipkan.');
            redirect(baseUrl('modules/honorarium/index.php'));
        }
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logServerError($e);
        $error = 'Data gagal disimpan karena konflik atau relasi tidak valid.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logServerError($e);
        $error = 'Terjadi kesalahan. Silakan coba lagi.';
    }
}

$activities = $pdo->query(
    "SELECT id, activity_code, activity_name, start_date, end_date, jp
     FROM activities WHERE status <> 'Dibatalkan'
     ORDER BY start_date DESC, activity_code"
)->fetchAll();
$people = $pdo->query('SELECT id, full_name FROM people WHERE is_active = 1 ORDER BY full_name')->fetchAll();

$filters = [
    'activity_id' => filter_input(INPUT_GET, 'activity_id', FILTER_VALIDATE_INT) ?: null,
    'person_id' => filter_input(INPUT_GET, 'person_id', FILTER_VALIDATE_INT) ?: null,
    'role_type' => trim((string) ($_GET['role_type'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
    'q' => trim((string) ($_GET['q'] ?? '')),
    'show_archived' => !empty($_GET['show_archived']) ? 1 : 0,
];

$row = null;
$adjustments = [];
$statusHistories = [];
$primaryBank = null;

if ($action === 'view' && $recordId) {
    $stmt = $pdo->prepare(
        'SELECT t.*, a.activity_code, a.activity_name, a.start_date, a.end_date, a.mak_code,
                pr.name AS program_name, p.full_name, p.nik, p.npwp
         FROM honorarium_transactions t
         JOIN activities a ON a.id = t.activity_id
         JOIN programs pr ON pr.id = a.program_id
         JOIN people p ON p.id = t.person_id
         WHERE t.id = ?'
    );
    $stmt->execute([$recordId]);
    $row = $stmt->fetch();
    if (!$row) {
        http_response_code(404);
        exit;
    }

    $bankStmt = $pdo->prepare(
        'SELECT b.name AS bank_name, pba.account_number, pba.account_name
         FROM person_bank_accounts pba
         JOIN banks b ON b.id = pba.bank_id
         WHERE pba.person_id = ? AND pba.is_active = 1
         ORDER BY pba.is_primary DESC, pba.id ASC
         LIMIT 1'
    );
    $bankStmt->execute([$row['person_id']]);
    $primaryBank = $bankStmt->fetch() ?: null;

    $adjStmt = $pdo->prepare(
        'SELECT ha.*, u.name AS user_name
         FROM honorarium_adjustments ha
         LEFT JOIN users u ON u.id = ha.adjusted_by
         WHERE ha.transaction_id = ?
         ORDER BY ha.adjusted_at DESC, ha.id DESC'
    );
    $adjStmt->execute([$recordId]);
    $adjustments = $adjStmt->fetchAll();

    $histStmt = $pdo->prepare(
        'SELECT hs.*, u.name AS user_name
         FROM honorarium_status_histories hs
         LEFT JOIN users u ON u.id = hs.changed_by
         WHERE hs.transaction_id = ?
         ORDER BY hs.changed_at DESC, hs.id DESC'
    );
    $histStmt->execute([$recordId]);
    $statusHistories = $histStmt->fetchAll();
}

if ($action === 'list') {
    $filterParts = buildHonorariumFilterParts($filters);
    $baseFrom = ' FROM honorarium_transactions t
                  JOIN activities a ON a.id = t.activity_id
                  JOIN people p ON p.id = t.person_id';

    $summaryStmt = $pdo->prepare(
        'SELECT COUNT(*) AS tx_count,
                COALESCE(SUM(t.gross_amount), 0) AS total_gross,
                COALESCE(SUM(t.tax_amount), 0) AS total_tax,
                COALESCE(SUM(t.net_amount), 0) AS total_net'
        . $baseFrom . $filterParts['where_sql']
    );
    $summaryStmt->execute($filterParts['params']);
    $summary = $summaryStmt->fetch() ?: ['tx_count' => 0, 'total_gross' => 0, 'total_tax' => 0, 'total_net' => 0];

    $roleRecapStmt = $pdo->prepare(
        'SELECT t.role_type, COUNT(*) AS tx_count,
                COALESCE(SUM(t.gross_amount), 0) AS total_gross,
                COALESCE(SUM(t.tax_amount), 0) AS total_tax,
                COALESCE(SUM(t.net_amount), 0) AS total_net'
        . $baseFrom . $filterParts['where_sql'] . ' GROUP BY t.role_type ORDER BY t.role_type'
    );
    $roleRecapStmt->execute($filterParts['params']);
    $roleRecap = $roleRecapStmt->fetchAll();

    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 20;
    $total = (int) $summary['tx_count'];
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);

    $listParams = [...$filterParts['params'], $perPage, ($page - 1) * $perPage];
    $listStmt = $pdo->prepare(
        'SELECT t.*, a.activity_code, a.activity_name, a.start_date, a.end_date, p.full_name'
        . $baseFrom . $filterParts['where_sql'] .
        ' ORDER BY a.start_date DESC, a.activity_code ASC, p.full_name ASC LIMIT ? OFFSET ?'
    );
    $listStmt->execute($listParams);
    $rows = $listStmt->fetchAll();

    $exportQuery = http_build_query(array_filter($filters, static fn($v) => $v !== null && $v !== '' && $v !== 0));
}

$pageTitle = 'Honorarium';
require dirname(dirname(__DIR__)) . '/includes/header.php';
?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<?php if ($action === 'list'): ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
      <h2>Honorarium Panitia &amp; Instruktur</h2>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if ($canManage): ?>
          <a class="button" href="?action=create">Tambah Manual</a>
        <?php endif; ?>
        <a class="button" href="<?= e(baseUrl('modules/honorarium/export.php')) ?><?= $exportQuery ? '?' . e($exportQuery) : '' ?>">Export CSV</a>
      </div>
    </div>

    <?php if ($canManage): ?>
      <form method="post" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);display:flex;gap:10px;align-items:end;flex-wrap:wrap;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="generate">
        <div style="flex:1;min-width:260px;">
          <label>Generate Honorarium dari Penugasan Kegiatan</label>
          <select name="activity_id" required style="margin-bottom:0;">
            <option value="">Pilih Kegiatan...</option>
            <?php foreach ($activities as $a): ?>
              <option value="<?= (int) $a['id'] ?>" <?= $filters['activity_id'] === (int) $a['id'] ? 'selected' : '' ?>>
                <?= e($a['activity_code'] . ' - ' . $a['activity_name'] . ' (' . $a['start_date'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit">Generate Transaksi</button>
      </form>
    <?php endif; ?>
  </div>

  <div class="grid">
    <div class="card"><strong>Jumlah Transaksi</strong><div class="stat"><?= (int) $summary['tx_count'] ?></div></div>
    <div class="card"><strong>Total Bruto</strong><div class="stat" style="font-size:22px;"><?= e(formatRupiah($summary['total_gross'])) ?></div></div>
    <div class="card"><strong>Total PPh 21 (Manual)</strong><div class="stat" style="font-size:22px;"><?= e(formatRupiah($summary['total_tax'])) ?></div></div>
    <div class="card"><strong>Total Net Diterima</strong><div class="stat" style="font-size:22px;"><?= e(formatRupiah($summary['total_net'])) ?></div></div>
  </div>

  <div class="card">
    <form method="get">
      <div style="display:grid;grid-template-columns:repeat(4,minmax(130px,1fr));gap:10px;">
        <input name="q" value="<?= e($filters['q']) ?>" placeholder="Cari kode/kegiatan/person/ref">
        <select name="activity_id">
          <option value="">Semua Kegiatan</option>
          <?php foreach ($activities as $a): ?>
            <option value="<?= (int) $a['id'] ?>" <?= $filters['activity_id'] === (int) $a['id'] ? 'selected' : '' ?>>
              <?= e($a['activity_code'] . ' - ' . $a['activity_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <select name="person_id">
          <option value="">Semua Person</option>
          <?php foreach ($people as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= $filters['person_id'] === (int) $p['id'] ? 'selected' : '' ?>>
              <?= e($p['full_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <select name="role_type">
          <option value="">Semua Peran</option>
          <?php foreach ($roleTypes as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= $filters['role_type'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="status">
          <option value="">Semua Status</option>
          <?php foreach ($statuses as $s): ?>
            <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="date" name="from" value="<?= e($filters['from']) ?>" title="Periode Dari">
        <input type="date" name="to" value="<?= e($filters['to']) ?>" title="Periode Sampai">
        <label style="display:flex;align-items:center;gap:6px;font-weight:400;margin:0;">
          <input type="checkbox" name="show_archived" value="1" <?= $filters['show_archived'] ? 'checked' : '' ?> style="width:auto;margin:0;">
          Tampilkan Arsip
        </label>
      </div>
      <div style="margin-top:10px;display:flex;gap:8px;">
        <button type="submit">Terapkan Filter</button>
        <a class="button" href="?">Reset</a>
      </div>
    </form>
  </div>

  <?php if ($roleRecap): ?>
    <div class="card">
      <h3>Rekap per Peran</h3>
      <table>
        <thead><tr><th>Peran</th><th>Jumlah</th><th>Bruto</th><th>PPh 21 (Manual)</th><th>Net</th></tr></thead>
        <tbody>
          <?php foreach ($roleRecap as $rr): ?>
            <tr>
              <td><?= e($roleTypes[$rr['role_type']] ?? $rr['role_type']) ?></td>
              <td><?= (int) $rr['tx_count'] ?></td>
              <td><?= e(formatRupiah($rr['total_gross'])) ?></td>
              <td><?= e(formatRupiah($rr['total_tax'])) ?></td>
              <td><?= e(formatRupiah($rr['total_net'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <div class="card">
    <p style="margin-top:0;"><small>Catatan kebijakan: Nilai PPh 21 menggunakan input &amp; verifikasi manual Admin Keuangan (belum ada rumus persentase tetap yang disahkan).</small></p>
    <table>
      <thead>
        <tr>
          <th>Kegiatan</th>
          <th>Person</th>
          <th>Peran</th>
          <th>Metode &amp; Parameter</th>
          <th>Bruto</th>
          <th>PPh 21</th>
          <th>Net</th>
          <th>Status &amp; Ref</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td>
              <strong><?= e($r['activity_code']) ?></strong><br>
              <small><?= e($r['activity_name']) ?></small><br>
              <small><?= e($r['start_date']) ?> s.d. <?= e($r['end_date']) ?></small>
            </td>
            <td><?= e($r['full_name']) ?></td>
            <td><?= e($roleTypes[$r['role_type']] ?? $r['role_type']) ?></td>
            <td>
              <?= e($r['calculation_method']) ?><br>
              <small>JP: <?= e($r['jp']) ?> | Hari: <?= e($r['days']) ?> | Qty: <?= e($r['quantity']) ?></small><br>
              <small>Tarif: <?= e(formatRupiah($r['unit_rate'])) ?></small>
            </td>
            <td><?= e(formatRupiah($r['gross_amount'])) ?></td>
            <td>
              <?= e(formatRupiah($r['tax_amount'])) ?><br>
              <small><?= $r['tax_verified_manual'] ? 'Verifikasi Manual' : 'Belum Verifikasi' ?></small>
            </td>
            <td><strong><?= e(formatRupiah($r['net_amount'])) ?></strong></td>
            <td>
              <?= e($r['status']) ?>
              <?php if ($r['submitted_reference']): ?>
                <br><small>Ref: <?= e($r['submitted_reference']) ?></small>
              <?php endif; ?>
              <?php if ($r['is_archived']): ?>
                <br><small>[Diarsipkan]</small>
              <?php endif; ?>
            </td>
            <td><a class="button" href="?action=view&id=<?= (int) $r['id'] ?>">Detail</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="9">Belum ada transaksi honorarium.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
    <p>Halaman <?= $page ?> dari <?= $pages ?> (<?= $total ?> transaksi)</p>
  </div>

<?php elseif ($action === 'create' && $canManage): ?>
  <div class="card">
    <h2>Tambah Transaksi Honorarium Manual</h2>
    <form method="post">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="manual_create">
      <label>Kegiatan</label>
      <select name="activity_id" required>
        <option value="">Pilih Kegiatan</option>
        <?php foreach ($activities as $a): ?>
          <option value="<?= (int) $a['id'] ?>"><?= e($a['activity_code'] . ' - ' . $a['activity_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <label>Person</label>
      <select name="person_id" required>
        <option value="">Pilih Person</option>
        <?php foreach ($people as $p): ?>
          <option value="<?= (int) $p['id'] ?>"><?= e($p['full_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <label>Peran</label>
      <select name="role_type" required>
        <?php foreach ($roleTypes as $k => $lbl): ?>
          <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <label>Metode Perhitungan</label>
      <select name="calculation_method" required>
        <?php foreach ($methods as $k => $lbl): ?>
          <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <label>Jumlah Hari (untuk metode Per Hari)</label>
      <input type="number" step="0.01" min="0" name="days" value="1">
      <label>JP (untuk metode Per JP)</label>
      <input type="number" step="0.01" min="0" name="jp" value="0">
      <label>Kuantitas / Pengali</label>
      <input type="number" step="0.01" min="0" name="quantity" value="1">
      <label>Tarif Satuan (Snapshot)</label>
      <input type="number" step="0.01" min="0" name="unit_rate" value="0">
      <label>Bruto Manual (hanya dipakai bila metode = Manual)</label>
      <input type="number" step="0.01" min="0" name="gross_amount" value="0">
      <label>PPh 21 / Potongan Pajak (Input Manual Keuangan)</label>
      <input type="number" step="0.01" min="0" name="tax_amount" value="0">
      <label style="display:flex;align-items:center;gap:6px;font-weight:400;">
        <input type="checkbox" name="tax_verified_manual" value="1" checked style="width:auto;margin:0;">
        Tandai PPh 21 sebagai Verifikasi Manual Keuangan
      </label>
      <label>Catatan Pajak</label>
      <input name="tax_notes" maxlength="255" placeholder="Mis. Potongan PPh 21 sesuai bukti potong">
      <label style="display:flex;align-items:center;gap:6px;font-weight:400;">
        <input type="checkbox" name="allow_negative_net" value="1" style="width:auto;margin:0;">
        Izinkan nilai net negatif (wajib isi catatan alasan di bawah)
      </label>
      <label>Catatan Transaksi</label>
      <textarea name="notes"></textarea>
      <button type="submit">Simpan Transaksi</button>
      <a class="button" href="?">Batal</a>
    </form>
  </div>

<?php elseif ($action === 'view' && $row): ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
      <h2>Detail Honorarium #<?= (int) $row['id'] ?> — <?= e($row['full_name']) ?></h2>
      <a class="button" href="?">Kembali ke Daftar</a>
    </div>
    <p><strong>Kegiatan:</strong> <?= e($row['activity_code'] . ' - ' . $row['activity_name']) ?> (<?= e($row['start_date']) ?> s.d. <?= e($row['end_date']) ?>)</p>
    <p><strong>Program:</strong> <?= e($row['program_name']) ?> | <strong>MAK:</strong> <?= e($row['mak_code'] ?: '-') ?></p>
    <p><strong>Peran:</strong> <?= e($roleTypes[$row['role_type']] ?? $row['role_type']) ?> | <strong>Sumber:</strong> <?= e($row['source_assignment_type']) ?><?= $row['source_assignment_id'] ? ' #' . (int) $row['source_assignment_id'] : '' ?></p>
    <p><strong>NIK:</strong> <?= e($canViewSensitive ? ($row['nik'] ?: '-') : '***') ?> | <strong>NPWP:</strong> <?= e($canViewSensitive ? ($row['npwp'] ?: '-') : '***') ?></p>
    <p>
      <strong>Rekening Utama:</strong>
      <?php if ($primaryBank): ?>
        <?= e($primaryBank['bank_name']) ?> —
        <?= e($canViewSensitive ? $primaryBank['account_number'] : '***') ?>
        (a.n. <?= e($primaryBank['account_name']) ?>)
      <?php else: ?>
        Belum ada rekening aktif.
      <?php endif; ?>
    </p>
    <hr style="border:0;border-top:1px solid var(--border);margin:14px 0;">
    <p><strong>Metode Perhitungan:</strong> <?= e($methods[$row['calculation_method']] ?? $row['calculation_method']) ?></p>
    <p><strong>Parameter Snapshot:</strong> Hari = <?= e($row['days']) ?> | JP = <?= e($row['jp']) ?> | Kuantitas = <?= e($row['quantity']) ?> | Tarif Satuan = <?= e(formatRupiah($row['unit_rate'])) ?></p>
    <p><strong>Bruto:</strong> <?= e(formatRupiah($row['gross_amount'])) ?></p>
    <p>
      <strong>PPh 21 / Potongan:</strong> <?= e(formatRupiah($row['tax_amount'])) ?>
      (<?= $row['tax_verified_manual'] ? 'Verifikasi Manual Keuangan' : 'Belum Diverifikasi' ?>)
      <?php if ($row['tax_notes']): ?> — <?= e($row['tax_notes']) ?><?php endif; ?>
    </p>
    <p><strong>Net Diterima:</strong> <strong><?= e(formatRupiah($row['net_amount'])) ?></strong></p>
    <p><strong>Status:</strong> <?= e($row['status']) ?> | <strong>No. Referensi (SIKU/SPM):</strong> <?= e($row['submitted_reference'] ?: '-') ?></p>
    <p><strong>Catatan:</strong> <?= e($row['notes'] ?: '-') ?></p>
  </div>

  <?php if ($canManage && !$row['is_archived']): ?>
    <div class="grid">
      <div class="card">
        <h3>Penyesuaian Nilai &amp; Pajak</h3>
        <form method="post">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="adjust">
          <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
          <label>Metode Perhitungan</label>
          <select name="calculation_method">
            <?php foreach ($methods as $k => $lbl): ?>
              <option value="<?= e($k) ?>" <?= $row['calculation_method'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          <label>Hari</label>
          <input type="number" step="0.01" min="0" name="days" value="<?= e($row['days']) ?>">
          <label>JP</label>
          <input type="number" step="0.01" min="0" name="jp" value="<?= e($row['jp']) ?>">
          <label>Kuantitas</label>
          <input type="number" step="0.01" min="0" name="quantity" value="<?= e($row['quantity']) ?>">
          <label>Tarif Satuan</label>
          <input type="number" step="0.01" min="0" name="unit_rate" value="<?= e($row['unit_rate']) ?>">
          <label>Bruto (dipakai bila metode = Manual)</label>
          <input type="number" step="0.01" min="0" name="gross_amount" value="<?= e($row['gross_amount']) ?>">
          <label>PPh 21 / Potongan Pajak (Manual)</label>
          <input type="number" step="0.01" min="0" name="tax_amount" value="<?= e($row['tax_amount']) ?>">
          <label style="display:flex;align-items:center;gap:6px;font-weight:400;">
            <input type="checkbox" name="tax_verified_manual" value="1" <?= $row['tax_verified_manual'] ? 'checked' : '' ?> style="width:auto;margin:0;">
            Verifikasi Manual Keuangan
          </label>
          <label>Catatan Pajak</label>
          <input name="tax_notes" maxlength="255" value="<?= e($row['tax_notes'] ?? '') ?>">
          <label>Catatan Transaksi</label>
          <textarea name="notes"><?= e($row['notes'] ?? '') ?></textarea>
          <label style="display:flex;align-items:center;gap:6px;font-weight:400;">
            <input type="checkbox" name="allow_negative_net" value="1" style="width:auto;margin:0;">
            Izinkan net negatif (dengan alasan khusus)
          </label>
          <label>Alasan Penyesuaian (Wajib)</label>
          <textarea name="reason" required placeholder="Jelaskan alasan perubahan nilai atau pajak"></textarea>
          <button type="submit">Simpan Penyesuaian</button>
        </form>
      </div>

      <div class="card">
        <h3>Update Status Pengajuan</h3>
        <form method="post">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="status">
          <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
          <label>Status Baru</label>
          <select name="status">
            <?php foreach ($statuses as $s): ?>
              <option value="<?= e($s) ?>" <?= $row['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
          </select>
          <label>Nomor Referensi Pengajuan (SIKU / SPM / Bukti)</label>
          <input name="submitted_reference" maxlength="150" value="<?= e($row['submitted_reference'] ?? '') ?>">
          <label>Catatan Perubahan Status</label>
          <textarea name="notes" placeholder="Catatan pemeriksaan/pengajuan/penolakan"></textarea>
          <button type="submit">Simpan Status</button>
        </form>

        <hr style="border:0;border-top:1px solid var(--border);margin:18px 0;">
        <form method="post" onsubmit="return confirm('Arsipkan transaksi honorarium ini?')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="archive">
          <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
          <button type="submit" style="background:var(--danger);">Arsipkan Transaksi</button>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <div class="card">
    <h3>Riwayat Penyesuaian Nilai</h3>
    <table>
      <thead><tr><th>Waktu</th><th>Pengguna</th><th>Field</th><th>Nilai Lama</th><th>Nilai Baru</th><th>Alasan</th></tr></thead>
      <tbody>
        <?php foreach ($adjustments as $adj): ?>
          <tr>
            <td><?= e($adj['adjusted_at']) ?></td>
            <td><?= e($adj['user_name'] ?: '-') ?></td>
            <td><?= e($adj['field_name']) ?></td>
            <td><?= e($adj['old_value'] ?? '-') ?></td>
            <td><?= e($adj['new_value'] ?? '-') ?></td>
            <td><?= e($adj['reason']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$adjustments): ?><tr><td colspan="6">Belum ada penyesuaian nilai.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h3>Riwayat Status Pengajuan</h3>
    <table>
      <thead><tr><th>Waktu</th><th>Pengguna</th><th>Status Lama</th><th>Status Baru</th><th>Referensi</th><th>Catatan</th></tr></thead>
      <tbody>
        <?php foreach ($statusHistories as $hist): ?>
          <tr>
            <td><?= e($hist['changed_at']) ?></td>
            <td><?= e($hist['user_name'] ?: '-') ?></td>
            <td><?= e($hist['old_status'] ?? '-') ?></td>
            <td><?= e($hist['new_status']) ?></td>
            <td><?= e($hist['reference_no'] ?? '-') ?></td>
            <td><?= e($hist['notes'] ?? '-') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$statusHistories): ?><tr><td colspan="6">Belum ada riwayat status.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php require dirname(dirname(__DIR__)) . '/includes/footer.php'; ?>
