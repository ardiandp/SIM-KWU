<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_once dirname(dirname(__DIR__)) . '/includes/master_data.php';

$entitySlug = (string) ($_GET['entity'] ?? 'programs');
$entity = masterEntity($entitySlug);
if (!$entity) {
    http_response_code(404);
    exit;
}
requirePermission($entity['permission']);

$pdo = databaseConnection();
$action = (string) ($_GET['action'] ?? 'list');
$error = flash('error');
$success = flash('success');

$oldAudit = null;
$recordId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $postAction = $_POST['action'] ?? '';

    try {
        $pdo->beginTransaction();

        if (in_array($postAction, ['account_create', 'account_deactivate', 'account_primary'], true)) {
            if (!hasPermission('person_accounts.manage') || $entitySlug !== 'people') {
                throw new InvalidArgumentException('Anda tidak berwenang mengelola rekening person.');
            }
            $personId = filter_input(INPUT_POST, 'person_id', FILTER_VALIDATE_INT);
            if (!$personId) throw new InvalidArgumentException('Person tidak valid.');

            if ($postAction === 'account_create') {
                $bankId = filter_input(INPUT_POST, 'bank_id', FILTER_VALIDATE_INT);
                $accountNumber = trim((string) ($_POST['account_number'] ?? ''));
                $accountName = trim((string) ($_POST['account_name'] ?? ''));
                $isPrimary = isset($_POST['is_primary']) ? 1 : 0;
                if (!$bankId || $accountNumber === '' || $accountName === '') {
                    throw new InvalidArgumentException('Bank, nomor rekening, dan nama rekening wajib diisi.');
                }
                if (!preg_match('/^[0-9][0-9 -]{2,99}$/', $accountNumber)) {
                    throw new InvalidArgumentException('Nomor rekening hanya boleh berisi angka, spasi, atau strip.');
                }
                if ($isPrimary) {
                    $pdo->prepare('UPDATE person_bank_accounts SET is_primary = 0 WHERE person_id = ?')->execute([$personId]);
                }
                $stmt = $pdo->prepare(
                    'INSERT INTO person_bank_accounts
                     (person_id, bank_id, account_number, account_name, is_primary, is_active)
                     VALUES (?, ?, ?, ?, ?, 1)'
                );
                $stmt->execute([$personId, $bankId, $accountNumber, $accountName, $isPrimary]);
                auditLog($pdo, currentUser()['id'] ?? null, 'create', 'person_bank_account', (string) $pdo->lastInsertId(), [], [
                    'person_id' => $personId, 'bank_id' => $bankId, 'account_number' => $accountNumber,
                    'account_name' => $accountName, 'is_primary' => $isPrimary,
                ]);
            } else {
                $accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT);
                if (!$accountId) throw new InvalidArgumentException('Rekening tidak valid.');
                $stmt = $pdo->prepare('SELECT * FROM person_bank_accounts WHERE id = ? AND person_id = ?');
                $stmt->execute([$accountId, $personId]);
                $old = $stmt->fetch();
                if (!$old) throw new InvalidArgumentException('Rekening tidak ditemukan.');

                if ($postAction === 'account_primary') {
                    $pdo->prepare('UPDATE person_bank_accounts SET is_primary = 0 WHERE person_id = ?')->execute([$personId]);
                    $pdo->prepare('UPDATE person_bank_accounts SET is_primary = 1, is_active = 1 WHERE id = ?')->execute([$accountId]);
                    auditLog($pdo, currentUser()['id'] ?? null, 'set_primary', 'person_bank_account', (string) $accountId, $old, ['is_primary' => 1]);
                } else {
                    $pdo->prepare('UPDATE person_bank_accounts SET is_primary = 0, is_active = 0 WHERE id = ?')->execute([$accountId]);
                    auditLog($pdo, currentUser()['id'] ?? null, 'deactivate', 'person_bank_account', (string) $accountId, $old, ['is_active' => 0]);
                }
            }

            $pdo->commit();
            flash('success', 'Rekening person berhasil diperbarui.');
            redirect(baseUrl('modules/master/index.php?entity=people&action=view&id=' . $personId));
        }

        if ($postAction === 'deactivate') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) throw new InvalidArgumentException('Record tidak valid.');
            $stmt = $pdo->prepare('SELECT * FROM ' . $entity['table'] . ' WHERE id = ?');
            $stmt->execute([$id]);
            $old = $stmt->fetch();
            if (!$old) throw new InvalidArgumentException('Data tidak ditemukan.');
            $pdo->prepare('UPDATE ' . $entity['table'] . ' SET is_active = 0 WHERE id = ?')->execute([$id]);
            auditLog($pdo, currentUser()['id'] ?? null, 'deactivate', $entitySlug, (string) $id, $old, ['is_active' => 0]);
            $pdo->commit();
            flash('success', 'Data dinonaktifkan.');
            redirect(baseUrl('modules/master/index.php?entity=' . urlencode($entitySlug)));
        }

        $data = [];
        foreach ($entity['fields'] as $fieldName => $field) {
            $value = trim((string) ($_POST[$fieldName] ?? ''));
            if (($field['required'] ?? false) && $value === '') {
                throw new InvalidArgumentException($field['label'] . ' wajib diisi.');
            }
            if (($field['type'] ?? '') === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Email tidak valid.');
            }
            if (($field['type'] ?? '') === 'number' && $value !== '' && !is_numeric($value)) {
                throw new InvalidArgumentException($field['label'] . ' harus berupa angka.');
            }
            if ($fieldName === 'nik' && $value !== '' && !preg_match('/^\d{16}$/', $value)) {
                throw new InvalidArgumentException('NIK harus terdiri dari 16 digit.');
            }
            if (($field['type'] ?? '') === 'date' && $value !== '') {
                $date = DateTime::createFromFormat('Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value) {
                    throw new InvalidArgumentException($field['label'] . ' tidak valid.');
                }
            }
            if ($fieldName === 'program_id') {
                $data[$fieldName] = $value === '' ? null : (int) $value;
            } elseif ($field['type'] === 'number') {
                $data[$fieldName] = $value === '' ? null : $value;
            } elseif ($fieldName === 'role_type') {
                $data[$fieldName] = $value;
            } else {
                $data[$fieldName] = $value === '' ? null : $value;
            }
        }

        if ($entitySlug === 'people' && isset($data['nik']) && $data['nik'] !== null) {
            $stmt = $pdo->prepare('SELECT id, full_name FROM people WHERE nik = ? AND id <> ?');
            $stmt->execute([$data['nik'], (int) ($_POST['id'] ?? 0)]);
            if ($duplicate = $stmt->fetch()) {
                throw new InvalidArgumentException('NIK sudah digunakan oleh ' . $duplicate['full_name'] . '.');
            }
        }
        if (in_array($entitySlug, ['programs', 'banks'], true) && isset($data['code']) && $data['code'] !== null) {
            $column = $entitySlug === 'programs' ? 'code' : 'code';
            $stmt = $pdo->prepare('SELECT id FROM ' . $entity['table'] . ' WHERE ' . $column . ' = ? AND id <> ?');
            $stmt->execute([$data['code'], (int) ($_POST['id'] ?? 0)]);
            if ($stmt->fetch()) throw new InvalidArgumentException('Kode sudah digunakan.');
        }
        if ($entitySlug === 'rates') {
            if ($data['jp_min'] !== null && $data['jp_max'] !== null && (float) $data['jp_min'] > (float) $data['jp_max']) {
                throw new InvalidArgumentException('JP minimum tidak boleh lebih besar dari JP maksimum.');
            }
            if ($data['effective_to'] !== null && $data['effective_to'] < $data['effective_from']) {
                throw new InvalidArgumentException('Tanggal akhir tarif tidak boleh sebelum tanggal mulai.');
            }
            if ((float) $data['unit_rate'] < 0) throw new InvalidArgumentException('Nilai satuan tidak boleh negatif.');
        }

        $postedId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($postedId) {
            $stmt = $pdo->prepare('SELECT * FROM ' . $entity['table'] . ' WHERE id = ?');
            $stmt->execute([$postedId]);
            $old = $stmt->fetch();
            if (!$old) throw new InvalidArgumentException('Data tidak ditemukan.');

            $sets = [];
            $params = [];
            foreach ($data as $column => $value) {
                $sets[] = $column . ' = ?';
                $params[] = $value;
            }
            $params[] = $postedId;
            $pdo->prepare('UPDATE ' . $entity['table'] . ' SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
            auditLog($pdo, currentUser()['id'] ?? null, 'update', $entitySlug, (string) $postedId, $old, $data);
            $successText = 'Data berhasil diperbarui.';
        } else {
            $columns = array_keys($data);
            $placeholders = array_fill(0, count($columns), '?');
            $pdo->prepare(
                'INSERT INTO ' . $entity['table'] . ' (' . implode(', ', $columns) . ', is_active) VALUES (' .
                implode(', ', $placeholders) . ', 1)'
            )->execute(array_values($data));
            $newId = (string) $pdo->lastInsertId();
            auditLog($pdo, currentUser()['id'] ?? null, 'create', $entitySlug, $newId, [], $data);
            $successText = 'Data berhasil dibuat.';
        }

        $pdo->commit();
        flash('success', $successText);
        redirect(baseUrl('modules/master/index.php?entity=' . urlencode($entitySlug)));
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logServerError($exception);
        $error = 'Data bertentangan atau nilai unik sudah digunakan.';
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logServerError($exception);
        $error = 'Terjadi kesalahan. Silakan coba lagi.';
    }
}

if ($action === 'view' && $recordId) {
    $stmt = $pdo->prepare('SELECT * FROM ' . $entity['table'] . ' WHERE id = ?');
    $stmt->execute([$recordId]);
    $row = $stmt->fetch();
    if (!$row) {
        http_response_code(404);
        exit;
    }
} elseif (($action === 'create' || $action === 'edit') && $action === 'edit') {
    if (!$recordId) {
        redirect(baseUrl('modules/master/index.php?entity=' . urlencode($entitySlug)));
    }
    $stmt = $pdo->prepare('SELECT * FROM ' . $entity['table'] . ' WHERE id = ?');
    $stmt->execute([$recordId]);
    $row = $stmt->fetch();
    if (!$row) {
        http_response_code(404);
        exit;
    }
} else {
    $row = null;
}

$query = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? 'all');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;

if ($action === 'list') {
    $where = [];
    $params = [];
    if ($query !== '') {
        $conditions = [];
        foreach ($entity['search_columns'] as $column) {
            $conditions[] = $column . ' LIKE ?';
            $params[] = '%' . $query . '%';
        }
        $where[] = '(' . implode(' OR ', $conditions) . ')';
    }
    if ($status === 'active') $where[] = 'is_active = 1';
    if ($status === 'inactive') $where[] = 'is_active = 0';
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM ' . $entity['table'] . $whereSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;
    $params[] = $perPage;
    $params[] = $offset;
    $orderColumn = $entitySlug === 'people' ? 'full_name' : ($entitySlug === 'rates' ? 'effective_from DESC' : 'name');
    $rows = $pdo->prepare('SELECT * FROM ' . $entity['table'] . $whereSql . ' ORDER BY ' . $orderColumn . ' LIMIT ? OFFSET ?');
    $rows->execute($params);
    $listRows = $rows->fetchAll();
}

$pageTitle = $entity['title'];
require dirname(dirname(__DIR__)) . '/includes/header.php';
?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<?php if ($action === 'list'): ?>
  <div class="card">
    <div style="display:flex;justify-content:space-between;gap:12px;align-items:center;">
      <h2><?= e($entity['title']) ?></h2>
      <a class="button" href="?entity=<?= e($entitySlug) ?>&action=create">Tambah</a>
    </div>
    <form method="get">
      <input type="hidden" name="entity" value="<?= e($entitySlug) ?>">
      <div style="display:grid;grid-template-columns:1fr 180px auto;gap:10px;">
        <input name="q" value="<?= e($query) ?>" placeholder="Cari...">
        <select name="status">
          <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua Status</option>
          <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
          <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
        </select>
        <button type="submit">Cari</button>
      </div>
    </form>
  </div>
  <div class="card">
    <table>
      <thead><tr><th>Nama / Identitas</th><th>Status</th><th>Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($listRows as $item): ?>
        <tr>
          <td><?= e(masterDisplayName($entitySlug, $item)) ?></td>
          <td><?= $item['is_active'] ? 'Aktif' : 'Nonaktif' ?></td>
          <td>
            <a class="button" href="?entity=<?= e($entitySlug) ?>&action=view&id=<?= (int) $item['id'] ?>">Detail</a>
            <a class="button" href="?entity=<?= e($entitySlug) ?>&action=edit&id=<?= (int) $item['id'] ?>">Edit</a>
            <?php if ($item['is_active']): ?>
              <form method="post" style="display:inline;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="deactivate">
                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                <button type="submit" onclick="return confirm('Nonaktifkan data ini?')">Nonaktifkan</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$listRows): ?><tr><td colspan="3">Tidak ada data.</td></tr><?php endif; ?>
      </tbody>
    </table>
    <p>Halaman <?= $page ?> dari <?= $pages ?> (<?= $total ?> record)</p>
  </div>

<?php elseif ($action === 'create' || $action === 'edit'): ?>
  <div class="card">
    <h2><?= $action === 'edit' ? 'Edit' : 'Tambah' ?> <?= e($entity['label']) ?></h2>
    <form method="post">
      <?= csrfField() ?>
      <?php if ($action === 'edit'): ?><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><?php endif; ?>
      <?php foreach ($entity['fields'] as $fieldName => $field):
        $value = $row[$fieldName] ?? '';
        $required = !empty($field['required']) ? 'required' : '';
      ?>
        <label><?= e($field['label']) ?></label>
        <?php if (($field['type'] ?? '') === 'textarea'): ?>
          <textarea name="<?= e($fieldName) ?>" maxlength="5000"><?= e($value) ?></textarea>
        <?php elseif (($field['type'] ?? '') === 'select'): ?>
          <select name="<?= e($fieldName) ?>" <?= $required ?>>
            <?php foreach ($field['options'] as $optionValue => $optionLabel): ?>
              <option value="<?= e($optionValue) ?>" <?= (string) $value === (string) $optionValue ? 'selected' : '' ?>><?= e($optionLabel) ?></option>
            <?php endforeach; ?>
          </select>
        <?php elseif (($field['type'] ?? '') === 'program_select'): ?>
          <select name="<?= e($fieldName) ?>">
            <option value="">Semua Program</option>
            <?php foreach ($pdo->query('SELECT id, name FROM programs WHERE is_active = 1 ORDER BY name') as $program): ?>
              <option value="<?= (int) $program['id'] ?>" <?= (int) $value === (int) $program['id'] ? 'selected' : '' ?>><?= e($program['name']) ?></option>
            <?php endforeach; ?>
          </select>
        <?php else:
          $inputType = $field['type'] === 'number' ? 'number' : ($field['type'] === 'date' ? 'date' : ($field['type'] === 'email' ? 'email' : 'text'));
          $step = $field['type'] === 'number' ? 'step="0.01"' : '';
        ?>
          <input type="<?= $inputType ?>" name="<?= e($fieldName) ?>" value="<?= e($value) ?>" <?= $required ?> <?= $step ?> <?= isset($field['max']) ? 'maxlength="' . (int) $field['max'] . '"' : '' ?>>
        <?php endif; ?>
      <?php endforeach; ?>
      <button type="submit"><?= $action === 'edit' ? 'Simpan Perubahan' : 'Simpan' ?></button>
      <a class="button" href="?entity=<?= e($entitySlug) ?>">Batal</a>
    </form>
  </div>

<?php elseif ($action === 'view'): ?>
  <div class="card">
    <h2><?= e(masterDisplayName($entitySlug, $row)) ?></h2>
    <?php foreach ($entity['fields'] as $fieldName => $field):
      $value = $row[$fieldName] ?? null;
      if (($entitySlug === 'people') && in_array($fieldName, ['nik', 'npwp'], true) && !hasPermission('people.sensitive.view')) {
        $value = '***';
      }
    ?>
      <p><strong><?= e($field['label']) ?>:</strong> <?= e($value !== null && $value !== '' ? $value : '-') ?></p>
    <?php endforeach; ?>
    <p><strong>Status:</strong> <?= $row['is_active'] ? 'Aktif' : 'Nonaktif' ?></p>
    <a class="button" href="?entity=<?= e($entitySlug) ?>&action=edit&id=<?= (int) $row['id'] ?>">Edit</a>
  </div>
  <?php if ($entitySlug === 'people' && hasPermission('person_accounts.manage')):
    $accountsStmt = $pdo->prepare(
      'SELECT a.*, b.name AS bank_name
       FROM person_bank_accounts a JOIN banks b ON b.id = a.bank_id
       WHERE a.person_id = ? ORDER BY a.is_primary DESC, a.id'
    );
    $accountsStmt->execute([$row['id']]);
    $accounts = $accountsStmt->fetchAll();
  ?>
    <div class="card">
      <h3>Rekening Bank</h3>
      <table>
        <thead><tr><th>Bank</th><th>Nomor Rekening</th><th>Nama Rekening</th><th>Utama</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($accounts as $account): ?>
          <tr>
            <td><?= e($account['bank_name']) ?></td>
            <td><?= e($account['account_number']) ?></td>
            <td><?= e($account['account_name']) ?></td>
            <td><?= $account['is_primary'] ? 'Ya' : '-' ?></td>
            <td><?= $account['is_active'] ? 'Aktif' : 'Nonaktif' ?></td>
            <td>
              <?php if ($account['is_active']): ?>
                <form method="post" style="display:inline;">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="account_primary">
                  <input type="hidden" name="person_id" value="<?= (int) $row['id'] ?>">
                  <input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
                  <button type="submit">Utama</button>
                </form>
                <form method="post" style="display:inline;">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="account_deactivate">
                  <input type="hidden" name="person_id" value="<?= (int) $row['id'] ?>">
                  <input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
                  <button type="submit" onclick="return confirm('Nonaktifkan rekening ini?')">Nonaktifkan</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$accounts): ?><tr><td colspan="6">Belum ada rekening.</td></tr><?php endif; ?>
        </tbody>
      </table>
      <h3>Tambah Rekening</h3>
      <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="account_create">
        <input type="hidden" name="person_id" value="<?= (int) $row['id'] ?>">
        <label>Bank</label>
        <select name="bank_id" required>
          <?php foreach ($pdo->query('SELECT id, name FROM banks WHERE is_active = 1 ORDER BY name') as $bank): ?>
            <option value="<?= (int) $bank['id'] ?>"><?= e($bank['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <label>Nomor Rekening</label>
        <input name="account_number" required maxlength="100">
        <label>Nama Rekening</label>
        <input name="account_name" required maxlength="150">
        <label><input type="checkbox" name="is_primary" value="1" style="width:auto;margin:0 6px 0 0;"> Jadikan rekening utama</label>
        <button type="submit">Tambah Rekening</button>
      </form>
    </div>
  <?php endif; ?>
<?php endif; ?>
<?php require dirname(dirname(__DIR__)) . '/includes/footer.php'; ?>
