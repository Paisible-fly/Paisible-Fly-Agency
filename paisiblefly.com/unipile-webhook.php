<?php
/**
 * Webhook Unipile — « Sur nouveau message » (WhatsApp réactif).
 *
 * URL à coller dans le dashboard Unipile :
 *   https://paisiblefly.com/unipile-webhook.php?secret=VOTRE_SECRET
 *
 * Le secret est généré dans generated/unipile.json (clé webhook_secret).
 * Mode : uniquement réponses aux messages clients (jamais de message proactif).
 */
declare(strict_types=1);

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$root = __DIR__;
$cfg = null;
$configFile = $root . '/config/config.php';
if (is_file($configFile)) {
    $loaded = include $configFile;
    if (is_array($loaded)) {
        $cfg = $loaded;
    }
}

require_once $root . '/includes/PfUnipile.php';

/**
 * Répond vite 200 pour Unipile, puis continue le traitement si possible.
 *
 * @param array<string,mixed> $payload
 */
function pf_unipile_respond_ok(array $payload = []): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(200);
    }
    echo json_encode(array_merge(['success' => true], $payload), JSON_UNESCAPED_UNICODE);
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    } else {
        if (function_exists('ob_get_level')) {
            while (ob_get_level() > 0) {
                @ob_end_flush();
            }
        }
        @flush();
    }
}

/* Health-check GET (pratique pour tester l’URL publique) */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $c = PfUnipile::loadConfig($cfg);
    $want = PfUnipile::ensureSecret($cfg);
    $got = trim((string) ($_GET['secret'] ?? ''));
    $secretOk = ($got !== '' && hash_equals($want, $got));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'service' => 'unipile-webhook',
        'mode' => 'reactive_only',
        'secret_ok' => $secretOk,
        'dsn_configured' => trim((string) ($c['dsn'] ?? '')) !== '',
        'api_key_configured' => trim((string) ($c['api_key'] ?? '')) !== '',
        'webhook_url_hint' => PfUnipile::webhookUrl($cfg),
        'message' => $secretOk
            ? 'Webhook prêt. Collez cette URL (avec secret) dans Unipile → Webhooks → Sur nouveau message.'
            : 'Ajoutez ?secret=… (voir generated/unipile.json).',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'POST requis.'], JSON_UNESCAPED_UNICODE);
    exit;
}

/* Vérification secret (query ou header) */
$want = PfUnipile::ensureSecret($cfg);
$got = trim((string) ($_GET['secret'] ?? ''));
if ($got === '') {
    $got = trim((string) ($_SERVER['HTTP_X_UNIPILE_SECRET'] ?? ''));
}
if ($got === '' || !hash_equals($want, $got)) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Secret webhook invalide.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = (string) file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $payload = $_POST;
}
if (!is_array($payload)) {
    $payload = [];
}

/*
 * ANTI-BOUCLE STRICT — dès le début, avant tout traitement IA :
 * Unipile renvoie aussi nos messages sortants (API / téléphone) dans message_received.
 * On ignore immédiatement si l’expéditeur = notre compte connecté.
 */
if (PfUnipile::isOwnMessage($payload, $cfg)) {
    PfUnipile::log(
        'EARLY_SKIP own_message is_sender='
        . json_encode($payload['is_sender'] ?? ($payload['from_me'] ?? null))
        . ' sender=' . substr((string) (($payload['sender']['attendee_provider_id'] ?? '') ?: ''), 0, 80)
        . ' chat=' . substr((string) ($payload['chat_id'] ?? ''), 0, 40),
        $cfg
    );
    /* Mémoriser l’identité du compte pour les prochains webhooks */
    $acc = trim((string) ($payload['account_id'] ?? ''));
    $info = is_array($payload['account_info'] ?? null) ? $payload['account_info'] : [];
    if ($acc !== '' && !empty($info['user_id'])) {
        PfUnipile::rememberOwnIdentity($acc, (string) $info['user_id'], $cfg);
    }
    if ($acc !== '' && !empty($info['public_identifier'])) {
        PfUnipile::rememberOwnIdentity($acc, (string) $info['public_identifier'], $cfg);
    }
    $snd = is_array($payload['sender'] ?? null) ? $payload['sender'] : [];
    if ($acc !== '' && !empty($snd['attendee_provider_id'])) {
        PfUnipile::rememberOwnIdentity($acc, (string) $snd['attendee_provider_id'], $cfg);
    }
    /*
     * Réponse d’un agent humain sur le même compte : Keyna lit en silence
     * (historique) sans répondre — pour garder le rythme de la discussion.
     * Les échos de Keyna elle-même sont filtrés via isRecentOutbound.
     */
    $ingested = false;
    try {
        $ingested = PfUnipile::ingestSilentHumanOutbound($payload, $cfg);
    } catch (Throwable $eSilent) {
        PfUnipile::log('silent_human_ingest_fail ' . $eSilent->getMessage(), $cfg);
    }
    pf_unipile_respond_ok([
        'accepted' => true,
        'skipped' => 'own_message',
        'human_ingested' => $ingested,
    ]);
    exit;
}

/* Accusé réception immédiat (évite les retries Unipile pendant le LLM) */
pf_unipile_respond_ok(['accepted' => true]);

try {
    @set_time_limit(90);
    $result = PfUnipile::handleInbound($payload, $cfg);
    PfUnipile::log(
        'handled skipped=' . (string) ($result['skipped'] ?? '')
        . ' ok=' . (!empty($result['ok']) ? '1' : '0')
        . ' chat=' . (string) ($result['chat_id'] ?? ''),
        $cfg
    );
} catch (Throwable $e) {
    PfUnipile::log('exception ' . $e->getMessage(), $cfg);
}

exit;
