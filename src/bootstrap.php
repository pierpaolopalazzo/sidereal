<?php
declare(strict_types=1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('APP_ROOT', dirname(__DIR__));
define('STORAGE_DIR', APP_ROOT . '/storage'); // fuori dalla webroot (regola 18)

// Configurazione locale da .env (mai in webroot, mai committata).
require APP_ROOT . '/resources/config.php';
date_default_timezone_set($timezone ?? 'Europe/Rome');

$GLOBALS['sid_cfg'] = [
    'driver' => $driver, 'host' => $host, 'port' => $port,
    'database' => $database, 'username' => $username, 'password' => $password,
    'sqlitePath' => $sqlitePath, 'sqlitePathResolved' => $sqlitePathResolved,
    'appTitle' => $appTitle, 'ageaToken' => $ageaToken ?? '',
    'envPath' => $envPath, 'envValues' => $envValues,
];

require __DIR__ . '/db.php';
require __DIR__ . '/db_migration.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/builder.php';
require __DIR__ . '/agea.php';
require __DIR__ . '/isee.php';
require __DIR__ . '/xlsx.php';
require __DIR__ . '/layout.php';
