<?php
declare(strict_types=1);
// Modulo A — anagrafica nuclei. Accesso Segreteria + Admin.
// Lista caricata lato server (fetch): niente mappa completa in pagina -> regge migliaia di nuclei.
$user = require_role('segreteria', 'admin');

// Eliminazione (anche massiva, pagina corrente). Salta i nuclei con storico di distribuzione
// (assegnazioni = audit append-only, regola 14): hard-delete li orfanizzerebbe nelle liste storiche.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['az'] ?? '') === 'delete') {
    $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0));
    if (!$ids) { flash('Nessun nucleo selezionato.', 'warning'); redirect('/?p=nuclei'); }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $conStorico = array_map('intval', array_column(
        q("SELECT DISTINCT nucleo_id FROM assegnazioni WHERE nucleo_id IN ($ph)", $ids), 'nucleo_id'));
    $eliminabili = array_values(array_diff($ids, $conStorico));
    if ($eliminabili) {
        $ph2 = implode(',', array_fill(0, count($eliminabili), '?'));
        x("DELETE FROM nuclei WHERE id IN ($ph2)", $eliminabili);
        foreach ($eliminabili as $id) if (isee_presente($id)) @unlink(isee_path($id));
    }
    $msg = count($eliminabili) . ' nuclei eliminati.';
    if ($conStorico) $msg .= ' ' . count($conStorico) . ' saltati: hanno storico di distribuzione (sospendili invece).';
    flash($msg, $eliminabili ? 'success' : 'warning');
    redirect('/?p=nuclei');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['az'] ?? 'save') === 'save') {
    $id      = (int)($_POST['id'] ?? 0);
    $nome    = trim($_POST['nome'] ?? '');
    $cognome = trim($_POST['cognome'] ?? '');
    $tessera = trim($_POST['id_tessera'] ?? '');
    $tel     = trim($_POST['telefono'] ?? '') ?: null;
    $iseeD   = ($_POST['isee_data'] ?? '') ?: null;
    $attivo  = !empty($_POST['attivo']) ? 1 : 0;         // intento dell'operatore
    $sospManuale = $attivo ? 0 : 1;
    $motivoManuale = trim($_POST['sospeso_motivo'] ?? '') ?: null;

    $date = [];
    foreach ((array)($_POST['date_nascita'] ?? []) as $d) {
        $d = trim((string)$d);
        if ($d !== '' && DateTime::createFromFormat('Y-m-d', $d)) $date[] = $d;
    }

    if ($nome === '' || $cognome === '' || $tessera === '' || $date === []) {
        flash('Servono cognome, nome, tessera e almeno una data di nascita valida.', 'danger');
        redirect('/?p=nuclei');
    }

    // Pre-validazione del PDF (prima di scrivere sul DB)
    $upload = null;
    if (!empty($_FILES['isee_pdf']['tmp_name']) && ($_FILES['isee_pdf']['error'] ?? 1) === UPLOAD_ERR_OK) {
        if ($_FILES['isee_pdf']['size'] > 5 * 1024 * 1024) {
            flash('PDF troppo grande (max 5 MB).', 'danger'); redirect('/?p=nuclei');
        }
        if (substr((string)file_get_contents($_FILES['isee_pdf']['tmp_name'], false, null, 0, 5), 0, 5) !== '%PDF-') {
            flash('Il file caricato non è un PDF valido.', 'danger'); redirect('/?p=nuclei');
        }
        $upload = $_FILES['isee_pdf']['tmp_name'];
    }

    // Stato provvisorio: lo stato effettivo lo calcola nucleo_ricalcola() dopo la gestione del PDF
    $provMotivo = $sospManuale ? ($motivoManuale ?: 'Sospeso manualmente') : null;

    try {
        if ($id > 0) {
            x('UPDATE nuclei SET id_tessera=?, nome=?, cognome=?, telefono=?, isee_data=?, date_nascita=?, sospeso_manuale=?, sospeso_motivo=? WHERE id=?',
                [$tessera, $nome, $cognome, $tel, $iseeD, json_encode($date), $sospManuale, $provMotivo, $id]);
        } else {
            $id = x('INSERT INTO nuclei (id_tessera,nome,cognome,telefono,isee_data,date_nascita,stato,sospeso_manuale,sospeso_motivo)
                     VALUES (?,?,?,?,?,?,\'sospeso\',?,?)',
                [$tessera, $nome, $cognome, $tel, $iseeD, json_encode($date), $sospManuale, $provMotivo]);
        }
    } catch (PDOException $ex) {
        flash('Tessera già presente.', 'danger'); redirect('/?p=nuclei');
    }

    // Il file governa la "presenza ISEE": carica -> presente, rimuovi -> assente (nucleo_<id>.pdf)
    if (!is_dir(isee_dir())) mkdir(isee_dir(), 0775, true);
    if ($upload !== null) {
        move_uploaded_file($upload, isee_path($id));
    } elseif (!empty($_POST['rimuovi_isee']) && isee_presente($id)) {
        @unlink(isee_path($id));
    }

    nucleo_ricalcola($id); // applica la regola ISEE (attivo <=> ISEE presente e non scaduto)

    flash('Nucleo salvato.', 'success');
    redirect('/?p=nuclei');
}

layout_head('Nuclei', $user);
?>
<h1 class="h4 mb-3">Anagrafica nuclei</h1>

<div class="row g-4">
<div class="col-lg-7">
  <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
    <input type="search" id="q-nuclei" class="form-control form-control-sm" style="max-width:280px" placeholder="Cerca per nome, tessera o telefono…">
    <div class="d-flex gap-2">
      <button class="btn btn-sm btn-outline-danger" id="btn-del" type="button" disabled>🗑 Elimina selezionati</button>
      <button class="btn btn-sm btn-outline-success" type="button" data-bs-toggle="collapse" data-bs-target="#import-box">⤒ Import Excel</button>
      <a class="btn btn-sm btn-success" href="/?p=export_nuclei">⤓ Export Excel</a>
    </div>
  </div>
  <div class="collapse mb-2" id="import-box">
    <form class="card card-body flex-row align-items-center gap-2 py-2" method="post" action="/?p=import_nuclei" enctype="multipart/form-data">
      <input class="form-control form-control-sm" type="file" name="file" accept=".xlsx" required style="max-width:320px">
      <button class="btn btn-sm btn-success">Carica</button>
      <span class="small text-muted">Stesso formato dell'export (upsert per tessera). Il PDF ISEE non si importa.</span>
    </form>
  </div>

  <div class="table-responsive"><table class="table table-sm align-middle" id="tbl-nuclei">
    <thead><tr>
      <th style="width:1%"><input type="checkbox" id="chk-all" title="Seleziona pagina"></th>
      <th class="sortable" data-sort="cognome">Nucleo</th>
      <th class="sortable" data-sort="tessera">Tessera</th>
      <th class="sortable" data-sort="telefono">Telefono</th>
      <th class="sortable" data-sort="comp">Comp.</th>
      <th>ISEE</th>
      <th class="sortable" data-sort="stato">Stato</th>
    </tr></thead>
    <tbody id="nuclei-body"><tr><td colspan="7" class="text-muted">Caricamento…</td></tr></tbody>
  </table></div>
  <div class="d-flex justify-content-between align-items-center">
    <span class="small text-muted" id="nuclei-info"></span>
    <div class="btn-group btn-group-sm">
      <button class="btn btn-outline-secondary" id="pg-prev" type="button">‹ Prec</button>
      <button class="btn btn-outline-secondary" id="pg-next" type="button">Succ ›</button>
    </div>
  </div>
  <p class="small text-muted mt-1">Clicca un nucleo per modificarlo; clicca "presente" per vedere il PDF ISEE.</p>

  <div class="mt-3">
    <div class="small text-muted mb-1">Indice pagine <span class="text-secondary">(estremi cognome-nome di ogni pagina)</span></div>
    <div id="nuclei-index" class="border rounded" style="max-height:300px;overflow:auto;font-size:.85rem"></div>
  </div>
</div>

<div class="col-lg-5">
  <div class="card" id="form-nucleo"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h2 class="h6 mb-0" id="form-title">Aggiungi nucleo</h2>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="form-reset">Pulisci form</button>
    </div>
    <form method="post" action="/?p=nuclei" enctype="multipart/form-data" class="row g-2" id="nucleoForm">
      <input type="hidden" name="az" value="save">
      <input type="hidden" name="id" id="f-id" value="0">
      <div class="col-6"><label class="form-label small mb-0">Cognome</label>
        <input class="form-control form-control-sm" name="cognome" id="f-cognome" required></div>
      <div class="col-6"><label class="form-label small mb-0">Nome</label>
        <input class="form-control form-control-sm" name="nome" id="f-nome" required></div>
      <div class="col-6"><label class="form-label small mb-0">Tessera</label>
        <input class="form-control form-control-sm" name="id_tessera" id="f-tessera" required></div>
      <div class="col-6"><label class="form-label small mb-0">Telefono</label>
        <input class="form-control form-control-sm" name="telefono" id="f-telefono" placeholder="+39…"></div>

      <div class="col-12">
        <label class="form-label small mb-0">Date di nascita del nucleo</label>
        <div id="dn-list"></div>
        <button type="button" class="btn btn-sm btn-outline-primary mt-1" id="dn-add">+ Aggiungi data</button>
        <div class="form-text">Inserisci solo le date di nascita dei componenti del nucleo.</div>
      </div>

      <div class="col-12 mt-2"><label class="form-label small mb-0">Data ISEE (se disponibile)</label>
        <input class="form-control form-control-sm" type="date" name="isee_data" id="f-iseed" style="max-width:12rem"></div>

      <div class="col-12">
        <label class="form-label small mb-0">PDF ISEE</label>
        <input class="form-control form-control-sm" type="file" name="isee_pdf" id="f-pdf" accept="application/pdf">
        <div id="isee-current" class="small mt-1" style="display:none">
          <span class="badge bg-info" id="isee-badge">PDF presente</span>
          <a href="#" id="isee-view">Visualizza</a>
          <span class="form-check form-check-inline ms-2">
            <input class="form-check-input" type="checkbox" name="rimuovi_isee" id="f-rmisee" value="1">
            <label class="form-check-label" for="f-rmisee">rimuovi</label>
          </span>
        </div>
      </div>

      <div class="col-12 mt-3 form-check form-switch ms-2">
        <input class="form-check-input" type="checkbox" name="attivo" id="f-attivo" value="1" checked>
        <label class="form-check-label small" for="f-attivo">Attivo <span class="text-muted">(togli il flag per Sospendere)</span></label></div>
      <div class="col-12" id="motivo-wrap" style="display:none">
        <input class="form-control form-control-sm" name="sospeso_motivo" id="f-motivo" placeholder="Motivo della sospensione"></div>

      <div class="col-12 mt-2"><button class="btn btn-sm btn-primary w-100" id="f-submit" disabled>Aggiungi</button></div>
    </form>
  </div></div>
</div>
</div>

<!-- Viewer PDF (stile MES): modal con iframe + Scarica/Chiudi -->
<div class="modal fade" id="iseeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-info text-white">
        <h5 class="modal-title" id="iseeTitle">ISEE</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Chiudi"></button>
      </div>
      <div class="modal-body p-0">
        <iframe id="iseeFrame" src="" title="PDF ISEE" style="width:100%;height:75vh;border:0"></iframe>
      </div>
      <div class="modal-footer">
        <a class="btn btn-dark" id="iseeDownload" href="#" download>Scarica</a>
        <button type="button" class="btn btn-info" data-bs-dismiss="modal">Chiudi</button>
      </div>
    </div>
  </div>
</div>

<script>
const $ = id => document.getElementById(id);
const fId=$('f-id'), fNome=$('f-nome'), fCog=$('f-cognome'), fTess=$('f-tessera'), fTel=$('f-telefono'),
      fIseeD=$('f-iseed'), fAtt=$('f-attivo'), fMot=$('f-motivo'), motWrap=$('motivo-wrap'),
      dnList=$('dn-list'), iseeCur=$('isee-current'), iseeView=$('isee-view'), fRm=$('f-rmisee'),
      fTitle=$('form-title'), fSubmit=$('f-submit');

function esc(s){ const d=document.createElement('div'); d.textContent = s==null?'':s; return d.innerHTML; }
function escAttr(s){ return esc(s).replace(/"/g,'&quot;'); }

// --- Viewer PDF in modal (stile MES) ---
function vediIsee(id, nome){
  $('iseeTitle').textContent = 'ISEE — ' + nome;
  $('iseeFrame').src = '/?p=isee&id=' + id;
  $('iseeDownload').href = '/?p=isee&id=' + id + '&dl=1';
  bootstrap.Modal.getOrCreateInstance($('iseeModal')).show();
}
$('iseeModal').addEventListener('hidden.bs.modal', ()=> $('iseeFrame').src='');

// --- Lista lato server: ricerca + ordinamento + paginazione ---
let stQ='', stPage=1, stSort='cognome', stDir='asc';
const body=$('nuclei-body'), info=$('nuclei-info');
document.querySelectorAll('#tbl-nuclei thead th').forEach(th => th.dataset.label = th.textContent);

function statoBadge(s, motivo){
  return s==='attivo'
    ? '<span class="badge bg-success">attivo</span>'
    : '<span class="badge bg-secondary" title="'+escAttr(motivo||'')+'">sospeso</span>';
}
function rowHtml(n){
  let isee;
  if (n.isee === 'assente') isee = '<span class="badge bg-light text-muted">assente</span>';
  else {
    const cls = n.isee==='scaduto' ? 'bg-warning text-dark' : 'bg-info';
    isee = '<a href="#" class="isee-cell" data-id="'+n.id+'" data-nome="'+escAttr(n.cognome+' '+n.nome)+'"><span class="badge '+cls+'">'+n.isee+'</span></a>';
  }
  return '<tr>'
    + '<td><input type="checkbox" class="row-chk" value="'+n.id+'"></td>'
    + '<td><a href="#form-nucleo" class="nucleo-link" data-id="'+n.id+'">'+esc(n.cognome+' '+n.nome)+'</a></td>'
    + '<td>'+esc(n.id_tessera)+'</td>'
    + '<td class="text-nowrap small">'+esc(n.telefono)+'</td>'
    + '<td>'+n.comp+'</td>'
    + '<td>'+isee+'</td>'
    + '<td>'+statoBadge(n.stato, n.motivo)+'</td>'
    + '</tr>';
}
function arrows(){
  document.querySelectorAll('#tbl-nuclei thead th.sortable').forEach(th => {
    th.textContent = th.dataset.sort===stSort ? th.dataset.label+(stDir==='asc'?' ▲':' ▼') : th.dataset.label;
  });
}
async function loadNuclei(){
  body.innerHTML = '<tr><td colspan="7" class="text-muted">Caricamento…</td></tr>';
  const url = '/?p=nuclei_search&q='+encodeURIComponent(stQ)+'&page='+stPage+'&sort='+stSort+'&dir='+stDir;
  const j = await (await fetch(url)).json();
  stPage = j.page;
  body.innerHTML = j.rows.length ? j.rows.map(rowHtml).join('')
    : '<tr><td colspan="7" class="text-muted">Nessun nucleo.</td></tr>';
  info.textContent = j.total + ' nuclei · pagina ' + j.page + '/' + j.pages;
  $('pg-prev').disabled = j.page <= 1;
  $('pg-next').disabled = j.page >= j.pages;
  arrows(); highlightIndex();
  $('chk-all').checked = false; updateDel();
}
// Indice pagine: una riga per pagina con primo e ultimo nominativo
async function loadIndex(){
  const idx = $('nuclei-index');
  idx.innerHTML = '<div class="p-2 text-muted">Caricamento…</div>';
  const j = await (await fetch('/?p=nuclei_index&q='+encodeURIComponent(stQ)+'&sort='+stSort+'&dir='+stDir)).json();
  idx.innerHTML = j.pages.length ? j.pages.map(p =>
    '<a href="#" class="idx-row d-flex gap-2 px-2 py-1 text-decoration-none text-body border-bottom" data-p="'+p.n+'">'
    + '<span class="text-muted text-nowrap" style="width:4rem">Pag. '+p.n+'</span>'
    + '<span class="flex-grow-1 text-truncate"><b>'+esc(p.first)+'</b> … <b>'+esc(p.last)+'</b></span></a>'
  ).join('') : '<div class="p-2 text-muted">—</div>';
  highlightIndex();
}
function highlightIndex(){
  document.querySelectorAll('#nuclei-index .idx-row').forEach(r =>
    r.classList.toggle('bg-primary-subtle', parseInt(r.dataset.p, 10) === stPage));
}
$('nuclei-index').addEventListener('click', e => {
  const row = e.target.closest('.idx-row'); if (!row) return; e.preventDefault();
  stPage = parseInt(row.dataset.p, 10); loadNuclei();
  document.getElementById('tbl-nuclei').scrollIntoView({behavior:'smooth', block:'start'});
});
// click su riga: edit (fetch singolo) o viewer ISEE
body.addEventListener('click', async e => {
  const link = e.target.closest('.nucleo-link');
  const cell = e.target.closest('.isee-cell');
  if (link){ e.preventDefault(); const n = await (await fetch('/?p=nucleo_json&id='+link.dataset.id)).json(); if (n) fill(n); }
  else if (cell){ e.preventDefault(); vediIsee(cell.dataset.id, cell.dataset.nome); }
});
// ricerca live (debounced)
let debQ; $('q-nuclei').addEventListener('input', () => {
  clearTimeout(debQ); debQ = setTimeout(() => { stQ = $('q-nuclei').value.trim(); stPage=1; loadNuclei(); loadIndex(); }, 250);
});
// ordinamento
document.querySelectorAll('#tbl-nuclei thead th.sortable').forEach(th => {
  th.style.cursor='pointer';
  th.addEventListener('click', () => {
    const k = th.dataset.sort;
    if (stSort===k) stDir = stDir==='asc' ? 'desc' : 'asc'; else { stSort=k; stDir='asc'; }
    stPage=1; loadNuclei(); loadIndex();
  });
});
$('pg-prev').addEventListener('click', () => { if (stPage>1){ stPage--; loadNuclei(); } });
$('pg-next').addEventListener('click', () => { stPage++; loadNuclei(); });

// --- Selezione + eliminazione (pagina corrente) ---
const btnDel = $('btn-del');
function updateDel(){ btnDel.disabled = !document.querySelector('.row-chk:checked'); }
body.addEventListener('change', e => { if (e.target.classList.contains('row-chk')) updateDel(); });
$('chk-all').addEventListener('change', e => {
  document.querySelectorAll('.row-chk').forEach(c => c.checked = e.target.checked); updateDel();
});
btnDel.addEventListener('click', () => {
  const ids = [...document.querySelectorAll('.row-chk:checked')].map(c => c.value);
  if (!ids.length) return;
  if (!confirm('Eliminare '+ids.length+' nuclei? Quelli con storico di distribuzione verranno saltati.')) return;
  const f = document.createElement('form');
  f.method = 'post'; f.action = '/?p=nuclei';
  f.innerHTML = '<input type="hidden" name="az" value="delete">'
    + ids.map(id => '<input type="hidden" name="ids[]" value="'+id+'">').join('');
  document.body.appendChild(f); f.submit();
});

// --- Date di nascita: righe numerate con aggiungi/togli ---
function renumber(){ [...dnList.children].forEach((r,i)=> r.querySelector('.dn-num').textContent=(i+1)+'.'); }
function addDate(val){
  const row = document.createElement('div');
  row.className = 'input-group input-group-sm mb-1';
  row.innerHTML = '<span class="input-group-text dn-num"></span>'
    + '<input type="date" class="form-control" name="date_nascita[]" value="'+(val||'')+'">'
    + '<button type="button" class="btn btn-outline-danger dn-del">×</button>';
  row.querySelector('.dn-del').addEventListener('click', ()=>{ row.remove(); if(!dnList.children.length) addDate(''); renumber(); });
  dnList.appendChild(row); renumber();
}
$('dn-add').addEventListener('click', ()=> addDate(''));

// --- Titolo/caption dinamici + campi ISEE/stato ---
function setMode(n){
  if (n){ fId.value=n.id; fTitle.textContent='Modifica nucleo'; fSubmit.textContent='Modifica'; }
  else  { fId.value=0;    fTitle.textContent='Aggiungi nucleo'; fSubmit.textContent='Aggiungi'; }
  fSubmit.disabled = (fTess.value.trim() === '');
  if (n && n.has_isee){
    iseeCur.style.display='block';
    iseeView.dataset.id=n.id; iseeView.dataset.nome=n.cognome+' '+n.nome;
    const b=$('isee-badge');
    b.textContent = 'PDF presente · ' + (n.isee==='scaduto' ? 'SCADUTO' : 'valido');
    b.className = 'badge ' + (n.isee==='scaduto' ? 'bg-warning text-dark' : 'bg-info');
  } else { iseeCur.style.display='none'; fRm.checked=false; }
}
function syncMotivo(){ motWrap.style.display = fAtt.checked ? 'none' : 'block'; }
fAtt.addEventListener('change', syncMotivo);
iseeView.addEventListener('click', e=>{ e.preventDefault(); vediIsee(iseeView.dataset.id, iseeView.dataset.nome); });

function fill(n){
  fNome.value=n.nome; fCog.value=n.cognome; fTess.value=n.id_tessera; fTel.value=n.telefono||'';
  fIseeD.value=n.isee_data||''; fAtt.checked=!!n.attivo; fMot.value=n.motivo||'';
  dnList.innerHTML=''; (n.date && n.date.length ? n.date : ['']).forEach(addDate);
  $('f-pdf').value='';
  setMode(n); syncMotivo();
  document.getElementById('form-nucleo').scrollIntoView({behavior:'smooth', block:'nearest'});
}
function reset(){
  fNome.value=''; fCog.value=''; fTess.value=''; fTel.value='';
  fIseeD.value=''; fAtt.checked=true; fMot.value='';
  dnList.innerHTML=''; addDate(''); $('f-pdf').value='';
  setMode(null); syncMotivo(); fCog.focus();
}
$('form-reset').addEventListener('click', reset);

// Digitando la tessera: controllo lato server se esiste -> Modifica/Aggiungi (senza toccare gli altri campi)
let debT;
fTess.addEventListener('input', () => {
  clearTimeout(debT);
  const v = fTess.value.trim();
  debT = setTimeout(async () => {
    if (!v){ setMode(null); return; }
    const n = await (await fetch('/?p=nucleo_json&tessera='+encodeURIComponent(v))).json();
    setMode(n || null);
  }, 300);
});

// stato iniziale
addDate(''); setMode(null); syncMotivo(); loadNuclei(); loadIndex();
</script>
<?php layout_foot();
