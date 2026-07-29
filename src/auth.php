<?php
declare(strict_types=1);

/** Utente loggato (o null). */
function current_user(): ?array
{
    if (empty($_SESSION['uid'])) return null;
    return q1('SELECT id, username, ruolo, nome, attivo FROM utenti WHERE id = ? AND attivo = 1',
        [$_SESSION['uid']]);
}

/** Verifica credenziali e apre la sessione. */
function login(string $username, string $password): bool
{
    $u = q1('SELECT id, password_hash, attivo FROM utenti WHERE username = ?', [$username]);
    if (!$u || !$u['attivo'] || !password_verify($password, $u['password_hash'])) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    return true;
}

function logout(): void { $_SESSION = []; session_destroy(); }

/** Blocca l'accesso se non loggato. */
function require_login(): array
{
    $u = current_user();
    if (!$u) redirect('?p=login');
    return $u;
}

/**
 * Controllo di ruolo LATO SERVER a ogni richiesta (regola 16).
 * Nascondere un link nel frontend non e controllo di accesso.
 */
function require_role(string ...$ruoli): array
{
    $u = require_login();
    if ($u['ruolo'] === 'sistemista') {
        return $u; // il Sistemista è superuser: può fare tutto
    }
    if (!in_array($u['ruolo'], $ruoli, true)) {
        http_response_code(403);
        echo '<div style="font-family:sans-serif;padding:2rem">403 — Accesso negato per il ruolo "'
            . e(ruolo_label($u['ruolo'])) . '".</div>';
        exit;
    }
    return $u;
}
