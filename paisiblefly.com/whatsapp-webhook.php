<?php
/**
 * Webhook WhatsApp Cloud API (Meta) — Keyna répond comme via Unipile.
 * URL : https://paisiblefly.com/whatsapp-webhook.php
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

require_once $root . '/includes/PfWhatsAppMeta.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['diag']) && (string) $_GET['diag'] === 'keyna') {
        if (is_file($root . '/includes/PfMetaPage.php')) {
            require_once $root . '/includes/PfMetaPage.php';
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            class_exists('PfMetaPage', false) ? PfMetaPage::hookDiag() : array('ok' => false, 'file' => 'whatsapp-webhook'),
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }
    $mode = (string) ($_GET['hub_mode'] ?? ($_GET['hub.mode'] ?? ''));
    $token = (string) ($_GET['hub_verify_token'] ?? ($_GET['hub.verify_token'] ?? ''));
    $challenge = (string) ($_GET['hub_challenge'] ?? ($_GET['hub.challenge'] ?? ''));
    $ok = PfWhatsAppMeta::verifyWebhookChallenge($mode, $token, $challenge);
    if ($ok === null && is_file($root . '/includes/PfMetaPage.php')) {
        require_once $root . '/includes/PfMetaPage.php';
        if (class_exists('PfMetaPage', false)) {
            $ok = PfMetaPage::verifyChallenge($mode, $token, $challenge);
        }
    }
    if ($ok !== null) {
        header('Content-Type: text/plain; charset=utf-8');
        echo $ok;
        exit;
    }
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array(
        'success' => false,
        'service' => 'whatsapp-webhook',
        'keyna' => true,
        'message' => 'Verify token invalide.',
        'webhook_url' => PfWhatsAppMeta::webhookUrl(),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

@ignore_user_abort(true);
@set_time_limit(90);

$raw = (string) file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $payload = array();
}

$object = strtolower(trim((string) ($payload['object'] ?? '')));
if (($object === 'page' || $object === 'instagram') && is_file($root . '/includes/PfMetaPage.php')) {
    require_once $root . '/includes/PfMetaPage.php';
    /* ACK immédiat Meta, puis Keyna (évite timeout / double envoi Meta AI). */
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(200);
    }
    echo '{"success":true,"keyna":"messenger"}';
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        @litespeed_finish_request();
    } else {
        @ob_end_flush();
        @flush();
    }
    @ignore_user_abort(true);
    @set_time_limit(90);
    try {
        if (class_exists('PfMetaPage', false)) {
            PfMetaPage::handleWebhook($payload);
        }
    } catch (Throwable $ePage) {
        @file_put_contents($root . '/generated/meta-page-hook.log', date('c') . ' ' . $ePage->getMessage() . "\n", FILE_APPEND);
    }
    exit;
}

/* Accusé immédiat : Meta coupe le webhook des deux numéros si la réponse de Keyna tarde. */
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(200);
}
echo '{"success":true,"keyna":true}';
if (function_exists('fastcgi_finish_request')) {
    @fastcgi_finish_request();
} elseif (function_exists('litespeed_finish_request')) {
    @litespeed_finish_request();
} else {
    @ob_end_flush();
    @flush();
}
@ignore_user_abort(true);
@set_time_limit(120);

try {
    PfWhatsAppMeta::keepLinesAlive();
    PfWhatsAppMeta::handleWebhook($payload, $cfg);
} catch (Throwable $e) {
    $log = $root . '/generated/whatsapp-meta-keyna.log';
    @file_put_contents($log, date('c') . ' webhook ' . $e->getMessage() . "\n", FILE_APPEND);
}
exit;
