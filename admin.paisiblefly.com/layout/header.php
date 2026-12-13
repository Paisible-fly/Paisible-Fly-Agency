<?php
$pageTitle = isset($pageTitle) ? (string) $pageTitle : 'Accueil';
$pageNav = isset($pageNav) ? (string) $pageNav : 'accueil';
$adminName = (string) ($_SESSION['pf_admin_name'] ?? 'Admin');
$adminRole = (string) ($_SESSION['pf_admin_role'] ?? 'Directeur');
$adminPhoto = trim((string) ($_SESSION['pf_admin_photo'] ?? ''));
if ($adminPhoto === '') {
    $adminPhoto = 'https://paisiblefly.com/logo.jpg';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= htmlspecialchars($pageTitle) ?> — Paisible Fly</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <link rel="stylesheet" href="/assets/app.css?v=mob1" />
  <style>
    #admin-passeport-nav{
      display:none !important;
      flex-direction:column;
      gap:.35rem;
      flex:1;
      min-height:0;
      overflow:auto;
    }
    body.pf-passeport-focus #admin-services-nav{display:none !important}
    body.pf-passeport-focus #admin-passeport-nav{display:flex !important}
    #admin-passeport-nav .pf-settings-back{
      display:flex;align-items:center;gap:.65rem;width:100%;border:0;cursor:pointer;
      text-align:left;background:rgba(255,255,255,.1);color:#fff;border-radius:.85rem;
      padding:.7rem .9rem;font-weight:800;font-size:.86rem;margin-bottom:.35rem;
    }
    #admin-passeport-nav .pf-services-head{
      padding:.15rem .35rem .45rem;font-size:.68rem;font-weight:800;
      letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.45);
    }
    #admin-passeport-nav .pf-settings-item{
      display:flex;align-items:flex-start;gap:.7rem;width:100%;text-align:left;
      border:0;color:rgba(255,255,255,.88);background:transparent;border-radius:.85rem;
      padding:.72rem .8rem;font-weight:750;font-size:.88rem;
    }
    #admin-passeport-nav .pf-settings-item i{width:1.35rem;text-align:center;margin-top:.15rem;flex-shrink:0}
    #admin-passeport-nav .pf-settings-item span{display:block;min-width:0}
    #admin-passeport-nav .pf-settings-item .sub{display:block;font-size:.7rem;font-weight:600;opacity:.7;margin-top:.15rem}
    #admin-passeport-nav .pf-settings-item.is-on{background:rgba(255,255,255,.18);color:#fff}
    #admin-messages-nav{
      display:none !important;
      flex-direction:column;
      gap:.35rem;
      flex:1;
      min-height:0;
      overflow:auto;
    }
    body.pf-messages-focus #admin-nav,
    body.pf-messages-focus #admin-services-nav,
    body.pf-messages-focus #admin-passeport-nav,
    body.pf-messages-focus #admin-agents-nav{display:none !important}
    body.pf-messages-focus #admin-messages-nav{display:flex !important}
    #admin-messages-nav .pf-settings-back{
      display:flex;align-items:center;gap:.65rem;width:100%;border:0;cursor:pointer;
      text-align:left;background:rgba(255,255,255,.1);color:#fff;border-radius:.85rem;
      padding:.7rem .9rem;font-weight:800;font-size:.86rem;margin-bottom:.35rem;
    }
    #admin-messages-nav .pf-messages-head{
      padding:.15rem .35rem .45rem;font-size:.68rem;font-weight:800;
      letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.45);
    }
    #admin-messages-nav .pf-msg-item{
      display:flex;align-items:flex-start;gap:.7rem;width:100%;text-align:left;
      border:0;color:rgba(255,255,255,.88);background:transparent;border-radius:.85rem;
      padding:.72rem .8rem;font-weight:750;font-size:.88rem;
    }
    #admin-messages-nav .pf-msg-item i{width:1.35rem;text-align:center;margin-top:.15rem;flex-shrink:0}
    #admin-messages-nav .pf-msg-item span{display:block;min-width:0}
    #admin-messages-nav .pf-msg-item .sub{display:block;font-size:.7rem;font-weight:600;opacity:.7;margin-top:.15rem}
    #admin-messages-nav .pf-msg-item.is-on{background:rgba(255,255,255,.18);color:#fff}
    #admin-messages-nav .pf-msg-item:hover{background:rgba(255,255,255,.1);color:#fff}
    #admin-marketing-nav{
      display:none !important;
      flex-direction:column;
      gap:.35rem;
      flex:1;
      min-height:0;
      overflow:auto;
    }
    body.pf-marketing-focus #admin-nav,
    body.pf-marketing-focus #admin-services-nav,
    body.pf-marketing-focus #admin-passeport-nav,
    body.pf-marketing-focus #admin-messages-nav,
    body.pf-marketing-focus #admin-agents-nav{display:none !important}
    body.pf-marketing-focus #admin-marketing-nav{display:flex !important}
    #admin-agents-nav{
      display:none !important;
      flex-direction:column;
      gap:.35rem;
      flex:1;
      min-height:0;
      overflow:auto;
    }
    body.pf-agents-focus #admin-nav,
    body.pf-agents-focus #admin-services-nav,
    body.pf-agents-focus #admin-passeport-nav,
    body.pf-agents-focus #admin-messages-nav,
    body.pf-agents-focus #admin-marketing-nav{display:none !important}
    body.pf-agents-focus #admin-agents-nav{display:flex !important}
    #admin-agent-kind-nav{
      display:none !important;
      flex-direction:column;
      gap:.35rem;
      flex:1;
      min-height:0;
      overflow:auto;
    }
    body.pf-agent-kind-focus #admin-agents-nav{display:none !important}
    body.pf-agent-kind-focus #admin-agent-kind-nav{display:flex !important}
    #admin-agent-kind-nav .pf-settings-back{
      display:flex;align-items:center;gap:.65rem;width:100%;border:0;cursor:pointer;
      text-align:left;background:rgba(255,255,255,.1);color:#fff;border-radius:.85rem;
      padding:.7rem .9rem;font-weight:800;font-size:.86rem;margin-bottom:.35rem;
    }
    #admin-agent-kind-nav .pf-messages-head{
      padding:.15rem .35rem .45rem;font-size:.68rem;font-weight:800;
      letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.45);
    }
    #admin-agent-kind-nav .pf-msg-item{
      display:flex;align-items:flex-start;gap:.7rem;width:100%;text-align:left;
      border:0;color:rgba(255,255,255,.88);background:transparent;border-radius:.85rem;
      padding:.72rem .8rem;font-weight:750;font-size:.88rem;text-decoration:none;
    }
    #admin-agent-kind-nav .pf-msg-item i{width:1.35rem;text-align:center;margin-top:.15rem;flex-shrink:0}
    #admin-agent-kind-nav .pf-msg-item span{display:block;min-width:0}
    #admin-agent-kind-nav .pf-msg-item .sub{display:block;font-size:.7rem;font-weight:600;opacity:.7;margin-top:.15rem}
    #admin-agent-kind-nav .pf-msg-item.is-on{background:rgba(255,255,255,.18);color:#fff}
    #admin-agent-kind-nav .pf-msg-item:hover{background:rgba(255,255,255,.1);color:#fff}
    #admin-agents-nav .pf-settings-back{
      display:flex;align-items:center;gap:.65rem;width:100%;border:0;cursor:pointer;
      text-align:left;background:rgba(255,255,255,.1);color:#fff;border-radius:.85rem;
      padding:.7rem .9rem;font-weight:800;font-size:.86rem;margin-bottom:.35rem;
    }
    #admin-agents-nav .pf-messages-head{
      padding:.15rem .35rem .45rem;font-size:.68rem;font-weight:800;
      letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.45);
    }
    #admin-agents-nav .pf-msg-item{
      display:flex;align-items:flex-start;gap:.7rem;width:100%;text-align:left;
      border:0;color:rgba(255,255,255,.88);background:transparent;border-radius:.85rem;
      padding:.72rem .8rem;font-weight:750;font-size:.88rem;
    }
    #admin-agents-nav .pf-msg-item i{width:1.35rem;text-align:center;margin-top:.15rem;flex-shrink:0}
    #admin-agents-nav .pf-msg-item span{display:block;min-width:0}
    #admin-agents-nav .pf-msg-item .sub{display:block;font-size:.7rem;font-weight:600;opacity:.7;margin-top:.15rem}
    #admin-agents-nav .pf-msg-item.is-on{background:rgba(255,255,255,.18);color:#fff}
    #admin-agents-nav .pf-msg-item:hover{background:rgba(255,255,255,.1);color:#fff}
    #admin-marketing-nav .pf-settings-back{
      display:flex;align-items:center;gap:.65rem;width:100%;border:0;cursor:pointer;
      text-align:left;background:rgba(255,255,255,.1);color:#fff;border-radius:.85rem;
      padding:.7rem .9rem;font-weight:800;font-size:.86rem;margin-bottom:.35rem;
    }
    #admin-marketing-nav .pf-messages-head{
      padding:.15rem .35rem .45rem;font-size:.68rem;font-weight:800;
      letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.45);
    }
    #admin-marketing-nav .pf-msg-item{
      display:flex;align-items:flex-start;gap:.7rem;width:100%;text-align:left;
      border:0;color:rgba(255,255,255,.88);background:transparent;border-radius:.85rem;
      padding:.72rem .8rem;font-weight:750;font-size:.88rem;
    }
    #admin-marketing-nav .pf-msg-item i{width:1.35rem;text-align:center;margin-top:.15rem;flex-shrink:0}
    #admin-marketing-nav .pf-msg-item span{display:block;min-width:0}
    #admin-marketing-nav .pf-msg-item .sub{display:block;font-size:.7rem;font-weight:600;opacity:.7;margin-top:.15rem}
    #admin-marketing-nav .pf-msg-item.is-on{background:rgba(255,255,255,.18);color:#fff}
    #admin-marketing-nav .pf-msg-item:hover{background:rgba(255,255,255,.1);color:#fff}
    #admin-settings-nav,#admin-integ-nav,#admin-api-nav,#admin-auto-nav{
      display:none !important;flex-direction:column;gap:.35rem;flex:1;min-height:0;overflow:auto;
    }
    body.pf-settings-focus #admin-nav,
    body.pf-settings-focus #admin-services-nav,
    body.pf-settings-focus #admin-passeport-nav,
    body.pf-settings-focus #admin-messages-nav,
    body.pf-settings-focus #admin-marketing-nav{display:none !important}
    body.pf-settings-focus #admin-settings-nav{display:flex !important}
    body.pf-settings-focus.pf-integ-focus #admin-settings-nav,
    body.pf-settings-focus.pf-api-focus #admin-settings-nav,
    body.pf-settings-focus.pf-auto-focus #admin-settings-nav{display:none !important}
    body.pf-settings-focus.pf-integ-focus #admin-integ-nav{display:flex !important}
    body.pf-settings-focus.pf-api-focus #admin-api-nav{display:flex !important}
    body.pf-settings-focus.pf-auto-focus #admin-auto-nav{display:flex !important}
    #admin-settings-nav .pf-settings-back,
    #admin-integ-nav .pf-settings-back,
    #admin-api-nav .pf-settings-back,
    #admin-auto-nav .pf-settings-back{
      display:flex;align-items:center;gap:.65rem;width:100%;border:0;cursor:pointer;
      text-align:left;background:rgba(255,255,255,.1);color:#fff;border-radius:.85rem;
      padding:.7rem .9rem;font-weight:800;font-size:.86rem;margin-bottom:.35rem;
    }
    #admin-settings-nav .pf-settings-item,
    #admin-integ-nav .pf-msg-item,
    #admin-api-nav .pf-msg-item,
    #admin-auto-nav .pf-msg-item{
      display:flex;align-items:flex-start;gap:.7rem;width:100%;text-align:left;
      border:0;color:rgba(255,255,255,.88);background:transparent;border-radius:.85rem;
      padding:.72rem .8rem;font-weight:750;font-size:.88rem;
    }
    #admin-settings-nav .pf-settings-item i,
    #admin-integ-nav .pf-msg-item i,
    #admin-api-nav .pf-msg-item i,
    #admin-auto-nav .pf-msg-item i{width:1.35rem;text-align:center;margin-top:.15rem;flex-shrink:0}
    #admin-settings-nav .pf-settings-item span,
    #admin-integ-nav .pf-msg-item span,
    #admin-api-nav .pf-msg-item span,
    #admin-auto-nav .pf-msg-item span{display:block;min-width:0}
    #admin-settings-nav .pf-settings-item .sub,
    #admin-integ-nav .pf-msg-item .sub,
    #admin-api-nav .pf-msg-item .sub,
    #admin-auto-nav .pf-msg-item .sub{display:block;font-size:.7rem;font-weight:600;opacity:.7;margin-top:.15rem}
    #admin-settings-nav .pf-settings-item.is-on,
    #admin-integ-nav .pf-msg-item.is-on,
    #admin-api-nav .pf-msg-item.is-on,
    #admin-auto-nav .pf-msg-item.is-on{background:rgba(255,255,255,.18);color:#fff}
    #admin-settings-nav .pf-settings-item:hover,
    #admin-integ-nav .pf-msg-item:hover,
    #admin-api-nav .pf-msg-item:hover,
    #admin-auto-nav .pf-msg-item:hover{background:rgba(255,255,255,.1);color:#fff}
    #admin-auto-nav .pf-messages-head,
    #admin-integ-nav .pf-messages-head{
      padding:.35rem .35rem .2rem;font-size:.68rem;font-weight:800;
      letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.45);
    }
    .sidebar{
      height:100vh !important;
      max-height:100vh !important;
      position:sticky !important;
      top:0 !important;
      overflow:hidden !important;
    }
    .side-brand{flex-shrink:0}
    #admin-nav,
    #admin-services-nav,
    #admin-passeport-nav,
    #admin-messages-nav,
    #admin-marketing-nav,
    #admin-agents-nav,
    #admin-agent-kind-nav,
    #admin-settings-nav,
    #admin-integ-nav,
    #admin-api-nav,
    #admin-auto-nav{
      flex:1 1 0 !important;
      min-height:0 !important;
      overflow-x:hidden !important;
      overflow-y:auto !important;
      padding-bottom:.25rem;
    }
    #admin-sidebar-pro{
      display:block !important;
      position:relative !important;
      margin-top:.45rem !important;
      padding:1rem .95rem 1.05rem !important;
      border-radius:1.15rem !important;
      background:rgba(255,255,255,.12) !important;
      text-align:center !important;
      flex:0 0 auto !important;
      z-index:1;
    }
    body.pf-services-focus #admin-sidebar-pro,
    body.pf-passeport-focus #admin-sidebar-pro,
    body.pf-messages-focus #admin-sidebar-pro,
    body.pf-marketing-focus #admin-sidebar-pro,
    body.pf-agents-focus #admin-sidebar-pro,
    body.pf-settings-focus #admin-sidebar-pro,
    body.pf-integ-focus #admin-sidebar-pro,
    body.pf-api-focus #admin-sidebar-pro,
    body.pf-auto-focus #admin-sidebar-pro{
      display:block !important;
    }
    #admin-sidebar-pro p{
      color:#fff !important;
    }
    #admin-sidebar-pro .pf-pro-title,
    #admin-sidebar-pro p:first-of-type{
      margin:0 0 .4rem !important;
      font-size:.9rem !important;
      font-weight:800 !important;
    }
    #admin-sidebar-pro .pf-pro-sub,
    #admin-sidebar-pro p:nth-of-type(2){
      margin:0 0 .85rem !important;
      font-size:.68rem !important;
      font-weight:650 !important;
      color:rgba(255,255,255,.72) !important;
      line-height:1.35 !important;
    }
    #admin-sidebar-pro .pf-pro-btn,
    #admin-sidebar-pro a,
    #admin-sidebar-pro button{
      display:block !important;
      width:100% !important;
      box-sizing:border-box !important;
      border:0 !important;
      border-radius:999px !important;
      padding:.62rem .9rem !important;
      background:#fff !important;
      color:#0b3d6e !important;
      font-size:.72rem !important;
      font-weight:800 !important;
      letter-spacing:.02em !important;
      text-align:center !important;
      text-decoration:none !important;
      line-height:1.2 !important;
      cursor:pointer !important;
    }
    .admin-notif-wrap{position:relative}
    .admin-notif-btn{position:relative}
    .admin-notif-dot{position:absolute;top:-.42rem;right:-.5rem;min-width:1.15rem;height:1.15rem;padding:0 .28rem;border-radius:999px;background:#e11d48;color:#fff;font-size:.62rem;font-weight:800;line-height:1.15rem;text-align:center;box-shadow:0 0 0 2px #fff}
    .admin-notif-dot[hidden]{display:none}
    .nav-msg-count{margin-left:auto;min-width:1.2rem;height:1.2rem;padding:0 .35rem;border-radius:999px;background:#e11d48;color:#fff;font-size:.68rem;font-weight:800;display:inline-flex;align-items:center;justify-content:center;align-self:center;flex-shrink:0}
    #admin-messages-nav .pf-msg-item > span:not(.nav-msg-count){flex:1;min-width:0}
    .nav-msg-count[hidden]{display:none !important}
    .admin-notif-panel{position:absolute;right:0;top:calc(100% + .45rem);width:min(22rem,86vw);max-height:22rem;overflow:auto;background:#fff;border:1px solid #e2e8f0;border-radius:.9rem;box-shadow:0 18px 40px rgba(15,23,42,.16);z-index:80;padding:.4rem 0}
    .admin-notif-head{display:flex;justify-content:space-between;align-items:center;padding:.45rem .85rem .35rem;font-weight:800;font-size:.78rem;color:#0b3d6e}
    .admin-notif-head button{border:0;background:transparent;color:#0d9488;font-weight:750;font-size:.72rem;cursor:pointer}
    .admin-notif-item{display:block;width:100%;text-align:left;border:0;border-left:4px solid transparent;background:#fff;padding:.55rem .85rem;cursor:pointer}
    .admin-notif-item:hover{background:#f8fafc}
    .admin-notif-item.is-unread{background:#dbeafe;border-left-color:#1d4ed8}
    .admin-notif-item b{display:block;font-size:.8rem;color:#64748b;font-weight:500}
    .admin-notif-item.is-unread b{color:#0b3d6e;font-weight:800}
    .admin-notif-time{display:block;margin-top:.12rem;font-size:.68rem;color:#64748b;font-weight:650}
    .admin-notif-item span{display:block;font-size:.72rem;color:#94a3b8;margin-top:.15rem}
    .admin-notif-item.is-unread span{color:#334155}
    .admin-notif-empty{padding:.9rem;font-size:.78rem;color:#64748b;text-align:center}
    @media (max-width: 900px) {
      html, body { overflow-x: hidden; }
      .app-wrap { display: block; min-width: 0; }
      .app-main { width: 100%; min-width: 0; }
      .sidebar {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        bottom: 0 !important;
        height: 100dvh !important;
        max-height: 100dvh !important;
        width: min(300px, 88vw) !important;
        z-index: 220 !important;
        transform: translateX(-110%) !important;
        transition: transform .25s ease;
      }
      .sidebar.is-open { transform: none !important; }
      .sidebar-close-mobile { display: inline-flex !important; margin-left: auto; width: 2.2rem; height: 2.2rem; border: 0; border-radius: .7rem; background: rgba(255,255,255,.16); color: #fff; }
      .btn-menu { display: inline-flex !important; align-items: center; justify-content: center; flex: none; }
      #sidebar-veil.is-open { display: block !important; position: fixed; inset: 0; z-index: 210; background: rgba(6,16,42,.55); }
      body.sidebar-open { overflow: hidden; }
      .app-top { flex-wrap: wrap; align-items: center; padding: .7rem .75rem; gap: .45rem; }
      .app-top h1 { font-size: 1rem; line-height: 1.2; }
      .app-top p { font-size: .74rem; }
      .app-top-right { margin-left: auto; gap: .35rem; }
      .hdr-who, .hdr-app span, .lang-btn span { display: none !important; }
      .hdr-app, .lang-btn { padding: .35rem .45rem; }
      .app-content { padding: .75rem .7rem 1.25rem; overflow-x: hidden; }
      .app-content img, .app-content video, .app-content canvas, .app-content svg { max-width: 100%; }
      .accueil-canvas { min-height: 0; padding: 1rem .8rem 1.2rem; }
      .accueil-brand { position: relative; left: auto; top: auto; transform: none; max-width: none; text-align: center; margin: 0 auto .8rem; }
      .accueil-orbit { position: relative; right: auto; top: auto; transform: none; width: 210px; height: 210px; margin: .5rem auto 0; }
      .hub-blocs, .ag-blocs, .rdv-blocs, .pf-cols, .pf-two, .pf-grid, .jobs-main, .set-grid, .set-profile, .set-fields {
        grid-template-columns: 1fr !important;
      }
      .app-content table { display: block; width: 100%; overflow-x: auto; }
      .app-content input, .app-content select, .app-content textarea { font-size: 16px; max-width: 100%; }
      .hub-list-panel, .admin-notif-panel { width: min(100%, calc(100vw - 1.2rem)); }
    }
  </style>
</head>
<body class="app-body<?= (($pageNav ?? '') === 'services') ? ' pf-services-focus' : '' ?><?= !empty($pagePasseport) ? ' pf-passeport-focus' : '' ?><?= (($pageNav ?? '') === 'messages') ? ' pf-messages-focus' : '' ?><?= (($pageNav ?? '') === 'marketing') ? ' pf-marketing-focus' : '' ?><?= (($pageNav ?? '') === 'agents') ? ' pf-agents-focus' : '' ?><?= !empty($pageAgentKind) ? ' pf-agent-kind-focus' : '' ?><?= (($pageNav ?? '') === 'set') ? ' pf-settings-focus' : '' ?><?= (($pageSetTab ?? '') === 'integration' || !empty($pageInteg)) ? ' pf-integ-focus' : '' ?><?= (($pageSetTab ?? '') === 'api' || !empty($pageApi)) ? ' pf-api-focus' : '' ?><?= (($pageSetTab ?? '') === 'auto' || !empty($pageAuto)) ? ' pf-auto-focus' : '' ?><?= !empty($pageWa) ? ' pf-wa-focus' : '' ?><?= !empty($pageSoc) ? ' pf-soc-focus' : '' ?>">
<div class="app-wrap">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="app-main">
    <header class="app-top">
      <button type="button" class="btn-menu" id="btn-mobile-menu" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
      <div class="min-w-0">
        <h1><?= htmlspecialchars($pageTitle) ?></h1>
        <p><?= htmlspecialchars($pageSub ?? ('Bienvenue — ' . $adminName)) ?></p>
      </div>
      <div class="app-top-right">
        <div class="hdr-who">
          <img class="hdr-avatar" src="<?= htmlspecialchars($adminPhoto) ?>" alt="" />
          <span class="hdr-name"><?= htmlspecialchars($adminName) ?></span>
          <span class="agent-badge">PRO</span>
        </div>
        <button type="button" class="hdr-app" title="Installer sur le téléphone"><i class="fa-solid fa-mobile-screen-button"></i> App</button>
        <button type="button" class="lang-btn" title="Langue">
          <img src="https://flagcdn.com/w40/fr.png" alt="" />
          <span>Français</span>
        </button>
        <div class="admin-notif-wrap">
          <button type="button" class="admin-notif-btn" id="admin-notif-btn" aria-label="Notifications">
            <i class="fa-regular fa-bell"></i>
            <span class="admin-notif-dot" id="admin-notif-dot" hidden></span>
          </button>
          <div class="admin-notif-panel" id="admin-notif-panel" hidden>
            <div class="admin-notif-head">Notifications <button type="button" id="admin-notif-allread">Lu tout</button></div>
            <div id="admin-notif-list"></div>
          </div>
        </div>
        <a href="/?logout=1" class="btn-off" title="Déconnexion"><i class="fa-solid fa-power-off"></i></a>
      </div>
    </header>
    <main class="app-content">
