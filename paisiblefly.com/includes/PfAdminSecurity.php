<?php
/**
 * Sécurité espace admin Paisible Fly — CSRF, rate-limit, en-têtes, session.
 */
class PfAdminSecurity
{
    public const CSRF_KEY = 'pf_admin_csrf';
    /* Plus de déconnexion auto par inactivité — session jusqu’à logout manuel */
    public const IDLE_SECONDS = 0;
    public const LOGIN_MAX_ATTEMPTS = 8;
    public const LOGIN_WINDOW_SECONDS = 900; /* 15 min */
    public const LOGIN_LOCK_SECONDS = 900;

    public static function boot(): void
    {
        self::sendHeaders();
        if (empty($_SESSION[self::CSRF_KEY]) || !is_string($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }
        if (!empty($_SESSION['pf_admin_msg'])) {
            $_SESSION['pf_admin_last_activity'] = time();
            self::refreshSessionCookie();
        }
    }

    /** Prolonge le cookie de session à chaque visite admin */
    public static function refreshSessionCookie(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $life = 60 * 60 * 24 * 365 * 10;
        setcookie(session_name(), session_id(), array(
            'expires' => time() + $life,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ));
    }

    public static function sendHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        /* micro/caméra autorisés sur le même site (chat vocal + appels WebRTC) */
        header('Permissions-Policy: geolocation=(), microphone=(self), camera=(self), autoplay=(self)');
        header('Cross-Origin-Opener-Policy: same-origin');
        /* Pas de cache des pages admin (données sensibles) */
        if (!empty($_SESSION['pf_admin_msg']) || !empty($_POST['ajax']) || !empty($_GET['ajax'])) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }
    }

    public static function clientIp(): string
    {
        $raw = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($raw !== '') {
            $parts = preg_split('/\s*,\s*/', $raw) ?: [];
            $first = trim((string) ($parts[0] ?? ''));
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION[self::CSRF_KEY]) || !is_string($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION[self::CSRF_KEY];
    }

    public static function csrfField(): string
    {
        $t = htmlspecialchars(self::csrfToken(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="csrf" value="' . $t . '">';
    }

    public static function verifyCsrf(?string $token = null): bool
    {
        $expected = self::csrfToken();
        if ($token === null) {
            $token = (string) ($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        }
        $token = trim((string) $token);
        if ($expected === '' || $token === '') {
            return false;
        }
        return hash_equals($expected, $token);
    }

    public static function requireCsrfOrFail(bool $asJson = false): void
    {
        if (self::verifyCsrf()) {
            return;
        }
        if ($asJson) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            /* Renvoie le jeton courant pour retry AJAX (session GC Hostinger / remember). */
            echo json_encode(array(
                'success' => false,
                'csrf_invalid' => true,
                'csrf' => self::csrfToken(),
                'message' => 'Jeton de sécurité invalide. Rechargez la page.',
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $_SESSION['pf_login_error'] = 'Jeton de sécurité invalide. Rechargez la page puis réessayez.';
        header('Cache-Control: no-store');
        header('Location: /admin', true, 303);
        exit;
    }

    public static function rateLimitPath(): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/admin-login-rate.json';
    }

    /**
     * @return array{ok:bool,retry_after:int,message:string}
     */
    public static function checkLoginRateLimit(): array
    {
        $ip = self::clientIp();
        $path = self::rateLimitPath();
        $data = array();
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw)) {
                $data = $raw;
            }
        }
        $now = time();
        $row = (isset($data[$ip]) && is_array($data[$ip])) ? $data[$ip] : array();
        $lockedUntil = (int) ($row['locked_until'] ?? 0);
        if ($lockedUntil > $now) {
            $wait = $lockedUntil - $now;
            return array(
                'ok' => false,
                'retry_after' => $wait,
                'message' => 'Trop de tentatives. Réessayez dans ' . max(1, (int) ceil($wait / 60)) . ' min.',
            );
        }
        $windowStart = (int) ($row['window_start'] ?? 0);
        $attempts = (int) ($row['attempts'] ?? 0);
        if ($windowStart > 0 && ($now - $windowStart) > self::LOGIN_WINDOW_SECONDS) {
            $attempts = 0;
            $windowStart = $now;
        }
        if ($attempts >= self::LOGIN_MAX_ATTEMPTS) {
            $data[$ip] = array(
                'attempts' => $attempts,
                'window_start' => $windowStart ?: $now,
                'locked_until' => $now + self::LOGIN_LOCK_SECONDS,
            );
            @file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
            return array(
                'ok' => false,
                'retry_after' => self::LOGIN_LOCK_SECONDS,
                'message' => 'Trop de tentatives. Compte temporairement verrouillé 15 minutes.',
            );
        }
        return array('ok' => true, 'retry_after' => 0, 'message' => '');
    }

    public static function registerLoginFailure(): void
    {
        $ip = self::clientIp();
        $path = self::rateLimitPath();
        $data = array();
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw)) {
                $data = $raw;
            }
        }
        $now = time();
        $row = (isset($data[$ip]) && is_array($data[$ip])) ? $data[$ip] : array();
        $windowStart = (int) ($row['window_start'] ?? $now);
        $attempts = (int) ($row['attempts'] ?? 0);
        if (($now - $windowStart) > self::LOGIN_WINDOW_SECONDS) {
            $windowStart = $now;
            $attempts = 0;
        }
        $attempts++;
        $lockedUntil = (int) ($row['locked_until'] ?? 0);
        if ($attempts >= self::LOGIN_MAX_ATTEMPTS) {
            $lockedUntil = $now + self::LOGIN_LOCK_SECONDS;
        }
        $data[$ip] = array(
            'attempts' => $attempts,
            'window_start' => $windowStart,
            'locked_until' => $lockedUntil,
            'last_fail_at' => date('c'),
        );
        /* Purge entrées > 24 h */
        foreach ($data as $k => $v) {
            if (!is_array($v)) {
                unset($data[$k]);
                continue;
            }
            $ws = (int) ($v['window_start'] ?? 0);
            $lu = (int) ($v['locked_until'] ?? 0);
            if ($ws < ($now - 86400) && $lu < $now) {
                unset($data[$k]);
            }
        }
        @file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    public static function clearLoginRateLimit(): void
    {
        $ip = self::clientIp();
        $path = self::rateLimitPath();
        if (!is_file($path)) {
            return;
        }
        $data = json_decode((string) @file_get_contents($path), true);
        if (!is_array($data) || !isset($data[$ip])) {
            return;
        }
        unset($data[$ip]);
        @file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    public static function onSuccessfulLogin(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        $_SESSION['pf_admin_last_activity'] = time();
        $_SESSION['pf_admin_login_at'] = date('c');
        $_SESSION['pf_admin_login_ip'] = self::clientIp();
        self::clearLoginRateLimit();
        self::refreshSessionCookie();
        /* issueRememberToken() après peuplement des champs user (voir admin.php) */
    }

    public static function rememberDir(): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated/admin-remember';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** Cookie longue durée pour survivre au GC session Hostinger / F5 */
    public static function issueRememberToken(): void
    {
        if (empty($_SESSION['pf_admin_msg'])) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        $payload = [
            'user_id' => (string) ($_SESSION['pf_admin_user_id'] ?? 'owner'),
            'name' => (string) ($_SESSION['pf_admin_name'] ?? 'Admin'),
            'role' => (string) ($_SESSION['pf_admin_role'] ?? ''),
            'email' => (string) ($_SESSION['pf_admin_email'] ?? ''),
            'phone' => (string) ($_SESSION['pf_admin_phone'] ?? ''),
            'access' => (string) ($_SESSION['pf_admin_access'] ?? 'full'),
            'is_owner' => !empty($_SESSION['pf_admin_is_owner']),
            /* Persiste le CSRF pour survivre au GC session Hostinger */
            'csrf' => self::csrfToken(),
            'exp' => time() + (60 * 60 * 24 * 365 * 10),
            'created' => time(),
        ];
        @file_put_contents(
            self::rememberDir() . '/' . $token . '.json',
            json_encode($payload, JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        self::setRememberCookie($token);
        $_SESSION['pf_admin_remember'] = $token;
    }

    /** Met à jour le CSRF dans le fichier remember actuel (sans nouveau cookie). */
    public static function syncRememberCsrf(): void
    {
        if (empty($_SESSION['pf_admin_msg'])) {
            return;
        }
        $tok = (string) ($_COOKIE['pf_admin_remember'] ?? ($_SESSION['pf_admin_remember'] ?? ''));
        if ($tok === '' || !preg_match('/^[a-f0-9]{64}$/', $tok)) {
            self::issueRememberToken();
            return;
        }
        $path = self::rememberDir() . '/' . $tok . '.json';
        if (!is_file($path)) {
            self::issueRememberToken();
            return;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            self::issueRememberToken();
            return;
        }
        $current = self::csrfToken();
        $saved = trim((string) ($raw['csrf'] ?? ''));
        /* Évite d’écrire à chaque AJAX : seulement si CSRF manquant / différent */
        if ($saved === $current) {
            return;
        }
        $raw['csrf'] = $current;
        $raw['exp'] = time() + (60 * 60 * 24 * 365 * 10);
        @file_put_contents($path, json_encode($raw, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public static function setRememberCookie(string $token): void
    {
        if (headers_sent()) {
            return;
        }
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $life = 60 * 60 * 24 * 365 * 10;
        setcookie('pf_admin_remember', $token, [
            'expires' => time() + $life,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function clearRememberCookie(): void
    {
        $tok = (string) ($_COOKIE['pf_admin_remember'] ?? ($_SESSION['pf_admin_remember'] ?? ''));
        if ($tok !== '' && preg_match('/^[a-f0-9]{64}$/', $tok)) {
            @unlink(self::rememberDir() . '/' . $tok . '.json');
        }
        if (!headers_sent()) {
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
                || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
            setcookie('pf_admin_remember', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        unset($_SESSION['pf_admin_remember'], $_COOKIE['pf_admin_remember']);
    }

    /** Restaure la session admin depuis le cookie remember (F5 / GC session) */
    public static function tryRestoreFromRememberCookie(): bool
    {
        if (!empty($_SESSION['pf_admin_msg'])) {
            /* Renouveler le jeton périodiquement + sync CSRF */
            $tok = (string) ($_COOKIE['pf_admin_remember'] ?? '');
            if ($tok === '' || !preg_match('/^[a-f0-9]{64}$/', $tok)) {
                self::issueRememberToken();
            } else {
                self::syncRememberCsrf();
            }
            return true;
        }
        $tok = (string) ($_COOKIE['pf_admin_remember'] ?? '');
        if ($tok === '' || !preg_match('/^[a-f0-9]{64}$/', $tok)) {
            return false;
        }
        $path = self::rememberDir() . '/' . $tok . '.json';
        if (!is_file($path)) {
            return false;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw) || (int) ($raw['exp'] ?? 0) < time()) {
            @unlink($path);
            return false;
        }
        $_SESSION['pf_admin_msg'] = true;
        $_SESSION['pf_admin_is_owner'] = !empty($raw['is_owner']);
        $_SESSION['pf_admin_user_id'] = (string) ($raw['user_id'] ?? 'owner');
        $_SESSION['pf_admin_name'] = (string) ($raw['name'] ?? 'Admin');
        $_SESSION['pf_admin_role'] = (string) ($raw['role'] ?? '');
        $_SESSION['pf_admin_email'] = (string) ($raw['email'] ?? '');
        $_SESSION['pf_admin_phone'] = (string) ($raw['phone'] ?? '');
        $_SESSION['pf_admin_access'] = (string) ($raw['access'] ?? 'full');
        $_SESSION['pf_admin_last_activity'] = time();
        $_SESSION['pf_admin_remember'] = $tok;
        /* Restaure le même CSRF que la page déjà ouverte (évite « jeton invalide ») */
        $savedCsrf = trim((string) ($raw['csrf'] ?? ''));
        if ($savedCsrf !== '' && preg_match('/^[a-f0-9]{64}$/', $savedCsrf)) {
            $_SESSION[self::CSRF_KEY] = $savedCsrf;
        }
        self::refreshSessionCookie();
        return true;
    }

    public static function destroyAdminSession(): void
    {
        self::clearRememberCookie();
        $keys = array(
            'pf_admin_msg', 'pf_welcome', 'pf_welcome_once', 'pf_pending_admin_login_notify',
            'pf_admin_otp_challenge', 'pf_admin_otp_email_masked', 'pf_admin_otp_identity',
            'pf_admin_pending_user', 'pf_last_login', 'pf_admin_is_owner', 'pf_admin_user_id',
            'pf_admin_name', 'pf_admin_role', 'pf_admin_email', 'pf_admin_phone', 'pf_admin_access',
            'pf_admin_last_activity', 'pf_admin_login_at', 'pf_admin_login_ip', 'pf_admin_remember',
        );
        foreach ($keys as $k) {
            unset($_SESSION[$k]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
    }
}
