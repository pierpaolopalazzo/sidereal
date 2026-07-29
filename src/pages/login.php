<?php
declare(strict_types=1);
if (current_user()) redirect('/?p=dashboard');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim($_POST['username'] ?? '');
    $pw = (string)($_POST['password'] ?? '');
    if (login($u, $pw)) {
        redirect('/?p=dashboard');
    }
    flash('Credenziali non valide.', 'danger');
    redirect('/?p=login');
}

layout_head('Accesso');
?>
<div class="row justify-content-center">
  <div class="col-md-4">
    <h1 class="h4 mb-3">Accesso</h1>
    <form method="post" action="/?p=login">
      <div class="mb-3">
        <label class="form-label">Utente</label>
        <input class="form-control" name="username" autofocus required>
      </div>
      <div class="mb-3">
        <label class="form-label">Password</label>
        <input class="form-control" type="password" name="password" required>
      </div>
      <button class="btn btn-primary w-100">Entra</button>
    </form>
    <div class="mt-4 small text-muted">
      Demo: <code>segreteria</code>, <code>admin</code>, <code>volontario</code>, <code>sistemista</code> · password <code>demo1234</code>
    </div>
  </div>
</div>
<?php layout_foot();
