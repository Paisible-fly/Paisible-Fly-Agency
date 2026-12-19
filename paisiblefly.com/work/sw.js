self.addEventListener('install', function () {
  self.skipWaiting();
});
self.addEventListener('activate', function (event) {
  event.waitUntil(self.clients.claim());
});
function paintIconBadge(n) {
  n = parseInt(n, 10) || 0;
  if (!self.navigator || !self.navigator.setAppBadge) return Promise.resolve();
  if (n > 0) return self.navigator.setAppBadge(n);
  if (self.navigator.clearAppBadge) return self.navigator.clearAppBadge();
  return Promise.resolve();
}
self.addEventListener('message', function (event) {
  var data = event.data || {};
  if (data.type !== 'show') return;
  event.waitUntil(Promise.all([
    self.registration.showNotification(data.title || 'Paisible Fly', {
      body: data.body || '',
      tag: data.tag || 'pf-work',
      data: { url: data.url || '/', badge: parseInt(data.badge, 10) || 0 }
    }),
    paintIconBadge(data.badge)
  ]));
});
self.addEventListener('push', function (event) {
  var data = {};
  try {
    data = event.data ? event.data.json() : {};
  } catch (e) {
    data = { title: 'Paisible Fly', body: event.data ? event.data.text() : '' };
  }
  var title = data.title || 'Paisible Fly';
  var options = {
    body: data.body || '',
    tag: data.tag || 'pf-work',
    data: { url: data.url || '/', badge: parseInt(data.badge, 10) || 0 }
  };
  event.waitUntil(self.registration.getNotifications().then(function (list) {
    list.forEach(function (n) {
      if (n.tag === options.tag || (options.body && n.body === options.body)) n.close();
    });
    return self.registration.showNotification(title, options);
  }).then(function () {
    return paintIconBadge(data.badge);
  }));
});
self.addEventListener('notificationclose', function (event) {
  var n = parseInt(event.notification.data && event.notification.data.badge, 10) || 0;
  if (n > 0) event.waitUntil(paintIconBadge(n - 1));
});
self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var url = (event.notification.data && event.notification.data.url) || '/';
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    var i;
    for (i = 0; i < list.length; i++) {
      if ('navigate' in list[i]) {
        return list[i].navigate(url).then(function (client) { return client.focus(); });
      }
    }
    if (list.length) {
      list[0].focus();
      return list[0].navigate ? list[0].navigate(url) : self.clients.openWindow(url);
    }
    return self.clients.openWindow(url);
  }));
});
