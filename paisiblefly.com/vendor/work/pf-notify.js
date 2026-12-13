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
    return self.registration.showNotification(title, {
      body: body,
      tag: tag,
      renotify: false,
      data: { url: data.url || '/' }
    });
  }));
});
self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var url = (event.notification.data && event.notification.data.url) || '/';
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    if (list.length && list[0].focus) return list[0].focus();
    if (self.clients.openWindow) return self.clients.openWindow(url);
  }));
});