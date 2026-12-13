<?php
/**
 * Boîtes de réception multi-réseaux (TikTok, Instagram, Messenger).
 * Stockage : generated/social-inbox/{platform}.json
 */
class PfSocialInbox
{
    /** @var list<string> */
    public const PLATFORMS = ['tiktok', 'instagram', 'messenger', 'telegram'];

    /** @param array<string,mixed>|null $cfg */
    public static function generatedDir($cfg = null): string
    {
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = rtrim((string) $cfg['paths']['generated'], '/\\');
        } else {
            $dir = dirname(__DIR__) . '/generated';
        }
        $inbox = $dir . '/social-inbox';
        if (!is_dir($inbox)) {
            @mkdir($inbox, 0755, true);
        }
        return $inbox;
    }

    public static function normalizePlatform(string $platform): string
    {
        $p = strtolower(trim($platform));
        return in_array($p, self::PLATFORMS, true) ? $p : '';
    }

    /** @param array<string,mixed>|null $cfg */
    public static function inboxPath(string $platform, $cfg = null): string
    {
        $p = self::normalizePlatform($platform);
        if ($p === '') {
            return '';
        }
        return self::generatedDir($cfg) . '/' . $p . '.json';
    }

    /** @param array<string,mixed>|null $cfg @return array{conversations:array<string,mixed>,messages:array<int,array<string,mixed>>} */
    public static function loadInbox(string $platform, $cfg = null): array
    {
        $path = self::inboxPath($platform, $cfg);
        if ($path === '' || !is_file($path)) {
            return ['conversations' => [], 'messages' => []];
        }
        $raw = @file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return ['conversations' => [], 'messages' => []];
        }
        return [
            'conversations' => isset($data['conversations']) && is_array($data['conversations']) ? $data['conversations'] : [],
            'messages' => isset($data['messages']) && is_array($data['messages']) ? $data['messages'] : [],
        ];
    }

    /** @param array{conversations?:array,messages?:array} $data @param array<string,mixed>|null $cfg */
    public static function saveInbox(string $platform, array $data, $cfg = null): bool
    {
        $path = self::inboxPath($platform, $cfg);
        if ($path === '') {
            return false;
        }
        $payload = [
            'platform' => self::normalizePlatform($platform),
            'conversations' => isset($data['conversations']) && is_array($data['conversations']) ? $data['conversations'] : [],
            'messages' => isset($data['messages']) && is_array($data['messages']) ? array_slice($data['messages'], -2000) : [],
            'updated_at' => date('c'),
        ];
        return (bool) @file_put_contents(
            $path,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /**
     * @param array<string,mixed> $msg
     * @param array<string,mixed>|null $cfg
     */
    public static function appendInboundMessage(string $platform, array $msg, $cfg = null): void
    {
        $msg['direction'] = 'in';
        self::upsertMessage($platform, $msg, $cfg);
    }

    /**
     * Ajoute ou ignore un message (idempotent par id).
     * @param array<string,mixed> $msg
     * @param array<string,mixed>|null $cfg
     */
    public static function upsertMessage(string $platform, array $msg, $cfg = null): void
    {
        $p = self::normalizePlatform($platform);
        if ($p === '') {
            return;
        }
        $peerId = trim((string) ($msg['peer_id'] ?? ($msg['from'] ?? '')));
        if ($peerId === '') {
            return;
        }
        $inbox = self::loadInbox($p, $cfg);
        $id = trim((string) ($msg['id'] ?? ('m_' . bin2hex(random_bytes(6)))));
        foreach ($inbox['messages'] as $existing) {
            if (is_array($existing) && (string) ($existing['id'] ?? '') === $id) {
                return;
            }
        }
        $body = trim((string) ($msg['body'] ?? ''));
        $type = trim((string) ($msg['type'] ?? 'text')) ?: 'text';
        $direction = strtolower(trim((string) ($msg['direction'] ?? 'in'))) === 'out' ? 'out' : 'in';
        $ts = (int) ($msg['timestamp'] ?? time());
        $row = [
            'id' => $id,
            'direction' => $direction,
            'peer_id' => $peerId,
            'from' => $peerId,
            'type' => $type,
            'body' => $body !== '' ? $body : ('[' . $type . ']'),
            'timestamp' => $ts,
            'created_at' => date('c', $ts > 0 ? $ts : time()),
        ];
        $inbox['messages'][] = $row;
        $conv = isset($inbox['conversations'][$peerId]) && is_array($inbox['conversations'][$peerId])
            ? $inbox['conversations'][$peerId] : [];
        $conv['peer_id'] = $peerId;
        $conv['name'] = trim((string) ($msg['name'] ?? ($conv['name'] ?? $peerId))) ?: $peerId;
        $conv['last_body'] = $row['body'];
        $conv['last_at'] = $row['created_at'];
        if ($direction === 'in') {
            $conv['unread'] = (int) ($conv['unread'] ?? 0) + 1;
        } else {
            $conv['unread'] = (int) ($conv['unread'] ?? 0);
        }
        $inbox['conversations'][$peerId] = $conv;
        self::saveInbox($p, $inbox, $cfg);
    }

    /** @param array<string,mixed>|null $cfg @return array<string,mixed> */
    public static function publicInbox(string $platform, $cfg = null, bool $sync = false, bool $force = false): array
    {
        $p = self::normalizePlatform($platform);
        if ($p === '') {
            return ['success' => false, 'message' => 'Plateforme inconnue.'];
        }

        $syncMeta = null;
        if ($p === 'tiktok' && $sync) {
            if (!class_exists('PfTikTok', false) && is_file(dirname(__DIR__) . '/includes/PfTikTok.php')) {
                require_once dirname(__DIR__) . '/includes/PfTikTok.php';
            }
            if (class_exists('PfTikTok', false) && self::isConnected('tiktok', $cfg)) {
                try {
                    $syncMeta = PfTikTok::syncMessagesToInbox($cfg, $force);
                } catch (Throwable $e) {
                    $syncMeta = [
                        'success' => false,
                        'imported' => 0,
                        'conversations' => 0,
                        'message' => $e->getMessage(),
                        'error' => $e->getMessage(),
                    ];
                }
            }
        }

        $inbox = self::loadInbox($p, $cfg);
        $convs = array_values($inbox['conversations']);
        usort($convs, static function ($a, $b) {
            return strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? ''));
        });
        $msgs = array_slice($inbox['messages'], -200);
        $connected = self::isConnected($p, $cfg);
        $out = [
            'success' => true,
            'platform' => $p,
            'connected' => $connected,
            'conversations' => $convs,
            'messages' => $msgs,
            'count' => count($convs),
            'unread_total' => array_sum(array_map(static function ($c) {
                return (int) ($c['unread'] ?? 0);
            }, $convs)),
        ];
        if (is_array($syncMeta)) {
            $out['sync'] = $syncMeta;
        }
        if ($p === 'tiktok' && $connected && count($convs) === 0) {
            $hint = 'Compte lié, mais aucune conversation locale.';
            if (class_exists('PfTikTok', false)) {
                $st = PfTikTok::publicStatus($cfg);
                if (empty($st['has_message_scopes']) || empty($st['messaging_api'])) {
                    $hint = 'Reconnectez TikTok (Intégrations) pour autoriser les messages privés (Business Messaging), puis cliquez Actualiser.';
                } elseif (!empty($syncMeta['error']) && stripos((string) $syncMeta['error'], 'invalid app') !== false) {
                    $hint = 'App TikTok sans Business Messaging (« Invalid app id »). Utilisez une app business-api.tiktok.com avec Messaging approuvé, puis reconnectez.';
                } elseif (!empty($syncMeta['error'])) {
                    $hint = (string) $syncMeta['message'];
                } elseif (!empty($st['last_sync_error'])) {
                    $hint = (string) $st['last_sync_error'];
                } else {
                    $hint = 'Aucune conversation sur 90 jours, ou webhook DM pas encore reçu. Vérifiez Intégrations → Webhook, puis Actualiser.';
                }
                $out['messaging_api'] = !empty($st['messaging_api']);
                $out['has_message_scopes'] = !empty($st['has_message_scopes']);
                $out['webhook_events_count'] = (int) ($st['webhook_events_count'] ?? 0);
            }
            $out['hint'] = $hint;
        }
        return $out;
    }

    /** @param array<string,mixed>|null $cfg */
    public static function isConnected(string $platform, $cfg = null): bool
    {
        $p = self::normalizePlatform($platform);
        if ($p === 'tiktok') {
            if (!class_exists('PfTikTok', false) && is_file(dirname(__DIR__) . '/includes/PfTikTok.php')) {
                require_once dirname(__DIR__) . '/includes/PfTikTok.php';
            }
            if (class_exists('PfTikTok', false)) {
                $st = PfTikTok::publicStatus($cfg);
                return !empty($st['connected']);
            }
            return false;
        }
        /* Unipile d’abord (Messenger / Instagram / Telegram liés via Unipile) */
        if (in_array($p, ['messenger', 'instagram', 'telegram'], true)) {
            if (!class_exists('PfUnipile', false) && is_file(__DIR__ . '/PfUnipile.php')) {
                require_once __DIR__ . '/PfUnipile.php';
            }
            if (class_exists('PfUnipile', false)) {
                $aid = PfUnipile::accountIdForType($p, $cfg);
                if ($aid !== '') {
                    return true;
                }
            }
        }
        if ($p === 'instagram') {
            if (!class_exists('PfInstagramMeta', false) && is_file(dirname(__DIR__) . '/includes/PfInstagramMeta.php')) {
                require_once dirname(__DIR__) . '/includes/PfInstagramMeta.php';
            }
            if (class_exists('PfInstagramMeta', false)) {
                $st = PfInstagramMeta::publicStatus($cfg);
                return !empty($st['connected']);
            }
            return false;
        }
        if ($p === 'messenger') {
            if (!class_exists('PfInstagramMeta', false) && is_file(dirname(__DIR__) . '/includes/PfInstagramMeta.php')) {
                require_once dirname(__DIR__) . '/includes/PfInstagramMeta.php';
            }
            if (class_exists('PfInstagramMeta', false)) {
                $st = PfInstagramMeta::publicStatus($cfg);
                return !empty($st['connected']) && trim((string) ($st['page_id'] ?? '')) !== '';
            }
            return false;
        }
        return false;
    }

    /**
     * Convertit un événement webhook TikTok (im_receive_msg / im_send_msg) en message inbox.
     * @param array<string,mixed> $payload
     * @param array<string,mixed>|null $cfg
     */
    public static function ingestTikTokWebhook(array $payload, $cfg = null): int
    {
        $event = strtolower(trim((string) ($payload['event'] ?? '')));
        if ($event === '' || strpos($event, 'im') === false) {
            return 0;
        }
        if ($event === 'im_mark_read_msg') {
            return 0;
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
        $peer = trim((string) ($content['conversation_id'] ?? ''));
        if ($peer === '') {
            $peer = trim((string) (
                $content['from_user']['id']
                ?? ($content['from_user_id'] ?? ($payload['from_user_id'] ?? ($payload['sender_id'] ?? '')))
            ));
        }
        if ($peer === '' || ($businessId !== '' && $peer === $businessId && empty($content['conversation_id']))) {
            /* Évite d’utiliser l’openid business comme conversation */
            $peer = trim((string) ($content['conversation_id'] ?? ''));
        }
        if ($peer === '') {
            return 0;
        }

        $msgType = strtolower(trim((string) ($content['type'] ?? ($content['message_type'] ?? 'text'))));
        $body = '';
        if (isset($content['text']) && is_array($content['text'])) {
            $body = trim((string) ($content['text']['body'] ?? ''));
        } elseif (isset($content['text']) && is_string($content['text'])) {
            $body = trim($content['text']);
        }
        if ($body === '') {
            $body = trim((string) ($content['body'] ?? ($content['msg'] ?? '')));
        }
        if ($body === '') {
            if ($msgType === 'image' || !empty($content['image'])) {
                $body = '[image]';
            } elseif ($msgType === 'share_post' || !empty($content['share_post'])) {
                $body = '[publication TikTok]';
            } elseif ($msgType === 'sticker' || !empty($content['sticker'])) {
                $body = '[sticker]';
            } else {
                $body = '[' . ($event !== '' ? $event : 'message') . ']';
            }
        }

        $fromRole = strtoupper((string) ($content['from_user']['role'] ?? ''));
        $fromId = trim((string) ($content['from_user']['id'] ?? ($content['from'] ?? '')));
        $direction = 'in';
        if ($event === 'im_send_msg' || $fromRole === 'BUSINESS_ACCOUNT' || ($businessId !== '' && $fromId === $businessId)) {
            $direction = 'out';
        }

        $name = trim((string) (
            $content['from_user']['display_name']
            ?? ($content['display_name'] ?? ($payload['display_name'] ?? ($payload['nickname'] ?? '')))
        ));
        if ($name === '' || $direction === 'out') {
            $name = $name !== '' ? $name : $peer;
        }

        $ts = (int) ($content['timestamp'] ?? ($payload['create_time'] ?? time()));
        if ($ts > 2000000000000) {
            $ts = (int) floor($ts / 1000);
        }

        $msgId = trim((string) (
            $content['message_id']
            ?? ($content['server_message_id'] ?? ($payload['msg_id'] ?? ($payload['message_id'] ?? '')))
        ));
        if ($msgId === '') {
            $msgId = 'tt_' . md5($peer . $body . (string) $ts . $event);
        }

        self::upsertMessage('tiktok', [
            'id' => $msgId,
            'peer_id' => $peer,
            'name' => $name,
            'body' => $body,
            'type' => $msgType !== '' ? $msgType : 'text',
            'direction' => $direction,
            'timestamp' => $ts > 0 ? $ts : time(),
        ], $cfg);

        if ($direction === 'in' && is_file(__DIR__ . '/PfUnipile.php')) {
            require_once __DIR__ . '/PfUnipile.php';
            try {
                $isAudio = in_array(strtolower($msgType), ['audio', 'voice', 'ptt'], true)
                    || stripos($body, '[audio') !== false
                    || strcasecmp($body, 'Message vocal') === 0;
                $isImage = in_array(strtolower($msgType), ['image', 'photo', 'sticker'], true)
                    || strcasecmp($body, 'Image') === 0
                    || strcasecmp($body, 'Photo') === 0
                    || stripos($body, '[image') !== false
                    || stripos($body, '[publication') !== false;
                PfUnipile::notifyInboundAdmin($peer, '', $name, $body, false, $cfg, [
                    'channel' => 'tiktok',
                    'inbound_voice' => $isAudio,
                    'inbound_image' => $isImage,
                ]);
            } catch (Throwable $e) {
                /* ignore push errors */
            }
        }
        return 1;
    }

    /**
     * Webhook Meta (Instagram DM / Messenger Page).
     * @param array<string,mixed> $payload
     * @param array<string,mixed>|null $cfg
     */
    public static function ingestMetaMessagingWebhook(array $payload, $cfg = null): int
    {
        $n = 0;
        $object = strtolower(trim((string) ($payload['object'] ?? '')));
        $entries = isset($payload['entry']) && is_array($payload['entry']) ? $payload['entry'] : [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $messaging = isset($entry['messaging']) && is_array($entry['messaging']) ? $entry['messaging'] : [];
            foreach ($messaging as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $sender = isset($m['sender']['id']) ? (string) $m['sender']['id'] : '';
                $msg = isset($m['message']) && is_array($m['message']) ? $m['message'] : [];
                if ($sender === '' || !$msg || !empty($msg['is_echo'])) {
                    continue;
                }
                $body = trim((string) ($msg['text'] ?? ''));
                if ($body === '' && !empty($msg['attachments'])) {
                    $body = '[pièce jointe]';
                }
                $platform = ($object === 'instagram') ? 'instagram' : 'messenger';
                self::appendInboundMessage($platform, [
                    'id' => (string) ($msg['mid'] ?? ('fb_' . bin2hex(random_bytes(4)))),
                    'peer_id' => $sender,
                    'name' => $sender,
                    'body' => $body !== '' ? $body : '[message]',
                    'type' => 'text',
                    'timestamp' => (int) (($m['timestamp'] ?? time() * 1000) / 1000),
                ], $cfg);
                $n++;
            }
            $changes = isset($entry['changes']) && is_array($entry['changes']) ? $entry['changes'] : [];
            foreach ($changes as $change) {
                if (!is_array($change)) {
                    continue;
                }
                $field = (string) ($change['field'] ?? '');
                if ($field !== 'messages' && $field !== 'messaging') {
                    continue;
                }
                $value = isset($change['value']) && is_array($change['value']) ? $change['value'] : [];
                $messages = isset($value['messages']) && is_array($value['messages']) ? $value['messages'] : [];
                foreach ($messages as $im) {
                    if (!is_array($im)) {
                        continue;
                    }
                    $from = (string) ($im['from']['id'] ?? ($im['from'] ?? ''));
                    $body = trim((string) ($im['message']['text'] ?? ($im['text']['body'] ?? ($im['text'] ?? ''))));
                    if ($from === '') {
                        continue;
                    }
                    self::appendInboundMessage('instagram', [
                        'id' => (string) ($im['id'] ?? ('ig_' . bin2hex(random_bytes(4)))),
                        'peer_id' => $from,
                        'name' => (string) ($im['from']['username'] ?? ($im['from']['name'] ?? $from)),
                        'body' => $body !== '' ? $body : '[message Instagram]',
                        'type' => 'text',
                        'timestamp' => (int) ($im['timestamp'] ?? time()),
                    ], $cfg);
                    $n++;
                }
            }
        }
        return $n;
    }

    /** @param array<string,mixed>|null $cfg */
    public static function markRead(string $platform, string $peerId, $cfg = null): void
    {
        $p = self::normalizePlatform($platform);
        $peerId = trim($peerId);
        if ($p === '' || $peerId === '') {
            return;
        }
        $inbox = self::loadInbox($p, $cfg);
        if (!isset($inbox['conversations'][$peerId]) || !is_array($inbox['conversations'][$peerId])) {
            return;
        }
        $inbox['conversations'][$peerId]['unread'] = 0;
        self::saveInbox($p, $inbox, $cfg);
    }
}
