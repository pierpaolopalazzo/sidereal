<?php
declare(strict_types=1);

$appRoot = dirname(__DIR__);
require_once $appRoot . '/src/env.php';

$envPath = $appRoot . '/.env';
$envValues = sid_env_file_read($envPath);

// Compatibilità temporanea con installazioni precedenti: i valori nel .env
// hanno sempre precedenza sul vecchio config.local.php.
$legacy = [];
$legacyPath = __DIR__ . '/config.local.php';
if (is_file($legacyPath)) {
    $legacy = (static function (string $file): array {
        require $file;
        return get_defined_vars();
    })($legacyPath);
}

$driver = strtolower((string)sid_env_value($envValues, 'SID_DB_DRIVER', $legacy['driver'] ?? 'mysql'));
if (!in_array($driver, ['mysql', 'sqlite'], true)) $driver = 'mysql';

$host       = (string)sid_env_value($envValues, 'SID_DB_HOST', $legacy['host'] ?? 'localhost');
$port       = (int)sid_env_value($envValues, 'SID_DB_PORT', (string)($legacy['port'] ?? 3306));
$database   = (string)sid_env_value($envValues, 'SID_DB_NAME', $legacy['database'] ?? 'sidereal');
$username   = (string)sid_env_value($envValues, 'SID_DB_USER', $legacy['username'] ?? 'root');
$password   = (string)sid_env_value($envValues, 'SID_DB_PASSWORD', $legacy['password'] ?? '');
$sqlitePath = (string)sid_env_value($envValues, 'SID_SQLITE_PATH', 'storage/sidereal.sqlite');
$appTitle   = (string)sid_env_value($envValues, 'SID_APP_TITLE', $legacy['appTitle'] ?? 'SIDEREAL — Prototipo TRL-4');
$timezone   = (string)sid_env_value($envValues, 'SID_TIMEZONE', $legacy['timezone'] ?? 'Europe/Rome');
$ageaToken  = (string)sid_env_value($envValues, 'SID_AGEA_TOKEN', $legacy['ageaToken'] ?? 'demo-agea-token');

function sid_sqlite_resolve_path(string $path, ?string $appRoot = null): string
{
    $path = trim($path);
    if ($path === '') return '';
    $appRoot ??= dirname(__DIR__);
    $absolute = preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
        || str_starts_with($path, '\\\\')
        || str_starts_with($path, '/');
    return $absolute ? $path : $appRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
}

$sqlitePathResolved = sid_sqlite_resolve_path($sqlitePath, $appRoot);
