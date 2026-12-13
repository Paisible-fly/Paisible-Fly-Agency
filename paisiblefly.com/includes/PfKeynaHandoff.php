<?php
/**
 * Transfert Keyna → équipe (cloche admin, WhatsApp agents, groupe équipe).
 * Anti-spam : chaque envoi est reformulé (seed + style différent).
 */
class PfKeynaHandoff
{
    public const DEFAULT_CHANNEL_URL = 'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22';
    public const DEFAULT_AGENCY_PHONE = '+1 206 336 3900';

    /**
     * @param array{
     *   client_name?:string,
     *   client_phone?:string,
     *   channel?:string,
     *   request?:string,
     *   urgent?:bool,
     *   mode?:string,
     *   chat_id?:string,
     *   summary?:string
     * } $ctx
     * @return array{ok:bool,admin_notif?:bool,wa_agents?:int,wa_group?:bool,admin_chat?:bool,details?:list<string>}
     */
    public static function notifyTeam(array $ctx, $cfg = null): array
    {
        $clientName = trim((string) ($ctx['client_name'] ?? $ctx['name'] ?? ''));
        if ($clientName === '') {
            $clientName = 'Client';
        }
        $clientPhone = trim((string) ($ctx['client_phone'] ?? $ctx['phone'] ?? ''));
        $channel = self::channelLabel((string) ($ctx['channel'] ?? 'whatsapp'));
        $request = trim((string) ($ctx['request'] ?? $ctx['summary'] ?? ''));
        if ($request === '') {
            $request = 'Demande d’assistance humaine';
        }
        $urgent = !empty($ctx['urgent']);
        $mode = strtolower(trim((string) ($ctx['mode'] ?? 'write')));
        if (!in_array($mode, ['write', 'call', 'message', 'appel'], true)) {
            $mode = 'write';
        }
        if ($mode === 'message') {
            $mode = 'write';
        }
        if ($mode === 'appel') {
            $mode = 'call';
        }
        $modeLabel = $mode === 'call' ? 'Appel téléphonique' : 'Message écrit';

        $channelKey = strtolower(trim((string) ($ctx['channel'] ?? 'whatsapp')));
        $facts = [
            'client' => $clientName,
            'phone' => $clientPhone !== '' ? $clientPhone : '—',
            'channel' => $channel,
            'channel_key' => $channelKey,
            'request' => $request,
            'urgent' => $urgent ? 'Oui' : 'Non',
            'mode' => $modeLabel,
        ];

        $details = [];
        $adminNotif = self::pushAdminBell($facts, $urgent, $cfg);
        $details[] = 'admin_bell=' . ($adminNotif ? '1' : '0');

        $adminChat = self::pushAdminTeamChat($facts, $urgent, $cfg);
        $details[] = 'admin_chat=' . ($adminChat ? '1' : '0');

        $waAgents = 0;
        $agents = self::listAgentNotifyTargets($cfg);
        $details[] = 'wa_targets=' . count($agents);
        if ($agents === []) {
            $details[] = 'wa_targets_empty=1';
        }
        $baseSeed = substr(hash('sha256', json_encode($facts, JSON_UNESCAPED_UNICODE) . '|' . microtime(true)), 0, 16);
        foreach ($agents as $i => $agent) {
            $phone = (string) ($agent['phone'] ?? '');
            if ($phone === '') {
                $details[] = 'wa_dm_skip_empty=' . (string) ($agent['id'] ?? $i);
                continue;
            }
            $seed = $baseSeed . '-a' . $i . '-' . substr(md5($phone), 0, 6);
            $text = self::buildVariedAlert($facts, $seed, (string) ($agent['name'] ?? ''));
            if (self::sendWhatsAppToPhone($phone, $text, $cfg)) {
                $waAgents++;
                $details[] = 'wa_dm_ok=' . self::phoneKey($phone) . ':' . substr((string) ($agent['name'] ?? ''), 0, 24);
            } else {
                $details[] = 'wa_dm_fail=' . self::phoneKey($phone);
            }
            /* Léger décalage pour limiter le burst identique côté WhatsApp */
            usleep(180000 + (int) (crc32($seed) % 220000));
        }

        $waGroup = false;
        $groupId = self::teamGroupChatId($cfg);
        if ($groupId !== '') {
            $groupText = self::buildVariedAlert($facts, $baseSeed . '-grp', 'équipe');
            $waGroup = self::sendWhatsAppToChat($groupId, $groupText, $cfg);
            $details[] = 'wa_group=' . ($waGroup ? '1' : '0');
        } else {
            $details[] = 'wa_group=skip_no_id';
        }

        return [
            'ok' => $adminNotif || $waAgents > 0 || $waGroup || $adminChat,
            'admin_notif' => $adminNotif,
            'wa_agents' => $waAgents,
            'wa_group' => $waGroup,
            'admin_chat' => $adminChat,
            'details' => $details,
        ];
    }

    /**
     * @param array{client:string,phone:string,channel:string,request:string,urgent:string,mode:string} $facts
     */
    public static function buildVariedAlert(array $facts, string $seed, string $agentName = ''): string
    {
        $styles = [
            "Salut{name} ! Alerte Keyna — un client demande un relais humain.",
            "Hello{name}, Keyna vient de transférer une demande d’assistance.",
            "{namePrefix}Besoin d’un agent : Keyna a ouvert un transfert.",
            "Ping équipe{name} — assistance humaine demandée via Keyna.",
            "{namePrefix}Transfert client en cours (Keyna). Merci de prendre le relais.",
            "Info urgente d’équipe{name} : un client attend un conseiller.",
        ];
        $idx = abs((int) sprintf('%u', crc32($seed))) % count($styles);
        $open = $styles[$idx];
        $nm = trim($agentName);
        $open = str_replace(
            ['{name}', '{namePrefix}'],
            [
                $nm !== '' ? (' ' . $nm) : '',
                $nm !== '' ? ($nm . ', ') : '',
            ],
            $open
        );

        $orderVariants = [
            ['client', 'request', 'phone', 'channel', 'urgent', 'mode'],
            ['request', 'client', 'channel', 'phone', 'mode', 'urgent'],
            ['client', 'channel', 'mode', 'urgent', 'phone', 'request'],
            ['urgent', 'mode', 'client', 'phone', 'channel', 'request'],
            ['channel', 'client', 'request', 'mode', 'urgent', 'phone'],
        ];
        $labels = [
            'client' => ['Client', 'Nom', 'Personne'],
            'request' => ['Demande', 'Sujet', 'Besoin'],
            'phone' => ['Téléphone', 'N° WhatsApp', 'Contact'],
            'channel' => ['Canal', 'Provenance', 'Via'],
            'urgent' => ['Urgent', 'Urgence', 'Priorité urgente'],
            'mode' => ['Mode souhaité', 'Assistance par', 'Préférence'],
        ];
        $ord = $orderVariants[abs((int) sprintf('%u', crc32($seed . 'ord'))) % count($orderVariants)];
        $labPick = abs((int) sprintf('%u', crc32($seed . 'lab'))) % 3;

        $lines = [$open, ''];
        foreach ($ord as $key) {
            $val = (string) ($facts[$key] ?? '');
            if ($val === '') {
                continue;
            }
            $lab = $labels[$key][$labPick] ?? $key;
            $lines[] = '• ' . $lab . ' : ' . $val;
        }
        $closers = [
            'Merci de répondre dès que possible.',
            'Le client peut continuer à écrire en attendant.',
            'Prenez le relais quand vous êtes disponible.',
            'Message aussi visible dans l’admin (cloche).',
        ];
        $lines[] = '';
        $lines[] = $closers[abs((int) sprintf('%u', crc32($seed . 'c'))) % count($closers)];
        $isWa = ($facts['channel_key'] ?? '') === 'whatsapp' || ($facts['channel'] ?? '') === 'WhatsApp';
        $phWa = (string) ($facts['phone'] ?? '');
        if ($isWa && $phWa !== '' && $phWa !== '—') {
            $waHints = [
                '📱 Client sur WhatsApp — contactez-le au ' . $phWa . ' (prenez l’initiative de lui répondre sur WhatsApp).',
                '📱 Provenance WhatsApp : appelez ou écrivez le client au ' . $phWa . '.',
                '📱 Numéro WhatsApp du client : ' . $phWa . ' — merci de le contacter directement.',
            ];
            $lines[] = '';
            $lines[] = $waHints[abs((int) sprintf('%u', crc32($seed . 'wa'))) % count($waHints)];
        }
        /* Token unique invisible pour l’anti-doublon WhatsApp (chiffres + lettres) */
        $tag = substr(strtoupper(base_convert((string) (crc32($seed . microtime(true)) & 0x7fffffff), 10, 36)), 0, 5);
        $lines[] = 'Réf. ' . $tag . '-' . substr($seed, 0, 4);

        return implode("\n", $lines);
    }

    /**
     * Destinataires WhatsApp du transfert humain :
     * — tous les administrateurs / Équipe actifs (téléphone renseigné)
     * — administrateur principal (owner) toujours inclus
     * — dédoublonnage par numéro
     *
     * @return list<array{id:string,name:string,phone:string,role?:string}>
     */
    public static function listAgentNotifyTargets($cfg = null): array
    {
        $out = [];
        $seen = [];

        $push = static function (string $id, string $name, string $phone, string $role = '') use (&$out, &$seen): void {
            $phone = trim($phone);
            $pk = self::phoneKey($phone);
            if ($pk === '' || strlen($pk) < 8 || isset($seen[$pk])) {
                return;
            }
            $seen[$pk] = true;
            $out[] = [
                'id' => $id !== '' ? $id : ('p:' . $pk),
                'name' => trim($name) !== '' ? trim($name) : 'Agent',
                'phone' => $phone,
                'role' => $role,
            ];
        };

        /* 1) Équipe admin (PfAdminUsers) — tous les actifs avec un WhatsApp */
        $users = [];
        if (is_file(__DIR__ . '/PfAdminUsers.php')) {
            require_once __DIR__ . '/PfAdminUsers.php';
            if (class_exists('PfAdminUsers', false)) {
                try {
                    if (method_exists('PfAdminUsers', 'listPublic')) {
                        $tmp = PfAdminUsers::listPublic($cfg);
                        if (is_array($tmp)) {
                            $users = $tmp;
                        }
                    }
                    if ($users === [] && method_exists('PfAdminUsers', 'listAll')) {
                        $tmp = PfAdminUsers::listAll($cfg);
                        if (is_array($tmp)) {
                            $users = $tmp;
                        }
                    }
                } catch (Throwable $e) {
                    $users = [];
                }
            }
        }

        /* 2) Fallback / complément : generated/admin-users.json */
        $path = self::adminUsersPath($cfg);
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $list = [];
            if (is_array($raw)) {
                if (isset($raw['users']) && is_array($raw['users'])) {
                    $list = $raw['users'];
                } elseif ($raw !== [] && array_keys($raw) === range(0, count($raw) - 1)) {
                    $list = $raw;
                }
            }
            foreach ($list as $u) {
                if (!is_array($u)) {
                    continue;
                }
                $users[] = $u;
            }
        }

        foreach ($users as $u) {
            if (!is_array($u)) {
                continue;
            }
            if (isset($u['active']) && !$u['active'] && empty($u['force_notify'])) {
                continue;
            }
            $phone = self::pickUserPhone($u);
            if ($phone === '') {
                continue;
            }
            $push(
                (string) ($u['id'] ?? ''),
                (string) ($u['name'] ?? $u['nom'] ?? ''),
                $phone,
                (string) ($u['role'] ?? 'Administrateur')
            );
        }

        /* 3) Administrateur principal (owner) — toujours inclus */
        $owner = self::principalAdminTarget($cfg);
        if ($owner !== null) {
            $push(
                (string) ($owner['id'] ?? 'owner'),
                (string) ($owner['name'] ?? 'Administrateur principal'),
                (string) ($owner['phone'] ?? ''),
                'Directeur'
            );
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $u
     */
    private static function pickUserPhone(array $u): string
    {
        foreach (['phone', 'telephone', 'whatsapp', 'mobile', 'tel', 'wa_phone'] as $k) {
            $p = trim((string) ($u[$k] ?? ''));
            if ($p !== '' && strlen(self::phoneKey($p)) >= 8) {
                return $p;
            }
        }
        return '';
    }

    /**
     * Admin principal : réglage Agent AI + config + profil owner.
     *
     * @return array{id:string,name:string,phone:string}|null
     */
    public static function principalAdminTarget($cfg = null): ?array
    {
        $phone = '';
        $name = 'Tayler Lundvall';

        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false)) {
                $d = PfAgentAi::load($cfg, 'pub');
                $phone = trim((string) ($d['owner_whatsapp_phone'] ?? ''));
                if ($phone === '') {
                    /* Repli : numéro agence (souvent le WA principal) */
                    $phone = trim((string) ($d['agency_whatsapp_phone'] ?? ''));
                }
                $n = trim((string) ($d['owner_display_name'] ?? ''));
                if ($n !== '') {
                    $name = $n;
                }
            }
        }

        if (is_array($cfg)) {
            foreach (['owner_whatsapp_phone', 'owner_phone', 'admin_whatsapp', 'principal_whatsapp'] as $k) {
                if ($phone === '' && !empty($cfg[$k])) {
                    $phone = trim((string) $cfg[$k]);
                }
            }
            if (!empty($cfg['owner_name'])) {
                $name = trim((string) $cfg['owner_name']);
            }
        }

        $gen = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $gen = rtrim((string) $cfg['paths']['generated'], '/\\');
        }
        foreach (['owner-profile.json', 'admin-owner.json'] as $fn) {
            $fp = $gen . '/' . $fn;
            if (!is_file($fp)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($fp), true);
            if (!is_array($raw)) {
                continue;
            }
            if ($phone === '') {
                $phone = self::pickUserPhone($raw);
            }
            if (!empty($raw['name']) || !empty($raw['nom'])) {
                $name = trim((string) ($raw['name'] ?? $raw['nom']));
            }
        }

        if ($phone === '' || strlen(self::phoneKey($phone)) < 8) {
            return null;
        }
        return [
            'id' => 'owner',
            'name' => $name !== '' ? $name : 'Administrateur principal',
            'phone' => $phone,
        ];
    }

    public static function channelInviteUrl($cfg = null): string
    {
        $url = '';
        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false)) {
                $d = PfAgentAi::load($cfg, 'pub');
                $url = trim((string) ($d['wa_channel_invite_url'] ?? ''));
            }
        }
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return self::DEFAULT_CHANNEL_URL;
        }
        return $url;
    }

    public static function agencyPhoneDisplay($cfg = null): string
    {
        $phone = '';
        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false)) {
                $d = PfAgentAi::load($cfg, 'pub');
                $phone = trim((string) ($d['agency_whatsapp_phone'] ?? ''));
            }
        }
        return $phone !== '' ? $phone : self::DEFAULT_AGENCY_PHONE;
    }

    public static function teamGroupChatId($cfg = null): string
    {
        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false)) {
                $d = PfAgentAi::load($cfg, 'pub');
                return trim((string) ($d['wa_team_group_chat_id'] ?? ''));
            }
        }
        return '';
    }

    /**
     * Message de clôture (fin de conversation) — textes variés.
     */
    public static function buildFarewellMessage(string $clientName = '', string $seed = '', $cfg = null): string
    {
        $seed = $seed !== '' ? $seed : bin2hex(random_bytes(4));
        $channelUrl = self::channelInviteUrl($cfg);
        $agencyPhone = self::agencyPhoneDisplay($cfg);
        $nameBit = trim($clientName) !== '' ? (', ' . trim($clientName)) : '';

        $opens = [
            "Merci pour cet échange{$nameBit} ! Avant de clôturer,",
            "C’était un plaisir de vous aider{$nameBit}. Pour la suite,",
            "Parfait, on peut conclure{$nameBit}. Petite invitation utile :",
            "Je vous laisse{$nameBit} — deux gestes rapides pour rester informé(e) :",
        ];
        $open = $opens[abs((int) sprintf('%u', crc32($seed))) % count($opens)];

        $reasons = [
            "vous recevez nos offres en avant-première",
            "vous voyez les promos voyage / visa avant tout le monde",
            "vous suivez les nouveautés Paisible Fly sans manquer une alerte",
            "vous restez branché(e) sur les opportunités exclusives de l’agence",
        ];
        $reason = $reasons[abs((int) sprintf('%u', crc32($seed . 'r'))) % count($reasons)];

        return $open . "\n\n"
            . "1) Enregistrez notre numéro {$agencyPhone} dans vos contacts (nom suggéré : Paisible Fly – Agency).\n\n"
            . "2) Rejoignez notre Canal WhatsApp officiel :\n{$channelUrl}\n\n"
            . "Pourquoi le rejoindre ? Pour que {$reason}.\n\n"
            . "3) Une fois dans le canal, pensez à activer la cloche 🔔 des notifications pour ne rien manquer.\n\n"
            . "À très bientôt avec Paisible Fly !";
    }

    /**
     * @param array{client:string,phone:string,channel:string,request:string,urgent:string,mode:string} $facts
     */
    private static function pushAdminBell(array $facts, bool $urgent, $cfg = null): bool
    {
        $body = $facts['client'] . ' · ' . $facts['channel']
            . ' · ' . $facts['mode']
            . ($facts['phone'] !== '—' ? ' · ' . $facts['phone'] : '')
            . ' — ' . $facts['request'];
        $isWa = ($facts['channel_key'] ?? '') === 'whatsapp' || ($facts['channel'] ?? '') === 'WhatsApp';
        if ($isWa && ($facts['phone'] ?? '') !== '' && $facts['phone'] !== '—') {
            $body .= ' · Contactez le client sur WhatsApp (' . $facts['phone'] . ')';
        }

        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'notifyAdminEvent')) {
                return (bool) PfAgentAi::notifyAdminEvent(
                    $urgent ? 'human_urgent' : 'human',
                    $body
                );
            }
        }
        if (!is_file(__DIR__ . '/PfAdminNotif.php')) {
            return false;
        }
        require_once __DIR__ . '/PfAdminNotif.php';
        if (!class_exists('PfAdminNotif', false)) {
            return false;
        }
        return (bool) PfAdminNotif::push([
            'id' => 'keyna:handoff:' . date('YmdHis') . ':' . substr(md5($body), 0, 6),
            'type' => 'agent_human',
            'title' => $urgent ? 'Assistance humaine URGENTE' : 'Assistance humaine demandée',
            'body' => $body,
            'action' => '',
        ]);
    }

    /**
     * @param array{client:string,phone:string,channel:string,request:string,urgent:string,mode:string} $facts
     */
    private static function pushAdminTeamChat(array $facts, bool $urgent, $cfg = null): bool
    {
        if (!is_file(__DIR__ . '/PfAdminChat.php')) {
            return false;
        }
        require_once __DIR__ . '/PfAdminChat.php';
        if (!class_exists('PfAdminChat', false) || !method_exists('PfAdminChat', 'appendMessage')) {
            return false;
        }
        $text = self::buildVariedAlert($facts, 'adminchat-' . substr(md5(json_encode($facts)), 0, 8), 'équipe');
        if ($urgent) {
            $text = "🚨 URGENT\n" . $text;
        }
        try {
            $msg = PfAdminChat::appendMessage(
                'team',
                'keyna',
                'Keyna',
                'text',
                $text,
                ['system' => true, 'source' => 'keyna_handoff'],
                $cfg
            );
            return is_array($msg) && !empty($msg['id']);
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function sendWhatsAppToPhone(string $phone, string $text, $cfg = null): bool
    {
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return false;
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!class_exists('PfUnipile', false)) {
            return false;
        }
        try {
            $started = PfUnipile::startChatByPhone($phone, $text, '', $cfg);
            if (!empty($started['ok'])) {
                $chatId = trim((string) ($started['chat_id'] ?? ''));
                if ($chatId !== '' && trim($text) !== '') {
                    /* Si startChat n’a pas poussé le texte, envoi explicite */
                    if (empty($started['body']['message_id']) && method_exists('PfUnipile', 'sendChatMessage')) {
                        PfUnipile::sendChatMessage($chatId, $text, (string) ($started['account_id'] ?? ''), $cfg);
                    }
                }
                return true;
            }
            /* Fallback : chat déjà connu via phone key */
            return false;
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function sendWhatsAppToChat(string $chatId, string $text, $cfg = null): bool
    {
        $chatId = trim($chatId);
        if ($chatId === '' || trim($text) === '') {
            return false;
        }
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return false;
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!class_exists('PfUnipile', false) || !method_exists('PfUnipile', 'sendChatMessage')) {
            return false;
        }
        try {
            $sent = PfUnipile::sendChatMessage($chatId, $text, '', $cfg);
            return !empty($sent['ok']);
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function adminUsersPath($cfg = null): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        } elseif (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'generatedDir')) {
            $dir = PfAgentAi::generatedDir($cfg);
        }
        return rtrim($dir, '/\\') . '/admin-users.json';
    }

    public static function phoneKey(string $phone): string
    {
        $d = preg_replace('/\D+/', '', $phone) ?? '';
        return $d;
    }

    public static function channelLabel(string $channel): string
    {
        $c = strtolower(trim($channel));
        $map = [
            'whatsapp' => 'WhatsApp',
            'wa' => 'WhatsApp',
            'messenger' => 'Messenger',
            'instagram' => 'Instagram',
            'telegram' => 'Telegram',
            'chat' => 'Chat site',
            'voice' => 'Appel vocal',
            'unipile' => 'Messagerie',
        ];
        return $map[$c] ?? (ucfirst($c !== '' ? $c : 'Canal'));
    }

    /**
     * Parse [[HANDOFF:{...}]] et [[FAREWELL:true]] hors du texte client.
     *
     * @return array{text:string,handoff:?array,farewell:bool}
     */
    public static function parseMarkers(string $reply): array
    {
        $handoff = null;
        $farewell = false;
        $text = $reply;

        if (preg_match('/\[\[HANDOFF:(\{.*?\})\]\]/su', $text, $m)) {
            $decoded = json_decode($m[1], true);
            if (is_array($decoded)) {
                $handoff = $decoded;
            }
            $text = trim(preg_replace('/\[\[HANDOFF:\{.*?\}\]\]/su', '', $text) ?? $text);
        }
        if (preg_match('/\[\[FAREWELL:(true|1|yes)\]\]/iu', $text)) {
            $farewell = true;
            $text = trim(preg_replace('/\[\[FAREWELL:(true|1|yes)\]\]/iu', '', $text) ?? $text);
        }

        return [
            'text' => $text,
            'handoff' => $handoff,
            'farewell' => $farewell,
        ];
    }

    private static function clientMessageStateDir($cfg = null): string
    {
        $dir = dirname(__DIR__) . '/generated/keyna-client-message';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = rtrim((string) $cfg['paths']['generated'], '/\\') . '/keyna-client-message';
        } elseif (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'generatedDir')) {
                $dir = PfAgentAi::generatedDir($cfg) . '/keyna-client-message';
            }
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    private static function clientMessageStatePath(string $chatId, $cfg = null): string
    {
        $chatId = trim($chatId);
        if ($chatId === '') {
            return '';
        }
        return self::clientMessageStateDir($cfg) . '/' . substr(hash('sha256', $chatId), 0, 24) . '.json';
    }

    /**
     * Après appel manqué : le prochain message (texte ou vocal) peut être transmis à l’équipe.
     *
     * @param array{phone?:string,name?:string,reason?:string} $meta
     */
    public static function setAwaitingClientMessage(string $chatId, array $meta, $cfg = null): void
    {
        $path = self::clientMessageStatePath($chatId, $cfg);
        if ($path === '') {
            return;
        }
        $payload = [
            'chat_id' => $chatId,
            'at' => date('c'),
            'expires' => time() + 72 * 3600,
            'phone' => trim((string) ($meta['phone'] ?? '')),
            'name' => trim((string) ($meta['name'] ?? '')),
            'reason' => trim((string) ($meta['reason'] ?? 'missed_call')),
        ];
        @file_put_contents($path, json_encode($payload, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** @return array<string,mixed>|null */
    public static function getAwaitingClientMessage(string $chatId, $cfg = null): ?array
    {
        $path = self::clientMessageStatePath($chatId, $cfg);
        if ($path === '' || !is_file($path)) {
            return null;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            @unlink($path);
            return null;
        }
        $exp = (int) ($raw['expires'] ?? 0);
        if ($exp > 0 && time() > $exp) {
            @unlink($path);
            return null;
        }
        return $raw;
    }

    public static function clearAwaitingClientMessage(string $chatId, $cfg = null): void
    {
        $path = self::clientMessageStatePath($chatId, $cfg);
        if ($path !== '' && is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Message client après appel manqué (WhatsApp / Unipile).
     */
    public static function buildMissedCallClientReply(string $clientName = '', string $seed = '', $cfg = null): string
    {
        $seed = $seed !== '' ? $seed : bin2hex(random_bytes(4));
        $nameBit = trim($clientName) !== '' ? (' ' . trim($clientName)) : '';
        $opens = [
            "Bonjour{$nameBit}, je suis Keyna (Paisible Fly).",
            "Hello{$nameBit}, c’est Keyna de Paisible Fly.",
            "Bonjour{$nameBit}, merci de votre appel.",
        ];
        $open = $opens[abs((int) sprintf('%u', crc32($seed))) % count($opens)];

        return $open . "\n\n"
            . "Aucun agent humain n’a pu répondre à votre appel pour le moment.\n\n"
            . "Vous pouvez :\n"
            . "• Discuter en direct avec moi par appel web : https://paisiblefly.com/assistance-call\n"
            . "• Nous joindre au fixe aux heures d’ouverture : +243 84 444 4486\n"
            . "  (lun–ven 08h00–16h30, sam 09h15–13h00, dimanche fermé)\n\n"
            . "Si votre demande est urgente, laissez-nous votre message ici (texte ou note vocale) "
            . "et je le transmettrai immédiatement à l’équipe.";
    }

    public static function inboundLooksLikeClientMessage(string $text, bool $inboundVoice): bool
    {
        if ($inboundVoice) {
            return true;
        }
        $t = trim($text);
        if ($t === '') {
            return false;
        }
        if (mb_strlen($t, 'UTF-8') < 4) {
            return false;
        }
        if (preg_match('/^(ok|merci|salut|hello|bonjour|bonsoir|daccord|d\'accord|👍|🙏)$/iu', $t)) {
            return false;
        }
        return true;
    }

    public static function buildClientMessageForwardedAck(string $seed = ''): string
    {
        $seed = $seed !== '' ? $seed : bin2hex(random_bytes(4));
        $variants = [
            'Merci, votre message a bien été transmis à l’équipe Paisible Fly. Un conseiller vous recontactera dès que possible.',
            'C’est noté : j’ai transmis votre message à nos agents. Ils reviendront vers vous rapidement.',
            'Message bien reçu et envoyé à l’équipe. Merci pour votre patience.',
        ];
        return $variants[abs((int) sprintf('%u', crc32($seed))) % count($variants)];
    }

    /**
     * @param array{
     *   client_name?:string,
     *   client_phone?:string,
     *   channel?:string,
     *   message?:string,
     *   inbound_voice?:bool,
     *   chat_id?:string
     * } $ctx
     * @return array{ok:bool,details?:list<string>}
     */
    public static function notifyClientMessageToTeam(array $ctx, $cfg = null): array
    {
        $clientName = trim((string) ($ctx['client_name'] ?? $ctx['name'] ?? 'Client'));
        if ($clientName === '') {
            $clientName = 'Client';
        }
        $clientPhone = trim((string) ($ctx['client_phone'] ?? $ctx['phone'] ?? ''));
        $channel = self::channelLabel((string) ($ctx['channel'] ?? 'whatsapp'));
        $message = trim((string) ($ctx['message'] ?? ''));
        if ($message === '') {
            return ['ok' => false, 'details' => ['empty_message']];
        }
        $voice = !empty($ctx['inbound_voice']);
        $prefix = $voice ? '🎤 Message vocal (transcription / contenu)' : '✉️ Message client';
        $facts = [
            'client' => $clientName,
            'phone' => $clientPhone !== '' ? $clientPhone : '—',
            'channel' => $channel,
            'channel_key' => strtolower(trim((string) ($ctx['channel'] ?? 'whatsapp'))),
            'request' => $prefix . ' après appel manqué : ' . $message,
            'urgent' => 'Oui',
            'mode' => 'Message écrit',
        ];

        $details = [];
        $adminNotif = self::pushAdminBell($facts, true, $cfg);
        $details[] = 'admin_bell=' . ($adminNotif ? '1' : '0');
        $adminChat = self::pushAdminTeamChat($facts, true, $cfg);
        $details[] = 'admin_chat=' . ($adminChat ? '1' : '0');

        $waAgents = 0;
        $agents = self::listAgentNotifyTargets($cfg);
        $details[] = 'wa_targets=' . count($agents);
        $baseSeed = substr(hash('sha256', $message . '|' . microtime(true)), 0, 16);
        foreach ($agents as $i => $agent) {
            $phone = (string) ($agent['phone'] ?? '');
            if ($phone === '') {
                continue;
            }
            $seed = $baseSeed . '-cm' . $i;
            $text = self::buildVariedAlert($facts, $seed, (string) ($agent['name'] ?? ''));
            if (self::sendWhatsAppToPhone($phone, $text, $cfg)) {
                $waAgents++;
                $details[] = 'wa_dm_ok=' . self::phoneKey($phone);
            } else {
                $details[] = 'wa_dm_fail=' . self::phoneKey($phone);
            }
            usleep(180000 + (int) (crc32($seed) % 220000));
        }
        $groupId = self::teamGroupChatId($cfg);
        $waGroup = false;
        if ($groupId !== '') {
            $waGroup = self::sendWhatsAppToChat($groupId, self::buildVariedAlert($facts, $baseSeed . '-grp', 'équipe'), $cfg);
            $details[] = 'wa_group=' . ($waGroup ? '1' : '0');
        }

        return [
            'ok' => $adminNotif || $adminChat || $waAgents > 0 || $waGroup,
            'wa_agents' => $waAgents,
            'details' => $details,
        ];
    }

    /**
     * Fusionne le marqueur HANDOFF avec le profil canal (ex. téléphone WhatsApp connu).
     *
     * @param array<string,mixed>|null $decoded
     * @param array{nom?:string,telephone?:string} $profile
     * @return array<string,mixed>|null
     */
    public static function normalizeHandoffEvent(?array $decoded, array $profile, string $channel, string $fallbackRequest = ''): ?array
    {
        if (!is_array($decoded) || $decoded === []) {
            return null;
        }
        $name = trim((string) ($decoded['name'] ?? $decoded['client_name'] ?? $profile['nom'] ?? ''));
        $phone = trim((string) ($decoded['phone'] ?? $decoded['client_phone'] ?? $profile['telephone'] ?? ''));
        $request = trim((string) ($decoded['request'] ?? $decoded['summary'] ?? ''));
        if ($request === '' && trim($fallbackRequest) !== '') {
            $request = mb_substr(trim($fallbackRequest), 0, 500, 'UTF-8');
        }
        $summary = trim((string) ($decoded['summary'] ?? ''));
        if ($summary === '') {
            $summary = $request;
        }
        $urgent = array_key_exists('urgent', $decoded) ? !empty($decoded['urgent']) : null;
        $mode = strtolower(trim((string) ($decoded['mode'] ?? 'write')));
        if (!in_array($mode, ['write', 'call', 'message', 'appel'], true)) {
            $mode = 'write';
        }
        if ($mode === 'message') {
            $mode = 'write';
        }
        if ($mode === 'appel') {
            $mode = 'call';
        }

        $ch = strtolower(trim($channel));
        if (($ch === 'whatsapp' || $ch === 'wa') && $phone === '') {
            $phone = trim((string) ($profile['telephone'] ?? ''));
        }

        return [
            'name' => $name,
            'phone' => $phone,
            'request' => $request,
            'summary' => $summary,
            'urgent' => $urgent === null ? false : $urgent,
            'mode' => $mode,
        ];
    }

    /**
     * Transfert autorisé seulement si nom, demande, urgence et téléphone (sauf WhatsApp avec numéro connu) sont présents.
     *
     * @param array<string,mixed> $h
     */
    public static function handoffReady(array $h, string $channel, string $knownPhone = ''): bool
    {
        $name = trim((string) ($h['name'] ?? ''));
        $request = trim((string) ($h['request'] ?? $h['summary'] ?? ''));
        $phone = trim((string) ($h['phone'] ?? ''));
        $ch = strtolower(trim($channel));
        $isWa = ($ch === 'whatsapp' || $ch === 'wa');
        if ($isWa && $phone === '' && trim($knownPhone) !== '') {
            $phone = trim($knownPhone);
        }
        if ($name === '' || $request === '') {
            return false;
        }
        if ($phone === '' && !$isWa) {
            return false;
        }
        if ($isWa && $phone === '') {
            return false;
        }
        return array_key_exists('urgent', $h);
    }
}
