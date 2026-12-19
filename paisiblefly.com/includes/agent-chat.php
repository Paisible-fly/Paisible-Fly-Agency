<?php
/**
 * Chat public — Agent AI (Pub / Site).
 * POST JSON : { agent_id: "pub"|"site", message: "...", history?: [{role,content}] }
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST requis.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

/* Anti-spam léger : 1 msg / 1.2 s par session */
$now = microtime(true);
$last = isset($_SESSION['pf_agent_chat_last']) ? (float) $_SESSION['pf_agent_chat_last'] : 0.0;
if ($last > 0 && ($now - $last) < 1.2) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Patientez une seconde…'], JSON_UNESCAPED_UNICODE);
    exit;
}
$_SESSION['pf_agent_chat_last'] = $now;

$payload = [];
$raw = file_get_contents('php://input');
if (is_string($raw) && $raw !== '') {
    $json = json_decode($raw, true);
    if (is_array($json)) {
        $payload = $json;
    }
}
if (!$payload) {
    $payload = $_POST;
}

$agentId = isset($payload['agent_id']) ? (string) $payload['agent_id'] : 'pub';
$message = trim((string) ($payload['message'] ?? ''));
if ($message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Message vide.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (mb_strlen($message, 'UTF-8') > 2000) {
    $message = mb_substr($message, 0, 2000, 'UTF-8');
}

$history = [];
if (!empty($payload['history']) && is_array($payload['history'])) {
    foreach ($payload['history'] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $role = strtolower(trim((string) ($row['role'] ?? '')));
        $content = trim((string) ($row['content'] ?? ''));
        if ($content === '' || !in_array($role, ['user', 'assistant'], true)) {
            continue;
        }
        $history[] = ['role' => $role, 'content' => $content];
        if (count($history) >= 40) {
            break;
        }
    }
}
$history[] = ['role' => 'user', 'content' => $message];

require_once dirname(__DIR__) . '/includes/PfAgentAi.php';

$cfg = null;
$configFile = dirname(__DIR__) . '/config/config.php';
if (is_file($configFile)) {
    $loaded = include $configFile;
    if (is_array($loaded)) {
        $cfg = $loaded;
    }
}

$result = PfAgentAi::chat($history, $cfg, $agentId);
http_response_code(!empty($result['success']) ? 200 : 400);
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
