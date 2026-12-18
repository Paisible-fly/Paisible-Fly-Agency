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
<style>
*{box-sizing:border-box}
html,body{margin:0;font-family:Inter,system-ui,Segoe UI,sans-serif;background:#f3f7fc;color:#0f172a}
a{color:inherit;text-decoration:none}
button,input{font:inherit}
.is-hidden{display:none !important}

.login-shell{position:relative;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:1rem;overflow:hidden}
.login-bg-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;background:#071930}
.login-shell::before{content:'';position:absolute;inset:0;z-index:1;background:linear-gradient(145deg,rgba(7,25,48,.55),rgba(11,61,110,.35) 50%,rgba(7,25,48,.5))}
.login-card{position:relative;z-index:2;width:100%;max-width:26rem;padding:2rem;border-radius:1.25rem;background:linear-gradient(155deg,rgba(255,255,255,.22),rgba(186,230,253,.2) 45%,rgba(255,255,255,.14));backdrop-filter:blur(20px);border:1px solid rgba(255,255,255,.55);box-shadow:0 22px 60px rgba(7,25,48,.32);color:#f8fafc}
@media(max-width:640px){
  .login-shell{align-items:flex-start;padding:.8rem}
  .login-card{padding:1.35rem 1rem 1.15rem;margin-top:1.2rem}
  .login-card h1{font-size:1.35rem}
  .login-role-btns{flex-direction:column}
  .login-card input,.otp-input{font-size:16px}
}
.login-card h1{margin:0 0 .4rem;text-align:center;color:#fff}
.login-sub,.login-hint,.login-card label{color:#e2e8f0}
.login-sub,.login-hint{text-align:center}
.login-question{color:#fff;font-weight:700;font-size:1.05rem}
.login-agency-logo{width:4.25rem;height:4.25rem;border-radius:999px;object-fit:cover;margin:0 auto 1rem;display:block;border:3px solid rgba(255,255,255,.85);background:#fff}
.login-card input{width:100%;border:1px solid #e2e8f0;border-radius:.85rem;padding:.85rem 1rem;margin:0 0 .85rem;color:#0f172a}
.otp-input{text-align:center;font-size:1.7rem;font-weight:800;letter-spacing:.45em}
.login-msg-warn,.login-msg-ok,.login-msg-err{border-radius:.7rem;padding:.55rem .75rem;font-size:.85rem;font-weight:700}
.login-msg-warn{background:#fef3c7;color:#78350f;border:1px solid #f59e0b}
.login-msg-ok{background:#d1fae5;color:#064e3b;border:1px solid #34d399}
.login-msg-err{background:#fee2e2;color:#7f1d1d;border:1px solid #f87171}
.login-role-btns{display:flex;gap:.6rem;margin-top:1rem}
.login-role-btns button{flex:1;border:0;border-radius:.85rem;padding:.85rem;font-weight:800;cursor:pointer}
.login-role-yes{background:#0b3d6e;color:#fff}
.login-role-no{background:#fff;color:#0b3d6e}
.btn-primary{width:100%;border:0;border-radius:.85rem;padding:.9rem;background:#0b3d6e;color:#fff;font-weight:800;cursor:pointer}
.btn-ghost{width:100%;margin-top:.45rem;border:1px solid #e2e8f0;border-radius:.85rem;padding:.7rem;background:#fff;cursor:pointer}
.btn-text{width:100%;margin-top:.35rem;border:0;background:transparent;color:#cbd5e1;cursor:pointer}
.pass-wrap{position:relative}
.pass-toggle{position:absolute;right:.6rem;top:50%;transform:translateY(-70%);border:0;background:transparent;cursor:pointer;color:#64748b}
.otp-icon{width:3.5rem;height:3.5rem;margin:0 auto 1rem;border-radius:999px;background:#0ea5e9;color:#fff;display:flex;align-items:center;justify-content:center;font-size:1.4rem}

.app-wrap{display:flex;min-height:100vh}
.sidebar{width:250px;flex-shrink:0;background:linear-gradient(180deg,#0b3d6e,#072a4d);color:#fff;padding:1rem;display:flex;flex-direction:column}
.side-brand{display:flex;align-items:center;gap:.7rem;padding:.4rem .3rem 1rem}
.side-brand img{width:2.5rem;height:2.5rem;border-radius:.7rem;object-fit:cover;background:#fff}
.side-brand .agency{margin:0;font-weight:800}
.side-brand .role{margin:0;font-size:.72rem;opacity:.7}
.side-brand{flex-shrink:0}
.side-nav{display:flex;flex-direction:column;gap:.2rem;flex:1 1 0;min-height:0;overflow-y:auto;overflow-x:hidden}
#admin-sidebar-pro{display:block !important;position:relative;margin-top:.45rem;padding:1rem .95rem 1.05rem;border-radius:1.15rem;background:rgba(255,255,255,.12);text-align:center;flex:0 0 auto}
#admin-sidebar-pro .pf-pro-title{margin:0 0 .4rem;font-size:.9rem;font-weight:800;color:#fff}
#admin-sidebar-pro .pf-pro-sub{margin:0 0 .85rem;font-size:.68rem;font-weight:650;color:rgba(255,255,255,.72);line-height:1.35}
#admin-sidebar-pro .pf-pro-btn{display:block;width:100%;box-sizing:border-box;border:0;border-radius:999px;padding:.62rem .9rem;background:#fff;color:#0b3d6e;font-size:.72rem;font-weight:800;letter-spacing:.02em;text-align:center;text-decoration:none}
.nav-item{display:flex;align-items:center;gap:.7rem;padding:.7rem .9rem;border-radius:.85rem;color:rgba(255,255,255,.78);font-weight:600;font-size:.9rem}
.nav-item i{width:1.2rem;text-align:center}
.nav-item:hover{background:rgba(255,255,255,.08);color:#fff}
.nav-item.active{background:rgba(255,255,255,.16);color:#fff}
.nav-item.is-soon{opacity:.45}
body.pf-services-focus #admin-nav{display:none !important}
body.pf-services-focus #admin-services-nav{display:flex !important}
body.pf-services-focus.pf-passeport-focus #admin-services-nav{display:none !important}
body.pf-services-focus.pf-passeport-focus #admin-passeport-nav{display:flex !important}
body.pf-messages-focus #admin-nav,
body.pf-messages-focus #admin-services-nav,
body.pf-messages-focus #admin-passeport-nav{display:none !important}
body.pf-messages-focus #admin-messages-nav{display:flex !important}
#admin-services-nav,#admin-passeport-nav,#admin-messages-nav{display:none;flex-direction:column;gap:.35rem;flex:1;min-height:0;overflow:auto}
#admin-services-nav .pf-settings-back,#admin-passeport-nav .pf-settings-back,#admin-messages-nav .pf-settings-back{display:flex;align-items:center;gap:.65rem;width:100%;border:0;cursor:pointer;text-align:left;background:rgba(255,255,255,.1);color:#fff;border-radius:.85rem;padding:.7rem .9rem;font-weight:800;font-size:.86rem;margin-bottom:.35rem}
#admin-services-nav .pf-settings-back:hover,#admin-passeport-nav .pf-settings-back:hover,#admin-messages-nav .pf-settings-back:hover{background:rgba(255,255,255,.18)}
#admin-services-nav .pf-settings-item,#admin-passeport-nav .pf-settings-item,#admin-messages-nav .pf-msg-item{display:flex;align-items:flex-start;gap:.7rem;width:100%;text-align:left;border:0;color:rgba(255,255,255,.88);background:transparent;border-radius:.85rem;padding:.72rem .8rem;font-weight:750;font-size:.88rem}
#admin-services-nav .pf-settings-item i,#admin-passeport-nav .pf-settings-item i,#admin-messages-nav .pf-msg-item i{width:1.35rem;text-align:center;margin-top:.15rem}
#admin-services-nav .pf-settings-item:hover,#admin-passeport-nav .pf-settings-item:hover,#admin-messages-nav .pf-msg-item:hover{background:rgba(255,255,255,.1);color:#fff}
#admin-services-nav .pf-settings-item.is-on,#admin-passeport-nav .pf-settings-item.is-on,#admin-messages-nav .pf-msg-item.is-on{background:rgba(255,255,255,.18);color:#fff;box-shadow:inset 0 0 0 1px rgba(255,255,255,.12)}
#admin-services-nav .pf-settings-item .sub,#admin-passeport-nav .pf-settings-item .sub,#admin-messages-nav .pf-msg-item .sub{display:block;font-size:.7rem;font-weight:600;opacity:.7;margin-top:.15rem}
#admin-services-nav .pf-services-head,#admin-passeport-nav .pf-services-head,#admin-messages-nav .pf-messages-head{padding:.15rem .35rem .45rem;font-size:.68rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.45)}
.app-main{flex:1;min-width:0;display:flex;flex-direction:column}
.app-top{display:flex;align-items:center;gap:.8rem;padding:.85rem 1.25rem;background:#fff;border-bottom:1px solid #e2e8f0}
.app-top h1{margin:0;font-size:1.15rem;color:#0b3d6e;font-weight:800}
.app-top p{margin:0;font-size:.8rem;color:#64748b}
.app-top-right{margin-left:auto;display:flex;align-items:center;gap:.55rem}
.hdr-who{display:flex;align-items:center;gap:.45rem}
.hdr-avatar{width:1.7rem;height:1.7rem;border-radius:999px;object-fit:cover;border:1px solid #e2e8f0}
.hdr-name{font-size:.85rem;font-weight:800;color:#0b3d6e}
.agent-badge{background:#0b3d6e;color:#fff;font-size:.62rem;font-weight:800;border-radius:.4rem;padding:.12rem .35rem;letter-spacing:.04em}
.hdr-app,.lang-btn,.admin-notif-btn{display:inline-flex;align-items:center;gap:.3rem;border:1px solid #e2e8f0;background:#fff;border-radius:.7rem;padding:.35rem .55rem;font-size:.78rem;color:#0b3d6e;cursor:pointer}
.lang-btn img{width:1rem;height:.75rem;object-fit:cover;border-radius:.15rem}
.admin-notif-btn{width:2.15rem;height:2.15rem;justify-content:center;padding:0}
.btn-off{width:2.2rem;height:2.2rem;border-radius:999px;background:#e11d48;color:#fff;display:flex;align-items:center;justify-content:center}
.btn-menu{display:none;width:2.4rem;height:2.4rem;border:1px solid #dbeafe;border-radius:.8rem;background:#eff6ff;color:#0b3d6e}
.sidebar-close-mobile{display:none}
.app-content{flex:1;padding:1rem}
#view-accueil{display:flex;flex-direction:column;gap:1rem;min-height:calc(100vh - 9rem)}
.accueil-stage{width:100%;max-width:1100px;margin:0 auto}
.accueil-canvas{position:relative;width:100%;min-height:520px;border-radius:1.5rem;overflow:hidden;border:1px solid #dbeafe;box-shadow:0 18px 48px rgba(15,40,80,.12);background:#0b3d6e}
.accueil-bg-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none;background:#0b3d6e}
.accueil-canvas::after{content:'';position:absolute;inset:0;z-index:1;background:linear-gradient(120deg,rgba(248,251,255,.42),rgba(238,246,255,.28) 42%,rgba(255,255,255,.22));pointer-events:none}
.accueil-wave{position:absolute;border-radius:50%;filter:blur(2px);pointer-events:none;z-index:2;animation:wave-pulse 8s ease-in-out infinite}
.accueil-wave.w1{width:280px;height:280px;left:-90px;top:-110px;background:radial-gradient(circle,rgba(56,189,248,.35),transparent 70%)}
.accueil-wave.w2{width:320px;height:320px;right:-120px;bottom:-140px;background:radial-gradient(circle,rgba(59,130,246,.28),transparent 70%);animation-delay:1.2s}
@keyframes wave-pulse{0%,100%{transform:scale(1);opacity:.7}50%{transform:scale(1.08);opacity:1}}
.accueil-brand{position:absolute;left:1.5rem;top:50%;transform:translateY(-50%);z-index:3;max-width:220px}
.accueil-brand .plane{font-size:2.4rem;color:#d4a017;filter:drop-shadow(0 4px 10px rgba(212,160,23,.35));animation:plane-bob 3.5s ease-in-out infinite}
@keyframes plane-bob{0%,100%{transform:translate(0,0) rotate(-18deg)}50%{transform:translate(6px,-8px) rotate(-12deg)}}
.accueil-brand h2{font-size:1.55rem;font-weight:900;color:#0f172a;line-height:1.1;margin:.4rem 0 0}
.accueil-brand h2 span{display:block;color:#2563eb;font-size:1.15rem;font-weight:700}
.accueil-dots{display:flex;gap:.4rem;margin-top:.65rem}
.accueil-dots i{width:.55rem;height:.55rem;border-radius:999px;display:block;animation:dot-glow 2.8s ease-in-out infinite}
.accueil-dots i:nth-child(1){background:#fbbf24}
.accueil-dots i:nth-child(2){background:#a78bfa;animation-delay:.3s}
.accueil-dots i:nth-child(3){background:#34d399;animation-delay:.6s}
.accueil-dots i:nth-child(4){background:#38bdf8;animation-delay:.9s}
@keyframes dot-glow{0%,100%{transform:scale(1);opacity:.85}50%{transform:scale(1.25);opacity:1}}
.accueil-orbit{position:absolute;right:10%;top:50%;transform:translateY(-50%);width:min(300px,38%);height:min(300px,58%);max-width:320px;max-height:320px;z-index:3}
.accueil-globe{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:82%;aspect-ratio:1;border-radius:50%;overflow:hidden;background:radial-gradient(circle at 35% 28%,#1b4f8a,#041018 72%);box-shadow:0 0 0 5px rgba(56,189,248,.16),0 14px 32px rgba(7,42,80,.35),0 0 36px rgba(56,189,248,.32);z-index:2}
.accueil-globe canvas{display:block;width:100%!important;height:100%!important;border-radius:50%}
.accueil-plane{position:absolute;left:0;top:0;width:.9rem;height:.9rem;display:flex;align-items:center;justify-content:center;z-index:5;color:#fff;font-size:.72rem;filter:drop-shadow(0 1px 3px rgba(0,0,0,.55));offset-rotate:auto;animation:accueil-plane-go 7.4s ease-in-out infinite alternate}
.accueil-plane.p1{offset-path:ellipse(50% 47% at 50% 50%)}
.accueil-plane.p2{offset-path:ellipse(56% 52% at 50% 50%);animation-duration:9.2s;animation-delay:-2.6s;font-size:.64rem;color:#fde68a}
.accueil-plane.p3{offset-path:ellipse(44% 41% at 50% 50%);animation-duration:5.8s;animation-delay:-1.2s;font-size:.58rem;color:#7dd3fc}
@keyframes accueil-plane-go{from{offset-distance:0%}to{offset-distance:100%}}
@media(max-width:900px){
  .accueil-canvas{min-height:auto;padding:1.25rem 1rem 1.5rem}
  .accueil-brand{position:relative;left:auto;top:auto;transform:none;margin-bottom:1rem;max-width:none;text-align:center}
  .accueil-dots{justify-content:center}
  .accueil-orbit{position:relative;right:auto;top:auto;transform:none;width:220px;height:220px;margin:.75rem auto 0}
  .hdr-who,.hdr-app,.lang-btn{display:none}
}
.soon-box{background:#fff;border:1px dashed #93c5fd;border-radius:1rem;padding:2rem;color:#0b3d6e}
#sidebar-veil{display:none}

@media(max-width:767px){
  .btn-menu,.sidebar-close-mobile{display:inline-flex;align-items:center;justify-content:center}
  .sidebar{position:fixed;inset:0 auto 0 0;z-index:200;transform:translateX(-105%);transition:transform .3s}
  .sidebar.is-open{transform:none}
  #sidebar-veil.is-open{display:block;position:fixed;inset:0;z-index:190;background:rgba(6,16,42,.55)}
}

.rdv-stage{width:100%;max-width:1180px;margin:0 auto}
.rdv-search-bar{margin:0 0 1.1rem;padding:1rem 1.1rem;border-radius:16px;background:linear-gradient(180deg,#fff,#f8fafc);border:1px solid #e2e8f0;box-shadow:0 8px 24px rgba(15,23,42,.04)}
.rdv-search-head{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.45rem}
.rdv-search-actions{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap}
.rdv-search-label{display:block;font-size:.75rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase;color:#64748b;margin:0}
.rdv-search-row{display:flex;gap:.55rem;flex-wrap:wrap}
.rdv-search-input{flex:1 1 180px;min-width:0;border:1.5px solid #cfd8e8;border-radius:12px;padding:.7rem .9rem;font-weight:800;letter-spacing:.5px;color:#0b3d6e;background:#fff;font-family:ui-monospace,Menlo,Consolas,monospace}
.rdv-search-input:focus{outline:none;border-color:#f57c00;box-shadow:0 0 0 3px rgba(245,124,0,.15)}
.rdv-search-btn{border:0;border-radius:12px;padding:.7rem 1.1rem;font-weight:800;font-size:.85rem;color:#fff;background:linear-gradient(135deg,#1d4ed8,#0b3d6e);cursor:pointer}
.rdv-search-hint{margin:.45rem 0 0;font-size:.75rem;color:#64748b;min-height:1em}
.rdv-search-hint.is-err{color:#be123c;font-weight:700}
.rdv-search-hint.is-ok{color:#047857;font-weight:700}
.rdv-reminders-btn{border:0;border-radius:12px;padding:.55rem .85rem;font-weight:800;font-size:.75rem;color:#fff;background:linear-gradient(135deg,#f59e0b,#d97706);display:inline-flex;align-items:center;gap:.35rem}
.rdv-refresh-btn{border:1px solid #cbd5e1;background:#fff;color:#0b3d6e;font-size:.75rem;font-weight:800;border-radius:.7rem;padding:.4rem .75rem;cursor:pointer}
.rdv-blocs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem;align-items:start}
.rdv-bloc{--rdv-a:#0b3d6e;--rdv-b:#1565c0;--rdv-glow:rgba(21,101,192,.35);position:relative;isolation:isolate;border-radius:1.25rem;padding:1.15rem 1.1rem 1.2rem;min-height:168px;overflow:hidden;cursor:pointer;border:1px solid rgba(255,255,255,.55);background:linear-gradient(145deg,rgba(255,255,255,.92),rgba(248,250,252,.78) 55%,rgba(255,255,255,.88));box-shadow:0 14px 36px rgba(15,40,80,.1)}
.rdv-bloc::before{content:'';position:absolute;inset:-40% -20% auto auto;width:160px;height:160px;border-radius:50%;background:radial-gradient(circle,var(--rdv-glow),transparent 70%);z-index:0;pointer-events:none}
.rdv-bloc::after{content:'';position:absolute;left:0;right:0;top:0;height:4px;background:linear-gradient(90deg,var(--rdv-a),var(--rdv-b),#e4c35a);z-index:1}
.rdv-bloc-inner{position:relative;z-index:2;height:100%;display:flex;flex-direction:column;gap:.65rem}
.rdv-bloc-top{display:flex;align-items:center;justify-content:space-between}
.rdv-bloc-tag{font-size:.65rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#fff;background:linear-gradient(135deg,var(--rdv-a),var(--rdv-b));padding:.28rem .55rem;border-radius:999px}
.rdv-bloc-ico{width:44px;height:44px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.15rem;color:var(--rdv-a);background:#fff}
.rdv-bloc-label{font-size:1.05rem;font-weight:800;color:#0f172a}
.rdv-bloc-num{font-size:2rem;font-weight:900;line-height:1;color:var(--rdv-a)}
.rdv-bloc-hint{margin-top:auto;font-size:.72rem;font-weight:600;color:#64748b}
.rdv-bloc.b-new{--rdv-a:#0369a1;--rdv-b:#0ea5e9;--rdv-glow:rgba(14,165,233,.38)}
.rdv-bloc.b-today{--rdv-a:#b45309;--rdv-b:#f59e0b;--rdv-glow:rgba(245,158,11,.4)}
.rdv-bloc.b-next{--rdv-a:#047857;--rdv-b:#10b981;--rdv-glow:rgba(16,185,129,.36)}
.rdv-bloc.b-cancel{--rdv-a:#be123c;--rdv-b:#f43f5e;--rdv-glow:rgba(244,63,94,.34)}
.rdv-bloc.b-valid{--rdv-a:#5b21b6;--rdv-b:#8b5cf6;--rdv-glow:rgba(139,92,246,.36)}
.rdv-bloc.b-remind{--rdv-a:#9a3412;--rdv-b:#ea580c;--rdv-glow:rgba(234,88,12,.38)}
.rdv-bloc.is-active{box-shadow:0 18px 40px rgba(15,40,80,.14),0 0 0 2px var(--rdv-a)}
.rdv-panel{margin-top:1.15rem;border-radius:1.25rem;border:1px solid #e2e8f0;background:#fff;box-shadow:0 12px 32px rgba(15,40,80,.08);min-height:120px;padding:1.15rem 1.2rem;display:none}
.rdv-panel.is-on{display:block}
.rdv-panel-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:.85rem;padding-bottom:.75rem;border-bottom:1px solid #e2e8f0}
.rdv-panel-head h3{margin:0;font-size:1rem;font-weight:800;color:#0b3d6e}
.rdv-panel-head button{border:0;background:transparent;color:#64748b;font-weight:700;cursor:pointer}
.rdv-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.55rem;min-height:120px;text-align:center;color:#94a3b8}
.rdv-list{display:flex;flex-direction:column;gap:.75rem}
.rdv-card{border:1px solid #e2e8f0;border-radius:.9rem;padding:.85rem 1rem;background:#fff}
.rdv-card-top{display:flex;flex-wrap:wrap;justify-content:space-between;gap:.4rem;margin-bottom:.45rem}
.rdv-card-code{font-family:ui-monospace,Menlo,Consolas,monospace;font-weight:800;font-size:.82rem;color:#0b3d6e}
.rdv-card-when{font-size:.78rem;font-weight:700;color:#0369a1;background:rgba(14,165,233,.1);border-radius:999px;padding:.2rem .65rem}
.rdv-card-name{font-size:.95rem;font-weight:800;margin:0 0 .25rem}
.rdv-card-meta{display:flex;flex-wrap:wrap;gap:.25rem .85rem;font-size:.78rem;color:#64748b;font-weight:600}
@media(max-width:1100px){.rdv-blocs{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){
  .rdv-blocs{grid-template-columns:1fr}
  .rdv-search-head,.rdv-search-row{flex-direction:column;align-items:stretch}
  .rdv-search-input,.rdv-search-btn{width:100%}
}

</style>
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
