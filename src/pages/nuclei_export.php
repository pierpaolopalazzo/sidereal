<?php
declare(strict_types=1);
// Export Excel dell'anagrafica nuclei (senza il PDF ISEE — solo il flag presente/assente).
// Date come vere date Excel (formato dd/mm/yyyy). Le date di nascita: una per colonna, da J in poi.
$user = require_role('segreteria', 'admin');

$rows = q('SELECT * FROM nuclei ORDER BY cognome, nome');

// Numero massimo di componenti -> quante colonne "Data nascita N" servono
$maxComp = 0;
$decoded = [];
foreach ($rows as $r) {
    $d = json_decode($r['date_nascita'], true) ?: [];
    $decoded[(int)$r['id']] = $d;
    $maxComp = max($maxComp, count($d));
}

// Intestazioni: A..I metadati, poi J.. = Data nascita 1..N
$headers = ['Tessera', 'Cognome', 'Nome', 'Telefono', 'Componenti', 'Data ISEE', 'ISEE presente', 'Stato', 'Motivo sospensione'];
for ($i = 1; $i <= $maxComp; $i++) $headers[] = 'Data nascita ' . $i;

$data = [];
foreach ($rows as $r) {
    $d = $decoded[(int)$r['id']];
    $row = [
        $r['id_tessera'], $r['cognome'], $r['nome'], $r['telefono'],
        (string)count($d),
        xlsx_date($r['isee_data']),                  // data ISEE come data Excel
        isee_presente((int)$r['id']) ? 'sì' : 'no',  // derivato dal filesystem
        $r['stato'], $r['sospeso_motivo'],
    ];
    for ($i = 0; $i < $maxComp; $i++) {
        $row[] = xlsx_date($d[$i] ?? null);          // ogni data di nascita in una colonna, da J
    }
    $data[] = $row;
}

xlsx_download('nuclei_' . date('Y-m-d') . '.xlsx', $headers, $data, 'Nuclei');
