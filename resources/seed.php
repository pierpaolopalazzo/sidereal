<?php
declare(strict_types=1);
// Setup DB demo: schema + dati fittizi minimi (regola 24: mai dati reali). Eseguire: php resources/seed.php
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

seed_light(db());
echo "DONE\n";
