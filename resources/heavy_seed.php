<?php
declare(strict_types=1);
// Caricamento dati "pesante" per test di scala, COERENTE con la regola ISEE.
// Da eseguire DOPO seed.php. Eseguire: php resources/heavy_seed.php
require __DIR__ . '/config.php';
define('STORAGE_DIR', __DIR__ . '/../storage');
$GLOBALS['sid_cfg'] = [
    'driver' => $driver, 'host' => $host, 'port' => $port,
    'database' => $database, 'username' => $username, 'password' => $password,
    'sqlitePath' => $sqlitePath, 'sqlitePathResolved' => $sqlitePathResolved,
];
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/builder.php';
require __DIR__ . '/../src/isee.php';
require __DIR__ . '/seed_lib.php';

seed_heavy(db());
