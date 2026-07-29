<?php
declare(strict_types=1);
$user = require_role('sistemista');

$envPath = (string)$GLOBALS['sid_cfg']['envPath'];
$saved = sid_env_file_read($envPath);
$error = null;

if (empty($_SESSION['settings_csrf'])) {
    $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
}

$form = [
    'driver' => (string)($saved['SID_DB_DRIVER'] ?? $GLOBALS['sid_cfg']['driver']),
    'host' => (string)($saved['SID_DB_HOST'] ?? $GLOBALS['sid_cfg']['host']),
    'port' => (string)($saved['SID_DB_PORT'] ?? $GLOBALS['sid_cfg']['port']),
    'database' => (string)($saved['SID_DB_NAME'] ?? $GLOBALS['sid_cfg']['database']),
    'username' => (string)($saved['SID_DB_USER'] ?? $GLOBALS['sid_cfg']['username']),
    'password' => (string)($saved['SID_DB_PASSWORD'] ?? $GLOBALS['sid_cfg']['password']),
    'sqlite_path' => (string)($saved['SID_SQLITE_PATH'] ?? $GLOBALS['sid_cfg']['sqlitePath']),
];
$imagePath = trim((string)($_POST['sqlite_image_path']
    ?? ('storage/database/sidereal-' . date('Ymd-His') . '.sqlite')));
$mysqlImageForm = [
    'host' => trim((string)($_POST['mysql_image_host'] ?? $form['host'])),
    'port' => trim((string)($_POST['mysql_image_port'] ?? $form['port'])),
    'database' => trim((string)($_POST['mysql_image_database']
        ?? ($form['database'] . '_image_' . date('Ymd_His')))),
    'username' => trim((string)($_POST['mysql_image_username'] ?? $form['username'])),
    'password' => (string)($_POST['mysql_image_password'] ?? $form['password']),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'save_connection');

    try {
        $csrf = (string)($_POST['csrf'] ?? '');
        if (!hash_equals((string)$_SESSION['settings_csrf'], $csrf)) {
            throw new RuntimeException('Sessione scaduta: ricarica la pagina e riprova.');
        }

        if ($action === 'create_sqlite_image') {
            if (db_driver() !== 'mysql') {
                throw new RuntimeException('La creazione dell’immagine è disponibile quando il database attivo è MySQL.');
            }
            if (($_POST['confirm_image'] ?? '') !== '1') {
                throw new RuntimeException('Conferma di aver compreso che il passaggio cambia il database attivo.');
            }
            if ($imagePath === '') {
                throw new RuntimeException('Indica dove creare l’immagine SQLite.');
            }

            $resolvedImagePath = sid_sqlite_resolve_path($imagePath, APP_ROOT);
            $result = sid_db_create_sqlite_image(
                db(),
                $resolvedImagePath,
                APP_ROOT . '/resources/schema.sqlite.sql',
                APP_ROOT . '/public'
            );

            // Il dump conserva gli id, quindi anche la sessione del sistemista resta valida.
            $newEnv = $saved;
            $newEnv['SID_DB_DRIVER'] = 'sqlite';
            $newEnv['SID_SQLITE_PATH'] = $imagePath;
            sid_env_file_write($envPath, $newEnv);

            $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
            $sizeMiB = number_format($result['bytes'] / 1048576, 2, ',', '.');
            flash(
                "Immagine SQLite creata: {$result['rows']} righe, {$sizeMiB} MiB. "
                . 'SQLite è ora il database attivo; il MySQL originale non è stato modificato.',
                'success'
            );
            redirect('/?p=settings');
        }

        if ($action === 'create_mysql_image') {
            if (db_driver() !== 'sqlite') {
                throw new RuntimeException('La creazione dell’immagine è disponibile quando il database attivo è SQLite.');
            }
            if (($_POST['confirm_mysql_image'] ?? '') !== '1') {
                throw new RuntimeException('Conferma di aver compreso che il passaggio cambia il database attivo.');
            }
            $port = (int)$mysqlImageForm['port'];
            if ($mysqlImageForm['host'] === '' || $mysqlImageForm['database'] === ''
                || $mysqlImageForm['username'] === '') {
                throw new RuntimeException('Hostname, database e username MySQL sono obbligatori.');
            }
            if ($port < 1 || $port > 65535) {
                throw new RuntimeException('La porta MySQL deve essere compresa tra 1 e 65535.');
            }

            $targetConfig = [
                'driver' => 'mysql',
                'host' => $mysqlImageForm['host'],
                'port' => $port,
                'database' => $mysqlImageForm['database'],
                'username' => $mysqlImageForm['username'],
                'password' => $mysqlImageForm['password'],
            ];
            $result = sid_db_create_mysql_image(
                db(),
                $targetConfig,
                APP_ROOT . '/resources/schema.sql'
            );

            $newEnv = $saved;
            $newEnv['SID_DB_DRIVER'] = 'mysql';
            $newEnv['SID_DB_HOST'] = $mysqlImageForm['host'];
            $newEnv['SID_DB_PORT'] = (string)$port;
            $newEnv['SID_DB_NAME'] = $mysqlImageForm['database'];
            $newEnv['SID_DB_USER'] = $mysqlImageForm['username'];
            $newEnv['SID_DB_PASSWORD'] = $mysqlImageForm['password'];
            sid_env_file_write($envPath, $newEnv);

            $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
            $createdText = $result['databaseCreated'] ? 'creato' : 'già esistente e vuoto';
            flash(
                "Database MySQL {$result['database']} ($createdText): {$result['rows']} righe copiate. "
                . 'MySQL è ora il database attivo; il file SQLite originale non è stato modificato.',
                'success'
            );
            redirect('/?p=settings');
        }

        if ($action !== 'save_connection') {
            throw new RuntimeException('Azione Settings non valida.');
        }

        $form = [
            'driver' => strtolower(trim((string)($_POST['driver'] ?? ''))),
            'host' => trim((string)($_POST['host'] ?? '')),
            'port' => trim((string)($_POST['port'] ?? '3306')),
            'database' => trim((string)($_POST['database'] ?? '')),
            'username' => trim((string)($_POST['username'] ?? '')),
            'password' => (string)($_POST['password'] ?? ''),
            'sqlite_path' => trim((string)($_POST['sqlite_path'] ?? '')),
        ];

        if (!in_array($form['driver'], ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Seleziona MySQL oppure SQLite.');
        }

        $candidate = [
            'driver' => $form['driver'],
            'host' => $form['host'],
            'port' => (int)$form['port'],
            'database' => $form['database'],
            'username' => $form['username'],
            'password' => $form['password'],
            'sqlitePath' => $form['sqlite_path'],
            'sqlitePathResolved' => sid_sqlite_resolve_path($form['sqlite_path'], APP_ROOT),
        ];

        if ($form['driver'] === 'mysql') {
            if ($form['host'] === '' || $form['database'] === '' || $form['username'] === '') {
                throw new RuntimeException('Hostname, database e username MySQL sono obbligatori.');
            }
            if ($candidate['port'] < 1 || $candidate['port'] > 65535) {
                throw new RuntimeException('La porta MySQL deve essere compresa tra 1 e 65535.');
            }
        } else {
            if ($form['sqlite_path'] === '') {
                throw new RuntimeException('Indica il percorso del file SQLite.');
            }
            if (!is_file($candidate['sqlitePathResolved'])) {
                throw new RuntimeException('Il file SQLite non esiste. Per sicurezza Settings non crea database vuoti.');
            }
        }

        // Prima di cambiare connessione verifica schema e continuità dell'account corrente.
        $testPdo = db_connect($candidate);
        $st = $testPdo->prepare(
            "SELECT id, username, ruolo, attivo FROM utenti
             WHERE username = ? AND ruolo = 'sistemista' AND attivo = 1"
        );
        $st->execute([$user['username']]);
        $targetUser = $st->fetch();
        if (!$targetUser) {
            throw new RuntimeException(
                'Connessione riuscita, ma il database non contiene lo stesso account sistemista attivo.'
            );
        }

        $newEnv = $saved;
        $newEnv['SID_DB_DRIVER'] = $form['driver'];
        $newEnv['SID_DB_HOST'] = $form['host'];
        $newEnv['SID_DB_PORT'] = (string)$candidate['port'];
        $newEnv['SID_DB_NAME'] = $form['database'];
        $newEnv['SID_DB_USER'] = $form['username'];
        $newEnv['SID_DB_PASSWORD'] = $form['password'];
        $newEnv['SID_SQLITE_PATH'] = $form['sqlite_path'];
        sid_env_file_write($envPath, $newEnv);

        // L'id può differire tra i due DB; preserva la sessione del sistemista.
        $_SESSION['uid'] = (int)$targetUser['id'];
        $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
        flash('Connessione verificata e configurazione salvata nel file .env.', 'success');
        redirect('/?p=settings');
    } catch (Throwable $ex) {
        if ($ex instanceof PDOException) {
            error_log('Settings database error: ' . $ex->getMessage());
            $error = in_array(($action ?? ''), ['create_sqlite_image', 'create_mysql_image'], true)
                ? 'Creazione dell’immagine non riuscita. Controlla il log PHP e la struttura del database.'
                : 'Connessione non riuscita. Controlla i parametri e che il servizio database sia disponibile.';
        } else {
            $error = $ex->getMessage();
        }
    }
}

layout_head('Settings', $user);
?>
<div class="d-flex align-items-start justify-content-between gap-3 mb-3">
  <div>
    <h1 class="h4 mb-1">Settings</h1>
    <p class="text-muted mb-0">Connessione database dell'applicazione.</p>
  </div>
  <span class="badge text-bg-secondary"><?= e(strtoupper((string)$GLOBALS['sid_cfg']['driver'])) ?></span>
</div>

<?php if ($error): ?>
  <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="alert alert-warning small">
  La configurazione viene applicata dalla richiesta successiva. Il salvataggio è consentito solo se il database
  contiene lo stesso account <b>sistemista</b>, per evitare di perdere l'accesso.
</div>

<form method="post" action="/?p=settings" style="max-width:720px" autocomplete="off">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['settings_csrf']) ?>">
  <input type="hidden" name="action" value="save_connection">

  <fieldset class="mb-4">
    <legend class="h6">Tipo di database</legend>
    <div class="form-check form-check-inline">
      <input class="form-check-input" type="radio" name="driver" id="db-mysql" value="mysql"
             <?= $form['driver'] === 'mysql' ? 'checked' : '' ?>>
      <label class="form-check-label" for="db-mysql">MySQL</label>
    </div>
    <div class="form-check form-check-inline">
      <input class="form-check-input" type="radio" name="driver" id="db-sqlite" value="sqlite"
             <?= $form['driver'] === 'sqlite' ? 'checked' : '' ?>>
      <label class="form-check-label" for="db-sqlite">SQLite</label>
    </div>
  </fieldset>

  <section id="mysql-fields" class="card card-body mb-3">
    <h2 class="h6">Parametri MySQL</h2>
    <div class="row g-3">
      <div class="col-md-8">
        <label class="form-label" for="db-host">Hostname</label>
        <input class="form-control" id="db-host" name="host" value="<?= e($form['host']) ?>"
               placeholder="127.0.0.1">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="db-port">Porta</label>
        <input class="form-control" id="db-port" name="port" type="number" min="1" max="65535"
               value="<?= e($form['port']) ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="db-user">Username</label>
        <input class="form-control" id="db-user" name="username" value="<?= e($form['username']) ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="db-password">Password</label>
        <input class="form-control" id="db-password" name="password" type="password"
               value="<?= e($form['password']) ?>">
      </div>
      <div class="col-12">
        <label class="form-label" for="db-name">Database</label>
        <input class="form-control" id="db-name" name="database" value="<?= e($form['database']) ?>">
      </div>
    </div>
  </section>

  <section id="sqlite-fields" class="card card-body mb-3">
    <h2 class="h6">Parametri SQLite</h2>
    <label class="form-label" for="sqlite-path">Percorso file</label>
    <input class="form-control font-monospace" id="sqlite-path" name="sqlite_path"
           value="<?= e($form['sqlite_path']) ?>" placeholder="storage/sidereal.sqlite">
    <div class="form-text">
      Può essere assoluto oppure relativo alla cartella dell'app. Il file deve già contenere lo schema SIDEREAL.
    </div>
  </section>

  <button class="btn btn-primary">Verifica connessione e salva</button>
</form>

<?php if (db_driver() === 'mysql'): ?>
<hr class="my-5">
<section class="card border-primary" style="max-width:720px">
  <div class="card-body">
    <h2 class="h5">Passa a SQLite creando un’immagine</h2>
    <p class="text-muted">
      Crea uno snapshot coerente delle 10 tabelle SIDEREAL, ne verifica conteggi e integrità,
      quindi imposta il nuovo file come database attivo.
    </p>
    <ul class="small">
      <li>Il database MySQL originale resta invariato.</li>
      <li>Un file esistente non viene mai sovrascritto.</li>
      <li>I documenti in <code>storage/</code> restano nella posizione attuale e non vengono duplicati.</li>
      <li>Le modifiche MySQL iniziate dopo l’avvio dello snapshot non entrano nell’immagine.</li>
    </ul>

    <form method="post" action="/?p=settings">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['settings_csrf']) ?>">
      <input type="hidden" name="action" value="create_sqlite_image">
      <div class="mb-3">
        <label class="form-label" for="sqlite-image-path">Nuovo file immagine</label>
        <input class="form-control font-monospace" id="sqlite-image-path" name="sqlite_image_path"
               value="<?= e($imagePath) ?>" required>
        <div class="form-text">Percorso assoluto o relativo alla cartella dell’app.</div>
      </div>
      <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" value="1" name="confirm_image" id="confirm-image" required>
        <label class="form-check-label" for="confirm-image">
          Confermo la creazione dello snapshot e il passaggio del database attivo a SQLite.
        </label>
      </div>
      <button class="btn btn-primary">Crea immagine e passa a SQLite</button>
    </form>
  </div>
</section>
<?php endif; ?>

<?php if (db_driver() === 'sqlite'): ?>
<hr class="my-5">
<section class="card border-primary" style="max-width:720px">
  <div class="card-body">
    <h2 class="h5">Passa a MySQL creando un’immagine</h2>
    <p class="text-muted">
      Verifica server, permessi, JSON e scrittura. Se il database non esiste prova a crearlo;
      se esiste deve essere completamente vuoto.
    </p>
    <ul class="small">
      <li>Il file SQLite originale resta invariato.</li>
      <li>Un database contenente tabelle non viene mai sovrascritto.</li>
      <li>Il test preventivo crea e rimuove una tabella temporanea, senza lasciare dati.</li>
      <li>Se il database viene creato dall’operazione e la copia fallisce, viene rimosso.</li>
      <li>Per collegarti a un MySQL già popolato usa invece “Verifica connessione e salva”.</li>
    </ul>

    <form method="post" action="/?p=settings" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['settings_csrf']) ?>">
      <input type="hidden" name="action" value="create_mysql_image">
      <div class="row g-3 mb-3">
        <div class="col-md-8">
          <label class="form-label" for="mysql-image-host">Hostname</label>
          <input class="form-control" id="mysql-image-host" name="mysql_image_host"
                 value="<?= e($mysqlImageForm['host']) ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label" for="mysql-image-port">Porta</label>
          <input class="form-control" id="mysql-image-port" name="mysql_image_port" type="number"
                 min="1" max="65535" value="<?= e($mysqlImageForm['port']) ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="mysql-image-user">Username</label>
          <input class="form-control" id="mysql-image-user" name="mysql_image_username"
                 value="<?= e($mysqlImageForm['username']) ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="mysql-image-password">Password</label>
          <input class="form-control" id="mysql-image-password" name="mysql_image_password" type="password"
                 value="<?= e($mysqlImageForm['password']) ?>">
        </div>
        <div class="col-12">
          <label class="form-label" for="mysql-image-database">Nuovo database</label>
          <input class="form-control font-monospace" id="mysql-image-database" name="mysql_image_database"
                 value="<?= e($mysqlImageForm['database']) ?>" required>
        </div>
      </div>
      <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" value="1" name="confirm_mysql_image"
               id="confirm-mysql-image" required>
        <label class="form-check-label" for="confirm-mysql-image">
          Confermo la creazione dello snapshot e il passaggio del database attivo a MySQL.
        </label>
      </div>
      <button class="btn btn-primary">Crea immagine e passa a MySQL</button>
    </form>
  </div>
</section>
<?php endif; ?>

<script>
(() => {
  const mysql = document.getElementById('mysql-fields');
  const sqlite = document.getElementById('sqlite-fields');
  function toggleDb() {
    const driver = document.querySelector('input[name="driver"]:checked')?.value;
    mysql.classList.toggle('d-none', driver !== 'mysql');
    sqlite.classList.toggle('d-none', driver !== 'sqlite');
  }
  document.querySelectorAll('input[name="driver"]').forEach(el => el.addEventListener('change', toggleDb));
  toggleDb();
})();
</script>
<?php layout_foot();
