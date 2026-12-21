<?php
/**
 * Historique de conversation Keyna par client (SQLite / MySQL).
 * Module isolé : n’altère pas CP / fb.me / offres / carrousels.
 */
declare(strict_types=1);

class PfChatHistory
{
    public const LIMIT_DEFAULT = 20;
    public const LIMIT_MAX = 40;

    /** @var PDO|null */
    private static $pdo = null;

    public static function generatedDir($cfg = null): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = rtrim((string) $cfg['paths']['generated'], '/\\');
        }
        $dir = str_replace('\\', '/', $dir);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function db($cfg = null): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $fileCfg = dirname(__DIR__) . '/config/config.php';
        $conf = [];
        if (is_file($fileCfg)) {
            try {
                $loaded = require $fileCfg;
                if (is_array($loaded)) {
                    $conf = $loaded;
                }
            } catch (Throwable $e) {
                $conf = [];
            }
        }
        if (is_array($cfg)) {
            $conf = array_merge($conf, $cfg);
        }
        $db = isset($conf['db']) && is_array($conf['db']) ? $conf['db'] : [];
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
            $path = self::generatedDir($conf) . '/chat-history.sqlite';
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
                'CREATE TABLE IF NOT EXISTS chat_history (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    client_id VARCHAR(190) NOT NULL,
                    session_id VARCHAR(64) NOT NULL DEFAULT \'\',
                    channel VARCHAR(32) NOT NULL DEFAULT \'\',
                    message_role VARCHAR(16) NOT NULL,
                    content MEDIUMTEXT NOT NULL,
                    created_at DATETIME NOT NULL,
                    PRIMARY KEY (id),
                    KEY idx_chat_history_client_time (client_id, created_at, id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
            return;
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS chat_history (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id TEXT NOT NULL,
                session_id TEXT NOT NULL DEFAULT \'\',
                channel TEXT NOT NULL DEFAULT \'\',
                message_role TEXT NOT NULL,
                content TEXT NOT NULL,
                created_at TEXT NOT NULL
            )'
        );
        $pdo->exec(
            'CREATE INDEX IF NOT EXISTS idx_chat_history_client_time
             ON chat_history (client_id, created_at, id)'
        );
    }

    public static function normalizeClientId(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $safe = preg_replace('/[^A-Za-z0-9_\-:\.]/', '_', $raw) ?: '';
        if (strlen($safe) > 190) {
            $safe = substr($safe, 0, 190);
        }
        return $safe;
    }

    /**
     * @param array<string,mixed> $opts
     */
    public static function clientIdFromOpts(array $opts): string
    {
        foreach (['client_id', 'chat_id'] as $k) {
            $v = self::normalizeClientId((string) ($opts[$k] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }
        $profile = is_array($opts['profile'] ?? null) ? $opts['profile'] : [];
        $tel = preg_replace('/\D+/', '', (string) ($profile['telephone'] ?? $opts['client_phone'] ?? '')) ?: '';
        if ($tel !== '') {
            $ch = strtolower(trim((string) ($opts['channel'] ?? 'chat')));
            $prefix = in_array($ch, ['whatsapp', 'wa'], true) ? 'meta:' : ($ch !== '' ? $ch . ':' : 'chat:');
            return self::normalizeClientId($prefix . $tel);
        }
        return '';
    }

    /**
     * @return list<array{role:string,content:string}>
     */
    public static function recentMessages(string $clientId, int $limit = self::LIMIT_DEFAULT, $cfg = null): array
    {
        $clientId = self::normalizeClientId($clientId);
        if ($clientId === '') {
            return [];
        }
        $limit = max(1, min(self::LIMIT_MAX, $limit));
        try {
            self::importLegacyIfEmpty($clientId, $cfg);
            $pdo = self::db($cfg);
            $st = $pdo->prepare(
                'SELECT message_role, content FROM chat_history
                 WHERE client_id = ?
                 ORDER BY created_at DESC, id DESC
                 LIMIT ' . (int) $limit
            );
            $st->execute([$clientId]);
            $rows = $st->fetchAll();
            if (!is_array($rows)) {
                return [];
            }
            $out = [];
            for ($i = count($rows) - 1; $i >= 0; $i--) {
                $role = strtolower(trim((string) ($rows[$i]['message_role'] ?? '')));
                $content = trim((string) ($rows[$i]['content'] ?? ''));
                if ($content === '' || !in_array($role, ['user', 'assistant'], true)) {
                    continue;
                }
                $out[] = ['role' => $role, 'content' => $content];
            }
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<array{role?:string,content?:string}> $stored
     * @param list<array{role?:string,content?:string}> $incoming
     * @return list<array{role:string,content:string}>
     */
    public static function mergeTurns(array $stored, array $incoming, int $limit = self::LIMIT_DEFAULT): array
    {
        $limit = max(1, min(80, $limit));
        $out = [];
        $push = static function (array $m) use (&$out): void {
            $role = strtolower(trim((string) ($m['role'] ?? '')));
            $content = trim((string) ($m['content'] ?? ''));
            if ($content === '' || !in_array($role, ['user', 'assistant'], true)) {
                return;
            }
            $n = count($out);
            if ($n > 0 && $out[$n - 1]['role'] === $role && $out[$n - 1]['content'] === $content) {
                return;
            }
            $out[] = ['role' => $role, 'content' => $content];
        };
        foreach ($stored as $m) {
            if (is_array($m)) {
                $push($m);
            }
        }
        foreach ($incoming as $m) {
            if (is_array($m)) {
                $push($m);
            }
        }
        if (count($out) > $limit) {
            $out = array_slice($out, -$limit);
        }
        return $out;
    }

    public static function append(
        string $clientId,
        string $role,
        string $content,
        string $channel = '',
        string $sessionId = '',
        $cfg = null
    ): void {
        $clientId = self::normalizeClientId($clientId);
        $role = strtolower(trim($role));
        $content = trim($content);
        if ($clientId === '' || $content === '' || !in_array($role, ['user', 'assistant'], true)) {
            return;
        }
        if (function_exists('mb_strlen') && mb_strlen($content, 'UTF-8') > 8000) {
            $content = mb_substr($content, 0, 8000, 'UTF-8');
        } elseif (strlen($content) > 8000) {
            $content = substr($content, 0, 8000);
        }
        $channel = preg_replace('/[^a-z0-9_\-]/i', '', strtolower(trim($channel))) ?: '';
        $sessionId = trim($sessionId);
        if ($sessionId === '') {
            $sessionId = date('Y-m-d');
        }
        $sessionId = substr(preg_replace('/[^A-Za-z0-9_\-]/', '', $sessionId) ?: date('Y-m-d'), 0, 64);
        try {
            $pdo = self::db($cfg);
            $chk = $pdo->prepare(
                'SELECT message_role, content FROM chat_history WHERE client_id = ? ORDER BY id DESC LIMIT 1'
            );
            $chk->execute([$clientId]);
            $last = $chk->fetch();
            if (is_array($last)
                && strtolower((string) ($last['message_role'] ?? '')) === $role
                && trim((string) ($last['content'] ?? '')) === $content
            ) {
                return;
            }
            $st = $pdo->prepare(
                'INSERT INTO chat_history (client_id, session_id, channel, message_role, content, created_at)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $st->execute([
                $clientId,
                $sessionId,
                $channel,
                $role,
                $content,
                date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            /* stockage optionnel : ne jamais bloquer Keyna */
        }
    }

    /**
     * @param array<string,mixed> $opts
     * @param list<array{role?:string,content?:string}> $clean
     * @param array<string,mixed> $pack
     */
    public static function recordTurn(array $opts, array $clean, array $pack, $cfg = null): void
    {
        if (!empty($opts['admin_consult'])) {
            return;
        }
        $clientId = self::clientIdFromOpts($opts);
        if ($clientId === '') {
            return;
        }
        $channel = strtolower(trim((string) ($opts['channel'] ?? '')));
        $user = '';
        for ($i = count($clean) - 1; $i >= 0; $i--) {
            if (!is_array($clean[$i])) {
                continue;
            }
            if (strtolower((string) ($clean[$i]['role'] ?? '')) === 'user') {
                $user = trim((string) ($clean[$i]['content'] ?? ''));
                break;
            }
        }
        $reply = trim((string) ($pack['reply'] ?? ''));
        if ($user !== '') {
            self::append($clientId, 'user', $user, $channel, '', $cfg);
        }
        if ($reply !== '') {
            self::append($clientId, 'assistant', $reply, $channel, '', $cfg);
        }
    }

    private static function importLegacyIfEmpty(string $clientId, $cfg = null): void
    {
        try {
            $pdo = self::db($cfg);
            $st = $pdo->prepare('SELECT id FROM chat_history WHERE client_id = ? LIMIT 1');
            $st->execute([$clientId]);
            if ($st->fetch()) {
                return;
            }
        } catch (Throwable $e) {
            return;
        }
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return;
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!class_exists('PfUnipile', false) || !method_exists('PfUnipile', 'loadHistoryRaw')) {
            return;
        }
        try {
            $rows = PfUnipile::loadHistoryRaw($clientId, $cfg);
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                self::append(
                    $clientId,
                    (string) ($row['role'] ?? ''),
                    (string) ($row['content'] ?? ''),
                    '',
                    '',
                    $cfg
                );
            }
        } catch (Throwable $e) {
        }
    }
}
