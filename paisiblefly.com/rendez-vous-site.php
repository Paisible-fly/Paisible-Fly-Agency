<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');
if (is_file(__DIR__ . '/includes/PfRdvBook.php')) {
    require_once __DIR__ . '/includes/PfRdvBook.php';
}
$tz = new DateTimeZone('Africa/Kinshasa');
$now = new DateTime('now', $tz);
$min = clone $now;
$min->modify('+30 minutes');
$max = clone $now;
$max->modify('+30 days');
$max->setTime(23, 59, 59);
$pfHolidaysMd = array();
if (class_exists('PfRdvBook', false)) {
    foreach (PfRdvBook::rdcLegalHolidays() as $ymd => $lab) {
        $md = substr((string) $ymd, 5);
        if ($md !== '') {
            $pfHolidaysMd[$md] = $lab;
        }
    }
}
$pfSuccess = null;
$pfError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && class_exists('PfRdvBook', false)) {
    $res = PfRdvBook::book($_POST, 'site_rendez_vous');
    if (!empty($res['success'])) {
        $pfSuccess = $res;
    } else {
        $pfError = (string) ($res['message'] ?? 'Impossible d’enregistrer le rendez-vous.');
    }
}
?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Rendez-Vous – Paisible Fly Agency</title>
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    html{-webkit-text-size-adjust:100%}
    body{font-family:'Segoe UI',Roboto,sans-serif;min-height:100vh;background:#0b3d6e;color:#222}
    .page-bg{min-height:100vh;display:flex;align-items:flex-start;justify-content:center;padding:40px 16px;position:relative;overflow-x:hidden;background:#0b3d6e}
    body.in-iframe{min-height:0;background:transparent;height:auto;overflow:hidden}
    body.in-iframe .page-bg{min-height:0;height:auto;padding:16px 10px 32px}
    body.is-success{min-height:0!important;height:auto!important;overflow:hidden}
    body.is-success .page-bg{min-height:0!important;height:auto!important;padding:14px 10px 12px!important;align-items:flex-start}
    body.is-success .bg-video,body.is-success .bg-overlay{display:none!important}
    body.is-success #mainCard{display:none!important}
    body.is-success #successCard{margin:0 auto;padding:22px 20px 18px}
    body.is-success .success-orb{width:64px;height:64px;font-size:28px;margin:0 auto 12px}
    body.is-success .success-screen{padding:0}
    body.is-success .success-screen h2{margin-bottom:6px}
    body.is-success .success-screen .lead{margin-bottom:10px;font-size:13px}
    body.is-success .code-hero{margin:0 auto 12px;padding:12px 12px}
    body.is-success .success-actions{margin-top:8px}
    .bg-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none}
    .bg-overlay{position:absolute;inset:0;z-index:1;background:linear-gradient(160deg,rgba(11,61,110,.72) 0%,rgba(21,101,192,.55) 55%,rgba(230,81,0,.45) 140%)}
    .rdv-card{position:relative;z-index:2;background:rgba(255,255,255,0.88);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);border:1px solid rgba(255,255,255,0.45);border-radius:24px;box-shadow:0 24px 80px rgba(0,0,0,.28);padding:40px;max-width:960px;width:100%;animation:cardIn .55s ease both;overflow:hidden}
    @keyframes cardIn{from{opacity:0;transform:translateY(18px) scale(.98)}to{opacity:1;transform:none}}
    .rdv-header h1{display:flex;align-items:center;gap:14px;font-size:1.45rem;font-weight:800;color:#0b3d6e;line-height:1.25;flex-wrap:wrap}
    .icon-wrap{width:46px;height:46px;background:linear-gradient(135deg,#f57c00,#e65100);border-radius:12px;display:flex;align-items:center;justify-content:center;color:#fff;flex-shrink:0}
    .address{margin-top:10px;font-size:13px;color:#546e7a;line-height:1.5;word-break:break-word}
    .rule{display:none}
    .rdv-hours-veil{
      position:fixed;inset:0;z-index:90;display:flex;align-items:center;justify-content:center;
      padding:max(12px, env(safe-area-inset-top)) 16px max(16px, env(safe-area-inset-bottom));
      background:rgba(7,18,48,.55);backdrop-filter:blur(7px);-webkit-backdrop-filter:blur(7px);
    }
    .rdv-hours-veil[hidden]{display:none !important}
    .rdv-hours-card{
      width:100%;max-width:34rem;background:#fff7ed;border:1px solid #fdba74;color:#9a3412;
      border-radius:16px;padding:1.15rem 1.2rem 1.05rem;box-shadow:0 22px 50px rgba(15,23,42,.28);
    }
    .rdv-hours-card .rdv-hours-ico{
      width:40px;height:40px;border-radius:12px;background:linear-gradient(135deg,#f57c00,#e65100);
      color:#fff;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;font-size:1.05rem;
    }
    .rdv-hours-card p{margin:0 0 1rem;font-size:14px;font-weight:650;line-height:1.55;text-align:left}
    .rdv-hours-ok{
      width:100%;border:0;border-radius:12px;padding:13px 16px;cursor:pointer;
      font:inherit;font-size:15px;font-weight:800;color:#fff;
      background:linear-gradient(135deg,#f57c00,#e65100);box-shadow:0 10px 22px rgba(230,81,0,.28);
    }
    .rdv-hours-ok:hover{filter:brightness(1.05)}
    body.is-hours{min-height:0!important;height:auto!important;overflow:hidden;background:transparent;margin:0;padding:0}
    body.is-hours .page-bg{display:none!important}
    body.is-hours .rdv-hours-veil{
      position:relative;inset:auto;min-height:0;align-items:flex-start;justify-content:center;
      padding:0 8px;background:transparent;backdrop-filter:none;-webkit-backdrop-filter:none;
    }
    body.is-hours .rdv-hours-card{padding:.75rem .9rem .7rem;margin:0}
    body.is-hours .rdv-hours-card .rdv-hours-ico{margin:0 auto 6px}
    body.is-hours .rdv-hours-card p{margin:0 0 .65rem;line-height:1.4}
    .code-info{margin-top:12px;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #93c5fd;border-radius:12px;padding:12px 14px;display:flex;gap:12px;align-items:flex-start}
    .code-info .ci-icon{width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,#0b3d6e,#1565c0);color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0}
    .code-info strong{color:#0b3d6e;font-size:14px}
    .code-info p{margin-top:4px;font-size:12px;color:#475569;line-height:1.5}
    .code-info .sample{display:inline-block;margin-top:6px;background:#fff;border:1px dashed #60a5fa;color:#0b3d6e;font-weight:800;letter-spacing:.6px;padding:4px 10px;border-radius:8px;font-size:13px}
    hr.sep{border:0;border-top:1.5px solid #e8eef8;margin:18px 0 28px}
    .rdv-body{display:grid;grid-template-columns:340px 1fr;gap:32px}
    .field{display:flex;flex-direction:column;gap:6px;margin-bottom:16px}
    .field label{font-size:13px;font-weight:700;color:#37474f;line-height:1.4}
    .field label .req{color:#e65100;font-weight:800;margin-left:3px}
    .field .mail-check-hint{font-size:12px;color:#9a3412;font-weight:600;line-height:1.4;display:none}
    .field .mail-check-hint.show{display:block}
    .field input,.field select,.field textarea{width:100%;padding:12px 14px;border:1.5px solid #cfd8e8;border-radius:10px;font-size:16px;background:#f5f9ff;max-width:100%}
    .field input:focus,.field select:focus,.field textarea:focus{outline:none;border-color:#f57c00;background:#fff}
    .field input.invalid{border-color:#ef4444;background:#fef2f2}
    .field .hint{font-size:11px;color:#64748b;font-weight:500}
    .field .err-hint{font-size:12px;color:#dc2626;font-weight:600;display:none}
    .field .err-hint.show{display:block}
    .hidden{display:none!important}
    .calendar-section{min-width:0}
    .cal-nav{display:flex;align-items:center;gap:10px;margin-bottom:14px}
    .cal-nav button{width:40px;height:40px;border:1.5px solid #cfd8e8;border-radius:50%;background:#fff;color:#1565c0;cursor:pointer;flex-shrink:0;-webkit-tap-highlight-color:transparent}
    .cal-nav .week-label{font-size:13px;color:#78909c;font-weight:600;flex:1;text-align:center;line-height:1.3}
    .cal-scroll{width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch;overscroll-behavior-x:contain;padding-bottom:8px;margin:0 -2px;scrollbar-width:thin}
    .cal-scroll::-webkit-scrollbar{height:6px}
    .cal-scroll::-webkit-scrollbar-thumb{background:#94a3b8;border-radius:99px}
    .cal-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:8px;min-width:0}
    .cal-day-col{display:flex;flex-direction:column;gap:6px;min-width:0}
    .cal-day-header{text-align:center;padding:10px 4px 8px;background:#e3f2fd;border-radius:10px}
    .cal-day-header .day-name{font-size:11px;font-weight:800;color:#1565c0}
    .cal-day-header .day-date{font-size:11px;color:#546e7a;margin-top:2px}
    .time-slot{text-align:center;padding:12px 2px;min-height:42px;display:flex;align-items:center;justify-content:center;background:#1976d2;color:#fff;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer;border:2px solid transparent;transition:transform .15s;-webkit-tap-highlight-color:transparent;user-select:none}
    .time-slot:hover{background:#0d47a1;transform:translateY(-1px)}
    .time-slot.selected{background:#f57c00;border-color:#e65100}
    .time-slot.past{background:#cfd8dc;color:#90a4ae;cursor:not-allowed;transform:none}
    .time-slot.closed{background:#ffcdd2;color:#b71c1c;cursor:pointer;transform:none;font-size:11px}
    .time-slot.closed:hover{background:#ef9a9a}
    .cal-day-header.is-closed{background:#ffebee;border:1px solid #ef9a9a;cursor:pointer}
    .cal-day-header.is-closed .day-name{color:#c62828}
    .cal-day-header.is-holiday .day-date{font-weight:700;color:#b71c1c}
    .cal-day-header.is-sunday .day-name{color:#6a1b9a}
    .closed-day-banner{display:none;margin-top:10px;background:#fff3e0;border:1px solid #ffb74d;color:#e65100;border-radius:10px;padding:10px 12px;font-size:13px;font-weight:600;line-height:1.45;text-align:center}
    .closed-day-banner.visible{display:block}
    .selected-badge{margin-top:14px;background:linear-gradient(135deg,#e65100,#f57c00);color:#fff;border-radius:10px;padding:12px 16px;font-size:14px;font-weight:700;display:none;text-align:center;word-break:break-word}
    .selected-badge.visible{display:block;animation:pop .35s ease}
    @keyframes pop{from{transform:scale(.92);opacity:0}to{transform:none;opacity:1}}
    .btn-area{margin-top:28px;text-align:center}
    .btn-reserver{background:linear-gradient(135deg,#f57c00,#e65100);color:#fff;border:none;border-radius:12px;padding:16px 48px;font-size:17px;font-weight:800;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:12px;box-shadow:0 12px 28px rgba(230,81,0,.35);max-width:100%}
    .btn-reserver:disabled{opacity:.6;cursor:not-allowed}
    .spinner{display:none;width:20px;height:20px;border:3px solid rgba(255,255,255,.4);border-top-color:#fff;border-radius:50%;animation:spin .7s linear infinite}
    @keyframes spin{to{transform:rotate(360deg)}}
    .error-msg{background:#fff3e0;border:1px solid #ff9800;color:#e65100;border-radius:10px;padding:14px 18px;margin-bottom:20px;font-size:14px;line-height:1.5;word-break:break-word}
    .link-cancel{display:inline-flex;align-items:center;gap:8px;margin-top:14px;font-size:13px;color:#0b3d6e;font-weight:700;text-decoration:none;padding:8px}
    .link-cancel:hover{text-decoration:underline}
    .success-screen{text-align:center;padding:8px 4px 4px}
    .success-orb{width:88px;height:88px;margin:0 auto 18px;border-radius:50%;background:linear-gradient(145deg,#10b981,#059669);color:#fff;display:flex;align-items:center;justify-content:center;font-size:36px;box-shadow:0 16px 40px rgba(5,150,105,.35);animation:orbIn .6s cubic-bezier(.2,.8,.2,1)}
    @keyframes orbIn{from{transform:scale(.4);opacity:0}to{transform:scale(1);opacity:1}}
    .success-screen h2{color:#0b3d6e;font-size:1.55rem;margin:0 0 8px;line-height:1.25}
    .success-screen .lead{color:#64748b;font-size:14px;line-height:1.6;margin-bottom:18px}
    .code-hero{background:linear-gradient(145deg,#fffbeb,#fef3c7);border:1px solid #fcd34d;border-radius:16px;padding:18px 16px;margin:0 auto 18px;max-width:420px;width:100%;animation:pop .45s ease .15s both}
    .code-hero .lbl{font-size:11px;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#92400e}
    .code-hero .val{margin-top:8px;font-size:clamp(1rem,3.8vw,1.2rem);font-weight:800;color:#0b3d6e;letter-spacing:1px;word-break:break-all;user-select:all;-webkit-user-select:all;line-height:1.3}
    .code-hero .hint{margin-top:8px;font-size:12px;color:#78350f;line-height:1.45}
    .success-detail{display:none!important}
    .btn-pdf-dl{background:linear-gradient(135deg,#b91c1c,#7f1d1d);color:#fff;border:0;border-radius:12px;padding:13px 20px;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:8px;box-shadow:0 10px 22px rgba(185,28,28,.28)}
    .btn-gcal{background:linear-gradient(135deg,#4285f4,#1a73e8);color:#fff;border:0;border-radius:12px;padding:13px 20px;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:8px}
    .success-actions{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:stretch;margin:12px auto 0;max-width:480px;width:100%}
    .success-actions .btn-back,.success-actions .btn-pdf-dl{flex:1 1 46%;min-width:140px}
    .success-actions .btn-gcal{flex:1 1 100%}
    .btn-back{background:linear-gradient(135deg,#0b3d6e,#084078);color:#fff;border:0;border-radius:12px;padding:13px 20px;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:8px;box-shadow:0 10px 22px rgba(11,61,110,.28)}
    .btn-back:hover{filter:brightness(1.06);color:#fff}
    .btn-cancel-page{display:none!important}
    .cal-hint-mobile{display:none;font-size:11px;color:#64748b;text-align:center;margin:0 0 8px;font-weight:600}
    @media(max-width:900px){
      .rdv-body{grid-template-columns:1fr;gap:22px}
    }
    @media(max-width:768px){
      .page-bg{padding:16px 10px 28px;align-items:flex-start}
      .rdv-card{padding:18px 14px;border-radius:18px}
      .rdv-header h1{font-size:1.15rem;gap:10px}
      .icon-wrap{width:40px;height:40px;font-size:15px}
      .code-info{flex-direction:row;padding:12px}
      .cal-hint-mobile{display:block}
      .cal-grid{grid-template-columns:repeat(7,minmax(70px,1fr));gap:6px;min-width:560px}
      .time-slot{font-size:11px;padding:11px 2px;min-height:44px}
      .btn-reserver{width:100%;padding:15px 18px;font-size:15px}
      .success-screen h2{font-size:1.25rem}
      .success-orb{width:72px;height:72px;font-size:28px}
      .code-hero{padding:16px 12px}
      .code-hero .val{letter-spacing:.5px}
      .btn-back,.btn-cancel-page,.btn-pdf-dl,.btn-gcal{width:100%}
      .success-actions{flex-direction:column}
      .week-label{font-size:12px}
    }
    @media(max-width:380px){
      .rdv-card{padding:14px 10px}
      .cal-grid{min-width:520px;grid-template-columns:repeat(7,minmax(64px,1fr))}
      .address,.rule,.code-info p{font-size:12px}
    }
  </style>
</head>
<body class="<?= $pfInIframe ? 'in-iframe' : '' ?><?= $pfSuccess ? ' is-success' : ' is-hours' ?>">
<?php if (!$pfSuccess) { ?>
<div class="rdv-hours-veil" id="rdv-hours-veil" role="dialog" aria-labelledby="rdv-hours-text" aria-modal="true">
  <div class="rdv-hours-card">
    <div class="rdv-hours-ico" aria-hidden="true"><i class="fa fa-clock"></i></div>
    <p id="rdv-hours-text"><i class="fa fa-clock"></i> Créneaux ouverts du <strong>lundi au vendredi</strong> (8h–16h) et le <strong>samedi</strong> (8h–13h30, dernier rendez-vous à <strong>13h00</strong>, heure Kinshasa). Fermé le <strong>dimanche</strong> et les <strong>jours fériés légaux RDC</strong> (cliquez sur une date rouge pour voir l’événement). Plusieurs personnes peuvent réserver la <strong>même date et la même heure</strong>. Les créneaux grisés sont passés ou à moins de 30 min.</p>
    <button type="button" class="rdv-hours-ok" id="rdv-hours-ok">Ok</button>
  </div>
</div>
<?php } ?>
<div class="page-bg">
  <video class="bg-video" autoplay muted loop playsinline preload="auto" aria-hidden="true">
    <source src="https://paisiblefly.com/rdv.mp4" type="video/mp4">
  </video>
  <div class="bg-overlay"></div>
  <div class="rdv-card" id="mainCard"<?= $pfSuccess ? ' style="display:none"' : '' ?>>
    <div class="rdv-header">
      <h1><span class="icon-wrap"><i class="fa fa-calendar-check"></i></span> PRISE DE RENDEZ-VOUS</h1>
      <p class="address"><i class="fa fa-location-dot"></i> 110, Av. Lokolela, Immeuble Voici l'homme 2ème niveau – Kinshasa</p>
      <p class="rule"><i class="fa fa-clock"></i> Créneaux ouverts du <strong>lundi au vendredi</strong> (8h–16h) et le <strong>samedi</strong> (8h–13h30, dernier rendez-vous à <strong>13h00</strong>, heure Kinshasa). Fermé le <strong>dimanche</strong> et les <strong>jours fériés légaux RDC</strong> (cliquez sur une date rouge pour voir l’événement). Plusieurs personnes peuvent réserver la <strong>même date et la même heure</strong>. Les créneaux grisés sont passés ou à moins de 30 min.</p>
      <div class="code-info">
        <div class="ci-icon"><i class="fa fa-ticket"></i></div>
        <div>
          <strong>Code rendez-vous personnel</strong>
          <p>Après confirmation, un code unique <strong>RDV-XXX-XXX</strong> vous est attribué (différent pour chaque personne). Conservez-le : il figure aussi dans votre e-mail de confirmation, avec le bouton d’annulation.</p>
        </div>
      </div>
    </div>
        <hr class="sep">
    <?php if ($pfError !== '') { ?>
      <div class="error-msg"><?= htmlspecialchars($pfError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php } ?>
    <form id="rdvForm" method="POST" action="<?= $pfInIframe ? '/rendez-vous.php?from=iframe' : '/rendez-vous.php' ?>" novalidate>
      <input type="hidden" name="from_iframe" value="<?= $pfInIframe ? '1' : '0' ?>">
      <input type="hidden" name="date_rdv" id="date_rdv">
      <input type="hidden" name="heure_rdv" id="heure_rdv">
      <div class="rdv-body">
        <div class="form-left">
          <div class="field">
            <label><i class="fa fa-id-card" style="color:#f57c00"></i> Si vous avez déjà un dossier dans notre agence, insérez son numéro ici (optionnel)</label>
            <input type="text" name="dossier" id="dossier" maxlength="16" placeholder="Ex : V-123-456, OE-123-456, PP-123-456, B-123-456"
                   value="" autocomplete="off">
            <span class="hint">PP Passeport Premium · PS Standard · PB Basic · V Visa · AB Agent de bureau · OE Offre d’emploi · DV Lottery · EEC Entrée Express · TV Tombola · TC Transport colis · TA Transfert d’argent · BH Hôtel · BB Billet d’avion · AV Assurance · B Bourse · N NIF. Laissez vide si vous n’en avez pas.</span>
          </div>
          <div class="field">
            <label><i class="fa fa-file-alt" style="color:#f57c00"></i> Objet du rendez-vous</label>
            <select name="objet" id="objetSelect" onchange="handleObjet()" required>
              <option value="">-- Sélectionner --</option>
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
          </div>
          <div id="objetAutreDiv" class="field hidden">
            <label>Précisez l'objet</label>
            <input type="text" name="objet_autre" id="objet_autre" placeholder="Votre objet...">
          </div>
          <div class="field">
            <label><i class="fa fa-user" style="color:#f57c00"></i> Nom complet <span class="req">*</span></label>
            <input type="text" name="nom" id="nom" required minlength="2" autocomplete="name" placeholder="Ex : Keyna Tayler" value="">
            <span class="err-hint" id="nomErr">Le nom est obligatoire.</span>
          </div>
          <div class="field">
            <label><i class="fa fa-envelope" style="color:#f57c00"></i> E-mail <span class="req">*</span></label>
            <input type="email" name="email" id="email" required placeholder="exemple@gmail.com" value="" autocomplete="email" inputmode="email">
            <span class="mail-check-hint" id="emailCheckHint">Veuillez bien vérifier votre adresse mail si cela a été bien écrit.</span>
            <span class="err-hint" id="emailErr">Cette adresse e-mail n’est pas valide. Corrigez-la avant d’envoyer.</span>
          </div>
          <div class="field">
            <label><i class="fa fa-phone" style="color:#f57c00"></i> Téléphone <span class="req">*</span></label>
            <input type="tel" name="telephone" id="telephone" required autocomplete="tel" placeholder="+243 …" value="">
            <span class="err-hint" id="telErr">Le téléphone est obligatoire (numéro valide).</span>
          </div>
          <div class="field">
            <label><i class="fa fa-comment" style="color:#f57c00"></i> Message (optionnel)</label>
            <textarea name="message" rows="3" placeholder="Précisions…"></textarea>
          </div>
        </div>
        <div class="calendar-section">
          <div class="cal-nav">
            <button type="button" id="prevWeek" onclick="changeWeek(-1)" aria-label="Semaine précédente"><i class="fa fa-chevron-left"></i></button>
            <span class="week-label" id="weekLabel"></span>
            <button type="button" id="nextWeek" onclick="changeWeek(1)" aria-label="Semaine suivante"><i class="fa fa-chevron-right"></i></button>
          </div>
          <p class="cal-hint-mobile"><i class="fa fa-hand-point-right"></i> Glissez horizontalement pour voir tous les jours</p>
          <div class="cal-scroll">
            <div class="cal-grid" id="calGrid"></div>
          </div>
          <div class="closed-day-banner" id="closedDayBanner"></div>
          <div class="selected-badge" id="selectedBadge"><i class="fa fa-calendar-check"></i> <span id="badgeText"></span></div>
        </div>
      </div>
      <div class="btn-area">
        <button type="submit" class="btn-reserver" id="submitBtn">
          <i class="fa fa-calendar-plus"></i>
          <span id="btnText">RÉSERVER MAINTENANT</span>
          <div class="spinner" id="spinner"></div>
        </button>
        <div>
          <a class="link-cancel" href="/annulation-rendez-vous?from=iframe"><i class="fa fa-ban"></i> Annuler un rendez-vous existant</a>
        </div>
      </div>
    </form>
  </div>

  <div class="rdv-card" id="successCard"<?= $pfSuccess ? '' : ' style="display:none"' ?>>
    <div class="success-screen">
      <div class="success-orb"><i class="fa fa-check"></i></div>
      <h2>Merci ! Rendez-vous confirmé</h2>
      <p class="lead">Un e-mail de confirmation avec le <strong>PDF</strong> et une <strong>invitation agenda (.ics)</strong> vous a été envoyé.<br>
        Vous pouvez aussi ajouter le rendez-vous à Google Agenda via le bouton ci-dessous.<br>
        Rappels Paisible Fly : <strong>1 jour avant</strong> et <strong>45 minutes avant</strong>.</p>
                  <div class="code-hero">
        <div class="lbl">Votre code rendez-vous personnel</div>
        <div class="val" id="successCode"><?= $pfSuccess ? htmlspecialchars((string) ($pfSuccess['code'] ?? ''), ENT_QUOTES, 'UTF-8') : '' ?></div>
        <div class="hint">Appuyez longuement sur le code pour le copier. Il figure aussi dans votre e-mail.</div>
      </div>
      <div class="success-actions">
        <a class="btn-back" id="btnNewRdv" href="javascript:void(0)" role="button"
           onclick="pfResetRdvForm(); return false;">
          <i class="fa fa-plus"></i> Nouveau rendez-vous
        </a>
                      </div>
    </div>
  </div>
</div>
<script>
var SLOT_DURATION = 30;
var MIN_MINUTES = 30;
var MAX_DAYS = 30;
var PF_KIN_OFFSET = '+01:00';
var PF_MIN_BOOK_MS = <?= (int) ($min->getTimestamp() * 1000) ?>;
var PF_MAX_BOOK_MS = <?= (int) ($max->getTimestamp() * 1000) ?>;
var PF_TODAY_KIN = <?= json_encode($now->format('Y-m-d')) ?>;
var PF_KIN_DOW = <?= (int) $now->format('w') ?>;
var PF_KIN_Y = <?= (int) $now->format('Y') ?>;
var PF_KIN_M = <?= ((int) $now->format('n')) - 1 ?>;
var PF_KIN_D = <?= (int) $now->format('j') ?>;
var PF_RDC_HOLIDAYS = <?= json_encode($pfHolidaysMd, JSON_UNESCAPED_UNICODE) ?>;
function holidayLabel(dObj) {
  var md = p(dObj.getMonth() + 1) + '-' + p(dObj.getDate());
  return PF_RDC_HOLIDAYS[md] || '';
}
function isSunday(dObj) { return dObj.getDay() === 0; }
function isClosedDay(dObj) { return isSunday(dObj) || holidayLabel(dObj) !== ''; }
function closedDayMessage(dObj) {
  if (isSunday(dObj)) return 'C\'est dimanche : l\'agence ne travaille pas ce jour.';
  var h = holidayLabel(dObj);
  if (h) return 'Jour férié — ' + h + '. L\'agence est fermée.';
  return '';
}
function showClosedDayNotice(dObj) {
  var msg = closedDayMessage(dObj);
  if (!msg) return;
  var banner = document.getElementById('closedDayBanner');
  if (banner) {
    banner.textContent = msg;
    banner.classList.add('visible');
  }
}
function hideClosedDayNotice() {
  var banner = document.getElementById('closedDayBanner');
  if (banner) banner.classList.remove('visible');
}
function slotMs(iso, time) {
  return Date.parse(String(iso) + 'T' + String(time) + ':00' + PF_KIN_OFFSET);
}
function daysAheadIso(iso) {
  var t = Date.parse(String(iso) + 'T12:00:00' + PF_KIN_OFFSET);
  var td = Date.parse(PF_TODAY_KIN + 'T12:00:00' + PF_KIN_OFFSET);
  return Math.round((t - td) / 86400000);
}
/** Recharge le formulaire (le shell parent ne recharge pas si l’iframe est déjà sur rendez-vous). */
function pfResetRdvForm() {
  var url = '/rendez-vous.php?from=iframe&_=' + Date.now();
  try {
    if (window.parent && window.parent !== window) {
      var f = window.parent.document.getElementById('fenetre_affichage');
      if (f) {
        f.src = 'rendez-vous.php?from=iframe&_=' + Date.now();
        try { window.parent.sessionStorage.setItem('currentPage', 'rendez-vous'); } catch (e1) {}
        return;
      }
    }
  } catch (e2) {}
  window.location.replace(url);
}
function getSlots(d) {
  /* Lun–ven : 8h–16h (dernier créneau 15h30). Samedi : fin 13h30 → dernier RDV 13h00. */
  if (d === 6) return gen(8, 0, 13, 30);
  return gen(8, 0, 16, 0);
}
function gen(sh, sm, eh, em) {
  var s = [], c = sh * 60 + sm, e = eh * 60 + em;
  while (c < e) { s.push(p(Math.floor(c / 60)) + ':' + p(c % 60)); c += SLOT_DURATION; }
  return s;
}
function p(n) { return n < 10 ? '0' + n : '' + n; }
function getMon(off) {
  var diff = (PF_KIN_DOW === 0 ? -6 : 1 - PF_KIN_DOW);
  return new Date(PF_KIN_Y, PF_KIN_M, PF_KIN_D + diff + off * 7);
}
function fmtD(d) { return p(d.getDate()) + '/' + p(d.getMonth() + 1) + '/' + d.getFullYear(); }
function fmtISO(d) { return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); }
function minBookDateTime() { return new Date(PF_MIN_BOOK_MS); }
function maxBookDate() { return new Date(PF_MAX_BOOK_MS); }
function daysAheadCal(dObj) {
  return daysAheadIso(fmtISO(dObj));
}
function avail(dObj, t) {
  if (isClosedDay(dObj)) return false;
  var iso = fmtISO(dObj);
  if (daysAheadCal(dObj) > MAX_DAYS || daysAheadCal(dObj) < 0) return false;
  var ms = slotMs(iso, t);
  if (ms < PF_MIN_BOOK_MS) return false;
  if (ms > PF_MAX_BOOK_MS) return false;
  return true;
}
function maxWeekOff() {
  var mon0 = getMon(0);
  var max = maxBookDate();
  var diffDays = Math.ceil((max - mon0) / 86400000);
  return Math.max(0, Math.ceil(diffDays / 7));
}
var weekOff = 0, selDate = '', selTime = '';
var DN = ['DIM.', 'LUN.', 'MAR.', 'MER.', 'JEU.', 'VEN.', 'SAM.'];
function isValidEmail(v) {
  v = String(v || '').trim().toLowerCase();
  if (!/^[^\s@]+@[^\s@]+\.[a-z]{2,24}$/i.test(v)) return false;
  if (v.indexOf('..') !== -1) return false;
  var domain = v.split('@')[1] || '';
  if (domain.indexOf('.') < 1) return false;
  return true;
}
function setEmailState(ok) {
  var el = document.getElementById('email');
  var err = document.getElementById('emailErr');
  if (!el) return;
  el.classList.toggle('invalid', !ok);
  if (err) err.classList.toggle('show', !ok);
}
function setFieldErr(id, show) {
  var hint = document.getElementById(id);
  if (hint) hint.classList.toggle('show', !!show);
}
function isValidPhone(v) {
  var d = String(v || '').replace(/\D+/g, '');
  return d.length >= 8 && d.length <= 15;
}
function renderCal() {
  var mon = getMon(weekOff), days = [];
  for (var i = 0; i < 7; i++) days.push(new Date(mon.getFullYear(), mon.getMonth(), mon.getDate() + i));
  document.getElementById('weekLabel').textContent = fmtD(mon) + ' – ' + fmtD(days[6]);
  var prev = document.getElementById('prevWeek');
  prev.disabled = (weekOff <= 0);
  prev.style.opacity = prev.disabled ? '.3' : '1';
  var next = document.getElementById('nextWeek');
  if (next) {
    next.disabled = (weekOff >= maxWeekOff());
    next.style.opacity = next.disabled ? '.3' : '1';
  }
  var grid = document.getElementById('calGrid');
  grid.innerHTML = '';
  days.forEach(function (d) {
    var col = document.createElement('div'); col.className = 'cal-day-col';
    var slots = getSlots(d.getDay());
    var closed = isClosedDay(d);
    var hdr = document.createElement('div'); hdr.className = 'cal-day-header';
    if (closed) {
      hdr.classList.add('is-closed');
      if (isSunday(d)) hdr.classList.add('is-sunday');
      else hdr.classList.add('is-holiday');
    }
    var hdrSub = closed ? (isSunday(d) ? 'Fermé' : 'Férié') : fmtD(d);
    hdr.innerHTML = '<div class="day-name">' + DN[d.getDay()] + '</div><div class="day-date">' + hdrSub + '</div>';
    if (closed) {
      hdr.addEventListener('click', function () { showClosedDayNotice(d); });
    }
    col.appendChild(hdr);
    if (!slots.length) {
      var em = document.createElement('div'); em.style.height = '38px'; em.style.background = '#f5f5f5'; em.style.borderRadius = '8px';
      col.appendChild(em);
    } else {
      slots.forEach(function (time) {
        var av = avail(d, time), iso = fmtISO(d), isSel = (selDate === iso && selTime === time);
        var slot = document.createElement('div');
        var slotClosed = closed;
        slot.className = 'time-slot' + (slotClosed ? ' closed' : (!av ? ' past' : '')) + (isSel ? ' selected' : '');
        slot.textContent = slotClosed ? '—' : time;
        if (av) slot.addEventListener('click', function () { selSlot(iso, time); });
        else if (slotClosed) slot.addEventListener('click', function () { showClosedDayNotice(d); });
        col.appendChild(slot);
      });
    }
    grid.appendChild(col);
  });
}
function selSlot(iso, time) {
  hideClosedDayNotice();
  selDate = iso; selTime = time;
  document.getElementById('date_rdv').value = iso;
  document.getElementById('heure_rdv').value = time;
  var parts = iso.split('-');
  document.getElementById('badgeText').textContent = 'Sélectionné : ' + parts[2] + '/' + parts[1] + '/' + parts[0] + ' à ' + time;
  document.getElementById('selectedBadge').classList.add('visible');
  renderCal();
}
function changeWeek(d) {
  if (weekOff + d < 0) return;
  if (weekOff + d > maxWeekOff()) return;
  weekOff += d; selDate = ''; selTime = '';
  document.getElementById('date_rdv').value = '';
  document.getElementById('heure_rdv').value = '';
  document.getElementById('selectedBadge').classList.remove('visible');
  hideClosedDayNotice();
  renderCal();
}
function handleObjet() {
  var v = document.getElementById('objetSelect').value;
  var div = document.getElementById('objetAutreDiv');
  var inp = document.getElementById('objet_autre');
  if (v === 'autre') { div.classList.remove('hidden'); inp.required = true; }
  else { div.classList.add('hidden'); inp.required = false; }
}
var RDV_DOSSIER_PREFIXES = ['EEC','PP','PS','PB','AB','OE','DV','TV','TC','TA','BH','BB','AV','V','B','N','P'];
function normalizeDossierInput(el) {
  var raw = String(el.value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  var lead = '';
  var i = 0;
  while (i < raw.length && /[A-Z]/.test(raw.charAt(i)) && lead.length < 3) {
    var next = lead + raw.charAt(i);
    var ok = false;
    for (var p = 0; p < RDV_DOSSIER_PREFIXES.length; p++) {
      if (RDV_DOSSIER_PREFIXES[p].indexOf(next) === 0) { ok = true; break; }
    }
    if (!ok) break;
    lead = next;
    i++;
  }
  if (!lead) { el.value = ''; return; }
  var exact = false;
  var canGrow = false;
  for (var q = 0; q < RDV_DOSSIER_PREFIXES.length; q++) {
    if (RDV_DOSSIER_PREFIXES[q] === lead) exact = true;
    if (RDV_DOSSIER_PREFIXES[q].length > lead.length && RDV_DOSSIER_PREFIXES[q].indexOf(lead) === 0) canGrow = true;
  }
  var rest = raw.slice(lead.length).replace(/\D/g, '').slice(0, 6);
  if (!exact || (canGrow && rest.length === 0)) { el.value = lead; return; }
  var out = lead;
  if (rest.length) out += '-' + rest.slice(0, 3);
  if (rest.length > 3) out += '-' + rest.slice(3);
  el.value = out;
}
var dossierEl = document.getElementById('dossier');
if (dossierEl) {
  dossierEl.addEventListener('input', function () { normalizeDossierInput(this); });
}
if (dossierEl && dossierEl.value) {
  normalizeDossierInput(dossierEl);
  var objSel = document.getElementById('objetSelect');
  if (objSel && !objSel.value) {
    for (var i = 0; i < objSel.options.length; i++) {
      if (objSel.options[i].value === "Bourse d'études") {
        objSel.value = "Bourse d'études";
        break;
      }
    }
  }
}
var emailEl = document.getElementById('email');
var emailCheckHint = document.getElementById('emailCheckHint');
function refreshEmailHint() {
  if (!emailEl || !emailCheckHint) return;
  emailCheckHint.classList.toggle('show', String(emailEl.value || '').trim() !== '');
}
if (emailEl) {
  emailEl.addEventListener('blur', function () {
    refreshEmailHint();
    if (String(this.value || '').trim() !== '') setEmailState(isValidEmail(this.value));
  });
  emailEl.addEventListener('input', function () {
    refreshEmailHint();
    if (String(this.value || '').trim() === '') {
      emailEl.classList.remove('invalid');
      var err = document.getElementById('emailErr');
      if (err) err.classList.remove('show');
      return;
    }
    setEmailState(isValidEmail(this.value));
  });
  refreshEmailHint();
}
document.getElementById('rdvForm').addEventListener('submit', function (e) {
  var nomEl = document.getElementById('nom');
  var telEl = document.getElementById('telephone');
  var nomOk = nomEl && String(nomEl.value || '').trim().length >= 2;
  var telOk = telEl && isValidPhone(telEl.value);
  var email = emailEl ? emailEl.value : '';
  var mailOk = isValidEmail(email);
  setFieldErr('nomErr', !nomOk);
  setFieldErr('telErr', !telOk);
  if (nomEl) nomEl.classList.toggle('invalid', !nomOk);
  if (telEl) telEl.classList.toggle('invalid', !telOk);
  if (!nomOk) {
    e.preventDefault();
    nomEl && nomEl.focus();
    return;
  }
  if (!mailOk) {
    e.preventDefault();
    setEmailState(false);
    refreshEmailHint();
    emailEl && emailEl.focus();
    return;
  }
  setEmailState(true);
  if (!telOk) {
    e.preventDefault();
    telEl && telEl.focus();
    return;
  }
  if (!selDate || !selTime) {
    e.preventDefault();
    alert('Veuillez sélectionner une date et une heure (au moins ' + MIN_MINUTES + ' minutes à l’avance, heure Kinshasa).');
    return;
  }
  var ms = slotMs(selDate, selTime);
  if (ms < PF_MIN_BOOK_MS) {
    e.preventDefault();
    alert('Les rendez-vous doivent être pris au moins ' + MIN_MINUTES + ' minutes à l’avance (heure Kinshasa).');
    return;
  }
  if (ms > PF_MAX_BOOK_MS || daysAheadIso(selDate) > MAX_DAYS) {
    e.preventDefault();
    alert('Vous ne pouvez pas prendre un rendez-vous au-delà de ' + MAX_DAYS + ' jours.');
    return;
  }
  var selParts = selDate.split('-');
  var selDObj = new Date(parseInt(selParts[0], 10), parseInt(selParts[1], 10) - 1, parseInt(selParts[2], 10));
  if (isClosedDay(selDObj)) {
    e.preventDefault();
    showClosedDayNotice(selDObj);
    alert(closedDayMessage(selDObj));
    return;
  }
  var d = (dossierEl && dossierEl.value || '').trim();
  if (d && !/^(EEC|PP|PS|PB|AB|OE|DV|TV|TC|TA|BH|BB|AV|V|B|N|P)-\d{3}-\d{3}$/.test(d)) {
    e.preventDefault();
    alert('N° dossier invalide. Exemples : PP-XXX-XXX, V-XXX-XXX, OE-XXX-XXX, EEC-XXX-XXX, B-XXX-XXX, N-XXX-XXX (ou laissez vide).');
    dossierEl.focus();
    return;
  }
  document.getElementById('btnText').style.display = 'none';
  document.getElementById('spinner').style.display = 'block';
  document.getElementById('submitBtn').disabled = true;
});
renderCal();
(function () {
  var veil = document.getElementById('rdv-hours-veil');
  var ok = document.getElementById('rdv-hours-ok');
  if (veil && ok) {
    document.body.classList.add('is-hours');
    document.body.style.overflow = 'hidden';
    ok.addEventListener('click', function () {
      veil.hidden = true;
      document.body.classList.remove('is-hours');
      document.body.style.overflow = '';
      try {
        if (typeof window.pfNotifyParentHeight === 'function') window.pfNotifyParentHeight();
        else if (window.parent && window.parent !== window) {
          window.parent.postMessage({ type: 'pf-iframe-height', height: Math.max(document.body.scrollHeight, 180) }, '*');
        }
      } catch (eH) {}
    });
  }
})();
(function () {
  function pfNotifyParentHeight() {
    if (window.parent === window) return;
    var success = document.getElementById('successCard');
    var main = document.getElementById('mainCard');
    var successOn = success && window.getComputedStyle(success).display !== 'none';
    document.body.classList.toggle('is-success', !!successOn);
    var h;
    var hoursOn = document.body.classList.contains('is-hours');
    var veilEl = document.getElementById('rdv-hours-veil');
    if (hoursOn && veilEl && !veilEl.hidden) {
      var card = veilEl.querySelector('.rdv-hours-card') || veilEl;
      h = Math.ceil(card.getBoundingClientRect().height + 4);
    } else if (successOn) {
      if (main) main.style.display = 'none';
      var rect = success.getBoundingClientRect();
      var pad = document.body.classList.contains('in-iframe') ? 28 : 40;
      h = Math.ceil(rect.height + pad);
    } else {
      h = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
    }
    if (h < (hoursOn ? 120 : 180)) h = hoursOn ? 120 : 180;
    window.parent.postMessage({ type: 'pf-iframe-height', height: h, compact: !!(hoursOn && veilEl && !veilEl.hidden) }, '*');
  }
  window.pfNotifyParentHeight = pfNotifyParentHeight;
  window.addEventListener('load', pfNotifyParentHeight);
  window.addEventListener('resize', pfNotifyParentHeight);
  setTimeout(pfNotifyParentHeight, 50);
  setTimeout(pfNotifyParentHeight, 250);
  setTimeout(pfNotifyParentHeight, 600);
  var _rc = document.getElementById('calGrid');
  if (_rc && typeof MutationObserver !== 'undefined') {
    new MutationObserver(pfNotifyParentHeight).observe(_rc, { childList: true, subtree: true });
  }
  if (typeof MutationObserver !== 'undefined') {
    new MutationObserver(pfNotifyParentHeight).observe(document.body, {
      attributes: true, attributeFilter: ['style', 'class'], subtree: true, childList: true
    });
  }
})();
</script>
<script src="/assets/js/pf-visitors.js?v=20260802v" defer></script>
</body>
</html>
