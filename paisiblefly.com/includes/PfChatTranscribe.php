<?php
/**
 * Transcription audio (STT) — Whisper via clé OpenAI admin (generated/openai.json).
 */
class PfChatTranscribe
{
    /** @param array<string,mixed>|null $cfg */
    private static function openaiData($cfg = null): array
    {
        if (!class_exists('PfOpenAi', false)) {
            $path = dirname(__DIR__) . '/includes/PfOpenAi.php';
            if (is_file($path)) {
                require_once $path;
            }
        }
        if (class_exists('PfOpenAi', false)) {
            return PfOpenAi::load($cfg);
        }
        return [];
    }

    /** @param array<string,mixed>|null $cfg */
    public static function apiKey($cfg = null): string
    {
        $d = self::openaiData($cfg);
        $stt = trim((string) ($d['stt_api_key'] ?? ''));
        if ($stt !== '') {
            return $stt;
        }
        $main = trim((string) ($d['api_key'] ?? ''));
        if ($main !== '') {
            return $main;
        }
        if (is_array($cfg)) {
            $k = trim((string) ($cfg['chat_stt']['api_key'] ?? $cfg['openai']['api_key'] ?? ''));
            if ($k !== '') {
                return $k;
            }
        }
        $env = trim((string) (getenv('OPENAI_API_KEY') ?: getenv('GROQ_API_KEY') ?: getenv('PF_CHAT_STT_KEY') ?: ''));
        if ($env !== '') {
            return $env;
        }
        foreach ([
            dirname(__DIR__) . '/config/openai.key',
            dirname(__DIR__) . '/config/groq.key',
            dirname(__DIR__) . '/config/chat_stt.key',
        ] as $file) {
            if (is_file($file)) {
                $k = trim((string) @file_get_contents($file));
                if ($k !== '') {
                    return $k;
                }
            }
        }
        return '';
    }

    /** @param array<string,mixed>|null $cfg */
    public static function endpoint($cfg = null): string
    {
        $d = self::openaiData($cfg);
        $provider = strtolower(trim((string) (
            ($d['stt_provider'] ?? '')
            ?: (is_array($cfg) ? ($cfg['chat_stt']['provider'] ?? '') : '')
            ?: (getenv('PF_CHAT_STT_PROVIDER') ?: '')
        )));
        $key = self::apiKey($cfg);
        $hasGroqFile = is_file(dirname(__DIR__) . '/config/groq.key');
        if ($provider === 'groq'
            || ($key !== '' && getenv('GROQ_API_KEY') && !getenv('OPENAI_API_KEY') && empty($d['api_key']) && empty($d['stt_api_key']))
            || ($hasGroqFile && $provider !== 'openai' && empty($d['api_key']))) {
            return 'https://api.groq.com/openai/v1/audio/transcriptions';
        }
        $custom = is_array($cfg) ? trim((string) ($cfg['chat_stt']['endpoint'] ?? '')) : '';
        if ($custom !== '') {
            return $custom;
        }
        $base = trim((string) ($d['base_url'] ?? ''));
        if ($base !== '') {
            return rtrim($base, '/') . '/audio/transcriptions';
        }
        return 'https://api.openai.com/v1/audio/transcriptions';
    }

    /** @param array<string,mixed>|null $cfg */
    public static function model($cfg = null): string
    {
        $d = self::openaiData($cfg);
        $m = trim((string) ($d['stt_model'] ?? ''));
        if ($m !== '') {
            return $m;
        }
        $m = is_array($cfg) ? trim((string) ($cfg['chat_stt']['model'] ?? '')) : '';
        if ($m !== '') {
            return $m;
        }
        if (strpos(self::endpoint($cfg), 'groq.com') !== false) {
            return 'whisper-large-v3-turbo';
        }
        return 'whisper-1';
    }

    /**
     * Transcription robuste : retry sans langue + prompt.
     *
     * @param array<string,mixed>|null $cfg
     * @return array{ok:bool,text:string,message?:string,attempts?:int}
     */
    public static function transcribeFile(string $path, string $langHint = '', $cfg = null): array
    {
        if ($path === '' || !is_file($path) || filesize($path) < 64) {
            return ['ok' => false, 'text' => '', 'message' => 'Fichier audio introuvable ou trop court.'];
        }
        $key = self::apiKey($cfg);
        if ($key === '') {
            return ['ok' => false, 'text' => '', 'message' => 'Clé OpenAI absente. Enregistrez-la dans Admin → API → OpenAI.'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'text' => '', 'message' => 'cURL requis pour la transcription.'];
        }

        $lang = strtolower(trim($langHint));
        if (preg_match('/^([a-z]{2})/', $lang, $m)) {
            $lang = $m[1];
        } else {
            $lang = '';
        }

        $prompts = [
            'fr' => 'Transcription fidèle en français d’un message vocal client Paisible Fly (RDV, voyage, bourse, NIF, passeport).',
            'en' => 'Accurate English transcription of a Paisible Fly customer voice message.',
            'pt' => 'Transcrição fiel em português de uma mensagem de voz de cliente Paisible Fly.',
            'ar' => 'تفريغ صوتي دقيق بالعربية لرسالة عميل Paisible Fly.',
        ];
        $prompt = $prompts[$lang] ?? $prompts['fr'];

        /* Tentatives : avec langue → sans langue → sans prompt */
        $attempts = [];
        if ($lang !== '') {
            $attempts[] = ['language' => $lang, 'prompt' => $prompt];
        }
        $attempts[] = ['language' => '', 'prompt' => $prompt];
        $attempts[] = ['language' => '', 'prompt' => ''];

        $lastMsg = 'Transcription échouée.';
        $n = 0;
        foreach ($attempts as $opt) {
            $n++;
            $res = self::requestOnce($path, $key, $cfg, $opt['language'], $opt['prompt']);
            if (!empty($res['ok']) && trim((string) ($res['text'] ?? '')) !== '') {
                $res['attempts'] = $n;
                return $res;
            }
            $lastMsg = (string) ($res['message'] ?? $lastMsg);
            /* Si clé invalide, inutile de retenter */
            if (stripos($lastMsg, 'Incorrect API key') !== false
                || stripos($lastMsg, 'invalid_api_key') !== false
                || stripos($lastMsg, 'Clé OpenAI') !== false) {
                break;
            }
        }
        return ['ok' => false, 'text' => '', 'message' => $lastMsg, 'attempts' => $n];
    }

    /**
     * @param array<string,mixed>|null $cfg
     * @return array{ok:bool,text:string,message?:string}
     */
    private static function requestOnce(string $path, string $key, $cfg, string $lang, string $prompt): array
    {
        $mime = 'application/octet-stream';
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $map = [
            'webm' => 'audio/webm', 'ogg' => 'audio/ogg', 'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4', 'mp4' => 'audio/mp4', 'wav' => 'audio/wav', 'aac' => 'audio/aac',
            'mpeg' => 'audio/mpeg', 'mpga' => 'audio/mpeg',
        ];
        if (isset($map[$ext])) {
            $mime = $map[$ext];
        } elseif (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $det = (string) finfo_file($fi, $path);
                finfo_close($fi);
                if (strpos($det, 'audio/') === 0 || $det === 'video/webm') {
                    $mime = $det === 'video/webm' ? 'audio/webm' : $det;
                }
            }
        }

        /* Nom de fichier explicite : Whisper est sensible à l’extension */
        $basename = 'voice.' . ($ext !== '' ? $ext : 'webm');
        $cfile = class_exists('CURLFile')
            ? new CURLFile($path, $mime, $basename)
            : '@' . $path;

        $post = [
            'file' => $cfile,
            'model' => self::model($cfg),
            'response_format' => 'json',
            'temperature' => '0',
        ];
        if ($lang !== '' && strlen($lang) === 2) {
            $post['language'] = $lang;
        }
        if ($prompt !== '') {
            $post['prompt'] = $prompt;
        }

        $ch = curl_init(self::endpoint($cfg));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $key,
            ],
            CURLOPT_POSTFIELDS => $post,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'text' => '', 'message' => $cerr !== '' ? ('STT réseau : ' . $cerr) : 'Transcription HTTP vide.'];
        }
        $json = json_decode($raw, true);
        $text = '';
        if (is_array($json)) {
            $text = trim((string) ($json['text'] ?? ''));
            if ($text === '' && !empty($json['error']['message'])) {
                return ['ok' => false, 'text' => '', 'message' => (string) $json['error']['message']];
            }
        }
        if ($text === '' || $code < 200 || $code >= 300) {
            $hint = is_array($json) && !empty($json['error']['message'])
                ? (string) $json['error']['message']
                : ('HTTP ' . $code);
            return ['ok' => false, 'text' => '', 'message' => 'Transcription échouée (' . $hint . ').'];
        }
        if (function_exists('mb_substr')) {
            $text = mb_substr($text, 0, 4000);
        } else {
            $text = substr($text, 0, 4000);
        }
        return ['ok' => true, 'text' => $text];
    }
}
