<?php
/**
 * OneSignal Web Push — envoi REST (appels / alertes Admin).
 * Dashboard : Settings → Keys & IDs → REST API Key
 */
class PfOneSignal
{
    public const APP_ID = '89ceb20a-63a6-490a-9c1c-1002221b2255';
    public const API_URL = 'https://api.onesignal.com/notifications';

    /** @param array<string,mixed>|null $cfg */
    public static function appId($cfg = null): string
    {
        $fromCfg = is_array($cfg) ? trim((string) ($cfg['onesignal']['app_id'] ?? '')) : '';
        if ($fromCfg !== '') {
            return $fromCfg;
        }
        $env = trim((string) (getenv('ONESIGNAL_APP_ID') ?: ''));
        return $env !== '' ? $env : self::APP_ID;
    }

    /** @param array<string,mixed>|null $cfg */
    public static function restApiKey($cfg = null): string
    {
        if (is_array($cfg)) {
            $k = trim((string) ($cfg['onesignal']['rest_api_key'] ?? ''));
            if ($k !== '') {
                return $k;
            }
        }
        $env = trim((string) (getenv('ONESIGNAL_REST_API_KEY') ?: getenv('ONESIGNAL_API_KEY') ?: ''));
        if ($env !== '') {
            return $env;
        }
        $file = dirname(__DIR__) . '/config/onesignal.rest.key';
        if (is_file($file)) {
            $raw = trim((string) @file_get_contents($file));
            if ($raw !== '' && strpos($raw, 'YOUR_') !== 0) {
                return $raw;
            }
        }
        return '';
    }

    /** @param array<string,mixed>|null $cfg */
    public static function isConfigured($cfg = null): bool
    {
        return self::appId($cfg) !== '' && self::restApiKey($cfg) !== '';
    }

    /**
     * Notification prioritaire type appel / contact entrant.
     *
     * @param array{
     *   title?:string,body?:string,kind?:string,url?:string,thread_id?:string,
     *   call_id?:string,tag?:string,from_name?:string,video?:string|int
     * } $payload
     * @param array<int,string> $onlyUserIds  External IDs OneSignal (= pf_admin_user_id)
     * @param array<string,mixed>|null $cfg
     * @return array{ok:bool,id?:string,recipients?:int,message?:string,raw?:mixed}
     */
    public static function sendCallNotification(
        array $payload,
        array $onlyUserIds = [],
        string $excludeUserId = '',
        $cfg = null
    ): array {
        $title = trim((string) ($payload['title'] ?? ''));
        $body = trim((string) ($payload['body'] ?? ''));
        if ($title === '') {
            $title = '📞 Appel entrant';
        }
        if ($body === '') {
            $body = 'Un administrateur vous contacte';
        }

        $ids = [];
        foreach ($onlyUserIds as $id) {
            $id = trim((string) $id);
            if ($id === '' || ($excludeUserId !== '' && $id === $excludeUserId)) {
                continue;
            }
            $ids[$id] = true;
        }
        $externalIds = array_keys($ids);

        $kind = trim((string) ($payload['kind'] ?? 'call'));
        $isCall = ($kind === 'call' || $kind === 'call_taken' || $kind === 'call_end'
            || !empty($payload['team_call']) || !empty($payload['keyna_voice']));

        $site = 'https://paisiblefly.com';
        if (is_array($cfg) && !empty($cfg['site_url'])) {
            $site = rtrim((string) $cfg['site_url'], '/');
        }
        $clickUrl = trim((string) ($payload['url'] ?? ''));
        if ($clickUrl === '') {
            $clickUrl = $site . '/admin.php';
        } elseif ($clickUrl[0] === '/') {
            $clickUrl = $site . $clickUrl;
        }

        $data = [
            'kind' => $kind,
            'call_id' => (string) ($payload['call_id'] ?? ''),
            'thread_id' => (string) ($payload['thread_id'] ?? ''),
            'from_name' => (string) ($payload['from_name'] ?? ''),
            'tag' => (string) ($payload['tag'] ?? ''),
            'video' => (string) ($payload['video'] ?? '0'),
            'pf_source' => 'admin',
        ];

        $bodyPayload = [
            'app_id' => self::appId($cfg),
            'target_channel' => 'push',
            'headings' => ['en' => $title, 'fr' => $title],
            'contents' => ['en' => $body, 'fr' => $body],
            'url' => $clickUrl,
            'data' => $data,
            'priority' => $isCall ? 10 : 5,
            'ttl' => $isCall ? 120 : 86400,
            'chrome_web_icon' => $site . '/assets/pwa/icon-192.png',
            'firefox_icon' => $site . '/assets/pwa/icon-192.png',
            'chrome_web_badge' => $site . '/assets/pwa/icon-192.png',
        ];

        if (!empty($payload['tag'])) {
            $bodyPayload['web_push_topic'] = substr((string) $payload['tag'], 0, 64);
        } elseif (!empty($payload['call_id'])) {
            $bodyPayload['collapse_id'] = 'pf-call-' . substr((string) $payload['call_id'], 0, 40);
        }

        if ($externalIds) {
            $bodyPayload['include_aliases'] = ['external_id' => array_values($externalIds)];
        } else {
            /* Tous les admins abonnés (tag pf_admin=1 posé au login SDK) */
            $bodyPayload['filters'] = [
                ['field' => 'tag', 'key' => 'pf_admin', 'relation' => '=', 'value' => '1'],
            ];
        }

        return self::createNotification($bodyPayload, $cfg);
    }

    /**
     * Relais depuis PfAdminPush::notify (garde le push VAPID + OneSignal).
     *
     * @param array<string,mixed> $payload
     * @param array<int,string> $onlyUserIds
     * @param array<string,mixed>|null $cfg
     */
    public static function notifyFromAdminPush(
        array $payload,
        string $excludeUserId = '',
        array $onlyUserIds = [],
        $cfg = null
    ): int {
        if (!self::isConfigured($cfg)) {
            return 0;
        }

        $targets = $onlyUserIds;
        if (!$targets && $excludeUserId !== '') {
            /* Diffuser à tous les user_id connus hors appelant */
            if (!class_exists('PfAdminPush', false) && is_file(__DIR__ . '/PfAdminPush.php')) {
                require_once __DIR__ . '/PfAdminPush.php';
            }
            if (class_exists('PfAdminPush', false)) {
                $seen = [];
                foreach (PfAdminPush::allSubs($cfg) as $sub) {
                    if (!is_array($sub)) {
                        continue;
                    }
                    $uid = trim((string) ($sub['user_id'] ?? ''));
                    if ($uid === '' || $uid === $excludeUserId) {
                        continue;
                    }
                    $seen[$uid] = true;
                }
                $targets = array_keys($seen);
            }
        }

        $res = self::sendCallNotification($payload, $targets, $excludeUserId, $cfg);
        if (!empty($res['ok'])) {
            return max(1, (int) ($res['recipients'] ?? 1));
        }
        return 0;
    }

    /**
     * @param array<string,mixed> $body
     * @param array<string,mixed>|null $cfg
     * @return array{ok:bool,id?:string,recipients?:int,message?:string,raw?:mixed}
     */
    public static function createNotification(array $body, $cfg = null): array
    {
        $key = self::restApiKey($cfg);
        if ($key === '') {
            return [
                'ok' => false,
                'message' => 'Clé REST OneSignal manquante (config/onesignal.rest.key ou ONESIGNAL_REST_API_KEY).',
            ];
        }
        if (empty($body['app_id'])) {
            $body['app_id'] = self::appId($cfg);
        }

        $json = json_encode($body, JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            return ['ok' => false, 'message' => 'Payload JSON invalide.'];
        }

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Authorization: Key ' . $key,
            'Accept: application/json',
        ];

        $raw = '';
        $code = 0;
        if (function_exists('curl_init')) {
            $ch = curl_init(self::API_URL);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $json,
            ]);
            $raw = (string) curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => implode("\r\n", $headers) . "\r\n",
                    'content' => $json,
                    'timeout' => 20,
                    'ignore_errors' => true,
                ],
            ]);
            $raw = (string) @file_get_contents(self::API_URL, false, $ctx);
            if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', (string) $http_response_header[0], $m)) {
                $code = (int) $m[1];
            }
        }

        $decoded = json_decode($raw, true);
        $ok = $code >= 200 && $code < 300 && is_array($decoded) && empty($decoded['errors']);
        /* HTTP 200 + id vide = aucun destinataire abonné */
        if ($ok && is_array($decoded) && array_key_exists('id', $decoded) && (string) $decoded['id'] === '') {
            $ok = false;
            if (empty($decoded['errors'])) {
                $decoded['errors'] = ['Aucun abonné OneSignal pour cette cible (pas de jeton push).'];
            }
        }

        $logDir = dirname(__DIR__) . '/generated/admin-push';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        @file_put_contents(
            $logDir . '/onesignal-last.json',
            json_encode([
                'at' => date('c'),
                'http' => $code,
                'ok' => $ok,
                'request' => [
                    'headings' => $body['headings'] ?? null,
                    'targets' => $body['include_aliases'] ?? ($body['filters'] ?? ($body['included_segments'] ?? null)),
                ],
                'response' => $decoded ?: $raw,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );

        if (!$ok) {
            $msg = self::formatApiError($decoded, $code);
            return ['ok' => false, 'message' => $msg, 'raw' => $decoded ?: $raw];
        }

        return [
            'ok' => true,
            'id' => (string) ($decoded['id'] ?? ''),
            'recipients' => (int) ($decoded['recipients'] ?? 0),
            'raw' => $decoded,
        ];
    }

    /** @param mixed $decoded */
    private static function formatApiError($decoded, int $code): string
    {
        if (!is_array($decoded)) {
            return 'Erreur OneSignal HTTP ' . $code;
        }
        $parts = [];
        if (!empty($decoded['errors'])) {
            if (is_array($decoded['errors']) && isset($decoded['errors'][0]) && is_string($decoded['errors'][0])) {
                $parts[] = implode(' | ', array_map('strval', $decoded['errors']));
            } elseif (is_array($decoded['errors'])) {
                foreach ($decoded['errors'] as $k => $v) {
                    if (is_string($k) && (is_array($v) || is_string($v))) {
                        $parts[] = $k . ': ' . self::stringifyMixed($v);
                    } else {
                        $parts[] = self::stringifyMixed($v);
                    }
                }
            } else {
                $parts[] = self::stringifyMixed($decoded['errors']);
            }
        }
        if (!empty($decoded['error'])) {
            $parts[] = self::stringifyMixed($decoded['error']);
        }
        if (!empty($decoded['warnings'])) {
            $parts[] = 'Avertissement : ' . self::stringifyMixed($decoded['warnings']);
        }
        $msg = trim(implode(' — ', array_filter($parts)));
        if ($msg === '') {
            $msg = 'Erreur OneSignal HTTP ' . $code;
        }
        return $msg;
    }

    /** @param mixed $value */
    private static function stringifyMixed($value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value) || is_bool($value)) {
            return (string) $value;
        }
        if (is_array($value)) {
            $flat = [];
            array_walk_recursive($value, static function ($v) use (&$flat) {
                if (is_string($v) || is_int($v) || is_float($v) || is_bool($v)) {
                    $flat[] = (string) $v;
                }
            });
            if ($flat) {
                return implode(' | ', $flat);
            }
            $json = json_encode($value, JSON_UNESCAPED_UNICODE);
            return is_string($json) ? $json : 'Erreur OneSignal';
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);
        return is_string($json) ? $json : 'Erreur OneSignal';
    }

    /**
     * Test push : subscription_id (prioritaire) → external_id → segment.
     *
     * @param array<string,mixed>|null $cfg
     * @return array{ok:bool,id?:string,recipients?:int,message?:string,raw?:mixed}
     */
    public static function sendAdminTest(string $externalUserId = '', string $subscriptionId = '', $cfg = null): array
    {
        $payloadBase = [
            'title' => '📞 Test appel Admin',
            'body' => 'Notification OneSignal prioritaire (test Paisible Fly).',
            'kind' => 'call',
            'from_name' => 'Système',
            'tag' => 'pf-onesignal-test',
            'call_id' => 'test-' . substr(sha1((string) microtime(true)), 0, 10),
        ];

        $site = 'https://paisiblefly.com';
        if (is_array($cfg) && !empty($cfg['site_url'])) {
            $site = rtrim((string) $cfg['site_url'], '/');
        }

        $makeBody = static function (array $target) use ($payloadBase, $site, $cfg): array {
            return array_merge([
                'app_id' => self::appId($cfg),
                'target_channel' => 'push',
                'headings' => ['en' => $payloadBase['title'], 'fr' => $payloadBase['title']],
                'contents' => ['en' => $payloadBase['body'], 'fr' => $payloadBase['body']],
                'url' => $site . '/admin.php',
                'data' => [
                    'kind' => 'call',
                    'pf_source' => 'admin-test',
                    'call_id' => $payloadBase['call_id'],
                ],
                'priority' => 10,
                'ttl' => 120,
                'chrome_web_icon' => $site . '/assets/pwa/icon-192.png',
            ], $target);
        };

        $subErr = '';
        $extErr = '';
        $subscriptionId = trim($subscriptionId);
        if ($subscriptionId !== '') {
            $res = self::createNotification($makeBody([
                'include_subscription_ids' => [$subscriptionId],
            ]), $cfg);
            if (!empty($res['ok']) && (string) ($res['id'] ?? '') !== '') {
                $res['message'] = 'Test envoyé à cet appareil (subscription).';
                return $res;
            }
            $subErr = (string) ($res['message'] ?? 'Échec subscription_id');
        }

        $externalUserId = trim($externalUserId);
        if ($externalUserId !== '') {
            $res = self::sendCallNotification(array_merge($payloadBase, [
                'url' => '/admin.php',
            ]), [$externalUserId], '', $cfg);
            if (!empty($res['ok']) && (int) ($res['recipients'] ?? 0) > 0 && (string) ($res['id'] ?? '') !== '') {
                $res['message'] = 'Test envoyé au compte « ' . $externalUserId . ' ».';
                return $res;
            }
            $extErr = (string) ($res['message'] ?? 'Échec external_id');
        }

        $seg = self::createNotification($makeBody([
            'included_segments' => ['Subscribed Users'],
        ]), $cfg);
        if (!empty($seg['ok']) && (string) ($seg['id'] ?? '') !== '') {
            $n = (int) ($seg['recipients'] ?? 0);
            $seg['message'] = $n > 0
                ? ('Test envoyé à ' . $n . ' abonné(s).')
                : 'Requête acceptée mais 0 destinataire.';
            return $seg;
        }

        $bits = array_values(array_filter([
            $subErr !== '' ? ('Appareil : ' . $subErr) : '',
            $extErr !== '' ? ('Compte : ' . $extErr) : '',
            'Segment : ' . (string) ($seg['message'] ?? 'échec'),
            'Astuce : Réglage → Activer jusqu’à « jeton OK », puis retester.',
        ]));

        return [
            'ok' => false,
            'message' => implode(' — ', $bits),
            'raw' => $seg['raw'] ?? null,
        ];
    }
}
