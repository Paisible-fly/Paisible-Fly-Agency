<?php
/**
 * Avis WhatsApp aux agents AT / AB quand une offre Agent AI est créée ou mise à jour.
 * Même route Cloud API que les autres envois (PfWhatsAppMeta::sendAgentOfferCard).
 */
declare(strict_types=1);

final class PfOfferAgentNotice
{
    /** @var array{0:array,1:array,2:mixed}|null */
    private static $queued = null;

    /** @var bool */
    private static $flushed = false;

    /**
     * Prépare l’avis et l’envoie après la réponse HTTP, pour que le bouton Enregistrer revienne tout de suite.
     *
     * @return array{queued:bool,message:string,targeted?:int}
     */
    public static function queueAfterResponse(array $before, array $after, $cfg = null): array
    {
        try {
            $changed = self::changedOffers($before, $after);
            if ($changed === []) {
                return array('queued' => false, 'message' => '');
            }
            $agents = self::eligibleAgents();
            $n = count($agents);
            if ($n === 0) {
                return array(
                    'queued' => false,
                    'targeted' => 0,
                    'message' => 'Aucun agent actif avec un numéro WhatsApp.',
                );
            }
            self::$queued = array($before, $after, $cfg);
            self::$flushed = false;
            static $hooked = false;
            if (!$hooked) {
                $hooked = true;
                register_shutdown_function(array(__CLASS__, 'flushQueued'));
            }
            @ignore_user_abort(true);
            return array(
                'queued' => true,
                'targeted' => $n,
                'message' => 'Les agents reçoivent l’avis sur WhatsApp (' . $n . ' ciblé' . ($n > 1 ? 's' : '') . ').',
            );
        } catch (Throwable $e) {
            self::$queued = null;
            return array(
                'queued' => false,
                'message' => 'L’avis WhatsApp n’a pas pu partir : ' . self::shortError($e) . '.',
            );
        }
    }

    public static function flushQueued(): void
    {
        if (self::$flushed) {
            return;
        }
        $job = self::$queued;
        self::$queued = null;
        self::$flushed = true;
        if (!is_array($job)) {
            return;
        }
        @ignore_user_abort(true);
        @set_time_limit(180);
        try {
            self::afterOffersSaved(is_array($job[0] ?? null) ? $job[0] : array(), is_array($job[1] ?? null) ? $job[1] : array(), $job[2] ?? null);
        } catch (Throwable $e) {
            self::logFail($e);
        }
    }

    public static function afterOffersSaved(array $before, array $after, $cfg = null): array
    {
        $changed = self::changedOffers($before, $after);
        if ($changed === []) {
            return array(
                'changed' => 0,
                'targeted' => 0,
                'sent' => 0,
                'failed' => 0,
                'skipped' => 0,
                'message' => '',
            );
        }
        @set_time_limit(180);
        $agents = self::eligibleAgents();
        $sent = 0;
        $failed = 0;
        $skipped = 0;
        $first = true;
        foreach ($changed as $offer) {
            $code = (string) $offer['promo_code'];
            $fp = (string) $offer['_fp'];
            $seenPhones = array();
            foreach ($agents as $agent) {
                $agentCode = (string) $agent['code'];
                $phone = (string) $agent['phone'];
                if ($phone === '' || isset($seenPhones[$phone])) {
                    $skipped++;
                    continue;
                }
                $seenPhones[$phone] = true;
                if (!self::claimSend($code, $agentCode, $phone, $fp)) {
                    $skipped++;
                    continue;
                }
                if (!$first) {
                    usleep(random_int(400000, 1100000));
                }
                $first = false;
                $result = array('ok' => false, 'error' => 'envoi indisponible');
                try {
                    $body = self::compose($offer, $agent);
                    $payload = self::clickSentence($code);
                    $image = self::imageUrl($offer);
                    if (!class_exists('PfWhatsAppMeta', false) && is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
                        require_once __DIR__ . '/PfWhatsAppMeta.php';
                    }
                    if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendAgentOfferCard')) {
                        $result = array('ok' => false, 'error' => 'PfWhatsAppMeta::sendAgentOfferCard absent');
                    } else {
                        $result = PfWhatsAppMeta::sendAgentOfferCard(
                            (string) $agent['phone'],
                            $body,
                            $image,
                            $payload,
                            'Savoir de l\'offre'
                        );
                    }
                } catch (Throwable $e) {
                    $result = array('ok' => false, 'error' => $e->getMessage());
                }
                $ok = !empty($result['ok']);
                if ($ok) {
                    $sent++;
                } else {
                    $failed++;
                }
                self::finishSend($code, $phone, $fp, array(
                    'offre_id' => (string) ($offer['id'] ?? ''),
                    'agent_id' => $agentCode,
                    'agent_code' => $agentCode,
                    'code_offre' => $code,
                    'phone' => $phone,
                    'fingerprint' => $fp,
                    'status' => $ok ? 'sent' : 'failed',
                    'error' => $ok ? '' : substr((string) ($result['error'] ?? ''), 0, 300),
                    'sent_at' => date('c'),
                ));
            }
        }
        $targeted = count($agents);
        $msg = 'WhatsApp agents : ' . $targeted . ' ciblé' . ($targeted > 1 ? 's' : '')
            . ', ' . $sent . ' envoyé' . ($sent > 1 ? 's' : '')
            . ', ' . $failed . ' échec' . ($failed > 1 ? 's' : '')
            . ', ' . $skipped . ' déjà prévenu' . ($skipped > 1 ? 's' : '') . '.';
        return array(
            'changed' => count($changed),
            'targeted' => $targeted,
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'message' => $msg,
        );
    }

    /**
     * @return array{action:string,code:string}
     */
    public static function clickGate(string $wa, string $text, string $messageId): array
    {
        $code = self::codeFromClick($text);
        if ($code === '') {
            return array('action' => 'none', 'code' => '');
        }
        $wa = preg_replace('/\D+/', '', $wa) ?: '';
        $agent = self::agentByPhone($wa);
        $agentId = $agent !== null ? (string) $agent['code'] : ('wa:' . $wa);
        $key = $code . '|' . $agentId;
        $path = self::clickPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return array('action' => 'fresh', 'code' => $code);
        }
        try {
            if (!flock($fh, LOCK_EX)) {
                return array('action' => 'fresh', 'code' => $code);
            }
            $raw = stream_get_contents($fh);
            $box = json_decode(is_string($raw) ? $raw : '', true);
            if (!is_array($box)) {
                $box = array('clicks' => array());
            }
            if (!isset($box['clicks']) || !is_array($box['clicks'])) {
                $box['clicks'] = array();
            }
            $row = is_array($box['clicks'][$key] ?? null) ? $box['clicks'][$key] : null;
            if (is_array($row) && (string) ($row['status'] ?? '') === 'done') {
                $action = empty($row['brief_sent']) ? 'brief' : 'silent';
                if ($action === 'brief') {
                    $box['clicks'][$key]['brief_sent'] = date('c');
                    self::writeLocked($fh, $box);
                }
                return array('action' => $action, 'code' => $code);
            }
            $box['clicks'][$key] = array(
                'offre_id' => self::offerIdByCode($code),
                'agent_id' => $agentId,
                'code_offre' => $code,
                'message_id' => substr($messageId, 0, 180),
                'button_payload' => self::clickSentence($code),
                'status' => 'done',
                'sent_at' => date('c'),
            );
            self::writeLocked($fh, $box);
            return array('action' => 'fresh', 'code' => $code);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    public static function releaseClick(string $wa, string $code): void
    {
        $code = strtoupper(trim($code));
        $wa = preg_replace('/\D+/', '', $wa) ?: '';
        if ($code === '' || $wa === '') {
            return;
        }
        $agent = self::agentByPhone($wa);
        $agentId = $agent !== null ? (string) $agent['code'] : ('wa:' . $wa);
        $key = $code . '|' . $agentId;
        $path = self::clickPath();
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return;
        }
        try {
            if (!flock($fh, LOCK_EX)) {
                return;
            }
            $raw = stream_get_contents($fh);
            $box = json_decode(is_string($raw) ? $raw : '', true);
            if (!is_array($box) || !is_array($box['clicks'] ?? null) || !isset($box['clicks'][$key])) {
                return;
            }
            unset($box['clicks'][$key]);
            self::writeLocked($fh, $box);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    public static function alreadyText(string $code): string
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^CP-\d{3}-\d{3}$/', $code)) {
            return 'Cette demande a déjà été prise en compte.';
        }
        return 'Cette demande sur l’offre ' . $code . ' a déjà été prise en compte.';
    }

    public static function clickSentence(string $code): string
    {
        return 'J’aimerais savoir plus concernant l’offre ' . strtoupper(trim($code));
    }

    /**
     * @return array{success:bool,reply:string,message:string,ui:array{buttons:array<int,mixed>}}|null
     */
    public static function keynaReply(string $code, $cfg = null, string $agentId = 'pub'): ?array
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^CP-\d{3}-\d{3}$/', $code)) {
            return null;
        }
        $offer = self::findOffer($code, $cfg, $agentId);
        if ($offer === null) {
            $reply = 'Je ne trouve pas l’offre ' . $code . ' parmi les offres enregistrées. Je préfère ne rien inventer. Vérifiez le code auprès de l’administration Paisible Fly.';
        } else {
            $service = self::serviceName($offer);
            $text = trim((string) ($offer['text'] ?? ''));
            if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > 1400) {
                $text = rtrim(mb_substr($text, 0, 1400, 'UTF-8')) . '…';
            } elseif (strlen($text) > 1400) {
                $text = rtrim(substr($text, 0, 1400)) . '…';
            }
            $title = $service !== '' ? ($code . ' — ' . $service) : $code;
            $reply = '*' . $title . "*\n\n"
                . "Voici les arguments à retenir pour votre marketing :\n\n"
                . ($text !== '' ? $text : 'Le détail de cette offre n’est pas encore renseigné.')
                . "\n\nCode à communiquer à vos contacts : *" . $code . '*';
        }
        return array(
            'success' => true,
            'reply' => $reply,
            'message' => $reply,
            'ui' => array('buttons' => array()),
        );
    }

    /**
     * @param array<string,mixed> $offer
     * @param array{code:string,prenom:string,phone:string} $agent
     */
    public static function compose(array $offer, array $agent): string
    {
        $code = strtoupper(trim((string) ($offer['promo_code'] ?? '')));
        $prenom = trim((string) ($agent['prenom'] ?? ''));
        if ($prenom === '') {
            $prenom = 'cher agent';
        }
        $agentCode = strtoupper(trim((string) ($agent['code'] ?? '')));
        $service = self::serviceName($offer);
        if ($service === '') {
            $service = 'cette offre';
        }
        $hour = self::kinshasaHour();
        $hello = ($hour >= 5 && $hour < 18) ? 'Bonjour' : 'Bonsoir';
        $update = !empty($offer['_is_update']);
        $seed = abs(crc32($agentCode . '|' . $code . '|' . $hello));
        $verbs = $update
            ? array(
                'vient de mettre à jour une offre pour',
                'vient d’actualiser une offre pour',
                'vient de renouveler une offre pour',
            )
            : array(
                'vient de mettre en place une nouvelle offre pour',
                'vient d’enregistrer une nouvelle offre pour',
                'vient de publier une nouvelle offre pour',
            );
        $closings = array(
            'Cliquez sur le bouton ci-dessous pour en savoir plus afin de pouvoir lancer vos actions marketing sur cette offre.',
            'Appuyez sur le bouton ci-dessous pour découvrir le détail et préparer vos actions marketing.',
            'Le bouton ci-dessous ouvre le détail, afin que vous puissiez lancer vos actions marketing sur cette offre.',
        );
        $verb = $verbs[$seed % count($verbs)];
        $closing = $closings[$seed % count($closings)];
        return '*Nouvelle Offre à jour — Code ' . $code . "*\n\n"
            . $hello . ' *' . $prenom . '* (code *' . $agentCode . '*), l’administration *Paisible Fly* ' . $verb . ' *' . $service . "*.\n\n"
            . $closing;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function changedOffers(array $before, array $after): array
    {
        $prev = array();
        foreach ($before as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = self::promoCode($row);
            if ($code === '') {
                continue;
            }
            $prev[$code] = self::fingerprint($row);
        }
        $out = array();
        $seen = array();
        foreach ($after as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = self::promoCode($row);
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $fp = self::fingerprint($row);
            if (isset($prev[$code]) && $prev[$code] === $fp) {
                continue;
            }
            $row['promo_code'] = $code;
            $row['_fp'] = $fp;
            $row['_is_update'] = isset($prev[$code]);
            $out[] = $row;
        }
        return $out;
    }

    /**
     * @return list<array{code:string,prenom:string,phone:string}>
     */
    public static function eligibleAgents(): array
    {
        $dir = self::jobsDir();
        if (!is_dir($dir)) {
            return array();
        }
        $files = array_merge(glob($dir . '/AT-*.json') ?: array(), glob($dir . '/AB-*.json') ?: array());
        $out = array();
        $seen = array();
        foreach ($files as $file) {
            $row = json_decode((string) @file_get_contents($file), true);
            if (!is_array($row) || empty($row['agent_valide'])) {
                continue;
            }
            $status = strtolower(trim((string) ($row['status'] ?? '')));
            if (in_array($status, array('rejete', 'rejeté', 'refuse', 'refusé', 'rejected', 'non_retenu', 'non-retenu'), true)) {
                continue;
            }
            $code = strtoupper(self::scalar($row['code'] ?? ''));
            if ($code === '' && is_array($row['payload'] ?? null)) {
                $code = strtoupper(self::scalar($row['payload']['code'] ?? ''));
            }
            if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $code) || isset($seen[$code])) {
                continue;
            }
            $phone = self::phoneOf($row);
            if ($phone === '') {
                continue;
            }
            $seen[$code] = true;
            $out[] = array(
                'code' => $code,
                'prenom' => self::firstName($row),
                'phone' => $phone,
            );
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $row
     */
    public static function phoneOf(array $row): string
    {
        $bags = array($row);
        if (is_array($row['payload'] ?? null)) {
            $bags[] = $row['payload'];
        }
        if (is_array($row['work_compte'] ?? null)) {
            $bags[] = $row['work_compte'];
        }
        $raw = '';
        foreach ($bags as $bag) {
            foreach (array('whatsapp', 'telephone', 'tel', 'phone') as $key) {
                $value = self::scalar($bag[$key] ?? '');
                if ($value !== '') {
                    $raw = $value;
                    break 2;
                }
            }
        }
        return self::normalizePhone($raw);
    }

    public static function normalizePhone(string $raw): string
    {
        $d = preg_replace('/\D+/', '', $raw) ?? '';
        if ($d === '') {
            return '';
        }
        if (strlen($d) === 10 && $d[0] === '0') {
            $d = '243' . substr($d, 1);
        } elseif (strlen($d) === 9) {
            $d = '243' . $d;
        }
        $n = strlen($d);
        if ($n < 10 || $n > 15) {
            return '';
        }
        return $d;
    }

    /**
     * @param array<string,mixed> $offer
     */
    public static function serviceName(array $offer): string
    {
        $text = trim((string) ($offer['text'] ?? ''));
        $line = trim((string) strtok($text, "\n"));
        $line = trim((string) preg_replace('/^[\d]+[\.\)]\s*/', '', $line));
        $line = trim((string) preg_replace('/\s+/', ' ', $line));
        if ($line === '' || $line === '(Offre sans texte — complètez les informations)') {
            return '';
        }
        if (function_exists('mb_strlen') && mb_strlen($line, 'UTF-8') > 80) {
            $line = rtrim(mb_substr($line, 0, 80, 'UTF-8'));
        } elseif (strlen($line) > 80) {
            $line = rtrim(substr($line, 0, 80));
        }
        return $line;
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function firstName(array $row): string
    {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $prenom = trim((string) ($pl['prenom'] ?? ($row['prenom'] ?? '')));
        if ($prenom === '') {
            $nom = trim((string) ($pl['nom_complet'] ?? ($row['nom_complet'] ?? ($row['nom'] ?? ''))));
            $parts = preg_split('/\s+/', $nom) ?: array();
            $prenom = trim((string) ($parts[0] ?? ''));
        }
        if ($prenom === '') {
            return '';
        }
        if (function_exists('mb_convert_case')) {
            return mb_convert_case($prenom, MB_CASE_TITLE, 'UTF-8');
        }
        return ucfirst($prenom);
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function fingerprint(array $row): string
    {
        $blob = self::promoCode($row) . "\n"
            . trim((string) ($row['text'] ?? '')) . "\n"
            . trim((string) ($row['image_url'] ?? ($row['promo_image_url'] ?? ($row['image'] ?? ''))));
        return sha1($blob);
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function promoCode(array $row): string
    {
        $code = strtoupper(trim((string) ($row['promo_code'] ?? ($row['newsletter_code'] ?? ''))));
        $code = str_replace('_', '-', $code);
        return preg_match('/^CP-\d{3}-\d{3}$/', $code) ? $code : '';
    }

    /**
     * @param array<string,mixed> $offer
     */
    private static function imageUrl(array $offer): string
    {
        $url = trim((string) ($offer['image_url'] ?? ($offer['promo_image_url'] ?? '')));
        if ($url === '') {
            return '';
        }
        if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
        }
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'absolutizeMediaUrl')) {
            $url = PfAgentAi::absolutizeMediaUrl($url);
        } elseif (strpos($url, '/') === 0) {
            $url = 'https://paisiblefly.com' . $url;
        }
        return preg_match('#^https://#i', $url) ? $url : '';
    }

    /**
     * Réserve l’envoi avant l’appel Meta. Un second passage (double enregistrement
     * ou le même numéro sur deux fiches agent) ne renvoie pas le même avis.
     */
    private static function claimSend(string $code, string $agentCode, string $phone, string $fp): bool
    {
        $path = self::historyPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return true;
        }
        try {
            if (!flock($fh, LOCK_EX)) {
                return true;
            }
            $raw = stream_get_contents($fh);
            $box = json_decode(is_string($raw) ? $raw : '', true);
            if (!is_array($box)) {
                $box = array('sends' => array());
            }
            if (!isset($box['sends']) || !is_array($box['sends'])) {
                $box['sends'] = array();
            }
            $now = time();
            foreach ($box['sends'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if ((string) ($row['code_offre'] ?? '') !== $code || (string) ($row['fingerprint'] ?? '') !== $fp) {
                    continue;
                }
                $rowPhone = (string) ($row['phone'] ?? '');
                $same = ($rowPhone !== '' && $rowPhone === $phone)
                    || (string) ($row['agent_code'] ?? '') === $agentCode;
                if (!$same) {
                    continue;
                }
                $status = (string) ($row['status'] ?? '');
                if ($status === 'sent') {
                    return false;
                }
                if ($status === 'sending') {
                    $ts = strtotime((string) ($row['sent_at'] ?? '')) ?: 0;
                    if ($ts > 0 && ($now - $ts) < 180) {
                        return false;
                    }
                }
            }
            $box['sends'][] = array(
                'agent_id' => $agentCode,
                'agent_code' => $agentCode,
                'code_offre' => $code,
                'phone' => $phone,
                'fingerprint' => $fp,
                'status' => 'sending',
                'sent_at' => date('c'),
            );
            if (count($box['sends']) > 4000) {
                $box['sends'] = array_slice($box['sends'], -4000);
            }
            self::writeLocked($fh, $box);
            return true;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function finishSend(string $code, string $phone, string $fp, array $row): void
    {
        $path = self::historyPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return;
        }
        try {
            if (!flock($fh, LOCK_EX)) {
                return;
            }
            $raw = stream_get_contents($fh);
            $box = json_decode(is_string($raw) ? $raw : '', true);
            if (!is_array($box)) {
                $box = array('sends' => array());
            }
            if (!isset($box['sends']) || !is_array($box['sends'])) {
                $box['sends'] = array();
            }
            $found = false;
            for ($i = count($box['sends']) - 1; $i >= 0; $i--) {
                $prev = $box['sends'][$i];
                if (!is_array($prev)) {
                    continue;
                }
                if ((string) ($prev['code_offre'] ?? '') === $code
                    && (string) ($prev['phone'] ?? '') === $phone
                    && (string) ($prev['fingerprint'] ?? '') === $fp
                    && (string) ($prev['status'] ?? '') === 'sending') {
                    $box['sends'][$i] = $row;
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $box['sends'][] = $row;
            }
            if (count($box['sends']) > 4000) {
                $box['sends'] = array_slice($box['sends'], -4000);
            }
            self::writeLocked($fh, $box);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private static function codeFromClick(string $text): string
    {
        if (preg_match('/J[’\']aimerais savoir plus concernant l[’\']offre\s+(CP-\d{3}-\d{3})/u', $text, $m)) {
            return strtoupper($m[1]);
        }
        return '';
    }

    /**
     * @return array{code:string,prenom:string,phone:string}|null
     */
    private static function agentByPhone(string $wa): ?array
    {
        if ($wa === '') {
            return null;
        }
        $tail = strlen($wa) >= 9 ? substr($wa, -9) : $wa;
        foreach (self::eligibleAgents() as $agent) {
            $phone = (string) $agent['phone'];
            $phoneTail = strlen($phone) >= 9 ? substr($phone, -9) : $phone;
            if ($phone === $wa || $phoneTail === $tail) {
                return $agent;
            }
        }
        return null;
    }

    private static function offerIdByCode(string $code): string
    {
        $offer = self::findOffer($code, null, 'pub');
        return $offer !== null ? (string) ($offer['id'] ?? '') : '';
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function findOffer(string $code, $cfg, string $agentId): ?array
    {
        if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
        }
        if (!class_exists('PfAgentAi', false)) {
            return null;
        }
        $ids = array($agentId, 'pub', 'site');
        $seen = array();
        foreach ($ids as $id) {
            $id = trim($id) !== '' ? $id : 'pub';
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $data = PfAgentAi::load($cfg, $id);
            $offers = is_array($data['offers'] ?? null) ? $data['offers'] : array();
            foreach ($offers as $offer) {
                if (!is_array($offer)) {
                    continue;
                }
                if (self::promoCode($offer) === $code) {
                    $offer['promo_code'] = $code;
                    return $offer;
                }
            }
        }
        return null;
    }

    private static function root(): string
    {
        return dirname(__DIR__);
    }

    private static function jobsDir(): string
    {
        $dirs = array(self::root() . '/generated/jobs');
        if (function_exists('pf_sub_site_root')) {
            $dirs[] = rtrim(str_replace('\\', '/', (string) pf_sub_site_root()), '/') . '/generated/jobs';
        }
        $best = $dirs[0];
        $bestN = -1;
        $seen = array();
        foreach ($dirs as $dir) {
            $dir = rtrim(str_replace('\\', '/', $dir), '/');
            if ($dir === '' || isset($seen[$dir]) || !is_dir($dir)) {
                continue;
            }
            $seen[$dir] = true;
            $n = count(glob($dir . '/AT-*.json') ?: array()) + count(glob($dir . '/AB-*.json') ?: array());
            if ($n > $bestN) {
                $best = $dir;
                $bestN = $n;
            }
        }
        return $best;
    }

    /**
     * @param mixed $value
     */
    private static function scalar($value): string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return trim((string) $value);
        }
        return '';
    }

    private static function kinshasaHour(): int
    {
        try {
            return (int) (new DateTime('now', new DateTimeZone('Africa/Kinshasa')))->format('G');
        } catch (Throwable $e) {
            return ((int) gmdate('G') + 1) % 24;
        }
    }

    private static function shortError(Throwable $e): string
    {
        $reason = trim($e->getMessage());
        if (stripos($reason, 'queueAfterResponse') !== false) {
            return 'fichier d’avis incomplet';
        }
        $reason = preg_replace('/\s+/', ' ', $reason) ?? $reason;
        if (function_exists('mb_substr')) {
            return mb_substr($reason, 0, 160, 'UTF-8');
        }
        return substr($reason, 0, 160);
    }

    private static function logFail(Throwable $e): void
    {
        $dir = self::root() . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $dir . '/offer-agent-notice-error.log',
            date('c') . ' ' . self::shortError($e) . "\n",
            FILE_APPEND
        );
    }

    private static function historyPath(): string
    {
        return self::root() . '/generated/offer-agent-notices.json';
    }

    private static function clickPath(): string
    {
        return self::root() . '/generated/offer-agent-clicks.json';
    }

    /**
     * @return array<string,mixed>
     */
    private static function readJson(string $path): array
    {
        if (!is_file($path)) {
            return array();
        }
        $box = json_decode((string) @file_get_contents($path), true);
        return is_array($box) ? $box : array();
    }

    /**
     * @param array<string,mixed> $box
     */
    private static function writeLocked($fh, array $box): void
    {
        $json = json_encode($box, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }
        rewind($fh);
        ftruncate($fh, 0);
        fwrite($fh, $json);
        fflush($fh);
    }
}
