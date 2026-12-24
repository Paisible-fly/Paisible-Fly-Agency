    </main>
  </div>
</div>
<script>
(function () {
  var side = document.getElementById('admin-sidebar');
  var veil = document.getElementById('sidebar-veil');
  var openBtn = document.getElementById('btn-mobile-menu');
  var closeBtn = document.getElementById('btn-sidebar-close');
  function close() {
    if (side) side.classList.remove('is-open');
    if (veil) veil.classList.remove('is-open');
    document.body.classList.remove('sidebar-open');
  }
  function open() {
    if (side) side.classList.add('is-open');
    if (veil) veil.classList.add('is-open');
    document.body.classList.add('sidebar-open');
  }
  if (openBtn) openBtn.addEventListener('click', open);
  if (closeBtn) closeBtn.addEventListener('click', close);
  if (veil) veil.addEventListener('click', close);
  if (side) side.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a') : null;
    if (!a) return;
    var href = a.getAttribute('href') || '';
    if (href === '' || href === '#') return;
    close();
  });
  var navServices = document.getElementById('nav-services');
  var backServices = document.getElementById('pf-services-back');
  var navPasseport = document.getElementById('nav-passeport');
  var backPasseport = document.getElementById('pf-passeport-back');
  function allowNav(href) {
    return href === '/' || href.indexOf('rendez-vous.php') !== -1 || href.indexOf('services.php') !== -1 || href.indexOf('bourse.php') !== -1
      || href.indexOf('visa.php') !== -1 || href.indexOf('passeport.php') !== -1 || href.indexOf('passeport-hub.php') !== -1
      || href.indexOf('nif.php') !== -1 || href.indexOf('bank.php') !== -1
      || href.indexOf('messages.php') !== -1 || href.indexOf('whatsapp.php') !== -1
      || href.indexOf('tiktok.php') !== -1 || href.indexOf('instagram.php') !== -1
      || href.indexOf('messenger.php') !== -1 || href.indexOf('agent-ai.php') !== -1
      || href.indexOf('sms.php') !== -1 || href.indexOf('marketing.php') !== -1
      || href.indexOf('newsletter.php') !== -1 || href.indexOf('sms-pub.php') !== -1
      || href.indexOf('wa-marketing.php') !== -1
      || href.indexOf('visiteurs.php') !== -1
      || href.indexOf('discussion.php') !== -1
      || href.indexOf('parametres.php') !== -1
      || href.indexOf('profil.php') !== -1
      || href.indexOf('integrations.php') !== -1
      || href.indexOf('utilisateurs.php') !== -1
      || href.indexOf('automatisation.php') !== -1
      || href.indexOf('templates.php') !== -1
      || href.indexOf('whatsapp-templates.php') !== -1
      || href.indexOf('reglage.php') !== -1
      || href.indexOf('api.php') !== -1
      || href.indexOf('api-facebook.php') !== -1
      || href.indexOf('api-infobip.php') !== -1
      || href.indexOf('api-openai.php') !== -1
      || href.indexOf('/agents') !== -1
      || href.indexOf('offre-emploi.php') !== -1
      || href.indexOf('suivi-agent.php') !== -1
      || href.indexOf('agents-stats.php') !== -1;
  }
  document.querySelectorAll('#admin-nav a, #admin-services-nav a, #admin-passeport-nav a, #admin-messages-nav a, #admin-marketing-nav a, #admin-agents-nav a, #admin-agent-kind-nav a, #admin-settings-nav a, #admin-integ-nav a, #admin-api-nav a, #admin-auto-nav a').forEach(function (a) {
    if (a.id === 'nav-services' || a.id === 'nav-passeport' || a.id === 'nav-messages' || a.id === 'nav-marketing' || a.id === 'nav-agents' || a.id === 'nav-settings' || a.id === 'nav-integ' || a.id === 'nav-api' || a.id === 'nav-auto') return;
    var href = a.getAttribute('href') || '';
    if (allowNav(href)) return;
    a.addEventListener('click', function (e) { e.preventDefault(); });
  });
  if (navServices) {
    navServices.addEventListener('click', function (e) {
      var href = navServices.getAttribute('href') || '';
      if (href.indexOf('services.php') !== -1) return;
      e.preventDefault();
      document.body.classList.add('pf-services-focus');
      document.body.classList.remove('pf-passeport-focus');
      if (side) side.classList.add('is-open');
      if (veil) veil.classList.add('is-open');
      document.body.classList.add('sidebar-open');
    });
  }
  if (backServices) {
    backServices.addEventListener('click', function () {
      document.body.classList.remove('pf-services-focus');
      document.body.classList.remove('pf-passeport-focus');
    });
  }
  if (navPasseport) {
    navPasseport.addEventListener('click', function (e) {
      var href = navPasseport.getAttribute('href') || '';
      if (href.indexOf('passeport-hub.php') !== -1) return;
      e.preventDefault();
      document.body.classList.add('pf-services-focus', 'pf-passeport-focus');
      if (side) side.classList.add('is-open');
      if (veil) veil.classList.add('is-open');
      document.body.classList.add('sidebar-open');
    });
  }
  if (backPasseport) {
    backPasseport.addEventListener('click', function () {
      if (/passeport-hub\.php/i.test(location.pathname || '')) {
        window.location.href = '/services.php';
        return;
      }
      document.body.classList.remove('pf-passeport-focus');
      document.body.classList.add('pf-services-focus');
    });
  }
  (function adminNotif() {
    if (window.__pfAdminNotifOn) return;
    window.__pfAdminNotifOn = true;
    var btn = document.getElementById('admin-notif-btn');
    var panel = document.getElementById('admin-notif-panel');
    var list = document.getElementById('admin-notif-list');
    var dot = document.getElementById('admin-notif-dot');
    var all = document.getElementById('admin-notif-allread');
    if (!btn || !panel || !list) return;
    var busy = false;
    var stopped = false;
    var ticket = 0;
    var rdvSigNow = '';
    function post(act) {
      var fd = new FormData();
      fd.append('ajax', act);
      return fetch('/', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) {
          if (r.status === 429) {
            stopped = true;
            throw new Error('429');
          }
          if (!r.ok) throw new Error('http');
          return r.json();
        });
    }
    function hrefOf(it) {
      var ref = encodeURIComponent(it.ref || '');
      if (it.action === 'ouvrir_voyage' && ref) return '/visa.php?code=' + ref;
      if (it.action === 'ouvrir_rdv') return '/rendez-vous.php';
      if (it.action === 'ouvrir_nif') return '/nif.php';
      if (it.action === 'ouvrir_work' && ref) {
        var code = String(it.ref || '');
        if (code.indexOf('AB-') === 0) return '/agents/bureau.php?dossier=' + ref;
        return '/agents/terrain.php?dossier=' + ref;
      }
      if (it.action === 'ouvrir_admin') {
        var path = String(it.ref || '');
        if (path.indexOf('/') === 0 && path.indexOf('//') !== 0) return path;
      }
      if (it.action === 'ouvrir_whatsapp') return '/whatsapp.php';
      if (it.action === 'ouvrir_messenger') return '/messenger.php';
      if (it.action === 'ouvrir_instagram') return '/instagram.php';
      if (it.action === 'ouvrir_tiktok') return '/tiktok.php';
      return '/';
    }
    function paint(data) {
      var items = (data && data.items) ? data.items : [];
      var unread = (data && data.unread) ? data.unread : 0;
      if (dot) {
        if (unread < 1) {
          dot.hidden = true;
          dot.textContent = '';
        } else {
          dot.hidden = false;
          dot.textContent = unread > 99 ? '99+' : String(unread);
        }
      }
      var msgCount = document.getElementById('nav-msg-count');
      var incoming = (data && data.msg_unread) ? data.msg_unread : 0;
      function paintCount(node, n) {
        if (!node) return;
        n = parseInt(n, 10) || 0;
        if (n < 1) {
          node.hidden = true;
          node.textContent = '';
        } else {
          node.hidden = false;
          node.textContent = n > 99 ? '99+' : String(n);
        }
      }
      paintCount(msgCount, incoming);
      var channels = (data && data.msg_channels) ? data.msg_channels : {};
      ['whatsapp', 'tiktok', 'instagram', 'messenger'].forEach(function (k) {
        paintCount(document.getElementById('nav-msg-' + k), channels[k] || 0);
      });
      if (!items.length) {
        list.innerHTML = '<div class="admin-notif-empty">Aucune notification</div>';
        return;
      }
      function notifStamp(at) {
        var raw = String(at || '').trim();
        if (!raw) return 0;
        var d = new Date(raw.indexOf(' ') !== -1 && raw.indexOf('T') === -1 ? raw.replace(' ', 'T') : raw);
        if (isNaN(d.getTime()) && /^\d{4}-\d{2}-\d{2}$/.test(raw)) d = new Date(raw + 'T12:00:00');
        return isNaN(d.getTime()) ? 0 : d.getTime();
      }
      items = items.slice().sort(function (a, b) {
        return notifStamp(b && b.at) - notifStamp(a && a.at);
      });
      function whenLabel(at) {
        var raw = String(at || '');
        if (!raw) return '';
        var d = new Date(raw);
        if (isNaN(d.getTime()) && /^\d{4}-\d{2}-\d{2}$/.test(raw)) d = new Date(raw + 'T12:00:00');
        if (isNaN(d.getTime())) return '';
        return d.toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
      }
      list.innerHTML = items.map(function (it) {
        var cls = 'admin-notif-item' + (it.unread ? ' is-unread' : '');
        var t = String(it.title || 'Notification').replace(/</g, '&lt;');
        var b = String(it.body || '').replace(/</g, '&lt;');
        var h = hrefOf(it);
        var when = whenLabel(it.at).replace(/</g, '&lt;');
        var id = String(it.id || '').replace(/"/g, '&quot;');
        var at = String(it.at || '').replace(/"/g, '&quot;');
        return '<button type="button" class="' + cls + '" data-href="' + h + '" data-id="' + id + '" data-at="' + at + '"><b>' + t + '</b>'
          + (when ? '<small class="admin-notif-time">' + when + '</small>' : '')
          + '<span>' + b + '</span></button>';
      }).join('');
      list.querySelectorAll('.admin-notif-item').forEach(function (el) {
        el.addEventListener('click', function () {
          var id = el.getAttribute('data-id') || '';
          var at = el.getAttribute('data-at') || '';
          var wasUnread = el.classList.contains('is-unread');
          if (wasUnread && id.indexOf('rdv-') === 0) {
            var bag = {};
            try { bag = JSON.parse(sessionStorage.getItem('pf_admin_rdv_read') || '{}') || {}; } catch (e) {}
            bag[id] = 1;
            try { sessionStorage.setItem('pf_admin_rdv_read', JSON.stringify(bag)); } catch (e) {}
          }
          if (wasUnread) {
            el.classList.remove('is-unread');
            if (dot && !dot.hidden && dot.textContent !== '99+') {
              var n = (parseInt(dot.textContent, 10) || 1) - 1;
              if (n < 1) { dot.hidden = true; dot.textContent = ''; }
              else dot.textContent = String(n);
            }
          }
          var go = el.getAttribute('data-href') || '/';
          if (!wasUnread || !id || id.indexOf('rdv-') === 0) {
            if (go) window.location.href = go;
            return;
          }
          var fd = new FormData();
          fd.append('ajax', 'admin_notif_read');
          fd.append('id', id);
          fd.append('at', at);
          fetch('/', { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).finally(function () {
            if (go) window.location.href = go;
          });
        });
      });
    }
    function rdvSig(j) {
      if (!j || !j.success) return '';
      var today = parseInt(j.today, 10) || 0;
      var soon = (j.soon || []).map(function (s) { return String(s.code || '') + ':' + String(s.minutes || ''); }).join(',');
      return String(j.today_key || '') + '|' + today + '|' + soon;
    }
    function rdvSoonAt(id) {
      var bag = {};
      try { bag = JSON.parse(localStorage.getItem('pf_admin_rdv_soon_at') || '{}') || {}; } catch (e) { bag = {}; }
      if (!bag || typeof bag !== 'object') bag = {};
      if (!bag[id]) {
        bag[id] = new Date().toISOString();
        try { localStorage.setItem('pf_admin_rdv_soon_at', JSON.stringify(bag)); } catch (e) {}
      }
      return String(bag[id] || '');
    }
    function rdvNotes(j) {
      var out = [];
      if (!j || !j.success) return out;
      var sig = rdvSig(j);
      rdvSigNow = sig;
      var mute = '';
      try { mute = sessionStorage.getItem('pf_admin_rdv_mute') || ''; } catch (e) {}
      var seen = mute === '1' || (mute && mute === sig);
      if (mute === '1') {
        try { sessionStorage.setItem('pf_admin_rdv_mute', sig); } catch (e) {}
      }
      var today = parseInt(j.today, 10) || 0;
      var readBag = {};
      try { readBag = JSON.parse(sessionStorage.getItem('pf_admin_rdv_read') || '{}') || {}; } catch (e) {}
      if (today > 0) {
        var jourId = 'rdv-jour-' + String(j.today_key || '');
        out.push({
          id: jourId,
          title: 'Rendez-vous du jour',
          body: today === 1 ? "Aujourd'hui vous avez 1 rendez-vous." : "Aujourd'hui vous avez " + today + " rendez-vous.",
          unread: !seen && !readBag[jourId],
          action: 'ouvrir_rdv',
          ref: '',
          at: String(j.today_key || '') + 'T08:00:00'
        });
      }
      (j.soon || []).forEach(function (s) {
        var mins = parseInt(s.minutes, 10) || 30;
        var who = String(s.nom || '').trim() || 'un client';
        var code = String(s.code || '').trim();
        var soonId = 'rdv-soon-' + code + '-' + String(j.today_key || '');
        out.push({
          id: soonId,
          title: 'Rendez-vous dans ' + mins + ' min',
          body: 'Il reste ' + mins + ' minute' + (mins > 1 ? 's' : '') + ' avant le rendez-vous de ' + who + (code ? ' (' + code + ').' : '.'),
          unread: !seen && !readBag[soonId],
          action: 'ouvrir_rdv',
          ref: '',
          at: rdvSoonAt(soonId)
        });
      });
      return out;
    }
    function load() {
      if (stopped || document.hidden) return;
      var mine = ++ticket;
      busy = true;
      Promise.all([
        post('admin_notifs').catch(function () { return { items: [], unread: 0 }; }),
        fetch('/rendez-vous.php?ajax=badge', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).catch(function () { return null; })
      ]).then(function (pair) {
        if (mine !== ticket) return;
        var data = pair[0] || { items: [], unread: 0 };
        var extra = rdvNotes(pair[1]);
        var extraUnread = extra.filter(function (it) { return it.unread; }).length;
        data.items = extra.concat(data.items || []);
        data.unread = (parseInt(data.unread, 10) || 0) + extraUnread;
        paint(data);
      }).catch(function () {}).then(function () { if (mine === ticket) busy = false; });
    }
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var on = panel.hasAttribute('hidden');
      if (on) panel.removeAttribute('hidden');
      else panel.setAttribute('hidden', '');
      if (on) load();
    });
    document.addEventListener('click', function (e) {
      if (!panel.hasAttribute('hidden') && !panel.contains(e.target) && e.target !== btn) {
        panel.setAttribute('hidden', '');
      }
    });
    if (all) all.addEventListener('click', function (e) {
      e.stopPropagation();
      if (stopped) return;
      try { sessionStorage.setItem('pf_admin_rdv_mute', rdvSigNow || '1'); } catch (err) {}
      post('admin_notifs_read').then(function () { load(); }).catch(function () { load(); });
    });
    load();
    setInterval(load, 20000);
    window.pfAdminDropChannel = function (channel) {
      function dec(node) {
        if (!node || node.hidden) return;
        if (node.textContent === '99+') return;
        var n = parseInt(node.textContent, 10) || 0;
        if (n < 1) return;
        n -= 1;
        if (n < 1) {
          node.hidden = true;
          node.textContent = '';
        } else {
          node.textContent = String(n);
        }
      }
      dec(document.getElementById('nav-msg-' + channel));
      dec(document.getElementById('nav-msg-count'));
      dec(document.getElementById('admin-notif-dot'));
    };
  })();
  (function () {
    var node = document.getElementById('nav-rdv-count');
    if (!node) return;
    function paint(n) {
      n = parseInt(n, 10) || 0;
      if (n < 1) {
        node.hidden = true;
        node.textContent = '';
        return;
      }
      node.hidden = false;
      node.textContent = n > 99 ? '99+' : String(n);
    }
    function load() {
      fetch('/rendez-vous.php?ajax=badge', { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (j) { paint(j && j.count); })
        .catch(function () {});
    }
    load();
    setInterval(load, 20000);
  })();
})();
</script>
<div id="pf-call" hidden data-ring="/call-ring.php" data-act="/call-ring.php" data-ajax="">
  <div class="pf-call-card">
    <p id="pf-call-title">Appel entrant</p>
    <span class="pf-call-av"><i class="fa-solid fa-user"></i></span>
    <strong id="pf-call-who">WhatsApp</strong>
    <b id="pf-call-time" hidden>00:00</b>
    <p id="pf-call-err"></p>
    <div class="pf-call-actions" id="pf-call-ring">
      <button type="button" id="pf-call-no"><i class="fa-solid fa-phone-slash"></i><small>Annuler</small></button>
      <button type="button" id="pf-call-yes"><i class="fa-solid fa-phone"></i><small>Répondre</small></button>
    </div>
    <div class="pf-call-actions" id="pf-call-live" hidden>
      <button type="button" id="pf-call-end"><i class="fa-solid fa-phone-slash"></i><small>Raccrocher</small></button>
    </div>
    <audio id="pf-call-audio" autoplay playsinline></audio>
  </div>
</div>
<style>
  #pf-call{position:fixed;inset:0;z-index:2147483646;display:flex;align-items:center;justify-content:center;width:100%;height:100%;height:100dvh;background:#111;padding:1rem;touch-action:manipulation}
  #pf-call[hidden]{display:none !important}
  .pf-call-card{width:min(360px,100%);background:#1c1c1e;color:#fff;border-radius:28px;padding:2rem 1.2rem 1.5rem;text-align:center}
  #pf-call-title{margin:0 0 1.2rem;font-size:1.35rem}
  .pf-call-av{width:74px;height:74px;border-radius:50%;border:2px solid rgba(255,255,255,.35);display:inline-flex;align-items:center;justify-content:center;font-size:1.6rem}
  #pf-call-who{display:block;margin:.8rem 0 .4rem}
  #pf-call-time{display:block;margin:.2rem 0 .8rem;font-size:2rem;letter-spacing:.06em}
  #pf-call-time[hidden]{display:none !important}
  #pf-call-err{min-height:1.1rem;margin:0 0 .5rem;color:#fecaca;font-size:.85rem}
  .pf-call-actions{display:flex;justify-content:center;gap:2.2rem}
  .pf-call-actions[hidden]{display:none !important}
  .pf-call-actions button{appearance:none;-webkit-appearance:none;border:0;background:transparent;color:#fff;display:flex;flex-direction:column;align-items:center;gap:.45rem;font:inherit;cursor:pointer;padding:.5rem .7rem;touch-action:manipulation}
  .pf-call-actions button i{width:72px;height:72px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.35rem;pointer-events:none}
  .pf-call-actions small{pointer-events:none;font-size:.85rem}
  #pf-call-no i,#pf-call-end i{background:#e53935}
  #pf-call-yes i{background:#43a047}
</style>
<script>
(function () {
  var box = document.getElementById('pf-call');
  if (!box) return;
  document.documentElement.appendChild(box);
  var title = document.getElementById('pf-call-title');
  var who = document.getElementById('pf-call-who');
  var timeEl = document.getElementById('pf-call-time');
  var err = document.getElementById('pf-call-err');
  var ring = document.getElementById('pf-call-ring');
  var live = document.getElementById('pf-call-live');
  var audio = document.getElementById('pf-call-audio');
  var current = '';
  var offer = '';
  var phase = '';
  var pc = null;
  var mic = null;
  var tick = null;
  function deskId() {
    try {
      var v = sessionStorage.getItem('pf-call-desk');
      if (!v) {
        v = 'd' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
        sessionStorage.setItem('pf-call-desk', v);
      }
      return v;
    } catch (e) { return 'desk'; }
  }
  function note(msg) { if (err) err.textContent = msg || ''; }
  function show(call) {
    if (phase === 'live') return;
    if (!call || !call.id) {
      if (phase === 'ring') return;
      box.hidden = true;
      return;
    }
    phase = 'ring';
    current = String(call.id);
    if (call.sdp) offer = String(call.sdp);
    who.textContent = call.from || 'WhatsApp';
    title.textContent = 'Appel entrant';
    timeEl.hidden = true;
    ring.hidden = false;
    live.hidden = true;
    box.hidden = false;
  }
  function applyWatch(j) {
    var watch = (j && j.watch) || [];
    var row = null;
    var i;
    for (i = 0; i < watch.length; i++) {
      if (String(watch[i].id) === current) { row = watch[i]; break; }
    }
    if (!row || !current) return false;
    if (row.status === 'ended') {
      var msg = row.ended_by === 'caller' ? 'Appel terminé par l’appelant.' : 'Appel terminé.';
      note(msg);
      title.textContent = msg;
      ring.hidden = true;
      live.hidden = true;
      phase = 'busy';
      stopMedia();
      setTimeout(closeScreen, 1100);
      return true;
    }
    if ((row.status === 'live' || row.status === 'claimed') && row.desk && row.desk !== deskId()) {
      note('Pris en charge par ' + (row.taken_by || 'un agent'));
      title.textContent = 'Pris en charge';
      ring.hidden = true;
      live.hidden = true;
      phase = 'busy';
      stopMedia();
      setTimeout(closeScreen, 1100);
      return true;
    }
    return false;
  }
  function pull() {
    fetch(box.getAttribute('data-ring'), { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (current && applyWatch(j)) return;
        if (phase === 'live' || phase === 'busy') return;
        var list = (j && j.calls) || [];
        show(list.length ? list[0] : null);
      })
      .catch(function () {});
  }
  function post(kind, sdp) {
    var fd = new FormData();
    fd.append('id', current);
    fd.append('do', kind);
    fd.append('desk', deskId());
    if (sdp) fd.append('sdp', sdp);
    return fetch(box.getAttribute('data-act'), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function stopMedia() {
    if (tick) clearInterval(tick);
    tick = null;
    if (mic) mic.getTracks().forEach(function (t) { t.stop(); });
    mic = null;
    if (pc) { try { pc.close(); } catch (e) {} }
    pc = null;
    if (audio) audio.srcObject = null;
  }
  function closeScreen() {
    stopMedia();
    phase = '';
    current = '';
    offer = '';
    note('');
    box.hidden = true;
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function startCount() {
    var t0 = Date.now();
    title.textContent = 'En appel';
    timeEl.hidden = false;
    timeEl.textContent = '00:00';
    ring.hidden = true;
    live.hidden = false;
    phase = 'live';
    if (tick) clearInterval(tick);
    tick = setInterval(function () {
      var s = Math.floor((Date.now() - t0) / 1000);
      timeEl.textContent = pad(Math.floor(s / 60)) + ':' + pad(s % 60);
    }, 250);
  }
  function waitIce(conn) {
    return new Promise(function (resolve) {
      if (conn.iceGatheringState === 'complete') { resolve(); return; }
      var done = function () {
        if (conn.iceGatheringState !== 'complete') return;
        conn.removeEventListener('icegatheringstatechange', done);
        resolve();
      };
      conn.addEventListener('icegatheringstatechange', done);
      setTimeout(resolve, 2500);
    });
  }
  function answer() {
    if (!current || phase === 'live') return;
    note('');
    if (!navigator.mediaDevices || !window.RTCPeerConnection) {
      note('Ce téléphone ne peut pas prendre l’appel.');
      return;
    }
    if (!offer) {
      note('L’appel arrive. Réessayez dans une seconde.');
      pull();
      return;
    }
    navigator.mediaDevices.getUserMedia({ audio: true, video: false }).then(function (stream) {
      mic = stream;
      pc = new RTCPeerConnection({ iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] });
      pc.ontrack = function (ev) {
        if (!audio) return;
        audio.srcObject = ev.streams[0];
        var play = audio.play();
        if (play && play.catch) play.catch(function () {});
      };
      stream.getTracks().forEach(function (t) { pc.addTrack(t, stream); });
      return pc.setRemoteDescription({ type: 'offer', sdp: offer });
    }).then(function () {
      return pc.createAnswer();
    }).then(function (ans) {
      return pc.setLocalDescription(ans);
    }).then(function () {
      return waitIce(pc);
    }).then(function () {
      return post('accept', pc.localDescription ? pc.localDescription.sdp : '');
    }).then(function (j) {
      if (!j || !j.success) {
        stopMedia();
        note((j && j.message) || 'L’appel n’a pas pu être pris.');
        if (j && j.taken) setTimeout(closeScreen, 1100);
        return;
      }
      startCount();
    }).catch(function (e) {
      stopMedia();
      note(e && e.name === 'NotAllowedError' ? 'Autorisez le micro pour répondre.' : 'Connexion de l’appel impossible.');
    });
  }
  document.getElementById('pf-call-no').addEventListener('click', function () {
    post('reject').then(closeScreen, closeScreen);
  });
  document.getElementById('pf-call-yes').addEventListener('click', answer);
  document.getElementById('pf-call-end').addEventListener('click', function () {
    post('end').then(function (j) {
      if (!j || !j.success) { note((j && j.message) || 'Raccrochage impossible.'); return; }
      closeScreen();
    }, function () { note('Raccrochage impossible.'); });
  });
  pull();
  setInterval(pull, 1000);
})();
</script>
</body>
</html>
