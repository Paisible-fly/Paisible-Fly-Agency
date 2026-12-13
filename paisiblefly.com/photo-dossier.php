<?php
/**
 * Sert la photo d'identité liée à un n° de dossier.
 * Priorité :
 *   1) generated/photos/B-XXX-XXX.*
 *   2) Candidatures/.../B-XXX-XXX.*
 *   3) connexion/B-XXX-XXX/B-XXX-XXX.*
 *   4) uploads/B-XXX-XXX.*
 */
$dossier = strtoupper(trim((string) ($_GET['dossier'] ?? '')));
if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
    http_response_code(400);
    exit('Dossier invalide');
}

$root = dirname(__DIR__);
$uploadsDir = $root . '/uploads';
$generatedDir = $root . '/generated';
$connexionDir = $root . '/connexion';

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
        if (!empty($config['paths']['connexion'])) {
            $connexionDir = $config['paths']['connexion'];
        }
        if (!empty($config['paths']['root'])) {
            $root = $config['paths']['root'];
        }
    } catch (Throwable $e) {
        // chemins par défaut
    }
}

$uploadsDir = rtrim(str_replace('\\', '/', $uploadsDir), '/');
$generatedDir = rtrim(str_replace('\\', '/', $generatedDir), '/');
$connexionDir = rtrim(str_replace('\\', '/', $connexionDir), '/');
$root = rtrim(str_replace('\\', '/', $root), '/');

$archiveLib = $root . '/includes/CandidatureArchive.php';
if (!is_file($archiveLib)) {
    $archiveLib = dirname(__DIR__) . '/includes/CandidatureArchive.php';
}
if (is_file($archiveLib)) {
    require_once $archiveLib;
}

function pf_serve_photo_file(string $path): void
{
    if (!is_file($path)) {
        return;
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = ($ext === 'png') ? 'image/png' : 'image/jpeg';
    header('Content-Type: ' . $mime);
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    exit;
}

function pf_find_named_photo(string $dir, string $dossier): ?string
{
    if ($dir === '' || !is_dir($dir)) {
        return null;
    }
    foreach (['jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG'] as $ext) {
        $path = $dir . '/' . $dossier . '.' . $ext;
        if (is_file($path)) {
            return $path;
        }
    }
    foreach (@scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        if (!preg_match('/\.(jpe?g|png)$/i', $entry)) {
            continue;
        }
        if (stripos($entry, $dossier) === false) {
            continue;
        }
        return $dir . '/' . $entry;
    }
    return null;
}

/* ---- 1) generated/photos (écrit par update-photo-dossier) ---- */
$p = pf_find_named_photo($generatedDir . '/photos', $dossier);
if ($p) {
    pf_serve_photo_file($p);
}

/* ---- 2) Candidatures/ ---- */
if (function_exists('findCandidatureFolder') && function_exists('findCandidaturePhotoPath')) {
    $folder = findCandidatureFolder($root, $dossier);
    if ($folder) {
        $photoPath = findCandidaturePhotoPath($folder, $dossier);
        if ($photoPath && is_file($photoPath)) {
            pf_serve_photo_file($photoPath);
        }
    }
}

/* ---- 3) connexion/B-XXX-XXX/ ---- */
$p = pf_find_named_photo($connexionDir . '/' . $dossier, $dossier);
if ($p) {
    pf_serve_photo_file($p);
}

/* ---- 4) uploads/B-XXX-XXX.ext ---- */
$p = pf_find_named_photo($uploadsDir, $dossier);
if ($p) {
    pf_serve_photo_file($p);
}

http_response_code(404);
header('Cache-Control: no-store');
exit('Photo introuvable');
