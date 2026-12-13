<?php
/**
 * Paisible Fly — Formulaire Bourse d'Études
 * Fichier unique : traitement SMTP (même config que le site) + HTML + téléchargement PDF
 * Version archive : 2026-07-13
 */

if (function_exists('opcache_invalidate')) {
    @opcache_invalidate(__FILE__, true);
    foreach ([
        __DIR__ . '/includes/CandidatureArchive.php',
        __DIR__ . '/includes/PdfGenerator.php',
        __DIR__ . '/includes/functions.php',
    ] as $pfInvalidate) {
        if (is_file($pfInvalidate)) {
            @opcache_invalidate($pfInvalidate, true);
        }
    }
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/* ============================================================
   TÉLÉCHARGEMENT PDF (token)
   ============================================================ */
if (isset($_GET['download'])) {
    $token = preg_replace('/[^a-f0-9]/', '', (string) $_GET['download']);
    $tokenFile = __DIR__ . '/generated/.token_' . $token;
    if (strlen($token) === 32 && is_file($tokenFile)) {
        $meta = json_decode((string) file_get_contents($tokenFile), true);
        $pdfPath = $meta['pdf'] ?? '';
        $expires = (int) ($meta['expires'] ?? 0);
        if ($expires >= time() && is_file($pdfPath)) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . basename($pdfPath) . '"');
            header('Content-Length: ' . filesize($pdfPath));
            header('Cache-Control: no-store');
            readfile($pdfPath);
            exit;
        }
    }
    http_response_code(404);
    exit('Fichier introuvable ou lien expiré.');
}

/* ============================================================
   TRAITEMENT AJAX — même configuration SMTP que le site officiel
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_bourse') {
    // Empêche les warnings HTML qui cassent le JSON côté navigateur
    @ini_set('display_errors', '0');
    error_reporting(E_ALL);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-PF-Version: archive-2026-07-13');
    @set_time_limit(120);

    // Trace immédiate : prouve que le POST atteint bien ce fichier
    $pfHitDirs = [__DIR__ . '/Candidatures', __DIR__ . '/candidatures', __DIR__ . '/generated'];
    foreach ($pfHitDirs as $pfHitDir) {
        if (is_dir($pfHitDir) && is_writable($pfHitDir)) {
            @file_put_contents(
                $pfHitDir . '/_last_submit_hit.txt',
                date('c') . " POST hit formulaire-bourse.php\n",
                LOCK_EX
            );
            break;
        }
    }

    // --- Chargement PHPMailer (chemins Hostinger + vendor local) ---
    $phpmailerDirs = [
        __DIR__ . '/phpmailer/',
        __DIR__ . '/../phpmailer/',
        __DIR__ . '/phpmailer/src/',
        __DIR__ . '/../phpmailer/src/',
        __DIR__ . '/vendor/phpmailer/phpmailer/src/',
    ];
    $phpmailerOk = false;
    foreach ($phpmailerDirs as $dir) {
        if (is_file($dir . 'PHPMailer.php')) {
            require_once $dir . 'Exception.php';
            require_once $dir . 'PHPMailer.php';
            require_once $dir . 'SMTP.php';
            $phpmailerOk = true;
            break;
        }
    }
    if (!$phpmailerOk) {
        echo json_encode(['success' => false, 'message' => 'PHPMailer introuvable. Placez le dossier phpmailer/ à la racine (public_html/phpmailer/).']);
        exit;
    }

    if (!is_file(__DIR__ . '/includes/functions.php') || !is_file(__DIR__ . '/includes/PdfGenerator.php')) {
        echo json_encode(['success' => false, 'message' => 'Fichiers includes/ manquants sur le serveur.']);
        exit;
    }
    if (!is_file(__DIR__ . '/vendor/tecnickcom/tcpdf/tcpdf.php')) {
        echo json_encode(['success' => false, 'message' => 'TCPDF introuvable (vendor/tecnickcom/tcpdf/).']);
        exit;
    }

    require_once __DIR__ . '/includes/functions.php';
    require_once __DIR__ . '/includes/PdfGenerator.php';
    if (is_file(__DIR__ . '/includes/ReminderStore.php')) {
        require_once __DIR__ . '/includes/ReminderStore.php';
    }
    if (!is_file(__DIR__ . '/includes/CandidatureArchive.php')) {
        echo json_encode([
            'success' => false,
            'message' => 'Fichier manquant : includes/CandidatureArchive.php — uploadez-le sur Hostinger.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once __DIR__ . '/includes/CandidatureArchive.php';

    $CONFIG = [
        'smtp' => [
            'host'       => 'smtp.hostinger.com',
            'port'       => 465,
            'username'   => 'infos@paisiblefly.com',
            'password'   => '',
            'encryption' => 'ssl',
            'from_email' => 'infos@paisiblefly.com',
            'from_name'  => 'Paisible Fly - Agency',
        ],
        'agency_email'     => 'infos@paisiblefly.com',
        'verification_url' => 'https://paisiblefly.com/verification-etudiant',
        'terms_url'        => 'https://paisiblefly.com/utilisation-bourse',
        'paths' => [
            'root'      => __DIR__,
            'uploads'   => __DIR__ . '/uploads',
            'generated' => __DIR__ . '/generated',
            'assets'    => __DIR__ . '/assets/images',
        ],
        'upload' => [
            'max_size'     => 5 * 1024 * 1024,
            'allowed_mime' => ['image/jpeg', 'image/png'],
            'allowed_ext'  => ['jpg', 'jpeg', 'png'],
        ],
    ];

    foreach (['uploads', 'generated'] as $folder) {
        $path = $CONFIG['paths'][$folder];
        if (!is_dir($path)) {
            @mkdir($path, 0755, true);
        }
    }

    $validation = validateFormData($_POST);
    $errors     = $validation['errors'];

    // Photo : on vérifie d'abord sans encore finaliser le nom
    $photoCheck = $_FILES['photo'] ?? [];
    if (($photoCheck['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors['photo'] = 'La photo d\'identité est obligatoire.';
    }

    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'errors' => $errors], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $data = $validation['data'];

    try {
        // 1) Générer le n° dossier AVANT d'enregistrer la photo
        $dossierNumber = generateDossierNumber(
            $CONFIG['paths']['generated'],
            $data['dossier_number_preferred'] ?? ''
        );

        // 2) Enregistrer la photo temporairement (uploads/)
        $photoResult = validatePhotoUpload($_FILES['photo'] ?? [], $CONFIG, $dossierNumber);
        if (!empty($photoResult['errors'])) {
            http_response_code(422);
            echo json_encode(['success' => false, 'errors' => $photoResult['errors']], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $photoPath = $photoResult['path'];

        // 3) Archive structurée :
        //    candidatures/Nom_Prenom_B-XXX-XXX/
        //      ├── B-XXX-XXX.jpg
        //      └── donnees_candidat.json
        $archive = archiveCandidatureComplete(
            $CONFIG['paths']['root'],
            $data,
            $dossierNumber,
            $photoPath,
            ''
        );

        // Secours : si l'archive échoue, créer quand même le dossier à la main
        if (empty($archive['ok'])) {
            $fallbackBase = is_dir(__DIR__ . '/Candidatures')
                ? (__DIR__ . '/Candidatures')
                : (__DIR__ . '/candidatures');
            if (!is_dir($fallbackBase)) {
                @mkdir($fallbackBase, 0755, true);
            }
            $slug = preg_replace('/[^a-zA-Z0-9]+/', '_', (string) ($data['nom_complet'] ?? 'Candidat'));
            $slug = trim($slug, '_') ?: 'Candidat';
            $fallbackFolder = $fallbackBase . '/' . $slug . '_' . $dossierNumber;
            if (!is_dir($fallbackFolder)) {
                @mkdir($fallbackFolder, 0755, true);
            }
            $fallbackJson = [
                'Nom Complet' => $data['nom_complet'] ?? '',
                'E-Mail'      => $data['email'] ?? '',
                'Téléphone'   => $data['telephone'] ?? '',
                'Programme'   => $data['programme'] ?? '',
                'Filière'     => $data['filiere'] ?? '',
                'Pourcentage (%)' => $data['pourcentage'] ?? '',
                'N° Dossier'  => $dossierNumber,
                '_meta' => [
                    'fallback' => true,
                    'archive_error' => $archive['error'] ?? 'archive_ok=false',
                    'submitted_at' => date('c'),
                ],
            ];
            @file_put_contents(
                $fallbackFolder . '/donnees_candidat.json',
                json_encode($fallbackJson, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            );
            if ($photoPath && is_file($photoPath)) {
                $ext = strtolower(pathinfo($photoPath, PATHINFO_EXTENSION)) ?: 'jpg';
                @copy($photoPath, $fallbackFolder . '/' . $dossierNumber . '.' . $ext);
            }
            $archive = [
                'ok'     => is_dir($fallbackFolder),
                'folder' => $fallbackFolder,
                'photo'  => $photoPath,
                'json'   => $fallbackFolder . '/donnees_candidat.json',
                'error'  => $archive['error'] ?? '',
            ];
        }

        // Log diagnostic (visible dans generated/archive-debug.log + Candidatures/)
        $logLine = date('c') . ' dossier=' . $dossierNumber
            . ' ok=' . (!empty($archive['ok']) ? '1' : '0')
            . ' folder=' . ($archive['folder'] ?? '')
            . ' err=' . ($archive['error'] ?? '')
            . "\n";
        @file_put_contents($CONFIG['paths']['generated'] . '/archive-debug.log', $logLine, FILE_APPEND | LOCK_EX);
        foreach ([__DIR__ . '/Candidatures', __DIR__ . '/candidatures'] as $pfLogDir) {
            if (is_dir($pfLogDir) && is_writable($pfLogDir)) {
                @file_put_contents($pfLogDir . '/archive-debug.log', $logLine, FILE_APPEND | LOCK_EX);
                @file_put_contents(
                    $pfLogDir . '/_last_submit_hit.txt',
                    date('c') . ' OK dossier=' . $dossierNumber
                        . ' folder=' . basename((string) ($archive['folder'] ?? ''))
                        . "\n",
                    LOCK_EX
                );
                break;
            }
        }

        if (!empty($archive['ok']) && !empty($archive['photo']) && is_file($archive['photo'])) {
            $photoPath = $archive['photo'];
        } elseif (function_exists('renamePhotoToDossier')) {
            // Fallback si archive échoue
            $photoPath = renamePhotoToDossier($photoPath, $dossierNumber);
        }

        // 4) Générer le PDF (modèle Accuse_de_reception)
        try {
            $pdfPath = (new PdfGenerator($CONFIG))->generate($data, $photoPath, $dossierNumber);
        } catch (Throwable $pdfEx) {
            @file_put_contents(
                $CONFIG['paths']['generated'] . '/pdf-debug.log',
                '[' . date('Y-m-d H:i:s') . '] FATAL ' . $pdfEx->getMessage() . "\n",
                FILE_APPEND | LOCK_EX
            );
            echo json_encode([
                'success' => false,
                'message' => 'Erreur PDF : ' . $pdfEx->getMessage()
                    . ' — Vérifiez templates/Accuse_de_reception.jpg (ou .png) sur le serveur.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Mettre à jour le JSON avec le nom du PDF si l'archive a réussi
        if (!empty($archive['ok']) && !empty($archive['json']) && is_file($archive['json'])) {
            $jsonData = json_decode((string) file_get_contents($archive['json']), true);
            if (is_array($jsonData)) {
                $jsonData['_meta']['pdf_fichier'] = basename($pdfPath);
                @file_put_contents(
                    $archive['json'],
                    json_encode($jsonData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                    LOCK_EX
                );
            }
        }

        $downloadToken = bin2hex(random_bytes(16));
        file_put_contents(
            $CONFIG['paths']['generated'] . '/.token_' . $downloadToken,
            json_encode(['pdf' => $pdfPath, 'expires' => time() + 3600])
        );

        // Forcer l'entrée dans les 2 crons mails : rappels/ (séquence 5) + meta_B (verification-etudiant)
        if (function_exists('enrollDossierForMailCrons')) {
            enrollDossierForMailCrons($CONFIG['paths']['generated'], $data, $dossierNumber);
        } elseif (function_exists('registerCandidatureForBourseSequence')) {
            registerCandidatureForBourseSequence($CONFIG['paths']['generated'], $data, $dossierNumber);
        } elseif (function_exists('registerCandidatureForReminders')) {
            registerCandidatureForReminders($CONFIG['paths']['generated'], $data, $dossierNumber);
        }

        // Newsletter : enregistrer l'e-mail du candidat (sans bloquer le formulaire)
        try {
            if (is_file(__DIR__ . '/includes/PfNewsletter.php')) {
                require_once __DIR__ . '/includes/PfNewsletter.php';
                $nlEmail = trim((string) ($data['email'] ?? ''));
                $nlNom = trim((string) ($data['nom_complet'] ?? ''));
                $nlPrenom = $nlNom;
                if ($nlNom !== '' && preg_match('/^(\S+)/u', $nlNom, $mPrenom)) {
                    $nlPrenom = $mPrenom[1];
                }
                if (mb_strlen($nlPrenom) < 2) {
                    $nlPrenom = 'Candidat';
                }
                if ($nlEmail !== '') {
                    PfNewsletter::subscribe($nlPrenom, $nlEmail, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
                }
            }
        } catch (Throwable $e) {
            /* ignore — la candidature reste prioritaire */
        }

        // ---- MAIL AGENCE #1 (complet + photo) au clic Postulez ----
        // Mail #2 résumé → rappel auto, 10 s après, UNIQUEMENT infos@paisiblefly.com
        $agencyFullOk = false;
        $agencyFullErr = '';

        if (!class_exists('PfBourseMails', false) && is_file(__DIR__ . '/includes/PfBourseMails.php')) {
            require_once __DIR__ . '/includes/PfBourseMails.php';
        }
        require_once __DIR__ . '/includes/MailerService.php';
        $mailer = new MailerService($CONFIG);

        $agencyData = $data;
        $agencyData['submitted_at'] = $agencyData['submitted_at']
            ?? (new DateTime('now', new DateTimeZone('Africa/Kinshasa')))->format('d/m/Y H:i:s');
        $photoForMail = $photoPath;
        if (!empty($archive['photo']) && is_file($archive['photo'])) {
            $photoForMail = $archive['photo'];
        }

        try {
            $mailer->sendAgencyNotification($agencyData, $dossierNumber, $photoForMail);
            $agencyFullOk = true;
        } catch (Throwable $e1) {
            $agencyFullErr = $e1->getMessage();
            $agencyFullOk = false;
        }

        @file_put_contents(
            $CONFIG['paths']['generated'] . '/mail-agency.log',
            '[' . date('Y-m-d H:i:s') . '] POSTULEZ ' . $dossierNumber
                . ' full=' . ($agencyFullOk ? 'OK' : 'FAIL:' . $agencyFullErr)
                . ' summary=RAPPEL_+10s to=infos@paisiblefly.com'
                . "\n",
            FILE_APPEND | LOCK_EX
        );

        $payload = json_encode([
            'success'           => true,
            'nom_complet'       => $data['nom_complet'],
            'dossier_number'    => $dossierNumber,
            'download_token'    => $downloadToken,
            'mail_ok'           => true,
            'agency_full_ok'    => $agencyFullOk,
            'archive_ok'        => !empty($archive['ok']),
            'archive_folder'    => !empty($archive['folder']) ? basename($archive['folder']) : '',
            'archive_error'     => $archive['error'] ?? '',
            'pf_version'        => 'agency-summary-10s-2026-07-14',
        ], JSON_UNESCAPED_UNICODE);

        header('Content-Type: application/json; charset=utf-8');
        header('Connection: close');
        header('Content-Length: ' . strlen($payload));
        echo $payload;

        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        } else {
            if (ob_get_level() > 0) {
                @ob_end_flush();
            }
            @flush();
        }

        // Après réponse navigateur : candidat, puis résumé agence à +10 s
        ignore_user_abort(true);
        @set_time_limit(180);

        try {
            $mailer->sendBourseCandidateReceipt($data, $dossierNumber, $pdfPath);
        } catch (Throwable $candEx) {
            // silencieux
        }

        // Attendre 10 s puis envoyer le résumé (infos@) — suivi dans rappels/
        @sleep(10);
        try {
            $mailer->sendAgencySummaryNotification($agencyData, $dossierNumber);
            if (function_exists('markAgencySummarySent')) {
                markAgencySummarySent($CONFIG['paths']['generated'], $dossierNumber);
            }
            @file_put_contents(
                $CONFIG['paths']['generated'] . '/mail-agency.log',
                '[' . date('Y-m-d H:i:s') . '] SUMMARY +10s OK ' . $dossierNumber . " to=infos@paisiblefly.com\n",
                FILE_APPEND | LOCK_EX
            );
        } catch (Throwable $sumEx) {
            @file_put_contents(
                $CONFIG['paths']['generated'] . '/mail-agency.log',
                '[' . date('Y-m-d H:i:s') . '] SUMMARY +10s FAIL ' . $dossierNumber
                    . ' ' . $sumEx->getMessage() . " (cron rattrape)\n",
                FILE_APPEND | LOCK_EX
            );
            // reste agency_summary_sent=false → cron
        }

        exit;
    } catch (Throwable $e) {
        if (!empty($photoPath) && is_file($photoPath)) {
            @unlink($photoPath);
        }
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Erreur serveur : ' . $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* ============================================================
   AFFICHAGE HTML DU FORMULAIRE
   ============================================================ */
$BASE = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($BASE === '/' || $BASE === '.') {
    $BASE = '';
}

$FORM_URL     = $BASE . '/formulaire-bourse';
$DOWNLOAD_URL = $FORM_URL; // ?download=token
$CSS_URL      = $BASE . '/assets/css/style.css';
$JS_COUNTRIES = $BASE . '/assets/js/countries.js';
$JS_FORM      = $BASE . '/assets/js/form.js?v=20260721email';

$IMG = [
    'logo'   => 'https://paisiblefly.com/logo.jpg',
    'entete' => 'https://paisiblefly.com/entete.jpg',
    'ar'     => 'https://paisiblefly.com/bourse-photo.jpg',
    'ar_mp4' => 'https://paisiblefly.com/ar.mp4',
    'b1'     => 'https://paisiblefly.com/b1.jpg',
    'b2'     => 'https://paisiblefly.com/b2.jpg',
    'b3'     => 'https://paisiblefly.com/b3.jpg',
    'b4'     => 'https://paisiblefly.com/b4.jpg',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Formulaire de candidature — Bourses d'études entièrement financées 2027-2028 | Paisible Fly Agency">
    <title>BOURSES D'ÉTUDES 2027-2028 | Paisible Fly Agency</title>
    <!-- Aperçu WhatsApp / Facebook / Twitter -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://paisiblefly.com/formulaire-bourse">
    <meta property="og:title" content="BOURSES D'ÉTUDES 2027-2028 | Paisible Fly Agency">
    <meta property="og:description" content="Formulaire de candidature — Bourses d'études entièrement financées 2027-2028 | Paisible Fly Agency">
    <meta property="og:image" content="https://paisiblefly.com/bourse-photo.jpg">
    <meta property="og:image:secure_url" content="https://paisiblefly.com/bourse-photo.jpg">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:alt" content="Bourses d'études Paisible Fly">
    <meta property="og:site_name" content="Paisible Fly Agency">
    <meta property="og:locale" content="fr_FR">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="BOURSES D'ÉTUDES 2027-2028 | Paisible Fly Agency">
    <meta name="twitter:description" content="Formulaire de candidature — Bourses d'études entièrement financées 2027-2028 | Paisible Fly Agency">
    <meta name="twitter:image" content="https://paisiblefly.com/bourse-photo.jpg">
    <link rel="image_src" href="https://paisiblefly.com/bourse-photo.jpg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
/* ============================================
   Paisible Fly — Formulaire Bourse d'Études
   Disposition maquette : header isolé, fond derrière le formulaire
   ============================================ */

:root {
    --bordeaux: #9b1c1c;
    --bordeaux-dark: #7a1010;
    --gris-fond: #e8e8e8;
    --gris-clair: #f0f0f0;
    --gris-bordure: #c8c8c8;
    --blanc: #ffffff;
    --texte: #333333;
    --texte-leger: #666666;
    --ombre: 0 8px 28px rgba(0, 0, 0, 0.12);
    --radius: 4px;
    --font: 'Montserrat', 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
}

*, *::before, *::after {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

html { scroll-behavior: smooth; }

body {
    font-family: var(--font);
    background: var(--gris-fond);
    color: var(--texte);
    line-height: 1.5;
    min-height: 100vh;
    overflow-x: hidden;
}

.hidden { display: none !important; }

/* ---- EN-TÊTE (sans fond ar.jpg — uniquement entete.jpg) ---- */
.header-banner {
    position: relative;
    z-index: 5;
    min-height: 240px;
    background-color: var(--bordeaux);
    background-position: center;
    background-size: cover;
    background-repeat: no-repeat;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    /* Courbe concave bas (maquette) */
    border-bottom-left-radius: 50% 36px;
    border-bottom-right-radius: 50% 36px;
    margin-bottom: -18px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.18);
    animation: bannerIn 0.8s ease-out;
}

.header-banner::before {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(160deg, rgba(155, 28, 28, 0.78) 0%, rgba(90, 10, 10, 0.72) 100%);
    z-index: 1;
}

.header-content {
    position: relative;
    z-index: 2;
    text-align: center;
    padding: 48px 20px 56px;
    flex: 1;
}

.header-content h1 {
    color: var(--blanc);
    font-size: clamp(1.75rem, 4.5vw, 2.65rem);
    font-weight: 800;
    letter-spacing: 3px;
    text-transform: uppercase;
    text-shadow: 0 2px 14px rgba(0, 0, 0, 0.45);
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.35em;
    line-height: 1.15;
}

.header-content h1 .title-line {
    display: inline-block;
    opacity: 0;
    transform: translateY(28px) scale(0.92);
    animation: titleReveal 0.85s cubic-bezier(0.22, 1, 0.36, 1) forwards;
}

.header-content h1 .title-line-1 { animation-delay: 0.2s; }
.header-content h1 .title-line-2 {
    animation-delay: 0.45s;
    position: relative;
}

.header-content h1 .title-line-2::after {
    content: '';
    position: absolute;
    left: 0;
    bottom: -4px;
    width: 0;
    height: 3px;
    background: linear-gradient(90deg, #fff, rgba(255,255,255,0.2));
    border-radius: 2px;
    animation: underlineGrow 0.7s ease 1.1s forwards;
}

.header-content .subtitle {
    color: var(--blanc);
    font-size: clamp(0.78rem, 2vw, 0.98rem);
    letter-spacing: 6px;
    text-transform: uppercase;
    margin-top: 14px;
    opacity: 0;
    animation: subtitleGlow 0.9s ease 0.85s forwards, letterPulse 3.2s ease-in-out 1.8s infinite;
}

.header-content .deadline {
    color: rgba(255, 255, 255, 0.95);
    font-size: 0.88rem;
    margin-top: 16px;
    padding-top: 14px;
    border-top: 1px solid rgba(255, 255, 255, 0.4);
    display: inline-block;
    opacity: 0;
    animation: fadeUp 0.7s ease 1.15s forwards;
}

.header-logo {
    position: absolute;
    top: 18px;
    right: 24px;
    z-index: 3;
    width: 96px;
    height: 96px;
    border-radius: 50%;
    background: var(--blanc);
    padding: 6px;
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.25);
    object-fit: contain;
    animation: logoPop 0.6s ease 0.2s both;
}

/* ---- ZONE FORMULAIRE : fond bourse-photo.jpg UNIQUEMENT derrière le formulaire ---- */
.form-area {
    position: relative;
    z-index: 1;
    min-height: 60vh;
    padding: 36px 0 48px;
    overflow: hidden;
}

.form-area-bg {
    position: absolute;
    inset: 0;
    z-index: 0;
    background-color: #1a1a1a;
    background-position: center center;
    background-size: cover;
    background-repeat: no-repeat;
}

.form-area-bg::after {
    content: '';
    position: absolute;
    inset: 0;
    z-index: 1;
    /* Voile léger pour garder le texte lisible tout en forçant la vidéo visible */
    background: linear-gradient(
        180deg,
        rgba(20, 10, 10, 0.18) 0%,
        rgba(232, 232, 232, 0.22) 45%,
        rgba(232, 232, 232, 0.32) 100%
    );
    pointer-events: none;
}

.form-area-bg video {
    position: absolute;
    inset: 0;
    z-index: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    opacity: 1 !important;
    display: block !important;
    visibility: visible !important;
}

.container {
    max-width: 980px;
    margin: 0 auto;
    padding: 0 16px;
    position: relative;
    z-index: 2;
}

/* ---- Sections ---- */
.form-section {
    background: rgba(255, 255, 255, 0.88);
    margin-top: 18px;
    border-radius: 6px;
    overflow: hidden;
    box-shadow: var(--ombre);
    animation: fadeUp 0.55s ease both;
}

.form-section:first-of-type { margin-top: 8px; }
.form-section:nth-of-type(1) { animation-delay: 0.1s; }
.form-section:nth-of-type(2) { animation-delay: 0.2s; }
.form-section:nth-of-type(3) { animation-delay: 0.3s; }

.section-header {
    background: var(--bordeaux);
    color: var(--blanc);
    padding: 12px 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 700;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.6px;
}

.section-badge {
    background: var(--blanc);
    color: var(--bordeaux);
    width: 32px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 0.9rem;
    border-radius: 3px;
    flex-shrink: 0;
}

.section-body {
    padding: 22px;
    display: grid;
    gap: 16px;
    background: rgba(240, 240, 240, 0.82);
}

.field-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.field-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.field-group.full { grid-column: 1 / -1; }

.field-group label {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--texte);
}

.field-group input[type="text"],
.field-group input[type="email"],
.field-group input[type="tel"],
.field-group input[type="number"],
.field-group input[type="date"],
.field-group select,
.field-group textarea {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid var(--gris-bordure);
    border-radius: var(--radius);
    font-size: 0.9rem;
    background: var(--blanc);
    transition: border-color 0.2s, box-shadow 0.2s;
    font-family: inherit;
}

.field-group input:focus,
.field-group select:focus,
.field-group textarea:focus {
    outline: none;
    border-color: var(--bordeaux);
    box-shadow: 0 0 0 3px rgba(155, 28, 28, 0.15);
}

.field-group input:disabled,
.field-group select:disabled {
    background: #ddd;
    cursor: not-allowed;
}

.field-group.disabled { opacity: 0.6; }

.field-group input.error,
.field-group select.error,
.field-group textarea.error {
    border-color: #b91c1c !important;
    box-shadow: 0 0 0 3px rgba(185, 28, 28, 0.15) !important;
    background: #fef2f2;
}

.field-hint {
    margin: 0;
    font-size: 0.78rem;
    font-weight: 600;
    color: #b91c1c;
    line-height: 1.35;
}

.field-hint[hidden] {
    display: none !important;
}

.phone-wrapper {
    display: flex;
    gap: 8px;
    align-items: stretch;
}

.country-code-box {
    background: var(--bordeaux);
    color: var(--blanc);
    font-weight: 700;
    font-size: 0.85rem;
    padding: 0 12px;
    border-radius: var(--radius);
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 48px;
}

.phone-wrapper input { flex: 1; }

.radio-group {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 20px;
    align-items: center;
    padding: 8px 0;
}

.radio-group label {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 0.85rem;
    cursor: pointer;
    font-weight: 400;
}

.radio-group input[type="radio"] {
    accent-color: var(--bordeaux);
    width: 16px;
    height: 16px;
}

.section-a-layout {
    display: grid;
    grid-template-columns: 1fr 140px;
    gap: 20px;
}

.section-a-fields {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.photo-upload-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
}

.photo-preview {
    width: 120px;
    height: 150px;
    border: 2px solid var(--texte);
    background: var(--blanc);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    position: relative;
}

.photo-preview::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    height: 6px;
    background: var(--bordeaux);
}

.photo-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.photo-placeholder {
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--texte-leger);
    letter-spacing: 1px;
}

.photo-upload-btn {
    font-size: 0.75rem;
    color: var(--bordeaux);
    cursor: pointer;
    text-decoration: underline;
}

.photo-upload-btn input { display: none; }

.dossier-field {
    background: #eee !important;
    font-weight: 700;
    color: var(--bordeaux);
    letter-spacing: 1px;
}

.form-footer {
    margin-top: 24px;
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 20px;
    align-items: end;
    background: rgba(255, 255, 255, 0.88);
    padding: 18px;
    border-radius: 6px;
    box-shadow: var(--ombre);
    animation: fadeUp 0.55s ease 0.4s both;
}

.notes-block {
    font-size: 0.72rem;
    color: var(--texte-leger);
    line-height: 1.65;
    max-width: 560px;
}

.notes-block a {
    color: var(--bordeaux);
    font-weight: 700;
    text-decoration: underline;
}

.partner-logos {
    display: flex;
    gap: 12px;
    margin-top: 14px;
    flex-wrap: wrap;
    align-items: center;
}

.partner-logos img {
    height: 40px;
    width: auto;
    max-width: 78px;
    object-fit: contain;
    background: var(--blanc);
    padding: 3px 5px;
    border-radius: 2px;
}

.btn-submit {
    background: var(--bordeaux);
    color: var(--blanc);
    border: none;
    padding: 16px 52px;
    font-size: 1.05rem;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
    cursor: pointer;
    border-radius: 6px;
    transition: background 0.2s, transform 0.15s;
    box-shadow: 0 6px 16px rgba(155, 28, 28, 0.4);
    white-space: nowrap;
    font-family: inherit;
}

.btn-submit:hover {
    background: var(--bordeaux-dark);
    transform: translateY(-2px);
}

.btn-submit:disabled {
    opacity: 0.7;
    cursor: not-allowed;
    transform: none;
}

.success-screen {
    text-align: center;
    padding: 64px 24px;
    background: rgba(255, 255, 255, 0.96);
    margin-top: 20px;
    border-radius: 6px;
    box-shadow: var(--ombre);
    animation: fadeUp 0.5s ease;
}

.success-screen h2 {
    color: var(--bordeaux);
    font-size: 1.55rem;
    margin-bottom: 16px;
}

.success-screen p {
    font-size: 1.02rem;
    color: var(--texte);
    max-width: 620px;
    margin: 0 auto 30px;
    line-height: 1.7;
}

/* Overlay Postulez — boule colorée + Veuillez patienter */
.pf-wait-overlay {
    position: fixed;
    inset: 0;
    z-index: 999999;
    display: none;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    background: rgba(15, 23, 42, 0.72);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    pointer-events: all;
}
.pf-wait-overlay.is-on,
.pf-wait-overlay.is-on[hidden] {
    display: flex !important;
}
.pf-wait-ball {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    margin-bottom: 22px;
    background: #c9a227;
    animation: pfBallBounce 0.9s ease-in-out infinite, pfBallColor 2.4s linear infinite;
    box-shadow: 0 8px 28px rgba(0, 0, 0, 0.35);
}
.pf-wait-text {
    color: #fff;
    font-family: var(--font);
    font-size: 1.05rem;
    font-weight: 700;
    letter-spacing: 0.03em;
}
@keyframes pfBallBounce {
    0%, 100% { transform: translateY(0) scale(1); }
    50% { transform: translateY(-28px) scale(1.08); }
}
@keyframes pfBallColor {
    0%   { background: #c9a227; }
    25%  { background: #e11d48; }
    50%  { background: #2563eb; }
    75%  { background: #16a34a; }
    100% { background: #c9a227; }
}

.success-actions {
    display: flex;
    gap: 16px;
    justify-content: center;
    flex-wrap: wrap;
}

.btn-secondary,
.btn-download {
    padding: 12px 28px;
    border-radius: var(--radius);
    font-weight: 600;
    font-size: 0.9rem;
    cursor: pointer;
    border: 2px solid var(--bordeaux);
    transition: all 0.2s;
    font-family: inherit;
}

.btn-secondary {
    background: transparent;
    color: var(--bordeaux);
}

.btn-secondary:hover { background: var(--gris-clair); }

.btn-download {
    background: var(--bordeaux);
    color: var(--blanc);
}

.btn-download:hover { background: var(--bordeaux-dark); }

.modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.62);
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.3s, visibility 0.3s;
}

.modal-overlay.active {
    opacity: 1;
    visibility: visible;
}

.modal-content {
    background: var(--blanc);
    border-radius: 8px;
    max-width: 660px;
    width: 100%;
    max-height: 82vh;
    overflow-y: auto;
    padding: 28px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    transform: translateY(16px);
    transition: transform 0.3s;
}

.modal-overlay.active .modal-content { transform: translateY(0); }

.modal-content h3 {
    color: var(--bordeaux);
    margin-bottom: 16px;
    font-size: 1.12rem;
}

.modal-body {
    font-size: 0.88rem;
    line-height: 1.75;
    color: var(--texte);
    white-space: pre-line;
}

.modal-close {
    display: block;
    margin: 24px auto 0;
    background: var(--bordeaux);
    color: var(--blanc);
    border: none;
    padding: 12px 32px;
    font-weight: 700;
    border-radius: var(--radius);
    cursor: pointer;
    font-size: 0.9rem;
    font-family: inherit;
}

.modal-close:hover { background: var(--bordeaux-dark); }

@keyframes fadeUp {
    from { opacity: 0; transform: translateY(18px); }
    to { opacity: 1; transform: translateY(0); }
}

@keyframes bannerIn {
    from { opacity: 0; transform: scale(1.02); }
    to { opacity: 1; transform: scale(1); }
}

@keyframes logoPop {
    from { opacity: 0; transform: scale(0.7); }
    to { opacity: 1; transform: scale(1); }
}

@keyframes titleReveal {
    0% {
        opacity: 0;
        transform: translateY(28px) scale(0.92);
        filter: blur(6px);
        letter-spacing: 8px;
    }
    60% { opacity: 1; filter: blur(0); }
    100% {
        opacity: 1;
        transform: translateY(0) scale(1);
        filter: blur(0);
        letter-spacing: 3px;
    }
}

@keyframes underlineGrow {
    from { width: 0; }
    to { width: 100%; }
}

@keyframes subtitleGlow {
    from {
        opacity: 0;
        transform: translateY(12px);
        letter-spacing: 10px;
    }
    to {
        opacity: 0.98;
        transform: translateY(0);
        letter-spacing: 6px;
        text-shadow: 0 0 18px rgba(255, 255, 255, 0.35);
    }
}

@keyframes letterPulse {
    0%, 100% { text-shadow: 0 0 12px rgba(255, 255, 255, 0.25); }
    50% { text-shadow: 0 0 22px rgba(255, 220, 220, 0.55); }
}

@media (max-width: 768px) {
    .section-a-layout { grid-template-columns: 1fr; }
    .photo-upload-box { flex-direction: row; justify-content: center; }
    .field-row { grid-template-columns: 1fr; }
    .form-footer { grid-template-columns: 1fr; }
    .btn-submit { width: 100%; }
    .header-logo { width: 68px; height: 68px; top: 12px; right: 12px; }
    .header-banner {
        min-height: 190px;
        border-bottom-left-radius: 45% 28px;
        border-bottom-right-radius: 45% 28px;
    }
    input, select, textarea { font-size: 16px !important; }
}
@media (max-width: 480px) {
    .section-body { padding: 14px; }
    .radio-group { gap: 8px 14px; }
    body { padding: 0; }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation: none !important;
        transition: none !important;
    }
    .header-content h1 .title-line,
    .header-content .subtitle,
    .header-content .deadline { opacity: 1; transform: none; }
}

    </style>
</head>
<body>
<!-- pf-version:archive-2026-07-13 -->

    <!-- EN-TÊTE seul (entete.jpg) — PAS de fond ar derrière -->
    <header class="header-banner" style="background-image:url('<?php echo htmlspecialchars($IMG['entete'], ENT_QUOTES, 'UTF-8'); ?>')">
        <img src="<?php echo htmlspecialchars($IMG['logo'], ENT_QUOTES, 'UTF-8'); ?>" alt="Paisible Fly Agency" class="header-logo" width="96" height="96">
        <div class="header-content">
            <h1 class="title-animated">
                <span class="title-line title-line-1">Bourses</span>
                <span class="title-line title-line-2">d'Études</span>
            </h1>
            <p class="subtitle title-animated-sub">VOTRE AVENIR COMMENCE ICI</p>
            <p class="deadline title-animated-deadline">Inscriptions / 2026-2027</p>
        </div>
    </header>

    <!-- Fond bourse-photo.jpg UNIQUEMENT derrière le formulaire -->
    <div class="form-area">
        <div class="form-area-bg" aria-hidden="true"
             style="background-image:url('<?php echo htmlspecialchars($IMG['ar'], ENT_QUOTES, 'UTF-8'); ?>')">
            <video id="bg-video"
                   autoplay
                   muted
                   loop
                   playsinline
                   preload="auto"
                   poster="<?php echo htmlspecialchars($IMG['ar'], ENT_QUOTES, 'UTF-8'); ?>">
                <source src="<?php echo htmlspecialchars($IMG['ar_mp4'], ENT_QUOTES, 'UTF-8'); ?>" type="video/mp4">
            </video>
        </div>

        <main class="container">

        <div id="form-wrapper">
            <form id="bourse-form"
                  novalidate
                  enctype="multipart/form-data"
                  data-submit-url="<?php echo htmlspecialchars($FORM_URL, ENT_QUOTES, 'UTF-8'); ?>"
                  data-download-url="<?php echo htmlspecialchars($DOWNLOAD_URL, ENT_QUOTES, 'UTF-8'); ?>">

                <input type="hidden" name="action" value="submit_bourse">
                <input type="hidden" name="dossier_number" id="dossier_number" value="">

                <section class="form-section" aria-labelledby="section-a-title">
                    <div class="section-header">
                        <span class="section-badge">A</span>
                        <span id="section-a-title">Informations personnelles</span>
                    </div>
                    <div class="section-body">
                        <div class="section-a-layout">
                            <div class="section-a-fields">

                                <div class="field-group full">
                                    <label for="nom_complet">Nom Complet</label>
                                    <input type="text" id="nom_complet" name="nom_complet" required autocomplete="name">
                                </div>

                                <div class="field-row">
                                    <div class="field-group">
                                        <label for="lieu_naissance">Lieu de naissance</label>
                                        <input type="text" id="lieu_naissance" name="lieu_naissance" required>
                                    </div>
                                    <div class="field-group">
                                        <label for="date_naissance">Date de naissance</label>
                                        <input type="date" id="date_naissance" name="date_naissance" required>
                                    </div>
                                </div>

                                <div class="field-group full">
                                    <label for="adresse">Adresse</label>
                                    <textarea id="adresse" name="adresse" rows="2" required></textarea>
                                </div>

                                <div class="field-group full">
                                    <label>Statut</label>
                                    <div class="radio-group">
                                        <label><input type="radio" name="statut" value="Célibataire" required> Célibataire</label>
                                        <label><input type="radio" name="statut" value="Marié(e)"> Marié(e)</label>
                                        <label><input type="radio" name="statut" value="Divorcé(e)"> Divorcé(e)</label>
                                        <label><input type="radio" name="statut" value="Autre"> Autre</label>
                                    </div>
                                </div>

                                <div class="field-row">
                                    <div class="field-group">
                                        <label for="email">E-Mail</label>
                                        <input type="email" id="email" name="email" required autocomplete="email"
                                               inputmode="email" spellcheck="false"
                                               placeholder="ex. : nom@gmail.com"
                                               aria-describedby="email-hint">
                                        <p id="email-hint" class="field-hint" hidden role="alert">
                                            Veuillez bien écrire votre adresse e-mail (ex. : nom@gmail.com).
                                        </p>
                                    </div>
                                    <div class="field-group">
                                        <label for="telephone">Téléphone</label>
                                        <div class="phone-wrapper">
                                            <span class="country-code-box" id="country-code" aria-label="Code pays">CD</span>
                                            <input type="tel" id="telephone" name="telephone" required placeholder="+243..." autocomplete="tel">
                                        </div>
                                        <input type="hidden" id="code_pays" name="code_pays" value="CD">
                                    </div>
                                </div>

                                <div class="field-row">
                                    <div class="field-group">
                                        <label for="nationalite">Nationalité</label>
                                        <select id="nationalite" name="nationalite" required></select>
                                    </div>
                                    <div class="field-group">
                                        <label>Genre</label>
                                        <div class="radio-group">
                                            <label><input type="radio" name="genre" value="Masculin" required> Masculin</label>
                                            <label><input type="radio" name="genre" value="Féminin"> Féminin</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="field-row">
                                    <div class="field-group">
                                        <label>Employé(e)</label>
                                        <div class="radio-group">
                                            <label><input type="radio" name="employe" value="Oui" required> Oui</label>
                                            <label><input type="radio" name="employe" value="Non"> Non</label>
                                        </div>
                                    </div>
                                    <div class="field-group" id="profession-group">
                                        <label for="profession">Profession</label>
                                        <input type="text" id="profession" name="profession" disabled placeholder="Si employé(e)">
                                    </div>
                                </div>

                            </div>

                            <div class="photo-upload-box">
                                <div class="photo-preview" id="photo-preview">
                                    <span class="photo-placeholder">PHOTO</span>
                                </div>
                                <label class="photo-upload-btn">
                                    Importer photo
                                    <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,image/jpeg,image/png" required>
                                </label>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="form-section" aria-labelledby="section-b-title">
                    <div class="section-header">
                        <span class="section-badge">B</span>
                        <span id="section-b-title">Vos études</span>
                    </div>
                    <div class="section-body">
                        <div class="field-row">
                            <div class="field-group">
                                <label for="niveau_etudes">Niveau d'études</label>
                                <select id="niveau_etudes" name="niveau_etudes" required>
                                    <option value="">— Sélectionnez —</option>
                                    <option value="Diplômé d'Etat D6">Diplômé d'Etat D6</option>
                                    <option value="Diplôme Collégiale">Diplôme Collégiale</option>
                                    <option value="Diplôme de Graduat (BAC+3)">Diplôme de Graduat (BAC+3)</option>
                                    <option value="Diplôme de Licence (BAC+5)">Diplôme de Licence (BAC+5)</option>
                                </select>
                            </div>
                            <div class="field-group">
                                <label for="annee_etudes">Année d'études</label>
                                <select id="annee_etudes" name="annee_etudes" required>
                                    <option value="">— Sélectionnez —</option>
                                    <option value="1ère Année">1ère Année</option>
                                    <option value="2ème Année">2ème Année</option>
                                    <option value="3ème Année">3ème Année</option>
                                    <option value="4ème Année">4ème Année</option>
                                    <option value="5ème Année">5ème Année</option>
                                    <option value="Terminé / Diplômé">Terminé / Diplômé</option>
                                </select>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="field-group">
                                <label for="institution">Nom d'institution</label>
                                <input type="text" id="institution" name="institution" required>
                            </div>
                            <div class="field-group">
                                <label for="section_faculte">Section / Faculté</label>
                                <input type="text" id="section_faculte" name="section_faculte" required>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="field-group">
                                <label for="pourcentage">Pourcentages (%)</label>
                                <input type="number" id="pourcentage" name="pourcentage" min="0" max="100" required>
                            </div>
                            <div class="field-group">
                                <label>Avez-vous distingué ?</label>
                                <div class="radio-group">
                                    <label><input type="radio" name="distingue" value="OUI" required> OUI</label>
                                    <label><input type="radio" name="distingue" value="NON"> NON</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="form-section" aria-labelledby="section-c-title">
                    <div class="section-header">
                        <span class="section-badge">C</span>
                        <span id="section-c-title">Informations sur la bourse</span>
                    </div>
                    <div class="section-body">
                        <div class="field-row">
                            <div class="field-group">
                                <label for="programme">Programmes</label>
                                <select id="programme" name="programme" required>
                                    <option value="">— Sélectionnez —</option>
                                    <option value="Enseignements Supérieures (Bachelor)">Enseignements Supérieures (Bachelor)</option>
                                    <option value="Doctorat en administration des affaires (DBA)">Doctorat en administration des affaires (DBA)</option>
                                    <option value="Formation Professionnelle">Formation Professionnelle</option>
                                    <option value="Mastère">Mastère</option>
                                </select>
                            </div>
                            <div class="field-group">
                                <label for="filiere">Filières</label>
                                <select id="filiere" name="filiere" disabled>
                                    <option value="">— Sélectionnez —</option>
                                </select>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="field-group">
                                <label for="pays_postuler">Pays où postuler</label>
                                <select id="pays_postuler" name="pays_postuler" required>
                                    <option value="France" selected>France</option>
                                </select>
                            </div>
                            <div class="field-group">
                                <label for="numero_dossier">N° Dossier</label>
                                <input type="text" id="numero_dossier" class="dossier-field" value="B - " readonly aria-readonly="true">
                            </div>
                        </div>
                    </div>
                </section>

                <div class="form-footer">
                    <div class="notes-block">
                        <p>
                            <strong>Notes :</strong> L'inscription à ce programme de bourse d'études est entièrement gratuite.
                            En soumettant ce formulaire, vous acceptez que vos données personnelles soient traitées
                            par Paisible Fly Agency dans le cadre de votre candidature. Toute fausse déclaration
                            entraînera le rejet automatique de votre dossier. Pour consulter les conditions
                            générales d'utilisation du programme, cliquez
                            <a href="https://paisiblefly.com/utilisation-bourse" target="_blank" rel="noopener noreferrer">ici...</a>
                        </p>
                        <div class="partner-logos">
                            <img src="<?php echo htmlspecialchars($IMG['b1'], ENT_QUOTES, 'UTF-8'); ?>" alt="Union Européenne">
                            <img src="<?php echo htmlspecialchars($IMG['b2'], ENT_QUOTES, 'UTF-8'); ?>" alt="République Française">
                            <img src="<?php echo htmlspecialchars($IMG['b3'], ENT_QUOTES, 'UTF-8'); ?>" alt="IESIG">
                            <img src="<?php echo htmlspecialchars($IMG['b4'], ENT_QUOTES, 'UTF-8'); ?>" alt="France Éducation International / TCF">
                        </div>
                    </div>
                    <button type="submit" class="btn-submit" id="submit-btn">POSTULEZ</button>
                </div>

            </form>
        </div>

        <div id="success-screen" class="success-screen hidden" role="status" aria-live="polite">
            <h2>Candidature envoyée !</h2>
            <p id="success-message"></p>
            <div class="success-actions">
                <button type="button" class="btn-secondary" id="btn-retour">Retour</button>
                <button type="button" class="btn-download" id="btn-download">Télécharger votre Accusé ici</button>
            </div>
        </div>

        </main>
    </div><!-- /.form-area -->

    <div id="info-modal" class="modal-overlay" aria-hidden="true" role="dialog" aria-modal="true">
        <div class="modal-content">
            <h3>Information sur le programme</h3>
            <div class="modal-body" id="modal-body"></div>
            <button type="button" class="modal-close" id="modal-close-btn">Accepter et Continuer</button>
        </div>
    </div>

    <script src="<?php echo htmlspecialchars($JS_COUNTRIES, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script src="<?php echo htmlspecialchars($JS_FORM, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script>
    (function () {
        var video = document.getElementById('bg-video');
        if (!video) return;

        video.muted = true;
        video.loop = true;
        video.playsInline = true;
        video.setAttribute('playsinline', '');
        video.setAttribute('webkit-playsinline', '');
        video.style.display = 'block';
        video.style.opacity = '1';
        video.style.visibility = 'visible';

        function forcePlay() {
            var p = video.play();
            if (p && typeof p.then === 'function') {
                p.catch(function () {
                    // Nouvelle tentative au premier clic / touch (autoplay navigateur)
                    var retry = function () {
                        video.play().catch(function () {});
                        document.removeEventListener('click', retry);
                        document.removeEventListener('touchstart', retry);
                    };
                    document.addEventListener('click', retry, { once: true });
                    document.addEventListener('touchstart', retry, { once: true });
                });
            }
        }

        if (video.readyState >= 2) {
            forcePlay();
        } else {
            video.addEventListener('loadeddata', forcePlay);
            video.addEventListener('canplay', forcePlay);
        }

        // Relance si la vidéo se met en pause
        video.addEventListener('pause', function () {
            if (!video.ended) forcePlay();
        });

        forcePlay();
    })();
    </script>

    <div id="pf-wait-overlay" class="pf-wait-overlay" aria-live="polite" aria-busy="false" hidden>
        <div class="pf-wait-ball" aria-hidden="true"></div>
        <div class="pf-wait-text">Veuillez patienter...</div>
    </div>
<?php require __DIR__ . '/includes/pf-visitors-snippet.php'; ?>
</body>
</html>
