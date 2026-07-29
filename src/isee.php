<?php
declare(strict_types=1);
// ISEE: la "presenza" è derivata dal FILE SYSTEM, non da un campo SQL.
// Un nucleo ha ISEE presente se esiste il suo PDF in storage/isee/nucleo_<id>.pdf.

function isee_dir(): string { return STORAGE_DIR . '/isee'; }
function isee_path(int $id): string { return isee_dir() . '/nucleo_' . $id . '.pdf'; }
function isee_presente(int $id): bool { return $id > 0 && is_file(isee_path($id)); }

function pdf_esc(string $s): string { return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s); }

/** Genera un PDF minimale valido (una pagina) con le righe di testo date. */
function isee_dummy_pdf(array $lines): string
{
    $o = [];
    $o[1] = "<< /Type /Catalog /Pages 2 0 R >>";
    $o[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
    $o[3] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>";
    $o[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";

    $c = ""; $y = 780;
    foreach ($lines as $i => $ln) {
        $ln = mb_convert_encoding($ln, 'Windows-1252', 'UTF-8'); // font WinAnsi
        $size = $i === 0 ? 20 : 13;
        $c .= "BT /F1 $size Tf 60 $y Td (" . pdf_esc($ln) . ") Tj ET\n";
        $y -= $i === 0 ? 40 : 24;
    }
    $o[5] = "<< /Length " . strlen($c) . " >>\nstream\n" . $c . "endstream";

    $pdf = "%PDF-1.4\n";
    $off = [];
    for ($i = 1; $i <= 5; $i++) { $off[$i] = strlen($pdf); $pdf .= "$i 0 obj\n{$o[$i]}\nendobj\n"; }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    for ($i = 1; $i <= 5; $i++) $pdf .= sprintf("%010d 00000 n \n", $off[$i]);
    $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    return $pdf;
}

// --- Configurazione ---
function config_get(string $chiave, ?string $default = null): ?string
{
    $r = q1('SELECT valore FROM config WHERE chiave = ?', [$chiave]);
    return $r ? $r['valore'] : $default;
}
function config_set(string $chiave, string $valore): void
{
    if (db_driver() === 'sqlite') {
        x('INSERT INTO config (chiave, valore) VALUES (?, ?)
           ON CONFLICT(chiave) DO UPDATE SET valore = excluded.valore', [$chiave, $valore]);
    } else {
        x('INSERT INTO config (chiave, valore) VALUES (?, ?)
           ON DUPLICATE KEY UPDATE valore = VALUES(valore)', [$chiave, $valore]);
    }
}
function isee_durata_mesi(): int { return max(1, (int)config_get('isee_durata_mesi', '12')); }

/**
 * Stato dell'ISEE di un nucleo:
 *  - 'assente'  se non c'è il PDF
 *  - 'scaduto'  se c'è il PDF ma data_isee + durata < oggi
 *  - 'valido'   altrimenti
 */
function isee_stato(int $id, ?string $iseeData, ?int $durataMesi = null): string
{
    if (!isee_presente($id)) return 'assente';
    if (empty($iseeData)) return 'valido';           // PDF presente ma senza data: non scade
    $durataMesi = $durataMesi ?? isee_durata_mesi();
    $scad = (new DateTimeImmutable(substr($iseeData, 0, 10)))->modify("+$durataMesi months");
    return $scad < new DateTimeImmutable('today') ? 'scaduto' : 'valido';
}

/**
 * Stato EFFETTIVO del nucleo secondo la regola: "attivo" richiede ISEE presente e non scaduto.
 * La sospensione manuale ha priorità. Ritorna [stato, motivo].
 */
function nucleo_stato_effettivo(int $id, ?string $iseeData, bool $sospManuale, ?string $motivoManuale, ?int $durata = null): array
{
    if ($sospManuale) return ['sospeso', $motivoManuale ?: 'Sospeso manualmente'];
    $s = isee_stato($id, $iseeData, $durata);
    if ($s === 'assente') return ['sospeso', 'ISEE assente'];
    if ($s === 'scaduto') return ['sospeso', 'ISEE scaduto'];
    return ['attivo', null];
}

/** Ricalcola e salva lo stato effettivo di un singolo nucleo. */
function nucleo_ricalcola(int $id): void
{
    $n = q1('SELECT isee_data, sospeso_manuale, sospeso_motivo FROM nuclei WHERE id = ?', [$id]);
    if (!$n) return;
    $motivoManuale = $n['sospeso_manuale'] ? $n['sospeso_motivo'] : null;
    [$stato, $motivo] = nucleo_stato_effettivo($id, $n['isee_data'], (bool)$n['sospeso_manuale'], $motivoManuale);
    x('UPDATE nuclei SET stato = ?, sospeso_motivo = ? WHERE id = ?', [$stato, $motivo, $id]);
}

/** Ricalcola lo stato di tutti i nuclei (uso: cambio durata, import, manutenzione periodica). */
function isee_ricalcola_tutti(): int
{
    $durata = isee_durata_mesi();
    $rows = q('SELECT id, isee_data, sospeso_manuale, sospeso_motivo, stato FROM nuclei');
    $pdo = db();
    $pdo->beginTransaction();
    $n = 0;
    $st = $pdo->prepare('UPDATE nuclei SET stato = ?, sospeso_motivo = ? WHERE id = ?');
    foreach ($rows as $r) {
        $motivoManuale = $r['sospeso_manuale'] ? $r['sospeso_motivo'] : null;
        [$stato, $motivo] = nucleo_stato_effettivo((int)$r['id'], $r['isee_data'], (bool)$r['sospeso_manuale'], $motivoManuale, $durata);
        $st->execute([$stato, $motivo, (int)$r['id']]);
        $n++;
    }
    $pdo->commit();
    ub_aventi_diritto_calcola(); // rinfresca le UB aventi diritto (dipendono dagli attivi)
    return $n;
}

/**
 * UB "aventi diritto": somma dei coefficienti familiari dei nuclei ATTIVI.
 * Ogni componente vale il moltiplicatore della sua fascia -> molte più delle ~6000 unità.
 * Valore cache in config (aggiornato al ricalcolo stati o al cambio moltiplicatori).
 */
function ub_aventi_diritto_calcola(): int
{
    $coeff = q('SELECT eta_min, eta_max, moltiplicatore FROM coefficienti ORDER BY ordine');
    $rif = date('Y-m-d');
    $sum = 0.0;
    foreach (q("SELECT date_nascita FROM nuclei WHERE stato = 'attivo'") as $n) {
        $sum += sidereal_coefficiente_nucleo(json_decode($n['date_nascita'], true) ?: [], $coeff, $rif);
    }
    $avd = (int)ceil($sum);
    config_set('ub_aventi_diritto', (string)$avd);
    return $avd;
}
/** Valore cache; se assente lo calcola una volta. */
function ub_aventi_diritto(): int
{
    $v = config_get('ub_aventi_diritto');
    return $v === null ? ub_aventi_diritto_calcola() : (int)$v;
}

/** Crea (o rigenera) il PDF ISEE fittizio per un nucleo. */
function isee_genera_dummy(int $id, string $cognome, string $nome, string $tessera): void
{
    if (!is_dir(isee_dir())) mkdir(isee_dir(), 0775, true);
    $lines = [
        "ISEE - Documento dimostrativo (fittizio)",
        "Nucleo familiare: $cognome $nome",
        "Tessera: $tessera",
        "Valore ISEE: EUR 7.842,00",
        "Rilasciato il: " . date('d/m/Y'),
        "",
        "Documento generato automaticamente a scopo di test.",
        "Nessun dato reale (prototipo TRL-4).",
    ];
    file_put_contents(isee_path($id), isee_dummy_pdf($lines));
}
