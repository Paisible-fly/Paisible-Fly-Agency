<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $life = 60 * 60 * 24 * 365 * 10;
    ini_set('session.gc_maxlifetime', (string) $life);
    ini_set('session.cookie_lifetime', (string) $life);
    session_set_cookie_params([
        'lifetime' => $life,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$agent = '';
$user = $_SESSION['pf_work_user'] ?? null;
if (is_array($user)) {
    $code = strtoupper(trim((string) ($user['code'] ?? '')));
    if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $code)) {
        $agent = $code;
    }
}
$src = 'https://paisiblefly.com/tombola-visa/?embed=work&v=11';
if ($agent !== '') {
    $src .= '&agent=' . rawurlencode($agent);
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tombola Visa — Paisible Fly</title>
  <style>
    html,body{margin:0;height:100%;background:#fff}
    iframe{position:fixed;inset:0;width:100%;height:100%;border:0}
  </style>
</head>
<body>
  <iframe src="<?= htmlspecialchars($src, ENT_QUOTES, 'UTF-8') ?>" title="Tombola Visa" allow="web-share; clipboard-write"></iframe>
</body>
</html>
