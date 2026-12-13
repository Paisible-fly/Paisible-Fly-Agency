<?php
/**
 * Webhook TikTok for Developers — URL de rappel.
 * À coller dans TikTok → Webhooks → URL de rappel :
 *   https://paisiblefly.com/webhook.php
 *
 * TikTok envoie des POST JSON signés (en-tête TikTok-Signature).
 * Réponse immédiate HTTP 200 requise.
 */
declare(strict_types=1);

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$cfg = @include __DIR__ . '/config/config.php';
if (!is_array($cfg)) {
    $cfg = [];
}
require_once __DIR__ . '/includes/PfTikTok.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

/* Health-check / ouverture navigateur */
if ($method === 'GET' || $method === 'HEAD') {
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'OK';
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Method Not Allowed';
    exit;
}

$raw = (string) file_get_contents('php://input');
if (strlen($raw) > 512000) {
    http_response_code(413);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Payload too large';
    exit;
}

$sigHeader = '';
if (!empty($_SERVER['HTTP_TIKTOK_SIGNATURE'])) {
    $sigHeader = (string) $_SERVER['HTTP_TIKTOK_SIGNATURE'];
} elseif (function_exists('getallheaders')) {
    $headers = getallheaders();
    if (is_array($headers)) {
        foreach ($headers as $k => $v) {
            if (strcasecmp((string) $k, 'TikTok-Signature') === 0) {
                $sigHeader = (string) $v;
                break;
            }
        }
    }
}

$creds = PfTikTok::load($cfg);
$secret = trim((string) ($creds['client_secret'] ?? ''));
$verify = ['ok' => false, 'reason' => 'skipped', 'timestamp' => 0];
if ($secret !== '' && $sigHeader !== '') {
    $verify = PfTikTok::verifyWebhookSignature($raw, $sigHeader, $secret);
} elseif ($secret === '') {
    $verify = ['ok' => false, 'reason' => 'secret_not_configured', 'timestamp' => 0];
} elseif ($sigHeader === '') {
    /* Ping « URL de test » : accepter sans signature pour valider l’URL dans le portail */
    $verify = ['ok' => true, 'reason' => 'no_signature_test', 'timestamp' => 0];
}

$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $payload = [
        'event' => 'raw.invalid_json',
        'raw' => substr($raw, 0, 2000),
    ];
}

$ip = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
if (strpos($ip, ',') !== false) {
    $ip = trim(explode(',', $ip)[0]);
}

PfTikTok::appendWebhookEvent($payload, [
    'verified' => !empty($verify['ok']),
    'verify_reason' => (string) ($verify['reason'] ?? ''),
    'ip' => $ip,
    'raw_preview' => substr($raw, 0, 400),
    'event' => (string) ($payload['event'] ?? ''),
], $cfg);

if (is_file(__DIR__ . '/includes/PfSocialInbox.php')) {
    require_once __DIR__ . '/includes/PfSocialInbox.php';
    PfSocialInbox::ingestTikTokWebhook($payload, $cfg);
}

/* Keyna auto-réponse sur DM TikTok entrants (même logique que Unipile WA/IG/TG/Messenger). */
try {
    PfTikTok::maybeReplyWithKeyna($payload, $cfg);
} catch (Throwable $e) {
    PfTikTok::appendWebhookEvent([
        'event' => 'keyna.tiktok.error',
        'error' => $e->getMessage(),
    ], [
        'verified' => !empty($verify['ok']),
        'ip' => $ip,
    ], $cfg);
}

/*
 * Toujours 200 pour éviter les retries agressifs TikTok une fois l’URL enregistrée.
 * Les événements non signés restent loggés avec verified=0 pour audit.
 */
http_response_code(200);
header('Content-Type: text/plain; charset=utf-8');
echo 'OK';
exit;
