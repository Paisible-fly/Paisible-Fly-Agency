<?php
/**
 * Notifications espace utilisateur — generated/espace-notifs/u{id}.json
 * Liées aux dossiers ajoutés + événements compte (connexion, photo, mot de passe).
 */
class PfEspaceNotif
{
    public static function dir(): string
    {
        $dir = dirname(__DIR__) . '/generated/espace-notifs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Deny from all\n");
        }
        return $dir;
    }

    public static function pathForUser(int $userId): string
    {
        return self::dir() . '/u' . max(1, $userId) . '.json';
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function all(int $userId): array
    {
        $path = self::pathForUser($userId);
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? $raw : [];
    }

    public static function unreadCount(int $userId): int
    {
        $n = 0;
        foreach (self::all($userId) as $row) {
            if (is_array($row) && !empty($row['unread'])) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * @param array{id?:string,type?:string,title:string,body?:string,dossier?:string,action?:string,unread?:bool,at?:string} $item
     */
    public static function push(int $userId, array $item): bool
    {
        $userId = max(1, $userId);
        $path = self::pathForUser($userId);
        $list = self::all($userId);
        $dossier = strtoupper(trim((string) ($item['dossier'] ?? '')));
        if ($dossier !== '' && !preg_match('/^(B|N|PB|PP|PS|V)-\d{3}-\d{3}$/', $dossier)) {
            $dossier = '';
        }
        $id = (string) ($item['id'] ?? (
            'e:' . ($item['type'] ?? 'info') . ':' . ($dossier !== '' ? $dossier . ':' : '')
            . date('YmdHis') . ':' . substr(md5((string) microtime(true) . $userId), 0, 6)
        ));
        foreach ($list as $row) {
            if (is_array($row) && isset($row['id']) && (string) $row['id'] === $id) {
                return true;
            }
        }
        $entry = [
            'id' => $id,
            'type' => (string) ($item['type'] ?? 'info'),
            'title' => (string) ($item['title'] ?? 'Notification'),
            'body' => (string) ($item['body'] ?? ''),
            'dossier' => $dossier,
            'action' => (string) ($item['action'] ?? ($dossier !== '' ? 'ouvrir_dossier' : '')),
            'unread' => array_key_exists('unread', $item) ? (bool) $item['unread'] : true,
            'at' => (string) ($item['at'] ?? date('c')),
        ];
        array_unshift($list, $entry);
        $list = array_slice($list, 0, 100);
        return (bool) @file_put_contents(
            $path,
            json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /**
     * Notifie tous les comptes espace qui ont lié ce dossier.
     *
     * @param array{id?:string,type?:string,title:string,body?:string,action?:string} $item
     */
    public static function notifyLinkedDossier(string $code, array $item): int
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return 0;
        }
        if (!is_file(__DIR__ . '/PfEspaceDossiers.php')) {
            return 0;
        }
        require_once __DIR__ . '/PfEspaceDossiers.php';
        $ids = PfEspaceDossiers::userIdsLinkedToCode($code);
        $n = 0;
        $item['dossier'] = $code;
        foreach ($ids as $uid) {
            if (self::push((int) $uid, $item)) {
                $n++;
            }
            try {
                if (is_file(__DIR__ . '/PfEspacePush.php')) {
                    require_once __DIR__ . '/PfEspacePush.php';
                    if (class_exists('PfEspacePush', false)) {
                        PfEspacePush::notifyUser((string) (int) $uid, [
                            'title' => (string) ($item['title'] ?? 'Paisible Fly'),
                            'body' => (string) ($item['body'] ?? ''),
                            'url' => '/utilisateurs',
                        ]);
                    }
                }
            } catch (Throwable $e) {
                // push navigateur optionnel
            }
        }
        return $n;
    }

    /**
     * Hook sûr depuis admin.php (n’interrompt jamais le flux admin).
     */
    public static function safeNotifyDossier(string $code, string $type, string $title, string $body = ''): void
    {
        try {
            $code = strtoupper(trim($code));
            if ($code === '') {
                return;
            }
            /* NIF : rattacher automatiquement le compte espace (même e-mail) avant notify */
            if (preg_match('/^N-\d{3}-\d{3}$/', $code) && is_file(__DIR__ . '/PfEspaceDossiers.php')) {
                require_once __DIR__ . '/PfEspaceDossiers.php';
                if (class_exists('PfEspaceDossiers', false) && method_exists('PfEspaceDossiers', 'ensureAutoLinkNifByEmail')) {
                    PfEspaceDossiers::ensureAutoLinkNifByEmail($code);
                }
            }
            self::notifyLinkedDossier($code, [
                'id' => 'e:' . preg_replace('/[^a-z0-9_\-]/i', '', $type) . ':' . $code . ':' . date('YmdHis'),
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'action' => 'ouvrir_dossier',
            ]);
        } catch (Throwable $e) {
            // silencieux
        }
    }

    /** Événement compte (connexion, photo, mot de passe, dossier lié). */
    public static function safeNotifyAccount(int $userId, string $type, string $title, string $body = '', string $dossier = ''): void
    {
        try {
            if ($userId < 1) {
                return;
            }
            self::push($userId, [
                'id' => 'a:' . preg_replace('/[^a-z0-9_\-]/i', '', $type) . ':' . $userId . ':' . date('YmdHis'),
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'dossier' => $dossier,
            ]);
        } catch (Throwable $e) {
            // silencieux
        }
    }

    public static function markRead(int $userId, string $id): bool
    {
        $list = self::all($userId);
        $changed = false;
        foreach ($list as &$row) {
            if (!is_array($row)) {
                continue;
            }
            if ((string) ($row['id'] ?? '') === $id && !empty($row['unread'])) {
                $row['unread'] = false;
                $changed = true;
            }
        }
        unset($row);
        if (!$changed) {
            return true;
        }
        return (bool) @file_put_contents(
            self::pathForUser($userId),
            json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public static function markAllRead(int $userId): bool
    {
        $list = self::all($userId);
        foreach ($list as &$row) {
            if (is_array($row)) {
                $row['unread'] = false;
            }
        }
        unset($row);
        return (bool) @file_put_contents(
            self::pathForUser($userId),
            json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }
}
