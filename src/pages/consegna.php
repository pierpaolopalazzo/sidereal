<?php
declare(strict_types=1);
$user = require_role('volontario');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('/?p=volontario');

$asgId = (int)($_POST['assegnazione_id'] ?? 0);
$esito = $_POST['esito'] ?? '';

$valid = ['da_consegnare','consegnata','non_ritirata','annullata'];
$a = q1('SELECT id, quota_ub FROM assegnazioni WHERE id = ?', [$asgId]);
if (!$a || !in_array($esito, $valid, true)) { flash('Dato non valido.', 'danger'); redirect('/?p=volontario'); }

// APPEND ONLY: ogni registrazione è un nuovo evento, non sovrascrive (regola 14 / C11)
$qta = $esito === 'consegnata' ? (int)$a['quota_ub'] : null;
x('INSERT INTO consegne (assegnazione_id, esito, quantita_consegnata_ub, operatore_id)
   VALUES (?,?,?,?)', [$asgId, $esito, $qta, $user['id']]);

flash('Registrato.', 'success');
redirect('/?p=volontario');
