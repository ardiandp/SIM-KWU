<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$name = 'Super Admin';
$username = 'admin';
$email = 'admin@localhost';

echo "Buah password untuk akun {$username} (minimal 12 karakter): ";
$password = trim((string) fgets(STDIN));
$confirm = '';
echo "Ulangi password: ";
$confirm = trim((string) fgets(STDIN));

if (strlen($password) < 12 || $password !== $confirm) {
    fwrite(STDERR, "Password tidak valid atau tidak sama (minimal 12 karakter).\n");
    exit(1);
}

try {
    $pdo = databaseConnection();
    $pdo->beginTransaction();
    $role = $pdo->prepare('SELECT id FROM roles WHERE slug = ?');
    $role->execute(['super_admin']);
    $roleId = $role->fetchColumn();
    if (!$roleId) {
        throw new RuntimeException('Role super_admin belum tersedia. Jalankan database/seed.sql terlebih dahulu.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (name, username, email, password_hash, role_id, is_active)
         VALUES (?, ?, ?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE
           name = VALUES(name),
           password_hash = VALUES(password_hash),
           role_id = VALUES(role_id),
           is_active = 1'
    );
    $stmt->execute([$name, $username, $email, password_hash($password, PASSWORD_DEFAULT), (int) $roleId]);
    $pdo->commit();
    echo "Akun {$username} berhasil diaktifkan.\n";
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    logServerError($exception);
    fwrite(STDERR, "Gagal mengaktifkan akun. Detail telah dicatat ke log server.\n");
    exit(1);
}
