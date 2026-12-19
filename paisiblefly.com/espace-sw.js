/* Paisible Fly — Espace client Web Push (MDN Service Worker) */
const PF_ESPACE_SW = 'pf-espace-push-v20260826';

self.addEventListener('install', function (event) {
  self.skipWaiting();
});

self.addEventListener('activate', function (event) {
  event.waitUntil(self.clients.claim());
});

self.addEventListener('push', function (event) {
  event.waitUntil((async function () {
    let title = 'Paisible Fly';
    let body = 'Nouveau message de l’agence';
    let url = '/utilisateurs';
    let kind = 'message';
    let tag = 'pf-espace-msg';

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
          if (raw.title) title = String(raw.title);
          if (raw.body) body = String(raw.body);
          if (raw.url) url = String(raw.url);
          if (raw.kind) kind = String(raw.kind);
          if (raw.tag) tag = String(raw.tag);
        }
      }
    } catch (_) {}

    const opts = {
      body: body,
      icon: '/assets/pwa/icon-192.png',
      badge: '/assets/pwa/icon-192.png',
      tag: tag || ('pf-espace-' + kind + '-' + Date.now()),
      renotify: true,
      requireInteraction: kind === 'message' || kind === 'call',
      vibrate: [200, 100, 200],
      data: { url: url, kind: kind }
    };
    await self.registration.showNotification(title, opts);
  })());
});

self.addEventListener('notificationclick', function (event) {
  const meta = (event.notification && event.notification.data) || {};
  event.notification.close();
  let target = String(meta.url || '/utilisateurs');
  try {
    const u = new URL(target, self.location.origin);
    target = u.pathname + u.search + u.hash;
  } catch (_) {}

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
      for (let i = 0; i < list.length; i++) {
        const c = list[i];
        if (c && c.url && c.url.indexOf(self.location.origin) === 0) {
          try { c.focus(); } catch (_) {}
          try { c.navigate(target); } catch (_) {}
          try { c.postMessage({ type: 'PF_ESPACE_OPEN', url: target, kind: meta.kind || '' }); } catch (_) {}
          return;
        }
      }
      if (self.clients.openWindow) {
        return self.clients.openWindow(target);
      }
    })
  );
});
