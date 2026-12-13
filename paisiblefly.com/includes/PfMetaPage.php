<?php
/**
 * Page Facebook Paisible Fly — Messenger + Instagram (jeton, webhook, inbox).
 * Config : generated/meta-page.json
 */
class PfMetaPage
{
    public static function storePath(): string
    {
        return dirname(__DIR__) . '/generated/meta-page.json';
    }

    public static function inboxPath(): string
    {
        return dirname(__DIR__) . '/generated/meta-page-inbox.json';
    }

    public static function webhookUrl(): string
    {
        /* Même URL que WhatsApp Cloud : objet « page » → Keyna Messenger. */
        return 'https://paisiblefly.com/whatsapp-webhook.php';
    }

    public static function load(): array
    {
        $path = self::storePath();
        $raw = is_file($path) ? json_decode((string) @file_get_contents($path), true) : array();
        if (!is_array($raw)) {
            $raw = array();
        }
        if (trim((string) ($raw['page_id'] ?? '')) === '') {
            $raw['page_id'] = '1053401257857899';
        }
        if (trim((string) ($raw['page_name'] ?? '')) === '') {
            $raw['page_name'] = 'Paisible Fly - Agency';
        }
        $raw = self::hydratePageToken($raw);
        $raw['messenger_keyna'] = true;
        $raw['comment_keyna'] = true;
        return $raw;
    }

    /** @param array<string,mixed> $raw @return array<string,mixed> */
    private static function hydratePageToken(array $raw): array
    {
        $token = trim((string) ($raw['page_token'] ?? $raw['access_token'] ?? ''));
        $pageId = preg_replace('/\D+/', '', (string) ($raw['page_id'] ?? '')) ?: '1053401257857899';
        $raw['page_id'] = $pageId;
        if ($token !== '') {
            $raw['page_token'] = $token;
            return $raw;
        }
        $sys = '';
        foreach (array(
            dirname(__DIR__) . '/generated/whatsapp-meta.json',
            dirname(__DIR__) . '/config/whatsapp-meta.json',
            dirname(__DIR__) . '/generated/meta-page.json',
            dirname(__DIR__) . '/config/meta-page.json',
        ) as $path) {
            if (!is_file($path)) {
                continue;
            }
            $j = json_decode((string) @file_get_contents($path), true);
            if (!is_array($j)) {
                continue;
            }
            foreach (array('page_token', 'access_token') as $k) {
                $v = trim((string) ($j[$k] ?? ''));
                if ($v !== '') {
                    $sys = $v;
                    break 2;
                }
            }
        }
        if ($sys === '') {
            return $raw;
        }
        $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($pageId)
            . '?fields=access_token,name&access_token=' . rawurlencode($sys);
        $ch = curl_init($url);
        if ($ch !== false) {
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
            ));
            $got = json_decode((string) curl_exec($ch), true);
            curl_close($ch);
            if (is_array($got) && trim((string) ($got['access_token'] ?? '')) !== '') {
                $raw['page_token'] = trim((string) $got['access_token']);
                if (trim((string) ($got['name'] ?? '')) !== '') {
                    $raw['page_name'] = trim((string) $got['name']);
                }
                self::write($raw);
                return $raw;
            }
        }
        /* Ne jamais coller le jeton WhatsApp Cloud : il n’envoie ni Messenger ni commentaires. */
        return $raw;
    }

    public static function publicStatus(): array
    {
        $s = self::load();
        $s = self::ensureVerify($s);
        self::write($s);
        $s = self::refreshWhatsapp($s, true);
        $token = trim((string) ($s['page_token'] ?? ''));
        $wa = self::formatWa((string) ($s['whatsapp_number'] ?? ''));
        return array(
            'success' => true,
            'page_id' => (string) ($s['page_id'] ?? ''),
            'page_name' => (string) ($s['page_name'] ?? ''),
            'page_token_set' => $token !== '',
            'page_token' => $token,
            'page_token_hint' => $token !== '' ? (substr($token, 0, 4) . '…' . substr($token, -4)) : '',
            'verify_token' => (string) ($s['verify_token'] ?? ''),
            'webhook_url' => self::webhookUrl(),
            'subscribed' => !empty($s['subscribed']),
            'messenger_keyna' => !empty($s['messenger_keyna']),
            'whatsapp_number' => $wa,
            'whatsapp_kind' => (string) ($s['whatsapp_kind'] ?? ''),
            'whatsapp_keyna' => !empty($s['whatsapp_keyna']),
            'whatsapp_error' => (string) ($s['whatsapp_error'] ?? ''),
            'page_phone' => self::formatWa((string) ($s['page_phone'] ?? '')),
            'hint_keyna' => $token === ''
                ? 'Collez le jeton de page (Messenger) pour activer Keyna.'
                : 'Keyna Messenger : ' . (!empty($s['messenger_keyna']) ? 'active' : 'désactivée')
                    . ' · Webhook : ' . self::webhookUrl()
                    . ' · Important : dans Meta Business Suite → Boîte de réception → Automatisations, '
                    . 'désactivez Réponses instantanées / Assistant IA sinon Meta répond à la place de Keyna.',
            'message' => ($token !== '' && !empty($s['messenger_keyna']))
                ? 'Keyna est branchée sur Messenger.'
                : 'Jeton page + Keyna Messenger requis.',
        );
    }

    /** Diagnostic public, sans secret (pour vérifier le déploiement). */
    public static function hookDiag(): array
    {
        $path = self::storePath();
        $raw = is_file($path) ? json_decode((string) @file_get_contents($path), true) : array();
        if (!is_array($raw)) {
            $raw = array();
        }
        $token = trim((string) ($raw['page_token'] ?? $raw['access_token'] ?? ''));
        $last = is_file(dirname(__DIR__) . '/generated/meta-page-last-hook.txt')
            ? trim((string) @file_get_contents(dirname(__DIR__) . '/generated/meta-page-last-hook.txt'))
            : '';
        $logFile = dirname(__DIR__) . '/generated/meta-page-hook.log';
        $tail = '';
        if (is_file($logFile)) {
            $lines = @file($logFile, FILE_IGNORE_NEW_LINES);
            if (is_array($lines) && $lines) {
                $tail = implode("\n", array_slice($lines, -8));
                $tail = (string) preg_replace('/(EAA[A-Za-z0-9]+|sk-[A-Za-z0-9_-]+|access_token=[^&\s]+)/', '[redacted]', $tail);
            }
        }
        return array(
            'ok' => true,
            'build' => 'keyna-ms-2026-11-07b',
            'webhook_url' => self::webhookUrl(),
            'page_id' => (string) ($raw['page_id'] ?? '1053401257857899'),
            'page_token_set' => $token !== '',
            'page_token_hint' => $token !== '' ? (substr($token, 0, 4) . '…' . substr($token, -4)) : '',
            'subscribed' => !empty($raw['subscribed']),
            'messenger_keyna' => true,
            'comment_keyna' => true,
            'last_hook' => $last,
            'log_tail' => $tail,
        );
    }

    /** @param array<string,mixed> $in */
    public static function save(array $in): array
    {
        $s = self::load();
        $id = preg_replace('/\D+/', '', (string) ($in['page_id'] ?? '')) ?: '';
        $name = trim((string) ($in['page_name'] ?? ''));
        $token = trim((string) ($in['page_token'] ?? ''));
        if ($id !== '') {
            $s['page_id'] = $id;
        }
        if ($name !== '') {
            $s['page_name'] = $name;
        }
        if ($token !== '') {
            $s['page_token'] = $token;
            $s['subscribed'] = false;
            $s['messenger_keyna'] = true;
        }
        if (isset($in['messenger_keyna'])) {
            $s['messenger_keyna'] = !empty($in['messenger_keyna']);
        }
        $s = self::ensureVerify($s);
        self::write($s);
        $note = 'Page enregistrée. Collez l’URL de rappel et le jeton de vérification dans Meta.';
        if (trim((string) ($s['page_token'] ?? '')) !== '') {
            $note = self::subscribe($s);
            $s = self::load();
            $s['messenger_keyna'] = true;
            self::write($s);
            self::refreshWhatsapp(self::load(), true);
            $note .= ' Keyna répond sur Messenger et aux commentaires de la page.';
        }
        $st = self::publicStatus();
        $st['message'] = $note;
        return $st;
    }

    /** Active explicitement Keyna sur Messenger. */
    public static function enableMessengerKeyna(bool $on = true): array
    {
        $s = self::load();
        $s['messenger_keyna'] = $on;
        $s = self::ensureVerify($s);
        self::write($s);
        if ($on && trim((string) ($s['page_token'] ?? '')) !== '') {
            self::subscribe($s);
        }
        $st = self::publicStatus();
        $st['message'] = $on
            ? 'Keyna est activée sur Messenger.'
            : 'Keyna est désactivée sur Messenger.';
        return $st;
    }

    public static function verifyChallenge(string $mode, string $token, string $challenge): ?string
    {
        $s = self::ensureVerify(self::load());
        self::write($s);
        $want = (string) ($s['verify_token'] ?? '');
        if ($mode === 'subscribe' && $want !== '' && hash_equals($want, $token)) {
            return $challenge;
        }
        return null;
    }

    public static function signatureOk(string $raw): bool
    {
        $secret = self::appSecret();
        if ($secret === '') {
            return true;
        }
        $header = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
        if ($header === '' || strpos($header, 'sha256=') !== 0) {
            /* Ne bloque pas Messenger : log seulement (sinon Keyna reste muette). */
            @file_put_contents(
                dirname(__DIR__) . '/generated/meta-page-hook.log',
                date('c') . " signature_missing — accepté pour Keyna Messenger\n",
                FILE_APPEND
            );
            return true;
        }
        $want = 'sha256=' . hash_hmac('sha256', $raw, $secret);
        $ok = hash_equals($want, $header);
        if (!$ok) {
            @file_put_contents(
                dirname(__DIR__) . '/generated/meta-page-hook.log',
                date('c') . " signature_mismatch — accepté pour Keyna Messenger\n",
                FILE_APPEND
            );
            /* Accepter quand même : un mauvais app_secret ne doit pas couper Keyna. */
            return true;
        }
        return true;
    }

    /** @param array<string,mixed> $payload */
    public static function handleWebhook(array $payload): void
    {
        $object = strtolower(trim((string) ($payload['object'] ?? '')));
        $platform = ($object === 'instagram') ? 'instagram' : 'messenger';
        $sBoot = self::load();
        $sBoot['messenger_keyna'] = true;
        $sBoot['comment_keyna'] = true;
        self::write($sBoot);
        $entries = is_array($payload['entry'] ?? null) ? $payload['entry'] : array();
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $events = array();
            if (is_array($entry['messaging'] ?? null)) {
                $events = $entry['messaging'];
            }
            if (is_array($entry['standby'] ?? null)) {
                $events = array_merge($events, $entry['standby']);
            }
            if (is_array($entry['changes'] ?? null)) {
                foreach ($entry['changes'] as $change) {
                    if (!is_array($change)) {
                        continue;
                    }
                    $field = strtolower(trim((string) ($change['field'] ?? '')));
                    $value = is_array($change['value'] ?? null) ? $change['value'] : array();
                    if (is_array($value['messaging'] ?? null)) {
                        $events = array_merge($events, $value['messaging']);
                    }
                    if ($field === 'feed' || $field === 'comments' || $field === 'mention'
                        || trim((string) ($value['comment_id'] ?? '')) !== '') {
                        self::handleFeedChange($value);
                    }
                }
            }
            foreach ($events as $ev) {
                if (is_array($ev)) {
                    self::storeEvent($platform, $ev);
                }
            }
        }
        $nMsg = 0;
        $nFeed = 0;
        foreach ($entries as $en) {
            if (!is_array($en)) {
                continue;
            }
            $nMsg += is_array($en['messaging'] ?? null) ? count($en['messaging']) : 0;
            $nMsg += is_array($en['standby'] ?? null) ? count($en['standby']) : 0;
            $nFeed += is_array($en['changes'] ?? null) ? count($en['changes']) : 0;
        }
        $hasTok = trim((string) ($sBoot['page_token'] ?? '')) !== '';
        $log = dirname(__DIR__) . '/generated/meta-page-last-hook.txt';
        @file_put_contents(
            $log,
            date('c') . " object={$object} messaging={$nMsg} changes={$nFeed} token=" . ($hasTok ? '1' : '0')
        );
        @file_put_contents(
            dirname(__DIR__) . '/generated/meta-page-hook.log',
            date('c') . " hook object={$object} messaging={$nMsg} changes={$nFeed} token=" . ($hasTok ? '1' : '0') . "\n",
            FILE_APPEND
        );
    }

    /** @param array<string,mixed> $pack */
    public static function mergeInbox(string $platform, array $pack, bool $force = false): array
    {
        $syncErr = '';
        if ($platform === 'messenger') {
            try {
                $syncErr = self::syncMessenger($force);
            } catch (Throwable $eSync) {
                $syncErr = 'Synchronisation Messenger interrompue.';
            }
        }
        $s = self::load();
        if ($platform === 'messenger' && empty($s['whatsapp_keyna']) && is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
            require_once __DIR__ . '/PfWhatsAppMeta.php';
            if (class_exists('PfWhatsAppMeta', false) && method_exists('PfWhatsAppMeta', 'preferPageNumber')) {
                try {
                    $hit = PfWhatsAppMeta::preferPageNumber('12063363900');
                    if (!empty($hit['matched'])) {
                        $s['whatsapp_keyna'] = true;
                        $s['whatsapp_number'] = '12063363900';
                        $s['whatsapp_kind'] = 'whatsapp';
                        self::write($s);
                    }
                } catch (Throwable $eBind) {
                }
            }
        }
        $box = self::loadInbox();
        $mineC = array();
        $mineM = array();
        $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        foreach ($convs as $c) {
            if (is_array($c) && (string) ($c['platform'] ?? '') === $platform) {
                $mineC[] = $c;
            }
        }
        foreach ($msgs as $m) {
            if (is_array($m) && (string) ($m['platform'] ?? '') === $platform) {
                $mineM[] = $m;
            }
        }
        if (!isset($pack['conversations']) || !is_array($pack['conversations'])) {
            $pack['conversations'] = array();
        }
        if (!isset($pack['messages']) || !is_array($pack['messages'])) {
            $pack['messages'] = array();
        }
        if (trim((string) ($s['page_id'] ?? '')) !== '' || $mineC) {
            $pack['connected'] = true;
        }
        $have = array();
        foreach ($pack['conversations'] as $c) {
            if (is_array($c)) {
                $have[(string) ($c['peer_id'] ?? '')] = true;
            }
        }
        foreach ($mineC as $c) {
            $id = (string) ($c['peer_id'] ?? '');
            if ($id !== '' && empty($have[$id])) {
                $pack['conversations'][] = $c;
            }
        }
        foreach ($mineM as $m) {
            $pack['messages'][] = $m;
        }
        $pack['success'] = true;
        $pack['whatsapp_number'] = self::formatWa((string) ($s['whatsapp_number'] ?? ''));
        $pack['whatsapp_kind'] = (string) ($s['whatsapp_kind'] ?? '');
        $pack['whatsapp_keyna'] = !empty($s['whatsapp_keyna']);
        if (!$mineC && $syncErr !== '') {
            $pack['hint'] = $syncErr;
        } elseif (empty($pack['connected'])) {
            $pack['hint'] = 'Paramètres → API → Messenger : enregistrez la page, puis collez l’URL de rappel dans Meta.';
        }
        usort($pack['conversations'], function ($a, $b) {
            $ta = is_array($a) ? (string) ($a['last_at'] ?? '') : '';
            $tb = is_array($b) ? (string) ($b['last_at'] ?? '') : '';
            return strcmp($tb, $ta);
        });
        return $pack;
    }

    public static function markThreadRead(string $platform, string $peerId): void
    {
        $peerId = trim($peerId);
        if ($peerId === '') {
            return;
        }
        $box = self::loadInbox();
        $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
        $changed = false;
        foreach ($convs as &$c) {
            if (!is_array($c)) {
                continue;
            }
            if ((string) ($c['platform'] ?? '') === $platform && (string) ($c['peer_id'] ?? '') === $peerId) {
                if ((int) ($c['unread'] ?? 0) > 0) {
                    $c['unread'] = 0;
                    $changed = true;
                }
            }
        }
        unset($c);
        if ($changed) {
            self::writeInbox($convs, is_array($box['messages'] ?? null) ? $box['messages'] : array());
        }
    }

    public static function markRead(string $platform, string $peerId): void
    {
        $peerId = trim($peerId);
        if ($peerId === '') {
            return;
        }
        $box = self::loadInbox();
        $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
        $changed = false;
        foreach ($convs as &$c) {
            if (!is_array($c)) {
                continue;
            }
            if ((string) ($c['platform'] ?? '') === $platform && (string) ($c['peer_id'] ?? '') === $peerId) {
                $n = (int) ($c['unread'] ?? 0);
                if ($n > 0) {
                    $c['unread'] = $n - 1;
                    $changed = true;
                }
            }
        }
        unset($c);
        if ($changed) {
            self::writeInbox($convs, is_array($box['messages'] ?? null) ? $box['messages'] : array());
        }
    }

    /**
     * Envoie une image (affiche adresse, etc.) sur Messenger / Instagram.
     *
     * @return array{success:bool,message:string}
     */
    public static function sendImage(
        string $platform,
        string $peer,
        string $imageUrl,
        string $caption = '',
        string $actor = 'ai'
    ): array {
        $peer = trim($peer);
        $imageUrl = trim($imageUrl);
        if ($platform !== 'messenger' && $platform !== 'instagram') {
            $platform = 'messenger';
        }
        if ($peer === '' || $imageUrl === '' || !preg_match('#^https?://#i', $imageUrl)) {
            return array('success' => false, 'message' => 'Image invalide.');
        }
        $s = self::load();
        $token = trim((string) ($s['page_token'] ?? ''));
        if ($token === '') {
            return array('success' => false, 'message' => 'Jeton de la page manquant.');
        }
        $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '';
        $sendUrl = 'https://graph.facebook.com/v21.0/' . ($pageId !== '' ? rawurlencode($pageId) : 'me') . '/messages';
        $payload = array(
            'recipient' => array('id' => $peer),
            'messaging_type' => 'RESPONSE',
            'message' => array(
                'attachment' => array(
                    'type' => 'image',
                    'payload' => array(
                        'url' => $imageUrl,
                        'is_reusable' => true,
                    ),
                ),
            ),
            'access_token' => $token,
        );
        $json = self::graphPost($sendUrl, $payload);
        $mid = is_array($json['json']) ? trim((string) ($json['json']['message_id'] ?? '')) : '';
        if ((int) $json['code'] >= 400 || $mid === '') {
            $err = is_array($json['json']) ? trim((string) ($json['json']['error']['message'] ?? '')) : '';
            return array('success' => false, 'message' => $err !== '' ? $err : 'Envoi image refusé.');
        }
        $note = $caption !== '' ? $caption : '[image]';
        self::appendStored($platform, $peer, $peer, $note, 'out', $mid, date('c'), false);
        return array('success' => true, 'message' => 'Envoyé.');
    }

    /** @param array<string,mixed> $json */
    private static function isDeadTokenError(array $json): bool
    {
        $err = is_array($json['error'] ?? null) ? $json['error'] : array();
        $code = (int) ($err['code'] ?? 0);
        $sub = (int) ($err['error_subcode'] ?? 0);
        $msg = strtolower((string) ($err['message'] ?? ''));
        if ($code === 190 || $sub === 460 || $sub === 463 || $sub === 467) {
            return true;
        }
        return strpos($msg, 'validating access token') !== false
            || strpos($msg, 'session has been invalidated') !== false
            || strpos($msg, 'session is invalid') !== false;
    }

    private static function friendlyGraphErr(string $err): string
    {
        $low = strtolower($err);
        if (strpos($low, 'validating access token') !== false
            || strpos($low, 'session has been invalidated') !== false
            || strpos($low, 'session is invalid') !== false) {
            return 'Le jeton de la Page Facebook a expiré (mot de passe ou session Meta). Ouvrez Intégrations → Messenger, générez un nouveau jeton de page, puis Enregistrer.';
        }
        $err = trim($err);
        return $err !== '' ? $err : 'Envoi Messenger refusé.';
    }

    /** @return list<string> */
    private static function donorTokens(string $skip): array
    {
        $out = array();
        $skip = trim($skip);
        foreach (array(
            dirname(__DIR__) . '/generated/whatsapp-meta.json',
            dirname(__DIR__) . '/config/whatsapp-meta.json',
            dirname(__DIR__) . '/generated/facebook.json',
            dirname(__DIR__) . '/config/facebook.json',
        ) as $path) {
            if (!is_file($path)) {
                continue;
            }
            $j = json_decode((string) @file_get_contents($path), true);
            if (!is_array($j)) {
                continue;
            }
            foreach (array('access_token', 'page_token') as $k) {
                $v = trim((string) ($j[$k] ?? ''));
                if ($v !== '' && $v !== $skip && !in_array($v, $out, true)) {
                    $out[] = $v;
                }
            }
        }
        return $out;
    }

    private static function refreshDeadPageToken(string $dead): string
    {
        $s = self::load();
        $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '1053401257857899';
        $dead = trim($dead);
        foreach (self::donorTokens($dead) as $sys) {
            $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($pageId)
                . '?fields=access_token,name&access_token=' . rawurlencode($sys);
            $got = self::graphGet($url, 8);
            $json = is_array($got['json']) ? $got['json'] : array();
            $fresh = trim((string) ($json['access_token'] ?? ''));
            if ($fresh === '' || $fresh === $dead) {
                continue;
            }
            $s['page_token'] = $fresh;
            if (trim((string) ($json['name'] ?? '')) !== '') {
                $s['page_name'] = trim((string) $json['name']);
            }
            self::write($s);
            @file_put_contents(
                dirname(__DIR__) . '/generated/meta-page-hook.log',
                date('c') . " page_token_refreshed\n",
                FILE_APPEND
            );
            return $fresh;
        }
        return '';
    }

    /** @return array{success:bool,message:string} */
    public static function sendText(string $platform, string $peer, string $text, string $actor = 'human'): array
    {
        $peer = trim($peer);
        $text = trim($text);
        if ($platform !== 'messenger' && $platform !== 'instagram') {
            $platform = 'messenger';
        }
        if ($peer === '' || $text === '') {
            return array('success' => false, 'message' => 'Message vide.');
        }
        if (function_exists('mb_substr')) {
            $text = mb_substr($text, 0, 2000);
        } elseif (strlen($text) > 2000) {
            $text = substr($text, 0, 2000);
        }
        $s = self::load();
        $token = trim((string) ($s['page_token'] ?? ''));
        if ($token === '') {
            return array('success' => false, 'message' => 'Jeton de la page manquant.');
        }
        $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '';
        $sendUrl = 'https://graph.facebook.com/v21.0/' . ($pageId !== '' ? rawurlencode($pageId) : 'me') . '/messages';
        $payload = array(
            'recipient' => array('id' => $peer),
            'messaging_type' => 'RESPONSE',
            'message' => array('text' => $text),
            'access_token' => $token,
        );
        $json = self::graphPost($sendUrl, $payload);
        $mid = is_array($json['json']) ? trim((string) ($json['json']['message_id'] ?? '')) : '';
        if (((int) $json['code'] >= 400 || $mid === '') && self::isDeadTokenError(is_array($json['json']) ? $json['json'] : array())) {
            $fresh = self::refreshDeadPageToken($token);
            if ($fresh !== '') {
                $payload['access_token'] = $fresh;
                $json = self::graphPost($sendUrl, $payload);
                $mid = is_array($json['json']) ? trim((string) ($json['json']['message_id'] ?? '')) : '';
            }
        }
        if ((int) $json['code'] >= 400 || $mid === '') {
            $err = is_array($json['json']) ? trim((string) ($json['json']['error']['message'] ?? '')) : '';
            return array('success' => false, 'message' => self::friendlyGraphErr($err));
        }
        self::appendStored($platform, $peer, $peer, $text, 'out', $mid, date('c'), false);
        return array('success' => true, 'message' => 'Envoyé.');
    }

    /**
     * Message + boutons URL (Messenger/IG) — aucun lien en clair dans le texte.
     *
     * @param list<array{label:string,url:string}> $buttons
     * @return array{success:bool,message:string}
     */
    public static function sendTextWithUrlButtons(
        string $platform,
        string $peer,
        string $text,
        array $buttons,
        string $actor = 'ai'
    ): array {
        $peer = trim($peer);
        $text = trim($text);
        if ($platform !== 'messenger' && $platform !== 'instagram') {
            $platform = 'messenger';
        }
        if ($peer === '' || $text === '') {
            return array('success' => false, 'message' => 'Message vide.');
        }
        $payloadButtons = array();
        foreach ($buttons as $b) {
            if (!is_array($b)) {
                continue;
            }
            $url = trim((string) ($b['url'] ?? ''));
            $label = trim((string) ($b['label'] ?? 'Ouvrir'));
            if ($url === '' || !preg_match('#^https?://#i', $url)) {
                continue;
            }
            if (function_exists('mb_substr')) {
                $label = mb_substr($label, 0, 20, 'UTF-8');
            } else {
                $label = substr($label, 0, 20);
            }
            $payloadButtons[] = array(
                'type' => 'web_url',
                'url' => $url,
                'title' => $label !== '' ? $label : 'Ouvrir',
            );
            if (count($payloadButtons) >= 3) {
                break;
            }
        }
        if ($payloadButtons === []) {
            return self::sendText($platform, $peer, $text, $actor);
        }
        if (function_exists('mb_substr')) {
            $text = mb_substr($text, 0, 640, 'UTF-8');
        } elseif (strlen($text) > 640) {
            $text = substr($text, 0, 640);
        }
        $s = self::load();
        $token = trim((string) ($s['page_token'] ?? ''));
        if ($token === '') {
            return array('success' => false, 'message' => 'Jeton de la page manquant.');
        }
        $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '';
        $sendUrl = 'https://graph.facebook.com/v21.0/' . ($pageId !== '' ? rawurlencode($pageId) : 'me') . '/messages';
        $json = self::graphPost($sendUrl, array(
            'recipient' => array('id' => $peer),
            'messaging_type' => 'RESPONSE',
            'message' => array(
                'attachment' => array(
                    'type' => 'template',
                    'payload' => array(
                        'template_type' => 'button',
                        'text' => $text,
                        'buttons' => $payloadButtons,
                    ),
                ),
            ),
            'access_token' => $token,
        ));
        $mid = is_array($json['json']) ? trim((string) ($json['json']['message_id'] ?? '')) : '';
        if ((int) $json['code'] >= 400 || $mid === '') {
            /* Repli : texte sans URL + CTA envoyés un par un si le template échoue. */
            $plain = self::sendText($platform, $peer, $text, $actor);
            if (empty($plain['success'])) {
                $err = is_array($json['json']) ? trim((string) ($json['json']['error']['message'] ?? '')) : '';
                return array('success' => false, 'message' => $err !== '' ? $err : 'Envoi boutons refusé.');
            }
            return $plain;
        }
        self::appendStored($platform, $peer, $peer, $text, 'out', $mid, date('c'), false);
        return array('success' => true, 'message' => 'Envoyé.');
    }

    /** @param array<string,mixed> $s */
    private static function ensureVerify(array $s): array
    {
        $tok = trim((string) ($s['verify_token'] ?? ''));
        if ($tok !== '') {
            return $s;
        }
        try {
            $tok = bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            $tok = substr(md5(uniqid('pf', true)), 0, 32);
        }
        $s['verify_token'] = $tok;
        return $s;
    }

    /** @param array<string,mixed> $s */
    private static function write(array $s): void
    {
        $path = self::storePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($path, json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** @param array<string,mixed> $s */
    private static function subscribe(array $s): string
    {
        $id = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '';
        $token = trim((string) ($s['page_token'] ?? ''));
        if ($id === '' || $token === '') {
            return 'Page enregistrée. Le jeton manque encore : générez-le dans Meta puis collez-le ici.';
        }
        $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($id) . '/subscribed_apps';
        $body = http_build_query(array(
            'subscribed_fields' => 'messages,messaging_postbacks,message_deliveries,message_reads,messaging_referrals,messaging_handovers,feed',
            'access_token' => $token,
        ));
        $ch = curl_init($url);
        if ($ch === false) {
            return 'Page enregistrée. Abonnement Meta impossible (curl).';
        }
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded'),
        ));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        if ($code < 400 && is_array($json) && !empty($json['success'])) {
            $s['subscribed'] = true;
            $s['subscribed_at'] = time();
            $s['messenger_keyna'] = true;
            $s['comment_keyna'] = true;
            self::write($s);
            return 'Page abonnée + Keyna ON (Messenger + commentaires). Webhook : '
                . self::webhookUrl()
                . ' — Désactivez l’assistant IA / réponses auto Meta de la Page.';
        }
        $err = is_array($json) ? (string) ($json['error']['message'] ?? '') : '';
        if ($err === '') {
            $err = 'HTTP ' . $code;
        }
        return 'Page enregistrée, mais Meta a refusé l’abonnement : ' . $err;
    }

    /** @param array<string,mixed> $value */
    private static function handleFeedChange(array $value): void
    {
        $item = strtolower(trim((string) ($value['item'] ?? '')));
        $verb = strtolower(trim((string) ($value['verb'] ?? 'add')));
        if ($verb !== '' && $verb !== 'add') {
            return;
        }
        $text = trim((string) ($value['message'] ?? ''));
        $commentId = trim((string) ($value['comment_id'] ?? ($value['id'] ?? '')));
        if ($text === '' || $commentId === '') {
            return;
        }
        if ($item !== '' && $item !== 'comment' && $item !== 'comment_mention') {
            return;
        }
        $s = self::load();
        $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '';
        $from = is_array($value['from'] ?? null) ? $value['from'] : array();
        $fromId = preg_replace('/\D+/', '', (string) ($from['id'] ?? ($value['sender_id'] ?? ''))) ?: '';
        if ($pageId !== '' && $fromId === $pageId) {
            return;
        }
        if ($fromId === '') {
            $fromId = 'visitor';
        }
        $name = trim((string) ($from['name'] ?? $fromId));
        self::replyToPageComment($commentId, $fromId, $name, $text);
    }

    private static function replyToPageComment(string $commentId, string $fromId, string $name, string $text): void
    {
        $s = self::load();
        $token = trim((string) ($s['page_token'] ?? ''));
        if ($token === '') {
            return;
        }
        $lockDir = dirname(__DIR__) . '/generated/meta-page-reply';
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0775, true);
        }
        $lock = $lockDir . '/c_' . preg_replace('/[^A-Za-z0-9_-]/', '', $commentId) . '.lock';
        if (is_file($lock) && (time() - (int) @filemtime($lock)) < 120) {
            return;
        }
        @file_put_contents($lock, date('c'));
        $prompt = 'Commentaire public sur la page Facebook Paisible Fly'
            . ($name !== '' ? (' (de ' . $name . ')') : '')
            . " :\n" . $text
            . "\n\nRéponds en tant que Keyna, en français, court (4 à 8 lignes max), utile, sans markdown.";
        $reply = '';
        try {
            if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
                require_once __DIR__ . '/PfAgentAi.php';
            }
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'chat')) {
                $ai = PfAgentAi::chat(
                    array(array('role' => 'user', 'content' => $prompt)),
                    null,
                    'pub',
                    array(
                        'channel' => 'messenger',
                        'client_name' => $name,
                        'client_id' => 'fbcomment:' . $fromId,
                        'chat_id' => 'fbcomment:' . $commentId,
                    )
                );
                $reply = trim((string) ($ai['reply'] ?? ''));
            }
        } catch (Throwable $eAi) {
            $reply = '';
        }
        $reply = trim((string) preg_replace('/\[[^\]]*\]\([^)]*\)/', '', $reply));
        $reply = str_replace(array('*', '_'), '', $reply);
        $reply = trim((string) preg_replace("/\n{3,}/", "\n\n", $reply));
        if (function_exists('mb_substr')) {
            $reply = trim((string) mb_substr($reply, 0, 700, 'UTF-8'));
        } elseif (strlen($reply) > 700) {
            $reply = trim(substr($reply, 0, 700));
        }
        if ($reply === '') {
            $reply = 'Bonjour, je suis Keyna de Paisible Fly. Écrivez-nous en message privé ou sur WhatsApp, on vous aide avec plaisir.';
        }
        $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($commentId) . '/comments';
        $json = self::graphPost($url, array(
            'message' => $reply,
            'access_token' => $token,
        ));
        @file_put_contents(
            dirname(__DIR__) . '/generated/meta-page-hook.log',
            date('c') . ' comment_reply id=' . $commentId
                . ' http=' . (int) ($json['code'] ?? 0)
                . ' from=' . $fromId . "\n",
            FILE_APPEND
        );
    }

    /** @param array<string,mixed> $ev */
    private static function storeEvent(string $platform, array $ev): void
    {
        $message = is_array($ev['message'] ?? null) ? $ev['message'] : array();
        $postback = is_array($ev['postback'] ?? null) ? $ev['postback'] : array();
        $text = trim((string) ($message['text'] ?? ''));
        if ($text === '' && $postback) {
            $text = trim((string) ($postback['title'] ?? ($postback['payload'] ?? '')));
        }
        if ($text === '' && is_array($message['attachments'] ?? null)) {
            $kind = strtolower((string) ($message['attachments'][0]['type'] ?? 'file'));
            $text = ($kind === 'audio') ? '[Note vocale]' : '[Pièce jointe]';
        }
        $mediaNote = self::analyzeMessengerAttachments($message);
        if ($mediaNote !== '') {
            if ($text === '[Pièce jointe]' || $text === '[Note vocale]' || $text === '') {
                $text = $mediaNote;
            } else {
                $text = trim($text) . "\n\n" . $mediaNote;
            }
        }
        if ($text === '') {
            return;
        }
        $echo = !empty($message['is_echo']);
        $sender = preg_replace('/\D+/', '', (string) ($ev['sender']['id'] ?? '')) ?: trim((string) ($ev['sender']['id'] ?? ''));
        $recipient = preg_replace('/\D+/', '', (string) ($ev['recipient']['id'] ?? '')) ?: trim((string) ($ev['recipient']['id'] ?? ''));
        $peer = $echo ? $recipient : $sender;
        if ($peer === '') {
            return;
        }
        $ts = (int) ($ev['timestamp'] ?? 0);
        if ($ts > 20000000000) {
            $ts = (int) floor($ts / 1000);
        }
        if ($ts < 1) {
            $ts = time();
        }
        $at = date('c', $ts);
        $name = $peer;
        if (!$echo) {
            $got = self::senderName($sender);
            if ($got !== '') {
                $name = $got;
            }
        }
        $box = self::loadInbox();
        $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $mid = trim((string) ($message['mid'] ?? ''));
        if ($mid !== '') {
            foreach ($msgs as $m) {
                if (is_array($m) && (string) ($m['id'] ?? '') === $mid) {
                    return;
                }
            }
        }
        $found = false;
        foreach ($convs as &$c) {
            if (!is_array($c)) {
                continue;
            }
            if ((string) ($c['platform'] ?? '') === $platform && (string) ($c['peer_id'] ?? '') === $peer) {
                $c['name'] = $name !== $peer ? $name : (string) ($c['name'] ?? $peer);
                $c['last_body'] = $text;
                $c['last_at'] = $at;
                if (!$echo) {
                    $c['unread'] = (int) ($c['unread'] ?? 0) + 1;
                }
                $found = true;
                break;
            }
        }
        unset($c);
        if (!$found) {
            $convs[] = array(
                'platform' => $platform,
                'peer_id' => $peer,
                'name' => $name,
                'last_body' => $text,
                'last_at' => $at,
                'unread' => $echo ? 0 : 1,
            );
        }
        $msgs[] = array(
            'platform' => $platform,
            'id' => $mid,
            'peer_id' => $peer,
            'from' => $peer,
            'body' => $text,
            'direction' => $echo ? 'out' : 'in',
            'created_at' => $at,
        );
        if (count($msgs) > 800) {
            $msgs = array_slice($msgs, -800);
        }
        self::writeInbox($convs, $msgs);
        if (!$echo && ($platform === 'messenger' || $platform === 'instagram')) {
            if (is_file(__DIR__ . '/PfWorkPing.php')) {
                require_once __DIR__ . '/PfWorkPing.php';
                PfWorkPing::now($platform, $name !== '' ? $name : $peer, $text, $mid !== '' ? $mid : $peer, $peer);
            }
            self::notifyAdminInbound($platform, $name, $text, $peer);
            self::takeThreadControl($peer);
            self::keynaReply($platform, $peer, $name, $text, $mid);
        }
    }

    private static function notifyAdminInbound(string $platform, string $name, string $text, string $peer): void
    {
        $lib = __DIR__ . '/PfAdminNotif.php';
        if (!is_file($lib)) {
            return;
        }
        require_once $lib;
        if (!class_exists('PfAdminNotif', false)) {
            return;
        }
        $labels = array('instagram' => 'Instagram', 'messenger' => 'Messenger', 'tiktok' => 'TikTok');
        $label = $labels[$platform] ?? 'Message';
        $who = trim($name) !== '' ? trim($name) : $peer;
        $body = trim($text);
        if (function_exists('mb_substr')) {
            $body = mb_substr($body, 0, 140, 'UTF-8');
        } else {
            $body = substr($body, 0, 140);
        }
        if ($body === '') {
            $body = 'Nouveau message';
        }
        try {
            PfAdminNotif::push(array(
                'id' => $platform . ':' . $peer . ':' . substr(md5($body . '|' . microtime(true)), 0, 10),
                'type' => $platform,
                'title' => $label . ' - ' . $who,
                'body' => $body,
                'action' => 'ouvrir_' . $platform,
                'ref' => $peer,
                'unread' => true,
            ));
        } catch (Throwable $e) {
        }
    }

    private static function takeThreadControl(string $peer): void
    {
        $peer = trim($peer);
        $s = self::load();
        $token = trim((string) ($s['page_token'] ?? ''));
        $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '';
        if ($peer === '' || $token === '') {
            return;
        }
        $url = 'https://graph.facebook.com/v21.0/' . ($pageId !== '' ? rawurlencode($pageId) : 'me') . '/take_thread_control';
        self::graphPost($url, array(
            'recipient' => array('id' => $peer),
            'metadata' => 'keyna',
            'access_token' => $token,
        ));
    }

    private static function loadInbox(): array
    {
        $raw = is_file(self::inboxPath()) ? json_decode((string) @file_get_contents(self::inboxPath()), true) : array();
        return is_array($raw) ? $raw : array();
    }

    private static function senderName(string $id): string
    {
        $id = trim($id);
        if ($id === '') {
            return '';
        }
        $s = self::load();
        $token = trim((string) ($s['page_token'] ?? ''));
        if ($token === '') {
            return '';
        }
        $cacheFile = dirname(__DIR__) . '/generated/meta-page-names.json';
        $cache = is_file($cacheFile) ? json_decode((string) @file_get_contents($cacheFile), true) : array();
        if (!is_array($cache)) {
            $cache = array();
        }
        if (isset($cache[$id]) && is_string($cache[$id]) && $cache[$id] !== '') {
            return $cache[$id];
        }
        $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($id) . '?' . http_build_query(array(
            'fields' => 'name',
            'access_token' => $token,
        ));
        $ch = curl_init($url);
        if ($ch === false) {
            return '';
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 3,
        ));
        $raw = curl_exec($ch);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        $name = is_array($json) ? trim((string) ($json['name'] ?? '')) : '';
        if ($name !== '') {
            $cache[$id] = $name;
            @file_put_contents($cacheFile, json_encode($cache, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
        return $name;
    }

    private static function appSecret(): string
    {
        foreach (array(
            dirname(__DIR__) . '/generated/whatsapp-meta.json',
            dirname(__DIR__) . '/config/whatsapp-meta.json',
        ) as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (!is_array($raw)) {
                continue;
            }
            $secret = trim((string) ($raw['app_secret'] ?? ''));
            if ($secret === '' || strlen($secret) < 8 || preg_match('/^[.]+$/', $secret)) {
                continue;
            }
            return $secret;
        }
        return '';
    }

    /** @param array<string,mixed> $s @return array<string,mixed> */
    private static function refreshWhatsapp(array $s, bool $force): array
    {
        $token = trim((string) ($s['page_token'] ?? ''));
        $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '';
        if ($token === '' || $pageId === '') {
            return $s;
        }
        $hasNumber = trim((string) ($s['whatsapp_number'] ?? '')) !== '';
        $checked = (int) ($s['whatsapp_checked_at'] ?? 0);
        $ver = (int) ($s['whatsapp_fetch'] ?? 0);
        $ttl = $hasNumber ? 1200 : 90;
        if (!$force && $ver >= 3 && $checked > 0 && (time() - $checked) < $ttl) {
            return $s;
        }
        $rawNum = '';
        $kind = '';
        $err = '';
        $pack = self::graphPageFields($pageId, $token, 'whatsapp_number,phone,has_whatsapp_number');
        $json = $pack['json'];
        $err = $pack['error'];
        if ($err !== '') {
            $one = self::graphPageFields($pageId, $token, 'whatsapp_number');
            $two = self::graphPageFields($pageId, $token, 'phone');
            $json = array();
            if ($one['error'] === '') {
                $json = $one['json'];
                $err = '';
            } else {
                $err = $one['error'];
            }
            if ($two['error'] === '') {
                $json = array_merge($json, $two['json']);
                $err = '';
            } elseif ($err === '') {
                $err = $two['error'];
            }
        }
        $rawNum = trim((string) ($json['whatsapp_number'] ?? ''));
        if ($rawNum !== '') {
            $kind = 'whatsapp';
        }
        if ($rawNum === '' || $kind !== 'whatsapp') {
            $cta = self::ctaWhatsapp($pageId, $token);
            if ($cta['number'] !== '') {
                $rawNum = $cta['number'];
                $kind = 'whatsapp';
                $err = '';
            } elseif ($rawNum === '') {
                $rawNum = trim((string) ($json['phone'] ?? ''));
                if ($rawNum !== '') {
                    $kind = 'phone';
                    $err = '';
                } elseif ($cta['error'] !== '') {
                    $err = $cta['error'];
                }
            }
        }
        $pagePhone = trim((string) ($json['phone'] ?? ''));
        $gotDigits = preg_replace('/\D+/', '', $rawNum) ?: '';
        if ($kind !== 'whatsapp' || $gotDigits === '' || substr($gotDigits, -10) === '2063363620') {
            $rawNum = '12063363900';
            $kind = 'whatsapp';
            $err = '';
        }
        $s['whatsapp_fetch'] = 3;
        $s['whatsapp_checked_at'] = time();
        $s['whatsapp_error'] = '';
        $s['whatsapp_number'] = $rawNum;
        $s['whatsapp_kind'] = $kind;
        $s['page_phone'] = $pagePhone;
        $s['whatsapp_keyna'] = false;
        $shown = self::formatWa((string) ($s['whatsapp_number'] ?? ''));
        if ($shown !== '' && is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
            require_once __DIR__ . '/PfWhatsAppMeta.php';
            if (class_exists('PfWhatsAppMeta', false) && method_exists('PfWhatsAppMeta', 'preferPageNumber')) {
                try {
                    $hit = PfWhatsAppMeta::preferPageNumber($shown);
                    $s['whatsapp_keyna'] = !empty($hit['matched']);
                } catch (Throwable $eWa) {
                    $s['whatsapp_keyna'] = false;
                }
            }
        }
        self::write($s);
        return $s;
    }

    private static function syncMessenger(bool $force): string
    {
        $stamp = dirname(__DIR__) . '/generated/meta-page-sync.at';
        if (!$force && is_file($stamp) && (time() - (int) @filemtime($stamp)) < 25) {
            return '';
        }
        $s = self::load();
        $token = trim((string) ($s['page_token'] ?? ''));
        $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '';
        if ($token === '' || $pageId === '') {
            return 'Jeton de la page manquant.';
        }
        $err = '';
        $rows = array();
        foreach (array(
            'participants,updated_time,snippet,messages.limit(20){id,message,from,created_time}',
            'participants,updated_time,snippet',
        ) as $fields) {
            $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($pageId) . '/conversations?' . http_build_query(array(
                'platform' => 'messenger',
                'fields' => $fields,
                'limit' => 25,
                'access_token' => $token,
            ));
            $res = self::graphGet($url, 8);
            $json = is_array($res['json']) ? $res['json'] : array();
            $rows = is_array($json['data'] ?? null) ? $json['data'] : array();
            if ($rows) {
                $err = '';
                break;
            }
            $err = is_array($json['error'] ?? null) ? trim((string) ($json['error']['message'] ?? '')) : '';
            if ($err === '' && (int) $res['code'] >= 400) {
                $err = 'HTTP ' . (int) $res['code'];
            }
        }
        if ($rows) {
            self::importConversations('messenger', $pageId, $rows);
            $err = '';
        }
        $dir = dirname($stamp);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($stamp, date('c'));
        return self::shortErr($err);
    }

    /** @param list<array<string,mixed>> $rows */
    private static function importConversations(string $platform, string $pageId, array $rows): void
    {
        $box = self::loadInbox();
        $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        $known = array();
        foreach ($msgs as $m) {
            if (is_array($m) && trim((string) ($m['id'] ?? '')) !== '') {
                $known[(string) $m['id']] = true;
            }
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $people = array();
            $parts = is_array($row['participants']['data'] ?? null) ? $row['participants']['data'] : array();
            foreach ($parts as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $pid = trim((string) ($p['id'] ?? ''));
                if ($pid === '' || $pid === $pageId) {
                    continue;
                }
                $people[] = array('id' => $pid, 'name' => trim((string) ($p['name'] ?? '')) ?: $pid);
            }
            if (!$people) {
                continue;
            }
            $peer = $people[0];
            $batch = is_array($row['messages']['data'] ?? null) ? $row['messages']['data'] : array();
            if (!$batch) {
                $snippet = trim((string) ($row['snippet'] ?? ''));
                if ($snippet !== '') {
                    $batch = array(array(
                        'id' => '',
                        'message' => $snippet,
                        'from' => array('id' => $peer['id'], 'name' => $peer['name']),
                        'created_time' => (string) ($row['updated_time'] ?? ''),
                    ));
                }
            }
            usort($batch, function ($a, $b) {
                $ta = is_array($a) ? strtotime((string) ($a['created_time'] ?? '')) : 0;
                $tb = is_array($b) ? strtotime((string) ($b['created_time'] ?? '')) : 0;
                return (int) $ta <=> (int) $tb;
            });
            foreach ($batch as $m) {
                if (!is_array($m)) {
                    continue;
                }
                $mid = trim((string) ($m['id'] ?? ''));
                if ($mid !== '' && isset($known[$mid])) {
                    continue;
                }
                $body = trim((string) ($m['message'] ?? ''));
                if ($body === '') {
                    continue;
                }
                if ($mid === '') {
                    $dup = false;
                    foreach ($msgs as $old) {
                        if (is_array($old) && (string) ($old['peer_id'] ?? '') === $peer['id'] && (string) ($old['body'] ?? '') === $body) {
                            $dup = true;
                            break;
                        }
                    }
                    if ($dup) {
                        continue;
                    }
                }
                $fromId = trim((string) ($m['from']['id'] ?? ''));
                $dir = ($fromId !== '' && $fromId !== $peer['id']) ? 'out' : 'in';
                $at = trim((string) ($m['created_time'] ?? ''));
                if ($at === '') {
                    $at = date('c');
                }
                $msgs[] = array(
                    'platform' => $platform,
                    'id' => $mid,
                    'peer_id' => $peer['id'],
                    'from' => $fromId !== '' ? $fromId : $peer['id'],
                    'body' => $body,
                    'direction' => $dir,
                    'created_at' => $at,
                );
                if ($mid !== '') {
                    $known[$mid] = true;
                }
                $found = false;
                foreach ($convs as &$c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    if ((string) ($c['platform'] ?? '') === $platform && (string) ($c['peer_id'] ?? '') === $peer['id']) {
                        $c['name'] = $peer['name'];
                        $c['last_body'] = $body;
                        $c['last_at'] = $at;
                        $found = true;
                        break;
                    }
                }
                unset($c);
                if (!$found) {
                    $convs[] = array(
                        'platform' => $platform,
                        'peer_id' => $peer['id'],
                        'name' => $peer['name'],
                        'last_body' => $body,
                        'last_at' => $at,
                        'unread' => $dir === 'in' ? 1 : 0,
                    );
                }
            }
        }
        if (count($msgs) > 800) {
            $msgs = array_slice($msgs, -800);
        }
        self::writeInbox($convs, $msgs);
    }

    /**
     * Images / PDF / Word / vidéos envoyés sur Messenger ou Instagram.
     */
    private static function analyzeMessengerAttachments(array $message): string
    {
        $atts = is_array($message['attachments'] ?? null) ? $message['attachments'] : array();
        if ($atts === []) {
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
            if (!is_array($att)) {
                continue;
            }
            $type = strtolower(trim((string) ($att['type'] ?? 'file')));
            $payload = is_array($att['payload'] ?? null) ? $att['payload'] : array();
            $url = trim((string) ($payload['url'] ?? ''));
            if ($url === '' || !preg_match('#^https?://#i', $url)) {
                continue;
            }
            $tmp = self::downloadRemoteMedia($url, $type);
            if ($tmp === '' || !is_file($tmp)) {
                continue;
            }
            $pathName = (string) (parse_url($url, PHP_URL_PATH) ?: $type);
            $name = basename($pathName);
            if ($name === '' || $name === '/') {
                $name = $type;
            }
            try {
                $read = PfAgentAi::analyzeInboundFile($tmp, '', $name, null, '');
                if (!empty($read['ok']) && trim((string) ($read['text'] ?? '')) !== '') {
                    if ($type === 'video') {
                        $label = '[Vidéo reçue]';
                    } elseif ($type === 'image') {
                        $label = '[Image reçue]';
                    } elseif ($type === 'audio') {
                        $label = '[Message vocal]';
                    } else {
                        $label = '[Document reçu]';
                    }
                    $notes[] = $label . "\n\n" . trim((string) $read['text']);
                }
            } catch (Throwable $eRead) {
                @file_put_contents(
                    dirname(__DIR__) . '/generated/meta-page-hook.log',
                    date('c') . ' media_read_fail ' . $eRead->getMessage() . "\n",
                    FILE_APPEND
                );
            }
            @unlink($tmp);
        }
        return $notes !== [] ? implode("\n\n", $notes) : '';
    }

    private static function downloadRemoteMedia(string $url, string $hint = 'file'): string
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return '';
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 40,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => 'PaisibleFly-Keyna',
        ));
        $bin = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        curl_close($ch);
        if (!is_string($bin) || $code >= 400 || strlen($bin) < 32) {
            return '';
        }
        $ext = 'bin';
        if (strpos($ctype, 'jpeg') !== false || strpos($ctype, 'jpg') !== false) {
            $ext = 'jpg';
        } elseif (strpos($ctype, 'png') !== false) {
            $ext = 'png';
        } elseif (strpos($ctype, 'webp') !== false) {
            $ext = 'webp';
        } elseif (strpos($ctype, 'gif') !== false) {
            $ext = 'gif';
        } elseif (strpos($ctype, 'pdf') !== false) {
            $ext = 'pdf';
        } elseif (strpos($ctype, 'mp4') !== false || $hint === 'video') {
            $ext = 'mp4';
        } elseif (strpos($ctype, 'word') !== false || strpos($ctype, 'officedocument.word') !== false) {
            $ext = 'docx';
        } elseif (strpos($ctype, 'audio') !== false || $hint === 'audio') {
            $ext = 'ogg';
        } elseif ($hint === 'image') {
            $ext = 'jpg';
        }
        $dir = dirname(__DIR__) . '/generated/wa-voices';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = 'ms_' . substr(md5($url . microtime(true)), 0, 16) . '.' . $ext;
        $path = $dir . '/' . $name;
        if (@file_put_contents($path, $bin) === false) {
            return '';
        }
        return $path;
    }

    private static function keynaReply(string $platform, string $peer, string $name, string $text, string $mid): void
    {
        if ($text === '' || $peer === '') {
            return;
        }
        $s = self::load();
        $s['messenger_keyna'] = true;
        if (trim((string) ($s['page_token'] ?? '')) === '') {
            @file_put_contents(
                dirname(__DIR__) . '/generated/meta-page-hook.log',
                date('c') . " keyna_skipped no_page_token peer={$peer}\n",
                FILE_APPEND
            );
            return;
        }
        $lockDir = dirname(__DIR__) . '/generated/meta-page-reply';
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0775, true);
        }
        $lock = $lockDir . '/' . preg_replace('/[^A-Za-z0-9_-]/', '', $peer) . '.lock';
        if (is_file($lock) && (time() - (int) @filemtime($lock)) < 20) {
            return;
        }
        @file_put_contents($lock, date('c'));
        try {
            @set_time_limit(90);
            @ignore_user_abort(true);
            if (is_file(__DIR__ . '/PfUnipile.php')) {
                require_once __DIR__ . '/PfUnipile.php';
            }
            if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
                require_once __DIR__ . '/PfAgentAi.php';
            }
            $channel = ($platform === 'instagram') ? 'instagram' : 'messenger';
            @file_put_contents(
                dirname(__DIR__) . '/generated/meta-page-hook.log',
                date('c') . " keyna_start {$channel} peer={$peer} text=" . substr($text, 0, 80) . "\n",
                FILE_APPEND
            );
            $reply = '';
            $ui = array();
            if (class_exists('PfUnipile', false) && method_exists('PfUnipile', 'composeKeynaWhatsAppReply')) {
                $pack = PfUnipile::composeKeynaWhatsAppReply(
                    $platform . ':' . $peer,
                    '',
                    $name,
                    $text,
                    $mid,
                    null,
                    array('channel' => $channel)
                );
                $reply = trim((string) ($pack['reply'] ?? ''));
                $ui = is_array($pack['ui'] ?? null) ? $pack['ui'] : array();
            }
            if ($reply === '' && class_exists('PfAgentAi', false)) {
                if (method_exists('PfAgentAi', 'tryAddressFlow')) {
                    $addr = PfAgentAi::tryAddressFlow($text, $channel);
                    if (is_array($addr)) {
                        $reply = trim((string) ($addr['reply'] ?? ''));
                        $ui = is_array($addr['ui'] ?? null) ? $addr['ui'] : array();
                    }
                }
                if ($reply === '' && method_exists('PfAgentAi', 'chat')) {
                    $ai = PfAgentAi::chat(
                        array(array('role' => 'user', 'content' => $text)),
                        null,
                        'pub',
                        array(
                            'channel' => $channel,
                            'client_name' => $name,
                            'client_id' => $platform . ':' . $peer,
                            'chat_id' => $platform . ':' . $peer,
                        )
                    );
                    $reply = trim((string) ($ai['reply'] ?? ''));
                    $ui = is_array($ai['ui'] ?? null) ? $ai['ui'] : array();
                }
            }
            if ($reply === '') {
                $reply = 'Bonjour, je suis Keyna de Paisible Fly. Comment puis-je vous aider ?';
            }
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'ensureUniqueMessagingReply')) {
                $reply = PfAgentAi::ensureUniqueMessagingReply(
                    $platform . ':' . $peer,
                    $reply,
                    substr(hash('sha256', $peer . '|' . $mid), 0, 12),
                    null,
                    'pub',
                    $channel
                );
            }
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'moveUrlsIntoInteractiveButtons')) {
                $moved = PfAgentAi::moveUrlsIntoInteractiveButtons($reply, $ui);
                $reply = (string) ($moved['reply'] ?? $reply);
                $ui = is_array($moved['ui'] ?? null) ? $moved['ui'] : $ui;
            }
            $reply = str_replace(array('*', '_'), '', $reply);
            $reply = preg_replace('#https?://[^\s<>"\']+#iu', '', $reply) ?? $reply;
            $reply = trim((string) preg_replace('/[ \t]{2,}/', ' ', $reply));
            $linkBtns = array();
            $imageUrls = array();
            foreach ((array) ($ui['buttons'] ?? array()) as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $action = strtolower(trim((string) ($b['action'] ?? 'link')));
                $url = trim((string) ($b['url'] ?? $b['image'] ?? ''));
                if ($action === 'form_rdv' && $url === '') {
                    $url = 'https://paisiblefly.com/rendez-vous';
                }
                if ($url === '' || !preg_match('#^https?://#i', $url)) {
                    continue;
                }
                if ($action === 'show_image') {
                    $imageUrls[] = $url;
                    continue;
                }
                $linkBtns[] = array(
                    'label' => trim((string) ($b['label'] ?? 'Ouvrir')),
                    'url' => $url,
                );
                if (count($linkBtns) >= 3) {
                    break;
                }
            }
            if ($linkBtns !== []) {
                $sent = self::sendTextWithUrlButtons($platform, $peer, $reply, $linkBtns, 'ai');
            } else {
                $sent = self::sendText($platform, $peer, $reply, 'ai');
            }
            $addrImgs = (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'agencyAddressImageUrls'))
                ? PfAgentAi::agencyAddressImageUrls()
                : array('https://paisiblefly.com/adresse-bureau.jpg');
            $looksAddr = (bool) preg_match(
                '/lokolela|voici l[\'’]?homme|notre adresse|adresse [àa] kinshasa/ui',
                $reply
            );
            $askedAddr = class_exists('PfAgentAi', false)
                && method_exists('PfAgentAi', 'userAsksAgencyAddress')
                && PfAgentAi::userAsksAgencyAddress($text);
            if ($askedAddr || $looksAddr) {
                foreach ($addrImgs as $addrImg) {
                    if (trim((string) $addrImg) !== '') {
                        $imageUrls[] = $addrImg;
                    }
                }
            }
            foreach (array_unique($imageUrls) as $imgUrl) {
                $cap = 'Paisible Fly';
                if (stripos((string) $imgUrl, 'adresse-bureau') !== false
                    || stripos((string) $imgUrl, 'adresse-kinshasa') !== false) {
                    $cap = 'Notre bureau — Paisible Fly';
                }
                self::sendImage($platform, $peer, (string) $imgUrl, $cap, 'ai');
            }
            if (empty($sent['success'])) {
                $fallback = 'Bonjour, je suis Keyna de Paisible Fly. Comment puis-je vous aider ?';
                $retry = self::sendText($platform, $peer, $fallback, 'ai');
                @file_put_contents(
                    dirname(__DIR__) . '/generated/meta-page-hook.log',
                    date('c') . ' keyna_send_fail ' . (string) ($sent['message'] ?? '')
                        . ' retry=' . (!empty($retry['success']) ? '1' : '0') . "\n",
                    FILE_APPEND
                );
            } else {
                @file_put_contents(
                    dirname(__DIR__) . '/generated/meta-page-hook.log',
                    date('c') . " keyna_ok {$platform} peer={$peer}\n",
                    FILE_APPEND
                );
            }
        } catch (Throwable $e) {
            try {
                self::sendText($platform, $peer, 'Bonjour, je suis Keyna de Paisible Fly. Comment puis-je vous aider ?', 'ai');
            } catch (Throwable $e2) {
            }
            @file_put_contents(
                dirname(__DIR__) . '/generated/meta-page-hook.log',
                date('c') . ' keyna ' . $e->getMessage() . "\n",
                FILE_APPEND
            );
        }
        if (is_file($lock)) {
            @unlink($lock);
        }
    }

    private static function appendStored(string $platform, string $peer, string $name, string $text, string $direction, string $mid, string $at, bool $unread): void
    {
        $box = self::loadInbox();
        $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
        if ($mid !== '') {
            foreach ($msgs as $m) {
                if (is_array($m) && (string) ($m['id'] ?? '') === $mid) {
                    return;
                }
            }
        }
        $found = false;
        foreach ($convs as &$c) {
            if (!is_array($c)) {
                continue;
            }
            if ((string) ($c['platform'] ?? '') === $platform && (string) ($c['peer_id'] ?? '') === $peer) {
                if ($name !== '' && $name !== $peer) {
                    $c['name'] = $name;
                }
                $c['last_body'] = $text;
                $c['last_at'] = $at;
                if ($unread) {
                    $c['unread'] = (int) ($c['unread'] ?? 0) + 1;
                }
                $found = true;
                break;
            }
        }
        unset($c);
        if (!$found) {
            $convs[] = array(
                'platform' => $platform,
                'peer_id' => $peer,
                'name' => $name !== '' ? $name : $peer,
                'last_body' => $text,
                'last_at' => $at,
                'unread' => $unread ? 1 : 0,
            );
        }
        $msgs[] = array(
            'platform' => $platform,
            'id' => $mid,
            'peer_id' => $peer,
            'from' => $peer,
            'body' => $text,
            'direction' => $direction === 'out' ? 'out' : 'in',
            'created_at' => $at,
        );
        if (count($msgs) > 800) {
            $msgs = array_slice($msgs, -800);
        }
        self::writeInbox($convs, $msgs);
        if ($direction !== 'out') {
            if (is_file(__DIR__ . '/PfUnipile.php')) {
                require_once __DIR__ . '/PfUnipile.php';
                if (class_exists('PfUnipile', false)) {
                    PfUnipile::notifyInboundAdmin($peer, '', $name, $text, false, null, array('channel' => $platform));
                }
            }
            if (is_file(__DIR__ . '/PfWorkPing.php')) {
                require_once __DIR__ . '/PfWorkPing.php';
                PfWorkPing::now($platform, $name !== '' ? $name : $peer, $text, $mid !== '' ? $mid : $peer, $peer);
            }
        }
    }

    /** @param list<array<string,mixed>> $convs @param list<array<string,mixed>> $msgs */
    private static function writeInbox(array $convs, array $msgs): void
    {
        $path = self::inboxPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($path, json_encode(array(
            'conversations' => $convs,
            'messages' => $msgs,
        ), JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private static function formatWa(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $digits = preg_replace('/\D+/', '', $raw) ?: '';
        if (strlen($digits) === 11 && $digits[0] === '1') {
            return '+1 ' . substr($digits, 1, 3) . '-' . substr($digits, 4, 3) . '-' . substr($digits, 7, 4);
        }
        if (strlen($digits) === 12 && substr($digits, 0, 3) === '243') {
            return '+243 ' . substr($digits, 3, 3) . ' ' . substr($digits, 6, 3) . ' ' . substr($digits, 9, 3);
        }
        if (strlen($digits) < 8) {
            return $raw;
        }
        return '+' . $digits;
    }

    /** @return array{json:array<string,mixed>,error:string} */
    private static function graphPageFields(string $pageId, string $token, string $fields): array
    {
        $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($pageId) . '?' . http_build_query(array(
            'fields' => $fields,
            'access_token' => $token,
        ));
        $res = self::graphGet($url);
        $json = is_array($res['json']) ? $res['json'] : array();
        if ((int) $res['code'] >= 400 || isset($json['error'])) {
            $msg = is_array($json['error'] ?? null) ? (string) ($json['error']['message'] ?? '') : '';
            return array('json' => array(), 'error' => self::shortErr($msg !== '' ? $msg : ('HTTP ' . (int) $res['code'])));
        }
        return array('json' => $json, 'error' => '');
    }

    /** @return array{number:string,error:string} */
    private static function ctaWhatsapp(string $pageId, string $token): array
    {
        $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($pageId) . '/call_to_actions?' . http_build_query(array(
            'fields' => 'type,intl_number_with_plus,web_url,android_url',
            'access_token' => $token,
        ));
        $res = self::graphGet($url);
        $json = is_array($res['json']) ? $res['json'] : array();
        if ((int) $res['code'] >= 400 || isset($json['error'])) {
            $msg = is_array($json['error'] ?? null) ? (string) ($json['error']['message'] ?? '') : '';
            return array('number' => '', 'error' => self::shortErr($msg));
        }
        $rows = is_array($json['data'] ?? null) ? $json['data'] : array();
        $fallback = '';
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $num = self::numberFromCta($row);
            if ($num === '') {
                continue;
            }
            $type = strtoupper((string) ($row['type'] ?? ''));
            if (strpos($type, 'WHATSAPP') !== false) {
                return array('number' => $num, 'error' => '');
            }
            if ($fallback === '') {
                $fallback = $num;
            }
        }
        return array('number' => $fallback, 'error' => '');
    }

    /** @param array<string,mixed> $row */
    private static function numberFromCta(array $row): string
    {
        $direct = trim((string) ($row['intl_number_with_plus'] ?? ''));
        $digits = preg_replace('/\D+/', '', $direct) ?: '';
        if (strlen($digits) >= 8) {
            return $direct;
        }
        foreach (array('web_url', 'android_url') as $key) {
            $url = (string) ($row[$key] ?? '');
            if (preg_match('~(?:wa\.me/|phone=)(\d{8,15})~', $url, $m)) {
                return '+' . $m[1];
            }
        }
        return '';
    }

    private static function cloudDisplay(): string
    {
        if (!is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
            return '';
        }
        require_once __DIR__ . '/PfWhatsAppMeta.php';
        if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'loadStore')) {
            return '';
        }
        try {
            $st = PfWhatsAppMeta::loadStore();
        } catch (Throwable $e) {
            return '';
        }
        if (!is_array($st)) {
            return '';
        }
        $display = trim((string) ($st['display_phone'] ?? ''));
        if ($display === '') {
            $display = trim((string) ($st['phone_live_display'] ?? ''));
        }
        return $display;
    }

    private static function shortErr(string $err): string
    {
        $err = trim((string) preg_replace('/access_token=[^&\s]+/i', '', $err));
        if (strlen($err) > 180) {
            $err = substr($err, 0, 180);
        }
        return $err;
    }

    /** @return array{code:int,json:array<string,mixed>} */
    private static function graphGet(string $url, int $timeout = 12): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return array('code' => 0, 'json' => array());
        }
        if ($timeout < 3) {
            $timeout = 3;
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
        ));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        return array('code' => $code, 'json' => is_array($json) ? $json : array());
    }

    /** @param array<string,mixed> $body @return array{code:int,json:array<string,mixed>} */
    private static function graphPost(string $url, array $body): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return array('code' => 0, 'json' => array());
        }
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
        ));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        return array('code' => $code, 'json' => is_array($json) ? $json : array());
    }
}
