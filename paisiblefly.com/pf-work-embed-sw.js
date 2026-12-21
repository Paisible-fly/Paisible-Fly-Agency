self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) {
  event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', function (event) {
  var url;
  try { url = new URL(event.request.url); } catch (e) { return; }
  if (!/\/passeport-(basic|standard|premium|credit)\.php$/i.test(url.pathname)) return;
  var work = url.search.indexOf('embed=work') !== -1;
  event.respondWith(fetch(event.request).then(function (res) {
    var type = (res.headers.get('content-type') || '').toLowerCase();
    if (type.indexOf('text/html') === -1) return res;
    return res.text().then(function (html) {
      var extra = '<script src="/assets/js/pf-passeport-thanks-loader.js"><\/script>';
      if (work) {
        extra += '<style id="pf-work-clear">html,body{background:transparent!important;background-image:none!important;background-color:transparent!important}</style>';
        html = html.replace(/passeport-(basic|standard|premium|credit)\.php\?from=iframe(?!&embed=work)/gi, 'passeport-$1.php?from=iframe&embed=work');
      }
      html = html.replace(/<\/head>/i, extra + '</head>');
      var headers = new Headers(res.headers);
      headers.delete('content-length');
      return new Response(html, { status: res.status, statusText: res.statusText, headers: headers });
    });
  }));
});
