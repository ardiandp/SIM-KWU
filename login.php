<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (!empty($_SESSION['user'])) {
    redirect(baseUrl('index.php'));
}

$error = flash('error');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $identifier = trim($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';

    $now = time();
    $_SESSION['login_attempts'] ??= ['count' => 0, 'until' => 0];
    if ($_SESSION['login_attempts']['until'] > $now) {
        $error = 'Login dibatasi sementara. Coba lagi beberapa menit.';
    } else {
        if ($_SESSION['login_attempts']['until'] <= $now) {
            $_SESSION['login_attempts']['count'] = 0;
        }

        try {
            $pdo = databaseConnection();
            $stmt = $pdo->prepare(
                'SELECT u.*, r.slug AS role_slug
                 FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE (u.username = ? OR u.email = ?) AND u.is_active = 1'
            );
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch();

            if ($user && password_verify((string) $password, $user['password_hash'])) {
                session_regenerate_id(true);
                unset($_SESSION['login_attempts']);
                $_SESSION['user'] = [
                    'id' => (int) $user['id'],
                    'name' => $user['name'],
                    'username' => $user['username'],
                    'email' => $user['email'],
                    'role_id' => (int) $user['role_id'],
                    'role_slug' => $user['role_slug'],
                ];
                $_SESSION['permissions'] = userPermissions($pdo, (int) $user['role_id']);
                $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
                auditLog($pdo, (int) $user['id'], 'login', 'user', (string) $user['id']);

                $returnTo = $_SESSION['return_to'] ?? baseUrl('index.php');
                unset($_SESSION['return_to']);
                header('Location: ' . $returnTo);
                exit;
            }

            $_SESSION['login_attempts']['count']++;
            if ($_SESSION['login_attempts']['count'] >= 5) {
                $_SESSION['login_attempts']['until'] = $now + 900;
            }
            $error = 'Username/email atau password salah.';
        } catch (Throwable $exception) {
            logServerError($exception);
            $error = 'Sistem tidak dapat terhubung ke database. Silakan coba lagi.';
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login - <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(baseUrl('assets/adminlte4/dist/css/adminlte.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(baseUrl('assets/css/app.css')) ?>">
</head>
<body class="login-page">
  <form class="login-card" method="post">
    <h1>SIM-KWU</h1>
    <p>Masuk ke sistem</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?= csrfField() ?>
    <label for="identifier">Username atau email</label>
    <input id="identifier" name="identifier" autocomplete="username" required maxlength="150" value="<?= e($_POST['identifier'] ?? '') ?>">
    <label for="password">Password</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    <button type="submit">Masuk</button>
  </form>
</body>
</html>
