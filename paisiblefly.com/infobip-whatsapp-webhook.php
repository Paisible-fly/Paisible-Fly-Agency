<?php
/**
 * Webhook Infobip WhatsApp (inbound MO).
 *
 * URL à coller dans Infobip (Notify / inbound WhatsApp) :
 *   https://paisiblefly.com/infobip-whatsapp-webhook.php?secret=VOTRE_SECRET
 *
 * Le secret est généré / affiché dans Admin → Messages → WhatsApp Infobip
 * (ou Admin → API → Infobip → section WhatsApp).
 *
 * GET ?ping=1 → ok
 * POST JSON { results: [ ... ] } → stocke dans l’inbox admin
 */
declare(strict_types=1);

header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/includes/PfInfobipWhatsApp.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET' && isset($_GET['ping'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'ok';
    exit;
}

if ($method === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => true,
        'service' => 'infobip-whatsapp-webhook',
        'hint' => 'Configurez cette URL (avec ?secret=…) comme notify URL WhatsApp dans Infobip. POST uniquement pour les messages.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Method Not Allowed';
    exit;
}

$expected = PfInfobipWhatsApp::ensureSecret(null);
$got = trim((string) ($_GET['secret'] ?? ''));
if ($got === '') {
    $got = trim((string) ($_SERVER['HTTP_X_IB_SECRET'] ?? ''));
}
if ($got === '' || !hash_equals($expected, $got)) {
    PfInfobipWhatsApp::log('AUTH_FAIL secret_len=' . strlen($got));
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Secret invalide.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$payload = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
if (!is_array($payload)) {
    PfInfobipWhatsApp::log('BAD_JSON len=' . (is_string($raw) ? strlen($raw) : 0));
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'JSON invalide.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $n = PfInfobipWhatsApp::ingestWebhook($payload, null);
    PfInfobipWhatsApp::log('OK ingested=' . $n . ' bytes=' . strlen((string) $raw));
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'ingested' => $n], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    PfInfobipWhatsApp::log('ERR ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Erreur serveur.'], JSON_UNESCAPED_UNICODE);
}
