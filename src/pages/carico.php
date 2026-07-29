<?php
declare(strict_types=1);
$user = require_role('segreteria');

$id = (int)($_GET['id'] ?? 0);
$c = q1('SELECT * FROM carichi WHERE id = ?', [$id]);
if (!$c) { flash('Carico inesistente.', 'danger'); redirect('/?p=carichi'); }

// POST: conferma carico e scelta Unità Base (ub_opzioni / ub_raccomandata sono nel builder)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($c['stato'] !== 'previsto') { flash('Carico già confermato.', 'warning'); redirect('/?p=carico&id='.$id); }
    $ubTipo = $_POST['ub_tipo'] ?? '';
    $scelta = null;
    foreach (ub_opzioni($c) as $o) if ($o['tipo'] === $ubTipo) { $scelta = $o; break; }
    if (!$scelta) { flash('Unità Base non valida.', 'danger'); redirect('/?p=carico&id='.$id); }

    x('UPDATE carichi SET ub_tipo=?, ub_kg=?, totale_ub=?, stato=\'confermato\', confermato_at=CURRENT_TIMESTAMP, confermato_da=? WHERE id=?',
        [$scelta['tipo'], round($scelta['kg'], 3), $scelta['total'], $user['id'], $id]);
    flash('Carico confermato: ' . $scelta['total'] . ' UB da ' . round($scelta['kg'], 3) . ' kg. Ora genera la lista.', 'success');
    redirect('/?p=carico&id='.$id);
}

$lista = q1("SELECT id FROM liste WHERE carico_id=? AND stato='bloccata'", [$id]);
$attivi = (int)(q1("SELECT COUNT(*) n FROM nuclei WHERE stato='attivo'")['n'] ?? 0);
$avd = ub_aventi_diritto(); // UB a cui hanno diritto gli attivi (somma coefficienti)

layout_head('Carico #'.$id, $user);
?>
<h1 class="h4 mb-3">Carico #<?= $id ?> — <?= e($c['prodotto']) ?> <small class="text-muted">da <?= e($c['id_op']) ?></small></h1>

<table class="table table-sm w-auto">
  <tr><th class="pe-4">Totale cassette</th><td><?= (int)$c['totale_cassette'] ?></td></tr>
  <tr><th>Peso medio cassetta</th><td><?= e($c['peso_medio_cassetta_kg']) ?> kg</td></tr>
  <tr><th>Totale kg</th><td><b><?= e(rtrim(rtrim($c['totale_kg'],'0'),'.')) ?> kg</b></td></tr>
  <?php if ($c['pezzi_per_cassetta']): ?><tr><th>Pezzi / cassetta</th><td><?= (int)$c['pezzi_per_cassetta'] ?></td></tr><?php endif; ?>
  <tr><th>Frazionabile</th><td><?= $c['frazionabile'] ? 'sì' : 'no' ?></td></tr>
</table>

<?php if ($c['stato'] === 'previsto'):
    $opts = ub_opzioni($c);
    $rec  = ub_raccomandata($opts, $avd);
?>
  <div class="card" style="max-width:660px"><div class="card-body">
    <h2 class="h6">Scegli l'Unità Base (UB)</h2>
    <p class="text-muted small">Obiettivo: coprire le <b><?= $avd ?></b> UB a cui hanno diritto i <b><?= $attivi ?></b> nuclei attivi
       (somma dei componenti per fascia), con la UB <b>più grossa</b> che le copra (eccesso minimo). La consigliata è preselezionata.</p>
    <form method="post" action="/?p=carico&id=<?= $id ?>">
      <?php foreach ($opts as $i => $o):
          $copre = $o['total'] >= $avd;
          $isRec = $o['tipo'] === $rec; ?>
        <div class="form-check py-1">
          <input class="form-check-input" type="radio" name="ub_tipo" value="<?= e($o['tipo']) ?>" id="ub<?= $i ?>" <?= $isRec ? 'checked' : '' ?>>
          <label class="form-check-label" for="ub<?= $i ?>">
            <b>1 UB = <?= e($o['label']) ?></b>
            — <?= (int)$o['total'] ?> UB · <?= e(round($o['kg'], 3)) ?> kg/UB
            <?php if ($o['tipo'] === 'confezione'): ?>
              <span class="text-muted small">(preconfezionato)</span>
            <?php elseif ($copre): ?>
              <span class="badge bg-success">copre gli aventi diritto · +<?= (int)$o['total'] - $avd ?></span>
            <?php else: ?>
              <span class="badge bg-danger">mancano <?= $avd - (int)$o['total'] ?> UB</span>
            <?php endif; ?>
            <?php if ($isRec): ?><span class="badge bg-primary">★ consigliata</span><?php endif; ?>
          </label>
        </div>
      <?php endforeach; ?>
      <button class="btn btn-primary mt-3">Conferma carico e UB</button>
    </form>
  </div></div>
<?php else: ?>
  <p><span class="badge bg-success">confermato</span> — UB: <b><?= e(str_replace('_',' ',$c['ub_tipo'])) ?></b>,
     totale <b><?= (int)$c['totale_ub'] ?> UB</b> da <?= e($c['ub_kg']) ?> kg
     <?php if ($c['totale_ub'] >= $avd): ?><span class="badge bg-success">copre gli aventi diritto (<?= $avd ?>)</span>
     <?php elseif ($c['totale_ub'] >= $attivi): ?><span class="badge bg-warning text-dark">copre i <?= $attivi ?> attivi (1 UB ciascuno) ma non tutti gli aventi diritto</span>
     <?php else: ?><span class="badge bg-danger"><?= $attivi - (int)$c['totale_ub'] ?> nuclei scoperti</span><?php endif; ?></p>
  <?php if ($lista): ?>
    <a class="btn btn-outline-secondary" href="/?p=lista&id=<?= (int)$lista['id'] ?>">Vedi Lista Odierna</a>
  <?php else: ?>
    <form method="post" action="/?p=genera_lista">
      <input type="hidden" name="carico_id" value="<?= $id ?>">
      <button class="btn btn-success">⚙️ Genera Lista Odierna (esegui il Builder)</button>
    </form>
  <?php endif; ?>
<?php endif; ?>
<?php layout_foot();
