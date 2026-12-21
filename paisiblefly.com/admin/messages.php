<?php
/**
 * Messages — sous-menu canaux (comme admin.php).
 * URL : https://admin.paisiblefly.com/messages.php
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$pageTitle = 'Messages';
$pageSub = 'Choisissez un canal à gauche';
$pageNav = 'messages';
require __DIR__ . '/layout/header.php';
?>
<style>
.app-content{padding:0 !important}
#view-messages-pick{
  position:relative;overflow:hidden;min-height:calc(100vh - 72px);
  display:flex;align-items:center;justify-content:center;
  background:linear-gradient(120deg,#dbeafe,#ccfbf1,#fef9c3,#e9d5ff,#fce7f3,#bae6fd);
  background-size:340% 340%;
  animation:pfMsgPickShift 16s ease-in-out infinite;
}
#view-messages-pick::before,#view-messages-pick::after{content:'';position:absolute;inset:-15%;pointer-events:none}
#view-messages-pick::before{
  background:
    radial-gradient(circle at 18% 28%,rgba(56,189,248,.72),transparent 42%),
    radial-gradient(circle at 82% 22%,rgba(167,139,250,.62),transparent 40%),
    radial-gradient(circle at 72% 78%,rgba(45,212,191,.68),transparent 46%),
    radial-gradient(circle at 24% 80%,rgba(251,191,36,.55),transparent 42%);
  filter:blur(8px);
  animation:pfMsgPickOrbs 18s ease-in-out infinite alternate;
}
#view-messages-pick::after{
  background:radial-gradient(circle at 50% 48%,rgba(255,255,255,.55),transparent 36%);
  animation:pfMsgPickPulse 7s ease-in-out infinite;
}
@keyframes pfMsgPickShift{0%{background-position:0% 40%}50%{background-position:100% 60%}100%{background-position:0% 40%}}
@keyframes pfMsgPickOrbs{0%{transform:translate3d(-4%,-2%,0) scale(1)}100%{transform:translate3d(5%,3%,0) scale(1.08)}}
@keyframes pfMsgPickPulse{0%,100%{opacity:.55}50%{opacity:1}}
.pf-msg-pick{
  position:relative;z-index:1;text-align:center;color:#0b3d6e;max-width:34rem;
  padding:2.1rem 2.3rem;border-radius:1.4rem;background:rgba(255,255,255,.62);
  box-shadow:0 0 0 1px rgba(255,255,255,.85),0 16px 40px rgba(14,165,233,.16),0 0 36px rgba(45,212,191,.28);
}
.pf-msg-pick i{font-size:2rem;color:#0d9488;filter:drop-shadow(0 0 12px rgba(13,148,136,.55))}
.pf-msg-pick h2{margin:.85rem 0 0;font-size:1.25rem;font-weight:800;line-height:1.45}
</style>
<section id="view-messages-pick" aria-label="Choisir un canal">
  <div class="pf-msg-pick">
    <i class="fa-solid fa-inbox" aria-hidden="true"></i>
    <h2>Veuillez choisir une option à gauche pour y accéder</h2>
  </div>
</section>
<?php require __DIR__ . '/layout/footer.php';
