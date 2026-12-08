<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$failures = [];

$requiredFiles = [
    'config/database.php',
    'includes/auth.php',
    'includes/permissions.php',
    'includes/csrf.php',
    'modules/users/index.php',
];

foreach ($requiredFiles as $file) {
    if (!is_file(ROOT_PATH . '/' . $file)) {
        $failures[] = "File wajib tidak ditemukan: {$file}";
    }
}

try {
    $pdo = databaseConnection();
    $pdo->query('SELECT 1');
    $roleCount = (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn();
    if ($roleCount < 4) {
        $failures[] = 'Seed role belum lengkap.';
    }

    $permissionCount = (int) $pdo->query('SELECT COUNT(*) FROM permissions')->fetchColumn();
    if ($permissionCount < 1) {
        $failures[] = 'Seed permission belum lengkap.';
    }

    foreach ([
        'programs', 'organizations', 'locations', 'people',
        'banks', 'person_bank_accounts', 'honorarium_rates',
        'activities', 'activity_pics', 'activity_committees', 'activity_instructors',
        'participants', 'vouchers', 'import_batches', 'import_row_errors',
        'import_mapping_templates', 'import_staging_rows',
        'honorarium_transactions', 'honorarium_adjustments', 'honorarium_status_histories',
        'activity_documents', 'activity_certificates', 'historical_import_batches', 'historical_import_rows',
    ] as $table) {
        $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 1');
    }

    $requiredPermissions = [
        'master.manage', 'person_accounts.manage', 'banks.manage',
        'rates.manage', 'people.sensitive.view', 'activities.manage', 'participants.manage',
        'honorarium.view', 'honorarium.manage', 'documents.view', 'documents.manage', 'reports.view',
    ];
    foreach ($requiredPermissions as $slug) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM permissions WHERE slug = ?');
        $stmt->execute([$slug]);
        if ((int) $stmt->fetchColumn() !== 1) {
            $failures[] = 'Permission master tidak ditemukan: ' . $slug;
        }
    }

    $hash = password_hash('smoke-test-password', PASSWORD_DEFAULT);
    if (!password_verify('smoke-test-password', $hash)) {
        $failures[] = 'password_hash/password_verify tidak berfungsi.';
    }
} catch (Throwable $exception) {
    $failures[] = 'Koneksi atau validasi database gagal: ' . $exception->getMessage();
}

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "Smoke test lulus: struktur file, database, role, permission, dan password hashing tersedia.\n";
