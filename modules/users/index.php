<?php

declare(strict_types=1);

require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
requirePermission('users.manage');

$pdo = databaseConnection();
$error = flash('error');
$success = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create') {
            $name = trim($_POST['name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $roleId = filter_input(INPUT_POST, 'role_id', FILTER_VALIDATE_INT);

            if ($name === '' || $username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || strlen($password) < 12 || !$roleId) {
                throw new InvalidArgumentException('Nama, username, email, role, dan password valid wajib diisi.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO users (name, username, email, password_hash, role_id, is_active)
                 VALUES (?, ?, ?, ?, ?, 1)'
            );
            $stmt->execute([$name, $username, $email, password_hash($password, PASSWORD_DEFAULT), $roleId]);
            auditLog($pdo, currentUser()['id'] ?? null, 'create', 'user', (string) $pdo->lastInsertId());
            $success = 'Pengguna berhasil dibuat.';
        } elseif ($action === 'toggle') {
            $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
            if (!$userId) {
                throw new InvalidArgumentException('Pengguna tidak valid.');
            }
            if ($userId === (currentUser()['id'] ?? null)) {
                throw new InvalidArgumentException('Akun yang sedang login tidak dapat dinonaktifkan.');
            }
            $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ?')->execute([$userId]);
            auditLog($pdo, currentUser()['id'] ?? null, 'toggle_status', 'user', (string) $userId);
            $success = 'Status pengguna diperbarui.';
        }
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        $error = 'Username atau email sudah digunakan.';
        logServerError($exception);
    } catch (Throwable $exception) {
        $error = 'Terjadi kesalahan. Silakan coba lagi.';
        logServerError($exception);
    }
}

$users = $pdo->query(
    'SELECT u.id, u.name, u.username, u.email, u.is_active, r.name AS role_name
     FROM users u JOIN roles r ON r.id = u.role_id
     ORDER BY u.name'
)->fetchAll();
$roles = $pdo->query('SELECT id, name FROM roles ORDER BY name')->fetchAll();

$pageTitle = 'Pengguna';
require dirname(dirname(__DIR__)) . '/includes/header.php';
?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="card">
  <h2>Tambah Pengguna</h2>
  <form method="post">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="create">
    <label>Nama</label><input name="name" required maxlength="150">
    <label>Username</label><input name="username" required maxlength="100">
    <label>Email</label><input name="email" type="email" required maxlength="150">
    <label>Role</label>
    <select name="role_id" required>
      <?php foreach ($roles as $role): ?>
        <option value="<?= (int) $role['id'] ?>"><?= e($role['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <label>Password awal (minimal 12 karakter)</label><input name="password" type="password" required minlength="12">
    <button type="submit">Buat Pengguna</button>
  </form>
</div>

<div class="card">
  <h2>Daftar Pengguna</h2>
  <table>
    <thead><tr><th>Nama</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php foreach ($users as $user): ?>
      <tr>
        <td><?= e($user['name']) ?></td><td><?= e($user['username']) ?></td><td><?= e($user['email']) ?></td>
        <td><?= e($user['role_name']) ?></td><td><?= $user['is_active'] ? 'Aktif' : 'Nonaktif' ?></td>
        <td>
          <?php if ((int) $user['id'] !== (int) currentUser()['id']): ?>
            <form method="post">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
              <button type="submit"><?= $user['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
            </form>
          <?php else: ?>
            Akun aktif
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require dirname(dirname(__DIR__)) . '/includes/footer.php'; ?>
