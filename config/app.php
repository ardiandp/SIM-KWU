<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'SIM-KWU');
define('APP_ENV', getenv('SIMKWU_APP_ENV') ?: 'local');
define('ROOT_PATH', dirname(__DIR__));
$_appUrl = getenv('SIMKWU_APP_URL');
if ($_appUrl === false || $_appUrl === '') {
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
    $rootPath = realpath(ROOT_PATH);
    if ($documentRoot && $rootPath) {
        $documentRoot = str_replace('\\', '/', rtrim($documentRoot, '/\\'));
        $rootPath = str_replace('\\', '/', rtrim($rootPath, '/\\'));
        if (stripos($rootPath, $documentRoot . '/') === 0) {
            $_appUrl = substr($rootPath, strlen($documentRoot));
        } else {
            $_appUrl = '';
        }
    } else {
        $_appUrl = '';
    }
}
define('APP_URL', rtrim($_appUrl, '/'));
define('LOG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'logs');

