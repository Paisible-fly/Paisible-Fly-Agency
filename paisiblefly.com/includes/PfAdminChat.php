<?php
/**
 * Chat équipe admin (Message direct) — threads, médias, signalisation WebRTC.
 * Stockage : generated/admin-chat.json, admin-chat-uploads/, admin-chat-calls.json
 */
class PfAdminChat
{
    public const MAX_MESSAGES = 800;
    public const MAX_IMAGE = 5242880;   /* 5 Mo */
    public const MAX_AUDIO = 10485760;  /* 10 Mo */
    public const MAX_FILE = 15728640;   /* 15 Mo */
    public const CALL_TTL = 1800;      /* secondes — appels actifs */

    public static function generatedDir($cfg = null): string
    {
        if (class_exists('PfAdminUsers', false)) {
            return PfAdminUsers::generatedDir($cfg);
        }
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return rtrim(str_replace('\\', '/', $dir), '/');
    }

    public static function storePath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/admin-chat.json';
    }

    public static function callsPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/admin-chat-calls.json';
    }

    public static function uploadsDir($cfg = null): string
    {
        $dir = self::generatedDir($cfg) . '/admin-chat-uploads';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** @return array{threads:array<string,array>,messages:array<int,array>,_corrupt?:bool} */
    public static function load($cfg = null): array
    {
        $path = self::storePath($cfg);
        if (!is_file($path)) {
            return ['threads' => [], 'messages' => []];
        }
        $txt = (string) @file_get_contents($path);
        if ($txt === '') {
            return ['threads' => [], 'messages' => []];
        }
        $raw = json_decode($txt, true);
        if (!is_array($raw)) {
            /* Ne pas traiter comme « vide » : un save après ça effacerait l’historique */
            $bak = $path . '.corrupt.' . date('Ymd-His');
            @copy($path, $bak);
            return ['threads' => [], 'messages' => [], '_corrupt' => true];
        }
        return [
            'threads' => isset($raw['threads']) && is_array($raw['threads']) ? $raw['threads'] : [],
            'messages' => isset($raw['messages']) && is_array($raw['messages']) ? array_values($raw['messages']) : [],
        ];
    }

    /** @param array{threads:array,messages:array} $data */
    public static function save(array $data, $cfg = null): bool
    {
        $messages = isset($data['messages']) && is_array($data['messages']) ? array_values($data['messages']) : [];
        if (count($messages) > self::MAX_MESSAGES) {
            $messages = array_slice($messages, -self::MAX_MESSAGES);
        }
        $threads = isset($data['threads']) && is_array($data['threads']) ? $data['threads'] : [];
        $path = self::storePath($cfg);
        /* Garde-fou : ne jamais écraser un fichier existant non vide par 0 message
           si le chargement venait d’échouer (JSON corrompu). */
        if ($messages === [] && is_file($path) && filesize($path) > 64) {
            $existingTxt = (string) @file_get_contents($path);
            $existing = json_decode($existingTxt, true);
            if (is_array($existing) && !empty($existing['messages']) && is_array($existing['messages'])) {
                if (!empty($data['_corrupt']) || !isset($data['messages'])) {
                    return false;
                }
            } elseif ($existingTxt !== '' && !is_array($existing)) {
                return false;
            }
        }
        unset($data['_corrupt']);
        return (bool) @file_put_contents(
            $path,
            json_encode(['threads' => $threads, 'messages' => $messages], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public static function avatarsDir($cfg = null): string
    {
        $dir = self::generatedDir($cfg) . '/admin-avatars';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function avatarFile(string $userId, $cfg = null): ?string
    {
        $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', $userId);
        if ($id === '') {
            return null;
        }
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $path = self::avatarsDir($cfg) . '/' . $id . '.' . $ext;
            if (is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    public static function hasAvatar(string $userId, $cfg = null): bool
    {
        return self::avatarFile($userId, $cfg) !== null;
    }

    /** Version cache avatar (mtime) — 0 si absent */
    public static function avatarVersion(string $userId, $cfg = null): int
    {
        $path = self::avatarFile($userId, $cfg);
        if (!$path) {
            return 0;
        }
        $mt = @filemtime($path);
        return $mt ? (int) $mt : 1;
    }

    /**
     * Enregistre une photo profil (data URL base64) pour le chat.
     * @return array{ok:bool,message:string,has_avatar?:bool}
     */
    public static function saveAvatarDataUrl(string $userId, string $dataUrl, $cfg = null): array
    {
        $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', $userId);
        if ($id === '') {
            return ['ok' => false, 'message' => 'Identifiant invalide.'];
        }
        if (!preg_match('#^data:image/(jpeg|jpg|png|webp);base64,#i', $dataUrl, $m)) {
            return ['ok' => false, 'message' => 'Format image invalide (JPG/PNG/WebP).'];
        }
        $ext = strtolower($m[1]) === 'jpg' ? 'jpeg' : strtolower($m[1]);
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        $b64 = substr($dataUrl, strpos($dataUrl, ',') + 1);
        $bin = base64_decode($b64, true);
        if ($bin === false || strlen($bin) < 64) {
            return ['ok' => false, 'message' => 'Image illisible.'];
        }
        if (strlen($bin) > 2.5 * 1024 * 1024) {
            return ['ok' => false, 'message' => 'Photo trop lourde (max 2 Mo).'];
        }
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $old) {
            $p = self::avatarsDir($cfg) . '/' . $id . '.' . $old;
            if (is_file($p)) {
                @unlink($p);
            }
        }
        $dest = self::avatarsDir($cfg) . '/' . $id . '.' . $ext;
        if (@file_put_contents($dest, $bin) === false) {
            return ['ok' => false, 'message' => 'Enregistrement impossible.'];
        }
        return ['ok' => true, 'message' => 'Photo enregistrée.', 'has_avatar' => true];
    }

    public static function clearAvatar(string $userId, $cfg = null): bool
    {
        $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', $userId);
        if ($id === '') {
            return false;
        }
        $ok = false;
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $p = self::avatarsDir($cfg) . '/' . $id . '.' . $ext;
            if (is_file($p) && @unlink($p)) {
                $ok = true;
            }
        }
        return $ok;
    }

    public static function ownerMember($cfg = null): array
    {
        $online = true;
        $lastSeenIso = date('c');
        if (is_file(__DIR__ . '/PfAdminPresence.php')) {
            require_once __DIR__ . '/PfAdminPresence.php';
            $pres = PfAdminPresence::load();
            $row = isset($pres['agents']['owner']) && is_array($pres['agents']['owner'])
                ? $pres['agents']['owner']
                : null;
            if ($row) {
                $ls = (int) ($row['last_seen'] ?? 0);
                $now = time();
                $online = $ls > 0 && ($now - $ls) <= PfAdminPresence::OFFLINE_AFTER;
                $lastSeenIso = (string) ($row['last_seen_iso'] ?? date('c', $ls ?: $now));
            }
        }
        return [
            'id' => 'owner',
            'name' => 'Tayler Lundvall',
            'role' => 'Directeur',
            'online' => $online,
            'is_owner' => true,
            'has_avatar' => self::hasAvatar('owner', $cfg),
            'avatar_ver' => self::avatarVersion('owner', $cfg),
            'last_seen' => $lastSeenIso,
            'phone' => '',
            'email' => '',
        ];
    }

    /**
     * @param string|null $viewerId Si ≠ owner, le téléphone des agents est masqué
     * @return array<int,array>
     */
    public static function members($cfg = null, $viewerId = null): array
    {
        $viewerId = $viewerId !== null ? (string) $viewerId : '';
        $showPhone = ($viewerId === 'owner');
        $out = [self::ownerMember($cfg)];
        $onlineMap = [];
        $lastSeenMap = [];
        if (is_file(__DIR__ . '/PfAdminPresence.php')) {
            require_once __DIR__ . '/PfAdminPresence.php';
            $pres = PfAdminPresence::load();
            $now = time();
            foreach ($pres['agents'] as $id => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $ls = (int) ($row['last_seen'] ?? 0);
                $onlineMap[(string) $id] = $ls > 0 && ($now - $ls) <= PfAdminPresence::OFFLINE_AFTER;
                $lastSeenMap[(string) $id] = (string) ($row['last_seen_iso'] ?? ($ls ? date('c', $ls) : ''));
            }
            if (isset($lastSeenMap['owner'])) {
                $out[0]['last_seen'] = $lastSeenMap['owner'];
                $out[0]['online'] = !empty($onlineMap['owner']);
            }
        }
        if (!class_exists('PfAdminUsers', false) && is_file(__DIR__ . '/PfAdminUsers.php')) {
            require_once __DIR__ . '/PfAdminUsers.php';
        }
        if (class_exists('PfAdminUsers', false)) {
            foreach (PfAdminUsers::listPublic($cfg) as $u) {
                if (empty($u['active']) || empty($u['has_password'])) {
                    continue;
                }
                $id = (string) ($u['id'] ?? '');
                if ($id === '' || $id === 'owner') {
                    continue;
                }
                $out[] = [
                    'id' => $id,
                    'name' => (string) ($u['name'] ?? 'Admin'),
                    'role' => (string) ($u['role'] ?? 'Administrateur'),
                    'email' => (string) ($u['email'] ?? ''),
                    'phone' => $showPhone ? (string) ($u['phone'] ?? '') : '',
                    'phone_hidden' => !$showPhone,
                    'access' => (string) ($u['access'] ?? ''),
                    'access_label' => (string) ($u['access_label'] ?? ''),
                    'online' => !empty($onlineMap[$id]),
                    'last_seen' => (string) ($lastSeenMap[$id] ?? ''),
                    'is_owner' => false,
                    'has_avatar' => self::hasAvatar($id, $cfg),
                    'avatar_ver' => self::avatarVersion($id, $cfg),
                ];
            }
        }
        return $out;
    }

    public static function dmThreadId(string $a, string $b): string
    {
        $ids = [$a, $b];
        sort($ids, SORT_STRING);
        return 'dm:' . $ids[0] . ':' . $ids[1];
    }

    public static function ensureThreads(array &$data, array $members): void
    {
        if (!isset($data['threads']['team']) || !is_array($data['threads']['team'])) {
            $data['threads']['team'] = [
                'id' => 'team',
                'type' => 'team',
                'title' => 'Équipe Paisible Fly',
                'updated_at' => date('c'),
            ];
        }
        foreach ($members as $m) {
            $id = (string) ($m['id'] ?? '');
            if ($id === '' || $id === 'owner') {
                continue;
            }
            $tid = self::dmThreadId('owner', $id);
            if (!isset($data['threads'][$tid])) {
                $data['threads'][$tid] = [
                    'id' => $tid,
                    'type' => 'dm',
                    'title' => (string) ($m['name'] ?? 'Admin'),
                    'members' => ['owner', $id],
                    'updated_at' => date('c'),
                ];
            }
        }
        /* DMs entre invités */
        $ids = [];
        foreach ($members as $m) {
            $id = (string) ($m['id'] ?? '');
            if ($id !== '') {
                $ids[] = $id;
            }
        }
        $n = count($ids);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $tid = self::dmThreadId($ids[$i], $ids[$j]);
                if (isset($data['threads'][$tid])) {
                    continue;
                }
                $nameA = 'Admin';
                $nameB = 'Admin';
                foreach ($members as $m) {
                    if ((string) ($m['id'] ?? '') === $ids[$i]) {
                        $nameA = (string) ($m['name'] ?? 'Admin');
                    }
                    if ((string) ($m['id'] ?? '') === $ids[$j]) {
                        $nameB = (string) ($m['name'] ?? 'Admin');
                    }
                }
                $data['threads'][$tid] = [
                    'id' => $tid,
                    'type' => 'dm',
                    'title' => $nameA . ' ↔ ' . $nameB,
                    'members' => [$ids[$i], $ids[$j]],
                    'updated_at' => date('c'),
                ];
            }
        }
    }

    public static function canAccessThread(string $threadId, string $userId, array $data): bool
    {
        if ($threadId === 'team') {
            return true;
        }
        $t = $data['threads'][$threadId] ?? null;
        if (!is_array($t)) {
            return false;
        }
        $members = isset($t['members']) && is_array($t['members']) ? $t['members'] : [];
        return in_array($userId, $members, true);
    }

    public static function threadTitleFor(string $threadId, string $viewerId, array $data, array $members): string
    {
        if ($threadId === 'team') {
            return 'Équipe Paisible Fly';
        }
        $t = $data['threads'][$threadId] ?? null;
        if (!is_array($t)) {
            return 'Discussion';
        }
        if (($t['type'] ?? '') === 'dm') {
            $mem = isset($t['members']) && is_array($t['members']) ? $t['members'] : [];
            $other = '';
            foreach ($mem as $mid) {
                if ((string) $mid !== $viewerId) {
                    $other = (string) $mid;
                    break;
                }
            }
            foreach ($members as $m) {
                if ((string) ($m['id'] ?? '') === $other) {
                    return (string) ($m['name'] ?? 'Admin');
                }
            }
        }
        return (string) ($t['title'] ?? 'Discussion');
    }

    /**
     * Surveillance légère : appels entrants + nouveaux messages (tous fils).
     * @return array{success:bool,calls:array,messages:array,server_time:string}
     */
    public static function watchInbox(string $userId, string $userName, string $sinceIso, $cfg = null): array
    {
        $data = self::load($cfg);
        unset($data['_corrupt']);
        $since = $sinceIso !== '' ? strtotime($sinceIso) : 0;
        if ($since === false) {
            $since = 0;
        }
        $new = [];
        foreach ($data['messages'] as $m) {
            if (!is_array($m) || !empty($m['deleted'])) {
                continue;
            }
            if ((string) ($m['from_id'] ?? '') === $userId) {
                continue;
            }
            /* Appels vocal/vidéo désactivés — jamais dans le chat */
            if ((string) ($m['type'] ?? 'text') === 'call') {
                continue;
            }
            $tid = (string) ($m['thread_id'] ?? '');
            if (!self::canAccessThread($tid, $userId, $data)) {
                continue;
            }
            $ts = strtotime((string) ($m['created_at'] ?? $m['updated_at'] ?? '')) ?: 0;
            if ($ts > $since) {
                $new[] = $m;
            }
        }
        if (count($new) > 12) {
            $new = array_slice($new, -12);
        }

        $calls = [];
        try {
            if (!class_exists('PfAdminCall', false) && is_file(__DIR__ . '/PfAdminCall.php')) {
                require_once __DIR__ . '/PfAdminCall.php';
            }
            if (class_exists('PfAdminCall', false)) {
                $sig = PfAdminCall::signal($userId, $userName, ['action' => 'poll'], $cfg);
                if (!empty($sig['calls']) && is_array($sig['calls'])) {
                    $calls = $sig['calls'];
                }
            }
        } catch (Throwable $e) {
            $calls = [];
        }

        return [
            'success' => true,
            'calls' => $calls,
            'messages' => array_values($new),
            'unread_by_thread' => self::unreadByThread($userId, $data),
            'unread_total' => self::unreadTotal($userId, $data),
            'server_time' => date('c'),
        ];
    }

    /**
     * Messages non lus par fil (viewed_by absent pour l’utilisateur).
     * @return array<string,int>
     */
    public static function unreadByThread(string $userId, ?array $data = null, $cfg = null): array
    {
        if ($data === null) {
            $data = self::load($cfg);
            unset($data['_corrupt']);
        }
        $counts = [];
        foreach ($data['messages'] as $m) {
            if (!is_array($m) || !empty($m['deleted'])) {
                continue;
            }
            if ((string) ($m['from_id'] ?? '') === $userId) {
                continue;
            }
            if ((string) ($m['type'] ?? 'text') === 'call') {
                continue;
            }
            $tid = (string) ($m['thread_id'] ?? '');
            if ($tid === '' || !self::canAccessThread($tid, $userId, $data)) {
                continue;
            }
            $views = isset($m['viewed_by']) && is_array($m['viewed_by']) ? $m['viewed_by'] : [];
            if (isset($views[$userId])) {
                continue;
            }
            $counts[$tid] = (int) ($counts[$tid] ?? 0) + 1;
        }
        return $counts;
    }

    public static function unreadTotal(string $userId, ?array $data = null, $cfg = null): int
    {
        $sum = 0;
        foreach (self::unreadByThread($userId, $data, $cfg) as $n) {
            $sum += (int) $n;
        }
        return $sum;
    }

    /**
     * @return array{success:bool,members:array,threads:array,messages:array}
     */
    public static function bootstrap(string $userId, $cfg = null): array
    {
        $members = self::members($cfg, $userId);
        $data = self::load($cfg);
        $corrupt = !empty($data['_corrupt']);
        unset($data['_corrupt']);
        self::ensureThreads($data, $members);
        /* Si JSON corrompu : ne pas réécrire un store vide par-dessus l’historique */
        if (!$corrupt) {
            self::save($data, $cfg);
        }

        $threadsOut = [];
        $unreadMap = self::unreadByThread($userId, $data);
        foreach ($data['threads'] as $tid => $t) {
            if (!is_array($t) || !self::canAccessThread((string) $tid, $userId, $data)) {
                continue;
            }
            $tidStr = (string) $tid;
            $threadsOut[] = [
                'id' => $tidStr,
                'type' => (string) ($t['type'] ?? 'dm'),
                'title' => self::threadTitleFor($tidStr, $userId, $data, $members),
                'updated_at' => (string) ($t['updated_at'] ?? ''),
                'unread' => (int) ($unreadMap[$tidStr] ?? 0),
            ];
        }
        usort($threadsOut, static function ($a, $b) {
            if (($a['type'] ?? '') === 'team') {
                return -1;
            }
            if (($b['type'] ?? '') === 'team') {
                return 1;
            }
            return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
        });

        $msgs = array_values(array_filter($data['messages'], static function ($m) use ($userId, $data) {
            if (!is_array($m)) {
                return false;
            }
            return self::canAccessThread((string) ($m['thread_id'] ?? ''), $userId, $data);
        }));
        $msgs = array_slice($msgs, -200);

        return [
            'success' => true,
            'members' => $members,
            'threads' => $threadsOut,
            'messages' => $msgs,
            'unread_by_thread' => $unreadMap,
            'unread_total' => self::unreadTotal($userId, $data),
        ];
    }

    /** @return array<int,array> */
    public static function poll(string $userId, string $threadId, string $sinceIso, $cfg = null): array
    {
        $data = self::load($cfg);
        if (!self::canAccessThread($threadId, $userId, $data)) {
            return [];
        }
        $since = $sinceIso !== '' ? strtotime($sinceIso) : 0;
        if ($since === false) {
            $since = 0;
        }
        $out = [];
        foreach ($data['messages'] as $m) {
            if (!is_array($m) || (string) ($m['thread_id'] ?? '') !== $threadId) {
                continue;
            }
            $ts = strtotime((string) ($m['updated_at'] ?? $m['created_at'] ?? '')) ?: 0;
            if ($ts > $since) {
                $out[] = $m;
            }
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $extra
     * @return array<string,mixed>
     */
    public static function appendMessage(
        string $threadId,
        string $fromId,
        string $fromName,
        string $type,
        string $body,
        array $extra = [],
        $cfg = null
    ): array {
        $data = self::load($cfg);
        $members = self::members($cfg, $fromId);
        self::ensureThreads($data, $members);
        if (!self::canAccessThread($threadId, $fromId, $data)) {
            throw new InvalidArgumentException('Accès refusé à cette discussion.');
        }
        $type = strtolower(trim($type));
        if (!in_array($type, ['text', 'image', 'file', 'audio', 'system', 'call'], true)) {
            $type = 'text';
        }
        $now = date('c');
        $msg = array_merge([
            'id' => 'm_' . bin2hex(random_bytes(8)),
            'thread_id' => $threadId,
            'from_id' => $fromId,
            'from_name' => $fromName,
            'type' => $type,
            'body' => $body,
            'created_at' => $now,
            'updated_at' => $now,
            'edited_at' => '',
            'deleted' => false,
            'important' => false,
            'pinned' => false,
            'reply_to' => null,
            'viewed_by' => [$fromId => $now],
            'reactions' => [],
        ], $extra);
        if (!isset($msg['viewed_by']) || !is_array($msg['viewed_by'])) {
            $msg['viewed_by'] = [$fromId => $now];
        } else {
            $msg['viewed_by'][$fromId] = $now;
        }
        $data['messages'][] = $msg;
        if (!isset($data['threads'][$threadId]) || !is_array($data['threads'][$threadId])) {
            $data['threads'][$threadId] = ['id' => $threadId, 'type' => $threadId === 'team' ? 'team' : 'dm', 'title' => $threadId];
        }
        $data['threads'][$threadId]['updated_at'] = $now;
        self::save($data, $cfg);
        /* Push hors app (autres agents) */
        if ($type !== 'call' && is_file(__DIR__ . '/PfAdminPush.php')) {
            require_once __DIR__ . '/PfAdminPush.php';
            $title = $type === 'audio' ? 'Note vocale' : 'Nouveau message';
            /* Pas le contenu du message — seulement l’expéditeur (TTS / notif) */
            $bodyTxt = 'Vous avez un nouveau message de ' . $fromName;
            $msgId = (string) ($msg['id'] ?? ('t' . time()));
            $tag = 'pf-chat-' . $threadId . '-' . $msgId;
            $pushPayload = [
                'title' => $title . ' — Paisible Fly',
                'body' => $bodyTxt,
                'from_name' => $fromName,
                'kind' => 'chat',
                'thread_id' => $threadId,
                'message_id' => $msgId,
                'tag' => $tag,
                'renotify' => true,
                'url' => '/admin.php?pf_chat=1&pf_thread=' . rawurlencode($threadId),
            ];
            PfAdminPush::setPendingForOthers($fromId, $pushPayload, $cfg);
            PfAdminPush::notify($pushPayload, $fromId, [], $cfg);
        }
        return $msg;
    }

    /**
     * @param array<string,mixed> $file $_FILES entry
     * @return array<string,mixed>
     */
    public static function uploadMessage(
        string $threadId,
        string $fromId,
        string $fromName,
        array $file,
        string $kind,
        $cfg = null,
        array $meta = []
    ): array {
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new InvalidArgumentException('Fichier manquant.');
        }
        $size = (int) ($file['size'] ?? 0);
        $name = (string) ($file['name'] ?? 'fichier');
        $mime = (string) ($file['type'] ?? 'application/octet-stream');
        $kind = strtolower(trim($kind));
        if (!in_array($kind, ['image', 'file', 'audio'], true)) {
            if (strpos($mime, 'image/') === 0) {
                $kind = 'image';
            } elseif (strpos($mime, 'audio/') === 0) {
                $kind = 'audio';
            } else {
                $kind = 'file';
            }
        }
        $max = self::MAX_FILE;
        if ($kind === 'image') {
            $max = self::MAX_IMAGE;
        } elseif ($kind === 'audio') {
            $max = self::MAX_AUDIO;
        }
        if ($size <= 0 || $size > $max) {
            throw new InvalidArgumentException('Fichier trop volumineux ou invalide.');
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $safeExt = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
        $allowedImg = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowedAud = ['webm', 'ogg', 'mp3', 'm4a', 'wav', 'aac', 'mp4'];
        if ($kind === 'image' && !in_array($safeExt, $allowedImg, true)) {
            throw new InvalidArgumentException('Format image non supporté.');
        }
        if ($kind === 'audio' && !in_array($safeExt, $allowedAud, true)) {
            $safeExt = 'webm';
        }
        $fname = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $safeExt;
        $dest = self::uploadsDir($cfg) . '/' . $fname;
        if (!@move_uploaded_file($file['tmp_name'], $dest)) {
            throw new RuntimeException('Enregistrement du fichier impossible.');
        }
        $url = 'file:' . $fname;
        $extra = [
            'file_url' => $url,
            'file_key' => $fname,
            'file_name' => $name,
            'mime' => $mime,
            'size' => $size,
        ];
        $transcript = trim((string) ($meta['transcript'] ?? ''));
        if ($transcript !== '') {
            if (function_exists('mb_substr')) {
                $transcript = mb_substr($transcript, 0, 2000);
            } else {
                $transcript = substr($transcript, 0, 2000);
            }
            $extra['transcript'] = $transcript;
            $extra['lang_src'] = trim((string) ($meta['lang_src'] ?? 'fr'));
        }
        $msg = self::appendMessage($threadId, $fromId, $fromName, $kind, $name, $extra, $cfg);

        /* Audio sans transcript → STT serveur (Whisper) si clé configurée */
        if ($kind === 'audio' && empty($msg['transcript']) && is_file($dest)) {
            if (!class_exists('PfChatTranscribe', false) && is_file(__DIR__ . '/PfChatTranscribe.php')) {
                require_once __DIR__ . '/PfChatTranscribe.php';
            }
            if (class_exists('PfChatTranscribe', false) && PfChatTranscribe::apiKey($cfg) !== '') {
                $stt = PfChatTranscribe::transcribeFile($dest, (string) ($meta['lang_src'] ?? ''), $cfg);
                if (!empty($stt['ok']) && trim((string) ($stt['text'] ?? '')) !== '') {
                    $msg = self::setTranscript(
                        (string) ($msg['id'] ?? ''),
                        (string) $stt['text'],
                        trim((string) ($meta['lang_src'] ?? 'fr')),
                        $cfg
                    ) ?: $msg;
                }
            }
        }
        return $msg;
    }

    /**
     * Enregistre / met à jour la transcription d’un message audio.
     * @return array<string,mixed>|null
     */
    public static function setTranscript(string $messageId, string $transcript, string $langSrc = 'fr', $cfg = null): ?array
    {
        $messageId = trim($messageId);
        $transcript = trim($transcript);
        if ($messageId === '' || $transcript === '') {
            return null;
        }
        if (function_exists('mb_substr')) {
            $transcript = mb_substr($transcript, 0, 2000);
        } else {
            $transcript = substr($transcript, 0, 2000);
        }
        $found = self::findMessageIndex($messageId, $cfg);
        if (!$found) {
            return null;
        }
        $data = $found['data'];
        $i = (int) $found['index'];
        $m = $found['msg'];
        if (!is_array($m) || (string) ($m['type'] ?? '') !== 'audio') {
            return null;
        }
        $m['transcript'] = $transcript;
        $m['lang_src'] = trim($langSrc) !== '' ? trim($langSrc) : 'fr';
        $m['updated_at'] = date('c');
        $data['messages'][$i] = $m;
        self::save($data, $cfg);
        return $m;
    }

    /** Sert un fichier uploadé (auth admin côté appelant). @return array{path:string,mime:string,name:string}|null */
    public static function resolveUpload(string $key, $cfg = null): ?array
    {
        $key = basename(preg_replace('/[^A-Za-z0-9._\-]/', '', $key) ?? '');
        if ($key === '' || strpos($key, '..') !== false) {
            return null;
        }
        $path = self::uploadsDir($cfg) . '/' . $key;
        if (!is_file($path)) {
            return null;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimeMap = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'gif' => 'image/gif', 'webp' => 'image/webp',
            'webm' => 'audio/webm', 'ogg' => 'audio/ogg', 'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4', 'mp4' => 'audio/mp4', 'wav' => 'audio/wav', 'pdf' => 'application/pdf',
        ];
        return [
            'path' => $path,
            'mime' => $mimeMap[$ext] ?? 'application/octet-stream',
            'name' => $key,
        ];
    }

    /** @return array{calls:array<string,array>} */
    public static function loadCalls($cfg = null): array
    {
        $path = self::callsPath($cfg);
        if (!is_file($path)) {
            return ['calls' => []];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw) || !isset($raw['calls']) || !is_array($raw['calls'])) {
            return ['calls' => []];
        }
        return ['calls' => $raw['calls']];
    }

    /** @param array{calls:array} $data */
    public static function saveCalls(array $data, $cfg = null): bool
    {
        $now = time();
        $calls = isset($data['calls']) && is_array($data['calls']) ? $data['calls'] : [];
        foreach ($calls as $id => $c) {
            if (!is_array($c)) {
                unset($calls[$id]);
                continue;
            }
            $ts = (int) ($c['updated_ts'] ?? 0);
            if ($ts > 0 && ($now - $ts) > self::CALL_TTL) {
                unset($calls[$id]);
            }
        }
        return (bool) @file_put_contents(
            self::callsPath($cfg),
            json_encode(['calls' => $calls], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /**
     * Message chat lié à un appel (démarrage / en cours / terminé).
     * @param array<string,mixed> $extra
     */
    public static function upsertCallMessage(
        string $threadId,
        string $fromId,
        string $fromName,
        string $callId,
        string $status,
        bool $video,
        int $durationSec = 0,
        $cfg = null
    ): void {
        try {
            $data = self::load($cfg);
            $found = null;
            $foundIdx = -1;
            foreach ($data['messages'] as $i => $m) {
                if (!is_array($m)) {
                    continue;
                }
                if ((string) ($m['thread_id'] ?? '') !== $threadId) {
                    continue;
                }
                if ((string) ($m['call_id'] ?? '') === $callId && (string) ($m['type'] ?? '') === 'call') {
                    $found = $m;
                    $foundIdx = (int) $i;
                    break;
                }
            }
            $status = strtolower($status);
            $kind = $video ? 'Appel vidéo' : 'Appel audio';
            if ($status === 'ended') {
                $mins = (int) floor(max(0, $durationSec) / 60);
                $secs = (int) (max(0, $durationSec) % 60);
                $dur = $mins . ':' . ($secs < 10 ? '0' : '') . $secs;
                $body = $kind . ' terminé · ' . $dur;
            } elseif ($status === 'rejected') {
                $body = $kind . ' rejeté';
            } elseif ($status === 'no_answer') {
                $kindVocal = $video ? 'Appel vidéo' : 'Appel vocal';
                $body = $kindVocal . ' sans réponse';
            } elseif ($status === 'missed') {
                $kindVocal = $video ? 'Appel vidéo' : 'Appel vocal';
                $body = $kindVocal . ' manqué';
            } elseif ($status === 'active') {
                $body = $kind . ' en cours';
            } elseif ($status === 'ringing') {
                $body = $kind . ' — sonnerie';
            } else {
                $body = $kind . ' — sonnerie';
            }
            $now = date('c');
            if ($foundIdx >= 0 && is_array($found)) {
                $found['body'] = $body;
                $found['call_status'] = $status;
                $found['call_video'] = $video;
                $found['call_duration'] = $durationSec;
                $found['updated_at'] = $now;
                $data['messages'][$foundIdx] = $found;
                if (isset($data['threads'][$threadId]) && is_array($data['threads'][$threadId])) {
                    $data['threads'][$threadId]['updated_at'] = $now;
                }
                self::save($data, $cfg);
                return;
            }
            self::appendMessage($threadId, $fromId, $fromName, 'call', $body, [
                'call_id' => $callId,
                'call_status' => $status,
                'call_video' => $video,
                'call_duration' => $durationSec,
            ], $cfg);
        } catch (\Throwable $e) {
            /* ne jamais faire échouer la signalisation pour un message chat */
        }
    }

    /**
     * Signalisation appels — délègue au moteur 1:1 PfAdminCall.
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public static function callSignal(string $userId, string $userName, array $payload, $cfg = null): array
    {
        if (!class_exists('PfAdminCall', false)) {
            require_once __DIR__ . '/PfAdminCall.php';
        }
        return PfAdminCall::signal($userId, $userName, $payload, $cfg);
    }


    /**
     * Transfert / copie d’un message vers un autre thread.
     * @return array<string,mixed>
     */
    public static function forwardMessage(
        string $messageId,
        string $toThreadId,
        string $fromId,
        string $fromName,
        $cfg = null
    ): array {
        $data = self::load($cfg);
        $src = null;
        foreach ($data['messages'] as $m) {
            if (is_array($m) && (string) ($m['id'] ?? '') === $messageId) {
                $src = $m;
                break;
            }
        }
        if (!$src) {
            throw new InvalidArgumentException('Message introuvable.');
        }
        if (!self::canAccessThread((string) ($src['thread_id'] ?? ''), $fromId, $data)) {
            throw new InvalidArgumentException('Accès refusé au message source.');
        }
        $members = self::members($cfg, $fromId);
        self::ensureThreads($data, $members);
        if (!self::canAccessThread($toThreadId, $fromId, $data)) {
            throw new InvalidArgumentException('Accès refusé à la discussion cible.');
        }
        $type = (string) ($src['type'] ?? 'text');
        $body = (string) ($src['body'] ?? '');
        $origName = (string) ($src['from_name'] ?? 'Admin');
        $prefix = '↪ Transféré de ' . $origName . "\n";
        $extra = [];
        if (!empty($src['file_key'])) {
            $extra['file_key'] = $src['file_key'];
            $extra['file_url'] = $src['file_url'] ?? ('file:' . $src['file_key']);
            $extra['file_name'] = $src['file_name'] ?? $body;
            $extra['mime'] = $src['mime'] ?? '';
            $extra['size'] = $src['size'] ?? 0;
        }
        if ($type === 'text') {
            $body = $prefix . $body;
        } else {
            $extra['forward_note'] = $prefix;
        }
        return self::appendMessage($toThreadId, $fromId, $fromName, $type, $body, $extra, $cfg);
    }

    public const EDIT_WINDOW = 300; /* 5 minutes */

    /** @return array{threads:array,messages:array}|null */
    private static function findMessageIndex(string $messageId, $cfg = null): ?array
    {
        $data = self::load($cfg);
        foreach ($data['messages'] as $i => $m) {
            if (is_array($m) && (string) ($m['id'] ?? '') === $messageId) {
                return ['data' => $data, 'index' => $i, 'msg' => $m];
            }
        }
        return null;
    }

    /** Marque les messages du thread comme vus par l’utilisateur. @return array<int,array> messages mis à jour */
    public static function markViewed(string $userId, string $threadId, $cfg = null): array
    {
        $data = self::load($cfg);
        if (!self::canAccessThread($threadId, $userId, $data)) {
            return [];
        }
        $now = date('c');
        $changed = [];
        $changedIdx = [];
        foreach ($data['messages'] as $i => $m) {
            if (!is_array($m) || (string) ($m['thread_id'] ?? '') !== $threadId) {
                continue;
            }
            if (!empty($m['deleted'])) {
                continue;
            }
            $views = isset($m['viewed_by']) && is_array($m['viewed_by']) ? $m['viewed_by'] : [];
            if (isset($views[$userId])) {
                continue;
            }
            $views[$userId] = $now;
            $m['viewed_by'] = $views;
            $data['messages'][$i] = $m;
            $changed[] = $m;
            $changedIdx[] = $i;
        }
        /* updated_at seulement sur les 8 derniers msgs lus → poll léger, app stable */
        if ($changedIdx) {
            $tailIdx = array_slice($changedIdx, -8);
            $out = [];
            foreach ($tailIdx as $i) {
                $m = $data['messages'][$i];
                $m['updated_at'] = $now;
                $data['messages'][$i] = $m;
                $out[] = $m;
            }
            self::save($data, $cfg);
            return $out;
        }
        return [];
    }

    /** @return array<string,mixed> */
    public static function editMessage(string $messageId, string $userId, string $body, $cfg = null): array
    {
        $found = self::findMessageIndex($messageId, $cfg);
        if (!$found) {
            throw new InvalidArgumentException('Message introuvable.');
        }
        $m = $found['msg'];
        if ((string) ($m['from_id'] ?? '') !== $userId) {
            throw new InvalidArgumentException('Vous ne pouvez modifier que vos messages.');
        }
        if (!empty($m['deleted'])) {
            throw new InvalidArgumentException('Message déjà supprimé.');
        }
        $created = strtotime((string) ($m['created_at'] ?? '')) ?: 0;
        if ($created <= 0 || (time() - $created) > self::EDIT_WINDOW) {
            throw new InvalidArgumentException('Modification impossible après 5 minutes.');
        }
        $body = trim($body);
        if ($body === '') {
            throw new InvalidArgumentException('Message vide.');
        }
        if (mb_strlen($body) > 4000) {
            $body = mb_substr($body, 0, 4000);
        }
        $m['body'] = $body;
        $m['edited_at'] = date('c');
        $m['updated_at'] = date('c');
        $data = $found['data'];
        $data['messages'][$found['index']] = $m;
        self::save($data, $cfg);
        return $m;
    }

    /** @return array<string,mixed> */
    public static function deleteMessage(string $messageId, string $userId, $cfg = null): array
    {
        $found = self::findMessageIndex($messageId, $cfg);
        if (!$found) {
            throw new InvalidArgumentException('Message introuvable.');
        }
        $m = $found['msg'];
        $isOwner = $userId === 'owner';
        if ((string) ($m['from_id'] ?? '') !== $userId && !$isOwner) {
            throw new InvalidArgumentException('Vous ne pouvez supprimer que vos messages.');
        }
        $m['deleted'] = true;
        $m['body'] = 'Message supprimé';
        $m['type'] = 'system';
        $m['file_key'] = '';
        $m['file_url'] = '';
        $m['updated_at'] = date('c');
        $data = $found['data'];
        $data['messages'][$found['index']] = $m;
        self::save($data, $cfg);
        return $m;
    }

    /** @return array<string,mixed> */
    public static function toggleFlag(string $messageId, string $userId, string $flag, $cfg = null): array
    {
        $flag = strtolower(trim($flag));
        if (!in_array($flag, ['important', 'pinned'], true)) {
            throw new InvalidArgumentException('Indicateur invalide.');
        }
        $found = self::findMessageIndex($messageId, $cfg);
        if (!$found) {
            throw new InvalidArgumentException('Message introuvable.');
        }
        $m = $found['msg'];
        if (!self::canAccessThread((string) ($m['thread_id'] ?? ''), $userId, $found['data'])) {
            throw new InvalidArgumentException('Accès refusé.');
        }
        $m[$flag] = empty($m[$flag]);
        $m['updated_at'] = date('c');
        $data = $found['data'];
        $data['messages'][$found['index']] = $m;
        self::save($data, $cfg);
        return $m;
    }

    /** @return array<string,mixed> */
    public static function reactMessage(string $messageId, string $userId, string $emoji, $cfg = null): array
    {
        $emoji = trim($emoji);
        if ($emoji === '' || mb_strlen($emoji) > 8) {
            throw new InvalidArgumentException('Emoji invalide.');
        }
        $found = self::findMessageIndex($messageId, $cfg);
        if (!$found) {
            throw new InvalidArgumentException('Message introuvable.');
        }
        $m = $found['msg'];
        if (!self::canAccessThread((string) ($m['thread_id'] ?? ''), $userId, $found['data'])) {
            throw new InvalidArgumentException('Accès refusé.');
        }
        $reactions = isset($m['reactions']) && is_array($m['reactions']) ? $m['reactions'] : [];
        if (!isset($reactions[$emoji]) || !is_array($reactions[$emoji])) {
            $reactions[$emoji] = [];
        }
        $idx = array_search($userId, $reactions[$emoji], true);
        if ($idx !== false) {
            array_splice($reactions[$emoji], $idx, 1);
            if (!$reactions[$emoji]) {
                unset($reactions[$emoji]);
            }
        } else {
            /* Une seule réaction emoji active par utilisateur : retire les autres */
            foreach ($reactions as $e => $users) {
                if (!is_array($users)) {
                    continue;
                }
                $reactions[$e] = array_values(array_filter($users, static function ($u) use ($userId) {
                    return (string) $u !== $userId;
                }));
                if (!$reactions[$e]) {
                    unset($reactions[$e]);
                }
            }
            if (!isset($reactions[$emoji])) {
                $reactions[$emoji] = [];
            }
            $reactions[$emoji][] = $userId;
        }
        $m['reactions'] = $reactions;
        $m['updated_at'] = date('c');
        $data = $found['data'];
        $data['messages'][$found['index']] = $m;
        self::save($data, $cfg);
        return $m;
    }

    /** @return array{viewers:array<int,array>,count:int,message:array} */
    public static function messageInfo(string $messageId, string $userId, $cfg = null): array
    {
        $found = self::findMessageIndex($messageId, $cfg);
        if (!$found) {
            throw new InvalidArgumentException('Message introuvable.');
        }
        $m = $found['msg'];
        if (!self::canAccessThread((string) ($m['thread_id'] ?? ''), $userId, $found['data'])) {
            throw new InvalidArgumentException('Accès refusé.');
        }
        $members = self::members($cfg, $userId);
        $nameMap = [];
        foreach ($members as $mem) {
            $nameMap[(string) ($mem['id'] ?? '')] = (string) ($mem['name'] ?? 'Admin');
        }
        $views = isset($m['viewed_by']) && is_array($m['viewed_by']) ? $m['viewed_by'] : [];
        $viewers = [];
        foreach ($views as $vid => $at) {
            $viewers[] = [
                'id' => (string) $vid,
                'name' => $nameMap[(string) $vid] ?? (string) $vid,
                'at' => (string) $at,
            ];
        }
        return [
            'message' => $m,
            'viewers' => $viewers,
            'count' => count($viewers),
        ];
    }

    public static function typingPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/admin-chat-typing.json';
    }

    /** @return array<string,array<string,array{name:string,at:int}>> */
    public static function loadTyping($cfg = null): array
    {
        $path = self::typingPath($cfg);
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? $raw : [];
    }

    /** @param array<string,mixed> $data */
    public static function saveTyping(array $data, $cfg = null): void
    {
        @file_put_contents(
            self::typingPath($cfg),
            json_encode($data, JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    /** Signale qu’un agent écrit (TTL ~5 s). */
    public static function setTyping(string $userId, string $userName, string $threadId, bool $on = true, $cfg = null): void
    {
        $userId = trim($userId);
        $threadId = trim($threadId);
        if ($userId === '' || $threadId === '') {
            return;
        }
        $data = self::loadTyping($cfg);
        $now = time();
        /* Purge entrées expirées */
        foreach ($data as $tid => $users) {
            if (!is_array($users)) {
                unset($data[$tid]);
                continue;
            }
            foreach ($users as $uid => $info) {
                $at = is_array($info) ? (int) ($info['at'] ?? 0) : 0;
                if ($at < $now - 6) {
                    unset($data[$tid][$uid]);
                }
            }
            if (empty($data[$tid])) {
                unset($data[$tid]);
            }
        }
        if ($on) {
            if (!isset($data[$threadId]) || !is_array($data[$threadId])) {
                $data[$threadId] = [];
            }
            $data[$threadId][$userId] = [
                'name' => $userName !== '' ? $userName : 'Admin',
                'at' => $now,
            ];
        } elseif (isset($data[$threadId][$userId])) {
            unset($data[$threadId][$userId]);
            if (empty($data[$threadId])) {
                unset($data[$threadId]);
            }
        }
        self::saveTyping($data, $cfg);
    }

    /**
     * Qui écrit dans ce fil (hors soi-même).
     * @return array<int,array{id:string,name:string}>
     */
    public static function getTyping(string $threadId, string $excludeUserId = '', $cfg = null): array
    {
        $data = self::loadTyping($cfg);
        $users = isset($data[$threadId]) && is_array($data[$threadId]) ? $data[$threadId] : [];
        $now = time();
        $out = [];
        foreach ($users as $uid => $info) {
            if ((string) $uid === (string) $excludeUserId) {
                continue;
            }
            $at = is_array($info) ? (int) ($info['at'] ?? 0) : 0;
            if ($at < $now - 5) {
                continue;
            }
            $out[] = [
                'id' => (string) $uid,
                'name' => is_array($info) ? (string) ($info['name'] ?? 'Admin') : 'Admin',
            ];
        }
        return $out;
    }
}
