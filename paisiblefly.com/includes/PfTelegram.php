<?php
/**
 * Telegram Bot — configuration (token BotFather).
 * Stockage : generated/telegram.json
 */
class PfTelegram
{
    public static function generatedDir($cfg = null): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function storePath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/telegram.json';
    }

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            'bot_token' => '',
            'bot_username' => '',
            'bot_name' => '',
            'connected' => false,
            'connected_at' => '',
            'updated_at' => '',
        ];
    }

    /** @return array<string,mixed> */
    public static function load($cfg = null): array
    {
        $defaults = self::defaults();
        $path = self::storePath($cfg);
        if (!is_file($path)) {
            return $defaults;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return $defaults;
        }
        return array_merge($defaults, $raw);
    }

    /** @param array<string,mixed> $data */
    public static function save(array $data, $cfg = null): bool
    {
        $dir = self::generatedDir($cfg);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $merged = array_merge(self::defaults(), $data);
        $merged['updated_at'] = date('c');
        $json = json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return $json !== false
            && @file_put_contents(self::storePath($cfg), $json, LOCK_EX) !== false;
    }

    /** @return array<string,mixed> */
    public static function publicStatus($cfg = null): array
    {
        $d = self::load($cfg);
        $token = trim((string) ($d['bot_token'] ?? ''));
        $hint = '';
        if ($token !== '') {
            $hint = strlen($token) > 14
                ? (substr($token, 0, 8) . '…' . substr($token, -4))
                : '********';
        }
        $connected = !empty($d['connected']) && $token !== '';
        return [
            'success' => true,
            'configured' => $token !== '',
            'connected' => $connected,
            'bot_token_set' => $token !== '',
            'bot_token_hint' => $hint,
            'bot_username' => (string) ($d['bot_username'] ?? ''),
            'bot_name' => (string) ($d['bot_name'] ?? ''),
            'connected_at' => (string) ($d['connected_at'] ?? ''),
        ];
    }

    /**
     * Valide le token via getMe et enregistre.
     * @return array<string,mixed>
     */
    public static function saveAndVerify(string $botToken, $cfg = null): array
    {
        $botToken = trim($botToken);
        $d = self::load($cfg);
        if ($botToken === '') {
            $botToken = (string) ($d['bot_token'] ?? '');
        }
        if ($botToken === '') {
            throw new InvalidArgumentException('Token Bot Telegram requis.');
        }
        $me = self::apiGetMe($botToken);
        $d['bot_token'] = $botToken;
        $d['bot_username'] = (string) ($me['username'] ?? '');
        $d['bot_name'] = (string) ($me['first_name'] ?? '');
        $d['connected'] = true;
        $d['connected_at'] = date('c');
        if (!self::save($d, $cfg)) {
            throw new RuntimeException('Impossible d’enregistrer Telegram.');
        }
        $st = self::publicStatus($cfg);
        $st['message'] = 'Bot Telegram connecté'
            . ($st['bot_username'] !== '' ? (' (@' . $st['bot_username'] . ')') : '')
            . '.';
        return $st;
    }

    /** @return array<string,mixed> */
    public static function disconnect($cfg = null): array
    {
        $d = self::load($cfg);
        $d['bot_token'] = '';
        $d['bot_username'] = '';
        $d['bot_name'] = '';
        $d['connected'] = false;
        $d['connected_at'] = '';
        self::save($d, $cfg);
        $st = self::publicStatus($cfg);
        $st['message'] = 'Telegram déconnecté.';
        return $st;
    }

    /** @return array<string,mixed> */
    private static function apiGetMe(string $token): array
    {
        $url = 'https://api.telegram.org/bot' . rawurlencode($token) . '/getMe';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 20,
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new RuntimeException('Telegram API : ' . ($err ?: 'échec réseau'));
            }
        } else {
            $raw = @file_get_contents($url);
            if ($raw === false) {
                throw new RuntimeException('Telegram API : échec réseau');
            }
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json) || empty($json['ok']) || !isset($json['result']) || !is_array($json['result'])) {
            $desc = is_array($json) ? (string) ($json['description'] ?? 'Token invalide') : 'Réponse invalide';
            throw new RuntimeException('Telegram : ' . $desc);
        }
        return $json['result'];
    }
}
