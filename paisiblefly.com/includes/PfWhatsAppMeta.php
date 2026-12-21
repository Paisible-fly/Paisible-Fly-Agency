<?php
/**
 * WhatsApp Cloud API (Meta) + Keyna.
 * Config : generated/whatsapp-meta.json
 * Inbox  : generated/whatsapp-meta-inbox.json
 */
class PfWhatsAppMeta
{
    public const GRAPH_VER = 'v21.0';

    /** @var string */
    private static $outActor = 'ai';

    public static function persistPaths(): array
    {
        $root = dirname(__DIR__);
        return array(
            $root . '/generated/whatsapp-meta.json',
            $root . '/config/whatsapp-meta.json',
        );
    }

    public static function storePath(): string
    {
        foreach (self::persistPaths() as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/whatsapp-meta.json';
    }

    public static function inboxPath(): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/whatsapp-meta-inbox.json';
    }

    public static function loadStore(): array
    {
        $candidates = array();
        foreach (self::persistPaths() as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (!is_array($raw)) {
                continue;
            }
            $score = 0;
            if (trim((string) ($raw['app_id'] ?? '')) !== '') {
                $score += 4;
            }
            if (trim((string) ($raw['app_secret'] ?? '')) !== '') {
                $score += 4;
            }
            if (trim((string) ($raw['access_token'] ?? '')) !== '') {
                $score += 3;
            }
            if (trim((string) ($raw['webhook_verify_token'] ?? '')) !== '') {
                $score += 1;
            }
            if (!empty($raw['phones']) && is_array($raw['phones'])) {
                $score += min(4, count($raw['phones']));
            }
            if (trim((string) ($raw['phone_number_id'] ?? '')) !== '') {
                $score += 1;
            }
            $candidates[] = array(
                'data' => $raw,
                'score' => $score,
                'updated' => (string) ($raw['updated_at'] ?? ''),
                'path' => $path,
            );
        }
        if (!$candidates) {
            return array();
        }
        usort($candidates, static function ($a, $b) {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            return strcmp((string) $b['updated'], (string) $a['updated']);
        });
        $merged = $candidates[0]['data'];
        foreach ($candidates as $cand) {
            if ($cand === $candidates[0]) {
                continue;
            }
            foreach ($cand['data'] as $k => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                if (is_array($v) && $v === array()) {
                    continue;
                }
                $cur = $merged[$k] ?? null;
                if ($cur === null || $cur === '' || (is_array($cur) && $cur === array())) {
                    $merged[$k] = $v;
                    continue;
                }
                if ($k === 'phones' && is_array($v) && count($v) > (is_array($cur) ? count($cur) : 0)) {
                    $merged[$k] = $v;
                }
            }
        }
        return $merged;
    }

    public static function saveStore(array $data): bool
    {
        $data['updated_at'] = date('c');
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') {
            return false;
        }
        $ok = false;
        foreach (self::persistPaths() as $path) {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $tmp = $path . '.tmp';
            $n = @file_put_contents($tmp, $json);
            if ($n === false) {
                continue;
            }
            @chmod($tmp, 0664);
            if (!@rename($tmp, $path) && !@copy($tmp, $path)) {
                @unlink($tmp);
                continue;
            }
            @unlink($tmp);
            @chmod($path, 0664);
            $check = json_decode((string) @file_get_contents($path), true);
            if (is_array($check)) {
                $wantApp = trim((string) ($data['app_id'] ?? ''));
                $wantSecret = trim((string) ($data['app_secret'] ?? ''));
                $wantTok = trim((string) ($data['access_token'] ?? ''));
                $wantVerify = trim((string) ($data['webhook_verify_token'] ?? ''));
                $gotApp = trim((string) ($check['app_id'] ?? ''));
                $gotSecret = trim((string) ($check['app_secret'] ?? ''));
                $gotTok = trim((string) ($check['access_token'] ?? ''));
                $gotVerify = trim((string) ($check['webhook_verify_token'] ?? ''));
                $appOk = ($wantApp === '' || $gotApp === $wantApp);
                $secretOk = ($wantSecret === '' || $gotSecret === $wantSecret);
                $cloudOk = ($wantTok === '' || $gotTok === $wantTok);
                $verifyOk = ($wantVerify === '' || $gotVerify === $wantVerify);
                $hasSomething = ($gotApp !== '' || $gotSecret !== '' || $gotTok !== '' || $gotVerify !== '');
                if ($appOk && $secretOk && $cloudOk && $verifyOk && $hasSomething) {
                    $ok = true;
                }
            }
        }
        return $ok;
    }

    public static function publicOrigin(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'paisiblefly.com'));
        if ($host === '') {
            $host = 'paisiblefly.com';
        }
        return ($https ? 'https://' : 'http://') . $host;
    }

    public static function redirectUri(): string
    {
        return self::publicOrigin() . '/whatsapp-meta-callback.php';
    }

    public static function webhookUrl(): string
    {
        return self::publicOrigin() . '/whatsapp-webhook.php';
    }

    public static function ensureVerifyToken(array $store = array()): string
    {
        $tok = trim((string) ($store['webhook_verify_token'] ?? ''));
        if ($tok !== '') {
            return $tok;
        }
        $tok = bin2hex(random_bytes(16));
        $store = $store ?: self::loadStore();
        $store['webhook_verify_token'] = $tok;
        self::saveStore($store);
        return $tok;
    }

    public static function regenerateVerifyToken($cfg = null): string
    {
        $store = self::loadStore();
        $tok = bin2hex(random_bytes(16));
        $store['webhook_verify_token'] = $tok;
        $store['updated_at'] = date('c');
        if (!self::saveStore($store)) {
            $json = json_encode($store, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            foreach (self::persistPaths() as $path) {
                $dir = dirname($path);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $tmp = $path . '.tmp';
                if (@file_put_contents($tmp, $json) !== false) {
                    @chmod($tmp, 0664);
                    if (!@rename($tmp, $path)) {
                        @copy($tmp, $path);
                    }
                    @unlink($tmp);
                    @chmod($path, 0664);
                }
            }
        }
        return $tok;
    }

    public static function publicStatus($cfg = null): array
    {
        $s = self::loadStore();
        $token = self::ensureVerifyToken($s);
        $s = self::loadStore();
        $phones = self::publicPhones($s);
        $appId = trim((string) ($s['app_id'] ?? ''));
        $secretSet = trim((string) ($s['app_secret'] ?? '')) !== '';
        $tokenSet = trim((string) ($s['access_token'] ?? '')) !== '';
        $connected = $tokenSet
            && ($phones !== array() || trim((string) ($s['phone_number_id'] ?? '')) !== '' || trim((string) ($s['display_phone'] ?? '')) !== '');
        $missing = array();
        if ($appId === '') {
            $missing[] = 'App ID Meta';
        }
        if (!$secretSet) {
            $missing[] = 'App Secret Meta';
        }
        if (!$tokenSet) {
            $missing[] = 'Jeton Cloud API (connexion Facebook ou jeton permanent)';
        }
        if (!$phones && trim((string) ($s['phone_number_id'] ?? '')) === '') {
            $missing[] = 'Numéros WhatsApp (test + lié)';
        }
        /* Le numéro lié du formulaire reste le système +1 206-336-3620. */
        if ((string) ($s['phone_number_id'] ?? '') !== '1318075988064309' || preg_replace('/\D+/', '', (string) ($s['display_phone'] ?? '')) !== '12063363620') {
            $s['phone_number_id'] = '1318075988064309';
            $s['display_phone'] = '12063363620';
            $s['phone_live_id'] = '1318075988064309';
            $s['phone_live_display'] = '12063363620';
            self::saveStore($s);
            $phones = self::publicPhones($s);
        }
        $pageCloud = self::pageCloudId($s);
        if ((string) ($s['phone_test_id'] ?? '') !== $pageCloud || preg_replace('/\D+/', '', (string) ($s['phone_test_display'] ?? '')) !== '12063363900') {
            $s['phone_test_id'] = $pageCloud;
            $s['phone_test_display'] = '12063363900';
            $mapPage = is_array($s['phone_ids_by_display'] ?? null) ? $s['phone_ids_by_display'] : array();
            $mapPage['12063363900'] = $pageCloud;
            $s['phone_ids_by_display'] = $mapPage;
            self::saveStore($s);
            $phones = self::publicPhones($s);
        }
        self::ensurePageWebhook($s);
        self::armPageCalling();
        return array(
            'success' => true,
            'configured' => $appId !== '' && $secretSet,
            'connected' => $connected,
            'keyna_ready' => $connected && $tokenSet,
            'keyna' => true,
            'keyna_via' => 'meta',
            'app_id' => $appId,
            'app_secret_set' => $secretSet,
            'app_secret_value' => $secretSet ? (string) ($s['app_secret'] ?? '') : '',
            'access_token_set' => $tokenSet,
            'access_token_hint' => $tokenSet ? self::maskSecret((string) $s['access_token']) : '',
            'access_token_value' => $tokenSet ? (string) ($s['access_token'] ?? '') : '',
            'embedded_config_id' => (string) ($s['config_id'] ?? ''),
            'redirect_uri' => self::redirectUri(),
            'webhook_url' => self::webhookUrl(),
            'webhook_verify_token' => $token,
            'user_name' => (string) ($s['user_name'] ?? ''),
            'page_name' => (string) ($s['page_name'] ?? ''),
            'page_id' => (string) ($s['page_id'] ?? ''),
            'waba_id' => (string) ($s['waba_id'] ?? ''),
            'display_phone' => (string) ($s['display_phone'] ?? ''),
            'phone_number_id' => (string) ($s['phone_number_id'] ?? ''),
            'phones' => $phones,
            'phones_error' => (string) ($s['phones_error'] ?? ''),
            'missing' => $missing,
            'diag' => array(
                'app_id' => $appId !== '',
                'app_secret' => $secretSet,
                'access_token' => $tokenSet,
                'phones' => count($phones),
                'webhook' => trim($token) !== '',
            ),
            'connected_at' => (string) ($s['connected_at'] ?? ''),
            'success' => true,
        );
    }

    public static function maskSecret(string $key): string
    {
        $key = trim($key);
        $len = strlen($key);
        if ($len < 8) {
            return $len ? '********' : '';
        }
        return str_repeat('*', max(4, $len - 4)) . substr($key, -4);
    }

    public static function saveAppCredentials(string $appId, string $appSecret, $cfg = null, string $configId = ''): array
    {
        $s = self::loadStore();
        $appId = trim($appId);
        $appSecret = trim($appSecret);
        $configId = trim($configId);
        if ($appId === '') {
            throw new InvalidArgumentException('Indiquez l’App ID Meta (Meta for Developers → votre app).');
        }
        $s['app_id'] = $appId;
        if ($appSecret !== '' && !preg_match('/^[•\.\*xX\s]+$/u', $appSecret)) {
            $s['app_secret'] = $appSecret;
        }
        if ($configId !== '' && !preg_match('/^[•\.\*xX\s]+$/u', $configId)) {
            $s['config_id'] = $configId;
        }
        if (trim((string) ($s['app_secret'] ?? '')) === '') {
            throw new InvalidArgumentException('Indiquez l’App Secret Meta (Paramètres de l’app → Informations de base).');
        }
        self::ensureVerifyToken($s);
        if (!self::saveStore($s)) {
            throw new RuntimeException('Impossible d’enregistrer whatsapp-meta.json (droits generated/ ou config/).');
        }
        $st = self::publicStatus($cfg);
        $st['success'] = true;
        $st['message'] = 'App ID et App Secret enregistrés.';
        $st['app_id'] = $appId;
        $st['app_secret_value'] = (string) ($s['app_secret'] ?? '');
        $st['app_secret_set'] = true;
        $st['embedded_config_id'] = (string) ($s['config_id'] ?? '');
        return $st;
    }

    /**
     * Colle un jeton permanent Cloud API + les phone_number_id (test + lié).
     * @param list<array{id?:string,display?:string,kind?:string}>|string $phones
     */
    public static function saveCloudToken(string $accessToken, $phones = array(), string $wabaId = '', $cfg = null): array
    {
        $s = self::loadStore();
        $accessToken = trim($accessToken);
        if ($accessToken !== '' && !preg_match('/^[•\.\*xX\s]+$/u', $accessToken)) {
            $s['access_token'] = $accessToken;
        }
        if (trim((string) ($s['access_token'] ?? '')) === '') {
            throw new InvalidArgumentException('Collez le jeton d’accès WhatsApp (permanent / system user).');
        }
        $wabaId = trim($wabaId);
        if ($wabaId !== '') {
            $s['waba_id'] = $wabaId;
        }
        $list = array();
        if (is_string($phones)) {
            foreach (preg_split('/[\r\n,;]+/', $phones) ?: array() as $line) {
                $line = trim((string) $line);
                if ($line === '') {
                    continue;
                }
                $parts = preg_split('/[|=]/', $line) ?: array($line);
                $id = trim((string) ($parts[0] ?? ''));
                $display = trim((string) ($parts[1] ?? ''));
                $kind = trim((string) ($parts[2] ?? ''));
                if ($id === '') {
                    continue;
                }
                $list[] = array(
                    'id' => $id,
                    'display' => $display,
                    'verified_name' => '',
                    'waba_id' => $wabaId,
                    'kind' => ($kind === 'test' || self::phoneKind($display, '') === 'test') ? 'test' : 'live',
                    'keyna' => true,
                );
            }
        } elseif (is_array($phones)) {
            foreach ($phones as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $id = trim((string) ($p['id'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $display = trim((string) ($p['display'] ?? ''));
                $list[] = array(
                    'id' => $id,
                    'display' => $display,
                    'verified_name' => (string) ($p['verified_name'] ?? ''),
                    'waba_id' => (string) ($p['waba_id'] ?? $wabaId),
                    'kind' => ((string) ($p['kind'] ?? '') === 'test' || self::phoneKind($display, '') === 'test') ? 'test' : 'live',
                    'keyna' => true,
                );
            }
        }
        if ($list) {
            $s['phones'] = self::sortAgencyPhones($list);
            foreach ($list as $p) {
                if (($p['kind'] ?? '') === 'test') {
                    $s['phone_test_id'] = (string) $p['id'];
                    $s['phone_test_display'] = (string) $p['display'];
                }
            }
            $s['phone_number_id'] = '1318075988064309';
            $s['display_phone'] = '12063363620';
            $s['phone_live_id'] = '1318075988064309';
            $s['phone_live_display'] = '12063363620';
        }
        $s['connected_at'] = date('c');
        $s['keyna'] = true;
        $manualPhones = $list;
        $keepLive = trim((string) ($s['phone_live_id'] ?? ''));
        $keepTest = trim((string) ($s['phone_test_id'] ?? ''));
        $keepLiveDisp = (string) ($s['phone_live_display'] ?? '');
        $keepTestDisp = (string) ($s['phone_test_display'] ?? '');
        try {
            $synced = self::syncPhones($s);
            if (!empty($synced['phones']) && is_array($synced['phones'])) {
                $s = $synced;
            }
        } catch (Throwable $eSync) {
        }
        if ($manualPhones) {
            $s['phones'] = $manualPhones;
        }
        if ($keepLive !== '') {
            $s['phone_live_id'] = $keepLive;
            $s['phone_live_display'] = $keepLiveDisp;
        }
        if ($keepTest !== '') {
            $s['phone_test_id'] = $keepTest;
            $s['phone_test_display'] = $keepTestDisp;
        }
        if (!self::saveStore($s)) {
            throw new RuntimeException('Impossible d’enregistrer le jeton Cloud API.');
        }
        $st = self::publicStatus($cfg);
        $st['success'] = true;
        $st['access_token_value'] = (string) ($s['access_token'] ?? '');
        $st['access_token_set'] = trim((string) ($s['access_token'] ?? '')) !== '';
        $nPhones = count($st['phones'] ?? array());
        $st['message'] = $nPhones
            ? ('Jeton enregistré. ' . $nPhones . ' numéro(s) · Keyna active.')
            : 'Jeton enregistré. Ajoutez les Phone number ID (test + lié) ou reconnectez Facebook.';
        return $st;
    }

    public static function beginOAuth(string $userId, string $userName, $cfg = null, string $mode = 'coexistence'): array
    {
        $s = self::loadStore();
        $appId = trim((string) ($s['app_id'] ?? ''));
        $configId = trim((string) ($s['config_id'] ?? ''));
        if ($appId === '') {
            throw new RuntimeException('Enregistrez d’abord App ID / App Secret (Paramètres → API → Facebook).');
        }
        $state = bin2hex(random_bytes(16));
        $s['oauth_state'] = $state;
        $s['oauth_mode'] = $mode === 'new' ? 'new' : 'coexistence';
        $s['oauth_admin'] = array('id' => $userId, 'name' => $userName);
        self::saveStore($s);
        $params = array(
            'client_id' => $appId,
            'redirect_uri' => self::redirectUri(),
            'state' => $state,
            'response_type' => 'code',
        );
        if ($configId !== '') {
            $params['config_id'] = $configId;
            $params['override_default_response_type'] = 'true';
        } else {
            $params['scope'] = 'whatsapp_business_management,whatsapp_business_messaging,business_management';
        }
        $url = 'https://www.facebook.com/' . self::GRAPH_VER . '/dialog/oauth?' . http_build_query($params);
        return array('url' => $url, 'embedded' => $configId !== '', 'state' => $state);
    }

    public static function completeOAuth(string $code, string $state, $cfg = null): array
    {
        $s = self::loadStore();
        $want = trim((string) ($s['oauth_state'] ?? ''));
        if ($want === '' || !hash_equals($want, $state)) {
            throw new RuntimeException('État OAuth invalide. Relancez Connecter.');
        }
        $appId = trim((string) ($s['app_id'] ?? ''));
        $secret = trim((string) ($s['app_secret'] ?? ''));
        $tok = self::graphGet('/oauth/access_token', array(
            'client_id' => $appId,
            'client_secret' => $secret,
            'redirect_uri' => self::redirectUri(),
            'code' => $code,
        ), '');
        $userToken = trim((string) ($tok['access_token'] ?? ''));
        if ($userToken === '') {
            throw new RuntimeException('Jeton Facebook introuvable.');
        }
        try {
            $long = self::graphGet('/oauth/access_token', array(
                'grant_type' => 'fb_exchange_token',
                'client_id' => $appId,
                'client_secret' => $secret,
                'fb_exchange_token' => $userToken,
            ), '');
            if (!empty($long['access_token'])) {
                $userToken = trim((string) $long['access_token']);
            }
        } catch (Throwable $eLong) {
        }
        $me = self::graphGet('/me', array('fields' => 'id,name'), $userToken);
        $s['user_id'] = (string) ($me['id'] ?? '');
        $s['user_name'] = (string) ($me['name'] ?? '');
        $s['access_token'] = $userToken;
        $s['connected_at'] = date('c');
        unset($s['oauth_state']);

        $s = self::syncPhones($s);
        $s['keyna'] = true;
        if (!self::saveStore($s)) {
            throw new RuntimeException('Connexion Facebook OK, mais écriture impossible (generated/ ou config/).');
        }
        return self::publicStatus($cfg);
    }

    public static function refreshLinkedPhone($cfg = null): array
    {
        $s = self::loadStore();
        $token = trim((string) ($s['access_token'] ?? ''));
        if ($token === '') {
            return self::publicStatus($cfg);
        }
        $s = self::syncPhones($s);
        $s['keyna'] = true;
        self::saveStore($s);
        return self::publicStatus($cfg);
    }

    public static function disconnect($cfg = null): array
    {
        $s = self::loadStore();
        foreach (array(
            'access_token', 'user_id', 'user_name', 'page_id', 'page_name',
            'waba_id', 'phone_number_id', 'display_phone', 'phones', 'phones_error',
            'connected_at', 'oauth_state',
        ) as $k) {
            unset($s[$k]);
        }
        self::saveStore($s);
        $st = self::publicStatus($cfg);
        $st['success'] = true;
        return $st;
    }

    public static function verifyWebhookChallenge(string $mode, string $token, string $challenge): ?string
    {
        $s = self::loadStore();
        $want = self::ensureVerifyToken($s);
        if ($mode === 'subscribe' && $want !== '' && hash_equals($want, $token)) {
            return $challenge;
        }
        return null;
    }

    public static function handleWebhook(array $payload, $cfg = null): array
    {
        $out = array('ok' => true, 'handled' => 0);
        $entries = is_array($payload['entry'] ?? null) ? $payload['entry'] : array();
        foreach ($entries as $entry) {
            $changes = is_array($entry['changes'] ?? null) ? $entry['changes'] : array();
            foreach ($changes as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : array();
                $metaPhoneId = trim((string) (($value['metadata']['phone_number_id'] ?? '') ?: ''));
                $rawCallPhoneId = $metaPhoneId;
                $lineDisplay = trim((string) (($value['metadata']['display_phone_number'] ?? '') ?: ''));
                if ($metaPhoneId === '991454144062564' || $metaPhoneId === self::pageCloudId(self::loadStore())) {
                    $lineDisplay = '12063363900';
                }
                $lineDigits = preg_replace('/\D+/', '', $lineDisplay) ?: '';
                if ($lineDigits === '12063363900' || substr($lineDigits, -10) === '2063363900') {
                    $lineDisplay = '12063363900';
                    if ($metaPhoneId === '' || $metaPhoneId === '1318075988064309' || self::isAccountId($metaPhoneId)) {
                        $metaPhoneId = self::pageCloudId(self::loadStore());
                    }
                }
                if ($metaPhoneId === '' && $lineDisplay !== '') {
                    $metaPhoneId = self::phoneIdForDisplay(self::loadStore(), $lineDisplay);
                }
                if ($metaPhoneId !== '') {
                    self::rememberLine($metaPhoneId, $lineDisplay);
                    $digits = preg_replace('/\D+/', '', $lineDisplay) ?: '';
                    if (($digits === '12063363900' && $metaPhoneId === '1318075988064309') || self::isAccountId($metaPhoneId)) {
                        $digits = '';
                    }
                    if ($digits === '12063363620' || $digits === '12063363900') {
                        $stLine = self::loadStore();
                        $mapLine = is_array($stLine['phone_ids_by_display'] ?? null) ? $stLine['phone_ids_by_display'] : array();
                        if ((string) ($mapLine[$digits] ?? '') !== $metaPhoneId) {
                            $mapLine[$digits] = $metaPhoneId;
                            $stLine['phone_ids_by_display'] = $mapLine;
                            $rowsLine = is_array($stLine['phones'] ?? null) ? $stLine['phones'] : array();
                            $knownLine = false;
                            foreach ($rowsLine as $rowLine) {
                                if (is_array($rowLine) && (string) ($rowLine['id'] ?? '') === $metaPhoneId) {
                                    $knownLine = true;
                                    break;
                                }
                            }
                            if (!$knownLine) {
                                $rowsLine[] = array(
                                    'id' => $metaPhoneId,
                                    'display' => $lineDisplay,
                                    'verified_name' => 'Paisible Fly - Agency',
                                    'waba_id' => (string) ($stLine['waba_id'] ?? ''),
                                    'kind' => 'live',
                                    'keyna' => true,
                                );
                                $stLine['phones'] = self::sortAgencyPhones($rowsLine);
                            }
                            self::saveStore($stLine);
                        }
                    }
                }
                $contacts = is_array($value['contacts'] ?? null) ? $value['contacts'] : array();
                $names = array();
                foreach ($contacts as $c) {
                    $wa = preg_replace('/\D+/', '', (string) ($c['wa_id'] ?? '')) ?: '';
                    $nm = (string) (($c['profile']['name'] ?? '') ?: '');
                    if ($wa !== '') {
                        $names[$wa] = $nm;
                    }
                }
                $field = strtolower(trim((string) ($change['field'] ?? '')));
                if ($field === 'history' || isset($value['history'])) {
                    $out['handled'] += self::handleHistorySync($value, $names, $metaPhoneId, $lineDisplay);
                }
                if ($field === 'smb_app_state_sync' || isset($value['state_sync'])) {
                    $out['handled'] += self::handleContactSync($value, $metaPhoneId, $lineDisplay);
                }
                $messages = is_array($value['messages'] ?? null) ? $value['messages'] : array();
                foreach ($messages as $msg) {
                    if (!is_array($msg)) {
                        continue;
                    }
                    self::logKeyna(
                        'in_hook line=' . $lineDisplay
                        . ' phoneId=' . $metaPhoneId
                        . ' from=' . preg_replace('/\D+/', '', (string) ($msg['from'] ?? ''))
                        . ' type=' . strtolower(trim((string) ($msg['type'] ?? '')))
                        . ' ref=' . (isset($msg['referral']) ? '1' : '0')
                    );
                    $res = self::handleOneMessage($msg, $names, $cfg, $metaPhoneId, $lineDisplay);
                    if (!empty($res['ok'])) {
                        $out['handled']++;
                    }
                }
                $echoes = is_array($value['message_echoes'] ?? null) ? $value['message_echoes'] : array();
                $smbEchoes = is_array($value['smb_message_echoes'] ?? null) ? $value['smb_message_echoes'] : array();
                foreach (array_merge($echoes, $smbEchoes) as $msg) {
                    if (!is_array($msg)) {
                        continue;
                    }
                    self::handleEcho($msg, $metaPhoneId, $lineDisplay);
                }
                $statuses = is_array($value['statuses'] ?? null) ? $value['statuses'] : array();
                foreach ($statuses as $st) {
                    if (is_array($st)) {
                        self::handleDeliveryStatus($st, $metaPhoneId);
                    }
                }
                $calls = is_array($value['calls'] ?? null) ? $value['calls'] : array();
                if ($calls !== array() || (string) ($change['field'] ?? '') === 'calls') {
                    self::handlePageCalls($value, $rawCallPhoneId, $lineDisplay);
                }
            }
        }
        self::touchHook($out['handled']);
        return $out;
    }

    /** Discussion ouverte : le compteur de cette discussion revient à zéro. */
    public static function markThreadRead(string $waId): void
    {
        $waId = preg_replace('/\D+/', '', $waId) ?? '';
        if ($waId === '') {
            return;
        }
        foreach (self::inboxPaths() as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (!is_array($raw)) {
                continue;
            }
            $convs = is_array($raw['conversations'] ?? null) ? $raw['conversations'] : array();
            $changed = false;
            foreach ($convs as &$c) {
                if (!is_array($c) || (string) ($c['wa_id'] ?? '') !== $waId) {
                    continue;
                }
                if ((int) ($c['unread'] ?? 0) > 0) {
                    $c['unread'] = 0;
                    $changed = true;
                }
            }
            unset($c);
            if (!$changed) {
                continue;
            }
            $raw['conversations'] = $convs;
            @file_put_contents($path, json_encode($raw, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }

    public static function markOneRead(string $waId): void
    {
        $waId = preg_replace('/\D+/', '', $waId) ?? '';
        if ($waId === '') {
            return;
        }
        foreach (self::inboxPaths() as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (!is_array($raw)) {
                continue;
            }
            $convs = is_array($raw['conversations'] ?? null) ? $raw['conversations'] : array();
            $changed = false;
            foreach ($convs as &$c) {
                if (!is_array($c) || (string) ($c['wa_id'] ?? '') !== $waId) {
                    continue;
                }
                $n = (int) ($c['unread'] ?? 0);
                if ($n > 0) {
                    $c['unread'] = $n - 1;
                    $changed = true;
                }
            }
            unset($c);
            if (!$changed) {
                continue;
            }
            $raw['conversations'] = $convs;
            @file_put_contents($path, json_encode($raw, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }

    public static function publicInbox($cfg = null): array
    {
        $s = self::loadStore();
        $box = self::loadInbox();
        $lines = self::publicPhones($s);
        $labels = array();
        foreach ($lines as $p) {
            $id = trim((string) ($p['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $labels[] = array(
                'id' => $id,
                'display' => (string) ($p['display'] ?? ''),
                'kind' => (string) ($p['kind'] ?? 'live'),
            );
        }
        $hookAt = '';
        $hookFile = dirname(__DIR__) . '/generated/whatsapp-meta-last-hook.txt';
        if (is_file($hookFile)) {
            $hookAt = trim((string) @file_get_contents($hookFile));
        }
        try {
            self::requestMobileHistorySync($s);
        } catch (Throwable $eSync) {
        }
        $packed = array(
            'conversations' => is_array($box['conversations'] ?? null) ? $box['conversations'] : array(),
            'messages' => self::inboxMessagesForAdmin(is_array($box['messages'] ?? null) ? $box['messages'] : array()),
        );
        try {
            $packed = self::enrichInboxView($box, $cfg);
            $packed['messages'] = self::inboxMessagesForAdmin(is_array($packed['messages'] ?? null) ? $packed['messages'] : array());
        } catch (Throwable $eEnrich) {
        }
        return array(
            'success' => true,
            'lines' => count($labels),
            'line_labels' => $labels,
            'last_webhook' => $hookAt,
            'conversations' => $packed['conversations'],
            'messages' => $packed['messages'],
        );
    }

    /** Photo de profil + présence (en ligne / dernière connexion) pour l’inbox admin. */
    private static function enrichInboxView(array $box, $cfg = null): array
    {
        $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $lastIn = array();
        foreach ($msgs as $m) {
            if (!is_array($m) || (string) ($m['direction'] ?? '') !== 'in') {
                continue;
            }
            $id = preg_replace('/\D+/', '', (string) ($m['from'] ?? '')) ?: '';
            $at = (string) ($m['created_at'] ?? '');
            if ($id === '' || $at === '') {
                continue;
            }
            if (!isset($lastIn[$id]) || strcmp($at, $lastIn[$id]) > 0) {
                $lastIn[$id] = $at;
            }
        }
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/admin.php');
        $usersFile = __DIR__ . '/PfEspaceUsers.php';
        if (is_file($usersFile)) {
            require_once $usersFile;
        }
        self::refreshWhatsAppAvatars($cfg);
        foreach ($convs as &$c) {
            if (!is_array($c)) {
                continue;
            }
            $wa = preg_replace('/\D+/', '', (string) ($c['wa_id'] ?? '')) ?: '';
            $seen = (string) ($lastIn[$wa] ?? '');
            $photo = '';
            $seenTs = $seen !== '' ? strtotime($seen) : false;
            if ($wa !== '' && class_exists('PfEspaceUsers', false)) {
                $user = PfEspaceUsers::matchByPhone($wa);
                if (is_array($user) && (int) ($user['id'] ?? 0) > 0) {
                    $login = trim((string) ($user['last_login_at'] ?? ''));
                    $loginTs = $login !== '' ? strtotime($login) : false;
                    if ($loginTs !== false && ($seenTs === false || $loginTs > $seenTs)) {
                        $seen = $login;
                        $seenTs = $loginTs;
                    }
                    $nom = trim((string) ($user['nom'] ?? ''));
                    if ($nom !== '' && (string) ($c['name'] ?? '') === $wa) {
                        $c['name'] = $nom;
                    }
                }
            }
            $photo = self::whatsappAvatarUrl($wa);
            $lineId = preg_replace('/\D+/', '', (string) ($c['phone_number_id'] ?? '')) ?: '';
            if ($lineId === '991454144062564' || ($lineId !== '' && $lineId === self::pageCloudId(self::loadStore()))) {
                $c['line_display'] = '12063363900';
                $c['phone_number_id'] = $lineId;
            }
            $ts = $seen !== '' ? strtotime($seen) : false;
            $c['last_seen'] = $seen;
            $c['online'] = $ts !== false && (time() - $ts) <= 180;
            $c['photo_url'] = $photo;
        }
        unset($c);
        foreach ($msgs as &$m) {
            if (!is_array($m)) {
                continue;
            }
            $file = basename((string) ($m['media_file'] ?? ''));
            if ($file !== '' && preg_match('/^[a-zA-Z0-9_\-]{6,80}\.(ogg|mp3|opus|m4a|aac|webm)$/', $file)) {
                $m['media_kind'] = 'audio';
                $m['media_url'] = $script . '?ajax=whatsapp_voice&f=' . rawurlencode($file);
            } elseif ($file !== '' && preg_match('/^[a-zA-Z0-9_\-]{6,80}\.(jpg|jpeg|png|webp|gif)$/', $file)) {
                $m['media_kind'] = 'image';
                $m['media_url'] = $script . '?ajax=whatsapp_voice&f=' . rawurlencode($file);
            } elseif ($file !== '' && preg_match('/^[a-zA-Z0-9_\-]{6,80}\.(pdf|mp4|doc|docx)$/', $file)) {
                if ((string) ($m['media_kind'] ?? '') === '') {
                    $m['media_kind'] = (bool) preg_match('/\.mp4$/i', $file) ? 'video' : 'document';
                }
                $m['media_url'] = $script . '?ajax=whatsapp_voice&f=' . rawurlencode($file);
            }
        }
        unset($m);
        if (count($msgs) > 400) {
            $msgs = array_slice($msgs, -400);
        }
        return array('conversations' => array_values($convs), 'messages' => array_values($msgs));
    }

    /** Photo déjà téléchargée depuis le profil WhatsApp du client. */
    private static function whatsappAvatarUrl(string $wa): string
    {
        $wa = preg_replace('/\D+/', '', $wa) ?: '';
        if (strlen($wa) < 8) {
            return '';
        }
        $dir = dirname(__DIR__) . '/generated/wa-avatars/';
        $path = $dir . $wa . '.jpg';
        if (!is_file($path) || filesize($path) < 80) {
            $path = $dir . substr($wa, -9) . '.jpg';
        }
        if (!is_file($path) || filesize($path) < 80) {
            return '';
        }
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/admin.php');
        return $script . '?ajax=whatsapp_contact_photo&wa=' . rawurlencode($wa);
    }

    /** Récupère les photos de profil WhatsApp (Unipile) et les enregistre localement. */
    private static function refreshWhatsAppAvatars($cfg = null): void
    {
        static $ran = false;
        if ($ran) {
            return;
        }
        $ran = true;
        $dir = dirname(__DIR__) . '/generated/wa-avatars';
        $stamp = $dir . '/.stamp';
        $fail = $dir . '/.fail';
        if (is_file($stamp) && (time() - (int) @filemtime($stamp)) < 21600) {
            return;
        }
        if (is_file($fail) && (time() - (int) @filemtime($fail)) < 900) {
            return;
        }
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return;
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!method_exists('PfUnipile', 'whatsappProfilePictures')) {
            return;
        }
        $map = array();
        try {
            $map = PfUnipile::whatsappProfilePictures($cfg, 8);
        } catch (Throwable $e) {
            $map = array();
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (!is_array($map) || !$map) {
            @touch($fail);
            return;
        }
        $apiKey = '';
        try {
            $loaded = PfUnipile::loadConfig($cfg);
            $apiKey = trim((string) ($loaded['api_key'] ?? ''));
        } catch (Throwable $eKey) {
        }
        $n = 0;
        foreach ($map as $phone => $url) {
            $phone = preg_replace('/\D+/', '', (string) $phone) ?: '';
            $url = trim((string) $url);
            if (strlen($phone) < 10 || $url === '' || $n >= 40) {
                continue;
            }
            $dest = $dir . '/' . $phone . '.jpg';
            if (is_file($dest) && filesize($dest) > 80 && (time() - (int) @filemtime($dest)) < 604800) {
                $tail = $dir . '/' . substr($phone, -9) . '.jpg';
                if (!is_file($tail)) {
                    @copy($dest, $tail);
                }
                continue;
            }
            $bin = self::httpGetBytes($url, (stripos($url, 'unipile') !== false) ? $apiKey : '');
            if (strlen($bin) < 80) {
                continue;
            }
            $head = substr($bin, 0, 12);
            $isImg = strncmp($head, "\xFF\xD8", 2) === 0
                || strncmp($head, "\x89PNG", 4) === 0
                || strncmp($head, 'GIF', 3) === 0
                || (strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WEBP');
            if (!$isImg) {
                continue;
            }
            if (@file_put_contents($dest, $bin, LOCK_EX) === false) {
                continue;
            }
            @copy($dest, $dir . '/' . substr($phone, -9) . '.jpg');
            $n++;
        }
        $hasFile = $n > 0;
        if (!$hasFile) {
            foreach (glob($dir . '/*.jpg') ?: array() as $old) {
                if (is_file($old) && filesize($old) > 80) {
                    $hasFile = true;
                    break;
                }
            }
        }
        if (!$hasFile) {
            @touch($fail);
            return;
        }
        @unlink($fail);
        @touch($stamp);
    }

    private static function httpGetBytes(string $url, string $apiKey = ''): string
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https://#i', $url)) {
            return '';
        }
        $headers = array('Accept: image/*,*/*');
        if ($apiKey !== '') {
            $headers[] = 'X-API-KEY: ' . $apiKey;
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return '';
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
        ));
        $bin = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($bin) || $code >= 400) {
            return '';
        }
        return $bin;
    }

    /**
     * Télécharge la note vocale Cloud API et la transcrit pour Keyna.
     *
     * @return array{file:string,text:string}
     */
    private static function saveInboundCloudAudio(array $msg, $cfg = null): array
    {
        $audio = is_array($msg['audio'] ?? null) ? $msg['audio'] : array();
        $mediaId = trim((string) ($audio['id'] ?? ''));
        $empty = array('file' => '', 'text' => '');
        if ($mediaId === '') {
            return $empty;
        }
        $token = trim((string) (self::loadStore()['access_token'] ?? ''));
        if ($token === '') {
            return $empty;
        }
        try {
            $meta = self::graphGet('/' . rawurlencode($mediaId), array(), $token);
        } catch (Throwable $e) {
            self::logKeyna('voice_in_meta ' . $e->getMessage());
            return $empty;
        }
        $url = trim((string) (is_array($meta) ? ($meta['url'] ?? '') : ''));
        $mime = strtolower((string) (is_array($meta) ? ($meta['mime_type'] ?? ($audio['mime_type'] ?? '')) : ''));
        if ($url === '') {
            return $empty;
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return $empty;
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $token,
                'User-Agent: PaisibleFly',
            ),
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 8,
        ));
        $bin = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($bin) || $code >= 400 || strlen($bin) < 64) {
            self::logKeyna('voice_in_dl ' . $code);
            return $empty;
        }
        $ext = 'ogg';
        if (strpos($mime, 'mpeg') !== false || strpos($mime, 'mp3') !== false) {
            $ext = 'mp3';
        } elseif (strpos($mime, 'mp4') !== false || strpos($mime, 'aac') !== false || strpos($mime, 'm4a') !== false) {
            $ext = 'm4a';
        }
        $dir = dirname(__DIR__) . '/generated/wa-voices';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        try {
            $name = bin2hex(random_bytes(8)) . '.' . $ext;
        } catch (Throwable $eName) {
            $name = substr(md5($mediaId . microtime(true)), 0, 16) . '.' . $ext;
        }
        $path = $dir . '/' . $name;
        if (@file_put_contents($path, $bin, LOCK_EX) === false) {
            return $empty;
        }
        $text = '';
        $trFile = __DIR__ . '/PfChatTranscribe.php';
        if (is_file($trFile)) {
            require_once $trFile;
            if (class_exists('PfChatTranscribe', false) && method_exists('PfChatTranscribe', 'transcribeFile')) {
                try {
                    $stt = PfChatTranscribe::transcribeFile($path, 'fr', $cfg);
                    if (!empty($stt['ok'])) {
                        $text = trim((string) ($stt['text'] ?? ''));
                    }
                } catch (Throwable $eStt) {
                    self::logKeyna('voice_in_stt ' . $eStt->getMessage());
                }
            }
        }
        return array('file' => $name, 'text' => $text);
    }

    /**
     * Télécharge un média Cloud (image / vidéo / document) vers generated/wa-voices.
     *
     * @return array{file:string,path:string,mime:string,name:string}
     */
    private static function saveInboundCloudMedia(array $msg, string $type): array
    {
        $empty = array('file' => '', 'path' => '', 'mime' => '', 'name' => '');
        $block = is_array($msg[$type] ?? null) ? $msg[$type] : array();
        $mediaId = trim((string) ($block['id'] ?? ''));
        if ($mediaId === '') {
            return $empty;
        }
        $token = trim((string) (self::loadStore()['access_token'] ?? ''));
        if ($token === '') {
            return $empty;
        }
        try {
            $meta = self::graphGet('/' . rawurlencode($mediaId), array(), $token);
        } catch (Throwable $e) {
            self::logKeyna('media_in_meta ' . $e->getMessage());
            return $empty;
        }
        $url = trim((string) (is_array($meta) ? ($meta['url'] ?? '') : ''));
        $mime = strtolower((string) (is_array($meta) ? ($meta['mime_type'] ?? ($block['mime_type'] ?? '')) : ''));
        $orig = basename((string) ($block['filename'] ?? $type));
        if ($url === '') {
            return $empty;
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return $empty;
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $token,
                'User-Agent: PaisibleFly',
            ),
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 8,
        ));
        $bin = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($bin) || $code >= 400 || strlen($bin) < 32) {
            self::logKeyna('media_in_dl ' . $code . ' ' . $type);
            return $empty;
        }
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        if ($ext === '' || strlen($ext) > 5 || $ext === 'bin') {
            if (strpos($mime, 'jpeg') !== false || strpos($mime, 'jpg') !== false) {
                $ext = 'jpg';
            } elseif (strpos($mime, 'png') !== false) {
                $ext = 'png';
            } elseif (strpos($mime, 'webp') !== false) {
                $ext = 'webp';
            } elseif (strpos($mime, 'pdf') !== false) {
                $ext = 'pdf';
            } elseif (strpos($mime, 'mp4') !== false) {
                $ext = 'mp4';
            } elseif (strpos($mime, 'mpeg') !== false || strpos($mime, 'mp3') !== false) {
                $ext = 'mp3';
            } elseif (strpos($mime, 'ogg') !== false || strpos($mime, 'opus') !== false) {
                $ext = 'ogg';
            } elseif (strpos($mime, 'm4a') !== false || strpos($mime, 'mp4a') !== false) {
                $ext = 'm4a';
            } elseif (strpos($mime, 'word') !== false || strpos($mime, 'officedocument.word') !== false) {
                $ext = 'docx';
            } else {
                $sniffExt = '';
                if (strncmp($bin, '%PDF', 4) === 0) {
                    $sniffExt = 'pdf';
                } elseif (strlen($bin) >= 3 && ord($bin[0]) === 0xFF && ord($bin[1]) === 0xD8) {
                    $sniffExt = 'jpg';
                } elseif (strncmp($bin, "\x89PNG", 4) === 0) {
                    $sniffExt = 'png';
                } elseif (strncmp($bin, 'ID3', 3) === 0) {
                    $sniffExt = 'mp3';
                } elseif (strncmp($bin, 'OggS', 4) === 0) {
                    $sniffExt = 'ogg';
                } elseif (strlen($bin) >= 12 && substr($bin, 4, 4) === 'ftyp') {
                    $sniffExt = 'mp4';
                } elseif (strncmp($bin, 'PK', 2) === 0) {
                    $sniffExt = 'docx';
                }
                $ext = $sniffExt !== '' ? $sniffExt : (($type === 'image' || $type === 'sticker') ? 'jpg' : (($type === 'video') ? 'mp4' : 'bin'));
            }
        }
        $dir = dirname(__DIR__) . '/generated/wa-voices';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        try {
            $name = bin2hex(random_bytes(8)) . '.' . preg_replace('/[^a-z0-9]/', '', $ext);
        } catch (Throwable $eName) {
            $name = substr(md5($mediaId . microtime(true)), 0, 16) . '.' . preg_replace('/[^a-z0-9]/', '', $ext);
        }
        $path = $dir . '/' . $name;
        if (@file_put_contents($path, $bin, LOCK_EX) === false) {
            return $empty;
        }
        return array('file' => $name, 'path' => $path, 'mime' => $mime, 'name' => $orig !== '' ? $orig : $name);
    }

    /** Photo dossier (cache 15 min) à partir de l’annuaire SMS : téléphone → code. */
    private static function dossierPhotoFromIndex(string $wa, $cfg = null): string
    {
        $wa = preg_replace('/\D+/', '', $wa) ?: '';
        if (strlen($wa) < 8) {
            return '';
        }
        $tail = substr($wa, -9);
        $index = self::phonePhotoIndex($cfg);
        if (isset($index[$wa])) {
            return (string) $index[$wa];
        }
        return isset($index[$tail]) ? (string) $index[$tail] : '';
    }

    /** @return array<string,string> */
    private static function phonePhotoIndex($cfg = null): array
    {
        static $mem = null;
        if (is_array($mem)) {
            return $mem;
        }
        $cacheFile = dirname(__DIR__) . '/generated/wa-photo-index.json';
        if (is_file($cacheFile) && (time() - (int) @filemtime($cacheFile)) < 900) {
            $raw = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($raw)) {
                $mem = $raw;
                return $mem;
            }
        }
        $mem = array();
        $file = __DIR__ . '/PfSmsBlocContacts.php';
        if (!is_file($file)) {
            return $mem;
        }
        try {
            require_once $file;
            if (!class_exists('PfSmsBlocContacts', false) || !method_exists('PfSmsBlocContacts', 'collectDirectory')) {
                return $mem;
            }
            $dir = PfSmsBlocContacts::collectDirectory(is_array($cfg) ? $cfg : null);
            $rows = is_array($dir['contacts'] ?? null) ? $dir['contacts'] : array();
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $tel = preg_replace('/\D+/', '', (string) ($row['telephone'] ?? '')) ?: '';
                $code = trim((string) ($row['code'] ?? ($row['dossier'] ?? '')));
                if (strlen($tel) < 8 || $code === '' || !preg_match('/^[A-Za-z]{1,4}-?\d/', $code)) {
                    continue;
                }
                $url = '/api/photo-dossier.php?dossier=' . rawurlencode($code);
                $mem[$tel] = $url;
                $mem[substr($tel, -9)] = $url;
            }
        } catch (Throwable $e) {
            $mem = array();
        }
        $dirPath = dirname($cacheFile);
        if (!is_dir($dirPath)) {
            @mkdir($dirPath, 0775, true);
        }
        @file_put_contents($cacheFile, json_encode($mem), LOCK_EX);
        return $mem;
    }

    /**
     * Recrée le vocal d’une note Keyna déjà envoyée (le fichier d’origine n’est plus là).
     *
     * @return array{success:bool,url?:string,message?:string}
     */
    public static function speakStoredVoice(string $waId, string $createdAt, $cfg = null): array
    {
        $waId = preg_replace('/\D+/', '', $waId) ?: '';
        $createdAt = trim($createdAt);
        if ($waId === '' || $createdAt === '') {
            return array('success' => false, 'message' => 'Note vocale introuvable.');
        }
        $box = self::loadInbox();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $text = '';
        $prev = '';
        foreach ($msgs as $m) {
            if (!is_array($m)) {
                continue;
            }
            $peer = (string) ($m['direction'] ?? '') === 'in'
                ? (string) ($m['from'] ?? '')
                : (string) ($m['to'] ?? '');
            if (preg_replace('/\D+/', '', $peer) !== $waId) {
                continue;
            }
            $body = trim((string) ($m['body'] ?? ''));
            $isVoice = (string) ($m['media_kind'] ?? '') === 'audio'
                || (bool) preg_match('/^\[(?:média\s+)?(?:audio|note vocale keyna)\]$/iu', $body);
            if ((string) ($m['direction'] ?? '') === 'out' && !$isVoice && $body !== '') {
                $prev = $body;
            }
            if ($isVoice && (string) ($m['created_at'] ?? '') === $createdAt) {
                $file = basename((string) ($m['media_file'] ?? ''));
                if ($file !== '' && is_file(dirname(__DIR__) . '/generated/wa-voices/' . $file)) {
                    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/admin.php');
                    return array('success' => true, 'url' => $script . '?ajax=whatsapp_voice&f=' . rawurlencode($file));
                }
                $text = $prev;
                break;
            }
        }
        $text = trim(preg_replace('/\s*\[Note vocale Keyna\]\s*/iu', '', $text));
        if ($text === '') {
            return array('success' => false, 'message' => 'Aucun texte à lire pour cette note.');
        }
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return array('success' => false, 'message' => 'Lecture vocale indisponible.');
        }
        require_once __DIR__ . '/PfUnipile.php';
        $hash = md5($text);
        $name = $hash . '.mp3';
        $path = dirname(__DIR__) . '/generated/wa-voices/' . $name;
        if (!is_file($path)) {
            $tts = PfUnipile::synthesizeSpeech($text, $cfg, 'pub', 'mp3');
            if (empty($tts['ok']) || empty($tts['path']) || !is_file((string) $tts['path'])) {
                return array('success' => false, 'message' => 'Impossible de lire le vocal.');
            }
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (!@copy((string) $tts['path'], $path)) {
                return array('success' => false, 'message' => 'Impossible d’enregistrer le vocal.');
            }
            @unlink((string) $tts['path']);
        }
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/admin.php');
        return array('success' => true, 'url' => $script . '?ajax=whatsapp_voice&f=' . rawurlencode($name));
    }

    private static function dossierPhotoForPhone(string $wa, $cfg = null): string
    {
        static $cache = array();
        $tail = substr($wa, -9);
        if ($tail === '' || isset($cache[$tail])) {
            return (string) ($cache[$tail] ?? '');
        }
        $cache[$tail] = '';
        $file = __DIR__ . '/PfDossierContact.php';
        if (!is_file($file)) {
            return '';
        }
        try {
            require_once $file;
            if (!class_exists('PfDossierContact', false) || !method_exists('PfDossierContact', 'search')) {
                return '';
            }
            $hit = PfDossierContact::search($wa, is_array($cfg) ? $cfg : null, 4);
            $rows = array();
            if (is_array($hit['results'] ?? null)) {
                $rows = $hit['results'];
            } elseif (is_array($hit)) {
                $rows = $hit;
            }
            foreach ($rows as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $code = trim((string) ($r['code'] ?? ''));
                $tel = preg_replace('/\D+/', '', (string) ($r['telephone'] ?? '')) ?: '';
                if ($code === '' || strlen($tel) < 8 || substr($tel, -9) !== $tail) {
                    continue;
                }
                $cache[$tail] = '/api/photo-dossier.php?dossier=' . rawurlencode($code);
                return $cache[$tail];
            }
        } catch (Throwable $e) {
            $cache[$tail] = '';
        }
        return '';
    }

    /**
     * Abonne l’app Meta et chaque WABA (numéros de l’app + numéros saisis dans Intégration).
     *
     * @return array<string,mixed>
     */
    public static function ensureReception($cfg = null): array
    {
        $s = self::loadStore();
        $token = trim((string) ($s['access_token'] ?? ''));
        $manual = self::publicPhones($s);
        $force = !empty($cfg['force_refresh_phones']) || (isset($_POST['force']) && (string) $_POST['force'] === '1');
        $stamp = dirname(__DIR__) . '/generated/whatsapp-meta-sub.at';
        if (!$force && is_file($stamp) && (time() - (int) @filemtime($stamp)) < 180) {
            return array(
                'success' => true,
                'cached' => true,
                'phones' => count($manual),
                'phone_list' => $manual,
                'message' => count($manual) . ' numéro(s) déjà écoutés.',
            );
        }
        $byId = array();
        foreach ($manual as $p) {
            $id = trim((string) ($p['id'] ?? ''));
            if ($id !== '') {
                $byId[$id] = $p;
            }
        }
        $err = '';
        if ($token !== '') {
            try {
                $pack = self::collectPhones($token, $s);
                foreach ($pack['phones'] as $p) {
                    if (!is_array($p)) {
                        continue;
                    }
                    $id = trim((string) ($p['id'] ?? ''));
                    if ($id === '') {
                        continue;
                    }
                    $byId[$id] = $p;
                }
                if (!$pack['phones'] && $pack['error'] !== '') {
                    $err = (string) $pack['error'];
                }
            } catch (Throwable $e) {
                $err = $e->getMessage();
            }
            $wabas = array();
            foreach ($byId as $p) {
                $wid = trim((string) ($p['waba_id'] ?? ''));
                if ($wid !== '') {
                    $wabas[$wid] = true;
                }
            }
            if (trim((string) ($s['waba_id'] ?? '')) !== '') {
                $wabas[(string) $s['waba_id']] = true;
            }
            foreach (array_keys($wabas) as $wid) {
                self::subscribeApp((string) $wid, $token);
            }
        }
        $phones = self::withoutDisconnected(self::sortAgencyPhones(array_values($byId)), $s);
        $byDisplay = is_array($s['phone_ids_by_display'] ?? null) ? $s['phone_ids_by_display'] : array();
        foreach ($phones as $p) {
            if (!is_array($p)) {
                continue;
            }
            $d = preg_replace('/\D+/', '', (string) ($p['display'] ?? '')) ?: '';
            $pid = preg_replace('/\D+/', '', (string) ($p['id'] ?? '')) ?: '';
            if ($d !== '' && $pid !== '') {
                $byDisplay[$d] = $pid;
            }
        }
        $s['phone_ids_by_display'] = $byDisplay;
        $keepLive = trim((string) ($s['phone_live_id'] ?? ''));
        $keepTest = trim((string) ($s['phone_test_id'] ?? ''));
        if ($phones) {
            $s['phones'] = $phones;
            foreach ($phones as $p) {
                if (($p['kind'] ?? '') === 'test') {
                    if ($keepTest === '') {
                        $s['phone_test_id'] = (string) $p['id'];
                    }
                    if (trim((string) ($p['display'] ?? '')) !== '') {
                        $s['phone_test_display'] = (string) $p['display'];
                    }
                }
            }
            /* Numéro lié = toujours le système +1 206-336-3620 (pas le +243). */
            $s['phone_number_id'] = '1318075988064309';
            $s['display_phone'] = '12063363620';
            $s['phone_live_id'] = '1318075988064309';
            $s['phone_live_display'] = '12063363620';
            $s['keyna'] = true;
            self::saveStore($s);
        }
        $appOk = self::registerAppWebhook(self::loadStore());
        $dir = dirname($stamp);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if ($phones || $appOk) {
            @file_put_contents($stamp, date('c'));
        }
        $list = self::publicPhones(self::loadStore());
        $n = count($list);
        return array(
            'success' => true,
            'phones' => $n,
            'phone_list' => $list,
            'webhook' => $appOk,
            'error' => $err,
            'page_name' => (string) (self::loadStore()['page_name'] ?? ''),
            'message' => $n
                ? ($n . ' numéro(s) du portefeuille / page Facebook. Keyna répond sur chacun.')
                : 'Aucun numéro trouvé. Collez les Phone number ID ou vérifiez le jeton System User.',
        );
    }

    /**
     * Relances Keyna (cron) : texte + boutons interactifs (réponse / CTA).
     *
     * @param list<array<string,mixed>> $uiButtons
     * @return array{ok:bool,error:string}
     */
    public static function sendAutomationMessage(string $to, string $text, array $uiButtons = array(), $cfg = null, string $fromPhoneId = ''): array
    {
        $to = preg_replace('/\D+/', '', $to) ?: trim($to);
        $text = trim($text);
        if ($to === '' || $text === '') {
            return array('ok' => false, 'error' => 'empty');
        }
        $store = self::loadStore();
        $hint = preg_replace('/\D+/', '', $fromPhoneId) ?: '';
        if ($hint === '12063363900' || substr($hint, -10) === '2063363900') {
            $from = self::pageCloudId($store);
        } elseif ($hint === '12063363620' || substr($hint, -10) === '2063363620' || $hint === '1318075988064309') {
            $from = '1318075988064309';
        } else {
            $from = $hint !== '' ? self::canonicalPhoneId($hint, '', $store) : self::canonicalPhoneId('', '', $store);
        }
        if ($from === '') {
            $from = '1318075988064309';
        }
        if ($from === '') {
            return array('ok' => false, 'error' => 'no_phone_id');
        }
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'moveUrlsIntoInteractiveButtons')) {
            $moved = PfAgentAi::moveUrlsIntoInteractiveButtons($text, array('buttons' => $uiButtons));
            $text = (string) ($moved['reply'] ?? $text);
            $uiButtons = is_array($moved['ui']['buttons'] ?? null) ? $moved['ui']['buttons'] : $uiButtons;
        }
        $replyButtons = self::replyButtonsFromUi($uiButtons);
        $linkButtons = self::linkButtonsFromReply($text, $uiButtons);
        $text = self::stripButtonUrls($text, $linkButtons);
        $text = preg_replace('#https?://[^\s<>"\']+#iu', '', $text) ?? $text;
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text));
        return self::deliver($to, $text, $cfg, $from, $linkButtons, $text, 'ai', $replyButtons, array(), '');
    }

    public static function sendText(string $to, string $text, $cfg = null, string $fromPhoneId = ''): array
    {
        $s = self::loadStore();
        $phoneId = trim($fromPhoneId) !== '' ? trim($fromPhoneId) : trim((string) ($s['phone_number_id'] ?? ''));
        if ($phoneId === '') {
            $phoneId = '1318075988064309';
        }
        if (self::isAccountId($phoneId)) {
            $phoneId = '1318075988064309';
        }
        if ($phoneId === '12063363900') {
            $alt = self::pageCloudId($s);
            if (self::isPageCloudId($alt)) {
                $phoneId = $alt;
            } else {
                return array(
                    'ok' => false,
                    'error' => 'Le numéro de la page 12063363900 n’a pas encore de Phone number ID Cloud. Cliquez Actualiser. La réponse partira de ce numéro, pas du principal.',
                );
            }
        }
        $token = trim((string) ($s['access_token'] ?? ''));
        $token = preg_replace('/^Bearer\s+/i', '', $token) ?? $token;
        $token = preg_replace('/\s+/', '', $token) ?? $token;
        $to = preg_replace('/\D+/', '', $to) ?: '';
        $text = trim($text);
        if ($phoneId === '' || $token === '' || $to === '' || $text === '') {
            return array('ok' => false, 'error' => 'Meta non connecté ou destinataire vide.');
        }
        try {
            $res = self::graphPost('/' . $phoneId . '/messages', array(
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'text',
                'text' => array('preview_url' => true, 'body' => $text),
            ), $token);
        } catch (Throwable $eSend) {
            $rawErr = $eSend->getMessage();
            self::logKeyna('send_fail to=' . $to . ' phone=' . $phoneId . ' ' . $rawErr);
            if (($phoneId === '1318075988064309' || $phoneId === '991454144062564') && self::isRegisterError($rawErr)) {
                if (self::registerCloudLine($phoneId, $token, $s)) {
                    try {
                        $res = self::graphPost('/' . $phoneId . '/messages', array(
                            'messaging_product' => 'whatsapp',
                            'recipient_type' => 'individual',
                            'to' => $to,
                            'type' => 'text',
                            'text' => array('preview_url' => true, 'body' => $text),
                        ), $token);
                        if (!empty($res['messages'][0]['id'])) {
                            self::logKeyna('send_ok_after_register to=' . $to . ' phone=' . $phoneId);
                            self::storeMessage($to, (string) ($s['display_phone'] ?? 'Paisible Fly'), $text, 'out', array(), array(
                                'phone_number_id' => $phoneId,
                                'line_display' => self::lineLabel($phoneId),
                                'id' => (string) ($res['messages'][0]['id'] ?? ''),
                                'actor' => self::$outActor,
                            ));
                            return array('ok' => true, 'response' => $res);
                        }
                    } catch (Throwable $eRetry) {
                        $rawErr = $eRetry->getMessage();
                        self::logKeyna('send_fail_after_register to=' . $to . ' ' . $rawErr);
                    }
                }
            }
            /* Hors fenêtre 24 h → modèle Meta (sinon le client ne reçoit rien). */
            if (self::isReengageError($rawErr)) {
                $tpl = self::sendReengageTemplate($to, $phoneId, $token, $text);
                if (!empty($tpl['ok'])) {
                    return $tpl;
                }
                return array(
                    'ok' => false,
                    'error' => '131047 : fenêtre 24 h fermée. Envoyez un modèle WhatsApp approuvé, ou demandez au client de réécrire.',
                );
            }
            return array('ok' => false, 'error' => self::humanSendError($rawErr, $phoneId, $token));
        }
        $ok = !empty($res['messages'][0]['id']);
        if ($ok) {
            self::logKeyna('send_ok to=' . $to . ' phone=' . $phoneId);
            self::storeMessage($to, (string) ($s['display_phone'] ?? 'Paisible Fly'), $text, 'out', array(), array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) ($res['messages'][0]['id'] ?? ''),
                'actor' => self::$outActor,
            ));
        }
        return array('ok' => $ok, 'response' => $res);
    }

    private static function isRegisterError(string $raw): bool
    {
        $low = strtolower($raw);
        return strpos($low, '133010') !== false
            || strpos($low, 'not registered') !== false
            || strpos($low, 'does not exist') !== false
            || strpos($low, 'does not support') !== false
            || strpos($low, 'missing permissions') !== false;
    }

    /** Enregistre la ligne Cloud, au plus une fois par jour (Meta bloque après trop d’essais). */
    private static function registerCloudLine(string $phoneId, string $token, array $store): bool
    {
        $phoneId = preg_replace('/\D+/', '', $phoneId) ?: '';
        if ($phoneId === '' || $token === '') {
            return false;
        }
        $stamp = dirname(__DIR__) . '/generated/wa-register-' . $phoneId . '.txt';
        if (is_file($stamp) && (time() - (int) @filemtime($stamp)) < 86400) {
            return false;
        }
        $dir = dirname($stamp);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($stamp, date('c'));
        $pin = preg_replace('/\D+/', '', (string) ($store['cloud_pin'] ?? '')) ?: '';
        if (strlen($pin) !== 6) {
            $pin = '000000';
        }
        try {
            self::graphPost('/' . $phoneId . '/register', array(
                'messaging_product' => 'whatsapp',
                'pin' => $pin,
            ), $token);
            self::logKeyna('register_ok ' . $phoneId);
            return true;
        } catch (Throwable $e) {
            self::logKeyna('register_fail ' . $phoneId . ' ' . $e->getMessage());
            return false;
        }
    }

    private static function isReengageError(string $raw): bool
    {
        $low = strtolower($raw);
        return strpos($low, '131047') !== false
            || strpos($low, 're-engagement') !== false
            || strpos($low, 'reengagement') !== false
            || (strpos($low, '24 hour') !== false && strpos($low, 'window') !== false);
    }

    /**
     * Code OTP via un modèle Meta déjà approuvé (AUTHENTICATION, sinon {{1}}).
     * @return array{ok:bool,error?:string,template?:string}
     */
    public static function sendOtpCode(string $to, string $code): array
    {
        $code = preg_replace('/\D+/', '', $code) ?: '';
        $to = self::otpPhone($to);
        if (strlen($code) < 4 || strlen($to) < 8) {
            return array('ok' => false, 'error' => 'Code ou numéro WhatsApp invalide.');
        }
        $route = self::outboundRoute($to);
        $to = $route['to'];
        $phoneId = $route['phone_id'];
        $token = $route['token'];
        $s = self::loadStore();
        if ($token === '') {
            return array('ok' => false, 'error' => 'WhatsApp Meta non connecté.');
        }
        if (self::otpPlainText($to, $code, $phoneId, $token)) {
            return array('ok' => true, 'template' => 'texte', 'line' => $phoneId);
        }
        $lib = dirname(__FILE__) . '/MetaTemplateManager.php';
        if (!is_file($lib)) {
            return array('ok' => false, 'error' => 'Liste des modèles Meta indisponible.');
        }
        require_once $lib;
        $pack = MetaTemplateManager::fetchTemplates(false);
        $rows = isset($pack['templates']) && is_array($pack['templates']) ? $pack['templates'] : array();
        $want = MetaTemplateManager::snakeName((string) ($s['otp_template'] ?? ''));
        $picked = array();
        $sawMarketing = false;
        foreach ($rows as $row) {
            if (!is_array($row) || strtoupper((string) ($row['status'] ?? '')) !== 'APPROVED') {
                continue;
            }
            if (self::templateNeedsMedia($row)) {
                continue;
            }
            $name = MetaTemplateManager::snakeName((string) ($row['name'] ?? ''));
            if ($name === '' || $name === 'validation_candidature') {
                continue;
            }
            $cat = strtoupper((string) ($row['category'] ?? ''));
            $body = (string) ($row['body'] ?? '');
            $canCarry = $cat === 'AUTHENTICATION' || preg_match('/\{\{\d+\}\}/', $body);
            if (!$canCarry) {
                continue;
            }
            if ($cat === 'MARKETING' && $name !== $want) {
                $sawMarketing = true;
                continue;
            }
            $score = 0;
            if ($want !== '' && $name === $want) {
                $score += 200;
            }
            if ($cat === 'AUTHENTICATION') {
                $score += 100;
            } elseif ($cat === 'UTILITY') {
                $score += 30;
            }
            if (preg_match('/otp|verif|code|auth/', $name)) {
                $score += 40;
            }
            $row['_score'] = $score;
            $picked[] = $row;
        }
        usort($picked, function ($a, $b) {
            return ((int) ($b['_score'] ?? 0)) <=> ((int) ($a['_score'] ?? 0));
        });
        if ($picked === array()) {
            $hint = $sawMarketing
                ? 'Le modèle approuvé est Marketing : WhatsApp confirme l’envoi mais ne livre pas le code. Approuvez un modèle Authentification avec {{1}}.'
                : 'Aucun modèle OTP approuvé. Il doit contenir {{1}} pour le code.';
            return array('ok' => false, 'error' => $hint);
        }
        $line = $phoneId;
        $lastErr = '';
        $sentName = '';
        $wamid = '';
        $tried = 0;
        foreach ($picked as $row) {
            if ($tried >= 3 || $wamid !== '') {
                break;
            }
            $tried++;
            $name = (string) ($row['name'] ?? '');
            $baseLang = self::otpLang((string) ($row['language'] ?? 'fr'));
            if ($name === '' || $baseLang === '') {
                continue;
            }
            $langs = array($baseLang);
            $components = self::otpTemplateComponents($row, $code);
            foreach ($langs as $lang) {
                $payload = array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'template',
                    'template' => array(
                        'name' => $name,
                        'language' => array('code' => $lang),
                        'components' => $components,
                    ),
                );
                if ($components === array()) {
                    unset($payload['template']['components']);
                }
                try {
                    $res = self::graphPost('/' . $line . '/messages', $payload, $token);
                } catch (Throwable $e) {
                    $lastErr = $e->getMessage();
                    self::logKeyna('otp_tpl_try ' . $name . '/' . $lang . ' line=' . $line . ' ' . $lastErr);
                    $low = strtolower($lastErr);
                    if (strpos($low, '132001') !== false || strpos($low, 'does not exist') !== false || strpos($low, 'translation') !== false) {
                        foreach (array('fr', 'fr_FR', 'en_US') as $alt) {
                            if ($alt === $lang) {
                                continue;
                            }
                            $payload['template']['language']['code'] = $alt;
                            try {
                                $res = self::graphPost('/' . $line . '/messages', $payload, $token);
                                $lastErr = '';
                                break;
                            } catch (Throwable $e2) {
                                $lastErr = $e2->getMessage();
                                self::logKeyna('otp_tpl_try ' . $name . '/' . $alt . ' line=' . $line . ' ' . $lastErr);
                                $res = array();
                            }
                        }
                    } else {
                        $res = array();
                    }
                }
                $wamid = (string) ($res['messages'][0]['id'] ?? '');
                if ($wamid !== '') {
                    $sentName = $name;
                    self::logKeyna('otp_tpl_ok to=' . $to . ' tpl=' . $name . ' line=' . $line . ' mid=' . substr($wamid, 0, 36));
                    self::storeMessage($to, '12063363620', 'Code de vérification WhatsApp.', 'out', array(), array(
                        'phone_number_id' => $line,
                        'id' => $wamid,
                        'actor' => 'otp',
                    ));
                }
                break;
            }
        }
        $textOk = self::otpPlainText($to, $code, $line, $token);
        if ($wamid !== '') {
            $blocked = self::otpDeliveryBlock($wamid);
            if ($blocked !== '' && !$textOk) {
                return array('ok' => false, 'error' => $blocked);
            }
            return array('ok' => true, 'template' => $sentName, 'line' => $line);
        }
        if ($textOk) {
            return array('ok' => true, 'template' => 'texte', 'line' => $line);
        }
        return array('ok' => false, 'error' => self::otpHumanError($lastErr));
    }

    /** Meta dit souvent « envoyé » puis refuse la livraison (131042). */
    private static function otpDeliveryBlock(string $wamid): string
    {
        $path = dirname(__DIR__) . '/generated/whatsapp-meta-keyna.log';
        $needle = substr($wamid, 0, 24);
        if ($needle === '') {
            return '';
        }
        for ($i = 0; $i < 4; $i++) {
            usleep(400000);
            $raw = @file_get_contents($path);
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            $tail = substr($raw, -12000);
            $pos = strrpos($tail, $needle);
            if ($pos === false) {
                continue;
            }
            $slice = substr($tail, max(0, $pos - 80), 400);
            if (stripos($slice, 'failed') === false && strpos($slice, '131042') === false) {
                continue;
            }
            if (strpos($slice, '131042') !== false || stripos($slice, 'eligibility') !== false) {
                return 'WhatsApp accepte le modèle puis ne le livre pas : ajoutez un moyen de paiement dans WhatsApp Manager, rubrique Facturation.';
            }
            return 'WhatsApp a refusé de livrer le code. ' . trim(preg_replace('/\s+/', ' ', $slice));
        }
        return '';
    }

    private static function otpHumanError(string $err): string
    {
        $err = trim($err);
        if ($err === '') {
            return 'Envoi du modèle OTP impossible.';
        }
        if (strpos($err, '131042') !== false || stripos($err, 'eligibility') !== false) {
            return 'WhatsApp bloque le modèle : ajoutez un moyen de paiement dans WhatsApp Manager, rubrique Facturation.';
        }
        if (strpos($err, '131026') !== false) {
            return 'Ce numéro n’a pas WhatsApp, ou il n’est pas joignable.';
        }
        if (strpos($err, '131047') !== false) {
            return 'Hors délai de 24 h : le modèle approuvé doit partir, et Meta l’a refusé. ' . $err;
        }
        return $err;
    }

    /** 0XXXXXXXXX → 243XXXXXXXXX, comme les autres envois WhatsApp. */
    private static function otpPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }
        if (preg_match('/^2430(\d{9})$/', $digits, $m)) {
            $digits = '243' . $m[1];
        } elseif (isset($digits[0]) && $digits[0] === '0') {
            $digits = '243' . substr($digits, 1);
        } elseif (strlen($digits) === 9) {
            $digits = '243' . $digits;
        }
        return $digits;
    }

    private static function otpLang(string $lang): string
    {
        $lang = trim($lang);
        if ($lang === '') {
            return '';
        }
        if (strpos($lang, '_') !== false) {
            $bits = explode('_', $lang, 2);
            return strtolower($bits[0]) . '_' . strtoupper($bits[1]);
        }
        return strtolower($lang);
    }

    /** 647209 → 647-209. La vérification continue d’accepter les 6 chiffres. */
    public static function otpShown(string $code): string
    {
        $code = preg_replace('/\D+/', '', $code) ?: '';
        if (strlen($code) === 6) {
            return substr($code, 0, 3) . '-' . substr($code, 3, 3);
        }
        return $code;
    }

    /** Phrase courte. Le code, Paisible Fly, 5 minutes et l’avertissement restent. La tournure change. */
    public static function otpLoginText(string $code): string
    {
        $shown = self::otpShown($code);
        $pick = static function (array $lines): string {
            return $lines[random_int(0, count($lines) - 1)];
        };
        $lead = $pick(array(
            $shown . ', est votre code de vérification Paisible Fly.',
            $shown . ' est votre code de vérification Paisible Fly.',
            'Votre code de vérification Paisible Fly est ' . $shown . '.',
            $shown . ' : c’est votre code de vérification Paisible Fly.',
            'Le code de vérification Paisible Fly est ' . $shown . '.',
        ));
        $delay = $pick(array(
            'Il expire dans 5 minutes.',
            'Ce code expire dans 5 minutes.',
            'Il reste valable 5 minutes.',
            'Sa validité est de 5 minutes.',
        ));
        $keep = $pick(array(
            'Ne le partagez pas.',
            'Ne le communiquez à personne.',
            'Gardez-le pour vous.',
            'Ne le transmettez à personne.',
        ));
        return $lead . ' ' . $delay . ' ' . $keep;
    }

    /**
     * Ligne des envois automatiques : discussion déjà ouverte, sinon +1 206 336 3900.
     *
     * @return array{to:string,phone_id:string,token:string}
     */
    public static function outboundRoute(string $to): array
    {
        $to = preg_replace('/\D+/', '', $to) ?: '';
        $store = self::loadStore();
        $token = trim((string) ($store['access_token'] ?? ''));
        $token = preg_replace('/^Bearer\s+/i', '', $token) ?? $token;
        $token = preg_replace('/\s+/', '', $token) ?? $token;
        $phoneId = '991454144062564';
        if ($to !== '') {
            $box = self::loadInbox();
            foreach ((array) ($box['conversations'] ?? array()) as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $wa = preg_replace('/\D+/', '', (string) ($c['wa_id'] ?? '')) ?: '';
                if ($wa === '') {
                    continue;
                }
                if (!self::sameWhatsAppSubscriber($wa, $to)) {
                    continue;
                }
                $pid = trim((string) ($c['phone_number_id'] ?? ''));
                if ($pid !== '') {
                    $phoneId = $pid;
                }
                $to = $wa;
                break;
            }
        }
        return array('to' => $to, 'phone_id' => $phoneId, 'token' => $token);
    }

    /** Même personne : numéro identique, ou forme locale RDC (0 / 9 chiffres / 243). Pas les 9 derniers chiffres d’un autre pays. */
    private static function sameWhatsAppSubscriber(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        return self::foldRdcSubscriber($a) === self::foldRdcSubscriber($b);
    }

    private static function foldRdcSubscriber(string $digits): string
    {
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }
        if (preg_match('/^2430(\d{9})$/', $digits, $m)) {
            return '243' . $m[1];
        }
        if (strlen($digits) === 10 && isset($digits[0]) && $digits[0] === '0') {
            return '243' . substr($digits, 1);
        }
        if (strlen($digits) === 9) {
            return '243' . $digits;
        }
        if (strpos($digits, '243') === 0 && strlen($digits) === 12) {
            return $digits;
        }
        return $digits;
    }

    /** Phrase courte sur la ligne qui livre déjà les messages automatiques. */
    private static function otpPlainText(string $to, string $code, string $line, string $token): bool
    {
        $text = self::otpLoginText($code);
        try {
            $res = self::graphPost('/' . $line . '/messages', array(
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'text',
                'text' => array('preview_url' => false, 'body' => $text),
            ), $token);
        } catch (Throwable $e) {
            self::logKeyna('otp_text_skip line=' . $line . ' ' . $e->getMessage());
            return false;
        }
        $mid = trim((string) ($res['messages'][0]['id'] ?? ''));
        if ($mid === '') {
            return false;
        }
        self::storeMessage($to, self::lineLabel($line), $text, 'out', array(), array(
            'phone_number_id' => $line,
            'line_display' => self::lineLabel($line),
            'id' => $mid,
            'actor' => 'otp',
        ));
        return true;
    }

    /** Corps + bouton « copier le code » exigés par un modèle OTP approuvé. */
    private static function otpTemplateComponents(array $row, string $code): array
    {
        $body = (string) ($row['body'] ?? '');
        if ($body === '' && class_exists('MetaTemplateManager', false)) {
            $body = MetaTemplateManager::bodyText($row);
        }
        $need = 0;
        if (preg_match_all('/\{\{(\d+)\}\}/', $body, $m) && !empty($m[1])) {
            foreach ($m[1] as $n) {
                $need = max($need, (int) $n);
            }
        }
        $cat = strtoupper((string) ($row['category'] ?? ''));
        if ($need < 1 && $cat === 'AUTHENTICATION') {
            $need = 1;
        }
        $comps = array();
        if ($need > 0) {
            $fill = array(self::otpShown($code), '5', 'Paisible Fly');
            $params = array();
            for ($i = 0; $i < $need; $i++) {
                $params[] = array('type' => 'text', 'text' => $fill[$i] ?? $code);
            }
            $comps[] = array('type' => 'body', 'parameters' => $params);
        }
        $buttons = array();
        foreach ((isset($row['components']) && is_array($row['components'])) ? $row['components'] : array() as $comp) {
            if (!is_array($comp) || strtoupper((string) ($comp['type'] ?? '')) !== 'BUTTONS') {
                continue;
            }
            $buttons = isset($comp['buttons']) && is_array($comp['buttons']) ? $comp['buttons'] : array();
        }
        $idx = 0;
        $addedBtn = false;
        foreach ($buttons as $btn) {
            if (!is_array($btn)) {
                $idx++;
                continue;
            }
            $type = strtoupper((string) ($btn['type'] ?? ''));
            $url = (string) ($btn['url'] ?? '');
            $needs = $type === 'OTP' || $type === 'COPY_CODE' || ($type === 'URL' && strpos($url, '{{') !== false);
            if ($needs) {
                $comps[] = array(
                    'type' => 'button',
                    'sub_type' => 'url',
                    'index' => (string) $idx,
                    'parameters' => array(array('type' => 'text', 'text' => $code)),
                );
                $addedBtn = true;
            }
            $idx++;
        }
        if (!$addedBtn && $cat === 'AUTHENTICATION') {
            $comps[] = array(
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => array(array('type' => 'text', 'text' => $code)),
            );
        }
        return $comps;
    }

    /**
     * Modèle Meta pour rouvrir la conversation (erreur 131047).
     * @return array{ok:bool,error?:string,response?:mixed}
     */
    private static function sendReengageTemplate(string $to, string $phoneId, string $token, string $fallbackText = ''): array
    {
        $s = self::loadStore();
        $configured = trim((string) ($s['reengage_template'] ?? ($s['template_hello'] ?? '')));
        $approved = array();
        $lib = dirname(__FILE__) . '/MetaTemplateManager.php';
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('MetaTemplateManager', false)) {
                $pack = MetaTemplateManager::fetchTemplates(false);
                foreach ((isset($pack['templates']) && is_array($pack['templates'])) ? $pack['templates'] : array() as $row) {
                    if (!is_array($row) || strtoupper((string) ($row['status'] ?? '')) !== 'APPROVED') {
                        continue;
                    }
                    $approved[] = $row;
                }
            }
        }
        $want = $configured !== '' ? MetaTemplateManager::snakeName($configured) : '';
        $picked = array();
        if ($want !== '') {
            foreach ($approved as $row) {
                if (MetaTemplateManager::snakeName((string) ($row['name'] ?? '')) === $want) {
                    $picked[] = $row;
                }
            }
        }
        if ($picked === array()) {
            foreach ($approved as $row) {
                $n = MetaTemplateManager::snakeName((string) ($row['name'] ?? ''));
                if (preg_match('/hello|bonjour|reprise|keyna|accueil/', $n)) {
                    $picked[] = $row;
                }
            }
        }
        if ($picked === array()) {
            $picked = $approved;
        }
        $lastErr = '';
        foreach ($picked as $row) {
            $name = (string) ($row['name'] ?? '');
            $lang = trim((string) ($row['language'] ?? 'fr'));
            if ($name === '' || $lang === '' || self::templateNeedsMedia($row)) {
                continue;
            }
            $fills = array('');
            if (trim($fallbackText) !== '') {
                array_unshift($fills, $fallbackText);
            }
            $res = array();
            $sentThis = false;
            foreach ($fills as $fill) {
                $payload = array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'template',
                    'template' => array(
                        'name' => $name,
                        'language' => array('code' => $lang),
                        'components' => self::reengageComponents($row, $fill),
                    ),
                );
                if ($payload['template']['components'] === array()) {
                    unset($payload['template']['components']);
                }
                try {
                    $res = self::graphPost('/' . $phoneId . '/messages', $payload, $token);
                    $sentThis = true;
                    break;
                } catch (Throwable $e) {
                    $lastErr = $e->getMessage();
                    self::logKeyna('reengage_tpl_try ' . $name . '/' . $lang . ' ' . $lastErr);
                    $res = array();
                }
            }
            if (!$sentThis) {
                continue;
            }
            $wamid = (string) ($res['messages'][0]['id'] ?? '');
            if ($wamid === '') {
                continue;
            }
            $body = 'Modèle WhatsApp « ' . $name . ' » envoyé. '
                . 'Dès que le client répond, Keyna pourra écrire librement.';
            if ($fallbackText !== '') {
                $body .= "\n\n(Réponse prévue : " . self::clipForLog($fallbackText, 120) . ')';
            }
            self::logKeyna('reengage_tpl_ok to=' . $to . ' tpl=' . $name . '/' . $lang);
            self::storeMessage($to, (string) ($s['display_phone'] ?? 'Paisible Fly'), $body, 'out', array(), array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => $wamid,
                'actor' => 'ai',
            ));
            return array('ok' => true, 'response' => $res, 'template' => $name);
        }
        self::logKeyna('reengage_tpl_fail to=' . $to . ' ' . $lastErr);
        return array('ok' => false, 'error' => $lastErr !== '' ? $lastErr : 'Aucun modèle Meta approuvé envoyable.');
    }

    /** Un en-tête image ou PDF exige un fichier : on ne l’envoie pas à vide. */
    private static function templateNeedsMedia(array $row): bool
    {
        $comps = isset($row['components']) && is_array($row['components']) ? $row['components'] : array();
        foreach ($comps as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            if (strtoupper((string) ($comp['type'] ?? '')) !== 'HEADER') {
                continue;
            }
            $fmt = strtoupper((string) ($comp['format'] ?? ''));
            if ($fmt === 'IMAGE' || $fmt === 'DOCUMENT' || $fmt === 'VIDEO') {
                return true;
            }
        }
        return false;
    }

    /** Variables {{n}} exigées par un modèle déjà approuvé. */
    private static function reengageComponents(array $row, string $first = ''): array
    {
        $body = (string) ($row['body'] ?? '');
        if ($body === '' && class_exists('MetaTemplateManager', false)) {
            $body = MetaTemplateManager::bodyText($row);
        }
        $need = 0;
        if (preg_match_all('/\{\{(\d+)\}\}/', $body, $m) && !empty($m[1])) {
            foreach ($m[1] as $n) {
                $need = max($need, (int) $n);
            }
        }
        $comps = array();
        if ($need > 0) {
            $lead = trim(preg_replace('/\s+/', ' ', str_replace(array("\r", "\n", "\t"), ' ', $first)) ?? '');
            if ($lead === '') {
                $lead = 'Bonjour';
            } else {
                $lead = self::clipForLog($lead, 900);
            }
            $fill = array($lead, 'Paisible Fly', 'https://paisiblefly.com/rendez-vous');
            $params = array();
            for ($i = 0; $i < $need; $i++) {
                $params[] = array('type' => 'text', 'text' => $fill[$i] ?? 'Paisible Fly');
            }
            $comps[] = array('type' => 'body', 'parameters' => $params);
        }
        return $comps;
    }

    private static function clipForLog(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $max) {
            return mb_substr($text, 0, $max, 'UTF-8') . '…';
        }
        if (strlen($text) > $max) {
            return substr($text, 0, $max) . '…';
        }
        return $text;
    }

    /**
     * Réponse manuelle depuis l’admin (champ « Entrez un message »).
     *
     * @return array<string,mixed>
     */
    public static function sendManual(string $waId, string $text, string $phoneId = '', $cfg = null): array
    {
        $waId = preg_replace('/\D+/', '', $waId) ?: '';
        $text = trim($text);
        if ($waId === '' || $text === '') {
            return array('success' => false, 'message' => 'Choisissez une conversation et écrivez un message.');
        }
        $sent = self::deliver($waId, $text, $cfg, $phoneId, array(), '', 'human');
        if (empty($sent['ok'])) {
            $err = trim((string) ($sent['error'] ?? 'Envoi refusé par Meta.'));
            return array('success' => false, 'message' => $err);
        }
        return array('success' => true, 'message' => 'Message envoyé.');
    }

    /**
     * Modèle utilitaire approuvé : il part même sans conversation ouverte, vers n’importe quel pays.
     *
     * @return array{ok:bool,error:string}
     */
    private static function sendAccuseReception(string $to, string $phoneId, string $token, string $prenom, string $dossier): array
    {
        $to = preg_replace('/\D+/', '', $to) ?: '';
        $phoneId = trim($phoneId);
        $token = trim($token);
        if ($token === '') {
            $store = self::loadStore();
            $token = trim((string) ($store['access_token'] ?? ''));
            $token = preg_replace('/^Bearer\s+/i', '', $token) ?? $token;
            $token = preg_replace('/\s+/', '', $token) ?? $token;
        }
        $clean = static function (string $value, int $max, string $fallback): string {
            $value = trim(preg_replace('/\s+/', ' ', str_replace(array("\r", "\n", "\t"), ' ', $value)) ?? '');
            if ($value === '') {
                $value = $fallback;
            }
            if (function_exists('mb_substr')) {
                $value = mb_substr($value, 0, $max, 'UTF-8');
            } else {
                $value = substr($value, 0, $max);
            }
            $value = trim($value);
            return $value !== '' ? $value : $fallback;
        };
        $prenom = $clean($prenom, 40, 'Madame, Monsieur');
        $dossier = $clean($dossier, 24, 'Tombola');
        if ($to === '' || $phoneId === '' || $token === '') {
            return array('ok' => false, 'error' => 'token');
        }
        $lastErr = '';
        foreach (array('fr', 'fr_FR') as $lang) {
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'template',
                    'template' => array(
                        'name' => 'accuser_reception',
                        'language' => array('code' => $lang),
                        'components' => array(array(
                            'type' => 'body',
                            'parameters' => array(
                                array('type' => 'text', 'text' => $prenom),
                                array('type' => 'text', 'text' => $dossier),
                            ),
                        )),
                    ),
                ), $token);
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
                self::logKeyna('accuse_tpl_fail ' . $lang . ' to=' . $to . ' ' . $lastErr);
                continue;
            }
            if (!empty($res['messages'][0]['id'])) {
                self::storeMessage($to, self::lineLabel($phoneId), 'Accusé de réception ' . $dossier . ' pour ' . $prenom, 'out', array(), array(
                    'phone_number_id' => $phoneId,
                    'line_display' => self::lineLabel($phoneId),
                    'id' => (string) $res['messages'][0]['id'],
                    'actor' => 'ai',
                ));
                return array('ok' => true, 'error' => '');
            }
        }
        return array('ok' => false, 'error' => $lastErr !== '' ? $lastErr : 'accuse_tpl_fail');
    }

    /**
     * Avis de sélection Tombola : un seul bloc image + texte + bouton « Prendre rendez-vous ».
     * Même ligne que l’admin (conversation existante, sinon +1 206 336 3900).
     *
     * @return array{ok:bool,error:string,phone_number_id:string}
     */
    public static function sendSelectionNotice(string $to, string $body, string $url, string $imageUrl = '', string $button = 'Prendre rendez-vous', string $dial = '', string $iso = '', string $prenom = '', string $dossier = ''): array
    {
        $dialLib = __DIR__ . '/PfDialCodes.php';
        if (is_file($dialLib)) {
            require_once $dialLib;
        }
        $plain = preg_replace('/\D+/', '', $to) ?: '';
        if (strpos($plain, '00') === 0) {
            $plain = substr($plain, 2);
        }
        $already = strlen($plain) >= 11 && strlen($plain) <= 15 && !(strpos($plain, '243') === 0 && strlen($plain) !== 12);
        if (!$already && class_exists('PfDialCodes', false) && trim($dial) !== '') {
            $joined = PfDialCodes::e164($to, $dial, $iso);
            if ($joined !== '') {
                $to = $joined;
            }
        } elseif ($already) {
            $to = $plain;
        }
        $to = preg_replace('/\D+/', '', $to) ?: '';
        $body = trim($body);
        $url = trim($url);
        if ($to === '' || $body === '' || $url === '') {
            return array('ok' => false, 'error' => 'missing', 'phone_number_id' => '');
        }
        $route = self::outboundRoute($to);
        $to = $route['to'];
        $token = $route['token'];
        $phoneId = $route['phone_id'];
        $button = trim($button) !== '' ? trim($button) : 'Prendre rendez-vous';
        $err = 'token';
        if ($token !== '' && $phoneId !== '') {
            $res = self::sendCtaUrl($to, $body, $button, $url, $phoneId, $token, $imageUrl);
            if (!empty($res['ok'])) {
                return array('ok' => true, 'error' => '', 'phone_number_id' => $phoneId);
            }
            $err = trim((string) ($res['error'] ?? 'cta_no_id'));
            self::logKeyna('selection_cta_fail to=' . $to . ' line=' . $phoneId . ' ' . $err);
        }
        $text = $body;
        if ($url !== '' && stripos($text, $url) === false) {
            $text .= "\n\n" . $url;
        }
        $lines = array();
        if ($phoneId !== '') {
            $lines[] = $phoneId;
        }
        if (!in_array('1318075988064309', $lines, true)) {
            $lines[] = '1318075988064309';
        }
        foreach ($lines as $line) {
            if ($prenom !== '' || $dossier !== '') {
                $accuse = self::sendAccuseReception($to, $line, $token, $prenom, $dossier);
                if (!empty($accuse['ok'])) {
                    self::logKeyna('selection_tpl_ok to=' . $to . ' line=' . $line);
                    return array('ok' => true, 'error' => '', 'phone_number_id' => $line);
                }
                $tplErr = trim((string) ($accuse['error'] ?? ''));
                if ($tplErr !== '') {
                    $err = $tplErr;
                }
            }
            $plain = self::sendText($to, $text, null, $line);
            if (!empty($plain['ok'])) {
                self::logKeyna('selection_text_ok to=' . $to . ' line=' . $line);
                return array('ok' => true, 'error' => '', 'phone_number_id' => $line);
            }
            $err = trim((string) ($plain['error'] ?? $err));
            if ($err === '') {
                $err = 'envoi_refuse';
            }
            self::logKeyna('selection_text_fail to=' . $to . ' line=' . $line . ' ' . $err);
        }
        return array(
            'ok' => false,
            'error' => $err,
            'phone_number_id' => $phoneId,
        );
    }

    /**
     * Rappel du jour : un seul bloc, titre dans le texte, puis Reporter et Annuler.
     *
     * @return array{ok:bool,error:string,phone_number_id:string}
     */
    public static function sendRdvDayCard(string $to, string $body, string $reportUrl, string $cancelUrl, string $code, string $nom = ''): array
    {
        $to = preg_replace('/\D+/', '', $to) ?: '';
        if (strpos($to, '00') === 0) {
            $to = substr($to, 2);
        }
        if (strlen($to) === 10 && isset($to[0]) && $to[0] === '0') {
            $to = '243' . substr($to, 1);
        } elseif (strlen($to) === 9) {
            $to = '243' . $to;
        }
        $body = trim($body);
        $reportUrl = trim($reportUrl);
        $cancelUrl = trim($cancelUrl);
        $code = strtoupper(trim($code));
        if ($to === '' || $body === '' || $reportUrl === '' || $cancelUrl === '' || !preg_match('/^RDV-\d{3}-\d{3}$/', $code)) {
            return array('ok' => false, 'error' => 'missing', 'phone_number_id' => '');
        }
        $route = self::outboundRoute($to);
        if (($route['to'] ?? '') !== '') {
            $to = (string) $route['to'];
        }
        $token = (string) ($route['token'] ?? '');
        $phoneId = (string) ($route['phone_id'] ?? '');
        if ($token === '' || $phoneId === '') {
            return array('ok' => false, 'error' => 'token', 'phone_number_id' => $phoneId);
        }
        $reportLabel = 'Reporter rendez-vous';
        $cancelLabel = 'Annuler rendez-vous';
        $shapes = array(
            array(
                'mode' => 'url',
                'interactive' => array(
                    'type' => 'button',
                    'body' => array('text' => $body),
                    'action' => array('buttons' => array(
                        array('type' => 'url', 'url' => array('title' => $reportLabel, 'id' => $reportUrl)),
                        array('type' => 'url', 'url' => array('title' => $cancelLabel, 'id' => $cancelUrl)),
                    )),
                ),
            ),
            array(
                'mode' => 'links',
                'interactive' => array(
                    'type' => 'cta_url',
                    'body' => array('text' => $body),
                    'action' => array(
                        'name' => 'cta_url',
                        'parameters' => array(
                            array('display_text' => $reportLabel, 'url' => $reportUrl),
                            array('display_text' => $cancelLabel, 'url' => $cancelUrl),
                        ),
                    ),
                ),
            ),
            array(
                'mode' => 'reply',
                'interactive' => array(
                    'type' => 'button',
                    'body' => array('text' => $body),
                    'action' => array('buttons' => array(
                        array('type' => 'reply', 'reply' => array('id' => 'rdvrep_' . $code, 'title' => $reportLabel)),
                        array('type' => 'reply', 'reply' => array('id' => 'rdvann_' . $code, 'title' => $cancelLabel)),
                    )),
                ),
            ),
        );
        $lastErr = 'rdv_card';
        foreach ($shapes as $shape) {
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'interactive',
                    'interactive' => $shape['interactive'],
                ), $token);
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
                self::logKeyna('rdv_card_fail ' . $shape['mode'] . ' ' . $lastErr);
                continue;
            }
            if (empty($res['messages'][0]['id'])) {
                continue;
            }
            self::storeMessage($to, self::lineLabel($phoneId), $body, 'out', array(), array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) ($res['messages'][0]['id'] ?? ''),
                'actor' => 'ai',
                'buttons' => array(
                    array('label' => $reportLabel, 'url' => $reportUrl),
                    array('label' => $cancelLabel, 'url' => $cancelUrl),
                ),
            ));
            self::logKeyna('rdv_card_ok to=' . $to . ' code=' . $code . ' mode=' . $shape['mode']);
            return array('ok' => true, 'error' => '', 'phone_number_id' => $phoneId);
        }
        if (self::isReengageError($lastErr) || $lastErr === 'rdv_card') {
            $who = trim(preg_replace('/\s+/u', ' ', $nom) ?? $nom);
            if ($who === '') {
                $who = 'client';
            }
            $lines = array($phoneId);
            if (!in_array('1318075988064309', $lines, true)) {
                $lines[] = '1318075988064309';
            }
            foreach ($lines as $line) {
                $accuse = self::sendAccuseReception($to, $line, $token, $who, $code);
                if (!empty($accuse['ok'])) {
                    self::logKeyna('rdv_card_tpl_ok to=' . $to . ' code=' . $code . ' line=' . $line);
                    return array('ok' => true, 'error' => '', 'phone_number_id' => $line);
                }
            }
        }
        return array('ok' => false, 'error' => $lastErr, 'phone_number_id' => $phoneId);
    }

    /**
     * Confirmation d’un rendez-vous pris sur le site : titre en tête, même ligne que l’admin.
     *
     * @return array{ok:bool,error:string,phone_number_id:string}
     */
    public static function sendRdvConfirm(string $to, string $body, string $code = '', string $nom = ''): array
    {
        $client = self::foldRdcSubscriber(preg_replace('/\D+/', '', $to) ?: '');
        $body = trim($body);
        $code = strtoupper(trim($code));
        $prenom = trim($nom);
        if (preg_match('/^(\S+)/u', $prenom, $m)) {
            $prenom = $m[1];
        }
        if ($prenom === '') {
            $prenom = 'client';
        }
        if ($client === '' || $body === '') {
            return array('ok' => false, 'error' => 'missing', 'phone_number_id' => '');
        }
        /* Le destinataire reste le téléphone écrit sur le rendez-vous.
           La route ne sert qu’à choisir la ligne d’envoi et le jeton. */
        $route = self::outboundRoute($client);
        $token = trim((string) ($route['token'] ?? ''));
        $phoneId = trim((string) ($route['phone_id'] ?? ''));
        $envToken = getenv('WHATSAPP_TOKEN');
        $envPhone = getenv('WHATSAPP_PHONE_NUMBER_ID');
        if ($token === '' && is_string($envToken) && trim($envToken) !== '') {
            $token = trim($envToken);
        }
        if ($phoneId === '' && is_string($envPhone) && trim($envPhone) !== '') {
            $phoneId = trim($envPhone);
        }
        if ($token === '' || $phoneId === '') {
            return array('ok' => false, 'error' => 'token', 'phone_number_id' => $phoneId);
        }
        $title = 'Confirmation Rendez-Vous';
        $callPage = 'https://paisiblefly.com/appeler-agence';
        $label = 'Appelez l\'agence';
        $urls = array($callPage, 'tel:+243844444486');
        $lines = array($phoneId);
        foreach (array('991454144062564', '1318075988064309') as $alt) {
            if (!in_array($alt, $lines, true)) {
                $lines[] = $alt;
            }
        }
        $lastErr = 'rdv_confirm';
        self::logKeyna('rdv_confirm_dest ' . $client . ' code=' . $code);
        foreach ($lines as $line) {
            $windowClosed = false;
            foreach ($urls as $url) {
                try {
                    $res = self::graphPost('/' . $line . '/messages', array(
                        'messaging_product' => 'whatsapp',
                        'recipient_type' => 'individual',
                        'to' => $client,
                        'type' => 'interactive',
                        'interactive' => array(
                            'type' => 'cta_url',
                            'header' => array('type' => 'text', 'text' => $title),
                            'body' => array('text' => $body),
                            'action' => array(
                                'name' => 'cta_url',
                                'parameters' => array(
                                    'display_text' => $label,
                                    'url' => $url,
                                ),
                            ),
                        ),
                    ), $token);
                } catch (Throwable $e) {
                    $lastErr = $e->getMessage();
                    self::logKeyna('rdv_confirm_fail to=' . $client . ' line=' . $line . ' ' . $lastErr);
                    if (self::isReengageError($lastErr)) {
                        $windowClosed = true;
                        break;
                    }
                    continue;
                }
                if (empty($res['messages'][0]['id'])) {
                    continue;
                }
                self::storeMessage($client, self::lineLabel($line), $title . "\n\n" . $body, 'out', array(), array(
                    'phone_number_id' => $line,
                    'line_display' => self::lineLabel($line),
                    'id' => (string) ($res['messages'][0]['id'] ?? ''),
                    'actor' => 'ai',
                    'buttons' => array(array('label' => $label, 'url' => $url)),
                ));
                self::logKeyna('rdv_confirm_ok to=' . $client . ' line=' . $line);
                return array('ok' => true, 'error' => '', 'phone_number_id' => $line);
            }
            if (!$windowClosed) {
                $plain = '*' . $title . "*\n\n" . $body . "\n\nAppelez l'agence : +243 84 444 4486";
                $sent = self::sendText($client, $plain, null, $line);
                if (!empty($sent['ok']) && empty($sent['template'])) {
                    self::logKeyna('rdv_confirm_text_ok to=' . $client . ' line=' . $line);
                    return array('ok' => true, 'error' => '', 'phone_number_id' => $line);
                }
                $textErr = trim((string) ($sent['error'] ?? ''));
                if ($textErr !== '') {
                    $lastErr = $textErr;
                }
                $windowClosed = $windowClosed || self::isReengageError($lastErr) || !empty($sent['template']);
            }
            if ($windowClosed && $code !== '') {
                $accuse = self::sendAccuseReception($client, $line, $token, $prenom, $code);
                if (!empty($accuse['ok'])) {
                    self::logKeyna('rdv_confirm_tpl_ok to=' . $client . ' code=' . $code . ' line=' . $line);
                    return array('ok' => true, 'error' => '', 'phone_number_id' => $line);
                }
                $tplErr = trim((string) ($accuse['error'] ?? ''));
                if ($tplErr !== '') {
                    $lastErr = $tplErr;
                }
            }
        }
        return array(
            'ok' => false,
            'error' => $lastErr,
            'phone_number_id' => $phoneId,
        );
    }

    /**
     * Confirmation passeport : un seul bloc, texte et bouton de vérification.
     *
     * @return array{ok:bool,error:string,phone_number_id:string}
     */
    public static function sendPassportConfirm(string $to, string $body, string $url, string $code, string $nom = ''): array
    {
        $to = preg_replace('/\D+/', '', $to) ?: '';
        if (strpos($to, '00') === 0) {
            $to = substr($to, 2);
        }
        if (strlen($to) === 10 && isset($to[0]) && $to[0] === '0') {
            $to = '243' . substr($to, 1);
        } elseif (strlen($to) === 9) {
            $to = '243' . $to;
        }
        $body = trim($body);
        $url = trim($url);
        $code = strtoupper(trim($code));
        if ($to === '' || $body === '' || $url === '' || !preg_match('/^(PS|PB|PP|PC)-\d{3}-\d{3}$/', $code)) {
            return array('ok' => false, 'error' => 'missing', 'phone_number_id' => '');
        }
        $route = self::outboundRoute($to);
        if (($route['to'] ?? '') !== '') {
            $to = (string) $route['to'];
        }
        $token = (string) ($route['token'] ?? '');
        $phoneId = (string) ($route['phone_id'] ?? '');
        if ($token === '' || $phoneId === '') {
            return array('ok' => false, 'error' => 'token', 'phone_number_id' => $phoneId);
        }
        $label = 'Vérifier le dossier';
        $shapes = array(
            array(
                'mode' => 'cta',
                'interactive' => array(
                    'type' => 'cta_url',
                    'body' => array('text' => $body),
                    'action' => array(
                        'name' => 'cta_url',
                        'parameters' => array(
                            'display_text' => $label,
                            'url' => $url,
                        ),
                    ),
                ),
            ),
            array(
                'mode' => 'reply',
                'interactive' => array(
                    'type' => 'button',
                    'body' => array('text' => $body),
                    'action' => array('buttons' => array(
                        array('type' => 'reply', 'reply' => array('id' => 'pchk_' . $code, 'title' => $label)),
                    )),
                ),
            ),
        );
        $lastErr = 'passport_card';
        foreach ($shapes as $shape) {
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'interactive',
                    'interactive' => $shape['interactive'],
                ), $token);
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
                self::logKeyna('passport_card_fail ' . $shape['mode'] . ' ' . $lastErr);
                continue;
            }
            if (empty($res['messages'][0]['id'])) {
                continue;
            }
            self::storeMessage($to, self::lineLabel($phoneId), $body, 'out', array(), array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) ($res['messages'][0]['id'] ?? ''),
                'actor' => 'ai',
                'buttons' => array(
                    array('label' => $label, 'url' => $url),
                ),
            ));
            self::logKeyna('passport_card_ok to=' . $to . ' code=' . $code . ' mode=' . $shape['mode']);
            return array('ok' => true, 'error' => '', 'phone_number_id' => $phoneId);
        }
        if (!self::isReengageError($lastErr)) {
            $text = $body;
            if ($url !== '' && stripos($text, $url) === false) {
                $text .= "\n\n" . $url;
            }
            $plain = self::sendText($to, $text, null, $phoneId);
            if (!empty($plain['ok'])) {
                self::logKeyna('passport_text_ok to=' . $to . ' code=' . $code);
                return array('ok' => true, 'error' => '', 'phone_number_id' => $phoneId);
            }
            $plainErr = trim((string) ($plain['error'] ?? ''));
            if ($plainErr !== '') {
                $lastErr = $plainErr;
            }
        }
        $nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? $nom);
        $lines = array($phoneId);
        if (!in_array('1318075988064309', $lines, true)) {
            $lines[] = '1318075988064309';
        }
        foreach ($lines as $line) {
            $accuse = self::sendAccuseReception($to, $line, $token, $nom, $code);
            if (!empty($accuse['ok'])) {
                self::logKeyna('passport_tpl_ok to=' . $to . ' code=' . $code . ' line=' . $line);
                return array('ok' => true, 'error' => '', 'phone_number_id' => $line);
            }
            $tplErr = trim((string) ($accuse['error'] ?? ''));
            if ($tplErr !== '') {
                $lastErr = $tplErr;
            }
        }
        return array('ok' => false, 'error' => $lastErr, 'phone_number_id' => $phoneId);
    }

    /**
     * Rappel offre d’emploi : même ligne que l’admin WhatsApp, texte et bouton dans un seul bloc.
     *
     * @return array{ok:bool,error:string,phone_number_id:string}
     */
    public static function sendJobsReminder(string $to, string $body, string $prenom, string $code): array
    {
        $to = preg_replace('/\D+/', '', $to) ?: '';
        if (strpos($to, '00') === 0) {
            $to = substr($to, 2);
        }
        if (strlen($to) === 10 && isset($to[0]) && $to[0] === '0') {
            $to = '243' . substr($to, 1);
        } elseif (strlen($to) === 9) {
            $to = '243' . $to;
        }
        $body = trim($body);
        $code = strtoupper(trim($code));
        $prenom = trim(preg_replace('/\s+/u', ' ', $prenom) ?? $prenom);
        if ($prenom === '') {
            $prenom = 'candidat';
        }
        if ($to === '' || $body === '' || !preg_match('/^OE-\d{3}-\d{3}$/', $code)) {
            return array('ok' => false, 'error' => 'missing', 'phone_number_id' => '');
        }
        $route = self::outboundRoute($to);
        if (($route['to'] ?? '') !== '') {
            $to = (string) $route['to'];
        }
        $token = (string) ($route['token'] ?? '');
        $phoneId = (string) ($route['phone_id'] ?? '');
        if ($token === '' || $phoneId === '') {
            return array('ok' => false, 'error' => 'token', 'phone_number_id' => $phoneId);
        }
        $url = 'https://paisiblefly.com/rendez-vous';
        $sent = self::sendCtaUrl($to, $body, 'Prendre rendez-vous', $url, $phoneId, $token, '');
        if (!empty($sent['ok'])) {
            self::logKeyna('jobs_rappel_ok to=' . $to . ' code=' . $code . ' line=' . $phoneId);
            return array('ok' => true, 'error' => '', 'phone_number_id' => $phoneId);
        }
        $lastErr = trim((string) ($sent['error'] ?? 'jobs_rappel'));
        if (!self::isReengageError($lastErr)) {
            $plain = self::sendText($to, $body . "\n\n" . $url, null, $phoneId);
            if (!empty($plain['ok'])) {
                self::logKeyna('jobs_rappel_text_ok to=' . $to . ' code=' . $code);
                return array('ok' => true, 'error' => '', 'phone_number_id' => $phoneId);
            }
            $plainErr = trim((string) ($plain['error'] ?? ''));
            if ($plainErr !== '') {
                $lastErr = $plainErr;
            }
        }
        $lines = array($phoneId);
        if (!in_array('1318075988064309', $lines, true)) {
            $lines[] = '1318075988064309';
        }
        foreach ($lines as $line) {
            $accuse = self::sendAccuseReception($to, $line, $token, $prenom, $code);
            if (!empty($accuse['ok'])) {
                self::logKeyna('jobs_rappel_tpl_ok to=' . $to . ' code=' . $code . ' line=' . $line);
                return array('ok' => true, 'error' => '', 'phone_number_id' => $line);
            }
            $tplErr = trim((string) ($accuse['error'] ?? ''));
            if ($tplErr !== '') {
                $lastErr = $tplErr;
            }
        }
        self::logKeyna('jobs_rappel_fail to=' . $to . ' code=' . $code . ' ' . $lastErr);
        return array('ok' => false, 'error' => $lastErr, 'phone_number_id' => $phoneId);
    }

    /**
     * Avis d’offre aux agents : un seul bloc image + texte + bouton réponse.
     * Même route que les autres envois automatiques (conversation connue, sinon la ligne d’agence).
     *
     * @return array{ok:bool,error:string,phone_number_id:string}
     */
    public static function sendAgentOfferCard(string $to, string $body, string $imageUrl, string $payload, string $button = 'Savoir de l\'offre'): array
    {
        $to = preg_replace('/\D+/', '', $to) ?: '';
        $body = trim($body);
        $payload = trim($payload);
        if ($to === '' || $body === '' || $payload === '') {
            return array('ok' => false, 'error' => 'missing', 'phone_number_id' => '');
        }
        $route = self::outboundRoute($to);
        $to = $route['to'];
        $token = $route['token'];
        $phoneId = $route['phone_id'];
        if ($token === '' || $phoneId === '') {
            return array('ok' => false, 'error' => 'token', 'phone_number_id' => '');
        }
        $button = trim($button) !== '' ? trim($button) : 'Savoir de l\'offre';
        $res = self::sendOneOfferNotice($to, $phoneId, $token, $body, trim($imageUrl), $payload, $button);
        return array(
            'ok' => !empty($res['ok']),
            'error' => (string) ($res['error'] ?? ''),
            'phone_number_id' => $phoneId,
        );
    }

    /**
     * Un seul message WhatsApp pour l’avis agent : photo et texte ensemble.
     * Pas d’image puis une seconde copie du même texte.
     *
     * @return array{ok:bool,error:string}
     */
    private static function sendOneOfferNotice(
        string $to,
        string $phoneId,
        string $token,
        string $body,
        string $imageUrl,
        string $payload,
        string $button
    ): array {
        $body = trim($body);
        $blen = function_exists('mb_strlen') ? mb_strlen($body, 'UTF-8') : strlen($body);
        if ($blen > 1024) {
            $body = function_exists('mb_substr') ? mb_substr($body, 0, 1024, 'UTF-8') : substr($body, 0, 1024);
        }
        $payload = substr(trim($payload), 0, 256);
        $button = self::clipButtonLabel($button !== '' ? $button : 'Savoir de l\'offre');
        $imageUrl = (preg_match('#^https://#i', $imageUrl)) ? $imageUrl : '';
        $headers = array();
        if ($imageUrl !== '') {
            $headers[] = array('type' => 'image', 'image' => array('link' => $imageUrl));
        }
        $headers[] = null;
        $lastErr = '';
        foreach ($headers as $header) {
            $interactive = array(
                'type' => 'button',
                'body' => array('text' => $body),
                'action' => array(
                    'buttons' => array(
                        array(
                            'type' => 'reply',
                            'reply' => array(
                                'id' => $payload,
                                'title' => $button,
                            ),
                        ),
                    ),
                ),
            );
            if (is_array($header)) {
                $interactive['header'] = $header;
            }
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'interactive',
                    'interactive' => $interactive,
                ), $token);
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
                self::logKeyna('offer_notice_fail ' . $lastErr);
                if (stripos($lastErr, 'curl_') === 0) {
                    break;
                }
                continue;
            }
            if (!empty($res['messages'][0]['id'])) {
                self::storeMessage($to, self::lineLabel($phoneId), $body . "\n[WA_CARDS:" . $payload . ']', 'out', array(), array(
                    'phone_number_id' => $phoneId,
                    'line_display' => self::lineLabel($phoneId),
                    'id' => (string) ($res['messages'][0]['id'] ?? ''),
                    'actor' => 'ai',
                    'buttons' => array(array('id' => $payload, 'title' => $button)),
                ));
                return array('ok' => true, 'error' => '');
            }
        }
        if ($imageUrl !== '') {
            $img = self::sendImageMessage($to, $phoneId, $token, '', $imageUrl, $body);
            if (!empty($img['ok'])) {
                return array('ok' => true, 'error' => '');
            }
            if (($img['error'] ?? '') !== '') {
                $lastErr = (string) $img['error'];
            }
        }
        $text = self::sendText($to, $body, null, $phoneId);
        if (!empty($text['ok'])) {
            return array('ok' => true, 'error' => '');
        }
        $err = trim((string) ($text['error'] ?? ''));
        return array('ok' => false, 'error' => $err !== '' ? $err : ($lastErr !== '' ? $lastErr : 'offer_notice_fail'));
    }

    /**
     * Envoi manuel photo / vocal / document / localisation / contact.
     *
     * @param array<string,mixed> $upload
     * @return array<string,mixed>
     */
    public static function sendManualAttach(string $waId, string $phoneId, string $kind, array $upload = array()): array
    {
        $waId = preg_replace('/\D+/', '', $waId) ?: '';
        $kind = strtolower(trim($kind));
        if ($waId === '') {
            return array('success' => false, 'message' => 'Choisissez une conversation.');
        }
        $store = self::loadStore();
        $token = trim((string) ($store['access_token'] ?? ''));
        $phoneId = self::canonicalPhoneId($phoneId, '', $store);
        if ($phoneId === '') {
            $phoneId = trim((string) ($store['phone_number_id'] ?? ''));
        }
        if ($token === '' || $phoneId === '') {
            return array('success' => false, 'message' => 'WhatsApp Meta n’est pas connecté.');
        }
        if ($kind === 'lieu' || $kind === 'location') {
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $waId,
                    'type' => 'location',
                    'location' => array(
                        'latitude' => '-4.32758',
                        'longitude' => '15.31357',
                        'name' => 'Paisible Fly – Agency',
                        'address' => '110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau, Kinshasa',
                    ),
                ), $token);
            } catch (Throwable $e) {
                return array('success' => false, 'message' => $e->getMessage());
            }
            if (empty($res['messages'][0]['id'])) {
                return array('success' => false, 'message' => 'Localisation refusée par Meta.');
            }
            self::storeMessage($waId, self::lineLabel($phoneId), "📍 Paisible Fly – Agency\n110, Av. Lokolela, Kinshasa", 'out', array(), array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) $res['messages'][0]['id'],
                'actor' => 'human',
            ));
            return array('success' => true, 'message' => 'Localisation envoyée.');
        }
        if ($kind === 'contact') {
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $waId,
                    'type' => 'contacts',
                    'contacts' => array(array(
                        'name' => array(
                            'formatted_name' => 'Paisible Fly – Agency',
                            'first_name' => 'Paisible Fly',
                            'last_name' => 'Agency',
                        ),
                        'org' => array('company' => 'Paisible Fly – Agency'),
                        'phones' => array(array(
                            'phone' => '+12063363900',
                            'type' => 'CELL',
                            'wa_id' => '12063363900',
                        )),
                        'urls' => array(array(
                            'url' => 'https://paisiblefly.com',
                            'type' => 'WORK',
                        )),
                    )),
                ), $token);
            } catch (Throwable $e) {
                return array('success' => false, 'message' => $e->getMessage());
            }
            if (empty($res['messages'][0]['id'])) {
                return array('success' => false, 'message' => 'Contact refusé par Meta.');
            }
            self::storeMessage($waId, self::lineLabel($phoneId), "Contact : Paisible Fly – Agency\n+1 206 336 3900", 'out', array(), array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) $res['messages'][0]['id'],
                'actor' => 'human',
            ));
            return array('success' => true, 'message' => 'Contact envoyé.');
        }

        $tmp = (string) ($upload['tmp_name'] ?? '');
        $name = basename((string) ($upload['name'] ?? 'fichier'));
        $err = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK || $tmp === '' || (!is_uploaded_file($tmp) && !is_file($tmp))) {
            return array('success' => false, 'message' => 'Fichier manquant.');
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $isImage = in_array($ext, array('jpg', 'jpeg', 'png', 'webp', 'gif'), true) || strpos((string) ($upload['type'] ?? ''), 'image/') === 0;
        $isAudio = in_array($ext, array('ogg', 'opus', 'mp3', 'm4a', 'aac', 'webm', 'wav'), true) || strpos((string) ($upload['type'] ?? ''), 'audio/') === 0;
        $voiceDir = dirname(__DIR__) . '/generated/wa-voices';
        if (!is_dir($voiceDir)) {
            @mkdir($voiceDir, 0775, true);
        }
        if ($kind === 'audio' || ($kind !== 'document' && $isAudio && !$isImage)) {
            $saveExt = ($ext === 'mp3') ? 'mp3' : (($ext === 'm4a' || $ext === 'aac') ? 'm4a' : 'ogg');
            try {
                $saveName = bin2hex(random_bytes(8)) . '.' . $saveExt;
            } catch (Throwable $eN) {
                $saveName = substr(md5($name . microtime(true)), 0, 16) . '.' . $saveExt;
            }
            $dest = $voiceDir . '/' . $saveName;
            if (!@move_uploaded_file($tmp, $dest)) {
                return array('success' => false, 'message' => 'Enregistrement audio impossible.');
            }
            $mime = 'audio/ogg';
            if ($saveExt === 'mp3') {
                $mime = 'audio/mpeg';
            } elseif ($saveExt === 'm4a') {
                $mime = 'audio/mp4';
            }
            try {
                $mediaId = self::uploadMedia($phoneId, $dest, $token, $mime, 'voice.' . $saveExt);
            } catch (Throwable $eUp) {
                return array('success' => false, 'message' => $eUp->getMessage());
            }
            $audioBody = array('id' => $mediaId);
            if ($mime === 'audio/ogg') {
                $audioBody['voice'] = true;
            }
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'to' => $waId,
                    'type' => 'audio',
                    'audio' => $audioBody,
                ), $token);
            } catch (Throwable $eSend) {
                return array('success' => false, 'message' => $eSend->getMessage());
            }
            if (empty($res['messages'][0]['id'])) {
                return array('success' => false, 'message' => 'Note vocale refusée par Meta.');
            }
            self::storeMessage($waId, self::lineLabel($phoneId), '[Note vocale]', 'out', array(), array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) $res['messages'][0]['id'],
                'actor' => 'human',
                'media_kind' => 'audio',
                'media_file' => $saveName,
            ));
            return array('success' => true, 'message' => 'Note vocale envoyée.');
        }

        if ($kind === 'document' && !$isImage) {
            $safeExt = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
            try {
                $saveName = bin2hex(random_bytes(8)) . '.' . $safeExt;
            } catch (Throwable $eN2) {
                $saveName = substr(md5($name . microtime(true)), 0, 16) . '.' . $safeExt;
            }
            $dest = $voiceDir . '/' . $saveName;
            if (!@move_uploaded_file($tmp, $dest)) {
                return array('success' => false, 'message' => 'Enregistrement du document impossible.');
            }
            $mime = (string) ($upload['type'] ?? 'application/octet-stream');
            if ($mime === '' || $mime === 'application/octet-stream') {
                $mime = ($safeExt === 'pdf') ? 'application/pdf' : 'application/octet-stream';
            }
            try {
                $mediaId = self::uploadMedia($phoneId, $dest, $token, $mime, $name);
            } catch (Throwable $eUp) {
                return array('success' => false, 'message' => $eUp->getMessage());
            }
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'to' => $waId,
                    'type' => 'document',
                    'document' => array(
                        'id' => $mediaId,
                        'filename' => $name,
                    ),
                ), $token);
            } catch (Throwable $eSend) {
                return array('success' => false, 'message' => $eSend->getMessage());
            }
            if (empty($res['messages'][0]['id'])) {
                return array('success' => false, 'message' => 'Document refusé par Meta.');
            }
            self::storeMessage($waId, self::lineLabel($phoneId), 'Document : ' . $name, 'out', array(), array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) $res['messages'][0]['id'],
                'actor' => 'human',
            ));
            return array('success' => true, 'message' => 'Document envoyé.');
        }

        $saveExt = in_array($ext, array('png', 'webp', 'gif'), true) ? $ext : 'jpg';
        try {
            $saveName = bin2hex(random_bytes(8)) . '.' . $saveExt;
        } catch (Throwable $eN3) {
            $saveName = substr(md5($name . microtime(true)), 0, 16) . '.' . $saveExt;
        }
        $dest = $voiceDir . '/' . $saveName;
        if (!@move_uploaded_file($tmp, $dest)) {
            return array('success' => false, 'message' => 'Enregistrement de la photo impossible.');
        }
        $mime = 'image/jpeg';
        if ($saveExt === 'png') {
            $mime = 'image/png';
        } elseif ($saveExt === 'webp') {
            $mime = 'image/webp';
        } elseif ($saveExt === 'gif') {
            $mime = 'image/gif';
        }
        try {
            $mediaId = self::uploadMedia($phoneId, $dest, $token, $mime, 'photo.' . $saveExt);
        } catch (Throwable $eUp) {
            return array('success' => false, 'message' => $eUp->getMessage());
        }
        $img = self::sendImageMessage($waId, $phoneId, $token, $mediaId, '', '');
        if (empty($img['ok'])) {
            return array('success' => false, 'message' => 'Image refusée par Meta.');
        }
        self::storeMessage($waId, self::lineLabel($phoneId), '', 'out', array(), array(
            'phone_number_id' => $phoneId,
            'line_display' => self::lineLabel($phoneId),
            'actor' => 'human',
            'media_kind' => 'image',
            'media_file' => $saveName,
        ));
        return array('success' => true, 'message' => 'Photo envoyée.');
    }

    /**
     * Keyna répond aux discussions dont le dernier message est encore sans réponse.
     *
     * @return array<string,mixed>
     */
    public static function replyUnanswered($cfg = null, int $limit = 4): array
    {
        $box = self::loadInbox();
        $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $replied = 0;
        $errors = array();
        foreach ($convs as $c) {
            if ($replied >= $limit) {
                break;
            }
            if (!is_array($c)) {
                continue;
            }
            $waId = preg_replace('/\D+/', '', (string) ($c['wa_id'] ?? '')) ?: '';
            if ($waId === '') {
                continue;
            }
            $lastIn = null;
            $lastOutAt = '';
            foreach ($msgs as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $peer = (string) ($m['from'] ?? '');
                $to = (string) ($m['to'] ?? '');
                if ($peer !== $waId && $to !== $waId) {
                    continue;
                }
                $at = (string) ($m['created_at'] ?? '');
                if ((string) ($m['direction'] ?? '') === 'out') {
                    if (strcmp($at, $lastOutAt) > 0) {
                        $lastOutAt = $at;
                    }
                    continue;
                }
                if ($lastIn === null || strcmp($at, (string) ($lastIn['created_at'] ?? '')) > 0) {
                    $lastIn = $m;
                }
            }
            if ($lastIn === null) {
                continue;
            }
            $inAt = (string) ($lastIn['created_at'] ?? '');
            if ($lastOutAt !== '' && strcmp($lastOutAt, $inAt) >= 0) {
                continue;
            }
            $ts = strtotime($inAt);
            if ($ts !== false && (time() - $ts) > 82800) {
                continue;
            }
            $text = trim((string) ($lastIn['body'] ?? ''));
            if ($text === '' || $text === '…') {
                continue;
            }
            $name = (string) ($c['name'] ?? $waId);
            $phoneId = trim((string) ($c['phone_number_id'] ?? ($lastIn['phone_number_id'] ?? '')));
            $one = self::answerClient($waId, $name, $text, $cfg, $phoneId, 'catchup');
            if (!empty($one['ok'])) {
                $replied++;
            } elseif (!empty($one['error'])) {
                $errors[] = $waId . ' : ' . $one['error'];
            }
        }
        return array(
            'success' => true,
            'replied' => $replied,
            'error' => $errors ? (string) $errors[0] : '',
            'message' => $replied ? ('Keyna a répondu à ' . $replied . ' discussion(s).') : 'Aucune réponse en attente.',
        );
    }

    private static function handleOneMessage(array $msg, array $names, $cfg, string $fromPhoneId = '', string $lineDisplay = '', array $opts = array()): array
    {
        $from = preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')) ?: '';
        $mid = trim((string) ($msg['id'] ?? ''));
        $type = strtolower(trim((string) ($msg['type'] ?? 'text')));
        if ($from === '') {
            return array('ok' => false);
        }
        if ($mid !== '' && self::alreadyReplied($mid)) {
            return array('ok' => true, 'skipped' => 'duplicate');
        }
        $text = self::messageText($msg, $type);
        $text = self::preferButtonClick($text, $msg);
        if ($text === '') {
            $text = '…';
        }
        if ($type === 'interactive' || $type === 'button') {
            self::logKeyna(
                'wa_click type=' . $type
                . ' inter=' . substr((string) json_encode($msg['interactive'] ?? ($msg['button'] ?? array()), JSON_UNESCAPED_UNICODE), 0, 700)
                . ' ctx=' . substr((string) json_encode($msg['context'] ?? array(), JSON_UNESCAPED_UNICODE), 0, 300)
                . ' text=' . substr($text, 0, 180)
            );
        }
        /* Ne pas coller le blob pub sur un clic de bouton : ça déclenche le menu Destinations. */
        if ($type !== 'interactive' && $type !== 'button') {
            $refBlob = self::cloudReferralBlob($msg);
            if ($refBlob !== '') {
                $text = trim($text . "\n" . $refBlob);
            }
        }
        $voiceFile = '';
        $mediaFile = '';
        $mediaKind = '';
        $mediaPath = '';
        $mediaMime = '';
        $mediaName = '';
        $aiText = $text;
        if ($type === 'audio') {
            @set_time_limit(70);
            $savedAudio = self::saveInboundCloudAudio($msg, $cfg);
            $voiceFile = (string) ($savedAudio['file'] ?? '');
            $said = trim((string) ($savedAudio['text'] ?? ''));
            if ($said !== '') {
                $text = '[Message vocal] ' . $said;
                $aiText = $text;
            } else {
                $text = '[Note vocale]';
                $aiText = 'Le client a envoyé une note vocale. La transcription a échoué. Dis-lui que tu as bien reçu son vocal et demande-lui de le renvoyer ou de l’écrire. N’invente pas ce qu’il a dit.';
            }
        } elseif (in_array($type, array('image', 'sticker', 'video', 'document'), true)) {
            @set_time_limit(90);
            $savedMedia = self::saveInboundCloudMedia($msg, $type);
            $mediaFile = (string) ($savedMedia['file'] ?? '');
            $mediaPath = (string) ($savedMedia['path'] ?? '');
            $mediaMime = (string) ($savedMedia['mime'] ?? '');
            $mediaName = (string) ($savedMedia['name'] ?? '');
            if ($type === 'image' || $type === 'sticker') {
                $mediaKind = 'image';
            } elseif ($type === 'video') {
                $mediaKind = 'video';
            } else {
                $mediaKind = 'document';
            }
        }
        $ts = (int) ($msg['timestamp'] ?? 0);
        /* Ne jamais couper un vrai message client (bouton Facebook ou écriture directe).
         * L’ancien délai 10 min traitait les webhooks retardés comme de l’historique → Keyna muette. */
        $silent = !empty($opts['silent']);
        $fresh = !($mid !== '' && self::alreadyHandled($mid));
        if ($fromPhoneId === '991454144062564' || $fromPhoneId === self::pageCloudId(self::loadStore())) {
            $lineDisplay = '12063363900';
            $fromPhoneId = self::pageCloudId(self::loadStore());
        }
        $lineDisplay = $lineDisplay !== '' ? $lineDisplay : self::lineLabel($fromPhoneId);
        if ($fromPhoneId === '' && $lineDisplay !== '') {
            $fromPhoneId = self::phoneIdForDisplay(self::loadStore(), $lineDisplay);
        }
        /* Numéro de la page +1 206-336-3900 : répondre depuis cette ligne seulement. */
        if (self::displayIsAgency($lineDisplay, '12063363900') && $fromPhoneId === '') {
            $agencyId = self::phoneIdForDigits(self::loadStore(), '12063363900');
            if ($agencyId !== '') {
                $fromPhoneId = $agencyId;
            } else {
                self::logKeyna('agency_phone_missing display=' . $lineDisplay);
            }
        }
        $fromPhoneId = self::canonicalPhoneId($fromPhoneId, $lineDisplay, self::loadStore());
        if ($fresh) {
            self::markHandled($mid);
            $inMeta = array(
                'phone_number_id' => $fromPhoneId,
                'line_display' => $lineDisplay,
                'id' => $mid,
            );
            if ($ts > 0) {
                $inMeta['created_at'] = date('c', $ts);
            }
            if ($silent) {
                $inMeta['history'] = 1;
            }
            if ($voiceFile !== '') {
                $inMeta['media_kind'] = 'audio';
                $inMeta['media_file'] = $voiceFile;
            } elseif ($mediaFile !== '') {
                $inMeta['media_kind'] = $mediaKind !== '' ? $mediaKind : 'file';
                $inMeta['media_file'] = $mediaFile;
                if ($mediaName !== '') {
                    $inMeta['media_name'] = $mediaName;
                }
            }
            self::storeMessage($from, $from, $text, 'in', $names, $inMeta);
            if (!$silent && $type !== 'reaction' && $type !== 'system' && $type !== 'unsupported') {
                try {
                    if (!class_exists('PfUnipile', false) && is_file(__DIR__ . '/PfUnipile.php')) {
                        require_once __DIR__ . '/PfUnipile.php';
                    }
                    if (class_exists('PfUnipile', false) && method_exists('PfUnipile', 'notifyInboundAdmin')) {
                        $dispName = (string) ($names[$from] ?? $from);
                        PfUnipile::notifyInboundAdmin(
                            'meta:' . $from,
                            $from,
                            $dispName,
                            $text,
                            false,
                            $cfg,
                            array(
                                'channel' => 'whatsapp',
                                'inbound_voice' => ($type === 'audio'),
                                'inbound_image' => ($type === 'image' || $type === 'sticker'),
                            )
                        );
                    }
                } catch (Throwable $eN) {
                    self::logKeyna('notify_in_fail ' . $eN->getMessage());
                }
            }
        }
        if ($silent) {
            self::logKeyna('skip_history mid=' . $mid . ' from=' . $from);
            return array('ok' => true, 'skipped' => 'history');
        }
        if ($type === 'reaction') {
            return array('ok' => true, 'skipped' => 'reaction');
        }
        if ($type === 'system') {
            return array('ok' => true, 'skipped' => 'system');
        }
        if ($type === 'unsupported') {
            $aiText = $aiText !== '' && $aiText !== '…'
                ? $aiText
                : 'Le client a envoyé un message. Réponds simplement et invite-le à reformuler en texte.';
        }
        if ($mediaPath !== '' && is_file($mediaPath)) {
            try {
                if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
                    require_once __DIR__ . '/PfAgentAi.php';
                }
                if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'analyzeInboundFile')) {
                    $cap = trim((string) ((is_array($msg[$type] ?? null) ? ($msg[$type]['caption'] ?? '') : '')));
                    $read = PfAgentAi::analyzeInboundFile($mediaPath, $mediaMime, $mediaName, $cfg, $cap);
                    if (!empty($read['ok']) && trim((string) ($read['text'] ?? '')) !== '') {
                        $label = ($type === 'video') ? '[Vidéo reçue]' : (($type === 'document') ? '[Document reçu]' : '[Image reçue]');
                        $aiText = trim($cap !== '' ? ($label . ' ' . $cap) : $label)
                            . "\n\n" . trim((string) $read['text']);
                    } else {
                        $aiText = 'Le client a envoyé un fichier (' . $type . '). Confirme la réception et demande-lui ce qu’il souhaite en faire. N’invente pas le contenu.';
                    }
                    self::logKeyna('media_in_ok type=' . $type . ' bytes=' . filesize($mediaPath) . ' chars=' . strlen($aiText));
                }
            } catch (Throwable $eRead) {
                self::logKeyna('media_in_read ' . $eRead->getMessage());
            }
        } elseif (in_array($type, array('image', 'sticker', 'video', 'document'), true)) {
            self::logKeyna('media_in_missing type=' . $type);
            $aiText = 'Le client a envoyé un média (' . $type . ') mais le fichier n’a pas pu être téléchargé. '
                . 'Dis-lui poliment de renvoyer la photo, la vidéo ou le document.';
        }
        $name = (string) ($names[$from] ?? $from);
        if (!class_exists('PfOfferAgentNotice', false) && is_file(__DIR__ . '/PfOfferAgentNotice.php')) {
            require_once __DIR__ . '/PfOfferAgentNotice.php';
        }
        if (class_exists('PfOfferAgentNotice', false)) {
            $offerGate = PfOfferAgentNotice::clickGate($from, $text, $mid);
            $offerAction = (string) ($offerGate['action'] ?? 'none');
            $offerCode = (string) ($offerGate['code'] ?? '');
            if ($offerAction === 'brief' || $offerAction === 'silent') {
                if ($offerAction === 'brief') {
                    self::sendText($from, PfOfferAgentNotice::alreadyText($offerCode), $cfg, $fromPhoneId);
                }
                if ($mid !== '') {
                    self::markReplied($mid);
                }
                return array('ok' => true, 'skipped' => 'offer_click_done');
            }
            if ($offerAction === 'fresh' && $offerCode !== '') {
                $know = PfOfferAgentNotice::keynaReply($offerCode, $cfg, 'pub');
                $knowText = trim((string) (is_array($know) ? ($know['reply'] ?? '') : ''));
                $sentKnow = $knowText !== ''
                    ? self::sendText($from, $knowText, $cfg, $fromPhoneId)
                    : array('ok' => false, 'error' => 'empty');
                if (empty($sentKnow['ok'])) {
                    PfOfferAgentNotice::releaseClick($from, $offerCode);
                    self::logKeyna('offer_know_fail ' . $offerCode . ' ' . (string) ($sentKnow['error'] ?? ''));
                    return array('ok' => false, 'error' => (string) ($sentKnow['error'] ?? 'offer_know'));
                }
                if ($mid !== '') {
                    self::markReplied($mid);
                }
                return array('ok' => true, 'replied' => true);
            }
        }
        $one = self::answerClient($from, $name, $aiText, $cfg, $fromPhoneId, $mid, $msg, $mediaPath, $mediaMime);
        if (!empty($one['ok']) && $mid !== '') {
            self::markReplied($mid);
        }
        return array('ok' => true, 'replied' => !empty($one['ok']), 'error' => (string) ($one['error'] ?? ''));
    }

    /**
     * @return array{ok:bool,error:string}
     */
    private static function answerClient(string $phone, string $name, string $text, $cfg, string $phoneId, string $messageId, array $inboundMsg = array(), string $mediaPath = '', string $mediaMime = ''): array
    {
        /* Ne plus couper Keyna silencieusement (ancienne pause BA). */
        try {
            $stPause = self::loadStore();
            if (!empty($stPause['meta_ba_pause_keyna'])) {
                $stPause['meta_ba_pause_keyna'] = false;
                $stPause['meta_ba_pause_cleared_at'] = date('c');
                self::saveStore($stPause);
                self::logKeyna('keyna_unpaused_meta_ba to=' . $phone);
            }
        } catch (Throwable $ePause) {
        }

        /* Case « Activer l’Agent AI » : 1 = Keyna répond, 0 = elle se tait. */
        try {
            if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
                require_once __DIR__ . '/PfAgentAi.php';
            }
            if (class_exists('PfAgentAi', false)) {
                $agentCfg = PfAgentAi::load($cfg, 'pub');
                $set = strtolower(trim((string) (is_array($agentCfg) ? ($agentCfg['enabled_set'] ?? '0') : '0')));
                $en = strtolower(trim((string) (is_array($agentCfg) ? ($agentCfg['enabled'] ?? '1') : '1')));
                $explicit = in_array($set, array('1', 'true', 'yes', 'on', 'oui'), true);
                $on = in_array($en, array('1', 'true', 'yes', 'on', 'oui'), true);
                if ($explicit && !$on) {
                    /* WhatsApp Cloud : répondre quand même (sinon silence total). */
                    self::logKeyna('keyna_agent_flag_off_but_force_wa to=' . $phone);
                }
            }
        } catch (Throwable $eEn) {
        }

        if (!self::replyLock($phone)) {
            self::logKeyna('keyna_lock_busy force_unlock to=' . $phone);
            self::releaseReplyLock($phone);
            if (!self::replyLock($phone)) {
                return array('ok' => false, 'error' => 'lock_busy');
            }
        }
        /* Le « lu » n’est envoyé qu’au moment de la réponse, pas avant. */
        $dropStale = static function () use ($phone, $messageId, $text): bool {
            if (self::answeringLatestInbound($phone, $messageId, $text)) {
                return false;
            }
            self::logKeyna('skip_stale mid=' . $messageId . ' to=' . $phone);
            self::releaseReplyLock($phone);
            if ($messageId !== '' && $messageId !== 'catchup') {
                self::markReplied($messageId);
            }
            return true;
        };
        if (preg_match('/\[WA_BTN:pack_more_([A-Za-z0-9]+)\]/i', $text, $moreHit)
            || preg_match('/^pack_more_([A-Za-z0-9]+)$/i', trim($text), $moreHit)) {
            if ($dropStale()) {
                return array('ok' => true, 'error' => '', 'skipped' => 'stale');
            }
            $moreTok = (string) $moreHit[1];
            $restMore = self::readMoreChunk($phone, $moreTok);
            $storePack = self::loadStore();
            $tokenPack = trim((string) ($storePack['access_token'] ?? ''));
            $sentMore = ($tokenPack !== '')
                ? self::sendGroupedDetail(
                    $phone,
                    $restMore !== '' ? $restMore : 'Voici la fin du détail.',
                    '',
                    array(
                        array('id' => 'pack_reserve', 'title' => 'Réserver ce voyage'),
                        array('id' => 'pack_rdv', 'title' => 'Prendre Rendez-vous'),
                    ),
                    $phoneId,
                    $tokenPack,
                    $restMore
                )
                : array('ok' => false, 'error' => 'pack_more');
            self::releaseReplyLock($phone);
            if ($messageId !== '' && $messageId !== 'catchup' && !empty($sentMore['ok'])) {
                self::markReplied($messageId);
            }
            return !empty($sentMore['ok']) ? array('ok' => true, 'error' => '') : $sentMore;
        }
        if (preg_match('/\[WA_BTN:pack_(reserve|rdv|dest)\]/i', $text, $packHit)
            || preg_match('/^pack_(reserve|rdv|dest)$/i', trim($text), $packHit)) {
            if ($dropStale()) {
                return array('ok' => true, 'error' => '', 'skipped' => 'stale');
            }
            $kind = strtolower((string) $packHit[1]);
            $map = array(
                'reserve' => array('Réserver ce voyage', 'https://paisiblefly.com/reservez-voyage'),
                'rdv' => array('Prendre Rendez-vous', 'https://paisiblefly.com/rendez-vous'),
                'dest' => array('Nos Destinations', 'https://paisiblefly.com/nos-destinations'),
            );
            $pair = $map[$kind] ?? null;
            $storePack = self::loadStore();
            $tokenPack = trim((string) ($storePack['access_token'] ?? ''));
            $cta = ($pair && $tokenPack !== '')
                ? self::sendCtaUrlSafe($phone, (string) $pair[0], (string) $pair[1], $phoneId, $tokenPack)
                : array('ok' => false, 'error' => 'pack_cta');
            self::releaseReplyLock($phone);
            if ($messageId !== '' && $messageId !== 'catchup' && !empty($cta['ok'])) {
                self::markReplied($messageId);
            }
            return !empty($cta['ok']) ? array('ok' => true, 'error' => '') : $cta;
        }
        if (preg_match('/\[WA_BTN:pchk_((?:PS|PB|PP|PC)-\d{3}-\d{3})\]/i', $text, $passHit)
            || preg_match('/^pchk_((?:PS|PB|PP|PC)-\d{3}-\d{3})$/i', trim($text), $passHit)) {
            if ($dropStale()) {
                return array('ok' => true, 'error' => '', 'skipped' => 'stale');
            }
            $passCode = strtoupper((string) $passHit[1]);
            $passUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode($passCode);
            $storePass = self::loadStore();
            $tokenPass = trim((string) ($storePass['access_token'] ?? ''));
            $ctaPass = ($tokenPass !== '')
                ? self::sendCtaUrlSafe($phone, 'Vérifier le dossier', $passUrl, $phoneId, $tokenPass)
                : array('ok' => false, 'error' => 'passport_cta');
            self::releaseReplyLock($phone);
            if ($messageId !== '' && $messageId !== 'catchup' && !empty($ctaPass['ok'])) {
                self::markReplied($messageId);
            }
            return !empty($ctaPass['ok']) ? array('ok' => true, 'error' => '') : $ctaPass;
        }
        if (preg_match('/\[WA_BTN:(rdvrep|rdvann)_(RDV-\d{3}-\d{3})\]/i', $text, $rdvHit)
            || preg_match('/^(rdvrep|rdvann)_(RDV-\d{3}-\d{3})$/i', trim($text), $rdvHit)) {
            if ($dropStale()) {
                return array('ok' => true, 'error' => '', 'skipped' => 'stale');
            }
            $rdvKind = strtolower((string) $rdvHit[1]);
            $rdvCode = strtoupper((string) $rdvHit[2]);
            $rdvPair = $rdvKind === 'rdvann'
                ? array('Annuler rendez-vous', 'https://paisiblefly.com/annulation-rendez-vous?code=' . rawurlencode($rdvCode))
                : array('Reporter rendez-vous', 'https://paisiblefly.com/reporter-rendez-vous?code=' . rawurlencode($rdvCode));
            $storeRdv = self::loadStore();
            $tokenRdv = trim((string) ($storeRdv['access_token'] ?? ''));
            $ctaRdv = ($tokenRdv !== '')
                ? self::sendCtaUrlSafe($phone, (string) $rdvPair[0], (string) $rdvPair[1], $phoneId, $tokenRdv)
                : array('ok' => false, 'error' => 'rdv_cta');
            self::releaseReplyLock($phone);
            if ($messageId !== '' && $messageId !== 'catchup' && !empty($ctaRdv['ok'])) {
                self::markReplied($messageId);
            }
            return !empty($ctaRdv['ok']) ? array('ok' => true, 'error' => '') : $ctaRdv;
        }
        if (preg_match('/\[WA_BTN:(nifchk|nifsrc)_(N-\d{3}-\d{3})\]/i', $text, $nifHit)
            || preg_match('/^(nifchk|nifsrc)_(N-\d{3}-\d{3})$/i', trim($text), $nifHit)) {
            if ($dropStale()) {
                return array('ok' => true, 'error' => '', 'skipped' => 'stale');
            }
            $nifKind = strtolower((string) $nifHit[1]);
            $nifOpen = strtoupper((string) $nifHit[2]);
            $nifPair = $nifKind === 'nifsrc'
                ? array('Recherche NIF', 'https://paisiblefly.com/recherche-nif')
                : array('Checking', 'https://paisiblefly.com/checking?code=' . rawurlencode($nifOpen));
            $storeNif = self::loadStore();
            $tokenNif = trim((string) ($storeNif['access_token'] ?? ''));
            $ctaNif = ($tokenNif !== '')
                ? self::sendCtaUrlSafe($phone, (string) $nifPair[0], (string) $nifPair[1], $phoneId, $tokenNif)
                : array('ok' => false, 'error' => 'nif_cta');
            self::releaseReplyLock($phone);
            if ($messageId !== '' && $messageId !== 'catchup' && !empty($ctaNif['ok'])) {
                self::markReplied($messageId);
            }
            return !empty($ctaNif['ok']) ? array('ok' => true, 'error' => '') : $ctaNif;
        }
        $reply = '';
        $isAdmin = false;
        $gate = array('done' => false);
        $safetyPhone = $phone;
        $safetyLine = $phoneId;
        register_shutdown_function(static function () use ($safetyPhone, $safetyLine, &$gate): void {
            if (!empty($gate['done']) || $safetyPhone === '' || $safetyLine === '') {
                return;
            }
            $gate['done'] = true;
            try {
                self::sendText(
                    $safetyPhone,
                    'Bonjour, je suis Keyna de Paisible Fly. J’ai bien reçu votre message.',
                    null,
                    $safetyLine
                );
            } catch (Throwable $eSafe) {
                self::logKeyna('keyna_safety_fail ' . $safetyPhone . ' ' . $eSafe->getMessage());
            }
        });
        $inboundVoice = (bool) preg_match('/^\[(média\s+)?audio\]/iu', trim($text))
            || (bool) preg_match('/^\[(?:message vocal|note vocale)\]/iu', trim($text));

        /* Raccourci KEY-1102 : sans passer par l’IA (réponse immédiate). */
        try {
            if (is_file(__DIR__ . '/PfKeynaAdminChat.php')) {
                require_once __DIR__ . '/PfKeynaAdminChat.php';
                if (class_exists('PfKeynaAdminChat', false)) {
                    $adminPack = PfKeynaAdminChat::tryHandle(
                        'meta:' . preg_replace('/\D+/', '', $phone),
                        $phone,
                        $name,
                        $text,
                        $cfg
                    );
                    if (is_array($adminPack) && !empty($adminPack['admin'])) {
                        $reply = trim((string) ($adminPack['reply'] ?? ''));
                        $isAdmin = true;
                    }
                }
            }
        } catch (Throwable $eAdm) {
            self::logKeyna('keyna_admin_fast_fail ' . $phone . ' ' . $eAdm->getMessage());
        }

        $uiButtons = array();
        $carousel = array();
        $packVoice = false;
        if (!$isAdmin) {
            try {
                $pack = self::keynaReplyPack($phone, $name, $text, $cfg, $messageId, $inboundVoice, $phoneId, $inboundMsg, $mediaPath, $mediaMime);
                $reply = (string) ($pack['reply'] ?? '');
                $isAdmin = !empty($pack['admin']);
                if (!$isAdmin && is_array($pack['buttons'] ?? null)) {
                    $uiButtons = $pack['buttons'];
                }
                if (!$isAdmin && is_array($pack['carousel'] ?? null)) {
                    $carousel = $pack['carousel'];
                }
                $packVoice = !empty($pack['wa_voice']);
            } catch (Throwable $e) {
                self::logKeyna('keyna_fail ' . $phone . ' ' . $e->getMessage());
                $reply = '';
            }
        }
        $reply = trim($reply);
        if ($reply === '') {
            $reply = class_exists('PfUnipile', false)
                ? PfUnipile::technicalFallbackReply($phone . '|' . $messageId . '|' . $phoneId)
                : 'Bonjour, je suis Keyna de Paisible Fly. Comment puis-je vous aider ?';
        }
        /*
         * Toujours répondre depuis le Phone number ID du webhook (celui qui a reçu « Bonjour »).
         * Sinon Meta renvoie 131047 (fenêtre 24 h sur un autre numéro).
         * +1 206-336-3620 et le numéro de la page Facebook (+1 206-336-3900) : chacun répond sur sa ligne.
         */
        $store = self::loadStore();
        /* Même ligne que le message reçu — sinon Meta 131047 et le téléphone reste vide. */
        if (trim($phoneId) === '') {
            self::releaseReplyLock($phone);
            self::logKeyna('answer no_page_cloud_id to=' . $phone);
            return array(
                'ok' => false,
                'error' => 'Pas d’ID Cloud pour 12063363900. Le System User doit voir ce compte, puis Actualiser.',
            );
        }
        $rawSend = preg_replace('/\D+/', '', trim($phoneId)) ?: '';
        if (strlen($rawSend) >= 14 && $rawSend !== '1318075988064309' && $rawSend !== '12063363620' && !self::isAccountId($rawSend)) {
            $sendFrom = $rawSend;
        } else {
            $sendFrom = self::canonicalPhoneId($phoneId, '', $store);
        }
        self::logKeyna('answer sendFrom=' . $sendFrom . ' raw=' . trim($phoneId) . ' to=' . $phone);
        if ($sendFrom === '') {
            self::releaseReplyLock($phone);
            return array(
                'ok' => false,
                'error' => 'Pas d’ID Cloud pour 12063363900. Le System User doit voir ce compte, puis Actualiser.',
            );
        }
        $plainReply = $reply;
        /* Déplacer toute URL du texte vers les boutons UI avant envoi. */
        if (!$isAdmin && class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'moveUrlsIntoInteractiveButtons')) {
            $moved = PfAgentAi::moveUrlsIntoInteractiveButtons($reply, array('buttons' => $uiButtons));
            $reply = (string) ($moved['reply'] ?? $reply);
            $uiButtons = is_array($moved['ui']['buttons'] ?? null) ? $moved['ui']['buttons'] : $uiButtons;
        }
        $replyButtons = $isAdmin ? array() : self::replyButtonsFromUi($uiButtons);
        $linkButtons = $isAdmin ? array() : self::linkButtonsFromReply($reply, $uiButtons);
        $reply = self::stripButtonUrls($reply, $linkButtons);
        /* Filet de sécurité : aucune URL http(s) ne doit rester dans le corps. */
        $reply = preg_replace('#https?://[^\s<>"\']+#iu', '', $reply) ?? $reply;
        $reply = preg_replace('#(?<!https://)(?<!http://)\b(?:www\.)?paisiblefly\.com/[^\s<>"\']+#iu', '', $reply) ?? $reply;
        $reply = trim((string) preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]{2,}/', ' ', $reply) ?? $reply));
        if ($reply === '') {
            $reply = class_exists('PfUnipile', false)
                ? PfUnipile::technicalFallbackReply($phone . '|strip|' . $messageId . '|' . $phoneId)
                : 'Bonjour, je suis Keyna de Paisible Fly. Comment puis-je vous aider ?';
        }
        self::sendTypingIndicator($sendFrom !== '' ? $sendFrom : $phoneId, $messageId);
        $sent = array('ok' => false, 'error' => 'send_pending');
        $groupedImg = '';
        $isGroupedDetail = false;
        $jobApply = null;
        $oeCheck = null;
        $nLinkBtns = 0;
        foreach ($uiButtons as $gb) {
            if (!is_array($gb)) {
                continue;
            }
            $gAct = strtolower(trim((string) ($gb['action'] ?? $gb['id'] ?? '')));
            $gUrl = trim((string) ($gb['url'] ?? ''));
            $gLab = trim((string) ($gb['label'] ?? $gb['title'] ?? ''));
            if ($gAct === 'show_image' && $groupedImg === '') {
                $groupedImg = trim((string) ($gb['url'] ?? $gb['image'] ?? $gb['image_url'] ?? ''));
            }
            if ($gAct !== 'show_image' && preg_match('#^https?://#i', $gUrl)) {
                $nLinkBtns++;
            }
            if ($oeCheck === null && $gAct !== 'show_image' && (
                strcasecmp($gLab, 'Checking') === 0
                || strcasecmp($gLab, 'Checkin') === 0
                || stripos($gUrl, '/checking') !== false
            )) {
                $oeCheck = array(
                    'label' => 'Checking',
                    'url' => $gUrl !== '' ? $gUrl : 'https://paisiblefly.com/checking',
                );
            }
            if ($jobApply === null && (
                stripos($gUrl, 'paisiblefly.com/from-jobs') !== false
                || strcasecmp($gLab, 'Postulez') === 0
            )) {
                $jobApply = array(
                    'label' => $gLab !== '' ? $gLab : 'Postulez',
                    'url' => $gUrl !== '' ? $gUrl : 'https://paisiblefly.com/from-jobs',
                );
            }
            if ($gAct === 'pack_reserve' || $gAct === 'pack_rdv' || $gAct === 'pack_dest') {
                $isGroupedDetail = true;
            }
            if (strpos($gAct, 'svc_') === 0 && $groupedImg !== '') {
                $isGroupedDetail = true;
            }
        }
        $nifCode = '';
        $nifSearchUrl = 'https://paisiblefly.com/recherche-nif';
        $isNifCard = false;
        if ($oeCheck !== null && preg_match('/\b(N-\d{3}-\d{3})\b/i', $reply . ' ' . (string) ($oeCheck['url'] ?? ''), $nifMm)) {
            $nifCode = strtoupper((string) $nifMm[1]);
            $nifPools = array($linkButtons, $uiButtons);
            foreach ($nifPools as $nifPool) {
                foreach ($nifPool as $nb) {
                    if (!is_array($nb)) {
                        continue;
                    }
                    $nu = strtolower(trim((string) ($nb['url'] ?? '')));
                    $nl = strtolower(trim((string) ($nb['label'] ?? $nb['title'] ?? '')));
                    if (strpos($nu, 'recherche-nif') !== false || strpos($nl, 'recherche nif') !== false) {
                        if ($nu !== '' && preg_match('#^https?://#i', (string) ($nb['url'] ?? ''))) {
                            $nifSearchUrl = (string) $nb['url'];
                        }
                        $isNifCard = true;
                        break 2;
                    }
                }
            }
            if ($isNifCard && stripos($reply, 'Demande NIF') === false && stripos($reply, 'Voici ce que je trouve') === false) {
                $isNifCard = false;
            }
        }
        $catOnly = array();
        foreach ($replyButtons as $rb) {
            if (!is_array($rb)) {
                continue;
            }
            $catOnly[] = strtolower(trim((string) ($rb['id'] ?? '')));
        }
        sort($catOnly);
        $isCatMenu = ($catOnly === array('cat_site', 'cat_special'));
        $rdvOffer = null;
        if (!$isAdmin && preg_match('/CP-\d{2,5}-\d{2,5}/i', $reply)) {
            foreach ($uiButtons as $gb) {
                if (!is_array($gb)) {
                    continue;
                }
                $gUrl = trim((string) ($gb['url'] ?? ''));
                if (stripos($gUrl, 'paisiblefly.com/rendez-vous') !== false) {
                    $rdvOffer = array(
                        'label' => 'Prendre rendez-vous',
                        'url' => 'https://paisiblefly.com/rendez-vous',
                    );
                    break;
                }
            }
        }
        if ($dropStale()) {
            return array('ok' => true, 'error' => '', 'skipped' => 'stale');
        }
        try {
            @set_time_limit(90);
            if ($isCatMenu && !$isAdmin) {
                $tokenG = trim((string) ($store['access_token'] ?? ''));
                $sent = self::sendCategoryMenuBlock(
                    $phone,
                    $reply,
                    $sendFrom !== '' ? $sendFrom : $phoneId,
                    $tokenG
                );
                if (empty($sent['ok'])) {
                    $sent = self::sendReplyButtons(
                        $phone,
                        $reply !== '' ? $reply : 'Choisissez une catégorie :',
                        array(
                            array('id' => 'cat_site', 'title' => 'Destinations du site'),
                            array('id' => 'cat_special', 'title' => 'Offres Spéciales'),
                        ),
                        $sendFrom !== '' ? $sendFrom : $phoneId,
                        $tokenG,
                        $reply
                    );
                }
            } elseif ($rdvOffer !== null && !$isAdmin) {
                $tokenG = trim((string) ($store['access_token'] ?? ''));
                $sent = self::sendCtaUrl(
                    $phone,
                    $reply,
                    'Prendre rendez-vous',
                    'https://paisiblefly.com/rendez-vous',
                    $sendFrom !== '' ? $sendFrom : $phoneId,
                    $tokenG,
                    $groupedImg
                );
                if (empty($sent['ok'])) {
                    $sent = self::sendCtaUrl(
                        $phone,
                        $reply,
                        'Prendre rendez-vous',
                        'https://paisiblefly.com/rendez-vous',
                        $sendFrom !== '' ? $sendFrom : $phoneId,
                        $tokenG,
                        ''
                    );
                }
            } elseif ($isNifCard && !$isAdmin) {
                $tokenG = trim((string) ($store['access_token'] ?? ''));
                $nifPhoto = $groupedImg;
                if ($nifPhoto === '' && $nifCode !== '' && class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'nifCandidatePhotoUrl')) {
                    $nifPhoto = PfAgentAi::nifCandidatePhotoUrl($nifCode);
                }
                /* Un seul bloc : photo du formulaire, texte en paragraphes, Checking puis Recherche NIF. */
                $sent = self::sendNifDossierBlock(
                    $phone,
                    $reply,
                    $nifPhoto,
                    (string) ($oeCheck['url'] ?? ''),
                    $nifSearchUrl,
                    $sendFrom !== '' ? $sendFrom : $phoneId,
                    $tokenG,
                    $nifCode
                );
            } elseif ($oeCheck !== null && $jobApply === null && !$isAdmin && ($nLinkBtns <= 1 || ($forceVisaCard = (bool) preg_match('/V-\d{3}-\d{3}/', $reply . ' ' . (string) ($oeCheck['url'] ?? ''))))) {
                $tokenG = trim((string) ($store['access_token'] ?? ''));
                $tvForceCode = '';
                $blobCheck = $reply . ' ' . (string) ($oeCheck['url'] ?? '');
                if (preg_match('/TV-\d{3}-\d{3}/i', $blobCheck, $tvForceM)
                    || preg_match('/[?&]code=(TV-\d{3}-\d{3})/i', (string) ($oeCheck['url'] ?? ''), $tvForceM)) {
                    $tvForceCode = strtoupper($tvForceM[1] ?? $tvForceM[0]);
                }
                if ($groupedImg === '' && class_exists('PfAgentAi', false)) {
                    if ($tvForceCode !== '' && method_exists('PfAgentAi', 'tombolaCandidatePhotoUrl')) {
                        $groupedImg = PfAgentAi::tombolaCandidatePhotoUrl($tvForceCode);
                    } elseif (method_exists('PfAgentAi', 'jobsCandidatePhotoUrl')
                        && preg_match('/OE-\d{3}-\d{3}/', $blobCheck, $oeM)) {
                        $groupedImg = PfAgentAi::jobsCandidatePhotoUrl($oeM[0]);
                    } elseif (method_exists('PfAgentAi', 'visaCandidatePhotoUrl')
                        && preg_match('/V-\d{3}-\d{3}/', $blobCheck, $vM)) {
                        $groupedImg = PfAgentAi::visaCandidatePhotoUrl($vM[0]);
                    }
                }
                if ($tvForceCode !== '' && $groupedImg === '') {
                    $groupedImg = class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'tombolaCandidatePhotoUrl')
                        ? PfAgentAi::tombolaCandidatePhotoUrl($tvForceCode)
                        : ('https://paisiblefly.com/checking?code=' . rawurlencode($tvForceCode) . '&photo=1');
                }
                /* Un seul bloc WhatsApp : photo (header) + texte + bouton Checking. */
                $sent = self::sendCtaUrl(
                    $phone,
                    $reply,
                    'Checking',
                    (string) $oeCheck['url'],
                    $sendFrom !== '' ? $sendFrom : $phoneId,
                    $tokenG,
                    $groupedImg
                );
                if (empty($sent['ok'])) {
                    $sent = self::sendCtaUrl(
                        $phone,
                        $reply,
                        'Checking',
                        (string) $oeCheck['url'],
                        $sendFrom !== '' ? $sendFrom : $phoneId,
                        $tokenG,
                        ''
                    );
                }
                if (empty($sent['ok'])) {
                    $sent = self::sendCtaUrlSafe($phone, 'Checking', (string) $oeCheck['url'], $sendFrom !== '' ? $sendFrom : $phoneId, $tokenG);
                    if (empty($sent['ok'])) {
                        $sent = self::deliver($phone, $reply, $cfg, $sendFrom, array($oeCheck), $plainReply, 'ai', array(), $carousel, $messageId);
                    }
                }
                /* OE/V seulement : photo séparée si le header CTA a échoué. TV reste dans le même bloc. */
                if ($tvForceCode === '' && $groupedImg !== '' && empty($sent['image'])) {
                    try {
                        self::sendShowImagesFromUi($phone, array(array(
                            'label' => 'Photo',
                            'url' => $groupedImg,
                            'image' => $groupedImg,
                            'action' => 'show_image',
                        )), $sendFrom !== '' ? $sendFrom : $phoneId);
                    } catch (Throwable $eImgOe) {
                        self::logKeyna('oe_photo_fail ' . $phone . ' ' . $eImgOe->getMessage());
                    }
                }
            } elseif ($jobApply !== null && !$isAdmin) {
                $tokenG = trim((string) ($store['access_token'] ?? ''));
                $sent = self::sendCtaUrl(
                    $phone,
                    $reply,
                    (string) $jobApply['label'],
                    (string) $jobApply['url'],
                    $sendFrom !== '' ? $sendFrom : $phoneId,
                    $tokenG,
                    $groupedImg
                );
                if (empty($sent['ok'])) {
                    $sent = self::deliver($phone, $reply, $cfg, $sendFrom, $linkButtons, $plainReply, 'ai', $replyButtons, $carousel, $messageId);
                }
            } elseif ($isGroupedDetail && !$isAdmin) {
                $tokenG = trim((string) ($store['access_token'] ?? ''));
                $sent = self::sendGroupedDetail(
                    $phone,
                    $reply,
                    $groupedImg,
                    $replyButtons,
                    $sendFrom !== '' ? $sendFrom : $phoneId,
                    $tokenG,
                    $plainReply
                );
                if (empty($sent['ok'])) {
                    $sent = self::deliver($phone, $reply, $cfg, $sendFrom, $linkButtons, $plainReply, 'ai', $replyButtons, $carousel, $messageId);
                }
            } else {
                /* Cartes destinations, puis boutons (liens en cta_url). Le texte seul est le repli. */
                $sent = self::deliver($phone, $reply, $cfg, $sendFrom, $linkButtons, $plainReply, 'ai', $replyButtons, $carousel, $messageId);
            }
        } catch (Throwable $eSend) {
            self::logKeyna('keyna_deliver_throw ' . $phone . ' ' . $eSend->getMessage());
            $sent = array('ok' => false, 'error' => $eSend->getMessage());
        }
        if (empty($sent['ok'])) {
            $fallbackText = trim($plainReply) !== '' ? $plainReply : $reply;
            if ($fallbackText === '') {
                $fallbackText = 'Bonjour, je suis Keyna de Paisible Fly. Comment puis-je vous aider ?';
            }
            try {
                $plainSent = self::sendText($phone, $fallbackText, $cfg, $sendFrom);
                if (!empty($plainSent['ok'])) {
                    self::logKeyna('keyna_plain_ok to=' . $phone . ' line=' . $sendFrom);
                    $sent = array('ok' => true, 'error' => '');
                    $gate['done'] = true;
                } else {
                    $sent = $plainSent;
                }
            } catch (Throwable $eTxt) {
                self::logKeyna('keyna_plain_fail ' . $phone . ' ' . $eTxt->getMessage());
            }
        }
        self::releaseReplyLock($phone);
        if ($messageId !== '' && $messageId !== 'catchup' && !empty($sent['ok'])) {
            self::markReplied($messageId);
        }
        if (empty($sent['ok'])) {
            self::logKeyna('keyna_send_fail ' . $phone . ' ' . (string) ($sent['error'] ?? ''));
            return array('ok' => false, 'error' => (string) ($sent['error'] ?? 'Envoi Keyna refusé.'));
        }
        $gate['done'] = true;

        /* Affiches / adresse (show_image) après le texte + boutons. */
        if (!$isAdmin) {
            $addrImgs = array();
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'agencyAddressImageUrls')) {
                $addrImgs = PfAgentAi::agencyAddressImageUrls();
            } elseif (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'agencyAddressImageUrl')) {
                $addrImgs = array(PfAgentAi::agencyAddressImageUrl());
            }
            $looksAddr = (bool) preg_match(
                '/lokolela|voici l[\'’]?homme|notre adresse|adresse [àa] kinshasa|bureau.{0,40}kinshasa/ui',
                $plainReply . ' ' . $reply
            );
            $askedAddr = class_exists('PfAgentAi', false)
                && method_exists('PfAgentAi', 'userAsksAgencyAddress')
                && PfAgentAi::userAsksAgencyAddress($text);
            if ($addrImgs && ($askedAddr || $looksAddr)) {
                $have = array();
                foreach ($uiButtons as $b) {
                    if (!is_array($b) || strtolower(trim((string) ($b['action'] ?? ''))) !== 'show_image') {
                        continue;
                    }
                    $u = strtolower(trim((string) ($b['url'] ?? $b['image'] ?? $b['image_url'] ?? '')));
                    if ($u !== '') {
                        $have[$u] = true;
                    }
                }
                $labels = array('Photo du bureau', 'Plan d’accès');
                foreach (array_reverse($addrImgs) as $i => $addrImg) {
                    $addrImg = trim((string) $addrImg);
                    if ($addrImg === '' || isset($have[strtolower($addrImg)])) {
                        continue;
                    }
                    $lab = (strpos($addrImg, 'acces') !== false) ? 'Plan d’accès' : 'Photo du bureau';
                    array_unshift($uiButtons, array(
                        'label' => $lab,
                        'url' => $addrImg,
                        'image' => $addrImg,
                        'action' => 'show_image',
                    ));
                }
            }
            if ($uiButtons && !$isGroupedDetail && $jobApply === null && $oeCheck === null) {
                try {
                    self::sendShowImagesFromUi($phone, $uiButtons, $sendFrom !== '' ? $sendFrom : $phoneId);
                } catch (Throwable $eImg) {
                    self::logKeyna('keyna_show_image_fail ' . $phone . ' ' . $eImg->getMessage());
                }
            }
        }

        /*
         * WhatsApp : note vocale obligatoire dès que la réponse a 2 paragraphes.
         * Messages courts : comme avant (vocal reçu, demande audio, détail d’offre).
         */
        $voice = array('ok' => false, 'error' => '');
        $wantVoice = false;
        $hasCarousel = is_array($carousel['cards'] ?? null) && $carousel['cards'] !== array();
        if (!$isAdmin && is_file(__DIR__ . '/PfUnipile.php')) {
            require_once __DIR__ . '/PfUnipile.php';
            if (class_exists('PfUnipile', false)) {
                $twoParas = method_exists('PfUnipile', 'replyHasTwoParagraphs')
                    && PfUnipile::replyHasTwoParagraphs($reply);
                $wantVoice = $inboundVoice
                    || !empty($packVoice)
                    || PfUnipile::wantsVoiceReply($text)
                    || PfUnipile::shouldNarrateDetails($text, $reply)
                    || $twoParas;
                if ($hasCarousel && !$twoParas && !$inboundVoice && empty($packVoice)
                    && !PfUnipile::wantsVoiceReply($text)) {
                    $wantVoice = false;
                }
                if ($isGroupedDetail) {
                    $wantVoice = true;
                }
                if ($isCatMenu) {
                    $wantVoice = false;
                }
            }
        }
        if ($wantVoice) {
            $voice = self::deliverVoice($phone, $reply, $cfg, $sendFrom);
        }
        self::logKeyna(
            'keyna_ok to=' . $phone
            . ' chars=' . strlen($reply)
            . ' admin=' . ($isAdmin ? '1' : '0')
            . ' voice=' . (!empty($voice['ok']) ? '1' : '0')
            . ($wantVoice ? '' : ' voice_skip=1')
            . (!empty($voice['error']) ? (' ' . $voice['error']) : '')
        );
        /* Apprentissage continu depuis l’inbox Meta (style Business Agent). */
        try {
            if (is_file(__DIR__ . '/PfKeynaMetaLearn.php')) {
                require_once __DIR__ . '/PfKeynaMetaLearn.php';
                if (class_exists('PfKeynaMetaLearn', false)) {
                    PfKeynaMetaLearn::harvest($cfg);
                }
            }
        } catch (Throwable $eLearn) {
        }
        return array('ok' => true, 'error' => '', 'voice' => !empty($voice['ok']));
    }

    /**
     * @param list<array{label:string,url:string}> $buttons
     * @param list<array<string,mixed>> $replyButtons
     * @param array<string,mixed> $carousel
     * @return array{ok:bool,error:string}
     */
    private static function deliver(
        string $to,
        string $text,
        $cfg,
        string $preferredPhoneId,
        array $buttons = array(),
        string $plainFallback = '',
        string $actor = 'ai',
        array $replyButtons = array(),
        array $carousel = array(),
        string $inboundMessageId = ''
    ): array {
        self::$outActor = $actor === 'human' ? 'human' : 'ai';
        $store = self::loadStore();
        $ids = self::senderPhoneIds($preferredPhoneId, $store);
        if (!$ids) {
            $asked = preg_replace('/\D+/', '', $preferredPhoneId) ?: '';
            if ($asked === '12063363900') {
                return array(
                    'ok' => false,
                    'error' => 'Le numéro de la page 12063363900 n’a pas encore de Phone number ID Cloud. Cliquez Actualiser. La réponse partira de ce numéro, pas du principal.',
                );
            }
            return array(
                'ok' => false,
                'error' => 'Meta refuse cet identifiant (souvent l’ID du compte WABA, pas le Phone number ID). Dans Meta → WhatsApp → Configuration API, copiez le Phone number ID du numéro qui a reçu le message.',
            );
        }
        $last = array('ok' => false, 'error' => 'Envoi refusé par Meta.');
        $used = '';
        $token = trim((string) ($store['access_token'] ?? ''));
        $cards = is_array($carousel['cards'] ?? null) ? $carousel['cards'] : array();
        foreach ($ids as $id) {
            $used = $id;
            self::sendTypingIndicator($id, $inboundMessageId);
            $catIds = array();
            foreach ($replyButtons as $rb) {
                if (!is_array($rb)) {
                    continue;
                }
                $catIds[] = strtolower(trim((string) ($rb['id'] ?? '')));
            }
            sort($catIds);
            if ($token !== '' && $catIds === array('cat_site', 'cat_special')) {
                $menuPhoto = 'https://paisiblefly.com/menu-visa.jpeg';
                $menuBody = trim($text);
                if ($menuBody === '') {
                    $menuBody = "Nous avons 2 catégories de destinations :\n1. Destinations du site\n2. Offres Spéciales (visa)\n\nChoisissez une catégorie ci-dessous :";
                }
                $last = self::sendGroupedDetail($to, $menuBody, $menuPhoto, $replyButtons, $id, $token, $menuBody);
                if (empty($last['ok'])) {
                    try {
                        self::sendImageMessage($to, $id, $token, '', $menuPhoto, '');
                    } catch (Throwable $eMenuPhoto) {
                        self::logKeyna('menu_photo_fail ' . $eMenuPhoto->getMessage());
                    }
                    $last = self::sendReplyButtons($to, $menuBody, $replyButtons, $id, $token, $menuBody);
                }
                if (!empty($last['ok'])) {
                    return array('ok' => true, 'error' => '');
                }
                continue;
            }
            if ($cards && $token !== '') {
                $last = self::sendDestinationCarousel($to, $text, $carousel, $id, $token, $plainFallback, $inboundMessageId);
                $singleCp = count($cards) === 1 && (bool) preg_match(
                    '/CP-\d{2,5}-\d{2,5}/',
                    json_encode($cards[0], JSON_UNESCAPED_UNICODE) . ' ' . $text
                );
                if (!empty($last['ok']) && $replyButtons && !$singleCp) {
                    $follow = trim((string) ($carousel['followup'] ?? ''));
                    if ($follow === '') {
                        $follow = 'Souhaitez-vous consulter d’autres offres disponibles, ou voir nos destinations reconnues sur le site ?';
                    }
                    $nav = self::sendReplyButtons($to, $follow, $replyButtons, $id, $token, '');
                    if (!empty($nav['ok'])) {
                        $last = $nav;
                    }
                }
            } elseif (($replyButtons || $buttons) && $token !== '') {
                $anyOk = false;
                /* Liens URL = toujours boutons cta_url (jamais dans le texte). Priorité NIF/formulaires. */
                if ($buttons) {
                    $linkBody = $replyButtons ? $text : $text;
                    $oneLink = self::sendWithLinkButtons($to, $linkBody, $buttons, $id, $token, $plainFallback);
                    if (!empty($oneLink['ok'])) {
                        $anyOk = true;
                        $last = $oneLink;
                    }
                }
                /* Puis boutons de réponse (formules / menus) — corps court si le texte est déjà parti avec les CTA. */
                if ($replyButtons) {
                    $btnChunks = array_chunk($replyButtons, 3);
                    foreach ($btnChunks as $bi => $chunk) {
                        if ($buttons && $bi === 0) {
                            $chunkBody = 'Autres options :';
                        } elseif ($bi === 0) {
                            $chunkBody = $text;
                        } else {
                            $chunkBody = 'Autres options :';
                        }
                        $fb = (!$buttons && $bi === 0) ? $plainFallback : '';
                        $menuIds = array();
                        foreach ($chunk as $menuBtn) {
                            if (!is_array($menuBtn)) {
                                continue;
                            }
                            $menuIds[] = strtolower(trim((string) ($menuBtn['id'] ?? '')));
                        }
                        sort($menuIds);
                        if ($menuIds === array('cat_site', 'cat_special')) {
                            $one = self::sendGroupedDetail(
                                $to,
                                $chunkBody,
                                'https://paisiblefly.com/menu-visa.jpeg',
                                $chunk,
                                $id,
                                $token,
                                $fb
                            );
                            if (empty($one['ok'])) {
                                try {
                                    self::sendImageMessage($to, $id, $token, '', 'https://paisiblefly.com/menu-visa.jpeg', '');
                                } catch (Throwable $eMenuPhoto) {
                                    self::logKeyna('menu_photo_fail ' . $eMenuPhoto->getMessage());
                                }
                                $one = self::sendReplyButtons($to, $chunkBody, $chunk, $id, $token, $fb);
                            }
                        } else {
                            $one = self::sendReplyButtons($to, $chunkBody, $chunk, $id, $token, $fb);
                        }
                        if (!empty($one['ok'])) {
                            $anyOk = true;
                            $last = $one;
                        }
                    }
                }
                if (!$anyOk) {
                    $last = self::sendText($to, $plainFallback !== '' ? $plainFallback : $text, $cfg, $id);
                }
            } else {
                $last = self::sendText($to, $text, $cfg, $id);
            }
            if (!empty($last['ok'])) {
                return array('ok' => true, 'error' => '');
            }
        }
        $err = (string) ($last['error'] ?? 'Envoi refusé.');
        return array('ok' => false, 'error' => $err);
    }

    /**
     * Boutons quick-reply (interactive.button) — max. 3.
     *
     * @param list<array<string,mixed>> $uiButtons
     * @return list<array{id:string,title:string}>
     */
    private static function replyButtonsFromUi(array $uiButtons): array
    {
        $out = array();
        $seen = array();
        $allowed = array(
            'cat_site' => true, 'cat_special' => true, 'cat_limited' => true,
            'dest_fam_site' => true, 'dest_fam_sure' => true, 'dest_fam_limited' => true,
            'dest_list_yes' => true, 'dest_list_no' => true,
            'dest_interest' => true,
            'svc_menu' => true, 'svc_passeport' => true, 'svc_visa' => true,
            'svc_immigration' => true, 'svc_resa' => true, 'svc_fret' => true,
            'svc_more1' => true, 'svc_more2' => true, 'svc_jeu' => true, 'svc_boutique' => true,
            'svc_pp_basic' => true, 'svc_pp_standard' => true, 'svc_pp_premium' => true,
            'svc_pp_credit' => true, 'svc_pp_more' => true, 'svc_pp_diff' => true,
            'svc_imm_dv' => true, 'svc_imm_express' => true,
            'svc_resa_hotel' => true, 'svc_resa_avion' => true,
            'follow_channel' => true, 'already_following' => true,
            'suivez_nous' => true, 'deja_suivi' => true,
            'pack_reserve' => true, 'pack_rdv' => true, 'pack_dest' => true, 'pack_more' => true,
        );
        foreach ($uiButtons as $b) {
            if (!is_array($b) || count($out) >= 9) {
                break;
            }
            $action = strtolower(trim((string) ($b['action'] ?? '')));
            $id = trim((string) ($b['id'] ?? $b['payload'] ?? ''));
            $url = trim((string) ($b['url'] ?? ''));
            $label = trim((string) ($b['label'] ?? $b['title'] ?? ''));
            if ($url !== '' && preg_match('#^https?://#i', $url)) {
                continue;
            }
            if ($id === '' && isset($allowed[$action])) {
                $id = $action;
            }
            if ($id === '' && $action === 'dest_interest') {
                $id = 'interest_' . preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($b['code'] ?? 'dest'));
            }
            if ($id === '' || $label === '') {
                continue;
            }
            if (!preg_match('/^(cat_|interest_|dest_|svc_|follow_|already_|pack_)/i', $id) && !isset($allowed[$action])) {
                continue;
            }
            $key = strtolower($id);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = array(
                'id' => substr($id, 0, 256),
                'title' => self::clipButtonLabel($label),
            );
        }
        return $out;
    }

    /**
     * Force l’envoi des boutons interactifs Meta (ne tombe plus en texte silencieux).
     *
     * @param list<array{id:string,title:string}> $buttons
     * @return array{ok:bool,error:string}
     */
    private static function sendReplyButtons(
        string $to,
        string $body,
        array $buttons,
        string $phoneId,
        string $token,
        string $plainFallback,
        bool $allowTextFallback = true
    ): array {
        $body = trim($body);
        if ($body === '') {
            $body = 'Choisissez une option :';
        }
        $blen = function_exists('mb_strlen') ? mb_strlen($body, 'UTF-8') : strlen($body);
        if ($blen > 1024) {
            $body = function_exists('mb_substr') ? mb_substr($body, 0, 1024, 'UTF-8') : substr($body, 0, 1024);
        }
        $cleanButtons = array();
        foreach (array_slice($buttons, 0, 3) as $i => $b) {
            $id = trim((string) ($b['id'] ?? ''));
            $title = self::clipButtonLabel((string) ($b['title'] ?? ''));
            if ($id === '') {
                $id = 'btn_' . ($i + 1);
            }
            if ($title === '') {
                $title = 'Option ' . ($i + 1);
            }
            $cleanButtons[] = array('id' => substr($id, 0, 256), 'title' => $title);
        }
        if ($cleanButtons === array()) {
            return self::sendText($to, $plainFallback !== '' ? $plainFallback : $body, null, $phoneId);
        }

        $attempts = array(
            array('body' => $body, 'buttons' => $cleanButtons),
            array(
                'body' => 'Choisissez une option :',
                'buttons' => array_map(static function ($b) {
                    return array(
                        'id' => $b['id'],
                        'title' => self::asciiButtonTitle($b['title']),
                    );
                }, $cleanButtons),
            ),
        );
        $lastErr = '';
        foreach ($attempts as $attempt) {
            $btnPayload = array();
            foreach ($attempt['buttons'] as $b) {
                $btnPayload[] = array(
                    'type' => 'reply',
                    'reply' => array(
                        'id' => (string) $b['id'],
                        'title' => (string) $b['title'],
                    ),
                );
            }
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'interactive',
                    'interactive' => array(
                        'type' => 'button',
                        'body' => array('text' => (string) $attempt['body']),
                        'action' => array('buttons' => $btnPayload),
                    ),
                ), $token);
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
                self::logKeyna('reply_btn_fail ' . $lastErr);
                continue;
            }
            if (!empty($res['messages'][0]['id'])) {
                self::storeMessage($to, self::lineLabel($phoneId), (string) $attempt['body'], 'out', array(), array(
                    'phone_number_id' => $phoneId,
                    'line_display' => self::lineLabel($phoneId),
                    'id' => (string) ($res['messages'][0]['id'] ?? ''),
                    'actor' => 'ai',
                    'buttons' => $attempt['buttons'],
                ));
                self::logKeyna('reply_btn_ok to=' . $to . ' n=' . count($btnPayload));
                return array('ok' => true, 'error' => '');
            }
            $lastErr = 'reply_btn_no_id';
        }
        /* Dernier recours : 1 bouton par message (Meta refuse parfois 3 d’un coup). */
        $any = false;
        foreach ($cleanButtons as $b) {
            try {
                $res = self::graphPost('/' . $phoneId . '/messages', array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'interactive',
                    'interactive' => array(
                        'type' => 'button',
                        'body' => array('text' => $body),
                        'action' => array(
                            'buttons' => array(
                                array(
                                    'type' => 'reply',
                                    'reply' => array(
                                        'id' => (string) $b['id'],
                                        'title' => self::asciiButtonTitle((string) $b['title']),
                                    ),
                                ),
                            ),
                        ),
                    ),
                ), $token);
                if (!empty($res['messages'][0]['id'])) {
                    $any = true;
                    self::storeMessage($to, self::lineLabel($phoneId), $body, 'out', array(), array(
                        'phone_number_id' => $phoneId,
                        'line_display' => self::lineLabel($phoneId),
                        'id' => (string) ($res['messages'][0]['id'] ?? ''),
                        'actor' => 'ai',
                        'buttons' => array($b),
                    ));
                }
            } catch (Throwable $eOne) {
                $lastErr = $eOne->getMessage();
                self::logKeyna('reply_btn_one_fail ' . $lastErr);
            }
        }
        if ($any) {
            return array('ok' => true, 'error' => '');
        }
        self::logKeyna('reply_btn_giveup ' . $lastErr);
        if (!$allowTextFallback) {
            return array('ok' => false, 'error' => $lastErr !== '' ? $lastErr : 'reply_btn_fail');
        }
        $lines = array($body, '');
        foreach ($cleanButtons as $i => $b) {
            $lines[] = ($i + 1) . '. ' . $b['title'];
        }
        $lines[] = '';
        $lines[] = 'Répondez avec le numéro de l’option.';
        return self::sendText($to, implode("\n", $lines), null, $phoneId);
    }

    private static function asciiButtonTitle(string $title): string
    {
        $title = self::clipButtonLabel($title);
        $map = array(
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'Ç' => 'C', 'É' => 'E', 'È' => 'E',
            '’' => "'", '`' => "'",
        );
        $title = strtr($title, $map);
        $title = preg_replace('/[^A-Za-z0-9 \'\-]/', '', $title) ?? $title;
        $title = trim((string) preg_replace('/\s+/', ' ', $title));
        if ($title === '') {
            $title = 'OK';
        }
        return self::clipButtonLabel($title);
    }

    /**
     * Carrousel WhatsApp horizontal (gauche ↔ droite) :
     * type interactive + interactive.type = carousel.
     *
     * @param array<string,mixed> $carousel
     * @return array{ok:bool,error:string}
     */
    /** Deux phrases variables sous le titre CP, pour ne pas répéter le même texte. */
    public static function cpOfferFollowText(string $seed = ''): string
    {
        $hints = array(
            "Si l’offre sur l’image vous intéresse, cliquez sur le bouton\n*Ça m’intéresse*\nqui est en bas.",
            "Cette image vous convient ? Touchez le bouton\n*Ça m’intéresse*\nen bas du message.",
            "Pour donner suite à l’offre affichée, utilisez\n*Ça m’intéresse*\nle bouton situé en bas.",
            "L’image vous plaît ? Appuyez sur\n*Ça m’intéresse*\njuste en dessous.",
            "Si vous voulez cette offre, le bouton\n*Ça m’intéresse*\nvous attend en bas.",
            "Intéressé par ce que montre l’image ? Choisissez\n*Ça m’intéresse*\nen bas de ce message.",
            "Pour nous dire que cette offre vous tente, cliquez sur\n*Ça m’intéresse*\nen bas.",
            "Cette proposition vous parle ? Le bouton\n*Ça m’intéresse*\nest en bas, il suffit d’appuyer.",
        );
        $asks = array(
            'Souhaitez-vous voir d’autres offres encore ouvertes, ou parcourir les destinations présentées sur le site ?',
            'Je peux aussi vous montrer d’autres formules disponibles, ou les destinations du site. Que préférez-vous ?',
            'Voulez-vous découvrir d’autres propositions, ou regarder les destinations affichées sur le site ?',
            'On continue avec d’autres offres en cours, ou je vous emmène vers les destinations du site ?',
            'Préférez-vous d’autres suggestions encore disponibles, ou les destinations publiées sur notre site ?',
            'Je peux vous proposer autre chose, ou vous guider vers les destinations du site. Qu’est-ce qui vous va ?',
            'Envie de voir d’autres opportunités, ou de découvrir les destinations présentes sur le site ?',
            'Dois-je vous présenter d’autres offres, ou les destinations que l’agence met en avant sur le site ?',
        );
        $salt = $seed . '|' . microtime(true) . '|' . random_int(1, 999983);
        $i = abs((int) crc32($salt . '|hint')) % count($hints);
        $j = abs((int) crc32($salt . '|ask')) % count($asks);
        return $hints[$i] . "\n\n" . $asks[$j];
    }

    private static function sendDestinationCarousel(
        string $to,
        string $text,
        array $carousel,
        string $phoneId,
        string $token,
        string $plainFallback,
        string $inboundMessageId = ''
    ): array {
        $cardsIn = is_array($carousel['cards'] ?? null) ? $carousel['cards'] : array();
        $body = trim((string) ($carousel['body'] ?? ''));
        if ($body === '') {
            $body = 'Découvrez nos produits ici :';
        }
        /* Toutes les cartes, en lots de 10 (limite Meta par carrousel horizontal). */
        $prepared = array();
        foreach ($cardsIn as $c) {
            if (!is_array($c)) {
                continue;
            }
            $title = trim((string) ($c['title'] ?? $c['body'] ?? ''));
            $image = trim((string) ($c['image'] ?? $c['image_url'] ?? ''));
            $payload = trim((string) ($c['payload'] ?? ''));
            if ($payload === '') {
                $cid = trim((string) ($c['id'] ?? ''));
                $payload = $cid !== '' ? ('interest_' . $cid) : '';
            }
            $btn = trim((string) ($c['button'] ?? 'Ça m’intéresse'));
            if ($title === '' || $payload === '') {
                continue;
            }
            if (function_exists('mb_strlen') && mb_strlen($title, 'UTF-8') > 160) {
                $title = rtrim(mb_substr($title, 0, 157, 'UTF-8')) . '…';
            } elseif (strlen($title) > 160) {
                $title = rtrim(substr($title, 0, 157)) . '...';
            }
            if ($image === '') {
                $image = 'https://paisiblefly.com/favicon.png';
            }
            $prepared[] = array(
                'title' => $title,
                'image' => $image,
                'media_id' => '',
                'payload' => substr($payload, 0, 256),
                'button' => self::clipButtonLabel($btn !== '' ? $btn : 'Ça m’intéresse'),
                'url' => trim((string) ($c['url'] ?? $c['link'] ?? '')),
            );
        }
        $seenPay = array();
        $seenSig = array();
        $uniqPrep = array();
        foreach ($prepared as $pi => $pp) {
            $pay = (string) ($pp['payload'] ?? '');
            $payBase = (string) preg_replace('/(_[bcxu]\d*|_c\d+|_u\d+|_x)$/i', '', $pay);
            $sig = strtolower(trim((string) ($pp['title'] ?? '')) . '|' . trim((string) ($pp['image'] ?? '')));
            if (($payBase !== '' && isset($seenPay[$payBase])) || ($sig !== '|' && isset($seenSig[$sig]))) {
                continue;
            }
            if ($payBase !== '') {
                $seenPay[$payBase] = true;
            }
            if ($pay !== '') {
                $seenPay[$pay] = true;
            }
            if ($sig !== '|') {
                $seenSig[$sig] = true;
            }
            $uniqPrep[] = $pp;
        }
        $prepared = $uniqPrep;
        if ($prepared === array()) {
            return self::sendText($to, $plainFallback !== '' ? $plainFallback : $text, null, $phoneId);
        }
        /* Une seule carte : image + bouton, jamais une 2e copie de la même offre. */
        if (count($prepared) === 1) {
            $p = $prepared[0];
            $cpBlob = (string) $p['title'] . ' ' . (string) $p['payload'];
            if (preg_match('/CP-\d{2,5}-\d{2,5}/', $cpBlob)) {
                $follow = trim((string) ($carousel['followup'] ?? ''));
                if ($follow === '' || stripos($follow, 'Ça m’intéresse') === false) {
                    $follow = self::cpOfferFollowText($cpBlob);
                }
                $oneBody = trim((string) $p['title'] . "\n\n" . $follow);
                $offerImg = trim((string) $p['image']);
                if ($offerImg !== '' && !preg_match('#^https?://#i', $offerImg)) {
                    $offerImg = 'https://paisiblefly.com/' . ltrim($offerImg, '/');
                }
                $nav = array(
                    array('id' => (string) $p['payload'], 'title' => (string) ($p['button'] !== '' ? $p['button'] : 'Ça m’intéresse')),
                    array('id' => 'cat_special', 'title' => 'Autres offres'),
                    array('id' => 'cat_site', 'title' => 'Nos Destinations'),
                );
                $one = self::sendGroupedDetail(
                    $to,
                    $oneBody,
                    $offerImg,
                    $nav,
                    $phoneId,
                    $token,
                    $oneBody
                );
                if (empty($one['ok']) && $offerImg !== '') {
                    $offerMid = self::uploadMediaFromUrl($phoneId, $offerImg, $token);
                    self::sendImageMessage($to, $phoneId, $token, $offerMid, $offerImg, '');
                    $one = self::sendReplyButtons($to, $oneBody, $nav, $phoneId, $token, $oneBody);
                }
                if (!empty($one['ok'])) {
                    return $one;
                }
            }
            $confirm = trim($body);
            $looksCardBody = (stripos($confirm, (string) $p['title']) !== false)
                || (bool) preg_match('/CP-\d{2,5}-\d{2,5}/', $confirm);
            if ($confirm !== '' && !$looksCardBody) {
                self::sendText($to, $confirm, null, $phoneId);
            }
            $mid = self::uploadMediaFromUrl($phoneId, (string) $p['image'], $token);
            $one = self::sendOfferCardWithButton(
                $to,
                $phoneId,
                $token,
                (string) $p['title'],
                $mid,
                (string) $p['image'],
                (string) $p['payload'],
                (string) $p['button']
            );
            if (!empty($one['ok'])) {
                return $one;
            }
        }

        self::rememberLastCarousel($to, $prepared);

        $chunks = array_chunk($prepared, 10);
        $carouselOk = 0;
        $cardsOk = 0;
        foreach ($chunks as $ci => $chunk) {
            $chunkBody = $ci === 0
                ? $body
                : ('Suite (' . ($ci + 1) . '/' . count($chunks) . ') — glissez pour voir d’autres destinations :');
            /* Dernier lot à 1 carte : envoyer cette offre seule, ne pas la dupliquer. */
            if (count($chunk) === 1) {
                $p = $chunk[0];
                if ($ci === 0 && $chunkBody !== '') {
                    self::sendText($to, $chunkBody, null, $phoneId);
                }
                self::sendTypingIndicator($phoneId, $inboundMessageId);
                $mid = self::uploadMediaFromUrl($phoneId, (string) $p['image'], $token);
                $one = self::sendOfferCardWithButton(
                    $to,
                    $phoneId,
                    $token,
                    (string) $p['title'],
                    $mid,
                    (string) $p['image'],
                    (string) $p['payload'],
                    (string) $p['button']
                );
                if (!empty($one['ok'])) {
                    $cardsOk++;
                }
                continue;
            }
            self::sendTypingIndicator($phoneId, $inboundMessageId);
            if (self::trySendMetaCarousel($to, $phoneId, $token, $chunkBody, $chunk)) {
                $carouselOk++;
                continue;
            }
            /* Upload médias puis nouvel essai carrousel pour ce lot. */
            foreach ($chunk as $i => $p) {
                $mid = self::uploadMediaFromUrl($phoneId, (string) $p['image'], $token);
                if ($mid !== '') {
                    $chunk[$i]['media_id'] = $mid;
                }
            }
            self::sendTypingIndicator($phoneId, $inboundMessageId);
            if (self::trySendMetaCarousel($to, $phoneId, $token, $chunkBody, $chunk)) {
                $carouselOk++;
                continue;
            }
            /* Repli vertical pour ce lot seulement. */
            if ($ci === 0) {
                self::sendText($to, $body, null, $phoneId);
            }
            foreach ($chunk as $p) {
                self::sendTypingIndicator($phoneId, $inboundMessageId);
                $one = self::sendOfferCardWithButton(
                    $to,
                    $phoneId,
                    $token,
                    $p['title'],
                    (string) ($p['media_id'] ?? ''),
                    $p['image'],
                    $p['payload'],
                    $p['button']
                );
                if (!empty($one['ok'])) {
                    $cardsOk++;
                }
            }
        }
        if ($carouselOk > 0 || $cardsOk > 0) {
            self::logKeyna('carousel_all_done batches=' . $carouselOk . ' cards=' . $cardsOk . ' total=' . count($prepared));
            return array('ok' => true, 'error' => '');
        }
        return self::sendText($to, $plainFallback !== '' ? $plainFallback : $body, null, $phoneId);
    }

    /**
     * Envoi strict interactive.type = carousel (swipe gauche/droite).
     *
     * @param list<array<string,mixed>> $prepared
     */
    private static function trySendMetaCarousel(
        string $to,
        string $phoneId,
        string $token,
        string $body,
        array $prepared
    ): bool {
        if (count($prepared) < 2) {
            return false;
        }
        $variants = array();

        /*
         * Format officiel carrousel + quick_reply (défilement horizontal + Ça m'intéresse).
         * Doc Cloud API : type=button, buttons[].type=quick_reply
         */
        $cardsQr = array();
        foreach ($prepared as $i => $p) {
            $img = (!empty($p['media_id']))
                ? array('id' => $p['media_id'])
                : array('link' => $p['image']);
            $cardsQr[] = array(
                'card_index' => (int) $i,
                'type' => 'button',
                'header' => array('type' => 'image', 'image' => $img),
                'body' => array('text' => $p['title']),
                'action' => array(
                    'buttons' => array(
                        array(
                            'type' => 'quick_reply',
                            'quick_reply' => array(
                                'id' => $p['payload'],
                                'title' => self::clipButtonLabel((string) $p['button']),
                            ),
                        ),
                    ),
                ),
            );
        }
        $variants[] = array('label' => 'QR_quick_reply', 'cards' => $cardsQr);

        /* Format reply (messages interactifs classiques). */
        $cardsReply = array();
        foreach ($prepared as $i => $p) {
            $img = (!empty($p['media_id']))
                ? array('id' => $p['media_id'])
                : array('link' => $p['image']);
            $cardsReply[] = array(
                'card_index' => (int) $i,
                'type' => 'button',
                'header' => array('type' => 'image', 'image' => $img),
                'body' => array('text' => $p['title']),
                'action' => array(
                    'buttons' => array(
                        array(
                            'type' => 'reply',
                            'reply' => array(
                                'id' => $p['payload'],
                                'title' => self::clipButtonLabel((string) $p['button']),
                            ),
                        ),
                    ),
                ),
            );
        }
        $variants[] = array('label' => 'QR_reply', 'cards' => $cardsReply);

        /* Format plat {id,title}. */
        $cardsFlat = array();
        foreach ($prepared as $i => $p) {
            $img = (!empty($p['media_id']))
                ? array('id' => $p['media_id'])
                : array('link' => $p['image']);
            $cardsFlat[] = array(
                'card_index' => (int) $i,
                'type' => 'button',
                'header' => array('type' => 'image', 'image' => $img),
                'body' => array('text' => $p['title']),
                'action' => array(
                    'buttons' => array(
                        array(
                            'id' => $p['payload'],
                            'title' => self::clipButtonLabel((string) $p['button']),
                        ),
                    ),
                ),
            );
        }
        $variants[] = array('label' => 'QR_flat', 'cards' => $cardsFlat);

        foreach ($variants as $variant) {
            try {
                $payload = array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'interactive',
                    'interactive' => array(
                        'type' => 'carousel',
                        'body' => array('text' => $body),
                        'action' => array('cards' => $variant['cards']),
                    ),
                );
                $res = self::graphPost('/' . $phoneId . '/messages', $payload, $token);
                if (!empty($res['messages'][0]['id'])) {
                    $storeCards = array();
                    foreach ($prepared as $pc) {
                        if (!is_array($pc)) {
                            continue;
                        }
                        $storeCards[] = array(
                            'title' => (string) ($pc['title'] ?? ''),
                            'image' => (string) ($pc['image'] ?? ''),
                            'button' => (string) ($pc['button'] ?? 'Ça m’intéresse'),
                            'payload' => (string) ($pc['payload'] ?? ''),
                            'url' => (string) ($pc['url'] ?? ''),
                        );
                    }
                    $idBits = array();
                    foreach ($storeCards as $sc) {
                        $idBits[] = (string) ($sc['payload'] ?? '');
                    }
                    $storeBody = $body;
                    if ($idBits !== array()) {
                        $storeBody .= "\n[WA_CARDS:" . implode('|', $idBits) . ']';
                    }
                    self::storeMessage($to, self::lineLabel($phoneId), $storeBody, 'out', array(), array(
                        'phone_number_id' => $phoneId,
                        'line_display' => self::lineLabel($phoneId),
                        'id' => (string) ($res['messages'][0]['id'] ?? ''),
                        'actor' => 'ai',
                        'carousel' => true,
                        'cards' => $storeCards,
                    ));
                    self::logKeyna('carousel_ok format=' . $variant['label'] . ' cards=' . count($variant['cards']) . ' to=' . $to);
                    return true;
                }
            } catch (Throwable $e) {
                self::logKeyna('carousel_fail format=' . $variant['label'] . ' ' . $e->getMessage());
            }
        }
        return false;
    }

    /**
     * Carte unique forcée : image + titre + bouton reply (plusieurs tentatives).
     *
     * @return array{ok:bool,error:string}
     */
    private static function sendOfferCardWithButton(
        string $to,
        string $phoneId,
        string $token,
        string $title,
        string $mediaId,
        string $imageLink,
        string $payload,
        string $buttonLabel
    ): array {
        $title = trim($title);
        if ($title === '') {
            $title = 'Offre Paisible Fly';
        }
        $tlen = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
        if ($tlen > 1024) {
            $title = function_exists('mb_substr') ? mb_substr($title, 0, 1024, 'UTF-8') : substr($title, 0, 1024);
        }
        $btnTitle = self::clipButtonLabel($buttonLabel !== '' ? $buttonLabel : 'Ça m’intéresse');
        $btnAscii = self::asciiButtonTitle($btnTitle);
        $payload = substr(trim($payload), 0, 256);

        $headers = array();
        if ($mediaId !== '') {
            $headers[] = array('type' => 'image', 'image' => array('id' => $mediaId));
        }
        if ($imageLink !== '') {
            $headers[] = array('type' => 'image', 'image' => array('link' => $imageLink));
        }
        $headers[] = null; /* sans image */

        $lastErr = '';
        foreach ($headers as $header) {
            foreach (array($btnTitle, $btnAscii, 'OK') as $bt) {
                $interactive = array(
                    'type' => 'button',
                    'body' => array('text' => $title),
                    'action' => array(
                        'buttons' => array(
                            array(
                                'type' => 'reply',
                                'reply' => array(
                                    'id' => $payload,
                                    'title' => self::clipButtonLabel($bt),
                                ),
                            ),
                        ),
                    ),
                );
                if (is_array($header)) {
                    $interactive['header'] = $header;
                }
                try {
                    $res = self::graphPost('/' . $phoneId . '/messages', array(
                        'messaging_product' => 'whatsapp',
                        'recipient_type' => 'individual',
                        'to' => $to,
                        'type' => 'interactive',
                        'interactive' => $interactive,
                    ), $token);
                } catch (Throwable $e) {
                    $lastErr = $e->getMessage();
                    self::logKeyna('offer_card_fail ' . $lastErr);
                    continue;
                }
                if (!empty($res['messages'][0]['id'])) {
                    self::rememberLastCarousel($to, array(array(
                        'title' => $title,
                        'payload' => $payload,
                        'button' => $bt,
                    )));
                    self::storeMessage($to, self::lineLabel($phoneId), $title . "\n[WA_CARDS:" . $payload . ']', 'out', array(), array(
                        'phone_number_id' => $phoneId,
                        'line_display' => self::lineLabel($phoneId),
                        'id' => (string) ($res['messages'][0]['id'] ?? ''),
                        'actor' => 'ai',
                        'buttons' => array(array('id' => $payload, 'title' => $bt)),
                    ));
                    return array('ok' => true, 'error' => '');
                }
            }
        }

        /* Dernier recours forcé : image puis bouton interactif (sans repli texte). */
        $imgOk = self::sendImageMessage($to, $phoneId, $token, $mediaId, $imageLink, $title);
        $btnOk = self::sendReplyButtons(
            $to,
            $title,
            array(array('id' => $payload, 'title' => $btnAscii)),
            $phoneId,
            $token,
            '',
            false
        );
        if (!empty($btnOk['ok'])) {
            return array('ok' => true, 'error' => '');
        }
        if (!empty($imgOk['ok'])) {
            /* Image ok mais bouton refusé : on signale l’échec bouton. */
            self::logKeyna('offer_card_image_only payload=' . $payload . ' err=' . $lastErr);
        }
        return array('ok' => false, 'error' => $lastErr !== '' ? $lastErr : 'offer_card_fail');
    }

    /** Affiche les 3 points « en train d’écrire… » sur WhatsApp. */
    private static function sendTypingIndicator(string $phoneId, string $messageId): void
    {
        $phoneId = trim($phoneId);
        $messageId = trim($messageId);
        if ($phoneId === '') {
            return;
        }
        $store = self::loadStore();
        $token = trim((string) ($store['access_token'] ?? ''));
        if ($token === '') {
            return;
        }
        if ($messageId === '' || $messageId === 'catchup') {
            /* Sans wamid entrant : on ne peut pas activer typing_indicator Meta. */
            return;
        }
        try {
            self::graphPost('/' . $phoneId . '/messages', array(
                'messaging_product' => 'whatsapp',
                'status' => 'read',
                'message_id' => $messageId,
                'typing_indicator' => array('type' => 'text'),
            ), $token);
            self::logKeyna('typing_on mid=' . $messageId);
        } catch (Throwable $e) {
            self::logKeyna('typing_fail ' . $e->getMessage());
        }
    }

    /**
     * Envoie les boutons UI action=show_image (ex. affiche adresse).
     *
     * @param list<array<string,mixed>> $uiButtons
     */
    private static function sendShowImagesFromUi(string $to, array $uiButtons, string $phoneId): void
    {
        $store = self::loadStore();
        $token = trim((string) ($store['access_token'] ?? ''));
        if ($token === '' || $phoneId === '') {
            return;
        }
        $seen = array();
        foreach ($uiButtons as $b) {
            if (!is_array($b)) {
                continue;
            }
            if (strtolower(trim((string) ($b['action'] ?? ''))) !== 'show_image') {
                continue;
            }
            $url = trim((string) ($b['url'] ?? $b['image'] ?? $b['image_url'] ?? ''));
            if ($url !== '' && class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'absolutizeMediaUrl')) {
                $url = PfAgentAi::absolutizeMediaUrl($url);
            }
            $local = ($url !== '') ? self::localDossierPhotoPath($url) : '';
            if ($local !== '' && is_file($local)) {
                $ext = strtolower((string) pathinfo($local, PATHINFO_EXTENSION));
                $mime = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
                try {
                    $midLocal = self::uploadMedia($phoneId, $local, $token, $mime, 'profil.' . ($ext !== '' ? $ext : 'jpg'));
                    if ($midLocal !== '') {
                        $cap = trim((string) ($b['label'] ?? 'Photo'));
                        $one = self::sendImageMessage($to, $phoneId, $token, $midLocal, $url, $cap);
                        if (!empty($one['ok'])) {
                            $seen[strtolower($url)] = true;
                            continue;
                        }
                    }
                } catch (Throwable $eLoc) {
                }
            }
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'isAgencyAddressImageUrl')
                && PfAgentAi::isAgencyAddressImageUrl($url)
                && strpos(strtolower($url), 'adresse-kinshasa') !== false
                && method_exists('PfAgentAi', 'agencyAddressImageUrl')) {
                $url = PfAgentAi::agencyAddressImageUrl();
            }
            if ($url === '' || !preg_match('#^https?://#i', $url) || isset($seen[strtolower($url)])) {
                continue;
            }
            $seen[strtolower($url)] = true;
            $mid = self::uploadMediaFromUrl($phoneId, $url, $token);
            $cap = trim((string) ($b['label'] ?? ''));
            if (stripos($url, 'adresse-bureau') !== false || stripos($url, 'adresse-kinshasa') !== false
                || stripos($cap, 'affiche') !== false || stripos($cap, 'adresse') !== false || stripos($cap, 'bureau') !== false) {
                $cap = 'Notre bureau — Paisible Fly, Kinshasa';
            }
            $one = self::sendImageMessage($to, $phoneId, $token, $mid, $url, $cap);
            if (empty($one['ok']) && $mid !== '') {
                $one = self::sendImageMessage($to, $phoneId, $token, '', $url, $cap);
            }
            if (empty($one['ok'])) {
                self::logKeyna('show_image_fail ' . $to . ' ' . (string) ($one['error'] ?? ''));
            }
            usleep(200000);
        }
    }

    /**
     * @return array{ok:bool,error:string}
     */
    private static function sendImageMessage(
        string $to,
        string $phoneId,
        string $token,
        string $mediaId,
        string $link,
        string $caption
    ): array {
        $image = array();
        if ($mediaId !== '') {
            $image['id'] = $mediaId;
        } elseif ($link !== '') {
            $image['link'] = $link;
        } else {
            return array('ok' => false, 'error' => 'no_image');
        }
        $cap = trim($caption);
        if ($cap !== '') {
            if (function_exists('mb_strlen') && mb_strlen($cap, 'UTF-8') > 1024) {
                $cap = mb_substr($cap, 0, 1024, 'UTF-8');
            } elseif (strlen($cap) > 1024) {
                $cap = substr($cap, 0, 1024);
            }
            $image['caption'] = $cap;
        }
        try {
            $res = self::graphPost('/' . $phoneId . '/messages', array(
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'image',
                'image' => $image,
            ), $token);
        } catch (Throwable $e) {
            return array('ok' => false, 'error' => $e->getMessage());
        }
        return array('ok' => !empty($res['messages'][0]['id']), 'error' => '');
    }

    private static function uploadMediaFromUrl(string $phoneId, string $url, string $token): string
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url) || $token === '') {
            return '';
        }
        $tmp = tempnam(sys_get_temp_dir(), 'pfwa');
        if ($tmp === false) {
            return '';
        }
        $bin = '';
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => true,
            ));
            $bin = (string) curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);
            if ($code < 200 || $code >= 300 || $bin === '') {
                @unlink($tmp);
                return '';
            }
            if (@file_put_contents($tmp, $bin) === false) {
                @unlink($tmp);
                return '';
            }
            $mime = 'image/jpeg';
            if (stripos($ctype, 'png') !== false) {
                $mime = 'image/png';
            } elseif (stripos($ctype, 'webp') !== false) {
                $mime = 'image/webp';
            }
            $ext = ($mime === 'image/png') ? 'png' : (($mime === 'image/webp') ? 'webp' : 'jpg');
            $id = self::uploadMedia($phoneId, $tmp, $token, $mime, 'carousel.' . $ext);
            @unlink($tmp);
            return $id;
        } catch (Throwable $e) {
            @unlink($tmp);
            return '';
        }
    }

    /**
     * Liens de la réponse → boutons Cloud API (cta_url). Max. 3.
     *
     * @param list<array<string,mixed>> $uiButtons
     * @return list<array{label:string,url:string}>
     */
    private static function linkButtonsFromReply(string $text, array $uiButtons): array
    {
        $out = array();
        $seen = array();
        $actionPages = array(
            'form_rdv' => array('Rendez-vous', 'https://paisiblefly.com/rendez-vous'),
            'form_annulation' => array('Annuler le RDV', 'https://paisiblefly.com/annulation-rendez-vous'),
            'form_report' => array('Reporter', 'https://paisiblefly.com/annulation-rendez-vous'),
            'form_voyage' => array('Voyage', 'https://paisiblefly.com/reservez-voyage'),
            'pack_reserve' => array('Réserver ce voyage', 'https://paisiblefly.com/reservez-voyage'),
            'form_bourse' => array('Bourse', 'https://paisiblefly.com/formulaire-bourse.php'),
            'channel_call' => array('Appeler', 'https://paisiblefly.com/assistance-call'),
            'assist_call' => array('Appeler', 'https://paisiblefly.com/assistance-call'),
        );
        $push = function ($label, $url) use (&$out, &$seen) {
            $url = self::cleanButtonUrl((string) $url);
            if ($url === '' || !preg_match('#^https?://#i', $url)) {
                return;
            }
            if (preg_match('#\.(jpg|jpeg|png|gif|webp|pdf|mp3|ogg|mp4)(\?|$)#i', $url)) {
                return;
            }
            $key = strtolower($url);
            $pathKey = strtolower((string) (parse_url($url, PHP_URL_PATH) ?: ''));
            if (strpos($pathKey, 'checking') !== false) {
                $key = '#checking';
                $label = 'Checking';
            }
            if (isset($seen[$key]) || count($out) >= 3) {
                return;
            }
            $seen[$key] = true;
            $out[] = array(
                'label' => self::clipButtonLabel($label !== '' ? (string) $label : self::labelForUrl($url)),
                'url' => $url,
            );
        };
        foreach ($uiButtons as $b) {
            if (!is_array($b)) {
                continue;
            }
            $action = strtolower(trim((string) ($b['action'] ?? 'link')));
            if ($action === 'show_image' || $action === 'dest_country') {
                continue;
            }
            $url = (string) ($b['url'] ?? '');
            $label = (string) ($b['label'] ?? '');
            if ($url === '' && isset($actionPages[$action])) {
                $label = $label !== '' ? $label : $actionPages[$action][0];
                $url = $actionPages[$action][1];
            }
            $push($label, $url);
        }
        if (preg_match_all('#https?://[^\s<>"\']+#iu', $text, $found)) {
            foreach ($found[0] as $url) {
                $push('', $url);
            }
        }
        if (preg_match_all('#(?<!https://)(?<!http://)\b(?:www\.)?paisiblefly\.com/[^\s<>"\']+#iu', $text, $found2)) {
            foreach ($found2[0] as $url) {
                $push('', $url);
            }
        }
        return $out;
    }

    private static function cleanButtonUrl(string $url): string
    {
        $url = trim($url);
        $url = trim($url, "*_`\"'<>()[]{}");
        $url = rtrim($url, ".,;:!*_`");
        if (preg_match('#^(?:www\.)?paisiblefly\.com/#i', $url)) {
            $url = 'https://' . preg_replace('#^www\.#i', '', $url);
        }
        if (!preg_match('#^https?://#i', $url)) {
            return '';
        }
        return $url;
    }

    private static function labelForUrl(string $url): string
    {
        if (stripos($url, 'whatsapp.com/channel') !== false) {
            return 'Suivez-Nous';
        }
        if (stripos($url, 'assistance-call') !== false) {
            return 'Appeler';
        }
        $path = strtolower(rtrim((string) parse_url($url, PHP_URL_PATH), '/'));
        if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
        }
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'officialPages')) {
            foreach (PfAgentAi::officialPages() as $page) {
                if (!is_array($page)) {
                    continue;
                }
                $pagePath = strtolower(rtrim((string) parse_url((string) ($page['url'] ?? ''), PHP_URL_PATH), '/'));
                if ($pagePath !== '' && $pagePath === $path) {
                    $title = trim((string) ($page['title'] ?? ''));
                    if ($title !== '') {
                        return $title;
                    }
                }
            }
        }
        $seg = preg_replace('/\.php$/i', '', trim(basename($path), '/'));
        $seg = str_replace(array('-', '_'), ' ', (string) $seg);
        return $seg !== '' ? ucwords($seg) : 'Ouvrir';
    }

    private static function clipButtonLabel(string $label): string
    {
        $label = str_replace(array('*', '_', "\n", "\r", '’', '`'), array('', '', ' ', ' ', "'", "'"), $label);
        $label = trim((string) preg_replace('/\s+/', ' ', $label));
        $len = function_exists('mb_strlen') ? mb_strlen($label, 'UTF-8') : strlen($label);
        if ($len > 20) {
            $short = trim((string) preg_replace('/\s*\([^)]*\)/', '', $label));
            if ($short !== '') {
                $label = $short;
            }
        }
        if (function_exists('mb_substr')) {
            $label = mb_substr($label, 0, 20, 'UTF-8');
        } else {
            $label = substr($label, 0, 20);
        }
        $label = trim($label);
        return $label !== '' ? $label : 'Ouvrir';
    }

    /**
     * @param list<array{label:string,url:string}> $buttons
     */
    private static function stripButtonUrls(string $text, array $buttons): string
    {
        foreach ($buttons as $b) {
            $url = (string) ($b['url'] ?? '');
            if ($url === '') {
                continue;
            }
            $bare = preg_replace('#^https?://#i', '', $url);
            $text = str_ireplace(array('*' . $url . '*', $url, '*' . $bare . '*', 'www.' . $bare, $bare), '', $text);
        }
        $text = preg_replace('/\[WA_CARDS:[^\]]*\]/i', '', (string) $text) ?? $text;
        $text = preg_replace('/\[WA_BTN:[^\]]*\]/i', '', (string) $text) ?? $text;
        /* Jamais d’URL en clair sur WhatsApp — tout est dans les boutons CTA. */
        $text = preg_replace('#https?://[^\s<>"\']+#iu', '', (string) $text) ?? $text;
        $text = preg_replace('#(?<!https://)(?<!http://)\b(?:www\.)?paisiblefly\.com/[^\s<>"\']+#iu', '', (string) $text) ?? $text;
        $text = preg_replace('/[ \t]{2,}/', ' ', $text);
        $text = preg_replace("/\n{3,}/", "\n\n", (string) $text);
        $text = preg_replace('/\(\s*\)/', '', (string) $text);
        $text = preg_replace('/:\s*(?=\n|$)/u', '', (string) $text) ?? $text;
        return trim((string) $text);
    }

    private static function moreChunkDir(): string
    {
        $dir = dirname(__DIR__) . '/generated/keyna-more';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private static function moreChunkPath(string $to, string $tok): string
    {
        $to = preg_replace('/\D+/', '', $to) ?: 'x';
        $tok = preg_replace('/[^A-Za-z0-9]/', '', $tok) ?: 'x';
        return self::moreChunkDir() . '/' . $to . '_' . $tok . '.txt';
    }

    private static function writeMoreChunk(string $to, string $tok, string $text): void
    {
        @file_put_contents(self::moreChunkPath($to, $tok), $text, LOCK_EX);
    }

    private static function readMoreChunk(string $to, string $tok): string
    {
        $path = self::moreChunkPath($to, $tok);
        if (!is_file($path)) {
            return '';
        }
        $raw = (string) @file_get_contents($path);
        @unlink($path);
        return trim($raw);
    }

    /**
     * Un seul message NIF : photo, texte en paragraphes, boutons qui ouvrent les liens exacts.
     *
     * @return array{ok:bool,error:string,image?:bool}
     */
    private static function sendNifDossierBlock(
        string $to,
        string $text,
        string $imageUrl,
        string $checkingUrl,
        string $searchUrl,
        string $phoneId,
        string $token,
        string $code
    ): array {
        $code = strtoupper(trim($code));
        $body = trim($text);
        $body = str_replace(array('**', '__'), '', $body);
        $body = trim((string) preg_replace("/[ \t]+\n/u", "\n", $body));
        $body = trim((string) preg_replace("/\n{3,}/", "\n\n", $body));
        if ($body === '') {
            $body = 'Voici ce que je trouve pour ' . $code . '.';
        }
        $blen = function_exists('mb_strlen') ? mb_strlen($body, 'UTF-8') : strlen($body);
        if ($blen > 1024) {
            $body = function_exists('mb_substr') ? mb_substr($body, 0, 1024, 'UTF-8') : substr($body, 0, 1024);
            $body = trim($body);
        }
        if ($checkingUrl === '' || !preg_match('#^https?://#i', $checkingUrl)) {
            $checkingUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
        }
        if ($searchUrl === '' || !preg_match('#^https?://#i', $searchUrl)) {
            $searchUrl = 'https://paisiblefly.com/recherche-nif';
        }
        $imageUrl = trim($imageUrl);
        return self::sendNifVisible($to, $body, $imageUrl, $checkingUrl, $searchUrl, $phoneId, $token, $code);
    }

    /**
     * Message de session : photo, texte, puis les deux liens.
     * Le modèle Meta ne s’affichait pas et il ne restait que l’audio.
     *
     * @return array{ok:bool,error:string,image?:bool}
     */
    private static function sendNifVisible(
        string $to,
        string $body,
        string $imageUrl,
        string $checkingUrl,
        string $searchUrl,
        string $phoneId,
        string $token,
        string $code
    ): array {
        $mediaId = self::nifJpegMediaId($phoneId, $token, $imageUrl);
        $linkButtons = array(
            array('label' => 'Checking', 'url' => $checkingUrl),
            array('label' => 'Recherche NIF', 'url' => $searchUrl),
        );
        $shapes = array(
            array(
                'mode' => 'url',
                'interactive' => array(
                    'type' => 'cta_url',
                    'body' => array('text' => $body),
                    'action' => array(
                        'name' => 'cta_url',
                        'parameters' => array(
                            array('display_text' => 'Checking', 'url' => $checkingUrl),
                            array('display_text' => 'Recherche NIF', 'url' => $searchUrl),
                        ),
                    ),
                ),
            ),
            array(
                'mode' => 'url',
                'interactive' => array(
                    'type' => 'button',
                    'body' => array('text' => $body),
                    'action' => array('buttons' => array(
                        array('type' => 'url', 'url' => array('title' => 'Checking', 'id' => $checkingUrl)),
                        array('type' => 'url', 'url' => array('title' => 'Recherche NIF', 'id' => $searchUrl)),
                    )),
                ),
            ),
            array(
                'mode' => 'reply',
                'interactive' => array(
                    'type' => 'button',
                    'body' => array('text' => $body),
                    'action' => array('buttons' => array(
                        array('type' => 'reply', 'reply' => array('id' => 'nifchk_' . $code, 'title' => 'Checking')),
                        array('type' => 'reply', 'reply' => array('id' => 'nifsrc_' . $code, 'title' => 'Recherche NIF')),
                    )),
                ),
            ),
            array(
                'mode' => 'cta',
                'interactive' => array(
                    'type' => 'cta_url',
                    'body' => array('text' => $body),
                    'action' => array(
                        'name' => 'cta_url',
                        'parameters' => array(
                            'display_text' => 'Checking',
                            'url' => $checkingUrl,
                        ),
                    ),
                ),
            ),
        );
        $lastErr = 'nif_session';
        foreach ($shapes as $shape) {
            $interactive = $shape['interactive'];
            $passes = $mediaId !== '' ? array(true, false) : array(false);
            foreach ($passes as $withPhoto) {
                if ($withPhoto) {
                    $interactive['header'] = array('type' => 'image', 'image' => array('id' => $mediaId));
                } else {
                    unset($interactive['header']);
                }
                try {
                    $res = self::graphPost('/' . $phoneId . '/messages', array(
                        'messaging_product' => 'whatsapp',
                        'recipient_type' => 'individual',
                        'to' => $to,
                        'type' => 'interactive',
                        'interactive' => $interactive,
                    ), $token);
                } catch (Throwable $e) {
                    $lastErr = $e->getMessage();
                    self::logKeyna('nif_session_fail ' . $shape['mode'] . ' ' . $lastErr);
                    $res = array();
                }
                if (empty($res['messages'][0]['id'])) {
                    $mediaErr = $withPhoto && (
                        stripos($lastErr, '131053') !== false
                        || stripos($lastErr, 'image') !== false
                        || stripos($lastErr, 'media') !== false
                        || stripos($lastErr, 'header') !== false
                    );
                    if (!$mediaErr) {
                        break;
                    }
                    continue;
                }
                $shownButtons = $shape['mode'] === 'cta'
                    ? array(array('label' => 'Checking', 'url' => $checkingUrl))
                    : $linkButtons;
                $meta = array(
                    'phone_number_id' => $phoneId,
                    'line_display' => self::lineLabel($phoneId),
                    'id' => (string) ($res['messages'][0]['id'] ?? ''),
                    'actor' => 'ai',
                    'buttons' => $shownButtons,
                );
                if ($withPhoto && $imageUrl !== '' && preg_match('#^https?://#i', $imageUrl)) {
                    $meta['media_kind'] = 'image';
                    $meta['media_url'] = $imageUrl;
                }
                self::storeMessage($to, self::lineLabel($phoneId), $body, 'out', array(), $meta);
                self::logKeyna('nif_session_ok to=' . $to . ' code=' . $code . ' mode=' . $shape['mode'] . ($withPhoto ? ' photo=1' : ' photo=0'));
                return array('ok' => true, 'error' => '', 'image' => $withPhoto);
            }
        }
        return array('ok' => false, 'error' => $lastErr);
    }

    private static function nifJpegMediaId(string $phoneId, string $token, string $imageUrl): string
    {
        $imageUrl = trim($imageUrl);
        if ($imageUrl === '' || $phoneId === '' || $token === '') {
            return '';
        }
        $local = self::localDossierPhotoPath($imageUrl);
        $bin = ($local !== '' && is_file($local)) ? (string) @file_get_contents($local) : '';
        if ($bin === '' && preg_match('#^https?://#i', $imageUrl)) {
            $ch = curl_init($imageUrl);
            if ($ch !== false) {
                curl_setopt_array($ch, array(
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_TIMEOUT => 20,
                    CURLOPT_CONNECTTIMEOUT => 8,
                    CURLOPT_SSL_VERIFYPEER => true,
                ));
                $got = (string) curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($code >= 200 && $code < 300 && strlen($got) > 32) {
                    $bin = $got;
                }
            }
        }
        $jpeg = self::nifReencodeJpeg($bin);
        if ($jpeg !== '') {
            try {
                $id = self::uploadMedia($phoneId, $jpeg, $token, 'image/jpeg', 'nif.jpg');
            } catch (Throwable $eUp) {
                $id = '';
            }
            @unlink($jpeg);
            if ($id !== '') {
                return $id;
            }
        }
        if ($local !== '' && is_file($local)) {
            $ext = strtolower((string) pathinfo($local, PATHINFO_EXTENSION));
            $mime = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
            try {
                $id = self::uploadMedia($phoneId, $local, $token, $mime, 'nif.' . ($ext !== '' ? $ext : 'jpg'));
            } catch (Throwable $eUp) {
                $id = '';
            }
            if ($id !== '') {
                return $id;
            }
        }
        if (preg_match('#^https?://#i', $imageUrl)) {
            return self::uploadMediaFromUrl($phoneId, $imageUrl, $token);
        }
        return '';
    }

    private static function nifReencodeJpeg(string $bin): string
    {
        if ($bin === '' || !function_exists('imagecreatefromstring')) {
            return '';
        }
        $im = @imagecreatefromstring($bin);
        if (!$im) {
            return '';
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $max = 1200;
        $nw = $w;
        $nh = $h;
        if ($w > $max || $h > $max) {
            $scale = min($max / max(1, $w), $max / max(1, $h));
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
        }
        $dst = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($im);
        $jpg = tempnam(sys_get_temp_dir(), 'pfnif');
        if ($jpg === false) {
            imagedestroy($dst);
            return '';
        }
        $path = $jpg . '.jpg';
        @unlink($jpg);
        imagejpeg($dst, $path, 82);
        imagedestroy($dst);
        if (!is_file($path) || filesize($path) < 32) {
            @unlink($path);
            return '';
        }
        return $path;
    }

    /**
     * Un seul message : photo menu-visa, texte, puis les deux boutons.
     *
     * @return array{ok:bool,error:string}
     */
    private static function sendCategoryMenuBlock(
        string $to,
        string $text,
        string $phoneId,
        string $token
    ): array {
        $photo = 'https://paisiblefly.com/menu-visa.jpeg';
        $body = trim($text);
        if ($body === '') {
            $body = "Nous avons 2 catégories de destinations :\n1. Destinations du site\n2. Offres Spéciales (visa)\nChoisissez une catégorie ci-dessous :";
        }
        $body = trim((string) preg_replace("/\n{3,}/", "\n\n", $body));
        $buttons = array(
            array('id' => 'cat_site', 'title' => self::clipButtonLabel('Destinations du site')),
            array('id' => 'cat_special', 'title' => self::clipButtonLabel('Offres Spéciales')),
        );
        $mediaId = self::uploadMenuJpeg($phoneId, $photo, $token);
        if ($mediaId === '') {
            self::logKeyna('menu_block_no_jpeg');
            return array('ok' => false, 'error' => 'menu_jpeg');
        }
        $header = array('type' => 'image', 'image' => array('id' => $mediaId));
        $btnPayload = array();
        foreach ($buttons as $b) {
            $btnPayload[] = array(
                'type' => 'reply',
                'reply' => array(
                    'id' => (string) $b['id'],
                    'title' => (string) $b['title'],
                ),
            );
        }
        try {
            $res = self::graphPost('/' . $phoneId . '/messages', array(
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'interactive',
                'interactive' => array(
                    'type' => 'button',
                    'header' => $header,
                    'body' => array('text' => $body),
                    'action' => array('buttons' => $btnPayload),
                ),
            ), $token);
        } catch (Throwable $e) {
            self::logKeyna('menu_block_fail ' . $e->getMessage());
            return array('ok' => false, 'error' => $e->getMessage());
        }
        if (empty($res['messages'][0]['id'])) {
            return array('ok' => false, 'error' => 'menu_block_no_id');
        }
        self::storeMessage($to, self::lineLabel($phoneId), $body, 'out', array(), array(
            'phone_number_id' => $phoneId,
            'line_display' => self::lineLabel($phoneId),
            'id' => (string) ($res['messages'][0]['id'] ?? ''),
            'actor' => 'ai',
            'buttons' => $buttons,
            'media_kind' => 'image',
            'media_url' => $photo,
        ));
        self::logKeyna('menu_block_ok to=' . $to);
        return array('ok' => true, 'error' => '');
    }

    /** JPEG simple, accepté par WhatsApp (évite 131053). */
    private static function uploadMenuJpeg(string $phoneId, string $url, string $token): string
    {
        $url = trim($url);
        if ($url === '' || $phoneId === '' || $token === '' || !function_exists('imagecreatefromstring')) {
            return '';
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return '';
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
        ));
        $bin = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code < 200 || $code >= 300 || strlen($bin) < 32) {
            return '';
        }
        $im = @imagecreatefromstring($bin);
        if (!$im) {
            return '';
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $max = 1200;
        $nw = $w;
        $nh = $h;
        if ($w > $max || $h > $max) {
            $scale = min($max / max(1, $w), $max / max(1, $h));
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
        }
        $dst = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($im);
        $jpg = tempnam(sys_get_temp_dir(), 'pfmenu');
        if ($jpg === false) {
            imagedestroy($dst);
            return '';
        }
        $path = $jpg . '.jpg';
        @unlink($jpg);
        imagejpeg($dst, $path, 82);
        imagedestroy($dst);
        if (!is_file($path) || filesize($path) < 32) {
            @unlink($path);
            return '';
        }
        $id = self::uploadMedia($phoneId, $path, $token, 'image/jpeg', 'menu-visa.jpeg');
        @unlink($path);
        return $id;
    }

    /**
     * Un seul message : image en-tête + détails + 2 ou 3 boutons collés.
     *
     * @param list<array{id:string,title:string}> $replyButtons
     * @return array{ok:bool,error:string}
     */
    private static function sendGroupedDetail(
        string $to,
        string $text,
        string $imageUrl,
        array $replyButtons,
        string $phoneId,
        string $token,
        string $plainFallback
    ): array {
        $imageUrl = trim($imageUrl);
        if ($imageUrl !== '' && !preg_match('#^https?://#i', $imageUrl)) {
            if (strpos($imageUrl, '//') === 0) {
                $imageUrl = 'https:' . $imageUrl;
            } elseif (isset($imageUrl[0]) && $imageUrl[0] === '/') {
                $imageUrl = 'https://paisiblefly.com' . $imageUrl;
            }
        }
        $text = trim($text);
        if ($text === '') {
            $text = trim($plainFallback);
        }
        if ($text === '') {
            $text = 'Détail de l’offre Paisible Fly.';
        }
        $clean = array();
        foreach ($replyButtons as $b) {
            if (!is_array($b)) {
                continue;
            }
            $id = trim((string) ($b['id'] ?? ''));
            $title = self::clipButtonLabel((string) ($b['title'] ?? ''));
            if ($id === '' || $title === '') {
                continue;
            }
            $clean[] = array('id' => substr($id, 0, 256), 'title' => $title);
        }
        if ($clean === array()) {
            return array('ok' => false, 'error' => 'grouped_no_btn');
        }
        $mainBtns = array_slice($clean, 0, 3);
        $extraBtns = array_slice($clean, 3);
        $header = null;
        $mediaId = '';
        if ($imageUrl !== '' && preg_match('#^https?://#i', $imageUrl)) {
            $mediaId = self::uploadMediaFromUrl($phoneId, $imageUrl, $token);
            if ($mediaId !== '') {
                $header = array('type' => 'image', 'image' => array('id' => $mediaId));
            } else {
                $header = array('type' => 'image', 'image' => array('link' => $imageUrl));
            }
        }
        /* Un seul message : image + texte + boutons. Au-delà de 1024 → bouton Voir plus. */
        $lastBody = $text;
        $restBody = '';
        $blen = function_exists('mb_strlen') ? mb_strlen($lastBody, 'UTF-8') : strlen($lastBody);
        if ($blen > 1024) {
            $slice = function_exists('mb_substr') ? mb_substr($lastBody, 0, 1024, 'UTF-8') : substr($lastBody, 0, 1024);
            $cut = 1024;
            foreach (array("\n\n", "\n", ' ') as $sep) {
                $pos = function_exists('mb_strrpos') ? mb_strrpos($slice, $sep, 0, 'UTF-8') : strrpos($slice, $sep);
                if ($pos !== false && $pos > 700) {
                    $cut = (int) $pos;
                    break;
                }
            }
            $lastBody = trim(function_exists('mb_substr') ? mb_substr($text, 0, $cut, 'UTF-8') : substr($text, 0, $cut));
            $restBody = trim(function_exists('mb_substr') ? mb_substr($text, $cut, 100000, 'UTF-8') : substr($text, $cut));
        }
        $byId = array();
        foreach ($clean as $b) {
            $byId[strtolower((string) ($b['id'] ?? ''))] = $b;
        }
        $ordered = array();
        foreach (array('pack_reserve', 'pack_rdv') as $needId) {
            if (isset($byId[$needId])) {
                $ordered[] = $byId[$needId];
            }
        }
        foreach ($clean as $b) {
            $bid = strtolower((string) ($b['id'] ?? ''));
            if ($bid === 'pack_reserve' || $bid === 'pack_rdv' || strpos($bid, 'pack_more_') === 0) {
                continue;
            }
            $ordered[] = $b;
        }
        if ($restBody !== '' && isset($byId['pack_reserve'])) {
            $moreTok = substr(md5($to . '|' . $restBody . '|' . microtime(true)), 0, 10);
            self::writeMoreChunk($to, $moreTok, $restBody);
            $moreBtn = array('id' => 'pack_more_' . $moreTok, 'title' => 'Voir plus');
            if (count($ordered) >= 2) {
                $mainBtns = array($ordered[0], $ordered[1], $moreBtn);
                $extraBtns = array_merge(array_slice($ordered, 2), $extraBtns);
            } else {
                $ordered[] = $moreBtn;
                $mainBtns = array_slice($ordered, 0, 3);
                $extraBtns = array_merge(array_slice($ordered, 3), $extraBtns);
            }
        } else {
            $mainBtns = array_slice($ordered !== array() ? $ordered : $clean, 0, 3);
            if ($ordered !== array()) {
                $extraBtns = array_merge(array_slice($ordered, 3), $extraBtns);
            }
        }
        $btnPayload = array();
        foreach ($mainBtns as $b) {
            $btnPayload[] = array(
                'type' => 'reply',
                'reply' => array(
                    'id' => (string) $b['id'],
                    'title' => (string) $b['title'],
                ),
            );
        }
        $interactive = array(
            'type' => 'button',
            'body' => array('text' => $lastBody),
            'action' => array('buttons' => $btnPayload),
        );
        if (is_array($header)) {
            $interactive['header'] = $header;
        }
        try {
            $res = self::graphPost('/' . $phoneId . '/messages', array(
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'interactive',
                'interactive' => $interactive,
            ), $token);
        } catch (Throwable $e) {
            self::logKeyna('grouped_detail_fail ' . $e->getMessage());
            return array('ok' => false, 'error' => $e->getMessage());
        }
        $ok = !empty($res['messages'][0]['id']);
        if ($ok) {
            $groupedMeta = array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) ($res['messages'][0]['id'] ?? ''),
                'actor' => 'ai',
                'buttons' => $mainBtns,
            );
            if ($imageUrl !== '' && preg_match('#^https?://#i', $imageUrl)) {
                $groupedMeta['media_kind'] = 'image';
                $groupedMeta['media_url'] = $imageUrl;
            }
            self::storeMessage($to, self::lineLabel($phoneId), $lastBody, 'out', array(), $groupedMeta);
            self::logKeyna('grouped_detail_ok to=' . $to . ' n=' . count($mainBtns));
            if ($extraBtns !== array()) {
                self::sendReplyButtons($to, 'Autres options :', $extraBtns, $phoneId, $token, '', false);
            }
            return array('ok' => true, 'error' => '');
        }
        self::logKeyna('grouped_detail_no_id');
        return array('ok' => false, 'error' => 'grouped_no_id');
    }

    /**
     * Coupe le texte aux limites Meta sans couper un mot (premier bloc 1024, suivants 4000).
     *
     * @return list<string>
     */
    private static function splitWhatsAppChunks(string $text, int $firstMax, int $nextMax): array
    {
        $text = trim($text);
        if ($text === '') {
            return array();
        }
        $out = array();
        $max = $firstMax;
        while ($text !== '') {
            $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
            if ($len <= $max) {
                $out[] = $text;
                break;
            }
            $slice = function_exists('mb_substr') ? mb_substr($text, 0, $max, 'UTF-8') : substr($text, 0, $max);
            $cut = $max;
            foreach (array("\n\n", "\n", ' ') as $sep) {
                $pos = function_exists('mb_strrpos') ? mb_strrpos($slice, $sep, 0, 'UTF-8') : strrpos($slice, $sep);
                if ($pos !== false && $pos > (int) ($max * 0.55)) {
                    $cut = (int) $pos;
                    break;
                }
            }
            $part = function_exists('mb_substr') ? mb_substr($text, 0, $cut, 'UTF-8') : substr($text, 0, $cut);
            $text = function_exists('mb_substr') ? mb_substr($text, $cut, 100000, 'UTF-8') : substr($text, $cut);
            $part = trim($part);
            $text = trim((string) $text);
            if ($part !== '') {
                $out[] = $part;
            }
            $max = $nextMax;
        }
        return $out;
    }

    /**
     * @param list<array{label:string,url:string}> $buttons
     * @return array{ok:bool,error:string}
     */
    private static function sendWithLinkButtons(string $to, string $text, array $buttons, string $phoneId, string $token, string $plainFallback): array
    {
        $text = trim($text);
        $any = false;
        $first = true;
        foreach ($buttons as $b) {
            $lab = (string) ($b['label'] ?? 'Checking');
            $url = (string) ($b['url'] ?? '');
            if ($first && $text !== '') {
                $cta = self::sendCtaUrl($to, $text, $lab, $url, $phoneId, $token);
                $first = false;
                if (!empty($cta['ok'])) {
                    $any = true;
                    continue;
                }
            }
            $cta = self::sendCtaUrlSafe($to, $lab, $url, $phoneId, $token);
            if (!empty($cta['ok'])) {
                $any = true;
                continue;
            }
            $linkLine = $lab . "\n" . $url;
            $sentLink = self::sendText($to, $linkLine, null, $phoneId);
            if (!empty($sentLink['ok'])) {
                $any = true;
            }
        }
        if ($any) {
            return array('ok' => true, 'error' => '');
        }
        $fallback = trim($plainFallback);
        if ($fallback === '') {
            return array('ok' => false, 'error' => 'bouton_vide');
        }
        return self::sendText($to, $fallback, null, $phoneId);
    }

    /**
     * @return array{ok:bool,error:string}
     */
    private static function sendCtaUrlSafe(string $to, string $label, string $url, string $phoneId, string $token): array
    {
        if (stripos($url, 'whatsapp.com/channel') !== false) {
            $label = 'Suivez-Nous';
            $bodies = array('Veuillez cliquez au bouton ci-dessous pour vous abonnez à notre chaîne WhatsApp et n\'oubliez pas d\'activé la cloche des notifications');
        } else {
            $bodies = array($label, 'Appuyez sur le bouton.');
        }
        $lastErr = 'cta_fail';
        foreach ($bodies as $body) {
            try {
                $cta = self::sendCtaUrl($to, $body, $label, $url, $phoneId, $token);
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
                self::logKeyna('cta_fail ' . $lastErr);
                $cta = array('ok' => false, 'error' => $lastErr);
            }
            if (!empty($cta['ok'])) {
                self::logKeyna('cta_ok to=' . $to . ' label=' . $label);
                return $cta;
            }
            if (!empty($cta['error'])) {
                $lastErr = (string) $cta['error'];
            }
        }
        self::logKeyna('cta_fail final ' . $lastErr . ' url=' . $url);
        return array('ok' => false, 'error' => $lastErr);
    }

    /** Fichier photo local (visa V / offre OE) à partir de l’URL publique. */
    private static function localDossierPhotoPath(string $url): string
    {
        $url = trim($url);
        $code = '';
        if (preg_match('/[?&]dossier=([^&]+)/i', $url, $m) || preg_match('/[?&]code=([^&]+)/i', $url, $m)) {
            $code = strtoupper(rawurldecode(str_replace('+', ' ', (string) $m[1])));
        }
        if ($code === '' && preg_match('/((?:OE|V|TV|N)-\d{3}-\d{3})/i', $url, $m2)) {
            $code = strtoupper($m2[1]);
        }
        if (preg_match('/^V-\d{3}-\d{3}$/', $code)) {
            $lib = dirname(__DIR__) . '/includes/PfVoyageStore.php';
            if (is_file($lib)) {
                require_once $lib;
                if (class_exists('PfVoyageStore', false) && method_exists('PfVoyageStore', 'profilePhotoPath')) {
                    $p = PfVoyageStore::profilePhotoPath($code);
                    if (is_string($p) && $p !== '' && is_file($p)) {
                        return $p;
                    }
                }
            }
        }
        if (preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            $tvLib = dirname(__DIR__) . '/includes/PfTombola.php';
            if (is_file($tvLib)) {
                require_once $tvLib;
                if (class_exists('PfTombola', false) && method_exists('PfTombola', 'photoPath')) {
                    $tvLocal = PfTombola::photoPath($code);
                    if (is_string($tvLocal) && $tvLocal !== '' && is_file($tvLocal)) {
                        return $tvLocal;
                    }
                }
            }
            $root = dirname(__DIR__);
            $tvShot = $root . '/generated/tombola/photos/' . $code;
            foreach (array('jpg', 'jpeg', 'png', 'webp', 'gif') as $tvExt) {
                if (is_file($tvShot . '.' . $tvExt)) {
                    return $tvShot . '.' . $tvExt;
                }
            }
            $tvJson = $root . '/generated/tombola/' . $code . '.json';
            if (is_file($tvJson)) {
                $tvRow = json_decode((string) @file_get_contents($tvJson), true);
                $stored = is_array($tvRow) ? trim((string) ($tvRow['photo_file'] ?? '')) : '';
                if ($stored !== '') {
                    $stored = str_replace('\\', '/', $stored);
                    if (!preg_match('#^([a-z]:)?/#i', $stored) && strpos($stored, '/') !== 0) {
                        $stored = $root . '/' . ltrim($stored, '/');
                    }
                    if (is_file($stored)) {
                        return $stored;
                    }
                    $byName = $root . '/generated/tombola/photos/' . basename($stored);
                    if (is_file($byName)) {
                        return $byName;
                    }
                }
            }
        }
        if (preg_match('/^N-\d{3}-\d{3}$/', $code)) {
            $nifLib = dirname(__DIR__) . '/includes/PfNifStore.php';
            if (is_file($nifLib)) {
                require_once $nifLib;
                if (class_exists('PfNifStore', false) && method_exists('PfNifStore', 'resolveFile')) {
                    $got = PfNifStore::resolveFile($code, 'photo');
                    if (is_array($got)) {
                        $p = (string) ($got['path'] ?? '');
                        if ($p !== '' && is_file($p)) {
                            return $p;
                        }
                    }
                }
            }
        }
        if (preg_match('/^OE-\d{3}-\d{3}$/', $code)) {
            $lib = dirname(__DIR__) . '/includes/PfJobsFollowup.php';
            if (is_file($lib)) {
                require_once $lib;
                if (class_exists('PfJobsFollowup', false) && method_exists('PfJobsFollowup', 'loadByCode')) {
                    $row = PfJobsFollowup::loadByCode($code);
                    if (is_array($row) && method_exists('PfJobsFollowup', 'candidatePhotoPath')) {
                        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
                        $p = PfJobsFollowup::candidatePhotoPath($row, $pl, $code);
                        if (is_string($p) && $p !== '' && is_file($p)) {
                            return $p;
                        }
                    }
                }
            }
        }
        return '';
    }

    /**
     * Bouton officiel Cloud API : un clic ouvre l’URL (display_text max. 20).
     *
     * @return array{ok:bool,error:string}
     */
    private static function sendCtaUrl(string $to, string $body, string $label, string $url, string $phoneId, string $token, string $imageUrl = ''): array
    {
        $body = trim($body);
        if ($body === '') {
            $body = 'Appuyez sur le bouton.';
        }
        $blen = function_exists('mb_strlen') ? mb_strlen($body, 'UTF-8') : strlen($body);
        if ($blen > 1024) {
            $body = function_exists('mb_substr') ? mb_substr($body, 0, 1024, 'UTF-8') : substr($body, 0, 1024);
        }
        $interactive = array(
            'type' => 'cta_url',
            'body' => array('text' => $body),
            'action' => array(
                'name' => 'cta_url',
                'parameters' => array(
                    'display_text' => self::clipButtonLabel($label),
                    'url' => $url,
                ),
            ),
        );
        $imageUrl = trim($imageUrl);
        $hadImg = false;
        if ($imageUrl !== '') {
            $mid = '';
            $local = self::localDossierPhotoPath($imageUrl);
            if (($local === '' || !is_file($local)) && preg_match('/(TV-\d{3}-\d{3})/i', $imageUrl, $tvHdr)) {
                $tvLib = dirname(__DIR__) . '/includes/PfTombola.php';
                if (is_file($tvLib)) {
                    require_once $tvLib;
                    if (class_exists('PfTombola', false) && method_exists('PfTombola', 'photoPath')) {
                        $tvPath = PfTombola::photoPath(strtoupper($tvHdr[1]));
                        if (is_string($tvPath) && $tvPath !== '' && is_file($tvPath)) {
                            $local = $tvPath;
                        }
                    }
                }
            }
            if ($local !== '' && is_file($local)) {
                $ext = strtolower((string) pathinfo($local, PATHINFO_EXTENSION));
                $mime = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
                try {
                    $mid = self::uploadMedia($phoneId, $local, $token, $mime, 'profil.' . ($ext !== '' ? $ext : 'jpg'));
                } catch (Throwable $eUp) {
                    $mid = '';
                }
            }
            if ($mid === '' && preg_match('#^https?://#i', $imageUrl)) {
                $mid = self::uploadMediaFromUrl($phoneId, $imageUrl, $token);
            }
            /* TV : 2e essai via checking?photo=1 si l’URL initiale n’a pas donné de média. */
            if ($mid === '' && preg_match('/(TV-\d{3}-\d{3})/i', $imageUrl, $tvAlt)) {
                $altUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode(strtoupper($tvAlt[1])) . '&photo=1';
                if (strcasecmp($altUrl, $imageUrl) !== 0) {
                    $mid = self::uploadMediaFromUrl($phoneId, $altUrl, $token);
                    if ($mid !== '') {
                        $imageUrl = $altUrl;
                    }
                }
            }
            if ($mid !== '') {
                $interactive['header'] = array('type' => 'image', 'image' => array('id' => $mid));
                $hadImg = true;
            } elseif (preg_match('#^https?://#i', $imageUrl)) {
                $interactive['header'] = array('type' => 'image', 'image' => array('link' => $imageUrl));
                $hadImg = true;
            }
        }
        $payload = array(
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'interactive',
            'interactive' => $interactive,
        );
        $lastErr = '';
        try {
            $res = self::graphPost('/' . $phoneId . '/messages', $payload, $token);
        } catch (Throwable $eCta) {
            $lastErr = $eCta->getMessage();
            $res = array();
            if ($hadImg) {
                unset($interactive['header']);
                $hadImg = false;
                $payload['interactive'] = $interactive;
                try {
                    $res = self::graphPost('/' . $phoneId . '/messages', $payload, $token);
                    $lastErr = '';
                } catch (Throwable $eCta2) {
                    $lastErr = $eCta2->getMessage();
                    $res = array();
                }
            }
        }
        $ok = !empty($res['messages'][0]['id']);
        if (!$ok && $lastErr !== '') {
            self::logKeyna('cta_fail to=' . $to . ' ' . $lastErr);
        }
        if ($ok) {
            $ctaMeta = array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) ($res['messages'][0]['id'] ?? ''),
                'actor' => 'ai',
                'buttons' => array(array(
                    'label' => self::clipButtonLabel($label),
                    'url' => $url,
                )),
            );
            if ($hadImg && $imageUrl !== '' && preg_match('#^https?://#i', $imageUrl)) {
                $ctaMeta['media_kind'] = 'image';
                $ctaMeta['media_url'] = $imageUrl;
            }
            self::storeMessage($to, self::lineLabel($phoneId), $body, 'out', array(), $ctaMeta);
        }
        return array('ok' => $ok, 'error' => $ok ? '' : ($lastErr !== '' ? $lastErr : 'cta_no_id'), 'image' => $ok && $hadImg);
    }

    /**
     * Synthèse OpenAI (voix Keyna) + envoi audio Cloud API (note vocale).
     *
     * @return array{ok:bool,error:string}
     */
    private static function deliverVoice(string $to, string $text, $cfg, string $preferredPhoneId): array
    {
        $to = preg_replace('/\D+/', '', $to) ?: '';
        $text = trim($text);
        if ($to === '' || $text === '') {
            return array('ok' => false, 'error' => 'audio_empty');
        }
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return array('ok' => false, 'error' => 'unipile_missing');
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!class_exists('PfUnipile', false)) {
            return array('ok' => false, 'error' => 'unipile_missing');
        }
        $agentId = 'pub';
        try {
            $uc = PfUnipile::loadConfig($cfg);
            $agentId = trim((string) ($uc['agent_id'] ?? 'pub')) ?: 'pub';
        } catch (Throwable $eCfg) {
        }
        /* Opus/OGG uniquement : les MP3 arrivent comme fichiers « télécharger en Wi‑Fi ». */
        $tts = PfUnipile::synthesizeSpeech($text, $cfg, $agentId, 'opus');
        if (empty($tts['ok']) || empty($tts['path']) || !is_file((string) $tts['path'])) {
            return array('ok' => false, 'error' => (string) ($tts['error'] ?? 'tts_opus_fail'));
        }
        $path = (string) $tts['path'];
        $mime = trim((string) ($tts['mime'] ?? ''));
        if ($mime === '') {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = ($ext === 'ogg' || $ext === 'opus') ? 'audio/ogg' : 'audio/mpeg';
        }
        $store = self::loadStore();
        $ids = self::senderPhoneIds($preferredPhoneId, $store);
        $last = array('ok' => false, 'error' => 'audio_send_fail');
        foreach ($ids as $id) {
            $last = self::sendAudioFile($to, $path, $id, $mime, true);
            if (!empty($last['ok'])) {
                @unlink($path);
                return array('ok' => true, 'error' => '');
            }
        }
        @unlink($path);
        return array('ok' => false, 'error' => (string) ($last['error'] ?? 'audio_send_fail'));
    }

    /**
     * Upload audio puis note vocale Cloud API (voice:true + OGG/Opus de préférence).
     *
     * @return array{ok:bool,error?:string,response?:array}
     */
    public static function sendAudioFile(
        string $to,
        string $filePath,
        string $fromPhoneId = '',
        string $mime = '',
        bool $asVoiceNote = true
    ): array {
        $s = self::loadStore();
        $phoneId = trim($fromPhoneId) !== '' ? trim($fromPhoneId) : trim((string) ($s['phone_number_id'] ?? ''));
        $token = trim((string) ($s['access_token'] ?? ''));
        $to = preg_replace('/\D+/', '', $to) ?: '';
        if ($phoneId === '' || $token === '' || $to === '' || $filePath === '' || !is_file($filePath)) {
            return array('ok' => false, 'error' => 'audio_params');
        }
        if (!class_exists('CURLFile')) {
            return array('ok' => false, 'error' => 'CURLFile requis');
        }
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($mime === '') {
            if ($ext === 'ogg' || $ext === 'opus') {
                $mime = 'audio/ogg';
            } elseif ($ext === 'aac' || $ext === 'm4a') {
                $mime = 'audio/aac';
            } else {
                $mime = 'audio/mpeg';
            }
        }
        /* Note vocale Meta = OGG Opus uniquement (sinon WhatsApp demande le Wi‑Fi). */
        $forceVoice = $asVoiceNote && ($mime === 'audio/ogg' || $ext === 'ogg' || $ext === 'opus');
        $uploadName = $forceVoice ? 'voice.ogg' : ('audio.' . ($ext !== '' ? $ext : 'mp3'));
        try {
            $mediaId = self::uploadMedia($phoneId, $filePath, $token, $mime, $uploadName);
        } catch (Throwable $eUp) {
            self::logKeyna('audio_upload_fail ' . $eUp->getMessage());
            return array('ok' => false, 'error' => $eUp->getMessage());
        }
        if ($mediaId === '') {
            return array('ok' => false, 'error' => 'media_id_empty');
        }
        $audioBody = array('id' => $mediaId);
        if ($forceVoice) {
            $audioBody['voice'] = true;
        }
        try {
            $res = self::graphPost('/' . $phoneId . '/messages', array(
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'audio',
                'audio' => $audioBody,
            ), $token);
        } catch (Throwable $eSend) {
            self::logKeyna('audio_send_fail ' . $eSend->getMessage());
            return array('ok' => false, 'error' => $eSend->getMessage());
        }
        $ok = !empty($res['messages'][0]['id']);
        $voiceFile = '';
        if ($ok && is_file($filePath)) {
            $voiceDir = dirname(__DIR__) . '/generated/wa-voices';
            if (!is_dir($voiceDir)) {
                @mkdir($voiceDir, 0775, true);
            }
            $voiceExt = ($ext === 'mp3') ? 'mp3' : 'ogg';
            try {
                $voiceFile = bin2hex(random_bytes(8)) . '.' . $voiceExt;
            } catch (Throwable $eName) {
                $voiceFile = substr(md5($filePath . microtime(true)), 0, 16) . '.' . $voiceExt;
            }
            if (!@copy($filePath, $voiceDir . '/' . $voiceFile)) {
                $voiceFile = '';
            }
        }
        if ($ok) {
            self::storeMessage($to, self::lineLabel($phoneId), '[Note vocale Keyna]', 'out', array(), array(
                'phone_number_id' => $phoneId,
                'line_display' => self::lineLabel($phoneId),
                'id' => (string) ($res['messages'][0]['id'] ?? ''),
                'actor' => 'ai',
                'media_kind' => 'audio',
                'media_file' => $voiceFile,
            ));
        }
        return array('ok' => $ok, 'response' => $res, 'error' => $ok ? '' : 'audio_no_id');
    }

    private static function uploadMedia(
        string $phoneId,
        string $filePath,
        string $token,
        string $mime = 'audio/mpeg',
        string $filename = ''
    ): string {
        $url = 'https://graph.facebook.com/' . self::GRAPH_VER . '/' . rawurlencode($phoneId) . '/media';
        $ch = curl_init($url);
        if ($filename === '') {
            $filename = basename($filePath);
        }
        $file = new CURLFile($filePath, $mime, $filename);
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $token,
                'Accept: application/json',
            ),
            CURLOPT_POSTFIELDS => array(
                'messaging_product' => 'whatsapp',
                'type' => $mime,
                'file' => $file,
            ),
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
        ));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        if (!is_array($json) || $code >= 400) {
            $msg = is_array($json) ? (string) ($json['error']['message'] ?? ('HTTP ' . $code)) : ('HTTP ' . $code);
            throw new RuntimeException($msg);
        }
        return trim((string) ($json['id'] ?? ''));
    }

    private static function humanSendError(string $raw, string $phoneId = '', string $token = ''): string
    {
        $raw = trim($raw);
        $low = strtolower($raw);
        if (strpos($low, 'authentication') !== false
            || strpos($low, 'oauth') !== false
            || strpos($low, 'invalid oauth') !== false
            || strpos($low, 'session has expired') !== false
            || strpos($low, 'error validating access token') !== false
            || strpos($low, 'access token') !== false && (strpos($low, 'expired') !== false || strpos($low, 'invalid') !== false)
        ) {
            return 'Jeton Meta refusé (Authentication Error). Le Phone number ID est bon'
                . ($phoneId !== '' ? (' (' . $phoneId . ')') : '')
                . ', mais le jeton enregistré n’a pas le droit d’envoyer. '
                . 'Dans Meta Business → Utilisateurs système, créez un jeton permanent avec '
                . 'whatsapp_business_messaging + whatsapp_business_management, assignez-le au compte WhatsApp, '
                . 'collez-le dans Intégration (pas le jeton temporaire de 24 h), puis Enregistrer.';
        }
        if (strpos($low, '131042') !== false || strpos($low, 'business eligibility') !== false || strpos($low, 'payment issue') !== false) {
            return 'Meta bloque la livraison (131042). Ce n’est pas Keyna : le compte WhatsApp Cloud n’est pas éligible à la facturation des conversations. '
                . 'Les clients venus d’une pub / bouton Facebook (entrée Click-to-WhatsApp) peuvent encore recevoir, '
                . 'parce que Meta facture ça via les publicités. Un message écrit directement sur le numéro est une conversation WhatsApp payante : '
                . 'il faut un moyen de paiement rattaché au compte WhatsApp (WhatsApp Manager → Facturation), pas seulement au compte Pubs. '
                . 'Vérifiez aussi fuseau horaire, devise et infos fiscales.';
        }
        if (strpos($low, 'does not exist') !== false || strpos($low, 'does not support') !== false || strpos($low, 'missing permissions') !== false) {
            if ($phoneId === '1318075988064309') {
                $sees = false;
                if ($token !== '') {
                    $probe = self::probeSendToken($token, $phoneId);
                    $sees = !empty($probe['ok']);
                }
                if ($sees) {
                    return 'Le jeton voit le 1318075988064309, mais il n’a pas le droit d’envoyer. Régénérez le jeton du Conversions API System User avec whatsapp_business_messaging, collez-le, puis Enregistrer.';
                }
                return 'Le Phone number ID 1318075988064309 est le bon. Le jeton enregistré ne voit pas ce numéro. Dans Meta → Utilisateurs système → Conversions API System User, générez un jeton permanent (whatsapp_business_messaging + whatsapp_business_management) assigné au compte +1 206-336-3620, collez-le dans Intégration, puis Enregistrer. Keyna répondra dès que ce jeton est accepté.';
            }
            return 'Identifiant Meta incorrect pour l’envoi'
                . ($phoneId !== '' ? (' (' . $phoneId . ')') : '')
                . '. Utilisez le Phone number ID (ex. 1318075988064309), pas l’ID du compte WhatsApp.';
        }
        return $raw !== '' ? $raw : 'Envoi refusé par Meta.';
    }

    /**
     * Vérifie que le jeton peut lire le Phone number ID (sinon l’envoi échouera).
     *
     * @return array{ok:bool,message:string,display:string}
     */
    public static function probeSendToken(string $token, string $phoneId): array
    {
        $token = trim($token);
        $phoneId = trim($phoneId);
        if ($token === '' || $phoneId === '') {
            return array('ok' => false, 'message' => 'Jeton ou Phone number ID manquant.', 'display' => '');
        }
        try {
            $one = self::graphGet('/' . $phoneId, array(
                'fields' => 'id,display_phone_number,verified_name',
            ), $token);
        } catch (Throwable $e) {
            return array(
                'ok' => false,
                'message' => self::humanSendError($e->getMessage(), $phoneId),
                'display' => '',
            );
        }
        $display = trim((string) ($one['display_phone_number'] ?? ''));
        if ($display === '') {
            return array(
                'ok' => false,
                'message' => 'Ce jeton ne lit pas le Phone number ID ' . $phoneId . '. Utilisez un jeton permanent System User lié à ce numéro.',
                'display' => '',
            );
        }
        return array(
            'ok' => true,
            'message' => 'Jeton OK pour ' . $display . ' (ID ' . $phoneId . ').',
            'display' => $display,
        );
    }

    /**
     * Ne garde que les vrais Phone number ID. Un ID WABA est développé en numéros.
     *
     * @param array<string,mixed> $store
     * @return list<string>
     */
    /**
     * Phone number ID Graph de la ligne qui a reçu le message.
     * US 12063363620 → 1318075988064309
     * RDC +243 860 521 395 → 1490334064153583
     *
     * @param array<string,mixed> $store
     */
    private static function canonicalPhoneId(string $id, string $display, array $store): string
    {
        $id = preg_replace('/\D+/', '', trim($id)) ?: '';
        $displayDigits = preg_replace('/\D+/', '', $display) ?: '';
        $waba = preg_replace('/\D+/', '', (string) ($store['waba_id'] ?? '')) ?: '1787036393427948';
        if ($displayDigits === '12063363900' || $id === '12063363900' || $id === '991454144062564') {
            if (self::isPageCloudId($id)) {
                return $id;
            }
            $alt = self::rawPhoneIdForDigits($store, '12063363900');
            if (self::isPageCloudId($alt)) {
                return $alt;
            }
            return self::pageCloudId($store);
        }
        $map = array(
            '12063363620' => '1318075988064309',
            '243860521395' => '1490334064153583',
            '1318075988064309' => '1318075988064309',
            '1490334064153583' => '1490334064153583',
        );
        if (isset($map[$id])) {
            return $map[$id];
        }
        if (isset($map[$displayDigits])) {
            return $map[$displayDigits];
        }
        if (self::isAccountId($id) || self::isAccountId($waba) && $id === $waba) {
            $id = '';
        }
        if ($id !== '' && $id !== $waba && !self::isAccountId($id) && strlen($id) >= 14) {
            return $id;
        }
        $linked = preg_replace('/\D+/', '', (string) ($store['phone_number_id'] ?? '')) ?: '';
        if (isset($map[$linked])) {
            return $map[$linked];
        }
        if ($linked !== '' && $linked !== $waba && strlen($linked) >= 14) {
            return $linked;
        }
        return '1318075988064309';
    }

    /** Phone number ID Cloud du WhatsApp de la page (+1 206-336-3900). */
    private static function pageCloudId(array $store): string
    {
        $id = preg_replace('/\D+/', '', (string) ($store['phone_test_id'] ?? '')) ?: '';
        $disp = preg_replace('/\D+/', '', (string) ($store['phone_test_display'] ?? '')) ?: '';
        if (($disp === '12063363900' || $id === '991454144062564') && self::isPageCloudId($id)) {
            return $id;
        }
        $map = is_array($store['phone_ids_by_display'] ?? null) ? $store['phone_ids_by_display'] : array();
        $saved = preg_replace('/\D+/', '', (string) ($map['12063363900'] ?? '')) ?: '';
        if (self::isPageCloudId($saved)) {
            return $saved;
        }
        return '991454144062564';
    }

    /** Phone number ID Cloud du 3900 : ni les chiffres du numéro, ni le 3620, ni un WABA. */
    private static function isPageCloudId(string $id): bool
    {
        $id = preg_replace('/\D+/', '', $id) ?: '';
        return strlen($id) >= 14
            && $id !== '12063363900'
            && $id !== '1318075988064309'
            && !self::isAccountId($id);
    }

    /** ID de compte (WABA / Messaging Account), pas un Phone number ID. */
    private static function isAccountId(string $id): bool
    {
        return in_array($id, array('2164171851170019', '1787036393427948'), true);
    }

    private static function senderPhoneIds(string $preferred, array $store): array
    {
        $token = trim((string) ($store['access_token'] ?? ''));
        $waba = trim((string) ($store['waba_id'] ?? ''));
        $ordered = array();
        $push = static function (string $id) use (&$ordered, $waba): void {
            $id = trim($id);
            if ($id === '' || $id === $waba || in_array($id, $ordered, true)) {
                return;
            }
            $ordered[] = $id;
        };
        $rawPreferred = preg_replace('/\D+/', '', trim($preferred)) ?: '';
        $preferred = self::canonicalPhoneId(trim($preferred), '', $store);
        /* Une seule ligne : celle qui a reçu le message (3620 ou page Facebook 3900). */
        if ($preferred !== '' && $preferred !== $waba && !self::isAccountId($preferred)) {
            return array($preferred);
        }
        if ($rawPreferred === '12063363900') {
            return array();
        }
        /* 2) Numéros saisis + portefeuille Business enregistré. */
        $push((string) ($store['phone_live_id'] ?? ''));
        $push((string) ($store['phone_number_id'] ?? ''));
        $push((string) ($store['phone_test_id'] ?? ''));
        foreach (self::publicPhones($store) as $p) {
            $push((string) ($p['id'] ?? ''));
        }
        /* 3) Autres numéros du WABA (jeton System User). */
        if ($token !== '' && $waba !== '') {
            foreach (self::phonesUnder($waba, $token) as $childId => $_display) {
                $push((string) $childId);
            }
        }
        return $ordered;
    }

    private static function readPhoneDisplay(string $id, string $token): ?string
    {
        $id = trim($id);
        if ($id === '' || $token === '') {
            return null;
        }
        try {
            $one = self::graphGet('/' . $id, array(
                'fields' => 'id,display_phone_number',
            ), $token);
        } catch (Throwable $e) {
            return null;
        }
        $display = trim((string) ($one['display_phone_number'] ?? ''));
        if ($display === '') {
            return null;
        }
        return $display;
    }

    /** @return array<string,string> */
    private static function phonesUnder(string $id, string $token): array
    {
        $out = array();
        $id = trim($id);
        if ($id === '' || $token === '') {
            return $out;
        }
        try {
            $phones = self::graphGet('/' . $id . '/phone_numbers', array(
                'fields' => 'id,display_phone_number',
            ), $token);
        } catch (Throwable $e) {
            return $out;
        }
        $rows = is_array($phones['data'] ?? null) ? $phones['data'] : array();
        foreach ($rows as $p) {
            if (!is_array($p)) {
                continue;
            }
            $pid = trim((string) ($p['id'] ?? ''));
            $display = trim((string) ($p['display_phone_number'] ?? ''));
            if ($pid !== '' && $display !== '') {
                $out[$pid] = $display;
            }
        }
        return $out;
    }

    private static function keynaReply(string $phone, string $name, string $text, $cfg, string $messageId = ''): string
    {
        $pack = self::keynaReplyPack($phone, $name, $text, $cfg, $messageId);
        return (string) ($pack['reply'] ?? '');
    }

    /** @return array{reply:string,admin:bool} */
    private static function keynaReplyPack(string $phone, string $name, string $text, $cfg, string $messageId = '', bool $inboundVoice = false, string $phoneId = '', array $inboundMsg = array(), string $mediaPath = '', string $mediaMime = ''): array
    {
        $phone = preg_replace('/\D+/', '', $phone) ?: $phone;
        $chatId = 'meta:' . $phone;
        $fallback = class_exists('PfUnipile', false)
            ? PfUnipile::technicalFallbackReply($chatId . '|' . $messageId . '|' . $phoneId)
            : 'Bonjour, je suis Keyna de Paisible Fly. Comment puis-je vous aider ?';
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return array('reply' => $fallback, 'admin' => false);
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!class_exists('PfUnipile', false)) {
            return array('reply' => $fallback, 'admin' => false);
        }
        $fallback = PfUnipile::technicalFallbackReply($chatId . '|' . $messageId . '|' . $phoneId);
        try {
            if (PfUnipile::loadHistory($chatId, $cfg) === array()) {
                foreach (self::historyForAi($phone) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    PfUnipile::appendHistory(
                        $chatId,
                        (string) ($row['role'] ?? 'user'),
                        (string) ($row['content'] ?? ''),
                        $cfg
                    );
                }
            }
        } catch (Throwable $eSeed) {
        }
        $pack = PfUnipile::composeKeynaWhatsAppReply(
            $chatId,
            $phone,
            $name,
            $text,
            $messageId,
            $cfg,
            array(
                'inbound_raw_text' => $text,
                'inbound_voice' => $inboundVoice,
                'detected_urls' => (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'extractUrlsFromText'))
                    ? PfAgentAi::extractUrlsFromText($text)
                    : array(),
                'channel' => 'whatsapp',
                'phone_number_id' => trim($phoneId),
                'ad_ctx' => self::cloudAdCtx(is_array($inboundMsg) ? $inboundMsg : array()),
                'media_path' => $mediaPath,
                'media_mime' => $mediaMime,
            )
        );
        $reply = trim((string) ($pack['reply'] ?? ''));
        if ($reply === '') {
            $reply = PfUnipile::technicalFallbackReply($chatId . '|' . $phone . '|' . $messageId);
        }
        $uiButtons = array();
        if (is_array($pack['ui']['buttons'] ?? null)) {
            $uiButtons = $pack['ui']['buttons'];
        }
        $carousel = array();
        if (is_array($pack['ui']['carousel'] ?? null)) {
            $carousel = $pack['ui']['carousel'];
        }
        return array(
            'reply' => $reply,
            'admin' => !empty($pack['admin']),
            'buttons' => $uiButtons,
            'carousel' => $carousel,
            'wa_voice' => !empty($pack['ui']['wa_voice']),
        );
    }

    private static function historyForAi(string $phone): array
    {
        $box = self::loadInbox();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $out = array();
        foreach ($msgs as $m) {
            if (!is_array($m)) {
                continue;
            }
            $peer = (string) ($m['from'] ?? '');
            $to = (string) ($m['to'] ?? '');
            if ($peer !== $phone && $to !== $phone) {
                continue;
            }
            $dir = (string) ($m['direction'] ?? 'in');
            $body = trim((string) ($m['body'] ?? ''));
            if ($body === '') {
                continue;
            }
            if ($dir === 'out' && !empty($m['cards']) && is_array($m['cards'])) {
                $ids = array();
                foreach ($m['cards'] as $card) {
                    if (!is_array($card)) {
                        continue;
                    }
                    $p = trim((string) ($card['payload'] ?? $card['id'] ?? ''));
                    if ($p !== '') {
                        $ids[] = $p;
                    }
                }
                if ($ids !== array()) {
                    $body .= "\n[WA_CARDS:" . implode('|', $ids) . ']';
                }
            }
            $rowAi = array(
                'role' => $dir === 'out' ? 'assistant' : 'user',
                'content' => $body,
            );
            $atAi = trim((string) ($m['created_at'] ?? ''));
            if ($atAi !== '') {
                $rowAi['created_at'] = $atAi;
            }
            $out[] = $rowAi;
        }
        if (count($out) > 48) {
            $out = array_slice($out, -48);
        }
        return $out;
    }

    /** @return list<string> */
    private static function inboxPaths(): array
    {
        $root = dirname(__DIR__);
        return array(
            $root . '/generated/whatsapp-meta-inbox.json',
            $root . '/config/whatsapp-meta-inbox.json',
        );
    }

    public static function loadInbox(): array
    {
        $convs = array();
        $msgs = array();
        $seen = array();
        foreach (self::inboxPaths() as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (!is_array($raw)) {
                continue;
            }
            $rows = is_array($raw['conversations'] ?? null) ? $raw['conversations'] : array();
            foreach ($rows as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $id = (string) ($c['wa_id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $prev = (string) ($convs[$id]['last_at'] ?? '');
                if (!isset($convs[$id]) || strcmp((string) ($c['last_at'] ?? ''), $prev) > 0) {
                    $convs[$id] = $c;
                }
            }
            $mrows = is_array($raw['messages'] ?? null) ? $raw['messages'] : array();
            foreach ($mrows as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $k = (string) ($m['id'] ?? '') . '|' . (string) ($m['created_at'] ?? '') . '|' . (string) ($m['direction'] ?? '') . '|' . (string) ($m['body'] ?? '') . '|' . (string) ($m['from'] ?? '');
                if (isset($seen[$k])) {
                    continue;
                }
                $seen[$k] = true;
                $msgs[] = $m;
            }
        }
        usort($msgs, static function ($a, $b) {
            return strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
        });
        if (count($msgs) > 4000) {
            $msgs = array_slice($msgs, -4000);
        }
        $list = array_values($convs);
        usort($list, static function ($a, $b) {
            return strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? ''));
        });
        return array('conversations' => $list, 'messages' => $msgs);
    }

    /** @param array<string,mixed> $meta */
    private static function storeMessage(string $waId, string $from, string $body, string $dir, array $names = array(), array $meta = array()): void
    {
        $box = self::loadInbox();
        $now = date('c');
        $at = trim((string) ($meta['created_at'] ?? ''));
        if ($at === '') {
            $at = $now;
        }
        $historic = !empty($meta['history']);
        $name = (string) ($names[$waId] ?? '');
        $lineId = trim((string) ($meta['phone_number_id'] ?? ''));
        $lineDisplay = trim((string) ($meta['line_display'] ?? ''));
        if ($lineId === '991454144062564' || ($lineId !== '' && $lineId === self::pageCloudId(self::loadStore()))) {
            $lineId = self::pageCloudId(self::loadStore());
            $lineDisplay = '12063363900';
        }
        $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
        $found = false;
        foreach ($convs as &$c) {
            if ((string) ($c['wa_id'] ?? '') === $waId) {
                if (strcmp($at, (string) ($c['last_at'] ?? '')) >= 0) {
                    $c['last_body'] = $body;
                    $c['last_at'] = $at;
                }
                if ($dir === 'in' && !$historic) {
                    $c['unread'] = (int) ($c['unread'] ?? 0) + 1;
                }
                if ($name !== '') {
                    $c['name'] = $name;
                }
                if ($lineId !== '') {
                    $c['phone_number_id'] = $lineId;
                }
                if ($lineDisplay !== '') {
                    $c['line_display'] = $lineDisplay;
                }
                $found = true;
                break;
            }
        }
        unset($c);
        if (!$found) {
            $convs[] = array(
                'wa_id' => $waId,
                'name' => $name !== '' ? $name : $waId,
                'last_body' => $body,
                'last_at' => $at,
                'unread' => ($dir === 'in' && !$historic) ? 1 : 0,
                'phone_number_id' => $lineId,
                'line_display' => $lineDisplay,
            );
        }
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $mid = (string) ($meta['id'] ?? '');
        if ($mid !== '') {
            foreach ($msgs as $existing) {
                if (is_array($existing) && (string) ($existing['id'] ?? '') === $mid) {
                    $json = json_encode(array(
                        'conversations' => $convs,
                        'messages' => $msgs,
                    ), JSON_UNESCAPED_UNICODE);
                    foreach (self::inboxPaths() as $path) {
                        $dirPath = dirname($path);
                        if (!is_dir($dirPath)) {
                            @mkdir($dirPath, 0775, true);
                        }
                        @file_put_contents($path, $json, LOCK_EX);
                    }
                    return;
                }
            }
        }
        $row = array(
            'id' => $mid,
            'from' => $dir === 'in' ? $waId : $from,
            'to' => $dir === 'in' ? $from : $waId,
            'body' => $body,
            'direction' => $dir,
            'created_at' => $at,
            'phone_number_id' => $lineId,
            'line_display' => $lineDisplay,
        );
        $kind = trim((string) ($meta['media_kind'] ?? ''));
        $file = basename((string) ($meta['media_file'] ?? ''));
        if ($kind !== '') {
            $row['media_kind'] = $kind;
        }
        if ($file !== '') {
            $row['media_file'] = $file;
        }
        $mediaName = trim((string) ($meta['media_name'] ?? ''));
        if ($mediaName !== '') {
            $row['media_name'] = $mediaName;
        }
        $mediaUrl = trim((string) ($meta['media_url'] ?? ''));
        if ($mediaUrl !== '' && preg_match('#^https?://#i', $mediaUrl)) {
            $row['media_url'] = $mediaUrl;
            if ($kind === '') {
                $row['media_kind'] = 'image';
            }
        }
        if (!empty($meta['buttons']) && is_array($meta['buttons'])) {
            $row['buttons'] = array_values($meta['buttons']);
        }
        if (!empty($meta['cards']) && is_array($meta['cards'])) {
            $row['cards'] = array_values($meta['cards']);
        }
        if (trim((string) ($meta['actor'] ?? '')) !== '') {
            $row['actor'] = trim((string) $meta['actor']);
        }
        $msgs[] = $row;
        if (count($msgs) > 4000) {
            $msgs = array_slice($msgs, -4000);
        }
        $json = json_encode(array(
            'conversations' => $convs,
            'messages' => $msgs,
        ), JSON_UNESCAPED_UNICODE);
        foreach (self::inboxPaths() as $path) {
            $dirPath = dirname($path);
            if (!is_dir($dirPath)) {
                @mkdir($dirPath, 0775, true);
            }
            @file_put_contents($path, $json, LOCK_EX);
        }
        if ($dir === 'in' && !$historic) {
            try {
                if (is_file(__DIR__ . '/PfUnipile.php')) {
                    require_once __DIR__ . '/PfUnipile.php';
                    if (class_exists('PfUnipile', false)) {
                        PfUnipile::notifyInboundAdmin($waId, $waId, $name, $body, false, null, array('channel' => 'whatsapp'));
                    }
                }
            } catch (Throwable $e) {
            }
            try {
                if (is_file(__DIR__ . '/PfWorkPing.php')) {
                    require_once __DIR__ . '/PfWorkPing.php';
                    PfWorkPing::now('whatsapp', $name !== '' ? $name : $waId, $body, $mid !== '' ? $mid : $waId, $waId);
                }
            } catch (Throwable $e) {
            }
        }
    }

    /** @param array<string,mixed> $msg */
    /**
     * Click-to-WhatsApp / aperçu Facebook (referral.source_url, fb.me, titre, code).
     */
    private static function cloudReferralBlob(array $msg): string
    {
        $bits = array();
        $ref = is_array($msg['referral'] ?? null) ? $msg['referral'] : array();
        if ($ref === array() && is_array($msg['context'] ?? null) && is_array($msg['context']['referred_product'] ?? null)) {
            $ref = $msg['context']['referred_product'];
        }
        foreach (array(
            'source_url', 'sourceUrl', 'url', 'headline', 'body', 'source_id', 'sourceId',
            'ctwa_clid', 'image_url', 'thumbnail_url', 'video_url', 'media_type',
            'source_type', 'description', 'caption', 'welcome_message_text',
        ) as $k) {
            $v = trim((string) ($ref[$k] ?? ''));
            if ($v !== '') {
                $bits[] = $v;
            }
        }
        $ctx = is_array($msg['context'] ?? null) ? $msg['context'] : array();
        foreach (array('from', 'id') as $ck) {
            unset($ctx[$ck]);
        }
        if ($ctx !== array()) {
            $enc = json_encode($ctx, JSON_UNESCAPED_UNICODE);
            if (is_string($enc) && strlen($enc) > 8 && strlen($enc) < 2500) {
                $bits[] = $enc;
            }
        }
        $bits = array_values(array_unique(array_filter($bits)));
        return $bits !== array() ? ('[FB] ' . implode("\n", $bits)) : '';
    }

    /**
     * Contexte pub Cloud API (referral Graph) pour matcher l’offre sans CP.
     *
     * @param array<string,mixed> $msg
     * @return array{urls:list<string>,headline:string,body:string,source_ids:list<string>,image_url:string,thumbnail_url:string,video_url:string,media_description:string}
     */
    private static function cloudAdCtx(array $msg): array
    {
        $out = array(
            'urls' => array(),
            'headline' => '',
            'body' => '',
            'source_ids' => array(),
            'image_url' => '',
            'thumbnail_url' => '',
            'video_url' => '',
            'media_description' => '',
        );
        $ref = is_array($msg['referral'] ?? null) ? $msg['referral'] : array();
        if ($ref === array() && is_array($msg['context'] ?? null) && is_array($msg['context']['referred_product'] ?? null)) {
            $ref = $msg['context']['referred_product'];
        }
        if ($ref === array()) {
            return $out;
        }
        foreach (array('source_url', 'sourceUrl', 'url') as $k) {
            $u = trim((string) ($ref[$k] ?? ''));
            if ($u !== '' && preg_match('#^https?://#i', $u)) {
                $out['urls'][] = $u;
            } elseif ($u !== '' && preg_match('#^(?:www\.|fb\.me/)#i', $u)) {
                $out['urls'][] = 'https://' . $u;
            }
        }
        $out['headline'] = trim((string) ($ref['headline'] ?? ($ref['title'] ?? '')));
        $out['body'] = trim((string) ($ref['body'] ?? ($ref['description'] ?? ($ref['caption'] ?? ''))));
        $out['media_description'] = trim((string) ($ref['body'] ?? '') . "\n" . (string) ($ref['description'] ?? '') . "\n" . (string) ($ref['caption'] ?? ''));
        $out['image_url'] = trim((string) ($ref['image_url'] ?? ''));
        $out['thumbnail_url'] = trim((string) ($ref['thumbnail_url'] ?? ''));
        $out['video_url'] = trim((string) ($ref['video_url'] ?? ''));
        foreach (array($out['image_url'], $out['thumbnail_url'], $out['video_url']) as $mu) {
            if ($mu !== '' && preg_match('#^https?://#i', $mu)) {
                $out['urls'][] = $mu;
            }
        }
        foreach (array('source_id', 'sourceId', 'ctwa_clid') as $k) {
            $sid = trim((string) ($ref[$k] ?? ''));
            if ($sid !== '') {
                $out['source_ids'][] = $sid;
            }
        }
        $out['urls'] = array_values(array_unique(array_filter($out['urls'])));
        $out['source_ids'] = array_values(array_unique(array_filter($out['source_ids'])));
        $out['media_description'] = trim($out['media_description']);
        return $out;
    }

    /** Titre de la carte cliquée (code CP dans le titre → routage du détail). */
    private static function interestCardHint(array $msg, string $btnId): string
    {
        $btnId = trim($btnId);
        $from = preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')) ?: '';
        $cards = self::recallLastCarousel($from);
        $box = self::loadInbox();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $ctxId = trim((string) ($msg['context']['id'] ?? ''));
        if ($ctxId !== '') {
            foreach ($msgs as $m) {
                if (!is_array($m) || (string) ($m['id'] ?? '') !== $ctxId) {
                    continue;
                }
                $fromCtx = self::cardsFromStoredMessage($m);
                if ($fromCtx !== array()) {
                    $cards = $fromCtx;
                }
                break;
            }
        }
        $want = strtolower(preg_replace('/^interest_/i', '', $btnId) ?? $btnId);
        foreach ($cards as $c) {
            if (!is_array($c)) {
                continue;
            }
            $p = trim((string) ($c['payload'] ?? $c['id'] ?? ''));
            $n = strtolower(preg_replace('/^interest_/i', '', $p) ?? $p);
            if ($want !== '' && ($n === $want || strcasecmp($p, $btnId) === 0)) {
                return trim((string) ($c['title'] ?? ''));
            }
        }
        return '';
    }

    /**
     * Le bouton cliqué prime sur le texte du bloc cité (ancien message).
     */
    private static function preferButtonClick(string $text, array $msg): string
    {
        $id = '';
        $title = '';
        $inter = is_array($msg['interactive'] ?? null) ? $msg['interactive'] : array();
        $br = is_array($inter['button_reply'] ?? null) ? $inter['button_reply'] : array();
        $id = trim((string) ($br['id'] ?? ''));
        $title = trim((string) ($br['title'] ?? ''));
        if ($id === '' && is_array($inter['list_reply'] ?? null)) {
            $id = trim((string) ($inter['list_reply']['id'] ?? ''));
            $title = trim((string) ($inter['list_reply']['title'] ?? ''));
        }
        if (($id === '' || $title === '') && is_array($msg['button'] ?? null)) {
            if ($id === '') {
                $id = trim((string) ($msg['button']['payload'] ?? ''));
            }
            if ($title === '') {
                $title = trim((string) ($msg['button']['text'] ?? ''));
            }
        }
        if ($id === '' || !preg_match('/^(svc_|cat_|pack_|dest_|interest_|nifchk_|nifsrc_|rdvrep_|rdvann_|pchk_)/i', $id)) {
            $fromCtx = self::buttonIdFromContext($msg, $title !== '' ? $title : $id);
            if ($fromCtx !== '') {
                $id = $fromCtx;
            }
        }
        if ($id === '' || !preg_match('/^svc_/i', $id)) {
            if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
                require_once __DIR__ . '/PfAgentAi.php';
            }
            if ($title !== '' && class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'serviceClickToken')) {
                $mapped = PfAgentAi::serviceClickToken($title);
                if ($mapped !== '') {
                    $id = $mapped;
                }
            }
        }
        if ($id !== '' && preg_match('/^(svc_|cat_|pack_|dest_|interest_|nifchk_|nifsrc_|rdvrep_|rdvann_|pchk_)/i', $id)) {
            $label = $title !== '' ? $title : $id;
            return '[WA_BTN:' . $id . '] ' . $label;
        }
        return $text;
    }

    /** Id du bouton cliqué, lu sur le message cité (le bloc qui affichait ce bouton). */
    private static function buttonIdFromContext(array $msg, string $title): string
    {
        $title = trim($title);
        $ctxId = trim((string) ($msg['context']['id'] ?? ''));
        if ($title === '' || $ctxId === '') {
            return '';
        }
        $box = self::loadInbox();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        foreach ($msgs as $m) {
            if (!is_array($m) || (string) ($m['id'] ?? '') !== $ctxId) {
                continue;
            }
            $buttons = is_array($m['buttons'] ?? null) ? $m['buttons'] : array();
            foreach ($buttons as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $lab = trim((string) ($b['title'] ?? $b['label'] ?? ''));
                $id = trim((string) ($b['id'] ?? $b['payload'] ?? ''));
                if ($id !== '' && strcasecmp($lab, $title) === 0) {
                    return $id;
                }
            }
            break;
        }
        return '';
    }

    /**
     * Clic « Ça m’intéresse » : Meta renvoie parfois l’index de carte, pas interest_{id}.
     */
    private static function resolveInterestButtonId(array $msg, string $btnId, string $btnTitle): string
    {
        $btnId = trim($btnId);
        if (preg_match('/(interest_[a-z0-9_\-]+)/i', $btnId, $hm)) {
            $found = $hm[1];
            for ($si = 0; $si < 5; $si++) {
                $nxt = preg_replace('/(_b|_x|_u\d+|_c\d+)$/i', '', $found);
                if ($nxt === null || $nxt === $found) {
                    break;
                }
                $found = $nxt;
            }
            return $found;
        }
        $isInterestTitle = (bool) preg_match('/[çc]a\s+m[\'’"«»]?\s*int[eé]resse/ui', $btnTitle)
            || (bool) preg_match('/[çc]a\s+m[\'’"«»]?\s*int[eé]resse/ui', $btnId);
        $from = preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')) ?: '';
        $inter = is_array($msg['interactive'] ?? null) ? $msg['interactive'] : array();
        $br = is_array($inter['button_reply'] ?? null) ? $inter['button_reply'] : array();
        $cc = is_array($inter['carousel_card_reply'] ?? null) ? $inter['carousel_card_reply'] : array();
        $cr = is_array($inter['carousel_reply'] ?? null) ? $inter['carousel_reply'] : array();
        $idx = null;
        foreach (array(
            $br['carousel_card_index'] ?? null,
            $br['card_index'] ?? null,
            $br['index'] ?? null,
            $cc['card_index'] ?? null,
            $cc['carousel_card_index'] ?? null,
            $cc['index'] ?? null,
            $cr['card_index'] ?? null,
            $cr['carousel_card_index'] ?? null,
            $cr['index'] ?? null,
            $inter['card_index'] ?? null,
            $inter['carousel_card_index'] ?? null,
            $inter['index'] ?? null,
            $msg['context']['card_index'] ?? null,
            $msg['context']['carousel_card_index'] ?? null,
            $msg['context']['index'] ?? null,
        ) as $maybe) {
            if ($maybe !== null && $maybe !== '' && is_numeric($maybe)) {
                $idx = (int) $maybe;
                break;
            }
        }
        if ($idx === null && preg_match('/^\d{1,2}$/', $btnId)) {
            $idx = (int) $btnId;
        }
        $cards = self::recallLastCarousel($from);
        $box = self::loadInbox();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $ctxId = trim((string) ($msg['context']['id'] ?? ''));
        if ($ctxId !== '') {
            foreach ($msgs as $m) {
                if (!is_array($m) || (string) ($m['id'] ?? '') !== $ctxId) {
                    continue;
                }
                $fromCtx = self::cardsFromStoredMessage($m);
                if ($fromCtx !== array()) {
                    $cards = $fromCtx;
                }
                break;
            }
        }
        if ($cards === array() && $from !== '') {
            for ($i = count($msgs) - 1; $i >= 0; $i--) {
                $m = $msgs[$i];
                if (!is_array($m) || (string) ($m['direction'] ?? '') !== 'out') {
                    continue;
                }
                $toD = preg_replace('/\D+/', '', (string) ($m['to'] ?? '')) ?: '';
                $frD = preg_replace('/\D+/', '', (string) ($m['from'] ?? '')) ?: '';
                $waD = preg_replace('/\D+/', '', (string) ($m['wa_id'] ?? '')) ?: '';
                if ($toD !== $from && $frD !== $from && $waD !== $from
                    && !self::sameWaPhone($toD, $from) && !self::sameWaPhone($frD, $from)) {
                    continue;
                }
                $fromMsg = self::cardsFromStoredMessage($m);
                if ($fromMsg !== array()) {
                    $cards = $fromMsg;
                    break;
                }
            }
        }
        if ($idx !== null && isset($cards[$idx]) && is_array($cards[$idx])
            && ($ctxId !== '' || count($cards) <= 10)) {
            $p = trim((string) ($cards[$idx]['payload'] ?? $cards[$idx]['id'] ?? ''));
            if ($p !== '') {
                return stripos($p, 'interest_') === 0 ? $p : ('interest_' . $p);
            }
        }
        if ($isInterestTitle || $btnId === '' || preg_match('/^\d{1,2}$/', $btnId)) {
            $uniq = array();
            foreach ($cards as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $p = trim((string) ($c['payload'] ?? $c['id'] ?? ''));
                if ($p === '') {
                    continue;
                }
                if (stripos($p, 'interest_') !== 0) {
                    $p = 'interest_' . $p;
                }
                $n = preg_replace('/(_b|_x|_u\d+|_c\d+)$/i', '', $p) ?? $p;
                $uniq[strtolower($n)] = $n;
            }
            if (count($uniq) === 1) {
                return (string) reset($uniq);
            }
        }
        return $btnId;
    }

    private static function sameWaPhone(string $a, string $b): bool
    {
        $a = preg_replace('/\D+/', '', $a) ?: '';
        $b = preg_replace('/\D+/', '', $b) ?: '';
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        $ta = strlen($a) >= 9 ? substr($a, -9) : $a;
        $tb = strlen($b) >= 9 ? substr($b, -9) : $b;
        return $ta !== '' && $ta === $tb;
    }

    /**
     * @param array<string,mixed> $m
     * @return list<array<string,string>>
     */
    private static function cardsFromStoredMessage(array $m): array
    {
        $cards = array();
        if (!empty($m['cards']) && is_array($m['cards'])) {
            foreach ($m['cards'] as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $p = trim((string) ($c['payload'] ?? $c['id'] ?? ''));
                if ($p !== '') {
                    $cards[] = array('payload' => $p, 'title' => (string) ($c['title'] ?? ''));
                }
            }
        }
        if ($cards === array() && !empty($m['buttons']) && is_array($m['buttons'])) {
            foreach ($m['buttons'] as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $p = trim((string) ($b['id'] ?? $b['payload'] ?? ''));
                if ($p !== '' && stripos($p, 'interest_') === 0) {
                    $cards[] = array('payload' => $p, 'title' => (string) ($b['title'] ?? ''));
                }
            }
        }
        return $cards;
    }

    private static function lastCarouselPath(): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/wa-last-carousel.json';
    }

    /** @param list<array<string,mixed>> $cards */
    private static function rememberLastCarousel(string $to, array $cards): void
    {
        $to = preg_replace('/\D+/', '', $to) ?: trim($to);
        if ($to === '' || $cards === array()) {
            return;
        }
        $path = self::lastCarouselPath();
        $all = array();
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $all = is_array($raw) ? $raw : array();
        }
        $all[$to] = array('at' => time(), 'cards' => array_values($cards));
        if (count($all) > 400) {
            uasort($all, static function ($a, $b) {
                return ((int) ($b['at'] ?? 0)) <=> ((int) ($a['at'] ?? 0));
            });
            $all = array_slice($all, 0, 300, true);
        }
        @file_put_contents($path, json_encode($all, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** @return list<array<string,mixed>> */
    private static function recallLastCarousel(string $from): array
    {
        $from = preg_replace('/\D+/', '', $from) ?: '';
        if ($from === '') {
            return array();
        }
        $path = self::lastCarouselPath();
        if (!is_file($path)) {
            return array();
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return array();
        }
        $hit = null;
        foreach ($raw as $k => $row) {
            if (!is_array($row)) {
                continue;
            }
            if (self::sameWaPhone((string) $k, $from)) {
                $hit = $row;
                break;
            }
        }
        $cards = is_array($hit['cards'] ?? null) ? $hit['cards'] : array();
        return is_array($cards) ? $cards : array();
    }

    private static function messageText(array $msg, string $type): string
    {
        if ($type === 'text') {
            return trim((string) ($msg['text']['body'] ?? ''));
        }
        if ($type === 'interactive') {
            $inter = is_array($msg['interactive'] ?? null) ? $msg['interactive'] : array();
            $br = is_array($inter['button_reply'] ?? null) ? $inter['button_reply'] : array();
            $cc = is_array($inter['carousel_card_reply'] ?? null) ? $inter['carousel_card_reply'] : array();
            $cr = is_array($inter['carousel_reply'] ?? null) ? $inter['carousel_reply'] : array();
            $nfm = is_array($inter['nfm_reply'] ?? null) ? $inter['nfm_reply'] : array();
            $btnId = trim((string) ($br['id'] ?? ''));
            $btnTitle = trim((string) ($br['title'] ?? ''));
            $listId = trim((string) ($inter['list_reply']['id'] ?? ''));
            $listTitle = trim((string) ($inter['list_reply']['title'] ?? ''));
            /* Carrousel Meta : button_reply, carousel_reply, carousel_card_reply, nfm JSON. */
            if ($btnId === '') {
                $btnId = trim((string) ($cc['id'] ?? ($cc['button_id'] ?? '')));
            }
            if ($btnId === '') {
                $btnId = trim((string) ($cr['id'] ?? ($cr['button_id'] ?? ($cr['payload'] ?? ''))));
            }
            if ($btnTitle === '') {
                $btnTitle = trim((string) ($cc['title'] ?? ($cr['title'] ?? '')));
            }
            $nfmRaw = trim((string) ($nfm['response_json'] ?? ($nfm['body'] ?? '')));
            if ($btnId === '' && $nfmRaw !== '') {
                $nfmDec = json_decode($nfmRaw, true);
                if (is_array($nfmDec)) {
                    $btnId = trim((string) ($nfmDec['id'] ?? ($nfmDec['button_id'] ?? ($nfmDec['payload'] ?? ''))));
                    if ($btnTitle === '') {
                        $btnTitle = trim((string) ($nfmDec['title'] ?? ''));
                    }
                }
                if ($btnId === '' && preg_match('/(interest_[a-z0-9_\-]+)/i', $nfmRaw, $nm)) {
                    $btnId = $nm[1];
                }
            }
            if ($btnId === '' || !preg_match('/interest_/i', $btnId)) {
                $blob = json_encode($inter);
                if (is_string($blob) && preg_match('/(interest_[a-z0-9_\-]+)/i', $blob, $hm)) {
                    if ($btnId === '' || preg_match('/^\d{1,2}$/', $btnId)) {
                        $btnId = $hm[1];
                    }
                }
            }
            $btnId = self::resolveInterestButtonId($msg, $btnId, $btnTitle);
            if ($btnId === '' || !preg_match('/^(cat_|interest_|dest_|svc_|pack_)/i', $btnId)) {
                $fromBtn = self::buttonIdFromContext($msg, $btnTitle !== '' ? $btnTitle : $btnId);
                if ($fromBtn !== '') {
                    $btnId = $fromBtn;
                }
            }
            $isInterestTitle = (bool) preg_match('/[çc]a\s+m[\'’"«»]?\s*int[eé]resse/ui', $btnTitle)
                || (bool) preg_match('/[çc]a\s+m[\'’"«»]?\s*int[eé]resse/ui', $btnId);
            $cardHint = self::interestCardHint($msg, $btnId);
            $labelBit = trim($btnTitle . ($cardHint !== '' ? (' ' . $cardHint) : ''));
            /* Préfixe WA_BTN pour router cat_* / interest_* sans perdre le libellé. */
            if ($btnId !== '' && preg_match('/^(cat_|interest_|dest_|svc_|pack_|\d{1,2}$)/i', $btnId)
                && ($isInterestTitle || preg_match('/^(cat_|interest_|dest_|svc_|pack_)/i', $btnId))) {
                return '[WA_BTN:' . $btnId . ']' . ($labelBit !== '' ? (' ' . $labelBit) : '');
            }
            if ($isInterestTitle && $btnId !== '') {
                return '[WA_BTN:' . $btnId . '] ' . ($labelBit !== '' ? $labelBit : $btnTitle);
            }
            if ($isInterestTitle) {
                return 'Ça m’intéresse' . ($cardHint !== '' ? (' ' . $cardHint) : '');
            }
            if ($listId !== '' && preg_match('/^(cat_|interest_|dest_|svc_|pack_)/i', $listId)) {
                return '[WA_BTN:' . $listId . ']' . ($listTitle !== '' ? (' ' . $listTitle) : '');
            }
            if ($btnId !== '') {
                return $btnId;
            }
            return $btnTitle !== '' ? $btnTitle : $listTitle;
        }
        if ($type === 'button') {
            $payload = trim((string) ($msg['button']['payload'] ?? ''));
            $title = trim((string) ($msg['button']['text'] ?? ''));
            $payload = self::resolveInterestButtonId($msg, $payload, $title);
            if ($payload === '' || !preg_match('/^(cat_|interest_|dest_|svc_|pack_)/i', $payload)) {
                $fromBtn = self::buttonIdFromContext($msg, $title !== '' ? $title : $payload);
                if ($fromBtn !== '') {
                    $payload = $fromBtn;
                }
            }
            $cardHint = self::interestCardHint($msg, $payload);
            $labelBit = trim($title . ($cardHint !== '' ? (' ' . $cardHint) : ''));
            if ($payload !== '' && preg_match('/^(cat_|interest_|dest_|svc_|pack_)/i', $payload)) {
                return '[WA_BTN:' . $payload . ']' . ($labelBit !== '' ? (' ' . $labelBit) : '');
            }
            if ($payload !== '' && preg_match('/[çc]a\s+m[\'’"«»]?\s*int[eé]resse/ui', $title)) {
                return '[WA_BTN:' . $payload . '] ' . ($labelBit !== '' ? $labelBit : $title);
            }
            return $title !== '' ? $title : $payload;
        }
        if ($type === 'image' || $type === 'audio' || $type === 'video' || $type === 'document' || $type === 'sticker') {
            $cap = '';
            if (is_array($msg[$type] ?? null)) {
                $cap = trim((string) ($msg[$type]['caption'] ?? ''));
            }
            return $cap !== '' ? ('[' . $type . '] ' . $cap) : ('[média ' . $type . ']');
        }
        if ($type === 'reaction') {
            return trim((string) ($msg['reaction']['emoji'] ?? 'réaction'));
        }
        if ($type === 'request_welcome' || $type === 'referral') {
            return 'Bonjour';
        }
        return '';
    }

    /** @param array<string,mixed> $msg */
    /**
     * Si Meta accepte puis échoue en 131047, envoyer un modèle pour que le client reçoive quelque chose.
     *
     * @param array<string,mixed> $st
     */
    private static function handleDeliveryStatus(array $st, string $phoneId = ''): void
    {
        $mid = trim((string) ($st['id'] ?? ''));
        $status = strtolower(trim((string) ($st['status'] ?? '')));
        $recipient = preg_replace('/\D+/', '', (string) ($st['recipient_id'] ?? '')) ?: '';
        $errBits = '';
        foreach (is_array($st['errors'] ?? null) ? $st['errors'] : array() as $err) {
            if (!is_array($err)) {
                continue;
            }
            $errBits .= ' ' . (string) ($err['code'] ?? '') . ' ' . (string) ($err['title'] ?? ($err['message'] ?? ''));
        }
        $errBits = trim($errBits);
        self::logKeyna('status ' . $status . ' to=' . $recipient . ' mid=' . substr($mid, 0, 36) . ($errBits !== '' ? (' ' . $errBits) : ''));

        if ($status === 'failed' && $mid !== '') {
            $box = self::loadInbox();
            $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
            $changed = false;
            foreach ($msgs as &$m) {
                if (!is_array($m) || (string) ($m['id'] ?? '') !== $mid) {
                    continue;
                }
                $m['delivery_status'] = 'failed';
                if ($errBits !== '') {
                    $m['delivery_error'] = $errBits;
                }
                $body = (string) ($m['body'] ?? '');
                if (strpos($body, '⚠ Livraison échouée') === false) {
                    $pay = (stripos($errBits, '131042') !== false || stripos($errBits, 'eligibility') !== false);
                    $m['body'] = '⚠ Livraison échouée'
                        . ($errBits !== '' ? (' (' . $errBits . ')') : '')
                        . ($pay
                            ? ' — Meta refuse d’envoyer hors pub Click-to-WhatsApp : rattachez un paiement au compte WhatsApp (Manager → Facturation), pas seulement aux pubs.'
                            : '')
                        . ' — ' . $body;
                }
                $changed = true;
                break;
            }
            unset($m);
            if ($changed) {
                $json = json_encode(array(
                    'conversations' => is_array($box['conversations'] ?? null) ? $box['conversations'] : array(),
                    'messages' => $msgs,
                ), JSON_UNESCAPED_UNICODE);
                foreach (self::inboxPaths() as $path) {
                    $dirPath = dirname($path);
                    if (!is_dir($dirPath)) {
                        @mkdir($dirPath, 0775, true);
                    }
                    @file_put_contents($path, $json, LOCK_EX);
                }
            }
        }

        if ($mid !== '' && in_array($status, array('sent', 'delivered', 'read'), true)) {
            $rank = array('sent' => 1, 'delivered' => 2, 'read' => 3);
            $box = self::loadInbox();
            $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
            $changed = false;
            foreach ($msgs as &$m) {
                if (!is_array($m) || (string) ($m['id'] ?? '') !== $mid) {
                    continue;
                }
                $prev = strtolower((string) ($m['delivery_status'] ?? ''));
                if (($rank[$status] ?? 0) >= ($rank[$prev] ?? 0)) {
                    $m['delivery_status'] = $status;
                    $changed = true;
                }
                break;
            }
            unset($m);
            if ($changed) {
                $json = json_encode(array(
                    'conversations' => is_array($box['conversations'] ?? null) ? $box['conversations'] : array(),
                    'messages' => $msgs,
                ), JSON_UNESCAPED_UNICODE);
                foreach (self::inboxPaths() as $path) {
                    @file_put_contents($path, $json, LOCK_EX);
                }
            }
        }

        if ($status === 'failed' && self::isReengageError($errBits) && $recipient !== '') {
            $s = self::loadStore();
            $token = trim((string) ($s['access_token'] ?? ''));
            $pid = trim($phoneId) !== '' ? trim($phoneId) : trim((string) ($s['phone_number_id'] ?? '1318075988064309'));
            if ($token !== '' && $pid !== '') {
                self::sendReengageTemplate($recipient, $pid, $token, '');
            }
        }
    }

    /**
     * Historique WhatsApp Business (téléphone) → inbox, sans réponse Keyna.
     * @param array<string,mixed> $value
     * @param array<string,string> $names
     */
    private static function handleHistorySync(array $value, array $names, string $phoneId, string $lineDisplay): int
    {
        $n = 0;
        $chunks = is_array($value['history'] ?? null) ? $value['history'] : array($value);
        foreach ($chunks as $chunk) {
            if (!is_array($chunk)) {
                continue;
            }
            $threads = is_array($chunk['threads'] ?? null) ? $chunk['threads'] : array();
            if ($threads === array() && isset($chunk['messages'])) {
                $threads = array($chunk);
            }
            foreach ($threads as $th) {
                if (!is_array($th)) {
                    continue;
                }
                $peer = preg_replace('/\D+/', '', (string) ($th['id'] ?? $th['wa_id'] ?? '')) ?: '';
                $msgs = is_array($th['messages'] ?? null) ? $th['messages'] : array();
                foreach ($msgs as $msg) {
                    if (!is_array($msg)) {
                        continue;
                    }
                    $n += self::storeSyncedMessage($msg, $names, $phoneId, $lineDisplay, $peer) ? 1 : 0;
                }
            }
        }
        return $n;
    }

    /**
     * Contacts du téléphone WhatsApp Business → liste de conversations.
     * @param array<string,mixed> $value
     */
    private static function handleContactSync(array $value, string $phoneId, string $lineDisplay): int
    {
        $n = 0;
        $rows = is_array($value['state_sync'] ?? null) ? $value['state_sync'] : array();
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $action = strtolower(trim((string) ($row['action'] ?? 'add')));
            if ($action === 'remove' || $action === 'delete') {
                continue;
            }
            $c = is_array($row['contact'] ?? null) ? $row['contact'] : $row;
            $wa = preg_replace('/\D+/', '', (string) ($c['phone_number'] ?? $c['wa_id'] ?? $c['id'] ?? '')) ?: '';
            if ($wa === '' || self::displayIsAgency($wa, '12063363900') || self::displayIsAgency($wa, '12063363620')) {
                continue;
            }
            $nm = trim((string) ($c['full_name'] ?? $c['first_name'] ?? $c['profile']['name'] ?? ''));
            $prev = self::loadInboxPeerPreview($wa);
            if ($prev !== '') {
                $n++;
                continue;
            }
            self::storeMessage($wa, $wa, 'Conversation WhatsApp', 'in', array($wa => $nm), array(
                'phone_number_id' => $phoneId,
                'line_display' => $lineDisplay !== '' ? $lineDisplay : '12063363900',
                'history' => 1,
                'id' => 'contact_' . $wa,
            ));
            $n++;
        }
        return $n;
    }

    private static function loadInboxPeerPreview(string $waId): string
    {
        $box = self::loadInbox();
        foreach ((array) ($box['conversations'] ?? array()) as $c) {
            if (is_array($c) && (string) ($c['wa_id'] ?? '') === $waId) {
                return trim((string) ($c['last_body'] ?? ''));
            }
        }
        return '';
    }

    /**
     * @param array<string,mixed> $msg
     * @param array<string,string> $names
     */
    private static function storeSyncedMessage(array $msg, array $names, string $phoneId, string $lineDisplay, string $peerHint = ''): bool
    {
        $from = preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')) ?: '';
        $to = preg_replace('/\D+/', '', (string) ($msg['to'] ?? '')) ?: '';
        $mid = trim((string) ($msg['id'] ?? ''));
        $type = strtolower(trim((string) ($msg['type'] ?? 'text')));
        $text = self::messageText($msg, $type);
        if ($text === '') {
            $text = ($type !== '' && $type !== 'text') ? ('[' . $type . ']') : '';
        }
        if ($text === '') {
            $text = '…';
        }
        $biz = preg_replace('/\D+/', '', $lineDisplay) ?: '';
        $fromBiz = $from !== '' && (
            $from === $biz
            || $from === '12063363900'
            || $from === '12063363620'
            || substr($from, -10) === '2063363900'
            || substr($from, -10) === '2063363620'
        );
        $peer = $fromBiz ? ($to !== '' ? $to : $peerHint) : ($from !== '' ? $from : $peerHint);
        if ($peer === '') {
            return false;
        }
        $dir = $fromBiz ? 'out' : 'in';
        $ts = (int) ($msg['timestamp'] ?? 0);
        $meta = array(
            'phone_number_id' => $phoneId,
            'line_display' => $lineDisplay !== '' ? $lineDisplay : self::lineLabel($phoneId),
            'id' => $mid,
            'history' => 1,
        );
        if ($ts > 0) {
            $meta['created_at'] = date('c', $ts);
        }
        $who = $dir === 'out' ? self::lineLabel($phoneId) : $peer;
        if ($mid !== '') {
            self::markHandled($mid);
        }
        self::storeMessage($peer, $who, $text, $dir, $names, $meta);
        return true;
    }

    /** Derniers messages par conversation, pour que les vieux fils restent visibles. */
    private static function inboxMessagesForAdmin(array $msgs): array
    {
        $by = array();
        foreach ($msgs as $m) {
            if (!is_array($m)) {
                continue;
            }
            $peer = (string) ($m['direction'] ?? '') === 'in'
                ? preg_replace('/\D+/', '', (string) ($m['from'] ?? ''))
                : preg_replace('/\D+/', '', (string) ($m['to'] ?? ''));
            if ($peer === '') {
                continue;
            }
            if (!isset($by[$peer])) {
                $by[$peer] = array();
            }
            $by[$peer][] = $m;
        }
        $out = array();
        foreach ($by as $list) {
            if (count($list) > 80) {
                $list = array_slice($list, -80);
            }
            foreach ($list as $m) {
                $out[] = $m;
            }
        }
        usort($out, static function ($a, $b) {
            return strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
        });
        return $out;
    }

    /** Demande à Meta l’historique / les contacts du WhatsApp Business (téléphone). */
    private static function requestMobileHistorySync(array $s): void
    {
        $token = trim((string) ($s['access_token'] ?? ''));
        $phoneId = self::pageCloudId($s);
        if ($token === '' || $phoneId === '') {
            return;
        }
        $stamp = dirname(__DIR__) . '/generated/whatsapp-page-history-sync.txt';
        if (is_file($stamp) && (time() - (int) @filemtime($stamp)) < 21600) {
            return;
        }
        $dir = dirname($stamp);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($stamp, date('c'));
        foreach (array('history', 'smb_app_state_sync') as $type) {
            try {
                self::graphPost('/' . rawurlencode($phoneId) . '/smb_app_data', array(
                    'messaging_product' => 'whatsapp',
                    'sync_type' => $type,
                ), $token);
            } catch (Throwable $e) {
                self::logKeyna('mobile_sync_' . $type . ' ' . $e->getMessage());
            }
        }
        try {
            $waba = '926936137009855';
            self::httpForm(
                'https://graph.facebook.com/' . self::GRAPH_VER . '/' . rawurlencode($waba) . '/subscribed_fields',
                http_build_query(array(
                    'fields' => 'messages,message_echoes,smb_message_echoes,history,smb_app_state_sync,calls',
                    'access_token' => $token,
                ))
            );
        } catch (Throwable $e) {
        }
    }

    private static function handleEcho(array $msg, string $phoneId, string $lineDisplay): void
    {
        $to = preg_replace('/\D+/', '', (string) ($msg['to'] ?? '')) ?: '';
        if ($to === '') {
            $to = preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')) ?: '';
        }
        $mid = trim((string) ($msg['id'] ?? ''));
        $from = preg_replace('/\D+/', '', (string) ($msg['from'] ?? '')) ?: '';
        $fromBiz = $from !== '' && (
            $from === '12063363900'
            || $from === '12063363620'
            || substr($from, -10) === '2063363900'
            || substr($from, -10) === '2063363620'
            || $from === preg_replace('/\D+/', '', $lineDisplay)
        );
        /* Coexistence téléphone : un inbound client peut arriver en smb_message_echoes. */
        if (!$fromBiz && $from !== '') {
            if ($to === '') {
                $msg['from'] = $from;
            }
            self::handleOneMessage($msg, array(), null, $phoneId, $lineDisplay);
            return;
        }
        if ($to === '' || ($mid !== '' && self::alreadyHandled($mid))) {
            return;
        }
        $type = strtolower(trim((string) ($msg['type'] ?? 'text')));
        $text = self::messageText($msg, $type);
        if ($text === '') {
            return;
        }
        if ($phoneId === '991454144062564' || $phoneId === self::pageCloudId(self::loadStore())) {
            $lineDisplay = '12063363900';
            $phoneId = self::pageCloudId(self::loadStore());
        }
        $box = self::loadInbox();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $recent = array_slice($msgs, -12);
        foreach ($recent as $m) {
            if (!is_array($m)) {
                continue;
            }
            if ((string) ($m['direction'] ?? '') === 'out'
                && (string) ($m['to'] ?? '') === $to
                && (string) ($m['body'] ?? '') === $text
            ) {
                if ($mid !== '') {
                    self::markHandled($mid);
                }
                return;
            }
        }
        if ($mid !== '') {
            self::markHandled($mid);
        }
        $echoMeta = array(
            'phone_number_id' => $phoneId,
            'line_display' => $lineDisplay !== '' ? $lineDisplay : self::lineLabel($phoneId),
            'id' => $mid,
        );
        $ts = (int) ($msg['timestamp'] ?? 0);
        if ($ts > 0) {
            $echoMeta['created_at'] = date('c', $ts);
        }
        self::storeMessage($to, self::lineLabel($phoneId), $text, 'out', array(), $echoMeta);
    }

    private static function touchHook(int $handled): void
    {
        $path = dirname(__DIR__) . '/generated/whatsapp-meta-last-hook.txt';
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($path, date('c') . ' handled=' . $handled);
    }

    private static function rememberLine(string $phoneId, string $display = ''): void
    {
        $phoneId = trim($phoneId);
        if ($phoneId === '') {
            return;
        }
        $s = self::loadStore();
        $phones = is_array($s['phones'] ?? null) ? $s['phones'] : array();
        foreach ($phones as $p) {
            if (is_array($p) && trim((string) ($p['id'] ?? '')) === $phoneId) {
                return;
            }
        }
        $phones[] = array(
            'id' => $phoneId,
            'display' => $display,
            'verified_name' => '',
            'waba_id' => (string) ($s['waba_id'] ?? ''),
            'kind' => self::phoneKind($display, ''),
            'keyna' => true,
        );
        $s['phones'] = $phones;
        $s['keyna'] = true;
        if (trim((string) ($s['phone_number_id'] ?? '')) === '') {
            $s['phone_number_id'] = $phoneId;
            $s['display_phone'] = $display;
        }
        self::saveStore($s);
    }

    private static function lineLabel(string $phoneId): string
    {
        $phoneId = trim($phoneId);
        if ($phoneId === '') {
            return '';
        }
        foreach (self::publicPhones(self::loadStore()) as $p) {
            if ((string) ($p['id'] ?? '') === $phoneId) {
                $d = trim((string) ($p['display'] ?? ''));
                return $d !== '' ? $d : $phoneId;
            }
        }
        return $phoneId;
    }

    /** @param array<string,mixed> $s */
    private static function registerAppWebhook(array $s): bool
    {
        $appId = trim((string) ($s['app_id'] ?? ''));
        $secret = trim((string) ($s['app_secret'] ?? ''));
        if ($appId === '' || $secret === '') {
            return false;
        }
        $verify = self::ensureVerifyToken($s);
        if ($verify === '') {
            return false;
        }
        $appToken = $appId . '|' . $secret;
        $body = http_build_query(array(
            'object' => 'whatsapp_business_account',
            'callback_url' => self::webhookUrl(),
            'verify_token' => $verify,
            'fields' => 'messages,calls,message_echoes,smb_message_echoes,history,smb_app_state_sync',
            'access_token' => $appToken,
        ));
        try {
            $url = 'https://graph.facebook.com/' . self::GRAPH_VER . '/' . rawurlencode($appId) . '/subscriptions';
            $json = self::httpForm($url, $body);
            return !empty($json['success']);
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function alreadyHandled(string $id): bool
    {
        if ($id === '') {
            return false;
        }
        $dir = dirname(__DIR__) . '/generated/whatsapp-meta-seen';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return is_file($dir . '/' . preg_replace('/[^A-Za-z0-9_\-]/', '', $id) . '.ok');
    }

    private static function markHandled(string $id): void
    {
        if ($id === '') {
            return;
        }
        $dir = dirname(__DIR__) . '/generated/whatsapp-meta-seen';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/' . preg_replace('/[^A-Za-z0-9_\-]/', '', $id) . '.ok', '1');
    }

    private static function alreadyReplied(string $id): bool
    {
        if ($id === '') {
            return false;
        }
        $dir = dirname(__DIR__) . '/generated/whatsapp-meta-seen';
        return is_file($dir . '/' . preg_replace('/[^A-Za-z0-9_\-]/', '', $id) . '.replied');
    }

    private static function markReplied(string $id): void
    {
        if ($id === '') {
            return;
        }
        $dir = dirname(__DIR__) . '/generated/whatsapp-meta-seen';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/' . preg_replace('/[^A-Za-z0-9_\-]/', '', $id) . '.replied', '1');
    }

    /**
     * Vrai seulement si ce message est encore le dernier reçu de ce numéro.
     * Une réponse lente (vocal, dossier) ne doit pas partir après une question plus récente.
     */
    private static function answeringLatestInbound(string $phone, string $messageId, string $text): bool
    {
        $phone = preg_replace('/\D+/', '', $phone) ?: '';
        if ($phone === '') {
            return true;
        }
        $box = self::loadInbox();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $latest = null;
        $latestAt = '';
        $bestIdx = -1;
        foreach ($msgs as $idx => $m) {
            if (!is_array($m) || (string) ($m['direction'] ?? '') !== 'in') {
                continue;
            }
            if (!empty($m['history'])) {
                continue;
            }
            $peer = preg_replace('/\D+/', '', (string) ($m['from'] ?? '')) ?: '';
            if ($peer !== $phone) {
                continue;
            }
            $at = (string) ($m['created_at'] ?? '');
            if ($latest === null || strcmp($at, $latestAt) > 0 || (strcmp($at, $latestAt) === 0 && $idx > $bestIdx)) {
                $latest = $m;
                $latestAt = $at;
                $bestIdx = $idx;
            }
        }
        if ($latest === null) {
            return true;
        }
        $latestId = trim((string) ($latest['id'] ?? ''));
        $messageId = trim($messageId);
        if ($messageId !== '' && $messageId !== 'catchup') {
            return $latestId === '' || $latestId === $messageId;
        }
        $latestBody = trim((string) ($latest['body'] ?? ''));
        $mine = trim($text);
        if ($latestBody === '' || $mine === '') {
            return true;
        }
        return $latestBody === $mine;
    }

    private static function replyLock(string $waId): bool
    {
        $waId = preg_replace('/\D+/', '', $waId) ?: '';
        if ($waId === '') {
            return false;
        }
        $dir = dirname(__DIR__) . '/generated/whatsapp-meta-reply-lock';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $path = $dir . '/' . $waId . '.lock';
        /* 20 s max — un ancien verrou de 3 min laissait Keyna muette. */
        if (is_file($path) && (time() - (int) @filemtime($path)) < 20) {
            return false;
        }
        @file_put_contents($path, date('c'));
        return true;
    }

    private static function releaseReplyLock(string $waId): void
    {
        $waId = preg_replace('/\D+/', '', $waId) ?: '';
        if ($waId === '') {
            return;
        }
        $path = dirname(__DIR__) . '/generated/whatsapp-meta-reply-lock/' . $waId . '.lock';
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private static function logKeyna(string $line): void
    {
        $path = dirname(__DIR__) . '/generated/whatsapp-meta-keyna.log';
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($path, date('c') . ' ' . $line . "\n", FILE_APPEND);
    }

    /**
     * Si le numéro WhatsApp affiché sur la page Facebook est déjà un numéro Cloud API,
     * Keyna répond depuis celui-là.
     *
     * @return array{matched:bool,display:string,id:string}
     */
    public static function preferPageNumber(string $display): array
    {
        $want = preg_replace('/\D+/', '', $display) ?: '';
        $empty = array('matched' => false, 'display' => '', 'id' => '');
        if (strlen($want) < 8) {
            return $empty;
        }
        $s = self::loadStore();
        $id = self::phoneIdForDigits($s, $want);
        $token = trim((string) ($s['access_token'] ?? ''));
        if ($id === '' && $token !== '') {
            $wabas = array();
            $primary = trim((string) ($s['waba_id'] ?? ''));
            if ($primary !== '') {
                $wabas[$primary] = true;
            }
            foreach (self::publicPhones($s) as $p) {
                $wid = trim((string) ($p['waba_id'] ?? ''));
                if ($wid !== '') {
                    $wabas[$wid] = true;
                }
            }
            foreach (array_keys($wabas) as $wid) {
                self::subscribeApp((string) $wid, $token);
                foreach (self::phonesUnder((string) $wid, $token) as $pid => $label) {
                    if (self::displayIsAgency((string) $label, $want)) {
                        self::rememberLine((string) $pid, (string) $label);
                        $id = (string) $pid;
                        break 2;
                    }
                }
            }
        }
        if ($id === '' || !self::isPageCloudId($id)) {
            return $empty;
        }
        $shown = self::lineLabel($id);
        if ($shown === '' || $shown === $id) {
            $shown = $display;
        }
        self::rememberPageCloudId($s, $want, $id, $shown);
        return array('matched' => true, 'display' => $shown, 'id' => $id);
    }

    /** @param array<string,mixed> $s */
    private static function publicPhones(array $s): array
    {
        $rows = is_array($s['phones'] ?? null) ? $s['phones'] : array();
        $out = array();
        $seen = array();
        foreach ($rows as $p) {
            if (!is_array($p)) {
                continue;
            }
            $id = trim((string) ($p['id'] ?? ''));
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $display = (string) ($p['display'] ?? '');
            if ($id === '1318075988064309') {
                $display = '12063363620';
            }
            $dRow = preg_replace('/\D+/', '', $display) ?: '';
            if ($dRow === '12063363900' || $id === '991454144062564' || $id === self::pageCloudId($s)) {
                $display = '12063363900';
            }
            $out[] = array(
                'id' => $id,
                'display' => $display,
                'verified_name' => (string) ($p['verified_name'] ?? ''),
                'waba_id' => (string) ($p['waba_id'] ?? ''),
                'kind' => ($display === '12063363900') ? 'live' : (((string) ($p['kind'] ?? 'live') === 'test') ? 'test' : 'live'),
                'keyna' => true,
            );
        }
        $extra = array(
            array('id' => (string) ($s['phone_live_id'] ?? ''), 'display' => (string) ($s['phone_live_display'] ?? ''), 'kind' => 'live'),
            array('id' => (string) ($s['phone_test_id'] ?? ''), 'display' => (string) ($s['phone_test_display'] ?? ''), 'kind' => 'test'),
            array('id' => (string) ($s['phone_number_id'] ?? ''), 'display' => (string) ($s['display_phone'] ?? ''), 'kind' => 'live'),
        );
        foreach ($extra as $p) {
            $id = trim($p['id']);
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $display = (string) $p['display'];
            if ($id === '1318075988064309') {
                $display = '12063363620';
            }
            $dRow = preg_replace('/\D+/', '', $display) ?: '';
            if ($dRow === '12063363900' || $id === '991454144062564' || $id === self::pageCloudId($s)) {
                $display = '12063363900';
            }
            $out[] = array(
                'id' => $id,
                'display' => $display,
                'verified_name' => '',
                'waba_id' => (string) ($s['waba_id'] ?? ''),
                'kind' => ($display === '12063363900') ? 'live' : $p['kind'],
                'keyna' => true,
            );
        }
        $savedIds = is_array($s['phone_ids_by_display'] ?? null) ? $s['phone_ids_by_display'] : array();
        $pageDigits = self::facebookPageDigits();
        $pageId = preg_replace('/\D+/', '', (string) ($savedIds[$pageDigits] ?? '')) ?: '';
        if ($pageId === '1318075988064309' || $pageId === '' || strlen($pageId) < 14 || !self::isPageCloudId($pageId)) {
            $pageId = self::pageCloudId($s);
        }
        $seenPage = false;
        foreach ($out as $p) {
            $d = preg_replace('/\D+/', '', (string) ($p['display'] ?? '')) ?: '';
            $pid = preg_replace('/\D+/', '', (string) ($p['id'] ?? '')) ?: '';
            if ($pid === '1318075988064309' || $d === '12063363620') {
                continue;
            }
            if ($d === $pageDigits || ($pageId !== '' && $pageId !== '1318075988064309' && $pid === $pageId)) {
                $seenPage = true;
                break;
            }
        }
        if (!$seenPage && $pageDigits !== '' && $pageDigits !== '12063363620') {
            $out[] = array(
                'id' => (strlen($pageId) >= 14 && $pageId !== '1318075988064309') ? $pageId : $pageDigits,
                'display' => $pageDigits,
                'verified_name' => (strlen($pageId) >= 14 && $pageId !== $pageDigits) ? 'Page Facebook' : 'WhatsApp mobile',
                'waba_id' => (string) ($s['waba_id'] ?? ''),
                'kind' => 'live',
                'keyna' => true,
                'page' => true,
            );
        }
        $out = self::withoutDisconnected($out, $s);
        $out = self::sortAgencyPhones($out);
        $tagged = array();
        foreach ($out as $p) {
            $system = self::isSystemPhone($p);
            $p['system'] = $system;
            $p['can_disconnect'] = !$system;
            $tagged[] = $p;
        }
        return $tagged;
    }

    /** Le numéro système +1 206-336-3620 reste toujours en tête de liste. */
    private static function isSystemPhone(array $p): bool
    {
        $id = preg_replace('/\D+/', '', (string) ($p['id'] ?? '')) ?: '';
        $display = preg_replace('/\D+/', '', (string) ($p['display'] ?? '')) ?: '';
        /* Système + numéro WhatsApp de la page Facebook : pas de bouton Déconnecter. */
        return $id === '1318075988064309' || $display === '12063363620'
            || $display === '12063363900' || $id === '12063363900' || $id === '991454144062564';
    }

    /** Numéro WhatsApp affiché sur la page Facebook (défaut +1 206-336-3900). */
    private static function facebookPageDigits(): string
    {
        $digits = '12063363900';
        $path = dirname(__DIR__) . '/generated/meta-page.json';
        if (!is_file($path)) {
            return $digits;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return $digits;
        }
        $n = preg_replace('/\D+/', '', (string) ($raw['whatsapp_number'] ?? '')) ?: '';
        if ($n !== '' && $n !== '12063363620') {
            return $n;
        }
        return $digits;
    }

    /** @param list<array<string,mixed>> $phones @param array<string,mixed> $store */
    private static function withoutDisconnected(array $phones, array $store): array
    {
        $hidden = is_array($store['phones_disconnected'] ?? null) ? $store['phones_disconnected'] : array();
        if (!$hidden) {
            return $phones;
        }
        $skip = array();
        foreach ($hidden as $id) {
            $id = preg_replace('/\D+/', '', (string) $id) ?: '';
            if ($id !== '' && $id !== '1318075988064309' && $id !== '12063363900') {
                $skip[$id] = true;
            }
        }
        $out = array();
        foreach ($phones as $p) {
            if (!is_array($p)) {
                continue;
            }
            $id = preg_replace('/\D+/', '', (string) ($p['id'] ?? '')) ?: '';
            if ($id !== '' && isset($skip[$id]) && !self::isSystemPhone($p)) {
                continue;
            }
            $out[] = $p;
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $phones
     * @return list<array<string,mixed>>
     */
    private static function sortAgencyPhones(array $phones): array
    {
        $rank = static function (array $p): int {
            $id = preg_replace('/\D+/', '', (string) ($p['id'] ?? '')) ?: '';
            $display = preg_replace('/\D+/', '', (string) ($p['display'] ?? '')) ?: '';
            /* 1) 3620  2) page Facebook 3900  3) numéro ajouté dans Intégration / WhatsApp */
            if ($id === '1318075988064309' || $display === '12063363620') {
                return 0;
            }
            if ($display === '12063363900' || $id === '12063363900') {
                return 1;
            }
            if (($p['kind'] ?? '') === 'test') {
                return 8;
            }
            return 3;
        };
        usort($phones, static function ($a, $b) use ($rank) {
            $ra = is_array($a) ? $rank($a) : 9;
            $rb = is_array($b) ? $rank($b) : 9;
            if ($ra === $rb) {
                return 0;
            }
            return $ra < $rb ? -1 : 1;
        });
        return $phones;
    }

    /** @param array<string,mixed> $store */
    private static function rawPhoneIdForDigits(array $store, string $digits): string
    {
        $digits = preg_replace('/\D+/', '', $digits) ?: '';
        if ($digits === '') {
            return '';
        }
        $saved = is_array($store['phone_ids_by_display'] ?? null) ? $store['phone_ids_by_display'] : array();
        $known = preg_replace('/\D+/', '', (string) ($saved[$digits] ?? '')) ?: '';
        if ($digits === '12063363900' && ($known === '1318075988064309' || self::isAccountId($known))) {
            $known = '';
        }
        if (strlen($known) >= 14 && $known !== $digits) {
            return $known;
        }
        $rows = is_array($store['phones'] ?? null) ? $store['phones'] : array();
        foreach ($rows as $p) {
            if (!is_array($p)) {
                continue;
            }
            $d = preg_replace('/\D+/', '', (string) ($p['display'] ?? '')) ?: '';
            if ($d === $digits) {
                $found = preg_replace('/\D+/', '', (string) ($p['id'] ?? '')) ?: '';
                if ($digits === '12063363900' && $found === '1318075988064309') {
                    continue;
                }
                if (strlen($found) >= 14 && $found !== $digits) {
                    return $found;
                }
            }
        }
        return '';
    }

    /**
     * Retire un numéro ajouté (pas le +1 206-336-3620).
     *
     * @return array<string,mixed>
     */
    public static function disconnectPhone(string $phoneId, $cfg = null): array
    {
        $phoneId = preg_replace('/\D+/', '', trim($phoneId)) ?: '';
        $s = self::loadStore();
        /* Accepte aussi l’affichage +243 860 521 395. */
        if ($phoneId === '243860521395') {
            $phoneId = '1490334064153583';
        }
        if ($phoneId === '' || $phoneId === '1318075988064309' || $phoneId === '12063363620' || $phoneId === '12063363900') {
            return array(
                'success' => false,
                'message' => '12063363620 et 12063363900 restent activés. Keyna répond sur ces deux numéros.',
                'phones' => self::publicPhones($s),
            );
        }
        foreach (self::publicPhones($s) as $p) {
            if ((string) ($p['id'] ?? '') === $phoneId && self::isSystemPhone($p)) {
                return array(
                    'success' => false,
                    'message' => '12063363620 et 12063363900 restent activés. Keyna répond sur ces deux numéros.',
                    'phones' => self::publicPhones($s),
                );
            }
        }
        $hidden = is_array($s['phones_disconnected'] ?? null) ? $s['phones_disconnected'] : array();
        $hidden[] = $phoneId;
        if ($phoneId === '1490334064153583') {
            $hidden[] = '243860521395';
        }
        $s['phones_disconnected'] = array_values(array_unique($hidden));
        $rows = is_array($s['phones'] ?? null) ? $s['phones'] : array();
        $kept = array();
        foreach ($rows as $p) {
            if (!is_array($p)) {
                continue;
            }
            $pid = preg_replace('/\D+/', '', (string) ($p['id'] ?? '')) ?: '';
            $disp = preg_replace('/\D+/', '', (string) ($p['display'] ?? '')) ?: '';
            if ($pid === $phoneId || $disp === '243860521395') {
                continue;
            }
            $kept[] = $p;
        }
        $s['phones'] = self::sortAgencyPhones($kept);
        $s['phone_number_id'] = '1318075988064309';
        $s['display_phone'] = '12063363620';
        $s['phone_live_id'] = '1318075988064309';
        $s['phone_live_display'] = '12063363620';
        $s['keyna'] = true;
        self::saveStore($s);
        $list = self::publicPhones(self::loadStore());
        return array(
            'success' => true,
            'message' => 'Numéro déconnecté.',
            'phones' => $list,
            'phones_count' => count($list),
        );
    }

    /** @param array<string,mixed> $s @return array<string,mixed> */
    private static function syncPhones(array $s): array
    {
        $token = trim((string) ($s['access_token'] ?? ''));
        if ($token === '') {
            return $s;
        }
        $pack = self::collectPhones($token, $s);
        $prevPhones = is_array($s['phones'] ?? null) ? $s['phones'] : array();
        $s['phones'] = !empty($pack['phones']) ? $pack['phones'] : $prevPhones;
        $s['phones_error'] = $pack['error'];
        if (!empty($pack['page_id'])) {
            $s['page_id'] = $pack['page_id'];
        }
        if (!empty($pack['page_name'])) {
            $s['page_name'] = $pack['page_name'];
        }
        if ($pack['phones']) {
            $pack['phones'] = self::sortAgencyPhones($pack['phones']);
            $s['phones'] = $pack['phones'];
            $s['phone_number_id'] = '1318075988064309';
            $s['display_phone'] = '12063363620';
            $s['phone_live_id'] = '1318075988064309';
            $s['phone_live_display'] = '12063363620';
            foreach ($pack['phones'] as $p) {
                if (is_array($p) && !empty($p['waba_id']) && self::isSystemPhone($p)) {
                    $s['waba_id'] = (string) $p['waba_id'];
                    break;
                }
            }
            if (trim((string) ($s['connected_at'] ?? '')) === '') {
                $s['connected_at'] = date('c');
            }
        }
        return $s;
    }

    /**
     * @param array<string,mixed> $store
     * @return array{phones:list<array<string,mixed>>,error:string,page_id:string,page_name:string}
     */
    private static function collectPhones(string $token, array $store): array
    {
        $byId = array();
        $seenWaba = array();
        $errors = array();
        $pull = function (string $wabaId) use (&$byId, &$seenWaba, &$errors, $token): void {
            $wabaId = trim($wabaId);
            if ($wabaId === '' || isset($seenWaba[$wabaId])) {
                return;
            }
            $seenWaba[$wabaId] = true;
            try {
                $phones = self::graphGet('/' . $wabaId . '/phone_numbers', array(
                    'fields' => 'id,display_phone_number,verified_name,code_verification_status',
                ), $token);
            } catch (Throwable $e) {
                try {
                    $one = self::graphGet('/' . $wabaId, array(
                        'fields' => 'id,display_phone_number,verified_name',
                    ), $token);
                    $display = trim((string) ($one['display_phone_number'] ?? ''));
                    if ($display !== '') {
                        $id = trim((string) ($one['id'] ?? $wabaId));
                        $name = trim((string) ($one['verified_name'] ?? ''));
                        $byId[$id] = array(
                            'id' => $id,
                            'display' => $display,
                            'verified_name' => $name,
                            'waba_id' => '',
                            'kind' => self::phoneKind($display, $name),
                            'keyna' => true,
                        );
                        return;
                    }
                } catch (Throwable $e2) {
                }
                $errors[] = $e->getMessage();
                return;
            }
            $plist = is_array($phones['data'] ?? null) ? $phones['data'] : array();
            foreach ($plist as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $id = trim((string) ($p['id'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $display = trim((string) ($p['display_phone_number'] ?? ''));
                $name = trim((string) ($p['verified_name'] ?? ''));
                $byId[$id] = array(
                    'id' => $id,
                    'display' => $display,
                    'verified_name' => $name,
                    'waba_id' => $wabaId,
                    'kind' => self::phoneKind($display, $name),
                    'keyna' => true,
                );
            }
            self::subscribeApp($wabaId, $token);
        };

        try {
            $biz = self::graphGet('/me/businesses', array('fields' => 'id,name'), $token);
            $bizList = is_array($biz['data'] ?? null) ? $biz['data'] : array();
            foreach ($bizList as $b) {
                $bid = (string) ($b['id'] ?? '');
                if ($bid === '') {
                    continue;
                }
                foreach (array('owned_whatsapp_business_accounts', 'client_whatsapp_business_accounts') as $edge) {
                    try {
                        $wabas = self::graphGet('/' . $bid . '/' . $edge, array('fields' => 'id,name'), $token);
                    } catch (Throwable $e) {
                        $errors[] = $e->getMessage();
                        continue;
                    }
                    $rows = is_array($wabas['data'] ?? null) ? $wabas['data'] : array();
                    foreach ($rows as $w) {
                        $pull((string) ($w['id'] ?? ''));
                    }
                }
            }
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }

        $appId = trim((string) ($store['app_id'] ?? ''));
        $secret = trim((string) ($store['app_secret'] ?? ''));
        $appToken = ($appId !== '' && $secret !== '') ? ($appId . '|' . $secret) : $token;
        try {
            $debug = self::graphGet('/debug_token', array('input_token' => $token), $appToken);
            $data = is_array($debug['data'] ?? null) ? $debug['data'] : array();
            $scopes = is_array($data['granular_scopes'] ?? null) ? $data['granular_scopes'] : array();
            foreach ($scopes as $scope) {
                if (!is_array($scope)) {
                    continue;
                }
                $name = (string) ($scope['scope'] ?? '');
                if ($name !== '' && $name !== 'whatsapp_business_management' && $name !== 'whatsapp_business_messaging') {
                    continue;
                }
                $ids = is_array($scope['target_ids'] ?? null) ? $scope['target_ids'] : array();
                foreach ($ids as $wid) {
                    $pull((string) $wid);
                }
            }
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }

        if (trim((string) ($store['waba_id'] ?? '')) !== '') {
            $pull((string) $store['waba_id']);
        }
        /* Compte de l’app (3620) + ancien WABA : le System User a l’accès total sur le 3900. */
        $pull('2164171851170019');
        $pull('1787036393427948');
        /* WABA du numéro de la page +1 206-336-3900 (Gestionnaire WhatsApp). */
        $pull('926936137009855');

        $phones = self::sortAgencyPhones(array_values($byId));

        $pageId = '';
        $pageName = '';
        try {
            $pages = self::graphGet('/me/accounts', array('fields' => 'id,name'), $token);
            $plist = is_array($pages['data'] ?? null) ? $pages['data'] : array();
            if ($plist) {
                $pageId = (string) ($plist[0]['id'] ?? '');
                $pageName = (string) ($plist[0]['name'] ?? '');
            }
        } catch (Throwable $e) {
        }

        $err = '';
        if (!$phones && $errors) {
            $err = (string) $errors[0];
        }
        return array(
            'phones' => $phones,
            'error' => $err,
            'page_id' => $pageId,
            'page_name' => $pageName,
        );
    }

    private static function onlyDigits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    private static function displayIsAgency(string $display, string $digits): bool
    {
        $d = self::onlyDigits($display);
        $want = self::onlyDigits($digits);
        if ($d === '' || $want === '') {
            return false;
        }
        if ($d === $want) {
            return true;
        }
        $tail = strlen($want);
        if ($tail > 0 && strlen($d) >= $tail && substr($d, -$tail) === $want) {
            return true;
        }
        $tail2 = strlen($d);
        return $tail2 > 6 && strlen($want) >= $tail2 && substr($want, -$tail2) === $d;
    }

    /** @param array<string,mixed> $store */
    private static function phoneIdForDisplay(array $store, string $display): string
    {
        $display = trim($display);
        if ($display === '') {
            return '';
        }
        foreach (self::publicPhones($store) as $p) {
            if (self::displayIsAgency((string) ($p['display'] ?? ''), self::onlyDigits($display))) {
                return trim((string) ($p['id'] ?? ''));
            }
        }
        return '';
    }

    /** @param array<string,mixed> $store */
    private static function phoneIdForDigits(array $store, string $digits): string
    {
        $digits = self::onlyDigits($digits);
        $pageLine = ($digits === '12063363900');
        $accept = static function (string $id) use ($digits, $pageLine): bool {
            $id = preg_replace('/\D+/', '', $id) ?: '';
            if (strlen($id) < 14 || $id === $digits || self::isAccountId($id)) {
                return false;
            }
            if ($pageLine && $id === '1318075988064309') {
                return false;
            }
            return true;
        };
        foreach (self::publicPhones($store) as $p) {
            if (!self::displayIsAgency((string) ($p['display'] ?? ''), $digits)) {
                continue;
            }
            $id = trim((string) ($p['id'] ?? ''));
            if ($accept($id)) {
                return $id;
            }
        }
        $token = trim((string) ($store['access_token'] ?? ''));
        if ($token === '') {
            return '';
        }
        if ($pageLine) {
            @set_time_limit(90);
        }
        $wabas = array();
        $primary = trim((string) ($store['waba_id'] ?? ''));
        if ($primary !== '') {
            $wabas[$primary] = true;
        }
        $wabas['2164171851170019'] = true;
        $wabas['1787036393427948'] = true;
        $wabas['926936137009855'] = true;
        foreach (array_keys($wabas) as $wid) {
            foreach (self::phonesUnder((string) $wid, $token) as $childId => $display) {
                if (!self::displayIsAgency((string) $display, $digits) || !$accept((string) $childId)) {
                    continue;
                }
                self::subscribeApp((string) $wid, $token);
                self::rememberPageCloudId($store, $digits, (string) $childId, (string) $display);
                return (string) $childId;
            }
        }
        if ($pageLine) {
            try {
                $pack = self::collectPhones($token, $store);
                foreach ($pack['phones'] as $p) {
                    if (!is_array($p)) {
                        continue;
                    }
                    if (!self::displayIsAgency((string) ($p['display'] ?? ''), $digits)) {
                        continue;
                    }
                    $id = trim((string) ($p['id'] ?? ''));
                    if (!$accept($id)) {
                        continue;
                    }
                    $own = trim((string) ($p['waba_id'] ?? ''));
                    if ($own !== '') {
                        self::subscribeApp($own, $token);
                    }
                    self::rememberPageCloudId($store, $digits, $id, (string) ($p['display'] ?? $digits));
                    return $id;
                }
            } catch (Throwable $eCollect) {
            }
        }
        return '';
    }

    /** @param array<string,mixed> $store */
    private static function rememberPageCloudId(array $store, string $digits, string $phoneId, string $display): void
    {
        $phoneId = preg_replace('/\D+/', '', $phoneId) ?: '';
        $digits = self::onlyDigits($digits);
        if ($phoneId === '' || $digits === '') {
            return;
        }
        self::rememberLine($phoneId, $display !== '' ? $display : $digits);
        $s = self::loadStore();
        $map = is_array($s['phone_ids_by_display'] ?? null) ? $s['phone_ids_by_display'] : array();
        if ((string) ($map[$digits] ?? '') === $phoneId) {
            return;
        }
        $map[$digits] = $phoneId;
        $s['phone_ids_by_display'] = $map;
        $s['keyna'] = true;
        self::saveStore($s);
    }

    private static function phoneKind(string $display, string $name): string
    {
        $digits = preg_replace('/\D+/', '', $display) ?? '';
        if (strpos($digits, '1555') === 0 || stripos($name, 'test') !== false) {
            return 'test';
        }
        return 'live';
    }

    /** Appels entrants sur le numéro de la page. Keyna décroche après 7 s si personne n’a répondu. */
    private static function pageCallsPath(): string
    {
        return dirname(__DIR__) . '/generated/whatsapp-page-calls.json';
    }

    /** @return array<string,array<string,mixed>> */
    private static function loadPageCalls(): array
    {
        $path = self::pageCallsPath();
        $raw = is_file($path) ? json_decode((string) @file_get_contents($path), true) : array();
        return is_array($raw) ? $raw : array();
    }

    /** @param array<string,array<string,mixed>> $rows */
    private static function savePageCalls(array $rows): void
    {
        $path = self::pageCallsPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $now = time();
        foreach ($rows as $id => $row) {
            if (!is_array($row)) {
                unset($rows[$id]);
                continue;
            }
            $at = (int) ($row['started_at'] ?? 0);
            $st = (string) ($row['status'] ?? '');
            if ($at > 0 && $now - $at > 3600) {
                unset($rows[$id]);
            } elseif ($st === 'ringing' && $at > 0 && $now - $at > 90) {
                $rows[$id]['status'] = 'ended';
            }
        }
        @file_put_contents($path, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function isPageLine(string $phoneId, string $display): bool
    {
        $id = preg_replace('/\D+/', '', $phoneId) ?: '';
        $digits = preg_replace('/\D+/', '', $display) ?: '';
        if ($digits === '12063363900' || substr($digits, -10) === '2063363900' || $id === '991454144062564') {
            return true;
        }
        return $id !== '' && $id === self::pageCloudId(self::loadStore());
    }

    private static function isPrincipalLine(string $phoneId, string $display): bool
    {
        $id = preg_replace('/\D+/', '', $phoneId) ?: '';
        $digits = preg_replace('/\D+/', '', $display) ?: '';
        return $id === '1318075988064309'
            || $digits === '12063363620'
            || substr($digits, -10) === '2063363620';
    }

    /** @var resource|null */
    private static $callLockHandle = null;

    private static function callLock(): void
    {
        $path = dirname(self::pageCallsPath()) . '/whatsapp-page-calls.lock';
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $fh = @fopen($path, 'c');
        if (is_resource($fh)) {
            @flock($fh, LOCK_EX);
            self::$callLockHandle = $fh;
        }
    }

    private static function callUnlock(): void
    {
        if (is_resource(self::$callLockHandle)) {
            @flock(self::$callLockHandle, LOCK_UN);
            @fclose(self::$callLockHandle);
            self::$callLockHandle = null;
        }
    }

    /** @param array<string,mixed> $info */
    private static function logCallRoute(array $info): void
    {
        $info['at'] = date('c');
        $path = dirname(__DIR__) . '/generated/whatsapp-call-transfers.log';
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($path, json_encode($info, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        self::logKeyna('call_route ' . (string) ($info['call_id'] ?? '') . ' ' . (string) ($info['api'] ?? ''));
    }

    /** @param array<string,mixed> $value */
    private static function handlePageCalls(array $value, string $metaPhoneId, string $lineDisplay): void
    {
        $calls = is_array($value['calls'] ?? null) ? $value['calls'] : array();
        if ($calls === array()) {
            return;
        }
        self::callLock();
        try {
        $rows = self::loadPageCalls();
        $freshCalls = array();
        $phoneId = self::pageCloudId(self::loadStore());
        foreach ($calls as $call) {
            if (!is_array($call)) {
                continue;
            }
            $id = trim((string) ($call['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $toDigits = preg_replace('/\D+/', '', (string) ($call['to'] ?? '')) ?: '';
            $fromDigits = preg_replace('/\D+/', '', (string) ($call['from'] ?? '')) ?: '';
            $forPage = self::isPageLine($metaPhoneId, $lineDisplay)
                || self::isPageLine('', $toDigits)
                || self::isPageLine('', $fromDigits);
            $forPrincipal = self::isPrincipalLine($metaPhoneId, $lineDisplay)
                || self::isPrincipalLine('', $toDigits)
                || self::isPrincipalLine('', $fromDigits);
            if (!$forPage && !$forPrincipal) {
                continue;
            }
            $event = strtolower(trim((string) ($call['event'] ?? ($call['status'] ?? ''))));
            if ($event === 'terminate' || $event === 'terminated') {
                if (isset($rows[$id]) && is_array($rows[$id])) {
                    $rows[$id]['status'] = 'ended';
                    $rows[$id]['ended_by'] = 'caller';
                    $rows[$id]['ended_at'] = time();
                }
                continue;
            }
            $session = is_array($call['session'] ?? null) ? $call['session'] : array();
            $sdp = (string) ($session['sdp'] ?? ($call['sdp'] ?? ''));
            $sdpType = strtolower(trim((string) ($session['sdp_type'] ?? '')));
            if ($event !== '' && $event !== 'connect' && $event !== 'ringing' && $sdpType !== 'offer') {
                continue;
            }
            $direction = strtoupper(trim((string) ($call['direction'] ?? '')));
            if ($direction === 'BUSINESS_INITIATED') {
                continue;
            }
            if (isset($rows[$id]) && (string) ($rows[$id]['status'] ?? '') !== '') {
                continue;
            }
            if ($sdp === '') {
                continue;
            }
            $from = $fromDigits;
            if (self::isPageLine('', $from) || self::isPrincipalLine('', $from)) {
                $from = $toDigits;
            }
            $now = time();
            $hookId = preg_replace('/\D+/', '', $metaPhoneId) ?: '';
            if ($hookId !== '' && $hookId !== '12063363900' && $hookId !== '12063363620' && !self::isAccountId($hookId)) {
                $phoneId = $hookId;
                $lineDisp = ($forPage && !$forPrincipal) ? '12063363900' : ($forPrincipal ? '12063363620' : ($lineDisplay !== '' ? $lineDisplay : '12063363900'));
            } elseif ($forPrincipal || $hookId === '1318075988064309') {
                $phoneId = '1318075988064309';
                $lineDisp = '12063363620';
            } else {
                $phoneId = self::pageCloudId(self::loadStore());
                $lineDisp = '12063363900';
            }
            $rows[$id] = array(
                'id' => $id,
                'from' => $from,
                'phone_number_id' => $phoneId,
                'status' => 'ringing',
                'sdp' => $sdp,
                'started_at' => $now,
                'answer_at' => $now,
                'actor' => 'keyna',
                'source_line' => $lineDisp,
                'taken_by' => '',
                'desk' => '',
                'ended_by' => '',
            );
            if ($lineDisp === '12063363900' || $forPage) {
                $onCloud = $phoneId === '1318075988064309';
                $rows[$id]['route_target'] = '12063363620';
                $rows[$id]['route_ok'] = $onCloud;
                self::logCallRoute(array(
                    'call_id' => $id,
                    'from' => $from,
                    'source' => '12063363900',
                    'target' => '12063363620',
                    'source_phone_id' => $phoneId,
                    'ok' => $onCloud,
                    'api' => $onCloud
                        ? 'Appel déjà porté par le numéro Cloud +1 206 336 3620.'
                        : 'Meta interdit de répondre à cet appel avec +1 206 336 3620 (2494010). La ligne qui a reçu l’appel est conservée.',
                ));
            }
            if ($from !== '') {
                self::storeMessage($from, $from, 'Appel entrant', 'in', array(), array(
                    'id' => $id,
                    'phone_number_id' => $phoneId,
                    'line_display' => $lineDisp,
                ));
            }
            $freshCalls[] = array('id' => $id, 'from' => $from);
        }
        self::savePageCalls($rows);
        foreach ($freshCalls as $freshCall) {
            self::pushIncomingCall((string) ($freshCall['id'] ?? ''), (string) ($freshCall['from'] ?? ''));
        }
        } finally {
            self::callUnlock();
        }
    }

    private static function pushIncomingCall(string $callId, string $from): void
    {
        if ($callId === '') {
            return;
        }
        $who = $from !== '' ? $from : 'WhatsApp';
        $push = __DIR__ . '/PfWorkPush.php';
        if (!is_file($push)) {
            return;
        }
        require_once $push;
        if (!class_exists('PfWorkPush', false) || !method_exists('PfWorkPush', 'sendNow')) {
            return;
        }
        try {
            PfWorkPush::sendNow(dirname(__DIR__), array(
                'body' => 'Appel entrant ' . $who,
                'url' => 'https://work.paisiblefly.com/?call=' . rawurlencode($callId),
                'kind' => 'call',
                'call_id' => $callId,
            ));
        } catch (Throwable $e) {
            self::logKeyna('call_push ' . $e->getMessage());
        }
    }

    /** @return array{success:bool,calls:array<int,array<string,mixed>>} */
    public static function ringingPageCalls(): array
    {
        $rows = self::loadPageCalls();
        $out = array();
        $now = time();
        foreach ($rows as $row) {
            if (!is_array($row) || (string) ($row['status'] ?? '') !== 'ringing') {
                continue;
            }
            $out[] = array(
                'id' => (string) ($row['id'] ?? ''),
                'from' => (string) ($row['from'] ?? ''),
                'sdp' => (string) ($row['sdp'] ?? ''),
                'started_at' => (int) ($row['started_at'] ?? 0),
                'answer_at' => (int) ($row['answer_at'] ?? 0),
                'wait' => max(0, (int) ($row['answer_at'] ?? 0) - $now),
            );
        }
        $watch = array();
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $at = (int) ($row['started_at'] ?? 0);
            if ($at > 0 && $now - $at > 3600) {
                continue;
            }
            $watch[] = array(
                'id' => (string) ($row['id'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'taken_by' => (string) ($row['taken_by'] ?? ''),
                'desk' => (string) ($row['desk'] ?? ''),
                'ended_by' => (string) ($row['ended_by'] ?? ''),
            );
        }
        return array('success' => true, 'calls' => $out, 'watch' => $watch);
    }

    /** @return array<string,mixed> */
    public static function claimPageCall(string $callId, string $actor): array
    {
        $callId = trim($callId);
        $actor = $actor === 'human' ? 'human' : 'keyna';
        $rows = self::loadPageCalls();
        $row = is_array($rows[$callId] ?? null) ? $rows[$callId] : null;
        if ($row === null || (string) ($row['status'] ?? '') !== 'ringing') {
            return array('success' => false, 'message' => 'Appel déjà pris ou terminé.');
        }
        $row['status'] = 'claimed';
        $row['actor'] = $actor;
        $rows[$callId] = $row;
        self::savePageCalls($rows);
        return array(
            'success' => true,
            'id' => $callId,
            'from' => (string) ($row['from'] ?? ''),
            'phone_number_id' => (string) ($row['phone_number_id'] ?? ''),
            'sdp' => (string) ($row['sdp'] ?? ''),
            'actor' => $actor,
        );
    }

    /** @return array<string,mixed> */
    public static function signalPageCall(string $callId, string $action, string $sdp, string $agent = '', string $desk = ''): array
    {
        $callId = trim($callId);
        $action = strtolower(trim($action));
        $agent = trim($agent) !== '' ? trim($agent) : 'Agent';
        $desk = trim($desk);
        if (!in_array($action, array('pre_accept', 'accept', 'reject', 'terminate'), true)) {
            return array('success' => false, 'message' => 'Action d’appel invalide.');
        }
        self::callLock();
        try {
            $rows = self::loadPageCalls();
            $row = is_array($rows[$callId] ?? null) ? $rows[$callId] : null;
            if ($row === null) {
                return array('success' => false, 'message' => 'Appel introuvable.');
            }
            $status = (string) ($row['status'] ?? '');
            if ($status === 'ended' && $action !== 'terminate') {
                $by = (string) ($row['ended_by'] ?? '');
                return array(
                    'success' => false,
                    'ended' => true,
                    'message' => $by === 'caller' ? 'Appel terminé par l’appelant.' : 'Appel terminé.',
                );
            }
            if ($action === 'accept' && ($status === 'live' || $status === 'claimed') && (string) ($row['desk'] ?? '') !== $desk) {
                $who = trim((string) ($row['taken_by'] ?? '')) !== '' ? (string) $row['taken_by'] : 'un agent';
                return array(
                    'success' => false,
                    'taken' => true,
                    'message' => 'Pris en charge par ' . $who . '.',
                );
            }
            if ($action === 'accept') {
                $row['status'] = 'live';
                $row['taken_by'] = $agent;
                $row['desk'] = $desk;
                $row['taken_at'] = time();
                $rows[$callId] = $row;
                self::savePageCalls($rows);
            }
            $store = self::loadStore();
            $token = trim((string) ($store['access_token'] ?? ''));
            $token = trim(preg_replace('/^Bearer\s+/i', '', $token) ?? $token);
            $phoneId = preg_replace('/\D+/', '', (string) ($row['phone_number_id'] ?? '')) ?: self::pageCloudId($store);
            if ($token === '' || $phoneId === '') {
                if ($action === 'accept') {
                    $row['status'] = 'ringing';
                    $row['taken_by'] = '';
                    $row['desk'] = '';
                    $rows[$callId] = $row;
                    self::savePageCalls($rows);
                }
                return array('success' => false, 'message' => 'Jeton ou numéro de page manquant.');
            }
            $body = array(
                'messaging_product' => 'whatsapp',
                'call_id' => $callId,
                'action' => $action,
            );
            $isAnswer = $sdp !== '' && $action === 'accept';
            if ($sdp !== '' && ($action === 'pre_accept' || $action === 'accept')) {
                $body['session'] = array(
                    'sdp_type' => 'answer',
                    'sdp' => self::normalizeAnswerSdp($sdp),
                );
            }
            $path = '/' . rawurlencode($phoneId) . '/calls';
            $err = '';
            try {
                $sentPre = false;
                if ($action === 'accept' && $isAnswer) {
                    $pre = $body;
                    $pre['action'] = 'pre_accept';
                    try {
                        self::graphPost($path, $pre, $token);
                        $sentPre = true;
                    } catch (Throwable $e) {
                        $sentPre = false;
                    }
                }
                $sendBody = $body;
                if ($sentPre) {
                    unset($sendBody['session']);
                }
                self::graphPost($path, $sendBody, $token);
            } catch (Throwable $e) {
                $err = $e->getMessage();
                $low = strtolower($err);
                if ($action === 'accept' && (strpos($low, '2655010') !== false || strpos($low, 'not a valid cloud api') !== false)) {
                    self::registerCloudLine($phoneId, $token, $store);
                    try {
                        self::graphPost($path, $body, $token);
                        $err = '';
                    } catch (Throwable $e2) {
                        $err = $e2->getMessage();
                    }
                }
            }
            if ($err !== '') {
                if ($action === 'accept' && (string) ($row['desk'] ?? '') === $desk) {
                    $row['status'] = 'ringing';
                    $row['taken_by'] = '';
                    $row['desk'] = '';
                    $rows[$callId] = $row;
                    self::savePageCalls($rows);
                }
                $low = strtolower($err);
                if (strpos($low, '2494010') !== false || strpos($low, 'invalid phone number') !== false) {
                    return array(
                        'success' => false,
                        'message' => 'WhatsApp refuse d’utiliser +1 206 336 3620 pour cet appel. Il doit être répondu sur la ligne qui a sonné.',
                    );
                }
                if (strpos($low, '2655010') !== false || strpos($low, 'not a valid cloud api') !== false) {
                    return array(
                        'success' => false,
                        'message' => 'Ce numéro n’est pas un numéro Cloud API. Activez-le dans WhatsApp Manager, puis Actualiser dans Intégration.',
                    );
                }
                return array('success' => false, 'message' => $err);
            }
            if ($action === 'accept') {
                $row['status'] = 'live';
                $row['taken_by'] = $agent;
                $row['desk'] = $desk;
            } elseif ($action === 'reject' || $action === 'terminate') {
                $row['status'] = 'ended';
                $row['ended_by'] = 'agent';
                $row['ended_at'] = time();
            }
            $rows[$callId] = $row;
            self::savePageCalls($rows);
            self::logCallRoute(array(
                'call_id' => $callId,
                'action' => $action,
                'agent' => $agent,
                'phone_id' => $phoneId,
                'ok' => true,
                'api' => 'action ' . $action . ' sur la ligne qui possède l’appel',
            ));
            return array('success' => true, 'action' => $action, 'taken_by' => $agent);
        } finally {
            self::callUnlock();
        }
    }

    /** @return array<string,mixed> */
    public static function pageCallGreeting($cfg = null): array
    {
        $text = 'Bonjour, ici Keyna de Paisible Fly. Comment puis-je vous aider ?';
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return array('success' => false, 'message' => 'Voix Keyna indisponible.');
        }
        require_once __DIR__ . '/PfUnipile.php';
        $name = md5($text) . '.mp3';
        $path = dirname(__DIR__) . '/generated/wa-voices/' . $name;
        if (!is_file($path)) {
            $tts = PfUnipile::synthesizeSpeech($text, $cfg, 'pub', 'mp3');
            if (empty($tts['ok']) || empty($tts['path']) || !is_file((string) $tts['path'])) {
                return array('success' => false, 'message' => 'Impossible de préparer la voix.');
            }
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (!@copy((string) $tts['path'], $path)) {
                return array('success' => false, 'message' => 'Impossible d’enregistrer la voix.');
            }
            @unlink((string) $tts['path']);
        }
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/admin.php');
        return array('success' => true, 'url' => $script . '?ajax=whatsapp_voice&f=' . rawurlencode($name));
    }

    /** @return array{success:bool,message:string} */
    public static function armPageCallingNow(): array
    {
        $err = self::armPageCalling();
        if ($err === '') {
            return array('success' => true, 'message' => 'Appels Keyna activés sur 12063363620.');
        }
        return array('success' => false, 'message' => $err);
    }

    private static function armPageCalling(): string
    {
        $stamp = dirname(__DIR__) . '/generated/whatsapp-page-call-v4.txt';
        if (is_file($stamp) && (time() - (int) @filemtime($stamp)) < 3600) {
            return '';
        }
        $s = self::loadStore();
        if (trim((string) ($s['access_token'] ?? '')) === '') {
            return 'Jeton WhatsApp manquant.';
        }
        $err = self::enablePageCalling($s);
        self::ensureCallsField($s);
        if ($err !== '') {
            return $err;
        }
        $dir = dirname($stamp);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($stamp, date('c'));
        return '';
    }

    /** @param array<string,mixed> $s */
    private static function enablePageCalling(array $s): string
    {
        $token = trim((string) ($s['access_token'] ?? ''));
        $token = trim(preg_replace('/^Bearer\s+/i', '', $token) ?? $token);
        if ($token === '') {
            return 'Jeton WhatsApp manquant.';
        }
        $ids = array('1318075988064309');
        $pageId = self::pageCloudId($s);
        if ($pageId !== '' && $pageId !== '1318075988064309') {
            $ids[] = $pageId;
        }
        $principalOk = false;
        $lastErr = '';
        foreach ($ids as $phoneId) {
            $calling = array(
                'status' => 'ENABLED',
                'call_icon_visibility' => 'DEFAULT',
                'callback_permission_status' => 'ENABLED',
            );
            try {
                self::graphPost('/' . rawurlencode($phoneId) . '/settings', array('calling' => $calling), $token);
                if ($phoneId === '1318075988064309') {
                    $principalOk = true;
                }
            } catch (Throwable $e) {
                unset($calling['callback_permission_status']);
                try {
                    self::graphPost('/' . rawurlencode($phoneId) . '/settings', array('calling' => $calling), $token);
                    if ($phoneId === '1318075988064309') {
                        $principalOk = true;
                    }
                } catch (Throwable $e2) {
                    if ($phoneId === '1318075988064309') {
                        $lastErr = $e2->getMessage();
                    }
                }
            }
        }
        return $principalOk ? '' : ($lastErr !== '' ? $lastErr : 'Impossible d’activer les appels sur 12063363620.');
    }

    private static function normalizeAnswerSdp(string $sdp): string
    {
        $sdp = str_replace(array("\r\n", "\r"), "\n", $sdp);
        $lines = explode("\n", $sdp);
        $out = array();
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            if (preg_match('/^a=fingerprint:sha-256\s+/i', $line)) {
                $line = preg_replace('/^a=fingerprint:sha-256\s+/i', 'a=fingerprint:SHA-256 ', $line) ?? $line;
            }
            $out[] = $line;
        }
        return implode("\r\n", $out) . "\r\n";
    }

    /** WhatsApp n’accepte l’appel que si l’empreinte est SHA-256 en majuscules. */
    private static function whatsAppAnswerSdp(string $sdp): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $sdp) ?: array();
        $out = array();
        foreach ($lines as $line) {
            if (preg_match('/^a=fingerprint:(sha-384|sha-512)\b/i', $line)) {
                continue;
            }
            if (preg_match('/^a=fingerprint:sha-256\s+/i', $line)) {
                $line = preg_replace('/^a=fingerprint:sha-256\s+/i', 'a=fingerprint:SHA-256 ', $line) ?? $line;
            }
            $out[] = $line;
        }
        $fixed = implode("\r\n", $out);
        if ($fixed !== '' && substr($fixed, -2) !== "\r\n") {
            $fixed .= "\r\n";
        }
        return $fixed;
    }

    /** @param array<string,mixed> $s */
    private static function ensureCallsField(array $s): void
    {
        $appId = trim((string) ($s['app_id'] ?? ''));
        $secret = trim((string) ($s['app_secret'] ?? ''));
        $verify = self::ensureVerifyToken($s);
        if ($appId === '' || $secret === '' || $verify === '') {
            return;
        }
        $appToken = $appId . '|' . $secret;
        $fields = array('messages', 'calls', 'message_echoes', 'smb_message_echoes', 'history', 'smb_app_state_sync');
        $callback = self::webhookUrl();
        try {
            $cur = self::graphGet('/' . rawurlencode($appId) . '/subscriptions', array('access_token' => $appToken), '');
            foreach ((array) ($cur['data'] ?? array()) as $row) {
                if (!is_array($row) || (string) ($row['object'] ?? '') !== 'whatsapp_business_account') {
                    continue;
                }
                if (trim((string) ($row['callback_url'] ?? '')) !== '') {
                    $callback = (string) $row['callback_url'];
                }
                foreach ((array) ($row['fields'] ?? array()) as $field) {
                    $name = is_array($field) ? trim((string) ($field['name'] ?? '')) : trim((string) $field);
                    if ($name !== '') {
                        $fields[] = $name;
                    }
                }
            }
        } catch (Throwable $e) {
        }
        $fields = array_values(array_unique($fields));
        if (!in_array('calls', $fields, true)) {
            $fields[] = 'calls';
        }
        try {
            self::httpForm(
                'https://graph.facebook.com/' . self::GRAPH_VER . '/' . rawurlencode($appId) . '/subscriptions',
                http_build_query(array(
                    'object' => 'whatsapp_business_account',
                    'callback_url' => $callback,
                    'verify_token' => $verify,
                    'fields' => implode(',', $fields),
                    'access_token' => $appToken,
                ))
            );
        } catch (Throwable $e) {
        }
    }

    /** Réabonne les deux lignes WhatsApp. Le cron l’appelle même sans nouveau message. */
    public static function keepLinesAlive(): void
    {
        try {
            $store = self::loadStore();
            self::ensurePageWebhook($store);
            self::connectPageLine($store);
        } catch (Throwable $e) {
            self::logKeyna('keep_alive ' . $e->getMessage());
        }
    }

    /** Le +1 206-336-3900 est encore en mode ancien (pas Cloud API) : un seul essai d’inscription par jour. */
    private static function connectPageLine(array $store): void
    {
        $token = trim((string) ($store['access_token'] ?? ''));
        $token = preg_replace('/^Bearer\s+/i', '', $token) ?? $token;
        $token = preg_replace('/\s+/', '', $token) ?? $token;
        $phoneId = '991454144062564';
        if ($token === '') {
            return;
        }
        try {
            $one = self::graphGet('/' . $phoneId, array(
                'fields' => 'platform_type,status',
            ), $token);
        } catch (Throwable $e) {
            self::logKeyna('page_line_status ' . $e->getMessage());
            return;
        }
        $platform = strtoupper(trim((string) ($one['platform_type'] ?? '')));
        $status = strtoupper(trim((string) ($one['status'] ?? '')));
        if ($platform === 'CLOUD_API' && $status === 'CONNECTED') {
            return;
        }
        self::logKeyna('page_line_connect platform=' . $platform . ' status=' . $status);
        self::registerCloudLine($phoneId, $token, $store);
    }

    /** Abonne le webhook au compte du numéro de la page, une fois par heure. */
    private static function ensurePageWebhook(array $s): void
    {
        $token = trim((string) ($s['access_token'] ?? ''));
        if ($token === '') {
            return;
        }
        $stamp = dirname(__DIR__) . '/generated/whatsapp-page-sub.txt';
        if (is_file($stamp) && (time() - (int) @filemtime($stamp)) < 3600) {
            return;
        }
        self::subscribeApp('926936137009855', $token);
        self::subscribeApp((string) ($s['waba_id'] ?? ''), $token);
        self::enablePageCalling($s);
        self::ensureCallsField($s);
        self::requestMobileHistorySync($s);
        $dir = dirname($stamp);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($stamp, date('c'));
    }

    private static function subscribeApp(string $wabaId, string $token): void
    {
        $wabaId = trim($wabaId);
        if ($wabaId === '' || $token === '') {
            return;
        }
        try {
            $url = 'https://graph.facebook.com/' . self::GRAPH_VER . '/' . rawurlencode($wabaId) . '/subscribed_apps';
            self::httpForm($url, 'access_token=' . rawurlencode($token));
        } catch (Throwable $e) {
            self::logKeyna('subscribe_fail waba=' . $wabaId . ' ' . $e->getMessage());
        }
    }

    private static function httpForm(string $url, string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'),
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 5,
        ));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            $json = array();
        }
        if ($code >= 400) {
            $msg = (string) ($json['error']['message'] ?? ('HTTP ' . $code));
            throw new RuntimeException($msg);
        }
        return $json;
    }

    private static function graphGet(string $path, array $query, string $token)
    {
        if ($token !== '') {
            $query['access_token'] = $token;
        }
        $url = 'https://graph.facebook.com/' . self::GRAPH_VER . $path . '?' . http_build_query($query);
        return self::httpJson('GET', $url, null, $token);
    }

    private static function graphPost(string $path, array $body, string $token)
    {
        $url = 'https://graph.facebook.com/' . self::GRAPH_VER . $path;
        return self::httpJson('POST', $url, $body, $token);
    }

    private static function httpJson(string $method, string $url, $body, string $token): array
    {
        $ch = curl_init($url);
        $headers = array('Accept: application/json');
        if ($token !== '' && stripos($url, 'access_token=') === false) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $opts = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CUSTOMREQUEST => $method,
        );
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_HTTPHEADER] = $headers;
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                throw new RuntimeException('json_encode_fail');
            }
            $opts[CURLOPT_POSTFIELDS] = $payload;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $errno = (int) curl_errno($ch);
        $cerr = (string) curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $errno) {
            throw new RuntimeException('curl_' . $errno . ' ' . $cerr);
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            $json = array();
        }
        if ($code >= 400) {
            $msg = (string) ($json['error']['message'] ?? ('HTTP ' . $code));
            $sub = (string) ($json['error']['error_subcode'] ?? '');
            $det = (string) ($json['error']['error_data']['details'] ?? ($json['error']['error_user_msg'] ?? ''));
            if ($sub !== '') {
                $msg .= ' [' . $sub . ']';
            }
            if ($det !== '') {
                $msg .= ' ' . $det;
            }
            throw new RuntimeException($msg);
        }
        return $json;
    }
}
