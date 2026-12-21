<?php
/**
 * Marketing WhatsApp depuis les deux numéros Keyna (+1 206-336-3620 et +1 206-336-3900).
 */
class PfWaMarketing
{
    public const LINE_3620 = '12063363620';
    public const LINE_3900 = '12063363900';
    public const CLOUD_3620 = '1318075988064309';

    /** @return list<array{id:string,label:string,sub:string}> */
    public static function lines(): array
    {
        return array(
            array(
                'id' => self::LINE_3620,
                'label' => '+1 206-336-3620',
                'sub' => 'Numéro principal — Keyna',
            ),
            array(
                'id' => self::LINE_3900,
                'label' => '+1 206-336-3900',
                'sub' => 'WhatsApp page Facebook — Keyna',
            ),
        );
    }

    /**
     * Contacts auxquels Keyna a déjà répondu sur 3620 et/ou 3900.
     *
     * @return array{success:bool,contacts:list<array<string,mixed>>,lines:list<array<string,string>>}
     */
    public static function listContacts($cfg = null): array
    {
        $out = array();
        $seen = array();
        if (is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
            require_once __DIR__ . '/PfWhatsAppMeta.php';
        }
        if (class_exists('PfWhatsAppMeta', false) && method_exists('PfWhatsAppMeta', 'publicInbox')) {
            $box = PfWhatsAppMeta::publicInbox($cfg);
            $rows = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
            foreach ($rows as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $wa = preg_replace('/\D+/', '', (string) ($c['wa_id'] ?? '')) ?: '';
                if ($wa === '' || self::isAgencyDigits($wa)) {
                    continue;
                }
                $line = self::normalizeLine((string) ($c['line_display'] ?? ''), (string) ($c['phone_number_id'] ?? ''));
                if ($line === '') {
                    continue;
                }
                $name = trim((string) ($c['name'] ?? ''));
                if ($name === '' || $name === $wa) {
                    $name = 'Client WhatsApp';
                }
                $out[] = array(
                    'phone' => $wa,
                    'name' => $name,
                    'line' => $line,
                    'line_label' => $line === self::LINE_3900 ? '+1 206-336-3900' : '+1 206-336-3620',
                    'last_at' => (string) ($c['last_at'] ?? ''),
                );
                $seen[$wa] = true;
            }
        }
        if (is_file(__DIR__ . '/PfUnipile.php')) {
            require_once __DIR__ . '/PfUnipile.php';
            if (class_exists('PfUnipile', false) && method_exists('PfUnipile', 'knownContactsPath')) {
                $path = PfUnipile::knownContactsPath($cfg);
                if (is_file($path)) {
                    $map = json_decode((string) @file_get_contents($path), true);
                    if (is_array($map)) {
                        foreach ($map as $row) {
                            if (!is_array($row)) {
                                continue;
                            }
                            $wa = preg_replace('/\D+/', '', (string) ($row['phone'] ?? '')) ?: '';
                            if ($wa === '' || isset($seen[$wa]) || self::isAgencyDigits($wa)) {
                                continue;
                            }
                            $chat = (string) ($row['chat_id'] ?? '');
                            if (strpos($chat, 'meta:') !== 0) {
                                continue;
                            }
                            $name = trim((string) ($row['name'] ?? ''));
                            $out[] = array(
                                'phone' => $wa,
                                'name' => $name !== '' ? $name : 'Client WhatsApp',
                                'line' => self::LINE_3620,
                                'line_label' => '+1 206-336-3620',
                                'last_at' => (string) ($row['last_at'] ?? ''),
                            );
                            $seen[$wa] = true;
                        }
                    }
                }
            }
        }
        usort($out, static function ($a, $b) {
            return strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? ''));
        });
        return array(
            'success' => true,
            'contacts' => array_values($out),
            'lines' => self::lines(),
            'count' => count($out),
        );
    }

    /**
     * @param list<string> $fromLines 12063363620 / 12063363900
     * @param list<string> $phones
     * @return array{success:bool,queued:int,message:string}
     */
    public static function enqueueCampaign(string $text, array $fromLines, array $phones, $cfg = null): array
    {
        $text = trim($text);
        $fromLines = array_values(array_unique(array_filter(array_map(static function ($d) {
            return self::normalizeLine((string) $d, '');
        }, $fromLines))));
        if ($fromLines === array()) {
            $fromLines = array(self::LINE_3620, self::LINE_3900);
        }
        if ($text === '') {
            return array('success' => false, 'queued' => 0, 'message' => 'Écrivez le message marketing.');
        }
        $cleanPhones = array();
        foreach ($phones as $p) {
            $d = preg_replace('/\D+/', '', (string) $p) ?: '';
            if ($d === '' || self::isAgencyDigits($d) || isset($cleanPhones[$d])) {
                continue;
            }
            $cleanPhones[$d] = $d;
        }
        if ($cleanPhones === array()) {
            return array('success' => false, 'queued' => 0, 'message' => 'Choisissez au moins un contact WhatsApp.');
        }
        $byPhoneLine = array();
        $snap = self::listContacts($cfg);
        foreach ($snap['contacts'] as $c) {
            if (!is_array($c)) {
                continue;
            }
            $byPhoneLine[(string) ($c['phone'] ?? '')] = (string) ($c['line'] ?? '');
        }
        if (!is_file(__DIR__ . '/PfWaBulk.php')) {
            return array('success' => false, 'queued' => 0, 'message' => 'File WhatsApp indisponible.');
        }
        require_once __DIR__ . '/PfWaBulk.php';
        $jobs = array();
        $names = array();
        foreach ($snap['contacts'] as $c) {
            if (is_array($c) && !empty($c['phone'])) {
                $names[(string) $c['phone']] = (string) ($c['name'] ?? '');
            }
        }
        foreach ($cleanPhones as $d) {
            $from = (string) ($byPhoneLine[$d] ?? '');
            if ($from !== self::LINE_3620 && $from !== self::LINE_3900) {
                $from = self::LINE_3620;
            }
            $jobs[] = array(
                'phone' => $d,
                'name' => (string) ($names[$d] ?? ''),
                'text' => $text,
                'kind' => 'marketing',
                'from_phone_id' => $from,
            );
        }
        $res = PfWaBulk::enqueueMany($jobs, $cfg);
        $n = (int) ($res['queued'] ?? 0);
        $queue = self::pendingQueue($cfg);
        return array(
            'success' => $n > 0,
            'queued' => $n,
            'queue' => $queue['items'],
            'queue_count' => $queue['count'],
            'message' => $n > 0
                ? ($n . ' message(s) WhatsApp mis en file. Chaque destinataire sera contacté depuis le numéro avec lequel il discute déjà.')
                : 'Aucun message n’a pu être mis en file.',
        );
    }

    /**
     * Messages encore dans la file WhatsApp (délai restant avant départ).
     *
     * @return array{success:bool,items:list<array<string,mixed>>,count:int}
     */
    public static function pendingQueue($cfg = null): array
    {
        $root = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $root = (string) $cfg['paths']['generated'];
        }
        $dir = rtrim(str_replace('\\', '/', $root), '/') . '/wa-bulk-queue';
        $now = time();
        $items = array();
        if (is_dir($dir)) {
            foreach (glob($dir . '/*.json') ?: array() as $file) {
                $job = json_decode((string) @file_get_contents($file), true);
                if (!is_array($job)) {
                    continue;
                }
                $due = (int) ($job['due_at'] ?? 0);
                $wait = max(0, $due - $now);
                $mins = $wait <= 0 ? 0 : (int) ceil($wait / 60);
                $from = preg_replace('/\D+/', '', (string) ($job['from_phone_id'] ?? '')) ?: '';
                $lineLabel = ($from === self::LINE_3900 || substr($from, -10) === '2063363900' || $from === '991454144062564')
                    ? '+1 206-336-3900'
                    : '+1 206-336-3620';
                $text = trim((string) ($job['text'] ?? ''));
                if (function_exists('mb_substr')) {
                    $preview = mb_substr($text, 0, 90, 'UTF-8');
                } else {
                    $preview = substr($text, 0, 90);
                }
                if (strlen($text) > 90) {
                    $preview .= '…';
                }
                $overdue = $wait <= 0;
                $err = trim((string) ($job['last_error'] ?? ''));
                $eta = $err !== ''
                    ? ('échec : ' . (function_exists('mb_substr') ? mb_substr($err, 0, 48, 'UTF-8') : substr($err, 0, 48)))
                    : ($overdue
                        ? 'dû maintenant'
                        : ($wait <= 20 ? 'imminent (moins d’1 min)' : ($mins <= 1 ? 'environ 1 min' : ('dans ' . $mins . ' min'))));
                $items[] = array(
                    'id' => (string) ($job['id'] ?? basename($file, '.json')),
                    'phone' => (string) ($job['phone'] ?? ''),
                    'name' => (string) ($job['name'] ?? ''),
                    'text' => $preview,
                    'line' => $from,
                    'line_label' => $lineLabel,
                    'kind' => (string) ($job['kind'] ?? ''),
                    'due_at' => $due,
                    'wait_sec' => $wait,
                    'wait_min' => $mins,
                    'attempt' => (int) ($job['attempt'] ?? 0),
                    'last_error' => $err,
                    'eta' => $eta,
                );
            }
        }
        usort($items, static function ($a, $b) {
            return ((int) ($a['due_at'] ?? 0)) <=> ((int) ($b['due_at'] ?? 0));
        });
        $status = array();
        if (is_file(__DIR__ . '/PfWaBulk.php')) {
            require_once __DIR__ . '/PfWaBulk.php';
            if (class_exists('PfWaBulk', false) && method_exists('PfWaBulk', 'status')) {
                $status = PfWaBulk::status($cfg);
            }
        }
        return array(
            'success' => true,
            'items' => array_values($items),
            'count' => count($items),
            'status' => $status,
        );
    }

    /**
     * Envoie quelques messages déjà dus, puis renvoie la file.
     *
     * @return array<string,mixed>
     */
    public static function flushAndList($cfg = null, int $max = 4): array
    {
        $flush = array('sent' => 0, 'errors' => 0, 'rate_limited' => false, 'processed' => 0);
        if (is_file(__DIR__ . '/PfWaBulk.php')) {
            require_once __DIR__ . '/PfWaBulk.php';
            if (class_exists('PfWaBulk', false) && method_exists('PfWaBulk', 'runDue')) {
                $flush = PfWaBulk::runDue($cfg, max(1, $max), false);
            }
        }
        $q = self::pendingQueue($cfg);
        $q['flush'] = $flush;
        return $q;
    }

    private static function normalizeLine(string $display, string $phoneId): string
    {
        $d = preg_replace('/\D+/', '', $display) ?: '';
        $id = preg_replace('/\D+/', '', $phoneId) ?: '';
        if ($d === self::LINE_3900 || substr($d, -10) === '2063363900' || $id === '991454144062564') {
            return self::LINE_3900;
        }
        if ($d === self::LINE_3620 || substr($d, -10) === '2063363620' || $id === self::CLOUD_3620) {
            return self::LINE_3620;
        }
        return '';
    }

    private static function isAgencyDigits(string $wa): bool
    {
        return $wa === self::LINE_3620 || $wa === self::LINE_3900
            || substr($wa, -10) === '2063363620' || substr($wa, -10) === '2063363900';
    }
}
