<?php
/**
 * Présence en ligne des agents admin (invités).
 * Stockage : generated/admin-presence.json
 */
class PfAdminPresence
{
    /** Secondes sans heartbeat → considéré hors ligne */
    public const OFFLINE_AFTER = 90;

    public static function generatedDir(): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        $cfgFile = $root . '/config/config.php';
        if (is_file($cfgFile)) {
            try {
                $cfg = require $cfgFile;
                if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
                    $dir = (string) $cfg['paths']['generated'];
                }
            } catch (Throwable $e) {
                // défaut
            }
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function storePath(): string
    {
        return self::generatedDir() . '/admin-presence.json';
    }

    /** @return array{agents:array<string,array>} */
    public static function load(): array
    {
        $path = self::storePath();
        if (!is_file($path)) {
            return ['agents' => []];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return ['agents' => []];
        }
        $agents = isset($raw['agents']) && is_array($raw['agents']) ? $raw['agents'] : [];
        return ['agents' => $agents];
    }

    /** @param array{agents:array<string,array>} $data */
    public static function save(array $data): bool
    {
        $agents = isset($data['agents']) && is_array($data['agents']) ? $data['agents'] : [];
        return (bool) @file_put_contents(
            self::storePath(),
            json_encode(['agents' => $agents], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /**
     * Met à jour la présence. Si un agent invité repasse en ligne, pousse une notif owner.
     *
     * @return array{ok:bool,became_online:bool,online:bool}
     */
    public static function heartbeat(string $userId, string $name, bool $isGuest): array
    {
        $userId = trim($userId);
        $name = trim($name);
        if ($userId === '' || $name === '') {
            return ['ok' => false, 'became_online' => false, 'online' => false];
        }

        $now = time();
        $data = self::load();
        $prev = isset($data['agents'][$userId]) && is_array($data['agents'][$userId])
            ? $data['agents'][$userId]
            : null;
        $lastSeen = $prev ? (int) ($prev['last_seen'] ?? 0) : 0;
        $wasOnline = $lastSeen > 0 && ($now - $lastSeen) <= self::OFFLINE_AFTER;
        $becameOnline = !$wasOnline;

        $data['agents'][$userId] = [
            'id' => $userId,
            'name' => $name,
            'last_seen' => $now,
            'last_seen_iso' => date('c', $now),
            'online_since' => $becameOnline
                ? date('c', $now)
                : (string) ($prev['online_since'] ?? date('c', $now)),
        ];
        /* Purge agents inactifs > 7 jours */
        foreach ($data['agents'] as $id => $row) {
            if (!is_array($row)) {
                unset($data['agents'][$id]);
                continue;
            }
            $ls = (int) ($row['last_seen'] ?? 0);
            if ($ls > 0 && ($now - $ls) > 604800) {
                unset($data['agents'][$id]);
            }
        }
        self::save($data);

        /* Notif « agent en ligne » uniquement pour les invités (pas le propriétaire) */
        if ($becameOnline && $isGuest && $userId !== 'owner') {
            $notifLib = __DIR__ . '/PfAdminNotif.php';
            if (is_file($notifLib)) {
                require_once $notifLib;
                PfAdminNotif::push([
                    'id' => 'admin:agent-online:' . $userId . ':' . date('YmdHis', $now),
                    'type' => 'presence',
                    'title' => 'Agent en ligne',
                    'body' => $name . ' est en ligne sur l’espace de travail admin.',
                    'scope' => 'owner',
                    'at' => date('c', $now),
                ]);
            }
        }

        return ['ok' => true, 'became_online' => $becameOnline, 'online' => true];
    }
}
