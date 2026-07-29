<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

// Whitelist delle pagine (niente include da input libero).
$routes = [
    'login'        => 'login.php',
    'logout'       => 'logout.php',
    'dashboard'    => 'dashboard.php',
    'nuclei'       => 'nuclei.php',
    'agea'         => 'agea_sim.php',       // Pannello AGEA finto (Segreteria)
    'carichi'      => 'carichi.php',        // elenco carichi + conferma UB
    'carico'       => 'carico.php',         // dettaglio/conferma singolo carico
    'genera_lista' => 'genera_lista.php',   // esegue il Builder
    'lista'        => 'lista.php',          // Lista Odierna (Segreteria/Admin)
    'volontario'   => 'volontario.php',     // vista Volontario in colli
    'consegna'     => 'consegna.php',       // POST registrazione consegna
    'log'          => 'log_export.php',     // export log ripartizione (C5)
    'coefficienti' => 'coefficienti.php',   // config moltiplicatori (Admin)
    'utenti'       => 'utenti.php',         // gestione utenti (Sistemista/Admin)
    'settings'     => 'settings.php',        // connessione DB (solo Sistemista)
    'install'      => 'install.php',        // installazione/ripristino dati demo (solo Sistemista)
    'isee'         => 'isee_file.php',      // download PDF ISEE autenticato (fuori webroot)
    'export_nuclei'=> 'nuclei_export.php',  // export Excel anagrafica nuclei
    'import_nuclei'=> 'nuclei_import.php',  // import Excel anagrafica nuclei
    'nuclei_search'=> 'nuclei_search.php',  // lista nuclei lato server (JSON)
    'nucleo_json'  => 'nucleo_json.php',    // singolo nucleo (JSON) per click-to-edit
    'nuclei_index' => 'nuclei_index.php',   // indice pagine con estremi cognome-nome (JSON)
    'broadcast'    => 'broadcast.php',      // Modulo D — broadcast WhatsApp (Segreteria)
    'broadcast_dest'=> 'broadcast_dest.php', // export Excel destinatari di un broadcast
];

$p = $_GET['p'] ?? 'dashboard';
$file = $routes[$p] ?? null;
if ($file === null) { http_response_code(404); echo 'Pagina non trovata'; exit; }

require APP_ROOT . '/src/pages/' . $file;
