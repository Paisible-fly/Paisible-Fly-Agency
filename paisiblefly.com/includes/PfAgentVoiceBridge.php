<?php
/**
 * Pont d’appel vocal Keyna (client assistance) ↔ agents admin.
 * Signalisation JSON (ring / claim / hang) + Offer/Answer/ICE WebRTC P2P.
 */
declare(strict_types=1);

class PfAgentVoiceBridge
{
    public const RING_BEATS = 7;
    public const BEAT_MS = 2000;
    public const MAX_ATTEMPTS = 2;
    public const TTL = 1200;

    /**
     * Push Web : sonnerie même app fermée / arrière-plan.
     * @param array<string,mixed> $payload
     */
    public static function notifyAgents(array $payload, $cfg = null, string $excludeUserId = ''): void
    {
        if (!is_file(__DIR__ . '/PfAdminPush.php')) {
            return;
        }
        require_once __DIR__ . '/PfAdminPush.php';
        if (!class_exists('PfAdminPush', false)) {
            return;
        }
        try {
            PfAdminPush::notify($payload, $excludeUserId, [], $cfg);
        } catch (Throwable $e) {
            /* ignore */
        }
    }

    public static function path($cfg = null): string
    {
        $root = dirname(__DIR__);
        if (is_array($cfg) && !empty($cfg['paths']['root'])) {
            $root = (string) $cfg['paths']['root'];
        }
        $dir = $root . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/agent-voice-bridge.json';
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

    public static function newId(): string
    {
        try {
            return 'kv_' . bin2hex(random_bytes(8));
        } catch (Throwable $e) {
            return 'kv_' . uniqid('', true);
        }
    }

    /**
     * Client démarre un transfert vers les agents (sonnerie admin).
     * @return array<string,mixed>
     */
    public static function startTransfer(string $visitorId, array $meta = [], $cfg = null): array
    {
        $visitorId = preg_replace('/[^a-zA-Z0-9_-]/', '', $visitorId) ?? '';
        if (strlen($visitorId) < 8) {
            return ['success' => false, 'message' => 'Visiteur invalide.'];
        }
        $data = self::load($cfg);
        /* Un seul transfert actif par visiteur */
        foreach ($data['calls'] as $id => $c) {
            if (!is_array($c)) {
                continue;
            }
            if ((string) ($c['visitor_id'] ?? '') === $visitorId
                && in_array((string) ($c['status'] ?? ''), ['ringing', 'connected'], true)) {
                if ((string) ($c['status'] ?? '') === 'ringing') {
                    self::notifyAgents([
                        'title' => (!empty($meta['urgent']) ? 'URGENT · ' : '') . 'Appel Keyna',
                        'body' => 'Transfert toujours en cours.',
                        'kind' => 'call',
                        'keyna_voice' => 1,
                        'call_id' => (string) ($c['id'] ?? ''),
                        'from_name' => (string) ($c['client_name'] ?? ''),
                        'url' => '/admin.php?pf_keyna_call=' . rawurlencode((string) ($c['id'] ?? '')),
                        'tag' => 'pf-keyna-voice',
                    ], $cfg);
                }
                return [
                    'success' => true,
                    'call' => self::publicCall($c),
                    'reused' => true,
                ];
            }
        }
        $id = self::newId();
        $now = time();
        $call = [
            'id' => $id,
            'visitor_id' => $visitorId,
            'status' => 'ringing',
            'attempt' => 1,
            'ring_started_ts' => $now,
            'created_ts' => $now,
            'updated_ts' => $now,
            'client_name' => trim((string) ($meta['client_name'] ?? '')),
            'urgent' => !empty($meta['urgent']),
            'language' => strtolower(trim((string) ($meta['language'] ?? 'fr'))) ?: 'fr',
            'agent_id' => '',
            'agent_name' => '',
            'answered_ts' => 0,
            'ended_ts' => 0,
            'end_reason' => '',
            'signals' => [],
            'declined_ids' => [],
            'presence_hint' => false,
            /* Infobip RTC (média navigateur) — signalisation inbox reste locale */
            'media' => 'infobip',
            'webrtc_client_identity' => '',
            'webrtc_agent_identity' => '',
        ];
        if (is_file(__DIR__ . '/PfInfobipRtc.php')) {
            require_once __DIR__ . '/PfInfobipRtc.php';
            if (class_exists('PfInfobipRtc', false)) {
                $call['webrtc_client_identity'] = PfInfobipRtc::clientIdentity($visitorId);
            }
        }
        $data['calls'][$id] = $call;
        self::save($data, $cfg);
        self::notifyAgents([
            'title' => (!empty($meta['urgent']) ? 'URGENT · ' : '') . 'Appel Keyna',
            'body' => ($call['client_name'] !== '' ? $call['client_name'] : 'Un client')
                . ' demande un agent sur la ligne.',
            'kind' => 'call',
            'keyna_voice' => 1,
            'call_id' => $id,
            'from_name' => $call['client_name'],
            'url' => '/admin.php?pf_keyna_call=' . rawurlencode($id),
            'tag' => 'pf-keyna-voice',
        ], $cfg);
        if ($visitorId !== '' && is_file(__DIR__ . '/PfAgentInbox.php')) {
            require_once __DIR__ . '/PfAgentInbox.php';
            if (class_exists('PfAgentInbox', false)) {
                try {
                    PfAgentInbox::markTransferred(
                        $visitorId,
                        'Transfert d’appel Keyna'
                            . (!empty($meta['urgent']) ? ' (URGENT)' : '')
                            . (!empty($meta['client_name']) ? (' — ' . trim((string) $meta['client_name'])) : ''),
                        $cfg
                    );
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }
        if (is_file(__DIR__ . '/PfAdminNotif.php')) {
            require_once __DIR__ . '/PfAdminNotif.php';
            if (class_exists('PfAdminNotif', false) && method_exists('PfAdminNotif', 'push')) {
                try {
                    PfAdminNotif::push([
                        'type' => 'voice_transfer',
                        'title' => 'Appel Keyna → agent' . (!empty($meta['urgent']) ? ' (URGENT)' : ''),
                        'body' => 'Un client demande un agent sur la ligne Keyna.'
                            . ($call['client_name'] !== '' ? (' Client : ' . $call['client_name']) : ''),
                        'action' => 'agentai',
                    ]);
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }
        return ['success' => true, 'call' => self::publicCall($call)];
    }

    /** Relance une 2ᵉ sonnerie (même call id). */
    public static function retryRing(string $callId, $cfg = null): array
    {
        $data = self::load($cfg);
        $call = $data['calls'][$callId] ?? null;
        if (!is_array($call)) {
            return ['success' => false, 'message' => 'Appel introuvable.'];
        }
        $attempt = (int) ($call['attempt'] ?? 1);
        if ($attempt >= self::MAX_ATTEMPTS) {
            return ['success' => false, 'message' => 'Nombre max de tentatives atteint.', 'call' => self::publicCall($call)];
        }
        if ((string) ($call['status'] ?? '') === 'connected') {
            return ['success' => true, 'call' => self::publicCall($call)];
        }
        $now = time();
        $call['attempt'] = $attempt + 1;
        $call['status'] = 'ringing';
        $call['ring_started_ts'] = $now;
        $call['updated_ts'] = $now;
        $call['agent_id'] = '';
        $call['agent_name'] = '';
        $data['calls'][$callId] = $call;
        self::save($data, $cfg);
        self::notifyAgents([
            'title' => 'Appel Keyna · 2e essai',
            'body' => 'Personne n’a répondu — nouvelle sonnerie.',
            'kind' => 'call',
            'keyna_voice' => 1,
            'call_id' => $callId,
            'from_name' => (string) ($call['client_name'] ?? ''),
            'url' => '/admin.php?pf_keyna_call=' . rawurlencode($callId),
            'tag' => 'pf-keyna-voice',
        ], $cfg);
        return ['success' => true, 'call' => self::publicCall($call)];
    }

    /** Premier agent qui répond gagne. */
    public static function answer(string $callId, string $agentId, string $agentName, $cfg = null): array
    {
        $data = self::load($cfg);
        $call = $data['calls'][$callId] ?? null;
        if (!is_array($call)) {
            return ['success' => false, 'message' => 'Appel introuvable.'];
        }
        $st = (string) ($call['status'] ?? '');
        if ($st === 'connected') {
            $owner = (string) ($call['agent_id'] ?? '');
            if ($owner !== '' && $owner !== $agentId) {
                return [
                    'success' => false,
                    'taken' => true,
                    'message' => 'Un autre agent a déjà répondu.',
                    'call' => self::publicCall($call),
                ];
            }
            return ['success' => true, 'call' => self::publicCall($call), 'already' => true];
        }
        if ($st !== 'ringing') {
            return ['success' => false, 'message' => 'Cet appel n’est plus disponible.', 'call' => self::publicCall($call)];
        }
        $now = time();
        $call['status'] = 'connected';
        $call['agent_id'] = $agentId;
        $call['agent_name'] = $agentName !== '' ? $agentName : 'Conseiller';
        $call['answered_ts'] = $now;
        $call['updated_ts'] = $now;
        if (is_file(__DIR__ . '/PfInfobipRtc.php')) {
            require_once __DIR__ . '/PfInfobipRtc.php';
            if (class_exists('PfInfobipRtc', false)) {
                $call['webrtc_agent_identity'] = PfInfobipRtc::agentIdentity($agentId);
                if (empty($call['webrtc_client_identity']) && !empty($call['visitor_id'])) {
                    $call['webrtc_client_identity'] = PfInfobipRtc::clientIdentity((string) $call['visitor_id']);
                }
            }
        }
        if (empty($call['media'])) {
            $call['media'] = 'infobip';
        }
        $data['calls'][$callId] = $call;
        self::save($data, $cfg);
        self::notifyAgents([
            'title' => 'Appel pris',
            'body' => $agentName !== '' ? ($agentName . ' a répondu.') : 'Un agent a pris l’appel.',
            'kind' => 'call_taken',
            'keyna_voice' => 1,
            'call_id' => $callId,
            'tag' => 'pf-keyna-voice',
        ], $cfg, $agentId);
        return ['success' => true, 'call' => self::publicCall($call)];
    }

    /** Un agent refuse : l’appel continue de sonner chez les autres. */
    public static function decline(string $callId, string $agentId, $cfg = null): array
    {
        $data = self::load($cfg);
        $call = $data['calls'][$callId] ?? null;
        if (!is_array($call)) {
            return ['success' => false, 'message' => 'Appel introuvable.'];
        }
        $st = (string) ($call['status'] ?? '');
        if ($st !== 'ringing') {
            return ['success' => true, 'call' => self::publicCall($call)];
        }
        $ids = $call['declined_ids'] ?? [];
        if (!is_array($ids)) {
            $ids = [];
        }
        if ($agentId !== '' && !in_array($agentId, $ids, true)) {
            $ids[] = $agentId;
        }
        $call['declined_ids'] = $ids;
        $call['updated_ts'] = time();
        $data['calls'][$callId] = $call;
        self::save($data, $cfg);
        return ['success' => true, 'call' => self::publicCall($call)];
    }

    public static function hangup(string $callId, string $by = 'system', string $reason = 'ended', $cfg = null): array
    {
        $data = self::load($cfg);
        $call = $data['calls'][$callId] ?? null;
        if (!is_array($call)) {
            return ['success' => false, 'message' => 'Appel introuvable.'];
        }
        $now = time();
        $prev = (string) ($call['status'] ?? '');
        $call['status'] = 'ended';
        $call['ended_ts'] = $now;
        $call['updated_ts'] = $now;
        $call['end_reason'] = $reason;
        $call['ended_by'] = $by;
        $data['calls'][$callId] = $call;
        self::save($data, $cfg);
        self::notifyAgents([
            'title' => 'Appel terminé',
            'body' => 'La ligne Keyna est libérée.',
            'kind' => 'call_end',
            'keyna_voice' => 1,
            'call_id' => $callId,
            'tag' => 'pf-keyna-voice',
        ], $cfg);
        return [
            'success' => true,
            'call' => self::publicCall($call),
            'was_connected' => $prev === 'connected',
        ];
    }

    public static function markPresence(string $callId, $cfg = null): void
    {
        $data = self::load($cfg);
        if (!isset($data['calls'][$callId]) || !is_array($data['calls'][$callId])) {
            return;
        }
        $data['calls'][$callId]['presence_hint'] = true;
        $data['calls'][$callId]['updated_ts'] = time();
        self::save($data, $cfg);
    }

    public static function get(string $callId, $cfg = null): ?array
    {
        $data = self::load($cfg);
        $call = $data['calls'][$callId] ?? null;
        return is_array($call) ? $call : null;
    }

    /** Appels en sonnerie pour le panneau admin. @return list<array> */
    public static function listRinging($cfg = null, string $excludeAgentId = ''): array
    {
        $out = [];
        $data = self::load($cfg);
        foreach ($data['calls'] as $c) {
            if (!is_array($c)) {
                continue;
            }
            if ((string) ($c['status'] ?? '') !== 'ringing') {
                continue;
            }
            $declined = $c['declined_ids'] ?? [];
            if ($excludeAgentId !== '' && is_array($declined) && in_array($excludeAgentId, $declined, true)) {
                continue;
            }
            $out[] = self::publicCall($c);
        }
        usort($out, static function ($a, $b) {
            return ((int) ($b['ring_started_ts'] ?? 0)) <=> ((int) ($a['ring_started_ts'] ?? 0));
        });
        return $out;
    }

    /** @param array<string,mixed> $sig */
    public static function pushSignal(string $callId, array $sig, $cfg = null): array
    {
        $data = self::load($cfg);
        $call = $data['calls'][$callId] ?? null;
        if (!is_array($call)) {
            return ['success' => false, 'message' => 'Appel introuvable.'];
        }
        $list = isset($call['signals']) && is_array($call['signals']) ? $call['signals'] : [];
        $sig['ts'] = time();
        $sig['id'] = 's' . count($list) . '_' . substr(md5((string) microtime(true)), 0, 6);
        $list[] = $sig;
        if (count($list) > 80) {
            $list = array_slice($list, -80);
        }
        $call['signals'] = $list;
        $call['updated_ts'] = time();
        $data['calls'][$callId] = $call;
        self::save($data, $cfg);
        return ['success' => true, 'signal' => $sig];
    }

    /**
     * @return list<array>
     */
    public static function pullSignals(string $callId, string $afterId = '', $cfg = null): array
    {
        $call = self::get($callId, $cfg);
        if (!$call) {
            return [];
        }
        $list = isset($call['signals']) && is_array($call['signals']) ? $call['signals'] : [];
        if ($afterId === '') {
            return $list;
        }
        $out = [];
        $seen = false;
        foreach ($list as $s) {
            if (!is_array($s)) {
                continue;
            }
            if (!$seen) {
                if ((string) ($s['id'] ?? '') === $afterId) {
                    $seen = true;
                }
                continue;
            }
            $out[] = $s;
        }
        return $out;
    }

    public static function saveClientMessage(string $callId, string $message, $cfg = null): array
    {
        $data = self::load($cfg);
        $call = $data['calls'][$callId] ?? null;
        if (!is_array($call)) {
            return ['success' => false, 'message' => 'Appel introuvable.'];
        }
        $msg = trim($message);
        if (function_exists('mb_substr')) {
            $msg = mb_substr($msg, 0, 2000, 'UTF-8');
        } else {
            $msg = substr($msg, 0, 2000);
        }
        $call['client_message'] = $msg;
        $call['updated_ts'] = time();
        $data['calls'][$callId] = $call;
        self::save($data, $cfg);
        $vid = (string) ($call['visitor_id'] ?? '');
        if ($vid !== '' && is_file(__DIR__ . '/PfAgentInbox.php')) {
            require_once __DIR__ . '/PfAgentInbox.php';
            if (class_exists('PfAgentInbox', false)) {
                try {
                    PfAgentInbox::appendMessage($vid, [
                        'direction' => 'in',
                        'actor' => 'client',
                        'body' => '[Message transféré de Keyna] ' . $msg,
                    ], [], $cfg);
                    PfAgentInbox::markTransferred($vid, 'Message transféré de Keyna', $cfg);
                    if (is_file(__DIR__ . '/PfAgentAi.php')) {
                        require_once __DIR__ . '/PfAgentAi.php';
                        if (class_exists('PfAgentAi', false)) {
                            PfAgentAi::notifyAdminEvent('keyna_transfer_msg', 'Message transféré de Keyna (appel) : ' . $msg);
                        }
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }
        return ['success' => true, 'call' => self::publicCall($call)];
    }

    /** @param array<string,mixed> $call */
    public static function publicCall(array $call): array
    {
        return [
            'id' => (string) ($call['id'] ?? ''),
            'visitor_id' => (string) ($call['visitor_id'] ?? ''),
            'status' => (string) ($call['status'] ?? ''),
            'attempt' => (int) ($call['attempt'] ?? 1),
            'ring_started_ts' => (int) ($call['ring_started_ts'] ?? 0),
            'created_ts' => (int) ($call['created_ts'] ?? 0),
            'updated_ts' => (int) ($call['updated_ts'] ?? 0),
            'client_name' => (string) ($call['client_name'] ?? ''),
            'urgent' => !empty($call['urgent']),
            'language' => (string) ($call['language'] ?? 'fr'),
            'agent_id' => (string) ($call['agent_id'] ?? ''),
            'agent_name' => (string) ($call['agent_name'] ?? ''),
            'answered_ts' => (int) ($call['answered_ts'] ?? 0),
            'ended_ts' => (int) ($call['ended_ts'] ?? 0),
            'end_reason' => (string) ($call['end_reason'] ?? ''),
            'ended_by' => (string) ($call['ended_by'] ?? ''),
            'declined_ids' => array_values(array_filter(
                is_array($call['declined_ids'] ?? null) ? $call['declined_ids'] : [],
                static function ($v) {
                    return is_string($v) && $v !== '';
                }
            )),
            'presence_hint' => !empty($call['presence_hint']),
            'client_message' => (string) ($call['client_message'] ?? ''),
            'media' => (string) ($call['media'] ?? 'infobip'),
            'webrtc_client_identity' => (string) ($call['webrtc_client_identity'] ?? ''),
            'webrtc_agent_identity' => (string) ($call['webrtc_agent_identity'] ?? ''),
            'ring_beats' => self::RING_BEATS,
            'beat_ms' => self::BEAT_MS,
            'max_attempts' => self::MAX_ATTEMPTS,
        ];
    }
}
