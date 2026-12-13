<?php
if (class_exists('PfAdminSecurity', false)) {
    return;
}

class PfAdminSecurity
{
    public static function boot(): void {}
    public static function tryRestoreFromRememberCookie(): void
    {
        if (!empty($_SESSION['pf_admin_msg'])) {
            return;
        }
        $raw = (string) ($_COOKIE['pf_admin_keep'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $raw)) {
            return;
        }
        $hash = hash('sha256', $raw);
        $now = time();
        foreach (self::load() as $row) {
            if (!is_array($row) || (int) ($row['exp'] ?? 0) <= $now) {
                continue;
            }
            if (!hash_equals((string) ($row['hash'] ?? ''), $hash)) {
                continue;
            }
            $user = is_array($row['user'] ?? null) ? $row['user'] : array();
            $_SESSION['pf_admin_msg'] = true;
            $_SESSION['pf_admin_is_owner'] = !empty($user['is_owner']);
            $_SESSION['pf_admin_user_id'] = (string) ($user['id'] ?? 'owner');
            $_SESSION['pf_admin_name'] = (string) ($user['name'] ?? 'Administrateur');
            $_SESSION['pf_admin_role'] = (string) ($user['role'] ?? '');
            $_SESSION['pf_admin_email'] = (string) ($user['email'] ?? '');
            $_SESSION['pf_admin_phone'] = (string) ($user['phone'] ?? '');
            $_SESSION['pf_admin_access'] = (string) ($user['access'] ?? 'full');
            if (!empty($user['last_login'])) {
                $_SESSION['pf_last_login'] = (string) $user['last_login'];
            }
            return;
        }
        self::cookie('pf_admin_keep', '', time() - 42000);
    }

    public static function destroyAdminSession(): void
    {
        self::forgetKeep();
        $_SESSION = array();
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::cookie(session_name(), '', time() - 42000);
            session_destroy();
        }
    }
    public static function csrfToken(): string
    {
        if (empty($_SESSION['pf_csrf'])) {
            $_SESSION['pf_csrf'] = bin2hex(random_bytes(16));
        }
        return (string) $_SESSION['pf_csrf'];
    }
    public static function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . htmlspecialchars(self::csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
    }
    public static function requireCsrfOrFail($strict = false): void
    {
        $got = (string) ($_POST['csrf'] ?? '');
        $ok = $got !== '' && hash_equals(self::csrfToken(), $got);
        if (!$ok && $strict) {
            http_response_code(400);
            exit;
        }
    }
    public static function checkLoginRateLimit(): array
    {
        return array('ok' => true, 'message' => '');
    }
    public static function registerLoginFailure(): void {}
    public static function onSuccessfulLogin(): void {}
    public static function issueRememberToken(): void
    {
        if (empty($_SESSION['pf_admin_msg'])) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        $rows = self::load();
        $rows[] = array(
            'hash' => hash('sha256', $token),
            'exp' => time() + self::life(),
            'user' => array(
                'is_owner' => !empty($_SESSION['pf_admin_is_owner']),
                'id' => (string) ($_SESSION['pf_admin_user_id'] ?? 'owner'),
                'name' => (string) ($_SESSION['pf_admin_name'] ?? 'Administrateur'),
                'role' => (string) ($_SESSION['pf_admin_role'] ?? ''),
                'email' => (string) ($_SESSION['pf_admin_email'] ?? ''),
                'phone' => (string) ($_SESSION['pf_admin_phone'] ?? ''),
                'access' => (string) ($_SESSION['pf_admin_access'] ?? 'full'),
                'last_login' => (string) ($_SESSION['pf_last_login'] ?? ''),
            ),
        );
        self::save($rows);
        self::cookie('pf_admin_keep', $token, time() + self::life());
        $_COOKIE['pf_admin_keep'] = $token;
        self::refreshSessionCookie();
    }

    public static function holdSession(): void
    {
        if (empty($_SESSION['pf_admin_msg'])) {
            return;
        }
        self::refreshSessionCookie();
        $raw = (string) ($_COOKIE['pf_admin_keep'] ?? '');
        if (preg_match('/^[a-f0-9]{64}$/', $raw) && self::touch($raw)) {
            self::cookie('pf_admin_keep', $raw, time() + self::life());
            return;
        }
        self::issueRememberToken();
    }

    private static function life(): int
    {
        return 60 * 60 * 24 * 365 * 10;
    }

    private static function https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    }

    private static function cookie(string $name, string $value, int $expires): void
    {
        setcookie($name, $value, array(
            'expires' => $expires,
            'path' => '/',
            'secure' => self::https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ));
    }

    private static function refreshSessionCookie(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || session_id() === '') {
            return;
        }
        self::cookie(session_name(), session_id(), time() + self::life());
    }

    private static function storePath(): string
    {
        $dir = dirname(__DIR__) . '/data';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/auth.json';
    }

    private static function load(): array
    {
        $file = self::storePath();
        if (!is_file($file)) {
            return array();
        }
        $raw = json_decode((string) @file_get_contents($file), true);
        return is_array($raw) ? $raw : array();
    }

    private static function save(array $rows): void
    {
        $now = time();
        $keep = array();
        foreach ($rows as $row) {
            if (!is_array($row) || (int) ($row['exp'] ?? 0) <= $now) {
                continue;
            }
            $keep[] = $row;
        }
        @file_put_contents(self::storePath(), json_encode(array_values($keep), JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private static function touch(string $token): bool
    {
        $hash = hash('sha256', $token);
        $rows = self::load();
        $ok = false;
        foreach ($rows as $i => $row) {
            if (!is_array($row) || !hash_equals((string) ($row['hash'] ?? ''), $hash)) {
                continue;
            }
            $rows[$i]['exp'] = time() + self::life();
            $ok = true;
            break;
        }
        if ($ok) {
            self::save($rows);
        }
        return $ok;
    }

    private static function forgetKeep(): void
    {
        $raw = (string) ($_COOKIE['pf_admin_keep'] ?? '');
        if (preg_match('/^[a-f0-9]{64}$/', $raw)) {
            $hash = hash('sha256', $raw);
            $left = array();
            foreach (self::load() as $row) {
                if (!is_array($row) || !hash_equals((string) ($row['hash'] ?? ''), $hash)) {
                    $left[] = $row;
                }
            }
            self::save($left);
        }
        self::cookie('pf_admin_keep', '', time() - 42000);
        unset($_COOKIE['pf_admin_keep']);
    }
    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }
}
