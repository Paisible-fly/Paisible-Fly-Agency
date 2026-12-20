<?php
/**
 * Espace utilisateur — inscription / connexion OTP (iframe).
 */
require_once __DIR__ . '/includes/PfEspaceUsers.php';
PfEspaceUsers::bootSession();
if (is_file(__DIR__ . '/includes/pf-loader.php')) {
    require_once __DIR__ . '/includes/pf-loader.php';
}
$pfDialFile = __DIR__ . '/includes/PfDialCodes.php';
if (is_file($pfDialFile)) {
    require_once $pfDialFile;
}
if (!class_exists('PfDialCodes', false)) {
    class PfDialCodes
    {
        public static function all(): array
        {
            return array(array('iso' => 'CD', 'dial' => '+243', 'name' => 'RD Congo'));
        }
    }
}

$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');

if (isset($_GET['esp_rdv']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $actGet = strtolower(trim((string) ($_GET['action'] ?? '')));
    if (in_array($actGet, array('slots', 'meta'), true) && is_file(__DIR__ . '/api/espace-rdv.php')) {
        require __DIR__ . '/api/espace-rdv.php';
        exit;
    }
}

if (isset($_GET['esp_otp']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    if (is_file(__DIR__ . '/api/espace-auth.php')) {
        require __DIR__ . '/api/espace-auth.php';
        exit;
    }
}

if (!$pfInIframe && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !isset($_GET['esp_rdv'])) {
    $pfShell = __DIR__ . '/includes/PfOpenInShell.php';
    if (is_file($pfShell)) {
        require_once $pfShell;
        if (function_exists('pfOpenInSiteShell')) {
            pfOpenInSiteShell('utilisateurs');
        }
    }
}

$view = strtolower(trim((string) ($_GET['view'] ?? 'signup')));
if (!in_array($view, ['signup', 'login', 'forgot', 'reset', 'otp', 'account'], true)) {
    $view = 'signup';
}
$resetToken = preg_replace('/[^a-f0-9]/', '', strtolower((string) ($_GET['token'] ?? '')));
$sessionUser = null;
try {
    $sessionUser = PfEspaceUsers::currentUser();
} catch (Throwable $e) {
    $sessionUser = null;
}
if ($sessionUser && $view !== 'reset') {
    $view = 'account';
}
$flashDeleted = false;
if (isset($_GET['deleted']) && (string) $_GET['deleted'] === '1') {
    $flashDeleted = true;
}
if (!empty($_SESSION['pf_espace_flash'])) {
    $flashDeleted = true;
    unset($_SESSION['pf_espace_flash']);
}
try {
    $csrf = PfEspaceUsers::csrfToken();
} catch (Throwable $e) {
    $csrf = bin2hex(random_bytes(16));
    $_SESSION[PfEspaceUsers::SESSION_CSRF] = $csrf;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $rawPeek = (string) file_get_contents('php://input');
    $jPeek = json_decode($rawPeek, true);
    $actPeek = '';
    if (is_array($jPeek)) {
        $actPeek = strtolower(trim((string) ($jPeek['action'] ?? '')));
    }
    if ($actPeek === '') {
        $actPeek = strtolower(trim((string) ($_POST['action'] ?? '')));
    }
    if (in_array($actPeek, array('slots', 'meta', 'book'), true) && is_file(__DIR__ . '/api/espace-rdv.php')) {
        $GLOBALS['pf_espace_body_raw'] = $rawPeek;
        require __DIR__ . '/api/espace-rdv.php';
        exit;
    }
    if ($actPeek !== '' && is_file(__DIR__ . '/api/espace-auth.php')) {
        $GLOBALS['pf_espace_body_raw'] = $rawPeek;
        require __DIR__ . '/api/espace-auth.php';
        exit;
    }
}
$passHint = htmlspecialchars(PfEspaceUsers::passwordRules(), ENT_QUOTES, 'UTF-8');
$q = static function (string $v): string {
    return htmlspecialchars('/utilisateurs.php?from=iframe&view=' . $v, ENT_QUOTES, 'UTF-8');
};
$pfLoggedIn = is_array($sessionUser) && !empty($sessionUser);
$pfBootView = $view;
$pfIntro = [
    'signup' => ['title' => 'Commençons', 'lead' => 'Créez votre espace Paisible Fly pour suivre vos dossiers, vos rendez-vous et vos demandes en toute simplicité.'],
    'login' => ['title' => 'Bon retour', 'lead' => 'Connectez-vous pour retrouver vos dossiers. Un code de vérification vous sera envoyé par SMS (ou e-mail si aucun numéro).'],
    'forgot' => ['title' => 'Récupération', 'lead' => 'Indiquez l’e-mail de votre compte. Nous vous enverrons un lien unique, valable 60 minutes.'],
    'reset' => ['title' => 'Nouveau mot de passe', 'lead' => 'Choisissez un mot de passe solide. Il sera chiffré et ne pourra pas être lu, même en base.'],
    'otp' => ['title' => 'Vérification', 'lead' => 'Un code vous a été envoyé par e-mail. Il expire dans 5 minutes.'],
    'account' => ['title' => 'Votre espace', 'lead' => 'Bienvenue dans votre espace Paisible Fly. Suivez vos dossiers, rendez-vous et réservations.'],
];
$pfTitle = $pfIntro[$pfBootView]['title'] ?? $pfIntro['signup']['title'];
$pfLead = $pfIntro[$pfBootView]['lead'] ?? $pfIntro['signup']['lead'];
?>
<!DOCTYPE html>
<html lang="fr" class="pf-espace-booting<?= $pfLoggedIn ? ' pf-espace-logged' : '' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Paisible Fly – Espace utilisateur</title>
  <script>
    window.PF_ESPACE_LOGGED = <?= $pfLoggedIn ? 'true' : 'false' ?>;
    (function () {
      try {
        if (window.PF_ESPACE_LOGGED) {
          document.documentElement.classList.add('pf-espace-logged');
          /* Affiche le dashboard dès le premier paint (évite le flash login) */
          document.addEventListener('DOMContentLoaded', function () {
            try { document.body.classList.add('is-dash'); } catch (e) {}
          });
          /* Avant DOMContentLoaded : body peut déjà être parsé si script différé — on tente aussi */
          if (document.body) document.body.classList.add('is-dash');
        }
      } catch (e0) {}
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
  <style>
    :root {
      --emerald: #1aa05a;
      --emerald-hover: #158a4c;
      --glass: rgba(12, 18, 16, 0.38);
      --panel: rgba(6, 10, 9, 0.32);
      --line: rgba(255, 255, 255, 0.82);
      --muted: rgba(255, 255, 255, 0.88);
      --link: #8fd9b0;
    }
    /* Zero-flash : session connue → auth masquée avant JS */
    html.pf-espace-logged.pf-espace-booting .bg-video,
    html.pf-espace-logged.pf-espace-booting .bg-shade,
    html.pf-espace-logged.pf-espace-booting .wrap,
    html.pf-espace-logged.pf-espace-booting #auth-root {
      display: none !important;
    }
    html.pf-espace-logged.pf-espace-booting .dash {
      display: grid !important;
    }
    html.pf-espace-booting:not(.pf-espace-logged) .pane:not(.is-on) {
      visibility: hidden;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html:not(.pf-espace-logged), html:not(.pf-espace-logged) body {
      min-height: 100%;
      min-height: 100dvh;
    }
    html, body { height: auto; }
    body { font-family: 'Poppins', sans-serif; color: #fff; background: #04120c; }
    body:not(.is-dash) {
      min-height: 100dvh;
      display: flex;
      flex-direction: column;
    }
    .bg-video {
      position: fixed; inset: 0; width: 100%; height: 100%;
      object-fit: cover; z-index: 0; pointer-events: none;
    }
    .bg-shade {
      position: fixed; inset: 0; z-index: 1;
      background: linear-gradient(180deg, rgba(4,18,12,.08), rgba(3,12,8,.22));
      pointer-events: none;
    }
    .wrap, #auth-root {
      position: relative; z-index: 2;
      flex: 1 0 auto;
      width: 100%;
      min-height: 100vh;
      min-height: 100dvh;
      display: flex; align-items: center; justify-content: center;
      padding: clamp(1.5rem, 4vh, 2.75rem) 1rem;
      box-sizing: border-box;
    }
    .shell {
      width: min(1120px, 100%);
      background: var(--glass);
      backdrop-filter: blur(8px);
      -webkit-backdrop-filter: blur(8px);
      border-radius: 10px;
      box-shadow: 0 28px 70px rgba(0,0,0,.38);
      display: grid;
      grid-template-columns: 1.05fr 1.15fr;
      animation: rise .5s ease;
    }
    @keyframes rise {
      from { opacity: 0; transform: translateY(14px); }
      to { opacity: 1; transform: none; }
    }
    .intro { padding: 28px 24px 24px 28px; display: flex; flex-direction: column; justify-content: center; }
    .intro h1 {
      font-size: clamp(2rem, 3.4vw, 2.7rem); font-weight: 700;
      letter-spacing: -.03em; line-height: 1.15; margin-bottom: 18px;
    }
    .intro p { font-size: .92rem; line-height: 1.7; font-weight: 300; color: var(--muted); max-width: 34ch; }
    .forms { background: var(--panel); margin: 10px 12px 10px 0; border-radius: 6px; padding: 18px 28px 16px; }
    .pane { display: none; }
    .pane.is-on { display: block; animation: fade .35s ease; }
    @keyframes fade {
      from { opacity: 0; transform: translateY(6px); }
      to { opacity: 1; transform: none; }
    }
    .field { margin-bottom: .72rem; }
    .field label { display: block; font-size: .84rem; font-weight: 400; margin-bottom: .28rem; }
    .field input, .otp-row input {
      width: 100%; background: transparent !important; border: 0; border-bottom: 1px solid var(--line);
      color: #fff !important; -webkit-text-fill-color: #fff; caret-color: #fff;
      font: inherit; font-size: .95rem; padding: 7px 0 9px; outline: none;
      box-shadow: none; border-radius: 0;
    }
    .field input::placeholder, .otp-row input::placeholder {
      color: rgba(255,255,255,0.38);
      -webkit-text-fill-color: rgba(255,255,255,0.38);
    }
    .field input:-webkit-autofill,
    .field input:-webkit-autofill:hover,
    .field input:-webkit-autofill:focus,
    .field input:-webkit-autofill:active,
    .otp-row input:-webkit-autofill {
      -webkit-text-fill-color: #fff !important;
      caret-color: #fff;
      border-bottom: 1px solid var(--line);
      transition: background-color 99999s ease-out 0s;
      box-shadow: 0 0 0 1000px rgba(8, 14, 12, 0.92) inset !important;
      background-color: transparent !important;
    }
    .tel-row { display: flex; align-items: stretch; gap: 10px; }
    .tel-row .tel-num { flex: 1; min-width: 0; }
    .dial-wrap { position: relative; flex: 0 0 auto; }
    .dial-btn {
      display: inline-flex; align-items: center; gap: 6px;
      min-width: 0; height: 100%;
      padding: 7px 8px 9px 0; margin: 0;
      background: transparent; border: 0; border-bottom: 1px solid var(--line);
      color: #fff; font-family: inherit; font-size: 14px; font-weight: 500; line-height: 1; letter-spacing: 0; cursor: pointer; white-space: nowrap;
    }
    #dial-code { font-size: 14px; font-weight: 500; line-height: 1; letter-spacing: 0; }
    .dial-btn:hover { border-bottom-color: #fff; }
    .dial-pop {
      display: none; position: absolute; left: 0; top: calc(100% + 8px); z-index: 30;
      width: min(280px, 72vw); max-height: 260px;
      background: rgba(10, 16, 14, 0.96); border: 1px solid rgba(255,255,255,.2);
      border-radius: 8px; overflow: hidden; box-shadow: 0 16px 40px rgba(0,0,0,.4);
    }
    .dial-pop.open { display: flex; flex-direction: column; }
    .dial-pop input {
      width: 100%; background: rgba(255,255,255,.06) !important; border: 0; border-bottom: 1px solid rgba(255,255,255,.2);
      color: #fff !important; padding: 10px 12px; font: inherit; font-size: .82rem; outline: none;
    }
    .dial-list { overflow: auto; max-height: 210px; }
    .dial-list button {
      display: flex; width: 100%; align-items: center; gap: 8px;
      background: none; border: 0; color: #fff; text-align: left;
      padding: 8px 12px; font: inherit; font-size: .82rem; cursor: pointer;
    }
    .dial-list button:hover, .dial-list button.is-on { background: rgba(26, 160, 90, .28); }
    .dial-flag, .dial-list img {
      width: 22px; height: 15px; object-fit: cover; border-radius: 2px;
      display: inline-block; vertical-align: middle; box-shadow: 0 0 0 1px rgba(255,255,255,.2);
    }
    .dial-list img { flex: 0 0 22px; }
    .pass-wrap {
      position: relative;
      width: 100%;
    }
    .pass-wrap input { padding-right: 36px; }
    .eye {
      position: absolute;
      right: 0;
      bottom: 4px;
      z-index: 2;
      width: 28px;
      height: 28px;
      display: grid;
      place-items: center;
      background: none;
      border: 0;
      color: rgba(255,255,255,.85);
      cursor: pointer;
      padding: 0;
    }
    .eye svg { width: 18px; height: 18px; display: block; pointer-events: none; }
    .actions {
      display: flex; flex-direction: column; align-items: center;
      gap: 0; margin: 14px 0 8px; width: 100%;
    }
    .btn {
      display: inline-flex; align-items: center; justify-content: center;
      margin: 10px auto 0; min-width: 200px; padding: 11px 28px; border: 0; border-radius: 4px;
      background: var(--emerald); color: #fff; font: inherit; font-size: .95rem; font-weight: 600; cursor: pointer;
    }
    .btn-google {
      display: inline-flex; align-items: center; justify-content: center; gap: 10px;
      margin: 0 auto; min-width: 240px; max-width: 100%; padding: 10px 18px;
      border: 1px solid rgba(255,255,255,.35); border-radius: 6px;
      background: #fff; color: #1f2937; font: inherit; font-size: .86rem; font-weight: 650;
      cursor: pointer; text-decoration: none; box-sizing: border-box;
    }
    .btn-google:hover { background: #f8fafc; }
    .btn-google:disabled { opacity: .7; cursor: wait; }
    .btn-google svg { width: 18px; height: 18px; flex-shrink: 0; }
    .g-load {
      position: fixed; inset: 0; z-index: 9999;
      display: none; align-items: center; justify-content: center;
      background: rgba(8, 18, 32, .55); backdrop-filter: blur(6px);
      -webkit-backdrop-filter: blur(6px);
    }
    .g-load.is-on { display: flex; }
    .g-load-box {
      background: #fff; color: #1f2937;
      border-radius: 14px; padding: 22px 26px; min-width: 220px;
      text-align: center; box-shadow: 0 18px 40px rgba(0,0,0,.28);
      animation: gPop .28s ease both;
    }
    .g-load-box .spin {
      width: 36px; height: 36px; margin: 0 auto 12px;
      border: 3px solid #e5e7eb; border-top-color: #4285F4;
      border-radius: 50%; animation: gSpin .7s linear infinite;
    }
    .g-load-box strong { display: block; font-size: .95rem; font-weight: 700; }
    .g-load-box span { display: block; margin-top: 6px; font-size: .8rem; color: #64748b; }
    @keyframes gSpin { to { transform: rotate(360deg); } }
    @keyframes gPop { from { opacity: 0; transform: scale(.94) translateY(8px); } to { opacity: 1; transform: none; } }
    .sep-or { text-align: center; color: rgba(255,255,255,.55); font-size: .72rem; letter-spacing: .12em; margin: 12px 0 8px; width: 100%; }
    .foot {
      margin-top: 10px; font-size: .68rem; line-height: 1.45; color: rgba(255,255,255,.82);
    }
    .btn:disabled { opacity: .65; cursor: wait; }
    .hint { margin-top: 6px; font-size: .72rem; color: rgba(255,255,255,.55); line-height: 1.4; }
    .foot a, .foot .link-btn {
      color: var(--link); text-decoration: underline; text-underline-offset: 3px;
      font-weight: 500; cursor: pointer; background: none; border: 0; font: inherit; padding: 0;
    }
    .msg { margin-top: 6px; font-size: .78rem; color: #c8f0d8; min-height: 0; }
    .msg.err { color: #ffd0d0; }
    .otp-row { display: flex; gap: 8px; margin: 12px 0 8px; }
    .otp-row input {
      width: 42px; text-align: center; font-size: 1.15rem; font-weight: 600;
      border: 1px solid rgba(255,255,255,.45); border-radius: 6px; padding: 10px 0;
    }
    .account h2 { font-size: 1.2rem; margin-bottom: 8px; }
    .account p { color: var(--muted); font-weight: 300; margin-bottom: 18px; }
    @media (max-width: 880px) {
      .shell { grid-template-columns: 1fr; width: 100%; }
      .intro { padding: 16px 18px 6px; }
      .intro h1 { font-size: 1.7rem; }
      .intro p { max-width: none; }
      .forms { margin: 6px 12px 10px; padding: 14px 16px 12px; }
      .wrap, #auth-root {
        padding: 12px 12px max(16px, env(safe-area-inset-bottom, 16px));
        align-items: flex-start; min-height: 100dvh;
      }
      .btn, .btn-google { width: 100%; min-width: 0; }
      .field input, .otp-row input, .tel-num { font-size: 16px !important; }
      .otp-row { justify-content: center; gap: 6px; flex-wrap: nowrap; }
      .dial-pop { width: min(280px, calc(100vw - 48px)); }
    }
    .boot-load {
      display: none; position: fixed; inset: 0; z-index: 80;
      background: radial-gradient(circle at 30% 20%, #1d4ed8, #06101c 62%);
      align-items: center; justify-content: center; flex-direction: column; gap: 18px;
      color: #fff;
    }
    .boot-load.on { display: flex; animation: fadeBoot .35s ease; }
    .boot-load .pf-ld-inline .pf-ld-text { color: #fff; }
    @keyframes fadeBoot { from { opacity: 0; } to { opacity: 1; } }
    .spin {
      width: 58px; height: 58px; border-radius: 50%;
      border: 4px solid rgba(255,255,255,.18); border-top-color: #f5d76e;
      animation: spin .75s linear infinite;
      box-shadow: 0 0 28px rgba(245, 215, 110, .35);
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    body.is-dash {
      --navy: #071a36;
      --royal: #1d4ed8;
      --royal-2: #2563eb;
      --bg: #f3f6fb;
      --card: #ffffff;
      --muted: #64748b;
      --ink: #0f172a;
      --green: #10b981;
      --orange: #f59e0b;
      --violet: #8b5cf6;
      --shadow: 0 10px 30px rgba(15, 23, 42, .07);
      --radius: 16px;
      background: var(--bg);
      color: var(--ink);
      font-family: 'Inter', 'Poppins', system-ui, sans-serif;
    }
    body.is-dash .bg-video, body.is-dash .bg-shade, body.is-dash .wrap { display: none !important; }
    .dash {
      display: none; position: relative; z-index: 3;
      min-height: 100vh; width: 100%;
      grid-template-columns: 300px 1fr;
      background: var(--bg);
    }
    body.is-dash .dash { display: grid; animation: dashIn .45s ease; }
    @keyframes dashIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

    /* ——— Sidebar ——— */
    .side {
      position: sticky; top: 0; align-self: start;
      height: 100vh; max-height: 100dvh;
      background: linear-gradient(180deg, #071a36 0%, #0b2748 55%, #071a36 100%);
      color: #fff; padding: 28px 18px 18px;
      display: flex; flex-direction: column; gap: 8px;
      box-shadow: 12px 0 40px rgba(7, 26, 54, .22);
      overflow-y: auto;
    }
    .side-ava {
      width: 86px; height: 86px; border-radius: 50%; margin: 4px auto 14px;
      background: linear-gradient(145deg, #3b82f6, #1d4ed8);
      display: grid; place-items: center; font-weight: 800; font-size: 1.45rem;
      letter-spacing: .02em; color: #fff;
      border: 3px solid rgba(255,255,255,.28);
      box-shadow: 0 12px 28px rgba(37,99,235,.35);
      overflow: hidden; padding: 0;
    }
    .side-ava img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .side-name {
      text-align: center; font-weight: 800; font-size: .98rem;
      letter-spacing: .04em; text-transform: uppercase; color: #fff;
    }
    .side-mail {
      text-align: center; font-size: .74rem; color: rgba(226,232,240,.78);
      margin: 4px 0 0; word-break: break-all; font-weight: 450;
    }
    .side-online {
      display: flex; align-items: center; justify-content: center; gap: 7px;
      margin: 10px 0 18px; font-size: .78rem; font-weight: 600; color: #86efac;
    }
    .side-online i {
      width: 8px; height: 8px; border-radius: 50%; background: #22c55e;
      box-shadow: 0 0 0 4px rgba(34,197,94,.18); display: inline-block;
    }
    .nav { display: flex; flex-direction: column; gap: 6px; flex: 1; }
    .nav button {
      display: flex; align-items: center; gap: 12px; width: 100%;
      background: transparent; border: 0; color: rgba(255,255,255,.86);
      padding: 12px 14px; border-radius: 14px; font: inherit; font-size: .88rem; font-weight: 500;
      cursor: pointer; text-align: left; transition: background .2s, transform .2s, color .2s, box-shadow .2s;
    }
    .nav button:hover { background: rgba(255,255,255,.08); transform: translateX(2px); color: #fff; }
    .nav button.is-on {
      background: var(--royal);
      color: #fff; font-weight: 700;
      box-shadow: 0 10px 24px rgba(29,78,216,.35);
      transform: none;
    }
    .nav svg { width: 18px; height: 18px; flex: 0 0 18px; stroke: currentColor; }
    .side-help {
      margin-top: auto;
      background: rgba(255,255,255,.07);
      border: 1px solid rgba(255,255,255,.1);
      border-radius: 18px;
      padding: 16px 14px 14px;
    }
    .side-help h3 {
      margin: 0 0 6px; font-size: .95rem; font-weight: 800; color: #fff;
    }
    .side-help p {
      margin: 0 0 12px; font-size: .76rem; line-height: 1.5; color: rgba(226,232,240,.75);
    }
    .side-help-btn {
      width: 100%; border: 0; border-radius: 12px; cursor: pointer;
      display: inline-flex; align-items: center; justify-content: center; gap: 8px;
      padding: 11px 12px; font: inherit; font-size: .84rem; font-weight: 700;
      color: #fff; background: var(--royal);
      box-shadow: 0 10px 22px rgba(29,78,216,.28);
      transition: transform .15s, filter .15s;
    }
    .side-help-btn:hover { filter: brightness(1.06); transform: translateY(-1px); }
    .side-help-btn svg { width: 16px; height: 16px; }
    .side-out { display: none !important; }
    .side-close { display: none; }

    /* ——— Main / header ——— */
    .main { padding: 22px 28px 28px; min-width: 0; max-width: 100%; overflow-x: clip; }
    .dash-mob-bar {
      display: none; align-items: center; gap: 10px; margin-bottom: 14px;
    }
    .dash-burger {
      width: 42px; height: 42px; border-radius: 12px; border: 0; background: #fff;
      box-shadow: var(--shadow); display: grid; place-items: center; cursor: pointer; color: #0b3d6e;
    }
    .dash-burger svg { width: 20px; height: 20px; }
    .side-backdrop {
      display: none; position: fixed; inset: 0; background: rgba(15,23,42,.45); z-index: 40;
    }
    body.is-side-open .side-backdrop { display: block; }
    .top {
      display: flex; align-items: center; gap: 12px;
      justify-content: space-between; margin-bottom: 20px; flex-wrap: wrap;
      position: relative; z-index: 25;
    }
    .search {
      flex: 1; min-width: 220px; max-width: 560px;
      display: flex; align-items: center; gap: 10px;
      background: #fff; border-radius: 999px; padding: 12px 18px;
      box-shadow: 0 8px 24px rgba(15,23,42,.05);
      border: 1px solid rgba(15,23,42,.04);
    }
    .search input {
      border: 0; outline: none; width: 100%; font: inherit; font-size: .9rem;
      background: transparent; color: #0f172a; -webkit-text-fill-color: #0f172a;
    }
    .search input::placeholder {
      color: #94a3b8; -webkit-text-fill-color: #94a3b8; opacity: 1;
    }
    .top-actions { display: flex; align-items: center; gap: 10px; flex: 0 0 auto; }
    .ico-btn {
      width: 44px; height: 44px; border-radius: 50%; border: 0; background: #fff;
      display: grid; place-items: center; cursor: pointer; position: relative;
      box-shadow: 0 8px 20px rgba(15,23,42,.06); transition: transform .2s, box-shadow .2s;
      flex: 0 0 44px;
    }
    .ico-btn:hover { transform: translateY(-2px); box-shadow: 0 12px 26px rgba(15,23,42,.1); }
    .ico-btn svg { width: 18px; height: 18px; stroke: #0b3a6e; }
    .ico-btn .badge-n,
    .dot {
      position: absolute; top: 4px; right: 4px; min-width: 16px; height: 16px;
      padding: 0 4px; background: var(--royal); color: #fff; border-radius: 999px;
      font-size: .62rem; font-weight: 800; display: grid; place-items: center;
      line-height: 1; border: 2px solid #fff;
    }
    .dot:empty, .dot[hidden] { display: none; }
    .dot:not([hidden]):empty {
      display: block; width: 8px; height: 8px; min-width: 8px; padding: 0; border: 0;
      animation: blink 1.6s ease infinite;
    }
    @keyframes blink { 50% { opacity: .35; } }

    .user-menu-wrap { position: relative; }

    /* ——— Portefeuille + paiement mobile (comme verification-etudiant) ——— */
/* Menu déroulant Portefeuille */
    .wallet-wrap { position: relative; }
    .wallet-wrap .dash-icon-badge {
      position: absolute; top: 6px; right: 6px; min-width: 16px; height: 16px;
      padding: 0 4px; border-radius: 999px; background: #ef4444; color: #fff;
      font-size: 10px; font-weight: 800; line-height: 16px; text-align: center;
      display: none;
    }
    .wallet-wrap .dash-icon-badge.is-on { display: inline-block; }
    #wallet-menu {
      display: none;
      position: absolute;
      right: 0;
      top: calc(100% + 0.55rem);
      z-index: 60;
      width: min(18.5rem, calc(100vw - 2rem));
      background: #fff;
      border: 1px solid #e2e8f0;
      border-radius: 1rem;
      box-shadow: 0 18px 40px rgba(15, 23, 42, 0.14);
      padding: 0.75rem;
      animation: wallet-pop 0.2s ease;
    }
    #wallet-menu.is-open { display: block; }
    @keyframes wallet-pop {
      from { opacity: 0; transform: translateY(-6px) scale(0.98); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }
    .wallet-menu-title {
      font-size: 0.82rem;
      font-weight: 800;
      color: #0f172a;
      margin: 0 0.25rem 0.7rem;
      line-height: 1.3;
    }
    .wallet-opt {
      display: flex;
      align-items: center;
      gap: 0.7rem;
      width: 100%;
      text-align: left;
      border: 0;
      border-radius: 0.85rem;
      padding: 0.8rem 0.85rem;
      margin-bottom: 0.45rem;
      cursor: pointer;
      font-weight: 700;
      font-size: 0.88rem;
      color: #0f172a;
      transition: transform 0.18s ease, box-shadow 0.18s ease, filter 0.18s ease;
    }
    .wallet-opt:last-child { margin-bottom: 0; }
    .wallet-opt:hover {
      transform: translateY(-1px);
      filter: brightness(1.03);
      box-shadow: 0 8px 18px rgba(15, 23, 42, 0.1);
    }
    .wallet-opt:active { transform: scale(0.98); }
    .wallet-opt .wo-ico {
      width: 2.15rem;
      height: 2.15rem;
      border-radius: 0.65rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      font-size: 0.95rem;
      background: rgba(255,255,255,.55);
    }
    .wallet-opt.opt-mobile {
      background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
      color: #065f46;
      border: 1px solid #6ee7b7;
    }
    .wallet-opt.opt-bank {
      background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
      color: #1e3a8a;
      border: 1px solid #93c5fd;
    }
    .wallet-opt.opt-visa {
      background: linear-gradient(135deg, #ede9fe 0%, #ddd6fe 100%);
      color: #5b21b6;
      border: 1px solid #c4b5fd;
    }
    .wallet-opt.opt-bureau {
      background: linear-gradient(135deg, #dbeafe 0%, #93c5fd 100%);
      color: #1e40af;
      border: 1px solid #60a5fa;
    }

    /* Modal PAIEMENT BUREAU (PLATINUM) */
    #modal-pay-bureau {
      display: none;
      position: fixed;
      inset: 0;
      z-index: 105;
      align-items: flex-start;
      justify-content: center;
      padding: 1rem;
      overflow-y: auto;
    }
    #modal-pay-bureau.is-open { display: flex; }
    #modal-pay-bureau .pay-panel {
      max-width: 420px;
    }
    #modal-pay-bureau .pay-plans {
      grid-template-columns: 1fr;
    }

    /* Confirmation paiement */
    #modal-pay-success {
      display: none;
      position: fixed;
      inset: 0;
      z-index: 112;
      align-items: center;
      justify-content: center;
      padding: 1rem;
    }
    #modal-pay-success.is-open { display: flex; }
    .pay-success-veil {
      position: absolute;
      inset: 0;
      background: rgba(6, 16, 42, 0.62);
      backdrop-filter: blur(6px);
    }
    .pay-success-card {
      position: relative;
      z-index: 2;
      width: min(26rem, 100%);
      background: linear-gradient(165deg, #ffffff 0%, #f0f9ff 55%, #ecfdf5 100%);
      border: 1px solid #bfdbfe;
      border-radius: 1.35rem;
      box-shadow: 0 28px 70px rgba(15, 23, 42, 0.28);
      padding: 1.75rem 1.45rem 1.5rem;
      text-align: center;
      animation: wallet-pop 0.28s ease;
    }
    .pay-success-ico {
      width: 4rem;
      height: 4rem;
      margin: 0 auto 1rem;
      border-radius: 999px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: linear-gradient(145deg, #22c55e, #16a34a);
      color: #fff;
      font-size: 1.65rem;
      box-shadow: 0 12px 28px rgba(22, 163, 74, 0.35);
    }
    .pay-success-card h3 {
      font-size: 1.25rem;
      font-weight: 900;
      color: #0f172a;
      margin-bottom: 0.65rem;
    }
    .pay-success-card p {
      color: #334155;
      font-size: 0.95rem;
      line-height: 1.55;
      margin-bottom: 0.85rem;
    }
    .pay-success-time {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      background: #eff6ff;
      border: 1px solid #93c5fd;
      color: #1e40af;
      font-weight: 800;
      font-size: 0.88rem;
      border-radius: 999px;
      padding: 0.55rem 0.95rem;
      margin-bottom: 1.15rem;
    }
    .pay-success-meta {
      font-size: 0.8rem;
      color: #64748b;
      margin-bottom: 1.1rem;
    }
    .pay-success-ok {
      width: 100%;
      border: 0;
      border-radius: 999px;
      padding: 0.85rem 1rem;
      font-weight: 800;
      color: #fff;
      cursor: pointer;
      background: linear-gradient(120deg, #2563eb, #1d4ed8);
      box-shadow: 0 10px 24px rgba(37, 99, 235, 0.28);
    }
    .pay-success-ok:hover { filter: brightness(1.06); }

    /* ---------- Modal PAIEMENT MOBILE ---------- */
    #modal-pay-mobile {
      display: none;
      position: fixed;
      inset: 0;
      z-index: 105;
      align-items: flex-start;
      justify-content: center;
      padding: 1rem;
      overflow-y: auto;
    }
    #modal-pay-mobile.is-open { display: flex; }
    .pay-veil {
      position: fixed;
      inset: 0;
      background:
        radial-gradient(ellipse at 10% 90%, rgba(220, 38, 38, 0.18), transparent 42%),
        radial-gradient(ellipse at 90% 10%, rgba(15, 23, 42, 0.2), transparent 45%),
        rgba(6, 16, 42, 0.55);
      backdrop-filter: blur(5px);
    }
    .pay-panel {
      position: relative;
      z-index: 2;
      width: 100%;
      max-width: 1080px;
      margin: 1.5rem auto 2rem;
      background: #f8fafc;
      border-radius: 1.35rem;
      border: 1px solid #e2e8f0;
      box-shadow: 0 28px 70px rgba(15, 23, 42, 0.28);
      padding: 1.5rem 1.25rem 1.75rem;
    }
    @media (min-width: 768px) {
      .pay-panel { padding: 2rem 2rem 2.25rem; }
    }
    .pay-close {
      position: absolute;
      top: 0.85rem;
      right: 0.85rem;
      width: 2.25rem;
      height: 2.25rem;
      border: 0;
      border-radius: 999px;
      background: #fff;
      color: #64748b;
      box-shadow: 0 4px 14px rgba(15,23,42,.1);
      cursor: pointer;
    }
    .pay-close:hover { color: #0f172a; }
    .pay-title {
      text-align: center;
      font-size: clamp(1.55rem, 3vw, 2.1rem);
      font-weight: 900;
      color: #0f172a;
      letter-spacing: -0.02em;
    }
    .pay-title .pay-title-accent {
      color: #dc2626;
    }
    .pay-sub {
      text-align: center;
      color: #64748b;
      font-size: 0.95rem;
      margin-top: 0.35rem;
      margin-bottom: 1rem;
    }
    .pay-dest-toggle {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.55rem;
      margin: 0 auto 1rem;
      border: 0;
      background: transparent;
      cursor: pointer;
      font-weight: 800;
      font-size: 0.92rem;
      color: #b91c1c;
      text-align: center;
    }
    .pay-dest-toggle i { color: #dc2626; animation: pay-arrow-pulse 1.4s ease-in-out infinite; }
    .pay-dest-toggle:hover { color: #991b1b; text-decoration: underline; }
    @keyframes pay-arrow-pulse {
      0%, 100% { transform: translateX(0); opacity: .85; }
      50% { transform: translateX(3px); opacity: 1; }
    }
    #pay-dest-box {
      display: none;
      max-width: 28rem;
      margin: 0 auto 1.35rem;
      border-radius: 1rem;
      padding: 1rem 1.1rem;
      background: linear-gradient(145deg, #fff7ed 0%, #ffffff 45%, #eff6ff 100%);
      border: 1px solid #fdba74;
      box-shadow: 0 12px 30px rgba(194, 65, 12, 0.12);
      animation: wallet-pop 0.22s ease;
    }
    #pay-dest-box.is-open { display: block; }
    .pay-dest-box h4 {
      font-size: 0.78rem;
      text-transform: uppercase;
      letter-spacing: .06em;
      color: #9a3412;
      font-weight: 800;
      margin-bottom: 0.2rem;
    }
    .pay-dest-box .pay-dest-name {
      font-size: 1.15rem;
      font-weight: 900;
      color: #0f172a;
      margin-bottom: 0.85rem;
    }
    .pay-dest-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      border-radius: 0.75rem;
      padding: 0.65rem 0.75rem;
      margin-bottom: 0.45rem;
      font-size: 0.9rem;
    }
    .pay-dest-row:last-child { margin-bottom: 0; }
    .pay-dest-row strong { font-weight: 800; }
    .pay-dest-row span { font-weight: 700; font-variant-numeric: tabular-nums; }
    .pay-dest-row.mpesa { background: #dcfce7; color: #14532d; border: 1px solid #86efac; }
    .pay-dest-row.orange { background: #ffedd5; color: #9a3412; border: 1px solid #fdba74; }
    .pay-dest-row.airtel { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .pay-plans {
      display: grid;
      grid-template-columns: 1fr;
      gap: 1rem;
    }
    @media (min-width: 900px) {
      .pay-plans { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1.1rem; }
    }
    @media (min-width: 1200px) {
      .pay-plans { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1.1rem; }
    }
    .pay-card {
      background: #fff;
      border-radius: 1.1rem;
      border: 1px solid #e2e8f0;
      box-shadow: 0 10px 28px rgba(15, 23, 42, 0.08);
      padding: 1.15rem 1.1rem 1.25rem;
      display: flex;
      flex-direction: column;
    }
    .pay-card h3 {
      text-align: center;
      font-size: 1.35rem;
      font-weight: 900;
      letter-spacing: 0.04em;
      margin-bottom: 0.75rem;
    }
    .pay-card.plan-basic h3,
    .pay-card.plan-premium h3 { color: #dc2626; }
    .pay-card.plan-standard h3 { color: #0f172a; }
    .pay-card.plan-platinum h3 { color: #1d4ed8; }
    .pay-pricebar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      border-radius: 0.65rem;
      padding: 0.7rem 0.85rem;
      color: #fff;
      margin-bottom: 1rem;
    }
    .plan-basic .pay-pricebar,
    .plan-premium .pay-pricebar { background: #dc2626; }
    .plan-standard .pay-pricebar { background: #0f172a; }
    .plan-platinum .pay-pricebar { background: #2563eb; }
    .pay-pricebar .amt {
      font-size: 1.65rem;
      font-weight: 900;
      line-height: 1;
    }
    .pay-pricebar .divider {
      width: 1px;
      align-self: stretch;
      background: rgba(255,255,255,.45);
    }
    .pay-pricebar .method {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 0.2rem;
      min-width: 5.5rem;
      font-size: 0.72rem;
      font-weight: 800;
      letter-spacing: .02em;
    }
    .pay-pricebar .method i { font-size: 1.25rem; }
    .pay-pricebar .method .pay-logo {
      width: 2rem;
      height: 2rem;
      object-fit: contain;
      border-radius: 0.35rem;
      background: #fff;
      box-shadow: 0 2px 8px rgba(0,0,0,.18);
      animation: pay-logo-pop 2.4s ease-in-out infinite;
    }
    .pay-pricebar .method .pay-ico-building {
      width: 2rem;
      height: 2rem;
      border-radius: 0.35rem;
      background: #fff;
      color: #1d4ed8;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 2px 8px rgba(0,0,0,.18);
      animation: pay-logo-pop 2.4s ease-in-out infinite;
    }
    .pay-pricebar .method .pay-ico-building i {
      font-size: 1.05rem;
      line-height: 1;
    }
    @keyframes pay-logo-pop {
      0%, 100% { transform: scale(1); }
      50% { transform: scale(1.08); }
    }
    .pay-field { margin-bottom: 0.75rem; }
    .pay-field label {
      display: block;
      font-size: 0.78rem;
      font-weight: 700;
      color: #334155;
      margin-bottom: 0.3rem;
    }
    .pay-field input[type="text"],
    .pay-field input[type="tel"] {
      width: 100%;
      border: 1.5px solid #cbd5e1;
      border-radius: 0.65rem;
      padding: 0.65rem 0.75rem;
      font-size: 0.9rem;
      background: #fff;
      color: #0f172a;
    }
    .pay-field input:focus {
      outline: none;
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37,99,235,.12);
    }
    .pay-file {
      position: relative;
      border: 1.5px dashed #94a3b8;
      border-radius: 0.65rem;
      padding: 0.7rem 0.75rem;
      background: #f8fafc;
      display: flex;
      align-items: center;
      gap: 0.55rem;
      cursor: pointer;
      color: #475569;
      font-size: 0.85rem;
      font-weight: 600;
    }
    .pay-file:hover { border-color: #2563eb; background: #eff6ff; }
    .pay-file input {
      position: absolute;
      inset: 0;
      opacity: 0;
      cursor: pointer;
    }
    .pay-file.has-file {
      border-style: solid;
      border-color: #22c55e;
      background: #f0fdf4;
      color: #166534;
    }
    .pay-submit {
      position: relative;
      overflow: hidden;
      margin-top: auto;
      width: 100%;
      border: 0;
      border-radius: 999px;
      padding: 0.85rem 1rem;
      color: #fff;
      font-weight: 800;
      font-size: 0.95rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.45rem;
      cursor: pointer;
      transition: transform .2s ease, filter .2s ease, box-shadow .2s ease;
      animation: pay-btn-float 2.8s ease-in-out infinite;
    }
    .plan-basic .pay-submit,
    .plan-premium .pay-submit {
      background: linear-gradient(120deg, #ef4444, #dc2626 45%, #b91c1c);
      box-shadow: 0 8px 20px rgba(220, 38, 38, 0.28);
    }
    .plan-standard .pay-submit {
      background: linear-gradient(120deg, #1e293b, #0f172a 50%, #020617);
      box-shadow: 0 8px 20px rgba(15, 23, 42, 0.28);
      animation-delay: .35s;
    }
    .plan-platinum .pay-submit {
      background: linear-gradient(120deg, #3b82f6, #2563eb 45%, #1d4ed8);
      box-shadow: 0 8px 20px rgba(37, 99, 235, 0.32);
      animation-delay: .55s;
    }
    .plan-premium .pay-submit { animation-delay: .7s; }
    .pay-submit::after {
      content: '';
      position: absolute;
      top: 0;
      left: -60%;
      width: 45%;
      height: 100%;
      background: linear-gradient(90deg, transparent, rgba(255,255,255,.28), transparent);
      transform: skewX(-20deg);
      animation: pay-btn-shine 2.6s ease-in-out infinite;
    }
    .pay-submit i {
      transition: transform .25s ease;
      animation: pay-chevron 1.4s ease-in-out infinite;
    }
    .pay-submit:hover {
      filter: brightness(1.08);
      transform: translateY(-3px) scale(1.02);
    }
    .pay-submit:hover i { transform: translateX(4px); }
    .pay-submit:active { transform: translateY(0) scale(0.98); }
    @keyframes pay-btn-float {
      0%, 100% { transform: translateY(0); }
      50% { transform: translateY(-3px); }
    }
    @keyframes pay-btn-shine {
      0% { left: -60%; }
      55%, 100% { left: 120%; }
    }
    @keyframes pay-chevron {
      0%, 100% { transform: translateX(0); }
      50% { transform: translateX(4px); }
    }
    .pay-footer {
      display: grid;
      grid-template-columns: 1fr;
      gap: 0.85rem;
      margin-top: 1.5rem;
      padding-top: 1.1rem;
      border-top: 1px solid #e2e8f0;
    }
    @media (min-width: 700px) {
      .pay-footer { grid-template-columns: repeat(3, 1fr); }
    }
    .pay-foot-item {
      text-align: center;
      font-size: 0.82rem;
      color: #475569;
    }
    .pay-foot-item i {
      display: block;
      font-size: 1.25rem;
      margin-bottom: 0.3rem;
    }
    .pay-foot-item strong {
      display: block;
      color: #0f172a;
      font-size: 0.88rem;
      margin-bottom: 0.1rem;
    }
    .pay-foot-item .c-red { color: #dc2626; }
    .pay-foot-item .c-dark { color: #0f172a; }

    .user-menu-dd {
      display: none; position: absolute; top: calc(100% + 10px); right: 0; z-index: 40;
      width: min(280px, calc(100vw - 32px));
      background: #fff; border-radius: 16px; border: 1px solid #e2e8f0;
      box-shadow: 0 20px 50px rgba(15,23,42,.16);
      padding: 10px; transform-origin: top right;
      animation: menuIn .18s ease both;
    }
    .user-menu-dd.is-open { display: block; }
    @keyframes menuIn {
      from { opacity: 0; transform: translateY(-6px) scale(.98); }
      to { opacity: 1; transform: none; }
    }
    .user-menu-head {
      padding: 10px 12px 12px; border-bottom: 1px solid #eef2f7; margin-bottom: 6px;
    }
    .user-menu-head strong {
      display: block; font-size: .9rem; font-weight: 800; color: #0f172a;
      text-transform: uppercase; letter-spacing: .03em;
    }
    .user-menu-head span {
      display: block; margin-top: 3px; font-size: .75rem; color: #64748b; word-break: break-all;
    }
    .user-menu-dd button {
      display: flex; align-items: center; gap: 10px; width: 100%;
      border: 0; background: transparent; border-radius: 10px;
      padding: 10px 12px; font: inherit; font-size: .86rem; font-weight: 600;
      color: #334155; cursor: pointer; text-align: left;
    }
    .user-menu-dd button:hover { background: #f1f5f9; color: #0b3d6e; }
    .user-menu-dd button.is-danger { color: #dc2626; }
    .user-menu-dd button.is-danger:hover { background: #fef2f2; }
    .user-menu-dd svg { width: 16px; height: 16px; flex: 0 0 16px; }

    .add-btn.is-loading {
      pointer-events: none; opacity: .92; min-width: 120px;
      display: inline-flex; align-items: center; justify-content: center;
    }
    .add-btn .btn-spin {
      width: 16px; height: 16px; border-radius: 50%;
      border: 2px solid rgba(255,255,255,.35);
      border-top-color: #fff;
      animation: spinBtn .7s linear infinite;
    }
    @keyframes spinBtn { to { transform: rotate(360deg); } }
    .pf-toast-wrap {
      position: fixed; top: 18px; right: 18px; z-index: 10050;
      display: flex; flex-direction: column; gap: 10px; pointer-events: none;
    }
    .pf-toast {
      pointer-events: auto;
      display: flex; align-items: center; gap: 12px;
      min-width: 280px; max-width: min(420px, calc(100vw - 36px));
      padding: 14px 16px;
      background: linear-gradient(145deg, #1a1f24 0%, #0f1418 100%);
      border: 1px solid #93c5fd;
      border-radius: 14px;
      box-shadow: 0 16px 40px rgba(0,0,0,.35);
      color: #e2e8f0;
      font-size: .9rem; font-weight: 600;
      animation: toastIn .35s ease both;
    }
    .pf-toast.is-out { animation: toastOut .28s ease both; }
    .pf-toast .ok {
      width: 28px; height: 28px; border-radius: 50%; flex: 0 0 28px;
      background: rgba(34,197,94,.18); color: #22c55e;
      display: grid; place-items: center;
    }
    .pf-toast .ok svg { width: 16px; height: 16px; }
    @keyframes toastIn {
      from { opacity: 0; transform: translateX(18px) translateY(-6px); }
      to { opacity: 1; transform: none; }
    }
    @keyframes toastOut {
      from { opacity: 1; transform: none; }
      to { opacity: 0; transform: translateX(14px); }
    }
    .bye-load {
      display: none; position: fixed; inset: 0; z-index: 10060;
      background: rgba(8, 12, 18, .72);
      backdrop-filter: blur(6px);
      align-items: center; justify-content: center;
      flex-direction: column; gap: 18px;
    }
    .bye-load.is-on { display: flex; animation: fadeBoot .35s ease; }
    .bye-load .pf-ld-inline .pf-ld-text { color: #fff; }
    .bye-load .bye-spin {
      width: 56px; height: 56px; border-radius: 50%;
      border: 3px solid rgba(147,197,253,.22);
      border-top-color: #60a5fa;
      border-right-color: #93c5fd;
      animation: spinBtn .85s linear infinite;
    }
    .bye-load strong {
      color: #e2e8f0; font-size: 1.35rem; font-weight: 700;
      letter-spacing: .04em;
    }

    /* ——— KPI cards (white + colored icons + glow) ——— */
    .kpis {
      display: grid; grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 14px; margin-bottom: 24px;
    }
    .kpi {
      position: relative; overflow: hidden;
      background: #fff; border-radius: 18px;
      padding: 18px 16px 16px;
      border: 1px solid #eef2f7;
      box-shadow: var(--shadow);
      display: grid; grid-template-columns: auto 1fr; gap: 12px 14px; align-items: center;
      transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
      cursor: default; isolation: isolate;
    }
    .kpi:hover {
      transform: translateY(-3px);
      box-shadow: 0 18px 40px rgba(15,23,42,.12);
    }
    .kpi::before {
      content: '';
      position: absolute; inset: -40% -20%;
      background: radial-gradient(circle at 30% 40%, rgba(255,255,255,.55), transparent 55%);
      opacity: 0; transition: opacity .35s ease; pointer-events: none; z-index: 0;
    }
    .kpi:hover::before { opacity: 1; }
    .kpi::after {
      content: '';
      position: absolute; right: -18px; bottom: -22px;
      width: 90px; height: 90px; border-radius: 50%;
      opacity: .16; pointer-events: none;
      animation: kpiGlow 3.6s ease-in-out infinite;
    }
    .kpi:nth-child(1)::after { background: #2563eb; box-shadow: 0 0 36px rgba(37,99,235,.35); }
    .kpi:nth-child(2)::after { background: #10b981; box-shadow: 0 0 36px rgba(16,185,129,.35); animation-delay: .4s; }
    .kpi:nth-child(3)::after { background: #f59e0b; box-shadow: 0 0 36px rgba(245,158,11,.35); animation-delay: .8s; }
    .kpi:nth-child(4)::after { background: #8b5cf6; box-shadow: 0 0 36px rgba(139,92,246,.35); animation-delay: 1.2s; }
    .kpi:nth-child(1):hover { border-color: #93c5fd; box-shadow: 0 16px 36px rgba(37,99,235,.22), 0 0 0 1px rgba(37,99,235,.12); }
    .kpi:nth-child(2):hover { border-color: #6ee7b7; box-shadow: 0 16px 36px rgba(16,185,129,.22), 0 0 0 1px rgba(16,185,129,.12); }
    .kpi:nth-child(3):hover { border-color: #fdba74; box-shadow: 0 16px 36px rgba(245,158,11,.22), 0 0 0 1px rgba(245,158,11,.12); }
    .kpi:nth-child(4):hover { border-color: #c4b5fd; box-shadow: 0 16px 36px rgba(139,92,246,.22), 0 0 0 1px rgba(139,92,246,.12); }
    @keyframes kpiGlow {
      0%, 100% { opacity: .12; transform: scale(1); }
      50% { opacity: .28; transform: scale(1.08); }
    }
    .kpi-ico {
      width: 46px; height: 46px; border-radius: 50%;
      display: grid; place-items: center; position: relative; z-index: 1;
      box-shadow: inset 0 0 0 1px rgba(255,255,255,.55);
    }
    .kpi:nth-child(1) .kpi-ico { background: #dbeafe; color: #1d4ed8; }
    .kpi:nth-child(2) .kpi-ico { background: #d1fae5; color: #059669; }
    .kpi:nth-child(3) .kpi-ico { background: #ffedd5; color: #d97706; }
    .kpi:nth-child(4) .kpi-ico { background: #ede9fe; color: #7c3aed; }
    .kpi-ico i { font-size: 1.05rem; line-height: 1; }
    .kpi-ico svg { width: 20px; height: 20px; }
    .kpi-body { position: relative; z-index: 1; min-width: 0; }
    .kpi b {
      display: block; font-size: 1.55rem; font-weight: 800; color: #0f172a; line-height: 1.1;
    }
    .kpi span {
      display: block; font-size: .88rem; font-weight: 700; color: #0f172a; margin-top: 2px;
    }
    .kpi small {
      display: block; font-size: .74rem; font-weight: 500; color: #64748b; margin-top: 2px;
    }
    @media (prefers-reduced-motion: reduce) {
      .kpi::after { animation: none; }
      .kpi:hover { transform: none; }
    }
    .main h1 { font-size: 1.55rem; font-weight: 800; color: #0b3d6e; margin-bottom: 6px; letter-spacing: -.02em; }
    .subh { color: #64748b; font-size: .88rem; margin-bottom: 16px; line-height: 1.5; }
    .tabs {
      display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
      margin: 0 0 14px;
    }
    .tabs button {
      background: #fff; border: 0; font: inherit; font-size: .86rem;
      color: #334155; font-weight: 600;
      padding: 10px 16px; cursor: pointer;
      border-radius: 999px;
      box-shadow: 0 4px 14px rgba(15,23,42,.05);
      display: inline-flex; align-items: center; gap: 8px;
      transition: background .2s, color .2s, box-shadow .2s, transform .15s;
    }
    .tabs button svg { width: 15px; height: 15px; }
    .tabs button:hover { transform: translateY(-1px); color: #0b3d6e; }
    .tabs button.is-on {
      color: #fff; font-weight: 700;
      background: var(--royal);
      box-shadow: 0 8px 20px rgba(37,99,235,.28);
    }
    .tabs button:disabled { opacity: .55; cursor: not-allowed; transform: none; }
    .home-head {
      display: flex; flex-wrap: wrap; align-items: flex-start;
      justify-content: space-between; gap: 16px 24px;
      margin-bottom: 16px;
    }
    .home-head-text h1 { margin-bottom: 6px; }
    .home-head-text .subh { margin-bottom: 0; max-width: 520px; }
    .add-dossier {
      margin: 0; padding: 0;
      display: flex; flex-direction: column; align-items: flex-end; gap: 12px;
      position: relative; z-index: 5;
      background: transparent; border: 0; box-shadow: none;
      width: auto; max-width: min(100%, 300px);
      flex: 0 0 auto; min-width: 0;
    }
    .add-dossier-label {
      margin: 0; text-align: right; line-height: 1.1;
      font-family: 'Inter', 'Poppins', sans-serif;
      font-weight: 800; font-size: 1.05rem;
      letter-spacing: .01em; color: #0b3d6e;
      position: relative; padding-bottom: .4rem;
    }
    .add-dossier-label::after {
      content: '';
      position: absolute; right: 0; bottom: 0;
      width: 2.8rem; height: 3px; border-radius: 999px;
      background: linear-gradient(90deg, #93c5fd, #1d4ed8);
    }
    .add-dossier-btns {
      display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; width: 100%;
    }
    .add-btn {
      background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;
      min-width: 118px; padding: 11px 18px;
      font: inherit; font-size: .9rem; font-weight: 700; color: #0f172a;
      cursor: pointer; box-shadow: 0 6px 16px rgba(15,23,42,.05);
      transition: transform .15s, box-shadow .15s, border-color .15s, background .15s;
    }
    .add-btn:hover { transform: translateY(-1px); border-color: #bfdbfe; color: #0b3d6e; }
    .add-btn#add-new,
    .add-btn[data-add-mode="nouveau"] {
      background: var(--royal); color: #fff; border-color: transparent;
      box-shadow: 0 10px 22px rgba(29,78,216,.28);
    }
    .add-btn#add-new:hover,
    .add-btn[data-add-mode="nouveau"]:hover,
    .add-btn#add-new.is-on {
      filter: brightness(1.05); color: #fff;
    }
    .add-menu {
      display: none; position: absolute; top: calc(100% + 6px); right: 0;
      left: auto; transform: none;
      min-width: 240px; background: #fff; border: 1px solid #e2e8f0;
      border-radius: 14px; padding: 8px; box-shadow: 0 18px 40px rgba(15,23,42,.14);
    }
    .add-menu.is-open { display: block; animation: addPop .2s ease both; }
    .add-menu button {
      display: block; width: 100%; text-align: left; border: 0; background: transparent;
      padding: 10px 12px; border-radius: 10px; font: inherit; font-size: .88rem;
      color: #0f172a; cursor: pointer; font-weight: 600;
    }
    .add-menu button:hover { background: #eff6ff; color: #0b3d6e; }
    .add-link-box {
      display: none; width: 100%; margin: 0 0 14px;
      background: linear-gradient(135deg, #f8fbff, #eef6ff);
      border: 1px solid #dbeafe; border-radius: 16px; padding: 14px 16px;
    }
    .add-link-box.is-on { display: block; }
    .add-link-box label { display: block; font-size: .82rem; font-weight: 700; color: #0b3d6e; margin-bottom: 8px; }
    .add-link-row { display: flex; gap: 8px; flex-wrap: wrap; }
    .add-link-row input {
      flex: 1; min-width: 160px; border: 1px solid #bfdbfe; border-radius: 12px;
      padding: 11px 12px; font: inherit; font-weight: 650; letter-spacing: .04em;
      text-transform: uppercase; background: #fff; color: #0f172a;
    }
    .add-link-row button {
      border: 0; border-radius: 12px; padding: 11px 16px; font: inherit; font-weight: 700;
      color: #fff; cursor: pointer; background: linear-gradient(135deg, #0b3d6e, #2563eb);
      min-width: 110px; display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
    }
    .add-link-row button.is-loading { pointer-events: none; opacity: .92; }
    .add-link-row button .btn-spin {
      width: 16px; height: 16px; border-radius: 50%;
      border: 2px solid rgba(255,255,255,.35);
      border-top-color: #fff;
      animation: spinBtn .75s linear infinite;
    }
    .add-link-msg { margin-top: 8px; font-size: .8rem; color: #64748b; min-height: 1.1em; line-height: 1.45; }
    .add-link-msg.err { color: #b91c1c; font-weight: 650; }
    .add-link-msg.ok { color: #047857; font-weight: 650; }
    .add-link-success {
      display: none; margin-top: 10px; padding: .7rem .85rem;
      border-radius: 12px; background: #ecfdf5; border: 1px solid #a7f3d0;
      color: #047857; font-size: .84rem; font-weight: 700; line-height: 1.4;
    }
    .add-link-success.is-on { display: flex; align-items: flex-start; gap: .5rem; }
    .add-link-success .ok {
      flex: 0 0 auto; width: 22px; height: 22px; border-radius: 50%;
      background: #059669; color: #fff; display: grid; place-items: center; margin-top: .05rem;
    }
    .add-link-success .ok svg { width: 12px; height: 12px; }
    .add-link-pay-block {
      display: none; margin-top: 12px; padding: 12px 14px;
      border-radius: 14px; background: #fff7ed; border: 1px solid #fdba74;
    }
    .add-link-pay-block.is-on { display: block; }
    .add-link-pay-text {
      margin: 0 0 12px; font-size: .82rem; line-height: 1.55; color: #9a3412; font-weight: 500;
    }
    .add-link-pay-alert {
      border: 0; border-radius: 12px; padding: 11px 14px; width: 100%;
      font: inherit; font-size: .84rem; font-weight: 750; cursor: pointer;
      color: #fff; background: linear-gradient(135deg, #c2410c, #ea580c);
      box-shadow: 0 8px 18px rgba(234, 88, 12, .22);
    }
    .add-link-pay-alert:disabled { opacity: .65; cursor: wait; }
    .add-link-pay-alert-msg {
      margin: 8px 0 0; font-size: .78rem; color: #047857; font-weight: 650; min-height: 0;
    }
    .add-link-pay-alert-msg.err { color: #b91c1c; }
    @keyframes addPop { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
    .hist-badge {
      display: inline-block; font-size: .72rem; font-weight: 700; padding: 4px 10px;
      border-radius: 999px; background: #e0f2fe; color: #0b3d6e;
      max-width: 100%; overflow: visible; white-space: nowrap; vertical-align: middle;
    }
    .hist-badge.visa { background: #ecfdf5; color: #047857; }
    .hist-badge.passeport { background: #fef3c7; color: #92400e; }
    .hist-badge.nif { background: #ede9fe; color: #5b21b6; }
    .st-badge {
      display: inline-flex; align-items: center; font-size: .74rem; font-weight: 750;
      padding: 5px 10px; border-radius: 999px; white-space: nowrap;
    }
    .st-badge.st-cours { background: #dbeafe; color: #1d4ed8; }
    .st-badge.st-done { background: #d1fae5; color: #047857; }
    .st-badge.st-cancel { background: #fee2e2; color: #b91c1c; }
    .st-badge.st-wait { background: #ffedd5; color: #c2410c; }
    .dpanel { display: none; }
    .dpanel.on {
      display: block; min-width: 0; max-width: 100%; overflow: hidden;
    }
    .card-t {
      background: #fff; border-radius: 18px; overflow: hidden;
      box-shadow: var(--shadow); border: 1px solid #eef2f7;
      max-width: 100%; min-width: 0; isolation: isolate;
    }
    .hist-card-wrap { padding: 14px 14px 10px; overflow: visible; }
    .hist-hstrip {
      display: flex; flex-direction: row; flex-wrap: nowrap;
      gap: 14px; overflow-x: auto; overflow-y: hidden;
      padding: 4px 2px 12px; scroll-snap-type: x mandatory;
      -webkit-overflow-scrolling: touch; overscroll-behavior-x: contain;
    }
    .hist-hstrip::-webkit-scrollbar { height: 8px; }
    .hist-hstrip::-webkit-scrollbar-thumb {
      background: #cbd5e1; border-radius: 999px;
    }
    .hist-hcard {
      flex: 0 0 min(360px, 86vw);
      scroll-snap-align: start;
      display: grid;
      grid-template-columns: auto 1fr auto;
      gap: 10px 12px;
      align-items: center;
      padding: 14px 14px 12px;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      background: linear-gradient(145deg, #ffffff, #f8fbff);
      box-shadow: 0 8px 22px rgba(15,23,42,.06);
      min-width: 280px;
      animation: espNifIn .35s ease both;
      transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .hist-hcard:hover {
      transform: translateY(-2px);
      border-color: #bfdbfe;
      box-shadow: 0 14px 30px rgba(37,99,235,.12);
    }
    .hist-hcard-ico {
      width: 44px; height: 44px; border-radius: 12px;
      display: grid; place-items: center; font-size: 1.05rem;
      background: #eff6ff; color: #1d4ed8;
    }
    .hist-hcard[data-type="nif"] .hist-hcard-ico { background: #ede9fe; color: #6d28d9; }
    .hist-hcard[data-type="passeport"] .hist-hcard-ico { background: #fef3c7; color: #b45309; }
    .hist-hcard[data-type="visa"] .hist-hcard-ico { background: #ecfdf5; color: #047857; }
    .hist-hcard-main { min-width: 0; }
    .hist-hcard-ref {
      font-weight: 800; color: #0b3d6e; letter-spacing: .03em;
      font-family: Consolas, ui-monospace, monospace; font-size: .95rem;
    }
    .hist-hcard-nom {
      font-size: .84rem; font-weight: 650; color: #0f172a;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px;
    }
    .hist-hcard-meta {
      display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-top: 6px;
    }
    .hist-hcard-detail {
      grid-column: 1 / -1;
      font-size: .78rem; color: #64748b;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .hist-hcard-date { font-size: .72rem; color: #94a3b8; }
    .hist-hcard-actions { display: flex; gap: 4px; align-items: flex-start; }
    .hist-hempty {
      width: 100%; min-width: 100%;
      text-align: center; padding: 36px 18px; color: #64748b;
    }
    .hist-hempty strong { display: block; color: #0f172a; margin: 8px 0 4px; font-size: 1rem; }
    .esp-dossiers { max-width: 1100px; }
    .esp-dossiers-head { margin-bottom: 16px; }
    .esp-dossiers-head h1 { font-size: 1.45rem; color: #0b3d6e; margin-bottom: 4px; }
    .esp-dossiers .hub-blocs {
      display: grid; grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 1rem; width: 100%; margin: 0 auto 16px;
    }
    .esp-dossiers .hub-bloc {
      --bloc-accent: #0b3d6e;
      position: relative; background: #fff; border-radius: 1rem;
      border: 1px solid #e8eef7; padding: 1.15rem 1rem 1rem 1.15rem;
      min-height: 108px; overflow: hidden;
      box-shadow: 0 8px 22px rgba(15,40,80,.08); cursor: pointer;
    }
    .esp-dossiers .hub-bloc::before {
      content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 5px;
      background: var(--bloc-accent);
    }
    .esp-dossiers .hub-bloc::after {
      content: ''; position: absolute; left: 0; right: 0; bottom: 0; height: 4px;
      background: linear-gradient(90deg, var(--bloc-accent), transparent 85%);
    }
    .esp-dossiers .hub-bloc-tag {
      position: absolute; top: 0; left: 0; padding: .28rem .65rem;
      border-radius: 0 0 .75rem 0; font-size: .62rem; font-weight: 900;
      letter-spacing: .06em; color: #fff; background: var(--bloc-accent);
    }
    .esp-dossiers .hub-bloc-body {
      display: flex; align-items: center; gap: .75rem; margin-top: 1.35rem;
    }
    .esp-dossiers .hub-bloc-ico {
      width: 2.6rem; height: 2.6rem; border-radius: .85rem;
      display: inline-flex; align-items: center; justify-content: center;
      font-size: 1.25rem; color: var(--bloc-accent); background: #f8fafc; flex: 0 0 auto;
    }
    .esp-dossiers .hub-bloc-label {
      flex: 1; font-size: .92rem; font-weight: 800; color: var(--bloc-accent); line-height: 1.25;
    }
    .esp-dossiers .hub-bloc-num { font-size: 1.65rem; font-weight: 900; color: var(--bloc-accent); }
    .esp-dossiers .hub-bloc.is-on { outline: 2px solid var(--bloc-accent); outline-offset: 2px; }
    .esp-dossiers .hub-bloc-panel { display: none; }
    #mdos-hub-list {
      display: none; position: fixed; inset: 0; z-index: 280;
      align-items: center; justify-content: center; padding: 1rem;
    }
    #mdos-hub-list.is-on { display: flex; }
    #mdos-hub-list .hub-list-veil {
      position: absolute; inset: 0; background: rgba(2,12,27,.55); backdrop-filter: blur(3px);
    }
    #mdos-hub-list .hub-list-panel {
      position: relative; z-index: 1; width: min(640px, 100%);
      max-height: min(82vh, 720px); background: #fff; border-radius: 1.15rem;
      box-shadow: 0 24px 60px rgba(2,12,27,.28);
      display: flex; flex-direction: column; overflow: hidden;
    }
    #mdos-hub-list .hub-list-head {
      padding: 1rem 1.15rem .85rem; border-bottom: 1px solid #e2e8f0;
      display: flex; align-items: flex-start; gap: .75rem;
    }
    #mdos-hub-list .hub-list-head h3 { margin: 0; font-size: 1.05rem; font-weight: 900; color: #0b3d6e; }
    #mdos-hub-list .hub-list-head p { margin: .2rem 0 0; font-size: .8rem; color: #64748b; }
    #mdos-hub-list .hub-list-search-wrap { padding: .75rem 1rem .65rem; border-bottom: 1px solid #e2e8f0; }
    #mdos-hub-list .hub-list-search-wrap label {
      display: block; font-size: .72rem; font-weight: 800; color: #334155; margin-bottom: .3rem;
    }
    #mdos-hub-list .hub-list-search {
      width: 100%; border: 1px solid #cbd5e1; border-radius: 10px;
      padding: .55rem .75rem; font-size: .9rem; font-weight: 700;
    }
    #mdos-hub-list .hub-list-close {
      margin-left: auto; color: #94a3b8; font-size: 1.15rem; background: transparent; border: 0; cursor: pointer;
    }
    #mdos-hub-list .hub-list-body { overflow: auto; padding: .65rem .85rem .85rem; flex: 1; }
    #mdos-hub-list .hub-list-row {
      display: grid; grid-template-columns: 1fr auto; gap: .35rem .75rem;
      padding: .7rem .75rem; border: 1px solid #e2e8f0; border-radius: .75rem;
      margin-bottom: .5rem; background: #f8fafc; width: 100%; text-align: left; font: inherit;
    }
    #mdos-hub-list .hub-list-code { font-weight: 900; color: #0b3d6e; font-size: .88rem; white-space: nowrap; }
    #mdos-hub-list .hub-list-name { font-weight: 750; color: #0f172a; }
    #mdos-hub-list .hub-list-meta { font-size: .74rem; color: #64748b; }
    #mdos-hub-list .hub-list-open {
      border: 0; background: transparent; font-size: .72rem; font-weight: 800;
      color: #2563eb; cursor: pointer; white-space: nowrap; align-self: center;
    }
    #mdos-hub-list .hub-list-open:disabled { color: #94a3b8; cursor: default; }
    #mdos-hub-list .hub-list-empty { text-align: center; color: #94a3b8; padding: 1.5rem; }
    .esp-dossiers .b-mdos-visa { --bloc-accent: #2563eb; }
    .esp-dossiers .b-mdos-passeport { --bloc-accent: #f97316; }
    .esp-dossiers .b-mdos-nif { --bloc-accent: #7c3aed; }
    .esp-dossiers .b-mdos-dv { --bloc-accent: #e11d48; }
    .esp-dossiers .b-mdos-tombola { --bloc-accent: #db2777; }
    .esp-dossiers .b-mdos-eec { --bloc-accent: #22c55e; }
    .esp-dossiers .b-mdos-colis { --bloc-accent: #0ea5e9; }
    .esp-dossiers .b-mdos-transfert { --bloc-accent: #4f46e5; }
    .esp-dossiers .b-mdos-booking { --bloc-accent: #d97706; }
    .esp-dossiers .b-mdos-assurance { --bloc-accent: #0891b2; }
    .mdos-list { display: flex; flex-wrap: wrap; gap: 12px; }
    .mdos-chip {
      display: inline-flex; align-items: center; gap: 10px;
      padding: 12px 14px; border-radius: 14px;
      border: 1px solid #dbe7f3; background: #fff;
      box-shadow: 0 8px 20px rgba(15,23,42,.05);
      cursor: pointer; font: inherit; text-align: left;
      transition: transform .15s, box-shadow .15s, border-color .15s;
      min-width: min(100%, 220px);
    }
    .mdos-chip:hover {
      transform: translateY(-2px); border-color: #93c5fd;
      box-shadow: 0 12px 28px rgba(37,99,235,.12);
    }
    .mdos-chip .mdos-code {
      font-family: Consolas, ui-monospace, monospace;
      font-weight: 800; color: #0b3d6e; letter-spacing: .03em; font-size: 1rem;
    }
    .mdos-chip .mdos-type {
      font-size: .72rem; font-weight: 700; color: #64748b;
      text-transform: uppercase; letter-spacing: .04em;
    }
    .mdos-chip .mdos-ico {
      width: 36px; height: 36px; border-radius: 10px;
      display: grid; place-items: center; background: #eff6ff; color: #1d4ed8;
    }
    .mdos-chip[data-type="nif"] .mdos-ico { background: #ede9fe; color: #6d28d9; }
    .mdos-chip[data-type="passeport"] .mdos-ico { background: #fef3c7; color: #b45309; }
    .mdos-chip[data-type="visa"] .mdos-ico { background: #ecfdf5; color: #047857; }
    .mdos-empty {
      width: 100%; text-align: center; padding: 28px 16px;
      color: #e2e8f0; background: rgba(255,255,255,.08);
      border-radius: 14px; border: 1px dashed rgba(226,232,255,.28);
    }
    @media (max-width: 900px) {
      .esp-dossiers .hub-blocs { grid-template-columns: 1fr; }
    }
    .esp-create { max-width: 1100px; }
    .esp-create-bar {
      display: flex; align-items: flex-start; gap: 14px; margin-bottom: 14px;
    }
    .esp-create-bar h1 { font-size: 1.35rem; color: #0b3d6e; margin: 0 0 4px; }
    .esp-create-back {
      border: 1px solid #e2e8f0; background: #fff; border-radius: 12px;
      padding: 10px 14px; font: inherit; font-weight: 700; color: #0b3d6e;
      cursor: pointer; display: inline-flex; align-items: center; gap: 8px;
      box-shadow: 0 6px 16px rgba(15,23,42,.05);
    }
    .esp-create-back:hover { border-color: #bfdbfe; background: #f8fbff; }
    .esp-create-frame-wrap {
      background: #fff; border: 1px solid #dbe7f3; border-radius: 18px;
      overflow: hidden; box-shadow: 0 16px 40px rgba(11,61,110,.1);
      min-height: min(78vh, 820px);
    }
    #esp-create-frame {
      display: block; width: 100%; height: min(78vh, 820px);
      border: 0; background: #fff;
    }
    @media (max-width: 860px) {
      .esp-create-bar { flex-direction: column; }
      #esp-create-frame, .esp-create-frame-wrap { min-height: 70vh; height: 70vh; }
    }
    .table-scroll {
      width: 100%; max-width: 100%;
      overflow-x: auto; overflow-y: hidden;
      -webkit-overflow-scrolling: touch; margin: 0; overscroll-behavior-x: contain;
    }
    table.hist {
      width: 100%; min-width: 860px;
      border-collapse: separate; border-spacing: 0;
      font-size: .86rem; table-layout: fixed;
    }
    table.hist th {
      background: #e8f1ff; color: #0f172a; text-align: left;
      font-weight: 700; padding: 14px 14px;
      position: sticky; top: 0; z-index: 1; white-space: nowrap;
    }
    table.hist td {
      padding: 14px; border-bottom: 1px solid #eef2f7;
      color: #334155; vertical-align: middle;
      overflow: hidden; word-break: break-word; overflow-wrap: anywhere;
    }
    table.hist tbody tr:last-child td { border-bottom: 0; }
    table.hist tbody tr:hover td { background: #f8fbff; }
    .hist-cell {
      display: block; max-width: 100%; overflow: hidden;
      text-overflow: ellipsis; white-space: nowrap;
    }
    .hist-cell.is-wrap {
      white-space: normal; display: -webkit-box;
      -webkit-line-clamp: 2; -webkit-box-orient: vertical; line-clamp: 2;
    }
    .hist-cell.is-ref {
      font-weight: 750; letter-spacing: .02em; color: #1d4ed8;
      font-variant-numeric: tabular-nums;
    }
    .hist-date-main { display: block; font-weight: 650; color: #0f172a; }
    .hist-date-sub { display: block; font-size: .74rem; color: #94a3b8; margin-top: 2px; }
    table.hist th:nth-child(1), table.hist td:nth-child(1) { width: 48px; }
    table.hist th:nth-child(2), table.hist td:nth-child(2) { width: 92px; }
    table.hist th:nth-child(3), table.hist td:nth-child(3) { width: 15%; }
    table.hist th:nth-child(4), table.hist td:nth-child(4) { width: 12%; }
    table.hist th:nth-child(5), table.hist td:nth-child(5) { width: 14%; min-width: 118px; }
    table.hist th:nth-child(6), table.hist td:nth-child(6) { width: 18%; }
    table.hist th:nth-child(7), table.hist td:nth-child(7) { width: 11%; }
    table.hist th:nth-child(8), table.hist td:nth-child(8) { width: 96px; }
    table.hist td:nth-child(5) .hist-badge {
      max-width: 100%; white-space: nowrap; overflow: visible; text-overflow: clip;
    }
    .hist-actions {
      display: inline-flex; align-items: center; gap: 8px; position: relative;
      z-index: 1;
    }
    .act-btn {
      width: 34px; height: 34px; border-radius: 50%; border: 1px solid #e2e8f0;
      background: #fff; color: #0b3d6e; display: grid; place-items: center;
      cursor: pointer; transition: background .15s, transform .15s, border-color .15s;
    }
    .act-btn:hover { background: #eff6ff; border-color: #bfdbfe; transform: translateY(-1px); }
    .act-btn svg { width: 15px; height: 15px; }
    .act-more-wrap { position: relative; z-index: 2; }
    .act-more-wrap.is-open { z-index: 80; }
    .act-menu {
      display: none; position: fixed; z-index: 90;
      min-width: 210px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;
      box-shadow: 0 16px 40px rgba(15,23,42,.18); padding: 6px;
      animation: menuIn .16s ease both;
    }
    .act-more-wrap.is-open .act-menu { display: block; }
    .act-menu button {
      display: block; width: 100%; text-align: left; border: 0; background: transparent;
      padding: 10px 12px; border-radius: 8px; font: inherit; font-size: .84rem; font-weight: 600;
      color: #334155; cursor: pointer;
    }
    .act-menu button:hover { background: #f1f5f9; color: #0b3d6e; }
    .act-menu button.is-danger { color: #dc2626; }
    .act-menu button.is-danger:hover { background: #fef2f2; }
    .empty {
      text-align: center; padding: 48px 16px; color: #64748b;
    }
    .empty-ico {
      width: 52px; height: 52px; margin: 0 auto 12px; border-radius: 50%;
      background: #eff6ff; color: #2563eb; display: grid; place-items: center;
    }
    .empty-ico svg { width: 24px; height: 24px; }
    .empty strong { display: block; color: #0f172a; font-size: .98rem; margin-bottom: 4px; }
    .pager { display: flex; justify-content: center; gap: 6px; padding: 16px; }
    .pager button {
      width: 32px; height: 32px; border-radius: 50%; border: 0; background: transparent;
      font: inherit; cursor: pointer; color: #334155;
    }
    .pager button.on { background: #0b3a6e; color: #fff; }

    .voy-card {
      background: #fff; border-radius: 18px; padding: 18px 20px; margin-bottom: 14px;
      box-shadow: 0 16px 40px rgba(15,23,42,.07); border: 1px solid #e2e8f0;
    }
    .voy-card h3 { margin: 0 0 6px; color: #0b3a6e; font-size: 1.05rem; }
    .voy-card .st { display: inline-block; background: #0d9488; color: #fff; font-size: .72rem; font-weight: 800;
      padding: 3px 8px; border-radius: 999px; margin-bottom: 8px; }
    .voy-card p { margin: 0; color: #64748b; font-size: .86rem; line-height: 1.5; }

    /* ——— Calendrier RDV espace (même backend que rendez-vous.php) ——— */
    .esp-rdv { max-width: none; position: relative; z-index: 1; height: 100%; display: flex; flex-direction: column; min-height: 0; }
    .esp-rdv-head { margin-bottom: 8px; flex-shrink: 0; }
    .esp-rdv-head h1 { font-size: 1.2rem; color: #fff; margin-bottom: 2px; text-shadow: 0 2px 18px rgba(0,0,0,.35); }
    .dpanel[data-dpanel="rdv"] .esp-rdv-head .subh { color: rgba(226, 232, 255, .9); font-size: .78rem; }
    .esp-rdv-layout {
      display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(250px, 0.85fr);
      gap: 12px; align-items: stretch; flex: 1; min-height: 0;
      overflow: hidden; max-height: 100%;
    }
    .dpanel[data-dpanel="rdv"].on {
      position: relative; z-index: 1;
      min-height: 0; height: 100%;
      display: flex; flex-direction: column;
      overflow: hidden;
    }
    body.is-dash.rdv-bg-on,
    body.is-dash:has(.dpanel[data-dpanel="rdv"].on),
    body.is-dash:has(.dpanel[data-dpanel="nif"].on),
    body.is-dash:has(.dpanel[data-dpanel="home"].on),
    body.is-dash:has(.dpanel[data-dpanel="dossiers"].on) {
      background: #070b1c;
      height: 100%;
      min-height: 100%;
    }
    html:has(body.rdv-bg-on),
    html:has(.dpanel[data-dpanel="rdv"].on),
    html:has(.dpanel[data-dpanel="nif"].on),
    html:has(.dpanel[data-dpanel="home"].on),
    html:has(.dpanel[data-dpanel="dossiers"].on) {
      height: 100%;
    }
    body.is-dash.rdv-bg-on .dash,
    body.is-dash:has(.dpanel[data-dpanel="rdv"].on) .dash,
    body.is-dash:has(.dpanel[data-dpanel="nif"].on) .dash,
    body.is-dash:has(.dpanel[data-dpanel="home"].on) .dash,
    body.is-dash:has(.dpanel[data-dpanel="dossiers"].on) .dash {
      background: #070b1c;
      min-height: 100%;
      height: 100%;
    }
    body.is-dash.rdv-bg-on .main,
    body.is-dash .main:has(.dpanel[data-dpanel="rdv"].on),
    body.is-dash .main:has(.dpanel[data-dpanel="nif"].on),
    body.is-dash .main:has(.dpanel[data-dpanel="home"].on),
    body.is-dash .main:has(.dpanel[data-dpanel="dossiers"].on) {
      position: relative;
      background: #070b1c;
      align-self: stretch;
      min-height: 100%;
      height: 100%;
      overflow: hidden;
    }
    body.is-dash .main:has(.dpanel[data-dpanel="home"].on),
    body.is-dash .main:has(.dpanel[data-dpanel="dossiers"].on) {
      overflow: auto;
    }
    .main > .esp-rdv-cosmos { display: none; }
    body.rdv-bg-on .main > .esp-rdv-cosmos,
    .main:has(.dpanel[data-dpanel="rdv"].on) > .esp-rdv-cosmos,
    .main:has(.dpanel[data-dpanel="nif"].on) > .esp-rdv-cosmos,
    .main:has(.dpanel[data-dpanel="home"].on) > .esp-rdv-cosmos,
    .main:has(.dpanel[data-dpanel="dossiers"].on) > .esp-rdv-cosmos {
      display: block;
      position: absolute;
      inset: 0;
      z-index: 0;
      pointer-events: none;
      overflow: hidden;
      background: #070b1c;
    }
    body.rdv-bg-on .main > *:not(.esp-rdv-cosmos),
    .main:has(.dpanel[data-dpanel="rdv"].on) > *:not(.esp-rdv-cosmos),
    .main:has(.dpanel[data-dpanel="nif"].on) > *:not(.esp-rdv-cosmos),
    .main:has(.dpanel[data-dpanel="home"].on) > *:not(.esp-rdv-cosmos),
    .main:has(.dpanel[data-dpanel="dossiers"].on) > *:not(.esp-rdv-cosmos) {
      position: relative;
      z-index: 1;
    }
    .main > #dash-top,
    body.rdv-bg-on .main > #dash-top,
    body.is-dash .main > #dash-top {
      z-index: 80;
    }
    #wallet-menu, .notif-dd, .user-menu-dd {
      z-index: 90;
    }
    body.rdv-bg-on .dpanel[data-dpanel="dossiers"] .esp-dossiers-head h1 {
      color: #fff;
      text-shadow: 0 2px 18px rgba(0,0,0,.35);
    }
    body.rdv-bg-on .dpanel[data-dpanel="dossiers"] .esp-dossiers-head .subh {
      color: rgba(226, 232, 255, .9);
    }
    body.rdv-bg-on .dpanel[data-dpanel="home"] .home-head-text h1 {
      color: #fff;
      text-shadow: 0 2px 18px rgba(0,0,0,.35);
    }
    body.rdv-bg-on .dpanel[data-dpanel="home"] .home-head-text .subh {
      color: rgba(226, 232, 255, .9);
    }
    body.rdv-bg-on .dpanel[data-dpanel="home"] .add-dossier-label {
      color: #fff;
      text-shadow: 0 2px 18px rgba(0,0,0,.35);
    }
    .esp-rdv-cosmos {
      position: absolute; inset: 0; z-index: 0; pointer-events: none; overflow: hidden;
      background: #070b1c;
    }
    .esp-rdv-cosmos video {
      position: absolute; inset: 0; width: 100%; height: 100%;
      object-fit: cover; object-position: center;
    }
    .esp-rdv-cosmos::after {
      content: ""; position: absolute; inset: 0; z-index: 1;
      background: rgba(7, 11, 28, .22);
    }
    @media (prefers-reduced-motion: reduce) {
      .esp-rdv-cosmos video { display: none; }
    }
    .esp-rdv-cal-card {
      position: relative; z-index: 1;
      background: rgba(255, 255, 255, .93); border: 1px solid rgba(255,255,255,.55);
      border-radius: 16px;
      box-shadow: 0 12px 32px rgba(15, 23, 42, .08); padding: 12px 12px 10px;
      backdrop-filter: blur(10px);
      min-height: 0; overflow: auto;
    }
    .esp-rdv-cal-top {
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
      gap: 10px; margin-bottom: 12px;
    }
    .esp-rdv-month-nav { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .esp-rdv-month-nav strong {
      font-size: 1.05rem; color: #0f172a; min-width: 8.5rem; margin-right: 4px;
    }
    .esp-rdv-ico {
      width: 34px; height: 34px; border-radius: 10px; border: 1px solid #e2e8f0;
      background: #f8fafc; color: #f57c00; font-size: 1.15rem; cursor: pointer; line-height: 1;
    }
    .esp-rdv-ico:active { transform: scale(.96); }
    .esp-rdv-today {
      border: 1px solid #fed7aa; background: #fff7ed; color: #c2410c;
      border-radius: 999px; padding: 7px 12px; font-size: .78rem; font-weight: 700; cursor: pointer;
    }
    .esp-rdv-view-tog {
      display: inline-flex; background: #f1f5f9; border-radius: 999px; padding: 3px; gap: 2px;
    }
    .esp-rdv-view-tog button {
      border: 0; background: transparent; border-radius: 999px; padding: 7px 14px;
      font-size: .78rem; font-weight: 700; color: #64748b; cursor: pointer;
    }
    .esp-rdv-view-tog button.is-on { background: #fff; color: #0b3d6e; box-shadow: 0 2px 8px rgba(15,23,42,.08); }
    .esp-rdv-dow {
      display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; margin-bottom: 6px;
    }
    .esp-rdv-dow span {
      text-align: center; font-size: .68rem; font-weight: 700; color: #94a3b8; text-transform: uppercase;
    }
    .esp-rdv-grid {
      display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px;
    }
    .esp-rdv-cell {
      min-height: 44px; background: #f8fafc; border: 1px solid #eef2f7; border-radius: 12px;
      padding: 6px; cursor: pointer; text-align: left; position: relative;
      transition: border-color .15s, box-shadow .15s, background .15s;
    }
    .esp-rdv-cell:hover:not(.is-out):not(.is-closed) { border-color: #fdba74; background: #fffbeb; }
    .esp-rdv-cell.is-out { opacity: .42; cursor: default; background: #f1f5f9; }
    .esp-rdv-cell.is-closed { background: #fef2f2; border-color: #fecaca; cursor: not-allowed; }
    .esp-rdv-cell.is-today .esp-rdv-daynum { color: #ea580c; font-weight: 800; }
    .esp-rdv-cell.is-sel {
      border-color: #f57c00; box-shadow: 0 0 0 2px rgba(245, 124, 0, .28); background: #fff;
    }
    .esp-rdv-cell.is-sel .esp-rdv-daynum {
      background: #f57c00; color: #fff; border-radius: 999px;
      width: 1.55rem; height: 1.55rem; display: inline-grid; place-items: center;
    }
    .esp-rdv-daynum {
      display: block; text-align: right; font-size: .78rem; font-weight: 700; color: #334155;
    }
    .esp-rdv-chip {
      margin-top: 6px; display: inline-flex; align-items: center; gap: 4px;
      font-size: .62rem; font-weight: 700; color: #0f172a; background: #fff;
      border-radius: 6px; padding: 2px 5px; max-width: 100%;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .esp-rdv-chip i {
      width: 6px; height: 6px; border-radius: 50%; flex: 0 0 6px; background: #f57c00;
    }
    .esp-rdv-chip.is-open i { background: #22c55e; }
    .esp-rdv-chip.is-closed-chip { background: #fee2e2; color: #991b1b; }
    .esp-rdv-chip.is-closed-chip i { background: #ef4444; }
    .esp-rdv-legend {
      display: flex; flex-wrap: wrap; gap: 10px 16px; margin-top: 14px; padding-top: 10px;
      border-top: 1px solid #eef2f7; font-size: .72rem; font-weight: 600; color: #64748b;
    }
    .esp-rdv-legend label { display: inline-flex; align-items: center; gap: 6px; cursor: default; }
    .esp-rdv-legend .lg {
      width: 10px; height: 10px; border-radius: 3px; display: inline-block;
    }
    .lg-conseil { background: #3b82f6; }
    .lg-passeport { background: #f57c00; }
    .lg-visa { background: #8b5cf6; }
    .lg-voyage { background: #ef4444; }
    .lg-docs { background: #10b981; }
    .esp-rdv-side {
      background: #fff; border: 1px solid #e8eef6; border-radius: 16px;
      box-shadow: 0 12px 32px rgba(15, 23, 42, .06); padding: 8px 10px 10px;
      display: flex; flex-direction: column; min-height: 0; max-height: 100%;
      overflow: hidden;
    }
    .esp-rdv-side-form {
      display: flex; flex-direction: column; min-height: 0; flex: 1; overflow: hidden;
    }
    .esp-rdv-form-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; padding-right: 2px; }
    .esp-rdv-side h2 { font-size: .92rem; color: #0f172a; margin: 0 0 2px; }
    .esp-rdv-side-empty p, .esp-rdv-side-desc { font-size: .72rem; color: #64748b; line-height: 1.3; margin: 0 0 6px; }
    .esp-rdv-row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
    .esp-rdv-side-form .esp-rdv-agency { display: none; }
    .esp-rdv-agency {
      display: flex; align-items: center; gap: 8px; margin: 4px 0 6px;
      padding: 5px 7px; background: #f8fafc; border-radius: 10px;
    }
    .esp-rdv-agency-av {
      width: 32px; height: 32px; border-radius: 50%; background: linear-gradient(145deg, #3b82f6, #1d4ed8);
      color: #fff; font-weight: 800; display: grid; place-items: center; font-size: .72rem;
    }
    .esp-rdv-agency strong { display: block; font-size: .78rem; color: #0f172a; }
    .esp-rdv-agency span { font-size: .65rem; color: #64748b; }
    .esp-rdv-meta { display: flex; flex-direction: column; gap: 2px; margin-bottom: 4px; font-size: .74rem; color: #334155; font-weight: 600; }
    .esp-rdv-meta-ico { margin-right: 4px; }
    .esp-rdv-lab {
      display: block; font-size: .65rem; font-weight: 700; color: #64748b; margin: 4px 0 2px;
    }
    .esp-rdv-side input, .esp-rdv-side select, .esp-rdv-side textarea {
      width: 100%; border: 1px solid #e2e8f0; border-radius: 8px; padding: 6px 8px;
      font: inherit; font-size: .8rem; background: #fff; color: #0f172a;
    }
    .esp-rdv-side textarea { resize: none; min-height: 32px; max-height: 32px; }
    .esp-rdv-slots {
      display: flex; flex-wrap: wrap; gap: 4px; max-height: 52px; overflow-y: auto;
      padding: 2px; margin-bottom: 2px;
    }
    .esp-rdv-slot {
      border: 1px solid #e2e8f0; background: #f8fafc; border-radius: 999px;
      padding: 7px 11px; font-size: .78rem; font-weight: 700; color: #0b3d6e; cursor: pointer;
    }
    .esp-rdv-slot.is-on {
      background: #f57c00; border-color: #f57c00; color: #fff;
    }
    .esp-rdv-slot.is-empty {
      border: 0; background: transparent; color: #94a3b8; cursor: default; font-weight: 600;
    }
    .esp-rdv-err { color: #b91c1c; font-size: .8rem; margin: 8px 0; }
    .esp-rdv-book {
      width: 100%; margin-top: 8px; border: 0; border-radius: 10px; padding: 11px 12px;
      background: #16a34a; color: #fff; font-weight: 800; font-size: .86rem; cursor: pointer;
      box-shadow: 0 8px 18px rgba(22, 163, 74, .28);
      flex: 0 0 auto; z-index: 3; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    }
    .esp-rdv-book:disabled { opacity: .55; cursor: wait; }
    .esp-rdv-book:active:not(:disabled) { transform: scale(.98); }
    .esp-rdv-cancel-link {
      display: block; text-align: center; margin-top: 4px; font-size: .65rem;
      color: #64748b; font-weight: 600; text-decoration: none; flex-shrink: 0;
    }
    .esp-rdv-check {
      display: inline-flex; margin: 8px 8px 0 0; padding: 9px 14px; border-radius: 10px;
      background: #0369a1; color: #fff; font-weight: 700; text-decoration: none; font-size: .82rem;
    }
    .esp-rdv-cancel-link:hover { color: #0b3d6e; }
    .esp-rdv-side-ok { text-align: center; padding: 8px 4px 4px; }
    .esp-rdv-ok-ico {
      width: 52px; height: 52px; margin: 0 auto 12px; border-radius: 50%;
      background: #dcfce7; color: #15803d; display: grid; place-items: center;
      font-size: 1.4rem; font-weight: 800;
    }
    .esp-rdv-ok-code {
      font-size: 1.25rem; font-weight: 800; color: #0b3d6e; letter-spacing: .04em;
      margin: 8px 0 10px;
    }
    .esp-rdv-pdf {
      display: inline-flex; margin: 12px 0; padding: 11px 16px; border-radius: 10px;
      background: #0b3d6e; color: #fff; font-weight: 700; text-decoration: none; font-size: .88rem;
    }
    .esp-rdv-again {
      display: block; width: 100%; margin-top: 8px; border: 1px solid #e2e8f0;
      background: #f8fafc; border-radius: 10px; padding: 11px; font-weight: 700;
      color: #0b3d6e; cursor: pointer;
    }
    @media (max-width: 960px) {
      .esp-rdv-layout { grid-template-columns: 1fr; }
      .esp-rdv, .dpanel[data-dpanel="rdv"].on { height: auto; }
      .esp-rdv-side { position: static; max-height: none; overflow: visible; }
      .esp-rdv-form-body { overflow: visible; }
      .esp-rdv-cell { min-height: 58px; }
    }
    @media (max-width: 480px) {
      .esp-rdv-cell { min-height: 48px; padding: 4px; }
      .esp-rdv-chip { display: none; }
      .esp-rdv-dow span { font-size: .6rem; }
      .esp-rdv-row2 { grid-template-columns: 1fr; }
    }

    /* ——— Recherche NIF (styles globaux) ——— */
    .dpanel[data-dpanel="nif"].on {
      height: 100%; min-height: 0; overflow: auto;
      display: flex; flex-direction: column; align-items: center; justify-content: center;
    }
    .esp-nif {
      width: min(560px, 100%); max-width: 560px; margin: 0 auto;
      animation: espNifIn .45s ease both;
    }
    .esp-nif-head { margin-bottom: 16px; text-align: center; }
    .esp-nif-head h1 { font-size: 1.45rem; color: #fff; margin-bottom: 4px; text-shadow: 0 2px 18px rgba(0,0,0,.35); }
    .dpanel[data-dpanel="nif"] .esp-nif-head .subh { color: rgba(226, 232, 255, .9); }
    .esp-nif-card {
      position: relative;
      background: linear-gradient(165deg, #ffffff 0%, #f8fbff 100%);
      border: 1px solid #dbe7f3;
      border-radius: 20px;
      padding: clamp(18px, 3vw, 28px);
      box-shadow: 0 14px 36px rgba(11, 61, 110, .08);
      overflow: hidden;
    }
    .esp-nif-card::before {
      content: '';
      position: absolute; top: -40px; right: -30px;
      width: 140px; height: 140px; border-radius: 50%;
      background: radial-gradient(circle, rgba(14,165,233,.18), transparent 70%);
      pointer-events: none; animation: kpiGlow 4s ease-in-out infinite;
    }
    .esp-nif-lab {
      display: block; font-size: .78rem; font-weight: 700;
      letter-spacing: .04em; text-transform: uppercase;
      color: #64748b; margin-bottom: 8px;
    }
    .esp-nif-row {
      display: flex; gap: 10px; flex-wrap: wrap; align-items: stretch;
      position: relative; z-index: 1;
    }
    .esp-nif-row input {
      flex: 1 1 200px; min-width: 0;
      border: 1.5px solid #cfe0f0; border-radius: 14px;
      padding: 14px 16px; font-size: 1.08rem;
      font-family: Consolas, ui-monospace, monospace; font-weight: 700;
      letter-spacing: .04em; text-transform: uppercase; color: #0f172a;
      background: #fff; outline: none;
      transition: border-color .2s, box-shadow .2s;
    }
    .esp-nif-row input:focus {
      border-color: #0b3d6e;
      box-shadow: 0 0 0 4px rgba(11, 61, 110, .12);
    }
    .esp-nif-go {
      flex: 0 0 auto; border: 0; border-radius: 14px; padding: 14px 22px;
      font-size: .95rem; font-weight: 700; color: #fff !important;
      background: linear-gradient(135deg, #0b3d6e, #0369a1) !important;
      cursor: pointer; font-family: inherit;
      box-shadow: 0 12px 26px rgba(11, 61, 110, .28);
      min-height: 50px; display: inline-flex; align-items: center;
      justify-content: center; gap: 8px;
      transition: transform .15s, box-shadow .2s, filter .2s;
    }
    .esp-nif-go:hover:not(:disabled) {
      filter: brightness(1.06);
      box-shadow: 0 14px 30px rgba(11, 61, 110, .34);
    }
    .esp-nif-go:disabled { opacity: .72; cursor: wait; }
    .esp-nif-go:active:not(:disabled) { transform: scale(.98); }
    .esp-nif-spin {
      width: 16px; height: 16px; border-radius: 50%;
      border: 2px solid rgba(255,255,255,.35); border-top-color: #fff;
      animation: espNifSpin .7s linear infinite; flex: 0 0 16px;
    }
    @keyframes espNifSpin { to { transform: rotate(360deg); } }
    .esp-nif-load {
      display: none; margin-top: 16px; padding: 16px; border-radius: 14px;
      background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af;
      font-size: .9rem; font-weight: 600; align-items: center; gap: 12px;
      animation: espNifIn .3s ease both;
    }
    .esp-nif-load.is-on { display: flex; }
    .esp-nif-load .esp-nif-spin {
      border-color: rgba(37,99,235,.25); border-top-color: #2563eb;
    }
    .esp-nif-alert {
      margin-top: 14px; padding: 12px 14px; border-radius: 12px;
      font-size: .88rem; line-height: 1.5; animation: espNifIn .35s ease both;
    }
    .esp-nif-alert.is-err {
      background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c;
    }
    .esp-nif-alert.is-info {
      background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af;
    }
    .esp-nif-result {
      margin-top: 18px; padding: 20px 18px; border-radius: 18px;
      background: linear-gradient(145deg, #f0f9ff, #ffffff 55%, #f8fafc);
      border: 1px solid #bae6fd;
      box-shadow: 0 10px 28px rgba(14, 165, 233, .1);
      animation: espNifIn .45s cubic-bezier(.22,.9,.28,1) both;
      position: relative; overflow: hidden;
    }
    .esp-nif-result::after {
      content: ''; position: absolute; left: -20%; top: -40%;
      width: 60%; height: 80%;
      background: radial-gradient(circle, rgba(14,165,233,.12), transparent 65%);
      pointer-events: none;
    }
    @keyframes espNifIn {
      from { opacity: 0; transform: translateY(10px); }
      to { opacity: 1; transform: none; }
    }
    .esp-nif-result .esp-nif-code {
      position: relative; z-index: 1; font-size: 1.4rem; font-weight: 800;
      color: #0b3d6e; font-family: Consolas, ui-monospace, monospace;
      text-align: center; margin-bottom: 12px; letter-spacing: .04em;
    }
    .esp-nif-result .esp-nif-meta {
      position: relative; z-index: 1; font-size: .92rem; color: #334155;
      line-height: 1.65; text-align: center;
    }
    .esp-nif-result .esp-nif-meta strong {
      display: block; font-size: 1.05rem; color: #0b3d6e; margin-bottom: 6px;
    }
    .esp-nif-badge {
      display: inline-block; margin-top: 8px; padding: .4rem .85rem;
      border-radius: 999px; font-size: .74rem; font-weight: 800;
    }
    .esp-nif-badge.is-wait {
      background: #fff7ed; color: #c2410c; border: 1px solid #fdba74;
    }
    .esp-nif-badge.is-ok {
      background: #ecfdf5; color: #047857; border: 1px solid #6ee7b7;
    }
    .esp-nif-badge.is-new {
      background: #eff6ff; color: #1d4ed8; border: 1px solid #93c5fd;
    }
    .esp-nif-hint {
      margin: 12px auto 0; max-width: 420px; font-size: .84rem;
      color: #64748b; line-height: 1.45;
    }
    .esp-nif-case {
      position: relative; z-index: 1; margin-top: 16px; padding: 18px 16px;
      border-radius: 16px;
      background: linear-gradient(165deg, #0b3d6e, #0369a1 55%, #0ea5e9);
      color: #fff; box-shadow: 0 16px 36px rgba(11, 61, 110, .28);
      animation: espNifPop .55s cubic-bezier(.22,.9,.28,1) both;
      text-align: center;
    }
    @keyframes espNifPop {
      from { opacity: 0; transform: translateY(12px) scale(.96); }
      to { opacity: 1; transform: none; }
    }
    .esp-nif-case .lbl {
      font-size: .7rem; font-weight: 700; letter-spacing: .1em;
      text-transform: uppercase; opacity: .88; margin-bottom: 8px;
    }
    .esp-nif-case .val {
      font-size: clamp(1.35rem, 5vw, 1.85rem); font-weight: 800;
      letter-spacing: .08em; word-break: break-word;
      font-family: Consolas, ui-monospace, monospace;
      text-shadow: 0 2px 12px rgba(0,0,0,.18);
    }
    .esp-nif-pdf {
      margin-top: 14px; display: flex; align-items: center; gap: 12px;
      padding: 12px 14px; border-radius: 12px;
      background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.24);
      text-decoration: none; color: #fff; text-align: left;
      transition: transform .2s ease, background .2s ease;
    }
    .esp-nif-pdf:hover {
      transform: translateY(-1px); background: rgba(255,255,255,.22);
    }
    .esp-nif-pdf .ico {
      width: 42px; height: 42px; border-radius: 10px;
      display: inline-flex; align-items: center; justify-content: center;
      background: #fff; color: #dc2626; font-size: 1.1rem; flex-shrink: 0;
    }
    .esp-nif-pdf .txt strong { display: block; font-size: .84rem; }
    .esp-nif-pdf .txt span { font-size: .7rem; opacity: .85; }
    .esp-nif-links {
      margin-top: 18px; display: flex; flex-wrap: wrap; gap: 10px;
      position: relative; z-index: 1;
    }
    .esp-nif-links button {
      border: 0; border-radius: 12px; min-height: 46px; padding: 11px 18px;
      font-weight: 700; font-size: .88rem; font-family: inherit; cursor: pointer;
      color: #fff !important; background: #0b3d6e !important;
      display: inline-flex; align-items: center; gap: 8px;
      box-shadow: 0 8px 20px rgba(11, 61, 110, .2);
      transition: transform .15s, filter .2s;
    }
    .esp-nif-links button.is-accent {
      background: linear-gradient(135deg, #0369a1, #0ea5e9) !important;
    }
    .esp-nif-links button:hover { filter: brightness(1.05); transform: translateY(-1px); }
    @media (max-width: 560px) {
      .esp-nif-row { flex-direction: column; }
      .esp-nif-go { width: 100%; }
      .esp-nif-links button { width: 100%; justify-content: center; }
    }
    @media (prefers-reduced-motion: reduce) {
      .esp-nif, .esp-nif-result, .esp-nif-case, .esp-nif-card::before { animation: none; }
      .esp-nif-spin { animation: none; }
    }


    body.is-dash .msg { color: #047857; min-height: 1.1em; }
    body.is-dash .msg.err { color: #b91c1c; }
    /* —— Paramètres (layout image) —— */
    .settings-page { max-width: 1180px; }
    .settings-page > h1 { font-size: 1.75rem; color: #0b3d6e; margin: 0 0 6px; font-weight: 800; }
    .settings-page > .subh { margin-bottom: 22px; }
    .set-card {
      background: #fff; border-radius: 18px; padding: 22px 22px 20px;
      box-shadow: 0 12px 32px rgba(15,23,42,.06); border: 1px solid rgba(15,23,42,.04);
      margin-bottom: 16px;
    }
    .set-card h2 {
      margin: 0 0 16px; font-size: 1.05rem; color: #0b3d6e; font-weight: 800;
      display: flex; align-items: center; gap: 10px;
    }
    .set-card h2 .ico {
      width: 34px; height: 34px; border-radius: 10px; flex: 0 0 34px;
      background: #eff6ff; color: #2563eb;
      display: grid; place-items: center;
    }
    .set-card h2 .ico svg { width: 18px; height: 18px; }
    .set-profile {
      display: grid; grid-template-columns: auto 1fr auto; gap: 20px 28px; align-items: end;
    }
    .set-photo-block { display: flex; align-items: center; gap: 16px; grid-column: 1 / -1; }
    @media (min-width: 900px) {
      .set-photo-block { grid-column: auto; }
    }
    .set-ava {
      width: 72px; height: 72px; border-radius: 50%; overflow: hidden;
      background: linear-gradient(145deg, #38bdf8, #1d4ed8);
      display: grid; place-items: center; color: #fff; font-weight: 800; font-size: 1.15rem;
      border: 3px solid #e2e8f0; flex: 0 0 72px;
    }
    .set-ava img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .set-photo-actions { display: flex; flex-direction: column; gap: 6px; }
    .set-photo-actions .hint { font-size: .75rem; color: #94a3b8; margin: 0; }
    .btn-ghost {
      display: inline-flex; align-items: center; gap: 8px;
      background: #fff; border: 1px solid #dbe3ef; border-radius: 10px;
      padding: 9px 14px; font: inherit; font-size: .84rem; font-weight: 650; color: #0b3d6e;
      cursor: pointer;
    }
    .btn-ghost:hover { background: #f8fafc; }
    .btn-ghost svg { width: 16px; height: 16px; }
    .set-fields { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; min-width: 0; }
    .set-field label {
      display: block; font-size: .78rem; font-weight: 700; color: #475569; margin-bottom: 6px;
    }
    .set-field input, .set-field select {
      width: 100%; border: 1px solid #dbe3ef; border-radius: 10px; padding: 11px 12px;
      font: inherit; font-size: .9rem; color: #0f172a; background: #fff; box-sizing: border-box;
    }
    .set-field input:focus, .set-field select:focus {
      outline: none; border-color: #93c5fd; box-shadow: 0 0 0 3px rgba(37,99,235,.12);
    }
    .set-field input[readonly] { background: #f8fafc; color: #64748b; }
    .btn-primary {
      border: 0; border-radius: 10px; padding: 12px 18px;
      background: #0b3d6e; color: #fff; font: inherit; font-weight: 700; font-size: .88rem;
      cursor: pointer; white-space: nowrap;
    }
    .btn-primary:hover { background: #0a3360; }
    .btn-primary.block { width: 100%; margin-top: 14px; }
    .set-grid {
      display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 8px;
    }
    .set-grid .set-card { margin-bottom: 0; height: 100%; box-sizing: border-box; }
    .pw-wrap { position: relative; }
    .pw-wrap input { padding-right: 42px; }
    .pw-wrap .eye-set {
      position: absolute; right: 8px; top: 50%; transform: translateY(-50%);
      border: 0; background: transparent; cursor: pointer; color: #94a3b8; padding: 4px;
      display: grid; place-items: center;
    }
    .pw-wrap .eye-set svg { width: 18px; height: 18px; }
    .seg {
      display: flex; background: #f1f5f9; border-radius: 10px; padding: 3px; gap: 2px;
    }
    .seg button {
      flex: 1; border: 0; background: transparent; border-radius: 8px;
      padding: 8px 10px; font: inherit; font-size: .8rem; font-weight: 650; color: #64748b;
      cursor: pointer;
    }
    .seg button.is-on { background: #0b3d6e; color: #fff; box-shadow: 0 4px 10px rgba(11,61,110,.25); }
    .set-row {
      display: flex; align-items: center; justify-content: space-between; gap: 12px;
      padding: 12px 0; border-bottom: 1px solid #f1f5f9; font-size: .88rem; color: #334155; font-weight: 600;
    }
    .set-row:last-child { border-bottom: 0; }
    .set-row button.linkish {
      border: 0; background: transparent; cursor: pointer; color: #94a3b8; padding: 4px;
      display: grid; place-items: center;
    }
    .set-row button.linkish svg { width: 18px; height: 18px; }
    .set-row.danger { color: #dc2626; }
    .toggle {
      position: relative; width: 44px; height: 24px; flex: 0 0 44px;
      border-radius: 999px; background: #cbd5e1; border: 0; cursor: pointer; padding: 0;
      transition: background .2s;
    }
    .toggle.on { background: #2563eb; }
    .toggle i {
      position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%;
      background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.15); transition: left .2s;
    }
    .toggle.on i { left: 23px; }
    body.is-dash-dark .main { background: #0f172a; }
    body.is-dash-dark.is-dash { background: #0b1220; }
    body.is-dash-dark .dash { background: #0b1220; }
    body.is-dash-dark .set-card, body.is-dash-dark .card-t,
    body.is-dash-dark .search, body.is-dash-dark .ico-btn, body.is-dash-dark .add-btn,
    body.is-dash-dark .kpi, body.is-dash-dark .tabs button:not(.is-on),
    body.is-dash-dark .user-menu-dd, body.is-dash-dark .act-menu {
      background: #1e293b; border-color: #334155; color: #e2e8f0;
    }
    body.is-dash-dark .settings-page > h1,
    body.is-dash-dark .set-card h2,
    body.is-dash-dark .main h1,
    body.is-dash-dark .kpi b,
    body.is-dash-dark .kpi span,
    body.is-dash-dark .add-dossier-label { color: #e2e8f0; }
    body.is-dash-dark .kpi small,
    body.is-dash-dark .subh { color: #94a3b8; }
    body.is-dash-dark .set-field input, body.is-dash-dark .set-field select {
      background: #0f172a; border-color: #334155; color: #e2e8f0;
    }
    body.is-dash-dark .set-field label { color: #94a3b8; }
    body.is-dash-dark .seg { background: #0f172a; }
    body.is-dash-dark .set-row { border-bottom-color: #334155; color: #cbd5e1; }
    body.is-dash-dark table.hist th { background: #1e3a5f; color: #e2e8f0; }
    body.is-dash-dark table.hist td { border-bottom-color: #334155; color: #cbd5e1; }
    @media (max-width: 980px) {
      .set-grid { grid-template-columns: 1fr; }
      .set-profile { grid-template-columns: 1fr; }
      .set-fields { grid-template-columns: 1fr; }
      .set-profile .btn-primary { width: 100%; }
    }
    .track-box {
      background: #fff; border-radius: 18px; padding: 28px; max-width: 640px;
      box-shadow: 0 16px 40px rgba(15,23,42,.07);
    }
    .track-row { display: flex; gap: 10px; margin: 16px 0 8px; }
    .track-row input {
      flex: 1; border: 1px solid #dbe3ef; border-radius: 12px; padding: 12px 14px;
      font: inherit; color: #0f172a; background: #f8fafc;
    }
    .track-row button {
      border: 0; border-radius: 12px; padding: 12px 18px; font: inherit; font-weight: 600;
      color: #fff; cursor: pointer; background: linear-gradient(135deg, #0b3d6e, #1d4ed8);
    }
    .steps { margin-top: 22px; display: flex; flex-direction: column; gap: 14px; }
    .step { display: flex; gap: 12px; align-items: flex-start; opacity: .45; }
    .step i {
      width: 12px; height: 12px; border-radius: 50%; background: #94a3b8; margin-top: 5px; flex: 0 0 12px;
    }
    .step.on { opacity: 1; }
    .step.on i { background: #10b981; box-shadow: 0 0 0 6px rgba(16,185,129,.18); }
    @media (max-width: 1100px) {
      .kpis { grid-template-columns: 1fr 1fr; gap: 10px; }
    }
    @media (max-width: 860px) {
      html, body, body.is-dash { overflow-x: hidden; max-width: 100%; }
      body.is-side-open { overflow: hidden; }
      .side-backdrop { z-index: 110; }
      .dash { grid-template-columns: 1fr; min-height: 100dvh; }
      .main {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        column-gap: 8px;
        padding: 10px 12px max(20px, env(safe-area-inset-bottom, 20px));
        overflow: visible !important;
        height: auto !important;
        min-height: 100%;
      }
      body.is-dash .main:has(.dpanel[data-dpanel="rdv"].on),
      body.is-dash .main:has(.dpanel[data-dpanel="nif"].on),
      body.is-dash .main:has(.dpanel[data-dpanel="home"].on),
      body.is-dash .main:has(.dpanel[data-dpanel="dossiers"].on),
      body.is-dash.rdv-bg-on .main {
        overflow: visible !important;
        height: auto !important;
      }
      .main > .esp-rdv-cosmos {
        grid-column: 1 / -1;
        grid-row: 1 / span 40;
      }
      .dash-mob-bar {
        display: flex; grid-column: 1 / 3; grid-row: 1;
        position: sticky; top: 0; z-index: 90;
        margin: 0; padding: 4px 0;
        background: transparent;
        min-width: 0;
      }
      .dash-mob-title {
        font-size: .88rem; font-weight: 800; color: #fff;
        letter-spacing: -.02em; min-width: 0;
        overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        text-shadow: 0 1px 8px rgba(0,0,0,.45);
      }
      body.is-dash:not(.rdv-bg-on) .dash-mob-title { color: #0b3d6e; text-shadow: none; }
      .side {
        position: fixed; left: 0; top: 0; z-index: 120;
        width: min(320px, 92vw); height: 100dvh; max-height: 100dvh;
        transform: translateX(-105%);
        transition: transform .28s ease;
        padding: max(16px, env(safe-area-inset-top, 16px)) 14px max(16px, env(safe-area-inset-bottom, 16px));
        overflow: hidden;
        gap: 4px;
      }
      body.is-side-open .side { transform: translateX(0); }
      .side-close {
        display: grid; place-items: center;
        position: absolute; top: max(10px, env(safe-area-inset-top, 10px)); right: 10px;
        width: 40px; height: 40px; border: 0; border-radius: 12px;
        background: rgba(255,255,255,.12); color: #fff; cursor: pointer; z-index: 2;
      }
      .side-close svg { width: 18px; height: 18px; }
      .side-ava { width: 58px; height: 58px; margin: 8px auto 8px; font-size: 1.15rem; }
      .side-name { font-size: .86rem; padding-right: 28px; }
      .side-mail { font-size: .7rem; margin: 2px 0 0; }
      .side-online { margin: 6px 0 10px; font-size: .74rem; }
      .nav {
        flex: 1 1 auto; min-height: 0; overflow-y: auto;
        gap: 4px; -webkit-overflow-scrolling: touch;
      }
      .nav button {
        min-height: 46px; padding: 10px 12px; font-size: .9rem;
        flex-shrink: 0; white-space: normal; line-height: 1.25;
      }
      .side-help { flex: 0 0 auto; margin-top: 8px; padding: 12px 12px 12px; }
      .side-help h3 { font-size: .88rem; }
      .side-help p { font-size: .72rem; margin-bottom: 10px; }
      .side-help-btn { min-height: 44px; }
      .kpis { grid-column: 1 / -1; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 16px; }
      .kpi { padding: 12px 12px 11px; border-radius: 14px; gap: 10px 12px; }
      .kpi-ico { width: 38px; height: 38px; }
      .kpi-ico i { font-size: .95rem; }
      .kpi b { font-size: 1.25rem; }
      .kpi span { font-size: .8rem; }
      .kpi small { font-size: .68rem; }
      .kpi::after { width: 64px; height: 64px; right: -14px; bottom: -18px; }
      .home-head { flex-direction: column; align-items: stretch; }
      .add-dossier { align-items: stretch; width: 100%; max-width: 100%; }
      .add-dossier-label { text-align: left; }
      .add-dossier-label::after { right: auto; left: 0; }
      .add-dossier-btns { justify-content: stretch; width: 100%; }
      .add-btn { flex: 1; min-width: 0; min-height: 44px; }
      .dpanel.on { overflow: visible; }
      .dpanel { grid-column: 1 / -1; min-width: 0; }
      .search { max-width: none; width: 100%; min-width: 0; grid-column: 1 / -1; grid-row: 2; margin: 8px 0 12px; }
      .search input { font-size: 16px; }
      .top { display: contents; }
      .top-actions {
        grid-column: 3; grid-row: 1; justify-self: end; align-self: center;
        justify-content: flex-end; flex-wrap: nowrap; gap: 6px;
        overflow: visible !important;
        max-width: min(52vw, 200px); z-index: 250;
        padding: 2px 0;
        pointer-events: auto;
      }
      .ico-btn { width: 40px; height: 40px; flex: 0 0 40px; position: relative; z-index: 2; }
      .hist-scroll, .table-scroll { margin: 0; overflow-x: visible; }
      table.hist { min-width: 0; width: 100%; table-layout: auto; }
      table.hist thead { display: none; }
      table.hist tbody { display: flex; flex-direction: column; gap: 10px; }
      table.hist tr {
        display: grid;
        grid-template-columns: 1fr auto;
        gap: 6px 10px;
        padding: 12px 12px;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 6px 16px rgba(15,23,42,.04);
      }
      table.hist td {
        border: 0; padding: 0; display: block; min-width: 0; width: auto !important;
      }
      table.hist td:nth-child(1) { display: none; }
      table.hist td:nth-child(2) { grid-column: 1 / 2; order: 1; }
      table.hist td:nth-child(3) { grid-column: 1 / 2; order: 3; font-weight: 700; color: #0f172a; }
      table.hist td:nth-child(4) { grid-column: 1 / 2; order: 4; }
      table.hist td:nth-child(5) { grid-column: 1 / 2; order: 5; }
      table.hist td:nth-child(6) { grid-column: 1 / -1; order: 6; color: #64748b; font-size: .82rem; }
      table.hist td:nth-child(7) { grid-column: 2 / 3; grid-row: 1 / 3; order: 2; justify-self: end; align-self: start; }
      table.hist td:nth-child(8) { grid-column: 1 / -1; order: 7; margin-top: 4px; }
      table.hist td.empty {
        grid-column: 1 / -1; text-align: center; padding: 22px 12px;
      }
      .hist-cell, .hist-cell.is-wrap {
        white-space: normal; overflow: visible; text-overflow: unset;
        display: block; -webkit-line-clamp: unset; line-clamp: unset;
      }
      .hist-badge, .st-badge { white-space: normal; }
      .hist-actions { justify-content: flex-start; flex-wrap: wrap; }
      .tabs { gap: 8px; flex-wrap: nowrap; overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 4px; }
      .tabs button { flex: 0 0 auto; min-height: 40px; }
      .esp-rdv-layout { grid-template-columns: 1fr; }
      .settings-page { grid-column: 1 / -1; }
      .settings-page .set-card { padding: 14px; }
      .set-profile { grid-template-columns: 1fr; }
      .set-fields { grid-template-columns: 1fr; }
      .set-row { flex-wrap: wrap; gap: 8px; }
      .notif-wrap, .user-menu-wrap, .wallet-wrap { position: static; overflow: visible !important; }
      .notif-dd, .user-menu-dd, #wallet-menu, .add-menu {
        position: fixed !important;
        left: 12px !important;
        right: 12px !important;
        top: 56px !important;
        bottom: auto !important;
        width: auto !important;
        max-width: none !important;
        max-height: min(70dvh, 520px);
        overflow: auto;
        z-index: 4000 !important;
        transform: none !important;
        filter: none !important;
      }
      #wallet-menu.is-open,
      .user-menu-dd.is-open,
      .add-menu.is-open { display: block !important; }
      .notif-dd.is-open { display: flex !important; }
      .user-menu-dd button, .add-menu button, .wallet-opt {
        min-height: 46px; white-space: normal; line-height: 1.3;
      }
      .act-menu {
        min-width: min(240px, calc(100vw - 24px));
        max-width: calc(100vw - 16px);
      }
      .esp-nif { width: 100%; max-width: none; }
      .esp-nif-row input { font-size: 16px; }
      #esp-create-frame, .esp-create-frame-wrap { min-height: 78dvh; height: 78dvh; }
      .mdos-chip { min-width: 0; width: 100%; }
      .hub-blocs { grid-template-columns: 1fr !important; }
      .track-row { flex-direction: column; }
      .track-row button { width: 100%; }
    }
    @media (max-width: 480px) {
      .kpis { grid-template-columns: 1fr 1fr; gap: 8px; }
      .kpi { padding: 10px 8px 9px; gap: 8px; }
      .kpi-body { min-width: 0; }
      .kpi span, .kpi small { overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; line-clamp: 2; }
      .kpi b { font-size: 1.15rem; }
      .main { padding: 8px 10px max(16px, env(safe-area-inset-bottom, 16px)); }
      .main h1 { font-size: 1.2rem; }
      .shell { padding: 12px 10px; }
      .intro p { max-width: none; }
      .tel-row { flex-wrap: wrap; }
      .otp-row input { width: min(42px, 13vw); font-size: 16px; }
      .tabs button { font-size: .76rem; padding: 8px 11px; }
      .ico-btn { width: 38px; height: 38px; flex: 0 0 38px; }
      .add-btn { font-size: .82rem; padding: 10px 12px; }
      .dash-mob-title { font-size: .78rem; }
      .top-actions { max-width: min(58vw, 176px); gap: 4px; }
      .side { width: min(100vw - 28px, 320px); }
      .nav button { font-size: .88rem; }
    }

    .esp-msg-done.is-on { display: block; }

    /* ——— Modals À propos / Suppression ——— */
    #espace-modal-about,
    #espace-modal-delete {
      display: none; position: fixed; inset: 0; z-index: 130;
      align-items: center; justify-content: center; padding: 1.25rem;
    }
    #espace-modal-about.is-open,
    #espace-modal-delete.is-open { display: flex; }
    .esp-ui-veil {
      position: absolute; inset: 0;
      background:
        radial-gradient(ellipse at 18% 80%, rgba(37, 99, 235, .22), transparent 42%),
        radial-gradient(ellipse at 88% 12%, rgba(11, 61, 110, .28), transparent 48%),
        rgba(6, 16, 42, .58);
      backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
    }
    .esp-ui-card {
      position: relative; z-index: 1; width: 100%; max-width: 480px;
      background: #fff; border-radius: 22px; padding: 1.65rem 1.45rem 1.35rem;
      box-shadow: 0 28px 60px rgba(15, 23, 42, .3);
      max-height: min(90vh, 720px); overflow: auto;
      border: 1px solid rgba(11, 61, 110, .08);
      animation: gPop .28s ease both;
    }
    .esp-ui-card--danger { max-width: 460px; }
    .esp-ui-close {
      position: absolute; top: 12px; right: 12px; z-index: 2;
      width: 34px; height: 34px; border-radius: 9999px; border: 0;
      background: #eff6ff; color: #64748b; cursor: pointer;
      display: grid; place-items: center;
    }
    .esp-ui-close:hover { background: #dbeafe; color: #0b3d6e; }
    .esp-ui-hero {
      width: 52px; height: 52px; border-radius: 16px; margin: 0 auto 14px;
      background: linear-gradient(145deg, #0b3d6e, #1d4ed8);
      color: #fff; display: grid; place-items: center;
      box-shadow: 0 10px 24px rgba(11, 61, 110, .28);
    }
    .esp-ui-hero svg { width: 26px; height: 26px; }
    .esp-ui-hero--danger { background: linear-gradient(145deg, #991b1b, #dc2626); box-shadow: 0 10px 24px rgba(220, 38, 38, .28); }
    .esp-ui-title {
      margin: 0 0 8px; text-align: center; font-size: 1.28rem; font-weight: 800; color: #0b3d6e;
    }
    .esp-ui-body { font-size: .88rem; line-height: 1.65; color: #334155; }
    .esp-ui-body p { margin: 0 0 .85rem; }
    .esp-ui-body p:last-child { margin-bottom: 0; }
    .esp-ui-steps { display: none; }
    .esp-ui-steps.is-on { display: block; }
    .esp-ui-check {
      display: flex; align-items: flex-start; gap: 10px; margin: 14px 0 16px;
      font-size: .84rem; color: #334155; font-weight: 600; line-height: 1.45;
    }
    .esp-ui-check input { margin-top: 3px; width: 16px; height: 16px; accent-color: #0b3d6e; flex: 0 0 16px; }
    .esp-ui-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; margin-top: 16px; }
    .esp-ui-btn {
      border: 0; border-radius: 10px; padding: 11px 16px; font: inherit; font-size: .86rem; font-weight: 700;
      cursor: pointer;
    }
    .esp-ui-btn:disabled { opacity: .55; cursor: wait; }
    .esp-ui-btn--ghost { background: #f1f5f9; color: #475569; }
    .esp-ui-btn--ghost:hover { background: #e2e8f0; }
    .esp-ui-btn--primary { background: #0b3d6e; color: #fff; }
    .esp-ui-btn--primary:hover { background: #0a3360; }
    .esp-ui-btn--danger { background: #dc2626; color: #fff; }
    .esp-ui-btn--danger:hover { background: #b91c1c; }
    .esp-ui-field { margin-bottom: 12px; }
    .esp-ui-field label { display: block; font-size: .78rem; font-weight: 700; color: #475569; margin-bottom: 6px; }
    .esp-ui-field input {
      width: 100%; border: 1px solid #dbe3ef; border-radius: 10px; padding: 11px 12px;
      font: inherit; font-size: .9rem; color: #0f172a; background: #fff; box-sizing: border-box;
    }
    .esp-ui-field input:focus { outline: none; border-color: #93c5fd; box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
    .esp-ui-hint { font-size: .78rem; color: #64748b; margin: 0 0 10px; line-height: 1.45; }
    .esp-ui-err { font-size: .8rem; color: #b91c1c; min-height: 1.1em; margin: 4px 0 0; }
    .esp-ui-otp {
      display: flex; gap: 8px; justify-content: center; margin: 12px 0 8px;
    }
    .esp-ui-otp input {
      width: 48px; text-align: center; font-size: 1.2rem; font-weight: 700;
      border: 1px solid #dbe3ef; border-radius: 10px; padding: 10px 0; color: #0b3d6e;
    }
    .set-row button.linkish.is-info { color: #2563eb; }
    .set-row button.linkish.is-info:hover { color: #0b3d6e; }

    /* ——— Modal MESSAGE (maquette premium + animation) ——— */
    #espace-modal-message {
      display: none; position: fixed; inset: 0; z-index: 4100;
      align-items: center; justify-content: center;
      padding: max(.75rem, env(safe-area-inset-top)) max(.85rem, env(safe-area-inset-right)) max(.85rem, env(safe-area-inset-bottom)) max(.85rem, env(safe-area-inset-left));
    }
    #espace-modal-message.is-open { display: flex; }
    .esp-msg-veil {
      position: absolute; inset: 0;
      background:
        radial-gradient(ellipse at 15% 85%, rgba(59, 130, 246, .22), transparent 45%),
        radial-gradient(ellipse at 88% 12%, rgba(37, 99, 235, .28), transparent 48%),
        rgba(8, 20, 48, .52);
      backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
      opacity: 0; animation: espMsgVeilIn .35s ease forwards;
    }
    #espace-modal-message.is-open .esp-msg-veil { animation: espMsgVeilIn .35s ease forwards; }
    @keyframes espMsgVeilIn { from { opacity: 0; } to { opacity: 1; } }
    .esp-msg-card {
      position: relative; z-index: 1; width: min(100%, 440px);
      background:
        radial-gradient(ellipse 70% 45% at 8% 0%, rgba(147, 197, 253, .45), transparent 55%),
        radial-gradient(ellipse 65% 40% at 100% 100%, rgba(191, 219, 254, .55), transparent 50%),
        #fff;
      border-radius: clamp(22px, 5vw, 32px);
      padding: clamp(1.25rem, 4vw, 1.85rem) clamp(1rem, 4vw, 1.55rem) clamp(1.1rem, 3.5vw, 1.45rem);
      box-shadow: 0 28px 70px rgba(15, 23, 42, .28), 0 0 0 1px rgba(191, 219, 254, .55);
      max-height: min(92dvh, 760px); overflow: auto;
      -webkit-overflow-scrolling: touch;
      opacity: 0; transform: translateY(18px) scale(.94);
      animation: espMsgCardIn .45s cubic-bezier(.22, 1, .36, 1) .05s forwards;
    }
    @keyframes espMsgCardIn {
      from { opacity: 0; transform: translateY(22px) scale(.93); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }
    .esp-msg-close {
      position: absolute; top: 12px; right: 12px; z-index: 3;
      width: 36px; height: 36px; border-radius: 9999px; border: 0;
      background: rgba(241, 245, 249, .9); color: #94a3b8; cursor: pointer;
      display: grid; place-items: center;
      transition: background .2s, color .2s, transform .2s;
    }
    .esp-msg-close:hover { background: #e2e8f0; color: #0f172a; transform: rotate(90deg); }
    .esp-msg-hero-wrap {
      position: relative; width: 92px; height: 92px;
      margin: .2rem auto 1rem; display: grid; place-items: center;
    }
    .esp-msg-hero {
      width: 82px; height: 82px; border-radius: 9999px;
      background: linear-gradient(145deg, #60a5fa 0%, #3b82f6 42%, #2563eb 100%);
      display: grid; place-items: center; color: #fff;
      box-shadow:
        0 0 0 10px rgba(59, 130, 246, .12),
        0 14px 32px rgba(37, 99, 235, .38);
      animation: espMsgPulse 2.4s ease-in-out infinite;
    }
    .esp-msg-hero svg { width: 36px; height: 36px; }
    .esp-msg-spark {
      position: absolute; top: 6px; right: 2px;
      display: flex; flex-direction: column; gap: 4px; align-items: flex-end;
      pointer-events: none;
    }
    .esp-msg-spark i {
      display: block; height: 2.5px; border-radius: 999px;
      background: linear-gradient(90deg, #93c5fd, #2563eb);
      transform-origin: right center;
      animation: espMsgSpark 1.6s ease-in-out infinite;
    }
    .esp-msg-spark i:nth-child(1) { width: 16px; animation-delay: 0s; }
    .esp-msg-spark i:nth-child(2) { width: 12px; animation-delay: .12s; }
    .esp-msg-spark i:nth-child(3) { width: 8px; animation-delay: .24s; }
    @keyframes espMsgPulse {
      0%, 100% { transform: scale(1); box-shadow: 0 0 0 10px rgba(59,130,246,.12), 0 14px 32px rgba(37,99,235,.35); }
      50% { transform: scale(1.04); box-shadow: 0 0 0 14px rgba(59,130,246,.18), 0 18px 40px rgba(37,99,235,.42); }
    }
    @keyframes espMsgSpark {
      0%, 100% { opacity: .45; transform: translateX(0) scaleX(1); }
      50% { opacity: 1; transform: translateX(2px) scaleX(1.08); }
    }
    .esp-msg-title {
      text-align: center; font-size: clamp(1.35rem, 4.5vw, 1.65rem); font-weight: 800;
      letter-spacing: .08em; color: #0b3d6e; margin: 0;
    }
    .esp-msg-sub {
      text-align: center; font-size: clamp(.8rem, 2.8vw, .9rem); color: #64748b;
      margin: .55rem auto 1.2rem; line-height: 1.5; max-width: 34ch;
    }
    .esp-msg-box {
      display: flex; align-items: flex-start; gap: .75rem;
      border: 1.5px solid #bfdbfe; border-radius: 16px;
      padding: .9rem .95rem; background: rgba(248, 251, 255, .92);
      margin-bottom: .75rem; min-height: 4.2rem;
      box-shadow: 0 6px 18px rgba(37, 99, 235, .05);
      animation: espMsgRowIn .4s ease both;
    }
    .esp-msg-box.is-locked { border-color: #e2e8f0; background: #f8fafc; box-shadow: none; }
    .esp-msg-ico {
      width: 38px; height: 38px; border-radius: 9999px; flex: 0 0 38px;
      background: linear-gradient(145deg, #60a5fa, #2563eb);
      color: #fff; display: grid; place-items: center; margin-top: 1px;
      box-shadow: 0 6px 14px rgba(37, 99, 235, .28);
    }
    .esp-msg-box.is-locked .esp-msg-ico {
      background: #e2e8f0; color: #94a3b8; box-shadow: none;
    }
    .esp-msg-ico svg { width: 17px; height: 17px; }
    .esp-msg-box-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: .35rem; }
    #esp-msg-admin-text {
      font-size: .94rem; color: #0f172a; line-height: 1.5;
      white-space: pre-wrap; word-break: break-word; min-width: 0; font-weight: 600;
    }
    #esp-msg-admin-text.is-empty { color: #94a3b8; font-style: italic; font-weight: 500; }
    .esp-msg-meta {
      display: none; align-items: center; justify-content: flex-end; gap: 6px;
      font-size: .72rem; color: #64748b; font-weight: 650;
    }
    .esp-msg-box:not(.is-locked) .esp-msg-meta { display: inline-flex; }
    .esp-msg-meta .checks {
      display: inline-flex; color: #2563eb; gap: -2px;
    }
    .esp-msg-meta .checks svg { width: 14px; height: 14px; margin-left: -5px; }
    .esp-msg-meta .checks svg:first-child { margin-left: 0; }
    @keyframes espMsgRowIn {
      from { opacity: 0; transform: translateY(8px); }
      to { opacity: 1; transform: none; }
    }
    #esp-msg-reply-wrap { display: none; margin-bottom: .9rem; }
    #esp-msg-reply-wrap.is-on { display: block; animation: espMsgRowIn .35s ease both; }
    #esp-msg-reply-wrap label {
      display: block; font-size: .72rem; font-weight: 700; color: #64748b;
      text-transform: uppercase; letter-spacing: .04em; margin-bottom: .4rem;
    }
    #esp-msg-reply {
      width: 100%; border: 1.5px solid #93c5fd; border-radius: 14px;
      padding: .75rem .85rem; font: inherit; font-size: .92rem; color: #0f172a;
      outline: none; resize: vertical; min-height: 72px; background: #fff;
      box-sizing: border-box;
    }
    #esp-msg-reply:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
    #esp-msg-reply:disabled {
      background: #f1f5f9; border-color: #e2e8f0; color: #94a3b8; cursor: not-allowed;
    }
    .esp-msg-docs { display: none; flex-direction: column; gap: .55rem; margin-bottom: .9rem; }
    .esp-msg-docs.is-on { display: flex; }
    .esp-msg-doc {
      display: flex; align-items: center; gap: .7rem;
      padding: .7rem .75rem; border-radius: 16px;
      background: rgba(248, 251, 255, .95); border: 1.5px solid #bfdbfe;
      color: #0f172a; text-decoration: none;
      box-shadow: 0 6px 16px rgba(37, 99, 235, .06);
      transition: transform .15s, box-shadow .15s;
      animation: espMsgRowIn .4s ease both;
    }
    .esp-msg-doc:hover { transform: translateY(-1px); box-shadow: 0 10px 22px rgba(37,99,235,.1); }
    .esp-msg-doc-ico {
      position: relative; width: 42px; height: 42px; flex: 0 0 42px;
      border-radius: 12px; background: linear-gradient(145deg, #60a5fa, #2563eb);
      color: #fff; display: grid; place-items: center;
    }
    .esp-msg-doc-ico svg { width: 20px; height: 20px; }
    .esp-msg-doc-ico .ok {
      position: absolute; right: -4px; bottom: -4px;
      width: 16px; height: 16px; border-radius: 50%;
      background: #22c55e; color: #fff; display: grid; place-items: center;
      border: 2px solid #fff; box-shadow: 0 2px 6px rgba(34,197,94,.35);
    }
    .esp-msg-doc-ico .ok svg { width: 8px; height: 8px; }
    .esp-msg-doc-body { flex: 1; min-width: 0; }
    .esp-msg-doc-name {
      display: block; font-size: .84rem; font-weight: 750; color: #0b3d6e;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .esp-msg-doc-meta { display: block; margin-top: 2px; font-size: .72rem; color: #94a3b8; font-weight: 600; }
    .esp-msg-doc-dl {
      width: 38px; height: 38px; flex: 0 0 38px; border-radius: 50%;
      background: linear-gradient(145deg, #3b82f6, #1d4ed8); color: #fff;
      display: grid; place-items: center;
      box-shadow: 0 8px 18px rgba(37, 99, 235, .32);
    }
    .esp-msg-doc-dl svg { width: 16px; height: 16px; }
    .esp-msg-drop {
      display: none; border: 1.5px dashed #93c5fd; border-radius: 16px;
      padding: 1rem; text-align: center; margin-bottom: .9rem; background: #f8fbff;
      cursor: pointer; transition: border-color .2s, background .2s;
    }
    .esp-msg-drop.is-on { display: block; animation: espMsgRowIn .35s ease both; }
    .esp-msg-drop:hover, .esp-msg-drop:focus { border-color: #2563eb; background: #eff6ff; outline: none; }
    .esp-msg-drop-title { font-size: .86rem; color: #334155; font-weight: 650; margin: .35rem 0; }
    .esp-msg-drop-meta { font-size: .72rem; color: #94a3b8; line-height: 1.4; margin: 0; }
    .esp-msg-browse { color: #2563eb; text-decoration: underline; cursor: pointer; }
    .esp-msg-send {
      width: 100%; border: 0; border-radius: 14px; padding: .9rem 1rem;
      font: inherit; font-weight: 800; font-size: .92rem; letter-spacing: .04em;
      color: #fff; cursor: pointer;
      background: linear-gradient(135deg, #3b82f6, #1d4ed8);
      box-shadow: 0 12px 26px rgba(37, 99, 235, .28);
      display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
      transition: transform .15s, filter .15s;
    }
    .esp-msg-send:hover:not(:disabled) { filter: brightness(1.05); transform: translateY(-1px); }
    .esp-msg-send:disabled { opacity: .45; cursor: not-allowed; background: #94a3b8; box-shadow: none; }
    .esp-msg-send.is-hidden { display: none; }
    .esp-msg-lock-hint {
      display: none; margin-top: .15rem; margin-bottom: .75rem;
      font-size: .78rem; color: #b45309; background: #fffbeb; border: 1px solid #fde68a;
      border-radius: 12px; padding: .55rem .7rem; line-height: 1.4; font-weight: 650;
    }
    .esp-msg-lock-hint.is-on { display: block; }
    .esp-msg-done {
      display: none; margin-top: .85rem; padding-top: .85rem;
      border-top: 1px solid #e8f0fe;
      font-size: .78rem; color: #64748b; font-weight: 650; line-height: 1.45;
      align-items: center; justify-content: center; gap: .55rem; text-align: left;
    }
    .esp-msg-done.is-on { display: flex; animation: espMsgRowIn .35s ease both; }
    .esp-msg-done .shield {
      width: 28px; height: 28px; flex: 0 0 28px; border-radius: 8px;
      background: #eff6ff; color: #2563eb; display: grid; place-items: center;
    }
    .esp-msg-done .shield svg { width: 14px; height: 14px; }
    .esp-msg-done .sep {
      width: 1px; align-self: stretch; background: #dbeafe; flex: 0 0 1px;
    }
    #btn-messages .dot { display: none; }
    #btn-messages.has-msg .dot { display: block; }
    #btn-messages.has-msg {
      animation: espMsgIcoRing 1.8s ease-in-out infinite;
    }
    @keyframes espMsgIcoRing {
      0%, 100% { box-shadow: 0 8px 20px rgba(15,23,42,.06); }
      50% { box-shadow: 0 0 0 4px rgba(37,99,235,.18), 0 10px 24px rgba(37,99,235,.18); }
    }
    #btn-notif .dot { display: none; }
    #btn-notif.has-unread .dot { display: grid; background: #dc2626; place-items: center; color: #fff; font-size: .58rem; font-weight: 800; min-width: 16px; height: 16px; padding: 0 3px; border-radius: 999px; }
    #btn-notif.is-push-on:not(.has-unread) .dot { display: block; background: #22c55e; min-width: 8px; width: 8px; height: 8px; padding: 0; }
    .notif-wrap { position: relative; }
    .notif-dd {
      display: none; position: absolute; top: calc(100% + 10px); right: 0; z-index: 35;
      width: min(360px, calc(100vw - 24px));
      max-height: min(420px, 70vh);
      background: #fff; border-radius: 16px; border: 1px solid #e2e8f0;
      box-shadow: 0 20px 50px rgba(15,23,42,.16);
      overflow: hidden; flex-direction: column;
      animation: menuIn .18s ease both;
    }
    .notif-dd.is-open { display: flex; }
    .notif-dd-head {
      display: flex; align-items: center; justify-content: space-between; gap: 10px;
      padding: 14px 16px; border-bottom: 1px solid #eef2f7;
    }
    .notif-dd-head strong { font-size: .95rem; color: #0f172a; }
    .notif-dd-head button {
      border: 0; background: transparent; color: #2563eb; font-size: .78rem;
      font-weight: 700; cursor: pointer; padding: 4px 6px; border-radius: 8px;
    }
    .notif-dd-head button:hover { background: #eff6ff; }
    .notif-dd-list { overflow: auto; flex: 1 1 auto; padding: 6px; max-height: min(340px, 55vh); }
    .notif-empty { padding: 28px 18px; text-align: center; color: #64748b; font-size: .88rem; line-height: 1.45; }
    .notif-item {
      display: block; width: 100%; text-align: left; border: 0; background: transparent;
      padding: 12px; border-radius: 12px; cursor: pointer; transition: background .15s; font: inherit; color: inherit;
    }
    .notif-item:hover { background: #f8fafc; }
    .notif-item { border-left: 3px solid transparent; }
    .notif-item.is-unread { background: #dbeafe; border-left-color: #1d4ed8; }
    .notif-item:not(.is-unread) .ni-title { font-weight: 500; color: #64748b; }
    .notif-item.is-unread .ni-title { font-weight: 800; color: #0b3d6e; }
    .notif-item .ni-top { display: flex; justify-content: space-between; gap: 8px; align-items: flex-start; }
    .notif-item .ni-title { font-size: .86rem; font-weight: 700; color: #0f172a; line-height: 1.3; }
    .notif-item .ni-time { font-size: .68rem; color: #94a3b8; white-space: nowrap; }
    .notif-item .ni-body { margin-top: 4px; font-size: .78rem; color: #64748b; line-height: 1.4; }
    .notif-item .ni-code {
      display: inline-block; margin-top: 6px; font-size: .7rem; font-weight: 700;
      color: #0b3d6e; background: #eff6ff; padding: 2px 8px; border-radius: 999px;
      font-family: Consolas, ui-monospace, monospace;
    }
    body.is-dash-dark .notif-dd { background: #0f172a; border-color: #1e293b; }
    body.is-dash-dark .notif-dd-head { border-bottom-color: #1e293b; }
    body.is-dash-dark .notif-dd-head strong { color: #f1f5f9; }
    body.is-dash-dark .notif-item:hover { background: #1e293b; }
    body.is-dash-dark .notif-item.is-unread { background: #172554; }
    body.is-dash-dark .notif-item .ni-title { color: #f8fafc; }
    body.is-dash-dark .notif-item .ni-body { color: #94a3b8; }
    body.is-dash-dark .notif-empty { color: #94a3b8; }

    /* ——— Modal récap dossier (œil) + confirm delete ——— */
    #espace-modal-dossier,
    #espace-modal-unlink {
      display: none; position: fixed; inset: 0; z-index: 125;
      align-items: center; justify-content: center;
      padding: max(.75rem, env(safe-area-inset-top)) .85rem max(.85rem, env(safe-area-inset-bottom));
    }
    #espace-modal-dossier.is-open,
    #espace-modal-unlink.is-open,
    #espace-modal-pinpay.is-open { display: flex; }
    #espace-modal-pinpay {
      display: none; position: fixed; inset: 0; z-index: 300;
      align-items: center; justify-content: center;
      padding: max(.75rem, env(safe-area-inset-top)) .85rem max(.85rem, env(safe-area-inset-bottom));
    }
    .pinpay-load { display: flex; flex-direction: column; align-items: center; gap: 14px; padding: 18px 8px 8px; text-align: center; }
    .pinpay-spin {
      width: 52px; height: 52px; border-radius: 50%;
      border: 4px solid #dbeafe; border-top-color: #1d4ed8;
      animation: pinpaySpin .8s linear infinite;
    }
    @keyframes pinpaySpin { to { transform: rotate(360deg); } }
    .pinpay-ok { color: #047857; font-weight: 800; }
    .pinpay-err { color: #b91c1c; font-weight: 700; line-height: 1.45; }
    .pinpay-wa { display: flex; flex-direction: column; gap: 8px; margin-top: 12px; }
    .pinpay-wa a {
      display: block; text-align: center; text-decoration: none;
      border-radius: 12px; padding: 12px 14px; font-weight: 800; font-size: .86rem;
    }
    .pinpay-wa .wa-claim { background: #25d366; color: #052e16; }
    .pinpay-wa .wa-pay { background: #0b3d6e; color: #fff; }
    .esp-dos-veil {
      position: absolute; inset: 0;
      background: rgba(8, 20, 48, .52);
      backdrop-filter: blur(7px); -webkit-backdrop-filter: blur(7px);
    }
    .esp-dos-card {
      position: relative; z-index: 1; width: min(100%, 460px);
      background:
        radial-gradient(ellipse 70% 40% at 0% 0%, rgba(147,197,253,.35), transparent 55%),
        #fff;
      border-radius: 22px; padding: 1.35rem 1.25rem 1.2rem;
      box-shadow: 0 28px 60px rgba(15,23,42,.28);
      max-height: min(90dvh, 720px); overflow: auto;
      animation: espMsgCardIn .4s cubic-bezier(.22,1,.36,1) both;
    }
    .esp-dos-card--sm { max-width: 400px; }
    .esp-dos-close {
      position: absolute; top: 12px; right: 12px; width: 34px; height: 34px;
      border: 0; border-radius: 999px; background: #f1f5f9; color: #64748b;
      display: grid; place-items: center; cursor: pointer;
    }
    .esp-dos-close:hover { background: #e2e8f0; color: #0f172a; }
    .esp-dos-kicker {
      display: inline-flex; align-items: center; gap: 6px;
      font-size: .72rem; font-weight: 750; letter-spacing: .04em; text-transform: uppercase;
      color: #2563eb; background: #eff6ff; border-radius: 999px; padding: 5px 10px; margin-bottom: 10px;
    }
    .esp-dos-title {
      margin: 0 0 4px; font-size: 1.25rem; font-weight: 800; color: #0b3d6e;
    }
    .esp-dos-code {
      margin: 0 0 14px; font-size: .88rem; font-weight: 750; color: #1d4ed8;
      font-variant-numeric: tabular-nums;
    }
    .esp-dos-status {
      display: inline-flex; margin: 0 0 14px; font-size: .78rem; font-weight: 750;
      padding: 5px 10px; border-radius: 999px; background: #dbeafe; color: #1d4ed8;
    }
    .esp-dos-list {
      list-style: none; margin: 0; padding: 0;
      border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden;
    }
    .esp-dos-list li {
      display: flex; justify-content: space-between; gap: 12px;
      padding: 11px 14px; border-bottom: 1px solid #eef2f7;
      font-size: .86rem;
    }
    .esp-dos-list li:last-child { border-bottom: 0; }
    .esp-dos-list li span { color: #64748b; font-weight: 600; flex: 0 0 42%; }
    .esp-dos-list li strong {
      color: #0f172a; font-weight: 700; text-align: right; word-break: break-word;
    }
    .esp-dos-actions {
      display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; margin-top: 16px;
    }
    .esp-dos-btn {
      border: 0; border-radius: 12px; padding: 11px 16px; font: inherit;
      font-size: .86rem; font-weight: 700; cursor: pointer;
    }
    .esp-dos-btn--ghost { background: #f1f5f9; color: #475569; }
    .esp-dos-btn--primary { background: #1d4ed8; color: #fff; box-shadow: 0 8px 18px rgba(29,78,216,.25); }
    .esp-dos-btn--danger { background: #dc2626; color: #fff; }
    .esp-dos-btn:disabled { opacity: .55; cursor: wait; }
    .esp-dos-warn {
      margin: 0 0 14px; padding: 12px 14px; border-radius: 14px;
      background: #fff7ed; border: 1px solid #fdba74; color: #9a3412;
      font-size: .86rem; line-height: 1.55; font-weight: 550;
    }
    .esp-dos-loading, .esp-dos-empty {
      text-align: center; color: #64748b; padding: 28px 12px; font-size: .9rem;
    }
    @media (max-width: 480px) {
      .esp-msg-card {
        width: 100%; max-width: none;
        border-radius: 24px 24px 18px 18px;
        max-height: min(94dvh, 100%);
      }
      .esp-msg-hero-wrap { width: 84px; height: 84px; }
      .esp-msg-hero { width: 74px; height: 74px; }
      .esp-msg-hero svg { width: 32px; height: 32px; }
      .esp-msg-doc-name { white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; line-clamp: 2; overflow: hidden; }
    }
    @media (prefers-reduced-motion: reduce) {
      .esp-msg-veil, .esp-msg-card, .esp-msg-hero, .esp-msg-spark i,
      .esp-msg-box, .esp-msg-doc, #btn-messages.has-msg {
        animation: none !important;
      }
      .esp-msg-card { opacity: 1; transform: none; }
      .esp-msg-veil { opacity: 1; }
    }
    <?php if (function_exists('pf_loader_css')) echo pf_loader_css(); ?>
  </style>
</head>
<body<?= $pfLoggedIn ? ' class="is-dash"' : '' ?>>
  <!-- Pas d’autoplay : sinon Chrome garde le spinner (load iframe bloqué) -->
  <video class="bg-video" id="pf-auth-bg" muted loop playsinline preload="none" aria-hidden="true">
    <source src="https://paisiblefly.com/utilisateurs.mp4" type="video/mp4">
  </video>
  <div class="bg-shade" aria-hidden="true"></div>
  <div class="wrap" id="auth-root">
    <div class="shell" role="main">
      <div class="intro">
        <h1 id="pf-title"><?= htmlspecialchars($pfTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        <p id="pf-lead"><?= htmlspecialchars($pfLead, ENT_QUOTES, 'UTF-8') ?></p>
      </div>
      <div class="forms">
        <form id="view-signup" class="pane<?= $pfBootView === 'signup' && !$pfLoggedIn ? ' is-on' : '' ?>" data-view="signup" action="<?= $q('signup') ?>" method="post">
          <input type="hidden" name="from_iframe" value="1">
          <div class="field"><label for="su-nom">Votre nom</label><input id="su-nom" name="nom" type="text" autocomplete="name" placeholder="Atles Lundvall" required></div>
          <div class="field"><label for="su-email">Votre e-mail</label><input id="su-email" name="email" type="email" autocomplete="email" placeholder="atles@gmail.com" required></div>
          <div class="field">
            <label for="su-tel">Numéro de téléphone</label>
            <div class="tel-row">
              <div class="dial-wrap">
                <button type="button" class="dial-btn" id="dial-btn" aria-haspopup="listbox" aria-expanded="false" title="Indicatif pays">
                  <span id="dial-flag"><img class="dial-flag" src="https://flagcdn.com/w40/cd.png" width="22" height="15" alt="RD Congo"></span> <span id="dial-code">+243</span>
                </button>
                <div class="dial-pop" id="dial-pop">
                  <input type="search" id="dial-search" placeholder="Rechercher un pays…" autocomplete="off">
                  <div class="dial-list" id="dial-list" role="listbox"></div>
                </div>
              </div>
              <input id="su-tel" class="tel-num" name="telephone" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="Numéro sans indicatif">
              <input type="hidden" name="dial" id="su-dial" value="+243">
            </div>
          </div>
          <div class="field"><label for="su-pass">Créer un mot de passe</label>
            <div class="pass-wrap"><input id="su-pass" name="password" type="password" autocomplete="new-password" required minlength="8"><button type="button" class="eye" data-eye="su-pass" aria-label="Afficher le mot de passe"></button></div>
            <p class="hint"><?= $passHint ?></p>
          </div>
          <div class="field"><label for="su-pass2">Répéter le mot de passe</label>
            <div class="pass-wrap"><input id="su-pass2" name="password2" type="password" autocomplete="new-password" required minlength="8"><button type="button" class="eye" data-eye="su-pass2" aria-label="Afficher le mot de passe"></button></div>
          </div>
          <div class="actions">
            <button type="submit" class="btn">S'inscrire</button>
          </div>
          <div class="actions oauth-actions" aria-label="Connexion sociale">
            <p class="sep-or">OU</p>
            <button type="button" class="btn-google" id="btn-google-signup" data-google-login="1">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23 12.3c0-.8-.1-1.6-.2-2.3H12v4.4h6.2c-.3 1.4-1.1 2.6-2.3 3.4v2.8h3.7c2.2-2 3.4-5 3.4-8.3z"/><path fill="#34A853" d="M12 24c3.1 0 5.7-1 7.6-2.8l-3.7-2.8c-1 .7-2.3 1.1-3.9 1.1-3 0-5.5-2-6.4-4.7H1.8v2.9C3.7 21.4 7.5 24 12 24z"/><path fill="#FBBC05" d="M5.6 14.8c-.2-.7-.4-1.4-.4-2.8s.1-1.5.4-2.2V7H1.8C1 8.6.6 10.3.6 12s.4 3.4 1.2 5l3.8-2.2z"/><path fill="#EA4335" d="M12 4.8c1.7 0 3.2.6 4.4 1.7l3.3-3.3C17.7 1.2 15.1 0 12 0 7.5 0 3.7 2.6 1.8 6.4L5.6 9.3C6.5 6.6 9 4.8 12 4.8z"/></svg>
              Se connecter avec Google
            </button>
          </div>
          <p class="foot">Déjà membre ? <button type="button" class="link-btn" data-go="login">Se connecter ici</button></p>
          <p class="msg" data-msg></p>
        </form>

        <form id="view-login" class="pane<?= $pfBootView === 'login' && !$pfLoggedIn ? ' is-on' : '' ?>" data-view="login" action="<?= $q('login') ?>" method="post" autocomplete="off">
          <input type="hidden" name="from_iframe" value="1">
          <input type="text" name="pf_trap" tabindex="-1" aria-hidden="true" autocomplete="username" style="position:absolute;left:-9999px;height:0;width:0;opacity:0" value="">
          <div class="field"><label for="li-email">Votre e-mail</label><input id="li-email" name="email" type="email" autocomplete="off" value="" placeholder="atles@gmail.com" required readonly></div>
          <div class="field"><label for="li-pass">Votre mot de passe</label>
            <div class="pass-wrap"><input id="li-pass" name="password" type="password" autocomplete="new-password" value="" placeholder="" required readonly><button type="button" class="eye" data-eye="li-pass" aria-label="Afficher le mot de passe"></button></div>
          </div>
          <div class="actions">
            <button type="submit" class="btn">Se connecter</button>
          </div>
          <div class="actions oauth-actions" aria-label="Connexion sociale">
            <p class="sep-or">OU</p>
            <button type="button" class="btn-google" id="btn-google-login" data-google-login="1">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23 12.3c0-.8-.1-1.6-.2-2.3H12v4.4h6.2c-.3 1.4-1.1 2.6-2.3 3.4v2.8h3.7c2.2-2 3.4-5 3.4-8.3z"/><path fill="#34A853" d="M12 24c3.1 0 5.7-1 7.6-2.8l-3.7-2.8c-1 .7-2.3 1.1-3.9 1.1-3 0-5.5-2-6.4-4.7H1.8v2.9C3.7 21.4 7.5 24 12 24z"/><path fill="#FBBC05" d="M5.6 14.8c-.2-.7-.4-1.4-.4-2.8s.1-1.5.4-2.2V7H1.8C1 8.6.6 10.3.6 12s.4 3.4 1.2 5l3.8-2.2z"/><path fill="#EA4335" d="M12 4.8c1.7 0 3.2.6 4.4 1.7l3.3-3.3C17.7 1.2 15.1 0 12 0 7.5 0 3.7 2.6 1.8 6.4L5.6 9.3C6.5 6.6 9 4.8 12 4.8z"/></svg>
              Se connecter avec Google
            </button>
          </div>
          <p class="foot"><button type="button" class="link-btn" data-go="forgot">Mot de passe oublié ?</button></p>
          <p class="foot">Pas encore de compte ? <button type="button" class="link-btn" data-go="signup">S'inscrire</button></p>
          <p class="msg" data-msg></p>
        </form>

        <form id="view-forgot" class="pane<?= $pfBootView === 'forgot' && !$pfLoggedIn ? ' is-on' : '' ?>" data-view="forgot" action="<?= $q('forgot') ?>" method="post">
          <input type="hidden" name="from_iframe" value="1">
          <div class="field"><label for="fo-email">Votre e-mail</label><input id="fo-email" name="email" type="email" autocomplete="email" required></div>
          <button type="submit" class="btn">Envoyer le lien</button>
          <p class="foot"><button type="button" class="link-btn" data-go="login">Retour à la connexion</button></p>
          <p class="msg" data-msg></p>
        </form>

        <form id="view-reset" class="pane<?= $pfBootView === 'reset' && !$pfLoggedIn ? ' is-on' : '' ?>" data-view="reset" action="<?= $q('reset') ?>" method="post">
          <input type="hidden" name="from_iframe" value="1">
          <input type="hidden" name="token" id="reset-token" value="<?= htmlspecialchars($resetToken, ENT_QUOTES, 'UTF-8') ?>">
          <div class="field"><label for="rs-pass">Nouveau mot de passe</label>
            <div class="pass-wrap"><input id="rs-pass" name="password" type="password" autocomplete="new-password" required minlength="8"><button type="button" class="eye" data-eye="rs-pass" aria-label="Afficher le mot de passe"></button></div>
            <p class="hint"><?= $passHint ?></p>
          </div>
          <div class="field"><label for="rs-pass2">Répéter le mot de passe</label>
            <div class="pass-wrap"><input id="rs-pass2" name="password2" type="password" autocomplete="new-password" required minlength="8"><button type="button" class="eye" data-eye="rs-pass2" aria-label="Afficher le mot de passe"></button></div>
          </div>
          <button type="submit" class="btn">Enregistrer</button>
          <p class="foot"><button type="button" class="link-btn" data-go="login">Retour à la connexion</button></p>
          <p class="msg" data-msg></p>
        </form>

        <form id="view-otp" class="pane<?= $pfBootView === 'otp' && !$pfLoggedIn ? ' is-on' : '' ?>" data-view="otp">
          <p class="foot" id="otp-hint" style="margin:0 0 10px">Saisissez le code à 6 chiffres envoyé par e-mail.</p>
          <div class="otp-row" id="otp-row">
            <input maxlength="1" inputmode="numeric" aria-label="chiffre 1">
            <input maxlength="1" inputmode="numeric" aria-label="chiffre 2">
            <input maxlength="1" inputmode="numeric" aria-label="chiffre 3">
            <input maxlength="1" inputmode="numeric" aria-label="chiffre 4">
            <input maxlength="1" inputmode="numeric" aria-label="chiffre 5">
            <input maxlength="1" inputmode="numeric" aria-label="chiffre 6">
          </div>
          <button type="submit" class="btn">Valider le code</button>
          <p class="foot" id="otp-sms-miss-wrap" hidden style="margin-top:10px">
            <button type="button" class="link-btn" id="otp-sms-miss">Code non reçu ?</button>
          </p>
          <div id="otp-channel-fallback" hidden style="margin-top:8px">
            <p class="foot" id="otp-channel-fallback-hint" style="margin:0 0 8px">Choisissez un autre canal pour recevoir le code :</p>
            <div style="display:flex;flex-wrap:wrap;gap:8px">
              <button type="button" class="btn" id="otp-send-sms" style="margin-top:0;flex:1;min-width:140px;background:#0f766e">SMS</button>
              <button type="button" class="btn" id="otp-send-whatsapp" style="margin-top:0;flex:1;min-width:140px">WhatsApp</button>
              <button type="button" class="btn" id="otp-send-email" style="margin-top:0;flex:1;min-width:140px;background:#334155">E-mail</button>
            </div>
          </div>
          <p class="foot"><button type="button" class="link-btn" id="otp-resend">Renvoyer le code</button></p>
          <p class="foot"><button type="button" class="link-btn" data-go="login">Annuler</button></p>
          <p class="msg" data-msg></p>
        </form>

        <div id="view-account" class="pane account<?= ($pfBootView === 'account' || $pfLoggedIn) ? ' is-on' : '' ?>" data-view="account">
          <p class="msg" data-msg>Ouverture de votre espace…</p>
          <p class="hint" style="text-align:center;margin-top:8px">Un instant, nous chargeons votre tableau de bord.</p>
        </div>
      </div>
    </div>
  </div>

  <div class="boot-load" id="boot-load" aria-live="polite">
    <?php
    if (function_exists('pf_loader_markup')) {
        echo pf_loader_markup(array('overlay' => false, 'id' => 'pf-boot-inner', 'text' => 'Préparation de votre espace…'));
    } else {
        echo '<div class="spin" aria-hidden="true"></div><p>Préparation de votre espace…</p>';
    }
    ?>
  </div>

  <div class="dash" id="dash">
    <div class="side-backdrop" id="side-backdrop" aria-hidden="true"></div>
    <aside class="side" id="dash-side">
      <button type="button" class="side-close" id="dash-side-close" aria-label="Fermer le menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6L6 18"/></svg>
      </button>
      <div class="side-ava" id="dash-ava">PF</div>
      <div class="side-name" id="dash-name">—</div>
      <div class="side-mail" id="dash-mail">—</div>
      <div class="side-online" aria-live="polite"><i aria-hidden="true"></i> En ligne</div>
      <nav class="nav" aria-label="Espace utilisateur">
        <button type="button" class="is-on" data-panel="home">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-5v-6H10v6H5a1 1 0 0 1-1-1z"/></svg>
          Tableau de bord
        </button>
        <button type="button" data-panel="dossiers">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
          Mes dossiers
        </button>
        <button type="button" data-panel="rdv">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
          Rendez-vous
        </button>
        <button type="button" data-panel="nif">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m20 20-3-3"/></svg>
          Recherche NIF
        </button>
        <button type="button" data-go-site="passeport-basic">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="6" y="3" width="12" height="18" rx="2"/><circle cx="12" cy="10" r="2.2"/><path d="M9 16h6"/></svg>
          Passeport
        </button>
        <button type="button" data-panel="settings">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9c.3.6.9 1 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
          Paramètres
        </button>
      </nav>
      <div class="side-help">
        <h3>Besoin d'aide ?</h3>
        <p>Notre équipe est disponible pour vous accompagner.</p>
        <button type="button" class="side-help-btn" id="btn-side-help" data-go-site="assistance">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><path d="M4 14a2 2 0 0 0 2 2h1v-4H6a2 2 0 0 0-2 2zm16 0a2 2 0 0 1-2 2h-1v-4h1a2 2 0 0 1 2 2z"/><path d="M9 18h6"/></svg>
          Nous contacter
        </button>
      </div>
      <button type="button" class="side-out" id="btn-logout" hidden aria-hidden="true">Déconnexion</button>
    </aside>
    <section class="main">
      <div class="esp-rdv-cosmos" id="esp-rdv-cosmos" aria-hidden="true">
        <video id="esp-rdv-bgvid" muted loop playsinline preload="none">
          <source src="https://paisiblefly.com/univer-1.mp4" type="video/mp4">
        </video>
      </div>
      <div class="dash-mob-bar">
        <button type="button" class="dash-burger" id="dash-burger" aria-label="Ouvrir le menu">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <strong class="dash-mob-title">Espace Paisible Fly</strong>
      </div>
      <div class="top" id="dash-top">
        <label class="search"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3-3"/></svg>
          <input type="text" id="dash-search" name="pf_dash_search_q" placeholder="Rechercher un dossier, NIF, passeport..." aria-label="Rechercher un dossier, NIF, passeport" value="" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore="true" data-form-type="other" inputmode="search" readonly onfocus="this.removeAttribute('readonly')">
        </label>
        <div class="top-actions">
          <button type="button" class="ico-btn" id="btn-messages" title="Messages" aria-label="Messages"><span class="dot" id="btn-messages-dot" hidden></span>
            <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 7 9-7"/></svg>
          </button>
          <div class="wallet-wrap">
            <button type="button" class="ico-btn" id="btn-wallet" title="Portefeuille" aria-label="Portefeuille" aria-haspopup="menu" aria-expanded="false" aria-controls="wallet-menu">
              <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8"><path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H19a1 1 0 0 1 1 1v2"/><rect x="2" y="7" width="20" height="12" rx="2"/><path d="M16 13h2.5a1.5 1.5 0 0 0 0-3H16v3z"/></svg>
              <span id="wallet-badge" class="dash-icon-badge is-count" hidden aria-hidden="true">1</span>
            </button>
            <div id="wallet-menu" role="menu" aria-label="Modes de paiement">
              <p class="wallet-menu-title">Comment souhaitez-vous payer ?</p>
              <button type="button" class="wallet-opt opt-mobile" data-pay="mobile" role="menuitem">
                <span class="wo-ico"><i class="fa-solid fa-mobile-screen-button"></i></span>
                <span>Mobile monnaie</span>
              </button>
              <button type="button" class="wallet-opt opt-bank" data-pay="bank" role="menuitem">
                <span class="wo-ico"><i class="fa-solid fa-building-columns"></i></span>
                <span>Virement bancaire</span>
              </button>
              <button type="button" class="wallet-opt opt-visa" data-pay="visa" role="menuitem">
                <span class="wo-ico"><i class="fa-brands fa-cc-visa"></i></span>
                <span>Carte Visa</span>
              </button>
            </div>
          </div>
          <div class="notif-wrap">
            <button type="button" class="ico-btn" id="btn-notif" title="Notifications" aria-label="Notifications" aria-haspopup="true" aria-expanded="false"><span class="dot" id="btn-notif-dot" hidden></span>
              <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 7 3 9H3s3-2 3-9"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>
            </button>
            <div class="notif-dd" id="notif-dd" role="dialog" aria-label="Notifications" hidden>
              <div class="notif-dd-head">
                <strong>Notifications</strong>
                <button type="button" id="notif-mark-all">Tout marquer lu</button>
              </div>
              <div class="notif-dd-list" id="notif-list">
                <div class="notif-empty">Aucune notification pour le moment.</div>
              </div>
            </div>
          </div>
          <div class="user-menu-wrap">
            <button type="button" class="ico-btn" id="btn-user-menu" title="Profil" aria-label="Profil" aria-haspopup="menu" aria-expanded="false">
              <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8"><circle cx="12" cy="8" r="3.5"/><path d="M5 19.5c1.5-3.2 4-4.5 7-4.5s5.5 1.3 7 4.5"/></svg>
            </button>
            <div class="user-menu-dd" id="user-menu-dd" role="menu" hidden>
              <div class="user-menu-head">
                <strong id="um-name">—</strong>
                <span id="um-mail">—</span>
              </div>
              <button type="button" data-um="profile" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3.5"/><path d="M5 19.5c1.5-3.2 4-4.5 7-4.5s5.5 1.3 7 4.5"/></svg>
                Mon profil
              </button>
              <button type="button" data-um="edit" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                Modifier mes informations
              </button>
              <button type="button" data-um="security" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                Sécurité et mot de passe
              </button>
              <button type="button" data-um="prefs" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M4 12h2m12 0h2M12 4v2m0 12v2"/></svg>
                Préférences
              </button>
              <button type="button" class="is-danger" data-um="logout" id="um-logout" role="menuitem">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
                Se déconnecter
              </button>
            </div>
          </div>
        </div>
      </div>
      <div class="kpis" id="dash-kpis">
        <div class="kpi">
          <div class="kpi-ico" aria-hidden="true"><i class="fa-solid fa-folder-open"></i></div>
          <div class="kpi-body"><b id="kpi-demandes">0</b><span>Demandes</span><small>Total reçu</small></div>
        </div>
        <div class="kpi">
          <div class="kpi-ico" aria-hidden="true"><i class="fa-solid fa-spinner"></i></div>
          <div class="kpi-body"><b id="kpi-cours">0</b><span>En cours</span><small>En traitement</small></div>
        </div>
        <div class="kpi">
          <div class="kpi-ico" aria-hidden="true"><i class="fa-solid fa-calendar-check"></i></div>
          <div class="kpi-body"><b id="kpi-rdv">0</b><span>Rendez-vous</span><small>À venir</small></div>
        </div>
        <div class="kpi">
          <div class="kpi-ico" aria-hidden="true"><i class="fa-solid fa-truck-fast"></i></div>
          <div class="kpi-body"><b id="kpi-colis">0</b><span>Colis suivis</span><small>Actifs</small></div>
        </div>
      </div>
      <div class="dpanel on" data-dpanel="home">
      <div class="home-head">
        <div class="home-head-text">
          <h1>Historique des demandes</h1>
          <p class="subh">Retrouvez ici vos dossiers bourse, NIF, passeport, visa et rendez-vous.</p>
        </div>
        <div class="add-dossier" id="add-dossier">
          <div class="add-dossier-label">Ajouter Demandes</div>
          <div class="add-dossier-btns">
            <button type="button" class="add-btn" id="add-new" data-add-mode="nouveau">+ Nouveau</button>
            <button type="button" class="add-btn" id="add-exist" data-add-mode="existant">+ Existant</button>
          </div>
          <div class="add-menu" id="add-menu" role="menu" hidden>
            <button type="button" data-add-kind="visa" role="menuitem">Demande Visa</button>
            <button type="button" data-add-kind="passeport" role="menuitem">Demande Passeport</button>
            <button type="button" data-add-kind="nif" role="menuitem">Demande NIF</button>
          </div>
        </div>
      </div>
      <div class="add-link-box" id="add-link-box" data-link-kind="">
        <label id="add-link-label" for="add-dossier-code">Numéro de dossier</label>
        <div class="add-link-row">
          <input id="add-dossier-code" type="text" maxlength="12" placeholder="V-XXX-XXX" autocomplete="off" inputmode="text" aria-label="Numéro de dossier">
          <button type="button" id="add-dossier-go">Ajouter</button>
        </div>
        <p class="add-link-msg" id="add-link-msg">Choisissez un type puis saisissez le numéro.</p>
        <div class="add-link-pay-block" id="add-link-pay-block" hidden>
          <p class="add-link-pay-text" id="add-link-pay-text"></p>
          <button type="button" class="add-link-pay-alert" id="add-link-pay-alert">Signaler un paiement déjà effectué</button>
          <p class="add-link-pay-alert-msg" id="add-link-pay-alert-msg"></p>
        </div>
        <div class="add-link-success" id="add-link-success" role="status" aria-live="polite">
          <span class="ok" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 13l4 4L19 7"/></svg></span>
          <span id="add-link-success-text">Dossier ajouté avec succès.</span>
        </div>
      </div>
      <div class="tabs" id="hist-tabs" role="tablist" aria-label="Filtrer les demandes">
        <button type="button" class="is-on" data-hist-filter="all" role="tab" aria-selected="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
          Toutes les demandes
        </button>
        <button type="button" data-hist-filter="cours" role="tab" aria-selected="false">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 3h12l-1 7H7L6 3z"/><path d="M7 10 12 21l5-11"/></svg>
          En cours
        </button>
        <button type="button" data-hist-filter="done" role="tab" aria-selected="false">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 13l4 4L19 7"/></svg>
          Terminées
        </button>
        <button type="button" data-hist-filter="cancel" role="tab" aria-selected="false">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6l12 12M18 6 6 18"/></svg>
          Annulées
        </button>
      </div>
      <div class="card-t">
        <div class="table-scroll">
        <table class="hist">
          <thead>
            <tr>
              <th>N°</th>
              <th>Date</th>
              <th>Nom &amp; prénom</th>
              <th>Référence</th>
              <th>Service</th>
              <th>Détail / Destination</th>
              <th>Statut</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="hist-body">
            <tr>
              <td colspan="8" class="empty">
                <div class="empty-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 3h8v4H8z"/><path d="M6 7h12v14H6z"/></svg></div>
                <strong>Aucune demande trouvée</strong>
                Utilisez « + Nouveau » ou « + Existant » pour commencer.
              </td>
            </tr>
          </tbody>
        </table>
        </div>
      </div>
      </div>
      <div class="dpanel" data-dpanel="dossiers">
        <div class="esp-dossiers">
          <div class="esp-dossiers-head">
            <h1>Mes dossiers</h1>
            <p class="subh">Ouvrez un bloc pour voir vos dossiers liés à cet e-mail, puis ajoutez-les au tableau de bord.</p>
          </div>
          <div class="hub-blocs" id="dossiers-blocs" role="list" aria-label="Types de dossiers">
            <article class="hub-bloc b-mdos-visa is-on" role="button" tabindex="0" data-mdos-bloc="visa">
              <span class="hub-bloc-tag">BLOC 01</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-plane-departure"></i></span><span class="hub-bloc-label">Demande Visa</span><span class="hub-bloc-num" data-mdos-count="visa">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="visa"></div>
            </article>
            <article class="hub-bloc b-mdos-passeport" role="button" tabindex="0" data-mdos-bloc="passeport">
              <span class="hub-bloc-tag">BLOC 02</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-passport"></i></span><span class="hub-bloc-label">Demande Passeport</span><span class="hub-bloc-num" data-mdos-count="passeport">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="passeport"></div>
            </article>
            <article class="hub-bloc b-mdos-nif" role="button" tabindex="0" data-mdos-bloc="nif">
              <span class="hub-bloc-tag">BLOC 03</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-id-card"></i></span><span class="hub-bloc-label">Demande NIF</span><span class="hub-bloc-num" data-mdos-count="nif">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="nif"></div>
            </article>
            <article class="hub-bloc b-mdos-dv" role="button" tabindex="0" data-mdos-bloc="dv">
              <span class="hub-bloc-tag">BLOC 04</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-globe"></i></span><span class="hub-bloc-label">DV Lottery</span><span class="hub-bloc-num" data-mdos-count="dv">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="dv"></div>
            </article>
            <article class="hub-bloc b-mdos-tombola" role="button" tabindex="0" data-mdos-bloc="tombola">
              <span class="hub-bloc-tag">BLOC 05</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-ticket"></i></span><span class="hub-bloc-label">Jeu Concours Tombola Visa</span><span class="hub-bloc-num" data-mdos-count="tombola">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="tombola"></div>
            </article>
            <article class="hub-bloc b-mdos-eec" role="button" tabindex="0" data-mdos-bloc="eec">
              <span class="hub-bloc-tag">BLOC 06</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-leaf"></i></span><span class="hub-bloc-label">Entrée Express Canada</span><span class="hub-bloc-num" data-mdos-count="eec">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="eec"></div>
            </article>
            <article class="hub-bloc b-mdos-colis" role="button" tabindex="0" data-mdos-bloc="colis">
              <span class="hub-bloc-tag">BLOC 07</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-box"></i></span><span class="hub-bloc-label">Transport Colis</span><span class="hub-bloc-num" data-mdos-count="colis">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="colis"></div>
            </article>
            <article class="hub-bloc b-mdos-transfert" role="button" tabindex="0" data-mdos-bloc="transfert">
              <span class="hub-bloc-tag">BLOC 08</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-money-bill-transfer"></i></span><span class="hub-bloc-label">Transfert d’argent</span><span class="hub-bloc-num" data-mdos-count="transfert">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="transfert"></div>
            </article>
            <article class="hub-bloc b-mdos-booking" role="button" tabindex="0" data-mdos-bloc="booking">
              <span class="hub-bloc-tag">BLOC 09</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-hotel"></i></span><span class="hub-bloc-label">Booking</span><span class="hub-bloc-num" data-mdos-count="booking">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="booking"></div>
            </article>
            <article class="hub-bloc b-mdos-assurance" role="button" tabindex="0" data-mdos-bloc="assurance">
              <span class="hub-bloc-tag">BLOC 10</span>
              <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-shield-heart"></i></span><span class="hub-bloc-label">Assurance Voyage</span><span class="hub-bloc-num" data-mdos-count="assurance">0</span></div>
              <div class="hub-bloc-panel" data-mdos-panel="assurance"></div>
            </article>
          </div>
          <div class="mdos-list" id="dossiers-strip" hidden></div>
        </div>
      </div>
      <div class="dpanel" data-dpanel="create">
        <div class="esp-create">
          <div class="esp-create-bar">
            <button type="button" class="esp-create-back" id="esp-create-back" aria-label="Retour">
              <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Retour
            </button>
            <div>
              <h1 id="esp-create-title">Nouvelle demande</h1>
              <p class="subh" id="esp-create-sub">Formulaire intégré à votre espace</p>
            </div>
          </div>
          <div class="esp-create-frame-wrap">
            <iframe id="esp-create-frame" title="Formulaire de demande" loading="lazy"></iframe>
          </div>
        </div>
      </div>
      <div class="dpanel" data-dpanel="rdv">
        <div class="esp-rdv">
          <div class="esp-rdv-head">
            <div>
              <h1>Rendez-vous</h1>
              <p class="subh">Choisissez une date, un créneau, puis confirmez — même système que la page Rendez-vous (e-mail + PDF).</p>
            </div>
          </div>
          <div class="esp-rdv-layout">
            <div class="esp-rdv-cal-card">
              <div class="esp-rdv-cal-top">
                <div class="esp-rdv-month-nav">
                  <strong id="esp-rdv-month-label">—</strong>
                  <button type="button" class="esp-rdv-ico" id="esp-rdv-prev" aria-label="Mois précédent">‹</button>
                  <button type="button" class="esp-rdv-ico" id="esp-rdv-next" aria-label="Mois suivant">›</button>
                  <button type="button" class="esp-rdv-today" id="esp-rdv-today">Aujourd’hui</button>
                </div>
                <div class="esp-rdv-view-tog" role="group" aria-label="Vue">
                  <button type="button" data-rdv-view="week" id="esp-rdv-view-week">Semaine</button>
                  <button type="button" class="is-on" data-rdv-view="month" id="esp-rdv-view-month">Mois</button>
                </div>
              </div>
              <div class="esp-rdv-dow" id="esp-rdv-dow" aria-hidden="true"></div>
              <div class="esp-rdv-grid" id="esp-rdv-grid" role="grid" aria-label="Calendrier des rendez-vous"></div>
              <div class="esp-rdv-legend">
                <label><i class="lg lg-conseil"></i> Conseil</label>
                <label><i class="lg lg-passeport"></i> Passeport</label>
                <label><i class="lg lg-visa"></i> Visa</label>
                <label><i class="lg lg-voyage"></i> Voyage</label>
                <label><i class="lg lg-docs"></i> Documents</label>
              </div>
            </div>
            <aside class="esp-rdv-side" id="esp-rdv-side">
              <div id="esp-rdv-side-empty" class="esp-rdv-side-empty">
                <h2>Prendre rendez-vous</h2>
                <p>Sélectionnez un jour disponible dans le calendrier pour voir les créneaux et réserver.</p>
                <div class="esp-rdv-agency">
                  <div class="esp-rdv-agency-av" aria-hidden="true">PF</div>
                  <div>
                    <strong>Paisible Fly Agency</strong>
                    <span>Bureau · Kinshasa</span>
                  </div>
                </div>
              </div>
              <div id="esp-rdv-side-form" class="esp-rdv-side-form" hidden>
                <h2 id="esp-rdv-side-title">Créneau sélectionné</h2>
                <p class="esp-rdv-side-desc" id="esp-rdv-side-desc">Confirmez puis réservez — PDF + QR checking comme sur Rendez-vous.</p>
                <div class="esp-rdv-form-body">
                <div class="esp-rdv-agency">
                  <div class="esp-rdv-agency-av" aria-hidden="true">PF</div>
                  <div>
                    <strong>Paisible Fly Agency</strong>
                    <span>Conseiller sur place</span>
                  </div>
                </div>
                <div class="esp-rdv-meta">
                  <div><span class="esp-rdv-meta-ico" aria-hidden="true">📅</span> <span id="esp-rdv-meta-date">—</span></div>
                  <div><span class="esp-rdv-meta-ico" aria-hidden="true">⏱</span> <span id="esp-rdv-meta-dur">30 min</span></div>
                </div>
                <label class="esp-rdv-lab" for="esp-rdv-objet">Objet du rendez-vous</label>
                <select id="esp-rdv-objet" required>
                  <option value="">— Sélectionner —</option>
                  <option value="Renseignements">Renseignements</option>
                  <option value="Assistance Passeport">Assistance Passeport</option>
                  <option value="Assistance Visa">Assistance Visa</option>
                  <option value="Réservation billet">Réservation billet</option>
                  <option value="Réservation Hôtel">Réservation Hôtel</option>
                  <option value="Assurance Voyage">Assurance Voyage</option>
                  <option value="Retrait ou Dépôt Document">Retrait ou Dépôt Document</option>
                  <option value="Paiement">Paiement</option>
                  <option value="Bourse d'études">Bourse d'études</option>
                  <option value="DV Lottery">DV Lottery</option>
                  <option value="Entrée Express Canada">Entrée Express Canada</option>
                  <option value="Rendez-Vous à l'ambassade">Rendez-Vous à l'ambassade</option>
                  <option value="autre">Autre</option>
                </select>
                <div id="esp-rdv-objet-autre-wrap" hidden>
                  <label class="esp-rdv-lab" for="esp-rdv-objet-autre">Précisez l’objet</label>
                  <input type="text" id="esp-rdv-objet-autre" maxlength="120" placeholder="Votre objet…">
                </div>
                <label class="esp-rdv-lab">Créneau horaire</label>
                <div class="esp-rdv-slots" id="esp-rdv-slots"></div>
                <label class="esp-rdv-lab" for="esp-rdv-dossier">N° dossier (optionnel)</label>
                <input type="text" id="esp-rdv-dossier" maxlength="12" placeholder="P-XXX-XXX" autocomplete="off">
                <div class="esp-rdv-row2">
                  <div>
                    <label class="esp-rdv-lab" for="esp-rdv-nom">Nom complet</label>
                    <input type="text" id="esp-rdv-nom" required maxlength="120" autocomplete="name">
                  </div>
                  <div>
                    <label class="esp-rdv-lab" for="esp-rdv-email">E-mail</label>
                    <input type="email" id="esp-rdv-email" required autocomplete="email">
                  </div>
                </div>
                <div class="esp-rdv-row2">
                  <div>
                    <label class="esp-rdv-lab" for="esp-rdv-tel">Téléphone</label>
                    <input type="tel" id="esp-rdv-tel" required autocomplete="tel" placeholder="+243 …">
                  </div>
                  <div>
                    <label class="esp-rdv-lab" for="esp-rdv-msg">Message</label>
                    <textarea id="esp-rdv-msg" rows="1" maxlength="800" placeholder="Précisions…"></textarea>
                  </div>
                </div>
                <p class="esp-rdv-err" id="esp-rdv-err" hidden></p>
                </div>
                <button type="button" class="esp-rdv-book" id="esp-rdv-book"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Envoyer le rendez-vous</button>
                <a class="esp-rdv-cancel-link" href="/annulation-rendez-vous" target="_blank" rel="noopener">Annuler un rendez-vous existant</a>
              </div>
              <div id="esp-rdv-side-ok" class="esp-rdv-side-ok" hidden>
                <div class="esp-rdv-ok-ico" aria-hidden="true">✓</div>
                <h2>Rendez-vous confirmé</h2>
                <p class="esp-rdv-ok-code" id="esp-rdv-ok-code">RDV-000-000</p>
                <p id="esp-rdv-ok-msg">Un e-mail avec le PDF de confirmation (QR checking) vous a été envoyé.</p>
                <a class="esp-rdv-pdf" id="esp-rdv-pdf" href="#" target="_blank" rel="noopener">Télécharger le PDF</a>
                <a class="esp-rdv-check" id="esp-rdv-check" href="https://paisiblefly.com/checking" target="_blank" rel="noopener">Checking</a>
                <button type="button" class="esp-rdv-again" id="esp-rdv-again">Nouveau rendez-vous</button>
              </div>
            </aside>
          </div>
        </div>
      </div>
      <div class="dpanel" data-dpanel="nif">
        <div class="esp-nif">
          <div class="esp-nif-head">
            <h1>Recherche NIF</h1>
            <p class="subh">Saisissez le numéro de référence reçu par e-mail (format <strong>N-XXX-XXX</strong>) — même recherche que la page publique.</p>
          </div>
          <div class="esp-nif-card">
            <form id="esp-nif-form" action="#" method="post" autocomplete="off">
              <label class="esp-nif-lab" for="esp-nif-code">Numéro de référence</label>
              <div class="esp-nif-row">
                <input type="text" id="esp-nif-code" name="code" maxlength="14"
                       placeholder="N-242-434" inputmode="text" required
                       autocomplete="off" autocorrect="off" spellcheck="false">
                <button type="submit" class="esp-nif-go" id="esp-nif-go">
                  <span class="esp-nif-go-label"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Rechercher</span>
                </button>
              </div>
            </form>
            <div class="esp-nif-load" id="esp-nif-load" aria-live="polite" hidden>
              <span class="esp-nif-spin" aria-hidden="true"></span>
              Recherche en cours…
            </div>
            <div class="esp-nif-alert is-err" id="esp-nif-err" hidden></div>
            <div class="esp-nif-result" id="esp-nif-result" hidden>
              <div class="esp-nif-code" id="esp-nif-res-code">N-000-000</div>
              <div class="esp-nif-meta" id="esp-nif-res-meta"></div>
              <div class="esp-nif-case" id="esp-nif-case" hidden>
                <div class="lbl">Votre numéro NIF</div>
                <div class="val" id="esp-nif-val">—</div>
                <a class="esp-nif-pdf" id="esp-nif-pdf" href="#" hidden target="_blank" rel="noopener">
                  <span class="ico" aria-hidden="true"><i class="fa-solid fa-file-pdf"></i></span>
                  <span class="txt">
                    <strong>Télécharger la notification</strong>
                    <span>PDF · Notification-NIF.pdf</span>
                  </span>
                </a>
              </div>
            </div>
            <div class="esp-nif-links">
              <button type="button" class="is-accent" data-go-site="nif">
                <i class="fa-solid fa-file-lines" aria-hidden="true"></i> Nouvelle demande NIF
              </button>
            </div>
          </div>
        </div>
      </div>
            <div class="dpanel" data-dpanel="settings">
        <div class="settings-page">
          <h1>Paramètres</h1>
          <p class="subh">Gérez vos informations personnelles et les paramètres de votre compte.</p>

          <div class="set-card">
            <div class="set-profile">
              <div class="set-photo-block">
                <div class="set-ava" id="set-ava">PF</div>
                <div class="set-photo-actions">
                  <button type="button" class="btn-ghost" id="btn-change-photo">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 16V8m0 0-3 3m3-3 3 3"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                    Changer la photo
                  </button>
                  <input id="set-photo" type="file" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
                  <p class="hint">JPG, PNG ou GIF. Max 2Mo.</p>
                  <p class="msg" id="set-photo-msg"></p>
                </div>
              </div>
              <div class="set-fields">
                <div class="set-field">
                  <label for="set-nom">Nom du profil</label>
                  <input id="set-nom" type="text" autocomplete="name" maxlength="120">
                </div>
                <div class="set-field">
                  <label for="set-mail">Adresse e-mail</label>
                  <input id="set-mail" type="email" readonly autocomplete="email">
                </div>
              </div>
              <button type="button" class="btn-primary" id="btn-save-profile">Enregistrer les modifications</button>
            </div>
          </div>

          <div class="set-grid">
            <div class="set-card">
              <h2><span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>Changer le mot de passe</h2>
              <div class="set-field" style="margin-bottom:12px">
                <label for="pw-cur">Mot de passe actuel</label>
                <div class="pw-wrap"><input id="pw-cur" type="password" autocomplete="current-password"><button type="button" class="eye-set" data-eye-set="pw-cur" aria-label="Afficher"></button></div>
              </div>
              <div class="set-field" style="margin-bottom:12px">
                <label for="pw-new">Nouveau mot de passe</label>
                <div class="pw-wrap"><input id="pw-new" type="password" autocomplete="new-password"><button type="button" class="eye-set" data-eye-set="pw-new" aria-label="Afficher"></button></div>
              </div>
              <div class="set-field">
                <label for="pw-new2">Confirmer le nouveau mot de passe</label>
                <div class="pw-wrap"><input id="pw-new2" type="password" autocomplete="new-password"><button type="button" class="eye-set" data-eye-set="pw-new2" aria-label="Afficher"></button></div>
              </div>
              <button type="button" class="btn-primary block" id="btn-save-pw">Mettre à jour le mot de passe</button>
              <p class="msg" id="pw-msg" style="margin-top:10px"></p>
            </div>

            <div class="set-card">
              <h2><span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M8 20h8"/></svg></span>Préférences d’affichage</h2>
              <div class="set-field" style="margin-bottom:14px">
                <label for="pref-lang">Langue</label>
                <select id="pref-lang"><option value="fr">Français</option><option value="en">English</option></select>
              </div>
              <div class="set-field" style="margin-bottom:14px">
                <label>Mode d’affichage</label>
                <div class="seg" id="pref-theme" role="group">
                  <button type="button" data-theme="light">Clair</button>
                  <button type="button" data-theme="dark" class="is-on">Sombre</button>
                </div>
              </div>
              <div class="set-field" style="margin-bottom:14px">
                <label>Densité d’affichage</label>
                <div class="seg" id="pref-density" role="group">
                  <button type="button" data-density="comfortable" class="is-on">Confortable</button>
                  <button type="button" data-density="compact">Compact</button>
                  <button type="button" data-density="spacious">Spacieux</button>
                </div>
              </div>
              <div class="set-field">
                <label for="pref-tz">Fuseau horaire</label>
                <select id="pref-tz">
                  <option value="Africa/Kinshasa">(UTC+01:00) Afrique de l’Ouest</option>
                  <option value="Africa/Lagos">(UTC+01:00) Afrique / Lagos</option>
                  <option value="Europe/Paris">(UTC+01:00) Europe / Paris</option>
                  <option value="UTC">(UTC+00:00) UTC</option>
                </select>
              </div>
            </div>

            <div class="set-card">
              <h2><span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 7 3 9H3s3-2 3-9"/><path d="M10 20a2 2 0 0 0 4 0"/></svg></span>Notifications navigateur</h2>
              <p class="subh" style="margin:0 0 14px;font-size:.88rem">Recevez une alerte même si l’onglet est fermé (Web Push + Service Worker).</p>
              <button type="button" class="btn-primary block" id="btn-push-enable">Activer les notifications</button>
              <button type="button" class="btn-ghost block" id="btn-push-test" style="margin-top:10px">Envoyer une notification de test</button>
              <p class="msg" id="push-msg" style="margin-top:10px"></p>
            </div>

            <div class="set-card">
              <h2><span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="3.5"/><path d="M19 8v6M16 11h6"/></svg></span>Inviter un membre</h2>
              <div class="set-field" style="margin-bottom:12px">
                <label for="invite-mail">Adresse e-mail</label>
                <input id="invite-mail" type="email" placeholder="exemple@mail.com" autocomplete="off">
              </div>
              <div class="set-field">
                <label for="invite-role">Rôle</label>
                <select id="invite-role"><option value="membre">Membre</option><option value="admin">Administrateur</option></select>
              </div>
              <button type="button" class="btn-primary block" id="btn-invite">Envoyer l’invitation</button>
            </div>

            <div class="set-card">
              <h2><span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 7 3 9H3s3-2 3-9"/><path d="M10 20a2 2 0 0 0 4 0"/></svg></span>Notifications</h2>
              <div class="set-row">
                <span>Notifications par e-mail</span>
                <button type="button" class="toggle on" id="tog-mail" aria-pressed="true"><i></i></button>
              </div>
              <div class="set-row">
                <span>Rappels de rendez-vous</span>
                <button type="button" class="toggle on" id="tog-rdv" aria-pressed="true"><i></i></button>
              </div>
              <div class="set-row">
                <span>Mises à jour du système</span>
                <button type="button" class="toggle on" id="tog-sys" aria-pressed="true"><i></i></button>
              </div>
            </div>

            <div class="set-card">
              <h2><span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg></span>Autres options</h2>
              <div class="set-row">
                <span>Télécharger mes données</span>
                <button type="button" class="linkish" id="btn-export-data" aria-label="Télécharger mes données"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 4v12m0 0-4-4m4 4 4-4"/><path d="M4 20h16"/></svg></button>
              </div>
              <div class="set-row danger">
                <span>Supprimer mon compte</span>
                <button type="button" class="linkish" id="btn-delete-account" aria-label="Supprimer mon compte" style="color:#dc2626"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M9 7V5h6v2m-8 0 1 12h8l1-12"/></svg></button>
              </div>
              <div class="set-row">
                <span>À propos</span>
                <button type="button" class="linkish is-info" id="btn-about" aria-label="À propos"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/></svg></button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  </div>
  <div class="g-load" id="g-load" aria-live="polite" aria-busy="false" hidden>
    <div class="g-load-box">
      <div class="spin" aria-hidden="true"></div>
      <strong>Connexion à Google…</strong>
      <span>Préparation de la sélection de compte</span>
    </div>
  </div>
  <div class="pf-toast-wrap" id="pf-toast-wrap" aria-live="polite"></div>
  <div class="bye-load" id="bye-load" aria-live="polite" aria-busy="false" hidden>
    <?php
    if (function_exists('pf_loader_markup')) {
        echo pf_loader_markup(array('overlay' => false, 'id' => 'pf-bye-inner', 'text' => 'Au revoir'));
    } else {
        echo '<div class="bye-spin" aria-hidden="true"></div><strong>Au revoir</strong>';
    }
    ?>
  </div>

  <!-- Modal À propos -->
  <div id="espace-modal-about" aria-hidden="true" role="dialog" aria-labelledby="esp-about-title">
    <div class="esp-ui-veil" data-esp-ui-close="about"></div>
    <div class="esp-ui-card">
      <button type="button" class="esp-ui-close" data-esp-ui-close="about" aria-label="Fermer">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6L6 18"/></svg>
      </button>
      <div class="esp-ui-hero" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/></svg>
      </div>
      <h2 id="esp-about-title" class="esp-ui-title">À Propos</h2>
      <div class="esp-ui-body">
        <p>Cet espace utilisateur vous permet de suivre l’évolution de votre dossier en direct, sans intermédiaire vocal ou agent humain. Vous pouvez voir comment évolue votre demande, vérifier son statut, recevoir des notifications directes concernant vos demandes, suivre vos colis, et prendre rendez-vous sans quitter la fenêtre.</p>
        <p>Vous pouvez également suivre votre numéro NIF, l'évolution de votre passeport, effectuer des recherches de numéro NIF si disponibles, et payer vos frais de démarches en toute sécurité dans ce même espace tout en protégeant vos données personnelles.</p>
        <p>Si vous avez besoin d’une assistance 24h/24 et 7j/7, utilisez le bloc « Besoin d’aide ? » dans la barre latérale de votre espace, ou la page Assistance du site.</p>
      </div>
    </div>
  </div>

  <!-- Modal suppression de compte -->
  <div id="espace-modal-delete" aria-hidden="true" role="dialog" aria-labelledby="esp-del-title">
    <div class="esp-ui-veil" data-esp-ui-close="delete"></div>
    <div class="esp-ui-card esp-ui-card--danger">
      <button type="button" class="esp-ui-close" data-esp-ui-close="delete" aria-label="Fermer">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6L6 18"/></svg>
      </button>
      <div class="esp-ui-hero esp-ui-hero--danger" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M9 7V5h6v2m-8 0 1 12h8l1-12"/></svg>
      </div>
      <h2 id="esp-del-title" class="esp-ui-title" style="color:#b91c1c">Supprimer mon compte</h2>

      <div class="esp-ui-steps is-on" id="esp-del-step1">
        <div class="esp-ui-body">
          <p>Cette action est <strong>définitive et irréversible</strong>. Vous perdrez l’accès à votre espace, aux liens de dossiers associés, à l’historique de notifications liées au compte, et à toutes les données personnelles stockées dans cet espace.</p>
          <p>Les dossiers déjà traités hors compte peuvent rester soumis aux obligations légales de conservation de l’agence.</p>
        </div>
        <label class="esp-ui-check">
          <input type="checkbox" id="esp-del-consent">
          <span>J’accepte de supprimer définitivement mon compte et toutes les données associées à mon espace utilisateur.</span>
        </label>
        <div class="esp-ui-actions">
          <button type="button" class="esp-ui-btn esp-ui-btn--ghost" data-esp-ui-close="delete">Annuler</button>
          <button type="button" class="esp-ui-btn esp-ui-btn--danger" id="esp-del-continue" disabled>Continuer</button>
        </div>
        <p class="esp-ui-err" id="esp-del-err1"></p>
      </div>

      <div class="esp-ui-steps" id="esp-del-step2-otp">
        <p class="esp-ui-hint" id="esp-del-channel-hint">Un code à 4 chiffres confirmera la suppression.</p>
        <p class="esp-ui-hint" id="esp-del-dest-hint" hidden></p>
        <div id="esp-del-otp-wrap" hidden>
          <p class="esp-ui-hint" id="esp-del-otp-hint">Saisissez le code à 4 chiffres reçu.</p>
          <div class="esp-ui-otp" id="esp-del-otp-row">
            <input type="text" inputmode="numeric" maxlength="1" aria-label="Chiffre 1" autocomplete="one-time-code">
            <input type="text" inputmode="numeric" maxlength="1" aria-label="Chiffre 2">
            <input type="text" inputmode="numeric" maxlength="1" aria-label="Chiffre 3">
            <input type="text" inputmode="numeric" maxlength="1" aria-label="Chiffre 4">
          </div>
          <p class="esp-ui-hint" id="esp-del-sms-miss-wrap" hidden style="margin-top:10px">
            <button type="button" class="linkish" id="esp-del-sms-miss" style="padding:0;border:0;background:none;color:#1d4ed8;text-decoration:underline;cursor:pointer;font:inherit">SMS non envoyé ?</button>
          </p>
          <div id="esp-del-channel-fallback" hidden style="margin-top:8px">
            <p class="esp-ui-hint" id="esp-del-channel-fallback-hint">Choisissez un autre canal pour recevoir le code :</p>
            <div class="esp-ui-actions" style="margin-top:8px">
              <button type="button" class="esp-ui-btn esp-ui-btn--primary" id="esp-del-send-whatsapp">WhatsApp</button>
              <button type="button" class="esp-ui-btn esp-ui-btn--ghost" id="esp-del-send-email">E-mail</button>
            </div>
          </div>
          <div class="esp-ui-actions">
            <button type="button" class="esp-ui-btn esp-ui-btn--ghost" id="esp-del-back-otp">Retour</button>
            <button type="button" class="esp-ui-btn esp-ui-btn--ghost" id="esp-del-resend">Renvoyer</button>
            <button type="button" class="esp-ui-btn esp-ui-btn--danger" id="esp-del-confirm-otp">Supprimer définitivement</button>
          </div>
        </div>
        <p class="esp-ui-err" id="esp-del-err3"></p>
      </div>
    </div>
  </div>

  <!-- Modal récap dossier (œil) -->
  <div id="espace-modal-dossier" aria-hidden="true" role="dialog" aria-labelledby="esp-dos-title">
    <div class="esp-dos-veil" data-esp-dos-close="dossier"></div>
    <div class="esp-dos-card">
      <button type="button" class="esp-dos-close" data-esp-dos-close="dossier" aria-label="Fermer">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6L6 18"/></svg>
      </button>
      <div id="esp-dos-body">
        <div class="esp-dos-loading">Chargement du récapitulatif…</div>
      </div>
    </div>
  </div>

  <div id="mdos-hub-list" aria-hidden="true">
    <div class="hub-list-veil" id="mdos-hub-veil"></div>
    <div class="hub-list-panel" role="dialog" aria-labelledby="mdos-hub-title">
      <div class="hub-list-head">
        <div>
          <h3 id="mdos-hub-title">Dossiers</h3>
          <p id="mdos-hub-desc">Liste des dossiers de ce bloc.</p>
        </div>
        <button type="button" class="hub-list-close" id="mdos-hub-close" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
      </div>
      <div class="hub-list-search-wrap">
        <label for="mdos-hub-search">Rechercher un dossier</label>
        <input type="search" id="mdos-hub-search" class="hub-list-search" placeholder="Ex. V-123-456, nom…" autocomplete="off">
      </div>
      <div class="hub-list-body" id="mdos-hub-body"></div>
    </div>
  </div>

  <div id="espace-modal-pinpay" aria-hidden="true" role="dialog" aria-labelledby="esp-pinpay-title">
    <div class="esp-dos-veil" data-pinpay-close="1"></div>
    <div class="esp-dos-card esp-dos-card--sm">
      <button type="button" class="esp-dos-close" data-pinpay-close="1" aria-label="Fermer">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6L6 18"/></svg>
      </button>
      <div id="esp-pinpay-body"></div>
    </div>
  </div>

  <!-- Confirm suppression tableau de bord -->
  <div id="espace-modal-unlink" aria-hidden="true" role="dialog" aria-labelledby="esp-unlink-title">
    <div class="esp-dos-veil" data-esp-dos-close="unlink"></div>
    <div class="esp-dos-card esp-dos-card--sm">
      <button type="button" class="esp-dos-close" data-esp-dos-close="unlink" aria-label="Fermer">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6L6 18"/></svg>
      </button>
      <h2 id="esp-unlink-title" class="esp-dos-title">Supprimer le dossier</h2>
      <p class="esp-dos-code" id="esp-unlink-code">—</p>
      <p class="esp-dos-warn">
        Si vous supprimez ce dossier, il sera retiré <strong>uniquement de votre tableau de bord</strong>.
        Le dossier reste enregistré auprès de l’agence et vous pourrez le <strong>rajouter à tout moment</strong>
        via « + Existant ».
      </p>
      <div class="esp-dos-actions">
        <button type="button" class="esp-dos-btn esp-dos-btn--ghost" data-esp-dos-close="unlink">Annuler</button>
        <button type="button" class="esp-dos-btn esp-dos-btn--danger" id="esp-unlink-confirm">Supprimer</button>
      </div>
    </div>
  </div>

  <!-- Modal MESSAGE (désactivé tant que l’admin n’a pas écrit) -->
  <div id="espace-modal-message" aria-hidden="true" role="dialog" aria-labelledby="esp-msg-title">
    <div class="esp-msg-veil" id="esp-msg-veil"></div>
    <div class="esp-msg-card">
      <button type="button" class="esp-msg-close" id="esp-msg-close" aria-label="Fermer">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6L6 18"/></svg>
      </button>
      <div class="esp-msg-hero-wrap" aria-hidden="true">
        <div class="esp-msg-hero">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 12a8.5 8.5 0 0 1-8.5 8.5c-1.3 0-2.5-.3-3.6-.8L3 21l1.4-4.6A8.4 8.4 0 0 1 3.5 12 8.5 8.5 0 0 1 12 3.5 8.5 8.5 0 0 1 21 12z"/></svg>
        </div>
        <span class="esp-msg-spark"><i></i><i></i><i></i></span>
      </div>
      <h2 id="esp-msg-title" class="esp-msg-title">MESSAGE</h2>
      <p class="esp-msg-sub">Référence de votre demande — répondez uniquement si l’agence vous a écrit.</p>

      <div class="esp-msg-box is-locked" id="esp-msg-box">
        <span class="esp-msg-ico" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 12a8.5 8.5 0 0 1-8.5 8.5c-1.3 0-2.5-.3-3.6-.8L3 21l1.4-4.6A8.4 8.4 0 0 1 3.5 12 8.5 8.5 0 0 1 12 3.5 8.5 8.5 0 0 1 21 12z"/></svg>
        </span>
        <div class="esp-msg-box-body">
          <div id="esp-msg-admin-text" class="is-empty">Aucun message de l’agence pour le moment. Cette case s’activera lorsque l’administrateur vous écrira.</div>
          <div class="esp-msg-meta" id="esp-msg-meta" aria-hidden="true">
            <span id="esp-msg-time"></span>
            <span class="checks" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 13l4 4L19 7"/></svg>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 13l4 4L19 7"/></svg>
            </span>
          </div>
        </div>
      </div>

      <div class="esp-msg-lock-hint is-on" id="esp-msg-lock-hint">
        Case désactivée : en attente d’un message de l’administrateur pour votre dossier / demande.
      </div>

      <div class="esp-msg-docs" id="esp-msg-docs" aria-label="Documents à télécharger"></div>

      <div id="esp-msg-reply-wrap">
        <label for="esp-msg-reply">Votre réponse écrite</label>
        <textarea id="esp-msg-reply" maxlength="1000" placeholder="Écrivez votre réponse ici…" disabled></textarea>
      </div>

      <div class="esp-msg-drop" id="esp-msg-drop" tabindex="-1" role="button" aria-disabled="true" aria-label="Déposer un fichier">
        <p class="esp-msg-drop-title">
          Glissez-déposez votre fichier ici ou
          <span class="esp-msg-browse" id="esp-msg-browse">parcourir</span>
        </p>
        <p class="esp-msg-drop-meta">JPG, PNG, GIF, TIFF, PDF — max. 20 Mo</p>
        <input type="file" id="esp-msg-file" hidden accept=".jpg,.jpeg,.png,.gif,.tif,.tiff,.pdf,image/jpeg,image/png,image/gif,image/tiff,application/pdf" disabled />
      </div>

      <button type="button" id="esp-msg-send" class="esp-msg-send is-hidden" disabled>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2 11 13"/><path d="M22 2 15 22 11 13 2 9l20-7z"/></svg>
        <span>ENVOYER</span>
      </button>
      <p class="esp-msg-done" id="esp-msg-done">
        <span class="shield" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l8 4v5c0 5-3.5 8.5-8 9-4.5-.5-8-4-8-9V7l8-4z"/></svg></span>
        <span class="sep" aria-hidden="true"></span>
        <span>Ce ticket a déjà été traité, impossible de répondre à nouveau.</span>
      </p>
    </div>
  </div>


  <!-- Modal PAIEMENT MOBILE (verification-etudiant) -->
  <div id="modal-pay-mobile" aria-hidden="true" role="dialog" aria-labelledby="pay-mobile-title">
    <div class="pay-veil" id="pay-mobile-veil"></div>
    <div class="pay-panel">
      <button type="button" class="pay-close" id="pay-mobile-close" aria-label="Fermer">
        <i class="fa-solid fa-xmark"></i>
      </button>
      <h2 id="pay-mobile-title" class="pay-title">Choisissez <span class="pay-title-accent">Votre plan</span></h2>
      <p class="pay-sub">Tarification simple et transparente pour tous vos besoins.</p>

      <button type="button" id="btn-pay-dest" class="pay-dest-toggle">
        <i class="fa-solid fa-angles-right"></i>
        <span>Cliquez pour voir où envoyer votre paiement</span>
        <i class="fa-solid fa-angles-left"></i>
      </button>

      <div id="pay-dest-box" class="pay-dest-box" aria-live="polite">
        <h4>Nom du compte</h4>
        <p class="pay-dest-name">LUNDVALL</p>
        <div class="pay-dest-row mpesa">
          <strong>M-Pesa</strong>
          <span>082 648 1111</span>
        </div>
        <div class="pay-dest-row orange">
          <strong>Orange Money</strong>
          <span>085 66 33 333</span>
        </div>
        <div class="pay-dest-row airtel">
          <strong>Airtel Money</strong>
          <span>0999 69 1102</span>
        </div>
      </div>

      <div class="pay-plans">
        <form class="pay-card plan-basic" data-plan="basic" data-method="mpesa" novalidate>
          <h3>BASIC</h3>
          <div class="pay-pricebar">
            <span class="amt">$20</span>
            <span class="divider" aria-hidden="true"></span>
            <span class="method">
              <img class="pay-logo" src="https://paisiblefly.com/m-pesa.jpg" alt="M-Pesa" width="32" height="32" />
              M-PESA
            </span>
          </div>
          <div class="pay-field">
            <label for="pay-basic-nom">Nom de compte</label>
            <input id="pay-basic-nom" name="nom_compte" type="text" required placeholder="LUNDVALL" autocomplete="name" />
          </div>
          <div class="pay-field">
            <label for="pay-basic-num">Numéro qui paie</label>
            <input id="pay-basic-num" name="numero" type="tel" required placeholder="082 648 1111" autocomplete="tel" />
          </div>
          <div class="pay-field">
            <label for="pay-basic-file">Preuve de paiement</label>
            <label class="pay-file" id="pay-basic-file-label">
              <i class="fa-regular fa-file-lines"></i>
              <span class="pay-file-text">Joindre un fichier</span>
              <input id="pay-basic-file" name="preuve" type="file" required accept=".jpg,.jpeg,.png,.gif,.pdf,image/*,application/pdf" />
            </label>
          </div>
          <button type="submit" class="pay-submit">Envoyer <i class="fa-solid fa-chevron-right"></i></button>
        </form>

        <form class="pay-card plan-standard" data-plan="standard" data-method="orange" novalidate>
          <h3>STANDARD</h3>
          <div class="pay-pricebar">
            <span class="amt">$20</span>
            <span class="divider" aria-hidden="true"></span>
            <span class="method">
              <img class="pay-logo" src="https://paisiblefly.com/orange.jpg" alt="Orange Money" width="32" height="32" />
              ORANGE MONEY
            </span>
          </div>
          <div class="pay-field">
            <label for="pay-std-nom">Nom de compte</label>
            <input id="pay-std-nom" name="nom_compte" type="text" required placeholder="LUNDVALL" autocomplete="name" />
          </div>
          <div class="pay-field">
            <label for="pay-std-num">Numéro qui paie</label>
            <input id="pay-std-num" name="numero" type="tel" required placeholder="085 66 33 333" autocomplete="tel" />
          </div>
          <div class="pay-field">
            <label for="pay-std-file">Preuve de paiement</label>
            <label class="pay-file" id="pay-std-file-label">
              <i class="fa-regular fa-file-lines"></i>
              <span class="pay-file-text">Joindre un fichier</span>
              <input id="pay-std-file" name="preuve" type="file" required accept=".jpg,.jpeg,.png,.gif,.pdf,image/*,application/pdf" />
            </label>
          </div>
          <button type="submit" class="pay-submit">Envoyer <i class="fa-solid fa-chevron-right"></i></button>
        </form>

        <form class="pay-card plan-premium" data-plan="premium" data-method="airtel" novalidate>
          <h3>PREMIUM</h3>
          <div class="pay-pricebar">
            <span class="amt">$20</span>
            <span class="divider" aria-hidden="true"></span>
            <span class="method">
              <img class="pay-logo" src="https://paisiblefly.com/airtel.jpg" alt="Airtel Money" width="32" height="32" />
              AIRTEL MONEY
            </span>
          </div>
          <div class="pay-field">
            <label for="pay-prem-nom">Nom de compte</label>
            <input id="pay-prem-nom" name="nom_compte" type="text" required placeholder="LUNDVALL" autocomplete="name" />
          </div>
          <div class="pay-field">
            <label for="pay-prem-num">Numéro qui paie</label>
            <input id="pay-prem-num" name="numero" type="tel" required placeholder="0999 69 1102" autocomplete="tel" />
          </div>
          <div class="pay-field">
            <label for="pay-prem-file">Preuve de paiement</label>
            <label class="pay-file" id="pay-prem-file-label">
              <i class="fa-regular fa-file-lines"></i>
              <span class="pay-file-text">Joindre un fichier</span>
              <input id="pay-prem-file" name="preuve" type="file" required accept=".jpg,.jpeg,.png,.gif,.pdf,image/*,application/pdf" />
            </label>
          </div>
          <button type="submit" class="pay-submit">Envoyer <i class="fa-solid fa-chevron-right"></i></button>
        </form>
      </div>

      <div class="pay-footer">
        <div class="pay-foot-item">
          <i class="fa-solid fa-shield-halved c-red"></i>
          <strong>Paiement sécurisé</strong>
          Transactions 100% sécurisées
        </div>
        <div class="pay-foot-item">
          <i class="fa-solid fa-rotate-left c-dark"></i>
          <strong>Annulation facile</strong>
          Annulez à tout moment
        </div>
        <div class="pay-foot-item">
          <i class="fa-solid fa-headset c-red"></i>
          <strong>Support 24/7</strong>
          Nous sommes là pour vous
        </div>
      </div>
    </div>
  </div>

  <!-- Confirmation paiement -->
  <div id="modal-pay-success" aria-hidden="true" role="dialog" aria-labelledby="pay-success-title">
    <div class="pay-success-veil" id="pay-success-veil"></div>
    <div class="pay-success-card">
      <div class="pay-success-ico" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></div>
      <h3 id="pay-success-title">Paiement envoyé</h3>
      <p id="pay-success-body">
        Votre preuve de paiement a été envoyée avec succès.
        Nous analysons vos données afin de débloquer votre guide complet
        et de poursuivre vos démarches d’études à l’étranger.
      </p>
      <div class="pay-success-time" id="pay-success-time">
        <i class="fa-regular fa-clock"></i>
        <span>Ce traitement prend généralement 30 minutes</span>
      </div>
      <p id="pay-success-meta" class="pay-success-meta"></p>
      <p id="pay-success-warn" class="pay-success-meta" style="color:#b91c1c;display:none"></p>
      <button type="button" class="pay-success-ok" id="pay-success-ok">Compris</button>
    </div>
  </div>
  <script src="/assets/js/pf-espace-push.js?v=20260826"></script>
  <script>
    (function () {
      /* Si OAuth (ou lien) a ouvert cette page hors coquille avec ?from=iframe → revenir dans le site */
      try {
        if (window.top === window) {
          var qs0 = new URLSearchParams(window.location.search || '');
          if (qs0.get('from') === 'iframe') {
            qs0.delete('from');
            var back = '/utilisateurs' + (qs0.toString() ? ('?' + qs0.toString()) : '');
            window.location.replace(back);
            return;
          }
        }
      } catch (eShell) {}
      var CSRF = <?= json_encode($csrf, JSON_UNESCAPED_UNICODE) ?>;
      var DIALS = <?= json_encode(PfDialCodes::all(), JSON_UNESCAPED_UNICODE) ?>;
      var challengeId = '';
      var otpChannel = 'email';
      var otpEmailMasked = '';
      var otpPhoneMasked = '';
      var startView = <?= json_encode($view, JSON_UNESCAPED_UNICODE) ?>;
      var sessionUser = <?= json_encode($sessionUser ? PfEspaceUsers::toPublicUser($sessionUser) : null, JSON_UNESCAPED_UNICODE) ?>;
      var flashDeleted = <?= $flashDeleted ? 'true' : 'false' ?>;
      var deleteChallengeId = '';
      var deleteAuthMode = 'password';
      var deleteHasPhone = false;
      var deleteChannel = 'email';
      var deleteEmailMasked = '';
      var deletePhoneMasked = '';
      var bootOtpChallenge = <?= json_encode(
          preg_replace('/[^a-f0-9]/', '', strtolower((string) (
              $_GET['cid']
              ?? $_GET['challenge_id']
              ?? ($_SESSION['pf_espace_oauth_challenge'] ?? '')
          ))),
          JSON_UNESCAPED_UNICODE
      ) ?>;
      var bootOauthOtp = <?= json_encode(
          (isset($_GET['oauth_otp']) && (string) $_GET['oauth_otp'] === '1')
          || (!empty($_SESSION['pf_espace_oauth_challenge']) && $view === 'otp'),
          JSON_UNESCAPED_UNICODE
      ) ?>;
      var bootOtpPhone = <?= json_encode(
          (string) ($_SESSION['pf_espace_oauth_phone_masked'] ?? ''),
          JSON_UNESCAPED_UNICODE
      ) ?>;
      var titleEl = document.getElementById('pf-title');
      var leadEl = document.getElementById('pf-lead');
      var copy = {
        signup: { title: 'Commençons', lead: 'Créez votre espace Paisible Fly pour suivre vos dossiers, vos rendez-vous et vos demandes en toute simplicité.' },
        login: { title: 'Bon retour', lead: 'Connectez-vous pour retrouver vos dossiers. Un code de vérification vous sera envoyé par SMS (ou e-mail si aucun numéro).' },
        forgot: { title: 'Récupération', lead: 'Indiquez l’e-mail de votre compte. Nous vous enverrons un lien unique, valable 60 minutes.' },
        reset: { title: 'Nouveau mot de passe', lead: 'Choisissez un mot de passe solide. Il sera chiffré et ne pourra pas être lu, même en base.' },
        otp: { title: 'Vérification', lead: 'Un code vous a été envoyé par e-mail. Il expire dans 5 minutes.' },
        account: { title: 'Votre espace', lead: 'Bienvenue dans votre espace Paisible Fly. Suivez vos dossiers, rendez-vous et réservations.' }
      };
      function applyOtpChannel(ch, emailMasked, phoneMasked) {
        ch = String(ch || 'email').toLowerCase();
        if (ch === 'wa') ch = 'whatsapp';
        otpChannel = (ch === 'sms' || ch === 'whatsapp') ? ch : 'email';
        if (emailMasked) otpEmailMasked = String(emailMasked);
        if (phoneMasked !== undefined && phoneMasked !== null && String(phoneMasked) !== '') {
          otpPhoneMasked = String(phoneMasked);
        }
        if (otpChannel === 'sms') {
          copy.otp = { title: 'Vérification', lead: 'Un code SMS vous a été envoyé. Il expire dans 5 minutes.' };
        } else if (otpChannel === 'whatsapp') {
          copy.otp = { title: 'Vérification', lead: 'Un code WhatsApp vous a été envoyé. Il expire dans 5 minutes.' };
        } else {
          copy.otp = { title: 'Vérification', lead: 'Un code vous a été envoyé par e-mail. Il expire dans 5 minutes.' };
        }
        var hint = document.getElementById('otp-hint');
        if (hint) {
          if (otpChannel === 'sms') {
            hint.textContent = 'Saisissez le code à 6 chiffres reçu par SMS.';
          } else if (otpChannel === 'whatsapp') {
            hint.textContent = 'Saisissez le code à 6 chiffres reçu sur WhatsApp.';
          } else {
            hint.textContent = 'Saisissez le code à 6 chiffres envoyé par e-mail.';
          }
        }
        var miss = document.getElementById('otp-sms-miss-wrap');
        var fb = document.getElementById('otp-channel-fallback');
        if (miss) {
          miss.hidden = false;
        }
        var smsBtn = document.getElementById('otp-send-sms');
        var waBtn = document.getElementById('otp-send-whatsapp');
        var hasPhone = String(otpPhoneMasked || '').length > 0;
        if (smsBtn) smsBtn.style.display = hasPhone ? '' : 'none';
        if (waBtn) waBtn.style.display = hasPhone ? '' : 'none';
        if (fb && bootOauthOtp && hasPhone) {
          fb.hidden = false;
          var fbHint = document.getElementById('otp-channel-fallback-hint');
          if (fbHint) {
            fbHint.textContent = 'Vous pouvez aussi recevoir le code par SMS ou WhatsApp au ' + otpPhoneMasked + '.';
          }
        }
        if (titleEl && leadEl && document.querySelector('.pane.is-on[data-view="otp"]')) {
          titleEl.textContent = copy.otp.title;
          leadEl.textContent = copy.otp.lead;
        }
      }
      function paintAlsoWhatsapp(res) {
        if (!res || !res.whatsapp_ok || otpChannel === 'whatsapp') return;
        var via = otpChannel === 'sms' ? 'SMS' : 'e-mail';
        copy.otp = {
          title: 'Vérification',
          lead: 'Un code vous a été envoyé par ' + via + ' et sur WhatsApp. Il expire dans 5 minutes.'
        };
        var hint = document.getElementById('otp-hint');
        if (hint) hint.textContent = 'Saisissez le code à 6 chiffres reçu par ' + via + ' ou sur WhatsApp.';
        if (titleEl && leadEl && document.querySelector('.pane.is-on[data-view="otp"]')) {
          titleEl.textContent = copy.otp.title;
          leadEl.textContent = copy.otp.lead;
        }
      }
      if (bootOtpPhone) otpPhoneMasked = bootOtpPhone;
      function dispatchGoogleOtpSend() {
        var form = document.getElementById('view-otp');
        if (!challengeId) {
          msg(form, 'Session de vérification expirée. Recommencez la connexion Google.', true);
          return;
        }
        var preferSms = String(otpPhoneMasked || bootOtpPhone || '').length > 0;
        msg(form, preferSms ? 'Envoi du code SMS en cours…' : 'Envoi du code e-mail en cours…', false);
        api({
          action: preferSms ? 'login_otp_fallback_sms' : 'otp_resend',
          challenge_id: challengeId
        }).then(function (res) {
          if (res && res.challenge_id) challengeId = res.challenge_id;
          if (res && res.email_masked) otpEmailMasked = res.email_masked;
          if (res && res.phone_masked) otpPhoneMasked = res.phone_masked;
          applyOtpChannel((res && res.otp_channel) || 'email', otpEmailMasked, otpPhoneMasked);
          paintAlsoWhatsapp(res);
          if (res && res.success) {
            var chOk = String((res && res.otp_channel) || (preferSms ? 'sms' : 'email')).toLowerCase();
            if (chOk === 'sms') {
              msg(form, 'Un code SMS à 6 chiffres a été envoyé' + (res.phone_masked ? (' au ' + res.phone_masked) : '') + '. Saisissez-le pour finaliser la connexion Google.', false);
            } else if (chOk === 'whatsapp') {
              msg(form, 'Un code WhatsApp à 6 chiffres a été envoyé' + (res.phone_masked ? (' au ' + res.phone_masked) : '') + '.', false);
            } else {
              msg(form, 'Un code à 6 chiffres a été envoyé à ' + (res.email_masked || 'votre e-mail Google') + '. Saisissez-le pour finaliser la connexion Google.', false);
            }
          } else {
            msg(form, (res && res.message) || 'Envoi du code impossible. Utilisez SMS, WhatsApp ou e-mail.', true);
            var fbFail = document.getElementById('otp-channel-fallback');
            if (fbFail) fbFail.hidden = false;
          }
          pfHeight();
        }).catch(function () {
          msg(form, 'Réseau indisponible. Cliquez sur « Renvoyer le code » ou SMS / WhatsApp.', true);
        });
      }
      var eyeSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
      document.querySelectorAll('.eye').forEach(function (btn) {
        btn.innerHTML = eyeSvg;
        btn.addEventListener('click', function () {
          var inp = document.getElementById(btn.getAttribute('data-eye'));
          if (!inp) return;
          inp.type = inp.type === 'password' ? 'text' : 'password';
        });
      });
      var pfLastPostedH = 0;
      var pfHeightTimer = null;
      var pfHeightBusy = false;
      function pfHeight() {
        if (window.parent === window) return;
        if (pfHeightTimer) clearTimeout(pfHeightTimer);
        pfHeightTimer = setTimeout(function () {
          pfHeightTimer = null;
          if (pfHeightBusy) return;
          pfHeightBusy = true;
          try {
            var root = document.body;
            if (document.body.classList.contains('is-dash')) {
              root = document.getElementById('dash') || document.body;
            } else {
              root = document.getElementById('auth-root') || document.body;
            }
            var h = Math.max(
              root.scrollHeight || 0,
              root.offsetHeight || 0,
              document.documentElement ? document.documentElement.scrollHeight : 0,
              400
            );
            /* Centrage vertical auth : l’iframe doit couvrir au moins la hauteur visible */
            if (!document.body.classList.contains('is-dash')) {
              var vh = window.innerHeight || document.documentElement.clientHeight || 0;
              if (vh > 0) h = Math.max(h, vh);
            }
            h = Math.ceil(h + 8);
            /* Évite boucle resize ↔ postMessage qui fige l’onglet (« Page ne répond pas ») */
            if (Math.abs(h - pfLastPostedH) < 16) return;
            pfLastPostedH = h;
            window.parent.postMessage({ type: 'pf-iframe-height', height: h }, '*');
          } catch (eH) {}
          finally { pfHeightBusy = false; }
        }, 120);
      }
      function unlockAuthField(el) {
        if (!el) return;
        el.removeAttribute('readonly');
      }
      ['li-email', 'li-pass'].forEach(function (id) {
        var el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('focus', function () { unlockAuthField(el); });
        el.addEventListener('mousedown', function () { unlockAuthField(el); });
      });
      function wipeFakeLogin() {
        var le = document.getElementById('li-email');
        var lp = document.getElementById('li-pass');
        if (le && document.activeElement !== le) le.value = '';
        if (lp && document.activeElement !== lp) lp.value = '';
      }
      function show(view, opts) {
        if (!copy[view]) view = 'signup';
        if (view === 'account') {
          if (sessionUser) {
            openDash(sessionUser);
            return;
          }
          /* Après Google OAuth : session OU OTP e-mail en attente */
          document.querySelectorAll('.pane').forEach(function (p) {
            p.classList.toggle('is-on', p.getAttribute('data-view') === 'account');
          });
          titleEl.textContent = copy.account.title;
          leadEl.textContent = 'Connexion en cours…';
          var tries = 0;
          function finishOauthFail(softMsg) {
            show('login', { keepEmail: true });
            var on = document.querySelector('#view-login [data-msg]');
            if (on) {
              on.textContent = softMsg || 'Finalisez la connexion avec le code e-mail, ou réessayez Google.';
              on.classList.add('err');
            }
            try {
              history.replaceState(null, '', '?from=iframe&view=login');
            } catch (eH) {}
          }
          function goOauthOtp(otp) {
            if (!otp || !otp.challenge_id) return false;
            challengeId = String(otp.challenge_id);
            if (otp.email_masked) otpEmailMasked = String(otp.email_masked);
            if (otp.phone_masked) otpPhoneMasked = String(otp.phone_masked);
            applyOtpChannel(otp.otp_channel || 'email', otp.email_masked || otpEmailMasked, otp.phone_masked || otpPhoneMasked);
            show('otp');
            setTimeout(function () {
              dispatchGoogleOtpSend();
            }, 40);
            return true;
          }
          function pollSession() {
            tries += 1;
            fetch('/api/espace-auth.php', { method: 'GET', credentials: 'same-origin', cache: 'no-store' })
              .then(function (r) { return r.json(); })
              .then(function (res) {
                if (res && res.csrf) CSRF = res.csrf;
                if (res && res.user) {
                  setUser(res.user, false);
                  return;
                }
                if (res && res.oauth_otp && goOauthOtp(res.oauth_otp)) {
                  return;
                }
                if (tries < 4) {
                  setTimeout(pollSession, 450);
                  return;
                }
                finishOauthFail('Session Google introuvable. Réessayez « Se connecter avec Google », puis saisissez le code reçu par e-mail.');
              })
              .catch(function () {
                if (tries < 4) {
                  setTimeout(pollSession, 450);
                  return;
                }
                finishOauthFail('Réseau indisponible pendant la connexion Google. Réessayez.');
              });
          }
          pollSession();
          return;
        }
        document.body.classList.remove('is-dash');
        try { document.documentElement.classList.remove('pf-espace-logged'); } catch (eUn) {}
        document.querySelectorAll('.pane').forEach(function (p) {
          p.classList.toggle('is-on', p.getAttribute('data-view') === view);
        });
        titleEl.textContent = copy[view].title;
        leadEl.textContent = copy[view].lead;
        if (view === 'login' && !(opts && opts.keepEmail)) {
          wipeFakeLogin();
        }
        try { history.replaceState(null, '', '?from=iframe&view=' + view); } catch (e) {}
        pfHeight();
      }
      function msg(form, text, err) {
        var box = form.querySelector('[data-msg]');
        if (!box) return;
        box.textContent = text || '';
        box.classList.toggle('err', !!err);
      }
      function api(payload) {
        payload.csrf = CSRF;
        var body = JSON.stringify(payload);
        function readJson(r) {
          return r.text().then(function (t) {
            var s = String(t || '').replace(/^\uFEFF/, '').trim();
            var start = s.indexOf('{');
            if (start > 0) s = s.slice(start);
            try { return JSON.parse(s); } catch (e) {
              return { success: false, message: (r.status === 403) ? 'Session expirée. Rechargez la page.' : 'Réseau indisponible.' };
            }
          });
        }
        function getOtpUrl() {
          var q = 'from=iframe&esp_otp=1';
          Object.keys(payload).forEach(function (k) {
            if (payload[k] == null || payload[k] === '') return;
            q += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(String(payload[k]));
          });
          return '/utilisateurs.php?' + q;
        }
        function getOtp() {
          return fetch(getOtpUrl(), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            cache: 'no-store'
          }).then(readJson);
        }
        function postUrl(url) {
          return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            credentials: 'same-origin',
            body: body
          }).then(readJson);
        }
        function postForm(url) {
          var fd = new FormData();
          Object.keys(payload).forEach(function (k) {
            if (payload[k] == null) return;
            fd.set(k, String(payload[k]));
          });
          return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            body: fd
          }).then(readJson);
        }
        var otpGetActs = {
          otp_verify: 1,
          otp_resend: 1,
          login_otp_fallback_email: 1,
          otp_fallback_email: 1,
          login_otp_fallback_whatsapp: 1,
          otp_fallback_whatsapp: 1,
          login_otp_fallback_sms: 1,
          otp_fallback_sms: 1
        };
        function looksOk(res) {
          return !!(res && typeof res.success !== 'undefined' && res.message !== 'Réseau indisponible.');
        }
        if (otpGetActs[payload.action]) {
          return getOtp().then(function (res) {
            if (looksOk(res)) return res;
            return postForm('/utilisateurs.php?from=iframe').then(function (res2) {
              return looksOk(res2) ? res2 : res;
            });
          }).catch(function () {
            return postForm('/utilisateurs.php?from=iframe');
          });
        }
        return postForm('/utilisateurs.php?from=iframe').then(function (res) {
          if (looksOk(res) && res.success) return res;
          if (looksOk(res)) return res;
          throw new Error('bad');
        }).catch(function () {
          return postUrl('/api/espace-auth.php');
        });
      }
      function initials(n) {
        var p = String(n || '').trim().split(/\s+/);
        return ((p[0] || 'P').charAt(0) + (p[1] || 'F').charAt(0)).toUpperCase();
      }
      function fillDash(u) {
        document.getElementById('dash-name').textContent = u.nom || 'Client';
        document.getElementById('dash-mail').textContent = u.email || '';
        var umn = document.getElementById('um-name');
        var umm = document.getElementById('um-mail');
        if (umn) umn.textContent = u.nom || 'Client';
        if (umm) umm.textContent = u.email || '';
        var ava = document.getElementById('dash-ava');
        var setAva = document.getElementById('set-ava');
        var photoHtml = (u && u.has_photo)
          ? '<img alt="" src="/api/espace-auth.php?serve=photo&t=' + Date.now() + '">'
          : '';
        var ini = initials(u && u.nom);
        if (u && u.has_photo) {
          ava.innerHTML = photoHtml;
          if (setAva) setAva.innerHTML = photoHtml;
        } else {
          ava.textContent = ini;
          if (setAva) setAva.textContent = ini;
        }
        var sn = document.getElementById('set-nom');
        var sm = document.getElementById('set-mail');
        if (sn) sn.value = u.nom || '';
        if (sm) sm.value = u.email || '';
        try { loadEspaceMessage(); } catch (eMsg) {}
        try { loadEspaceNotifs(); } catch (eN) {}
      }

      function setParentAssistFab(hide) {
        try {
          if (window.parent && window.parent !== window) {
            window.parent.postMessage({ type: 'pf-espace-assist-fab', hide: !!hide }, '*');
          }
        } catch (eFab) {}
      }

      function openDashPanel(id) {
        var btn = document.querySelector('.nav [data-panel="' + id + '"]');
        if (btn) btn.click();
        document.body.classList.remove('is-side-open');
      }

      function floatDashMenu(el, anchor) {
        if (!el) return;
        if (!window.matchMedia || !window.matchMedia('(max-width: 860px)').matches) return;
        if (el.parentNode !== document.body) document.body.appendChild(el);
        var top = 56;
        var btn = anchor || null;
        if (btn && btn.getBoundingClientRect) {
          top = Math.round(btn.getBoundingClientRect().bottom + 8);
        } else {
          var bar = document.querySelector('.dash-mob-bar') || document.querySelector('.top-actions');
          if (bar) top = Math.round(bar.getBoundingClientRect().bottom + 8);
        }
        if (top < 48) top = 56;
        if (top > window.innerHeight - 120) top = 56;
        el.style.setProperty('position', 'fixed', 'important');
        el.style.setProperty('left', '12px', 'important');
        el.style.setProperty('right', '12px', 'important');
        el.style.setProperty('top', top + 'px', 'important');
        el.style.setProperty('bottom', 'auto', 'important');
        el.style.setProperty('z-index', '4000', 'important');
      }
      function closeUserMenu() {
        var dd = document.getElementById('user-menu-dd');
        var btn = document.getElementById('btn-user-menu');
        if (dd) { dd.classList.remove('is-open'); dd.hidden = true; }
        if (btn) btn.setAttribute('aria-expanded', 'false');
      }
      function closeNotifPanel() {
        var dd = document.getElementById('notif-dd');
        var btn = document.getElementById('btn-notif');
        if (dd) { dd.classList.remove('is-open'); dd.hidden = true; }
        if (btn) btn.setAttribute('aria-expanded', 'false');
      }
      function setNotifBadge(n) {
        var btn = document.getElementById('btn-notif');
        var dot = document.getElementById('btn-notif-dot');
        var count = Math.max(0, parseInt(n, 10) || 0);
        if (btn) btn.classList.toggle('has-unread', count > 0);
        if (dot) {
          if (count > 0) {
            dot.hidden = false;
            dot.textContent = count > 9 ? '9+' : String(count);
          } else {
            dot.hidden = true;
            dot.textContent = '';
          }
        }
      }
      function fmtNotifTime(iso) {
        try {
          var d = new Date(iso);
          if (isNaN(d.getTime())) return '';
          return d.toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        } catch (e) { return ''; }
      }
      function renderNotifList(items) {
        var list = document.getElementById('notif-list');
        if (!list) return;
        var rows = Array.isArray(items) ? items.slice() : [];
        rows.sort(function (a, b) {
          var ba = String((b && b.at) || '');
          var aa = String((a && a.at) || '');
          if (!ba && !aa) return 0;
          if (!ba) return -1;
          if (!aa) return 1;
          return ba.localeCompare(aa);
        });
        if (!rows.length) {
          list.innerHTML = '<div class="notif-empty">Aucune notification pour le moment.<br>Les mises à jour NIF admin apparaîtront ici.</div>';
          return;
        }
        list.innerHTML = rows.map(function (it) {
          var unread = !!(it && it.unread);
          var title = String((it && it.title) || 'Notification').replace(/</g, '&lt;');
          var body = String((it && it.body) || '').replace(/</g, '&lt;');
          var code = String((it && it.dossier) || '').replace(/</g, '&lt;');
          var id = String((it && it.id) || '').replace(/"/g, '&quot;');
          var time = fmtNotifTime(it && it.at);
          return '<button type="button" class="notif-item' + (unread ? ' is-unread' : '') + '" data-nid="' + id + '"'
            + (code ? ' data-code="' + code + '"' : '') + '>'
            + '<div class="ni-top"><span class="ni-title">' + title + '</span>'
            + (time ? '<span class="ni-time">' + time + '</span>' : '') + '</div>'
            + (body ? '<div class="ni-body">' + body + '</div>' : '')
            + (code ? '<span class="ni-code">' + code + '</span>' : '')
            + '</button>';
        }).join('');
      }
      function loadEspaceNotifs() {
        return api({ action: 'notifs_list' }).then(function (res) {
          if (!res || !res.success) return;
          setNotifBadge(res.unread || 0);
          renderNotifList(res.items || []);
        }).catch(function () {});
      }
      function openNotifPanel() {
        closeUserMenu();
        try { closeAllActMenus(); } catch (eM) {}
        var dd = document.getElementById('notif-dd');
        var btn = document.getElementById('btn-notif');
        if (!dd || !btn) return;
        dd.hidden = false;
        dd.classList.add('is-open');
        floatDashMenu(dd, btn);
        btn.setAttribute('aria-expanded', 'true');
        loadEspaceNotifs();
      }
      function applyDark(on) {
        document.body.classList.toggle('is-dash-dark', !!on);
        document.querySelectorAll('#pref-theme button').forEach(function (b) {
          b.classList.toggle('is-on', b.getAttribute('data-theme') === (on ? 'dark' : 'light'));
        });
        try { localStorage.setItem('pf_dash_dark', on ? '1' : '0'); } catch (e) {}
      }
      try {
        if (localStorage.getItem('pf_dash_dark') === '1') applyDark(true);
      } catch (eDark) {}

      var photoInp = document.getElementById('set-photo');
      var btnChangePhoto = document.getElementById('btn-change-photo');
      if (btnChangePhoto && photoInp) {
        btnChangePhoto.addEventListener('click', function () { photoInp.click(); });
      }
      if (photoInp) {
        photoInp.addEventListener('change', function () {
          if (!photoInp.files || !photoInp.files[0]) return;
          if (photoInp.files[0].size > 2 * 1024 * 1024) {
            showToast('Fichier trop volumineux (max 2 Mo).');
            return;
          }
          var fd = new FormData();
          fd.append('action', 'photo');
          fd.append('csrf', CSRF);
          fd.append('photo', photoInp.files[0]);
          var pmsg = document.getElementById('set-photo-msg');
          fetch('/api/espace-auth.php', { method: 'POST', credentials: 'same-origin', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (res) {
              if (!res || !res.success) {
                if (pmsg) { pmsg.textContent = (res && res.message) || 'Photo non enregistrée.'; pmsg.classList.add('err'); }
                return;
              }
              if (pmsg) { pmsg.textContent = res.message || 'Photo enregistrée.'; pmsg.classList.remove('err'); }
              if (res.user) {
                sessionUser = res.user;
                fillDash(res.user);
              }
              showToast('Photo enregistrée avec succès');
            })
            .catch(function () {
              if (pmsg) { pmsg.textContent = 'Erreur réseau.'; pmsg.classList.add('err'); }
            });
        });
      }
      function syncEspacePushCfg() {
        try {
          window.PF_ESPACE_PUSH = {
            csrf: CSRF,
            userId: sessionUser && sessionUser.id ? String(sessionUser.id) : ''
          };
        } catch (eSync) {}
      }
      function setPushUi(on, msg) {
        var btn = document.getElementById('btn-notif');
        if (btn) btn.classList.toggle('is-push-on', !!on);
        var el = document.getElementById('push-msg');
        if (el && msg != null) {
          el.textContent = String(msg || '');
          el.classList.toggle('err', /refus|erreur|impossible|manquant|support/i.test(String(msg || '')));
          el.classList.toggle('ok', !!on && /activ|abonné|envoy/i.test(String(msg || '')));
        }
      }
      function enableEspacePush(fromBtn) {
        syncEspacePushCfg();
        if (!window.PfEspacePushClient || !PfEspacePushClient.supported()) {
          setPushUi(false, 'Notifications non supportées sur ce navigateur.');
          return Promise.resolve(null);
        }
        return PfEspacePushClient.enable().then(function (res) {
          var ok = !!(res && res.success);
          setPushUi(ok, (res && res.message) || (ok ? 'Notifications activées.' : 'Échec.'));
          return res;
        }).catch(function (err) {
          setPushUi(false, (err && err.message) ? err.message : 'Permission refusée.');
          return null;
        });
      }
      function openDash(u) {
        fillDash(u);
        var boot = document.getElementById('boot-load');
        if (boot) boot.classList.remove('on');
        document.body.classList.add('is-dash');
        try { document.documentElement.classList.add('pf-espace-logged'); } catch (eLog) {}
        try { document.documentElement.classList.remove('pf-espace-booting'); } catch (eBoot) {}
        try { history.replaceState(null, '', '?from=iframe&view=account'); } catch (e) {}
        try { resetDashSearch(true); } catch (e1) {}
        try { watchDashSearchAutofill(); } catch (e2) {}
        try { loadHist(); } catch (e3) {}
        try {
          syncEspacePushCfg();
          if (window.PfEspacePushClient) PfEspacePushClient.ensureSoft();
        } catch (ePush) {}
        pfHeight();
        /* Nettoyer ?oauth=1 de l’URL parente (évite re-boucle au F5) */
        try {
          if (window.parent && window.parent !== window && window.parent.history) {
            var path = '/utilisateurs';
            window.parent.history.replaceState(null, window.parent.document.title, path);
          }
        } catch (e4) {}
      }

      var histRows = [];
      var addMode = '';
      var histFilter = 'all';

      function isJunkDashSearch(v) {
        var s = String(v || '').trim();
        if (!s) return false;
        if (/accéder\s*maintenant/i.test(s)) return true;
        if (/@/.test(s)) return true; /* e-mail autofill */
        if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s)) return true;
        return false;
      }

      function resetDashSearch(forceEmpty) {
        var si = document.getElementById('dash-search');
        if (!si) return;
        try {
          var v = String(si.value || '');
          if (forceEmpty || isJunkDashSearch(v) || /accéder/i.test(v)) {
            si.value = '';
          }
          si.placeholder = 'Rechercher un dossier, NIF, passeport...';
          si.setAttribute('placeholder', 'Rechercher un dossier, NIF, passeport...');
          si.setAttribute('aria-label', 'Rechercher un dossier, NIF, passeport');
        } catch (e) {}
      }

      function watchDashSearchAutofill() {
        var si = document.getElementById('dash-search');
        if (!si || si.getAttribute('data-pf-watch') === '1') return;
        si.setAttribute('data-pf-watch', '1');
        resetDashSearch(true);
        var wipe = function () {
          if (isJunkDashSearch(si.value)) si.value = '';
          if (si.placeholder !== 'Rechercher un dossier, NIF, passeport...') {
            si.placeholder = 'Rechercher un dossier, NIF, passeport...';
            si.setAttribute('placeholder', 'Rechercher un dossier, NIF, passeport...');
          }
        };
        ['focus', 'blur', 'input', 'change'].forEach(function (ev) {
          si.addEventListener(ev, wipe);
        });
        /* Timers ponctuels — PAS de MutationObserver (boucle infinie → page figée) */
        [100, 500, 1500].forEach(function (ms) {
          setTimeout(wipe, ms);
        });
      }

      function esc(s) {
        return String(s == null ? '' : s)
          .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      function statusBucket(st) {
        var s = String(st || '').toLowerCase();
        if (/annul|refus|reject|cancel/.test(s)) return 'cancel';
        if (/disponible|nif pr[eê]t|ready|termin|compl[eé]t|complet|done|valid|livr[eé]|livre|approuv/.test(s)) return 'done';
        return 'cours';
      }

      function upsertHistItem(item) {
        if (!item || !item.code) return;
        var code = String(item.code).toUpperCase();
        var found = false;
        histRows = (histRows || []).map(function (r) {
          if (String(r.code || '').toUpperCase() === code) {
            found = true;
            return Object.assign({}, r, item);
          }
          return r;
        });
        if (!found) histRows = [item].concat(histRows);
      }

      function statusClass(st) {
        var s = String(st || '').toLowerCase();
        if (/annul|refus|reject|cancel/.test(s)) return 'st-cancel';
        if (/disponible|nif pr[eê]t|ready|termin|compl[eé]t|complet|done|valid|livr[eé]|livre|approuv/.test(s)) return 'st-done';
        if (/attente|pending|wait|en attente|reçu|recu/.test(s)) return 'st-wait';
        return 'st-cours';
      }

      function emptyHistHtml(msg) {
        return '<tr><td colspan="8" class="empty">'
          + '<div class="empty-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 3h8v4H8z"/><path d="M6 7h12v14H6z"/></svg></div>'
          + '<strong>Aucune demande trouvée</strong>'
          + esc(msg || 'Utilisez « + Nouveau » ou « + Existant » pour commencer.')
          + '</td></tr>';
      }
      function splitDateParts(raw) {
        var s = String(raw || '').trim();
        if (!s) return { d: '—', t: '' };
        var m = s.match(/^(\d{1,2}\/\d{1,2}\/\d{2,4})\s+(\d{1,2}:\d{2})/);
        if (m) return { d: m[1], t: m[2] };
        var parts = s.split(/\s+/);
        return { d: parts[0] || s, t: parts[1] || '' };
      }
      function isOnDashboard(r) {
        if (!r) return false;
        if (typeof r.on_dashboard !== 'undefined') return !!r.on_dashboard;
        return !r.auto_linked;
      }
      function histTypeIco(type) {
        if (type === 'nif') return '<i class="fa-solid fa-id-card"></i>';
        if (type === 'passeport') return '<i class="fa-solid fa-passport"></i>';
        if (type === 'visa') return '<i class="fa-solid fa-plane-departure"></i>';
        if (type === 'dv') return '<i class="fa-solid fa-globe"></i>';
        if (type === 'tombola') return '<i class="fa-solid fa-ticket"></i>';
        if (type === 'eec') return '<i class="fa-solid fa-leaf"></i>';
        if (type === 'colis') return '<i class="fa-solid fa-box"></i>';
        if (type === 'transfert') return '<i class="fa-solid fa-money-bill-transfer"></i>';
        if (type === 'booking') return '<i class="fa-solid fa-hotel"></i>';
        if (type === 'assurance') return '<i class="fa-solid fa-shield-heart"></i>';
        return '<i class="fa-solid fa-folder-open"></i>';
      }
      var mdosFilter = 'visa';
      var mdosHubRows = [];
      var MDOS_TITLES = {
        visa: 'Demande Visa', passeport: 'Demande Passeport', nif: 'Demande NIF',
        dv: 'DV Lottery', tombola: 'Jeu Concours Tombola Visa', eec: 'Entrée Express Canada',
        colis: 'Transport Colis', transfert: 'Transfert d’argent', booking: 'Booking',
        assurance: 'Assurance Voyage'
      };
      function dossierBlocKey(r) {
        var t = String((r && r.type) || '').toLowerCase();
        var c = String((r && r.code) || '').toUpperCase();
        if (t === 'visa' || /^V-\d{3}-\d{3}$/.test(c)) return 'visa';
        if (t === 'passeport' || /^(PS|PP|PB)-\d{3}-\d{3}$/.test(c)) return 'passeport';
        if (t === 'nif' || /^N-\d{3}-\d{3}$/.test(c)) return 'nif';
        if (t === 'dv' || t === 'lottery' || /^DV-/.test(c)) return 'dv';
        if (t === 'tombola' || /^TV-/.test(c)) return 'tombola';
        if (t === 'eec' || t === 'express' || /^EEC-/.test(c)) return 'eec';
        if (t === 'colis' || /^TC-/.test(c)) return 'colis';
        if (t === 'transfert' || /^TA-/.test(c)) return 'transfert';
        if (t === 'booking' || t === 'hotel' || t === 'billet' || /^(BH|BB)-/.test(c)) return 'booking';
        if (t === 'assurance' || /^AV-/.test(c)) return 'assurance';
        return t || '';
      }
      function renderMesDossiers() {
        var counts = { visa: 0, passeport: 0, nif: 0, dv: 0, tombola: 0, eec: 0, colis: 0, transfert: 0, booking: 0, assurance: 0 };
        var byBloc = { visa: [], passeport: [], nif: [], dv: [], tombola: [], eec: [], colis: [], transfert: [], booking: [], assurance: [] };
        histRows.forEach(function (r) {
          var k = dossierBlocKey(r);
          if (k && typeof counts[k] === 'number') {
            counts[k]++;
            byBloc[k].push(r);
          }
        });
        document.querySelectorAll('#dossiers-blocs [data-mdos-count]').forEach(function (el) {
          var k = el.getAttribute('data-mdos-count') || '';
          el.textContent = String(counts[k] || 0);
        });
        window.__mdosByBloc = byBloc;
        var hub = document.getElementById('mdos-hub-list');
        if (hub && hub.classList.contains('is-on')) paintMdosHubList();
      }
      function closeMdosHubList() {
        var el = document.getElementById('mdos-hub-list');
        if (!el) return;
        el.classList.remove('is-on');
        el.setAttribute('aria-hidden', 'true');
      }
      function paintMdosHubList() {
        var body = document.getElementById('mdos-hub-body');
        var desc = document.getElementById('mdos-hub-desc');
        var inp = document.getElementById('mdos-hub-search');
        if (!body) return;
        var q = inp ? String(inp.value || '').toLowerCase().trim() : '';
        var rows = mdosHubRows.slice();
        if (q) {
          rows = rows.filter(function (r) {
            return (String(r.code || '') + ' ' + String(r.nom || '') + ' ' + String(r.status || '') + ' ' + String(r.detail || '')).toLowerCase().indexOf(q) !== -1;
          });
        }
        if (desc) desc.textContent = rows.length + ' dossier(s) dans ce bloc.';
        if (!rows.length) {
          body.innerHTML = '<div class="hub-list-empty">Aucun dossier lié à votre e-mail pour ce service.</div>';
          return;
        }
        body.innerHTML = rows.map(function (r) {
          var code = esc(r.code || '');
          var nom = esc(r.nom || '—');
          var meta = esc([r.status, r.detail].filter(Boolean).join(' · ') || '');
          var onDash = isOnDashboard(r);
          return '<div class="hub-list-row">'
            + '<div><div class="hub-list-code">' + code + '</div>'
            + '<div class="hub-list-name">' + nom + '</div>'
            + (meta ? ('<div class="hub-list-meta">' + meta + '</div>') : '')
            + '</div>'
            + '<button type="button" class="hub-list-open" data-mdos-pin="' + code + '"' + (onDash ? ' disabled' : '') + '>'
            + (onDash ? 'Déjà au tableau de bord' : 'Ajouter au tableau de bord')
            + '</button></div>';
        }).join('');
      }
      function openMdosHubList(key) {
        mdosFilter = key || 'visa';
        var byBloc = window.__mdosByBloc || {};
        mdosHubRows = byBloc[mdosFilter] || [];
        var el = document.getElementById('mdos-hub-list');
        var title = document.getElementById('mdos-hub-title');
        var inp = document.getElementById('mdos-hub-search');
        if (title) title.textContent = MDOS_TITLES[mdosFilter] || 'Dossiers';
        if (inp) inp.value = '';
        paintMdosHubList();
        if (el) {
          el.classList.add('is-on');
          el.setAttribute('aria-hidden', 'false');
        }
      }
      function renderHist() {
        var body = document.getElementById('hist-body');
        var rowsAll = histRows.slice();
        var rows = rowsAll.filter(isOnDashboard);
        var nCours = rows.filter(function (r) { return statusBucket(r.status) === 'cours'; }).length;
        var elD = document.getElementById('kpi-demandes');
        var elC = document.getElementById('kpi-cours');
        if (elD) elD.textContent = String(rows.length);
        if (elC) elC.textContent = String(nCours);
        renderMesDossiers();
        if (!body) { pfHeight(); return; }
        if (!rows.length) {
          body.innerHTML = emptyHistHtml('Utilisez « + Nouveau » ou « + Existant » pour afficher un dossier ici.');
          pfHeight();
          return;
        }
        var filtered = rows;
        if (histFilter && histFilter !== 'all') {
          filtered = rows.filter(function (r) { return statusBucket(r.status) === histFilter; });
        }
        var q = '';
        try {
          var si = document.getElementById('dash-search');
          q = si ? String(si.value || '').toLowerCase().trim() : '';
          if (isJunkDashSearch(q)) { q = ''; if (si) si.value = ''; }
        } catch (e) {}
        if (q) {
          filtered = filtered.filter(function (r) {
            return (String(r.code || '') + ' ' + String(r.nom || '') + ' ' + String(r.detail || '') + ' ' + String(r.label || '') + ' ' + String(r.status || '')).toLowerCase().indexOf(q) !== -1;
          });
        }
        if (!filtered.length) {
          body.innerHTML = emptyHistHtml('Aucun résultat pour ce filtre.');
          pfHeight();
          return;
        }
        body.innerHTML = filtered.map(function (r, i) {
          var badge = r.type === 'visa' ? 'visa' : (r.type === 'passeport' ? 'passeport' : (r.type === 'nif' ? 'nif' : ''));
          var st = statusClass(r.status);
          var dt = splitDateParts(r.date);
          var code = esc(r.code || '');
          var typ = esc(r.type || '');
          return '<tr data-code="' + code + '" data-type="' + typ + '">'
            + '<td><span class="hist-cell">' + (i + 1) + '</span></td>'
            + '<td><span class="hist-date-main" title="' + esc(r.date || '') + '">' + esc(dt.d) + '</span>'
            + (dt.t ? ('<span class="hist-date-sub">' + esc(dt.t) + '</span>') : '') + '</td>'
            + '<td><span class="hist-cell" title="' + esc(r.nom || '') + '">' + esc(r.nom || '—') + '</span></td>'
            + '<td><span class="hist-cell is-ref" title="' + code + '">' + code + '</span></td>'
            + '<td><span class="hist-badge ' + badge + '" title="' + esc(r.label || r.type || 'Dossier') + '">' + esc(r.label || r.type || 'Dossier') + '</span></td>'
            + '<td><span class="hist-cell is-wrap" title="' + esc(r.detail || '') + '">' + esc(r.detail || '—') + '</span></td>'
            + '<td><span class="st-badge ' + st + '">' + esc(r.status || 'En cours') + '</span></td>'
            + '<td><div class="hist-actions">'
            + '<button type="button" class="act-btn" data-act="view" title="Voir" aria-label="Voir le dossier">'
            + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>'
            + '</button>'
            + '<div class="act-more-wrap">'
            + '<button type="button" class="act-btn" data-act="more" title="Plus" aria-label="Plus d’actions" aria-haspopup="menu">'
            + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="19" r="1.5"/></svg>'
            + '</button>'
            + '<div class="act-menu" role="menu">'
            + '<button type="button" data-act-item="download" role="menuitem">Télécharger Résultat</button>'
            + '<button type="button" class="is-danger" data-act-item="delete" role="menuitem">Supprimer le dossier</button>'
            + '</div></div></div></td>'
            + '</tr>';
        }).join('');
        pfHeight();
      }
      function loadHist() {
        api({ action: 'dossiers_mine' }).then(function (res) {
          if (!res || !res.success) return;
          var list = (res && res.dossiers) || [];
          if (!list.length && histRows.length) { renderHist(); return; }
          if (histRows.length && list.length) {
            var byCode = {};
            list.forEach(function (r) { if (r && r.code) byCode[String(r.code).toUpperCase()] = r; });
            histRows.forEach(function (r) {
              if (!r || !r.code) return;
              var c = String(r.code).toUpperCase();
              if (!byCode[c]) list.push(r);
            });
          }
          histRows = list;
          renderHist();
          if (res.auto_linked && Number(res.auto_linked) > 0) {
            try {
              showToast(Number(res.auto_linked) === 1
                ? '1 dossier ajouté dans Mes dossiers (e-mail).'
                : (Number(res.auto_linked) + ' dossiers ajoutés dans Mes dossiers.'));
            } catch (eT) {}
          }
        }).catch(function () { renderHist(); });
      }

      function goSite(slug) {
        if (window.parent && typeof window.parent.showIframe === 'function') {
          window.parent.showIframe(slug);
          return;
        }
        window.location.href = '/' + slug;
      }

      function openCreateForm(kind) {
        var map = {
          visa: {
            slug: 'reservez-voyage',
            title: 'Demande Visa',
            sub: 'Formulaire Réservez voyage — intégré à votre espace'
          },
          nif: {
            slug: 'nif',
            title: 'Demande NIF',
            sub: 'Formulaire NIF — intégré à votre espace'
          },
          passeport: {
            slug: 'passeport',
            title: 'Demande Passeport',
            sub: 'Formulaire Passeport — choisissez votre formule'
          }
        };
        var conf = map[kind] || map.visa;
        var title = document.getElementById('esp-create-title');
        var sub = document.getElementById('esp-create-sub');
        var frame = document.getElementById('esp-create-frame');
        if (title) title.textContent = conf.title;
        if (sub) sub.textContent = conf.sub;
        if (frame) {
          frame.src = '/' + conf.slug + '.php?from=iframe&esp=1&t=' + Date.now();
        }
        openDashPanel('create');
        /* Activer le panneau create même sans bouton nav dédié */
        document.querySelectorAll('.dpanel').forEach(function (p) {
          p.classList.toggle('on', p.getAttribute('data-dpanel') === 'create');
        });
        document.querySelectorAll('.nav button').forEach(function (b) { b.classList.remove('is-on'); });
        var top = document.getElementById('dash-top');
        var kpis = document.getElementById('dash-kpis');
        if (top) top.style.display = 'none';
        if (kpis) kpis.style.display = 'none';
        pfHeight();
      }
      var espCreateBack = document.getElementById('esp-create-back');
      if (espCreateBack) {
        espCreateBack.addEventListener('click', function () {
          var frame = document.getElementById('esp-create-frame');
          if (frame) frame.src = 'about:blank';
          openDashPanel('home');
          loadHist();
        });
      }

      function showToast(message) {
        var wrap = document.getElementById('pf-toast-wrap');
        if (!wrap) return;
        var el = document.createElement('div');
        el.className = 'pf-toast';
        el.setAttribute('role', 'status');
        el.innerHTML = '<span class="ok" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 13l4 4L19 7"/></svg></span><span>' + String(message || '') + '</span>';
        wrap.appendChild(el);
        setTimeout(function () {
          el.classList.add('is-out');
          setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 280);
        }, 4200);
      }

      function runLogout() {
        var bye = document.getElementById('bye-load');
        if (bye) {
          bye.hidden = false;
          bye.classList.add('is-on');
          bye.setAttribute('aria-busy', 'true');
        }
        var waitMs = 3000 + Math.floor(Math.random() * 2001);
        var done = false;
        function finish() {
          if (done) return;
          done = true;
          sessionUser = null;
          document.getElementById('boot-load').classList.remove('on');
          document.body.classList.remove('is-dash');
          setParentAssistFab(false);
          try {
            document.documentElement.classList.remove('pf-espace-logged');
            document.documentElement.classList.remove('pf-espace-booting');
          } catch (eHtml) {}
          if (bye) {
            bye.classList.remove('is-on');
            bye.hidden = true;
            bye.setAttribute('aria-busy', 'false');
          }
          show('login');
          pfHeight();
        }
        api({ action: 'logout' }).then(function (res) {
          if (res && res.csrf) CSRF = res.csrf;
        }).catch(function () {});
        setTimeout(finish, waitMs);
      }

      function closeAddMenu() {
        var menu = document.getElementById('add-menu');
        if (!menu) return;
        menu.classList.remove('is-open');
        menu.hidden = true;
        document.querySelectorAll('.add-btn').forEach(function (b) {
          if (!b.classList.contains('is-loading')) b.classList.remove('is-on');
        });
      }

      function openAddMenu(mode, btn) {
        addMode = mode;
        var menu = document.getElementById('add-menu');
        if (!menu) return;
        document.querySelectorAll('.add-btn').forEach(function (b) {
          b.classList.toggle('is-on', b === btn);
        });
        menu.hidden = false;
        menu.classList.add('is-open');
        floatDashMenu(menu, btn);
        document.getElementById('add-link-box').classList.remove('is-on');
        pfHeight();
      }

      document.getElementById('add-new').addEventListener('click', function (e) {
        e.stopPropagation();
        var btn = this;
        if (btn.classList.contains('is-loading') || btn.disabled) return;
        closeAddMenu();
        btn.disabled = true;
        btn.classList.add('is-loading', 'is-on');
        btn.setAttribute('aria-busy', 'true');
        var prev = btn.innerHTML;
        btn.innerHTML = '<span class="btn-spin" aria-hidden="true"></span>';
        setTimeout(function () {
          btn.innerHTML = prev;
          btn.disabled = false;
          btn.classList.remove('is-loading');
          btn.setAttribute('aria-busy', 'false');
          showToast('Votre dossier a été ajouté avec succès');
          openAddMenu('nouveau', btn);
        }, 2000);
      });
      document.getElementById('add-exist').addEventListener('click', function (e) {
        e.stopPropagation();
        openAddMenu('existant', this);
      });
      document.getElementById('add-menu').addEventListener('click', function (e) {
        var btn = e.target.closest('[data-add-kind]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        var kind = btn.getAttribute('data-add-kind') || '';
        var mode = addMode;
        closeAddMenu();
        if (mode === 'nouveau') {
          openCreateForm(kind);
          return;
        }
        if (mode === 'existant') {
          setTimeout(function () { openLinkBox(kind); }, 10);
        }
      });
      document.addEventListener('click', function (e) {
        var wrap = document.getElementById('add-dossier');
        var box = document.getElementById('add-link-box');
        if (wrap && wrap.contains(e.target)) return;
        if (box && box.contains(e.target)) return;
        closeAddMenu();
      });

      /* ——— Portefeuille + paiement mobile (comme verification-etudiant) ——— */
      var API_PAY_MOBILE_CANDIDATES = [
        '/paiement-mobile.php',
        'paiement-mobile.php',
        './paiement-mobile.php',
        '/api/paiement-mobile.php',
        'api/paiement-mobile.php'
      ];
      var API_PAY_MOBILE = API_PAY_MOBILE_CANDIDATES[0];

      function closeWalletMenu() {
        var menu = document.getElementById('wallet-menu');
        var btn = document.getElementById('btn-wallet');
        if (menu) menu.classList.remove('is-open');
        if (btn) btn.setAttribute('aria-expanded', 'false');
      }
      function openWalletMenu() {
        var menu = document.getElementById('wallet-menu');
        var btn = document.getElementById('btn-wallet');
        if (menu) {
          menu.classList.add('is-open');
          floatDashMenu(menu, btn);
        }
        if (btn) btn.setAttribute('aria-expanded', 'true');
      }
      function openPayMobileModal() {
        var el = document.getElementById('modal-pay-mobile');
        if (!el) return;
        el.classList.add('is-open');
        el.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
      }
      function closePayMobileModal() {
        var el = document.getElementById('modal-pay-mobile');
        if (!el) return;
        el.classList.remove('is-open');
        el.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        var box = document.getElementById('pay-dest-box');
        if (box) box.classList.remove('is-open');
      }
      function methodPayLabel(method) {
        var map = { mpesa: 'M-Pesa', orange: 'Orange Money', airtel: 'Airtel Money' };
        return map[String(method || '').toLowerCase()] || String(method || '').toUpperCase();
      }
      function openPaySuccessModal(plan, method, mailSent, mailMessage) {
        var el = document.getElementById('modal-pay-success');
        if (!el) return;
        var meta = document.getElementById('pay-success-meta');
        var warn = document.getElementById('pay-success-warn');
        var title = document.getElementById('pay-success-title');
        var ico = el.querySelector('.pay-success-ico');
        if (meta) {
          var p = String(plan || '').toUpperCase();
          var m = methodPayLabel(method);
          meta.textContent = (p || m) ? ('Plan ' + (p || '—') + ' · ' + m) : '';
        }
        if (warn) {
          if (mailSent === false) {
            warn.style.display = 'block';
            warn.textContent = mailMessage
              || 'La preuve est enregistrée, mais l’e-mail a échoué. Contactez le support.';
            if (title) title.textContent = 'Preuve enregistrée';
            if (ico) ico.style.background = 'linear-gradient(145deg, #f59e0b, #d97706)';
          } else {
            warn.style.display = 'none';
            warn.textContent = '';
            if (title) title.textContent = 'Paiement envoyé';
            if (ico) ico.style.background = 'linear-gradient(145deg, #22c55e, #16a34a)';
          }
        }
        el.classList.add('is-open');
        el.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
      }
      function closePaySuccessModal() {
        var el = document.getElementById('modal-pay-success');
        if (!el) return;
        el.classList.remove('is-open');
        el.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
      }
      function resolvePayDossierCode() {
        try {
          if (histRows && histRows.length) {
            for (var i = 0; i < histRows.length; i++) {
              var c = String((histRows[i] && (histRows[i].code || histRows[i].reference)) || '').trim();
              if (c) return c.toUpperCase();
            }
          }
        } catch (e0) {}
        var q = document.getElementById('dash-search');
        if (q && String(q.value || '').trim()) return String(q.value).trim().toUpperCase();
        return '';
      }

      (function initWalletMenuEspace() {
        var btn = document.getElementById('btn-wallet');
        var menu = document.getElementById('wallet-menu');
        if (!btn || !menu) return;
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          if (menu.classList.contains('is-open')) closeWalletMenu();
          else openWalletMenu();
        });
        menu.addEventListener('click', function (e) { e.stopPropagation(); });
        menu.querySelectorAll('.wallet-opt').forEach(function (opt) {
          opt.addEventListener('click', function () {
            var kind = opt.getAttribute('data-pay') || '';
            closeWalletMenu();
            if (kind === 'mobile') {
              openPayMobileModal();
              return;
            }
            if (kind === 'bank' || kind === 'visa') {
              showToast('Cette option est en cours d’installation. Utilisez Mobile monnaie pour payer maintenant.');
              return;
            }
            showToast('Option de paiement indisponible pour le moment.');
          });
        });
        document.addEventListener('click', function () { closeWalletMenu(); });
        document.addEventListener('keydown', function (e) {
          if (e.key === 'Escape') {
            closeWalletMenu();
            closePayMobileModal();
            closePaySuccessModal();
          }
        });
      })();

      (function initPayMobileEspace() {
        var closeBtn = document.getElementById('pay-mobile-close');
        var veil = document.getElementById('pay-mobile-veil');
        var destBtn = document.getElementById('btn-pay-dest');
        var destBox = document.getElementById('pay-dest-box');
        if (closeBtn) closeBtn.addEventListener('click', closePayMobileModal);
        if (veil) veil.addEventListener('click', closePayMobileModal);
        if (destBtn && destBox) {
          destBtn.addEventListener('click', function () {
            destBox.classList.toggle('is-open');
          });
        }
        var okSuccess = document.getElementById('pay-success-ok');
        var veilSuccess = document.getElementById('pay-success-veil');
        if (okSuccess) okSuccess.addEventListener('click', closePaySuccessModal);
        if (veilSuccess) veilSuccess.addEventListener('click', closePaySuccessModal);

        document.querySelectorAll('#modal-pay-mobile .pay-card').forEach(function (form) {
          var fileInput = form.querySelector('input[type="file"]');
          var fileLabel = form.querySelector('.pay-file');
          var fileText = form.querySelector('.pay-file-text');
          if (fileInput && fileLabel && fileText) {
            fileInput.addEventListener('change', function () {
              var f = fileInput.files && fileInput.files[0];
              if (f) {
                fileText.textContent = f.name;
                fileLabel.classList.add('has-file');
              } else {
                fileText.textContent = 'Joindre un fichier';
                fileLabel.classList.remove('has-file');
              }
            });
          }
          form.addEventListener('submit', function (e) {
            e.preventDefault();
            var nomEl = form.querySelector('[name="nom_compte"]');
            var numEl = form.querySelector('[name="numero"]');
            var nom = nomEl ? String(nomEl.value || '') : '';
            var num = numEl ? String(numEl.value || '') : '';
            var file = fileInput && fileInput.files && fileInput.files[0];
            if (!nom.trim() || !num.trim() || !file) {
              showToast('Tous les champs sont obligatoires (nom, numéro et preuve).');
              if (typeof form.reportValidity === 'function') form.reportValidity();
              return;
            }
            if (!sessionUser || !sessionUser.email) {
              showToast('Reconnectez-vous avant d’envoyer le paiement.');
              return;
            }
            var dossier = resolvePayDossierCode();
            if (!dossier) {
              showToast('Ajoutez ou recherchez un numéro de dossier (ex. B-XXX-XXX / V-XXX-XXX) avant de payer.');
              return;
            }
            var plan = form.getAttribute('data-plan') || '';
            var method = form.getAttribute('data-method') || '';
            var btn = form.querySelector('.pay-submit');
            if (btn) {
              btn.disabled = true;
              btn.style.opacity = '0.6';
            }
            var fd = new FormData();
            fd.append('dossier', dossier);
            fd.append('email', sessionUser.email || '');
            fd.append('nom_complet', sessionUser.nom || sessionUser.name || '');
            fd.append('nom_compte', nom.trim());
            fd.append('numero', num.trim());
            fd.append('plan', plan);
            fd.append('method', method);
            fd.append('preuve', file, file.name);

            var lastErr = null;
            var idx = 0;
            function tryNext() {
              if (idx >= API_PAY_MOBILE_CANDIDATES.length) {
                showToast((lastErr && lastErr.message) || 'Impossible d’envoyer la preuve pour le moment.');
                if (btn) {
                  btn.disabled = false;
                  btn.style.opacity = '';
                }
                return;
              }
              var url = API_PAY_MOBILE_CANDIDATES[idx++];
              fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (res) {
                  return res.json().then(function (data) {
                    return { res: res, data: data };
                  }).catch(function () {
                    return { res: res, data: null };
                  });
                })
                .then(function (pack) {
                  var res = pack.res;
                  var data = pack.data;
                  if (res.status === 404) {
                    lastErr = new Error('API introuvable');
                    tryNext();
                    return;
                  }
                  if (data && data.success) {
                    API_PAY_MOBILE = url;
                    form.reset();
                    if (fileText) fileText.textContent = 'Joindre un fichier';
                    if (fileLabel) fileLabel.classList.remove('has-file');
                    closePayMobileModal();
                    openPaySuccessModal(plan, method, data.mail_sent !== false, data.message || '');
                    if (btn) {
                      btn.disabled = false;
                      btn.style.opacity = '';
                    }
                    return;
                  }
                  lastErr = new Error((data && data.message) || 'Échec envoi paiement');
                  if (res.status === 404) tryNext();
                  else {
                    showToast(lastErr.message);
                    if (btn) {
                      btn.disabled = false;
                      btn.style.opacity = '';
                    }
                  }
                })
                .catch(function (err) {
                  lastErr = err;
                  tryNext();
                });
            }
            tryNext();
          });
        });
      })();

      /* ——— Messages admin Visa (Autorisations) — même UX que verification-etudiant ——— */
      var espMsgState = { file: null, allowReply: false, allowFile: false, alreadyReplied: false, code: '' };

      function setMsgBadge(on) {
        var btn = document.getElementById('btn-messages');
        var dot = document.getElementById('btn-messages-dot');
        if (btn) btn.classList.toggle('has-msg', !!on);
        if (dot) {
          if (on) dot.removeAttribute('hidden');
          else dot.setAttribute('hidden', 'hidden');
        }
      }

      function renderEspaceAdminMessage(data) {
        var box = document.getElementById('esp-msg-admin-text');
        var wrap = document.getElementById('esp-msg-box');
        var lock = document.getElementById('esp-msg-lock-hint');
        var docsEl = document.getElementById('esp-msg-docs');
        var replyWrap = document.getElementById('esp-msg-reply-wrap');
        var reply = document.getElementById('esp-msg-reply');
        var drop = document.getElementById('esp-msg-drop');
        var fileInp = document.getElementById('esp-msg-file');
        var sendBtn = document.getElementById('esp-msg-send');
        var doneEl = document.getElementById('esp-msg-done');
        var texte = (data && data.texte) ? String(data.texte).trim() : '';
        var hasMsg = !!texte;
        espMsgState.allowReply = !!(data && data.allow_reply);
        espMsgState.allowFile = !!(data && data.allow_file);
        espMsgState.alreadyReplied = !!(data && data.already_replied);
        espMsgState.code = (data && data.code) ? String(data.code) : '';

        if (box) {
          if (hasMsg) {
            box.textContent = texte;
            box.classList.remove('is-empty');
          } else {
            box.textContent = 'Aucun message de l’agence pour le moment. Cette case s’activera lorsque l’administrateur vous écrira.';
            box.classList.add('is-empty');
          }
        }
        var meta = document.getElementById('esp-msg-meta');
        var timeEl = document.getElementById('esp-msg-time');
        if (timeEl) {
          var tRaw = (data && (data.time || data.heure || data.updated_at || data.sent_at)) || '';
          var tLabel = '';
          if (tRaw) {
            try {
              var d = new Date(tRaw);
              if (!isNaN(d.getTime())) {
                tLabel = d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
              } else {
                tLabel = String(tRaw).slice(0, 5);
              }
            } catch (eT) { tLabel = ''; }
          }
          if (!tLabel && hasMsg) {
            tLabel = new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
          }
          timeEl.textContent = tLabel;
        }
        if (meta) meta.setAttribute('aria-hidden', hasMsg ? 'false' : 'true');
        if (wrap) wrap.classList.toggle('is-locked', !hasMsg);
        if (lock) lock.classList.toggle('is-on', !hasMsg);

        if (docsEl) {
          docsEl.innerHTML = '';
          var docs = (data && Array.isArray(data.docs)) ? data.docs : [];
          if (hasMsg && docs.length) {
            docsEl.classList.add('is-on');
            docs.forEach(function (d, idx) {
              var name = d.name || 'document';
              var size = d.size_label || d.size || '';
              var ext = '';
              try {
                var m = String(name).match(/\.([a-z0-9]+)$/i);
                ext = m ? m[1].toUpperCase() : ((d.mime || '').split('/').pop() || '').toUpperCase();
              } catch (eE) {}
              var metaLine = [size, ext].filter(Boolean).join(' • ') || 'Fichier joint';
              var a = document.createElement('a');
              a.className = 'esp-msg-doc';
              a.href = d.url || '#';
              a.target = '_blank';
              a.rel = 'noopener';
              a.style.animationDelay = (idx * 0.06) + 's';
              a.innerHTML = ''
                + '<span class="esp-msg-doc-ico" aria-hidden="true">'
                + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="5" width="16" height="14" rx="2"/><circle cx="9" cy="10" r="1.4"/><path d="m6 17 4-4 3 3 3-4 2 2"/></svg>'
                + '<span class="ok"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 13l4 4L19 7"/></svg></span>'
                + '</span>'
                + '<span class="esp-msg-doc-body">'
                + '<span class="esp-msg-doc-name">Télécharger : ' + esc(name) + '</span>'
                + '<span class="esp-msg-doc-meta">' + esc(metaLine) + '</span>'
                + '</span>'
                + '<span class="esp-msg-doc-dl" aria-hidden="true">'
                + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 4v12m0 0-4-4m4 4 4-4"/><path d="M4 20h16"/></svg>'
                + '</span>';
              docsEl.appendChild(a);
            });
          } else {
            docsEl.classList.remove('is-on');
          }
        }

        var canReply = hasMsg && espMsgState.allowReply && !espMsgState.alreadyReplied;
        var canFile = hasMsg && espMsgState.allowFile && !espMsgState.alreadyReplied;
        var needsResponse = (espMsgState.allowReply || espMsgState.allowFile) && hasMsg;

        if (replyWrap) replyWrap.classList.toggle('is-on', canReply);
        if (reply) {
          reply.disabled = !canReply;
          if (!canReply) reply.value = '';
        }
        if (drop) {
          drop.classList.remove('is-on');
          if (canFile) {
            drop.classList.add('is-on');
            drop.setAttribute('aria-disabled', 'false');
            drop.tabIndex = 0;
          } else {
            drop.setAttribute('aria-disabled', 'true');
            drop.tabIndex = -1;
          }
        }
        if (fileInp) {
          fileInp.disabled = !canFile;
          if (!canFile) fileInp.value = '';
        }
        if (!canFile) espMsgState.file = null;
        if (sendBtn) {
          sendBtn.disabled = !(canReply || canFile);
          sendBtn.classList.toggle('is-hidden', !needsResponse || espMsgState.alreadyReplied);
        }
        if (doneEl) doneEl.classList.toggle('is-on', !!(espMsgState.alreadyReplied && needsResponse));
        setMsgBadge(hasMsg && !espMsgState.alreadyReplied);
      }

      function loadEspaceMessage() {
        var box = document.getElementById('esp-msg-admin-text');
        if (box) {
          box.textContent = 'Chargement du message…';
          box.classList.add('is-empty');
        }
        var finish = function (data) {
          if (!data || typeof data !== 'object') {
            data = { success: true, texte: '', allow_reply: false, allow_file: false, docs: [], already_replied: false, code: '' };
          }
          renderEspaceAdminMessage(data);
        };
        api({ action: 'voyage_auth_read' }).then(function (res) {
          finish(res && res.success !== false ? res : null);
        }).catch(function () { finish(null); });
      }

      function sendEspaceAuthReply(payload) {
        var fd = new FormData();
        fd.append('action', 'voyage_auth_reply');
        fd.append('csrf', CSRF);
        fd.append('code', espMsgState.code || '');
        fd.append('texte', payload && payload.text ? String(payload.text) : '');
        if (payload && payload.file) {
          fd.append('file', payload.file, payload.file.name || 'fichier');
        }
        return fetch('/api/espace-auth.php', {
          method: 'POST',
          credentials: 'same-origin',
          body: fd
        }).then(function (r) { return r.json(); }).then(function (res) {
          if (!res || res.success === false) {
            var err = new Error((res && res.message) || 'Envoi impossible.');
            throw err;
          }
          return res;
        });
      }

      function openEspaceMessageModal() {
        var el = document.getElementById('espace-modal-message');
        if (!el) return;
        el.classList.remove('is-open');
        /* Relance l’animation d’ouverture à chaque affichage */
        void el.offsetWidth;
        el.classList.add('is-open');
        el.setAttribute('aria-hidden', 'false');
        var card = el.querySelector('.esp-msg-card');
        if (card) {
          card.style.animation = 'none';
          void card.offsetWidth;
          card.style.animation = '';
        }
        loadEspaceMessage();
      }
      function closeEspaceMessageModal() {
        var el = document.getElementById('espace-modal-message');
        if (!el) return;
        el.classList.remove('is-open');
        el.setAttribute('aria-hidden', 'true');
      }

      var btnMessages = document.getElementById('btn-messages');
      if (btnMessages) {
        btnMessages.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          openEspaceMessageModal();
        });
      }
      var btnNotif = document.getElementById('btn-notif');
      if (btnNotif) {
        btnNotif.addEventListener('click', function (e) {
          e.stopPropagation();
          var dd = document.getElementById('notif-dd');
          if (dd && dd.classList.contains('is-open')) closeNotifPanel();
          else openNotifPanel();
        });
      }
      var notifMarkAll = document.getElementById('notif-mark-all');
      if (notifMarkAll) {
        notifMarkAll.addEventListener('click', function (e) {
          e.stopPropagation();
          api({ action: 'notifs_mark_all' }).then(function () {
            setNotifBadge(0);
            loadEspaceNotifs();
          }).catch(function () {});
        });
      }
      var notifList = document.getElementById('notif-list');
      if (notifList) {
        notifList.addEventListener('click', function (e) {
          var item = e.target && e.target.closest ? e.target.closest('.notif-item') : null;
          if (!item) return;
          var nid = item.getAttribute('data-nid') || '';
          var code = item.getAttribute('data-code') || '';
          if (nid) {
            api({ action: 'notifs_mark_read', id: nid }).then(function (res) {
              setNotifBadge((res && res.unread) || 0);
              item.classList.remove('is-unread');
            }).catch(function () {});
          }
          closeNotifPanel();
          if (code) {
            openDashPanel('home');
            loadHist();
            try {
              var si = document.getElementById('dash-search');
              if (si) { si.value = code; renderHist(); }
            } catch (eS) {}
          }
        });
      }
      try { loadEspaceNotifs(); } catch (eN0) {}
      setInterval(function () {
        try {
          if (document.hidden) return;
          loadEspaceNotifs();
          var homeOn = document.querySelector('.dpanel.on[data-dpanel="home"]');
          if (homeOn) loadHist();
        } catch (ePoll) {}
      }, 45000);
      var btnPushEnable = document.getElementById('btn-push-enable');
      if (btnPushEnable) {
        btnPushEnable.addEventListener('click', function () { enableEspacePush(true); });
      }
      var btnPushTest = document.getElementById('btn-push-test');
      if (btnPushTest) {
        btnPushTest.addEventListener('click', function () {
          syncEspacePushCfg();
          if (!window.PfEspacePushClient) return;
          PfEspacePushClient.test().then(function (res) {
            setPushUi(!!(res && res.success), (res && res.message) || '');
          }).catch(function () {
            setPushUi(false, 'Erreur réseau.');
          });
        });
      }
      var espClose = document.getElementById('esp-msg-close');
      var espVeil = document.getElementById('esp-msg-veil');
      if (espClose) espClose.addEventListener('click', closeEspaceMessageModal);
      if (espVeil) espVeil.addEventListener('click', closeEspaceMessageModal);

      (function initEspMsgDrop() {
        var drop = document.getElementById('esp-msg-drop');
        var browse = document.getElementById('esp-msg-browse');
        var fileInp = document.getElementById('esp-msg-file');
        var sendBtn = document.getElementById('esp-msg-send');
        if (!drop || !fileInp) return;
        function openPicker() {
          if (fileInp.disabled) return;
          fileInp.click();
        }
        drop.addEventListener('click', function () {
          if (drop.getAttribute('aria-disabled') === 'true') return;
          openPicker();
        });
        if (browse) {
          browse.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openPicker();
          });
        }
        fileInp.addEventListener('change', function () {
          espMsgState.file = fileInp.files && fileInp.files[0] ? fileInp.files[0] : null;
        });
        if (sendBtn) {
          sendBtn.addEventListener('click', function () {
            if (sendBtn.disabled) return;
            var reply = document.getElementById('esp-msg-reply');
            var text = reply ? String(reply.value || '').trim() : '';
            if (espMsgState.allowReply && !espMsgState.allowFile && !text) {
              showToast('Écrivez un message.');
              return;
            }
            if (espMsgState.allowFile && !espMsgState.allowReply && !espMsgState.file) {
              showToast('Joignez un fichier.');
              return;
            }
            if (espMsgState.allowReply && espMsgState.allowFile && !text && !espMsgState.file) {
              showToast('Écrivez un message ou joignez un fichier.');
              return;
            }
            sendBtn.disabled = true;
            sendEspaceAuthReply({ text: text, file: espMsgState.file }).then(function (res) {
              showToast((res && res.message) || 'Réponse envoyée.');
              loadEspaceMessage();
            }).catch(function (err) {
              sendBtn.disabled = false;
              showToast((err && err.message) || 'Envoi impossible.');
            });
          });
        }
      })();

      renderEspaceAdminMessage({ texte: '', allow_reply: false, allow_file: false });
      loadEspaceMessage();

      var btnUserMenu = document.getElementById('btn-user-menu');
      var userMenuDd = document.getElementById('user-menu-dd');
      if (btnUserMenu && userMenuDd) {
        btnUserMenu.addEventListener('click', function (e) {
          e.stopPropagation();
          var open = !userMenuDd.classList.contains('is-open');
          document.querySelectorAll('.act-more-wrap.is-open').forEach(function (w) { w.classList.remove('is-open'); });
          if (open) {
            userMenuDd.hidden = false;
            userMenuDd.classList.add('is-open');
            floatDashMenu(userMenuDd, btnUserMenu);
            btnUserMenu.setAttribute('aria-expanded', 'true');
          } else {
            closeUserMenu();
          }
        });
        userMenuDd.querySelectorAll('[data-um]').forEach(function (b) {
          b.addEventListener('click', function () {
            var act = b.getAttribute('data-um');
            closeUserMenu();
            if (act === 'logout') { runLogout(); return; }
            openDashPanel('settings');
            if (act === 'security') {
              var pw = document.getElementById('pw-cur');
              if (pw) try { pw.focus(); } catch (e1) {}
            } else if (act === 'prefs') {
              var th = document.getElementById('pref-theme');
              if (th) try { th.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e2) {}
            } else {
              var sn = document.getElementById('set-nom');
              if (sn) try { sn.focus(); } catch (e3) {}
            }
          });
        });
      }

      var dashBurger = document.getElementById('dash-burger');
      var sideBackdrop = document.getElementById('side-backdrop');
      if (dashBurger) {
        dashBurger.addEventListener('click', function () {
          document.body.classList.toggle('is-side-open');
        });
      }
      var dashSideClose = document.getElementById('dash-side-close');
      if (dashSideClose) {
        dashSideClose.addEventListener('click', function () {
          document.body.classList.remove('is-side-open');
        });
      }
      if (sideBackdrop) {
        sideBackdrop.addEventListener('click', function () {
          document.body.classList.remove('is-side-open');
        });
      }

      document.addEventListener('click', function (e) {
        var t = e.target;
        var inUser = t && t.closest && (t.closest('#btn-user-menu') || t.closest('#user-menu-dd'));
        if (!inUser) closeUserMenu();
        var inNotif = t && t.closest && (t.closest('#btn-notif') || t.closest('#notif-dd'));
        if (!inNotif) closeNotifPanel();
        var inAct = t && t.closest && (t.closest('.act-more-wrap') || t.closest('.act-menu'));
        if (!inAct) {
          document.querySelectorAll('.act-more-wrap.is-open').forEach(function (w) {
            w.classList.remove('is-open');
            var m = w.querySelector('.act-menu');
            if (m) { m.style.top = ''; m.style.left = ''; m.style.right = ''; }
          });
        }
      });

      function closeAllActMenus() {
        document.querySelectorAll('.act-more-wrap.is-open').forEach(function (w) {
          w.classList.remove('is-open');
          var m = w.querySelector('.act-menu');
          if (m) { m.style.top = ''; m.style.left = ''; m.style.right = ''; }
        });
      }

      function positionActMenu(wrap) {
        if (!wrap) return;
        var btn = wrap.querySelector('[data-act="more"]');
        var menu = wrap.querySelector('.act-menu');
        if (!btn || !menu) return;
        menu.style.visibility = 'hidden';
        menu.style.display = 'block';
        var br = btn.getBoundingClientRect();
        var mw = menu.offsetWidth || 210;
        var mh = menu.offsetHeight || 88;
        var gap = 6;
        var left = br.right - mw;
        if (left < 8) left = 8;
        if (left + mw > window.innerWidth - 8) left = Math.max(8, window.innerWidth - mw - 8);
        var top = br.bottom + gap;
        if (top + mh > window.innerHeight - 8) {
          top = Math.max(8, br.top - mh - gap);
        }
        menu.style.position = 'fixed';
        menu.style.top = Math.round(top) + 'px';
        menu.style.left = Math.round(left) + 'px';
        menu.style.right = 'auto';
        menu.style.visibility = '';
      }

      var histBodyEl = document.getElementById('hist-body');
      var dossiersStripEl = document.getElementById('dossiers-strip');
      var pendingUnlinkCode = '';

      function openDosModal(id) {
        var el = document.getElementById(id === 'unlink' ? 'espace-modal-unlink' : 'espace-modal-dossier');
        if (!el) return;
        el.classList.add('is-open');
        el.setAttribute('aria-hidden', 'false');
      }
      function closeDosModal(id) {
        var el = document.getElementById(id === 'unlink' ? 'espace-modal-unlink' : 'espace-modal-dossier');
        if (!el) return;
        el.classList.remove('is-open');
        el.setAttribute('aria-hidden', 'true');
      }

      function renderDossierRecap(data) {
        var body = document.getElementById('esp-dos-body');
        if (!body) return;
        if (!data || !data.success) {
          body.innerHTML = '<div class="esp-dos-empty">' + esc((data && data.message) || 'Impossible de charger le récapitulatif.') + '</div>';
          return;
        }
        var fields = Array.isArray(data.fields) ? data.fields : [];
        var rows = fields.map(function (f) {
          return '<li><span>' + esc(f.label || '') + '</span><strong>' + esc(f.value || '—') + '</strong></li>';
        }).join('');
        var typeLabel = data.type === 'visa' ? 'Visa' : (data.type === 'passeport' ? 'Passeport' : (data.type === 'nif' ? 'NIF' : 'Dossier'));
        var code = String(data.code || '');
        var linked = null;
        histRows.forEach(function (r) {
          if (r && String(r.code || '').toUpperCase() === code.toUpperCase()) linked = r;
        });
        var needPin = linked ? !isOnDashboard(linked) : false;
        body.innerHTML = ''
          + '<div class="esp-dos-kicker">' + esc(typeLabel) + '</div>'
          + '<h2 id="esp-dos-title" class="esp-dos-title">' + esc(data.title || 'Récapitulatif') + '</h2>'
          + '<p class="esp-dos-code">' + esc(code) + '</p>'
          + (data.status ? ('<div class="esp-dos-status">' + esc(data.status) + '</div>') : '')
          + '<ul class="esp-dos-list">' + (rows || '<li><span>Info</span><strong>Aucune donnée</strong></li>') + '</ul>'
          + '<div class="esp-dos-actions">'
          + '<button type="button" class="esp-dos-btn esp-dos-btn--ghost" data-esp-dos-close="dossier">Fermer</button>'
          + (needPin
            ? '<button type="button" class="esp-dos-btn esp-dos-btn--primary" id="esp-dos-pin" data-code="' + esc(code) + '">Ajouter au tableau de bord</button>'
            : '')
          + (data.has_result
            ? '<button type="button" class="esp-dos-btn esp-dos-btn--primary" id="esp-dos-dl" data-code="' + esc(code) + '">Télécharger Résultat</button>'
            : '')
          + '</div>';
        var dl = document.getElementById('esp-dos-dl');
        if (dl) {
          dl.addEventListener('click', function () {
            downloadDossierResult(dl.getAttribute('data-code') || '');
          });
        }
        var pin = document.getElementById('esp-dos-pin');
        if (pin) {
          pin.addEventListener('click', function () {
            startPinToDash(pin.getAttribute('data-code') || '');
          });
        }
      }

      function openDossierRecap(code) {
        var body = document.getElementById('esp-dos-body');
        if (body) body.innerHTML = '<div class="esp-dos-loading">Chargement du récapitulatif…</div>';
        openDosModal('dossier');
        api({ action: 'dossier_detail', code: code }).then(function (res) {
          renderDossierRecap(res);
        }).catch(function () {
          renderDossierRecap({ success: false, message: 'Réseau indisponible.' });
        });
      }

      function downloadDossierResult(code) {
        if (!code) {
          showToast('Référence manquante.');
          return;
        }
        var url = '/api/espace-auth.php?serve=dossier_result&code=' + encodeURIComponent(code) + '&t=' + Date.now();
        try {
          var a = document.createElement('a');
          a.href = url;
          a.target = '_blank';
          a.rel = 'noopener';
          document.body.appendChild(a);
          a.click();
          document.body.removeChild(a);
          showToast('Téléchargement du résultat…');
        } catch (eDl) {
          window.open(url, '_blank');
        }
      }

      function askUnlinkDossier(code) {
        pendingUnlinkCode = String(code || '');
        var el = document.getElementById('esp-unlink-code');
        if (el) el.textContent = pendingUnlinkCode || '—';
        openDosModal('unlink');
      }

      function confirmUnlinkDossier() {
        if (!pendingUnlinkCode) return;
        var btn = document.getElementById('esp-unlink-confirm');
        if (btn) btn.disabled = true;
        api({ action: 'dossier_unlink', code: pendingUnlinkCode }).then(function (res) {
          if (btn) btn.disabled = false;
          if (!res || !res.success) {
            showToast((res && res.message) || 'Suppression impossible.');
            return;
          }
          var code = String(pendingUnlinkCode).toUpperCase();
          histRows = (histRows || []).filter(function (r) {
            return String(r.code || '').toUpperCase() !== code;
          });
          pendingUnlinkCode = '';
          closeDosModal('unlink');
          renderHist();
          showToast(res.message || 'Dossier retiré du tableau de bord.');
        }).catch(function () {
          if (btn) btn.disabled = false;
          showToast('Réseau indisponible.');
        });
      }

      document.addEventListener('click', function (e) {
        var closer = e.target && e.target.closest ? e.target.closest('[data-esp-dos-close]') : null;
        if (!closer) return;
        closeDosModal(closer.getAttribute('data-esp-dos-close') || 'dossier');
      });
      var unlinkConfirm = document.getElementById('esp-unlink-confirm');
      if (unlinkConfirm) {
        unlinkConfirm.addEventListener('click', confirmUnlinkDossier);
      }

      window.addEventListener('scroll', function () { closeAllActMenus(); }, true);
      window.addEventListener('resize', function () { closeAllActMenus(); });

      function onHistStripClick(e) {
        var t = e.target;
        if (!t) return;
        var moreBtn = t.closest('[data-act="more"]');
        var viewBtn = t.closest('[data-act="view"]');
        var itemBtn = t.closest('[data-act-item]');
        var mdos = t.closest('.mdos-chip');
        if (mdos) {
          e.stopPropagation();
          var codeM = mdos.getAttribute('data-code') || '';
          if (codeM) openDossierRecap(codeM);
          return;
        }
        var row = t.closest('[data-code]');
        var code = row ? String(row.getAttribute('data-code') || '') : '';
        if (moreBtn) {
          e.stopPropagation();
          e.preventDefault();
          var wrap = moreBtn.closest('.act-more-wrap');
          var willOpen = wrap && !wrap.classList.contains('is-open');
          closeAllActMenus();
          closeUserMenu();
          if (willOpen && wrap) {
            wrap.classList.add('is-open');
            positionActMenu(wrap);
          }
          return;
        }
        if (viewBtn) {
          e.stopPropagation();
          closeAllActMenus();
          if (code) openDossierRecap(code);
          return;
        }
        if (itemBtn) {
          e.stopPropagation();
          closeAllActMenus();
          var kind = itemBtn.getAttribute('data-act-item');
          if (kind === 'download') {
            downloadDossierResult(code);
          } else if (kind === 'delete') {
            askUnlinkDossier(code);
          }
        }
      }
      if (histBodyEl) histBodyEl.addEventListener('click', onHistStripClick);
      if (dossiersStripEl) dossiersStripEl.addEventListener('click', onHistStripClick);
      var dossiersBlocsEl = document.getElementById('dossiers-blocs');
      if (dossiersBlocsEl) {
        dossiersBlocsEl.addEventListener('click', function (e) {
          var bloc = e.target && e.target.closest ? e.target.closest('[data-mdos-bloc]') : null;
          if (!bloc) return;
          dossiersBlocsEl.querySelectorAll('.hub-bloc').forEach(function (b) {
            b.classList.toggle('is-on', b === bloc);
          });
          openMdosHubList(bloc.getAttribute('data-mdos-bloc') || 'visa');
        });
      }
      (function initMdosHubList() {
        var el = document.getElementById('mdos-hub-list');
        var veil = document.getElementById('mdos-hub-veil');
        var closeBtn = document.getElementById('mdos-hub-close');
        var inp = document.getElementById('mdos-hub-search');
        var body = document.getElementById('mdos-hub-body');
        if (veil) veil.addEventListener('click', closeMdosHubList);
        if (closeBtn) closeBtn.addEventListener('click', closeMdosHubList);
        if (inp) inp.addEventListener('input', paintMdosHubList);
        if (body) {
          body.addEventListener('click', function (e) {
            var pinBtn = e.target && e.target.closest ? e.target.closest('[data-mdos-pin]') : null;
            if (!pinBtn || pinBtn.disabled) return;
            startPinToDash(pinBtn.getAttribute('data-mdos-pin') || '');
          });
        }
        if (el) {
          el.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeMdosHubList();
          });
        }
      })();

      var pinPayCode = '';
      function openPinPayModal() {
        var el = document.getElementById('espace-modal-pinpay');
        if (!el) return;
        el.classList.add('is-open');
        el.setAttribute('aria-hidden', 'false');
      }
      function closePinPayModal() {
        var el = document.getElementById('espace-modal-pinpay');
        if (!el) return;
        el.classList.remove('is-open');
        el.setAttribute('aria-hidden', 'true');
      }
      function waLink(text) {
        return 'https://wa.me/12063363620?text=' + encodeURIComponent(text);
      }
      function pinPayHtmlWarn(code) {
        return '<h2 id="esp-pinpay-title" class="esp-dos-title">Vérification du paiement</h2>'
          + '<p class="esp-dos-code">' + esc(code) + '</p>'
          + '<p class="esp-dos-warn">Assurez-vous que ce dossier a réglé son paiement, sinon l’ajout sera complètement annulé.</p>'
          + '<div class="esp-dos-actions">'
          + '<button type="button" class="esp-dos-btn esp-dos-btn--ghost" data-pinpay-close="1">Annuler</button>'
          + '<button type="button" class="esp-dos-btn esp-dos-btn--primary" id="esp-pinpay-go">Continuer</button>'
          + '</div>';
      }
      function pinPayHtmlLoad() {
        return '<div class="pinpay-load"><div class="pinpay-spin" aria-hidden="true"></div>'
          + '<p>Vérification du paiement en cours…</p></div>';
      }
      function pinPayHtmlOk() {
        return '<h2 id="esp-pinpay-title" class="esp-dos-title">Succès</h2>'
          + '<p class="pinpay-ok">Ajout du dossier au tableau de bord avec succès.</p>'
          + '<div class="esp-dos-actions"><button type="button" class="esp-dos-btn esp-dos-btn--primary" id="esp-pinpay-home">OK</button></div>';
      }
      function pinPayHtmlErr(code) {
        var c = String(code || '').toUpperCase();
        var claim = 'Bonjour équipe Paisible Fly, je viens de réclamer le paiement déjà fait pour mon dossier ' + c + '. Je vous prie de vérifier dans votre base pour enfin régler mon problème car mon dossier refuse de s\'ajouter dans mon espace.';
        var pay = 'Bonjour Agence Paisible Fly, je viens auprès de vous pour mon dossier ' + c + '. J\'aimerais payer le dossier pour enfin continuer à suivre mon dossier en temps réel.';
        return '<h2 id="esp-pinpay-title" class="esp-dos-title">Paiement non validé</h2>'
          + '<p class="esp-dos-code">' + esc(c) + '</p>'
          + '<p class="pinpay-err">Désolé, après l’analyse nous affirmons que ce dossier n’a pas réglé ses frais. Veuillez consulter l’équipe Paisible Fly ou demander un paiement de votre dossier.</p>'
          + '<div class="pinpay-wa">'
          + '<a class="wa-claim" target="_blank" rel="noopener" href="' + waLink(claim) + '">Réclamation</a>'
          + '<a class="wa-pay" target="_blank" rel="noopener" href="' + waLink(pay) + '">Demande de paiement</a>'
          + '</div>';
      }
      function startPinToDash(code) {
        pinPayCode = String(code || '').toUpperCase();
        if (!pinPayCode) return;
        var body = document.getElementById('esp-pinpay-body');
        if (body) body.innerHTML = pinPayHtmlWarn(pinPayCode);
        closeDosModal('dossier');
        openPinPayModal();
        var go = document.getElementById('esp-pinpay-go');
        if (go) go.addEventListener('click', runPinPayCheck);
      }
      function runPinPayCheck() {
        var code = pinPayCode;
        var body = document.getElementById('esp-pinpay-body');
        if (body) body.innerHTML = pinPayHtmlLoad();
        var started = Date.now();
        api({ action: 'dossier_pin_dashboard', code: code }).then(function (res) {
          var wait = Math.max(0, 5000 - (Date.now() - started));
          setTimeout(function () {
            if (!body) return;
            if (res && res.success) {
              if (Array.isArray(res.dossiers)) histRows = res.dossiers;
              renderHist();
              body.innerHTML = pinPayHtmlOk();
              var home = document.getElementById('esp-pinpay-home');
              if (home) {
                home.addEventListener('click', function () {
                  closePinPayModal();
                  openDashPanel('home');
                });
              }
              return;
            }
            body.innerHTML = pinPayHtmlErr((res && res.dossier) || code);
          }, wait);
        }).catch(function () {
          var wait = Math.max(0, 5000 - (Date.now() - started));
          setTimeout(function () {
            if (body) body.innerHTML = pinPayHtmlErr(code);
          }, wait);
        });
      }
      document.addEventListener('click', function (e) {
        var t = e.target && e.target.closest ? e.target.closest('[data-pinpay-close]') : null;
        if (t) {
          e.preventDefault();
          closePinPayModal();
        }
      });

      function openLinkBox(kind) {
        var box = document.getElementById('add-link-box');
        var label = document.getElementById('add-link-label');
        var inp = document.getElementById('add-dossier-code');
        var msg = document.getElementById('add-link-msg');
        var payBlock = document.getElementById('add-link-pay-block');
        var payTxt = document.getElementById('add-link-pay-text');
        var payAlertMsg = document.getElementById('add-link-pay-alert-msg');
        if (payBlock) payBlock.classList.remove('is-on');
        if (payBlock) payBlock.hidden = true;
        if (payTxt) payTxt.textContent = '';
        if (payAlertMsg) { payAlertMsg.textContent = ''; payAlertMsg.classList.remove('err'); }
        if (!box || !inp) return;
        box.classList.add('is-on');
        box.setAttribute('data-link-kind', kind);
        inp.value = '';
        if (kind === 'visa') {
          if (label) label.textContent = 'Numéro de dossier visa';
          inp.placeholder = 'V-XXX-XXX';
          inp.maxLength = 11;
          if (msg) { msg.textContent = 'Format : V-123-456'; msg.className = 'add-link-msg'; }
        } else if (kind === 'passeport') {
          if (label) label.textContent = 'Numéro de dossier passeport';
          inp.placeholder = 'PS-XXX-XXX / PP-XXX-XXX / PB-XXX-XXX';
          inp.maxLength = 12;
          if (msg) { msg.textContent = 'Formats : PS-123-456, PP-123-456 ou PB-123-456'; msg.className = 'add-link-msg'; }
        } else if (kind === 'nif') {
          if (label) label.textContent = 'Numéro de dossier NIF';
          inp.placeholder = 'N-XXX-XXX';
          inp.maxLength = 11;
          if (msg) { msg.textContent = 'Format : N-123-456'; msg.className = 'add-link-msg'; }
        } else {
          box.classList.remove('is-on');
          return;
        }
        try { inp.focus(); } catch (err) {}
        pfHeight();
      }

      function formatDossierInput(el, kind) {
        var raw = String(el.value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
        if (kind === 'visa') {
          if (raw.charAt(0) !== 'V') raw = 'V' + raw.replace(/^V/, '');
          var d = raw.replace(/\D/g, '').slice(0, 6);
          var o = 'V';
          if (d.length) o += '-' + d.slice(0, 3);
          if (d.length > 3) o += '-' + d.slice(3, 6);
          el.value = o;
          return;
        }
        if (kind === 'nif') {
          if (raw.charAt(0) !== 'N') raw = 'N' + raw.replace(/^N/, '');
          var dn = raw.replace(/\D/g, '').slice(0, 6);
          var on = 'N';
          if (dn.length) on += '-' + dn.slice(0, 3);
          if (dn.length > 3) on += '-' + dn.slice(3, 6);
          el.value = on;
          return;
        }
        /* passeport */
        var pref = 'PS';
        if (/^(PB|PP|PS)/.test(raw)) pref = raw.slice(0, 2);
        var dp = raw.replace(/\D/g, '').slice(0, 6);
        var op = pref;
        if (dp.length) op += '-' + dp.slice(0, 3);
        if (dp.length > 3) op += '-' + dp.slice(3, 6);
        el.value = op;
      }

      document.getElementById('add-dossier-code').addEventListener('input', function () {
        var kind = document.getElementById('add-link-box').getAttribute('data-link-kind') || 'visa';
        formatDossierInput(this, kind);
      });
      var payBlockPending = { kind: '', code: '' };

      function hidePayBlock() {
        var payBlock = document.getElementById('add-link-pay-block');
        var payAlertMsg = document.getElementById('add-link-pay-alert-msg');
        if (payBlock) { payBlock.classList.remove('is-on'); payBlock.hidden = true; }
        if (payAlertMsg) { payAlertMsg.textContent = ''; payAlertMsg.classList.remove('err'); }
        payBlockPending = { kind: '', code: '' };
      }

      function showPayBlock(kind, code, message) {
        var payBlock = document.getElementById('add-link-pay-block');
        var payTxt = document.getElementById('add-link-pay-text');
        var payAlertMsg = document.getElementById('add-link-pay-alert-msg');
        payBlockPending = { kind: kind || '', code: code || '' };
        if (payTxt) payTxt.textContent = message || '';
        if (payAlertMsg) { payAlertMsg.textContent = ''; payAlertMsg.classList.remove('err'); }
        if (payBlock) { payBlock.hidden = false; payBlock.classList.add('is-on'); }
        pfHeight();
      }

      document.getElementById('add-dossier-go').addEventListener('click', function () {
        var box = document.getElementById('add-link-box');
        var kind = box.getAttribute('data-link-kind') || 'visa';
        var inp = document.getElementById('add-dossier-code');
        var msg = document.getElementById('add-link-msg');
        var okBox = document.getElementById('add-link-success');
        var okTxt = document.getElementById('add-link-success-text');
        var btn = document.getElementById('add-dossier-go');
        var code = inp ? inp.value.trim().toUpperCase() : '';
        hidePayBlock();
        if (okBox) okBox.classList.remove('is-on');
        if (kind === 'visa' && !/^V-\d{3}-\d{3}$/.test(code)) {
          if (msg) { msg.textContent = 'Format invalide. Exemple : V-123-456'; msg.className = 'add-link-msg err'; }
          return;
        }
        if (kind === 'passeport' && !/^(PS|PP|PB)-\d{3}-\d{3}$/.test(code)) {
          if (msg) { msg.textContent = 'Format invalide. Exemple : PS-123-456, PP-123-456 ou PB-123-456'; msg.className = 'add-link-msg err'; }
          return;
        }
        if (kind === 'nif' && !/^N-\d{3}-\d{3}$/.test(code)) {
          if (msg) { msg.textContent = 'Format invalide. Exemple : N-123-456'; msg.className = 'add-link-msg err'; }
          return;
        }
        if (btn && (btn.disabled || btn.classList.contains('is-loading'))) return;
        var prevHtml = btn ? btn.innerHTML : 'Ajouter';
        if (btn) {
          btn.disabled = true;
          btn.classList.add('is-loading');
          btn.innerHTML = '<span class="btn-spin" aria-hidden="true"></span> Ajout…';
        }
        if (msg) { msg.textContent = 'Vérification et ajout en cours…'; msg.className = 'add-link-msg'; }

        var started = Date.now();
        api({ action: 'dossier_link', kind: kind, code: code }).then(function (res) {
          var wait = Math.max(0, 2000 - (Date.now() - started));
          setTimeout(function () {
            if (btn) {
              btn.disabled = false;
              btn.classList.remove('is-loading');
              btn.innerHTML = prevHtml;
            }
            if (!res || !res.success) {
              var errTxt = (res && res.message) || 'Impossible d’ajouter ce dossier.';
              if (res && res.code === 'payment_blocked') {
                if (msg) { msg.textContent = ''; msg.className = 'add-link-msg'; }
                showPayBlock(kind, code, errTxt);
                if (okBox) okBox.classList.remove('is-on');
                return;
              }
              if (msg) { msg.textContent = errTxt; msg.className = 'add-link-msg err'; }
              if (okBox) okBox.classList.remove('is-on');
              try { showToast(errTxt.length > 120 ? 'Erreur de sécurité : e-mail du dossier différent du compte.' : errTxt); } catch (e) {}
              return;
            }
            hidePayBlock();
            var successMsg = (res.message && String(res.message)) || ('Dossier ' + code + ' ajouté avec succès.');
            if (msg) { msg.textContent = ''; msg.className = 'add-link-msg'; }
            if (okTxt) okTxt.textContent = successMsg;
            if (okBox) okBox.classList.add('is-on');
            try { showToast(successMsg); } catch (e) {}

            /* Affichage permanent immédiat — ne dépend pas d’un rechargement fragile */
            histFilter = 'all';
            document.querySelectorAll('.tabs button').forEach(function (b) {
              var on = (b.getAttribute('data-hist-filter') || '') === 'all';
              b.classList.toggle('is-on', on);
              b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            resetDashSearch(true);
            if (res.item) {
              res.item.on_dashboard = true;
              upsertHistItem(res.item);
            } else {
              upsertHistItem({ code: code, type: kind, label: 'Dossier', status: 'En cours', detail: '—', date: '—', nom: '—', on_dashboard: true });
            }
            renderHist();
            loadHist();
            if (kind === 'visa') loadVoyage();
            pfHeight();
          }, wait);
        }).catch(function () {
          var wait = Math.max(0, 2000 - (Date.now() - started));
          setTimeout(function () {
            if (btn) {
              btn.disabled = false;
              btn.classList.remove('is-loading');
              btn.innerHTML = prevHtml;
            }
            if (msg) { msg.textContent = 'Erreur réseau.'; msg.className = 'add-link-msg err'; }
          }, wait);
        });
      });

      (function initPayBlockAlert() {
        var alertBtn = document.getElementById('add-link-pay-alert');
        if (!alertBtn) return;
        alertBtn.addEventListener('click', function () {
          var kind = payBlockPending.kind;
          var code = payBlockPending.code;
          var payAlertMsg = document.getElementById('add-link-pay-alert-msg');
          if (!kind || !code) {
            if (payAlertMsg) { payAlertMsg.textContent = 'Indiquez d’abord le numéro de dossier.'; payAlertMsg.classList.add('err'); }
            return;
          }
          alertBtn.disabled = true;
          if (payAlertMsg) { payAlertMsg.textContent = 'Envoi de l’alerte…'; payAlertMsg.classList.remove('err'); }
          api({ action: 'dossier_payment_alert', kind: kind, code: code }).then(function (res) {
            alertBtn.disabled = false;
            if (!res || !res.success) {
              if (payAlertMsg) {
                payAlertMsg.textContent = (res && res.message) || 'Envoi impossible.';
                payAlertMsg.classList.add('err');
              }
              return;
            }
            if (payAlertMsg) {
              payAlertMsg.textContent = res.message || 'Alerte envoyée à l’équipe.';
              payAlertMsg.classList.remove('err');
            }
            try { showToast(res.message || 'Alerte envoyée.'); } catch (eT) {}
            pfHeight();
          }).catch(function () {
            alertBtn.disabled = false;
            if (payAlertMsg) {
              payAlertMsg.textContent = 'Réseau indisponible.';
              payAlertMsg.classList.add('err');
            }
          });
        });
      })();

      function bootThenDash(u) {
        document.getElementById('boot-load').classList.add('on');
        pfHeight();
        setTimeout(function () { openDash(u); }, 5000);
      }
      function setUser(u, afterOtp) {
        sessionUser = u;
        if (afterOtp) bootThenDash(u);
        else openDash(u);
      }
      document.querySelectorAll('[data-go]').forEach(function (a) {
        a.addEventListener('click', function (e) {
          e.preventDefault();
          show(a.getAttribute('data-go'));
        });
      });
      function bindForm(id, action, extra) {
        var form = document.getElementById(id);
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          var btn = form.querySelector('.btn');
          btn.disabled = true;
          var data = extra ? extra() : {};
          new FormData(form).forEach(function (v, k) { data[k] = v; });
          if (action === 'signup' || action === 'reset') {
            var pw = String(data.password || '');
            if (pw.length < 8 || !/[A-Z]/.test(pw) || !/[0-9]/.test(pw) || !/[^A-Za-z0-9]/.test(pw)) {
              msg(form, 'Le mot de passe doit avoir 8 caractères, une majuscule, un chiffre et un symbole (@, _, /, …).', true);
              btn.disabled = false;
              return;
            }
          }
          data.action = action;
          api(data).then(function (res) {
            if (!res || !res.success) {
              msg(form, (res && res.message) || 'Une erreur est survenue.', true);
              if (res && res.code === 'email_taken') {
                var taken = (data.email || '').toString();
                var go = form.querySelector('[data-go="login"]');
                if (go) go.focus();
                form.querySelector('[data-msg]').innerHTML =
                  'Cette adresse a déjà un compte. Veuillez <button type="button" class="link-btn" data-go-taken="1">vous connecter</button> ou changer votre e-mail.';
                var tbtn = form.querySelector('[data-go-taken]');
                if (tbtn) {
                  tbtn.addEventListener('click', function () {
                    var em = document.getElementById('li-email');
                    if (em) em.value = taken;
                    show('login', { keepEmail: true });
                    msg(document.getElementById('view-login'), 'Un compte existe déjà pour cet e-mail. Connectez-vous.', false);
                  });
                }
              }
              return;
            }
            if (res.csrf) CSRF = res.csrf;
            if (res.step === 'otp') {
              challengeId = res.challenge_id;
              if (res.email_masked) otpEmailMasked = res.email_masked;
              if (res.phone_masked) otpPhoneMasked = res.phone_masked;
              applyOtpChannel(res.otp_channel || 'email', res.email_masked || otpEmailMasked, res.phone_masked || otpPhoneMasked);
              paintAlsoWhatsapp(res);
              msg(document.getElementById('view-otp'), res.message, false);
              show('otp');
              document.querySelector('#otp-row input').focus();
              return;
            }
            if (res.step === 'done' && res.user) {
              setUser(res.user, true);
              return;
            }
            if (res.step === 'login') {
              msg(document.getElementById('view-login'), res.message, false);
              if (res.email) {
                var em = document.getElementById('li-email');
                if (em) em.value = res.email;
              }
              show('login', { keepEmail: !!res.email });
              return;
            }
            msg(form, res.message, false);
          }).catch(function () {
            msg(form, 'Réseau indisponible. Réessayez.', true);
          }).finally(function () {
            btn.disabled = false;
            pfHeight();
          });
        });
      }
      bindForm('view-signup', 'signup');
      bindForm('view-login', 'login');
      bindForm('view-forgot', 'forgot');
      bindForm('view-reset', 'reset');
      document.getElementById('view-otp').addEventListener('submit', function (e) {
        e.preventDefault();
        var code = '';
        document.querySelectorAll('#otp-row input').forEach(function (i) { code += i.value; });
        var form = document.getElementById('view-otp');
        if (!challengeId) {
          try {
            var qsC = new URLSearchParams(window.location.search);
            challengeId = qsC.get('cid') || qsC.get('challenge_id') || bootOtpChallenge || '';
          } catch (eCid) {}
        }
        if (!challengeId) {
          msg(form, 'Session de vérification expirée. Recommencez la connexion Google.', true);
          return;
        }
        api({ action: 'otp_verify', challenge_id: challengeId, code: code }).then(function (res) {
          if (!res || !res.success) { msg(form, (res && res.message) || 'Code invalide.', true); return; }
          if (res.csrf) CSRF = res.csrf;
          setUser(res.user, true);
        }).catch(function () { msg(form, 'Réseau indisponible.', true); });
      });
      document.getElementById('otp-resend').addEventListener('click', function (e) {
        e.preventDefault();
        api({ action: 'otp_resend', challenge_id: challengeId }).then(function (res) {
          var form = document.getElementById('view-otp');
          if (res.success) {
            challengeId = res.challenge_id;
            if (res.email_masked) otpEmailMasked = res.email_masked;
            if (res.phone_masked) otpPhoneMasked = res.phone_masked;
            if (res.otp_channel) applyOtpChannel(res.otp_channel, res.email_masked || otpEmailMasked, res.phone_masked || otpPhoneMasked);
            paintAlsoWhatsapp(res);
            msg(form, res.message, false);
          } else msg(form, res.message, true);
        });
      });
      (function otpSmsFallback() {
        var smsMiss = document.getElementById('otp-sms-miss');
        if (smsMiss) {
          smsMiss.addEventListener('click', function () {
            var fb = document.getElementById('otp-channel-fallback');
            var hint = document.getElementById('otp-channel-fallback-hint');
            if (hint) {
              hint.textContent = 'Code non reçu ? Choisissez SMS, WhatsApp ou e-mail'
                + (otpPhoneMasked ? (' (n° ' + otpPhoneMasked + ')') : '')
                + (otpEmailMasked ? (' — e-mail : ' + otpEmailMasked) : '') + '.';
            }
            if (fb) fb.hidden = false;
            pfHeight();
          });
        }
        function runFallback(action, btn, channel) {
          var form = document.getElementById('view-otp');
          if (btn) btn.disabled = true;
          api({ action: action, challenge_id: challengeId }).then(function (res) {
            if (btn) btn.disabled = false;
            if (!res || !res.success) {
              msg(form, (res && res.message) || 'Envoi impossible', true);
              return;
            }
            challengeId = res.challenge_id || challengeId;
            if (res.email_masked) otpEmailMasked = res.email_masked;
            if (res.phone_masked) otpPhoneMasked = res.phone_masked;
            applyOtpChannel(res.otp_channel || channel, res.email_masked || otpEmailMasked, res.phone_masked || otpPhoneMasked);
            paintAlsoWhatsapp(res);
            msg(form, res.message || 'Code envoyé.', false);
            pfHeight();
          }).catch(function () {
            if (btn) btn.disabled = false;
            msg(form, 'Réseau indisponible.', true);
          });
        }
        var sendSmsBtn = document.getElementById('otp-send-sms');
        if (sendSmsBtn) {
          sendSmsBtn.addEventListener('click', function () {
            runFallback('login_otp_fallback_sms', sendSmsBtn, 'sms');
          });
        }
        var sendWaBtn = document.getElementById('otp-send-whatsapp');
        if (sendWaBtn) {
          sendWaBtn.addEventListener('click', function () {
            runFallback('login_otp_fallback_whatsapp', sendWaBtn, 'whatsapp');
          });
        }
        var sendEmailBtn = document.getElementById('otp-send-email');
        if (sendEmailBtn) {
          sendEmailBtn.addEventListener('click', function () {
            runFallback('login_otp_fallback_email', sendEmailBtn, 'email');
          });
        }
      })();
      (function otpNav() {
        var inputs = [].slice.call(document.querySelectorAll('#otp-row input'));
        inputs.forEach(function (inp, idx) {
          inp.addEventListener('input', function () {
            inp.value = inp.value.replace(/\D/g, '').slice(0, 1);
            if (inp.value && inputs[idx + 1]) inputs[idx + 1].focus();
          });
          inp.addEventListener('keydown', function (ev) {
            if (ev.key === 'Backspace' && !inp.value && inputs[idx - 1]) inputs[idx - 1].focus();
          });
          inp.addEventListener('paste', function (ev) {
            var t = (ev.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6);
            if (!t) return;
            ev.preventDefault();
            t.split('').forEach(function (c, i) { if (inputs[i]) inputs[i].value = c; });
            inputs[Math.min(t.length, 5)].focus();
          });
        });
      })();
      function loadVoyage() {
        var box = document.getElementById('voy-list');
        if (!box) return;
        api({ action: 'voyage_mine' }).then(function (res) {
          var rows = (res && res.dossiers) || [];
          if (!rows.length) {
            box.innerHTML = '<p class="empty">Aucune réservation liée à cet e-mail. Utilisez « Réserver un vol » pour déposer un dossier.</p>';
            pfHeight();
            return;
          }
          box.innerHTML = rows.map(function (d) {
            var msgs = Array.isArray(d.messages) ? d.messages : [];
            var th = msgs.length
              ? msgs.map(function (m) {
                  return '<div class="voy-b ' + (m.from === 'admin' ? 'admin' : 'client') + '">' + String(m.text || '').replace(/</g, '&lt;') + '</div>';
                }).join('')
              : '<p class="empty" style="padding:8px">Pas encore de message.</p>';
            var reply = d.allow_reply
              ? '<div class="voy-send"><textarea data-voy-ta="' + d.code + '" placeholder="Votre réponse…"></textarea>'
                + '<button type="button" data-voy-send="' + d.code + '">Envoyer</button></div>'
              : '<p class="empty" style="padding:8px">L’agence n’a pas encore ouvert les réponses.</p>';
            return '<article class="voy-card" data-code="' + d.code + '"><h3>' + d.code
              + ' <span class="st">' + (d.status_label || d.status || '') + '</span></h3>'
              + '<p>' + (d.destination || '') + ' · ' + (d.type_visa || '') + '</p>'
              + '<div class="voy-th">' + th + '</div>' + reply + '</article>';
          }).join('');
          box.querySelectorAll('[data-voy-send]').forEach(function (btn) {
            btn.addEventListener('click', function () {
              var code = btn.getAttribute('data-voy-send');
              var ta = box.querySelector('[data-voy-ta="' + code + '"]');
              api({ action: 'voyage_reply', code: code, texte: ta ? ta.value : '' }).then(function (r) {
                if (!r || !r.success) { alert((r && r.message) || 'Envoi impossible'); return; }
                loadVoyage();
              });
            });
          });
          pfHeight();
        }).catch(function () {
          box.innerHTML = '<p class="empty">Impossible de charger les dossiers.</p>';
        });
      }
      document.getElementById('btn-logout').addEventListener('click', function () {
        runLogout();
      });

      document.querySelectorAll('.eye-set').forEach(function (btn) {
        btn.innerHTML = eyeSvg;
        btn.addEventListener('click', function () {
          var inp = document.getElementById(btn.getAttribute('data-eye-set'));
          if (!inp) return;
          inp.type = inp.type === 'password' ? 'text' : 'password';
        });
      });

      function toggleBtn(el) {
        if (!el) return;
        var on = !el.classList.contains('on');
        el.classList.toggle('on', on);
        el.setAttribute('aria-pressed', on ? 'true' : 'false');
        return on;
      }

      document.querySelectorAll('#pref-theme button').forEach(function (b) {
        b.addEventListener('click', function () {
          applyDark(b.getAttribute('data-theme') === 'dark');
        });
      });
      document.querySelectorAll('#pref-density button').forEach(function (b) {
        b.addEventListener('click', function () {
          document.querySelectorAll('#pref-density button').forEach(function (x) { x.classList.remove('is-on'); });
          b.classList.add('is-on');
          try { localStorage.setItem('pf_dash_density', b.getAttribute('data-density') || 'comfortable'); } catch (e) {}
        });
      });
      try {
        var dens = localStorage.getItem('pf_dash_density');
        if (dens) {
          document.querySelectorAll('#pref-density button').forEach(function (b) {
            b.classList.toggle('is-on', b.getAttribute('data-density') === dens);
          });
        }
      } catch (eDens) {}

      ['tog-mail', 'tog-rdv', 'tog-sys'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('click', function () { toggleBtn(el); });
      });

      var btnSaveProfile = document.getElementById('btn-save-profile');
      if (btnSaveProfile) {
        btnSaveProfile.addEventListener('click', function () {
          var nom = (document.getElementById('set-nom') || {}).value || '';
          api({ action: 'profile_update', nom: nom }).then(function (res) {
            if (!res || !res.success) {
              showToast((res && res.message) || 'Enregistrement impossible');
              return;
            }
            if (res.user) {
              sessionUser = res.user;
              fillDash(res.user);
            }
            showToast(res.message || 'Profil mis à jour');
          }).catch(function () { showToast('Réseau indisponible'); });
        });
      }
      var btnSavePw = document.getElementById('btn-save-pw');
      if (btnSavePw) {
        btnSavePw.addEventListener('click', function () {
          var msg = document.getElementById('pw-msg');
          api({
            action: 'password_change',
            password_current: (document.getElementById('pw-cur') || {}).value || '',
            password: (document.getElementById('pw-new') || {}).value || '',
            password2: (document.getElementById('pw-new2') || {}).value || ''
          }).then(function (res) {
            if (!res || !res.success) {
              if (msg) { msg.textContent = (res && res.message) || 'Échec'; msg.classList.add('err'); }
              return;
            }
            if (msg) { msg.textContent = res.message || 'OK'; msg.classList.remove('err'); }
            ['pw-cur', 'pw-new', 'pw-new2'].forEach(function (id) {
              var i = document.getElementById(id); if (i) i.value = '';
            });
            showToast('Mot de passe mis à jour');
          }).catch(function () {
            if (msg) { msg.textContent = 'Réseau indisponible'; msg.classList.add('err'); }
          });
        });
      }
      var btnInvite = document.getElementById('btn-invite');
      if (btnInvite) {
        btnInvite.addEventListener('click', function () {
          var mail = ((document.getElementById('invite-mail') || {}).value || '').trim();
          if (!mail) { showToast('Indiquez une adresse e-mail'); return; }
          showToast('Invitation envoyée (simulation)');
          document.getElementById('invite-mail').value = '';
        });
      }
      /* —— À propos / Export / Suppression —— */
      function openEspUiModal(which) {
        var el = document.getElementById(which === 'delete' ? 'espace-modal-delete' : 'espace-modal-about');
        if (!el) return;
        el.classList.add('is-open');
        el.setAttribute('aria-hidden', 'false');
      }
      function closeEspUiModal(which) {
        var id = which === 'delete' ? 'espace-modal-delete' : 'espace-modal-about';
        var el = document.getElementById(id);
        if (!el) return;
        el.classList.remove('is-open');
        el.setAttribute('aria-hidden', 'true');
        if (which === 'delete') resetDeleteModal();
      }
      function resetDeleteModal() {
        deleteChallengeId = '';
        deleteAuthMode = 'password';
        deleteHasPhone = false;
        deleteChannel = 'email';
        deleteEmailMasked = '';
        deletePhoneMasked = '';
        ['esp-del-step1', 'esp-del-step2-otp'].forEach(function (id) {
          var s = document.getElementById(id);
          if (s) s.classList.toggle('is-on', id === 'esp-del-step1');
        });
        var c = document.getElementById('esp-del-consent');
        if (c) c.checked = false;
        var cont = document.getElementById('esp-del-continue');
        if (cont) cont.disabled = true;
        ['esp-del-err1', 'esp-del-err3'].forEach(function (id) {
          var e = document.getElementById(id); if (e) e.textContent = '';
        });
        var otpWrap = document.getElementById('esp-del-otp-wrap');
        if (otpWrap) otpWrap.hidden = true;
        var miss = document.getElementById('esp-del-sms-miss-wrap');
        if (miss) miss.hidden = true;
        var fb = document.getElementById('esp-del-channel-fallback');
        if (fb) fb.hidden = true;
        var dest = document.getElementById('esp-del-dest-hint');
        if (dest) { dest.hidden = true; dest.textContent = ''; }
        document.querySelectorAll('#esp-del-otp-row input').forEach(function (inp) { inp.value = ''; });
      }
      function setDeleteErr(id, text) {
        var e = document.getElementById(id);
        if (e) e.textContent = text || '';
      }
      function applyDeleteChannelHints() {
        var chHint = document.getElementById('esp-del-channel-hint');
        var dest = document.getElementById('esp-del-dest-hint');
        if (deleteAuthMode === 'google') {
          if (chHint) chHint.textContent = 'Compte Google : un code à 4 chiffres sera envoyé par e-mail.';
          if (dest) {
            dest.hidden = !deleteEmailMasked;
            dest.textContent = deleteEmailMasked ? ('E-mail : ' + deleteEmailMasked) : '';
          }
        } else if (deleteHasPhone) {
          if (chHint) chHint.textContent = 'Un code à 4 chiffres sera envoyé par SMS au numéro enregistré.';
          if (dest) {
            dest.hidden = !deletePhoneMasked;
            dest.textContent = deletePhoneMasked ? ('Téléphone : ' + deletePhoneMasked) : '';
          }
        } else {
          if (chHint) chHint.textContent = 'Un code à 4 chiffres sera envoyé par e-mail pour confirmer la suppression.';
          if (dest) {
            dest.hidden = !deleteEmailMasked;
            dest.textContent = deleteEmailMasked ? ('E-mail : ' + deleteEmailMasked) : '';
          }
        }
      }
      function onDeleteCodeSent(res) {
        deleteChallengeId = res.challenge_id || '';
        var ch = String(res.otp_channel || 'email').toLowerCase();
        if (ch === 'wa') ch = 'whatsapp';
        deleteChannel = (ch === 'sms' || ch === 'whatsapp') ? ch : 'email';
        if (res.email_masked) deleteEmailMasked = res.email_masked;
        if (res.phone_masked) deletePhoneMasked = res.phone_masked;
        var otpWrap = document.getElementById('esp-del-otp-wrap');
        if (otpWrap) otpWrap.hidden = false;
        var hint = document.getElementById('esp-del-otp-hint');
        if (hint) {
          if (deleteChannel === 'sms') {
            hint.textContent = 'Code SMS envoyé' + (deletePhoneMasked ? (' au ' + deletePhoneMasked) : '') + '. Saisissez les 4 chiffres.';
          } else if (deleteChannel === 'whatsapp') {
            hint.textContent = 'Code WhatsApp envoyé' + (deletePhoneMasked ? (' au ' + deletePhoneMasked) : '') + '. Saisissez les 4 chiffres.';
          } else {
            hint.textContent = 'Code envoyé' + (deleteEmailMasked ? (' à ' + deleteEmailMasked) : ' par e-mail') + '. Saisissez les 4 chiffres.';
          }
        }
        var miss = document.getElementById('esp-del-sms-miss-wrap');
        var fb = document.getElementById('esp-del-channel-fallback');
        if (miss) {
          miss.hidden = !(deleteAuthMode === 'password' && deleteHasPhone && deleteChannel === 'sms');
        }
        if (fb) fb.hidden = true;
        if (deleteChannel !== 'sms' && miss) miss.hidden = true;
        var toastMsg = res.message || 'Code envoyé';
        if (!res.message) {
          if (deleteChannel === 'sms') toastMsg = 'Code SMS envoyé';
          else if (deleteChannel === 'whatsapp') toastMsg = 'Code WhatsApp envoyé';
          else toastMsg = 'Code e-mail envoyé';
        }
        showToast(toastMsg);
      }
      function sendDeleteCode(isResend) {
        setDeleteErr('esp-del-err3', '');
        var btn = isResend ? document.getElementById('esp-del-resend') : null;
        if (btn) btn.disabled = true;
        var payload = { action: 'delete_send_code' };
        if (isResend && deleteAuthMode === 'password' && deleteHasPhone) {
          if (deleteChannel === 'email') payload = { action: 'delete_fallback_email' };
          else if (deleteChannel === 'whatsapp') payload = { action: 'delete_fallback_whatsapp' };
        }
        api(payload).then(function (res) {
          if (btn) btn.disabled = false;
          if (!res || !res.success) {
            setDeleteErr('esp-del-err3', (res && res.message) || 'Envoi du code impossible');
            return;
          }
          onDeleteCodeSent(res);
        }).catch(function () {
          if (btn) btn.disabled = false;
          setDeleteErr('esp-del-err3', 'Réseau indisponible');
        });
      }
      function collectClientPrefs() {
        var prefs = {};
        try {
          prefs.theme = localStorage.getItem('pf_dash_dark') === '1' ? 'dark' : 'light';
          prefs.density = localStorage.getItem('pf_dash_density') || 'comfortable';
        } catch (e) {}
        var lang = document.getElementById('pref-lang');
        var tz = document.getElementById('pref-tz');
        if (lang) prefs.lang = lang.value;
        if (tz) prefs.timezone = tz.value;
        ['tog-mail', 'tog-rdv', 'tog-sys'].forEach(function (id) {
          var el = document.getElementById(id);
          if (el) prefs[id] = el.classList.contains('on');
        });
        return prefs;
      }
      function downloadExportBlob(blob, filename) {
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = filename || 'paisiblefly-mes-donnees.json';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(url); a.remove(); }, 800);
      }

      var btnAbout = document.getElementById('btn-about');
      if (btnAbout) {
        btnAbout.addEventListener('click', function () { openEspUiModal('about'); });
      }
      document.querySelectorAll('[data-esp-ui-close]').forEach(function (el) {
        el.addEventListener('click', function () {
          closeEspUiModal(el.getAttribute('data-esp-ui-close') || 'about');
        });
      });
      document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape') return;
        if (document.getElementById('espace-modal-about') && document.getElementById('espace-modal-about').classList.contains('is-open')) {
          closeEspUiModal('about');
        }
        if (document.getElementById('espace-modal-delete') && document.getElementById('espace-modal-delete').classList.contains('is-open')) {
          closeEspUiModal('delete');
        }
      });

      var btnExport = document.getElementById('btn-export-data');
      if (btnExport) {
        btnExport.addEventListener('click', function () {
          btnExport.disabled = true;
          fetch('/api/espace-auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({
              action: 'export_data',
              csrf: CSRF,
              preferences: collectClientPrefs()
            })
          }).then(function (r) {
            var cd = r.headers.get('Content-Disposition') || '';
            var ct = (r.headers.get('Content-Type') || '').toLowerCase();
            if (r.ok && (cd.indexOf('attachment') !== -1 || ct.indexOf('application/json') !== -1)) {
              var fname = 'paisiblefly-mes-donnees.json';
              var m = /filename=\"?([^\";]+)\"?/i.exec(cd);
              if (m && m[1]) fname = m[1];
              return r.blob().then(function (blob) {
                /* Si erreur JSON compacte */
                if (blob.size < 400 && ct.indexOf('json') !== -1) {
                  return blob.text().then(function (t) {
                    try {
                      var j = JSON.parse(t);
                      if (j && j.success === false) {
                        showToast(j.message || 'Export impossible');
                        return;
                      }
                    } catch (e) {}
                    downloadExportBlob(new Blob([t], { type: 'application/json' }), fname);
                    showToast('Téléchargement de vos données lancé');
                  });
                }
                downloadExportBlob(blob, fname);
                showToast('Téléchargement de vos données lancé');
              });
            }
            return r.json().then(function (j) {
              showToast((j && j.message) || 'Export impossible');
            });
          }).catch(function () {
            showToast('Réseau indisponible');
          }).finally(function () {
            btnExport.disabled = false;
          });
        });
      }

      var btnDelete = document.getElementById('btn-delete-account');
      if (btnDelete) {
        btnDelete.addEventListener('click', function () {
          resetDeleteModal();
          openEspUiModal('delete');
        });
      }
      var delConsent = document.getElementById('esp-del-consent');
      var delContinue = document.getElementById('esp-del-continue');
      if (delConsent && delContinue) {
        delConsent.addEventListener('change', function () {
          delContinue.disabled = !delConsent.checked;
        });
        delContinue.addEventListener('click', function () {
          if (!delConsent.checked) return;
          setDeleteErr('esp-del-err1', '');
          delContinue.disabled = true;
          api({ action: 'delete_consent', accepted: true }).then(function (res) {
            delContinue.disabled = !delConsent.checked;
            if (!res || !res.success) {
              setDeleteErr('esp-del-err1', (res && res.message) || 'Impossible de continuer');
              return;
            }
            deleteAuthMode = res.auth_mode === 'google' ? 'google' : 'password';
            deleteHasPhone = !!res.has_telephone;
            deleteEmailMasked = res.email_masked || '';
            deletePhoneMasked = res.telephone_masked || '';
            deleteChannel = (res.preferred_channel === 'sms') ? 'sms' : 'email';
            document.getElementById('esp-del-step1').classList.remove('is-on');
            document.getElementById('esp-del-step2-otp').classList.add('is-on');
            applyDeleteChannelHints();
            sendDeleteCode(false);
          }).catch(function () {
            delContinue.disabled = !delConsent.checked;
            setDeleteErr('esp-del-err1', 'Réseau indisponible');
          });
        });
      }
      function showDeleteStep1() {
        ['esp-del-step1', 'esp-del-step2-otp'].forEach(function (id) {
          var s = document.getElementById(id);
          if (s) s.classList.toggle('is-on', id === 'esp-del-step1');
        });
      }
      var backOtp = document.getElementById('esp-del-back-otp');
      if (backOtp) backOtp.addEventListener('click', showDeleteStep1);

      function readDeleteOtp() {
        var digits = [];
        document.querySelectorAll('#esp-del-otp-row input').forEach(function (inp) {
          digits.push(String(inp.value || '').replace(/\D/g, '').charAt(0) || '');
        });
        return digits.join('');
      }
      document.querySelectorAll('#esp-del-otp-row input').forEach(function (inp, idx, list) {
        inp.addEventListener('input', function () {
          inp.value = String(inp.value || '').replace(/\D/g, '').slice(0, 1);
          if (inp.value && list[idx + 1]) list[idx + 1].focus();
        });
        inp.addEventListener('keydown', function (ev) {
          if (ev.key === 'Backspace' && !inp.value && list[idx - 1]) list[idx - 1].focus();
        });
      });

      var resendBtn = document.getElementById('esp-del-resend');
      if (resendBtn) resendBtn.addEventListener('click', function () { sendDeleteCode(true); });

      var smsMiss = document.getElementById('esp-del-sms-miss');
      if (smsMiss) {
        smsMiss.addEventListener('click', function () {
          var fb = document.getElementById('esp-del-channel-fallback');
          var hint = document.getElementById('esp-del-channel-fallback-hint');
          if (hint) {
            hint.textContent = 'SMS non reçu ? Choisissez WhatsApp ou e-mail'
              + (deleteEmailMasked ? (' (e-mail : ' + deleteEmailMasked + ')') : '') + '.';
          }
          if (fb) fb.hidden = false;
        });
      }
      var sendWaDel = document.getElementById('esp-del-send-whatsapp');
      if (sendWaDel) {
        sendWaDel.addEventListener('click', function () {
          setDeleteErr('esp-del-err3', '');
          sendWaDel.disabled = true;
          api({ action: 'delete_fallback_whatsapp' }).then(function (res) {
            sendWaDel.disabled = false;
            if (!res || !res.success) {
              setDeleteErr('esp-del-err3', (res && res.message) || 'Envoi WhatsApp impossible');
              return;
            }
            onDeleteCodeSent(res);
          }).catch(function () {
            sendWaDel.disabled = false;
            setDeleteErr('esp-del-err3', 'Réseau indisponible');
          });
        });
      }
      var sendEmailBtn = document.getElementById('esp-del-send-email');
      if (sendEmailBtn) {
        sendEmailBtn.addEventListener('click', function () {
          setDeleteErr('esp-del-err3', '');
          sendEmailBtn.disabled = true;
          api({ action: 'delete_fallback_email' }).then(function (res) {
            sendEmailBtn.disabled = false;
            if (!res || !res.success) {
              setDeleteErr('esp-del-err3', (res && res.message) || 'Envoi e-mail impossible');
              return;
            }
            onDeleteCodeSent(res);
          }).catch(function () {
            sendEmailBtn.disabled = false;
            setDeleteErr('esp-del-err3', 'Réseau indisponible');
          });
        });
      }

      var confirmOtp = document.getElementById('esp-del-confirm-otp');
      if (confirmOtp) {
        confirmOtp.addEventListener('click', function () {
          setDeleteErr('esp-del-err3', '');
          var code = readDeleteOtp();
          if (code.length !== 4) {
            setDeleteErr('esp-del-err3', 'Saisissez le code à 4 chiffres.');
            return;
          }
          confirmOtp.disabled = true;
          api({
            action: 'delete_confirm',
            otp: code,
            challenge_id: deleteChallengeId
          }).then(function (res) {
            confirmOtp.disabled = false;
            if (!res || !res.success) {
              setDeleteErr('esp-del-err3', (res && res.message) || 'Suppression impossible');
              return;
            }
            if (res.csrf) CSRF = res.csrf;
            sessionUser = null;
            closeEspUiModal('delete');
            window.location.href = res.redirect || '/utilisateurs.php?from=iframe&view=login&deleted=1';
          }).catch(function () {
            confirmOtp.disabled = false;
            setDeleteErr('esp-del-err3', 'Réseau indisponible');
          });
        });
      }

      if (flashDeleted) {
        try {
          show('login', { keepEmail: true });
        } catch (eFlashView) {}
        setTimeout(function () {
          showToast('Votre compte a été supprimé définitivement.');
        }, 200);
      }

      /* Sync theme buttons with current dark state on load */
      applyDark(document.body.classList.contains('is-dash-dark'));
      document.querySelectorAll('.nav [data-panel]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var id = btn.getAttribute('data-panel');
          document.querySelectorAll('.nav button').forEach(function (b) { b.classList.remove('is-on'); });
          btn.classList.add('is-on');
          document.querySelectorAll('.dpanel').forEach(function (p) {
            p.classList.toggle('on', p.getAttribute('data-dpanel') === id);
          });
          var top = document.getElementById('dash-top');
          var kpis = document.getElementById('dash-kpis');
          if (top) top.style.display = id === 'home' ? 'flex' : 'none';
          if (kpis) kpis.style.display = id === 'home' ? 'grid' : 'none';
          if (id === 'home') loadHist();
          if (id === 'dossiers') loadHist();
          if (id === 'create') { /* formulaire embarqué */ }
          if (id === 'voyage') loadVoyage();
          if (id === 'rdv' && typeof initEspRdv === 'function') initEspRdv();
          document.body.classList.toggle('rdv-bg-on', id === 'rdv' || id === 'nif' || id === 'home' || id === 'dossiers');
          var rdvVid = document.getElementById('esp-rdv-bgvid');
          if (rdvVid) {
            if (id === 'rdv' || id === 'nif' || id === 'home' || id === 'dossiers') {
              try { rdvVid.play(); } catch (e) {}
            } else {
              try { rdvVid.pause(); } catch (e2) {}
            }
          }
          if (id === 'nif' && typeof initEspNif === 'function') initEspNif();
          document.body.classList.remove('is-side-open');
          pfHeight();
        });
      });
      document.body.classList.add('rdv-bg-on');
      var rdvVidHome = document.getElementById('esp-rdv-bgvid');
      if (rdvVidHome) { try { rdvVidHome.play(); } catch (eHomeVid) {} }
      setParentAssistFab(true);

      /* ——— Calendrier RDV intégré (api/espace-rdv.php = même système que rendez-vous.php) ——— */
      var espRdvState = {
        ready: false,
        view: 'month',
        cursor: null,
        selectedDate: '',
        selectedSlot: '',
        holidays: {},
        weekStartMon: true
      };
      function espRdvYmd(d) {
        var y = d.getFullYear();
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + day;
      }
      function espRdvParseYmd(s) {
        var p = String(s || '').split('-');
        if (p.length !== 3) return null;
        return new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
      }
      function espRdvMonthLabel(d) {
        try {
          return d.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });
        } catch (e) {
          return (d.getMonth() + 1) + '/' + d.getFullYear();
        }
      }
      function espRdvFmtLong(ymd) {
        var d = espRdvParseYmd(ymd);
        if (!d) return ymd;
        try {
          return d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        } catch (e2) {
          return ymd;
        }
      }
      function espRdvParse(r) {
        return r.text().then(function (t) {
          try {
            return JSON.parse(t);
          } catch (e) {
            return { success: false, message: 'Réseau indisponible' };
          }
        });
      }
      function espRdvApi(body) {
        body = body || {};
        var act = String(body.action || '');
        if (act === 'slots' || act === 'meta') {
          var q = 'from=iframe&esp_rdv=1&action=' + encodeURIComponent(act);
          if (body.date) q += '&date=' + encodeURIComponent(body.date);
          return fetch('/utilisateurs.php?' + q, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            cache: 'no-store'
          }).then(espRdvParse);
        }
        var fd = new FormData();
        Object.keys(body).forEach(function (k) {
          if (body[k] == null) return;
          fd.set(k, String(body[k]));
        });
        fd.set('csrf', CSRF);
        fd.set('action', act || 'book');
        return fetch('/utilisateurs.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Accept': 'application/json' },
          body: fd
        }).then(espRdvParse);
      }
      function espRdvFillProfile() {
        var u = sessionUser || {};
        var n = document.getElementById('esp-rdv-nom');
        var e = document.getElementById('esp-rdv-email');
        var t = document.getElementById('esp-rdv-tel');
        if (n && !n.value) n.value = u.nom || '';
        if (e && !e.value) e.value = u.email || '';
        if (t && !t.value) t.value = u.telephone || '';
      }
      function espRdvShowPane(which) {
        var empty = document.getElementById('esp-rdv-side-empty');
        var form = document.getElementById('esp-rdv-side-form');
        var ok = document.getElementById('esp-rdv-side-ok');
        if (empty) empty.hidden = which !== 'empty';
        if (form) form.hidden = which !== 'form';
        if (ok) ok.hidden = which !== 'ok';
      }
      function espRdvSetErr(msg) {
        var el = document.getElementById('esp-rdv-err');
        if (!el) return;
        if (!msg) { el.hidden = true; el.textContent = ''; return; }
        el.hidden = false;
        el.textContent = msg;
      }
      function espRdvRenderDow() {
        var el = document.getElementById('esp-rdv-dow');
        if (!el) return;
        var labels = espRdvState.weekStartMon
          ? ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim']
          : ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam'];
        el.innerHTML = labels.map(function (l) { return '<span>' + l + '</span>'; }).join('');
      }
      function espRdvDayStatus(ymd) {
        var d = espRdvParseYmd(ymd);
        if (!d) return { closed: true, label: '' };
        var dow = d.getDay();
        if (dow === 0) return { closed: true, label: 'Fermé' };
        if (espRdvState.holidays[ymd]) return { closed: true, label: 'Férié' };
        var today = new Date();
        today.setHours(0, 0, 0, 0);
        var max = new Date(today.getTime());
        max.setDate(max.getDate() + 30);
        if (d < today) return { closed: true, label: '' };
        if (d > max) return { closed: true, label: '' };
        return { closed: false, label: 'Ouvert' };
      }
      function espRdvRenderCalendar() {
        var grid = document.getElementById('esp-rdv-grid');
        var label = document.getElementById('esp-rdv-month-label');
        if (!grid || !espRdvState.cursor) return;
        if (label) label.textContent = espRdvMonthLabel(espRdvState.cursor);
        espRdvRenderDow();
        var y = espRdvState.cursor.getFullYear();
        var m = espRdvState.cursor.getMonth();
        var cells = [];
        if (espRdvState.view === 'week') {
          var base = espRdvState.selectedDate ? espRdvParseYmd(espRdvState.selectedDate) : new Date(espRdvState.cursor.getTime());
          var dow = base.getDay();
          var mondayOffset = espRdvState.weekStartMon ? ((dow + 6) % 7) : dow;
          var start = new Date(base.getTime());
          start.setDate(base.getDate() - mondayOffset);
          for (var i = 0; i < 7; i++) {
            var d = new Date(start.getTime());
            d.setDate(start.getDate() + i);
            cells.push(d);
          }
        } else {
          var first = new Date(y, m, 1);
          var startPad = espRdvState.weekStartMon ? ((first.getDay() + 6) % 7) : first.getDay();
          var startD = new Date(y, m, 1 - startPad);
          for (var j = 0; j < 42; j++) {
            var dd = new Date(startD.getTime());
            dd.setDate(startD.getDate() + j);
            cells.push(dd);
          }
        }
        var todayYmd = espRdvYmd(new Date());
        grid.innerHTML = cells.map(function (d) {
          var ymd = espRdvYmd(d);
          var inMonth = d.getMonth() === m;
          var st = espRdvDayStatus(ymd);
          var cls = 'esp-rdv-cell';
          if (espRdvState.view === 'month' && !inMonth) cls += ' is-out';
          if (st.closed) cls += ' is-closed';
          if (ymd === todayYmd) cls += ' is-today';
          if (ymd === espRdvState.selectedDate) cls += ' is-sel';
          var chip = '';
          if (st.label && (espRdvState.view === 'week' || inMonth)) {
            chip = '<span class="esp-rdv-chip' + (st.closed ? ' is-closed-chip' : ' is-open') + '"><i></i>' + st.label + '</span>';
          }
          return '<button type="button" class="' + cls + '" data-ymd="' + ymd + '"'
            + (st.closed && ymd !== todayYmd && d < new Date() ? ' disabled' : '')
            + '><span class="esp-rdv-daynum">' + d.getDate() + '</span>' + chip + '</button>';
        }).join('');
        grid.querySelectorAll('[data-ymd]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            var ymd = btn.getAttribute('data-ymd');
            var st = espRdvDayStatus(ymd);
            if (st.closed && !btn.classList.contains('is-today')) {
              /* autoriser clic pour message fermé */
            }
            espRdvSelectDate(ymd);
          });
        });
      }
      function espRdvSelectDate(ymd) {
        espRdvState.selectedDate = ymd;
        espRdvState.selectedSlot = '';
        espRdvRenderCalendar();
        var st = espRdvDayStatus(ymd);
        var meta = document.getElementById('esp-rdv-meta-date');
        if (meta) meta.textContent = espRdvFmtLong(ymd);
        espRdvFillProfile();
        espRdvShowPane('form');
        espRdvSetErr('');
        var slotsEl = document.getElementById('esp-rdv-slots');
        if (!slotsEl) return;
        if (st.closed) {
          var why = espRdvState.holidays[ymd]
            ? ('Jour férié — ' + espRdvState.holidays[ymd])
            : (espRdvParseYmd(ymd) && espRdvParseYmd(ymd).getDay() === 0
              ? 'Dimanche : agence fermée'
              : 'Aucun créneau disponible ce jour');
          slotsEl.innerHTML = '<span class="esp-rdv-slot is-empty">' + why + '</span>';
          return;
        }
        slotsEl.innerHTML = '<span class="esp-rdv-slot is-empty">Chargement…</span>';
        espRdvApi({ action: 'slots', date: ymd }).then(function (res) {
          if (!res || !res.success) {
            slotsEl.innerHTML = '<span class="esp-rdv-slot is-empty">Impossible de charger les créneaux</span>';
            return;
          }
          var slots = res.slots || [];
          if (!slots.length) {
            slotsEl.innerHTML = '<span class="esp-rdv-slot is-empty">'
              + (res.holiday ? ('Férié — ' + res.holiday) : 'Plus de créneau ce jour')
              + '</span>';
            return;
          }
          slotsEl.innerHTML = slots.map(function (hm) {
            return '<button type="button" class="esp-rdv-slot" data-slot="' + hm + '">' + hm + '</button>';
          }).join('');
          slotsEl.querySelectorAll('[data-slot]').forEach(function (b) {
            b.addEventListener('click', function () {
              slotsEl.querySelectorAll('.esp-rdv-slot').forEach(function (x) { x.classList.remove('is-on'); });
              b.classList.add('is-on');
              espRdvState.selectedSlot = b.getAttribute('data-slot') || '';
              espRdvSetErr('');
            });
          });
        }).catch(function () {
          slotsEl.innerHTML = '<span class="esp-rdv-slot is-empty">Réseau indisponible</span>';
        });
        pfHeight();
      }
      function initEspRdv() {
        if (!document.getElementById('esp-rdv-grid')) return;
        if (!espRdvState.cursor) espRdvState.cursor = new Date();
        espRdvFillProfile();
        if (espRdvState.ready) {
          espRdvRenderCalendar();
          pfHeight();
          return;
        }
        espRdvState.ready = true;
        espRdvApi({ action: 'meta' }).then(function (res) {
          if (res && res.holidays && typeof res.holidays === 'object') {
            espRdvState.holidays = res.holidays;
          }
          if (res && res.user) {
            if (!sessionUser) sessionUser = {};
            if (!sessionUser.nom && res.user.nom) sessionUser.nom = res.user.nom;
            if (!sessionUser.email && res.user.email) sessionUser.email = res.user.email;
            if (!sessionUser.telephone && res.user.telephone) sessionUser.telephone = res.user.telephone;
          }
          espRdvFillProfile();
          espRdvRenderCalendar();
          pfHeight();
        }).catch(function () {
          espRdvRenderCalendar();
        });
        var prev = document.getElementById('esp-rdv-prev');
        var next = document.getElementById('esp-rdv-next');
        var todayBtn = document.getElementById('esp-rdv-today');
        if (prev) prev.onclick = function () {
          if (espRdvState.view === 'week') {
            espRdvState.cursor.setDate(espRdvState.cursor.getDate() - 7);
          } else {
            espRdvState.cursor = new Date(espRdvState.cursor.getFullYear(), espRdvState.cursor.getMonth() - 1, 1);
          }
          espRdvRenderCalendar();
        };
        if (next) next.onclick = function () {
          if (espRdvState.view === 'week') {
            espRdvState.cursor.setDate(espRdvState.cursor.getDate() + 7);
          } else {
            espRdvState.cursor = new Date(espRdvState.cursor.getFullYear(), espRdvState.cursor.getMonth() + 1, 1);
          }
          espRdvRenderCalendar();
        };
        if (todayBtn) todayBtn.onclick = function () {
          espRdvState.cursor = new Date();
          espRdvSelectDate(espRdvYmd(new Date()));
        };
        document.querySelectorAll('[data-rdv-view]').forEach(function (b) {
          b.addEventListener('click', function () {
            document.querySelectorAll('[data-rdv-view]').forEach(function (x) { x.classList.remove('is-on'); });
            b.classList.add('is-on');
            espRdvState.view = b.getAttribute('data-rdv-view') === 'week' ? 'week' : 'month';
            espRdvRenderCalendar();
          });
        });
        var objet = document.getElementById('esp-rdv-objet');
        if (objet) {
          objet.addEventListener('change', function () {
            var w = document.getElementById('esp-rdv-objet-autre-wrap');
            if (w) w.hidden = objet.value !== 'autre';
          });
        }
        var bookBtn = document.getElementById('esp-rdv-book');
        if (bookBtn) {
          bookBtn.addEventListener('click', function () {
            espRdvSetErr('');
            var objetVal = (document.getElementById('esp-rdv-objet') || {}).value || '';
            var autre = (document.getElementById('esp-rdv-objet-autre') || {}).value || '';
            if (!espRdvState.selectedDate || !espRdvState.selectedSlot) {
              espRdvSetErr('Choisissez une date et un créneau horaire.');
              return;
            }
            if (!objetVal || (objetVal === 'autre' && !String(autre).trim())) {
              espRdvSetErr('Indiquez l’objet du rendez-vous.');
              return;
            }
            bookBtn.disabled = true;
            bookBtn.innerHTML = 'Réservation…';
            espRdvApi({
              action: 'book',
              nom: (document.getElementById('esp-rdv-nom') || {}).value || '',
              email: (document.getElementById('esp-rdv-email') || {}).value || '',
              telephone: (document.getElementById('esp-rdv-tel') || {}).value || '',
              objet: objetVal,
              objet_autre: autre,
              date_rdv: espRdvState.selectedDate,
              heure_rdv: espRdvState.selectedSlot,
              message: (document.getElementById('esp-rdv-msg') || {}).value || '',
              dossier: (document.getElementById('esp-rdv-dossier') || {}).value || ''
            }).then(function (res) {
              bookBtn.disabled = false;
              bookBtn.innerHTML = '<i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Envoyer le rendez-vous';
              if (!res || !res.success) {
                espRdvSetErr((res && res.message) || 'Réservation impossible.');
                return;
              }
              var codeEl = document.getElementById('esp-rdv-ok-code');
              var msgEl = document.getElementById('esp-rdv-ok-msg');
              var pdf = document.getElementById('esp-rdv-pdf');
              if (codeEl) codeEl.textContent = res.code || '';
              if (msgEl) {
                msgEl.textContent = res.mail_warning
                  || res.message
                  || 'Un e-mail avec le PDF de confirmation (QR checking) vous a été envoyé.';
              }
              if (pdf) {
                pdf.href = res.pdf_url || ('https://paisiblefly.com/rdv-pdf.php?code=' + encodeURIComponent(res.code || '') + '&download=1');
              }
              var chk = document.getElementById('esp-rdv-check');
              if (chk) {
                chk.href = res.check_url || ('https://paisiblefly.com/checking?code=' + encodeURIComponent(res.code || ''));
              }
              espRdvShowPane('ok');
              try {
                var kpi = document.getElementById('kpi-rdv');
                if (kpi) {
                  var n = parseInt(kpi.textContent, 10) || 0;
                  kpi.textContent = String(n + 1);
                }
              } catch (eK) {}
              pfHeight();
            }).catch(function () {
              bookBtn.disabled = false;
              bookBtn.innerHTML = '<i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Envoyer le rendez-vous';
              espRdvSetErr('Réseau indisponible. Réessayez.');
            });
          });
        }
        var again = document.getElementById('esp-rdv-again');
        if (again) {
          again.addEventListener('click', function () {
            espRdvState.selectedDate = '';
            espRdvState.selectedSlot = '';
            espRdvShowPane('empty');
            espRdvRenderCalendar();
            pfHeight();
          });
        }
      }
      window.initEspRdv = initEspRdv;

      /* ——— Recherche NIF intégrée (api/espace-nif.php = même PfNifStore que recherche-nif.php) ——— */
      var espNifReady = false;
      function espNifFormatInput(el) {
        if (!el) return;
        var v = String(el.value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
        if (v.charAt(0) !== 'N') v = 'N' + v.replace(/^N*/, '');
        var digits = v.replace(/\D/g, '').slice(0, 6);
        var out = 'N';
        if (digits.length) out += '-' + digits.slice(0, 3);
        if (digits.length > 3) out += '-' + digits.slice(3, 6);
        el.value = out;
      }
      function espNifApi(body) {
        body = body || {};
        body.csrf = CSRF;
        return fetch('/api/espace-nif.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify(body)
        }).then(function (r) { return r.json(); });
      }
      function espNifResetUi() {
        var err = document.getElementById('esp-nif-err');
        var res = document.getElementById('esp-nif-result');
        var cas = document.getElementById('esp-nif-case');
        var pdf = document.getElementById('esp-nif-pdf');
        var load = document.getElementById('esp-nif-load');
        if (err) { err.hidden = true; err.textContent = ''; }
        if (res) res.hidden = true;
        if (cas) cas.hidden = true;
        if (pdf) { pdf.hidden = true; pdf.removeAttribute('href'); }
        if (load) { load.hidden = true; load.classList.remove('is-on'); }
      }
      function espNifSetLoading(on) {
        var btn = document.getElementById('esp-nif-go');
        var load = document.getElementById('esp-nif-load');
        if (btn) {
          btn.disabled = !!on;
          btn.classList.toggle('is-loading', !!on);
          btn.innerHTML = on
            ? '<span class="esp-nif-spin" aria-hidden="true"></span><span class="esp-nif-go-label">Recherche…</span>'
            : '<span class="esp-nif-go-label"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Rechercher</span>';
        }
        if (load) {
          load.hidden = !on;
          load.classList.toggle('is-on', !!on);
        }
      }
      function espNifShowErr(msg) {
        var err = document.getElementById('esp-nif-err');
        var res = document.getElementById('esp-nif-result');
        if (res) res.hidden = true;
        if (!err) return;
        err.hidden = !msg;
        err.textContent = msg || '';
        err.className = 'esp-nif-alert is-err';
      }
      function espNifRender(data) {
        espNifResetUi();
        if (!data || !data.found) {
          espNifShowErr((data && data.message) || 'Aucune demande trouvée.');
          pfHeight();
          return;
        }
        var res = document.getElementById('esp-nif-result');
        var codeEl = document.getElementById('esp-nif-res-code');
        var meta = document.getElementById('esp-nif-res-meta');
        var cas = document.getElementById('esp-nif-case');
        var val = document.getElementById('esp-nif-val');
        var pdf = document.getElementById('esp-nif-pdf');
        if (codeEl) codeEl.textContent = data.code || '—';
        var nifVal = String(data.nif_value || '').trim().toUpperCase();
        var ready = !!(data.nif_ready && nifVal);
        var rawLabel = String(data.status_label || data.status || '').trim();
        var low = rawLabel.toLowerCase();
        var badgeCls = 'esp-nif-badge is-wait';
        var badgeTxt = rawLabel || 'En attente';
        if (ready) {
          badgeCls = 'esp-nif-badge is-ok';
          badgeTxt = 'NIF disponible';
        } else if (data.is_en_cours || /en cours|traitement/.test(low)) {
          badgeCls = 'esp-nif-badge is-wait';
          badgeTxt = 'NIF en cours';
        } else if (/nouveau|pending|re[cç]u|enregistr/.test(low) || !rawLabel) {
          badgeCls = 'esp-nif-badge is-new';
          badgeTxt = rawLabel && !/^nouveau$/i.test(rawLabel) ? rawLabel : 'Demande enregistrée';
        }
        var nomLine = data.nom
          ? ('<strong>' + String(data.nom).replace(/</g, '&lt;') + '</strong>')
          : '';
        if (meta) {
          meta.innerHTML = nomLine
            + '<div><span class="' + badgeCls + '">' + String(badgeTxt).replace(/</g, '&lt;') + '</span></div>';
          if (!ready) {
            meta.innerHTML += '<p class="esp-nif-hint">Votre dossier est enregistré. Le numéro NIF (ex. D2389783V) s’affichera ici dès que l’administration l’aura publié.</p>';
          }
        }
        if (res) res.hidden = false;
        if (ready) {
          if (val) val.textContent = nifVal;
          if (cas) cas.hidden = false;
          if (pdf && data.has_notif_pdf && data.pdf_url) {
            pdf.href = data.pdf_url;
            pdf.hidden = false;
          }
        }
        pfHeight();
      }
      function initEspNif() {
        var form = document.getElementById('esp-nif-form');
        var input = document.getElementById('esp-nif-code');
        if (!form || !input) return;
        if (!espNifReady) {
          espNifReady = true;
          input.addEventListener('input', function () { espNifFormatInput(input); });
          form.addEventListener('submit', function (e) {
            e.preventDefault();
            espNifFormatInput(input);
            var code = String(input.value || '').trim().toUpperCase();
            if (!/^N-\d{3}-\d{3}$/.test(code)) {
              espNifShowErr('Format attendu : N-XXX-XXX (ex. N-242-434).');
              pfHeight();
              return;
            }
            espNifResetUi();
            espNifSetLoading(true);
            espNifApi({ action: 'lookup', code: code }).then(function (res) {
              espNifSetLoading(false);
              if (res && res.csrf) CSRF = res.csrf;
              if (!res || res.success === false) {
                espNifShowErr((res && res.message) || 'Recherche impossible.');
                pfHeight();
                return;
              }
              espNifRender(res);
            }).catch(function () {
              espNifSetLoading(false);
              espNifShowErr('Réseau indisponible. Réessayez.');
              pfHeight();
            });
          });
        }
        try { input.focus(); } catch (eF) {}
        pfHeight();
      }
      window.initEspNif = initEspNif;

      var dashSearch = document.getElementById('dash-search');
      if (dashSearch) {
        resetDashSearch(true);
        dashSearch.addEventListener('input', function () { renderHist(); });
      }
      var colisGo = document.getElementById('colis-go');
      if (colisGo) {
        colisGo.addEventListener('click', function () {
          var ref = (document.getElementById('colis-ref').value || '').trim();
          var steps = document.querySelectorAll('#colis-steps .step');
          if (!ref) {
            alert('Indiquez un numéro de suivi.');
            return;
          }
          steps.forEach(function (s, i) { s.classList.toggle('on', i < 2); });
        });
      }
      document.querySelectorAll('[data-go-site]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var slug = btn.getAttribute('data-go-site');
          document.body.classList.remove('is-side-open');
          if (window.parent && window.parent.showIframe) window.parent.showIframe(slug);
          else window.location.href = '/' + slug;
        });
      });
      document.querySelectorAll('.tabs button').forEach(function (btn) {
        btn.addEventListener('click', function () {
          document.querySelectorAll('.tabs button').forEach(function (b) {
            b.classList.remove('is-on');
            b.setAttribute('aria-selected', 'false');
          });
          btn.classList.add('is-on');
          btn.setAttribute('aria-selected', 'true');
          histFilter = btn.getAttribute('data-hist-filter') || 'all';
          renderHist();
        });
      });
      function startGoogleLogin(btn, url) {
        var dest = url || '/login_google.php';
        var overlay = document.getElementById('g-load');
        document.querySelectorAll('[data-google-login]').forEach(function (b) {
          try { b.disabled = true; } catch (e) {}
        });
        if (overlay) {
          overlay.hidden = false;
          overlay.classList.add('is-on');
          overlay.setAttribute('aria-busy', 'true');
        }
        setTimeout(function () {
          var topWin = window.top || window;
          try {
            topWin.location.assign(dest);
          } catch (e2) {
            window.location.assign(dest);
          }
        }, 2500);
      }

      document.querySelectorAll('[data-google-login]').forEach(function (btn) {
        btn.addEventListener('click', function (ev) {
          ev.preventDefault();
          ev.stopPropagation();
          startGoogleLogin(btn);
        });
      });

      document.querySelectorAll('[data-social]').forEach(function (btn) {
        btn.addEventListener('click', function (ev) {
          var prov = (btn.getAttribute('data-social') || '').toLowerCase();
          if (prov === 'google') {
            ev.preventDefault();
            startGoogleLogin(btn);
            return;
          }
          ev.preventDefault();
          api({ action: 'oauth_start', provider: btn.getAttribute('data-social') }).then(function (res) {
            var on = document.querySelector('.pane.is-on [data-msg]');
            if (res && res.url) {
              startGoogleLogin(btn, res.url);
              return;
            }
            if (on) { on.textContent = (res && res.message) || 'Bientôt disponible.'; on.classList.add('err'); }
          });
        });
      });
      try {
        var tok = sessionStorage.getItem('pfEspaceResetToken');
        var sv = sessionStorage.getItem('pfEspaceView');
        if (tok) {
          document.getElementById('reset-token').value = tok;
          sessionStorage.removeItem('pfEspaceResetToken');
          startView = 'reset';
        }
        if (sv === 'reset') { startView = 'reset'; sessionStorage.removeItem('pfEspaceView'); }
      } catch (e) {}
      try {
        var oerr = new URLSearchParams(window.location.search).get('oauth_err');
        if (oerr) {
          startView = 'login';
          setTimeout(function () {
            var on = document.querySelector('#view-login [data-msg]');
            if (on) { on.textContent = oerr; on.classList.add('err'); }
          }, 80);
        }
      } catch (e2) {}
      var fromOauth = false;
      try {
        fromOauth = new URLSearchParams(window.location.search).get('oauth') === '1';
      } catch (e3) {}
      /* Google OAuth → OTP e-mail avant session */
      try {
        var qsOtp = new URLSearchParams(window.location.search);
        if (bootOauthOtp || qsOtp.get('oauth_otp') === '1') {
          var cid = bootOtpChallenge || qsOtp.get('cid') || qsOtp.get('challenge_id') || '';
          if (cid) {
            challengeId = cid;
            applyOtpChannel('email', '', bootOtpPhone || otpPhoneMasked);
            startView = 'otp';
            fromOauth = false;
            setTimeout(function () {
              dispatchGoogleOtpSend();
            }, 80);
          }
        }
      } catch (eOtp) {}
      if (sessionUser) {
        setUser(sessionUser, false);
      } else if (startView === 'account' || fromOauth) {
        show('account', { fromOauth: true });
      } else {
        show(startView);
      }
      try { document.documentElement.classList.remove('pf-espace-booting'); } catch (eBootOff) {}
      if (!sessionUser) {
        try { document.documentElement.classList.remove('pf-espace-logged'); } catch (eUnlog) {}
      }
      (function dialPicker() {
        var btn = document.getElementById('dial-btn');
        var pop = document.getElementById('dial-pop');
        var list = document.getElementById('dial-list');
        var search = document.getElementById('dial-search');
        var hid = document.getElementById('su-dial');
        if (!btn || !pop || !list) return;
        function flagUrl(iso) {
          return 'https://flagcdn.com/w40/' + String(iso || 'cd').toLowerCase() + '.png';
        }
        function render(q) {
          q = (q || '').toLowerCase().trim();
          list.innerHTML = '';
          DIALS.forEach(function (c) {
            var hay = (c.name + ' ' + c.dial + ' ' + c.iso).toLowerCase();
            if (q && hay.indexOf(q) === -1) return;
            var b = document.createElement('button');
            b.type = 'button';
            b.setAttribute('role', 'option');
            b.setAttribute('data-iso', c.iso);
            if (hid.value === c.dial && (btn.getAttribute('data-iso') || 'CD') === c.iso) b.className = 'is-on';
            b.innerHTML = '<img src="' + flagUrl(c.iso) + '" width="22" height="15" alt="">'
              + '<span>' + c.name + '</span><span class="d">' + c.dial + '</span>';
            b.addEventListener('click', function () {
              hid.value = c.dial;
              btn.setAttribute('data-iso', c.iso);
              document.getElementById('dial-flag').innerHTML = '<img class="dial-flag" src="' + flagUrl(c.iso) + '" width="22" height="15" alt="">';
              document.getElementById('dial-code').textContent = c.dial;
              pop.classList.remove('open');
              btn.setAttribute('aria-expanded', 'false');
              pfHeight();
            });
            list.appendChild(b);
          });
        }
        btn.setAttribute('data-iso', 'CD');
        render('');
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          var on = pop.classList.toggle('open');
          btn.setAttribute('aria-expanded', on ? 'true' : 'false');
          if (on) { search.value = ''; render(''); search.focus(); }
          pfHeight();
        });
        search.addEventListener('input', function () { render(search.value); });
        document.addEventListener('click', function (e) {
          if (!pop.classList.contains('open')) return;
          if (pop.contains(e.target) || btn.contains(e.target)) return;
          pop.classList.remove('open');
          btn.setAttribute('aria-expanded', 'false');
        });
      })();
      window.addEventListener('load', function () {
        wipeFakeLogin();
        pfHeight();
        try {
          var v = document.getElementById('pf-auth-bg');
          if (v) {
            v.preload = 'metadata';
            var p = v.play();
            if (p && typeof p.catch === 'function') p.catch(function () {});
          }
        } catch (eVid) {}
      });
      /* Pas de pfHeight brut sur resize (boucle avec le parent) — debounce large */
      var pfResizeT = null;
      window.addEventListener('resize', function () {
        if (pfResizeT) clearTimeout(pfResizeT);
        pfResizeT = setTimeout(function () { pfHeight(); }, 300);
      });
      setTimeout(function () { wipeFakeLogin(); pfHeight(); }, 80);
      setTimeout(function () { wipeFakeLogin(); pfHeight(); }, 400);
      setTimeout(pfHeight, 900);
      setTimeout(function () {
        try {
          var v = document.getElementById('pf-auth-bg');
          if (v && v.paused) {
            v.preload = 'metadata';
            var p = v.play();
            if (p && typeof p.catch === 'function') p.catch(function () {});
          }
        } catch (e2) {}
      }, 1200);
    })();
  </script>
<?php require __DIR__ . '/includes/pf-visitors-snippet.php'; ?>
</body>
</html>
