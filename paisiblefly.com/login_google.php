<?php
/**
 * Point d’entrée Google OAuth — démarrage + callback.
 * Après Google : OTP e-mail (pas de session compte tant que le code n’est pas validé).
 */
declare(strict_types=1);

$root = __DIR__;
require_once $root . '/includes/PfEspaceUsers.php';
PfEspaceUsers::bootSession();

function pf_oauth_login_fallback(string $err = ''): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'paisiblefly.com'));
    $q = array('view' => 'login');
    if ($err !== '') {
        $q['oauth_err'] = $err;
    }
    return 'https://' . $host . '/utilisateurs?' . http_build_query($q);
}

function pf_oauth_redirect(string $url): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    if (!headers_sent()) {
        header('Cache-Control: no-store');
        header('Location: ' . $url, true, 302);
    }
    exit;
}

function pf_oauth_fail(string $msg): void
{
    $msg = trim($msg);
    if ($msg === '') {
        $msg = 'Connexion Google impossible. Réessayez.';
    }
    if (function_exists('mb_strlen') && mb_strlen($msg, 'UTF-8') > 180) {
        $msg = mb_substr($msg, 0, 180, 'UTF-8') . '…';
    } elseif (strlen($msg) > 180) {
        $msg = substr($msg, 0, 180) . '…';
    }
    $to = pf_oauth_login_fallback($msg);
    if (class_exists('PfEspaceOAuth', false) && method_exists('PfEspaceOAuth', 'loginUrl')) {
        try {
            $to = PfEspaceOAuth::loginUrl($msg);
        } catch (Throwable $e2) {
        }
    }
    pf_oauth_redirect($to);
}

try {
    $usersLib = $root . '/includes/PfEspaceUsers.php';
    $oauthLib = $root . '/includes/PfEspaceOAuth.php';
    if (!is_file($usersLib) || !is_file($oauthLib)) {
        pf_oauth_fail('Fichiers Google OAuth manquants sur le serveur (includes/).');
    }
    require_once $usersLib;
    require_once $oauthLib;
    if (!class_exists('PfEspaceOAuth', false)) {
        pf_oauth_fail('Module Google OAuth introuvable.');
    }

    $err = trim((string) ($_GET['error'] ?? ''));
    if ($err !== '') {
        $desc = trim((string) ($_GET['error_description'] ?? 'Connexion Google annulée.'));
        pf_oauth_fail($desc !== '' ? $desc : 'Connexion Google annulée.');
    }

    $code = trim((string) ($_GET['code'] ?? ''));
    $state = trim((string) ($_GET['state'] ?? ''));

    if ($code !== '') {
        $res = PfEspaceOAuth::handleGoogleCallback($code, $state);
        $otp = is_array($res['otp'] ?? null) ? $res['otp'] : array();
        $cid = trim((string) ($otp['challenge_id'] ?? ($_SESSION['pf_espace_oauth_challenge'] ?? '')));
        if ($cid === '') {
            pf_oauth_fail('Code de vérification Google introuvable. Réessayez.');
        }
        $masked = trim((string) ($otp['email_masked'] ?? ($_SESSION['pf_espace_oauth_email_masked'] ?? '')));
        pf_oauth_redirect(PfEspaceOAuth::afterOtpUrl($cid, $masked));
    }

    pf_oauth_redirect(PfEspaceOAuth::startUrl('google'));
} catch (Throwable $e) {
    pf_oauth_fail($e->getMessage());
}
