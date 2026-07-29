<?php
declare(strict_types=1);

/** Connessione PDO condivisa. Prepared statements ovunque (regola 20). */
function db_connect(array $c): PDO
{
    $driver = strtolower((string)($c['driver'] ?? 'mysql'));
    if ($driver === 'sqlite') {
        $path = (string)($c['sqlitePathResolved'] ?? $c['sqlitePath'] ?? '');
        if ($path === '') throw new RuntimeException('Percorso SQLite non configurato.');
        // Da PHP 8.1 pdo_sqlite rende i numerici come int/float nativi, mentre il codice
        // (scritto per MySQL con emulate=false) si aspetta stringhe sui DECIMAL (es. rtrim sui
        // moltiplicatori/coefficienti). STRINGIFY_FETCHES ripristina il comportamento "tutto stringa".
        $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_STRINGIFY_FETCHES => true]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    } elseif ($driver === 'mysql') {
        $port = max(1, (int)($c['port'] ?? 3306));
        $dsn = "mysql:host={$c['host']};port={$port};dbname={$c['database']};charset=utf8mb4";
        $pdo = new PDO($dsn, (string)$c['username'], (string)$c['password']);
    } else {
        throw new RuntimeException("Driver database non supportato: $driver");
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = db_connect($GLOBALS['sid_cfg']);
    }
    return $pdo;
}

function db_driver(): string
{
    return strtolower((string)($GLOBALS['sid_cfg']['driver'] ?? 'mysql'));
}

function db_json_array_length(string $column): string
{
    return db_driver() === 'sqlite' ? "json_array_length($column)" : "JSON_LENGTH($column)";
}

/** SELECT che ritorna tutte le righe. */
function q(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** SELECT che ritorna una riga (o null). */
function q1(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

/** INSERT/UPDATE/DELETE; ritorna lastInsertId. */
function x(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return (int)db()->lastInsertId();
}
