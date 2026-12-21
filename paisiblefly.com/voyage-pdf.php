<?php
/**
 * Téléchargement PDF réservation — fichier dédié (évite rewrite vers index).
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once __DIR__ . '/includes/PfVoyageReservation.php';
require_once __DIR__ . '/includes/PfVoyageReservationPdf.php';

$code = strtoupper(trim((string) ($_GET['code'] ?? $_GET['download'] ?? '')));
$key = preg_replace('/[^a-f0-9]/i', '', (string) ($_GET['k'] ?? '')) ?? '';

if (!preg_match('/^V-\d{3}-\d{3}$/', $code)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Code invalide.';
    exit;
}

$row = PfVoyageReservation::loadRow($code);
$tokenOk = false;
if (is_array($row)) {
    $want = (string) ($row['dl_token'] ?? $row['dl_token'] ?? '');
    $tokenOk = ($want !== '' && $key !== '' && hash_equals($want, $key));
}
$sessOk = !empty($_SESSION['pf_voyage_pdf'][$code]) || !empty($_SESSION['pf_voyage_pdf'][$code]);
if (!$tokenOk && !$sessOk) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Téléchargement non autorisé.';
    exit;
}

$pdfFile = PfVoyageReservationPdf::pathForCode($code);
if (is_array($row)) {
    try {
        $pdfFile = PfVoyageReservationPdf::generate($row);
    } catch (Throwable $e) {
        if ($pdfFile === '' || !is_file($pdfFile)) {
            $pdfFile = '';
        }
    }
}

if ($pdfFile === '' || !is_file($pdfFile)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'PDF introuvable.';
    exit;
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $code . '-reservation.pdf"');
header('Content-Length: ' . (string) filesize($pdfFile));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($pdfFile);
exit;
