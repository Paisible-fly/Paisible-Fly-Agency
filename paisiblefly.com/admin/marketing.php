<?php
/**
 * Marketing — sous-menu (Newsletter, SMS PUB, WhatsApp).
 * URL : https://admin.paisiblefly.com/marketing.php
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$pageTitle = 'Marketing';
$pageSub = 'Choisissez une option à gauche';
$pageNav = 'marketing';
require __DIR__ . '/layout/header.php';
?>
<style>
.app-content{padding:0 !important;background:#070b1c}
#view-mkt-pick{
  position:relative;overflow:hidden;min-height:calc(100vh - 72px);
  display:flex;align-items:center;justify-content:center;
  background:#070b1c;
}
#view-mkt-pick .mkt-bg-video{
  position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center;
  z-index:0;pointer-events:none;background:#070b1c;
}
#view-mkt-pick::after{
  content:'';position:absolute;inset:0;z-index:1;pointer-events:none;
  background:rgba(7,11,28,.22);
}
.pf-msg-pick{
  position:relative;z-index:2;text-align:center;color:#0b3d6e;max-width:34rem;
  padding:2.1rem 2.3rem;border-radius:1.4rem;background:rgba(255,255,255,.72);
  box-shadow:0 0 0 1px rgba(255,255,255,.85),0 16px 40px rgba(7,11,28,.22);
}
.pf-msg-pick i{font-size:2rem;color:#e61e25}
.pf-msg-pick h2{margin:.85rem 0 0;font-size:1.25rem;font-weight:800;line-height:1.45}
@media (prefers-reduced-motion: reduce){
  #view-mkt-pick .mkt-bg-video{display:none}
}
</style>
<section id="view-mkt-pick" aria-label="Choisir une option Marketing">
  <video class="mkt-bg-video" id="mkt-bg-video" autoplay muted loop playsinline preload="metadata" aria-hidden="true">
    <source src="https://paisiblefly.com/univer-4.mp4" type="video/mp4">
  </video>
  <div class="pf-msg-pick">
    <i class="fa-solid fa-bullhorn" aria-hidden="true"></i>
    <h2>Veuillez choisir une option à gauche pour y accéder</h2>
  </div>
</section>
<script>
(function () {
  var v = document.getElementById('mkt-bg-video');
  if (!v) return;
  v.muted = true;
  v.addEventListener('error', function () {
    v.pause();
    v.removeAttribute('src');
    while (v.firstChild) v.removeChild(v.firstChild);
  });
  var p = v.play();
  if (p && p.catch) p.catch(function () {});
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
