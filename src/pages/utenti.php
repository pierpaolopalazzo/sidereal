<?php
declare(strict_types=1);
// Gestione utenti. Account = competenza Sistemista; l'Admin (Dirigente) gestisce gli operatori.
$user = require_role('sistemista', 'admin');

const RUOLI = ['sistemista', 'admin', 'segreteria', 'volontario'];

// Eliminazione singola. Guardie: non te stesso (anti auto-lockout), non l'ultimo sistemista/admin.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['az'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $t = q1('SELECT id, username, ruolo FROM utenti WHERE id=?', [$id]);
    if (!$t)                        { flash('Utente inesistente.', 'danger'); redirect('/?p=utenti'); }
    if ($id === (int)$user['id'])   { flash('Non puoi eliminare te stesso.', 'danger'); redirect('/?p=utenti'); }
    if (in_array($t['ruolo'], ['sistemista', 'admin'], true)
        && (int)(q1('SELECT COUNT(*) n FROM utenti WHERE ruolo=?', [$t['ruolo']])['n'] ?? 0) <= 1) {
        flash('Non puoi eliminare l\'ultimo ' . ruolo_label($t['ruolo']) . '.', 'danger'); redirect('/?p=utenti');
    }
    // Storico operativo (consegne/liste/log) = audit append-only: hard-delete lo orfanizzerebbe. Disattivalo invece.
    $storico = (int)(q1('SELECT
          (SELECT COUNT(*) FROM consegne WHERE operatore_id=?)
        + (SELECT COUNT(*) FROM liste WHERE generata_da=?)
        + (SELECT COUNT(*) FROM log_ripartizioni WHERE autore_id=?) AS n', [$id, $id, $id])['n'] ?? 0);
    if ($storico > 0) {
        flash('«' . $t['username'] . '» ha storico operativo (consegne o liste): disattivalo, non si può eliminare.', 'warning');
        redirect('/?p=utenti');
    }
    x('DELETE FROM utenti WHERE id=?', [$id]);
    flash('Utente «' . $t['username'] . '» eliminato.', 'success');
    redirect('/?p=utenti');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id  = (int)($_POST['id'] ?? 0);
    $u   = trim($_POST['username'] ?? '');
    $nm  = trim($_POST['nome'] ?? '');
    $ru  = $_POST['ruolo'] ?? '';
    $pw  = (string)($_POST['password'] ?? '');
    $att = !empty($_POST['attivo']) ? 1 : 0;

    if ($u === '' || $nm === '' || !in_array($ru, RUOLI, true)) {
        flash('Dati non validi: username, nome e ruolo obbligatori.', 'danger');
        redirect('/?p=utenti');
    }

    try {
        if ($id > 0) {
            // MODIFICA utente esistente
            if ($id === (int)$user['id']) {
                $att = 1; // non puoi disattivare te stesso (anti auto-lockout)
            }
            if ($pw !== '' && strlen($pw) < 6) {
                flash('Password troppo corta (min 6).', 'danger'); redirect('/?p=utenti');
            }
            x('UPDATE utenti SET username=?, nome=?, ruolo=?, attivo=? WHERE id=?', [$u, $nm, $ru, $att, $id]);
            if ($pw !== '') {
                x('UPDATE utenti SET password_hash=? WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
            }
            flash('Utente modificato.', 'success');
        } else {
            // AGGIUNGI nuovo utente
            if (strlen($pw) < 6) { flash('Password obbligatoria (min 6) per un nuovo utente.', 'danger'); redirect('/?p=utenti'); }
            x('INSERT INTO utenti (username, password_hash, ruolo, nome, attivo) VALUES (?,?,?,?,?)',
                [$u, password_hash($pw, PASSWORD_DEFAULT), $ru, $nm, $att]);
            flash('Utente creato.', 'success');
        }
    } catch (PDOException $ex) {
        flash('Username già esistente.', 'danger');
    }
    redirect('/?p=utenti');
}

$utenti = q('SELECT id, username, nome, ruolo, attivo FROM utenti ORDER BY username');
$roleCount = [];
foreach ($utenti as $uu) $roleCount[$uu['ruolo']] = ($roleCount[$uu['ruolo']] ?? 0) + 1;
// Utenti con storico operativo: bottone Elimina nascosto (il server rifiuta comunque).
$conStorico = array_flip(array_map('intval', array_column(q(
    'SELECT operatore_id AS uid FROM consegne WHERE operatore_id IS NOT NULL
     UNION SELECT generata_da FROM liste
     UNION SELECT autore_id FROM log_ripartizioni WHERE autore_id IS NOT NULL'), 'uid')));

// Mappa per il JS: chiave = username minuscolo
$map = [];
foreach ($utenti as $u) {
    $map[mb_strtolower($u['username'])] = [
        'id' => (int)$u['id'], 'username' => $u['username'],
        'nome' => $u['nome'], 'ruolo' => $u['ruolo'], 'attivo' => (int)$u['attivo'],
    ];
}

layout_head('Utenti', $user);
?>
<h1 class="h4 mb-3">Gestione utenti</h1>

<div class="row g-4">
<div class="col-lg-7">
  <input type="search" id="q-utenti" class="form-control form-control-sm mb-2" style="max-width:280px" placeholder="Cerca per username o nome…">
  <div class="table-responsive">
  <table class="table align-middle" id="tbl-utenti">
    <thead><tr><th>Utente</th><th>Nome</th><th>Ruolo</th><th>Stato</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($utenti as $u):
        $me = ((int)$u['id'] === (int)$user['id']);
        $ultimoCritico = in_array($u['ruolo'], ['sistemista', 'admin'], true) && $roleCount[$u['ruolo']] <= 1;
        $haStorico = isset($conStorico[(int)$u['id']]); ?>
      <tr>
        <td><a href="#form-utente" class="user-link" data-u="<?= e(mb_strtolower($u['username'])) ?>"><code><?= e($u['username']) ?></code></a><?= $me ? ' <span class="badge bg-primary">tu</span>' : '' ?></td>
        <td><?= e($u['nome']) ?></td>
        <td><?= e(ruolo_label($u['ruolo'])) ?></td>
        <td><?= $u['attivo'] ? '<span class="badge bg-success">attivo</span>' : '<span class="badge bg-secondary">disattivo</span>' ?></td>
        <td class="text-end">
          <?php if (!$me && !$ultimoCritico && !$haStorico): ?>
          <form method="post" action="/?p=utenti" class="d-inline" onsubmit="return confirm('Eliminare l\'utente <?= e($u['username']) ?>?')">
            <input type="hidden" name="az" value="delete">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn btn-sm btn-outline-danger py-0 px-1" title="Elimina utente">🗑</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p class="small text-muted">Clicca uno username per modificarlo nel riquadro a destra.</p>
</div>

<div class="col-lg-5">
  <div class="card" id="form-utente"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h2 class="h6 mb-0" id="form-title">Aggiungi utente</h2>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="form-reset">Pulire form</button>
    </div>
    <form method="post" action="/?p=utenti" class="row g-2" id="userForm">
      <input type="hidden" name="id" id="f-id" value="0">
      <div class="col-12"><label class="form-label small mb-0">Username</label>
        <input class="form-control form-control-sm" name="username" id="f-username" required></div>
      <div class="col-12"><label class="form-label small mb-0">Nome e cognome</label>
        <input class="form-control form-control-sm" name="nome" id="f-nome" required></div>
      <div class="col-12"><label class="form-label small mb-0">Ruolo</label>
        <select class="form-select form-select-sm" name="ruolo" id="f-ruolo" required>
          <?php foreach (RUOLI as $r): ?><option value="<?= $r ?>" <?= $r === 'volontario' ? 'selected' : '' ?>><?= e(ruolo_label($r)) ?></option><?php endforeach; ?>
        </select></div>
      <div class="col-12"><label class="form-label small mb-0">Password</label>
        <input class="form-control form-control-sm" type="text" name="password" id="f-password" placeholder="Password (min 6)" required></div>
      <div class="col-12 form-check ms-2">
        <input class="form-check-input" type="checkbox" name="attivo" id="f-attivo" value="1" checked>
        <label class="form-check-label small" for="f-attivo">Account attivo</label></div>
      <div class="col-12"><button class="btn btn-sm btn-primary w-100" id="f-submit" disabled>Crea</button></div>
    </form>
  </div></div>
</div>
</div>

<script>
const USERS = <?= json_encode($map, JSON_UNESCAPED_UNICODE) ?>;
const CURRENT_UID = <?= (int)$user['id'] ?>;
const fId=document.getElementById('f-id'), fUser=document.getElementById('f-username'),
      fNome=document.getElementById('f-nome'), fRuolo=document.getElementById('f-ruolo'),
      fPw=document.getElementById('f-password'), fAtt=document.getElementById('f-attivo'),
      fTitle=document.getElementById('form-title'), fSubmit=document.getElementById('f-submit');

// Titolo box + caption pulsante in base all'esistenza dello username
function setMode(u){
  if (u){
    fId.value = u.id;
    fTitle.textContent = 'Modifica utente';
    fSubmit.textContent = 'Modifica';
    fPw.required = false; fPw.placeholder = 'Lascia vuoto per non cambiare';
  } else {
    fId.value = 0;
    fTitle.textContent = 'Aggiungi utente';
    fSubmit.textContent = 'Crea';
    fPw.required = true; fPw.placeholder = 'Password (min 6)';
  }
  fSubmit.disabled = (fUser.value.trim() === ''); // disattivo senza username
  // Non puoi disattivare te stesso: checkbox bloccata e flaggata (il server lo forza comunque)
  if (u && u.id === CURRENT_UID) { fAtt.checked = true; fAtt.disabled = true; }
  else { fAtt.disabled = false; }
}
// Popola tutto il form dai dati di un utente
function fill(u){
  fUser.value = u.username; fNome.value = u.nome; fRuolo.value = u.ruolo;
  fAtt.checked = !!u.attivo; fPw.value = '';
  setMode(u);
}
function reset(){
  fUser.value=''; fNome.value=''; fRuolo.value='volontario'; fAtt.checked=true; fPw.value='';
  setMode(null); fUser.focus();
}

document.querySelectorAll('.user-link').forEach(a =>
  a.addEventListener('click', () => fill(USERS[a.dataset.u]))
);
// Mentre digiti lo username: se esiste -> "Modifica", altrimenti "Crea"
fUser.addEventListener('input', () => setMode(USERS[fUser.value.trim().toLowerCase()]));
document.getElementById('form-reset').addEventListener('click', reset);
setMode(USERS[fUser.value.trim().toLowerCase()]); // stato iniziale (username vuoto -> Crea disattivato)
</script>
<script src="/assets/tabletools.js"></script>
<script>initTable({tableId:'tbl-utenti', searchInputId:'q-utenti', searchCols:[0,1]});</script>
<?php layout_foot();
