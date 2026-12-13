<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Paisible Fly – Connexion Étudiant & Tableau de Bord</title>
  <link rel="icon" href="https://paisiblefly.com/favicon.png?v=20260727" type="image/png">
  <link rel="apple-touch-icon" href="https://paisiblefly.com/favicon.png?v=20260727">
  <link rel="shortcut icon" href="https://paisiblefly.com/favicon.png?v=20260727">
  <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate" />
  <meta http-equiv="Pragma" content="no-cache" />
  <meta http-equiv="Expires" content="0" />
  <!-- PF build: qr-texte-simple — 2026-07-13 -->

  <!-- Tailwind CSS -->
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            navy: { 950: '#06102a', 900: '#0a1635', 800: '#0f2148', 700: '#16305f' },
            brand: { blue: '#0b3d6e', gold: '#c9a227', accent: '#2563eb' },
            neon: { green: '#22c55e', red: '#ef4444' }
          },
          fontFamily: {
            sans: ['Segoe UI', 'system-ui', 'sans-serif']
          },
          transitionProperty: {
            'all': 'all'
          }
        }
      }
    };
  </script>

  <!-- Font Awesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />

  <!-- Chart.js -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

  <!-- pdf-lib + QR (lettre d'admission depuis modèle PDF) -->
  <script src="https://cdn.jsdelivr.net/npm/pdf-lib@1.17.1/dist/pdf-lib.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.4/build/qrcode.min.js"></script>
  <script src="https://unpkg.com/qrcode@1.5.4/build/qrcode.min.js"></script>

  <style>
    /* ========== Styles personnalisés (animations & thème) ========== */
    :root {
      --navy: #0a1635;
      --gold: #c9a227;
      --brand-blue: #0b3d6e;
    }

    html, body { height: 100%; }
    body { margin: 0; overflow-x: hidden; }

    .transition-smooth { transition: all 0.5s ease-in-out; }

    /* Vidéo de fond — page connexion */
    #login-bg-video {
      position: absolute; inset: 0;
      width: 100%; height: 100%;
      object-fit: cover; z-index: 0;
      pointer-events: none;
    }
    .login-overlay {
      position: absolute; inset: 0; z-index: 1;
      background: linear-gradient(180deg, rgba(6,16,42,.22) 0%, rgba(6,16,42,.38) 100%);
    }

    /* Pied de page connexion — lueur néon au survol */
    .trust-item {
      transition: transform .4s ease, box-shadow .4s ease, background .4s ease;
    }
    .trust-item:hover {
      transform: scale(1.06);
      box-shadow: 0 0 22px rgba(201, 162, 39, 0.45);
      background: rgba(255,255,255,0.06);
    }

    /* Spinner central */
    .spinner-ring {
      width: 64px; height: 64px;
      border: 4px solid rgba(255,255,255,.25);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin 0.85s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* Clignotement décision Approuvée / Refusée / chrono < 24h */
    @keyframes blink-pulse {
      0%, 100% { opacity: 1; }
      50% { opacity: 0.35; }
    }
    .blink-alert { animation: blink-pulse 1s ease-in-out infinite; }

    /* Icônes header : message / portefeuille / notification */
    .dash-icon-btn {
      position: relative;
      width: 2.75rem;
      height: 2.75rem;
      border-radius: 0.85rem;
      border: 1px solid rgba(37, 99, 235, 0.18);
      background: #fff;
      color: #2563eb;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.08);
      transition: transform 0.25s ease, box-shadow 0.25s ease, color 0.2s ease, background 0.2s ease;
      cursor: pointer;
    }
    .dash-icon-btn i {
      font-size: 1.05rem;
      animation: dash-icon-float 2.4s ease-in-out infinite;
    }
    .dash-icon-btn:nth-child(2) i { animation-delay: 0.35s; }
    .dash-icon-btn:nth-child(3) i { animation-delay: 0.7s; }
    .dash-icon-btn:hover {
      transform: translateY(-3px) scale(1.06);
      box-shadow: 0 10px 22px rgba(37, 99, 235, 0.22);
      color: #1d4ed8;
      background: #eff6ff;
    }
    .dash-icon-btn:active { transform: translateY(0) scale(0.97); }
    @keyframes dash-icon-float {
      0%, 100% { transform: translateY(0); }
      50% { transform: translateY(-3px); }
    }
    .dash-icon-badge {
      position: absolute;
      top: 6px;
      right: 6px;
      width: 8px;
      height: 8px;
      border-radius: 9999px;
      background: #ef4444;
      box-shadow: 0 0 0 2px #fff;
      animation: dash-badge-pulse 1.6s ease-in-out infinite;
    }
    .dash-icon-badge.is-count {
      top: 2px;
      right: 2px;
      width: auto;
      min-width: 1.1rem;
      height: 1.1rem;
      padding: 0 0.28rem;
      font-size: 0.65rem;
      font-weight: 800;
      line-height: 1.1rem;
      color: #fff;
      text-align: center;
      display: none;
    }
    .dash-icon-badge.is-count.is-on { display: inline-block; }
    @keyframes dash-badge-pulse {
      0%, 100% { transform: scale(1); opacity: 1; }
      50% { transform: scale(1.35); opacity: 0.7; }
    }

    /* Menu notifications */
    .notif-wrap { position: relative; }
    #notif-panel {
      display: none;
      position: absolute;
      right: 0;
      top: calc(100% + 0.55rem);
      z-index: 60;
      width: min(22rem, calc(100vw - 1.5rem));
      max-height: min(70vh, 28rem);
      background: #fff;
      border: 1px solid #e2e8f0;
      border-radius: 1rem;
      box-shadow: 0 18px 40px rgba(15, 23, 42, 0.16);
      overflow: hidden;
      animation: wallet-pop 0.2s ease;
    }
    #notif-panel.is-open { display: flex; flex-direction: column; }
    .notif-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
      padding: 0.85rem 1rem;
      border-bottom: 1px solid #e2e8f0;
      background: linear-gradient(180deg, #f8fbff, #fff);
    }
    .notif-head h4 {
      font-size: 0.92rem;
      font-weight: 800;
      color: #0f172a;
      margin: 0;
    }
    .notif-mark {
      border: 0;
      background: transparent;
      color: #2563eb;
      font-size: 0.75rem;
      font-weight: 700;
      cursor: pointer;
      padding: 0.2rem 0.35rem;
    }
    .notif-mark:hover { text-decoration: underline; }
    #notif-list {
      overflow-y: auto;
      max-height: 22rem;
      padding: 0.35rem;
    }
    .notif-empty {
      padding: 1.5rem 1rem;
      text-align: center;
      color: #94a3b8;
      font-size: 0.88rem;
    }
    .notif-item {
      display: grid;
      grid-template-columns: auto 1fr;
      gap: 0.65rem;
      width: 100%;
      text-align: left;
      border: 0;
      background: #fff;
      border-radius: 0.75rem;
      padding: 0.7rem 0.75rem;
      cursor: pointer;
      transition: background 0.15s ease;
    }
    .notif-item:hover { background: #f1f5f9; }
    .notif-item.is-unread { background: #eff6ff; }
    .notif-item.is-unread:hover { background: #dbeafe; }
    .notif-ico {
      width: 2.1rem;
      height: 2.1rem;
      border-radius: 0.65rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      font-size: 0.85rem;
      flex-shrink: 0;
    }
    .notif-ico.t-message { background: #2563eb; }
    .notif-ico.t-docs { background: #7c3aed; }
    .notif-ico.t-mail { background: #0ea5e9; }
    .notif-ico.t-chrono { background: #059669; }
    .notif-ico.t-bureau { background: #ea580c; }
    .notif-ico.t-payment { background: #16a34a; }
    .notif-ico.t-lock { background: #dc2626; }
    .notif-ico.t-unlock { background: #0891b2; }
    .notif-ico.t-reminder { background: #ca8a04; }
    .notif-ico.t-info { background: #64748b; }
    .notif-title {
      font-size: 0.82rem;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.25;
    }
    .notif-body {
      font-size: 0.75rem;
      color: #64748b;
      margin-top: 0.15rem;
      line-height: 1.35;
    }
    .notif-time {
      font-size: 0.68rem;
      color: #94a3b8;
      margin-top: 0.25rem;
      font-weight: 600;
    }

    /* Menu déroulant Portefeuille */
    .wallet-wrap { position: relative; }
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

    /* Anneau lumineux animé autour de la photo profil (fine épaisseur) */
    .profile-ring {
      position: relative;
      width: 6rem;
      height: 6rem;
      border-radius: 9999px;
      padding: 2px;
      overflow: visible;
      background: conic-gradient(
        #38bdf8,
        #1d4ed8,
        #7dd3fc,
        #2563eb,
        #60a5fa,
        #0ea5e9,
        #38bdf8
      );
      animation: profile-spin 2.8s linear infinite, profile-glow 1.8s ease-in-out infinite;
      box-shadow: 0 0 6px rgba(56, 189, 248, 0.4);
    }
    .profile-ring::before {
      content: '';
      position: absolute;
      inset: -2px;
      border-radius: 9999px;
      background: inherit;
      z-index: -1;
      filter: blur(3px);
      opacity: 0.45;
    }
    .profile-ring-inner {
      width: 100%;
      height: 100%;
      border-radius: 9999px;
      overflow: hidden;
      background: #0a1635;
      animation: profile-spin-fix 2.8s linear infinite;
      position: relative;
      cursor: pointer;
    }
    .profile-ring-inner:hover .profile-photo-hint,
    .profile-ring-inner:focus .profile-photo-hint {
      opacity: 1;
    }
    .profile-photo-hint {
      position: absolute;
      inset: 0;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 0.2rem;
      background: rgba(6, 16, 42, 0.62);
      color: #fff;
      font-size: 0.62rem;
      font-weight: 800;
      letter-spacing: .04em;
      text-transform: uppercase;
      opacity: 0;
      transition: opacity .2s ease;
      pointer-events: none;
    }
    .profile-photo-hint i { font-size: 0.95rem; }
    .profile-ring.is-uploading {
      filter: grayscale(0.15) brightness(0.85);
    }
    .profile-ring.is-uploading .profile-photo-hint {
      opacity: 1;
    }
    .profile-verify-badge {
      position: relative;
      flex-shrink: 0;
      width: 1.15rem;
      height: 1.15rem;
      border-radius: 999px;
      border: 0;
      background: #1877F2; /* bleu Meta */
      color: #fff;
      display: none;
      align-items: center;
      justify-content: center;
      font-size: 0.62rem;
      cursor: pointer;
      box-shadow: none;
      animation: none;
      transform: none !important;
      padding: 0;
      line-height: 1;
    }
    .profile-verify-badge.is-on {
      display: inline-flex !important;
      visibility: visible !important;
      opacity: 1 !important;
    }
    .profile-verify-badge:hover,
    .profile-verify-badge:active {
      transform: none !important;
      filter: brightness(1.05);
    }
    .profile-verify-badge:focus-visible {
      outline: 2px solid rgba(24, 119, 242, 0.45);
      outline-offset: 2px;
    }
    .ui-nom-row {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.4rem;
      max-width: 100%;
      position: relative;
    }
    .ui-nom-row #ui-nom {
      margin: 0;
    }
    #verify-tip {
      display: none;
      position: absolute;
      left: 50%;
      top: calc(100% + 0.45rem);
      transform: translateX(-50%);
      z-index: 8;
      width: min(15.5rem, 78vw);
      padding: 0.65rem 0.8rem;
      border-radius: 0.75rem;
      background: #1877F2;
      color: #fff;
      font-size: 0.7rem;
      font-weight: 700;
      line-height: 1.35;
      text-align: center;
      box-shadow: 0 10px 22px rgba(24, 119, 242, 0.28);
    }
    #verify-tip.is-on { display: block; }
    #verify-tip::before {
      content: '';
      position: absolute;
      top: -6px;
      left: 50%;
      transform: translateX(-50%);
      border-left: 6px solid transparent;
      border-right: 6px solid transparent;
      border-bottom: 6px solid #1877F2;
    }
    @keyframes profile-spin {
      to { transform: rotate(360deg); }
    }
    @keyframes profile-spin-fix {
      to { transform: rotate(-360deg); }
    }
    @keyframes profile-glow {
      0%, 100% {
        box-shadow: 0 0 4px rgba(56, 189, 248, 0.35);
        filter: brightness(1);
      }
      50% {
        box-shadow: 0 0 8px rgba(125, 211, 252, 0.55);
        filter: brightness(1.15);
      }
    }

    /* Sidebar décoratif */
    .sidebar-waves {
      background-image:
        radial-gradient(ellipse at 20% 90%, rgba(37,99,235,.25) 0%, transparent 55%),
        radial-gradient(ellipse at 80% 100%, rgba(56,189,248,.15) 0%, transparent 50%);
    }

    /* Cartes gradient widgets */
    .card-blue {
      background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 55%, #1e40af 100%);
    }
    .card-green {
      background: linear-gradient(135deg, #10b981 0%, #059669 55%, #047857 100%);
    }
    .card-purple {
      background: linear-gradient(135deg, #7c3aed 0%, #6d28d9 55%, #5b21b6 100%);
    }

    /* Modale */
    .modal-backdrop {
      background: rgba(6, 16, 42, 0.65);
      backdrop-filter: blur(4px);
    }

    /* ---------- Modal MESSAGE (icône dashboard) ---------- */
    #modal-message {
      display: none;
      position: fixed;
      inset: 0;
      z-index: 100;
      align-items: center;
      justify-content: center;
      padding: 1.25rem;
    }
    #modal-message.is-open { display: flex; }
    .msg-veil {
      position: absolute;
      inset: 0;
      background:
        radial-gradient(ellipse at 12% 88%, rgba(34, 197, 94, 0.22), transparent 42%),
        radial-gradient(ellipse at 90% 10%, rgba(37, 99, 235, 0.28), transparent 45%),
        rgba(6, 16, 42, 0.55);
      backdrop-filter: blur(6px);
      -webkit-backdrop-filter: blur(6px);
      animation: msgFadeIn .28s ease;
    }
    .msg-card {
      position: relative;
      z-index: 1;
      width: 100%;
      max-width: 440px;
      background: #fff;
      border-radius: 28px;
      padding: 1.75rem 1.5rem 1.5rem;
      box-shadow: 0 28px 60px rgba(15, 23, 42, 0.28);
      overflow: hidden;
      animation: msgPop .42s cubic-bezier(.22, 1, .36, 1);
    }
    .msg-card::before,
    .msg-card::after {
      content: '';
      position: absolute;
      width: 90px;
      height: 90px;
      background-image: radial-gradient(circle, rgba(37, 99, 235, 0.14) 1.5px, transparent 1.6px);
      background-size: 10px 10px;
      pointer-events: none;
    }
    .msg-card::before { top: 12px; right: 14px; }
    .msg-card::after { bottom: 56px; left: 10px; opacity: 0.7; }
    @keyframes msgPop {
      from { opacity: 0; transform: translateY(22px) scale(0.94); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }
    @keyframes msgFadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }
    .msg-close {
      position: absolute;
      top: 14px;
      right: 14px;
      z-index: 2;
      width: 34px;
      height: 34px;
      border-radius: 9999px;
      border: none;
      background: #f1f5f9;
      color: #64748b;
      cursor: pointer;
      transition: background .2s, color .2s, transform .2s;
    }
    .msg-close:hover { background: #e2e8f0; color: #0f172a; transform: rotate(90deg); }
    .msg-hero {
      width: 78px;
      height: 78px;
      margin: 0.15rem auto 0.85rem;
      border-radius: 9999px;
      background: linear-gradient(145deg, #3b82f6, #2563eb 55%, #1d4ed8);
      display: flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      font-size: 1.85rem;
      box-shadow: 0 12px 28px rgba(37, 99, 235, 0.4);
      animation: msgBounce 2.2s ease-in-out infinite;
      position: relative;
    }
    .msg-hero::before,
    .msg-hero::after {
      content: '✦';
      position: absolute;
      font-size: 0.7rem;
      animation: msgSparkle 1.8s ease-in-out infinite;
    }
    .msg-hero::before { top: -2px; left: -10px; color: #22c55e; }
    .msg-hero::after { top: 4px; right: -12px; color: #3b82f6; animation-delay: .4s; }
    @keyframes msgBounce {
      0%, 100% { transform: translateY(0); }
      50% { transform: translateY(-5px); }
    }
    @keyframes msgSparkle {
      0%, 100% { opacity: 0.35; transform: scale(0.85); }
      50% { opacity: 1; transform: scale(1.15); }
    }
    .msg-title {
      text-align: center;
      font-size: 1.65rem;
      font-weight: 800;
      letter-spacing: 0.06em;
      color: #1e3a8a;
      line-height: 1.1;
    }
    .msg-sub {
      text-align: center;
      font-size: 0.9rem;
      color: #64748b;
      margin: 0.55rem 0 1.25rem;
      line-height: 1.45;
    }
    .msg-input-wrap {
      display: flex;
      align-items: flex-start;
      gap: 0.7rem;
      border: 1.5px solid #93c5fd;
      border-radius: 14px;
      padding: 0.85rem;
      background: #f8fbff;
      margin-bottom: 0.9rem;
      min-height: 4.5rem;
    }
    .msg-input-icon {
      width: 34px;
      height: 34px;
      border-radius: 9999px;
      background: #dbeafe;
      color: #1d4ed8;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      margin-top: 2px;
    }
    #msg-admin-text {
      flex: 1;
      font-size: 0.92rem;
      color: #0f172a;
      line-height: 1.5;
      white-space: pre-wrap;
      word-break: break-word;
      min-width: 0;
    }
    #msg-admin-text.is-empty { color: #94a3b8; font-style: italic; }
    #msg-reply-wrap {
      display: none;
      margin-bottom: 0.9rem;
    }
    #msg-reply-wrap.is-on { display: block; }
    #msg-reply {
      width: 100%;
      border: 1.5px solid #93c5fd;
      border-radius: 14px;
      padding: 0.75rem 0.85rem;
      font-size: 0.92rem;
      color: #0f172a;
      outline: none;
      resize: vertical;
      min-height: 72px;
      background: #fff;
    }
    #msg-reply:focus {
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }
    #msg-reply::placeholder { color: #94a3b8; }
    .msg-docs {
      display: none;
      flex-direction: column;
      gap: 0.45rem;
      margin-bottom: 0.9rem;
    }
    .msg-docs.is-on { display: flex; }
    .msg-doc-link {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.55rem 0.75rem;
      border-radius: 12px;
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      color: #1d4ed8;
      font-size: 0.85rem;
      font-weight: 600;
      text-decoration: none;
      transition: background .2s, transform .2s;
    }
    .msg-doc-link:hover {
      background: #dbeafe;
      transform: translateY(-1px);
    }
    #msg-text {
      flex: 1;
      border: none;
      outline: none;
      background: transparent;
      font-size: 0.95rem;
      color: #0f172a;
      min-width: 0;
    }
    #msg-text::placeholder { color: #94a3b8; }
    .msg-drop {
      display: none;
      border: 2px dashed #a78bfa;
      border-radius: 16px;
      padding: 1.15rem 1rem;
      text-align: center;
      background: linear-gradient(180deg, #faf5ff 0%, #fff 100%);
      transition: border-color .2s, background .2s, transform .2s;
      cursor: pointer;
      margin-bottom: 1.1rem;
    }
    .msg-drop.is-on { display: block; }
    .msg-drop.is-dragover {
      border-color: #7c3aed;
      background: #f3e8ff;
      transform: scale(1.015);
    }
    .msg-drop-cloud {
      width: 58px;
      height: 58px;
      margin: 0 auto 0.65rem;
      border-radius: 9999px;
      background: linear-gradient(145deg, #38bdf8, #22c55e);
      padding: 2px;
      animation: msgCloudPulse 2.4s ease-in-out infinite;
    }
    .msg-drop-cloud > span {
      width: 100%;
      height: 100%;
      border-radius: 9999px;
      background: #fff;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #2563eb;
      font-size: 1.35rem;
    }
    @keyframes msgCloudPulse {
      0%, 100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(56, 189, 248, 0.35); }
      50% { transform: scale(1.05); box-shadow: 0 0 0 10px rgba(56, 189, 248, 0); }
    }
    .msg-drop-title {
      font-size: 0.92rem;
      font-weight: 700;
      color: #334155;
      line-height: 1.35;
    }
    .msg-drop-browse {
      color: #2563eb;
      cursor: pointer;
      text-decoration: underline;
      text-underline-offset: 2px;
    }
    .msg-drop-meta {
      margin-top: 0.45rem;
      font-size: 0.75rem;
      color: #64748b;
      line-height: 1.45;
    }
    .msg-drop-meta strong { color: #2563eb; }
    .msg-file-chip {
      display: none;
      margin-top: 0.7rem;
      align-items: center;
      justify-content: center;
      gap: 0.45rem;
      font-size: 0.8rem;
      font-weight: 600;
      color: #1e40af;
      background: #eff6ff;
      border-radius: 9999px;
      padding: 0.35rem 0.75rem;
    }
    .msg-file-chip.is-on { display: inline-flex; }
    .msg-send {
      width: 100%;
      border: none;
      border-radius: 9999px;
      padding: 0.95rem 1.25rem;
      font-size: 1rem;
      font-weight: 800;
      letter-spacing: 0.06em;
      color: #fff;
      background: linear-gradient(90deg, #22c55e, #16a34a 55%, #15803d);
      box-shadow: 0 10px 24px rgba(22, 163, 74, 0.35);
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.55rem;
      transition: transform .2s, box-shadow .2s, filter .2s;
    }
    .msg-send:hover {
      transform: translateY(-2px);
      box-shadow: 0 14px 28px rgba(22, 163, 74, 0.42);
      filter: brightness(1.04);
    }
    .msg-send:active { transform: translateY(0) scale(0.98); }
    .msg-send i { animation: msgPlane 1.8s ease-in-out infinite; }
    @keyframes msgPlane {
      0%, 100% { transform: translate(0, 0) rotate(-12deg); }
      50% { transform: translate(4px, -3px) rotate(-12deg); }
    }
    .msg-send:disabled {
      opacity: 0.65;
      cursor: not-allowed;
      transform: none;
      filter: none;
    }
    .msg-send.is-hidden { display: none !important; }
    #msg-ticket-done {
      display: none;
      margin-top: 0.75rem;
      padding: 0.75rem 0.9rem;
      border-radius: 12px;
      background: #fef2f2;
      border: 1px solid #fecaca;
      color: #b91c1c;
      font-size: 0.88rem;
      font-weight: 600;
      text-align: center;
      line-height: 1.4;
    }
    #msg-ticket-done.is-on { display: block; }

    /* Masquage des écrans */
    .screen-hidden {
      display: none !important;
      opacity: 0;
      pointer-events: none;
    }
    .screen-visible {
      display: flex;
      opacity: 1;
      animation: fadeSlide .5s ease-in-out;
    }
    @keyframes fadeSlide {
      from { opacity: 0; transform: translateY(12px); }
      to { opacity: 1; transform: translateY(0); }
    }

    /* Input focus */
    .login-input:focus {
      outline: none;
      border-color: #0b3d6e;
      box-shadow: 0 0 0 3px rgba(11, 61, 110, 0.15);
    }

    /* ========== Déverrouillage profil (glassmorphism) ========== */
    #screen-unlock {
      position: fixed;
      inset: 0;
      z-index: 95;
      display: none;
      align-items: center;
      justify-content: center;
      padding: 1.25rem;
    }
    #screen-unlock.is-open {
      display: flex;
    }
    .unlock-veil {
      position: absolute;
      inset: 0;
      background: rgba(6, 16, 42, 0.28);
      backdrop-filter: blur(14px);
      -webkit-backdrop-filter: blur(14px);
    }
    .unlock-card {
      position: relative;
      z-index: 1;
      width: 100%;
      max-width: 420px;
      border-radius: 28px;
      padding: 2rem 1.75rem 1.75rem;
      background: rgba(18, 28, 48, 0.42);
      border: 1px solid rgba(255, 255, 255, 0.28);
      box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35), inset 0 1px 0 rgba(255, 255, 255, 0.12);
      backdrop-filter: blur(22px) saturate(1.2);
      -webkit-backdrop-filter: blur(22px) saturate(1.2);
      color: #fff;
      animation: unlockPop .45s ease;
      overflow: visible;
    }
    @keyframes unlockPop {
      from { opacity: 0; transform: translateY(18px) scale(0.97); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }
    .unlock-badge {
      width: 64px;
      height: 64px;
      margin: 0 auto 1rem;
      border-radius: 9999px;
      background: linear-gradient(145deg, #e8c547, #c9a227 55%, #a8871a);
      display: flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 8px 24px rgba(201, 162, 39, 0.45);
      color: #fff;
      font-size: 1.45rem;
    }
    .unlock-title {
      text-align: center;
      font-size: 1.55rem;
      font-weight: 800;
      letter-spacing: 0.04em;
      line-height: 1.15;
      text-transform: uppercase;
    }
    .unlock-title span { color: #e4c35a; }
    .unlock-sub {
      text-align: center;
      font-size: 0.9rem;
      color: rgba(255, 255, 255, 0.88);
      margin: 0.65rem 0 1.4rem;
      line-height: 1.45;
    }
    .unlock-label {
      display: block;
      font-size: 0.85rem;
      font-weight: 600;
      color: #e4c35a;
      margin-bottom: 0.4rem;
    }
    .unlock-field {
      position: relative;
      margin-bottom: 1rem;
    }
    .unlock-field input {
      width: 100%;
      border-radius: 12px;
      border: 1.5px solid rgba(228, 195, 90, 0.75);
      background: rgba(8, 14, 28, 0.55);
      color: #fff;
      padding: 0.85rem 2.75rem 0.85rem 2.75rem;
      font-size: 0.95rem;
      outline: none;
      transition: border-color .25s ease, box-shadow .25s ease;
    }
    .unlock-field input::placeholder { color: rgba(255, 255, 255, 0.45); }
    .unlock-field input:focus {
      border-color: #f0d56a;
      box-shadow: 0 0 0 3px rgba(201, 162, 39, 0.22);
    }
    .unlock-field .ico-left,
    .unlock-field .ico-right {
      position: absolute;
      top: 50%;
      transform: translateY(-50%);
      color: #e4c35a;
      font-size: 0.95rem;
    }
    .unlock-field .ico-left { left: 0.95rem; }
    .unlock-field .ico-right {
      right: 0.85rem;
      background: none;
      border: 0;
      cursor: pointer;
      padding: 0.25rem;
    }
    .unlock-forgot {
      display: block;
      text-align: right;
      margin: -0.35rem 0 1.15rem;
      font-size: 0.82rem;
      color: #e4c35a;
      font-weight: 600;
      text-decoration: none;
      transition: color .2s ease, transform .2s ease;
    }
    .unlock-forgot:hover { color: #ffe08a; transform: translateX(-2px); }
    .unlock-btn {
      width: 100%;
      border: 0;
      border-radius: 12px;
      padding: 0.95rem 1rem;
      font-weight: 800;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: #1a1408;
      background: linear-gradient(90deg, #d4a017, #f0c84a 55%, #e8b923);
      box-shadow: 0 10px 24px rgba(201, 162, 39, 0.35);
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.55rem;
      cursor: pointer;
      transition: transform .2s ease, box-shadow .2s ease, filter .2s ease;
    }
    .unlock-btn:hover:not(:disabled) {
      transform: translateY(-2px) scale(1.01);
      box-shadow: 0 14px 28px rgba(201, 162, 39, 0.5);
      filter: brightness(1.05);
    }
    .unlock-btn:active:not(:disabled) { transform: translateY(0) scale(0.985); }
    .unlock-btn:disabled {
      opacity: 0.55;
      cursor: not-allowed;
      filter: grayscale(0.25);
    }
    .unlock-warn {
      display: none;
      margin-top: 0.9rem;
      padding: 0.7rem 0.85rem;
      border-radius: 10px;
      background: rgba(185, 28, 28, 0.28);
      border: 1px solid rgba(248, 113, 113, 0.45);
      color: #fecaca;
      font-size: 0.8rem;
      line-height: 1.45;
      text-align: center;
    }
    .unlock-warn.is-visible { display: block; }
    .unlock-divider {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      margin: 1.35rem 0 0.9rem;
      color: rgba(255, 255, 255, 0.7);
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.12em;
    }
    .unlock-divider::before,
    .unlock-divider::after {
      content: '';
      flex: 1;
      height: 1px;
      background: rgba(255, 255, 255, 0.28);
    }
    .unlock-social-title {
      text-align: center;
      font-size: 0.78rem;
      font-weight: 800;
      letter-spacing: 0.18em;
      margin-bottom: 0.85rem;
    }
    .unlock-socials {
      display: flex;
      justify-content: center;
      gap: 0.85rem;
    }
    .social-orb {
      width: 44px;
      height: 44px;
      border-radius: 9999px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      font-size: 1.15rem;
      text-decoration: none;
      transition: transform .25s cubic-bezier(.34,1.56,.64,1), box-shadow .25s ease, filter .25s ease;
      box-shadow: 0 6px 16px rgba(0, 0, 0, 0.25);
    }
    .social-orb:hover {
      transform: translateY(-5px) scale(1.12);
      box-shadow: 0 12px 22px rgba(0, 0, 0, 0.35);
      filter: brightness(1.08);
    }
    .social-orb:active { transform: translateY(-1px) scale(0.96); }
    .social-orb.fb { background: #1877f2; }
    .social-orb.wa { background: #25d366; }
    .social-orb.tt { background: #010101; }
    .social-orb.ig {
      background: radial-gradient(circle at 30% 110%, #fdf497, #fd5949 45%, #d6249f 70%, #285aeb);
    }
    #dashboard-layout.is-locked {
      pointer-events: none;
      user-select: none;
    }
    .unlock-actions {
      display: flex;
      flex-direction: column;
      gap: 0.65rem;
      margin-top: 1rem;
    }
    .unlock-action-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.45rem;
      width: 100%;
      padding: 0.75rem 0.85rem;
      border-radius: 12px;
      border: 1px solid rgba(255, 255, 255, 0.28);
      background: rgba(255, 255, 255, 0.1);
      color: #fff;
      font-size: 0.8rem;
      font-weight: 700;
      letter-spacing: 0.02em;
      cursor: pointer;
      transition: transform .15s ease, background .2s ease, border-color .2s ease;
      text-align: center;
      line-height: 1.25;
    }
    .unlock-action-btn:hover {
      background: rgba(255, 255, 255, 0.18);
      border-color: rgba(255, 255, 255, 0.45);
      transform: translateY(-1px);
    }
    .unlock-action-btn:active { transform: scale(0.98); }
    .unlock-action-wallet {
      background: linear-gradient(135deg, rgba(201, 162, 39, 0.35), rgba(11, 61, 110, 0.45));
      border-color: rgba(228, 195, 90, 0.45);
    }
    .unlock-action-logout {
      background: rgba(220, 38, 38, 0.22);
      border-color: rgba(248, 113, 113, 0.4);
    }
    .unlock-wallet-wrap {
      position: relative;
      width: 100%;
    }
    #unlock-wallet-menu {
      display: none;
      position: absolute;
      left: 0;
      right: 0;
      bottom: calc(100% + 8px);
      z-index: 5;
      padding: 0.75rem;
      border-radius: 14px;
      background: rgba(10, 18, 38, 0.96);
      border: 1px solid rgba(255, 255, 255, 0.22);
      box-shadow: 0 12px 28px rgba(0, 0, 0, 0.35);
    }
    #unlock-wallet-menu.is-open { display: block; }
    #unlock-wallet-menu .wallet-menu-title {
      color: rgba(255, 255, 255, 0.7);
      margin-bottom: 0.55rem;
    }
    #unlock-wallet-menu .wallet-opt {
      width: 100%;
    }

    /* Note importante avant paiement (déblocage compte / portefeuille) */
    #modal-unlock-note,
    #modal-wallet-note {
      display: none;
      position: fixed;
      inset: 0;
      z-index: 108;
      align-items: center;
      justify-content: center;
      padding: 1.1rem;
      opacity: 0;
      transition: opacity .28s ease;
    }
    #modal-unlock-note.is-open,
    #modal-wallet-note.is-open {
      display: flex;
    }
    #modal-unlock-note.is-visible,
    #modal-wallet-note.is-visible {
      opacity: 1;
    }
    .unlock-note-veil {
      position: absolute;
      inset: 0;
      background:
        radial-gradient(ellipse at 20% 15%, rgba(201, 162, 39, 0.22), transparent 45%),
        radial-gradient(ellipse at 85% 90%, rgba(220, 38, 38, 0.2), transparent 42%),
        rgba(6, 16, 42, 0.72);
      backdrop-filter: blur(8px);
      -webkit-backdrop-filter: blur(8px);
    }
    .unlock-note-card {
      position: relative;
      z-index: 2;
      width: 100%;
      max-width: 480px;
      max-height: min(92vh, 720px);
      overflow: auto;
      border-radius: 24px;
      padding: 0;
      background:
        linear-gradient(180deg, #ffffff 0%, #f8fafc 55%, #f1f5f9 100%);
      box-shadow:
        0 28px 60px rgba(0, 0, 0, 0.38),
        0 0 0 1px rgba(11, 61, 110, 0.08);
      color: #0f172a;
      transform: translateY(22px) scale(0.96);
      opacity: 0;
      transition: transform .38s cubic-bezier(.22, 1, .36, 1), opacity .32s ease;
    }
    #modal-unlock-note.is-visible .unlock-note-card,
    #modal-wallet-note.is-visible .unlock-note-card {
      transform: translateY(0) scale(1);
      opacity: 1;
    }
    .unlock-note-top {
      position: relative;
      overflow: hidden;
      padding: 1.35rem 1.35rem 1.1rem;
      background:
        linear-gradient(135deg, #06102a 0%, #0b3d6e 52%, #16305f 100%);
      color: #fff;
    }
    .unlock-note-top::before {
      content: '';
      position: absolute;
      width: 180px;
      height: 180px;
      right: -40px;
      top: -60px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(201, 162, 39, 0.35), transparent 70%);
      animation: unlockNoteGlow 4.5s ease-in-out infinite;
      pointer-events: none;
    }
    @keyframes unlockNoteGlow {
      0%, 100% { transform: scale(1); opacity: 0.7; }
      50% { transform: scale(1.18); opacity: 1; }
    }
    .unlock-note-badge {
      position: relative;
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      padding: 0.28rem 0.7rem;
      border-radius: 999px;
      background: rgba(201, 162, 39, 0.2);
      border: 1px solid rgba(228, 195, 90, 0.45);
      color: #f5e6a8;
      font-size: 0.68rem;
      font-weight: 800;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      margin-bottom: 0.75rem;
    }
    .unlock-note-badge i {
      animation: unlockNotePulse 1.6s ease-in-out infinite;
    }
    @keyframes unlockNotePulse {
      0%, 100% { transform: scale(1); }
      50% { transform: scale(1.18); }
    }
    .unlock-note-card h3 {
      position: relative;
      margin: 0;
      font-size: 1.35rem;
      font-weight: 800;
      color: #fff;
      letter-spacing: 0.01em;
      line-height: 1.2;
    }
    .unlock-note-card h3 span {
      color: #e4c35a;
    }
    .unlock-note-amount {
      position: relative;
      margin-top: 0.85rem;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.45rem 0.8rem;
      border-radius: 12px;
      background: rgba(255, 255, 255, 0.1);
      border: 1px solid rgba(255, 255, 255, 0.18);
      font-size: 0.82rem;
      font-weight: 700;
      color: #fef3c7;
    }
    .unlock-note-amount strong {
      color: #fff;
      font-size: 0.95rem;
    }
    .unlock-note-body {
      padding: 1.15rem 1.35rem 0.35rem;
      font-size: 0.9rem;
      line-height: 1.58;
      color: #334155;
    }
    .unlock-note-lead {
      margin: 0 0 0.95rem;
      padding: 0.85rem 0.9rem;
      border-radius: 14px;
      background: linear-gradient(135deg, rgba(220, 38, 38, 0.08), rgba(185, 28, 28, 0.04));
      border: 1px solid rgba(220, 38, 38, 0.18);
      color: #7f1d1d;
      font-weight: 650;
      animation: unlockNoteFadeIn .55s ease both;
    }
    .unlock-note-body p {
      margin: 0 0 0.85rem;
      animation: unlockNoteFadeIn .55s ease both;
    }
    .unlock-note-body p:nth-child(2) { animation-delay: .08s; }
    .unlock-note-body p:nth-child(3) { animation-delay: .16s; }
    .unlock-note-body p:nth-child(4) { animation-delay: .24s; }
    @keyframes unlockNoteFadeIn {
      from { opacity: 0; transform: translateY(8px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .unlock-note-nb {
      margin: 0.35rem 0 0.2rem !important;
      padding: 0.9rem 0.95rem;
      border-radius: 14px;
      background:
        linear-gradient(135deg, rgba(11, 61, 110, 0.08), rgba(201, 162, 39, 0.1));
      border-left: 4px solid #c9a227;
      color: #1e293b;
      font-size: 0.86rem;
    }
    .unlock-note-nb strong {
      display: inline-block;
      color: #0b3d6e;
      font-weight: 800;
      margin-right: 0.25rem;
    }
    .unlock-note-actions {
      display: flex;
      flex-direction: column;
      gap: 0.55rem;
      padding: 0.85rem 1.35rem 1.35rem;
    }
    .unlock-note-accept {
      width: 100%;
      border: 0;
      border-radius: 14px;
      padding: 0.92rem 1rem;
      font-weight: 800;
      font-size: 0.92rem;
      color: #06102a;
      background: linear-gradient(135deg, #e4c35a, #c9a227 55%, #a8871a);
      box-shadow: 0 10px 22px rgba(201, 162, 39, 0.35);
      cursor: pointer;
      transition: filter .15s ease, transform .15s ease, box-shadow .2s ease;
    }
    .unlock-note-accept:hover {
      filter: brightness(1.05);
      transform: translateY(-1px);
      box-shadow: 0 14px 26px rgba(201, 162, 39, 0.42);
    }
    .unlock-note-accept:active { transform: scale(0.985); }
    .unlock-note-accept i { margin-right: 0.35rem; }
    .unlock-note-cancel {
      width: 100%;
      border: 1px solid #cbd5e1;
      border-radius: 14px;
      padding: 0.72rem 1rem;
      font-weight: 650;
      font-size: 0.85rem;
      color: #475569;
      background: #fff;
      cursor: pointer;
      transition: background .15s ease, border-color .15s ease;
    }
    .unlock-note-cancel:hover {
      background: #f8fafc;
      border-color: #94a3b8;
    }

    /* Carte de connexion semi-transparente */
    .login-card {
      background: rgba(255, 255, 255, 0.72);
      backdrop-filter: blur(10px);
      -webkit-backdrop-filter: blur(10px);
      border: 1px solid rgba(255, 255, 255, 0.45);
    }
    .login-card .login-input {
      background: rgba(255, 255, 255, 0.85);
    }
    #otp-step { display: none; }
    #otp-step.is-on { display: block; animation: otpFadeIn .45s ease both; }
    #login-form.is-otp-hidden { display: none; }
    @keyframes otpFadeIn {
      from { opacity: 0; transform: translateY(10px); }
      to { opacity: 1; transform: translateY(0); }
    }
    #otp-code-input {
      letter-spacing: 0.55em;
      font-weight: 900;
      font-size: 1.65rem;
      text-align: center;
      color: #0b3d6e;
      background: linear-gradient(180deg, #f0f9ff, #fff);
      border: 2px solid #7dd3fc;
      box-shadow: 0 0 0 4px rgba(14, 165, 233, 0.12);
    }
    #otp-code-input:focus {
      outline: none;
      border-color: #0ea5e9;
      box-shadow: 0 0 0 5px rgba(14, 165, 233, 0.22);
    }
    .otp-timer {
      font-size: 0.75rem;
      font-weight: 700;
      color: #b45309;
      text-align: center;
      margin-top: 0.35rem;
    }

    /* Lien aide WhatsApp */
    .help-whatsapp {
      color: #0b3d6e;
      text-decoration: underline;
      text-underline-offset: 3px;
      transition: color .3s ease, opacity .3s ease;
    }
    .help-whatsapp:hover {
      color: #25d366;
      opacity: 0.95;
    }

    /* Bouton télécharger désactivé */
    #btn-download:disabled {
      opacity: 0.45;
      cursor: not-allowed;
      filter: grayscale(0.6);
    }

    /* Scrollbar dashboard */
    #dashboard-main::-webkit-scrollbar { width: 8px; }
    #dashboard-main::-webkit-scrollbar-thumb {
      background: #cbd5e1; border-radius: 8px;
    }

    @media (max-width: 1024px) {
      #dashboard-layout {
        flex-direction: row;
        position: relative;
      }
      #sidebar {
        position: fixed;
        top: 0;
        left: 0;
        z-index: 80;
        width: min(20rem, 88vw) !important;
        max-width: 20rem;
        height: 100%;
        min-height: 100dvh;
        max-height: 100dvh;
        padding: 1.1rem 1rem 1.25rem !important;
        overflow-x: hidden;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior: contain;
        transform: translateX(-105%);
        transition: transform 0.28s ease, box-shadow 0.28s ease;
        box-shadow: none;
        pointer-events: auto;
      }
      #sidebar.is-open {
        transform: translateX(0);
        box-shadow: 18px 0 40px rgba(2, 12, 27, 0.35);
      }
      #sidebar-veil {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 75;
        background: rgba(6, 16, 42, 0.55);
        backdrop-filter: blur(3px);
        -webkit-backdrop-filter: blur(3px);
      }
      #sidebar-veil.is-on { display: block; }
      #btn-sidebar-close {
        display: inline-flex !important;
      }
      #mobile-topbar {
        display: flex !important;
      }
      #sidebar #btn-details,
      #sidebar #btn-logout,
      #sidebar #btn-delete-account,
      #sidebar #btn-programme,
      #sidebar #btn-filiere,
      #sidebar a,
      #sidebar .space-y-1 > div {
        min-height: 2.75rem;
      }
      #sidebar #btn-details,
      #sidebar #btn-logout,
      #sidebar #btn-delete-account {
        font-size: 0.92rem;
      }
      #dashboard-main {
        width: 100%;
        min-width: 0;
        padding: 0.85rem 0.85rem 5.5rem !important;
      }
      #dashboard-main > header h1 {
        font-size: 1.45rem;
        line-height: 1.2;
      }
      #dashboard-main > header p {
        font-size: 0.8rem;
        line-height: 1.45;
      }
      .dash-icon-btn {
        width: 2.55rem;
        height: 2.55rem;
      }
      #wallet-menu,
      #notif-panel {
        position: fixed;
        left: 0.75rem;
        right: 0.75rem;
        top: 4.75rem;
        bottom: auto;
        width: auto;
        max-width: none;
      }
      #wallet-menu {
        z-index: 70;
      }
      #notif-panel {
        z-index: 70;
        max-height: min(58vh, 24rem);
      }
      #chrono-display {
        font-size: 1.35rem;
        letter-spacing: 0.12em;
      }
      #chrono-label {
        font-size: 0.62rem;
        line-height: 1.35;
      }
      .unlock-card {
        max-height: min(92dvh, 640px);
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        padding: 1.35rem 1.1rem 1.2rem;
      }
      .unlock-title { font-size: 1.25rem; }
      .msg-card {
        max-height: min(90dvh, 560px);
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
      }
      #modal-pay-mobile .pay-card,
      #modal-pay-bureau .pay-card {
        max-height: min(92dvh, 640px);
        overflow-y: auto;
      }
      #pf-assist-root {
        right: 0.7rem;
        bottom: 0.7rem;
      }
      .login-card {
        padding-left: 1.25rem !important;
        padding-right: 1.25rem !important;
      }
    }

    @media (max-width: 640px) {
      #mobile-topbar .mob-brand {
        font-size: 0.92rem;
      }
      #ui-dossier,
      #ui-orga-ratio,
      #ui-decision {
        font-size: 1.35rem !important;
      }
      .card-blue,
      .card-green,
      .card-purple {
        padding: 1rem !important;
      }
      #chart-line-wrap {
        height: 14rem !important;
      }
      .profile-ring {
        width: 6.5rem;
        height: 6.5rem;
      }
    }

    /* Bouton fermer sidebar — masqué desktop */
    #btn-sidebar-close {
      display: none;
      position: absolute;
      top: 0.75rem;
      right: 0.75rem;
      z-index: 5;
      width: 2.35rem;
      height: 2.35rem;
      border: 1px solid rgba(255,255,255,0.22);
      border-radius: 0.75rem;
      background: rgba(255,255,255,0.1);
      color: #fff;
      align-items: center;
      justify-content: center;
      cursor: pointer;
    }
    #btn-sidebar-close:active { transform: scale(0.96); }

    /* Barre mobile — masquée desktop */
    #mobile-topbar {
      display: none;
      align-items: center;
      justify-content: space-between;
      gap: 0.65rem;
      margin-bottom: 0.85rem;
      padding: 0.55rem 0.65rem;
      background: #fff;
      border: 1px solid #e2e8f0;
      border-radius: 1rem;
      box-shadow: 0 8px 22px rgba(15, 23, 42, 0.06);
    }
    #mobile-topbar .mob-left {
      display: flex;
      align-items: center;
      gap: 0.55rem;
      min-width: 0;
    }
    #btn-sidebar-open {
      width: 2.55rem;
      height: 2.55rem;
      border: 1px solid rgba(37, 99, 235, 0.2);
      border-radius: 0.85rem;
      background: #eff6ff;
      color: #1d4ed8;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      flex-shrink: 0;
    }
    #btn-sidebar-open:active { transform: scale(0.96); }
    #mobile-topbar .mob-brand {
      font-weight: 800;
      color: #0b3d6e;
      line-height: 1.15;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    #mobile-topbar .mob-sub {
      font-size: 0.68rem;
      color: #64748b;
      font-weight: 600;
    }
    #sidebar-veil { display: none; }

    /* Restauration session : dashboard immédiat, sans Welcome / page login */
    html.pf-restoring #screen-login {
      display: none !important;
      visibility: hidden !important;
    }
    html.pf-restoring #screen-dashboard {
      display: block !important;
      visibility: visible !important;
    }
    html.pf-restoring #loading-overlay {
      display: none !important;
    }
    #loading-overlay .loading-title {
      font-family: Georgia, 'Times New Roman', serif;
      letter-spacing: 0.04em;
    }

    /* ——— Assistant chat flottant (dashboard) ——— */
    #pf-assist-root {
      position: fixed;
      right: 1.1rem;
      bottom: 1.1rem;
      z-index: 95;
      display: none;
      flex-direction: column;
      align-items: flex-end;
      gap: 0.75rem;
      font-family: 'Segoe UI', system-ui, sans-serif;
    }
    #pf-assist-root.is-on { display: flex; }
    #pf-assist-fab {
      width: 58px;
      height: 58px;
      border: 0;
      border-radius: 1.05rem;
      background: #fff;
      color: #16a34a;
      box-shadow: 0 10px 28px rgba(15, 23, 42, 0.18), 0 0 0 3px rgba(22, 163, 74, 0.12);
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.45rem;
      transition: transform .18s ease, box-shadow .18s ease;
      animation: pfAssistPulse 2.4s ease-in-out infinite;
    }
    #pf-assist-fab:hover {
      transform: translateY(-2px) scale(1.04);
      box-shadow: 0 14px 32px rgba(15, 23, 42, 0.22), 0 0 0 4px rgba(22, 163, 74, 0.18);
    }
    #pf-assist-fab.is-open {
      background: linear-gradient(145deg, #0b3d6e, #16305f);
      color: #e4c35a;
      animation: none;
    }
    @keyframes pfAssistPulse {
      0%, 100% { box-shadow: 0 10px 28px rgba(15, 23, 42, 0.18), 0 0 0 3px rgba(22, 163, 74, 0.12); }
      50% { box-shadow: 0 12px 30px rgba(15, 23, 42, 0.2), 0 0 0 7px rgba(22, 163, 74, 0.2); }
    }
    #pf-assist-panel {
      width: min(360px, calc(100vw - 1.6rem));
      height: min(480px, calc(100vh - 7rem));
      background: #fff;
      border-radius: 1.15rem;
      overflow: hidden;
      display: none;
      flex-direction: column;
      box-shadow: 0 22px 50px rgba(2, 12, 27, 0.28);
      border: 1px solid #e2e8f0;
      transform-origin: bottom right;
      animation: pfAssistIn .28s ease both;
    }
    #pf-assist-panel.is-open { display: flex; }
    @keyframes pfAssistIn {
      from { opacity: 0; transform: translateY(12px) scale(0.96); }
      to { opacity: 1; transform: translateY(0) scale(1); }
    }
    .pf-assist-head {
      background: linear-gradient(120deg, #06102a 0%, #0b3d6e 55%, #16305f 100%);
      color: #fff;
      padding: 0.9rem 1rem;
      display: flex;
      align-items: center;
      gap: 0.7rem;
    }
    .pf-assist-avatar {
      width: 2.4rem;
      height: 2.4rem;
      border-radius: 999px;
      background: linear-gradient(145deg, #c9a227, #e4c35a);
      color: #06102a;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.05rem;
      flex-shrink: 0;
    }
    .pf-assist-head h3 {
      margin: 0;
      font-size: 0.92rem;
      font-weight: 800;
      line-height: 1.2;
    }
    .pf-assist-head p {
      margin: 0.15rem 0 0;
      font-size: 0.7rem;
      opacity: 0.85;
    }
    .pf-assist-close {
      margin-left: auto;
      border: 0;
      background: rgba(255,255,255,0.12);
      color: #fff;
      width: 2rem;
      height: 2rem;
      border-radius: 0.55rem;
      cursor: pointer;
    }
    .pf-assist-close:hover { background: rgba(255,255,255,0.22); }
    .pf-assist-chips {
      display: flex;
      flex-wrap: wrap;
      gap: 0.4rem;
      padding: 0.65rem 0.75rem;
      background: #f8fafc;
      border-bottom: 1px solid #e2e8f0;
    }
    .pf-assist-chip {
      border: 1px solid #cbd5e1;
      background: #fff;
      color: #0b3d6e;
      font-size: 0.7rem;
      font-weight: 700;
      padding: 0.28rem 0.55rem;
      border-radius: 999px;
      cursor: pointer;
      transition: background .15s ease, border-color .15s ease;
    }
    .pf-assist-chip:hover {
      background: #eff6ff;
      border-color: #93c5fd;
    }
    .pf-assist-messages {
      flex: 1;
      overflow: auto;
      padding: 0.85rem;
      background: linear-gradient(180deg, #f1f5f9 0%, #eef2ff 100%);
      display: flex;
      flex-direction: column;
      gap: 0.65rem;
    }
    .pf-assist-msg {
      max-width: 88%;
      padding: 0.65rem 0.8rem;
      border-radius: 0.9rem;
      font-size: 0.82rem;
      line-height: 1.45;
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
    }
    .pf-assist-msg.bot {
      align-self: flex-start;
      background: #fff;
      color: #1e293b;
      border-bottom-left-radius: 0.25rem;
    }
    .pf-assist-msg.user {
      align-self: flex-end;
      background: linear-gradient(135deg, #0b3d6e, #1d4ed8);
      color: #fff;
      border-bottom-right-radius: 0.25rem;
    }
    .pf-assist-msg a {
      color: #0b3d6e;
      font-weight: 800;
      text-decoration: underline;
    }
    .pf-assist-msg.user a { color: #fde68a; }
    .pf-assist-typing {
      align-self: flex-start;
      font-size: 0.78rem;
      color: #64748b;
      padding: 0.35rem 0.65rem;
      margin: 0 0.85rem 0.35rem;
      display: none;
      background: #eef2f7;
      border-radius: 0.85rem 0.85rem 0.85rem 0.25rem;
      font-weight: 600;
    }
    .pf-assist-typing.is-on { display: inline-flex; align-items: center; gap: 0.45rem; }
    .pf-assist-typing .dots { display: inline-flex; gap: 3px; }
    .pf-assist-typing .dots i {
      width: 6px; height: 6px; border-radius: 999px;
      background: #94a3b8; display: block;
      animation: pfAssistDot 1.1s ease-in-out infinite;
    }
    .pf-assist-typing .dots i:nth-child(2) { animation-delay: .18s; }
    .pf-assist-typing .dots i:nth-child(3) { animation-delay: .36s; }
    @keyframes pfAssistDot {
      0%, 80%, 100% { transform: translateY(0); opacity: .35; }
      40% { transform: translateY(-4px); opacity: 1; background: #0b3d6e; }
    }
    .pf-assist-msg.bot.is-appear {
      animation: pfAssistMsgIn .35s ease both;
    }
    @keyframes pfAssistMsgIn {
      from { opacity: 0; transform: translateY(8px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .pf-assist-foot {
      display: flex;
      gap: 0.45rem;
      padding: 0.65rem 0.7rem;
      border-top: 1px solid #e2e8f0;
      background: #fff;
    }
    .pf-assist-foot input {
      flex: 1;
      border: 1px solid #cbd5e1;
      border-radius: 0.75rem;
      padding: 0.55rem 0.75rem;
      font-size: 0.85rem;
      outline: none;
    }
    .pf-assist-foot input:focus {
      border-color: #0b3d6e;
      box-shadow: 0 0 0 3px rgba(11, 61, 110, 0.12);
    }
    .pf-assist-send {
      border: 0;
      border-radius: 0.75rem;
      width: 2.55rem;
      background: linear-gradient(145deg, #c9a227, #e4c35a);
      color: #06102a;
      cursor: pointer;
      font-size: 0.95rem;
    }
    .pf-assist-send:hover { filter: brightness(1.05); }
    @media (max-width: 560px) {
      #pf-assist-root { right: 0.75rem; bottom: 0.75rem; }
      #pf-assist-panel { height: min(62vh, 460px); }
    }
  </style>
  <script>
    /* Session existante : rester sur le dashboard (pas de flash login / Welcome) */
    (function () {
      try {
        var r = localStorage.getItem('pf_session') || sessionStorage.getItem('pf_session');
        if (!r) return;
        var d = JSON.parse(r);
        if (!d || !d.dossier) return;
        document.documentElement.classList.add('pf-restoring');
      } catch (e) {}
    })();
  </script>
</head>
<body class="bg-slate-100 font-sans antialiased">

  <!-- ============================================================
       ÉCRAN 1 — CONNEXION ÉTUDIANT
       ============================================================ -->
  <section id="screen-login" class="screen-visible relative min-h-screen flex-col">
    <!-- Vidéo de fond en boucle -->
    <video id="login-bg-video" autoplay muted loop playsinline webkit-playsinline preload="auto"
           poster="https://paisiblefly.com/connexion.mp4">
      <source src="https://paisiblefly.com/connexion.mp4" type="video/mp4" />
    </video>
    <div class="login-overlay"></div>

    <!-- Carte de connexion -->
    <div class="relative z-10 flex-1 flex items-center justify-center px-4 py-10">
      <div class="login-card w-full max-w-md rounded-3xl shadow-2xl px-8 py-10 transition-smooth">
        <!-- Logo texte -->
        <div class="text-center mb-6">
          <h1 class="text-3xl font-extrabold tracking-tight text-[#0b3d6e]">PAISIBLE FLY</h1>
          <div class="flex items-center justify-center gap-3 mt-2">
            <span class="h-px w-10 bg-[#c9a227]"></span>
            <span class="text-[#c9a227] text-sm font-semibold tracking-[0.35em]">AGENCY</span>
            <span class="h-px w-10 bg-[#c9a227]"></span>
          </div>
          <div class="mx-auto mt-4 h-px w-16 bg-[#c9a227]/opacity-70"></div>
        </div>

        <h2 class="text-2xl font-bold text-[#0b3d6e] text-center">Connexion Étudiant</h2>
        <p class="text-center text-slate-600 text-sm mt-2 mb-8">
          Utiliser vos identifiant pour se connecter à votre profil
        </p>

        <form id="login-form" class="space-y-5" autocomplete="on">
          <!-- Mail (obligatoire — doit correspondre au dossier PDF) -->
          <div>
            <label for="input-mail" class="block text-sm font-bold text-[#0b3d6e] mb-1.5">Mail</label>
            <div class="relative">
              <span class="absolute left-3 top-1/2 -translate-y-1/2 text-[#0b3d6e]">
                <i class="fa-solid fa-envelope"></i>
              </span>
              <input id="input-mail" name="email" type="email" required
                     placeholder="school@paisiblefly.com"
                     autocomplete="email"
                     class="login-input w-full rounded-xl border border-slate-200/80 pl-10 pr-4 py-3 text-slate-700 transition-smooth" />
            </div>
            <p class="text-xs text-slate-500 mt-1.5">
              Utilisez le même e-mail que lors de votre candidature
            </p>
          </div>

          <!-- N° Dossier -->
          <div>
            <label for="input-dossier" class="block text-sm font-bold text-[#0b3d6e] mb-1.5">N° Dossier</label>
            <div class="relative">
              <span class="absolute left-3 top-1/2 -translate-y-1/2 text-[#0b3d6e]">
                <i class="fa-solid fa-folder"></i>
              </span>
              <input id="input-dossier" name="dossier" type="text" required
                     placeholder="B-893-465" maxlength="9"
                     pattern="B-\d{3}-\d{3}"
                     class="login-input w-full rounded-xl border border-slate-200/80 pl-10 pr-4 py-3 text-slate-700 uppercase tracking-wide transition-smooth" />
            </div>
            <p class="text-xs text-slate-500 mt-1.5">
              Format attendu : <strong>B-XXX-XXX</strong> (ex. B-374-382)
            </p>
          </div>

          <p id="login-error" class="hidden text-sm text-red-700 bg-red-50/90 border border-red-200 rounded-lg px-3 py-2"></p>

          <button type="submit" id="btn-login"
                  class="w-full rounded-xl bg-[#0b3d6e] hover:bg-[#0a335c] text-white font-semibold py-3.5 flex items-center justify-center gap-2 shadow-lg transition-smooth">
            <i class="fa-solid fa-lock"></i>
            <span>Se connecter</span>
          </button>

          <p class="text-center pt-1">
            <a id="btn-whatsapp-help"
               class="help-whatsapp text-sm font-semibold inline-flex items-center gap-1.5"
               href="https://wa.me/12063363620?text=Bonjour%20Paisible%20Fly%20-%20Agency%20je%20vous%20contact%20pour%20m%27aider%20avec%20la%20connexion%20dans%20mon%20compte%20%C3%A9tudiant%20merci%20!"
               target="_blank"
               rel="noopener noreferrer">
              <i class="fa-brands fa-whatsapp text-lg text-[#25d366]"></i>
              Besoin d'aide ?
            </a>
          </p>
        </form>

        <!-- OTP désactivé : connexion e-mail + N° dossier uniquement -->
        <div id="otp-step" aria-hidden="true" hidden style="display:none!important"></div>
      </div>
    </div>

    <!-- Pied de page — 3 blocs animés -->
    <footer class="relative z-10 bg-[#0b3d6e] text-white">
      <div class="max-w-5xl mx-auto grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-white/15">
        <div class="trust-item flex items-center gap-3 px-6 py-5 justify-center md:justify-start cursor-default rounded-lg m-1">
          <i class="fa-solid fa-shield-halved text-[#c9a227] text-2xl"></i>
          <div>
            <p class="font-bold text-sm">Sécurisé</p>
            <p class="text-xs text-white/75">Vos données sont protégées</p>
          </div>
        </div>
        <div class="trust-item flex items-center gap-3 px-6 py-5 justify-center cursor-default rounded-lg m-1">
          <i class="fa-solid fa-user-check text-[#c9a227] text-2xl"></i>
          <div>
            <p class="font-bold text-sm">Accès Personnel</p>
            <p class="text-xs text-white/75">Espace étudiant dédié</p>
          </div>
        </div>
        <div class="trust-item flex items-center gap-3 px-6 py-5 justify-center md:justify-end cursor-default rounded-lg m-1">
          <i class="fa-solid fa-headset text-[#c9a227] text-2xl"></i>
          <div>
            <p class="font-bold text-sm">Support 24/7</p>
            <p class="text-xs text-white/75">Nous sommes là pour vous</p>
          </div>
        </div>
      </div>
    </footer>
  </section>

  <!-- Overlay chargement (Welcome / Goodbye / session) -->
  <div id="loading-overlay" class="hidden fixed inset-0 z-[100] flex flex-col items-center justify-center bg-[#06102a]/92 backdrop-blur-sm px-6">
    <div class="spinner-ring"></div>
    <p id="loading-title" class="loading-title mt-6 text-white text-2xl md:text-3xl font-semibold">Welcome</p>
    <p id="loading-tip" class="mt-2 text-white/75 text-sm font-medium tracking-wide text-center">Veuillez patienter un moment...</p>
  </div>

  <!-- ============================================================
       ÉCRAN 2 — TABLEAU DE BORD
       ============================================================ -->
  <section id="screen-dashboard" class="screen-hidden min-h-screen">
    <div id="dashboard-layout" class="flex min-h-screen w-full">

      <!-- ===== SIDEBAR ===== -->
      <aside id="sidebar" class="sidebar-waves w-72 shrink-0 bg-navy-950 text-white flex flex-col px-5 py-8 relative">
        <button type="button" id="btn-sidebar-close" aria-label="Fermer le menu">
          <i class="fa-solid fa-xmark"></i>
        </button>
        <div class="flex flex-col items-center text-center mb-8">
          <div class="profile-ring shrink-0 mx-auto mb-4" id="profile-photo-wrap" title="Cliquer pour changer la photo">
            <div class="profile-ring-inner" id="btn-change-photo" role="button" tabindex="0" aria-label="Changer la photo de profil">
              <img id="ui-photo" src="https://ui-avatars.com/api/?name=Etudiant&background=0b3d6e&color=fff&size=128"
                   alt="Photo de profil" class="w-full h-full object-cover" />
              <span class="profile-photo-hint" id="photo-hint">
                <i class="fa-solid fa-camera"></i>
                Changer
              </span>
            </div>
            <input type="file" id="input-change-photo" class="hidden" accept=".jpg,.jpeg,.png,image/jpeg,image/png" />
          </div>
          <p class="mt-4 text-sm text-slate-300">Welcome</p>
          <div class="ui-nom-row mt-1">
            <h3 id="ui-nom" class="text-lg font-bold leading-tight">—</h3>
            <button type="button" id="profile-verify-badge" class="profile-verify-badge"
                    aria-label="Compte vérifié" title="Compte vérifié" hidden>
              <i class="fa-solid fa-check"></i>
            </button>
            <div id="verify-tip" role="status" aria-live="polite">
              Ce compte a été vérifié par l’administration — vous êtes au top 1
            </div>
          </div>
        </div>

        <button type="button" id="btn-details"
                class="w-full rounded-2xl bg-blue-600 hover:bg-blue-500 py-3 px-4 font-semibold text-sm flex items-center justify-center gap-2 shadow-lg transition-smooth mb-5">
          <i class="fa-solid fa-circle-user"></i> DÉTAILS INFOS
        </button>

        <div class="space-y-1 text-sm">
          <div class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-white/5 transition-smooth">
            <i class="fa-regular fa-calendar text-blue-400 w-5 text-center"></i>
            <div>
              <p class="text-xs text-slate-400">Date de soumission</p>
              <p id="ui-date" class="font-semibold text-blue-300">—</p>
            </div>
          </div>

          <div class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-white/5 transition-smooth">
            <i class="fa-regular fa-clock text-blue-400 w-5 text-center"></i>
            <div>
              <p class="text-xs text-slate-400">Heure</p>
              <p id="ui-heure" class="font-semibold text-blue-300">—</p>
            </div>
          </div>

          <div class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-white/5 transition-smooth">
            <i class="fa-solid fa-percent text-blue-400 w-5 text-center"></i>
            <div>
              <p class="text-xs text-slate-400">Pourcentage du dossier</p>
              <p id="ui-pct-sidebar" class="font-semibold text-blue-300">—%</p>
            </div>
          </div>

          <a id="ui-email-link" href="mailto:"
             class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-white/5 transition-smooth">
            <i class="fa-regular fa-envelope text-blue-400 w-5 text-center"></i>
            <span id="ui-email" class="text-slate-200 break-all text-left">—</span>
          </a>

          <div class="flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-white/5 transition-smooth">
            <i class="fa-solid fa-phone text-blue-400 w-5 text-center"></i>
            <div>
              <p class="text-xs text-slate-400">Téléphone</p>
              <a id="ui-telephone-link" href="tel:"
                 class="font-semibold text-blue-300 hover:text-blue-200 transition-smooth">—</a>
            </div>
          </div>

          <button type="button" id="btn-programme"
                  class="w-full flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-white/5 transition-smooth text-left">
            <i class="fa-solid fa-chart-pie text-blue-400 w-5 text-center"></i>
            <span id="ui-programme-label">Programme</span>
          </button>

          <button type="button" id="btn-filiere"
                  class="w-full flex items-center gap-3 px-3 py-3 rounded-xl hover:bg-white/5 transition-smooth text-left">
            <i class="fa-solid fa-folder-open text-blue-400 w-5 text-center"></i>
            <span id="ui-filiere-label">Filière</span>
          </button>
        </div>

        <div class="mt-auto pt-8 space-y-2">
          <button type="button" id="btn-delete-account"
                  class="w-full flex items-center gap-3 px-3 py-3 rounded-xl text-rose-300 hover:bg-rose-500/15 transition-smooth border border-rose-400/25">
            <i class="fa-solid fa-user-slash w-5 text-center"></i>
            <span>Supprimer votre compte</span>
          </button>
          <button type="button" id="btn-logout"
                  class="w-full flex items-center gap-3 px-3 py-3 rounded-xl text-red-300 hover:bg-red-500/10 transition-smooth">
            <i class="fa-solid fa-right-from-bracket w-5 text-center"></i>
            <span>Se déconnecter</span>
          </button>
        </div>
      </aside>
      <div id="sidebar-veil" aria-hidden="true"></div>

      <!-- ===== CONTENU PRINCIPAL ===== -->
      <main id="dashboard-main" class="flex-1 bg-[#eef2f7] overflow-y-auto p-6 lg:p-8">
        <div id="mobile-topbar">
          <div class="mob-left">
            <button type="button" id="btn-sidebar-open" aria-label="Ouvrir le menu" aria-controls="sidebar" aria-expanded="false">
              <i class="fa-solid fa-bars"></i>
            </button>
            <div class="min-w-0">
              <p class="mob-brand">Paisible Fly</p>
              <p class="mob-sub">Menu · profil & options</p>
            </div>
          </div>
          <p id="mobile-dossier-chip" class="text-[11px] font-extrabold text-blue-700 bg-blue-50 border border-blue-100 rounded-lg px-2 py-1 shrink-0">—</p>
        </div>
        <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
          <div>
            <h1 class="text-3xl font-extrabold text-slate-900">Tableau de Bord</h1>
            <p id="dash-subtitle" class="text-slate-600 mt-1 text-sm md:text-base">
              Si la décision finale est <strong class="text-emerald-600">approuvée</strong>,
              veuillez passez dans le bureau dans <strong class="text-blue-700">72H</strong>
            </p>
          </div>
          <div class="flex items-center gap-2.5 shrink-0" aria-label="Actions tableau de bord">
            <button type="button" id="btn-icon-message" class="dash-icon-btn" title="Messages" aria-label="Messages">
              <i class="fa-solid fa-comment-dots"></i>
              <span id="msg-badge" class="dash-icon-badge is-count" aria-hidden="true">1</span>
            </button>
            <div class="wallet-wrap">
              <button type="button" id="btn-icon-wallet" class="dash-icon-btn" title="Portefeuille" aria-label="Portefeuille"
                      aria-haspopup="dialog" aria-expanded="false" aria-controls="modal-wallet-note">
                <i class="fa-solid fa-wallet"></i>
                <span id="wallet-badge" class="dash-icon-badge is-count" aria-hidden="true">1</span>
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
                <button type="button" class="wallet-opt opt-bureau" data-pay="bureau" role="menuitem">
                  <span class="wo-ico"><i class="fa-solid fa-building"></i></span>
                  <span>Payer au bureau</span>
                </button>
              </div>
            </div>
            <div class="notif-wrap">
              <button type="button" id="btn-icon-notif" class="dash-icon-btn" title="Notifications" aria-label="Notifications"
                      aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-bell"></i>
                <span id="notif-badge" class="dash-icon-badge is-count" aria-hidden="true"></span>
              </button>
              <div id="notif-panel" role="dialog" aria-label="Notifications">
                <div class="notif-head">
                  <h4>Notifications</h4>
                  <button type="button" class="notif-mark" id="notif-mark-read">Tout lu</button>
                </div>
                <div id="notif-list">
                  <div class="notif-empty">Aucune notification pour le moment.</div>
                </div>
              </div>
            </div>
          </div>
        </header>

        <!-- Widgets supérieurs -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
          <div class="card-blue rounded-2xl p-5 text-white shadow-lg transition-smooth hover:scale-[1.02]">
            <div class="flex items-start justify-between">
              <div>
                <p class="text-xs uppercase tracking-wider text-white/80">N° Dossier</p>
                <p id="ui-dossier" class="text-2xl font-bold mt-1">B-XXX-XXX</p>
                <p class="text-xs text-white/70 mt-2">Identifiant unique candidat</p>
              </div>
              <div class="w-11 h-11 rounded-xl bg-white/20 flex items-center justify-center">
                <i class="fa-solid fa-folder-open text-xl"></i>
              </div>
            </div>
          </div>

          <div class="card-green rounded-2xl p-5 text-white shadow-lg transition-smooth hover:scale-[1.02]">
            <div class="flex items-start justify-between">
              <div>
                <p class="text-xs uppercase tracking-wider text-white/80">Diagnostic du profil</p>
                <p id="ui-orga-ratio" class="text-2xl font-bold mt-1">—%</p>
                <p id="ui-orga-sub" class="text-xs text-white/70 mt-2">Analyse automatique du profil</p>
              </div>
              <div class="w-11 h-11 rounded-xl bg-white/20 flex items-center justify-center">
                <i class="fa-solid fa-chart-pie text-xl"></i>
              </div>
            </div>
          </div>

          <div class="card-purple rounded-2xl p-5 text-white shadow-lg transition-smooth hover:scale-[1.02]">
            <div class="flex items-start justify-between">
              <div>
                <p class="text-xs uppercase tracking-wider text-white/80">Décision</p>
                <p id="ui-decision" class="text-2xl font-bold mt-1 flex items-center gap-2">
                  <i class="fa-solid fa-medal"></i>
                  <span>—</span>
                </p>
                <p id="ui-decision-sub" class="text-xs text-white/70 mt-2">Statut final du dossier</p>
              </div>
              <div class="w-11 h-11 rounded-xl bg-white/20 flex items-center justify-center">
                <i class="fa-solid fa-award text-xl"></i>
              </div>
            </div>
          </div>
        </div>

        <!-- Graphiques -->
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 mb-6">
          <!-- Aperçu du profil + chrono -->
          <div class="bg-navy-900 rounded-2xl p-5 shadow-xl text-white">
            <h3 class="text-sm font-bold tracking-wide text-slate-300 mb-4">APERÇU DU PROFIL</h3>
            <div class="flex flex-col sm:flex-row gap-5 items-center">
              <div class="relative w-44 h-44 shrink-0">
                <canvas id="chart-gauge"></canvas>
                <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                  <span id="ui-gauge-pct" class="text-3xl font-extrabold">0%</span>
                </div>
              </div>
              <div class="flex-1 w-full space-y-4">
                <!-- Chronomètre -->
                <div id="chrono-box" class="rounded-xl bg-emerald-500 px-4 py-3 text-center shadow-lg transition-smooth">
                  <p id="chrono-label" class="text-[11px] font-bold tracking-wider uppercase">Passez au bureau avant</p>
                  <p id="chrono-display" class="text-2xl font-extrabold tracking-widest mt-1">72 : 30 : 00</p>
                  <div class="flex justify-between text-[10px] mt-1 opacity-90 px-2">
                    <span>HEURES</span><span>MINUTES</span><span>SECONDES</span>
                  </div>
                </div>
                <ul class="grid grid-cols-1 gap-1.5 text-xs text-slate-300">
                  <li class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-red-500"></span> Faible</li>
                  <li class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-emerald-600"></span> Capacité optimale</li>
                  <li class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-lime-400"></span> Maîtrise moyenne</li>
                  <li class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-emerald-300"></span> Capacité écrite normale</li>
                </ul>
              </div>
            </div>
          </div>

          <!-- Graphique du profil (courbe) -->
          <div class="bg-navy-900 rounded-2xl p-5 shadow-xl text-white">
            <h3 class="text-sm font-bold tracking-wide text-slate-300 mb-4">GRAPHIQUE DU PROFIL</h3>
            <div class="h-64 relative" id="chart-line-wrap">
              <canvas id="chart-line"></canvas>
            </div>
          </div>
        </div>

        <!-- Bannière téléchargement -->
        <div class="bg-white rounded-2xl shadow-lg p-5 flex flex-col md:flex-row items-center gap-4 justify-between">
          <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-full bg-blue-600 text-white flex items-center justify-center shadow-md shrink-0">
              <i class="fa-solid fa-trophy text-xl"></i>
            </div>
            <p id="ui-banner-text" class="text-slate-700 font-medium">
              Continuez votre excellent travail ! Votre dossier est en bonne voie.
            </p>
          </div>
          <button type="button" id="btn-download"
                  class="shrink-0 rounded-xl bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-500 hover:to-blue-600 text-white font-bold px-6 py-3.5 flex items-center gap-2 shadow-lg transition-smooth">
            <i class="fa-solid fa-download"></i>
            Télécharger résultat
          </button>
        </div>
      </main>
    </div>
  </section>

  <!-- ============================================================
       ÉCRAN DÉVERROUILLAGE PROFIL (glassmorphism sur le dashboard)
       ============================================================ -->
  <div id="screen-unlock" aria-hidden="true">
    <div class="unlock-veil" aria-hidden="true"></div>
    <div class="unlock-card" role="dialog" aria-labelledby="unlock-title">
      <div class="unlock-badge" aria-hidden="true">
        <i class="fa-solid fa-lock"></i>
      </div>
      <h2 id="unlock-title" class="unlock-title">
        DÉVERROUILLAGE<br /><span>PROFIL</span>
      </h2>
      <p class="unlock-sub">
        Veuillez insérer votre code PIN à 3 chiffres pour déverrouiller votre profil.
      </p>

      <form id="unlock-form" autocomplete="off">
        <div class="unlock-field">
          <label class="unlock-label" for="unlock-pin">PIN</label>
          <span class="ico-left"><i class="fa-solid fa-lock"></i></span>
          <input id="unlock-pin" name="pin" type="password" required
                 placeholder="XXX" maxlength="3" inputmode="numeric"
                 pattern="\d{3}" autocomplete="one-time-code" />
          <button type="button" class="ico-right" id="unlock-pin-toggle" aria-label="Afficher le PIN">
            <i class="fa-solid fa-eye-slash" id="unlock-pin-eye"></i>
          </button>
        </div>

        <a class="unlock-forgot"
           id="unlock-forgot-pin"
           href="https://wa.me/12063363620?text=Bonjour%20Paisible%20Fly%2C%20je%20viens%20d%27essayer%20d%27acc%C3%A9der%20%C3%A0%20mon%20profil%20mais%20je%20n%27ai%20plus%20d%27acc%C3%A8s.%20Veuillez%20m%27indiquer%20la%20d%C3%A9marche%20%C3%A0%20suivre%2C%20s%27il%20vous%20pla%C3%AEt."
           target="_blank"
           rel="noopener noreferrer">Code pin oublié ?</a>

        <button type="submit" class="unlock-btn" id="btn-unlock">
          <i class="fa-solid fa-lock"></i>
          <span>DÉVERROUILLER</span>
        </button>

        <p id="unlock-warn" class="unlock-warn" role="alert"></p>
      </form>

      <div class="unlock-actions">
        <div class="unlock-wallet-wrap">
          <button type="button" id="btn-unlock-wallet" class="unlock-action-btn unlock-action-wallet"
                  aria-expanded="false" aria-haspopup="dialog" aria-controls="modal-unlock-note">
            <i class="fa-solid fa-unlock-keyhole"></i>
            <span>Débloquer votre compte</span>
          </button>
          <div id="unlock-wallet-menu" role="menu" aria-label="Modes de paiement">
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
            <button type="button" class="wallet-opt opt-bureau" data-pay="bureau" role="menuitem">
              <span class="wo-ico"><i class="fa-solid fa-building"></i></span>
              <span>Payer au bureau</span>
            </button>
          </div>
        </div>
        <button type="button" id="btn-unlock-logout" class="unlock-action-btn unlock-action-logout">
          <i class="fa-solid fa-right-from-bracket"></i>
          <span>Se déconnecter</span>
        </button>
      </div>

      <div class="unlock-divider">OU</div>
      <p class="unlock-social-title">SUIVEZ-NOUS</p>
      <div class="unlock-socials">
        <a class="social-orb fb" href="https://www.facebook.com/share/18wJabAkjM/?mibextid=wwXIfr"
           target="_blank" rel="noopener noreferrer" aria-label="Facebook" title="Facebook">
          <i class="fa-brands fa-facebook-f"></i>
        </a>
        <a class="social-orb wa" href="https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22"
           target="_blank" rel="noopener noreferrer" aria-label="WhatsApp" title="WhatsApp">
          <i class="fa-brands fa-whatsapp"></i>
        </a>
        <a class="social-orb tt" href="https://tiktok.com/@paisible_fly"
           target="_blank" rel="noopener noreferrer" aria-label="TikTok" title="TikTok">
          <i class="fa-brands fa-tiktok"></i>
        </a>
        <a class="social-orb ig" href="https://instagram.com/paisible.fly"
           target="_blank" rel="noopener noreferrer" aria-label="Instagram" title="Instagram">
          <i class="fa-brands fa-instagram"></i>
        </a>
      </div>
    </div>
  </div>

  <!-- Note importante avant paiement (déblocage compte) -->
  <div id="modal-unlock-note" aria-hidden="true" role="dialog" aria-labelledby="unlock-note-title">
    <div class="unlock-note-veil" id="unlock-note-veil"></div>
    <div class="unlock-note-card">
      <div class="unlock-note-top">
        <div class="unlock-note-badge">
          <i class="fa-solid fa-triangle-exclamation"></i>
          Attention
        </div>
        <h3 id="unlock-note-title">Note <span>importante</span></h3>
        <div class="unlock-note-amount">
          <i class="fa-solid fa-file-invoice-dollar"></i>
          Frais de dossier : <strong>20 $</strong>
        </div>
      </div>
      <div class="unlock-note-body">
        <p class="unlock-note-lead">
          Votre compte a été bloqué en raison du non-paiement de vos frais de dossier de 20 $.
        </p>
        <p>
          Si vous ne résidez pas à Kinshasa, veuillez utiliser cette méthode pour débloquer votre compte.
          Cela vous permettra de recevoir automatiquement votre Module de Bourse d'Études et de débuter
          vos démarches administratives pour votre prochaine destination en Europe.
        </p>
        <p>
          Si vous êtes à Kinshasa, vous pouvez également utiliser cette méthode en ligne si vous ne
          souhaitez pas vous déplacer au bureau pour effectuer le déblocage.
        </p>
        <p class="unlock-note-nb">
          <strong>NB :</strong>
          Une fois votre compte restreint, le système vous accorde un délai de 24 heures pour le débloquer.
          Passé ce délai, le compte sera bloqué définitivement et votre demande de bourse approuvée sera annulée.
        </p>
      </div>
      <div class="unlock-note-actions">
        <button type="button" class="unlock-note-accept" id="btn-unlock-note-accept">
          <i class="fa-solid fa-check"></i>
          Accepter et continuer
        </button>
        <button type="button" class="unlock-note-cancel" id="btn-unlock-note-cancel">
          Annuler
        </button>
      </div>
    </div>
  </div>

  <!-- Note importante — icône portefeuille (frais 20 $ / 72 h) -->
  <div id="modal-wallet-note" aria-hidden="true" role="dialog" aria-labelledby="wallet-note-title">
    <div class="unlock-note-veil" id="wallet-note-veil"></div>
    <div class="unlock-note-card">
      <div class="unlock-note-top">
        <div class="unlock-note-badge">
          <i class="fa-solid fa-wallet"></i>
          Portefeuille
        </div>
        <h3 id="wallet-note-title">Note <span>importante</span></h3>
        <div class="unlock-note-amount">
          <i class="fa-solid fa-file-invoice-dollar"></i>
          Frais d'ouverture : <strong>20 $</strong>
        </div>
      </div>
      <div class="unlock-note-body">
        <p class="unlock-note-lead">
          Votre compte est actif pour une durée de 72 heures. Veuillez passer à nos bureaux pour régler vos frais d'ouverture de 20 $ afin de maintenir votre compte actif au-delà de ce délai.
        </p>
        <p>
          Si vous ne résidez pas à Kinshasa, veuillez utiliser cette méthode en ligne. Cela vous permettra de recevoir automatiquement votre Module de Bourse d'Études et de débuter vos démarches administratives pour votre prochaine destination en Europe.
        </p>
        <p>
          Si vous êtes à Kinshasa, vous pouvez également utiliser cette méthode en ligne si vous ne souhaitez pas vous déplacer pour confirmer la continuité de vos démarches, sachant que les bourses disponibles sont entièrement prises en charge.
        </p>
        <p class="unlock-note-nb">
          <strong>NB :</strong>
          Dès que le compte à rebours prendra fin, votre compte sera verrouillé. Une fois verrouillé, vous disposerez de 24 heures pour le débloquer avant qu'il ne soit définitivement désactivé et que vous ne receviez un e-mail d'annulation de votre bourse.
        </p>
      </div>
      <div class="unlock-note-actions">
        <button type="button" class="unlock-note-accept" id="btn-wallet-note-accept">
          <i class="fa-solid fa-check"></i>
          Accepter et continuer
        </button>
        <button type="button" class="unlock-note-cancel" id="btn-wallet-note-cancel">
          Annuler
        </button>
      </div>
    </div>
  </div>

  <!-- Modale infos -->
  <div id="modal" class="hidden fixed inset-0 z-[90] items-center justify-center p-4">
    <div class="modal-backdrop absolute inset-0" id="modal-backdrop"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl max-w-md w-full p-6 transition-smooth">
      <button type="button" id="modal-close" class="absolute top-3 right-3 text-slate-400 hover:text-slate-700">
        <i class="fa-solid fa-xmark text-xl"></i>
      </button>
      <h3 id="modal-title" class="text-lg font-bold text-[#0b3d6e] mb-2">Information</h3>
      <p id="modal-body" class="text-slate-600 text-sm leading-relaxed"></p>
    </div>
  </div>

  <!-- Modal MESSAGE (icône comment) -->
  <div id="modal-message" aria-hidden="true" role="dialog" aria-labelledby="msg-title">
    <div class="msg-veil" id="msg-veil"></div>
    <div class="msg-card">
      <button type="button" class="msg-close" id="msg-close" aria-label="Fermer">
        <i class="fa-solid fa-xmark"></i>
      </button>
      <div class="msg-hero" aria-hidden="true">
        <i class="fa-solid fa-comment-dots"></i>
      </div>
      <h2 id="msg-title" class="msg-title">MESSAGE</h2>
      <p class="msg-sub">Veuillez nous envoyé les documents demandé en respectant le délai.</p>

      <div class="msg-input-wrap">
        <span class="msg-input-icon" aria-hidden="true">
          <i class="fa-solid fa-message"></i>
        </span>
        <div id="msg-admin-text" class="is-empty">Chargement du message…</div>
      </div>

      <div class="msg-docs" id="msg-docs" aria-label="Documents à télécharger"></div>

      <div id="msg-reply-wrap">
        <label class="block text-xs font-semibold text-slate-500 mb-1.5 uppercase tracking-wide">Votre réponse écrite</label>
        <textarea id="msg-reply" maxlength="1000" placeholder="Écrivez votre réponse ici..."></textarea>
      </div>

      <div class="msg-drop" id="msg-drop" tabindex="0" role="button" aria-label="Déposer un fichier">
        <div class="msg-drop-cloud"><span><i class="fa-solid fa-cloud-arrow-up"></i></span></div>
        <p class="msg-drop-title">
          Glissez-déposez votre fichier ici ou
          <span class="msg-drop-browse" id="msg-browse">parcourir</span>
        </p>
        <p class="msg-drop-meta">
          Types de fichiers pris en charge : JPG, PNG, GIF, TIFF, PDF<br />
          Taille maximale du fichier : <strong>20 Mo</strong>
        </p>
        <div class="msg-file-chip" id="msg-file-chip">
          <i class="fa-solid fa-paperclip"></i>
          <span id="msg-file-name">Aucun fichier</span>
          <button type="button" id="msg-file-clear" class="text-red-500 hover:text-red-600" aria-label="Retirer le fichier" title="Retirer">
            <i class="fa-solid fa-xmark"></i>
          </button>
        </div>
        <input type="file" id="msg-file" class="hidden" accept=".jpg,.jpeg,.png,.gif,.tif,.tiff,.pdf,image/jpeg,image/png,image/gif,image/tiff,application/pdf" />
      </div>

      <button type="button" id="msg-send" class="msg-send is-hidden">
        <i class="fa-solid fa-paper-plane"></i>
        <span>ENVOYÉ</span>
      </button>
      <p id="msg-ticket-done">Ce ticket a déjà été traité, impossible de répondre à nouveau.</p>
    </div>
  </div>

  <!-- Modal PAIEMENT MOBILE -->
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

  <!-- Modal PAIEMENT BUREAU LOCAL -->
  <div id="modal-pay-bureau" aria-hidden="true" role="dialog" aria-labelledby="pay-bureau-title">
    <div class="pay-veil" id="pay-bureau-veil"></div>
    <div class="pay-panel">
      <button type="button" class="pay-close" id="pay-bureau-close" aria-label="Fermer">
        <i class="fa-solid fa-xmark"></i>
      </button>
      <h2 id="pay-bureau-title" class="pay-title">Payer au <span class="pay-title-accent" style="color:#2563eb">bureau</span></h2>
      <p class="pay-sub">Déposez vos frais de dossier au bureau local, puis envoyez votre reçu.</p>

      <div class="pay-plans">
        <form class="pay-card plan-platinum" data-plan="platinum" data-method="bureau" novalidate>
          <h3>PLATINUM</h3>
          <div class="pay-pricebar">
            <span class="amt">$20</span>
            <span class="divider" aria-hidden="true"></span>
            <span class="method">
              <span class="pay-ico-building" aria-hidden="true"><i class="fa-solid fa-building"></i></span>
              Bureau Local
            </span>
          </div>
          <div class="pay-field">
            <label for="pay-plat-nom">Nom du déposant</label>
            <input id="pay-plat-nom" name="nom_compte" type="text" required placeholder="Keyna Lundvall" autocomplete="name" />
          </div>
          <div class="pay-field">
            <label for="pay-plat-num">Numéro de reçu</label>
            <input id="pay-plat-num" name="numero" type="text" required placeholder="N°" autocomplete="off" />
          </div>
          <div class="pay-field">
            <label for="pay-plat-file">Preuve de paiement</label>
            <label class="pay-file" id="pay-plat-file-label">
              <i class="fa-regular fa-file-lines"></i>
              <span class="pay-file-text">Joindre un fichier</span>
              <input id="pay-plat-file" name="preuve" type="file" required accept=".jpg,.jpeg,.png,.gif,.pdf,image/*,application/pdf" />
            </label>
          </div>
          <button type="submit" class="pay-submit">Envoyer <i class="fa-solid fa-chevron-right"></i></button>
        </form>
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

  <!-- Toast -->
  <div id="toast" class="hidden fixed bottom-6 right-6 z-[110] max-w-sm bg-navy-900 text-white px-5 py-3 rounded-xl shadow-2xl text-sm"></div>

  <!-- Assistant conversation (visible sur dashboard uniquement) -->
  <div id="pf-assist-root" aria-hidden="true">
    <div id="pf-assist-panel" role="dialog" aria-labelledby="pf-assist-title" aria-hidden="true">
      <div class="pf-assist-head">
        <div class="pf-assist-avatar" aria-hidden="true"><i class="fa-solid fa-headset"></i></div>
        <div>
          <h3 id="pf-assist-title">Keyna Lundvall</h3>
          <p>Assistante virtuelle · Paisible Fly Agency</p>
        </div>
        <button type="button" class="pf-assist-close" id="pf-assist-close" aria-label="Fermer">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <div class="pf-assist-chips" id="pf-assist-chips">
        <button type="button" class="pf-assist-chip" data-q="rdv">Rendez-vous</button>
        <button type="button" class="pf-assist-chip" data-q="bureau">Bureau</button>
        <button type="button" class="pf-assist-chip" data-q="contact">Contacts</button>
        <button type="button" class="pf-assist-chip" data-q="horaires">Horaires</button>
        <button type="button" class="pf-assist-chip" data-q="paiement">Paiement</button>
        <button type="button" class="pf-assist-chip" data-q="horskin">Hors Kinshasa</button>
        <button type="button" class="pf-assist-chip" data-q="chrono">Chrono</button>
      </div>
      <div class="pf-assist-messages" id="pf-assist-messages"></div>
      <div class="pf-assist-typing" id="pf-assist-typing" aria-live="polite">
        <span>Keyna écrit</span>
        <span class="dots" aria-hidden="true"><i></i><i></i><i></i></span>
      </div>
      <form class="pf-assist-foot" id="pf-assist-form" autocomplete="off">
        <input id="pf-assist-input" type="text" maxlength="400" placeholder="Écrivez votre question…" />
        <button type="submit" class="pf-assist-send" aria-label="Envoyer">
          <i class="fa-solid fa-paper-plane"></i>
        </button>
      </form>
    </div>
    <button type="button" id="pf-assist-fab" aria-label="Ouvrir l’assistance" title="Assistance">
      <i class="fa-solid fa-headset" id="pf-assist-fab-ico"></i>
    </button>
  </div>

  <script>
  /* ==========================================================================
     APPLICATION — Connexion Étudiant & Tableau de Bord Paisible Fly
     Routage interne via classes screen-hidden / screen-visible
     ========================================================================== */

  (function () {
    'use strict';

    /* ---------- Constantes & endpoints ---------- */
    const API_VERIFY_CANDIDATES = [
      'api/verifier-dossier.php',
      './api/verifier-dossier.php',
      '/api/verifier-dossier.php',
      'verifier-dossier.php'
    ];
    const API_OTP_CANDIDATES = [
      'api/otp-login.php',
      './api/otp-login.php',
      '/api/otp-login.php'
    ];
    let pendingOtpSession = null;
    let otpChallengeId = '';
    const PF_SESSION_VERSION = 10;
    const PF_SESSION_KEY = 'pf_session';
    const PF_QR_VERSION = 5; /* QR texte simple */

    function savePfSession(d) {
      if (!d || typeof d !== 'object') return;
      d._pf_version = PF_SESSION_VERSION;
      const json = JSON.stringify(d);
      try { localStorage.setItem(PF_SESSION_KEY, json); } catch (_) {}
      try { sessionStorage.setItem(PF_SESSION_KEY, json); } catch (_) {}
    }
    function loadPfSession() {
      try {
        let raw = localStorage.getItem(PF_SESSION_KEY);
        if (!raw) raw = sessionStorage.getItem(PF_SESSION_KEY);
        if (!raw) return null;
        const d = JSON.parse(raw);
        if (!d || d._pf_version !== PF_SESSION_VERSION || !d.dossier) {
          clearPfSession();
          return null;
        }
        return d;
      } catch (_) {
        return null;
      }
    }
    function clearPfSession() {
      try { localStorage.removeItem(PF_SESSION_KEY); } catch (_) {}
      try { sessionStorage.removeItem(PF_SESSION_KEY); } catch (_) {}
    }
    function endSessionRestoring() {
      try { document.documentElement.classList.remove('pf-restoring'); } catch (_) {}
    }
    function sleep(ms) {
      return new Promise((resolve) => setTimeout(resolve, ms));
    }
    const PCT_DOSSIER_DEFAUT = 50;
    const API_MAIL_CANDIDATES = [
      'api/send-resultat.php',
      'send-resultat.php',
      '/api/send-resultat.php'
    ];
    const API_MAIL_CONNEXION_CANDIDATES = [
      'api/mail-connexion.php',
      './api/mail-connexion.php',
      '/api/mail-connexion.php'
    ];
    const API_UNLOCK_CANDIDATES = [
      'api/unlock-profil.php',
      './api/unlock-profil.php',
      '/api/unlock-profil.php'
    ];
    const API_MSG_CANDIDATES = [
      '/msg-api.php',
      '/msg-api',
      'msg-api.php',
      './msg-api.php',
      '/api/pf-msg-api.php',
      'api/pf-msg-api.php',
      './api/pf-msg-api.php'
    ];
    const API_PHOTO_CANDIDATES = [
      '/update-photo-dossier',
      '/update-photo-dossier.php',
      'update-photo-dossier.php',
      './update-photo-dossier.php',
      '/api/update-photo-dossier',
      '/api/update-photo-dossier.php',
      'api/update-photo-dossier.php',
      './api/update-photo-dossier.php'
    ];
    const API_PAY_MOBILE_CANDIDATES = [
      '/paiement-mobile',
      '/paiement-mobile.php',
      'paiement-mobile.php',
      './paiement-mobile.php',
      '/api/paiement-mobile',
      '/api/paiement-mobile.php',
      'api/paiement-mobile.php',
      './api/paiement-mobile.php'
    ];
    const API_NOTIF_CANDIDATES = [
      '/notif-feed',
      '/notif-feed.php',
      'notif-feed.php',
      './notif-feed.php',
      '/api/notif-feed',
      '/api/notif-feed.php',
      'api/notif-feed.php',
      './api/notif-feed.php'
    ];
    let API_MAIL = API_MAIL_CANDIDATES[0];
    let API_MAIL_CONNEXION = API_MAIL_CONNEXION_CANDIDATES[0];
    let API_UNLOCK = API_UNLOCK_CANDIDATES[0];
    let API_MSG = API_MSG_CANDIDATES[0];
    let API_PHOTO = API_PHOTO_CANDIDATES[0];
    let API_PAY_MOBILE = API_PAY_MOBILE_CANDIDATES[0];
    let API_NOTIF = API_NOTIF_CANDIDATES[0];
    let notifItemsCache = [];
    let notifPollTimer = null;
    const IMG_LOGO   = 'https://paisiblefly.com/LR.png';
    const IMG_FR     = 'https://paisiblefly.com/FR.jpg';
    const IMG_SIGN   = 'https://paisiblefly.com/S.jpg';
    /* Modèle PDF — nom versionné pour forcer le nouveau fichier (évite cache Hostinger) */
    const TEMPLATE_LETTER_CANDIDATES = [
      'templates/lettre_approbation_bourse.pdf',
      './templates/lettre_approbation_bourse.pdf',
      '/templates/lettre_approbation_bourse.pdf',
      'templates/lettre_approbation_v2.pdf',
      'templates/lettre_approbation.pdf'
    ];
    const RDV_URL    = 'https://paisiblefly.com/rendez-vous';
    const CHRONO_MS  = (72 * 3600 + 30 * 60) * 1000; // 72h30
    const CHRONO_POST_PAY_MS = (720 * 3600 + 30 * 60) * 1000; // 720h30 ≈ 30 jours
    const STORAGE_PREFIX = 'pf_chrono_v2_';
    const CHRONO_MODE_PREFIX = 'pf_chrono_mode_v1_';
    const LOCK_PREFIX = 'pf_lock_v1_';
    const UNLOCK_COOLDOWN_MS = 30 * 60 * 1000; /* 30 minutes après 3 échecs */
    const UNLOCK_WARN =
      'Attention cher utilisateur, après 3 tentatives infructueuses, votre profil sera bloqué pendant 30 minutes.';
    const UNLOCK_BLOCKED_MSG =
      'Trop de tentatives. Votre profil est temporairement bloqué pendant 30 minutes.';

    /** Session courante (données dynamiques) */
    let session = null;
    let gaugeChart = null;
    let lineChart = null;
    let chronoTimer = null;
    let unlockUiOpen = false;
    let unlockCooldownTimer = null;
    let API_VERIFY = API_VERIFY_CANDIDATES[0];

    /* Chrono local → sync serveur (admin lit la même fin) */
    function localChronoEndMs(dossier) {
      try {
        const raw = localStorage.getItem(chronoKey(dossier));
        const n = parseInt(raw || '0', 10);
        return (!isNaN(n) && n > 0) ? n : 0;
      } catch (_) {
        return 0;
      }
    }

    /* Essaie plusieurs chemins API jusqu'à trouver le bon */
    async function callVerifyApi(email, dossier) {
      let lastErr = null;
      const chronoEndMs = localChronoEndMs(dossier);
      const payload = { email, mail: email, dossier };
      if (chronoEndMs > 0) {
        payload.chrono_end_ms = chronoEndMs;
        try { payload.chrono_ends_at = new Date(chronoEndMs).toISOString(); } catch (_) {}
      }
      for (const url of API_VERIFY_CANDIDATES) {
        try {
          const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          });
          const ct = (res.headers.get('content-type') || '').toLowerCase();
          let data = null;
          if (ct.indexOf('json') !== -1) {
            data = await res.json().catch(() => null);
          } else {
            const text = await res.text();
            try { data = JSON.parse(text); } catch (_) { data = null; }
          }
          /* Accepter uniquement la vraie API de vérification (évite set-pourcentage / inspect) */
          if (data && typeof data === 'object' && Object.prototype.hasOwnProperty.call(data, 'success')) {
            API_VERIFY = url;
            return { res, data };
          }
          /* Autre JSON (ex. "Clé invalide" d'un mauvais fichier) → essayer le chemin suivant */
          if (data && data.message === 'Clé invalide') {
            lastErr = new Error('Mauvais fichier PHP (set-pourcentage/inspect). Remplacez api/verifier-dossier.php');
            continue;
          }
          /* 404 HTML = mauvais chemin, on essaie le suivant */
          if (res.status === 404) {
            lastErr = new Error('Introuvable: ' + url);
            continue;
          }
          lastErr = new Error('Réponse invalide depuis ' + url);
        } catch (e) {
          lastErr = e;
        }
      }
      throw lastErr || new Error(
        'Fichier api/verifier-dossier.php introuvable sur le serveur. Uploadez-le dans public_html/api/ sur Hostinger.'
      );
    }

    async function callOtpApi(payload) {
      let lastErr = null;
      for (const url of API_OTP_CANDIDATES) {
        try {
          const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload || {}),
            credentials: 'same-origin',
            cache: 'no-store'
          });
          const ct = (res.headers.get('content-type') || '').toLowerCase();
          let data = null;
          if (ct.indexOf('json') !== -1) {
            data = await res.json().catch(() => null);
          } else {
            const text = await res.text();
            try { data = JSON.parse(text); } catch (_) { data = null; }
          }
          if (data && typeof data === 'object' && Object.prototype.hasOwnProperty.call(data, 'success')) {
            return { res, data };
          }
          if (res.status === 404) {
            lastErr = new Error('Introuvable: ' + url);
            continue;
          }
          lastErr = new Error((data && data.message) || ('Réponse OTP invalide depuis ' + url));
        } catch (e) {
          lastErr = e;
        }
      }
      throw lastErr || new Error('api/otp-login.php introuvable. Déployez le fichier sur le serveur.');
    }

    /* ---------- Références DOM ---------- */
    const $ = (id) => document.getElementById(id);
    const screenLogin = $('screen-login');
    const screenDash  = $('screen-dashboard');
    const loading     = $('loading-overlay');

    /* ---------- Vidéo de fond : lecture forcée ---------- */
    (function forceLoginVideo() {
      const video = $('login-bg-video');
      if (!video) return;
      video.muted = true;
      video.loop = true;
      video.playsInline = true;
      const play = () => video.play().catch(() => {});
      video.addEventListener('loadeddata', play);
      play();
    })();

    /* ---------- Formatage N° Dossier B-XXX-XXX ---------- */
    const inputDossier = $('input-dossier');
    inputDossier.addEventListener('input', function () {
      let v = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
      if (v.startsWith('B')) v = v.slice(1);
      v = v.replace(/\D/g, '').slice(0, 6);
      let out = 'B';
      if (v.length > 0) out += '-' + v.slice(0, 3);
      if (v.length > 3) out += '-' + v.slice(3);
      this.value = out === 'B' ? '' : out;
    });

    /* ---------- Affichage écrans ---------- */
    function showLogin() {
      hideUnlockScreen();
      screenDash.classList.remove('screen-visible');
      screenDash.classList.add('screen-hidden');
      screenLogin.classList.remove('screen-hidden');
      screenLogin.classList.add('screen-visible');
      stopChrono();
      destroyCharts();
      /* Sauver le chat du dossier courant AVANT de vider la session */
      if (typeof setAssistVisible === 'function') setAssistVisible(false);
      session = null;
    }

    function showDashboard() {
      screenLogin.classList.remove('screen-visible');
      screenLogin.classList.add('screen-hidden');
      screenDash.classList.remove('screen-hidden');
      screenDash.classList.add('screen-visible');
      startNotifPolling();
      refreshNotifFeed().catch(() => {});
      try { updateChronoLabel(session && session.dossier); } catch (_) {}
      /* Recharge l’historique Keyna lié UNIQUEMENT à ce N° dossier */
      if (typeof setAssistVisible === 'function') setAssistVisible(true);
      if (typeof closeStudentSidebar === 'function') closeStudentSidebar();
    }

    function openStudentSidebar() {
      const side = $('sidebar');
      const veil = $('sidebar-veil');
      const btn = $('btn-sidebar-open');
      if (side) side.classList.add('is-open');
      if (veil) {
        veil.classList.add('is-on');
        veil.setAttribute('aria-hidden', 'false');
      }
      if (btn) btn.setAttribute('aria-expanded', 'true');
      try { document.body.style.overflow = 'hidden'; } catch (_) {}
    }
    function closeStudentSidebar() {
      const side = $('sidebar');
      const veil = $('sidebar-veil');
      const btn = $('btn-sidebar-open');
      if (side) side.classList.remove('is-open');
      if (veil) {
        veil.classList.remove('is-on');
        veil.setAttribute('aria-hidden', 'true');
      }
      if (btn) btn.setAttribute('aria-expanded', 'false');
      try {
        if (!$('screen-unlock') || !$('screen-unlock').classList.contains('is-open')) {
          document.body.style.overflow = '';
        }
      } catch (_) {}
    }
    (function initStudentSidebarMobile() {
      const openBtn = $('btn-sidebar-open');
      const closeBtn = $('btn-sidebar-close');
      const veil = $('sidebar-veil');
      if (openBtn) openBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openStudentSidebar();
      });
      if (closeBtn) closeBtn.addEventListener('click', function (e) {
        e.preventDefault();
        closeStudentSidebar();
      });
      if (veil) veil.addEventListener('click', closeStudentSidebar);
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeStudentSidebar();
      });
      ['btn-details', 'btn-programme', 'btn-filiere', 'btn-logout', 'btn-delete-account'].forEach(function (id) {
        const el = $(id);
        if (!el) return;
        el.addEventListener('click', function () {
          if (window.matchMedia && window.matchMedia('(max-width: 1024px)').matches) {
            closeStudentSidebar();
          }
        });
      });
      window.addEventListener('resize', function () {
        if (window.matchMedia && window.matchMedia('(min-width: 1025px)').matches) {
          closeStudentSidebar();
        }
      });
    })();

    function setLoading(on, title, tip) {
      const titleEl = $('loading-title');
      const tipEl = $('loading-tip');
      if (on) {
        if (titleEl) titleEl.textContent = title || 'Welcome';
        if (tipEl) tipEl.textContent = tip || 'Veuillez patienter un moment...';
      }
      loading.classList.toggle('hidden', !on);
    }

    /* ---------- Modale & toast ---------- */
    function openModal(title, body) {
      $('modal-title').textContent = title;
      $('modal-body').textContent = body;
      $('modal').classList.remove('hidden');
      $('modal').classList.add('flex');
    }
    function closeModal() {
      $('modal').classList.add('hidden');
      $('modal').classList.remove('flex');
    }
    $('modal-close').addEventListener('click', closeModal);
    $('modal-backdrop').addEventListener('click', closeModal);

    function toast(msg, ms = 3200) {
      const t = $('toast');
      t.textContent = msg;
      t.classList.remove('hidden');
      clearTimeout(t._tid);
      t._tid = setTimeout(() => t.classList.add('hidden'), ms);
    }

    /* ---------- Modal MESSAGE (admin → candidat + envoi docs) ---------- */
    const MSG_MAX_BYTES = 20 * 1024 * 1024;
    const MSG_OK_EXT = ['jpg', 'jpeg', 'png', 'gif', 'tif', 'tiff', 'pdf'];
    let msgSelectedFile = null;
    let msgTicketClosed = false;

    function setMsgBadge(count) {
      const badge = $('msg-badge');
      if (!badge) return;
      const n = parseInt(count, 10) || 0;
      if (n > 0) {
        badge.textContent = String(n > 9 ? '9+' : n);
        badge.classList.add('is-on');
      } else {
        badge.classList.remove('is-on');
      }
    }

    async function refreshMsgBadge() {
      if (!session || !session.dossier || !(session.email || '').trim()) {
        setMsgBadge(0);
        return;
      }
      try {
        await resolveMsgApi();
        const q = 'action=read&dossier=' + encodeURIComponent(session.dossier)
          + '&email=' + encodeURIComponent(session.email || '');
        const res = await fetch(API_MSG + '?' + q, { method: 'GET', cache: 'no-store' });
        const text = await res.text();
        let data = null;
        try { data = JSON.parse(text); } catch (_) {}
        if (data && data.success) {
          setMsgBadge(data.unread_count || (data.unread ? 1 : 0));
        }
      } catch (_) {}
      refreshNotifFeed().catch(() => {});
    }

    /* ---------- Notifications (cloche) ---------- */
    function notifSeenKey(dossier) {
      return 'pf_notif_seen_v1_' + String(dossier || '').toUpperCase();
    }
    function notifAllReadKey(dossier) {
      return 'pf_notif_all_read_at_v1_' + String(dossier || '').toUpperCase();
    }
    function readNotifSeen(dossier) {
      try {
        const raw = localStorage.getItem(notifSeenKey(dossier));
        const arr = raw ? JSON.parse(raw) : [];
        return Array.isArray(arr) ? arr : [];
      } catch (_) {
        return [];
      }
    }
    function writeNotifSeen(dossier, ids) {
      try {
        const prev = readNotifSeen(dossier);
        const merged = [];
        const seenMap = {};
        prev.concat(ids || []).forEach(function (id) {
          const k = String(id || '');
          if (!k || seenMap[k]) return;
          seenMap[k] = true;
          merged.push(k);
        });
        localStorage.setItem(notifSeenKey(dossier), JSON.stringify(merged.slice(-300)));
      } catch (_) {}
    }
    function readNotifAllReadAt(dossier) {
      try {
        const raw = localStorage.getItem(notifAllReadKey(dossier));
        const t = raw ? Date.parse(raw) : NaN;
        return isNaN(t) ? 0 : t;
      } catch (_) {
        return 0;
      }
    }
    function writeNotifAllReadAt(dossier) {
      try {
        localStorage.setItem(notifAllReadKey(dossier), new Date().toISOString());
      } catch (_) {}
    }
    function setNotifBadge(count) {
      const badge = $('notif-badge');
      if (!badge) return;
      const n = Math.max(0, parseInt(count, 10) || 0);
      if (n > 0) {
        badge.textContent = String(n > 9 ? '9+' : n);
        badge.classList.add('is-on');
        badge.setAttribute('aria-hidden', 'false');
      } else {
        badge.textContent = '';
        badge.classList.remove('is-on');
        badge.setAttribute('aria-hidden', 'true');
      }
    }
    function applyNotifSeenState(items, dossier) {
      const seen = readNotifSeen(dossier);
      const allReadAt = readNotifAllReadAt(dossier);
      return (items || []).map(function (it) {
        const id = String(it.id || '');
        const locallySeen = id !== '' && seen.indexOf(id) >= 0;
        let atTs = 0;
        try {
          atTs = it.at ? Date.parse(it.at) : 0;
          if (isNaN(atTs)) atTs = 0;
        } catch (_) {
          atTs = 0;
        }
        const beforeAllRead = allReadAt > 0 && atTs > 0 && atTs <= allReadAt;
        if (locallySeen || beforeAllRead) {
          it.unread = false;
        } else if (it.unread === true) {
          it.unread = true;
        } else if (it.unread === false) {
          it.unread = false;
        } else {
          /* Nouvel item sans flag → non lu */
          it.unread = true;
        }
        return it;
      });
    }
    function countUnreadNotifs(items) {
      if (!items || !items.length) return 0;
      return items.filter(function (x) { return !!x.unread; }).length;
    }
    function notifIconClass(type) {
      const t = String(type || 'info');
      if (['message', 'docs', 'mail', 'chrono', 'bureau', 'payment', 'lock', 'unlock', 'reminder'].indexOf(t) >= 0) {
        return 't-' + t;
      }
      return 't-info';
    }
    function notifFa(type) {
      const map = {
        message: 'fa-comment-dots',
        docs: 'fa-file-arrow-up',
        mail: 'fa-envelope',
        chrono: 'fa-clock',
        bureau: 'fa-building',
        payment: 'fa-wallet',
        lock: 'fa-lock',
        unlock: 'fa-unlock',
        reminder: 'fa-bell'
      };
      return map[type] || 'fa-circle-info';
    }
    function formatNotifTime(iso) {
      try {
        const d = new Date(iso);
        if (isNaN(d.getTime())) return '';
        const diff = Math.max(0, Date.now() - d.getTime());
        const m = Math.floor(diff / 60000);
        if (m < 1) return 'À l’instant';
        if (m < 60) return 'Il y a ' + m + ' min';
        const h = Math.floor(m / 60);
        if (h < 24) return 'Il y a ' + h + ' h';
        const days = Math.floor(h / 24);
        if (days < 7) return 'Il y a ' + days + ' j';
        return d.toLocaleDateString('fr-FR', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
      } catch (_) {
        return '';
      }
    }
    function renderNotifList(items) {
      const list = $('notif-list');
      if (!list) return;
      if (!items || !items.length) {
        list.innerHTML = '<div class="notif-empty">Aucune notification pour le moment.</div>';
        return;
      }
      list.innerHTML = items.map(function (it) {
        const unread = !!it.unread;
        return '<button type="button" class="notif-item' + (unread ? ' is-unread' : '') + '" data-id="'
          + String(it.id || '').replace(/"/g, '') + '" data-action="' + String(it.action || '').replace(/"/g, '') + '">'
          + '<span class="notif-ico ' + notifIconClass(it.type) + '"><i class="fa-solid ' + notifFa(it.type) + '"></i></span>'
          + '<span><div class="notif-title">' + escapeHtml(it.title || 'Notification') + '</div>'
          + '<div class="notif-body">' + escapeHtml(it.body || '') + '</div>'
          + '<div class="notif-time">' + escapeHtml(formatNotifTime(it.at)) + '</div></span></button>';
      }).join('');
    }
    function escapeHtml(s) {
      return String(s || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }
    async function refreshNotifFeed() {
      if (!session || !session.dossier || !(session.email || '').trim()) {
        setNotifBadge(0);
        renderNotifList([]);
        return;
      }
      let lastErr = null;
      for (const url of API_NOTIF_CANDIDATES) {
        try {
          const q = 'dossier=' + encodeURIComponent(session.dossier)
            + '&email=' + encodeURIComponent(session.email || '');
          const res = await fetch(url + '?' + q, { method: 'GET', cache: 'no-store' });
          if (res.status === 404) {
            lastErr = new Error('404');
            continue;
          }
          const data = await res.json().catch(() => null);
          if (!data || !data.success) {
            lastErr = new Error((data && data.message) || 'Erreur notif');
            if (res.status !== 404) break;
            continue;
          }
          API_NOTIF = url;
          const items = applyNotifSeenState(data.items || [], session.dossier);
          notifItemsCache = items;
          /* Badge = uniquement les non lus locaux (jamais le unread_count serveur si 0) */
          setNotifBadge(countUnreadNotifs(items));
          renderNotifList(items);
          return;
        } catch (e) {
          lastErr = e;
        }
      }
      if (lastErr) console.warn('notif-feed', lastErr);
    }
    function startNotifPolling() {
      if (notifPollTimer) clearInterval(notifPollTimer);
      notifPollTimer = setInterval(function () {
        if (session && session.dossier) refreshNotifFeed().catch(() => {});
      }, 45000);
    }
    function handleNotifAction(action) {
      if (action === 'message') {
        openMessageModal();
        return;
      }
      if (action === 'wallet' || action === 'payment') {
        if (typeof window.openWalletNoteModal === 'function') {
          window.openWalletNoteModal();
        } else {
          const w = $('btn-icon-wallet');
          if (w) w.click();
        }
        return;
      }
      if (action === 'chrono' || action === 'bureau') {
        const box = $('chrono-box');
        if (box) box.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }
      if (action === 'unlock') {
        const unlock = $('screen-unlock');
        if (unlock && !unlock.classList.contains('hidden')) {
          unlock.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      }
    }
    (function initNotifPanel() {
      const btn = $('btn-icon-notif');
      const panel = $('notif-panel');
      const mark = $('notif-mark-read');
      const list = $('notif-list');
      if (!btn || !panel) return;
      function closeNotif() {
        panel.classList.remove('is-open');
        btn.setAttribute('aria-expanded', 'false');
      }
      function openNotif() {
        panel.classList.add('is-open');
        btn.setAttribute('aria-expanded', 'true');
        refreshNotifFeed().catch(() => {});
      }
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (panel.classList.contains('is-open')) closeNotif();
        else openNotif();
      });
      panel.addEventListener('click', function (e) { e.stopPropagation(); });
      if (mark) {
        mark.addEventListener('click', function (e) {
          e.preventDefault();
          if (!session || !session.dossier) return;
          const ids = (notifItemsCache || []).map(function (it) { return String(it.id || ''); }).filter(Boolean);
          writeNotifSeen(session.dossier, ids);
          writeNotifAllReadAt(session.dossier);
          notifItemsCache = (notifItemsCache || []).map(function (it) {
            it.unread = false;
            return it;
          });
          setNotifBadge(0);
          renderNotifList(notifItemsCache);
          markMessageRead().catch(() => {});
        });
      }
      if (list) {
        list.addEventListener('click', function (e) {
          const item = e.target.closest('.notif-item');
          if (!item) return;
          const id = item.getAttribute('data-id') || '';
          const action = item.getAttribute('data-action') || '';
          if (session && session.dossier && id) {
            const seen = readNotifSeen(session.dossier);
            if (seen.indexOf(id) < 0) {
              seen.push(id);
              writeNotifSeen(session.dossier, seen);
            }
          }
          item.classList.remove('is-unread');
          closeNotif();
          handleNotifAction(action);
          refreshNotifFeed().catch(() => {});
        });
      }
      document.addEventListener('click', function () { closeNotif(); });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeNotif();
      });
    })();

    async function markMessageRead() {
      if (!session || !session.dossier) return;
      try {
        await resolveMsgApi();
        const q = 'action=mark_read&dossier=' + encodeURIComponent(session.dossier)
          + '&email=' + encodeURIComponent(session.email || '');
        await fetch(API_MSG + '?' + q, { method: 'GET', cache: 'no-store' });
        setMsgBadge(0);
      } catch (_) {}
    }

    async function resolveMsgApi() {
      for (let i = 0; i < API_MSG_CANDIDATES.length; i++) {
        const url = API_MSG_CANDIDATES[i];
        try {
          const res = await fetch(url + '?ping=1', { method: 'GET', cache: 'no-store' });
          const text = await res.text();
          let data = null;
          try { data = JSON.parse(text); } catch (_) {}
          if (data && data.pong) {
            API_MSG = url;
            return url;
          }
        } catch (_) {}
      }
      return API_MSG_CANDIDATES[0];
    }

    function renderAdminMessage(data) {
      const box = $('msg-admin-text');
      const docsEl = $('msg-docs');
      const replyWrap = $('msg-reply-wrap');
      const drop = $('msg-drop');
      const sendBtn = $('msg-send');
      const doneEl = $('msg-ticket-done');
      const texte = (data && data.texte) ? String(data.texte).trim() : '';
      if (texte) {
        box.textContent = texte;
        box.classList.remove('is-empty');
      } else {
        box.textContent = 'Aucun message de l\'agence pour le moment. Revenez plus tard.';
        box.classList.add('is-empty');
      }
      docsEl.innerHTML = '';
      const docs = (data && Array.isArray(data.docs)) ? data.docs : [];
      if (docs.length) {
        docsEl.classList.add('is-on');
        docs.forEach(function (d) {
          const a = document.createElement('a');
          a.className = 'msg-doc-link';
          a.href = d.url || '#';
          a.target = '_blank';
          a.rel = 'noopener';
          a.innerHTML = '<i class="fa-solid fa-download"></i><span>Télécharger : '
            + (d.name || 'document') + '</span>';
          docsEl.appendChild(a);
        });
      } else {
        docsEl.classList.remove('is-on');
      }

      const allowReply = !!(data && data.allow_reply);
      const allowFile = !!(data && data.allow_file);
      const needsResponse = allowReply || allowFile;
      msgTicketClosed = !!(data && data.already_replied);

      if (allowReply && !msgTicketClosed) {
        replyWrap.classList.add('is-on');
      } else {
        replyWrap.classList.remove('is-on');
        $('msg-reply').value = '';
      }

      if (allowFile && !msgTicketClosed) {
        drop.classList.add('is-on');
      } else {
        drop.classList.remove('is-on');
        msgSelectedFile = null;
        $('msg-file').value = '';
        $('msg-file-chip').classList.remove('is-on');
      }

      if (needsResponse && !msgTicketClosed) {
        sendBtn.classList.remove('is-hidden');
      } else {
        sendBtn.classList.add('is-hidden');
      }

      if (msgTicketClosed && needsResponse) {
        doneEl.classList.add('is-on');
      } else {
        doneEl.classList.remove('is-on');
      }
    }

    function parseMsgJson(text) {
      if (!text) return null;
      let raw = String(text).replace(/^\uFEFF/, '').trim();
      try { return JSON.parse(raw); } catch (_) {}
      const m = raw.match(/\{[\s\S]*\}/);
      if (m) {
        try { return JSON.parse(m[0]); } catch (_) {}
      }
      return null;
    }

    async function loadCandidatMessage() {
      const box = $('msg-admin-text');
      box.textContent = 'Chargement du message…';
      box.classList.add('is-empty');
      $('msg-docs').classList.remove('is-on');
      $('msg-docs').innerHTML = '';
      if (!session || !session.dossier) {
        box.textContent = 'Session invalide — reconnectez-vous.';
        return;
      }
      const email = (session.email || '').trim();
      if (!email || email.indexOf('@') < 0) {
        box.textContent = 'E-mail de session manquant — reconnectez-vous avec votre mail.';
        return;
      }
      try {
        await resolveMsgApi();
        const q = 'action=read&dossier=' + encodeURIComponent(session.dossier)
          + '&email=' + encodeURIComponent(email);
        let data = null;
        let lastStatus = 0;
        const urls = [API_MSG].concat(API_MSG_CANDIDATES.filter(function (u) { return u !== API_MSG; }));
        for (let i = 0; i < urls.length; i++) {
          try {
            const res = await fetch(urls[i] + '?' + q, { method: 'GET', cache: 'no-store' });
            lastStatus = res.status;
            const text = await res.text();
            data = parseMsgJson(text);
            if (data && data.success) {
              API_MSG = urls[i];
              break;
            }
            if (data && data.message && !data.success) {
              break;
            }
            data = null;
          } catch (_) {}
        }
        if (!data || !data.success) {
          box.textContent = (data && data.message)
            || ('Impossible de charger le message (' + lastStatus + ').');
          return;
        }
        renderAdminMessage(data);
        markMessageRead().catch(function () {});
      } catch (ex) {
        box.textContent = 'Impossible de charger le message pour le moment.';
      }
    }

    function openMessageModal() {
      const el = $('modal-message');
      el.classList.add('is-open');
      el.setAttribute('aria-hidden', 'false');
      loadCandidatMessage();
    }
    function closeMessageModal() {
      const el = $('modal-message');
      el.classList.remove('is-open');
      el.setAttribute('aria-hidden', 'true');
    }
    function resetMessageForm() {
      msgSelectedFile = null;
      $('msg-file').value = '';
      $('msg-file-chip').classList.remove('is-on');
      $('msg-file-name').textContent = 'Aucun fichier';
      $('msg-drop').classList.remove('is-dragover');
      if ($('msg-reply')) $('msg-reply').value = '';
    }
    function setMessageFile(file) {
      if (!file) return;
      const ext = (file.name.split('.').pop() || '').toLowerCase();
      if (MSG_OK_EXT.indexOf(ext) < 0) {
        toast('Type de fichier non supporté (JPG, PNG, GIF, TIFF, PDF).');
        return;
      }
      if (file.size > MSG_MAX_BYTES) {
        toast('Fichier trop volumineux (max. 20 Mo).');
        return;
      }
      msgSelectedFile = file;
      $('msg-file-name').textContent = file.name;
      $('msg-file-chip').classList.add('is-on');
    }

    $('btn-icon-message').addEventListener('click', openMessageModal);
    $('msg-close').addEventListener('click', closeMessageModal);
    $('msg-veil').addEventListener('click', closeMessageModal);

    (function initWalletMenu() {
      const btn = $('btn-icon-wallet');
      const menu = $('wallet-menu');
      if (!btn || !menu) return;

      function closeWallet() {
        menu.classList.remove('is-open');
        btn.setAttribute('aria-expanded', 'false');
      }
      function openWallet() {
        menu.classList.add('is-open');
        btn.setAttribute('aria-expanded', 'true');
      }
      window.closeWalletMenu = closeWallet;
      window.openWalletMenu = openWallet;

      function closeWalletNoteModal() {
        const el = $('modal-wallet-note');
        if (!el) return;
        el.classList.remove('is-visible');
        window.setTimeout(function () {
          el.classList.remove('is-open');
          el.setAttribute('aria-hidden', 'true');
        }, 260);
      }
      function openWalletNoteModal() {
        closeWallet();
        const el = $('modal-wallet-note');
        if (!el) return;
        el.classList.add('is-open');
        el.setAttribute('aria-hidden', 'false');
        window.requestAnimationFrame(function () {
          window.requestAnimationFrame(function () {
            el.classList.add('is-visible');
          });
        });
      }
      window.openWalletNoteModal = openWalletNoteModal;
      window.closeWalletNoteModal = closeWalletNoteModal;

      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeWallet();
        openWalletNoteModal();
      });

      if ($('btn-wallet-note-accept')) {
        $('btn-wallet-note-accept').addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          closeWalletNoteModal();
          setTimeout(function () { openWallet(); }, 40);
        });
      }
      if ($('btn-wallet-note-cancel')) {
        $('btn-wallet-note-cancel').addEventListener('click', function (e) {
          e.preventDefault();
          closeWalletNoteModal();
        });
      }
      if ($('wallet-note-veil')) {
        $('wallet-note-veil').addEventListener('click', function () {
          closeWalletNoteModal();
        });
      }

      menu.addEventListener('click', function (e) { e.stopPropagation(); });
      menu.querySelectorAll('.wallet-opt').forEach(function (opt) {
        opt.addEventListener('click', function () {
          const kind = opt.getAttribute('data-pay') || '';
          closeWallet();
          if (kind === 'mobile') {
            openPayMobileModal();
            return;
          }
          if (kind === 'bureau') {
            openPayBureauModal();
            return;
          }
          if (kind === 'bank' || kind === 'visa') {
            toast(
              'Cette option est en cours d’installation. Veuillez utiliser la méthode simple et rapide : paiement Mobile monnaie.',
              5500
            );
            return;
          }
          toast('Option de paiement indisponible pour le moment.');
        });
      });
      document.addEventListener('click', function () { closeWallet(); });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
          closeWallet();
          closeWalletNoteModal();
        }
      });
    })();

    function fraisPayeKey(dossier) {
      return 'pf_frais_paye_v1_' + String(dossier || '').toUpperCase();
    }
    function updateAdminVerifyBadge(on) {
      const badge = $('profile-verify-badge');
      const tip = $('verify-tip');
      if (!badge) return;
      if (on) {
        badge.classList.add('is-on');
        badge.hidden = false;
        badge.removeAttribute('hidden');
        badge.setAttribute('aria-hidden', 'false');
        badge.style.display = 'inline-flex';
      } else {
        badge.classList.remove('is-on');
        badge.hidden = true;
        badge.setAttribute('hidden', 'hidden');
        badge.setAttribute('aria-hidden', 'true');
        badge.style.display = 'none';
        if (tip) tip.classList.remove('is-on');
      }
    }
    (function initVerifyBadge() {
      const badge = $('profile-verify-badge');
      const tip = $('verify-tip');
      if (!badge) return;
      badge.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (!badge.classList.contains('is-on')) return;
        if (tip) {
          tip.classList.add('is-on');
          tip.textContent = 'Ce compte a été vérifié par l’administration — vous êtes au top 1';
          clearTimeout(badge._tipTimer);
          badge._tipTimer = setTimeout(function () {
            tip.classList.remove('is-on');
          }, 4200);
        }
        toast('Ce compte a été vérifié par l’administration — vous êtes au top 1', 4200);
      });
      document.addEventListener('click', function (e) {
        if (!tip || !tip.classList.contains('is-on')) return;
        if (e.target === badge || badge.contains(e.target) || tip.contains(e.target)) return;
        tip.classList.remove('is-on');
      });
    })();
    function isFraisDossierPaye() {
      if (session) {
        if (session.frais_dossier_paye) return true;
        if (session.paiement && (session.paiement.status || session.paiement.submitted_at)) return true;
      }
      try {
        if (session && session.dossier && localStorage.getItem(fraisPayeKey(session.dossier)) === '1') {
          return true;
        }
      } catch (_) {}
      return false;
    }
    function markFraisDossierPaye() {
      if (session) {
        session.frais_dossier_paye = true;
        try { savePfSession(session); } catch (_) {}
        try { localStorage.setItem(fraisPayeKey(session.dossier), '1'); } catch (_) {}
      }
      refreshWalletBadge();
    }
    function refreshWalletBadge() {
      const badge = $('wallet-badge');
      if (!badge) return;
      if (isFraisDossierPaye()) {
        badge.classList.remove('is-on');
        badge.setAttribute('aria-hidden', 'true');
      } else {
        badge.textContent = '1';
        badge.classList.add('is-on');
        badge.setAttribute('aria-hidden', 'false');
      }
    }

    function openPayMobileModal() {
      const el = $('modal-pay-mobile');
      if (!el) return;
      el.classList.add('is-open');
      el.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
    }
    function closePayMobileModal() {
      const el = $('modal-pay-mobile');
      if (!el) return;
      el.classList.remove('is-open');
      el.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
      const box = $('pay-dest-box');
      if (box) box.classList.remove('is-open');
    }
    function openPayBureauModal() {
      const el = $('modal-pay-bureau');
      if (!el) return;
      el.classList.add('is-open');
      el.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
    }
    function closePayBureauModal() {
      const el = $('modal-pay-bureau');
      if (!el) return;
      el.classList.remove('is-open');
      el.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    }

    function methodPayLabel(method) {
      const map = {
        mpesa: 'M-Pesa',
        orange: 'Orange Money',
        airtel: 'Airtel Money',
        bureau: 'Bureau Local'
      };
      return map[String(method || '').toLowerCase()] || String(method || '').toUpperCase();
    }

    function openPaySuccessModal(plan, method, mailSent, mailMessage) {
      const el = $('modal-pay-success');
      if (!el) return;
      const meta = $('pay-success-meta');
      const warn = $('pay-success-warn');
      const title = $('pay-success-title');
      const ico = el.querySelector('.pay-success-ico');
      if (meta) {
        const p = String(plan || '').toUpperCase();
        const m = methodPayLabel(method);
        meta.textContent = (p || m)
          ? ('Plan ' + (p || '—') + ' · ' + m)
          : '';
      }
      if (warn) {
        if (mailSent === false) {
          warn.style.display = 'block';
          warn.textContent = mailMessage
            || 'La preuve est enregistrée, mais l’e-mail vers infos@paisiblefly.com a échoué. Contactez le support.';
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
      const el = $('modal-pay-success');
      if (!el) return;
      el.classList.remove('is-open');
      el.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    }

    (function initPayMobile() {
      const closeBtn = $('pay-mobile-close');
      const veil = $('pay-mobile-veil');
      const destBtn = $('btn-pay-dest');
      const destBox = $('pay-dest-box');
      if (closeBtn) closeBtn.addEventListener('click', closePayMobileModal);
      if (veil) veil.addEventListener('click', closePayMobileModal);
      if (destBtn && destBox) {
        destBtn.addEventListener('click', function () {
          destBox.classList.toggle('is-open');
        });
      }

      const closeBureau = $('pay-bureau-close');
      const veilBureau = $('pay-bureau-veil');
      if (closeBureau) closeBureau.addEventListener('click', closePayBureauModal);
      if (veilBureau) veilBureau.addEventListener('click', closePayBureauModal);

      const okSuccess = $('pay-success-ok');
      const veilSuccess = $('pay-success-veil');
      if (okSuccess) okSuccess.addEventListener('click', closePaySuccessModal);
      if (veilSuccess) veilSuccess.addEventListener('click', closePaySuccessModal);

      document.querySelectorAll('#modal-pay-mobile .pay-card, #modal-pay-bureau .pay-card').forEach(function (form) {
        const fileInput = form.querySelector('input[type="file"]');
        const fileLabel = form.querySelector('.pay-file');
        const fileText = form.querySelector('.pay-file-text');
        if (fileInput && fileLabel && fileText) {
          fileInput.addEventListener('change', function () {
            const f = fileInput.files && fileInput.files[0];
            if (f) {
              fileText.textContent = f.name;
              fileLabel.classList.add('has-file');
            } else {
              fileText.textContent = 'Joindre un fichier';
              fileLabel.classList.remove('has-file');
            }
          });
        }
        form.addEventListener('submit', async function (e) {
          e.preventDefault();
          const nom = (form.querySelector('[name="nom_compte"]') || {}).value || '';
          const num = (form.querySelector('[name="numero"]') || {}).value || '';
          const file = fileInput && fileInput.files && fileInput.files[0];
          if (!nom.trim() || !num.trim() || !file) {
            const isBureau = (form.getAttribute('data-method') || '') === 'bureau';
            toast(isBureau
              ? 'Tous les champs sont obligatoires (nom du déposant, n° de reçu et preuve).'
              : 'Tous les champs sont obligatoires (nom, numéro et preuve).');
            form.reportValidity();
            return;
          }
          if (!session || !session.dossier || !session.email) {
            toast('Reconnectez-vous avant d’envoyer le paiement.');
            return;
          }
          const plan = form.getAttribute('data-plan') || '';
          const method = form.getAttribute('data-method') || '';
          const btn = form.querySelector('.pay-submit');
          if (btn) {
            btn.disabled = true;
            btn.classList.add('opacity-60');
          }
          const fd = new FormData();
          fd.append('dossier', session.dossier);
          fd.append('email', session.email);
          fd.append('nom_complet', session.nom_complet || '');
          fd.append('nom_compte', nom.trim());
          fd.append('numero', num.trim());
          fd.append('plan', plan);
          fd.append('method', method);
          fd.append('preuve', file, file.name);

          let lastErr = null;
          let ok = false;
          for (const url of API_PAY_MOBILE_CANDIDATES) {
            try {
              const res = await fetch(url, { method: 'POST', body: fd });
              const data = await res.json().catch(() => null);
              if (res.status === 404) {
                lastErr = new Error('API introuvable : ' + url);
                continue;
              }
              if (data && data.success) {
                API_PAY_MOBILE = url;
                ok = true;
                form.reset();
                if (fileText) fileText.textContent = 'Joindre un fichier';
                if (fileLabel) fileLabel.classList.remove('has-file');
                closePayMobileModal();
                closePayBureauModal();
                openPaySuccessModal(plan, method, data.mail_sent !== false, data.message || '');
                markFraisDossierPaye();
                refreshNotifFeed().catch(() => {});
                break;
              }
              lastErr = new Error((data && data.message) || 'Échec envoi paiement');
              if (res.status !== 404) break;
            } catch (err) {
              lastErr = err;
            }
          }
          if (!ok) {
            toast((lastErr && lastErr.message) || 'Impossible d’envoyer la preuve pour le moment.');
          }
          if (btn) {
            btn.disabled = false;
            btn.classList.remove('opacity-60');
          }
        });
      });
    })();

    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      if ($('modal-pay-success') && $('modal-pay-success').classList.contains('is-open')) {
        closePaySuccessModal();
        return;
      }
      if ($('modal-wallet-note') && $('modal-wallet-note').classList.contains('is-open')) {
        if (typeof window.closeWalletNoteModal === 'function') window.closeWalletNoteModal();
        return;
      }
      if ($('modal-unlock-note') && $('modal-unlock-note').classList.contains('is-open')) {
        if (typeof closeUnlockNoteModal === 'function') closeUnlockNoteModal();
        return;
      }
      if ($('modal-pay-bureau') && $('modal-pay-bureau').classList.contains('is-open')) {
        closePayBureauModal();
        return;
      }
      if ($('modal-pay-mobile') && $('modal-pay-mobile').classList.contains('is-open')) {
        closePayMobileModal();
        return;
      }
      if ($('modal-message').classList.contains('is-open')) {
        closeMessageModal();
      }
    });

    const msgDrop = $('msg-drop');
    const msgFileInput = $('msg-file');
    $('msg-browse').addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      msgFileInput.click();
    });
    msgDrop.addEventListener('click', function (e) {
      if (e.target.closest('#msg-file-clear') || e.target.closest('#msg-browse')) return;
      msgFileInput.click();
    });
    msgFileInput.addEventListener('change', function () {
      if (this.files && this.files[0]) setMessageFile(this.files[0]);
    });
    ['dragenter', 'dragover'].forEach(function (evt) {
      msgDrop.addEventListener(evt, function (e) {
        e.preventDefault();
        e.stopPropagation();
        msgDrop.classList.add('is-dragover');
      });
    });
    ['dragleave', 'drop'].forEach(function (evt) {
      msgDrop.addEventListener(evt, function (e) {
        e.preventDefault();
        e.stopPropagation();
        msgDrop.classList.remove('is-dragover');
      });
    });
    msgDrop.addEventListener('drop', function (e) {
      const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (f) setMessageFile(f);
    });
    $('msg-file-clear').addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      msgSelectedFile = null;
      msgFileInput.value = '';
      $('msg-file-chip').classList.remove('is-on');
      $('msg-file-name').textContent = 'Aucun fichier';
    });

    $('msg-send').addEventListener('click', async function () {
      if (msgTicketClosed) {
        toast('Ce ticket a déjà été traité, impossible de répondre à nouveau.');
        return;
      }
      const allowReply = $('msg-reply-wrap').classList.contains('is-on');
      const allowFile = $('msg-drop').classList.contains('is-on');
      const note = allowReply ? (($('msg-reply').value || '').trim()) : '';
      if (allowFile && !msgSelectedFile) {
        toast('Joignez le document demandé avant d\'envoyer.');
        return;
      }
      if (allowReply && !allowFile && !note) {
        toast('Écrivez votre réponse avant d\'envoyer.');
        return;
      }
      if (!allowReply && !allowFile) {
        toast('Aucune réponse n\'est demandée pour ce message.');
        return;
      }
      if (!session || !session.dossier) {
        toast('Session expirée — reconnectez-vous.');
        return;
      }
      const btn = $('msg-send');
      btn.disabled = true;
      try {
        await resolveMsgApi();
        const fd = new FormData();
        fd.append('action', 'upload');
        fd.append('dossier', session.dossier);
        fd.append('email', session.email || '');
        if (allowReply) fd.append('note', note);
        if (msgSelectedFile) fd.append('file', msgSelectedFile);
        const res = await fetch(API_MSG, { method: 'POST', body: fd });
        const text = await res.text();
        let data = null;
        try { data = JSON.parse(text); } catch (_) {}
        if (!data || !data.success) {
          throw new Error((data && data.message) || 'Envoi impossible.');
        }
        toast(data.message || 'Réponse envoyée.');
        resetMessageForm();
        msgTicketClosed = true;
        $('msg-reply-wrap').classList.remove('is-on');
        $('msg-drop').classList.remove('is-on');
        $('msg-send').classList.add('is-hidden');
        $('msg-ticket-done').classList.add('is-on');
      } catch (ex) {
        toast(ex.message || 'Erreur d\'envoi.');
        if ((ex.message || '').indexOf('déjà été traité') >= 0) {
          msgTicketClosed = true;
          $('msg-reply-wrap').classList.remove('is-on');
          $('msg-drop').classList.remove('is-on');
          $('msg-send').classList.add('is-hidden');
          $('msg-ticket-done').classList.add('is-on');
        }
      } finally {
        btn.disabled = false;
      }
    });

    /* ---------- Données de démo (si API inaccessible) ---------- */
    function demoProfile(email, dossier) {
      const digits = dossier.replace(/\D/g, '');
      const pct = 35 + (parseInt(digits.slice(0, 4) || '5000', 10) % 58);
      const now = new Date();
      const pad = (n) => String(n).padStart(2, '0');
      return {
        success: true,
        dossier,
        nom_complet: 'Tayler Lundvall',
        email: email || 'candidat@exemple.com',
        telephone: '+243 84 000 0000',
        programme: 'Bachelier',
        filiere: 'Informatique & Réseaux',
        pourcentage: pct >= 50 ? Math.max(pct, 67) : pct,
        pourcentage_recupere: pct >= 50 ? Math.max(pct, 67) : pct,
        diagnostic: pct >= 50 ? Math.max(pct, 67) : Math.min(pct, 45),
        date_debut: pad(now.getDate()) + ' / ' + pad(now.getMonth() + 1) + ' / ' + now.getFullYear(),
        date_soumission: pad(now.getDate()) + ' / ' + pad(now.getMonth() + 1) + ' / ' + now.getFullYear(),
        heure: pad(now.getHours()) + ' : ' + pad(now.getMinutes()),
        heure_soumission: pad(now.getHours()) + ' : ' + pad(now.getMinutes()),
        decision: pct >= 50 ? 'Approuvée' : 'Refusée',
        approuve: pct >= 50,
        photo: null,
        _demo: true
      };
    }

    /* ---------- OTP connexion ---------- */
    function showOtpStep(maskedEmail, infoMsg) {
      const form = $('login-form');
      const step = $('otp-step');
      if (form) form.classList.add('is-otp-hidden');
      if (step) {
        step.classList.add('is-on');
        step.setAttribute('aria-hidden', 'false');
      }
      const maskEl = $('otp-email-masked');
      if (maskEl) maskEl.textContent = maskedEmail || 'votre e-mail';
      const err = $('otp-error');
      const info = $('otp-info');
      if (err) { err.classList.add('hidden'); err.textContent = ''; }
      if (info) {
        if (infoMsg) {
          info.textContent = infoMsg;
          info.classList.remove('hidden');
        } else {
          info.classList.add('hidden');
        }
      }
      const input = $('otp-code-input');
      if (input) {
        input.value = '';
        try { input.focus(); } catch (_) {}
      }
    }
    function hideOtpStep() {
      const form = $('login-form');
      const step = $('otp-step');
      if (form) form.classList.remove('is-otp-hidden');
      if (step) {
        step.classList.remove('is-on');
        step.setAttribute('aria-hidden', 'true');
      }
      pendingOtpSession = null;
      otpChallengeId = '';
    }
    async function finishStudentLogin(data) {
      session = data;
      if (data && data._demo) {
        toast('Attention : mode démo — données non issues du serveur.');
      }
      if (data && data.chrono_pending && data.chrono_mode === 'post_pay') {
        setChronoMode(data.dossier, 'post_pay');
      } else if (data && data.chrono_mode === 'post_pay') {
        setChronoMode(data.dossier, 'post_pay');
      } else {
        updateChronoLabel(data && data.dossier);
      }
      await hydrateDashboard(session);
      showDashboard();
      if (data && data.chrono_pending && data.chrono_mode === 'post_pay') {
        stopChrono();
        try { localStorage.removeItem(chronoKey(data.dossier)); } catch (_) {}
        if ($('chrono-display')) $('chrono-display').textContent = '720 : 30 : 00';
      } else {
        startChrono(session.dossier, session.chrono_ends_at);
      }
      notifyLoginMails(session).catch(() => {});
      refreshLockUi(session).catch(() => {});
      refreshMsgBadge().catch(() => {});
      await sleep(1100);
    }

    /* ---------- Connexion ---------- */
    $('login-form').addEventListener('submit', async function (e) {
      e.preventDefault();
      const email = ($('input-mail').value || '').trim().toLowerCase();
      const dossier = $('input-dossier').value.trim().toUpperCase();
      const err = $('login-error');
      err.classList.add('hidden');

      if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        err.textContent = 'Veuillez fournir un mail valide que vous etiez inscrit lors de votre candidature';
        err.classList.remove('hidden');
        return;
      }

      if (!/^B-\d{3}-\d{3}$/.test(dossier)) {
        err.textContent = 'Le N° Dossier doit respecter le format B-XXX-XXX.';
        err.classList.remove('hidden');
        return;
      }

      setLoading(true, 'Welcome', 'Vérification…');

      try {
        const { res, data: rawData } = await callVerifyApi(email, dossier);
        let data = rawData;

        if (!res.ok || !data || !data.success) {
          if (data && data.code === 'WAIT_24H') {
            throw new Error(
              data.message
              || 'votre dossier est en cours de traitement veuillez le consulter après 24h merci pour votre patiance'
            );
          }
          if (data && (data.code === 'MAIL_MISMATCH' || data.code === 'MAIL_INVALID' || data.code === 'MAIL_NOT_FOUND')) {
            throw new Error(
              (data && data.message)
              || 'Veuillez fournir un mail valide que vous etiez inscrit lors de votre candidature'
            );
          }
          if (location.protocol === 'file:' || res.status === 0) {
            data = demoProfile(email, dossier);
            toast('Mode démo local (API non joignable).');
          } else {
            throw new Error(
              (data && data.message)
              || 'Veuillez fournir un mail valide que vous etiez inscrit lors de votre candidature'
            );
          }
        }

        /* Connexion directe : e-mail + N° dossier (sans OTP) */
        await finishStudentLogin(data);
      } catch (ex) {
        err.textContent = ex.message || 'Erreur de connexion.';
        err.classList.remove('hidden');
      } finally {
        endSessionRestoring();
        setLoading(false);
      }
    });

    (function initStudentOtpUi() {
      const input = $('otp-code-input');
      const btnVerify = $('btn-otp-verify');
      const btnResend = $('btn-otp-resend');
      const btnBack = $('btn-otp-back');
      if (input) {
        input.addEventListener('input', function () {
          this.value = this.value.replace(/\D/g, '').slice(0, 4);
        });
        input.addEventListener('keydown', function (ev) {
          if (ev.key === 'Enter') {
            ev.preventDefault();
            if (btnVerify) btnVerify.click();
          }
        });
      }
      if (btnBack) {
        btnBack.addEventListener('click', function () {
          hideOtpStep();
        });
      }
      if (btnResend) {
        btnResend.addEventListener('click', async function () {
          const err = $('otp-error');
          const info = $('otp-info');
          if (err) err.classList.add('hidden');
          if (!otpChallengeId) {
            if (err) {
              err.textContent = 'Session OTP expirée. Recommencez la connexion.';
              err.classList.remove('hidden');
            }
            return;
          }
          btnResend.disabled = true;
          setLoading(true, 'Welcome', 'Renvoi du code…');
          try {
            const { data } = await callOtpApi({ action: 'resend', challenge_id: otpChallengeId });
            if (!data || !data.success) {
              throw new Error((data && data.message) || 'Renvoi impossible.');
            }
            otpChallengeId = String(data.challenge_id || otpChallengeId);
            if (info) {
              info.textContent = data.message || 'Nouveau code envoyé (5 min).';
              info.classList.remove('hidden');
            }
            if ($('otp-email-masked') && data.email_masked) {
              $('otp-email-masked').textContent = data.email_masked;
            }
            if (input) input.value = '';
          } catch (ex) {
            if (err) {
              err.textContent = ex.message || 'Erreur renvoi OTP.';
              err.classList.remove('hidden');
            }
          } finally {
            setLoading(false);
            btnResend.disabled = false;
          }
        });
      }
      if (btnVerify) {
        btnVerify.addEventListener('click', async function () {
          const err = $('otp-error');
          if (err) err.classList.add('hidden');
          const code = ((input && input.value) || '').replace(/\D/g, '');
          if (code.length !== 4) {
            if (err) {
              err.textContent = 'Saisissez le code à 4 chiffres.';
              err.classList.remove('hidden');
            }
            return;
          }
          if (!pendingOtpSession || !otpChallengeId) {
            if (err) {
              err.textContent = 'Session OTP expirée. Recommencez la connexion.';
              err.classList.remove('hidden');
            }
            return;
          }
          btnVerify.disabled = true;
          setLoading(true, 'Welcome', 'Validation du code…');
          try {
            const dossier = String(pendingOtpSession.dossier || '').toUpperCase();
            const email = String(pendingOtpSession.email || ($('input-mail').value || '')).toLowerCase();
            const { data } = await callOtpApi({
              action: 'verify',
              challenge_id: otpChallengeId,
              code: code,
              email: email,
              dossier: dossier
            });
            if (!data || !data.success) {
              throw new Error((data && data.message) || 'Code incorrect.');
            }
            const profile = pendingOtpSession;
            hideOtpStep();
            await finishStudentLogin(profile);
          } catch (ex) {
            if (err) {
              err.textContent = ex.message || 'Code incorrect.';
              err.classList.remove('hidden');
            }
          } finally {
            setLoading(false);
            btnVerify.disabled = false;
          }
        });
      }
    })();

    /* ---------- Remplir le dashboard ---------- */
    async function hydrateDashboard(d) {
      session = d;
      savePfSession(d);

      /* % dossier = uniquement le % récupéré (pas de plancher 50%) */
      const pctSeuil = PCT_DOSSIER_DEFAUT;
      let pctRecupere = null;
      if (d.pourcentage_recupere != null && d.pourcentage_recupere !== '') {
        const n = parseInt(d.pourcentage_recupere, 10);
        if (!isNaN(n) && n >= 0 && n <= 100) {
          pctRecupere = n;
        }
      } else if (d.pourcentage != null && d.pourcentage !== '') {
        const n = parseInt(d.pourcentage, 10);
        if (!isNaN(n) && n >= 0 && n <= 100) {
          pctRecupere = n;
        }
      }
      const pctDoc = pctRecupere != null ? pctRecupere : null;

      /* >= 50% Approuvée, < 50% Refusée */
      d.approuve = pctRecupere != null && pctRecupere >= pctSeuil;
      d.decision = d.approuve ? 'Approuvée' : 'Refusée';

      let pctDiag = parseInt(d.diagnostic != null ? d.diagnostic : d.diagnostic_profil, 10);
      if (isNaN(pctDiag) || pctDiag <= 0) {
        /* Fallback local si ancienne API */
        const seed = String(d.dossier || '') + '|' + String(d.nom_complet || '');
        let h = 0;
        for (let i = 0; i < seed.length; i++) h = ((h << 5) - h) + seed.charCodeAt(i);
        pctDiag = d.approuve
          ? (50 + (Math.abs(h) % 49))
          : (15 + (Math.abs(h) % 36));
      }
      /* Analyse profil liée à la décision : Approuvée ≥ 50%, Refusée ≤ 50% */
      if (d.approuve) {
        pctDiag = Math.max(50, Math.min(98, pctDiag));
      } else {
        pctDiag = Math.max(15, Math.min(50, pctDiag));
      }

      d.pourcentage_defaut = pctSeuil;
      d.pourcentage_recupere = pctRecupere;
      d.pourcentage = pctDoc != null ? pctDoc : 0;
      d.pourcentage_dossier = d.pourcentage;
      d.diagnostic = pctDiag;
      d.diagnostic_profil = pctDiag;

      $('ui-nom').textContent = d.nom_complet || '—';
      $('ui-dossier').textContent = d.dossier;
      const mobChip = $('mobile-dossier-chip');
      if (mobChip) mobChip.textContent = d.dossier || '—';
      $('ui-date').textContent = d.date_soumission || d.date_debut || '—';
      $('ui-heure').textContent = d.heure_soumission || d.heure || '—';
      /* Affichage : uniquement le % récupéré du dossier */
      $('ui-pct-sidebar').textContent = pctRecupere != null ? (pctRecupere + '%') : '—%';

      /* Mail candidat (pas l'agence) */
      const emailCandidat = (d.email || '').trim();
      const emailOk = emailCandidat
        && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailCandidat)
        && emailCandidat.indexOf('candidat@email.com') === -1;
      $('ui-email').textContent = emailOk ? emailCandidat : 'E-mail non trouvé';
      const emailLink = $('ui-email-link');
      if (emailOk) {
        emailLink.href = 'mailto:' + emailCandidat;
      } else {
        emailLink.removeAttribute('href');
      }

      /* Téléphone candidat */
      const telCandidat = (d.telephone || '').trim();
      const telEl = $('ui-telephone-link');
      if (telEl) {
        if (telCandidat) {
          telEl.textContent = telCandidat;
          telEl.href = 'tel:' + telCandidat.replace(/\s+/g, '');
        } else {
          telEl.textContent = 'Non renseigné';
          telEl.removeAttribute('href');
        }
      }

      /* Labels programme / filière avec valeurs */
      const progLabel = $('ui-programme-label');
      const filLabel = $('ui-filiere-label');
      if (progLabel) {
        progLabel.textContent = d.programme ? ('Programme · ' + d.programme) : 'Programme';
        progLabel.title = d.programme || '';
      }
      if (filLabel) {
        const fil = (d.filiere && d.filiere !== 'Non précisée') ? d.filiere : '';
        filLabel.textContent = fil ? ('Filière · ' + fil) : 'Filière · Non précisée';
        filLabel.title = fil || 'Non précisée';
      }

      /* Diagnostic du profil (bloc vert) = même score que Aperçu du profil */
      $('ui-orga-ratio').textContent = pctDiag + '%';
      $('ui-orga-sub').textContent = (d.programme || 'Programme')
        + ' · Analyse auto'
        + (d.filiere && d.filiere !== 'Non précisée' ? ' · ' + d.filiere : '');

      /* Photo : forcer URL serveur + anti-cache (jamais d’avatar si photo_url / data présents) */
      setProfilePhotoFromSession(d);

      const decEl = $('ui-decision');
      const span = decEl.querySelector('span');
      if (d.approuve) {
        span.textContent = 'Approuvée';
        span.className = 'text-neon-green drop-shadow blink-alert';
        decEl.classList.add('blink-alert');
        $('ui-decision-sub').textContent = pctRecupere != null
          ? ('Dossier ' + pctRecupere + '% ≥ seuil 50% — passez au bureau')
          : 'Dossier approuvé — passez au bureau';
        $('ui-banner-text').textContent = 'Continuez votre excellent travail ! Votre dossier est en bonne voie.';
        $('btn-download').disabled = false;
      } else {
        span.textContent = 'Refusée';
        span.className = 'text-red-400 blink-alert';
        decEl.classList.add('blink-alert');
        $('ui-decision-sub').textContent = pctRecupere != null
          ? ('Dossier ' + pctRecupere + '% < seuil 50% — dossier refusé')
          : 'Pourcentage du dossier manquant ou sous le seuil de 50% — dossier refusé';
        $('ui-banner-text').textContent = 'Votre dossier n\'a pas atteint le seuil requis. Le téléchargement est désactivé.';
        $('btn-download').disabled = true;
      }

      /* Jauge Aperçu + courbe = diagnostic auto (pas le % PDF) */
      renderGauge(pctDiag);
      /* Forcer le graphique après affichage du dashboard */
      setTimeout(() => renderLineChart(pctDiag), 50);
      setTimeout(() => renderLineChart(pctDiag), 300);
      if (d.frais_dossier_paye) {
        try { localStorage.setItem(fraisPayeKey(d.dossier), '1'); } catch (_) {}
      }
      updateAdminVerifyBadge(!!(d.admin_verified || d.frais_dossier_confirme));
      if (d.chrono_pending && d.chrono_mode === 'post_pay') {
        setChronoMode(d.dossier, 'post_pay');
        stopChrono();
        try { localStorage.removeItem(chronoKey(d.dossier)); } catch (_) {}
        updateChronoLabel(d.dossier);
        if ($('chrono-display')) $('chrono-display').textContent = '720 : 30 : 00';
      } else if (d.chrono_mode === 'post_pay') {
        setChronoMode(d.dossier, 'post_pay');
        if (d.chrono_ends_at) {
          try {
            const ts = Date.parse(d.chrono_ends_at);
            if (!isNaN(ts)) localStorage.setItem(chronoKey(d.dossier), String(ts));
          } catch (_) {}
        }
      } else {
        updateChronoLabel(d.dossier);
      }
      refreshWalletBadge();
    }

    /* ---------- Jauge circulaire (Chart.js doughnut) ---------- */
    function gaugeColor(pct) {
      if (pct >= 65) return '#22c55e';
      if (pct >= 50) return '#f59e0b';
      return '#ef4444';
    }

    function renderGauge(targetPct) {
      destroyGauge();
      const ctx = $('chart-gauge').getContext('2d');
      const color = gaugeColor(targetPct);
      let current = 0;

      gaugeChart = new Chart(ctx, {
        type: 'doughnut',
        data: {
          datasets: [{
            data: [0, 100],
            backgroundColor: [color, '#1e293b'],
            borderWidth: 0,
            cutout: '72%'
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: true,
          plugins: { legend: { display: false }, tooltip: { enabled: false } },
          animation: false
        }
      });

      /* Animation progressive 0 → X% */
      const steps = 40;
      const stepMs = 18;
      let i = 0;
      const tick = setInterval(() => {
        i++;
        current = Math.round((targetPct * i) / steps);
        gaugeChart.data.datasets[0].data = [current, 100 - current];
        gaugeChart.data.datasets[0].backgroundColor = [gaugeColor(current), '#1e293b'];
        gaugeChart.update();
        $('ui-gauge-pct').textContent = current + '%';
        $('ui-gauge-pct').style.color = gaugeColor(current);
        if (i >= steps) clearInterval(tick);
      }, stepMs);
    }

    /* ---------- Courbe organigramme ---------- */
    function buildLinePoints(finalPct) {
      /* Points proportionnels au score final (courbe basse si score bas) */
      const factor = Math.max(0.15, finalPct / 100);
      const base = [20, 30, 40, 60, 80].map((v) => Math.round(v * factor * (finalPct >= 50 ? 1.15 : 0.85)));
      /* Le dernier point reflète le pourcentage réel plafonné */
      base[4] = Math.min(100, Math.max(5, finalPct));
      return base;
    }

    function renderLineChart(finalPct) {
      destroyLine();
      const canvas = $('chart-line');
      if (!canvas || typeof Chart === 'undefined') return;

      const points = buildLinePoints(finalPct);
      const labels = ['Dépôt', 'Analyse du dossier', 'Traitement', 'Évaluation', 'Décision finale'];
      const ctx = canvas.getContext('2d');

      /* Affichage immédiat des points (évite canvas vide si écran vient d'être montré) */
      lineChart = new Chart(ctx, {
        type: 'line',
        data: {
          labels,
          datasets: [{
            label: 'Côtes',
            data: points.slice(),
            borderColor: '#34d399',
            backgroundColor: 'rgba(52, 211, 153, 0.25)',
            fill: true,
            tension: 0.35,
            pointBackgroundColor: '#6ee7b7',
            pointBorderColor: '#fff',
            pointRadius: 5,
            pointHoverRadius: 7,
            borderWidth: 3
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            x: {
              ticks: { color: '#94a3b8', font: { size: 10 }, maxRotation: 25 },
              grid: { color: 'rgba(148,163,184,0.12)' }
            },
            y: {
              min: 0, max: 100,
              ticks: {
                color: '#94a3b8',
                callback: (v) => v + '%'
              },
              grid: { color: 'rgba(148,163,184,0.12)' }
            }
          },
          animation: { duration: 900, easing: 'easeInOutQuart' }
        }
      });

      const forceResize = () => {
        if (!lineChart) return;
        try { lineChart.resize(); lineChart.update('none'); } catch (_) {}
      };
      requestAnimationFrame(() => {
        forceResize();
        setTimeout(forceResize, 120);
        setTimeout(forceResize, 400);
      });
    }

    function destroyGauge() {
      if (gaugeChart) { gaugeChart.destroy(); gaugeChart = null; }
    }
    function destroyLine() {
      if (lineChart) { lineChart.destroy(); lineChart = null; }
    }
    function destroyCharts() {
      destroyGauge();
      destroyLine();
    }

    /* ---------- Chronomètre régressif (localStorage) ---------- */
    function chronoKey(dossier) {
      return STORAGE_PREFIX + dossier;
    }
    function chronoModeKey(dossier) {
      return CHRONO_MODE_PREFIX + String(dossier || '').toUpperCase();
    }
    function getChronoMode(dossier) {
      try {
        const m = localStorage.getItem(chronoModeKey(dossier));
        if (m === 'post_pay') return 'post_pay';
      } catch (_) {}
      if (session && session.chrono_mode === 'post_pay') return 'post_pay';
      return 'default';
    }
    function setChronoMode(dossier, mode) {
      const m = mode === 'post_pay' ? 'post_pay' : 'default';
      try { localStorage.setItem(chronoModeKey(dossier), m); } catch (_) {}
      if (session && String(session.dossier || '').toUpperCase() === String(dossier || '').toUpperCase()) {
        session.chrono_mode = m;
        try { savePfSession(session); } catch (_) {}
      }
      updateChronoLabel(dossier);
    }
    function updateChronoLabel(dossier) {
      const label = $('chrono-label');
      const sub = $('dash-subtitle');
      const isPostPay = getChronoMode(dossier || (session && session.dossier)) === 'post_pay';
      if (label) {
        label.textContent = isPostPay
          ? 'Commencez vos démarches avant :'
          : 'Passez au bureau avant';
      }
      if (sub) {
        if (isPostPay) {
          sub.innerHTML = 'Félicitation votre profil est vérifier par l\'administration et vous êtes dans le <strong class="text-emerald-600">TOP-1</strong>';
        } else {
          sub.innerHTML = 'Si la décision finale est <strong class="text-emerald-600">approuvée</strong>, '
            + 'veuillez passez dans le bureau dans <strong class="text-blue-700">72H</strong>';
        }
      }
    }
    function showProfileWelcome(msg) {
      toast(msg || 'Bienvenu sur votre profil', 4500);
      try {
        const box = $('chrono-box');
        if (box) {
          box.style.boxShadow = '0 0 0 0 rgba(16,185,129,.55)';
          box.animate(
            [
              { transform: 'scale(1)', boxShadow: '0 0 0 0 rgba(16,185,129,.45)' },
              { transform: 'scale(1.04)', boxShadow: '0 0 0 16px rgba(16,185,129,0)' },
              { transform: 'scale(1)', boxShadow: '0 8px 22px rgba(16,185,129,.25)' }
            ],
            { duration: 900, easing: 'ease-out' }
          );
        }
      } catch (_) {}
    }
    function applyPostPayUnlock(data) {
      if (!session || !session.dossier) return;
      const mode = (data && data.chrono_mode) || (data && data.chrono_restarted ? 'post_pay' : null);
      if (mode === 'post_pay' || (data && data.chrono_restarted) || (data && data.chrono_pending)) {
        setChronoMode(session.dossier, 'post_pay');
        if (data.chrono_ends_at && !data.chrono_pending) {
          const ts = Date.parse(data.chrono_ends_at);
          if (!isNaN(ts)) {
            try { localStorage.setItem(chronoKey(session.dossier), String(ts)); } catch (_) {}
          }
          startChrono(session.dossier, data.chrono_ends_at);
          showProfileWelcome((data && data.message) || 'Bienvenu sur votre profil');
          return;
        }
        /* Programmée : affiche 720:30:00 sans décompter tant que non démarrée */
        stopChrono();
        try { localStorage.removeItem(chronoKey(session.dossier)); } catch (_) {}
        if (session) {
          session.chrono_ends_at = null;
          session.chrono_pending = true;
          try { savePfSession(session); } catch (_) {}
        }
        updateChronoLabel(session.dossier);
        if ($('chrono-display')) $('chrono-display').textContent = '720 : 30 : 00';
        showProfileWelcome((data && data.message) || 'Bienvenu sur votre profil');
        return;
      }
      toast((data && data.message) || 'Profil déverrouillé avec succès.');
    }

    function lockKey(dossier) {
      return LOCK_PREFIX + String(dossier || '').toUpperCase();
    }

    function defaultLockState() {
      return {
        timerLockDisabled: false,
        locked: false,
        attempts: 0,
        permanentlyBlocked: false,
        cooldownUntil: 0
      };
    }

    function readLockState(dossier) {
      try {
        const raw = localStorage.getItem(lockKey(dossier));
        if (!raw) return defaultLockState();
        const parsed = JSON.parse(raw);
        const state = Object.assign(defaultLockState(), parsed || {});
        return clearExpiredCooldown(dossier, state, true);
      } catch (_) {
        return defaultLockState();
      }
    }

    function writeLockState(dossier, state) {
      try {
        localStorage.setItem(lockKey(dossier), JSON.stringify(state));
      } catch (_) {}
    }

    function clearExpiredCooldown(dossier, state, persist) {
      if (!state) return defaultLockState();
      if (state.cooldownUntil && state.cooldownUntil <= Date.now()) {
        state.cooldownUntil = 0;
        state.attempts = 0;
        state.permanentlyBlocked = false;
        if (persist !== false && dossier) writeLockState(dossier, state);
      } else if (state.permanentlyBlocked && (!state.cooldownUntil || state.cooldownUntil <= 0)) {
        /* Ancien blocage « définitif » → cooldown 30 min à partir de maintenant */
        state.cooldownUntil = Date.now() + UNLOCK_COOLDOWN_MS;
        state.permanentlyBlocked = true;
        if (persist !== false && dossier) writeLockState(dossier, state);
      }
      return state;
    }

    function isUnlockCooldownActive(state) {
      return !!(state && state.cooldownUntil && state.cooldownUntil > Date.now());
    }

    function formatCooldownLeft(ms) {
      const left = Math.max(0, Math.ceil(ms / 1000));
      const m = Math.floor(left / 60);
      const s = left % 60;
      const pad = (n) => String(n).padStart(2, '0');
      return pad(m) + ' : ' + pad(s);
    }

    function cooldownWarnMessage(state) {
      if (!isUnlockCooldownActive(state)) return UNLOCK_BLOCKED_MSG;
      return UNLOCK_BLOCKED_MSG + ' Temps restant : ' + formatCooldownLeft(state.cooldownUntil - Date.now()) + '.';
    }

    function startUnlockCooldownWatch(dossier) {
      stopUnlockCooldownWatch();
      unlockCooldownTimer = setInterval(() => {
        if (!session || !session.dossier || session.dossier !== dossier) {
          stopUnlockCooldownWatch();
          return;
        }
        let state = readLockState(dossier);
        state = clearExpiredCooldown(dossier, state, true);
        if (!isUnlockCooldownActive(state)) {
          stopUnlockCooldownWatch();
          setUnlockFormBlocked(false);
          showUnlockWarn(UNLOCK_WARN);
          return;
        }
        if (unlockUiOpen) {
          setUnlockFormBlocked(true);
          showUnlockWarn(cooldownWarnMessage(state));
        }
      }, 1000);
    }

    function stopUnlockCooldownWatch() {
      if (unlockCooldownTimer) {
        clearInterval(unlockCooldownTimer);
        unlockCooldownTimer = null;
      }
    }

    function applyFailedUnlockAttempts(dossier, attempts) {
      const state = readLockState(dossier);
      state.attempts = Math.max(0, attempts | 0);
      state.locked = true;
      if (state.attempts >= 3) {
        if (!isUnlockCooldownActive(state)) {
          state.cooldownUntil = Date.now() + UNLOCK_COOLDOWN_MS;
        }
        state.permanentlyBlocked = true;
      } else {
        state.permanentlyBlocked = false;
        state.cooldownUntil = 0;
      }
      writeLockState(dossier, state);
      return state;
    }

    function mergeServerLock(dossier, lock) {
      if (!dossier || !lock || typeof lock !== 'object') return readLockState(dossier);
      const local = readLockState(dossier);
      if (lock.timer_lock_disabled) {
        local.timerLockDisabled = true;
        local.locked = false;
        local.permanentlyBlocked = false;
        local.attempts = 0;
        local.cooldownUntil = 0;
      } else {
        if (typeof lock.unlock_attempts === 'number') {
          local.attempts = Math.max(local.attempts, lock.unlock_attempts);
        }
        let cooldownUntil = 0;
        if (lock.unlock_cooldown_until) {
          const t = Date.parse(lock.unlock_cooldown_until);
          if (!isNaN(t)) cooldownUntil = t;
        }
        if (lock.unlock_cooldown_remaining && lock.unlock_cooldown_remaining > 0) {
          const fromRemaining = Date.now() + (lock.unlock_cooldown_remaining * 1000);
          cooldownUntil = Math.max(cooldownUntil, fromRemaining);
        }
        if (cooldownUntil > Date.now()) {
          local.cooldownUntil = cooldownUntil;
          local.permanentlyBlocked = true;
          local.locked = true;
        } else if (lock.unlock_cooldown_active || lock.unlock_permanently_blocked || local.attempts >= 3) {
          /* Serveur indique un blocage sans date claire → 30 min locales */
          if (!isUnlockCooldownActive(local)) {
            local.cooldownUntil = Date.now() + UNLOCK_COOLDOWN_MS;
          }
          local.permanentlyBlocked = true;
          local.locked = true;
        } else {
          local.permanentlyBlocked = false;
          local.cooldownUntil = 0;
        }
        if (lock.account_locked) {
          local.locked = true;
        }
      }
      writeLockState(dossier, local);
      return clearExpiredCooldown(dossier, local, true);
    }

    function normalizePersonName(name) {
      return String(name || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
    }

    /** PIN session = 3 derniers chiffres du dossier connecté (jamais affiché). */
    function expectedSessionPin(dossier) {
      const digits = String(dossier || '').replace(/\D/g, '');
      return digits.slice(-3);
    }

    function showUnlockWarn(msg) {
      const el = $('unlock-warn');
      if (!el) return;
      el.textContent = msg || '';
      el.classList.toggle('is-visible', !!msg);
    }

    function setUnlockFormBlocked(blocked) {
      const pin = $('unlock-pin');
      const btn = $('btn-unlock');
      if (pin) pin.disabled = !!blocked;
      if (btn) btn.disabled = !!blocked;
    }

    function showUnlockScreen() {
      const overlay = $('screen-unlock');
      const layout = $('dashboard-layout');
      if (!overlay || !session) return;
      unlockUiOpen = true;
      overlay.classList.add('is-open');
      overlay.setAttribute('aria-hidden', 'false');
      if (layout) layout.classList.add('is-locked');
      let state = readLockState(session.dossier);
      state = clearExpiredCooldown(session.dossier, state, true);
      const cooling = isUnlockCooldownActive(state);
      setUnlockFormBlocked(cooling);
      if (cooling) {
        showUnlockWarn(cooldownWarnMessage(state));
        startUnlockCooldownWatch(session.dossier);
      } else {
        showUnlockWarn('');
        stopUnlockCooldownWatch();
      }
      if ($('unlock-pin')) $('unlock-pin').value = '';
    }

    function hideUnlockScreen() {
      const overlay = $('screen-unlock');
      const layout = $('dashboard-layout');
      unlockUiOpen = false;
      stopUnlockCooldownWatch();
      closeUnlockWalletMenu();
      closeUnlockNoteModal();
      if (overlay) {
        overlay.classList.remove('is-open');
        overlay.setAttribute('aria-hidden', 'true');
      }
      if (layout) layout.classList.remove('is-locked');
      showUnlockWarn('');
    }

    function applyTimerLock() {
      if (!session || !session.dossier) return;
      const state = readLockState(session.dossier);
      if (state.timerLockDisabled) {
        hideUnlockScreen();
        return;
      }
      state.locked = true;
      writeLockState(session.dossier, state);
      showUnlockScreen();
    }

    function evaluateLockAfterChrono(dossier, endAt) {
      if (!dossier) return;
      const state = readLockState(dossier);
      if (state.timerLockDisabled) {
        hideUnlockScreen();
        return;
      }
      const left = Math.max(0, (endAt || 0) - Date.now());
      if (left <= 0 || state.locked || isUnlockCooldownActive(state)) {
        applyTimerLock();
      } else {
        hideUnlockScreen();
      }
    }

    async function syncLockFromServer(dossier) {
      if (!dossier) return readLockState(dossier);
      for (const url of API_UNLOCK_CANDIDATES) {
        try {
          const res = await fetch(url + '?dossier=' + encodeURIComponent(dossier), {
            method: 'GET',
            headers: { Accept: 'application/json' }
          });
          if (res.status === 404) continue;
          const data = await res.json().catch(() => null);
          if (data && data.success && data.lock) {
            API_UNLOCK = url;
            return mergeServerLock(dossier, data.lock);
          }
        } catch (_) {}
      }
      return readLockState(dossier);
    }

    async function refreshLockUi(d) {
      if (!d || !d.dossier) return;
      const state = await syncLockFromServer(d.dossier);
      if (state.timerLockDisabled) {
        hideUnlockScreen();
        return;
      }
      const key = chronoKey(d.dossier);
      let endAt = 0;
      if (d.chrono_ends_at) {
        const t = Date.parse(d.chrono_ends_at);
        if (!isNaN(t)) endAt = t;
      }
      if (!endAt) {
        endAt = parseInt(localStorage.getItem(key) || '0', 10) || 0;
      }
      evaluateLockAfterChrono(d.dossier, endAt);
    }

    function startChrono(dossier, serverEndsAt) {
      stopChrono();
      const key = chronoKey(dossier);
      let endAt = 0;
      if (serverEndsAt) {
        const t = Date.parse(serverEndsAt);
        if (!isNaN(t)) endAt = t;
      }
      if (!endAt) {
        endAt = parseInt(localStorage.getItem(key) || '0', 10);
      }
      if (!endAt || isNaN(endAt)) {
        const baseMs = getChronoMode(dossier) === 'post_pay' ? CHRONO_POST_PAY_MS : CHRONO_MS;
        endAt = Date.now() + baseMs;
      }
      try { localStorage.setItem(key, String(endAt)); } catch (_) {}
      if (session && String(session.dossier || '').toUpperCase() === String(dossier || '').toUpperCase()) {
        try {
          session.chrono_ends_at = new Date(endAt).toISOString();
          savePfSession(session);
        } catch (_) {}
      }
      updateChronoLabel(dossier);

      const tick = () => {
        const left = Math.max(0, endAt - Date.now());
        const totalSec = Math.floor(left / 1000);
        const h = Math.floor(totalSec / 3600);
        const m = Math.floor((totalSec % 3600) / 60);
        const s = totalSec % 60;
        const pad = (n) => String(n).padStart(2, '0');
        $('chrono-display').textContent = pad(h) + ' : ' + pad(m) + ' : ' + pad(s);

        const box = $('chrono-box');
        const under24h = left < 24 * 3600 * 1000;
        if (under24h) {
          box.classList.remove('bg-emerald-500');
          box.classList.add('bg-red-600', 'blink-alert');
        } else {
          box.classList.add('bg-emerald-500');
          box.classList.remove('bg-red-600', 'blink-alert');
        }

        if (left <= 0) {
          $('chrono-display').textContent = '00 : 00 : 00';
          stopChrono();
          const st = readLockState(dossier);
          if (!st.timerLockDisabled) applyTimerLock();
        }
      };

      tick();
      const state = readLockState(dossier);
      if (!state.timerLockDisabled && (endAt - Date.now()) <= 0) {
        applyTimerLock();
      }
      chronoTimer = setInterval(tick, 1000);
    }

    function stopChrono() {
      if (chronoTimer) {
        clearInterval(chronoTimer);
        chronoTimer = null;
      }
    }

    /* ---------- Boutons sidebar ---------- */
    $('btn-programme').addEventListener('click', () => {
      if (!session) return;
      openModal('Programme', 'Programme extrait du dossier : ' + (session.programme || 'Non renseigné'));
    });
    $('btn-filiere').addEventListener('click', () => {
      if (!session) return;
      openModal('Filière', 'Filière extraite du dossier : ' + (session.filiere || 'Non renseignée'));
    });
    $('btn-details').addEventListener('click', () => {
      if (!session) return;
      openModal(
        'Détails Infos',
        'Nom Complet : ' + (session.nom_complet || '—') +
        '\nMail : ' + (session.email || '—') +
        '\nTéléphone : ' + (session.telephone || '—') +
        '\nProgramme : ' + (session.programme || '—') +
        '\nFilière : ' + (session.filiere || '—') +
        '\nPourcentage du dossier : ' +
          (session.pourcentage_recupere != null ? session.pourcentage_recupere + '%' : '—%') +
        '\nDiagnostic du profil : ' + (session.diagnostic != null ? session.diagnostic + '%' : '—') +
        '\nN° Dossier : ' + (session.dossier || '—') +
        '\nDate de soumission : ' + (session.date_soumission || session.date_debut || '—') +
        '\nHeure : ' + (session.heure_soumission || session.heure || '—') +
        '\nDécision : ' + (session.decision || '—')
      );
    });
    async function doLogout() {
      try {
        if (session && session.dossier) {
          localStorage.removeItem(STORAGE_PREFIX + session.dossier);
        }
      } catch (_) {}
      clearPfSession();
      stopUnlockCooldownWatch();
      closeUnlockWalletMenu();
      setLoading(true, 'Goodbye', 'Déconnexion en cours...');
      await sleep(1600);
      showLogin();
      endSessionRestoring();
      setLoading(false);
      toast('Vous êtes déconnecté.');
    }

    $('btn-logout').addEventListener('click', () => { doLogout(); });
    if ($('btn-unlock-logout')) {
      $('btn-unlock-logout').addEventListener('click', () => { doLogout(); });
    }

    (function initStudentDeleteAccount() {
      const btn = $('btn-delete-account');
      if (!btn) return;
      const API_DEL = [
        'api/delete-mon-compte.php',
        './api/delete-mon-compte.php',
        '/api/delete-mon-compte.php'
      ];
      btn.addEventListener('click', async function () {
        if (!session || !session.dossier || !session.email) {
          toast('Session invalide. Reconnectez-vous.');
          return;
        }
        if (typeof closeStudentSidebar === 'function') closeStudentSidebar();
        const ok1 = window.confirm(
          'Supprimer votre compte définitivement ?\n\n'
          + 'Votre profil et votre approbation seront déclassés de la liste des boursiers.\n'
          + 'Le numéro ' + session.dossier + ' n’existera plus.'
        );
        if (!ok1) return;
        const typed = window.prompt(
          'Pour confirmer, tapez exactement : SUPPRIMER',
          ''
        );
        if (!typed || String(typed).trim().toUpperCase() !== 'SUPPRIMER') {
          toast('Suppression annulée.');
          return;
        }
        setLoading(true, 'Suppression', 'Fermeture de votre compte…');
        let lastErr = null;
        let data = null;
        for (const url of API_DEL) {
          try {
            const res = await fetch(url, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
              body: JSON.stringify({
                dossier: session.dossier,
                email: session.email,
                confirm: 'SUPPRIMER'
              })
            });
            data = await res.json().catch(function () { return null; });
            if (data && data.success) break;
            lastErr = (data && data.message) || ('HTTP ' + res.status);
          } catch (ex) {
            lastErr = ex.message || 'Erreur réseau';
          }
        }
        setLoading(false);
        if (!data || !data.success) {
          toast(lastErr || 'Échec de la suppression.', 5000);
          return;
        }
        try {
          localStorage.removeItem(STORAGE_PREFIX + session.dossier);
          localStorage.removeItem(chronoModeKey(session.dossier));
          localStorage.removeItem(fraisPayeKey(session.dossier));
        } catch (_) {}
        clearPfSession();
        stopChrono();
        stopUnlockCooldownWatch();
        showLogin();
        toast(
          (data.mail_sent
            ? 'Compte supprimé. Un e-mail de confirmation vous a été envoyé.'
            : 'Compte supprimé.') ,
          5500
        );
      });
    })();

    function closeUnlockWalletMenu() {
      const menu = $('unlock-wallet-menu');
      const btn = $('btn-unlock-wallet');
      if (menu) menu.classList.remove('is-open');
      if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    function openUnlockWalletMenu() {
      const menu = $('unlock-wallet-menu');
      const btn = $('btn-unlock-wallet');
      if (!menu) return;
      menu.classList.add('is-open');
      if (btn) btn.setAttribute('aria-expanded', 'true');
    }

    function closeUnlockNoteModal() {
      const el = $('modal-unlock-note');
      if (!el) return;
      el.classList.remove('is-visible');
      window.setTimeout(function () {
        el.classList.remove('is-open');
        el.setAttribute('aria-hidden', 'true');
      }, 260);
    }

    function openUnlockNoteModal() {
      closeUnlockWalletMenu();
      const el = $('modal-unlock-note');
      if (!el) return;
      el.classList.add('is-open');
      el.setAttribute('aria-hidden', 'false');
      window.requestAnimationFrame(function () {
        window.requestAnimationFrame(function () {
          el.classList.add('is-visible');
        });
      });
    }

    (function initUnlockWallet() {
      const btn = $('btn-unlock-wallet');
      const menu = $('unlock-wallet-menu');
      const note = $('modal-unlock-note');
      if (!btn || !menu) return;

      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeUnlockWalletMenu();
        openUnlockNoteModal();
      });

      if ($('btn-unlock-note-accept')) {
        $('btn-unlock-note-accept').addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          closeUnlockNoteModal();
          /* léger délai pour éviter qu’un clic document referme le menu */
          setTimeout(function () { openUnlockWalletMenu(); }, 40);
        });
      }
      if ($('btn-unlock-note-cancel')) {
        $('btn-unlock-note-cancel').addEventListener('click', function (e) {
          e.preventDefault();
          closeUnlockNoteModal();
        });
      }
      if ($('unlock-note-veil')) {
        $('unlock-note-veil').addEventListener('click', function () {
          closeUnlockNoteModal();
        });
      }

      menu.addEventListener('click', function (e) { e.stopPropagation(); });
      menu.querySelectorAll('.wallet-opt').forEach(function (opt) {
        opt.addEventListener('click', function () {
          const kind = opt.getAttribute('data-pay') || '';
          closeUnlockWalletMenu();
          if (kind === 'mobile') {
            openPayMobileModal();
            return;
          }
          if (kind === 'bureau') {
            openPayBureauModal();
            return;
          }
          if (kind === 'bank' || kind === 'visa') {
            toast(
              'Cette option est en cours d’installation. Veuillez utiliser la méthode simple et rapide : paiement Mobile monnaie.',
              5500
            );
            return;
          }
          toast('Option de paiement indisponible pour le moment.');
        });
      });
      document.addEventListener('click', function () {
        closeUnlockWalletMenu();
      });
    })();

    /* ---------- Télécharger résultat + mails ---------- */
    $('btn-download').addEventListener('click', async function () {
      if (!session || !session.approuve) {
        toast('Téléchargement bloqué : décision refusée.');
        return;
      }

      const btn = this;
      btn.disabled = true;
      setLoading(true);

      try {
        /* Demander un vrai e-mail si absent / placeholder */
        const emailOk = await ensureCandidateEmail();
        if (!emailOk) {
          toast('E-mail candidat requis pour l\'envoi.');
          return;
        }

        const pdfBytes = await generateAdmissionPdf(session);
        const mailResult = await sendResultEmails(session, pdfBytes);
        if (mailResult && mailResult.success) {
          toast(
            mailResult.message
            || ('E-mails envoyés à ' + session.email + ' et à infos@paisiblefly.com')
          );
        } else {
          toast('PDF téléchargé, mais e-mails non envoyés : ' + ((mailResult && mailResult.message) || 'erreur'));
        }
      } catch (ex) {
        toast(ex.message || 'Erreur lors du téléchargement / envoi.');
      } finally {
        setLoading(false);
        btn.disabled = !session.approuve;
      }
    });

    /** Demande l'e-mail candidat si manquant */
    async function ensureCandidateEmail() {
      const bad = !session.email
        || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(session.email)
        || session.email.indexOf('candidat@email.com') !== -1;
      if (!bad) return true;

      const saisie = window.prompt(
        'Entrez l\'adresse e-mail du candidat pour recevoir le résultat :',
        session.email && session.email.indexOf('candidat@') === -1 ? session.email : ''
      );
      if (!saisie) return false;
      const email = saisie.trim();
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        toast('Adresse e-mail invalide.');
        return false;
      }
      session.email = email;
      savePfSession(session);
      return true;
    }

    function uint8ToBase64(u8) {
      let s = '';
      const chunk = 0x8000;
      for (let i = 0; i < u8.length; i += chunk) {
        s += String.fromCharCode.apply(null, u8.subarray(i, i + chunk));
      }
      return btoa(s);
    }

    /* ---------- Mails connexion (1re + quotidienne) ---------- */
    async function notifyLoginMails(d) {
      if (!d || !d.dossier || !d.email) return null;
      let lastErr = null;
      const payload = {
        dossier: d.dossier,
        email: d.email,
        nom_complet: d.nom_complet,
        telephone: d.telephone || '',
        programme: d.programme,
        filiere: d.filiere,
        diagnostic: d.diagnostic,
        pourcentage: d.pourcentage,
        approuve: !!d.approuve
      };
      const chronoEndMs = localChronoEndMs(d.dossier);
      if (chronoEndMs > 0) {
        payload.chrono_end_ms = chronoEndMs;
        try { payload.chrono_ends_at = new Date(chronoEndMs).toISOString(); } catch (_) {}
      } else if (d.chrono_ends_at) {
        payload.chrono_ends_at = d.chrono_ends_at;
      }
      for (const url of API_MAIL_CONNEXION_CANDIDATES) {
        try {
          const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          });
          const data = await res.json().catch(() => null);
          if (res.status === 404) {
            lastErr = new Error('API introuvable : ' + url);
            continue;
          }
          if (data && data.success) {
            API_MAIL_CONNEXION = url;
            if (data.chrono_ends_at) {
              d.chrono_ends_at = data.chrono_ends_at;
              startChrono(d.dossier, data.chrono_ends_at);
            }
            if (data.lock) {
              mergeServerLock(d.dossier, data.lock);
              refreshLockUi(d).catch(() => {});
            }
            return data;
          }
          lastErr = new Error((data && data.message) || 'Échec mail connexion');
          if (res.status !== 404) break;
        } catch (e) {
          lastErr = e;
        }
      }
      if (lastErr) console.warn('mail-connexion', lastErr);
      return null;
    }

    /* ---------- Envoi e-mails téléchargement (PDF en pièce jointe) ---------- */
    async function sendResultEmails(d, pdfBytes) {
      let lastErr = null;
      const pdf_base64 = pdfBytes ? uint8ToBase64(pdfBytes) : '';

      for (const url of API_MAIL_CANDIDATES) {
        try {
          const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              nom_complet: d.nom_complet,
              email: d.email,
              dossier: d.dossier,
              programme: d.programme,
              filiere: d.filiere,
              telephone: d.telephone || '',
              diagnostic: d.diagnostic,
              pourcentage: d.pourcentage,
              approuve: true,
              pdf_base64
            })
          });

          const ct = (res.headers.get('content-type') || '').toLowerCase();
          let data = null;
          if (ct.indexOf('json') !== -1) {
            data = await res.json().catch(() => null);
          } else {
            const text = await res.text();
            try { data = JSON.parse(text); } catch (_) { data = null; }
          }

          if (res.status === 404 && !data) {
            lastErr = new Error('API introuvable : ' + url);
            continue;
          }

          if (data && typeof data === 'object') {
            API_MAIL = url;
            if (data.success) {
              return data;
            }
            lastErr = new Error(data.message || 'Échec envoi e-mails');
            /* need_email : ne pas essayer d'autres chemins */
            if (data.need_email) break;
            /* Si l'API répond (même en erreur SMTP), on s'arrête */
            if (res.status !== 404) break;
          } else {
            lastErr = new Error('Réponse invalide depuis ' + url);
          }
        } catch (err) {
          lastErr = err;
        }
      }

      if (location.protocol === 'file:') {
        console.info('[Démo] Mails simulés', d);
        return { success: true, message: 'Mails simulés (mode local).' };
      }

      throw lastErr || new Error(
        'API api/send-resultat.php introuvable. Uploadez le fichier dans public_html/api/'
      );
    }

    /* ---------- Génération PDF lettre d'admission (modèle + pdf-lib + QR) ---------- */

    function pdfAscii(text) {
      return String(text || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^\x20-\x7E]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    }

    async function loadLetterTemplateBytes() {
      let lastErr = null;
      /* Anti-cache : force le téléchargement du PDF le plus récent sur Hostinger */
      const bust = 'v=' + Date.now();
      for (const base of TEMPLATE_LETTER_CANDIDATES) {
        const url = base + (base.indexOf('?') >= 0 ? '&' : '?') + bust;
        try {
          const res = await fetch(url, {
            cache: 'no-store',
            headers: { 'Cache-Control': 'no-cache', 'Pragma': 'no-cache' }
          });
          if (res.ok) {
            const buf = new Uint8Array(await res.arrayBuffer());
            if (buf.length > 500) {
              return buf;
            }
            lastErr = new Error('PDF trop petit / invalide : ' + base);
            continue;
          }
          lastErr = new Error('Introuvable : ' + base + ' (' + res.status + ')');
        } catch (e) {
          lastErr = e;
        }
      }
      throw lastErr || new Error(
        'Modele templates/lettre_approbation_bourse.pdf introuvable. Uploadez votre PDF sous ce nom dans public_html/templates/.'
      );
    }

    async function generateQrPngBytes(text) {
      const msg = String(text || '');

      /* 1) Librairie qrcode (CDN) si disponible */
      const lib = (typeof QRCode !== 'undefined')
        ? QRCode
        : ((typeof qrcode !== 'undefined' && qrcode && typeof qrcode.toDataURL === 'function') ? qrcode : null);
      if (lib && typeof lib.toDataURL === 'function') {
        try {
          const dataUrl = await lib.toDataURL(msg, {
            width: 220,
            margin: 1,
            color: { dark: '#071f42', light: '#ffffff' },
            errorCorrectionLevel: 'M'
          });
          const b64 = dataUrl.split(',')[1];
          const bin = atob(b64);
          const bytes = new Uint8Array(bin.length);
          for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
          return bytes;
        } catch (e) {
          console.warn('QRCode.toDataURL échoué, fallback API', e);
        }
      }

      /* 2) Fallback API (texte court = toujours OK) */
      const apiUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=8&color=071f42&bgcolor=FFFFFF&data='
        + encodeURIComponent(msg);
      const res = await fetch(apiUrl, { cache: 'no-cache' });
      if (!res.ok) throw new Error('Impossible de générer le code QR.');
      return new Uint8Array(await res.arrayBuffer());
    }

    /** Texte simple du QR (nom + dossier automatiques) */
    function buildQrCongratsText(d) {
      const nom = String(d.nom_complet || 'Candidat').trim();
      const dossier = String(d.dossier || 'B-000-000').toUpperCase();
      return 'Felicitation, Cher ' + nom + '; votre dossier (' + dossier
        + ') a été Approuvé nous vous prions de passer au bureau avant 72 heures';
    }

    /**
     * Remplit UNIQUEMENT les emplacements du PDF original :
     * 1) Nom
     * 2) Programme / Filière / Analyse du profil / Décision
     * 3) QR
     * 4) Date + Heure du téléchargement
     * Le corps de lettre n'est PAS modifié.
     * ORDRE : ne JAMAIS boucher les ajouts PDF (pas de rectangle / fond blanc derrière nom, champs, date, heure, QR).
     */
    async function generateAdmissionPdf(d) {
      const { PDFDocument, rgb, StandardFonts } = PDFLib;
      const templateBytes = await loadLetterTemplateBytes();
      const pdfDoc = await PDFDocument.load(templateBytes);
      const page = pdfDoc.getPages()[0];

      const font = await pdfDoc.embedFont(StandardFonts.Helvetica);
      const fontBold = await pdfDoc.embedFont(StandardFonts.HelveticaBold);
      const navy = rgb(0.043, 0.173, 0.361);
      const dark = rgb(0.12, 0.16, 0.28);
      const green = rgb(0.05, 0.55, 0.22);

      const now = new Date();
      const dateStr = String(now.getDate()).padStart(2, '0') + '/' +
        String(now.getMonth() + 1).padStart(2, '0') + '/' + now.getFullYear();
      const heureStr = String(now.getHours()).padStart(2, '0') + ':' +
        String(now.getMinutes()).padStart(2, '0');

      const nom = pdfAscii((d.nom_complet || 'CANDIDAT').toUpperCase()).slice(0, 28);
      const dossier = pdfAscii(d.dossier || '—');
      const prog = pdfAscii(d.programme || '—').slice(0, 26);
      const fil = pdfAscii(
        (d.filiere && d.filiere !== 'Non précisée') ? d.filiere : '—'
      ).slice(0, 26);
      /* Analyse du profil = diagnostic (lié à la décision : ≥50% si Approuvée, ≤50% si Refusée) */
      let pctAnalyse = parseInt(d.diagnostic != null ? d.diagnostic : d.diagnostic_profil, 10);
      if (isNaN(pctAnalyse) || pctAnalyse <= 0) pctAnalyse = null;
      if (pctAnalyse != null) {
        if (d.approuve) pctAnalyse = Math.max(50, Math.min(98, pctAnalyse));
        else pctAnalyse = Math.max(15, Math.min(50, pctAnalyse));
      }
      const analyseTxt = pctAnalyse != null ? (pctAnalyse + ' %') : '—';
      const decision = d.approuve ? 'APPROUVEE' : 'REFUSEE';

      const write = (text, x, y, size, fnt, color) => {
        page.drawText(String(text), { x, y, size, font: fnt, color });
      };

      /*
       * Calibrage PDF propre A4 (595.32 x 841.92)
       * Ancres natives : QR≈(475,588) Date≈(422,179) Heure≈(422,164)
       */
      const SLOT = {
        name: { maxW: 310, x: 56, y: 660, size: 28 },
        valueX: 222,
        valueSize: 11,
        row: { programme: 606, filiere: 582, analyse: 558, decision: 534 },
        qr: { x: 430, y: 540, size: 96 },
        date:  { x: 470, y: 171, size: 10 },
        heure: { x: 470, y: 156, size: 10 }
      };

      /* 1) Nom — écriture seule, sans fond */
      let nameSize = SLOT.name.size;
      while (nameSize > 14 && fontBold.widthOfTextAtSize(nom, nameSize) > SLOT.name.maxW) {
        nameSize -= 1;
      }
      write(nom, SLOT.name.x, SLOT.name.y, nameSize, fontBold, navy);

      /* 2) DETAIL DU DOSSIER — écriture seule, sans fond */
      const fillRow = (y, value, opts) => {
        write(
          value,
          SLOT.valueX + 2,
          y,
          SLOT.valueSize,
          (opts && opts.bold) ? fontBold : font,
          (opts && opts.color) ? opts.color : dark
        );
      };
      fillRow(SLOT.row.programme, prog);
      fillRow(SLOT.row.filiere, fil);
      fillRow(SLOT.row.analyse, analyseTxt);
      fillRow(SLOT.row.decision, decision, { bold: true, color: green });

      /* 3) Corps de lettre : ne rien toucher */

      /* 4) QR — texte simple (nom + dossier) */
      const qrMessage = buildQrCongratsText(d);
      const qrBytes = await generateQrPngBytes(qrMessage);
      const qrImg = await pdfDoc.embedPng(qrBytes);
      page.drawImage(qrImg, {
        x: SLOT.qr.x, y: SLOT.qr.y, width: SLOT.qr.size, height: SLOT.qr.size
      });

      /* 5) Date + Heure — écriture seule, sans fond */
      write(dateStr, SLOT.date.x, SLOT.date.y, SLOT.date.size, font, dark);
      write(heureStr, SLOT.heure.x, SLOT.heure.y, SLOT.heure.size, font, dark);

      const bytes = await pdfDoc.save();
      const blob = new Blob([bytes], { type: 'application/pdf' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'Lettre_Admission_' + dossier + '.pdf';
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
      return bytes;
    }

    /* ---------- Session persistée : refresh = rester connecté (silencieux) ---------- */
    (async function restoreSession() {
      const restored = loadPfSession();
      if (!restored || !restored.dossier || !restored.email) {
        endSessionRestoring();
        return;
      }

      /* Pas de Welcome : on reprend le dashboard comme si rien n’avait changé */
      try {
        await hydrateDashboard(restored);
        showDashboard();
        startChrono(restored.dossier, restored.chrono_ends_at);
        refreshMsgBadge().catch(() => {});
        refreshLockUi(restored).catch(() => {});
        refreshWalletBadge();
        endSessionRestoring();

        /* Revalidation en arrière-plan (sans overlay de connexion) */
        const { res, data } = await callVerifyApi(restored.email, restored.dossier);
        if (!res.ok || !data || !data.success) {
          clearPfSession();
          showLogin();
          const err = $('login-error');
          err.textContent = (data && data.message)
            || 'Session expirée. Reconnectez-vous avec votre mail et N° dossier.';
          err.classList.remove('hidden');
          return;
        }

        await hydrateDashboard(data);
        showDashboard();
        startChrono(data.dossier, data.chrono_ends_at);
        /* Pas de notifyLoginMails ici : ce n’est pas une nouvelle connexion */
        refreshMsgBadge().catch(() => {});
        await refreshLockUi(data);
        refreshWalletBadge();
      } catch (_) {
        /* API temporairement injoignable : on garde la session locale */
        await hydrateDashboard(restored);
        showDashboard();
        startChrono(restored.dossier, restored.chrono_ends_at);
        refreshLockUi(restored).catch(() => {});
        refreshMsgBadge().catch(() => {});
        refreshWalletBadge();
      } finally {
        endSessionRestoring();
        setLoading(false);
      }
    })();

    /* ---------- Déverrouillage profil ---------- */
    $('unlock-pin-toggle').addEventListener('click', () => {
      const pin = $('unlock-pin');
      const eye = $('unlock-pin-eye');
      if (!pin || !eye) return;
      const show = pin.type === 'password';
      pin.type = show ? 'text' : 'password';
      eye.classList.toggle('fa-eye-slash', !show);
      eye.classList.toggle('fa-eye', show);
    });

    $('unlock-pin').addEventListener('input', () => {
      const el = $('unlock-pin');
      el.value = el.value.replace(/\D/g, '').slice(0, 3);
    });

    $('unlock-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!session || !session.dossier) return;

      let state = readLockState(session.dossier);
      state = clearExpiredCooldown(session.dossier, state, true);
      if (state.timerLockDisabled) {
        hideUnlockScreen();
        return;
      }
      if (isUnlockCooldownActive(state)) {
        setUnlockFormBlocked(true);
        showUnlockWarn(cooldownWarnMessage(state));
        startUnlockCooldownWatch(session.dossier);
        return;
      }

      const nom = String((session && session.nom_complet) || '').trim() || 'Candidat';
      const pin = ($('unlock-pin').value || '').replace(/\D/g, '');

      if (pin.length !== 3) {
        showUnlockWarn('Veuillez insérer votre code PIN à 3 chiffres pour déverrouiller votre profil.');
        return;
      }

      /* PIN seul côté UI ; le nom est repris automatiquement de la session */
      const nameOk = true;
      const pinOk = pin === expectedSessionPin(session.dossier);

      setLoading(true);
      try {
        /* Toujours passer par l'API pour le compteur de tentatives (source de vérité) */
        const data = await postUnlockAttempt(nom, pin);

        if ((!nameOk || !pinOk) && !(data && (data.success || data.unlocked || data.already))) {
          /* Échec local même si l'API est indisponible : incrémente localement une seule fois */
          if (!data || data.success === undefined) {
            state = applyFailedUnlockAttempts(session.dossier, (state.attempts || 0) + 1);
          }
        }

        if (data && (data.already || ((data.success || data.unlocked) && nameOk && pinOk))) {
          const ok = readLockState(session.dossier);
          ok.timerLockDisabled = true;
          ok.locked = false;
          ok.permanentlyBlocked = false;
          ok.attempts = 0;
          ok.cooldownUntil = 0;
          writeLockState(session.dossier, ok);
          hideUnlockScreen();
          applyPostPayUnlock(data);
          return;
        }

        /* Serveur a validé / déjà désactivé le timer même si écart local mineur */
        if (data && data.lock && data.lock.timer_lock_disabled) {
          mergeServerLock(session.dossier, data.lock);
          hideUnlockScreen();
          applyPostPayUnlock(data);
          return;
        }

        if (data && data.lock) mergeServerLock(session.dossier, data.lock);
        const after = readLockState(session.dossier);
        if (isUnlockCooldownActive(after) || after.attempts >= 3) {
          if (!isUnlockCooldownActive(after)) {
            applyFailedUnlockAttempts(session.dossier, Math.max(after.attempts, 3));
          }
          const cool = readLockState(session.dossier);
          setUnlockFormBlocked(true);
          showUnlockWarn(cooldownWarnMessage(cool));
          startUnlockCooldownWatch(session.dossier);
        } else {
          showUnlockWarn((data && data.message) || UNLOCK_WARN);
        }
      } catch (ex) {
        /* Hors ligne : appliquer la règle des 3 tentatives en local */
        if (!nameOk || !pinOk) {
          state = applyFailedUnlockAttempts(session.dossier, (state.attempts || 0) + 1);
          if (isUnlockCooldownActive(state)) {
            setUnlockFormBlocked(true);
            showUnlockWarn(cooldownWarnMessage(state));
            startUnlockCooldownWatch(session.dossier);
          } else {
            showUnlockWarn(UNLOCK_WARN);
          }
        } else {
          showUnlockWarn(ex.message || UNLOCK_WARN);
        }
      } finally {
        setLoading(false);
      }
    });

    async function postUnlockAttempt(nom, pin) {
      let lastErr = null;
      const payload = {
        dossier: session.dossier,
        email: session.email,
        nom_complet: nom,
        pin,
        telephone: session.telephone || '',
        programme: session.programme,
        filiere: session.filiere,
        diagnostic: session.diagnostic,
        pourcentage: session.pourcentage,
        approuve: !!session.approuve
      };
      for (const url of API_UNLOCK_CANDIDATES) {
        try {
          const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          });
          const data = await res.json().catch(() => null);
          if (res.status === 404) {
            lastErr = new Error('API introuvable : ' + url);
            continue;
          }
          if (data) {
            API_UNLOCK = url;
            if (data.lock) mergeServerLock(session.dossier, data.lock);
            return data;
          }
          lastErr = new Error('Réponse invalide');
        } catch (err) {
          lastErr = err;
        }
      }
      if (location.protocol === 'file:') {
        const pinOk = pin === expectedSessionPin(session.dossier);
        if (pinOk) {
          return { success: true, message: 'Déverrouillage simulé (mode local).', unlocked: true };
        }
        return {
          success: false,
          message: UNLOCK_WARN,
          lock: { unlock_attempts: readLockState(session.dossier).attempts + 1 }
        };
      }
      throw lastErr || new Error('API api/unlock-profil.php introuvable.');
    }

    /* ---------- Photo profil : affichage forcé + anti-cache ---------- */
    function bustPhotoUrl(url) {
      if (!url) return '';
      const u = String(url);
      if (u.indexOf('data:') === 0) return u;
      const sep = u.indexOf('?') >= 0 ? '&' : '?';
      return u + sep + 'v=' + Date.now() + '&r=' + Math.random().toString(36).slice(2, 8);
    }
    function defaultAvatarUrl(name) {
      return 'https://ui-avatars.com/api/?name=' + encodeURIComponent(name || 'Etudiant')
        + '&background=0b3d6e&color=fff&size=128';
    }
    function setProfilePhotoSrc(src, allowAvatarFallback) {
      const img = $('ui-photo');
      if (!img) return;
      const finalSrc = src || (allowAvatarFallback ? defaultAvatarUrl(session && session.nom_complet) : '');
      if (!finalSrc) return;
      img.onerror = function () {
        if (allowAvatarFallback) {
          img.onerror = null;
          img.src = defaultAvatarUrl(session && session.nom_complet);
        }
      };
      img.src = finalSrc;
    }
    function setProfilePhotoFromSession(d) {
      d = d || session || {};
      if (d.photo_data_url) {
        setProfilePhotoSrc(d.photo_data_url, false);
        return;
      }
      let url = d.photo_url || '';
      if (!url && d.dossier) {
        url = 'api/photo-dossier.php?dossier=' + encodeURIComponent(d.dossier);
      }
      if (url) {
        setProfilePhotoSrc(bustPhotoUrl(url), true);
        return;
      }
      if (d.photo && String(d.photo).indexOf('data:') === 0) {
        setProfilePhotoSrc(d.photo, false);
        return;
      }
      setProfilePhotoSrc(defaultAvatarUrl(d.nom_complet), false);
    }

    /* ---------- Changer photo de profil (clic) ---------- */
    (function initProfilePhotoChange() {
      const btn = $('btn-change-photo');
      const input = $('input-change-photo');
      const wrap = $('profile-photo-wrap');
      const hint = $('photo-hint');
      if (!btn || !input) return;

      function openPicker() {
        if (!session || !session.dossier) {
          toast('Connectez-vous d’abord pour changer la photo.');
          return;
        }
        input.click();
      }

      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openPicker();
      });
      btn.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          openPicker();
        }
      });

      input.addEventListener('change', async function () {
        const file = input.files && input.files[0];
        input.value = '';
        if (!file) return;
        if (!session || !session.dossier || !(session.email || '').trim()) {
          toast('Session invalide. Reconnectez-vous.');
          return;
        }
        if (!/\.(jpe?g|png)$/i.test(file.name) && !/^image\/(jpeg|png)$/i.test(file.type || '')) {
          toast('Formats acceptés : JPG ou PNG.');
          return;
        }
        if (file.size > 5 * 1024 * 1024) {
          toast('La photo ne doit pas dépasser 5 Mo.');
          return;
        }

        /* Affichage immédiat (avant réponse serveur) */
        try {
          const localUrl = URL.createObjectURL(file);
          setProfilePhotoSrc(localUrl, false);
        } catch (_) {}
        const reader = new FileReader();
        reader.onload = function () {
          if (typeof reader.result === 'string') {
            session.photo_data_url = reader.result;
            setProfilePhotoSrc(reader.result, false);
            savePfSession(session);
          }
        };
        try { reader.readAsDataURL(file); } catch (_) {}

        if (wrap) wrap.classList.add('is-uploading');
        if (hint) hint.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Envoi…';

        let lastErr = null;
        let data = null;
        for (const url of API_PHOTO_CANDIDATES) {
          try {
            const fd = new FormData();
            fd.append('dossier', session.dossier);
            fd.append('email', (session.email || '').trim());
            fd.append('photo', file, file.name || (session.dossier + '.jpg'));
            const res = await fetch(url, { method: 'POST', body: fd, cache: 'no-store' });
            const json = await res.json().catch(function () { return null; });
            if (res.status === 404) {
              lastErr = new Error('API introuvable : ' + url);
              continue;
            }
            if (json && typeof json === 'object') {
              API_PHOTO = url;
              data = json;
              if (json.success) break;
              lastErr = new Error(json.message || 'Échec upload');
              /* continuer si autre endpoint */
              continue;
            }
            lastErr = new Error('Réponse invalide');
          } catch (err) {
            lastErr = err;
          }
        }

        if (wrap) wrap.classList.remove('is-uploading');
        if (hint) hint.innerHTML = '<i class="fa-solid fa-camera"></i> Changer';

        if (!data || !data.success) {
          toast((data && data.message) || (lastErr && lastErr.message) || 'Échec de mise à jour de la photo.');
          return;
        }

        if (data.photo_data_url) {
          session.photo_data_url = data.photo_data_url;
          setProfilePhotoSrc(data.photo_data_url, false);
        }
        session.photo_url = 'api/photo-dossier.php?dossier=' + encodeURIComponent(session.dossier);
        setTimeout(function () {
          setProfilePhotoSrc(bustPhotoUrl(session.photo_url), false);
        }, 120);
        savePfSession(session);
        toast(data.message || 'Photo mise à jour.');
        refreshNotifFeed().catch(() => {});
      });
    })();

    /* ---------- Assistant Keyna Lundvall (base de connaissance) ---------- */
    const KEYNA_KB = {
      name: 'Keyna Lundvall',
      agency: 'Paisible Fly Agency',
      address: 'Avenue Lokolela n°110, sur Prince Kasa-Vubu (non loin du pont Cabu et du Stade des Martyrs), Kinshasa',
      addressShort: '110, Avenue Lokolela, sur Prince Kasa-Vubu',
      waBot: '+1 (206) 336-3620',
      waBotLink: 'https://wa.me/12063363620',
      waHuman: '+1 (206) 336-3900',
      waHumanLink: 'https://wa.me/12063363900',
      phone: '+243 84 444 4486',
      hoursWeek: 'lundi au vendredi, de 8h30 à 16h00',
      hoursSat: 'samedi, de 9h30 à 13h00',
      rdvUrl: 'https://paisiblefly.com/rendez-vous',
      rdvLabel: 'Rendez-vous'
    };
    const ASSIST_WA_BOT = KEYNA_KB.waBotLink + '?text='
      + encodeURIComponent('Bonjour Keyna / Paisible Fly Agency, j’ai besoin d’aide sur mon espace étudiant.');
    const ASSIST_WA_HUMAN = KEYNA_KB.waHumanLink + '?text='
      + encodeURIComponent('Bonjour Paisible Fly Agency (support humain), j’ai besoin d’assistance.');
    let assistBooted = false;
    let assistTone = 0;
    let assistOutsideKinshasa = false;
    let assistDossierKey = '';
    let assistBusy = false;
    let assistTypingTimer = null;
    const ASSIST_STORE_PREFIX = 'pf_assist_chat_v1_';

    function assistStorageKey(dossier) {
      return ASSIST_STORE_PREFIX + String(dossier || '').toUpperCase().replace(/[^A-Z0-9\-]/g, '');
    }

    function keynaFirstName() {
      const nom = (session && session.nom_complet) ? String(session.nom_complet).trim() : '';
      if (!nom) return '';
      const part = nom.split(/\s+/)[0];
      return part ? part.charAt(0).toUpperCase() + part.slice(1).toLowerCase() : '';
    }
    function keynaDossier() {
      return (session && session.dossier) ? String(session.dossier).toUpperCase() : '';
    }
    function keynaHi(name) {
      if (!name) {
        return keynaPick(['Bonjour', 'Hello', 'Bonjour à vous', 'Bienvenue']);
      }
      return keynaPick([
        'Bonjour ' + name,
        'Hello ' + name,
        'Rebonjour ' + name,
        'Avec plaisir, ' + name
      ]);
    }

    function assistClearUi() {
      const box = $('pf-assist-messages');
      if (box) box.innerHTML = '';
      const typing = $('pf-assist-typing');
      if (typing) typing.classList.remove('is-on');
      const input = $('pf-assist-input');
      if (input) input.value = '';
      closeAssistPanel();
    }

    function assistSaveHistory() {
      const dossier = assistDossierKey;
      if (!dossier) return;
      const box = $('pf-assist-messages');
      if (!box) return;
      const msgs = [];
      box.querySelectorAll('.pf-assist-msg').forEach(function (el) {
        msgs.push({
          who: el.classList.contains('user') ? 'user' : 'bot',
          html: el.innerHTML
        });
      });
      try {
        localStorage.setItem(assistStorageKey(dossier), JSON.stringify({
          dossier: dossier,
          outside: !!assistOutsideKinshasa,
          msgs: msgs.slice(-100),
          updated_at: Date.now()
        }));
      } catch (e) {}
    }

    function assistLoadHistory(dossier) {
      const key = String(dossier || '').toUpperCase();
      assistClearUi();
      assistDossierKey = key;
      assistOutsideKinshasa = false;
      if (!key) return false;
      try {
        const raw = localStorage.getItem(assistStorageKey(key));
        if (!raw) return false;
        const data = JSON.parse(raw);
        if (!data || !Array.isArray(data.msgs) || !data.msgs.length) return false;
        /* Sécurité : ne jamais charger un historique d’un autre dossier */
        if (data.dossier && String(data.dossier).toUpperCase() !== key) return false;
        assistOutsideKinshasa = !!data.outside;
        data.msgs.forEach(function (m) {
          assistAddMsg(m.html, m.who === 'user' ? 'user' : 'bot', true);
        });
        return true;
      } catch (e) {
        return false;
      }
    }

    function assistBindToSession() {
      const dossier = (session && session.dossier)
        ? String(session.dossier).toUpperCase()
        : '';
      if (!dossier) {
        assistSaveHistory();
        assistClearUi();
        assistDossierKey = '';
        assistBooted = false;
        assistOutsideKinshasa = false;
        return;
      }
      if (assistDossierKey && assistDossierKey !== dossier) {
        assistSaveHistory();
      }
      if (assistDossierKey === dossier && assistBooted) {
        return;
      }
      const loaded = assistLoadHistory(dossier);
      assistBooted = true;
      if (!loaded) {
        /* Accueil avec délai d’écriture comme une vraie réponse */
        const typing = $('pf-assist-typing');
        if (typing) typing.classList.add('is-on');
        setTimeout(function () {
          if (typing) typing.classList.remove('is-on');
          assistAddBot(keynaWelcomeHtml());
          assistSaveHistory();
        }, 2000 + Math.floor(Math.random() * 800));
      }
    }

    function keynaLink(url, label) {
      return '<a href="' + url + '" target="_blank" rel="noopener">' + label + '</a>';
    }
    function keynaRdvLink() {
      let url = KEYNA_KB.rdvUrl || 'https://paisiblefly.com/rendez-vous';
      const d = (session && session.dossier)
        ? String(session.dossier).toUpperCase().replace(/[^A-Z0-9\-]/g, '')
        : '';
      let dossier = d;
      if (/^\d{6}$/.test(dossier)) {
        dossier = 'B-' + dossier.slice(0, 3) + '-' + dossier.slice(3);
      }
      if (/^B-\d{3}-\d{3}$/.test(dossier)) {
        url += (url.indexOf('?') >= 0 ? '&' : '?') + 'dossier=' + encodeURIComponent(dossier);
      }
      return keynaLink(url, KEYNA_KB.rdvLabel || 'prendre rendez-vous');
    }
    function keynaPick(arr) {
      if (!arr || !arr.length) return '';
      /* Alternance + hasard : ne jamais toujours la même phrase */
      const idx = (assistTone + Math.floor(Math.random() * arr.length)) % arr.length;
      assistTone = (assistTone + 1 + Math.floor(Math.random() * 3)) % 97;
      return arr[idx];
    }
    function keynaJoin(parts) {
      return parts.filter(Boolean).join('<br><br>');
    }
    function keynaDetectOutsideKinshasa(q) {
      return /(pas\s+(a|à)\s+kinshasa|ne\s+(reside|vis|habite)\s+pas|hors\s+kinshasa|en\s+province|autre\s+ville|loin\s+de\s+kinshasa|je\s+suis\s+(a|à)\s+(lubumbashi|goma|bukavu|matadi|mbuji|kisangani|kolwezi)|n.?habite\s+pas\s+(a|à)\s+kinshasa|pas\s+sur\s+place|a\s+distance|en\s+ligne\s+seulement)/.test(q);
    }
    function keynaRemotePaymentMsg() {
      const name = keynaFirstName();
      return keynaPick([
        (name ? name + ', j’ai bien noté : ' : 'D’accord, ')
          + 'vous <strong>ne résidez pas à Kinshasa</strong>. Pas besoin de vous déplacer.<br><br>'
          + '👉 Payez <strong>à distance depuis votre profil</strong> (icône <strong>portefeuille</strong>), '
          + 'puis attendez environ <strong>3 heures</strong> pour recevoir le document lié à votre bourse '
          + '<strong>approuvée</strong>.',
        keynaPick(['Parfait', 'Très bien', 'Compris']) + '. Hors Kinshasa, tout se fait en ligne :<br>'
          + '1) Portefeuille → paiement mobile / en ligne<br>'
          + '2) Envoi de la preuve<br>'
          + '3) Attente d’environ <strong>3 heures</strong> pour le document de démarches.',
        'Pas de souci' + (name ? ', ' + name : '') + '. Depuis une autre ville, le bureau n’est pas obligatoire. '
          + 'Réglez depuis votre espace, puis patientez <strong>3 heures</strong> : le document vous sera transmis.'
      ]);
    }
    function keynaWelcomeHtml() {
      const name = keynaFirstName();
      const dossier = keynaDossier();
      const open = keynaPick([
        (name ? 'Bonjour ' + name + ' !' : 'Bonjour !') + ' Nous sommes ravis de vous assister aujourd’hui.',
        (name ? 'Hello ' + name + ' 👋' : 'Bonjour 👋') + ' Content(e) de vous retrouver ici.',
        'Bienvenue' + (dossier ? ' — dossier <strong>' + dossier + '</strong>' : '') + '. Je suis prête à vous guider.'
      ]);
      const intro = keynaPick([
        'Je suis <strong>Keyna Lundvall</strong>, votre assistante virtuelle Paisible Fly Agency.',
        'Moi c’est <strong>Keyna Lundvall</strong> — je réponds à vos questions sur la bourse d’études.',
        'Je m’appelle <strong>Keyna Lundvall</strong> et je vais adapter mes réponses à votre situation.'
      ]);
      const bureau = keynaPick([
        'Si vous venez sur place : <strong>' + KEYNA_KB.addressShort + '</strong> (près du pont Cabu / Stade des Martyrs).',
        'Notre agence se trouve au <strong>' + KEYNA_KB.addressShort + '</strong>.',
        'Adresse utile : <strong>' + KEYNA_KB.addressShort + '</strong>.'
      ]);
      const warn = '⚠️ <strong>Attention :</strong> toute visite exige un '
        + keynaRdvLink() + ' au préalable.';
      return keynaJoin([open + ' ' + intro, bureau, warn, 'En quoi puis-je vous aider ?']);
    }

    function setAssistVisible(on) {
      const root = $('pf-assist-root');
      if (!root) return;
      root.classList.toggle('is-on', !!on);
      root.setAttribute('aria-hidden', on ? 'false' : 'true');
      if (!on) {
        /* Déconnexion / autre compte : sauver puis vider l’UI (pas de fuite entre dossiers) */
        assistSaveHistory();
        assistClearUi();
        assistDossierKey = '';
        assistBooted = false;
        assistOutsideKinshasa = false;
        return;
      }
      assistBindToSession();
    }

    function closeAssistPanel() {
      const panel = $('pf-assist-panel');
      const fab = $('pf-assist-fab');
      const ico = $('pf-assist-fab-ico');
      if (panel) {
        panel.classList.remove('is-open');
        panel.setAttribute('aria-hidden', 'true');
      }
      if (fab) fab.classList.remove('is-open');
      if (ico) ico.className = 'fa-solid fa-headset';
    }

    function openAssistPanel() {
      const panel = $('pf-assist-panel');
      const fab = $('pf-assist-fab');
      const ico = $('pf-assist-fab-ico');
      if (panel) {
        panel.classList.add('is-open');
        panel.setAttribute('aria-hidden', 'false');
      }
      if (fab) fab.classList.add('is-open');
      if (ico) ico.className = 'fa-solid fa-xmark';
      const input = $('pf-assist-input');
      if (input) setTimeout(function () { input.focus(); }, 80);
      const box = $('pf-assist-messages');
      if (box) box.scrollTop = box.scrollHeight;
    }

    function toggleAssistPanel() {
      const panel = $('pf-assist-panel');
      if (panel && panel.classList.contains('is-open')) closeAssistPanel();
      else openAssistPanel();
    }

    function assistAddMsg(html, who, skipSave) {
      const box = $('pf-assist-messages');
      if (!box) return;
      /* Pas de message sans dossier actif (évite mélange de comptes) */
      if (!assistDossierKey && !(session && session.dossier)) return;
      if (!assistDossierKey && session && session.dossier) {
        assistDossierKey = String(session.dossier).toUpperCase();
      }
      const div = document.createElement('div');
      div.className = 'pf-assist-msg ' + (who === 'user' ? 'user' : 'bot');
      if (who !== 'user' && !skipSave) div.classList.add('is-appear');
      div.innerHTML = html;
      box.appendChild(div);
      box.scrollTop = box.scrollHeight;
      if (!skipSave) assistSaveHistory();
    }
    function assistAddBot(html) { assistAddMsg(html, 'bot'); }
    function assistAddUser(text) {
      const safe = String(text || '').replace(/[<>&]/g, function (c) {
        return ({ '<': '&lt;', '>': '&gt;', '&': '&amp;' })[c];
      });
      assistAddMsg(safe, 'user');
    }

    function assistNormalize(s) {
      return String(s || '').toLowerCase()
        .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .replace(/\s+/g, ' ')
        .trim();
    }

    function assistTypingDelayMs(text) {
      /* 2 à 3 secondes, un peu plus si la question est longue */
      const base = 2000 + Math.floor(Math.random() * 1001);
      const extra = Math.min(600, Math.floor(String(text || '').length * 8));
      return Math.min(3200, base + extra);
    }

    /** Formule une réponse naturelle, personnalisée et variée */
    function assistReplyFor(raw) {
      const q = assistNormalize(raw);
      const dossier = keynaDossier();
      const name = keynaFirstName();
      const rdv = keynaRdvLink();
      const waBot = keynaLink(ASSIST_WA_BOT, KEYNA_KB.waBot);
      const waHuman = keynaLink(ASSIST_WA_HUMAN, KEYNA_KB.waHuman);
      const pct = (session && session.pourcentage != null && session.pourcentage !== '')
        ? parseInt(session.pourcentage, 10) : null;
      const decision = (session && (session.decision || (pct != null
        ? (pct >= 50 ? 'Approuvée' : 'Refusée') : ''))) || '';

      if (!q) {
        return keynaPick([
          keynaHi(name) + '. Posez votre question, ou touchez un sujet rapide ci-dessus.',
          'Je vous écoute' + (name ? ', ' + name : '') + '. Dites-moi en quelques mots ce qu’il vous faut.',
          'Je suis là. Choisissez un thème en haut, ou écrivez librement.'
        ]);
      }

      if (/^rendez[\s-]?vous\.?$/.test(q) || q === 'rdv' || q === 'prendre rdv') {
        return keynaPick([
          keynaPick(['Parfait', 'Avec plaisir', 'Très bien']) + '. Planifiez ici : ' + rdv + '.<br>'
            + '⚠️ Le rendez-vous est <strong>obligatoire</strong> avant toute visite.',
          (name ? name + ', ' : '') + 'voici le lien officiel : ' + rdv + '.<br>'
            + 'Sans RDV, nous ne pourrons pas vous recevoir à l’agence.',
          'Je vous ouvre la prise de rendez-vous : ' + rdv + '. Réservez avant de vous déplacer.'
        ]);
      }

      if (/(bonjour|salut|bonsoir|hello|hi|coucou)\b/.test(q)) {
        return keynaPick([
          keynaHi(name) + ' ! Nous sommes ravis de vous assister. En quoi puis-je vous aider ?',
          keynaHi(name) + (dossier ? ' — dossier <strong>' + dossier + '</strong>' : '')
            + '. Je suis <strong>Keyna Lundvall</strong>. Que puis-je faire pour vous ?',
          'Bonsoir / bonjour' + (name ? ' ' + name : '') + ' 😊 Dites-moi ce dont vous avez besoin aujourd’hui.'
        ]);
      }

      if (/(merci|thanks|ok merci)/.test(q)) {
        return keynaPick([
          'Avec grand plaisir' + (name ? ', ' + name : '') + '. Je reste dispo si besoin.',
          'Je vous en prie. N’hésitez pas pour la suite.',
          'Toujours un plaisir d’aider. Autre question ?'
        ]);
      }

      if (keynaDetectOutsideKinshasa(q) || q === 'hors kinshasa' || q === 'horskin') {
        assistOutsideKinshasa = true;
        return keynaRemotePaymentMsg();
      }

      if (/(rendez[\s-]?vous|prendre\s+rdv|planifier|visite|me\s+deplacer|venir\s+au\s+bureau|venir\s+a\s+l)/.test(q)) {
        if (assistOutsideKinshasa) {
          return keynaPick([
            'Comme vous n’êtes pas à Kinshasa, inutile de venir sur place. ' + keynaRemotePaymentMsg(),
            'Pas de déplacement nécessaire dans votre cas. ' + keynaRemotePaymentMsg()
          ]);
        }
        return keynaPick([
          'Très bien' + (name ? ', ' + name : '') + '. Pour venir à l’agence, le RDV est '
            + '<strong>obligatoire</strong> : ' + rdv + '.<br><br>'
            + 'Adresse : <strong>' + KEYNA_KB.address + '</strong>.<br><br>'
            + '👉 Hors Kinshasa ? Dites-le-moi, je vous guide pour le paiement à distance.',
          'Je vous recommande de réserver d’abord : ' + rdv + '.<br>'
            + 'Bureau : <strong>' + KEYNA_KB.address + '</strong>. '
            + 'Si vous n’habitez pas Kinshasa, écrivez-le simplement.'
        ]);
      }

      if (/(adresse|ou\s+etes|localisation|se\s+trouve|bureau|lokolela|kasa)/.test(q)
          || (/\bkinshasa\b/.test(q) && !keynaDetectOutsideKinshasa(q))) {
        return keynaPick([
          'Bien sûr. Agence : <strong>' + KEYNA_KB.address + '</strong>.<br><br>'
            + '⚠️ Visite = ' + rdv + ' obligatoire.<br><br>'
            + 'Hors ville : payez depuis le profil, puis attendez <strong>3 heures</strong> pour le document.',
          (name ? name + ', ' : '') + 'nous sommes au <strong>' + KEYNA_KB.address + '</strong>. '
            + 'Pensez au ' + rdv + ' avant de venir. Sinon, paiement à distance + délai d’environ 3 h.'
        ]);
      }

      if (/(horaire|ouvert|ferme|heure|quand\s+ouvrir|disponib)/.test(q)) {
        return keynaPick([
          'Horaires :<br>• ' + KEYNA_KB.hoursWeek + '<br>• ' + KEYNA_KB.hoursSat + '<br><br>'
            + 'Avant de venir : ' + rdv + '. Hors Kinshasa → paiement depuis le profil.',
          'On vous accueille : ' + KEYNA_KB.hoursWeek + ', et ' + KEYNA_KB.hoursSat + '. '
            + 'Réservez via ' + rdv + ' si vous venez sur place.'
        ]);
      }

      if (/(contact|whatsapp|telephone|appeler|numero|support|humain|agent|conseiller)/.test(q)) {
        return keynaPick([
          'Contacts officiels :<br>'
            + '• Chatbot : ' + waBot + '<br>'
            + '• Humain : ' + waHuman + '<br>'
            + '• Bureau : <strong>' + KEYNA_KB.phone + '</strong><br><br>'
            + 'Visite physique → ' + rdv + ' obligatoire.',
          (name ? name + ', ' : '') + 'pour un conseiller : ' + waHuman
            + '. WhatsApp auto : ' + waBot + '. Fixe : <strong>' + KEYNA_KB.phone + '</strong>.'
        ]);
      }

      if (/(paiement|payer|mpesa|orange|airtel|20\s*\$|frais|portefeuille)/.test(q)) {
        if (assistOutsideKinshasa || keynaDetectOutsideKinshasa(q)) {
          assistOutsideKinshasa = true;
          return keynaRemotePaymentMsg();
        }
        return keynaPick([
          'Pour les frais (<strong>20 $</strong>)' + (name ? ', ' + name : '') + ' : ouvrez le '
            + '<strong>portefeuille</strong>, acceptez la note, puis M-Pesa / Orange / Airtel ou bureau. '
            + 'Joignez la preuve.<br><br>'
            + 'Hors Kinshasa : payez à distance, puis attendez <strong>3 heures</strong> pour le document. '
            + 'Sur place à Kinshasa : réservez un ' + rdv + '.',
          'Le paiement se fait depuis votre profil (portefeuille). '
            + 'Si vous n’êtes pas à Kinshasa, dites-le-moi — la procédure change un peu '
            + '(paiement distant + délai ~3 h).'
        ]);
      }

      if (/(chrono|compte\s*a\s*rebours|72|temps\s*restant|delai)/.test(q)) {
        return keynaPick([
          'Le chrono de <strong>72 h 30</strong> démarre à la 1ʳᵉ connexion'
            + (dossier ? ' (dossier <strong>' + dossier + '</strong>)' : '') + '. '
            + 'Avant la fin : payez'
            + (assistOutsideKinshasa
              ? ' <strong>à distance</strong> (puis ~3 h pour le document).'
              : ' ou passez au bureau avec ' + rdv + '.')
            + ' Sinon le compte peut être bloqué.',
          (name ? name + ', ' : '') + 'surveillez bien le compte à rebours. '
            + 'Agissez avant expiration pour éviter le verrouillage.'
        ]);
      }

      if (/(debloq|deverrouill|pin|code\s*pin|bloque|verrouille|restreint)/.test(q)) {
        return keynaPick([
          'Compte bloqué → <strong>Débloquer votre compte</strong> + PIN '
            + '(3 derniers chiffres du N° dossier'
            + (dossier ? ' <strong>' + dossier + '</strong>' : '') + '). '
            + '3 erreurs = pause 30 min.<br>Aide humaine : ' + waHuman + '.',
          'Utilisez le PIN dossier pour déverrouiller. Besoin d’un agent ? ' + waHuman + '.'
        ]);
      }

      if (/(connexion|connecter|login|acces|espace\s*etudiant|email|e-mail)/.test(q)) {
        return keynaPick([
          'Connexion : <strong>N° dossier</strong>'
            + (dossier ? ' (<strong>' + dossier + '</strong>)' : '')
            + ' + e-mail d’inscription. Bloqué ? Support : ' + waHuman + '.',
          (name ? name + ', ' : '') + 'gardez le même e-mail qu’à la candidature. '
            + 'En cas de souci : ' + waHuman + '.'
        ]);
      }

      if (/(document|telecharger|resultat|guide|module|fichier)/.test(q)) {
        if (assistOutsideKinshasa) {
          return keynaPick([
            'Après paiement distant, patientez ~<strong>3 heures</strong> : le document apparaît dans '
              + '<strong>Message</strong> / <strong>Télécharger résultat</strong>.',
            (name ? name + ', ' : '') + 'le fichier suit le paiement (délai ~3 h hors Kinshasa).'
          ]);
        }
        return keynaPick([
          'Documents dans <strong>Message</strong> et <strong>Télécharger résultat</strong> quand l’agence les publie. '
            + 'Bouton inactif = pas encore en ligne. Hors Kinshasa : payez puis attendez ~3 h.',
          'Dès qu’un fichier est prêt, il s’affiche dans votre espace. Je peux aussi vous guider sur le paiement.'
        ]);
      }

      if (/(approuv|decision|pourcentage|bourse|candidature|etudes?\s+en\s+europe)/.test(q)) {
        let perso = '';
        if (decision || (pct != null && !isNaN(pct))) {
          perso = ' Pour votre dossier'
            + (dossier ? ' <strong>' + dossier + '</strong>' : '')
            + (decision ? ', la décision affichée est <strong>' + decision + '</strong>' : '')
            + (pct != null && !isNaN(pct) ? ' (score <strong>' + pct + ' %</strong>)' : '')
            + '.';
        }
        return keynaPick([
          'Je vous accompagne sur la bourse d’études en Europe.' + perso
            + ' Pour un échange détaillé : ' + rdv + ' ou ' + waHuman + '.',
          (name ? name + ', ' : '') + 'votre tableau de bord montre décision et score.'
            + perso + ' Besoin d’aide humaine ? ' + waHuman + '.'
        ]);
      }

      if (/(qui\s+es|ton\s+nom|keyna|assistante)/.test(q)) {
        return keynaPick([
          'Je suis <strong>Keyna Lundvall</strong>, assistante virtuelle de <strong>'
            + KEYNA_KB.agency + '</strong>. Je reformule chaque réponse selon votre question.',
          'Keyna Lundvall, à votre service' + (name ? ', ' + name : '') + '. '
            + 'Je m’appuie sur les infos officielles Paisible Fly, avec des formulations adaptées.'
        ]);
      }

      return keynaPick([
        'Merci' + (name ? ', ' + name : '') + '. Je n’ai pas tout saisi. '
          + 'Reformulez, ou choisissez un sujet (Rendez-vous, Bureau…). Aide humaine : ' + waHuman + '.',
        'Je reste à l’écoute. Précisez un peu, ou écrivez <strong>Rendez-vous</strong> pour ' + rdv + '.',
        'Hmm, pouvez-vous préciser ? Un chip en haut peut aussi m’orienter rapidement.'
      ]);
    }

    function assistAsk(text) {
      const t = String(text || '').trim();
      if (!t || assistBusy) return;
      assistBusy = true;
      assistAddUser(t);
      const typing = $('pf-assist-typing');
      const box = $('pf-assist-messages');
      if (typing) {
        typing.classList.add('is-on');
        if (box) box.scrollTop = box.scrollHeight;
      }
      if (assistTypingTimer) clearTimeout(assistTypingTimer);
      const delay = assistTypingDelayMs(t);
      assistTypingTimer = setTimeout(function () {
        assistTypingTimer = null;
        if (typing) typing.classList.remove('is-on');
        assistAddBot(assistReplyFor(t));
        assistBusy = false;
      }, delay);
    }

    (function initAssistWidget() {
      const fab = $('pf-assist-fab');
      const closeBtn = $('pf-assist-close');
      const form = $('pf-assist-form');
      const chips = $('pf-assist-chips');
      if (fab) fab.addEventListener('click', toggleAssistPanel);
      if (closeBtn) closeBtn.addEventListener('click', closeAssistPanel);
      if (form) {
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          const input = $('pf-assist-input');
          const val = input ? input.value : '';
          if (input) input.value = '';
          assistAsk(val);
        });
      }
      if (chips) {
        chips.querySelectorAll('.pf-assist-chip').forEach(function (btn) {
          btn.addEventListener('click', function () {
            const map = {
              rdv: 'Rendez-vous',
              bureau: 'Quelle est l’adresse du bureau ?',
              contact: 'Quels sont vos contacts WhatsApp et téléphone ?',
              horaires: 'Quels sont vos horaires d’ouverture ?',
              paiement: 'Comment payer les frais de dossier ?',
              horskin: 'Je n’habite pas à Kinshasa',
              chrono: 'Comment fonctionne le chronomètre ?'
            };
            const key = btn.getAttribute('data-q') || '';
            assistAsk(map[key] || btn.textContent);
          });
        });
      }
      if (screenDash && !screenDash.classList.contains('screen-hidden')) {
        setAssistVisible(true);
      }
    })();

  })();
  </script>
<?php require __DIR__ . '/includes/pf-visitors-snippet.php'; ?>
</body>
</html>
