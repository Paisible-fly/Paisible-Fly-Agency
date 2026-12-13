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

    public static function currentUser(): ?array
    {
        $id = (int) ($_SESSION[self::SESSION_UID] ?? 0);
        if ($id < 1) {
            return null;
        }
        $st = self::db()->prepare('SELECT id, nom, email, telephone FROM pf_espace_users WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        return is_array($row) ? $row : null;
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
    }

    public static function logout(): void
    {
        unset($_SESSION[self::SESSION_UID], $_SESSION[self::SESSION_NOM], $_SESSION[self::SESSION_EMAIL]);
        $_SESSION[self::SESSION_CSRF] = bin2hex(random_bytes(32));
    }

    public static function findByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        $st = self::db()->prepare('SELECT * FROM pf_espace_users WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $row = $st->fetch();
        return is_array($row) ? $row : null;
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

        return ['email' => $email, 'nom' => $nom];
    }

    /**
     * @return array{challenge_id:string,expires_in:int,email_masked:string}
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

        $pdo = self::db();
        $st = $pdo->prepare(
            'INSERT INTO pf_espace_pending (purpose, email, nom, user_id, created_at, expires_at)
             VALUES (?,?,?,?,?,?)'
        );
        $st->execute([
            'login',
            $email,
            (string) $user['nom'],
            (int) $user['id'],
            date('Y-m-d H:i:s'),
            date('Y-m-d H:i:s', time() + self::PENDING_TTL),
        ]);
        $pendingId = (int) $pdo->lastInsertId();

        require_once __DIR__ . '/PfOtp.php';
        return PfOtp::issueAndSend('espace', 'login_' . $pendingId, $email, (string) $user['nom']);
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
        return ['user' => [
            'id' => (int) $user['id'],
            'nom' => (string) $user['nom'],
            'email' => (string) $user['email'],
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
}
