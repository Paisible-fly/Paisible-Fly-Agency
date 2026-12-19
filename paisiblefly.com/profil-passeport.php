<?php
/**
 * Exemple photo format passeport — servi en image pour les e-mails / WhatsApp
 * URL : https://paisiblefly.com/profil-passeport.php
 */
$root = __DIR__;
$candidates = [
    $root . '/assets/images/profil-passeport.jpg',
    $root . '/assets/images/profil-passeport.jpeg',
    $root . '/assets/images/profil-passeport.png',
    $root . '/profil-passeport.jpg',
    $root . '/profil-passeport.png',
];

foreach ($candidates as $path) {
    if (!is_file($path)) {
        continue;
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = ($ext === 'png') ? 'image/png' : 'image/jpeg';
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=86400');
    readfile($path);
    exit;
}

/* Fallback : portrait 35×45 généré (fond uni clair) */
$w = 350;
$h = 450;
$im = imagecreatetruecolor($w, $h);
$bg = imagecolorallocate($im, 232, 236, 241);
$skin = imagecolorallocate($im, 224, 186, 150);
$hair = imagecolorallocate($im, 60, 45, 35);
$shirt = imagecolorallocate($im, 30, 64, 120);
imagefilledrectangle($im, 0, 0, $w, $h, $bg);
imagefilledellipse($im, (int) ($w / 2), 170, 160, 190, $skin);
imagefilledellipse($im, (int) ($w / 2), 110, 170, 100, $hair);
imagefilledellipse($im, (int) ($w / 2), 420, 220, 200, $shirt);
header('Content-Type: image/jpeg');
header('Cache-Control: public, max-age=3600');
imagejpeg($im, null, 85);
imagedestroy($im);
