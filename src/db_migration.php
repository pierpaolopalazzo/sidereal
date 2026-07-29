<?php
declare(strict_types=1);

/**
 * Tabelle che compongono un'immagine completa SIDEREAL.
 * L'ordine mantiene prima le entità principali e poi lo storico.
 */
function sid_db_image_tables(): array
{
    return [
        'utenti',
        'nuclei',
        'coefficienti',
        'carichi',
        'liste',
        'assegnazioni',
        'consegne',
        'log_ripartizioni',
        'config',
        'broadcast',
    ];
}

function sid_db_identifier(string $name, string $driver): string
{
    if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $name)) {
        throw new InvalidArgumentException("Identificatore SQL non valido: $name");
    }
    return $driver === 'mysql' ? "`$name`" : "\"$name\"";
}

/**
 * Valida il percorso di una nuova immagine. Non sovrascrive mai file esistenti.
 */
function sid_sqlite_image_target(string $path, ?string $forbiddenRoot = null): string
{
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!in_array($extension, ['sqlite', 'sqlite3', 'db'], true)) {
        throw new RuntimeException('Il file immagine deve avere estensione .sqlite, .sqlite3 oppure .db.');
    }
    if (file_exists($path)) {
        throw new RuntimeException('Il file SQLite indicato esiste già e non verrà sovrascritto.');
    }

    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException("Impossibile creare la cartella di destinazione: $dir");
    }
    $realDir = realpath($dir);
    if ($realDir === false) {
        throw new RuntimeException('Impossibile risolvere la cartella di destinazione.');
    }
    $target = $realDir . DIRECTORY_SEPARATOR . basename($path);

    if ($forbiddenRoot !== null) {
        $realForbidden = realpath($forbiddenRoot);
        if ($realForbidden !== false) {
            $prefix = rtrim(strtolower($realForbidden), '\\/') . DIRECTORY_SEPARATOR;
            if (str_starts_with(strtolower($target), $prefix)) {
                throw new RuntimeException('L’immagine SQLite non può essere salvata nella webroot pubblica.');
            }
        }
    }
    return $target;
}

/** Copia e verifica tutte le righe tra due schemi SIDEREAL già creati. */
function sid_db_copy_image_rows(PDO $source, PDO $destination): array
{
    $sourceDriver = (string)$source->getAttribute(PDO::ATTR_DRIVER_NAME);
    $destinationDriver = (string)$destination->getAttribute(PDO::ATTR_DRIVER_NAME);
    $counts = [];
    $total = 0;

    foreach (sid_db_image_tables() as $table) {
        $sourceTable = sid_db_identifier($table, $sourceDriver);
        $targetTable = sid_db_identifier($table, $destinationDriver);
        $read = $source->query("SELECT * FROM $sourceTable");
        $insert = null;
        $copied = 0;

        while ($row = $read->fetch(PDO::FETCH_ASSOC)) {
            if ($insert === null) {
                $columns = array_keys($row);
                $quoted = array_map(
                    fn(string $c): string => sid_db_identifier($c, $destinationDriver),
                    $columns
                );
                $placeholders = implode(',', array_fill(0, count($columns), '?'));
                $insert = $destination->prepare(
                    "INSERT INTO $targetTable (" . implode(',', $quoted) . ") VALUES ($placeholders)"
                );
            }
            $insert->execute(array_values($row));
            $copied++;
        }
        $read->closeCursor();
        $read = null;
        $insert = null; // rilascia anche il file SQLite su Windows

        $countStatement = $destination->query("SELECT COUNT(*) FROM $targetTable");
        $destinationCount = (int)$countStatement->fetchColumn();
        $countStatement->closeCursor();
        $countStatement = null;
        if ($destinationCount !== $copied) {
            throw new RuntimeException("Verifica conteggio fallita per la tabella $table.");
        }
        $counts[$table] = $copied;
        $total += $copied;
    }
    return ['tables' => $counts, 'rows' => $total];
}

function sid_db_start_consistent_read(PDO $source): void
{
    $driver = (string)$source->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') {
        $source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $source->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    } elseif ($driver === 'sqlite') {
        $source->beginTransaction();
    } else {
        throw new RuntimeException("Sorgente non supportata per lo snapshot: $driver");
    }
}

/**
 * Prova realmente driver, scrittura, JSON, window function, schema e integrità
 * in un file temporaneo nella stessa cartella dell'immagine finale.
 */
function sid_sqlite_preflight(string $targetPath, string $schema): array
{
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('Driver PDO SQLite non disponibile: passaggio annullato.');
    }

    $testPath = $targetPath . '.preflight-' . bin2hex(random_bytes(5));
    $pdo = null;
    try {
        $pdo = new PDO('sqlite:' . $testPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec($schema);
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO config (chiave, valore) VALUES (?, ?)')->execute(['__preflight__', 'ok']);
        $jsonOk = (int)$pdo->query("SELECT json_valid('[1,2]')")->fetchColumn() === 1;
        $windowOk = (int)$pdo->query(
            'SELECT rn FROM (SELECT ROW_NUMBER() OVER (ORDER BY x) rn FROM (SELECT 1 x))'
        )->fetchColumn() === 1;
        $pdo->rollBack();
        $integrityStatement = $pdo->query('PRAGMA integrity_check');
        $integrity = (string)$integrityStatement->fetchColumn();
        $integrityStatement->closeCursor();
        $integrityStatement = null;
        $version = (string)$pdo->query('SELECT sqlite_version()')->fetchColumn();
        if (!$jsonOk || !$windowOk || strtolower($integrity) !== 'ok') {
            throw new RuntimeException('Preflight SQLite incompleto: passaggio annullato.');
        }
        $pdo = null;
        if (!unlink($testPath)) {
            throw new RuntimeException('Il file di preflight SQLite è bloccato: passaggio annullato.');
        }
        return ['driver' => 'sqlite', 'version' => $version];
    } catch (Throwable $ex) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        $pdo = null;
        if (is_file($testPath)) @unlink($testPath);
        throw $ex;
    }
}

/**
 * Crea un'immagine SQLite consistente del DB sorgente.
 *
 * Il file finale appare soltanto dopo preflight, copia, conteggi e integrity_check.
 *
 * @return array{path:string,tables:array<string,int>,rows:int,bytes:int,sha256:string,preflight:array}
 */
function sid_db_create_sqlite_image(
    PDO $source,
    string $targetPath,
    string $sqliteSchemaPath,
    ?string $forbiddenRoot = null
): array {
    if ($source->inTransaction()) {
        throw new RuntimeException('Non è possibile creare lo snapshot durante un’altra transazione.');
    }

    $targetPath = sid_sqlite_image_target($targetPath, $forbiddenRoot);
    $schema = file_get_contents($sqliteSchemaPath);
    if ($schema === false || trim($schema) === '') {
        throw new RuntimeException('Schema SQLite non leggibile.');
    }
    $preflight = sid_sqlite_preflight($targetPath, $schema);

    $temporaryPath = $targetPath . '.tmp-' . bin2hex(random_bytes(6));
    $destination = null;
    $sourceTransaction = false;
    $destinationTransaction = false;

    try {
        sid_db_start_consistent_read($source);
        $sourceTransaction = true;

        $destination = new PDO('sqlite:' . $temporaryPath);
        $destination->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $destination->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $destination->exec('PRAGMA journal_mode = DELETE');
        $destination->exec('PRAGMA synchronous = OFF');
        $destination->exec($schema);
        $destination->exec('PRAGMA foreign_keys = OFF');
        $destination->beginTransaction();
        $destinationTransaction = true;

        $copy = sid_db_copy_image_rows($source, $destination);

        $destination->commit();
        $destinationTransaction = false;
        $integrityStatement = $destination->query('PRAGMA integrity_check');
        $integrity = (string)$integrityStatement->fetchColumn();
        $integrityStatement->closeCursor();
        $integrityStatement = null;
        if (strtolower($integrity) !== 'ok') {
            throw new RuntimeException("Integrity check SQLite fallito: $integrity");
        }
        $destination->exec('PRAGMA optimize');

        $source->commit();
        $sourceTransaction = false;

        $destination = null;
        clearstatcache(true, $temporaryPath);
        $bytes = filesize($temporaryPath);
        $sha256 = hash_file('sha256', $temporaryPath);
        if ($bytes === false || $sha256 === false) {
            throw new RuntimeException('Impossibile verificare il file SQLite generato.');
        }
        if (!rename($temporaryPath, $targetPath)) {
            throw new RuntimeException('Impossibile pubblicare il file SQLite generato.');
        }

        return [
            'path' => $targetPath,
            'tables' => $copy['tables'],
            'rows' => $copy['rows'],
            'bytes' => $bytes,
            'sha256' => $sha256,
            'preflight' => $preflight,
        ];
    } catch (Throwable $ex) {
        if ($destinationTransaction && $destination instanceof PDO && $destination->inTransaction()) {
            $destination->rollBack();
        }
        if ($sourceTransaction && $source->inTransaction()) {
            $source->rollBack();
        }
        $destination = null;
        if (is_file($temporaryPath)) @unlink($temporaryPath);
        throw $ex;
    }
}

function sid_mysql_database_name(string $name): string
{
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $name)) {
        throw new RuntimeException('Nome database MySQL non valido: usa lettere, numeri e underscore.');
    }
    return $name;
}

function sid_mysql_server_connect(array $config): PDO
{
    $port = max(1, (int)($config['port'] ?? 3306));
    $dsn = "mysql:host={$config['host']};port=$port;charset=utf8mb4";
    $pdo = new PDO($dsn, (string)$config['username'], (string)$config['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    return $pdo;
}

/**
 * Testa il target MySQL. Se il DB non esiste prova a crearlo; se esiste deve
 * essere vuoto. Il test crea e rimuove una sola tabella temporanea.
 */
function sid_mysql_preflight(array $config): array
{
    if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('Driver PDO MySQL non disponibile: passaggio annullato.');
    }
    $database = sid_mysql_database_name((string)$config['database']);
    $server = null;
    $pdo = null;
    $created = false;
    $testTable = '__sidereal_preflight_' . bin2hex(random_bytes(4));
    $testTableCreated = false;

    try {
        try {
            $pdo = db_connect($config);
        } catch (PDOException $ex) {
            $mysqlCode = (int)($ex->errorInfo[1] ?? 0);
            if ($mysqlCode !== 1049) throw $ex; // non è "Unknown database"
            $server = sid_mysql_server_connect($config);
            $quotedDb = sid_db_identifier($database, 'mysql');
            $server->exec("CREATE DATABASE $quotedDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $created = true;
            $pdo = db_connect($config);
        }
        $server ??= sid_mysql_server_connect($config);

        $st = $server->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?'
        );
        $st->execute([$database]);
        $tableCount = (int)$st->fetchColumn();
        $st->closeCursor();
        $st = null;
        if ($tableCount !== 0) {
            throw new RuntimeException(
                'Il database MySQL di destinazione contiene già tabelle. '
                . 'La migrazione non sovrascrive database esistenti.'
            );
        }

        $quotedTest = sid_db_identifier($testTable, 'mysql');
        $pdo->exec("CREATE TABLE $quotedTest (id INT PRIMARY KEY, payload JSON NOT NULL) ENGINE=InnoDB");
        $testTableCreated = true;
        $pdo->exec("INSERT INTO $quotedTest (id, payload) VALUES (1, JSON_OBJECT('ok', TRUE))");
        $jsonResult = strtolower((string)$pdo->query(
            "SELECT JSON_EXTRACT(payload, '$.ok') FROM $quotedTest WHERE id = 1"
        )->fetchColumn());
        $ok = in_array($jsonResult, ['1', 'true'], true);
        $pdo->exec("DROP TABLE $quotedTest");
        $testTableCreated = false;
        if (!$ok) throw new RuntimeException('Test JSON MySQL non superato: passaggio annullato.');

        $version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        return [
            'pdo' => $pdo,
            'server' => $server,
            'database' => $database,
            'created' => $created,
            'version' => $version,
        ];
    } catch (Throwable $ex) {
        if ($testTableCreated && $pdo instanceof PDO) {
            try { $pdo->exec('DROP TABLE IF EXISTS ' . sid_db_identifier($testTable, 'mysql')); } catch (Throwable) {}
        }
        if ($created && $server instanceof PDO) {
            try { $server->exec('DROP DATABASE ' . sid_db_identifier($database, 'mysql')); } catch (Throwable) {}
        }
        throw $ex;
    }
}

function sid_mysql_cleanup_image(array $preflight): void
{
    $database = (string)$preflight['database'];
    if (!empty($preflight['created'])) {
        $preflight['pdo'] = null;
        $preflight['server']->exec('DROP DATABASE ' . sid_db_identifier($database, 'mysql'));
        return;
    }

    /** @var PDO $pdo */
    $pdo = $preflight['pdo'];
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (array_reverse(sid_db_image_tables()) as $table) {
        $pdo->exec('DROP TABLE IF EXISTS ' . sid_db_identifier($table, 'mysql'));
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/**
 * Crea un'immagine MySQL da una sorgente SQLite. Il target deve essere vuoto
 * oppure non esistere; in quest'ultimo caso viene creato se l'utente ha i permessi.
 */
function sid_db_create_mysql_image(PDO $source, array $targetConfig, string $mysqlSchemaPath): array
{
    if ((string)$source->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
        throw new RuntimeException('La creazione dell’immagine MySQL richiede una sorgente SQLite.');
    }
    if ($source->inTransaction()) {
        throw new RuntimeException('Non è possibile creare lo snapshot durante un’altra transazione.');
    }
    $schema = file_get_contents($mysqlSchemaPath);
    if ($schema === false || trim($schema) === '') {
        throw new RuntimeException('Schema MySQL non leggibile.');
    }

    $preflight = sid_mysql_preflight($targetConfig);
    /** @var PDO $destination */
    $destination = $preflight['pdo'];
    $sourceTransaction = false;
    $destinationTransaction = false;

    try {
        $destination->exec($schema);
        sid_db_start_consistent_read($source);
        $sourceTransaction = true;
        $destination->beginTransaction();
        $destinationTransaction = true;

        $copy = sid_db_copy_image_rows($source, $destination);

        $destination->commit();
        $destinationTransaction = false;
        $source->commit();
        $sourceTransaction = false;

        $check = $destination->prepare(
            "SELECT COUNT(*) FROM utenti WHERE ruolo = 'sistemista' AND attivo = 1"
        );
        $check->execute();
        $systemUsers = (int)$check->fetchColumn();
        $check->closeCursor();
        if ($systemUsers < 1) {
            throw new RuntimeException('Verifica finale MySQL fallita: nessun sistemista attivo.');
        }

        return [
            'database' => $preflight['database'],
            'databaseCreated' => (bool)$preflight['created'],
            'version' => $preflight['version'],
            'tables' => $copy['tables'],
            'rows' => $copy['rows'],
        ];
    } catch (Throwable $ex) {
        if ($destinationTransaction && $destination->inTransaction()) $destination->rollBack();
        if ($sourceTransaction && $source->inTransaction()) $source->rollBack();
        try {
            sid_mysql_cleanup_image($preflight);
        } catch (Throwable $cleanupError) {
            error_log('Cleanup MySQL migration failed: ' . $cleanupError->getMessage());
        }
        throw $ex;
    }
}
