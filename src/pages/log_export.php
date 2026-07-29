<?php
declare(strict_types=1);
$user = require_role('segreteria', 'admin');
$listaId = (int)($_GET['lista'] ?? 0);

$log = q1('SELECT lr.*, u.nome AS autore FROM log_ripartizioni lr
           JOIN utenti u ON u.id = lr.autore_id WHERE lr.lista_id = ? ORDER BY lr.id DESC LIMIT 1', [$listaId]);
if (!$log) { http_response_code(404); echo 'Log non trovato'; exit; }

// Export JSON scaricabile (regola 5 / C5): autore, data, coefficienti, UB, esclusi
$out = [
    'lista_id' => $listaId,
    'autore'   => $log['autore'],
    'data'     => $log['ts'],
    'ripartizione' => json_decode($log['payload'], true),
];
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="log_ripartizione_lista_'.$listaId.'.json"');
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
