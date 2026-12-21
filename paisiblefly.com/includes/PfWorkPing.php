<?php
/**
 * Préviens l’espace work qu’un message vient d’arriver,
 * même si Keyna l’a déjà marqué comme lu, même écran verrouillé.
 */
declare(strict_types=1);

final class PfWorkPing
{
    public static function now(string $channel, string $who, string $text, string $id): void
    {
        @ignore_user_abort(true);
        $channel = strtolower(trim($channel));
        $labels = array(
            'whatsapp' => 'WhatsApp',
            'messenger' => 'Messenger',
            'instagram' => 'Instagram',
            'tiktok' => 'TikTok',
        );
        $label = $labels[$channel] ?? ($channel !== '' ? ucfirst($channel) : 'Message');
        $who = trim($who) !== '' ? trim($who) : 'Contact';
        $text = trim($text);
        if (function_exists('mb_substr')) {
            $text = mb_substr($text, 0, 180, 'UTF-8');
        } else {
            $text = substr($text, 0, 180);
        }
        if ($text === '') {
            $text = 'Nouveau message';
        }
        $item = array(
            'id' => $channel . ':' . ($id !== '' ? $id : substr(sha1($who . '|' . $text), 0, 16)),
            'title' => 'Paisible Fly',
            'body' => $label . ' : ' . $who . "\n" . $text,
            'tag' => $channel . ':' . ($id !== '' ? $id : substr(md5($who . '|' . $text), 0, 12)),
            'url' => '/?channel=' . rawurlencode($channel !== '' ? $channel : 'whatsapp'),
            'channel' => $channel,
        );
        $main = dirname(__DIR__);
        $gateFile = $main . '/generated/work-push-gate.json';
        $gateId = md5($channel . '|' . $who . '|' . $text);
        $gateFh = @fopen($gateFile, 'c+');
        if ($gateFh !== false && flock($gateFh, LOCK_EX)) {
            $rawGate = stream_get_contents($gateFh);
            $gate = json_decode($rawGate !== false ? $rawGate : '', true);
            if (!is_array($gate)) {
                $gate = array();
            }
            $nowTs = time();
            foreach ($gate as $k => $ts) {
                if ($nowTs - (int) $ts > 180) {
                    unset($gate[$k]);
                }
            }
            if ($gateId !== '' && isset($gate[$gateId])) {
                flock($gateFh, LOCK_UN);
                fclose($gateFh);
                return;
            }
            if ($gateId !== '') {
                $gate[$gateId] = $nowTs;
            }
            rewind($gateFh);
            ftruncate($gateFh, 0);
            fwrite($gateFh, json_encode($gate));
            fflush($gateFh);
            flock($gateFh, LOCK_UN);
            fclose($gateFh);
        }
        $bundleFile = $main . '/generated/work-push.json';
        $sender = __DIR__ . '/PfWorkPush.php';
        if (is_file($bundleFile) && is_file($sender)) {
            require_once $sender;
            $bundle = json_decode((string) @file_get_contents($bundleFile), true);
            if (is_array($bundle) && class_exists('PfWorkPush', false)) {
                $sent = PfWorkPush::sendBundle($bundle, $item);
                @file_put_contents($main . '/generated/work-push-last.txt', date('c') . ' sent=' . $sent . "\n");
                if ($sent > 0) {
                    return;
                }
            }
        }
        foreach (self::pushFiles() as $file) {
            if (!is_file($file)) {
                continue;
            }
            require_once $file;
            if (class_exists('PfWorkPush', false)) {
                $sent = PfWorkPush::sendNow($main, $item);
                if ($sent > 0) {
                    return;
                }
                break;
            }
        }
        self::postWork($item);
    }

    public static function tick(): void
    {
        $main = dirname(__DIR__);
        foreach (self::pushFiles() as $file) {
            if (!is_file($file)) {
                continue;
            }
            require_once $file;
            if (class_exists('PfWorkPush', false)) {
                PfWorkPush::dispatch($main);
                return;
            }
        }
        $secret = '';
        $paths = array(
            $main . '/generated/work-vapid-secret.txt',
            '/home/u764834466/domains/paisiblefly.com/public_html/generated/work-vapid-secret.txt',
            '/home/u764834466/domains/work.paisiblefly.com/public_html/data/vapid.json',
        );
        foreach ($paths as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = (string) @file_get_contents($path);
            if (strpos($path, '.json') !== false) {
                $saved = json_decode($raw, true);
                $secret = is_array($saved) ? (string) ($saved['secret'] ?? '') : '';
            } else {
                $secret = trim($raw);
            }
            if ($secret !== '') {
                break;
            }
        }
        if ($secret === '') {
            return;
        }
        $url = 'https://work.paisiblefly.com/?ajax=push_tick&key=' . rawurlencode($secret);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
            ));
            curl_exec($ch);
            curl_close($ch);
            return;
        }
        $ctx = stream_context_create(array(
            'http' => array('method' => 'GET', 'timeout' => 8, 'ignore_errors' => true),
        ));
        @file_get_contents($url, false, $ctx);
    }

    /** @return list<string> */
    private static function pushFiles(): array
    {
        $main = dirname(__DIR__);
        return array(
            '/home/u764834466/domains/work.paisiblefly.com/public_html/PfWorkPush.php',
            dirname($main) . '/work.paisiblefly.com/public_html/PfWorkPush.php',
            dirname($main, 2) . '/work.paisiblefly.com/public_html/PfWorkPush.php',
        );
    }

    /** @param array<string,mixed> $item */
    private static function postWork(array $item): void
    {
        $main = dirname(__DIR__);
        $secret = '';
        $paths = array(
            $main . '/generated/work-vapid-secret.txt',
            '/home/u764834466/domains/paisiblefly.com/public_html/generated/work-vapid-secret.txt',
            '/home/u764834466/domains/work.paisiblefly.com/public_html/data/vapid.json',
        );
        foreach ($paths as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = (string) @file_get_contents($path);
            if (substr($path, -5) === '.json') {
                $saved = json_decode($raw, true);
                $secret = is_array($saved) ? (string) ($saved['secret'] ?? '') : '';
            } else {
                $secret = trim($raw);
            }
            if ($secret !== '') {
                break;
            }
        }
        if ($secret === '') {
            return;
        }
        $url = 'https://work.paisiblefly.com/?ajax=push_now&key=' . rawurlencode($secret);
        $body = json_encode($item, JSON_UNESCAPED_UNICODE);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => (string) $body,
                CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
            ));
            curl_exec($ch);
            curl_close($ch);
            return;
        }
        $ctx = stream_context_create(array(
            'http' => array(
                'method' => 'POST',
                'timeout' => 8,
                'header' => "Content-Type: application/json\r\n",
                'content' => (string) $body,
                'ignore_errors' => true,
            ),
        ));
        @file_get_contents($url, false, $ctx);
    }
}
