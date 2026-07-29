<?php
declare(strict_types=1);
// Installazione SIDEREAL: applica schema + seed. ATTENZIONE: azzera i dati esistenti (DROP TABLE nello schema).
// Uso:  php resources/install.php [light|heavy]
//   light = solo dati demo minimi (seed.php)
//   heavy = demo + dati di scala (seed.php poi heavy_seed.php)
// Senza argomento chiede in modo interattivo.

$mode = $argv[1] ?? null;
if ($mode === null) {
    echo "SIDEREAL — installazione (azzera i dati esistenti)\n";
    echo "  1) light  — dati demo minimi\n";
    echo "  2) heavy  — demo + dati di scala\n";
    echo "Scelta [1]: ";
    $mode = trim((string)fgets(STDIN)) === '2' ? 'heavy' : 'light';
}
if (!in_array($mode, ['light', 'heavy'], true)) {
    fwrite(STDERR, "Modo non valido. Uso: php resources/install.php [light|heavy]\n");
    exit(1);
}

// Ogni seed fa require degli stessi file: vanno eseguiti come processi separati, non inclusi.
$run = function (string $script) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . "/$script");
    passthru($cmd, $rc);
    if ($rc !== 0) { fwrite(STDERR, "\n$script fallito (exit $rc).\n"); exit($rc); }
};

$run('seed.php');
if ($mode === 'heavy') $run('heavy_seed.php');

echo "\nInstallazione '$mode' completata.\n";
