<?php
/**
 * Apprentissage Keyna à partir de l’historique WhatsApp Meta (style Meta Business Agent).
 * Extrait des échanges client ↔ agence pour calibrer le ton et les réponses.
 */
class PfKeynaMetaLearn
{
    private const MAX_PAIRS = 40;
    private const MAX_BLOCK_CHARS = 12000;

    public static function storePath($cfg = null): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false)) {
                $dir = PfAgentAi::generatedDir($cfg);
            }
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return rtrim(str_replace('\\', '/', $dir), '/') . '/keyna-meta-lessons.json';
    }

    /**
     * Relit l’inbox Meta et met à jour les leçons (paires question → réponse agence).
     */
    public static function harvest($cfg = null): array
    {
        $path = self::storePath($cfg);
        if (is_file($path) && (time() - (int) @filemtime($path)) < 1800) {
            $row = json_decode((string) @file_get_contents($path), true);
            return [
                'ok' => true,
                'pairs' => (int) ($row['count'] ?? 0),
                'cached' => true,
            ];
        }
        if (!is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
            return ['ok' => false, 'pairs' => 0];
        }
        require_once __DIR__ . '/PfWhatsAppMeta.php';
        if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'loadInbox')) {
            return ['ok' => false, 'pairs' => 0];
        }
        $box = PfWhatsAppMeta::loadInbox();
        $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : [];
        if ($msgs === []) {
            return ['ok' => true, 'pairs' => 0];
        }

        /* Grouper par peer (from/to). */
        $byPeer = [];
        foreach ($msgs as $m) {
            if (!is_array($m)) {
                continue;
            }
            $dir = (string) ($m['direction'] ?? '');
            $body = trim((string) ($m['body'] ?? ''));
            if ($body === '' || ($dir !== 'in' && $dir !== 'out')) {
                continue;
            }
            $from = preg_replace('/\D+/', '', (string) ($m['from'] ?? '')) ?: '';
            $to = preg_replace('/\D+/', '', (string) ($m['to'] ?? '')) ?: '';
            $peer = $dir === 'in' ? $from : ($to !== '' ? $to : $from);
            if ($peer === '') {
                continue;
            }
            if (!isset($byPeer[$peer])) {
                $byPeer[$peer] = [];
            }
            $byPeer[$peer][] = [
                'dir' => $dir,
                'body' => self::clip($body, 500),
                'at' => (string) ($m['at'] ?? $m['ts'] ?? ''),
            ];
        }

        $pairs = [];
        foreach ($byPeer as $peer => $rows) {
            $pendingUser = '';
            foreach ($rows as $row) {
                if ($row['dir'] === 'in') {
                    $pendingUser = $row['body'];
                    continue;
                }
                if ($pendingUser === '' || $row['body'] === '') {
                    continue;
                }
                /* Ignorer confirmations admin KEY-1102. */
                if (stripos($row['body'], 'KEY-1102') !== false
                    || stripos($row['body'], 'Session d’instructions') !== false
                ) {
                    $pendingUser = '';
                    continue;
                }
                $pairs[] = [
                    'peer' => $peer,
                    'user' => $pendingUser,
                    'agent' => $row['body'],
                    'at' => $row['at'],
                ];
                $pendingUser = '';
            }
        }

        if (count($pairs) > self::MAX_PAIRS) {
            $pairs = array_slice($pairs, -self::MAX_PAIRS);
        }

        $payload = [
            'updated_at' => date('c'),
            'source' => 'whatsapp-meta-inbox',
            'pairs' => $pairs,
            'count' => count($pairs),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json !== false) {
            @file_put_contents(self::storePath($cfg), $json, LOCK_EX);
        }
        return ['ok' => true, 'pairs' => count($pairs)];
    }

    /** Bloc injecté dans le prompt système Keyna. */
    public static function lessonsBlock($cfg = null): string
    {
        $path = self::storePath($cfg);
        if (!is_file($path)) {
            self::harvest($cfg);
        }
        if (!is_file($path)) {
            return '';
        }
        $row = json_decode((string) @file_get_contents($path), true);
        if (!is_array($row)) {
            return '';
        }
        $pairs = is_array($row['pairs'] ?? null) ? $row['pairs'] : [];
        if ($pairs === []) {
            return '';
        }
        /* Rafraîchir si > 6 h. */
        $updated = strtotime((string) ($row['updated_at'] ?? '')) ?: 0;
        if ($updated < time() - 21600) {
            self::harvest($cfg);
            $row = json_decode((string) @file_get_contents($path), true);
            $pairs = is_array($row['pairs'] ?? null) ? $row['pairs'] : $pairs;
        }

        $lines = [
            "——— APPRENTISSAGE HISTORIQUE WHATSAPP META ———",
            "Exemples réels de conversations agence (ton & habitudes). "
            . "Inspire-toi du style, sans inventer de faits hors base :",
        ];
        $n = 0;
        foreach (array_reverse($pairs) as $p) {
            if (!is_array($p)) {
                continue;
            }
            $u = trim((string) ($p['user'] ?? ''));
            $a = trim((string) ($p['agent'] ?? ''));
            if ($u === '' || $a === '') {
                continue;
            }
            $n++;
            $lines[] = "Exemple {$n} — Client : " . self::clip($u, 220);
            $lines[] = "Agence : " . self::clip($a, 280);
            if ($n >= 12) {
                break;
            }
        }
        $lines[] = "——— FIN APPRENTISSAGE META ———";
        $block = implode("\n", $lines);
        if (function_exists('mb_strlen') && mb_strlen($block, 'UTF-8') > self::MAX_BLOCK_CHARS) {
            $block = mb_substr($block, 0, self::MAX_BLOCK_CHARS, 'UTF-8');
        }
        return $block;
    }

    private static function clip(string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?: $s);
        if (function_exists('mb_strlen') && mb_strlen($s, 'UTF-8') > $max) {
            return mb_substr($s, 0, $max, 'UTF-8') . '…';
        }
        if (strlen($s) > $max) {
            return substr($s, 0, $max) . '…';
        }
        return $s;
    }
}
