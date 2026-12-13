<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
$agent = strtoupper(trim((string) ($_GET['agent'] ?? '')));
$agentOk = (bool) preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent);
$nif = 'https://paisiblefly.com/nif.php?from=iframe&embed=work' . ($agentOk ? '&agent=' . rawurlencode($agent) : '');
$items = [
    ['Demande Passeport', 'fa-passport', 'https://paisiblefly.com/passeport.php?from=iframe&embed=work'],
    ['Demande Visa', 'fa-stamp', 'https://paisiblefly.com/reservez-voyage.php?from=iframe&embed=work'],
    ['Demande NIF', 'fa-id-card', $nif],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Autres — Paisible Fly</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <style>
    body{margin:0;font-family:Segoe UI,Arial,sans-serif;background:#f4f7fb;color:#0f172a}
    .wrap{max-width:720px;margin:0 auto;padding:28px 16px 40px}
    h1{margin:0 0 16px;font-size:clamp(1.4rem,4vw,1.8rem);color:#0b3d6e}
    a{display:flex;align-items:center;gap:14px;margin:0 0 12px;padding:16px 18px;background:#fff;border-radius:18px;text-decoration:none;color:#0b3d6e;font-weight:800;box-shadow:0 12px 28px rgba(17,24,39,.06)}
    a i{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;background:#dbeafe;color:#1d4ed8}
  </style>
</head>
<body>
  <div class="wrap">
    <h1>Autres</h1>
    <?php foreach ($items as $item): ?>
      <a href="<?= htmlspecialchars($item[2], ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid <?= htmlspecialchars($item[1], ENT_QUOTES, 'UTF-8') ?>"></i><?= htmlspecialchars($item[0], ENT_QUOTES, 'UTF-8') ?></a>
    <?php endforeach; ?>
  </div>
</body>
</html>
