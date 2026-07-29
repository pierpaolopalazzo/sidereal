<?php
declare(strict_types=1);
// Dati di un singolo nucleo (per il click-to-edit), per id o per tessera. JSON.
$user = require_role('segreteria', 'admin');
header('Content-Type: application/json; charset=utf-8');

if (isset($_GET['tessera']) && trim($_GET['tessera']) !== '') {
    $r = q1('SELECT * FROM nuclei WHERE id_tessera = ?', [trim($_GET['tessera'])]);
} else {
    $r = q1('SELECT * FROM nuclei WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
}
if (!$r) { echo 'null'; exit; }

echo json_encode([
    'id' => (int)$r['id'], 'cognome' => $r['cognome'], 'nome' => $r['nome'],
    'id_tessera' => $r['id_tessera'], 'telefono' => $r['telefono'],
    'date' => json_decode($r['date_nascita'], true) ?: [],
    'isee_data' => $r['isee_data'],
    'attivo' => $r['sospeso_manuale'] ? 0 : 1,             // intento manuale (lo switch del form)
    'motivo' => $r['sospeso_manuale'] ? $r['sospeso_motivo'] : null,
    'isee' => isee_stato((int)$r['id'], $r['isee_data']), // assente | valido | scaduto
    'has_isee' => isee_presente((int)$r['id']) ? 1 : 0,
], JSON_UNESCAPED_UNICODE);
