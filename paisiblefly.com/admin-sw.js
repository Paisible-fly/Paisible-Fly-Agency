/* Paisible Fly Admin — Service Worker PWA + push + appels */
const PF_SW_VERSION = 'pf-admin-pwa-v20260825os2';
const PF_SW_PRECACHE = [
  '/assets/pwa/manifest.webmanifest',
  '/assets/pwa/icon-192.png',
  '/assets/pwa/icon-512.png',
  '/assets/pwa/icon-180.png',
  '/assets/pwa/icon-maskable-512.png'
];

self.addEventListener('install', function (event) {
  /* Pas de skipWaiting auto — évite le redémarrage de l’app en plein usage */
  event.waitUntil(
    caches.open(PF_SW_VERSION).then(function (cache) {
      return cache.addAll(PF_SW_PRECACHE).catch(function () {});
    })
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.map(function (k) {
        if (k !== PF_SW_VERSION) return caches.delete(k);
      }));
    }).then(function () {
      return self.clients.claim();
    })
  );
});

function buildCallOpts(title, body, url, threadId, callId, fromName, extra) {
  extra = extra || {};
  const keyna = !!extra.keyna_voice;
  const tag = String(extra.tag || (keyna ? 'pf-keyna-voice' : 'pf-incoming-call'));
  return {
    body: body,
    icon: '/assets/pwa/icon-192.png',
    badge: '/assets/pwa/icon-192.png',
    tag: tag,
    renotify: true,
    requireInteraction: true,
    silent: false,
    vibrate: [700, 160, 700, 160, 900, 200, 700],
    actions: [
      { action: 'answer', title: 'Répondre' },
      { action: 'reject', title: 'Rejeter' }
    ],
    data: {
      url: url,
      kind: 'call',
      keyna_voice: keyna ? 1 : 0,
      thread_id: threadId || '',
      call_id: callId || '',
      from_name: fromName || ''
    }
  };
}

self.addEventListener('push', function (event) {
  event.waitUntil((async function () {
    let title = 'Paisible Fly Admin';
    let body = 'Nouvelle activité';
    let kind = 'info';
    let url = '/admin.php';
    let tag = 'pf-admin';
    let threadId = '';
    let callId = '';
    let fromName = '';
    let keynaVoice = 0;
    let fromPayload = false;

    try {
      if (event.data) {
        let raw = null;
        try { raw = event.data.json(); } catch (_) {
          try {
            const t = await event.data.text();
            raw = t ? JSON.parse(t) : null;
          } catch (_2) { raw = null; }
        }
        if (raw && typeof raw === 'object') {
          fromPayload = true;
          if (raw.title) title = String(raw.title);
          if (raw.body) body = String(raw.body);
          if (raw.kind) kind = String(raw.kind);
          if (raw.url) url = String(raw.url);
          if (raw.tag) tag = String(raw.tag);
          threadId = String(raw.thread_id || '');
          callId = String(raw.call_id || '');
          fromName = String(raw.from_name || '');
          keynaVoice = raw.keyna_voice ? 1 : 0;
        }
      }
    } catch (_) {}

    if (!fromPayload) {
      try {
        const res = await fetch('/admin.php?ajax=admin_push_peek', {
          credentials: 'include',
          cache: 'no-store',
          headers: { Accept: 'application/json' }
        });
        const data = await res.json();
        if (data && data.item) {
          title = String(data.item.title || title);
          body = String(data.item.body || body);
          kind = String(data.item.kind || kind);
          url = String(data.item.url || url);
          tag = String(data.item.tag || tag);
          threadId = String(data.item.thread_id || threadId);
          callId = String(data.item.call_id || callId);
          fromName = String(data.item.from_name || fromName);
          keynaVoice = data.item.keyna_voice ? 1 : keynaVoice;
        }
      } catch (_) {}
    }

    if (kind === 'call_taken' || kind === 'call_end') {
      const notifs = await self.registration.getNotifications({ tag: 'pf-keyna-voice' });
      notifs.forEach(function (n) { try { n.close(); } catch (_) {} });
      const notifs2 = await self.registration.getNotifications({ tag: 'pf-incoming-call' });
      notifs2.forEach(function (n) { try { n.close(); } catch (_) {} });
      const clientsListEnd = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
      clientsListEnd.forEach(function (c) {
        try {
          c.postMessage({
            type: 'PF_PUSH_EVENT',
            kind: kind,
            keyna_voice: 1,
            call_id: callId,
            from_name: fromName,
            title: title,
            body: body
          });
        } catch (_) {}
      });
      return;
    }

    let opts;
    if (kind === 'call') {
      if (keynaVoice && (!url || url.indexOf('pf_keyna_call') < 0) && callId) {
        url = '/admin.php?pf_keyna_call=' + encodeURIComponent(callId);
      }
      opts = buildCallOpts(title, body, url, threadId, callId, fromName, {
        keyna_voice: keynaVoice,
        tag: tag
      });
    } else {
      /* Tag unique par événement → chaque message s’affiche même app fermée */
      const uniqTag = tag && tag !== 'pf-admin'
        ? tag
        : ('pf-admin-' + kind + '-' + Date.now() + '-' + Math.floor(Math.random() * 1e6));
      opts = {
        body: body,
        icon: '/assets/pwa/icon-192.png',
        badge: '/assets/pwa/icon-192.png',
        tag: uniqTag,
        renotify: true,
        requireInteraction: kind === 'chat' || kind === 'whatsapp' || kind === 'whatsapp_call' || kind === 'info',
        vibrate: [220, 100, 220, 100, 320],
        silent: false,
        data: {
          url: url,
          kind: kind,
          thread_id: threadId,
          call_id: callId,
          from_name: fromName
        }
      };
    }
    await self.registration.showNotification(title, opts);
    const clientsList = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    clientsList.forEach(function (c) {
      try {
        c.postMessage({
          type: 'PF_PUSH_EVENT',
          kind: kind,
          keyna_voice: keynaVoice,
          thread_id: threadId,
          call_id: callId,
          from_name: fromName,
          title: title,
          body: body,
          url: url
        });
      } catch (_) {}
    });
  })());
});

self.addEventListener('message', function (event) {
  const data = event && event.data ? event.data : null;
  if (!data || typeof data !== 'object') return;
  /* SKIP_WAITING seulement si demandé explicitement (jamais auto en session) */
  if (data.type === 'SKIP_WAITING') {
    self.skipWaiting();
    return;
  }
  if (data.type === 'PF_NOTIFY') {
    const kind = String(data.kind || 'info');
    const title = String(data.title || 'Paisible Fly Admin');
    const url = String(data.url || '/admin.php');
    const threadId = String(data.thread_id || '');
    const callId = String(data.call_id || '');
    const fromName = String(data.from_name || '');
    const body = String(data.body || '');
    const keynaVoice = data.keyna_voice ? 1 : 0;
    let opts;
    if (kind === 'call') {
      opts = buildCallOpts(title, body, url, threadId, callId, fromName, {
        keyna_voice: keynaVoice,
        tag: data.tag || ''
      });
    } else {
      opts = {
        body: body,
        icon: data.icon || '/assets/pwa/icon-192.png',
        badge: '/assets/pwa/icon-192.png',
        tag: String(data.tag || 'pf-admin'),
        renotify: !!data.renotify,
        requireInteraction: !!data.requireInteraction,
        silent: !!data.silent,
        vibrate: [220, 100, 220],
        data: { url: url, kind: kind, thread_id: threadId, call_id: callId, from_name: fromName }
      };
    }
    event.waitUntil(self.registration.showNotification(title, opts));
  }
});

self.addEventListener('notificationclick', function (event) {
  const meta = (event.notification && event.notification.data) || {};
  const action = String(event.action || '');
  event.notification.close();

  let target = String(meta.url || '/admin.php');
  try {
    const u = new URL(target, self.location.origin);
    if (meta.kind === 'call' || action === 'answer' || action === 'reject') {
      if (meta.keyna_voice) {
        if (meta.call_id) u.searchParams.set('pf_keyna_call', String(meta.call_id));
      } else {
        u.searchParams.set('pf_call', '1');
        if (meta.call_id) u.searchParams.set('pf_call_id', String(meta.call_id));
      }
      if (meta.thread_id) u.searchParams.set('pf_thread', String(meta.thread_id));
      if (action === 'answer') u.searchParams.set('pf_call_action', 'answer');
      if (action === 'reject') u.searchParams.set('pf_call_action', 'reject');
      if (!action && meta.kind === 'call') u.searchParams.set('pf_call_action', 'show');
    } else if (meta.kind === 'chat') {
      u.searchParams.set('pf_chat', '1');
      if (meta.thread_id) u.searchParams.set('pf_thread', String(meta.thread_id));
    } else if (meta.kind === 'whatsapp' || meta.kind === 'whatsapp_call') {
      u.searchParams.set('pf_view', 'whatsapp');
    }
    target = u.pathname + u.search + u.hash;
  } catch (_) {}

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
      for (let i = 0; i < clientList.length; i++) {
        const c = clientList[i];
        if (!c || !c.url) continue;
        if (c.url.indexOf('/admin') >= 0) {
          try {
            c.postMessage({
              type: 'PF_OPEN',
              kind: meta.kind || (action ? 'call' : ''),
              keyna_voice: meta.keyna_voice ? 1 : 0,
              thread_id: meta.thread_id || '',
              call_id: meta.call_id || '',
              call_action: action || (meta.kind === 'call' ? 'show' : ''),
              from_name: meta.from_name || ''
            });
          } catch (_) {}
          if (typeof c.focus === 'function') return c.focus();
        }
      }
      if (self.clients.openWindow) {
        return self.clients.openWindow(target);
      }
    })
  );
});

self.addEventListener('notificationclose', function () {});

self.addEventListener('fetch', function (event) {
  const req = event.request;
  if (!req || req.method !== 'GET') return;

  let url;
  try {
    url = new URL(req.url);
  } catch (_) {
    return;
  }
  if (url.origin !== self.location.origin) return;

  const path = url.pathname || '';
  if (
    path.indexOf('/admin') === 0 ||
    path.indexOf('/api/') === 0 ||
    url.search.indexOf('ajax=') >= 0
  ) {
    event.respondWith(
      fetch(req).catch(function () {
        return caches.match(req);
      })
    );
    return;
  }

  if (path.indexOf('/assets/pwa/') === 0) {
    event.respondWith(
      caches.match(req).then(function (hit) {
        if (hit) return hit;
        return fetch(req).then(function (res) {
          if (res && res.ok) {
            const copy = res.clone();
            caches.open(PF_SW_VERSION).then(function (c) { c.put(req, copy); });
          }
          return res;
        });
      })
    );
  }
});
