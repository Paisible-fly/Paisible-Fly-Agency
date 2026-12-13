<?php
/**
 * Paramètres — sous-menu (Profil, Intégrations, Utilisateurs, Auto, Réglage, API).
 * URL : https://admin.paisiblefly.com/parametres.php
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$pageTitle = 'Paramètres';
$pageSub = 'Choisissez une option à gauche';
$pageNav = 'set';
require __DIR__ . '/layout/header.php';
?>
<style>
.app-content{padding:0 !important}
#view-set-pick{
  position:relative;overflow:hidden;min-height:calc(100vh - 72px);
  display:flex;align-items:center;justify-content:center;
  background:linear-gradient(120deg,#dbeafe,#e0e7ff,#ccfbf1,#fef9c3,#e9d5ff);
  background-size:340% 340%;animation:pfMsgPickShift 16s ease-in-out infinite;
}
#view-set-pick::before{content:'';position:absolute;inset:-15%;pointer-events:none;
  background:radial-gradient(circle at 20% 30%,rgba(11,61,110,.28),transparent 42%),
    radial-gradient(circle at 80% 70%,rgba(14,165,233,.35),transparent 46%);filter:blur(8px)}
@keyframes pfMsgPickShift{0%{background-position:0% 40%}50%{background-position:100% 60%}100%{background-position:0% 40%}}
.pf-msg-pick{position:relative;z-index:1;text-align:center;color:#0b3d6e;max-width:34rem;
  padding:2.1rem 2.3rem;border-radius:1.4rem;background:rgba(255,255,255,.62);
  box-shadow:0 0 0 1px rgba(255,255,255,.85),0 16px 40px rgba(14,165,233,.16)}
.pf-msg-pick i{font-size:2rem;color:#0b3d6e}
.pf-msg-pick h2{margin:.85rem 0 0;font-size:1.25rem;font-weight:800;line-height:1.45}
</style>
<section id="view-set-pick" aria-label="Choisir une option Paramètres">
  <div class="pf-msg-pick">
    <i class="fa-solid fa-gear" aria-hidden="true"></i>
    <h2>Veuillez choisir une option à gauche pour y accéder</h2>
  </div>
</section>
<?php require __DIR__ . '/layout/footer.php';
