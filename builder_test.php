<?php
declare(strict_types=1);
// Test del Builder (criteri C2/C7/C9). Eseguire: php builder_test.php
// Nessun framework: assert puri. Deterministico -> data di riferimento fissa.

require __DIR__ . '/src/builder.php';

$RIF = '2026-07-28';
$ok = 0; $ko = 0;
function check(string $nome, bool $cond) { global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nome\n"; }
    else       { $ko++; echo "  KO  $nome\n"; }
}
function somma(array $a): int { return array_sum(array_column($a, 'quota_ub')); }

// Coefficienti standard: Neonati 3, Bambini 2, Adulti 1, Anziani 1.5
$coeff = [
    ['eta_min'=>0,  'eta_max'=>2,   'moltiplicatore'=>3.0],
    ['eta_min'=>3,  'eta_max'=>13,  'moltiplicatore'=>2.0],
    ['eta_min'=>14, 'eta_max'=>64,  'moltiplicatore'=>1.0],
    ['eta_min'=>65, 'eta_max'=>130, 'moltiplicatore'=>1.5],
];

// nuclei demo
$n1 = ['id'=>1, 'date_nascita'=>['1980-01-01','1982-01-01','2015-01-01']];       // 2 adulti + 1 bambino = 4.0
$n2 = ['id'=>2, 'date_nascita'=>['1990-01-01']];                                  // 1 adulto = 1.0
$n3 = ['id'=>3, 'date_nascita'=>['1950-01-01','1948-01-01']];                     // 2 anziani = 3.0
$n4 = ['id'=>4, 'date_nascita'=>['2025-01-01','1985-01-01']];                     // neonato+adulto = 4.0
$nuclei = [$n2, $n4, $n1, $n3]; // ordine sparso apposta (determinismo)

// C2 — carico abbondante: somma quote == totale
$r = sidereal_builder($nuclei, $coeff, 100, $RIF);
check('abbondante: somma == 100', somma($r) === 100);
check('abbondante: output ordinato per id', array_column($r,'nucleo_id') === [1,2,3,4]);

// C2 — carico piccolo (meno UB dei nuclei): somma == totale, nessuna quota negativa
$r = sidereal_builder($nuclei, $coeff, 3, $RIF);
check('piccolo: somma == 3', somma($r) === 3);
check('piccolo: nessuna quota negativa', min(array_column($r,'quota_ub')) >= 0);

// C2 — DB vuoto: nessun nucleo -> [] (tutto a buffer)
check('vuoto: nessun nucleo -> []', sidereal_builder([], $coeff, 50, $RIF) === []);

// coefficiente nullo ma UB sufficienti: il nucleo va comunque coperto (>=1 UB, obiettivo "a tutti")
$soloFuoriFascia = [['id'=>9, 'date_nascita'=>[]]]; // nessun componente -> coeff 0
$r = sidereal_builder($soloFuoriFascia, $coeff, 10, $RIF);
check('coeff nullo ma UB>=nuclei: coperto (quota 10)', count($r)===1 && $r[0]['quota_ub']===10);
// buffer: 2 nuclei coeff 0 con 1 UB (< nuclei) -> nessun criterio -> [] (a buffer)
$dueZero = [['id'=>9,'date_nascita'=>[]],['id'=>10,'date_nascita'=>[]]];
check('coeff 0 e UB<nuclei -> [] (buffer)', sidereal_builder($dueZero, $coeff, 1, $RIF) === []);

// min-1: con UB >= numero nuclei, ognuno riceve almeno 1 UB
$r = sidereal_builder($nuclei, $coeff, count($nuclei)+2, $RIF);
check('min-1: tutti >=1 quando UB>=nuclei', min(array_column($r,'quota_ub')) >= 1);
check('min-1: somma == UB', somma($r) === count($nuclei)+2);
$r = sidereal_builder($nuclei, $coeff, count($nuclei), $RIF);
check('UB==nuclei: ognuno esattamente 1', array_sum(array_map(fn($x)=>$x['quota_ub']===1?1:0,$r))===count($nuclei));

// determinismo — stesso input in ordine diverso -> stesso output
$a = sidereal_builder([$n1,$n2,$n3,$n4], $coeff, 17, $RIF);
$b = sidereal_builder([$n4,$n3,$n2,$n1], $coeff, 17, $RIF);
check('determinismo: ordine input irrilevante', $a === $b);
check('determinismo: somma == 17', somma($a) === 17);

// parita tecnica dei resti -> vince id piu basso
// 4 nuclei con coeff identico (1.0 ciascuno), 1 UB extra dopo il floor: deve andare all'id piu basso.
$pariCoeff = [['eta_min'=>14,'eta_max'=>64,'moltiplicatore'=>1.0]];
$pari = [
    ['id'=>10,'date_nascita'=>['1990-01-01']],
    ['id'=>11,'date_nascita'=>['1990-01-01']],
    ['id'=>12,'date_nascita'=>['1990-01-01']],
    ['id'=>13,'date_nascita'=>['1990-01-01']],
];
$r = sidereal_builder($pari, $pariCoeff, 5, $RIF); // 5/4 = 1.25 ciascuno -> floor 1, 1 resto pari a tutti
$q = array_column($r, 'quota_ub', 'nucleo_id');
check('parita: 1 UB extra all id piu basso (10)', $q[10] === 2 && $q[11] === 1 && $q[12] === 1 && $q[13] === 1);
check('parita: somma == 5', somma($r) === 5);

// C9/C7 — conversione UB<->colli<->kg coerente
$c = sidereal_converti(3, 'mezza_cassetta', 3.0); // 3 mezze = 1 cassetta + 1 mezza, 9 kg
check('conversione: 3 mezze -> "1 cassetta + 1 mezza"', $c['colli'] === '1 cassetta + 1 mezza');
check('conversione: 3 mezze -> 9 kg', abs($c['kg'] - 9.0) < 1e-9);
$c = sidereal_converti(1, 'cassetta', 6.0);
check('conversione: 1 cassetta -> "1 cassetta", 6 kg', $c['colli'] === '1 cassetta' && abs($c['kg']-6.0) < 1e-9);
$c = sidereal_converti(6, 'quarto_cassetta', 1.5); // 6 quarti = 1 cassetta + 2 quarti, 9 kg
check('conversione quarto: 6 -> "1 cassetta + 2 quarti", 9 kg', $c['colli'] === '1 cassetta + 2 quarti' && abs($c['kg']-9.0) < 1e-9);
$c = sidereal_converti(5, 'pezzo', 0.2); // 5 pezzi, 1 kg
check('conversione pezzo: 5 -> "5 pezzi", 1 kg', $c['colli'] === '5 pezzi' && abs($c['kg']-1.0) < 1e-9);

echo "\n$ok ok, $ko ko\n";
exit($ko === 0 ? 0 : 1);
