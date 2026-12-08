<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_once dirname(dirname(__DIR__)) . '/includes/historical_import.php';

if (!hasPermission('documents.manage') && !hasPermission('participants.manage') && !hasPermission('activities.manage')) {
    requirePermission('documents.manage');
}

$pdo = databaseConnection();
$action = (string) ($_GET['action'] ?? 'list');
$batchId = filter_input(INPUT_GET, 'batch_id', FILTER_VALIDATE_INT) ?: null;
$error = flash('error');
$success = flash('success');
$importTypes = historicalImportTypes();

function detectHistoricalCsvDelimiter(string $header): string
{
    $counts = [',' => substr_count($header, ','), ';' => substr_count($header, ';'), "\t" => substr_count($header, "\t")];
    arsort($counts);
    return (string) array_key_first($counts);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $postAction = (string) ($_POST['action'] ?? '');

    try {
        if ($postAction === 'upload') {
            $moduleType = (string) ($_POST['module_type'] ?? '');
            $sheetName = trim((string) ($_POST['sheet_name'] ?? ''));
            $sourceTotal = trim((string) ($_POST['source_total'] ?? ''));

            if (!array_key_exists($moduleType, $importTypes)) {
                throw new InvalidArgumentException('Jenis import historis tidak valid.');
            }
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('File CSV wajib diunggah.');
            }
            $name = (string) $_FILES['file']['name'];
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'csv') {
                throw new InvalidArgumentException('Gunakan file CSV hasil ekspor sheet workbook.');
            }
            if ((int) $_FILES['file']['size'] > 2 * 1024 * 1024) {
                throw new InvalidArgumentException('Ukuran file maksimal 2 MB.');
            }

            $uploadDir = ROOT_PATH . '/uploads';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0700, true);
            }
            $uploadPath = $uploadDir . '/' . bin2hex(random_bytes(8)) . '.csv';
            if (!move_uploaded_file($_FILES['file']['tmp_name'], $uploadPath)) {
                throw new RuntimeException('Gagal menyimpan file unggahan.');
            }

            $handle = fopen($uploadPath, 'rb');
            if (!$handle) {
                @unlink($uploadPath);
                throw new RuntimeException('File CSV tidak dapat dibaca.');
            }
            $first = fgets($handle);
            rewind($handle);
            $delimiter = detectHistoricalCsvDelimiter((string) $first);
            $headers = fgetcsv($handle, 0, $delimiter, '"', '\\');
            if (!$headers) {
                fclose($handle);
                @unlink($uploadPath);
                throw new InvalidArgumentException('Header kolom CSV tidak ditemukan.');
            }
            $headers = array_map(static fn($h) => trim((string) $h), $headers);

            $rows = [];
            while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                if (count($row) === 1 && trim((string) $row[0]) === '') {
                    continue;
                }
                $rows[] = array_pad($row, count($headers), '');
            }
            fclose($handle);
            @unlink($uploadPath);

            $pdo->beginTransaction();
            $batchId = stageHistoricalCsvRows($pdo, $name, $sheetName, $moduleType, $sourceTotal, $rows, currentUser()['id'] ?? null);
            $pdo->commit();
            $_SESSION['hist_headers'][$batchId] = $headers;
            flash('success', 'File masuk staging. Lanjutkan pemetaan kolom untuk validasi & rekonsiliasi.');
            redirect(baseUrl('modules/reports/historical_import.php?action=map&batch_id=' . $batchId));
        }

        if ($postAction === 'preview') {
            $batchId = filter_input(INPUT_POST, 'batch_id', FILTER_VALIDATE_INT);
            $mapping = $_POST['mapping'] ?? [];
            $sourceTotal = trim((string) ($_POST['source_total'] ?? ''));
            $reconciliationNote = trim((string) ($_POST['reconciliation_note'] ?? ''));
            if (!$batchId || !is_array($mapping)) {
                throw new InvalidArgumentException('Batch atau pemetaan tidak valid.');
            }
            $pdo->beginTransaction();
            $res = validateAndPreviewHistoricalBatch($pdo, $batchId, $mapping, $sourceTotal, $reconciliationNote);
            $pdo->commit();
            flash('success', "Preview siap: {$res['valid']} valid, {$res['error']} perlu tinjauan staging, {$res['warnings']} peringatan format angka/rekening.");
            redirect(baseUrl('modules/reports/historical_import.php?action=preview&batch_id=' . $batchId));
        }

        if ($postAction === 'commit') {
            $batchId = filter_input(INPUT_POST, 'batch_id', FILTER_VALIDATE_INT);
            $allowPartial = !empty($_POST['allow_partial']);
            if (!$batchId) {
                throw new InvalidArgumentException('Batch tidak valid.');
            }
            $pdo->beginTransaction();
            $res = commitHistoricalBatch($pdo, $batchId, $allowPartial, currentUser()['id'] ?? null);
            $pdo->commit();
            flash('success', "Commit selesai: {$res['committed']} baris diproses, {$res['kept_in_staging']} baris tetap di staging untuk pemeriksaan.");
            redirect(baseUrl('modules/reports/historical_import.php?action=preview&batch_id=' . $batchId));
        }
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logServerError($e);
        $error = 'Terjadi kesalahan saat memproses import historis.';
    }
}

$batches = $pdo->query(
    'SELECT b.*, u.name AS uploader_name
     FROM historical_import_batches b
     LEFT JOIN users u ON u.id = b.uploaded_by
     ORDER BY b.created_at DESC, b.id DESC LIMIT 30'
)->fetchAll();

$batch = null;
$stagingRows = [];
if ($batchId) {
    $stmt = $pdo->prepare('SELECT * FROM historical_import_batches WHERE id = ?');
    $stmt->execute([$batchId]);
    $batch = $stmt->fetch() ?: null;
    if ($batch) {
        $rStmt = $pdo->prepare('SELECT * FROM historical_import_rows WHERE batch_id = ? ORDER BY `row_number`');
        $rStmt->execute([$batchId]);
        $stagingRows = $rStmt->fetchAll();
    }
}

$pageTitle = 'Import Historis & Rekonsiliasi';
require dirname(dirname(__DIR__)) . '/includes/header.php';
?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
    <h2>Import Historis &amp; Rekonsiliasi Workbook</h2>
    <a class="button" href="?">Daftar Batch</a>
  </div>
  <p style="margin-bottom:0;"><small>Mendukung rekap kegiatan, link sertifikat, data panitia, data instruktur, dan sheet voucher dalam format CSV melalui staging, validasi, peringatan kehilangan leading zero rekening/NIK, dan rekonsiliasi total workbook sumber.</small></p>
</div>

<?php if ($action === 'map' && $batch):
  $headers = $_SESSION['hist_headers'][$batchId] ?? [];
  $fields = historicalFieldDefinitions($batch['module_type']);
?>
  <div class="card">
    <h3>Pemetaan Kolom — <?= e($batch['source_filename']) ?> (<?= e($importTypes[$batch['module_type']] ?? $batch['module_type']) ?>)</h3>
    <form method="post">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="preview">
      <input type="hidden" name="batch_id" value="<?= (int) $batch['id'] ?>">
      <?php foreach ($fields as $fieldKey => $meta): ?>
        <label><?= e($meta['label']) ?> <?= !empty($meta['required']) ? '*' : '' ?></label>
        <select name="mapping[<?= e($fieldKey) ?>]" <?= !empty($meta['required']) ? 'required' : '' ?>>
          <option value="">-- Abaikan --</option>
          <?php foreach ($headers as $idx => $h): ?>
            <option value="<?= (int) $idx ?>"><?= e($h !== '' ? $h : 'Kolom #' . ($idx + 1)) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endforeach; ?>
      <label>Total Workbook Sumber (untuk Rekonsiliasi)</label>
      <input name="source_total" value="<?= e($batch['source_total'] ?? '') ?>" placeholder="Mis. 30 baris atau Rp 12.000.000">
      <label>Catatan Rekonsiliasi</label>
      <textarea name="reconciliation_note"><?= e($batch['reconciliation_note'] ?? '') ?></textarea>
      <button type="submit">Validasi &amp; Preview Staging</button>
    </form>
  </div>

<?php elseif ($action === 'preview' && $batch): ?>
  <div class="card">
    <h3>Ringkasan Rekonsiliasi Batch #<?= (int) $batch['id'] ?> — <?= e($batch['source_filename']) ?></h3>
    <p><strong>Jenis:</strong> <?= e($importTypes[$batch['module_type']] ?? $batch['module_type']) ?> | <strong>Sheet:</strong> <?= e($batch['sheet_name'] ?: '-') ?> | <strong>Status:</strong> <?= e($batch['status']) ?></p>
    <p><strong>Total Baris:</strong> <?= (int) $batch['total_rows'] ?> | <strong>Valid:</strong> <?= (int) $batch['valid_rows'] ?> | <strong>Perlu Tinjauan/Error (Tetap di Staging):</strong> <?= (int) $batch['error_rows'] ?></p>
    <p><strong>Total Workbook Sumber:</strong> <?= e($batch['source_total'] ?: '-') ?> | <strong>Hasil Rekonsiliasi:</strong> <?= e($batch['reconciled_total'] ?: '-') ?></p>
    <p><strong>Catatan Rekonsiliasi:</strong> <?= e($batch['reconciliation_note'] ?: '-') ?></p>

    <?php if ($batch['status'] === 'Preview'): ?>
      <form method="post" style="margin-top:12px;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="commit">
        <input type="hidden" name="batch_id" value="<?= (int) $batch['id'] ?>">
        <?php if ((int) $batch['error_rows'] > 0): ?>
          <label style="display:flex;align-items:center;gap:6px;font-weight:400;">
            <input type="checkbox" name="allow_partial" value="1" style="width:auto;margin:0;">
            Commit parsial: simpan baris Valid saja dan biarkan baris bermasalah tetap di staging untuk pemeriksaan manual
          </label>
        <?php endif; ?>
        <button type="submit">Konfirmasi &amp; Commit Data Valid</button>
      </form>
    <?php endif; ?>
  </div>

  <div class="card">
    <h3>Preview Staging Baris</h3>
    <table>
      <thead><tr><th>Baris</th><th>Status</th><th>Data Terpetakan</th><th>Pesan Validasi</th><th>Peringatan Format/Rekening</th></tr></thead>
      <tbody>
        <?php foreach ($stagingRows as $sr): ?>
          <tr>
            <td><?= (int) $sr['row_number'] ?></td>
            <td><?= e($sr['validation_status']) ?></td>
            <td><small><?= e($sr['mapped_data_json'] ?: $sr['raw_data_json']) ?></small></td>
            <td><?= e($sr['validation_message'] ?: '-') ?></td>
            <td><?= e($sr['warning_message'] ?: '-') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

<?php else: ?>
  <div class="card">
    <h3>Unggah CSV Sheet Workbook</h3>
    <form method="post" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="upload">
      <label>Jenis Data Historis</label>
      <select name="module_type" required>
        <?php foreach ($importTypes as $k => $lbl): ?>
          <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <label>Nama Sheet Sumber</label>
      <input name="sheet_name" maxlength="255" placeholder="Mis. Rekap Desember 2026 / Voucher Kelas A">
      <label>Total Workbook Sumber (Opsional, untuk Rekonsiliasi)</label>
      <input name="source_total" maxlength="255" placeholder="Mis. 25 baris atau total nominal">
      <label>File CSV</label>
      <input type="file" name="file" accept=".csv" required>
      <button type="submit">Unggah ke Staging</button>
    </form>
  </div>

  <div class="card">
    <h3>Riwayat Batch Import &amp; Rekonsiliasi</h3>
    <table>
      <thead><tr><th>ID</th><th>Waktu</th><th>Pengguna</th><th>File &amp; Sheet</th><th>Jenis</th><th>Status</th><th>Valid / Error</th><th>Rekonsiliasi</th><th>Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($batches as $b): ?>
          <tr>
            <td>#<?= (int) $b['id'] ?></td>
            <td><?= e($b['created_at']) ?></td>
            <td><?= e($b['uploader_name'] ?: '-') ?></td>
            <td><?= e($b['source_filename']) ?><br><small>Sheet: <?= e($b['sheet_name'] ?: '-') ?></small></td>
            <td><?= e($importTypes[$b['module_type']] ?? $b['module_type']) ?></td>
            <td><?= e($b['status']) ?></td>
            <td><?= (int) $b['valid_rows'] ?> / <?= (int) $b['error_rows'] ?> (total <?= (int) $b['total_rows'] ?>)</td>
            <td><small>Sumber: <?= e($b['source_total'] ?: '-') ?><br>Hasil: <?= e($b['reconciled_total'] ?: '-') ?></small></td>
            <td><a class="button" href="?action=preview&batch_id=<?= (int) $b['id'] ?>">Detail</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$batches): ?><tr><td colspan="9">Belum ada batch import historis.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php require dirname(dirname(__DIR__)) . '/includes/footer.php'; ?>
