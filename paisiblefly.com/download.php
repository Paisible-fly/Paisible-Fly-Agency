<?php
/**
 * Téléchargement sécurisé du PDF d'accusé de réception
 */

$token = isset($_GET['token']) ? preg_replace('/[^a-f0-9]/', '', $_GET['token']) : '';
if (strlen($token) !== 32) {
    http_response_code(400);
    exit('Lien invalide.');
}

$tokenFile = __DIR__ . '/generated/.token_' . $token;
if (!file_exists($tokenFile)) {
    http_response_code(404);
    exit('Fichier introuvable.');
}

$meta = json_decode((string) file_get_contents($tokenFile), true);
$pdfPath = isset($meta['pdf']) ? $meta['pdf'] : '';
$expires = isset($meta['expires']) ? (int) $meta['expires'] : 0;

if ($expires < time() || !is_file($pdfPath)) {
    @unlink($tokenFile);
    http_response_code(410);
    exit('Lien expiré.');
}

$filename = 'Accuse_Reception_' . basename($pdfPath);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) . '"');
header('Content-Length: ' . filesize($pdfPath));
header('Cache-Control: no-store');

readfile($pdfPath);
exit;
