<?php
/**
 * Suivi Agent — menu Agents, avant Statistique.
 * URL : https://admin.paisiblefly.com/suivi-agent.php
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$pageTitle = 'Suivi Agent';
$pageSub = 'Dossiers des agents';
$pageNav = 'agents';
$pageAgent = 'suivi';
require __DIR__ . '/layout/header.php';

$items = array(
    array('icon' => 'fa-ticket', 'label' => 'Tombola Visa', 'href' => '/tombola-visa.php'),
    array('icon' => 'fa-plane-departure', 'label' => 'Entrée Express Canada', 'href' => ''),
    array('icon' => 'fa-ticket', 'label' => 'DV Lottery', 'href' => ''),
    array('icon' => 'fa-stamp', 'label' => 'Demande Visa', 'href' => '/visa.php'),
    array('icon' => 'fa-passport', 'label' => 'Passeport', 'href' => '/passeport-hub.php'),
);
?>
<style>
.suivi-agent{max-width:36rem}
.suivi-agent h2{margin:0 0 .35rem;color:#0b3d6e;font-size:1.15rem}
.suivi-agent p{margin:0 0 1rem;color:#64748b;font-size:.88rem}
.suivi-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:.55rem}
.suivi-list a,.suivi-list span{
  display:flex;align-items:center;gap:.75rem;
  background:#fff;border:1px solid #e2e8f0;border-radius:1rem;
  padding:.85rem 1rem;font-weight:800;color:#0b3d6e;
}
.suivi-list a:hover{border-color:#93c5fd;background:#f8fbff}
.suivi-list span{color:#94a3b8}
.suivi-list i{width:1.4rem;text-align:center;color:#1565c0}
.suivi-list span i{color:#94a3b8}
</style>
<section class="suivi-agent" aria-label="Suivi Agent">
  <h2>Suivi Agent</h2>
  <p>Les dossiers suivis par les agents, comme dans l’espace Work.</p>
  <ul class="suivi-list">
    <?php foreach ($items as $item) { ?>
      <li>
        <?php if ($item['href'] !== '') { ?>
          <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>">
            <i class="fa-solid <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
            <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
          </a>
        <?php } else { ?>
          <span>
            <i class="fa-solid <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
            <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
          </span>
        <?php } ?>
      </li>
    <?php } ?>
  </ul>
</section>
<?php require __DIR__ . '/layout/footer.php';
