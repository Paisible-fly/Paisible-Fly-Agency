<?php
/**
 * Sert la photo d'identité liée à un n° de dossier.
 * Sources : uploads/B-XXX-XXX.*  →  scan uploads  →  JPEG extrait du PDF.
 */

$dossier = strtoupper(trim((string) ($_GET['dossier'] ?? '')));
if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
    http_response_code(400);
    exit('Dossier invalide');
}

$root = dirname(__DIR__);
$uploadsDir = $root . '/uploads';
$generatedDir = $root . '/generated';

$configFile = $root . '/config/config.php';
if (is_file($configFile)) {
    try {
        $config = require $configFile;
        if (!empty($config['paths']['uploads'])) {
            $uploadsDir = $config['paths']['uploads'];
        }
        if (!empty($config['paths']['generated'])) {
            $generatedDir = $config['paths']['generated'];
        }
    } catch (Throwable $e) {
        // chemins par défaut
    }
}

$uploadsDir = rtrim(str_replace('\\', '/', $uploadsDir), '/');
$generatedDir = rtrim(str_replace('\\', '/', $generatedDir), '/');

/* ---- 1) uploads/B-XXX-XXX.ext ---- */
foreach (['jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG'] as $ext) {
    $path = $uploadsDir . '/' . $dossier . '.' . $ext;
    if (!is_file($path)) {
        continue;
    }
    $mime = (strtolower($ext) === 'png') ? 'image/png' : 'image/jpeg';
    header('Content-Type: ' . $mime);
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

/* ---- 2) Scan uploads contenant le n° dossier ---- */
if (is_dir($uploadsDir)) {
    foreach (@scandir($uploadsDir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        if (!preg_match('/\.(jpe?g|png)$/i', $entry)) {
            continue;
        }
        if (stripos($entry, $dossier) === false) {
            continue;
        }
        $path = $uploadsDir . '/' . $entry;
        $mime = preg_match('/\.png$/i', $entry) ? 'image/png' : 'image/jpeg';
        header('Content-Type: ' . $mime);
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
}

/* ---- 3) Extraction JPEG depuis le PDF accuse_ ---- */
$pdfPath = null;
$patterns = [
    $generatedDir . '/accuse_' . $dossier . '_*.pdf',
    $generatedDir . '/accuse_' . $dossier . '*.pdf',
];
foreach ($patterns as $pattern) {
    $files = glob($pattern) ?: [];
    if ($files) {
        $pdfPath = $files[0];
        break;
    }
}
if (!$pdfPath && is_dir($generatedDir)) {
    foreach (@scandir($generatedDir) ?: [] as $entry) {
        if (stripos($entry, 'accuse_') === 0 && stripos($entry, $dossier) !== false && preg_match('/\.pdf$/i', $entry)) {
            $pdfPath = $generatedDir . '/' . $entry;
            break;
        }
    }
}

if ($pdfPath && is_file($pdfPath)) {
    $raw = @file_get_contents($pdfPath);
    if ($raw !== false) {
        $best = null;
        $bestLen = 0;
        $offset = 0;
        $len = strlen($raw);
        while ($offset < $len) {
            $start = strpos($raw, "\xFF\xD8\xFF", $offset);
            if ($start === false) {
                break;
            }
            $end = strpos($raw, "\xFF\xD9", $start + 3);
            if ($end === false) {
                break;
            }
            $chunkLen = $end - $start + 2;
            if ($chunkLen >= 3000 && $chunkLen > $bestLen) {
                $best = substr($raw, $start, $chunkLen);
                $bestLen = $chunkLen;
            }
            $offset = $end + 2;
        }
        if ($best !== null) {
            header('Content-Type: image/jpeg');
            header('Cache-Control: private, max-age=3600');
            header('X-Content-Type-Options: nosniff');
            echo $best;
            exit;
        }
    }
}

http_response_code(404);
exit('Photo introuvable');
