<?php
declare(strict_types=1);

/**
 * Modulo B — ingestione del payload AGEA (mock).
 * Registra il carico previsto e calcola i totali in cassette e kg (C9).
 * Funzione condivisa: usata sia dal webhook standalone sia dal pannello simulatore.
 *
 * @return array ['ok'=>bool, 'errore'=>?string, 'carico_id'=>?int]
 */
function agea_ingest(array $p): array
{
    // Validazione minima al confine di fiducia
    $id_op    = trim((string)($p['id_op'] ?? ''));
    $prodotto = trim((string)($p['prodotto'] ?? ''));
    $pallet   = (int)($p['pallet'] ?? 0);
    $cpp      = (int)($p['cassette_per_pallet'] ?? 0);
    $peso     = (float)($p['peso_medio_cassetta_kg'] ?? 0);

    if ($id_op === '' || $prodotto === '' || $pallet <= 0 || $cpp <= 0 || $peso <= 0) {
        return ['ok' => false, 'errore' => 'Payload incompleto: servono id_op, prodotto, pallet>0, cassette_per_pallet>0, peso>0.', 'carico_id' => null];
    }

    $totCassette = $pallet * $cpp;
    $totKg       = round($totCassette * $peso, 3);

    $pezzi = (int)($p['pezzi_per_cassetta'] ?? 0) ?: null;   // per ortaggi a pezzo

    $id = x(
        'INSERT INTO carichi
          (id_op, prodotto, pallet, cassette_per_pallet, peso_medio_cassetta_kg,
           confezione_primaria, pezzi_per_cassetta, frazionabile, granularita_minima, totale_cassette, totale_kg, stato)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,\'previsto\')',
        [
            $id_op, $prodotto, $pallet, $cpp, $peso,
            ($p['confezione_primaria'] ?? null) ?: null,
            $pezzi,
            !empty($p['frazionabile']) ? 1 : 0,
            ($p['granularita_minima'] ?? null) ?: null,
            $totCassette, $totKg,
        ]
    );

    return ['ok' => true, 'errore' => null, 'carico_id' => $id];
}
