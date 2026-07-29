<?php
declare(strict_types=1);
// Ricalcola le scelte UB dei carichi confermati sul nuovo target "UB aventi diritto"
// e assegna un pezzi/cassetta plausibile a chi non ce l'ha (coerenza di presentazione).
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

$avd = ub_aventi_diritto_calcola();
echo "UB aventi diritto = $avd\n";

$pezziPool = [null, 12, 20, 24, 30, 36, 40, 48];
$carichi = q("SELECT * FROM carichi WHERE stato='confermato'");
$upd = 0;
foreach ($carichi as $c) {
    if (!$c['pezzi_per_cassetta']) {
        $p = $pezziPool[array_rand($pezziPool)];
        x('UPDATE carichi SET pezzi_per_cassetta = ? WHERE id = ?', [$p, (int)$c['id']]);
        $c['pezzi_per_cassetta'] = $p;
    }
    $opts = ub_opzioni($c);
    $rec  = ub_raccomandata($opts, $avd);
    $scelta = null;
    foreach ($opts as $o) if ($o['tipo'] === $rec) { $scelta = $o; break; }
    if (!$scelta) continue;
    x('UPDATE carichi SET ub_tipo = ?, ub_kg = ?, totale_ub = ? WHERE id = ?',
        [$scelta['tipo'], round($scelta['kg'], 3), $scelta['total'], (int)$c['id']]);
    x("UPDATE liste SET totale_ub = ? WHERE carico_id = ? AND stato='bloccata'", [$scelta['total'], (int)$c['id']]);
    $upd++;
}
echo "carichi ricalcolati: $upd\n";

$dist = q("SELECT ub_tipo, COUNT(*) n FROM carichi WHERE stato='confermato' GROUP BY ub_tipo");
foreach ($dist as $d) echo "  {$d['ub_tipo']}: {$d['n']}\n";
