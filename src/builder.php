<?php
declare(strict_types=1);

/**
 * SIDEREAL — Builder di ripartizione.
 *
 * FUNZIONE PURA (regola 7): nessuna scrittura su DB, nessun invio di messaggi.
 * Riceve nuclei Attivi, coefficienti per fascia e totale UB; restituisce le quote.
 * Deterministica (regola 11): stesso input -> stesso output, indipendente
 * dall'ordine delle righe restituite dal DB.
 */

/** Eta in anni compiuti a una data di riferimento. */
function sidereal_eta(string $dataNascita, string $riferimento): int
{
    $n = new DateTimeImmutable($dataNascita);
    $r = new DateTimeImmutable($riferimento);
    return (int)$n->diff($r)->y;
}

/** Coefficiente di un nucleo: somma dei moltiplicatori di fascia dei suoi componenti. */
function sidereal_coefficiente_nucleo(array $dateNascita, array $coefficienti, string $riferimento): float
{
    $tot = 0.0;
    foreach ($dateNascita as $d) {
        $eta = sidereal_eta($d, $riferimento);
        foreach ($coefficienti as $c) {
            if ($eta >= (int)$c['eta_min'] && $eta <= (int)$c['eta_max']) {
                $tot += (float)$c['moltiplicatore'];
                break; // prima fascia che matcha; le fasce non si sovrappongono
            }
        }
    }
    return $tot;
}

/**
 * Ripartisce $totaleUB tra i nuclei in proporzione ai coefficienti familiari.
 *
 * @param array  $nuclei        [ ['id'=>int, 'date_nascita'=>['YYYY-MM-DD', ...]], ... ] (solo Attivi)
 * @param array  $coefficienti  [ ['eta_min'=>int,'eta_max'=>int,'moltiplicatore'=>float], ... ]
 * @param int    $totaleUB      UB disponibili (intero)
 * @param string $riferimento   data per il calcolo delle eta (default: oggi)
 * @return array [ ['nucleo_id'=>int, 'coefficiente'=>float, 'quota_ub'=>int], ... ]
 *               ordinato per nucleo_id crescente. Somma delle quote == $totaleUB
 *               (a meno che la somma dei coefficienti sia 0 -> tutto a buffer, ritorna []).
 */
function sidereal_builder(array $nuclei, array $coefficienti, int $totaleUB, ?string $riferimento = null): array
{
    $riferimento = $riferimento ?? date('Y-m-d');

    if ($totaleUB <= 0 || count($nuclei) === 0) {
        return []; // niente da distribuire, oppure nessun Attivo -> tutto nel buffer (C2)
    }

    // 1-2. coefficiente per nucleo
    $rows = [];
    $sommaCoeff = 0.0;
    foreach ($nuclei as $n) {
        $coeff = sidereal_coefficiente_nucleo($n['date_nascita'] ?? [], $coefficienti, $riferimento);
        $rows[] = ['nucleo_id' => (int)$n['id'], 'coefficiente' => $coeff, 'quota_ub' => 0, 'resto' => 0.0];
        $sommaCoeff += $coeff;
    }

    $n = count($rows);

    if ($totaleUB >= $n) {
        // COPRE TUTTI: 1 UB di base a ciascun nucleo (obiettivo "qualcosa a tutti"),
        // poi il resto in proporzione ai coefficienti col metodo del maggiore resto.
        foreach ($rows as &$r) $r['quota_ub'] = 1;
        unset($r);
        $rem = $totaleUB - $n;
        if ($rem > 0) {
            if ($sommaCoeff > 0.0) {
                sid_reparto_maggiore_resto($rows, $sommaCoeff, $rem);
            } else {
                // nessun coefficiente positivo: distribuisci il resto per id crescente (deterministico)
                usort($rows, fn($a, $b) => $a['nucleo_id'] <=> $b['nucleo_id']);
                for ($i = 0; $i < $rem; $i++) $rows[$i % $n]['quota_ub']++;
            }
        }
    } else {
        // NON copre tutti: ripartizione proporzionale pura (alcuni nuclei restano a 0)
        if ($sommaCoeff <= 0.0) return []; // nessun criterio per distribuire -> tutto a buffer
        sid_reparto_maggiore_resto($rows, $sommaCoeff, $totaleUB);
    }

    // output ordinato per nucleo_id
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'nucleo_id'    => (int)$r['nucleo_id'],
            'coefficiente' => round($r['coefficiente'], 3),
            'quota_ub'     => $r['quota_ub'],
        ];
    }
    usort($out, fn($a, $b) => $a['nucleo_id'] <=> $b['nucleo_id']);
    return $out;
}

/**
 * Distribuisce $totale UB in proporzione al coefficiente (metodo del maggiore resto),
 * sommandole alle quote già presenti. Deterministico: resto desc, poi nucleo_id asc (regola 11).
 */
function sid_reparto_maggiore_resto(array &$rows, float $sommaCoeff, int $totale): void
{
    $assegnate = 0;
    $frac = [];
    foreach ($rows as $i => $r) {
        $esatta = $totale * $r['coefficiente'] / $sommaCoeff;
        $intero = (int)floor($esatta);
        $rows[$i]['quota_ub'] += $intero;
        $frac[] = ['i' => $i, 'resto' => $esatta - $intero, 'id' => (int)$r['nucleo_id']];
        $assegnate += $intero;
    }
    $residue = $totale - $assegnate;
    usort($frac, fn($a, $b) => $a['resto'] === $b['resto'] ? $a['id'] <=> $b['id'] : $b['resto'] <=> $a['resto']);
    for ($k = 0; $k < $residue; $k++) $rows[$frac[$k]['i']]['quota_ub']++;
}

/**
 * Conversione UNICA UB <-> colli fisici <-> kg (regola 10).
 * Usata da messaggi, liste e log: unico punto di verita.
 *
 * @return array ['colli'=>string, 'kg'=>float]
 */
function sidereal_converti(int $quotaUB, string $ubTipo, float $ubKg): array
{
    $kg = round($quotaUB * $ubKg, 3);
    switch ($ubTipo) {
        case 'mezza_cassetta':
            $intere = intdiv($quotaUB, 2);
            $mezza  = $quotaUB % 2;
            $parti = [];
            if ($intere > 0) $parti[] = $intere . ' cassett' . ($intere === 1 ? 'a' : 'e');
            if ($mezza > 0)  $parti[] = '1 mezza';
            $colli = $parti ? implode(' + ', $parti) : '0 cassette';
            break;
        case 'quarto_cassetta':
            $intere = intdiv($quotaUB, 4);
            $quarti = $quotaUB % 4;
            $parti = [];
            if ($intere > 0) $parti[] = $intere . ' cassett' . ($intere === 1 ? 'a' : 'e');
            if ($quarti > 0) $parti[] = $quarti . ' quart' . ($quarti === 1 ? 'o' : 'i');
            $colli = $parti ? implode(' + ', $parti) : '0 cassette';
            break;
        case 'pezzo':
            $colli = $quotaUB . ' pezz' . ($quotaUB === 1 ? 'o' : 'i');
            break;
        case 'confezione':
            $colli = $quotaUB . ' confezion' . ($quotaUB === 1 ? 'e' : 'i');
            break;
        case 'cassetta':
        default:
            $colli = $quotaUB . ' cassett' . ($quotaUB === 1 ? 'a' : 'e');
            break;
    }
    return ['colli' => $colli, 'kg' => $kg];
}

/** Opzioni UB disponibili per un carico: tipo, etichetta, UB totali, kg per UB. */
function ub_opzioni(array $c): array
{
    $peso  = (float)$c['peso_medio_cassetta_kg'];
    $N     = (int)$c['totale_cassette'];
    $pezzi = (int)($c['pezzi_per_cassetta'] ?? 0);
    $opts = [];
    $opts[] = ['tipo' => 'cassetta', 'label' => '1 cassetta', 'total' => $N, 'kg' => $peso];
    if ($c['frazionabile']) {
        $opts[] = ['tipo' => 'mezza_cassetta',  'label' => '½ cassetta', 'total' => $N * 2, 'kg' => $peso / 2];
        $opts[] = ['tipo' => 'quarto_cassetta', 'label' => '¼ cassetta', 'total' => $N * 4, 'kg' => $peso / 4];
    }
    if ($pezzi > 0) {
        $opts[] = ['tipo' => 'pezzo', 'label' => '1 pezzo', 'total' => $N * $pezzi, 'kg' => $peso / $pezzi];
    }
    if ($c['confezione_primaria']) {
        $opts[] = ['tipo' => 'confezione', 'label' => '1 ' . $c['confezione_primaria'], 'total' => $N, 'kg' => $peso];
    }
    return $opts;
}

/** UB consigliata: la più grossa (meno UB) che copre comunque il $target; se nessuna copre, la più fine. */
function ub_raccomandata(array $opts, int $target): ?string
{
    $ladder = array_values(array_filter($opts, fn($o) => $o['tipo'] !== 'confezione'));
    usort($ladder, fn($a, $b) => $a['total'] <=> $b['total']);
    if (!$ladder) return null;
    foreach ($ladder as $o) if ($o['total'] >= $target) return $o['tipo']; // più grossa che copre
    return end($ladder)['tipo'];                                            // nessuna copre -> la più fine
}
