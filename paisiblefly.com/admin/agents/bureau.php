<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
pf_sub_require_login();
$pageTitle = 'Agent Bureau';
$pageNav = 'agents';
$pageAgentKind = 'bureau';
$pageSub = 'Équipe et comptes du bureau';

function pf_bureau_agents(): array
{
    $out = array();
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $seen = array();
    foreach (glob($dir . '/AB-*.json') ?: array() as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row) || empty($row['agent_valide']) || strtoupper((string) ($row['agent_kind'] ?? '')) !== 'AB') {
            continue;
        }
        $st = strtolower(trim((string) ($row['status'] ?? '')));
        if (in_array($st, array('rejete', 'rejeté', 'refuse', 'refusé', 'rejected', 'non_retenu', 'non-retenu'), true)) {
            continue;
        }
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        if ($code === '' || isset($seen[$code])) {
            continue;
        }
        $seen[$code] = true;
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $out[] = array(
            'code' => $code,
            'nom' => trim((string) ($pl['nom_complet'] ?? '')),
            'email' => trim((string) ($pl['email'] ?? '')),
            'tel' => trim((string) ($pl['telephone'] ?? '')),
            'commune' => trim((string) ($pl['commune'] ?? '')),
        );
    }
    return $out;
}

$pfBureau = pf_bureau_agents();
$pfBureauOpen = strtoupper(trim((string) ($_GET['dossier'] ?? '')));
$pfBureauDossier = null;
if (preg_match('/^AB-\d{3}-\d{3}$/', $pfBureauOpen)) {
    foreach ($pfBureau as $agent) {
        if ((string) ($agent['code'] ?? '') === $pfBureauOpen) {
            $pfBureauDossier = $agent;
            break;
        }
    }
}
require dirname(__DIR__) . '/layout/header.php';
?>
<style>
.ag-blocs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem;width:100%;max-width:760px}
.hub-bloc{--bloc-accent:#2563eb;position:relative;background:#fff;border-radius:1.35rem;border:1px solid #e8eef7;padding:1.2rem 1.05rem 1.05rem 1.2rem;min-height:112px;overflow:hidden;box-shadow:0 10px 26px rgba(15,40,80,.08);cursor:pointer}
.hub-bloc::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--bloc-accent)}
.hub-bloc-tag{position:absolute;top:0;left:0;padding:.3rem .7rem;border-radius:0 0 .85rem 0;font-size:.62rem;font-weight:900;letter-spacing:.08em;color:#fff;background:var(--bloc-accent)}
.hub-bloc-body{display:flex;align-items:center;gap:.75rem;margin-top:1.4rem}
.hub-bloc-ico{width:2.7rem;height:2.7rem;border-radius:.9rem;display:inline-flex;align-items:center;justify-content:center;font-size:1.25rem;color:var(--bloc-accent);background:#eff6ff}
.hub-bloc-label{flex:1;font-size:.95rem;font-weight:800;color:#0f172a;line-height:1.25}
.b-ag-add{--bloc-accent:#059669}
.b-ag-add .hub-bloc-ico{background:#ecfdf5}
.ag-bureau-list{margin-top:1.2rem;max-width:760px;display:flex;flex-direction:column;gap:.55rem}
.ag-bureau-list h2{margin:0 0 .2rem;font-size:.95rem;color:#0f172a}
.ag-bureau-row{background:#fff;border:1px solid #e8eef7;border-radius:.9rem;padding:.75rem .9rem;box-shadow:0 8px 18px rgba(15,40,80,.06)}
.ag-bureau-row strong{display:block;color:#0b3d6e}
.ag-bureau-row span{color:#64748b;font-size:.8rem}
.ag-open{max-width:760px;margin-top:1rem;background:#fff;border:1px solid #e8eef7;border-radius:1.1rem;padding:1rem 1.05rem;box-shadow:0 12px 28px rgba(15,40,80,.08)}
.ag-open-head{display:flex;justify-content:space-between;align-items:center;gap:.6rem;margin-bottom:.7rem}
.ag-open-head strong{color:#0b3d6e;font-size:1.05rem}
.ag-open-head a{background:#0b3d6e;color:#fff;border-radius:.7rem;padding:.4rem .75rem;font-weight:800;font-size:.82rem;text-decoration:none}
.ag-open p{margin:.2rem 0;color:#0f172a;font-weight:700}
.ag-valid{margin-top:.85rem;border:0;border-radius:.85rem;padding:.72rem 1rem;font:inherit;font-weight:800;color:#fff;background:#94a3b8;display:inline-flex;align-items:center;gap:.4rem}
.ag-valid.is-on{background:linear-gradient(135deg,#f97316,#ea580c)}
@media(max-width:700px){.ag-blocs{grid-template-columns:1fr}}
</style>
<section class="ag-blocs"<?= is_array($pfBureauDossier) ? ' hidden' : '' ?>>
  <article class="hub-bloc">
    <span class="hub-bloc-tag">BLOC 01</span>
    <div class="hub-bloc-body">
      <span class="hub-bloc-ico"><i class="fa-solid fa-users"></i></span>
      <span class="hub-bloc-label">Toute les agents</span>
    </div>
  </article>
  <article class="hub-bloc b-ag-add">
    <span class="hub-bloc-tag">BLOC 02</span>
    <div class="hub-bloc-body">
      <span class="hub-bloc-ico"><i class="fa-solid fa-user-plus"></i></span>
      <span class="hub-bloc-label">Ajouter Agent</span>
    </div>
  </article>
</section>
<?php if (is_array($pfBureauDossier)): ?>
<article class="ag-open">
  <div class="ag-open-head">
    <strong><?= htmlspecialchars((string) $pfBureauDossier['code'], ENT_QUOTES, 'UTF-8') ?></strong>
    <a href="/agents/bureau.php">Fermer</a>
  </div>
  <p><?= htmlspecialchars((string) ($pfBureauDossier['nom'] !== '' ? $pfBureauDossier['nom'] : '—'), ENT_QUOTES, 'UTF-8') ?></p>
  <p><?= htmlspecialchars((string) ($pfBureauDossier['tel'] !== '' ? $pfBureauDossier['tel'] : '—'), ENT_QUOTES, 'UTF-8') ?></p>
  <p><?= htmlspecialchars((string) ($pfBureauDossier['email'] !== '' ? $pfBureauDossier['email'] : '—'), ENT_QUOTES, 'UTF-8') ?></p>
  <p><?= htmlspecialchars((string) ($pfBureauDossier['commune'] !== '' ? $pfBureauDossier['commune'] : '—'), ENT_QUOTES, 'UTF-8') ?></p>
  <button type="button" class="ag-valid is-on"><i class="fa-solid fa-circle-check"></i> Validation</button>
</article>
<?php endif; ?>
<div class="ag-bureau-list"<?= is_array($pfBureauDossier) ? ' hidden' : '' ?>>
  <h2>Agents validés</h2>
  <?php if ($pfBureau === array()): ?>
    <p>Aucun agent de bureau validé pour le moment.</p>
  <?php else: ?>
    <?php foreach ($pfBureau as $agent): ?>
      <article class="ag-bureau-row">
        <strong><?= htmlspecialchars((string) $agent['code'], ENT_QUOTES, 'UTF-8') ?></strong>
        <span><?= htmlspecialchars(trim((string) $agent['nom'] . ($agent['email'] !== '' ? ' · ' . $agent['email'] : '')), ENT_QUOTES, 'UTF-8') ?></span>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/layout/footer.php'; ?>
