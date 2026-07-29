<?php
declare(strict_types=1);
// Webhook AGEA (mock). Endpoint che il simulatore esterno chiama alla partenza merce.
// Protetto da token (regola 21: credenziale in configurazione, non nel codice).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'errore' => 'Usare POST']); exit;
}

// Token: header Authorization: Bearer <token> oppure campo _token
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : ($_POST['_token'] ?? '');

$raw = file_get_contents('php://input');
$payload = [];
if ($raw !== '' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'json')) {
    $payload = json_decode($raw, true) ?? [];
    $token = $token ?: ($payload['_token'] ?? '');
} else {
    $payload = $_POST;
}

if (!hash_equals($GLOBALS['sid_cfg']['ageaToken'], (string)$token)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'errore' => 'Token AGEA non valido']); exit;
}

$res = agea_ingest($payload);
http_response_code($res['ok'] ? 201 : 422);
echo json_encode($res);
