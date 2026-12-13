<?php
/**
 * TikTok Business Messaging — OAuth + tokens + sync DM.
 * Auth authorize : Login Kit (www.tiktok.com).
 * Tokens / messages : business-api.tiktok.com (open_api/v1.3).
 * Stockage : generated/tiktok.json (+ états OAuth temporaires).
 */
class PfTikTok
{
    public const AUTH_URL = 'https://www.tiktok.com/v2/auth/authorize/';
    /** @deprecated Login Kit — conservé en secours */
    public const TOKEN_URL = 'https://open.tiktokapis.com/v2/oauth/token/';
    public const REVOKE_URL = 'https://open.tiktokapis.com/v2/oauth/revoke/';
    public const USER_INFO_URL = 'https://open.tiktokapis.com/v2/user/info/';
    public const BUSINESS_API_BASE = 'https://business-api.tiktok.com/open_api/v1.3';
    public const BUSINESS_TOKEN_URL = 'https://business-api.tiktok.com/open_api/v1.3/tt_user/oauth2/token/';
    public const BUSINESS_REFRESH_URL = 'https://business-api.tiktok.com/open_api/v1.3/tt_user/oauth2/refresh_token/';
    /** Scopes Business Messaging (Chatwoot / TikTok BM API). */
    public const DEFAULT_SCOPES = 'user.info.basic,user.info.username,user.info.stats,user.info.profile,user.account.type,user.insights,message.list.read,message.list.send,message.list.manage';

    public static function generatedDir($cfg = null): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function storePath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/tiktok.json';
    }

    public static function stateDir($cfg = null): string
    {
        $dir = self::generatedDir($cfg) . '/tiktok-oauth';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * @return array<string,mixed>
     */
    public static function defaults(): array
    {
        return [
            'app_name' => 'Paisible Fly - Agency',
            'client_key' => '',
            'client_secret' => '',
            'scopes' => self::DEFAULT_SCOPES,
            'connected' => false,
            'access_token' => '',
            'refresh_token' => '',
            'token_type' => 'Bearer',
            'expires_at' => 0,
            'refresh_expires_at' => 0,
            'open_id' => '',
            'business_id' => '',
            'scope_granted' => '',
            'display_name' => '',
            'avatar_url' => '',
            'messaging_api' => false,
            'webhook_dm_registered' => false,
            'last_sync_at' => 0,
            'last_sync_error' => '',
            'connected_at' => '',
            'updated_at' => '',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function load($cfg = null): array
    {
        $defaults = self::defaults();
        $path = self::storePath($cfg);
        $raw = [];
        if (is_file($path)) {
            $decoded = json_decode((string) @file_get_contents($path), true);
            if (is_array($decoded)) {
                $raw = $decoded;
            }
        }
        $data = array_merge($defaults, $raw);

        /* Fallback env / config (comme Meta) — ne remplace pas une valeur déjà saisie */
        $envKey = '';
        $envSecret = '';
        if (is_array($cfg) && isset($cfg['tiktok']) && is_array($cfg['tiktok'])) {
            $envKey = trim((string) ($cfg['tiktok']['client_key'] ?? ''));
            $envSecret = trim((string) ($cfg['tiktok']['client_secret'] ?? ''));
        }
        if ($envKey === '') {
            $envKey = trim((string) (getenv('TIKTOK_CLIENT_KEY') ?: getenv('PF_TIKTOK_CLIENT_KEY') ?: ''));
        }
        if ($envSecret === '') {
            $envSecret = trim((string) (getenv('TIKTOK_CLIENT_SECRET') ?: getenv('PF_TIKTOK_CLIENT_SECRET') ?: ''));
        }
        if (trim((string) $data['client_key']) === '' && $envKey !== '') {
            $data['client_key'] = $envKey;
        }
        if (trim((string) $data['client_secret']) === '' && $envSecret !== '') {
            $data['client_secret'] = $envSecret;
        }

        return $data;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function save(array $data, $cfg = null): bool
    {
        $dir = self::generatedDir($cfg);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $merged = array_merge(self::defaults(), $data);
        $merged['updated_at'] = date('c');
        $json = json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return $json !== false
            && @file_put_contents(self::storePath($cfg), $json, LOCK_EX) !== false;
    }

    public static function callbackUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'paisiblefly.com');
        return ($https ? 'https://' : 'http://') . $host . '/tiktok-callback.php';
    }

    /** URL de rappel Webhooks TikTok (portal → Webhooks → URL de rappel). */
    public static function webhookUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'paisiblefly.com');
        return ($https ? 'https://' : 'http://') . $host . '/webhook.php';
    }

    public static function webhookLogDir($cfg = null): string
    {
        $dir = self::generatedDir($cfg) . '/tiktok-webhooks';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function webhookLogPath($cfg = null): string
    {
        return self::webhookLogDir($cfg) . '/webhook_log.txt';
    }

    public static function webhookEventsPath($cfg = null): string
    {
        return self::webhookLogDir($cfg) . '/events.json';
    }

    /**
     * Vérifie l’en-tête TikTok-Signature (HMAC-SHA256).
     * @return array{ok:bool,reason:string,timestamp:int}
     */
    public static function verifyWebhookSignature(string $rawBody, string $signatureHeader, string $clientSecret, int $maxAgeSec = 300): array
    {
        $signatureHeader = trim($signatureHeader);
        if ($signatureHeader === '') {
            return ['ok' => false, 'reason' => 'signature_missing', 'timestamp' => 0];
        }
        if (trim($clientSecret) === '') {
            return ['ok' => false, 'reason' => 'secret_missing', 'timestamp' => 0];
        }
        $ts = 0;
        $sig = '';
        foreach (explode(',', $signatureHeader) as $part) {
            $part = trim($part);
            if (strpos($part, 't=') === 0) {
                $ts = (int) substr($part, 2);
            } elseif (strpos($part, 's=') === 0) {
                $sig = substr($part, 2);
            }
        }
        if ($ts <= 0 || $sig === '') {
            return ['ok' => false, 'reason' => 'signature_malformed', 'timestamp' => $ts];
        }
        if (abs(time() - $ts) > $maxAgeSec) {
            return ['ok' => false, 'reason' => 'signature_expired', 'timestamp' => $ts];
        }
        $expected = hash_hmac('sha256', $ts . '.' . $rawBody, $clientSecret);
        if (!hash_equals($expected, $sig)) {
            return ['ok' => false, 'reason' => 'signature_mismatch', 'timestamp' => $ts];
        }
        return ['ok' => true, 'reason' => 'ok', 'timestamp' => $ts];
    }

    /**
     * Enregistre un événement webhook (log texte + JSON récent pour l’admin).
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $meta
     */
    public static function appendWebhookEvent(array $payload, array $meta = [], $cfg = null): void
    {
        $dir = self::webhookLogDir($cfg);
        $row = [
            'received_at' => date('c'),
            'event' => (string) ($payload['event'] ?? ($meta['event'] ?? '')),
            'client_key' => (string) ($payload['client_key'] ?? ''),
            'user_openid' => (string) ($payload['user_openid'] ?? ''),
            'create_time' => (int) ($payload['create_time'] ?? 0),
            'content' => $payload['content'] ?? null,
            'verified' => !empty($meta['verified']),
            'verify_reason' => (string) ($meta['verify_reason'] ?? ''),
            'ip' => (string) ($meta['ip'] ?? ''),
            'raw_preview' => (string) ($meta['raw_preview'] ?? ''),
        ];

        $line = '[' . date('Y-m-d H:i:s') . '] '
            . 'event=' . ($row['event'] !== '' ? $row['event'] : 'unknown')
            . ' verified=' . (!empty($row['verified']) ? '1' : '0')
            . ' openid=' . ($row['user_openid'] !== '' ? $row['user_openid'] : '-')
            . ' ip=' . ($row['ip'] !== '' ? $row['ip'] : '-')
            . "\n"
            . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n---\n";
        @file_put_contents(self::webhookLogPath($cfg), $line, FILE_APPEND | LOCK_EX);

        $events = [];
        $ep = self::webhookEventsPath($cfg);
        if (is_file($ep)) {
            $decoded = json_decode((string) @file_get_contents($ep), true);
            if (is_array($decoded)) {
                $events = $decoded;
            }
        }
        array_unshift($events, $row);
        $events = array_slice($events, 0, 80);
        @file_put_contents($ep, json_encode($events, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function recentWebhookEvents(int $limit = 30, $cfg = null): array
    {
        $limit = max(1, min(80, $limit));
        $ep = self::webhookEventsPath($cfg);
        if (!is_file($ep)) {
            return [];
        }
        $decoded = json_decode((string) @file_get_contents($ep), true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_slice($decoded, 0, $limit);
    }

    /**
     * @return array{success:bool,configured:bool,connected:bool,client_key:string,client_secret_set:bool,client_secret_hint:string,scopes:string,app_name:string,redirect_uri:string,open_id:string,display_name:string,avatar_url:string,scope_granted:string,connected_at:string,expires_at:int,token_valid:bool}
     */
    public static function publicStatus($cfg = null): array
    {
        $d = self::load($cfg);
        $key = trim((string) ($d['client_key'] ?? ''));
        $secret = trim((string) ($d['client_secret'] ?? ''));
        $hint = '';
        if ($secret !== '') {
            $hint = strlen($secret) > 10
                ? (substr($secret, 0, 4) . '…' . substr($secret, -4))
                : '********';
        }
        $expiresAt = (int) ($d['expires_at'] ?? 0);
        $connected = !empty($d['connected']) && trim((string) ($d['access_token'] ?? '')) !== '';
        return [
            'success' => true,
            'configured' => $key !== '' && $secret !== '',
            'connected' => $connected,
            'client_key' => $key,
            'client_secret_set' => $secret !== '',
            'client_secret_hint' => $hint,
            'scopes' => (string) ($d['scopes'] ?? self::DEFAULT_SCOPES),
            'app_name' => (string) ($d['app_name'] ?? 'Paisible Fly - Agency'),
            'redirect_uri' => self::callbackUrl(),
            'webhook_url' => self::webhookUrl(),
            'webhook_events_count' => count(self::recentWebhookEvents(80, $cfg)),
            'open_id' => (string) ($d['open_id'] ?? ''),
            'business_id' => (string) (($d['business_id'] ?? '') !== '' ? $d['business_id'] : ($d['open_id'] ?? '')),
            'display_name' => (string) ($d['display_name'] ?? ''),
            'avatar_url' => (string) ($d['avatar_url'] ?? ''),
            'scope_granted' => (string) ($d['scope_granted'] ?? ''),
            'messaging_api' => !empty($d['messaging_api']),
            'webhook_dm_registered' => !empty($d['webhook_dm_registered']),
            'has_message_scopes' => self::hasMessageScopes((string) ($d['scope_granted'] ?? ($d['scopes'] ?? ''))),
            'last_sync_at' => (int) ($d['last_sync_at'] ?? 0),
            'last_sync_error' => (string) ($d['last_sync_error'] ?? ''),
            'connected_at' => (string) ($d['connected_at'] ?? ''),
            'expires_at' => $expiresAt,
            'token_valid' => $connected && ($expiresAt === 0 || $expiresAt > time()),
        ];
    }

    public static function hasMessageScopes(string $scopeCsv): bool
    {
        $parts = array_filter(array_map('trim', explode(',', strtolower($scopeCsv))));
        foreach (['message.list.read', 'message.list.send', 'message.list.manage'] as $need) {
            if (in_array($need, $parts, true)) {
                return true;
            }
        }
        return false;
    }

    /** Assure les scopes messaging même si l’ancien store n’avait que user.info.basic. */
    public static function effectiveScopes($cfg = null): string
    {
        $d = self::load($cfg);
        $scopes = trim(str_replace(' ', '', (string) ($d['scopes'] ?? '')));
        if ($scopes === '' || !self::hasMessageScopes($scopes)) {
            return self::DEFAULT_SCOPES;
        }
        return $scopes;
    }

    /**
     * @return array{success:bool,message:string}
     */
    public static function saveCredentials(
        string $clientKey,
        string $clientSecret,
        string $scopes = '',
        string $appName = '',
        $cfg = null
    ): array {
        $d = self::load($cfg);
        $clientKey = trim($clientKey);
        $clientSecret = trim($clientSecret);
        $scopes = trim(str_replace(' ', '', $scopes !== '' ? $scopes : (string) ($d['scopes'] ?? self::DEFAULT_SCOPES)));
        if ($scopes === '') {
            $scopes = self::DEFAULT_SCOPES;
        }
        if ($clientKey === '') {
            throw new InvalidArgumentException('Client Key TikTok requis.');
        }
        if ($clientSecret === '') {
            $clientSecret = (string) ($d['client_secret'] ?? '');
        }
        if ($clientSecret === '') {
            throw new InvalidArgumentException('Client Secret TikTok requis (premier enregistrement).');
        }
        $d['client_key'] = $clientKey;
        $d['client_secret'] = $clientSecret;
        $d['scopes'] = $scopes;
        if (trim($appName) !== '') {
            $d['app_name'] = trim($appName);
        }
        if (!self::save($d, $cfg)) {
            throw new RuntimeException('Impossible d’enregistrer TikTok.');
        }
        $st = self::publicStatus($cfg);
        $st['message'] = 'Identifiants TikTok enregistrés.';
        return $st;
    }

    /**
     * @return array{url:string,state:string}
     */
    public static function beginOAuth(string $adminId, string $adminName, $cfg = null): array
    {
        $d = self::load($cfg);
        $key = trim((string) ($d['client_key'] ?? ''));
        $secret = trim((string) ($d['client_secret'] ?? ''));
        if ($key === '' || $secret === '') {
            throw new InvalidArgumentException(
                'Configurez d’abord Client Key / Client Secret dans Paramètres → API → TikTok.'
            );
        }
        $state = bin2hex(random_bytes(24));
        $payload = [
            'state' => $state,
            'admin_id' => $adminId,
            'admin_name' => $adminName,
            'created_at' => time(),
            'expires_at' => time() + 900,
        ];
        $file = self::stateDir($cfg) . '/' . $state . '.json';
        if (!@file_put_contents($file, json_encode($payload, JSON_UNESCAPED_UNICODE), LOCK_EX)) {
            throw new RuntimeException('Impossible de démarrer OAuth TikTok.');
        }

        $params = http_build_query([
            'client_key' => $key,
            'response_type' => 'code',
            'scope' => self::effectiveScopes($cfg),
            'redirect_uri' => self::callbackUrl(),
            'state' => $state,
        ]);
        return [
            'url' => self::AUTH_URL . '?' . $params,
            'state' => $state,
        ];
    }

    /** @return array<string,mixed>|null */
    public static function consumeState(string $state, $cfg = null): ?array
    {
        $state = preg_replace('/[^a-f0-9]/', '', strtolower($state)) ?: '';
        if (strlen($state) < 32) {
            return null;
        }
        $file = self::stateDir($cfg) . '/' . $state . '.json';
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        @unlink($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return null;
        }
        if ((int) ($data['expires_at'] ?? 0) < time()) {
            return null;
        }
        return $data;
    }

    /**
     * Échange le code OAuth contre access/refresh tokens (Business Messaging API).
     * @return array<string,mixed>
     */
    public static function exchangeCode(string $code, string $adminId, string $adminName, $cfg = null): array
    {
        $d = self::load($cfg);
        $key = trim((string) ($d['client_key'] ?? ''));
        $secret = trim((string) ($d['client_secret'] ?? ''));
        if ($key === '' || $secret === '') {
            throw new RuntimeException('Identifiants TikTok manquants.');
        }
        $code = rawurldecode(trim($code));
        $tok = self::exchangeBusinessAuthCode($key, $secret, $code);
        $now = time();
        $d['connected'] = true;
        $d['messaging_api'] = true;
        $d['access_token'] = (string) ($tok['access_token'] ?? '');
        $d['refresh_token'] = (string) ($tok['refresh_token'] ?? '');
        $d['token_type'] = (string) ($tok['token_type'] ?? 'Bearer');
        $d['expires_at'] = $now + (int) ($tok['expires_in'] ?? 86400);
        $d['refresh_expires_at'] = $now + (int) ($tok['refresh_token_expires_in'] ?? ($tok['refresh_expires_in'] ?? 31536000));
        $d['open_id'] = (string) ($tok['open_id'] ?? '');
        $d['business_id'] = (string) ($tok['open_id'] ?? '');
        $d['scope_granted'] = (string) ($tok['scope'] ?? '');
        $d['scopes'] = self::effectiveScopes($cfg);
        $d['connected_at'] = date('c');
        $d['connected_by'] = $adminId !== '' ? $adminId : 'admin';
        $d['connected_by_name'] = $adminName !== '' ? $adminName : 'Admin';
        $d['last_sync_error'] = '';

        try {
            $info = self::fetchBusinessProfile((string) $d['access_token'], (string) $d['business_id']);
            if (!empty($info['display_name'])) {
                $d['display_name'] = (string) $info['display_name'];
            }
            if (!empty($info['profile_image'])) {
                $d['avatar_url'] = (string) $info['profile_image'];
            } elseif (!empty($info['avatar_url'])) {
                $d['avatar_url'] = (string) $info['avatar_url'];
            }
        } catch (Throwable $e) {
            try {
                $info = self::fetchUserInfo((string) $d['access_token']);
                if (!empty($info['display_name'])) {
                    $d['display_name'] = (string) $info['display_name'];
                }
                if (!empty($info['avatar_url'])) {
                    $d['avatar_url'] = (string) $info['avatar_url'];
                }
            } catch (Throwable $e2) {
                /* Profil optionnel */
            }
        }

        if (!self::save($d, $cfg)) {
            throw new RuntimeException('Impossible d’enregistrer la session TikTok.');
        }

        try {
            self::updateBusinessWebhook($cfg);
            $d = self::load($cfg);
            $d['webhook_dm_registered'] = true;
            self::save($d, $cfg);
        } catch (Throwable $e) {
            $d = self::load($cfg);
            $d['webhook_dm_registered'] = false;
            $d['last_sync_error'] = 'Webhook DM : ' . $e->getMessage();
            self::save($d, $cfg);
        }

        return self::publicStatus($cfg);
    }

    /**
     * @return array<string,mixed>
     */
    private static function exchangeBusinessAuthCode(string $clientId, string $clientSecret, string $authCode): array
    {
        $json = self::httpJsonPost(self::BUSINESS_TOKEN_URL, [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'grant_type' => 'authorization_code',
            'auth_code' => $authCode,
            'redirect_uri' => self::callbackUrl(),
        ]);
        $data = isset($json['data']) && is_array($json['data']) ? $json['data'] : $json;
        if ((int) ($json['code'] ?? 0) !== 0 && empty($data['access_token'])) {
            $msg = (string) ($json['message'] ?? 'Échec OAuth Business Messaging');
            throw new RuntimeException($msg !== '' ? $msg : 'Échec OAuth Business Messaging');
        }
        if (trim((string) ($data['access_token'] ?? '')) === '') {
            throw new RuntimeException(
                'Access token manquant. Activez Business Messaging sur l’app TikTok et reconnectez le compte.'
            );
        }
        return $data;
    }

    /**
     * @return array<string,mixed>
     */
    public static function refreshAccessToken($cfg = null): array
    {
        $d = self::load($cfg);
        $key = trim((string) ($d['client_key'] ?? ''));
        $secret = trim((string) ($d['client_secret'] ?? ''));
        $refresh = trim((string) ($d['refresh_token'] ?? ''));
        if ($key === '' || $secret === '' || $refresh === '') {
            throw new RuntimeException('Refresh token TikTok indisponible.');
        }

        $tok = [];
        try {
            $json = self::httpJsonPost(self::BUSINESS_REFRESH_URL, [
                'client_id' => $key,
                'client_secret' => $secret,
                'grant_type' => 'refresh_token',
                'refresh_token' => $refresh,
            ]);
            $tok = isset($json['data']) && is_array($json['data']) ? $json['data'] : $json;
            if ((int) ($json['code'] ?? 0) !== 0 && empty($tok['access_token'])) {
                throw new RuntimeException((string) ($json['message'] ?? 'Refresh Business échoué'));
            }
            $d['messaging_api'] = true;
        } catch (Throwable $e) {
            /* Secours Login Kit si ancien jeton */
            $tok = self::httpFormPost(self::TOKEN_URL, [
                'client_key' => $key,
                'client_secret' => $secret,
                'grant_type' => 'refresh_token',
                'refresh_token' => $refresh,
            ]);
            self::assertTokenOk($tok);
            $d['messaging_api'] = false;
        }

        $now = time();
        $d['access_token'] = (string) ($tok['access_token'] ?? '');
        if (!empty($tok['refresh_token'])) {
            $d['refresh_token'] = (string) $tok['refresh_token'];
        }
        $d['expires_at'] = $now + (int) ($tok['expires_in'] ?? 86400);
        $refreshExp = (int) ($tok['refresh_token_expires_in'] ?? ($tok['refresh_expires_in'] ?? 0));
        if ($refreshExp > 0) {
            $d['refresh_expires_at'] = $now + $refreshExp;
        }
        if (!empty($tok['open_id'])) {
            $d['open_id'] = (string) $tok['open_id'];
            $d['business_id'] = (string) $tok['open_id'];
        }
        if (!empty($tok['scope'])) {
            $d['scope_granted'] = (string) $tok['scope'];
        }
        $d['connected'] = true;
        if (!self::save($d, $cfg)) {
            throw new RuntimeException('Impossible d’enregistrer le refresh TikTok.');
        }
        return self::publicStatus($cfg);
    }

    /**
     * Retourne un access_token valide (rafraîchit si besoin).
     */
    public static function getValidAccessToken($cfg = null): string
    {
        $d = self::load($cfg);
        $token = trim((string) ($d['access_token'] ?? ''));
        if ($token === '') {
            throw new RuntimeException('Compte TikTok non connecté.');
        }
        $expires = (int) ($d['expires_at'] ?? 0);
        if ($expires > 0 && $expires <= (time() + 120)) {
            self::refreshAccessToken($cfg);
            $d = self::load($cfg);
            $token = trim((string) ($d['access_token'] ?? ''));
        }
        if ($token === '') {
            throw new RuntimeException('Access token TikTok invalide.');
        }
        return $token;
    }

    /**
     * @return array{success:bool,connected:bool,message?:string}
     */
    public static function disconnect($cfg = null): array
    {
        $d = self::load($cfg);
        $token = trim((string) ($d['access_token'] ?? ''));
        $key = trim((string) ($d['client_key'] ?? ''));
        $secret = trim((string) ($d['client_secret'] ?? ''));
        if ($token !== '' && $key !== '' && $secret !== '') {
            try {
                self::httpFormPost(self::REVOKE_URL, [
                    'client_key' => $key,
                    'client_secret' => $secret,
                    'token' => $token,
                ], false);
            } catch (Throwable $e) {
                /* ignore revoke errors */
            }
        }
        $d['connected'] = false;
        $d['access_token'] = '';
        $d['refresh_token'] = '';
        $d['expires_at'] = 0;
        $d['refresh_expires_at'] = 0;
        $d['open_id'] = '';
        $d['scope_granted'] = '';
        $d['display_name'] = '';
        $d['avatar_url'] = '';
        $d['connected_at'] = '';
        self::save($d, $cfg);
        $st = self::publicStatus($cfg);
        $st['message'] = 'Compte TikTok déconnecté.';
        return $st;
    }

    /**
     * @return array{open_id?:string,display_name?:string,avatar_url?:string,profile_image?:string,username?:string}
     */
    public static function fetchUserInfo(string $accessToken): array
    {
        $fields = 'open_id,union_id,avatar_url,display_name';
        $url = self::USER_INFO_URL . '?fields=' . rawurlencode($fields);
        $json = self::httpGetJson($url, [
            'Authorization: Bearer ' . $accessToken,
        ]);
        $user = [];
        if (isset($json['data']['user']) && is_array($json['data']['user'])) {
            $user = $json['data']['user'];
        }
        return [
            'open_id' => (string) ($user['open_id'] ?? ''),
            'display_name' => (string) ($user['display_name'] ?? ''),
            'avatar_url' => (string) ($user['avatar_url'] ?? ''),
        ];
    }

    /**
     * Profil Business Account (API Business).
     * @return array{display_name?:string,profile_image?:string,username?:string}
     */
    public static function fetchBusinessProfile(string $accessToken, string $businessId): array
    {
        $businessId = trim($businessId);
        if ($businessId === '') {
            return [];
        }
        $fields = json_encode(['username', 'display_name', 'profile_image'], JSON_UNESCAPED_UNICODE);
        $url = self::BUSINESS_API_BASE . '/business/get/?' . http_build_query([
            'business_id' => $businessId,
            'fields' => $fields,
        ]);
        $json = self::httpBusinessRequest('GET', $url, null, $accessToken);
        $data = isset($json['data']) && is_array($json['data']) ? $json['data'] : [];
        return [
            'username' => (string) ($data['username'] ?? ''),
            'display_name' => (string) ($data['display_name'] ?? ''),
            'profile_image' => (string) ($data['profile_image'] ?? ''),
        ];
    }

    /**
     * Enregistre l’URL de rappel pour les messages privés (DIRECT_MESSAGE).
     * @return array<string,mixed>
     */
    public static function updateBusinessWebhook($cfg = null): array
    {
        $d = self::load($cfg);
        $appId = trim((string) ($d['client_key'] ?? ''));
        $secret = trim((string) ($d['client_secret'] ?? ''));
        if ($appId === '' || $secret === '') {
            throw new RuntimeException('Client Key / Secret requis pour le webhook DM.');
        }
        $json = self::httpJsonPost(self::BUSINESS_API_BASE . '/business/webhook/update/', [
            'app_id' => $appId,
            'secret' => $secret,
            'event_type' => 'DIRECT_MESSAGE',
            'callback_url' => self::webhookUrl(),
        ]);
        if ((int) ($json['code'] ?? -1) !== 0) {
            throw new RuntimeException((string) ($json['message'] ?? 'Échec enregistrement webhook DM'));
        }
        return is_array($json['data'] ?? null) ? $json['data'] : $json;
    }

    /**
     * Liste les conversations (90 derniers jours).
     * @return list<array<string,mixed>>
     */
    public static function listConversations(string $conversationType = 'SINGLE', int $limit = 20, $cfg = null): array
    {
        $d = self::load($cfg);
        $token = self::getValidAccessToken($cfg);
        $businessId = trim((string) (($d['business_id'] ?? '') !== '' ? $d['business_id'] : ($d['open_id'] ?? '')));
        if ($businessId === '') {
            throw new RuntimeException('business_id TikTok manquant — reconnectez le compte.');
        }
        $limit = max(1, min(50, $limit));
        $url = self::BUSINESS_API_BASE . '/business/message/conversation/list/?' . http_build_query([
            'business_id' => $businessId,
            'conversation_type' => $conversationType,
            'limit' => $limit,
        ]);
        $json = self::httpBusinessRequest('GET', $url, null, $token);
        $data = isset($json['data']) && is_array($json['data']) ? $json['data'] : [];
        $list = isset($data['conversations']) && is_array($data['conversations']) ? $data['conversations'] : [];
        $out = [];
        foreach ($list as $row) {
            if (is_array($row)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * @return array{messages:list<array<string,mixed>>,participants:list<array<string,mixed>>}
     */
    public static function listMessages(string $conversationId, $cfg = null): array
    {
        $d = self::load($cfg);
        $token = self::getValidAccessToken($cfg);
        $businessId = trim((string) (($d['business_id'] ?? '') !== '' ? $d['business_id'] : ($d['open_id'] ?? '')));
        $conversationId = trim($conversationId);
        if ($businessId === '' || $conversationId === '') {
            return ['messages' => [], 'participants' => []];
        }
        $url = self::BUSINESS_API_BASE . '/business/message/content/list/?' . http_build_query([
            'business_id' => $businessId,
            'conversation_id' => $conversationId,
        ]);
        $json = self::httpBusinessRequest('GET', $url, null, $token);
        $data = isset($json['data']) && is_array($json['data']) ? $json['data'] : [];
        $messages = isset($data['messages']) && is_array($data['messages']) ? $data['messages'] : [];
        $participants = isset($data['participants']) && is_array($data['participants']) ? $data['participants'] : [];
        return [
            'messages' => array_values(array_filter($messages, 'is_array')),
            'participants' => array_values(array_filter($participants, 'is_array')),
        ];
    }

    /**
     * Synchronise les DM TikTok vers generated/social-inbox/tiktok.json.
     * @return array{success:bool,imported:int,conversations:int,message:string,error?:string}
     */
    public static function syncMessagesToInbox($cfg = null, bool $force = false): array
    {
        if (!class_exists('PfSocialInbox', false) && is_file(dirname(__DIR__) . '/includes/PfSocialInbox.php')) {
            require_once dirname(__DIR__) . '/includes/PfSocialInbox.php';
        }
        if (!class_exists('PfSocialInbox', false)) {
            return ['success' => false, 'imported' => 0, 'conversations' => 0, 'message' => 'PfSocialInbox manquant.', 'error' => 'no_inbox'];
        }

        $d = self::load($cfg);
        if (empty($d['connected']) || trim((string) ($d['access_token'] ?? '')) === '') {
            return ['success' => false, 'imported' => 0, 'conversations' => 0, 'message' => 'Compte TikTok non connecté.', 'error' => 'not_connected'];
        }

        $last = (int) ($d['last_sync_at'] ?? 0);
        if (!$force && $last > 0 && (time() - $last) < 15) {
            return [
                'success' => true,
                'imported' => 0,
                'conversations' => 0,
                'message' => 'Sync récente (attente 15 s).',
                'skipped' => true,
            ];
        }

        $imported = 0;
        $convCount = 0;
        $errors = [];
        $businessId = trim((string) (($d['business_id'] ?? '') !== '' ? $d['business_id'] : ($d['open_id'] ?? '')));

        foreach (['SINGLE', 'STRANGER'] as $ctype) {
            try {
                $convs = self::listConversations($ctype, 25, $cfg);
            } catch (Throwable $e) {
                $errors[] = $ctype . ': ' . $e->getMessage();
                continue;
            }
            foreach ($convs as $conv) {
                $cid = trim((string) ($conv['conversation_id'] ?? ''));
                if ($cid === '') {
                    continue;
                }
                $convCount++;
                try {
                    $pack = self::listMessages($cid, $cfg);
                } catch (Throwable $e) {
                    $errors[] = $cid . ': ' . $e->getMessage();
                    continue;
                }
                $peerName = $cid;
                foreach ($pack['participants'] as $p) {
                    $role = strtoupper((string) ($p['role'] ?? ''));
                    if ($role === 'PERSONAL_ACCOUNT' || $role === 'PERSONAL') {
                        $peerName = trim((string) ($p['display_name'] ?? ($p['username'] ?? $peerName))) ?: $peerName;
                        break;
                    }
                }
                foreach ($pack['messages'] as $m) {
                    if (!is_array($m)) {
                        continue;
                    }
                    $msgId = trim((string) ($m['message_id'] ?? ''));
                    $body = '';
                    $type = strtoupper((string) ($m['message_type'] ?? ($m['type'] ?? 'TEXT')));
                    if (isset($m['text']) && is_array($m['text'])) {
                        $body = trim((string) ($m['text']['body'] ?? ''));
                    } elseif (isset($m['text']) && is_string($m['text'])) {
                        $body = trim($m['text']);
                    }
                    if ($body === '') {
                        if ($type === 'IMAGE' || isset($m['image'])) {
                            $body = '[image]';
                        } elseif ($type === 'SHARE_POST' || isset($m['share_post'])) {
                            $body = '[publication TikTok]';
                        } elseif ($type === 'STICKER' || isset($m['sticker'])) {
                            $body = '[sticker]';
                        } else {
                            $body = '[' . strtolower($type !== '' ? $type : 'message') . ']';
                        }
                    }
                    $fromRole = strtoupper((string) (($m['from_user']['role'] ?? '') ?: ''));
                    $fromId = trim((string) (($m['from_user']['id'] ?? '') ?: ($m['sender'] ?? '')));
                    $direction = 'in';
                    if ($fromRole === 'BUSINESS_ACCOUNT' || ($businessId !== '' && $fromId === $businessId)) {
                        $direction = 'out';
                    }
                    $ts = (int) ($m['timestamp'] ?? 0);
                    if ($ts > 2000000000000) {
                        $ts = (int) floor($ts / 1000);
                    }
                    if ($ts <= 0) {
                        $ts = time();
                    }
                    PfSocialInbox::upsertMessage('tiktok', [
                        'id' => $msgId !== '' ? $msgId : ('tt_' . md5($cid . $body . $ts)),
                        'peer_id' => $cid,
                        'name' => $peerName,
                        'body' => $body,
                        'type' => strtolower($type) ?: 'text',
                        'direction' => $direction,
                        'timestamp' => $ts,
                    ], $cfg);
                    $imported++;
                }
            }
        }

        $d = self::load($cfg);
        $d['last_sync_at'] = time();
        $d['last_sync_error'] = $errors ? implode(' | ', array_slice($errors, 0, 3)) : '';
        self::save($d, $cfg);

        $ok = $imported > 0 || $errors === [];
        $firstErr = $errors ? (string) $errors[0] : '';
        $friendly = self::friendlySyncError($firstErr);
        $msg = $imported > 0
            ? ($imported . ' message(s) synchronisé(s) · ' . $convCount . ' conversation(s).')
            : ($firstErr !== ''
                ? $friendly
                : 'Aucune conversation trouvée sur les 90 derniers jours.');

        return [
            'success' => $ok || $imported > 0,
            'imported' => $imported,
            'conversations' => $convCount,
            'message' => $msg,
            'error' => $firstErr,
        ];
    }

    /**
     * Envoie un DM texte via Business Messaging API.
     * @return array{ok:bool,error?:string,message_id?:string}
     */
    public static function sendTextMessage(string $conversationId, string $text, $cfg = null): array
    {
        $conversationId = trim($conversationId);
        $text = trim($text);
        if ($conversationId === '' || $text === '') {
            return ['ok' => false, 'error' => 'conversation_id ou texte manquant'];
        }
        if (mb_strlen($text) > 6000) {
            $text = mb_substr($text, 0, 6000);
        }
        try {
            $d = self::load($cfg);
            $token = self::getValidAccessToken($cfg);
            $businessId = trim((string) (($d['business_id'] ?? '') !== '' ? $d['business_id'] : ($d['open_id'] ?? '')));
            if ($businessId === '') {
                return ['ok' => false, 'error' => 'business_id manquant'];
            }
            $json = self::httpBusinessRequest(
                'POST',
                self::BUSINESS_API_BASE . '/business/message/send/',
                [
                    'business_id' => $businessId,
                    'recipient_type' => 'CONVERSATION',
                    'recipient' => $conversationId,
                    'message_type' => 'TEXT',
                    'text' => ['body' => $text],
                ],
                $token
            );
            if ((int) ($json['code'] ?? -1) !== 0) {
                return [
                    'ok' => false,
                    'error' => (string) ($json['message'] ?? 'Envoi TikTok échoué'),
                ];
            }
            $mid = '';
            if (isset($json['data']['message']['message_id'])) {
                $mid = (string) $json['data']['message']['message_id'];
            }
            return ['ok' => true, 'message_id' => $mid];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private static function keynaHandledPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/tiktok-keyna-handled.json';
    }

    private static function alreadyKeynaHandled(string $messageId, $cfg = null): bool
    {
        $messageId = trim($messageId);
        if ($messageId === '') {
            return false;
        }
        $path = self::keynaHandledPath($cfg);
        if (!is_file($path)) {
            return false;
        }
        $raw = @file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || !is_array($data['ids'] ?? null)) {
            return false;
        }
        return in_array($messageId, $data['ids'], true);
    }

    private static function markKeynaHandled(string $messageId, $cfg = null): void
    {
        $messageId = trim($messageId);
        if ($messageId === '') {
            return;
        }
        $path = self::keynaHandledPath($cfg);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $data = ['ids' => []];
        if (is_file($path)) {
            $raw = @file_get_contents($path);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded) && is_array($decoded['ids'] ?? null)) {
                $data = $decoded;
            }
        }
        $ids = $data['ids'];
        if (!in_array($messageId, $ids, true)) {
            $ids[] = $messageId;
        }
        if (count($ids) > 400) {
            $ids = array_slice($ids, -400);
        }
        $data['ids'] = array_values($ids);
        @file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * Keyna auto-réponse sur DM TikTok entrant (webhook).
     * @param array<string,mixed> $payload
     * @return array{ok:bool,skipped?:string,error?:string}
     */
    public static function maybeReplyWithKeyna(array $payload, $cfg = null): array
    {
        $event = strtolower(trim((string) ($payload['event'] ?? '')));
        if ($event === '' || strpos($event, 'im') === false || $event === 'im_mark_read_msg' || $event === 'im_send_msg') {
            return ['ok' => true, 'skipped' => 'event'];
        }

        $content = $payload['content'] ?? null;
        if (is_string($content)) {
            $decoded = json_decode($content, true);
            $content = is_array($decoded) ? $decoded : ['text' => ['body' => $content]];
        }
        if (!is_array($content)) {
            $content = [];
        }

        $businessId = trim((string) ($payload['user_openid'] ?? ''));
        $fromRole = strtoupper(trim((string) ($content['from_user']['role'] ?? '')));
        $fromId = trim((string) ($content['from_user']['id'] ?? ($content['from'] ?? '')));
        if ($fromRole === 'BUSINESS_ACCOUNT' || ($businessId !== '' && $fromId === $businessId)) {
            return ['ok' => true, 'skipped' => 'own_message'];
        }

        $conversationId = trim((string) ($content['conversation_id'] ?? ''));
        if ($conversationId === '') {
            $conversationId = trim((string) (
                $content['from_user']['id']
                ?? ($content['from_user_id'] ?? ($payload['from_user_id'] ?? ''))
            ));
        }
        if ($conversationId === '') {
            return ['ok' => true, 'skipped' => 'no_conversation'];
        }

        $body = '';
        if (isset($content['text']) && is_array($content['text'])) {
            $body = trim((string) ($content['text']['body'] ?? ''));
        } elseif (isset($content['text']) && is_string($content['text'])) {
            $body = trim($content['text']);
        }
        if ($body === '' || $body[0] === '[') {
            return ['ok' => true, 'skipped' => 'empty_or_media'];
        }

        $msgId = trim((string) (
            $content['message_id']
            ?? ($content['server_message_id'] ?? ($payload['msg_id'] ?? ($payload['message_id'] ?? '')))
        ));
        if ($msgId === '') {
            $msgId = 'ttk_' . md5($conversationId . '|' . $body);
        }
        if (self::alreadyKeynaHandled($msgId, $cfg)) {
            return ['ok' => true, 'skipped' => 'duplicate'];
        }
        self::markKeynaHandled($msgId, $cfg);

        $name = trim((string) (
            $content['from_user']['display_name']
            ?? ($content['display_name'] ?? ($payload['nickname'] ?? 'Client TikTok'))
        ));
        if ($name === '') {
            $name = 'Client TikTok';
        }

        require_once __DIR__ . '/PfAgentAi.php';
        $agentId = 'pub';
        if (is_array($cfg) && isset($cfg['unipile']['agent_id'])) {
            $agentId = trim((string) $cfg['unipile']['agent_id']) ?: 'pub';
        }
        $history = [['role' => 'user', 'content' => $body]];
        $result = PfAgentAi::chat($history, $cfg, $agentId, [
            'language' => 'fr',
            'channel' => 'tiktok',
            'profile' => ['nom' => $name, 'telephone' => ''],
            'local_hour' => (int) date('G'),
        ]);
        $reply = trim((string) ($result['reply'] ?? ($result['message'] ?? '')));
        $reply = trim(preg_replace('/\[\[UI:\{.*?\}\]\]/su', '', $reply) ?? $reply);
        if ($reply === '' || empty($result['success'])) {
            return ['ok' => false, 'error' => (string) ($result['message'] ?? 'agent_failed')];
        }

        $sent = self::sendTextMessage($conversationId, $reply, $cfg);
        if (!empty($sent['ok'])) {
            if (!class_exists('PfSocialInbox', false) && is_file(__DIR__ . '/PfSocialInbox.php')) {
                require_once __DIR__ . '/PfSocialInbox.php';
            }
            if (class_exists('PfSocialInbox', false)) {
                PfSocialInbox::upsertMessage('tiktok', [
                    'id' => 'keyna_' . ($sent['message_id'] ?? bin2hex(random_bytes(4))),
                    'peer_id' => $conversationId,
                    'name' => $name,
                    'body' => $reply,
                    'type' => 'text',
                    'direction' => 'out',
                    'timestamp' => time(),
                ], $cfg);
            }
        }
        return !empty($sent['ok'])
            ? ['ok' => true]
            : ['ok' => false, 'error' => (string) ($sent['error'] ?? 'send_failed')];
    }

    /** Message d’aide lisible pour les erreurs sync TikTok. */
    public static function friendlySyncError(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 'Sync TikTok impossible.';
        }
        $low = strtolower($raw);
        if (strpos($low, 'invalid app id') !== false || strpos($low, 'invalid app_id') !== false) {
            return 'Votre app TikTok (Client Key type « sbaw… ») n’a pas accès à Business Messaging. '
                . 'Créez / utilisez une app sur business-api.tiktok.com avec le produit « Business Messaging » approuvé, '
                . 'collez son App ID + Secret dans Paramètres → API → TikTok, puis Déconnecter / Reconnecter.';
        }
        if (strpos($low, 'scope') !== false || strpos($low, 'permission') !== false || strpos($low, 'not authorized') !== false) {
            return 'Droits messages manquants. Dans le portail TikTok, activez message.list.read / send / manage, '
                . 'puis reconnectez le compte Paisible Fly.';
        }
        if (strpos($low, 'business_id') !== false || strpos($low, 'open_id') !== false) {
            return 'Identifiant business manquant. Déconnectez puis reconnectez TikTok dans Intégrations.';
        }
        return 'Sync TikTok : ' . $raw;
    }

    /**
     * @param array<string,mixed> $tok
     */
    private static function assertTokenOk(array $tok): void
    {
        if (!empty($tok['error'])) {
            $desc = (string) ($tok['error_description'] ?? $tok['error'] ?? 'Erreur OAuth TikTok');
            throw new RuntimeException($desc);
        }
        if (trim((string) ($tok['access_token'] ?? '')) === '') {
            throw new RuntimeException('Access token TikTok manquant.');
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function httpJsonPost(string $url, array $payload): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('JSON TikTok invalide.');
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 35,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                    'Cache-Control: no-cache',
                ],
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new RuntimeException('TikTok HTTP JSON : ' . ($err ?: 'échec cURL'));
            }
            $json = json_decode((string) $raw, true);
            if (!is_array($json)) {
                throw new RuntimeException('Réponse TikTok JSON invalide.');
            }
            return $json;
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'content' => $body,
                'timeout' => 35,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        $json = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($json)) {
            throw new RuntimeException('Réponse TikTok JSON invalide.');
        }
        return $json;
    }

    /**
     * @param array<string,mixed>|null $payload
     * @return array<string,mixed>
     */
    private static function httpBusinessRequest(string $method, string $url, $payload, string $accessToken): array
    {
        $method = strtoupper($method);
        $headers = [
            'Access-Token: ' . $accessToken,
            'Accept: application/json',
        ];
        $body = null;
        if ($payload !== null) {
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers[] = 'Content-Type: application/json';
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 35,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_CUSTOMREQUEST => $method,
            ];
            if ($body !== null) {
                $opts[CURLOPT_POSTFIELDS] = $body;
            }
            curl_setopt_array($ch, $opts);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new RuntimeException('TikTok Business API : ' . ($err ?: 'échec'));
            }
            $json = json_decode((string) $raw, true);
            if (!is_array($json)) {
                throw new RuntimeException('Réponse Business API invalide.');
            }
            if ((int) ($json['code'] ?? 0) !== 0) {
                throw new RuntimeException((string) ($json['message'] ?? ('code ' . ($json['code'] ?? '?'))));
            }
            return $json;
        }
        throw new RuntimeException('cURL requis pour TikTok Business Messaging.');
    }

    /**
     * @param array<string,string> $fields
     * @return array<string,mixed>
     */
    private static function httpFormPost(string $url, array $fields, bool $throwOnHttpError = true): array
    {
        $body = http_build_query($fields);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/x-www-form-urlencoded',
                    'Cache-Control: no-cache',
                ],
            ]);
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new RuntimeException('TikTok HTTP : ' . ($err ?: 'échec cURL'));
            }
            $json = json_decode((string) $raw, true);
            if (!is_array($json)) {
                throw new RuntimeException('Réponse TikTok invalide.');
            }
            if ($throwOnHttpError && $code >= 400 && empty($json['access_token']) && empty($json['error'])) {
                throw new RuntimeException('TikTok HTTP ' . $code);
            }
            return $json;
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\nCache-Control: no-cache\r\n",
                'content' => $body,
                'timeout' => 30,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            throw new RuntimeException('TikTok HTTP : échec réseau');
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            throw new RuntimeException('Réponse TikTok invalide.');
        }
        return $json;
    }

    /**
     * @param list<string> $headers
     * @return array<string,mixed>
     */
    private static function httpGetJson(string $url, array $headers = []): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 25,
                CURLOPT_HTTPHEADER => $headers,
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new RuntimeException('TikTok user.info : ' . ($err ?: 'échec'));
            }
            $json = json_decode((string) $raw, true);
            if (!is_array($json)) {
                throw new RuntimeException('Réponse user.info invalide.');
            }
            return $json;
        }
        $hdr = implode("\r\n", $headers);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => $hdr,
                'timeout' => 25,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        $json = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($json)) {
            throw new RuntimeException('Réponse user.info invalide.');
        }
        return $json;
    }
}
