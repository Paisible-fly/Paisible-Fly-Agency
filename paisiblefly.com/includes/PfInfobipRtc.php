<?php
/**
 * Infobip RTC (WebRTC) — génération de tokens pour client / agent.
 * Réutilise les identifiants déjà stockés par PfInfobip (generated/infobip.json).
 *
 * Doc : POST https://{baseUrl}/webrtc/1/token
 * Auth : Authorization: App {apiKey}
 * Scopes API Key : webrtc:manage , webrtc:identity:manage
 */
declare(strict_types=1);

require_once __DIR__ . '/PfInfobip.php';

class PfInfobipRtc
{
    public const ROLE_CLIENT = 'client';
    public const ROLE_AGENT = 'agent';
    public const DEFAULT_TTL = 43200; /* 12 h */

    /**
     * Identité Infobip stable (lettres, chiffres, _ - uniquement).
     */
    public static function sanitizeIdentity(string $raw, string $prefix = 'pf'): string
    {
        $raw = trim($raw);
        $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', $prefix) ?: 'pf';
        /* Évite pf_client_pf_client_… si l’identité est déjà préfixée. */
        $pre = $prefix . '_';
        if (stripos($raw, $pre) === 0) {
            $raw = substr($raw, strlen($pre));
        }
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $raw) ?? '';
        if ($clean === '') {
            $clean = 'anon' . substr(md5((string) microtime(true)), 0, 10);
        }
        if (strlen($clean) > 48) {
            $clean = substr($clean, 0, 48);
        }
        return $pre . $clean;
    }

    public static function clientIdentity(string $visitorId): string
    {
        return self::sanitizeIdentity($visitorId, 'pf_client');
    }

    public static function agentIdentity(string $agentId): string
    {
        return self::sanitizeIdentity($agentId !== '' ? $agentId : 'agent', 'pf_agent');
    }

    /**
     * @param array<string,mixed>|null $cfg
     * @return array{ready:bool,configured:bool,base_url:string,api_key_set:bool,message:string}
     */
    public static function status($cfg = null): array
    {
        $d = PfInfobip::load($cfg);
        $base = PfInfobip::normalizeBaseUrl((string) ($d['base_url'] ?? ''));
        $key = trim((string) ($d['api_key'] ?? ''));
        $ok = ($base !== '' && $key !== '');
        return [
            'ready' => $ok,
            'configured' => $ok,
            'base_url' => $base,
            'api_key_set' => $key !== '',
            'message' => $ok
                ? 'Identifiants Infobip présents — prêt à générer des tokens RTC de test.'
                : 'Configurez Base URL + API Key dans Admin → API → Infobip (comme pour les SMS).',
        ];
    }

    /**
     * Génère un token WebRTC Infobip pour une identité.
     *
     * @param array{identity?:string,displayName?:string,timeToLive?:int,role?:string}|array $opts
     * @param array<string,mixed>|null $cfg
     * @return array{success:bool,token?:string,expirationTime?:string,identity?:string,displayName?:string,role?:string,base_url?:string,message?:string,http_code?:int,raw?:mixed}
     */
    public static function generateToken(array $opts = [], $cfg = null): array
    {
        $d = PfInfobip::load($cfg);
        $base = PfInfobip::normalizeBaseUrl((string) ($d['base_url'] ?? ''));
        $key = trim((string) ($d['api_key'] ?? ''));
        if ($base === '' || $key === '') {
            return [
                'success' => false,
                'message' => 'Infobip non configuré. Admin → API → Infobip : Base URL + API Key.',
            ];
        }

        $role = strtolower(trim((string) ($opts['role'] ?? self::ROLE_CLIENT)));
        if ($role !== self::ROLE_AGENT) {
            $role = self::ROLE_CLIENT;
        }

        $identity = trim((string) ($opts['identity'] ?? ''));
        if ($identity === '') {
            $identity = $role === self::ROLE_AGENT
                ? self::agentIdentity('test')
                : self::clientIdentity('test');
        } else {
            $identity = self::sanitizeIdentity($identity, $role === self::ROLE_AGENT ? 'pf_agent' : 'pf_client');
        }

        $display = trim((string) ($opts['displayName'] ?? ''));
        if ($display === '') {
            $display = $role === self::ROLE_AGENT ? 'Conseiller Paisible Fly' : 'Client Paisible Fly';
        }
        if (function_exists('mb_substr')) {
            $display = mb_substr($display, 0, 80, 'UTF-8');
        } else {
            $display = substr($display, 0, 80);
        }

        $ttl = (int) ($opts['timeToLive'] ?? self::DEFAULT_TTL);
        if ($ttl < 60) {
            $ttl = 60;
        }
        if ($ttl > 86400) {
            $ttl = 86400;
        }

        $payload = [
            'identity' => $identity,
            'displayName' => $display,
            'timeToLive' => $ttl,
        ];

        try {
            $res = self::httpPostJson('https://' . $base . '/webrtc/1/token', $key, $payload);
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => self::friendlyTokenError($e->getMessage()),
                'identity' => $identity,
                'role' => $role,
                'base_url' => $base,
            ];
        }

        $code = (int) ($res['http_code'] ?? 0);
        $json = is_array($res['json'] ?? null) ? $res['json'] : [];
        $token = trim((string) ($json['token'] ?? ''));
        if ($code < 200 || $code >= 300 || $token === '') {
            return [
                'success' => false,
                'http_code' => $code,
                'message' => self::friendlyTokenError(
                    'HTTP ' . $code . ' — ' . (string) ($res['body'] ?? json_encode($json, JSON_UNESCAPED_UNICODE))
                ),
                'identity' => $identity,
                'role' => $role,
                'base_url' => $base,
                'raw' => $json,
            ];
        }

        return [
            'success' => true,
            'token' => $token,
            'expirationTime' => (string) ($json['expirationTime'] ?? ''),
            'identity' => $identity,
            'displayName' => $display,
            'role' => $role,
            'base_url' => $base,
            'timeToLive' => $ttl,
            'message' => 'Token RTC généré.',
        ];
    }

    /**
     * Pair client + agent pour un test d’appel (étape 1 / diagnostics).
     *
     * @param array<string,mixed>|null $cfg
     * @return array{success:bool,client?:array,agent?:array,message?:string}
     */
    public static function generateTestPair(
        string $visitorId = 'demo_visitor',
        string $agentId = 'demo_agent',
        string $clientName = 'Client test',
        string $agentName = 'Agent test',
        $cfg = null
    ): array {
        $client = self::generateToken([
            'role' => self::ROLE_CLIENT,
            'identity' => self::clientIdentity($visitorId),
            'displayName' => $clientName,
            'timeToLive' => 3600,
        ], $cfg);
        if (empty($client['success'])) {
            return [
                'success' => false,
                'message' => (string) ($client['message'] ?? 'Échec token client.'),
                'client' => $client,
            ];
        }
        $agent = self::generateToken([
            'role' => self::ROLE_AGENT,
            'identity' => self::agentIdentity($agentId),
            'displayName' => $agentName,
            'timeToLive' => 3600,
        ], $cfg);
        if (empty($agent['success'])) {
            return [
                'success' => false,
                'message' => (string) ($agent['message'] ?? 'Échec token agent.'),
                'client' => $client,
                'agent' => $agent,
            ];
        }
        return [
            'success' => true,
            'message' => 'Paire de tokens client + agent prête (sandbox / test).',
            'client' => $client,
            'agent' => $agent,
            'next' => 'Étape 2 : brancher le SDK JS Infobip RTC côté assistance.php / admin.',
        ];
    }

    private static function friendlyTokenError(string $raw): string
    {
        $low = strtolower($raw);
        if (strpos($low, '403') !== false || strpos($low, 'forbidden') !== false) {
            return 'Accès refusé (403) : ajoutez les scopes webrtc:manage et webrtc:identity:manage '
                . 'sur la clé API (portail Infobip → Developer Tools → API Keys), puis réessayez.';
        }
        if (strpos($low, '401') !== false || strpos($low, 'unauthorized') !== false) {
            return 'Clé API invalide (401). Vérifiez Admin → API → Infobip.';
        }
        if (strpos($low, '404') !== false) {
            return 'Endpoint WebRTC introuvable (404). Vérifiez la Base URL Infobip et que WebRTC / Calls est activé sur le compte.';
        }
        $short = trim(preg_replace('/\s+/', ' ', $raw) ?? $raw);
        if (strlen($short) > 220) {
            $short = substr($short, 0, 217) . '…';
        }
        return 'Échec token RTC' . ($short !== '' ? (' : ' . $short) : '.');
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{http_code:int,json:?array,body:string}
     */
    private static function httpPostJson(string $url, string $apiKey, array $payload): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL requis.');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('cURL indisponible.');
        }
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: App ' . $apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_TIMEOUT => 30,
        ]);
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($resp === false) {
            throw new RuntimeException('Erreur réseau : ' . ($err !== '' ? $err : 'inconnu'));
        }
        $json = json_decode((string) $resp, true);
        return [
            'http_code' => $code,
            'json' => is_array($json) ? $json : null,
            'body' => (string) $resp,
        ];
    }
}
