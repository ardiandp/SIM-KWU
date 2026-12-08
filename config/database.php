<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';

function databaseConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $localConfig = ROOT_PATH . '/config/local.php';
    $config = [];
    if (is_file($localConfig)) {
        $config = require $localConfig;
    }

    $host = $config['host'] ?? (getenv('SIMKWU_DB_HOST') ?: '127.0.0.1');
    $port = $config['port'] ?? (getenv('SIMKWU_DB_PORT') ?: '3306');
    $name = $config['name'] ?? (getenv('SIMKWU_DB_NAME') ?: 'sim_kwu');
    $user = $config['user'] ?? (getenv('SIMKWU_DB_USER') ?: 'root');
    $pass = $config['pass'] ?? (getenv('SIMKWU_DB_PASS') ?: '');

    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

