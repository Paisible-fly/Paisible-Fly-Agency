<?php
/**
 * Web Push (VAPID + aes128gcm) pour l’espace work.
 * Les abonnements et les clés restent dans data/, déjà fermé par .htaccess.
 */
declare(strict_types=1);

final class PfWorkPush
{
    public static function dir(): string
    {
        $dir = __DIR__ . '/data';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function vapid(): array
    {
        $file = self::dir() . '/vapid.json';
        if (is_file($file)) {
            $saved = json_decode((string) @file_get_contents($file), true);
            if (is_array($saved) && !empty($saved['public']) && !empty($saved['private_pem'])) {
                self::mirrorSecret((string) ($saved['secret'] ?? ''));
                self::publishBundle($saved);
                return $saved;
            }
        }
        $key = openssl_pkey_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'));
        if ($key === false) {
            return array();
        }
        $pem = '';
        openssl_pkey_export($key, $pem);
        $det = openssl_pkey_get_details($key);
        $x = str_pad((string) ($det['ec']['x'] ?? ''), 32, "\0", STR_PAD_LEFT);
        $y = str_pad((string) ($det['ec']['y'] ?? ''), 32, "\0", STR_PAD_LEFT);
        $saved = array(
            'public' => self::b64url("\x04" . $x . $y),
            'private_pem' => $pem,
            'secret' => bin2hex(random_bytes(16)),
        );
        @file_put_contents($file, json_encode($saved));
        self::mirrorSecret((string) $saved['secret']);
        self::publishBundle($saved);
        return $saved;
    }

    public static function saveSubscription(array $sub, string $code): bool
    {
        $endpoint = trim((string) ($sub['endpoint'] ?? ''));
        $keys = is_array($sub['keys'] ?? null) ? $sub['keys'] : array();
        $p256 = trim((string) ($keys['p256dh'] ?? ''));
        $auth = trim((string) ($keys['auth'] ?? ''));
        if ($endpoint === '' || $p256 === '' || $auth === '') {
            return false;
        }
        $all = self::subscriptions();
        $all[$endpoint] = array(
            'endpoint' => $endpoint,
            'p256dh' => $p256,
            'auth' => $auth,
            'code' => $code,
            'at' => date('c'),
        );
        $ok = self::writeSubscriptions($all);
        $vapid = self::vapid();
        if ($vapid) {
            self::publishBundle($vapid);
        }
        return $ok;
    }

    /** @return array{channels:array<string,int>,total:int,fresh:array<int,array<string,string>>} */
    public static function feed(string $root): array
    {
        $channels = array('whatsapp' => 0, 'messenger' => 0, 'instagram' => 0, 'tiktok' => 0);
        $seen = array();
        $fresh = array();
        $root = rtrim(str_replace('\\', '/', $root), '/');
        if ($root === '') {
            return array('channels' => $channels, 'total' => 0, 'fresh' => array());
        }
        $files = array(
            $root . '/generated/whatsapp-meta-inbox.json',
            $root . '/config/whatsapp-meta-inbox.json',
            $root . '/generated/meta-page-inbox.json',
            $root . '/generated/tiktok-inbox.json',
            $root . '/generated/unipile-inbox.json',
            $root . '/generated/social-inbox.json',
        );
        $whatsappDone = false;
        $names = array();
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($file), true);
            if (!is_array($raw)) {
                continue;
            }
            $isWhatsAppFile = strpos($file, 'whatsapp-meta-inbox.json') !== false;
            if ($isWhatsAppFile && $whatsappDone) {
                continue;
            }
            if ($isWhatsAppFile) {
                $whatsappDone = true;
            }
            foreach ((array) ($raw['conversations'] ?? array()) as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $platform = $isWhatsAppFile ? 'whatsapp' : strtolower((string) ($c['platform'] ?? ''));
                if (!isset($channels[$platform])) {
                    continue;
                }
                $peer = (string) ($c['wa_id'] ?? $c['peer_id'] ?? $c['id'] ?? '');
                $key = $platform . '|' . $peer;
                if ($peer !== '' && isset($seen[$key])) {
                    continue;
                }
                if ($peer !== '') {
                    $seen[$key] = true;
                    $whoName = trim((string) ($c['name'] ?? ''));
                    if ($whoName !== '') {
                        $names[$key] = $whoName;
                    }
                }
                $channels[$platform] += max(0, (int) ($c['unread'] ?? 0));
            }
            foreach ((array) ($raw['messages'] ?? array()) as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $dir = strtolower((string) ($m['direction'] ?? 'in'));
                if ($dir === 'out') {
                    continue;
                }
                $platform = $isWhatsAppFile ? 'whatsapp' : strtolower((string) ($m['platform'] ?? ''));
                if (!isset($channels[$platform])) {
                    continue;
                }
                $id = trim((string) ($m['id'] ?? ''));
                if ($id === '') {
                    $id = substr(sha1($platform . '|' . (string) ($m['created_at'] ?? $m['at'] ?? '') . '|' . (string) ($m['body'] ?? $m['text'] ?? '')), 0, 16);
                }
                $mid = $platform . ':' . $id;
                if (isset($fresh[$mid])) {
                    continue;
                }
                $peer = (string) ($m['peer_id'] ?? $m['wa_id'] ?? $m['from'] ?? '');
                $name = trim((string) ($names[$platform . '|' . $peer] ?? $m['name'] ?? ''));
                if ($name === '' || preg_match('/^\d{6,}$/', $name)) {
                    $fallback = trim((string) ($m['name'] ?? ''));
                    $name = $fallback !== '' ? $fallback : ($peer !== '' ? $peer : 'Contact');
                }
                $body = trim((string) ($m['body'] ?? $m['text'] ?? ''));
                $labels = array('whatsapp' => 'WhatsApp', 'messenger' => 'Messenger', 'instagram' => 'Instagram', 'tiktok' => 'TikTok');
                $who = $name !== '' ? $name : 'Contact';
                $text = $body !== '' ? $body : 'Nouveau message';
                $fresh[$mid] = array(
                    'id' => $mid,
                    'channel' => $platform,
                    'title' => 'Paisible Fly',
                    'body' => ($labels[$platform] ?? ucfirst($platform)) . ' : ' . $who . "\n" . $text,
                    'url' => '/?channel=' . rawurlencode($platform),
                    'at' => (string) ($m['created_at'] ?? $m['at'] ?? ''),
                );
            }
        }
        $total = 0;
        foreach ($channels as $n) {
            $total += $n;
        }
        return array('channels' => $channels, 'total' => $total, 'fresh' => array_values($fresh));
    }

    public static function codes(): array
    {
        $out = array();
        foreach (self::subscriptions() as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            if ($code !== '') {
                $out[$code] = $code;
            }
        }
        return array_values($out);
    }

    public static function dispatch(string $root, bool $primeOnly = false, array $extra = array()): array
    {
        $feed = self::feed($root);
        foreach ($extra as $item) {
            if (is_array($item) && !empty($item['id'])) {
                $feed['fresh'][] = $item;
            }
        }
        $cursorFile = self::dir() . '/push-cursor-v2.json';
        $cursor = array();
        if (is_file($cursorFile)) {
            $loaded = json_decode((string) @file_get_contents($cursorFile), true);
            if (is_array($loaded)) {
                $cursor = $loaded;
            }
        }
        $known = array();
        foreach ((array) ($cursor['ids'] ?? array()) as $id) {
            $known[(string) $id] = true;
        }
        $ids = array();
        $news = array();
        foreach ($feed['fresh'] as $item) {
            $ids[] = $item['id'];
            if (!isset($known[$item['id']])) {
                $news[] = $item;
            }
        }
        $first = !is_file($cursorFile);
        if ($primeOnly) {
            self::writeCursor($known, $ids);
            return array('sent' => 0, 'fresh' => count($feed['fresh']), 'primed' => $first);
        }
        usort($news, static function (array $a, array $b): int {
            return strtotime((string) ($a['at'] ?? '')) <=> strtotime((string) ($b['at'] ?? ''));
        });
        $queue = array_slice($news, $first ? -5 : -8);
        $sent = 0;
        $subs = count(self::subscriptions());
        foreach ($queue as $item) {
            $n = self::broadcast(array(
                'title' => 'Paisible Fly',
                'body' => $item['body'],
                'tag' => (string) $item['id'],
                'url' => $item['url'],
                'channel' => $item['channel'],
                'badge' => (int) ($feed['total'] ?? 0),
            ));
            if ($n > 0 || $subs === 0) {
                $known[(string) $item['id']] = true;
                $sent += $n;
            }
        }
        foreach ($ids as $id) {
            if (!isset($known[(string) $id]) && !self::inQueue($id, $queue)) {
                $known[(string) $id] = true;
            }
        }
        self::writeCursor($known, array());
        return array('sent' => $sent, 'fresh' => count($queue), 'primed' => $first);
    }

    /**
     * Un seul appareil par agent : le plus récent.
     * Évite deux notifications pour le même message.
     *
     * @param array<string,mixed> $subs
     * @return array<string,array<string,mixed>>
     */
    private static function latestPerAgent(array $subs): array
    {
        $best = null;
        $bestAt = '';
        foreach ($subs as $endpoint => $row) {
            if (!is_array($row)) {
                continue;
            }
            $ep = trim((string) ($row['endpoint'] ?? $endpoint));
            if ($ep === '') {
                continue;
            }
            $row['endpoint'] = $ep;
            $at = (string) ($row['at'] ?? '');
            if ($best === null || strcmp($at, $bestAt) >= 0) {
                $best = $row;
                $bestAt = $at;
            }
        }
        if ($best === null) {
            return array();
        }
        return array((string) $best['endpoint'] => $best);
    }

    /** Un même texte ne part qu’une fois : le second envoi est ignoré. */
    private static function claimSend(string $body): bool
    {
        $body = trim($body);
        if ($body === '') {
            return true;
        }
        $file = '/home/u764834466/domains/paisiblefly.com/public_html/generated/work-push-once.json';
        if (!is_dir(dirname($file))) {
            $file = self::dir() . '/push-once.json';
        }
        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            return true;
        }
        if (!flock($fh, LOCK_EX)) {
            fclose($fh);
            return true;
        }
        $raw = stream_get_contents($fh);
        $data = json_decode($raw !== false ? $raw : '', true);
        if (!is_array($data)) {
            $data = array();
        }
        $now = time();
        foreach ($data as $k => $ts) {
            if ($now - (int) $ts > 90) {
                unset($data[$k]);
            }
        }
        $key = md5($body);
        if (isset($data[$key])) {
            flock($fh, LOCK_UN);
            fclose($fh);
            return false;
        }
        $data[$key] = $now;
        rewind($fh);
        ftruncate($fh, 0);
        fwrite($fh, json_encode($data));
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        return true;
    }

    /** @param array<string,mixed> $bundle @param array<string,mixed> $item */
    public static function sendBundle(array $bundle, array $item): int
    {
        $vapid = array(
            'public' => (string) ($bundle['public'] ?? ''),
            'private_pem' => (string) ($bundle['private_pem'] ?? ''),
        );
        if ($vapid['private_pem'] === '' || $vapid['public'] === '') {
            return 0;
        }
        if (!self::claimSend((string) ($item['body'] ?? ''))) {
            return 1;
        }
        $item['title'] = 'Paisible Fly';
        $item['tag'] = 'pf-' . substr(md5((string) ($item['body'] ?? '')), 0, 16);
        $json = json_encode($item, JSON_UNESCAPED_UNICODE);
        $sent = 0;
        foreach (self::latestPerAgent((array) ($bundle['subs'] ?? array())) as $endpoint => $row) {
            if (!is_array($row)) {
                continue;
            }
            $ep = trim((string) ($row['endpoint'] ?? $endpoint));
            $code = self::deliver($ep, (string) ($row['p256dh'] ?? ''), (string) ($row['auth'] ?? ''), (string) $json, $vapid);
            if ($code >= 200 && $code < 300) {
                $sent++;
                break;
            }
        }
        return $sent;
    }

    public static function sendNow(string $root, array $item): int
    {
        $feed = self::feed($root);
        $item['title'] = 'Paisible Fly';
        $item['badge'] = (int) ($feed['total'] ?? 0);
        if (trim((string) ($item['tag'] ?? '')) === '') {
            $item['tag'] = (string) ($item['id'] ?? ('pf-' . time()));
        }
        return self::broadcast($item);
    }

    public static function broadcast(array $payload): int
    {
        $vapid = self::vapid();
        if (empty($vapid['private_pem'])) {
            return 0;
        }
        if (!self::claimSend((string) ($payload['body'] ?? ''))) {
            return 1;
        }
        $payload['title'] = 'Paisible Fly';
        $payload['tag'] = 'pf-' . substr(md5((string) ($payload['body'] ?? '')), 0, 16);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $sent = 0;
        $all = self::subscriptions();
        $changed = false;
        foreach (self::latestPerAgent($all) as $endpoint => $row) {
            $code = self::deliver((string) $endpoint, (string) ($row['p256dh'] ?? ''), (string) ($row['auth'] ?? ''), (string) $json, $vapid);
            if ($code === 404 || $code === 410) {
                unset($all[$endpoint]);
                $changed = true;
                continue;
            }
            if ($code >= 200 && $code < 300) {
                $sent++;
                break;
            }
        }
        if ($changed) {
            self::writeSubscriptions($all);
        }
        return $sent;
    }

    private static function deliver(string $endpoint, string $p256, string $auth, string $payload, array $vapid): int
    {
        $ua = self::b64urlDecode($p256);
        $secret = self::b64urlDecode($auth);
        if (strlen($ua) !== 65 || strlen($secret) < 8) {
            return 0;
        }
        $eph = openssl_pkey_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'));
        if ($eph === false) {
            return 0;
        }
        $det = openssl_pkey_get_details($eph);
        $local = "\x04" . str_pad((string) $det['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad((string) $det['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $shared = openssl_pkey_derive(self::pemPublic($ua), $eph, 32);
        if (!is_string($shared) || $shared === '') {
            return 0;
        }
        if (strlen($shared) < 32) {
            $shared = str_pad($shared, 32, "\0", STR_PAD_LEFT);
        } elseif (strlen($shared) > 32) {
            $shared = substr($shared, -32);
        }
        $info = "WebPush: info\x00" . $ua . $local;
        $ikm = hash_hkdf('sha256', $shared, 32, $info, $secret);
        $salt = random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);
        $plain = $payload . "\x02";
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if (!is_string($cipher) || !is_string($tag) || $tag === '') {
            return 0;
        }
        $body = $salt . pack('N', 4096) . chr(strlen($local)) . $local . $cipher . $tag;
        $parts = parse_url($endpoint);
        $aud = (string) ($parts['scheme'] ?? 'https') . '://' . (string) ($parts['host'] ?? '');
        $jwt = self::jwt((string) $vapid['private_pem'], $aud, 'mailto:noreply@paisiblefly.com');
        $headers = array(
            'Authorization: vapid t=' . $jwt . ', k=' . (string) $vapid['public'],
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'TTL: 86400',
            'Urgency: high',
            'Content-Length: ' . strlen($body),
        );
        if (stripos($endpoint, 'push.apple.com') !== false) {
            $headers[] = 'apns-priority: 10';
            $headers[] = 'apns-push-type: alert';
            $headers[] = 'apns-topic: work.paisiblefly.com';
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            $opts = array(
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => array_merge($headers, array('Expect:')),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 12,
            );
            if (defined('CURL_HTTP_VERSION_2_0')) {
                $opts[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_2_0;
            }
            curl_setopt_array($ch, $opts);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return $code;
        }
        return 0;
    }

    private static function jwt(string $pem, string $aud, string $sub): string
    {
        $head = self::b64url(json_encode(array('typ' => 'JWT', 'alg' => 'ES256')));
        $body = self::b64url(json_encode(array('aud' => $aud, 'exp' => time() + 43200, 'sub' => $sub)));
        $data = $head . '.' . $body;
        $sig = '';
        openssl_sign($data, $sig, $pem, OPENSSL_ALGO_SHA256);
        return $data . '.' . self::b64url(self::derToRaw($sig));
    }

    private static function derToRaw(string $der): string
    {
        $pos = 0;
        if (strlen($der) < 8 || ord($der[$pos++]) !== 0x30) {
            return $der;
        }
        $len = ord($der[$pos++]);
        if ($len & 0x80) {
            $pos += ($len & 0x7f);
        }
        if (ord($der[$pos++]) !== 0x02) {
            return $der;
        }
        $rLen = ord($der[$pos++]);
        $r = substr($der, $pos, $rLen);
        $pos += $rLen;
        if (ord($der[$pos++]) !== 0x02) {
            return $der;
        }
        $sLen = ord($der[$pos++]);
        $s = substr($der, $pos, $sLen);
        $r = ltrim($r, "\x00");
        $s = ltrim($s, "\x00");
        return str_pad($r, 32, "\0", STR_PAD_LEFT) . str_pad($s, 32, "\0", STR_PAD_LEFT);
    }

    private static function pemPublic(string $raw): string
    {
        $prefix = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
        $der = $prefix . $raw;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function inQueue(string $id, array $queue): bool
    {
        foreach ($queue as $item) {
            if ((string) ($item['id'] ?? '') === $id) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string,bool> $known */
    private static function writeCursor(array $known, array $also): void
    {
        foreach ($also as $id) {
            $known[(string) $id] = true;
        }
        $ids = array_keys($known);
        if (count($ids) > 500) {
            $ids = array_slice($ids, -500);
        }
        @file_put_contents(self::dir() . '/push-cursor-v2.json', json_encode(array('ids' => array_values($ids), 'at' => date('c'))));
    }

    /** @param array<string,mixed> $vapid */
    private static function publishBundle(array $vapid): void
    {
        static $busy = false;
        if ($busy) {
            return;
        }
        $busy = true;
        $bundle = json_encode(array(
            'public' => (string) ($vapid['public'] ?? ''),
            'private_pem' => (string) ($vapid['private_pem'] ?? ''),
            'secret' => (string) ($vapid['secret'] ?? ''),
            'subs' => self::subscriptions(),
        ), JSON_UNESCAPED_UNICODE);
        $here = str_replace('\\', '/', __DIR__);
        $doc = str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? $here));
        $dirs = array(
            dirname($here, 2) . '/paisiblefly.com/public_html/generated',
            dirname($here, 3) . '/paisiblefly.com/public_html/generated',
            dirname($doc) . '/paisiblefly.com/public_html/generated',
            dirname($doc, 2) . '/paisiblefly.com/public_html/generated',
            dirname($doc, 3) . '/paisiblefly.com/public_html/generated',
            '/home/u764834466/domains/paisiblefly.com/public_html/generated',
        );
        foreach ($dirs as $dir) {
            $dir = rtrim(str_replace('\\', '/', $dir), '/');
            if ($dir === '' || !is_dir($dir)) {
                continue;
            }
            @file_put_contents($dir . '/work-push.json', $bundle, LOCK_EX);
        }
        $busy = false;
    }

    private static function mirrorSecret(string $secret): void
    {
        if ($secret === '') {
            return;
        }
        $targets = array(
            '/home/u764834466/domains/paisiblefly.com/public_html/generated/work-vapid-secret.txt',
            dirname(__DIR__, 2) . '/paisiblefly.com/public_html/generated/work-vapid-secret.txt',
        );
        foreach ($targets as $path) {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                continue;
            }
            @file_put_contents($path, $secret, LOCK_EX);
        }
    }

    private static function subscriptions(): array
    {
        $file = self::dir() . '/push-subs.json';
        if (!is_file($file)) {
            return array();
        }
        $raw = json_decode((string) @file_get_contents($file), true);
        return is_array($raw) ? $raw : array();
    }

    private static function writeSubscriptions(array $all): bool
    {
        return @file_put_contents(self::dir() . '/push-subs.json', json_encode($all)) !== false;
    }

    private static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    private static function b64urlDecode(string $text): string
    {
        $text = strtr($text, '-_', '+/');
        $pad = strlen($text) % 4;
        if ($pad) {
            $text .= str_repeat('=', 4 - $pad);
        }
        $out = base64_decode($text, true);
        return is_string($out) ? $out : '';
    }
}
