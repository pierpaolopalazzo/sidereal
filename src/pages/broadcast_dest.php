<?php
declare(strict_types=1);
// Export Excel dei destinatari di un broadcast già inviato (snapshot salvato all'invio).
$user = require_role('segreteria');

$id = (int)($_GET['id'] ?? 0);
$b = q1('SELECT tipo, inviato_at, destinatari FROM broadcast WHERE id = ?', [$id]);
if (!$b) { http_response_code(404); echo 'Broadcast non trovato'; exit; }

$dest = json_decode($b['destinatari'], true) ?: [];
$rows = [];
foreach ($dest as $d) {
    $rows[] = [$d['cognome'] ?? '', $d['nome'] ?? '', $d['telefono'] ?? ''];
}
xlsx_download('destinatari_broadcast_' . $id . '.xlsx', ['Cognome', 'Nome', 'Telefono'], $rows, 'Destinatari');
