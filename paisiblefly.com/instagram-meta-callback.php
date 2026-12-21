<?php
/**
 * Callback OAuth Meta / Facebook pour Instagram Messaging.
 * URL à enregistrer dans l’app Meta : https://paisiblefly.com/instagram-meta-callback.php
 */
declare(strict_types=1);

$cfg = @include __DIR__ . '/config/config.php';
if (!is_array($cfg)) {
    $cfg = [];
}
require_once __DIR__ . '/includes/PfInstagramMeta.php';

$error = trim((string) ($_GET['error_description'] ?? $_GET['error'] ?? ''));
$code = trim((string) ($_GET['code'] ?? ''));
$state = trim((string) ($_GET['state'] ?? ''));

$redirectOk = 'admin.php?view=settings&set=integration&integ=instagram&ig_meta=1';
$redirectErr = 'admin.php?view=settings&set=integration&integ=instagram&ig_meta=0&ig_err=';

if ($error !== '') {
    header('Location: ' . $redirectErr . rawurlencode($error), true, 303);
    exit;
}

if ($code === '' || $state === '') {
    header('Location: ' . $redirectErr . rawurlencode('Connexion Instagram annulée ou incomplète.'), true, 303);
    exit;
}

$st = PfInstagramMeta::consumeState($state, $cfg);
if (!$st) {
    header('Location: ' . $redirectErr . rawurlencode('Session OAuth expirée. Réessayez depuis Intégrations → Instagram.'), true, 303);
    exit;
}

try {
    PfInstagramMeta::exchangeCode(
        $code,
        (string) ($st['admin_id'] ?? ''),
        (string) ($st['admin_name'] ?? 'Admin'),
        $cfg
    );
    header('Location: ' . $redirectOk, true, 303);
    exit;
} catch (Throwable $e) {
    header('Location: ' . $redirectErr . rawurlencode($e->getMessage()), true, 303);
    exit;
}
