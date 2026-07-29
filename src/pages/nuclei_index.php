<?php
declare(strict_types=1);
// Indice pagine: per ogni pagina, primo e ultimo "Cognome Nome" secondo l'ordinamento corrente. JSON.
$user = require_role('segreteria', 'admin');
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
$size = 50;
$sortMap = ['cognome' => 'cognome', 'tessera' => 'id_tessera', 'telefono' => 'telefono',
            'comp' => db_json_array_length('date_nascita'), 'stato' => 'stato'];
$sort = $sortMap[$_GET['sort'] ?? 'cognome'] ?? 'cognome';
$dir  = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

$where = '';
$params = [];
if ($q !== '') {
    $where = 'WHERE cognome LIKE ? OR nome LIKE ? OR id_tessera LIKE ? OR telefono LIKE ?';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like];
}

$total = (int)(q1("SELECT COUNT(*) n FROM nuclei $where", $params)['n'] ?? 0);
if ($total === 0) { echo json_encode(['pages' => [], 'total' => 0]); exit; }

// Solo le righe di confine di ogni pagina (prima e ultima), via numerazione di riga.
$rows = q("SELECT rn, cognome, nome FROM (
             SELECT ROW_NUMBER() OVER (ORDER BY $sort $dir, cognome, nome) rn, cognome, nome
             FROM nuclei $where
           ) t
           WHERE rn % $size = 1 OR rn % $size = 0 OR rn = $total
           ORDER BY rn", $params);

$byRn = [];
foreach ($rows as $r) $byRn[(int)$r['rn']] = trim($r['cognome'] . ' ' . $r['nome']);

$pages = (int)ceil($total / $size);
$out = [];
for ($p = 1; $p <= $pages; $p++) {
    $firstRn = ($p - 1) * $size + 1;
    $lastRn  = min($p * $size, $total);
    $out[] = ['n' => $p, 'first' => $byRn[$firstRn] ?? '', 'last' => $byRn[$lastRn] ?? ''];
}
echo json_encode(['pages' => $out, 'total' => $total], JSON_UNESCAPED_UNICODE);
