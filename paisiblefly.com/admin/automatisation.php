<?php
/**
 * Paramètres → Automatisation — mêmes rubriques que admin.php.
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$pageAuto = strtolower(trim((string) ($_GET['p'] ?? '')));
$titles = array(
    'regles' => 'Règles',
    'chatbots' => 'Chatbots',
    'routage' => 'Routage',
    'materiel' => 'Matériel de réponse',
);
$pageTitle = isset($titles[$pageAuto]) ? $titles[$pageAuto] : 'Automatisation';
$pageSub = 'Rappels, mails, tâches auto';
$pageNav = 'set';
$pageSetTab = 'auto';
require __DIR__ . '/layout/header.php';
?>
<style>
.set-wrap{max-width:860px;margin:0 auto;padding:.2rem .1rem 1.4rem}
.set-card{background:#fff;border:1px solid #e8eef7;border-radius:1rem;padding:1.1rem 1.15rem;box-shadow:0 8px 20px rgba(15,40,80,.06)}
.set-card h3{margin:0 0 .4rem;color:#0b3d6e;font-size:1rem;font-weight:900}
.set-card p{margin:0;color:#64748b;font-size:.82rem;font-weight:650;line-height:1.45}
.pf-msg-pick{text-align:center;color:#0b3d6e;padding:2.4rem 1rem}
.pf-msg-pick h2{font-size:1.1rem;font-weight:800}
</style>
<div class="set-wrap">
<?php if ($pageAuto === '' || !isset($titles[$pageAuto])) { ?>
  <div class="pf-msg-pick"><h2>Choisissez une option Automatisation à gauche</h2></div>
<?php } else { ?>
  <div class="set-card">
    <h3><?= htmlspecialchars($titles[$pageAuto]) ?></h3>
    <p>Rubrique reprise du menu admin.php. Les règles Keyna / rappels restent stockées sur le site principal ; le détail éditable de cet écran sera branché ensuite, comme pour chaque canal Messages.</p>
  </div>
<?php } ?>
</div>
<?php require __DIR__ . '/layout/footer.php';
