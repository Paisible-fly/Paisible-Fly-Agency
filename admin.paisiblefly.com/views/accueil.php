<section id="view-accueil" class="is-on">
  <div class="accueil-stage">
    <div class="accueil-canvas">
      <video id="accueil-video" class="accueil-bg-video"
             src="<?= htmlspecialchars($pfAdminVideo, ENT_QUOTES, 'UTF-8') ?>"
             autoplay muted loop playsinline webkit-playsinline preload="auto"></video>
      <div class="accueil-wave w1"></div>
      <div class="accueil-wave w2"></div>
      <div class="accueil-brand">
        <div class="plane"><i class="fa-solid fa-plane-up"></i></div>
        <h2>PAISIBLE FLY<span>Agency</span></h2>
        <div class="accueil-dots" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
      </div>
      <div class="accueil-orbit">
        <div class="accueil-globe" aria-hidden="true">
          <canvas id="accueil-earth"></canvas>
        </div>
        <span class="accueil-plane p1" aria-hidden="true"><i class="fa-solid fa-plane"></i></span>
        <span class="accueil-plane p2" aria-hidden="true"><i class="fa-solid fa-plane"></i></span>
        <span class="accueil-plane p3" aria-hidden="true"><i class="fa-solid fa-plane"></i></span>
      </div>
    </div>
  </div>
</section>
<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r160/three.min.js"></script>
<script>
(function () {
  function kick(v) {
    if (!v) return;
    v.muted = true;
    v.defaultMuted = true;
    v.playsInline = true;
    var p = v.play();
    if (p && typeof p.catch === 'function') p.catch(function () {});
  }
  var v = document.getElementById('accueil-video');
  kick(v);
  if (v) {
    ['loadeddata', 'canplay'].forEach(function (ev) {
      v.addEventListener(ev, function () { kick(v); }, { once: true });
    });
  }
  function bootGlobe() {
    if (typeof THREE === 'undefined') return;
    var c = document.getElementById('accueil-earth');
    if (!c || c.getAttribute('data-globe') === '1') return;
    c.setAttribute('data-globe', '1');
    try {
      var scene = new THREE.Scene();
      var camera = new THREE.PerspectiveCamera(28, 1, 0.1, 20);
      camera.position.set(0, 0.08, 4.15);
      var renderer = new THREE.WebGLRenderer({ canvas: c, antialias: true, alpha: true });
      renderer.setClearColor(0x000000, 0);
      scene.add(new THREE.AmbientLight(0xffffff, 1.05));
      var sun = new THREE.DirectionalLight(0xffffff, 0.55);
      sun.position.set(-0.4, 0.8, 3.2);
      scene.add(sun);
      var mat = new THREE.MeshPhongMaterial({ color: 0x1e5a9a, shininess: 12 });
      var earth = new THREE.Mesh(new THREE.SphereGeometry(1.18, 48, 48), mat);
      scene.add(earth);
      var loader = new THREE.TextureLoader();
      loader.setCrossOrigin('anonymous');
      loader.load(
        'https://cdn.jsdelivr.net/gh/mrdoob/three.js@r160/examples/textures/planets/earth_atmos_2048.jpg',
        function (tex) {
          try { tex.colorSpace = THREE.SRGBColorSpace; } catch (e1) {}
          mat.map = tex;
          mat.color.setHex(0xffffff);
          mat.needsUpdate = true;
        }
      );
      function resize() {
        var box = (c.parentElement || c).getBoundingClientRect();
        var w = Math.max(2, Math.round(box.width));
        var h = Math.max(2, Math.round(box.height || box.width));
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        renderer.setSize(w, h, false);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
      }
      resize();
      window.addEventListener('resize', resize);
      (function tick() {
        requestAnimationFrame(tick);
        earth.rotation.y += 0.003;
        renderer.render(scene, camera);
      })();
    } catch (err) {}
  }
  setTimeout(bootGlobe, 200);
  window.addEventListener('load', bootGlobe);
})();
</script>
