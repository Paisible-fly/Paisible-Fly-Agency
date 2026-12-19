<?php
/**
 * Traitement formulaire bourse (AJAX uniquement)
 * Point d'entrée : POST action=submit_bourse
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$CONFIG = [
    'smtp' => [
        'host'       => getenv('SMTP_HOST') ?: 'smtp.hostinger.com',
        'port'       => (int) (getenv('SMTP_PORT') ?: 465),
        'username'   => getenv('SMTP_USER') ?: 'infos@paisiblefly.com',
        'password'   => getenv('SMTP_PASS') ?: '',
        'encryption' => getenv('SMTP_ENC') ?: 'ssl',
        'from_email' => 'infos@paisiblefly.com',
        'from_name'  => 'Paisible Fly – Agency',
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

if (!is_dir($CONFIG['paths']['uploads'])) {
    @mkdir($CONFIG['paths']['uploads'], 0755, true);
}
if (!is_dir($CONFIG['paths']['generated'])) {
    @mkdir($CONFIG['paths']['generated'], 0755, true);
}

$inc1 = __DIR__ . '/includes/functions.php';
$inc2 = __DIR__ . '/includes/PdfGenerator.php';
$inc3 = __DIR__ . '/includes/MailerService.php';

if (!file_exists($inc1) || !file_exists($inc2) || !file_exists($inc3)) {
    echo json_encode(['success' => false, 'message' => 'Fichiers includes/ manquants sur le serveur.']);
    exit;
}

require_once $inc1;
require_once $inc2;
require_once $inc3;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée.']);
    exit;
}

$action = isset($_POST['action']) ? $_POST['action'] : '';
if ($action !== 'submit_bourse') {
    echo json_encode(['success' => false, 'message' => 'Action invalide.']);
    exit;
}

$validation  = validateFormData($_POST);
$photoResult = validatePhotoUpload(isset($_FILES['photo']) ? $_FILES['photo'] : [], $CONFIG);
$errors      = array_merge($validation['errors'], $photoResult['errors']);

if (!empty($errors)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'errors' => $errors], JSON_UNESCAPED_UNICODE);
    exit;
}

$data      = $validation['data'];
$photoPath = $photoResult['path'];

try {
    $dossierNumber = generateDossierNumber(
        $CONFIG['paths']['generated'],
        $data['dossier_number_preferred'] ?? ''
    );

    $pdfPath = (new PdfGenerator($CONFIG))->generate($data, $photoPath, $dossierNumber);

    if (is_file(__DIR__ . '/includes/ReminderStore.php')) {
        require_once __DIR__ . '/includes/ReminderStore.php';
        if (function_exists('enrollDossierForMailCrons')) {
            enrollDossierForMailCrons($CONFIG['paths']['generated'], $data, $dossierNumber);
        } elseif (function_exists('registerCandidatureForBourseSequence')) {
            registerCandidatureForBourseSequence($CONFIG['paths']['generated'], $data, $dossierNumber);
        }
    }

    $mailer = new MailerService($CONFIG);
    // Candidat : Welcome + Suivez-nous (ancien « Vérifier résultats » supprimé)
    $mailer->sendBourseCandidateReceipt($data, $dossierNumber, $pdfPath);
    // Agence : (1) données complètes + (2) résumé CDC
    $mailer->sendBourseAgencyNotification($data, $dossierNumber, $photoPath);

    $downloadToken = bin2hex(random_bytes(16));
    file_put_contents(
        $CONFIG['paths']['generated'] . '/.token_' . $downloadToken,
        json_encode(['pdf' => $pdfPath, 'expires' => time() + 3600])
    );

    echo json_encode([
        'success'        => true,
        'nom_complet'    => $data['nom_complet'],
        'dossier_number' => $dossierNumber,
        'download_token' => $downloadToken,
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    if ($photoPath && file_exists($photoPath)) {
        @unlink($photoPath);
    }
    http_response_code(500);
    $payload = ['success' => false, 'message' => 'Erreur technique. Réessayez.'];
    if (getenv('APP_DEBUG') === 'true') {
        $payload['debug'] = $e->getMessage();
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
}
