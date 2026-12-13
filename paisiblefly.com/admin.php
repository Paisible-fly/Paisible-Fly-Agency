<?php
/**
 * Page admin Paisible Fly — Profil étudiant
 * URL : https://paisiblefly.com/admin
 *
 * La recherche N° Dossier charge le profil ICI (pas via une API mail).
 */
$cfg = @include __DIR__ . '/config/config.php';
$adminPass = is_array($cfg)
    ? (string) ($cfg['admin_messages_password'] ?? '')
    : '';

/* Session longue durée : reste connecté jusqu’à déconnexion manuelle (~10 ans) */
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $pfSessionLifetime = 60 * 60 * 24 * 365 * 10; /* 10 ans */
    session_set_cookie_params(array(
        'lifetime' => $pfSessionLifetime,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    ini_set('session.gc_maxlifetime', (string) $pfSessionLifetime);
    ini_set('session.cookie_lifetime', (string) $pfSessionLifetime);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    @ini_set('display_errors', '0');
    session_start();
}

require_once __DIR__ . '/includes/PfAdminSecurity.php';
PfAdminSecurity::tryRestoreFromRememberCookie();
PfAdminSecurity::boot();

/** JSON sûr dans une balise script (évite de tuer tout le JS admin). */
function pf_admin_json_for_script($data)
{
    $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $json = json_encode($data, $flags);
    return ($json !== false && $json !== '') ? $json : 'null';
}

/** Boot hub : compteurs seulement, pas les listes (trop lourdes / cassent le script). */
function pf_admin_hub_boot_for_js($stats)
{
    if (!is_array($stats)) {
        return array('success' => false);
    }
    $out = array();
    foreach ($stats as $k => $v) {
        $key = (string) $k;
        if (substr($key, -5) === '_list' || $key === 'debug_generated_dirs') {
            continue;
        }
        $out[$key] = $v;
    }
    if (!isset($out['success'])) {
        $out['success'] = true;
    }
    return $out;
}

if (isset($_GET['logout'])) {
    PfAdminSecurity::destroyAdminSession();
    header('Location: /admin', true, 303);
    exit;
}

$logged = !empty($_SESSION['pf_admin_msg']);
$pfAdminVideo = 'https://paisiblefly.com/admin-a.mp4';
$showWelcome = false;
$loginError = '';
$otpInfo = '';
$setPasswordMode = false;
$setPasswordToken = '';
$setPasswordUser = null;
$setPasswordError = '';
$setPasswordSuccess = '';
$loginEmailPrefill = '';
$loginSuccessInfo = '';
if (!empty($_SESSION['pf_login_error'])) {
    $loginError = (string) $_SESSION['pf_login_error'];
    unset($_SESSION['pf_login_error']);
}
if (!empty($_SESSION['pf_otp_info'])) {
    $otpInfo = (string) $_SESSION['pf_otp_info'];
    unset($_SESSION['pf_otp_info']);
}
if (!empty($_SESSION['pf_login_email_prefill'])) {
    $loginEmailPrefill = (string) $_SESSION['pf_login_email_prefill'];
    unset($_SESSION['pf_login_email_prefill']);
}
if (!empty($_SESSION['pf_password_activated'])) {
    $loginSuccessInfo = (string) $_SESSION['pf_password_activated'];
    unset($_SESSION['pf_password_activated']);
}

/* ——— Activation compte admin (lien d’invitation) ——— */
$pickInviteToken = static function (): string {
    foreach (['invite_token', 'token'] as $key) {
        if (!isset($_GET[$key])) {
            continue;
        }
        $t = preg_replace('/[^a-f0-9]/', '', strtolower((string) $_GET[$key]));
        if (strlen($t) >= 32) {
            return $t;
        }
    }
    if (isset($_POST['set_password_token'])) {
        $t = preg_replace('/[^a-f0-9]/', '', strtolower((string) $_POST['set_password_token']));
        if (strlen($t) >= 32) {
            return $t;
        }
    }
    return '';
};
$setPasswordToken = $pickInviteToken();
$wantsSetPassword = $setPasswordToken !== ''
    || isset($_GET['set_password'])
    || isset($_GET['set-password'])
    || isset($_GET['invite_token'])
    || isset($_POST['set_password_token']);
if ($wantsSetPassword) {
    require_once __DIR__ . '/includes/PfAdminUsers.php';
    $setPasswordMode = true;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'], $_POST['password2'])) {
        PfAdminSecurity::requireCsrfOrFail(false);
        $resPw = PfAdminUsers::setPasswordWithToken(
            $setPasswordToken,
            (string) $_POST['password'],
            (string) $_POST['password2'],
            is_array($cfg) ? $cfg : null
        );
        if (!empty($resPw['ok'])) {
            /* Après confirmation → page de connexion (e-mail prérempli) puis OTP */
            $_SESSION['pf_password_activated'] = 'Mot de passe créé. Connectez-vous, puis validez le code OTP reçu par e-mail.';
            $_SESSION['pf_login_email_prefill'] = (string) ($resPw['email'] ?? '');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Location: /admin', true, 303);
            exit;
        }
        $setPasswordError = (string) ($resPw['message'] ?? 'Échec.');
        $setPasswordUser = PfAdminUsers::findByInviteToken($setPasswordToken, is_array($cfg) ? $cfg : null);
    } else {
        $setPasswordUser = $setPasswordToken !== ''
            ? PfAdminUsers::findByInviteToken($setPasswordToken, is_array($cfg) ? $cfg : null)
            : null;
        if ($setPasswordToken === '' || !$setPasswordUser) {
            $setPasswordError = 'Lien invalide ou expiré. Demandez une nouvelle invitation.';
        }
        header('Location: /admin-set-password.php?token=' . rawurlencode($setPasswordToken), true, 302);
        exit;
    }
}

$adminSelfUrl = '/admin';
if (!empty($_SERVER['HTTP_HOST'])) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $adminSelfUrl = ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . '/admin';
}

$agencyEmail = is_array($cfg) ? (string) ($cfg['agency_email'] ?? 'infos@paisiblefly.com') : 'infos@paisiblefly.com';

/* Annuler l’étape OTP */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp_cancel'])) {
    PfAdminSecurity::requireCsrfOrFail(false);
    unset(
        $_SESSION['pf_admin_otp_challenge'],
        $_SESSION['pf_admin_otp_email_masked'],
        $_SESSION['pf_admin_otp_identity'],
        $_SESSION['pf_admin_pending_user']
    );
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Location: ' . $adminSelfUrl, true, 303);
    exit;
}

/* Renvoyer OTP admin */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp_resend'])) {
    PfAdminSecurity::requireCsrfOrFail(false);
    $rl = PfAdminSecurity::checkLoginRateLimit();
    if (empty($rl['ok'])) {
        $_SESSION['pf_login_error'] = $rl['message'];
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $adminSelfUrl, true, 303);
        exit;
    }
    $chal = (string) ($_SESSION['pf_admin_otp_challenge'] ?? '');
    if ($chal !== '' && is_file(__DIR__ . '/includes/PfOtp.php')) {
        require_once __DIR__ . '/includes/PfOtp.php';
        try {
            $otp = PfOtp::resend($chal);
            $_SESSION['pf_admin_otp_challenge'] = $otp['challenge_id'];
            $_SESSION['pf_admin_otp_email_masked'] = $otp['email_masked'];
            $_SESSION['pf_otp_info'] = 'Nouveau code envoyé — valable 5 minutes.';
        } catch (Throwable $e) {
            unset($_SESSION['pf_admin_otp_challenge'], $_SESSION['pf_admin_otp_email_masked']);
            $_SESSION['pf_login_error'] = $e->getMessage();
        }
    }
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Location: ' . $adminSelfUrl, true, 303);
    exit;
}

/* Vérifier OTP admin → finaliser connexion */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp_code'])) {
    PfAdminSecurity::requireCsrfOrFail(false);
    $rl = PfAdminSecurity::checkLoginRateLimit();
    if (empty($rl['ok'])) {
        $_SESSION['pf_login_error'] = $rl['message'];
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $adminSelfUrl, true, 303);
        exit;
    }
    $chal = (string) ($_SESSION['pf_admin_otp_challenge'] ?? '');
    $code = (string) ($_POST['otp_code'] ?? '');
    $otpIdentity = (string) ($_SESSION['pf_admin_otp_identity'] ?? 'admin');
    require_once __DIR__ . '/includes/PfOtp.php';
    $check = PfOtp::verify($chal, $code, 'admin', $otpIdentity);
    if (empty($check['ok'])) {
        PfAdminSecurity::registerLoginFailure();
        $_SESSION['pf_login_error'] = $check['message'] ?? 'Code OTP incorrect.';
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $adminSelfUrl, true, 303);
        exit;
    }
    $pendingUser = (isset($_SESSION['pf_admin_pending_user']) && is_array($_SESSION['pf_admin_pending_user']))
        ? $_SESSION['pf_admin_pending_user']
        : null;
    unset(
        $_SESSION['pf_admin_otp_challenge'],
        $_SESSION['pf_admin_otp_email_masked'],
        $_SESSION['pf_admin_otp_identity'],
        $_SESSION['pf_admin_pending_user']
    );
    PfAdminSecurity::onSuccessfulLogin();
    $loginLabel = date('d/m/Y H:i');
    $_SESSION['pf_admin_msg'] = true;
    $_SESSION['pf_last_login'] = $loginLabel;
    $_SESSION['pf_welcome_once'] = bin2hex(random_bytes(8));
    if ($pendingUser) {
        $_SESSION['pf_admin_is_owner'] = false;
        $_SESSION['pf_admin_user_id'] = (string) ($pendingUser['id'] ?? '');
        $_SESSION['pf_admin_name'] = (string) ($pendingUser['name'] ?? 'Administrateur');
        $_SESSION['pf_admin_role'] = (string) ($pendingUser['role'] ?? '');
        $_SESSION['pf_admin_email'] = (string) ($pendingUser['email'] ?? '');
        $_SESSION['pf_admin_phone'] = (string) ($pendingUser['phone'] ?? '');
        $_SESSION['pf_admin_access'] = (string) ($pendingUser['access'] ?? 'lecture');
    } else {
        $_SESSION['pf_admin_is_owner'] = true;
        $_SESSION['pf_admin_user_id'] = 'owner';
        $_SESSION['pf_admin_name'] = 'Tayler Lundvall';
        $_SESSION['pf_admin_role'] = 'Directeur';
        $_SESSION['pf_admin_email'] = $agencyEmail;
        $_SESSION['pf_admin_phone'] = '';
        $_SESSION['pf_admin_access'] = 'full';
    }
    $_SESSION['pf_pending_admin_login_notify'] = array(
        'at' => date('c'),
        'label' => $loginLabel,
        'ip' => PfAdminSecurity::clientIp(),
        'ua' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 180),
        'name' => (string) ($_SESSION['pf_admin_name'] ?? 'Admin'),
        'is_guest' => empty($_SESSION['pf_admin_is_owner']),
        'user_id' => (string) ($_SESSION['pf_admin_user_id'] ?? ''),
        'role' => (string) ($_SESSION['pf_admin_role'] ?? ''),
        'email' => (string) ($_SESSION['pf_admin_email'] ?? ''),
    );
    PfAdminSecurity::issueRememberToken();
    $redir = $adminSelfUrl . (strpos($adminSelfUrl, '?') === false ? '?' : '&')
        . 'w=' . rawurlencode((string) $_SESSION['pf_welcome_once']);
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Location: ' . $redir, true, 303);
    exit;
}

/* Étape 1 : e-mail + mot de passe → OTP (pas encore connecté) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_password'])) {
    PfAdminSecurity::requireCsrfOrFail(false);
    $rl = PfAdminSecurity::checkLoginRateLimit();
    if (empty($rl['ok'])) {
        $_SESSION['pf_login_error'] = $rl['message'];
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $adminSelfUrl, true, 303);
        exit;
    }
    $p = (string) $_POST['login_password'];
    $loginEmail = strtolower(trim((string) ($_POST['login_email'] ?? '')));
    if (!empty($_SESSION['pf_admin_msg'])) {
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $adminSelfUrl, true, 303);
        exit;
    }
    require_once __DIR__ . '/includes/PfOtp.php';

    /* Compte maître (mot de passe historique ou modifié dans Paramètres) */
    require_once __DIR__ . '/includes/PfAdminUsers.php';
    if (PfAdminUsers::verifyMasterPassword($p, $adminPass, is_array($cfg) ? $cfg : null)) {
        try {
            $otp = PfOtp::issueAndSend('admin', 'admin', $agencyEmail, 'Tayler Lundvall');
            $_SESSION['pf_admin_otp_challenge'] = $otp['challenge_id'];
            $_SESSION['pf_admin_otp_email_masked'] = $otp['email_masked'];
            $_SESSION['pf_admin_otp_identity'] = 'admin';
            unset($_SESSION['pf_admin_pending_user']);
            $_SESSION['pf_otp_info'] = 'Code envoyé — valable 5 minutes.';
        } catch (Throwable $e) {
            unset($_SESSION['pf_admin_otp_challenge'], $_SESSION['pf_admin_otp_email_masked'], $_SESSION['pf_admin_otp_identity']);
            $_SESSION['pf_login_error'] = 'OTP non envoyé : ' . $e->getMessage();
        }
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $adminSelfUrl, true, 303);
        exit;
    }

    /* Administrateurs invités */
    if ($loginEmail === '' || !filter_var($loginEmail, FILTER_VALIDATE_EMAIL)) {
        PfAdminSecurity::registerLoginFailure();
        $_SESSION['pf_login_error'] = 'Saisissez votre e-mail administrateur et votre mot de passe.';
        unset($_SESSION['pf_admin_otp_challenge'], $_SESSION['pf_admin_otp_email_masked'], $_SESSION['pf_admin_otp_identity'], $_SESSION['pf_admin_pending_user']);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $adminSelfUrl, true, 303);
        exit;
    }
    $auth = PfAdminUsers::verifyLogin($loginEmail, $p, is_array($cfg) ? $cfg : null);
    if (empty($auth['ok']) || empty($auth['user'])) {
        PfAdminSecurity::registerLoginFailure();
        $_SESSION['pf_login_error'] = $auth['message'] ?? 'E-mail ou mot de passe incorrect.';
        unset($_SESSION['pf_admin_otp_challenge'], $_SESSION['pf_admin_otp_email_masked'], $_SESSION['pf_admin_otp_identity'], $_SESSION['pf_admin_pending_user']);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $adminSelfUrl, true, 303);
        exit;
    }
    $u = $auth['user'];
    /* u_… (pas de ":") — le sanitize OTP cassait "u:id" → échec à la validation */
    $identity = 'u_' . (string) ($u['id'] ?? '');
    try {
        $otp = PfOtp::issueAndSend(
            'admin',
            $identity,
            (string) $u['email'],
            (string) ($u['name'] ?? 'Administrateur')
        );
        $_SESSION['pf_admin_otp_challenge'] = $otp['challenge_id'];
        $_SESSION['pf_admin_otp_email_masked'] = $otp['email_masked'];
        $_SESSION['pf_admin_otp_identity'] = $identity;
        $_SESSION['pf_admin_pending_user'] = array(
            'id' => (string) ($u['id'] ?? ''),
            'name' => (string) ($u['name'] ?? ''),
            'role' => (string) ($u['role'] ?? ''),
            'email' => (string) ($u['email'] ?? ''),
            'phone' => (string) ($u['phone'] ?? ''),
            'access' => (string) ($u['access'] ?? 'lecture'),
        );
        $_SESSION['pf_otp_info'] = 'Code envoyé — valable 5 minutes.';
    } catch (Throwable $e) {
        unset($_SESSION['pf_admin_otp_challenge'], $_SESSION['pf_admin_otp_email_masked'], $_SESSION['pf_admin_otp_identity'], $_SESSION['pf_admin_pending_user']);
        $_SESSION['pf_login_error'] = 'OTP non envoyé : ' . $e->getMessage();
    }
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Location: ' . $adminSelfUrl, true, 303);
    exit;
}

$otpPending = !$logged && !empty($_SESSION['pf_admin_otp_challenge']);
$otpEmailMasked = (string) ($_SESSION['pf_admin_otp_email_masked'] ?? '');

/* Welcome uniquement avec jeton one-shot dans l’URL (jamais au simple F5) */
if ($logged && !empty($_GET['w']) && !empty($_SESSION['pf_welcome_once'])
    && hash_equals((string) $_SESSION['pf_welcome_once'], (string) $_GET['w'])) {
    unset($_SESSION['pf_welcome_once']);
}
$showWelcome = false;

/* Mail + notif après la redirection GET (ne bloque jamais le login) */
if ($logged && !empty($_SESSION['pf_pending_admin_login_notify']) && is_array($_SESSION['pf_pending_admin_login_notify'])) {
    $pending = $_SESSION['pf_pending_admin_login_notify'];
    unset($_SESSION['pf_pending_admin_login_notify']);
    $ip = trim((string) ($pending['ip'] ?? ''));
    if (strpos($ip, ',') !== false) {
        $ip = trim(explode(',', $ip)[0]);
    }
    $ua = (string) ($pending['ua'] ?? '');
    $loginAt = (string) ($pending['at'] ?? date('c'));
    $loginLabel = (string) ($pending['label'] ?? date('d/m/Y H:i'));
    $agentName = trim((string) ($pending['name'] ?? 'Administrateur'));
    if ($agentName === '') {
        $agentName = 'Administrateur';
    }
    $isGuestLogin = !empty($pending['is_guest']);
    $agentRole = trim((string) ($pending['role'] ?? ''));
    if ($agentRole === '') {
        $agentRole = 'Administrateur';
    }
    $agentEmail = trim((string) ($pending['email'] ?? ''));
    $agentUserId = trim((string) ($pending['user_id'] ?? ''));
    $adminNotifLib = __DIR__ . '/includes/PfAdminNotif.php';
    if (is_file($adminNotifLib)) {
        require_once $adminNotifLib;
        if ($isGuestLogin) {
            PfAdminNotif::push([
                'id' => 'admin:agent-login:' . ($agentUserId !== '' ? $agentUserId . ':' : '') . date('YmdHis', strtotime($loginAt) ?: time()),
                'type' => 'login',
                'title' => 'Agent connecté',
                'body' => $agentName . ' s’est connecté(e) à son espace de travail admin'
                    . ($ip !== '' ? ' — IP ' . $ip : '') . '.',
                'scope' => 'owner',
                'at' => $loginAt,
            ]);
        } else {
            PfAdminNotif::push([
                'id' => 'admin:self-login:' . date('YmdHis', strtotime($loginAt) ?: time()),
                'type' => 'login',
                'title' => 'Connexion admin',
                'body' => $agentName . ' s’est connecté(e) à l’espace admin'
                    . ($ip !== '' ? ' — IP ' . $ip : '') . '.',
                'at' => $loginAt,
            ]);
        }
    }
    /* Présence immédiate + notif « en ligne » pour les agents invités */
    if ($isGuestLogin && $agentUserId !== '') {
        $presenceLib = __DIR__ . '/includes/PfAdminPresence.php';
        if (is_file($presenceLib)) {
            require_once $presenceLib;
            PfAdminPresence::heartbeat($agentUserId, $agentName, true);
        }
    }
    $agencyEmail = is_array($cfg) ? (string) ($cfg['agency_email'] ?? 'infos@paisiblefly.com') : 'infos@paisiblefly.com';
    $pfMailLib = __DIR__ . '/includes/PfMail.php';
    $pfTplLib = __DIR__ . '/includes/PfMailTemplates.php';
    if ($agencyEmail !== '' && is_file($pfMailLib) && is_file($pfTplLib)) {
        try {
            require_once $pfMailLib;
            require_once $pfTplLib;
            if ($isGuestLogin) {
                $tpl = PfMailTemplates::agentWorkspaceLogin();
                PfMail::sendHtml(
                    $agencyEmail,
                    'Paisible Fly – Agency',
                    $tpl['subject'],
                    $tpl['html'],
                    [
                        'agent_nom' => $agentName,
                        'agent_role' => $agentRole,
                        'agent_email' => $agentEmail !== '' ? $agentEmail : '—',
                        'date_connexion' => $loginLabel,
                        'ip_connexion' => $ip !== '' ? $ip : '—',
                        'navigateur' => $ua !== '' ? $ua : '—',
                        'admin_url' => 'https://paisiblefly.com/admin.php',
                    ]
                );
            } else {
                $tpl = PfMailTemplates::adminLogin();
                PfMail::sendHtml(
                    $agencyEmail,
                    'Paisible Fly – Agency',
                    $tpl['subject'],
                    $tpl['html'],
                    [
                        'date_connexion' => $loginLabel,
                        'ip_connexion' => $ip !== '' ? $ip : '—',
                        'navigateur' => $ua !== '' ? $ua : '—',
                        'admin_url' => 'https://paisiblefly.com/admin.php',
                    ]
                );
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
}

$lastLogin = !empty($_SESSION['pf_last_login']) ? (string) $_SESSION['pf_last_login'] : date('d/m/Y H:i');


/* ——— AJAX : confirmer paiement frais de dossier + e-mail candidat ——— */
$ajaxAction = '';
if (isset($_POST['ajax'])) {
    $ajaxAction = (string) $_POST['ajax'];
} elseif (isset($_GET['ajax'])) {
    $ajaxAction = (string) $_GET['ajax'];
}
/* Sécurité AJAX : session + CSRF (POST) */
if ($ajaxAction !== '') {
    if (empty($_SESSION['pf_admin_msg'])) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        PfAdminSecurity::requireCsrfOrFail(true);
    }
}
if ($ajaxAction === 'confirm_frais_paye') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once __DIR__ . '/includes/PfMail.php';
    require_once __DIR__ . '/includes/PfMailTemplates.php';

    $dossier = strtoupper(trim((string) ($_POST['dossier'] ?? $_GET['dossier'] ?? '')));
    $dossier = preg_replace('/\s+/', '', $dossier);
    if (preg_match('/^B-?(\d{3})-?(\d{3})$/', $dossier, $m)) {
        $dossier = 'B-' . $m[1] . '-' . $m[2];
    }
    if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Dossier invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }

    $meta = PfMail::loadMeta($dossier);
    $email = trim((string) ($meta['email'] ?? ''));
    $nom = trim((string) ($meta['nom_complet'] ?? 'Candidat'));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(array(
            'success' => false,
            'message' => 'E-mail candidat introuvable sur ce dossier.',
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!isset($meta['mails']) || !is_array($meta['mails'])) {
        $meta['mails'] = array();
    }

    $pfIsFraisOn = static function ($dossier, $meta) {
        if (method_exists('PfMail', 'isFraisConfirm')) {
            return (bool) PfMail::isFraisConfirm($dossier, $meta);
        }
        return !empty($meta['frais_dossier_confirme'])
            || !empty($meta['mails']['frais_admin_verified']);
    };
    $pfSetFraisFlag = static function ($dossier, $on, $extra = array()) {
        if (method_exists('PfMail', 'setFraisConfirmFlag')) {
            return (bool) PfMail::setFraisConfirmFlag($dossier, (bool) $on, $extra);
        }
        return true;
    };
    $pfDeliverMobule = static function ($dossier, $meta) {
        $lib = __DIR__ . '/includes/PfModuleComplet.php';
        if (!is_file($lib)) {
            return array('ok' => false, 'message' => 'PfModuleComplet.php manquant — uploadez includes/PfModuleComplet.php');
        }
        try {
            require_once $lib;
            if (!class_exists('PfModuleComplet', false)) {
                return array('ok' => false, 'message' => 'Classe PfModuleComplet absente.');
            }
            return PfModuleComplet::deliverOnFraisActivate($dossier, is_array($meta) ? $meta : array());
        } catch (Throwable $e) {
            return array('ok' => false, 'message' => 'Mobule: ' . $e->getMessage());
        }
    };

    $currentlyOn = $pfIsFraisOn($dossier, $meta);
    $enableRaw = isset($_POST['enable']) ? (string) $_POST['enable'] : '';
    if ($enableRaw === '') {
        $enable = !$currentlyOn;
    } else {
        $enable = in_array(strtolower($enableRaw), array('1', 'true', 'on', 'yes'), true);
    }

    $loginUrl = PfMail::LOGIN_URL;
    $pin = PfMail::expectedPin($dossier);
    $payLabel = PfMail::paymentDateLabel($meta);
    $vars = PfMail::profileVars(array_merge($meta, array(
        'dossier' => $dossier,
        'email' => $email,
        'nom_complet' => $nom,
        'approuve' => !empty($meta['approuve']) || ((int) ($meta['pourcentage'] ?? 0) >= 50),
    )));

    /* ——— DÉSACTIVATION manuelle admin ——— */
    if (!$enable) {
        if (!$currentlyOn) {
            echo json_encode(array(
                'success' => true,
                'enabled' => false,
                'frais_dossier_confirme' => false,
                'message' => 'Le bloc est déjà désactivé.',
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }

        $meta['frais_dossier_confirme'] = false;
        $meta['mails']['frais_admin_verified'] = false;
        $meta['mails']['admin_account_disabled'] = true;
        $meta['mails']['admin_disabled_at'] = date('c');
        $meta['mails']['admin_disabled_by'] = (string) ($_SESSION['pf_admin_user_id'] ?? 'admin');
        $meta['mails']['account_locked'] = true;
        $meta['mails']['timer_lock_disabled'] = false;
        $meta['mails']['payment_verified_needs_pin'] = true;
        $meta['mails']['unlock_attempts'] = 0;
        unset($meta['mails']['unlock_cooldown_until']);

        /* Persister d’abord : retire le badge bleu même si l’e-mail échoue */
        $pfSetFraisFlag($dossier, false);
        if (!PfMail::saveMeta($dossier, $meta)) {
            http_response_code(500);
            echo json_encode(array(
                'success' => false,
                'message' => 'Impossible d’enregistrer la désactivation. Réessayez.',
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }

        $mailOk = true;
        $mailErr = '';
        try {
            if (method_exists('PfMailTemplates', 'accountDisabledByAdmin')) {
                $tpl = PfMailTemplates::accountDisabledByAdmin($pin, $loginUrl, $dossier);
                PfMail::sendHtml($email, $nom, $tpl['subject'], $tpl['html'], $vars);
            }
        } catch (Throwable $e) {
            $mailOk = false;
            $mailErr = $e->getMessage();
        }

        if (is_file(__DIR__ . '/includes/PfNotif.php')) {
            require_once __DIR__ . '/includes/PfNotif.php';
            try {
                PfNotif::push($dossier, array(
                    'id' => 'mail:admin-disabled:' . date('YmdHis'),
                    'type' => 'lock',
                    'title' => 'Compte désactivé',
                    'body' => 'Votre compte a été désactivé par l’administration. Un e-mail vous a été envoyé.',
                    'action' => 'unlock',
                    'unread' => true,
                ));
            } catch (Throwable $e) {
            }
        }

        $msg = 'Bloc désactivé. Badge retiré. Compte bloqué + e-mail envoyé à ' . $email . '.';
        if (!$mailOk) {
            $msg = 'Bloc désactivé et badge retiré. Compte bloqué. E-mail non envoyé : ' . $mailErr;
        }
        echo json_encode(array(
            'success' => true,
            'enabled' => false,
            'frais_dossier_confirme' => false,
            'frais_dossier_paye' => !empty($meta['frais_dossier_paye']),
            'account_locked' => true,
            'mail_sent' => $mailOk,
            'message' => $msg,
            'email' => $email,
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* ——— ACTIVATION admin (reste actif jusqu’à désactivation manuelle) ——— */
    if ($currentlyOn) {
        $meta['frais_dossier_paye'] = true;
        $meta['frais_dossier_confirme'] = true;
        $meta['mails']['frais_admin_verified'] = true;
        $meta['mails']['admin_account_disabled'] = false;
        $pfSetFraisFlag($dossier, true, array(
            'by' => (string) ($_SESSION['pf_admin_user_id'] ?? 'admin'),
        ));
        PfMail::saveMeta($dossier, $meta);

        /* Toujours (re)déposer le message + PDF Mobule */
        $modRes = $pfDeliverMobule($dossier, $meta);
        $moduleInfo = !empty($modRes['message']) ? (' ' . $modRes['message']) : '';

        echo json_encode(array(
            'success' => true,
            'enabled' => true,
            'frais_dossier_confirme' => true,
            'already' => true,
            'mobule_ok' => !empty($modRes['ok']),
            'message' => 'Bloc déjà activé.' . $moduleInfo,
            'chrono_pending' => !empty($meta['mails']['chrono_pending_start']),
            'chrono_mode' => $meta['mails']['chrono_mode'] ?? null,
            'chrono_ends_at' => $meta['mails']['chrono_ends_at'] ?? null,
            'chrono_started' => !empty($meta['mails']['chrono_ends_at']),
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    $remaining = PfMail::chronoRemainingSeconds($meta);
    $chronoExhausted = ($remaining <= 0);

    $meta['frais_dossier_paye'] = true;
    $meta['frais_dossier_confirme'] = true;
    $meta['mails']['frais_admin_verified'] = true;
    $meta['mails']['admin_account_disabled'] = false;
    $meta['mails']['payment_verified_at'] = date('c');
    $meta['mails']['payment_verified_by'] = (string) ($_SESSION['pf_admin_user_id'] ?? 'admin');
    $meta['mails']['payment_verified_mode'] = $chronoExhausted ? 'locked' : 'active';
    $meta['mails']['payment_verified_needs_pin'] = $chronoExhausted;

    /* Remplace le chrono 72h30 (même s’il reste du temps) → 720h30 au prochain login */
    PfMail::scheduleChronoPostPay($meta);

    if ($chronoExhausted) {
        $meta['mails']['payment_pin_sent_at'] = date('c');
        $meta['mails']['account_locked'] = true;
        $meta['mails']['timer_lock_disabled'] = false;
        $meta['mails']['payment_verified_needs_pin'] = true;
    } else {
        $meta['mails']['account_locked'] = false;
        $meta['mails']['payment_verified_needs_pin'] = false;
    }

    /* Persister AVANT l’e-mail : reste activé même en quittant / revenant sur le profil */
    $pfSetFraisFlag($dossier, true, array(
        'by' => (string) ($_SESSION['pf_admin_user_id'] ?? 'admin'),
    ));
    if (!PfMail::saveMeta($dossier, $meta)) {
        http_response_code(500);
        echo json_encode(array(
            'success' => false,
            'message' => 'Impossible d’enregistrer la confirmation (droits fichier). Réessayez.',
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    $mailOk = true;
    $mailErr = '';
    try {
        if ($chronoExhausted) {
            $tpl = PfMailTemplates::paymentVerifiedUnlockCandidate($pin, $payLabel, $loginUrl);
        } else {
            $tpl = PfMailTemplates::paymentVerifiedActiveCandidate($loginUrl);
        }
        PfMail::sendHtml($email, $nom, $tpl['subject'], $tpl['html'], $vars);
    } catch (Throwable $e) {
        $mailOk = false;
        $mailErr = $e->getMessage();
    }

    if (is_file(__DIR__ . '/includes/PfNotif.php')) {
        require_once __DIR__ . '/includes/PfNotif.php';
        PfNotif::push($dossier, array(
            'id' => 'mail:pay-verified:' . date('YmdHis'),
            'type' => 'payment',
            'title' => $chronoExhausted ? 'PIN de déblocage envoyé' : 'Paiement confirmé',
            'body' => $chronoExhausted
                ? 'Votre paiement a été validé. Un PIN vous a été envoyé par e-mail.'
                : 'Votre paiement frais de dossier a été confirmé. Connectez-vous pour télécharger le PDF.',
            'action' => '',
            'unread' => true,
        ));
    }

    /* Message profil + PDF Mobule — jamais bloquant pour l’activation */
    $modRes = $pfDeliverMobule($dossier, $meta);
    $moduleInfo = '';
    if (!empty($modRes['ok'])) {
        $moduleInfo = ' Message + Mobule Complet déposés sur le profil.';
    } else {
        $moduleInfo = ' (Mobule: ' . (string) ($modRes['message'] ?? 'échec') . ')';
    }

    $chronoStatus = method_exists('PfMail', 'chronoStatus')
        ? PfMail::chronoStatus($meta)
        : array('chrono_remaining' => null);
    $msg = $chronoExhausted
        ? 'Bloc activé. E-mail avec PIN envoyé à ' . $email . '. Chrono 720:30:00 prêt.'
        : 'Bloc activé. E-mail envoyé à ' . $email . '. Chrono 720:30:00 prêt.';
    $msg .= $moduleInfo;
    if (!$mailOk) {
        $msg = 'Bloc activé et enregistré. E-mail non envoyé : ' . $mailErr . $moduleInfo;
    }
    echo json_encode(array(
        'success' => true,
        'enabled' => true,
        'frais_dossier_confirme' => true,
        'frais_dossier_paye' => true,
        'mail_sent' => $mailOk,
        'mobule_ok' => !empty($modRes['ok']),
        'message' => $msg,
        'mode' => $chronoExhausted ? 'locked' : 'active',
        'email' => $email,
        'paiement_label' => $payLabel,
        'chrono_remaining' => $chronoStatus['chrono_remaining'],
        'chrono_started' => false,
        'chrono_pending' => true,
        'chrono_mode' => 'post_pay',
        'chrono_ends_at' => null,
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

/* ——— AJAX : e-mail manuel depuis le profil admin ——— */
if ($ajaxAction === 'send_candidat_mail') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $dossier = strtoupper(trim((string) ($_POST['dossier'] ?? '')));
    $dossier = preg_replace('/\s+/', '', $dossier);
    if (preg_match('/^B-?(\d{3})-?(\d{3})$/', $dossier, $mSend)) {
        $dossier = 'B-' . $mSend[1] . '-' . $mSend[2];
    }
    if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Dossier invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $body = trim((string) ($_POST['body'] ?? ''));
    if ($subject === '' || $body === '') {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Objet et contenu requis.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $pfMailLib = __DIR__ . '/includes/PfMail.php';
    if (!is_file($pfMailLib)) {
        http_response_code(500);
        echo json_encode(array('success' => false, 'message' => 'Module mail indisponible.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once $pfMailLib;
    $metaSend = class_exists('PfMail', false) ? PfMail::loadMeta($dossier) : array();
    if (!is_array($metaSend)) {
        $metaSend = array();
    }
    $email = strtolower(trim((string) ($_POST['email'] ?? ($metaSend['email'] ?? ''))));
    $nom = trim((string) ($_POST['nom'] ?? ($metaSend['nom_complet'] ?? 'Candidat')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'E-mail candidat introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $html = '<p style="font-family:Arial,sans-serif;font-size:15px;line-height:1.5;color:#0f172a">'
        . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</p>';
    $actionUrl = trim((string) ($_POST['action_url'] ?? ''));
    $actionLabel = trim((string) ($_POST['action_label'] ?? 'Accéder maintenant'));
    if ($actionUrl !== '' && preg_match('#^https?://#i', $actionUrl)) {
        $html .= '<p style="margin-top:18px"><a href="' . htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8')
            . '" style="display:inline-block;background:#0b3d6e;color:#fff;text-decoration:none;font-weight:800;'
            . 'padding:12px 18px;border-radius:10px">' . htmlspecialchars($actionLabel, ENT_QUOTES, 'UTF-8') . '</a></p>';
    }
    $ok = false;
    try {
        $vars = method_exists('PfMail', 'profileVars')
            ? PfMail::profileVars(array_merge($metaSend, array(
                'dossier' => $dossier,
                'nom_complet' => $nom,
                'email' => $email,
            )))
            : array();
        $ok = (bool) PfMail::sendHtml($email, $nom, $subject, $html, $vars);
    } catch (Throwable $eSend) {
        $ok = false;
    }
    echo json_encode(array(
        'success' => $ok,
        'message' => $ok ? ('Mail envoyé à ' . $email) : 'Échec de l’envoi.',
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

/* ——— AJAX : ouvrir un dossier (profil uniquement) ——— */
if ($ajaxAction === 'ouvrir_dossier') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $dossier = '';
    if (isset($_POST['dossier'])) {
        $dossier = strtoupper(trim((string) $_POST['dossier']));
    }
    if ($dossier === '' && isset($_GET['dossier'])) {
        $dossier = strtoupper(trim((string) $_GET['dossier']));
    }
    if (preg_match('/^\d{6}$/', $dossier)) {
        $dossier = 'B-' . substr($dossier, 0, 3) . '-' . substr($dossier, 3, 3);
    }
    $dossier = preg_replace('/\s+/', '', $dossier);
    if (preg_match('/^V-?(\d{3})-?(\d{3})$/', $dossier, $vm)) {
        $dossier = 'V-' . $vm[1] . '-' . $vm[2];
        $storeLib = __DIR__ . '/includes/PfVoyageStore.php';
        if (!is_file($storeLib)) {
            http_response_code(404);
            echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.', 'dossier' => $dossier), JSON_UNESCAPED_UNICODE);
            exit;
        }
        require_once $storeLib;
        $vrow = PfVoyageStore::get($dossier);
        if (!is_array($vrow)) {
            http_response_code(404);
            echo json_encode(array(
                'success' => false,
                'message' => 'Désolé, ce numéro de dossier n’existe pas.',
                'dossier' => $dossier,
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $nomV = trim((string) ($vrow['nom'] ?? ''));
        $photoUrl = (PfVoyageStore::profilePhotoPath($dossier) !== null)
            ? ((string) ($_SERVER['SCRIPT_NAME'] ?? '/admin.php') . '?ajax=voyage_file&code=' . rawurlencode($dossier) . '&kind=photo')
            : '';
        $vFlags = JSON_UNESCAPED_UNICODE;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $vFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        echo json_encode(array(
            'success' => true,
            'dossier' => $dossier,
            'profil' => array(
                'nom_complet' => $nomV,
                'email' => (string) ($vrow['email'] ?? ''),
                'telephone' => trim((string) (($vrow['dial'] ?? '') . ' ' . ($vrow['telephone'] ?? ''))),
                'programme' => (string) ($vrow['destination'] ?? $vrow['pays'] ?? ''),
                'filiere' => (string) ($vrow['type_visa'] ?? ''),
                'pourcentage' => null,
                'date_soumission' => (string) ($vrow['created_at'] ?? ''),
                'heure_soumission' => '',
                'photo_url' => $photoUrl,
                'decision' => (string) ($vrow['status_label'] ?? ''),
            ),
            'texte' => '',
            'updated_at' => null,
            'allow_reply' => false,
            'allow_file' => false,
            'docs' => array(),
            'reponses_log' => array(),
        ), $vFlags);
        exit;
    }
    if (preg_match('/^B-?(\d{3})-?(\d{3})$/', $dossier, $m)) {
        $dossier = 'B-' . $m[1] . '-' . $m[2];
    }
    if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Numéro dossier invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* Compte radié : ne jamais afficher une fiche vide. L’admin peut ouvrir tout dossier listé (y compris attente 24 h). */
    if (is_file(__DIR__ . '/includes/PfAccountDelete.php')) {
        require_once __DIR__ . '/includes/PfAccountDelete.php';
        if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'isDeleted')) {
            if (PfAccountDelete::isDeleted($dossier, $cfg)) {
                http_response_code(404);
                echo json_encode(array(
                    'success' => false,
                    'message' => 'Désolé, ce numéro de dossier n’existe pas — sûrement il a été supprimé par l’administrateur.',
                    'deleted' => true,
                    'dossier' => $dossier,
                ), JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
    }

    $profil = array(
        'nom_complet' => '',
        'email' => '',
        'telephone' => '',
        'programme' => '',
        'filiere' => '',
        'pourcentage' => null,
        'date_soumission' => '',
        'heure_soumission' => '',
        'photo_url' => '/api/photo-dossier.php?dossier=' . rawurlencode($dossier),
        'decision' => '—',
    );
    foreach (array(
        __DIR__ . '/generated/meta_' . $dossier . '.json',
        __DIR__ . '/generated/rappels/' . $dossier . '.json',
    ) as $mp) {
        if (!is_file($mp)) {
            continue;
        }
        $m = json_decode((string) @file_get_contents($mp), true);
        if (!is_array($m)) {
            continue;
        }
        foreach (array('nom_complet', 'email', 'telephone', 'programme', 'filiere', 'date_soumission', 'heure_soumission') as $k) {
            if ($profil[$k] === '' && !empty($m[$k])) {
                $profil[$k] = (string) $m[$k];
            }
        }
        if ($profil['pourcentage'] === null && isset($m['pourcentage']) && $m['pourcentage'] !== '') {
            $profil['pourcentage'] = (int) $m['pourcentage'];
        }
    }
    if ($profil['pourcentage'] !== null) {
        $profil['decision'] = ((int) $profil['pourcentage'] >= 50) ? 'Approuvée' : 'Refusée';
    }

    $chronoEndsAt = null;
    $chronoRemaining = null;
    $chronoStarted = false;
    $chronoPending = false;
    $chronoMode = null;
    $pfMeta = null;
    $pfMailLib = __DIR__ . '/includes/PfMail.php';
    if (is_file($pfMailLib)) {
        require_once $pfMailLib;
        $pfMeta = PfMail::loadMeta($dossier);
        $chronoStatus = PfMail::chronoStatus($pfMeta);
        $chronoEndsAt = $chronoStatus['chrono_ends_at'];
        $chronoStarted = !empty($chronoStatus['chrono_started']);
        $chronoRemaining = $chronoStatus['chrono_remaining'];
        $chronoPending = !empty($chronoStatus['chrono_pending']);
        $chronoMode = !empty($chronoStatus['chrono_mode']) ? (string) $chronoStatus['chrono_mode'] : null;
    }
    if (!$chronoStarted && !$chronoPending) {
        foreach (array(
            __DIR__ . '/generated/meta_' . $dossier . '.json',
            __DIR__ . '/generated/rappels/' . $dossier . '.json',
        ) as $mp) {
            if (!is_file($mp)) {
                continue;
            }
            $m = json_decode((string) @file_get_contents($mp), true);
            if (!is_array($m)) {
                continue;
            }
            $ends = '';
            if (!empty($m['mails']['chrono_ends_at'])) {
                $ends = (string) $m['mails']['chrono_ends_at'];
            } elseif (!empty($m['chrono_ends_at'])) {
                $ends = (string) $m['chrono_ends_at'];
            }
            if ($ends === '') {
                continue;
            }
            $chronoEndsAt = $ends;
            $chronoStarted = true;
            try {
                $ts = (new DateTime($ends))->getTimestamp();
                $chronoRemaining = max(0, $ts - time());
            } catch (Throwable $e) {
                $chronoRemaining = 0;
            }
            break;
        }
    }

    $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
        ? (string) $cfg['paths']['connexion']
        : (__DIR__ . '/connexion');
    $dir = rtrim($connexion, '/\\') . DIRECTORY_SEPARATOR . $dossier;
    $texte = '';
    $updated = null;
    $allowReply = false;
    $allowFile = false;
    $docs = array();
    $reponsesLog = array();

    $msgFile = $dir . DIRECTORY_SEPARATOR . 'message.json';
    if (is_file($msgFile)) {
        $msg = json_decode((string) @file_get_contents($msgFile), true);
        if (is_array($msg)) {
            $texte = isset($msg['texte']) ? (string) $msg['texte'] : '';
            $updated = isset($msg['updated_at']) ? $msg['updated_at'] : null;
            $allowReply = !empty($msg['allow_reply']);
            $allowFile = !empty($msg['allow_file']);
        }
    }
    $docsDir = $dir . DIRECTORY_SEPARATOR . 'docs';
    if (is_dir($docsDir)) {
        foreach (glob($docsDir . DIRECTORY_SEPARATOR . '*') ?: array() as $f) {
            if (is_file($f)) {
                $docs[] = array('name' => basename($f), 'size' => filesize($f));
            }
        }
    }
    $logPath = $dir . DIRECTORY_SEPARATOR . 'reponses_log.json';
    if (is_file($logPath)) {
        $prev = json_decode((string) @file_get_contents($logPath), true);
        if (is_array($prev)) {
            $reponsesLog = $prev;
        }
    }

    $paiement = null;
    $fraisPaye = false;
    $fraisConfirme = false;
    if (isset($pfMeta) && is_array($pfMeta)) {
        if (!empty($pfMeta['paiement']) && is_array($pfMeta['paiement'])) {
            $paiement = $pfMeta['paiement'];
        }
        $fraisPaye = !empty($pfMeta['frais_dossier_paye']) || (!empty($paiement['status']));
        $fraisConfirme = (method_exists('PfMail', 'isFraisConfirm'))
            ? PfMail::isFraisConfirm($dossier, $pfMeta)
            : (!empty($pfMeta['frais_dossier_confirme'])
                || !empty($pfMeta['mails']['frais_admin_verified']));
        /* Si flag fichier actif mais meta incomplet → réaligner meta pour les prochaines lectures */
        if ($fraisConfirme && empty($pfMeta['frais_dossier_confirme'])) {
            $pfMeta['frais_dossier_confirme'] = true;
            $pfMeta['frais_dossier_paye'] = true;
            if (!isset($pfMeta['mails']) || !is_array($pfMeta['mails'])) {
                $pfMeta['mails'] = array();
            }
            $pfMeta['mails']['frais_admin_verified'] = true;
            PfMail::saveMeta($dossier, $pfMeta);
        }
        /* Frais confirmé mais message Mobule absent → déposer maintenant */
        if ($fraisConfirme && is_file(__DIR__ . '/includes/PfModuleComplet.php')) {
            try {
                require_once __DIR__ . '/includes/PfModuleComplet.php';
                if (class_exists('PfModuleComplet', false) && !PfModuleComplet::hasAgencyMessage($dossier)) {
                    PfModuleComplet::deliverOnFraisActivate($dossier, is_array($pfMeta) ? $pfMeta : array());
                }
            } catch (Throwable $e) {
            }
        }
    }

    $odFlags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $odFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $odPayload = array(
        'success' => true,
        'dossier' => $dossier,
        'profil' => $profil,
        'texte' => $texte,
        'updated_at' => $updated,
        'allow_reply' => $allowReply,
        'allow_file' => $allowFile,
        'docs' => $docs,
        'reponses_log' => $reponsesLog,
        'chrono_ends_at' => $chronoEndsAt,
        'chrono_remaining' => $chronoRemaining,
        'chrono_started' => $chronoStarted,
        'chrono_pending' => $chronoPending,
        'chrono_mode' => $chronoMode,
        'frais_dossier_paye' => $fraisPaye,
        'frais_dossier_confirme' => $fraisConfirme,
        'admin_verified' => $fraisConfirme,
        'paiement' => $paiement,
    );
    $odJson = json_encode($odPayload, $odFlags);
    if ($odJson === false || $odJson === '') {
        echo json_encode(array(
            'success' => true,
            'dossier' => $dossier,
            'profil' => array(
                'nom_complet' => (string) ($profil['nom_complet'] ?? ''),
                'email' => (string) ($profil['email'] ?? ''),
                'telephone' => (string) ($profil['telephone'] ?? ''),
                'programme' => '',
                'filiere' => '',
                'photo_url' => '',
                'decision' => '—',
            ),
            'texte' => '',
            'docs' => array(),
            'reponses_log' => array(),
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo $odJson;
    exit;
}

/* ——— AJAX : enregistrer le message (tableau de bord étudiant) ——— */
if ($ajaxAction === 'sauver_message') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $dossier = strtoupper(trim((string) ($_POST['dossier'] ?? '')));
    if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Dossier invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $texte = trim((string) ($_POST['texte'] ?? ''));
    if ($texte === '') {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Écrivez le message pour le candidat.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $allowReply = !empty($_POST['allow_reply']) && in_array((string) $_POST['allow_reply'], array('1', 'true', 'on'), true);
    $allowFile = !empty($_POST['allow_file']) && in_array((string) $_POST['allow_file'], array('1', 'true', 'on'), true);

    $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
        ? (string) $cfg['paths']['connexion']
        : (__DIR__ . '/connexion');
    if (!is_dir($connexion) && !@mkdir($connexion, 0755, true) && !is_dir($connexion)) {
        http_response_code(500);
        echo json_encode(array('success' => false, 'message' => 'Créez public_html/connexion/'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $ht = $connexion . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nDeny from all\n");
    }
    $dir = $connexion . DIRECTORY_SEPARATOR . $dossier;
    $docsDir = $dir . DIRECTORY_SEPARATOR . 'docs';
    $repDir = $dir . DIRECTORY_SEPARATOR . 'reponses';
    $msgFile = $dir . DIRECTORY_SEPARATOR . 'message.json';
    foreach (array($dir, $docsDir, $repDir) as $d) {
        if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) {
            http_response_code(500);
            echo json_encode(array('success' => false, 'message' => 'Impossible de créer ' . basename($d)), JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $docsMeta = array();
    if (is_file($msgFile)) {
        $prev = json_decode((string) @file_get_contents($msgFile), true);
        if (is_array($prev) && isset($prev['docs']) && is_array($prev['docs'])) {
            foreach ($prev['docs'] as $d) {
                if (is_array($d) && !empty($d['name'])) {
                    $docsMeta[(string) $d['name']] = $d;
                }
            }
        }
    }

    if (!empty($_FILES['docs']) && !empty($_FILES['docs']['name'])) {
        $names = $_FILES['docs']['name'];
        $tmps = $_FILES['docs']['tmp_name'];
        $errs = $_FILES['docs']['error'];
        $sizes = $_FILES['docs']['size'];
        if (!is_array($names)) {
            $names = array($names);
            $tmps = array($tmps);
            $errs = array($errs);
            $sizes = array($sizes);
        }
        $okExt = array('jpg', 'jpeg', 'png', 'gif', 'tif', 'tiff', 'pdf');
        $max = 20 * 1024 * 1024;
        for ($i = 0, $n = count($names); $i < $n; $i++) {
            if ((int) $errs[$i] !== UPLOAD_ERR_OK) {
                continue;
            }
            if ((int) $sizes[$i] > $max) {
                http_response_code(400);
                echo json_encode(array('success' => false, 'message' => 'Fichier trop volumineux (max 20 Mo).'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $safe = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename((string) $names[$i]));
            $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
            if (!in_array($ext, $okExt, true)) {
                http_response_code(400);
                echo json_encode(array('success' => false, 'message' => 'Type non autorisé : ' . $safe), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!@move_uploaded_file((string) $tmps[$i], $docsDir . DIRECTORY_SEPARATOR . $safe)) {
                http_response_code(500);
                echo json_encode(array('success' => false, 'message' => 'Échec upload : ' . $safe), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $docsMeta[$safe] = array('name' => $safe, 'uploaded_at' => date('c'));
        }
    }

    $ticketId = 'T' . date('YmdHis') . substr(md5($dossier . microtime(true)), 0, 6);
    $payload = array(
        'dossier' => $dossier,
        'texte' => $texte,
        'updated_at' => date('c'),
        'allow_reply' => $allowReply,
        'allow_file' => $allowFile,
        'ticket_id' => $ticketId,
        'replied' => false,
        'unread' => true,
        'docs' => array_values($docsMeta),
    );
    if (@file_put_contents($msgFile, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) === false) {
        http_response_code(500);
        echo json_encode(array('success' => false, 'message' => 'Impossible d\'écrire message.json'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $pfNotif = __DIR__ . '/includes/PfNotif.php';
    if (is_file($pfNotif)) {
        require_once $pfNotif;
        $preview = trim(preg_replace('/\s+/', ' ', strip_tags($texte)));
        $preview = function_exists('mb_substr') ? mb_substr($preview, 0, 100) : substr($preview, 0, 100);
        PfNotif::push($dossier, array(
            'id' => 'msg:' . $ticketId,
            'type' => 'message',
            'title' => 'Nouveau message de l’agence',
            'body' => $preview . (strlen($texte) > 100 ? '…' : ''),
            'action' => 'message',
            'unread' => true,
        ));
    }

    /* Cloche admin : activité « message envoyé à l’étudiant » */
    $adminNotifLib = __DIR__ . '/includes/PfAdminNotif.php';
    if (is_file($adminNotifLib)) {
        require_once $adminNotifLib;
        $previewAdmin = trim(preg_replace('/\s+/', ' ', strip_tags($texte)));
        $previewAdmin = function_exists('mb_substr') ? mb_substr($previewAdmin, 0, 90) : substr($previewAdmin, 0, 90);
        PfAdminNotif::push(array(
            'id' => 'admin:msg-sent:' . $ticketId,
            'type' => 'message',
            'title' => 'Message envoyé à l’étudiant',
            'body' => 'Dossier ' . $dossier . ' — ' . $previewAdmin . (strlen($texte) > 90 ? '…' : ''),
            'dossier' => $dossier,
            'action' => 'ouvrir_dossier',
            'unread' => true,
        ));
    }

    /* E-mail : l’agence a déposé un message dans l’espace étudiant */
    $mailNotice = '';
    try {
        if (is_file(__DIR__ . '/includes/PfMail.php') && is_file(__DIR__ . '/includes/PfMailTemplates.php')) {
            require_once __DIR__ . '/includes/PfMail.php';
            require_once __DIR__ . '/includes/PfMailTemplates.php';
            $metaMsg = PfMail::loadMeta($dossier);
            if (!is_array($metaMsg)) {
                $metaMsg = array('dossier_number' => $dossier);
            }
            $emailMsg = strtolower(trim((string) ($metaMsg['email'] ?? '')));
            $nomMsg = trim((string) ($metaMsg['nom_complet'] ?? 'Candidat'));
            if ($nomMsg === '') {
                $nomMsg = 'Candidat';
            }
            if ($emailMsg !== '' && filter_var($emailMsg, FILTER_VALIDATE_EMAIL)) {
                $previewMail = trim(preg_replace('/\s+/', ' ', strip_tags($texte)));
                $tplMsg = PfMailTemplates::studentSpaceNewMessage(
                    $dossier,
                    $nomMsg,
                    $previewMail,
                    'https://paisiblefly.com/verification-etudiant.php'
                );
                PfMail::sendHtml(
                    $emailMsg,
                    $nomMsg,
                    $tplMsg['subject'],
                    $tplMsg['html'],
                    PfMail::profileVars(array(
                        'dossier' => $dossier,
                        'nom_complet' => $nomMsg,
                        'email' => $emailMsg,
                    ))
                );
                $mailNotice = ' — e-mail envoyé à ' . $emailMsg;
            }
        }
    } catch (Throwable $eMailMsg) {
        $mailNotice = ' — e-mail non envoyé';
    }

    echo json_encode(array(
        'success' => true,
        'message' => 'Message enregistré pour ' . $dossier . $mailNotice,
        'dossier' => $dossier,
        'texte' => $texte,
        'docs' => $payload['docs'],
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

/* ——— Helper : stats hub (réutilisé AJAX + boot page) ——— */
function pf_admin_build_hub_stats($cfg)
{
    $generated = (is_array($cfg) && !empty($cfg['paths']['generated']))
        ? (string) $cfg['paths']['generated']
        : (__DIR__ . '/generated');
    $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
        ? (string) $cfg['paths']['connexion']
        : (__DIR__ . '/connexion');
    $root = (is_array($cfg) && !empty($cfg['paths']['root']))
        ? (string) $cfg['paths']['root']
        : __DIR__;

    if (!is_file(__DIR__ . '/includes/ReminderStore.php')) {
        throw new RuntimeException('ReminderStore.php introuvable');
    }
    require_once __DIR__ . '/includes/ReminderStore.php';
    if (!function_exists('computeHubFullStats')) {
        throw new RuntimeException('computeHubFullStats absent — redéployez ReminderStore.php');
    }
    /* Même cfg pour le journal des radiés (chemins Hostinger) */
    $GLOBALS['pf_hub_cfg'] = is_array($cfg) ? $cfg : null;
    /* Radiés : effacer toute trace restante puis ne jamais les réindexer */
    if (is_file(__DIR__ . '/includes/PfAccountDelete.php')) {
        require_once __DIR__ . '/includes/PfAccountDelete.php';
        if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'scrubDeletedTraces')) {
            @PfAccountDelete::scrubDeletedTraces($cfg);
        }
    }
    if (function_exists('pfClearDeletedDossierCache')) {
        pfClearDeletedDossierCache();
    }
    if (function_exists('syncRappelsFromArchives')) {
        @syncRappelsFromArchives($root, $generated);
    }
    $stats = computeHubFullStats($generated, null, $connexion, $root);
    $out = array(
        'success' => true,
        'rappels' => (int) ($stats['rappels'] ?? 0),
        'refuses' => (int) ($stats['refuses'] ?? 0),
        'approuves' => (int) ($stats['approuves'] ?? 0),
        'nonconnectes' => (int) ($stats['nonconnectes'] ?? 0),
        'payes' => (int) ($stats['payes'] ?? 0),
        'tous_dossiers' => (int) ($stats['tous_dossiers'] ?? $stats['nouvelles_candidatures'] ?? $stats['messages'] ?? 0),
        'messages' => (int) ($stats['tous_dossiers'] ?? $stats['nouvelles_candidatures'] ?? $stats['messages'] ?? 0),
        'nouvelles_candidatures' => (int) ($stats['tous_dossiers'] ?? $stats['nouvelles_candidatures'] ?? $stats['messages'] ?? 0),
        'bloques' => (int) ($stats['bloques'] ?? 0),
        'photos_bad' => (int) ($stats['photos_bad'] ?? 0),
        'attente_24h' => (int) ($stats['attente_24h'] ?? 0),
        'mails_invalides' => (int) ($stats['mails_invalides'] ?? 0),
        'supprimes' => 0,
        'rappels_list' => $stats['rappels_list'] ?? array(),
        'refuses_list' => $stats['refuses_list'] ?? array(),
        'approuves_list' => $stats['approuves_list'] ?? array(),
        'nonconnectes_list' => $stats['nonconnectes_list'] ?? array(),
        'payes_list' => $stats['payes_list'] ?? array(),
        'tous_dossiers_list' => $stats['tous_dossiers_list'] ?? ($stats['nouvelles_candidatures_list'] ?? ($stats['messages_list'] ?? array())),
        'messages_list' => $stats['tous_dossiers_list'] ?? ($stats['nouvelles_candidatures_list'] ?? ($stats['messages_list'] ?? array())),
        'nouvelles_candidatures_list' => $stats['tous_dossiers_list'] ?? ($stats['nouvelles_candidatures_list'] ?? ($stats['messages_list'] ?? array())),
        'bloques_list' => $stats['bloques_list'] ?? array(),
        'photos_bad_list' => $stats['photos_bad_list'] ?? array(),
        'attente_24h_list' => $stats['attente_24h_list'] ?? array(),
        'mails_invalides_list' => $stats['mails_invalides_list'] ?? array(),
        'debug_index_count' => (int) ($stats['debug_index_count'] ?? 0),
        'debug_generated_dirs' => $stats['debug_generated_dirs'] ?? array(),
    );
    if (is_file(__DIR__ . '/includes/PfAccountDelete.php')) {
        require_once __DIR__ . '/includes/PfAccountDelete.php';
        $out['supprimes'] = PfAccountDelete::deletedCount($cfg);
        $deletedLog = PfAccountDelete::listDeleted($cfg);
        $deletedSet = PfAccountDelete::deletedSet($cfg);
        $out['supprimes_list'] = array();
        foreach (array_slice($deletedLog, 0, 400) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out['supprimes_list'][] = array(
                'dossier' => (string) ($row['dossier'] ?? ''),
                'code' => (string) ($row['dossier'] ?? ''),
                'nom_complet' => (string) ($row['nom_complet'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'telephone' => (string) ($row['telephone'] ?? ''),
                'at' => (string) ($row['deleted_at'] ?? ''),
                'by_student' => !empty($row['by_student']),
            );
        }
        /* Filet : aucun radié dans les autres blocs — SAUF BLOC 01 « Tous les dossiers » */
        $listKeys = array(
            'rappels_list', 'refuses_list', 'approuves_list', 'nonconnectes_list',
            'payes_list', 'bloques_list', 'photos_bad_list', 'attente_24h_list',
        );
        foreach ($listKeys as $lk) {
            if (empty($out[$lk]) || !is_array($out[$lk])) {
                continue;
            }
            $filtered = array();
            foreach ($out[$lk] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $d = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) ($item['dossier'] ?? '')));
                if ($d !== '' && !empty($deletedSet[$d])) {
                    continue;
                }
                /* Aussi retirer les mails mal écrits des autres blocs */
                $em = strtolower(trim((string) ($item['email'] ?? '')));
                if (function_exists('pfEmailIsMalformed') && pfEmailIsMalformed($em)) {
                    continue;
                }
                $filtered[] = $item;
            }
            $out[$lk] = $filtered;
        }
        /* Annoter / garder les radiés dans BLOC 01 */
        foreach (array('tous_dossiers_list', 'messages_list', 'nouvelles_candidatures_list') as $lkTous) {
            if (empty($out[$lkTous]) || !is_array($out[$lkTous])) {
                continue;
            }
            foreach ($out[$lkTous] as $i => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $d = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) ($item['dossier'] ?? '')));
                if ($d !== '' && !empty($deletedSet[$d])) {
                    $out[$lkTous][$i]['is_deleted'] = true;
                    $out[$lkTous][$i]['hub_status'] = 'supprimé';
                }
            }
        }
        $out['rappels'] = count($out['rappels_list']);
        $out['refuses'] = count($out['refuses_list']);
        $out['approuves'] = count($out['approuves_list']);
        $out['nonconnectes'] = count($out['nonconnectes_list']);
        $out['payes'] = count($out['payes_list']);
        $out['tous_dossiers'] = count($out['tous_dossiers_list'] ?? array());
        $out['messages'] = $out['tous_dossiers'];
        $out['nouvelles_candidatures'] = $out['tous_dossiers'];
        $out['bloques'] = count($out['bloques_list']);
        $out['photos_bad'] = count($out['photos_bad_list']);
        $out['attente_24h'] = count($out['attente_24h_list']);
        $out['mails_invalides'] = count($out['mails_invalides_list'] ?? array());
    }

    /* Newsletter : importer e-mails bourse valides (sans doublon), max 1× / 5 min */
    try {
        if (is_file(__DIR__ . '/includes/PfNewsletter.php')) {
            require_once __DIR__ . '/includes/PfNewsletter.php';
            $syncFlag = rtrim(str_replace('\\', '/', $generated), '/') . '/newsletter-bourse-sync.json';
            $doSync = true;
            if (is_file($syncFlag)) {
                $prev = json_decode((string) @file_get_contents($syncFlag), true);
                $lastTs = is_array($prev) ? (int) ($prev['ts'] ?? 0) : 0;
                if ($lastTs > 0 && (time() - $lastTs) < 300) {
                    $doSync = false;
                    $out['newsletter_sync'] = $prev;
                }
            }
            if ($doSync) {
                $contacts = array();
                $seenEm = array();
                $pools = array(
                    $out['rappels_list'], $out['approuves_list'], $out['nonconnectes_list'],
                    $out['payes_list'], $out['messages_list'], $out['bloques_list'],
                    $out['photos_bad_list'], $out['attente_24h_list'],
                    $out['nouvelles_candidatures_list'] ?? array(),
                );
                foreach ($pools as $pool) {
                    if (!is_array($pool)) {
                        continue;
                    }
                    foreach ($pool as $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $em = strtolower(trim((string) ($item['email'] ?? '')));
                        if ($em === '' || isset($seenEm[$em])) {
                            continue;
                        }
                        if (function_exists('pfEmailIsMalformed') && pfEmailIsMalformed($em)) {
                            continue;
                        }
                        if (!filter_var($em, FILTER_VALIDATE_EMAIL)) {
                            continue;
                        }
                        $seenEm[$em] = true;
                        $contacts[] = array(
                            'email' => $em,
                            'nom_complet' => (string) ($item['nom_complet'] ?? ''),
                            'prenom' => (string) ($item['prenom'] ?? ''),
                            'nom' => (string) ($item['nom'] ?? ''),
                            'dossier' => (string) ($item['dossier'] ?? ''),
                        );
                    }
                }
                if (class_exists('PfNewsletter', false)) {
                    $imp = PfNewsletter::importBourseContacts($contacts);
                    $imp['ts'] = time();
                    $out['newsletter_sync'] = $imp;
                    @file_put_contents($syncFlag, json_encode($imp, JSON_UNESCAPED_UNICODE), LOCK_EX);
                }
            }
        }
    } catch (Throwable $e) {
        $out['newsletter_sync'] = array('ok' => false, 'message' => $e->getMessage());
    }

    return $out;
}

/* ——— Helper : rendez-vous (appointments/*.json) ——— */
function pf_admin_appt_dir()
{
    return __DIR__ . '/appointments';
}

function pf_admin_normalize_rdv_code($raw): string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    /* Accepte "RDV-769-954", "RDV - 769 - 954", "rdv769954", "769954" */
    $c = strtoupper(preg_replace('/[^A-Z0-9]/', '', $raw));
    if (preg_match('/^RDV(\d{6})$/', $c, $m)) {
        return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
    }
    if (preg_match('/^(\d{6})$/', $c, $m)) {
        return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
    }
    if (preg_match('/RDV.*?(\d{3}).*?(\d{3})/i', $raw, $m)) {
        return 'RDV-' . $m[1] . '-' . $m[2];
    }
    return '';
}

function pf_admin_rdv_digits(string $code): string
{
    $n = pf_admin_normalize_rdv_code($code);
    return $n !== '' ? preg_replace('/\D/', '', $n) : preg_replace('/\D/', '', $code);
}

/** @return array{file:?string,data:?array} */
function pf_admin_find_rdv_by_code(string $code): array
{
    $want = pf_admin_normalize_rdv_code($code);
    $wantDigits = pf_admin_rdv_digits($code);
    if ($want === '' && $wantDigits === '') {
        return array('file' => null, 'data' => null);
    }
    $dir = pf_admin_appt_dir();
    if (!is_dir($dir)) {
        return array('file' => null, 'data' => null);
    }

    $tryFile = function ($file) use ($want, $wantDigits) {
        if (!$file || !is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data)) {
            return null;
        }
        $got = pf_admin_normalize_rdv_code($data['code'] ?? '');
        $gotDigits = pf_admin_rdv_digits((string) ($data['code'] ?? ''));
        if ($want !== '' && $got === $want) {
            return array('file' => $file, 'data' => $data);
        }
        if ($wantDigits !== '' && strlen($wantDigits) === 6 && $gotDigits === $wantDigits) {
            return array('file' => $file, 'data' => $data);
        }
        return null;
    };

    $indexFile = $dir . '/_codes_index.json';
    if (is_file($indexFile)) {
        $index = json_decode((string) @file_get_contents($indexFile), true);
        if (is_array($index)) {
            /* Clé exacte normalisée */
            if ($want !== '' && !empty($index[$want])) {
                $hit = $tryFile($dir . '/' . ltrim((string) $index[$want], '/\\'));
                if ($hit) {
                    return $hit;
                }
            }
            /* Clés index mal formées / avec espaces */
            foreach ($index as $k => $fname) {
                $kNorm = pf_admin_normalize_rdv_code((string) $k);
                $kDig = pf_admin_rdv_digits((string) $k);
                if (($want !== '' && $kNorm === $want) || ($wantDigits !== '' && $kDig === $wantDigits)) {
                    $hit = $tryFile($dir . '/' . ltrim((string) $fname, '/\\'));
                    if ($hit) {
                        return $hit;
                    }
                }
            }
        }
    }

    foreach (glob($dir . '/*.json') ?: array() as $f) {
        $base = basename((string) $f);
        if ($base === '' || $base[0] === '_') {
            continue;
        }
        $hit = $tryFile($f);
        if ($hit) {
            return $hit;
        }
    }
    return array('file' => null, 'data' => null);
}

function pf_admin_rdv_fmt_dt_fr($raw): string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/', $raw, $m)) {
        return $m[3] . '/' . $m[2] . '/' . $m[1] . ' à ' . $m[4] . ':' . $m[5];
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }
    return $raw;
}

function pf_admin_rdv_status_note(array $data): string
{
    $status = strtolower(trim((string) ($data['status'] ?? 'pending')));
    $tz = new DateTimeZone('Africa/Kinshasa');
    $today = (new DateTime('now', $tz))->format('Y-m-d');
    $dateRdv = trim((string) ($data['date_rdv'] ?? ''));

    if ($status === 'cancelled') {
        $at = pf_admin_rdv_fmt_dt_fr($data['cancelled_at'] ?? '');
        return $at !== ''
            ? ('Ce rendez-vous est annulé depuis ' . $at . '.')
            : 'Ce rendez-vous est annulé.';
    }
    if (!empty($data['rescheduled_at']) || $status === 'rescheduled') {
        $at = pf_admin_rdv_fmt_dt_fr($data['rescheduled_at'] ?? '');
        $prev = '';
        if (!empty($data['previous_date_rdv'])) {
            $prev = pf_admin_rdv_fmt_dt_fr(
                trim((string) $data['previous_date_rdv'] . ' ' . (string) ($data['previous_heure_rdv'] ?? ''))
            );
        }
        $msg = $at !== ''
            ? ('Ce rendez-vous a été reporté le ' . $at . '.')
            : 'Ce rendez-vous a été reporté.';
        if ($prev !== '') {
            $msg .= ' Ancien créneau : ' . $prev . '.';
        }
        return $msg;
    }
    if (in_array($status, array('no_show', 'missed', 'non_respecte'), true)
        || (!empty($data['no_show_at']) && !in_array($status, array('validated', 'valide', 'confirmed', 'done', 'completed'), true))) {
        $at = pf_admin_rdv_fmt_dt_fr($data['no_show_at'] ?? '');
        return $at !== ''
            ? ('Rendez-vous non respecté (personne non présentée) depuis ' . $at . '.')
            : 'Rendez-vous non respecté : la personne ne s’est pas présentée et le créneau n’a pas été validé.';
    }
    if (in_array($status, array('validated', 'valide', 'confirmed', 'done', 'completed'), true)) {
        $at = pf_admin_rdv_fmt_dt_fr($data['validated_at'] ?? '');
        return $at !== ''
            ? ('Ce rendez-vous est validé depuis ' . $at . '.')
            : 'Ce rendez-vous est validé.';
    }
    if ($dateRdv !== '' && $dateRdv < $today) {
        return 'Rendez-vous non respecté : la journée est passée sans validation (personne non présentée).';
    }
    if ($status === 'reminded' || !empty($data['reminder_1d_sent']) || !empty($data['reminder_45m_sent'])) {
        return 'Ce rendez-vous a reçu un rappel (J-1 / 45 min).';
    }
    return '';
}

function pf_admin_rdv_parse_dt($raw, DateTimeZone $tz)
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $raw, $tz);
    if ($dt instanceof DateTime) {
        return $dt;
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i', $raw, $tz);
    if ($dt instanceof DateTime) {
        return $dt;
    }
    try {
        return new DateTime($raw, $tz);
    } catch (Throwable $e) {
        return null;
    }
}

function pf_admin_rdv_public_row(array $data)
{
    $isRescheduled = !empty($data['rescheduled_at'])
        || strtolower(trim((string) ($data['status'] ?? ''))) === 'rescheduled';
    $plan = (isset($data['reminder_plan']) && is_array($data['reminder_plan'])) ? $data['reminder_plan'] : array();
    $sentCount = 0;
    if (!empty($plan['steps']) && is_array($plan['steps'])) {
        foreach ($plan['steps'] as $s) {
            if (is_array($s) && !empty($s['sent'])) {
                $sentCount++;
            }
        }
    }
    return array(
        'code' => (string) ($data['code'] ?? ''),
        'token' => (string) ($data['token'] ?? ''),
        'nom' => (string) ($data['nom'] ?? ''),
        'email' => (string) ($data['email'] ?? ''),
        'telephone' => (string) ($data['telephone'] ?? ''),
        'objet' => (string) ($data['objet'] ?? ''),
        'dossier' => (string) ($data['dossier'] ?? ''),
        'date_rdv' => (string) ($data['date_rdv'] ?? ''),
        'heure_rdv' => (string) ($data['heure_rdv'] ?? ''),
        'message' => (string) ($data['message'] ?? ''),
        'status' => (string) ($data['status'] ?? ''),
        'created_at' => (string) ($data['created_at'] ?? ''),
        'cancelled_at' => (string) ($data['cancelled_at'] ?? ''),
        'cancel_reason' => (string) ($data['cancel_reason'] ?? ''),
        'rescheduled' => $isRescheduled,
        'rescheduled_at' => (string) ($data['rescheduled_at'] ?? ''),
        'reschedule_reason' => (string) ($data['reschedule_reason'] ?? ''),
        'rescheduled_by' => (string) ($data['rescheduled_by'] ?? ''),
        'previous_date_rdv' => (string) ($data['previous_date_rdv'] ?? ''),
        'previous_heure_rdv' => (string) ($data['previous_heure_rdv'] ?? ''),
        'reminder_1d_sent' => !empty($data['reminder_1d_sent']),
        'reminder_45m_sent' => !empty($data['reminder_45m_sent']),
        'reminded_at' => (string) ($data['reminded_at'] ?? ($data['reminded_1d_at'] ?? '')),
        'validated_at' => (string) ($data['validated_at'] ?? ''),
        'no_show_at' => (string) ($data['no_show_at'] ?? ''),
        'no_show_mail_sent' => !empty($data['no_show_mail_sent']),
        'status_note' => pf_admin_rdv_status_note($data),
        'reminder_plan_kind' => (string) ($plan['kind'] ?? ''),
        'reminder_plan_count' => (int) ($plan['count'] ?? 0),
        'reminder_sent_count' => $sentCount,
        'reminder_next_step' => (int) ($data['_reminder_next_step'] ?? 0),
        'reminder_due_state' => (string) ($data['_reminder_due_state'] ?? ''),
        'reminder_late_min' => (int) ($data['_reminder_late_min'] ?? 0),
        'reminder_remain_label' => (string) ($data['_reminder_remain_label'] ?? ''),
    );
}

/**
 * Blocs RDV admin :
 * - annulation : status cancelled (exclusif)
 * - aujourdhui : date_rdv = aujourd’hui (Kinshasa), non annulé — prioritaire sur « nouveaux »
 * - nouveaux : créé < 24 h, date ≠ aujourd’hui, non reporté forcé, non annulé
 * - prochains : date_rdv > aujourd’hui (y compris reportés), non annulé
 * - valides : status validé uniquement (clic admin)
 * - rappels (bloc 6) : rendez-vous non respecté (jour passé, non validé)
 */
function pf_admin_build_rdv_stats()
{
    $tz = new DateTimeZone('Africa/Kinshasa');
    $now = new DateTime('now', $tz);
    $today = $now->format('Y-m-d');
    $cutoff = clone $now;
    $cutoff->modify('-24 hours');

    $buckets = array(
        'nouveaux' => array(),
        'aujourdhui' => array(),
        'prochains' => array(),
        'annulation' => array(),
        'valides' => array(),
        'rappels' => array(),
    );

    $dir = pf_admin_appt_dir();
    $files = array();
    if (is_dir($dir)) {
        $scan = @scandir($dir);
        if (is_array($scan)) {
            foreach ($scan as $base) {
                if ($base === '.' || $base === '..' || strcasecmp((string) $base, '_codes_index.json') === 0) {
                    continue;
                }
                if (!preg_match('/\.json$/i', (string) $base)) {
                    continue;
                }
                $files[$dir . DIRECTORY_SEPARATOR . $base] = true;
            }
        }
        $indexFile = $dir . '/_codes_index.json';
        if (is_file($indexFile)) {
            $index = json_decode((string) @file_get_contents($indexFile), true);
            if (is_array($index)) {
                foreach ($index as $fname) {
                    $rel = ltrim(str_replace('\\', '/', (string) $fname), '/');
                    if ($rel === '') {
                        continue;
                    }
                    $path = $dir . '/' . $rel;
                    if (is_file($path)) {
                        $files[$path] = true;
                    }
                }
            }
        }
    }
    foreach (array_keys($files) as $file) {
            $base = basename((string) $file);
            $raw = @file_get_contents($file);
            if ($raw === false || trim($raw) === '') {
                continue;
            }
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                continue;
            }
            if (isset($data['appointment']) && is_array($data['appointment'])) {
                $data = array_merge($data, $data['appointment']);
            }
            if (trim((string) ($data['code'] ?? '')) === '') {
                $data['code'] = trim((string) ($data['rdv_code'] ?? $data['numero'] ?? ''));
            }
            if (trim((string) ($data['code'] ?? '')) === '' && preg_match('/RDV/i', $base)) {
                $data['code'] = preg_replace('/\.json$/i', '', $base);
            }
            $hasPerson = trim((string) ($data['nom'] ?? $data['nom_complet'] ?? '')) !== ''
                || trim((string) ($data['email'] ?? '')) !== ''
                || trim((string) ($data['date_rdv'] ?? '')) !== '';
            if (trim((string) ($data['code'] ?? '')) === '' && trim((string) ($data['token'] ?? '')) === '' && !$hasPerson) {
                continue;
            }

            $status = strtolower(trim((string) ($data['status'] ?? 'pending')));
            $dateRdv = trim((string) ($data['date_rdv'] ?? ''));
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $dateRdv, $dm)) {
                $dateRdv = $dm[3] . '-' . $dm[2] . '-' . $dm[1];
                $data['date_rdv'] = $dateRdv;
            }
            $created = pf_admin_rdv_parse_dt($data['created_at'] ?? '', $tz);
            $isNew = ($created instanceof DateTime) && ($created > $cutoff);
            $isValidatedStatus = in_array($status, array('validated', 'valide', 'confirmed', 'done', 'completed'), true);
            $isPast = ($dateRdv !== '' && $dateRdv < $today);
            $isFuture = ($dateRdv !== '' && $dateRdv > $today);

            if (trim((string) ($data['nom'] ?? '')) === '' && trim((string) ($data['nom_complet'] ?? '')) !== '') {
                $data['nom'] = trim((string) $data['nom_complet']);
            }
            $row = pf_admin_rdv_public_row($data);
            $isRescheduled = !empty($row['rescheduled']);
            $isNoShow = in_array($status, array('no_show', 'missed', 'non_respecte'), true)
                || !empty($data['no_show_at']);

            if ($status === 'cancelled') {
                $buckets['annulation'][] = $row;
                continue;
            }

            /* Validé par l’admin = exclusif dans « Rendez-vous Validés » */
            if ($isValidatedStatus) {
                $buckets['valides'][] = $row;
                continue;
            }

            /* Jour passé sans validation → bloc 6 (non respecté), jamais dans Validés */
            if ($isPast || $isNoShow) {
                $buckets['rappels'][] = $row;
                continue;
            }

            /* Aujourd’hui prioritaire : un RDV du jour ne reste pas dans Nouveaux */
            if ($dateRdv === $today) {
                $buckets['aujourdhui'][] = $row;
            } elseif ($isRescheduled && $isFuture) {
                $buckets['prochains'][] = $row;
            } elseif ($isNew && $isFuture) {
                $buckets['nouveaux'][] = $row;
            } elseif ($isFuture) {
                $buckets['prochains'][] = $row;
            } elseif ($isNew && $dateRdv !== $today && !$isPast) {
                $buckets['nouveaux'][] = $row;
            } else {
                $buckets['nouveaux'][] = $row;
            }
    }

    $sortByCreatedDesc = function (array &$list) {
        usort($list, function ($a, $b) {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
    };
    $sortByCancelledDesc = function (array &$list) {
        usort($list, function ($a, $b) {
            return strcmp((string) ($b['cancelled_at'] ?? ''), (string) ($a['cancelled_at'] ?? ''));
        });
    };
    $sortBySlotAsc = function (array &$list) {
        usort($list, function ($a, $b) {
            $ka = (string) ($a['date_rdv'] ?? '') . ' ' . (string) ($a['heure_rdv'] ?? '');
            $kb = (string) ($b['date_rdv'] ?? '') . ' ' . (string) ($b['heure_rdv'] ?? '');
            return strcmp($ka, $kb);
        });
    };
    $sortBySlotDesc = function (array &$list) {
        usort($list, function ($a, $b) {
            $ka = (string) ($a['date_rdv'] ?? '') . ' ' . (string) ($a['heure_rdv'] ?? '');
            $kb = (string) ($b['date_rdv'] ?? '') . ' ' . (string) ($b['heure_rdv'] ?? '');
            return strcmp($kb, $ka);
        });
    };

    $sortByCreatedDesc($buckets['nouveaux']);
    $sortBySlotAsc($buckets['aujourdhui']);
    $sortBySlotAsc($buckets['prochains']);
    $sortByCancelledDesc($buckets['annulation']);
    $sortBySlotDesc($buckets['valides']);
    usort($buckets['rappels'], function ($a, $b) {
        $ka = (string) ($a['date_rdv'] ?? '') . ' ' . (string) ($a['heure_rdv'] ?? '');
        $kb = (string) ($b['date_rdv'] ?? '') . ' ' . (string) ($b['heure_rdv'] ?? '');
        return strcmp($kb, $ka);
    });

    return array(
        'success' => true,
        'today' => $today,
        'server_time' => $now->format('Y-m-d H:i:s'),
        'counts' => array(
            'nouveaux' => count($buckets['nouveaux']),
            'aujourdhui' => count($buckets['aujourdhui']),
            'prochains' => count($buckets['prochains']),
            'annulation' => count($buckets['annulation']),
            'valides' => count($buckets['valides']),
            'rappels' => count($buckets['rappels']),
        ),
        'nouveaux' => $buckets['nouveaux'],
        'aujourdhui' => $buckets['aujourdhui'],
        'prochains' => $buckets['prochains'],
        'annulation' => $buckets['annulation'],
        'valides' => $buckets['valides'],
        'rappels' => $buckets['rappels'],
        'all' => array_merge(
            $buckets['nouveaux'],
            $buckets['aujourdhui'],
            $buckets['prochains'],
            $buckets['annulation'],
            $buckets['valides'],
            $buckets['rappels']
        ),
        'total' => count($buckets['nouveaux']) + count($buckets['aujourdhui']) + count($buckets['prochains']) + count($buckets['annulation']) + count($buckets['valides']) + count($buckets['rappels']),
    );
}

/**
 * Stats Services → Passeport (4 blocs).
 * NIF = PfNifStore ; formulaires PB/PP/PS = PfPasseportForms (bloc Formulaire Passeport).
 */
function pf_admin_build_passeport_stats()
{
    $nifRows = array();
    if (!class_exists('PfNifStore', false) && is_file(__DIR__ . '/includes/PfNifStore.php')) {
        require_once __DIR__ . '/includes/PfNifStore.php';
    }
    if (class_exists('PfNifStore', false)) {
        try {
            foreach (PfNifStore::listRecent(250) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $nifRows[] = array(
                    'code' => (string) ($row['code'] ?? ''),
                    'type' => 'nif',
                    'nom' => (string) ($row['nom'] ?? ''),
                    'postnom' => (string) ($row['postnom'] ?? ''),
                    'prenom' => (string) ($row['prenom'] ?? ''),
                    'email' => (string) ($row['email'] ?? ''),
                    'telephone' => (string) ($row['telephone'] ?? ''),
                    'status' => (string) ($row['status'] ?? 'pending'),
                    'nif_value' => (string) ($row['nif_value'] ?? ''),
                    'created_at' => (string) ($row['created_at'] ?? ''),
                );
            }
        } catch (Throwable $e) {
            $nifRows = array();
        }
    }

    $formulaire = array();
    if (!class_exists('PfPasseportForms', false) && is_file(__DIR__ . '/includes/PfPasseportForms.php')) {
        require_once __DIR__ . '/includes/PfPasseportForms.php';
    }
    if (class_exists('PfPasseportForms', false)) {
        try {
            foreach (PfPasseportForms::listRecent(300) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                unset($row['_pdf_path'], $row['_piece_path'], $row['_preuve_path'], $row['_notif_path']);
                $formulaire[] = $row;
            }
        } catch (Throwable $e) {
            $formulaire = array();
        }
    }

    $nifDemandes = array(); /* Mode NIF Bloc 1 */
    $nifEnCours = array(); /* Mode NIF Bloc 3 */
    $formulaireActifs = array(); /* Mode Passeports Bloc 1 : non terminés */
    $nonPayes = array(); /* Mode Passeports Bloc 2 */
    $nifDispo = array();
    $bankPayes = array(); /* Mode Passeports Bloc 3 */
    $termineEnvoye = array(); /* Mode Passeports Bloc 4 : statut Terminé (admin) */
    foreach ($formulaire as $f) {
        $isTermine = !empty($f['is_termine']);
        $isPaye = !empty($f['is_paye']);
        $isBank = !empty($f['is_bank_paye']);
        /* Statut Terminé (Validé statut) → uniquement BLOC 4 */
        if ($isTermine) {
            $termineEnvoye[] = $f;
            continue;
        }
        $formulaireActifs[] = $f;
        if (!$isPaye && !$isBank) {
            $nonPayes[] = $f;
        }
        if ($isBank) {
            $bankPayes[] = $f;
        }
    }
    foreach ($nifRows as $n) {
        $detail = null;
        if (class_exists('PfNifStore', false)) {
            try {
                $detail = PfNifStore::adminDetail((string) ($n['code'] ?? ''));
            } catch (Throwable $e) {
                $detail = null;
            }
        }
        $rowOut = is_array($detail) ? $detail : $n;
        $hasNif = is_array($detail)
            ? (trim((string) ($detail['nif_value'] ?? '')) !== '')
            : (trim((string) ($n['nif_value'] ?? '')) !== '');
        $isNifCours = is_array($detail) && !empty($detail['is_nif_en_cours']);

        /* Bloc 3 exclusif : NIF en cours → uniquement ici */
        if ($isNifCours) {
            $nifEnCours[] = $rowOut;
            continue;
        }

        /* Bloc 1 : uniquement demandes sans NIF disponible */
        if (!$hasNif) {
            $nifDemandes[] = $rowOut;
        }
        if ($hasNif) {
            $nifDispo[] = $rowOut;
        }
    }

    return array(
        'success' => true,
        'counts' => array(
            'nif' => count($nifDemandes),
            'formulaire' => count($formulaireActifs),
            'paye' => count($nifEnCours), /* Bloc 3 Nif en cours */
            'non_paye' => count($nonPayes),
            'nif_dispo' => count($nifDispo),
            'bank' => count($bankPayes),
            'termine_paye' => count($termineEnvoye),
        ),
        'nif' => $nifDemandes,
        'formulaire' => $formulaireActifs,
        'paye' => $nifEnCours,
        'non_paye' => $nonPayes,
        'nif_dispo' => $nifDispo,
        'bank' => $bankPayes,
        'termine_paye' => $termineEnvoye,
    );
}

/** Normalise N-XXX-XXX ou PB/PP/PS-XXX-XXX (plus de P-XXX-XXX seul) */
function pf_admin_normalize_pp_code($raw)
{
    $s = strtoupper(trim((string) $raw));
    $s = preg_replace('/\s+/', '', $s);
    $s = preg_replace('/[^A-Z0-9\-]/', '', $s);
    if (preg_match('/^(PB|PP|PS)(\d{3})(\d{3})$/', $s, $m)) {
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
    if (preg_match('/^(PB|PP|PS)-?(\d{3})-?(\d{3})$/', $s, $m)) {
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
    if (preg_match('/^N(\d{3})(\d{3})$/', $s, $m)) {
        return 'N-' . $m[1] . '-' . $m[2];
    }
    if (preg_match('/^N-?(\d{3})-?(\d{3})$/', $s, $m)) {
        return 'N-' . $m[1] . '-' . $m[2];
    }
    return $s;
}

/* ——— AJAX : stats hub Étudiants (rappels cron + retards) ——— */
if ($ajaxAction === 'hub_stats') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        $stats = pf_admin_build_hub_stats($cfg);
        $flags = JSON_UNESCAPED_UNICODE;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $json = json_encode($stats, $flags);
        echo ($json !== false) ? $json : '{"success":false,"message":"JSON hub invalide"}';
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(array(
            'success' => false,
            'message' => 'Erreur hub_stats : ' . $e->getMessage(),
        ), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* ——— AJAX : blocs Rendez-vous (appointments) ——— */
if ($ajaxAction === 'rdv_stats') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (function_exists('session_write_close')) {
        session_write_close();
    }
    try {
        $stats = pf_admin_build_rdv_stats();
        $flags = JSON_UNESCAPED_UNICODE;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $json = json_encode($stats, $flags);
        echo ($json !== false) ? $json : '{"success":false,"message":"JSON rendez-vous invalide"}';
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(array(
            'success' => false,
            'message' => 'Erreur rdv_stats : ' . $e->getMessage(),
        ), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* ——— AJAX : Services → Passeport (4 blocs) ——— */
if ($ajaxAction === 'passeport_stats') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        echo json_encode(pf_admin_build_passeport_stats(), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(array(
            'success' => false,
            'message' => 'Erreur passeport_stats : ' . $e->getMessage(),
        ), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* ——— AJAX : dossiers passeport payés (Bank BCDC) ——— */
if ($ajaxAction === 'passeport_bcdc_list') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $rows = array();
    if (!class_exists('PfPasseportForms', false) && is_file(__DIR__ . '/includes/PfPasseportForms.php')) {
        require_once __DIR__ . '/includes/PfPasseportForms.php';
    }
    if (class_exists('PfPasseportForms', false)) {
        try {
            foreach (PfPasseportForms::listRecent(400) as $row) {
                if (!is_array($row) || empty($row['is_paye'])) {
                    continue;
                }
                $code = strtoupper(trim((string) ($row['code'] ?? '')));
                if (!preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code)) {
                    continue;
                }
                $nom = trim((string) ($row['nom_complet'] ?? ''));
                if ($nom === '' || $nom === '—') {
                    $nom = trim(
                        (string) ($row['prenom'] ?? '') . ' ' .
                        (string) ($row['nom'] ?? '') . ' ' .
                        (string) ($row['postnom'] ?? '')
                    );
                    $nom = preg_replace('/\s+/', ' ', $nom);
                    $nom = trim((string) $nom);
                }
                $rows[] = array(
                    'code' => $code,
                    'nom_complet' => $nom !== '' ? $nom : '—',
                    'bcdc_sent' => !empty($row['bcdc_sent']),
                    'bcdc_sent_by' => trim((string) ($row['bcdc_sent_by'] ?? '')),
                    'bcdc_sent_at' => trim((string) ($row['bcdc_sent_at'] ?? '')),
                    'code_ki' => trim((string) ($row['code_ki'] ?? '')),
                );
            }
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
    usort($rows, function ($a, $b) {
        return strcmp((string) ($a['code'] ?? ''), (string) ($b['code'] ?? ''));
    });
    echo json_encode(array(
        'success' => true,
        'count' => count($rows),
        'rows' => $rows,
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

/* ——— AJAX : générer attestation Equity BCDC + e-mail client ——— */
if ($ajaxAction === 'passeport_bcdc_send') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $code = pf_admin_normalize_pp_code($_POST['code'] ?? '');
    if (!preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Code dossier invalide (PB/PP/PS-XXX-XXX).'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $bankCode = trim((string) ($_POST['bank_code'] ?? ''));
    $codeKi = trim((string) ($_POST['code_ki'] ?? ''));
    $faitA = trim((string) ($_POST['fait_a'] ?? ''));
    $dateRaw = trim((string) ($_POST['date'] ?? ''));
    if ($bankCode === '' || $codeKi === '' || $faitA === '' || $dateRaw === '') {
        http_response_code(400);
        echo json_encode(array(
            'success' => false,
            'message' => 'Complétez Code, Code KI, Fait à et Date.',
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!class_exists('PfPasseportForms', false) && is_file(__DIR__ . '/includes/PfPasseportForms.php')) {
        require_once __DIR__ . '/includes/PfPasseportForms.php';
    }
    if (!class_exists('PfEquityBcdcAttestation', false) && is_file(__DIR__ . '/includes/PfEquityBcdcAttestation.php')) {
        require_once __DIR__ . '/includes/PfEquityBcdcAttestation.php';
    }
    if (!class_exists('PfPasseportForms', false) || !class_exists('PfEquityBcdcAttestation', false)) {
        http_response_code(500);
        echo json_encode(array('success' => false, 'message' => 'Module attestation indisponible.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        @set_time_limit(120);
        @ini_set('memory_limit', '256M');
        $detail = PfPasseportForms::adminDetail($code);
        if (!$detail) {
            http_response_code(404);
            echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (empty($detail['is_paye'])) {
            http_response_code(400);
            echo json_encode(array('success' => false, 'message' => 'Ce dossier n’est pas marqué payé.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!empty($detail['bcdc_sent'])) {
            $by = trim((string) ($detail['bcdc_sent_by'] ?? 'un administrateur'));
            if ($by === '') {
                $by = 'un administrateur';
            }
            http_response_code(409);
            echo json_encode(array(
                'success' => false,
                'message' => 'Ce dossier est déjà traité. La preuve de paiement a déjà été envoyée par ' . $by . '.',
                'bcdc_sent' => true,
                'bcdc_sent_by' => $by,
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        /* Si le Code KI est déjà enregistré côté dossier passeport, on l’impose (non modifiable BCDC) */
        $savedKi = strtoupper(trim((string) ($detail['code_ki'] ?? '')));
        $savedKi = preg_replace('/\s+/', '', $savedKi);
        if ($savedKi !== '') {
            $codeKi = $savedKi;
        }
        $nom = trim((string) ($detail['nom_complet'] ?? ''));
        if ($nom === '' || $nom === '—') {
            $nom = trim(
                (string) ($detail['prenom'] ?? '') . ' ' .
                (string) ($detail['nom'] ?? '') . ' ' .
                (string) ($detail['postnom'] ?? '')
            );
            $nom = trim(preg_replace('/\s+/', ' ', $nom));
        }
        $email = trim((string) ($detail['email'] ?? ''));
        $agentName = trim((string) ($_SESSION['pf_admin_name'] ?? 'Administrateur'));
        if ($agentName === '') {
            $agentName = 'Administrateur';
        }
        $alreadyBy = trim((string) ($detail['bcdc_sent_by'] ?? ''));
        $result = PfEquityBcdcAttestation::generateAndSend(array(
            'dossier' => $code,
            'nom_complet' => $nom,
            'email' => $email,
            'bank_code' => $bankCode,
            'code_ki' => $codeKi,
            'fait_a' => $faitA,
            'date' => $dateRaw,
        ));
        PfPasseportForms::markBcdcSent($code, $agentName, array(
            'agent_id' => (string) ($_SESSION['pf_admin_user_id'] ?? ''),
            'bank_code' => $bankCode,
            'code_ki' => $codeKi,
            'fait_a' => $faitA,
            'date' => $dateRaw,
        ));
        if (is_file(__DIR__ . '/includes/PfAdminNotif.php')) {
            require_once __DIR__ . '/includes/PfAdminNotif.php';
            if (class_exists('PfAdminNotif', false)) {
                PfAdminNotif::push(array(
                    'id' => 'bcdc:sent:' . $code . ':' . date('YmdHis'),
                    'type' => 'bcdc_sent',
                    'title' => 'Preuve Equity BCDC envoyée',
                    'body' => $agentName . ' a envoyé la preuve de paiement Equity BCDC pour '
                        . $code . ($nom !== '' ? (' (' . $nom . ')') : '') . '.',
                    'dossier' => $code,
                    'unread' => true,
                    'at' => date('c'),
                ));
            }
        }
        $warn = '';
        if ($alreadyBy !== '') {
            $warn = ' (précédemment envoyée par ' . $alreadyBy . ')';
        }
        $payload = array(
            'success' => true,
            'message' => (string) ($result['message'] ?? 'Envoyé.') . $warn,
            'filename' => (string) ($result['filename'] ?? ''),
            'mail_sent' => !empty($result['mail_sent']),
            'email' => $email,
            'agent' => $agentName,
            'bcdc_sent' => true,
            'bcdc_sent_by' => $agentName,
            'bank_auto' => true,
        );
        $flags = JSON_UNESCAPED_UNICODE;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $json = json_encode($payload, $flags);
        if ($json === false) {
            $json = '{"success":true,"message":"Envoyé.","bcdc_sent":true,"bank_auto":true}';
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        echo $json;
    } catch (Throwable $e) {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        http_response_code(500);
        $msg = $e->getMessage();
        echo json_encode(
            array('success' => false, 'message' => $msg !== '' ? $msg : 'Erreur serveur lors de l’envoi BCDC.'),
            JSON_UNESCAPED_UNICODE
        );
    }
    exit;
}

/* ——— AJAX : enregistrer Code KI (dossier passeport) ——— */
if ($ajaxAction === 'passeport_save_ki') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $code = pf_admin_normalize_pp_code($_POST['code'] ?? '');
    $codeKi = trim((string) ($_POST['code_ki'] ?? ''));
    if (!preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Code dossier invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($codeKi === '') {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Code KI requis.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!class_exists('PfPasseportForms', false) && is_file(__DIR__ . '/includes/PfPasseportForms.php')) {
        require_once __DIR__ . '/includes/PfPasseportForms.php';
    }
    if (!class_exists('PfPasseportForms', false)) {
        http_response_code(500);
        echo json_encode(array('success' => false, 'message' => 'Module indisponible.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        $detail = PfPasseportForms::saveCodeKi($code, $codeKi);
        if (!$detail) {
            http_response_code(404);
            echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $agentName = trim((string) ($_SESSION['pf_admin_name'] ?? 'Administrateur'));
        if ($agentName === '') {
            $agentName = 'Administrateur';
        }
        if (is_file(__DIR__ . '/includes/PfAdminNotif.php')) {
            require_once __DIR__ . '/includes/PfAdminNotif.php';
            if (class_exists('PfAdminNotif', false)) {
                $nomCli = trim((string) ($detail['nom_complet'] ?? ''));
                $kiSaved = trim((string) ($detail['code_ki'] ?? $codeKi));
                PfAdminNotif::push(array(
                    'id' => 'app:ki:' . $code . ':' . date('YmdHis'),
                    'type' => 'passeport_ki',
                    'title' => 'Code KI enregistré',
                    'body' => $agentName . ' a enregistré le Code KI ' . $kiSaved
                        . ' sur ' . $code
                        . ($nomCli !== '' ? (' (' . $nomCli . ')') : '')
                        . ' — statut validé automatiquement.',
                    'dossier' => $code,
                    'unread' => true,
                    'at' => date('c'),
                ));
            }
        }
        unset($detail['_pdf_path'], $detail['_piece_path'], $detail['_preuve_path'], $detail['_notif_path'], $detail['_application_path']);
        $appMail = null;
        try {
            $detail = PfPasseportForms::updateAdminFlags($code, true, null, null) ?: $detail;
            $appMail = PfPasseportForms::finalizeApplicationOnStatus($code, $agentName);
            $detail = PfPasseportForms::adminDetail($code) ?: $detail;
            unset($detail['_pdf_path'], $detail['_piece_path'], $detail['_preuve_path'], $detail['_notif_path'], $detail['_application_path']);
        } catch (Throwable $autoEx) {
            $appMail = array(
                'ok' => false,
                'mail_sent' => false,
                'message' => $autoEx->getMessage(),
            );
        }
        $mailNote = '';
        if (is_array($appMail) && trim((string) ($appMail['message'] ?? '')) !== '') {
            $mailNote = ' — ' . trim((string) $appMail['message']);
        }
        $jsonFlags = JSON_UNESCAPED_UNICODE;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        echo json_encode(array(
            'success' => true,
            'message' => 'Code KI enregistré. Statut validé.' . $mailNote,
            'row' => $detail,
            'application' => $appMail,
        ), $jsonFlags);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* ——— AJAX : recherche dossier N-XXX-XXX ou PB/PP/PS-XXX-XXX ——— */
if ($ajaxAction === 'passeport_lookup') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $code = pf_admin_normalize_pp_code($_POST['code'] ?? ($_GET['code'] ?? ''));
    $isNif = (bool) preg_match('/^N-\d{3}-\d{3}$/', $code);
    $isPpForm = (bool) preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code);
    if (!$isNif && !$isPpForm) {
        http_response_code(400);
        echo json_encode(array(
            'success' => false,
            'message' => 'Code invalide. Format : N-XXX-XXX (NIF) ou PB/PP/PS-XXX-XXX (passeport).',
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $type = $isPpForm ? 'passeport' : 'nif';
    $row = null;
    if ($type === 'nif') {
        if (!class_exists('PfNifStore', false) && is_file(__DIR__ . '/includes/PfNifStore.php')) {
            require_once __DIR__ . '/includes/PfNifStore.php';
        }
        if (class_exists('PfNifStore', false)) {
            try {
                $detail = PfNifStore::adminDetail($code);
                if (is_array($detail)) {
                    unset($detail['_pdf_path'], $detail['_piece_path'], $detail['_preuve_path'], $detail['_notif_path'], $detail['_application_path']);
                    $row = $detail;
                }
            } catch (Throwable $e) {
                $row = null;
            }
        }
    } else {
        if (!class_exists('PfPasseportForms', false) && is_file(__DIR__ . '/includes/PfPasseportForms.php')) {
            require_once __DIR__ . '/includes/PfPasseportForms.php';
        }
        if (class_exists('PfPasseportForms', false)) {
            try {
                $detail = PfPasseportForms::adminDetail($code);
                if (is_array($detail)) {
                    unset($detail['_pdf_path'], $detail['_piece_path'], $detail['_preuve_path'], $detail['_notif_path'], $detail['_application_path']);
                    $row = $detail;
                }
            } catch (Throwable $e) {
                $row = null;
            }
        }
    }
    echo json_encode(array(
        'success' => true,
        'found' => is_array($row),
        'type' => $type,
        'code' => $code,
        'row' => $row,
        'message' => is_array($row)
            ? 'Dossier trouvé.'
            : ($type === 'passeport'
                ? 'Aucun formulaire passeport pour ce code.'
                : 'Aucun dossier NIF pour ce code.'),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

/* ——— AJAX : valider statut / paiement NIF ou formulaire passeport ——— */
if ($ajaxAction === 'passeport_nif_flag') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $code = pf_admin_normalize_pp_code($_POST['code'] ?? '');
    $flag = strtolower(trim((string) ($_POST['flag'] ?? '')));
    $on = !empty($_POST['on']) && (string) $_POST['on'] !== '0';
    $isNif = (bool) preg_match('/^N-\d{3}-\d{3}$/', $code);
    $isPpForm = (bool) preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code);

    if ($isPpForm) {
        if (!class_exists('PfPasseportForms', false) && is_file(__DIR__ . '/includes/PfPasseportForms.php')) {
            require_once __DIR__ . '/includes/PfPasseportForms.php';
        }
        if (!in_array($flag, array('status', 'paiement', 'bank'), true) || !class_exists('PfPasseportForms', false)) {
            http_response_code(400);
            echo json_encode(array('success' => false, 'message' => 'Requête invalide.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            if ($flag === 'bank' && $on) {
                http_response_code(403);
                echo json_encode(array(
                    'success' => false,
                    'message' => 'Activation refusée : « Payé à la banque » se coche automatiquement après l’envoi de la preuve Equity BCDC (menu Paiement à la Bank BCDC).',
                ), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($flag === 'bank' && !$on) {
                $cur = PfPasseportForms::adminDetail($code);
                if (is_array($cur) && !empty($cur['bcdc_sent'])) {
                    $by = trim((string) ($cur['bcdc_sent_by'] ?? 'un administrateur'));
                    http_response_code(403);
                    echo json_encode(array(
                        'success' => false,
                        'message' => 'Désactivation refusée : preuve déjà envoyée par ' . $by . '.',
                    ), JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }
            if ($flag === 'status') {
                $detail = PfPasseportForms::updateAdminFlags($code, $on, null, null);
            } elseif ($flag === 'paiement') {
                $detail = PfPasseportForms::updateAdminFlags($code, null, $on, null);
            } else {
                $detail = PfPasseportForms::updateAdminFlags($code, null, null, $on);
            }
            if (!$detail) {
                http_response_code(404);
                echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $appMail = null;
            $agentName = trim((string) ($_SESSION['pf_admin_name'] ?? 'Administrateur'));
            if ($agentName === '') {
                $agentName = 'Administrateur';
            }
            if ($flag === 'status' && $on) {
                try {
                    $appMail = PfPasseportForms::finalizeApplicationOnStatus($code, $agentName);
                } catch (Throwable $mailEx) {
                    $appMail = array(
                        'ok' => false,
                        'mail_sent' => false,
                        'message' => $mailEx->getMessage(),
                    );
                }
                $detail = PfPasseportForms::adminDetail($code) ?: $detail;
                if (is_file(__DIR__ . '/includes/PfAdminNotif.php')) {
                    require_once __DIR__ . '/includes/PfAdminNotif.php';
                    if (class_exists('PfAdminNotif', false)) {
                        $nomCli = trim((string) ($detail['nom_complet'] ?? ''));
                        PfAdminNotif::push(array(
                            'id' => 'app:status:' . $code . ':' . date('YmdHis'),
                            'type' => 'passeport_application',
                            'title' => 'Statut validé — Application envoyée',
                            'body' => $agentName . ' a validé le statut de ' . $code
                                . ($nomCli !== '' ? (' (' . $nomCli . ')') : '')
                                . ' · Code KI enregistré · PDF Application '
                                . (!empty($appMail['mail_sent']) ? 'envoyé au client' : 'généré'),
                            'dossier' => $code,
                            'unread' => true,
                            'at' => date('c'),
                        ));
                    }
                }
            }
            unset($detail['_pdf_path'], $detail['_piece_path'], $detail['_preuve_path'], $detail['_notif_path'], $detail['_application_path']);
            $msg = 'Mis à jour.';
            if ($flag === 'status') {
                $msg = $on ? 'Statut : Terminé' : 'Statut : En cours';
                if ($on && is_array($appMail)) {
                    $msg .= ' — ' . (string) ($appMail['message'] ?? '');
                }
            } elseif ($flag === 'paiement') {
                $msg = $on ? 'Paiement : Payé' : 'Paiement : aucun reçu';
            } else {
                $msg = $on ? 'Passeport Payé à la Bank' : 'Bank désactivé';
            }
            $stats = null;
            try {
                $stats = pf_admin_build_passeport_stats();
            } catch (Throwable $stEx) {
                $stats = null;
            }
            $payloadOut = array(
                'success' => true,
                'message' => $msg,
                'row' => $detail,
                'application' => $appMail,
                'stats' => $stats,
            );
            $jsonFlags = JSON_UNESCAPED_UNICODE;
            if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
                $jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
            }
            $js = json_encode($payloadOut, $jsonFlags);
            if ($js === false) {
                unset($payloadOut['stats'], $payloadOut['row']);
                $payloadOut['row'] = array(
                    'code' => $code,
                    'is_termine' => ($flag === 'status' && $on) ? 1 : 0,
                );
                $js = json_encode($payloadOut, JSON_UNESCAPED_UNICODE);
            }
            echo $js !== false ? $js : '{"success":true,"message":"Mis à jour."}';
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if (!class_exists('PfNifStore', false) && is_file(__DIR__ . '/includes/PfNifStore.php')) {
        require_once __DIR__ . '/includes/PfNifStore.php';
    }
    if (!$isNif || !in_array($flag, array('status', 'paiement', 'bank', 'nif_cours'), true)
        || !class_exists('PfNifStore', false)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Requête invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        if ($flag === 'status') {
            $detail = PfNifStore::updateAdminFlags($code, $on, null, null, null);
        } elseif ($flag === 'paiement') {
            $detail = PfNifStore::updateAdminFlags($code, null, $on, null, null);
        } elseif ($flag === 'bank') {
            $detail = PfNifStore::updateAdminFlags($code, null, null, $on, null);
        } else {
            $detail = PfNifStore::updateAdminFlags($code, null, null, null, $on);
        }
        if (!$detail) {
            http_response_code(404);
            echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
            exit;
        }

        $mailSent = false;
        $mailMsg = '';
        if ($flag === 'nif_cours' && $on) {
            if (!class_exists('PfMail', false) && is_file(__DIR__ . '/includes/PfMail.php')) {
                require_once __DIR__ . '/includes/PfMail.php';
            }
            if (!class_exists('PfMailTemplates', false) && is_file(__DIR__ . '/includes/PfMailTemplates.php')) {
                require_once __DIR__ . '/includes/PfMailTemplates.php';
            }
            $email = trim((string) ($detail['email'] ?? ''));
            $nom = trim((string) ($detail['nom_complet'] ?? 'Client'));
            $needsPay = empty($detail['is_paye']);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)
                && class_exists('PfMail', false) && class_exists('PfMailTemplates', false)) {
                try {
                    $tpl = PfMailTemplates::nifEnCoursNotice($nom, $code, $needsPay);
                    PfMail::sendHtml($email, $nom, $tpl['subject'], $tpl['html'], array());
                    $mailSent = true;
                    $mailMsg = 'E-mail « NIF en cours » envoyé à ' . $email
                        . ($needsPay ? ' (avec rappel paiement).' : '.');
                } catch (Throwable $mailEx) {
                    $mailMsg = 'E-mail non envoyé : ' . $mailEx->getMessage();
                }
            } else {
                $mailMsg = 'E-mail client invalide — notification non envoyée.';
            }
        }

        unset($detail['_pdf_path'], $detail['_piece_path'], $detail['_preuve_path'], $detail['_notif_path']);
        $msg = 'Mis à jour.';
        if ($flag === 'status') {
            $msg = $on ? 'Statut : Terminé' : 'Statut : En cours';
        } elseif ($flag === 'paiement') {
            $msg = $on ? 'Paiement : Payé' : 'Paiement : aucun reçu';
        } elseif ($flag === 'bank') {
            $msg = $on ? 'Passeport Payé à la Bank' : 'Bank désactivé';
        } else {
            $msg = $on ? 'NIF en cours' : 'NIF en cours retiré';
            if ($on && $mailMsg !== '') {
                $msg .= ' — ' . $mailMsg;
            }
        }
        try {
            if (is_file(__DIR__ . '/includes/PfEspaceNotif.php')) {
                require_once __DIR__ . '/includes/PfEspaceNotif.php';
                if ($flag === 'status') {
                    PfEspaceNotif::safeNotifyDossier(
                        $code,
                        'nif_status',
                        ($on ? 'Dossier terminé' : 'Statut mis à jour') . ' — ' . $code,
                        $on ? 'Votre demande NIF est marquée Terminé.' : 'Le statut de votre dossier a été modifié.'
                    );
                } elseif ($flag === 'paiement') {
                    PfEspaceNotif::safeNotifyDossier(
                        $code,
                        'nif_pay',
                        ($on ? 'Paiement validé' : 'Paiement mis à jour') . ' — ' . $code,
                        $on ? 'Votre paiement a été validé par l’administration.' : 'Le statut de paiement a été modifié.'
                    );
                } elseif ($flag === 'bank') {
                    PfEspaceNotif::safeNotifyDossier(
                        $code,
                        'nif_bank',
                        ($on ? 'Paiement banque' : 'Banque mise à jour') . ' — ' . $code,
                        $on ? 'Paiement banque confirmé.' : 'Indicateur banque mis à jour.'
                    );
                } elseif ($flag === 'nif_cours') {
                    PfEspaceNotif::safeNotifyDossier(
                        $code,
                        'nif_cours',
                        ($on ? 'NIF en cours' : 'NIF en cours retiré') . ' — ' . $code,
                        $on ? 'Votre dossier NIF est désormais en cours de traitement.' : 'L’indicateur « NIF en cours » a été retiré.'
                    );
                }
            }
        } catch (Throwable $eEsp) {
        }
        echo json_encode(array(
            'success' => true,
            'message' => $msg,
            'mail_sent' => $mailSent,
            'mail_message' => $mailMsg,
            'row' => $detail,
            'stats' => pf_admin_build_passeport_stats(),
        ), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* ——— AJAX : envoyer / assigner le NIF (génère PDF notification) ——— */
if ($ajaxAction === 'passeport_nif_assign') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!class_exists('PfNifStore', false) && is_file(__DIR__ . '/includes/PfNifStore.php')) {
        require_once __DIR__ . '/includes/PfNifStore.php';
    }
    if (!class_exists('PfMail', false) && is_file(__DIR__ . '/includes/PfMail.php')) {
        require_once __DIR__ . '/includes/PfMail.php';
    }
    $code = pf_admin_normalize_pp_code($_POST['code'] ?? '');
    /* Ne pas forcer majuscules ici : on refuse les minuscules côté store */
    $nifVal = trim(preg_replace('/\s+/', '', (string) ($_POST['nif'] ?? '')));
    if (!preg_match('/^N-\d{3}-\d{3}$/', $code) || $nifVal === '' || !class_exists('PfNifStore', false)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Code et numéro NIF requis.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (preg_match('/[a-z]/', $nifVal)) {
        http_response_code(400);
        echo json_encode(array(
            'success' => false,
            'message' => 'NIF refusé : les lettres doivent être en MAJUSCULES (ex. H2653536R).',
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!preg_match('/^[A-Z][0-9]{7}[A-Z]$/', $nifVal)) {
        http_response_code(400);
        $msg = preg_match('/^[A-Za-z][0-9]{6}[A-Za-z]$/', $nifVal)
            ? 'NIF refusé : il faut exactement 7 chiffres au milieu (pas 6). Ex. H2653536R.'
            : 'Format NIF invalide : 1 lettre majuscule + 7 chiffres + 1 lettre majuscule (ex. H2653536R).';
        echo json_encode(array('success' => false, 'message' => $msg), JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        $detail = PfNifStore::assignNif($code, $nifVal);
        $mailOk = false;
        $mailMsg = '';
        $email = trim((string) ($detail['email'] ?? ''));
        $nom = trim((string) ($detail['nom_complet'] ?? 'Client'));
        $notifPath = (string) ($detail['_notif_path'] ?? '');
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && class_exists('PfMail', false)) {
            $passeportUrl = 'https://paisiblefly.com/passeport';
            $html = '<div style="font-family:Arial,sans-serif;color:#0f172a;line-height:1.55;font-size:15px;">'
                . '<p>Bonjour <strong>' . htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
                . '<p>Votre numéro NIF est désormais disponible.</p>'
                . '<p style="font-size:22px;font-weight:800;letter-spacing:.04em;color:#0b3d6e;">'
                . htmlspecialchars($nifVal, ENT_QUOTES, 'UTF-8') . '</p>'
                . '<p>Vous pouvez désormais remplir le dernier formulaire pour votre demande de passeport '
                . 'en cliquant au bouton ci-dessous&nbsp;:</p>'
                . '<p style="margin:22px 0 18px;text-align:center;">'
                . '<a href="' . htmlspecialchars($passeportUrl, ENT_QUOTES, 'UTF-8') . '" '
                . 'style="display:inline-block;background:#0b3d6e;color:#ffffff;text-decoration:none;'
                . 'padding:14px 28px;border-radius:999px;font-weight:800;font-size:15px;">'
                . 'Demande de passeport</a></p>'
                . '<p style="font-size:13px;color:#64748b;">La notification PDF est jointe à cet e-mail.<br>Paisible Fly - Agency</p>'
                . '</div>';
            try {
                $bin = ($notifPath !== '' && is_file($notifPath)) ? (string) file_get_contents($notifPath) : null;
                PfMail::sendHtml(
                    $email,
                    $nom,
                    'Paisible Fly — Votre NIF ' . $nifVal,
                    $html,
                    array(),
                    ($bin !== null && $bin !== '') ? $bin : null,
                    ($bin !== null && $bin !== '') ? ('Notification-NIF-' . $code . '.pdf') : null,
                    'application/pdf'
                );
                $mailOk = true;
            } catch (Throwable $mailEx) {
                $mailMsg = $mailEx->getMessage();
            }
        }
        unset($detail['_pdf_path'], $detail['_piece_path'], $detail['_preuve_path'], $detail['_notif_path']);
        try {
            if (is_file(__DIR__ . '/includes/PfEspaceNotif.php')) {
                require_once __DIR__ . '/includes/PfEspaceNotif.php';
                PfEspaceNotif::safeNotifyDossier(
                    $code,
                    'nif_assign',
                    'NIF disponible — ' . $code,
                    'Votre numéro NIF ' . $nifVal . ' est désormais disponible dans votre espace.'
                );
            }
        } catch (Throwable $eEsp) {
        }
        echo json_encode(array(
            'success' => true,
            'row' => $detail,
            'mail_sent' => $mailOk,
            'message' => $mailOk
                ? ('NIF enregistré et e-mail envoyé à ' . $email)
                : ('NIF enregistré' . ($mailMsg !== '' ? ' (e-mail non envoyé : ' . $mailMsg . ')' : '') . '.'),
        ), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* ——— AJAX : message direct client NIF ou formulaire passeport ——— */
if ($ajaxAction === 'passeport_nif_mail') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (empty($_SESSION['pf_admin_msg'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'Reconnectez-vous.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!class_exists('PfNifStore', false) && is_file(__DIR__ . '/includes/PfNifStore.php')) {
        require_once __DIR__ . '/includes/PfNifStore.php';
    }
    if (!class_exists('PfPasseportForms', false) && is_file(__DIR__ . '/includes/PfPasseportForms.php')) {
        require_once __DIR__ . '/includes/PfPasseportForms.php';
    }
    if (!class_exists('PfMail', false) && is_file(__DIR__ . '/includes/PfMail.php')) {
        require_once __DIR__ . '/includes/PfMail.php';
    }
    $code = pf_admin_normalize_pp_code($_POST['code'] ?? '');
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));
    $isNif = (bool) preg_match('/^N-\d{3}-\d{3}$/', $code);
    $isPpForm = (bool) preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code);
    if ((!$isNif && !$isPpForm) || $subject === '' || $message === '' || !class_exists('PfMail', false)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'Sujet et message requis.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $detail = null;
    if ($isNif && class_exists('PfNifStore', false)) {
        $detail = PfNifStore::adminDetail($code);
    } elseif ($isPpForm && class_exists('PfPasseportForms', false)) {
        $detail = PfPasseportForms::adminDetail($code);
    }
    if (!$detail) {
        http_response_code(404);
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $email = trim((string) ($detail['email'] ?? ''));
    $nom = trim((string) ($detail['nom_complet'] ?? 'Client'));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'message' => 'E-mail client invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $html = '<div style="font-family:Arial,sans-serif;color:#0f172a;line-height:1.55;font-size:15px;">'
        . '<p style="margin:0 0 12px;">Bonjour <strong>' . h