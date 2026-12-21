<?php
/**
 * Journal d’activité admin — generated/admin-notifications.json
 */
class PfAdminNotif
{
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
        return self::generatedDir() . '/admin-notifications.json';
    }

    /**
     * @return array<int,array>
     */
    public static function all(): array
    {
        $path = self::storePath();
        if (!is_file($path)) {
            return [];
        }
        $prev = json_decode((string) @file_get_contents($path), true);
        return is_array($prev) ? $prev : [];
    }

    public static function unreadCount(): int
    {
        $n = 0;
        foreach (self::all() as $row) {
            if (is_array($row) && !empty($row['unread'])) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * Filtre les notifs selon le viewer (owner voit tout ; invité exclut scope=owner).
     *
     * @return array<int,array>
     */
    public static function forViewer(bool $isOwner): array
    {
        $out = [];
        foreach (self::all() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $scope = strtolower(trim((string) ($row['scope'] ?? 'all')));
            if (!$isOwner && $scope === 'owner') {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    public static function unreadCountForViewer(bool $isOwner): int
    {
        $n = 0;
        foreach (self::forViewer($isOwner) as $row) {
            if (!empty($row['unread'])) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * @param array{id?:string,type?:string,title:string,body?:string,dossier?:string,action?:string,unread?:bool,at?:string} $item
     */
    public static function push(array $item): bool
    {
        $path = self::storePath();
        $list = self::all();
        $dossier = strtoupper(trim((string) ($item['dossier'] ?? '')));
        if ($dossier !== '' && !preg_match('/^(B|N|PB|PP|PS|V)-\d{3}-\d{3}$/', $dossier)) {
            $dossier = '';
        }
        $id = (string) ($item['id'] ?? (
            'a:' . ($item['type'] ?? 'info') . ':' . ($dossier !== '' ? $dossier . ':' : '')
            . date('YmdHis') . ':' . substr(md5((string) microtime(true)), 0, 6)
        ));
        foreach ($list as $row) {
            if (is_array($row) && isset($row['id']) && (string) $row['id'] === $id) {
                return true;
            }
        }
        $scope = strtolower(trim((string) ($item['scope'] ?? 'all')));
        if ($scope !== 'owner') {
            $scope = 'all';
        }
        $entry = [
            'id' => $id,
            'type' => (string) ($item['type'] ?? 'info'),
            'title' => (string) ($item['title'] ?? 'Activité'),
            'body' => (string) ($item['body'] ?? ''),
            'dossier' => $dossier,
            'action' => (string) ($item['action'] ?? ($dossier !== '' ? 'ouvrir_dossier' : '')),
            'ref' => (string) ($item['ref'] ?? ''),
            'scope' => $scope,
            'unread' => array_key_exists('unread', $item) ? (bool) $item['unread'] : true,
            'at' => (string) ($item['at'] ?? date('c')),
            'actor_id' => (string) ($item['actor_id'] ?? ''),
            'actor_name' => (string) ($item['actor_name'] ?? ''),
        ];
        array_unshift($list, $entry);
        $list = array_slice($list, 0, 200);
        $ok = (bool) @file_put_contents(
            $path,
            json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
        if ($ok && is_file(__DIR__ . '/PfAdminPush.php')) {
            require_once __DIR__ . '/PfAdminPush.php';
            $pushUrl = '/admin.php';
            $action = (string) $entry['action'];
            if ($action === 'ouvrir_rdv') {
                $pushUrl = '/admin.php?pf_view=rdv';
            } elseif ($action === 'ouvrir_voyage') {
                $pushUrl = '/admin.php';
                $ref = trim((string) $entry['ref']);
                if ($ref === '') {
                    $ref = trim((string) $entry['dossier']);
                }
                if ($ref !== '') {
                    $pushUrl .= '?pf_view=visa&pf_code=' . rawurlencode($ref);
                }
            } elseif ($action === 'ouvrir_nif') {
                $pushUrl = '/admin.php?pf_view=passeport&pf_mode=nif';
                $ref = trim((string) $entry['ref']);
                if ($ref !== '') {
                    $pushUrl .= '&pf_code=' . rawurlencode($ref);
                }
            } elseif ($action === 'ouvrir_passeport') {
                $pushUrl = '/admin.php?pf_view=passeport&pf_mode=passeports';
                $ref = trim((string) $entry['ref']);
                if ($ref !== '') {
                    $pushUrl .= '&pf_code=' . rawurlencode($ref);
                }
            }
            $pushPayload = [
                'title' => (string) $entry['title'],
                'body' => (string) $entry['body'],
                'kind' => 'notif',
                'tag' => 'pf-notif-' . $entry['id'],
                'url' => $pushUrl,
                'action' => $action,
                'ref' => (string) $entry['ref'],
                'type' => (string) $entry['type'],
            ];
            if ($scope === 'owner') {
                PfAdminPush::setPendingForUsers(['owner'], $pushPayload);
                PfAdminPush::notify($pushPayload, '', ['owner']);
            } else {
                PfAdminPush::setPendingForOthers('', $pushPayload);
                PfAdminPush::notify($pushPayload, '', []);
            }
        }
        return $ok;
    }

    public static function markAllRead(): bool
    {
        return self::markAllReadForViewer(true);
    }

    public static function markAllReadForViewer(bool $isOwner): bool
    {
        $list = self::all();
        $changed = false;
        foreach ($list as &$row) {
            if (!is_array($row) || empty($row['unread'])) {
                continue;
            }
            $scope = strtolower(trim((string) ($row['scope'] ?? 'all')));
            if (!$isOwner && $scope === 'owner') {
                continue;
            }
            $row['unread'] = false;
            $changed = true;
        }
        unset($row);
        if (!$changed) {
            return true;
        }
        return (bool) @file_put_contents(
            self::storePath(),
            json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public static function markRead(string $id): bool
    {
        $id = trim($id);
        if ($id === '') {
            return false;
        }
        $list = self::all();
        $changed = false;
        foreach ($list as &$row) {
            if (is_array($row) && isset($row['id']) && (string) $row['id'] === $id && !empty($row['unread'])) {
                $row['unread'] = false;
                $changed = true;
            }
        }
        unset($row);
        if (!$changed) {
            return true;
        }
        return (bool) @file_put_contents(
            self::storePath(),
            json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /** Retire toutes les notifs liées à un dossier (avant / après suppression compte). */
    public static function purgeDossier(string $dossier): int
    {
        $dossier = strtoupper(trim($dossier));
        if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
            return 0;
        }
        $list = self::all();
        $kept = [];
        $removed = 0;
        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (strcasecmp((string) ($row['dossier'] ?? ''), $dossier) === 0) {
                $removed++;
                continue;
            }
            $kept[] = $row;
        }
        if ($removed === 0) {
            return 0;
        }
        @file_put_contents(
            self::storePath(),
            json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
        return $removed;
    }
}
