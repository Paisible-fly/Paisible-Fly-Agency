<?php
/**
 * Agent AI (Keyna) — mêmes conversations que admin.php (PfAgentInbox).
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax !== '') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $root = pf_sub_site_root();
    $file = $root . '/includes/PfAgentInbox.php';
    if (!is_file($file)) {
        echo json_encode(array('success' => false, 'message' => 'PfAgentInbox introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once $file;
    $cfgLocal = isset($cfg) && is_array($cfg) ? $cfg : array();
    $who = trim((string) ($_SESSION['pf_admin_name'] ?? 'Conseiller'));
    if ($who === '') {
        $who = 'Conseiller';
    }
    try {
        if ($ajax === 'agentai_inbox') {
            echo json_encode(PfAgentInbox::publicInbox($cfgLocal), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'agentai_inbox_read') {
            PfAgentInbox::markRead(trim((string) ($_POST['visitor_id'] ?? '')), $cfgLocal);
            echo json_encode(array('success' => true), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'agentai_watch') {
            PfAgentInbox::touchAgentWatch(trim((string) ($_POST['visitor_id'] ?? '')), $who, $cfgLocal);
            echo json_encode(array('success' => true), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'agentai_unwatch') {
            PfAgentInbox::clearAgentWatch(trim((string) ($_POST['visitor_id'] ?? '')), $cfgLocal);
            echo json_encode(array('success' => true), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'agentai_inbox_mark') {
            $vid = trim((string) ($_POST['visitor_id'] ?? ''));
            $st = strtolower(trim((string) ($_POST['status'] ?? '')));
            if ($st === 'treated') {
                echo json_encode(array('success' => PfAgentInbox::markTreated($vid, $cfgLocal)), JSON_UNESCAPED_UNICODE);
            } elseif ($st === 'transferred') {
                echo json_encode(array('success' => PfAgentInbox::markTransferred($vid, '', $cfgLocal)), JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(array('success' => false, 'message' => 'Statut invalide.'), JSON_UNESCAPED_UNICODE);
            }
            exit;
        }
        if ($ajax === 'agentai_inbox_reply') {
            echo json_encode(PfAgentInbox::humanReply(
                trim((string) ($_POST['visitor_id'] ?? '')),
                (string) ($_POST['message'] ?? ''),
                $who,
                $cfgLocal
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Action inconnue.'), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$pageTitle = 'Agent AI';
$pageSub = 'Keyna · assistance.php';
$pageNav = 'messages';
$pageMsgChannel = 'agentai';
$pageWa = true;
require __DIR__ . '/layout/header.php';
?>
<style>
body.pf-wa-focus #admin-sidebar,body.pf-wa-focus #sidebar-veil{display:none!important}
body.pf-wa-focus .app-content{padding:0!important;overflow:hidden}
body.pf-wa-focus .app-wrap{display:block}
#view-keyna{height:calc(100vh - 72px)}
.wa-app{--wa-bg:#111b21;--wa-panel:#111b21;--wa-chat-bg:#0b141a;--wa-elev:#202c33;--wa-elev-2:#2a3942;--wa-green:#38bdf8;--wa-green-deep:#0e7490;--wa-text:#e9edef;--wa-muted:#8696a0;--wa-border:#222d34;display:grid;grid-template-columns:4rem 22rem 1fr;height:100%;background:var(--wa-bg);color:var(--wa-text)}
.wa-rail{background:#122229;display:flex;flex-direction:column;align-items:center;padding:.65rem 0;gap:.35rem;border-right:1px solid var(--wa-border)}
.wa-rail-btn{width:2.55rem;height:2.55rem;border:0;border-radius:.75rem;background:transparent;color:var(--wa-muted);cursor:pointer;display:inline-flex;align-items:center;justify-content:center;position:relative}
.wa-rail-btn.is-on,.wa-rail-btn:hover{background:var(--wa-elev);color:var(--wa-text)}
.wa-rail-badge{position:absolute;top:.15rem;right:.05rem;min-width:1.05rem;height:1.05rem;border-radius:999px;background:var(--wa-green);color:#111;font-size:.58rem;font-weight:900;display:inline-flex;align-items:center;justify-content:center}
.wa-rail-spacer{flex:1}
.wa-side{display:flex;flex-direction:column;min-width:0;min-height:0;border-right:1px solid var(--wa-border)}
.wa-side-head{display:flex;align-items:center;justify-content:space-between;padding:.85rem 1rem .55rem}
.wa-side-head h2{margin:0;font-size:1.2rem;font-weight:800;display:flex;align-items:center;gap:.45rem}
.wa-side-head h2 i{color:#38bdf8}
.wa-ico{width:2.2rem;height:2.2rem;border:0;border-radius:.55rem;background:transparent;color:var(--wa-muted);cursor:pointer;display:inline-flex;align-items:center;justify-content:center}
.wa-search{margin:0 .85rem .55rem;display:flex;align-items:center;gap:.5rem;background:var(--wa-elev);border-radius:.55rem;padding:.5rem .7rem}
.wa-search input{flex:1;border:0;background:transparent;color:var(--wa-text);outline:none}
.wa-filters{display:flex;flex-wrap:wrap;gap:.35rem;padding:0 .85rem .65rem}
.wa-filter{border:0;border-radius:999px;padding:.28rem .7rem;cursor:pointer;background:var(--wa-elev);color:var(--wa-muted);font-weight:750;font-size:.74rem}
.wa-filter.is-on{background:var(--wa-green);color:#0b3d6e}
.wa-inbox-list{flex:1;overflow:auto}
.wa-inbox-item{width:100%;text-align:left;border:0;border-bottom:1px solid rgba(134,150,160,.12);background:transparent;color:inherit;padding:.7rem .85rem;cursor:pointer;display:flex;align-items:center;gap:.7rem;font:inherit}
.wa-inbox-item.is-on{background:#2a3942;box-shadow:inset 3px 0 0 var(--wa-green)}
.wa-inbox-item.is-transfer{box-shadow:inset 3px 0 0 #fbbf24}
.wa-av{width:3rem;height:3rem;border-radius:999px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;font-weight:850;color:#fff;background:linear-gradient(135deg,#38bdf8,#0e7490)}
.wa-inbox-item .meta{min-width:0;flex:1}
.wa-inbox-item .row1{display:flex;justify-content:space-between;gap:.5rem}
.wa-inbox-item .nm{font-weight:750;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wa-inbox-item .tm{font-size:.68rem;color:var(--wa-muted)}
.wa-inbox-item .pv{color:var(--wa-muted);font-size:.78rem;margin-top:.15rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wa-unread{display:inline-flex;min-width:1.15rem;height:1.15rem;border-radius:999px;padding:0 .28rem;background:var(--wa-green);color:#111;font-size:.65rem;font-weight:900;margin-left:.35rem;align-items:center;justify-content:center}
.keyna-tag{display:inline-block;margin-left:.35rem;font-size:.62rem;font-weight:800;border-radius:999px;padding:.1rem .4rem;vertical-align:middle}
.keyna-tag.is-transfer{background:#fbbf24;color:#111}
.keyna-tag.is-treated{background:#34d399;color:#064e3b}
.wa-main{display:flex;flex-direction:column;min-width:0;min-height:0}
.wa-thread-head{display:flex;align-items:center;justify-content:space-between;padding:.65rem 1rem;background:var(--wa-elev);border-bottom:1px solid var(--wa-border)}
.wa-thread-head-left{display:flex;align-items:center;gap:.65rem;min-width:0}
.wa-thread-head h3{margin:0;font-size:.95rem;font-weight:750}
.wa-thread-head .sub{margin:.1rem 0 0;font-size:.72rem;color:var(--wa-muted)}
.wa-thread-head .sub.is-on{color:#38bdf8;font-weight:800}
.wa-inbox-thread{flex:1;overflow:auto;padding:1rem;display:flex;flex-direction:column;gap:.35rem}
.wa-inbox-empty{margin:auto;text-align:center;color:var(--wa-muted);padding:2rem}
.wa-day{align-self:center;padding:.28rem .7rem;border-radius:.45rem;background:var(--wa-elev);color:var(--wa-muted);font-size:.72rem}
.wa-bubble{max-width:min(72%,34rem);padding:.45rem .65rem .3rem;border-radius:.55rem;font-size:.9rem;word-break:break-word}
.wa-bubble.in{align-self:flex-start;background:var(--wa-elev)}
.wa-bubble.out{align-self:flex-end;background:var(--wa-green-deep)}
.wa-bubble .who{font-size:.65rem;font-weight:800;color:#7dd3fc;margin-bottom:.15rem}
.wa-bubble .tm{display:flex;justify-content:flex-end;font-size:.65rem;opacity:.6;margin-top:.2rem}
.wa-composer{display:flex;align-items:center;gap:.45rem;padding:.55rem .75rem;background:var(--wa-elev)}
.wa-composer input{flex:1;border:0;border-radius:.55rem;background:var(--wa-elev-2);color:var(--wa-text);padding:.7rem .9rem;outline:none}
.wa-send-btn{width:2.5rem;height:2.5rem;border:0;border-radius:999px;background:#38bdf8;color:#0b3d6e;cursor:pointer}
.wa-send-btn:disabled{opacity:.45}
.wa-act{border:0;border-radius:.6rem;padding:.4rem .65rem;font-size:.72rem;font-weight:800;cursor:pointer;margin-left:.3rem}
.wa-act-tr{background:#fbbf24;color:#111}
.wa-act-ok{background:#34d399;color:#064e3b}
.wa-mob-back{display:none}
@media(max-width:900px){.wa-app{grid-template-columns:1fr}.wa-rail{display:none}.wa-app.is-thread-open .wa-side{display:none}.wa-mob-back{display:inline-flex}}
</style>
<section id="view-keyna">
  <div class="wa-app" id="keyna-app">
    <aside class="wa-rail">
      <button type="button" class="wa-rail-btn is-on"><i class="fa-solid fa-comments"></i><span class="wa-rail-badge" id="keyna-rail-unread" hidden>0</span></button>
      <button type="button" class="wa-rail-btn" id="keyna-inbox-refresh"><i class="fa-solid fa-rotate"></i></button>
      <div class="wa-rail-spacer"></div>
      <button type="button" class="wa-rail-btn" id="keyna-app-back"><i class="fa-solid fa-arrow-left"></i></button>
    </aside>
    <aside class="wa-side">
      <div class="wa-side-head">
        <h2><i class="fa-solid fa-robot"></i> Agent AI</h2>
        <div>
          <button type="button" class="wa-ico" id="keyna-side-refresh"><i class="fa-solid fa-rotate"></i></button>
          <button type="button" class="wa-ico" id="keyna-app-back-side"><i class="fa-solid fa-xmark"></i></button>
        </div>
      </div>
      <div class="wa-search"><i class="fa-solid fa-magnifying-glass"></i><input type="search" id="keyna-inbox-search" placeholder="Rechercher un client" autocomplete="off" /></div>
      <div class="wa-filters">
        <button type="button" class="wa-filter is-on" data-keyna-filter="all">Toutes</button>
        <button type="button" class="wa-filter" data-keyna-filter="unread">Non lues <span id="keyna-filter-unread-n"></span></button>
        <button type="button" class="wa-filter" data-keyna-filter="transferred">Transfert <span id="keyna-filter-transfer-n"></span></button>
        <button type="button" class="wa-filter" data-keyna-filter="treated">Traité <span id="keyna-filter-treated-n"></span></button>
      </div>
      <div class="wa-inbox-list" id="keyna-inbox-list"><div class="wa-inbox-empty">Chargement des clients…</div></div>
    </aside>
    <div class="wa-main">
      <div class="wa-thread-head">
        <div class="wa-thread-head-left">
          <button type="button" class="wa-ico wa-mob-back" id="keyna-mob-back"><i class="fa-solid fa-arrow-left"></i></button>
          <div class="wa-av" id="keyna-thread-av">AI</div>
          <div>
            <h3 id="keyna-thread-title">Sélectionnez une conversation</h3>
            <p class="sub" id="keyna-thread-sub">Keyna Lundvall · Paisible Fly</p>
          </div>
        </div>
        <div>
          <button type="button" class="wa-act wa-act-tr" id="keyna-mark-tr">Transfert</button>
          <button type="button" class="wa-act wa-act-ok" id="keyna-mark-ok">Traité</button>
        </div>
      </div>
      <div class="wa-inbox-thread" id="keyna-inbox-thread"><div class="wa-inbox-empty">Sélectionnez une conversation</div></div>
      <p id="keyna-notice" hidden style="margin:0;padding:.4rem .85rem;font-size:.78rem;font-weight:700;color:#fbbf24"></p>
      <div class="wa-composer">
        <input type="text" id="keyna-composer-input" placeholder="Écrire à ce client" disabled />
        <button type="button" class="wa-send-btn" id="keyna-send" disabled><i class="fa-solid fa-paper-plane"></i></button>
      </div>
    </div>
  </div>
</section>
<script>
(function () {
  var inboxCache = { conversations: [], messages: [] };
  var selectedId = '';
  function $(id){ return document.getElementById(id); }
  function escHtml(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  async function postKn(action, fields) {
    var fd = new FormData();
    fd.append('ajax', action);
    Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k] == null ? '' : String(fields[k])); });
    var res = await fetch(window.location.pathname || '/agent-ai.php', { method:'POST', body:fd, credentials:'same-origin' });
    var t = await res.text();
    try { return JSON.parse(t); } catch (_) { var a=t.indexOf('{'), b=t.lastIndexOf('}'); if (a>=0&&b>a) try { return JSON.parse(t.slice(a,b+1)); } catch(e){} return { success:false }; }
  }
  function initials(name) {
    var n = String(name||'').replace(/[^A-Za-zÀ-ÿ0-9]/g,' ').trim();
    if (!n) return 'CL';
    return n.split(/\s+/).slice(0,2).map(function(p){ return p.charAt(0).toUpperCase(); }).join('') || 'CL';
  }
  function fmtTime(raw) {
    if (!raw) return '';
    var d = new Date(raw);
    if (isNaN(d.getTime())) return String(raw).replace('T',' ').slice(11,16);
    return d.toLocaleTimeString('fr-FR', { hour:'2-digit', minute:'2-digit' });
  }
  function convName(c) {
    var p = (c && c.profile && typeof c.profile === 'object') ? c.profile : {};
    return String(p.nom || (c && c.name) || '').trim() || 'Visiteur';
  }
  function presenceLabel(conv) {
    if (conv && conv.online) return 'En ligne';
    var raw = (conv && (conv.last_seen || conv.last_at)) || '';
    if (!raw) return 'Hors ligne';
    var d = new Date(raw);
    if (isNaN(d.getTime())) return 'Hors ligne';
    var tm = d.toLocaleTimeString('fr-FR', { hour:'2-digit', minute:'2-digit' });
    if (d.toDateString() === new Date().toDateString()) return 'Dernière connexion · ' + tm;
    return 'Dernière connexion · ' + d.toLocaleDateString('fr-FR', { day:'numeric', month:'short' }) + ' · ' + tm;
  }
  function paintInbox(data) {
    inboxCache = data || { conversations: [], messages: [] };
    var list = $('keyna-inbox-list');
    if (!list) return;
    var q = String(($('keyna-inbox-search') && $('keyna-inbox-search').value) || '').trim().toLowerCase();
    var filterBtn = document.querySelector('[data-keyna-filter].is-on');
    var filter = filterBtn ? (filterBtn.getAttribute('data-keyna-filter') || 'all') : 'all';
    var convs = inboxCache.conversations || [];
    if (filter === 'unread') convs = convs.filter(function (c) { return (parseInt(c.unread,10)||0) > 0; });
    else if (filter === 'transferred') convs = convs.filter(function (c) { return String(c.inbox_status||'') === 'transferred'; });
    else if (filter === 'treated') convs = convs.filter(function (c) { return String(c.inbox_status||'') === 'treated'; });
    if (q) convs = convs.filter(function (c) {
      var p = c.profile || {};
      return (convName(c)+' '+String(p.email||'')+' '+String(p.telephone||'')+' '+String(c.last_body||'')).toLowerCase().indexOf(q) >= 0;
    });
    var unreadTotal = (inboxCache.conversations||[]).reduce(function(n,c){ return n+(parseInt(c.unread,10)||0); },0);
    var transferTotal = (inboxCache.conversations||[]).filter(function(c){ return String(c.inbox_status||'')==='transferred'; }).length;
    var treatedTotal = (inboxCache.conversations||[]).filter(function(c){ return String(c.inbox_status||'')==='treated'; }).length;
    var badge = $('keyna-rail-unread');
    if (badge) { badge.hidden = unreadTotal<=0; badge.textContent = unreadTotal>99?'99+':String(unreadTotal); }
    if ($('keyna-filter-unread-n')) $('keyna-filter-unread-n').textContent = unreadTotal>0?String(unreadTotal):'';
    if ($('keyna-filter-transfer-n')) $('keyna-filter-transfer-n').textContent = transferTotal>0?String(transferTotal):'';
    if ($('keyna-filter-treated-n')) $('keyna-filter-treated-n').textContent = treatedTotal>0?String(treatedTotal):'';
    if (!convs.length) {
      var emptyMsg = 'Aucun client pour l’instant.';
      if (filter==='transferred') emptyMsg = 'Aucun transfert en attente.';
      else if (filter==='treated') emptyMsg = 'Aucun client traité.';
      else if (filter==='unread') emptyMsg = 'Aucune conversation non lue.';
      list.innerHTML = '<div class="wa-inbox-empty">'+emptyMsg+'</div>';
      if (!selectedId) paintThread('');
      return;
    }
    list.innerHTML = convs.map(function (c) {
      var id = String(c.visitor_id||'');
      var st = String(c.inbox_status||'');
      var unread = parseInt(c.unread,10)||0;
      var tag = st==='transferred' ? '<span class="keyna-tag is-transfer">Transfert</span>' : (st==='treated'?'<span class="keyna-tag is-treated">Traité</span>':'');
      return '<button type="button" class="wa-inbox-item'+(id===selectedId?' is-on':'')+(unread?' is-unread':'')+(st==='transferred'?' is-transfer':'')+'" data-keyna-id="'+escHtml(id)+'">'
        +'<span class="wa-av">'+escHtml(initials(convName(c)))+'</span>'
        +'<span class="meta"><span class="row1"><span class="nm">'+escHtml(convName(c))+tag+'</span><span class="tm">'+escHtml(fmtTime(c.last_at||''))+'</span></span>'
        +'<div class="pv">'+escHtml(c.last_body||'')+(unread?'<span class="wa-unread">'+unread+'</span>':'')+'</div></span></button>';
    }).join('');
    list.querySelectorAll('[data-keyna-id]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        selectedId = btn.getAttribute('data-keyna-id')||'';
        $('keyna-app').classList.add('is-thread-open');
        paintInbox(inboxCache);
        paintThread(selectedId);
        postKn('agentai_inbox_read', { visitor_id: selectedId });
        postKn('agentai_watch', { visitor_id: selectedId });
      });
    });
    if (selectedId) paintThread(selectedId);
  }
  function paintThread(vid) {
    var box = $('keyna-inbox-thread');
    var input = $('keyna-composer-input');
    var sendBtn = $('keyna-send');
    var conv = (inboxCache.conversations||[]).find(function (c) { return String(c.visitor_id||'')===String(vid||''); });
    var name = conv ? convName(conv) : '';
    $('keyna-thread-title').textContent = name || 'Sélectionnez une conversation';
    $('keyna-thread-sub').textContent = vid ? presenceLabel(conv) : 'Keyna Lundvall · Paisible Fly';
    $('keyna-thread-sub').classList.toggle('is-on', !!(vid && conv && conv.online));
    $('keyna-thread-av').textContent = vid ? initials(name||'CL') : 'AI';
    if (!vid) {
      box.innerHTML = '<div class="wa-inbox-empty">Sélectionnez une conversation</div>';
      if (input) { input.disabled = true; }
      if (sendBtn) sendBtn.disabled = true;
      return;
    }
    var msgs = (inboxCache.messages||[]).filter(function (m) { return String(m.visitor_id||'')===String(vid); });
    if (!msgs.length) box.innerHTML = '<div class="wa-inbox-empty">Pas encore de messages</div>';
    else {
      var lastDay = '';
      box.innerHTML = msgs.map(function (m) {
        var raw = String(m.created_at||'');
        var d = raw ? new Date(raw) : null;
        var dayLabel = d && !isNaN(d.getTime()) ? d.toLocaleDateString('fr-FR', { weekday:'long', day:'numeric', month:'long' }) : '';
        var dayHtml = '';
        if (dayLabel && dayLabel !== lastDay) {
          lastDay = dayLabel;
          var today = new Date().toLocaleDateString('fr-FR', { weekday:'long', day:'numeric', month:'long' });
          dayHtml = '<div class="wa-day">'+escHtml(dayLabel===today?'Aujourd’hui':dayLabel)+'</div>';
        }
        var tm = d && !isNaN(d.getTime()) ? d.toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}) : '';
        var actor = String(m.actor||'');
        var dir = String(m.direction||'in')==='out'?'out':'in';
        var who = actor==='ai' ? 'Keyna' : (actor==='human' ? String(m.agent_name||'Conseiller') : '');
        var body = String(m.body||'');
        if (m.media_kind==='audio') body = 'Note vocale';
        else if (m.media_url && !body) body = m.media_name || 'Fichier';
        return dayHtml+'<div class="wa-bubble '+dir+'">'+(who?'<div class="who">'+escHtml(who)+'</div>':'')+escHtml(body)+'<span class="tm">'+escHtml(tm)+'</span></div>';
      }).join('');
      box.scrollTop = box.scrollHeight;
    }
    if (input) input.disabled = false;
    if (sendBtn) sendBtn.disabled = false;
  }
  var knBusy = false;
  async function loadInbox() {
    if (knBusy) return;
    if (document.hidden) return;
    knBusy = true;
    try {
      var data = await postKn('agentai_inbox', {});
      if (data && data.success !== false) paintInbox(data);
      else $('keyna-inbox-list').innerHTML = '<div class="wa-inbox-empty">'+escHtml((data&&data.message)||'Chargement impossible.')+'</div>';
    } catch (_) {
      $('keyna-inbox-list').innerHTML = '<div class="wa-inbox-empty">Erreur réseau.</div>';
    } finally {
      knBusy = false;
    }
  }
  async function sendHuman() {
    var input = $('keyna-composer-input');
    var text = String((input&&input.value)||'').trim();
    if (!text || !selectedId) return;
    input.value = '';
    var res = await postKn('agentai_inbox_reply', { visitor_id: selectedId, message: text });
    var n = $('keyna-notice');
    if (!res || !res.success) {
      if (input) input.value = text;
      if (n) { n.hidden = false; n.textContent = (res&&res.message)||'Envoi impossible.'; }
    } else if (n) n.hidden = true;
    loadInbox();
  }
  function goBack(){ window.location.href = '/messages.php'; }
  $('keyna-app-back').addEventListener('click', goBack);
  $('keyna-app-back-side').addEventListener('click', goBack);
  $('keyna-inbox-refresh').addEventListener('click', loadInbox);
  $('keyna-side-refresh').addEventListener('click', loadInbox);
  $('keyna-inbox-search').addEventListener('input', function(){ paintInbox(inboxCache); });
  document.querySelectorAll('[data-keyna-filter]').forEach(function(btn){
    btn.addEventListener('click', function(){
      document.querySelectorAll('[data-keyna-filter]').forEach(function(b){ b.classList.remove('is-on'); });
      btn.classList.add('is-on');
      paintInbox(inboxCache);
    });
  });
  $('keyna-send').addEventListener('click', sendHuman);
  $('keyna-composer-input').addEventListener('keydown', function(e){ if (e.key==='Enter'){ e.preventDefault(); sendHuman(); } });
  $('keyna-mark-tr').addEventListener('click', function(){ if(selectedId) postKn('agentai_inbox_mark',{visitor_id:selectedId,status:'transferred'}).then(loadInbox); });
  $('keyna-mark-ok').addEventListener('click', function(){ if(selectedId) postKn('agentai_inbox_mark',{visitor_id:selectedId,status:'treated'}).then(loadInbox); });
  $('keyna-mob-back').addEventListener('click', function(){ $('keyna-app').classList.remove('is-thread-open'); });
  loadInbox();
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
