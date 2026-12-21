<?php
/**
 * Lien d'installation rapide — App Admin Paisible Fly
 * Envoyez : https://paisiblefly.com/installer-admin
 */
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('X-Robots-Tag: noindex, nofollow');
?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <meta name="theme-color" content="#0f4c81" />
  <meta name="mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-title" content="PF Admin" />
  <meta name="robots" content="noindex, nofollow" />
  <title>Installer PF Admin — Paisible Fly</title>
  <link rel="manifest" href="/assets/pwa/manifest.webmanifest?v=20260730c" />
  <link rel="icon" href="/assets/pwa/icon-192.png" type="image/png" />
  <link rel="apple-touch-icon" href="/assets/pwa/icon-180.png" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
  <style>
    :root {
      --navy: #0f4c81;
      --navy2: #0b3d6e;
      --gold: #e4c35a;
      --bg: #071525;
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; min-height: 100%; }
    body {
      font-family: "Segoe UI", system-ui, -apple-system, sans-serif;
      color: #f8fafc;
      background:
        radial-gradient(ellipse at 50% 0%, rgba(21,101,168,.45), transparent 55%),
        linear-gradient(165deg, #061526, #0f4c81 48%, #071525);
      min-height: 100dvh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.25rem;
    }
    .card {
      width: min(440px, 100%);
      background: rgba(255,255,255,.08);
      border: 1px solid rgba(255,255,255,.16);
      border-radius: 1.35rem;
      padding: 1.6rem 1.35rem 1.4rem;
      backdrop-filter: blur(14px);
      box-shadow: 0 24px 60px rgba(0,0,0,.35);
      text-align: center;
    }
    .logo {
      width: 88px; height: 88px; border-radius: 1.25rem;
      margin: 0 auto 1rem; display: block;
      box-shadow: 0 10px 28px rgba(0,0,0,.35);
      background: #fff;
      object-fit: cover;
    }
    h1 {
      margin: 0 0 .35rem;
      font-size: 1.35rem;
      font-weight: 900;
      letter-spacing: .02em;
    }
    .sub {
      margin: 0 0 1.25rem;
      color: rgba(248,250,252,.78);
      font-size: .92rem;
      line-height: 1.45;
    }
    .btn {
      display: inline-flex; align-items: center; justify-content: center; gap: .55rem;
      width: 100%; border: 0; border-radius: .95rem;
      padding: .95rem 1rem; font-size: 1rem; font-weight: 800;
      cursor: pointer; text-decoration: none;
      transition: transform .15s ease, opacity .15s ease;
    }
    .btn:active { transform: scale(.98); }
    .btn-primary {
      background: linear-gradient(135deg, #fff, #f1f5f9);
      color: var(--navy2);
      box-shadow: 0 10px 24px rgba(0,0,0,.22);
    }
    .btn-secondary {
      margin-top: .65rem;
      background: transparent;
      color: #fff;
      border: 1px solid rgba(255,255,255,.28);
    }
    .btn-gold {
      margin-top: .65rem;
      background: linear-gradient(135deg, #c9a227, #f0d78c);
      color: #1e293b;
    }
    .hint {
      margin-top: 1rem;
      font-size: .8rem;
      color: rgba(248,250,252,.7);
      line-height: 1.45;
    }
    .ios-box, .done-box, .android-wait {
      display: none;
      text-align: left;
      margin-top: 1rem;
      padding: .9rem 1rem;
      border-radius: .9rem;
      background: rgba(0,0,0,.22);
      border: 1px solid rgba(255,255,255,.12);
      font-size: .86rem;
      line-height: 1.5;
    }
    .ios-box.is-on, .done-box.is-on, .android-wait.is-on { display: block; }
    .ios-box ol { margin: .4rem 0 0; padding-left: 1.15rem; }
    .ios-box li { margin: .3rem 0; }
    .link-row {
      margin-top: 1rem;
      display: flex; gap: .5rem; align-items: stretch;
    }
    .link-row input {
      flex: 1; min-width: 0;
      border-radius: .75rem; border: 1px solid rgba(255,255,255,.2);
      background: rgba(0,0,0,.25); color: #fff;
      padding: .65rem .75rem; font-size: .78rem;
    }
    .link-row button {
      border: 0; border-radius: .75rem; padding: 0 .9rem;
      background: rgba(255,255,255,.15); color: #fff;
      font-weight: 800; cursor: pointer; white-space: nowrap;
    }
    .badge {
      display: inline-block;
      margin-bottom: .75rem;
      padding: .28rem .65rem;
      border-radius: 999px;
      background: rgba(228,195,90,.18);
      color: var(--gold);
      font-size: .72rem;
      font-weight: 800;
      letter-spacing: .06em;
      text-transform: uppercase;
    }
    .status {
      min-height: 1.2rem;
      margin-top: .75rem;
      font-size: .8rem;
      font-weight: 700;
      color: #86efac;
    }
    .status.err { color: #fca5a5; }
  </style>
</head>
<body>
  <main class="card">
    <span class="badge">Installation en 1 clic</span>
    <img class="logo" src="/assets/pwa/icon-192.png" alt="Paisible Fly" width="88" height="88" />
    <h1>PF Admin</h1>
    <p class="sub">Installez l’application Admin Paisible Fly sur votre téléphone — puis ouvrez-la comme une vraie app.</p>

    <button type="button" class="btn btn-primary" id="pf-install-main">
      <i class="fa-solid fa-download"></i> Installer maintenant
    </button>
    <a class="btn btn-secondary" href="/admin" id="pf-open-admin">
      <i class="fa-solid fa-right-to-bracket"></i> Ouvrir l’admin
    </a>
    <button type="button" class="btn btn-gold" id="pf-copy-link">
      <i class="fa-solid fa-link"></i> Copier le lien d’installation
    </button>

    <p class="status" id="pf-status" aria-live="polite"></p>

    <div class="android-wait" id="pf-android-wait">
      <strong>Presque prêt…</strong><br>
      Sur Android, ouvrez ce lien dans <strong>Chrome</strong>, puis appuyez sur <strong>Installer maintenant</strong>.
      La fenêtre d’installation du téléphone s’ouvre.
    </div>

    <div class="ios-box" id="pf-ios-box">
      <strong>Sur iPhone (Safari)</strong>
      <ol>
        <li>Appuyez sur <strong>Partager</strong> <i class="fa-solid fa-arrow-up-from-bracket"></i></li>
        <li>Choisissez <strong>Sur l’écran d’accueil</strong></li>
        <li>Validez — l’icône <strong>PF Admin</strong> apparaît</li>
      </ol>
      <p style="margin:.65rem 0 0;opacity:.85">Apple n’autorise pas un lien qui installe tout seul ; ces 3 gestes sont obligatoires.</p>
    </div>

    <div class="done-box" id="pf-done-box">
      <strong>Application déjà installée.</strong><br>
      Ouvrez-la depuis l’icône sur votre écran d’accueil, ou utilisez le bouton ci-dessus.
    </div>

    <div class="link-row">
      <input type="text" id="pf-share-url" readonly value="https://paisiblefly.com/installer-admin" />
      <button type="button" id="pf-copy-mini" title="Copier">Copier</button>
    </div>
    <p class="hint">Envoyez ce lien WhatsApp / SMS / e-mail. Un seul clic ouvre cette page d’installation.</p>
  </main>

  <script>
  (function () {
    var deferred = null;
    var installed = false;
    var statusEl = document.getElementById('pf-status');
    var iosBox = document.getElementById('pf-ios-box');
    var doneBox = document.getElementById('pf-done-box');
    var waitBox = document.getElementById('pf-android-wait');
    var mainBtn = document.getElementById('pf-install-main');
    var shareInput = document.getElementById('pf-share-url');

    function setStatus(msg, err) {
      if (!statusEl) return;
      statusEl.textContent = msg || '';
      statusEl.className = 'status' + (err ? ' err' : '');
    }

    function isStandalone() {
      try {
        if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) return true;
        if (navigator.standalone === true) return true;
      } catch (_) {}
      return false;
    }

    function isIos() {
      var ua = String(navigator.userAgent || '');
      return /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    }

    function isAndroid() {
      return /Android/i.test(String(navigator.userAgent || ''));
    }

    try {
      shareInput.value = location.origin + '/installer-admin';
    } catch (_) {}

    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('/admin-sw.js?v=20260730c', { scope: '/' }).catch(function () {});
    }

    if (isStandalone()) {
      installed = true;
      if (doneBox) doneBox.classList.add('is-on');
      if (mainBtn) {
        mainBtn.innerHTML = '<i class="fa-solid fa-check"></i> Déjà installée — Ouvrir';
        mainBtn.onclick = function () { location.href = '/admin'; };
      }
      setStatus('Vous êtes déjà dans l’application.');
      return;
    }

    if (isIos()) {
      if (iosBox) iosBox.classList.add('is-on');
      if (mainBtn) {
        mainBtn.innerHTML = '<i class="fa-solid fa-mobile-screen"></i> Voir comment installer (iPhone)';
        mainBtn.onclick = function () {
          if (iosBox) {
            iosBox.classList.add('is-on');
            iosBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          }
          setStatus('Suivez les 3 étapes Safari ci-dessous.');
        };
      }
    } else if (isAndroid()) {
      if (waitBox) waitBox.classList.add('is-on');
      setStatus('Appuyez sur « Installer maintenant » pour ouvrir la fenêtre du téléphone.');
    }

    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferred = e;
      if (waitBox) waitBox.classList.remove('is-on');
      setStatus('Prêt : un clic ouvre l’installation sur votre écran.');
      if (mainBtn && !isIos()) {
        mainBtn.innerHTML = '<i class="fa-solid fa-download"></i> Installer maintenant';
      }
    });

    window.addEventListener('appinstalled', function () {
      installed = true;
      deferred = null;
      if (doneBox) doneBox.classList.add('is-on');
      setStatus('Installée ! Ouverture de l’admin…');
      setTimeout(function () { location.href = '/admin'; }, 900);
    });

    async function installNow() {
      if (installed || isStandalone()) {
        location.href = '/admin';
        return;
      }
      if (isIos()) {
        if (iosBox) iosBox.classList.add('is-on');
        setStatus('Sur iPhone, utilisez Partager → Sur l’écran d’accueil.');
        return;
      }
      if (!deferred) {
        setStatus('Ouvrez ce lien dans Chrome (Android), attendez 1–2 s, puis réessayez.', true);
        if (waitBox) waitBox.classList.add('is-on');
        return;
      }
      try {
        deferred.prompt();
        var choice = await deferred.userChoice;
        deferred = null;
        if (choice && choice.outcome === 'accepted') {
          setStatus('Installation en cours…');
        } else {
          setStatus('Installation annulée. Vous pouvez réessayer.', true);
        }
      } catch (_) {
        setStatus('Impossible d’ouvrir l’installation. Réessayez dans Chrome.', true);
      }
    }

    if (mainBtn && !isIos()) mainBtn.addEventListener('click', installNow);

    function copyLink() {
      var url = shareInput ? shareInput.value : (location.origin + '/installer-admin');
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function () {
          setStatus('Lien copié — envoyez-le par WhatsApp / SMS.');
        }).catch(function () {
          shareInput.select();
          setStatus('Sélectionnez le lien et copiez-le.', true);
        });
      } else {
        shareInput.select();
        try { document.execCommand('copy'); setStatus('Lien copié.'); }
        catch (_) { setStatus('Copiez le lien manuellement.', true); }
      }
    }
    var copyBtn = document.getElementById('pf-copy-link');
    var copyMini = document.getElementById('pf-copy-mini');
    if (copyBtn) copyBtn.addEventListener('click', copyLink);
    if (copyMini) copyMini.addEventListener('click', copyLink);
  })();
  </script>
</body>
</html>
