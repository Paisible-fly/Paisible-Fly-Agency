<?php
/**
 * Relances Keyna (WhatsApp / Messenger / Instagram / Telegram) :
 * — enregistrement auto nom + n° dans la liste Admin (nos numéros)
 * — 1 h de silence client → « êtes-vous toujours là ? » (besoin)
 * — 4 h → enregistrer le n° agence (statuts / infos)
 * — textes toujours reformulés (anti-spam)
 */
class PfKeynaAutomation
{
    public const KIND_SILENCE = 'silence';
    public const KIND_LINK = 'link_followup';
    public const KIND_WELCOME = 'welcome_save';
    public const KIND_THANKS = 'thanks_saved';
    public const KIND_FORM_THANKS = 'form_thanks';
    public const KIND_CHANNEL_FOLLOW = 'channel_follow';

    public const INTERVAL_SEC = 3600; /* 1 heure — toujours présent ? */
    public const INTERVAL_SAVE_SEC = 14400; /* 4 heures — enregistrer le n° agence */
    public const INTERVAL_CHANNEL_SEC = 1800; /* conservé (canal), non lancé auto à chaque inbound */
    public const MAX_RELANCE = 24;

    public const DEFAULT_CHANNEL_URL = 'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22';
    public const DEFAULT_AGENCY_PHONE = '+1 206 336 3900';

    public const BTN_FOLLOW = 'follow_channel';
    public const BTN_ALREADY = 'already_following';

    /* ——— Public API ——— */

    public static function onNewWhatsAppContact(string $chatId, string $phone, string $name = '', $cfg = null): void
    {
        $st = self::loadState($chatId, $phone, $cfg);
        $st['chat_id'] = $chatId;
        $st['phone'] = $phone;
        $st['name'] = trim($name) !== '' ? trim($name) : (string) ($st['name'] ?? '');
        $st['is_new_contact'] = true;
        $st['first_contact_at'] = (string) ($st['first_contact_at'] ?? date('c'));
        $st['last_activity_at'] = date('c');
        $st['contact_saved'] = !empty($st['contact_saved']);
        $st['channel_joined'] = !empty($st['channel_joined']);
        $st['channel_follow_done'] = !empty($st['channel_follow_done']);
        self::saveState($st, $cfg);
        self::scheduleSilence($chatId, $phone, $st['name'], self::INTERVAL_SEC, $cfg);
        if (empty($st['contact_saved'])) {
            self::scheduleSaveNumber($chatId, $phone, $st['name'], self::INTERVAL_SAVE_SEC, $cfg);
        }
        self::trackEvent('new_contact', $st, 'Nouveau contact WhatsApp enregistré', $cfg);
    }

    /** True si le client a déjà suivi / cliqué Suivez Nous / déjà suivi. */
    public static function channelFollowDone(array $st): bool
    {
        return !empty($st['channel_follow_done'])
            || !empty($st['channel_joined'])
            || !empty($st['channel_follow_clicked'])
            || !empty($st['already_following']);
    }

    /**
     * Boutons canal : Suivez Nous / déjà suivi — court-circuite la réponse IA si besoin.
     *
     * @return array{reply:string,ui:array<string,mixed>}|null
     */
    public static function tryChannelFollowButtonReply(
        string $chatId,
        string $phone,
        string $name,
        string $text,
        $cfg = null
    ): ?array {
        $which = self::detectChannelFollowButton($text);
        if ($which === '') {
            return null;
        }
        $st = self::loadState($chatId, $phone, $cfg);
        $st['chat_id'] = $chatId;
        $st['phone'] = $phone !== '' ? $phone : (string) ($st['phone'] ?? '');
        $st['name'] = trim($name) !== '' ? trim($name) : (string) ($st['name'] ?? '');
        $st['last_activity_at'] = date('c');
        $seed = self::seedFor($chatId . '|' . $which . '|' . microtime(true), 'chbtn');

        if ($which === self::BTN_ALREADY) {
            $st['already_following'] = true;
            $st['channel_joined'] = true;
            $st['channel_follow_done'] = true;
            $st['channel_joined_at'] = date('c');
            self::markChannelLinksDone($st);
            self::cancelPending($chatId, $phone, [self::KIND_CHANNEL_FOLLOW, self::KIND_SILENCE, self::KIND_WELCOME], $cfg);
            self::saveState($st, $cfg);
            self::trackEvent('already_following', $st, 'Client déjà abonné au canal — stop invitations', $cfg, true);
            return [
                'reply' => self::buildAlreadyFollowingAck($st['name'], $seed),
                'ui' => ['buttons' => [], 'ask_human' => false, 'handoff' => false],
            ];
        }

        /* Suivez Nous → mémoriser le clic + envoyer le lien en bouton interactif uniquement */
        $st['channel_follow_clicked'] = true;
        $st['channel_follow_done'] = true;
        $st['channel_follow_clicked_at'] = date('c');
        self::cancelPending($chatId, $phone, [self::KIND_CHANNEL_FOLLOW], $cfg);
        self::saveState($st, $cfg);
        self::trackEvent('follow_channel_click', $st, 'Clic Suivez Nous — lien canal en bouton', $cfg, true);
        $channelUrl = self::channelUrl();
        return [
            'reply' => self::buildFollowChannelAck($st['name'], $seed),
            'ui' => [
                'buttons' => [
                    ['label' => 'Ouvrir le canal', 'url' => $channelUrl, 'action' => 'link'],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    public static function detectChannelFollowButton(string $text): string
    {
        $t = trim($text);
        if ($t === '') {
            return '';
        }
        if (preg_match('/\[WA_BTN:(follow_channel|already_following|suivez_nous|deja_suivi)\]/iu', $t, $m)) {
            $id = strtolower((string) $m[1]);
            if ($id === 'already_following' || $id === 'deja_suivi') {
                return self::BTN_ALREADY;
            }
            return self::BTN_FOLLOW;
        }
        $low = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
        $low = preg_replace('/\s+/u', ' ', $low) ?? $low;
        if (preg_match('/\bd[eé]j[aà]\s*suivi\b/u', $low) && (bool) preg_match('/\[WA_BTN:/u', $t)) {
            return self::BTN_ALREADY;
        }
        if (preg_match('/\bsuivez\s*nous\b/u', $low) && (bool) preg_match('/\[WA_BTN:/u', $t)) {
            return self::BTN_FOLLOW;
        }
        return '';
    }

    /**
     * Après envoi Keyna : détecter liens d’action et programmer / reporter la relance 3 h.
     *
     * @param array<string,mixed> $ui
     */
    public static function onKeynaOutboundWithLinks(
        string $chatId,
        string $phone,
        string $name,
        string $text,
        array $ui = [],
        string $provider = 'WHATSAPP',
        $cfg = null
    ): void {
        $st = self::loadState($chatId, $phone, $cfg);
        $st['chat_id'] = $chatId;
        $st['phone'] = $phone !== '' ? $phone : (string) ($st['phone'] ?? '');
        $st['name'] = trim($name) !== '' ? trim($name) : (string) ($st['name'] ?? '');
        $st['channel'] = strtolower(trim($provider));
        $st['last_activity_at'] = date('c');
        $st['last_outbound_at'] = date('c');

        $hit = self::detectActionLink($text, $ui);
        if ($hit !== null) {
            $links = is_array($st['pending_links'] ?? null) ? $st['pending_links'] : [];
            $links[] = [
                'kind' => $hit['kind'],
                'url' => $hit['url'],
                'sent_at' => date('c'),
                'done' => false,
            ];
            /* garder les 8 derniers liens non clos */
            $st['pending_links'] = array_slice($links, -8);
        }

        /* Fin de conversation : stop rappel « non terminé » ; canal 30 min si pas encore traité */
        if (self::textLooksLikeFarewell($text)) {
            $st['first_farewell_at'] = date('c');
            $st['conversation_complete'] = true;
            self::cancelPending($chatId, $phone, [self::KIND_SILENCE], $cfg);
        }

        self::saveState($st, $cfg);

        /* Les timers 1 h / 4 h partent du dernier message CLIENT, pas de la réponse Keyna. */
        if (!empty($st['contact_saved']) && self::pendingLinksOpen($st) === []) {
            self::cancelPending($chatId, $phone, [self::KIND_WELCOME], $cfg);
        }
    }

    public static function onClientInbound(string $chatId, string $phone, string $name, string $text, $cfg = null): void
    {
        $st = self::loadState($chatId, $phone, $cfg);
        $st['chat_id'] = $chatId;
        $st['phone'] = $phone !== '' ? $phone : (string) ($st['phone'] ?? '');
        $st['name'] = trim($name) !== '' ? trim($name) : (string) ($st['name'] ?? '');
        $st['last_activity_at'] = date('c');

        /* Boutons Suivez Nous / déjà suivi — traité aussi via tryChannelFollowButtonReply */
        $followBtn = self::detectChannelFollowButton($text);
        if ($followBtn === self::BTN_ALREADY) {
            $st['already_following'] = true;
            $st['channel_joined'] = true;
            $st['channel_follow_done'] = true;
            $st['channel_joined_at'] = date('c');
            self::markChannelLinksDone($st);
            self::cancelPending($chatId, $phone, [self::KIND_CHANNEL_FOLLOW, self::KIND_SILENCE, self::KIND_WELCOME], $cfg);
            self::saveState($st, $cfg);
            self::trackEvent('already_following', $st, 'Client déjà abonné au canal', $cfg, true);
            return;
        }
        if ($followBtn === self::BTN_FOLLOW) {
            $st['channel_follow_clicked'] = true;
            $st['channel_follow_done'] = true;
            $st['channel_follow_clicked_at'] = date('c');
            self::cancelPending($chatId, $phone, [self::KIND_CHANNEL_FOLLOW], $cfg);
            self::saveState($st, $cfg);
            self::trackEvent('follow_channel_click', $st, 'Clic Suivez Nous', $cfg, true);
            return;
        }

        self::cancelPending($chatId, $phone, [self::KIND_SILENCE, self::KIND_LINK, self::KIND_WELCOME, self::KIND_CHANNEL_FOLLOW], $cfg);

        $need = trim($text);
        if ($need !== '' && mb_strlen($need, 'UTF-8') > 6 && empty(self::detectChannelFollowButton($text))) {
            if (is_file(__DIR__ . '/PfKeynaIdentity.php')) {
                require_once __DIR__ . '/PfKeynaIdentity.php';
            }
            $looks = !class_exists('PfKeynaIdentity', false) || !method_exists('PfKeynaIdentity', 'looksLikeIntent')
                || PfKeynaIdentity::looksLikeIntent($need);
            if ($looks && !self::detectContactSavedAffirmation($need)) {
                $st['last_need'] = function_exists('mb_substr')
                    ? mb_substr($need, 0, 280, 'UTF-8')
                    : substr($need, 0, 280);
            }
        }

        $saved = self::detectContactSavedAffirmation($text);
        $joined = self::detectChannelJoinedAffirmation($text);
        $linkDone = self::detectLinkDoneAffirmation($text);

        $thanksNeeded = false;
        if ($saved && empty($st['contact_saved'])) {
            $st['contact_saved'] = true;
            $st['contact_saved_at'] = date('c');
            $thanksNeeded = empty($st['channel_joined']) && !self::channelFollowDone($st);
            self::trackEvent('contact_saved', $st, 'Client a indiqué avoir enregistré le numéro', $cfg, true);
        }
        if ($joined && empty($st['channel_joined'])) {
            $st['channel_joined'] = true;
            $st['channel_follow_done'] = true;
            $st['channel_joined_at'] = date('c');
            self::markChannelLinksDone($st);
            self::trackEvent('channel_joined', $st, 'Client a indiqué avoir rejoint le canal WhatsApp', $cfg, true);
        }
        if ($linkDone) {
            self::markAllPendingLinksDone($st);
            self::trackEvent('link_done', $st, 'Client a indiqué avoir utilisé un lien', $cfg);
        }

        if (self::goalsReached($st)) {
            $st['stopped'] = true;
            $st['stop_reason'] = !empty($st['channel_joined']) ? 'channel_joined' : 'contact_saved';
            $st['stopped_at'] = date('c');
        }

        self::saveState($st, $cfg);

        if ($thanksNeeded) {
            $ack = self::buildThanksChannelMessage($st['name'], self::seedFor($chatId, 'thanks'));
            self::enqueue([
                'kind' => self::KIND_THANKS,
                'chat_id' => $chatId,
                'phone' => $st['phone'],
                'name' => $st['name'],
                'text' => $ack,
                'due_at' => time() + 8,
            ], $cfg);
        }

        /* 1 h : toujours présent ? · 4 h : enregistrer le n° (statuts) */
        self::scheduleSilence($chatId, $st['phone'], $st['name'], self::INTERVAL_SEC, $cfg);
        if (empty($st['contact_saved'])) {
            self::scheduleSaveNumber($chatId, $st['phone'], $st['name'], self::INTERVAL_SAVE_SEC, $cfg);
        }
    }

    /**
     * Nouveau contact / fin d’échange : si le rappel « enregistrer le n° » manque, renvoyer un complément.
     */
    public static function newContactSaveReminderIfNeeded(
        string $outboundText,
        string $chatId,
        string $phone,
        string $name = '',
        $cfg = null
    ): string {
        $st = self::loadState($chatId, $phone, $cfg);
        if (empty($st['is_new_contact']) && empty($st['first_contact_at'])) {
            return '';
        }
        if (!empty($st['contact_saved']) || !empty($st['channel_joined'])) {
            return '';
        }
        if (!empty($st['save_reminder_sent'])) {
            return '';
        }
        $blob = mb_strtolower($outboundText, 'UTF-8');
        $already = (bool) preg_match(
            '/enregistr|contacts|r[eé]pertoire|paisible fly\s*[–\-]\s*agency|206\s*336|12063363900/iu',
            $blob
        );
        if ($already) {
            $st['save_reminder_sent'] = true;
            self::saveState($st, $cfg);
            return '';
        }
        $agency = self::agencyPhone();
        $nameBit = trim($name) !== '' ? (' ' . trim($name)) : '';
        $variants = [
            "Avant de conclure{$nameBit} : pensez à enregistrer notre numéro {$agency} dans vos contacts (nom : Paisible Fly – Agency). Pour le canal WhatsApp, utilisez les boutons Suivez Nous / déjà suivi quand on vous les proposera.",
            "Petit geste utile{$nameBit} : ajoutez {$agency} à vos contacts sous « Paisible Fly – Agency ». Le canal officiel se rejoint via le bouton interactif Suivez Nous.",
            "Pour ne jamais nous perdre{$nameBit}, enregistrez {$agency} (Paisible Fly – Agency). Ensuite, un bouton Suivez Nous vous permettra de rejoindre notre canal sans copier de lien.",
        ];
        $msg = $variants[self::pick(self::seedFor($chatId . '|save', 'sr'), count($variants))];
        $st['save_reminder_sent'] = true;
        $st['save_reminder_at'] = date('c');
        self::saveState($st, $cfg);
        return $msg;
    }

    /** @param array<string,mixed> $st */
    public static function goalsReached(array $st): bool
    {
        /* Arrêt des relances n°/liens : (n° enregistré OU canal confirmé) ET plus de liens d’action.
         * channel_follow_done seul n’arrête pas le rappel « conversation non terminée ». */
        $doneContactOrChannel = !empty($st['channel_joined']) || !empty($st['contact_saved']);
        if (!$doneContactOrChannel) {
            return false;
        }
        return self::pendingActionLinksOpen($st) === [];
    }

    /** Liens d’action hors simple invitation canal (le canal est géré à part). */
    private static function pendingActionLinksOpen(array $st): array
    {
        $out = [];
        foreach (self::pendingLinksOpen($st) as $l) {
            if (($l['kind'] ?? '') === 'channel') {
                continue;
            }
            $out[] = $l;
        }
        return $out;
    }

    /**
     * @param list<string>|null $kinds
     */
    public static function cancelPending(string $chatId, string $phone = '', ?array $kinds = null, $cfg = null): int
    {
        $n = 0;
        $pk = self::phoneKey($phone);
        foreach (self::listQueueFiles($cfg) as $file) {
            $raw = json_decode((string) @file_get_contents($file), true);
            if (!is_array($raw)) {
                continue;
            }
            $kind = (string) ($raw['kind'] ?? '');
            if (is_array($kinds) && $kinds !== [] && !in_array($kind, $kinds, true)) {
                continue;
            }
            $sameChat = $chatId !== '' && (string) ($raw['chat_id'] ?? '') === $chatId;
            $samePhone = $pk !== '' && self::phoneKey((string) ($raw['phone'] ?? '')) === $pk;
            if ($sameChat || $samePhone) {
                @unlink($file);
                $n++;
            }
        }
        return $n;
    }

    /**
     * Point d’entrée cron.
     *
     * @return array{ok:bool,processed:int,sent:int,errors:int,details:list<string>}
     */
    public static function runDue($cfg = null): array
    {
        $processed = 0;
        $sent = 0;
        $errors = 0;
        $details = [];
        $now = time();

        foreach (self::listQueueFiles($cfg) as $file) {
            $job = json_decode((string) @file_get_contents($file), true);
            if (!is_array($job)) {
                @unlink($file);
                continue;
            }
            $due = (int) ($job['due_at'] ?? 0);
            if ($due > $now) {
                continue;
            }
            $processed++;
            @unlink($file);
            try {
                if (self::deliverJob($job, $cfg)) {
                    $sent++;
                    $details[] = 'sent:' . (string) ($job['kind'] ?? '') . ':' . (string) ($job['chat_id'] ?? '');
                    self::afterSuccessfulRelance($job, $cfg);
                } else {
                    $errors++;
                    $details[] = 'fail:' . (string) ($job['kind'] ?? '');
                    /* requeue bientôt */
                    $job['due_at'] = time() + 900;
                    $job['attempt'] = (int) ($job['attempt'] ?? 0) + 1;
                    if ((int) $job['attempt'] < 5) {
                        self::enqueue($job, $cfg);
                    }
                }
            } catch (Throwable $e) {
                $errors++;
                $details[] = 'err:' . $e->getMessage();
                self::log('runDue ' . $e->getMessage(), $cfg);
            }
        }

        return [
            'ok' => true,
            'processed' => $processed,
            'sent' => $sent,
            'errors' => $errors,
            'details' => $details,
        ];
    }

    /**
     * @return array{kind:string,url:string}|null
     */
    public static function detectActionLink(string $text, array $ui = []): ?array
    {
        $candidates = [];
        if (preg_match_all('#https?://[^\s<>"\']+#iu', $text, $m)) {
            foreach ($m[0] as $u) {
                $candidates[] = rtrim($u, '.,);]');
            }
        }
        foreach ((array) ($ui['buttons'] ?? []) as $b) {
            if (!is_array($b)) {
                continue;
            }
            $u = trim((string) ($b['url'] ?? ''));
            if ($u !== '' && preg_match('#^https?://#i', $u)) {
                $candidates[] = $u;
            }
        }
        foreach ($candidates as $url) {
            $kind = self::classifyUrl($url);
            if ($kind !== null) {
                return ['kind' => $kind, 'url' => $url];
            }
        }
        return null;
    }

    /**
     * Snapshot pour l’admin.
     *
     * @return array{states:list<array>,queue:list<array>,events:list<array>}
     */
    public static function adminSnapshot($cfg = null, int $limit = 60): array
    {
        $states = [];
        $dir = self::stateDir($cfg);
        foreach (@glob($dir . '/*.json') ?: [] as $f) {
            $row = json_decode((string) @file_get_contents($f), true);
            if (is_array($row)) {
                $states[] = $row;
            }
        }
        usort($states, static function ($a, $b) {
            return strcmp((string) ($b['last_activity_at'] ?? ''), (string) ($a['last_activity_at'] ?? ''));
        });
        $queue = [];
        foreach (self::listQueueFiles($cfg) as $f) {
            $row = json_decode((string) @file_get_contents($f), true);
            if (is_array($row)) {
                $queue[] = $row;
            }
        }
        usort($queue, static function ($a, $b) {
            return ((int) ($a['due_at'] ?? 0)) <=> ((int) ($b['due_at'] ?? 0));
        });
        return [
            'states' => array_slice($states, 0, $limit),
            'queue' => array_slice($queue, 0, $limit),
            'events' => self::readEvents($cfg, $limit),
        ];
    }

    public static function onFormSubmitted(string $formType, array $data, $cfg = null): void
    {
        $phone = trim((string) ($data['telephone'] ?? $data['phone'] ?? ''));
        $nom = trim((string) ($data['nom'] ?? $data['name'] ?? ''));
        $code = trim((string) ($data['code'] ?? $data['dossier'] ?? ''));
        if ($phone === '') {
            return;
        }
        /* Texte varié (anti-spam) via PfWaNotify si dispo */
        if (is_file(__DIR__ . '/PfWaNotify.php')) {
            require_once __DIR__ . '/PfWaNotify.php';
            if (class_exists('PfWaNotify', false)) {
                $label = $formType;
                if (is_file(__DIR__ . '/PfKeynaForms.php')) {
                    require_once __DIR__ . '/PfKeynaForms.php';
                    if (class_exists('PfKeynaForms', false) && method_exists('PfKeynaForms', 'formLabel')) {
                        $label = PfKeynaForms::formLabel($formType);
                    }
                }
                $pdf = trim((string) ($data['pdf'] ?? $data['pdf_path'] ?? ''));
                try {
                    PfWaNotify::notifyFormAck($phone, $label, $code, $nom, $pdf, $cfg, 'keyna|' . $formType . '|' . $code);
                    return;
                } catch (Throwable $e) {
                    /* fallback ci-dessous */
                }
            }
        }
        $text = self::buildFormThanksMessage($formType, $nom, $code, false);
        self::enqueue([
            'kind' => self::KIND_FORM_THANKS,
            'dedupe' => $formType . '_' . $code,
            'phone' => $phone,
            'name' => $nom,
            'text' => $text,
            'form_type' => $formType,
            'due_at' => time() + 20,
        ], $cfg);
    }

    /* ——— Internals ——— */

    private static function afterSuccessfulRelance(array $job, $cfg = null): void
    {
        $kind = (string) ($job['kind'] ?? '');
        if (!in_array($kind, [self::KIND_SILENCE, self::KIND_LINK, self::KIND_WELCOME, self::KIND_CHANNEL_FOLLOW], true)) {
            return;
        }
        $chatId = (string) ($job['chat_id'] ?? '');
        $phone = (string) ($job['phone'] ?? '');
        $st = self::loadState($chatId, $phone, $cfg);
        $count = (int) ($st['relance_count'] ?? 0) + 1;
        $st['relance_count'] = $count;
        $st['last_relance_at'] = date('c');
        $st['last_relance_text'] = (string) ($job['text'] ?? '');
        if ($kind === self::KIND_CHANNEL_FOLLOW) {
            $st['channel_follow_sent_at'] = date('c');
            $st['channel_follow_sent'] = true;
        }
        self::saveState($st, $cfg);
        self::trackEvent('relance_sent', $st, 'Relance #' . $count . ' (' . $kind . ')', $cfg, true);

        if (self::goalsReached($st)) {
            return;
        }
        if ($count >= self::MAX_RELANCE) {
            $st['stopped'] = true;
            $st['stop_reason'] = 'max_relance';
            self::saveState($st, $cfg);
            return;
        }
        /* 1 h et 4 h : un envoi chacun, pas de boucle. */
        if ($kind === self::KIND_SILENCE || $kind === self::KIND_WELCOME || $kind === self::KIND_CHANNEL_FOLLOW) {
            return;
        }
        if ($kind === self::KIND_LINK && !self::goalsReached($st)) {
            self::scheduleSilence($chatId, $phone, (string) ($st['name'] ?? ''), self::INTERVAL_SEC, $cfg);
        }
    }

    private static function scheduleSilence(
        string $chatId,
        string $phone,
        string $name,
        int $delaySec,
        $cfg = null,
        ?array $linkHit = null
    ): void {
        if ($phone === '' && $chatId === '') {
            return;
        }
        $st = self::loadState($chatId, $phone, $cfg);
        if (!empty($st['stopped']) || self::goalsReached($st)) {
            return;
        }
        /* Conversation clôturée (farewell) et rien à suivre → pas de relance « non terminé » */
        if (!empty($st['conversation_complete'])
            && empty($st['contact_saved'])
            && self::pendingActionLinksOpen($st) === []
            && self::channelFollowDone($st)
        ) {
            return;
        }
        $seed = self::seedFor($chatId . '|' . $phone . '|' . time() . '|' . ((int) ($st['relance_count'] ?? 0)), 'silence');
        $text = self::buildSilenceRelanceMessage($st, $seed, $linkHit);
        /* Anti-spam : jamais le même texte que la dernière relance */
        $prev = trim((string) ($st['last_relance_text'] ?? ''));
        $tries = 0;
        while ($prev !== '' && self::normalizeCmp($prev) === self::normalizeCmp($text) && $tries < 6) {
            $seed = self::seedFor($chatId . microtime(true) . $tries, 'silence_rw');
            $text = self::buildSilenceRelanceMessage($st, $seed, $linkHit);
            $tries++;
        }
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'diversifyReplyAlways')) {
            $text = PfAgentAi::diversifyReplyAlways($text, $seed . '|div');
        }
        $silenceButtons = [];
        self::enqueue([
            'kind' => self::KIND_SILENCE,
            'chat_id' => $chatId,
            'phone' => $phone,
            'name' => $name,
            'text' => $text,
            'action_kind' => $linkHit['kind'] ?? '',
            'action_url' => $linkHit['url'] ?? '',
            'buttons' => $silenceButtons,
            'seed' => $seed,
            'due_at' => time() + max(60, $delaySec),
        ], $cfg);
    }

    private static function scheduleSaveNumber(
        string $chatId,
        string $phone,
        string $name,
        int $delaySec,
        $cfg = null
    ): void {
        if ($phone === '' && $chatId === '') {
            return;
        }
        $st = self::loadState($chatId, $phone, $cfg);
        if (!empty($st['stopped']) || !empty($st['contact_saved'])) {
            return;
        }
        $seed = self::seedFor($chatId . '|' . $phone . '|save4h|' . time(), 'save4h');
        $text = self::buildSaveNumberMessage($st, $seed);
        $prev = trim((string) ($st['last_relance_text'] ?? ''));
        $tries = 0;
        while ($prev !== '' && self::normalizeCmp($prev) === self::normalizeCmp($text) && $tries < 6) {
            $seed = self::seedFor($chatId . microtime(true) . $tries, 'save4h_rw');
            $text = self::buildSaveNumberMessage($st, $seed);
            $tries++;
        }
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'diversifyReplyAlways')) {
            $text = PfAgentAi::diversifyReplyAlways($text, $seed . '|savediv');
        }
        self::enqueue([
            'kind' => self::KIND_WELCOME,
            'chat_id' => $chatId,
            'phone' => $phone,
            'name' => $name,
            'text' => $text,
            'seed' => $seed,
            'due_at' => time() + max(60, $delaySec),
        ], $cfg);
    }

    /** @param array<string,mixed> $st */
    public static function buildSaveNumberMessage(array $st, string $seed): string
    {
        $name = trim((string) ($st['name'] ?? ''));
        $nameBit = $name !== '' ? (' ' . $name) : '';
        $agency = self::agencyPhone();
        $openers = [
            "Bonjour{$nameBit} 👋",
            "Hello{$nameBit},",
            "Petit message{$nameBit} —",
            "Rebonjour{$nameBit},",
            "Keyna de Paisible Fly{$nameBit} —",
        ];
        $bodies = [
            "Pour rester toujours informé(e) (offres, actus et nos statuts WhatsApp), enregistrez notre numéro {$agency} dans vos contacts, sous le nom « Paisible Fly – Agency ».",
            "Un geste utile : ajoutez {$agency} à votre répertoire (nom : Paisible Fly – Agency). Ainsi vous verrez nos statuts et nos infos même hors discussion.",
            "Afin de ne rien manquer de nos statuts et nouveautés, enregistrez {$agency} comme « Paisible Fly – Agency » dans vos contacts.",
            "Enregistrez notre WhatsApp {$agency} (Paisible Fly – Agency) : vous resterez informé(e) via nos statuts et nos messages.",
            "Pour garder le contact et voir nos statuts WhatsApp, sauvez {$agency} dans vos contacts — nom : Paisible Fly – Agency.",
        ];
        $closers = [
            "Dites-moi simplement « c’est enregistré » une fois que c’est fait.",
            "Un petit « oui » ici suffit quand le contact est ajouté.",
            "Merci d’avance — je reste disponible ensuite.",
        ];
        return trim(
            $openers[self::pick($seed, count($openers))] . "\n\n"
            . $bodies[self::pick($seed . 'b', count($bodies))] . "\n\n"
            . $closers[self::pick($seed . 'x', count($closers))]
        );
    }

    private static function scheduleChannelFollow(
        string $chatId,
        string $phone,
        string $name,
        int $delaySec,
        $cfg = null
    ): void {
        if ($phone === '' && $chatId === '') {
            return;
        }
        $st = self::loadState($chatId, $phone, $cfg);
        if (self::channelFollowDone($st) || !empty($st['stopped'])) {
            return;
        }
        $seed = self::seedFor($chatId . '|' . $phone . '|ch30|' . time(), 'channel30');
        $text = self::buildChannelFollowInviteMessage($st, $seed);
        $prev = trim((string) ($st['last_relance_text'] ?? ''));
        $tries = 0;
        while ($prev !== '' && self::normalizeCmp($prev) === self::normalizeCmp($text) && $tries < 6) {
            $seed = self::seedFor($chatId . microtime(true) . $tries, 'channel30_rw');
            $text = self::buildChannelFollowInviteMessage($st, $seed);
            $tries++;
        }
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'diversifyReplyAlways')) {
            $text = PfAgentAi::diversifyReplyAlways($text, $seed . '|chdiv');
        }
        self::enqueue([
            'kind' => self::KIND_CHANNEL_FOLLOW,
            'chat_id' => $chatId,
            'phone' => $phone,
            'name' => $name,
            'text' => $text,
            'seed' => $seed,
            'buttons' => [
                ['label' => 'Suivez Nous', 'action' => self::BTN_FOLLOW, 'id' => self::BTN_FOLLOW, 'url' => ''],
                ['label' => 'déjà suivi', 'action' => self::BTN_ALREADY, 'id' => self::BTN_ALREADY, 'url' => ''],
            ],
            'due_at' => time() + max(60, $delaySec),
        ], $cfg);
    }

    /** @param array<string,mixed> $st */
    public static function buildChannelFollowInviteMessage(array $st, string $seed): string
    {
        $name = trim((string) ($st['name'] ?? ''));
        $nameBit = $name !== '' ? (' ' . $name) : '';
        $openers = [
            "Bonjour{$nameBit} 👋",
            "Hello{$nameBit},",
            "Petit message{$nameBit} —",
            "Rebonjour{$nameBit},",
            "{$nameBit}, une info utile :",
            "Keyna de Paisible Fly{$nameBit} —",
        ];
        $bodies = [
            "Après un moment sans message, je vous invite à rejoindre notre canal WhatsApp pour ne rien manquer de nos offres.",
            "Pour rester informé(e) de nos nouveautés et promos, rejoignez notre chaîne WhatsApp officielle.",
            "Nos offres passent d’abord sur notre canal WhatsApp — rejoignez-le pour ne rien rater.",
            "Afin de recevoir nos annonces en avant-première, intégrez notre canal WhatsApp Paisible Fly.",
            "Un clic suffit pour suivre nos offres sur le canal WhatsApp de l’agence.",
            "Pour ne manquer aucune opportunité, abonnez-vous à notre canal WhatsApp officiel.",
        ];
        $closers = [
            "Choisissez un bouton ci-dessous : *Suivez Nous* ou *déjà suivi*.",
            "Appuyez sur *Suivez Nous* pour rejoindre, ou *déjà suivi* si c’est déjà fait.",
            "Utilisez les boutons interactifs : Suivez Nous · déjà suivi.",
            "Dites-nous via les boutons : Suivez Nous, ou déjà suivi.",
        ];
        $parts = [
            $openers[self::pick($seed, count($openers))],
            '',
            $bodies[self::pick($seed . 'b', count($bodies))],
            '',
            $closers[self::pick($seed . 'c', count($closers))],
        ];
        return trim(implode("\n", $parts));
    }

    public static function buildAlreadyFollowingAck(string $name, string $seed): string
    {
        $nameBit = trim($name) !== '' ? (' ' . trim($name)) : '';
        $variants = [
            "Parfait{$nameBit} — merci ! Je ne vous proposerai plus de rejoindre le canal.",
            "Super{$nameBit}, c’est noté. Plus de rappel « Suivez Nous » de mon côté.",
            "Merci{$nameBit} pour la confirmation. Je stoppe les invitations au canal.",
            "Bien reçu{$nameBit} : vous suivez déjà le canal. Je n’insisterai plus.",
            "Compris{$nameBit} — déjà abonné(e). Aucune autre invite canal à venir.",
        ];
        return $variants[self::pick($seed, count($variants))];
    }

    public static function buildFollowChannelAck(string $name, string $seed): string
    {
        $nameBit = trim($name) !== '' ? (' ' . trim($name)) : '';
        $variants = [
            "Avec plaisir{$nameBit} ! Ouvrez le canal via le bouton ci-dessous, puis activez la cloche 🔔.",
            "Voici le bouton pour rejoindre notre canal WhatsApp{$nameBit}. Pensez à activer les notifications.",
            "Cliquez sur le bouton interactif pour accéder au canal officiel{$nameBit} — et activez la cloche.",
            "Le lien du canal est dans le bouton ci-dessous{$nameBit}. Une fois dedans, activez la 🔔.",
            "Parfait{$nameBit} — utilisez le bouton pour ouvrir le canal Paisible Fly, sans copier d’adresse.",
        ];
        return $variants[self::pick($seed, count($variants))];
    }

    /**
     * @param array<string,mixed> $job
     */
    private static function deliverJob(array $job, $cfg = null): bool
    {
        $text = trim((string) ($job['text'] ?? ''));
        if ($text === '') {
            return false;
        }
        $kind = (string) ($job['kind'] ?? '');
        /* Ne pas renvoyer l’invite canal si déjà traité entre-temps */
        $chatId = trim((string) ($job['chat_id'] ?? ''));
        $phone = trim((string) ($job['phone'] ?? ''));
        $st = self::loadState($chatId, $phone, $cfg);
        if ($kind === self::KIND_CHANNEL_FOLLOW && self::channelFollowDone($st)) {
            return true;
        }
        $prev = trim((string) ($st['last_relance_text'] ?? ''));
        if ($prev !== '' && self::normalizeCmp($prev) === self::normalizeCmp($text)) {
            $seed = self::seedFor($chatId . microtime(true), 'rewrite');
            if ($kind === self::KIND_CHANNEL_FOLLOW) {
                $text = self::buildChannelFollowInviteMessage($st, $seed);
            } else {
                $text = self::buildSilenceRelanceMessage($st, $seed, null);
            }
            $job['text'] = $text;
        }
        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
        }
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'ensureUniqueMessagingReply')) {
            $text = PfAgentAi::ensureUniqueMessagingReply(
                $chatId !== '' ? $chatId : $phone,
                $text,
                (string) ($job['seed'] ?? self::seedFor($chatId . $phone, 'dlv')),
                $cfg,
                'pub',
                'whatsapp'
            );
            $job['text'] = $text;
        }

        $buttons = is_array($job['buttons'] ?? null) ? $job['buttons'] : [];
        if ($kind === self::KIND_CHANNEL_FOLLOW && $buttons === []) {
            $buttons = [
                ['label' => 'Suivez Nous', 'action' => self::BTN_FOLLOW, 'id' => self::BTN_FOLLOW, 'url' => ''],
                ['label' => 'déjà suivi', 'action' => self::BTN_ALREADY, 'id' => self::BTN_ALREADY, 'url' => ''],
            ];
        }

        /* Meta Cloud API (numéros meta:…) — boutons interactifs */
        if (strpos($chatId, 'meta:') === 0 || ($phone !== '' && is_file(__DIR__ . '/PfWhatsAppMeta.php'))) {
            if (is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
                require_once __DIR__ . '/PfWhatsAppMeta.php';
            }
            if (class_exists('PfWhatsAppMeta', false) && method_exists('PfWhatsAppMeta', 'sendAutomationMessage')) {
                $to = $phone !== '' ? $phone : preg_replace('/^meta:/', '', $chatId);
                $sentMeta = PfWhatsAppMeta::sendAutomationMessage((string) $to, $text, $buttons, $cfg);
                if (!empty($sentMeta['ok'])) {
                    return true;
                }
            }
        }

        if (is_file(__DIR__ . '/PfUnipile.php')) {
            require_once __DIR__ . '/PfUnipile.php';
        }
        if (!class_exists('PfUnipile', false)) {
            return false;
        }

        if ($chatId !== '' && strpos($chatId, 'meta:') !== 0 && method_exists('PfUnipile', 'sendChatMessage')) {
            $sent = PfUnipile::sendChatMessage($chatId, $text, '', $cfg);
            if (!empty($sent['ok'])) {
                if (method_exists('PfUnipile', 'markRecentOutbound')) {
                    PfUnipile::markRecentOutbound($chatId, $text, $cfg);
                }
                return true;
            }
        }
        if ($phone !== '' && method_exists('PfUnipile', 'startChatByPhone')) {
            $started = PfUnipile::startChatByPhone($phone, $text, '', $cfg);
            return !empty($started['ok']);
        }
        return false;
    }

    /**
     * @param array<string,mixed> $st
     * @param array{kind?:string,url?:string}|null $linkHit
     */
    public static function buildSilenceRelanceMessage(array $st, string $seed, ?array $linkHit = null): string
    {
        $name = trim((string) ($st['name'] ?? ''));
        $nameBit = $name !== '' ? (' ' . $name) : '';
        $need = trim((string) ($st['last_need'] ?? ''));
        if ($need === '') {
            $need = trim((string) ($st['pending_intent'] ?? ''));
        }
        $needShort = '';
        if ($need !== '') {
            $needShort = function_exists('mb_substr') ? mb_substr($need, 0, 140, 'UTF-8') : substr($need, 0, 140);
            $needShort = trim(preg_replace('/\s+/', ' ', $needShort) ?? $needShort);
        }

        $greets = [
            "Bonjour{$nameBit} 👋",
            "Hello{$nameBit},",
            "Rebonjour{$nameBit},",
            "{$nameBit}, j’espère que vous allez bien.",
            "Petit message de Keyna{$nameBit} —",
            "Je repasse vers vous{$nameBit} :",
        ];
        $g = $greets[self::pick($seed, count($greets))];

        $parts = [$g, ''];

        if ($needShort !== '') {
            $unfinished = [
                "Vous m’aviez écrit au sujet de : « {$needShort} ». Êtes-vous toujours là pour qu’on en discute ?",
                "Concernant votre besoin (« {$needShort} ») : êtes-vous toujours présent(e) pour continuer ?",
                "Je reviens sur votre demande : « {$needShort} ». Souhaitez-vous qu’on poursuive maintenant ?",
                "Votre besoin n’est pas oublié (« {$needShort} »). Êtes-vous encore disponible pour en parler ?",
            ];
        } else {
            $unfinished = [
                "Je n’ai plus de message de votre côté depuis un moment. Êtes-vous toujours là pour discuter de votre besoin ?",
                "Êtes-vous toujours présent(e) pour qu’on avance sur votre demande ?",
                "Petit rappel : je reste là si vous voulez continuer notre échange. Toujours avec moi ?",
                "Vous êtes encore là ? Dites-moi si on reprend votre besoin maintenant.",
            ];
        }
        $parts[] = $unfinished[self::pick($seed . 'u', count($unfinished))];
        $parts[] = '';

        $closers = [
            'Répondez simplement ici, je reste disponible.',
            'Un petit « oui » ou « pas maintenant » me suffit.',
            'Dites-moi si on continue, je vous guide.',
            'Quand vous êtes prêt(e), un message ici suffit.',
        ];
        $parts[] = $closers[self::pick($seed . 'x', count($closers))];

        return trim(implode("\n", $parts));
    }

    private static function buildLinkFollowupQuestion(string $kind, string $url, string $seed): string
    {
        $map = [
            'rdv' => [
                'Avez-vous pu prendre votre rendez-vous avec le lien que je vous ai fourni ?',
                'Avez-vous réservé votre créneau via le lien de rendez-vous ?',
                'Le lien RDV vous a-t-il permis de finaliser votre prise de rendez-vous ?',
            ],
            'voyage' => [
                'Avez-vous pu réserver votre voyage avec le lien que je vous ai fourni ?',
                'La réservation de voyage via le lien est-elle bien lancée de votre côté ?',
                'Avez-vous avancé sur la réservation avec le lien envoyé ?',
            ],
            'bourse' => [
                'Avez-vous pu ouvrir / finaliser le formulaire bourse via le lien ?',
                'Le lien candidature bourse vous a-t-il été utile pour continuer ?',
                'Avez-vous soumis votre dossier bourse grâce au lien partagé ?',
            ],
            'channel' => [
                'Êtes-vous bien installé(e) sur notre chaîne WhatsApp ?',
                'Avez-vous rejoint le canal avec le lien fourni ?',
                'Le lien du canal WhatsApp a-t-il bien fonctionné chez vous ?',
            ],
            'assistance' => [
                'Avez-vous pu ouvrir l’assistance via le lien que je vous ai envoyé ?',
                'Le lien d’appel / assistance vous a-t-il permis de continuer ?',
            ],
            'generic' => [
                'Avez-vous pu utiliser le lien que je vous ai fourni ?',
                'Le lien envoyé tout à l’heure a-t-il bien fonctionné ?',
                'Avez-vous avancé grâce au lien partagé ?',
            ],
        ];
        $pool = $map[$kind] ?? $map['generic'];
        $q = $pool[self::pick($seed, count($pool))];
        if ($url !== '' && stripos($q, 'http') === false && $kind !== 'channel') {
            $q .= "\n" . $url;
        }
        return $q;
    }

    public static function buildThanksChannelMessage(string $name, string $seed): string
    {
        $nameBit = trim($name) !== '' ? (' ' . trim($name)) : '';
        $variants = [
            "Merci{$nameBit} d’avoir enregistré notre numéro ! Pour les offres, utilisez bientôt le bouton *Suivez Nous* vers notre canal WhatsApp, et activez la cloche 🔔.",
            "Super{$nameBit}, merci pour l’enregistrement. Rejoignez aussi le canal via le bouton interactif Suivez Nous (notifications 🔔).",
            "Parfait{$nameBit} — merci ! Si ce n’est pas encore fait, le bouton Suivez Nous ouvre notre canal officiel.",
        ];
        return $variants[self::pick($seed, count($variants))];
    }

    private static function buildFormThanksMessage(string $formType, string $nom, string $code, bool $needRdv): string
    {
        $nameBit = trim($nom) !== '' ? (' ' . trim($nom)) : '';
        $codeBit = trim($code) !== '' ? (" (réf. {$code})") : '';
        $base = "Merci{$nameBit} ! Votre formulaire {$formType}{$codeBit} est bien reçu. L’équipe Paisible Fly revient vers vous rapidement.";
        if ($needRdv) {
            $base .= "\nVous pouvez aussi planifier un rendez-vous : https://paisiblefly.com/rendez-vous";
        }
        return $base;
    }

    private static function classifyUrl(string $url): ?string
    {
        $u = strtolower($url);
        if (strpos($u, 'whatsapp.com/channel/') !== false) {
            return 'channel';
        }
        if (strpos($u, 'rendez-vous') !== false || strpos($u, 'rdv') !== false) {
            return 'rdv';
        }
        if (strpos($u, 'reservation') !== false || strpos($u, 'voyage') !== false) {
            return 'voyage';
        }
        if (strpos($u, 'bourse') !== false || strpos($u, 'formulaire-bourse') !== false) {
            return 'bourse';
        }
        if (strpos($u, 'assistance') !== false || strpos($u, 'paisiblefly.com') !== false) {
            if (strpos($u, 'assistance') !== false) {
                return 'assistance';
            }
            return 'generic';
        }
        if (preg_match('#^https?://#', $u)) {
            return 'generic';
        }
        return null;
    }

    private static function detectContactSavedAffirmation(string $text): bool
    {
        $t = mb_strtolower($text, 'UTF-8');
        return (bool) preg_match(
            '/\b(j[\'’ ]?ai (bien )?enregistr|num[eé]ro (est )?enregistr|ajout[eé] (dans|aux) (mes )?contacts|oui.{0,40}enregistr|contact (ajout|ok|fait))\b/u',
            $t
        );
    }

    private static function detectChannelJoinedAffirmation(string $text): bool
    {
        $t = mb_strtolower($text, 'UTF-8');
        if (strpos($t, 'whatsapp.com/channel/') !== false) {
            return true;
        }
        return (bool) preg_match(
            '/\b(j[\'’ ]?ai (bien )?(rejoint|rejoins)|suis (bien )?(sur|dans) (le |la )?(canal|cha[iî]ne)|oui.{0,40}(canal|cha[iî]ne)|cha[iî]ne (ok|fait|rejoint))\b/u',
            $t
        );
    }

    private static function detectLinkDoneAffirmation(string $text): bool
    {
        $t = mb_strtolower($text, 'UTF-8');
        return (bool) preg_match(
            '/\b(j[\'’ ]?ai (pu )?(r[eé]serv|pris|soumis|rempli|ouvert|cliqu[eé])|oui.{0,30}(lien|r[eé]serv|rdv|voyage|bourse)|c[\'’]?est (fait|bon|ok))\b/u',
            $t
        );
    }

    private static function textLooksLikeFarewell(string $text): bool
    {
        return (bool) preg_match('/FAREWELL|au revoir|à bientôt|bonne journ/i', $text);
    }

    /** @param array<string,mixed> $st */
    private static function pendingLinksOpen(array $st): array
    {
        $out = [];
        foreach ((array) ($st['pending_links'] ?? []) as $l) {
            if (!is_array($l) || !empty($l['done'])) {
                continue;
            }
            $out[] = $l;
        }
        return $out;
    }

    /** @param array<string,mixed> $st */
    private static function markAllPendingLinksDone(array &$st): void
    {
        $links = is_array($st['pending_links'] ?? null) ? $st['pending_links'] : [];
        foreach ($links as $i => $l) {
            if (is_array($l)) {
                $links[$i]['done'] = true;
            }
        }
        $st['pending_links'] = $links;
    }

    /** @param array<string,mixed> $st */
    private static function markChannelLinksDone(array &$st): void
    {
        $links = is_array($st['pending_links'] ?? null) ? $st['pending_links'] : [];
        foreach ($links as $i => $l) {
            if (is_array($l) && (($l['kind'] ?? '') === 'channel')) {
                $links[$i]['done'] = true;
            }
        }
        $st['pending_links'] = $links;
    }

    /**
     * @param array<string,mixed> $job
     */
    public static function enqueue(array $job, $cfg = null): string
    {
        $id = trim((string) ($job['id'] ?? ''));
        if ($id === '') {
            $id = 'kwa_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
        }
        $job['id'] = $id;
        $job['queued_at'] = date('c');
        $dir = self::queueDir($cfg);
        $path = $dir . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $id) . '.json';
        @file_put_contents($path, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        return $id;
    }

    /** @return list<string> */
    private static function listQueueFiles($cfg = null): array
    {
        $files = @glob(self::queueDir($cfg) . '/*.json') ?: [];
        sort($files);
        return $files;
    }

    /** @return array<string,mixed> */
    private static function loadState(string $chatId, string $phone, $cfg = null): array
    {
        $path = self::statePath($chatId, $phone, $cfg);
        if ($path !== '' && is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw)) {
                return $raw;
            }
        }
        return [
            'chat_id' => $chatId,
            'phone' => $phone,
            'contact_saved' => false,
            'channel_joined' => false,
            'channel_follow_done' => false,
            'channel_follow_clicked' => false,
            'already_following' => false,
            'pending_links' => [],
            'relance_count' => 0,
        ];
    }

    /** @param array<string,mixed> $st */
    private static function saveState(array $st, $cfg = null): void
    {
        $path = self::statePath((string) ($st['chat_id'] ?? ''), (string) ($st['phone'] ?? ''), $cfg);
        if ($path === '') {
            return;
        }
        $st['updated_at'] = date('c');
        @file_put_contents($path, json_encode($st, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    private static function statePath(string $chatId, string $phone, $cfg = null): string
    {
        $key = self::phoneKey($phone);
        if ($key === '' && $chatId === '') {
            return '';
        }
        $id = $key !== '' ? ('p_' . $key) : ('c_' . substr(hash('sha256', $chatId), 0, 20));
        return self::stateDir($cfg) . '/' . $id . '.json';
    }

    /**
     * @param array<string,mixed> $st
     */
    private static function trackEvent(string $type, array $st, string $label, $cfg = null, bool $mail = false): void
    {
        $row = [
            'at' => date('c'),
            'type' => $type,
            'label' => $label,
            'chat_id' => (string) ($st['chat_id'] ?? ''),
            'phone' => (string) ($st['phone'] ?? ''),
            'name' => (string) ($st['name'] ?? ''),
            'relance_count' => (int) ($st['relance_count'] ?? 0),
            'contact_saved' => !empty($st['contact_saved']),
            'channel_joined' => !empty($st['channel_joined']),
        ];
        $log = self::eventsPath($cfg);
        @file_put_contents($log, json_encode($row, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

        if (is_file(__DIR__ . '/PfAdminNotif.php')) {
            require_once __DIR__ . '/PfAdminNotif.php';
            if (class_exists('PfAdminNotif', false)) {
                PfAdminNotif::push([
                    'id' => 'keyna:relance:' . $type . ':' . date('YmdHi') . ':' . substr(md5($label), 0, 5),
                    'type' => 'keyna_relance',
                    'title' => 'Keyna · ' . $label,
                    'body' => trim(($row['name'] ?: 'Client') . ' · ' . ($row['phone'] ?: $row['chat_id'])),
                    'unread' => true,
                ]);
            }
        }

        if ($mail && is_file(__DIR__ . '/PfMail.php')) {
            require_once __DIR__ . '/PfMail.php';
            if (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml')) {
                $to = '';
                if (is_file(__DIR__ . '/PfAgentAi.php')) {
                    require_once __DIR__ . '/PfAgentAi.php';
                    if (class_exists('PfAgentAi', false)) {
                        $d = PfAgentAi::load($cfg, 'pub');
                        $to = trim((string) ($d['relance_notify_email'] ?? $d['agency_notify_email'] ?? ''));
                    }
                }
                if ($to === '') {
                    $to = 'infos@paisiblefly.com';
                }
                $html = '<p><strong>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</strong></p>'
                    . '<p>Client : ' . htmlspecialchars((string) $row['name'], ENT_QUOTES, 'UTF-8')
                    . '<br>Tél : ' . htmlspecialchars((string) $row['phone'], ENT_QUOTES, 'UTF-8')
                    . '<br>Relances : ' . (int) $row['relance_count'] . '</p>';
                try {
                    PfMail::sendHtml($to, 'Keyna Relances', '[Keyna] ' . $label, $html, []);
                } catch (Throwable $e) {
                    /* non bloquant */
                }
            }
        }
    }

    /** @return list<array<string,mixed>> */
    private static function readEvents($cfg = null, int $limit = 60): array
    {
        $path = self::eventsPath($cfg);
        if (!is_file($path)) {
            return [];
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $lines = array_slice($lines, -$limit);
        $out = [];
        foreach ($lines as $ln) {
            $row = json_decode($ln, true);
            if (is_array($row)) {
                $out[] = $row;
            }
        }
        return array_reverse($out);
    }

    private static function agencyPhone(): string
    {
        if (is_file(__DIR__ . '/PfKeynaHandoff.php')) {
            require_once __DIR__ . '/PfKeynaHandoff.php';
            if (class_exists('PfKeynaHandoff', false)) {
                return PfKeynaHandoff::agencyPhoneDisplay();
            }
        }
        return self::DEFAULT_AGENCY_PHONE;
    }

    private static function channelUrl(): string
    {
        if (is_file(__DIR__ . '/PfKeynaHandoff.php')) {
            require_once __DIR__ . '/PfKeynaHandoff.php';
            if (class_exists('PfKeynaHandoff', false)) {
                return PfKeynaHandoff::channelInviteUrl();
            }
        }
        return self::DEFAULT_CHANNEL_URL;
    }

    private static function generatedRoot($cfg = null): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        } elseif (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'generatedDir')) {
                $dir = PfAgentAi::generatedDir($cfg);
            }
        }
        return rtrim($dir, '/\\');
    }

    private static function queueDir($cfg = null): string
    {
        $d = self::generatedRoot($cfg) . '/keyna-wa-queue';
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        return $d;
    }

    private static function stateDir($cfg = null): string
    {
        $d = self::generatedRoot($cfg) . '/keyna-automation/state';
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        return $d;
    }

    private static function eventsPath($cfg = null): string
    {
        $d = self::generatedRoot($cfg) . '/keyna-automation';
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        return $d . '/events.jsonl';
    }

    public static function phoneKey(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    private static function seedFor(string $raw, string $salt): string
    {
        return substr(hash('sha256', $raw . '|' . $salt . '|' . microtime(true)), 0, 16);
    }

    private static function pick(string $seed, int $n): int
    {
        if ($n <= 1) {
            return 0;
        }
        return abs((int) sprintf('%u', crc32($seed))) % $n;
    }

    private static function normalizeCmp(string $t): string
    {
        $t = mb_strtolower(trim($t), 'UTF-8');
        $t = preg_replace('/\s+/u', ' ', $t) ?? $t;
        return $t;
    }

    private static function log(string $msg, $cfg = null): void
    {
        $path = self::generatedRoot($cfg) . '/keyna-automation/debug.log';
        @file_put_contents($path, date('c') . ' ' . $msg . "\n", FILE_APPEND | LOCK_EX);
    }
}
