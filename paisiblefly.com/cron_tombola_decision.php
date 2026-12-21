<?php
/**
 * Décision Tombola Visa, 24 h après l’inscription.
 * Les dossiers sont dans generated/tombola/TV-XXX-XXX.json
 * (pas de table MySQL) : status, pays_attribue, decision_envoyee, date_soumission, code.
 *
 * Cron : php cron_tombola_decision.php
 * Ou : https://paisiblefly.com/cron_tombola_decision.php?key=VOTRE_CLE
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$root = __DIR__;
$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    $cfg = null;
    if (is_file($root . '/config/config.php')) {
        try {
            $cfg = require $root . '/config/config.php';
        } catch (Throwable $e) {
            $cfg = null;
        }
    }
    $keyExpected = '';
    if (is_array($cfg) && !empty($cfg['cron_key'])) {
        $keyExpected = (string) $cfg['cron_key'];
    } elseif (is_file($root . '/generated/cron-key.txt')) {
        $keyExpected = trim((string) @file_get_contents($root . '/generated/cron-key.txt'));
    }
    $keyGot = (string) ($_GET['key'] ?? $_POST['key'] ?? '');
    if ($keyExpected !== '' && !hash_equals($keyExpected, $keyGot)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

require_once $root . '/includes/PfTombola.php';
$out = ['ok' => true, 'at' => date('c')];
try {
    $out['contacts'] = PfTombola::syncContactsOnce();
} catch (Throwable $e) {
    $out['contacts_error'] = $e->getMessage();
}
try {
    $out['tombola'] = PfTombola::runDue(40);
} catch (Throwable $e) {
    $out['ok'] = false;
    $out['error'] = $e->getMessage();
}
try {
    $out['whatsapp'] = PfTombola::runWhatsAppDue(12);
} catch (Throwable $e) {
    $out['ok'] = false;
    $out['whatsapp_error'] = $e->getMessage();
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
