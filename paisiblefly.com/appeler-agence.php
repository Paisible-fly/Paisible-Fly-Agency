<?php
/**
 * Page ouverte par le bouton WhatsApp « Appelez l'agence ».
 * WhatsApp n'accepte qu'une adresse https dans le bouton ; cette page lance l'appel.
 */
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
$tel = '+243844444486';
$shown = '+243 84 444 4486';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Appeler Paisible Fly</title>
  <meta http-equiv="refresh" content="0;url=tel:<?= htmlspecialchars($tel, ENT_QUOTES, 'UTF-8') ?>">
  <style>
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0b3d6e;font-family:Segoe UI,sans-serif;color:#fff}
    a{display:inline-block;background:#16a34a;color:#fff;text-decoration:none;font-weight:800;font-size:1.15rem;padding:16px 28px;border-radius:14px}
    p{text-align:center;line-height:1.5}
  </style>
</head>
<body>
  <p>
    Paisible Fly – Agency<br>
    <a href="tel:<?= htmlspecialchars($tel, ENT_QUOTES, 'UTF-8') ?>">Appelez l'agence <?= htmlspecialchars($shown, ENT_QUOTES, 'UTF-8') ?></a>
  </p>
</body>
</html>
