<?php
/**
 * Bourses d'Études — un fichier à la racine du sous-domaine.
 * URL : https://admin.paisiblefly.com/bourse.php
 * Compteurs : même moteur que admin.php (ReminderStore / generated).
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

function pf_bourse_norm_code(string $raw): string
{
    $d = strtoupper(trim(str_replace(' ', '', $raw)));
    if (preg_match('/^\d{6}$/', $d)) {
        return 'B-' . substr($d, 0, 3) . '-' . substr($d, 3, 3);
    }
    if (preg_match('/^B-?(\d{3})-?(\d{3})$/', $d, $m)) {
        return 'B-' . $m[1] . '-' . $m[2];
    }
    return '';
}

function pf_bourse_open_dossier(array $cfg, string $dossier): array
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $dossier = pf_bourse_norm_code($dossier);
    if ($dossier === '') {
        return array('success' => false, 'message' => 'Numéro dossier invalide.');
    }
    $delFile = $root . '/includes/PfAccountDelete.php';
    if (is_file($delFile)) {
        require_once $delFile;
        if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'isDeleted')) {
            if (PfAccountDelete::isDeleted($dossier, $cfg)) {
                return array(
                    'success' => false,
                    'message' => 'Désolé, ce numéro de dossier n’existe pas — sûrement il a été supprimé par l’administrateur.',
                    'deleted' => true,
                    'dossier' => $dossier,
                );
            }
        }
    }
    $profil = array(
        'nom_complet' => '', 'email' => '', 'telephone' => '', 'programme' => '', 'filiere' => '',
        'pourcentage' => null, 'date_soumission' => '', 'heure_soumission' => '',
        'photo_url' => 'https://paisiblefly.com/api/photo-dossier.php?dossier=' . rawurlencode($dossier),
        'decision' => '—',
    );
    foreach (array($root . '/generated/meta_' . $dossier . '.json', $root . '/generated/rappels/' . $dossier . '.json') as $mp) {
        if (!is_file($mp)) {
            continue;
        }
        $m = json_decode((string) @file_get_contents($mp), true);
        if (!is_array($m)) {
            continue;
        }
        foreach (array('nom_complet', 'email', 'telephone', 'programme', 'filiere', 'date_soumission', 'heure_soumission') as $k) {
            if ($profil[$k] === '' && !empty($m[$k])) {
                $profil[$k] = (string) $m[$k];
            }
        }
        if ($profil['pourcentage'] === null && isset($m['pourcentage']) && $m['pourcentage'] !== '') {
            $profil['pourcentage'] = (int) $m['pourcentage'];
        }
    }
    if ($profil['pourcentage'] !== null) {
        $profil['decision'] = ((int) $profil['pourcentage'] >= 50) ? 'Approuvée' : 'Refusée';
    }
    $chronoEndsAt = null;
    $chronoRemaining = null;
    $chronoStarted = false;
    $chronoPending = false;
    $chronoMode = null;
    $pfMeta = null;
    $paiement = null;
    $fraisPaye = false;
    $fraisConfirme = false;
    if (is_file($root . '/includes/PfMail.php')) {
        require_once $root . '/includes/PfMail.php';
        if (class_exists('PfMail', false)) {
            $pfMeta = PfMail::loadMeta($dossier);
            if (method_exists('PfMail', 'chronoStatus')) {
                $chronoStatus = PfMail::chronoStatus($pfMeta);
                $chronoEndsAt = $chronoStatus['chrono_ends_at'] ?? null;
                $chronoStarted = !empty($chronoStatus['chrono_started']);
                $chronoRemaining = $chronoStatus['chrono_remaining'] ?? null;
                $chronoPending = !empty($chronoStatus['chrono_pending']);
                $chronoMode = !empty($chronoStatus['chrono_mode']) ? (string) $chronoStatus['chrono_mode'] : null;
            }
            if (is_array($pfMeta)) {
                if (!empty($pfMeta['paiement']) && is_array($pfMeta['paiement'])) {
                    $paiement = $pfMeta['paiement'];
                }
                $fraisPaye = !empty($pfMeta['frais_dossier_paye']) || (!empty($paiement['status']));
                $fraisConfirme = method_exists('PfMail', 'isFraisConfirm')
                    ? PfMail::isFraisConfirm($dossier, $pfMeta)
                    : (!empty($pfMeta['frais_dossier_confirme']) || !empty($pfMeta['mails']['frais_admin_verified']));
            }
        }
    }
    $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
        ? (string) $cfg['paths']['connexion']
        : ($root . '/connexion');
    $dir = rtrim($connexion, '/\\') . DIRECTORY_SEPARATOR . $dossier;
    $texte = '';
    $updated = null;
    $docs = array();
    $reponsesLog = array();
    $msgFile = $dir . DIRECTORY_SEPARATOR . 'message.json';
    if (is_file($msgFile)) {
        $msg = json_decode((string) @file_get_contents($msgFile), true);
        if (is_array($msg)) {
            $texte = isset($msg['texte']) ? (string) $msg['texte'] : '';
            $updated = $msg['updated_at'] ?? null;
        }
    }
    $docsDir = $dir . DIRECTORY_SEPARATOR . 'docs';
    if (is_dir($docsDir)) {
        foreach (glob($docsDir . DIRECTORY_SEPARATOR . '*') ?: array() as $f) {
            if (is_file($f)) {
                $docs[] = array('name' => basename($f), 'size' => filesize($f));
            }
        }
    }
    $logPath = $dir . DIRECTORY_SEPARATOR . 'reponses_log.json';
    if (is_file($logPath)) {
        $prev = json_decode((string) @file_get_contents($logPath), true);
        if (is_array($prev)) {
            $reponsesLog = $prev;
        }
    }
    return array(
        'success' => true,
        'dossier' => $dossier,
        'profil' => $profil,
        'texte' => $texte,
        'updated_at' => $updated,
        'docs' => $docs,
        'reponses_log' => $reponsesLog,
        'chrono_ends_at' => $chronoEndsAt,
        'chrono_remaining' => $chronoRemaining,
        'chrono_started' => $chronoStarted,
        'chrono_pending' => $chronoPending,
        'chrono_mode' => $chronoMode,
        'frais_dossier_paye' => $fraisPaye,
        'frais_dossier_confirme' => $fraisConfirme,
        'paiement' => $paiement,
    );
}

function pf_bourse_json($out): void
{
    $flags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($out, $flags);
    exit;
}

function pf_bourse_mail_lib(): string
{
    return rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/PfMail.php';
}

if (isset($_POST['ajax']) || isset($_GET['ajax'])) {
    $ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
    $cfgAjax = is_array($cfg) ? $cfg : array();
    $rootAjax = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');

    if ($ajax === 'ouvrir_dossier') {
        pf_bourse_json(pf_bourse_open_dossier($cfgAjax, (string) ($_POST['dossier'] ?? $_GET['dossier'] ?? '')));
    }

    if ($ajax === 'send_candidat_mail') {
        $dossier = pf_bourse_norm_code((string) ($_POST['dossier'] ?? ''));
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        if ($dossier === '' || $subject === '' || $body === '') {
            pf_bourse_json(array('success' => false, 'message' => 'Objet, message et dossier requis.'));
        }
        if (!is_file(pf_bourse_mail_lib())) {
            pf_bourse_json(array('success' => false, 'message' => 'Module mail indisponible.'));
        }
        require_once pf_bourse_mail_lib();
        $metaSend = class_exists('PfMail', false) ? PfMail::loadMeta($dossier) : array();
        if (!is_array($metaSend)) {
            $metaSend = array();
        }
        $email = strtolower(trim((string) ($_POST['email'] ?? ($metaSend['email'] ?? ''))));
        $nom = trim((string) ($_POST['nom'] ?? ($metaSend['nom_complet'] ?? 'Candidat')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            pf_bourse_json(array('success' => false, 'message' => 'E-mail candidat introuvable.'));
        }
        $html = '<p style="font-family:Arial,sans-serif;font-size:15px;line-height:1.5;color:#0f172a">'
            . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</p>';
        $actionUrl = trim((string) ($_POST['action_url'] ?? ''));
        $actionLabel = trim((string) ($_POST['action_label'] ?? 'Accéder maintenant'));
        if ($actionUrl !== '' && preg_match('#^https?://#i', $actionUrl)) {
            $html .= '<p style="margin-top:18px"><a href="' . htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8')
                . '" style="display:inline-block;background:#0b3d6e;color:#fff;text-decoration:none;font-weight:800;padding:12px 18px;border-radius:10px">'
                . htmlspecialchars($actionLabel, ENT_QUOTES, 'UTF-8') . '</a></p>';
        }
        $ok = false;
        try {
            $vars = method_exists('PfMail', 'profileVars')
                ? PfMail::profileVars(array_merge($metaSend, array('dossier' => $dossier, 'nom_complet' => $nom, 'email' => $email)))
                : array();
            $ok = (bool) PfMail::sendHtml($email, $nom, $subject, $html, $vars);
        } catch (Throwable $eSend) {
            $ok = false;
        }
        pf_bourse_json(array('success' => $ok, 'message' => $ok ? ('Mail envoyé à ' . $email) : 'Échec de l’envoi.'));
    }

    if ($ajax === 'sauver_message') {
        $dossier = pf_bourse_norm_code((string) ($_POST['dossier'] ?? ''));
        $texte = trim((string) ($_POST['texte'] ?? ''));
        if ($dossier === '' || $texte === '') {
            pf_bourse_json(array('success' => false, 'message' => 'Écrivez le message pour le candidat.'));
        }
        $allowReply = !empty($_POST['allow_reply']) && in_array((string) $_POST['allow_reply'], array('1', 'true', 'on'), true);
        $allowFile = !empty($_POST['allow_file']) && in_array((string) $_POST['allow_file'], array('1', 'true', 'on'), true);
        $connexion = !empty($cfgAjax['paths']['connexion']) ? (string) $cfgAjax['paths']['connexion'] : ($rootAjax . '/connexion');
        $dir = rtrim($connexion, '/\\') . DIRECTORY_SEPARATOR . $dossier;
        $docsDir = $dir . DIRECTORY_SEPARATOR . 'docs';
        foreach (array($dir, $docsDir, $dir . DIRECTORY_SEPARATOR . 'reponses') as $d) {
            if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) {
                pf_bourse_json(array('success' => false, 'message' => 'Impossible de créer le dossier connexion.'));
            }
        }
        $msgFile = $dir . DIRECTORY_SEPARATOR . 'message.json';
        $docsMeta = array();
        if (is_file($msgFile)) {
            $prev = json_decode((string) @file_get_contents($msgFile), true);
            if (is_array($prev) && isset($prev['docs']) && is_array($prev['docs'])) {
                foreach ($prev['docs'] as $d) {
                    if (is_array($d) && !empty($d['name'])) {
                        $docsMeta[(string) $d['name']] = $d;
                    }
                }
            }
        }
        if (!empty($_FILES['docs']['name'])) {
            $names = is_array($_FILES['docs']['name']) ? $_FILES['docs']['name'] : array($_FILES['docs']['name']);
            $tmps = is_array($_FILES['docs']['tmp_name']) ? $_FILES['docs']['tmp_name'] : array($_FILES['docs']['tmp_name']);
            $errs = is_array($_FILES['docs']['error']) ? $_FILES['docs']['error'] : array($_FILES['docs']['error']);
            $sizes = is_array($_FILES['docs']['size']) ? $_FILES['docs']['size'] : array($_FILES['docs']['size']);
            $okExt = array('jpg', 'jpeg', 'png', 'gif', 'tif', 'tiff', 'pdf');
            for ($i = 0, $n = count($names); $i < $n; $i++) {
                if ((int) $errs[$i] !== UPLOAD_ERR_OK || (int) $sizes[$i] > 20 * 1024 * 1024) {
                    continue;
                }
                $safe = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename((string) $names[$i]));
                $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
                if (!in_array($ext, $okExt, true)) {
                    continue;
                }
                if (@move_uploaded_file((string) $tmps[$i], $docsDir . DIRECTORY_SEPARATOR . $safe)) {
                    $docsMeta[$safe] = array('name' => $safe, 'uploaded_at' => date('c'));
                }
            }
        }
        $payload = array(
            'dossier' => $dossier,
            'texte' => $texte,
            'updated_at' => date('c'),
            'allow_reply' => $allowReply,
            'allow_file' => $allowFile,
            'ticket_id' => 'T' . date('YmdHis') . substr(md5($dossier . microtime(true)), 0, 6),
            'replied' => false,
            'unread' => true,
            'docs' => array_values($docsMeta),
        );
        if (@file_put_contents($msgFile, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) === false) {
            pf_bourse_json(array('success' => false, 'message' => 'Impossible d\'écrire message.json'));
        }
        pf_bourse_json(array('success' => true, 'message' => 'Message enregistré pour ' . $dossier, 'docs' => $payload['docs']));
    }

    if ($ajax === 'confirm_frais_paye') {
        $dossier = pf_bourse_norm_code((string) ($_POST['dossier'] ?? $_GET['dossier'] ?? ''));
        if ($dossier === '' || !is_file(pf_bourse_mail_lib())) {
            pf_bourse_json(array('success' => false, 'message' => 'Dossier ou module mail indisponible.'));
        }
        require_once pf_bourse_mail_lib();
        $meta = PfMail::loadMeta($dossier);
        if (!is_array($meta)) {
            $meta = array();
        }
        if (!isset($meta['mails']) || !is_array($meta['mails'])) {
            $meta['mails'] = array();
        }
        $currentlyOn = method_exists('PfMail', 'isFraisConfirm')
            ? (bool) PfMail::isFraisConfirm($dossier, $meta)
            : (!empty($meta['frais_dossier_confirme']) || !empty($meta['mails']['frais_admin_verified']));
        $enableRaw = isset($_POST['enable']) ? (string) $_POST['enable'] : '';
        $enable = ($enableRaw === '') ? !$currentlyOn : in_array(strtolower($enableRaw), array('1', 'true', 'on', 'yes'), true);
        $meta['frais_dossier_paye'] = $enable;
        $meta['frais_dossier_confirme'] = $enable;
        $meta['mails']['frais_admin_verified'] = $enable;
        if (method_exists('PfMail', 'setFraisConfirmFlag')) {
            PfMail::setFraisConfirmFlag($dossier, $enable);
        }
        PfMail::saveMeta($dossier, $meta);
        if ($enable && is_file($rootAjax . '/includes/PfModuleComplet.php')) {
            try {
                require_once $rootAjax . '/includes/PfModuleComplet.php';
                if (class_exists('PfModuleComplet', false)) {
                    PfModuleComplet::deliverOnFraisActivate($dossier, $meta);
                }
            } catch (Throwable $eMod) {
            }
        }
        pf_bourse_json(array(
            'success' => true,
            'enabled' => $enable,
            'frais_dossier_confirme' => $enable,
            'message' => $enable ? 'Frais de dossier confirmés.' : 'Bloc désactivé.',
        ));
    }
}

function pf_bourse_hub_stats(array $cfg): array
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $generated = (is_array($cfg) && !empty($cfg['paths']['generated']))
        ? (string) $cfg['paths']['generated']
        : ($root . '/generated');
    $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
        ? (string) $cfg['paths']['connexion']
        : ($root . '/connexion');
    $siteRoot = (is_array($cfg) && !empty($cfg['paths']['root']))
        ? (string) $cfg['paths']['root']
        : $root;

    $empty = array(
        'success' => false,
        'tous_dossiers' => 0, 'payes' => 0, 'nonconnectes' => 0, 'approuves' => 0,
        'refuses' => 0, 'rappels' => 0, 'bloques' => 0, 'photos_bad' => 0,
        'supprimes' => 0, 'mails_invalides' => 0, 'attente_24h' => 0,
        'tous_dossiers_list' => array(), 'payes_list' => array(), 'nonconnectes_list' => array(),
        'approuves_list' => array(), 'refuses_list' => array(), 'rappels_list' => array(),
        'bloques_list' => array(), 'photos_bad_list' => array(), 'supprimes_list' => array(),
        'mails_invalides_list' => array(), 'attente_24h_list' => array(),
    );

    $store = $root . '/includes/ReminderStore.php';
    if (!is_file($store)) {
        $empty['message'] = 'ReminderStore introuvable.';
        return $empty;
    }
    require_once $store;
    if (!function_exists('computeHubFullStats')) {
        $empty['message'] = 'computeHubFullStats absent.';
        return $empty;
    }
    $GLOBALS['pf_hub_cfg'] = $cfg;
    if (function_exists('syncRappelsFromArchives')) {
        @syncRappelsFromArchives($siteRoot, $generated);
    }
    $stats = computeHubFullStats($generated, null, $connexion, $siteRoot);
    $out = array_merge($empty, array(
        'success' => true,
        'rappels' => (int) ($stats['rappels'] ?? 0),
        'refuses' => (int) ($stats['refuses'] ?? 0),
        'approuves' => (int) ($stats['approuves'] ?? 0),
        'nonconnectes' => (int) ($stats['nonconnectes'] ?? 0),
        'payes' => (int) ($stats['payes'] ?? 0),
        'tous_dossiers' => (int) ($stats['tous_dossiers'] ?? $stats['nouvelles_candidatures'] ?? $stats['messages'] ?? 0),
        'bloques' => (int) ($stats['bloques'] ?? 0),
        'photos_bad' => (int) ($stats['photos_bad'] ?? 0),
        'attente_24h' => (int) ($stats['attente_24h'] ?? 0),
        'mails_invalides' => (int) ($stats['mails_invalides'] ?? 0),
        'supprimes' => 0,
        'rappels_list' => $stats['rappels_list'] ?? array(),
        'refuses_list' => $stats['refuses_list'] ?? array(),
        'approuves_list' => $stats['approuves_list'] ?? array(),
        'nonconnectes_list' => $stats['nonconnectes_list'] ?? array(),
        'payes_list' => $stats['payes_list'] ?? array(),
        'tous_dossiers_list' => $stats['tous_dossiers_list'] ?? ($stats['nouvelles_candidatures_list'] ?? ($stats['messages_list'] ?? array())),
        'bloques_list' => $stats['bloques_list'] ?? array(),
        'photos_bad_list' => $stats['photos_bad_list'] ?? array(),
        'attente_24h_list' => $stats['attente_24h_list'] ?? array(),
        'mails_invalides_list' => $stats['mails_invalides_list'] ?? array(),
        'supprimes_list' => array(),
    ));

    $delFile = $root . '/includes/PfAccountDelete.php';
    if (is_file($delFile)) {
        require_once $delFile;
        if (class_exists('PfAccountDelete', false)) {
            $out['supprimes'] = (int) PfAccountDelete::deletedCount($cfg);
            $deletedLog = PfAccountDelete::listDeleted($cfg);
            foreach (array_slice(is_array($deletedLog) ? $deletedLog : array(), 0, 400) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $out['supprimes_list'][] = array(
                    'dossier' => (string) ($row['dossier'] ?? ''),
                    'nom_complet' => (string) ($row['nom_complet'] ?? ''),
                    'email' => (string) ($row['email'] ?? ''),
                    'telephone' => (string) ($row['telephone'] ?? ''),
                );
            }
        }
    }
    return $out;
}

$hub = array('success' => false);
try {
    $hub = pf_bourse_hub_stats(is_array($cfg) ? $cfg : array());
} catch (Throwable $e) {
    $hub = array('success' => false, 'message' => $e->getMessage());
}
$hubJson = json_encode($hub, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
if ($hubJson === false) {
    $hubJson = '{}';
}

$pageTitle = 'Bourses d\'Études';
$pageNav = 'services';
$pageService = 'bourses';
require __DIR__ . '/layout/header.php';
?>
<style>
.app-content{padding:0 !important;background:#070b1c}
#view-hub{
  position:relative;overflow:hidden;min-height:calc(100vh - 72px);
  padding:.9rem 1rem 1.4rem;background:#070b1c;
}
#view-hub .bourse-bg-video{
  position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center;
  z-index:0;pointer-events:none;background:#070b1c;
}
#view-hub::after{
  content:'';position:absolute;inset:0;z-index:1;pointer-events:none;
  background:rgba(7,11,28,.22);
}
.hub-stage{position:relative;z-index:2;max-width:920px;margin:0 auto}
@media (prefers-reduced-motion: reduce){
  #view-hub .bourse-bg-video{display:none}
}
.hub-open-wrap{position:relative;display:flex;align-items:center;justify-content:center;margin:.5rem auto 2rem;max-width:520px}
.hub-open-wrap::before,.hub-open-wrap::after{content:'';flex:1;border-top:2px dotted rgba(201,162,39,.55);margin:0 .65rem}
#btn-open-etudiants{display:inline-flex;align-items:center;justify-content:center;gap:.75rem;min-width:min(100%,340px);padding:.95rem 1.6rem;border-radius:999px;border:2px solid #c9a227;background:linear-gradient(135deg,#0a1635,#0b3d6e 45%,#06102a);color:#fff;font-size:.95rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;cursor:pointer;box-shadow:0 0 0 4px rgba(201,162,39,.12),0 14px 28px rgba(6,16,42,.28)}
#btn-open-etudiants .hub-arr{color:#e4c35a;font-weight:900}
.hub-blocs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem}
.hub-bloc{--bloc-accent:#0b3d6e;position:relative;background:#fff;border-radius:1rem;border:1px solid #e8eef7;padding:1.15rem 1rem 1rem 1.15rem;min-height:108px;overflow:hidden;box-shadow:0 8px 22px rgba(15,40,80,.08);cursor:pointer}
.hub-bloc::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--bloc-accent)}
.hub-bloc::after{content:'';position:absolute;left:0;right:0;bottom:0;height:4px;background:linear-gradient(90deg,var(--bloc-accent),transparent 85%)}
.hub-bloc-tag{position:absolute;top:0;left:0;padding:.28rem .65rem;border-radius:0 0 .75rem 0;font-size:.62rem;font-weight:900;letter-spacing:.06em;color:#fff;background:var(--bloc-accent)}
.hub-bloc-body{display:flex;align-items:center;gap:.75rem;margin-top:1.35rem}
.hub-bloc-ico{width:2.6rem;height:2.6rem;border-radius:.85rem;display:inline-flex;align-items:center;justify-content:center;font-size:1.25rem;color:var(--bloc-accent);background:#f8fafc}
.hub-bloc-label{flex:1;font-size:.92rem;font-weight:800;color:var(--bloc-accent)}
.hub-bloc-num{font-size:1.65rem;font-weight:900;color:var(--bloc-accent)}
.hub-bloc.b01{--bloc-accent:#0ea5e9}.hub-bloc.b02{--bloc-accent:#22c55e}.hub-bloc.b03{--bloc-accent:#8b5cf6}
.hub-bloc.b04{--bloc-accent:#f9a8d4}.hub-bloc.b05{--bloc-accent:#2563eb}.hub-bloc.b06{--bloc-accent:#f97316}
.hub-bloc.b07{--bloc-accent:#64748b;grid-column:1}.hub-bloc.b08{--bloc-accent:#0ea5e9;grid-column:2}
.hub-bloc.b09{--bloc-accent:#be123c;grid-column:3}.hub-bloc.b11{--bloc-accent:#dc2626;grid-column:1}
.hub-bloc.b10{--bloc-accent:#d97706;grid-column:2}
.hub-bloc.is-active{box-shadow:0 0 0 2px var(--bloc-accent)}
#modal-hub-list{display:none;position:fixed;inset:0;z-index:280;align-items:center;justify-content:center;padding:1rem}
#modal-hub-list.is-on{display:flex}
.hub-list-veil{position:absolute;inset:0;background:rgba(2,12,27,.55);backdrop-filter:blur(3px)}
.hub-list-panel{position:relative;z-index:1;width:min(640px,100%);max-height:min(82vh,720px);background:#fff;border-radius:1.15rem;box-shadow:0 24px 60px rgba(2,12,27,.28);display:flex;flex-direction:column;overflow:hidden}
.hub-list-head{padding:1rem 1.15rem .85rem;border-bottom:1px solid #e2e8f0;display:flex;align-items:flex-start;gap:.75rem}
.hub-list-head h3{margin:0;font-size:1.05rem;font-weight:900;color:#0b3d6e}
.hub-list-head p{margin:.2rem 0 0;font-size:.8rem;color:#64748b}
.hub-list-search-wrap{padding:0 1rem .65rem;border-bottom:1px solid #e2e8f0}
.hub-list-search-wrap label{display:block;font-size:.72rem;font-weight:800;color:#334155;margin-bottom:.3rem}
.hub-list-search{width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:.55rem .75rem;font-size:.9rem;font-weight:700;color:#0f172a;background:#f8fafc}
.hub-list-close{margin-left:auto;color:#94a3b8;font-size:1.15rem;background:transparent;border:0;cursor:pointer}
.hub-list-body{overflow:auto;padding:.65rem .85rem .85rem;flex:1}
.hub-list-row{display:grid;grid-template-columns:1fr auto;gap:.35rem .75rem;padding:.7rem .75rem;border:1px solid #e2e8f0;border-radius:.75rem;margin-bottom:.5rem;background:#f8fafc;width:100%;text-align:left;font:inherit;cursor:pointer}
.hub-list-row.is-openable:hover{border-color:#93c5fd;background:#eff6ff}
.hub-list-code{font-weight:900;color:#0b3d6e;font-size:.88rem}
.hub-list-name{font-weight:750;color:#0f172a}
.hub-list-meta{font-size:.74rem;color:#64748b;grid-column:1/-1}
.hub-list-open{font-size:.72rem;font-weight:800;color:#2563eb}
.hub-list-empty{text-align:center;color:#94a3b8;padding:1.5rem}
#view-profil{display:none;margin-top:1.15rem;background:#fff;border:1px solid #e2e8f0;border-radius:1.15rem;padding:1.15rem 1.25rem;box-shadow:0 12px 32px rgba(15,40,80,.08)}
#view-profil.is-on{display:block}
.pf-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:1rem}
.pf-head .code{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:1.25rem;font-weight:900;color:#0b3d6e}
.pf-card{display:flex;gap:1rem;align-items:flex-start;padding:1rem;border:1px solid #e0f2fe;border-radius:1rem;background:#f8fbff;margin-bottom:1rem}
.pf-card img{width:5rem;height:5rem;border-radius:1rem;object-fit:cover;border:2px solid #bae6fd;background:#0b3d6e}
.pf-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.65rem 1rem}
.pf-grid p{margin:0;font-size:.82rem;color:#334155}
.pf-grid strong{display:block;font-size:.68rem;letter-spacing:.04em;text-transform:uppercase;color:#64748b}
.pf-msg{margin-top:1rem;padding:.85rem 1rem;border-radius:.85rem;background:#fff7ed;border:1px solid #fed7aa;font-size:.85rem;color:#9a3412}
.pf-docs{margin-top:.85rem;font-size:.8rem;color:#475569}
#view-hub.is-profil .hub-open-wrap,#view-hub.is-profil .hub-blocs{display:none}
.pf-actions{display:flex;gap:.5rem;flex-wrap:wrap}
.pf-btn{border:1px solid #e2e8f0;background:#fff;border-radius:.85rem;padding:.5rem .9rem;font-size:.72rem;font-weight:800;color:#334155;cursor:pointer;letter-spacing:.04em}
.card{background:linear-gradient(165deg,#fff,#f8fbff);border-radius:1.15rem;border:1px solid #dbeafe;box-shadow:0 10px 28px rgba(37,99,235,.08);padding:1.15rem 1.1rem;position:relative;overflow:hidden}
.card::before{content:'';position:absolute;left:0;top:0;right:0;height:3px;background:linear-gradient(90deg,#38bdf8,#22c55e 50%,#a78bfa)}
.card-mint{background:linear-gradient(165deg,#fff,#ecfdf5);border-color:#a7f3d0}
.card-lilac{background:linear-gradient(165deg,#fff,#f5f3ff);border-color:#ddd6fe}
.card-sun{background:linear-gradient(165deg,#fff,#fff7ed);border-color:#fed7aa}
.card-sky{background:linear-gradient(165deg,#fff,#eff6ff);border-color:#bfdbfe}
.pf-cols{display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem;margin-bottom:1rem}
.pf-space{display:flex;flex-direction:column;gap:1rem}
.chk-row{display:flex;align-items:flex-start;gap:.65rem;margin-bottom:.75rem;cursor:pointer}
.chk-row input{margin-top:.2rem}
.pill{display:inline-block;border-radius:999px;padding:.15rem .55rem;font-size:.72rem;font-weight:800}
.pill-blue{background:#dbeafe;color:#1d4ed8}
.pill-green{background:#d1fae5;color:#047857}
.pill-red{background:#fee2e2;color:#b91c1c}
.admin-chrono-box{border-radius:.9rem;padding:.9rem 1rem;text-align:center;color:#fff;background:#10b981}
.admin-chrono-box.is-idle{background:#94a3b8}
.admin-chrono-box.is-urgent{background:#dc2626}
.admin-chrono-box.is-ended{background:#7f1d1d}
.admin-chrono-label{font-size:.68rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;opacity:.9}
.admin-chrono-display{margin:.25rem 0 0;font-size:1.55rem;font-weight:900;letter-spacing:.12em}
.admin-chrono-sub{margin:.35rem 0 0;font-size:.7rem;font-weight:600;opacity:.88}
#btn-send-mail{width:100%;border:0;border-radius:.85rem;background:#f97316;color:#fff;font-weight:800;padding:.7rem;cursor:pointer}
#btn-save{width:100%;border:0;border-radius:.85rem;background:#10b981;color:#fff;font-weight:800;padding:.75rem;cursor:pointer}
.pf-field{width:100%;border:1px solid #fed7aa;border-radius:.75rem;padding:.55rem .7rem;font:inherit;margin:0 0 .55rem}
.pf-field.violet{border-color:#ddd6fe}
.pf-two{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
#frais-paye-status{font-size:.75rem;margin-top:.4rem}
#frais-paye-status.is-ok{color:#047857;font-weight:700}
#frais-paye-status.is-err{color:#b91c1c;font-weight:700}
@media(max-width:1100px){.pf-cols,.pf-two{grid-template-columns:1fr}}
@media(max-width:900px){.hub-blocs{grid-template-columns:1fr}.hub-bloc.b07,.hub-bloc.b08,.hub-bloc.b09,.hub-bloc.b10,.hub-bloc.b11{grid-column:auto}.hub-open-wrap::before,.hub-open-wrap::after{display:none}.pf-grid{grid-template-columns:1fr}}
</style>
<section id="view-hub">
  <video class="bourse-bg-video" id="bourse-bg-video" autoplay muted loop playsinline preload="metadata" aria-hidden="true">
    <source src="https://paisiblefly.com/bourse.mp4" type="video/mp4">
  </video>
  <div class="hub-stage">
    <div class="hub-open-wrap">
      <button type="button" id="btn-open-etudiants">
        <span class="hub-arr">&gt;&gt;</span>
        <span>OUVRIR UN DOSSIER</span>
        <span class="hub-arr">&lt;&lt;</span>
      </button>
    </div>
    <div class="hub-blocs">
      <article class="hub-bloc b01" data-hub="tous_dossiers" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 01</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-folder-open"></i></span><span class="hub-bloc-label">Tous les dossiers</span><span class="hub-bloc-num"><?= (int) ($hub['tous_dossiers'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b03" data-hub="payes" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 03</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-file-invoice-dollar"></i></span><span class="hub-bloc-label">Dossiers Payé</span><span class="hub-bloc-num"><?= (int) ($hub['payes'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b05" data-hub="nonconnectes" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 05</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-user-xmark"></i></span><span class="hub-bloc-label">Non Connecter</span><span class="hub-bloc-num"><?= (int) ($hub['nonconnectes'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b02" data-hub="approuves" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 02</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-award"></i></span><span class="hub-bloc-label">Approuvés</span><span class="hub-bloc-num"><?= (int) ($hub['approuves'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b04" data-hub="refuses" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 04</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-circle-xmark"></i></span><span class="hub-bloc-label">Rappel Refusé</span><span class="hub-bloc-num"><?= (int) ($hub['refuses'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b06" data-hub="rappels" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 06</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-bell"></i></span><span class="hub-bloc-label">Rappels</span><span class="hub-bloc-num"><?= (int) ($hub['rappels'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b07" data-hub="bloques" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 07</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-lock"></i></span><span class="hub-bloc-label">Comptes Bloqué</span><span class="hub-bloc-num"><?= (int) ($hub['bloques'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b08" data-hub="photos_bad" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 08</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-id-card"></i></span><span class="hub-bloc-label">Photos non conformes</span><span class="hub-bloc-num"><?= (int) ($hub['photos_bad'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b09" data-hub="supprimes" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 09</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-user-slash"></i></span><span class="hub-bloc-label">Supprimé compte</span><span class="hub-bloc-num"><?= (int) ($hub['supprimes'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b11" data-hub="mails_invalides" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 11</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-envelope-circle-xmark"></i></span><span class="hub-bloc-label">Envoi refusé</span><span class="hub-bloc-num"><?= (int) ($hub['mails_invalides'] ?? 0) ?></span></div>
      </article>
      <article class="hub-bloc b10" data-hub="attente_24h" role="button" tabindex="0">
        <span class="hub-bloc-tag">BLOC 10</span>
        <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-hourglass-half"></i></span><span class="hub-bloc-label">Dossier en attente de 24H</span><span class="hub-bloc-num"><?= (int) ($hub['attente_24h'] ?? 0) ?></span></div>
      </article>
    </div>
    <section id="view-profil">
      <div class="pf-head">
        <div>
          <p style="margin:0;font-size:.72rem;color:#64748b;font-weight:800;letter-spacing:.04em;text-transform:uppercase">Dossier</p>
          <p class="code" id="ui-dossier">B-XXX-XXX</p>
        </div>
        <div class="pf-actions">
          <button type="button" id="btn-change-dossier" class="pf-btn">CHANGER DOSSIER</button>
          <button type="button" id="btn-close-dossier" class="pf-btn">FERMER</button>
        </div>
      </div>
      <div class="pf-cols">
        <div class="pf-space">
          <div class="card card-sky">
            <div class="pf-card" style="margin:0;border:0;background:transparent;padding:0;box-shadow:none">
              <img id="ui-photo" src="https://ui-avatars.com/api/?name=Etudiant&background=0b3d6e&color=fff&size=128" alt="Photo" />
              <div>
                <h3 id="ui-nom" style="margin:0 0 .35rem;font-size:1.1rem">—</h3>
                <p id="ui-tel" style="margin:0;color:#475569"><i class="fa-solid fa-phone" style="color:#0ea5e9"></i> —</p>
                <p id="ui-email" style="margin:.2rem 0 0;color:#475569"><i class="fa-solid fa-envelope" style="color:#0ea5e9"></i> —</p>
              </div>
            </div>
          </div>
          <div class="card card-sun">
            <h4 style="margin:0 0 .35rem;color:#9a3412;font-size:.88rem"><i class="fa-solid fa-envelope-open-text"></i> Envoyer un mail direct</h4>
            <p style="margin:0 0 .55rem;font-size:.72rem;color:#64748b">Destinataire : <strong id="mail-to-label">—</strong></p>
            <label style="font-size:.72rem;font-weight:800;color:#475569">Objet</label>
            <input id="mail-subject" class="pf-field" type="text" maxlength="180" placeholder="Objet du mail…" />
            <label style="font-size:.72rem;font-weight:800;color:#475569">Message</label>
            <textarea id="mail-body" class="pf-field" rows="3" placeholder="Écrivez votre message…"></textarea>
            <label style="font-size:.72rem;font-weight:800;color:#475569">Lien d’action (optionnel)</label>
            <input id="mail-link" class="pf-field" type="url" placeholder="https://…" />
            <label style="font-size:.72rem;font-weight:800;color:#475569">Texte du bouton</label>
            <input id="mail-btn-label" class="pf-field" type="text" value="Accéder maintenant" />
            <label style="font-size:.72rem;font-weight:800;color:#475569">Pièce jointe (optionnel)</label>
            <input id="mail-file" type="file" style="font-size:.75rem;margin-bottom:.55rem" />
            <button type="button" id="btn-send-mail"><i class="fa-solid fa-paper-plane"></i> ENVOYER LE MAIL</button>
            <p id="mail-status" style="margin:.45rem 0 0;font-size:.75rem;color:#64748b"></p>
          </div>
        </div>
        <div class="pf-space">
          <div class="card card-mint">
            <h4 style="margin:0 0 .75rem;color:#065f46;font-size:.88rem">Informations générales</h4>
            <dl style="margin:0">
              <div class="pf-grid" style="margin:0">
                <p><strong>Date soumission</strong><span id="ui-date">—</span></p>
                <p><strong>Heure</strong><span id="ui-heure">—</span></p>
                <p><strong>Programme</strong><span id="ui-programme">—</span></p>
                <p><strong>Filière</strong><span id="ui-filiere">—</span></p>
                <p><strong>% dossier</strong><span id="ui-pct">—</span></p>
                <p><strong>Décision</strong><span id="ui-decision">—</span></p>
              </div>
            </dl>
          </div>
          <div class="card card-mint">
            <label class="chk-row">
              <input type="checkbox" id="frais-dossier-paye" />
              <span>
                <span style="display:block;font-weight:800;color:#0f172a">Le candidat a payé le frais de dossier ?</span>
                <span style="display:block;font-size:.72rem;color:#64748b" id="frais-reserve-hint">Cliquez pour activer — reste actif jusqu’à désactivation manuelle</span>
              </span>
            </label>
            <p id="frais-paye-status"></p>
          </div>
          <div class="card card-mint">
            <p style="margin:0 0 .45rem;font-size:.72rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#065f46"><i class="fa-regular fa-clock"></i> Chronomètre candidat</p>
            <div id="admin-chrono-box" class="admin-chrono-box is-idle">
              <p class="admin-chrono-label">Temps restant</p>
              <p id="admin-chrono-display" class="admin-chrono-display">— : — : —</p>
              <p id="admin-chrono-sub" class="admin-chrono-sub">Ouvrez un dossier pour afficher le chronomètre</p>
            </div>
          </div>
        </div>
        <div class="card card-lilac">
          <h4 style="margin:0 0 .75rem;color:#5b21b6;font-size:.88rem">Autorisations</h4>
          <label class="chk-row">
            <input type="checkbox" id="allow-reply" />
            <span>
              <span style="display:block;font-weight:800">L'utilisateur vous écrit ?</span>
              <span style="display:block;font-size:.72rem;color:#64748b">Case vide = champ écriture invisible chez le candidat</span>
            </span>
          </label>
          <label class="chk-row">
            <input type="checkbox" id="allow-file" />
            <span>
              <span style="display:block;font-weight:800">Il vous envoie un fichier ?</span>
              <span style="display:block;font-size:.72rem;color:#64748b">Case vide = zone upload invisible chez le candidat</span>
            </span>
          </label>
          <label style="font-size:.72rem;font-weight:800;color:#475569">Message pour le candidat</label>
          <textarea id="texte" class="pf-field violet" rows="4" placeholder="Écrivez le message visible dans l’icône Message…"></textarea>
          <label style="font-size:.72rem;font-weight:800;color:#475569">Documents à télécharger (optionnel)</label>
          <input id="docs" type="file" multiple accept=".jpg,.jpeg,.png,.gif,.tif,.tiff,.pdf" style="font-size:.75rem;margin-bottom:.35rem" />
          <p style="margin:0 0 .65rem;font-size:.7rem;color:#64748b">JPG, PNG, GIF, TIFF, PDF — max 20 Mo / fichier</p>
          <button type="button" id="btn-save"><i class="fa-solid fa-paper-plane"></i> ENREGISTRER LE MESSAGE</button>
          <p id="status" style="margin:.5rem 0 0;text-align:center;font-size:.75rem;color:#64748b"></p>
        </div>
      </div>
      <div class="pf-two">
        <div class="card card-sky">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.65rem">
            <h4 style="margin:0;color:#0c4a6e;font-size:.88rem">Fichiers</h4>
            <span class="pill pill-blue"><i class="fa-solid fa-cloud-arrow-down"></i> TÉLÉCHARGER</span>
          </div>
          <p style="margin:0 0 .35rem;font-size:.72rem;font-weight:800;color:#64748b">Documents publiés pour l’étudiant</p>
          <ul id="list-docs" style="margin:0 0 .85rem;padding-left:1.1rem;color:#475569;font-size:.82rem"><li>Aucun</li></ul>
          <p style="margin:0 0 .35rem;font-size:.72rem;font-weight:800;color:#64748b">Fichiers envoyés par l’étudiant</p>
          <div id="list-reponses-files" style="font-size:.82rem;color:#475569">Aucun</div>
        </div>
        <div class="card card-mint">
          <h4 style="margin:0 0 .65rem;color:#065f46;font-size:.88rem">Messages</h4>
          <div style="background:#fff;border:1px solid #a7f3d0;border-radius:.85rem;padding:.75rem;margin-bottom:.75rem">
            <p style="margin:0 0 .25rem;font-size:.7rem;font-weight:800;color:#64748b">Message admin actuel</p>
            <p id="ui-msg-preview" style="margin:0;white-space:pre-wrap;font-size:.85rem">Aucun message</p>
          </div>
          <p style="margin:0 0 .35rem;font-size:.72rem;font-weight:800;color:#64748b">Réponses reçues du candidat</p>
          <div id="list-reponses" style="font-size:.82rem;color:#475569">Aucune</div>
        </div>
      </div>
    </section>
  </div>
</section>
<div id="modal-hub-list" aria-hidden="true">
  <div class="hub-list-veil" id="hub-list-veil"></div>
  <div class="hub-list-panel" role="dialog" aria-modal="true">
    <div class="hub-list-head">
      <div>
        <h3 id="hub-list-title">Dossiers</h3>
        <p id="hub-list-desc">Liste déroulante des dossiers de ce bloc.</p>
      </div>
      <button type="button" class="hub-list-close" id="hub-list-close" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="hub-list-search-wrap">
      <label for="hub-list-search">Rechercher un compte</label>
      <input type="search" id="hub-list-search" class="hub-list-search" placeholder="Ex. B-865-052, nom ou e-mail…" autocomplete="off" />
    </div>
    <div class="hub-list-body" id="hub-list-body"></div>
  </div>
</div>
<script>
window.PF_HUB_BOOT = <?= $hubJson ?>;
(function () {
  var boot = window.PF_HUB_BOOT || {};
  var titles = {
    tous_dossiers: 'Tous les dossiers', payes: 'Dossiers Payé', nonconnectes: 'Non Connecter',
    approuves: 'Approuvés', refuses: 'Rappel Refusé', rappels: 'Rappels',
    bloques: 'Comptes Bloqué', photos_bad: 'Photos non conformes', supprimes: 'Supprimé compte',
    mails_invalides: 'Envoi refusé', attente_24h: 'Dossier en attente de 24H'
  };
  var descs = {
    tous_dossiers: 'Tous les dossiers bourse reçus.',
    payes: 'Dossiers dont les frais sont payés.',
    nonconnectes: 'Dossiers approuvés non encore connectés.',
    approuves: 'Dossiers approuvés déjà connectés.',
    refuses: 'Dossiers en retard de rappel.',
    rappels: 'Tous les messages de rappel.',
    bloques: 'Comptes bloqués (chrono écoulé).',
    photos_bad: 'Photos hors norme passeport.',
    supprimes: 'Comptes étudiants supprimés.',
    mails_invalides: 'Envois refusés — mails qui n’arrivent pas.',
    attente_24h: 'Dossiers en attente de 24 heures.'
  };
  var currentRows = [];
  var currentDossier = '';
  var chronoTimer = null;
  function esc(s){return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
  function rowsFor(key){ return boot[key+'_list'] || []; }
  function paintRows(rows){
    var body=document.getElementById('hub-list-body');
    if(!body) return;
    if(!rows.length){
      body.innerHTML='<p class="hub-list-empty">Aucun dossier dans ce bloc.</p>';
      return;
    }
    body.innerHTML=rows.map(function(r){
      var code=String(r.dossier||r.code||'');
      var nom=String(r.nom_complet||r.nom||'—');
      var extra=[r.email,r.telephone].filter(Boolean).join(' · ');
      return '<button type="button" class="hub-list-row is-openable" data-open-dossier="'+esc(code)+'">'
        +'<span class="hub-list-code">'+esc(code||'—')+'</span>'
        +'<span class="hub-list-open">Ouvrir</span>'
        +'<span class="hub-list-name">'+esc(nom)+'</span>'
        +(extra?'<span class="hub-list-meta">'+esc(extra)+'</span>':'')
        +'</button>';
    }).join('');
  }
  function openList(key){
    currentRows=rowsFor(key);
    var modal=document.getElementById('modal-hub-list');
    var title=document.getElementById('hub-list-title');
    var desc=document.getElementById('hub-list-desc');
    var search=document.getElementById('hub-list-search');
    if(title) title.textContent=titles[key]||'Dossiers';
    if(desc) desc.textContent=descs[key]||'Cliquez un dossier pour ouvrir la fiche.';
    if(search) search.value='';
    paintRows(currentRows);
    if(modal){ modal.classList.add('is-on'); modal.setAttribute('aria-hidden','false'); }
    document.querySelectorAll('.hub-bloc').forEach(function(b){ b.classList.toggle('is-active', b.getAttribute('data-hub')===key); });
  }
  function closeList(){
    var modal=document.getElementById('modal-hub-list');
    if(modal){ modal.classList.remove('is-on'); modal.setAttribute('aria-hidden','true'); }
  }
  function setTxt(id,v){ var el=document.getElementById(id); if(el) el.textContent=(v==null||v==='')?'—':String(v); }
  function startChrono(data){
    var box=document.getElementById('admin-chrono-box');
    var display=document.getElementById('admin-chrono-display');
    var sub=document.getElementById('admin-chrono-sub');
    if(chronoTimer){ clearInterval(chronoTimer); chronoTimer=null; }
    if(!box||!display||!sub) return;
    var pad=function(n){ return String(n).padStart(2,'0'); };
    var fmt=function(ms){
      var s=Math.max(0,Math.floor(ms/1000));
      return pad(Math.floor(s/3600))+' : '+pad(Math.floor((s%3600)/60))+' : '+pad(s%60);
    };
    if(data.chrono_pending){
      box.className='admin-chrono-box is-idle';
      display.textContent='720 : 30 : 00';
      sub.textContent='Chrono prêt — démarrera à la prochaine connexion du candidat';
      return;
    }
    if(!data.chrono_started || !data.chrono_ends_at){
      box.className='admin-chrono-box is-idle';
      display.textContent='72 : 30 : 00';
      sub.textContent='Chronomètre non démarré (le candidat ne s’est pas encore connecté)';
      return;
    }
    var endTs=Date.parse(data.chrono_ends_at);
    if(isNaN(endTs)){
      box.className='admin-chrono-box is-idle';
      display.textContent='— : — : —';
      sub.textContent='Date de fin chronomètre invalide';
      return;
    }
    var tick=function(){
      var left=endTs-Date.now();
      display.textContent=fmt(left);
      if(left<=0){
        box.className='admin-chrono-box is-ended';
        display.textContent='00 : 00 : 00';
        sub.textContent='Temps écoulé — profil candidat verrouillé / expiré';
        if(chronoTimer){ clearInterval(chronoTimer); chronoTimer=null; }
        return;
      }
      box.className=left<24*3600*1000?'admin-chrono-box is-urgent':'admin-chrono-box';
      sub.textContent=left<24*3600*1000?'Moins de 24 h restantes':'Même chronomètre que le tableau de bord candidat';
    };
    tick();
    chronoTimer=setInterval(tick,1000);
  }
  function showProfil(data){
    var p=data.profil||{};
    currentDossier=data.dossier||'';
    var hub=document.getElementById('view-hub');
    var view=document.getElementById('view-profil');
    if(hub) hub.classList.add('is-profil');
    setTxt('ui-dossier', currentDossier||'—');
    setTxt('ui-nom', p.nom_complet||'—');
    var tel=document.getElementById('ui-tel');
    var em=document.getElementById('ui-email');
    if(tel) tel.innerHTML='<i class="fa-solid fa-phone" style="color:#0ea5e9"></i> '+esc(p.telephone||'—');
    if(em) em.innerHTML='<i class="fa-solid fa-envelope" style="color:#0ea5e9"></i> '+esc(p.email||'—');
    setTxt('mail-to-label', p.email||'—');
    setTxt('ui-programme', p.programme||'—');
    setTxt('ui-filiere', p.filiere||'—');
    setTxt('ui-pct', p.pourcentage==null||p.pourcentage===''?'—':(p.pourcentage+' %'));
    var dec=document.getElementById('ui-decision');
    if(dec){
      var ok=String(p.decision||'').toLowerCase().indexOf('approuv')!==-1;
      var bad=String(p.decision||'').toLowerCase().indexOf('refus')!==-1;
      dec.innerHTML='<span class="pill '+(ok?'pill-green':(bad?'pill-red':'pill-blue'))+'">'+esc(p.decision||'—')+'</span>';
    }
    setTxt('ui-date', p.date_soumission||'—');
    setTxt('ui-heure', p.heure_soumission||'—');
    var photo=document.getElementById('ui-photo');
    if(photo){
      photo.src=p.photo_url||('https://ui-avatars.com/api/?name='+encodeURIComponent(p.nom_complet||'Etudiant')+'&background=0b3d6e&color=fff&size=128');
      photo.onerror=function(){ this.src='https://ui-avatars.com/api/?name='+encodeURIComponent(p.nom_complet||'Etudiant')+'&background=0b3d6e&color=fff&size=128'; };
    }
    var chkF=document.getElementById('frais-dossier-paye');
    if(chkF) chkF.checked=!!data.frais_dossier_confirme || !!data.frais_dossier_paye;
    var chkR=document.getElementById('allow-reply');
    var chkFi=document.getElementById('allow-file');
    if(chkR) chkR.checked=!!data.allow_reply;
    if(chkFi) chkFi.checked=!!data.allow_file;
    var txt=document.getElementById('texte');
    if(txt) txt.value=data.texte||'';
    var preview=document.getElementById('ui-msg-preview');
    if(preview) preview.textContent=data.texte||'Aucun message';
    var listDocs=document.getElementById('list-docs');
    var docs=Array.isArray(data.docs)?data.docs:[];
    if(listDocs) listDocs.innerHTML=docs.length?docs.map(function(d){return '<li>'+esc(d.name||'')+'</li>';}).join(''):'<li>Aucun</li>';
    var replies=Array.isArray(data.reponses_log)?data.reponses_log:[];
    var listR=document.getElementById('list-reponses');
    var listF=document.getElementById('list-reponses-files');
    if(listR) listR.innerHTML=replies.length?replies.map(function(r){return '<p>'+esc(r.texte||r.message||JSON.stringify(r))+'</p>';}).join(''):'Aucune';
    if(listF){
      var files=[];
      replies.forEach(function(r){ if(r.file||r.fichier) files.push(r.file||r.fichier); });
      listF.textContent=files.length?files.join(', '):'Aucun';
    }
    startChrono(data);
    if(view){
      view.classList.add('is-on');
      view.scrollIntoView({behavior:'smooth',block:'start'});
    }
  }
  async function openDossier(code){
    var fd=new FormData();
    fd.append('ajax','ouvrir_dossier');
    fd.append('dossier', code);
    var res=await fetch('/bourse.php', {method:'POST', body:fd, credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}});
    var data=null;
    try { data=JSON.parse(await res.text()); } catch(e) {}
    if(!data||!data.success){
      alert((data&&data.message)||'Impossible d’ouvrir ce dossier.');
      return;
    }
    closeList();
    showProfil(data);
  }
  document.querySelectorAll('.hub-bloc[data-hub]').forEach(function(el){
    el.addEventListener('click', function(){ openList(el.getAttribute('data-hub')); });
  });
  document.getElementById('hub-list-body').addEventListener('click', function(e){
    var row=e.target.closest('[data-open-dossier]');
    if(!row) return;
    openDossier(row.getAttribute('data-open-dossier'));
  });
  var search=document.getElementById('hub-list-search');
  if(search) search.addEventListener('input', function(){
    var q=String(search.value||'').toLowerCase();
    paintRows(currentRows.filter(function(r){
      var blob=[r.dossier,r.code,r.nom_complet,r.nom,r.email,r.telephone].join(' ').toLowerCase();
      return blob.indexOf(q)!==-1;
    }));
  });
  var closeBtn=document.getElementById('hub-list-close');
  var veil=document.getElementById('hub-list-veil');
  if(closeBtn) closeBtn.addEventListener('click', closeList);
  if(veil) veil.addEventListener('click', closeList);
  function hideProfil(){
    var v=document.getElementById('view-profil');
    var hub=document.getElementById('view-hub');
    if(v) v.classList.remove('is-on');
    if(hub) hub.classList.remove('is-profil');
    currentDossier='';
    if(chronoTimer){ clearInterval(chronoTimer); chronoTimer=null; }
  }
  var closePf=document.getElementById('btn-close-dossier');
  if(closePf) closePf.addEventListener('click', hideProfil);
  var change=document.getElementById('btn-change-dossier');
  if(change) change.addEventListener('click', function(){
    hideProfil();
    openList('tous_dossiers');
  });
  var openBtn=document.getElementById('btn-open-etudiants');
  if(openBtn) openBtn.addEventListener('click', function(){
    var q=String(window.prompt('Numéro de dossier (B-XXX-XXX)')||'');
    if(!q) return;
    openDossier(q);
  });
  var btnMail=document.getElementById('btn-send-mail');
  if(btnMail) btnMail.addEventListener('click', async function(){
    if(!currentDossier) return;
    var fd=new FormData();
    fd.append('ajax','send_candidat_mail');
    fd.append('dossier', currentDossier);
    fd.append('subject', (document.getElementById('mail-subject')||{}).value||'');
    fd.append('body', (document.getElementById('mail-body')||{}).value||'');
    fd.append('action_url', (document.getElementById('mail-link')||{}).value||'');
    fd.append('action_label', (document.getElementById('mail-btn-label')||{}).value||'Accéder maintenant');
    fd.append('email', (document.getElementById('mail-to-label')||{}).textContent||'');
    var st=document.getElementById('mail-status');
    if(st) st.textContent='Envoi…';
    var res=await fetch('/bourse.php',{method:'POST',body:fd,credentials:'same-origin'});
    var data=null; try{ data=JSON.parse(await res.text()); }catch(e){}
    if(st) st.textContent=(data&&data.message)||'Erreur.';
  });
  var btnSave=document.getElementById('btn-save');
  if(btnSave) btnSave.addEventListener('click', async function(){
    if(!currentDossier) return;
    var fd=new FormData();
    fd.append('ajax','sauver_message');
    fd.append('dossier', currentDossier);
    fd.append('texte', (document.getElementById('texte')||{}).value||'');
    fd.append('allow_reply', document.getElementById('allow-reply')&&document.getElementById('allow-reply').checked?'1':'0');
    fd.append('allow_file', document.getElementById('allow-file')&&document.getElementById('allow-file').checked?'1':'0');
    var docs=document.getElementById('docs');
    if(docs&&docs.files){ for(var i=0;i<docs.files.length;i++) fd.append('docs[]', docs.files[i]); }
    var st=document.getElementById('status');
    if(st) st.textContent='Enregistrement…';
    var res=await fetch('/bourse.php',{method:'POST',body:fd,credentials:'same-origin'});
    var data=null; try{ data=JSON.parse(await res.text()); }catch(e){}
    if(st) st.textContent=(data&&data.message)||'Erreur.';
    if(data&&data.success){
      var preview=document.getElementById('ui-msg-preview');
      if(preview) preview.textContent=(document.getElementById('texte')||{}).value||'Aucun message';
    }
  });
  var frais=document.getElementById('frais-dossier-paye');
  if(frais) frais.addEventListener('change', async function(){
    if(!currentDossier) return;
    var fd=new FormData();
    fd.append('ajax','confirm_frais_paye');
    fd.append('dossier', currentDossier);
    fd.append('enable', frais.checked?'1':'0');
    var st=document.getElementById('frais-paye-status');
    if(st){ st.className=''; st.textContent='Enregistrement…'; }
    var res=await fetch('/bourse.php',{method:'POST',body:fd,credentials:'same-origin'});
    var data=null; try{ data=JSON.parse(await res.text()); }catch(e){}
    if(st){
      st.textContent=(data&&data.message)||'Erreur.';
      st.className=(data&&data.success)?'is-ok':'is-err';
    }
    if(data&&!data.success) frais.checked=!frais.checked;
  });
  var bourseVid = document.getElementById('bourse-bg-video');
  if (bourseVid) {
    bourseVid.muted = true;
    bourseVid.addEventListener('error', function () {
      bourseVid.pause();
      bourseVid.removeAttribute('src');
      while (bourseVid.firstChild) bourseVid.removeChild(bourseVid.firstChild);
    });
    var bp = bourseVid.play();
    if (bp && bp.catch) bp.catch(function () {});
  }
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
