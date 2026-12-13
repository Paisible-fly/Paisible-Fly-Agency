<?php
/**
 * Fichier principal du sous-domaine https://admin.paisiblefly.com/
 * Comme admin.php : connexion, puis Accueil (vidéo + globe Paisible Fly).
 */
try {
    require_once __DIR__ . '/bootstrap.php';
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Erreur admin : ' . $e->getMessage();
    exit;
}

if (!$logged) {
    require __DIR__ . '/views/login.php';
    exit;
}

$pageTitle = 'Accueil';
$pageNav = 'accueil';
require __DIR__ . '/layout/header.php';
?>
<section id="view-accueil" class="is-on">
  <div class="accueil-stage">
    <div class="accueil-canvas">
      <video id="accueil-video" class="accueil-bg-video"
             src="https://paisiblefly.com/accueil-adm.mp4"
             autoplay muted loop playsinline webkit-playsinline preload="metadata"></video>
      <div class="accueil-wave w1"></div>
      <div class="accueil-wave w2"></div>
      <div class="accueil-brand">
        <div class="plane"><i class="fa-solid fa-plane-up"></i></div>
        <h2>PAISIBLE FLY<span>Agency</span></h2>
        <div class="accueil-dots" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
      </div>
    </div>
  </div>
</section>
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
    v.addEventListener('error', function () {
      v.pause();
      v.removeAttribute('src');
    }, { once: true });
    ['loadeddata', 'canplay'].forEach(function (ev) {
      v.addEventListener(ev, function () { kick(v); }, { once: true });
    });
  }
})();
</script>
<?php
require __DIR__ . '/layout/footer.php';
