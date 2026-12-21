<aside id="admin-sidebar" class="sidebar">
  <div class="side-brand">
    <img src="https://paisiblefly.com/logo.jpg" alt="Paisible Fly" width="40" height="40" style="width:40px;height:40px;object-fit:cover;border-radius:10px" />
    <div>
      <p class="agency">Paisible Fly</p>
      <p class="role"><?= htmlspecialchars((string) ($_SESSION['pf_admin_role'] ?? 'Directeur')) ?></p>
    </div>
    <button type="button" class="sidebar-close-mobile" id="btn-sidebar-close" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <nav class="side-nav" id="admin-nav">
    <a href="/" class="nav-item<?= $pageNav === 'accueil' ? ' active' : '' ?>"><i class="fa-solid fa-house"></i> Accueil</a>
    <a href="/services.php" class="nav-item<?= $pageNav === 'services' ? ' active' : '' ?>" id="nav-services"><i class="fa-solid fa-briefcase"></i> Nos Services</a>
    <a href="/rendez-vous.php" class="nav-item<?= $pageNav === 'rdv' ? ' active' : '' ?>"><i class="fa-regular fa-calendar"></i> Rendez-vous <span class="nav-msg-count" id="nav-rdv-count" hidden>0</span></a>
    <a href="#" class="nav-item<?= $pageNav === 'agents' ? ' active' : '' ?>" id="nav-agents"><i class="fa-solid fa-user-tie"></i> Agents</a>
    <a href="/messages.php" class="nav-item<?= $pageNav === 'messages' ? ' active' : '' ?>" id="nav-messages"><i class="fa-solid fa-inbox"></i> Messages <span class="nav-msg-count" id="nav-msg-count" hidden>0</span></a>
    <a href="/marketing.php" class="nav-item<?= $pageNav === 'marketing' ? ' active' : '' ?>" id="nav-marketing"><i class="fa-solid fa-bullhorn"></i> Marketing</a>
    <a href="/visiteurs.php" class="nav-item<?= $pageNav === 'visiteurs' ? ' active' : '' ?>"><i class="fa-solid fa-globe"></i> Visiteurs</a>
    <a href="#" class="nav-item"><i class="fa-solid fa-wallet"></i> Paiements</a>
    <a href="/parametres.php" class="nav-item<?= $pageNav === 'set' ? ' active' : '' ?>" id="nav-settings"><i class="fa-solid fa-gear"></i> Paramètres</a>
  </nav>
  <nav id="admin-services-nav" aria-label="Menu Services">
    <button type="button" class="pf-settings-back" id="pf-services-back" title="Retour au menu">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour au menu</span>
    </button>
    <div class="pf-services-head">Services</div>
    <a href="/bourse.php" class="pf-settings-item nav-service-item<?= (($pageService ?? '') === 'bourses') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-graduation-cap"></i>
      <span>Bourses d'Études<span class="sub">Dossiers et candidatures bourse</span></span>
    </a>
    <a href="/visa.php" class="pf-settings-item nav-service-item<?= (($pageService ?? '') === 'visa') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-passport"></i>
      <span>Visa<span class="sub">Réservations voyage, visa, messages</span></span>
    </a>
    <a href="/tombola-visa.php" class="pf-settings-item nav-service-item<?= (($pageService ?? '') === 'tombola') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-ticket"></i>
      <span>Tombola Visa<span class="sub">Inscriptions tombola visa</span></span>
    </a>
    <a href="/passeport-hub.php" class="pf-settings-item nav-service-item<?= (($pageService ?? '') === 'passeport') ? ' is-on' : '' ?>" id="nav-passeport">
      <i class="fa-solid fa-id-card"></i>
      <span>Passeport<span class="sub">NIF, formulaire, paiement</span></span>
    </a>
    <a href="#" class="pf-settings-item nav-service-item">
      <i class="fa-solid fa-plane-departure"></i>
      <span>Entrée Express Canada<span class="sub">Candidatures Express Entry</span></span>
    </a>
    <a href="#" class="pf-settings-item nav-service-item">
      <i class="fa-solid fa-ticket"></i>
      <span>DV Lottery<span class="sub">Loterie américaine</span></span>
    </a>
    <a href="#" class="pf-settings-item nav-service-item">
      <i class="fa-solid fa-box"></i>
      <span>Fret et Transfert<span class="sub">Envois et transferts</span></span>
    </a>
    <a href="#" class="pf-settings-item nav-service-item">
      <i class="fa-solid fa-shield-heart"></i>
      <span>Assurance Voyage<span class="sub">Couverture voyage</span></span>
    </a>
    <a href="#" class="pf-settings-item nav-service-item">
      <i class="fa-solid fa-calendar-check"></i>
      <span>Réservation<span class="sub">Vols et séjours</span></span>
    </a>
  </nav>
  <nav id="admin-passeport-nav" aria-label="Menu Passeport">
    <button type="button" class="pf-settings-back" id="pf-passeport-back" title="Retour aux services">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour aux services</span>
    </button>
    <div class="pf-services-head">Passeport</div>
    <a href="/passeport.php" class="pf-settings-item nav-pp-item<?= (($pagePasseport ?? '') === 'passeports') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-passport"></i>
      <span>Passeports<span class="sub">Formulaires et dossiers passeport</span></span>
    </a>
    <a href="/nif.php" class="pf-settings-item nav-pp-item<?= (($pagePasseport ?? '') === 'nif') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-id-card"></i>
      <span>Demande Nif<span class="sub">Demandes et numéros NIF</span></span>
    </a>
    <a href="/bank.php" class="pf-settings-item nav-pp-item<?= (($pagePasseport ?? '') === 'bcdc') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-building-columns"></i>
      <span>Paiement à la Bank BCDC<span class="sub">Dossiers payés · bordereau banque</span></span>
    </a>
  </nav>
  <nav id="admin-agents-nav" aria-label="Menu Agents">
    <button type="button" class="pf-settings-back" id="pf-agents-back" title="Retour au menu">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour au menu</span>
    </button>
    <div class="pf-messages-head">Agents</div>
    <a href="/agents/recherche.php" class="pf-msg-item<?= (($pageAgentKind ?? '') === 'search') ? ' is-on' : '' ?>" id="nav-agent-kind">
      <i class="fa-solid fa-user-tie"></i>
      <span>Agents<span class="sub">Recherche, bureau et terrain</span></span>
    </a>
    <a href="/offre-emploi.php" class="pf-msg-item<?= (($pageAgent ?? '') === 'jobs') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-briefcase"></i>
      <span>Offre d’emploi<span class="sub">Candidatures Agent de Terrain</span></span>
    </a>
    <a href="/suivi-agent.php" class="pf-msg-item<?= (($pageAgent ?? '') === 'suivi') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-list-check"></i>
      <span>Suivi Agent<span class="sub">Dossiers des agents</span></span>
    </a>
    <a href="/agents-stats.php" class="pf-msg-item<?= (($pageAgent ?? '') === 'stats') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-chart-column"></i>
      <span>Statistique<span class="sub">Suivi agents et dépôts</span></span>
    </a>
  </nav>
  <nav id="admin-agent-kind-nav" aria-label="Menu type d’agent">
    <button type="button" class="pf-settings-back" id="pf-agent-kind-back" title="Retour aux agents">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour aux agents</span>
    </button>
    <div class="pf-messages-head">Agents</div>
    <a href="/agents/bureau.php" class="pf-msg-item<?= (($pageAgentKind ?? '') === 'bureau') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-building"></i>
      <span>Agent Bureau<span class="sub">Équipe et comptes du bureau</span></span>
    </a>
    <a href="/agents/terrain.php" class="pf-msg-item<?= (($pageAgentKind ?? '') === 'terrain') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-person-walking"></i>
      <span>Agent Terrain<span class="sub">Candidatures agent de terrain</span></span>
    </a>
  </nav>
  <nav id="admin-messages-nav" aria-label="Menu Messages">
    <button type="button" class="pf-settings-back" id="pf-messages-back" title="Retour au menu">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour au menu</span>
    </button>
    <div class="pf-messages-head">Messages</div>
    <a href="/whatsapp.php" class="pf-msg-item<?= (($pageMsgChannel ?? '') === 'whatsapp' || (($pageNav ?? '') === 'messages' && empty($pageMsgChannel))) ? ' is-on' : '' ?>" data-msg-channel="whatsapp">
      <i class="fa-brands fa-whatsapp" style="color:#25d366"></i>
      <span>WhatsApp<span class="sub">Meta / Cloud API</span></span>
      <span class="nav-msg-count" id="nav-msg-whatsapp" hidden>0</span>
    </a>
    <a href="/tiktok.php" class="pf-msg-item<?= (($pageMsgChannel ?? '') === 'tiktok') ? ' is-on' : '' ?>" data-msg-channel="tiktok">
      <i class="fa-brands fa-tiktok"></i>
      <span>TikTok<span class="sub">Messages privés agence</span></span>
      <span class="nav-msg-count" id="nav-msg-tiktok" hidden>0</span>
    </a>
    <a href="/instagram.php" class="pf-msg-item<?= (($pageMsgChannel ?? '') === 'instagram') ? ' is-on' : '' ?>" data-msg-channel="instagram">
      <i class="fa-brands fa-instagram" style="color:#e1306c"></i>
      <span>Instagram<span class="sub">Direct &amp; commentaires</span></span>
      <span class="nav-msg-count" id="nav-msg-instagram" hidden>0</span>
    </a>
    <a href="/messenger.php" class="pf-msg-item<?= (($pageMsgChannel ?? '') === 'messenger') ? ' is-on' : '' ?>" data-msg-channel="messenger">
      <i class="fa-brands fa-facebook-messenger" style="color:#0084ff"></i>
      <span>Messenger<span class="sub">Page Facebook</span></span>
      <span class="nav-msg-count" id="nav-msg-messenger" hidden>0</span>
    </a>
    <a href="/agent-ai.php" class="pf-msg-item<?= (($pageMsgChannel ?? '') === 'agentai') ? ' is-on' : '' ?>" data-msg-channel="agentai">
      <i class="fa-solid fa-robot" style="color:#38bdf8"></i>
      <span>Agent AI<span class="sub">Keyna · assistance.php</span></span>
    </a>
    <a href="/sms.php" class="pf-msg-item<?= (($pageMsgChannel ?? '') === 'sms_infobip') ? ' is-on' : '' ?>" data-msg-channel="sms_infobip">
      <i class="fa-solid fa-comment-sms" style="color:#ff8a4c"></i>
      <span>SMS Infobip<span class="sub">Envoi par dossier / téléphone</span></span>
    </a>
    <a href="/discussion.php" class="pf-msg-item<?= (($pageMsgChannel ?? '') === 'discussion') ? ' is-on' : '' ?>" data-msg-channel="discussion">
      <i class="fa-regular fa-comments"></i>
      <span>Discussion<span class="sub">Message direct équipe</span></span>
    </a>
  </nav>
  <nav id="admin-marketing-nav" aria-label="Menu Marketing">
    <button type="button" class="pf-settings-back" id="pf-marketing-back" title="Retour au menu">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour au menu</span>
    </button>
    <div class="pf-messages-head">Marketing</div>
    <a href="/newsletter.php" class="pf-msg-item<?= (($pageMktChannel ?? '') === 'newsletter') ? ' is-on' : '' ?>" data-mkt-channel="newsletter">
      <i class="fa-regular fa-envelope" style="color:#e61e25"></i>
      <span>Newsletter<span class="sub">Abonnés, codes promo et e-mails</span></span>
    </a>
    <a href="/sms-pub.php" class="pf-msg-item<?= (($pageMktChannel ?? '') === 'sms_pub') ? ' is-on' : '' ?>" data-mkt-channel="sms_pub">
      <i class="fa-solid fa-comment-sms" style="color:#ff8a4c"></i>
      <span>SMS PUB<span class="sub">Campagnes SMS par blocs</span></span>
    </a>
    <a href="/wa-marketing.php" class="pf-msg-item<?= (($pageMktChannel ?? '') === 'whatsapp') ? ' is-on' : '' ?>" data-mkt-channel="whatsapp">
      <i class="fa-brands fa-whatsapp" style="color:#25d366"></i>
      <span>WhatsApp<span class="sub">+1 206-336-3620 et +1 206-336-3900</span></span>
    </a>
  </nav>
  <nav id="admin-settings-nav" aria-label="Menu Paramètres">
    <button type="button" class="pf-settings-back" id="pf-settings-back" title="Retour au menu">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour au menu</span>
    </button>
    <a href="/profil.php" class="pf-settings-item<?= (($pageSetTab ?? '') === 'profil') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-user-pen"></i>
      <span>Modifier Profil<span class="sub">Photo, infos, mot de passe</span></span>
    </a>
    <a href="/integrations.php" class="pf-settings-item<?= (($pageSetTab ?? '') === 'integration') ? ' is-on' : '' ?>" id="nav-integ">
      <i class="fa-solid fa-plug"></i>
      <span>Intégrations<span class="sub">WhatsApp, Instagram, Messenger…</span></span>
    </a>
    <a href="/utilisateurs.php" class="pf-settings-item<?= (($pageSetTab ?? '') === 'users') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-user-shield"></i>
      <span>Utilisateurs<span class="sub">Ajouter et gérer</span></span>
    </a>
    <a href="/automatisation.php" class="pf-settings-item<?= (($pageSetTab ?? '') === 'auto') ? ' is-on' : '' ?>" id="nav-auto">
      <i class="fa-solid fa-robot"></i>
      <span>Automatisation<span class="sub">Rappels, mails, tâches auto</span></span>
    </a>
    <a href="/templates.php" class="pf-settings-item<?= (($pageSetTab ?? '') === 'templates') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-file-lines"></i>
      <span>Templates<span class="sub">Modèles WhatsApp Meta</span></span>
    </a>
    <a href="/reglage.php" class="pf-settings-item<?= (($pageSetTab ?? '') === 'reglage') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-sliders"></i>
      <span>Réglage<span class="sub">Sonnerie et mode sombre</span></span>
    </a>
    <a href="/api.php" class="pf-settings-item<?= (($pageSetTab ?? '') === 'api') ? ' is-on' : '' ?>" id="nav-api">
      <i class="fa-solid fa-code"></i>
      <span>API<span class="sub">Facebook, Infobip, TikTok…</span></span>
    </a>
  </nav>
  <nav id="admin-integ-nav" aria-label="Menu Intégrations">
    <button type="button" class="pf-settings-back" id="pf-integ-back" title="Retour aux paramètres">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour aux paramètres</span>
    </button>
    <a href="/integrations.php?p=whatsapp" class="pf-msg-item<?= (($pageInteg ?? '') === 'whatsapp') ? ' is-on' : '' ?>">
      <i class="fa-brands fa-whatsapp" style="color:#25d366"></i>
      <span>WhatsApp<span class="sub">Lier un numéro Business</span></span>
    </a>
    <a href="/integrations.php?p=instagram" class="pf-msg-item<?= (($pageInteg ?? '') === 'instagram') ? ' is-on' : '' ?>">
      <i class="fa-brands fa-instagram" style="color:#e1306c"></i>
      <span>Instagram<span class="sub">Lier un compte Business</span></span>
    </a>
    <a href="/integrations.php?p=messenger" class="pf-msg-item<?= (($pageInteg ?? '') === 'messenger') ? ' is-on' : '' ?>">
      <i class="fa-brands fa-facebook-messenger" style="color:#0084ff"></i>
      <span>Messenger<span class="sub">Page Facebook</span></span>
    </a>
    <a href="/integrations.php?p=telegram" class="pf-msg-item<?= (($pageInteg ?? '') === 'telegram') ? ' is-on' : '' ?>">
      <i class="fa-brands fa-telegram" style="color:#229ED9"></i>
      <span>Telegram<span class="sub">Bot &amp; messagerie</span></span>
    </a>
    <a href="/integrations.php?p=tiktok" class="pf-msg-item<?= (($pageInteg ?? '') === 'tiktok') ? ' is-on' : '' ?>">
      <i class="fa-brands fa-tiktok"></i>
      <span>TikTok<span class="sub">Client Key &amp; connexion</span></span>
    </a>
    <a href="/integrations.php?p=webhook" class="pf-msg-item<?= (($pageInteg ?? '') === 'webhook') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-satellite-dish" style="color:#0ea5e9"></i>
      <span>Webhook<span class="sub">TikTok — URL de rappel</span></span>
    </a>
    <a href="/integrations.php?p=agentai" class="pf-msg-item<?= (($pageInteg ?? '') === 'agentai') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-robot" style="color:#38bdf8"></i>
      <span>Agent AI<span class="sub">Base de connaissance &amp; offres</span></span>
    </a>
  </nav>
  <nav id="admin-api-nav" aria-label="Menu API">
    <button type="button" class="pf-settings-back" id="pf-api-back" title="Retour aux paramètres">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour aux paramètres</span>
    </button>
    <a href="/api.php?p=facebook" class="pf-msg-item<?= (($pageApi ?? '') === 'facebook') ? ' is-on' : '' ?>">
      <i class="fa-brands fa-facebook" style="color:#1877f2"></i>
      <span>API FACEBOOK<span class="sub">App ID, Secret, webhooks</span></span>
    </a>
    <a href="/api.php?p=infobip" class="pf-msg-item<?= (($pageApi ?? '') === 'infobip') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-comment-sms" style="color:#ff5a00"></i>
      <span>Infobip<span class="sub">SMS, RTC (appels)</span></span>
    </a>
    <a href="/api.php?p=openai" class="pf-msg-item<?= (($pageApi ?? '') === 'openai') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-brain" style="color:#10a37f"></i>
      <span>OpenAI<span class="sub">Clés API, modèles, STT</span></span>
    </a>
    <a href="/api.php?p=tiktok" class="pf-msg-item<?= (($pageApi ?? '') === 'tiktok') ? ' is-on' : '' ?>">
      <i class="fa-brands fa-tiktok"></i>
      <span>TikTok<span class="sub">Client Key, Secret, OAuth</span></span>
    </a>
    <a href="/api.php?p=messenger" class="pf-msg-item<?= (($pageApi ?? '') === 'messenger') ? ' is-on' : '' ?>">
      <i class="fa-brands fa-facebook-messenger" style="color:#0084ff"></i>
      <span>Messenger<span class="sub">Jeton page</span></span>
    </a>
    <a href="/api.php?p=instagram" class="pf-msg-item<?= (($pageApi ?? '') === 'instagram') ? ' is-on' : '' ?>">
      <i class="fa-brands fa-instagram" style="color:#e1306c"></i>
      <span>Instagram<span class="sub">Compte lié à la page</span></span>
    </a>
  </nav>
  <nav id="admin-auto-nav" aria-label="Menu Automatisation">
    <button type="button" class="pf-settings-back" id="pf-auto-back" title="Retour aux paramètres">
      <i class="fa-solid fa-arrow-left"></i> <span>Retour aux paramètres</span>
    </button>
    <div class="pf-messages-head">Déclencheurs</div>
    <a href="/automatisation.php?p=regles" class="pf-msg-item<?= (($pageAuto ?? '') === 'regles') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-layer-group"></i>
      <span>Règles<span class="sub">Recommandé</span></span>
    </a>
    <div class="pf-messages-head">Bibliothèque d’actions</div>
    <a href="/automatisation.php?p=chatbots" class="pf-msg-item<?= (($pageAuto ?? '') === 'chatbots') ? ' is-on' : '' ?>">
      <i class="fa-regular fa-comments"></i>
      <span>Chatbots</span>
    </a>
    <a href="/automatisation.php?p=routage" class="pf-msg-item<?= (($pageAuto ?? '') === 'routage') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-route"></i>
      <span>Routage</span>
    </a>
    <a href="/automatisation.php?p=materiel" class="pf-msg-item<?= (($pageAuto ?? '') === 'materiel') ? ' is-on' : '' ?>">
      <i class="fa-solid fa-book"></i>
      <span>Matériel de réponse</span>
    </a>
  </nav>
  <div id="admin-sidebar-pro" style="margin-top:.45rem;padding:1rem .95rem 1.05rem;border-radius:1.15rem;background:rgba(255,255,255,.12);text-align:center;flex:0 0 auto">
    <p class="pf-pro-title" style="margin:0 0 .4rem;font-size:.9rem;font-weight:800;color:#fff">Paisible Fly PRO</p>
    <p class="pf-pro-sub" style="margin:0 0 .85rem;font-size:.68rem;font-weight:650;color:rgba(255,255,255,.72);line-height:1.35">Gestion avancée des dossiers</p>
    <a class="pf-pro-btn" href="https://paisiblefly.com/utilisateurs.php" target="_blank" rel="noopener" style="display:block;width:100%;box-sizing:border-box;border:0;border-radius:999px;padding:.62rem .9rem;background:#fff;color:#0b3d6e;font-size:.72rem;font-weight:800;letter-spacing:.02em;text-align:center;text-decoration:none;line-height:1.2">ESPACE AGENCY</a>
  </div>
</aside>
<div id="sidebar-veil"></div>
<script>
(function () {
  var pp = document.getElementById('admin-passeport-nav');
  var svc = document.getElementById('admin-services-nav');
  var btn = document.getElementById('nav-passeport');
  var back = document.getElementById('pf-passeport-back');
  function setPp(on) {
    if (on) {
      document.body.classList.add('pf-services-focus', 'pf-passeport-focus');
      if (svc) svc.style.setProperty('display', 'none', 'important');
      if (pp) pp.style.setProperty('display', 'flex', 'important');
    } else {
      document.body.classList.remove('pf-passeport-focus');
      document.body.classList.add('pf-services-focus');
      if (pp) pp.style.setProperty('display', 'none', 'important');
      if (svc) svc.style.setProperty('display', 'flex', 'important');
    }
  }
  if (btn) {
    btn.addEventListener('click', function (e) {
      var href = btn.getAttribute('href') || '';
      if (href.indexOf('passeport-hub.php') !== -1) return;
      e.preventDefault();
      e.stopPropagation();
      setPp(true);
    });
  }
  if (back) {
    back.addEventListener('click', function (e) {
      e.preventDefault();
      if (/passeport-hub\.php/i.test(location.pathname || '')) {
        window.location.href = '/services.php';
        return;
      }
      setPp(false);
    });
  }
  if (document.body.classList.contains('pf-passeport-focus')) setPp(true);
  else if (pp) pp.style.setProperty('display', 'none', 'important');
  var msgNav = document.getElementById('admin-messages-nav');
  var msgBtn = document.getElementById('nav-messages');
  var msgBack = document.getElementById('pf-messages-back');
  function setMsg(on) {
    if (on) {
      document.body.classList.add('pf-messages-focus');
      document.body.classList.remove('pf-services-focus', 'pf-passeport-focus', 'pf-marketing-focus', 'pf-settings-focus', 'pf-integ-focus', 'pf-api-focus', 'pf-auto-focus', 'pf-agents-focus', 'pf-agent-kind-focus');
      if (msgNav) msgNav.style.setProperty('display', 'flex', 'important');
      var agHide = document.getElementById('admin-agents-nav');
      if (agHide) agHide.style.setProperty('display', 'none', 'important');
      var mk = document.getElementById('admin-marketing-nav');
      if (mk) mk.style.setProperty('display', 'none', 'important');
    } else {
      document.body.classList.remove('pf-messages-focus');
      if (msgNav) msgNav.style.setProperty('display', 'none', 'important');
    }
  }
  if (msgBtn) {
    msgBtn.addEventListener('click', function () { setMsg(true); });
  }
  if (msgBack) {
    msgBack.addEventListener('click', function (e) {
      e.preventDefault();
      setMsg(false);
      window.location.href = '/';
    });
  }
  if (document.body.classList.contains('pf-messages-focus')) setMsg(true);
  else if (msgNav) msgNav.style.setProperty('display', 'none', 'important');
  var mktNav = document.getElementById('admin-marketing-nav');
  var mktBtn = document.getElementById('nav-marketing');
  var mktBack = document.getElementById('pf-marketing-back');
  function setMkt(on) {
    if (on) {
      document.body.classList.add('pf-marketing-focus');
      document.body.classList.remove('pf-services-focus', 'pf-passeport-focus', 'pf-messages-focus', 'pf-settings-focus', 'pf-integ-focus', 'pf-api-focus', 'pf-auto-focus', 'pf-agents-focus', 'pf-agent-kind-focus');
      if (mktNav) mktNav.style.setProperty('display', 'flex', 'important');
      if (msgNav) msgNav.style.setProperty('display', 'none', 'important');
    } else {
      document.body.classList.remove('pf-marketing-focus');
      if (mktNav) mktNav.style.setProperty('display', 'none', 'important');
    }
  }
  if (mktBtn) {
    mktBtn.addEventListener('click', function () { setMkt(true); });
  }
  if (mktBack) {
    mktBack.addEventListener('click', function (e) {
      e.preventDefault();
      setMkt(false);
      window.location.href = '/';
    });
  }
  if (document.body.classList.contains('pf-marketing-focus')) setMkt(true);
  else if (mktNav) mktNav.style.setProperty('display', 'none', 'important');
  var agNav = document.getElementById('admin-agents-nav');
  var agBtn = document.getElementById('nav-agents');
  var agBack = document.getElementById('pf-agents-back');
  var kindNav = document.getElementById('admin-agent-kind-nav');
  var kindBtn = document.getElementById('nav-agent-kind');
  var kindBack = document.getElementById('pf-agent-kind-back');
  function setKind(on) {
    if (on) {
      document.body.classList.add('pf-agents-focus', 'pf-agent-kind-focus');
      document.body.classList.remove('pf-services-focus', 'pf-passeport-focus', 'pf-messages-focus', 'pf-marketing-focus', 'pf-settings-focus', 'pf-integ-focus', 'pf-api-focus', 'pf-auto-focus');
      if (agNav) agNav.style.setProperty('display', 'none', 'important');
      if (kindNav) kindNav.style.setProperty('display', 'flex', 'important');
      if (msgNav) msgNav.style.setProperty('display', 'none', 'important');
      if (mktNav) mktNav.style.setProperty('display', 'none', 'important');
    } else {
      document.body.classList.remove('pf-agent-kind-focus');
      if (kindNav) kindNav.style.setProperty('display', 'none', 'important');
      setAg(true);
    }
  }
  function setAg(on) {
    if (on) {
      document.body.classList.add('pf-agents-focus');
      document.body.classList.remove('pf-agent-kind-focus', 'pf-services-focus', 'pf-passeport-focus', 'pf-messages-focus', 'pf-marketing-focus', 'pf-settings-focus', 'pf-integ-focus', 'pf-api-focus', 'pf-auto-focus');
      if (kindNav) kindNav.style.setProperty('display', 'none', 'important');
      if (agNav) agNav.style.setProperty('display', 'flex', 'important');
      if (msgNav) msgNav.style.setProperty('display', 'none', 'important');
      if (mktNav) mktNav.style.setProperty('display', 'none', 'important');
    } else {
      document.body.classList.remove('pf-agents-focus', 'pf-agent-kind-focus');
      if (agNav) agNav.style.setProperty('display', 'none', 'important');
      if (kindNav) kindNav.style.setProperty('display', 'none', 'important');
    }
  }
  if (agBtn) {
    agBtn.addEventListener('click', function (e) {
      e.preventDefault();
      setAg(true);
    });
  }
  if (agBack) {
    agBack.addEventListener('click', function (e) {
      e.preventDefault();
      setAg(false);
      window.location.href = '/';
    });
  }
  if (kindBtn) {
    kindBtn.addEventListener('click', function (e) {
      var href = kindBtn.getAttribute('href') || '';
      if (href.indexOf('recherche.php') !== -1) return;
      e.preventDefault();
      setKind(true);
    });
  }
  if (kindBack) {
    kindBack.addEventListener('click', function (e) {
      e.preventDefault();
      setKind(false);
    });
  }
  var agPath = (location.pathname || '').replace(/\/+$/, '').toLowerCase();
  var onBureau = agPath.indexOf('/agents/bureau') !== -1;
  var onKindPage = onBureau || agPath.indexOf('/agents/terrain') !== -1 || agPath.indexOf('/agents/recherche') !== -1;
  if (document.body.classList.contains('pf-agent-kind-focus') || onKindPage) {
    setKind(true);
    if (onBureau && kindNav) {
      var bureauLink = kindNav.querySelector('a[href="/agents/bureau.php"]');
      if (bureauLink) bureauLink.classList.add('is-on');
    }
  } else if (document.body.classList.contains('pf-agents-focus')) setAg(true);
  else if (agNav) agNav.style.setProperty('display', 'none', 'important');
  if (kindNav && !document.body.classList.contains('pf-agent-kind-focus')) {
    kindNav.style.setProperty('display', 'none', 'important');
  }
  var setNav = document.getElementById('admin-settings-nav');
  var setBtn = document.getElementById('nav-settings');
  var setBack = document.getElementById('pf-settings-back');
  var integNav = document.getElementById('admin-integ-nav');
  var apiNav = document.getElementById('admin-api-nav');
  var autoNav = document.getElementById('admin-auto-nav');
  function hideSetSubs() {
    if (integNav) integNav.style.setProperty('display', 'none', 'important');
    if (apiNav) apiNav.style.setProperty('display', 'none', 'important');
    if (autoNav) autoNav.style.setProperty('display', 'none', 'important');
  }
  function setSet(on) {
    if (on) {
      document.body.classList.add('pf-settings-focus');
      document.body.classList.remove('pf-services-focus', 'pf-passeport-focus', 'pf-messages-focus', 'pf-marketing-focus', 'pf-integ-focus', 'pf-api-focus', 'pf-auto-focus', 'pf-agents-focus', 'pf-agent-kind-focus');
      if (setNav) setNav.style.setProperty('display', 'flex', 'important');
      hideSetSubs();
    } else {
      document.body.classList.remove('pf-settings-focus', 'pf-integ-focus', 'pf-api-focus', 'pf-auto-focus');
      if (setNav) setNav.style.setProperty('display', 'none', 'important');
      hideSetSubs();
    }
  }
  function setInteg(on) {
    if (on) {
      document.body.classList.add('pf-settings-focus', 'pf-integ-focus');
      document.body.classList.remove('pf-api-focus', 'pf-auto-focus', 'pf-services-focus', 'pf-messages-focus', 'pf-marketing-focus');
      if (setNav) setNav.style.setProperty('display', 'none', 'important');
      if (integNav) integNav.style.setProperty('display', 'flex', 'important');
      if (apiNav) apiNav.style.setProperty('display', 'none', 'important');
      if (autoNav) autoNav.style.setProperty('display', 'none', 'important');
    } else {
      document.body.classList.remove('pf-integ-focus');
      setSet(true);
    }
  }
  function setApi(on) {
    if (on) {
      document.body.classList.add('pf-settings-focus', 'pf-api-focus');
      document.body.classList.remove('pf-integ-focus', 'pf-auto-focus', 'pf-services-focus', 'pf-messages-focus', 'pf-marketing-focus');
      if (setNav) setNav.style.setProperty('display', 'none', 'important');
      if (apiNav) apiNav.style.setProperty('display', 'flex', 'important');
      if (integNav) integNav.style.setProperty('display', 'none', 'important');
      if (autoNav) autoNav.style.setProperty('display', 'none', 'important');
    } else {
      document.body.classList.remove('pf-api-focus');
      setSet(true);
    }
  }
  function setAuto(on) {
    if (on) {
      document.body.classList.add('pf-settings-focus', 'pf-auto-focus');
      document.body.classList.remove('pf-integ-focus', 'pf-api-focus', 'pf-services-focus', 'pf-messages-focus', 'pf-marketing-focus');
      if (setNav) setNav.style.setProperty('display', 'none', 'important');
      if (autoNav) autoNav.style.setProperty('display', 'flex', 'important');
      if (integNav) integNav.style.setProperty('display', 'none', 'important');
      if (apiNav) apiNav.style.setProperty('display', 'none', 'important');
    } else {
      document.body.classList.remove('pf-auto-focus');
      setSet(true);
    }
  }
  if (setBtn) setBtn.addEventListener('click', function () { setSet(true); });
  if (setBack) setBack.addEventListener('click', function (e) {
    e.preventDefault();
    setSet(false);
    window.location.href = '/';
  });
  var integBtn = document.getElementById('nav-integ');
  var integBack = document.getElementById('pf-integ-back');
  if (integBtn) integBtn.addEventListener('click', function () { setInteg(true); });
  if (integBack) integBack.addEventListener('click', function (e) {
    e.preventDefault();
    window.location.href = '/parametres.php';
  });
  var apiBtn = document.getElementById('nav-api');
  var apiBack = document.getElementById('pf-api-back');
  if (apiBtn) apiBtn.addEventListener('click', function () { setApi(true); });
  if (apiBack) apiBack.addEventListener('click', function (e) {
    e.preventDefault();
    window.location.href = '/parametres.php';
  });
  var autoBtn = document.getElementById('nav-auto');
  var autoBack = document.getElementById('pf-auto-back');
  if (autoBtn) autoBtn.addEventListener('click', function () { setAuto(true); });
  if (autoBack) autoBack.addEventListener('click', function (e) {
    e.preventDefault();
    window.location.href = '/parametres.php';
  });
  if (document.body.classList.contains('pf-integ-focus')) setInteg(true);
  else if (document.body.classList.contains('pf-api-focus')) setApi(true);
  else if (document.body.classList.contains('pf-auto-focus')) setAuto(true);
  else if (document.body.classList.contains('pf-settings-focus')) setSet(true);
  else {
    if (setNav) setNav.style.setProperty('display', 'none', 'important');
    hideSetSubs();
  }
})();
</script>
