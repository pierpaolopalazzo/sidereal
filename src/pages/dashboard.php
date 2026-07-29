<?php
declare(strict_types=1);
$user = require_login();
$role = $user['ruolo'];

function sid_stat(int $num, string $label, string $cls = ''): void { ?>
  <div class="col-6 col-md-3"><div class="card text-center h-100"><div class="card-body">
    <div class="display-6 <?= $cls ?>"><?= $num ?></div><div class="text-muted small"><?= e($label) ?></div>
  </div></div></div>
<?php }
function sid_azioni(string $ruolo): void {
    foreach (nav_links($ruolo) as $p => $label) {
        if ($p === 'dashboard') continue;
        echo '<a class="btn btn-outline-primary" href="/?p=' . e($p) . '">' . e($label) . '</a> ';
    }
}

layout_head('Cruscotto', $user);
?>
<h1 class="h4 mb-4">Ciao <?= e($user['nome']) ?> <span class="badge bg-secondary"><?= e(ruolo_label($role)) ?></span></h1>

<?php
// ============ VOLONTARIO: solo "c'è una distribuzione oggi?" ============
if ($role === 'volontario'):
    $lista = q1("SELECT l.id, c.prodotto FROM liste l JOIN carichi c ON c.id = l.carico_id
                 WHERE l.stato='bloccata' ORDER BY l.id DESC LIMIT 1");
    if ($lista): ?>
      <div class="card border-success" style="max-width:560px"><div class="card-body text-center py-5">
        <div class="display-6 mb-2">📦 Distribuzione di oggi</div>
        <p class="lead mb-4"><?= e($lista['prodotto']) ?></p>
        <a class="btn btn-lg btn-success" href="/?p=volontario">Vai alla Lista Odierna</a>
      </div></div>
    <?php else: ?>
      <div class="card" style="max-width:560px"><div class="card-body text-center py-5 text-muted">
        <div class="h4">Nessuna distribuzione in corso</div>
        <p class="mb-0">Quando ci sarà un carico da consegnare, comparirà qui.</p>
      </div></div>
    <?php endif; ?>

<?php
// ============ SEGRETERIA: operatività quotidiana ============
elseif ($role === 'segreteria'):
    $attivi   = (int)(q1("SELECT COUNT(*) n FROM nuclei WHERE stato='attivo'")['n'] ?? 0);
    $avd      = ub_aventi_diritto();
    $previsti = (int)(q1("SELECT COUNT(*) n FROM carichi WHERE stato='previsto'")['n'] ?? 0);
    $scaduti  = (int)(q1("SELECT COUNT(*) n FROM nuclei WHERE sospeso_motivo='ISEE scaduto'")['n'] ?? 0);
?>
  <div class="row g-3 mb-4">
    <?php sid_stat($attivi, 'Nuclei attivi', 'text-success');
          sid_stat($avd, 'UB aventi diritto', 'text-primary');
          sid_stat($previsti, 'Carichi in attesa', $previsti ? 'text-warning' : '');
          sid_stat($scaduti, 'ISEE scaduti', $scaduti ? 'text-warning' : ''); ?>
  </div>
  <?php if ($previsti): ?><div class="alert alert-warning">Ci sono <b><?= $previsti ?></b> carichi da confermare. <a href="/?p=carichi">Vai ai Carichi</a>.</div><?php endif; ?>
  <div class="d-flex flex-wrap gap-2"><?php sid_azioni($role); ?></div>

<?php
// ============ AMMINISTRATORE ETS: quadro gestionale/rendicontazione ============
elseif ($role === 'admin'):
    $attivi   = (int)(q1("SELECT COUNT(*) n FROM nuclei WHERE stato='attivo'")['n'] ?? 0);
    $avd      = ub_aventi_diritto();
    $scaduti  = (int)(q1("SELECT COUNT(*) n FROM nuclei WHERE sospeso_motivo='ISEE scaduto'")['n'] ?? 0);
    $assenti  = (int)(q1("SELECT COUNT(*) n FROM nuclei WHERE sospeso_motivo='ISEE assente'")['n'] ?? 0);
?>
  <div class="row g-3 mb-4">
    <?php sid_stat($attivi, 'Nuclei attivi', 'text-success');
          sid_stat($avd, 'UB aventi diritto', 'text-primary');
          sid_stat($scaduti, 'ISEE scaduti', $scaduti ? 'text-warning' : '');
          sid_stat($assenti, 'ISEE assenti', $assenti ? 'text-danger' : ''); ?>
  </div>
  <p class="text-muted small">L'obiettivo è coprire le <b><?= $avd ?></b> UB a cui hanno diritto gli attivi (somma dei componenti per fascia), non un dato storico.
     Attivo = ISEE presente e non scaduto — durata e ricalcolo dai <a href="/?p=coefficienti">Parametri</a>.</p>
  <div class="d-flex flex-wrap gap-2"><?php sid_azioni($role); ?></div>

<?php
// ============ SISTEMISTA: quadro tecnico ============
else:
    $utenti = (int)(q1("SELECT COUNT(*) n FROM utenti")['n'] ?? 0);
    $perRuolo = q("SELECT ruolo, COUNT(*) n FROM utenti GROUP BY ruolo");
    $nucleiTot = (int)(q1("SELECT COUNT(*) n FROM nuclei")['n'] ?? 0);
    $asg = (int)(q1("SELECT COUNT(*) n FROM assegnazioni")['n'] ?? 0);
    $cons = (int)(q1("SELECT COUNT(*) n FROM consegne")['n'] ?? 0);
?>
  <div class="row g-3 mb-3">
    <?php sid_stat($utenti, 'Utenti', '');
          sid_stat($nucleiTot, 'Nuclei (tot)', '');
          sid_stat($asg, 'Assegnazioni', 'text-info');
          sid_stat($cons, 'Consegne', 'text-info'); ?>
  </div>
  <div class="row g-3 mb-4">
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
      <div class="small text-muted mb-1">Utenti per ruolo</div>
      <?php foreach ($perRuolo as $r): ?>
        <span class="badge bg-light text-dark me-1"><?= e(ruolo_label($r['ruolo'])) ?>: <?= (int)$r['n'] ?></span>
      <?php endforeach; ?>
    </div></div></div>
    <div class="col-md-6"><div class="card h-100"><div class="card-body small text-muted d-flex align-items-center">
      Manutenzione periodica degli stati ISEE dai <a class="ms-1" href="/?p=coefficienti">&nbsp;Parametri</a> (ricalcolo scaduti).
    </div></div></div>
  </div>
  <div class="d-flex flex-wrap gap-2"><?php sid_azioni($role); ?></div>
<?php endif; ?>
<?php layout_foot();
