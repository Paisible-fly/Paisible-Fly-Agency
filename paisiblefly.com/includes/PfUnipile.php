<?php
/**
 * Unipile — WhatsApp (et autres canaux) via API REST.
 * Config : generated/unipile.json (+ env UNIPILE_DSN / UNIPILE_API_KEY).
 * Mode principalement réactif + automatisations Keyna (relances / accueil / rappels) via PfKeynaAutomation + cron.
 */
declare(strict_types=1);

class PfUnipile
{
    public static function generatedDir($cfg = null): string
    {
        $root = null;
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $root = (string) $cfg['paths']['generated'];
        }
        if ($root === null || $root === '') {
            $root = dirname(__DIR__) . '/generated';
        }
        if (!is_dir($root)) {
            @mkdir($root, 0755, true);
        }
        return $root;
    }

    public static function configPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/unipile.json';
    }

    public static function chatsDir($cfg = null): string
    {
        $dir = self::generatedDir($cfg) . '/unipile-chats';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Deny from all\n");
        }
        return $dir;
    }

    /**
     * @return array{
     *   enabled:string,dsn:string,api_key:string,webhook_secret:string,
     *   agent_id:string,use_port_query:bool,account_ids:list<string>,updated_at:string
     * }
     */
    public static function loadConfig($cfg = null): array
    {
        $defaults = [
            'enabled' => '1',
            'dsn' => '',
            'api_key' => '',
            'webhook_secret' => '',
            'agent_id' => 'pub',
            'use_port_query' => true,
            'account_ids' => [],
            'updated_at' => '',
        ];
        if (is_array($cfg) && !empty($cfg['unipile']) && is_array($cfg['unipile'])) {
            $defaults = array_merge($defaults, $cfg['unipile']);
        }
        $path = self::configPath($cfg);
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw)) {
                $defaults = array_merge($defaults, $raw);
            }
        }
        $envDsn = trim((string) (getenv('UNIPILE_DSN') ?: getenv('PF_UNIPILE_DSN') ?: ''));
        $envKey = trim((string) (getenv('UNIPILE_API_KEY') ?: getenv('PF_UNIPILE_API_KEY') ?: ''));
        if ($envDsn !== '') {
            $defaults['dsn'] = $envDsn;
        }
        if ($envKey !== '') {
            $defaults['api_key'] = $envKey;
        }
        $keyFile = dirname(__DIR__) . '/config/unipile.key';
        if (trim((string) ($defaults['api_key'] ?? '')) === '' && is_file($keyFile)) {
            $k = trim((string) @file_get_contents($keyFile));
            if ($k !== '' && strpos($k, 'YOUR_') !== 0) {
                $defaults['api_key'] = $k;
            }
        }
        if (!is_array($defaults['account_ids'] ?? null)) {
            $defaults['account_ids'] = [];
        }
        $defaults['use_port_query'] = !empty($defaults['use_port_query']);
        return $defaults;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function saveConfig(array $data, $cfg = null): bool
    {
        $cur = self::loadConfig($cfg);
        $merged = array_merge($cur, $data);
        $merged['updated_at'] = date('c');
        $json = json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return $json !== false
            && @file_put_contents(self::configPath($cfg), $json, LOCK_EX) !== false;
    }

    public static function ensureSecret($cfg = null): string
    {
        $c = self::loadConfig($cfg);
        $sec = trim((string) ($c['webhook_secret'] ?? ''));
        if ($sec !== '') {
            return $sec;
        }
        try {
            $sec = bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            $sec = substr(md5((string) microtime(true)), 0, 32);
        }
        $c['webhook_secret'] = $sec;
        self::saveConfig($c, $cfg);
        return $sec;
    }

    public static function webhookUrl($cfg = null): string
    {
        $host = '';
        if (is_array($cfg) && !empty($cfg['site_url'])) {
            $host = rtrim((string) $cfg['site_url'], '/');
        }
        if ($host === '' && !empty($_SERVER['HTTP_HOST'])) {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
            $host = ($https ? 'https://' : 'http://') . (string) $_SERVER['HTTP_HOST'];
        }
        if ($host === '') {
            $host = 'https://paisiblefly.com';
        }
        $secret = self::ensureSecret($cfg);
        return rtrim($host, '/') . '/unipile-webhook.php?secret=' . rawurlencode($secret);
    }

    /**
     * Parse DSN dashboard → host + port.
     * Ex. "api45.unipile.com:17557" ou "https://api45.unipile.com:17557"
     *
     * @return array{host:string,port:int}
     */
    public static function parseDsn(string $dsn): array
    {
        $dsn = trim($dsn);
        $dsn = preg_replace('#^https?://#i', '', $dsn) ?: $dsn;
        $dsn = rtrim($dsn, '/');
        $host = $dsn;
        $port = 0;
        if (preg_match('/^([^:\/]+):(\d+)$/', $dsn, $m)) {
            $host = $m[1];
            $port = (int) $m[2];
        }
        return ['host' => $host, 'port' => $port];
    }

    public static function apiRoot($cfg = null): string
    {
        $c = self::loadConfig($cfg);
        $parsed = self::parseDsn((string) ($c['dsn'] ?? ''));
        $host = $parsed['host'] !== '' ? $parsed['host'] : 'api45.unipile.com';
        $port = $parsed['port'];
        if (!empty($c['use_port_query']) && $port > 0) {
            /* Hostinger bloque souvent les ports custom → port en query sur 443 */
            return 'https://' . $host . '/api/v1';
        }
        if ($port > 0) {
            return 'https://' . $host . ':' . $port . '/api/v1';
        }
        return 'https://' . $host . '/api/v1';
    }

    public static function apiPortQuery($cfg = null): string
    {
        $c = self::loadConfig($cfg);
        $parsed = self::parseDsn((string) ($c['dsn'] ?? ''));
        if (!empty($c['use_port_query']) && $parsed['port'] > 0) {
            return 'port=' . $parsed['port'];
        }
        return '';
    }

    /**
     * @param array<string,mixed> $opts
     * @return array{ok:bool,status:int,body:array|null,raw:string,error?:string}
     */
    public static function request(string $method, string $path, array $opts = [], $cfg = null): array
    {
        $c = self::loadConfig($cfg);
        $apiKey = trim((string) ($c['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'status' => 0, 'body' => null, 'raw' => '', 'error' => 'UNIPILE_API_KEY manquant'];
        }
        $url = rtrim(self::apiRoot($cfg), '/') . '/' . ltrim($path, '/');
        $pq = self::apiPortQuery($cfg);
        if ($pq !== '') {
            $url .= (strpos($url, '?') === false ? '?' : '&') . $pq;
        }

        $headers = [
            'Accept: application/json',
            'X-API-KEY: ' . $apiKey,
        ];
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'status' => 0, 'body' => null, 'raw' => '', 'error' => 'curl_init failed'];
        }
        $method = strtoupper($method);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, (int) ($opts['timeout'] ?? 45));
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);

        if (!empty($opts['multipart']) && is_array($opts['multipart'])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $opts['multipart']);
        } elseif (array_key_exists('json', $opts)) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($opts['json'], JSON_UNESCAPED_UNICODE));
        } elseif (!empty($opts['form']) && is_array($opts['form'])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($opts['form']));
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($raw === '' && $cerr !== '') {
            return ['ok' => false, 'status' => $status, 'body' => null, 'raw' => '', 'error' => $cerr];
        }
        $body = json_decode($raw, true);
        $error = null;
        if ($status < 200 || $status >= 300) {
            $error = 'HTTP ' . $status;
            if (is_array($body)) {
                $parts = [];
                foreach (['detail', 'title', 'message'] as $k) {
                    $v = $body[$k] ?? null;
                    if (is_string($v) && trim($v) !== '') {
                        $parts[] = trim($v);
                    } elseif (is_array($v) && $v !== []) {
                        $parts[] = (string) json_encode($v, JSON_UNESCAPED_UNICODE);
                    }
                }
                if (isset($body['errors'])) {
                    $err = $body['errors'];
                    if (is_string($err) && trim($err) !== '') {
                        $parts[] = trim($err);
                    } elseif (is_array($err) && $err !== []) {
                        $parts[] = (string) json_encode($err, JSON_UNESCAPED_UNICODE);
                    }
                }
                if ($parts !== []) {
                    $error .= ': ' . implode(' — ', array_values(array_unique($parts)));
                }
            }
        }
        return [
            'ok' => $status >= 200 && $status < 300,
            'status' => $status,
            'body' => is_array($body) ? $body : null,
            'raw' => $raw,
            'error' => $error,
        ];
    }

    /**
     * Convertit le markdown agent (**gras**) vers le format WhatsApp (*gras*).
     */
    public static function toWhatsAppText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/\*\*(.+?)\*\*/u', '*$1*', $text) ?? $text;
        $text = preg_replace('/__(.+?)__/u', '*$1*', $text) ?? $text;
        return trim($text);
    }

    /** Titre / nom en gras WhatsApp (évite le double *). */
    public static function boldWa(string $s): string
    {
        $s = trim($s);
        if ($s === '') {
            return '';
        }
        $s = trim($s, "* \t");
        if ($s === '') {
            return '';
        }
        return '*' . $s . '*';
    }

    /**
     * Met en gras uniquement les infos essentielles dans le message :
     * codes dossier, noms, titres d’offre / codes promo — pas de titre fixe « Paisible Fly ».
     */
    public static function emphasizeEssentials(string $body): string
    {
        $text = self::toWhatsAppText($body);
        if ($text === '') {
            return '';
        }

        /* Codes dossier : B-123-456, V-…, RDV-…, CP-…, etc. */
        $px = 'RDV|EEC|EXC|AT|AB|OE|TV|TC|TA|BH|BB|AV|CF|TM|SC|DV|PS|PP|PB|CP|B|T|N|V';
        $text = preg_replace_callback(
            '/(?<!\*)\b((?:' . $px . ')-\d{3}-\d{2,3})\b(?!\*)/iu',
            static function (array $m): string {
                return '*' . strtoupper($m[1]) . '*';
            },
            $text
        ) ?? $text;

        /* Libellés + valeur : Nom, Candidat, Offre, Titre, Destination, Statut… */
        $text = preg_replace_callback(
            '/\b(Nom(?:\s+complet)?|Candidat|Client|Demandeur|Offre|Titre(?:\s+de\s+l[’\']offre)?|Destination|Pays|Objet|Décision|Statut|Programme)\s*:\s*([^\n.*]+)/iu',
            static function (array $m): string {
                $label = trim($m[1]);
                $val = trim($m[2], " \t.,;");
                if ($val === '') {
                    return $m[0];
                }
                /* déjà en gras */
                if (strpos($val, '*') !== false) {
                    return $label . ' : ' . $val;
                }
                return $label . ' : *' . $val . '*';
            },
            $text
        ) ?? $text;

        /* Ligne courte type titre d’offre seule (entre guillemets ou « … ») */
        $text = preg_replace_callback(
            '/[«"]([^»"\n]{3,80})[»"]/u',
            static function (array $m): string {
                $inner = trim($m[1]);
                if ($inner === '' || strpos($inner, '*') !== false) {
                    return $m[0];
                }
                return '«*' . $inner . '*»';
            },
            $text
        ) ?? $text;

        return trim($text);
    }

    /**
     * Comptes connectés Unipile.
     *
     * @return list<array<string,mixed>>
     */
    public static function listAccounts($cfg = null): array
    {
        $res = self::request('GET', 'accounts', ['timeout' => 30], $cfg);
        if (empty($res['ok']) || !is_array($res['body'])) {
            return [];
        }
        $body = $res['body'];
        if (isset($body['items']) && is_array($body['items'])) {
            return array_values(array_filter($body['items'], 'is_array'));
        }
        if (isset($body['data']) && is_array($body['data'])) {
            return array_values(array_filter($body['data'], 'is_array'));
        }
        /* Liste plate */
        $out = [];
        foreach ($body as $k => $row) {
            if (is_array($row) && (isset($row['id']) || isset($row['account_id']))) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /** Premier compte WhatsApp (config account_ids ou découverte API). */
    public static function whatsappAccountId($cfg = null): string
    {
        return self::accountIdForType('WHATSAPP', $cfg);
    }

    /** Normalise un type Unipile (WHATSAPP / INSTAGRAM / TELEGRAM…). */
    public static function normalizeProviderType(string $type): string
    {
        $t = strtoupper(trim($type));
        if (in_array($t, ['WA', 'WHATSAPP', 'WHATSAPP_BUSINESS'], true) || strpos($t, 'WHATSAPP') !== false) {
            return 'WHATSAPP';
        }
        if (in_array($t, ['IG', 'INSTAGRAM'], true) || strpos($t, 'INSTAGRAM') !== false) {
            return 'INSTAGRAM';
        }
        if (in_array($t, ['TG', 'TELEGRAM'], true) || strpos($t, 'TELEGRAM') !== false) {
            return 'TELEGRAM';
        }
        if (in_array($t, ['TT', 'TIKTOK'], true) || strpos($t, 'TIKTOK') !== false) {
            return 'TIKTOK';
        }
        /* FACEBOOK / FB → Messenger (sauf Instagram déjà traité ci-dessus) */
        if (in_array($t, ['MESSENGER', 'FACEBOOK', 'FB'], true)
            || strpos($t, 'MESSENGER') !== false
            || strpos($t, 'FACEBOOK') !== false
            || strpos($t, 'FB') !== false) {
            return 'MESSENGER';
        }
        return $t;
    }

    /**
     * ID compte Unipile pour un canal (INSTAGRAM, TELEGRAM, WHATSAPP…).
     * Optionnel : generated/unipile.json → account_ids_by_type.INSTAGRAM
     */
    public static function accountIdForType(string $type, $cfg = null): string
    {
        $want = self::normalizeProviderType($type);
        if ($want === '') {
            return '';
        }
        $c = self::loadConfig($cfg);
        $byType = $c['account_ids_by_type'] ?? [];
        if (is_array($byType)) {
            foreach ([$want, strtolower($want)] as $k) {
                if (!empty($byType[$k])) {
                    $aid = trim((string) $byType[$k]);
                    if ($aid !== '') {
                        return $aid;
                    }
                }
            }
        }
        /* Ancien champ account_ids : réservé au WhatsApp uniquement */
        if ($want === 'WHATSAPP') {
            $allowed = $c['account_ids'] ?? [];
            if (is_array($allowed)) {
                foreach ($allowed as $aid) {
                    $aid = trim((string) $aid);
                    if ($aid !== '') {
                        return $aid;
                    }
                }
            }
        }
        foreach (self::listAccounts($cfg) as $acc) {
            $accType = self::normalizeProviderType((string) ($acc['type'] ?? $acc['account_type'] ?? $acc['provider'] ?? ''));
            if ($accType === $want) {
                return trim((string) ($acc['id'] ?? $acc['account_id'] ?? ''));
            }
        }
        /* Fallback Messenger : certains comptes Unipile sont typés FACEBOOK */
        if ($want === 'MESSENGER') {
            foreach (self::listAccounts($cfg) as $acc) {
                $raw = strtoupper((string) ($acc['type'] ?? $acc['account_type'] ?? $acc['provider'] ?? ''));
                if ($raw === '') {
                    continue;
                }
                if (strpos($raw, 'INSTAGRAM') !== false) {
                    continue;
                }
                if (strpos($raw, 'MESSENGER') !== false || strpos($raw, 'FACEBOOK') !== false) {
                    $aid = trim((string) ($acc['id'] ?? $acc['account_id'] ?? ''));
                    if ($aid !== '') {
                        return $aid;
                    }
                }
            }
        }
        return '';
    }

    /**
     * Nom d’affichage d’un chat Unipile (IG / TG / etc.) sans faux numéros.
     *
     * @param array<string,mixed> $row
     */
    public static function extractChatDisplayName(array $row, string $fallback = 'Contact'): string
    {
        $candidates = [
            $row['name'] ?? null,
            $row['title'] ?? null,
            $row['attendee_name'] ?? null,
            $row['display_name'] ?? null,
            $row['username'] ?? null,
            $row['public_identifier'] ?? null,
        ];
        if (!empty($row['attendees']) && is_array($row['attendees'])) {
            foreach ($row['attendees'] as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $candidates[] = $att['attendee_name'] ?? null;
                $candidates[] = $att['name'] ?? null;
                $candidates[] = $att['username'] ?? null;
                $candidates[] = $att['display_name'] ?? null;
                $candidates[] = $att['attendee_public_identifier'] ?? null;
                $candidates[] = $att['public_identifier'] ?? null;
            }
        }
        $chatId = trim((string) ($row['id'] ?? $row['chat_id'] ?? ''));
        foreach ($candidates as $cand) {
            $n = trim((string) $cand);
            if ($n === '' || $n === $chatId) {
                continue;
            }
            if (preg_match('/@lid\b/i', $n)) {
                continue;
            }
            return $n;
        }
        return $fallback;
    }

    /**
     * @param mixed $body
     * @return list<array<string,mixed>>
     */
    private static function chatListItems($body): array
    {
        if (!is_array($body)) {
            return [];
        }
        if (isset($body['items']) && is_array($body['items'])) {
            return $body['items'];
        }
        if (isset($body['data']) && is_array($body['data'])) {
            return $body['data'];
        }
        if (isset($body['chats']) && is_array($body['chats'])) {
            return $body['chats'];
        }
        return [];
    }

    /**
     * URL d’avatar / photo de profil depuis un objet chat Unipile.
     *
     * @param array<string,mixed> $row
     */
    public static function extractChatAvatarUrl(array $row): string
    {
        $keys = ['picture_url', 'avatar_url', 'photo_url', 'profile_picture', 'image_url', 'picture'];
        foreach ($keys as $k) {
            $v = trim((string) ($row[$k] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }
        if (!empty($row['attendees']) && is_array($row['attendees'])) {
            foreach ($row['attendees'] as $att) {
                if (!is_array($att)) {
                    continue;
                }
                foreach ($keys as $k) {
                    $v = trim((string) ($att[$k] ?? ''));
                    if ($v !== '') {
                        return $v;
                    }
                }
            }
        }
        return '';
    }

    /**
     * Photos de profil WhatsApp réelles (chats Unipile) : numéro => URL.
     *
     * @return array<string,string>
     */
    public static function whatsappProfilePictures($cfg = null, int $timeout = 8): array
    {
        $accountId = self::whatsappAccountId($cfg);
        if ($accountId === '') {
            return [];
        }
        $timeout = max(4, min(15, $timeout));
        $q = http_build_query(['account_id' => $accountId, 'limit' => 100]);
        $res = self::request('GET', 'chats?' . $q, ['timeout' => $timeout], $cfg);
        if (empty($res['ok']) || !is_array($res['body'])) {
            return [];
        }
        $out = [];
        foreach (self::chatListItems($res['body']) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $url = self::extractChatAvatarUrl($row);
            if ($url === '') {
                continue;
            }
            $cands = [];
            foreach (['public_identifier', 'phone_number', 'phone', 'attendee_public_identifier', 'provider_id', 'attendee_provider_id'] as $k) {
                if (!empty($row[$k])) {
                    $cands[] = (string) $row[$k];
                }
            }
            if (!empty($row['attendees']) && is_array($row['attendees'])) {
                foreach ($row['attendees'] as $att) {
                    if (!is_array($att)) {
                        continue;
                    }
                    foreach (['attendee_public_identifier', 'public_identifier', 'phone_number', 'phone', 'attendee_provider_id', 'provider_id'] as $k) {
                        if (!empty($att[$k])) {
                            $cands[] = (string) $att[$k];
                        }
                    }
                }
            }
            $phone = '';
            foreach ($cands as $cand) {
                $p = self::phoneFromProviderId((string) $cand);
                if ($p !== '') {
                    $phone = self::phoneKey($p);
                    break;
                }
            }
            if ($phone === '' || strlen($phone) < 8) {
                continue;
            }
            $out[$phone] = $url;
        }
        return $out;
    }

    /**
     * Liste des chats Unipile pour un type de compte.
     *
     * @return array{ok:bool,account_id:string,chats:list<array>,error?:string}
     */
    public static function listChatsByType(string $type, int $limit = 50, $cfg = null): array
    {
        $want = self::normalizeProviderType($type);
        if ($want === 'WHATSAPP') {
            return self::listWhatsAppChats($limit, $cfg);
        }
        $accountId = self::accountIdForType($want, $cfg);
        if ($accountId === '') {
            $labels = [
                'INSTAGRAM' => 'Instagram',
                'TELEGRAM' => 'Telegram',
                'MESSENGER' => 'Messenger',
            ];
            $label = $labels[$want] ?? $want;
            return [
                'ok' => false,
                'account_id' => '',
                'chats' => [],
                'error' => 'Aucun compte ' . $label . ' Unipile trouvé. Vérifiez la connexion Unipile.',
            ];
        }
        $limit = max(5, min(100, $limit));
        $q = http_build_query([
            'account_id' => $accountId,
            'limit' => $limit,
        ]);
        $res = self::request('GET', 'chats?' . $q, ['timeout' => 35], $cfg);
        $items = self::chatListItems($res['body'] ?? null);

        if ($want === 'MESSENGER' && (empty($res['ok']) || $items === [])) {
            foreach (['FACEBOOK', 'MESSENGER', 'FACEBOOK_MESSENGER'] as $atype) {
                $q2 = http_build_query(['account_type' => $atype, 'limit' => $limit]);
                $try = self::request('GET', 'chats?' . $q2, ['timeout' => 35], $cfg);
                if (empty($try['ok'])) {
                    continue;
                }
                $tryItems = self::chatListItems($try['body'] ?? null);
                $res = $try;
                $items = $tryItems;
                if ($items !== []) {
                    break;
                }
            }
        } elseif (empty($res['ok'])) {
            $q2 = http_build_query(['account_type' => $want, 'limit' => $limit]);
            $res = self::request('GET', 'chats?' . $q2, ['timeout' => 35], $cfg);
            $items = self::chatListItems($res['body'] ?? null);
        }

        /* Fallback multi-comptes : merger les chats de tous les comptes du même type */
        $messengerAccountIds = [];
        if ($items === []) {
            $seenIds = [];
            $merged = [];
            foreach (self::listAccounts($cfg) as $acc) {
                if (!is_array($acc)) {
                    continue;
                }
                $rawType = (string) ($acc['type'] ?? $acc['account_type'] ?? $acc['provider'] ?? '');
                $accType = self::normalizeProviderType($rawType);
                $aid = trim((string) ($acc['id'] ?? $acc['account_id'] ?? ''));
                if ($aid === '') {
                    continue;
                }
                $isMatch = ($accType === $want);
                if ($want === 'MESSENGER' && !$isMatch) {
                    $rawUp = strtoupper($rawType);
                    if (strpos($rawUp, 'INSTAGRAM') === false
                        && (strpos($rawUp, 'FACEBOOK') !== false
                            || strpos($rawUp, 'MESSENGER') !== false
                            || strpos($rawUp, 'FB') !== false
                            || $rawUp === 'FACEBOOK'
                            || $rawUp === 'FB')) {
                        $isMatch = true;
                    }
                }
                if (!$isMatch) {
                    continue;
                }
                if ($want === 'MESSENGER') {
                    $messengerAccountIds[$aid] = true;
                }
                $try = self::request('GET', 'chats?' . http_build_query([
                    'account_id' => $aid,
                    'limit' => 100,
                ]), ['timeout' => 35], $cfg);
                if (empty($try['ok'])) {
                    continue;
                }
                foreach (self::chatListItems($try['body'] ?? null) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $cid = trim((string) ($row['id'] ?? $row['chat_id'] ?? ''));
                    if ($cid === '' || isset($seenIds[$cid])) {
                        continue;
                    }
                    $seenIds[$cid] = true;
                    $merged[] = $row;
                }
                if ($merged !== []) {
                    $res = $try;
                }
            }
            if ($merged !== []) {
                $items = $merged;
            }
        } elseif ($want === 'MESSENGER') {
            foreach (self::listAccounts($cfg) as $acc) {
                if (!is_array($acc)) {
                    continue;
                }
                $rawType = (string) ($acc['type'] ?? $acc['account_type'] ?? $acc['provider'] ?? '');
                $accType = self::normalizeProviderType($rawType);
                $aid = trim((string) ($acc['id'] ?? $acc['account_id'] ?? ''));
                if ($aid === '') {
                    continue;
                }
                if ($accType === 'MESSENGER' || $accType === 'FACEBOOK') {
                    $messengerAccountIds[$aid] = true;
                }
            }
            $messengerAccountIds[$accountId] = true;
        }

        /* Dernier recours Messenger : liste globale filtrée */
        if ($want === 'MESSENGER' && $items === []) {
            if ($messengerAccountIds === []) {
                $messengerAccountIds[$accountId] = true;
                foreach (self::listAccounts($cfg) as $acc) {
                    if (!is_array($acc)) {
                        continue;
                    }
                    $rawType = (string) ($acc['type'] ?? $acc['account_type'] ?? $acc['provider'] ?? '');
                    $accType = self::normalizeProviderType($rawType);
                    $aid = trim((string) ($acc['id'] ?? $acc['account_id'] ?? ''));
                    if ($aid !== '' && ($accType === 'MESSENGER' || $accType === 'FACEBOOK')) {
                        $messengerAccountIds[$aid] = true;
                    }
                }
            }
            $qAll = http_build_query(['limit' => 100]);
            $all = self::request('GET', 'chats?' . $qAll, ['timeout' => 35], $cfg);
            if (!empty($all['ok'])) {
                $filtered = [];
                $lastResort = [];
                foreach (self::chatListItems($all['body'] ?? null) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $rowAid = trim((string) ($row['account_id'] ?? $row['accountId'] ?? ''));
                    $rowType = strtoupper(trim((string) (
                        $row['account_type'] ?? $row['type'] ?? $row['provider'] ?? ''
                    )));
                    $norm = $rowType !== '' ? self::normalizeProviderType($rowType) : '';
                    $looksMessenger = ($rowAid !== '' && isset($messengerAccountIds[$rowAid]))
                        || $norm === 'MESSENGER'
                        || $norm === 'FACEBOOK'
                        || in_array($rowType, ['FACEBOOK', 'MESSENGER', 'FACEBOOK_MESSENGER', 'FB'], true)
                        || strpos($rowType, 'FACEBOOK') !== false
                        || strpos($rowType, 'MESSENGER') !== false;
                    if ($looksMessenger) {
                        $filtered[] = $row;
                        continue;
                    }
                    /* Exclure clairement les autres canaux */
                    $clearOther = in_array($norm, ['WHATSAPP', 'TELEGRAM', 'INSTAGRAM', 'LINKEDIN'], true)
                        || strpos($rowType, 'WHATSAPP') !== false
                        || strpos($rowType, 'TELEGRAM') !== false
                        || strpos($rowType, 'INSTAGRAM') !== false
                        || strpos($rowType, 'LINKEDIN') !== false;
                    if (!$clearOther) {
                        $lastResort[] = $row;
                    }
                }
                if ($filtered !== []) {
                    $items = $filtered;
                    $res = $all;
                } elseif ($lastResort !== [] && $messengerAccountIds !== []) {
                    $items = $lastResort;
                    $res = $all;
                }
            }
        }

        if ($items === [] && empty($res['ok'])) {
            return [
                'ok' => false,
                'account_id' => $accountId,
                'chats' => [],
                'error' => (string) ($res['error'] ?? 'Impossible de lister les chats Unipile'),
            ];
        }
        $fallback = $want === 'INSTAGRAM'
            ? 'Contact Instagram'
            : ($want === 'TELEGRAM'
                ? 'Contact Telegram'
                : ($want === 'MESSENGER' ? 'Contact Messenger' : 'Contact'));
        $chats = [];
        foreach ($items as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? $row['chat_id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $name = self::extractChatDisplayName($row, $fallback);
            $lastBody = '';
            $lastAt = '';
            if (is_array($row['lastMessage'] ?? null)) {
                $lm = $row['lastMessage'];
                $lastBody = trim((string) ($lm['text'] ?? $lm['body'] ?? $lm['message'] ?? ''));
                $lastAt = (string) ($lm['timestamp'] ?? $lm['date'] ?? $lm['created_at'] ?? '');
            } elseif (is_string($row['lastMessage'] ?? null)) {
                $lastBody = trim((string) $row['lastMessage']);
            }
            if ($lastBody === '' && isset($row['last_message'])) {
                if (is_array($row['last_message'])) {
                    $lastBody = trim((string) ($row['last_message']['text'] ?? $row['last_message']['body'] ?? ''));
                    $lastAt = (string) ($row['last_message']['timestamp'] ?? $row['last_message']['date'] ?? $lastAt);
                } else {
                    $lastBody = trim((string) $row['last_message']);
                }
            }
            if ($lastAt === '') {
                $lastAt = (string) ($row['timestamp'] ?? $row['updated_at'] ?? $row['last_activity_at'] ?? '');
            }
            $unread = (int) ($row['unread_count'] ?? $row['unread'] ?? $row['unreadCount'] ?? 0);
            $rowAid = trim((string) ($row['account_id'] ?? $row['accountId'] ?? ''));
            $chats[] = [
                'id' => $id,
                'chat_id' => $id,
                'peer_id' => $id,
                'account_id' => $rowAid !== '' ? $rowAid : $accountId,
                'name' => $name,
                'avatar_url' => self::extractChatAvatarUrl($row),
                'last_body' => $lastBody,
                'last_at' => $lastAt,
                'unread' => $unread,
            ];
        }
        return ['ok' => true, 'account_id' => $accountId, 'chats' => $chats];
    }

    /**
     * Statut de connexion Unipile d’un compte (OK / CONNECTING / …).
     *
     * @return array{account_id:string,type:string,status:string,statuses:list<string>}
     */
    public static function accountConnectionInfo(string $accountId, $cfg = null): array
    {
        $accountId = trim($accountId);
        $out = ['account_id' => $accountId, 'type' => '', 'status' => '', 'statuses' => []];
        if ($accountId === '') {
            return $out;
        }
        $res = self::request('GET', 'accounts/' . rawurlencode($accountId), ['timeout' => 25], $cfg);
        if (empty($res['ok']) || !is_array($res['body'])) {
            return $out;
        }
        $b = $res['body'];
        $out['type'] = (string) ($b['type'] ?? $b['account_type'] ?? '');
        $statuses = [];
        if (!empty($b['sources']) && is_array($b['sources'])) {
            foreach ($b['sources'] as $src) {
                if (!is_array($src)) {
                    continue;
                }
                $st = strtoupper(trim((string) ($src['status'] ?? '')));
                if ($st !== '') {
                    $statuses[] = $st;
                }
            }
        }
        if ($statuses === [] && !empty($b['connection_status'])) {
            $statuses[] = strtoupper(trim((string) $b['connection_status']));
        }
        $out['statuses'] = $statuses;
        $out['status'] = $statuses[0] ?? '';
        return $out;
    }

    /**
     * Miroir local (webhook) → PfSocialInbox pour forcer l’affichage admin.
     */
    public static function mirrorInboundToLocalInbox(
        string $platform,
        string $chatId,
        string $name,
        string $text,
        string $messageId = '',
        $cfg = null
    ): void {
        $platform = strtolower(trim($platform));
        $chatId = trim($chatId);
        if ($chatId === '' || !in_array($platform, ['messenger', 'instagram', 'telegram', 'tiktok'], true)) {
            return;
        }
        if (!class_exists('PfSocialInbox', false) && is_file(__DIR__ . '/PfSocialInbox.php')) {
            require_once __DIR__ . '/PfSocialInbox.php';
        }
        if (!class_exists('PfSocialInbox', false) || PfSocialInbox::normalizePlatform($platform) === '') {
            return;
        }
        $mid = trim($messageId);
        if ($mid === '') {
            $mid = 'up_' . md5($chatId . '|' . $text . '|' . (string) time());
        }
        PfSocialInbox::upsertMessage($platform, [
            'id' => $mid,
            'peer_id' => $chatId,
            'name' => $name !== '' ? $name : ('Contact ' . ucfirst($platform)),
            'body' => $text !== '' ? $text : '[message]',
            'type' => 'text',
            'direction' => 'in',
            'timestamp' => time(),
        ], $cfg);
    }

    /** TikTok : cloche admin, sans réponse Keyna. */
    private static function notifyChannelOnly(string $platform, array $payload, $cfg = null): void
    {
        $platform = strtolower(trim($platform));
        if (!in_array($platform, array('tiktok', 'messenger', 'instagram', 'whatsapp'), true)) {
            return;
        }
        $chatId = trim((string) ($payload['chat_id'] ?? ''));
        $messageId = trim((string) ($payload['message_id'] ?? ''));
        if ($messageId !== '' && self::alreadyHandled($messageId, $cfg)) {
            return;
        }
        $sender = is_array($payload['sender'] ?? null) ? $payload['sender'] : array();
        $name = trim((string) ($sender['attendee_name'] ?? $sender['name'] ?? ''));
        $text = '';
        try {
            $parsed = self::extractInboundTextAndUrls($payload);
            $text = trim((string) ($parsed['text'] ?? ''));
        } catch (Throwable $e) {
            $text = '';
        }
        if ($text === '') {
            $text = trim((string) ($payload['message'] ?? ''));
        }
        if ($chatId === '' && $messageId === '') {
            return;
        }
        if ($chatId === '') {
            $chatId = $messageId;
        }
        self::mirrorInboundToLocalInbox($platform, $chatId, $name, $text, $messageId, $cfg);
        self::notifyInboundAdmin($chatId, '', $name, $text !== '' ? $text : 'Nouveau message', false, $cfg, array(
            'channel' => $platform,
        ));
        if ($messageId !== '') {
            self::markHandled($messageId, $cfg);
        }
    }

    /**
     * Inbox admin format social (Instagram / Telegram / Messenger Unipile + miroir local).
     *
     * @return array{success:bool,connected:bool,platform:string,account_id:string,conversations:list,messages:list,source:string,message?:string}
     */
    public static function socialAdminInbox(string $platform, string $openChatId = '', $cfg = null): array
    {
        $p = strtolower(trim($platform));
        $want = self::normalizeProviderType($p);
        $accountId = self::accountIdForType($want, $cfg);
        $connected = $accountId !== '';
        if (!$connected) {
            return [
                'success' => true,
                'connected' => false,
                'platform' => $p,
                'account_id' => '',
                'conversations' => [],
                'messages' => [],
                'source' => 'unipile',
                'message' => 'Compte Unipile non trouvé pour ' . $p . '. Vérifiez app.unipile.com.',
            ];
        }

        $conn = self::accountConnectionInfo($accountId, $cfg);
        $connStatus = strtoupper((string) ($conn['status'] ?? ''));
        $isConnecting = in_array($connStatus, ['CONNECTING', 'CREDENTIALS', 'RECONNECT', 'PENDING'], true)
            || in_array('CONNECTING', $conn['statuses'] ?? [], true);

        $listed = self::listChatsByType($want, 100, $cfg);
        if (empty($listed['ok'])) {
            return [
                'success' => false,
                'connected' => true,
                'platform' => $p,
                'account_id' => $accountId,
                'conversations' => [],
                'messages' => [],
                'source' => 'unipile',
                'message' => (string) ($listed['error'] ?? 'Erreur Unipile'),
                'connection_status' => $connStatus,
            ];
        }
        $convsById = [];
        foreach ($listed['chats'] as $ch) {
            $cid = (string) ($ch['id'] ?? $ch['peer_id'] ?? '');
            if ($cid === '') {
                continue;
            }
            $convsById[$cid] = [
                'peer_id' => $cid,
                'chat_id' => $cid,
                'account_id' => (string) ($ch['account_id'] ?? $accountId),
                'name' => (string) ($ch['name'] ?? ''),
                'avatar_url' => (string) ($ch['avatar_url'] ?? ''),
                'last_body' => (string) ($ch['last_body'] ?? ''),
                'last_at' => (string) ($ch['last_at'] ?? ''),
                'unread' => (int) ($ch['unread'] ?? 0),
            ];
        }

        if (!class_exists('PfSocialInbox', false) && is_file(__DIR__ . '/PfSocialInbox.php')) {
            require_once __DIR__ . '/PfSocialInbox.php';
        }
        if (class_exists('PfSocialInbox', false) && PfSocialInbox::normalizePlatform($p) !== '') {
            $local = PfSocialInbox::publicInbox($p, $cfg, false, false);
            foreach (($local['conversations'] ?? []) as $lc) {
                if (!is_array($lc)) {
                    continue;
                }
                $cid = trim((string) ($lc['peer_id'] ?? $lc['chat_id'] ?? ''));
                if ($cid === '') {
                    continue;
                }
                if (!isset($convsById[$cid])) {
                    $convsById[$cid] = [
                        'peer_id' => $cid,
                        'chat_id' => $cid,
                        'account_id' => $accountId,
                        'name' => (string) ($lc['name'] ?? ('Contact ' . ucfirst($p))),
                        'avatar_url' => (string) ($lc['avatar_url'] ?? ''),
                        'last_body' => (string) ($lc['last_body'] ?? ''),
                        'last_at' => (string) ($lc['last_at'] ?? ''),
                        'unread' => (int) ($lc['unread'] ?? 0),
                        'source' => 'local',
                    ];
                } else {
                    if ($convsById[$cid]['last_body'] === '' && !empty($lc['last_body'])) {
                        $convsById[$cid]['last_body'] = (string) $lc['last_body'];
                    }
                    if ($convsById[$cid]['name'] === '' && !empty($lc['name'])) {
                        $convsById[$cid]['name'] = (string) $lc['name'];
                    }
                }
            }
        }

        $convs = array_values($convsById);
        usort($convs, static function ($a, $b) {
            return strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? ''));
        });

        $messages = [];
        $openChatId = trim($openChatId);
        if ($openChatId !== '') {
            $msgRes = self::listChatMessages($openChatId, 100, $accountId, $cfg);
            if (!empty($msgRes['ok'])) {
                foreach ($msgRes['messages'] as $m) {
                    $messages[] = [
                        'id' => (string) ($m['id'] ?? ''),
                        'peer_id' => $openChatId,
                        'body' => (string) ($m['body'] ?? ''),
                        'direction' => (string) ($m['direction'] ?? 'in'),
                        'created_at' => (string) ($m['created_at'] ?? ''),
                        'media_kind' => (string) ($m['media_kind'] ?? ''),
                        'media_url' => (string) ($m['media_url'] ?? ''),
                    ];
                }
            }
            if ($messages === [] && class_exists('PfSocialInbox', false) && PfSocialInbox::normalizePlatform($p) !== '') {
                $local = PfSocialInbox::publicInbox($p, $cfg, false, false);
                foreach (($local['messages'] ?? []) as $m) {
                    if (!is_array($m) || trim((string) ($m['peer_id'] ?? '')) !== $openChatId) {
                        continue;
                    }
                    $messages[] = [
                        'id' => (string) ($m['id'] ?? ''),
                        'peer_id' => $openChatId,
                        'body' => (string) ($m['body'] ?? ''),
                        'direction' => (string) ($m['direction'] ?? 'in'),
                        'created_at' => (string) ($m['created_at'] ?? $m['timestamp'] ?? ''),
                        'media_kind' => '',
                        'media_url' => '',
                    ];
                }
            }
        }

        $hint = '';
        if ($convs === []) {
            if ($isConnecting) {
                $hint = 'Compte Unipile encore en connexion (statut '
                    . ($connStatus !== '' ? $connStatus : 'CONNECTING')
                    . '). Attendez 1–2 min ou reconnectez dans app.unipile.com, puis actualisez. '
                    . 'Les nouveaux messages entrants apparaîtront via le webhook.';
            } else {
                $hint = 'Compte connecté mais 0 conversation pour l’instant. '
                    . 'Dès qu’un contact écrit, le message apparaît ici.';
            }
        }

        return [
            'success' => true,
            'connected' => true,
            'platform' => $p,
            'account_id' => $accountId,
            'conversations' => $convs,
            'messages' => $messages,
            'source' => 'unipile',
            'connection_status' => $connStatus,
            'message' => $hint,
        ];
    }

    /**
     * Liste des chats WhatsApp (CRM admin).
     *
     * @return array{ok:bool,account_id:string,chats:list<array>,error?:string}
     */
    public static function listWhatsAppChats(int $limit = 50, $cfg = null): array
    {
        $accountId = self::whatsappAccountId($cfg);
        if ($accountId === '') {
            return ['ok' => false, 'account_id' => '', 'chats' => [], 'error' => 'Aucun compte WhatsApp Unipile trouvé. Vérifiez generated/unipile.json.'];
        }
        $limit = max(5, min(100, $limit));
        $q = http_build_query([
            'account_id' => $accountId,
            'limit' => $limit,
        ]);
        $res = self::request('GET', 'chats?' . $q, ['timeout' => 35], $cfg);
        if (empty($res['ok'])) {
            /* Fallback sans account_id (filtre type) */
            $q2 = http_build_query(['account_type' => 'WHATSAPP', 'limit' => $limit]);
            $res = self::request('GET', 'chats?' . $q2, ['timeout' => 35], $cfg);
        }
        if (empty($res['ok']) || !is_array($res['body'])) {
            return [
                'ok' => false,
                'account_id' => $accountId,
                'chats' => [],
                'error' => (string) ($res['error'] ?? 'Impossible de lister les chats Unipile'),
            ];
        }
        $items = self::chatListItems($res['body']);
        $chats = [];
        foreach ($items as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? $row['chat_id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $extracted = self::extractChatPhone($row, $accountId, $cfg);
            $name = (string) ($extracted['name'] ?? '');
            $providerId = (string) ($extracted['provider_id'] ?? '');
            $phone = (string) ($extracted['phone'] ?? '');
            $resolved = self::resolveContactLabel($phone, $name, $cfg);
            $name = $resolved['name'];
            /* Toujours préférer le vrai numéro résolu */
            if ($resolved['phone'] !== '') {
                $phone = $resolved['phone'];
            }
            /* Ne jamais afficher un faux numéro (LID / id chat) */
            if ($phone === '' || !preg_match('/^\+\d{8,15}$/', $phone)) {
                $phone = '';
            }
            if ($name === '' || $name === $id || preg_match('/@lid/i', $name)) {
                $disp = self::extractChatDisplayName($row, '');
                if ($disp !== '' && $disp !== $id && !preg_match('/@lid/i', $disp)) {
                    $name = $disp;
                } else {
                    $name = '';
                }
            }
            if ($name === '') {
                $name = $phone !== '' ? $phone : 'Contact WhatsApp';
            }
            $lastBody = '';
            $lastAt = '';
            if (is_array($row['lastMessage'] ?? null)) {
                $lm = $row['lastMessage'];
                $lastBody = trim((string) ($lm['text'] ?? $lm['body'] ?? $lm['message'] ?? ''));
                $lastAt = (string) ($lm['timestamp'] ?? $lm['date'] ?? $lm['created_at'] ?? '');
            } elseif (is_string($row['lastMessage'] ?? null)) {
                $lastBody = trim((string) $row['lastMessage']);
            }
            if ($lastBody === '' && isset($row['last_message'])) {
                if (is_array($row['last_message'])) {
                    $lastBody = trim((string) ($row['last_message']['text'] ?? $row['last_message']['body'] ?? ''));
                    $lastAt = (string) ($row['last_message']['timestamp'] ?? $row['last_message']['date'] ?? $lastAt);
                } else {
                    $lastBody = trim((string) $row['last_message']);
                }
            }
            if ($lastAt === '') {
                $lastAt = (string) ($row['timestamp'] ?? $row['updated_at'] ?? $row['last_activity_at'] ?? '');
            }
            $unread = (int) ($row['unread_count'] ?? $row['unread'] ?? $row['unreadCount'] ?? 0);
            $typeRaw = strtoupper(trim((string) ($row['type'] ?? $row['chat_type'] ?? $row['folder'] ?? '')));
            $isGroup = !empty($row['is_group'])
                || in_array($typeRaw, ['GROUP', 'WHATSAPP_GROUP', 'CHANNEL'], true)
                || ((int) ($row['attendee_count'] ?? 0) > 2);
            $chats[] = [
                'id' => $id,
                'wa_id' => $id,
                'account_id' => $accountId,
                'name' => $name,
                'phone' => $phone,
                'phone_key' => $resolved['phone_key'] !== '' ? $resolved['phone_key'] : self::phoneKey($phone),
                'is_known' => !empty($resolved['is_known']),
                'provider_id' => $providerId,
                'avatar_url' => self::extractChatAvatarUrl($row),
                'last_body' => $lastBody,
                'last_at' => $lastAt,
                'unread' => $unread,
                'is_group' => $isGroup,
            ];
        }
        return ['ok' => true, 'account_id' => $accountId, 'chats' => $chats];
    }

    /**
     * Messages d’un chat (ordre chronologique croissant pour l’UI).
     *
     * @return array{ok:bool,messages:list<array>,error?:string}
     */
    public static function listChatMessages(string $chatId, int $limit = 80, string $accountId = '', $cfg = null): array
    {
        $chatId = trim($chatId);
        if ($chatId === '') {
            return ['ok' => false, 'messages' => [], 'error' => 'chat_id manquant'];
        }
        if ($accountId === '') {
            $accountId = self::whatsappAccountId($cfg);
        }
        $limit = max(10, min(150, $limit));
        $path = 'chats/' . rawurlencode($chatId) . '/messages?' . http_build_query(['limit' => $limit]);
        $res = self::request('GET', $path, ['timeout' => 40], $cfg);
        if (empty($res['ok']) || !is_array($res['body'])) {
            return [
                'ok' => false,
                'messages' => [],
                'error' => (string) ($res['error'] ?? 'Impossible de charger les messages'),
            ];
        }
        $items = [];
        $body = $res['body'];
        if (isset($body['items']) && is_array($body['items'])) {
            $items = $body['items'];
        } elseif (isset($body['data']) && is_array($body['data'])) {
            $items = $body['data'];
        }
        $msgs = [];
        foreach ($items as $row) {
            if (!is_array($row)) {
                continue;
            }
            $mid = (string) ($row['id'] ?? $row['message_id'] ?? '');
            $text = trim((string) ($row['text'] ?? $row['body'] ?? $row['message'] ?? ''));
            $atts = self::extractAttachments($row);
            $mediaKind = '';
            $attId = '';
            $mime = '';
            $fileName = '';
            $isCall = false;
            $callKind = '';

            /* Événements d’appel Unipile (codes message payload) */
            $ev = $row['event'] ?? $row['event_type'] ?? $row['message_type'] ?? $row['type'] ?? null;
            $evNum = is_numeric($ev) ? (int) $ev : -1;
            $evStr = strtoupper(trim((string) $ev));
            if (in_array($evNum, [8, 9, 10, 11, 12, 13], true)
                || preg_match('/CALL|MISSED|VOICE_CALL|VIDEO_CALL/i', $evStr)
            ) {
                $isCall = true;
                if (in_array($evNum, [8, 9], true) || stripos($evStr, 'MISS') !== false) {
                    $callKind = 'missed';
                    $text = $text !== '' ? $text : 'Appel manqué';
                } elseif ($evNum === 10 || stripos($evStr, 'RECEIV') !== false) {
                    $callKind = 'incoming';
                    $text = $text !== '' ? $text : 'Appel entrant WhatsApp';
                } elseif ($evNum === 11) {
                    $callKind = 'outgoing';
                    $text = $text !== '' ? $text : 'Appel sortant';
                } else {
                    $callKind = 'ended';
                    $text = $text !== '' ? $text : 'Appel terminé';
                }
            }
            if (!$isCall && preg_match('/appel\s+manqu|missed\s+(voice|video)\s+call|appel\s+vocal|video\s+call/i', $text)) {
                $isCall = true;
                $callKind = stripos($text, 'manqu') !== false || stripos($text, 'missed') !== false ? 'missed' : 'call';
            }

            foreach ($atts as $att) {
                if (!is_array($att)) {
                    continue;
                }
                $attId = (string) ($att['id'] ?? '');
                $mime = (string) ($att['mimetype'] ?? '');
                $fileName = (string) ($att['filename'] ?? '');
                $type = (string) ($att['type'] ?? '');
                if (self::isAudioAttachment($att)
                    || in_array($type, ['ptt', 'voice', 'audio', 'voice_note'], true)
                ) {
                    $mediaKind = 'audio';
                    if ($text === '' || $text === '[Pièce jointe]') {
                        $text = 'Message vocal';
                    }
                    break;
                }
                if (strpos($mime, 'image/') === 0
                    || in_array($type, ['img', 'image', 'sticker', 'photo', 'picture'], true)
                    || preg_match('/\.(jpe?g|png|gif|webp)$/i', $fileName)
                ) {
                    $mediaKind = 'image';
                    if ($text === '' || $text === '[Pièce jointe]') {
                        $text = 'Image';
                    }
                    break;
                }
                if (strpos($mime, 'video/') === 0 || $type === 'video') {
                    $mediaKind = 'video';
                    if ($text === '' || $text === '[Pièce jointe]') {
                        $text = 'Vidéo';
                    }
                    break;
                }
                if ($attId !== '') {
                    $mediaKind = 'file';
                    if ($text === '' || $text === '[Pièce jointe]') {
                        $text = $fileName !== '' ? $fileName : 'Fichier';
                    }
                    break;
                }
            }
            if ($text === '' && $atts !== [] && $mediaKind === '') {
                $text = '[Pièce jointe]';
                $mediaKind = 'file';
                $attId = (string) ($atts[0]['id'] ?? '');
            }

            $isSender = false;
            foreach ([$row['is_sender'] ?? null, $row['from_me'] ?? null, $row['is_from_me'] ?? null] as $flag) {
                if ($flag === true || $flag === 1 || $flag === '1' || $flag === 'true') {
                    $isSender = true;
                    break;
                }
            }
            $folder = strtoupper(trim((string) ($row['folder'] ?? '')));
            if (in_array($folder, ['SENT', 'OUTBOX', 'OUTGOING'], true)) {
                $isSender = true;
            }
            $at = (string) ($row['timestamp'] ?? $row['date'] ?? $row['created_at'] ?? $row['sent_at'] ?? '');
            $mediaUrl = '';
            if ($mediaKind !== '' && $mid !== '' && $attId !== '') {
                $mediaUrl = '/admin.php?ajax=unipile_wa_media'
                    . '&message_id=' . rawurlencode($mid)
                    . '&attachment_id=' . rawurlencode($attId)
                    . '&chat_id=' . rawurlencode($chatId)
                    . '&account_id=' . rawurlencode($accountId);
            }
            $msgs[] = [
                'id' => $mid,
                'body' => $text,
                'direction' => $isSender ? 'out' : 'in',
                'from' => $isSender ? 'me' : $chatId,
                'to' => $isSender ? $chatId : 'me',
                'created_at' => $at,
                'is_sender' => $isSender,
                'media_kind' => $mediaKind,
                'media_url' => $mediaUrl,
                'media_name' => $fileName,
                'attachment_id' => $attId,
                'is_call' => $isCall,
                'call_kind' => $callKind,
            ];
        }
        /* Unipile renvoie souvent du plus récent au plus ancien */
        usort($msgs, static function ($a, $b) {
            return strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
        });
        return ['ok' => true, 'messages' => $msgs, 'account_id' => $accountId, 'chat_id' => $chatId];
    }

    /**
     * Inbox normalisée pour l’admin (conversations + optionnellement messages du chat ouvert).
     *
     * @return array{success:bool,configured:bool,account_id:string,conversations:list<array>,messages:list<array>,message?:string,webhook_url?:string}
     */
    public static function adminInbox($cfg = null, string $openChatId = ''): array
    {
        $c = self::loadConfig($cfg);
        $configured = trim((string) ($c['api_key'] ?? '')) !== '' && trim((string) ($c['dsn'] ?? '')) !== '';
        if (!$configured || (string) ($c['enabled'] ?? '1') !== '1') {
            return [
                'success' => false,
                'configured' => false,
                'account_id' => '',
                'conversations' => [],
                'messages' => [],
                'unread_total' => 0,
                'favorites_count' => 0,
                'archived_count' => 0,
                'message' => 'Unipile non configuré. Renseignez DSN + API key dans generated/unipile.json.',
                'webhook_url' => self::webhookUrl($cfg),
            ];
        }
        $listed = self::listWhatsAppChats(60, $cfg);
        if (empty($listed['ok'])) {
            return [
                'success' => false,
                'configured' => true,
                'account_id' => (string) ($listed['account_id'] ?? ''),
                'conversations' => [],
                'messages' => [],
                'unread_total' => 0,
                'favorites_count' => 0,
                'archived_count' => 0,
                'message' => (string) ($listed['error'] ?? 'Erreur Unipile'),
                'webhook_url' => self::webhookUrl($cfg),
            ];
        }
        $meta = self::loadUiMeta($cfg);
        $favSet = array_fill_keys($meta['favorites'], true);
        $archSet = array_fill_keys($meta['archived'], true);
        $convs = [];
        $unreadTotal = 0;
        foreach ($listed['chats'] as $ch) {
            $cid = (string) ($ch['id'] ?? '');
            $unread = (int) ($ch['unread'] ?? 0);
            $unreadTotal += $unread;
            $convs[] = [
                'wa_id' => $cid,
                'chat_id' => $cid,
                'account_id' => (string) ($ch['account_id'] ?? $listed['account_id']),
                'name' => (string) ($ch['name'] ?? ''),
                'phone' => (string) ($ch['phone'] ?? ''),
                'phone_key' => (string) ($ch['phone_key'] ?? ''),
                'is_known' => !empty($ch['is_known']),
                'last_body' => (string) ($ch['last_body'] ?? ''),
                'last_at' => (string) ($ch['last_at'] ?? ''),
                'unread' => $unread,
                'is_group' => !empty($ch['is_group']),
                'favorite' => isset($favSet[$cid]),
                'archived' => isset($archSet[$cid]),
            ];
        }
        $messages = [];
        $openChatId = trim($openChatId);
        if ($openChatId !== '') {
            $msgRes = self::listChatMessages($openChatId, 100, (string) ($listed['account_id'] ?? ''), $cfg);
            if (!empty($msgRes['ok'])) {
                $messages = $msgRes['messages'];
            }
        }
        return [
            'success' => true,
            'configured' => true,
            'account_id' => (string) ($listed['account_id'] ?? ''),
            'conversations' => $convs,
            'messages' => $messages,
            'unread_total' => $unreadTotal,
            'favorites_count' => count($meta['favorites']),
            'archived_count' => count($meta['archived']),
            'webhook_url' => self::webhookUrl($cfg),
            'pending_call' => self::pendingCall($cfg),
            'message' => $convs === []
                ? 'Aucun chat pour l’instant. Dès qu’un client écrit sur WhatsApp, la conversation apparaît ici.'
                : '',
        ];
    }

    /**
     * Répondre dans un chat existant (texte simple, emphases essentielles).
     *
     * @return array{ok:bool,status:int,body:array|null,raw:string,error?:string,text_sent?:string}
     */
    public static function sendChatMessage(string $chatId, string $text, string $accountId = '', $cfg = null, array $opts = []): array
    {
        $chatId = trim($chatId);
        $text = trim($text);
        if ($chatId === '' || $text === '') {
            return ['ok' => false, 'status' => 0, 'body' => null, 'raw' => '', 'error' => 'chat_id ou texte vide'];
        }
        if (!empty($opts['raw_text'])) {
            $final = $text;
        } else {
            $final = self::emphasizeEssentials($text);
        }
        $form = ['text' => $final];
        $accountId = trim($accountId !== '' ? $accountId : (string) ($opts['account_id'] ?? ''));
        if ($accountId === '' && !empty($opts['provider'])) {
            $accountId = self::accountIdForType((string) $opts['provider'], $cfg);
        }
        if ($accountId === '' && empty($opts['no_wa_fallback'])) {
            $accountId = self::whatsappAccountId($cfg);
        }
        if ($accountId === '' && !empty($opts['require_account'])) {
            return [
                'ok' => false,
                'status' => 0,
                'body' => null,
                'raw' => '',
                'error' => 'account_id manquant pour l’envoi (provider / compte Unipile introuvable)',
            ];
        }
        if ($accountId !== '') {
            $form['account_id'] = $accountId;
        }
        /* Éviter double-encodage si chat_id contient déjà des % */
        $chatPath = (strpos($chatId, '%') !== false) ? $chatId : rawurlencode($chatId);
        $res = self::request('POST', 'chats/' . $chatPath . '/messages', [
            'multipart' => $form,
        ], $cfg);
        /* Certains endpoints Unipile rejettent multipart → retry JSON une fois */
        if (empty($res['ok']) && (int) ($res['status'] ?? 0) === 422) {
            $jsonBody = ['text' => $final];
            if ($accountId !== '') {
                $jsonBody['account_id'] = $accountId;
            }
            $res = self::request('POST', 'chats/' . $chatPath . '/messages', [
                'json' => $jsonBody,
            ], $cfg);
        }
        /* Telegram / Unipile : parfois 422 avec account_id → retry sans */
        if (empty($res['ok']) && (int) ($res['status'] ?? 0) === 422 && $accountId !== '') {
            $res = self::request('POST', 'chats/' . $chatPath . '/messages', [
                'json' => ['text' => $final],
            ], $cfg);
            if (empty($res['ok']) && (int) ($res['status'] ?? 0) === 422) {
                $formNoAid = ['text' => $final];
                $res = self::request('POST', 'chats/' . $chatPath . '/messages', [
                    'multipart' => $formNoAid,
                ], $cfg);
            }
        }
        $res['text_sent'] = $final;
        if (!empty($res['ok'])) {
            self::markRecentOutbound($chatId, $final, $cfg);
        }
        return $res;
    }

    /** Extraire un numéro lisible depuis un provider id WhatsApp. */
    public static function phoneFromProviderId(string $providerId): string
    {
        $id = trim($providerId);
        if ($id === '') {
            return '';
        }
        /* LID WhatsApp = pas un numéro */
        if (preg_match('/@lid$/i', $id) || stripos($id, 'lid:') === 0) {
            return '';
        }
        if (preg_match('/^(\d{8,15})@(s\.whatsapp\.net|c\.us|g\.us)$/i', $id, $m)) {
            return '+' . $m[1];
        }
        if (preg_match('/^(\d{10,15})@/', $id, $m)) {
            return '+' . $m[1];
        }
        if (preg_match('/^\+?(\d{10,15})$/', $id, $m)) {
            return '+' . $m[1];
        }
        return '';
    }

    /**
     * Résout le vrai numéro (public_identifier) via Unipile GET /users/{id}.
     * Cache local pour limiter les appels API.
     */
    public static function resolveRealPhone(string $providerId, string $accountId = '', $cfg = null): string
    {
        $providerId = trim($providerId);
        $direct = self::phoneFromProviderId($providerId);
        if ($direct !== '') {
            return $direct;
        }
        if ($providerId === '') {
            return '';
        }
        $cachePath = self::generatedDir($cfg) . '/unipile-phone-resolve.json';
        $cache = [];
        if (is_file($cachePath)) {
            $raw = json_decode((string) @file_get_contents($cachePath), true);
            $cache = is_array($raw) ? $raw : [];
        }
        $ck = strtolower($providerId);
        if (isset($cache[$ck]) && is_array($cache[$ck])) {
            $cachedPhone = (string) ($cache[$ck]['phone'] ?? '');
            $age = time() - (int) ($cache[$ck]['at'] ?? 0);
            /* Positif : 14 jours ; négatif (vide) : 2 heures seulement */
            $ttl = $cachedPhone !== '' ? (86400 * 14) : 7200;
            if ($age >= 0 && $age < $ttl) {
                return $cachedPhone;
            }
        }
        $q = [];
        if (trim($accountId) !== '') {
            $q['account_id'] = trim($accountId);
        }
        $path = 'users/' . rawurlencode($providerId);
        if ($q) {
            $path .= '?' . http_build_query($q);
        }
        $res = self::request('GET', $path, ['timeout' => 25], $cfg);
        $phone = '';
        if (!empty($res['ok']) && is_array($res['body'])) {
            $b = $res['body'];
            foreach (['public_identifier', 'phone_number', 'phone', 'number', 'msisdn'] as $k) {
                $cand = self::phoneFromProviderId((string) ($b[$k] ?? ''));
                if ($cand === '' && !empty($b[$k])) {
                    $cand = self::phoneFromProviderId(preg_replace('/\D+/', '', (string) $b[$k]) ?? '');
                }
                if ($cand !== '') {
                    $phone = $cand;
                    break;
                }
            }
            if ($phone === '' && !empty($b['provider_id'])) {
                $phone = self::phoneFromProviderId((string) $b['provider_id']);
            }
        }
        $cache[$ck] = ['phone' => $phone, 'at' => time()];
        @file_put_contents($cachePath, json_encode($cache, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $phone;
    }

    /**
     * Extrait le meilleur numéro d’un objet chat Unipile.
     *
     * @param array<string,mixed> $row
     */
    public static function extractChatPhone(array $row, string $accountId = '', $cfg = null): array
    {
        $providerId = '';
        $name = trim((string) ($row['name'] ?? $row['title'] ?? $row['attendee_name'] ?? ''));
        $candidates = [];

        foreach (['public_identifier', 'phone_number', 'phone', 'attendee_public_identifier'] as $k) {
            if (!empty($row[$k])) {
                $candidates[] = (string) $row[$k];
            }
        }
        if (!empty($row['attendee_provider_id'])) {
            $providerId = (string) $row['attendee_provider_id'];
            $candidates[] = $providerId;
        }
        if (!empty($row['provider_id'])) {
            if ($providerId === '') {
                $providerId = (string) $row['provider_id'];
            }
            $candidates[] = (string) $row['provider_id'];
        }
        if (!empty($row['attendees']) && is_array($row['attendees'])) {
            foreach ($row['attendees'] as $att) {
                if (!is_array($att)) {
                    continue;
                }
                if ($name === '') {
                    $name = trim((string) ($att['attendee_name'] ?? $att['name'] ?? ''));
                }
                foreach (['attendee_public_identifier', 'public_identifier', 'phone_number', 'phone', 'attendee_provider_id', 'provider_id'] as $k) {
                    if (!empty($att[$k])) {
                        $candidates[] = (string) $att[$k];
                        if ($providerId === '' && (strpos($k, 'provider') !== false)) {
                            $providerId = (string) $att[$k];
                        }
                    }
                }
            }
        }

        $phone = '';
        foreach ($candidates as $cand) {
            $cand = trim((string) $cand);
            /* Jamais extraire des chiffres d’un LID / id opaque */
            if ($cand === '' || preg_match('/@lid\b/i', $cand) || stripos($cand, 'lid:') === 0) {
                continue;
            }
            $p = self::phoneFromProviderId($cand);
            if ($p === '' && !preg_match('/[a-z]/i', $cand) && !preg_match('/@/', $cand)) {
                $digits = preg_replace('/\D+/', '', $cand) ?? '';
                /* E.164 réaliste (indicatif + national), pas un id interne court */
                if (strlen($digits) >= 10 && strlen($digits) <= 15) {
                    $p = '+' . $digits;
                }
            }
            if ($p !== '') {
                $phone = $p;
                break;
            }
        }
        if ($phone === '' && $providerId !== '') {
            $phone = self::resolveRealPhone($providerId, $accountId, $cfg);
        }
        return [
            'phone' => $phone,
            'provider_id' => $providerId,
            'name' => $name,
        ];
    }

    /** Clé téléphone (chiffres) pour matching répertoire. */
    public static function phoneKey(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }
        if (preg_match('/^0([89]\d{8})$/', $digits, $m)) {
            $digits = '243' . $m[1];
        } elseif (preg_match('/^[89]\d{8}$/', $digits)) {
            $digits = '243' . $digits;
        }
        return $digits;
    }

    public static function uiMetaPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/unipile-wa-ui.json';
    }

    /** @return array{favorites:list<string>,archived:list<string>,aliases:array<string,string>} */
    public static function loadUiMeta($cfg = null): array
    {
        $defaults = ['favorites' => [], 'archived' => [], 'aliases' => []];
        $path = self::uiMetaPath($cfg);
        if (!is_file($path)) {
            return $defaults;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return $defaults;
        }
        $fav = [];
        foreach (($raw['favorites'] ?? []) as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $fav[$id] = true;
            }
        }
        $arch = [];
        foreach (($raw['archived'] ?? []) as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $arch[$id] = true;
            }
        }
        $aliases = [];
        if (is_array($raw['aliases'] ?? null)) {
            foreach ($raw['aliases'] as $k => $v) {
                $pk = self::phoneKey((string) $k);
                $name = trim((string) $v);
                if ($pk !== '' && $name !== '') {
                    $aliases[$pk] = $name;
                }
            }
        }
        return [
            'favorites' => array_keys($fav),
            'archived' => array_keys($arch),
            'aliases' => $aliases,
        ];
    }

    /** @param array{favorites?:list<string>,archived?:list<string>,aliases?:array<string,string>} $meta */
    public static function saveUiMeta(array $meta, $cfg = null): bool
    {
        $cur = self::loadUiMeta($cfg);
        if (isset($meta['favorites']) && is_array($meta['favorites'])) {
            $cur['favorites'] = array_values(array_unique(array_filter(array_map('strval', $meta['favorites']))));
        }
        if (isset($meta['archived']) && is_array($meta['archived'])) {
            $cur['archived'] = array_values(array_unique(array_filter(array_map('strval', $meta['archived']))));
        }
        if (isset($meta['aliases']) && is_array($meta['aliases'])) {
            $cur['aliases'] = $meta['aliases'];
        }
        return (bool) @file_put_contents(
            self::uiMetaPath($cfg),
            json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public static function knownContactsPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/unipile-known-contacts.json';
    }

    /**
     * Enregistre le contact ; retourne true si c’est la 1ère fois (nouveau).
     */
    public static function rememberIncomingContact(string $chatId, string $phone, string $name = '', $cfg = null): bool
    {
        $chatId = trim($chatId);
        $key = self::phoneKey($phone);
        if ($key === '' && $chatId === '') {
            return false;
        }
        $path = self::knownContactsPath($cfg);
        $map = [];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $map = is_array($raw) ? $raw : [];
        }
        $id = $key !== '' ? ('p:' . $key) : ('c:' . $chatId);
        $isNew = empty($map[$id]);
        $map[$id] = [
            'chat_id' => $chatId,
            'phone' => $phone,
            'name' => trim($name),
            'first_at' => (string) ($map[$id]['first_at'] ?? date('c')),
            'last_at' => date('c'),
            'hits' => (int) ($map[$id]['hits'] ?? 0) + 1,
        ];
        if ($chatId !== '') {
            $map['c:' . $chatId] = $map[$id];
        }
        @file_put_contents($path, json_encode($map, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        try {
            if (!class_exists('PfKeynaIdentity', false) && is_file(__DIR__ . '/PfKeynaIdentity.php')) {
                require_once __DIR__ . '/PfKeynaIdentity.php';
            }
            if (class_exists('PfKeynaIdentity', false) && method_exists('PfKeynaIdentity', 'registerWhatsAppLead')) {
                PfKeynaIdentity::registerWhatsAppLead($chatId, $phone, $name, '', $cfg);
            }
        } catch (Throwable $eLead) {
        }
        return $isNew;
    }

    /**
     * Répertoire local (dossiers + aliases Unipile) — cache 10 min.
     *
     * @return array<string,string> phoneKey => nom
     */
    public static function contactDirectoryMap($cfg = null): array
    {
        static $mem = null;
        if (is_array($mem)) {
            return $mem;
        }
        $cachePath = self::generatedDir($cfg) . '/unipile-phonebook-cache.json';
        if (is_file($cachePath)) {
            $raw = json_decode((string) @file_get_contents($cachePath), true);
            if (is_array($raw)
                && isset($raw['at'], $raw['map'])
                && is_array($raw['map'])
                && (time() - (int) $raw['at']) < 600
            ) {
                $mem = $raw['map'];
                return $mem;
            }
        }
        $map = [];
        $ui = self::loadUiMeta($cfg);
        foreach ($ui['aliases'] as $k => $name) {
            $map[(string) $k] = (string) $name;
        }
        $aliasFile = self::generatedDir($cfg) . '/unipile-contact-names.json';
        if (is_file($aliasFile)) {
            $raw = json_decode((string) @file_get_contents($aliasFile), true);
            if (is_array($raw)) {
                foreach ($raw as $k => $v) {
                    $pk = self::phoneKey((string) $k);
                    $name = trim((string) $v);
                    if ($pk !== '' && $name !== '') {
                        $map[$pk] = $name;
                    }
                }
            }
        }
        if (is_file(__DIR__ . '/PfSmsBlocContacts.php')) {
            require_once __DIR__ . '/PfSmsBlocContacts.php';
            try {
                $dir = PfSmsBlocContacts::collectDirectory($cfg);
                foreach (($dir['contacts'] ?? []) as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $pk = self::phoneKey((string) ($c['telephone'] ?? ''));
                    $nom = trim((string) ($c['nom'] ?? ''));
                    if ($pk === '' || $nom === '' || $nom === 'Sans nom') {
                        continue;
                    }
                    if (!isset($map[$pk])) {
                        $map[$pk] = $nom;
                    }
                }
            } catch (Throwable $e) {
                /* ignore */
            }
        }
        @file_put_contents(
            $cachePath,
            json_encode(['at' => time(), 'map' => $map], JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        $mem = $map;
        return $mem;
    }

    /**
     * Nom d’affichage : répertoire en priorité, sinon numéro.
     *
     * @return array{name:string,phone:string,phone_key:string,is_known:bool,api_name:string}
     */
    public static function resolveContactLabel(string $phone, string $apiName = '', $cfg = null): array
    {
        $phone = trim($phone);
        $apiName = trim($apiName);
        $displayPhone = $phone;
        $pk = self::phoneKey($phone);
        if ($displayPhone === '' && $pk !== '') {
            $displayPhone = '+' . $pk;
        }
        if ($displayPhone !== '' && strpos($displayPhone, '+') !== 0 && preg_match('/^\d{8,15}$/', $displayPhone)) {
            $displayPhone = '+' . $displayPhone;
        }
        $dir = self::contactDirectoryMap($cfg);
        $known = ($pk !== '' && !empty($dir[$pk])) ? trim((string) $dir[$pk]) : '';
        /* Nom API Unipile seulement s’il ne ressemble pas à un numéro */
        $apiLooksLikePhone = $apiName === ''
            || $apiName === $phone
            || $apiName === $displayPhone
            || preg_match('/^\+?\d[\d\s\-.]{6,}$/', $apiName);
        if ($known !== '') {
            return [
                'name' => $known,
                'phone' => $displayPhone !== '' ? $displayPhone : $phone,
                'phone_key' => $pk,
                'is_known' => true,
                'api_name' => $apiName,
            ];
        }
        if (!$apiLooksLikePhone) {
            return [
                'name' => $apiName,
                'phone' => $displayPhone !== '' ? $displayPhone : $phone,
                'phone_key' => $pk,
                'is_known' => false,
                'api_name' => $apiName,
            ];
        }
        $fallback = $displayPhone !== '' ? $displayPhone : ($phone !== '' ? $phone : 'Contact');
        return [
            'name' => $fallback,
            'phone' => $displayPhone !== '' ? $displayPhone : $phone,
            'phone_key' => $pk,
            'is_known' => false,
            'api_name' => $apiName,
        ];
    }

    /**
     * Push mobile / écran admin : « Canal - Nom » + corps = message client.
     * Même format pour WhatsApp, Messenger, Instagram, Telegram.
     *
     * @param array{channel?:string,inbound_voice?:bool,inbound_image?:bool} $opts
     */
    public static function notifyInboundAdmin(
        string $chatId,
        string $phone,
        string $name,
        string $text,
        bool $isNewContact,
        $cfg = null,
        array $opts = []
    ): void {
        $channel = strtolower(trim((string) ($opts['channel'] ?? 'whatsapp')));
        if ($channel === '') {
            $channel = 'whatsapp';
        }
        $channelLabels = [
            'whatsapp' => 'WhatsApp',
            'messenger' => 'Messenger',
            'instagram' => 'Instagram',
            'telegram' => 'Telegram',
            'tiktok' => 'TikTok',
        ];
        $channelLabel = $channelLabels[$channel] ?? ucfirst($channel);
        $viewMap = [
            'whatsapp' => 'whatsapp',
            'messenger' => 'messenger',
            'instagram' => 'instagram',
            'telegram' => 'telegram',
            'tiktok' => 'tiktok',
        ];
        $view = $viewMap[$channel] ?? 'whatsapp';

        $label = trim($name) !== '' ? trim($name) : (trim($phone) !== '' ? trim($phone) : $channelLabel);
        $rawBody = trim($text);
        $inboundVoice = !empty($opts['inbound_voice'])
            || (bool) preg_match('/^\[Message vocal\]/iu', $rawBody)
            || strcasecmp($rawBody, 'Message vocal') === 0;
        $inboundImage = !empty($opts['inbound_image'])
            || (bool) preg_match('/^\[Image reçue\]/iu', $rawBody)
            || strcasecmp($rawBody, 'Image') === 0
            || strcasecmp($rawBody, 'Photo') === 0;

        if ($inboundVoice) {
            $body = 'Message vocal';
        } elseif ($inboundImage) {
            $body = 'Photo';
        } elseif (strcasecmp($rawBody, 'Vidéo') === 0 || (bool) preg_match('/^\[Vidéo/iu', $rawBody)) {
            $body = 'Vidéo';
        } else {
            $body = $rawBody;
            /* Retirer préfixes techniques pour l’aperçu mobile */
            $body = preg_replace('/^\[Message vocal\]\s*/iu', '', $body) ?? $body;
            $body = preg_replace('/^\[Image reçue\]\s*/iu', '', $body) ?? $body;
            $body = trim($body);
            if (function_exists('mb_strlen') && function_exists('mb_substr')) {
                if (mb_strlen($body) > 140) {
                    $body = mb_substr($body, 0, 137) . '…';
                }
            } elseif (strlen($body) > 140) {
                $body = substr($body, 0, 137) . '...';
            }
        }

        $title = $isNewContact
            ? ('Nouveau contact ' . $channelLabel . ' - ' . $label)
            : ($channelLabel . ' - ' . $label);
        $url = '/admin.php?pf_view=' . rawurlencode($view);
        if ($channel === 'whatsapp') {
            $url .= '&wa_chat=' . rawurlencode($chatId);
        } else {
            $url .= '&soc_peer=' . rawurlencode($chatId);
        }
        $tagPrefix = 'pf-' . preg_replace('/[^a-z0-9]+/i', '', $channel);
        $msgBody = $body !== '' ? $body : 'Nouveau message';
        $msgBody = trim(preg_replace('/\bfrom\s+Paisible\s*Fly\b/iu', '', $msgBody) ?? $msgBody);
        $msgBody = trim(preg_replace('/\bPaisible\s*Fly(?:\s*[–—\-]\s*Agency)?\b/iu', '', $msgBody) ?? $msgBody);
        $msgBody = trim(preg_replace('/\s{2,}/u', ' ', $msgBody) ?? $msgBody);
        if ($msgBody === '') {
            $msgBody = 'Nouveau message';
        }
        $uniq = substr(md5($chatId . '|' . $msgBody . '|' . microtime(true)), 0, 12);
        $pushPayload = [
            'title' => $title,
            'body' => $msgBody,
            'kind' => $channel,
            'tag' => $tagPrefix . '-msg-' . $uniq,
            'renotify' => true,
            'url' => $url,
            'action' => 'ouvrir_' . $channel,
            'ref' => $chatId,
            'type' => $isNewContact ? ($channel . '_new') : $channel,
            'from_name' => $label,
        ];
        /* Chaque message (nouveau OU ancien client) → cloche + écran téléphone. */
        if (is_file(__DIR__ . '/PfAdminNotif.php')) {
            require_once __DIR__ . '/PfAdminNotif.php';
            PfAdminNotif::push([
                'id' => $channel . ':' . ($phone !== '' ? self::phoneKey($phone) : $chatId) . ':' . $uniq,
                'type' => $isNewContact ? ($channel . '_new') : $channel,
                'title' => $title,
                'body' => $msgBody,
                'action' => 'ouvrir_' . $channel,
                'ref' => $chatId,
                'unread' => true,
            ]);
        }
        if (is_file(__DIR__ . '/PfAdminPush.php')) {
            require_once __DIR__ . '/PfAdminPush.php';
            PfAdminPush::setPendingForOthers('', $pushPayload, $cfg);
            PfAdminPush::notify($pushPayload, '', [], $cfg);
        }
    }

    /**
     * Démarrer / ouvrir une discussion par numéro (Unipile).
     *
     * @return array{ok:bool,chat_id?:string,error?:string,status?:int}
     */
    public static function startChatByPhone(string $phone, string $text = '', string $accountId = '', $cfg = null): array
    {
        $pk = self::phoneKey($phone);
        if ($pk === '' || strlen($pk) < 8) {
            return ['ok' => false, 'error' => 'Numéro invalide'];
        }
        if ($accountId === '') {
            $accountId = self::whatsappAccountId($cfg);
        }
        if ($accountId === '') {
            return ['ok' => false, 'error' => 'Aucun compte WhatsApp Unipile'];
        }
        $form = [
            'account_id' => $accountId,
            'attendees_ids' => $pk,
        ];
        if (trim($text) !== '') {
            $form['text'] = trim($text);
        }
        $res = self::request('POST', 'chats', ['multipart' => $form, 'timeout' => 40], $cfg);
        if (empty($res['ok'])) {
            /* Variante JSON */
            $res = self::request('POST', 'chats', [
                'json' => [
                    'account_id' => $accountId,
                    'attendees_ids' => [$pk],
                    'text' => trim($text),
                ],
                'timeout' => 40,
            ], $cfg);
        }
        if (empty($res['ok'])) {
            return [
                'ok' => false,
                'error' => (string) ($res['error'] ?? 'Impossible de démarrer la discussion'),
                'status' => (int) ($res['status'] ?? 0),
            ];
        }
        $body = is_array($res['body']) ? $res['body'] : [];
        $chatId = trim((string) ($body['id'] ?? $body['chat_id'] ?? ''));
        if ($chatId === '' && !empty($body['chat']) && is_array($body['chat'])) {
            $chatId = trim((string) ($body['chat']['id'] ?? ''));
        }
        return ['ok' => true, 'chat_id' => $chatId, 'account_id' => $accountId, 'body' => $body];
    }

    /** Normalise un id WhatsApp / Unipile pour comparaison (chiffres ou LID). */
    public static function normalizeIdentity(string $id): string
    {
        $id = trim($id);
        if ($id === '') {
            return '';
        }
        $id = strtolower($id);
        if (preg_match('/^(\d+)@(s\.whatsapp\.net|c\.us)$/', $id, $m)) {
            return $m[1];
        }
        if (preg_match('/^([a-z0-9._\-]+)@lid$/', $id, $m)) {
            return 'lid:' . $m[1];
        }
        if (preg_match('/^\+?(\d{8,15})$/', $id, $m)) {
            return $m[1];
        }
        return $id;
    }

    /**
     * @return list<string>
     */
    public static function collectOwnIdentities(array $payload, $cfg = null): array
    {
        $ids = [];
        $push = static function (string $v) use (&$ids): void {
            $n = self::normalizeIdentity($v);
            if ($n !== '') {
                $ids[$n] = true;
            }
        };

        $info = is_array($payload['account_info'] ?? null) ? $payload['account_info'] : [];
        foreach (['user_id', 'public_identifier', 'provider_id', 'id'] as $k) {
            if (!empty($info[$k])) {
                $push((string) $info[$k]);
            }
        }
        if (!empty($payload['account_user_id'])) {
            $push((string) $payload['account_user_id']);
        }

        $c = self::loadConfig($cfg);
        foreach (['own_provider_id', 'own_phone', 'own_user_id'] as $k) {
            if (!empty($c[$k])) {
                $push((string) $c[$k]);
            }
        }
        if (!empty($c['own_ids']) && is_array($c['own_ids'])) {
            foreach ($c['own_ids'] as $oid) {
                $push((string) $oid);
            }
        }

        /* Cache account_id → provider id (rempli après 1er envoi / fetch) */
        $accountId = trim((string) ($payload['account_id'] ?? ''));
        if ($accountId !== '') {
            $mapPath = self::generatedDir($cfg) . '/unipile-own-ids.json';
            if (is_file($mapPath)) {
                $map = json_decode((string) @file_get_contents($mapPath), true);
                if (is_array($map) && !empty($map[$accountId]) && is_array($map[$accountId])) {
                    foreach ($map[$accountId] as $oid) {
                        $push((string) $oid);
                    }
                }
            }
        }

        return array_keys($ids);
    }

    public static function rememberOwnIdentity(string $accountId, string $identity, $cfg = null): void
    {
        $accountId = trim($accountId);
        $identity = trim($identity);
        if ($accountId === '' || $identity === '') {
            return;
        }
        $path = self::generatedDir($cfg) . '/unipile-own-ids.json';
        $map = [];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $map = is_array($raw) ? $raw : [];
        }
        if (!isset($map[$accountId]) || !is_array($map[$accountId])) {
            $map[$accountId] = [];
        }
        $n = self::normalizeIdentity($identity);
        if ($n === '') {
            return;
        }
        if (!in_array($n, $map[$accountId], true) && !in_array($identity, $map[$accountId], true)) {
            $map[$accountId][] = $identity;
        }
        @file_put_contents($path, json_encode($map, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    /**
     * True = message sortant / notre compte → NE PAS répondre (anti-boucle).
     */
    public static function isOwnMessage(array $payload, $cfg = null): bool
    {
        $msgObj = (isset($payload['message']) && is_array($payload['message'])) ? $payload['message'] : [];
        $dataObj = (isset($payload['data']) && is_array($payload['data'])) ? $payload['data'] : [];
        $sender = is_array($payload['sender'] ?? null) ? $payload['sender'] : [];

        /* 1) Flag officiel Unipile (v1/v2) — le plus fiable */
        foreach ([
            $payload['is_sender'] ?? null,
            $payload['from_me'] ?? null,
            $msgObj['is_sender'] ?? null,
            $dataObj['is_sender'] ?? null,
            $sender['is_sender'] ?? null,
            $sender['is_self'] ?? null,
        ] as $flag) {
            if ($flag === true || $flag === 1 || $flag === '1' || $flag === 'true') {
                return true;
            }
        }

        $folder = strtoupper(trim((string) (
            $payload['folder']
            ?? ($msgObj['folder'] ?? '')
            ?? ($payload['chat_folder'] ?? '')
        )));
        if (in_array($folder, ['SENT', 'OUTBOX', 'OUTGOING'], true)) {
            return true;
        }

        $direction = strtolower(trim((string) (
            $payload['direction']
            ?? ($msgObj['direction'] ?? '')
        )));
        if (in_array($direction, ['outbound', 'out', 'sent', 'outgoing'], true)) {
            return true;
        }

        /* 2) Comparaison sender ↔ compte connecté (ids normalisés) */
        $senderCandidates = [
            (string) ($sender['attendee_provider_id'] ?? ''),
            (string) ($sender['attendee_id'] ?? ''),
            (string) ($sender['provider_id'] ?? ''),
            (string) ($sender['id'] ?? ''),
            (string) ($payload['sender_id'] ?? ''),
            (string) ($msgObj['sender_id'] ?? ''),
        ];
        $own = self::collectOwnIdentities($payload, $cfg);
        if ($own !== []) {
            foreach ($senderCandidates as $sid) {
                $n = self::normalizeIdentity($sid);
                if ($n !== '' && in_array($n, $own, true)) {
                    return true;
                }
            }
        }

        $info = is_array($payload['account_info'] ?? null) ? $payload['account_info'] : [];
        $ownId = trim((string) ($info['user_id'] ?? ''));
        $senderId = trim((string) ($sender['attendee_provider_id'] ?? ''));
        if ($ownId !== '' && $senderId !== '' && $ownId === $senderId) {
            return true;
        }

        /* 3) Écho de notre envoi API (empreinte texte + chat, 2 min) */
        $chatId = trim((string) ($payload['chat_id'] ?? ($msgObj['chat_id'] ?? '')));
        $text = '';
        if (is_string($payload['message'] ?? null)) {
            $text = trim((string) $payload['message']);
        } elseif ($msgObj !== []) {
            $text = trim((string) ($msgObj['text'] ?? $msgObj['body'] ?? $msgObj['message'] ?? ''));
        }
        if ($text === '' && isset($payload['text'])) {
            $text = trim((string) $payload['text']);
        }
        if ($chatId !== '' && $text !== '' && self::isRecentOutbound($chatId, $text, $cfg)) {
            return true;
        }

        return false;
    }

    public static function markRecentOutbound(string $chatId, string $text, $cfg = null): void
    {
        $chatId = trim($chatId);
        $text = trim($text);
        if ($chatId === '' || $text === '') {
            return;
        }
        $path = self::generatedDir($cfg) . '/unipile-outbound.json';
        $list = [];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $list = is_array($raw) ? $raw : [];
        }
        $fp = '';
        if (class_exists('PfAgentAi', false) || is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            $fp = PfAgentAi::replySimilarityFingerprint($text);
        }
        $list[] = [
            'chat_id' => $chatId,
            'hash' => hash('sha256', $chatId . "\n" . $text),
            'fp' => $fp,
            'at' => time(),
        ];
        /* garder 2 minutes / 80 dernières pour l’écho webhook */
        $now = time();
        $list = array_values(array_filter($list, static function ($row) use ($now) {
            return is_array($row) && isset($row['at']) && ($now - (int) $row['at']) < 120;
        }));
        $list = array_slice($list, -80);
        @file_put_contents($path, json_encode($list, JSON_UNESCAPED_UNICODE), LOCK_EX);

        /* Journal anti-spam global (autres chats, ~6 h) */
        self::rememberGlobalReplyFingerprint($chatId, $text, $cfg);
    }

    /**
     * Mémorise une empreinte de réponse pour éviter le spam (textes identiques multi-clients).
     */
    public static function rememberGlobalReplyFingerprint(string $chatId, string $text, $cfg = null): void
    {
        $text = trim($text);
        if ($text === '') {
            return;
        }
        require_once __DIR__ . '/PfAgentAi.php';
        $fp = PfAgentAi::replySimilarityFingerprint($text);
        if ($fp === '') {
            return;
        }
        $path = self::generatedDir($cfg) . '/unipile-reply-fps.json';
        $list = [];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $list = is_array($raw) ? $raw : [];
        }
        $snippet = PfAgentAi::normalizeForSimilarity($text);
        if (function_exists('mb_substr')) {
            $snippet = mb_substr($snippet, 0, 400, 'UTF-8');
        } else {
            $snippet = substr($snippet, 0, 400);
        }
        $list[] = [
            'chat_id' => trim($chatId),
            'fp' => $fp,
            'sn' => $snippet,
            'at' => time(),
        ];
        $now = time();
        $list = array_values(array_filter($list, static function ($row) use ($now) {
            return is_array($row) && isset($row['at']) && ($now - (int) $row['at']) < 21600; /* 6 h */
        }));
        $list = array_slice($list, -300);
        @file_put_contents($path, json_encode($list, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * True si une réponse quasi-identique a déjà été envoyée à un AUTRE client récemment.
     */
    public static function isNearDuplicateGlobalReply(string $chatId, string $text, $cfg = null): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }
        require_once __DIR__ . '/PfAgentAi.php';
        $fp = PfAgentAi::replySimilarityFingerprint($text);
        $path = self::generatedDir($cfg) . '/unipile-reply-fps.json';
        if (!is_file($path) || $fp === '') {
            return false;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return false;
        }
        $now = time();
        $chatId = trim($chatId);
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (($now - (int) ($row['at'] ?? 0)) > 21600) {
                continue;
            }
            if (trim((string) ($row['chat_id'] ?? '')) === $chatId) {
                continue;
            }
            /* Empreinte exacte (après normalisation anti-spam) */
            if ((string) ($row['fp'] ?? '') === $fp) {
                return true;
            }
            /* Chevauchement de mots élevé = même fond recopié */
            $prev = trim((string) ($row['sn'] ?? ''));
            if ($prev !== '' && PfAgentAi::replyWordOverlapRatio($text, $prev) >= 0.78) {
                return true;
            }
        }
        return false;
    }

    /** Variantes de message d’erreur technique (anti-spam). */
    public static function technicalFallbackReply(string $seed = ''): string
    {
        $variants = [
            'Bonjour, je suis Keyna de Paisible Fly – Agency. '
                . 'Je rencontre un souci technique momentané pour traiter votre message. '
                . 'Un conseiller va vous répondre rapidement. Merci de votre patience.',
            'Merci pour votre message. Keyna (Paisible Fly) a un petit souci technique juste maintenant. '
                . 'Un membre de l’équipe vous répondra très vite.',
            'Je suis Keyna. Impossible de finaliser la réponse automatiquement pour l’instant. '
                . 'Un conseiller Paisible Fly prend le relais sous peu — merci de patienter.',
            'Message bien reçu. Mon système hésite un instant ; un conseiller vous répond rapidement.',
            'Désolée pour le contretemps technique. L’équipe Paisible Fly vous écrit dans les plus brefs délais.',
            'Keyna ici — je ne peux pas traiter ce message correctement tout de suite. '
                . 'Un conseiller vous assiste rapidement. Merci de votre compréhension.',
        ];
        if ($seed !== '') {
            $idx = abs((int) sprintf('%u', crc32('tech|' . $seed))) % count($variants);
            return $variants[$idx];
        }
        try {
            return $variants[random_int(0, count($variants) - 1)];
        } catch (Throwable $e) {
            return $variants[0];
        }
    }

    public static function sttFailReply(string $seed = ''): string
    {
        $call = self::callLinkUrl();
        $variants = [
            "J’ai bien reçu votre note vocale, mais je n’ai pas pu l’écouter clairement. "
                . "Pouvez-vous réécrire en texte, ou me rappeler en un mot le sujet ? "
                . "Pour parler en direct : {$call}",
            "Votre vocal est arrivé, mais l’écoute n’est pas nette de mon côté. "
                . "Un court message texte m’aiderait — ou un appel ici : {$call}",
            "Merci pour l’audio. Je n’arrive pas à bien le comprendre. "
                . "Réécrivez l’essentiel en texte, s’il vous plaît. Appel possible : {$call}",
            "Note vocale reçue — qualité insuffisante pour moi. "
                . "Envoyez le sujet en texte, ou lancez un appel : {$call}",
        ];
        if ($seed !== '') {
            $idx = abs((int) sprintf('%u', crc32('stt|' . $seed))) % count($variants);
            return $variants[$idx];
        }
        try {
            return $variants[random_int(0, count($variants) - 1)];
        } catch (Throwable $e) {
            return $variants[0];
        }
    }

    public static function isRecentOutbound(string $chatId, string $text, $cfg = null): bool
    {
        $path = self::generatedDir($cfg) . '/unipile-outbound.json';
        if (!is_file($path)) {
            return false;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return false;
        }
        $want = hash('sha256', trim($chatId) . "\n" . trim($text));
        $now = time();
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (($now - (int) ($row['at'] ?? 0)) > 120) {
                continue;
            }
            if ((string) ($row['hash'] ?? '') === $want) {
                return true;
            }
        }
        return false;
    }

    public static function alreadyHandled(string $messageId, $cfg = null): bool
    {
        $messageId = trim($messageId);
        if ($messageId === '') {
            return false;
        }
        $path = self::generatedDir($cfg) . '/unipile-handled.json';
        $list = [];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $list = is_array($raw) ? $raw : [];
        }
        return in_array($messageId, $list, true);
    }

    public static function markHandled(string $messageId, $cfg = null): void
    {
        $messageId = trim($messageId);
        if ($messageId === '') {
            return;
        }
        $path = self::generatedDir($cfg) . '/unipile-handled.json';
        $list = [];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $list = is_array($raw) ? $raw : [];
        }
        if (!in_array($messageId, $list, true)) {
            $list[] = $messageId;
        }
        $list = array_slice($list, -500);
        @file_put_contents($path, json_encode($list, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * Historique conversation (pour le LLM) — mémoire multi-jours.
     *
     * @return list<array{role:string,content:string}>
     */
    public static function loadHistory(string $chatId, $cfg = null): array
    {
        $out = [];
        foreach (self::loadHistoryRaw($chatId, $cfg) as $row) {
            $out[] = ['role' => (string) $row['role'], 'content' => (string) $row['content']];
        }
        return $out;
    }

    /**
     * @return list<array{role:string,content:string,at?:string}>
     */
    public static function loadHistoryRaw(string $chatId, $cfg = null): array
    {
        $chatId = preg_replace('/[^A-Za-z0-9_\-]/', '_', $chatId) ?: 'chat';
        $path = self::chatsDir($cfg) . '/' . $chatId . '.json';
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw) || empty($raw['messages']) || !is_array($raw['messages'])) {
            return [];
        }
        $out = [];
        foreach ($raw['messages'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $role = (string) ($row['role'] ?? '');
            $content = trim((string) ($row['content'] ?? ''));
            if ($content === '' || !in_array($role, ['user', 'assistant'], true)) {
                continue;
            }
            $item = ['role' => $role, 'content' => $content];
            $at = trim((string) ($row['at'] ?? ''));
            if ($at !== '') {
                $item['at'] = $at;
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Toutes les anciennes discussions Keyna ↔ ce client (plusieurs fichiers / canaux).
     *
     * @return list<array{role:string,content:string}>
     */
    public static function loadClientMemory(string $chatId, string $phone = '', $cfg = null): array
    {
        $chunks = [];
        $seenFile = [];
        $add = function (string $id) use (&$chunks, &$seenFile, $cfg) {
            $safe = preg_replace('/[^A-Za-z0-9_\-]/', '_', $id) ?: '';
            if ($safe === '' || isset($seenFile[$safe])) {
                return;
            }
            $seenFile[$safe] = true;
            foreach (self::loadHistoryRaw($id, $cfg) as $row) {
                $chunks[] = $row;
            }
        };
        $add($chatId);
        $digits = preg_replace('/\D+/', '', $phone !== '' ? $phone : $chatId) ?: '';
        if (strlen($digits) >= 8) {
            $add('meta:' . $digits);
            if (strlen($digits) > 10) {
                $add('meta:' . substr($digits, -10));
                $add('meta:' . substr($digits, -9));
            }
            $dir = self::chatsDir($cfg);
            $needles = array_unique([
                $digits,
                substr($digits, -11),
                substr($digits, -10),
                substr($digits, -9),
            ]);
            $extra = 0;
            foreach ($needles as $needle) {
                if (strlen($needle) < 8 || $extra >= 20) {
                    continue;
                }
                foreach (glob($dir . DIRECTORY_SEPARATOR . '*' . $needle . '*.json') ?: [] as $file) {
                    if ($extra >= 20) {
                        break;
                    }
                    $base = preg_replace('/\.json$/i', '', basename((string) $file));
                    $add((string) $base);
                    $extra++;
                }
            }
        }
        usort($chunks, static function ($a, $b) {
            return strcmp((string) ($a['at'] ?? ''), (string) ($b['at'] ?? ''));
        });
        $out = [];
        $seen = [];
        foreach ($chunks as $row) {
            $k = $row['role'] . '|' . md5($row['content']);
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = ['role' => $row['role'], 'content' => $row['content']];
        }
        if (count($out) > 400) {
            $out = array_slice($out, -400);
        }
        return $out;
    }

    /**
     * Importe d’anciens messages (inbox Cloud, autre canal) dans la mémoire du client.
     *
     * @param list<array{role?:string,content?:string,at?:string}> $rows
     */
    public static function importHistoryRows(string $chatId, array $rows, $cfg = null): void
    {
        if ($rows === []) {
            return;
        }
        $safe = preg_replace('/[^A-Za-z0-9_\-]/', '_', $chatId) ?: 'chat';
        $path = self::chatsDir($cfg) . '/' . $safe . '.json';
        $data = ['chat_id' => $chatId, 'messages' => [], 'updated_at' => date('c')];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw)) {
                $data = array_merge($data, $raw);
            }
        }
        if (!isset($data['messages']) || !is_array($data['messages'])) {
            $data['messages'] = [];
        }
        $have = [];
        foreach ($data['messages'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $have[(string) ($row['role'] ?? '') . '|' . md5(trim((string) ($row['content'] ?? '')))] = true;
        }
        $added = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $role = (string) ($row['role'] ?? '');
            $content = trim((string) ($row['content'] ?? ''));
            if ($content === '' || !in_array($role, ['user', 'assistant'], true)) {
                continue;
            }
            $k = $role . '|' . md5($content);
            if (isset($have[$k])) {
                continue;
            }
            $have[$k] = true;
            $item = ['role' => $role, 'content' => $content, 'at' => date('c')];
            $at = trim((string) ($row['at'] ?? ($row['created_at'] ?? '')));
            if ($at !== '') {
                $item['at'] = $at;
            }
            $data['messages'][] = $item;
            $added++;
        }
        if ($added < 1) {
            return;
        }
        usort($data['messages'], static function ($a, $b) {
            return strcmp((string) ($a['at'] ?? ''), (string) ($b['at'] ?? ''));
        });
        $data['messages'] = array_slice($data['messages'], -400);
        $data['updated_at'] = date('c');
        @file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    public static function appendHistory(string $chatId, string $role, string $content, $cfg = null): void
    {
        $safe = preg_replace('/[^A-Za-z0-9_\-]/', '_', $chatId) ?: 'chat';
        $path = self::chatsDir($cfg) . '/' . $safe . '.json';
        $data = ['chat_id' => $chatId, 'messages' => [], 'updated_at' => date('c')];
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw)) {
                $data = array_merge($data, $raw);
            }
        }
        if (!isset($data['messages']) || !is_array($data['messages'])) {
            $data['messages'] = [];
        }
        $content = trim($content);
        if ($content === '' || !in_array($role, ['user', 'assistant'], true)) {
            return;
        }
        /* Anti-doublon immédiat (écho / double webhook) */
        $last = $data['messages'] !== [] ? end($data['messages']) : null;
        if (is_array($last)
            && (string) ($last['role'] ?? '') === $role
            && trim((string) ($last['content'] ?? '')) === $content
        ) {
            return;
        }
        $data['messages'][] = [
            'role' => $role,
            'content' => $content,
            'at' => date('c'),
        ];
        /* Mémoire longue : ~400 tours (anciennes conversations du même client) */
        $data['messages'] = array_slice($data['messages'], -400);
        $data['updated_at'] = date('c');
        @file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        try {
            if (is_file(__DIR__ . '/PfChatHistory.php')) {
                require_once __DIR__ . '/PfChatHistory.php';
                if (class_exists('PfChatHistory', false)) {
                    PfChatHistory::append($chatId, $role, $content, 'whatsapp', '', $cfg);
                }
            }
        } catch (Throwable $eHist) {
        }
    }

    /**
     * Lit en silence une réponse d’agent humain (sans répondre).
     * Retourne true si le message a été mémorisé dans l’historique.
     */
    public static function ingestSilentHumanOutbound(array $payload, $cfg = null): bool
    {
        $chatId = trim((string) ($payload['chat_id'] ?? ''));
        if ($chatId === '' && is_array($payload['message'] ?? null)) {
            $chatId = trim((string) ($payload['message']['chat_id'] ?? ''));
        }
        if ($chatId === '') {
            return false;
        }

        $text = self::extractInboundPlainText($payload);
        if ($text === '') {
            /* Caption / partage média sans texte */
            $atts = self::extractAttachments($payload);
            if ($atts !== []) {
                $text = '[Média envoyé par un conseiller]';
            }
        }
        if ($text === '') {
            return false;
        }

        /* Écho de Keyna elle-même → ne pas re-stocker */
        if (self::isRecentOutbound($chatId, $text, $cfg)) {
            return false;
        }
        if (strpos($text, '[Message vocal]') === 0 || $text === '[voice_note]') {
            if (self::isRecentOutbound($chatId, '[voice_note]', $cfg)) {
                return false;
            }
        }

        $tagged = '[Message d’un conseiller humain] ' . $text;
        self::appendHistory($chatId, 'assistant', $tagged, $cfg);
        self::log(
            'silent_human_ingest chat=' . substr($chatId, 0, 40)
            . ' chars=' . strlen($text),
            $cfg
        );
        return true;
    }

    /**
     * Envoie les affiches (show_image) sur WhatsApp / Messenger / IG / Telegram.
     *
     * @param array<string,mixed> $ui
     * @return array{sent:int,failed:int,details:list<string>}
     */
    public static function sendOfferImagesFromUi(
        string $chatId,
        array $ui,
        string $accountId = '',
        $cfg = null,
        string $provider = 'WHATSAPP'
    ): array {
        $sent = 0;
        $failed = 0;
        $details = [];
        $buttons = is_array($ui['buttons'] ?? null) ? $ui['buttons'] : [];
        if ($buttons === []) {
            return ['sent' => 0, 'failed' => 0, 'details' => []];
        }
        if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
        }
        $seen = [];
        foreach ($buttons as $b) {
            if (!is_array($b)) {
                continue;
            }
            $action = strtolower(trim((string) ($b['action'] ?? '')));
            if ($action !== 'show_image') {
                continue;
            }
            $url = trim((string) ($b['url'] ?? $b['image'] ?? $b['image_url'] ?? ''));
            if ($url === '') {
                continue;
            }
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'absolutizeMediaUrl')) {
                $url = PfAgentAi::absolutizeMediaUrl($url);
            }
            if ($url === '' || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $local = self::downloadUrlToTemp($url, $cfg);
            if ($local === null || !is_file($local)) {
                $failed++;
                $details[] = 'dl_fail:' . substr($url, 0, 80);
                continue;
            }
            $opts = [
                'text' => '',
            ];
            if ($provider !== 'WHATSAPP') {
                $opts['provider'] = $provider;
                $opts['no_wa_fallback'] = true;
            }
            $res = self::sendChatAttachment($chatId, $local, $accountId, $cfg, $opts);
            @unlink($local);
            if (!empty($res['ok'])) {
                $sent++;
                self::markRecentOutbound($chatId, '[offer_image:' . basename(parse_url($url, PHP_URL_PATH) ?: 'img') . ']', $cfg);
                $details[] = 'ok:' . substr($url, 0, 60);
                usleep(250000);
            } else {
                $failed++;
                $details[] = 'send_fail:' . substr((string) ($res['error'] ?? 'err'), 0, 80);
            }
        }
        return ['sent' => $sent, 'failed' => $failed, 'details' => $details];
    }

    /** Télécharge une URL média vers un fichier temporaire. */
    public static function downloadUrlToTemp(string $url, $cfg = null): ?string
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return null;
        }
        /* Fichier local kb sur le même serveur */
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '');
        if (stripos($path, '/api/agent-kb-file.php') !== false || stripos($path, 'agent-kb-file.php') !== false) {
            $q = [];
            parse_str((string) (parse_url($url, PHP_URL_QUERY) ?: ''), $q);
            $f = trim((string) ($q['f'] ?? $q['file'] ?? $q['path'] ?? ''));
            if ($f !== '') {
                $root = dirname(__DIR__);
                $candidates = [
                    $root . '/' . ltrim($f, '/'),
                    $root . '/generated/agent-kb/' . basename($f),
                    $root . '/generated/kb/' . basename($f),
                ];
                foreach ($candidates as $c) {
                    if (is_file($c) && filesize($c) > 64) {
                        $ext = strtolower(pathinfo($c, PATHINFO_EXTENSION) ?: 'jpg');
                        $tmp = sys_get_temp_dir() . '/pf_offer_' . bin2hex(random_bytes(4)) . '.' . $ext;
                        if (@copy($c, $tmp)) {
                            return $tmp;
                        }
                    }
                }
            }
        }

        $bin = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_TIMEOUT => 40,
                    CURLOPT_CONNECTTIMEOUT => 12,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_USERAGENT => 'PaisibleFly-Keyna/1.0',
                ]);
                $body = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $ctype = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
                curl_close($ch);
                if ($code >= 200 && $code < 400 && is_string($body) && strlen($body) > 64) {
                    $bin = $body;
                    $ext = 'jpg';
                    if (strpos($ctype, 'png') !== false) {
                        $ext = 'png';
                    } elseif (strpos($ctype, 'webp') !== false) {
                        $ext = 'webp';
                    } elseif (strpos($ctype, 'gif') !== false) {
                        $ext = 'gif';
                    } elseif (strpos($ctype, 'jpeg') !== false || strpos($ctype, 'jpg') !== false) {
                        $ext = 'jpg';
                    } else {
                        $pe = strtolower(pathinfo((string) (parse_url($url, PHP_URL_PATH) ?: ''), PATHINFO_EXTENSION));
                        if (in_array($pe, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                            $ext = $pe === 'jpeg' ? 'jpg' : $pe;
                        }
                    }
                    $tmp = sys_get_temp_dir() . '/pf_offer_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (@file_put_contents($tmp, $bin) !== false) {
                        return $tmp;
                    }
                }
            }
        }
        return null;
    }

    public static function log(string $line, $cfg = null): void
    {
        $path = self::generatedDir($cfg) . '/unipile-webhook-log.txt';
        $row = date('c') . ' ' . $line . "\n";
        @file_put_contents($path, $row, FILE_APPEND | LOCK_EX);
    }

    /**
     * Dernière erreur Keyna/Unipile (diagnostic admin, sans secrets).
     *
     * @param array<string,mixed> $row
     */
    public static function writeLastError(array $row, $cfg = null): void
    {
        $path = self::generatedDir($cfg) . '/keyna-last-error.json';
        $row['at'] = (string) ($row['at'] ?? date('c'));
        @file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        self::log('LAST_ERROR ' . substr((string) ($row['error'] ?? ''), 0, 220), $cfg);
    }

    /** @return array<string,mixed> */
    public static function readLastError($cfg = null): array
    {
        $path = self::generatedDir($cfg) . '/keyna-last-error.json';
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? $raw : [];
    }

    public static function callLinkUrl(): string
    {
        return 'https://paisiblefly.com/assistance-call';
    }

    public static function audioTmpDir($cfg = null): string
    {
        $dir = self::generatedDir($cfg) . '/unipile-audio';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Deny from all\n");
        }
        return $dir;
    }

    /**
     * GET binaire (pièces jointes Unipile).
     *
     * @return array{ok:bool,status:int,raw:string,content_type:string,error?:string}
     */
    public static function requestBinary(string $method, string $path, $cfg = null, int $timeout = 60): array
    {
        $c = self::loadConfig($cfg);
        $apiKey = trim((string) ($c['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['ok' => false, 'status' => 0, 'raw' => '', 'content_type' => '', 'error' => 'UNIPILE_API_KEY manquant'];
        }
        $url = rtrim(self::apiRoot($cfg), '/') . '/' . ltrim($path, '/');
        $pq = self::apiPortQuery($cfg);
        if ($pq !== '') {
            $url .= (strpos($url, '?') === false ? '?' : '&') . $pq;
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'status' => 0, 'raw' => '', 'content_type' => '', 'error' => 'curl_init failed'];
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Accept: */*',
                'X-API-KEY: ' . $apiKey,
            ],
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($raw === '' && $cerr !== '') {
            return ['ok' => false, 'status' => $status, 'raw' => '', 'content_type' => $ctype, 'error' => $cerr];
        }
        return [
            'ok' => $status >= 200 && $status < 300 && $raw !== '',
            'status' => $status,
            'raw' => $raw,
            'content_type' => $ctype,
            'error' => ($status >= 200 && $status < 300) ? null : ('HTTP ' . $status),
        ];
    }

    /**
     * @return list<array{id:string,mimetype:string,type:string,filename:string,raw:array}>
     */
    public static function extractAttachments(array $payload): array
    {
        $candidates = [];
        foreach ([
            $payload['attachments'] ?? null,
            (is_array($payload['message'] ?? null) ? ($payload['message']['attachments'] ?? null) : null),
            (is_array($payload['data'] ?? null) ? ($payload['data']['attachments'] ?? null) : null),
        ] as $raw) {
            if (is_array($raw) && $raw !== []) {
                $candidates = $raw;
                break;
            }
        }
        if ($candidates === []) {
            return [];
        }
        $list = [];
        foreach ($candidates as $att) {
            if (is_string($att) && trim($att) !== '') {
                $list[] = [
                    'id' => trim($att),
                    'mimetype' => '',
                    'type' => '',
                    'filename' => '',
                    'raw' => ['id' => trim($att)],
                ];
                continue;
            }
            if (!is_array($att)) {
                continue;
            }
            $id = trim((string) (
                $att['id']
                ?? $att['attachment_id']
                ?? $att['attachmentId']
                ?? $att['file_id']
                ?? ''
            ));
            /* Parfois l’id est dans url att://… */
            if ($id === '' && !empty($att['url']) && is_string($att['url'])) {
                $u = (string) $att['url'];
                if (preg_match('#^att://(.+)$#', $u, $m)) {
                    $id = trim($m[1]);
                }
            }
            if ($id === '') {
                continue;
            }
            $list[] = [
                'id' => $id,
                'mimetype' => strtolower(trim((string) (
                    $att['mimetype']
                    ?? $att['mime_type']
                    ?? $att['mimeType']
                    ?? $att['content_type']
                    ?? $att['contentType']
                    ?? ''
                ))),
                'type' => strtolower(trim((string) ($att['type'] ?? $att['attachment_type'] ?? ''))),
                'filename' => strtolower(trim((string) ($att['filename'] ?? $att['name'] ?? $att['file_name'] ?? ''))),
                'raw' => $att,
            ];
        }
        return $list;
    }

    public static function isAudioAttachment(array $att): bool
    {
        $mime = strtolower((string) ($att['mimetype'] ?? ''));
        $type = strtolower((string) ($att['type'] ?? ''));
        $name = strtolower((string) ($att['filename'] ?? ''));
        if ($mime !== '') {
            if (strpos($mime, 'audio/') === 0
                || $mime === 'application/ogg'
                || strpos($mime, 'ogg') !== false
                || strpos($mime, 'opus') !== false
                || strpos($mime, 'mpeg') !== false) {
                return true;
            }
        }
        if (in_array($type, [
            'audio', 'ptt', 'voice', 'voice_note', 'voice_message', 'vn',
            'audio_message', 'audiomessage', 'media_audio',
        ], true)) {
            return true;
        }
        if ($name !== '' && preg_match('/\.(ogg|opus|mp3|m4a|aac|wav|webm|oga)(\?|$)/i', $name)) {
            return true;
        }
        /* WhatsApp PTT : parfois type vide / "file" mais sticker=false + taille sans image */
        $raw = is_array($att['raw'] ?? null) ? $att['raw'] : [];
        if (!empty($raw['voice_note']) || !empty($raw['voice_message']) || !empty($raw['is_voice'])) {
            return true;
        }
        return false;
    }

    /**
     * Récupère le message complet Unipile si le webhook n’a pas (assez) d’attachments.
     *
     * @return array<string,mixed>|null
     */
    public static function fetchMessage(string $messageId, $cfg = null): ?array
    {
        $messageId = trim($messageId);
        if ($messageId === '') {
            return null;
        }
        $res = self::request('GET', 'messages/' . rawurlencode($messageId), ['timeout' => 30], $cfg);
        if (empty($res['ok']) || !is_array($res['body'])) {
            return null;
        }
        return $res['body'];
    }

    /**
     * @return array{ok:bool,path?:string,error?:string,content_type?:string,status?:int}
     */
    public static function downloadAttachment(string $messageId, string $attachmentId, $cfg = null, string $accountId = '', string $chatId = ''): array
    {
        $messageId = trim($messageId);
        $attachmentId = trim($attachmentId);
        $accountId = trim($accountId);
        $chatId = trim($chatId);
        if ($messageId === '' || $attachmentId === '') {
            return ['ok' => false, 'error' => 'ids manquants'];
        }

        /* Essayer plusieurs chemins (v1 + variantes account/chat) */
        $paths = [
            'messages/' . rawurlencode($messageId) . '/attachments/' . rawurlencode($attachmentId),
        ];
        if ($accountId !== '' && $chatId !== '') {
            $paths[] = 'chats/' . rawurlencode($chatId) . '/messages/' . rawurlencode($messageId)
                . '/attachments/' . rawurlencode($attachmentId);
        }
        /* Certaines IDs Unipile supportent mieux le path non encodé pour « = » */
        if (strpos($attachmentId, '%') === false && preg_match('/[=+\/]/', $attachmentId)) {
            $paths[] = 'messages/' . rawurlencode($messageId) . '/attachments/' . $attachmentId;
        }

        $lastErr = 'download_failed';
        $lastStatus = 0;
        $lastCtype = '';
        $bin = null;
        foreach ($paths as $path) {
            $try = self::requestBinary('GET', $path, $cfg, 90);
            $lastStatus = (int) ($try['status'] ?? 0);
            $lastCtype = (string) ($try['content_type'] ?? '');
            if (!empty($try['ok']) && strlen((string) ($try['raw'] ?? '')) >= 64) {
                /* Éviter de sauver un JSON d’erreur */
                $raw = (string) $try['raw'];
                $trim = ltrim($raw);
                if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
                    $j = json_decode($raw, true);
                    if (is_array($j) && (isset($j['status']) || isset($j['type']) || isset($j['title']))) {
                        $lastErr = (string) ($j['detail'] ?? $j['title'] ?? 'json_error_body');
                        continue;
                    }
                }
                $bin = $try;
                break;
            }
            $lastErr = (string) ($try['error'] ?? ('HTTP ' . $lastStatus));
        }
        if ($bin === null) {
            return ['ok' => false, 'error' => $lastErr, 'content_type' => $lastCtype, 'status' => $lastStatus];
        }

        $ctype = strtolower((string) ($bin['content_type'] ?? ''));
        $ext = 'bin';
        if (strpos($ctype, 'jpeg') !== false || strpos($ctype, 'jpg') !== false) {
            $ext = 'jpg';
        } elseif (strpos($ctype, 'png') !== false) {
            $ext = 'png';
        } elseif (strpos($ctype, 'gif') !== false) {
            $ext = 'gif';
        } elseif (strpos($ctype, 'webp') !== false) {
            $ext = 'webp';
        } elseif (strpos($ctype, 'mpeg') !== false || strpos($ctype, 'mp3') !== false) {
            $ext = 'mp3';
        } elseif (strpos($ctype, 'mp4') !== false || strpos($ctype, 'm4a') !== false) {
            $ext = 'm4a';
        } elseif (strpos($ctype, 'wav') !== false) {
            $ext = 'wav';
        } elseif (strpos($ctype, 'webm') !== false) {
            $ext = 'webm';
        } elseif (strpos($ctype, 'ogg') !== false || strpos($ctype, 'opus') !== false) {
            $ext = 'ogg';
        } elseif (strpos($ctype, 'aac') !== false) {
            $ext = 'aac';
        } elseif (strpos($ctype, 'pdf') !== false) {
            $ext = 'pdf';
        }
        $dest = self::audioTmpDir($cfg) . '/media_' . substr(hash('sha256', $messageId . '|' . $attachmentId), 0, 24) . '.' . $ext;
        if (@file_put_contents($dest, $bin['raw']) === false) {
            return ['ok' => false, 'error' => 'write_failed'];
        }
        return ['ok' => true, 'path' => $dest, 'content_type' => $ctype !== '' ? $ctype : 'application/octet-stream', 'status' => (int) ($bin['status'] ?? 200)];
    }

    /**
     * Transcrit le premier audio du webhook (note vocale WhatsApp).
     *
     * @return array{ok:bool,text:string,had_audio:bool,message?:string}
     */
    public static function transcribeInboundAudio(array $payload, $cfg = null): array
    {
        $messageId = trim((string) (
            $payload['message_id']
            ?? (is_array($payload['message'] ?? null) ? ($payload['message']['id'] ?? '') : '')
            ?? ''
        ));
        $accountId = trim((string) ($payload['account_id'] ?? ''));
        $chatId = trim((string) ($payload['chat_id'] ?? ''));

        $atts = self::extractAttachments($payload);
        /* Fallback : recharger le message via API (webhook parfois incomplet) */
        if ($atts === [] && $messageId !== '') {
            $full = self::fetchMessage($messageId, $cfg);
            if (is_array($full)) {
                $atts = self::extractAttachments($full);
                if ($atts === [] && !empty($full['attachments'])) {
                    $atts = self::extractAttachments(['attachments' => $full['attachments']]);
                }
                self::log(
                    'audio_fetch_msg id=' . substr($messageId, 0, 24)
                    . ' atts=' . count($atts),
                    $cfg
                );
            }
        }

        $audio = null;
        foreach ($atts as $att) {
            if (self::isAudioAttachment($att)) {
                $audio = $att;
                break;
            }
        }
        /*
         * WhatsApp note vocale seule : souvent 1 pièce jointe sans mime/type clair.
         * Si pas de texte utile + 1 attachment → tenter comme audio.
         */
        if ($audio === null && count($atts) === 1) {
            $textHint = '';
            if (is_string($payload['message'] ?? null)) {
                $textHint = trim((string) $payload['message']);
            }
            $only = $atts[0];
            $mime = (string) ($only['mimetype'] ?? '');
            $type = (string) ($only['type'] ?? '');
            $looksImage = (strpos($mime, 'image/') === 0) || in_array($type, ['img', 'image', 'sticker', 'photo'], true);
            $looksVideo = (strpos($mime, 'video/') === 0) || in_array($type, ['video', 'vid'], true);
            if ($textHint === '' && !$looksImage && !$looksVideo) {
                $audio = $only;
                self::log('audio_assume_single_att id=' . substr((string) $only['id'], 0, 40), $cfg);
            }
        }

        if ($audio === null) {
            if ($atts !== []) {
                $dbg = [];
                foreach (array_slice($atts, 0, 3) as $a) {
                    $dbg[] = [
                        'type' => (string) ($a['type'] ?? ''),
                        'mime' => (string) ($a['mimetype'] ?? ''),
                        'name' => (string) ($a['filename'] ?? ''),
                        'id' => substr((string) ($a['id'] ?? ''), 0, 36),
                    ];
                }
                self::log('audio_skip_not_audio atts=' . json_encode($dbg, JSON_UNESCAPED_UNICODE), $cfg);
            }
            return ['ok' => false, 'text' => '', 'had_audio' => false, 'message' => 'no_audio'];
        }
        if ($messageId === '') {
            return ['ok' => false, 'text' => '', 'had_audio' => true, 'message' => 'message_id manquant'];
        }

        $dl = self::downloadAttachment($messageId, (string) $audio['id'], $cfg, $accountId, $chatId);
        if (empty($dl['ok']) || empty($dl['path'])) {
            self::log(
                'audio_dl_fail att=' . substr((string) $audio['id'], 0, 40)
                . ' err=' . (string) ($dl['error'] ?? '')
                . ' status=' . (int) ($dl['status'] ?? 0),
                $cfg
            );
            return ['ok' => false, 'text' => '', 'had_audio' => true, 'message' => (string) ($dl['error'] ?? 'download')];
        }
        require_once __DIR__ . '/PfChatTranscribe.php';
        $stt = PfChatTranscribe::transcribeFile((string) $dl['path'], 'fr', $cfg);
        @unlink((string) $dl['path']);
        if (empty($stt['ok']) || trim((string) ($stt['text'] ?? '')) === '') {
            self::log('audio_stt_fail ' . substr((string) ($stt['message'] ?? ''), 0, 180), $cfg);
            return [
                'ok' => false,
                'text' => '',
                'had_audio' => true,
                'message' => (string) ($stt['message'] ?? 'stt_failed'),
            ];
        }
        return ['ok' => true, 'text' => trim((string) $stt['text']), 'had_audio' => true];
    }

    /**
     * Décrit une image inbound via OpenAI Vision (gpt-4o-mini).
     *
     * @param array<string,mixed> $payload
     * @return array{ok:bool,text:string,had_image:bool,message?:string}
     */
    public static function describeInboundImage(array $payload, $cfg = null): array
    {
        $messageId = trim((string) (
            $payload['message_id']
            ?? (is_array($payload['message'] ?? null) ? ($payload['message']['id'] ?? '') : '')
            ?? ''
        ));
        $accountId = trim((string) ($payload['account_id'] ?? ''));
        $chatId = trim((string) ($payload['chat_id'] ?? ''));

        $atts = self::extractAttachments($payload);
        if ($atts === [] && $messageId !== '') {
            $full = self::fetchMessage($messageId, $cfg);
            if (is_array($full)) {
                $atts = self::extractAttachments($full);
                if ($atts === [] && !empty($full['attachments'])) {
                    $atts = self::extractAttachments(['attachments' => $full['attachments']]);
                }
            }
        }

        $image = null;
        foreach ($atts as $att) {
            $mime = strtolower((string) ($att['mimetype'] ?? ''));
            $type = strtolower((string) ($att['type'] ?? ''));
            $name = strtolower((string) ($att['filename'] ?? ''));
            $isImg = (strpos($mime, 'image/') === 0)
                || in_array($type, ['img', 'image', 'sticker', 'photo', 'picture'], true)
                || ($name !== '' && preg_match('/\.(jpe?g|png|gif|webp|bmp)(\?|$)/i', $name));
            if ($isImg) {
                $image = $att;
                break;
            }
        }
        if ($image === null) {
            return ['ok' => false, 'text' => '', 'had_image' => false, 'message' => 'no_image'];
        }
        if ($messageId === '') {
            return ['ok' => false, 'text' => '', 'had_image' => true, 'message' => 'message_id manquant'];
        }

        $dl = self::downloadAttachment($messageId, (string) $image['id'], $cfg, $accountId, $chatId);
        if (empty($dl['ok']) || empty($dl['path'])) {
            return [
                'ok' => false,
                'text' => '',
                'had_image' => true,
                'message' => (string) ($dl['error'] ?? 'download'),
            ];
        }
        $path = (string) $dl['path'];
        $bin = @file_get_contents($path);
        if ($bin === false || $bin === '') {
            @unlink($path);
            return ['ok' => false, 'text' => '', 'had_image' => true, 'message' => 'read_failed'];
        }

        $mime = trim((string) ($dl['content_type'] ?? ''));
        if ($mime === '' || strpos($mime, 'image/') !== 0) {
            $mime = strtolower((string) ($image['mimetype'] ?? ''));
        }
        if ($mime === '' || strpos($mime, 'image/') !== 0) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $map = [
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'bmp' => 'image/bmp',
            ];
            $mime = $map[$ext] ?? 'image/jpeg';
        }

        $apiKey = '';
        $org = '';
        require_once __DIR__ . '/PfOpenAi.php';
        if (class_exists('PfOpenAi', false)) {
            $cred = method_exists('PfOpenAi', 'runtimeCredentials')
                ? PfOpenAi::runtimeCredentials($cfg)
                : PfOpenAi::load($cfg);
            $apiKey = trim((string) ($cred['api_key'] ?? ''));
            $org = trim((string) ($cred['org_id'] ?? ''));
        }
        if ($apiKey === '') {
            @unlink($path);
            return ['ok' => false, 'text' => '', 'had_image' => true, 'message' => 'openai_key_missing'];
        }

        $b64 = base64_encode($bin);
        $dataUrl = 'data:' . $mime . ';base64,' . $b64;
        $payloadJson = json_encode([
            'model' => 'gpt-4o-mini',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => 'Décris brièvement cette image en français (1 à 3 phrases), de façon utile pour un assistant clientèle. Ne mentionne pas que tu es une IA.',
                        ],
                        [
                            'type' => 'image_url',
                            'image_url' => ['url' => $dataUrl],
                        ],
                    ],
                ],
            ],
            'max_tokens' => 300,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        $hdrs = [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ];
        if ($org !== '') {
            $hdrs[] = 'OpenAI-Organization: ' . $org;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_POSTFIELDS => $payloadJson,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
        ]);
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        @unlink($path);

        if ($code < 200 || $code >= 300) {
            return [
                'ok' => false,
                'text' => '',
                'had_image' => true,
                'message' => $cerr !== '' ? $cerr : ('vision_http_' . $code),
            ];
        }
        $body = json_decode($raw, true);
        $desc = '';
        if (is_array($body)) {
            $desc = trim((string) ($body['choices'][0]['message']['content'] ?? ''));
        }
        if ($desc === '') {
            return ['ok' => false, 'text' => '', 'had_image' => true, 'message' => 'empty_description'];
        }
        return ['ok' => true, 'text' => $desc, 'had_image' => true];
    }

    /**
     * Lit images / PDF / Word / vidéos inbound (hors notes vocales déjà transcrites).
     */
    public static function analyzeInboundAttachments(array $payload, $cfg = null): string
    {
        $messageId = trim((string) (
            $payload['message_id']
            ?? (is_array($payload['message'] ?? null) ? ($payload['message']['id'] ?? '') : '')
            ?? ''
        ));
        $accountId = trim((string) ($payload['account_id'] ?? ''));
        $chatId = trim((string) ($payload['chat_id'] ?? ''));
        $atts = self::extractAttachments($payload);
        if ($atts === [] && $messageId !== '') {
            $full = self::fetchMessage($messageId, $cfg);
            if (is_array($full)) {
                $atts = self::extractAttachments($full);
            }
        }
        if ($atts === [] || $messageId === '') {
            return '';
        }
        if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
        }
        if (!class_exists('PfAgentAi', false) || !method_exists('PfAgentAi', 'analyzeInboundFile')) {
            return '';
        }
        $notes = array();
        foreach ($atts as $att) {
            if (!is_array($att) || self::isAudioAttachment($att)) {
                continue;
            }
            $attId = trim((string) ($att['id'] ?? ''));
            if ($attId === '') {
                continue;
            }
            $dl = self::downloadAttachment($messageId, $attId, $cfg, $accountId, $chatId);
            if (empty($dl['ok']) || empty($dl['path']) || !is_file((string) $dl['path'])) {
                continue;
            }
            $path = (string) $dl['path'];
            $mime = (string) ($dl['content_type'] ?? ($att['mimetype'] ?? ''));
            $name = (string) ($att['filename'] ?? basename($path));
            try {
                $read = PfAgentAi::analyzeInboundFile($path, $mime, $name, $cfg, '');
                if (!empty($read['ok']) && trim((string) ($read['text'] ?? '')) !== '') {
                    $notes[] = trim((string) $read['text']);
                }
            } catch (Throwable $eRead) {
                self::log('file_read_fail ' . $eRead->getMessage(), $cfg);
            }
            @unlink($path);
        }
        return $notes !== [] ? implode("\n\n", $notes) : '';
    }

    /**
     * Détails d’offre / service → narrer aussi en audio.
     */
    public static function shouldNarrateDetails(string $userText, string $reply): bool
    {
        $u = mb_strtolower($userText, 'UTF-8');
        $r = mb_strtolower($reply, 'UTF-8');
        if ($r === '') {
            return false;
        }
        $ask = (bool) preg_match(
            '/\b(offre|offres|promo|service|services|tarif|tarifs|prix|d[eé]tail|d[eé]tails|'
            . 'passeport|visa|immigration|bourse|rendez[- ]?vous|condition|conditions|'
            . 'comment\s+(ça|ca)\s+marche|explique|expliqu|présente|presente)\b/u',
            $u
        );
        $hasDetail = (bool) preg_match(
            '/\b(offre|tarif|tarifs|prix|fcfa|usd|eur|\$|€|service|passeport|visa|'
            . 'condition|conditions|durée|duree|délai|delai|étape|etape|inclus|'
            . 'cp-\d{3}-\d{3}|formule|basic|standard|premium)\b/u',
            $r
        );
        $long = mb_strlen(trim($reply), 'UTF-8') >= 180;
        return ($ask && $hasDetail) || ($hasDetail && $long) || ($ask && $long);
    }

    /** Deux paragraphes (ou plus) dans la réponse → note vocale WhatsApp obligatoire. */
    public static function replyHasTwoParagraphs(string $reply): bool
    {
        $t = trim($reply);
        if ($t === '') {
            return false;
        }
        $parts = preg_split('/\n\s*\n/u', $t) ?: [];
        $n = 0;
        foreach ($parts as $p) {
            if (trim((string) $p) !== '') {
                $n++;
            }
        }
        return $n >= 2;
    }

    /**
     * @return array{text:string,voice:bool,call_link:bool}
     */
    public static function parseWaMeta(string $reply): array
    {
        $voice = false;
        $call = false;
        $text = $reply;
        if (preg_match('/\[\[WA:(\{.*?\})\]\]\s*$/su', $reply, $m)) {
            $decoded = json_decode($m[1], true);
            $text = trim(preg_replace('/\[\[WA:\{.*?\}\]\]\s*$/su', '', $reply) ?? $reply);
            if (is_array($decoded)) {
                $voice = !empty($decoded['voice']) || !empty($decoded['audio']) || !empty($decoded['voice_note']);
                $call = !empty($decoded['call_link']) || !empty($decoded['call']) || !empty($decoded['assistance_call']);
            }
        }
        /* Aussi via [[UI:...]] channel_call */
        if (preg_match('/\[\[UI:(\{.*?\})\]\]/su', $reply, $um)) {
            $ui = json_decode($um[1], true);
            if (is_array($ui) && !empty($ui['buttons']) && is_array($ui['buttons'])) {
                foreach ($ui['buttons'] as $b) {
                    if (!is_array($b)) {
                        continue;
                    }
                    $act = strtolower(trim((string) ($b['action'] ?? '')));
                    if ($act === 'channel_call') {
                        $call = true;
                    }
                }
            }
        }
        return ['text' => $text, 'voice' => $voice, 'call_link' => $call];
    }

    public static function wantsWebCall(string $text): bool
    {
        $t = mb_strtolower(trim($text), 'UTF-8');
        if ($t === '') {
            return false;
        }
        $needles = [
            'appeler keyna', 'appelle keyna', 'appel keyna', 'parler a keyna', 'parler à keyna',
            'appel vocal', 'appel web', 'assistance-call', 'assistance call',
            'je veux appeler', 'je veux parler', 'peux-tu m\'appeler', 'peux tu m appeler',
            'passe un appel', 'fais un appel', 'appel telephonique', 'appel téléphonique',
            'call keyna', 'voice call', 'phone call', 'ligação', 'chamada',
        ];
        foreach ($needles as $n) {
            if (mb_strpos($t, $n, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        if (preg_match('/\b(appelle[- ]?moi|appelez[- ]?moi|call me|me ligue)\b/u', $t)) {
            return true;
        }
        return false;
    }

    public static function wantsVoiceReply(string $text): bool
    {
        $t = mb_strtolower(trim($text), 'UTF-8');
        if ($t === '') {
            return false;
        }
        $needles = [
            'message vocal', 'note vocale', 'envoie un audio', 'envoie un vocal',
            'envoies un audio', 'envoi audio', 'réponds en vocal', 'reponds en vocal',
            'en audio', 'voice note', 'send voice', 'áudio', 'nota de voz',
        ];
        foreach ($needles as $n) {
            if (mb_strpos($t, $n, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    }

    public static function ensureCallLink(string $text): string
    {
        $link = self::callLinkUrl();
        if (stripos($text, 'assistance-call') !== false || stripos($text, $link) !== false) {
            return trim($text);
        }
        $text = trim($text);
        if ($text === '') {
            return "Pour parler avec moi en direct :\n" . $link;
        }
        return $text . "\n\nPour parler avec moi en direct (appel web) :\n" . $link;
    }

    /**
     * Synthèse vocale OpenAI (même voix Keyna que l’appel web) → fichier mp3.
     *
     * @return array{ok:bool,path?:string,error?:string}
     */
    /**
     * @param string $format mp3|opus|aac|flac|wav — opus = note vocale WhatsApp Cloud (auto-téléchargement)
     * @return array{ok:bool,path?:string,error?:string,format?:string,mime?:string}
     */
    public static function synthesizeSpeech(string $text, $cfg = null, string $agentId = 'pub', string $format = 'mp3'): array
    {
        require_once __DIR__ . '/PfAgentAi.php';
        $spoken = PfAgentAi::stripEmojisForVoice(PfAgentAi::stripMarkdownForVoice($text));
        $spoken = preg_replace('/https?:\/\/\S+/u', '', $spoken) ?? $spoken;
        $spoken = trim(preg_replace('/\s{2,}/u', ' ', $spoken) ?? $spoken);
        if ($spoken === '') {
            return ['ok' => false, 'error' => 'texte_vide'];
        }
        if (function_exists('mb_substr')) {
            $spoken = mb_substr($spoken, 0, 2200, 'UTF-8');
        } else {
            $spoken = substr($spoken, 0, 2200);
        }

        $apiKey = '';
        $org = '';
        require_once __DIR__ . '/PfOpenAi.php';
        if (class_exists('PfOpenAi', false)) {
            $cred = method_exists('PfOpenAi', 'runtimeCredentials')
                ? PfOpenAi::runtimeCredentials($cfg)
                : PfOpenAi::load($cfg);
            $apiKey = trim((string) ($cred['api_key'] ?? ''));
            $org = trim((string) ($cred['org_id'] ?? ''));
        }
        if ($apiKey === '') {
            return ['ok' => false, 'error' => 'openai_key_missing'];
        }

        $tts = PfAgentAi::ttsRuntime($cfg, $agentId);
        $voice = (string) ($tts['voice'] ?? 'nova');
        $classic = ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'];
        if (!in_array($voice, $classic, true)) {
            $voice = 'nova';
        }
        $model = (string) ($tts['model'] ?? 'tts-1');
        if (!in_array($model, ['tts-1', 'tts-1-hd'], true)) {
            $model = 'tts-1';
        }

        $format = strtolower(trim($format));
        if (!in_array($format, ['mp3', 'opus', 'aac', 'flac', 'wav', 'pcm'], true)) {
            $format = 'mp3';
        }
        $extMap = [
            'mp3' => 'mp3',
            'opus' => 'ogg',
            'aac' => 'aac',
            'flac' => 'flac',
            'wav' => 'wav',
            'pcm' => 'pcm',
        ];
        $mimeMap = [
            'mp3' => 'audio/mpeg',
            'opus' => 'audio/ogg',
            'aac' => 'audio/aac',
            'flac' => 'audio/flac',
            'wav' => 'audio/wav',
            'pcm' => 'audio/pcm',
        ];
        $ext = $extMap[$format] ?? 'mp3';
        $mime = $mimeMap[$format] ?? 'audio/mpeg';

        $payload = json_encode([
            'model' => $model,
            'voice' => $voice,
            'input' => $spoken,
            'response_format' => $format,
        ], JSON_UNESCAPED_UNICODE);
        $ch = curl_init('https://api.openai.com/v1/audio/speech');
        $hdrs = [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ];
        if ($org !== '') {
            $hdrs[] = 'OpenAI-Organization: ' . $org;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 45,
        ]);
        $bin = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($code < 200 || $code >= 300 || strlen($bin) < 64) {
            return ['ok' => false, 'error' => $cerr !== '' ? $cerr : ('tts_http_' . $code)];
        }
        $dest = self::audioTmpDir($cfg) . '/out_' . substr(hash('sha256', $spoken . microtime(true) . $format), 0, 20) . '.' . $ext;
        if (@file_put_contents($dest, $bin) === false) {
            return ['ok' => false, 'error' => 'tts_write_failed'];
        }
        return ['ok' => true, 'path' => $dest, 'format' => $format, 'mime' => $mime];
    }

    /**
     * Envoie une note vocale WhatsApp (Unipile v1 multipart + voice_message).
     *
     * @return array{ok:bool,status:int,body:array|null,raw:string,error?:string}
     */
    public static function sendVoiceNote(string $chatId, string $filePath, string $accountId = '', $cfg = null): array
    {
        $chatId = trim($chatId);
        if ($chatId === '' || $filePath === '' || !is_file($filePath)) {
            return ['ok' => false, 'status' => 0, 'body' => null, 'raw' => '', 'error' => 'fichier audio manquant'];
        }
        if (!class_exists('CURLFile')) {
            return ['ok' => false, 'status' => 0, 'body' => null, 'raw' => '', 'error' => 'CURLFile requis'];
        }
        $mime = 'audio/mpeg';
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($ext === 'ogg' || $ext === 'opus') {
            $mime = 'audio/ogg';
        } elseif ($ext === 'm4a' || $ext === 'mp4') {
            $mime = 'audio/mp4';
        } elseif ($ext === 'wav') {
            $mime = 'audio/wav';
        }
        $form = [
            'text' => '',
            'voice_message' => 'true',
            'attachments' => new CURLFile($filePath, $mime, 'voice.' . ($ext !== '' ? $ext : 'mp3')),
        ];
        $accountId = trim($accountId);
        if ($accountId !== '') {
            $form['account_id'] = $accountId;
        }
        $res = self::request('POST', 'chats/' . rawurlencode($chatId) . '/messages', [
            'multipart' => $form,
            'timeout' => 90,
        ], $cfg);
        /* Fallback : flag voice_note (docs Unipile) */
        if (empty($res['ok'])) {
            unset($form['voice_message']);
            $form['voice_note'] = 'true';
            $form['attachments'] = new CURLFile($filePath, $mime, 'voice.' . ($ext !== '' ? $ext : 'mp3'));
            $res = self::request('POST', 'chats/' . rawurlencode($chatId) . '/messages', [
                'multipart' => $form,
                'timeout' => 90,
            ], $cfg);
        }
        /* Dernier recours : fichier audio sans flag */
        if (empty($res['ok'])) {
            unset($form['voice_note'], $form['voice_message']);
            $form['attachments'] = new CURLFile($filePath, $mime, 'voice.' . ($ext !== '' ? $ext : 'mp3'));
            $res = self::request('POST', 'chats/' . rawurlencode($chatId) . '/messages', [
                'multipart' => $form,
                'timeout' => 90,
            ], $cfg);
        }
        return $res;
    }

    /**
     * Envoi pièce jointe / média Unipile (multipart text + attachments).
     *
     * @param array{text?:string,voice_note?:bool,no_wa_fallback?:bool,provider?:string,require_account?:bool,account_id?:string} $opts
     * @return array{ok:bool,status:int,body:mixed,raw:string,error?:string|null}
     */
    public static function sendChatAttachment(string $chatId, string $filePath, string $accountId = '', $cfg = null, array $opts = []): array
    {
        $chatId = trim($chatId);
        if ($chatId === '' || $filePath === '' || !is_file($filePath)) {
            return ['ok' => false, 'status' => 0, 'body' => null, 'raw' => '', 'error' => 'fichier manquant'];
        }
        if (!class_exists('CURLFile')) {
            return ['ok' => false, 'status' => 0, 'body' => null, 'raw' => '', 'error' => 'CURLFile requis'];
        }
        $text = trim((string) ($opts['text'] ?? ''));
        $accountId = trim($accountId !== '' ? $accountId : (string) ($opts['account_id'] ?? ''));
        if ($accountId === '' && !empty($opts['provider'])) {
            $accountId = self::accountIdForType((string) $opts['provider'], $cfg);
        }
        if ($accountId === '' && empty($opts['no_wa_fallback'])) {
            $accountId = self::whatsappAccountId($cfg);
        }
        if ($accountId === '' && !empty($opts['require_account'])) {
            return [
                'ok' => false,
                'status' => 0,
                'body' => null,
                'raw' => '',
                'error' => 'account_id manquant pour l’envoi (provider / compte Unipile introuvable)',
            ];
        }
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mime = 'application/octet-stream';
        $finfo = function_exists('mime_content_type') ? @mime_content_type($filePath) : false;
        if (is_string($finfo) && $finfo !== '') {
            $mime = $finfo;
        } elseif (in_array($ext, ['jpg', 'jpeg'], true)) {
            $mime = 'image/jpeg';
        } elseif ($ext === 'png') {
            $mime = 'image/png';
        } elseif ($ext === 'gif') {
            $mime = 'image/gif';
        } elseif ($ext === 'webp') {
            $mime = 'image/webp';
        } elseif ($ext === 'pdf') {
            $mime = 'application/pdf';
        } elseif ($ext === 'mp3') {
            $mime = 'audio/mpeg';
        } elseif ($ext === 'ogg' || $ext === 'opus') {
            $mime = 'audio/ogg';
        } elseif ($ext === 'm4a' || $ext === 'mp4') {
            $mime = 'audio/mp4';
        } elseif ($ext === 'wav') {
            $mime = 'audio/wav';
        } elseif ($ext === 'webm') {
            $mime = 'audio/webm';
        }
        $baseName = basename($filePath);
        if ($baseName === '' || $baseName === '.' || $baseName === '..') {
            $baseName = 'file' . ($ext !== '' ? '.' . $ext : '');
        }
        $form = [
            'text' => $text,
            'attachments' => new CURLFile($filePath, $mime, $baseName),
        ];
        if (!empty($opts['voice_note'])) {
            $form['voice_note'] = 'true';
            $form['voice_message'] = 'true';
        }
        if ($accountId !== '') {
            $form['account_id'] = $accountId;
        }
        $chatPath = (strpos($chatId, '%') !== false) ? $chatId : rawurlencode($chatId);
        $res = self::request('POST', 'chats/' . $chatPath . '/messages', [
            'multipart' => $form,
            'timeout' => 90,
        ], $cfg);
        if (empty($res['ok']) && (int) ($res['status'] ?? 0) === 422 && $accountId !== '') {
            unset($form['account_id']);
            $form['attachments'] = new CURLFile($filePath, $mime, $baseName);
            $res = self::request('POST', 'chats/' . $chatPath . '/messages', [
                'multipart' => $form,
                'timeout' => 90,
            ], $cfg);
        }
        return $res;
    }

    /**
     * Webhook appel WhatsApp : Unipile ne permet PAS de décrocher via API.
     * Notifie l’agent pour qu’il réponde sur le téléphone WhatsApp lié.
     *
     * @param array<string,mixed> $payload
     * @return array{handled:bool,kind?:string,chat_id?:string}
     */
    public static function handleCallWebhook(array $payload, $cfg = null): array
    {
        $event = strtolower(trim((string) ($payload['event'] ?? '')));
        $evCode = $payload['event_type'] ?? $payload['message_type'] ?? $payload['type'] ?? null;
        $evNum = is_numeric($evCode) ? (int) $evCode : -1;
        $text = trim((string) ($payload['message'] ?? ''));
        if ($text === '' && is_array($payload['message'] ?? null)) {
            $text = trim((string) ($payload['message']['text'] ?? $payload['message']['body'] ?? ''));
        }

        $isCall = false;
        $kind = 'incoming';
        if (preg_match('/call\.(received|incoming|missed|ended|accepted)|message\.call/i', $event)) {
            $isCall = true;
            if (stripos($event, 'miss') !== false) {
                $kind = 'missed';
            } elseif (stripos($event, 'end') !== false) {
                $kind = 'ended';
            }
        }
        if (in_array($evNum, [8, 9, 10, 11, 12, 13], true)) {
            $isCall = true;
            if (in_array($evNum, [8, 9], true)) {
                $kind = 'missed';
            } elseif ($evNum === 10) {
                $kind = 'incoming';
            } elseif ($evNum === 11) {
                $kind = 'outgoing';
            } else {
                $kind = 'ended';
            }
        }
        if (!$isCall && preg_match('/appel\s+manqu|missed\s+(voice|video)\s+call|appel\s+(vocal|vidéo|video)|incoming\s+call/i', $text)) {
            $isCall = true;
            $kind = (stripos($text, 'manqu') !== false || stripos($text, 'missed') !== false) ? 'missed' : 'incoming';
        }
        if (!$isCall) {
            return ['handled' => false];
        }

        $chatId = trim((string) ($payload['chat_id'] ?? ''));
        $sender = is_array($payload['sender'] ?? null) ? $payload['sender'] : [];
        $providerId = trim((string) ($sender['attendee_provider_id'] ?? ''));
        $phone = self::phoneFromProviderId($providerId);
        if ($phone === '' && $providerId !== '') {
            $phone = self::resolveRealPhone($providerId, trim((string) ($payload['account_id'] ?? '')), $cfg);
        }
        $name = trim((string) ($sender['attendee_name'] ?? ''));
        $resolved = self::resolveContactLabel($phone, $name, $cfg);
        $label = $resolved['name'] !== '' ? $resolved['name'] : ($phone !== '' ? $phone : 'Client WhatsApp');
        $phoneDisp = $resolved['phone'] !== '' ? $resolved['phone'] : $phone;

        $titles = [
            'incoming' => 'Appel WhatsApp entrant',
            'missed' => 'Appel WhatsApp manqué',
            'outgoing' => 'Appel WhatsApp sortant',
            'ended' => 'Appel WhatsApp terminé',
        ];
        $title = $titles[$kind] ?? 'Appel WhatsApp';
        $body = $label . ($phoneDisp !== '' ? ' · ' . $phoneDisp : '');
        if ($kind === 'incoming') {
            $body .= ' — Décrochez sur le téléphone WhatsApp Business lié à Unipile (impossible dans le navigateur).';
        } elseif ($kind === 'missed') {
            $body .= ' — Appelez depuis le téléphone WhatsApp lié (Unipile ne gère pas le décrochage web).';
        }

        $pendingPath = self::generatedDir($cfg) . '/unipile-pending-call.json';
        if ($kind === 'incoming' || $kind === 'missed') {
            $pending = [
                'at' => date('c'),
                'kind' => $kind,
                'chat_id' => $chatId,
                'phone' => $phoneDisp,
                'name' => $label,
                'expires' => time() + ($kind === 'incoming' ? 90 : 45),
            ];
            @file_put_contents($pendingPath, json_encode($pending, JSON_UNESCAPED_UNICODE), LOCK_EX);
        } else {
            /* Fin d’appel : retirer la bannière « décrochez » */
            @unlink($pendingPath);
        }

        if ($kind === 'incoming' || $kind === 'missed') {
            if (is_file(__DIR__ . '/PfAdminPush.php')) {
                require_once __DIR__ . '/PfAdminPush.php';
                $push = [
                    'title' => $title,
                    'body' => $body,
                    'kind' => 'whatsapp_call',
                    'tag' => 'pf-wa-call-' . substr(md5($chatId . $kind . date('YmdHi')), 0, 12),
                    'url' => '/admin.php?pf_view=whatsapp' . ($chatId !== '' ? '&wa_chat=' . rawurlencode($chatId) : ''),
                    'action' => 'ouvrir_whatsapp',
                    'ref' => $chatId,
                    'type' => 'whatsapp_call',
                ];
                PfAdminPush::setPendingForOthers('', $push, $cfg);
                PfAdminPush::notify($push, '', [], $cfg);
            }
            if ($kind === 'missed' && is_file(__DIR__ . '/PfAdminNotif.php')) {
                require_once __DIR__ . '/PfAdminNotif.php';
                PfAdminNotif::push([
                    'id' => 'wa-call-miss:' . ($phoneDisp !== '' ? self::phoneKey($phoneDisp) : $chatId) . ':' . date('YmdHi'),
                    'type' => 'whatsapp_call',
                    'title' => $title,
                    'body' => $body,
                    'action' => 'ouvrir_whatsapp',
                    'ref' => $chatId,
                    'unread' => true,
                ]);
            }
            if ($kind === 'missed' && $chatId !== '' && is_file(__DIR__ . '/PfKeynaHandoff.php')) {
                require_once __DIR__ . '/PfKeynaHandoff.php';
                if (class_exists('PfKeynaHandoff', false)) {
                    $seedMiss = substr(hash('sha256', $chatId . '|missed|' . date('Y-m-d-H')), 0, 10);
                    $missReply = PfKeynaHandoff::buildMissedCallClientReply($label, $seedMiss, $cfg);
                    $accountIdCall = trim((string) ($payload['account_id'] ?? ''));
                    if ($accountIdCall === '') {
                        $accountIdCall = self::whatsappAccountId($cfg);
                    }
                    PfKeynaHandoff::setAwaitingClientMessage($chatId, [
                        'phone' => $phoneDisp,
                        'name' => $label,
                        'reason' => 'missed_call',
                    ], $cfg);
                    self::markRecentOutbound($chatId, $missReply, $cfg);
                    $sentMiss = self::sendChatMessage($chatId, $missReply, $accountIdCall, $cfg);
                    self::log(
                        'missed_call_keyna chat=' . $chatId
                        . ' ok=' . (!empty($sentMiss['ok']) ? '1' : '0'),
                        $cfg
                    );
                }
            }
        }
        return ['handled' => true, 'kind' => $kind, 'chat_id' => $chatId];
    }

    public static function pendingCall($cfg = null): ?array
    {
        $path = self::generatedDir($cfg) . '/unipile-pending-call.json';
        if (!is_file($path)) {
            return null;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw) || empty($raw['expires']) || (int) $raw['expires'] < time()) {
            @unlink($path);
            return null;
        }
        return $raw;
    }

    /**
     * Traite un payload webhook Unipile (message_received) → agent IA → réponse Unipile.
     * Ne fait rien si le message vient de notre compte (anti-boucle / pas de proactif).
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    /**
     * Texte brut d’un webhook Unipile (WhatsApp / Messenger / IG / TG).
     */
    public static function extractInboundPlainText(array $payload): string
    {
        $parts = [];
        $push = static function ($v) use (&$parts): void {
            $v = trim((string) $v);
            if ($v !== '') {
                $parts[] = $v;
            }
        };

        if (is_string($payload['message'] ?? null)) {
            $push($payload['message']);
        } elseif (is_array($payload['message'] ?? null)) {
            $msg = $payload['message'];
            foreach (['text', 'body', 'message', 'caption', 'content', 'title', 'subject'] as $k) {
                if (isset($msg[$k]) && is_scalar($msg[$k])) {
                    $push($msg[$k]);
                }
            }
            if (!empty($msg['quoted_text']) && is_scalar($msg['quoted_text'])) {
                $push($msg['quoted_text']);
            }
            if (is_array($msg['quoted_message'] ?? null)) {
                $qm = $msg['quoted_message'];
                foreach (['text', 'body', 'message', 'caption'] as $k) {
                    if (isset($qm[$k]) && is_scalar($qm[$k])) {
                        $push($qm[$k]);
                    }
                }
            }
        }

        foreach (['text', 'body', 'caption', 'subject'] as $k) {
            if (isset($payload[$k]) && is_scalar($payload[$k])) {
                $push($payload[$k]);
            }
        }

        /* Dédupliquer en gardant l’ordre */
        $out = [];
        $seen = [];
        foreach ($parts as $p) {
            $key = mb_strtolower($p, 'UTF-8');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $p;
        }
        return trim(implode("\n", $out));
    }

    /**
     * Collecte récursive des URL dans le payload Unipile (boutons, partages, attachments, hyperlinks…).
     *
     * @return list<string>
     */
    public static function harvestUrlsFromPayload(array $payload, int $depth = 0): array
    {
        if ($depth > 8) {
            return [];
        }
        $found = [];
        $urlKeys = [
            'url', 'link', 'href', 'permalink', 'original_url', 'originalurl',
            'target_url', 'targeturl', 'button_url', 'buttonurl', 'cta_url',
            'share_url', 'shareurl', 'web_url', 'weburl', 'uri',
            'source_url', 'sourceurl', 'click_url', 'ad_url', 'display_url',
            'canonical_url', 'expanded_url', 'unshortened_url',
        ];
        /* Ne pas traiter comme URL « utile » : miniatures CDN / att:// (bruit) */
        $ignoreAsUrlKey = [
            'thumbnailurl', 'thumbnail_url', 'mediaurl', 'media_url',
            'image_url', 'imageurl', 'src', 'picture', 'avatar',
        ];
        foreach ($payload as $key => $val) {
            $k = strtolower((string) $key);
            $kNorm = str_replace(['-', ' '], '_', $k);

            /* Unipile Get Message : hyperlinks: [{ url: "https://…" }] */
            if (($kNorm === 'hyperlinks' || $kNorm === 'hyper_links' || $kNorm === 'links') && is_array($val)) {
                foreach ($val as $item) {
                    if (is_string($item) && preg_match('#^https?://#i', $item)) {
                        $found[] = rtrim($item, ".,;:!?)]'\"…");
                        continue;
                    }
                    if (!is_array($item)) {
                        continue;
                    }
                    foreach (['url', 'href', 'link', 'expanded_url', 'original_url'] as $hk) {
                        $hu = trim((string) ($item[$hk] ?? ''));
                        if ($hu !== '' && preg_match('#^https?://#i', $hu)) {
                            $found[] = rtrim($hu, ".,;:!?)]'\"…");
                        }
                    }
                }
                continue;
            }

            if (is_string($val) || is_numeric($val)) {
                $s = trim((string) $val);
                if ($s === '') {
                    continue;
                }
                /* att:// et CDN : ignorer sauf si clé source_url explicite */
                if (self::isJunkMediaUrl($s) && !in_array($kNorm, ['source_url', 'sourceurl', 'click_url', 'ad_url', 'permalink', 'original_url'], true)) {
                    continue;
                }
                if (in_array($kNorm, $ignoreAsUrlKey, true) && self::isJunkMediaUrl($s)) {
                    continue;
                }
                if (in_array($k, $urlKeys, true) || in_array($kNorm, $urlKeys, true)
                    || preg_match('#^https?://#i', $s)
                    || preg_match('#^(?:www\.|fb\.me/|m\.me/|bit\.ly/|l\.facebook\.com/|lm\.facebook\.com/)#i', $s)
                ) {
                    if (!preg_match('#^https?://#i', $s)
                        && preg_match('#^(?:www\.|fb\.me/|m\.me/|bit\.ly/|l\.facebook\.com/|lm\.facebook\.com/)#i', $s)
                    ) {
                        $s = 'https://' . $s;
                    }
                    if (preg_match('#^https?://#i', $s) && !self::isJunkMediaUrl($s)) {
                        $found[] = rtrim($s, ".,;:!?)]'\"…");
                    }
                } else {
                    require_once __DIR__ . '/PfAgentAi.php';
                    foreach (PfAgentAi::extractUrlsFromText($s) as $u) {
                        if (!self::isJunkMediaUrl($u)) {
                            $found[] = $u;
                        }
                    }
                }
                continue;
            }
            if (is_array($val)) {
                foreach (self::harvestUrlsFromPayload($val, $depth + 1) as $u) {
                    $found[] = $u;
                }
            }
        }
        return array_values(array_unique(array_filter($found)));
    }

    /** Miniatures FB / attachments Unipile — pas des liens d’offre. */
    public static function isJunkMediaUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return true;
        }
        if (stripos($url, 'att://') === 0) {
            return true;
        }
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        if ($host === '') {
            return false;
        }
        $junkHosts = [
            'fbcdn.net', 'scontent', 'lookaside.fbsbx.com', 'lookaside.facebook.com',
            'external.xx.fbcdn.net', 'static.xx.fbcdn.net', 'video.xx.fbcdn.net',
            'cdninstagram.com', 'fbcdn.com', 'akamaihd.net',
        ];
        foreach ($junkHosts as $jh) {
            if ($host === $jh || strpos($host, $jh) !== false || substr($host, -strlen('.' . $jh)) === ('.' . $jh)) {
                return true;
            }
        }
        /* Images pures sans page */
        $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?: ''));
        if (preg_match('/\.(?:jpe?g|png|gif|webp|mp4|mov)(?:$|\?)/i', $path)
            && (strpos($host, 'facebook') !== false || strpos($host, 'fbcdn') !== false || strpos($host, 'instagram') !== false)
        ) {
            return true;
        }
        return false;
    }

    /**
     * Métadonnées Click-to-WhatsApp / ExternalAdReply (Facebook → WhatsApp).
     *
     * @return array{urls:list<string>,headline:string,body:string,source_ids:list<string>}
     */
    public static function extractAdReferralContext(array $payload, int $depth = 0): array
    {
        $out = [
            'urls' => [],
            'headline' => '',
            'body' => '',
            'source_ids' => [],
            'image_url' => '',
            'thumbnail_url' => '',
            'video_url' => '',
            'media_description' => '',
        ];
        if ($depth > 8) {
            return $out;
        }
        $urlKeys = [
            'source_url', 'sourceurl', 'sourceUrl',
            'original_url', 'permalink', 'ad_url', 'click_url', 'cta_url',
            'url', 'link', 'href', 'display_url', 'canonical_url',
        ];
        $idKeys = [
            'source_id', 'sourceid', 'sourceId', 'ad_id', 'adid',
            'ctwa_clid', 'ctwaclíd', 'ctwaClid',
            'source_type', 'sourcetype',
        ];
        $titleKeys = ['headline', 'title', 'source_title', 'ad_title', 'name', 'source'];
        $bodyKeys = ['body', 'description', 'caption', 'source_body', 'ad_body', 'text', 'message'];

        foreach ($payload as $key => $val) {
            $k = strtolower((string) $key);
            $kNorm = str_replace(['-', ' '], '_', $k);

            if (is_string($val) || is_numeric($val)) {
                $s = trim((string) $val);
                if ($s === '') {
                    continue;
                }
                if (in_array($kNorm, $urlKeys, true) || in_array($k, $urlKeys, true)) {
                    if (!preg_match('#^https?://#i', $s) && preg_match('#^(?:www\.|facebook\.|fb\.|instagram\.)#i', $s)) {
                        $s = 'https://' . $s;
                    }
                    if (preg_match('#^https?://#i', $s) && !self::isJunkMediaUrl($s)) {
                        $out['urls'][] = rtrim($s, ".,;:!?)]'\"…");
                    }
                }
                if (in_array($kNorm, ['source_id', 'sourceid', 'ad_id', 'adid', 'ctwa_clid', 'ctwaclíd', 'ctwaclíd'], true)
                    || strpos($kNorm, 'ctwa') !== false
                ) {
                    if (strlen($s) >= 4 && !preg_match('#^https?://#i', $s)) {
                        $out['source_ids'][] = $s;
                    }
                }
                if (in_array($kNorm, $titleKeys, true) && $out['headline'] === '' && strlen($s) < 220) {
                    $out['headline'] = $s;
                }
                if (in_array($kNorm, $bodyKeys, true)
                    && strlen($s) > 8
                    && $out['body'] === ''
                    && strlen($s) < 2000
                ) {
                    $out['body'] = $s;
                }
                if (in_array($kNorm, ['image_url', 'imageurl', 'thumbnail_url', 'thumbnailurl', 'video_url', 'videourl'], true)
                    && preg_match('#^https?://#i', $s)
                ) {
                    if (strpos($kNorm, 'video') !== false && $out['video_url'] === '') {
                        $out['video_url'] = $s;
                    } elseif (strpos($kNorm, 'thumb') !== false && $out['thumbnail_url'] === '') {
                        $out['thumbnail_url'] = $s;
                    } elseif ($out['image_url'] === '') {
                        $out['image_url'] = $s;
                    }
                }
                continue;
            }

            if (!is_array($val)) {
                continue;
            }

            $sub = self::extractAdReferralContext($val, $depth + 1);
            $out['urls'] = array_merge($out['urls'], $sub['urls']);
            $out['source_ids'] = array_merge($out['source_ids'], $sub['source_ids']);
            if ($out['headline'] === '' && $sub['headline'] !== '') {
                $out['headline'] = $sub['headline'];
            }
            if ($out['body'] === '' && $sub['body'] !== '') {
                $out['body'] = $sub['body'];
            }
            if ($out['image_url'] === '' && ($sub['image_url'] ?? '') !== '') {
                $out['image_url'] = (string) $sub['image_url'];
            }
            if ($out['thumbnail_url'] === '' && ($sub['thumbnail_url'] ?? '') !== '') {
                $out['thumbnail_url'] = (string) $sub['thumbnail_url'];
            }
            if ($out['video_url'] === '' && ($sub['video_url'] ?? '') !== '') {
                $out['video_url'] = (string) $sub['video_url'];
            }
            if (($sub['media_description'] ?? '') !== '') {
                $out['media_description'] = trim($out['media_description'] . "\n" . $sub['media_description']);
            }
        }

        $out['urls'] = array_values(array_unique(array_filter($out['urls'])));
        $out['source_ids'] = array_values(array_unique(array_filter($out['source_ids'])));
        if ($out['media_description'] === '' && $out['body'] !== '') {
            $out['media_description'] = $out['body'];
        }
        return $out;
    }

    /**
     * Fusionne le webhook Unipile avec le message GET (hyperlinks / specifics / texte complet).
     *
     * @param array<string,mixed> $webhook
     * @param array<string,mixed>|null $full
     * @return array<string,mixed>
     */
    public static function mergeInboundMessagePayload(array $webhook, ?array $full): array
    {
        if (!is_array($full) || $full === []) {
            return $webhook;
        }
        $merged = $webhook;
        /* Texte : préférer le body API s’il est plus riche */
        $fullText = '';
        if (is_string($full['text'] ?? null)) {
            $fullText = trim((string) $full['text']);
        } elseif (is_string($full['body'] ?? null)) {
            $fullText = trim((string) $full['body']);
        } elseif (is_string($full['message'] ?? null)) {
            $fullText = trim((string) $full['message']);
        }
        $hookText = self::extractInboundPlainText($webhook);
        if ($fullText !== '' && (strlen($fullText) > strlen($hookText) || $hookText === '')) {
            if (is_string($merged['message'] ?? null) || !isset($merged['message'])) {
                $merged['message'] = $fullText;
            } elseif (is_array($merged['message'])) {
                $merged['message']['text'] = $fullText;
            }
            if (empty($merged['text'])) {
                $merged['text'] = $fullText;
            }
        }
        foreach (['hyperlinks', 'attachments', 'specifics', 'quoted', 'quoted_message', 'context', 'referral'] as $k) {
            if (!empty($full[$k]) && (empty($merged[$k]) || (is_array($full[$k]) && count((array) $full[$k]) > count((array) ($merged[$k] ?? []))))) {
                $merged[$k] = $full[$k];
            }
        }
        /* Certains champs sont sous message / data */
        foreach (['message', 'data', 'payload'] as $wrap) {
            if (!empty($full[$wrap]) && is_array($full[$wrap])) {
                $merged['_full_' . $wrap] = $full[$wrap];
                foreach (['hyperlinks', 'attachments', 'specifics', 'referral', 'text', 'body'] as $sk) {
                    if (!empty($full[$wrap][$sk]) && empty($merged[$sk])) {
                        $merged[$sk] = $full[$wrap][$sk];
                    }
                }
            }
        }
        $merged['_hydrated_from_api'] = true;
        return $merged;
    }

    /**
     * Texte + URLs d’un message entrant (pub / bouton / partage / CTWA).
     *
     * @return array{text:string,urls:list<string>,raw_text:string,ad_ctx:array}
     */
    public static function extractInboundTextAndUrls(array $payload): array
    {
        require_once __DIR__ . '/PfAgentAi.php';
        $raw = self::extractInboundPlainText($payload);
        $adCtx = self::extractAdReferralContext($payload);
        $urls = PfAgentAi::extractUrlsFromText($raw);
        foreach (self::harvestUrlsFromPayload($payload) as $u) {
            $urls[] = $u;
        }
        foreach ($adCtx['urls'] as $u) {
            $urls[] = $u;
        }
        /* Déballer + résoudre les wrappers Facebook / Meta (clic pub → WhatsApp) */
        $expanded = [];
        foreach ($urls as $u) {
            if (self::isJunkMediaUrl((string) $u)) {
                continue;
            }
            foreach (PfAgentAi::expandUrlCandidates((string) $u) as $c) {
                if (!self::isJunkMediaUrl($c)) {
                    $expanded[] = $c;
                }
            }
            /* Liens internes paisiblefly.com dans le HTML du post Facebook boosté */
            foreach (PfAgentAi::extractInternalLinksFromMetaPage((string) $u) as $site) {
                $expanded[] = $site;
            }
        }
        $urls = array_values(array_unique(array_filter(array_map('trim', $expanded))));
        $adCtx['urls'] = array_values(array_filter($adCtx['urls'], static function ($u) {
            return !self::isJunkMediaUrl((string) $u);
        }));

        $text = $raw;
        $extraBits = [];
        if ($adCtx['headline'] !== '') {
            $extraBits[] = '[Pub Facebook] ' . $adCtx['headline'];
        }
        if ($adCtx['body'] !== '') {
            $extraBits[] = $adCtx['body'];
        }
        if ($urls !== []) {
            $missing = [];
            foreach ($urls as $u) {
                if ($text === '' || stripos($text, $u) === false) {
                    $missing[] = $u;
                }
            }
            if ($missing !== []) {
                $extraBits[] = "[Lien(s) détecté(s)]\n" . implode("\n", $missing);
            }
        }
        if ($extraBits !== []) {
            $text = trim(($text !== '' ? $text . "\n\n" : '') . implode("\n", $extraBits));
        }

        return [
            'raw_text' => $raw,
            'text' => $text,
            'urls' => $urls,
            'ad_ctx' => $adCtx,
        ];
    }

    /**
     * Même cerveau Keyna que Unipile WhatsApp (historique, identité, formulaires, handoff, anti-spam).
     * Utilisé par Unipile et par WhatsApp Cloud API (Meta).
     *
     * @return array{ok:bool,reply:string,ui:array,handoff:?array,farewell:bool,forwarded?:bool,error?:string}
     */
    public static function composeKeynaWhatsAppReply(
        string $chatId,
        string $phone,
        string $name,
        string $text,
        string $messageId = '',
        $cfg = null,
        array $opts = []
    ): array {
        $chatId = trim($chatId);
        $phone = preg_replace('/\D+/', '', $phone) ?: trim($phone);
        $name = trim($name);
        $text = trim($text);
        $messageId = trim($messageId);
        if ($chatId === '' || $text === '') {
            return ['ok' => false, 'reply' => '', 'ui' => [], 'handoff' => null, 'farewell' => false, 'error' => 'empty'];
        }

        /* Mode admin Taylor (KEY-1102) — avant le cerveau client. */
        if (is_file(__DIR__ . '/PfKeynaAdminChat.php')) {
            require_once __DIR__ . '/PfKeynaAdminChat.php';
            if (class_exists('PfKeynaAdminChat', false)) {
                try {
                    $adminPack = PfKeynaAdminChat::tryHandle($chatId, $phone, $name, $text, $cfg);
                    if (is_array($adminPack) && !empty($adminPack['admin'])) {
                        $adminReply = trim((string) ($adminPack['reply'] ?? ''));
                        if ($adminReply !== '') {
                            try {
                                self::appendHistory($chatId, 'user', $text, $cfg);
                                self::appendHistory($chatId, 'assistant', $adminReply, $cfg);
                                self::markRecentOutbound($chatId, $adminReply, $cfg);
                            } catch (Throwable $eHist) {
                            }
                            return [
                                'ok' => true,
                                'reply' => $adminReply,
                                'ui' => [],
                                'handoff' => null,
                                'farewell' => false,
                                'admin' => true,
                            ];
                        }
                    }
                } catch (Throwable $eAdmin) {
                    self::log('keyna_admin_fail chat=' . $chatId . ' ' . $eAdmin->getMessage(), $cfg);
                }
            }
        }

        $c = self::loadConfig($cfg);
        $agentId = trim((string) ($c['agent_id'] ?? 'pub')) ?: 'pub';
        $askedChannel = strtolower(trim((string) ($opts['channel'] ?? '')));
        $aiChannel = ($askedChannel === 'messenger' || $askedChannel === 'instagram') ? $askedChannel : 'whatsapp';
        $inboundVoice = !empty($opts['inbound_voice']);
        $detectedUrls = is_array($opts['detected_urls'] ?? null) ? $opts['detected_urls'] : [];
        $inboundRawText = trim((string) ($opts['inbound_raw_text'] ?? $text));
        $adCtx = is_array($opts['ad_ctx'] ?? null) ? $opts['ad_ctx'] : [];

        require_once __DIR__ . '/PfAgentAi.php';
        foreach (PfAgentAi::extractUrlsFromText($text) as $u) {
            if (!in_array($u, $detectedUrls, true)) {
                $detectedUrls[] = $u;
            }
        }

        $isNewContact = false;
        try {
            $isNewContact = self::rememberIncomingContact($chatId, $phone, $name, $cfg);
        } catch (Throwable $eNew) {
        }

        $channelFollowPack = null;
        try {
            if ($aiChannel === 'whatsapp' && is_file(__DIR__ . '/PfKeynaAutomation.php')) {
                require_once __DIR__ . '/PfKeynaAutomation.php';
                if (class_exists('PfKeynaAutomation', false)) {
                    if ($isNewContact) {
                        PfKeynaAutomation::onNewWhatsAppContact($chatId, $phone, $name);
                    }
                    $channelFollowPack = PfKeynaAutomation::tryChannelFollowButtonReply(
                        $chatId,
                        $phone,
                        $name,
                        $text,
                        $cfg
                    );
                    if ($channelFollowPack === null) {
                        PfKeynaAutomation::onClientInbound($chatId, $phone, $name, $text, $cfg);
                    }
                }
            }
        } catch (Throwable $eAutoIn) {
            self::log('keyna_auto_inbound_fail chat=' . $chatId . ' ' . $eAutoIn->getMessage(), $cfg);
        }

        if (is_array($channelFollowPack) && trim((string) ($channelFollowPack['reply'] ?? '')) !== '') {
            $replyCf = trim((string) $channelFollowPack['reply']);
            $uiCf = is_array($channelFollowPack['ui'] ?? null) ? $channelFollowPack['ui'] : [];
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'ensureUniqueMessagingReply')) {
                $replyCf = PfAgentAi::ensureUniqueMessagingReply(
                    $chatId,
                    $replyCf,
                    substr(hash('sha256', $chatId . '|chbtn|' . $messageId . '|' . microtime(true)), 0, 12),
                    $cfg,
                    'pub',
                    $aiChannel,
                    static function ($cid, $txt) use ($cfg) {
                        return self::isNearDuplicateGlobalReply((string) $cid, (string) $txt, $cfg);
                    }
                );
            }
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'moveUrlsIntoInteractiveButtons')) {
                $movedCf = PfAgentAi::moveUrlsIntoInteractiveButtons($replyCf, $uiCf);
                $replyCf = (string) ($movedCf['reply'] ?? $replyCf);
                $uiCf = is_array($movedCf['ui'] ?? null) ? $movedCf['ui'] : $uiCf;
            }
            self::appendHistory($chatId, 'user', $text, $cfg);
            self::appendHistory($chatId, 'assistant', $replyCf, $cfg);
            self::markRecentOutbound($chatId, $replyCf, $cfg);
            return [
                'ok' => true,
                'reply' => $replyCf,
                'ui' => $uiCf,
                'handoff' => null,
                'farewell' => false,
                'name' => $name,
                'phone' => $phone,
            ];
        }

        if (is_file(__DIR__ . '/PfKeynaHandoff.php')) {
            require_once __DIR__ . '/PfKeynaHandoff.php';
            if (class_exists('PfKeynaHandoff', false)) {
                $awaitMsg = PfKeynaHandoff::getAwaitingClientMessage($chatId, $cfg);
                if ($awaitMsg !== null && PfKeynaHandoff::inboundLooksLikeClientMessage($text, $inboundVoice)) {
                    PfKeynaHandoff::notifyClientMessageToTeam([
                        'client_name' => $name !== '' ? $name : (string) ($awaitMsg['name'] ?? ''),
                        'client_phone' => $phone !== '' ? $phone : (string) ($awaitMsg['phone'] ?? ''),
                        'channel' => $aiChannel,
                        'message' => $text,
                        'inbound_voice' => $inboundVoice,
                        'chat_id' => $chatId,
                    ], $cfg);
                    PfKeynaHandoff::clearAwaitingClientMessage($chatId, $cfg);
                    $ackSeed = substr(hash('sha256', $chatId . '|ack|' . $messageId), 0, 10);
                    $ack = PfKeynaHandoff::buildClientMessageForwardedAck($ackSeed);
                    self::appendHistory($chatId, 'user', $text, $cfg);
                    self::appendHistory($chatId, 'assistant', $ack, $cfg);
                    self::markRecentOutbound($chatId, $ack, $cfg);
                    return [
                        'ok' => true,
                        'reply' => $ack,
                        'ui' => [],
                        'handoff' => null,
                        'farewell' => false,
                        'forwarded' => true,
                    ];
                }
            }
        }

        self::appendHistory($chatId, 'user', $text, $cfg);
        try {
            if (!class_exists('PfWhatsAppMeta', false) && is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
                require_once __DIR__ . '/PfWhatsAppMeta.php';
            }
            if (class_exists('PfWhatsAppMeta', false) && method_exists('PfWhatsAppMeta', 'historyForPhone')) {
                self::importHistoryRows($chatId, PfWhatsAppMeta::historyForPhone($phone), $cfg);
            }
        } catch (Throwable $eMem) {
        }
        $history = self::loadClientMemory($chatId, $phone, $cfg);
        if ($history === []) {
            $history = [['role' => 'user', 'content' => $text]];
        }

        $reply = '';
        $ui = [];
        $handoffEvent = null;
        $farewellFlag = false;

        $dCode = PfAgentAi::extractDossierCode($text);
        /* CP-XXX-XXX = offre spéciale (carte), pas le résumé dossier texte. */
        if ($dCode !== '' && stripos($dCode, 'CP-') !== 0) {
            try {
                $brief = PfAgentAi::lookupDossierBrief($dCode, $cfg, $agentId);
                $direct = PfAgentAi::formatDossierClientReply($dCode, $brief);
                if ($direct === '' && trim($brief) !== '') {
                    $direct = "Voici le résultat pour {$dCode} :\n" . trim($brief);
                }
                if ($direct !== '') {
                    $reply = $direct;
                    $ui = ['buttons' => PfAgentAi::dossierUiButtons($dCode)];
                }
            } catch (Throwable $e) {
            }
        }
        if ($reply === '' && stripos($dCode, 'CP-') !== 0 && PfAgentAi::wantsDossierLookup($text)) {
            $reply = PfAgentAi::askForDossierCodeReply($chatId . '|' . $phone);
        }
        if ($reply === '' && is_file(__DIR__ . '/PfKeynaForms.php')) {
            require_once __DIR__ . '/PfKeynaForms.php';
            if (class_exists('PfKeynaForms', false)) {
                $activeForm = PfKeynaForms::findDraftForClient($chatId, $phone, '', $cfg);
                $dec = PfKeynaForms::inferDecisionFromUserText($text, $activeForm);
                if (is_array($dec)) {
                    $applied = PfKeynaForms::applyEvent($dec, [
                        'nom' => $name,
                        'telephone' => $phone,
                        'chat_id' => $chatId,
                        'channel' => $aiChannel,
                    ], $cfg);
                    $reply = PfKeynaForms::decisionAckMessage(
                        (string) ($dec['op'] ?? ''),
                        (string) ($dec['form'] ?? ''),
                        (string) ($applied['draft_id'] ?? '')
                    );
                }
            }
        }

        if ($reply === '') {
            $identityProfile = [
                'nom' => $name,
                'telephone' => $phone,
                'email' => '',
                'identity_complete' => false,
            ];
            try {
                if (is_file(__DIR__ . '/PfKeynaIdentity.php')) {
                    require_once __DIR__ . '/PfKeynaIdentity.php';
                    if (class_exists('PfKeynaIdentity', false)) {
                        $ing = PfKeynaIdentity::ingestUserMessage($chatId, $phone, $text, null, $cfg);
                        $identityProfile = PfKeynaIdentity::profileForAi(
                            is_array($ing['profile'] ?? null) ? $ing['profile'] : [],
                            $phone
                        );
                        if (!empty($identityProfile['nom'])) {
                            $name = (string) $identityProfile['nom'];
                        }
                        if (!empty($identityProfile['telephone'])) {
                            $phone = (string) $identityProfile['telephone'];
                        }
                    }
                }
            } catch (Throwable $eId) {
            }

            $lineSeed = trim((string) ($opts['phone_number_id'] ?? ($opts['account_id'] ?? '')));
            $variationSeed = substr(hash('sha256', $chatId . '|' . $phone . '|' . $lineSeed . '|' . $messageId . '|' . date('Y-m-d-H')), 0, 12);
            try {
                $result = PfAgentAi::chat($history, $cfg, $agentId, [
                    'language' => 'fr',
                    'channel' => $aiChannel,
                    'chat_id' => $chatId,
                    'profile' => [
                        'nom' => (string) ($identityProfile['nom'] ?? $name),
                        'telephone' => (string) ($identityProfile['telephone'] ?? $phone),
                        'email' => (string) ($identityProfile['email'] ?? ''),
                        'identity_complete' => !empty($identityProfile['identity_complete']),
                        'identity_awaiting' => (string) ($identityProfile['identity_awaiting'] ?? ''),
                        'pending_intent' => (string) ($identityProfile['pending_intent'] ?? ''),
                    ],
                    'local_hour' => (int) date('G'),
                    'inbound_voice' => $inboundVoice,
                    'detected_urls' => $detectedUrls,
                    'inbound_raw_text' => $inboundRawText !== '' ? $inboundRawText : $text,
                    'ad_ctx' => $adCtx,
                    'variation_seed' => $variationSeed,
                    'media_path' => (string) ($opts['media_path'] ?? ''),
                    'media_mime' => (string) ($opts['media_mime'] ?? ''),
                ]);
            } catch (Throwable $eChat) {
                $result = ['success' => false, 'reply' => '', 'message' => $eChat->getMessage()];
            }

            $reply = trim((string) ($result['reply'] ?? ''));
            $ui = is_array($result['ui'] ?? null) ? $result['ui'] : [];
            $handoffEvent = is_array($result['handoff_event'] ?? null) ? $result['handoff_event'] : null;
            $farewellFlag = !empty($result['farewell']);

            try {
                if (!empty($result['identity_event']) && is_array($result['identity_event'])
                    && class_exists('PfKeynaIdentity', false)
                ) {
                    $ing2 = PfKeynaIdentity::ingestUserMessage(
                        $chatId,
                        $phone,
                        $text,
                        $result['identity_event'],
                        $cfg
                    );
                    if (!empty($ing2['profile']['nom'])) {
                        $name = (string) $ing2['profile']['nom'];
                    }
                }
            } catch (Throwable $eId2) {
            }

            if ($reply === '' || empty($result['success'])) {
                $fallback = trim((string) ($result['reply'] ?? ''));
                if ($fallback === '') {
                    try {
                        $agentCfg = PfAgentAi::load($cfg, $agentId);
                        $fallback = trim((string) ($agentCfg['fallback_message'] ?? ''));
                    } catch (Throwable $eFb) {
                        $fallback = '';
                    }
                }
                if ($fallback === '') {
                    $fallback = self::technicalFallbackReply($chatId . '|' . $phone . '|' . $messageId);
                }
                $reply = $fallback;
                $ui = ['buttons' => []];
            }
        }

        $waMeta = self::parseWaMeta($reply);
        $reply = trim((string) ($waMeta['text'] ?? $reply));
        $reply = trim(preg_replace('/\[\[UI:\{.*?\}\]\]/su', '', $reply) ?? $reply);
        if (is_file(__DIR__ . '/PfKeynaForms.php')) {
            require_once __DIR__ . '/PfKeynaForms.php';
            if (class_exists('PfKeynaForms', false)) {
                $fmClean = PfKeynaForms::parseMarkers($reply);
                $reply = (string) ($fmClean['text'] ?? $reply);
            }
        } else {
            $reply = trim(preg_replace('/\[\[FORM:\{.*?\}\]\]/su', '', $reply) ?? $reply);
        }
        if (is_file(__DIR__ . '/PfKeynaHandoff.php')) {
            require_once __DIR__ . '/PfKeynaHandoff.php';
            if (class_exists('PfKeynaHandoff', false)) {
                $mk = PfKeynaHandoff::parseMarkers($reply);
                $reply = (string) ($mk['text'] ?? $reply);
                if ($handoffEvent === null && is_array($mk['handoff'] ?? null)) {
                    $normMk = PfKeynaHandoff::normalizeHandoffEvent(
                        $mk['handoff'],
                        ['nom' => $name, 'telephone' => $phone],
                        $aiChannel,
                        $text
                    );
                    if (is_array($normMk) && PfKeynaHandoff::handoffReady($normMk, $aiChannel, $phone)) {
                        $handoffEvent = $normMk;
                    }
                }
                if (!empty($mk['farewell'])) {
                    $farewellFlag = true;
                }
            }
        }

        $skipUniq = is_array($ui['carousel']['cards'] ?? null) && $ui['carousel']['cards'] !== [];
        if (!$skipUniq && !empty($ui['buttons']) && is_array($ui['buttons'])) {
            foreach ($ui['buttons'] as $bUniq) {
                $actU = is_array($bUniq) ? strtolower(trim((string) ($bUniq['action'] ?? $bUniq['id'] ?? ''))) : '';
                if ($actU === 'cat_site' || $actU === 'cat_special' || $actU === 'form_rdv') {
                    $skipUniq = true;
                    break;
                }
            }
        }
        if ($reply !== '' && !$skipUniq) {
            $seedRw = substr(hash('sha256', $chatId . '|uniq|' . $messageId . '|' . microtime(true)), 0, 12);
            $before = $reply;
            $reply = PfAgentAi::ensureUniqueMessagingReply(
                $chatId,
                $reply,
                $seedRw,
                $cfg,
                $agentId,
                $aiChannel,
                static function ($cid, $txt) use ($cfg) {
                    return self::isNearDuplicateGlobalReply((string) $cid, (string) $txt, $cfg);
                }
            );
            if ($reply !== $before) {
                $waMeta = self::parseWaMeta($reply);
                $reply = trim((string) ($waMeta['text'] ?? $reply));
                $reply = trim(preg_replace('/\[\[UI:\{.*?\}\]\]/su', '', $reply) ?? $reply);
            }
        }

        $needCall = !empty($waMeta['call_link'])
            || !empty($ui['wa_call_link'])
            || self::wantsWebCall($text);
        if (!$needCall && !empty($ui['buttons']) && is_array($ui['buttons'])) {
            foreach ($ui['buttons'] as $b) {
                if (is_array($b) && strtolower((string) ($b['action'] ?? '')) === 'channel_call') {
                    $needCall = true;
                    break;
                }
            }
        }
        if ($needCall) {
            /* Lien appel = bouton interactif, jamais URL brute dans le texte. */
            if (!is_array($ui)) {
                $ui = [];
            }
            if (!is_array($ui['buttons'] ?? null)) {
                $ui['buttons'] = [];
            }
            $ui['buttons'][] = [
                'label' => 'Appeler',
                'url' => 'https://paisiblefly.com/assistance-call',
                'action' => 'channel_call',
            ];
            if (stripos($reply, 'assistance-call') === false && stripos($reply, 'bouton') === false) {
                $reply = rtrim($reply) . "\n\nPour un appel vocal, utilisez le bouton Appeler.";
            }
        }

        /* Aucun lien en clair : tout passe en boutons interactifs. */
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'moveUrlsIntoInteractiveButtons')) {
            $moved = PfAgentAi::moveUrlsIntoInteractiveButtons($reply, is_array($ui) ? $ui : []);
            $reply = (string) ($moved['reply'] ?? $reply);
            $ui = is_array($moved['ui'] ?? null) ? $moved['ui'] : $ui;
        }

        $finalText = self::emphasizeEssentials($reply);
        if ($finalText === '') {
            $finalText = self::technicalFallbackReply($chatId . '|' . $phone . '|' . $messageId);
        }
        self::appendHistory($chatId, 'assistant', $finalText, $cfg);
        self::markRecentOutbound($chatId, $finalText, $cfg);

        try {
            if (is_array($handoffEvent) && class_exists('PfKeynaHandoff', false)) {
                $handoffEvent['channel'] = $aiChannel;
                $handoffEvent['client_phone'] = $handoffEvent['client_phone'] ?? $phone;
                $handoffEvent['client_name'] = $handoffEvent['client_name'] ?? $name;
                PfKeynaHandoff::notifyTeam($handoffEvent, $cfg);
            }
        } catch (Throwable $eH) {
        }

        try {
            if (is_file(__DIR__ . '/PfKeynaAutomation.php') && class_exists('PfKeynaAutomation', false)) {
                $outText = $finalText;
                if ($farewellFlag) {
                    $saveReminder = PfKeynaAutomation::newContactSaveReminderIfNeeded(
                        $outText,
                        $chatId,
                        $phone,
                        $name,
                        $cfg
                    );
                    if ($saveReminder !== '') {
                        $finalText = rtrim($outText) . "\n\n" . $saveReminder;
                        self::appendHistory($chatId, 'assistant', $saveReminder, $cfg);
                        self::markRecentOutbound($chatId, $saveReminder, $cfg);
                        $outText = $finalText;
                    }
                }
                PfKeynaAutomation::onKeynaOutboundWithLinks(
                    $chatId,
                    $phone,
                    $name,
                    $outText,
                    $ui,
                    'WHATSAPP',
                    $cfg
                );
            }
        } catch (Throwable $eA) {
        }

        return [
            'ok' => true,
            'reply' => $finalText,
            'ui' => $ui,
            'handoff' => $handoffEvent,
            'farewell' => $farewellFlag,
            'name' => $name,
            'phone' => $phone,
        ];
    }

    public static function handleInbound(array $payload, $cfg = null): array
    {
        $c = self::loadConfig($cfg);
        if ((string) ($c['enabled'] ?? '1') !== '1') {
            return ['ok' => true, 'skipped' => 'disabled'];
        }

        $event = strtolower(trim((string) ($payload['event'] ?? '')));
        if ($event !== '' && !in_array($event, ['message_received', 'message.new'], true)) {
            return ['ok' => true, 'skipped' => 'event:' . $event];
        }

        $accountType = strtoupper(trim((string) ($payload['account_type'] ?? '')));
        $provider = $accountType !== ''
            ? self::normalizeProviderType($accountType)
            : 'WHATSAPP';
        /* Keyna réactif : WhatsApp + Messenger + Instagram + Telegram (Unipile) */
        $aiProviders = ['WHATSAPP', 'MESSENGER', 'INSTAGRAM', 'TELEGRAM'];
        if ($accountType !== '' && !in_array($provider, $aiProviders, true)) {
            if ($provider === 'TIKTOK') {
                self::notifyChannelOnly('tiktok', $payload, $cfg);
            }
            return ['ok' => true, 'skipped' => 'account_type:' . $accountType];
        }
        /* Si le type n’est pas dans le payload, déduire depuis account_id */
        if ($accountType === '') {
            $accountIdProbe = trim((string) ($payload['account_id'] ?? ''));
            if ($accountIdProbe !== '') {
                foreach (['MESSENGER', 'INSTAGRAM', 'TELEGRAM', 'WHATSAPP'] as $cand) {
                    if (self::accountIdForType($cand, $cfg) === $accountIdProbe) {
                        $provider = $cand;
                        break;
                    }
                }
            }
        }

        $accountId = trim((string) ($payload['account_id'] ?? ''));
        $allowed = $c['account_ids'] ?? [];
        if (!is_array($allowed)) {
            $allowed = [];
        }
        /* Inclure aussi les IDs pinés par type (WA/IG/Messenger/Telegram) */
        $byType = is_array($c['account_ids_by_type'] ?? null) ? $c['account_ids_by_type'] : [];
        foreach ($byType as $aid) {
            $aid = trim((string) $aid);
            if ($aid !== '' && !in_array($aid, $allowed, true)) {
                $allowed[] = $aid;
            }
        }
        if ($allowed !== [] && $accountId !== '' && !in_array($accountId, $allowed, true)) {
            return ['ok' => true, 'skipped' => 'account_not_allowed'];
        }

        if (self::isOwnMessage($payload, $cfg)) {
            $ingested = false;
            try {
                $ingested = self::ingestSilentHumanOutbound($payload, $cfg);
            } catch (Throwable $eSilent) {
                self::log('silent_human_ingest_fail ' . $eSilent->getMessage(), $cfg);
            }
            self::log(
                'skip own_message chat=' . trim((string) ($payload['chat_id'] ?? ''))
                . ' human_ingested=' . ($ingested ? '1' : '0'),
                $cfg
            );
            return ['ok' => true, 'skipped' => 'own_message', 'human_ingested' => $ingested];
        }

        $messageId = trim((string) ($payload['message_id'] ?? ''));
        if ($messageId !== '' && self::alreadyHandled($messageId, $cfg)) {
            return ['ok' => true, 'skipped' => 'duplicate'];
        }

        $chatId = trim((string) ($payload['chat_id'] ?? ''));
        $parsedInbound = self::extractInboundTextAndUrls($payload);
        $text = trim((string) ($parsedInbound['text'] ?? ''));
        $inboundRawText = trim((string) ($parsedInbound['raw_text'] ?? ''));
        $detectedUrls = is_array($parsedInbound['urls'] ?? null) ? $parsedInbound['urls'] : [];
        $adCtx = is_array($parsedInbound['ad_ctx'] ?? null) ? $parsedInbound['ad_ctx'] : [];

        /*
         * Hydratation : le webhook Unipile est souvent pauvre (corps vide, pas de hyperlinks,
         * CTWA / boost Facebook sans referral). GET /messages/{id} ramène text + hyperlinks.
         */
        $needHydrate = ($inboundRawText === '' && $detectedUrls === [])
            || ($detectedUrls === [] && $text === '')
            || ($detectedUrls === [] && !empty(self::extractAttachments($payload)))
            || (empty($adCtx['urls']) && empty($adCtx['headline']) && empty($adCtx['source_ids'])
                && $detectedUrls === [] && $messageId !== '');
        if ($needHydrate && $messageId !== '') {
            try {
                $fullMsg = self::fetchMessage($messageId, $cfg);
                if (is_array($fullMsg)) {
                    $payload = self::mergeInboundMessagePayload($payload, $fullMsg);
                    $parsedInbound = self::extractInboundTextAndUrls($payload);
                    $text = trim((string) ($parsedInbound['text'] ?? ''));
                    $inboundRawText = trim((string) ($parsedInbound['raw_text'] ?? ''));
                    $detectedUrls = is_array($parsedInbound['urls'] ?? null) ? $parsedInbound['urls'] : [];
                    $adCtx = is_array($parsedInbound['ad_ctx'] ?? null) ? $parsedInbound['ad_ctx'] : [];
                    self::log(
                        'inbound_hydrated mid=' . substr($messageId, 0, 28)
                        . ' text_len=' . strlen($inboundRawText)
                        . ' urls=' . count($detectedUrls)
                        . ' hyperlinks=' . (isset($fullMsg['hyperlinks']) ? 'yes' : 'no'),
                        $cfg
                    );
                }
            } catch (Throwable $eHyd) {
                self::log('inbound_hydrate_fail ' . substr($eHyd->getMessage(), 0, 120), $cfg);
            }
        }

        $sender = is_array($payload['sender'] ?? null) ? $payload['sender'] : [];
        $providerId = trim((string) ($sender['attendee_provider_id'] ?? ''));
        $phone = self::phoneFromProviderId($providerId);
        $name = trim((string) ($sender['attendee_name'] ?? ''));
        $resolved = self::resolveContactLabel($phone, $name, $cfg);
        $name = $resolved['name'];
        $phone = $resolved['phone'] !== '' ? $resolved['phone'] : $phone;

        if ($chatId === '') {
            return ['ok' => false, 'error' => 'chat_id manquant'];
        }

        /* Notes vocales : télécharger + Whisper */
        $inboundVoice = false;
        self::log(
            'inbound_probe provider=' . $provider
            . ' chat=' . $chatId
            . ' text_len=' . strlen($text)
            . ' urls=' . count($detectedUrls)
            . ' atts=' . count(self::extractAttachments($payload))
            . ' mid=' . substr($messageId, 0, 28)
            . (!empty($payload['_hydrated_from_api']) ? ' hydrated=1' : ''),
            $cfg
        );
        if ($detectedUrls !== []) {
            self::log(
                'inbound_urls chat=' . $chatId . ' ' . substr(implode(' | ', $detectedUrls), 0, 280),
                $cfg
            );
        }
        if (!empty($adCtx['source_ids']) || !empty($adCtx['headline']) || !empty($adCtx['urls'])) {
            self::log(
                'inbound_ad_ctx chat=' . $chatId
                . ' urls=' . count($adCtx['urls'] ?? [])
                . ' ids=' . substr(implode(',', $adCtx['source_ids'] ?? []), 0, 80)
                . ' head=' . substr((string) ($adCtx['headline'] ?? ''), 0, 80),
                $cfg
            );
        }
        $stt = self::transcribeInboundAudio($payload, $cfg);
        if (!empty($stt['had_audio'])) {
            $inboundVoice = true;
            if (!empty($stt['ok']) && trim((string) $stt['text']) !== '') {
                $voiceTxt = trim((string) $stt['text']);
                $text = $text !== ''
                    ? ($text . "\n\n[Message vocal] " . $voiceTxt)
                    : ('[Message vocal] ' . $voiceTxt);
                self::log('stt_ok chat=' . $chatId . ' chars=' . strlen($voiceTxt), $cfg);
            } elseif ($text === '') {
                self::log('stt_fail chat=' . $chatId . ' ' . substr((string) ($stt['message'] ?? ''), 0, 120), $cfg);
                if ($messageId !== '') {
                    self::markHandled($messageId, $cfg);
                }
                $failMsg = self::sttFailReply($chatId . '|' . $phone);
                self::markRecentOutbound($chatId, $failMsg, $cfg);
                self::sendChatMessage($chatId, $failMsg, $accountId, $cfg);
                return ['ok' => true, 'skipped' => 'stt_failed', 'chat_id' => $chatId];
            }
        }

        $fileNote = '';
        try {
            $fileNote = trim(self::analyzeInboundAttachments($payload, $cfg));
        } catch (Throwable $eFile) {
            $fileNote = '';
        }
        if ($fileNote !== '') {
            $text = $text !== '' ? ($text . "\n\n" . $fileNote) : ('[Fichier reçu] ' . $fileNote);
            self::log('file_read_ok chat=' . $chatId . ' chars=' . strlen($fileNote), $cfg);
        } elseif ($text === '') {
            $vision = self::describeInboundImage($payload, $cfg);
            if (!empty($vision['ok']) && trim((string) ($vision['text'] ?? '')) !== '') {
                $text = '[Image reçue] ' . trim((string) $vision['text']);
                self::log('vision_ok chat=' . $chatId . ' chars=' . strlen(trim((string) $vision['text'])), $cfg);
            } elseif (!empty($vision['had_image'])) {
                self::log(
                    'vision_fail chat=' . $chatId . ' ' . substr((string) ($vision['message'] ?? ''), 0, 120),
                    $cfg
                );
                $text = '[Image reçue] analyse interne : lecture_vide. Demande poliment une photo plus nette.';
            }
        }

        if ($text === '' && $detectedUrls === []) {
            $hadAtt = self::extractAttachments($payload) !== [];
            if ($hadAtt) {
                $text = '[Fichier reçu] Le média n’a pas pu être lu. Demande poliment de le renvoyer (photo nette, PDF ou précisions).';
            } else {
                return ['ok' => true, 'skipped' => 'empty_text'];
            }
        }
        if ($text === '' && $detectedUrls !== []) {
            $text = "[Lien(s) détecté(s)]\n" . implode("\n", $detectedUrls);
        }

        /* Si STT / vision a enrichi le texte, re-scanner les URLs */
        require_once __DIR__ . '/PfAgentAi.php';
        foreach (PfAgentAi::extractUrlsFromText($text) as $u) {
            if (!in_array($u, $detectedUrls, true)) {
                $detectedUrls[] = $u;
            }
        }
        if ($inboundRawText === '') {
            $inboundRawText = $text;
        }

        if ($messageId !== '') {
            self::markHandled($messageId, $cfg);
        }

        /* Notifications : push téléphone — même format Canal · Nom pour tous les canaux */
        $isNewContact = self::rememberIncomingContact($chatId, $phone, $name, $cfg);

        /* Keyna automations : nouveau n° → stockage ; canal 30 min ; relances conversation */
        try {
            if (is_file(__DIR__ . '/PfKeynaAutomation.php')) {
                require_once __DIR__ . '/PfKeynaAutomation.php';
                if (class_exists('PfKeynaAutomation', false)) {
                    if ($isNewContact) {
                        PfKeynaAutomation::onNewWhatsAppContact($chatId, $phone, $name);
                    }
                    /* Boutons Suivez Nous / déjà suivi : traité dans composeKeyna (réponse dédiée). */
                    if (PfKeynaAutomation::detectChannelFollowButton($text) === '') {
                        PfKeynaAutomation::onClientInbound($chatId, $phone, $name, $text, $cfg);
                    }
                }
            }
        } catch (Throwable $eAutoIn) {
            self::log('keyna_auto_inbound_fail chat=' . $chatId . ' ' . $eAutoIn->getMessage(), $cfg);
        }

        try {
            $channelMapNotify = [
                'WHATSAPP' => 'whatsapp',
                'MESSENGER' => 'messenger',
                'INSTAGRAM' => 'instagram',
                'TELEGRAM' => 'telegram',
                'TIKTOK' => 'tiktok',
            ];
            $notifyChannel = $channelMapNotify[$provider] ?? 'whatsapp';
            if ($notifyChannel !== 'whatsapp') {
                self::mirrorInboundToLocalInbox(
                    $notifyChannel,
                    $chatId,
                    $name !== '' ? $name : ($phone !== '' ? $phone : ''),
                    $text,
                    $messageId,
                    $cfg
                );
            }
            self::notifyInboundAdmin($chatId, $phone, $name, $text, $isNewContact, $cfg, [
                'channel' => $notifyChannel,
                'inbound_voice' => $inboundVoice,
                'inbound_image' => (bool) preg_match('/^\[Image reçue\]/iu', $text),
            ]);
        } catch (Throwable $e) {
            self::log('notify_fail chat=' . $chatId . ' ' . $e->getMessage(), $cfg);
        }

        if (is_file(__DIR__ . '/PfKeynaHandoff.php')) {
            require_once __DIR__ . '/PfKeynaHandoff.php';
            if (class_exists('PfKeynaHandoff', false)) {
                $awaitMsg = PfKeynaHandoff::getAwaitingClientMessage($chatId, $cfg);
                if ($awaitMsg !== null && PfKeynaHandoff::inboundLooksLikeClientMessage($text, $inboundVoice)) {
                    $channelMapEarly = [
                        'WHATSAPP' => 'whatsapp',
                        'MESSENGER' => 'messenger',
                        'INSTAGRAM' => 'instagram',
                        'TELEGRAM' => 'telegram',
                    ];
                    $earlyChannel = $channelMapEarly[$provider] ?? 'whatsapp';
                    PfKeynaHandoff::notifyClientMessageToTeam([
                        'client_name' => $name !== '' ? $name : (string) ($awaitMsg['name'] ?? ''),
                        'client_phone' => $phone !== '' ? $phone : (string) ($awaitMsg['phone'] ?? ''),
                        'channel' => $earlyChannel,
                        'message' => $text,
                        'inbound_voice' => $inboundVoice,
                        'chat_id' => $chatId,
                    ], $cfg);
                    PfKeynaHandoff::clearAwaitingClientMessage($chatId, $cfg);
                    $ackSeed = substr(hash('sha256', $chatId . '|ack|' . $messageId), 0, 10);
                    $ack = PfKeynaHandoff::buildClientMessageForwardedAck($ackSeed);
                    self::appendHistory($chatId, 'user', $text, $cfg);
                    self::appendHistory($chatId, 'assistant', $ack, $cfg);
                    self::markRecentOutbound($chatId, $ack, $cfg);
                    self::sendChatMessage($chatId, $ack, $accountId, $cfg);
                    self::log('client_message_forwarded chat=' . $chatId . ' voice=' . ($inboundVoice ? '1' : '0'), $cfg);
                    return ['ok' => true, 'chat_id' => $chatId, 'forwarded_client_message' => true];
                }
            }
        }

        self::appendHistory($chatId, 'user', $text, $cfg);
        try {
            if (!class_exists('PfWhatsAppMeta', false) && is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
                require_once __DIR__ . '/PfWhatsAppMeta.php';
            }
            if (class_exists('PfWhatsAppMeta', false) && method_exists('PfWhatsAppMeta', 'historyForPhone')) {
                self::importHistoryRows($chatId, PfWhatsAppMeta::historyForPhone($phone), $cfg);
            }
        } catch (Throwable $eMem2) {
        }
        $history = self::loadClientMemory($chatId, $phone, $cfg);
        if ($history === []) {
            $history = [['role' => 'user', 'content' => $text]];
        }

        require_once __DIR__ . '/PfAgentAi.php';
        $agentId = trim((string) ($c['agent_id'] ?? 'pub')) ?: 'pub';
        $channelMap = [
            'WHATSAPP' => 'whatsapp',
            'MESSENGER' => 'messenger',
            'INSTAGRAM' => 'instagram',
            'TELEGRAM' => 'telegram',
        ];
        $aiChannel = $channelMap[$provider] ?? 'whatsapp';

        $reply = '';
        $ui = [];
        $failDetail = '';
        $handoffEvent = null;
        $farewellFlag = false;
        $dCode = PfAgentAi::extractDossierCode($text);
        /* CP-XXX-XXX = offre spéciale (carte), pas le résumé dossier texte. */
        if ($dCode !== '' && stripos($dCode, 'CP-') !== 0) {
            try {
                $brief = PfAgentAi::lookupDossierBrief($dCode, $cfg, $agentId);
                $direct = PfAgentAi::formatDossierClientReply($dCode, $brief);
                if ($direct === '' && trim($brief) !== '') {
                    $direct = "Voici le résultat pour {$dCode} :\n" . trim($brief);
                }
                if ($direct !== '') {
                    $reply = $direct;
                    $ui = ['buttons' => PfAgentAi::dossierUiButtons($dCode)];
                }
            } catch (Throwable $e) {
                /* LLM */
            }
        }
        if ($reply === '' && stripos($dCode, 'CP-') !== 0 && PfAgentAi::wantsDossierLookup($text)) {
            $reply = PfAgentAi::askForDossierCodeReply($chatId . '|' . $phone);
        }
        /* Décision formulaire Oui/Non/Brouillon (1/2/3) sur un formulaire actif */
        if ($reply === '' && is_file(__DIR__ . '/PfKeynaForms.php')) {
            require_once __DIR__ . '/PfKeynaForms.php';
            if (class_exists('PfKeynaForms', false)) {
                $activeForm = PfKeynaForms::findDraftForClient($chatId, $phone, '', $cfg);
                $dec = PfKeynaForms::inferDecisionFromUserText($text, $activeForm);
                if (is_array($dec)) {
                    $applied = PfKeynaForms::applyEvent($dec, [
                        'nom' => $name,
                        'telephone' => $phone,
                        'chat_id' => $chatId,
                        'channel' => $aiChannel,
                    ], $cfg);
                    $reply = PfKeynaForms::decisionAckMessage(
                        (string) ($dec['op'] ?? ''),
                        (string) ($dec['form'] ?? ''),
                        (string) ($applied['draft_id'] ?? '')
                    );
                    self::log(
                        'keyna_form_decision chat=' . $chatId
                        . ' op=' . (string) ($dec['op'] ?? '')
                        . ' ok=' . (!empty($applied['ok']) ? '1' : '0'),
                        $cfg
                    );
                }
            }
        }
        if ($reply === '') {
            $lineSeed = trim((string) ($accountId ?? ''));
            $variationSeed = substr(hash('sha256', $chatId . '|' . $phone . '|' . $lineSeed . '|' . $messageId . '|' . date('Y-m-d-H')), 0, 12);

            /* Identité Keyna : charger + ingérer nom / tél / e-mail avant l’IA */
            $identityProfile = [
                'nom' => $name,
                'telephone' => $phone,
                'email' => '',
                'identity_complete' => false,
            ];
            try {
                if (is_file(__DIR__ . '/PfKeynaIdentity.php')) {
                    require_once __DIR__ . '/PfKeynaIdentity.php';
                    if (class_exists('PfKeynaIdentity', false)) {
                        $ing = PfKeynaIdentity::ingestUserMessage($chatId, $phone, $text, null, $cfg);
                        $identityProfile = PfKeynaIdentity::profileForAi(
                            is_array($ing['profile'] ?? null) ? $ing['profile'] : [],
                            $phone
                        );
                        if (!empty($identityProfile['nom'])) {
                            $name = (string) $identityProfile['nom'];
                        }
                        if (!empty($identityProfile['telephone'])) {
                            $phone = (string) $identityProfile['telephone'];
                        }
                        if (!empty($ing['just_completed'])) {
                            self::log('identity_complete chat=' . $chatId . ' nom=' . substr($name, 0, 40), $cfg);
                        }
                    }
                }
            } catch (Throwable $eId) {
                self::log('identity_ingest_fail ' . substr($eId->getMessage(), 0, 120), $cfg);
            }

            $result = PfAgentAi::chat($history, $cfg, $agentId, [
                'language' => 'fr',
                'channel' => $aiChannel,
                'chat_id' => $chatId,
                'profile' => [
                    'nom' => (string) ($identityProfile['nom'] ?? $name),
                    'telephone' => (string) ($identityProfile['telephone'] ?? $phone),
                    'email' => (string) ($identityProfile['email'] ?? ''),
                    'identity_complete' => !empty($identityProfile['identity_complete']),
                    'identity_awaiting' => (string) ($identityProfile['identity_awaiting'] ?? ''),
                    'pending_intent' => (string) ($identityProfile['pending_intent'] ?? ''),
                ],
                'local_hour' => (int) date('G'),
                'inbound_voice' => $inboundVoice,
                'detected_urls' => $detectedUrls,
                'inbound_raw_text' => $inboundRawText !== '' ? $inboundRawText : $text,
                'ad_ctx' => $adCtx,
                'variation_seed' => $variationSeed,
                'media_path' => (string) ($opts['media_path'] ?? ''),
                'media_mime' => (string) ($opts['media_mime'] ?? ''),
            ]);
            $reply = trim((string) ($result['reply'] ?? ''));
            $ui = is_array($result['ui'] ?? null) ? $result['ui'] : [];
            $handoffEvent = is_array($result['handoff_event'] ?? null) ? $result['handoff_event'] : null;
            $farewellFlag = !empty($result['farewell']);

            /* Sauvegarder identité renvoyée par l’IA */
            try {
                if (!empty($result['identity_event']) && is_array($result['identity_event'])
                    && class_exists('PfKeynaIdentity', false)
                ) {
                    $ing2 = PfKeynaIdentity::ingestUserMessage(
                        $chatId,
                        $phone,
                        $text,
                        $result['identity_event'],
                        $cfg
                    );
                    if (!empty($ing2['profile']['nom'])) {
                        $name = (string) $ing2['profile']['nom'];
                    }
                    if (!empty($ing2['just_completed'])) {
                        self::log('identity_saved_marker chat=' . $chatId, $cfg);
                    }
                }
            } catch (Throwable $eId2) {
                self::log('identity_marker_fail ' . substr($eId2->getMessage(), 0, 100), $cfg);
            }

            if (!empty($result['form_busy'])) {
                self::log('keyna_form_busy chat=' . $chatId, $cfg);
            }
            if (is_array($result['form_result'] ?? null)) {
                self::log(
                    'keyna_form chat=' . $chatId
                    . ' op=' . (string) ($result['form_result']['op'] ?? '')
                    . ' ok=' . (!empty($result['form_result']['ok']) ? '1' : '0'),
                    $cfg
                );
            }
            if (!empty($result['openai_no_credits'])) {
                self::log(
                    'ai_no_credits chat=' . $chatId . ' ' . substr(trim((string) ($result['message'] ?? 'no_credits')), 0, 220),
                    $cfg
                );
                self::writeLastError([
                    'source' => 'handleInbound_no_credits',
                    'chat_id' => $chatId,
                    'provider' => $provider,
                    'phone' => $phone,
                    'error' => trim((string) ($result['message'] ?? 'openai_no_credits')),
                    'channel' => $aiChannel,
                ], $cfg);
            } elseif (!empty($result['offline'])) {
                self::log(
                    'ai_offline chat=' . $chatId . ' ' . substr(trim((string) ($result['message'] ?? 'offline')), 0, 220),
                    $cfg
                );
                self::writeLastError([
                    'source' => 'handleInbound_offline',
                    'chat_id' => $chatId,
                    'provider' => $provider,
                    'phone' => $phone,
                    'error' => trim((string) ($result['message'] ?? 'offline_assist')),
                    'channel' => $aiChannel,
                ], $cfg);
            }
            if ($reply === '' || empty($result['success'])) {
                $failDetail = trim((string) ($result['message'] ?? 'agent_failed'));
                self::log('ai_fail chat=' . $chatId . ' ' . substr($failDetail, 0, 200), $cfg);
                self::writeLastError([
                    'source' => 'handleInbound',
                    'chat_id' => $chatId,
                    'provider' => $provider,
                    'phone' => $phone,
                    'error' => $failDetail,
                    'channel' => $aiChannel,
                ], $cfg);
                /* Toujours répondre au client (sinon silence totale sur tous les canaux) */
                $fallback = trim((string) ($result['reply'] ?? ''));
                if ($fallback === '') {
                    try {
                        $agentCfg = PfAgentAi::load($cfg, $agentId);
                        $fallback = trim((string) ($agentCfg['fallback_message'] ?? ''));
                    } catch (Throwable $eFb) {
                        $fallback = '';
                    }
                }
                if ($fallback === '') {
                    $fallback = self::technicalFallbackReply($chatId . '|' . $phone . '|' . $messageId);
                }
                if (stripos($failDetail, 'Clé OpenAI') !== false
                    || (stripos($failDetail, 'manquante') !== false && stripos($failDetail, 'OpenAI') !== false)
                    || stripos($failDetail, 'api_key') !== false
                ) {
                    self::log('CRITICAL llm_key_missing — configurez generated/openai.json ou Paramètres → API → OpenAI', $cfg);
                }
                if (stripos($failDetail, 'credit') !== false || stripos($failDetail, 'billing') !== false) {
                    self::log('CRITICAL openai_billing — crédits / facturation OpenAI', $cfg);
                }
                $reply = $fallback;
                $ui = ['buttons' => []];
            }
        }

        $waMeta = self::parseWaMeta($reply);
        $reply = trim($waMeta['text']);
        /* Nettoyer un éventuel [[UI]] / [[HANDOFF]] / [[FAREWELL]] restant pour WhatsApp / Messenger */
        $reply = trim(preg_replace('/\[\[UI:\{.*?\}\]\]/su', '', $reply) ?? $reply);
        if (is_file(__DIR__ . '/PfKeynaForms.php')) {
            require_once __DIR__ . '/PfKeynaForms.php';
            if (class_exists('PfKeynaForms', false)) {
                $fmClean = PfKeynaForms::parseMarkers($reply);
                $reply = $fmClean['text'];
            }
        } else {
            $reply = trim(preg_replace('/\[\[FORM:\{.*?\}\]\]/su', '', $reply) ?? $reply);
        }
        if (is_file(__DIR__ . '/PfKeynaHandoff.php')) {
            require_once __DIR__ . '/PfKeynaHandoff.php';
            if (class_exists('PfKeynaHandoff', false)) {
                $mk = PfKeynaHandoff::parseMarkers($reply);
                $reply = $mk['text'];
                if ($handoffEvent === null && is_array($mk['handoff'])) {
                    $normMk = PfKeynaHandoff::normalizeHandoffEvent(
                        $mk['handoff'],
                        ['nom' => $name, 'telephone' => $phone],
                        $aiChannel,
                        $text
                    );
                    if (is_array($normMk) && PfKeynaHandoff::handoffReady($normMk, $aiChannel, $phone)) {
                        $handoffEvent = $normMk;
                    }
                }
                if (!empty($mk['farewell'])) {
                    $farewellFlag = true;
                }
            }
        }

        /* Anti-spam Meta : toujours diversifier ; réécrire si trop proche d’un autre client. */
        if ($reply !== '') {
            $seedRw = substr(hash('sha256', $chatId . '|uniq|' . $messageId . '|' . microtime(true)), 0, 12);
            $before = $reply;
            $reply = PfAgentAi::ensureUniqueMessagingReply(
                $chatId,
                $reply,
                $seedRw,
                $cfg,
                $agentId,
                $aiChannel,
                static function ($cid, $txt) use ($cfg) {
                    return self::isNearDuplicateGlobalReply((string) $cid, (string) $txt, $cfg);
                }
            );
            if ($reply !== $before) {
                self::log('anti_spam_unique chat=' . $chatId, $cfg);
                $waMeta = self::parseWaMeta($reply);
                $reply = trim($waMeta['text']);
                $reply = trim(preg_replace('/\[\[UI:\{.*?\}\]\]/su', '', $reply) ?? $reply);
            }
        }

        $needCall = $waMeta['call_link']
            || !empty($ui['wa_call_link'])
            || self::wantsWebCall($text);
        if (!$needCall && !empty($ui['buttons']) && is_array($ui['buttons'])) {
            foreach ($ui['buttons'] as $b) {
                if (is_array($b) && strtolower((string) ($b['action'] ?? '')) === 'channel_call') {
                    $needCall = true;
                    break;
                }
            }
        }
        if ($needCall) {
            if (!is_array($ui)) {
                $ui = [];
            }
            if (!is_array($ui['buttons'] ?? null)) {
                $ui['buttons'] = [];
            }
            $ui['buttons'][] = [
                'label' => 'Appeler',
                'url' => 'https://paisiblefly.com/assistance-call',
                'action' => 'channel_call',
            ];
            if (stripos($reply, 'bouton') === false && stripos($reply, 'Appeler') === false) {
                $reply = rtrim($reply) . "\n\nPour un appel vocal, utilisez le bouton Appeler.";
            }
        }

        /* Aucun lien en clair sur tous les canaux Keyna. */
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'moveUrlsIntoInteractiveButtons')) {
            $moved = PfAgentAi::moveUrlsIntoInteractiveButtons($reply, is_array($ui) ? $ui : []);
            $reply = (string) ($moved['reply'] ?? $reply);
            $ui = is_array($moved['ui'] ?? null) ? $moved['ui'] : $ui;
        }

        /* Notes vocales TTS : WhatsApp (2 paragraphes = obligatoire) + autres canaux comme avant. */
        $wantVoice = in_array($provider, ['WHATSAPP', 'MESSENGER', 'INSTAGRAM', 'TELEGRAM'], true) && (
            $waMeta['voice']
            || !empty($ui['wa_voice'])
            || $inboundVoice
            || self::wantsVoiceReply($text)
            || self::shouldNarrateDetails($text, $reply)
            || ($provider === 'WHATSAPP' && self::replyHasTwoParagraphs($reply))
        );

        $finalText = ($provider === 'WHATSAPP')
            ? self::emphasizeEssentials($reply)
            : trim($reply);
        self::appendHistory($chatId, 'assistant', $reply, $cfg);
        self::markRecentOutbound($chatId, $finalText, $cfg);

        $sent = self::sendChatMessage(
            $chatId,
            $reply,
            $accountId,
            $cfg,
            $provider === 'WHATSAPP'
                ? []
                : ['raw_text' => true, 'provider' => $provider, 'no_wa_fallback' => true]
        );
        $voiceOk = false;
        $voiceErr = null;
        $imgSend = ['sent' => 0, 'failed' => 0, 'details' => []];
        if ($wantVoice && $reply !== '') {
            $tts = self::synthesizeSpeech($reply, $cfg, $agentId);
            if (!empty($tts['ok']) && !empty($tts['path'])) {
                self::markRecentOutbound($chatId, '[voice_note]', $cfg);
                $vSent = self::sendVoiceNote($chatId, (string) $tts['path'], $accountId, $cfg);
                $voiceOk = !empty($vSent['ok']);
                $voiceErr = $vSent['error'] ?? null;
                @unlink((string) $tts['path']);
                self::log(
                    'voice_out chat=' . $chatId
                    . ' ok=' . ($voiceOk ? '1' : '0')
                    . ' status=' . (int) ($vSent['status'] ?? 0),
                    $cfg
                );
            } else {
                $voiceErr = (string) ($tts['error'] ?? 'tts_failed');
                self::log('tts_fail chat=' . $chatId . ' ' . $voiceErr, $cfg);
            }
        }

        if (!empty($sent['ok'])) {
            $info = is_array($payload['account_info'] ?? null) ? $payload['account_info'] : [];
            if (!empty($info['user_id'])) {
                self::rememberOwnIdentity($accountId, (string) $info['user_id'], $cfg);
            }
            if (!empty($info['public_identifier'])) {
                self::rememberOwnIdentity($accountId, (string) $info['public_identifier'], $cfg);
            }

            /* Affiches / photos d’offre demandées → envoi réel sur le canal */
            try {
                if (is_array($ui) && !empty($ui['buttons'])) {
                    $imgSend = self::sendOfferImagesFromUi($chatId, $ui, $accountId, $cfg, $provider);
                    if ((int) ($imgSend['sent'] ?? 0) > 0 || (int) ($imgSend['failed'] ?? 0) > 0) {
                        self::log(
                            'offer_images chat=' . $chatId
                            . ' sent=' . (int) ($imgSend['sent'] ?? 0)
                            . ' fail=' . (int) ($imgSend['failed'] ?? 0)
                            . ' ' . implode('|', array_slice((array) ($imgSend['details'] ?? []), 0, 4)),
                            $cfg
                        );
                    }
                }
            } catch (Throwable $eImg) {
                self::log('offer_images_fail chat=' . $chatId . ' ' . $eImg->getMessage(), $cfg);
            }

            /* Relance 3 h : liens d’action + rappel n° / canal (file cron) */
            try {
                if (is_file(__DIR__ . '/PfKeynaAutomation.php')) {
                    require_once __DIR__ . '/PfKeynaAutomation.php';
                    if (class_exists('PfKeynaAutomation', false)) {
                        $outText = (string) ($sent['text_sent'] ?? $reply);
                        if ($farewellFlag) {
                            $saveReminder = PfKeynaAutomation::newContactSaveReminderIfNeeded(
                                $outText,
                                $chatId,
                                $phone,
                                $name,
                                $cfg
                            );
                            if ($saveReminder !== '') {
                                self::sendChatMessage($chatId, $saveReminder, $accountId, $cfg);
                                self::markRecentOutbound($chatId, $saveReminder, $cfg);
                                $outText = rtrim($outText) . "\n\n" . $saveReminder;
                            }
                        }
                        PfKeynaAutomation::onKeynaOutboundWithLinks(
                            $chatId,
                            $phone,
                            $name,
                            $outText,
                            $ui,
                            $provider,
                            $cfg
                        );
                    }
                }
            } catch (Throwable $eAutoOut) {
                self::log('keyna_auto_outbound_fail chat=' . $chatId . ' ' . $eAutoOut->getMessage(), $cfg);
            }

            /* Transfert humain → cloche admin + WhatsApp agents (+ groupe) */
            if (is_array($handoffEvent)) {
                try {
                    if (is_file(__DIR__ . '/PfKeynaHandoff.php')) {
                        require_once __DIR__ . '/PfKeynaHandoff.php';
                        if (class_exists('PfKeynaHandoff', false)) {
                            $normHo = PfKeynaHandoff::normalizeHandoffEvent(
                                $handoffEvent,
                                ['nom' => $name, 'telephone' => $phone],
                                $aiChannel,
                                $text
                            );
                            if (!is_array($normHo) || !PfKeynaHandoff::handoffReady($normHo, $aiChannel, $phone)) {
                                self::log('keyna_handoff_incomplete chat=' . $chatId, $cfg);
                                $normHo = null;
                            }
                            if (is_array($normHo)) {
                            $hoName = trim((string) ($normHo['name'] ?? $name));
                            $hoPhone = trim((string) ($normHo['phone'] ?? $phone));
                            $summary = trim((string) ($normHo['request'] ?? $normHo['summary'] ?? ''));
                            if ($summary === '') {
                                $summary = mb_substr($text, 0, 280, 'UTF-8');
                            }
                            $rep = PfKeynaHandoff::notifyTeam([
                                'client_name' => $hoName !== '' ? $hoName : $name,
                                'client_phone' => $hoPhone !== '' ? $hoPhone : $phone,
                                'channel' => $aiChannel,
                                'request' => $summary,
                                'urgent' => !empty($normHo['urgent']),
                                'mode' => (string) ($normHo['mode'] ?? 'write'),
                                'chat_id' => $chatId,
                            ], $cfg);
                            self::log(
                                'keyna_handoff chat=' . $chatId
                                . ' ok=' . (!empty($rep['ok']) ? '1' : '0')
                                . ' agents=' . (int) ($rep['wa_agents'] ?? 0)
                                . ' group=' . (!empty($rep['wa_group']) ? '1' : '0'),
                                $cfg
                            );
                            }
                        }
                    }
                } catch (Throwable $eHandoff) {
                    self::log('keyna_handoff_fail chat=' . $chatId . ' ' . $eHandoff->getMessage(), $cfg);
                }
            }
        }
        self::log(
            'reply chat=' . $chatId
            . ' phone=' . $phone
            . ' ok=' . (!empty($sent['ok']) ? '1' : '0')
            . ' voice_in=' . ($inboundVoice ? '1' : '0')
            . ' voice_out=' . ($voiceOk ? '1' : '0')
            . ' call_link=' . ($needCall ? '1' : '0')
            . ' farewell=' . ($farewellFlag ? '1' : '0')
            . ' handoff=' . (is_array($handoffEvent) ? '1' : '0')
            . ' images=' . (int) ($imgSend['sent'] ?? 0)
            . ' status=' . (int) ($sent['status'] ?? 0),
            $cfg
        );

        return [
            'ok' => !empty($sent['ok']),
            'chat_id' => $chatId,
            'account_id' => $accountId,
            'provider' => $provider,
            'channel' => $aiChannel,
            'phone' => $phone,
            'message_id' => $messageId,
            'inbound_voice' => $inboundVoice,
            'voice_sent' => $voiceOk,
            'images_sent' => (int) ($imgSend['sent'] ?? 0),
            'call_link' => $needCall,
            'detail' => $failDetail,
            'user_text' => mb_substr($text, 0, 200, 'UTF-8'),
            'reply_preview' => mb_substr((string) ($sent['text_sent'] ?? $finalText), 0, 200, 'UTF-8'),
            'unipile' => [
                'status' => (int) ($sent['status'] ?? 0),
                'error' => $sent['error'] ?? null,
                'voice_error' => $voiceErr,
            ],
        ];
    }
}
