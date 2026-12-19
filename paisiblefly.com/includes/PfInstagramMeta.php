<?php
/**
 * Connexion Instagram Messaging via Facebook Login (Page + compte IG Business).
 *
 * Pourquoi pas instagram.com/oauth ?
 * → « Invalid platform app » si l’App ID est une app Facebook/WhatsApp
 *   sans produit « Instagram API with Instagram Login ».
 *
 * Ce flux utilise facebook.com/dialog/oauth + scopes Pages valides,
 * puis récupère le compte Instagram Business lié à la Page
 * (comme demandé dans l’assistant : IG lié à une page Facebook).
 *
 * Réutilise App ID / Secret (API FACEBOOK).
 * Stockage : generated/instagram-meta.json
 *
 * URI à ajouter dans Facebook Login → Valid OAuth Redirect URIs :
 *   https://paisiblefly.com/instagram-meta-callback.php
 */
class PfInstagramMeta
{
    public const GRAPH_VERSION = 'v23.0';
    /*
     * Scopes Pages pour lire la Page + Instagram Business lié.
     * Ne pas demander pages_read_engagement (Invalid Scopes sur beaucoup d’apps).
     */
    public const SCOPES = 'business_management,pages_show_list,pages_manage_metadata,pages_messaging';

    /** @param array<string,mixed>|null $cfg */
    public static function generatedDir($cfg = null): string
    {
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            return rtrim((string) $cfg['paths']['generated'], '/\\');
        }
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** @param array<string,mixed>|null $cfg */
    public static function storePath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/instagram-meta.json';
    }

    /** @param array<string,mixed>|null $cfg */
    public static function stateDir($cfg = null): string
    {
        $dir = self::generatedDir($cfg) . '/instagram-oauth';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** @param array<string,mixed>|null $cfg @return array<string,mixed> */
    public static function load($cfg = null): array
    {
        $path = self::storePath($cfg);
        $base = [
            'connected' => false,
            'user_id' => '',
            'user_name' => '',
            'user_token' => '',
            'page_id' => '',
            'page_name' => '',
            'page_token' => '',
            'ig_user_id' => '',
            'ig_username' => '',
            'connected_at' => '',
            'connected_by' => '',
            'permissions' => '',
        ];
        if (!is_file($path)) {
            return $base;
        }
        $raw = @file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return $base;
        }
        return array_merge($base, $data);
    }

    /** @param array<string,mixed> $data @param array<string,mixed>|null $cfg */
    public static function save(array $data, $cfg = null): bool
    {
        $dir = self::generatedDir($cfg);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $data['updated_at'] = date('c');
        return (bool) @file_put_contents(
            self::storePath($cfg),
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /** @param array<string,mixed>|null $cfg @return array{app_id:string,app_secret:string} */
    public static function appCredentials($cfg = null): array
    {
        require_once __DIR__ . '/PfWhatsAppMeta.php';
        $wa = PfWhatsAppMeta::load($cfg);
        return [
            'app_id' => (string) ($wa['app_id'] ?? ''),
            'app_secret' => (string) ($wa['app_secret'] ?? ''),
        ];
    }

    public static function callbackUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'paisiblefly.com');
        return ($https ? 'https://' : 'http://') . $host . '/instagram-meta-callback.php';
    }

    /** @param array<string,mixed>|null $cfg */
    public static function publicStatus($cfg = null): array
    {
        $d = self::load($cfg);
        $cred = self::appCredentials($cfg);
        return [
            'success' => true,
            'configured' => $cred['app_id'] !== '' && $cred['app_secret'] !== '',
            'connected' => !empty($d['connected']) && $d['user_token'] !== '',
            'user_name' => (string) ($d['user_name'] ?? ''),
            'page_id' => (string) ($d['page_id'] ?? ''),
            'page_name' => (string) ($d['page_name'] ?? ''),
            'ig_user_id' => (string) ($d['ig_user_id'] ?? ''),
            'ig_username' => (string) ($d['ig_username'] ?? ''),
            'connected_at' => (string) ($d['connected_at'] ?? ''),
            'redirect_uri' => self::callbackUrl(),
            'has_instagram_account' => (string) ($d['ig_user_id'] ?? '') !== '',
        ];
    }

    /**
     * @param array<string,mixed>|null $cfg
     * @return array{url:string,state:string}
     */
    public static function beginOAuth(string $adminId, string $adminName, $cfg = null): array
    {
        $cred = self::appCredentials($cfg);
        if ($cred['app_id'] === '' || $cred['app_secret'] === '') {
            throw new InvalidArgumentException(
                'Configurez d’abord App ID / App Secret dans Paramètres → API FACEBOOK.'
            );
        }
        $state = bin2hex(random_bytes(24));
        $payload = [
            'state' => $state,
            'admin_id' => $adminId,
            'admin_name' => $adminName,
            'channel' => 'instagram',
            'created_at' => time(),
            'expires_at' => time() + 900,
        ];
        $file = self::stateDir($cfg) . '/' . $state . '.json';
        if (!@file_put_contents($file, json_encode($payload, JSON_UNESCAPED_UNICODE), LOCK_EX)) {
            throw new RuntimeException('Impossible de démarrer OAuth Instagram.');
        }

        $params = http_build_query([
            'client_id' => $cred['app_id'],
            'redirect_uri' => self::callbackUrl(),
            'state' => $state,
            'scope' => self::SCOPES,
            'response_type' => 'code',
            'auth_type' => 'reauthenticate',
            'display' => 'popup',
        ]);
        $url = 'https://www.facebook.com/' . self::GRAPH_VERSION . '/dialog/oauth?' . $params;
        return ['url' => $url, 'state' => $state];
    }

    /** @param array<string,mixed>|null $cfg @return array<string,mixed>|null */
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

    /** @param array<string,mixed>|null $cfg */
    public static function exchangeCode(string $code, string $adminId, string $adminName, $cfg = null): array
    {
        $cred = self::appCredentials($cfg);
        $tok = self::httpGet('https://graph.facebook.com/' . self::GRAPH_VERSION . '/oauth/access_token', [
            'client_id' => $cred['app_id'],
            'client_secret' => $cred['app_secret'],
            'redirect_uri' => self::callbackUrl(),
            'code' => $code,
        ]);
        $userToken = (string) ($tok['access_token'] ?? '');
        if ($userToken === '') {
            throw new RuntimeException('Jeton Facebook introuvable.');
        }

        /* Échange éventuel en jeton long */
        try {
            $long = self::httpGet('https://graph.facebook.com/' . self::GRAPH_VERSION . '/oauth/access_token', [
                'grant_type' => 'fb_exchange_token',
                'client_id' => $cred['app_id'],
                'client_secret' => $cred['app_secret'],
                'fb_exchange_token' => $userToken,
            ]);
            if (!empty($long['access_token'])) {
                $userToken = (string) $long['access_token'];
            }
        } catch (Throwable $e) {
            /* garder le jeton court */
        }

        $me = self::httpGet('https://graph.facebook.com/' . self::GRAPH_VERSION . '/me', [
            'fields' => 'id,name',
            'access_token' => $userToken,
        ]);

        $pages = self::httpGet('https://graph.facebook.com/' . self::GRAPH_VERSION . '/me/accounts', [
            'fields' => 'id,name,access_token,instagram_business_account{id,username,name}',
            'access_token' => $userToken,
        ]);

        $pageId = '';
        $pageName = '';
        $pageToken = '';
        $igUserId = '';
        $igUsername = '';
        $list = isset($pages['data']) && is_array($pages['data']) ? $pages['data'] : [];
        foreach ($list as $page) {
            if (!is_array($page)) {
                continue;
            }
            $ig = isset($page['instagram_business_account']) && is_array($page['instagram_business_account'])
                ? $page['instagram_business_account'] : null;
            if ($ig && !empty($ig['id'])) {
                $pageId = (string) ($page['id'] ?? '');
                $pageName = (string) ($page['name'] ?? '');
                $pageToken = (string) ($page['access_token'] ?? '');
                $igUserId = (string) ($ig['id'] ?? '');
                $igUsername = (string) ($ig['username'] ?? ($ig['name'] ?? ''));
                break;
            }
        }

        if ($igUserId === '') {
            throw new RuntimeException(
                'Aucune page Facebook avec un compte Instagram Business lié n’a été trouvée. '
                . 'Dans Instagram, liez le compte pro à une Page Facebook (admin), puis réessayez.'
            );
        }

        $data = self::load($cfg);
        $data['connected'] = true;
        $data['user_id'] = (string) ($me['id'] ?? '');
        $data['user_name'] = (string) ($me['name'] ?? '');
        $data['user_token'] = $userToken;
        $data['page_id'] = $pageId;
        $data['page_name'] = $pageName;
        $data['page_token'] = $pageToken;
        $data['ig_user_id'] = $igUserId;
        $data['ig_username'] = $igUsername;
        $data['permissions'] = self::SCOPES;
        $data['connected_at'] = date('c');
        $data['connected_by'] = $adminId !== '' ? $adminId : $adminName;
        if (!self::save($data, $cfg)) {
            throw new RuntimeException('Impossible d’enregistrer la connexion Instagram.');
        }
        return self::publicStatus($cfg);
    }

    /** @param array<string,mixed>|null $cfg */
    public static function disconnect($cfg = null): array
    {
        $data = self::load($cfg);
        $data['connected'] = false;
        $data['user_id'] = '';
        $data['user_name'] = '';
        $data['user_token'] = '';
        $data['page_id'] = '';
        $data['page_name'] = '';
        $data['page_token'] = '';
        $data['ig_user_id'] = '';
        $data['ig_username'] = '';
        $data['permissions'] = '';
        $data['connected_at'] = '';
        $data['connected_by'] = '';
        self::save($data, $cfg);
        return self::publicStatus($cfg);
    }

    /**
     * @param array<string,string|int> $query
     * @return array<string,mixed>
     */
    public static function httpGet(string $url, array $query = []): array
    {
        if ($query) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($query);
        }
        $body = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'PaisibleFlyInstagramMeta/1.0',
            ]);
            $body = (string) curl_exec($ch);
            curl_close($ch);
        } else {
            $body = (string) @file_get_contents($url);
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException('Réponse Graph API invalide.');
        }
        if (isset($data['error'])) {
            $msg = is_array($data['error'])
                ? (string) ($data['error']['message'] ?? 'Erreur Graph API')
                : 'Erreur Graph API';
            throw new RuntimeException($msg);
        }
        return $data;
    }
}
