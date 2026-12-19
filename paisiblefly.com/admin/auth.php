<?php
/**
 * Connexion admin (mot de passe + OTP e-mail) — mêmes classes que le site principal.
 */
declare(strict_types=1);

function pf_sub_verify_master_password(string $password, string $adminPass, $cfg): bool
{
    $root = function_exists('pf_sub_site_root') ? pf_sub_site_root() : dirname(__DIR__);
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    $files = array(
        $root . '/includes/PfAdminUsers.php',
        __DIR__ . '/includes/PfAdminUsers.php',
        dirname(__DIR__) . '/includes/PfAdminUsers.php',
    );
    foreach ($files as $file) {
        if (is_file($file) && !class_exists('PfAdminUsers', false)) {
            try {
                require_once $file;
            } catch (Throwable $e) {
            }
            break;
        }
    }
    if (class_exists('PfAdminUsers', false) && method_exists('PfAdminUsers', 'verifyMasterPassword')) {
        try {
            return (bool) PfAdminUsers::verifyMasterPassword($password, $adminPass, $cfg);
        } catch (Throwable $e) {
        }
    }
    $hashFile = $root . '/generated/admin-master-pass.json';
    if (is_file($hashFile)) {
        $raw = json_decode((string) @file_get_contents($hashFile), true);
        $hash = is_array($raw) ? (string) ($raw['password_hash'] ?? '') : '';
        if ($hash !== '') {
            return password_verify($password, $hash);
        }
    }
    return $adminPass !== '' && hash_equals($adminPass, $password);
}

function pf_sub_load_admin_users(): void
{
    $paths = array();
    if (function_exists('pf_sub_site_root')) {
        $paths[] = rtrim(pf_sub_site_root(), '/') . '/includes/PfAdminUsers.php';
    }
    $paths[] = __DIR__ . '/includes/PfAdminUsers.php';
    $paths[] = '/home/u764834466/domains/paisiblefly.com/public_html/includes/PfAdminUsers.php';
    foreach ($paths as $path) {
        if (is_file($path)) {
            require_once $path;
            if (class_exists('PfAdminUsers', false)) {
                return;
            }
        }
    }
}

function pf_sub_master_password_ok(string $password, string $adminPass, $cfg): bool
{
    pf_sub_load_admin_users();
    if (class_exists('PfAdminUsers', false) && method_exists('PfAdminUsers', 'verifyMasterPassword')) {
        return PfAdminUsers::verifyMasterPassword($password, $adminPass, $cfg);
    }
    $roots = array();
    if (function_exists('pf_sub_site_root')) {
        $roots[] = rtrim(pf_sub_site_root(), '/');
    }
    $roots[] = '/home/u764834466/domains/paisiblefly.com/public_html';
    foreach ($roots as $root) {
        $hashFile = $root . '/generated/admin-master-pass.json';
        if (!is_file($hashFile)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($hashFile), true);
        $hash = is_array($raw) ? (string) ($raw['password_hash'] ?? '') : '';
        if ($hash !== '') {
            return password_verify($password, $hash);
        }
    }
    return $adminPass !== '' && hash_equals($adminPass, $password);
}

function pf_sub_handle_auth(array $cfg, string $adminPass, string $agencyEmail): void
{
    $home = pf_sub_home_url();

    if (isset($_GET['logout'])) {
        $name = trim((string) ($_SESSION['pf_admin_name'] ?? 'Admin'));
        if (function_exists('pf_sub_admin_note')) {
            pf_sub_admin_note('Déconnexion', $name . ' s’est déconnecté de l’admin.', '/');
        }
        PfAdminSecurity::destroyAdminSession();
        pf_sub_redirect($home);
    }

    PfAdminSecurity::tryRestoreFromRememberCookie();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        pf_sub_send_pending_login_mail($cfg, $agencyEmail);
        return;
    }

    if (isset($_POST['otp_cancel'])) {
        PfAdminSecurity::requireCsrfOrFail(false);
        unset(
            $_SESSION['pf_admin_otp_challenge'],
            $_SESSION['pf_admin_otp_email_masked'],
            $_SESSION['pf_admin_otp_identity'],
            $_SESSION['pf_admin_pending_user']
        );
        pf_sub_redirect($home);
    }

    if (isset($_POST['otp_resend'])) {
        PfAdminSecurity::requireCsrfOrFail(false);
        $rl = PfAdminSecurity::checkLoginRateLimit();
        if (empty($rl['ok'])) {
            $_SESSION['pf_login_error'] = $rl['message'];
            pf_sub_redirect($home);
        }
        $chal = (string) ($_SESSION['pf_admin_otp_challenge'] ?? '');
        pf_sub_require('includes/PfOtp.php');
        try {
            $otp = PfOtp::resend($chal);
            $_SESSION['pf_admin_otp_challenge'] = $otp['challenge_id'];
            $_SESSION['pf_admin_otp_email_masked'] = $otp['email_masked'];
            $_SESSION['pf_otp_info'] = 'Nouveau code envoyé — valable 5 minutes.';
        } catch (Throwable $e) {
            $_SESSION['pf_login_error'] = $e->getMessage();
        }
        pf_sub_redirect($home);
    }

    if (isset($_POST['otp_code'])) {
        PfAdminSecurity::requireCsrfOrFail(false);
        $rl = PfAdminSecurity::checkLoginRateLimit();
        if (empty($rl['ok'])) {
            $_SESSION['pf_login_error'] = $rl['message'];
            pf_sub_redirect($home);
        }
        pf_sub_require('includes/PfOtp.php');
        $chal = (string) ($_SESSION['pf_admin_otp_challenge'] ?? '');
        $code = (string) ($_POST['otp_code'] ?? '');
        $otpIdentity = (string) ($_SESSION['pf_admin_otp_identity'] ?? 'admin');
        $check = PfOtp::verify($chal, $code, 'admin', $otpIdentity);
        if (empty($check['ok'])) {
            PfAdminSecurity::registerLoginFailure();
            $_SESSION['pf_login_error'] = $check['message'] ?? 'Code OTP incorrect.';
            pf_sub_redirect($home);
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
        PfAdminSecurity::issueRememberToken();
        if (function_exists('pf_sub_admin_note')) {
            $who = trim((string) ($_SESSION['pf_admin_name'] ?? 'Admin'));
            pf_sub_admin_note('Connexion admin', $who . ' s’est connecté à l’admin.', '/');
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
        pf_sub_redirect($home);
    }

    if (isset($_POST['login_password'])) {
        PfAdminSecurity::requireCsrfOrFail(false);
        $rl = PfAdminSecurity::checkLoginRateLimit();
        if (empty($rl['ok'])) {
            $_SESSION['pf_login_error'] = $rl['message'];
            pf_sub_redirect($home);
        }
        $p = (string) $_POST['login_password'];
        $loginEmail = strtolower(trim((string) ($_POST['login_email'] ?? '')));
        pf_sub_require('includes/PfOtp.php');
        if (pf_sub_verify_master_password($p, $adminPass, $cfg)) {
            try {
                $otp = PfOtp::issueAndSend('admin', 'admin', $agencyEmail, 'Tayler Lundvall');
                $_SESSION['pf_admin_otp_challenge'] = $otp['challenge_id'];
                $_SESSION['pf_admin_otp_email_masked'] = $otp['email_masked'];
                $_SESSION['pf_admin_otp_identity'] = 'admin';
                unset($_SESSION['pf_admin_pending_user']);
                $_SESSION['pf_otp_info'] = 'Code envoyé — valable 5 minutes.';
            } catch (Throwable $e) {
                $_SESSION['pf_login_error'] = 'OTP non envoyé : ' . $e->getMessage();
            }
            pf_sub_redirect($home);
        }
        if ($loginEmail === '' || !filter_var($loginEmail, FILTER_VALIDATE_EMAIL)) {
            PfAdminSecurity::registerLoginFailure();
            $_SESSION['pf_login_error'] = 'Saisissez votre e-mail administrateur et votre mot de passe.';
            pf_sub_redirect($home);
        }
        if (!class_exists('PfAdminUsers', false)) {
            try {
                pf_sub_require('includes/PfAdminUsers.php');
            } catch (Throwable $e) {
            }
        }
        if (!class_exists('PfAdminUsers', false) || !method_exists('PfAdminUsers', 'verifyLogin')) {
            PfAdminSecurity::registerLoginFailure();
            $_SESSION['pf_login_error'] = 'E-mail ou mot de passe incorrect.';
            pf_sub_redirect($home);
        }
        $auth = PfAdminUsers::verifyLogin($loginEmail, $p, $cfg);
        if (empty($auth['ok']) || empty($auth['user'])) {
            PfAdminSecurity::registerLoginFailure();
            $_SESSION['pf_login_error'] = $auth['message'] ?? 'E-mail ou mot de passe incorrect.';
            pf_sub_redirect($home);
        }
        $u = $auth['user'];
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
            $_SESSION['pf_login_error'] = 'OTP non envoyé : ' . $e->getMessage();
        }
        pf_sub_redirect($home);
    }
}

function pf_sub_send_pending_login_mail(array $cfg, string $agencyEmail): void
{
    if (empty($_SESSION['pf_admin_msg']) || empty($_SESSION['pf_pending_admin_login_notify'])
        || !is_array($_SESSION['pf_pending_admin_login_notify'])) {
        return;
    }
    $pending = $_SESSION['pf_pending_admin_login_notify'];
    unset($_SESSION['pf_pending_admin_login_notify']);
    try {
        pf_sub_require('includes/PfMail.php');
        pf_sub_require('includes/PfMailTemplates.php');
        $isGuest = !empty($pending['is_guest']);
        $tpl = $isGuest ? PfMailTemplates::agentWorkspaceLogin() : PfMailTemplates::adminLogin();
        PfMail::sendHtml(
            $agencyEmail !== '' ? $agencyEmail : 'infos@paisiblefly.com',
            'Paisible Fly – Agency',
            $tpl['subject'],
            $tpl['html'],
            array(
                'agent_nom' => (string) ($pending['name'] ?? 'Administrateur'),
                'agent_role' => (string) ($pending['role'] ?? 'Administrateur'),
                'agent_email' => (string) ($pending['email'] ?? '—'),
                'date_connexion' => (string) ($pending['label'] ?? date('d/m/Y H:i')),
                'ip_connexion' => (string) ($pending['ip'] ?? '—'),
                'navigateur' => (string) ($pending['ua'] ?? '—'),
                'admin_url' => 'https://admin.paisiblefly.com/',
            )
        );
    } catch (Throwable $e) {
    }
}

function pf_sub_require_login(): void
{
    if (empty($_SESSION['pf_admin_msg'])) {
        pf_sub_redirect(pf_sub_home_url());
    }
}
