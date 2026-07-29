<?php
declare(strict_types=1);
// Lista nuclei lato server: ricerca + ordinamento + paginazione. Ritorna JSON.
$user = require_role('segreteria', 'admin');
header('Content-Type: application/json; charset=utf-8');

$q    = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$size = 50;

$sortMap = ['cognome' => 'cognome', 'tessera' => 'id_tessera', 'telefono' => 'telefono',
            'comp' => db_json_array_length('date_nascita'), 'stato' => 'stato'];
$sort = $sortMap[$_GET['sort'] ?? 'cognome'] ?? 'cognome';                 // whitelist
$dir  = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

$where = '';
$params = [];
if ($q !== '') {
    $where = 'WHERE cognome LIKE ? OR nome LIKE ? OR id_tessera LIKE ? OR telefono LIKE ?';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like];
}

$total = (int)(q1("SELECT COUNT(*) n FROM nuclei $where", $params)['n'] ?? 0);
$pages = max(1, (int)ceil($total / $size));
$page  = min($page, $pages);
$offset = ($page - 1) * $size;

// $sort/$dir sono whitelisted; $size/$offset sono interi -> interpolazione sicura
$rows = q("SELECT id, cognome, nome, id_tessera, telefono, date_nascita, isee_data, stato, sospeso_motivo
           FROM nuclei $where ORDER BY $sort $dir, cognome, nome LIMIT $size OFFSET $offset", $params);

$out = [];
foreach ($rows as $r) {
    $out[] = [
        'id' => (int)$r['id'], 'cognome' => $r['cognome'], 'nome' => $r['nome'],
        'id_tessera' => $r['id_tessera'], 'telefono' => $r['telefono'],
        'comp' => count(json_decode($r['date_nascita'], true) ?: []),
        'isee' => isee_stato((int)$r['id'], $r['isee_data']),  // assente | valido | scaduto
        'stato' => $r['stato'], 'motivo' => $r['sospeso_motivo'],
    ];
}
echo json_encode(['rows' => $out, 'total' => $total, 'page' => $page, 'pages' => $pages], JSON_UNESCAPED_UNICODE);
