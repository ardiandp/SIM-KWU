<?php

declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function baseUrl(string $path = ''): string
{
    return APP_URL . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return is_string($value) ? $value : null;
}

function logServerError(Throwable $exception): void
{
    if (!is_dir(LOG_PATH)) {
        mkdir(LOG_PATH, 0700, true);
    }
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $exception . PHP_EOL;
    file_put_contents(LOG_PATH . '/app.log', $line, FILE_APPEND);
}

function auditLog(PDO $pdo, ?int $userId, string $action, string $entityType, ?string $entityId, array $oldValues = [], array $newValues = []): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs
         (user_id, action, entity_type, entity_id, old_values_json, new_values_json, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $userId,
        $action,
        $entityType,
        $entityId,
        $oldValues ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
        $newValues ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

