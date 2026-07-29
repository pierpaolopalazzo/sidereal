<?php
declare(strict_types=1);
$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $az = $_POST['az'] ?? 'salva';

    if ($az === 'ricalcola') {
        $n = isee_ricalcola_tutti();
        flash("Stati ISEE ricalcolati su $n nuclei.", 'success');
        redirect('/?p=coefficienti');
    }

    // Salva moltiplicatori
    foreach (($_POST['molt'] ?? []) as $cid => $val) {
        x('UPDATE coefficienti SET moltiplicatore = ? WHERE id = ?', [(float)$val, (int)$cid]);
    }
    // Salva durata ISEE; se cambia, i nuclei vanno ricalcolati (le scadenze si spostano)
    $durata = max(1, (int)($_POST['isee_durata_mesi'] ?? 12));
    $cambio = (int)config_get('isee_durata_mesi', '12') !== $durata;
    config_set('isee_durata_mesi', (string)$durata);
    $msg = 'Configurazione salvata.';
    if ($cambio) { $n = isee_ricalcola_tutti(); $msg .= " Durata ISEE aggiornata: $n nuclei ricalcolati."; }
    ub_aventi_diritto_calcola(); // i moltiplicatori cambiano le UB aventi diritto
    flash($msg, 'success');
    redirect('/?p=coefficienti');
}

$rows = q('SELECT * FROM coefficienti ORDER BY ordine');
$durata = (int)config_get('isee_durata_mesi', '12');
layout_head('Coefficienti', $user);
?>
<h1 class="h4 mb-1">Parametri di calcolo</h1>
<p class="text-muted">Moltiplicatori per fascia d'età e validità dell'ISEE.</p>

<form method="post" action="/?p=coefficienti">
  <h2 class="h6 mt-3">Moltiplicatori per fascia d'età</h2>
  <p class="text-muted small mb-2">Determinano quanta merce riceve ogni nucleo in base alla composizione per età.</p>
  <div class="table-responsive"><table class="table w-auto align-middle">
    <thead><tr><th>Fascia</th><th>Età</th><th>Moltiplicatore</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['etichetta']) ?></td>
        <td><?= (int)$r['eta_min'] ?>–<?= (int)$r['eta_max'] ?> anni</td>
        <td><input class="form-control form-control-sm" style="width:8rem" type="number" step="0.1"
                   name="molt[<?= (int)$r['id'] ?>]" value="<?= e(rtrim(rtrim($r['moltiplicatore'],'0'),'.')) ?>"></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>

  <h2 class="h6 mt-4">Validità ISEE</h2>
  <p class="text-muted small mb-2">Un nucleo è <b>attivo</b> solo con ISEE presente e non scaduto. Oltre questa durata l'ISEE è <b>scaduto</b> e il nucleo passa a <b>sospeso</b>.</p>
  <div class="input-group input-group-sm" style="max-width:280px">
    <span class="input-group-text">Durata ISEE</span>
    <input class="form-control" type="number" min="1" name="isee_durata_mesi" value="<?= $durata ?>">
    <span class="input-group-text">mesi</span>
  </div>

  <button class="btn btn-primary mt-3">Salva</button>
</form>

<hr class="my-4">
<form method="post" action="/?p=coefficienti">
  <input type="hidden" name="az" value="ricalcola">
  <h2 class="h6">Manutenzione</h2>
  <p class="text-muted small mb-2">Ricalcola lo stato attivo/sospeso di tutti i nuclei applicando la regola ISEE (utile ogni giorno per intercettare gli ISEE scaduti).</p>
  <button class="btn btn-outline-secondary btn-sm">Ricalcola stati ISEE ora</button>
</form>
<?php layout_foot();
