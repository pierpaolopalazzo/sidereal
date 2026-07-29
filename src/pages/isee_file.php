<?php
declare(strict_types=1);
// Serve il PDF ISEE dallo storage FUORI webroot, solo a ruoli autorizzati.
// La presenza è derivata dal filesystem (nucleo_<id>.pdf), non da un campo SQL.
$user = require_role('segreteria', 'admin');

$id = (int)($_GET['id'] ?? 0);
$path = isee_path($id); // percorso deterministico per id: nessun input di percorso dall'utente
if (!isee_presente($id)) { http_response_code(404); echo 'File non trovato'; exit; }

$scarica = !empty($_GET['dl']);
header('Content-Type: application/pdf');
header('Content-Disposition: ' . ($scarica ? 'attachment' : 'inline') . '; filename="isee_nucleo_' . $id . '.pdf"');
header('Content-Length: ' . filesize($path));
readfile($path);
