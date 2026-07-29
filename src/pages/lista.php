<?php
declare(strict_types=1);
$user = require_role('segreteria', 'admin');

$id = (int)($_GET['id'] ?? 0);
$l = q1('SELECT l.*, c.prodotto, c.ub_tipo, c.ub_kg, c.id_op
         FROM liste l JOIN carichi c ON c.id = l.carico_id WHERE l.id = ?', [$id]);
if (!$l) { flash('Lista inesistente.', 'danger'); redirect('/?p=carichi'); }

// Assegnazioni con dati nucleo (vista completa: qui Segreteria/Admin possono vedere tutto)
$rows = q("SELECT a.*, n.nome, n.cognome, n.id_tessera, n.telefono
           FROM assegnazioni a JOIN nuclei n ON n.id = a.nucleo_id
           WHERE a.lista_id = ? ORDER BY n.cognome, n.nome", [$id]);

// Anteprima messaggio broadcast (Modulo D) — definizione UB comune a tutti
$ubDesc = ['cassetta' => 'una cassetta', 'mezza_cassetta' => 'mezza cassetta',
           'quarto_cassetta' => 'un quarto di cassetta', 'pezzo' => 'un pezzo',
           'confezione' => 'una confezione'][$l['ub_tipo']] ?? $l['ub_tipo'];
$broadcast = "Nuovo arrivo: {$l['prodotto']}. Distribuzione oggi presso la sede dalle 10:00 alle 13:00. "
    . "Per questa distribuzione, 1 Unità Base corrisponde a $ubDesc da circa " . rtrim(rtrim($l['ub_kg'],'0'),'.') . " kg. "
    . "Si ricorda di presentarsi con un documento d'identità in corso di validità.";

layout_head('Lista Odierna #'.$id, $user);
?>
<div class="d-flex justify-content-between align-items-start">
  <h1 class="h4">Lista di Distribuzione Odierna #<?= $id ?>
    <span class="badge bg-<?= $l['stato']==='bloccata'?'success':'secondary' ?>"><?= e($l['stato']) ?></span></h1>
  <a class="btn btn-sm btn-outline-secondary" href="/?p=log&lista=<?= $id ?>">Export log (C5)</a>
</div>
<p class="text-muted"><?= e($l['prodotto']) ?> da <?= e($l['id_op']) ?> · <?= (int)$l['totale_ub'] ?> UB totali · lista <b>immutabile</b></p>

<div class="card mb-4 border-success" style="max-width:680px">
  <div class="card-header bg-success text-white">📱 Broadcast WhatsApp (anteprima)</div>
  <div class="card-body"><em><?= e($broadcast) ?></em></div>
</div>

<div class="table-responsive">
<table class="table table-striped align-middle">
  <thead><tr><th>Nucleo</th><th>Tessera</th><th>Coeff.</th><th>Quota</th><th>Colli</th><th>kg</th></tr></thead>
  <tbody>
  <?php $tUB=0;$tKg=0; foreach ($rows as $r):
      $conv = sidereal_converti((int)$r['quota_ub'], $l['ub_tipo'], (float)$l['ub_kg']);
      $tUB += (int)$r['quota_ub']; $tKg += $conv['kg']; ?>
    <tr>
      <td><?= e($r['cognome'].' '.$r['nome']) ?></td>
      <td><?= e($r['id_tessera']) ?></td>
      <td><?= e(rtrim(rtrim($r['coefficiente'],'0'),'.')) ?></td>
      <td><?= (int)$r['quota_ub'] ?> UB</td>
      <td><b><?= e($conv['colli']) ?></b></td>
      <td><?= e($conv['kg']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr class="table-light"><th colspan="3">Totale</th><th><?= $tUB ?> UB</th><th></th><th><?= e(round($tKg,3)) ?> kg</th></tr></tfoot>
</table>
</div>
<p class="small text-muted">Doppia contabilità: <?= $tUB ?> UB assegnate su <?= (int)$l['totale_ub'] ?> disponibili · equivalente <?= e(round($tKg,3)) ?> kg.</p>
<?php layout_foot();
