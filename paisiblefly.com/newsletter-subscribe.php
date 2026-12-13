<?php
/**
 * Inscription newsletter (remplace Hostinger Reach).
 * POST JSON ou form : prenom, email
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Méthode non autorisée.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/includes/PfNewsletter.php';

$prenom = '';
$email = '';
$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
if (stripos($contentType, 'application/json') !== false) {
    $body = file_get_contents('php://input');
    $json = is_string($body) ? json_decode($body, true) : null;
    if (is_array($json)) {
        $prenom = (string) ($json['prenom'] ?? $json['name'] ?? '');
        $email = (string) ($json['email'] ?? '');
    }
} else {
    $prenom = (string) ($_POST['prenom'] ?? $_POST['name'] ?? '');
    $email = (string) ($_POST['email'] ?? '');
}

$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$result = PfNewsletter::subscribe($prenom, $email, $ip);

http_response_code(!empty($result['ok']) ? 200 : 422);
echo json_encode($result, JSON_UNESCAPED_UNICODE);
