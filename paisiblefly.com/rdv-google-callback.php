<?php
/**
 * Callback OAuth Google Calendar (RDV).
 * URI exacte à enregistrer dans Google Cloud :
 *   https://paisiblefly.com/rdv-google-callback.php
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once __DIR__ . '/includes/PfRdvGoogleCalendar.php';

$status = 'skip';
$errGoogle = strtolower(trim((string) ($_GET['error'] ?? '')));
$code = trim((string) ($_GET['code'] ?? ''));
$state = trim((string) ($_GET['state'] ?? ''));

$pending = is_array($_SESSION['pf_rdv_gcal_pending'] ?? null) ? $_SESSION['pf_rdv_gcal_pending'] : null;

if ($errGoogle !== '') {
    $status = 'skip';
} elseif ($code !== '' && $state !== '') {
    try {
        PfRdvGoogleCalendar::finishCallback($code, $state);
        $status = 'ok';
    } catch (Throwable $e) {
        $status = 'error';
        $_SESSION['pf_rdv_gcal_error'] = $e->getMessage();
    }
}

if (is_array($pending) && !empty($pending['code'])) {
    $rdvCode = (string) $pending['code'];
    $apptFile = null;
    $dir = __DIR__ . '/appointments/';
    $indexFile = $dir . '_codes_index.json';
    if (is_file($indexFile)) {
        $index = json_decode((string) @file_get_contents($indexFile), true);
        if (is_array($index) && !empty($index[$rdvCode]) && is_file($dir . $index[$rdvCode])) {
            $apptFile = $dir . $index[$rdvCode];
        }
    }
    $appt = $apptFile ? json_decode((string) @file_get_contents($apptFile), true) : null;
    if (!is_array($appt)) {
        $appt = [
            'code' => $rdvCode,
            'nom' => (string) ($pending['nom'] ?? ''),
            'email' => (string) ($pending['email'] ?? ''),
            'telephone' => (string) ($pending['telephone'] ?? ''),
            'objet' => (string) ($pending['objet'] ?? ''),
            'date_rdv' => (string) ($pending['date_rdv'] ?? ''),
            'heure_rdv' => (string) ($pending['heure_rdv'] ?? ''),
            'dossier' => '',
        ];
    }
    $_SESSION['pf_rdv_flash'] = [
        'success' => true,
        'code' => $rdvCode,
        'appt' => $appt,
        'mail_warning' => '',
        'dossier' => (string) ($appt['dossier'] ?? ''),
    ];
}

$_SESSION['pf_rdv_gcal_status'] = $status;
unset($_SESSION['pf_rdv_gcal_offer']);
header('Location: /rendez-vous?gcal=' . rawurlencode($status), true, 302);
exit;
