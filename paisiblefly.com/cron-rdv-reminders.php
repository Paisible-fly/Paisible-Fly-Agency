<?php
/**
 * Cron Hostinger – rappels rendez-vous + sync newsletter
 *
 * URL recommandée (toutes les 10–15 min) :
 *   https://paisiblefly.com/cron-rdv-reminders.php?key=PF2026
 *
 * Ou CLI :
 *   php cron-rdv-reminders.php
 *   php rendez-vous.php --reminder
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

$_GET['action'] = 'reminder';
$_GET['key'] = 'PF2026';
if ($cli) {
    $argv = $argv ?? [];
    if (!in_array('--reminder', $argv, true)) {
        $argv[] = '--reminder';
    }
}

require __DIR__ . '/rendez-vous.php';
