<?php
declare(strict_types=1);
// Import Excel anagrafica nuclei — stesso formato dell'export. Upsert per tessera.
// Non importa PDF ISEE (la presenza resta derivata dal filesystem); ignora Componenti e "ISEE presente".
$user = require_role('segreteria', 'admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('/?p=nuclei');

if (empty($_FILES['file']['tmp_name']) || ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
    flash('Nessun file caricato.', 'danger'); redirect('/?p=nuclei');
}

$rows = xlsx_read_rows($_FILES['file']['tmp_name']);
if (count($rows) < 2) { flash('File vuoto o non leggibile.', 'danger'); redirect('/?p=nuclei'); }

// Intestazioni -> mappa lettera colonna => nome
$head = array_map(fn($v) => trim((string)$v), $rows[0]);
$colOf = [];                       // nome intestazione => lettera
$dateCols = [];                    // lettere colonne "Data nascita N"
foreach ($head as $letter => $name) {
    $colOf[$name] = $letter;
    if (stripos($name, 'Data nascita') === 0) $dateCols[] = $letter;
}
$need = ['Tessera', 'Cognome', 'Nome'];
foreach ($need as $n) if (!isset($colOf[$n])) { flash("Colonna \"$n\" mancante: usa il formato dell'export.", 'danger'); redirect('/?p=nuclei'); }

// Interpreta una cella data (seriale Excel, dd/mm/yyyy o ISO) -> Y-m-d oppure null
$toIso = function ($v): ?string {
    $v = trim((string)$v);
    if ($v === '') return null;
    if (is_numeric($v)) return xlsx_unserial((int)round((float)$v));
    foreach (['d/m/Y', 'Y-m-d', 'd/m/y'] as $f) {
        $dt = DateTime::createFromFormat($f, $v);
        if ($dt) return $dt->format('Y-m-d');
    }
    return null;
};
$cell = fn(array $row, ?string $letter) => $letter !== null ? trim((string)($row[$letter] ?? '')) : '';

$ins = $upd = $skip = 0;
$pdo = db();
$pdo->beginTransaction();
try {
    for ($i = 1; $i < count($rows); $i++) {
        $row = $rows[$i];
        $tessera = $cell($row, $colOf['Tessera'] ?? null);
        $cognome = $cell($row, $colOf['Cognome'] ?? null);
        $nome    = $cell($row, $colOf['Nome'] ?? null);

        $date = [];
        foreach ($dateCols as $dc) { $iso = $toIso($row[$dc] ?? ''); if ($iso) $date[] = $iso; }

        if ($tessera === '' || $cognome === '' || $nome === '' || $date === []) { $skip++; continue; }

        $tel   = $cell($row, $colOf['Telefono'] ?? null) ?: null;
        $iseeD = $toIso($cell($row, $colOf['Data ISEE'] ?? null));
        $stato = strtolower($cell($row, $colOf['Stato'] ?? null));
        $stato = in_array($stato, ['attivo', 'sospeso'], true) ? $stato : 'attivo';
        $motivo = $stato === 'sospeso' ? ($cell($row, $colOf['Motivo sospensione'] ?? null) ?: 'Sospeso (import)') : null;
        $dateJson = json_encode($date);

        $ex = q1('SELECT id FROM nuclei WHERE id_tessera = ?', [$tessera]);
        if ($ex) {
            x('UPDATE nuclei SET nome=?, cognome=?, telefono=?, isee_data=?, date_nascita=?, stato=?, sospeso_motivo=? WHERE id=?',
                [$nome, $cognome, $tel, $iseeD, $dateJson, $stato, $motivo, (int)$ex['id']]);
            $upd++;
        } else {
            x('INSERT INTO nuclei (id_tessera,nome,cognome,telefono,isee_data,date_nascita,stato,sospeso_motivo) VALUES (?,?,?,?,?,?,?,?)',
                [$tessera, $nome, $cognome, $tel, $iseeD, $dateJson, $stato, $motivo]);
            $ins++;
        }
    }
    $pdo->commit();
} catch (Throwable $ex) {
    $pdo->rollBack();
    flash('Import fallito: ' . $ex->getMessage(), 'danger'); redirect('/?p=nuclei');
}

flash("Import completato: $ins inseriti, $upd aggiornati, $skip ignorati.", 'success');
redirect('/?p=nuclei');
