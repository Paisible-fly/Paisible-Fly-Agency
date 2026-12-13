<?php
/**
 * Sert un fichier de base de connaissance Agent AI.
 * GET ?agent=site|pub&f=filename
 */
declare(strict_types=1);

$agent = isset($_GET['agent']) ? strtolower(trim((string) $_GET['agent'])) : 'site';
$agent = ($agent === 'pub') ? 'pub' : 'site';
$file = isset($_GET['f']) ? basename((string) $_GET['f']) : '';
if ($file === '' || !preg_match('/^[a-zA-Z0-9_\-.]+$/', $file)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Fichier invalide.';
    exit;
}

require_once dirname(__DIR__) . '/includes/PfAgentAi.php';
$path = PfAgentAi::filesDir(null, $agent) . '/' . $file;
if (!is_file($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Introuvable.';
    exit;
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$map = [
    'pdf' => 'application/pdf',
    'txt' => 'text/plain; charset=utf-8',
    'csv' => 'text/csv; charset=utf-8',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'rtf' => 'application/rtf',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'gif' => 'image/gif',
];
$mime = $map[$ext] ?? 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
