<?php
/**
 * OpenAI / LLM — clés API partagées (Paramètres → API → OpenAI).
 * Stockage : generated/openai.json
 * Utilisé par Agent Site, Agent Pub, STT, etc.
 */
class PfOpenAi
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
        return self::generatedDir($cfg) . '/openai.json';
    }

    /**
     * @return array<string,mixed>
     */
    public static function defaults(): array
    {
        return [
            'provider' => 'openai',
            'api_key' => '',
            'org_id' => '',
            'base_url' => '',
            'chat_model' => 'gpt-4o-mini',
            'temperature' => '0.4',
            'max_tokens' => '1200',
            'stt_provider' => 'openai',
            'stt_model' => 'whisper-1',
            'stt_api_key' => '',
            'updated_at' => '',
        ];
    }

    /**
     * @return array<string,mixed>
     */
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

    /**
     * @param array<string,mixed> $data
     */
    public static function save(array $data, $cfg = null): bool
    {
        $dir = self::generatedDir($cfg);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $data['updated_at'] = date('c');
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return $json !== false
            && @file_put_contents(self::storePath($cfg), $json, LOCK_EX) !== false;
    }

    private static function maskKey(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }
        if (strlen($key) <= 12) {
            return '********';
        }
        return substr($key, 0, 7) . '…' . substr($key, -4);
    }

    /**
     * @return array<string,mixed>
     */
    public static function publicStatus($cfg = null): array
    {
        $d = self::load($cfg);
        $apiKey = trim((string) ($d['api_key'] ?? ''));
        $sttKey = trim((string) ($d['stt_api_key'] ?? ''));
        return [
            'success' => true,
            'configured' => $apiKey !== '',
            'provider' => (string) ($d['provider'] ?? 'openai'),
            'org_id' => (string) ($d['org_id'] ?? ''),
            'base_url' => (string) ($d['base_url'] ?? ''),
            'chat_model' => (string) ($d['chat_model'] ?? 'gpt-4o-mini'),
            'temperature' => (string) ($d['temperature'] ?? '0.4'),
            'max_tokens' => (string) ($d['max_tokens'] ?? '1200'),
            'stt_provider' => (string) ($d['stt_provider'] ?? 'openai'),
            'stt_model' => (string) ($d['stt_model'] ?? 'whisper-1'),
            'api_key_set' => $apiKey !== '',
            'api_key_hint' => self::maskKey($apiKey),
            'api_key_value' => $apiKey,
            'stt_api_key_set' => $sttKey !== '',
            'stt_api_key_hint' => self::maskKey($sttKey),
            'stt_api_key_value' => $sttKey,
            'updated_at' => (string) ($d['updated_at'] ?? ''),
        ];
    }

    /**
     * Credentials prêts pour le runtime Agent AI.
     *
     * @return array{api_key:string,provider:string,base_url:string,org_id:string,chat_model:string,temperature:string,max_tokens:string}
     */
    public static function runtimeCredentials($cfg = null): array
    {
        $d = self::load($cfg);
        $apiKey = trim((string) ($d['api_key'] ?? ''));
        if ($apiKey === '') {
            $env = trim((string) (getenv('OPENAI_API_KEY') ?: ''));
            if ($env !== '') {
                $apiKey = $env;
            } elseif (is_file(dirname(__DIR__) . '/config/openai.key')) {
                $apiKey = trim((string) @file_get_contents(dirname(__DIR__) . '/config/openai.key'));
            }
        }
        return [
            'api_key' => $apiKey,
            'provider' => (string) ($d['provider'] ?? 'openai'),
            'base_url' => (string) ($d['base_url'] ?? ''),
            'org_id' => (string) ($d['org_id'] ?? ''),
            'chat_model' => (string) ($d['chat_model'] ?? 'gpt-4o-mini'),
            'temperature' => (string) ($d['temperature'] ?? '0.4'),
            'max_tokens' => (string) ($d['max_tokens'] ?? '1200'),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function saveFromRequest(array $input, $cfg = null): array
    {
        $data = self::load($cfg);
        $str = static function ($k, $default = '') use ($input): string {
            return trim((string) ($input[$k] ?? $default));
        };

        $provider = strtolower($str('provider', 'openai'));
        $allowed = ['openai', 'anthropic', 'groq', 'azure', 'custom'];
        if (!in_array($provider, $allowed, true)) {
            $provider = 'openai';
        }
        $data['provider'] = $provider;
        $data['org_id'] = $str('org_id');
        $data['base_url'] = $str('base_url');
        $data['chat_model'] = $str('chat_model', 'gpt-4o-mini') ?: 'gpt-4o-mini';
        $data['stt_provider'] = strtolower($str('stt_provider', 'openai') ?: 'openai');
        $data['stt_model'] = $str('stt_model', 'whisper-1') ?: 'whisper-1';

        $temp = (float) str_replace(',', '.', $str('temperature', '0.4'));
        if ($temp < 0) {
            $temp = 0;
        }
        if ($temp > 2) {
            $temp = 2;
        }
        $data['temperature'] = (string) $temp;

        $maxTok = (int) $str('max_tokens', '1200');
        if ($maxTok < 64) {
            $maxTok = 64;
        }
        if ($maxTok > 8000) {
            $maxTok = 8000;
        }
        $data['max_tokens'] = (string) $maxTok;

        $apiKey = $str('api_key');
        if ($apiKey !== '') {
            $data['api_key'] = $apiKey;
        }
        $sttKey = $str('stt_api_key');
        if ($sttKey !== '') {
            $data['stt_api_key'] = $sttKey;
        }

        if (!self::save($data, $cfg)) {
            throw new RuntimeException('Impossible d’enregistrer la configuration OpenAI.');
        }

        $st = self::publicStatus($cfg);
        $st['message'] = 'Configuration OpenAI enregistrée.';
        return $st;
    }
}
