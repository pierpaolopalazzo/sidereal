<?php
declare(strict_types=1);
// Logica di seeding riusabile: chiamata dai wrapper CLI (seed.php / heavy_seed.php) e dall'installer web.
// Presuppone db.php + builder.php + isee.php già caricati. Le funzioni fanno echo del progresso:
//   da CLI finisce a terminale, dal web va bufferizzato e scartato dal chiamante.

// Insert massiva a chunk (usata dal seed heavy).
function seed_batch(PDO $pdo, string $table, array $cols, array $rows, int $chunk = 500): void
{
    if (!$rows) return;
    $colSql = implode(',', $cols);
    foreach (array_chunk($rows, $chunk) as $ch) {
        $ph = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
        $vals = implode(',', array_fill(0, count($ch), $ph));
        $flat = [];
        foreach ($ch as $r) foreach ($r as $v) $flat[] = $v;
        $pdo->prepare("INSERT INTO $table ($colSql) VALUES $vals")->execute($flat);
    }
}

// LIGHT: schema + dati demo minimi. Azzera tutto (lo schema fa DROP TABLE).
function seed_light(PDO $pdo): void
{
    if (db_driver() === 'sqlite') {
        $dir = dirname((string)$GLOBALS['sid_cfg']['sqlitePathResolved']);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Impossibile creare la cartella SQLite: $dir");
        }
    }

    // 1. Schema
    $schemaFile = db_driver() === 'sqlite' ? __DIR__ . '/schema.sqlite.sql' : __DIR__ . '/schema.sql';
    $pdo->exec(file_get_contents($schemaFile));
    echo "schema ok\n";

    // 2. Utenti (4 ruoli RBAC), password unica demo1234 con password_hash (regola 19)
    $hash = password_hash('demo1234', PASSWORD_DEFAULT);
    $utenti = [
        ['sistemista', 'sistemista', 'Sara Sistemi'],
        ['admin',      'admin',      'Dario Dirigente'],
        ['segreteria', 'segreteria', 'Sofia Segreteria'],
        ['volontario', 'volontario', 'Valerio Volontario'],
    ];
    $st = $pdo->prepare('INSERT INTO utenti (username, password_hash, ruolo, nome) VALUES (?,?,?,?)');
    foreach ($utenti as $u) { $st->execute([$u[1], $hash, $u[0], $u[2]]); }
    echo "utenti ok\n";

    // 3. Coefficienti per fascia d'età (configurabili dall'Admin)
    $coeff = [
        ['Neonati', 0, 2, 3.0, 1],
        ['Bambini', 3, 13, 2.0, 2],
        ['Adulti', 14, 64, 1.0, 3],
        ['Anziani', 65, 130, 1.5, 4],
    ];
    $st = $pdo->prepare('INSERT INTO coefficienti (etichetta, eta_min, eta_max, moltiplicatore, ordine) VALUES (?,?,?,?,?)');
    foreach ($coeff as $c) { $st->execute($c); }
    echo "coefficienti ok\n";

    // 4. Nuclei demo. Lo stato effettivo lo calcola poi la regola ISEE.
    $recente = date('Y-m-d', strtotime('-2 months'));
    $vecchio = date('Y-m-d', strtotime('-20 months'));
    $nuclei = [
        ['0001','Maria','Rossi','+390000000001',1,$recente,['1988-03-01','1990-07-12','2015-06-20','2019-02-02'],'attivo',null],
        ['0002','Luca','Bianchi','+390000000002',1,$recente,['1975-01-01'],'attivo',null],
        ['0003','Anna','Verdi','+390000000003',1,$recente,['1950-05-05','1948-09-09'],'attivo',null],
        ['0004','Paolo','Neri','+390000000004',1,$recente,['2025-01-05','1986-08-08','1984-04-04'],'attivo',null],
        ['0005','Giulia','Gialli','+390000000005',0,null,['1995-12-12','1996-06-06'],'attivo',null],
        ['0006','Marco','Blu','+390000000006',1,$vecchio,['1970-10-10','1972-11-11','2008-03-03'],'attivo',null],
        ['0007','Elena','Viola','+390000000007',1,$recente,['1982-02-02','2016-09-09','2020-12-01'],'attivo',null],
        ['0008','Franco','Grigi','+390000000008',1,$recente,['1940-01-01'],'attivo',null],
    ];
    $st = $pdo->prepare('INSERT INTO nuclei (id_tessera,nome,cognome,telefono,isee_presente,isee_data,date_nascita,stato,sospeso_motivo)
                         VALUES (?,?,?,?,?,?,?,?,?)');
    foreach ($nuclei as $n) {
        $st->execute([$n[0],$n[1],$n[2],$n[3],$n[4],$n[5],json_encode($n[6]),$n[7],$n[8]]);
    }
    echo 'nuclei ok (' . count($nuclei) . ")\n";

    // PDF ISEE fittizi: presenza derivata dal filesystem. Parto da cartella pulita.
    if (!is_dir(isee_dir())) mkdir(isee_dir(), 0775, true);
    foreach (glob(isee_dir() . '/*.pdf') ?: [] as $f) @unlink($f);
    $rs = $pdo->query("SELECT id, cognome, nome, id_tessera FROM nuclei WHERE isee_presente = 1");
    $gen = 0;
    foreach ($rs as $r) { isee_genera_dummy((int)$r['id'], $r['cognome'], $r['nome'], $r['id_tessera']); $gen++; }
    echo "PDF ISEE fittizi generati: $gen\n";

    // 5. Config + ricalcolo stato effettivo
    config_set('isee_durata_mesi', '12');
    $upd = isee_ricalcola_tutti();
    echo "config isee_durata_mesi + ricalcolo stati ok ($upd nuclei)\n";
}

// HEAVY: dati di scala per test. Da eseguire DOPO seed_light (usa utenti/coefficienti già presenti).
function seed_heavy(PDO $pdo): void
{
    $pastDT = fn(int $d = 180) => date('Y-m-d H:i:s', time() - rand(0, $d * 86400));
    $birth  = fn() => sprintf('%04d-%02d-%02d', rand(1940, 2024), rand(1, 12), rand(1, 28));
    $hash = password_hash('demo1234', PASSWORD_DEFAULT);
    $t0 = microtime(true);
    if (config_get('isee_durata_mesi') === null) config_set('isee_durata_mesi', '12');

    // 1) Utenti extra
    $uRows = [];
    for ($i = 1; $i <= 20; $i++) {
        $ruolo = $i <= 14 ? 'volontario' : 'segreteria';
        $uRows[] = ["op$i", $hash, $ruolo, ucfirst($ruolo) . " $i", 1];
    }
    seed_batch($pdo, 'utenti', ['username','password_hash','ruolo','nome','attivo'], $uRows);
    $opIds  = array_map('intval', $pdo->query("SELECT id FROM utenti WHERE ruolo IN ('volontario','segreteria')")->fetchAll(PDO::FETCH_COLUMN));
    $segIds = array_map('intval', $pdo->query("SELECT id FROM utenti WHERE ruolo IN ('segreteria','sistemista','admin')")->fetchAll(PDO::FETCH_COLUMN));
    $pick = fn(array $a) => $a[array_rand($a)];
    echo "utenti extra ok\n";

    // 2) 6000 nuclei con cognome che inizia per Z (sotto gli 8 demo nell'ordinamento).
    $zPre = ['Za','Ze','Zi','Zo','Zu','Zac','Zen','Zin','Zon','Zun','Zal','Zer','Zam','Zot'];
    $zMid = ['nd','rb','lm','sc','rt','mp','lv','gn','rd','br','cc','ss','nt','rg','ff','ll','nn','pp','str','ldr','sch','gli'];
    $zEnd = ['a','o','i','ini','oni','elli','ozzi','ani','otto','uzzi','asco','erio','ide','ola','ucci','ari','eri','ino','ato','esi','ucco','ardo'];
    $surPool = [];
    while (count($surPool) < 900) $surPool[ucfirst($zPre[array_rand($zPre)]) . $zMid[array_rand($zMid)] . $zEnd[array_rand($zEnd)]] = true;
    $surPool = array_keys($surPool);
    $nomi = ['Marco','Luca','Anna','Maria','Paolo','Elena','Franco','Giulia','Sara','Davide','Chiara','Roberto','Laura','Andrea','Silvia',
             'Alberto','Teresa','Nadia','Enzo','Rita','Ivan','Ornella','Cesare','Miriam','Fabio','Loredana','Gustavo','Ada','Nerio','Lucia',
             'Osvaldo','Bruna','Renzo','Iolanda','Ettore','Gemma','Dario','Vanda','Aldo','Pina','Ugo','Rosa','Tullio','Elsa','Vito','Amelia',
             'Remo','Ines','Dino','Assunta'];

    $used = [];
    $nRows = [];
    for ($i = 1; $i <= 6000; $i++) {
        do { $nm = $nomi[array_rand($nomi)]; $cg = $surPool[array_rand($surPool)]; $key = "$nm|$cg"; } while (isset($used[$key]));
        $used[$key] = true;
        $nd = [];
        for ($k = 0, $kn = rand(1, 5); $k < $kn; $k++) $nd[] = $birth();
        $r = rand(1, 100);
        if ($r <= 75)      $iseeData = date('Y-m-d', strtotime('-' . rand(1, 11) . ' months'));   // valido
        elseif ($r <= 87)  $iseeData = date('Y-m-d', strtotime('-' . rand(14, 30) . ' months'));  // scaduto
        else               $iseeData = null;                                                      // assente
        $manuale = rand(1, 50) === 1;
        $nRows[] = [
            'Z' . sprintf('%05d', $i), $nm, $cg,
            '+3934' . sprintf('%07d', $i), $iseeData, json_encode($nd),
            'sospeso',
            $manuale ? 1 : 0, $manuale ? 'Sospeso manualmente' : null,
        ];
    }
    seed_batch($pdo, 'nuclei', ['id_tessera','nome','cognome','telefono','isee_data','date_nascita','stato','sospeso_manuale','sospeso_motivo'], $nRows);
    echo "nuclei Z ok (6000)\n";

    // 2b) PDF ISEE per i nuclei Z con data ISEE
    $zPdf = $pdo->query("SELECT id,cognome,nome,id_tessera FROM nuclei WHERE id_tessera LIKE 'Z%' AND isee_data IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($zPdf as $n) isee_genera_dummy((int)$n['id'], $n['cognome'], $n['nome'], $n['id_tessera']);
    echo 'PDF ISEE generati: ' . count($zPdf) . "\n";

    // 2c) Applica la regola: stato effettivo = attivo <=> ISEE presente e non scaduto
    $upd = isee_ricalcola_tutti();
    echo "stati ricalcolati ($upd nuclei)\n";

    $activeIds  = array_map('intval', $pdo->query("SELECT id FROM nuclei WHERE stato='attivo'")->fetchAll(PDO::FETCH_COLUMN));
    $activeInfo = $pdo->query("SELECT cognome,nome,telefono FROM nuclei WHERE stato='attivo' AND telefono<>'' ORDER BY cognome,nome LIMIT 4000")->fetchAll(PDO::FETCH_ASSOC);
    echo 'attivi (post-regola): ' . count($activeIds) . "\n";

    // 3) Carichi + Liste + Assegnazioni + Consegne + Log (assegnatari = attivi)
    $prodotti = ['Pomodori','Arance','Mele','Patate','Zucchine','Carote','Pere','Finocchi','Cavolfiori','Melanzane'];
    $op = ['Valle Verde','Cooperativa Sole','OP Meridione','Agri Nord','Campo Aperto'];
    $nListe = 60; $totAsg = 0; $totCons = 0;
    for ($l = 1; $l <= $nListe; $l++) {
        $pallet = rand(8, 30); $cpp = rand(30, 60); $peso = rand(4, 8);
        $totCass = $pallet * $cpp;
        $ubTipo = rand(0, 1) ? 'mezza_cassetta' : 'cassetta';
        $ubKg = $ubTipo === 'mezza_cassetta' ? $peso / 2 : $peso;
        $totUB = $ubTipo === 'mezza_cassetta' ? $totCass * 2 : $totCass;
        $ric = $pastDT(150); $seg = $pick($segIds);

        $pdo->prepare("INSERT INTO carichi (id_op,prodotto,pallet,cassette_per_pallet,peso_medio_cassetta_kg,frazionabile,granularita_minima,totale_cassette,totale_kg,ub_tipo,ub_kg,totale_ub,stato,ricevuto_at,confermato_at,confermato_da) VALUES (?,?,?,?,?,1,'mezza_cassetta',?,?,?,?,?,'confermato',?,?,?)")
            ->execute([$pick($op), $pick($prodotti), $pallet, $cpp, $peso, $totCass, $totCass * $peso, $ubTipo, $ubKg, $totUB, $ric, $ric, $seg]);
        $cid = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO liste (carico_id,tipo,stato,totale_ub,generata_at,generata_da) VALUES (?, 'ordinaria','bloccata',?,?,?)")->execute([$cid, $totUB, $ric, $seg]);
        $lid = (int)$pdo->lastInsertId();

        shuffle($activeIds);
        $sample = array_slice($activeIds, 0, rand(800, 2200));
        $asg = [];
        foreach ($sample as $nid) { $q = rand(1, 6); $asg[] = [$lid, $nid, rand(10, 60) / 10, $q, round($q * $ubKg, 3)]; }
        seed_batch($pdo, 'assegnazioni', ['lista_id','nucleo_id','coefficiente','quota_ub','kg_equivalente'], $asg);
        $totAsg += count($asg);

        $asgIds = $pdo->query("SELECT id,quota_ub FROM assegnazioni WHERE lista_id=$lid")->fetchAll(PDO::FETCH_ASSOC);
        $cons = [];
        foreach ($asgIds as $a) {
            $cons[] = [(int)$a['id'], 'da_consegnare', null, null, $ric];
            if (rand(1, 10) <= 6) $cons[] = [(int)$a['id'], 'consegnata', (int)$a['quota_ub'], $pick($opIds), $pastDT(140)];
        }
        seed_batch($pdo, 'consegne', ['assegnazione_id','esito','quantita_consegnata_ub','operatore_id','ts'], $cons);
        $totCons += count($cons);

        $pdo->prepare("INSERT INTO log_ripartizioni (lista_id,autore_id,ts,payload) VALUES (?,?,?,?)")
            ->execute([$lid, $seg, $ric, json_encode(['totale_ub' => $totUB, 'ub_tipo' => $ubTipo, 'nuclei_serviti' => count($asg)])]);
        if ($l % 20 === 0) echo "  liste $l/$nListe (asg $totAsg, consegne $totCons)\n";
    }
    echo "carichi/liste/assegnazioni/consegne/log ok\n";

    // 4) Storico broadcast (snapshot destinatari = attivi)
    $brRows = [];
    for ($b = 1; $b <= 50; $b++) {
        $cut = array_slice($activeInfo, 0, rand(400, 3000));
        $tipo = rand(0, 1) ? 'ordinaria' : 'residuale';
        $brRows[] = [$tipo, null, "Broadcast $tipo #$b: distribuzione presso la sede.", json_encode($cut, JSON_UNESCAPED_UNICODE), count($cut), $pick($segIds), $pastDT(120)];
    }
    seed_batch($pdo, 'broadcast', ['tipo','lista_id','testo','destinatari','destinatari_count','inviato_da','inviato_at'], $brRows, 20);
    echo "broadcast storico ok (50)\n";

    printf("FATTO in %.1fs\n", microtime(true) - $t0);
}
