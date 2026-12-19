<?php
/**
 * Statistique — mêmes compteurs que admin.php (hub bourses, RDV, passeport, newsletter).
 * URL : https://admin.paisiblefly.com/statistique.php
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
$cfgLocal = (isset($cfg) && is_array($cfg)) ? $cfg : array();

$bourse = array(
    'tous_dossiers' => 0, 'payes' => 0, 'nonconnectes' => 0, 'approuves' => 0,
    'refuses' => 0, 'rappels' => 0, 'bloques' => 0, 'photos_bad' => 0,
    'supprimes' => 0, 'mails_invalides' => 0, 'attente_24h' => 0,
);
$store = $root . '/includes/ReminderStore.php';
if (is_file($store)) {
    require_once $store;
    $generated = !empty($cfgLocal['paths']['generated']) ? (string) $cfgLocal['paths']['generated'] : ($root . '/generated');
    $connexion = !empty($cfgLocal['paths']['connexion']) ? (string) $cfgLocal['paths']['connexion'] : ($root . '/connexion');
    $siteRoot = !empty($cfgLocal['paths']['root']) ? (string) $cfgLocal['paths']['root'] : $root;
    $GLOBALS['pf_hub_cfg'] = $cfgLocal;
    if (function_exists('syncRappelsFromArchives')) {
        @syncRappelsFromArchives($siteRoot, $generated);
    }
    if (function_exists('computeHubFullStats')) {
        $stats = computeHubFullStats($generated, null, $connexion, $siteRoot);
        if (is_array($stats)) {
            foreach (array_keys($bourse) as $k) {
                if ($k === 'supprimes') {
                    continue;
                }
                $bourse[$k] = (int) ($stats[$k] ?? ($k === 'tous_dossiers' ? ($stats['nouvelles_candidatures'] ?? $stats['messages'] ?? 0) : 0));
            }
        }
    }
    $del = $root . '/includes/PfAccountDelete.php';
    if (is_file($del)) {
        require_once $del;
        if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'deletedCount')) {
            $bourse['supprimes'] = (int) PfAccountDelete::deletedCount($cfgLocal);
        }
    }
}

$rdv = array(
    'nouveaux' => 0, 'aujourdhui' => 0, 'prochains' => 0,
    'annulation' => 0, 'valides' => 0, 'rappels' => 0, 'total' => 0,
);
$rdvLib = __DIR__ . '/lib/rdv-stats.php';
if (is_file($rdvLib)) {
    require_once $rdvLib;
    if (function_exists('pf_sub_build_rdv_stats')) {
        $pack = pf_sub_build_rdv_stats();
        $c = is_array($pack['counts'] ?? null) ? $pack['counts'] : array();
        foreach (array('nouveaux', 'aujourdhui', 'prochains', 'annulation', 'valides', 'rappels') as $k) {
            $rdv[$k] = (int) ($c[$k] ?? 0);
        }
        $rdv['total'] = $rdv['nouveaux'] + $rdv['aujourdhui'] + $rdv['prochains'] + $rdv['annulation'] + $rdv['valides'] + $rdv['rappels'];
    }
}

$pp = array(
    'nif' => 0, 'formulaire' => 0, 'nif_cours' => 0, 'non_paye' => 0,
    'nif_dispo' => 0, 'bank' => 0, 'termine' => 0,
);
$nifFile = $root . '/includes/PfNifStore.php';
if (is_file($nifFile)) {
    require_once $nifFile;
    if (class_exists('PfNifStore', false) && method_exists('PfNifStore', 'listRecent')) {
        try {
            foreach (PfNifStore::listRecent(250) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $has = trim((string) ($row['nif_value'] ?? '')) !== '';
                $cours = !empty($row['is_nif_en_cours']);
                if ($cours) {
                    $pp['nif_cours']++;
                    continue;
                }
                if ($has) {
                    $pp['nif_dispo']++;
                } else {
                    $pp['nif']++;
                }
            }
        } catch (Throwable $e) {
        }
    }
}
$ppFile = $root . '/includes/PfPasseportForms.php';
if (is_file($ppFile)) {
    require_once $ppFile;
    if (class_exists('PfPasseportForms', false) && method_exists('PfPasseportForms', 'listRecent')) {
        try {
            foreach (PfPasseportForms::listRecent(300) as $f) {
                if (!is_array($f)) {
                    continue;
                }
                if (!empty($f['is_termine'])) {
                    $pp['termine']++;
                    continue;
                }
                $pp['formulaire']++;
                if (empty($f['is_paye']) && empty($f['is_bank_paye'])) {
                    $pp['non_paye']++;
                }
                if (!empty($f['is_bank_paye'])) {
                    $pp['bank']++;
                }
            }
        } catch (Throwable $e) {
        }
    }
}

$nlCount = 0;
$nlFile = $root . '/includes/PfNewsletter.php';
if (is_file($nlFile)) {
    require_once $nlFile;
    if (class_exists('PfNewsletter', false) && method_exists('PfNewsletter', 'count')) {
        try {
            $nlCount = (int) PfNewsletter::count();
        } catch (Throwable $e) {
            $nlCount = 0;
        }
    }
}

$pageTitle = 'Statistique';
$pageSub = 'Mêmes données que admin.php';
$pageNav = 'stats';
require __DIR__ . '/layout/header.php';
?>
<style>
.st-wrap{max-width:980px;margin:0 auto;padding:.2rem .15rem 1.6rem;display:flex;flex-direction:column;gap:1.15rem}
.st-sec h2{margin:0 0 .55rem;color:#0b3d6e;font-size:1.02rem;font-weight:900;display:flex;align-items:center;gap:.45rem}
.st-sec h2 a{margin-left:auto;font-size:.72rem;font-weight:800;color:#2563eb}
.st-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.85rem}
.st-card{--c:#0b3d6e;display:block;background:#fff;border:1px solid #e8eef7;border-radius:1rem;padding:.95rem 1rem;min-height:5.4rem;box-shadow:0 8px 22px rgba(15,40,80,.07);position:relative;overflow:hidden}
.st-card::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--c)}
.st-card strong{display:block;font-size:.78rem;font-weight:800;color:var(--c);margin-bottom:.35rem}
.st-card b{display:block;font-size:1.55rem;font-weight:900;color:var(--c);letter-spacing:-.02em}
.st-card span{display:block;margin-top:.15rem;font-size:.7rem;color:#64748b;font-weight:700}
.st-card.c1{--c:#0ea5e9}.st-card.c2{--c:#22c55e}.st-card.c3{--c:#8b5cf6}
.st-card.c4{--c:#ec4899}.st-card.c5{--c:#2563eb}.st-card.c6{--c:#f97316}
.st-card.c7{--c:#64748b}.st-card.c8{--c:#0ea5e9}.st-card.c9{--c:#be123c}
.st-card.c10{--c:#d97706}.st-card.c11{--c:#dc2626}
@media(max-width:900px){.st-grid{grid-template-columns:1fr 1fr}}
@media(max-width:560px){.st-grid{grid-template-columns:1fr}}
</style>
<section class="st-wrap">
  <div class="st-sec">
    <h2><i class="fa-solid fa-graduation-cap"></i> Bourses d’études <a href="/bourse.php">Ouvrir →</a></h2>
    <div class="st-grid">
      <a class="st-card c1" href="/bourse.php"><strong>Tous les dossiers</strong><b><?= (int) $bourse['tous_dossiers'] ?></b></a>
      <a class="st-card c2" href="/bourse.php"><strong>Approuvés</strong><b><?= (int) $bourse['approuves'] ?></b></a>
      <a class="st-card c3" href="/bourse.php"><strong>Dossiers payés</strong><b><?= (int) $bourse['payes'] ?></b></a>
      <a class="st-card c4" href="/bourse.php"><strong>Rappel refusé</strong><b><?= (int) $bourse['refuses'] ?></b></a>
      <a class="st-card c5" href="/bourse.php"><strong>Non connectés</strong><b><?= (int) $bourse['nonconnectes'] ?></b></a>
      <a class="st-card c6" href="/bourse.php"><strong>Rappels</strong><b><?= (int) $bourse['rappels'] ?></b></a>
      <a class="st-card c7" href="/bourse.php"><strong>Comptes bloqués</strong><b><?= (int) $bourse['bloques'] ?></b></a>
      <a class="st-card c8" href="/bourse.php"><strong>Photos non conformes</strong><b><?= (int) $bourse['photos_bad'] ?></b></a>
      <a class="st-card c9" href="/bourse.php"><strong>Comptes supprimés</strong><b><?= (int) $bourse['supprimes'] ?></b></a>
      <a class="st-card c10" href="/bourse.php"><strong>Attente 24 h</strong><b><?= (int) $bourse['attente_24h'] ?></b></a>
      <a class="st-card c11" href="/bourse.php"><strong>Envoi refusé</strong><b><?= (int) $bourse['mails_invalides'] ?></b></a>
    </div>
  </div>
  <div class="st-sec">
    <h2><i class="fa-regular fa-calendar"></i> Rendez-vous <a href="/rendez-vous.php">Ouvrir →</a></h2>
    <div class="st-grid">
      <a class="st-card c1" href="/rendez-vous.php"><strong>Nouveaux</strong><b><?= (int) $rdv['nouveaux'] ?></b></a>
      <a class="st-card c5" href="/rendez-vous.php"><strong>Aujourd’hui</strong><b><?= (int) $rdv['aujourdhui'] ?></b></a>
      <a class="st-card c2" href="/rendez-vous.php"><strong>Prochains</strong><b><?= (int) $rdv['prochains'] ?></b></a>
      <a class="st-card c6" href="/rendez-vous.php"><strong>Validés</strong><b><?= (int) $rdv['valides'] ?></b></a>
      <a class="st-card c11" href="/rendez-vous.php"><strong>Annulations</strong><b><?= (int) $rdv['annulation'] ?></b></a>
      <a class="st-card c10" href="/rendez-vous.php"><strong>Non respectés</strong><b><?= (int) $rdv['rappels'] ?></b></a>
    </div>
  </div>
  <div class="st-sec">
    <h2><i class="fa-solid fa-id-card"></i> Passeport / NIF <a href="/passeport.php">Ouvrir →</a></h2>
    <div class="st-grid">
      <a class="st-card c1" href="/nif.php"><strong>Demandes NIF</strong><b><?= (int) $pp['nif'] ?></b></a>
      <a class="st-card c5" href="/passeport.php"><strong>Formulaires passeport</strong><b><?= (int) $pp['formulaire'] ?></b></a>
      <a class="st-card c6" href="/nif.php"><strong>NIF en cours</strong><b><?= (int) $pp['nif_cours'] ?></b></a>
      <a class="st-card c2" href="/nif.php"><strong>NIF disponible</strong><b><?= (int) $pp['nif_dispo'] ?></b></a>
      <a class="st-card c11" href="/passeport.php"><strong>Non payés</strong><b><?= (int) $pp['non_paye'] ?></b></a>
      <a class="st-card c3" href="/bank.php"><strong>Payés Bank BCDC</strong><b><?= (int) $pp['bank'] ?></b></a>
      <a class="st-card c2" href="/passeport.php"><strong>Terminés</strong><b><?= (int) $pp['termine'] ?></b></a>
    </div>
  </div>
  <div class="st-sec">
    <h2><i class="fa-solid fa-bullhorn"></i> Marketing <a href="/newsletter.php">Ouvrir →</a></h2>
    <div class="st-grid">
      <a class="st-card c4" href="/newsletter.php"><strong>Abonnés newsletter</strong><b><?= (int) $nlCount ?></b><span>Même base que admin.php</span></a>
    </div>
  </div>
</section>
<?php require __DIR__ . '/layout/footer.php';
