<?php
/**
 * Réservation voyage — iframe : /reservez-voyage.php?from=iframe
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once __DIR__ . '/includes/PfVoyageReservation.php';
require_once __DIR__ . '/includes/PfDialCodes.php';
if (is_file(__DIR__ . '/includes/pf-loader.php')) {
    require_once __DIR__ . '/includes/pf-loader.php';
}

$dl = strtoupper(trim((string) ($_GET['download'] ?? '')));
$dlKey = preg_replace('/[^a-f0-9]/i', '', (string) ($_GET['k'] ?? '')) ?? '';
if ($dl !== '' && preg_match('/^V-\d{3}-\d{3}$/', $dl)) {
    require_once __DIR__ . '/includes/PfVoyageReservationPdf.php';
    $row = PfVoyageReservation::loadRow($dl);
    $tokenOk = false;
    if (is_array($row)) {
        $want = (string) ($row['dl_token'] ?? $row['dl_token'] ?? '');
        $tokenOk = ($want !== '' && $dlKey !== '' && hash_equals($want, $dlKey));
    }
    $sessOk = !empty($_SESSION['pf_voyage_pdf'][$dl]) || !empty($_SESSION['pf_voyage_pdf'][$dl]);
    if (!$tokenOk && !$sessOk) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Téléchargement non autorisé.';
        exit;
    }
    $pdfFile = PfVoyageReservationPdf::pathForCode($dl);
    if (is_array($row)) {
        try {
            $pdfFile = PfVoyageReservationPdf::generate($row);
        } catch (Throwable $e) {
            if ($pdfFile === '' || !is_file($pdfFile)) {
                $pdfFile = '';
            }
        }
    }
    if ($pdfFile === '' || !is_file($pdfFile)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'PDF introuvable.';
        exit;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $dl . '-reservation.pdf"');
    header('Content-Length: ' . (string) filesize($pdfFile));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($pdfFile);
    exit;
}

$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');
$pfWorkEmbed = isset($_GET['embed']) && (string) $_GET['embed'] === 'work';
$pfVoyAgent = strtoupper(trim((string) ($_POST['agent_code'] ?? $_GET['agent'] ?? '')));
$pfVoyAgent = preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfVoyAgent) ? $pfVoyAgent : '';

if (!$pfInIframe && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    require_once __DIR__ . '/includes/PfOpenInShell.php';
    pfOpenInSiteShell('reservez-voyage');
}

$success = false;
$error = false;
$errorText = '';
$reservationId = '';
$dlToken = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && isset($_POST['action_formulaire'])
    && (string) $_POST['action_formulaire'] === 'formulaire_reservation') {
    try {
        $done = PfVoyageReservation::handle($_POST, $_FILES);
        $reservationId = (string) ($done['code'] ?? '');
        $dlToken = (string) ($done['token'] ?? '');
        $success = $reservationId !== '';
        if (!isset($_SESSION['pf_voyage_pdf']) || !is_array($_SESSION['pf_voyage_pdf'])) {
            $_SESSION['pf_voyage_pdf'] = [];
        }
        if (!isset($_SESSION['pf_voyage_pdf']) || !is_array($_SESSION['pf_voyage_pdf'])) {
            $_SESSION['pf_voyage_pdf'] = [];
        }
        if ($reservationId !== '') {
            $_SESSION['pf_voyage_pdf'][$reservationId] = true;
            $_SESSION['pf_voyage_pdf'][$reservationId] = true;
        }
    } catch (Throwable $e) {
        $error = true;
        if ($e instanceof InvalidArgumentException || $e instanceof RuntimeException) {
            $errorText = $e->getMessage();
        }
    }
}

$formAction = '/reservez-voyage.php?from=iframe';
$v = static function (string $k): string {
    return htmlspecialchars((string) ($_POST[$k] ?? ''), ENT_QUOTES, 'UTF-8');
};
$dests = PfVoyageReservation::destinations();
$offres = PfVoyageReservation::keynaOffers();
$codeInit = $v('reservation_code') !== '' ? $v('reservation_code') : PfVoyageReservation::generateCode();
$pfDials = array();
foreach (PfDialCodes::all() as $c) {
    if (!is_array($c)) {
        continue;
    }
    $n = PfDialCodes::national((string) ($c['iso'] ?? ''));
    $c['min'] = $n['min'];
    $c['max'] = $n['max'];
    $c['drop0'] = $n['drop0'];
    $pfDials[] = $c;
}
$cp = (string) ($_POST['pays'] ?? '');
$visas = ['Visiteur', 'Maladie', 'Etudes', 'Tourisme', 'Immigration', 'Regroupement familliale'];
$fraisPayload = PfVoyageReservation::dossierFeesPayload();
$fraisJson = json_encode($fraisPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!is_string($fraisJson)) {
    $fraisJson = '{}';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reservation de Voyage | Paisible Fly</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    @keyframes fadeIn  { from { opacity:0; transform:translateY(16px); } to { opacity:1; transform:translateY(0); } }
    @keyframes slideIn { from { opacity:0; transform:translateY(-6px); } to { opacity:1; transform:translateY(0); } }
    @keyframes spin    { to { transform:rotate(360deg); } }
    .animate-fade-in  { animation: fadeIn  0.55s ease-out; }
    .animate-slide-in { animation: slideIn 0.25s ease-out; }
    body {
      min-height: 100vh;
      background: #071018;
    }
    body.pf-thanks-body {
      min-height: 0;
      padding-top: 12px;
      padding-bottom: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    body.pf-thanks-body > .max-w-2xl {
      width: 100%;
      margin: 0;
    }
    .pf-voyage-bg {
      position: fixed; inset: 0; width: 100%; height: 100%;
      object-fit: cover; z-index: 0; pointer-events: none; background: #071018;
    }
    body::after {
      content: ''; position: fixed; inset: 0; z-index: 1; pointer-events: none;
      background: linear-gradient(rgba(10,20,40,0.45), rgba(10,30,50,0.50));
    }
    body > .max-w-2xl { position: relative; z-index: 2; }
    html:has(body.is-work-embed),
    body.is-work-embed { background: transparent !important; }
    body.is-work-embed::after { display: none !important; }
    body.is-work-embed .pf-voyage-bg { display: none !important; }
    .form-card {
      position: relative;
      background: rgba(255, 255, 255, 0.82) !important;
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border: 1px solid rgba(255,255,255,0.55);
      box-shadow: 0 20px 60px rgba(0,0,0,0.30);
    }
    .section-title::after {
      content:''; display:block; width:38px; height:3px;
      background:#2d9e9a; margin-top:6px; border-radius:2px;
    }
    input:focus, select:focus, textarea:focus, button.dest-btn:focus {
      outline:none;
      border-color:#2d9e9a !important;
      box-shadow:0 0 0 3px rgba(45,158,154,0.18);
    }
    input:not([type="radio"]):not([type="file"]):not([readonly]),
    select, textarea { background: rgba(255,255,255,0.75) !important; }
    input[readonly] { background: rgba(249,250,251,0.7) !important; }
    .field { border-radius:2px; }
    .lbl { display:block; font-size:0.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:#374151; margin-bottom:4px; }
    .pay-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 10px;
    }
    @media (min-width: 700px) {
      .pay-grid { grid-template-columns: 1fr 1fr 1fr; }
    }
    .pay-rule {
      margin-top: 8px; padding: 10px 12px; font-size: 0.75rem; line-height: 1.45;
      border-left: 4px solid #0f766e; background: rgba(240,253,250,0.95); color: #115e59;
    }
    .pay-rule.is-warn { border-color: #dc2626; background: rgba(254,242,242,0.96); color: #991b1b; }
    .autre-info {
      margin-top: 8px; padding: 10px 12px; font-size: 0.75rem; line-height: 1.45;
      border-left: 4px solid #2563eb; background: rgba(239,246,255,0.95); color: #1e3a8a;
    }
    .dest-wrap { position: relative; }
    .dest-btn {
      width: 100%; text-align: left; display: flex; align-items: center; gap: 10px;
      padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 2px;
      background: rgba(255,255,255,0.75); font-size: 0.875rem; color: #1f2937;
    }
    .dest-btn img, .dest-item img { width: 22px; height: 15px; object-fit: cover; border-radius: 2px; box-shadow: 0 0 0 1px rgba(0,0,0,.08); flex: 0 0 22px; }
    .dest-menu {
      position: absolute; z-index: 40; left: 0; right: 0; top: calc(100% + 4px);
      max-height: 340px; overflow-y: auto; background: #fff; border: 1px solid #e2e8f0;
      border-radius: 4px; box-shadow: 0 12px 32px rgba(0,0,0,.18);
    }
    .dest-item, .dest-cat {
      display: flex; align-items: center; gap: 10px; width: 100%; padding: 10px 12px;
      font-size: 0.875rem; background: transparent; border: 0; text-align: left; cursor: pointer;
    }
    .dest-item:hover, .dest-cat:hover { background: #f0fafa; }
    .dest-cat { font-weight: 700; color: #1a2332; }
    .dest-back {
      display: block; width: 100%; text-align: left; padding: 8px 12px; border: 0;
      background: #f8fafc; font-size: 0.75rem; font-weight: 700; color: #0f766e; cursor: pointer;
      border-bottom: 1px solid #e2e8f0;
    }
    .dest-confirm {
      position: fixed; inset: 0; z-index: 95; background: rgba(15,23,42,.55);
      display: none; align-items: center; justify-content: center; padding: 1.2rem;
    }
    .dest-confirm.is-on { display: flex; }
    .dest-confirm-box {
      width: min(420px, 100%); background: #fff; border-radius: 1rem;
      padding: 1.2rem 1.25rem; box-shadow: 0 24px 50px rgba(15,23,42,.28);
    }
    .dest-confirm-box p { margin: 0 0 1rem; font-size: .92rem; line-height: 1.5; font-weight: 650; color: #1e293b; }
    .dest-confirm-actions { display: flex; gap: .5rem; justify-content: flex-end; }
    .dest-confirm-yes {
      background: #0b3d6e; color: #fff; border: 0; border-radius: .65rem;
      padding: .55rem 1.1rem; font-weight: 800; cursor: pointer;
    }
    .dest-confirm-no {
      background: #e2e8f0; color: #334155; border: 0; border-radius: .65rem;
      padding: .55rem 1.1rem; font-weight: 800; cursor: pointer;
    }
    .rv-head {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 112px;
      column-gap: 14px;
      align-items: start;
      margin: 0;
    }
    .rv-head-left h1 { margin: 0; line-height: 1.15; }
    .rv-head-left .lead { margin: 4px 0 8px; }
    .rv-head-left .section-title { margin: 0 0 8px; }
    .rv-code {
      display: flex; flex-direction: column; align-items: flex-end;
      text-align: right; line-height: 1.15;
    }
    .photo-box {
      width: 112px; height: 128px; border: 1.5px dashed #9aa8b8;
      background: repeating-linear-gradient(-45deg, #f8fafc, #f8fafc 8px, #f1f5f9 8px, #f1f5f9 16px);
      position: relative; overflow: hidden; text-align: center;
      display: flex; flex-direction: column; align-items: center; justify-content: center;
      color: #7b8794; font-size: .68rem; font-weight: 800; text-transform: uppercase;
      letter-spacing: .06em; cursor: pointer; margin-top: 4px;
    }
    .photo-box:hover { border-color: #1a5f5c; box-shadow: 0 0 0 4px rgba(45,158,154,.12); }
    .photo-box.has-img { border-style: solid; border-color: #1a5f5c; background: #fff; }
    .photo-box img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .photo-box input {
      position: absolute; left: 0; top: 0; width: 1px; height: 1px;
      opacity: 0; overflow: hidden; pointer-events: none;
    }
    .photo-box.field-miss { border-color: #dc2626; border-style: solid; }
    .photo-box.is-later { border-style: solid; border-color: #94a3b8; color: #475569; }
    #pf-photo-hint {
      position: absolute; inset: 0; z-index: 96; display: none;
      background: rgba(15, 23, 42, 0.32);
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border-radius: 4px;
    }
    #pf-photo-hint.is-on { display: block; }
    #pf-photo-hint .card {
      position: absolute; left: 50%; top: 38%;
      transform: translate(-50%, -50%);
      width: min(340px, calc(100% - 28px)); background: #fff; border-radius: 14px;
      padding: 12px; text-align: center;
      box-shadow: 0 16px 40px rgba(8,22,44,.32);
    }
    #pf-photo-hint img {
      width: 120px; height: 148px; object-fit: cover; object-position: top;
      border-radius: 10px; display: block; margin: 0 auto 8px;
      box-shadow: 0 8px 18px rgba(11,61,110,.18);
    }
    #pf-photo-hint h3 { margin: 0 0 4px; color: #0b3d6e; font-size: .95rem; }
    #pf-photo-hint p { margin: 0 0 10px; color: #64748b; font-size: .78rem; line-height: 1.35; font-weight: 600; }
    #pf-photo-hint .btns { display: flex; gap: 8px; }
    #pf-photo-dl, #pf-photo-later {
      appearance: none; border: 0; flex: 1; cursor: pointer; font-weight: 800;
      font-size: .78rem; padding: .7rem .5rem; border-radius: 10px; line-height: 1.2;
    }
    #pf-photo-dl { color: #fff; background: linear-gradient(180deg, #1a5f9e, #0b3d6e); }
    #pf-photo-later { color: #334155; background: #e2e8f0; }
    .dest-offer span { display: flex; flex-direction: column; gap: 2px; min-width: 0; line-height: 1.3; }
    .dest-offer b { font-size: 0.82rem; color: #0f172a; }
    .dest-offer i { font-style: normal; font-size: 0.75rem; color: #475569; }
    .dest-search-wrap { padding: 8px 10px 10px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; position: sticky; top: 0; z-index: 2; }
    .dest-search-wrap label { display: block; font-size: 0.65rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #475569; margin-bottom: 4px; }
    .dest-search {
      width: 100%; padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 2px;
      font-size: 0.82rem; font-family: ui-monospace, Consolas, monospace; letter-spacing: .04em;
      background: #fff;
    }
    .dest-search:focus { outline: none; border-color: #2d9e9a; box-shadow: 0 0 0 3px rgba(45,158,154,0.18); }
    .dest-search-empty { display: none; padding: 12px; font-size: 0.78rem; color: #64748b; }
    .dest-offer.is-hit { background: #ecfeff; }
    .code-box { font-family: ui-monospace, Consolas, monospace; letter-spacing: .12em; font-weight: 800; }
    #pfThanksCard.pf-thanks-wait { display: none; }
    #pfThanksCard .pf-thanks-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; margin-top: 22px; }
    #pfThanksCard #pfDlPdf {
      display: inline-block !important; visibility: visible !important;
      background: #1a2332; color: #fff; text-decoration: none;
      padding: 12px 22px; border-radius: 4px; font-weight: 800; font-size: 14px;
    }
    <?php if (function_exists('pf_loader_css')) echo pf_loader_css(); ?>
    #pf-load.pf-ld-overlay { display: none; }
    #pf-load.pf-ld-overlay.is-on { display: flex; }
    .tel-row { display: flex; align-items: stretch; gap: 8px; }
    .tel-row .tel-num { flex: 1; min-width: 0; }
    .dial-wrap { position: relative; flex: 0 0 auto; }
    .dial-btn {
      display: inline-flex; align-items: center; gap: 6px;
      min-width: 0; height: 100%;
      padding: 8px 8px; margin: 0;
      background: rgba(255,255,255,0.75); border: 1px solid #d1d5db; border-radius: 2px;
      color: #1f2937; font-size: 14px; font-weight: 500; line-height: 1; letter-spacing: 0; cursor: pointer; white-space: nowrap;
    }
    #dial-code { font-size: 14px; font-weight: 500; line-height: 1; letter-spacing: 0; }
    .dial-pop {
      display: none; position: absolute; left: 0; top: calc(100% + 4px); z-index: 50;
      width: min(280px, 85vw); max-height: 260px;
      background: #fff; border: 1px solid #e2e8f0;
      border-radius: 6px; overflow: hidden; box-shadow: 0 12px 32px rgba(0,0,0,.18);
    }
    .dial-pop.open { display: flex; flex-direction: column; }
    .dial-pop input {
      width: 100%; background: #f8fafc !important; border: 0; border-bottom: 1px solid #e2e8f0;
      color: #1f2937 !important; padding: 10px 12px; font-size: 0.82rem; outline: none;
    }
    .dial-list { overflow: auto; max-height: 210px; }
    .dial-list button {
      display: flex; width: 100%; align-items: center; gap: 8px;
      background: none; border: 0; color: #1e293b; text-align: left;
      padding: 8px 12px; font-size: 0.82rem; cursor: pointer;
    }
    .dial-list button:hover, .dial-list button.is-on { background: #f0fafa; }
    .dial-list .d { margin-left: auto; color: #64748b; font-weight: 600; }
    .dial-flag, .dial-list img {
      width: 22px; height: 15px; object-fit: cover; border-radius: 2px;
      display: inline-block; vertical-align: middle; box-shadow: 0 0 0 1px rgba(0,0,0,.08);
    }
    .dial-list img { flex: 0 0 22px; }
    .tel-note { margin: 6px 0 0; color: #64748b; font-size: 0.75rem; line-height: 1.4; }
    .tel-note.is-bad { color: #b91c1c; font-weight: 700; }
    #tel-num.is-bad { border-color: #f87171; }
  </style>
</head>
<body class="<?= !empty($success) ? 'pf-thanks-body px-4' : 'py-3 px-4' ?><?= !empty($pfWorkEmbed) ? ' is-work-embed' : '' ?>">
<?php
if (!empty($pfWorkEmbed) && $pfVoyAgent !== '' && empty($success)) {
    require_once __DIR__ . '/includes/pf-work-share.php';
    pf_work_share_button('https://paisiblefly.com/reservez-voyage/?agent=' . rawurlencode($pfVoyAgent), 'Demande Visa');
}
?>
<video class="pf-voyage-bg" autoplay muted loop playsinline webkit-playsinline preload="auto" aria-hidden="true">
  <source src="https://paisiblefly.com/univer-3.mp4" type="video/mp4" />
  <source src="https://paisiblefly.com/univer-3" type="video/mp4" />
</video>
<div class="max-w-2xl mx-auto animate-fade-in">

  <?php if ($error): ?>
  <div class="mb-6 p-4 border-l-4 border-red-400 bg-red-50 bg-opacity-90 text-red-700 text-sm rounded animate-slide-in">
    <?= $errorText !== '' ? htmlspecialchars($errorText, ENT_QUOTES, 'UTF-8') : 'Une erreur est survenue. Vérifiez les champs, puis réessayez.' ?>
  </div>
  <?php endif; ?>

  <?php if ($success): ?>
  <?php
    if (function_exists('pf_loader_markup')) {
        $ldOk = pf_loader_markup(array('id' => 'pf-load', 'text' => 'Enregistrement de votre réservation…'));
        echo str_replace('class="pf-ld-overlay"', 'class="pf-ld-overlay is-on"', $ldOk);
    }
  ?>
  <div id="pfThanksCard" class="form-card px-6 py-6 text-center animate-fade-in pf-thanks-wait" style="border-radius:4px">
    <div class="inline-flex items-center justify-center w-20 h-20 rounded-full mb-5" style="background:#e6f7f6">
      <svg class="w-10 h-10" fill="none" stroke="#2d9e9a" stroke-width="2.5" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
      </svg>
    </div>
    <h2 class="text-2xl font-bold text-gray-800 mb-2">Merci pour votre confiance</h2>
    <?php if ($reservationId !== ''): ?>
    <p class="text-lg font-bold mb-3 code-box" style="color:#1a5f5c"><?= htmlspecialchars($reservationId, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <p class="text-gray-600 text-sm mb-5 leading-relaxed">
      Votre réservation a bien été enregistrée.<br>
      <strong>Conservez précieusement votre code de réservation</strong> : il vous sera demandé pour le suivi de votre dossier.
    </p>
    <div class="pf-thanks-actions">
      <?php if ($reservationId !== ''): ?>
      <a id="pfDlPdf"
        href="/reservez-voyage.php?from=iframe&amp;download=<?= rawurlencode($reservationId) ?>&amp;k=<?= rawurlencode($dlToken) ?>"
        data-code="<?= htmlspecialchars($reservationId, ENT_QUOTES, 'UTF-8') ?>"
        data-k="<?= htmlspecialchars($dlToken, ENT_QUOTES, 'UTF-8') ?>">Télécharger le PDF</a>
      <?php endif; ?>
      <a href="javascript:void(0)" onclick="if(window.parent&amp;&amp;typeof window.parent.showHome==='function'){window.parent.showHome();}else if(window.parent&amp;&amp;window.parent.showIframe){window.parent.showIframe('reservez-voyage');}"
        class="px-6 py-3 text-white font-bold text-sm rounded" style="background:#64748b">Retour</a>
      <a href="javascript:void(0)" onclick="if(window.parent&amp;&amp;window.parent.showIframe){window.parent.showIframe('rendez-vous');}else{window.location.href='https://paisiblefly.com/rendez-vous';}"
        class="px-6 py-3 text-white font-bold text-sm rounded" style="background:#2d9e9a">Prendre rendez-vous</a>
    </div>
  </div>
  <script>
  (function () {
    var wait = 3000 + Math.floor(Math.random() * 2001);
    setTimeout(function () {
      var l = document.getElementById('pf-load');
      var c = document.getElementById('pfThanksCard');
      if (l) l.classList.remove('is-on');
      if (c) c.classList.remove('pf-thanks-wait');
      function tellHeight() {
        if (!c || window.parent === window) return;
        var box = c.getBoundingClientRect();
        var h = Math.ceil((box && box.height ? box.height : 420) + 80);
        window.parent.postMessage({ type: 'pf-iframe-height', height: h }, '*');
      }
      tellHeight();
      setTimeout(tellHeight, 200);
    }, wait);
    var btn = document.getElementById('pfDlPdf');
    if (!btn) return;
    btn.addEventListener('click', function (e) {
      if (btn.getAttribute('href')) return;
      var code = btn.getAttribute('data-code') || '';
      var k = btn.getAttribute('data-k') || '';
      var urls = [
        '/voyage-pdf.php?code=' + encodeURIComponent(code) + '&k=' + encodeURIComponent(k),
        '/voyage-pdf.php?code=' + encodeURIComponent(code) + '&k=' + encodeURIComponent(k),
        '/reservez-voyage.php?from=iframe&download=' + encodeURIComponent(code) + '&k=' + encodeURIComponent(k),
        '/reservez-voyage.php?from=iframe&download=' + encodeURIComponent(code) + '&k=' + encodeURIComponent(k)
      ];
      function openDirect(u) {
        var a = document.createElement('a');
        a.href = u;
        a.setAttribute('download', code + '-reservation.pdf');
        a.rel = 'noopener';
        document.body.appendChild(a);
        a.click();
        a.remove();
      }
      function go(i) {
        if (i >= urls.length) {
          openDirect(urls[0]);
          return;
        }
        fetch(urls[i], { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
          var ct = (r.headers.get('content-type') || '').toLowerCase();
          if (!r.ok || ct.indexOf('pdf') === -1) throw new Error('not-pdf');
          return r.blob();
        }).then(function (b) {
          if (!b || b.size < 80) throw new Error('empty');
          var a = document.createElement('a');
          a.href = URL.createObjectURL(b);
          a.download = code + '-reservation.pdf';
          document.body.appendChild(a);
          a.click();
          a.remove();
        }).catch(function () { go(i + 1); });
      }
      go(0);
    });
  })();
  </script>
  <?php else: ?>
  <?php
    if (function_exists('pf_loader_markup')) {
        echo pf_loader_markup(array('id' => 'pf-load', 'text' => 'Envoi de votre dossier…'));
    }
  ?>
  <div class="form-card px-8 pt-4 pb-8" style="border-radius:4px">
    <div id="pf-photo-hint" role="dialog" aria-modal="true" aria-labelledby="pf-photo-title">
      <div class="card">
        <img src="/photo-passeport-exemple.jpg" alt="Exemple de photo format passeport">
        <h3 id="pf-photo-title">Photo format passeport</h3>
        <p>Votre photo doit être identique à une photo d’identité / passeport : visage de face, fond clair, épaules visibles, sans lunettes de soleil ni filtre.</p>
        <div class="btns">
          <button type="button" id="pf-photo-dl">Télécharger photo</button>
          <button type="button" id="pf-photo-later">Plus tard</button>
        </div>
      </div>
    </div>
    <form id="bookingForm" method="POST" action="<?= htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8') ?>" enctype="multipart/form-data" class="space-y-10" novalidate>
      <input type="hidden" name="action_formulaire" value="formulaire_reservation">
      <?php if ($pfVoyAgent !== ''): ?>
      <input type="hidden" name="agent_code" value="<?= htmlspecialchars($pfVoyAgent, ENT_QUOTES, 'UTF-8') ?>">
      <?php endif; ?>
      <input type="hidden" name="reservation_code" id="reservation_code" value="<?= htmlspecialchars($codeInit, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="photo_later" id="photo_later" value="0">
      <?php if ($pfInIframe): ?><input type="hidden" name="from_iframe" value="1"><?php endif; ?>

      <section>
        <div class="rv-head">
          <div class="rv-head-left">
            <h1 class="text-3xl font-light text-gray-800">Réservation <span class="font-bold" style="color:#2d9e9a">Voyage</span></h1>
            <p class="lead text-gray-500 text-sm max-w-sm">Remplissez ce formulaire pour que nos agents traitent votre dossier.</p>
            <h2 class="section-title text-xs font-bold tracking-widest text-gray-700 uppercase">Informations personnelles</h2>
            <div>
              <label class="lbl">Nom complet <span class="text-red-500">*</span></label>
              <input type="text" name="nom" id="nom" value="<?= $v('nom') ?>" placeholder="Ex: Jean-Pierre Mukendi" class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
              <p id="nomError" class="err hidden">Ce champ est obligatoire.</p>
            </div>
          </div>
          <div class="rv-code">
            <div class="text-xs font-bold tracking-widest text-gray-400">CODE</div>
            <div class="text-sm code-box" style="color:#1a5f5c"><?= htmlspecialchars($codeInit, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="photo-box" id="photo-box" role="button" tabindex="0">
              Photo
              <img id="photo-preview" alt="" hidden>
              <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,image/*">
            </div>
          </div>
        </div>
        <div class="space-y-4" style="margin-top:12px">
          <div>
            <label class="lbl">Téléphone <span class="text-red-500">*</span></label>
            <div class="tel-row">
              <div class="dial-wrap">
                <button type="button" class="dial-btn" id="dial-btn" aria-haspopup="listbox" aria-expanded="false" data-iso="<?= htmlspecialchars($v('dial_iso') !== '' ? $v('dial_iso') : 'CD', ENT_QUOTES, 'UTF-8') ?>" title="Indicatif pays">
                  <span id="dial-flag"><img class="dial-flag" src="https://flagcdn.com/w40/<?= htmlspecialchars(strtolower($v('dial_iso') !== '' ? $v('dial_iso') : 'cd'), ENT_QUOTES, 'UTF-8') ?>.png" width="22" height="15" alt="RD Congo"></span>
                  <span id="dial-code"><?= htmlspecialchars($v('dial') !== '' ? $v('dial') : '+243', ENT_QUOTES, 'UTF-8') ?></span>
                </button>
                <div class="dial-pop" id="dial-pop">
                  <input type="search" id="dial-search" placeholder="Rechercher un pays…" autocomplete="off">
                  <div class="dial-list" id="dial-list" role="listbox"></div>
                </div>
              </div>
              <input type="tel" name="telephone_local" id="tel-num" class="tel-num field px-3 py-2.5 border border-gray-300 text-sm"
                value="<?= $v('telephone_local') ?>" placeholder="996372328" inputmode="numeric" autocomplete="tel-national" maxlength="18" required>
              <input type="hidden" name="dial" id="su-dial" value="<?= htmlspecialchars($v('dial') !== '' ? $v('dial') : '+243', ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="dial_iso" id="dial-iso" value="<?= htmlspecialchars($v('dial_iso') !== '' ? $v('dial_iso') : 'CD', ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="telephone" id="telephone" value="">
            </div>
            <p class="tel-note" id="telephoneError">RD Congo : 9 chiffres, sans le 0 et sans +243. Exemple : 996372328.</p>
          </div>
          <div>
            <label class="lbl">E-mail <span class="text-red-500">*</span></label>
            <input type="email" name="email" id="email" value="<?= $v('email') ?>" placeholder="votre@email.com" class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
            <p id="emailError" class="err hidden">E-mail valide requis.</p>
          </div>
          <div>
            <label class="lbl">Adresse résidentielle <span class="text-red-500">*</span></label>
            <input type="text" name="adresse" id="adresse" value="<?= $v('adresse') ?>" placeholder="Adresse complète..." class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
            <p id="adresseError" class="err hidden">Ce champ est obligatoire.</p>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="lbl">Date de naissance <span class="text-red-500">*</span></label>
              <input type="date" name="dateNaissance" id="dateNaissance" value="<?= $v('dateNaissance') ?>" class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
              <p id="dateNaissanceError" class="err hidden">Date requise.</p>
            </div>
            <div>
              <label class="lbl">Âge</label>
              <input type="text" name="age" id="age" readonly placeholder="Calculé automatiquement" class="field w-full px-3 py-2.5 border border-gray-200 text-sm">
            </div>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="lbl">Genre <span class="text-red-500">*</span></label>
              <div id="genreContainer" class="flex gap-6 px-3 py-2.5 border border-gray-300" style="border-radius:2px;background:rgba(255,255,255,0.75)">
                <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="radio" name="genre" value="Masculin" class="accent-teal-600" <?= $v('genre')==='Masculin'?'checked':'' ?>> Masculin</label>
                <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="radio" name="genre" value="Feminin" class="accent-teal-600" <?= $v('genre')==='Feminin'?'checked':'' ?>> Féminin</label>
              </div>
              <p id="genreError" class="err hidden">Veuillez choisir un genre.</p>
            </div>
            <div>
              <label class="lbl">État civil <span class="text-red-500">*</span></label>
              <div id="etatCivilContainer" class="flex gap-6 px-3 py-2.5 border border-gray-300" style="border-radius:2px;background:rgba(255,255,255,0.75)">
                <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="radio" name="etatCivil" value="Marie(e)" class="accent-teal-600" <?= $v('etatCivil')==='Marie(e)'?'checked':'' ?>> Marié(e)</label>
                <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="radio" name="etatCivil" value="Celibataire" class="accent-teal-600" <?= $v('etatCivil')==='Celibataire'?'checked':'' ?>> Célibataire</label>
              </div>
              <p id="etatCivilError" class="err hidden">Veuillez choisir un état civil.</p>
            </div>
          </div>
        </div>
      </section>

      <section>
        <h2 class="section-title text-xs font-bold tracking-widest text-gray-700 uppercase mb-5">Détails du voyage</h2>
        <div class="space-y-4">
          <div>
            <label class="lbl">Destination choisie <span class="text-red-500">*</span></label>
            <input type="hidden" name="pays" id="pays" value="<?= htmlspecialchars($cp, ENT_QUOTES, 'UTF-8') ?>">
            <div class="dest-wrap">
              <button type="button" id="destBtn" class="dest-btn">
                <span id="destBtnFlag"></span>
                <span id="destBtnLabel"><?= $cp === '' ? 'Sélectionnez une destination...' : htmlspecialchars($cp === 'OFFRES' ? 'Offre Spéciale' : ($cp === 'Autre' ? 'Autres' : $cp), ENT_QUOTES, 'UTF-8') ?></span>
              </button>
              <div id="destMenu" class="dest-menu hidden">
                <div id="destLevel1">
                  <button type="button" class="dest-cat" data-cat="OFFRES"><span style="width:22px;text-align:center">★</span><span>Offre Spéciale</span></button>
                  <button type="button" class="dest-cat" data-cat="SITE"><span style="width:22px;text-align:center">✈</span><span>Destination du site</span></button>
                  <button type="button" class="dest-cat" data-cat="Autre"><span style="width:22px;text-align:center">🌐</span><span>Autres</span></button>
                </div>
                <div id="destLevelSite" class="hidden">
                  <button type="button" class="dest-back" data-back="1">← Retour</button>
                  <?php foreach ($dests as $d): ?>
                  <button type="button" class="dest-item dest-site" data-val="<?= htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8') ?>" data-iso="<?= htmlspecialchars($d['iso'], ENT_QUOTES, 'UTF-8') ?>">
                    <img src="<?= htmlspecialchars(PfVoyageReservation::flagUrl($d['iso']), ENT_QUOTES, 'UTF-8') ?>" alt="" width="22" height="15">
                    <span><?= htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8') ?></span>
                  </button>
                  <?php endforeach; ?>
                </div>
                <div id="destLevelOffres" class="hidden">
                  <button type="button" class="dest-back" data-back="1">← Retour</button>
                  <div class="dest-search-wrap">
                    <label for="destOffreSearch">Rechercher par code</label>
                    <input type="search" id="destOffreSearch" class="dest-search" placeholder="CP-XXX-XXX" autocomplete="off" inputmode="text">
                  </div>
                  <p id="destOffreEmpty" class="dest-search-empty">Aucune offre ne correspond à ce code.</p>
                  <?php
                  $oid = (string) ($_POST['offre_id'] ?? '');
                  if ($offres === []):
                  ?>
                  <p class="px-3 py-3 text-xs text-gray-500">Aucune offre spéciale n’est encore enregistrée dans l’admin.</p>
                  <?php
                  else:
                    foreach ($offres as $o) {
                        $code = (string) ($o['code'] ?? '');
                        $country = trim((string) ($o['country'] ?? ''));
                        $txt = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($o['text'] ?? ''))) ?? '');
                        if (function_exists('mb_strlen') && mb_strlen($txt, 'UTF-8') > 90) {
                            $txt = mb_substr($txt, 0, 87, 'UTF-8') . '…';
                        } elseif (strlen($txt) > 90) {
                            $txt = substr($txt, 0, 87) . '…';
                        }
                        $suite = $country;
                        if ($txt !== '' && ($country === '' || stripos($txt, $country) === false)) {
                            $suite = $suite !== '' ? ($suite . ' — ' . $txt) : $txt;
                        } elseif ($txt !== '') {
                            $suite = $txt;
                        }
                        $iso = PfVoyageReservation::isoForCountry($country !== '' ? $country : $txt);
                        if ($iso === '') {
                            $iso = 'un';
                        }
                        echo '<button type="button" class="dest-item dest-offer"'
                            . ' data-id="' . htmlspecialchars((string) $o['id'], ENT_QUOTES, 'UTF-8') . '"'
                            . ' data-code="' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '"'
                            . ' data-iso="' . htmlspecialchars($iso, ENT_QUOTES, 'UTF-8') . '"'
                            . ' data-suite="' . htmlspecialchars($suite, ENT_QUOTES, 'UTF-8') . '"'
                            . ' data-expired="' . (!empty($o['expired']) ? '1' : '0') . '">'
                            . '<img src="' . htmlspecialchars(PfVoyageReservation::flagUrl($iso), ENT_QUOTES, 'UTF-8') . '" alt="" width="22" height="15">'
                            . '<span><b>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</b><i>'
                            . htmlspecialchars($suite, ENT_QUOTES, 'UTF-8') . '</i></span></button>';
                    }
                  endif;
                  ?>
                </div>
              </div>
            </div>
            <p id="paysError" class="err hidden">Veuillez choisir une destination.</p>
            <div id="offresContainer" class="<?= $cp==='OFFRES'?'':'hidden' ?>">
              <select name="offre_id" id="offre_id" class="sr-only" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0" tabindex="-1" <?= $cp==='OFFRES'?'required':'' ?> aria-hidden="true">
                <option value="">Choisissez une offre...</option>
                <?php
                foreach ($offres as $o) {
                    $sel = ($oid === (string) $o['id'] || $oid === (string) $o['code']) ? ' selected' : '';
                    $isoO = PfVoyageReservation::isoForCountry((string) ($o['country'] ?? $o['text'] ?? ''));
                    echo '<option value="' . htmlspecialchars((string) $o['id'], ENT_QUOTES, 'UTF-8') . '"'
                        . ' data-expired="' . (!empty($o['expired']) ? '1' : '0') . '"'
                        . ' data-requires-fee="' . (!empty($o['requires_fee']) ? '1' : '0') . '"'
                        . ' data-country="' . htmlspecialchars((string) ($o['country'] ?? ''), ENT_QUOTES, 'UTF-8') . '"'
                        . ' data-iso="' . htmlspecialchars($isoO, ENT_QUOTES, 'UTF-8') . '"'
                        . $sel . '>'
                        . htmlspecialchars((string) $o['label'], ENT_QUOTES, 'UTF-8')
                        . '</option>';
                }
                ?>
              </select>
              <p id="offreError" class="err hidden">Veuillez choisir une offre spéciale.</p>
              <div id="offreExpiredMsg" class="mt-2 p-3 border-l-4 text-xs hidden" style="background:rgba(255,251,235,0.95);border-color:#f59e0b;color:#92400e">
                La date de validité de cette offre est déjà écoulée. Vous pouvez continuer votre réservation : notre équipe vous indiquera s’il est encore possible d’utiliser cette offre.
              </div>
            </div>
            <div id="autrePaysContainer" class="mt-2 <?= $cp==='Autre'?'':'hidden' ?>">
              <input type="text" name="autrePays" id="autrePays" value="<?= $v('autrePays') ?>" placeholder="Saisir le pays..." class="field w-full px-3 py-2.5 border border-gray-300 text-sm">
              <p id="autrePaysInfo" class="autre-info">Cette demande n’est pas dans nos offres ou destinations répertoriées. Notre équipe vous contactera à ce sujet.</p>
              <p id="autrePaysDup" class="err hidden">Ce pays existe déjà dans la liste officielle. Vous devez le choisir dans le menu déroulant, pas le saisir manuellement.</p>
            </div>
          </div>
          <div>
            <label class="lbl">Possédez-vous un passeport valide ? <span class="text-red-500">*</span></label>
            <select name="passeport" id="passeport" class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
              <option value="">Sélectionnez...</option>
              <option value="Oui" <?= $v('passeport')==='Oui'?'selected':'' ?>>Oui, je l'ai</option>
              <option value="Non" <?= $v('passeport')==='Non'?'selected':'' ?>>Non, je n'en ai pas</option>
            </select>
            <p id="passeportError" class="err hidden">Veuillez répondre.</p>
            <div id="numPasseportContainer" class="mt-2 <?= $v('passeport')==='Oui'?'':'hidden' ?>">
              <input type="text" name="numPasseport" id="numPasseport" value="<?= $v('numPasseport') ?>" placeholder="Numéro de passeport" class="field w-full px-3 py-2.5 border border-gray-300 text-sm">
            </div>
            <div id="passeportNonInfo" class="mt-2 p-3 border-l-4 text-xs <?= $v('passeport')==='Non'?'':'hidden' ?>" style="background:rgba(255,251,235,0.9);border-color:#f59e0b;color:#92400e">
              Vous devrez obtenir un passeport avec l’agence avant le départ.
            </div>
          </div>
          <div>
            <label class="lbl">Type de visa <span class="text-red-500">*</span></label>
            <select name="typeVisa" id="typeVisa" class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
              <option value="">Sélectionnez...</option>
              <?php foreach ($visas as $visa): ?>
              <option value="<?= htmlspecialchars($visa, ENT_QUOTES, 'UTF-8') ?>" <?= $v('typeVisa')===$visa?'selected':'' ?>><?= htmlspecialchars($visa, ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>
            <p id="typeVisaError" class="err hidden">Veuillez choisir un type de visa.</p>
          </div>
          <div>
            <label class="lbl">Paiements <span class="text-red-500">*</span></label>
            <div class="pay-grid">
              <div>
                <select name="pay_frais" id="pay_frais" class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
                  <option value="">Frais de dossier</option>
                  <option value="non_paye" <?= $v('pay_frais')==='non_paye'?'selected':'' ?>>Frais non payé</option>
                  <option value="deja_paye" <?= $v('pay_frais')==='deja_paye'?'selected':'' ?>>Frais déjà payé</option>
                  <option value="non_signale" <?= $v('pay_frais')==='non_signale'?'selected':'' ?>>Aucun frais de dossier n’a été signalé</option>
                </select>
                <div id="payFraisPreuveWrap" class="mt-2 <?= $v('pay_frais')==='deja_paye'?'':'hidden' ?>">
                  <label class="lbl mb-1">Reçu / facture / preuve de paiement</label>
                  <input type="file" name="pay_preuve_frais" id="pay_preuve_frais" class="field w-full px-3 py-2 border text-sm">
                </div>
                <p id="payFraisNote" class="pay-note <?= $v('pay_frais')==='non_signale'?'':'hidden' ?>">Soyez sûr que l’offre ne demande pas de frais de dossier. Dans le cas contraire, cette décision pourra être modifiée par l’administration et vous serez notifié.</p>
                <p id="payFraisRule" class="pay-rule hidden"></p>
              </div>
              <div>
                <select name="pay_acompte" id="pay_acompte" class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
                  <option value="">Acompte</option>
                  <option value="non_paye" <?= $v('pay_acompte')==='non_paye'?'selected':'' ?>>Non payé</option>
                  <option value="deja_paye" <?= $v('pay_acompte')==='deja_paye'?'selected':'' ?>>Déjà payé</option>
                </select>
                <div id="payAcomptePreuveWrap" class="mt-2 <?= $v('pay_acompte')==='deja_paye'?'':'hidden' ?>">
                  <label class="lbl mb-1">Reçu / facture / preuve de paiement</label>
                  <input type="file" name="pay_preuve_acompte" id="pay_preuve_acompte" class="field w-full px-3 py-2 border text-sm">
                </div>
              </div>
              <div>
                <select name="pay_totalite" id="pay_totalite" class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
                  <option value="">Totalité</option>
                  <option value="non_soldee" <?= $v('pay_totalite')==='non_soldee'?'selected':'' ?>>Non soldée</option>
                  <option value="deja_solde" <?= $v('pay_totalite')==='deja_solde'?'selected':'' ?>>Déjà soldé</option>
                </select>
                <div id="payTotalitePreuveWrap" class="mt-2 <?= $v('pay_totalite')==='deja_solde'?'':'hidden' ?>">
                  <label class="lbl mb-1">Reçu / facture / preuve de paiement</label>
                  <input type="file" name="pay_preuve_totalite" id="pay_preuve_totalite" class="field w-full px-3 py-2 border text-sm">
                </div>
              </div>
            </div>
            <p id="payError" class="err hidden">Veuillez renseigner les trois options de paiement.</p>
          </div>
        </div>
      </section>

      <section>
        <h2 class="section-title text-xs font-bold tracking-widest text-gray-700 uppercase mb-5">Documents joints (optionnel)</h2>
        <select name="aDesDocuments" id="aDesDocuments" class="field w-full px-3 py-2.5 border border-gray-300 text-sm mb-4">
          <option value="">Avez-vous des documents ?</option>
          <option value="Oui" <?= $v('aDesDocuments')==='Oui'?'selected':'' ?>>Oui</option>
          <option value="Non" <?= $v('aDesDocuments')==='Non'?'selected':'' ?>>Non</option>
        </select>
        <div id="docsContainer" class="<?= $v('aDesDocuments')==='Oui'?'':'hidden' ?> space-y-5">
          <div>
            <label class="lbl mb-2">Images (jusqu'à 15)</label>
            <div id="imagesList" class="space-y-2">
              <input type="file" name="fichier_image_1" accept="image/*" class="field w-full px-3 py-2 border text-sm">
            </div>
            <button type="button" id="addImageBtn" class="mt-2 text-xs font-bold" style="color:#2d9e9a">+ Ajouter une image</button>
          </div>
          <div>
            <label class="lbl mb-2">PDF (jusqu'à 10)</label>
            <div id="pdfsList" class="space-y-2">
              <input type="file" name="fichier_pdf_1" accept=".pdf,application/pdf" class="field w-full px-3 py-2 border text-sm">
            </div>
            <button type="button" id="addPdfBtn" class="mt-2 text-xs font-bold" style="color:#2d9e9a">+ Ajouter un PDF</button>
          </div>
        </div>
      </section>

      <section>
        <div class="space-y-4">
          <div>
            <label class="lbl">Vous voyagez avec ? <span class="text-red-500">*</span></label>
            <select name="typeVoyage" id="typeVoyage" class="field w-full px-3 py-2.5 border border-gray-300 text-sm" required>
              <option value="">Sélectionnez...</option>
              <option value="Seul(e)" <?= $v('typeVoyage')==='Seul(e)'?'selected':'' ?>>Individuel</option>
              <option value="Conjoint(e)" <?= $v('typeVoyage')==='Conjoint(e)'?'selected':'' ?>>Avec conjoint(e)</option>
              <option value="Famille" <?= $v('typeVoyage')==='Famille'?'selected':'' ?>>En famille</option>
            </select>
            <p id="typeVoyageError" class="err hidden">Veuillez indiquer avec qui vous voyagez.</p>
          </div>
          <?php $tv = $v('typeVoyage'); ?>
          <div id="conjointSection" class="p-5 border <?= ($tv==='Conjoint(e)'||$tv==='Famille')?'':'hidden' ?>" style="background:rgba(253,248,255,0.85);border-color:#e9d5ff;border-radius:4px">
            <h3 class="text-xs font-bold tracking-widest text-gray-600 uppercase mb-4">Infos conjoint(e)</h3>
            <div class="space-y-3">
              <input type="text" name="conjointNom" id="conjointNom" value="<?= $v('conjointNom') ?>" placeholder="Nom complet du/de la conjoint(e)" class="field w-full px-3 py-2.5 border border-purple-200 text-sm">
              <input type="date" name="conjointDob" id="conjointDob" value="<?= $v('conjointDob') ?>" class="field w-full px-3 py-2.5 border border-purple-200 text-sm">
              <div>
                <label class="lbl">Genre</label>
                <select name="conjointGenre" id="conjointGenre" class="field w-full px-3 py-2.5 border border-purple-200 text-sm">
                  <option value="">Choisir...</option>
                  <option value="Homme" <?= $v('conjointGenre')==='Homme'?'selected':'' ?>>Homme</option>
                  <option value="Femme" <?= $v('conjointGenre')==='Femme'?'selected':'' ?>>Femme</option>
                </select>
              </div>
              <select name="conjointPasseport" id="conjointPasseport" class="field w-full px-3 py-2.5 border border-purple-200 text-sm">
                <option value="">Passeport conjoint(e) ?</option>
                <option value="Oui" <?= $v('conjointPasseport')==='Oui'?'selected':'' ?>>Oui</option>
                <option value="Non" <?= $v('conjointPasseport')==='Non'?'selected':'' ?>>Non</option>
              </select>
              <div id="conjointNumPasseportContainer" class="mt-2 <?= $v('conjointPasseport')==='Oui'?'':'hidden' ?>">
                <input type="text" name="conjointNumPasseport" value="<?= $v('conjointNumPasseport') ?>" placeholder="Numéro de passeport" class="field w-full px-3 py-2.5 border border-purple-200 text-sm">
              </div>
              <div id="conjointPasseportNonInfo" class="mt-2 p-3 border-l-4 text-xs <?= $v('conjointPasseport')==='Non'?'':'hidden' ?>" style="background:rgba(255,251,235,0.9);border-color:#f59e0b;color:#92400e">
                Démarches passeport :
                <a href="javascript:void(0)" onclick="if(window.parent&amp;&amp;window.parent.showIframe){window.parent.showIframe('passeport');}" style="color:#2d9e9a;font-weight:bold">tarifs passeport</a>.
              </div>
              <div class="pt-4 mt-2 border-t border-purple-100">
                <h2 class="section-title text-xs font-bold tracking-widest text-gray-700 uppercase mb-4">Documents joints (optionnel)</h2>
                <select name="conjointADesDocuments" id="conjointADesDocuments" class="field w-full px-3 py-2.5 border border-purple-200 text-sm mb-4">
                  <option value="">Avez-vous des documents ?</option>
                  <option value="Oui" <?= $v('conjointADesDocuments')==='Oui'?'selected':'' ?>>Oui</option>
                  <option value="Non" <?= $v('conjointADesDocuments')==='Non'?'selected':'' ?>>Non</option>
                </select>
                <div id="conjointDocsContainer" class="<?= $v('conjointADesDocuments')==='Oui'?'':'hidden' ?> space-y-5">
                  <div>
                    <label class="lbl mb-2">Images (jusqu'à 15)</label>
                    <div id="conjointImagesList" class="space-y-2">
                      <input type="file" name="conjoint_image_1" accept="image/*" class="field w-full px-3 py-2 border text-sm">
                    </div>
                    <button type="button" id="addConjointImageBtn" class="mt-2 text-xs font-bold" style="color:#2d9e9a">+ Ajouter une image</button>
                  </div>
                  <div>
                    <label class="lbl mb-2">PDF (jusqu'à 10)</label>
                    <div id="conjointPdfsList" class="space-y-2">
                      <input type="file" name="conjoint_pdf_1" accept=".pdf,application/pdf" class="field w-full px-3 py-2 border text-sm">
                    </div>
                    <button type="button" id="addConjointPdfBtn" class="mt-2 text-xs font-bold" style="color:#2d9e9a">+ Ajouter un PDF</button>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div id="enfantsSection" class="p-5 border <?= $tv==='Famille'?'':'hidden' ?>" style="background:rgba(240,250,250,0.85);border-color:#99e6e4;border-radius:4px">
            <h3 class="text-xs font-bold tracking-widest text-gray-600 uppercase mb-4">Infos enfants</h3>
            <div id="enfantsList" class="space-y-4"></div>
            <button type="button" id="addChildBtn" class="flex items-center gap-2 mt-3 px-4 py-2 text-xs font-bold border-2 border-dashed uppercase" style="color:#2d9e9a;border-color:#2d9e9a">+ Ajouter un enfant</button>
          </div>
        </div>
      </section>

      <button type="submit" id="submitBtn" class="w-full py-4 text-white font-bold text-sm tracking-widest uppercase" style="background:#1a2332">
        Confirmer ma réservation
      </button>
    </form>
  </div>
  <div id="destConfirm" class="dest-confirm" role="dialog" aria-modal="true">
    <div class="dest-confirm-box">
      <p id="destConfirmMsg"></p>
      <div class="dest-confirm-actions">
        <button type="button" class="dest-confirm-no" id="destConfirmNo">Annuler</button>
        <button type="button" class="dest-confirm-yes" id="destConfirmYes">Continuer</button>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
<script>
(function () {
  function pfH() {
    if (window.parent === window) return;
    var h = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
    window.parent.postMessage({ type: 'pf-iframe-height', height: h }, '*');
  }
  window.addEventListener('load', pfH);
  setTimeout(pfH, 400);

  var form = document.getElementById('bookingForm');
  if (!form) return;

  var photo = document.getElementById('photo');
  var preview = document.getElementById('photo-preview');
  var box = document.getElementById('photo-box');
  var hint = document.getElementById('pf-photo-hint');
  var hintDl = document.getElementById('pf-photo-dl');
  var hintLater = document.getElementById('pf-photo-later');
  var photoLaterInp = document.getElementById('photo_later');
  var photoLater = false;
  function placePhotoHint() {
    if (!hint) return;
    var card = hint.querySelector('.card');
    if (!card) return;
    var wrap = hint.closest('.form-card') || hint.parentElement;
    var wrapRect = wrap.getBoundingClientRect();
    var midY = 180;
    var midX = wrapRect.width / 2;
    try {
      var iframe = window.frameElement;
      if (iframe && window.parent && window.parent !== window) {
        var ir = iframe.getBoundingClientRect();
        var ph = window.parent.innerHeight || 600;
        var pw = window.parent.innerWidth || 800;
        var visTop = Math.max(0, ir.top);
        var visBot = Math.min(ph, ir.bottom);
        var visLeft = Math.max(0, ir.left);
        var visRight = Math.min(pw, ir.right);
        midY = ((visTop + visBot) / 2) - ir.top;
        midX = ((visLeft + visRight) / 2) - ir.left;
      } else {
        midY = (window.innerHeight || 500) / 2;
        midX = (window.innerWidth || 400) / 2;
      }
    } catch (err) {}
    var top = midY - wrapRect.top;
    var minTop = 130;
    var maxTop = Math.max(minTop, (wrap.offsetHeight || 400) - 140);
    if (top < minTop) top = minTop;
    if (top > maxTop) top = maxTop;
    card.style.top = top + 'px';
    card.style.left = '50%';
    card.style.transform = 'translate(-50%, -50%)';
  }
  function openPhotoHint() {
    if (!hint) return;
    hint.classList.add('is-on');
    placePhotoHint();
    setTimeout(placePhotoHint, 50);
  }
  function closePhotoHint() {
    if (hint) hint.classList.remove('is-on');
  }
  if (photo) {
    photo.addEventListener('click', function (e) { e.stopPropagation(); });
  }
  if (box) {
    box.addEventListener('click', function (e) {
      if (photo && (e.target === photo || photo.contains(e.target))) return;
      e.preventDefault();
      e.stopPropagation();
      openPhotoHint();
    });
    box.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openPhotoHint(); }
    });
  }
  if (hintDl) {
    hintDl.addEventListener('click', function () {
      if (photo) photo.click();
    });
  }
  if (hintLater) {
    hintLater.addEventListener('click', function () {
      photoLater = true;
      if (photoLaterInp) photoLaterInp.value = '1';
      if (photo) photo.value = '';
      if (preview) { preview.hidden = true; preview.removeAttribute('src'); }
      if (box) {
        box.classList.remove('has-img', 'field-miss');
        box.classList.add('is-later');
      }
      closePhotoHint();
    });
  }
  if (photo && preview) {
    photo.addEventListener('change', function () {
      closePhotoHint();
      var f = photo.files && photo.files[0];
      if (!f) {
        preview.hidden = true;
        preview.removeAttribute('src');
        if (box) box.classList.remove('has-img');
        return;
      }
      photoLater = false;
      if (photoLaterInp) photoLaterInp.value = '0';
      preview.src = URL.createObjectURL(f);
      preview.hidden = false;
      if (box) box.classList.remove('field-miss', 'is-later');
      if (box) box.classList.add('has-img');
    });
  }

  var destFlags = <?= json_encode(array_column($dests, 'iso', 'name'), JSON_UNESCAPED_UNICODE) ?>;
  var PF_FRAIS = <?= $fraisJson ?>;
  var DIALS = <?= json_encode($pfDials, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?: '[]' ?>;

  (function dialPicker() {
    var btn = document.getElementById('dial-btn');
    var pop = document.getElementById('dial-pop');
    var list = document.getElementById('dial-list');
    var search = document.getElementById('dial-search');
    var hid = document.getElementById('su-dial');
    var isoHid = document.getElementById('dial-iso');
    var tel = document.getElementById('tel-num');
    var note = document.getElementById('telephoneError');
    if (!btn || !pop || !list || !hid || !tel) return;
    var dials = Array.isArray(DIALS) && DIALS.length ? DIALS : [{ iso: 'CD', dial: '+243', name: 'RD Congo', min: 9, max: 9, drop0: true }];
    var current = dials[0];
    dials.forEach(function (c) {
      if (c.iso === (btn.getAttribute('data-iso') || 'CD')) current = c;
    });
    function flagUrl(iso) {
      return 'https://flagcdn.com/w40/' + String(iso || 'cd').toLowerCase() + '.png';
    }
    function noteFor(c, bad) {
      var n = c.min === c.max ? (c.min + ' chiffres') : (c.min + ' à ' + c.max + ' chiffres');
      var zero = c.drop0 ? ('sans le 0 et sans ' + c.dial) : ('sans ' + c.dial);
      var sample = c.iso === 'CD' ? ' Exemple : 996372328.' : '';
      if (note) {
        note.textContent = c.name + ' : ' + n + ', ' + zero + '.' + sample;
        note.classList.toggle('is-bad', !!bad);
      }
    }
    function cleanTel() {
      var v = String(tel.value || '').replace(/\D/g, '');
      var dialDigits = String(current.dial || '').replace(/\D/g, '');
      if (current.drop0) v = v.replace(/^0+/, '');
      if (dialDigits && v.indexOf(dialDigits) === 0) {
        var rest = v.slice(dialDigits.length);
        if (current.drop0) rest = rest.replace(/^0+/, '');
        if (rest.length >= current.min) v = rest;
      }
      if (v.length > current.max) v = v.slice(0, current.max);
      if (tel.value !== v) tel.value = v;
    }
    function apply(c) {
      current = c;
      hid.value = c.dial;
      if (isoHid) isoHid.value = c.iso;
      btn.setAttribute('data-iso', c.iso);
      document.getElementById('dial-flag').innerHTML = '<img class="dial-flag" src="' + flagUrl(c.iso) + '" width="22" height="15" alt="">';
      document.getElementById('dial-code').textContent = c.dial;
      tel.placeholder = c.iso === 'CD' ? '996372328' : '';
      cleanTel();
      noteFor(c, false);
      tel.classList.remove('is-bad');
      tel.style.borderColor = '#d1d5db';
    }
    window.rvTelOk = function (strict) {
      cleanTel();
      var len = String(tel.value || '').length;
      var ok = len >= current.min && len <= current.max;
      var show = !ok && (strict || len > 0);
      tel.classList.toggle('is-bad', show);
      tel.style.borderColor = show ? '#f87171' : '#d1d5db';
      noteFor(current, show);
      return ok;
    };
    function render(q) {
      q = (q || '').toLowerCase().trim();
      list.innerHTML = '';
      dials.forEach(function (c) {
        var hay = (c.name + ' ' + c.dial + ' ' + c.iso).toLowerCase();
        if (q && hay.indexOf(q) === -1) return;
        var b = document.createElement('button');
        b.type = 'button';
        b.setAttribute('role', 'option');
        if (current.iso === c.iso) b.className = 'is-on';
        b.innerHTML = '<img src="' + flagUrl(c.iso) + '" width="22" height="15" alt="">'
          + '<span>' + c.name + '</span><span class="d">' + c.dial + '</span>';
        b.addEventListener('click', function () {
          apply(c);
          pop.classList.remove('open');
          btn.setAttribute('aria-expanded', 'false');
          pfH();
        });
        list.appendChild(b);
      });
    }
    if (!btn.getAttribute('data-iso')) btn.setAttribute('data-iso', 'CD');
    apply(current);
    render('');
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var on = pop.classList.toggle('open');
      btn.setAttribute('aria-expanded', on ? 'true' : 'false');
      if (on) { search.value = ''; render(''); search.focus(); }
      pfH();
    });
    if (search) {
      search.addEventListener('input', function () { render(search.value); });
      search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    }
    tel.addEventListener('input', function () {
      cleanTel();
      if (!tel.value) {
        tel.classList.remove('is-bad');
        tel.style.borderColor = '#d1d5db';
        noteFor(current, false);
        return;
      }
      window.rvTelOk(false);
    });
    document.addEventListener('click', function (e) {
      if (!pop.classList.contains('open')) return;
      if (pop.contains(e.target) || btn.contains(e.target)) return;
      pop.classList.remove('open');
      btn.setAttribute('aria-expanded', 'false');
    });
  })();

  function destShow(id) {
    ['destLevel1', 'destLevelSite', 'destLevelOffres'].forEach(function (pid) {
      var el = document.getElementById(pid);
      if (el) el.classList.toggle('hidden', pid !== id);
    });
  }
  var destNext = '';
  var destModal = document.getElementById('destConfirm');
  var destMsg = document.getElementById('destConfirmMsg');
  function closeDestConfirm() {
    destNext = '';
    if (destModal) destModal.classList.remove('is-on');
  }
  function openDestConfirm(kind) {
    destNext = kind;
    if (destMsg) {
      destMsg.textContent = kind === 'site'
        ? 'En choisissant cette option, vous verrez uniquement les destinations proposées sur notre site, et non les offres spéciales identifiées par un code CP-XXX-XXX.'
        : 'Cette option vous permet de choisir votre destination à partir d’un code CP-XXX-XXX. Identifiez bien l’offre : un même pays avec un autre code compliquerait le traitement de votre dossier.';
    }
    if (destModal) destModal.classList.add('is-on');
  }
  var destNo = document.getElementById('destConfirmNo');
  var destYes = document.getElementById('destConfirmYes');
  if (destNo) destNo.addEventListener('click', function () { closeDestConfirm(); });
  if (destYes) destYes.addEventListener('click', function () {
    var go = destNext;
    closeDestConfirm();
    if (go === 'site') destShow('destLevelSite');
    else if (go === 'offres') {
      destShow('destLevelOffres');
      var q = document.getElementById('destOffreSearch');
      if (q) { q.value = ''; filterOffres(''); q.focus(); }
    }
    pfH();
  });
  if (destModal) destModal.addEventListener('click', function (ev) {
    if (ev.target === destModal) closeDestConfirm();
  });
  function setDest(val, iso, label) {
    document.getElementById('pays').value = val;
    var lab = document.getElementById('destBtnLabel');
    var fl = document.getElementById('destBtnFlag');
    fl.innerHTML = '';
    if (val === 'OFFRES') lab.textContent = label || 'Offre Spéciale';
    else if (val === 'Autre') lab.textContent = 'Autres';
    else if (val) lab.textContent = val;
    else lab.textContent = 'Sélectionnez une destination...';
    var code = iso || destFlags[val];
    if (code) {
      var img = document.createElement('img');
      img.src = 'https://flagcdn.com/w40/' + code + '.png';
      img.width = 22; img.height = 15; img.alt = '';
      fl.appendChild(img);
    }
    document.getElementById('offresContainer').classList.toggle('hidden', val !== 'OFFRES');
    var offreSel = document.getElementById('offre_id');
    if (offreSel) {
      if (val === 'OFFRES') offreSel.setAttribute('required', 'required');
      else {
        offreSel.removeAttribute('required');
        offreSel.value = '';
      }
    }
    document.getElementById('autrePaysContainer').classList.toggle('hidden', val !== 'Autre');
    document.getElementById('destMenu').classList.add('hidden');
    destShow('destLevel1');
    applyFraisRules();
    checkAutrePays();
    var exp = document.getElementById('offreExpiredMsg');
    if (exp && val !== 'OFFRES') exp.classList.add('hidden');
    pfH();
  }

  function normCountry(s) {
    return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, ' ').replace(/\s+/g, ' ').trim();
  }
  function currentFeeNeed() {
    var pays = (document.getElementById('pays') || {}).value || '';
    if (pays === 'Autre' || pays === '') return null;
    if (pays === 'OFFRES') {
      var sel = document.getElementById('offre_id');
      var opt = sel && sel.options[sel.selectedIndex];
      if (!opt || !opt.value) return null;
      if (opt.getAttribute('data-requires-fee') === '1') return true;
      if (opt.getAttribute('data-requires-fee') === '0') return false;
      var list = (PF_FRAIS && PF_FRAIS.offers) ? PF_FRAIS.offers : [];
      for (var i = 0; i < list.length; i++) {
        if (String(list[i].id) === opt.value || String(list[i].code) === opt.value) {
          return !!list[i].requires_fee;
        }
      }
      return null;
    }
    var map = (PF_FRAIS && PF_FRAIS.destFees) ? PF_FRAIS.destFees : {};
    if (Object.prototype.hasOwnProperty.call(map, pays)) return !!map[pays];
    var want = normCountry(pays);
    for (var k in map) {
      if (Object.prototype.hasOwnProperty.call(map, k) && normCountry(k) === want) return !!map[k];
    }
    return null;
  }
  function applyFraisRules() {
    var sel = document.getElementById('pay_frais');
    var rule = document.getElementById('payFraisRule');
    if (!sel) return;
    var optNone = sel.querySelector('option[value="non_signale"]');
    var optNo = sel.querySelector('option[value="non_paye"]');
    var optYes = sel.querySelector('option[value="deja_paye"]');
    [optNone, optNo, optYes].forEach(function (o) { if (o) o.disabled = false; });
    var need = currentFeeNeed();
    if (need === true) {
      if (optNone) optNone.disabled = true;
      if (sel.value === 'non_signale') sel.value = '';
      if (rule) {
        rule.textContent = 'Cette destination / offre exige des frais d’ouverture de dossier. L’option « Aucun frais de dossier n’a été signalé » n’est pas disponible.';
        rule.classList.add('is-warn');
        rule.classList.remove('hidden');
      }
    } else if (need === false) {
      if (optNo) optNo.disabled = true;
      if (optYes) optYes.disabled = true;
      sel.value = 'non_signale';
      if (rule) {
        rule.textContent = 'Aucun frais d’ouverture de dossier n’est demandé pour ce choix. L’option a été sélectionnée automatiquement.';
        rule.classList.remove('is-warn');
        rule.classList.remove('hidden');
      }
    } else if (rule) {
      rule.classList.add('hidden');
      rule.textContent = '';
    }
    var wrap = document.getElementById('payFraisPreuveWrap');
    var note = document.getElementById('payFraisNote');
    if (wrap) wrap.classList.toggle('hidden', sel.value !== 'deja_paye');
    if (note) note.classList.toggle('hidden', sel.value !== 'non_signale');
  }
  function checkAutrePays() {
    var pays = (document.getElementById('pays') || {}).value || '';
    var inp = document.getElementById('autrePays');
    var dup = document.getElementById('autrePaysDup');
    var info = document.getElementById('autrePaysInfo');
    if (!inp || pays !== 'Autre') {
      if (dup) dup.classList.add('hidden');
      return true;
    }
    var typed = String(inp.value || '').trim();
    if (typed === '') {
      if (dup) dup.classList.add('hidden');
      return true;
    }
    var want = normCountry(typed);
    var official = (PF_FRAIS && PF_FRAIS.official) ? PF_FRAIS.official : [];
    var hit = '';
    for (var i = 0; i < official.length; i++) {
      if (normCountry(official[i]) === want) { hit = official[i]; break; }
    }
    if (hit) {
      if (dup) {
        dup.textContent = '« ' + hit + ' » est déjà dans la liste officielle. Choisissez-le dans Destination du site ou Offre Spéciale.';
        dup.classList.remove('hidden');
      }
      if (info) info.classList.add('hidden');
      inp.style.borderColor = '#f87171';
      return false;
    }
    if (dup) dup.classList.add('hidden');
    if (info) info.classList.remove('hidden');
    inp.style.borderColor = '#d1d5db';
    return true;
  }

  document.getElementById('destBtn').addEventListener('click', function () {
    var menu = document.getElementById('destMenu');
    var wasHidden = menu.classList.contains('hidden');
    menu.classList.toggle('hidden');
    if (wasHidden) destShow('destLevel1');
    pfH();
  });
  document.querySelectorAll('.dest-cat').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var cat = this.getAttribute('data-cat') || '';
      if (cat === 'SITE') openDestConfirm('site');
      else if (cat === 'OFFRES') openDestConfirm('offres');
      else if (cat === 'Autre') setDest('Autre', '');
      pfH();
    });
  });
  document.querySelectorAll('[data-back]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      destShow('destLevel1');
      pfH();
    });
  });
  function normOffreCode(s) {
    return String(s || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  }
  function filterOffres(raw) {
    var q = normOffreCode(raw);
    var n = 0;
    var last = null;
    document.querySelectorAll('.dest-offer').forEach(function (btn) {
      var code = normOffreCode(btn.getAttribute('data-code') || '');
      var ok = !q || code.indexOf(q) !== -1;
      btn.style.display = ok ? '' : 'none';
      btn.classList.toggle('is-hit', false);
      if (ok) { n++; last = btn; }
    });
    if (q && n === 1 && last) last.classList.add('is-hit');
    var empty = document.getElementById('destOffreEmpty');
    if (empty) empty.style.display = q && n === 0 ? 'block' : 'none';
  }
  var destSearch = document.getElementById('destOffreSearch');
  if (destSearch) {
    destSearch.addEventListener('input', function () { filterOffres(this.value); pfH(); });
    destSearch.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') e.preventDefault();
    });
  }
  document.querySelectorAll('.dest-site').forEach(function (btn) {
    btn.addEventListener('click', function () {
      setDest(this.getAttribute('data-val') || '', this.getAttribute('data-iso') || '');
    });
  });
  document.querySelectorAll('.dest-offer').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id') || '';
      var iso = this.getAttribute('data-iso') || '';
      var code = this.getAttribute('data-code') || '';
      var suite = this.getAttribute('data-suite') || '';
      var sel = document.getElementById('offre_id');
      if (sel) sel.value = id;
      setDest('OFFRES', iso, code + (suite ? ' — ' + suite : ''));
      if (sel) sel.dispatchEvent(new Event('change'));
    });
  });
  if (document.getElementById('pays').value) {
    var pv = document.getElementById('pays').value;
    var offreSel0 = document.getElementById('offre_id');
    var lab0 = '';
    var iso0 = destFlags[pv] || '';
    if (pv === 'OFFRES' && offreSel0 && offreSel0.value) {
      var opt0 = offreSel0.options[offreSel0.selectedIndex];
      lab0 = opt0 ? opt0.textContent : 'Offre Spéciale';
      iso0 = (opt0 && opt0.getAttribute('data-iso')) || iso0;
    }
    setDest(pv, iso0, lab0);
  }
  var autreInp = document.getElementById('autrePays');
  if (autreInp) {
    autreInp.addEventListener('input', checkAutrePays);
    autreInp.addEventListener('blur', checkAutrePays);
  }
  applyFraisRules();

  document.getElementById('offre_id').addEventListener('change', function () {
    var opt = this.options[this.selectedIndex];
    var exp = opt && opt.getAttribute('data-expired') === '1';
    document.getElementById('offreExpiredMsg').classList.toggle('hidden', !exp);
    applyFraisRules();
    pfH();
  });
  document.getElementById('offre_id').dispatchEvent(new Event('change'));

  var childCount = 0, imageCount = 1, pdfCount = 1, conjointImageCount = 1, conjointPdfCount = 1;
  var dob = document.getElementById('dateNaissance');
  if (dob) dob.addEventListener('change', function () {
    var bd = new Date(this.value), now = new Date();
    var age = now.getFullYear() - bd.getFullYear();
    if (now.getMonth() < bd.getMonth() || (now.getMonth() === bd.getMonth() && now.getDate() < bd.getDate())) age--;
    document.getElementById('age').value = isNaN(age) ? '' : age + ' ans';
  });
  document.getElementById('pay_frais').addEventListener('change', function () {
    if (currentFeeNeed() === true && this.value === 'non_signale') {
      this.value = '';
      applyFraisRules();
      alert('Cette destination ou offre exige des frais d’ouverture de dossier. Vous ne pouvez pas choisir « Aucun frais de dossier n’a été signalé ».');
      return;
    }
    document.getElementById('payFraisPreuveWrap').classList.toggle('hidden', this.value !== 'deja_paye');
    document.getElementById('payFraisNote').classList.toggle('hidden', this.value !== 'non_signale');
    pfH();
  });
  document.getElementById('pay_acompte').addEventListener('change', function () {
    document.getElementById('payAcomptePreuveWrap').classList.toggle('hidden', this.value !== 'deja_paye');
    pfH();
  });
  document.getElementById('pay_totalite').addEventListener('change', function () {
    document.getElementById('payTotalitePreuveWrap').classList.toggle('hidden', this.value !== 'deja_solde');
    pfH();
  });
  document.getElementById('passeport').addEventListener('change', function () {
    document.getElementById('numPasseportContainer').classList.toggle('hidden', this.value !== 'Oui');
    document.getElementById('passeportNonInfo').classList.toggle('hidden', this.value !== 'Non');
  });
  document.getElementById('typeVoyage').addEventListener('change', function () {
    var avec = this.value === 'Conjoint(e)' || this.value === 'Famille';
    document.getElementById('conjointSection').classList.toggle('hidden', !avec);
    document.getElementById('enfantsSection').classList.toggle('hidden', this.value !== 'Famille');
    pfH();
  });
  document.getElementById('conjointPasseport').addEventListener('change', function () {
    document.getElementById('conjointNumPasseportContainer').classList.toggle('hidden', this.value !== 'Oui');
    document.getElementById('conjointPasseportNonInfo').classList.toggle('hidden', this.value !== 'Non');
  });
  document.getElementById('aDesDocuments').addEventListener('change', function () {
    document.getElementById('docsContainer').classList.toggle('hidden', this.value !== 'Oui');
    pfH();
  });
  document.getElementById('conjointADesDocuments').addEventListener('change', function () {
    document.getElementById('conjointDocsContainer').classList.toggle('hidden', this.value !== 'Oui');
    pfH();
  });
  document.getElementById('addConjointImageBtn').addEventListener('click', function () {
    if (conjointImageCount >= 15) return;
    conjointImageCount++;
    var inp = document.createElement('input');
    inp.type = 'file'; inp.name = 'conjoint_image_' + conjointImageCount; inp.accept = 'image/*';
    inp.className = 'field w-full px-3 py-2 border text-sm';
    document.getElementById('conjointImagesList').appendChild(inp);
  });
  document.getElementById('addConjointPdfBtn').addEventListener('click', function () {
    if (conjointPdfCount >= 10) return;
    conjointPdfCount++;
    var inp = document.createElement('input');
    inp.type = 'file'; inp.name = 'conjoint_pdf_' + conjointPdfCount; inp.accept = '.pdf,application/pdf';
    inp.className = 'field w-full px-3 py-2 border text-sm';
    document.getElementById('conjointPdfsList').appendChild(inp);
  });
  document.getElementById('addImageBtn').addEventListener('click', function () {
    if (imageCount >= 15) return;
    imageCount++;
    var inp = document.createElement('input');
    inp.type = 'file'; inp.name = 'fichier_image_' + imageCount; inp.accept = 'image/*';
    inp.className = 'field w-full px-3 py-2 border text-sm';
    document.getElementById('imagesList').appendChild(inp);
  });
  document.getElementById('addPdfBtn').addEventListener('click', function () {
    if (pdfCount >= 10) return;
    pdfCount++;
    var inp = document.createElement('input');
    inp.type = 'file'; inp.name = 'fichier_pdf_' + pdfCount; inp.accept = '.pdf,application/pdf';
    inp.className = 'field w-full px-3 py-2 border text-sm';
    document.getElementById('pdfsList').appendChild(inp);
  });
  window.handleEnfantPasseport = function (sel, idx) {
    document.getElementById('enfantNumContainer' + idx).classList.toggle('hidden', sel.value !== 'Oui');
    document.getElementById('enfantPasseportNonInfo' + idx).classList.toggle('hidden', sel.value !== 'Non');
  };
  window.handleEnfantDocs = function (sel, idx) {
    document.getElementById('enfantDocsContainer' + idx).classList.toggle('hidden', sel.value !== 'Oui');
    pfH();
  };
  window.addEnfantFile = function (kind, idx) {
    var list = document.getElementById((kind === 'image' ? 'enfantImagesList' : 'enfantPdfsList') + idx);
    var n = parseInt(list.getAttribute('data-count') || '1', 10);
    var max = kind === 'image' ? 15 : 10;
    if (n >= max) return;
    n++;
    list.setAttribute('data-count', String(n));
    var inp = document.createElement('input');
    inp.type = 'file';
    inp.name = (kind === 'image' ? 'enfant' + idx + '_image_' : 'enfant' + idx + '_pdf_') + n;
    inp.accept = kind === 'image' ? 'image/*' : '.pdf,application/pdf';
    inp.className = 'field w-full px-3 py-2 border text-sm';
    list.appendChild(inp);
  };
  document.getElementById('addChildBtn').addEventListener('click', function () {
    childCount++;
    var div = document.createElement('div');
    div.className = 'p-4 border space-y-3';
    div.innerHTML = '<p class="text-xs font-bold uppercase">Enfant n°' + childCount + '</p>'
      + '<input type="text" name="enfantNom' + childCount + '" placeholder="Nom complet" class="field w-full px-3 py-2.5 border text-sm">'
      + '<input type="date" name="enfantDob' + childCount + '" class="field w-full px-3 py-2.5 border text-sm">'
      + '<label class="lbl">Genre</label>'
      + '<select name="enfantGenre' + childCount + '" class="field w-full px-3 py-2.5 border text-sm"><option value="">Choisir...</option><option value="Homme">Homme</option><option value="Femme">Femme</option></select>'
      + '<select name="enfantPasseport' + childCount + '" onchange="handleEnfantPasseport(this,' + childCount + ')" class="field w-full px-3 py-2.5 border text-sm"><option value="">Passeport ?</option><option value="Oui">Oui</option><option value="Non">Non</option></select>'
      + '<div id="enfantNumContainer' + childCount + '" class="hidden"><input type="text" name="enfantNumPasseport' + childCount + '" placeholder="N° passeport" class="field w-full px-3 py-2.5 border text-sm"></div>'
      + '<div id="enfantPasseportNonInfo' + childCount + '" class="hidden text-xs p-2" style="border-left:4px solid #f59e0b">Démarches passeport enfant à prévoir.</div>'
      + '<div class="pt-3 mt-2 border-t border-teal-100">'
      + '<h2 class="section-title text-xs font-bold tracking-widest text-gray-700 uppercase mb-4">Documents joints (optionnel)</h2>'
      + '<select name="enfantADesDocuments' + childCount + '" onchange="handleEnfantDocs(this,' + childCount + ')" class="field w-full px-3 py-2.5 border text-sm mb-4"><option value="">Avez-vous des documents ?</option><option value="Oui">Oui</option><option value="Non">Non</option></select>'
      + '<div id="enfantDocsContainer' + childCount + '" class="hidden space-y-5">'
      + '<div><label class="lbl mb-2">Images (jusqu\'à 15)</label><div id="enfantImagesList' + childCount + '" class="space-y-2" data-count="1"><input type="file" name="enfant' + childCount + '_image_1" accept="image/*" class="field w-full px-3 py-2 border text-sm"></div>'
      + '<button type="button" onclick="addEnfantFile(\'image\',' + childCount + ')" class="mt-2 text-xs font-bold" style="color:#2d9e9a">+ Ajouter une image</button></div>'
      + '<div><label class="lbl mb-2">PDF (jusqu\'à 10)</label><div id="enfantPdfsList' + childCount + '" class="space-y-2" data-count="1"><input type="file" name="enfant' + childCount + '_pdf_1" accept=".pdf,application/pdf" class="field w-full px-3 py-2 border text-sm"></div>'
      + '<button type="button" onclick="addEnfantFile(\'pdf\',' + childCount + ')" class="mt-2 text-xs font-bold" style="color:#2d9e9a">+ Ajouter un PDF</button></div>'
      + '</div></div>';
    document.getElementById('enfantsList').appendChild(div);
    pfH();
  });
  form.addEventListener('submit', function (e) {
    var valid = true;
    if (!photoLater && (!photo || !photo.files || !photo.files[0])) {
      if (box) box.classList.add('field-miss');
      valid = false;
    }
    ['nom','email','adresse','dateNaissance','passeport','typeVisa','typeVoyage','pay_frais','pay_acompte','pay_totalite'].forEach(function (id) {
      var el = document.getElementById(id);
      var errId = id === 'tel-num' ? 'telephoneError' : (id.indexOf('pay_') === 0 ? 'payError' : (id + 'Error'));
      var err = document.getElementById(errId);
      if (!el || !String(el.value || '').trim()) {
        if (el) el.style.borderColor = '#f87171';
        if (err) err.classList.remove('hidden');
        valid = false;
      } else {
        if (el) el.style.borderColor = '#d1d5db';
        if (err) err.classList.add('hidden');
      }
    });
    var pays = document.getElementById('pays');
    var pe = document.getElementById('paysError');
    if (!pays || !pays.value) {
      if (pe) pe.classList.remove('hidden');
      valid = false;
    } else if (pe) pe.classList.add('hidden');
    if (pays && pays.value === 'OFFRES') {
      var oid = document.getElementById('offre_id');
      var oe = document.getElementById('offreError');
      if (!oid || !String(oid.value || '').trim()) {
        if (oid) oid.style.borderColor = '#f87171';
        if (oe) oe.classList.remove('hidden');
        valid = false;
      } else {
        if (oid) oid.style.borderColor = '#d1d5db';
        if (oe) oe.classList.add('hidden');
      }
    }
    if (pays && pays.value === 'Autre') {
      var ap = document.getElementById('autrePays');
      if (!ap || !String(ap.value || '').trim()) {
        if (ap) ap.style.borderColor = '#f87171';
        valid = false;
      } else if (!checkAutrePays()) {
        valid = false;
      }
    }
    var emailEl = document.getElementById('email');
    if (emailEl && emailEl.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailEl.value)) {
      emailEl.style.borderColor = '#f87171';
      document.getElementById('emailError').classList.remove('hidden');
      valid = false;
    }
    if (!document.querySelector('input[name="genre"]:checked')) {
      document.getElementById('genreError').classList.remove('hidden'); valid = false;
    }
    if (!document.querySelector('input[name="etatCivil"]:checked')) {
      document.getElementById('etatCivilError').classList.remove('hidden'); valid = false;
    }
    var pf = document.getElementById('pay_frais');
    var pa = document.getElementById('pay_acompte');
    var pt = document.getElementById('pay_totalite');
    var payErr = document.getElementById('payError');
    if (!pf || !pa || !pt || !pf.value || !pa.value || !pt.value) {
      if (payErr) payErr.classList.remove('hidden');
      valid = false;
    } else if (payErr) payErr.classList.add('hidden');
    var feeNeed = currentFeeNeed();
    if (pf && feeNeed === true && pf.value === 'non_signale') {
      if (payErr) {
        payErr.textContent = 'Cette destination ou offre exige des frais d’ouverture de dossier.';
        payErr.classList.remove('hidden');
      }
      valid = false;
    }
    if (pf && feeNeed === false && pf.value !== 'non_signale') {
      pf.value = 'non_signale';
    }
    if (typeof window.rvTelOk === 'function' && !window.rvTelOk(true)) {
      valid = false;
    }
    if (!valid) {
      e.preventDefault();
      var ovBad = document.getElementById('pf-load');
      if (ovBad) ovBad.classList.remove('is-on');
      var btnBad = document.getElementById('submitBtn');
      if (btnBad) { btnBad.disabled = false; btnBad.textContent = 'Confirmer ma réservation'; }
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }
    var loc = document.getElementById('tel-num');
    var dialEl = document.getElementById('su-dial');
    var hidTel = document.getElementById('telephone');
    if (loc && hidTel) {
      var d = (dialEl && dialEl.value) ? String(dialEl.value) : '+243';
      var n = String(loc.value || '').replace(/\D/g, '');
      hidTel.value = n ? (d + n) : '';
    }
    var ov = document.getElementById('pf-load');
    if (ov) ov.classList.add('is-on');
  });
})();
</script>
<?php require __DIR__ . '/includes/pf-visitors-snippet.php'; ?>
</body>
</html>
<?php
if (!empty($success) && $reservationId !== '') {
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        @flush();
    }
    try {
        PfVoyageReservation::notifyReservation($reservationId);
    } catch (Throwable $e) {
        // e-mails après affichage du merci
    }
}
