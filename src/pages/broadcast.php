<?php
declare(strict_types=1);
// Modulo D — gestione broadcast WhatsApp. Solo Segreteria (e Sistemista via superuser).
$user = require_role('segreteria');

const BCAST_ESAUR = "⚠️ Quantità limitate: distribuzione fino a esaurimento, in ordine di arrivo (first come, first served).";

function bcast_ub_desc(string $t): string
{
    return ['cassetta' => 'una cassetta', 'mezza_cassetta' => 'mezza cassetta',
            'quarto_cassetta' => 'un quarto di cassetta', 'pezzo' => 'un pezzo',
            'confezione' => 'una confezione'][$t] ?? $t;
}
function bcast_ordinaria(string $prodotto, string $ubTipo, $ubKg): string
{
    return "Nuovo arrivo: $prodotto. Distribuzione oggi presso la sede dalle 10:00 alle 13:00. "
        . "Per questa distribuzione, 1 Unità Base corrisponde a " . bcast_ub_desc($ubTipo)
        . " da circa " . rtrim(rtrim((string)$ubKg, '0'), '.') . " kg. "
        . "Si ricorda di presentarsi con un documento d'identità in corso di validità.";
}
function bcast_residuale(string $prodotto, int $ub): string
{
    return "Distribuzione residuale: sono disponibili $ub Unità Base di $prodotto presso la sede, "
        . "dalle 15:00 alle 17:00, fino a esaurimento. È prevista 1 Unità Base per ogni famiglia registrata. "
        . "Si ricorda di presentarsi con un documento d'identità in corso di validità.";
}
/** Destinatari con numero: ordinaria = assegnatari della lista; residuale = tutti gli Attivi. */
function bcast_destinatari(string $tipo, ?int $listaId): array
{
    if ($tipo === 'ordinaria' && $listaId) {
        return q("SELECT n.cognome, n.nome, n.telefono FROM assegnazioni a JOIN nuclei n ON n.id = a.nucleo_id
                  WHERE a.lista_id = ? AND n.telefono IS NOT NULL AND n.telefono <> ''
                  ORDER BY n.cognome, n.nome", [$listaId]);
    }
    return q("SELECT cognome, nome, telefono FROM nuclei
              WHERE stato = 'attivo' AND telefono IS NOT NULL AND telefono <> '' ORDER BY cognome, nome");
}

// Invio (simulato): registra il broadcast, nessuna API reale nel TRL-4
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['az'] ?? '') === 'send') {
    $tipo    = ($_POST['tipo'] ?? '') === 'residuale' ? 'residuale' : 'ordinaria';
    $listaId = (int)($_POST['lista_id'] ?? 0) ?: null;
    $testo   = trim($_POST['testo'] ?? '');
    if ($testo === '') { flash('Il messaggio è vuoto.', 'danger'); redirect('/?p=broadcast'); }
    // Avviso "a esaurimento / ordine di arrivo" quando le assegnazioni sono insufficienti
    if (!empty($_POST['esaurimento']) && mb_strpos($testo, 'esaurimento') === false) {
        $testo .= "\n\n" . BCAST_ESAUR;
    }
    $dest = bcast_destinatari($tipo, $tipo === 'ordinaria' ? $listaId : null);
    if (!$dest) { flash('Nessun destinatario con numero di telefono.', 'warning'); redirect('/?p=broadcast'); }
    x('INSERT INTO broadcast (tipo, lista_id, testo, destinatari, destinatari_count, inviato_da) VALUES (?,?,?,?,?,?)',
        [$tipo, $listaId, $testo, json_encode($dest, JSON_UNESCAPED_UNICODE), count($dest), $user['id']]);
    flash('Broadcast inviato a ' . count($dest) . ' destinatari (simulazione WhatsApp).', 'success');
    redirect('/?p=broadcast');
}

// Stato compose
$tipo  = ($_GET['tipo'] ?? 'ordinaria') === 'residuale' ? 'residuale' : 'ordinaria';
$liste = q("SELECT l.id, l.generata_at, l.totale_ub, c.prodotto, c.ub_tipo, c.ub_kg
            FROM liste l JOIN carichi c ON c.id = l.carico_id WHERE l.stato = 'bloccata' ORDER BY l.id DESC");
$listaId  = (int)($_GET['lista'] ?? ($liste[0]['id'] ?? 0));
$listaSel = null;
foreach ($liste as $L) if ((int)$L['id'] === $listaId) { $listaSel = $L; break; }

if ($tipo === 'ordinaria' && $listaSel) {
    $msg = bcast_ordinaria($listaSel['prodotto'], $listaSel['ub_tipo'], $listaSel['ub_kg']);
} elseif ($tipo === 'residuale') {
    $msg = bcast_residuale($listaSel['prodotto'] ?? '—', 12);
} else {
    $msg = '';
}
$dest = bcast_destinatari($tipo, $tipo === 'ordinaria' ? $listaId : null);

// Copertura: la lista basta a coprire le UB aventi diritto? Se no -> avviso "a esaurimento" consigliato.
$avd = ub_aventi_diritto();
$copertura = $listaSel ? (int)($listaSel['totale_ub'] ?? 0) : 0;
$scarso = $tipo === 'residuale' ? true : ($listaSel !== null && $copertura < $avd);

$storico = q("SELECT b.*, u.nome AS autore FROM broadcast b JOIN utenti u ON u.id = b.inviato_da
              ORDER BY b.id DESC LIMIT 20");

layout_head('Broadcast', $user);
?>
<h1 class="h4 mb-3">Broadcast WhatsApp</h1>

<div class="alert alert-warning">
  <b>Nota operativa.</b> L'invio non avviene con messaggi individuali ma tramite <b>liste broadcast di WhatsApp</b>
  (meno costi e nessun problema di policy). Questo richiede però di tenere <b>sincronizzata</b> la lista qui sotto
  con la lista broadcast dentro WhatsApp: chi entra/esce dallo stato "attivo" va aggiunto/rimosso anche là.
  Le API WhatsApp che automatizzano questa sincronizzazione hanno un costo; nel prototipo l'invio è <b>simulato</b>.
  I destinatari sono solo i nuclei <b>attivi</b> (quindi con ISEE presente e non scaduto).
</div>

<div class="row g-4">
<div class="col-lg-7">
  <!-- Scelta tipo/lista (ricarica per aggiornare messaggio e destinatari) -->
  <form method="get" class="row g-2 mb-3" id="cfg">
    <input type="hidden" name="p" value="broadcast">
    <div class="col-sm-5">
      <label class="form-label small mb-0">Tipo</label>
      <select class="form-select form-select-sm" name="tipo" onchange="document.getElementById('cfg').submit()">
        <option value="ordinaria" <?= $tipo==='ordinaria'?'selected':'' ?>>Distribuzione ordinaria</option>
        <option value="residuale" <?= $tipo==='residuale'?'selected':'' ?>>Distribuzione residuale</option>
      </select>
    </div>
    <div class="col-sm-7">
      <label class="form-label small mb-0"><?= $tipo==='ordinaria' ? 'Lista Odierna' : 'Prodotto (da lista)' ?></label>
      <select class="form-select form-select-sm" name="lista" onchange="document.getElementById('cfg').submit()" <?= $liste?'':'disabled' ?>>
        <?php foreach ($liste as $L): ?>
          <option value="<?= (int)$L['id'] ?>" <?= (int)$L['id']===$listaId?'selected':'' ?>>
            #<?= (int)$L['id'] ?> · <?= e($L['prodotto']) ?> · <?= e(substr($L['generata_at'],0,10)) ?>
          </option>
        <?php endforeach; ?>
        <?php if (!$liste): ?><option>— nessuna lista generata —</option><?php endif; ?>
      </select>
    </div>
  </form>

  <form method="post" action="/?p=broadcast">
    <input type="hidden" name="az" value="send">
    <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
    <input type="hidden" name="lista_id" value="<?= $listaId ?>">
    <label class="form-label small mb-0">Messaggio</label>
    <textarea class="form-control" name="testo" rows="5"><?= e($msg) ?></textarea>
    <?php if ($listaSel): ?>
      <div class="form-text">Questa lista mette a disposizione <b><?= $copertura ?></b> UB su <b><?= $avd ?></b> aventi diritto<?= $scarso ? ' — <span class="text-danger">insufficienti per tutti</span>' : ' — sufficienti' ?>.</div>
    <?php endif; ?>

    <div class="form-check mt-2">
      <input class="form-check-input" type="checkbox" name="esaurimento" id="esaurimento" <?= $scarso ? 'checked' : '' ?>>
      <label class="form-check-label" for="esaurimento">Avviso a esaurimento / ordine di arrivo
        <?php if ($scarso): ?><span class="badge bg-warning text-dark">consigliato</span><?php endif; ?></label>
    </div>

    <!-- Anteprima stile WhatsApp -->
    <div class="mt-3 p-3 rounded" style="background:#e5ddd5">
      <div class="p-2 rounded shadow-sm" style="background:#dcf8c6;max-width:80%;white-space:pre-wrap" id="preview"><?= e($msg) ?></div>
    </div>

    <div class="d-flex justify-content-between align-items-center mt-3">
      <span class="text-muted small"><b><?= count($dest) ?></b> destinatari con numero</span>
      <button class="btn btn-success" <?= $dest?'':'disabled' ?>>📣 Invia broadcast (simulato)</button>
    </div>
  </form>
</div>

<div class="col-lg-5">
  <!-- Lista destinatari: blocco indipendente, scrollabile, con ricerca live (regge migliaia di nuclei) -->
  <div class="card border-success" style="position:sticky;top:1rem">
    <div class="card-header bg-success text-white">
      Destinatari <span class="badge bg-light text-dark" id="dest-count"><?= count($dest) ?></span>
    </div>
    <div class="card-body p-2">
      <input type="search" id="q-dest" class="form-control form-control-sm mb-2" placeholder="Filtra per nome o telefono…">
      <div style="max-height:60vh;overflow:auto">
        <table class="table table-sm table-hover mb-0" id="dest-table"><tbody>
        <?php foreach ($dest as $d): ?>
          <tr><td><?= e($d['cognome'].' '.$d['nome']) ?></td><td class="text-muted small text-nowrap"><?= e($d['telefono']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$dest): ?><tr data-empty="1"><td class="text-muted">Nessun destinatario.</td></tr><?php endif; ?>
        </tbody></table>
      </div>
    </div>
  </div>
</div>
</div>

<h2 class="h5 mt-5">Storico invii</h2>
<div class="table-responsive"><table class="table table-sm align-middle">
  <thead><tr><th>Data</th><th>Tipo</th><th>Destinatari</th><th>Messaggio</th><th>Operatore</th><th>Elenco</th></tr></thead>
  <tbody>
  <?php foreach ($storico as $s): ?>
    <tr>
      <td class="text-nowrap"><?= e(substr($s['inviato_at'],0,16)) ?></td>
      <td><span class="badge bg-<?= $s['tipo']==='ordinaria'?'primary':'warning text-dark' ?>"><?= e($s['tipo']) ?></span></td>
      <td><?= (int)$s['destinatari_count'] ?></td>
      <td class="small text-truncate" style="max-width:360px" title="<?= e($s['testo']) ?>"><?= e($s['testo']) ?></td>
      <td class="small"><?= e($s['autore']) ?></td>
      <td><a class="btn btn-sm btn-outline-success py-0" href="/?p=broadcast_dest&id=<?= (int)$s['id'] ?>" title="Scarica nomi e numeri">⤓ Excel</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$storico): ?><tr><td colspan="6" class="text-muted">Nessun invio registrato.</td></tr><?php endif; ?>
  </tbody>
</table></div>

<script>
// L'anteprima segue il testo e l'avviso "a esaurimento"
const ta = document.querySelector('textarea[name=testo]'), pv = document.getElementById('preview'),
      cbEsaur = document.getElementById('esaurimento');
const NOTICE_ESAUR = <?= json_encode(BCAST_ESAUR) ?>;
function renderPreview(){ pv.textContent = ta.value + (cbEsaur.checked ? '\n\n' + NOTICE_ESAUR : ''); }
ta.addEventListener('input', renderPreview);
cbEsaur.addEventListener('change', renderPreview);
renderPreview();

// Ricerca live sui destinatari (nome + telefono); il badge mostra i visibili
const qd = document.getElementById('q-dest');
if (qd) {
  const rowsD = [...document.querySelectorAll('#dest-table tbody tr')].filter(r => !r.dataset.empty);
  const cnt = document.getElementById('dest-count');
  qd.addEventListener('input', () => {
    const s = qd.value.trim().toLowerCase();
    let shown = 0;
    rowsD.forEach(r => {
      const vis = !s || r.textContent.toLowerCase().includes(s);
      r.style.display = vis ? '' : 'none';
      if (vis) shown++;
    });
    cnt.textContent = s ? shown : rowsD.length;
  });
}
</script>
<?php layout_foot();
