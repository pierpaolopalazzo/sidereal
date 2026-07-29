<?php
declare(strict_types=1);
$user = require_role('segreteria');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('/?p=carichi');
$caricoId = (int)($_POST['carico_id'] ?? 0);

$c = q1('SELECT * FROM carichi WHERE id = ?', [$caricoId]);
if (!$c || $c['stato'] !== 'confermato') { flash('Carico non confermato.', 'danger'); redirect('/?p=carichi'); }
if (q1("SELECT id FROM liste WHERE carico_id=? AND stato='bloccata'", [$caricoId])) {
    flash('Lista già generata per questo carico.', 'warning'); redirect('/?p=carichi');
}

// Dati per il Builder (funzione pura): solo nuclei Attivi + coefficienti configurati
$attivi = q("SELECT id, date_nascita FROM nuclei WHERE stato='attivo'");
$nuclei = array_map(fn($r) => ['id' => (int)$r['id'], 'date_nascita' => json_decode($r['date_nascita'], true) ?: []], $attivi);
$coeff  = q('SELECT eta_min, eta_max, moltiplicatore FROM coefficienti ORDER BY ordine');
$sospesiN = (int)(q1("SELECT COUNT(*) n FROM nuclei WHERE stato='sospeso'")['n'] ?? 0);

$totUB = (int)$c['totale_ub'];
$quote = sidereal_builder($nuclei, $coeff, $totUB);

if (!$quote) {
    // C2: nessun Attivo idoneo -> il totale resta nel buffer, niente lista
    flash("Nessun nucleo Attivo idoneo: le $totUB UB restano nel buffer di magazzino.", 'warning');
    redirect('/?p=carichi');
}

$pdo = db();
$pdo->beginTransaction();
try {
    $listaId = x('INSERT INTO liste (carico_id, tipo, stato, totale_ub, generata_da) VALUES (?,?,?,?,?)',
        [$caricoId, 'ordinaria', 'bloccata', $totUB, $user['id']]);

    foreach ($quote as $qz) {
        $conv = sidereal_converti($qz['quota_ub'], $c['ub_tipo'], (float)$c['ub_kg']);
        $asgId = x('INSERT INTO assegnazioni (lista_id, nucleo_id, coefficiente, quota_ub, kg_equivalente) VALUES (?,?,?,?,?)',
            [$listaId, $qz['nucleo_id'], $qz['coefficiente'], $qz['quota_ub'], $conv['kg']]);
        // Stato iniziale nello storico append-only
        x('INSERT INTO consegne (assegnazione_id, esito) VALUES (?, \'da_consegnare\')', [$asgId]);
    }

    // Log ripartizione esportabile (regola 5 / C5)
    $payload = json_encode([
        'carico_id' => $caricoId, 'ub_tipo' => $c['ub_tipo'], 'ub_kg' => (float)$c['ub_kg'],
        'totale_ub' => $totUB, 'coefficienti' => $coeff,
        'sospesi_esclusi' => $sospesiN, 'nuclei_serviti' => count($quote),
    ], JSON_UNESCAPED_UNICODE);
    x('INSERT INTO log_ripartizioni (lista_id, autore_id, payload) VALUES (?,?,?)', [$listaId, $user['id'], $payload]);

    $pdo->commit();
} catch (Throwable $ex) {
    $pdo->rollBack();
    flash('Errore durante la generazione: ' . $ex->getMessage(), 'danger');
    redirect('/?p=carichi');
}

flash('Lista Odierna generata e bloccata: ' . count($quote) . ' nuclei, ' . $totUB . ' UB.', 'success');
redirect('/?p=lista&id=' . $listaId);
