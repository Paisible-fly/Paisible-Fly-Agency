/* pf-notify 3 — affiche tout de suite, même application fermée */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });
self.addEventListener('push', function (event) {
  var data = {};
  try { data = event.data ? event.data.json() : {}; }
  catch (e) { data = { title: 'Paisible Fly', body: '' }; }
  var title = data.title || 'Paisible Fly';
  var body = data.body || '';
  var tag = data.tag || 'pf-work';
  event.waitUntil(self.registration.getNotifications().then(function (list) {
    list.forEach(function (n) {
      if (n.tag === tag || (body && n.body === body)) n.close();
    });
    var note = self.registration.showNotification(title, {
      body: body,
      tag: tag,
      renotify: data.kind === 'call',
      requireInteraction: data.kind === 'call',
      vibrate: data.kind === 'call' ? [300, 120, 300, 120, 300] : undefined,
      actions: data.kind === 'call' ? [{ action: 'accept', title: 'Répondre' }, { action: 'reject', title: 'Rejeter' }] : [],
      data: { url: data.url || '/', kind: data.kind || '', call_id: data.call_id || '' }
    });
    if (data.kind !== 'call' || !data.call_id) return note;
    return Promise.all([note, self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
      list.forEach(function (c) {
        c.postMessage({ type: 'pf-call', id: data.call_id, from: body || 'WhatsApp' });
      });
    })]);
  }));
});
self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var data = event.notification.data || {};
  var url = data.url || '/';
  if (data.kind === 'call' && event.action === 'reject' && data.call_id) {
    var fd = new FormData();
    fd.append('ajax', 'call_act');
    fd.append('id', data.call_id);
    fd.append('do', 'reject');
    event.waitUntil(fetch('/?ajax=call_act', { method: 'POST', body: fd, credentials: 'include' }));
    return;
  }
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    var ping = function (client) {
      if (data.kind === 'call' && data.call_id && client && client.postMessage) {
        client.postMessage({ type: 'pf-call', id: data.call_id, from: data.from || 'WhatsApp' });
      }
    };
    if (list.length && list[0].focus) {
      ping(list[0]);
      if (list[0].navigate) return list[0].navigate(url).then(function (c) { ping(c); return c.focus(); });
      return list[0].focus();
    }
    if (self.clients.openWindow) return self.clients.openWindow(url);
  }));
});