<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Loader Paisible Fly</title>
<style>
  html,body{margin:0;min-height:100%;font-family:Segoe UI,Arial,sans-serif;background:#e8eef5;color:#0b3d6e;}
  .pf-ld-overlay{
    position:fixed;inset:0;z-index:2;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18px;
    background:rgba(11,61,110,.58);
  }
  .pf-ld{position:relative;width:280px;height:280px;aspect-ratio:1/1;}
  .pf-ld-spin,.pf-ld-core{position:absolute;inset:0;width:100%;height:100%;pointer-events:none;}
  .pf-ld-spin{display:block;overflow:visible;animation:pf-ld-spin 2.2s linear infinite;transform-origin:50% 50%;}
  .pf-ld-core{z-index:2;object-fit:contain;}
  .pf-ld-text{margin:0;font-weight:700;font-size:15px;letter-spacing:.04em;color:#fff;}
  @keyframes pf-ld-spin{to{transform:rotate(360deg)}}
  @media (prefers-reduced-motion:reduce){.pf-ld-spin{animation:none}}
  .bar{
    position:fixed;left:0;right:0;bottom:0;z-index:3;
    display:flex;gap:10px;justify-content:center;flex-wrap:wrap;
    padding:14px;background:#0b3d6e;color:#fff;
  }
  .bar button{
    border:0;border-radius:999px;padding:10px 18px;font-weight:800;cursor:pointer;
    background:#fff;color:#0b3d6e;
  }
  .bar button:disabled{opacity:.6;cursor:wait;}
  canvas{display:none;}
</style>
</head>
<body>
  <div class="pf-ld-overlay" role="status" aria-label="Chargement">
    <div class="pf-ld">
      <svg class="pf-ld-spin" id="arcs" viewBox="0 0 200 200" aria-hidden="true">
        <g fill="none" stroke-linecap="round" stroke-width="9">
          <path d="M 23 72 A 82 82 0 0 1 141 29" stroke="#1A56D6"/>
          <path d="M 177 72 A 82 82 0 0 1 128 177" stroke="#F5C400"/>
          <path d="M 153 163 A 82 82 0 0 1 47 163" stroke="#E10613"/>
        </g>
      </svg>
      <img class="pf-ld-core" id="core" src="../assets/pf-loader/logo-core.png" alt="Paisible Fly">
    </div>
    <p class="pf-ld-text">Chargement…</p>
  </div>
  <div class="bar">
    <button type="button" id="btn-webm">Télécharger la vidéo (WebM)</button>
  </div>
  <canvas id="cv" width="640" height="640"></canvas>
<script>
(function () {
  var coreImg = document.getElementById('core');
  var cv = document.getElementById('cv');
  var ctx = cv.getContext('2d');
  var size = cv.width;
  var period = 2200;
  var cx = size / 2, cy = size / 2, r = size * 0.41, lw = size * 0.045;

  function drawArcs(rot) {
    ctx.save();
    ctx.translate(cx, cy);
    ctx.rotate(rot);
    ctx.lineCap = 'round';
    ctx.lineWidth = lw;
    function arc(color, a0, a1) {
      ctx.beginPath();
      ctx.strokeStyle = color;
      ctx.arc(0, 0, r, a0, a1);
      ctx.stroke();
    }
    var d = Math.PI / 180;
    arc('#1A56D6', 200 * d, 300 * d);
    arc('#F5C400', 340 * d, 75 * d);
    arc('#E10613', 55 * d, 135 * d);
    ctx.restore();
  }

  function frame(t) {
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, size, size);
    drawArcs((t % period) / period * Math.PI * 2);
    var pad = size * 0.06;
    ctx.drawImage(coreImg, pad, pad, size - pad * 2, size - pad * 2);
  }

  function waitCore() {
    if (coreImg.complete && coreImg.naturalWidth) return Promise.resolve();
    return new Promise(function (ok, err) { coreImg.onload = ok; coreImg.onerror = err; });
  }

  document.getElementById('btn-webm').onclick = function () {
    var btn = this;
    btn.disabled = true;
    waitCore().then(function () {
      var stream = cv.captureStream(30);
      var mime = MediaRecorder.isTypeSupported('video/webm;codecs=vp9')
        ? 'video/webm;codecs=vp9' : 'video/webm';
      var rec = new MediaRecorder(stream, { mimeType: mime, videoBitsPerSecond: 2500000 });
      var chunks = [];
      rec.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
      rec.onstop = function () {
        var blob = new Blob(chunks, { type: 'video/webm' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'paisible-fly-loader.webm';
        a.click();
        btn.disabled = false;
      };
      var t0 = performance.now();
      function tick(now) {
        frame(now - t0);
        if (now - t0 < 4400) requestAnimationFrame(tick);
        else rec.stop();
      }
      rec.start();
      requestAnimationFrame(tick);
    }).catch(function () { btn.disabled = false; });
  };
})();
</script>
</body>
</html>
