<?php

declare(strict_types=1);

function userPermissions(PDO $pdo, int $roleId): array
{
    $stmt = $pdo->prepare(
        'SELECT p.slug
         FROM role_permissions rp
         JOIN permissions p ON p.id = rp.permission_id
         WHERE rp.role_id = ?'
    );
    $stmt->execute([$roleId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function hasPermission(string $permission): bool
{
    $permissions = $_SESSION['permissions'] ?? [];
    return in_array($permission, $permissions, true);
}

function requirePermission(string $permission): void
{
    requireLogin();
    if (!hasPermission($permission)) {
        http_response_code(403);
        require dirname(__DIR__) . '/modules/errors/403.php';
        exit;
    }
}
