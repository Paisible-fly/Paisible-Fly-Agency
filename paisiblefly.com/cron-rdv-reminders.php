<?php
/**
 * Cron Hostinger – rappel du jour, puis relance dès que l’heure du rendez-vous est passée.
 *
 * URL (toutes les 10–15 min) :
 *   https://paisiblefly.com/cron-rdv-reminders.php?key=PF2026
 *
 * Ou CLI :
 *   php cron-rdv-reminders.php
 */
declare(strict_types=1);

$key = (string) ($_GET['key'] ?? '');
$cli = (PHP_SAPI === 'cli');
if (!$cli && $key !== 'PF2026') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Accès refusé.\n";
    exit;
}

require_once __DIR__ . '/includes/PfRdvDayNotice.php';
require_once __DIR__ . '/includes/PfRdvElapsedNotice.php';
require_once __DIR__ . '/includes/PfWhatsAppMeta.php';
header('Content-Type: application/json; charset=utf-8');
try {
    if (class_exists('PfWhatsAppMeta', false)) {
        PfWhatsAppMeta::keepLinesAlive();
    }
    $report = PfRdvDayNotice::run(true);
    $elapsed = PfRdvElapsedNotice::run(true);
    echo json_encode(array('success' => true, 'rdv' => $report, 'ecoule' => $elapsed), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
