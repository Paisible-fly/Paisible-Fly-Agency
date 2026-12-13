<?php
/**
 * TTS public Keyna / assistance — voix Google Translate (français par défaut).
 * POST/GET : text, lang?
 */
declare(strict_types=1);

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'GET ou POST requis.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

$text = trim((string) ($_POST['text'] ?? $_GET['text'] ?? ''));
$lang = strtolower(trim((string) ($_POST['lang'] ?? $_GET['lang'] ?? 'fr')));
$lang = preg_replace('/[^a-z\-]/', '', $lang) ?? 'fr';

$ttsMap = [
    'zhcn' => 'zh-CN', 'zh-cn' => 'zh-CN', 'zh' => 'zh-CN',
    'ar' => 'ar', 'fr' => 'fr', 'en' => 'en', 'es' => 'es', 'ru' => 'ru',
    'pt' => 'pt', 'de' => 'de', 'it' => 'it', 'nl' => 'nl', 'ja' => 'ja',
    'ko' => 'ko', 'tr' => 'tr', 'hi' => 'hi', 'pl' => 'pl', 'ro' => 'ro',
    'uk' => 'uk', 'sv' => 'sv', 'el' => 'el', 'he' => 'iw', 'th' => 'th',
    'vi' => 'vi', 'id' => 'id', 'ms' => 'ms', 'tl' => 'tl', 'fil' => 'tl',
    'ln' => 'fr',
];
if (isset($ttsMap[$lang])) {
    $lang = $ttsMap[$lang];
} else {
    $short = substr($lang, 0, 2);
    $lang = ($short !== '' && isset($ttsMap[$short])) ? $ttsMap[$short] : ($short !== '' ? $short : 'fr');
}

if (function_exists('mb_substr')) {
    $text = mb_substr($text, 0, 400, 'UTF-8');
} else {
    $text = substr($text, 0, 400);
}

/* Anti-abus simple (session) */
$now = time();
$bucket = $_SESSION['pf_agent_tts'] ?? ['t' => $now, 'n' => 0];
if (!is_array($bucket) || ($now - (int) ($bucket['t'] ?? 0)) > 60) {
    $bucket = ['t' => $now, 'n' => 0];
}
$bucket['n'] = (int) ($bucket['n'] ?? 0) + 1;
$_SESSION['pf_agent_tts'] = $bucket;
if ($bucket['n'] > 90) {
    http_response_code(429);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Trop de lectures audio. Réessayez dans une minute.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($text === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Texte vide.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$q = rawurlencode($text);
$tl = rawurlencode($lang);

$audio = '';
$ctype = 'audio/mpeg';

/* 1) OpenAI TTS — Nova / tts-1, sans charger l’agent (trop lent). */
$oaFile = dirname(__DIR__) . '/includes/PfOpenAi.php';
$oaJson = dirname(__DIR__) . '/generated/openai.json';
$apiKey = '';
$org = '';
if (is_file($oaFile)) {
    require_once $oaFile;
    if (class_exists('PfOpenAi', false)) {
        $cred = PfOpenAi::runtimeCredentials();
        $apiKey = trim((string) ($cred['api_key'] ?? ''));
        $org = trim((string) ($cred['org_id'] ?? ''));
    }
}
if ($apiKey === '' && is_file($oaJson)) {
    $raw = json_decode((string) @file_get_contents($oaJson), true);
    if (is_array($raw)) {
        $apiKey = trim((string) ($raw['api_key'] ?? ''));
        $org = trim((string) ($raw['org_id'] ?? ''));
    }
}
if ($apiKey !== '' && function_exists('curl_init')) {
    $want = strtolower(trim((string) ($_POST['voice'] ?? $_GET['voice'] ?? 'nova')));
    if (strpos($want, 'oa:') === 0) {
        $want = substr($want, 3);
    }
    $oaVoice = 'nova';
    if (preg_match('/^(alloy|ash|ballad|coral|echo|sage|shimmer|verse|marin|cedar|nova|onyx|fable)$/', $want)) {
        $oaVoice = $want;
    }
    $classic = ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'];
    if (!in_array($oaVoice, $classic, true)) {
        $oaVoice = 'nova';
    }
    $payload = json_encode([
        'model' => 'tts-1',
        'voice' => $oaVoice,
        'input' => $text,
        'response_format' => 'mp3',
    ], JSON_UNESCAPED_UNICODE);
    $ch = curl_init('https://api.openai.com/v1/audio/speech');
    $hdrs = [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
    ];
    if ($org !== '') {
        $hdrs[] = 'OpenAI-Organization: ' . $org;
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $hdrs,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 10,
    ]);
    $bin = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 200 && $code < 300 && $bin !== '' && strlen($bin) >= 64) {
        $audio = $bin;
        $ctype = 'audio/mpeg';
    }
}

$ttsUrls = [
    'https://translate.googleapis.com/translate_tts?ie=UTF-8&client=gtx&tl=' . $tl . '&q=' . $q,
    'https://translate.google.com/translate_tts?ie=UTF-8&client=tw-ob&tl=' . $tl . '&q=' . $q,
    'https://translate.google.com/translate_tts?ie=UTF-8&client=gtx&tl=' . $tl . '&q=' . $q,
];
$ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36';

if ($audio === '') {
    foreach ($ttsUrls as $url) {
        if (!function_exists('curl_init')) {
            break;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: audio/mpeg,audio/*;q=0.9,*/*;q=0.8',
                'Referer: https://translate.google.com/',
            ],
            CURLOPT_USERAGENT => $ua,
        ]);
        $bin = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ct = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($code >= 200 && $code < 300 && $bin !== '' && strlen($bin) >= 64) {
            $audio = $bin;
            if ($ct !== '' && stripos($ct, 'audio') !== false) {
                $parts = preg_split('/;/', $ct);
                $ctype = is_array($parts) && $parts[0] !== '' ? $parts[0] : $ctype;
            }
            break;
        }
    }
}

if ($audio === '') {
    http_response_code(502);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Audio indisponible.'], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: ' . $ctype);
header('Content-Length: ' . (string) strlen($audio));
echo $audio;
exit;
