<?php
/**
 * Boîte Agent AI (Keyna) — conversations clients pour l’admin.
 * Stockage : generated/agent-inbox.json
 */
class PfAgentInbox
{
    public const COOKIE = 'pf_keyna_cid';

    /** @param array<string,mixed>|null $cfg */
    public static function inboxPath($cfg = null): string
    {
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = rtrim((string) $cfg['paths']['generated'], '/\\');
        } else {
            $dir = dirname(__DIR__) . '/generated';
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/agent-inbox.json';
    }

    public static function normalizeVisitorId(string $id): string
    {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?? '';
        if (strlen($id) < 8) {
            return '';
        }
        return substr($id, 0, 64);
    }

    public static function visitorId(?string $given = null): string
    {
        $fromPayload = self::normalizeVisitorId((string) ($given ?? ''));
        if ($fromPayload !== '') {
            return $fromPayload;
        }
        $fromCookie = self::normalizeVisitorId((string) ($_COOKIE[self::COOKIE] ?? ''));
        if ($fromCookie !== '') {
            return $fromCookie;
        }
        $id = 'k_' . bin2hex(random_bytes(12));
        if (!headers_sent()) {
            @setcookie(self::COOKIE, $id, [
                'expires' => time() + 86400 * 400,
                'path' => '/',
                'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
                'httponly' => false,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE[self::COOKIE] = $id;
        return $id;
    }

    /** @param array<string,mixed>|null $cfg @return array{conversations:array<string,mixed>,messages:array<int,array<string,mixed>>} */
    public static function loadInbox($cfg = null): array
    {
        $path = self::inboxPath($cfg);
        if (!is_file($path)) {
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
    public static function saveInbox(array $data, $cfg = null): bool
    {
        $payload = [
            'conversations' => isset($data['conversations']) && is_array($data['conversations']) ? $data['conversations'] : [],
            'messages' => isset($data['messages']) && is_array($data['messages']) ? array_slice($data['messages'], -4000) : [],
            'updated_at' => date('c'),
        ];
        return (bool) @file_put_contents(
            self::inboxPath($cfg),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /** @param array<string,mixed> $profile */
    public static function displayName(array $profile, string $fallback = 'Visiteur'): string
    {
        $nom = trim((string) ($profile['nom'] ?? ($profile['name'] ?? '')));
        $genre = strtolower(trim((string) ($profile['genre'] ?? '')));
        $civ = '';
        if ($genre === 'femme') {
            $civ = 'Madame';
        } elseif ($genre === 'homme') {
            $civ = 'Monsieur';
        }
        if ($nom !== '') {
            return $civ !== '' ? ($civ . ' ' . $nom) : $nom;
        }
        return $fallback;
    }

    public static function emailKey(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function phoneKey(string $phone): string
    {
        $d = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($d) >= 9) {
            return substr($d, -9);
        }
        return $d;
    }

    /** @param array<string,mixed> $inbox */
    public static function canonicalVisitorId(string $visitorId, array $inbox): string
    {
        $vid = self::normalizeVisitorId($visitorId);
        if ($vid === '') {
            return '';
        }
        $convs = isset($inbox['conversations']) && is_array($inbox['conversations']) ? $inbox['conversations'] : [];
        if (isset($convs[$vid]) && empty($convs[$vid]['merged_into'])) {
            return $vid;
        }
        if (isset($convs[$vid]['merged_into'])) {
            $into = self::normalizeVisitorId((string) $convs[$vid]['merged_into']);
            if ($into !== '') {
                return $into;
            }
        }
        foreach ($convs as $id => $c) {
            if (!is_array($c) || !empty($c['merged_into'])) {
                continue;
            }
            $aliases = isset($c['alias_ids']) && is_array($c['alias_ids']) ? $c['alias_ids'] : [];
            foreach ($aliases as $a) {
                if (self::normalizeVisitorId((string) $a) === $vid) {
                    return (string) $id;
                }
            }
        }
        return $vid;
    }

    /** @param array<string,mixed> $inbox @return list<string> */
    public static function relatedIds(string $visitorId, array $inbox): array
    {
        $canon = self::canonicalVisitorId($visitorId, $inbox);
        $ids = [$canon];
        $convs = isset($inbox['conversations']) && is_array($inbox['conversations']) ? $inbox['conversations'] : [];
        $aliases = isset($convs[$canon]['alias_ids']) && is_array($convs[$canon]['alias_ids'])
            ? $convs[$canon]['alias_ids'] : [];
        foreach ($aliases as $a) {
            $n = self::normalizeVisitorId((string) $a);
            if ($n !== '' && !in_array($n, $ids, true)) {
                $ids[] = $n;
            }
        }
        return $ids;
    }

    /**
     * @param array<string,mixed> $profile
     * @param array<string,mixed>|null $cfg
     */
    public static function resolvePerson(string $visitorId, array $profile = [], $cfg = null): string
    {
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($visitorId, $inbox);
        if ($vid === '') {
            $vid = self::normalizeVisitorId($visitorId);
        }
        $email = self::emailKey((string) ($profile['email'] ?? ''));
        $phone = self::phoneKey((string) ($profile['telephone'] ?? ($profile['phone'] ?? '')));
        $match = '';
        foreach ($inbox['conversations'] as $id => $c) {
            if (!is_array($c) || !empty($c['merged_into'])) {
                continue;
            }
            $cid = (string) $id;
            if ($cid === $vid) {
                continue;
            }
            $p = isset($c['profile']) && is_array($c['profile']) ? $c['profile'] : [];
            $em = self::emailKey((string) ($p['email'] ?? ''));
            $ph = self::phoneKey((string) ($p['telephone'] ?? ''));
            if ($email !== '' && $em !== '' && $em === $email) {
                $match = $cid;
                break;
            }
            if ($phone !== '' && strlen($phone) >= 9 && $ph !== '' && $ph === $phone) {
                $match = $cid;
                break;
            }
        }
        if ($match !== '' && $vid !== '' && $match !== $vid) {
            $keep = $match;
            $drop = $vid;
            $keepTime = (string) ($inbox['conversations'][$keep]['last_at'] ?? '');
            $dropTime = (string) ($inbox['conversations'][$drop]['last_at'] ?? '');
            if ($dropTime !== '' && ($keepTime === '' || strcmp($dropTime, $keepTime) < 0)) {
                $tmp = $keep;
                $keep = $drop;
                $drop = $tmp;
            }
            self::mergeConversations($keep, $drop, $inbox);
            self::saveInbox($inbox, $cfg);
            return $keep;
        }
        return $vid !== '' ? $vid : self::normalizeVisitorId($visitorId);
    }

    /** @param array<string,mixed> $inbox */
    public static function mergeConversations(string $keepId, string $dropId, array &$inbox): void
    {
        $keepId = self::normalizeVisitorId($keepId);
        $dropId = self::normalizeVisitorId($dropId);
        if ($keepId === '' || $dropId === '' || $keepId === $dropId) {
            return;
        }
        if (!isset($inbox['conversations'][$keepId]) || !is_array($inbox['conversations'][$keepId])) {
            $inbox['conversations'][$keepId] = ['visitor_id' => $keepId, 'unread' => 0, 'alias_ids' => []];
        }
        $keep = $inbox['conversations'][$keepId];
        $drop = isset($inbox['conversations'][$dropId]) && is_array($inbox['conversations'][$dropId])
            ? $inbox['conversations'][$dropId] : [];
        $aliases = isset($keep['alias_ids']) && is_array($keep['alias_ids']) ? $keep['alias_ids'] : [];
        $aliases[] = $dropId;
        if (isset($drop['alias_ids']) && is_array($drop['alias_ids'])) {
            foreach ($drop['alias_ids'] as $a) {
                $aliases[] = (string) $a;
            }
        }
        $keep['alias_ids'] = array_values(array_unique(array_filter($aliases)));
        $kp = isset($keep['profile']) && is_array($keep['profile']) ? $keep['profile'] : [];
        $dp = isset($drop['profile']) && is_array($drop['profile']) ? $drop['profile'] : [];
        foreach (['nom', 'email', 'telephone', 'genre'] as $k) {
            if (trim((string) ($kp[$k] ?? '')) === '' && trim((string) ($dp[$k] ?? '')) !== '') {
                $kp[$k] = $dp[$k];
            }
        }
        if (!empty($dp['done'])) {
            $kp['done'] = true;
        }
        $keep['profile'] = $kp;
        $keep['name'] = self::displayName($kp, (string) ($keep['name'] ?? 'Visiteur'));
        $keep['unread'] = (int) ($keep['unread'] ?? 0) + (int) ($drop['unread'] ?? 0);
        if (strcmp((string) ($drop['last_at'] ?? ''), (string) ($keep['last_at'] ?? '')) > 0) {
            $keep['last_at'] = $drop['last_at'];
            $keep['last_body'] = $drop['last_body'] ?? $keep['last_body'];
        }
        $inbox['conversations'][$keepId] = $keep;
        if (isset($inbox['conversations'][$dropId])) {
            $inbox['conversations'][$dropId] = [
                'visitor_id' => $dropId,
                'merged_into' => $keepId,
                'name' => (string) ($drop['name'] ?? ''),
            ];
        }
        if (isset($inbox['messages']) && is_array($inbox['messages'])) {
            foreach ($inbox['messages'] as &$m) {
                if (is_array($m) && (string) ($m['visitor_id'] ?? '') === $dropId) {
                    $m['visitor_id'] = $keepId;
                }
            }
            unset($m);
        }
    }

    public static function isOnline(array $conv): bool
    {
        $until = strtotime((string) ($conv['online_until'] ?? '')) ?: 0;
        if ($until >= time()) {
            return true;
        }
        $seen = strtotime((string) ($conv['last_seen'] ?? '')) ?: 0;
        return $seen > 0 && (time() - $seen) < 90;
    }

    public static function isFormBusy(array $conv): bool
    {
        if (empty($conv['form_busy'])) {
            return false;
        }
        $until = strtotime((string) ($conv['form_until'] ?? '')) ?: 0;
        if ($until > 0 && $until < time()) {
            return false;
        }
        return true;
    }

    public static function isAgentWatching(array $conv): bool
    {
        $until = strtotime((string) ($conv['agent_until'] ?? '')) ?: 0;
        return $until >= time();
    }

    public static function formLabel(string $type): string
    {
        $map = [
            'rdv' => 'rendez-vous',
            'voyage' => 'réservation de voyage',
            'bourse' => 'demande de bourse',
            'annulation' => 'annulation de rendez-vous',
            'profil' => 'fiche client',
        ];
        $key = strtolower(trim($type));
        return $map[$key] ?? 'formulaire';
    }

    /**
     * @param array<string,mixed> $profile
     * @param array<string,mixed>|null $cfg
     * @return array<string,mixed>
     */
    public static function conversationFlags(string $visitorId, array $profile = [], $cfg = null): array
    {
        $vid = self::resolvePerson($visitorId, $profile, $cfg);
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($vid !== '' ? $vid : $visitorId, $inbox) ?: self::normalizeVisitorId($visitorId);
        $conv = isset($inbox['conversations'][$vid]) && is_array($inbox['conversations'][$vid])
            ? $inbox['conversations'][$vid] : [];
        $formBusy = self::isFormBusy($conv);
        $formType = $formBusy ? (string) ($conv['form_type'] ?? '') : '';
        return [
            'visitor_id' => $vid,
            'agent_watching' => self::isAgentWatching($conv),
            'form_busy' => $formBusy,
            'form_type' => $formType,
            'form_label' => $formBusy ? self::formLabel($formType) : '',
            'online' => self::isOnline($conv),
        ];
    }

    /**
     * @param array<string,mixed> $state
     * @param array<string,mixed> $profile
     * @param array<string,mixed>|null $cfg
     */
    public static function setClientFlow(string $visitorId, array $state, array $profile = [], $cfg = null): string
    {
        $vid = self::resolvePerson($visitorId, $profile, $cfg);
        if ($vid === '') {
            $vid = self::normalizeVisitorId($visitorId);
        }
        if ($vid === '') {
            return '';
        }
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($vid, $inbox) ?: $vid;
        $conv = isset($inbox['conversations'][$vid]) && is_array($inbox['conversations'][$vid])
            ? $inbox['conversations'][$vid] : ['visitor_id' => $vid, 'unread' => 0];
        $busy = !empty($state['form_busy']);
        $conv['form_busy'] = $busy;
        $conv['form_type'] = $busy ? strtolower(trim((string) ($state['form_type'] ?? ''))) : '';
        $conv['form_step'] = $busy ? trim((string) ($state['form_step'] ?? '')) : '';
        $conv['form_until'] = $busy ? date('c', time() + 120) : '';
        $inbox['conversations'][$vid] = $conv;
        self::saveInbox($inbox, $cfg);
        return $vid;
    }

    /** @param array<string,mixed>|null $cfg */
    public static function touchAgentWatch(string $visitorId, string $agentName = '', $cfg = null): string
    {
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($visitorId, $inbox) ?: self::normalizeVisitorId($visitorId);
        if ($vid === '') {
            return '';
        }
        $conv = isset($inbox['conversations'][$vid]) && is_array($inbox['conversations'][$vid])
            ? $inbox['conversations'][$vid] : ['visitor_id' => $vid, 'unread' => 0];
        $conv['agent_until'] = date('c', time() + 50);
        $conv['agent_name'] = $agentName !== '' ? $agentName : (string) ($conv['agent_name'] ?? 'Conseiller');
        $inbox['conversations'][$vid] = $conv;
        self::saveInbox($inbox, $cfg);
        return $vid;
    }

    /** @param array<string,mixed>|null $cfg */
    public static function clearAgentWatch(string $visitorId, $cfg = null): void
    {
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($visitorId, $inbox) ?: self::normalizeVisitorId($visitorId);
        if ($vid === '' || !isset($inbox['conversations'][$vid]) || !is_array($inbox['conversations'][$vid])) {
            return;
        }
        $inbox['conversations'][$vid]['agent_until'] = date('c', time() - 10);
        self::saveInbox($inbox, $cfg);
    }

    /**
     * @param array<string,mixed>|null $cfg
     * @return array{ok:bool,visitor_id?:string,message?:string,blocked?:string}
     */
    public static function canHumanReply(string $visitorId, $cfg = null): array
    {
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($visitorId, $inbox) ?: self::normalizeVisitorId($visitorId);
        if ($vid === '') {
            return ['ok' => false, 'message' => 'Conversation introuvable.'];
        }
        $conv = isset($inbox['conversations'][$vid]) && is_array($inbox['conversations'][$vid])
            ? $inbox['conversations'][$vid] : [];
        if (self::isFormBusy($conv)) {
            $label = self::formLabel((string) ($conv['form_type'] ?? ''));
            return [
                'ok' => false,
                'visitor_id' => $vid,
                'blocked' => 'form',
                'message' => 'Le robot Keyna remplit un formulaire (' . $label . ') avec le client. Patientez quelques minutes.',
            ];
        }
        return ['ok' => true, 'visitor_id' => $vid];
    }

    /** @param array<string,mixed>|null $cfg */
    public static function touchPresence(string $visitorId, array $profile = [], $cfg = null): string
    {
        $vid = self::resolvePerson($visitorId, $profile, $cfg);
        if ($vid === '') {
            return '';
        }
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($vid, $inbox) ?: $vid;
        $conv = isset($inbox['conversations'][$vid]) && is_array($inbox['conversations'][$vid])
            ? $inbox['conversations'][$vid] : ['visitor_id' => $vid, 'unread' => 0];
        $now = date('c');
        $conv['last_seen'] = $now;
        $conv['online_until'] = date('c', time() + 90);
        $inbox['conversations'][$vid] = $conv;
        self::saveInbox($inbox, $cfg);
        return $vid;
    }

    /** @param array<string,mixed>|null $cfg */
    public static function markClientRead(string $visitorId, $cfg = null): void
    {
        $inbox = self::loadInbox($cfg);
        $ids = self::relatedIds($visitorId, $inbox);
        $now = date('c');
        $changed = false;
        foreach ($inbox['messages'] as &$m) {
            if (!is_array($m)) {
                continue;
            }
            if ((string) ($m['actor'] ?? '') !== 'human') {
                continue;
            }
            if (!in_array((string) ($m['visitor_id'] ?? ''), $ids, true)) {
                continue;
            }
            if (empty($m['read_at'])) {
                $m['read_at'] = $now;
                $changed = true;
            }
        }
        unset($m);
        if ($changed) {
            self::saveInbox($inbox, $cfg);
        }
    }

    /**
     * Historique pour le client (assistance.php).
     * @param array<string,mixed>|null $cfg
     * @return array<string,mixed>
     */
    public static function publicHistory(string $visitorId, array $profile = [], $cfg = null): array
    {
        $vid = self::resolvePerson($visitorId, $profile, $cfg);
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($vid, $inbox) ?: $vid;
        $ids = self::relatedIds($vid, $inbox);
        $msgs = [];
        foreach ($inbox['messages'] as $m) {
            if (!is_array($m) || !in_array((string) ($m['visitor_id'] ?? ''), $ids, true)) {
                continue;
            }
            $msgs[] = $m;
        }
        $conv = isset($inbox['conversations'][$vid]) && is_array($inbox['conversations'][$vid])
            ? $inbox['conversations'][$vid] : [];
        $formBusy = self::isFormBusy($conv);
        $formType = $formBusy ? (string) ($conv['form_type'] ?? '') : '';
        return [
            'success' => true,
            'visitor_id' => $vid,
            'profile' => isset($conv['profile']) && is_array($conv['profile']) ? $conv['profile'] : [],
            'messages' => array_slice($msgs, -400),
            'online' => self::isOnline($conv),
            'last_seen' => (string) ($conv['last_seen'] ?? ''),
            'agent_watching' => self::isAgentWatching($conv),
            'form_busy' => $formBusy,
            'form_type' => $formType,
            'form_label' => $formBusy ? self::formLabel($formType) : '',
        ];
    }

    /**
     * @param array<string,mixed> $msg
     * @param array<string,mixed> $profile
     * @param array<string,mixed>|null $cfg
     */
    public static function appendMessage(string $visitorId, array $msg, array $profile = [], $cfg = null): string
    {
        $vid = self::resolvePerson($visitorId, $profile, $cfg);
        if ($vid === '') {
            return '';
        }
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($vid, $inbox) ?: $vid;
        $id = trim((string) ($msg['id'] ?? ('m_' . bin2hex(random_bytes(6)))));
        foreach ($inbox['messages'] as $existing) {
            if (is_array($existing) && (string) ($existing['id'] ?? '') === $id) {
                return $id;
            }
        }
        $direction = strtolower(trim((string) ($msg['direction'] ?? 'in')));
        if (!in_array($direction, ['in', 'out'], true)) {
            $direction = 'in';
        }
        $actor = strtolower(trim((string) ($msg['actor'] ?? ($direction === 'in' ? 'client' : 'ai'))));
        if (!in_array($actor, ['client', 'ai', 'human'], true)) {
            $actor = $direction === 'in' ? 'client' : 'ai';
        }
        $mediaUrl = trim((string) ($msg['media_url'] ?? ''));
        $mediaKind = strtolower(trim((string) ($msg['media_kind'] ?? '')));
        if (!in_array($mediaKind, ['audio', 'image', 'file'], true)) {
            $mediaKind = $mediaUrl !== '' ? 'file' : '';
        }
        $mediaName = trim((string) ($msg['media_name'] ?? ''));
        $audioDur = trim((string) ($msg['audio_dur'] ?? ''));
        $body = trim((string) ($msg['body'] ?? ''));
        if ($body === '' && $mediaUrl !== '') {
            if ($mediaKind === 'audio') {
                $body = '🎤 Message vocal';
            } elseif ($mediaKind === 'image') {
                $body = '📷 Photo';
            } else {
                $body = '📎 ' . ($mediaName !== '' ? $mediaName : 'Fichier');
            }
        }
        if ($body === '') {
            return '';
        }
        $row = [
            'id' => $id,
            'visitor_id' => $vid,
            'direction' => $direction,
            'actor' => $actor,
            'body' => mb_substr($body, 0, 4000, 'UTF-8'),
            'agent_name' => trim((string) ($msg['agent_name'] ?? '')),
            'media_kind' => $mediaKind,
            'media_url' => $mediaUrl,
            'media_name' => $mediaName,
            'audio_dur' => $audioDur,
            'read_at' => ($actor === 'human') ? null : date('c'),
            'timestamp' => (int) ($msg['timestamp'] ?? time()),
            'created_at' => date('c'),
        ];
        $inbox['messages'][] = $row;
        $conv = isset($inbox['conversations'][$vid]) && is_array($inbox['conversations'][$vid])
            ? $inbox['conversations'][$vid] : [];
        $conv['visitor_id'] = $vid;
        $merged = array_merge(
            isset($conv['profile']) && is_array($conv['profile']) ? $conv['profile'] : [],
            $profile
        );
        $conv['profile'] = [
            'nom' => trim((string) ($merged['nom'] ?? ($merged['name'] ?? ''))),
            'email' => strtolower(trim((string) ($merged['email'] ?? ''))),
            'telephone' => trim((string) ($merged['telephone'] ?? ($merged['phone'] ?? ''))),
            'genre' => strtolower(trim((string) ($merged['genre'] ?? ''))),
            'done' => !empty($merged['done']),
        ];
        $conv['name'] = self::displayName($conv['profile'], 'Visiteur');
        $conv['last_body'] = $row['body'];
        $conv['last_at'] = $row['created_at'];
        $conv['last_actor'] = $actor;
        if ($actor === 'client') {
            $conv['unread'] = (int) ($conv['unread'] ?? 0) + 1;
            $conv['last_seen'] = $row['created_at'];
            $conv['online_until'] = date('c', time() + 90);
        }
        if (self::looksLikeTransferBody($row['body'])) {
            $conv['inbox_status'] = 'transferred';
            $conv['transferred_at'] = $row['created_at'];
            $conv['treated_at'] = '';
        }
        $inbox['conversations'][$vid] = $conv;
        self::saveInbox($inbox, $cfg);
        return $id;
    }

    public static function looksLikeTransferBody(string $body): bool
    {
        $b = function_exists('mb_strtolower') ? mb_strtolower($body, 'UTF-8') : strtolower($body);
        if (strpos($b, 'message transféré de keyna') !== false || strpos($b, 'message transfere de keyna') !== false) {
            return true;
        }
        if (strpos($b, 'message pour l') !== false && (strpos($b, 'équipe') !== false || strpos($b, 'equipe') !== false)) {
            return true;
        }
        if (strpos($b, 'appel keyna') !== false) {
            return true;
        }
        if (strpos($b, 'assistance humaine') !== false) {
            return true;
        }
        return false;
    }

    /**
     * Conversation à traiter par un agent (transfert Keyna / demande humaine).
     * @param array<string,mixed>|null $cfg
     */
    public static function markTransferred(string $visitorId, string $note = '', $cfg = null): bool
    {
        $vid = self::normalizeVisitorId($visitorId);
        if ($vid === '') {
            return false;
        }
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($vid, $inbox) ?: $vid;
        $conv = isset($inbox['conversations'][$vid]) && is_array($inbox['conversations'][$vid])
            ? $inbox['conversations'][$vid]
            : ['visitor_id' => $vid, 'unread' => 0, 'name' => 'Visiteur', 'last_body' => '', 'last_at' => date('c')];
        $conv['visitor_id'] = $vid;
        $conv['inbox_status'] = 'transferred';
        $conv['transferred_at'] = date('c');
        $conv['treated_at'] = '';
        if ($note !== '') {
            $conv['transfer_note'] = mb_substr($note, 0, 500, 'UTF-8');
            if (trim((string) ($conv['last_body'] ?? '')) === '') {
                $conv['last_body'] = $note;
                $conv['last_at'] = date('c');
            }
        }
        $inbox['conversations'][$vid] = $conv;
        return self::saveInbox($inbox, $cfg);
    }

    /**
     * Client servi / traité par un agent.
     * @param array<string,mixed>|null $cfg
     */
    public static function markTreated(string $visitorId, $cfg = null): bool
    {
        $vid = self::normalizeVisitorId($visitorId);
        if ($vid === '') {
            return false;
        }
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($vid, $inbox) ?: $vid;
        if (!isset($inbox['conversations'][$vid]) || !is_array($inbox['conversations'][$vid])) {
            return false;
        }
        $inbox['conversations'][$vid]['inbox_status'] = 'treated';
        $inbox['conversations'][$vid]['treated_at'] = date('c');
        return self::saveInbox($inbox, $cfg);
    }

    /** @param array<string,mixed> $conv */
    public static function resolveInboxStatus(array $conv): string
    {
        $st = strtolower(trim((string) ($conv['inbox_status'] ?? '')));
        if ($st === 'treated' || $st === 'transferred') {
            return $st;
        }
        $last = (string) ($conv['last_body'] ?? '');
        if (self::looksLikeTransferBody($last)) {
            return 'transferred';
        }
        return '';
    }

    /** @param array<string,mixed> $profile @param array<string,mixed>|null $cfg */
    public static function updateProfile(string $visitorId, array $profile, $cfg = null): void
    {
        $vid = self::resolvePerson($visitorId, $profile, $cfg);
        if ($vid === '') {
            return;
        }
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($vid, $inbox) ?: $vid;
        $conv = isset($inbox['conversations'][$vid]) && is_array($inbox['conversations'][$vid])
            ? $inbox['conversations'][$vid] : ['visitor_id' => $vid, 'unread' => 0];
        $prev = isset($conv['profile']) && is_array($conv['profile']) ? $conv['profile'] : [];
        $conv['profile'] = [
            'nom' => trim((string) ($profile['nom'] ?? ($prev['nom'] ?? ''))),
            'email' => strtolower(trim((string) ($profile['email'] ?? ($prev['email'] ?? '')))),
            'telephone' => trim((string) ($profile['telephone'] ?? ($prev['telephone'] ?? ''))),
            'genre' => strtolower(trim((string) ($profile['genre'] ?? ($prev['genre'] ?? '')))),
            'done' => !empty($profile['done']) || !empty($prev['done']),
        ];
        $conv['name'] = self::displayName($conv['profile'], 'Visiteur');
        $conv['visitor_id'] = $vid;
        if (empty($conv['last_at'])) {
            $conv['last_at'] = date('c');
            $conv['last_body'] = 'Profil renseigné';
        }
        $inbox['conversations'][$vid] = $conv;
        self::saveInbox($inbox, $cfg);
    }

    /** @param array<string,mixed>|null $cfg */
    public static function markRead(string $visitorId, $cfg = null): void
    {
        $vid = self::normalizeVisitorId($visitorId);
        if ($vid === '') {
            return;
        }
        $inbox = self::loadInbox($cfg);
        if (!isset($inbox['conversations'][$vid]) || !is_array($inbox['conversations'][$vid])) {
            return;
        }
        $inbox['conversations'][$vid]['unread'] = 0;
        self::saveInbox($inbox, $cfg);
    }

    /**
     * @param array<string,mixed>|null $cfg
     * @return array<string,mixed>
     */
    public static function humanReply(string $visitorId, string $body, string $agentName = 'Conseiller', $cfg = null): array
    {
        $vid = self::normalizeVisitorId($visitorId);
        $body = trim($body);
        if ($vid === '' || $body === '') {
            return ['success' => false, 'message' => 'Message vide.'];
        }
        $gate = self::canHumanReply($vid, $cfg);
        if (empty($gate['ok'])) {
            return [
                'success' => false,
                'blocked' => (string) ($gate['blocked'] ?? 'form'),
                'message' => (string) ($gate['message'] ?? 'Patientez quelques minutes.'),
            ];
        }
        $id = self::appendMessage($vid, [
            'direction' => 'out',
            'actor' => 'human',
            'body' => $body,
            'agent_name' => $agentName !== '' ? $agentName : 'Conseiller',
        ], [], $cfg);
        self::touchAgentWatch($vid, $agentName, $cfg);
        if ($id !== '') {
            self::markTreated($vid, $cfg);
        }
        return ['success' => $id !== '', 'id' => $id];
    }

    /**
     * Messages conseiller non encore vus par le client.
     * @param array<string,mixed>|null $cfg
     * @return list<array<string,mixed>>
     */
    public static function pollHuman(string $visitorId, string $afterId = '', $cfg = null): array
    {
        $vid = self::normalizeVisitorId($visitorId);
        if ($vid === '') {
            return [];
        }
        $inbox = self::loadInbox($cfg);
        $vid = self::canonicalVisitorId($visitorId, $inbox) ?: self::normalizeVisitorId($visitorId);
        $ids = self::relatedIds($vid, $inbox);
        $all = [];
        foreach ($inbox['messages'] as $m) {
            if (!is_array($m) || !in_array((string) ($m['visitor_id'] ?? ''), $ids, true)) {
                continue;
            }
            if ((string) ($m['actor'] ?? '') !== 'human') {
                continue;
            }
            $all[] = [
                'id' => (string) ($m['id'] ?? ''),
                'body' => (string) ($m['body'] ?? ''),
                'agent_name' => (string) ($m['agent_name'] ?? 'Conseiller'),
                'created_at' => (string) ($m['created_at'] ?? ''),
                'media_kind' => (string) ($m['media_kind'] ?? ''),
                'media_url' => (string) ($m['media_url'] ?? ''),
                'media_name' => (string) ($m['media_name'] ?? ''),
                'audio_dur' => (string) ($m['audio_dur'] ?? ''),
            ];
        }
        if ($afterId === '') {
            return array_slice($all, -20);
        }
        $out = [];
        $seen = false;
        foreach ($all as $row) {
            if (!$seen) {
                if ((string) ($row['id'] ?? '') === $afterId) {
                    $seen = true;
                }
                continue;
            }
            $out[] = $row;
        }
        return $seen ? $out : array_slice($all, -20);
    }

    /**
     * Enregistre un fichier uploadé (admin ou client) dans agent-chat-media.
     * @param array<string,mixed> $file $_FILES['file']
     * @param array<string,mixed>|null $cfg
     * @return array{ok:bool,url?:string,file?:string,name?:string,kind?:string,message?:string}
     */
    public static function storeChatMedia(array $file, string $kind = 'file', $cfg = null): array
    {
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Échec de l’envoi du fichier.'];
        }
        $orig = (string) ($file['name'] ?? 'upload.bin');
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $mime = strtolower(trim((string) ($file['type'] ?? '')));
        $kind = strtolower(trim($kind));
        if (!in_array($kind, ['image', 'file', 'audio'], true)) {
            if (strpos($mime, 'image/') === 0) {
                $kind = 'image';
            } elseif (strpos($mime, 'audio/') === 0 || $mime === 'video/webm') {
                $kind = 'audio';
            } else {
                $kind = 'file';
            }
        }
        $allowed = [
            'image' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif', 'bmp'],
            'file' => ['pdf', 'doc', 'docx', 'txt', 'rtf', 'csv', 'odt'],
            'audio' => ['webm', 'ogg', 'mp3', 'm4a', 'mp4', 'wav', 'aac', 'mpeg', 'mpga', 'opus'],
        ];
        if ($ext === '' || $ext === 'bin' || $ext === 'blob') {
            if ($kind === 'audio') {
                $ext = 'webm';
            } elseif ($kind === 'image') {
                $ext = 'jpg';
            } else {
                $ext = 'bin';
            }
        }
        if (!isset($allowed[$kind]) || !in_array($ext, $allowed[$kind], true)) {
            if ($kind === 'audio') {
                $ext = 'webm';
            } elseif ($kind === 'image') {
                $ext = 'jpg';
            } else {
                return ['ok' => false, 'message' => 'Type de fichier non accepté.'];
            }
        }
        $max = $kind === 'audio' ? 15 * 1024 * 1024 : 10 * 1024 * 1024;
        if ((int) ($file['size'] ?? 0) > $max) {
            return ['ok' => false, 'message' => 'Fichier trop volumineux.'];
        }
        if (!class_exists('PfAgentAi', false) && is_file(dirname(__DIR__) . '/includes/PfAgentAi.php')) {
            require_once dirname(__DIR__) . '/includes/PfAgentAi.php';
        }
        $dir = class_exists('PfAgentAi', false)
            ? (PfAgentAi::generatedDir($cfg) . '/agent-chat-media')
            : (dirname(__DIR__) . '/generated/agent-chat-media');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $safe = 'm_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . '/' . $safe;
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || (!@move_uploaded_file($tmp, $dest) && !@copy($tmp, $dest))) {
            return ['ok' => false, 'message' => 'Impossible d’enregistrer le fichier.'];
        }
        @chmod($dest, 0644);
        return [
            'ok' => true,
            'kind' => $kind,
            'name' => $orig,
            'file' => $safe,
            'url' => '/api/agent-chat-media.php?f=' . rawurlencode($safe),
        ];
    }

    /** @param array<string,mixed>|null $cfg @return array<string,mixed> */
    public static function publicInbox($cfg = null): array
    {
        $inbox = self::loadInbox($cfg);
        $convs = [];
        foreach ($inbox['conversations'] as $id => $c) {
            if (!is_array($c) || !empty($c['merged_into'])) {
                continue;
            }
            $c['visitor_id'] = (string) ($c['visitor_id'] ?? $id);
            $c['online'] = self::isOnline($c);
            $c['last_seen'] = (string) ($c['last_seen'] ?? '');
            $c['form_busy'] = self::isFormBusy($c);
            $c['form_type'] = $c['form_busy'] ? (string) ($c['form_type'] ?? '') : '';
            $c['form_label'] = $c['form_busy'] ? self::formLabel((string) $c['form_type']) : '';
            $c['agent_watching'] = self::isAgentWatching($c);
            $c['alias_ids'] = isset($c['alias_ids']) && is_array($c['alias_ids']) ? array_values($c['alias_ids']) : [];
            $c['inbox_status'] = self::resolveInboxStatus($c);
            $convs[] = $c;
        }
        usort($convs, static function ($a, $b) {
            return strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? ''));
        });
        $transferN = 0;
        $treatedN = 0;
        foreach ($convs as $c) {
            $st = (string) ($c['inbox_status'] ?? '');
            if ($st === 'transferred') {
                $transferN++;
            } elseif ($st === 'treated') {
                $treatedN++;
            }
        }
        return [
            'success' => true,
            'conversations' => $convs,
            'messages' => array_slice($inbox['messages'], -1500),
            'count' => count($convs),
            'unread_total' => array_sum(array_map(static function ($c) {
                return (int) ($c['unread'] ?? 0);
            }, $convs)),
            'transferred_total' => $transferN,
            'treated_total' => $treatedN,
        ];
    }
}
