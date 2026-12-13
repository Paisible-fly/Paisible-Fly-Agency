<?php
/**
 * Infobip WhatsApp — réception inbound (Étape A).
 * Inbox : generated/infobip-whatsapp-inbox.json
 * Config webhook : generated/infobip-whatsapp.json (secret)
 * Réutilise PfInfobip (base_url + api_key) pour le statut « prêt ».
 * Pas de Keyna / pas d’envoi sortant dans cette étape.
 */
declare(strict_types=1);

require_once __DIR__ . '/PfInfobip.php';

class PfInfobipWhatsApp
{
    public static function generatedDir($cfg = null): string
    {
        return PfInfobip::generatedDir($cfg);
    }

    public static function configPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/infobip-whatsapp.json';
    }

    public static function inboxPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/infobip-whatsapp-inbox.json';
    }

    /**
     * @return array{webhook_secret:string,updated_at:string}
     */
    public static function loadConfig($cfg = null): array
    {
        $defaults = [
            'webhook_secret' => '',
            'updated_at' => '',
        ];
        $path = self::configPath($cfg);
        if (!is_file($path)) {
            return $defaults;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return $defaults;
        }
        return array_merge($defaults, $raw);
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function saveConfig(array $data, $cfg = null): bool
    {
        $dir = self::generatedDir($cfg);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $data['updated_at'] = date('c');
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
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

    public static function regenerateSecret($cfg = null): string
    {
        try {
            $sec = bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            $sec = substr(md5((string) microtime(true) . 'ibwa'), 0, 32);
        }
        $c = self::loadConfig($cfg);
        $c['webhook_secret'] = $sec;
        self::saveConfig($c, $cfg);
        return $sec;
    }

    public static function webhookUrl($cfg = null): string
    {
        $host = '';
        if (!empty($_SERVER['HTTP_HOST'])) {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
            $host = ($https ? 'https://' : 'http://') . (string) $_SERVER['HTTP_HOST'];
        }
        if ($host === '') {
            $host = 'https://paisiblefly.com';
        }
        $secret = self::ensureSecret($cfg);
        return rtrim($host, '/') . '/infobip-whatsapp-webhook.php?secret=' . rawurlencode($secret);
    }

    /**
     * @return array{conversations:array<string,array>,messages:list<array>,updated_at:string}
     */
    public static function loadInbox($cfg = null): array
    {
        $defaults = [
            'conversations' => [],
            'messages' => [],
            'updated_at' => '',
        ];
        $path = self::inboxPath($cfg);
        if (!is_file($path)) {
            return $defaults;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return $defaults;
        }
        if (!isset($raw['conversations']) || !is_array($raw['conversations'])) {
            $raw['conversations'] = [];
        }
        if (!isset($raw['messages']) || !is_array($raw['messages'])) {
            $raw['messages'] = [];
        }
        return array_merge($defaults, $raw);
    }

    /**
     * @param array{conversations?:array,messages?:array} $inbox
     */
    public static function saveInbox(array $inbox, $cfg = null): bool
    {
        $msgs = isset($inbox['messages']) && is_array($inbox['messages']) ? $inbox['messages'] : [];
        if (count($msgs) > 2000) {
            $msgs = array_slice($msgs, -2000);
        }
        $inbox['messages'] = $msgs;
        $inbox['updated_at'] = date('c');
        $dir = self::generatedDir($cfg);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $json = json_encode($inbox, JSON_UNESCAPED_UNICODE);
        return $json !== false
            && @file_put_contents(self::inboxPath($cfg), $json, LOCK_EX) !== false;
    }

    public static function normalizeWaId(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        /* BSUID style (AR.123…) — conserver tel quel */
        if (preg_match('/^[A-Za-z]{2}\./', $raw)) {
            return $raw;
        }
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        return $digits !== '' ? $digits : $raw;
    }

    /**
     * @param array<string,mixed> $msg
     */
    public static function appendInboundMessage(array $msg, $cfg = null): void
    {
        $inbox = self::loadInbox($cfg);
        $waId = self::normalizeWaId((string) ($msg['from'] ?? ''));
        if ($waId === '') {
            return;
        }
        $id = trim((string) ($msg['id'] ?? ''));
        if ($id === '') {
            try {
                $id = 'ib_' . bin2hex(random_bytes(8));
            } catch (Throwable $e) {
                $id = 'ib_' . uniqid('', true);
            }
        }
        foreach ($inbox['messages'] as $existing) {
            if (is_array($existing) && (string) ($existing['id'] ?? '') === $id) {
                return;
            }
        }
        $row = [
            'id' => $id,
            'direction' => 'in',
            'from' => $waId,
            'to' => self::normalizeWaId((string) ($msg['to'] ?? '')),
            'type' => strtolower((string) ($msg['type'] ?? 'text')),
            'body' => (string) ($msg['body'] ?? ''),
            'timestamp' => (int) ($msg['timestamp'] ?? time()),
            'created_at' => date('c'),
            'provider' => 'infobip',
            'raw_type' => (string) ($msg['raw_type'] ?? ''),
        ];
        $inbox['messages'][] = $row;
        $conv = isset($inbox['conversations'][$waId]) && is_array($inbox['conversations'][$waId])
            ? $inbox['conversations'][$waId]
            : [];
        $conv['wa_id'] = $waId;
        $conv['name'] = trim((string) ($msg['name'] ?? '')) !== ''
            ? trim((string) $msg['name'])
            : (string) ($conv['name'] ?? $waId);
        $conv['last_body'] = $row['body'] !== '' ? $row['body'] : ('[' . $row['type'] . ']');
        $conv['last_at'] = $row['created_at'];
        $conv['unread'] = (int) ($conv['unread'] ?? 0) + 1;
        $conv['provider'] = 'infobip';
        $inbox['conversations'][$waId] = $conv;
        self::saveInbox($inbox, $cfg);
    }

    public static function markRead(string $waId, $cfg = null): void
    {
        $waId = self::normalizeWaId($waId);
        if ($waId === '') {
            return;
        }
        $inbox = self::loadInbox($cfg);
        if (!isset($inbox['conversations'][$waId]) || !is_array($inbox['conversations'][$waId])) {
            return;
        }
        $inbox['conversations'][$waId]['unread'] = 0;
        self::saveInbox($inbox, $cfg);
    }

    /** @return array{success:bool,conversations:list,messages:list,count:int} */
    public static function publicInbox($cfg = null): array
    {
        $inbox = self::loadInbox($cfg);
        $convs = array_values($inbox['conversations']);
        usort($convs, static function ($a, $b) {
            return strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? ''));
        });
        return [
            'success' => true,
            'conversations' => $convs,
            'messages' => array_slice($inbox['messages'], -200),
            'count' => count($convs),
        ];
    }

    /**
     * @return array{success:bool,ready:bool,webhook_url:string,webhook_secret_hint:string,api_configured:bool,inbox?:array,message?:string}
     */
    public static function publicStatus($cfg = null, bool $withInbox = true): array
    {
        $ib = PfInfobip::publicStatus($cfg, false);
        $secret = self::ensureSecret($cfg);
        $hint = strlen($secret) > 10
            ? (substr($secret, 0, 6) . '…' . substr($secret, -4))
            : '********';
        $out = [
            'success' => true,
            'ready' => !empty($ib['configured']),
            'api_configured' => !empty($ib['configured']),
            'webhook_url' => self::webhookUrl($cfg),
            'webhook_secret_hint' => $hint,
            'message' => !empty($ib['configured'])
                ? 'Webhook Infobip WhatsApp prêt. Collez l’URL dans le portail Infobip (notify URL).'
                : 'Configurez d’abord Base URL + API Key Infobip (Admin → API → Infobip).',
        ];
        if ($withInbox) {
            $out['inbox'] = self::publicInbox($cfg);
        }
        return $out;
    }

    /**
     * Extrait un libellé lisible depuis le bloc message Infobip.
     * @param array<string,mixed> $message
     * @return array{type:string,body:string}
     */
    public static function extractBody(array $message): array
    {
        $type = strtoupper((string) ($message['type'] ?? 'TEXT'));
        $body = '';
        switch ($type) {
            case 'TEXT':
                $body = (string) ($message['text'] ?? '');
                break;
            case 'IMAGE':
                $cap = (string) ($message['caption'] ?? '');
                $body = $cap !== '' ? ('[image] ' . $cap) : '[image]';
                break;
            case 'DOCUMENT':
                $cap = (string) ($message['caption'] ?? $message['filename'] ?? '');
                $body = $cap !== '' ? ('[document] ' . $cap) : '[document]';
                break;
            case 'AUDIO':
            case 'VOICE':
                $body = '[audio]';
                break;
            case 'VIDEO':
                $cap = (string) ($message['caption'] ?? '');
                $body = $cap !== '' ? ('[vidéo] ' . $cap) : '[vidéo]';
                break;
            case 'LOCATION':
                $lat = (string) ($message['latitude'] ?? '');
                $lng = (string) ($message['longitude'] ?? '');
                $addr = (string) ($message['address'] ?? $message['name'] ?? '');
                $body = $addr !== ''
                    ? ('[localisation] ' . $addr)
                    : ('[localisation] ' . $lat . ',' . $lng);
                break;
            case 'BUTTON':
            case 'INTERACTIVE_BUTTON_REPLY':
                $body = (string) ($message['text'] ?? $message['payload'] ?? $message['title'] ?? '[bouton]');
                break;
            case 'INTERACTIVE_LIST_REPLY':
                $body = (string) ($message['title'] ?? $message['description'] ?? '[liste]');
                break;
            case 'CONTACT':
                $body = '[contact]';
                break;
            case 'STICKER':
                $body = '[sticker]';
                break;
            default:
                $body = '[' . strtolower($type) . ']';
                if (!empty($message['text'])) {
                    $body .= ' ' . (string) $message['text'];
                }
                break;
        }
        return [
            'type' => strtolower($type),
            'body' => trim($body),
        ];
    }

    /**
     * Parse payload webhook Infobip WhatsApp inbound.
     * @param array<string,mixed> $payload
     * @return int nombre de messages ajoutés
     */
    public static function ingestWebhook(array $payload, $cfg = null): int
    {
        $n = 0;
        $results = [];
        if (isset($payload['results']) && is_array($payload['results'])) {
            $results = $payload['results'];
        } elseif (isset($payload['messageId']) || isset($payload['from'])) {
            /* un seul résultat à la racine (rare) */
            $results = [$payload];
        }
        foreach ($results as $row) {
            if (!is_array($row)) {
                continue;
            }
            $integration = strtoupper((string) ($row['integrationType'] ?? 'WHATSAPP'));
            if ($integration !== '' && $integration !== 'WHATSAPP') {
                continue;
            }
            $from = (string) ($row['from'] ?? '');
            $to = (string) ($row['to'] ?? '');
            $id = (string) ($row['messageId'] ?? $row['message_id'] ?? '');
            $contact = isset($row['contact']) && is_array($row['contact']) ? $row['contact'] : [];
            $name = trim((string) ($contact['name'] ?? $contact['username'] ?? ''));
            $message = isset($row['message']) && is_array($row['message']) ? $row['message'] : [];
            $parsed = self::extractBody($message);
            $receivedAt = (string) ($row['receivedAt'] ?? '');
            $ts = time();
            if ($receivedAt !== '') {
                $parsedTs = strtotime($receivedAt);
                if ($parsedTs !== false) {
                    $ts = $parsedTs;
                }
            }
            if ($from === '') {
                continue;
            }
            self::appendInboundMessage([
                'id' => $id,
                'from' => $from,
                'to' => $to,
                'type' => $parsed['type'],
                'body' => $parsed['body'],
                'name' => $name,
                'timestamp' => $ts,
                'raw_type' => (string) ($message['type'] ?? ''),
            ], $cfg);
            $n++;
        }
        return $n;
    }

    /**
     * Injection de test (admin) — simule un message client.
     * @return array{success:bool,message:string,inbox?:array}
     */
    public static function simulateInbound(
        string $from,
        string $text,
        string $name = '',
        $cfg = null
    ): array {
        $from = self::normalizeWaId($from);
        $text = trim($text);
        if ($from === '' || $text === '') {
            return ['success' => false, 'message' => 'Numéro et texte requis.'];
        }
        self::appendInboundMessage([
            'id' => 'sim_' . bin2hex(random_bytes(6)),
            'from' => $from,
            'to' => 'infobip',
            'type' => 'text',
            'body' => $text,
            'name' => $name !== '' ? $name : ('Client ' . $from),
            'timestamp' => time(),
            'raw_type' => 'TEXT',
        ], $cfg);
        return [
            'success' => true,
            'message' => 'Message de test ajouté à l’inbox Infobip WhatsApp.',
            'inbox' => self::publicInbox($cfg),
        ];
    }

    public static function log(string $line, $cfg = null): void
    {
        $dir = self::generatedDir($cfg);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            $dir . '/infobip-whatsapp-webhook-log.txt',
            date('c') . ' ' . $line . "\n",
            FILE_APPEND | LOCK_EX
        );
    }
}
