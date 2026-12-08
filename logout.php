<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
requireValidCsrf();

$pdo = databaseConnection();
$user = currentUser();
if ($user) {
    auditLog($pdo, (int) $user['id'], 'logout', 'user', (string) $user['id']);
}
logoutSession();
redirect(baseUrl('login.php'));
