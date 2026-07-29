<?php
declare(strict_types=1);
$user = require_role('segreteria', 'admin', 'sistemista');
$canConfirm = in_array($user['ruolo'], ['segreteria', 'sistemista'], true);

$carichi = q("SELECT c.*, l.id AS lista_id,
                (SELECT COUNT(*) FROM assegnazioni a WHERE a.lista_id = l.id AND a.quota_ub > 0) AS coperti
              FROM carichi c
              LEFT JOIN liste l ON l.carico_id = c.id AND l.stato='bloccata'
              ORDER BY c.id DESC");

layout_head('Carichi', $user);
?>
<h1 class="h4 mb-3">Carichi ricevuti</h1>
<?php if ($canConfirm): ?><p class="text-muted small">Le righe <span class="badge bg-warning text-dark">in attesa</span> sono cliccabili: portano alla scelta dell'Unità Base.</p><?php endif; ?>
<div class="table-responsive">
<table class="table table-striped align-middle">
  <thead><tr>
    <th>#</th><th>OP</th><th>Prodotto</th><th>Cassette</th><th>Pezzi/cass.</th><th>kg</th><th>Stato</th><th>UB</th><th>Nuclei coperti</th><th></th>
  </tr></thead>
  <tbody>
  <?php foreach ($carichi as $c): $previstoClick = $c['stato']==='previsto' && $canConfirm; ?>
    <tr <?= $previstoClick ? 'class="carico-click" data-href="/?p=carico&id='.(int)$c['id'].'" style="cursor:pointer"' : '' ?>>
      <td><?= (int)$c['id'] ?></td>
      <td><?= e($c['id_op']) ?></td>
      <td><?= e($c['prodotto']) ?></td>
      <td><?= (int)$c['totale_cassette'] ?></td>
      <td><?= $c['pezzi_per_cassetta'] ? (int)$c['pezzi_per_cassetta'] : '—' ?></td>
      <td><?= e(rtrim(rtrim($c['totale_kg'], '0'), '.')) ?></td>
      <td>
        <?php if ($c['stato']==='previsto'): ?><span class="badge bg-warning text-dark">in attesa</span>
        <?php else: ?><span class="badge bg-success">confermato</span><?php endif; ?>
      </td>
      <td><?= $c['ub_tipo'] ? e(str_replace('_',' ',$c['ub_tipo'])).' · '.(int)$c['totale_ub'].' UB' : '—' ?></td>
      <td><?= $c['lista_id'] ? (int)$c['coperti'] : '—' ?></td>
      <td class="text-end">
        <?php if ($previstoClick): ?>
          <a class="btn btn-sm btn-primary" href="/?p=carico&id=<?= (int)$c['id'] ?>">Scegli UB</a>
        <?php elseif ($c['lista_id']): ?>
          <a class="btn btn-sm btn-outline-secondary" href="/?p=lista&id=<?= (int)$c['lista_id'] ?>">Vedi lista</a>
        <?php elseif ($c['stato']==='confermato' && $canConfirm): ?>
          <a class="btn btn-sm btn-outline-primary" href="/?p=carico&id=<?= (int)$c['id'] ?>">Genera lista</a>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$carichi): ?><tr><td colspan="10" class="text-muted">Nessun carico. Usa <a href="/?p=agea">Simula AGEA</a>.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<script>
document.querySelectorAll('.carico-click').forEach(r =>
  r.addEventListener('click', e => { if (!e.target.closest('a')) location.href = r.dataset.href; })
);
</script>
<?php layout_foot();
