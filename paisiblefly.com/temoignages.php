<?php
/**
 * Témoignages clients — Paisible Fly Agency
 * Shell : /temoignages  → index + iframe /temoignages.php?from=iframe
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once __DIR__ . '/includes/PfTemoignages.php';

$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');

/* ——— Servir un média (image / vidéo) ——— */
if (isset($_GET['media'])) {
    $safe = PfTemoignages::safeMediaName((string) $_GET['media']);
    $path = $safe !== '' ? PfTemoignages::mediaDir() . '/' . $safe : '';
    if ($safe === '' || $path === '' || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Média introuvable.';
        exit;
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mimeMap = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'gif' => 'image/gif',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
    ];
    $mime = $mimeMap[$ext] ?? 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($path));
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

$isAdmin = !empty($_SESSION['pf_admin_msg']);

/* ——— AJAX admin / soumission ——— */
if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    $ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');

    if ($ajax === 'submit' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $upload = PfTemoignages::storeUpload($_FILES['media'] ?? null);
        if (empty($upload['ok'])) {
            echo json_encode(['ok' => false, 'message' => (string) ($upload['message'] ?? 'Erreur média.')], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $res = PfTemoignages::submit([
            'nom' => (string) ($_POST['nom'] ?? ''),
            'destination' => (string) ($_POST['destination'] ?? ''),
            'note' => (int) ($_POST['note'] ?? 0),
            'categorie' => (string) ($_POST['categorie'] ?? 'autre'),
            'message' => (string) ($_POST['message'] ?? ''),
            'media_path' => $upload['path'] ?? null,
            'media_type' => $upload['type'] ?? null,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
        if (!empty($res['ok'])) {
            $notifLib = __DIR__ . '/includes/PfAdminNotif.php';
            if (is_file($notifLib)) {
                require_once $notifLib;
                if (class_exists('PfAdminNotif', false)) {
                    PfAdminNotif::push([
                        'id' => 'temoignage:new:' . (int) ($res['id'] ?? 0),
                        'type' => 'temoignage_new',
                        'title' => 'Nouvel avis client',
                        'body' => trim((string) ($_POST['nom'] ?? 'Client')) . ' — '
                            . PfTemoignages::categoryLabel((string) ($_POST['categorie'] ?? ''))
                            . ' · en attente de modération.',
                        'action' => 'ouvrir_temoignages',
                        'ref' => (string) ($res['id'] ?? ''),
                        'unread' => true,
                        'scope' => 'all',
                        'at' => date('c'),
                    ]);
                }
            }
        }
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($ajax === 'moderate' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!$isAdmin) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Non autorisé.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? 'approved');
        $featured = !empty($_POST['featured']);
        $verified = !empty($_POST['verified']);
        $ok = PfTemoignages::setStatus($id, $status, $featured, $verified);
        echo json_encode(['ok' => $ok, 'message' => $ok ? 'Mis à jour.' : 'Échec.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($ajax === 'list') {
        $cat = (string) ($_GET['categorie'] ?? 'tous');
        $rows = PfTemoignages::listApproved($cat);
        echo json_encode(['ok' => true, 'items' => $rows], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'message' => 'Action inconnue.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!$pfInIframe && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    require_once __DIR__ . '/includes/PfOpenInShell.php';
    pfOpenInSiteShell('temoignages');
}

$stats = PfTemoignages::stats();
$featured = PfTemoignages::listFeatured(8);
$items = PfTemoignages::listApproved('tous');
$pending = $isAdmin ? PfTemoignages::listPending(30) : [];
$categories = PfTemoignages::CATEGORIES;
$formAction = $pfInIframe ? '/temoignages.php?from=iframe' : '/temoignages.php?from=iframe';

function pf_h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function pf_stars(int $n): string
{
    $n = max(1, min(5, $n));
    $out = '';
    for ($i = 1; $i <= 5; $i++) {
        $out .= $i <= $n ? '★' : '☆';
    }
    return $out;
}

function pf_media_html(?array $row): string
{
    if (!is_array($row)) {
        return '';
    }
    $path = trim((string) ($row['media_path'] ?? ''));
    $type = (string) ($row['media_type'] ?? '');
    if ($path === '') {
        return '';
    }
    $url = pf_h(PfTemoignages::mediaPublicUrl($path));
    if ($type === 'video') {
        return '<div class="tm-media tm-media-video"><video controls preload="metadata" playsinline src="' . $url . '"></video></div>';
    }
    return '<div class="tm-media tm-media-img"><img src="' . $url . '" alt="Témoignage" loading="lazy"></div>';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Témoignages – Paisible Fly Agency</title>
  <meta name="description" content="Avis et témoignages clients de Paisible Fly Agency — voyages, billets, fret cargo et services.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <style>
    :root {
      --navy: #0b3d6e;
      --navy-2: #14324f;
      --ink: #102033;
      --muted: #5b6b7c;
      --paper: #f6f3ee;
      --card: #fffdf9;
      --red: #e61e25;
      --gold: #d4a017;
      --line: rgba(16, 32, 51, .1);
      --shadow: 0 18px 42px rgba(11, 61, 110, .14);
      --radius: 18px;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html, body {
      background: linear-gradient(165deg, #0a2744 0%, #0f3558 42%, #122a40 100%);
      color: var(--ink);
      font-family: Outfit, system-ui, sans-serif;
      min-height: 100%;
    }
    body { overflow-x: hidden; position: relative; }

    .tm-wrap {
      position: relative; z-index: 1;
      max-width: 1120px; margin: 0 auto;
      padding: 28px 18px 64px;
    }

    .tm-hero {
      text-align: center;
      padding: 28px 16px 8px;
      color: #fff;
      animation: tmFadeUp .7s ease both;
    }
    .tm-hero .brand {
      font-family: Fraunces, Georgia, serif;
      font-size: clamp(1.55rem, 4vw, 2.35rem);
      font-weight: 700;
      letter-spacing: -.02em;
      margin-bottom: 8px;
    }
    .tm-hero .brand span { color: #ffd76a; }
    .tm-hero p {
      color: rgba(255,255,255,.82);
      max-width: 520px; margin: 0 auto 6px;
      font-size: 1.02rem; line-height: 1.55;
    }
    .tm-eyebrow {
      display: inline-flex; align-items: center; gap: 8px;
      font-size: .78rem; font-weight: 600; letter-spacing: .12em;
      text-transform: uppercase; color: #ffd76a; margin-bottom: 10px;
    }

    .tm-stats {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 12px;
      margin: 28px 0 8px;
      animation: tmFadeUp .75s .08s ease both;
    }
    .tm-stat {
      background: rgba(255,255,255,.1);
      border: 1px solid rgba(255,255,255,.16);
      backdrop-filter: blur(10px);
      border-radius: var(--radius);
      padding: 18px 14px;
      text-align: center;
      color: #fff;
    }
    .tm-stat strong {
      display: block;
      font-family: Fraunces, Georgia, serif;
      font-size: clamp(1.5rem, 3.5vw, 2rem);
      font-weight: 700;
      color: #ffd76a;
      line-height: 1.1;
    }
    .tm-stat span {
      display: block; margin-top: 6px;
      font-size: .84rem; color: rgba(255,255,255,.78);
    }

    .tm-section {
      margin-top: 36px;
      animation: tmFadeUp .7s .12s ease both;
    }
    .tm-section h2 {
      font-family: Fraunces, Georgia, serif;
      font-size: 1.45rem;
      color: #fff;
      margin-bottom: 14px;
      display: flex; align-items: center; gap: 10px;
    }
    .tm-section h2 i { color: #ffd76a; font-size: 1rem; }

    /* Featured carousel */
    .tm-featured {
      position: relative;
      overflow: hidden;
      border-radius: 22px;
      background: linear-gradient(135deg, #fffdf9, #f3ebe0);
      box-shadow: var(--shadow);
      min-height: 220px;
    }
    .tm-feat-track {
      display: flex;
      transition: transform .55s cubic-bezier(.22,.9,.28,1);
      will-change: transform;
    }
    .tm-feat-slide {
      flex: 0 0 100%;
      padding: 28px 28px 56px;
      display: grid;
      gap: 16px;
    }
    @media (min-width: 720px) {
      .tm-feat-slide {
        grid-template-columns: 1.2fr .8fr;
        align-items: center;
        padding: 32px 36px 56px;
      }
    }
    .tm-feat-quote {
      font-family: Fraunces, Georgia, serif;
      font-size: clamp(1.05rem, 2.4vw, 1.35rem);
      line-height: 1.45;
      color: var(--navy-2);
    }
    .tm-feat-meta { margin-top: 14px; }
    .tm-feat-meta .name { font-weight: 700; color: var(--navy); }
    .tm-feat-meta .dest { color: var(--muted); font-size: .92rem; margin-top: 2px; }
    .tm-stars { color: var(--gold); letter-spacing: 2px; font-size: 1.05rem; margin-bottom: 8px; }
    .tm-feat-media img, .tm-feat-media video {
      width: 100%; max-height: 220px; object-fit: cover;
      border-radius: 14px; background: #dde5ee;
    }
    .tm-feat-media .tm-placeholder {
      height: 180px; border-radius: 14px;
      background: linear-gradient(135deg, #0b3d6e, #1a5a9a);
      display: grid; place-items: center; color: rgba(255,255,255,.7);
      font-size: 2.4rem;
    }
    .tm-feat-nav {
      position: absolute; bottom: 14px; right: 16px;
      display: flex; gap: 8px;
    }
    .tm-feat-nav button {
      width: 40px; height: 40px; border-radius: 50%;
      border: none; cursor: pointer;
      background: var(--navy); color: #fff;
      transition: transform .2s, background .2s;
    }
    .tm-feat-nav button:hover { background: var(--red); transform: scale(1.05); }
    .tm-feat-dots {
      position: absolute; bottom: 22px; left: 28px;
      display: flex; gap: 6px;
    }
    .tm-feat-dots button {
      width: 8px; height: 8px; border-radius: 50%;
      border: none; background: rgba(11,61,110,.25); cursor: pointer;
      padding: 0;
    }
    .tm-feat-dots button.is-on { background: var(--red); width: 22px; border-radius: 99px; }

    /* Filters */
    .tm-filters {
      display: flex; flex-wrap: wrap; gap: 8px;
      margin: 8px 0 18px;
    }
    .tm-filter {
      border: 1px solid rgba(255,255,255,.22);
      background: rgba(255,255,255,.08);
      color: rgba(255,255,255,.88);
      padding: 8px 14px;
      border-radius: 999px;
      font-size: .86rem; font-weight: 600;
      cursor: pointer;
      transition: background .2s, border-color .2s, transform .15s;
    }
    .tm-filter:hover { background: rgba(255,255,255,.16); }
    .tm-filter.is-on {
      background: #fff;
      color: var(--navy);
      border-color: #fff;
      transform: translateY(-1px);
    }

    /* Grid */
    .tm-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 14px;
    }
    @media (min-width: 640px) {
      .tm-grid { grid-template-columns: repeat(2, 1fr); }
    }
    @media (min-width: 960px) {
      .tm-grid { grid-template-columns: repeat(3, 1fr); }
    }
    .tm-card {
      background: var(--card);
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      overflow: hidden;
      display: flex; flex-direction: column;
      border: 1px solid rgba(255,255,255,.4);
      transition: transform .25s ease, box-shadow .25s ease;
      animation: tmCardIn .5s ease both;
    }
    .tm-card:hover { transform: translateY(-4px); box-shadow: 0 22px 48px rgba(11,61,110,.22); }
    .tm-media img, .tm-media video {
      width: 100%; height: 168px; object-fit: cover; display: block; background: #d9e2ec;
    }
    .tm-card-body { padding: 16px 16px 18px; flex: 1; display: flex; flex-direction: column; }
    .tm-card-top {
      display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;
      margin-bottom: 8px;
    }
    .tm-badge {
      display: inline-flex; align-items: center; gap: 5px;
      font-size: .68rem; font-weight: 700; letter-spacing: .04em;
      text-transform: uppercase;
      padding: 4px 8px; border-radius: 999px;
      background: #e8f2fb; color: var(--navy);
    }
    .tm-badge.verified {
      background: linear-gradient(135deg, #e8fff0, #d4f5e0);
      color: #0d6b3a;
    }
    .tm-card .msg {
      color: var(--ink); font-size: .94rem; line-height: 1.5;
      flex: 1; margin: 6px 0 12px;
    }
    .tm-card .who { font-weight: 700; color: var(--navy); font-size: .95rem; }
    .tm-card .where { color: var(--muted); font-size: .84rem; margin-top: 2px; }

    /* Form */
    .tm-form-card {
      background: var(--card);
      border-radius: 22px;
      box-shadow: var(--shadow);
      padding: 24px 20px 28px;
      border: 1px solid rgba(255,255,255,.5);
    }
    .tm-form-card h2 { color: var(--navy); margin-bottom: 6px; }
    .tm-form-card .lead {
      color: var(--muted); font-size: .95rem; margin-bottom: 18px; line-height: 1.5;
    }
    .tm-form {
      display: grid; gap: 14px;
    }
    @media (min-width: 700px) {
      .tm-form-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    }
    .tm-field label {
      display: block; font-size: .82rem; font-weight: 600;
      color: var(--navy-2); margin-bottom: 6px;
    }
    .tm-field input, .tm-field select, .tm-field textarea {
      width: 100%;
      border: 1px solid var(--line);
      border-radius: 12px;
      padding: 12px 14px;
      font: inherit; color: var(--ink);
      background: #fff;
      transition: border-color .2s, box-shadow .2s;
    }
    .tm-field input:focus, .tm-field select:focus, .tm-field textarea:focus {
      outline: none;
      border-color: var(--navy);
      box-shadow: 0 0 0 3px rgba(11,61,110,.12);
    }
    .tm-field textarea { min-height: 110px; resize: vertical; }
    .tm-stars-pick {
      display: flex; gap: 6px; flex-wrap: wrap;
    }
    .tm-stars-pick button {
      width: 42px; height: 42px; border-radius: 12px;
      border: 1px solid var(--line); background: #fff;
      font-size: 1.15rem; color: #c9b48a; cursor: pointer;
      transition: transform .15s, background .15s, color .15s;
    }
    .tm-stars-pick button.is-on, .tm-stars-pick button:hover {
      color: var(--gold); background: #fff8e6; border-color: #f0d48a;
      transform: translateY(-1px);
    }
    .tm-file {
      border: 1.5px dashed rgba(11,61,110,.28);
      border-radius: 14px;
      padding: 16px;
      text-align: center;
      background: #f8fafc;
      cursor: pointer;
      transition: border-color .2s, background .2s;
    }
    .tm-file:hover { border-color: var(--navy); background: #eef5fb; }
    .tm-file input { display: none; }
    .tm-file strong { display: block; color: var(--navy); margin-bottom: 4px; }
    .tm-file span { font-size: .82rem; color: var(--muted); }
    .tm-submit {
      display: inline-flex; align-items: center; justify-content: center; gap: 8px;
      background: linear-gradient(135deg, var(--red), #c4181e);
      color: #fff; border: none; border-radius: 14px;
      padding: 14px 22px; font: inherit; font-weight: 700;
      cursor: pointer; width: 100%;
      box-shadow: 0 12px 28px rgba(230,30,37,.28);
      transition: transform .2s, box-shadow .2s;
    }
    .tm-submit:hover { transform: translateY(-2px); box-shadow: 0 16px 32px rgba(230,30,37,.35); }
    .tm-submit:disabled { opacity: .65; cursor: wait; transform: none; }
    .tm-alert {
      padding: 12px 14px; border-radius: 12px; font-size: .92rem; margin-bottom: 12px;
      display: none;
    }
    .tm-alert.is-on { display: block; }
    .tm-alert.ok { background: #e8f8ef; color: #0d6b3a; border: 1px solid #b8e6c8; }
    .tm-alert.err { background: #fdebec; color: #9b1c1f; border: 1px solid #f3c0c2; }

    /* Admin moderation */
    .tm-admin {
      margin-top: 28px;
      background: rgba(0,0,0,.28);
      border: 1px solid rgba(255,255,255,.14);
      border-radius: 18px;
      padding: 18px;
      color: #fff;
    }
    .tm-admin h3 { font-size: 1.05rem; margin-bottom: 12px; color: #ffd76a; }
    .tm-pending {
      background: rgba(255,255,255,.08);
      border-radius: 12px;
      padding: 12px;
      margin-bottom: 10px;
    }
    .tm-pending .actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .tm-pending button {
      border: none; border-radius: 8px; padding: 7px 10px;
      font: inherit; font-size: .8rem; font-weight: 600; cursor: pointer;
    }
    .tm-btn-ok { background: #1f9d55; color: #fff; }
    .tm-btn-feat { background: #d4a017; color: #1a1300; }
    .tm-btn-no { background: #9b1c1f; color: #fff; }

    .tm-empty {
      grid-column: 1 / -1;
      text-align: center; color: rgba(255,255,255,.75);
      padding: 36px 16px; border: 1px dashed rgba(255,255,255,.2);
      border-radius: var(--radius);
    }

    @keyframes tmFadeUp {
      from { opacity: 0; transform: translateY(18px); }
      to { opacity: 1; transform: none; }
    }
    @keyframes tmCardIn {
      from { opacity: 0; transform: translateY(12px) scale(.98); }
      to { opacity: 1; transform: none; }
    }

    @media (max-width: 560px) {
      .tm-stats { grid-template-columns: 1fr; }
      .tm-feat-slide { padding: 22px 18px 56px; }
    }
  </style>
</head>
<body>
  <div class="tm-wrap">
    <header class="tm-hero">
      <div class="tm-eyebrow"><i class="fa-solid fa-heart"></i> Confiance clients</div>
      <h1 class="brand">Paisible Fly <span>– Agency</span></h1>
      <p>Des voyageurs, des familles et des entrepreneurs qui ont confié leur projet à notre équipe. Découvrez leurs retours — et partagez le vôtre.</p>
    </header>

    <div class="tm-stats" aria-label="Indicateurs de satisfaction">
      <div class="tm-stat">
        <strong><?= pf_h(number_format($stats['avg'], 1)) ?>/5</strong>
        <span>Note moyenne</span>
      </div>
      <div class="tm-stat">
        <strong><?= (int) $stats['count'] ?>+</strong>
        <span>Clients satisfaits</span>
      </div>
      <div class="tm-stat">
        <strong><?= (int) $stats['recommend'] ?>%</strong>
        <span>Taux de recommandation</span>
      </div>
    </div>

    <?php if ($featured !== []): ?>
    <section class="tm-section" aria-label="Témoignages mis en avant">
      <h2><i class="fa-solid fa-star"></i> Coup de cœur</h2>
      <div class="tm-featured" id="tm-featured">
        <div class="tm-feat-track" id="tm-feat-track">
          <?php foreach ($featured as $f): ?>
            <article class="tm-feat-slide">
              <div>
                <div class="tm-stars" aria-label="<?= (int) $f['note'] ?> sur 5"><?= pf_stars((int) $f['note']) ?></div>
                <blockquote class="tm-feat-quote">« <?= pf_h($f['message']) ?> »</blockquote>
                <div class="tm-feat-meta">
                  <div class="name"><?= pf_h($f['nom']) ?>
                    <?php if (!empty($f['verified'])): ?>
                      <span class="tm-badge verified" style="margin-left:6px;vertical-align:middle"><i class="fa-solid fa-certificate"></i> Vérifié</span>
                    <?php endif; ?>
                  </div>
                  <div class="dest"><?= pf_h($f['destination']) ?> · <?= pf_h(PfTemoignages::categoryLabel((string) $f['categorie'])) ?></div>
                </div>
              </div>
              <div class="tm-feat-media">
                <?php
                $mh = pf_media_html($f);
                echo $mh !== '' ? $mh : '<div class="tm-placeholder"><i class="fa-solid fa-plane"></i></div>';
                ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
        <div class="tm-feat-dots" id="tm-feat-dots"></div>
        <div class="tm-feat-nav">
          <button type="button" id="tm-feat-prev" aria-label="Précédent"><i class="fa-solid fa-chevron-left"></i></button>
          <button type="button" id="tm-feat-next" aria-label="Suivant"><i class="fa-solid fa-chevron-right"></i></button>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <section class="tm-section" aria-label="Tous les témoignages">
      <h2><i class="fa-solid fa-comments"></i> Tous les avis</h2>
      <div class="tm-filters" id="tm-filters" role="tablist">
        <button type="button" class="tm-filter is-on" data-cat="tous">Tous</button>
        <?php foreach ($categories as $key => $label): ?>
          <button type="button" class="tm-filter" data-cat="<?= pf_h($key) ?>"><?= pf_h($label) ?></button>
        <?php endforeach; ?>
      </div>
      <div class="tm-grid" id="tm-grid">
        <?php if ($items === []): ?>
          <div class="tm-empty">Aucun témoignage publié pour le moment.</div>
        <?php else: ?>
          <?php foreach ($items as $i => $row): ?>
            <article class="tm-card" data-cat="<?= pf_h($row['categorie']) ?>" style="animation-delay:<?= min(.4, $i * .04) ?>s">
              <?= pf_media_html($row) ?>
              <div class="tm-card-body">
                <div class="tm-card-top">
                  <div class="tm-stars"><?= pf_stars((int) $row['note']) ?></div>
                  <?php if (!empty($row['verified'])): ?>
                    <span class="tm-badge verified"><i class="fa-solid fa-certificate"></i> Client vérifié</span>
                  <?php else: ?>
                    <span class="tm-badge"><?= pf_h(PfTemoignages::categoryLabel((string) $row['categorie'])) ?></span>
                  <?php endif; ?>
                </div>
                <p class="msg"><?= pf_h($row['message']) ?></p>
                <div class="who"><?= pf_h($row['nom']) ?></div>
                <div class="where"><?= pf_h($row['destination']) ?></div>
              </div>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>

    <section class="tm-section" id="laisser-avis" aria-label="Laisser un avis">
      <div class="tm-form-card">
        <h2><i class="fa-solid fa-pen-to-square" style="color:var(--red)"></i> Partagez votre expérience</h2>
        <p class="lead">Votre avis aide d’autres voyageurs. Après envoi, notre équipe modère rapidement avant publication.</p>
        <div class="tm-alert" id="tm-alert" role="status"></div>
        <form class="tm-form" id="tm-form" enctype="multipart/form-data" action="<?= pf_h($formAction) ?>" method="post">
          <?php if ($pfInIframe): ?>
            <input type="hidden" name="from_iframe" value="1">
          <?php endif; ?>
          <div class="tm-form-row-2">
            <div class="tm-field">
              <label for="tm-nom">Nom complet *</label>
              <input type="text" id="tm-nom" name="nom" required maxlength="120" autocomplete="name" placeholder="Ex. Marie Kabongo">
            </div>
            <div class="tm-field">
              <label for="tm-dest">Destination du voyage *</label>
              <input type="text" id="tm-dest" name="destination" required maxlength="160" placeholder="Ex. Paris, France">
            </div>
          </div>
          <div class="tm-form-row-2">
            <div class="tm-field">
              <label>Note *</label>
              <div class="tm-stars-pick" id="tm-stars-pick" role="group" aria-label="Note sur 5">
                <?php for ($s = 1; $s <= 5; $s++): ?>
                  <button type="button" data-note="<?= $s ?>" aria-label="<?= $s ?> étoile<?= $s > 1 ? 's' : '' ?>">★</button>
                <?php endfor; ?>
              </div>
              <input type="hidden" name="note" id="tm-note" value="5">
            </div>
            <div class="tm-field">
              <label for="tm-cat">Type de voyage *</label>
              <select id="tm-cat" name="categorie" required>
                <?php foreach ($categories as $key => $label): ?>
                  <option value="<?= pf_h($key) ?>"><?= pf_h($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="tm-field">
            <label for="tm-msg">Votre témoignage *</label>
            <textarea id="tm-msg" name="message" required minlength="20" maxlength="2000" placeholder="Racontez votre expérience avec Paisible Fly…"></textarea>
          </div>
          <div class="tm-field">
            <label>Photo ou courte vidéo (optionnel)</label>
            <label class="tm-file" for="tm-media">
              <input type="file" id="tm-media" name="media" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime">
              <strong><i class="fa-solid fa-cloud-arrow-up"></i> Choisir un fichier</strong>
              <span id="tm-media-label">JPG, PNG, WEBP · max 5 Mo · ou MP4/WEBM · max 40 Mo</span>
            </label>
          </div>
          <button type="submit" class="tm-submit" id="tm-submit">
            <i class="fa-solid fa-paper-plane"></i> Envoyer mon avis
          </button>
        </form>
      </div>
    </section>

    <?php if ($isAdmin): ?>
    <section class="tm-admin" aria-label="Modération">
      <h3><i class="fa-solid fa-shield-halved"></i> Modération (admin) — <?= count($pending) ?> en attente</h3>
      <?php if ($pending === []): ?>
        <p style="opacity:.8;font-size:.92rem">Aucun avis en attente.</p>
      <?php else: ?>
        <?php foreach ($pending as $p): ?>
          <div class="tm-pending" data-id="<?= (int) $p['id'] ?>">
            <strong><?= pf_h($p['nom']) ?></strong>
            — <?= pf_stars((int) $p['note']) ?> · <?= pf_h($p['destination']) ?>
            <div style="opacity:.85;margin-top:4px;font-size:.9rem"><?= pf_h($p['message']) ?></div>
            <div class="actions">
              <button type="button" class="tm-btn-ok" data-act="approve">Approuver</button>
              <button type="button" class="tm-btn-feat" data-act="feature">Approuver + à la une</button>
              <button type="button" class="tm-btn-ok" data-act="verify">Approuver + vérifié</button>
              <button type="button" class="tm-btn-no" data-act="reject">Rejeter</button>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <script>
  (function () {
    function postHeight() {
      try {
        var h = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
        window.parent.postMessage({ type: 'pf-iframe-height', height: h }, '*');
      } catch (e) {}
    }
    postHeight();
    window.addEventListener('load', postHeight);
    setInterval(postHeight, 1200);

    /* Featured carousel */
    var track = document.getElementById('tm-feat-track');
    var slides = track ? track.children.length : 0;
    var idx = 0;
    var dots = document.getElementById('tm-feat-dots');
    function go(n) {
      if (!track || slides < 1) return;
      idx = (n + slides) % slides;
      track.style.transform = 'translateX(' + (-idx * 100) + '%)';
      if (dots) {
        Array.prototype.forEach.call(dots.children, function (d, i) {
          d.classList.toggle('is-on', i === idx);
        });
      }
    }
    if (dots && slides) {
      for (var i = 0; i < slides; i++) {
        var b = document.createElement('button');
        b.type = 'button';
        b.setAttribute('aria-label', 'Slide ' + (i + 1));
        if (i === 0) b.classList.add('is-on');
        (function (j) { b.addEventListener('click', function () { go(j); }); })(i);
        dots.appendChild(b);
      }
    }
    var prev = document.getElementById('tm-feat-prev');
    var next = document.getElementById('tm-feat-next');
    if (prev) prev.addEventListener('click', function () { go(idx - 1); });
    if (next) next.addEventListener('click', function () { go(idx + 1); });
    if (slides > 1) setInterval(function () { go(idx + 1); }, 6500);

    /* Filters */
    var filters = document.getElementById('tm-filters');
    var grid = document.getElementById('tm-grid');
    if (filters && grid) {
      filters.addEventListener('click', function (e) {
        var btn = e.target.closest('.tm-filter');
        if (!btn) return;
        Array.prototype.forEach.call(filters.querySelectorAll('.tm-filter'), function (el) {
          el.classList.toggle('is-on', el === btn);
        });
        var cat = btn.getAttribute('data-cat') || 'tous';
        var cards = grid.querySelectorAll('.tm-card');
        var shown = 0;
        Array.prototype.forEach.call(cards, function (card) {
          var ok = cat === 'tous' || card.getAttribute('data-cat') === cat;
          card.style.display = ok ? '' : 'none';
          if (ok) shown++;
        });
        var empty = grid.querySelector('.tm-empty-filter');
        if (shown === 0) {
          if (!empty) {
            empty = document.createElement('div');
            empty.className = 'tm-empty tm-empty-filter';
            empty.textContent = 'Aucun témoignage dans cette catégorie.';
            grid.appendChild(empty);
          }
        } else if (empty) {
          empty.remove();
        }
        postHeight();
      });
    }

    /* Stars picker */
    var pick = document.getElementById('tm-stars-pick');
    var noteInput = document.getElementById('tm-note');
    function setNote(n) {
      if (!pick || !noteInput) return;
      noteInput.value = String(n);
      Array.prototype.forEach.call(pick.querySelectorAll('button'), function (btn) {
        btn.classList.toggle('is-on', parseInt(btn.getAttribute('data-note'), 10) <= n);
      });
    }
    if (pick) {
      setNote(5);
      pick.addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-note]');
        if (!btn) return;
        setNote(parseInt(btn.getAttribute('data-note'), 10));
      });
    }

    var mediaInput = document.getElementById('tm-media');
    var mediaLabel = document.getElementById('tm-media-label');
    if (mediaInput && mediaLabel) {
      mediaInput.addEventListener('change', function () {
        var f = mediaInput.files && mediaInput.files[0];
        mediaLabel.textContent = f ? f.name : 'JPG, PNG, WEBP · max 5 Mo · ou MP4/WEBM · max 40 Mo';
      });
    }

    /* Submit */
    var form = document.getElementById('tm-form');
    var alertEl = document.getElementById('tm-alert');
    var submitBtn = document.getElementById('tm-submit');
    function showAlert(ok, msg) {
      if (!alertEl) return;
      alertEl.className = 'tm-alert is-on ' + (ok ? 'ok' : 'err');
      alertEl.textContent = msg;
      postHeight();
    }
    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (submitBtn) submitBtn.disabled = true;
        var fd = new FormData(form);
        fd.append('ajax', 'submit');
        fetch('/temoignages.php?from=iframe&ajax=submit', {
          method: 'POST',
          body: fd,
          credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (data) {
          if (data && data.ok) {
            showAlert(true, data.message || 'Merci ! Votre avis est en cours de modération.');
            form.reset();
            setNote(5);
            if (mediaLabel) mediaLabel.textContent = 'JPG, PNG, WEBP · max 5 Mo · ou MP4/WEBM · max 40 Mo';
          } else {
            showAlert(false, (data && data.message) || 'Envoi impossible.');
          }
        }).catch(function () {
          showAlert(false, 'Erreur réseau. Réessayez.');
        }).finally(function () {
          if (submitBtn) submitBtn.disabled = false;
          postHeight();
        });
      });
    }

    /* Admin moderate */
    document.querySelectorAll('.tm-pending .actions').forEach(function (box) {
      box.addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-act]');
        if (!btn) return;
        var row = btn.closest('.tm-pending');
        var id = row && row.getAttribute('data-id');
        if (!id) return;
        var act = btn.getAttribute('data-act');
        var fd = new FormData();
        fd.append('ajax', 'moderate');
        fd.append('id', id);
        if (act === 'reject') {
          fd.append('status', 'rejected');
        } else {
          fd.append('status', 'approved');
          if (act === 'feature') fd.append('featured', '1');
          if (act === 'verify') fd.append('verified', '1');
          if (act === 'feature') fd.append('verified', '1');
        }
        fetch('/temoignages.php?from=iframe&ajax=moderate', {
          method: 'POST',
          body: fd,
          credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (data) {
          if (data && data.ok) {
            row.remove();
            postHeight();
          } else {
            alert((data && data.message) || 'Échec');
          }
        }).catch(function () { alert('Erreur réseau'); });
      });
    });
  })();
  </script>
</body>
</html>
