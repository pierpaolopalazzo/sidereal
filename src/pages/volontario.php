<?php
declare(strict_types=1);
$user = require_role('volontario');

// La lista bloccata più recente
$l = q1("SELECT l.id, c.ub_tipo, c.prodotto FROM liste l
         JOIN carichi c ON c.id=l.carico_id
         WHERE l.stato='bloccata' ORDER BY l.id DESC LIMIT 1");

layout_head('Lista Odierna', $user);

if (!$l) { echo '<p class="text-muted">Nessuna lista disponibile oggi.</p>'; layout_foot(); return; }

// REGOLA 17: la query seleziona SOLO i campi consentiti al Volontario.
// Nessun accesso a ISEE, date di nascita, coefficiente, stato anagrafico (C3).
// Consegna atomica: registrare "ritirato ma non firmato" è burocrazia inutile → niente flag firma.
$rows = q("SELECT a.id, a.quota_ub, n.nome, n.cognome, n.id_tessera,
             (SELECT esito FROM consegne WHERE assegnazione_id=a.id ORDER BY ts DESC, id DESC LIMIT 1) AS esito
           FROM assegnazioni a JOIN nuclei n ON n.id=a.nucleo_id
           WHERE a.lista_id=? ORDER BY n.cognome, n.nome", [$l['id']]);
$granular = ['cassetta' => 'cassetta intera', 'mezza_cassetta' => 'mezza cassetta',
             'quarto_cassetta' => 'quarto di cassetta', 'pezzo' => 'a pezzo',
             'confezione' => 'a confezione'][$l['ub_tipo']] ?? $l['ub_tipo'];

// Residui = nuclei non ancora serviti (né consegnati né annullati). "Stimati" per il non_ritirata che può tornare.
$ubResidue = 0; $nucResidui = 0;
foreach ($rows as $r) {
    if ($r['esito'] !== 'consegnata' && $r['esito'] !== 'annullata') { $ubResidue += (int)$r['quota_ub']; $nucResidui++; }
}
?>
<h1 class="h4 mb-1">Lista Odierna — <?= e($l['prodotto']) ?></h1>
<p class="text-muted">Consegna in colli fisici. Registra l'esito.</p>

<div class="d-flex gap-3 flex-wrap mb-3">
  <div class="card border-primary flex-fill text-center py-2" style="min-width:180px">
    <div class="display-4 fw-bold text-primary lh-1"><?= (int)$ubResidue ?></div>
    <div class="text-muted">UB residue da distribuire</div>
  </div>
  <div class="card border-primary flex-fill text-center py-2" style="min-width:180px">
    <div class="display-4 fw-bold text-primary lh-1"><?= (int)$nucResidui ?></div>
    <div class="text-muted">nuclei stimati residui</div>
  </div>
</div>

<div class="alert alert-info py-2">📦 Granularità della distribuzione: <b><?= e($granular) ?></b> — è l'unità in cui consegni.</div>

<input type="search" id="q-vol" class="form-control form-control-sm mb-2" style="max-width:280px" placeholder="Cerca per nome o tessera…">

<div class="table-responsive">
<table class="table align-middle" id="tbl-vol">
  <thead><tr>
    <th class="sortable" data-sort="nome" style="cursor:pointer">Nome</th>
    <th class="sortable" data-sort="tessera" style="cursor:pointer">Tessera</th>
    <th>Da consegnare</th>
    <th class="sortable" data-sort="esito" style="width:38%;cursor:pointer">Registra</th>
  </tr></thead>
  <tbody id="vol-body">
  <?php foreach ($rows as $r):
      $colli = sidereal_converti((int)$r['quota_ub'], $l['ub_tipo'], 0)['colli'];
      $done = $r['esito'] === 'consegnata'; ?>
    <tr class="<?= $done ? 'table-success' : '' ?>"
        data-nome="<?= e(mb_strtolower($r['cognome'].' '.$r['nome'])) ?>"
        data-tessera="<?= e(mb_strtolower($r['id_tessera'])) ?>"
        data-esito="<?= e((string)($r['esito'] ?? '')) ?>">
      <td><?= e($r['cognome'].' '.mb_substr($r['nome'],0,1).'.') ?></td>
      <td><?= e($r['id_tessera']) ?></td>
      <td><b><?= e($colli) ?></b></td>
      <td>
        <form method="post" action="/?p=consegna" class="d-flex gap-2 align-items-center">
          <input type="hidden" name="assegnazione_id" value="<?= (int)$r['id'] ?>">
          <select name="esito" class="form-select form-select-sm" style="width:auto">
            <?php foreach (['consegnata'=>'Consegnata','non_ritirata'=>'Non ritirata','da_consegnare'=>'Da consegnare','annullata'=>'Annullata'] as $k=>$v): ?>
              <option value="<?= $k ?>" <?= $r['esito']===$k?'selected':'' ?>><?= $v ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-sm btn-primary">Salva</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<script>
// Sort + search client-side sulle righe già stampate (lista giornaliera piccola, form inline intatti).
const body = document.getElementById('vol-body');
const heads = document.querySelectorAll('#tbl-vol thead th.sortable');
heads.forEach(th => th.dataset.label = th.textContent);
let stSort = 'nome', stDir = 'asc';

function arrows(){
  heads.forEach(th => th.textContent = th.dataset.sort===stSort
    ? th.dataset.label+(stDir==='asc'?' ▲':' ▼') : th.dataset.label);
}
function sortRows(){
  const key = 'data-'+stSort, mul = stDir==='asc' ? 1 : -1;
  [...body.querySelectorAll('tr')]
    .sort((a,b) => mul * a.getAttribute(key).localeCompare(b.getAttribute(key), 'it', {numeric:true}))
    .forEach(tr => body.appendChild(tr));
  arrows();
}
heads.forEach(th => th.addEventListener('click', () => {
  const k = th.dataset.sort;
  if (stSort===k) stDir = stDir==='asc' ? 'desc' : 'asc'; else { stSort=k; stDir='asc'; }
  sortRows();
}));

const q = document.getElementById('q-vol');
q.addEventListener('input', () => {
  const v = q.value.trim().toLowerCase();
  body.querySelectorAll('tr').forEach(tr => {
    const hit = tr.getAttribute('data-nome').includes(v) || tr.getAttribute('data-tessera').includes(v);
    tr.style.display = hit ? '' : 'none';
  });
});

sortRows();
</script>
<?php layout_foot();
