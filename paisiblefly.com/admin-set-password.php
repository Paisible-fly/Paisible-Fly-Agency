<?php
/**
 * Création du mot de passe administrateur — lien reçu par e-mail.
 * URL : https://paisiblefly.com/admin-set-password.php?token=…
 */
declare(strict_types=1);

$cfg = @include __DIR__ . '/config/config.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/includes/PfAdminUsers.php';

$token = '';
foreach (array('token', 'invite_token') as $key) {
    if (!isset($_GET[$key]) && !isset($_POST[$key])) {
        continue;
    }
    $raw = (string) ($_POST[$key] ?? $_GET[$key] ?? '');
    $clean = preg_replace('/[^a-f0-9]/', '', strtolower($raw)) ?? '';
    if (strlen($clean) >= 32) {
        $token = $clean;
        break;
    }
}

$error = '';
$done = false;
$user = $token !== '' ? PfAdminUsers::findByInviteToken($token, is_array($cfg) ? $cfg : null) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = PfAdminUsers::setPasswordWithToken(
        $token,
        (string) ($_POST['password'] ?? ''),
        (string) ($_POST['password2'] ?? ''),
        is_array($cfg) ? $cfg : null
    );
    if (!empty($res['ok'])) {
        $done = true;
        $user = null;
    } else {
        $error = (string) ($res['message'] ?? 'Impossible d’enregistrer le mot de passe.');
        $user = $token !== '' ? PfAdminUsers::findByInviteToken($token, is_array($cfg) ? $cfg : null) : null;
    }
} elseif ($token === '' || !$user) {
    $error = 'Lien invalide ou expiré. Demandez une nouvelle invitation.';
}

$name = is_array($user) ? trim((string) ($user['name'] ?? '')) : '';
$email = is_array($user) ? trim((string) ($user['email'] ?? '')) : '';
$loginUrl = 'https://admin.paisiblefly.com/';
?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Créer le mot de passe — Paisible Fly</title>
  <style>
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px 14px;font-family:"Segoe UI",Roboto,sans-serif;background:#061428;color:#0f172a}
    .bg{position:fixed;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none}
    .veil{position:fixed;inset:0;z-index:1;background:linear-gradient(180deg,rgba(6,18,40,.35),rgba(6,18,40,.55));pointer-events:none}
    .card{position:relative;z-index:2;width:min(460px,100%);background:#fff;border-radius:22px;padding:28px 24px;box-shadow:0 24px 60px rgba(0,0,0,.28)}
    h1{margin:0 0 6px;font-size:1.45rem;color:#0b3d6e}
    p{margin:0 0 16px;color:#475569;line-height:1.45}
    label{display:block;font-size:.82rem;font-weight:700;margin:12px 0 6px}
    input{width:100%;border:1.5px solid #dbe4ee;border-radius:12px;padding:12px 14px;font:inherit;font-size:16px}
    input:focus{outline:none;border-color:#2563eb}
    button,.go{display:inline-flex;align-items:center;justify-content:center;width:100%;margin-top:18px;border:0;border-radius:12px;background:#0b3d6e;color:#fff;font:inherit;font-weight:800;padding:13px 16px;cursor:pointer;text-decoration:none}
    .err{background:#fff1f2;color:#9f1239;border-radius:10px;padding:10px 12px;font-weight:700;font-size:.88rem}
    .ok{background:#ecfdf3;color:#166534;border-radius:10px;padding:10px 12px;font-weight:700}
  </style>
</head>
<body>
  <video class="bg" autoplay muted loop playsinline preload="auto">
    <source src="https://paisiblefly.com/passe.mp4" type="video/mp4">
  </video>
  <div class="veil" aria-hidden="true"></div>
  <form class="card" method="post" action="/admin-set-password.php" autocomplete="off">
    <h1>Créer le mot de passe</h1>
    <?php if ($done): ?>
      <p class="ok">Mot de passe créé. Vous pouvez maintenant vous connecter à l’administration.</p>
      <a class="go" href="<?= htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') ?>">Se connecter</a>
    <?php elseif ($error !== '' && !$user): ?>
      <p class="err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php else: ?>
      <p>Bonjour<?= $name !== '' ? ' ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') : '' ?><?= $email !== '' ? ' (' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . ')' : '' ?>. Choisissez le mot de passe de votre compte administrateur.</p>
      <?php if ($error !== ''): ?><p class="err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
      <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <label for="password">Mot de passe</label>
      <input id="password" name="password" type="password" minlength="8" required autocomplete="new-password">
      <label for="password2">Confirmer le mot de passe</label>
      <input id="password2" name="password2" type="password" minlength="8" required autocomplete="new-password">
      <button type="submit">Enregistrer le mot de passe</button>
    <?php endif; ?>
  </form>
  <script>
  var v = document.querySelector('.bg');
  if (v) { v.muted = true; v.play().catch(function () {}); }
  </script>
</body>
</html>
