<?php
declare(strict_types=1);
$user = require_role('segreteria', 'admin');

// Payload d'esempio (dal documento di progetto)
$demo = [
    'id_op' => 'Valle Verde', 'prodotto' => 'Pomodori',
    'pallet' => 24, 'cassette_per_pallet' => 48, 'peso_medio_cassetta_kg' => 6,
    'pezzi_per_cassetta' => 30, 'frazionabile' => 1, 'granularita_minima' => 'mezza_cassetta',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Il simulatore "spedisce" la partenza merce: ingestione diretta (stesso codice del webhook).
    $res = agea_ingest($_POST);
    if ($res['ok']) {
        flash('Carico ricevuto dal webhook AGEA (id #' . $res['carico_id'] . '). Ora confermalo nei Carichi.', 'success');
        redirect('/?p=carichi');
    }
    flash($res['errore'], 'danger');
    redirect('/?p=agea');
}

layout_head('Simula AGEA', $user);
?>
<h1 class="h4 mb-2">Pannello AGEA finto <span class="badge bg-warning text-dark">simulatore TRL-4</span></h1>
<p class="text-muted">Simula la comunicazione di partenza merce. In produzione questo payload arriva dalla piattaforma AGEA sul webhook <code>/api/agea.php</code>; qui lo generi a mano.</p>

<form method="post" action="/?p=agea" class="row g-3" style="max-width:640px">
  <div class="col-md-6"><label class="form-label">Organizzazione Produttori</label>
    <input class="form-control" name="id_op" value="<?= e($demo['id_op']) ?>" required></div>
  <div class="col-md-6"><label class="form-label">Prodotto</label>
    <input class="form-control" name="prodotto" value="<?= e($demo['prodotto']) ?>" required></div>
  <div class="col-md-4"><label class="form-label">Pallet</label>
    <input class="form-control" type="number" name="pallet" value="<?= e($demo['pallet']) ?>" min="1" required></div>
  <div class="col-md-4"><label class="form-label">Cassette / pallet</label>
    <input class="form-control" type="number" name="cassette_per_pallet" value="<?= e($demo['cassette_per_pallet']) ?>" min="1" required></div>
  <div class="col-md-4"><label class="form-label">Peso medio cassetta (kg)</label>
    <input class="form-control" type="number" step="0.1" name="peso_medio_cassetta_kg" value="<?= e($demo['peso_medio_cassetta_kg']) ?>" min="0.1" required></div>
  <div class="col-md-3"><label class="form-label">Pezzi / cassetta</label>
    <input class="form-control" type="number" name="pezzi_per_cassetta" min="1" value="<?= e($demo['pezzi_per_cassetta']) ?>" placeholder="(es. 30)"></div>
  <div class="col-md-3"><label class="form-label">Confezione primaria</label>
    <input class="form-control" name="confezione_primaria" placeholder="(nessuna)"></div>
  <div class="col-md-6"><label class="form-label">Granularità minima</label>
    <select class="form-select" name="granularita_minima">
      <option value="cassetta">cassetta</option>
      <option value="mezza_cassetta" selected>mezza cassetta</option>
      <option value="quarto_cassetta">quarto di cassetta</option>
      <option value="pezzo">pezzo</option>
    </select></div>
  <div class="col-12 form-check ms-2">
    <input class="form-check-input" type="checkbox" name="frazionabile" value="1" checked id="fz">
    <label class="form-check-label" for="fz">Frazionabile</label></div>
  <div class="col-12"><button class="btn btn-warning">🚚 Spedisci carico ad AGEA → webhook</button></div>
</form>
<?php layout_foot();
