<?php
/**
 * Ouvre un dossier étudiant (profil) — utiliséé par admin.php
 * URL : /ouvrir.php
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function pf_ouvrir_json($data, $code = 200)
{
    http_response_code((int) $code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['pf_admin_msg'])) {
    pf_ouvrir_json(array('success' => false, 'message' => 'Reconnectez-vous sur la page admin.'), 401);
}

$dossier = '';
if (isset($_POST['dossier'])) {
    $dossier = strtoupper(trim((string) $_POST['dossier']));
}
if ($dossier === '' && isset($_GET['dossier'])) {
    $dossier = strtoupper(trim((string) $_GET['dossier']));
}
// Accepte aussi les 6 chiffres seuls (989192 → B-989-192)
if ($dossier !== '' && preg_match('/^\d{6}$/', $dossier)) {
    $dossier = 'B-' . substr($dossier, 0, 3) . '-' . substr($dossier, 3, 3);
}
// Nettoie espaces / caractères parasites
$dossier = preg_replace('/\s+/', '', $dossier);
if (preg_match('/^B-?(\d{3})-?(\d{3})$/', $dossier, $m)) {
    $dossier = 'B-' . $m[1] . '-' . $m[2];
}

if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
    pf_ouvrir_json(array(
        'success' => false,
        'message' => 'Numéro dossier invalide.',
        'received' => $dossier,
    ), 400);
}

$cfg = @include __DIR__ . '/config/config.php';
if (!is_array($cfg)) {
    $cfg = array();
}

/* Dossier radié / absent : jamais de fiche profil (même vide) */
$deleteLib = __DIR__ . '/includes/PfAccountDelete.php';
if (is_file($deleteLib)) {
    require_once $deleteLib;
    if (class_exists('PfAccountDelete', false)) {
        if (PfAccountDelete::isDeleted($dossier, $cfg) || !PfAccountDelete::existsOnServer($dossier, $cfg)) {
            pf_ouvrir_json(array(
                'success' => false,
                'message' => 'Désolé, ce numéro de dossier n’existe pas — sûrement il a été supprimé par l’administrateur.',
                'deleted' => PfAccountDelete::isDeleted($dossier, $cfg),
                'dossier' => $dossier,
            ), 404);
        }
    }
}

/* Nouveaux dossiers : ouverture bloquée pendant 24 h */
$storeLib = __DIR__ . '/includes/ReminderStore.php';
if (is_file($storeLib)) {
    require_once $storeLib;
    if (function_exists('pfAdminDossierPending24h')) {
        $generatedHold = (is_array($cfg) && !empty($cfg['paths']['generated']))
            ? (string) $cfg['paths']['generated']
            : (__DIR__ . '/generated');
        $connexionHold = (is_array($cfg) && !empty($cfg['paths']['connexion']))
            ? (string) $cfg['paths']['connexion']
            : (__DIR__ . '/connexion');
        $rootHold = (is_array($cfg) && !empty($cfg['paths']['root']))
            ? (string) $cfg['paths']['root']
            : __DIR__;
        $hold = pfAdminDossierPending24h($dossier, $generatedHold, $connexionHold, $rootHold);
        if (!empty($hold['pending'])) {
            pf_ouvrir_json(array(
                'success' => false,
                'pending_24h' => true,
                'remaining_seconds' => (int) ($hold['remaining_seconds'] ?? 0),
                'remaining_hours' => (int) ($hold['remaining_hours'] ?? 0),
                'remaining_label' => (string) ($hold['remaining_label'] ?? ''),
                'message' => (string) ($hold['message'] ?? 'Ce dossier est en cours de traitement. Veuillez réessayer après 24 h.'),
                'dossier' => $dossier,
            ), 423);
        }
    }
}

$profil = array(
    'nom_complet' => '',
    'email' => '',
    'telephone' => '',
    'programme' => '',
    'filiere' => '',
    'pourcentage' => null,
    'date_soumission' => '',
    'heure_soumission' => '',
    'photo_url' => '/api/photo-dossier.php?dossier=' . rawurlencode($dossier),
    'decision' => '—',
);

foreach (array(
    __DIR__ . '/generated/meta_' . $dossier . '.json',
    __DIR__ . '/generated/rappels/' . $dossier . '.json',
) as $mp) {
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

/* Chronomètre candidat (même source PfMail que verification-etudiant) */
$chronoEndsAt = null;
$chronoRemaining = null;
$chronoStarted = false;
$pfMeta = null;
$pfMailLib = __DIR__ . '/includes/PfMail.php';
if (is_file($pfMailLib)) {
    require_once $pfMailLib;
    $pfMeta = PfMail::loadMeta($dossier);
    $chronoStatus = PfMail::chronoStatus($pfMeta);
    $chronoEndsAt = $chronoStatus['chrono_ends_at'];
    $chronoStarted = !empty($chronoStatus['chrono_started']);
    $chronoRemaining = $chronoStatus['chrono_remaining'];
}
if (!$chronoStarted) {
    foreach (array(
        __DIR__ . '/generated/meta_' . $dossier . '.json',
        __DIR__ . '/generated/rappels/' . $dossier . '.json',
    ) as $mp) {
        if (!is_file($mp)) {
            continue;
        }
        $m = json_decode((string) @file_get_contents($mp), true);
        if (!is_array($m)) {
            continue;
        }
        $ends = '';
        if (!empty($m['mails']['chrono_ends_at'])) {
            $ends = (string) $m['mails']['chrono_ends_at'];
        } elseif (!empty($m['chrono_ends_at'])) {
            $ends = (string) $m['chrono_ends_at'];
        }
        if ($ends === '') {
            continue;
        }
        $chronoEndsAt = $ends;
        $chronoStarted = true;
        try {
            $ts = (new DateTime($ends))->getTimestamp();
            $chronoRemaining = max(0, $ts - time());
        } catch (Throwable $e) {
            $chronoRemaining = 0;
        }
        break;
    }
}

$connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
    ? (string) $cfg['paths']['connexion']
    : (__DIR__ . '/connexion');
$dir = rtrim($connexion, '/\\') . DIRECTORY_SEPARATOR . $dossier;

$texte = '';
$updated = null;
$allowReply = false;
$allowFile = false;
$docs = array();
$reponsesLog = array();

$msgFile = $dir . DIRECTORY_SEPARATOR . 'message.json';
if (is_file($msgFile)) {
    $msg = json_decode((string) @file_get_contents($msgFile), true);
    if (is_array($msg)) {
        $texte = isset($msg['texte']) ? (string) $msg['texte'] : '';
        $updated = isset($msg['updated_at']) ? $msg['updated_at'] : null;
        $allowReply = !empty($msg['allow_reply']);
        $allowFile = !empty($msg['allow_file']);
    }
}

$docsDir = $dir . DIRECTORY_SEPARATOR . 'docs';
if (is_dir($docsDir)) {
    foreach (glob($docsDir . DIRECTORY_SEPARATOR . '*') ?: array() as $f) {
        if (is_file($f)) {
            $docs[] = array('name' => basename($f), 'size' => (int) filesize($f));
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

$paiement = null;
$fraisPaye = false;
$fraisConfirme = false;
if (isset($pfMeta) && is_array($pfMeta)) {
    if (!empty($pfMeta['paiement']) && is_array($pfMeta['paiement'])) {
        $paiement = $pfMeta['paiement'];
    }
    $fraisPaye = !empty($pfMeta['frais_dossier_paye']) || (!empty($paiement['status']));
    if (class_exists('PfMail', false) && method_exists('PfMail', 'isFraisConfirm')) {
        $fraisConfirme = PfMail::isFraisConfirm($dossier, $pfMeta);
    } else {
        $fraisConfirme = !empty($pfMeta['frais_dossier_confirme'])
            || !empty($pfMeta['mails']['frais_admin_verified']);
    }
    if ($fraisConfirme) {
        $fraisPaye = true;
    }
}

$chronoPending = false;
$chronoMode = null;
if (isset($pfMeta) && is_array($pfMeta) && !empty($pfMeta['mails']) && is_array($pfMeta['mails'])) {
    $chronoPending = !empty($pfMeta['mails']['chrono_pending_start']);
    $chronoMode = !empty($pfMeta['mails']['chrono_mode']) ? (string) $pfMeta['mails']['chrono_mode'] : null;
}

pf_ouvrir_json(array(
    'success' => true,
    'dossier' => $dossier,
    'profil' => $profil,
    'texte' => $texte,
    'updated_at' => $updated,
    'allow_reply' => $allowReply,
    'allow_file' => $allowFile,
    'docs' => $docs,
    'reponses_log' => $reponsesLog,
    'chrono_ends_at' => $chronoEndsAt,
    'chrono_remaining' => $chronoRemaining,
    'chrono_started' => $chronoStarted,
    'chrono_pending' => $chronoPending,
    'chrono_mode' => $chronoMode,
    'frais_dossier_paye' => $fraisPaye,
    'frais_dossier_confirme' => $fraisConfirme,
    'admin_verified' => $fraisConfirme,
    'paiement' => $paiement,
));
