<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'SIM-KWU');
define('APP_ENV', getenv('SIMKWU_APP_ENV') ?: 'local');
$_appUrl = getenv('SIMKWU_APP_URL');
if ($_appUrl === false || $_appUrl === '') {
    $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $_appUrl = str_replace('\\', '/', dirname($scriptName));
    if ($_appUrl === '.' || $_appUrl === '/' || $_appUrl === '\\') {
        $_appUrl = '';
    }
}
define('APP_URL', rtrim($_appUrl, '/'));
define('ROOT_PATH', dirname(__DIR__));
define('LOG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'logs');

