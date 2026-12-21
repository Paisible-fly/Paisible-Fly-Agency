<?php
if (!isset($socPlatform)) {
    $socPlatform = 'messenger';
}
$socMeta = array(
    'tiktok' => array('title' => 'TikTok', 'sub' => 'Messages privés agence', 'ico' => 'fa-brands fa-tiktok', 'av' => 'TT'),
    'instagram' => array('title' => 'Instagram', 'sub' => 'Direct & commentaires', 'ico' => 'fa-brands fa-instagram', 'av' => 'IG'),
    'messenger' => array('title' => 'Messenger', 'sub' => 'Page Facebook', 'ico' => 'fa-brands fa-facebook-messenger', 'av' => 'MS'),
);
$m = $socMeta[$socPlatform] ?? $socMeta['messenger'];
$pageTitle = $m['title'];
$pageSub = $m['sub'];
$pageNav = 'messages';
$pageMsgChannel = $socPlatform;
$pageSoc = true;
require dirname(__DIR__) . '/layout/header.php';
?>
<style>
body.pf-soc-focus #admin-sidebar,body.pf-soc-focus #sidebar-veil{display:none!important}
body.pf-soc-focus .app-content{padding:0!important;overflow:hidden}
body.pf-soc-focus .app-wrap{display:block}
.soc-view{height:calc(100vh - 72px);max-height:calc(100vh - 72px)}
.soc-app{display:grid;grid-template-columns:minmax(280px,340px) 1fr;height:100%;min-height:100%}
.soc-side{display:flex;flex-direction:column;min-width:0;min-height:0;border-right:1px solid rgba(255,255,255,.08)}
.soc-side-head{display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.85rem 1rem .55rem}
.soc-side-head h2{margin:0;font-size:1.15rem;font-weight:900;display:flex;align-items:center;gap:.45rem}
.soc-side-actions{display:flex;align-items:center;gap:.25rem}
.soc-ico{width:2.2rem;height:2.2rem;border:0;border-radius:.55rem;background:transparent;cursor:pointer;color:inherit;display:inline-flex;align-items:center;justify-content:center}
.soc-search{margin:0 .85rem .55rem;display:flex;align-items:center;gap:.5rem;border-radius:.55rem;padding:.5rem .7rem}
.soc-search input{flex:1;min-width:0;border:0;background:transparent;outline:none;font:inherit;font-size:.84rem;color:inherit}
.soc-inbox-list{flex:1;min-height:0;overflow-y:auto;padding:0 .35rem .5rem}
.soc-inbox-item{display:flex;gap:.65rem;align-items:center;padding:.65rem .75rem;border-radius:.65rem;cursor:pointer;border:0;width:100%;text-align:left;background:transparent;color:inherit;font:inherit}
.soc-inbox-item:hover,.soc-inbox-item.is-on{background:rgba(255,255,255,.08)}
.soc-inbox-item .av{width:2.35rem;height:2.35rem;border-radius:999px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;font-weight:900;font-size:.72rem}
.soc-inbox-item .meta{min-width:0;flex:1}
.soc-inbox-item .meta .n{font-weight:800;font-size:.86rem;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.soc-inbox-item .meta .p{font-size:.74rem;opacity:.72;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.soc-inbox-item .badge{min-width:1.1rem;height:1.1rem;border-radius:999px;background:#ef4444;color:#fff;font-size:.62rem;font-weight:900;display:inline-flex;align-items:center;justify-content:center;padding:0 .25rem}
.soc-main{display:flex;flex-direction:column;min-width:0;min-height:0}
.soc-thread-head{display:flex;align-items:center;justify-content:space-between;padding:.75rem 1rem;border-bottom:1px solid rgba(255,255,255,.08)}
.soc-thread-head-left{display:flex;align-items:center;gap:.55rem;min-width:0}
.soc-thread-head h3{margin:0;font-size:.95rem;font-weight:800}
.soc-thread-sub{margin:0;font-size:.72rem;opacity:.7}
.soc-av{width:2.35rem;height:2.35rem;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;font-weight:900;font-size:.72rem;flex-shrink:0}
.soc-inbox-thread{flex:1;min-height:0;overflow-y:auto;padding:1rem;display:flex;flex-direction:column;gap:.45rem}
.soc-bubble{max-width:78%;padding:.45rem .65rem;border-radius:.75rem;font-size:.86rem;line-height:1.45;word-break:break-word}
.soc-bubble.in{align-self:flex-start;background:rgba(255,255,255,.12)}
.soc-bubble.out{align-self:flex-end;background:rgba(59,130,246,.35)}
.soc-photo,.soc-card img{display:block;width:100%;max-width:220px;border-radius:.55rem;margin:.3rem 0}
.soc-cta{display:flex;align-items:center;justify-content:center;margin-top:.35rem;padding:.4rem .6rem;border-radius:.5rem;background:rgba(255,255,255,.2);color:inherit;font-weight:800;font-size:.78rem;text-decoration:none}
.soc-copy{white-space:pre-wrap}
.soc-cards{display:flex;gap:.5rem;overflow-x:auto;max-width:100%}
.soc-card{flex:0 0 168px;width:168px;max-width:168px;margin-top:.35rem;border-radius:.55rem;overflow:hidden;background:rgba(255,255,255,.16)}
.soc-card b{display:block;padding:.3rem .45rem 0;font-size:.76rem;white-space:pre-wrap}
.soc-audio{display:flex;align-items:center;gap:.45rem}
.soc-audio button{width:2rem;height:2rem;border:0;border-radius:50%;cursor:pointer}
@media(max-width:820px){.soc-bubble{max-width:92%}.soc-bubble.has-cards{max-width:100%}.soc-photo{max-width:100%}.soc-card{flex-basis:68vw;width:68vw;max-width:220px}.soc-cta{width:100%;box-sizing:border-box}}
.soc-empty{text-align:center;opacity:.65;font-size:.88rem;padding:2rem 1rem}
.soc-composer{display:flex;align-items:center;gap:.45rem;padding:.65rem .85rem;border-top:1px solid rgba(255,255,255,.08)}
.soc-composer input{flex:1;border:0;border-radius:999px;padding:.55rem .85rem;outline:none;font:inherit}
.soc-send{width:2.4rem;height:2.4rem;border:0;border-radius:999px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;color:#fff}
.soc-send:disabled{opacity:.45;cursor:default}
.soc-mob-back{display:none;border:0;background:transparent;color:inherit;cursor:pointer;font-size:1rem}
.soc-tiktok{background:#0f0f0f;color:#f5f5f5}
.soc-tiktok .soc-side{background:#121212}
.soc-tiktok .soc-search{background:#1f1f1f}
.soc-tiktok .soc-side-head h2 i{color:#fe2c55}
.soc-tiktok .soc-av,.soc-tiktok .soc-inbox-item .av{background:linear-gradient(135deg,#25f4ee,#fe2c55);color:#000}
.soc-tiktok .soc-composer input{background:#1f1f1f;color:#fff}
.soc-tiktok .soc-send{background:#fe2c55}
.soc-instagram{background:#fafafa;color:#111}
.soc-instagram .soc-side{background:#fff;border-right-color:#efefef}
.soc-instagram .soc-search{background:#efefef}
.soc-instagram .soc-inbox-item:hover,.soc-instagram .soc-inbox-item.is-on{background:#f3f4f6}
.soc-instagram .soc-av,.soc-instagram .soc-inbox-item .av{background:linear-gradient(135deg,#fd5949,#d6249f,#285aeb);color:#fff}
.soc-instagram .soc-bubble.in{background:#efefef;color:#111}
.soc-instagram .soc-bubble.out{background:#0095f6;color:#fff}
.soc-instagram .soc-composer input{background:#efefef}
.soc-instagram .soc-send{background:#0095f6}
.soc-instagram .soc-thread-head,.soc-instagram .soc-composer{border-color:#efefef}
.soc-messenger{background:#fff;color:#050505}
.soc-messenger .soc-side{background:#f0f2f5;border-right-color:#e4e6eb}
.soc-messenger .soc-search{background:#e4e6eb}
.soc-messenger .soc-inbox-item:hover,.soc-messenger .soc-inbox-item.is-on{background:#e4e6eb}
.soc-messenger .soc-av,.soc-messenger .soc-inbox-item .av{background:#0084ff;color:#fff}
.soc-messenger .soc-bubble.in{background:#e4e6eb;color:#050505}
.soc-messenger .soc-bubble.out{background:#0084ff;color:#fff}
.soc-messenger .soc-composer input{background:#f0f2f5}
.soc-messenger .soc-send{background:#0084ff}
.soc-messenger .soc-thread-head,.soc-messenger .soc-composer{border-color:#e4e6eb}
@media(max-width:900px){.soc-app{grid-template-columns:1fr}.soc-app.is-thread-open .soc-side{display:none}.soc-mob-back{display:inline-flex}}
</style>
<section id="view-<?= htmlspecialchars($socPlatform) ?>" class="soc-view">
  <div class="soc-app soc-<?= htmlspecialchars($socPlatform) ?>" data-soc-platform="<?= htmlspecialchars($socPlatform) ?>">
    <aside class="soc-side">
      <div class="soc-side-head">
        <h2><i class="<?= htmlspecialchars($m['ico']) ?>"></i> <?= htmlspecialchars($m['title']) ?></h2>
        <div class="soc-side-actions">
          <button type="button" class="soc-ico soc-refresh" title="Actualiser"><i class="fa-solid fa-rotate"></i></button>
          <button type="button" class="soc-ico soc-back" title="Retour"><i class="fa-solid fa-xmark"></i></button>
        </div>
      </div>
      <div class="soc-search">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="search" class="soc-inbox-search" placeholder="Rechercher" autocomplete="off" />
      </div>
      <div class="soc-inbox-list"><div class="soc-empty">Chargement des messages…</div></div>
    </aside>
    <div class="soc-main">
      <div class="soc-thread-head">
        <div class="soc-thread-head-left">
          <button type="button" class="soc-mob-back" title="Discussions"><i class="fa-solid fa-arrow-left"></i></button>
          <div class="soc-av"><?= htmlspecialchars($m['av']) ?></div>
          <div>
            <h3 class="soc-thread-title">Sélectionnez une conversation</h3>
            <p class="soc-thread-sub"><?= htmlspecialchars($m['title']) ?> · Paisible Fly</p>
          </div>
        </div>
      </div>
      <div class="soc-inbox-thread"><div class="soc-empty">Sélectionnez une conversation</div></div>
      <p class="soc-empty" id="soc-send-status" hidden style="padding:.35rem .85rem;margin:0;text-align:left;opacity:1;font-size:.75rem;font-weight:700"></p>
      <div class="soc-composer">
        <input type="text" class="soc-composer-input" placeholder="Sélectionnez une conversation…" disabled />
        <button type="button" class="soc-send" disabled><i class="fa-solid fa-paper-plane"></i></button>
      </div>
    </div>
  </div>
</section>
<script>
(function () {
  var platform = <?= json_encode($socPlatform) ?>;
  var cache = { conversations: [], messages: [], connected: false };
  var selected = '';
  var app = document.querySelector('.soc-app[data-soc-platform="' + platform + '"]');
  function escHtml(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function ajaxUrl(){ return window.location.pathname || '/' + platform + '.php'; }
  function parseJsonLoose(text) {
    var raw = String(text || '').replace(/^\uFEFF/, '').trim();
    if (!raw) return null;
    try { return JSON.parse(raw); } catch (_) {}
    var a = raw.indexOf('{'), b = raw.lastIndexOf('}');
    if (a >= 0 && b > a) { try { return JSON.parse(raw.slice(a, b + 1)); } catch (_) {} }
    return null;
  }
  async function postSoc(action, fields) {
    var fd = new FormData();
    fd.append('ajax', action);
    Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k] == null ? '' : String(fields[k])); });
    var res = await fetch(ajaxUrl(), { method:'POST', body:fd, credentials:'same-origin', cache:'no-store', headers:{ Accept:'application/json' } });
    return parseJsonLoose(await res.text()) || { success:false, message:'Réponse invalide' };
  }
  function initials(name, fallback) {
    var n = String(name || '').replace(/[^A-Za-zÀ-ÿ0-9]/g, ' ').trim();
    if (!n) return fallback || '??';
    return n.split(/\s+/).slice(0, 2).map(function (p) { return p.charAt(0).toUpperCase(); }).join('') || fallback;
  }
  function fmtTime(raw) {
    if (!raw) return '';
    var d = new Date(raw);
    if (isNaN(d.getTime())) return String(raw).replace('T', ' ').slice(11, 16);
    return d.toLocaleTimeString('fr-FR', { hour:'2-digit', minute:'2-digit' });
  }
  function paintInbox(data) {
    if (!app || !data) return;
    cache = data;
    var list = app.querySelector('.soc-inbox-list');
    if (!list) return;
    var searchEl = app.querySelector('.soc-inbox-search');
    var q = String((searchEl && searchEl.value) || '').trim().toLowerCase();
    var convs = data.conversations || [];
    if (q) convs = convs.filter(function (c) {
      return (String(c.name||'')+' '+String(c.peer_id||'')+' '+String(c.last_body||'')).toLowerCase().indexOf(q) >= 0;
    });
    if (!data.connected && !convs.length) {
      list.innerHTML = '<div class="soc-empty">Compte non connecté.<br>' + (platform === 'messenger' ? 'Ouvrez Paramètres → API → Messenger pour lier la page.' : 'Liez le compte dans Paramètres → Intégrations.') + '</div>';
      paintThread('');
      return;
    }
    if (!convs.length) {
      var emptyLead = platform === 'tiktok'
        ? 'Aucun message pour l’instant.<br>Cliquez sur Actualiser pour synchroniser TikTok.'
        : (platform === 'messenger'
          ? 'Aucun message Messenger pour l’instant.<br>Écrivez à la page Facebook : la discussion s’affiche ici.'
          : 'Aucun message pour l’instant.');
      var hint = data.hint ? ('<br><span style="display:block;margin-top:.55rem;font-size:.82rem">' + escHtml(String(data.hint)) + '</span>') : '';
      list.innerHTML = '<div class="soc-empty">' + emptyLead + hint + '</div>';
      paintThread(selected);
      return;
    }
    list.innerHTML = convs.map(function (c) {
      var id = String(c.peer_id || '');
      var name = String(c.name || id);
      var unread = parseInt(c.unread, 10) || 0;
      var tm = fmtTime(c.last_at || '');
      return '<button type="button" class="soc-inbox-item' + (id === selected ? ' is-on' : '') + '" data-soc-peer="' + escHtml(id) + '">'
        + '<span class="av">' + escHtml(initials(name, platform.slice(0,2).toUpperCase())) + '</span>'
        + '<span class="meta"><span class="n">' + escHtml(name) + '</span><span class="p">' + escHtml(c.last_body || '') + (tm ? ' · ' + escHtml(tm) : '') + '</span></span>'
        + (unread > 0 ? '<span class="badge">' + unread + '</span>' : '') + '</button>';
    }).join('');
    list.querySelectorAll('[data-soc-peer]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        selected = btn.getAttribute('data-soc-peer') || '';
        var conv = (cache.conversations || []).find(function (c) { return String(c.peer_id || '') === String(selected); });
        if (conv && (parseInt(conv.unread, 10) || 0) > 0) {
          conv.unread = (parseInt(conv.unread, 10) || 0) - 1;
          if (window.pfAdminDropChannel) window.pfAdminDropChannel(platform);
        }
        app.classList.add('is-thread-open');
        paintInbox(cache);
        paintThread(selected);
        postSoc('social_mark_read', { platform: platform, peer_id: selected }).catch(function () {});
      });
    });
    if (selected) paintThread(selected);
  }
  function socBtnLabel(url) {
    var u = String(url || '').toLowerCase();
    if (u.indexOf('rendez-vous') >= 0) return 'Rendez-vous';
    if (u.indexOf('bourse') >= 0 || u.indexOf('verification-etudiant') >= 0) return 'Bourse';
    if (u.indexOf('voyage') >= 0) return 'Voyage';
    if (u.indexOf('offre') >= 0) return 'Voir l’offre';
    if (/\.pdf(\?|$)/i.test(u)) return 'Document';
    return 'Ouvrir';
  }
  function socRich(m) {
    var body = String(m.body || '');
    var buttons = Array.isArray(m.buttons) ? m.buttons.slice() : [];
    var cards = Array.isArray(m.cards) ? m.cards : [];
    var images = [];
    var seen = {};
    function socIsImg(url) { return /^https?:\/\//i.test(url) && /\.(jpe?g|png|gif|webp)(\?|$)/i.test(url); }
    function socAddImg(url) {
      url = String(url || '').trim();
      if (!/^https?:\/\//i.test(url) || seen[url]) return;
      seen[url] = true;
      images.push(url);
    }
    if (String(m.media_kind || '') === 'image' || socIsImg(m.media_url)) socAddImg(m.media_url);
    body = body.replace(/https?:\/\/[^\s<>"']+/gi, function (raw) {
      var url = String(raw || '').replace(/[.,;:!?)]+$/, '');
      if (seen[url]) return '';
      if (/\.(jpe?g|png|gif|webp)(\?|$)/i.test(url)) { socAddImg(url); return ''; }
      seen[url] = true;
      if (/\.(mp3|ogg|opus|m4a)(\?|$)/i.test(url)) return '';
      buttons.push({ label: socBtnLabel(url), url: url });
      return '';
    });
    body = body.replace(/\s*\[WA_CARDS:[^\]]*\]/g, '').replace(/\s*\[image\]\s*/ig, '');
    buttons = buttons.filter(function (b) {
      var act = String((b && b.action) || '').toLowerCase();
      var img = String((b && (b.image || b.image_url)) || '').trim();
      if (act === 'show_image') { socAddImg(img || (b && b.url)); return false; }
      return true;
    });
    var voice = String(m.media_kind || '') === 'audio';
    var html = voice ? '<div class="soc-audio"><button type="button" data-audio="' + escHtml(String(m.media_url || '')) + '" aria-label="Écouter">▶</button><span>Note vocale</span></div>' : '';
    images.forEach(function (url) { html += '<img class="soc-photo" src="' + escHtml(url) + '" alt="">'; });
    if (body) html += '<span class="soc-copy">' + escHtml(body).replace(/\*([^*\n]{1,240})\*/g, '<strong>$1</strong>').replace(/_([^_\n]{1,240})_/g, '<em>$1</em>').replace(/~([^~\n]{1,240})~/g, '<s>$1</s>') + '</span>';
    if (cards.length) {
      html += '<div class="soc-cards">';
      cards.forEach(function (c) {
        var img = String((c && (c.image || c.image_url)) || '');
        var title = String((c && c.title) || '');
        var btn = String((c && (c.button || c.label)) || '');
        var curl = String((c && (c.url || c.link)) || '').trim();
        html += '<div class="soc-card">';
        if (/^https?:\/\//i.test(img)) html += '<img src="' + escHtml(img) + '" alt="">';
        if (title) html += '<b>' + escHtml(title) + '</b>';
        if (btn) {
          html += /^https?:\/\//i.test(curl)
            ? '<a class="soc-cta" href="' + escHtml(curl) + '" target="_blank" rel="noopener">' + escHtml(btn) + '</a>'
            : '<span class="soc-cta">' + escHtml(btn) + '</span>';
        }
        html += '</div>';
      });
      html += '</div>';
    }
    buttons.forEach(function (b) {
      var label = String((b && (b.label || b.title || b.display_text || b.text)) || '').trim();
      var url = String((b && (b.url || b.link)) || '').trim();
      if (!label && url) label = socBtnLabel(url);
      if (!label) return;
      html += /^https?:\/\//i.test(url)
        ? '<a class="soc-cta" href="' + escHtml(url) + '" target="_blank" rel="noopener">' + escHtml(label) + '</a>'
        : '<span class="soc-cta">' + escHtml(label) + '</span>';
    });
    return html;
  }
  function paintThread(peerId) {
    if (!app) return;
    var conv = (cache.conversations || []).find(function (c) { return String(c.peer_id || '') === String(peerId || ''); });
    var title = conv ? String(conv.name || conv.peer_id || '') : '';
    var titleEl = app.querySelector('.soc-thread-title');
    var subEl = app.querySelector('.soc-thread-sub');
    var avEl = app.querySelector('.soc-av');
    var box = app.querySelector('.soc-inbox-thread');
    var input = app.querySelector('.soc-composer-input');
    var sendBtn = app.querySelector('.soc-send');
    if (titleEl) titleEl.textContent = title || 'Sélectionnez une conversation';
    if (avEl) avEl.textContent = initials(title, platform.slice(0,2).toUpperCase());
    if (subEl) subEl.textContent = peerId ? (platform.charAt(0).toUpperCase() + platform.slice(1) + ' · ' + peerId) : (<?= json_encode($m['title']) ?> + ' · Paisible Fly');
    if (!box) return;
    if (!peerId) {
      box.innerHTML = '<div class="soc-empty">Sélectionnez une conversation</div>';
      if (input) { input.disabled = true; input.placeholder = 'Sélectionnez une conversation…'; }
      if (sendBtn) sendBtn.disabled = true;
      return;
    }
    var msgs = (cache.messages || []).filter(function (m) { return String(m.peer_id || m.from || '') === String(peerId); });
    if (!msgs.length) box.innerHTML = '<div class="soc-empty">Pas encore de messages</div>';
    else {
      box.innerHTML = msgs.map(function (m) {
        var dir = String(m.direction || 'in') === 'out' ? 'out' : 'in';
        var tm = fmtTime(m.created_at || '');
        var inner = socRich(m);
        return '<div class="soc-bubble ' + dir + (inner.indexOf('soc-cards') >= 0 ? ' has-cards' : '') + '">' + inner + (tm ? '<div style="font-size:.68rem;opacity:.65;margin-top:.2rem">' + escHtml(tm) + '</div>' : '') + '</div>';
      }).join('');
      box.scrollTop = box.scrollHeight;
      if (!box._audio) {
        box._audio = true;
        box.addEventListener('click', function (e) {
          var btn = e.target.closest ? e.target.closest('[data-audio]') : null;
          if (!btn) return;
          var url = btn.getAttribute('data-audio') || '';
          if (!url) return;
          var audio = btn._audio || new Audio(url);
          btn._audio = audio;
          if (audio.paused) audio.play(); else audio.pause();
        });
      }
    }
    var canSend = !!cache.connected && (platform === 'messenger' || platform === 'instagram') && !!peerId;
    if (input) {
      input.disabled = !canSend;
      input.placeholder = canSend ? ('Répondre sur ' + platform.charAt(0).toUpperCase() + platform.slice(1) + '…') : (platform === 'tiktok' ? 'Réponse TikTok bientôt' : 'Connectez le compte');
    }
    if (sendBtn) sendBtn.disabled = !canSend;
  }
  var socBusy = false;
  async function loadPlatform(force) {
    if (socBusy) return;
    if (!force && document.hidden) return;
    socBusy = true;
    var fields = { platform: platform };
    if (platform === 'tiktok' && force) fields.sync = '1';
    if (force) fields.force = '1';
    try {
      var data = await postSoc('social_inbox', fields);
      if (data && data.success !== false) paintInbox(data);
      else paintInbox({ connected:true, conversations:[], messages:[], hint: (data && data.message) || 'Chargement impossible.' });
    } finally {
      socBusy = false;
    }
  }
  function sendStatus(msg, ok) {
    var el = document.getElementById('soc-send-status');
    if (!el) return;
    el.hidden = !msg;
    el.textContent = msg || '';
    el.style.color = ok === false ? '#be123c' : '#047857';
  }
  async function sendNow() {
    var input = app.querySelector('.soc-composer-input');
    var sendBtn = app.querySelector('.soc-send');
    var text = input ? String(input.value || '').trim() : '';
    if (!text || !selected || !sendBtn || sendBtn.disabled) return;
    sendBtn.disabled = true;
    sendStatus('Envoi…', true);
    try {
      var res = await postSoc('meta_page_send', {
        platform: platform,
        peer_id: selected,
        text: text,
        text_b64: btoa(unescape(encodeURIComponent(text)))
      });
      if (res && res.success) { if (input) input.value = ''; sendStatus('Envoyé.', true); loadPlatform(true); }
      else sendStatus((res && res.message) || 'Envoi impossible.', false);
    } catch (_) { sendStatus('Erreur réseau.', false); }
    finally { if (sendBtn) sendBtn.disabled = false; }
  }
  app.querySelector('.soc-refresh').addEventListener('click', function () { loadPlatform(true); });
  app.querySelector('.soc-back').addEventListener('click', function () { window.location.href = '/messages.php'; });
  app.querySelector('.soc-mob-back').addEventListener('click', function () {
    selected = '';
    app.classList.remove('is-thread-open');
    paintInbox(cache);
    paintThread('');
  });
  app.querySelector('.soc-inbox-search').addEventListener('input', function () { paintInbox(cache); });
  app.querySelector('.soc-send').addEventListener('click', sendNow);
  app.querySelector('.soc-composer-input').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); sendNow(); }
  });
  loadPlatform(true);
})();
</script>
<?php require dirname(__DIR__) . '/layout/footer.php';
