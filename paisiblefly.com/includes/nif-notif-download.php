<?php
/**
 * Téléchargement public de la notification NIF (PDF).
 * URL : /api/nif-notif-download.php?code=N-XXX-XXX
 * Hors rewrite shell → téléchargement fiable (iframe / mobile).
 */
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

$codeRaw = (string) ($_GET['code'] ?? $_POST['code'] ?? '');
if ($codeRaw === '') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Code manquant.';
    exit;
}

require_once dirname(__DIR__) . '/includes/PfNifStore.php';

$code = PfNifStore::normalizeCode($codeRaw);
if (!preg_match('/^N-\d{3}-\d{3}$/', $code)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Référence invalide.';
    exit;
}

$file = PfNifStore::resolveFile($code, 'notif');

/* Secours : chercher le fichier même si le chemin payload est obsolète */
if (!$file) {
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
    $guess = PfNifStore::dataDir() . '/notifications/' . $safe . '-notification.pdf';
    if (is_file($guess) && is_readable($guess)) {
        $file = [
            'path' => $guess,
            'mime' => 'application/pdf',
            'filename' => 'Notification-NIF-' . $code . '.pdf',
        ];
    }
}

if (!$file || empty($file['path']) || !is_file($file['path'])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Notification PDF introuvable pour ' . $code . '.';
    exit;
}

$path = (string) $file['path'];
$filename = (string) ($file['filename'] ?? ('Notification-NIF-' . $code . '.pdf'));
$filename = preg_replace('/[^A-Za-z0-9._\-]+/', '_', $filename) ?: ('Notification-NIF-' . $code . '.pdf');
$size = filesize($path);

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/pdf');
header('Content-Transfer-Encoding: binary');
header('Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
if ($size !== false) {
    header('Content-Length: ' . (string) $size);
}
readfile($path);
exit;
