<?php
/**
 * Webhook Messenger + Instagram (page Facebook).
 * URL : https://paisiblefly.com/meta-page-webhook.php
 */
declare(strict_types=1);

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/includes/PfMetaPage.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['diag']) && (string) $_GET['diag'] === 'keyna') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(PfMetaPage::hookDiag(), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $mode = (string) ($_GET['hub_mode'] ?? ($_GET['hub.mode'] ?? ''));
    $token = (string) ($_GET['hub_verify_token'] ?? ($_GET['hub.verify_token'] ?? ''));
    $challenge = (string) ($_GET['hub_challenge'] ?? ($_GET['hub.challenge'] ?? ''));
    $ok = PfMetaPage::verifyChallenge($mode, $token, $challenge);
    if ($ok !== null) {
        header('Content-Type: text/plain; charset=utf-8');
        echo $ok;
        exit;
    }
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Verify token invalide.';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$raw = (string) file_get_contents('php://input');
/* Ne bloque plus sur signature manquante si le secret n’est pas configuré (signatureOk gère déjà). */
if (!PfMetaPage::signatureOk($raw)) {
    http_response_code(403);
    exit;
}
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $payload = array();
}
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
    PfMetaPage::handleWebhook($payload);
} catch (Throwable $e) {
    @file_put_contents(__DIR__ . '/generated/meta-page-hook.log', date('c') . ' ' . $e->getMessage() . "\n", FILE_APPEND);
}
