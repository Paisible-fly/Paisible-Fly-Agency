<?php
/**
 * Point d’entrée Hostinger — génération / téléchargement PDF Application_code
 * (Demande de e-passeport). La logique vit dans includes/PfPasseportApplicationPdf.php
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/PfPasseportApplicationPdf.php';

/* Téléchargement admin éventuel : ?code=PB-XXX-XXX&final=1 */
$code = strtoupper(trim((string) ($_GET['code'] ?? '')));
if ($code !== '' && preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code)) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Non autorisé.';
        exit;
    }
    $final = !empty($_GET['final']);
    $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?: $code;
    $candidates = [];
    foreach (['PfPasseportBasicStore', 'PfPasseportStandardStore', 'PfPasseportPremiumStore'] as $cls) {
        $f = __DIR__ . '/includes/' . $cls . '.php';
        if (is_file($f)) {
            require_once $f;
        }
        if (!class_exists($cls, false)) {
            continue;
        }
        $dir = $cls::dataDir() . '/pdf';
        $candidates[] = $dir . '/' . $safe . '-application-final.pdf';
        $candidates[] = $dir . '/' . $safe . '-application.pdf';
    }
    $path = '';
    foreach ($candidates as $c) {
        if ($final && strpos($c, '-final') === false) {
            continue;
        }
        if (is_file($c)) {
            $path = $c;
            break;
        }
    }
    if ($path === '') {
        foreach ($candidates as $c) {
            if (is_file($c)) {
                $path = $c;
                break;
            }
        }
    }
    if ($path === '' || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'PDF Application introuvable.';
        exit;
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Application_code_' . $safe . '.pdf"');
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
echo "Application_code — générateur PDF Demande de e-passeport (Paisible Fly).\n";
