<?php
declare(strict_types=1);
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' || isset($_GET['pdf'])) {
    $pfTombola = __DIR__ . '/includes/PfTombola.php';
    if (is_file($pfTombola)) {
        require_once $pfTombola;
    }
    if (isset($_GET['pdf'])) {
        if (class_exists('PfTombola', false)) {
            PfTombola::sendPdf((string) $_GET['pdf'], (string) ($_GET['t'] ?? ''));
        }
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Reçu introuvable.');
    }
    if (class_exists('PfTombola', false)) {
        PfTombola::handlePost();
    }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Service indisponible.']);
    exit;
}
if (is_file(__DIR__ . '/includes/PfTombola.php')) {
    require_once __DIR__ . '/includes/PfTombola.php';
    if (class_exists('PfTombola', false)) {
        PfTombola::tick();
    }
}
$pfDials = array();
$dialLib = __DIR__ . '/includes/PfDialCodes.php';
if (is_file($dialLib)) {
    require_once $dialLib;
    if (class_exists('PfDialCodes', false)) {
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
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Tombola Visa — 2ème édition</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <?php
  if (is_file(__DIR__ . '/includes/pf-loader.php')) {
      require_once __DIR__ . '/includes/pf-loader.php';
      echo '<style>' . pf_loader_css() . '#pf-load{display:none!important}#pf-load.is-on{display:flex!important}</style>';
  }
  ?>
  <style>
    :root {
      --ink: #1c2434;
      --muted: #64748b;
      --line: #e6ebf2;
      --card: #ffffff;
      --bg: #eef2f7;
      --navy: #1a1f71;
      --gold: #f5b400;
      --green: #3dce4a;
      --green-deep: #22a334;
      --danger: #e11d48;
      --soft: #f7f9fc;
    }
    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; }
    body {
      margin: 0;
      min-height: 100vh;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      color: var(--ink);
      background: #0e1630;
    }
    html:has(body.is-work-embed) {
      height: 100%;
      overflow: hidden;
      background: #0e1630;
    }
    body.is-work-embed {
      height: 100%;
      overflow: auto;
      -webkit-overflow-scrolling: touch;
      background: #0e1630;
      overscroll-behavior: none;
    }
    body.is-work-embed .bg-video {
      display: block !important;
      visibility: visible !important;
      opacity: 1 !important;
      z-index: 0 !important;
      background: #0e1630;
      -webkit-transform: translateZ(0);
      transform: translateZ(0);
    }
    body.is-work-embed .bg-veil {
      display: block !important;
      visibility: visible !important;
      opacity: 1 !important;
      z-index: 1 !important;
      background: linear-gradient(180deg, rgba(238,242,247,.62), rgba(238,242,247,.74)) !important;
      -webkit-transform: translate3d(0, 0, 0);
      transform: translate3d(0, 0, 0);
    }
    body.is-work-embed .page {
      z-index: 2;
      -webkit-transform: none;
      transform: none;
    }
    @media (max-width: 900px) {
      body.is-work-embed .page {
        padding-bottom: calc(28px + env(safe-area-inset-bottom));
      }
    }
    .bg-video {
      position: fixed;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      z-index: 0;
      pointer-events: none;
      background: #0e1630;
    }
    .bg-veil {
      position: fixed;
      inset: 0;
      z-index: 1;
      pointer-events: none;
      background: linear-gradient(180deg, rgba(238,242,247,.62), rgba(238,242,247,.74));
      -webkit-transform: translate3d(0, 0, 0);
      transform: translate3d(0, 0, 0);
    }
    .page {
      position: relative;
      z-index: 2;
      width: min(760px, calc(100% - 28px));
      margin: 0 auto;
      padding: 42px 0 64px;
    }
    .intro { text-align: center; margin-bottom: 28px; animation: rise .55s ease both; }
    .badge {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      background: linear-gradient(180deg, #ffe38a, var(--gold));
      color: var(--navy);
      font-weight: 800;
      font-size: .78rem;
      letter-spacing: .04em;
      text-transform: uppercase;
      padding: 6px 14px;
      border-radius: 999px;
      box-shadow: 0 8px 22px rgba(245,180,0,.35);
    }
    .intro h1 {
      margin: 14px 0 6px;
      font-size: clamp(1.7rem, 3vw, 2.35rem);
      letter-spacing: -.03em;
      color: #161b33;
    }
    .intro p { margin: 0; color: var(--muted); font-size: 1.02rem; }
    .hero-row {
      margin-top: 22px;
      display: flex;
      align-items: flex-end;
      justify-content: center;
      gap: 28px;
    }
    .id-col { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 12px; }
    .flag-row { display: flex; gap: 5px; align-items: flex-end; }
    .flag-row span {
      flex: 1 1 0;
      min-width: 0;
      background: none;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: flex-end;
      gap: 5px;
      animation: flagIn .7s cubic-bezier(.2,.8,.2,1) both;
    }
    .flag-row span:nth-child(1) { animation-delay: .04s; }
    .flag-row span:nth-child(2) { animation-delay: .1s; }
    .flag-row span:nth-child(3) { animation-delay: .16s; }
    .flag-row span:nth-child(4) { animation-delay: .22s; }
    .flag-row span:nth-child(5) { animation-delay: .28s; }
    .flag-row span:nth-child(6) { animation-delay: .34s; }
    .flag-row span:nth-child(7) { animation-delay: .4s; }
    .flag-row span:nth-child(8) { animation-delay: .46s; }
    .flag-row span:nth-child(9) { animation-delay: .52s; }
    .flag-row span:nth-child(10) { animation-delay: .58s; }
    .flag-row b {
      display: flex;
      align-items: flex-end;
      justify-content: center;
      min-height: 2.1em;
      font-size: .62rem;
      font-weight: 800;
      line-height: 1.05;
      letter-spacing: -.02em;
      text-align: center;
      color: #12182b;
      text-shadow: 0 1px 0 rgba(255,255,255,.7);
    }
    .flag-row img {
      width: 100%;
      height: 30px;
      object-fit: cover;
      border-radius: 5px;
      display: block;
      box-shadow: 0 8px 16px rgba(15,23,42,.22);
      animation: flagFloat 3.4s ease-in-out infinite;
    }
    .flag-row span:nth-child(odd) img { animation-delay: .4s; }
    .flag-row span:hover { transform: translateY(-4px); }
    .flag-row span:hover img { box-shadow: 0 12px 22px rgba(15,23,42,.28); }
    @keyframes flagIn {
      from { opacity: 0; transform: translateY(10px) scale(.86); }
      to { opacity: 1; transform: none; }
    }
    @keyframes flagFloat {
      0%, 100% { transform: translateY(0); }
      50% { transform: translateY(-3px); }
    }
    .id-pill {
      margin: 0;
      width: 100%;
      flex: 1;
      background: linear-gradient(180deg, #ffffff, #f4f7ff);
      border: 1px solid #dbe3f5;
      border-radius: 18px;
      padding: 16px 18px 14px;
      box-shadow: 0 16px 40px rgba(26,31,113,.08), 0 0 0 6px rgba(245,180,0,.12);
      animation: glow 2.8s ease-in-out infinite;
    }
    .id-pill span { display: block; font-size: .75rem; font-weight: 700; color: var(--muted); letter-spacing: .08em; text-transform: uppercase; }
    .id-pill strong {
      display: block;
      margin-top: 4px;
      font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
      font-size: 1.55rem;
      letter-spacing: .08em;
      color: var(--navy);
    }
    .photo-box {
      width: 148px;
      height: 158px;
      flex: 0 0 148px;
      border: 2px solid #111;
      background: #fff;
      display: grid;
      place-items: center;
      position: relative;
      overflow: hidden;
      cursor: pointer;
      color: #111;
      font-weight: 800;
      letter-spacing: .14em;
    }
    .photo-box input { display: none; }
    .photo-box img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .photo-box.is-locked { pointer-events: none; opacity: .55; }
    .photo-box.mini { width: 92px; height: 108px; flex: 0 0 92px; font-size: .72rem; letter-spacing: .08em; }
    .photo-line { display: flex; align-items: center; gap: 14px; margin-bottom: 14px; }
    .photo-line p { margin: 0; font-size: .92rem; font-weight: 650; color: #243044; line-height: 1.4; }
    .kid {
      border: 1px solid var(--line);
      border-radius: 14px;
      padding: 14px 14px 2px;
      margin-bottom: 14px;
      background: #fbfcfe;
    }
    .kid-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 8px; }
    .kid-top strong { font-size: .95rem; color: #161b33; }
    .btn-quiet {
      border: 0; background: transparent; color: #64748b; font: inherit;
      font-size: .82rem; font-weight: 700; cursor: pointer; padding: 4px 0;
    }
    .btn-quiet:hover { color: var(--danger); }
    .btn-add {
      border: 1.5px solid #d7dee8; background: #fff; color: var(--navy);
      border-radius: 999px; padding: 8px 14px; font: inherit; font-weight: 800; cursor: pointer;
    }
    .btn-add:hover { border-color: #7aa2ff; }
    .btn-add[hidden] { display: none; }
    .age-note {
      display: none; margin: -4px 0 12px; padding: 10px 12px; border-radius: 10px;
      background: #fff1f2; border: 1px solid #fecdd3; color: #9f1239;
      font-size: .82rem; font-weight: 700; line-height: 1.45;
    }
    .age-note.is-on { display: block; }
    input:disabled, select:disabled { background: #f1f5f9; color: #94a3b8; }
    .card {
      background: var(--card);
      border-radius: 18px;
      box-shadow: 0 18px 40px rgba(22, 34, 58, .08);
      margin-top: 18px;
      overflow: hidden;
      border: 1px solid rgba(255,255,255,.8);
      animation: rise .6s ease both;
    }
    .card:nth-of-type(2) { animation-delay: .08s; }
    .card:nth-of-type(3) { animation-delay: .14s; }
    .card:nth-of-type(4) { animation-delay: .2s; }
    .card-body { padding: 26px 28px 8px; }
    .card-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 18px;
    }
    .card-head h2 { margin: 0; font-size: 1.35rem; letter-spacing: -.02em; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    .split-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; align-items: start; }
    .split-2 .card-head { margin-bottom: 12px; }
    .split-2 .panel { margin-top: 10px; }
    .field { margin-bottom: 14px; }
    .field.full { grid-column: 1 / -1; }
    label { display: block; margin-bottom: 7px; font-size: .92rem; font-weight: 650; color: #243044; }
    input, select {
      width: 100%;
      height: 48px;
      padding: 0 14px;
      border: 1.5px solid #d7dee8;
      border-radius: 10px;
      background: #fff;
      color: var(--ink);
      font: inherit;
      font-size: 1rem;
      transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
    }
    textarea { min-height: 48px; }
    input:focus, select:focus {
      outline: none;
      border-color: #7aa2ff;
      box-shadow: 0 0 0 4px rgba(79, 124, 255, .18);
    }
    input[type="file"].file-pick { height: auto; padding: 8px 0; border: 0; border-radius: 0; background: transparent; box-shadow: none; }
    input[type="file"].file-pick.is-bad { outline: 2px solid var(--danger); border-radius: 8px; }
    .hint { min-height: 0; margin: -6px 0 10px; color: var(--danger); font-size: .78rem; font-weight: 700; }
    input.is-bad, select.is-bad, .tv-dial-btn.is-bad { border-color: var(--danger); }
    .tv-tel { display: flex; gap: 8px; align-items: stretch; }
    .tv-dial { position: relative; flex: 0 0 auto; }
    .tv-dial-btn { height: 48px; min-width: 0; padding: 0 8px; border-radius: 12px; border: 1.5px solid var(--line); background: #fff; display: flex; align-items: center; gap: 6px; font-family: inherit; font-size: 14px; font-weight: 500; line-height: 1; letter-spacing: 0; color: var(--navy); cursor: pointer; }
    #tv-dial-code { font-size: 14px; font-weight: 500; line-height: 1; letter-spacing: 0; }
    .tv-dial-btn img { width: 16px; height: 11px; object-fit: cover; border-radius: 2px; display: block; }
    .tv-dial-pop { position: fixed; z-index: 120; width: min(320px, calc(100vw - 24px)); background: #fff; border: 1px solid var(--line); border-radius: 14px; box-shadow: 0 16px 40px rgba(8,16,48,.18); padding: 8px; }
    .tv-dial-pop[hidden] { display: none !important; }
    .tv-dial-pop input { width: 100%; height: 42px; margin: 0 0 8px; border-radius: 10px; }
    .tv-dial-list { max-height: 240px; overflow: auto; }
    .tv-dial-item { width: 100%; display: flex; align-items: center; gap: 8px; padding: 8px 10px; border: 0; background: transparent; font: inherit; font-weight: 700; color: var(--navy); cursor: pointer; border-radius: 10px; text-align: left; }
    .tv-dial-item:hover, .tv-dial-item.is-on { background: #f1f5ff; }
    .tv-dial-item img { width: 22px; height: 15px; object-fit: cover; border-radius: 2px; }
    .tv-dial-item b { font-weight: 750; }
    .tv-dial-item span { margin-left: auto; color: var(--muted); font-weight: 800; }
    .tv-tel input#tel { flex: 1; min-width: 0; width: auto; }
    .tel-note { margin: 6px 0 0; color: var(--muted); font-size: .78rem; font-weight: 650; line-height: 1.4; }
    .tel-note.is-bad { color: var(--danger); }
    .panel {
      display: none;
      margin-bottom: 14px;
      padding: 14px;
      border-radius: 12px;
      background: var(--soft);
      border: 1px solid var(--line);
    }
    .panel.is-on { display: block; animation: rise .28s ease; }
    .panel p { margin: 8px 0 0; color: #334155; font-size: .9rem; line-height: 1.45; }
    .panel strong { color: var(--navy); }
    .foot {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 14px 18px;
      background: #f4f6f8;
      border-top: 1px solid #e8edf3;
    }
    .btn {
      border: 0;
      cursor: pointer;
      font: inherit;
      font-weight: 800;
      border-radius: 999px;
      padding: 11px 22px;
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }
    .btn:disabled { opacity: .45; cursor: default; transform: none; }
    .submit-bar { display: block; margin-top: 18px; }
    .btn.next {
      position: relative;
      overflow: hidden;
      width: 100%;
      margin: 0;
      justify-content: center;
      background: #3ad63a;
      color: #111;
      border-radius: 12px;
      padding: 16px 18px;
      font-size: 1.15rem;
      font-weight: 900;
      letter-spacing: .06em;
      text-transform: uppercase;
      box-shadow: 0 10px 22px rgba(58,214,58,.28);
      animation: btnPulse 2.2s ease-in-out infinite;
    }
    .btn.next::after {
      content: "";
      position: absolute;
      inset: 0;
      background: linear-gradient(110deg, transparent 28%, rgba(255,255,255,.55) 50%, transparent 72%);
      transform: translateX(-130%);
      animation: btnShine 2.6s ease-in-out infinite;
      pointer-events: none;
    }
    .btn.next:hover { transform: translateY(-1px); background: #32c432; color: #111; }
    @keyframes btnPulse {
      0%, 100% { box-shadow: 0 8px 18px rgba(58,214,58,.22); }
      50% { box-shadow: 0 14px 30px rgba(58,214,58,.48); }
    }
    @keyframes btnShine {
      0% { transform: translateX(-130%); }
      60%, 100% { transform: translateX(130%); }
    }
    .card.is-off { display: none !important; }
    #pf-choice {
      position: fixed; inset: 0; z-index: 80;
      display: grid; place-items: center; padding: 20px;
      background: rgba(6, 10, 24, .72);
      backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
    }
    #pf-choice.is-out { animation: choiceOut .45s ease forwards; pointer-events: none; }
    #pf-choice[hidden] { display: none !important; }
    .choice-card {
      width: min(460px, 100%);
      background: linear-gradient(180deg, #171e3b, #0c1228);
      color: #f8fafc;
      border-radius: 24px;
      border: 1px solid rgba(245, 180, 0, .5);
      box-shadow: 0 30px 80px rgba(0,0,0,.48), 0 0 42px rgba(245,180,0,.16);
      padding: 32px 26px 26px;
      text-align: center;
      animation: choiceIn .55s cubic-bezier(.2,.8,.2,1) both;
    }
    .choice-card h2 { margin: 0 0 18px; font-size: 1.35rem; line-height: 1.35; letter-spacing: -.02em; }
    .choice-card select {
      background: #0e1630; color: #fff; border-color: rgba(245,180,0,.5); height: 52px;
    }
    .choice-go {
      display: none; width: 100%; margin-top: 16px; justify-content: center;
      border: 0; border-radius: 12px; padding: 14px 16px; cursor: pointer;
      font: inherit; font-weight: 900; letter-spacing: .04em; text-transform: uppercase;
      color: #111; background: #3ad63a;
    }
    .choice-go.is-on { display: inline-flex; animation: rise .35s ease; }
    .choice-load { display: none; margin-top: 8px; }
    .choice-load.is-on { display: block; animation: rise .35s ease; }
    .choice-spin {
      width: 46px; height: 46px; margin: 8px auto 14px; border-radius: 50%;
      border: 3px solid rgba(255,255,255,.18); border-top-color: #f5b400;
      animation: spin .8s linear infinite;
    }
    .choice-load p { margin: 0 0 12px; color: #e2e8f0; font-weight: 700; }
    .choice-bar { height: 6px; border-radius: 999px; background: rgba(255,255,255,.12); overflow: hidden; }
    .choice-bar i { display: block; height: 100%; width: 0; background: linear-gradient(90deg, #f5b400, #3ad63a); }
    .choice-bar i.run { animation: loadBar 5s linear forwards; }
    .mode-edit {
      display: none; margin-top: 12px; border: 0; background: transparent; color: #1a1f71;
      font: inherit; font-weight: 800; cursor: pointer; text-decoration: underline;
    }
    .mode-edit.is-on { display: inline-block; }
    @keyframes choiceIn {
      from { opacity: 0; transform: translateY(22px) scale(.94); }
      to { opacity: 1; transform: none; }
    }
    @keyframes choiceOut { to { opacity: 0; } }
    @keyframes spin { to { transform: rotate(360deg); } }
    @keyframes loadBar { to { width: 100%; } }
    #modal {
      position: fixed;
      inset: 0;
      display: none;
      place-items: center;
      padding: 20px;
      background: rgba(10, 16, 32, .72);
      z-index: 40;
    }
    #modal.is-on { display: grid; }
    .intro[hidden], #visaForm[hidden], #merciTv[hidden] { display: none !important; }
    #merciTv { animation: rise .45s ease both; }
    .merci-card {
      background: #fff;
      border-radius: 22px;
      padding: 36px 28px 28px;
      text-align: center;
      box-shadow: 0 24px 60px rgba(15, 23, 42, .16);
    }
    .merci-card i { font-size: 3rem; color: #22a334; }
    .merci-card h2 { margin: 10px 0 8px; color: #161b33; }
    .merci-card p { margin: 0 0 12px; color: #475569; line-height: 1.55; }
    .merci-code {
      margin: 14px auto 16px;
      padding: 14px 16px;
      border-radius: 16px;
      background: linear-gradient(145deg, #fffbeb, #fef3c7);
      border: 1px solid #f5b400;
    }
    .merci-code span { display: block; font-size: .75rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #92400e; }
    .merci-code strong { display: block; margin-top: 4px; font-size: 1.6rem; letter-spacing: .06em; color: #1a1f71; }
    .merci-actions { display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; margin-top: 8px; }
    .merci-actions button, .merci-actions a {
      display: inline-flex; align-items: center; justify-content: center;
      min-height: 48px; padding: 12px 18px; border-radius: 999px; font-weight: 800;
      text-decoration: none; border: 0; cursor: pointer; font: inherit;
    }
    .merci-actions button { background: #eef2f7; color: #1a1f71; }
    .merci-actions a { background: linear-gradient(180deg, #3dce4a, #22a334); color: #fff; }
    .modal-card {
      width: min(480px, 100%);
      background: #fff;
      border-radius: 22px;
      padding: 34px 28px 26px;
      text-align: center;
      box-shadow: 0 30px 80px rgba(0,0,0,.28);
      animation: rise .35s ease;
    }
    .modal-card i.fa-check-circle { font-size: 3.4rem; color: #22c55e; filter: drop-shadow(0 8px 16px rgba(34,197,94,.35)); }
    .modal-card h2 { margin: 10px 0 8px; }
    .modal-card p { color: #475569; line-height: 1.5; }
    .actions { display: flex; flex-direction: column; gap: 10px; margin-top: 18px; }
    .actions a, .actions button {
      border: 0;
      border-radius: 12px;
      padding: 14px 16px;
      font: inherit;
      font-weight: 800;
      cursor: pointer;
      text-decoration: none;
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 8px;
      color: #fff;
    }
    .wa { background: #25D366; }
    .again { background: #2563eb; }
    .print { background: #1e293b; }
    @keyframes rise {
      from { opacity: 0; transform: translateY(12px); }
      to { opacity: 1; transform: none; }
    }
    @keyframes glow {
      0%, 100% { box-shadow: 0 16px 40px rgba(26,31,113,.08), 0 0 0 6px rgba(245,180,0,.12); }
      50% { box-shadow: 0 16px 40px rgba(26,31,113,.12), 0 0 0 8px rgba(245,180,0,.28); }
    }
    @media (max-width: 700px) {
      .page {
        width: min(100% - 20px, 760px);
        padding: 16px 0 calc(24px + env(safe-area-inset-bottom, 0px));
      }
      .intro h1 { font-size: 1.5rem; }
      .intro p { font-size: .95rem; line-height: 1.45; }
      .badge { font-size: .72rem; }
      .hero-row { flex-direction: column; align-items: stretch; gap: 16px; margin-top: 16px; }
      .id-col { width: 100%; }
      .flag-row {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 12px 6px;
        align-items: end;
      }
      .flag-row b { font-size: .68rem; min-height: 2.4em; }
      .flag-row img { height: 26px; border-radius: 4px; }
      .id-pill { padding: 14px 12px 12px; }
      .id-pill span { font-size: .68rem; letter-spacing: .05em; }
      .id-pill strong { letter-spacing: .04em; font-size: 1.22rem; }
      .photo-box { width: 128px; height: 146px; flex-basis: 128px; margin: 0 auto; }
      .photo-box.mini { width: 84px; height: 100px; flex-basis: 84px; margin: 0; }
      .photo-line { align-items: flex-start; gap: 12px; }
      .photo-line p { font-size: .86rem; }
      .card { border-radius: 16px; }
      .card-body { padding: 18px 14px 6px; }
      .card-head { gap: 8px; margin-bottom: 14px; }
      .card-head h2 { font-size: 1.12rem; }
      .grid, .split-2 { grid-template-columns: 1fr; gap: 0; }
      .field { margin-bottom: 12px; }
      label { font-size: .9rem; }
      input, select { height: 48px; font-size: 16px; }
      .kid { padding: 12px 10px 2px; }
      .kid-top strong { font-size: .9rem; }
      .btn.next { font-size: 1rem; padding: 15px 12px; letter-spacing: .04em; }
      .choice-card { padding: 22px 16px 18px; border-radius: 18px; }
      .choice-card h2 { font-size: 1.12rem; }
      .choice-card select, .choice-go { font-size: 16px; }
      .modal-card { padding: 24px 16px 18px; }
      .mode-edit { font-size: .9rem; }
      .age-note { font-size: .8rem; }
      .tv-dial-pop { width: min(320px, calc(100vw - 16px)); }
    }
    @media print {
      body { background: #fff; }
      .bg-video, .bg-veil { display: none !important; }
      .submit-bar, #modal, #pf-choice, .badge, .mode-edit { display: none !important; }
      .page { width: 100%; padding: 0; }
      .card { box-shadow: none; border: 1px solid #bbb; break-inside: avoid; }
      .panel { display: block !important; }
      input, select { border-color: #000 !important; }
    }
    body.is-work-embed .pf-share{position:fixed;z-index:90;top:max(12px, env(safe-area-inset-top));right:max(12px, env(safe-area-inset-right));display:flex;flex-direction:column;align-items:flex-end;gap:8px}
    body.is-work-embed .pf-share-btn{width:54px;height:54px;border:0;border-radius:50%;background:linear-gradient(180deg,#ff4d4d,#e10600);color:#fff;display:grid;place-items:center;cursor:pointer;box-shadow:0 10px 22px rgba(225,6,0,.35);animation:pfSharePulse 1.8s ease-in-out infinite}
    body.is-work-embed .pf-share-btn i{font-size:1.15rem}
    body.is-work-embed .pf-share-btn span{position:absolute;top:58px;right:0;font-size:.68rem;font-weight:800;color:#e10600;letter-spacing:.02em}
    body.is-work-embed .pf-share-menu{min-width:196px;margin-top:18px;padding:8px;border:0;border-radius:16px;background:#fff;box-shadow:0 18px 40px rgba(15,23,42,.18);display:flex;flex-direction:column;gap:4px;transform-origin:top right;animation:pfShareIn .28s cubic-bezier(.2,.8,.2,1)}
    body.is-work-embed .pf-share-menu[hidden]{display:none}
    body.is-work-embed .pf-share-menu button{display:flex;align-items:center;gap:10px;width:100%;border:0;background:transparent;border-radius:12px;padding:10px 12px;font:inherit;font-weight:750;color:#0f172a;cursor:pointer;text-align:left}
    body.is-work-embed .pf-share-menu button:hover{background:#f8fafc}
    body.is-work-embed .pf-share-menu i{width:18px;text-align:center}
    body.is-work-embed .pf-share-toast{position:fixed;left:50%;bottom:max(24px, env(safe-area-inset-bottom));transform:translateX(-50%);background:#0b3d6e;color:#fff;border-radius:999px;padding:10px 16px;font-size:.86rem;font-weight:700;z-index:91}
    body.is-work-embed .pf-share-toast[hidden]{display:none}
    @keyframes pfSharePulse{0%,100%{transform:translateY(0) scale(1)}50%{transform:translateY(-3px) scale(1.06)}}
    @keyframes pfShareIn{from{opacity:0;transform:translateY(-8px) scale(.94)}to{opacity:1;transform:none}}
    @media (min-width:901px){
      body.is-work-embed .pf-share{right:2px;top:8px}
      body.is-work-embed .pf-share-btn{width:auto;height:34px;border-radius:999px;padding:0 11px 0 9px;display:inline-flex;align-items:center;gap:6px;grid-template-columns:none}
      body.is-work-embed .pf-share-btn i{font-size:.85rem}
      body.is-work-embed .pf-share-btn span{position:static;color:#fff;font-size:.78rem}
      body.is-work-embed .pf-share-menu{margin-top:0}
    }
  </style>
</head>
<body<?php echo (isset($_GET['embed']) && (string) $_GET['embed'] === 'work') ? ' class="is-work-embed"' : ''; ?>>
  <?php
    $pfTvAgent = strtoupper(trim((string) ($_GET['agent'] ?? '')));
    $pfTvAgentOk = (bool) preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfTvAgent);
    $pfTvWork = (string) ($_GET['embed'] ?? '') === 'work' && $pfTvAgentOk;
  ?>
  <?php if ($pfTvWork): ?>
  <div class="pf-share">
    <button type="button" class="pf-share-btn" id="pfShareBtn" aria-expanded="false" aria-haspopup="true" aria-label="Partager">
      <i class="fa-solid fa-share" aria-hidden="true"></i>
      <span>Partage</span>
    </button>
    <div class="pf-share-menu" id="pfShareMenu" hidden>
      <button type="button" data-share="whatsapp"><i class="fa-brands fa-whatsapp" style="color:#25d366"></i> WhatsApp</button>
      <button type="button" data-share="instagram"><i class="fa-brands fa-instagram" style="color:#e1306c"></i> Instagram</button>
      <button type="button" data-share="copy"><i class="fa-solid fa-link" style="color:#2563eb"></i> Copier le lien</button>
    </div>
  </div>
  <p class="pf-share-toast" id="pfShareToast" hidden>Lien copié</p>
  <?php endif; ?>
  <div id="pf-choice" role="dialog" aria-modal="true" aria-labelledby="choiceTitle">
    <div class="choice-card">
      <div id="choicePick">
        <h2 id="choiceTitle">Choisissez avec qui vous jouez le Jeu Tombola Visa</h2>
        <select id="choiceMode" aria-label="Type de participation">
          <option value="" selected disabled>-- Sélectionnez une option --</option>
          <option value="individuel">Individuel</option>
          <option value="couple">En couple</option>
          <option value="famille">En Famille</option>
          <option value="enfants_uniquement">Avec les enfants uniquement</option>
        </select>
        <button type="button" class="choice-go" id="choiceGo">Valider</button>
      </div>
      <div class="choice-load" id="choiceLoad">
        <div class="choice-spin" aria-hidden="true"></div>
        <p>Préparation de votre formulaire...</p>
        <div class="choice-bar" aria-hidden="true"><i id="choiceBar"></i></div>
      </div>
    </div>
  </div>
  <video class="bg-video" autoplay muted loop playsinline webkit-playsinline preload="auto" aria-hidden="true">
    <source src="https://paisiblefly.com/tv.mp4" type="video/mp4">
  </video>
  <script>document.querySelectorAll('video.bg-video').forEach(function(v){v.muted=true;v.defaultMuted=true;v.playsInline=true;v.setAttribute('playsinline','');v.setAttribute('webkit-playsinline','');function kick(){var p=v.play();if(p&&p.catch)p.catch(function(){});}kick();document.addEventListener('visibilitychange',function(){if(!document.hidden)kick();});window.addEventListener('pageshow',kick);});</script>
  <div class="bg-veil" aria-hidden="true"></div>
  <main class="page">
    <header class="intro">
      <span class="badge"><i class="fa-brands fa-cc-visa"></i> 2ème édition</span>
      <h1>Jeu Concours Tombola Visa</h1>
      <p>Remplissez le formulaire pour valider votre participation.</p>
      <button type="button" class="mode-edit" id="changeMode">Modifier le type de participation</button>
    </header>

    <form id="visaForm" action="/tombola-visa/" method="POST" enctype="multipart/form-data" novalidate>
      <input type="hidden" name="frais_participation_paye" id="frais_participation_paye" value="">
      <div class="hero-row">
        <div class="id-col">
          <div class="flag-row" aria-label="Destinations">
            <span><b>Canada</b><img src="https://flagcdn.com/w80/ca.png" alt="Canada"></span>
            <span><b>Turquie</b><img src="https://flagcdn.com/w80/tr.png" alt="Turquie"></span>
            <span><b>Corée du Sud</b><img src="https://flagcdn.com/w80/kr.png" alt="Corée du Sud"></span>
            <span><b>Algérie</b><img src="https://flagcdn.com/w80/dz.png" alt="Algérie"></span>
            <span><b>Suisse</b><img src="https://flagcdn.com/w80/ch.png" alt="Suisse"></span>
            <span><b>Russie</b><img src="https://flagcdn.com/w80/ru.png" alt="Russie"></span>
            <span><b>Japon</b><img src="https://flagcdn.com/w80/jp.png" alt="Japon"></span>
            <span><b>Maroc</b><img src="https://flagcdn.com/w80/ma.png" alt="Maroc"></span>
            <span><b>Egypte</b><img src="https://flagcdn.com/w80/eg.png" alt="Egypte"></span>
            <span><b>Brésil</b><img src="https://flagcdn.com/w80/br.png" alt="Brésil"></span>
          </div>
          <div class="id-pill">
            <span>Identifiant du participant</span>
            <strong id="idVal">-- -- --</strong>
          </div>
        </div>
        <label class="photo-box" id="photoBox">
          <span id="photoLabel">PHOTO</span>
          <img id="photoPreview" alt="" hidden>
          <input id="photo" type="file" name="Photo" accept="image/*" required>
        </label>
      </div>
      <input type="hidden" name="ID_Participant" id="idInput">
      <input type="hidden" name="type_participation" id="type_participation" value="">
      <?php if ($pfTvAgentOk): ?>
      <input type="hidden" name="agent_code" value="<?= htmlspecialchars($pfTvAgent, ENT_QUOTES, 'UTF-8') ?>">
      <?php endif; ?>
      <?php if ($pfTvWork): ?>
      <input type="hidden" name="from_work" value="1">
      <?php endif; ?>

      <section class="card" data-step="1">
        <div class="card-body">
          <div class="card-head">
            <h2>Informations candidat</h2>
          </div>
          <div class="field">
            <label for="nom">Nom complet</label>
            <input id="nom" type="text" name="Nom" placeholder="Ex : Keyna Lundvall" required>
          </div>
          <div class="grid">
            <div class="field">
              <label for="email">E-mail</label>
              <input id="email" type="email" name="Email" placeholder="vous@email.com" required>
            </div>
          <div class="field">
            <label for="tel">Téléphone</label>
            <div class="tv-tel">
              <div class="tv-dial">
                <button type="button" class="tv-dial-btn" id="tv-dial-btn" aria-haspopup="listbox" aria-expanded="false">
                  <img id="tv-dial-flag" src="https://flagcdn.com/w40/cd.png" width="22" height="15" alt="RD Congo">
                  <span id="tv-dial-code">+243</span>
                </button>
                <div class="tv-dial-pop" id="tv-dial-pop" hidden>
                  <input type="search" id="tv-dial-search" placeholder="Pays ou indicatif" autocomplete="off" aria-label="Rechercher un pays">
                  <div class="tv-dial-list" id="tv-dial-list" role="listbox"></div>
                </div>
              </div>
              <input id="tel" type="tel" name="Tel" inputmode="numeric" autocomplete="tel-national" placeholder="996372328" maxlength="18" required>
            </div>
            <input type="hidden" name="dial" id="tv-dial" value="+243">
            <input type="hidden" name="dial_iso" id="tv-dial-iso" value="CD">
            <p class="tel-note" id="telHint">RD Congo : 9 chiffres, sans le 0 et sans +243. Exemple : 996372328.</p>
          </div>
            <div class="field">
              <label for="naissance">Date de naissance</label>
              <input id="naissance" type="date" name="Date_Naissance" required>
            </div>
            <div class="field">
              <label for="sexe">Sexe</label>
              <select id="sexe" name="Sexe" required>
                <option value="">Sélectionnez...</option>
                <option value="Masculin">Masculin</option>
                <option value="Féminin">Féminin</option>
              </select>
            </div>
            <div class="field">
              <label for="civil">État civil</label>
              <select id="civil" name="Etat_Civil" required>
                <option value="">Sélectionnez...</option>
                <option value="Marié (e)">Marié (e)</option>
                <option value="Célibataire">Célibataire</option>
              </select>
            </div>
            <div class="field">
              <label for="etudes">Niveau d'études</label>
              <select id="etudes" name="Niveau_Etudes" required>
                <option value="">Sélectionnez...</option>
                <option value="Licencié (e)">Licencié (e)</option>
                <option value="Gradué (e)">Gradué (e)</option>
                <option value="D6">D6</option>
              </select>
            </div>
          </div>
          <div class="field">
            <label for="profession">Profession</label>
            <input id="profession" type="text" name="Profession" placeholder="Ex : Informaticien" required>
          </div>
          <div class="field">
            <label for="travail">Travaillez-vous ?</label>
            <select id="travail" name="Travail" required>
              <option value="">Sélectionnez...</option>
              <option value="Non">Non</option>
              <option value="Oui">Oui</option>
            </select>
          </div>
          <div id="sectionRevenu" class="panel">
            <div class="field">
              <label for="revenu">Revenu mensuel</label>
              <select id="revenu" name="Revenu">
                <option value="">Sélectionnez...</option>
                <option value="100$ /mois">100$ /mois</option>
                <option value="200$ /mois">200$ /mois</option>
                <option value="300$ /mois">300$ /mois</option>
                <option value="500$ /mois">500$ /mois</option>
                <option value="Autre">Autre</option>
              </select>
            </div>
            <input type="text" id="autre" name="Revenu_Autre" placeholder="Précisez le montant">
          </div>
          <p class="hint" data-hint></p>
        </div>
      </section>

      <section class="card" data-step="2">
        <div class="card-body">
          <div class="split-2">
            <div>
              <div class="card-head">
                <h2>Historique de voyage</h2>
              </div>
              <div class="field">
                <label for="voyage">Avez-vous déjà voyager ?</label>
                <select id="voyage" name="Deja_Voyage" required>
                  <option value="">Sélectionnez...</option>
                  <option value="Oui">Oui</option>
                  <option value="Non">Non</option>
                </select>
              </div>
              <div id="sectionPays" class="panel">
                <div class="field">
                  <label for="paysVoyages">Pays déjà visités</label>
                  <input id="paysVoyages" type="text" name="Pays_Visites" placeholder="Ex : France, Tunisie, Norvège ...">
                </div>
              </div>
            </div>
            <div>
              <div class="card-head">
                <h2>Passeport</h2>
              </div>
              <div class="field">
                <label for="passeport">Avez-vous un passeport ?</label>
                <select id="passeport" name="A_Passeport" required>
                  <option value="">Sélectionnez...</option>
                  <option value="Oui">Oui</option>
                  <option value="Non">Non</option>
                </select>
              </div>
              <div id="sectionPasseport" class="panel">
                <div class="field">
                  <label for="numPasseport">Numéro de passeport</label>
                  <input id="numPasseport" type="text" name="Numero_Passeport" placeholder="">
                </div>
              </div>
            </div>
          </div>
          <p class="hint" data-hint></p>
        </div>
      </section>

      <section class="card is-off" id="bloc-conjoint" data-step="3">
        <div class="card-body">
          <div class="card-head">
            <h2>Détails du conjoint(e)</h2>
          </div>
          <div class="field">
            <label for="cj-nom">Nom complet du conjoint(e)</label>
            <input id="cj-nom" type="text" name="conjoint[nom]" required>
          </div>
          <div class="field">
            <label for="cj-nais">Date de naissance</label>
            <input id="cj-nais" type="date" name="conjoint[naissance]" required>
          </div>
          <div class="field">
            <label for="cj-pass">Passeport du conjoint(e)</label>
            <select id="cj-pass" name="conjoint[passeport]">
              <option value="Non" selected>Non</option>
              <option value="Oui">Oui</option>
            </select>
          </div>
          <div id="cj-pass-box" class="panel">
            <div class="field">
              <label for="cj-pass-num">Numéro de passeport</label>
              <input id="cj-pass-num" type="text" name="conjoint[passeport_numero]" placeholder="Ex. : P005242 ou OP624231">
            </div>
          </div>
          <div class="field">
            <label for="cj-voy">Historique de voyage du conjoint(e)</label>
            <select id="cj-voy" name="conjoint[voyage]" required>
              <option value="">Sélectionnez...</option>
              <option value="Oui">Oui</option>
              <option value="Non">Non</option>
            </select>
          </div>
          <div id="cj-voy-box" class="panel">
            <div class="field">
              <label for="cj-pays">Pays déjà visités</label>
              <input id="cj-pays" type="text" name="conjoint[pays]" placeholder="Ex : France, Tunisie, Norvège ...">
            </div>
          </div>
          <div class="field">
            <label for="cj-photo">Télécharger une photo sous forme passeport pour le/la conjoint(e)</label>
            <input id="cj-photo" class="file-pick" type="file" name="conjoint[photo]" accept="image/jpeg,image/png,image/webp,image/gif" required>
          </div>
          <p class="hint" data-hint></p>
        </div>
      </section>

      <section class="card is-off" id="bloc-enfants" data-step="4">
        <div class="card-body">
          <div class="card-head">
            <h2>Vos enfants</h2>
          </div>
          <div id="kidsList"></div>
          <button type="button" class="btn-add" id="addKid">+ Enfant</button>
          <p class="hint" data-hint></p>
        </div>
      </section>
      <div class="submit-bar">
        <button type="submit" class="btn next">Postulez Maintenat</button>
        <p class="hint" id="sendErr"></p>
      </div>
    </form>

    <section id="merciTv" hidden>
      <div class="merci-card">
        <i class="fa-solid fa-circle-check"></i>
        <h2>Merci pour votre participation</h2>
        <p id="merciLead"></p>
        <div class="merci-code">
          <span>Code du dossier</span>
          <strong id="merciCode">TV-000-000</strong>
        </div>
        <p>Votre dossier est en cours d'examen. Une réponse vous sera envoyée sous <strong>24 h</strong> par SMS et par e-mail.</p>
        <p id="merciMail"></p>
        <div class="merci-actions">
          <button type="button" id="merciAgain">Retour / Nouvelle inscription</button>
          <a id="merciPdf" href="#">Télécharger mon reçu PDF</a>
        </div>
      </div>
    </section>
  </main>

  <div id="modal" role="dialog" aria-modal="true" aria-labelledby="mTitle">
    <div class="modal-card">
      <i class="fa-solid fa-check-circle"></i>
      <h2 id="mTitle">Participation enregistrée</h2>
      <p id="mMsg"></p>
      <div class="actions">
        <a href="#" id="waLink" class="wa" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Confirmer par WhatsApp</a>
        <button type="button" class="again" id="btnReset"><i class="fa-solid fa-rotate-right"></i> Remplir à nouveau</button>
        <button type="button" class="print" id="btnPrint"><i class="fa-solid fa-print"></i> Imprimer le formulaire</button>
      </div>
    </div>
  </div>

  <?php
  if (function_exists('pf_loader_markup')) {
      echo pf_loader_markup(['id' => 'pf-load', 'text' => 'Enregistrement de votre participation…']);
  }
  ?>
  <div id="pf-fee" role="dialog" aria-modal="true" aria-labelledby="pf-fee-q">
    <div class="pf-fee-card">
      <span class="pf-fee-mark"><i class="fa-solid fa-coins"></i></span>
      <h2 id="pf-fee-q">Avez-vous déjà payé les frais de participation ?</h2>
      <div class="pf-fee-actions" id="pf-fee-actions">
        <button type="button" id="pf-fee-yes">Oui</button>
        <button type="button" id="pf-fee-no">Non</button>
      </div>
      <div class="pf-fee-proof" id="pf-fee-proof" hidden>
        <p>Joignez la preuve de paiement, en image ou en PDF.</p>
        <label class="pf-fee-file">
          <input type="file" id="pf-fee-file" name="preuve_paiement" accept="image/*,.pdf,application/pdf" form="visaForm">
          <span id="pf-fee-file-name">Choisir une image ou un PDF</span>
        </label>
        <p class="pf-fee-err" id="pf-fee-err"></p>
        <div class="pf-fee-actions">
          <button type="button" id="pf-fee-send">Envoyer</button>
          <button type="button" id="pf-fee-back">Retour</button>
        </div>
      </div>
    </div>
  </div>
  <style>
    #pf-fee{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(8,16,48,.62);backdrop-filter:blur(6px)}
    #pf-fee.is-on{display:flex}
    .pf-fee-card{width:min(460px,100%);background:linear-gradient(180deg,#fff,#f8fafc);border-radius:24px;padding:28px 22px 22px;text-align:center;box-shadow:0 24px 60px rgba(8,16,48,.35);border:1px solid #e2e8f0}
    .pf-fee-mark{width:64px;height:64px;margin:0 auto 12px;border-radius:50%;display:grid;place-items:center;color:#fff;font-size:26px;background:linear-gradient(135deg,#f5b400,#1a1f71)}
    #pf-fee-q{margin:0 0 18px;color:#0b3d6e;font-size:1.25rem;line-height:1.35}
    .pf-fee-actions{display:flex;gap:12px}
    .pf-fee-actions[hidden],.pf-fee-proof[hidden]{display:none !important}
    .pf-fee-actions button{flex:1;min-height:48px;border:0;border-radius:999px;font:inherit;font-weight:800;cursor:pointer;color:#fff}
    #pf-fee-yes,#pf-fee-send{background:linear-gradient(180deg,#16a34a,#15803d)}
    #pf-fee-no,#pf-fee-back{background:linear-gradient(180deg,#1d4ed8,#1e3a8a)}
    .pf-fee-proof{margin-top:4px;text-align:left}
    .pf-fee-proof p{margin:0 0 12px;color:#334155;font-size:.95rem;line-height:1.4;text-align:center}
    .pf-fee-file{display:flex;align-items:center;justify-content:center;min-height:52px;margin:0 0 8px;border:1.5px dashed #93c5fd;border-radius:16px;background:#f8fbff;color:#0b3d6e;font-weight:800;cursor:pointer;padding:10px 14px;text-align:center}
    .pf-fee-file input{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}
    .pf-fee-err{min-height:1.2em;color:#b91c1c;font-weight:700;font-size:.86rem}
  </style>
  <script>
    var TV_DIALS = <?= json_encode($pfDials, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?: '[]' ?>;
    (function () {
      var dials = Array.isArray(TV_DIALS) && TV_DIALS.length ? TV_DIALS : [{ iso: "CD", dial: "+243", name: "RD Congo", min: 9, max: 9, drop0: true }];
      var btn = document.getElementById("tv-dial-btn");
      var pop = document.getElementById("tv-dial-pop");
      var search = document.getElementById("tv-dial-search");
      var list = document.getElementById("tv-dial-list");
      var flag = document.getElementById("tv-dial-flag");
      var code = document.getElementById("tv-dial-code");
      var hid = document.getElementById("tv-dial");
      var isoEl = document.getElementById("tv-dial-iso");
      var tel = document.getElementById("tel");
      var note = document.getElementById("telHint");
      if (!btn || !pop || !tel) return;
      var current = dials[0];
      dials.forEach(function (c) { if (c.iso === "CD") current = c; });
      function noteFor(c, bad) {
        var n = c.min === c.max ? (c.min + " chiffres") : (c.min + " à " + c.max + " chiffres");
        var zero = c.drop0 ? ("sans le 0 et sans " + c.dial) : ("sans " + c.dial);
        var sample = c.iso === "CD" ? " Exemple : 996372328." : "";
        if (note) {
          note.textContent = c.name + " : " + n + ", " + zero + "." + sample;
          note.classList.toggle("is-bad", !!bad);
        }
      }
      function cleanTel() {
        var v = String(tel.value || "").replace(/\D/g, "");
        var dialDigits = String(current.dial || "").replace(/\D/g, "");
        if (current.drop0) v = v.replace(/^0+/, "");
        if (dialDigits && v.indexOf(dialDigits) === 0) {
          var rest = v.slice(dialDigits.length);
          if (current.drop0) rest = rest.replace(/^0+/, "");
          if (rest.length >= current.min && rest.length <= current.max) v = rest;
        }
        if (v.length > current.max) v = v.slice(0, current.max);
        if (tel.value !== v) tel.value = v;
      }
      function apply(c) {
        current = c;
        if (flag) {
          flag.src = "https://flagcdn.com/w40/" + String(c.iso).toLowerCase() + ".png";
          flag.alt = c.name;
        }
        if (code) code.textContent = c.dial;
        if (hid) hid.value = c.dial;
        if (isoEl) isoEl.value = c.iso;
        window.tvDialDigits = String(c.dial || "").replace(/\D/g, "");
        window.tvDialIso = c.iso || "";
        tel.maxLength = 18;
        tel.placeholder = c.iso === "CD" ? "996372328" : (c.iso === "US" || c.iso === "CA" ? "2065551234" : "");
        cleanTel();
        noteFor(c, false);
        tel.classList.remove("is-bad");
      }
      window.tvTelOk = function (strict) {
        cleanTel();
        var len = String(tel.value || "").length;
        var ok = len >= current.min && len <= current.max;
        var show = !ok && (strict || len > 0);
        tel.classList.toggle("is-bad", show);
        noteFor(current, show);
        return ok;
      };
      function render(q) {
        q = String(q || "").trim().toLowerCase();
        list.innerHTML = "";
        dials.forEach(function (c) {
          var blob = (c.name + " " + c.dial + " " + c.iso).toLowerCase();
          if (q && blob.indexOf(q) === -1) return;
          var b = document.createElement("button");
          b.type = "button";
          b.className = "tv-dial-item" + (c.iso === current.iso ? " is-on" : "");
          b.setAttribute("role", "option");
          var img = document.createElement("img");
          img.alt = "";
          img.src = "https://flagcdn.com/w40/" + String(c.iso).toLowerCase() + ".png";
          var name = document.createElement("b");
          name.textContent = c.name;
          var dial = document.createElement("span");
          dial.textContent = c.dial;
          b.appendChild(img);
          b.appendChild(name);
          b.appendChild(dial);
          b.addEventListener("click", function () { apply(c); close(); });
          list.appendChild(b);
        });
      }
      function place() {
        var r = btn.getBoundingClientRect();
        var width = Math.min(320, window.innerWidth - 16);
        pop.style.width = width + "px";
        pop.style.left = Math.max(8, Math.min(r.left, window.innerWidth - width - 8)) + "px";
        var top = r.bottom + 6;
        if (top + 280 > window.innerHeight) top = Math.max(8, r.top - 286);
        pop.style.top = top + "px";
      }
      function open() {
        if (pop.parentElement !== document.body) document.body.appendChild(pop);
        pop.hidden = false;
        btn.setAttribute("aria-expanded", "true");
        render(search ? search.value : "");
        place();
        if (search) search.focus();
      }
      function close() {
        pop.hidden = true;
        btn.setAttribute("aria-expanded", "false");
      }
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (pop.hidden) open(); else close();
      });
      if (search) {
        search.addEventListener("input", function () { render(search.value); });
        search.addEventListener("keydown", function (e) { if (e.key === "Enter") e.preventDefault(); });
      }
      tel.addEventListener("input", function () {
        cleanTel();
        if (!tel.value) {
          tel.classList.remove("is-bad");
          noteFor(current, false);
          return;
        }
        window.tvTelOk(false);
      });
      document.addEventListener("click", function (e) {
        if (!pop.hidden && !pop.contains(e.target) && !btn.contains(e.target)) close();
      });
      window.addEventListener("resize", function () { if (!pop.hidden) place(); });
      apply(current);
    })();
    function genID() {
      var n = function () { return String(Math.floor(Math.random() * 900 + 100)); };
      var id = "TV-" + n() + "-" + n();
      document.getElementById("idVal").textContent = id;
      document.getElementById("idInput").value = id;
    }

    function showPanel(id, on) {
      var el = document.getElementById(id);
      if (el) el.classList.toggle("is-on", !!on);
    }

    function syncWork() {
      var on = document.getElementById("travail").value === "Oui";
      showPanel("sectionRevenu", on);
      document.getElementById("revenu").required = on;
      if (!on) {
        document.getElementById("revenu").value = "";
        document.getElementById("autre").value = "";
        document.getElementById("autre").hidden = true;
      }
    }

    function syncVoyage() {
      var on = document.getElementById("voyage").value === "Oui";
      showPanel("sectionPays", on);
      var input = document.getElementById("paysVoyages");
      input.required = on;
      if (!on) input.value = "";
    }

    function syncPasseport() {
      var on = document.getElementById("passeport").value === "Oui";
      showPanel("sectionPasseport", on);
      var input = document.getElementById("numPasseport");
      input.required = on;
      if (!on) input.value = "";
    }

    function syncAutre() {
      var on = document.getElementById("revenu").value === "Autre";
      var input = document.getElementById("autre");
      input.hidden = !on;
      input.required = on;
      if (!on) input.value = "";
    }

    function mark(el, bad) {
      if (!el) return;
      el.classList.toggle("is-bad", !!bad);
    }

    function cardOk(card) {
      if (card.classList.contains("is-off")) return true;
      var hint = card.querySelector("[data-hint]");
      var bad = false;
      var mailBad = false;
      card.querySelectorAll("input, select").forEach(function (el) {
        if (el.disabled || el.hidden || el.type === "hidden" || el.type === "search" || el.closest(".tv-dial-pop") || el.closest(".panel:not(.is-on)")) {
          mark(el, false);
          return;
        }
        if (el.id === "tel") {
          if (typeof window.tvTelOk === "function" && !window.tvTelOk(true)) {
            mark(el, true);
            bad = true;
          } else {
            mark(el, false);
          }
          return;
        }
        if (el.required && el.type !== "file" && String(el.value || "").trim() === "") {
          mark(el, true);
          bad = true;
          return;
        }
        if (el.type === "file") {
          var pic = el.files && el.files[0];
          if ((el.required && !pic) || (pic && String(pic.type || "").indexOf("image/") !== 0)) {
            mark(el, true);
            bad = true;
            return;
          }
        }
        if (el.type === "email" && el.value && !/^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/.test(el.value.trim())) {
          mark(el, true);
          bad = true;
          if (hint) hint.textContent = "Indiquez une adresse e-mail valide, avec un @.";
          mailBad = true;
          return;
        }
        mark(el, false);
      });
      if (card.querySelector(".kid.is-adult")) {
        bad = true;
        if (hint) hint.textContent = "Retirez ou corrigez l’enfant de 18 ans ou plus.";
      } else if (hint) hint.textContent = mailBad ? "Indiquez une adresse e-mail valide, avec un @." : (bad ? "Complétez les champs de cette carte." : "");
      return !bad;
    }

    var photoInput = document.getElementById("photo");
    var photoPreview = document.getElementById("photoPreview");
    var photoLabel = document.getElementById("photoLabel");
    var photoBox = document.getElementById("photoBox");
    photoInput.addEventListener("change", function () {
      var file = photoInput.files && photoInput.files[0];
      if (!file) {
        photoPreview.hidden = true;
        photoPreview.removeAttribute("src");
        photoLabel.hidden = false;
        return;
      }
      photoPreview.src = URL.createObjectURL(file);
      photoPreview.hidden = false;
      photoLabel.hidden = true;
      photoBox.classList.remove("is-bad");
    });

    function syncChoice(selectId, boxId, inputId) {
      var on = document.getElementById(selectId).value === "Oui";
      showPanel(boxId, on);
      var input = document.getElementById(inputId);
      input.required = on;
      if (!on) input.value = "";
    }

    function ageYears(iso) {
      if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return null;
      var p = iso.split("-");
      var y = parseInt(p[0], 10);
      var m = parseInt(p[1], 10);
      var d = parseInt(p[2], 10);
      var now = new Date();
      var age = now.getFullYear() - y;
      var today = (now.getMonth() + 1) * 100 + now.getDate();
      if (today < m * 100 + d) age -= 1;
      return age;
    }

    function syncKidAge(card) {
      var birth = card.querySelector("[data-birth]");
      var note = card.querySelector(".age-note");
      var age = birth ? ageYears(birth.value) : null;
      var adult = age !== null && age >= 18;
      card.classList.toggle("is-adult", adult);
      if (note) note.classList.toggle("is-on", adult);
      card.querySelectorAll("input, select").forEach(function (el) {
        if (el === birth) return;
        el.disabled = adult;
        if (adult) el.required = false;
      });
      card.querySelectorAll(".photo-box").forEach(function (box) {
        box.classList.toggle("is-locked", adult);
      });
      if (!adult) {
        var nom = card.querySelector("[data-nom]");
        var voy = card.querySelector("[data-voyage]");
        if (nom) nom.required = true;
        if (birth) birth.required = true;
        if (voy) voy.required = true;
        var pic = card.querySelector("[data-photo]");
        if (pic) pic.required = true;
        var pass = card.querySelector("[data-passeport]");
        var passNum = card.querySelector("[data-pass-num]");
        if (pass && passNum) {
          var on = pass.value === "Oui";
          passNum.required = on;
          var box = passNum.closest(".panel");
          if (box) box.classList.toggle("is-on", on);
          if (!on) passNum.value = "";
        }
        var trip = card.querySelector("[data-voyage]");
        var tripNum = card.querySelector("[data-trip]");
        if (trip && tripNum) {
          var tripOn = trip.value === "Oui";
          tripNum.required = tripOn;
          var tripBox = tripNum.closest(".panel");
          if (tripBox) tripBox.classList.toggle("is-on", tripOn);
          if (!tripOn) tripNum.value = "";
        }
      }
    }

    var kidSeq = 0;
    function kidHtml(i) {
      return '' +
        '<article class="kid" data-kid="' + i + '">' +
          '<div class="kid-top"><strong>Enfant</strong><button type="button" class="btn-quiet" data-remove>Retirer</button></div>' +
          '<div class="field"><label>Nom complet de l’enfant</label><input data-nom type="text" name="enfants[' + i + '][nom]" required></div>' +
          '<div class="field"><label>Date de naissance</label><input data-birth type="date" name="enfants[' + i + '][naissance]" required></div>' +
          '<p class="age-note">Information : Seuls les enfants mineurs (moins de 18 ans) sont autorisés à être inscrits sur ce formulaire. Si l’enfant a 18 ans ou plus, il doit s’inscrire et jouer seul.</p>' +
          '<div class="field"><label>Passeport</label><select data-passeport name="enfants[' + i + '][passeport]"><option value="Non" selected>Non</option><option value="Oui">Oui</option></select></div>' +
          '<div class="panel"><div class="field"><label>Numéro de passeport</label><input data-pass-num type="text" name="enfants[' + i + '][passeport_numero]" placeholder="Ex. : P005242 ou OP624231"></div></div>' +
          '<div class="field"><label>Historique de voyage</label><select data-voyage name="enfants[' + i + '][voyage]" required><option value="">Sélectionnez...</option><option value="Oui">Oui</option><option value="Non">Non</option></select></div>' +
          '<div class="panel"><div class="field"><label>Pays déjà visités</label><input data-trip type="text" name="enfants[' + i + '][pays]" placeholder="Ex : France, Tunisie, Norvège ..."></div></div>' +
          '<div class="field"><label>Télécharger une photo sous forme passeport pour l’enfant</label><input class="file-pick" data-photo type="file" name="enfants[' + i + '][photo]" accept="image/jpeg,image/png,image/webp,image/gif" required></div>' +
        '</article>';
    }

    function reindexKids() {
      var cards = document.querySelectorAll("#kidsList .kid");
      cards.forEach(function (card, n) {
        card.querySelectorAll("[name]").forEach(function (el) {
          el.name = el.name.replace(/enfants\[\d+\]/, "enfants[" + n + "]");
        });
      });
      var add = document.getElementById("addKid");
      if (add) add.hidden = cards.length >= 10;
    }

    function addKid() {
      var list = document.getElementById("kidsList");
      if (!list || list.querySelectorAll(".kid").length >= 10) return;
      list.insertAdjacentHTML("beforeend", kidHtml(kidSeq));
      kidSeq += 1;
      reindexKids();
    }

    function syncSpouse() {
      syncChoice("cj-pass", "cj-pass-box", "cj-pass-num");
      syncChoice("cj-voy", "cj-voy-box", "cj-pays");
    }

    document.getElementById("cj-pass").addEventListener("change", syncSpouse);
    document.getElementById("cj-voy").addEventListener("change", syncSpouse);
    document.getElementById("addKid").addEventListener("click", addKid);
    document.getElementById("kidsList").addEventListener("click", function (e) {
      var btn = e.target.closest("[data-remove]");
      if (!btn) return;
      var card = btn.closest(".kid");
      if (card) card.remove();
      reindexKids();
    });
    document.getElementById("kidsList").addEventListener("change", function (e) {
      var card = e.target.closest(".kid");
      if (!card) return;
      syncKidAge(card);
    });
    document.getElementById("kidsList").addEventListener("input", function (e) {
      if (!e.target.hasAttribute("data-birth")) return;
      var card = e.target.closest(".kid");
      if (card) syncKidAge(card);
    });
    document.getElementById("visaForm").addEventListener("change", function (e) {
      var input = e.target;
      if (!input.matches || !input.matches("input[type=file]")) return;
      var file = input.files && input.files[0];
      if (file && String(file.type || "").indexOf("image/") !== 0) {
        input.value = "";
        input.classList.add("is-bad");
        return;
      }
      input.classList.remove("is-bad");
      var box = input.closest(".photo-box");
      if (!box || box.id === "photoBox") return;
      var img = box.querySelector("img");
      var lab = box.querySelector("span");
      var file = input.files && input.files[0];
      if (!img) return;
      if (!file) {
        img.hidden = true;
        img.removeAttribute("src");
        if (lab) lab.hidden = false;
        return;
      }
      img.src = URL.createObjectURL(file);
      img.hidden = false;
      if (lab) lab.hidden = true;
      box.classList.remove("is-bad");
    });
    document.getElementById("travail").addEventListener("change", function () { syncWork(); syncAutre(); });
    document.getElementById("revenu").addEventListener("change", syncAutre);
    document.getElementById("voyage").addEventListener("change", syncVoyage);
    document.getElementById("passeport").addEventListener("change", syncPasseport);

    function resetForm() {
      document.getElementById("visaForm").reset();
      document.getElementById("modal").classList.remove("is-on");
      document.querySelectorAll(".is-bad").forEach(function (el) { el.classList.remove("is-bad"); });
      document.querySelectorAll("[data-hint]").forEach(function (el) { el.textContent = ""; });
      photoPreview.hidden = true;
      photoPreview.removeAttribute("src");
      photoLabel.hidden = false;
      photoBox.classList.remove("is-bad");
      document.getElementById("kidsList").innerHTML = "";
      reindexKids();
      document.querySelectorAll(".photo-box.mini").forEach(function (box) {
        var img = box.querySelector("img");
        var lab = box.querySelector("span");
        if (img) { img.hidden = true; img.removeAttribute("src"); }
        if (lab) lab.hidden = false;
      });
      syncWork();
      syncAutre();
      syncVoyage();
      syncPasseport();
      syncSpouse();
      if (modeNow) applyMode(modeNow);
      genID();
      window.scrollTo({ top: 0, behavior: "smooth" });
    }

    document.getElementById("btnReset").addEventListener("click", resetForm);
    document.getElementById("btnPrint").addEventListener("click", function () { window.print(); });

    var sending = false;
    document.getElementById("visaForm").addEventListener("submit", function (e) {
      e.preventDefault();
      if (sending) return;
      var cards = document.querySelectorAll(".card");
      var firstBad = null;
      var hasPhoto = photoInput.files && photoInput.files[0];
      photoBox.classList.toggle("is-bad", !hasPhoto);
      if (!hasPhoto) firstBad = photoBox;
      cards.forEach(function (card) {
        if (!cardOk(card) && !firstBad) firstBad = card.querySelector(".kid.is-adult") || card;
      });
      var err = document.getElementById("sendErr");
      if (err) err.textContent = "";
      if (firstBad) {
        firstBad.scrollIntoView({ behavior: "smooth", block: "start" });
        return;
      }
      var mail = document.getElementById("email");
      var mailVal = mail ? String(mail.value || "").trim() : "";
      if (!/^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/.test(mailVal)) {
        if (mail) mail.classList.add("is-bad");
        if (err) err.textContent = "Indiquez une adresse e-mail valide, avec un @.";
        if (mail && mail.scrollIntoView) mail.scrollIntoView({ behavior: "smooth", block: "center" });
        return;
      }
      var feeBox = document.getElementById("pf-fee");
      var feeQ = document.getElementById("pf-fee-q");
      var mode = (document.getElementById("type_participation") || {}).value || "individuel";
      var amount = "5 000 FC";
      if (mode === "couple") amount = "10 000 FC";
      else if (mode === "famille" || mode === "enfants_uniquement") amount = "15 000 FC";
      if (feeQ) feeQ.textContent = "Avez-vous déjà payé les " + amount + " ?";
      pfFeeReset();
      if (feeBox) feeBox.classList.add("is-on");
      return;
    });
    function pfFeeReset() {
      var actions = document.getElementById("pf-fee-actions");
      var proof = document.getElementById("pf-fee-proof");
      var file = document.getElementById("pf-fee-file");
      var name = document.getElementById("pf-fee-file-name");
      var err = document.getElementById("pf-fee-err");
      if (actions) actions.hidden = false;
      if (proof) proof.hidden = true;
      if (file) file.value = "";
      if (name) name.textContent = "Choisir une image ou un PDF";
      if (err) err.textContent = "";
    }
    function pfFeeProofOk() {
      var input = document.getElementById("pf-fee-file");
      var err = document.getElementById("pf-fee-err");
      var file = input && input.files && input.files[0];
      if (!file) {
        if (err) err.textContent = "Joignez la preuve de paiement : une image ou un PDF.";
        return false;
      }
      var type = String(file.type || "").toLowerCase();
      var fname = String(file.name || "").toLowerCase();
      var ok = type.indexOf("image/") === 0 || type === "application/pdf" || /\.pdf$/.test(fname);
      if (!ok) {
        if (err) err.textContent = "Le fichier doit être une image ou un PDF.";
        return false;
      }
      if (file.size > 10 * 1024 * 1024) {
        if (err) err.textContent = "Le fichier dépasse 10 Mo.";
        return false;
      }
      if (err) err.textContent = "";
      return true;
    }
    function pfFeeSend(paid) {
      var feeBox = document.getElementById("pf-fee");
      var flag = document.getElementById("frais_participation_paye");
      var file = document.getElementById("pf-fee-file");
      if (!paid && file) file.value = "";
      if (feeBox) feeBox.classList.remove("is-on");
      if (flag) flag.value = paid ? "1" : "0";
      var form = document.getElementById("visaForm");
      if (!form || sending) return;
      sending = true;
      var load = document.getElementById("pf-load");
      var started = Date.now();
      if (load) load.classList.add("is-on");
      var dialShown = document.getElementById("tv-dial-code");
      var dialHid = document.getElementById("tv-dial");
      var dialIso = document.getElementById("tv-dial-iso");
      var telEl = document.getElementById("tel");
      var dialDigits = String((dialShown && dialShown.textContent) || window.tvDialDigits || "243").replace(/\D/g, "");
      var national = String((telEl && telEl.value) || "").replace(/\D/g, "");
      if (dialHid && dialDigits) dialHid.value = "+" + dialDigits;
      if (dialIso && window.tvDialIso) dialIso.value = window.tvDialIso;
      if (telEl) telEl.value = national;
      var e164 = document.getElementById("tv-e164");
      if (!e164) {
        e164 = document.createElement("input");
        e164.type = "hidden";
        e164.name = "whatsapp_e164";
        e164.id = "tv-e164";
        form.appendChild(e164);
      }
      e164.value = dialDigits + national;
      var fd = new FormData(form);
      var req = fetch("/tombola-visa/", { method: "POST", body: fd, headers: { "Accept": "application/json" } })
        .then(function (r) { return r.json().then(function (j) { return { okHttp: r.ok, body: j }; }); });
      var wait = new Promise(function (resolve) {
        setTimeout(resolve, Math.max(0, 5000 - (Date.now() - started)));
      });
      Promise.all([req, wait]).then(function (pack) {
        var res = pack[0];
        if (load) load.classList.remove("is-on");
        sending = false;
        var body = res.body || {};
        if (!res.okHttp || !body.ok || !body.code) {
          var err = document.getElementById("sendErr");
          if (err) err.textContent = body.error || "L'envoi n'a pas abouti. Réessayez dans un instant.";
          return;
        }
        document.getElementById("merciLead").textContent = "Merci " + (body.prenom || "") + ". Votre participation au Jeu Concours Tombola Visa est enregistrée.";
        document.getElementById("merciCode").textContent = body.code;
        document.getElementById("merciPdf").href = body.pdf || "#";
        var mailNote = document.getElementById("merciMail");
        if (mailNote) {
          mailNote.textContent = body.mail_candidat ? "Un accusé de réception, avec votre reçu PDF, vous a été envoyé par e-mail." : "Le reçu PDF est prêt. L'e-mail de confirmation n'a pas pu partir : conservez ce code et téléchargez le PDF.";
        }
        document.querySelector(".intro").hidden = true;
        document.getElementById("visaForm").hidden = true;
        document.getElementById("merciTv").hidden = false;
        document.getElementById("merciTv").scrollIntoView({ behavior: "smooth", block: "start" });
        try {
          if (window.parent && window.parent !== window) {
            window.parent.postMessage({
              type: "pf-work-act",
              title: "Tombola Visa",
              body: "Nouvelle inscription " + body.code + (body.prenom ? " — " + body.prenom : "") + "."
            }, "https://work.paisiblefly.com");
          }
        } catch (eMsg) {}
      }).catch(function () {
        if (load) load.classList.remove("is-on");
        sending = false;
        var err = document.getElementById("sendErr");
        if (err) err.textContent = "L'envoi n'a pas abouti. Réessayez dans un instant.";
      });
    }
    var feeYes = document.getElementById("pf-fee-yes");
    var feeNo = document.getElementById("pf-fee-no");
    var feeSend = document.getElementById("pf-fee-send");
    var feeBack = document.getElementById("pf-fee-back");
    var feeFile = document.getElementById("pf-fee-file");
    if (feeYes) feeYes.addEventListener("click", function () {
      var actions = document.getElementById("pf-fee-actions");
      var proof = document.getElementById("pf-fee-proof");
      if (actions) actions.hidden = true;
      if (proof) proof.hidden = false;
    });
    if (feeNo) feeNo.addEventListener("click", function () { pfFeeSend(false); });
    if (feeSend) feeSend.addEventListener("click", function () {
      if (pfFeeProofOk()) pfFeeSend(true);
    });
    if (feeBack) feeBack.addEventListener("click", pfFeeReset);
    if (feeFile) feeFile.addEventListener("change", function () {
      var name = document.getElementById("pf-fee-file-name");
      var file = feeFile.files && feeFile.files[0];
      if (name) name.textContent = file ? file.name : "Choisir une image ou un PDF";
      pfFeeProofOk();
    });

    document.getElementById("autre").hidden = true;
    genID();
    syncWork();
    syncVoyage();
    syncPasseport();
    syncSpouse();
    reindexKids();

    var modeNow = "";
    function setBlock(id, on) {
      var card = document.getElementById(id);
      if (!card) return;
      card.classList.toggle("is-off", !on);
      card.querySelectorAll("input, select, textarea, button").forEach(function (el) {
        if (!on) {
          if (el.required) el.setAttribute("data-was-required", "1");
          el.required = false;
          el.disabled = true;
        } else {
          el.disabled = false;
          if (el.getAttribute("data-was-required") === "1") el.required = true;
        }
      });
    }
    function applyMode(mode) {
      modeNow = mode;
      document.getElementById("type_participation").value = mode;
      var couple = mode === "couple" || mode === "famille";
      var kids = mode === "famille" || mode === "enfants_uniquement";
      setBlock("bloc-conjoint", couple);
      setBlock("bloc-enfants", kids);
      if (couple) syncSpouse();
      if (kids) document.querySelectorAll("#kidsList .kid").forEach(syncKidAge);
      reindexKids();
      document.getElementById("changeMode").classList.add("is-on");
    }
    function openChoice() {
      var box = document.getElementById("pf-choice");
      var pick = document.getElementById("choicePick");
      var load = document.getElementById("choiceLoad");
      var go = document.getElementById("choiceGo");
      var sel = document.getElementById("choiceMode");
      box.classList.remove("is-out");
      box.hidden = false;
      pick.hidden = false;
      load.classList.remove("is-on");
      document.body.style.overflow = "hidden";
      go.classList.toggle("is-on", !!sel.value);
    }
    document.getElementById("choiceMode").addEventListener("change", function () {
      document.getElementById("choiceGo").classList.toggle("is-on", !!this.value);
    });
    document.getElementById("choiceGo").addEventListener("click", function () {
      var mode = document.getElementById("choiceMode").value;
      if (!mode) return;
      var pick = document.getElementById("choicePick");
      var load = document.getElementById("choiceLoad");
      var bar = document.getElementById("choiceBar");
      pick.hidden = true;
      load.classList.add("is-on");
      bar.classList.remove("run");
      void bar.offsetWidth;
      bar.classList.add("run");
      window.setTimeout(function () {
        applyMode(mode);
        var box = document.getElementById("pf-choice");
        box.classList.add("is-out");
        window.setTimeout(function () {
          box.hidden = true;
          box.classList.remove("is-out");
          document.body.style.overflow = "";
          load.classList.remove("is-on");
          pick.hidden = false;
          var form = document.getElementById("visaForm");
          if (form) form.scrollIntoView({ behavior: "smooth", block: "start" });
        }, 450);
      }, 5000);
    });
    document.getElementById("changeMode").addEventListener("click", openChoice);
    document.getElementById("merciAgain").addEventListener("click", function () {
      resetForm();
      document.querySelector(".intro").hidden = false;
      document.getElementById("visaForm").hidden = false;
      document.getElementById("merciTv").hidden = true;
      openChoice();
    });
    setBlock("bloc-conjoint", false);
    setBlock("bloc-enfants", false);
    openChoice();
    var shareBtn = document.getElementById("pfShareBtn");
    var shareMenu = document.getElementById("pfShareMenu");
    var shareToast = document.getElementById("pfShareToast");
    var shareUrl = <?= json_encode($pfTvWork ? ('https://paisiblefly.com/tombola-visa/?agent=' . $pfTvAgent) : '', JSON_UNESCAPED_UNICODE) ?>;
    function shareCopied() {
      if (!shareToast) return;
      shareToast.hidden = false;
      window.setTimeout(function () { shareToast.hidden = true; }, 1800);
    }
    function copyShare() {
      if (!shareUrl) return;
      var area = document.createElement("textarea");
      area.value = shareUrl;
      area.setAttribute("readonly", "readonly");
      area.style.cssText = "position:fixed;top:8px;left:8px;width:2px;height:2px;opacity:0;";
      document.body.appendChild(area);
      area.focus();
      area.select();
      try { area.setSelectionRange(0, shareUrl.length); } catch (e) {}
      var ok = false;
      try { ok = document.execCommand("copy"); } catch (e2) {}
      area.remove();
      if (ok) { shareCopied(); return; }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(shareUrl).then(shareCopied).catch(function () {});
      }
    }
    function closeShare() {
      if (!shareMenu || !shareBtn) return;
      shareMenu.hidden = true;
      shareBtn.setAttribute("aria-expanded", "false");
    }
    if (shareBtn && shareMenu && shareUrl) {
      shareBtn.addEventListener("click", function () {
        var phone = window.matchMedia("(max-width: 900px)").matches || window.navigator.standalone;
        if (phone && navigator.share) {
          navigator.share({ title: "Jeu Concours Tombola Visa", text: "Participez au Jeu Concours Tombola Visa.", url: shareUrl }).catch(function (err) {
            if (err && err.name === "AbortError") return;
            shareMenu.hidden = false;
            shareBtn.setAttribute("aria-expanded", "true");
          });
          return;
        }
        var open = shareMenu.hidden;
        shareMenu.hidden = !open;
        shareBtn.setAttribute("aria-expanded", open ? "true" : "false");
      });
      shareMenu.addEventListener("click", function (e) {
        var b = e.target.closest("[data-share]");
        if (!b) return;
        var kind = b.getAttribute("data-share");
        if (kind === "whatsapp") {
          window.open("https://wa.me/?text=" + encodeURIComponent("Participez au Jeu Concours Tombola Visa : " + shareUrl), "_blank", "noopener");
        } else if (kind === "instagram") {
          if (navigator.share) {
            navigator.share({ title: "Jeu Concours Tombola Visa", url: shareUrl }).catch(function () { copyShare(); });
          } else {
            copyShare();
          }
        } else {
          copyShare();
        }
        closeShare();
      });
      document.addEventListener("click", function (e) {
        if (!shareBtn.contains(e.target) && !shareMenu.contains(e.target)) closeShare();
      });
    }
  </script>
</body>
</html>
