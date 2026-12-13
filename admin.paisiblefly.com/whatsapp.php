<?php
/**
 * WhatsApp Cloud API — mêmes données que admin.php (PfWhatsAppMeta).
 * URL : https://admin.paisiblefly.com/whatsapp.php
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
$jsonIn = json_decode((string) @file_get_contents('php://input'), true);
if (is_array($jsonIn)) {
    if ($ajax === '') {
        $ajax = (string) ($jsonIn['ajax'] ?? '');
    }
    foreach (array('wa_id', 'text', 'text_b64', 'phone_number_id') as $k) {
        if (!isset($_POST[$k]) && isset($jsonIn[$k])) {
            $_POST[$k] = $jsonIn[$k];
        }
    }
}
if ($ajax !== '') {
    $root = pf_sub_site_root();
    $waFile = $root . '/includes/PfWhatsAppMeta.php';
    if (!is_file($waFile)) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('success' => false, 'message' => 'PfWhatsAppMeta introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once $waFile;
    $cfgLocal = isset($cfg) && is_array($cfg) ? $cfg : array();

    if ($ajax === 'whatsapp_contact_photo') {
        $waPhoto = preg_replace('/\D+/', '', (string) ($_GET['wa'] ?? '')) ?: '';
        $path = '';
        if ($waPhoto !== '') {
            $avatarDir = $root . '/generated/wa-avatars/';
            $path = $avatarDir . $waPhoto . '.jpg';
            if (!is_file($path)) {
                $path = $avatarDir . substr($waPhoto, -9) . '.jpg';
            }
        }
        if ($path === '' || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        $head = (string) @file_get_contents($path, false, null, 0, 12);
        $mime = 'image/jpeg';
        if (strncmp($head, "\x89PNG", 4) === 0) {
            $mime = 'image/png';
        } elseif (strncmp($head, 'GIF', 3) === 0) {
            $mime = 'image/gif';
        } elseif (strncmp($head, 'RIFF', 4) === 0) {
            $mime = 'image/webp';
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }
    if ($ajax === 'whatsapp_voice') {
        $file = basename((string) ($_GET['f'] ?? ''));
        $path = $root . '/generated/wa-voices/' . $file;
        if (!preg_match('/^[a-f0-9]{8,40}\.(ogg|mp3|opus|m4a)$/', $file) || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        $mime = 'audio/ogg';
        if (substr($file, -4) === '.mp3') {
            $mime = 'audio/mpeg';
        } elseif (substr($file, -4) === '.m4a') {
            $mime = 'audio/mp4';
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, max-age=300');
        readfile($path);
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        if (function_exists('ob_get_level')) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
        }
        if ($ajax === 'whatsapp_inbox') {
            echo json_encode(PfWhatsAppMeta::publicInbox($cfgLocal), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_mark_read') {
            PfWhatsAppMeta::markOneRead((string) ($_POST['wa_id'] ?? ''));
            echo json_encode(array('success' => true), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_meta_status') {
            $st = PfWhatsAppMeta::publicStatus($cfgLocal);
            $st['success'] = true;
            echo json_encode($st, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_meta_send') {
            @set_time_limit(60);
            $text = (string) ($_POST['text'] ?? '');
            if ($text === '' && trim((string) ($_POST['text_b64'] ?? '')) !== '') {
                $dec = base64_decode((string) $_POST['text_b64'], true);
                if (is_string($dec) && $dec !== '') {
                    $text = $dec;
                }
            }
            echo json_encode(PfWhatsAppMeta::sendManual(
                (string) ($_POST['wa_id'] ?? ''),
                $text,
                (string) ($_POST['phone_number_id'] ?? ''),
                $cfgLocal
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_meta_keyna') {
            @set_time_limit(90);
            echo json_encode(PfWhatsAppMeta::replyUnanswered($cfgLocal, 2), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_meta_ensure') {
            echo json_encode(PfWhatsAppMeta::ensureReception($cfgLocal), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_voice_speak') {
            @set_time_limit(70);
            echo json_encode(PfWhatsAppMeta::speakStoredVoice(
                (string) ($_POST['wa_id'] ?? ''),
                (string) ($_POST['created_at'] ?? ''),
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

$pageTitle = 'WhatsApp';
$pageSub = 'Meta / Cloud API';
$pageNav = 'messages';
$pageMsgChannel = 'whatsapp';
$pageWa = true;
require __DIR__ . '/layout/header.php';
?>
<style>
body.pf-wa-focus #admin-sidebar,body.pf-wa-focus #sidebar-veil{display:none!important}
body.pf-wa-focus .app-content{padding:0!important;overflow:hidden}
body.pf-wa-focus .app-wrap{display:block}
#view-whatsapp{height:calc(100vh - 72px);max-height:calc(100vh - 72px)}
.wa-app{--wa-bg:#111b21;--wa-panel:#111b21;--wa-chat-bg:#0b141a;--wa-elev:#202c33;--wa-elev-2:#2a3942;--wa-green:#00a884;--wa-green-deep:#005c4b;--wa-text:#e9edef;--wa-muted:#8696a0;--wa-border:#222d34;display:grid;grid-template-columns:4rem 22rem 1fr;height:100%;min-height:100%;background:var(--wa-bg);color:var(--wa-text)}
.wa-rail{background:#122229;display:flex;flex-direction:column;align-items:center;padding:.65rem 0;gap:.35rem;border-right:1px solid var(--wa-border)}
.wa-rail-btn{width:2.55rem;height:2.55rem;border:0;border-radius:.75rem;background:transparent;color:var(--wa-muted);cursor:pointer;display:inline-flex;align-items:center;justify-content:center;position:relative;font-size:1.05rem}
.wa-rail-btn:hover,.wa-rail-btn.is-on{background:var(--wa-elev);color:var(--wa-text)}
.wa-rail-badge{position:absolute;top:.15rem;right:.05rem;min-width:1.05rem;height:1.05rem;border-radius:999px;background:var(--wa-green);color:#111;font-size:.58rem;font-weight:900;display:inline-flex;align-items:center;justify-content:center;padding:0 .2rem}
.wa-rail-spacer{flex:1}
.wa-side{background:var(--wa-panel);display:flex;flex-direction:column;min-width:0;min-height:0;border-right:1px solid var(--wa-border)}
.wa-side-head{display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.85rem 1rem .55rem}
.wa-side-head h2{margin:0;font-size:1.25rem;font-weight:800;color:var(--wa-text);display:flex;align-items:center;gap:.45rem}
.wa-side-head h2 i{color:var(--wa-green)}
.wa-side-actions{display:flex;align-items:center;gap:.25rem}
.wa-ico{width:2.2rem;height:2.2rem;border:0;border-radius:.55rem;background:transparent;color:var(--wa-muted);cursor:pointer;display:inline-flex;align-items:center;justify-content:center}
.wa-ico:hover{background:var(--wa-elev);color:var(--wa-text)}
.wa-search{margin:0 .85rem .55rem;display:flex;align-items:center;gap:.5rem;background:var(--wa-elev);border-radius:.55rem;padding:.5rem .7rem}
.wa-search i{color:var(--wa-muted);font-size:.82rem}
.wa-search input{flex:1;min-width:0;border:0;background:transparent;color:var(--wa-text);outline:none;font:inherit;font-size:.84rem}
.wa-filters{display:flex;flex-wrap:wrap;gap:.35rem;padding:0 .85rem .65rem}
.wa-filter{border:0;border-radius:999px;padding:.28rem .7rem;cursor:pointer;background:var(--wa-elev);color:var(--wa-muted);font-weight:750;font-size:.74rem}
.wa-filter.is-on{background:var(--wa-green);color:#111b21}
.wa-inbox-list{flex:1;overflow:auto;min-height:0}
.wa-inbox-item{width:100%;text-align:left;border:0;border-bottom:1px solid rgba(134,150,160,.12);background:transparent;color:var(--wa-text);padding:.7rem .85rem;cursor:pointer;display:flex;align-items:center;gap:.7rem}
.wa-inbox-item:hover{background:rgba(42,57,66,.45)}
.wa-inbox-item.is-on{background:#2a3942;box-shadow:inset 3px 0 0 var(--wa-green)}
.wa-av{width:3rem;height:3rem;border-radius:999px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;font-weight:850;font-size:.85rem;color:#fff;background:linear-gradient(135deg,#00a884,#02594a);overflow:hidden;padding:0}
.wa-av img{width:100%;height:100%;object-fit:cover;display:block}
.wa-inbox-item .meta{min-width:0;flex:1}
.wa-inbox-item .row1{display:flex;align-items:baseline;justify-content:space-between;gap:.5rem}
.wa-inbox-item .nm{font-weight:750;font-size:.92rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wa-inbox-item .tm{flex-shrink:0;font-size:.68rem;color:var(--wa-muted);font-weight:650}
.wa-inbox-item.is-unread .tm{color:var(--wa-green);font-weight:800}
.wa-inbox-item .pv{color:var(--wa-muted);font-size:.78rem;font-weight:550;margin-top:.15rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wa-unread{display:inline-flex;align-items:center;justify-content:center;min-width:1.15rem;height:1.15rem;border-radius:999px;padding:0 .28rem;background:var(--wa-green);color:#111b21;font-size:.65rem;font-weight:900;margin-left:.35rem}
.wa-main{background:var(--wa-chat-bg);display:flex;flex-direction:column;min-width:0;min-height:0;background-image:radial-gradient(ellipse at 20% 10%,rgba(0,168,132,.07),transparent 45%),radial-gradient(ellipse at 80% 90%,rgba(0,168,132,.05),transparent 40%)}
.wa-thread-head{display:flex;align-items:center;justify-content:space-between;gap:.65rem;padding:.65rem 1rem;background:var(--wa-elev);border-bottom:1px solid var(--wa-border);min-height:3.6rem}
.wa-thread-head-left{display:flex;align-items:center;gap:.65rem;min-width:0}
.wa-thread-head h3{margin:0;font-size:.95rem;font-weight:750;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wa-thread-head .sub{margin:.1rem 0 0;font-size:.72rem;color:var(--wa-muted);font-weight:600}
.wa-thread-head .sub.is-on{color:#00a884;font-weight:800}
.wa-inbox-thread{flex:1;overflow:auto;min-height:0;padding:1rem 1.15rem 1.25rem;display:flex;flex-direction:column;gap:.35rem}
.wa-inbox-empty{margin:auto;text-align:center;color:var(--wa-muted);font-weight:650;padding:2rem 1.25rem;max-width:22rem;line-height:1.5;font-size:.88rem}
.wa-day{align-self:center;margin:.55rem 0;padding:.28rem .7rem;border-radius:.45rem;background:var(--wa-elev);color:var(--wa-muted);font-size:.72rem;font-weight:700}
.wa-bubble{max-width:min(72%,34rem);padding:.45rem .65rem .3rem;border-radius:.55rem;font-size:.9rem;font-weight:500;line-height:1.4;color:var(--wa-text);position:relative;word-break:break-word}
.wa-bubble.in{align-self:flex-start;background:var(--wa-elev);border-top-left-radius:.15rem}
.wa-bubble.out{align-self:flex-end;background:var(--wa-green-deep);border-top-right-radius:.15rem}
.wa-bubble .who{font-size:.65rem;font-weight:800;color:#7dffd4;margin-bottom:.15rem}
.wa-bubble .tm{display:flex;justify-content:flex-end;align-items:center;gap:.25rem;margin-top:.2rem;font-size:.65rem;color:rgba(233,237,239,.55);font-weight:650}
.wa-cta{display:flex;align-items:center;justify-content:center;gap:.35rem;margin-top:.4rem;padding:.45rem .7rem;border-radius:.5rem;background:rgba(255,255,255,.14);color:#e9edef;font-weight:800;font-size:.8rem;text-decoration:none}
.wa-photo,.wa-card img{display:block;width:100%;max-width:240px;border-radius:.55rem;margin:.35rem 0}
.wa-copy{white-space:pre-wrap}
.wa-cards{display:flex;gap:.5rem;overflow-x:auto;max-width:100%;padding:.15rem 0 .3rem}
.wa-card{flex:0 0 168px;width:168px;max-width:168px;margin-top:.4rem;border-radius:.6rem;overflow:hidden;background:rgba(255,255,255,.1)}
.wa-card b{display:block;padding:.35rem .5rem 0;font-size:.78rem;white-space:pre-wrap}
.wa-card .wa-cta{margin:.35rem .45rem .45rem}
@media(max-width:820px){.wa-bubble{max-width:92%}.wa-bubble.has-cards{max-width:100%}.wa-photo{max-width:100%}.wa-card{flex-basis:68vw;width:68vw;max-width:220px}.wa-cta{width:100%;box-sizing:border-box}}
.wa-audio-msg{display:flex;align-items:center;gap:.55rem;min-width:200px;max-width:260px;padding:.1rem 0 .2rem}
.wa-audio-play{width:2.1rem;height:2.1rem;border:0;border-radius:50%;background:#00a884;color:#111b21;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
.wa-audio-wave{flex:1;height:28px;display:flex;align-items:center;gap:2px;min-width:0}
.wa-audio-wave i{width:3px;border-radius:2px;background:rgba(233,237,239,.55);display:block;height:calc(8px + (var(--h,40) * .2px))}
.wa-audio-dur{font-size:.72rem;color:rgba(233,237,239,.7);flex-shrink:0}
.wa-composer{display:flex;align-items:center;gap:.45rem;padding:.55rem .75rem .7rem;background:var(--wa-elev);border-top:1px solid var(--wa-border)}
.wa-composer input{flex:1;min-width:0;border:0;border-radius:.55rem;background:var(--wa-elev-2);color:var(--wa-text);padding:.7rem .9rem;font:inherit;font-size:.9rem;outline:none}
.wa-composer .wa-ico{width:2.4rem;height:2.4rem;font-size:1.05rem}
.wa-send-btn{width:2.5rem;height:2.5rem;border:0;border-radius:999px;background:#00a884;color:#111b21;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;font-size:1.05rem;flex-shrink:0}
.wa-send-btn:disabled{opacity:.45;cursor:wait}
.wa-mob-back{display:none!important}
@media(max-width:980px){.wa-app{grid-template-columns:0 20rem 1fr}.wa-rail{display:none}}
@media(max-width:820px){.wa-app{grid-template-columns:1fr 0}.wa-main{display:none}.wa-app.is-thread-open{grid-template-columns:0 1fr}.wa-app.is-thread-open .wa-side{display:none}.wa-app.is-thread-open .wa-main{display:flex}.wa-mob-back{display:inline-flex!important}}
</style>
<section id="view-whatsapp" aria-label="WhatsApp Meta">
  <div class="wa-app" id="wa-app">
    <aside class="wa-rail">
      <button type="button" class="wa-rail-btn is-on" title="Discussions"><i class="fa-solid fa-comments"></i><span class="wa-rail-badge" id="wa-rail-unread" hidden>0</span></button>
      <button type="button" class="wa-rail-btn" title="Actualiser" id="wa-inbox-refresh"><i class="fa-solid fa-rotate"></i></button>
      <div class="wa-rail-spacer"></div>
      <button type="button" class="wa-rail-btn" title="Retour" id="wa-app-back"><i class="fa-solid fa-arrow-left"></i></button>
    </aside>
    <aside class="wa-side">
      <div class="wa-side-head">
        <h2><i class="fa-brands fa-whatsapp"></i> WhatsApp</h2>
        <div class="wa-side-actions">
          <button type="button" class="wa-ico" id="wa-side-refresh" title="Actualiser"><i class="fa-solid fa-rotate"></i></button>
          <button type="button" class="wa-ico" id="wa-app-back-side" title="Retour"><i class="fa-solid fa-xmark"></i></button>
        </div>
      </div>
      <div class="wa-search">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="search" id="wa-inbox-search" placeholder="Rechercher ou démarrer une discussion" autocomplete="off" />
      </div>
      <div class="wa-filters">
        <button type="button" class="wa-filter is-on" data-wa-filter="all">Toutes</button>
        <button type="button" class="wa-filter" data-wa-filter="unread">Non lues <span id="wa-filter-unread-n"></span></button>
      </div>
      <div class="wa-inbox-list" id="wa-inbox-list">
        <div class="wa-inbox-empty">Chargement des discussions…</div>
      </div>
    </aside>
    <div class="wa-main">
      <div class="wa-thread-head">
        <div class="wa-thread-head-left">
          <button type="button" class="wa-mob-back wa-ico" id="wa-mob-back"><i class="fa-solid fa-arrow-left"></i></button>
          <div class="wa-av" id="wa-thread-av">WA</div>
          <div class="min-w-0">
            <h3 id="wa-thread-title">Sélectionnez une conversation</h3>
            <p class="sub" id="wa-thread-sub">Compte professionnel · Paisible Fly</p>
          </div>
        </div>
      </div>
      <div class="wa-inbox-thread" id="wa-inbox-thread">
        <div class="wa-inbox-empty">Sélectionnez une conversation</div>
      </div>
      <p id="wa-send-status" hidden style="margin:0;padding:.35rem .85rem;font-size:.75rem;font-weight:700;"></p>
      <div class="wa-composer">
        <button type="button" class="wa-ico" disabled><i class="fa-solid fa-plus"></i></button>
        <input type="text" id="wa-composer-input" placeholder="Entrez un message" autocomplete="off" />
        <button type="button" class="wa-send-btn" id="wa-composer-send" title="Envoyer"><i class="fa-solid fa-paper-plane"></i></button>
      </div>
    </div>
  </div>
</section>
<script>
(function () {
  var inboxCache = { conversations: [], messages: [] };
  var selectedWa = '';
  var inboxTimer = null;
  function $(id){ return document.getElementById(id); }
  function escHtml(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function ajaxUrl(){ return window.location.pathname || '/whatsapp.php'; }
  function parseJsonLoose(text) {
    var raw = String(text || '').replace(/^\uFEFF/, '').trim();
    if (!raw) return null;
    try { return JSON.parse(raw); } catch (_) {}
    var a = raw.indexOf('{');
    var b = raw.lastIndexOf('}');
    if (a >= 0 && b > a) {
      try { return JSON.parse(raw.slice(a, b + 1)); } catch (_) {}
    }
    return null;
  }
  async function postWa(action, fields) {
    var fd = new FormData();
    fd.append('ajax', action);
    Object.keys(fields || {}).forEach(function (k) {
      var v = fields[k];
      if (v == null) return;
      fd.append(k, String(v));
    });
    var res = await fetch(ajaxUrl(), {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json' }
    });
    var text = await res.text();
    var data = parseJsonLoose(text);
    if (data) return data;
    if (!res.ok) return { success: false, message: 'Chargement bloqué (' + res.status + ').' };
    return { success: false, message: 'Réponse invalide du serveur.' };
  }
  function paintInbox(data) {
    inboxCache = data || { conversations: [], messages: [] };
    var list = $('wa-inbox-list');
    if (!list) return;
    var q = String(($('wa-inbox-search') && $('wa-inbox-search').value) || '').trim().toLowerCase();
    var onF = document.querySelector('.wa-filter.is-on');
    var filter = onF ? (onF.getAttribute('data-wa-filter') || 'all') : 'all';
    var convs = inboxCache.conversations || [];
    if (filter === 'unread') convs = convs.filter(function (c) { return (parseInt(c.unread, 10) || 0) > 0; });
    if (q) {
      convs = convs.filter(function (c) {
        return (String(c.name||'')+' '+String(c.wa_id||'')+' '+String(c.last_body||'')).toLowerCase().indexOf(q) >= 0;
      });
    }
    var unreadTotal = (inboxCache.conversations || []).reduce(function (n, c) { return n + (parseInt(c.unread, 10) || 0); }, 0);
    var badge = $('wa-rail-unread');
    if (badge) { badge.hidden = unreadTotal <= 0; badge.textContent = unreadTotal > 99 ? '99+' : String(unreadTotal); }
    var unreadLabel = $('wa-filter-unread-n');
    if (unreadLabel) unreadLabel.textContent = unreadTotal > 0 ? String(unreadTotal) : '';
    if (!convs.length) {
      list.innerHTML = '<div class="wa-inbox-empty">Aucun message pour l’instant.</div>';
      if (!selectedWa) paintThread('');
      return;
    }
    list.innerHTML = convs.map(function (c) {
      var id = String(c.wa_id || '');
      var name = String(c.name || id);
      var unread = parseInt(c.unread, 10) || 0;
      var ini = name.replace(/[^A-Za-zÀ-ÿ0-9]/g, ' ').trim().split(/\s+/).slice(0, 2).map(function (p) { return p.charAt(0).toUpperCase(); }).join('') || 'WA';
      var raw = String(c.last_at || '');
      var tm = '';
      if (raw) {
        var d = new Date(raw);
        tm = isNaN(d.getTime()) ? raw.replace('T', ' ').slice(11, 16) : d.toLocaleTimeString('fr-FR', { hour:'2-digit', minute:'2-digit' });
      }
      var photo = String(c.photo_url || '');
      var preview = String(c.last_body || '');
      if (/note vocale|\[(?:média\s+)?audio\]|\[message vocal\]/i.test(preview)) preview = 'Note vocale';
      return '<button type="button" class="wa-inbox-item' + (id === selectedWa ? ' is-on' : '') + (unread > 0 ? ' is-unread' : '') + '" data-wa="' + escHtml(id) + '">'
        + '<span class="wa-av">' + (photo ? '<img src="' + escHtml(photo) + '" alt="" data-ini="' + escHtml(ini) + '" onerror="this.parentNode.textContent=this.getAttribute(\'data-ini\')||\'WA\'">' : escHtml(ini)) + '</span>'
        + '<span class="meta"><span class="row1"><span class="nm">' + escHtml(name) + '</span><span class="tm">' + escHtml(tm) + '</span></span>'
        + '<div class="pv">' + escHtml(preview) + (unread > 0 ? '<span class="wa-unread">' + unread + '</span>' : '') + '</div></span></button>';
    }).join('');
    list.querySelectorAll('[data-wa]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        selectedWa = btn.getAttribute('data-wa') || '';
        var conv = (inboxCache.conversations || []).find(function (c) { return String(c.wa_id || '') === String(selectedWa); });
        if (conv && (parseInt(conv.unread, 10) || 0) > 0) {
          conv.unread = (parseInt(conv.unread, 10) || 0) - 1;
          postWa('whatsapp_mark_read', { wa_id: selectedWa }).catch(function () {});
          if (window.pfAdminDropChannel) window.pfAdminDropChannel('whatsapp');
        }
        if ($('wa-app')) $('wa-app').classList.add('is-thread-open');
        paintInbox(inboxCache);
        paintThread(selectedWa);
      });
    });
    if (selectedWa) paintThread(selectedWa);
  }
  function waPresenceText(conv) {
    if (conv && conv.online) return 'En ligne';
    var raw = conv ? String(conv.last_seen || '') : '';
    if (!raw) return 'Hors ligne';
    var d = new Date(raw);
    if (isNaN(d.getTime())) return 'Hors ligne';
    var tm = d.toLocaleTimeString('fr-FR', { hour:'2-digit', minute:'2-digit' });
    if (d.toDateString() === new Date().toDateString()) return 'Dernière connexion · ' + tm;
    return 'Dernière connexion · ' + d.toLocaleDateString('fr-FR', { day:'numeric', month:'short' }) + ' · ' + tm;
  }
  function waBtnLabel(url) {
    var u = String(url || '').toLowerCase();
    if (u.indexOf('rendez-vous') >= 0) return 'Rendez-vous';
    if (u.indexOf('bourse') >= 0) return 'Bourse';
    if (u.indexOf('voyage') >= 0) return 'Voyage';
    if (u.indexOf('offre') >= 0) return 'Voir l’offre';
    if (/\.pdf(\?|$)/i.test(u)) return 'Document';
    return 'Ouvrir';
  }
  function waFormatText(text) {
    var raw = String(text || '').replace(/\s*\[WA_CARDS:[^\]]*\]/g, '');
    if (!raw.trim()) return '';
    var s = escHtml(raw).replace(/\*([^*\n]{1,240})\*/g, '<strong>$1</strong>').replace(/_([^_\n]{1,240})_/g, '<em>$1</em>').replace(/~([^~\n]{1,240})~/g, '<s>$1</s>');
    return '<span class="wa-copy">' + s + '</span>';
  }
  function waMessageInner(m) {
    var body = String(m.body || '');
    var buttons = Array.isArray(m.buttons) ? m.buttons.slice() : [];
    var cards = Array.isArray(m.cards) ? m.cards : [];
    var images = [];
    var voice = String(m.media_kind || '') === 'audio' || /^\[(?:média\s+)?(?:audio|note vocale(?: keyna)?)\]/i.test(body.trim()) || /^\[Message vocal\]/i.test(body.trim());
    var seenUrl = {};
    function waIsImg(url) { return /^https?:\/\//i.test(url) && /\.(jpe?g|png|gif|webp)(\?|$)/i.test(url); }
    function waAddImg(url) {
      url = String(url || '').trim();
      if (!/^https?:\/\//i.test(url) || seenUrl[url]) return;
      seenUrl[url] = true;
      images.push(url);
    }
    if (String(m.media_kind || '') === 'image' || waIsImg(m.media_url)) waAddImg(m.media_url);
    body = body.replace(/\s*\[WA_CARDS:[^\]]*\]/g, '');
    body = body.replace(/https?:\/\/[^\s<>"']+/gi, function (raw) {
      var url = String(raw || '').replace(/[.,;:!?)]+$/, '');
      if (seenUrl[url]) return '';
      if (/\.(jpe?g|png|gif|webp)(\?|$)/i.test(url)) { waAddImg(url); return ''; }
      seenUrl[url] = true;
      if (/\.(mp3|ogg|opus|m4a)(\?|$)/i.test(url)) return '';
      buttons.push({ label: waBtnLabel(url), url: url });
      return '';
    });
    buttons = buttons.filter(function (b) {
      var act = String((b && b.action) || '').toLowerCase();
      var img = String((b && (b.image || b.image_url)) || '').trim();
      if (act === 'show_image') { waAddImg(img || (b && b.url)); return false; }
      return true;
    });
    body = body.replace(/^\s*\[Message vocal\]\s*/i, '').replace(/\s*\[Note vocale(?: Keyna)?\]\s*/ig, '').replace(/^\s*\[(?:média\s+)?audio\]\s*/i, '').trim();
    var html = '';
    var actor = String(m.actor || '');
    var dir = String(m.direction || 'in') === 'out' ? 'out' : 'in';
    if (dir === 'out' && (actor === 'ai' || voice || buttons.length || /\*/.test(String(m.body || '')))) html += '<div class="who">Keyna</div>';
    images.forEach(function (src) {
      html += '<img class="wa-photo" src="' + escHtml(src) + '" alt="">';
    });
    if (voice) {
      var url = String(m.media_url || '');
      var peer = dir === 'in' ? String(m.from || '') : String(m.to || '');
      var speak = dir === 'out' ? (' data-speak-wa="' + escHtml(peer) + '" data-speak-at="' + escHtml(String(m.created_at || '')) + '"') : '';
      var bars = '';
      for (var i = 0; i < 18; i++) bars += '<i style="--h:' + (20 + ((i * 17) % 60)) + '"></i>';
      html += '<div class="wa-audio-msg"><button type="button" class="wa-audio-play" data-audio-url="' + escHtml(url) + '"' + speak + '><i class="fa-solid fa-play"></i></button><span class="wa-audio-wave">' + bars + '</span><span class="wa-audio-dur">Vocal</span></div>';
    }
    if (body) html += waFormatText(body);
    if (cards.length) {
      html += '<div class="wa-cards">';
      cards.forEach(function (c) {
        var img = String((c && (c.image || c.image_url)) || '');
        var title = String((c && c.title) || '');
        var btn = String((c && (c.button || c.label)) || '');
        var curl = String((c && (c.url || c.link)) || '').trim();
        html += '<div class="wa-card">';
        if (/^https?:\/\//i.test(img)) html += '<img src="' + escHtml(img) + '" alt="">';
        if (title) html += '<b>' + escHtml(title) + '</b>';
        if (btn) {
          html += /^https?:\/\//i.test(curl)
            ? '<a class="wa-cta" href="' + escHtml(curl) + '" target="_blank" rel="noopener">' + escHtml(btn) + '</a>'
            : '<span class="wa-cta">' + escHtml(btn) + '</span>';
        }
        html += '</div>';
      });
      html += '</div>';
    }
    buttons.forEach(function (b) {
      var label = String((b && (b.label || b.title || b.display_text || b.text)) || '').trim();
      var url = String((b && (b.url || b.link)) || '').trim();
      if (!label && url) label = waBtnLabel(url);
      if (!label) return;
      html += /^https?:\/\//i.test(url)
        ? '<a class="wa-cta" href="' + escHtml(url) + '" target="_blank" rel="noopener">' + escHtml(label) + '</a>'
        : '<span class="wa-cta">' + escHtml(label) + '</span>';
    });
    return html;
  }
  function bindWaAudio(box) {
    if (!box) return;
    box.querySelectorAll('.wa-audio-play').forEach(function (btn) {
      btn.addEventListener('click', async function () {
        var url = btn.getAttribute('data-audio-url') || '';
        if (!url) {
          var wa = btn.getAttribute('data-speak-wa') || '';
          var at = btn.getAttribute('data-speak-at') || '';
          if (!wa || !at) return;
          btn.disabled = true;
          try {
            var st = await postWa('whatsapp_voice_speak', { wa_id: wa, created_at: at });
            url = st && st.url ? String(st.url) : '';
            if (url) btn.setAttribute('data-audio-url', url);
          } catch (_) { url = ''; }
          btn.disabled = false;
          btn.innerHTML = '<i class="fa-solid fa-play"></i>';
          if (!url) return;
        }
        var audio = btn._audio;
        if (!audio || audio.src.indexOf(url) < 0) {
          audio = new Audio(url);
          btn._audio = audio;
          audio.addEventListener('ended', function () { btn.innerHTML = '<i class="fa-solid fa-play"></i>'; });
        }
        if (audio.paused) {
          box.querySelectorAll('.wa-audio-play').forEach(function (el) {
            if (el !== btn && el._audio) { try { el._audio.pause(); } catch (_) {} el.innerHTML = '<i class="fa-solid fa-play"></i>'; }
          });
          audio.play();
          btn.innerHTML = '<i class="fa-solid fa-pause"></i>';
        } else {
          audio.pause();
          btn.innerHTML = '<i class="fa-solid fa-play"></i>';
        }
      });
    });
  }
  function paintThread(waId) {
    var box = $('wa-inbox-thread');
    if (!box) return;
    var conv = (inboxCache.conversations || []).find(function (c) { return String(c.wa_id || '') === String(waId || ''); });
    var title = conv ? String(conv.name || conv.wa_id || '') : '';
    var ini = title ? title.replace(/[^A-Za-zÀ-ÿ0-9]/g, ' ').trim().split(/\s+/).slice(0, 2).map(function (p) { return p.charAt(0).toUpperCase(); }).join('') : 'WA';
    if ($('wa-thread-title')) $('wa-thread-title').textContent = title || 'Sélectionnez une conversation';
    if ($('wa-thread-sub')) {
      $('wa-thread-sub').textContent = waId ? waPresenceText(conv) : 'Compte professionnel · Paisible Fly';
      $('wa-thread-sub').classList.toggle('is-on', !!(waId && conv && conv.online));
    }
    var av = $('wa-thread-av');
    var photo = conv ? String(conv.photo_url || '') : '';
    if (av) {
      if (waId && photo) av.innerHTML = '<img src="' + escHtml(photo) + '" alt="" data-ini="' + escHtml(ini || 'WA') + '" onerror="this.parentNode.textContent=this.getAttribute(\'data-ini\')||\'WA\'">';
      else av.textContent = ini || 'WA';
    }
    var input = $('wa-composer-input');
    if (input) input.disabled = !waId;
    if (!waId) { box.innerHTML = '<div class="wa-inbox-empty">Sélectionnez une conversation</div>'; return; }
    var msgs = (inboxCache.messages || []).filter(function (m) {
      return String(m.from || '') === String(waId) || String(m.to || '') === String(waId);
    });
    if (!msgs.length) { box.innerHTML = '<div class="wa-inbox-empty">Pas encore de messages</div>'; return; }
    var lastDay = '';
    box.innerHTML = msgs.map(function (m) {
      var raw = String(m.created_at || '');
      var d = raw ? new Date(raw) : null;
      var dayLabel = d && !isNaN(d.getTime()) ? d.toLocaleDateString('fr-FR', { weekday:'long', day:'numeric', month:'long' }) : '';
      var dayHtml = '';
      if (dayLabel && dayLabel !== lastDay) {
        lastDay = dayLabel;
        var today = new Date().toLocaleDateString('fr-FR', { weekday:'long', day:'numeric', month:'long' });
        dayHtml = '<div class="wa-day">' + escHtml(dayLabel === today ? 'Aujourd’hui' : dayLabel) + '</div>';
      }
      var tm = d && !isNaN(d.getTime()) ? d.toLocaleTimeString('fr-FR', { hour:'2-digit', minute:'2-digit' }) : raw.replace('T', ' ').slice(11, 16);
      var dir = String(m.direction || 'in') === 'out' ? 'out' : 'in';
      var inner = waMessageInner(m);
      if (!inner) return dayHtml;
      return dayHtml + '<div class="wa-bubble ' + dir + (inner.indexOf('wa-cards') >= 0 ? ' has-cards' : '') + '">' + inner + '<span class="tm">' + escHtml(tm) + (dir === 'out' ? ' <i class="fa-solid fa-check-double" style="opacity:.7"></i>' : '') + '</span></div>';
    }).join('');
    bindWaAudio(box);
    box.scrollTop = box.scrollHeight;
  }
  function waSendStatus(msg, ok) {
    var el = $('wa-send-status');
    if (!el) return;
    el.hidden = !msg;
    el.textContent = msg || '';
    el.style.color = ok === false ? '#fca5a5' : '#86efac';
  }
  async function sendWaComposer() {
    var input = $('wa-composer-input');
    var text = String((input && input.value) || '').trim();
    if (!selectedWa) { waSendStatus('Sélectionnez une conversation.', false); return; }
    if (!text) return;
    var conv = (inboxCache.conversations || []).find(function (c) { return String(c.wa_id || '') === String(selectedWa); }) || {};
    if (input) input.disabled = true;
    var btn = $('wa-composer-send');
    if (btn) btn.disabled = true;
    waSendStatus('Envoi…', true);
    try {
      var st = await postWa('whatsapp_meta_send', {
        wa_id: selectedWa,
        text_b64: btoa(unescape(encodeURIComponent(text))),
        phone_number_id: String(conv.phone_number_id || '')
      });
      if (st && st.success) { if (input) input.value = ''; waSendStatus('Envoyé.', true); loadInboxOnly(); }
      else waSendStatus((st && (st.message || st.error)) || 'Envoi impossible.', false);
    } catch (_) { waSendStatus('Erreur réseau.', false); }
    finally { if (input) { input.disabled = false; input.focus(); } if (btn) btn.disabled = false; }
  }
  window.pfSendWaComposer = sendWaComposer;
  var waBusy = false;
  async function loadInboxOnly() {
    if (waBusy) return false;
    if (document.hidden) return false;
    waBusy = true;
    var list = $('wa-inbox-list');
    try {
      var data = await postWa('whatsapp_inbox', {});
      if (data && (data.success || Array.isArray(data.conversations))) {
        paintInbox(data);
        return true;
      }
      if (list) list.innerHTML = '<div class="wa-inbox-empty">' + escHtml((data && data.message) || 'Impossible de charger les discussions.') + '</div>';
    } catch (_) {
      if (list) list.innerHTML = '<div class="wa-inbox-empty">Erreur réseau. Réessayez Actualiser.</div>';
    } finally {
      waBusy = false;
    }
    return false;
  }
  function goBack(){ window.location.href = '/messages.php'; }
  if ($('wa-app-back')) $('wa-app-back').addEventListener('click', goBack);
  if ($('wa-app-back-side')) $('wa-app-back-side').addEventListener('click', goBack);
  if ($('wa-inbox-refresh')) $('wa-inbox-refresh').addEventListener('click', loadInboxOnly);
  if ($('wa-side-refresh')) $('wa-side-refresh').addEventListener('click', loadInboxOnly);
  if ($('wa-inbox-search')) $('wa-inbox-search').addEventListener('input', function () { paintInbox(inboxCache); });
  document.querySelectorAll('.wa-filter').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.wa-filter').forEach(function (b) { b.classList.remove('is-on'); });
      btn.classList.add('is-on');
      paintInbox(inboxCache);
    });
  });
  if ($('wa-composer-send')) $('wa-composer-send').addEventListener('click', function (e) { e.preventDefault(); sendWaComposer(); });
  if ($('wa-composer-input')) $('wa-composer-input').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); sendWaComposer(); } });
  if ($('wa-mob-back')) $('wa-mob-back').addEventListener('click', function () { if ($('wa-app')) $('wa-app').classList.remove('is-thread-open'); });
  loadInboxOnly().then(function (ok) {
    if (!ok) return;
    postWa('whatsapp_meta_ensure', {}).then(loadInboxOnly).catch(function () {});
    postWa('whatsapp_meta_keyna', {}).then(function (st) { if (st && st.replied) loadInboxOnly(); }).catch(function () {});
  });
  /* Pas de rafraîchissement auto : LiteSpeed Hostinger coupe en 429. Utiliser Actualiser. */
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
