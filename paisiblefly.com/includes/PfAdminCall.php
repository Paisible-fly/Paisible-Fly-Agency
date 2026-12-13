<?php
/**
 * Signalisation d’appels 1:1 — Hostinger (PHP + JSON).
 * AUCUN flux audio/vidéo ici : uniquement Offer/Answer/ICE + état.
 * Média = WebRTC P2P dans le navigateur.
 * Historique chat = écrit UNIQUEMENT à la fin (hangup / reject / timeout).
 *
 * Fichier : generated/admin-chat-calls.json (TTL court, lock fichier).
 */
class PfAdminCall
{
    public const TTL = 900;          /* secondes — sessions d’appel */
    public const ENDED_KEEP = 45;    /* garder ended pour propager hangup */
    public const RING_TIMEOUT = 40;  /* sans réponse */

    public static function path($cfg = null): string
    {
        return PfAdminChat::callsPath($cfg);
    }

    /** @return array{calls:array<string,array>} */
    public static function load($cfg = null): array
    {
        $path = self::path($cfg);
        if (!is_file($path)) {
            return ['calls' => []];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw) || !isset($raw['calls']) || !is_array($raw['calls'])) {
            return ['calls' => []];
        }
        return ['calls' => $raw['calls']];
    }

    /** @param array{calls:array} $data */
    public static function save(array $data, $cfg = null): bool
    {
        $now = time();
        $calls = isset($data['calls']) && is_array($data['calls']) ? $data['calls'] : [];
        foreach ($calls as $id => $c) {
            if (!is_array($c)) {
                unset($calls[$id]);
                continue;
            }
            $ts = (int) ($c['updated_ts'] ?? 0);
            if ($ts > 0 && ($now - $ts) > self::TTL) {
                unset($calls[$id]);
            }
        }
        return (bool) @file_put_contents(
            self::path($cfg),
            json_encode(['calls' => $calls], JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    private static function push(array &$call, array $sig): void
    {
        $list = isset($call['signals']) && is_array($call['signals']) ? $call['signals'] : [];
        $list[] = $sig;
        if (count($list) > 60) {
            $list = array_slice($list, -60);
        }
        $call['signals'] = $list;
        $call['updated_ts'] = (int) ($sig['ts'] ?? time());
    }

    private static function peerOf(array $call, string $uid): string
    {
        $from = (string) ($call['from_id'] ?? '');
        $to = (string) ($call['to_id'] ?? '');
        if ($uid === $from) {
            return $to;
        }
        if ($uid === $to) {
            return $from;
        }
        return '';
    }

    private static function canAccess(array $call, string $uid, $cfg): bool
    {
        if ($uid === (string) ($call['from_id'] ?? '') || $uid === (string) ($call['to_id'] ?? '')) {
            return true;
        }
        $chat = PfAdminChat::load($cfg);
        unset($chat['_corrupt']);
        return PfAdminChat::canAccessThread((string) ($call['thread_id'] ?? ''), $uid, $chat);
    }

    private static function row(string $cid, array $c, array $mine): array
    {
        return [
            'call_id' => $cid,
            'thread_id' => (string) ($c['thread_id'] ?? ''),
            'video' => !empty($c['video']),
            'from_id' => (string) ($c['from_id'] ?? ''),
            'from_name' => (string) ($c['from_name'] ?? ''),
            'to_id' => (string) ($c['to_id'] ?? ''),
            'to_name' => (string) ($c['to_name'] ?? ''),
            'status' => (string) ($c['status'] ?? ''),
            'answered' => !empty($c['answered']),
            'end_reason' => (string) ($c['end_reason'] ?? ''),
            'signals' => $mine,
        ];
    }

    private static function resolveCallee(string $threadId, string $callerId, array $payload, $cfg): array
    {
        $toId = trim((string) ($payload['to_id'] ?? ''));
        $toName = trim((string) ($payload['to_name'] ?? ''));
        if ($toId !== '') {
            return [$toId, $toName !== '' ? $toName : $toId];
        }
        if (strpos($threadId, 'dm:') !== 0) {
            throw new InvalidArgumentException('Appel 1:1 : ouvrez une conversation directe.');
        }
        foreach (explode(':', $threadId) as $p) {
            if ($p === 'dm' || $p === '' || $p === $callerId) {
                continue;
            }
            $nm = $p;
            foreach (PfAdminChat::members($cfg, $callerId) as $m) {
                if (is_array($m) && (string) ($m['id'] ?? '') === $p) {
                    $nm = (string) ($m['name'] ?? $p);
                    break;
                }
            }
            return [$p, $nm];
        }
        throw new InvalidArgumentException('Destinataire introuvable.');
    }

    /** Historique chat uniquement ici (fin d’appel). */
    private static function finish(
        array &$call,
        string $callId,
        string $byId,
        string $reason,
        int $now,
        $cfg
    ): void {
        $call['id'] = $callId;
        $answered = !empty($call['answered']);
        $connectedTs = (int) ($call['connected_ts'] ?? 0);
        if ($connectedTs <= 0) {
            $connectedTs = (int) ($call['started_ts'] ?? $now);
        }
        $call['status'] = 'ended';
        $call['ended_ts'] = $now;
        $call['hangup_by'] = $byId;
        $call['updated_ts'] = $now;

        if ($answered) {
            $msgStatus = 'ended';
            $dur = max(0, $now - $connectedTs);
        } elseif ($reason === 'rejected') {
            $msgStatus = 'rejected';
            $dur = 0;
        } else {
            $msgStatus = 'no_answer';
            $dur = 0;
        }
        $call['end_reason'] = $msgStatus;

        self::push($call, [
            'type' => 'hangup',
            'from' => $byId,
            'to' => '*',
            'reason' => $msgStatus,
            'ts' => $now,
        ]);

        PfAdminChat::upsertCallMessage(
            (string) ($call['thread_id'] ?? ''),
            (string) ($call['from_id'] ?? $byId),
            (string) ($call['from_name'] ?? $byId),
            $callId,
            $msgStatus,
            !empty($call['video']),
            $dur,
            $cfg
        );
    }

    /**
     * Token Infobip RTC agent ↔ agent.
     * @return array<string,string>
     */
    private static function infobipRtcFor(string $myAgentId, string $myName, string $peerAgentId, $cfg): array
    {
        if (!is_file(__DIR__ . '/PfInfobipRtc.php')) {
            return [];
        }
        require_once __DIR__ . '/PfInfobipRtc.php';
        if (!class_exists('PfInfobipRtc', false)) {
            return [];
        }
        $identity = PfInfobipRtc::agentIdentity($myAgentId);
        $peerIdentity = PfInfobipRtc::agentIdentity($peerAgentId);
        $tok = PfInfobipRtc::generateToken([
            'role' => PfInfobipRtc::ROLE_AGENT,
            'identity' => $identity,
            'displayName' => $myName !== '' ? $myName : 'Conseiller',
            'timeToLive' => 3600,
        ], $cfg);
        if (empty($tok['success']) || empty($tok['token'])) {
            return [];
        }
        return [
            'token' => (string) $tok['token'],
            'identity' => (string) ($tok['identity'] ?? $identity),
            'peer_identity' => $peerIdentity,
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public static function signal(string $userId, string $userName, array $payload, $cfg = null): array
    {
        $action = strtolower(trim((string) ($payload['action'] ?? '')));
        $callId = trim((string) ($payload['call_id'] ?? ''));
        $threadId = trim((string) ($payload['thread_id'] ?? ''));
        $videoRaw = $payload['video'] ?? false;
        if (is_string($videoRaw)) {
            $video = in_array(strtolower(trim($videoRaw)), ['1', 'true', 'on', 'yes'], true);
        } else {
            $video = (bool) $videoRaw;
        }
        /* Accepte aussi sdp_json / candidate_json (FormData AJAX) */
        if (!isset($payload['sdp']) && !empty($payload['sdp_json'])) {
            $decoded = is_string($payload['sdp_json'])
                ? json_decode((string) $payload['sdp_json'], true)
                : $payload['sdp_json'];
            if (is_array($decoded)) {
                $payload['sdp'] = $decoded;
            }
        }
        if (!isset($payload['candidate']) && !empty($payload['candidate_json'])) {
            $decoded = is_string($payload['candidate_json'])
                ? json_decode((string) $payload['candidate_json'], true)
                : $payload['candidate_json'];
            if (is_array($decoded)) {
                $payload['candidate'] = $decoded;
            }
        }
        $data = self::load($cfg);
        $now = time();

        /* ——— POLL : récupérer signaux destinés à moi ——— */
        if ($action === 'poll') {
            $out = [];
            foreach ($data['calls'] as $cid => $c) {
                if (!is_array($c)) {
                    continue;
                }
                $status = (string) ($c['status'] ?? '');
                $endedTs = (int) ($c['ended_ts'] ?? 0);

                if ($status === 'ringing') {
                    $started = (int) ($c['started_ts'] ?? 0);
                    if ($started > 0 && ($now - $started) >= self::RING_TIMEOUT) {
                        self::finish($c, (string) $cid, (string) ($c['from_id'] ?? ''), 'no_answer', $now, $cfg);
                        $data['calls'][$cid] = $c;
                        $status = 'ended';
                        $endedTs = $now;
                    }
                }

                if ($status === 'ended') {
                    if ($endedTs <= 0 || ($now - $endedTs) > self::ENDED_KEEP) {
                        continue;
                    }
                    if (!self::canAccess($c, $userId, $cfg)) {
                        continue;
                    }
                    $out[] = [
                        'call_id' => (string) $cid,
                        'thread_id' => (string) ($c['thread_id'] ?? ''),
                        'video' => !empty($c['video']),
                        'from_id' => (string) ($c['from_id'] ?? ''),
                        'from_name' => (string) ($c['from_name'] ?? ''),
                        'to_id' => (string) ($c['to_id'] ?? ''),
                        'to_name' => (string) ($c['to_name'] ?? ''),
                        'status' => 'ended',
                        'answered' => !empty($c['answered']),
                        'end_reason' => (string) ($c['end_reason'] ?? 'ended'),
                        'signals' => [[
                            'type' => 'hangup',
                            'from' => (string) ($c['hangup_by'] ?? $c['from_id'] ?? ''),
                            'to' => '*',
                            'reason' => (string) ($c['end_reason'] ?? 'ended'),
                            'ts' => $endedTs ?: $now,
                        ]],
                    ];
                    continue;
                }

                if (!self::canAccess($c, $userId, $cfg)) {
                    continue;
                }

                $signals = isset($c['signals']) && is_array($c['signals']) ? $c['signals'] : [];
                $mine = [];
                $cursor = (int) ($c['cursors'][$userId] ?? 0);
                $i = 0;
                foreach ($signals as $sig) {
                    if (!is_array($sig)) {
                        continue;
                    }
                    $i++;
                    if ($i <= $cursor) {
                        continue;
                    }
                    $from = (string) ($sig['from'] ?? '');
                    $to = (string) ($sig['to'] ?? '*');
                    if ($from === $userId) {
                        continue;
                    }
                    if ($to === '*' || $to === $userId) {
                        $mine[] = $sig;
                    }
                }
                $c['cursors'][$userId] = $i;
                $data['calls'][$cid] = $c;

                if ($status === 'ringing' && (string) ($c['to_id'] ?? '') === $userId) {
                    $hasRing = false;
                    foreach ($mine as $ms) {
                        if ((string) ($ms['type'] ?? '') === 'ring') {
                            $hasRing = true;
                            break;
                        }
                    }
                    if (!$hasRing) {
                        array_unshift($mine, [
                            'type' => 'ring',
                            'from' => (string) ($c['from_id'] ?? ''),
                            'from_name' => (string) ($c['from_name'] ?? ''),
                            'to' => $userId,
                            'video' => !empty($c['video']),
                            'ts' => (int) ($c['started_ts'] ?? $now),
                        ]);
                    }
                }

                $out[] = self::row((string) $cid, $c, $mine);
            }
            self::save($data, $cfg);
            return ['success' => true, 'calls' => $out];
        }

        /* ——— START ——— */
        if ($action === 'start') {
            if ($threadId === '' || strpos($threadId, 'dm:') !== 0) {
                throw new InvalidArgumentException('Ouvrez une conversation directe pour appeler.');
            }
            [$toId, $toName] = self::resolveCallee($threadId, $userId, $payload, $cfg);
            if ($toId === '' || $toId === $userId) {
                throw new InvalidArgumentException('Destinataire invalide.');
            }

            foreach ($data['calls'] as $cid => $c) {
                if (!is_array($c)) {
                    continue;
                }
                $st = (string) ($c['status'] ?? '');
                if ($st !== 'ringing' && $st !== 'active') {
                    continue;
                }
                $a = (string) ($c['from_id'] ?? '');
                $b = (string) ($c['to_id'] ?? '');
                if ($a !== $userId && $b !== $userId && $a !== $toId && $b !== $toId) {
                    continue;
                }
                $started = (int) ($c['started_ts'] ?? 0);
                if ($started > 0 && ($now - $started) < 8 && $st === 'active') {
                    throw new InvalidArgumentException('Un appel est déjà en cours.');
                }
                self::finish($c, (string) $cid, $userId, 'hangup', $now, $cfg);
                $data['calls'][$cid] = $c;
            }

            $callId = 'c_' . bin2hex(random_bytes(8));
            $call = [
                'id' => $callId,
                'thread_id' => $threadId,
                'video' => $video,
                'from_id' => $userId,
                'from_name' => $userName,
                'to_id' => $toId,
                'to_name' => $toName,
                'status' => 'ringing',
                'answered' => false,
                'started_ts' => $now,
                'updated_ts' => $now,
                'connected_ts' => 0,
                'ended_ts' => 0,
                'signals' => [],
                'cursors' => [],
            ];
            self::push($call, [
                'type' => 'ring',
                'from' => $userId,
                'from_name' => $userName,
                'to' => $toId,
                'video' => $video,
                'ts' => $now,
            ]);
            $data['calls'][$callId] = $call;
            self::save($data, $cfg);
            /* Message « sonnerie » léger — sera mis à jour à la fin */
            PfAdminChat::upsertCallMessage($threadId, $userId, $userName, $callId, 'ringing', $video, 0, $cfg);
            if ($toId !== '' && is_file(__DIR__ . '/PfAdminPush.php')) {
                require_once __DIR__ . '/PfAdminPush.php';
                $kindLabel = $video ? 'Appel vidéo entrant' : 'Appel entrant';
                $pushPayload = [
                    'title' => '📞 ' . $kindLabel,
                    'body' => $userName . ' vous appelle',
                    'from_name' => $userName,
                    'kind' => 'call',
                    'team_call' => 1,
                    'call_id' => $callId,
                    'thread_id' => $threadId,
                    'video' => $video ? '1' : '0',
                    'tag' => 'pf-incoming-call',
                    'url' => '/admin.php?pf_call=1&pf_call_id=' . rawurlencode($callId)
                        . '&pf_thread=' . rawurlencode($threadId)
                        . '&pf_call_action=show',
                ];
                PfAdminPush::setPendingForUsers([$toId], $pushPayload);
                PfAdminPush::notify($pushPayload, $userId, [$toId], $cfg);
            }
            return [
                'success' => true,
                'call_id' => $callId,
                'status' => 'ringing',
                'to_id' => $toId,
                'to_name' => $toName,
                'video' => $video,
                'rtc' => self::infobipRtcFor($userId, $userName, $toId, $cfg),
            ];
        }

        if ($callId === '' || !isset($data['calls'][$callId]) || !is_array($data['calls'][$callId])) {
            throw new InvalidArgumentException('Appel introuvable.');
        }
        $call = $data['calls'][$callId];
        $call['id'] = $callId;
        if (!self::canAccess($call, $userId, $cfg)) {
            throw new InvalidArgumentException('Accès refusé.');
        }

        if ($action === 'get') {
            return array_merge(['success' => true], self::row($callId, $call, []));
        }

        if ($action === 'answer') {
            if ((string) ($call['to_id'] ?? '') !== $userId) {
                throw new InvalidArgumentException('Seul le destinataire peut répondre.');
            }
            if ((string) ($call['status'] ?? '') === 'ended') {
                throw new InvalidArgumentException('Appel déjà terminé.');
            }
            $call['status'] = 'active';
            $call['answered'] = true;
            $call['connected_ts'] = $now;
            $call['updated_ts'] = $now;
            self::push($call, [
                'type' => 'answered',
                'from' => $userId,
                'from_name' => $userName,
                'to' => (string) ($call['from_id'] ?? ''),
                'ts' => $now,
            ]);
            $data['calls'][$callId] = $call;
            self::save($data, $cfg);
            PfAdminChat::upsertCallMessage(
                (string) ($call['thread_id'] ?? ''),
                (string) ($call['from_id'] ?? $userId),
                (string) ($call['from_name'] ?? $userName),
                $callId,
                'active',
                !empty($call['video']),
                0,
                $cfg
            );
            return [
                'success' => true,
                'call_id' => $callId,
                'status' => 'active',
                'peer_id' => (string) ($call['from_id'] ?? ''),
                'peer_name' => (string) ($call['from_name'] ?? ''),
                'video' => !empty($call['video']),
                'rtc' => self::infobipRtcFor($userId, $userName, (string) ($call['from_id'] ?? ''), $cfg),
            ];
        }

        if ($action === 'reject') {
            if ((string) ($call['to_id'] ?? '') !== $userId) {
                throw new InvalidArgumentException('Seul le destinataire peut refuser.');
            }
            self::push($call, [
                'type' => 'rejected',
                'from' => $userId,
                'from_name' => $userName,
                'to' => (string) ($call['from_id'] ?? ''),
                'ts' => $now,
            ]);
            self::finish($call, $callId, $userId, 'rejected', $now, $cfg);
            $data['calls'][$callId] = $call;
            self::save($data, $cfg);
            return ['success' => true, 'call_id' => $callId, 'status' => 'ended', 'end_reason' => 'rejected'];
        }

        if ($action === 'hangup') {
            $reason = strtolower(trim((string) ($payload['end_reason'] ?? 'hangup')));
            if ($reason === '') {
                $reason = 'hangup';
            }
            self::finish($call, $callId, $userId, $reason, $now, $cfg);
            $data['calls'][$callId] = $call;
            self::save($data, $cfg);
            return [
                'success' => true,
                'call_id' => $callId,
                'status' => 'ended',
                'end_reason' => (string) ($call['end_reason'] ?? 'ended'),
            ];
        }

        /* Offer / Answer SDP / ICE — pure signalisation, pas de média */
        if (in_array($action, ['offer', 'answer_sdp', 'ice'], true)) {
            $to = trim((string) ($payload['to'] ?? ''));
            if ($to === '') {
                $to = self::peerOf($call, $userId);
            }
            if ($to === '') {
                throw new InvalidArgumentException('Destinataire pair manquant.');
            }
            $sig = [
                'type' => $action === 'answer_sdp' ? 'answer_sdp' : $action,
                'from' => $userId,
                'from_name' => $userName,
                'to' => $to,
                'ts' => $now,
            ];
            if ($action === 'ice') {
                $sig['candidate'] = $payload['candidate'] ?? null;
            } else {
                $sig['sdp'] = $payload['sdp'] ?? null;
                if ((string) ($call['status'] ?? '') === 'ringing') {
                    $call['status'] = 'active';
                }
            }
            self::push($call, $sig);
            $data['calls'][$callId] = $call;
            self::save($data, $cfg);
            return ['success' => true, 'call_id' => $callId];
        }

        throw new InvalidArgumentException('Action appel invalide.');
    }
}
