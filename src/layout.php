<?php
declare(strict_types=1);
/**
 * Layout condiviso: sidebar sinistra dinamica (per ruolo), responsive.
 * Su >= md la sidebar è fissa; sotto md diventa un offcanvas col pulsante hamburger.
 * Uso:
 *   layout_head('Titolo', $user);   // $user null -> pagina senza sidebar (login)
 *   ... contenuto ...
 *   layout_foot();
 */
function layout_head(string $titolo, ?array $user = null): void
{
    $app = e($GLOBALS['sid_cfg']['appTitle']);
    $cur = $_GET['p'] ?? 'dashboard';
    $f = flash();
    $GLOBALS['sid_has_sidebar'] = (bool)$user;
    ?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titolo) ?> · <?= $app ?></title>
<link rel="stylesheet" href="/assets/bootstrap.min.css">
<style>
  :root{ --sid-w: 240px; }
  /* !important: sopra md, .offcanvas-md di Bootstrap azzera lo sfondo dell'offcanvas */
  .sid-side{ background:#1f2937 !important; color:#e5e7eb; }
  .sid-side .nav-link{ color:#cbd5e1; border-radius:.4rem; }
  .sid-side .nav-link:hover{ background:#374151; color:#fff; }
  .sid-side .nav-link.active{ background:#2563eb; color:#fff; }
  .sid-brand b{ letter-spacing:.08em; }
  @media (min-width:768px){
    .sid-side{ position:fixed; top:0; left:0; width:var(--sid-w); height:100vh; overflow-y:auto; }
    .sid-main{ margin-left:var(--sid-w); }
  }
  table{ vertical-align:middle; }
</style>
</head>
<body>
<?php if (!$user): ?>
  <div class="container py-5">
  <?php if ($f): ?><div class="alert alert-<?= e($f['tipo']) ?>"><?= e($f['msg']) ?></div><?php endif; ?>
<?php return; endif; ?>

<!-- Topbar mobile -->
<nav class="navbar navbar-dark bg-dark d-md-none sticky-top">
  <div class="container-fluid">
    <button class="navbar-toggler" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="Menu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <span class="navbar-brand sid-brand mb-0"><b>SIDEREAL</b></span>
    <a class="btn btn-sm btn-outline-light" href="/?p=logout">Esci</a>
  </div>
</nav>

<!-- Sidebar (offcanvas sotto md, fissa da md in su) -->
<div class="offcanvas-md offcanvas-start sid-side text-white" tabindex="-1" id="sidebar">
  <div class="offcanvas-header border-bottom border-secondary">
    <span class="sid-brand fs-5"><b>SIDEREAL</b></span>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#sidebar"></button>
  </div>
  <div class="offcanvas-body d-flex flex-column p-0">
    <div class="p-3 border-bottom border-secondary d-none d-md-block">
      <div class="sid-brand fs-4"><b>SIDEREAL</b></div>
      <small class="text-secondary">Prototipo TRL-4</small>
    </div>
    <ul class="nav nav-pills flex-column p-2 gap-1">
      <?php foreach (nav_links($user['ruolo']) as $p => $label): ?>
        <li class="nav-item">
          <a class="nav-link <?= $p === $cur ? 'active' : '' ?>" href="/?p=<?= e($p) ?>"><?= e($label) ?></a>
        </li>
      <?php endforeach; ?>
      <li class="nav-item">
        <a class="nav-link" href="/doc/" target="_blank" rel="noopener">Documentazione ↗</a>
      </li>
    </ul>
    <div class="mt-auto p-3 border-top border-secondary small">
      <div class="fw-semibold"><?= e($user['nome']) ?></div>
      <div class="text-secondary mb-2"><?= e(ruolo_label($user['ruolo'])) ?></div>
      <a class="btn btn-sm btn-outline-light w-100" href="/?p=logout">Esci</a>
    </div>
  </div>
</div>

<main class="sid-main">
  <div class="container-fluid p-3 p-md-4" style="max-width:1100px">
  <?php if ($f): ?><div class="alert alert-<?= e($f['tipo']) ?>"><?= e($f['msg']) ?></div><?php endif; ?>
<?php
}

/**
 * Voci di menu per ruolo (chiave = pagina ?p=..., valore = etichetta).
 * "Dinamica": cambia col ruolo. L'accesso è comunque verificato lato server.
 */
function nav_links(string $ruolo): array
{
    $links = ['dashboard' => 'Cruscotto'];
    switch ($ruolo) {
        case 'segreteria':
            $links += ['nuclei'=>'Nuclei', 'agea'=>'Simula AGEA', 'carichi'=>'Carichi', 'broadcast'=>'Broadcast'];
            break;
        case 'admin':
            $links += ['nuclei'=>'Nuclei', 'agea'=>'Simula AGEA', 'carichi'=>'Carichi', 'coefficienti'=>'Coefficienti', 'utenti'=>'Utenti'];
            break;
        case 'sistemista': // superuser: vede tutto
            $links += ['nuclei'=>'Nuclei', 'agea'=>'Simula AGEA', 'carichi'=>'Carichi', 'broadcast'=>'Broadcast',
                       'coefficienti'=>'Coefficienti', 'utenti'=>'Utenti', 'volontario'=>'Lista Odierna',
                       'settings'=>'Settings', 'install'=>'Installazione'];
            break;
        case 'volontario':
            $links += ['volontario'=>'Lista Odierna'];
            break;
    }
    return $links;
}

function layout_foot(): void
{
    if (!empty($GLOBALS['sid_has_sidebar'])) {
        echo "\n  </div>\n</main>\n";
    } else {
        echo "\n  </div>\n"; // container della pagina senza sidebar
    }
    ?>
<script src="/assets/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
}
