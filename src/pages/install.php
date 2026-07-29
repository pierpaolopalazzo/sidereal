<?php
declare(strict_types=1);
// Installazione/ripristino dati da web. Competenza Sistemista, come Settings.
$user = require_role('sistemista');

if (empty($_SESSION['install_csrf'])) $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals((string)$_SESSION['install_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sessione scaduta: ricarica la pagina e riprova.');
        }
        $mode = (string)($_POST['mode'] ?? '');
        if (!in_array($mode, ['light', 'heavy'], true)) throw new RuntimeException('Scegli light o heavy.');
        if (($_POST['confirm'] ?? '') !== '1') throw new RuntimeException('Conferma l\'azzeramento dei dati.');

        require_once APP_ROOT . '/resources/seed_lib.php';
        set_time_limit(0);
        ob_start();                       // le funzioni seed fanno echo: lo scartiamo (feedback via flash)
        seed_light(db());
        if ($mode === 'heavy') seed_heavy(db());
        ob_end_clean();

        // Lo schema ha ricreato la tabella utenti: riporta la sessione al sistemista ricreato.
        $me = q1("SELECT id FROM utenti WHERE username = ? AND ruolo = 'sistemista'", [$user['username']])
            ?: q1("SELECT id FROM utenti WHERE ruolo = 'sistemista' ORDER BY id LIMIT 1");
        if ($me) $_SESSION['uid'] = (int)$me['id'];
        $_SESSION['install_csrf'] = bin2hex(random_bytes(32));

        flash("Installazione '$mode' completata: database ricreato con i dati demo.", 'success');
        redirect('/?p=dashboard');
    } catch (Throwable $ex) {
        if (ob_get_level() > 0) ob_end_clean();
        error_log('Install error: ' . $ex->getMessage());
        $error = $ex instanceof PDOException
            ? 'Errore database durante l\'installazione. Controlla il log PHP e la connessione (Settings).'
            : $ex->getMessage();
    }
}

layout_head('Installazione', $user);
?>
<h1 class="h4 mb-1">Installazione dati</h1>
<p class="text-muted">Ricrea lo schema e i dati demo sul database attivo
  (<span class="badge text-bg-secondary"><?= e(strtoupper((string)$GLOBALS['sid_cfg']['driver'])) ?></span>).</p>

<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="alert alert-danger">
  <b>Attenzione:</b> l'operazione <b>azzera tutti i dati esistenti</b> (lo schema fa DROP TABLE) e li sostituisce
  con quelli demo. Account demo: password <code>demo1234</code>.
</div>

<form method="post" action="/?p=install" style="max-width:640px">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['install_csrf']) ?>">

  <fieldset class="mb-3">
    <legend class="h6">Tipo di caricamento</legend>
    <div class="form-check">
      <input class="form-check-input" type="radio" name="mode" id="m-light" value="light" checked>
      <label class="form-check-label" for="m-light"><b>Light</b> — dati demo minimi (8 nuclei, 4 utenti).</label>
    </div>
    <div class="form-check">
      <input class="form-check-input" type="radio" name="mode" id="m-heavy" value="heavy">
      <label class="form-check-label" for="m-heavy"><b>Heavy</b> — demo + dati di scala (~6000 nuclei, liste e consegne). Più lento.</label>
    </div>
  </fieldset>

  <div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" name="confirm" id="confirm" value="1" required>
    <label class="form-check-label" for="confirm">Confermo l'azzeramento dei dati esistenti.</label>
  </div>

  <button class="btn btn-danger" onclick="return confirm('Azzerare e ricaricare il database?')">Installa</button>
</form>
<?php layout_foot();
