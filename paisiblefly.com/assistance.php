<?php
/**
 * Chat Keyna Lundvall — Agent AI Paisible Fly
 * Ouvre en page autonome (nouvelle fenêtre) : /assistance.php
 * Optionnel iframe : /assistance.php?from=iframe
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');
$pfDirectCall = isset($_GET['direct_call']) && (string) $_GET['direct_call'] === '1';

$welcome = 'Bonjour, je suis Keyna Lundvall, votre assistante virtuelle pour l’agence Paisible Fly.';
$fallback = 'Je n’ai pas pu traiter votre demande. Un conseiller Paisible Fly peut vous aider.';
$ttsVoice = 'oa:nova';
$allowCallTransfer = true;
$agentReady = false;
try {
    require_once __DIR__ . '/includes/PfAgentAi.php';
    $st = PfAgentAi::publicStatus(null, 'pub');
    $w = trim((string) ($st['welcome_message'] ?? ''));
    if ($w !== '') {
        $welcome = $w;
    }
    $fb = trim((string) ($st['fallback_message'] ?? ''));
    if ($fb !== '') {
        $fallback = $fb;
    }
    $tv = trim((string) ($st['tts_voice'] ?? 'server-default'));
    if ($tv !== '') {
        $ttsVoice = $tv;
    }
    $allowCallTransfer = !empty($st['allow_call_transfer']);
    $agentReady = !empty($st['enabled']) && !empty($st['configured']);
} catch (Throwable $e) {
    /* défaut */
}

$agentName = 'Paisible Fly - Agency';
$logoUrl = 'https://paisiblefly.com/logo.jpg';
/* Icône d’onglet + aperçu de lien (pas la photo de profil de Keyna) */
$siteIconUrl = '/assets/images/keyna-paisiblefly.png';
$todayLabel = '';
try {
    $tz = new DateTimeZone('Africa/Kinshasa');
    $now = new DateTime('now', $tz);
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $todayLabel = $jours[(int) $now->format('w')] . ' ' . $now->format('j') . ' ' . $mois[(int) $now->format('n') - 1] . ' ' . $now->format('Y');
} catch (Throwable $e) {
    $todayLabel = date('d/m/Y');
}
$pfGateDone = isset($_COOKIE['pf_assist_seen']) && (string) $_COOKIE['pf_assist_seen'] === '1';
$sessProf = (isset($_SESSION['pf_keyna_profile']) && is_array($_SESSION['pf_keyna_profile']))
    ? $_SESSION['pf_keyna_profile'] : [];
if (!empty($sessProf['done']) || (trim((string) ($sessProf['email'] ?? '')) !== '' && trim((string) ($sessProf['nom'] ?? '')) !== '')) {
    $pfGateDone = true;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover, interactive-widget=resizes-content" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
  <title>Assistance — <?= htmlspecialchars($agentName, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="icon" type="image/png" href="<?= htmlspecialchars($siteIconUrl, ENT_QUOTES, 'UTF-8') ?>" />
  <link rel="apple-touch-icon" href="<?= htmlspecialchars($siteIconUrl, ENT_QUOTES, 'UTF-8') ?>" />
  <meta property="og:title" content="Assistance — <?= htmlspecialchars($agentName, ENT_QUOTES, 'UTF-8') ?>" />
  <meta property="og:description" content="Assistance Paisible Fly avec Keyna : chat et appel vocal." />
  <meta property="og:image" content="https://paisiblefly.com<?= htmlspecialchars($siteIconUrl, ENT_QUOTES, 'UTF-8') ?>" />
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:image" content="https://paisiblefly.com<?= htmlspecialchars($siteIconUrl, ENT_QUOTES, 'UTF-8') ?>" />
  <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <script defer src="/assets/js/pf-infobip-rtc.js?v=20260819k"></script>
  <script defer src="/assets/js/pf-keyna-realtime.js?v=20260821f"></script>
  <style>
    :root {
      --wa-green: #075e54;
      --wa-send: #00a884;
      --wa-in: #ffffff;
      --wa-out: #d9fdd3;
      --wa-tick: #53bdeb;
      --pf-app-height: 100dvh;
    }
    html { height: 100%; height: 100dvh; height: 100svh; }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html, body {
      height: 100%; min-height: 100%;
      font-family: "Segoe UI", "Helvetica Neue", Roboto, Arial, sans-serif;
      background: #0b1f18; color: #111b21;
      overscroll-behavior: none;
      overscroll-behavior-y: none;
    }
    body.in-iframe { background: transparent; }
    .pf-wa {
      position: relative; display: flex; flex-direction: column;
      height: 100%; min-height: 0; max-width: 520px; margin: 0 auto;
      overflow: hidden; background: #ece5dd;
      box-shadow: 0 18px 50px rgba(7, 94, 84, .28);
    }
    @media (min-width: 560px) {
      body:not(.in-iframe) { padding: 12px 0; }
      .pf-wa { border-radius: 18px; height: calc(100dvh - 24px); }
    }
    @media (max-width: 559px) {
      html, body {
        position: fixed; inset: 0; width: 100%;
        height: var(--pf-app-height, 100svh);
        min-height: 0; overflow: hidden;
        overscroll-behavior: none;
        touch-action: none;
        -webkit-text-size-adjust: 100%;
      }
      body:not(.in-iframe) { padding: 0; }
      .pf-wa {
        position: fixed; top: var(--pf-vv-top, 0px); left: 0; right: 0; bottom: auto;
        width: 100%; max-width: none;
        height: var(--pf-app-height, 100svh); min-height: 0; margin: 0;
        border-radius: 0; box-shadow: none;
        transform: translateZ(0);
      }
      html.pf-kb-open .pf-foot {
        padding-bottom: .28rem;
      }
      .pf-head {
        flex: 0 0 auto;
        padding-top: calc(.55rem + env(safe-area-inset-top));
        touch-action: manipulation;
      }
      .pf-thread {
        overscroll-behavior-y: contain;
        scrollbar-width: thin;
        touch-action: pan-y;
      }
      .pf-foot { flex: 0 0 auto; touch-action: manipulation; }
      .pf-composer, .pf-composer input { touch-action: manipulation; }
      .pf-composer input { font-size: 16px; }
      .pf-geo .blob { animation: none; }
    }
    .pf-geo { position: absolute; inset: 0; z-index: 0; pointer-events: none; overflow: hidden; }
    .pf-geo svg { width: 100%; height: 100%; display: block; }
    .pf-geo .blob { animation: pfBlob 8s ease-in-out infinite; }
    .pf-geo .b1 { fill: rgba(37, 211, 102, .16); }
    .pf-geo .b2 { fill: rgba(16, 185, 129, .12); animation-delay: -3s; }
    .pf-doodles {
      position: absolute; inset: 0; opacity: .11;
      background-image:
        radial-gradient(circle at 12% 18%, #075e54 1.2px, transparent 1.4px),
        radial-gradient(circle at 72% 28%, #128c7e 1px, transparent 1.2px),
        radial-gradient(circle at 38% 62%, #0b3d6e 1.1px, transparent 1.3px);
      background-size: 92px 92px, 110px 110px, 78px 78px;
    }
    @keyframes pfBlob {
      0%, 100% { transform: translate(0, 0) scale(1); }
      50% { transform: translate(-18px, 12px) scale(1.08); }
    }
    .pf-head {
      position: relative; z-index: 3;
      display: flex; align-items: center; gap: .55rem;
      padding: .55rem .7rem .55rem .75rem;
      background: linear-gradient(180deg, #0a6b5f 0%, #075e54 100%);
      color: #fff; min-height: 58px;
      box-shadow: 0 2px 10px rgba(0,0,0,.18);
    }
    .pf-icon-btn {
      border: 0; background: transparent; color: #fff; cursor: pointer;
      width: 2.15rem; height: 2.15rem; border-radius: 50%;
      display: inline-flex; align-items: center; justify-content: center;
      font-size: 1.05rem;
    }
    .pf-icon-btn:hover { background: rgba(255,255,255,.12); }
    .pf-avatar-wrap { position: relative; width: 40px; height: 40px; flex-shrink: 0; }
    .pf-avatar {
      width: 40px; height: 40px; border-radius: 50%; object-fit: cover;
      border: 2px solid rgba(255,255,255,.35); background: #fff;
    }
    .pf-head-id { flex: 1; min-width: 0; }
    .pf-head-id strong {
      display: inline-flex; align-items: center; gap: .35rem;
      font-size: .88rem; font-weight: 650;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%;
    }
    .pf-verified {
      display: inline-flex; align-items: center; justify-content: center;
      width: .95rem; height: .95rem; margin-left: .2rem; flex-shrink: 0;
      vertical-align: middle; line-height: 0;
    }
    .pf-verified svg { width: 100%; height: 100%; display: block; }
    .pf-catalog-ico { width: 1.15rem; height: 1.15rem; display: block; }
    .pf-head-id span { display: block; font-size: .72rem; font-weight: 500; opacity: .92; }
    .pf-head-actions { display: flex; align-items: center; gap: .1rem; }
    .pf-thread {
      position: relative; z-index: 2; flex: 1; min-height: 0;
      overflow-y: auto; -webkit-overflow-scrolling: touch;
      padding: .85rem 1.05rem 1.25rem;
      /* pas de contain:paint — peut masquer les boutons sous le fil */
    }
    .pf-date { display: flex; justify-content: center; margin: .15rem 0 .85rem; }
    .pf-date span {
      background: rgba(225, 245, 254, .92); color: #54656f;
      font-size: .72rem; font-weight: 600; padding: .28rem .7rem; border-radius: 8px;
    }
    .pf-row { display: flex; margin: .28rem .2rem; flex-direction: column; touch-action: pan-y; }
    .pf-row.in { align-items: flex-start; }
    .pf-row.out { align-items: flex-end; }
    .pf-bubble {
      max-width: 82%; padding: .42rem .55rem .22rem .65rem; border-radius: 8px;
      font-size: .92rem; line-height: 1.38; box-shadow: 0 1px 1.5px rgba(0,0,0,.08);
      user-select: none;
    }
    .pf-lang-flag {
      width: 1.15rem; height: .85rem; object-fit: cover; border-radius: 2px;
      box-shadow: 0 0 0 1px rgba(0,0,0,.08);
    }
    .pf-row.in .pf-bubble { background: var(--wa-in); border-top-left-radius: 0; }
    .pf-row.out .pf-bubble { background: var(--wa-out); border-top-right-radius: 0; }
    .pf-bubble p {
      white-space: pre-wrap;
      overflow-wrap: break-word;
      word-break: normal;
      word-spacing: normal;
      letter-spacing: normal;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    }
    .pf-bubble p img.pf-twemoji {
      width: 1.15em; height: 1.15em; vertical-align: -0.2em;
      display: inline; margin: 0 .04em;
    }
    .pf-bubble a {
      color: #027eb5; font-weight: 700; text-decoration: underline;
      word-break: break-word; cursor: pointer;
    }
    .pf-bubble a.pf-inline-link { text-decoration: underline; text-underline-offset: 2px; }
    .pf-bubble .pf-media {
      display: block; max-width: 100%; max-height: 280px; border-radius: 10px;
      margin: 0 0 .35rem; object-fit: contain; background: #ece5dd;
    }
    .pf-bubble .pf-filechip {
      display: inline-flex; align-items: center; gap: .4rem;
      padding: .35rem .55rem; border-radius: 8px; background: rgba(7,94,84,.08);
      font-size: .82rem; margin-bottom: .35rem; max-width: 100%;
    }
    .pf-dl {
      display: inline-flex; align-items: center; gap: .3rem;
      font-size: .72rem; font-weight: 700; color: #027eb5; margin: .15rem 0 .25rem;
      text-decoration: none;
    }
    .pf-attach-wrap { position: relative; }
    .pf-attach-menu {
      display: none; position: absolute; right: 0; bottom: calc(100% + .4rem);
      background: #fff; border-radius: 12px; box-shadow: 0 8px 24px rgba(0,0,0,.18);
      min-width: 10.5rem; overflow: hidden; z-index: 8;
    }
    .pf-attach-menu.is-on { display: block; }
    .pf-attach-menu button {
      display: flex; width: 100%; border: 0; background: #fff; text-align: left;
      padding: .7rem .85rem; cursor: pointer; font-weight: 700; font-size: .84rem; color: #111b21;
      align-items: center; gap: .55rem;
    }
    .pf-attach-menu button:hover { background: #f0f2f5; }
    .pf-attach-menu i { width: 1.1rem; text-align: center; color: #075e54; }
    .pf-audio-msg {
      display: flex; align-items: center; gap: .55rem; min-width: 200px; max-width: 260px;
      padding: .15rem 0 .25rem;
    }
    .pf-audio-msg .pf-audio-play {
      width: 2.1rem; height: 2.1rem; border: 0; border-radius: 50%;
      background: #00a884; color: #fff; cursor: pointer;
      display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
    }
    .pf-audio-msg .pf-audio-wave {
      flex: 1; height: 28px; display: flex; align-items: center; gap: 2px; min-width: 0;
    }
    .pf-audio-msg .pf-audio-wave i {
      width: 3px; border-radius: 2px; background: #667781; display: block;
      height: calc(8px + (var(--h, 40) * 0.2px));
    }
    .pf-audio-msg .pf-audio-dur { font-size: .72rem; color: #667781; flex-shrink: 0; }
    .pf-rec-bar {
      display: none; flex: 1; align-items: center; gap: .65rem;
      background: #fff; border-radius: 24px; padding: .45rem .85rem; min-height: 46px;
      box-shadow: 0 1px 3px rgba(0,0,0,.12); color: #111b21; font-weight: 650;
    }
    .pf-rec-bar.is-on { display: flex; }
    .pf-rec-bar .pf-rec-dot {
      width: 10px; height: 10px; border-radius: 50%; background: #dc2626;
      animation: pfPulse 1s ease infinite;
    }
    .pf-rec-bar .pf-rec-time { font-variant-numeric: tabular-nums; letter-spacing: .02em; }
    .pf-rec-bar .pf-rec-cancel {
      border: 0; background: #fee2e2; color: #b91c1c; cursor: pointer;
      width: 2.15rem; height: 2.15rem; border-radius: 50%; flex-shrink: 0;
      display: inline-flex; align-items: center; justify-content: center; font-size: .95rem;
    }
    .pf-rec-bar .pf-rec-cancel:active { transform: scale(.96); }
    .pf-composer.is-hidden { display: none; }
    .pf-mic.is-rec { background: #dc2626 !important; animation: pfPulse 1s ease infinite; }
    @keyframes pfPulse {
      0%, 100% { transform: scale(1); }
      50% { transform: scale(1.06); }
    }
    .pf-meta {
      display: flex; justify-content: flex-end; align-items: center; gap: .28rem;
      margin-top: .12rem; font-size: .65rem; color: #667781;
    }
    .pf-row.out .pf-meta i { color: var(--wa-tick); font-size: .72rem; }
    .pf-meta .pf-listen {
      border: 0; background: transparent; color: #00a884; cursor: pointer;
      padding: .1rem .2rem; margin-right: auto; font-size: .78rem; line-height: 1;
      border-radius: 999px; display: inline-flex; align-items: center; justify-content: center;
    }
    .pf-meta .pf-listen:hover { background: rgba(0,168,132,.12); }
    .pf-meta .pf-listen.is-playing { color: #075e54; animation: pfPulse 1s ease infinite; }
    body.pf-auto-read .pf-meta .pf-listen { display: none !important; }
    .pf-menu button.is-active { background: #e8f5e9; color: #075e54; font-weight: 700; }
    .pf-bubble .pf-emph {
      font-size: 1.12em; font-weight: 800; color: #0b3d6e; letter-spacing: .01em;
    }
    .pf-bubble .pf-emph-code {
      font-size: 1.18em; color: #075e54; font-variant-numeric: tabular-nums;
    }
    .pf-bubble p strong.pf-emph { display: inline; }
    /* Nom agent humain (même bulle blanche que Keyna) */
    .pf-who {
      font-size: .72rem; font-weight: 700; color: #53bdeb; margin: 0 0 .22rem; line-height: 1.2;
    }
    .pf-row.in .pf-bubble.is-human {
      background: var(--wa-in);
      border: 0;
      font-size: .92rem;
    }
    /* Citation type WhatsApp (swipe → répondre) */
    .pf-quote {
      display: block; border-left: 4px solid #53bdeb;
      background: rgba(11, 20, 26, .06);
      border-radius: 6px; padding: .35rem .5rem .32rem;
      margin: 0 0 .4rem; cursor: default;
    }
    .pf-row.out .pf-quote {
      background: rgba(0, 0, 0, .08);
      border-left-color: #06cf9c;
    }
    .pf-quote-name {
      font-size: .72rem; font-weight: 700; color: #53bdeb;
      margin-bottom: .12rem; line-height: 1.2;
    }
    .pf-row.out .pf-quote-name { color: #06cf9c; }
    .pf-quote-text {
      font-size: .78rem; line-height: 1.25; color: #667781;
      display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3;
      overflow: hidden; word-break: break-word; white-space: pre-wrap;
    }
    .pf-reply-bar {
      display: none; align-items: stretch; gap: .55rem;
      margin: 0 .85rem .35rem; padding: 0;
      background: transparent; border: 0; border-radius: 0;
      font-size: .78rem; color: #54656f; z-index: 4; position: relative;
    }
    .pf-reply-bar.is-on { display: flex; }
    .pf-reply-bar .pf-reply-preview {
      flex: 1; min-width: 0;
      border-left: 4px solid #53bdeb;
      background: #fff; border-radius: 8px;
      padding: .4rem .55rem; box-shadow: 0 1px 2px rgba(0,0,0,.06);
    }
    .pf-reply-bar .pf-reply-name {
      font-size: .72rem; font-weight: 700; color: #53bdeb; margin-bottom: .1rem;
    }
    .pf-reply-bar .pf-reply-txt {
      flex: none; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
      font-weight: 500; color: #667781; font-size: .78rem;
    }
    .pf-reply-bar button {
      border: 0; background: transparent; color: #667781; cursor: pointer; font-size: 1rem;
      align-self: center; padding: .35rem;
    }
    .pf-actions {
      display: flex; flex-wrap: wrap; gap: .45rem; margin-top: .55rem; margin-bottom: .25rem;
      max-width: 96%; position: relative; z-index: 4;
    }
    .pf-actions button, .pf-actions a {
      border: 0; cursor: pointer; text-decoration: none;
      background: #fff; color: #075e54; font-weight: 800; font-size: .82rem;
      padding: .55rem .95rem; border-radius: 999px;
      box-shadow: 0 2px 8px rgba(7,94,84,.18);
      display: inline-flex; align-items: center; gap: .35rem;
      min-height: 2.35rem;
    }
    .pf-actions button:hover, .pf-actions a:hover { background: #e7f8f0; }
    .pf-actions button.pf-action-primary {
      background: #075e54; color: #fff; box-shadow: 0 3px 10px rgba(7,94,84,.28);
    }
    .pf-actions button.pf-action-primary:hover { background: #0a7a6c; color: #fff; }
    .pf-typing {
      display: none; align-items: center; gap: .45rem;
      margin: .35rem 1.35rem .15rem 2.4rem; font-size: .78rem; color: #54656f; font-weight: 600;
    }
    .pf-typing.is-on { display: inline-flex; }
    .pf-typing .dots { display: inline-flex; gap: 3px; }
    .pf-typing .dots i {
      width: 6px; height: 6px; border-radius: 50%; background: #667781;
      animation: pfDot 1s infinite ease-in-out;
    }
    .pf-typing .dots i:nth-child(2) { animation-delay: .15s; }
    .pf-typing .dots i:nth-child(3) { animation-delay: .3s; }
    @keyframes pfDot {
      0%, 80%, 100% { transform: translateY(0); opacity: .4; }
      40% { transform: translateY(-4px); opacity: 1; }
    }
    .pf-foot {
      position: relative; z-index: 3;
      display: flex; align-items: flex-end; gap: .45rem;
      padding: .45rem .5rem calc(.5rem + env(safe-area-inset-bottom));
      background: transparent;
      flex-shrink: 0;
    }
    .pf-composer {
      flex: 1; display: flex; align-items: center; gap: .35rem;
      background: #fff; border-radius: 24px; padding: .28rem .55rem; min-height: 46px;
      box-shadow: 0 1px 3px rgba(0,0,0,.12);
    }
    .pf-composer input {
      flex: 1; border: 0; outline: none; background: transparent;
      font-size: .95rem; color: #111b21; min-width: 0; padding: .35rem 0;
    }
    .pf-composer input:disabled { opacity: .55; }
    .pf-ghost {
      border: 0; background: transparent; color: #54656f; cursor: pointer;
      width: 2rem; height: 2rem; border-radius: 50%;
      display: inline-flex; align-items: center; justify-content: center; font-size: 1.15rem;
    }
    .pf-mic {
      width: 48px; height: 48px; border: 0; border-radius: 50%;
      background: var(--wa-send); color: #fff; cursor: pointer;
      display: inline-flex; align-items: center; justify-content: center;
      font-size: 1.15rem; box-shadow: 0 4px 14px rgba(0, 168, 132, .4); flex-shrink: 0;
    }
    .pf-mic:disabled { opacity: .55; cursor: not-allowed; }
    .pf-emoji {
      display: none; position: absolute; left: .45rem; right: .45rem; bottom: 4.1rem;
      background: #fff; border-radius: 16px; padding: 0;
      box-shadow: 0 10px 28px rgba(15, 23, 42, .18); z-index: 5;
      overflow: hidden; height: 22rem; max-height: min(22rem, 58dvh);
    }
    .pf-emoji.is-on { display: block; }
    .pf-menu {
      display: none; position: absolute; top: 58px; right: 8px; z-index: 8;
      background: #fff; color: #111b21; border-radius: 10px; min-width: 210px;
      box-shadow: 0 10px 28px rgba(0,0,0,.18); overflow: hidden;
    }
    .pf-menu.is-on { display: block; }
    .pf-menu button {
      display: block; width: 100%; text-align: left; border: 0; background: #fff;
      padding: .75rem 1rem; font-size: .88rem; cursor: pointer; color: #111b21;
    }
    .pf-menu button:hover { background: #f5f6f6; }
    .pf-toast {
      position: absolute; left: 50%; bottom: 5.2rem; transform: translateX(-50%);
      background: #111b21; color: #fff; font-size: .78rem; font-weight: 600;
      padding: .45rem .85rem; border-radius: 8px; z-index: 9;
      opacity: 0; pointer-events: none; transition: opacity .2s; white-space: nowrap;
    }
    .pf-toast.is-on { opacity: .92; }
    .pf-file { display: none; }
    /* ——— Appel vocal Keyna ——— */
    .pf-call-ov {
      display: none; position: absolute; inset: 0; z-index: 40;
      flex-direction: column; align-items: center; justify-content: space-between;
      padding: 2.2rem 1.25rem calc(1.5rem + env(safe-area-inset-bottom));
      background: linear-gradient(165deg, #0b3d2e 0%, #075e54 42%, #0a1f1a 100%);
      color: #fff; text-align: center;
    }
    .pf-call-ov.is-on { display: flex; }
    .pf-call-ov .pf-call-peer { margin-top: 1.5rem; }
    .pf-call-ov .pf-call-av {
      width: 7.2rem; height: 7.2rem; border-radius: 50%; object-fit: cover;
      border: 3px solid rgba(255,255,255,.35);
      box-shadow: 0 12px 40px rgba(0,0,0,.35);
      margin: 0 auto 1rem;
    }
    .pf-call-ov .pf-call-name { font-size: 1.35rem; font-weight: 800; letter-spacing: .01em; }
    .pf-call-ov .pf-call-status {
      margin-top: .45rem; font-size: .92rem; font-weight: 600; opacity: .88;
      min-height: 1.4em;
    }
    .pf-call-ov .pf-call-timer { margin-top: .55rem; font-variant-numeric: tabular-nums; opacity: .7; font-size: .85rem; }
    .pf-call-ov .pf-call-wave {
      display: flex; gap: 4px; height: 28px; align-items: flex-end; justify-content: center;
      margin: 1.25rem 0 .5rem; opacity: 0; transition: opacity .2s;
    }
    .pf-call-ov.is-listening .pf-call-wave { opacity: 1; }
    .pf-call-ov .pf-call-wave i {
      width: 4px; border-radius: 2px; background: #25d366;
      animation: pfCallBar 1s ease-in-out infinite;
      height: calc(8px + var(--h, 40) * .2px);
    }
    .pf-call-ov .pf-call-wave i:nth-child(2) { animation-delay: .1s; }
    .pf-call-ov .pf-call-wave i:nth-child(3) { animation-delay: .2s; }
    .pf-call-ov .pf-call-wave i:nth-child(4) { animation-delay: .15s; }
    .pf-call-ov .pf-call-wave i:nth-child(5) { animation-delay: .05s; }
    @keyframes pfCallBar {
      0%, 100% { transform: scaleY(.45); opacity: .55; }
      50% { transform: scaleY(1); opacity: 1; }
    }
    .pf-call-ov .pf-call-hint {
      font-size: .78rem; opacity: .75; max-width: 18rem; margin: 0 auto; line-height: 1.35;
    }
    .pf-call-ov .pf-call-qos {
      display: inline-flex; align-items: center; gap: .4rem;
      margin: .75rem auto 0; padding: .28rem .7rem; border-radius: 999px;
      background: rgba(0,0,0,.28); font-size: .72rem; font-weight: 700;
      letter-spacing: .02em;
    }
    .pf-call-ov .pf-call-qos .dot {
      width: .55rem; height: .55rem; border-radius: 50%; background: #fbbf24;
      box-shadow: 0 0 0 3px rgba(251,191,36,.2);
    }
    .pf-call-ov .pf-call-qos.is-ok .dot { background: #22c55e; box-shadow: 0 0 0 3px rgba(34,197,94,.22); }
    .pf-call-ov .pf-call-qos.is-weak .dot { background: #f97316; box-shadow: 0 0 0 3px rgba(249,115,22,.22); }
    .pf-call-ov .pf-call-qos.is-bad .dot { background: #ef4444; box-shadow: 0 0 0 3px rgba(239,68,68,.22); }
    .pf-call-ov .pf-call-qos.is-wait .dot { animation: pfPulse 1.1s ease infinite; }
    .pf-call-ov .pf-call-dock {
      display: flex; gap: 1.1rem; align-items: flex-end; justify-content: center;
      width: 100%; padding-bottom: .35rem; flex-wrap: wrap;
    }
    .pf-call-ov .pf-call-act {
      display: flex; flex-direction: column; align-items: center; gap: .4rem;
      min-width: 4.4rem; font-size: .68rem; font-weight: 700; opacity: .95;
    }
    .pf-call-ov .pf-call-act[hidden] { display: none !important; }
    .pf-call-ov.is-on:not(.is-gate) #pf-call-start-wrap { display: none !important; }
    .pf-call-ov.is-gate .pf-call-act:not(#pf-call-start-wrap) { display: none !important; }
    .pf-call-ov.is-gate #pf-call-start-wrap { display: flex !important; }
    .pf-call-ov .pf-call-dock button {
      width: 3.55rem; height: 3.55rem; border: 0; border-radius: 50%; cursor: pointer;
      color: #fff; font-size: 1.12rem;
      display: inline-flex; align-items: center; justify-content: center;
      box-shadow: 0 8px 20px rgba(0,0,0,.28);
      -webkit-tap-highlight-color: transparent;
      touch-action: manipulation;
    }
    .pf-call-ov .pf-call-dock .mute { position: relative; z-index: 6; }
    .pf-call-ov .pf-call-dock .mute,
    .pf-call-ov .pf-call-dock .spk { background: rgba(255,255,255,.18); }
    .pf-call-ov .pf-call-dock .mute.is-on { background: #fbbf24; color: #111b21; }
    .pf-call-ov .pf-call-dock .spk.is-on { background: #38bdf8; color: #0f172a; }
    .pf-call-ov .pf-call-dock .hang { background: #ef4444; width: 4.15rem; height: 4.15rem; font-size: 1.35rem; position: relative; z-index: 6; }
    .pf-call-ov .pf-call-dock .start {
      background: #22c55e; width: 4.35rem; height: 4.35rem; font-size: 1.4rem;
      box-shadow: 0 0 0 8px rgba(34,197,94,.22);
      animation: pfPulse 1.2s ease infinite;
    }
    .pf-call-ov .pf-call-dock .ptt {
      background: #00a884; display: none;
    }
    .pf-call-ov.need-ptt .pf-call-dock .ptt-wrap { display: flex; }
    .pf-call-ov .pf-call-dock .ptt-wrap { display: none; }
    .pf-call-ov .pf-call-dock .ptt.is-rec { background: #dc2626; animation: pfPulse 1s ease infinite; }
    body.pf-gated .pf-head,
    body.pf-gated .pf-thread,
    body.pf-gated .pf-foot,
    body.pf-gated .pf-typing,
    body.pf-gated .pf-menu,
    body.pf-gated .pf-emoji,
    body.pf-gated .pf-reply-bar { visibility: hidden; pointer-events: none; }
    .pf-gate {
      position: absolute; inset: 0; z-index: 40;
      display: flex; flex-direction: column;
      background:
        radial-gradient(900px 420px at 12% -10%, rgba(56, 189, 248, .35), transparent 55%),
        radial-gradient(700px 380px at 110% 10%, rgba(16, 185, 129, .28), transparent 50%),
        linear-gradient(165deg, #04352f 0%, #075e54 42%, #0b3d6e 100%);
      color: #fff;
      overflow: hidden;
      animation: pfGateIn .55s ease both;
    }
    .pf-gate.is-out { animation: pfGateOut .42s ease forwards; pointer-events: none; }
    .pf-gate[hidden] { display: none !important; }
    .pf-gate-orb {
      position: absolute; border-radius: 50%; filter: blur(2px);
      opacity: .35; pointer-events: none;
      animation: pfGateFloat 9s ease-in-out infinite;
    }
    .pf-gate-orb.a { width: 160px; height: 160px; top: -40px; right: -30px; background: #38bdf8; }
    .pf-gate-orb.b { width: 220px; height: 220px; bottom: 8%; left: -80px; background: #34d399; animation-delay: -3s; }
    .pf-gate-orb.c { width: 90px; height: 90px; top: 38%; right: 12%; background: #fbbf24; animation-delay: -5s; opacity: .22; }
    .pf-gate-inner {
      position: relative; z-index: 1;
      flex: 1; display: flex; flex-direction: column;
      padding: calc(1.15rem + env(safe-area-inset-top)) 1.15rem .85rem;
      min-height: 0;
    }
    .pf-gate-brand {
      display: flex; align-items: center; gap: .7rem; margin-bottom: 1.1rem;
    }
    .pf-gate-brand img {
      width: 52px; height: 52px; border-radius: 16px; object-fit: cover;
      border: 2px solid rgba(255,255,255,.45);
      box-shadow: 0 10px 24px rgba(0,0,0,.22);
    }
    .pf-gate-brand strong { display: block; font-size: 1.05rem; font-weight: 900; letter-spacing: .01em; }
    .pf-gate-brand span { display: block; font-size: .78rem; opacity: .88; font-weight: 600; }
    .pf-gate-copy h1 {
      font-size: 1.55rem; line-height: 1.2; font-weight: 900; margin: 0 0 .4rem;
    }
    .pf-gate-copy p { margin: 0 0 1rem; font-size: .9rem; line-height: 1.45; opacity: .92; font-weight: 550; }
    .pf-gate-card {
      background: rgba(255,255,255,.96);
      color: #0f172a;
      border-radius: 1.25rem;
      padding: 1rem .95rem 1.05rem;
      box-shadow: 0 18px 40px rgba(2, 20, 18, .28);
      backdrop-filter: blur(10px);
      animation: pfGateCard .7s .12s ease both;
    }
    .pf-gate-field { margin-bottom: .75rem; }
    .pf-gate-field label {
      display: block; font-size: .72rem; font-weight: 800; color: #0f766e;
      letter-spacing: .04em; text-transform: uppercase; margin-bottom: .32rem;
    }
    .pf-gate-field input {
      width: 100%; border: 1.5px solid #cde7e2; border-radius: .85rem;
      padding: .72rem .85rem; font-size: 16px; font-weight: 650; color: #0f172a;
      background: #f8fffd; outline: none;
      transition: border-color .18s, box-shadow .18s, background .18s;
    }
    .pf-gate-field input::placeholder {
      color: rgba(148, 163, 184, .78);
      font-weight: 500;
      opacity: 1;
      filter: blur(.4px);
      -webkit-text-fill-color: rgba(148, 163, 184, .72);
    }
    .pf-gate-field input:focus {
      border-color: #0d9488; background: #fff;
      box-shadow: 0 0 0 4px rgba(13, 148, 136, .18);
    }
    .pf-gate-field.is-bad input {
      border-color: #e11d48; background: #fff1f2;
      animation: pfGateShake .38s ease;
    }
    .pf-gate-err {
      display: none; margin-top: .28rem; font-size: .72rem; font-weight: 750; color: #be123c;
    }
    .pf-gate-field.is-bad .pf-gate-err { display: block; }
    .pf-gate-note {
      font-size: .75rem; color: #64748b; font-weight: 650; margin: .15rem 0 0; line-height: 1.35;
    }
    .pf-gate-spacer { flex: 1; min-height: .6rem; }
    .pf-gate-go {
      width: auto; align-self: center; min-width: 11.5rem;
      margin: .35rem auto calc(.35rem + env(safe-area-inset-bottom));
      border: 0; cursor: pointer;
      background: linear-gradient(135deg, #10b981, #059669);
      color: #fff; font-weight: 900; font-size: .88rem;
      padding: .62rem 1.15rem; border-radius: 999px;
      box-shadow: 0 10px 24px rgba(5, 150, 105, .38);
      display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
      transition: transform .15s, filter .15s, opacity .15s;
    }
    .pf-gate-go:disabled {
      opacity: .45; cursor: not-allowed; filter: grayscale(.25);
      box-shadow: none;
    }
    .pf-gate-go:not(:disabled):hover { transform: translateY(-1px); filter: brightness(1.05); }
    .pf-gate-go:not(:disabled):active { transform: translateY(1px); }
    .pf-gate-load {
      display: none; flex-direction: column; align-items: center; justify-content: center;
      text-align: center; gap: .85rem; padding: 1.6rem .8rem 1.2rem;
      animation: pfGateCard .45s ease both;
    }
    .pf-gate.is-loading .pf-gate-card,
    .pf-gate.is-loading .pf-gate-copy,
    .pf-gate.is-loading .pf-gate-go,
    .pf-gate.is-loading .pf-gate-spacer { display: none; }
    .pf-gate.is-loading .pf-gate-load { display: flex; }
    .pf-gate-spin {
      width: 2.6rem; height: 2.6rem; border-radius: 50%;
      border: 3px solid rgba(255,255,255,.28);
      border-top-color: #fff;
      animation: pfSpin .75s linear infinite;
    }
    .pf-gate-load p { margin: 0; font-size: .95rem; font-weight: 750; opacity: .95; }
    .pf-gate-load span { font-size: .78rem; opacity: .8; font-weight: 600; }
    @keyframes pfSpin { to { transform: rotate(360deg); } }
    @keyframes pfGateIn {
      from { opacity: 0; transform: translateY(12px); }
      to { opacity: 1; transform: none; }
    }
    @keyframes pfGateOut {
      to { opacity: 0; transform: translateY(-18px) scale(.98); }
    }
    @keyframes pfGateCard {
      from { opacity: 0; transform: translateY(18px); }
      to { opacity: 1; transform: none; }
    }
    @keyframes pfGateFloat {
      0%, 100% { transform: translate(0, 0) scale(1); }
      50% { transform: translate(-12px, 10px) scale(1.08); }
    }
    @keyframes pfGateShake {
      0%, 100% { transform: translateX(0); }
      25% { transform: translateX(-6px); }
      75% { transform: translateX(6px); }
    }
  </style>
</head>
<body class="<?= $pfInIframe ? 'in-iframe' : '' ?><?= empty($pfGateDone) ? ' pf-gated' : '' ?>">
  <div class="pf-wa" id="pf-wa">
    <div class="pf-geo" aria-hidden="true">
      <svg viewBox="0 0 400 800" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg">
        <ellipse class="blob b1" cx="320" cy="90" rx="140" ry="90"/>
        <ellipse class="blob b2" cx="40" cy="720" rx="150" ry="110"/>
      </svg>
      <div class="pf-doodles"></div>
    </div>

    <header class="pf-head">
      <div class="pf-avatar-wrap">
        <img class="pf-avatar" src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Paisible Fly" />
      </div>
      <div class="pf-head-id">
        <strong><?= htmlspecialchars($agentName, ENT_QUOTES, 'UTF-8') ?> <span class="pf-verified" title="Compte vérifié Meta" aria-label="Vérifié"><?php
          /* Badge Meta Verified (style Instagram / Meta) */
        ?><svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M19.998 3.094 14.638 0l-2.972 5.15H5.432v6.354L0 14.64 3.094 20 0 25.359l5.432 3.137v5.351h6.234L14.638 40l5.36-3.094L25.358 40l3.137-5.153h6.234v-5.35L40 25.359 36.905 20 40 14.641l-5.271-3.137V5.15h-6.234L25.358 0l-5.36 3.094Z" fill="#0095F6"/><path d="M27.78 14.8 17.6 24.98l-5.38-5.38 1.77-1.77 3.61 3.61 8.41-8.41 1.77 1.77Z" fill="#fff"/></svg></span></strong>
        <span>en ligne</span>
      </div>
      <div class="pf-head-actions">
        <button type="button" class="pf-icon-btn" id="pf-call" aria-label="Appel"><i class="fa-solid fa-phone"></i></button>
        <button type="button" class="pf-icon-btn" id="pf-more" aria-label="Menu"><i class="fa-solid fa-ellipsis-vertical"></i></button>
      </div>
    </header>
    <div class="pf-menu" id="pf-menu">
      <button type="button" data-menu="auto-read" id="pf-menu-autoread" class="is-active">Lecture automatique : on</button>
      <button type="button" data-menu="clear">Effacer la discussion</button>
    </div>

    <div class="pf-thread" id="pf-thread">
      <div class="pf-date"><span><?= htmlspecialchars($todayLabel, ENT_QUOTES, 'UTF-8') ?></span></div>
    </div>
    <div class="pf-typing" id="pf-typing">
      <span>Keyna écrit</span>
      <span class="dots" aria-hidden="true"><i></i><i></i><i></i></span>
    </div>

    <div class="pf-emoji" id="pf-emoji"></div>
    <div class="pf-reply-bar" id="pf-reply-bar">
      <div class="pf-reply-preview">
        <div class="pf-reply-name" id="pf-reply-name"></div>
        <div class="pf-reply-txt" id="pf-reply-txt"></div>
      </div>
      <button type="button" id="pf-reply-clear" aria-label="Annuler la citation"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form class="pf-foot" id="pf-form" autocomplete="off">
      <div class="pf-composer" id="pf-composer">
        <button type="button" class="pf-ghost" id="pf-emoji-btn" aria-label="Emoji"><i class="fa-regular fa-face-smile"></i></button>
        <input type="text" id="pf-input" maxlength="800" placeholder="Tapez un message" disabled />
        <div class="pf-attach-wrap">
          <button type="button" class="pf-ghost" id="pf-attach" aria-label="Joindre"><i class="fa-solid fa-plus"></i></button>
          <div class="pf-attach-menu" id="pf-attach-menu">
            <button type="button" data-attach="photo"><i class="fa-solid fa-image"></i> Photo</button>
            <button type="button" data-attach="file"><i class="fa-solid fa-paperclip"></i> Fichier</button>
          </div>
        </div>
        <button type="button" class="pf-ghost" id="pf-cam" aria-label="Appareil photo"><i class="fa-solid fa-camera"></i></button>
      </div>
      <div class="pf-rec-bar" id="pf-rec-bar" aria-live="polite">
        <button type="button" class="pf-rec-cancel" id="pf-rec-cancel" aria-label="Supprimer l’audio" title="Supprimer">
          <i class="fa-solid fa-trash"></i>
        </button>
        <span class="pf-rec-dot" aria-hidden="true"></span>
        <span class="pf-rec-time" id="pf-rec-time">0:00</span>
        <span style="flex:1;font-size:.82rem;color:#667781;">Enregistrement… Touchez la corbeille pour supprimer</span>
      </div>
      <button type="submit" class="pf-mic" id="pf-send" aria-label="Envoyer" disabled>
        <i class="fa-solid fa-microphone" id="pf-send-ico"></i>
      </button>
      <input type="file" class="pf-file" id="pf-file-photo" accept="image/jpeg,image/png,image/webp,image/gif" />
      <input type="file" class="pf-file" id="pf-file" accept=".pdf,.doc,.docx,.txt,.csv,.rtf,application/pdf" />
      <input type="file" class="pf-file" id="pf-cam-file" accept="image/*" capture="environment" />
    </form>
    <div class="pf-toast" id="pf-toast" role="status"></div>
    <div class="pf-gate" id="pf-gate" role="dialog" aria-modal="true" aria-labelledby="pf-gate-title"<?= !empty($pfGateDone) ? ' hidden' : '' ?>>
      <span class="pf-gate-orb a" aria-hidden="true"></span>
      <span class="pf-gate-orb b" aria-hidden="true"></span>
      <span class="pf-gate-orb c" aria-hidden="true"></span>
      <div class="pf-gate-inner">
        <div class="pf-gate-brand">
          <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Paisible Fly" />
          <div>
            <strong>Paisible Fly</strong>
            <span>Assistance Keyna</span>
          </div>
        </div>
        <div class="pf-gate-copy">
          <h1 id="pf-gate-title">Bienvenue</h1>
          <p>Renseignez vos coordonnées pour discuter avec Keyna. Les trois champs sont obligatoires.</p>
        </div>
        <form class="pf-gate-card" id="pf-gate-form" novalidate>
          <div class="pf-gate-field" id="pf-gate-wrap-nom">
            <label for="pf-gate-nom">Nom complet</label>
            <input id="pf-gate-nom" name="nom" type="text" autocomplete="name" maxlength="120" required placeholder="Ghita Lundvall" />
            <div class="pf-gate-err">Indiquez votre nom et prénom.</div>
          </div>
          <div class="pf-gate-field" id="pf-gate-wrap-email">
            <label for="pf-gate-email">Adresse mail</label>
            <input id="pf-gate-email" name="email" type="email" autocomplete="email" maxlength="160" required placeholder="support@gmail.com" inputmode="email" />
            <div class="pf-gate-err">Entrez une adresse e-mail valide.</div>
          </div>
          <div class="pf-gate-field" id="pf-gate-wrap-tel">
            <label for="pf-gate-tel">Numéro de téléphone</label>
            <input id="pf-gate-tel" name="telephone" type="tel" autocomplete="tel" maxlength="24" required placeholder="+243 84 444 4486" inputmode="tel" />
            <div class="pf-gate-err">Entrez un numéro de téléphone valide.</div>
          </div>
          <p class="pf-gate-note">Ces informations permettent à Keyna et à l’équipe de vous reconnaître.</p>
        </form>
        <div class="pf-gate-spacer"></div>
        <div class="pf-gate-load" id="pf-gate-load" aria-live="polite">
          <div class="pf-gate-spin" aria-hidden="true"></div>
          <p>Connexion à Keyna…</p>
          <span>Préparation de votre espace de discussion</span>
        </div>
        <button type="submit" form="pf-gate-form" class="pf-gate-go" id="pf-gate-go" disabled>
          Discuter maintenant
        </button>
      </div>
    </div>
    <div class="pf-call-ov" id="pf-call-ov" aria-hidden="true">
      <div class="pf-call-peer">
        <img class="pf-call-av" src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Keyna" />
        <div class="pf-call-name">Keyna · Paisible Fly</div>
        <div class="pf-call-status" id="pf-call-status">Connexion…</div>
        <div class="pf-call-timer" id="pf-call-timer">00:00</div>
        <div class="pf-call-qos is-wait" id="pf-call-qos" aria-live="polite">
          <span class="dot" aria-hidden="true"></span>
          <span id="pf-call-qos-txt">Connexion en cours…</span>
        </div>
        <div class="pf-call-wave" aria-hidden="true">
          <i style="--h:30"></i><i style="--h:55"></i><i style="--h:80"></i><i style="--h:45"></i><i style="--h:65"></i>
        </div>
        <p class="pf-call-hint" id="pf-call-hint">Keyna se présente, demande votre langue, puis : vous parlez → elle écoute → elle répond.</p>
      </div>
      <div class="pf-call-dock">
        <div class="pf-call-act">
          <button type="button" class="spk is-on" id="pf-call-speaker" aria-label="Haut-parleur" title="Haut-parleur" aria-pressed="true">
            <i class="fa-solid fa-volume-high"></i>
          </button>
          <span id="pf-call-speaker-lab">Haut-parleur</span>
        </div>
        <div class="pf-call-act">
          <button type="button" class="mute" id="pf-call-mute" aria-label="Couper le micro" title="Micro"><i class="fa-solid fa-microphone"></i></button>
          <span id="pf-call-mute-lab">Micro</span>
        </div>
        <div class="pf-call-act" id="pf-call-start-wrap" hidden>
          <button type="button" class="start" id="pf-call-start" aria-label="Appelez Keyna" title="Appelez Keyna">
            <i class="fa-solid fa-phone"></i>
          </button>
          <span>Appelez</span>
        </div>
        <div class="pf-call-act">
          <button type="button" class="hang" id="pf-call-hang" aria-label="Raccrocher" title="Raccrocher"><i class="fa-solid fa-phone-slash"></i></button>
          <span>Raccrocher</span>
        </div>
        <div class="pf-call-act ptt-wrap">
          <button type="button" class="ptt" id="pf-call-ptt" aria-label="Maintenir pour parler" title="Parler"><i class="fa-solid fa-microphone-lines"></i></button>
          <span>Parler</span>
        </div>
      </div>
    </div>
  </div>

  <script src="/assets/js/pf-emoji-panel.js?v=20260821c"></script>
  <script>
  (function () {
    const PF_IN_IFRAME = <?= $pfInIframe ? 'true' : 'false' ?>;
    const PF_DIRECT_CALL = <?= $pfDirectCall ? 'true' : 'false' ?>;
    const WELCOME = <?= json_encode($welcome, JSON_UNESCAPED_UNICODE) ?>;
    const FALLBACK = <?= json_encode($fallback, JSON_UNESCAPED_UNICODE) ?>;
    const AGENT_READY = <?= $agentReady ? 'true' : 'false' ?>;
    const API_URL = '/api/agent-chat.php';
    const MEDIA_URL = '/api/agent-media.php';
    const TTS_URL = '/api/agent-tts.php';
    const KEYNA_VOICE = <?= json_encode($ttsVoice, JSON_UNESCAPED_UNICODE) ?>;
    let KEYNA_ALLOW_TRANSFER = <?= $allowCallTransfer ? 'true' : 'false' ?>;
    const STORE = 'pf_assist_keyna_v1';
    const CID_KEY = 'pf_keyna_cid';
    const TYPING_MS = 220;
    const WA_URL = 'https://wa.me/12063363900?text=' + encodeURIComponent('Bonjour Keyna / Paisible Fly, j’aimerais parler à un conseiller.');
    const CALL_URL = 'tel:+243844444486';
    const MAIL_URL = 'mailto:support@paisiblefly.com?subject=' + encodeURIComponent('Assistance Paisible Fly');
    const LANGS = [
      { code: 'fr', label: 'Français', flag: 'https://flagcdn.com/w40/fr.png' },
      { code: 'en', label: 'English', flag: 'https://flagcdn.com/w40/gb.png' },
      { code: 'ar', label: 'العربية', flag: 'https://flagcdn.com/w40/sa.png' },
      { code: 'pt', label: 'Português', flag: 'https://flagcdn.com/w40/pt.png' },
      { code: 'other', label: 'Autre', flag: '' }
    ];
    const LANG_OK = {
      fr: 'Parfait — nous continuons en français. Comment puis-je vous aider ?',
      en: 'Perfect — we will continue in English. How can I help you?',
      ar: 'تمام — سنكمل بالعربية. كيف يمكنني مساعدتك؟',
      pt: 'Perfeito — vamos continuar em português. Como posso ajudar?'
    };
    const IFRAME_SLUGS = {
      'rendez-vous': 'rendez-vous',
      'contacts': 'contacts',
      'nos-service': 'nos-service',
      'qui-sommes-nous': 'qui-sommes-nous',
      'notre-equipe': 'notre-equipe',
      'nos-destinations': 'nos-destinations',
      'passeport': 'passeport',
      'nif': 'nif',
      'basic': 'basic',
      'standard': 'standard',
      'premuim': 'premuim',
      'premium': 'premuim',
      'immigration': 'immigration',
      'reservations': 'reservations',
      'reservez-voyage': 'reservez-voyage',
      'assurances': 'assurances',
      'fret-transfert': 'fret-transfert',
      'temoignages': 'temoignages',
      'utilisateurs': 'utilisateurs',
      'assistance': 'assistance',
      'formulaire-bourse': 'formulaire-bourse',
      'verification-etudiant': 'verification-etudiant',
      'conditions': 'conditions',
      'politique': 'politique',
      'annulation-rendez-vous': 'annulation-rendez-vous'
    };
    /* Libellés → URL (plus longs d’abord pour le remplacement) */
    const SITE_LINKS = [
      { label: 'Nos destinations', url: 'https://paisiblefly.com/nos-destinations', aliases: ['destinations', 'destination'] },
      { label: 'Réservation voyage', url: 'https://paisiblefly.com/reservez-voyage', aliases: ['réserver un voyage', 'reserver un voyage'] },
      { label: 'Espace utilisateur', url: 'https://paisiblefly.com/utilisateurs', aliases: ['espace utilisateur'] },
      { label: 'Qui sommes-nous', url: 'https://paisiblefly.com/qui-sommes-nous', aliases: ['qui sommes nous'] },
      { label: 'Notre équipe', url: 'https://paisiblefly.com/notre-equipe', aliases: ['notre equipe', 'équipe'] },
      { label: 'Nos services', url: 'https://paisiblefly.com/nos-service', aliases: ['nos service', 'services'] },
      { label: 'Fret & Transfert', url: 'https://paisiblefly.com/fret-transfert', aliases: ['fret', 'transfert'] },
      { label: 'Bourse (résultats)', url: 'https://paisiblefly.com/verification-etudiant.php', aliases: ['résultats bourse', 'resultats bourse', 'vérification étudiant'] },
      { label: 'Bourse (postuler)', url: 'https://paisiblefly.com/formulaire-bourse.php', aliases: ['formulaire bourse', 'postuler', 'bourse'] },
      { label: 'Rendez-vous', url: 'https://paisiblefly.com/rendez-vous', aliases: ['rendez vous', 'rdv'] },
      { label: 'Prise de contact', url: 'https://paisiblefly.com/contacts', aliases: ['contact', 'contacts'] },
      { label: 'Confidentialité', url: 'https://paisiblefly.com/politique.php', aliases: ['politique de confidentialité'] },
      { label: 'Conditions', url: 'https://paisiblefly.com/conditions.php', aliases: ['conditions'] },
      { label: 'Passeport', url: 'https://paisiblefly.com/passeport', aliases: ['passeport'] },
      { label: 'Demande NIF', url: 'https://paisiblefly.com/nif', aliases: ['nif'] },
      { label: 'Immigration', url: 'https://paisiblefly.com/immigration', aliases: ['immigration'] },
      { label: 'Réservations', url: 'https://paisiblefly.com/reservations', aliases: ['réservation', 'reservations'] },
      { label: 'Assurance', url: 'https://paisiblefly.com/assurances', aliases: ['assurances', 'assurance'] },
      { label: 'Témoignages', url: 'https://paisiblefly.com/temoignages', aliases: ['témoignages', 'temoignages'] },
      { label: 'Basic', url: 'https://paisiblefly.com/basic', aliases: ['formule basic'] },
      { label: 'Standard', url: 'https://paisiblefly.com/standard', aliases: ['formule standard'] },
      { label: 'Premium', url: 'https://paisiblefly.com/premuim', aliases: ['formule premium', 'premuim'] },
      { label: 'Annulation rendez-vous', url: 'https://paisiblefly.com/annulation-rendez-vous', aliases: ['annuler rendez-vous', 'annulation'] }
    ];
    const thread = document.getElementById('pf-thread');
    const form = document.getElementById('pf-form');
    const input = document.getElementById('pf-input');
    const sendBtn = document.getElementById('pf-send');
    const sendIco = document.getElementById('pf-send-ico');
    const typing = document.getElementById('pf-typing');
    const toast = document.getElementById('pf-toast');
    const emojiBox = document.getElementById('pf-emoji');
    const menu = document.getElementById('pf-menu');
    const replyBar = document.getElementById('pf-reply-bar');
    const replyTxt = document.getElementById('pf-reply-txt');
    const replyNameEl = document.getElementById('pf-reply-name');
    let toastTimer = null;
    let history = [];
    let busy = false;
    let language = '';
    let langChosen = false;
    let awaitingOtherLang = false;
    let awaitingLangChange = false;
    /* Lecture auto ON par défaut ; off seulement si l’utilisateur l’a désactivée */
    let autoReadOn = true;
    try {
      const savedAr = sessionStorage.getItem('pf_assist_autoread');
      if (savedAr === '0') autoReadOn = false;
      else if (savedAr === '1') autoReadOn = true;
      else sessionStorage.setItem('pf_assist_autoread', '1');
    } catch (_) {}
    if (autoReadOn) document.body.classList.add('pf-auto-read');
    let replyTo = null;
    let msgSeq = 0;
    const GATE_KEY = 'pf_assist_gate_v1';
    let profile = { nom: '', email: '', telephone: '', genre: '', done: false };
    let profileStep = ''; /* name|email|phone|gender| */
    let lastHumanId = '';
    const seenHuman = {};
    let humanTakeover = false;
    let humanChatAllowed = false;
    function visitorId() {
      try {
        let id = localStorage.getItem(CID_KEY);
        if (!id || String(id).length < 8) {
          id = 'k_' + Math.random().toString(36).slice(2) + Date.now().toString(36);
          localStorage.setItem(CID_KEY, id);
        }
        return id;
      } catch (_) {
        return 'k_web';
      }
    }
    function inboxLog(direction, text) {
      const msg = String(text || '').trim();
      if (!msg) return Promise.resolve();
      return fetch(API_URL, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          event: 'log',
          visitor_id: visitorId(),
          direction: direction,
          message: msg,
          profile: profile
        })
      }).then(function (r) { return r.json(); }).then(function (data) {
        applyServerFlags(data);
        return data;
      }).catch(function () { return null; });
    }
    function currentFlowState() {
      if (formFlow) return { busy: true, type: String(formFlow.type || 'rdv'), step: String(formFlow.step || '') };
      if (profileStep) return { busy: true, type: 'profil', step: String(profileStep) };
      if (pendingForm) return { busy: true, type: String(pendingForm), step: 'ready' };
      return { busy: false, type: '', step: '' };
    }
    function pushFlowState() {
      const st = currentFlowState();
      fetch(API_URL, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          event: 'flow',
          visitor_id: visitorId(),
          profile: profile,
          form_busy: st.busy,
          form_type: st.type,
          form_step: st.step
        })
      }).then(function (r) { return r.json(); }).then(applyServerFlags).catch(function () {});
    }
    function applyServerFlags(data) {
      if (!data || typeof data !== 'object') return;
      if (data.visitor_id) setVisitorId(data.visitor_id);
      if (typeof data.agent_watching === 'boolean') {
        humanTakeover = !!humanChatAllowed && !!data.agent_watching;
      }
      if (typeof data.allow_call_transfer === 'boolean') {
        KEYNA_ALLOW_TRANSFER = !!data.allow_call_transfer;
      }
    }
    function callTransferAllowed() {
      return KEYNA_ALLOW_TRANSFER !== false;
    }
    function keynaShouldStaySilent() {
      if (pendingTeamMessage || awaitingLeaveMsgChoice) return false;
      if (waitingForHuman) return true;
      return !!humanTakeover && !formFlow && !profileStep && !pendingForm;
    }
    let formFlow = null; /* { type:'rdv', step, data } */
    let pendingForm = ''; /* rdv|voyage|bourse|annulation */
    let mediaRecorder = null;
    let audioChunks = [];
    let recording = false;
    let recTimer = null;
    let recStartedAt = 0;
    let recDurationSec = 0;
    let recDiscard = false;
    const URL_TO_LABEL = {};
    SITE_LINKS.forEach(function (s) {
      URL_TO_LABEL[s.url.toLowerCase()] = s.label;
      URL_TO_LABEL[s.url.replace(/\.php$/i, '').toLowerCase()] = s.label;
    });

    function nowTime() {
      const d = new Date();
      return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    }
    function showToast(msg) {
      toast.textContent = msg;
      toast.classList.add('is-on');
      clearTimeout(toastTimer);
      toastTimer = setTimeout(function () { toast.classList.remove('is-on'); }, 2200);
    }
    function save() {
      try {
        sessionStorage.setItem(STORE, JSON.stringify({
          language: language,
          langChosen: langChosen,
          profile: profile,
          profileStep: profileStep,
          lastHumanId: lastHumanId,
          humanChatAllowed: humanChatAllowed,
          history: history.slice(-80)
        }));
      } catch (_) {}
    }
    function civility() {
      if (profile.genre === 'femme') return language === 'en' ? 'Ms.' : (language === 'pt' ? 'Sra.' : 'Madame');
      if (profile.genre === 'homme') return language === 'en' ? 'Mr.' : (language === 'pt' ? 'Sr.' : 'Monsieur');
      return '';
    }
    function displayName() {
      const n = String(profile.nom || '').trim();
      const c = civility();
      return c && n ? (c + ' ' + n) : n;
    }
    function pickPhrase(list) {
      return list[Math.floor(Math.random() * list.length)] || list[0];
    }
    function scrollThreadEnd() {
      try {
        thread.scrollTop = thread.scrollHeight;
        requestAnimationFrame(function () {
          thread.scrollTop = thread.scrollHeight;
          pfNotifyHeight();
        });
      } catch (_) {}
    }
    function beginChatTtsWarmup(text) {
      if ((voiceCall && voiceCall.active) || !autoReadOn || !plainTextForTts(text)) return null;
      stopTtsPlayback();
      const gen = ttsGen;
      const tl = String(language || 'fr').toLowerCase().slice(0, 2) || 'fr';
      const chunks = chunkTtsText(plainTextForTts(text), 220);
      if (!chunks[0]) return null;
      return { chunk0: chunks[0], promise: fetchTtsBlob(chunks[0], tl, gen, null), gen: gen };
    }
    async function keynaSay(text, buttons) {
      const clean = sanitizeAiText(text);
      const inCall = !!(voiceCall && voiceCall.active);
      const warmup = beginChatTtsWarmup(clean);
      setTyping(true);
      await sleep(inCall ? 220 : 80);
      setTyping(false);
      const node = addBubble('in', '', buttons ? { buttons: buttons } : null);
      await typewriter(node.p, clean, warmup);
      if (buttons) {
        addActions(node.row, buttons);
        scrollThreadEnd();
      }
      history.push({ side: 'in', text: clean, time: nowTime(), buttons: buttons || null });
      save();
      inboxLog('ai', clean);
      pushFlowState();
    }
    function profileHasContact() {
      const nom = String(profile.nom || '').trim();
      const email = String(profile.email || '').trim().toLowerCase();
      const digits = String(profile.telephone || '').replace(/\D/g, '');
      return nom.length >= 3
        && /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)
        && digits.length >= 8;
    }
    function loadGateProfile() {
      try {
        const raw = localStorage.getItem(GATE_KEY);
        if (!raw) return;
        const g = JSON.parse(raw);
        if (!g || typeof g !== 'object') return;
        if (g.nom) profile.nom = String(g.nom);
        if (g.email) profile.email = String(g.email);
        if (g.telephone) profile.telephone = String(g.telephone);
      } catch (_) {}
    }
    function persistGateProfile() {
      try {
        localStorage.setItem(GATE_KEY, JSON.stringify({
          nom: profile.nom || '',
          email: profile.email || '',
          telephone: profile.telephone || '',
          done: true
        }));
      } catch (_) {}
      try {
        document.cookie = 'pf_assist_seen=1; Max-Age=31536000; Path=/; SameSite=Lax';
      } catch (_) {}
    }
    function gateAlreadySeen() {
      try {
        if (document.cookie.split(';').some(function (c) { return c.trim().indexOf('pf_assist_seen=1') === 0; })) {
          return true;
        }
      } catch (_) {}
      try {
        const raw = localStorage.getItem(GATE_KEY);
        if (!raw) return false;
        const g = JSON.parse(raw);
        return !!(g && (g.done || (g.nom && g.email && g.telephone)));
      } catch (_) {
        return false;
      }
    }
    function hideContactGate() {
      const g = document.getElementById('pf-gate');
      document.body.classList.remove('pf-gated');
      if (!g || g.hidden) return;
      g.classList.remove('is-loading');
      g.classList.add('is-out');
      setTimeout(function () {
        g.hidden = true;
        g.setAttribute('aria-hidden', 'true');
      }, 400);
    }
    function gateFieldOk(kind, val) {
      const v = String(val || '').trim();
      if (kind === 'nom') return v.length >= 3 && /[a-zA-ZÀ-ÿ]/.test(v);
      if (kind === 'email') return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.toLowerCase());
      if (kind === 'tel') return v.replace(/\D/g, '').length >= 8;
      return false;
    }
    function markGateField(id, ok) {
      const wrap = document.getElementById(id);
      if (wrap) wrap.classList.toggle('is-bad', !ok);
    }
    function refreshGateButton() {
      const nom = document.getElementById('pf-gate-nom');
      const email = document.getElementById('pf-gate-email');
      const tel = document.getElementById('pf-gate-tel');
      const btn = document.getElementById('pf-gate-go');
      if (!btn || !nom || !email || !tel) return;
      const ok = gateFieldOk('nom', nom.value) && gateFieldOk('email', email.value) && gateFieldOk('tel', tel.value);
      btn.disabled = !ok;
    }
    function ensureContactGate() {
      return new Promise(function (resolve) {
        loadGateProfile();
        if (gateAlreadySeen() || profileHasContact()) {
          if (profileHasContact()) profile.done = true;
          persistGateProfile();
          hideContactGate();
          resolve();
          return;
        }
        document.body.classList.add('pf-gated');
        const gate = document.getElementById('pf-gate');
        const form = document.getElementById('pf-gate-form');
        const nom = document.getElementById('pf-gate-nom');
        const email = document.getElementById('pf-gate-email');
        const tel = document.getElementById('pf-gate-tel');
        if (gate) {
          gate.hidden = false;
          gate.classList.remove('is-out');
        }
        if (nom && profile.nom) nom.value = profile.nom;
        if (email && profile.email) email.value = profile.email;
        if (tel && profile.telephone) tel.value = profile.telephone;
        refreshGateButton();
        ['pf-gate-nom', 'pf-gate-email', 'pf-gate-tel'].forEach(function (id) {
          const el = document.getElementById(id);
          if (!el) return;
          el.addEventListener('input', function () {
            const wrap = el.closest('.pf-gate-field');
            if (wrap) wrap.classList.remove('is-bad');
            refreshGateButton();
          });
        });
        if (!form) {
          hideContactGate();
          resolve();
          return;
        }
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          const nOk = gateFieldOk('nom', nom && nom.value);
          const eOk = gateFieldOk('email', email && email.value);
          const tOk = gateFieldOk('tel', tel && tel.value);
          markGateField('pf-gate-wrap-nom', nOk);
          markGateField('pf-gate-wrap-email', eOk);
          markGateField('pf-gate-wrap-tel', tOk);
          refreshGateButton();
          if (!nOk || !eOk || !tOk) return;
          profile.nom = String(nom.value || '').trim();
          profile.email = String(email.value || '').trim().toLowerCase();
          profile.telephone = String(tel.value || '').trim();
          profile.done = true;
          profileStep = '';
          persistGateProfile();
          save();
          fetch(API_URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ event: 'profile_save', visitor_id: visitorId(), profile: profile, language: language || 'fr' })
          }).catch(function () {});
          if (gate) gate.classList.add('is-loading');
          const goBtn = document.getElementById('pf-gate-go');
          if (goBtn) goBtn.disabled = true;
          setTimeout(function () {
            hideContactGate();
            resolve();
          }, 5000);
        }, { once: true });
      });
    }
    async function startProfileIntake() {
      profileStep = 'name';
      setComposerEnabled(true);
      const q = pickPhrase({
        fr: [
          'Avant de continuer, puis-je avoir votre nom et prénom ?',
          'Pour mieux vous accompagner, indiquez-moi votre nom et prénom, s’il vous plaît.',
          'Commençons par faire connaissance : quel est votre nom et prénom ?'
        ],
        en: [
          'Before we continue, may I have your full name?',
          'To assist you better, please share your first and last name.'
        ],
        pt: [
          'Antes de continuar, pode indicar o seu nome completo?',
          'Para melhor o ajudar, diga-me o seu nome e apelido.'
        ],
        ar: [
          'قبل المتابعة، هل يمكنني معرفة اسمك الكامل؟'
        ]
      }[language] || {
        fr: ['Avant de continuer, puis-je avoir votre nom et prénom ?']
      }.fr);
      await keynaSay(q);
    }
    async function finishProfile() {
      profile.done = true;
      profileStep = '';
      try {
        await fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ event: 'profile_save', visitor_id: visitorId(), profile: profile, language: language || 'fr' })
        });
        const saved = await fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ event: 'history', visitor_id: visitorId(), profile: profile, language: language || 'fr' })
        }).then(function (r) { return r.json(); }).catch(function () { return null; });
        if (saved && saved.visitor_id) setVisitorId(saved.visitor_id);
        if (saved && Array.isArray(saved.messages) && saved.messages.length) {
          renderHistoryList(saved.messages);
        }
      } catch (_) {}
      const who = displayName() || profile.nom;
      const thanks = pickPhrase({
        fr: [
          'Merci beaucoup, ' + who + ' 🙏 Vos informations sont enregistrées. Comment puis-je vous aider maintenant ?',
          'Parfait, ' + who + ' ! Merci pour ces précisions. Dites-moi en quoi je peux vous être utile.',
          'C’est noté, ' + who + '. Continuons — que souhaitez-vous faire aujourd’hui ?'
        ],
        en: [
          'Thank you, ' + who + '! How can I help you now?',
          'Perfect, ' + who + '. What would you like to do next?'
        ],
        pt: [
          'Obrigado(a), ' + who + '! Como posso ajudar agora?',
          'Perfeito, ' + who + '. Em que posso ser útil?'
        ],
        ar: [
          'شكرًا لك، ' + who + '! كيف يمكنني مساعدتك الآن؟'
        ]
      }[language] || ['Merci, ' + who + '. Continuons la discussion.']);
      await keynaSay(thanks, [
        { label: 'Rendez-vous', action: 'form_rdv', url: 'https://paisiblefly.com/rendez-vous' },
        { label: 'Annulation RDV', action: 'form_annulation', url: 'https://paisiblefly.com/annulation-rendez-vous' },
        { label: 'Reporter RDV', action: 'form_report', url: 'https://paisiblefly.com/reporter-rendez-vous' },
        { label: 'Réserver voyage', action: 'form_voyage', url: 'https://paisiblefly.com/reservez-voyage' },
        { label: 'Bourse', action: 'form_bourse', url: 'https://paisiblefly.com/formulaire-bourse.php' }
      ]);
      save();
    }
    function formMeta(type) {
      const map = {
        rdv: {
          ask: [
            'Souhaitez-vous prendre un rendez-vous maintenant ? Je peux remplir le formulaire avec vous.',
            'Êtes-vous prêt(e) à réserver un rendez-vous et à me donner les informations nécessaires ?'
          ],
          url: 'https://paisiblefly.com/rendez-vous',
          label: 'Rendez-vous'
        },
        voyage: {
          ask: [
            'Souhaitez-vous réserver un voyage maintenant ? Je peux vous demander les informations du formulaire.',
            'Êtes-vous prêt(e) à remplir la réservation de voyage avec moi ?'
          ],
          url: 'https://paisiblefly.com/reservez-voyage',
          label: 'Réserver voyage'
        },
        bourse: {
          ask: [
            'Souhaitez-vous remplir le formulaire de bourse maintenant ?',
            'Êtes-vous prêt(e) à me transmettre les informations pour la demande de bourse ?'
          ],
          url: 'https://paisiblefly.com/formulaire-bourse.php',
          label: 'Bourse'
        },
        annulation: {
          ask: [
            'Souhaitez-vous annuler un rendez-vous maintenant ? Je peux vous guider pour le formulaire.',
            'Êtes-vous prêt(e) à procéder à l’annulation de rendez-vous ?'
          ],
          url: 'https://paisiblefly.com/annulation-rendez-vous',
          label: 'Annulation RDV'
        },
        report: {
          ask: [
            'Souhaitez-vous reporter votre rendez-vous maintenant ?',
            'Êtes-vous prêt(e) à choisir une nouvelle date pour votre rendez-vous ?'
          ],
          url: 'https://paisiblefly.com/reporter-rendez-vous',
          label: 'Reporter RDV'
        }
      };
      return map[type] || map.rdv;
    }
    async function askFormReady(type) {
      pendingForm = type || 'rdv';
      const meta = formMeta(pendingForm);
      await keynaSay(pickPhrase(meta.ask), [
        { label: language === 'en' ? 'Yes' : (language === 'pt' ? 'Sim' : 'Oui'), action: 'form_ready_yes' },
        { label: language === 'en' ? 'No' : (language === 'pt' ? 'Não' : 'Non'), action: 'form_ready_no' }
      ]);
    }
    async function startPendingForm() {
      const type = pendingForm || 'rdv';
      pendingForm = '';
      if (type === 'rdv') {
        await startRdvForm();
        return;
      }
      if (type === 'annulation') {
        await startAnnulationForm();
        return;
      }
      if (type === 'report') {
        await startReportForm();
        return;
      }
      if (type === 'voyage') {
        await startVoyageForm();
        return;
      }
      if (type === 'bourse') {
        await startBourseForm();
        return;
      }
    }
    async function startRdvForm() {
      formFlow = { type: 'rdv', step: 'objet', data: { objet: '', date_rdv: '', heure_rdv: '', message: '' } };
      await keynaSay(pickPhrase([
        'Très bien. Quel est l’objet de votre rendez-vous ?',
        'Parfait. Pour quel motif souhaitez-vous un rendez-vous ?'
      ]), [
        { label: 'Consultation', action: 'rdv_objet', value: 'Consultation' },
        { label: 'Bourse', action: 'rdv_objet', value: 'Bourse' },
        { label: 'Passeport / NIF', action: 'rdv_objet', value: 'Passeport / NIF' },
        { label: 'Autre', action: 'rdv_objet', value: 'Autre' }
      ]);
    }
    async function startAnnulationForm() {
      formFlow = { type: 'annulation', step: 'code', data: { code: '', reason: '' } };
      await keynaSay('Indiquez le code de votre rendez-vous (ex. : RDV-123-456).');
    }
    async function startReportForm() {
      formFlow = {
        type: 'report',
        step: 'code',
        data: { code: '', date_rdv: '', heure_rdv: '', reason: '' }
      };
      await keynaSay('Indiquez le code du rendez-vous à reporter (ex. : RDV-123-456).');
    }
    async function startVoyageForm() {
      formFlow = { type: 'voyage', step: 'destination', data: { destination: '', date_depart: '', date_retour: '', passagers: '', notes: '' } };
      await keynaSay('Quelle est votre destination ?');
    }
    async function startBourseForm() {
      formFlow = {
        type: 'bourse',
        step: 'adresse',
        data: { adresse: '', date_naissance: '', nationalite: '', niveau: '', pays_souhaite: '', message: '' }
      };
      await keynaSay('Pour la candidature bourse, quelle est votre adresse complète ?');
    }
    async function handleRdvFlow(text) {
      if (!formFlow || formFlow.type !== 'rdv') return false;
      const msg = String(text || '').trim();
      if (formFlow.step === 'objet') {
        formFlow.data.objet = msg;
        formFlow.step = 'date';
        await keynaSay('Indiquez la date souhaitée au format AAAA-MM-JJ (ex. : 2026-08-20).');
        return true;
      }
      if (formFlow.step === 'date') {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(msg)) {
          await keynaSay('Format de date invalide. Exemple : 2026-08-20');
          return true;
        }
        formFlow.data.date_rdv = msg;
        formFlow.step = 'heure';
        await keynaSay('Quelle heure vous convient ? (format HH:MM, ex. : 10:30)');
        return true;
      }
      if (formFlow.step === 'heure') {
        if (!/^\d{2}:\d{2}$/.test(msg)) {
          await keynaSay('Heure invalide. Exemple : 10:30');
          return true;
        }
        formFlow.data.heure_rdv = msg;
        formFlow.step = 'message';
        await keynaSay('Souhaitez-vous ajouter un message / précision ? (ou écrivez « non »)');
        return true;
      }
      if (formFlow.step === 'message') {
        formFlow.data.message = (/^non$/i.test(msg) ? '' : msg);
        formFlow.step = 'confirm';
        const resume = 'Récapitulatif RDV :\n'
          + '• ' + (displayName() || profile.nom) + '\n'
          + '• ' + profile.email + ' · ' + profile.telephone + '\n'
          + '• Objet : ' + formFlow.data.objet + '\n'
          + '• ' + formFlow.data.date_rdv + ' à ' + formFlow.data.heure_rdv
          + (formFlow.data.message ? ('\n• Message : ' + formFlow.data.message) : '');
        await keynaSay(resume + '\n\nDeux choix : Annuler, ou Envoyer.', [
          { label: 'Annuler', action: 'form_cancel' },
          { label: 'Envoyer', action: 'rdv_submit' }
        ]);
        return true;
      }
      if (formFlow.step === 'confirm') {
        await keynaSay('Utilisez le bouton Envoyer pour confirmer, ou Annuler.');
        return true;
      }
      return false;
    }
    async function handleAnnulationFlow(text) {
      if (!formFlow || formFlow.type !== 'annulation') return false;
      const msg = String(text || '').trim();
      if (formFlow.step === 'code') {
        formFlow.data.code = msg.toUpperCase();
        formFlow.step = 'reason';
        await keynaSay('Quel est le motif de l’annulation ?');
        return true;
      }
      if (formFlow.step === 'reason') {
        formFlow.data.reason = msg;
        formFlow.step = 'confirm';
        await keynaSay(
          'Récapitulatif annulation :\n• Code : ' + formFlow.data.code + '\n• Motif : ' + formFlow.data.reason
          + '\n\nDeux choix : Annuler, ou Envoyer.',
          [
            { label: 'Annuler', action: 'form_cancel' },
            { label: 'Envoyer', action: 'form_submit' }
          ]
        );
        return true;
      }
      if (formFlow.step === 'confirm') {
        await keynaSay('Utilisez Envoyer pour confirmer.');
        return true;
      }
      return false;
    }
    async function handleReportFlow(text) {
      if (!formFlow || formFlow.type !== 'report') return false;
      const msg = String(text || '').trim();
      if (formFlow.step === 'code') {
        if (!/^RDV-\d{3}-\d{3}$/i.test(msg)) {
          await keynaSay('Code invalide. Exemple attendu : RDV-123-456.');
          return true;
        }
        formFlow.data.code = msg.toUpperCase();
        formFlow.step = 'date';
        await keynaSay('Quelle nouvelle date souhaitez-vous ? Format AAAA-MM-JJ.');
        return true;
      }
      if (formFlow.step === 'date') {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(msg)) {
          await keynaSay('Date invalide. Exemple : 2026-08-25.');
          return true;
        }
        formFlow.data.date_rdv = msg;
        formFlow.step = 'heure';
        await keynaSay('À quelle heure ? Format HH:MM, par exemple 10:30.');
        return true;
      }
      if (formFlow.step === 'heure') {
        if (!/^\d{2}:\d{2}$/.test(msg)) {
          await keynaSay('Heure invalide. Exemple : 10:30.');
          return true;
        }
        formFlow.data.heure_rdv = msg;
        formFlow.step = 'reason';
        await keynaSay('Quel est le motif du report ?');
        return true;
      }
      if (formFlow.step === 'reason') {
        formFlow.data.reason = msg;
        formFlow.step = 'confirm';
        await keynaSay(
          'Récapitulatif du report :\n'
          + '• Code : ' + formFlow.data.code + '\n'
          + '• Nouvelle date : ' + formFlow.data.date_rdv + ' à ' + formFlow.data.heure_rdv + '\n'
          + '• Motif : ' + formFlow.data.reason
          + '\n\nDeux choix : Annuler, ou Envoyer.',
          [
            { label: 'Annuler', action: 'form_cancel' },
            { label: 'Envoyer', action: 'form_submit', primary: true }
          ]
        );
        return true;
      }
      if (formFlow.step === 'confirm') {
        await keynaSay('Le report n’est pas encore envoyé. Utilisez Envoyer pour confirmer.');
        return true;
      }
      return false;
    }
    async function handleVoyageFlow(text) {
      if (!formFlow || formFlow.type !== 'voyage') return false;
      const msg = String(text || '').trim();
      if (formFlow.step === 'destination') {
        formFlow.data.destination = msg;
        formFlow.step = 'date_depart';
        await keynaSay('Date de départ souhaitée (AAAA-MM-JJ) ?');
        return true;
      }
      if (formFlow.step === 'date_depart') {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(msg)) {
          await keynaSay('Format invalide. Exemple : 2026-09-15');
          return true;
        }
        formFlow.data.date_depart = msg;
        formFlow.step = 'date_retour';
        await keynaSay('Date de retour (AAAA-MM-JJ) ? Ou écrivez « aller simple ».');
        return true;
      }
      if (formFlow.step === 'date_retour') {
        formFlow.data.date_retour = /aller\s*simple/i.test(msg) ? 'Aller simple' : msg;
        formFlow.step = 'passagers';
        await keynaSay('Combien de passagers ?');
        return true;
      }
      if (formFlow.step === 'passagers') {
        formFlow.data.passagers = msg;
        formFlow.step = 'notes';
        await keynaSay('Précisions (classe, bagages…) ? Ou écrivez « non ».');
        return true;
      }
      if (formFlow.step === 'notes') {
        formFlow.data.notes = /^non$/i.test(msg) ? '' : msg;
        formFlow.step = 'confirm';
        await keynaSay(
          'Récapitulatif voyage :\n'
          + '• ' + (displayName() || profile.nom) + '\n'
          + '• Destination : ' + formFlow.data.destination + '\n'
          + '• Départ : ' + formFlow.data.date_depart + ' · Retour : ' + formFlow.data.date_retour + '\n'
          + '• Passagers : ' + formFlow.data.passagers
          + (formFlow.data.notes ? ('\n• Notes : ' + formFlow.data.notes) : '')
          + '\n\nDeux choix : Annuler, ou Envoyer.',
          [
            { label: 'Annuler', action: 'form_cancel' },
            { label: 'Envoyer', action: 'form_submit' }
          ]
        );
        return true;
      }
      if (formFlow.step === 'confirm') {
        await keynaSay('Utilisez Envoyer pour confirmer.');
        return true;
      }
      return false;
    }
    async function handleBourseFlow(text) {
      if (!formFlow || formFlow.type !== 'bourse') return false;
      const msg = String(text || '').trim();
      if (formFlow.step === 'adresse') {
        formFlow.data.adresse = msg;
        formFlow.step = 'date_naissance';
        await keynaSay('Votre date de naissance (AAAA-MM-JJ) ?');
        return true;
      }
      if (formFlow.step === 'date_naissance') {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(msg)) {
          await keynaSay('Format invalide. Exemple : 2000-05-12');
          return true;
        }
        formFlow.data.date_naissance = msg;
        formFlow.step = 'nationalite';
        await keynaSay('Quelle est votre nationalité ?');
        return true;
      }
      if (formFlow.step === 'nationalite') {
        formFlow.data.nationalite = msg;
        formFlow.step = 'niveau';
        await keynaSay('Quel est votre niveau d’études actuel ?');
        return true;
      }
      if (formFlow.step === 'niveau') {
        formFlow.data.niveau = msg;
        formFlow.step = 'pays_souhaite';
        await keynaSay('Dans quel pays souhaitez-vous étudier ?');
        return true;
      }
      if (formFlow.step === 'pays_souhaite') {
        formFlow.data.pays_souhaite = msg;
        formFlow.step = 'message';
        await keynaSay('Un message / motivation courte ? Ou « non ».');
        return true;
      }
      if (formFlow.step === 'message') {
        formFlow.data.message = /^non$/i.test(msg) ? '' : msg;
        formFlow.step = 'confirm';
        await keynaSay(
          'Récapitulatif bourse :\n'
          + '• ' + (displayName() || profile.nom) + '\n'
          + '• ' + profile.email + ' · ' + profile.telephone + '\n'
          + '• Adresse : ' + formFlow.data.adresse + '\n'
          + '• Né(e) le : ' + formFlow.data.date_naissance + '\n'
          + '• Nationalité : ' + formFlow.data.nationalite + '\n'
          + '• Niveau : ' + formFlow.data.niveau + '\n'
          + '• Pays : ' + formFlow.data.pays_souhaite
          + (formFlow.data.message ? ('\n• Message : ' + formFlow.data.message) : '')
          + '\n\nDeux choix : Annuler, ou Envoyer.',
          [
            { label: 'Annuler', action: 'form_cancel' },
            { label: 'Envoyer', action: 'form_submit' }
          ]
        );
        return true;
      }
      if (formFlow.step === 'confirm') {
        await keynaSay('Utilisez Envoyer pour confirmer.');
        return true;
      }
      return false;
    }
    function isFormSubmitSpeech(msg) {
      const t = String(msg || '').trim();
      return /^(envoyer|envoie|envoi|confirmer|oui|yes|ok|d['’]?accord)$/i.test(t)
        || /\b(envoyer|soumettre|valider)\b/i.test(t);
    }
    function isFormCancelSpeech(msg) {
      const t = String(msg || '').trim();
      return /^(annuler|annule|cancel)$/i.test(t)
        || /\bannul(er|e|ation)\b/i.test(t);
    }
    function wantsKeynaToFillForm(msg) {
      const t = String(msg || '');
      return /(à|a)\s+ma\s+place|pour\s+moi|remplis|remplir\s+(le\s+)?formulaire|tu\s+peux\s+le\s+faire|faites[- ]le\s+pour\s+moi|fais[- ]le\s+pour\s+moi/i.test(t);
    }
    function guessFormType(msg) {
      const t = String(msg || '').toLowerCase();
      if (/annul/.test(t) && /rdv|rendez/.test(t)) return 'annulation';
      if (/report|reporter|d[ée]caler/.test(t) && /rdv|rendez/.test(t)) return 'report';
      if (/bourse|scholarship/.test(t)) return 'bourse';
      if (/r[eé]serv|voyage|billet/.test(t)) return 'voyage';
      if (/rendez|prendre\s+rdv|\brdv\b/.test(t)) return 'rdv';
      if (/nif|passeport|immigration|assurance|fret/.test(t)) return 'rdv';
      return '';
    }
    async function handleFormFlow(text) {
      if (!formFlow) return false;
      const msg = String(text || '').trim();
      if (formFlow.step === 'confirm') {
        if (isFormCancelSpeech(msg)) {
          formFlow = null;
          await keynaSay('D’accord, le formulaire n’a pas été envoyé. Comment puis-je vous aider autrement ?');
          return true;
        }
        if (isFormSubmitSpeech(msg)) {
          await submitCurrentForm();
          return true;
        }
        await keynaSay('Deux boutons : Annuler, ou Envoyer.', [
          { label: 'Annuler', action: 'form_cancel' },
          { label: 'Envoyer', action: formFlow.type === 'rdv' ? 'rdv_submit' : 'form_submit' }
        ]);
        return true;
      }
      if (formFlow.type === 'rdv') return handleRdvFlow(text);
      if (formFlow.type === 'annulation') return handleAnnulationFlow(text);
      if (formFlow.type === 'report') return handleReportFlow(text);
      if (formFlow.type === 'voyage') return handleVoyageFlow(text);
      if (formFlow.type === 'bourse') return handleBourseFlow(text);
      return false;
    }
    async function submitCurrentForm() {
      if (!formFlow) return;
      if (formFlow.type === 'rdv') {
        await submitRdvForm();
        return;
      }
      const actionMap = { annulation: 'annulation_submit', report: 'report_submit', voyage: 'voyage_submit', bourse: 'bourse_submit' };
      const action = actionMap[formFlow.type];
      if (!action) return;
      setTyping(true);
      try {
        const body = Object.assign({ action: action, profile: profile }, formFlow.data);
        const res = await fetch('/api/agent-form.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify(body)
        });
        const data = await res.json().catch(function () { return null; });
        setTyping(false);
        if (!data || !data.success) {
          await keynaSay((data && data.message) ? data.message : 'Impossible d’enregistrer pour le moment.');
          return;
        }
        formFlow = null;
        await keynaSay(data.message || 'Demande enregistrée. Merci !', data.url ? [{ label: labelForUrl(data.url), action: 'link', url: data.url }] : null);
      } catch (_) {
        setTyping(false);
        await keynaSay('Erreur réseau lors de l’envoi.');
      }
    }
    async function submitRdvForm() {
      if (!formFlow || formFlow.type !== 'rdv') return;
      setTyping(true);
      try {
        const res = await fetch('/api/agent-form.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({
            action: 'rdv_submit',
            profile: profile,
            objet: formFlow.data.objet,
            date_rdv: formFlow.data.date_rdv,
            heure_rdv: formFlow.data.heure_rdv,
            message: formFlow.data.message || ''
          })
        });
        const data = await res.json().catch(function () { return null; });
        setTyping(false);
        if (!data || !data.success) {
          await keynaSay((data && data.message) ? data.message : 'Impossible d’enregistrer le rendez-vous pour le moment.');
          return;
        }
        formFlow = null;
        await keynaSay(
          pickPhrase([
            'C’est envoyé ✅ Votre rendez-vous est enregistré sous le code ' + data.code + '.',
            'Parfait ! RDV confirmé — code ' + data.code + '. Un conseiller vous recontactera si besoin.'
          ]),
          [
            { label: 'Annulation rendez-vous', action: 'link', url: data.cancel_url || 'https://paisiblefly.com/annulation-rendez-vous' }
          ]
        );
      } catch (_) {
        setTyping(false);
        await keynaSay('Erreur réseau lors de l’envoi du rendez-vous.');
      }
    }
    async function handleProfileInput(text) {
      const msg = String(text || '').trim();
      if (!msg) return true;
      if (profileStep === 'name') {
        profile.nom = msg;
        profileStep = 'email';
        save();
        await keynaSay(pickPhrase({
          fr: ['Merci. Quel est votre adresse e-mail ?', 'Parfait. Indiquez-moi votre e-mail, s’il vous plaît.'],
          en: ['Thank you. What is your email address?', 'Great. Please share your email.'],
          pt: ['Obrigado(a). Qual é o seu e-mail?', 'Perfeito. Indique o seu e-mail.'],
          ar: ['شكرًا. ما هو بريدك الإلكتروني؟']
        }[language] || ['Quel est votre e-mail ?']));
        return true;
      }
      if (profileStep === 'email') {
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(msg)) {
          await keynaSay(pickPhrase([
            'Cet e-mail semble incorrect. Pouvez-vous le ressaisir ? (ex. : nom@gmail.com)',
            'Je n’ai pas bien lu l’e-mail. Merci de le réécrire correctement.'
          ]));
          return true;
        }
        profile.email = msg.toLowerCase();
        profileStep = 'phone';
        save();
        await keynaSay(pickPhrase({
          fr: ['Merci. Votre numéro de téléphone ?', 'Parfait. Quel est votre numéro de téléphone (avec l’indicatif) ?'],
          en: ['Thanks. What is your phone number?', 'Great. Please share your phone number with country code.'],
          pt: ['Obrigado(a). Qual é o seu telefone?', 'Perfeito. Indique o número com indicativo.'],
          ar: ['شكرًا. ما هو رقم هاتفك؟']
        }[language] || ['Votre numéro de téléphone ?']));
        return true;
      }
      if (profileStep === 'phone') {
        profile.telephone = msg;
        profileStep = 'gender';
        save();
        await keynaSay(
          pickPhrase({
            fr: ['Dernière chose : vous êtes…', 'Pour m’adresser à vous correctement, êtes-vous…'],
            en: ['One last detail — you are…', 'To address you properly, are you…'],
            pt: ['Por último: você é…', 'Para me dirigir corretamente, você é…'],
            ar: ['أخيرًا: هل أنت…']
          }[language] || ['Vous êtes…']),
          [
            { label: 'Homme', action: 'gender_homme', primary: true },
            { label: 'Femme', action: 'gender_femme', primary: true }
          ]
        );
        return true;
      }
      if (profileStep === 'gender') {
        if (/^(homme|masculin|monsieur|male|man|homem|رجل)$/i.test(msg)) {
          profile.genre = 'homme';
          profileStep = '';
          save();
          await finishProfile();
          return true;
        }
        if (/^(femme|féminin|feminin|madame|female|woman|mulher|امرأة)$/i.test(msg)) {
          profile.genre = 'femme';
          profileStep = '';
          save();
          await finishProfile();
          return true;
        }
        await keynaSay(
          'Merci de choisir Homme ou Femme avec les boutons ci-dessous.',
          [
            { label: 'Homme', action: 'gender_homme', primary: true },
            { label: 'Femme', action: 'gender_femme', primary: true }
          ]
        );
        return true;
      }
      return false;
    }
    function setComposerEnabled(on) {
      input.disabled = !on;
      sendBtn.disabled = !on;
      const emojiBtn = document.getElementById('pf-emoji-btn');
      const attachBtn = document.getElementById('pf-attach');
      const camBtn = document.getElementById('pf-cam');
      if (emojiBtn) emojiBtn.disabled = !on;
      if (attachBtn) attachBtn.disabled = !on;
      if (camBtn) camBtn.disabled = !on;
      if (!on) {
        try { emojiBox.classList.remove('is-on'); } catch (_) {}
        try { document.getElementById('pf-attach-menu').classList.remove('is-on'); } catch (_) {}
      }
    }
    function langLockMessage() {
      return 'Veuillez d’abord choisir la langue d’assistance pour débloquer le clavier.';
    }
    function absMediaUrl(url) {
      let u = String(url || '').trim();
      if (!u) return '';
      if (/^https?:\/\//i.test(u)) return u;
      if (u.indexOf('//') === 0) return 'https:' + u;
      if (u.charAt(0) === '/') return 'https://paisiblefly.com' + u;
      if (/^api\/agent-kb-file\.php/i.test(u)) return 'https://paisiblefly.com/' + u;
      return u;
    }
    function escHtml(text) {
      return String(text || '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    function twemojiCode(em) {
      const out = [];
      const s = String(em || '');
      for (let i = 0; i < s.length; i++) {
        const cp = s.codePointAt(i);
        if (cp === 0xfe0f) continue;
        out.push(cp.toString(16));
        if (cp > 0xffff) i++;
      }
      return out.join('-');
    }
    function applyTwemoji(el) {
      if (!el) return;
      let re;
      try {
        re = /(?:\p{Extended_Pictographic}(?:\uFE0F|\u200D\p{Extended_Pictographic})*)/gu;
      } catch (_) {
        return;
      }
      function walk(node) {
        if (!node) return;
        if (node.nodeType === 3) {
          const t = node.nodeValue || '';
          if (!re.test(t)) return;
          re.lastIndex = 0;
          const wrap = document.createElement('span');
          wrap.innerHTML = t.replace(re, function (em) {
            const code = twemojiCode(em);
            if (!code) return em;
            return '<img class="pf-twemoji" alt="" draggable="false" src="https://cdn.jsdelivr.net/gh/twitter/twemoji@14.0.2/assets/72x72/' + code + '.png">';
          });
          node.parentNode.replaceChild(wrap, node);
          return;
        }
        if (node.nodeName === 'IMG' || node.nodeName === 'SCRIPT') return;
        const kids = Array.prototype.slice.call(node.childNodes);
        kids.forEach(walk);
      }
      walk(el);
    }
    function normalizePfUrl(url) {
      let u = String(url || '').trim();
      u = u.replace(/[),.;!?]+$/g, '');
      u = u.replace(/^http:\/\//i, 'https://');
      u = u.replace(/\/$/, '');
      return u;
    }
    function sanitizeAiText(text) {
      let t = String(text || '');
      t = t.replace(/!\[[^\]]*\]\([^)]+\)/g, '');
      t = t.replace(/https?:\/\/[^\s<>"']*agent-kb-file\.php[^\s<>"']*/gi, '');
      t = t.replace(/\/?api\/agent-kb-file\.php[^\s<>"']*/gi, '');
      t = t.replace(/\[\[\/?EMPH(?:CODE)?\]\]/gi, '');
      t = t.replace(/<\/?[a-zA-Z][^>]*>/g, '');
      t = t.replace(/&lt;\/?[a-zA-Z][^&]*&gt;/gi, '');
      t = t.replace(/["']?\s*(?:class|data-pf-url|href|target|rel)\s*=\s*("[^"]*"|'[^']*'|[^\s>"']+)/gi, '');
      t = t.replace(/\s*\/?>/g, ' ');
      t = t.replace(/<[^>]+>/g, '');
      t = t.replace(/\bOuvrir\b\s*(?=\s*(https?:\/\/|class=|data-pf-url=))/gi, '');
      t = t.replace(/\bOuvrir\b(?=\s*$)/gim, '');
      t = t.replace(/\s*(êtes[-\s]?vous satisfait[^.?!！？\n]*[.?!]?\s*)+/gi, ' ');
      t = t.replace(/\s*(are you satisfied[^.?!！？\n]*[.?!]?\s*)+/gi, ' ');
      t = t.replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n');
      t = t.replace(/[ \t]{2,}/g, ' ');
      return t.trim();
    }
    function labelForUrl(url) {
      const u = normalizePfUrl(url).toLowerCase();
      if (URL_TO_LABEL[u]) return URL_TO_LABEL[u];
      const noPhp = u.replace(/\.php$/i, '');
      if (URL_TO_LABEL[noPhp]) return URL_TO_LABEL[noPhp];
      try {
        const path = u.replace(/^https?:\/\/(www\.)?paisiblefly\.com/i, '').replace(/^\//, '');
        const slug = path.split(/[?#]/)[0];
        for (let i = 0; i < SITE_LINKS.length; i++) {
          const su = SITE_LINKS[i].url.toLowerCase();
          if (su.indexOf('/' + slug) !== -1 || su.endsWith('/' + slug) || su.endsWith('/' + slug + '.php')) {
            return SITE_LINKS[i].label;
          }
        }
        if (slug) {
          const pretty = slug.replace(/[-_]+/g, ' ').replace(/\.php$/i, '');
          return pretty.replace(/\b\w/g, function (c) { return c.toUpperCase(); });
        }
      } catch (_) {}
      return 'Paisible Fly';
    }
    function openPfUrl(url) {
      const u = normalizePfUrl(url);
      if (!u) return;
      try {
        const path = u.replace(/^https?:\/\/(www\.)?paisiblefly\.com/i, '');
        const slug = path.replace(/^\//, '').split(/[?#]/)[0].replace(/\.php$/i, '');
        if (PF_IN_IFRAME && window.parent && typeof window.parent.showIframe === 'function' && IFRAME_SLUGS[slug]) {
          window.parent.showIframe(IFRAME_SLUGS[slug]);
          return;
        }
      } catch (_) {}
      window.open(u, '_blank', 'noopener');
    }
    function mapOutsideTags(html, fn) {
      return String(html || '').split(/(<[^>]+>)/g).map(function (part) {
        if (!part || part.charAt(0) === '<') return part;
        return fn(part);
      }).join('');
    }
    function emphasizeImportant(html) {
      let out = String(html || '');
      out = mapOutsideTags(out, function (t) {
        t = t.replace(/\*\*([^*]+)\*\*/g, '[[EMPH]]$1[[/EMPH]]');
        t = t.replace(/\b((?:RDV|DV|PS|PP|PB|B|T|N|V)-\d{3}-\d{3})\b/gi, '[[EMPHCODE]]$1[[/EMPHCODE]]');
        t = t.replace(/\b(\d{4}-\d{2}-\d{2})\b/g, '[[EMPH]]$1[[/EMPH]]');
        t = t.replace(/\b(\d{1,2}\/\d{1,2}\/\d{2,4})\b/g, '[[EMPH]]$1[[/EMPH]]');
        t = t.replace(/\b(\d{1,2}:\d{2})\b/g, '[[EMPH]]$1[[/EMPH]]');
        t = t.replace(/\b(\d{1,3}\s*%)\b/g, '[[EMPH]]$1[[/EMPH]]');
        t = t.replace(/\b(\d+(?:[.,]\d+)?\s*(?:USD|\$|€|EUR))\b/gi, '[[EMPH]]$1[[/EMPH]]');
        t = t.replace(
          /\b(Candidat|Client|Demandeur|Nom(?:\s+complet)?|Objet|D[eé]cision|Statut|Date|Heure|Score(?:\s+profil)?)\s*:\s*([^\n[<]+)/gi,
          function (_, lab, val) {
            return lab + ' : [[EMPH]]' + String(val).trim() + '[[/EMPH]]';
          }
        );
        return t;
      });
      out = out.replace(/\[\[EMPHCODE\]\]([\s\S]*?)\[\[\/EMPHCODE\]\]/g, '<strong class="pf-emph pf-emph-code">$1</strong>');
      out = out.replace(/\[\[EMPH\]\]([\s\S]*?)\[\[\/EMPH\]\]/g, '<strong class="pf-emph">$1</strong>');
      return out;
    }
    function linkify(text) {
      let html = escHtml(sanitizeAiText(text));
      const usedUrls = {};

      /* Markdown image ![alt](url) → <img> */
      html = html.replace(/!\[([^\]]*)\]\(([^)]+)\)/g, function (_, alt, inner) {
        const url = absMediaUrl(String(inner || '').trim());
        if (!url || !/\.(jpe?g|png|gif|webp)(\?|$)/i.test(url) && url.indexOf('agent-kb-file') < 0) {
          return escHtml(alt || '');
        }
        return '<img class="pf-media" src="' + escHtml(url) + '" alt="' + escHtml(alt || 'Offre') + '" style="max-width:100%;border-radius:10px;display:block;margin:6px 0" />';
      });

      /* Markdown [label](url) — le label visible = nom de page, jamais « Ouvrir » */
      html = html.replace(/\[([^\]]+)\]\(([^)]+)\)/g, function (_, label, inner) {
        const raw = String(inner || '').trim();
        let url = '';
        if (/^https?:\/\//i.test(raw) || raw.indexOf('/api/') === 0) {
          url = absMediaUrl(normalizePfUrl(raw));
        } else {
          const hit = SITE_LINKS.find(function (s) {
            return s.label.toLowerCase() === raw.toLowerCase()
              || s.label.toLowerCase() === String(label).toLowerCase()
              || (s.aliases || []).some(function (a) { return a.toLowerCase() === raw.toLowerCase(); });
          });
          if (hit) url = hit.url;
        }
        if (!url) return escHtml(label);
        if (/agent-kb-file|\.(jpe?g|png|gif|webp)(\?|$)/i.test(url)) {
          return '<img class="pf-media" src="' + escHtml(url) + '" alt="' + escHtml(label || 'Offre') + '" style="max-width:100%;border-radius:10px;display:block;margin:6px 0" />';
        }
        let nice = String(label || '').trim();
        if (!nice || /^ouvrir$/i.test(nice)) nice = labelForUrl(url);
        const key = url.toLowerCase();
        if (usedUrls[key]) return escHtml(nice);
        usedUrls[key] = true;
        return '<a href="' + escHtml(url) + '" class="pf-inline-link" data-pf-url="' + escHtml(url) + '">' + escHtml(nice) + '</a>';
      });

      /* 1) URL paisiblefly → libellé de page (Rendez-vous, Bourse…) */
      html = html.replace(/https?:\/\/(?:www\.)?paisiblefly\.com\/[^\s<&"']+/gi, function (raw) {
        const url = absMediaUrl(normalizePfUrl(raw.replace(/&quot;.*$/i, '').replace(/&amp;/g, '&')));
        if (!url) return '';
        if (/agent-kb-file|\.(jpe?g|png|gif|webp)(\?|$)/i.test(url)) {
          return '<img class="pf-media" src="' + escHtml(url) + '" alt="Offre" style="max-width:100%;border-radius:10px;display:block;margin:6px 0" />';
        }
        const key = url.toLowerCase();
        const label = labelForUrl(url);
        if (usedUrls[key]) return '';
        usedUrls[key] = true;
        return '<a href="' + escHtml(url) + '" class="pf-inline-link" data-pf-url="' + escHtml(url) + '">' + escHtml(label) + '</a>';
      });

      /* 2) Autres URL http(s) */
      html = html.replace(/(^|[^"'>])(https?:\/\/[^\s<&"']+)/gi, function (m, pre, raw) {
        if (/paisiblefly\.com/i.test(raw)) return m;
        const url = normalizePfUrl(raw);
        return pre + '<a href="' + escHtml(url) + '" class="pf-inline-link" data-pf-url="' + escHtml(url) + '" target="_blank" rel="noopener">' + escHtml(url) + '</a>';
      });

      /* 3) Libellés officiels (plus longs d’abord) */
      SITE_LINKS.slice().sort(function (a, b) { return b.label.length - a.label.length; }).forEach(function (s) {
        const phrase = s.label;
        const re = new RegExp('(?![^<]*>)(?!<a\\b[^>]*>)(' + phrase.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')(?![^<]*<\\/a>)', 'gi');
        html = html.replace(re, function (match) {
          const key = s.url.toLowerCase();
          if (usedUrls[key]) return match;
          usedUrls[key] = true;
          return '<a href="' + escHtml(s.url) + '" class="pf-inline-link" data-pf-url="' + escHtml(s.url) + '">' + match + '</a>';
        });
      });

      return emphasizeImportant(html);
    }
    function plainTextForTts(text) {
      let t = sanitizeAiText(text);
      t = t.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '$1');
      t = t.replace(/https?:\/\/[^\s]+/gi, '');
      t = t.replace(/\*\*/g, '');
      /* Ne pas lire le markdown / délimiteurs (ex. . ### | ) */
      t = t.replace(/^#{1,6}\s+/gm, '');
      t = t.replace(/#{1,}/g, ' ');
      t = t.replace(/\|/g, ' ');
      t = t.replace(/[`*_~]+/g, '');
      t = t.replace(/^\s*[-•]\s+/gm, '');
      t = t.replace(/(^|[\s])[\.\#\|]{1,}(?=[\s]|$)/g, ' ');
      /* Ne pas lire les emojis / pictogrammes */
      try {
        t = t.replace(/[\u{1F300}-\u{1FAFF}]/gu, '');
        t = t.replace(/[\u{2600}-\u{27BF}]/gu, '');
        t = t.replace(/[\u{FE0F}\u{200D}]/gu, '');
      } catch (_) {
        t = t.replace(/[\uD800-\uDBFF][\uDC00-\uDFFF]/g, '');
      }
      t = t.replace(/\s+/g, ' ').trim();
      t = t.replace(/^[\.\#\|,\-;:]+/, '').replace(/[\.\#\|]+$/, '').trim();
      return t;
    }
    function syncAutoReadUi() {
      document.body.classList.toggle('pf-auto-read', !!autoReadOn);
      const btn = document.getElementById('pf-menu-autoread');
      if (btn) {
        btn.textContent = autoReadOn ? 'Lecture automatique : on' : 'Lecture automatique : off';
        btn.classList.toggle('is-active', !!autoReadOn);
      }
      if (autoReadOn) {
        document.querySelectorAll('.pf-listen').forEach(function (el) { el.remove(); });
      } else {
        document.querySelectorAll('.pf-bubble[data-tts-text]').forEach(function (bubble) {
          const meta = bubble.querySelector('.pf-meta');
          const txt = bubble.getAttribute('data-tts-text') || '';
          if (meta && txt && !meta.querySelector('.pf-listen')) {
            attachListenButton(meta, txt);
          }
        });
      }
      try { sessionStorage.setItem('pf_assist_autoread', autoReadOn ? '1' : '0'); } catch (_) {}
    }
    function setAutoRead(on) {
      autoReadOn = !!on;
      syncAutoReadUi();
      showToast(autoReadOn
        ? 'Lecture automatique activée'
        : 'Lecture automatique désactivée');
    }
    function chunkTtsText(text, maxLen) {
      const src = String(text || '').trim();
      if (!src) return [];
      const max = Math.max(80, maxLen || 180);
      const parts = [];
      let buf = '';
      const sentences = src.split(/(?<=[.!?…:;])\s+/);
      const pushBuf = function () {
        const piece = buf.trim();
        if (piece) parts.push(piece);
        buf = '';
      };
      sentences.forEach(function (s) {
        if ((buf + ' ' + s).trim().length <= max) {
          buf = (buf ? buf + ' ' : '') + s;
          return;
        }
        pushBuf();
        if (s.length <= max) {
          buf = s;
          return;
        }
        let i = 0;
        while (i < s.length) {
          parts.push(s.slice(i, i + max));
          i += max;
        }
      });
      pushBuf();
      return parts;
    }
    let ttsAudioEl = null;
    let ttsSpeakingBtn = null;
    let ttsGen = 0;
    let ttsCtxSource = null;
    let ttsCtxGain = null;
    let speechKillIv = null;
    function callSessionLive(session) {
      return !!session && !!voiceCall && voiceCall.callSession === session && !!voiceCall.active && !voiceCall.ending;
    }
    function killSpeechSynthesis() {
      try {
        if (speechKillIv) {
          clearInterval(speechKillIv);
          speechKillIv = null;
        }
      } catch (_) {}
      try {
        const s = window.speechSynthesis;
        if (!s) return;
        s.cancel();
        if (typeof s.pause === 'function') s.pause();
        let n = 0;
        speechKillIv = setInterval(function () {
          try { s.cancel(); } catch (_) {}
          n += 1;
          if (n > 14) {
            clearInterval(speechKillIv);
            speechKillIv = null;
          }
        }, 40);
      } catch (_) {}
    }
    function stopTtsPlayback() {
      ttsGen += 1;
      killSpeechSynthesis();
      if (ttsAudioEl) {
        try { ttsAudioEl.pause(); } catch (_) {}
        try { ttsAudioEl.muted = true; } catch (_) {}
        try { ttsAudioEl.src = ''; } catch (_) {}
        try { ttsAudioEl.srcObject = null; } catch (_) {}
        ttsAudioEl = null;
      }
      try {
        if (ttsCtxGain) {
          ttsCtxGain.gain.value = 0;
          ttsCtxGain.disconnect();
        }
      } catch (_) {}
      try {
        if (ttsCtxSource) {
          ttsCtxSource.stop();
          ttsCtxSource.disconnect();
        }
      } catch (_) {}
      ttsCtxSource = null;
      ttsCtxGain = null;
      if (ttsSpeakingBtn) {
        ttsSpeakingBtn.classList.remove('is-playing');
        ttsSpeakingBtn.setAttribute('aria-label', 'Écouter le message');
        ttsSpeakingBtn.innerHTML = '<i class="fa-solid fa-volume-high"></i>';
        ttsSpeakingBtn = null;
      }
    }
    function speechLocale(code) {
      const map = {
        fr: 'fr-FR', en: 'en-US', pt: 'pt-PT', ar: 'ar-SA', es: 'es-ES',
        de: 'de-DE', it: 'it-IT', nl: 'nl-NL', sw: 'sw-KE', ln: 'ln-CD',
        ru: 'ru-RU', zh: 'zh-CN', ja: 'ja-JP', ko: 'ko-KR', tr: 'tr-TR',
        hi: 'hi-IN', pl: 'pl-PL', ro: 'ro-RO', uk: 'uk-UA', sv: 'sv-SE',
        el: 'el-GR', he: 'he-IL', th: 'th-TH', vi: 'vi-VN', id: 'id-ID',
        ms: 'ms-MY', tl: 'fil-PH'
      };
      const base = String(code || 'fr').toLowerCase().slice(0, 2);
      return map[base] || (base + '-' + base.toUpperCase());
    }
    function pickFemaleVoiceForLanguage(code) {
      if (!window.speechSynthesis) return null;
      const voices = window.speechSynthesis.getVoices() || [];
      const base = String(code || 'fr').toLowerCase().slice(0, 2);
      if (base === 'fr' && String(KEYNA_VOICE || '').indexOf('system:') === 0) {
        const want = String(KEYNA_VOICE).slice(7).toLowerCase();
        const exact = voices.find(function (v) {
          return String(v.name || '').toLowerCase() === want;
        });
        if (exact) return exact;
      }
      const prefer = ['denise', 'hortense', 'julie', 'marie', 'amelie', 'amélie', 'google français', 'microsoft julie', 'microsoft hortense', 'natural', 'neural'];
      const matching = voices.filter(function (v) {
        const lang = String(v.lang || '').toLowerCase();
        return lang.indexOf(base) === 0;
      });
      let best = null;
      let bestScore = -1;
      matching.forEach(function (v) {
        const name = String(v.name || '').toLowerCase();
        let score = 1;
        prefer.forEach(function (h, i) {
          if (name.indexOf(h) >= 0) score = Math.max(score, 100 - i);
        });
        if (/male|homme|paul|thomas|claude|hugo/i.test(name) && !/female|femme|julie|denise|hortense|marie|amel/i.test(name)) {
          score -= 40;
        }
        if (score > bestScore) {
          bestScore = score;
          best = v;
        }
      });
      return best || matching[0] || null;
    }
    function ttsRateForVoice() {
      const v = String(KEYNA_VOICE || 'server-default');
      if (v === 'female-douce') return 0.96;
      if (v === 'female-claire') return 1.04;
      if (v === 'female-dynamique') return 1.12;
      if (v === 'female-posee') return 0.92;
      if (v === 'female-chaleureuse') return 1.0;
      if (voiceCall && voiceCall.active) return 1.14;
      return 1.08;
    }
    function ttsPitchForVoice() {
      const v = String(KEYNA_VOICE || 'server-default');
      if (v === 'female-douce') return 1.05;
      if (v === 'female-claire') return 1.08;
      if (v === 'female-dynamique') return 1.02;
      if (v === 'female-posee') return 0.98;
      if (v === 'female-chaleureuse') return 1.06;
      return 1.02;
    }
    function playBlobAudio(blob) {
      return new Promise(function (resolve) {
        const start = async function () {
          const session = voiceCall && voiceCall.callSession;
          if (session && !callSessionLive(session)) {
            resolve(false);
            return;
          }
          try {
            await unlockCallAudio();
            const ctx = voiceCall && voiceCall.audioCtx;
            if (ctx && ctx.state !== 'closed') {
              if (ctx.state === 'suspended') await ctx.resume();
              const ab = await blob.arrayBuffer();
              if (session && !callSessionLive(session)) {
                resolve(false);
                return;
              }
              const audioBuf = await ctx.decodeAudioData(ab.slice(0));
              const src = ctx.createBufferSource();
              const g = ctx.createGain();
              g.gain.value = isMobileCall ? 3.2 : 1.35;
              src.buffer = audioBuf;
              src.connect(g);
              const out = wireCallOutput();
              g.connect(out || ctx.destination);
              ttsCtxSource = src;
              ttsCtxGain = g;
              let done = false;
              const finish = function (ok) {
                if (done) return;
                done = true;
                if (ttsCtxSource === src) ttsCtxSource = null;
                resolve(!!ok);
              };
              src.onended = function () { finish(true); };
              src.start(0);
              setTimeout(function () { finish(true); }, Math.ceil((audioBuf.duration || 1) * 1000) + 400);
              return;
            }
          } catch (_) {}
          try {
            const url = URL.createObjectURL(blob);
            const a = new Audio(url);
            a.setAttribute('playsinline', 'true');
            a.setAttribute('webkit-playsinline', 'true');
            a.volume = 1;
            ttsAudioEl = a;
            let done = false;
            const finish = function (ok) {
              if (done) return;
              done = true;
              try { URL.revokeObjectURL(url); } catch (_) {}
              if (ttsAudioEl === a) ttsAudioEl = null;
              resolve(!!ok);
            };
            a.onended = function () { finish(true); };
            a.onerror = function () { finish(false); };
            const p = a.play();
            if (p && typeof p.then === 'function') p.catch(function () { finish(false); });
          } catch (_) {
            resolve(false);
          }
        };
        start();
      });
    }
    async function playBlobViaCallSpeaker(blob) {
      try {
        const session = voiceCall.callSession;
        if (!callSessionLive(session)) return false;
        if (typeof unlockCallAudio === 'function') await unlockCallAudio();
        if (!callSessionLive(session)) return false;
        const ctx = voiceCall && voiceCall.audioCtx;
        if (!ctx || ctx.state === 'closed') return false;
        if (ctx.state === 'suspended') await ctx.resume();
        const out = typeof wireCallOutput === 'function' ? wireCallOutput() : null;
        const ab = await blob.arrayBuffer();
        if (!callSessionLive(session)) return false;
        const copy = ab.slice(0);
        const audioBuf = await new Promise(function (res, rej) {
          const p = ctx.decodeAudioData(copy, res, rej);
          if (p && typeof p.then === 'function') p.then(res).catch(rej);
        });
        if (!callSessionLive(session)) return false;
        const gen = ttsGen;
        return await new Promise(function (resolve) {
          if (!callSessionLive(session) || gen !== ttsGen) {
            resolve(false);
            return;
          }
          const src = ctx.createBufferSource();
          const g = ctx.createGain();
          const loud = isMobileCall ? 3.6 : 1.7;
          g.gain.value = (voiceCall.speakerOn !== false) ? loud : 0.7;
          src.buffer = audioBuf;
          try {
            const rate = typeof ttsRateForVoice === 'function' ? ttsRateForVoice() : 1;
            src.playbackRate.value = Math.max(0.85, Math.min(1.25, Number(rate) || 1));
          } catch (_) {}
          src.connect(g);
          if (out) g.connect(out);
          else g.connect(ctx.destination);
          ttsCtxSource = src;
          ttsCtxGain = g;
          let done = false;
          const finish = function (ok) {
            if (done) return;
            done = true;
            if (ttsCtxSource === src) ttsCtxSource = null;
            if (ttsCtxGain === g) ttsCtxGain = null;
            resolve(!!ok);
          };
          src.onended = function () { finish(true); };
          try {
            src.start(0);
          } catch (_) {
            finish(false);
            return;
          }
          const ms = Math.max(800, Math.ceil((audioBuf.duration || 1) * 1000) + 500);
          setTimeout(function () {
            if (gen !== ttsGen || !callSessionLive(session)) { finish(false); return; }
            finish(true);
          }, ms);
        });
      } catch (_) {
        return false;
      }
    }
    async function fetchTtsBlob(chunk, tl, gen, session) {
      try {
        const fd = new FormData();
        fd.append('text', chunk);
        fd.append('lang', tl);
        fd.append('voice', String(KEYNA_VOICE || 'oa:nova'));
        fd.append('model', 'tts-1');
        const res = await fetch(TTS_URL, {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
          cache: 'no-store',
          headers: { Accept: 'audio/mpeg,application/json' }
        });
        if (!res.ok) return null;
        const ctype = String(res.headers.get('Content-Type') || '');
        if (ctype.indexOf('application/json') >= 0) return null;
        if (gen !== ttsGen) return null;
        if (session && !callSessionLive(session)) return null;
        const blob = await res.blob();
        if (!blob || blob.size < 64) return null;
        return blob;
      } catch (_) {
        return null;
      }
    }
    async function speakViaServerTts(text, lang, warmup) {
      const session = voiceCall && voiceCall.callSession;
      const chunks = chunkTtsText(text, session ? 110 : 220);
      if (!chunks.length) return false;
      const tl = (String(lang || 'fr').toLowerCase().slice(0, 2) || 'fr');
      const gen = ttsGen;
      let pending = (warmup && warmup.gen === gen && warmup.chunk0 === chunks[0] && warmup.promise)
        ? warmup.promise
        : fetchTtsBlob(chunks[0], tl, gen, session);
      for (let i = 0; i < chunks.length; i++) {
        if (gen !== ttsGen) return false;
        if (session && !callSessionLive(session)) return false;
        if (i + 1 < chunks.length) {
          const nxt = fetchTtsBlob(chunks[i + 1], tl, gen, session);
          const blob = await pending;
          pending = nxt;
          if (!blob) return i > 0;
          if (gen !== ttsGen) return false;
          const ok = await playBlobAudio(blob);
          if (!ok) return false;
        } else {
          const blob = await pending;
          if (!blob) return i > 0;
          if (gen !== ttsGen) return false;
          const ok = await playBlobAudio(blob);
          if (!ok) return false;
        }
      }
      return true;
    }
    function speakViaSpeechSynthesis(text, lang) {
      return new Promise(function (resolve) {
        try {
          if (!window.speechSynthesis) { resolve(false); return; }
          const run = function () {
            try {
              window.speechSynthesis.cancel();
              const chunks = chunkTtsText(text, 160);
              if (!chunks.length) { resolve(false); return; }
              const activeLang = String(lang || language || 'fr').toLowerCase().slice(0, 2);
              const voice = pickFemaleVoiceForLanguage(activeLang);
              const gen = ttsGen;
              const session = voiceCall && voiceCall.callSession;
              let idx = 0;
              const speakNext = function () {
                if (gen !== ttsGen) { resolve(false); return; }
                if (session && !callSessionLive(session)) { resolve(false); return; }
                if (idx >= chunks.length) { resolve(true); return; }
                const u = new SpeechSynthesisUtterance(chunks[idx++]);
                u.lang = (voice && voice.lang) || speechLocale(activeLang);
                u.rate = ttsRateForVoice();
                u.pitch = ttsPitchForVoice();
                u.volume = 1;
                if (voice) u.voice = voice;
                u.onend = function () { speakNext(); };
                u.onerror = function () {
                  if (idx >= chunks.length) resolve(true);
                  else speakNext();
                };
                window.speechSynthesis.speak(u);
              };
              speakNext();
            } catch (_) { resolve(false); }
          };
          if ((window.speechSynthesis.getVoices() || []).length) run();
          else {
            window.speechSynthesis.onvoiceschanged = function () {
              window.speechSynthesis.onvoiceschanged = null;
              run();
            };
            setTimeout(run, 400);
          }
        } catch (_) { resolve(false); }
      });
    }
    function speakCallFiller() {
      /* Désactivé : pas de voix « D’accord / Je vois » pendant l’appel. */
      return;
    }
    async function speakMessage(text, lang, btn, warmup) {
      const plain = plainTextForTts(text);
      if (!plain) return false;
      const session = voiceCall && voiceCall.callSession;
      const fromCall = !!session;
      if (fromCall && !callSessionLive(session)) return false;
      if (btn && ttsSpeakingBtn === btn) {
        stopTtsPlayback();
        voiceCall.speaking = false;
        return false;
      }
      if (!warmup || warmup.gen !== ttsGen) {
        stopTtsPlayback();
      }
      ttsSpeakingBtn = btn || null;
      voiceCall.speaking = true;
      voiceCall.interruptSaid = false;
      if (voiceCall.active) {
        stopSpeechRecognition();
        holdMicWhileKeynaSpeaks(true);
      }
      if (btn) {
        btn.classList.add('is-playing');
        btn.setAttribute('aria-label', 'Arrêter la lecture');
        btn.innerHTML = '<i class="fa-solid fa-stop"></i>';
      }
      let ok = false;
      try {
        if (!fromCall || callSessionLive(session)) {
          ok = await speakViaServerTts(plain, lang || language || 'fr', warmup);
        }
      } catch (_) {
        ok = false;
      }
      if (!ok && (!fromCall || callSessionLive(session))) {
        try {
          ok = await speakViaSpeechSynthesis(plain, lang || language || 'fr');
        } catch (_) {
          ok = false;
        }
      }
      voiceCall.speaking = false;
      voiceCall.listenAfter = Date.now() + (fromCall ? 220 : 400);
      if (voiceCall.active) holdMicWhileKeynaSpeaks(false);
      if (btn && ttsSpeakingBtn === btn) {
        btn.classList.remove('is-playing');
        btn.setAttribute('aria-label', 'Écouter le message');
        btn.innerHTML = '<i class="fa-solid fa-volume-high"></i>';
        ttsSpeakingBtn = null;
      } else if (!btn) {
        ttsSpeakingBtn = null;
      }
      return ok;
    }
    function attachListenButton(metaEl, text) {
      if (!metaEl || !text || autoReadOn) return;
      if (metaEl.querySelector('.pf-listen')) return;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'pf-listen';
      btn.setAttribute('aria-label', 'Écouter le message');
      btn.title = 'Écouter';
      btn.innerHTML = '<i class="fa-solid fa-volume-high"></i>';
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        speakMessage(text, language || 'fr', btn);
      });
      metaEl.insertBefore(btn, metaEl.firstChild);
    }
    function isOfficialPfUrl(url) {
      const raw = String(url || '');
      if (/agent-kb-file\.php/i.test(raw)) return true;
      const u = normalizePfUrl(raw).toLowerCase().replace(/\/$/, '').replace(/\.php$/i, '');
      if (/\/assistance(-call)?$/i.test(u)) return true;
      return SITE_LINKS.some(function (s) {
        const su = normalizePfUrl(s.url).toLowerCase().replace(/\/$/, '').replace(/\.php$/i, '');
        return su === u;
      });
    }
    function extractLinkButtons(text, existing) {
      const out = [];
      const seen = {};
      (existing || []).forEach(function (b) {
        if (!b) return;
        const a = String(b.action || 'link');
        const u = String(b.url || b.image || '').toLowerCase().replace(/\/$/, '');
        const key = (a === 'link' || a === 'show_image') ? (a + ':' + u) : (a + ':' + u + ':' + String(b.label || '').toLowerCase() + ':' + String(b.code || ''));
        if (seen[key]) return;
        seen[key] = true;
        out.push(b);
      });
      const urls = String(text || '').match(/https?:\/\/(?:www\.)?paisiblefly\.com\/[^\s)\]\"\'<>]+/gi) || [];
      urls.forEach(function (raw) {
        const url = normalizePfUrl(raw);
        if (!isOfficialPfUrl(url)) return;
        const key = 'link:' + url.toLowerCase().replace(/\/$/, '');
        if (seen[key]) return;
        const lab = labelForUrl(url);
        const alreadyNamed = new RegExp('\\b' + lab.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\b', 'i').test(String(text || ''));
        if (alreadyNamed) {
          seen[key] = true;
          return;
        }
        seen[key] = true;
        out.push({ label: lab, url: url, action: 'link' });
      });
      return out;
    }
    function addActions(row, buttons) {
      if (!buttons || !buttons.length) return;
      let wrap = row.querySelector('.pf-actions');
      if (!wrap) {
        wrap = document.createElement('div');
        wrap.className = 'pf-actions';
        row.appendChild(wrap);
      } else {
        wrap.innerHTML = '';
      }
      buttons.forEach(function (b) {
        const label = (b && b.label) ? String(b.label) : '';
        if (!label) return;
        const action = (b.action || 'link');
        if (action === 'show_image' && (b.url || b.image)) {
          const imgBtn = document.createElement('button');
          imgBtn.type = 'button';
          imgBtn.className = 'pf-offer-img-btn';
          const thumb = document.createElement('img');
          thumb.src = absMediaUrl(b.image || b.url);
          thumb.alt = '';
          thumb.style.cssText = 'width:72px;height:72px;object-fit:cover;border-radius:10px;display:block;margin:0 auto 4px';
          imgBtn.appendChild(thumb);
          imgBtn.appendChild(document.createTextNode(label));
          imgBtn.addEventListener('click', function () { handleAction('show_image', b); });
          wrap.appendChild(imgBtn);
          return;
        }
        const el = (action === 'link' && b.url) ? document.createElement('a') : document.createElement('button');
        if (el.tagName === 'A') {
          el.href = b.url;
          el.target = '_blank';
          el.rel = 'noopener';
          el.addEventListener('click', function (e) {
            e.preventDefault();
            openPfUrl(b.url);
          });
        } else {
          el.type = 'button';
          if (b.primary || action === 'gender_homme' || action === 'gender_femme') {
            el.classList.add('pf-action-primary');
          }
          el.addEventListener('click', function () { handleAction(action, b); });
        }
        if (action === 'lang' && b.flag) {
          const img = document.createElement('img');
          img.className = 'pf-lang-flag';
          img.src = b.flag;
          img.alt = '';
          el.appendChild(img);
          el.appendChild(document.createTextNode(' ' + label));
        } else {
          el.textContent = label;
        }
        wrap.appendChild(el);
      });
    }
    function setReplyTo(side, text, authorName) {
      const name = String(authorName || (side === 'out' ? 'Vous' : 'Keyna')).trim() || (side === 'out' ? 'Vous' : 'Keyna');
      replyTo = { side: side, text: String(text || '').slice(0, 800), name: name };
      if (replyNameEl) replyNameEl.textContent = name;
      if (replyTxt) replyTxt.textContent = replyTo.text;
      if (replyBar) replyBar.classList.add('is-on');
      pfNotifyHeight();
    }
    function clearReplyTo() {
      replyTo = null;
      if (replyBar) replyBar.classList.remove('is-on');
      if (replyTxt) replyTxt.textContent = '';
      if (replyNameEl) replyNameEl.textContent = '';
    }
    function bindSwipeReply(row, side, text, authorName) {
      let startX = 0;
      let startY = 0;
      let dragging = false;
      const author = authorName || (side === 'out' ? 'Vous' : 'Keyna');
      row.addEventListener('touchstart', function (e) {
        if (!e.touches || !e.touches[0]) return;
        startX = e.touches[0].clientX;
        startY = e.touches[0].clientY;
        dragging = true;
        row.style.transition = 'none';
      }, { passive: true });
      row.addEventListener('touchmove', function (e) {
        if (!dragging || !e.touches || !e.touches[0]) return;
        const dx = e.touches[0].clientX - startX;
        const dy = e.touches[0].clientY - startY;
        if (Math.abs(dy) > Math.abs(dx)) return;
        if (dx > 0 && dx < 90) row.style.transform = 'translateX(' + dx + 'px)';
      }, { passive: true });
      row.addEventListener('touchend', function (e) {
        if (!dragging) return;
        dragging = false;
        const t = (e.changedTouches && e.changedTouches[0]) ? e.changedTouches[0] : null;
        const dx = t ? (t.clientX - startX) : 0;
        row.style.transition = 'transform .18s ease';
        row.style.transform = '';
        if (dx > 56) setReplyTo(side, text, author);
      });
      row.addEventListener('dblclick', function () {
        setReplyTo(side, text, author);
      });
    }
    function appendQuoteBlock(bubble, reply) {
      if (!reply || !reply.text) return;
      const q = document.createElement('div');
      q.className = 'pf-quote';
      const qName = document.createElement('div');
      qName.className = 'pf-quote-name';
      qName.textContent = reply.name || (reply.side === 'out' ? 'Vous' : 'Keyna');
      const qText = document.createElement('div');
      qText.className = 'pf-quote-text';
      qText.textContent = String(reply.text || '').slice(0, 280);
      q.appendChild(qName);
      q.appendChild(qText);
      bubble.appendChild(q);
    }
    function addBubble(side, text, extra) {
      const row = document.createElement('div');
      row.className = 'pf-row ' + side;
      row.setAttribute('data-mid', 'm' + (++msgSeq));
      const b = document.createElement('div');
      b.className = 'pf-bubble' + (extra && extra.human ? ' is-human' : '');
      if (extra && extra.human) {
        const who = document.createElement('div');
        who.className = 'pf-who';
        who.textContent = extra.agentName || 'Conseiller Paisible Fly';
        b.appendChild(who);
      }
      if (extra && extra.reply) {
        appendQuoteBlock(b, extra.reply);
      }
      if (extra && extra.audioUrl) {
        const wrap = document.createElement('div');
        wrap.className = 'pf-audio-msg';
        const playBtn = document.createElement('button');
        playBtn.type = 'button';
        playBtn.className = 'pf-audio-play';
        playBtn.innerHTML = '<i class="fa-solid fa-play"></i>';
        const wave = document.createElement('div');
        wave.className = 'pf-audio-wave';
        for (let i = 0; i < 18; i++) {
          const bar = document.createElement('i');
          bar.style.setProperty('--h', String(20 + Math.floor(Math.random() * 60)));
          wave.appendChild(bar);
        }
        const dur = document.createElement('span');
        dur.className = 'pf-audio-dur';
        dur.textContent = extra.audioDur || '0:00';
        const audio = document.createElement('audio');
        audio.preload = 'metadata';
        audio.src = extra.audioUrl;
        audio.addEventListener('loadedmetadata', function () {
          if (isFinite(audio.duration) && audio.duration > 0) {
            dur.textContent = formatAudioTime(audio.duration);
          }
        });
        playBtn.addEventListener('click', function () {
          if (audio.paused) {
            document.querySelectorAll('audio').forEach(function (a) {
              if (a !== audio) { try { a.pause(); } catch (_) {} }
            });
            audio.play();
            playBtn.innerHTML = '<i class="fa-solid fa-pause"></i>';
          } else {
            audio.pause();
            playBtn.innerHTML = '<i class="fa-solid fa-play"></i>';
          }
        });
        audio.addEventListener('ended', function () {
          playBtn.innerHTML = '<i class="fa-solid fa-play"></i>';
        });
        wrap.appendChild(playBtn);
        wrap.appendChild(wave);
        wrap.appendChild(dur);
        wrap.appendChild(audio);
        b.appendChild(wrap);
      } else if (extra && extra.mediaUrl && extra.mediaKind === 'image') {
        const img = document.createElement('img');
        img.className = 'pf-media';
        img.src = absMediaUrl(extra.mediaUrl);
        img.alt = extra.mediaName || 'Photo';
        img.onerror = function () { img.remove(); };
        b.appendChild(img);
        const dl = document.createElement('a');
        dl.className = 'pf-dl';
        const mediaSrc = absMediaUrl(extra.mediaUrl);
        dl.href = mediaSrc + (String(mediaSrc).indexOf('?') >= 0 ? '&' : '?') + 'dl=1';
        dl.textContent = 'Télécharger';
        dl.setAttribute('download', extra.mediaName || 'photo');
        b.appendChild(dl);
      } else if (extra && (extra.mediaName || extra.mediaUrl)) {
        const url = extra.mediaUrl || '';
        const chip = document.createElement(url ? 'a' : 'div');
        chip.className = 'pf-filechip';
        if (url) {
          chip.href = url;
          chip.target = '_blank';
          chip.rel = 'noopener';
        }
        chip.innerHTML = '<i class="fa-solid fa-paperclip"></i><span></span>';
        chip.querySelector('span').textContent = extra.mediaName || 'Fichier';
        b.appendChild(chip);
        if (url) {
          const dl = document.createElement('a');
          dl.className = 'pf-dl';
          dl.href = url + (String(url).indexOf('?') >= 0 ? '&' : '?') + 'dl=1';
          dl.textContent = 'Télécharger';
          dl.setAttribute('download', extra.mediaName || 'fichier');
          b.appendChild(dl);
        }
      }
      const p = document.createElement('p');
      if (extra && extra.html) {
        p.innerHTML = text;
        applyTwemoji(p);
      } else if (side === 'in') {
        p.innerHTML = linkify(text);
        applyTwemoji(p);
        p.querySelectorAll('a.pf-inline-link').forEach(function (a) {
          a.addEventListener('click', function (e) {
            e.preventDefault();
            openPfUrl(a.getAttribute('data-pf-url') || a.getAttribute('href'));
          });
        });
      } else {
        p.textContent = text;
        applyTwemoji(p);
      }
      if (!(extra && extra.audioUrl && !text)) b.appendChild(p);
      else if (text) b.appendChild(p);
      const meta = document.createElement('div');
      meta.className = 'pf-meta';
      const timeSpan = document.createElement('span');
      timeSpan.textContent = (extra && extra.time ? extra.time : nowTime());
      meta.appendChild(timeSpan);
      if (side === 'out') {
        const ticks = document.createElement('i');
        ticks.className = 'fa-solid fa-check-double';
        meta.appendChild(ticks);
      }
      b.appendChild(meta);
      row.appendChild(b);
      if (extra && extra.buttons) addActions(row, extra.buttons);
      const swipeAuthor = (extra && extra.human)
        ? (extra.agentName || 'Conseiller Paisible Fly')
        : (side === 'out' ? 'Vous' : 'Keyna');
      if (!(extra && extra.system) && (text || (extra && extra.audioUrl))) {
        bindSwipeReply(row, side, text || 'Audio', swipeAuthor);
      }
      /* Bouton Écouter (TTS) sur messages Keyna / agent humain */
      if (side === 'in' && !(extra && extra.system) && text && !(extra && extra.audioUrl) && !autoReadOn) {
        attachListenButton(meta, text);
        b.setAttribute('data-tts-text', text);
      } else if (side === 'in' && text && !(extra && extra.audioUrl)) {
        b.setAttribute('data-tts-text', text);
      }
      thread.appendChild(row);
      scrollThreadEnd();
      return { row: row, p: p, meta: meta, bubble: b };
    }
    function formatAudioTime(sec) {
      const s = Math.max(0, Math.floor(Number(sec) || 0));
      const m = Math.floor(s / 60);
      const r = s % 60;
      return m + ':' + String(r).padStart(2, '0');
    }
    async function typewriter(pEl, fullText, warmup) {
      pEl.textContent = '';
      const typeText = sanitizeAiText(fullText).replace(/\[\[\/?EMPH(?:CODE)?\]\]/gi, '');
      const chars = Array.from(typeText);
      let speakP = null;
      if (autoReadOn && plainTextForTts(fullText) && !(voiceCall && voiceCall.active)) {
        speakP = speakMessage(fullText, language || 'fr', null, warmup);
      }
      for (let i = 0; i < chars.length; i++) {
        pEl.textContent += chars[i];
        thread.scrollTop = thread.scrollHeight;
        const ch = chars[i];
        let delay = 32;
        if (ch === ' ') delay = 40;
        if (ch === '\n') delay = 80;
        if (ch === '.' || ch === '!' || ch === '?') delay = 110;
        if (ch === ',' || ch === ';' || ch === ':') delay = 60;
        await sleep(delay);
      }
      pEl.innerHTML = linkify(typeText);
      applyTwemoji(pEl);
      pEl.querySelectorAll('a.pf-inline-link').forEach(function (a) {
        a.addEventListener('click', function (e) {
          e.preventDefault();
          openPfUrl(a.getAttribute('data-pf-url') || a.getAttribute('href'));
        });
      });
      const bubble = pEl.closest('.pf-bubble');
      if (bubble) {
        bubble.setAttribute('data-tts-text', fullText);
        const meta = bubble.querySelector('.pf-meta');
        if (meta && !autoReadOn && !meta.querySelector('.pf-listen')) {
          attachListenButton(meta, fullText);
        } else if (meta && !autoReadOn) {
          const btn = meta.querySelector('.pf-listen');
          if (btn) {
            btn.onclick = null;
            btn.addEventListener('click', function (e) {
              e.preventDefault();
              e.stopPropagation();
              speakMessage(fullText, language || 'fr', btn);
            });
          }
        } else if (meta && autoReadOn) {
          meta.querySelectorAll('.pf-listen').forEach(function (el) { el.remove(); });
        }
      }
      if (speakP && voiceCall && voiceCall.active) {
        try { await speakP; } catch (_) {}
      }
    }
    function setTyping(on) {
      typing.classList.toggle('is-on', !!on);
      if (on) thread.scrollTop = thread.scrollHeight;
    }
    function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
    function apiHistory() {
      return history
        .filter(function (m) { return m && m.text && (m.side === 'in' || m.side === 'out') && !m.system; })
        .map(function (m) {
          return { role: m.side === 'out' ? 'user' : 'assistant', content: m.text };
        })
        .slice(-24);
    }
    async function postEvent(event) {
      try {
        await fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ event: event, language: language || 'fr' })
        });
      } catch (_) {}
    }
    let pendingTeamMessage = false;
    let awaitingHandoffChoice = false;
    let awaitingLeaveMsgChoice = false;
    let waitingForHuman = false;
    let humanWaitTimer = null;
    let humanPingTimer = null;
    const HUMAN_WAIT_PING_MS = 60 * 1000;
    const HUMAN_WAIT_MS = 2 * 60 * 1000;
    function clearHumanWait() {
      waitingForHuman = false;
      if (humanWaitTimer) {
        clearTimeout(humanWaitTimer);
        humanWaitTimer = null;
      }
      if (humanPingTimer) {
        clearTimeout(humanPingTimer);
        humanPingTimer = null;
      }
    }
    function noteHumanArrived() {
      if (waitingForHuman || humanWaitTimer || humanPingTimer) {
        clearHumanWait();
      }
      humanTakeover = true;
      humanChatAllowed = true;
      save();
    }
    async function startChatHumanTransfer() {
      if (waitingForHuman) return;
      awaitingHandoffChoice = false;
      waitingForHuman = true;
      humanChatAllowed = true;
      save();
      try { await postEvent('human'); } catch (_) {}
      const say = language === 'en'
        ? 'All right. I am transferring your request to the administration. A counsellor will reply here as soon as they are available.'
        : 'D’accord. Je transfère votre demande auprès de l’administration. Un conseiller vous répondra ici dès qu’il sera disponible.';
      await keynaSay(say);
      humanPingTimer = setTimeout(function () { onHumanWaitPing(); }, HUMAN_WAIT_PING_MS);
      humanWaitTimer = setTimeout(function () { onHumanWaitTimeout(); }, HUMAN_WAIT_MS);
    }
    async function onHumanWaitPing() {
      humanPingTimer = null;
      if (!waitingForHuman || humanTakeover) return;
      const say = language === 'en'
        ? 'So far, nobody is available yet. Let’s wait one more minute.'
        : 'Jusque-là, personne n’est encore disponible. Attendons encore une minute.';
      await keynaSay(say);
    }
    async function onHumanWaitTimeout() {
      humanWaitTimer = null;
      if (humanPingTimer) {
        clearTimeout(humanPingTimer);
        humanPingTimer = null;
      }
      if (!waitingForHuman || humanTakeover) {
        waitingForHuman = false;
        return;
      }
      waitingForHuman = false;
      awaitingLeaveMsgChoice = true;
      const say = language === 'en'
        ? 'Still nobody available to assist you. I am resuming our conversation. If you wish, you can leave a message for the team. Would you like to leave a message?'
        : 'Toujours personne de disponible pour vous assister. Je reprends la conversation. Si vous le souhaitez, vous pouvez laisser un message pour l’équipe. Voulez-vous laisser un message ?';
      await keynaSay(say, [
        { label: 'Oui', action: 'leave_msg_yes' },
        { label: 'Non', action: 'leave_msg_no' }
      ]);
    }
    async function deliverTeamMessage(text, isVoice) {
      const body = String(text || '').trim();
      if (!body) return;
      const tagged = '[Message transféré de Keyna]' + (isVoice ? ' (audio) ' : ' ') + body;
      inboxLog('in', tagged);
      try {
        await fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({
            event: 'keyna_transfer_msg',
            visitor_id: visitorId(),
            language: language || 'fr',
            message: body,
            profile: profile
          })
        });
      } catch (_) {}
      showToast(language === 'en' ? 'Message sent to the team' : 'Message transmis à l’administration');
      await keynaSay(language === 'en'
        ? 'Thank you. Your message has been forwarded to the administration.'
        : 'Merci. Votre message a bien été transmis à l’administration.');
    }
    function channelButtons() {
      return [
        { label: 'WhatsApp', action: 'channel_wa' },
        { label: 'Appel Keyna', action: 'channel_call' },
        { label: 'E-mail', action: 'channel_email' }
      ];
    }
    async function handleAction(action, btn) {
      const lab = (btn && btn.label) ? String(btn.label) : '';
      if (lab && action !== 'link') inboxLog('in', lab);
      if (action === 'lang') {
        pickLanguage(btn.code);
        return;
      }
      if (action === 'offer_pick') {
        let code = String((btn && btn.code) || '').trim();
        if (!code && btn && btn.label) {
          code = String(btn.label).split('—')[0].trim();
        }
        if (!code) return;
        sendUser('Je m’intéresse à l’offre ' + code);
        return;
      }
      if (action === 'dest_fam_limited') {
        sendUser('Je choisis les offres spéciales limitées dans le temps');
        return;
      }
      if (action === 'dest_fam_sure') {
        sendUser('Je choisis les circuits à 100% sûr');
        return;
      }
      if (action === 'dest_fam_site') {
        sendUser('Je choisis les destinations reconnues sur notre site web');
        return;
      }
      if (action === 'dest_list_yes') {
        sendUser('Oui, affichez la liste des pays');
        return;
      }
      if (action === 'dest_list_no') {
        sendUser('Non, pas la liste pour le moment');
        return;
      }
      if (action === 'dest_country') {
        const c = String((btn && (btn.code || btn.label)) || '').trim();
        if (!c) return;
        sendUser('Je veux le détail pour ' + c);
        return;
      }
      if (keynaShouldStaySilent() && action !== 'link') return;
      if (action === 'handoff_yes') {
        if (typeof voiceCall !== 'undefined' && voiceCall && voiceCall.active) {
          humanChatAllowed = true;
          await transferToHumanNow(true);
          return;
        }
        await startChatHumanTransfer();
        return;
      }
      if (action === 'leave_msg_yes') {
        awaitingLeaveMsgChoice = false;
        pendingTeamMessage = true;
        save();
        await keynaSay(language === 'en'
          ? 'All right. Please write the message you want to leave, or send it as an audio recording.'
          : 'D’accord. Veuillez m’écrire le message que vous voulez laisser, ou l’envoyer en audio.');
        return;
      }
      if (action === 'leave_msg_no') {
        awaitingLeaveMsgChoice = false;
        pendingTeamMessage = false;
        await keynaSay(language === 'en'
          ? 'All right. I remain available if you need anything else.'
          : 'Très bien. Je reste disponible si vous avez une autre question.');
        return;
      }
      if (action === 'urgent_yes') {
        /* Ancien flux urgent → même collecte de message équipe */
        pendingTeamMessage = true;
        await postEvent('human_urgent');
        await keynaSay(language === 'en'
          ? 'Please leave a message for the team (text or voice).'
          : 'Laissez un message pour l’équipe (texte ou vocal), je le transmets.');
        return;
      }
      if (action === 'urgent_no') {
        pendingTeamMessage = true;
        await keynaSay(language === 'en'
          ? 'Please leave a message for the team when you can.'
          : 'Laissez un message pour l’équipe quand vous voulez — texte ou vocal.');
        return;
      }
      if (action === 'handoff_no') {
        pendingTeamMessage = false;
        const msg = language === 'en'
          ? 'No problem — we can continue calmly. How else can I help?'
          : 'D’accord, on continue tranquillement. Comment puis-je encore vous aider ?';
        await keynaSay(msg);
        return;
      }
      if (action === 'show_image' && btn && (btn.url || btn.image)) {
        const src = absMediaUrl(btn.url || btn.image);
        addBubble('in', btn.label || 'Offre', { mediaUrl: src, mediaKind: 'image' });
        history.push({ side: 'in', text: btn.label || 'Offre', time: nowTime(), mediaUrl: src, mediaKind: 'image' });
        save();
        return;
      }
      if (action === 'channel_wa') { window.open(WA_URL, '_blank', 'noopener'); return; }
      if (action === 'channel_call') { startKeynaCall(); return; }
      if (action === 'channel_phone') { window.location.href = CALL_URL; return; }
      if (action === 'channel_email') { window.location.href = MAIL_URL; return; }
      if (action === 'satisfied_yes') {
        await postEvent('satisfied');
        await keynaSay('Merci ! Votre satisfaction a été enregistrée. 🌟');
        showToast('Client servi à 100%');
        return;
      }
      if (action === 'satisfied_no') {
        await keynaSay('Je suis désolée. Souhaitez-vous parler à un conseiller humain ?', [
          { label: 'Oui', action: 'handoff_yes' },
          { label: 'Non', action: 'handoff_no' }
        ]);
        return;
      }
      if (action === 'form_rdv') {
        await askFormReady('rdv');
        return;
      }
      if (action === 'form_voyage') {
        await askFormReady('voyage');
        return;
      }
      if (action === 'form_bourse') {
        await askFormReady('bourse');
        return;
      }
      if (action === 'form_annulation') {
        await askFormReady('annulation');
        return;
      }
      if (action === 'form_report') {
        await askFormReady('report');
        return;
      }
      if (action === 'form_ready_yes') {
        addBubble('out', language === 'en' ? 'Yes' : (language === 'pt' ? 'Sim' : 'Oui'));
        history.push({ side: 'out', text: 'Oui', time: nowTime() });
        save();
        busy = true;
        startPendingForm().finally(function () { busy = false; });
        return;
      }
      if (action === 'form_ready_no') {
        addBubble('out', language === 'en' ? 'No' : (language === 'pt' ? 'Não' : 'Non'));
        history.push({ side: 'out', text: 'Non', time: nowTime() });
        save();
        pendingForm = '';
        await keynaSay(pickPhrase([
          'Merci beaucoup 🙏 Pas de souci. Puis-je vous aider avec autre chose ?',
          'D’accord, merci ! Souhaitez-vous que l’on continue avec une autre demande ?',
          'Très bien, je reste disponible. Y a-t-il autre chose que je puisse faire pour vous ?'
        ]), [
          { label: 'Rendez-vous', action: 'form_rdv' },
          { label: 'Réserver voyage', action: 'form_voyage' },
          { label: 'Bourse', action: 'form_bourse' },
          { label: 'Annulation RDV', action: 'form_annulation' },
          { label: 'Reporter RDV', action: 'form_report' }
        ]);
        return;
      }
      if (action === 'rdv_objet') {
        if (!formFlow || formFlow.type !== 'rdv') return;
        const v = (btn && btn.value) ? String(btn.value) : 'Consultation';
        addBubble('out', v);
        history.push({ side: 'out', text: v, time: nowTime() });
        save();
        busy = true;
        handleRdvFlow(v).finally(function () { busy = false; });
        return;
      }
      if (action === 'rdv_submit') {
        await submitRdvForm();
        return;
      }
      if (action === 'form_submit') {
        await submitCurrentForm();
        return;
      }
      if (action === 'rdv_cancel' || action === 'form_cancel') {
        formFlow = null;
        await keynaSay('D’accord, le formulaire n’a pas été envoyé. Comment puis-je vous aider autrement ?');
        return;
      }
      if (action === 'gender_homme' || action === 'gender_femme') {
        if (profileStep !== 'gender' && profile.done) return;
        profile.genre = action === 'gender_homme' ? 'homme' : 'femme';
        profileStep = '';
        save();
        await finishProfile();
        return;
      }
      if (action === 'link' && btn && btn.url) openPfUrl(btn.url);
    }
    function sessionLangCode() {
      const l = String(language || 'fr');
      if (l.indexOf('other:') === 0) return 'fr';
      return (l.slice(0, 2) || 'fr');
    }
    function wantsLanguageChange(text) {
      const t = String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
      if (awaitingLangChange) return false;
      return /(changer|change|switch|cambiar).{0,28}(langue|language|idioma|idioma)/.test(t)
        || /(langue|language|idioma).{0,24}(changer|autre|other|otra|switch)/.test(t)
        || /(autre|other|nueva|nouvelle)\s+(langue|language)/.test(t)
        || /(assiste|assister|parle|parler|reponds|repondre|speak|assist).{0,24}(anglais|english|francais|french|arabe|arabic|portugais|portuguese)/.test(t)
        || /\b(en anglais|in english|en arabe|in arabic|em portugues|en portugues)\b/.test(t)
        || /bouton.{0,16}(anglais|english|langue)/.test(t)
        || /change (la |de )?langue|language change/.test(t);
    }
    function languageChangeAsk(lang) {
      const code = String(lang || 'fr').slice(0, 2);
      return pickPhrase({
        fr: [
          'Bien sûr. Dans quelle langue voulez-vous être assisté(e), pour quitter le français ?',
          'Aucun souci. Dites-moi simplement la langue dans laquelle vous préférez continuer.',
          'Volontiers. Quelle langue d’assistance souhaitez-vous à la place ?'
        ],
        en: [
          'Of course. Which language would you like me to assist you in from now on?',
          'Sure. Tell me the language you want, and we will leave English.',
          'Happy to. What language should I switch to?'
        ],
        pt: [
          'Claro. Em que língua prefere ser assistido(a) a partir de agora?',
          'Sem problema. Diga-me a língua em que quer continuar.',
          'Com gosto. Qual idioma devo usar em vez do português?'
        ],
        ar: [
          'بالطبع. بأي لغة تريد أن أساعدك بعد العربية؟',
          'حسناً. قل لي اللغة التي تفضل المتابعة بها.'
        ]
      }[code] || {
        fr: ['Bien sûr. Dans quelle langue voulez-vous être assisté(e) ?']
      }.fr);
    }
    function languageSwitchConfirm(code) {
      return pickPhrase({
        fr: [
          'À partir de maintenant, je vous assiste en français. Vous pouvez redemander un changement de langue à tout moment.',
          'C’est noté : l’assistance continue en français. N’hésitez pas à changer de langue quand vous voulez.',
          'Très bien — je vous parle désormais en français.'
        ],
        en: [
          'From now on I will assist you in English. You can ask to change language anytime.',
          'You are now assisted in English. Feel free to switch language whenever you like.',
          'All set — I will keep helping you in English from here.'
        ],
        pt: [
          'A partir de agora, vou assisti-lo(a) em português. Pode pedir para mudar de língua a qualquer momento.',
          'Já está: o atendimento continua em português.',
          'Perfeito — falo consigo em português daqui em diante.'
        ],
        ar: [
          'من الآن سأساعدك بالعربية. يمكنك طلب تغيير اللغة في أي وقت.',
          'حسناً، المتابعة ستكون بالعربية.'
        ]
      }[String(code || 'fr').slice(0, 2)] || [
        'D’accord — je continue l’assistance dans cette langue. Vous pouvez changer de langue à tout moment.'
      ]);
    }
    async function keynaSpeakNow(text) {
      const clean = String(text || '').trim();
      if (!clean) return;
      if (voiceCall && voiceCall.active) {
        addBubble('in', clean);
        history.push({ side: 'in', text: clean, time: nowTime() });
        save();
        inboxLog('ai', clean);
        voiceCall.lastReply = clean;
        await speakMessage(clean, sessionLangCode(), null);
        return;
      }
      await keynaSay(clean);
    }
    async function applyLanguageSwitch(code) {
      const next = String(code || 'fr');
      language = next;
      langChosen = true;
      awaitingLangChange = false;
      awaitingOtherLang = false;
      save();
      await keynaSpeakNow(languageSwitchConfirm(next));
    }
    async function beginLanguageChangeAsk() {
      awaitingLangChange = true;
      await keynaSpeakNow(languageChangeAsk(sessionLangCode()));
    }
    async function pickLanguage(code) {
      if (langChosen || busy) return;
      if (code === 'other') {
        awaitingOtherLang = true;
        addBubble('out', 'Autre');
        history.push({ side: 'out', text: 'Autre', time: nowTime() });
        save();
        setComposerEnabled(true);
        input.placeholder = 'Précisez la langue d’assistance…';
        await keynaSay('D’accord. Précisez sur le clavier dans quelle langue vous souhaitez être assisté(e).');
        input.focus();
        return;
      }
      language = code || 'fr';
      langChosen = true;
      awaitingOtherLang = false;
      setComposerEnabled(true);
      input.placeholder = 'Tapez un message';
      const extraLabels = {
        ln: 'Lingala', sw: 'Kiswahili', es: 'Español', de: 'Deutsch', it: 'Italiano',
        nl: 'Nederlands', ru: 'Русский', zh: '中文', ja: '日本語', ko: '한국어',
        tr: 'Türkçe', hi: 'हिन्दी', pl: 'Polski', ro: 'Română', uk: 'Українська',
        sv: 'Svenska', el: 'Ελληνικά', he: 'עברית', th: 'ไทย', vi: 'Tiếng Việt',
        id: 'Bahasa Indonesia', ms: 'Bahasa Melayu', tl: 'Filipino'
      };
      const label = (LANGS.find(function (l) { return l.code === language; }) || {}).label
        || extraLabels[language]
        || language.toUpperCase();
      addBubble('out', label);
      history.push({ side: 'out', text: label, time: nowTime() });
      save();
      await postEvent('new_client');
      setTyping(true);
      await sleep(1200);
      setTyping(false);
      const ok = pickPhrase({
        fr: [
          'Parfait — nous continuons en français.',
          'Très bien, la conversation se poursuit en français.',
          'D’accord, je vous répondrai en français.'
        ],
        en: [
          'Perfect — we will continue in English.',
          'Great, I will reply in English from now on.'
        ],
        pt: [
          'Perfeito — vamos continuar em português.',
          'Ótimo, responderei em português.'
        ],
        ar: [
          'تمام — سنكمل بالعربية.'
        ]
      }[language] || ['Parfait — nous continuons en français.']);
      await keynaSay(ok);
      if (!profile.done) {
        await startProfileIntake();
      } else {
        input.focus();
      }
    }
    async function finishOtherLanguage(typed) {
      const raw = String(typed || '').trim();
      if (!raw) return;
      awaitingOtherLang = false;
      langChosen = true;
      language = 'fr';
      const low = raw.toLowerCase();
      if (/\b(en|english|anglais)\b/.test(low)) language = 'en';
      else if (/\b(pt|portug|português|portugues)\b/.test(low)) language = 'pt';
      else if (/\b(ar|arab|arabe|العرب)\b/.test(low) || /[\u0600-\u06FF]/.test(raw)) language = 'ar';
      else if (/\b(fr|fran[cç]ais|french)\b/.test(low)) language = 'fr';
      else language = 'other:' + raw.slice(0, 40);
      setComposerEnabled(true);
      input.placeholder = 'Tapez un message';
      save();
      await postEvent('new_client');
      await keynaSay('Parfait — je vous assiste en « ' + raw + ' ». Comment puis-je vous aider ?');
      if (!profile.done) {
        await startProfileIntake();
      } else {
        input.focus();
      }
    }
    function ensureUiButtons(ui, replyText) {
      let buttons = (ui && Array.isArray(ui.buttons)) ? ui.buttons.slice() : [];
      if (ui && ui.ask_human && !buttons.some(function (b) { return b && (b.action === 'handoff_yes' || b.action === 'handoff_no'); })) {
        buttons.push({ label: 'Oui', action: 'handoff_yes' }, { label: 'Non', action: 'handoff_no' });
      }
      if (ui && ui.ask_human) awaitingHandoffChoice = true;
      /* Pas de question satisfaction automatique */
      buttons = buttons.filter(function (b) {
        const a = b && b.action ? String(b.action) : '';
        return a !== 'satisfied_yes' && a !== 'satisfied_no';
      });
      buttons = extractLinkButtons(replyText || '', buttons);
      return buttons;
    }
    async function agentReply(userText) {
      setTyping(true);
      busy = true;
      const started = Date.now();
      try {
        const prev = apiHistory().slice(0, -1);
        const quoted = replyTo ? String(replyTo.text || '') : '';
        const res = await fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({
            agent_id: 'pub',
            visitor_id: visitorId(),
            message: userText,
            history: prev,
            language: language || 'fr',
            reply_to: quoted,
            profile: profile
          })
        });
        clearReplyTo();
        const data = await res.json().catch(function () { return null; });
        applyServerFlags(data);
        if (data && (data.human_takeover || data.silenced)) {
          humanTakeover = true;
          setTyping(false);
          return;
        }
        const msg = sanitizeAiText((data && (data.reply || data.message)) ? String(data.reply || data.message) : FALLBACK);
        const warmup = beginChatTtsWarmup(msg);
        const elapsed = Date.now() - started;
        if (elapsed < TYPING_MS) await sleep(TYPING_MS - elapsed);
        setTyping(false);
        let buttons = ensureUiButtons(data && data.ui ? data.ui : null, msg);
        const imgBtn = (buttons || []).find(function (b) {
          return b && b.action === 'show_image' && (b.url || b.image);
        });
        const extra = {};
        if (imgBtn) {
          extra.mediaUrl = absMediaUrl(imgBtn.url || imgBtn.image);
          extra.mediaKind = 'image';
          extra.mediaName = imgBtn.label || 'Offre';
          buttons = buttons.filter(function (b) { return !b || b.action !== 'show_image'; });
        }
        const node = addBubble('in', '', extra);
        await typewriter(node.p, msg, warmup);
        bindSwipeReply(node.row, 'in', msg, 'Keyna');
        addActions(node.row, buttons);
        history.push({ side: 'in', text: msg, time: nowTime(), buttons: buttons, mediaUrl: extra.mediaUrl || '', mediaKind: extra.mediaKind || '' });
        save();
      } catch (_) {
        clearReplyTo();
        const elapsed = Date.now() - started;
        if (elapsed < TYPING_MS) await sleep(TYPING_MS - elapsed);
        setTyping(false);
        const node = addBubble('in', '');
        await typewriter(node.p, FALLBACK, beginChatTtsWarmup(FALLBACK));
        history.push({ side: 'in', text: FALLBACK, time: nowTime() });
        save();
      } finally {
        busy = false;
      }
    }
    /** Codes dossiers (B, RDV, N, PB/PP/PS, V, DV, T…) — priorité absolue sur les formulaires. */
    function extractDossierCode(text) {
      const m = String(text || '').match(/\b((?:RDV|DV|PS|PP|PB|B|T|N|V))-?(\d{3})-?(\d{3})\b/i);
      if (!m) return '';
      return (m[1] + '-' + m[2] + '-' + m[3]).toUpperCase();
    }
    function sendUser(text) {
      const msg = String(text || '').trim();
      if (!msg || busy) return;
      if (awaitingOtherLang) {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        input.value = '';
        syncSendIcon();
        clearReplyTo();
        save();
        busy = true;
        finishOtherLanguage(msg).finally(function () { busy = false; });
        return;
      }
      if (awaitingLangChange) {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        input.value = '';
        syncSendIcon();
        clearReplyTo();
        save();
        inboxLog('in', msg);
        busy = true;
        (async function () {
          const detected = detectCallLanguage(msg);
          if (detected) await applyLanguageSwitch(detected);
          else await keynaSpeakNow(languageChangeAsk(sessionLangCode()));
        })().finally(function () { busy = false; });
        return;
      }
      if (langChosen && wantsLanguageChange(msg)) {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        input.value = '';
        syncSendIcon();
        clearReplyTo();
        save();
        inboxLog('in', msg);
        busy = true;
        (async function () {
          const detected = detectCallLanguage(msg);
          if (detected && detected !== sessionLangCode()) await applyLanguageSwitch(detected);
          else await beginLanguageChangeAsk();
        })().finally(function () { busy = false; });
        return;
      }
      if (!langChosen) {
        showToast(langLockMessage());
        return;
      }
      const quoted = replyTo
        ? { name: replyTo.name || (replyTo.side === 'out' ? 'Vous' : 'Keyna'), text: replyTo.text, side: replyTo.side }
        : null;
      addBubble('out', msg, quoted ? { reply: quoted } : null);
      history.push({
        side: 'out',
        text: msg,
        time: nowTime(),
        reply_to: quoted ? quoted.text : '',
        reply: quoted || null
      });
      save();
      input.value = '';
      syncSendIcon();
      clearReplyTo();
      inboxLog('in', msg);
      if (pendingTeamMessage) {
        pendingTeamMessage = false;
        busy = true;
        deliverTeamMessage(msg, false).finally(function () { busy = false; });
        return;
      }
      if (awaitingLeaveMsgChoice && /^(oui|yes|sim|نعم|o\.?k\.?|ok|d['’]?accord)$/i.test(msg)) {
        awaitingLeaveMsgChoice = false;
        busy = true;
        handleAction('leave_msg_yes', { label: 'Oui' }).finally(function () { busy = false; });
        return;
      }
      if (awaitingLeaveMsgChoice && /^(non|no|não|nao|لا)$/i.test(msg)) {
        awaitingLeaveMsgChoice = false;
        busy = true;
        handleAction('leave_msg_no', { label: 'Non' }).finally(function () { busy = false; });
        return;
      }
      if (awaitingHandoffChoice && /^(oui|yes|sim|نعم|o\.?k\.?|ok|d['’]?accord)$/i.test(msg)) {
        awaitingHandoffChoice = false;
        busy = true;
        handleAction('handoff_yes', { label: 'Oui' }).finally(function () { busy = false; });
        return;
      }
      if (awaitingHandoffChoice && /^(non|no|não|nao|لا|pas\s+maintenant|plus\s+tard)$/i.test(msg)) {
        awaitingHandoffChoice = false;
        busy = true;
        handleAction('handoff_no', { label: 'Non' }).finally(function () { busy = false; });
        return;
      }
      if (typeof wantsHumanAgent === 'function' && wantsHumanAgent(msg)
        && !waitingForHuman && !humanTakeover && !pendingTeamMessage && !awaitingLeaveMsgChoice) {
        busy = true;
        startChatHumanTransfer().finally(function () { busy = false; });
        return;
      }
      if (profileStep) {
        busy = true;
        handleProfileInput(msg).finally(function () { busy = false; });
        return;
      }
      const dossierCode = extractDossierCode(msg);
      /* Code dossier présent → vérification serveur (ne pas lancer / bloquer sur formulaire RDV) */
      if (dossierCode) {
        const annulationNeedsCode = formFlow && formFlow.type === 'annulation' && formFlow.step === 'code';
        if (!annulationNeedsCode) {
          pendingForm = '';
          formFlow = null;
          pushFlowState();
          if (keynaShouldStaySilent()) return;
          agentReply(msg);
          return;
        }
      }
      /* « Vérifier mon dossier » sans code → Keyna demande le numéro (pas un autre dossier, pas un formulaire) */
      if (!dossierCode && /v[eé]rif|suivi\s+(de\s+)?dossier|statut\s+(de\s+)?(mon\s+)?dossier|consulter\s+(mon\s+)?dossier|o[uù]\s+en\s+est|mon\s+dossier|num[eé]ro\s+de\s+dossier|check\s+(my\s+)?(file|dossier)/i.test(msg)) {
        pendingForm = '';
        formFlow = null;
        pushFlowState();
        if (keynaShouldStaySilent()) return;
        agentReply(msg);
        return;
      }
      if (pendingForm && /^(oui|yes|sim|نعم)$/i.test(msg)) {
        busy = true;
        startPendingForm().finally(function () { busy = false; });
        return;
      }
      if (pendingForm && /^(non|no|não|nao|لا)$/i.test(msg)) {
        pendingForm = '';
        busy = true;
        keynaSay(pickPhrase([
          'Merci beaucoup 🙏 Pas de souci. Puis-je vous aider avec autre chose ?',
          'D’accord, merci ! Souhaitez-vous que l’on continue avec une autre demande ?'
        ]), [
          { label: 'Rendez-vous', action: 'form_rdv' },
          { label: 'Réserver voyage', action: 'form_voyage' },
          { label: 'Bourse', action: 'form_bourse' },
          { label: 'Annulation RDV', action: 'form_annulation' }
        ]).finally(function () { busy = false; });
        return;
      }
      if (formFlow) {
        busy = true;
        handleFormFlow(msg).finally(function () { busy = false; });
        return;
      }
      if (keynaShouldStaySilent()) return;
      /* Formulaire à la place du client : uniquement si le client le demande clairement */
      if (profile.done && wantsKeynaToFillForm(msg) && !formFlow) {
        let kind = guessFormType(msg);
        if (!kind) {
          const last = (history || []).slice().reverse().find(function (h) { return h && h.side === 'in'; });
          kind = guessFormType((last && last.text) || '') || 'rdv';
        }
        busy = true;
        askFormReady(kind).finally(function () { busy = false; });
        return;
      }
      agentReply(msg);
    }
    function syncSendIcon() {
      if (recording) {
        sendIco.className = 'fa-solid fa-stop';
        sendBtn.setAttribute('aria-label', 'Arrêter et envoyer');
        return;
      }
      const has = !!(input.value || '').trim();
      sendIco.className = has ? 'fa-solid fa-paper-plane' : 'fa-solid fa-microphone';
      sendBtn.setAttribute('aria-label', has ? 'Envoyer' : 'Message vocal');
    }
    function setVisitorId(id) {
      const v = String(id || '').replace(/[^a-zA-Z0-9_-]/g, '');
      if (v.length < 8) return;
      try { localStorage.setItem(CID_KEY, v); } catch (_) {}
    }
    function showWelcome() {
      addBubble('in', WELCOME, {
        system: true,
        buttons: LANGS.map(function (l) {
          return { label: l.label, action: 'lang', code: l.code, flag: l.flag };
        })
      });
      history = [{ side: 'in', text: WELCOME, time: nowTime(), system: true }];
      save();
    }
    function renderHistoryList(list) {
      thread.innerHTML = '<div class="pf-date"><span><?= htmlspecialchars($todayLabel, ENT_QUOTES, 'UTF-8') ?></span></div>';
      history = [];
      (list || []).forEach(function (m) {
        if (!m) return;
        const actor = String(m.actor || '');
        if (actor === 'human' && !humanChatAllowed) return;
        const side = actor === 'client' ? 'out' : 'in';
        const extra = {
          time: m.created_at ? String(m.created_at).replace('T', ' ').slice(11, 16) : nowTime(),
          human: actor === 'human',
          agentName: m.agent_name || ''
        };
        if (m.media_kind === 'audio' && m.media_url) {
          extra.audioUrl = m.media_url;
          extra.audioDur = m.audio_dur || '';
          addBubble(side, '', extra);
          history.push({ side: side, text: '[audio]', time: extra.time, audioUrl: m.media_url, audioDur: extra.audioDur, human: extra.human });
          return;
        }
        if (m.media_kind === 'image' && m.media_url) {
          extra.mediaUrl = m.media_url;
          extra.mediaKind = 'image';
          extra.mediaName = m.media_name || 'Photo';
          addBubble(side, '', extra);
          history.push({ side: side, text: '📷 Photo', time: extra.time, mediaUrl: m.media_url, human: extra.human });
          return;
        }
        if (m.media_url) {
          extra.mediaUrl = m.media_url;
          extra.mediaName = m.media_name || 'Fichier';
          addBubble(side, m.body || extra.mediaName, extra);
          history.push({ side: side, text: m.body || extra.mediaName, time: extra.time, mediaUrl: m.media_url, mediaName: extra.mediaName, human: extra.human });
          return;
        }
        const body = String(m.body || '').trim();
        if (!body) return;
        addBubble(side, body, extra);
        history.push({ side: side, text: body, time: extra.time, human: extra.human, agentName: extra.agentName });
      });
      save();
    }
    function restoreFlowButtons() {
      if (profileStep !== 'gender') return;
      const rows = thread.querySelectorAll('.pf-row.in');
      let row = null;
      for (let i = rows.length - 1; i >= 0; i--) {
        const p = rows[i].querySelector('.pf-bubble p');
        const t = p ? String(p.textContent || '') : '';
        if (/vous êtes|êtes-vous|you are|você é|هل أنت/i.test(t)
          || /Homme ou Femme|ci-dessous|ci-dessus|Male or Female/i.test(t)) {
          row = rows[i];
          break;
        }
      }
      if (!row) row = rows.length ? rows[rows.length - 1] : null;
      if (!row) return;
      addActions(row, [
        { label: 'Homme', action: 'gender_homme', primary: true },
        { label: 'Femme', action: 'gender_femme', primary: true }
      ]);
      scrollThreadEnd();
    }
    async function loadServerHistory() {
      try {
        const res = await fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({
            event: 'history',
            visitor_id: visitorId(),
            profile: profile,
            language: language || 'fr'
          })
        });
        const data = await res.json().catch(function () { return null; });
        if (!data || !data.success) return false;
        applyServerFlags(data);
        if (data.profile && typeof data.profile === 'object') {
          profile = Object.assign(profile, data.profile);
        }
        const list = Array.isArray(data.messages) ? data.messages : [];
        if (!list.length) return false;
        const lastHuman = list.filter(function (m) { return m && m.actor === 'human' && m.id; }).pop();
        if (lastHuman) lastHumanId = String(lastHuman.id);
        const visibleList = humanChatAllowed
          ? list
          : list.filter(function (m) { return m && String(m.actor || '') !== 'human'; });
        if (!visibleList.length) return false;
        renderHistoryList(visibleList);
        if (!profileStep && profile && !profile.done && profile.telephone && !profile.genre) {
          profileStep = 'gender';
          save();
        }
        restoreFlowButtons();
        langChosen = true;
        if (!language) language = 'fr';
        setComposerEnabled(true);
        loadGateProfile();
        if (profileHasContact()) profile.done = true;
        return true;
      } catch (_) {
        return false;
      }
    }
    async function boot() {
      await ensureContactGate();
      try {
        const raw = sessionStorage.getItem(STORE);
        if (raw) {
          const data = JSON.parse(raw);
          if (data && Array.isArray(data.history)) {
            history = data.history;
            language = data.language || '';
            langChosen = !!data.langChosen && !!language;
            if (data.profile && typeof data.profile === 'object') profile = Object.assign(profile, data.profile);
            profileStep = data.profileStep || (profile.done ? '' : '');
            lastHumanId = String(data.lastHumanId || '');
            humanChatAllowed = !!data.humanChatAllowed;
          }
        }
      } catch (_) { history = []; }
      loadGateProfile();
      if (profileHasContact()) {
        profile.done = true;
        if (profileStep === 'name' || profileStep === 'email' || profileStep === 'phone') profileStep = '';
      }
      if (!humanChatAllowed && Array.isArray(history)) {
        history = history.filter(function (m) { return m && !m.human; });
      }
      const fromServer = await loadServerHistory();
      if (fromServer) return;
      if (!Array.isArray(history) || !history.length) {
        showWelcome();
        setComposerEnabled(false);
        return;
      }
      history.forEach(function (m) {
        if (!m) return;
        if (m.human && !humanChatAllowed) return;
        if (m.audioUrl) {
          addBubble(m.side === 'out' ? 'out' : 'in', '', {
            time: m.time,
            audioUrl: m.audioUrl,
            audioDur: m.audioDur || '0:00',
            human: !!m.human,
            agentName: m.agentName || ''
          });
          return;
        }
        if (m.mediaUrl) {
          addBubble(m.side === 'out' ? 'out' : 'in', m.text || '', {
            time: m.time,
            mediaUrl: m.mediaUrl,
            mediaKind: m.mediaKind || (m.text && m.text.indexOf('📷') >= 0 ? 'image' : 'file'),
            mediaName: m.mediaName || '',
            human: !!m.human
          });
          return;
        }
        if (!m.text || m.hidden_transcript) {
          /* ne pas réafficher une transcription vocale */
        }
        if (!m.text) return;
        if (m.text === '[audio]' || m.text === '[Message vocal]') {
          addBubble(m.side === 'out' ? 'out' : 'in', '🎤 Message vocal', { time: m.time });
          return;
        }
        addBubble(m.side === 'out' ? 'out' : 'in', m.text, {
          time: m.time,
          buttons: m.buttons || null,
          human: !!m.human,
          agentName: m.agentName || '',
          reply: m.reply || (m.reply_to ? { name: 'Keyna', text: String(m.reply_to) } : null)
        });
      });
      setComposerEnabled(langChosen);
      restoreFlowButtons();
      if (!langChosen) {
        const last = history[history.length - 1];
        if (last && last.side === 'in' && last.text === WELCOME) {
          thread.querySelectorAll('.pf-actions').forEach(function (n) { n.remove(); });
          const rows = thread.querySelectorAll('.pf-row.in');
          const row = rows[rows.length - 1];
          if (row) {
            addActions(row, LANGS.map(function (l) {
              return { label: l.label, action: 'lang', code: l.code, flag: l.flag };
            }));
          }
        }
      }
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!langChosen && !awaitingOtherLang) {
        showToast(langLockMessage());
        return;
      }
      const has = !!(input.value || '').trim();
      if (!has) {
        if (!langChosen && !awaitingOtherLang) {
          showToast(langLockMessage());
          return;
        }
        toggleRecording();
        return;
      }
      sendUser(input.value);
    });
    input.addEventListener('focus', function () {
      if (!langChosen && !awaitingOtherLang) {
        input.blur();
        showToast(langLockMessage());
      }
    });
    input.addEventListener('click', function () {
      if (!langChosen && !awaitingOtherLang) {
        showToast(langLockMessage());
      }
    });
    document.getElementById('pf-composer').addEventListener('click', function (e) {
      if (langChosen || awaitingOtherLang) return;
      if (e.target && (e.target.id === 'pf-input' || e.target.closest('#pf-input'))) return;
      showToast(langLockMessage());
    });
    input.addEventListener('input', syncSendIcon);
    if (emojiBox && typeof mountPfEmojiPanel === 'function') {
      mountPfEmojiPanel(emojiBox, {
        onEmoji: function (em) {
          if (input.disabled) return;
          input.value += em;
          input.focus();
          syncSendIcon();
        },
        onMedia: function (file) {
          if (!file || input.disabled) return;
          uploadMediaFile(file, 'image');
        }
      });
    }
    document.getElementById('pf-emoji-btn').addEventListener('click', function () {
      const on = !emojiBox.classList.contains('is-on');
      emojiBox.classList.toggle('is-on', on);
    });
    async function uploadMediaFile(file, kindHint, extraMeta) {
      if (!file || busy || !langChosen) return;
      const mime = String(file.type || (extraMeta && extraMeta.mime) || '').toLowerCase();
      let kind = kindHint || 'file';
      if (!kindHint) {
        if (mime.indexOf('image/') === 0) kind = 'image';
        else if (mime.indexOf('audio/') === 0 || mime === 'video/webm') kind = 'audio';
        else kind = 'file';
      }
      const localUrl = URL.createObjectURL(file);
      const previewLabel = kind === 'image' ? '' : (kind === 'audio' ? '' : ('📎 ' + (file.name || 'Fichier')));
      if (kind === 'audio') {
        addBubble('out', '', {
          audioUrl: localUrl,
          audioDur: formatAudioTime((extraMeta && extraMeta.duration) || 0)
        });
        history.push({ side: 'out', text: '[audio]', time: nowTime(), audioUrl: localUrl });
      } else if (kind === 'image') {
        addBubble('out', '📷 Photo', { mediaUrl: localUrl, mediaKind: 'image' });
        history.push({ side: 'out', text: '📷 Photo', time: nowTime() });
      } else {
        addBubble('out', previewLabel, { mediaName: file.name || 'Fichier' });
        history.push({ side: 'out', text: previewLabel, time: nowTime() });
      }
      save();
      busy = true;
      setTyping(true);
      try {
        let uploadName = file.name || '';
        if (!uploadName || uploadName === 'blob' || uploadName.indexOf('.') < 0) {
          if (kind === 'audio') {
            if (/mp4|m4a|aac/i.test(mime)) uploadName = 'voix.m4a';
            else if (/ogg/i.test(mime)) uploadName = 'voix.ogg';
            else if (/wav/i.test(mime)) uploadName = 'voix.wav';
            else if (/mpeg|mp3/i.test(mime)) uploadName = 'voix.mp3';
            else uploadName = 'voix.webm';
          } else if (kind === 'image') {
            if (/png/i.test(mime)) uploadName = 'photo.png';
            else if (/webp/i.test(mime)) uploadName = 'photo.webp';
            else uploadName = 'photo.jpg';
          } else {
            uploadName = 'document.bin';
          }
        }
        const fd = new FormData();
        fd.append('file', file, uploadName);
        fd.append('kind', kind);
        fd.append('language', language || 'fr');
        fd.append('visitor_id', visitorId());
        try { fd.append('profile', JSON.stringify(profile)); } catch (_) {}
        if (kind === 'audio' && extraMeta && extraMeta.duration) {
          fd.append('duration', String(Math.floor(extraMeta.duration) || 0));
        }
        if (mime) fd.append('mime', mime);
        const res = await fetch(MEDIA_URL, { method: 'POST', credentials: 'same-origin', body: fd });
        const data = await res.json().catch(function () { return null; });
        setTyping(false);
        if (!data || !data.success) {
          await keynaSay((data && data.message) ? data.message : 'Impossible de traiter ce fichier pour le moment.');
          return;
        }
        if (kind === 'audio') {
          if (data.understood === false) {
            await keynaSay(data.analysis || 'Je n’ai pas compris l’audio. Merci de réessayer clairement ou d’écrire votre message.');
            return;
          }
          const transcript = String(data.transcript || data.analysis || '').trim();
          if (!transcript) {
            await keynaSay('Je suis désolée, je n’ai pas bien compris ce message audio. Merci de le renvoyer dans la bonne langue et de parler clairement.');
            return;
          }
          /* Transcription invisible : uniquement en arrière-plan */
          if (history.length && history[history.length - 1].side === 'out') {
            history[history.length - 1].text = '[Message vocal]';
            history[history.length - 1].hidden_transcript = transcript;
          }
          save();
          if (profileStep) {
            inboxLog('in', transcript);
            await handleProfileInput(transcript);
            return;
          }
          if (pendingTeamMessage) {
            pendingTeamMessage = false;
            await deliverTeamMessage(transcript, true);
            return;
          }
          if (formFlow) {
            inboxLog('in', transcript);
            await handleFormFlow(transcript);
            return;
          }
          if (keynaShouldStaySilent()) return;
          await agentReply(transcript);
          return;
        }
        const analysis = String(data.analysis || '').trim();
        /* Photo / document : comprendre en arrière-plan, réponse courte via l’agent (pas de dump OCR) */
        if (keynaShouldStaySilent()) return;
        if (analysis) {
          const mediaHint = kind === 'image'
            ? 'Le client vient d’envoyer une photo. Voici ton analyse interne (NE RECOPIE PAS tout le texte OCR dans le chat ; réponds brièvement et utilement, 2 à 5 phrases max) :\n'
            : 'Le client vient d’envoyer un document. Voici ton analyse interne (NE COLLE PAS tout le contenu ; réponds brièvement et utilement) :\n';
          await agentReply(mediaHint + analysis);
        } else {
          await keynaSay(kind === 'image'
            ? 'J’ai bien reçu votre photo. Que souhaitez-vous que j’en fasse ?'
            : 'Document reçu. Comment puis-je vous aider avec celui-ci ?');
        }
      } catch (_) {
        setTyping(false);
        await keynaSay('Erreur lors de l’envoi du fichier. Réessayez.');
      } finally {
        busy = false;
      }
    }
    function setRecordingUi(on) {
      const composer = document.getElementById('pf-composer');
      const recBar = document.getElementById('pf-rec-bar');
      const recTime = document.getElementById('pf-rec-time');
      if (composer) composer.classList.toggle('is-hidden', !!on);
      if (recBar) recBar.classList.toggle('is-on', !!on);
      sendBtn.classList.toggle('is-rec', !!on);
      if (!on) {
        clearInterval(recTimer);
        recTimer = null;
        if (recTime) recTime.textContent = '0:00';
        syncSendIcon();
        return;
      }
      recStartedAt = Date.now();
      recDurationSec = 0;
      if (recTime) recTime.textContent = '0:00';
      clearInterval(recTimer);
      recTimer = setInterval(function () {
        recDurationSec = Math.floor((Date.now() - recStartedAt) / 1000);
        if (recTime) recTime.textContent = formatAudioTime(recDurationSec);
      }, 250);
      sendIco.className = 'fa-solid fa-stop';
    }
    async function toggleRecording() {
      if (recording && mediaRecorder) {
        try { mediaRecorder.stop(); } catch (_) {}
        return;
      }
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        showToast('Micro non disponible sur cet appareil');
        return;
      }
      try {
        const stream = await navigator.mediaDevices.getUserMedia({
          audio: {
            echoCancellation: true,
            noiseSuppression: true,
            autoGainControl: true
          }
        });
        audioChunks = [];
        let mimePick = '';
        const candidates = [
          'audio/webm;codecs=opus',
          'audio/webm',
          'audio/mp4',
          'audio/ogg;codecs=opus',
          'audio/ogg'
        ];
        for (let i = 0; i < candidates.length; i++) {
          if (window.MediaRecorder && MediaRecorder.isTypeSupported(candidates[i])) {
            mimePick = candidates[i];
            break;
          }
        }
        mediaRecorder = mimePick
          ? new MediaRecorder(stream, { mimeType: mimePick })
          : new MediaRecorder(stream);
        mediaRecorder.ondataavailable = function (ev) {
          if (ev.data && ev.data.size > 0) audioChunks.push(ev.data);
        };
        mediaRecorder.onstop = function () {
          const dur = recDurationSec;
          const usedMime = mediaRecorder.mimeType || mimePick || 'audio/webm';
          const discard = recDiscard;
          recDiscard = false;
          recording = false;
          setRecordingUi(false);
          stream.getTracks().forEach(function (t) { try { t.stop(); } catch (_) {} });
          const blob = new Blob(audioChunks, { type: usedMime });
          audioChunks = [];
          if (discard) {
            showToast('Audio supprimé');
            return;
          }
          if (blob.size < 400 || dur < 1) {
            showToast('Audio trop court — parlez au moins 1 seconde');
            return;
          }
          let ext = 'webm';
          if (/mp4|m4a|aac/i.test(usedMime)) ext = 'm4a';
          else if (/ogg/i.test(usedMime)) ext = 'ogg';
          else if (/wav/i.test(usedMime)) ext = 'wav';
          else if (/mpeg|mp3/i.test(usedMime)) ext = 'mp3';
          const file = new File([blob], 'voix_' + Date.now() + '.' + ext, { type: usedMime.split(';')[0] });
          uploadMediaFile(file, 'audio', { duration: dur, mime: usedMime });
        };
        mediaRecorder.start(250);
        recording = true;
        setRecordingUi(true);
      } catch (_) {
        showToast('Autorisez le micro pour envoyer un audio');
      }
    }
    const recCancelBtn = document.getElementById('pf-rec-cancel');
    if (recCancelBtn) {
      recCancelBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (!recording || !mediaRecorder) return;
        recDiscard = true;
        try { mediaRecorder.stop(); } catch (_) { recDiscard = false; }
      });
    }
    document.getElementById('pf-attach').addEventListener('click', function (e) {
      e.stopPropagation();
      const m = document.getElementById('pf-attach-menu');
      if (m) m.classList.toggle('is-on');
    });
    document.getElementById('pf-attach-menu').addEventListener('click', function (e) {
      e.stopPropagation();
      const b = e.target.closest('button');
      if (!b) return;
      document.getElementById('pf-attach-menu').classList.remove('is-on');
      const kind = b.getAttribute('data-attach');
      if (kind === 'photo' && document.getElementById('pf-file-photo')) document.getElementById('pf-file-photo').click();
      else if (document.getElementById('pf-file')) document.getElementById('pf-file').click();
    });
    document.addEventListener('click', function () {
      const m = document.getElementById('pf-attach-menu');
      if (m) m.classList.remove('is-on');
    });
    document.getElementById('pf-cam').addEventListener('click', function () {
      document.getElementById('pf-cam-file').click();
    });
    document.getElementById('pf-file').addEventListener('change', function () {
      if (this.files && this.files[0]) {
        uploadMediaFile(this.files[0], 'file');
        this.value = '';
      }
    });
    if (document.getElementById('pf-file-photo')) {
      document.getElementById('pf-file-photo').addEventListener('change', function () {
        if (this.files && this.files[0]) {
          uploadMediaFile(this.files[0], 'image');
          this.value = '';
        }
      });
    }
    document.getElementById('pf-cam-file').addEventListener('change', function () {
      if (this.files && this.files[0]) {
        uploadMediaFile(this.files[0], 'image');
        this.value = '';
      }
    });
    if (document.getElementById('pf-reply-clear')) {
      document.getElementById('pf-reply-clear').addEventListener('click', clearReplyTo);
    }
    /* ——— Appel vocal Keyna (in-app) ——— */
    const callOv = document.getElementById('pf-call-ov');
    const callStatusEl = document.getElementById('pf-call-status');
    const callTimerEl = document.getElementById('pf-call-timer');
    const callHintEl = document.getElementById('pf-call-hint');
    const callMuteBtn = document.getElementById('pf-call-mute');
    const callHangBtn = document.getElementById('pf-call-hang');
    const callPttBtn = document.getElementById('pf-call-ptt');
    const callSpeakerBtn = document.getElementById('pf-call-speaker');
    const callSpeakerLab = document.getElementById('pf-call-speaker-lab');
    const callMuteLab = document.getElementById('pf-call-mute-lab');
    const callQosEl = document.getElementById('pf-call-qos');
    const callQosTxt = document.getElementById('pf-call-qos-txt');
    const callStartWrap = document.getElementById('pf-call-start-wrap');
    const callStartBtn = document.getElementById('pf-call-start');
    function showDirectCallGate() {
      if (!callOv) return;
      callOv.classList.add('is-on', 'is-gate');
      callOv.setAttribute('aria-hidden', 'false');
      if (callStartWrap) callStartWrap.hidden = false;
      [callSpeakerBtn, callMuteBtn, callHangBtn, callPttBtn].forEach(function (btn) {
        if (btn && btn.parentElement) btn.parentElement.hidden = true;
      });
      setCallStatus('Appelez Keyna');
      setCallQos('is-wait', 'Touchez Appelez pour démarrer');
      if (callHintEl) {
        callHintEl.textContent = isMobileCall
          ? 'Touchez l’écran pour autoriser le micro et appeler Keyna.'
          : 'Autorisez le micro, puis touchez Appelez pour parler directement avec Keyna.';
      }
      if (callTimerEl) callTimerEl.textContent = '00:00';
    }
    function hideDirectCallGate() {
      if (callStartWrap) callStartWrap.hidden = true;
      if (callOv) callOv.classList.remove('is-gate');
      [callSpeakerBtn, callMuteBtn, callHangBtn].forEach(function (btn) {
        if (btn && btn.parentElement) btn.parentElement.hidden = false;
      });
    }
    const VOICE_API = '/api/agent-voice-call.php';
    const isMobileCall = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '');
    const voiceCall = {
      active: false,
      muted: false,
      speakerOn: true,
      busy: false,
      stream: null,
      recognition: null,
      usePtt: false,
      timerId: null,
      startedAt: 0,
      pttRecorder: null,
      pttChunks: [],
      phase: 'lang', /* lang | ready | transfer | agent | wrap */
      speaking: false,
      interruptSaid: false,
      listenAfter: 0,
      listenTimer: null,
      transferCallId: '',
      transferUrgent: false,
      pc: null,
      remoteAudio: null,
      remoteStream: null,
      pollIv: null,
      qosIv: null,
      lastSignal: '',
      audioCtx: null,
      remoteSource: null,
      remoteGain: null,
      reconnectTries: 0,
      reconnecting: false,
      reconnectTimer: null,
      lastRecoverAt: 0,
      pendingIce: [],
      speakerSinkId: '',
      useInfobip: false,
      ibSession: null,
      ibCall: null,
      ibCalledAgent: false,
      ibAgentIdentity: '',
      ibHangupTimer: null,
      ibReconnectBusy: false,
      ringNodes: [],
      ignoreDirectTap: false,
      ending: false,
      callSession: 0,
      masterGain: null,
      compressor: null,
      speakerDest: null,
      speakerEl: null,
      lastMuteAt: 0,
      recBuffer: '',
      recSilenceTimer: null,
      fillerTimer: null,
      realtimeOn: false,
      lastReply: '',
      muteHoldTimer: null
    };
    function setCallMicMuted(muted) {
      try {
        if (window.PfKeynaRealtime) window.PfKeynaRealtime.setMuted(!!muted);
      } catch (_) {}
      if (voiceCall.stream) {
        voiceCall.stream.getAudioTracks().forEach(function (t) {
          t.enabled = !muted && !voiceCall.muted;
        });
      }
    }
    function holdMicWhileKeynaSpeaks(on) {
      if (voiceCall.muteHoldTimer) {
        clearTimeout(voiceCall.muteHoldTimer);
        voiceCall.muteHoldTimer = null;
      }
      if (on) {
        setCallMicMuted(true);
        return;
      }
      voiceCall.muteHoldTimer = setTimeout(function () {
        voiceCall.muteHoldTimer = null;
        if (!voiceCall.muted) setCallMicMuted(false);
      }, 450);
    }
    function normEchoTxt(s) {
      return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, ' ').trim();
    }
    function isEchoOfKeyna(txt) {
      const a = normEchoTxt(txt);
      const b = normEchoTxt(voiceCall.lastReply || '');
      if (a.length < 10) return false;
      if (b.length >= 10 && (a.indexOf(b) !== -1 || b.indexOf(a) !== -1)) return true;
      if (b.length >= 12) {
        const wa = a.split(' ').filter(function (w) { return w.length > 3; });
        const wb = {};
        b.split(' ').forEach(function (w) { if (w.length > 3) wb[w] = true; });
        if (wa.length >= 4) {
          let hit = 0;
          wa.forEach(function (w) { if (wb[w]) hit++; });
          if (hit / wa.length >= 0.55) return true;
        }
      }
      return false;
    }
    function stopKeynaRealtime() {
      voiceCall.realtimeOn = false;
      try {
        if (window.PfKeynaRealtime) window.PfKeynaRealtime.stop();
      } catch (_) {}
    }
    async function startKeynaRealtime(pendingText) {
      if (!voiceCall.active || !voiceCall.stream || voiceCall.useInfobip) return false;
      if (typeof window.PfKeynaRealtime !== 'function' && !window.PfKeynaRealtime) return false;
      stopSpeechRecognition();
      setCallStatus(language === 'en' ? 'Connecting live voice…' : 'Connexion voix temps réel…');
      try {
        await window.PfKeynaRealtime.start({
          stream: voiceCall.stream,
          language: language || 'fr',
          visitorId: visitorId(),
          onRemoteStream: function (stream) {
            attachRemoteMedia(stream);
          },
          onSpeechStarted: function () {
            if (voiceCall.speaking) return;
            setCallListening(true);
            setCallStatus(language === 'en' ? 'Keyna is listening…' : 'Keyna vous écoute…');
          },
          onSpeaking: function (on) {
            voiceCall.speaking = !!on;
            holdMicWhileKeynaSpeaks(!!on);
            setCallListening(!on);
            setCallStatus(on
              ? (language === 'en' ? 'Keyna is speaking…' : 'Keyna parle…')
              : (language === 'en' ? 'Keyna is listening…' : 'Keyna vous écoute…'));
          },
          onUserText: function (txt) {
            handleRealtimeUserText(txt);
          },
          onAssistantText: function (txt) {
            const clean = sanitizeAiText(txt).replace(/[\u{1F300}-\u{1FAFF}]/gu, '').trim();
            if (!clean) return;
            addBubble('in', clean);
            history.push({ side: 'in', text: clean, time: nowTime() });
            save();
            inboxLog('ai', clean);
            voiceCall.lastReply = clean;
          },
          onError: function () {
            setCallQos('is-weak', 'Voix : repli classique');
          }
        });
        voiceCall.realtimeOn = true;
        holdMicWhileKeynaSpeaks(true);
        setTimeout(function () {
          if (!voiceCall.speaking && !voiceCall.muted) holdMicWhileKeynaSpeaks(false);
        }, 700);
        setCallQos('is-ok', language === 'en' ? 'Live voice' : 'Voix temps réel');
        const pending = String(pendingText || '').trim();
        if (pending.length >= 4) {
          window.PfKeynaRealtime.sendText(pending);
        }
        return true;
      } catch (_) {
        voiceCall.realtimeOn = false;
        stopKeynaRealtime();
        return false;
      }
    }
    function handleRealtimeUserText(txt) {
      const msg = String(txt || '').trim();
      if (!msg) return;
      if (voiceCall.speaking) return;
      if (isEchoOfKeyna(msg)) return;
      addBubble('out', msg);
      history.push({ side: 'out', text: msg, time: nowTime() });
      save();
      inboxLog('in', msg);
      if (voiceCall.phase === 'ready' && wantsHumanAgent(msg)) {
        stopKeynaRealtime();
        if (wantsLeaveMessage(msg) && !wantsOnThisLine(msg)) {
          beginCallLeaveMessage();
          return;
        }
        if (!callTransferAllowed()) {
          refuseCallTransferTakeMessage();
          return;
        }
        if (wantsOnThisLine(msg)) {
          transferToHumanNow(true);
          return;
        }
        voiceCall.phase = 'ask_line_or_msg';
        const ask = 'Souhaitez-vous nous laisser un message, ou être assisté directement sur cette ligne ?';
        addBubble('in', ask);
        history.push({ side: 'in', text: ask, time: nowTime() });
        save();
        inboxLog('ai', ask);
        speakMessage(ask, language || 'fr', null).then(function () {
          startSpeechRecognition();
        });
      }
    }
    function cleanupInfobipClient() {
      try {
        if (window.PfInfobipRtc && voiceCall.ibCall) {
          window.PfInfobipRtc.hangupCall(voiceCall.ibCall);
        }
      } catch (_) {}
      voiceCall.ibCall = null;
      try {
        if (voiceCall.ibSession && typeof voiceCall.ibSession.disconnect === 'function') {
          voiceCall.ibSession.disconnect();
        }
      } catch (_) {}
      voiceCall.ibSession = null;
      voiceCall.useInfobip = false;
      voiceCall.ibCalledAgent = false;
    }
    async function startInfobipClientLeg(transferRes) {
      if (!window.PfInfobipRtc) return false;
      const rtcInfo = transferRes && transferRes.rtc;
      let token = rtcInfo && rtcInfo.token ? String(rtcInfo.token) : '';
      let myIdentity = rtcInfo && rtcInfo.identity
        ? String(rtcInfo.identity)
        : String((transferRes.call && transferRes.call.webrtc_client_identity) || '');
      if (!token) {
        try {
          const tok = await window.PfInfobipRtc.fetchToken({
            role: 'client',
            visitorId: visitorId(),
            displayName: (profile && (profile.prenom || profile.nom)) || 'Client',
            ttl: 7200
          });
          if (tok && tok.success && tok.token) {
            token = String(tok.token);
            myIdentity = String(tok.identity || myIdentity);
          }
        } catch (_) {}
      }
      if (!token) return false;
      const bindIncoming = async function (incomingEv) {
        try {
          voiceCall.ibCall = await window.PfInfobipRtc.acceptIncoming(incomingEv, {
            onEstablished: function (ev, call) {
              if (voiceCall.ibHangupTimer) {
                clearTimeout(voiceCall.ibHangupTimer);
                voiceCall.ibHangupTimer = null;
              }
              const stream = window.PfInfobipRtc.remoteStreamFromEvent(ev, call || voiceCall.ibCall);
              if (stream) {
                attachRemoteMedia(stream);
                setCallQos('is-ok', language === 'en' ? 'Call connected' : 'Appel connecté (Infobip)');
              }
            },
            onHangup: function () {
              if (voiceCall.phase !== 'agent') return;
              setCallQos('is-wait', language === 'en' ? 'Reconnecting advisor…' : 'Reconnexion conseiller…');
              voiceCall.ibCall = null;
              const agentIdt = String(voiceCall.ibAgentIdentity || '');
              if (agentIdt) setTimeout(function () { callAgentViaInfobip(agentIdt); }, 900);
            },
            onError: function () {
              voiceCall.ibCalledAgent = false;
              setCallQos('is-weak', language === 'en' ? 'Reconnecting…' : 'Reconnexion…');
              const agentIdt = String(voiceCall.ibAgentIdentity || '');
              if (agentIdt) {
                setTimeout(function () { callAgentViaInfobip(agentIdt); }, 1200);
              }
            }
          });
        } catch (_) {}
      };
      try {
        await window.PfInfobipRtc.loadSdk();
        voiceCall.ibSession = await window.PfInfobipRtc.connect(token, {
          onIncoming: bindIncoming,
          onDisconnected: function () {
            if (voiceCall.phase !== 'agent' && voiceCall.phase !== 'transfer') return;
            if (voiceCall.ibReconnectBusy) return;
            voiceCall.ibReconnectBusy = true;
            setCallQos('is-wait', language === 'en' ? 'Reconnecting…' : 'Reconnexion Infobip…');
            window.PfInfobipRtc.fetchToken({
              role: 'client',
              visitorId: visitorId(),
              displayName: (profile && (profile.prenom || profile.nom)) || 'Client',
              ttl: 7200
            }).then(function (tok) {
              if (!tok || !tok.success || !tok.token) throw new Error('token');
              return window.PfInfobipRtc.connect(String(tok.token), { onIncoming: bindIncoming });
            }).then(function (sess) {
              voiceCall.ibSession = sess;
              voiceCall.ibCall = null;
              voiceCall.ibCalledAgent = false;
              const agentIdt = String(voiceCall.ibAgentIdentity || '');
              if (agentIdt) return callAgentViaInfobip(agentIdt);
            }).catch(function () {}).finally(function () {
              voiceCall.ibReconnectBusy = false;
            });
          }
        });
        voiceCall.useInfobip = true;
        voiceCall.ibIdentity = myIdentity;
        return true;
      } catch (_) {
        cleanupInfobipClient();
        return false;
      }
    }
    async function callAgentViaInfobip(agentIdentity) {
      if (!voiceCall.useInfobip || !voiceCall.ibSession || !agentIdentity) return;
      if (voiceCall.ibCall) return;
      voiceCall.ibAgentIdentity = String(agentIdentity);
      voiceCall.ibCalledAgent = true;
      try {
        voiceCall.ibCall = await window.PfInfobipRtc.callWebrtc(voiceCall.ibSession.rtc, agentIdentity, {
          onEstablished: function (ev, call) {
            if (voiceCall.ibHangupTimer) {
              clearTimeout(voiceCall.ibHangupTimer);
              voiceCall.ibHangupTimer = null;
            }
            const stream = window.PfInfobipRtc.remoteStreamFromEvent(ev, call || voiceCall.ibCall);
            if (stream) {
              attachRemoteMedia(stream);
              setCallQos('is-ok', language === 'en' ? 'Call connected' : 'Appel connecté (Infobip)');
            }
          },
          onHangup: function () {
            if (voiceCall.phase !== 'agent') return;
            setCallQos('is-wait', language === 'en' ? 'Reconnecting advisor…' : 'Reconnexion conseiller…');
            voiceCall.ibCall = null;
            voiceCall.ibCalledAgent = false;
            const agentIdt = String(voiceCall.ibAgentIdentity || '');
            if (agentIdt) setTimeout(function () { callAgentViaInfobip(agentIdt); }, 900);
          },
          onError: function () {
            voiceCall.ibCall = null;
            voiceCall.ibCalledAgent = false;
            setTimeout(function () {
              if (voiceCall.phase === 'agent' || voiceCall.phase === 'transfer') {
                callAgentViaInfobip(agentIdentity);
              }
            }, 1500);
          }
        });
      } catch (_) {
        voiceCall.ibCalledAgent = false;
        voiceCall.ibCall = null;
      }
    }
    function setCallStatus(txt) {
      if (callStatusEl) callStatusEl.textContent = txt || '';
    }
    function setCallQos(state, label) {
      if (callQosEl) {
        callQosEl.classList.remove('is-ok', 'is-weak', 'is-bad', 'is-wait');
        callQosEl.classList.add(state || 'is-wait');
      }
      if (callQosTxt) callQosTxt.textContent = label || 'Connexion…';
    }
    async function unlockCallAudio() {
      try {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        if (!voiceCall.audioCtx || voiceCall.audioCtx.state === 'closed') {
          try {
            voiceCall.audioCtx = new Ctx({ latencyHint: 'interactive' });
          } catch (_) {
            voiceCall.audioCtx = new Ctx();
          }
          voiceCall.masterGain = null;
        }
        if (voiceCall.audioCtx.state === 'suspended') {
          await voiceCall.audioCtx.resume();
        }
        const buf = voiceCall.audioCtx.createBuffer(1, 1, 22050);
        const src = voiceCall.audioCtx.createBufferSource();
        src.buffer = buf;
        src.connect(voiceCall.audioCtx.destination);
        src.start(0);
        wireCallOutput();
      } catch (_) {}
    }
    function callOutputGain() {
      if (voiceCall.speakerOn === false) return 0.65;
      return isMobileCall ? 3.8 : 1.7;
    }
    function wireCallOutput() {
      const ctx = voiceCall.audioCtx;
      if (!ctx || ctx.state === 'closed') return null;
      if (voiceCall.masterGain && voiceCall.masterGain.context === ctx) {
        try { voiceCall.masterGain.gain.value = callOutputGain(); } catch (_) {}
        if (voiceCall.speakerEl) {
          try {
            voiceCall.speakerEl.volume = 1;
            voiceCall.speakerEl.muted = false;
            const p = voiceCall.speakerEl.play();
            if (p && p.catch) p.catch(function () {});
          } catch (_) {}
        }
        return voiceCall.masterGain;
      }
      try {
        const gain = ctx.createGain();
        gain.gain.value = callOutputGain();
        const comp = ctx.createDynamicsCompressor();
        comp.threshold.value = -16;
        comp.knee.value = 10;
        comp.ratio.value = 2.5;
        comp.attack.value = 0.003;
        comp.release.value = 0.12;
        gain.connect(comp);
        comp.connect(ctx.destination);
        voiceCall.masterGain = gain;
        voiceCall.compressor = comp;
        voiceCall.speakerDest = null;
        return gain;
      } catch (_) {
        return null;
      }
    }
    function silenceAllCallAudio() {
      stopTtsPlayback();
      stopRingAudio();
      killSpeechSynthesis();
      try {
        if (voiceCall.masterGain) voiceCall.masterGain.gain.value = 0;
      } catch (_) {}
      if (voiceCall.speakerEl) {
        try { voiceCall.speakerEl.pause(); } catch (_) {}
        try { voiceCall.speakerEl.muted = true; } catch (_) {}
        try { voiceCall.speakerEl.srcObject = null; } catch (_) {}
        try { voiceCall.speakerEl.removeAttribute('src'); } catch (_) {}
      }
      if (voiceCall.remoteAudio) {
        try { voiceCall.remoteAudio.pause(); } catch (_) {}
        try { voiceCall.remoteAudio.srcObject = null; } catch (_) {}
      }
      stopRemoteAudioGraph();
      const ctx = voiceCall.audioCtx;
      voiceCall.audioCtx = null;
      voiceCall.masterGain = null;
      voiceCall.compressor = null;
      voiceCall.speakerDest = null;
      if (ctx && ctx.state !== 'closed') {
        try { ctx.close(); } catch (_) {}
      }
    }
    async function pickSpeakerSinkId() {
      if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return '';
      try {
        const list = await navigator.mediaDevices.enumerateDevices();
        const outs = list.filter(function (d) { return d.kind === 'audiooutput'; });
        if (!outs.length) return '';
        const prefer = outs.find(function (d) {
          const n = String(d.label || '').toLowerCase();
          return /speaker|haut.?parleur|loud|ring|speakerphone/.test(n);
        });
        return (prefer || outs[outs.length - 1] || outs[0]).deviceId || '';
      } catch (_) {
        return '';
      }
    }
    async function routeHtmlAudio(el) {
      if (!el) return;
      el.volume = 1;
      el.muted = false;
    }
    function stopRemoteAudioGraph() {
      try { if (voiceCall.remoteSource) voiceCall.remoteSource.disconnect(); } catch (_) {}
      try { if (voiceCall.remoteGain) voiceCall.remoteGain.disconnect(); } catch (_) {}
      voiceCall.remoteSource = null;
      voiceCall.remoteGain = null;
    }
    async function attachRemoteMedia(stream) {
      if (!stream) return;
      voiceCall.remoteStream = stream;
      const a = ensureRemoteAudio();
      stopRemoteAudioGraph();
      await unlockCallAudio();
      const ctx = voiceCall.audioCtx;
      /* Mobile : uniquement Web Audio → haut-parleur (l’élément <audio> part vers l’écouteur). */
      if (isMobileCall && ctx && ctx.state !== 'closed') {
        try {
          if (ctx.state === 'suspended') await ctx.resume();
          a.pause();
          a.srcObject = null;
          const out = wireCallOutput();
          voiceCall.remoteSource = ctx.createMediaStreamSource(stream);
          voiceCall.remoteGain = ctx.createGain();
          voiceCall.remoteGain.gain.value = voiceCall.speakerOn === false ? 0.85 : 1.55;
          voiceCall.remoteSource.connect(voiceCall.remoteGain);
          voiceCall.remoteGain.connect(out || ctx.destination);
          return;
        } catch (_) {}
      }
      a.srcObject = stream;
      a.muted = false;
      a.volume = 1;
      try {
        await a.play();
      } catch (_) {
        setTimeout(function () { a.play().catch(function () {}); }, 50);
      }
      if (ctx && ctx.state !== 'closed') {
        try {
          if (ctx.state === 'suspended') await ctx.resume();
          const out = wireCallOutput();
          voiceCall.remoteSource = ctx.createMediaStreamSource(stream);
          voiceCall.remoteGain = ctx.createGain();
          voiceCall.remoteGain.gain.value = 1.2;
          voiceCall.remoteSource.connect(voiceCall.remoteGain);
          voiceCall.remoteGain.connect(out || ctx.destination);
        } catch (_) {}
      }
    }
    function syncSpeakerUi() {
      if (callSpeakerBtn) {
        callSpeakerBtn.classList.toggle('is-on', !!voiceCall.speakerOn);
        callSpeakerBtn.setAttribute('aria-pressed', voiceCall.speakerOn ? 'true' : 'false');
        callSpeakerBtn.innerHTML = voiceCall.speakerOn
          ? '<i class="fa-solid fa-volume-high"></i>'
          : '<i class="fa-solid fa-volume-xmark"></i>';
      }
      if (callSpeakerLab) {
        callSpeakerLab.textContent = voiceCall.speakerOn ? 'Haut-parleur' : 'Écouteur';
      }
    }
    async function setSpeakerOn(on) {
      voiceCall.speakerOn = !!on;
      syncSpeakerUi();
      await unlockCallAudio();
      wireCallOutput();
      if (voiceCall.remoteStream) {
        await attachRemoteMedia(voiceCall.remoteStream);
      } else if (voiceCall.remoteAudio) {
        await routeHtmlAudio(voiceCall.remoteAudio);
      }
      if (ttsAudioEl) {
        await routeHtmlAudio(ttsAudioEl);
        try { ttsAudioEl.volume = voiceCall.speakerOn ? 1 : 0.55; } catch (_) {}
      }
    }
    function stopRingAudio() {
      const nodes = voiceCall.ringNodes || [];
      voiceCall.ringNodes = [];
      nodes.forEach(function (n) {
        try { if (n.stop) n.stop(0); } catch (_) {}
        try { if (n.disconnect) n.disconnect(); } catch (_) {}
      });
    }
    function playPhoneRingBurst(ctx) {
      return new Promise(function (resolve) {
        if (!voiceCall.active) { resolve(); return; }
        try {
          const out = typeof wireCallOutput === 'function' ? wireCallOutput() : null;
          const now = ctx.currentTime;
          [0, 0.22].forEach(function (off) {
            const o = ctx.createOscillator();
            const g = ctx.createGain();
            o.type = 'sine';
            o.frequency.value = off ? 480 : 400;
            g.gain.setValueAtTime(0.0001, now + off);
            g.gain.exponentialRampToValueAtTime(0.45, now + off + 0.04);
            g.gain.exponentialRampToValueAtTime(0.0001, now + off + 0.7);
            o.connect(g);
            g.connect(out || ctx.destination);
            o.start(now + off);
            o.stop(now + off + 0.75);
            voiceCall.ringNodes.push(o, g);
          });
        } catch (_) {}
        setTimeout(function () { resolve(); }, voiceCall.active ? 850 : 0);
      });
    }
    /** Plusieurs sonneries (pas un seul coup) puis Keyna décroche. */
    async function simulateIncomingRing() {
      const answerOn = 3;
      setCallStatus('Appel en cours');
      setCallQos('is-wait', 'Appel en cours');
      await unlockCallAudio();
      let ctx = voiceCall.audioCtx;
      try {
        if (!ctx || ctx.state === 'closed') {
          const Ctx = window.AudioContext || window.webkitAudioContext;
          if (Ctx) {
            voiceCall.audioCtx = new Ctx();
            ctx = voiceCall.audioCtx;
          }
        }
        if (ctx && ctx.state === 'suspended') await ctx.resume();
      } catch (_) {}
      for (let i = 1; i <= 7; i++) {
        if (!voiceCall.active) break;
        setCallStatus('Appel en cours');
        setCallQos('is-wait', 'Appel en cours');
        if (ctx) await playPhoneRingBurst(ctx);
        else await sleep(900);
        if (!voiceCall.active) break;
        if (i >= answerOn) {
          setCallStatus('Keyna décroche…');
          setCallQos('is-ok', 'Appel connecté');
          await sleep(280);
          break;
        }
        await sleep(2000);
      }
    }
    function wantsHumanAgent(text) {
      const t = String(text || '');
      return /agent\s+humain|conseiller(\s+humain)?|op[eé]rateur|advisor|human\s+agent|parler\s+(à|a|avec)\s+(un\s+)?(humain|personne|agent|conseiller)|transfer|transfert|humain|mettre\s+en\s+(contact|relation)|en\s+contact\s+avec|joindre\s+(un\s+)?(agent|conseiller)|parler\s+à\s+quelqu.?un|une\s+personne\s+r[eé]elle|vrai\s+agent|live\s+agent|real\s+person/i.test(t);
    }
    function replyPromisesHumanTransfer(text) {
      return /transf[eè]re|je\s+(vous\s+)?(mets|met)\s+en\s+(contact|relation)|je\s+(vais\s+)?(appeler|joindre|contacter)\s+(un\s+)?(agent|conseiller)|connecting\s+you|transfer(ring)?\s+you/i.test(String(text || ''));
    }
    function detectUrgentYes(text) {
      return /^(oui|yes|sim|urgent|نعم)/i.test(String(text || '').trim())
        || /\b(urgent|urgence|immédiat|immediat|maintenant|now)\b/i.test(text);
    }
    function wantsLeaveMessage(text) {
      const t = String(text || '');
      return /\b(laisser?\s+(un\s+)?message|message\s+vocal|leave\s+a?\s*message|voicemail|rappeler|rappelez)\b/i.test(t)
        && !/\b(cette\s+ligne|sur\s+l.?appel|tout\s+de\s+suite|immédiatement)\b/i.test(t);
    }
    function wantsOnThisLine(text) {
      const t = String(text || '');
      return /\b(cette\s+ligne|sur\s+(cette\s+)?(ligne|appel)|directement|tout\s+de\s+suite|immédiatement|transfér|transfer|assister\s+(maintenant|ici)|on\s+this\s+(line|call))\b/i.test(t);
    }
    function detectLater(text) {
      return /\b(plus\s+tard|later|demain|après|apres)\b/i.test(String(text || ''));
    }
    async function voiceApi(action, extra) {
      const body = Object.assign({
        action: action,
        visitor_id: visitorId(),
        language: language || 'fr',
        client_name: displayName() || (profile && profile.nom) || ''
      }, extra || {});
      const res = await fetch(VOICE_API, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(body)
      });
      return res.json().catch(function () { return null; });
    }
    function voiceRtcConfig() {
      const turnFirst = isMobileCall;
      const stun = [
        { urls: 'stun:stun.l.google.com:19302' },
        { urls: 'stun:stun1.l.google.com:19302' },
        { urls: 'stun:stun2.l.google.com:19302' }
      ];
      const turn = [
        {
          urls: 'turn:openrelay.metered.ca:443?transport=tcp',
          username: 'openrelayproject',
          credential: 'openrelayproject'
        },
        {
          urls: 'turn:openrelay.metered.ca:443',
          username: 'openrelayproject',
          credential: 'openrelayproject'
        },
        {
          urls: 'turn:openrelay.metered.ca:80',
          username: 'openrelayproject',
          credential: 'openrelayproject'
        },
        { urls: 'stun:openrelay.metered.ca:80' }
      ];
      return {
        iceServers: turnFirst ? turn.concat(stun) : stun.concat(turn),
        iceCandidatePoolSize: 16,
        bundlePolicy: 'max-bundle',
        rtcpMuxPolicy: 'require',
        iceTransportPolicy: 'all'
      };
    }
    async function getVoiceMicStream() {
      if (voiceCall.stream) {
        const live = voiceCall.stream.getAudioTracks().some(function (t) { return t.readyState === 'live'; });
        if (live) return voiceCall.stream;
      }
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        throw new Error('getUserMedia unavailable');
      }
      const detailed = {
        audio: {
            echoCancellation: true,
            noiseSuppression: true,
            autoGainControl: true,
            channelCount: 1
        },
        video: false
      };
      try {
        voiceCall.stream = await navigator.mediaDevices.getUserMedia(detailed);
      } catch (_) {
        voiceCall.stream = await navigator.mediaDevices.getUserMedia({ audio: true, video: false });
      }
      return voiceCall.stream;
    }
    function tuneVoicePc(pc) {
      if (!pc) return;
      try {
        pc.getSenders().forEach(function (sender) {
          if (!sender.track || sender.track.kind !== 'audio') return;
          const params = sender.getParameters();
          if (!params.encodings || !params.encodings.length) params.encodings = [{}];
          params.encodings[0].maxBitrate = 64 * 1000;
          params.encodings[0].priority = 'high';
          params.encodings[0].networkPriority = 'high';
          sender.setParameters(params).catch(function () {});
        });
      } catch (_) {}
      try {
        const receivers = pc.getReceivers ? pc.getReceivers() : [];
        receivers.forEach(function (r) {
          if (r.track && r.track.kind === 'audio') {
            try { r.track.contentHint = 'speech'; } catch (_) {}
          }
        });
      } catch (_) {}
    }
    function ensureRemoteAudio() {
      if (voiceCall.remoteAudio) return voiceCall.remoteAudio;
      const a = document.createElement('audio');
      a.autoplay = true;
      a.setAttribute('playsinline', 'true');
      a.setAttribute('webkit-playsinline', 'true');
      a.playsInline = true;
      a.volume = 1;
      a.style.position = 'fixed';
      a.style.width = '1px';
      a.style.height = '1px';
      a.style.opacity = '0';
      a.style.pointerEvents = 'none';
      document.body.appendChild(a);
      voiceCall.remoteAudio = a;
      return a;
    }
    function stopQosMonitor() {
      if (voiceCall.qosIv) {
        clearInterval(voiceCall.qosIv);
        voiceCall.qosIv = null;
      }
    }
    function startQosMonitor() {
      stopQosMonitor();
      voiceCall.qosIv = setInterval(async function () {
        if (!voiceCall.pc || !voiceCall.active || voiceCall.phase !== 'agent') return;
        const st = voiceCall.pc.connectionState;
        const ice = voiceCall.pc.iceConnectionState;
        if (st === 'connected' || ice === 'connected' || ice === 'completed') {
          /* Ne pas écraser un vrai problème, mais sortir de « Reconnexion » dès que c’est OK */
          if (callQosEl && callQosEl.classList.contains('is-wait')) {
            setCallQos('is-ok', language === 'en' ? 'Call connected' : 'Appel connecté');
            setCallStatus(language === 'en' ? 'On the line with advisor' : 'En ligne avec le conseiller');
          }
        }
        try {
          const stats = await voiceCall.pc.getStats();
          let loss = 0;
          let rtt = 0;
          stats.forEach(function (r) {
            if (r.type === 'inbound-rtp' && (!r.kind || r.kind === 'audio')) {
              const sent = (r.packetsReceived || 0) + (r.packetsLost || 0);
              if (sent > 20) loss = Math.max(loss, (r.packetsLost || 0) / sent);
            }
            if (r.type === 'candidate-pair' && r.state === 'succeeded' && r.currentRoundTripTime != null) {
              rtt = Math.max(rtt, r.currentRoundTripTime);
            }
          });
          if ((st === 'connected' || ice === 'connected' || ice === 'completed') && loss < 0.18 && rtt < 0.7) {
            setCallQos('is-ok', language === 'en' ? 'Call connected' : 'Appel connecté');
          } else if (loss > 0.2 || rtt > 0.8) {
            setCallQos('is-weak', language === 'en' ? 'Weak signal' : 'Signal faible');
          }
        } catch (_) {}
      }, 3000);
    }
    function normalizeRtcPayload(v) {
      if (v == null) return v;
      if (typeof v === 'string') {
        const t = v.trim();
        if ((t[0] === '{' || t[0] === '[') && t.length > 1) {
          try { return JSON.parse(t); } catch (_) { return v; }
        }
      }
      return v;
    }
    async function flushPendingIce() {
      if (!voiceCall.pc || !voiceCall.pc.remoteDescription) return;
      const pending = voiceCall.pendingIce || [];
      voiceCall.pendingIce = [];
      for (let i = 0; i < pending.length; i++) {
        try { await voiceCall.pc.addIceCandidate(pending[i]); } catch (_) {}
      }
    }
    function scheduleStableRecover(callId, reason) {
      if (!voiceCall.pc || !callId || voiceCall.phase !== 'agent') return;
      if (voiceCall.reconnecting) return;
      const now = Date.now();
      if (voiceCall.lastRecoverAt && (now - voiceCall.lastRecoverAt) < 8000) return;
      if (voiceCall.reconnectTimer) clearTimeout(voiceCall.reconnectTimer);
      /* Attendre : les « disconnected » mobiles sont souvent temporaires */
      voiceCall.reconnectTimer = setTimeout(async function () {
        voiceCall.reconnectTimer = null;
        if (!voiceCall.pc || !voiceCall.active || voiceCall.phase !== 'agent') return;
        const ice = voiceCall.pc.iceConnectionState;
        const st = voiceCall.pc.connectionState;
        if (ice === 'connected' || ice === 'completed' || st === 'connected') {
          setCallQos('is-ok', language === 'en' ? 'Call connected' : 'Appel connecté');
          return;
        }
        if (ice !== 'failed' && st !== 'failed' && ice !== 'disconnected' && st !== 'disconnected') return;
        if (voiceCall.reconnectTries >= 2) {
          setCallQos('is-weak', language === 'en' ? 'Weak signal' : 'Signal faible');
          return;
        }
        voiceCall.reconnectTries += 1;
        voiceCall.lastRecoverAt = Date.now();
        voiceCall.reconnecting = true;
        setCallQos('is-wait', language === 'en' ? 'Stabilizing…' : 'Stabilisation…');
        try {
          if (voiceCall.pc.restartIce) voiceCall.pc.restartIce();
          /* Soft recover only — pas de nouvel offer sauf si vraiment failed */
          if (st === 'failed' || ice === 'failed') {
            const offer = await voiceCall.pc.createOffer({
              iceRestart: true,
              offerToReceiveAudio: true,
              offerToReceiveVideo: false
            });
            await voiceCall.pc.setLocalDescription(offer);
            await voiceApi('signal', {
              call_id: callId,
              type: 'offer',
              sdp: voiceCall.pc.localDescription
            });
          }
        } catch (_) {
          /* rester en écoute ; le poll continue */
        } finally {
          voiceCall.reconnecting = false;
        }
      }, reason === 'failed' ? 1500 : 4500);
    }
    async function startClientRtc(callId) {
      try {
        await unlockCallAudio();
        setCallQos('is-wait', language === 'en' ? 'Connecting…' : 'Connexion en cours…');
        const stream = await getVoiceMicStream();
        if (voiceCall.reconnectTimer) {
          clearTimeout(voiceCall.reconnectTimer);
          voiceCall.reconnectTimer = null;
        }
        if (voiceCall.pc) {
          try { voiceCall.pc.close(); } catch (_) {}
        }
        voiceCall.pc = new RTCPeerConnection(voiceRtcConfig());
        voiceCall.reconnectTries = 0;
        voiceCall.reconnecting = false;
        voiceCall.pendingIce = [];
        voiceCall.lastRecoverAt = 0;
        stream.getTracks().forEach(function (t) {
          try { t.contentHint = 'speech'; } catch (_) {}
          try { t.enabled = true; } catch (_) {}
          voiceCall.pc.addTrack(t, stream);
        });
        voiceCall.pc.ontrack = function (ev) {
          const media = (ev.streams && ev.streams[0]) ? ev.streams[0] : new MediaStream([ev.track]);
          attachRemoteMedia(media);
          setCallQos('is-ok', language === 'en' ? 'Call connected' : 'Appel connecté');
          if (voiceCall.phase === 'agent') {
            setCallStatus(language === 'en' ? 'On the line with advisor' : 'En ligne avec le conseiller');
          }
        };
        voiceCall.pc.onicecandidate = function (ev) {
          if (!ev.candidate || !callId) return;
          voiceApi('signal', {
            call_id: callId,
            type: 'ice',
            candidate: ev.candidate
          }).catch(function () {});
        };
        voiceCall.pc.oniceconnectionstatechange = function () {
          const ice = voiceCall.pc && voiceCall.pc.iceConnectionState;
          if (ice === 'checking') {
            setCallQos('is-wait', language === 'en' ? 'Connecting…' : 'Connexion en cours…');
          } else if (ice === 'connected' || ice === 'completed') {
            voiceCall.reconnectTries = 0;
            setCallQos('is-ok', language === 'en' ? 'Call connected' : 'Appel connecté');
            tuneVoicePc(voiceCall.pc);
            if (voiceCall.phase === 'agent') {
              setCallStatus(language === 'en' ? 'On the line with advisor' : 'En ligne avec le conseiller');
            }
          } else if (ice === 'disconnected') {
            setCallQos('is-weak', language === 'en' ? 'Weak signal' : 'Signal faible');
            scheduleStableRecover(callId, 'disconnected');
          } else if (ice === 'failed') {
            scheduleStableRecover(callId, 'failed');
          }
        };
        voiceCall.pc.onconnectionstatechange = function () {
          const st = voiceCall.pc && voiceCall.pc.connectionState;
          if (st === 'connecting') {
            setCallQos('is-wait', language === 'en' ? 'Connecting…' : 'Connexion en cours…');
          } else if (st === 'connected') {
            voiceCall.reconnectTries = 0;
            tuneVoicePc(voiceCall.pc);
            setCallQos('is-ok', language === 'en' ? 'Call connected' : 'Appel connecté');
            if (voiceCall.phase === 'agent') {
              setCallStatus(language === 'en' ? 'On the line with advisor' : 'En ligne avec le conseiller');
              startQosMonitor();
              if (voiceCall.remoteStream) attachRemoteMedia(voiceCall.remoteStream);
            }
          } else if (st === 'disconnected') {
            setCallQos('is-weak', language === 'en' ? 'Weak signal' : 'Signal faible');
            scheduleStableRecover(callId, 'disconnected');
          } else if (st === 'failed') {
            scheduleStableRecover(callId, 'failed');
          }
        };
        const offer = await voiceCall.pc.createOffer({
          offerToReceiveAudio: true,
          offerToReceiveVideo: false,
          voiceActivityDetection: true
        });
        await voiceCall.pc.setLocalDescription(offer);
        await voiceApi('signal', {
          call_id: callId,
          type: 'offer',
          sdp: voiceCall.pc.localDescription
        });
        tuneVoicePc(voiceCall.pc);
      } catch (_) {
        setCallQos('is-bad', language === 'en' ? 'Audio link failed' : 'Lien audio indisponible');
      }
    }
    async function pollTransfer() {
      if (!voiceCall.transferCallId || !voiceCall.active) return;
      const data = await voiceApi('poll', {
        call_id: voiceCall.transferCallId,
        after_signal: voiceCall.lastSignal
      });
      if (!data || !data.success || !data.call) return;
      const call = data.call;
      if (Array.isArray(data.signals) && voiceCall.pc && !voiceCall.useInfobip) {
        for (let i = 0; i < data.signals.length; i++) {
          const s = data.signals[i];
          if (!s || s.from === 'client') continue;
          voiceCall.lastSignal = s.id || voiceCall.lastSignal;
          try {
            if (s.type === 'answer' && s.sdp) {
              const sdp = normalizeRtcPayload(s.sdp);
              await voiceCall.pc.setRemoteDescription(sdp);
              await flushPendingIce();
              setCallQos('is-ok', language === 'en' ? 'Call connected' : 'Appel connecté');
            } else if (s.type === 'ice' && s.candidate) {
              const cand = normalizeRtcPayload(s.candidate);
              if (!voiceCall.pc.remoteDescription) {
                voiceCall.pendingIce = voiceCall.pendingIce || [];
                voiceCall.pendingIce.push(cand);
              } else {
                await voiceCall.pc.addIceCandidate(cand);
              }
            }
          } catch (_) {}
        }
      }
      if (call.status === 'connected' && voiceCall.phase === 'transfer') {
        voiceCall.phase = 'agent';
        stopSpeechRecognition();
        const agentName = call.agent_name || 'le conseiller';
        const ann = agentName + ' a répondu à votre appel, je vous laisse communiquer avec lui.';
        addBubble('in', ann);
        history.push({ side: 'in', text: ann, time: nowTime() });
        save();
        inboxLog('ai', ann);
        /* Ne pas lancer TTS ici : ça coupe le WebRTC / haut-parleur sur mobile */
        setCallStatus('En ligne avec ' + agentName);
        setCallQos('is-ok', 'Appel connecté');
        if (callHintEl) {
          callHintEl.textContent = 'Keyna s’est retirée. Gardez le haut-parleur activé. Parlez avec le conseiller.';
        }
        if (voiceCall.useInfobip) {
          const agentIdt = String(call.webrtc_agent_identity || '');
          voiceCall.ibAgentIdentity = agentIdt;
          await callAgentViaInfobip(agentIdt);
        } else if (voiceCall.remoteStream) {
          attachRemoteMedia(voiceCall.remoteStream);
        }
        startQosMonitor();
        /* Poll plus rapide pendant la conversation agent */
        if (voiceCall.pollIv) clearInterval(voiceCall.pollIv);
        voiceCall.pollIv = setInterval(function () { pollTransfer(); }, 450);
        return;
      }
      if (call.status === 'ringing' && voiceCall.phase === 'transfer') {
        const elapsed = Date.now() / 1000 - (call.ring_started_ts || 0);
        const beat = Math.floor(elapsed / 2) + 1;
        setCallStatus(call.presence_hint
          ? 'Ça sonne chez l’équipe…'
          : 'Appel conseiller en cours…');
        if (beat > 7) {
          await handleAdminNoAnswer(call);
        }
        return;
      }
      if (call.status === 'ended' && voiceCall.phase === 'agent') {
        voiceCall.phase = 'wrap';
        await keynaReturnAfterAgent();
      }
    }
    async function handleAdminNoAnswer(call) {
      const attempt = Number(call.attempt || 1);
      if (attempt < 2) {
        const msg = 'Personne n’a répondu, essayons à nouveau.';
        setCallStatus('Nouvelle tentative…');
        addBubble('in', msg);
        history.push({ side: 'in', text: msg, time: nowTime() });
        save();
        await speakMessage(msg, language || 'fr', null);
        await voiceApi('transfer_retry', { call_id: voiceCall.transferCallId });
        return;
      }
      const sorry = 'Je suis désolée, aucun conseiller n’est disponible pour le moment. '
        + 'Votre demande a bien été transmise à l’équipe : on vous rappellera dès que possible. '
        + 'Souhaitez-vous laisser un message précis pour qu’ils traitent votre cas rapidement ?';
      voiceCall.phase = 'leave_msg';
      if (voiceCall.pollIv) {
        clearInterval(voiceCall.pollIv);
        voiceCall.pollIv = null;
      }
      try {
        await voiceApi('hangup', {
          call_id: voiceCall.transferCallId,
          reason: 'no_answer'
        });
      } catch (_) {}
      try { cleanupInfobipClient(); } catch (_) {}
      voiceCall.transferCallId = '';
      addBubble('in', sorry);
      history.push({ side: 'in', text: sorry, time: nowTime() });
      save();
      setCallStatus('Message pour l’équipe ?');
      await speakMessage(sorry, language || 'fr', null);
      voiceCall.busy = false;
      startSpeechRecognition();
    }
    async function keynaReturnAfterAgent() {
      stopSpeechRecognition();
      const variants = language === 'en'
        ? [
          'I’m back with you. How can I help further?',
          'Welcome back — I’m here if you still need anything.',
          'The advisor has left the line. Tell me if there’s anything else.'
        ]
        : [
          'Je suis de nouveau avec vous. Comment puis-je encore vous aider ?',
          'Me revoilà. Dites-moi s’il vous reste une question.',
          'Le conseiller a quitté la ligne. Je reste disponible pour la suite.',
          'Parfait, je reprends. Besoin d’autre chose ?'
        ];
      const ask = variants[Math.floor(Math.random() * variants.length)];
      addBubble('in', ask);
      history.push({ side: 'in', text: ask, time: nowTime() });
      save();
      setCallStatus('Keyna revient…');
      await speakMessage(ask, language || 'fr', null);
      voiceCall.phase = 'ready';
      voiceCall.busy = false;
      startSpeechRecognition();
    }
    async function refuseCallTransferTakeMessage() {
      stopSpeechRecognition();
      const say = language === 'en'
        ? 'I cannot transfer this call to an advisor. You may leave a message for the team, and they will get back to you.'
        : 'Je ne peux pas transférer cet appel à un conseiller. Vous pouvez laisser un message à l’équipe, qui vous recontactera.';
      addBubble('in', say);
      history.push({ side: 'in', text: say, time: nowTime() });
      save();
      inboxLog('ai', say);
      setCallStatus('Message pour l’équipe');
      await speakMessage(say, language || 'fr', null);
      voiceCall.phase = 'leave_msg';
      await startCallLeaveRecording();
      voiceCall.busy = false;
      startSpeechRecognition();
    }
    async function beginHumanTransfer(urgent) {
      if (!callTransferAllowed()) {
        await refuseCallTransferTakeMessage();
        return;
      }
      voiceCall.phase = 'transfer';
      voiceCall.transferUrgent = !!urgent;
      stopSpeechRecognition();
      stopKeynaRealtime();
      setCallStatus('Transfert…');
      setCallQos('is-wait', language === 'en' ? 'Transferring…' : 'Transfert en cours…');
      const say = 'D’accord, alors je vous mets en contact avec l’équipe. Un instant s’il vous plaît.';
      addBubble('in', say);
      history.push({ side: 'in', text: say, time: nowTime() });
      save();
      inboxLog('ai', say);
      /* Lancer le transfert tout de suite (ne pas attendre la fin du TTS) */
      const speakP = speakMessage(say, language || 'fr', null).catch(function () {});
      try {
        await postEvent(urgent ? 'human_urgent' : 'human');
      } catch (_) {}
      let res = null;
      try {
        res = await voiceApi('transfer_start', { urgent: !!urgent });
      } catch (_) {
        res = null;
      }
      if (!res || !res.success || !res.call) {
        await speakP;
        const fail = 'Je n’ai pas pu joindre l’équipe pour le moment. Puis-je prendre un message pour qu’un conseiller vous rappelle ?';
        setCallStatus('Transfert impossible');
        setCallQos('is-bad', 'Transfert échoué');
        await speakMessage(fail, language || 'fr', null);
        voiceCall.phase = 'leave_msg';
        await startCallLeaveRecording();
        voiceCall.busy = false;
        startSpeechRecognition();
        return;
      }
      voiceCall.transferCallId = res.call.id;
      voiceCall.lastSignal = '';
      setCallStatus('Ça sonne chez l’équipe…');
      setCallQos('is-wait', 'Appel conseiller…');
      const okIb = await startInfobipClientLeg(res);
      if (!okIb) {
        await startClientRtc(voiceCall.transferCallId);
      }
      if (voiceCall.pollIv) clearInterval(voiceCall.pollIv);
      voiceCall.pollIv = setInterval(function () { pollTransfer(); }, 700);
      pollTransfer();
      await speakP;
    }
    async function startCallLeaveRecording() {
      voiceCall.leaveChunks = [];
      try {
        if (!voiceCall.stream) return;
        const mime = MediaRecorder.isTypeSupported('audio/webm;codecs=opus')
          ? 'audio/webm;codecs=opus'
          : (MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : '');
        voiceCall.leaveRecorder = mime
          ? new MediaRecorder(voiceCall.stream, { mimeType: mime })
          : new MediaRecorder(voiceCall.stream);
        voiceCall.leaveRecorder.ondataavailable = function (e) {
          if (e.data && e.data.size) voiceCall.leaveChunks.push(e.data);
        };
        voiceCall.leaveRecorder.start();
      } catch (_) {
        voiceCall.leaveRecorder = null;
      }
    }
    async function stopCallLeaveRecordingAndUpload() {
      const rec = voiceCall.leaveRecorder;
      voiceCall.leaveRecorder = null;
      if (!rec) return;
      await new Promise(function (resolve) {
        rec.onstop = resolve;
        try { rec.stop(); } catch (_) { resolve(); }
      });
      const blob = new Blob(voiceCall.leaveChunks || [], { type: rec.mimeType || 'audio/webm' });
      voiceCall.leaveChunks = [];
      if (!blob.size) return;
      try {
        const fd = new FormData();
        fd.append('file', blob, 'message-equipe.webm');
        fd.append('kind', 'audio');
        fd.append('language', language || 'fr');
        fd.append('visitor_id', visitorId());
        try { fd.append('profile', JSON.stringify(profile)); } catch (_) {}
        await fetch(MEDIA_URL, { method: 'POST', credentials: 'same-origin', body: fd });
      } catch (_) {}
    }
    async function beginCallLeaveMessage() {
      voiceCall.phase = 'leave_msg';
      const ask = 'D’accord. Dites votre message.';
      addBubble('in', ask);
      history.push({ side: 'in', text: ask, time: nowTime() });
      save();
      inboxLog('ai', ask);
      setCallStatus('Enregistrement du message…');
      await speakMessage(ask, language || 'fr', null);
      await startCallLeaveRecording();
      voiceCall.busy = false;
      if (voiceCall.usePtt) setCallStatus('Appuyez et dites votre message');
      else startSpeechRecognition();
    }
    async function transferToHumanNow(urgent) {
      stopSpeechRecognition();
      voiceCall.busy = true;
      /* Ne jamais soumettre un formulaire implicitement lors d’un transfert.
         Seul le clic explicite du client sur « Envoyer » autorise l’envoi. */
      await beginHumanTransfer(urgent !== false);
      voiceCall.busy = false;
    }
    function setCallListening(on) {
      if (callOv) callOv.classList.toggle('is-listening', !!on);
    }
    function formatCallTimer(sec) {
      const s = Math.max(0, Math.floor(sec || 0));
      const m = Math.floor(s / 60);
      const r = s % 60;
      return String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
    }
    function stopCallTimer() {
      if (voiceCall.timerId) {
        clearInterval(voiceCall.timerId);
        voiceCall.timerId = null;
      }
    }
    function startCallTimer() {
      stopCallTimer();
      voiceCall.startedAt = Date.now();
      if (callTimerEl) callTimerEl.textContent = '00:00';
      voiceCall.timerId = setInterval(function () {
        if (callTimerEl) {
          callTimerEl.textContent = formatCallTimer((Date.now() - voiceCall.startedAt) / 1000);
        }
      }, 1000);
    }
    /** Présentation d’ouverture — formulations variées, même sens ; Bonjour/Bonsoir selon l’heure. */
    function callDayGreeting(lang) {
      const h = new Date().getHours();
      const night = (h < 5 || h >= 18);
      const map = {
        fr: night ? 'Bonsoir' : 'Bonjour',
        en: night ? 'Good evening' : 'Good morning',
        pt: night ? 'Boa noite' : 'Bom dia',
        ar: night ? 'مساء الخير' : 'صباح الخير'
      };
      return map[lang] || map.fr;
    }
    function pickPhraseList(list) {
      if (!list || !list.length) return '';
      return list[Math.floor(Math.random() * list.length)];
    }
    function callIntroScript() {
      const g = callDayGreeting('fr');
      const openers = [
        g + '. Keyna Lundvall, Paisible Fly. En quelle langue puis-je vous aider ?',
        g + '. Ici Keyna, assistante Paisible Fly. Quelle langue préférez-vous ?',
        g + '. Keyna à l’appareil. Français, English, português, ou une autre langue ?'
      ];
      return pickPhraseList(openers);
    }
    /** Consignes + ouverture selon la langue — formulations variées. */
    function callInstructionsScript(lang) {
      const variants = {
        fr: [
          'Très bien, en français. Dites-moi directement votre besoin.',
          'D’accord, on continue en français. Comment puis-je vous aider ?',
          'Parfait. Quelle est votre demande ?'
        ],
        en: [
          'Great — English it is. How can I help you?',
          'Alright, in English. What do you need?'
        ],
        pt: [
          'Perfeito, em português. Como posso ajudar?',
          'Ótimo. Qual é a sua necessidade?'
        ],
        ar: [
          'تمام، سنكمل بالعربية. أنت تتكلم وأنا أستمع، ثم أجيب، ثم أستمع من جديد. كيف يمكنني مساعدتك؟',
          'حسناً، المساعدة بالعربية. تحدث بوضوح: أستمع، أجيب، ثم أستمع مجدداً. بماذا أقدر أخدمك؟'
        ],
        es: [
          'Perfecto, continuaremos en español. Usted habla, yo escucho, respondo y vuelvo a escuchar. ¿Cómo puedo ayudarle?'
        ],
        de: [
          'Perfekt, wir sprechen weiter auf Deutsch. Sie sprechen, ich höre zu, antworte und höre wieder zu. Wie kann ich Ihnen helfen?'
        ],
        it: [
          'Perfetto, continueremo in italiano. Lei parla, io ascolto, rispondo e poi ascolto di nuovo. Come posso aiutarla?'
        ],
        sw: [
          'Sawa, tutaendelea kwa Kiswahili. Unazungumza, ninasikiliza, ninajibu, kisha ninasikiliza tena. Ninaweza kukusaidiaje?'
        ],
        ln: [
          'Malamu, tokokoba na Lingala. Yo loba, ngai nayoka, nayanola, mpe nayoka lisusu. Nakoki kosalisa yo ndenge nini?'
        ],
        ru: [
          'Хорошо, продолжим на русском языке. Вы говорите, я слушаю, отвечаю и снова слушаю. Чем я могу вам помочь?'
        ],
        zh: [
          '好的，我们继续使用中文。您说，我听，然后回答，再继续听。请问我能怎样帮助您？'
        ],
        tr: [
          'Tamam, Türkçe devam edeceğiz. Siz konuşun, ben dinleyip cevap vereyim ve tekrar dinleyeyim. Nasıl yardımcı olabilirim?'
        ]
      };
      const list = variants[lang] || [
        'Language selected. Please speak clearly. I will listen, answer in your language, then listen again. How can I help you?'
      ];
      return pickPhraseList(list);
    }
    async function callInstructionsForLanguage(lang) {
      const builtIn = ['fr', 'en', 'pt', 'ar', 'es', 'de', 'it', 'sw', 'ln', 'ru', 'zh', 'tr'];
      if (builtIn.indexOf(lang) >= 0) return callInstructionsScript(lang);
      try {
        const res = await fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({
            agent_id: 'pub',
            visitor_id: visitorId(),
            message: 'Réponds uniquement dans la langue ISO « ' + lang + ' » avec une phrase courte disant : '
              + 'Nous continuons dans cette langue. Vous parlez, j’écoute, je réponds puis j’écoute encore. Comment puis-je vous aider ?',
            history: [],
            language: lang,
            profile: profile,
            channel: 'language_setup'
          })
        });
        const data = await res.json().catch(function () { return null; });
        const translated = sanitizeAiText(data && (data.reply || data.message) ? String(data.reply || data.message) : '');
        if (translated) return translated;
      } catch (_) {}
      return callInstructionsScript(lang);
    }
    function voiceChatLinkReminder(reply, lang) {
      const hasLink = /https?:\/\/|paisiblefly\.com|\/[a-z0-9\-]+\.php|\+\d{8,}|\bRDV-|\bB-\d{3}/i.test(String(reply || ''));
      if (!hasLink) return reply;
      const tips = {
        fr: ' Après notre appel, vous retrouverez ce lien, l’adresse ou le numéro dans le chat.',
        en: ' After our call, you will find this link, address or number in the chat.',
        pt: ' Depois da chamada, encontrará este link, endereço ou número no chat.',
        ar: ' بعد المكالمة ستجد هذا الرابط أو العنوان أو الرقم في المحادثة.'
      };
      const tip = tips[lang] || tips.fr;
      if (String(reply).indexOf(tip.trim()) >= 0) return reply;
      return String(reply || '').trim() + tip;
    }
    function detectCallLanguage(text) {
      const t = String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
      if (/arab|arabe|\u0639\u0631\u0628|\u0627\u0644\u0639\u0631\u0628/i.test(text) || /\barab/i.test(t)) return 'ar';
      if (/portug|portugais|portuguese|\bpt\b/.test(t)) return 'pt';
      if (/english|anglais|\ben\b/.test(t)) return 'en';
      if (/francais|french|\bfr\b|france/.test(t)) return 'fr';
      const aliases = [
        ['ln', /\b(lingala)\b/],
        ['sw', /\b(swahili|kiswahili)\b/],
        ['es', /\b(espanol|espagnol|spanish|castellano)\b/],
        ['de', /\b(allemand|german|deutsch)\b/],
        ['it', /\b(italien|italiano|italian)\b/],
        ['nl', /\b(neerlandais|dutch|nederlands)\b/],
        ['ru', /\b(russe|russian|russki)\b/],
        ['zh', /\b(chinois|chinese|mandarin|zhongwen)\b/],
        ['ja', /\b(japonais|japanese|nihongo)\b/],
        ['ko', /\b(coreen|korean|hanguk)\b/],
        ['tr', /\b(turc|turkish|turkce)\b/],
        ['hi', /\b(hindi)\b/],
        ['pl', /\b(polonais|polish|polski)\b/],
        ['ro', /\b(roumain|romanian|romana)\b/],
        ['uk', /\b(ukrainien|ukrainian)\b/],
        ['sv', /\b(suedois|swedish|svenska)\b/],
        ['el', /\b(grec|greek|ellinika)\b/],
        ['he', /\b(hebreu|hebrew|ivrit)\b/],
        ['th', /\b(thai|thailandais)\b/],
        ['vi', /\b(vietnamien|vietnamese)\b/],
        ['id', /\b(indonesien|indonesian|bahasa indonesia)\b/],
        ['ms', /\b(malais|malay|bahasa melayu)\b/],
        ['tl', /\b(tagalog|filipino)\b/]
      ];
      for (let i = 0; i < aliases.length; i++) {
        if (aliases[i][1].test(t)) return aliases[i][0];
      }
      return '';
    }
    async function detectCallLanguageWithAi(text) {
      return detectCallLanguage(text);
    }
    /** Retire la mention de langue pour garder la demande d’assistance éventuelle. */
    function stripLanguageChoice(text) {
      return String(text || '')
        .replace(/\b(francais|français|french|anglais|english|portugais|português|portuguese|arabe|arabic|العربية)\b/gi, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    }
    async function applyCallLanguage(code, pendingRequest) {
      language = code || 'fr';
      langChosen = true;
      setComposerEnabled(true);
      try { await postEvent('new_client'); } catch (_) {}
      const label = (LANGS.find(function (l) { return l.code === language; }) || {}).label || language;
      addBubble('out', label);
      history.push({ side: 'out', text: label, time: nowTime() });
      save();
      const instr = await callInstructionsForLanguage(language);
      addBubble('in', instr);
      history.push({ side: 'in', text: instr, time: nowTime() });
      save();
      inboxLog('ai', instr);
      voiceCall.lastReply = instr;
      setCallStatus(language === 'en' ? 'Keyna is speaking…' : 'Keyna parle…');
      await speakMessage(instr, language, null);
      if (!voiceCall.active) return;
      voiceCall.phase = 'ready';
      if (callHintEl) {
        callHintEl.textContent = language === 'en'
          ? 'You speak → Keyna listens → she answers → she listens again.'
          : 'Vous parlez → Keyna écoute → elle répond → elle écoute à nouveau.';
      }
      const pending = String(pendingRequest || '').trim();
      if (pending.length >= 4) {
        voiceCall.busy = false;
        await handleVoiceCallUtterance(pending);
      } else if (voiceCall.active && !voiceCall.muted) {
        voiceCall.busy = false;
        armCallListen();
      }
    }
    function stopSpeechRecognition() {
      if (voiceCall.recSilenceTimer) {
        clearTimeout(voiceCall.recSilenceTimer);
        voiceCall.recSilenceTimer = null;
      }
      if (voiceCall.recognition) {
        try { voiceCall.recognition.onresult = null; } catch (_) {}
        try { voiceCall.recognition.onend = null; } catch (_) {}
        try { voiceCall.recognition.onerror = null; } catch (_) {}
        try { voiceCall.recognition.stop(); } catch (_) {}
        voiceCall.recognition = null;
      }
      setCallListening(false);
    }
    function recognitionLangCode() {
      if (voiceCall.phase === 'lang') return 'fr-FR';
      return speechLocale(language || 'fr');
    }
    function armCallListen() {
      if (voiceCall.listenTimer) {
        clearTimeout(voiceCall.listenTimer);
        voiceCall.listenTimer = null;
      }
      if (!voiceCall.active || voiceCall.muted || voiceCall.usePtt || voiceCall.realtimeOn) return;
      const wait = Math.max(60, (voiceCall.listenAfter || 0) - Date.now());
      voiceCall.listenTimer = setTimeout(function () {
        voiceCall.listenTimer = null;
        if (!voiceCall.active || voiceCall.muted || voiceCall.busy || voiceCall.speaking || voiceCall.usePtt) return;
        startSpeechRecognition();
      }, wait);
    }
    function startSpeechRecognition() {
      if (voiceCall.realtimeOn) return;
      const Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
      if (!Rec || voiceCall.usePtt || voiceCall.muted || !voiceCall.active || voiceCall.busy) return;
      if (voiceCall.speaking || Date.now() < (voiceCall.listenAfter || 0)) {
        armCallListen();
        return;
      }
      stopSpeechRecognition();
      const rec = new Rec();
      voiceCall.recognition = rec;
      rec.lang = recognitionLangCode();
      rec.continuous = true;
      rec.interimResults = true;
      rec.maxAlternatives = 1;
      voiceCall.recBuffer = '';
      rec.onstart = function () {
        setCallListening(true);
        if (voiceCall.phase === 'lang') {
          setCallStatus('Dites votre langue…');
        } else {
          setCallStatus(language === 'en' ? 'Listening…' : 'Keyna vous écoute…');
        }
      };
      rec.onresult = function (ev) {
        if (voiceCall.muted || !voiceCall.active) return;
        let finalTxt = '';
        let interim = '';
        for (let i = ev.resultIndex; i < ev.results.length; i++) {
          const r = ev.results[i];
          const t = String((r && r[0] && r[0].transcript) || '').trim();
          if (!t) continue;
          if (r.isFinal) finalTxt += (finalTxt ? ' ' : '') + t;
          else interim += (interim ? ' ' : '') + t;
        }
        const piece = String(finalTxt || interim || '').trim();
        if (!piece) return;
        if (finalTxt) {
          voiceCall.recBuffer = (voiceCall.recBuffer ? voiceCall.recBuffer + ' ' : '') + finalTxt;
        } else {
          voiceCall.recBuffer = (voiceCall.recBuffer && !interim) ? voiceCall.recBuffer : piece;
        }
        if (voiceCall.recSilenceTimer) clearTimeout(voiceCall.recSilenceTimer);
        const words = String(voiceCall.recBuffer || piece).split(/\s+/).filter(Boolean).length;
        const wait = finalTxt
          ? (words >= 6 || /[.!?…]$/.test(String(voiceCall.recBuffer || '')) ? 40 : 90)
          : (words >= 5 ? 280 : 420);
        voiceCall.recSilenceTimer = setTimeout(function () {
          voiceCall.recSilenceTimer = null;
          const msg = String(voiceCall.recBuffer || '').trim();
          voiceCall.recBuffer = '';
          if (!msg || !voiceCall.active || voiceCall.muted) return;
          if (voiceCall.speaking || Date.now() < (voiceCall.listenAfter || 0)) return;
          if (isEchoOfKeyna(msg)) return;
          stopSpeechRecognition();
          handleVoiceCallUtterance(msg);
        }, wait);
      };
      rec.onerror = function (ev) {
        const err = String((ev && ev.error) || '');
        if (err === 'not-allowed' || err === 'service-not-allowed') {
          voiceCall.usePtt = true;
          if (callOv) callOv.classList.add('need-ptt');
          if (callHintEl) {
            callHintEl.textContent = 'Maintenez le bouton micro pour parler, puis relâchez.';
          }
          setCallStatus('Mode appui pour parler');
          return;
        }
        if (err === 'aborted' || err === 'no-speech' || err === 'network') {
          armCallListen();
        }
      };
      rec.onend = function () {
        setCallListening(false);
        if (voiceCall.active && !voiceCall.busy && !voiceCall.muted && !voiceCall.usePtt && voiceCall.recognition === rec) {
          armCallListen();
        }
      };
      try {
        rec.start();
      } catch (_) {
        setTimeout(function () {
          if (!voiceCall.active || voiceCall.usePtt || voiceCall.muted) return;
          try {
            rec.start();
          } catch (_2) {
            armCallListen();
          }
        }, 250);
      }
    }
    async function handleCallInterrupt(userText) {
      return;
    }
    async function handleVoiceCallUtterance(userText) {
      const msg = String(userText || '').trim();
      if (!msg || !voiceCall.active || voiceCall.busy || voiceCall.muted) return;
      voiceCall.busy = true;
      stopSpeechRecognition();

      /* Message pour l’équipe après échec transfert */
      if (voiceCall.phase === 'leave_msg') {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        save();
        inboxLog('in', msg);
        if (/^(non|no|pas\s+de\s+message|rien)/i.test(msg)) {
          const bye = 'Très bien. Merci de votre appel. L’équipe vous recontactera. Au revoir.';
          await speakMessage(bye, language || 'fr', null);
          endKeynaCall();
          return;
        }
        if (voiceCall.transferCallId) {
          await voiceApi('leave_message', { call_id: voiceCall.transferCallId, message: msg });
        } else {
          inboxLog('in', '[Message transféré de Keyna] ' + msg);
          try {
            await fetch(API_URL, {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
              body: JSON.stringify({
                event: 'keyna_transfer_msg',
                visitor_id: visitorId(),
                language: language || 'fr',
                message: msg,
                profile: profile
              })
            });
          } catch (_) {}
        }
        await stopCallLeaveRecordingAndUpload();
        const thanks = 'Merci, votre message a été transmis à l’équipe. Nous vous rappellerons dès disponibilité. Au revoir.';
        addBubble('in', thanks);
        history.push({ side: 'in', text: thanks, time: nowTime() });
        save();
        await speakMessage(thanks, language || 'fr', null);
        endKeynaCall();
        return;
      }

      /* Satisfaction après agent — désactivée : continuer normalement */
      if (voiceCall.phase === 'satisfaction') {
        voiceCall.phase = 'ready';
      }

      /* Pendant transfert : ne pas interrompre la logique poll */
      if (voiceCall.phase === 'transfer' || voiceCall.phase === 'agent') {
        voiceCall.busy = false;
        return;
      }

      /* Étape 1 : choix de langue */
      if (voiceCall.phase === 'lang') {
        setCallStatus('Langue…');
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        save();
        inboxLog('in', msg);
        const detected = await detectCallLanguageWithAi(msg);
        if (!detected) {
          const again = 'Je n’ai pas bien saisi la langue. '
            + 'Merci de dire son nom clairement : français, English, português, العربية, ou toute autre langue.';
          addBubble('in', again);
          history.push({ side: 'in', text: again, time: nowTime() });
          save();
          inboxLog('ai', again);
          voiceCall.lastReply = again;
          setCallStatus('Keyna parle…');
          await speakMessage(again, 'fr', null);
          voiceCall.busy = false;
          if (voiceCall.active && !voiceCall.muted) startSpeechRecognition();
          return;
        }
        await applyCallLanguage(detected, '');
        voiceCall.busy = false;
        if (voiceCall.active && !voiceCall.muted && voiceCall.phase === 'ready' && !voiceCall.busy) {
          if (voiceCall.usePtt) setCallStatus('Appuyez pour parler');
          else startSpeechRecognition();
        }
        return;
      }

      /* Changement de langue à tout moment (même logique que le chat) */
      if (voiceCall.phase === 'ready' && (awaitingLangChange || wantsLanguageChange(msg))) {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        save();
        inboxLog('in', msg);
        const detected = detectCallLanguage(msg);
        if (awaitingLangChange) {
          if (detected) await applyLanguageSwitch(detected);
          else await keynaSpeakNow(languageChangeAsk(sessionLangCode()));
        } else if (detected && detected !== sessionLangCode()) {
          await applyLanguageSwitch(detected);
        } else {
          await beginLanguageChangeAsk();
        }
        voiceCall.busy = false;
        if (voiceCall.active && !voiceCall.muted) {
          setCallStatus(language === 'en' ? 'Listening…' : 'Keyna vous écoute…');
          if (voiceCall.usePtt) setCallListening(false);
          else startSpeechRecognition();
        }
        return;
      }

      /* Formulaire en cours pendant l’appel */
      if (formFlow && voiceCall.phase === 'ready' && !wantsHumanAgent(msg)) {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        save();
        inboxLog('in', msg);
        try {
          await handleFormFlow(msg);
        } catch (_) {}
        voiceCall.busy = false;
        if (voiceCall.active && !voiceCall.muted) startSpeechRecognition();
        return;
      }

      if (pendingForm && voiceCall.phase === 'ready' && !wantsHumanAgent(msg)) {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        save();
        inboxLog('in', msg);
        try {
          if (/^(non|no|não|nao|لا)$/i.test(String(msg).trim())) {
            pendingForm = '';
            await keynaSay('D’accord. Comment puis-je vous aider autrement ?');
          } else {
            await startPendingForm();
          }
        } catch (_) {}
        voiceCall.busy = false;
        if (voiceCall.active && !voiceCall.muted) startSpeechRecognition();
        return;
      }

      if (!formFlow && voiceCall.phase === 'ready' && profile.done && !wantsHumanAgent(msg)
        && wantsKeynaToFillForm(msg)) {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        save();
        inboxLog('in', msg);
        try {
          let kind = guessFormType(msg);
          if (!kind) {
            const last = (history || []).slice().reverse().find(function (h) { return h && h.side === 'in'; });
            kind = guessFormType((last && last.text) || '') || 'rdv';
          }
          await askFormReady(kind);
        } catch (_) {}
        voiceCall.busy = false;
        if (voiceCall.active && !voiceCall.muted) startSpeechRecognition();
        return;
      }

      /* Demande agent humain : message à laisser OU assistance sur cette ligne */
      if (voiceCall.phase === 'ask_line_or_msg') {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        save();
        inboxLog('in', msg);
        if (wantsLeaveMessage(msg) || /\b(message|laisser|vocal|voicemail)\b/i.test(msg)) {
          await beginCallLeaveMessage();
          return;
        }
        if (wantsOnThisLine(msg) || /\b(ligne|direct|transfér|transfer|assister|conseiller|humain|maintenant)\b/i.test(msg)
          || /^(oui|yes|sim)$/i.test(msg.trim())) {
          if (!callTransferAllowed()) {
            await refuseCallTransferTakeMessage();
            return;
          }
          await transferToHumanNow(true);
          return;
        }
        const again = 'Dites clairement : laisser un message, ou assistance directement sur cette ligne.';
        addBubble('in', again);
        history.push({ side: 'in', text: again, time: nowTime() });
        save();
        await speakMessage(again, language || 'fr', null);
        voiceCall.busy = false;
        if (voiceCall.active && !voiceCall.muted) startSpeechRecognition();
        return;
      }

      if ((voiceCall.phase === 'ready' || voiceCall.phase === 'ask_urgent') && wantsHumanAgent(msg)) {
        addBubble('out', msg);
        history.push({ side: 'out', text: msg, time: nowTime() });
        save();
        inboxLog('in', msg);
        if (wantsLeaveMessage(msg) && !wantsOnThisLine(msg)) {
          await beginCallLeaveMessage();
          return;
        }
        if (!callTransferAllowed()) {
          await refuseCallTransferTakeMessage();
          return;
        }
        if (wantsOnThisLine(msg)) {
          await transferToHumanNow(true);
          return;
        }
        voiceCall.phase = 'ask_line_or_msg';
        const ask = 'Souhaitez-vous nous laisser un message, ou être assisté directement sur cette ligne ?';
        addBubble('in', ask);
        history.push({ side: 'in', text: ask, time: nowTime() });
        save();
        inboxLog('ai', ask);
        setCallStatus('Message ou transfert…');
        await speakMessage(ask, language || 'fr', null);
        voiceCall.busy = false;
        if (voiceCall.usePtt) setCallStatus('Appuyez pour répondre');
        else startSpeechRecognition();
        return;
      }

      setCallStatus(language === 'en' ? 'Keyna is answering…' : 'Keyna vous répond…');
      addBubble('out', msg);
      history.push({ side: 'out', text: msg, time: nowTime() });
      save();
      inboxLog('in', msg);
      if (voiceCall.fillerTimer) {
        clearTimeout(voiceCall.fillerTimer);
        voiceCall.fillerTimer = null;
      }
      try {
        const prev = apiHistory().slice(0, -1).slice(-4);
        const res = await fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({
            agent_id: 'pub',
            visitor_id: visitorId(),
            message: msg,
            history: prev,
            language: language || 'fr',
            profile: profile,
            channel: 'voice_call',
            local_hour: new Date().getHours()
          })
        });
        const data = await res.json().catch(function () { return null; });
        if (voiceCall.fillerTimer) {
          clearTimeout(voiceCall.fillerTimer);
          voiceCall.fillerTimer = null;
        }
        applyServerFlags(data);
        if (data && (data.human_takeover || data.silenced)) {
          setCallStatus('Un conseiller humain a pris le relais');
          await transferToHumanNow(true);
          return;
        }
        let reply = sanitizeAiText((data && (data.reply || data.message)) ? String(data.reply || data.message) : FALLBACK);
        reply = reply.replace(/[\u{1F300}-\u{1FAFF}]/gu, '').replace(/[\u{2600}-\u{27BF}]/gu, '').trim();
        reply = reply.replace(/\s*(êtes[-\s]?vous satisfait[^.?！？]*[.?!]?\s*)+/gi, ' ').trim();
        reply = reply.replace(/\s*(are you satisfied[^.?！？]*[.?!]?\s*)+/gi, ' ').trim();
        reply = voiceChatLinkReminder(reply, language || 'fr');
        const ui = data && data.ui ? data.ui : null;
        if (ui && ui.ask_human && !wantsHumanAgent(msg)) {
          if (!callTransferAllowed()) {
            voiceCall.phase = 'leave_msg';
            reply = language === 'en'
              ? 'I cannot transfer the call. Would you like to leave a message for the team?'
              : 'Je ne peux pas transférer l’appel. Souhaitez-vous laisser un message à l’équipe ?';
          } else {
            voiceCall.phase = 'ask_line_or_msg';
            reply = 'Souhaitez-vous nous laisser un message, ou être assisté directement sur cette ligne ?';
          }
        }
        voiceCall.lastReply = reply;
        setCallStatus(language === 'en' ? 'Keyna is speaking…' : 'Keyna parle…');
        const speakP = speakMessage(reply, language || 'fr', null);
        const buttons = ensureUiButtons(ui, reply);
        const node = addBubble('in', reply, { buttons: buttons });
        if (buttons) addActions(node.row, buttons);
        history.push({ side: 'in', text: reply, time: nowTime(), buttons: buttons || null });
        save();
        inboxLog('ai', reply);
        await speakP;
      } catch (_) {
        if (voiceCall.fillerTimer) {
          clearTimeout(voiceCall.fillerTimer);
          voiceCall.fillerTimer = null;
        }
        const errMsg = language === 'en'
          ? 'Sorry, the voice connection failed. Could you repeat?'
          : 'Désolée, la connexion vocale a échoué. Pouvez-vous répéter ?';
        setCallStatus('Erreur réseau');
        await speakMessage(errMsg, language || 'fr', null);
      } finally {
        voiceCall.busy = false;
        if (voiceCall.active && !voiceCall.muted && voiceCall.phase === 'ready') {
          const wait = Math.max(200, (voiceCall.listenAfter || 0) - Date.now());
          setTimeout(function () {
            if (!voiceCall.active || voiceCall.muted || voiceCall.busy || voiceCall.speaking) return;
            setCallStatus(language === 'en' ? 'Listening…' : 'Keyna vous écoute…');
            if (voiceCall.usePtt) setCallListening(false);
            else startSpeechRecognition();
          }, wait);
        }
      }
    }
    async function transcribePttBlob(blob) {
      const fd = new FormData();
      fd.append('file', blob, 'call.webm');
      fd.append('kind', 'audio');
      fd.append('language', language || 'fr');
      const res = await fetch(MEDIA_URL, { method: 'POST', body: fd, credentials: 'same-origin' });
      const data = await res.json().catch(function () { return null; });
      return String((data && (data.transcript || data.analysis)) || '').trim();
    }
    async function startPtt() {
      if (!voiceCall.active || voiceCall.busy || voiceCall.muted) return;
      try {
        if (!voiceCall.stream) {
          voiceCall.stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        }
        voiceCall.pttChunks = [];
        const mime = MediaRecorder.isTypeSupported('audio/webm;codecs=opus')
          ? 'audio/webm;codecs=opus'
          : (MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : '');
        voiceCall.pttRecorder = mime
          ? new MediaRecorder(voiceCall.stream, { mimeType: mime })
          : new MediaRecorder(voiceCall.stream);
        voiceCall.pttRecorder.ondataavailable = function (e) {
          if (e.data && e.data.size) voiceCall.pttChunks.push(e.data);
        };
        voiceCall.pttRecorder.start();
        if (callPttBtn) callPttBtn.classList.add('is-rec');
        setCallListening(true);
        setCallStatus('Parlez… (relâchez pour envoyer)');
      } catch (_) {
        showToast('Micro indisponible');
      }
    }
    async function stopPtt() {
      if (!voiceCall.pttRecorder) return;
      const rec = voiceCall.pttRecorder;
      voiceCall.pttRecorder = null;
      if (callPttBtn) callPttBtn.classList.remove('is-rec');
      setCallListening(false);
      await new Promise(function (resolve) {
        rec.onstop = resolve;
        try { rec.stop(); } catch (_) { resolve(); }
      });
      const blob = new Blob(voiceCall.pttChunks, { type: rec.mimeType || 'audio/webm' });
      voiceCall.pttChunks = [];
      if (!blob.size) return;
      setCallStatus('Transcription…');
      voiceCall.busy = true;
      try {
        const txt = await transcribePttBlob(blob);
        voiceCall.busy = false;
        if (txt) await handleVoiceCallUtterance(txt);
        else {
          setCallStatus('Je n’ai pas compris — réessayez');
          await speakMessage('Je n’ai pas bien compris. Pouvez-vous répéter ?', language || 'fr', null);
        }
      } catch (_) {
        voiceCall.busy = false;
        setCallStatus('Erreur audio');
      }
    }
    async function startKeynaCall() {
      if (voiceCall.active || voiceCall.ending) return;
      if (!AGENT_READY) {
        showToast('Keyna n’est pas disponible pour le moment');
        return;
      }
      if (keynaShouldStaySilent()) {
        showToast('Un conseiller humain est déjà en ligne sur le chat');
        return;
      }
      const Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
      voiceCall.usePtt = !Rec;
      voiceCall.ending = false;
      voiceCall.ignoreDirectTap = false;
      voiceCall.callSession = Date.now();
      voiceCall.active = true;
      voiceCall.muted = false;
      voiceCall.speakerOn = true;
      voiceCall.busy = true;
      voiceCall.phase = 'lang';
      voiceCall.transferCallId = '';
      voiceCall.lastReply = '';
      voiceCall.reconnectTries = 0;
      hideDirectCallGate();
      if (callStartWrap) callStartWrap.hidden = true;
      acquireMobileWakeLock();
      syncSpeakerUi();
      await unlockCallAudio();
      if (callOv) {
        callOv.classList.add('is-on');
        callOv.classList.toggle('need-ptt', voiceCall.usePtt);
        callOv.setAttribute('aria-hidden', 'false');
      }
      if (callHintEl) {
        callHintEl.textContent = isMobileCall
          ? 'Appel en cours. Activez le haut-parleur pour bien entendre Keyna.'
          : 'Appel en cours. Keyna va décrocher, se présenter, puis demander votre langue.';
      }
      setCallStatus('Appel en cours…');
      setCallQos('is-wait', 'Connexion en cours…');
      try {
        voiceCall.stream = await getVoiceMicStream();
      } catch (_) {
        setCallStatus('Micro refusé');
        setCallQos('is-bad', 'Micro refusé');
        showToast('Autorisez le micro pour appeler Keyna');
        if (PF_DIRECT_CALL) {
          voiceCall.active = false;
          voiceCall.callSession = 0;
          showDirectCallGate();
          return;
        }
        endKeynaCall();
        return;
      }
      if (callTimerEl) callTimerEl.textContent = '00:00';
      await simulateIncomingRing();
      if (!voiceCall.active) return;
      startCallTimer();
      const hello = callIntroScript();
      addBubble('in', hello);
      history.push({ side: 'in', text: hello, time: nowTime() });
      save();
      inboxLog('ai', hello);
      voiceCall.lastReply = hello;
      setCallStatus('Keyna se présente…');
      setCallQos('is-ok', 'Appel connecté');
      await speakMessage(hello, 'fr', null);
      voiceCall.busy = false;
      if (!voiceCall.active) return;
      setCallStatus('Dites votre langue…');
      if (voiceCall.usePtt) {
        setCallStatus('Appuyez et dites votre langue');
      } else {
        armCallListen();
      }
    }
    function endKeynaCall() {
      if (voiceCall.ending) return;
      voiceCall.ending = true;
      voiceCall.callSession = 0;
      voiceCall.active = false;
      voiceCall.busy = false;
      voiceCall.phase = 'lang';
      voiceCall.speaking = false;
      voiceCall.reconnecting = false;
      voiceCall.ignoreDirectTap = true;
      voiceCall.muted = false;
      if (callOv) {
        callOv.classList.remove('is-on', 'is-listening', 'need-ptt', 'is-gate');
        callOv.setAttribute('aria-hidden', 'true');
      }
      if (callStartWrap) callStartWrap.hidden = true;
      releaseMobileWakeLock();
      stopSpeechRecognition();
      stopKeynaRealtime();
      silenceAllCallAudio();
      if (voiceCall.listenTimer) {
        clearTimeout(voiceCall.listenTimer);
        voiceCall.listenTimer = null;
      }
      stopCallTimer();
      stopQosMonitor();
      if (voiceCall.reconnectTimer) {
        clearTimeout(voiceCall.reconnectTimer);
        voiceCall.reconnectTimer = null;
      }
      voiceCall.pendingIce = [];
      if (voiceCall.pollIv) {
        clearInterval(voiceCall.pollIv);
        voiceCall.pollIv = null;
      }
      if (voiceCall.transferCallId) {
        voiceApi('hangup', { call_id: voiceCall.transferCallId, reason: 'client_hangup' }).catch(function () {});
        voiceCall.transferCallId = '';
      }
      cleanupInfobipClient();
      try { if (voiceCall.pc) voiceCall.pc.close(); } catch (_) {}
      voiceCall.pc = null;
      voiceCall.remoteStream = null;
      if (voiceCall.pttRecorder) {
        try { voiceCall.pttRecorder.stop(); } catch (_) {}
        voiceCall.pttRecorder = null;
      }
      if (voiceCall.stream) {
        try {
          voiceCall.stream.getTracks().forEach(function (t) { t.stop(); });
        } catch (_) {}
        voiceCall.stream = null;
      }
      if (callMuteBtn) {
        callMuteBtn.classList.remove('is-on');
        callMuteBtn.innerHTML = '<i class="fa-solid fa-microphone"></i>';
      }
      if (callMuteLab) callMuteLab.textContent = 'Micro';
      voiceCall.speakerOn = true;
      syncSpeakerUi();
      setCallQos('is-wait', 'Connexion…');
      setCallListening(false);
      setTimeout(function () {
        voiceCall.ending = false;
        voiceCall.ignoreDirectTap = false;
      }, 1600);
    }
    function hangUpNow(e) {
      if (e) {
        try { e.preventDefault(); } catch (_) {}
        try { e.stopPropagation(); } catch (_) {}
      }
      endKeynaCall();
    }
    if (callHangBtn) {
      callHangBtn.addEventListener('pointerdown', hangUpNow);
      callHangBtn.addEventListener('touchstart', hangUpNow, { passive: false });
      callHangBtn.addEventListener('click', hangUpNow);
    }
    if (callSpeakerBtn) {
      callSpeakerBtn.addEventListener('click', function () {
        if (!voiceCall.active) return;
        setSpeakerOn(!voiceCall.speakerOn);
        showToast(voiceCall.speakerOn
          ? (language === 'en' ? 'Speaker on' : 'Haut-parleur activé')
          : (language === 'en' ? 'Earpiece mode' : 'Mode écouteur'));
      });
    }
    function applyCallMute(muted) {
      voiceCall.muted = !!muted;
      if (callMuteBtn) {
        callMuteBtn.classList.toggle('is-on', voiceCall.muted);
        callMuteBtn.innerHTML = voiceCall.muted
          ? '<i class="fa-solid fa-microphone-slash"></i>'
          : '<i class="fa-solid fa-microphone"></i>';
      }
      if (callMuteLab) callMuteLab.textContent = voiceCall.muted ? 'Micro coupé' : 'Micro';
      if (voiceCall.useInfobip && voiceCall.ibCall && window.PfInfobipRtc) {
        try { window.PfInfobipRtc.setMuted(voiceCall.ibCall, voiceCall.muted); } catch (_) {}
      }
      if (voiceCall.stream) {
        voiceCall.stream.getAudioTracks().forEach(function (t) { t.enabled = !voiceCall.muted; });
      }
      try {
        if (window.PfKeynaRealtime) window.PfKeynaRealtime.setMuted(voiceCall.muted);
      } catch (_) {}
      if (voiceCall.muted) {
        stopSpeechRecognition();
        if (voiceCall.pttRecorder) {
          try { voiceCall.pttRecorder.stop(); } catch (_) {}
          voiceCall.pttRecorder = null;
        }
        setCallListening(false);
        setCallStatus('Micro coupé — Keyna ne vous écoute plus');
      } else {
        setCallStatus(language === 'en' ? 'Keyna is listening…' : 'Keyna vous écoute…');
        if (!voiceCall.busy && voiceCall.active) {
          if (voiceCall.realtimeOn) {
            setCallStatus(language === 'en' ? 'Keyna is listening…' : 'Keyna vous écoute…');
          } else if (voiceCall.usePtt) setCallStatus('Appuyez pour parler');
          else startSpeechRecognition();
        }
      }
    }
    function toggleCallMute(e) {
      if (e) {
        try { e.preventDefault(); } catch (_) {}
        try { e.stopPropagation(); } catch (_) {}
      }
      if (!voiceCall.active) return;
      const now = Date.now();
      if (now - (voiceCall.lastMuteAt || 0) < 450) return;
      voiceCall.lastMuteAt = now;
      applyCallMute(!voiceCall.muted);
    }
    if (callMuteBtn) {
      callMuteBtn.addEventListener('pointerdown', toggleCallMute);
      callMuteBtn.addEventListener('touchstart', toggleCallMute, { passive: false });
      callMuteBtn.addEventListener('click', toggleCallMute);
    }
    if (callPttBtn) {
      callPttBtn.addEventListener('mousedown', function (e) { e.preventDefault(); startPtt(); });
      callPttBtn.addEventListener('mouseup', function (e) { e.preventDefault(); stopPtt(); });
      callPttBtn.addEventListener('mouseleave', function () {
        if (voiceCall.pttRecorder) stopPtt();
      });
      callPttBtn.addEventListener('touchstart', function (e) { e.preventDefault(); startPtt(); }, { passive: false });
      callPttBtn.addEventListener('touchend', function (e) { e.preventDefault(); stopPtt(); });
    }

    if (callStartBtn) {
      callStartBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        hideDirectCallGate();
        startKeynaCall();
      });
    }
    function tryDirectCallFromGesture(e) {
      if (!PF_DIRECT_CALL) return;
      if (voiceCall.active || voiceCall.ending || voiceCall.ignoreDirectTap) return;
      if (!callOv || !callOv.classList.contains('is-on')) return;
      const t = e && e.target;
      if (t && t.closest && (t.closest('#pf-call-hang') || t.closest('#pf-call-mute') || t.closest('#pf-call-speaker'))) return;
      startKeynaCall();
    }
    if (PF_DIRECT_CALL && callOv) {
      callOv.classList.add('is-on');
      callOv.setAttribute('aria-hidden', 'false');
      if (callStartWrap) callStartWrap.hidden = true;
      setCallStatus('Appel en cours…');
      callOv.addEventListener('pointerup', tryDirectCallFromGesture);
      callOv.addEventListener('touchend', tryDirectCallFromGesture, { passive: true });
    }
    document.addEventListener('pointerdown', function () {
      unlockCallAudio();
    }, { capture: true, passive: true });
    document.getElementById('pf-call').addEventListener('click', function () {
      startKeynaCall();
    });
    document.getElementById('pf-more').addEventListener('click', function (e) {
      e.stopPropagation();
      menu.classList.toggle('is-on');
    });
    document.addEventListener('click', function () { menu.classList.remove('is-on'); });
    menu.addEventListener('click', function (e) {
      const btn = e.target.closest('button');
      if (!btn) return;
      if (btn.getAttribute('data-menu') === 'auto-read') {
        e.stopPropagation();
        setAutoRead(!autoReadOn);
        return;
      }
      if (btn.getAttribute('data-menu') === 'clear') {
        loadServerHistory().then(function (ok) {
          if (!ok) showToast('La discussion est conservée.');
        });
      }
    });
    syncAutoReadUi();

    function pfNotifyHeight() {
      try {
        var h = 760;
        if (window.parent && window.parent !== window && window.parent.innerHeight) {
          h = Math.max(640, Math.round(window.parent.innerHeight * 0.9));
        } else {
          h = Math.max(640, window.innerHeight || 760);
        }
        if (window.parent && window.parent !== window) {
          window.parent.postMessage({ type: 'pf-iframe-height', height: h }, '*');
        }
      } catch (e) {}
    }
    let mobileWakeLock = null;
    async function acquireMobileWakeLock() {
      try {
        if (!('wakeLock' in navigator) || document.hidden) return;
        mobileWakeLock = await navigator.wakeLock.request('screen');
        mobileWakeLock.addEventListener('release', function () { mobileWakeLock = null; });
      } catch (_) {
        mobileWakeLock = null;
      }
    }
    function releaseMobileWakeLock() {
      if (!mobileWakeLock) return;
      try { mobileWakeLock.release(); } catch (_) {}
      mobileWakeLock = null;
    }
    let lastAppH = 0;
    function syncMobileViewport() {
      const ae = document.activeElement;
      const focused = !!(ae && (ae === input || (ae.closest && ae.closest('.pf-composer, .pf-emoji, textarea, .pf-call-ov'))));
      const vv = window.visualViewport;
      const vvH = vv ? Math.round(vv.height) : 0;
      const winH = Math.round(window.innerHeight || 0);
      const kb = !!(vvH && winH && (winH - vvH > 70));
      document.documentElement.classList.toggle('pf-kb-open', !!(focused || kb));
      let h = (focused || kb) && vvH ? vvH : (vvH || winH);
      if (h < 180) h = winH || h;
      lastAppH = h;
      document.documentElement.style.setProperty('--pf-app-height', h + 'px');
      const top = ((focused || kb) && vv) ? Math.round(vv.offsetTop || 0) : 0;
      document.documentElement.style.setProperty('--pf-vv-top', top + 'px');
      try { window.scrollTo(0, 0); } catch (_) {}
      if (thread) {
        requestAnimationFrame(function () { thread.scrollTop = thread.scrollHeight; });
      }
    }
    document.addEventListener('touchmove', function (e) {
      if (window.matchMedia && !window.matchMedia('(max-width: 559px)').matches) return;
      const t = e.target;
      if (t && t.closest && t.closest('.pf-thread, .pf-call-ov, .pf-composer, input, textarea, select')) return;
      e.preventDefault();
    }, { passive: false });
    async function pollHumanInbox() {
      if (document.hidden) return;
      try {
        const res = await fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify((function () {
            const st = currentFlowState();
            return {
              event: 'sync',
              visitor_id: visitorId(),
              after_id: lastHumanId,
              profile: profile,
              form_busy: st.busy,
              form_type: st.type,
              form_step: st.step
            };
          })())
        });
        const data = await res.json().catch(function () { return null; });
        applyServerFlags(data);
        const list = (data && Array.isArray(data.messages)) ? data.messages : [];
        list.forEach(function (m) {
          if (!m || !m.id || seenHuman[m.id]) return;
          seenHuman[m.id] = true;
          lastHumanId = String(m.id);
          /* Une ancienne conversation fusionnée par téléphone/e-mail ne doit pas
             injecter ses conseillers dans un nouveau parcours Keyna. */
          if (!humanChatAllowed) return;
          const body = String(m.body || '').trim();
          const extra = {
            human: true,
            agentName: m.agent_name || 'Conseiller Paisible Fly'
          };
          if (m.media_kind === 'audio' && m.media_url) {
            extra.audioUrl = m.media_url;
            extra.audioDur = m.audio_dur || '';
            addBubble('in', '', extra);
            history.push({ side: 'in', text: '[audio]', time: nowTime(), human: true, audioUrl: m.media_url, audioDur: m.audio_dur || '', agentName: extra.agentName });
            return;
          }
          if (m.media_kind === 'image' && m.media_url) {
            extra.mediaUrl = m.media_url;
            extra.mediaKind = 'image';
            extra.mediaName = m.media_name || 'Photo';
            addBubble('in', '', extra);
            history.push({ side: 'in', text: '📷 Photo', time: nowTime(), human: true, mediaUrl: m.media_url, mediaKind: 'image', mediaName: extra.mediaName, agentName: extra.agentName });
            return;
          }
          if (m.media_url) {
            extra.mediaUrl = m.media_url;
            extra.mediaName = m.media_name || 'Fichier';
            extra.mediaKind = 'file';
            addBubble('in', body || extra.mediaName, extra);
            history.push({ side: 'in', text: body || extra.mediaName, time: nowTime(), human: true, mediaUrl: m.media_url, mediaName: extra.mediaName, agentName: extra.agentName });
            return;
          }
          if (!body) return;
          addBubble('in', body, extra);
          history.push({
            side: 'in',
            text: body,
            time: nowTime(),
            human: true,
            agentName: extra.agentName
          });
        });
        if (list.length && humanChatAllowed) {
          noteHumanArrived();
          save();
        }
      } catch (_) {}
    }
    function pingPresence(force) {
      if (document.hidden && !force) return;
      const st = currentFlowState();
      const body = JSON.stringify({
        event: 'ping',
        visitor_id: visitorId(),
        profile: profile,
        form_busy: st.busy,
        form_type: st.type,
        form_step: st.step
      });
      try {
        fetch(API_URL, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: body,
          keepalive: true
        }).then(function (r) { return r.json(); }).then(applyServerFlags).catch(function () {});
      } catch (_) {}
    }
    boot().then(function () {
      if (!PF_DIRECT_CALL) return;
      /* /assistance-call : tenter l’appel tout de suite.
         Sur mobile, Safari/Chrome exigent souvent un toucher : l’écran d’appel
         reste ouvert et le premier tap démarre l’appel. */
      if (isMobileCall && callOv) {
        callOv.classList.add('is-on');
        callOv.setAttribute('aria-hidden', 'false');
      }
      setTimeout(function () { startKeynaCall(); }, 80);
    });
    syncSendIcon();
    syncMobileViewport();
    pfNotifyHeight();
    pollHumanInbox();
    pingPresence();
    try {
      if (window.speechSynthesis) {
        window.speechSynthesis.getVoices();
        window.speechSynthesis.onvoiceschanged = function () {
          try { window.speechSynthesis.getVoices(); } catch (_) {}
        };
      }
    } catch (_) {}
    setInterval(pollHumanInbox, 7000);
    setInterval(pingPresence, 20000);
    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) {
        syncMobileViewport();
        if (voiceCall.active) acquireMobileWakeLock();
        pingPresence();
        pollHumanInbox();
      } else if (!voiceCall.active) {
        releaseMobileWakeLock();
      }
    });
    window.addEventListener('pagehide', function () { pingPresence(true); });
    window.addEventListener('resize', function () {
      syncMobileViewport();
      pfNotifyHeight();
    }, { passive: true });
    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', syncMobileViewport, { passive: true });
      window.visualViewport.addEventListener('scroll', syncMobileViewport, { passive: true });
    }
    input.addEventListener('focus', function () {
      setTimeout(syncMobileViewport, 30);
      setTimeout(syncMobileViewport, 180);
      setTimeout(syncMobileViewport, 420);
    });
    input.addEventListener('blur', function () {
      setTimeout(syncMobileViewport, 80);
      setTimeout(syncMobileViewport, 320);
    });
    window.addEventListener('scroll', function () {
      if (document.documentElement.classList.contains('pf-kb-open')) {
        try { window.scrollTo(0, 0); } catch (_) {}
      }
    }, { passive: true });
    setTimeout(pfNotifyHeight, 250);
  })();
  </script>
<?php require __DIR__ . '/includes/pf-visitors-snippet.php'; ?>
</body>
</html>
