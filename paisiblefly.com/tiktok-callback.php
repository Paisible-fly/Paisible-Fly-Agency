<?php
/**
 * Callback OAuth TikTok Login Kit (v2).
 * À enregistrer dans TikTok for Developers → Login Kit → Redirect URI :
 * https://paisiblefly.com/tiktok-callback.php
 */
declare(strict_types=1);

$cfg = @include __DIR__ . '/config/config.php';
if (!is_array($cfg)) {
    $cfg = [];
}
require_once __DIR__ . '/includes/PfTikTok.php';

$error = trim((string) ($_GET['error_description'] ?? $_GET['error'] ?? ''));
$code = trim((string) ($_GET['code'] ?? ''));
$state = trim((string) ($_GET['state'] ?? ''));

$redirectOk = 'admin.php?view=settings&set=api&api=tiktok&tt_meta=1';
$redirectErr = 'admin.php?view=settings&set=api&api=tiktok&tt_meta=0&tt_err=';

if ($error !== '') {
    header('Location: ' . $redirectErr . rawurlencode($error), true, 303);
    exit;
}

if ($code === '' || $state === '') {
    header('Location: ' . $redirectErr . rawurlencode('Connexion TikTok annulée ou incomplète.'), true, 303);
    exit;
}

$st = PfTikTok::consumeState($state, $cfg);
if (!$st) {
    header('Location: ' . $redirectErr . rawurlencode('Session OAuth expirée. Réessayez depuis Paramètres → API → TikTok.'), true, 303);
    exit;
}

try {
    PfTikTok::exchangeCode(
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
