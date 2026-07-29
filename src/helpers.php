<?php
declare(strict_types=1);

/** Escape HTML per output (anti-XSS di base). */
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function redirect(string $to): never { header('Location: ' . $to); exit; }

/** Flash message one-shot. */
function flash(?string $msg = null, string $tipo = 'info'): ?array
{
    if ($msg !== null) { $_SESSION['flash'] = ['msg' => $msg, 'tipo' => $tipo]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}

/** Etichette leggibili per i ruoli e gli stati. */
function ruolo_label(string $r): string
{
    return [
        'sistemista'  => 'Sistemista',
        'admin'       => 'Amministratore ETS',
        'segreteria'  => 'Segreteria',
        'volontario'  => 'Volontario',
    ][$r] ?? $r;
}
