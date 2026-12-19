<?php
/**
 * Web Push admin — alertes même app fermée (téléphone en ligne).
 */
class PfAdminPush
{
    public static function storeDir($cfg = null): string
    {
        $root = is_array($cfg) && !empty($cfg['paths']['generated'])
            ? (string) $cfg['paths']['generated']
            : (dirname(__DIR__) . '/generated');
        $dir = rtrim($root, '/\\') . '/admin-push';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function keysPath($cfg = null): string
    {
        return self::storeDir($cfg) . '/vapid.json';
    }

    public static function subsPath($cfg = null): string
    {
        return self::storeDir($cfg) . '/subscriptions.json';
    }

    /** @return array{publicKey:string,privateKey:string,privatePem:string} */
    public static function ensureKeys($cfg = null): array
    {
        $path = self::keysPath($cfg);
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw) && !empty($raw['publicKey']) && !empty($raw['privatePem'])) {
                return [
                    'publicKey' => (string) $raw['publicKey'],
                    'privateKey' => (string) ($raw['privateKey'] ?? ''),
                    'privatePem' => (string) $raw['privatePem'],
                ];
            }
        }
        if (!function_exists('openssl_pkey_new')) {
            return ['publicKey' => '', 'privateKey' => '', 'privatePem' => ''];
        }
        $res = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        if (!$res) {
            return ['publicKey' => '', 'privateKey' => '', 'privatePem' => ''];
        }
        $details = openssl_pkey_get_details($res);
        $pem = '';
        openssl_pkey_export($res, $pem);
        if (!is_array($details) || empty($details['ec']['x']) || empty($details['ec']['y']) || $pem === '') {
            return ['publicKey' => '', 'privateKey' => '', 'privatePem' => ''];
        }
        $pub = "\x04" . $details['ec']['x'] . $details['ec']['y'];
        $keys = [
            'publicKey' => self::b64url($pub),
            'privateKey' => self::b64url((string) $details['ec']['d']),
            'privatePem' => $pem,
            'created_at' => date('c'),
        ];
        @file_put_contents($path, json_encode($keys, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        return [
            'publicKey' => $keys['publicKey'],
            'privateKey' => $keys['privateKey'],
            'privatePem' => $keys['privatePem'],
        ];
    }

    public static function pendingPath($cfg = null): string
    {
        return self::storeDir($cfg) . '/pending-by-user.json';
    }

    /** @param array<string,mixed> $payload */
    public static function setPendingForUsers(array $userIds, array $payload, $cfg = null): void
    {
        $path = self::pendingPath($cfg);
        $all = [];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw)) {
                $all = $raw;
            }
        }
        $payload['at'] = date('c');
        foreach ($userIds as $uid) {
            $uid = trim((string) $uid);
            if ($uid === '') {
                continue;
            }
            $all[$uid] = $payload;
        }
        @file_put_contents($path, json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    /** @param array<string,mixed> $payload */
    public static function setPendingForOthers(string $excludeUserId, array $payload, $cfg = null): void
    {
        $ids = [];
        foreach (self::allSubs($cfg) as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            $uid = (string) ($sub['user_id'] ?? '');
            if ($uid === '' || ($excludeUserId !== '' && $uid === $excludeUserId)) {
                continue;
            }
            $ids[$uid] = true;
        }
        if ($ids) {
            self::setPendingForUsers(array_keys($ids), $payload, $cfg);
        }
    }

    /** @return array<string,mixed>|null */
    public static function peekPending(string $userId, $cfg = null): ?array
    {
        $path = self::pendingPath($cfg);
        if (!is_file($path) || $userId === '') {
            return null;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw) || empty($raw[$userId]) || !is_array($raw[$userId])) {
            return null;
        }
        $item = $raw[$userId];
        unset($raw[$userId]);
        @file_put_contents($path, json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        return $item;
    }

    public static function publicKey($cfg = null): string
    {
        return self::ensureKeys($cfg)['publicKey'];
    }

    /** @return array<int,array<string,mixed>> */
    public static function allSubs($cfg = null): array
    {
        $path = self::subsPath($cfg);
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? array_values($raw) : [];
    }

    /** @param array<string,mixed> $subscription */
    public static function saveSubscription(string $userId, array $subscription, $cfg = null): bool
    {
        $endpoint = trim((string) ($subscription['endpoint'] ?? ''));
        if ($endpoint === '') {
            return false;
        }
        $keys = isset($subscription['keys']) && is_array($subscription['keys']) ? $subscription['keys'] : [];
        $list = self::allSubs($cfg);
        $found = false;
        foreach ($list as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            if ((string) ($row['endpoint'] ?? '') === $endpoint) {
                $list[$i] = [
                    'user_id' => $userId,
                    'endpoint' => $endpoint,
                    'keys' => [
                        'p256dh' => (string) ($keys['p256dh'] ?? ''),
                        'auth' => (string) ($keys['auth'] ?? ''),
                    ],
                    'updated_at' => date('c'),
                ];
                $found = true;
                break;
            }
        }
        if (!$found) {
            $list[] = [
                'user_id' => $userId,
                'endpoint' => $endpoint,
                'keys' => [
                    'p256dh' => (string) ($keys['p256dh'] ?? ''),
                    'auth' => (string) ($keys['auth'] ?? ''),
                ],
                'updated_at' => date('c'),
            ];
        }
        return (bool) @file_put_contents(
            self::subsPath($cfg),
            json_encode(array_values($list), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    public static function removeSubscription(string $endpoint, $cfg = null): bool
    {
        $endpoint = trim($endpoint);
        $list = array_values(array_filter(self::allSubs($cfg), static function ($row) use ($endpoint) {
            return is_array($row) && (string) ($row['endpoint'] ?? '') !== $endpoint;
        }));
        return (bool) @file_put_contents(
            self::subsPath($cfg),
            json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    /**
     * @param array{title?:string,body?:string,kind?:string,url?:string,thread_id?:string,call_id?:string,tag?:string} $payload
     * @param array<int,string> $onlyUserIds
     */
    public static function notify(array $payload, string $excludeUserId = '', array $onlyUserIds = [], $cfg = null): int
    {
        $subs = self::allSubs($cfg);
        $sent = 0;
        $only = [];
        foreach ($onlyUserIds as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $only[$id] = true;
            }
        }
        foreach ($subs as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            $uid = (string) ($sub['user_id'] ?? '');
            if ($excludeUserId !== '' && $uid === $excludeUserId) {
                continue;
            }
            if ($only && empty($only[$uid])) {
                continue;
            }
            if (self::sendToSubscription($sub, $payload, $cfg)) {
                $sent++;
            }
        }
        return $sent;
    }

    /** @param array<string,mixed> $sub */
    public static function sendToSubscription(array $sub, array $payload, $cfg = null): bool
    {
        $endpoint = (string) ($sub['endpoint'] ?? '');
        if ($endpoint === '') {
            return false;
        }
        $keys = self::ensureKeys($cfg);
        if ($keys['publicKey'] === '' || $keys['privatePem'] === '') {
            return false;
        }
        $audience = self::audienceFromEndpoint($endpoint);
        $jwt = self::vapidJwt($audience, $keys['publicKey'], $keys['privatePem']);
        if ($jwt === '') {
            return false;
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if (!is_string($json) || $json === '') {
            $json = '{"title":"Paisible Fly Admin","body":"Nouvelle activité"}';
        }

        $body = '';
        $contentEncoding = '';
        $subKeys = isset($sub['keys']) && is_array($sub['keys']) ? $sub['keys'] : [];
        $p256dh = (string) ($subKeys['p256dh'] ?? '');
        $auth = (string) ($subKeys['auth'] ?? '');
        if ($p256dh !== '' && $auth !== '') {
            if (!class_exists('PfWebPushCrypto', false) && is_file(__DIR__ . '/PfWebPushCrypto.php')) {
                require_once __DIR__ . '/PfWebPushCrypto.php';
            }
            if (class_exists('PfWebPushCrypto', false)) {
                $enc = PfWebPushCrypto::encryptAes128Gcm($json, $p256dh, $auth);
                if (is_array($enc) && !empty($enc['body'])) {
                    $body = (string) $enc['body'];
                    $contentEncoding = (string) ($enc['contentEncoding'] ?? 'aes128gcm');
                }
            }
        }

        $ok = self::httpPush($endpoint, $jwt, $keys['publicKey'], $body, $contentEncoding);
        $code = (int) ($GLOBALS['__pf_push_last_code'] ?? 0);
        if (!$ok && ($code === 404 || $code === 410)) {
            self::removeSubscription($endpoint, $cfg);
        }
        @file_put_contents(
            self::storeDir($cfg) . '/last-push.json',
            json_encode([
                'at' => date('c'),
                'payload' => $payload,
                'to' => (string) ($sub['user_id'] ?? ''),
                'encrypted' => ($contentEncoding !== ''),
                'http' => $code,
            ], JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        return $ok;
    }

    private static function httpPush(
        string $endpoint,
        string $jwt,
        string $publicKey,
        string $body = '',
        string $contentEncoding = ''
    ): bool {
        /* Pas de Topic fixe : sinon chaque notif remplace la précédente */
        $headers = [
            'TTL: 86400',
            'Urgency: high',
            'Authorization: vapid t=' . $jwt . ', k=' . $publicKey,
        ];
        if ($contentEncoding !== '' && $body !== '') {
            $headers[] = 'Content-Type: application/octet-stream';
            $headers[] = 'Content-Encoding: ' . $contentEncoding;
            $headers[] = 'Content-Length: ' . (string) strlen($body);
        } else {
            $headers[] = 'Content-Length: 0';
            $body = '';
        }
        $code = 0;
        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
            ]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => implode("\r\n", $headers) . "\r\n",
                    'content' => $body,
                    'timeout' => 15,
                    'ignore_errors' => true,
                ],
            ]);
            @file_get_contents($endpoint, false, $ctx);
            if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
                $code = (int) $m[1];
            }
        }
        $GLOBALS['__pf_push_last_code'] = $code;
        return $code >= 200 && $code < 300;
    }

    private static function audienceFromEndpoint(string $endpoint): string
    {
        $p = parse_url($endpoint);
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
            return 'https://fcm.googleapis.com';
        }
        return $p['scheme'] . '://' . $p['host'];
    }

    private static function vapidJwt(string $audience, string $publicKey, string $privatePem): string
    {
        $header = self::b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $payload = self::b64url(json_encode([
            'aud' => $audience,
            'exp' => time() + 12 * 3600,
            'sub' => 'mailto:infos@paisiblefly.com',
        ]));
        $data = $header . '.' . $payload;
        $pkey = openssl_pkey_get_private($privatePem);
        if (!$pkey) {
            return '';
        }
        $sig = '';
        if (!openssl_sign($data, $sig, $pkey, 'sha256')) {
            return '';
        }
        $raw = self::derToJose($sig);
        if ($raw === '') {
            return '';
        }
        return $data . '.' . self::b64url($raw);
    }

    private static function derToJose(string $der): string
    {
        $offset = 0;
        if (!isset($der[$offset]) || $der[$offset] !== "\x30") {
            return '';
        }
        $offset++;
        $len = ord($der[$offset++]);
        if ($len & 0x80) {
            $n = $len & 0x7f;
            $offset += $n;
        }
        if (!isset($der[$offset]) || $der[$offset] !== "\x02") {
            return '';
        }
        $offset++;
        $rLen = ord($der[$offset++]);
        $r = substr($der, $offset, $rLen);
        $offset += $rLen;
        if (!isset($der[$offset]) || $der[$offset] !== "\x02") {
            return '';
        }
        $offset++;
        $sLen = ord($der[$offset++]);
        $s = substr($der, $offset, $sLen);
        $r = ltrim($r, "\x00");
        $s = ltrim($s, "\x00");
        $r = str_pad($r, 32, "\x00", STR_PAD_LEFT);
        $s = str_pad($s, 32, "\x00", STR_PAD_LEFT);
        if (strlen($r) !== 32 || strlen($s) !== 32) {
            return '';
        }
        return $r . $s;
    }

    private static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}
