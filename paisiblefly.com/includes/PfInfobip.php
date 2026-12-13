<?php
/**
 * Infobip SMS + identifiants (Base URL + API Key).
 * Fichier : generated/infobip.json
 */
class PfInfobip
{
    public static function persistPaths(): array
    {
        $root = dirname(__DIR__);
        return array(
            $root . '/generated/infobip.json',
            $root . '/config/infobip.json',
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
        return $dir . '/infobip.json';
    }

    public static function loadStore(): array
    {
        foreach (self::persistPaths() as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw) && (trim((string) ($raw['api_key'] ?? '')) !== '' || trim((string) ($raw['base_url'] ?? '')) !== '')) {
                return $raw;
            }
        }
        return array();
    }

    public static function writeStore(array $data): array
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') {
            return array('ok' => false, 'written' => array(), 'errors' => array('json'));
        }
        $written = array();
        $errors = array();
        foreach (self::persistPaths() as $path) {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $tmp = $path . '.tmp';
            $n = @file_put_contents($tmp, $json);
            if ($n === false) {
                $errors[] = $path . ':write';
                continue;
            }
            @chmod($tmp, 0664);
            if (!@rename($tmp, $path) && !@copy($tmp, $path)) {
                @unlink($tmp);
                $errors[] = $path . ':move';
                continue;
            }
            @unlink($tmp);
            @chmod($path, 0664);
            $check = json_decode((string) @file_get_contents($path), true);
            if (!is_array($check)
                || (string) ($check['api_key'] ?? '') !== (string) ($data['api_key'] ?? '')
                || (string) ($check['base_url'] ?? '') !== (string) ($data['base_url'] ?? '')
            ) {
                $errors[] = $path . ':verify';
                continue;
            }
            $written[] = $path;
        }
        return array('ok' => $written !== [], 'written' => $written, 'errors' => $errors);
    }

    public static function credentials($cfg = null): array
    {
        $store = self::loadStore();
        $cfg = is_array($cfg) ? $cfg : array();
        $ib = is_array($cfg['infobip'] ?? null) ? $cfg['infobip'] : array();
        $key = trim((string) ($store['api_key'] ?? ''));
        if ($key === '') {
            $key = trim((string) ($ib['api_key'] ?? ($cfg['infobip_api_key'] ?? '')));
        }
        if ($key === '' && getenv('INFOBIP_API_KEY')) {
            $key = trim((string) getenv('INFOBIP_API_KEY'));
        }
        $base = trim((string) ($store['base_url'] ?? ''));
        if ($base === '') {
            $base = trim((string) ($ib['base_url'] ?? ($cfg['infobip_base_url'] ?? '')));
        }
        if ($base === '' && getenv('INFOBIP_BASE_URL')) {
            $base = trim((string) getenv('INFOBIP_BASE_URL'));
        }
        $sender = trim((string) ($store['sender'] ?? ''));
        if ($sender === '') {
            $sender = trim((string) ($ib['sender'] ?? ($cfg['infobip_sender'] ?? 'PaisibleFly')));
        }
        if ($sender === '') {
            $sender = 'PaisibleFly';
        }
        return array(
            'base_url' => self::normalizeBase($base),
            'api_key' => $key,
            'sender' => $sender,
        );
    }

    public static function normalizeBase(string $base): string
    {
        $base = trim($base);
        $base = preg_replace('#^https?://#i', '', $base) ?? $base;
        $base = rtrim($base, '/');
        return $base;
    }

    public static function maskKey(string $key): string
    {
        $key = trim($key);
        $len = strlen($key);
        if ($len < 8) {
            return $len ? '********' : '';
        }
        return str_repeat('*', max(4, $len - 4)) . substr($key, -4);
    }

    public static function isPlaceholderKey(string $key): bool
    {
        $key = trim($key);
        if ($key === '') {
            return true;
        }
        return (bool) preg_match('/^[•\.\*xX\s]+$/', $key);
    }

    public static function publicStatus($cfg = null, $withBalance = false): array
    {
        $c = self::credentials($cfg);
        $set = $c['api_key'] !== '';
        $out = array(
            'success' => true,
            'base_url' => $c['base_url'],
            'sender' => $c['sender'] !== '' ? $c['sender'] : 'PaisibleFly',
            'api_key_set' => $set,
            'api_key_hint' => $set ? self::maskKey($c['api_key']) : '',
            'api_key_value' => $c['api_key'],
        );
        if ($withBalance) {
            $out['balance'] = self::fetchBalance($cfg);
        }
        return $out;
    }

    public static function saveCredentials(string $baseUrl, string $apiKey, string $sender = 'PaisibleFly', $cfg = null): array
    {
        $prev = self::credentials($cfg);
        $baseUrl = self::normalizeBase($baseUrl);
        $apiKey = trim($apiKey);
        $sender = trim($sender);
        if ($sender === '') {
            $sender = 'PaisibleFly';
        }
        if (self::isPlaceholderKey($apiKey)) {
            $apiKey = $prev['api_key'];
        }
        if ($baseUrl === '') {
            $baseUrl = $prev['base_url'];
        }
        if ($baseUrl === '') {
            return array(
                'success' => false,
                'message' => 'Indiquez la Base URL Infobip (ex. xxxx.api.infobip.com).',
            );
        }
        if ($apiKey === '') {
            return array(
                'success' => false,
                'message' => 'Collez la nouvelle clé API puis Enregistrer.',
            );
        }
        $data = array(
            'base_url' => $baseUrl,
            'api_key' => $apiKey,
            'sender' => $sender,
            'updated_at' => date('c'),
        );
        $wr = self::writeStore($data);
        if (empty($wr['ok'])) {
            return array(
                'success' => false,
                'message' => 'Impossible d’écrire infobip.json (droits generated/ ou config/).',
                'errors' => $wr['errors'] ?? array(),
            );
        }
        $st = self::publicStatus($cfg, false);
        $st['success'] = true;
        $st['message'] = 'Identifiants Infobip enregistrés.';
        $st['api_key_value'] = $apiKey;
        $st['base_url'] = $baseUrl;
        return $st;
    }

    public static function fetchBalance($cfg = null): array
    {
        $c = self::credentials($cfg);
        if ($c['api_key'] === '' || $c['base_url'] === '') {
            return array('ok' => false, 'error' => 'Identifiants Infobip manquants.');
        }
        $paths = array('/account/1/balance', '/account/1/total-balance', '/billing/1/balance');
        $lastErr = 'Solde indisponible';
        $scopeErr = '';
        foreach ($paths as $path) {
            try {
                $res = self::http('GET', $c['base_url'], $path, $c['api_key'], null, 12);
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
                continue;
            }
            if (empty($res['ok'])) {
                $lastErr = (string) ($res['error'] ?? $lastErr);
                $httpCode = (int) ($res['status'] ?? 0);
                if ($httpCode === 401 || $httpCode === 403 || preg_match('/scope|forbidden|unauthorized|denied/i', $lastErr)) {
                    $scopeErr = 'La clé API ne peut pas lire le solde. Dans Infobip → API Keys, ajoutez le scope account-management:manage, puis Actualiser.';
                    $lastErr = $scopeErr;
                }
                continue;
            }
            $picked = self::pickBalance(is_array($res['json'] ?? null) ? $res['json'] : array());
            if ($picked !== null) {
                return $picked;
            }
            $lastErr = 'Réponse solde Infobip illisible';
        }
        if ($scopeErr !== '') {
            return array('ok' => false, 'error' => $scopeErr);
        }
        return array('ok' => false, 'error' => $lastErr);
    }

    private static function pickBalance(array $body): ?array
    {
        $currency = (string) ($body['currency'] ?? 'USD');
        $candidates = array(
            $body['balance'] ?? null,
            $body['amount'] ?? null,
            $body['prepaidBalance'] ?? null,
            $body['availableBalance'] ?? null,
            $body['creditBalance'] ?? null,
            $body['accountBalance'] ?? null,
            $body['remainingBalance'] ?? null,
        );
        foreach ($candidates as $amount) {
            if (is_array($amount)) {
                $currency = (string) ($amount['currency'] ?? $currency);
                $amount = $amount['amount'] ?? ($amount['value'] ?? ($amount['balance'] ?? null));
            }
            if (is_numeric($amount)) {
                $num = (float) $amount;
                return array(
                    'ok' => true,
                    'amount' => $num,
                    'currency' => $currency !== '' ? $currency : 'USD',
                    'label' => number_format($num, 2, '.', ' ') . ' ' . ($currency !== '' ? $currency : 'USD'),
                );
            }
        }
        if (isset($body['results'][0]) && is_array($body['results'][0])) {
            return self::pickBalance($body['results'][0]);
        }
        return null;
    }

    public static function sendSms(string $to, string $text, $cfg = null, string $from = ''): array
    {
        return self::sendSmsBulk(array($to), $text, $cfg, $from, 50);
    }

    public static function sendSmsBulk(array $tos, string $text, $cfg = null, string $from = '', int $chunk = 200): array
    {
        $c = self::credentials($cfg);
        $from = trim($from) !== '' ? trim($from) : $c['sender'];
        $text = trim($text);
        if ($c['api_key'] === '' || $c['base_url'] === '') {
            return array('success' => false, 'message' => 'Infobip n’est pas configuré.');
        }
        if ($text === '') {
            return array('success' => false, 'message' => 'Message SMS vide.');
        }
        $dest = array();
        foreach ($tos as $n) {
            $d = preg_replace('/\D+/', '', (string) $n);
            if ($d !== '') {
                $dest[] = $d;
            }
        }
        $dest = array_values(array_unique($dest));
        if (!$dest) {
            return array('success' => false, 'message' => 'Aucun destinataire.');
        }
        $chunk = max(1, $chunk);
        $sent = 0;
        $errors = array();
        foreach (array_chunk($dest, $chunk) as $part) {
            $payload = array(
                'messages' => array(array(
                    'from' => $from,
                    'destinations' => array_map(static function ($n) {
                        return array('to' => $n);
                    }, $part),
                    'text' => $text,
                )),
            );
            $res = self::http('POST', $c['base_url'], '/sms/2/text/advanced', $c['api_key'], $payload);
            if (empty($res['ok'])) {
                $errors[] = (string) ($res['error'] ?? 'Erreur Infobip');
                continue;
            }
            $sent += count($part);
        }
        if ($sent === 0) {
            return array('success' => false, 'message' => $errors ? $errors[0] : 'Envoi SMS impossible.');
        }
        return array(
            'success' => true,
            'sent' => $sent,
            'message' => $sent . ' SMS envoyé(s).',
        );
    }

    private static function http(string $method, string $base, string $path, string $apiKey, $payload, int $timeout = 25): array
    {
        $url = 'https://' . self::normalizeBase($base) . $path;
        $ch = curl_init($url);
        $headers = array(
            'Authorization: App ' . $apiKey,
            'Accept: application/json',
        );
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        $opts = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CUSTOMREQUEST => $method,
        );
        if ($payload !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            return array('ok' => false, 'error' => $err !== '' ? $err : 'Erreur réseau Infobip');
        }
        $json = json_decode((string) $raw, true);
        if ($code >= 400) {
            $msg = '';
            if (is_array($json)) {
                $msg = (string) ($json['requestError']['serviceException']['text'] ?? '');
                if ($msg === '') {
                    $msg = (string) ($json['message'] ?? '');
                }
            }
            if ($msg === '') {
                $msg = 'HTTP ' . $code;
            }
            return array('ok' => false, 'error' => $msg, 'status' => $code, 'json' => $json);
        }
        return array('ok' => true, 'status' => $code, 'json' => is_array($json) ? $json : array());
    }
}
