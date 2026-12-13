<?php
/**
 * Comptes espace utilisateur — SQLite (défaut) ou MySQL si config db est complète.
 * Mots de passe : password_hash (Argon2id si dispo, sinon bcrypt).
 */

class PfEspaceUsers
{
    public const PENDING_TTL = 1800;
    public const RESET_TTL = 3600;
    public const SESSION_UID = 'pf_espace_uid';
    public const SESSION_NOM = 'pf_espace_nom';
    public const SESSION_EMAIL = 'pf_espace_email';
    public const SESSION_CSRF = 'pf_espace_csrf';
    public const COOKIE_REMEMBER = 'pf_espace_remember';
    public const SESSION_LIFE = 315360000; /* 10 ans */
    public const MSG_EMAIL_TAKEN = 'Cette adresse a déjà un compte. Veuillez vous connecter, ou changer votre e-mail.';

    /** @var PDO|null */
    private static $pdo = null;

    public static function cfg(): array
    {
        $file = dirname(__DIR__) . '/config/config.php';
        if (is_file($file)) {
            try {
                $c = require $file;
                if (is_array($c)) {
                    return $c;
                }
            } catch (Throwable $e) {
                // défaut
            }
        }
        return [];
    }

    public static function generatedDir(): string
    {
        $cfg = self::cfg();
        $dir = dirname(__DIR__) . '/generated';
        if (!empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $deny = $dir . '/.htaccess';
        if (!is_file($deny)) {
            @file_put_contents($deny, "Require all denied\nDeny from all\n");
        }
        return $dir;
    }

    public static function db(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $cfg = self::cfg();
        $db = isset($cfg['db']) && is_array($cfg['db']) ? $cfg['db'] : [];
        $driver = strtolower(trim((string) ($db['driver'] ?? 'sqlite')));
        $name = trim((string) ($db['name'] ?? ($db['dbname'] ?? '')));
        $user = trim((string) ($db['user'] ?? ($db['username'] ?? '')));
        $pass = (string) ($db['pass'] ?? ($db['password'] ?? ''));
        $host = trim((string) ($db['host'] ?? 'localhost'));

        if ($driver === 'mysql' && $name !== '' && $user !== '') {
            $dsn = 'mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4';
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } else {
            $path = self::generatedDir() . '/espace-users.sqlite';
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        }
        self::ensureSchema($pdo);
        self::$pdo = $pdo;
        return $pdo;
    }

    private static function isMysql(PDO $pdo): bool
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    private static function ensureSchema(PDO $pdo): void
    {
        if (self::isMysql($pdo)) {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS pf_espace_users (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    nom VARCHAR(120) NOT NULL,
                    email VARCHAR(190) NOT NULL,
                    telephone VARCHAR(40) DEFAULT NULL,
                    password_hash VARCHAR(255) NOT NULL,
                    email_verified_at DATETIME DEFAULT NULL,
                    last_login_at DATETIME DEFAULT NULL,
                    created_at DATETIME NOT NULL,
                    oauth_provider VARCHAR(32) DEFAULT NULL,
                    oauth_id VARCHAR(190) DEFAULT NULL,
                    PRIMARY KEY (id),
                    UNIQUE KEY uq_espace_email (email)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS pf_espace_pending (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    purpose VARCHAR(16) NOT NULL,
                    email VARCHAR(190) NOT NULL,
                    nom VARCHAR(120) DEFAULT NULL,
                    telephone VARCHAR(40) DEFAULT NULL,
                    password_hash VARCHAR(255) DEFAULT NULL,
                    user_id INT UNSIGNED DEFAULT NULL,
                    created_at DATETIME NOT NULL,
                    expires_at DATETIME NOT NULL,
                    PRIMARY KEY (id),
                    KEY idx_espace_pending_email (email)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS pf_espace_reset (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    user_id INT UNSIGNED NOT NULL,
                    token_hash CHAR(64) NOT NULL,
                    expires_at DATETIME NOT NULL,
                    used_at DATETIME DEFAULT NULL,
                    created_at DATETIME NOT NULL,
                    PRIMARY KEY (id),
                    KEY idx_espace_reset_hash (token_hash)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
            self::ensureOauthColumns($pdo);
            return;
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS pf_espace_users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                telephone TEXT,
                password_hash TEXT NOT NULL,
                email_verified_at TEXT,
                last_login_at TEXT,
                created_at TEXT NOT NULL,
                oauth_provider TEXT,
                oauth_id TEXT
            )'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS pf_espace_pending (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                purpose TEXT NOT NULL,
                email TEXT NOT NULL,
                nom TEXT,
                telephone TEXT,
                password_hash TEXT,
                user_id INTEGER,
                created_at TEXT NOT NULL,
                expires_at TEXT NOT NULL
            )'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS pf_espace_reset (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                token_hash TEXT NOT NULL,
                expires_at TEXT NOT NULL,
                used_at TEXT,
                created_at TEXT NOT NULL
            )'
        );
        self::ensureOauthColumns($pdo);
    }

    private static function ensureOauthColumns(PDO $pdo): void
    {
        try {
            $pdo->query('SELECT oauth_provider FROM pf_espace_users LIMIT 1');
            return;
        } catch (Throwable $e) {
        }
        $mysql = self::isMysql($pdo);
        try {
            $pdo->exec($mysql
                ? 'ALTER TABLE pf_espace_users ADD COLUMN oauth_provider VARCHAR(32) DEFAULT NULL'
                : 'ALTER TABLE pf_espace_users ADD COLUMN oauth_provider TEXT');
        } catch (Throwable $e) {
        }
        try {
            $pdo->exec($mysql
                ? 'ALTER TABLE pf_espace_users ADD COLUMN oauth_id VARCHAR(190) DEFAULT NULL'
                : 'ALTER TABLE pf_espace_users ADD COLUMN oauth_id TEXT');
        } catch (Throwable $e) {
        }
    }

    public static function hashPassword(string $plain): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($plain, PASSWORD_ARGON2ID);
        }
        return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function composePhone(string $number, string $dial = '+243'): string
    {
        $dial = preg_replace('/[^\d+]/', '', $dial);
        if ($dial === '' || strpos($dial, '+') !== 0) {
            $dial = '+243';
        }
        $number = trim($number);
        if ($number === '') {
            return '';
        }
        if (strpos($number, '+') === 0) {
            return preg_replace('/[^\d+]/', '', $number);
        }
        $digits = preg_replace('/\D/', '', $number);
        $digits = ltrim((string) $digits, '0');
        return $digits === '' ? '' : ($dial . $digits);
    }

    public static function passwordRules(): string
    {
        return 'Au moins 8 caractères, une majuscule, un chiffre et un symbole (@ _ / ! # $ % & * …).';
    }

    public static function assertStrongPassword(string $password): void
    {
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('Le mot de passe doit contenir au moins 8 caractères.');
        }
        if (!preg_match('/[A-Z]/', $password)) {
            throw new InvalidArgumentException('Ajoutez au moins une lettre majuscule.');
        }
        if (!preg_match('/[0-9]/', $password)) {
            throw new InvalidArgumentException('Ajoutez au moins un chiffre.');
        }
        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            throw new InvalidArgumentException('Ajoutez au moins un symbole (@, _, /, !, #, etc.).');
        }
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION[self::SESSION_CSRF]) || !is_string($_SESSION[self::SESSION_CSRF])) {
            $_SESSION[self::SESSION_CSRF] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION[self::SESSION_CSRF];
    }

    public static function csrfCheck(string $token): bool
    {
        $want = (string) ($_SESSION[self::SESSION_CSRF] ?? '');
        return $want !== '' && hash_equals($want, $token);
    }

    public const SESSION_DELETE_CONSENT = 'pf_espace_delete_consent';
    public const SESSION_DELETE_CHALLENGE = 'pf_espace_delete_challenge';

    public static function bootSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $life = self::SESSION_LIFE;
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
                || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
            @session_set_cookie_params(array(
                'lifetime' => $life,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ));
            @ini_set('session.gc_maxlifetime', (string) $life);
            @ini_set('session.cookie_lifetime', (string) $life);
            @ini_set('session.use_only_cookies', '1');
            @session_start();
        }
        self::restoreRemember();
    }

    public static function currentUser(): ?array
    {
        $id = (int) ($_SESSION[self::SESSION_UID] ?? 0);
        if ($id < 1) {
            self::restoreRemember();
            $id = (int) ($_SESSION[self::SESSION_UID] ?? 0);
        }
        if ($id < 1) {
            return null;
        }
        return self::findById($id);
    }

    public static function findById(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }
        try {
            $st = self::db()->prepare(
                'SELECT id, nom, email, telephone, oauth_provider, oauth_id, email_verified_at, last_login_at, created_at
                 FROM pf_espace_users WHERE id = ? LIMIT 1'
            );
            $st->execute([$id]);
            $row = $st->fetch();
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            $st = self::db()->prepare('SELECT id, nom, email, telephone FROM pf_espace_users WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $row = $st->fetch();
            return is_array($row) ? $row : null;
        }
    }

    /** @return array{id:int,nom:string,email:string,telephone:?string,oauth_provider:?string,has_photo:bool,created_at?:string} */
    public static function toPublicUser(array $user): array
    {
        return [
            'id' => (int) ($user['id'] ?? 0),
            'nom' => (string) ($user['nom'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'telephone' => isset($user['telephone']) ? (string) $user['telephone'] : null,
            'oauth_provider' => isset($user['oauth_provider']) && (string) $user['oauth_provider'] !== ''
                ? (string) $user['oauth_provider']
                : null,
            'has_photo' => self::hasPhoto((int) ($user['id'] ?? 0)),
            'created_at' => isset($user['created_at']) ? (string) $user['created_at'] : null,
            'last_login_at' => isset($user['last_login_at']) ? (string) $user['last_login_at'] : null,
            'email_verified_at' => isset($user['email_verified_at']) ? (string) $user['email_verified_at'] : null,
        ];
    }

    public static function loginSession(array $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::SESSION_UID] = (int) $user['id'];
        $_SESSION[self::SESSION_NOM] = (string) ($user['nom'] ?? '');
        $_SESSION[self::SESSION_EMAIL] = (string) ($user['email'] ?? '');
        $_SESSION[self::SESSION_CSRF] = bin2hex(random_bytes(32));
        $st = self::db()->prepare('UPDATE pf_espace_users SET last_login_at = ? WHERE id = ?');
        $st->execute([date('Y-m-d H:i:s'), (int) $user['id']]);
        self::refreshSessionCookie();
        self::issueRemember((int) $user['id']);
    }

    public static function logout(): void
    {
        $uid = (int) ($_SESSION[self::SESSION_UID] ?? 0);
        self::clearRemember($uid);
        unset($_SESSION[self::SESSION_UID], $_SESSION[self::SESSION_NOM], $_SESSION[self::SESSION_EMAIL]);
        $_SESSION[self::SESSION_CSRF] = bin2hex(random_bytes(32));
    }

    private static function cookieSecure(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    }

    private static function rememberDir(): string
    {
        $dir = self::generatedDir() . '/espace-remember';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    private static function refreshSessionCookie(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $sid = session_id();
        if (!is_string($sid) || $sid === '') {
            return;
        }
        @setcookie(session_name(), $sid, array(
            'expires' => time() + self::SESSION_LIFE,
            'path' => '/',
            'secure' => self::cookieSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ));
    }

    public static function issueRemember(int $userId): void
    {
        if ($userId < 1) {
            return;
        }
        $raw = bin2hex(random_bytes(32));
        $file = self::rememberDir() . '/' . $userId . '.json';
        @file_put_contents($file, json_encode(array(
            'hash' => hash('sha256', $raw),
            'exp' => time() + self::SESSION_LIFE,
        ), JSON_UNESCAPED_UNICODE));
        @setcookie(self::COOKIE_REMEMBER, $userId . '.' . $raw, array(
            'expires' => time() + self::SESSION_LIFE,
            'path' => '/',
            'secure' => self::cookieSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ));
    }

    public static function clearRemember(int $userId = 0): void
    {
        if ($userId < 1) {
            $ck = (string) ($_COOKIE[self::COOKIE_REMEMBER] ?? '');
            if (preg_match('/^(\d+)\./', $ck, $m)) {
                $userId = (int) $m[1];
            }
        }
        if ($userId > 0) {
            $file = self::rememberDir() . '/' . $userId . '.json';
            if (is_file($file)) {
                @unlink($file);
            }
        }
        @setcookie(self::COOKIE_REMEMBER, '', array(
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => self::cookieSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ));
        unset($_COOKIE[self::COOKIE_REMEMBER]);
    }

    public static function restoreRemember(): void
    {
        if ((int) ($_SESSION[self::SESSION_UID] ?? 0) > 0) {
            return;
        }
        $ck = (string) ($_COOKIE[self::COOKIE_REMEMBER] ?? '');
        if (!preg_match('/^(\d+)\.([a-f0-9]{32,})$/i', $ck, $m)) {
            return;
        }
        $uid = (int) $m[1];
        $raw = (string) $m[2];
        $file = self::rememberDir() . '/' . $uid . '.json';
        if ($uid < 1 || !is_file($file)) {
            return;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data)) {
            return;
        }
        $hash = (string) ($data['hash'] ?? '');
        $exp = (int) ($data['exp'] ?? 0);
        if ($hash === '' || $exp < time() || !hash_equals($hash, hash('sha256', $raw))) {
            return;
        }
        $user = self::findById($uid);
        if (!$user) {
            return;
        }
        $_SESSION[self::SESSION_UID] = (int) $user['id'];
        $_SESSION[self::SESSION_NOM] = (string) ($user['nom'] ?? '');
        $_SESSION[self::SESSION_EMAIL] = (string) ($user['email'] ?? '');
        if (empty($_SESSION[self::SESSION_CSRF])) {
            $_SESSION[self::SESSION_CSRF] = bin2hex(random_bytes(32));
        }
        self::refreshSessionCookie();
    }

    public static function findByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        $st = self::db()->prepare('SELECT * FROM pf_espace_users WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $row = $st->fetch();
        return is_array($row) ? $row : null;
    }

    /** Statut affiché côté admin (visa / dossiers liés à un e-mail). */
    public static function espaceClientStatusForEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Aucune connexion';
        }
        $user = self::findByEmail($email);
        if (!$user || empty($user['id'])) {
            return 'Aucune connexion';
        }
        return 'Déjà connecté';
    }

    public static function rateLimit(string $bucket, int $max, int $windowSec): bool
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0');
        $key = preg_replace('/[^a-z0-9_\-\.]/', '', strtolower($bucket . '_' . $ip));
        $dir = self::generatedDir() . '/espace-rl';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $path = $dir . '/' . $key . '.json';
        $now = time();
        $hits = [];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $hits = is_array($raw) ? $raw : [];
        }
        $hits = array_values(array_filter($hits, static function ($t) use ($now, $windowSec) {
            return (int) $t > ($now - $windowSec);
        }));
        if (count($hits) >= $max) {
            return false;
        }
        $hits[] = $now;
        @file_put_contents($path, json_encode($hits), LOCK_EX);
        return true;
    }

    public static function purgeExpired(): void
    {
        $now = date('Y-m-d H:i:s');
        self::db()->prepare('DELETE FROM pf_espace_pending WHERE expires_at < ?')->execute([$now]);
        self::db()->prepare('DELETE FROM pf_espace_reset WHERE used_at IS NOT NULL AND expires_at < ?')->execute([$now]);
    }

    /**
     * Inscription immédiate (pas d’OTP). Un e-mail de bienvenue est envoyé.
     * @return array{email:string,nom:string}
     */
    public static function startSignup(string $nom, string $email, string $telephone, string $password, string $password2, string $dial = '+243'): array
    {
        self::purgeExpired();
        $nom = trim($nom);
        $email = strtolower(trim($email));
        $telephone = self::composePhone($telephone, $dial);

        if ($nom === '' || mb_strlen($nom) < 2) {
            throw new InvalidArgumentException('Indiquez votre nom.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Adresse e-mail invalide.');
        }
        self::assertStrongPassword($password);
        if (!hash_equals($password, $password2)) {
            throw new InvalidArgumentException('Les deux mots de passe ne correspondent pas.');
        }
        if (self::findByEmail($email)) {
            throw new InvalidArgumentException(self::MSG_EMAIL_TAKEN);
        }
        if (!self::rateLimit('signup', 8, 900)) {
            throw new RuntimeException('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        $now = date('Y-m-d H:i:s');
        try {
            $ins = self::db()->prepare(
                'INSERT INTO pf_espace_users (nom, email, telephone, password_hash, email_verified_at, created_at)
                 VALUES (?,?,?,?,?,?)'
            );
            $ins->execute([
                $nom,
                $email,
                $telephone !== '' ? $telephone : null,
                self::hashPassword($password),
                $now,
                $now,
            ]);
        } catch (PDOException $e) {
            if ((int) $e->getCode() === 23000 || stripos($e->getMessage(), 'UNIQUE') !== false) {
                throw new InvalidArgumentException(self::MSG_EMAIL_TAKEN);
            }
            throw $e;
        }

        require_once __DIR__ . '/PfMail.php';
        require_once __DIR__ . '/PfMailTemplates.php';
        $tpl = PfMailTemplates::espaceAccountCreated($nom, $email);
        PfMail::sendHtml($email, $nom, $tpl['subject'], $tpl['html']);
        self::notifyAdmin(
            'espace_signup',
            'Nouveau compte espace utilisateur',
            $nom . ' — ' . $email . ($telephone !== '' ? ' · ' . $telephone : ''),
            'espace:signup:' . $email
        );
        if ($telephone !== '' && is_file(__DIR__ . '/PfSmsBlocContacts.php')) {
            require_once __DIR__ . '/PfSmsBlocContacts.php';
            if (class_exists('PfSmsBlocContacts', false)) {
                PfSmsBlocContacts::captureContact($nom, $telephone, '', 'Utilisateur');
            }
        }

        return ['email' => $email, 'nom' => $nom];
    }

    /**
     * Crée une ligne pending login + émet un OTP (SMS ou e-mail).
     *
     * @return array{challenge_id:string,expires_in:int,email_masked:string,otp_channel:string,phone_masked?:string}
     */
    public static function beginPendingLoginOtp(array $user, string $preferChannel = 'email', bool $sendNow = true): array
    {
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('E-mail invalide.');
        }
        $pdo = self::db();
        $st = $pdo->prepare(
            'INSERT INTO pf_espace_pending (purpose, email, nom, user_id, created_at, expires_at)
             VALUES (?,?,?,?,?,?)'
        );
        $st->execute([
            'login',
            $email,
            (string) ($user['nom'] ?? ''),
            (int) ($user['id'] ?? 0),
            date('Y-m-d H:i:s'),
            date('Y-m-d H:i:s', time() + self::PENDING_TTL),
        ]);
        $pendingId = (int) $pdo->lastInsertId();

        require_once __DIR__ . '/PfOtp.php';
        $preferChannel = strtolower(trim($preferChannel)) === 'sms' ? 'sms' : 'email';
        $phone = trim((string) ($user['telephone'] ?? ''));
        $phoneDigits = preg_replace('/\D/', '', $phone) ?: '';

        if ($preferChannel === 'sms' && strlen($phoneDigits) >= 8) {
            try {
                return PfOtp::issueAndSend(
                    'espace',
                    'login_' . $pendingId,
                    $email,
                    (string) ($user['nom'] ?? ''),
                    'sms',
                    $phone,
                    $sendNow
                );
            } catch (Throwable $e) {
                /* SMS indisponible → e-mail (téléphone conservé pour bascule WhatsApp) */
            }
        }

        return PfOtp::issueAndSend(
            'espace',
            'login_' . $pendingId,
            $email,
            (string) ($user['nom'] ?? ''),
            'email',
            $phone,
            $sendNow
        );
    }

    /**
     * @return array{challenge_id:string,expires_in:int,email_masked:string,otp_channel:string,phone_masked?:string}
     */
    public static function startLogin(string $email, string $password): array
    {
        self::purgeExpired();
        $email = strtolower(trim($email));
        if (!self::rateLimit('login', 12, 900)) {
            throw new RuntimeException('Trop de tentatives. Réessayez dans quelques minutes.');
        }
        $user = self::findByEmail($email);
        $dummy = '$2y$12$abcdefghijklmnopqrstuvABCDEFGHIJKLMNOPQRSTUV';
        $hash = is_array($user) ? (string) $user['password_hash'] : $dummy;
        $ok = password_verify($password, $hash);
        if (!$ok || !is_array($user)) {
            throw new InvalidArgumentException('E-mail ou mot de passe incorrect.');
        }

        /* Connexion classique → OTP SMS si téléphone présent, sinon e-mail */
        return self::beginPendingLoginOtp($user, 'sms');
    }

    /**
     * Fallback connexion OTP SMS → e-mail (même pending login).
     *
     * @return array{challenge_id:string,expires_in:int,email_masked:string,otp_channel:string,phone_masked?:string}
     */
    public static function loginOtpFallbackEmail(string $challengeId): array
    {
        if (!self::rateLimit('login_otp_fallback_email', 6, 900)) {
            throw new RuntimeException('Trop de demandes. Réessayez plus tard.');
        }
        require_once __DIR__ . '/PfOtp.php';
        $challengeId = preg_replace('/[^a-f0-9]/', '', strtolower($challengeId));
        if (strlen($challengeId) < 16) {
            throw new InvalidArgumentException('Session OTP introuvable. Recommencez la connexion.');
        }
        $path = PfOtp::generatedDir() . '/' . $challengeId . '.json';
        if (!is_file($path)) {
            throw new InvalidArgumentException('Session OTP introuvable. Recommencez la connexion.');
        }
        $row = json_decode((string) @file_get_contents($path), true);
        if (!is_array($row) || (string) ($row['scope'] ?? '') !== 'espace') {
            throw new InvalidArgumentException('Défi OTP invalide.');
        }
        $identity = (string) ($row['identity'] ?? '');
        if (!preg_match('/^login_\d+$/', $identity)) {
            throw new InvalidArgumentException('Ce code ne peut pas être basculé vers l’e-mail.');
        }
        $channel = PfOtp::normalizeChannel((string) ($row['channel'] ?? 'email'));
        if ($channel === 'email') {
            return PfOtp::resend($challengeId);
        }
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Adresse e-mail invalide pour l’OTP.');
        }

        return PfOtp::resendAs($challengeId, 'email');
    }

    /**
     * Fallback connexion OTP → WhatsApp Unipile (même pending login).
     *
     * @return array{challenge_id:string,expires_in:int,email_masked:string,otp_channel:string,phone_masked?:string}
     */
    public static function loginOtpFallbackWhatsapp(string $challengeId): array
    {
        if (!self::rateLimit('login_otp_fallback_wa', 6, 900)) {
            throw new RuntimeException('Trop de demandes. Réessayez plus tard.');
        }
        require_once __DIR__ . '/PfOtp.php';
        $challengeId = preg_replace('/[^a-f0-9]/', '', strtolower($challengeId));
        if (strlen($challengeId) < 16) {
            throw new InvalidArgumentException('Session OTP introuvable. Recommencez la connexion.');
        }
        $path = PfOtp::generatedDir() . '/' . $challengeId . '.json';
        if (!is_file($path)) {
            throw new InvalidArgumentException('Session OTP introuvable. Recommencez la connexion.');
        }
        $row = json_decode((string) @file_get_contents($path), true);
        if (!is_array($row) || (string) ($row['scope'] ?? '') !== 'espace') {
            throw new InvalidArgumentException('Défi OTP invalide.');
        }
        $identity = (string) ($row['identity'] ?? '');
        if (!preg_match('/^login_\d+$/', $identity)) {
            throw new InvalidArgumentException('Ce code ne peut pas être basculé vers WhatsApp.');
        }
        $channel = PfOtp::normalizeChannel((string) ($row['channel'] ?? 'email'));
        if ($channel === 'whatsapp') {
            return PfOtp::resend($challengeId);
        }
        $phone = trim((string) ($row['phone'] ?? ''));
        $phoneDigits = preg_replace('/\D/', '', $phone) ?: '';
        if (strlen($phoneDigits) < 8) {
            throw new InvalidArgumentException('Aucun numéro de téléphone enregistré pour WhatsApp.');
        }

        return PfOtp::resendAs($challengeId, 'whatsapp');
    }

    /**
     * Fallback connexion OTP → SMS Infobip (même numéro que WhatsApp).
     *
     * @return array{challenge_id:string,expires_in:int,email_masked:string,otp_channel:string,phone_masked?:string}
     */
    public static function loginOtpFallbackSms(string $challengeId): array
    {
        if (!self::rateLimit('login_otp_fallback_sms', 6, 900)) {
            throw new RuntimeException('Trop de demandes. Réessayez plus tard.');
        }
        require_once __DIR__ . '/PfOtp.php';
        $challengeId = preg_replace('/[^a-f0-9]/', '', strtolower($challengeId));
        if (strlen($challengeId) < 16) {
            throw new InvalidArgumentException('Session OTP introuvable. Recommencez la connexion.');
        }
        $path = PfOtp::generatedDir() . '/' . $challengeId . '.json';
        if (!is_file($path)) {
            throw new InvalidArgumentException('Session OTP introuvable. Recommencez la connexion.');
        }
        $row = json_decode((string) @file_get_contents($path), true);
        if (!is_array($row) || (string) ($row['scope'] ?? '') !== 'espace') {
            throw new InvalidArgumentException('Défi OTP invalide.');
        }
        $identity = (string) ($row['identity'] ?? '');
        if (!preg_match('/^login_\d+$/', $identity)) {
            throw new InvalidArgumentException('Ce code ne peut pas être basculé vers SMS.');
        }
        $channel = PfOtp::normalizeChannel((string) ($row['channel'] ?? 'email'));
        if ($channel === 'sms') {
            return PfOtp::resend($challengeId);
        }
        $phone = trim((string) ($row['phone'] ?? ''));
        $phoneDigits = preg_replace('/\D/', '', $phone) ?: '';
        if (strlen($phoneDigits) < 8) {
            throw new InvalidArgumentException('Aucun numéro de téléphone enregistré pour le SMS.');
        }

        return PfOtp::resendAs($challengeId, 'sms');
    }

    /**
     * @return array{user:array}
     */
    public static function verifyOtp(string $challengeId, string $code): array
    {
        require_once __DIR__ . '/PfOtp.php';
        $challengeId = preg_replace('/[^a-f0-9]/', '', strtolower($challengeId));
        $path = PfOtp::generatedDir() . '/' . $challengeId . '.json';
        if (!is_file($path)) {
            throw new InvalidArgumentException('Code expiré ou introuvable. Demandez un nouveau code.');
        }
        $chal = json_decode((string) @file_get_contents($path), true);
        if (!is_array($chal) || (string) ($chal['scope'] ?? '') !== 'espace') {
            throw new InvalidArgumentException('Défi OTP invalide.');
        }
        $identity = (string) ($chal['identity'] ?? '');
        $r = PfOtp::verify($challengeId, $code, 'espace', $identity);
        if (empty($r['ok'])) {
            throw new InvalidArgumentException((string) $r['message']);
        }
        if (!preg_match('/^login_(\d+)$/', $identity, $m)) {
            throw new InvalidArgumentException('Session de vérification invalide.');
        }
        $purpose = 'login';
        $pendingId = (int) $m[1];
        $st = self::db()->prepare('SELECT * FROM pf_espace_pending WHERE id = ? LIMIT 1');
        $st->execute([$pendingId]);
        $pending = $st->fetch();
        if (!is_array($pending) || (string) $pending['purpose'] !== $purpose) {
            throw new InvalidArgumentException('Inscription ou connexion expirée. Recommencez.');
        }
        if (strtotime((string) $pending['expires_at']) < time()) {
            self::db()->prepare('DELETE FROM pf_espace_pending WHERE id = ?')->execute([$pendingId]);
            throw new InvalidArgumentException('Session expirée. Recommencez.');
        }

        if ($purpose === 'login') {
            $user = self::findByEmail((string) $pending['email']);
            if (!$user) {
                throw new InvalidArgumentException('Compte introuvable.');
            }
        } else {
            throw new InvalidArgumentException('Session de connexion invalide.');
        }
        self::db()->prepare('DELETE FROM pf_espace_pending WHERE id = ?')->execute([$pendingId]);
        self::loginSession($user);
        unset($_SESSION['pf_espace_oauth_challenge'], $_SESSION['pf_espace_oauth_email_masked']);
        self::notifyAdmin(
            'espace_login',
            'Connexion espace utilisateur',
            (string) $user['nom'] . ' — ' . (string) $user['email'],
            'espace:login:' . (string) $user['email'] . ':' . date('YmdHis')
        );
        return ['user' => [
            'id' => (int) $user['id'],
            'nom' => (string) $user['nom'],
            'email' => (string) $user['email'],
            'has_photo' => self::hasPhoto((int) $user['id']),
        ]];
    }

    public static function forgot(string $email): void
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Adresse e-mail invalide.');
        }
        if (!self::rateLimit('forgot', 6, 900)) {
            throw new RuntimeException('Trop de demandes. Réessayez plus tard.');
        }
        $user = self::findByEmail($email);
        if (!$user) {
            return;
        }
        $raw = bin2hex(random_bytes(32));
        $hash = hash('sha256', $raw);
        $st = self::db()->prepare(
            'INSERT INTO pf_espace_reset (user_id, token_hash, expires_at, created_at) VALUES (?,?,?,?)'
        );
        $st->execute([
            (int) $user['id'],
            $hash,
            date('Y-m-d H:i:s', time() + self::RESET_TTL),
            date('Y-m-d H:i:s'),
        ]);
        $url = 'https://paisiblefly.com/utilisateurs.php?from=iframe&view=reset&token=' . $raw;
        require_once __DIR__ . '/PfMail.php';
        require_once __DIR__ . '/PfMailTemplates.php';
        $tpl = PfMailTemplates::espacePasswordReset((string) $user['nom'], $url);
        PfMail::sendHtml(
            (string) $user['email'],
            (string) $user['nom'],
            $tpl['subject'],
            $tpl['html']
        );
    }

    public static function resetPassword(string $token, string $password, string $password2): void
    {
        $token = strtolower(trim($token));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            throw new InvalidArgumentException('Lien de réinitialisation invalide.');
        }
        self::assertStrongPassword($password);
        if (!hash_equals($password, $password2)) {
            throw new InvalidArgumentException('Les deux mots de passe ne correspondent pas.');
        }
        $hash = hash('sha256', $token);
        $st = self::db()->prepare(
            'SELECT * FROM pf_espace_reset WHERE token_hash = ? AND used_at IS NULL LIMIT 1'
        );
        $st->execute([$hash]);
        $row = $st->fetch();
        if (!is_array($row) || strtotime((string) $row['expires_at']) < time()) {
            throw new InvalidArgumentException('Ce lien a expiré. Demandez une nouvelle réinitialisation.');
        }
        $newHash = self::hashPassword($password);
        self::db()->prepare('UPDATE pf_espace_users SET password_hash = ? WHERE id = ?')
            ->execute([$newHash, (int) $row['user_id']]);
        self::db()->prepare('UPDATE pf_espace_reset SET used_at = ? WHERE id = ?')
            ->execute([date('Y-m-d H:i:s'), (int) $row['id']]);
    }

    /**
     * @return array{id:int,nom:string,email:string,has_photo:bool}
     */
    public static function updateProfile(int $userId, string $nom): array
    {
        $nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? '');
        if ($nom === '' || mb_strlen($nom) < 2) {
            throw new InvalidArgumentException('Indiquez un nom de profil valide.');
        }
        if (mb_strlen($nom) > 120) {
            throw new InvalidArgumentException('Nom trop long (120 caractères max).');
        }
        self::db()->prepare('UPDATE pf_espace_users SET nom = ? WHERE id = ?')->execute([$nom, $userId]);
        $st = self::db()->prepare('SELECT id, nom, email FROM pf_espace_users WHERE id = ? LIMIT 1');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!is_array($u)) {
            throw new RuntimeException('Compte introuvable.');
        }
        if (isset($_SESSION['pf_espace_user']) && is_array($_SESSION['pf_espace_user'])) {
            $_SESSION['pf_espace_user']['nom'] = (string) $u['nom'];
        }
        return [
            'id' => (int) $u['id'],
            'nom' => (string) $u['nom'],
            'email' => (string) $u['email'],
            'has_photo' => self::hasPhoto((int) $u['id']),
        ];
    }

    public static function changePassword(int $userId, string $current, string $password, string $password2): void
    {
        $st = self::db()->prepare('SELECT password_hash FROM pf_espace_users WHERE id = ? LIMIT 1');
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!is_array($row)) {
            throw new RuntimeException('Compte introuvable.');
        }
        $hash = (string) ($row['password_hash'] ?? '');
        if ($hash === '' || !password_verify($current, $hash)) {
            throw new InvalidArgumentException('Mot de passe actuel incorrect.');
        }
        self::assertStrongPassword($password);
        if (!hash_equals($password, $password2)) {
            throw new InvalidArgumentException('Les deux mots de passe ne correspondent pas.');
        }
        self::db()->prepare('UPDATE pf_espace_users SET password_hash = ? WHERE id = ?')
            ->execute([self::hashPassword($password), $userId]);
    }

    public static function photosDir(): string
    {
        $dir = self::generatedDir() . '/espace-photos';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $deny = $dir . '/.htaccess';
        if (!is_file($deny)) {
            @file_put_contents($deny, "Require all denied\nDeny from all\n");
        }
        return $dir;
    }

    /** @return array{id:int,nom:string,telephone:string,last_login_at:string}|null */
    public static function matchByPhone(string $digits): ?array
    {
        $digits = preg_replace('/\D+/', '', $digits) ?: '';
        if (strlen($digits) < 8) {
            return null;
        }
        $idx = self::peopleIndex();
        if (isset($idx['exact'][$digits])) {
            return $idx['exact'][$digits];
        }
        $tail = substr($digits, -9);
        return isset($idx['tail'][$tail]) ? $idx['tail'][$tail] : null;
    }

    /** @return array{id:int,nom:string,telephone:string,last_login_at:string}|null */
    public static function matchByName(string $name): ?array
    {
        $name = self::normPersonName($name);
        if ($name === '' || strlen($name) < 3) {
            return null;
        }
        $idx = self::peopleIndex();
        if (isset($idx['name'][$name]) && is_array($idx['name'][$name])) {
            return $idx['name'][$name];
        }
        if (strpos($name, ' ') === false && isset($idx['first'][$name]) && is_array($idx['first'][$name])) {
            return $idx['first'][$name];
        }
        return null;
    }

    /** @return array{exact:array,tail:array,name:array,first:array} */
    private static function peopleIndex(): array
    {
        static $idx = null;
        if (is_array($idx)) {
            return $idx;
        }
        $idx = array('exact' => array(), 'tail' => array(), 'name' => array(), 'first' => array());
        try {
            $rows = self::db()->query('SELECT id, nom, telephone, last_login_at FROM pf_espace_users')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return $idx;
        }
        if (!is_array($rows)) {
            return $idx;
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $pack = array(
                'id' => (int) ($row['id'] ?? 0),
                'nom' => (string) ($row['nom'] ?? ''),
                'telephone' => (string) ($row['telephone'] ?? ''),
                'last_login_at' => (string) ($row['last_login_at'] ?? ''),
            );
            if ($pack['id'] < 1) {
                continue;
            }
            $phone = preg_replace('/\D+/', '', $pack['telephone']) ?: '';
            if (strlen($phone) >= 8) {
                $idx['exact'][$phone] = $pack;
                $idx['tail'][substr($phone, -9)] = $pack;
            }
            $norm = self::normPersonName($pack['nom']);
            if ($norm === '') {
                continue;
            }
            if (array_key_exists($norm, $idx['name'])) {
                $idx['name'][$norm] = null;
            } else {
                $idx['name'][$norm] = $pack;
            }
            $first = strtok($norm, ' ');
            if (is_string($first) && strlen($first) >= 3) {
                if (array_key_exists($first, $idx['first'])) {
                    $idx['first'][$first] = null;
                } else {
                    $idx['first'][$first] = $pack;
                }
            }
        }
        return $idx;
    }

    private static function normPersonName(string $name): string
    {
        $name = trim(function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name));
        $name = strtr($name, array(
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a', 'ù' => 'u', 'û' => 'u',
            'ô' => 'o', 'î' => 'i', 'ï' => 'i', 'ç' => 'c',
        ));
        $name = preg_replace('/[^a-z0-9 ]+/', ' ', $name);
        return trim((string) preg_replace('/\s+/', ' ', (string) $name));
    }

    public static function photoPathForId(int $id): ?string
    {
        if ($id < 1) {
            return null;
        }
        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif'] as $ext) {
            $p = self::photosDir() . '/' . $id . '.' . $ext;
            if (is_file($p)) {
                return $p;
            }
        }
        return null;
    }

    public static function photoPathForEmail(string $email): ?string
    {
        $u = self::findByEmail($email);
        if (!$u) {
            return null;
        }
        return self::photoPathForId((int) $u['id']);
    }

    public static function hasPhoto(int $id): bool
    {
        return self::photoPathForId($id) !== null;
    }

    /**
     * @param array<string,mixed> $file $_FILES['photo']
     */
    public static function savePhoto(int $userId, array $file): string
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('Compte introuvable.');
        }
        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Impossible de lire la photo.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('Fichier invalide.');
        }
        if ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
            throw new InvalidArgumentException('Photo trop lourde (3 Mo max).');
        }
        $info = @getimagesize($tmp);
        if (!is_array($info) || empty($info[2])) {
            throw new InvalidArgumentException('La photo doit être une image JPG, PNG ou WebP.');
        }
        $map = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_GIF => 'gif',
        ];
        if (defined('IMAGETYPE_WEBP')) {
            $map[IMAGETYPE_WEBP] = 'webp';
        }
        $ext = $map[(int) $info[2]] ?? '';
        if ($ext === '') {
            throw new InvalidArgumentException('Format non accepté. Utilisez JPG, PNG, GIF ou WebP.');
        }
        $dir = self::photosDir();
        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif'] as $old) {
            $prev = $dir . '/' . $userId . '.' . $old;
            if (is_file($prev)) {
                @unlink($prev);
            }
        }
        $dest = $dir . '/' . $userId . '.' . $ext;
        if (!@move_uploaded_file($tmp, $dest)) {
            throw new InvalidArgumentException('Enregistrement de la photo impossible.');
        }
        return $dest;
    }

    /**
     * Connexion / création via Google — compte lié/créé, puis OTP e-mail
     * (même adresse Google). La session n’est ouverte qu’après verifyOtp.
     *
     * @param array{email:string,nom?:string,prenom?:string,photo?:string,oauth_id?:string} $profile
     * @return array{otp:array{challenge_id:string,expires_in:int,email_masked:string,otp_channel:string},email:string}
     */
    public static function loginOrCreateFromGoogle(array $profile): array
    {
        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('E-mail Google invalide.');
        }
        $prenom = trim((string) ($profile['prenom'] ?? ''));
        $nomFam = trim((string) ($profile['nom'] ?? ''));
        $nom = trim($prenom . ' ' . $nomFam);
        if ($nom === '') {
            $nom = trim((string) ($profile['name'] ?? ''));
        }
        if ($nom === '') {
            $nom = strtok($email, '@') ?: 'Client';
        }
        $oauthId = trim((string) ($profile['oauth_id'] ?? ''));
        $photoUrl = trim((string) ($profile['photo'] ?? ''));
        $now = date('Y-m-d H:i:s');

        $user = self::findByEmail($email);
        if ($user) {
            try {
                self::db()->prepare(
                    'UPDATE pf_espace_users SET oauth_provider = ?, oauth_id = ?, email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?'
                )->execute(['google', $oauthId !== '' ? $oauthId : null, $now, (int) $user['id']]);
            } catch (Throwable $e) {
                /* colonnes oauth absentes sur anciennes bases — ignorer */
            }
            /* Recharger pour téléphone éventuel */
            $user = self::findByEmail($email) ?: $user;
        } else {
            $pwd = bin2hex(random_bytes(24));
            try {
                $ins = self::db()->prepare(
                    'INSERT INTO pf_espace_users (nom, email, telephone, password_hash, email_verified_at, created_at, oauth_provider, oauth_id)
                     VALUES (?,?,?,?,?,?,?,?)'
                );
                $ins->execute([
                    $nom,
                    $email,
                    null,
                    self::hashPassword($pwd),
                    $now,
                    $now,
                    'google',
                    $oauthId !== '' ? $oauthId : null,
                ]);
            } catch (PDOException $e) {
                if ((int) $e->getCode() === 23000 || stripos($e->getMessage(), 'UNIQUE') !== false) {
                    $user = self::findByEmail($email);
                } else {
                    $ins = self::db()->prepare(
                        'INSERT INTO pf_espace_users (nom, email, telephone, password_hash, email_verified_at, created_at)
                         VALUES (?,?,?,?,?,?)'
                    );
                    $ins->execute([$nom, $email, null, self::hashPassword($pwd), $now, $now]);
                }
            }
            if (!$user) {
                $user = self::findByEmail($email);
            }
            if ($user) {
                self::notifyAdmin(
                    'espace_signup',
                    'Nouveau compte Google',
                    $nom . ' — ' . $email,
                    'espace:google:' . $email
                );
            }
        }
        if (!$user) {
            throw new RuntimeException('Impossible de créer le compte.');
        }
        if ($photoUrl !== '' && !self::hasPhoto((int) $user['id'])) {
            self::savePhotoFromUrl((int) $user['id'], $photoUrl);
        }

        if (!self::rateLimit('oauth_otp', 12, 900)) {
            throw new RuntimeException('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        /* Pas de loginSession ici — OTP e-mail Google d’abord.
         * Ne pas envoyer le mail pendant le callback Google (timeout Hostinger / SMTP).
         * L’envoi se fait à l’arrivée sur /utilisateurs?view=otp via otp_resend. */
        $otp = self::beginPendingLoginOtp($user, 'email', false);
        $_SESSION['pf_espace_oauth_challenge'] = (string) $otp['challenge_id'];
        $_SESSION['pf_espace_oauth_email_masked'] = (string) ($otp['email_masked'] ?? '');
        $_SESSION['pf_espace_oauth_phone_masked'] = (string) ($otp['phone_masked'] ?? '');

        return [
            'otp' => $otp,
            'email' => $email,
        ];
    }

    public static function savePhotoFromUrl(int $userId, string $url): void
    {
        if ($userId < 1 || $url === '' || !preg_match('#^https://#i', $url)) {
            return;
        }
        $bin = self::httpGet($url);
        if ($bin === '' || strlen($bin) < 80 || strlen($bin) > 2 * 1024 * 1024) {
            return;
        }
        $ext = 'jpg';
        if (strncmp($bin, "\x89PNG", 4) === 0) {
            $ext = 'png';
        } elseif (strncmp($bin, 'RIFF', 4) === 0) {
            $ext = 'webp';
        }
        $dest = self::photosDir() . '/' . $userId . '.' . $ext;
        @file_put_contents($dest, $bin, LOCK_EX);
    }

    public static function httpGet(string $url, array $post = []): string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            if ($post) {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
            }
            $raw = curl_exec($ch);
            curl_close($ch);
            return is_string($raw) ? $raw : '';
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => $post ? 'POST' : 'GET',
                'header' => "Accept: application/json\r\nContent-Type: application/x-www-form-urlencoded\r\n",
                'content' => $post ? http_build_query($post) : '',
                'timeout' => 20,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        return is_string($raw) ? $raw : '';
    }

    /**
     * Export complet des données personnelles (RGPD) pour un utilisateur connecté.
     *
     * @param array<string,mixed>|null $clientPrefs préférences UI éventuelles (localStorage)
     * @return array<string,mixed>
     */
    public static function exportUserData(int $uid, ?array $clientPrefs = null): array
    {
        $user = self::findById($uid);
        if (!$user) {
            throw new InvalidArgumentException('Compte introuvable.');
        }
        $email = strtolower(trim((string) ($user['email'] ?? '')));

        $profile = [
            'id' => (int) $user['id'],
            'nom' => (string) ($user['nom'] ?? ''),
            'email' => $email,
            'telephone' => (string) ($user['telephone'] ?? ''),
            'oauth_provider' => (string) ($user['oauth_provider'] ?? ''),
            'oauth_id' => (string) ($user['oauth_id'] ?? ''),
            'email_verified_at' => (string) ($user['email_verified_at'] ?? ''),
            'last_login_at' => (string) ($user['last_login_at'] ?? ''),
            'created_at' => (string) ($user['created_at'] ?? ''),
            'has_photo' => self::hasPhoto($uid),
        ];

        $dossiers = [];
        try {
            require_once __DIR__ . '/PfEspaceDossiers.php';
            $dossiers = PfEspaceDossiers::hydrateForUser($uid, $email);
        } catch (Throwable $e) {
            $dossiers = [];
        }

        $pending = [];
        try {
            $st = self::db()->prepare(
                'SELECT id, purpose, email, nom, telephone, user_id, created_at, expires_at
                 FROM pf_espace_pending WHERE email = ? OR user_id = ? ORDER BY id DESC'
            );
            $st->execute([$email, $uid]);
            $pending = $st->fetchAll() ?: [];
        } catch (Throwable $e) {
            $pending = [];
        }

        $voyage = [];
        try {
            if (is_file(__DIR__ . '/PfVoyageStore.php')) {
                require_once __DIR__ . '/PfVoyageStore.php';
                $rows = PfVoyageStore::listByEmail($email);
                foreach ($rows as $r) {
                    if (!is_array($r)) {
                        continue;
                    }
                    $voyage[] = [
                        'code' => (string) ($r['code'] ?? ''),
                        'destination' => (string) ($r['destination'] ?? ''),
                        'type_visa' => (string) ($r['type_visa'] ?? ''),
                        'status' => (string) ($r['status'] ?? ''),
                        'status_label' => (string) ($r['status_label'] ?? ''),
                        'created_at' => (string) ($r['created_at'] ?? ''),
                    ];
                }
            }
        } catch (Throwable $e) {
            $voyage = [];
        }

        $prefs = is_array($clientPrefs) ? $clientPrefs : [];

        return [
            'exported_at' => date('c'),
            'source' => 'paisiblefly-espace-utilisateur',
            'profile' => $profile,
            'dossiers' => $dossiers,
            'voyage' => $voyage,
            'pending' => $pending,
            'preferences' => $prefs,
        ];
    }

    /**
     * Étape 1 — enregistre le consentement de suppression (session, 15 min).
     *
     * @return array{ok:bool,auth_mode:string,has_telephone:bool,telephone_masked:string,email_masked:string,preferred_channel:string}
     */
    public static function deleteConsent(int $uid): array
    {
        if (!self::rateLimit('espace_delete_consent', 10, 900)) {
            throw new RuntimeException('Trop de tentatives. Réessayez plus tard.');
        }
        $user = self::findById($uid);
        if (!$user) {
            throw new InvalidArgumentException('Compte introuvable.');
        }
        $_SESSION[self::SESSION_DELETE_CONSENT] = [
            'uid' => $uid,
            'at' => time(),
            'expires' => time() + 900,
        ];
        unset($_SESSION[self::SESSION_DELETE_CHALLENGE]);

        require_once __DIR__ . '/PfOtp.php';

        $oauth = strtolower(trim((string) ($user['oauth_provider'] ?? '')));
        $authMode = ($oauth === 'google') ? 'google' : 'password';
        $tel = trim((string) ($user['telephone'] ?? ''));
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $maskedTel = $tel !== '' ? PfOtp::maskPhone($tel) : '';
        $maskedEmail = $email !== '' ? PfOtp::maskEmail($email) : '';

        /* Canal préféré : Google → e-mail ; password+tél → SMS ; sinon e-mail */
        if ($authMode === 'google') {
            $preferred = 'email';
        } elseif ($tel !== '') {
            $preferred = 'sms';
        } else {
            $preferred = 'email';
        }

        return [
            'ok' => true,
            'auth_mode' => $authMode,
            'has_telephone' => $tel !== '',
            'telephone_masked' => $maskedTel,
            'email_masked' => $maskedEmail,
            'preferred_channel' => $preferred,
            'email' => (string) ($user['email'] ?? ''),
            'nom' => (string) ($user['nom'] ?? ''),
        ];
    }

    private static function assertDeleteConsent(int $uid): void
    {
        $c = $_SESSION[self::SESSION_DELETE_CONSENT] ?? null;
        if (!is_array($c)
            || (int) ($c['uid'] ?? 0) !== $uid
            || (int) ($c['expires'] ?? 0) < time()
        ) {
            throw new InvalidArgumentException('Consentement expiré. Recommencez la suppression.');
        }
    }

    /**
     * Canal d’envoi du code de suppression :
     * — Google → e-mail uniquement
     * — password + téléphone → SMS (sauf force email)
     * — password sans téléphone → e-mail
     *
     * @return array{challenge_id:string,expires_in:int,phone_masked:string,email_masked:string,otp_channel:string}
     */
    public static function deleteSendCode(int $uid, string $forceChannel = ''): array
    {
        self::assertDeleteConsent($uid);
        if (!self::rateLimit('espace_delete_send', 5, 900)) {
            throw new RuntimeException('Trop d’envois. Réessayez plus tard.');
        }
        $user = self::findById($uid);
        if (!$user) {
            throw new InvalidArgumentException('Compte introuvable.');
        }

        require_once __DIR__ . '/PfOtp.php';

        $oauth = strtolower(trim((string) ($user['oauth_provider'] ?? '')));
        $tel = trim((string) ($user['telephone'] ?? ''));
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $force = strtolower(trim($forceChannel));

        if ($oauth === 'google') {
            $channel = 'email';
        } elseif ($force === 'email') {
            $channel = 'email';
        } elseif ($force === 'whatsapp' || $force === 'wa') {
            $channel = 'whatsapp';
        } elseif ($tel !== '') {
            $channel = 'sms';
        } else {
            $channel = 'email';
        }

        if (($channel === 'sms' || $channel === 'whatsapp') && $tel === '') {
            throw new InvalidArgumentException(
                $channel === 'whatsapp'
                    ? 'Aucun téléphone enregistré pour l’envoi WhatsApp.'
                    : 'Aucun téléphone enregistré pour l’envoi SMS.'
            );
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Adresse e-mail invalide pour l’OTP.');
        }

        $otp = PfOtp::issueAndSend(
            'espace_delete',
            'espace_delete_' . $uid,
            $email,
            (string) ($user['nom'] ?? ''),
            $channel,
            $tel
        );
        $_SESSION[self::SESSION_DELETE_CHALLENGE] = (string) ($otp['challenge_id'] ?? '');

        return [
            'challenge_id' => (string) ($otp['challenge_id'] ?? ''),
            'expires_in' => (int) ($otp['expires_in'] ?? 300),
            'phone_masked' => (string) ($otp['phone_masked'] ?? ($tel !== '' ? PfOtp::maskPhone($tel) : '')),
            'email_masked' => (string) ($otp['email_masked'] ?? PfOtp::maskEmail($email)),
            'otp_channel' => $channel,
        ];
    }

    /**
     * Fallback SMS → e-mail (comptes password avec téléphone uniquement).
     *
     * @return array{challenge_id:string,expires_in:int,phone_masked:string,email_masked:string,otp_channel:string}
     */
    public static function deleteFallbackEmail(int $uid): array
    {
        self::assertDeleteConsent($uid);
        $user = self::findById($uid);
        if (!$user) {
            throw new InvalidArgumentException('Compte introuvable.');
        }
        $oauth = strtolower(trim((string) ($user['oauth_provider'] ?? '')));
        if ($oauth === 'google') {
            throw new InvalidArgumentException('Les comptes Google reçoivent déjà le code par e-mail.');
        }
        $tel = trim((string) ($user['telephone'] ?? ''));
        if ($tel === '') {
            throw new InvalidArgumentException('Le code est déjà envoyé par e-mail (aucun téléphone enregistré).');
        }
        return self::deleteSendCode($uid, 'email');
    }

    /**
     * Fallback SMS → WhatsApp Unipile (suppression compte).
     *
     * @return array{challenge_id:string,expires_in:int,phone_masked:string,email_masked:string,otp_channel:string}
     */
    public static function deleteFallbackWhatsapp(int $uid): array
    {
        self::assertDeleteConsent($uid);
        $user = self::findById($uid);
        if (!$user) {
            throw new InvalidArgumentException('Compte introuvable.');
        }
        $oauth = strtolower(trim((string) ($user['oauth_provider'] ?? '')));
        if ($oauth === 'google') {
            throw new InvalidArgumentException('Les comptes Google reçoivent le code par e-mail.');
        }
        $tel = trim((string) ($user['telephone'] ?? ''));
        if ($tel === '') {
            throw new InvalidArgumentException('Aucun téléphone enregistré pour WhatsApp.');
        }
        return self::deleteSendCode($uid, 'whatsapp');
    }

    /** @deprecated Utiliser deleteSendCode — conservé pour compat. */
    public static function deleteSendSms(int $uid, string $telephone = '', string $dial = '+243'): array
    {
        unset($telephone, $dial);
        return self::deleteSendCode($uid);
    }

    /**
     * Étape 3 — confirme et supprime le compte (OTP SMS ou e-mail).
     *
     * @param array{otp?:string,code?:string,challenge_id?:string} $opts
     * @return array{email:string,nom:string}
     */
    public static function deleteConfirm(int $uid, array $opts): array
    {
        self::assertDeleteConsent($uid);
        if (!self::rateLimit('espace_delete_confirm', 8, 900)) {
            throw new RuntimeException('Trop de tentatives. Réessayez plus tard.');
        }
        $user = self::findById($uid);
        if (!$user) {
            throw new InvalidArgumentException('Compte introuvable.');
        }

        require_once __DIR__ . '/PfOtp.php';
        $challengeId = trim((string) ($opts['challenge_id'] ?? ($_SESSION[self::SESSION_DELETE_CHALLENGE] ?? '')));
        $code = (string) ($opts['otp'] ?? ($opts['code'] ?? ''));
        if ($challengeId === '' || $code === '') {
            throw new InvalidArgumentException('Indiquez le code de suppression reçu.');
        }
        $ver = PfOtp::verify($challengeId, $code, 'espace_delete', 'espace_delete_' . $uid);
        if (empty($ver['ok'])) {
            throw new InvalidArgumentException((string) ($ver['message'] ?? 'Code incorrect.'));
        }

        $nom = (string) ($user['nom'] ?? '');
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        self::performAccountDeletion($uid, $user);

        return ['email' => $email, 'nom' => $nom];
    }

    /**
     * Suppression définitive + e-mail + notif admin + session.
     */
    public static function performAccountDeletion(int $uid, ?array $user = null): void
    {
        $user = $user ?: self::findById($uid);
        if (!$user) {
            throw new InvalidArgumentException('Compte introuvable.');
        }
        $nom = (string) ($user['nom'] ?? '');
        $email = strtolower(trim((string) ($user['email'] ?? '')));

        /* Photos */
        try {
            $dir = self::photosDir();
            foreach (glob($dir . '/' . $uid . '.*') ?: [] as $f) {
                @unlink($f);
            }
            if ($email !== '') {
                $safe = preg_replace('/[^a-z0-9_\-\.@]/', '_', $email);
                foreach (glob($dir . '/' . $safe . '.*') ?: [] as $f) {
                    @unlink($f);
                }
            }
        } catch (Throwable $e) {
        }

        /* Liens dossiers */
        try {
            require_once __DIR__ . '/PfEspaceDossiers.php';
            $path = PfEspaceDossiers::pathForUser($uid);
            if (is_file($path)) {
                @unlink($path);
            }
        } catch (Throwable $e) {
        }

        $pdo = self::db();
        try {
            $pdo->prepare('DELETE FROM pf_espace_pending WHERE user_id = ? OR email = ?')->execute([$uid, $email]);
        } catch (Throwable $e) {
        }
        try {
            $pdo->prepare('DELETE FROM pf_espace_reset WHERE user_id = ?')->execute([$uid]);
        } catch (Throwable $e) {
        }
        $pdo->prepare('DELETE FROM pf_espace_users WHERE id = ?')->execute([$uid]);

        unset(
            $_SESSION[self::SESSION_DELETE_CONSENT],
            $_SESSION[self::SESSION_DELETE_CHALLENGE],
            $_SESSION['pf_espace_oauth_challenge'],
            $_SESSION['pf_espace_oauth_email_masked']
        );
        self::logout();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['pf_espace_flash'] = 'Votre compte a été supprimé définitivement.';

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                require_once __DIR__ . '/PfMail.php';
                require_once __DIR__ . '/PfMailTemplates.php';
                $tpl = PfMailTemplates::espaceAccountDeleted($nom, $email);
                PfMail::sendHtml($email, $nom !== '' ? $nom : $email, $tpl['subject'], $tpl['html']);
            } catch (Throwable $e) {
            }
        }

        self::notifyAdmin(
            'espace_deleted',
            'Compte espace supprimé',
            ($nom !== '' ? $nom . ' — ' : '') . $email,
            'espace:deleted:' . $email . ':' . date('YmdHis')
        );
    }

    private static function notifyAdmin(string $type, string $title, string $body, string $id): void
    {
        try {
            if (!is_file(__DIR__ . '/PfAdminNotif.php')) {
                return;
            }
            require_once __DIR__ . '/PfAdminNotif.php';
            PfAdminNotif::push([
                'id' => $id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'action' => 'ouvrir_espace',
                'unread' => true,
                'scope' => 'all',
            ]);
        } catch (Throwable $e) {
            // optionnel
        }
    }
}
