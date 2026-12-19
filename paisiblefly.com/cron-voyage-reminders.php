<?php
/**
 * Cron rappels dossiers voyage (sans paiement) — 24 h / jour 3 / jour 5.
 *
 * Hostinger (toutes les 10–30 min) :
 *   https://paisiblefly.com/cron-voyage-reminders.php?key=PAISIBLE_MAIL_CRON_2026
 *
 * Aussi appelé depuis api/cron-mails.php (même clé).
 */
header('Content-Type: application/json; charset=utf-8');
$cli = (PHP_SAPI === 'cli');
$key = (string) ($_GET['key'] ?? $_POST['key'] ?? '');
if (!$cli && $key !== 'PAISIBLE_MAIL_CRON_2026') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Clé invalide'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/includes/PfVoyageReminders.php';
try {
    $report = PfVoyageReminders::run();
    echo json_encode(['success' => true, 'voyage_rappels' => $report], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
