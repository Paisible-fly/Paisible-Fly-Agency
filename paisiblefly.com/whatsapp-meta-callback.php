<?php
/**
 * Callback OAuth WhatsApp Embedded Signup (Meta).
 * URI à coller dans Facebook Login → Valid OAuth Redirect URIs :
 *   https://paisiblefly.com/whatsapp-meta-callback.php
 */
declare(strict_types=1);

$root = __DIR__;
$cfg = null;
$configFile = $root . '/config/config.php';
if (is_file($configFile)) {
    $loaded = include $configFile;
    if (is_array($loaded)) {
        $cfg = $loaded;
    }
}

require_once $root . '/includes/PfWhatsAppMeta.php';

$code = trim((string) ($_GET['code'] ?? ''));
$state = trim((string) ($_GET['state'] ?? ''));
$error = trim((string) ($_GET['error'] ?? ''));
$errorDesc = trim((string) ($_GET['error_description'] ?? ''));

$ok = false;
$msg = '';
try {
    if ($error !== '') {
        throw new RuntimeException($errorDesc !== '' ? $errorDesc : $error);
    }
    if ($code === '' || $state === '') {
        throw new RuntimeException('Code Facebook manquant. Relancez Connecter.');
    }
    PfWhatsAppMeta::completeOAuth($code, $state, $cfg);
    $ok = true;
    $msg = 'WhatsApp Meta connecté. Keyna peut répondre aux messages.';
} catch (Throwable $e) {
    $msg = $e->getMessage();
}

$dest = '/admin?view=whatsapp&meta=' . ($ok ? 'ok' : 'err') . '&m=' . rawurlencode($msg);
header('Location: ' . $dest, true, 303);
exit;
