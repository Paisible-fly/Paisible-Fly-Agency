<?php
/**
 * Pipeline multimodal Keyna — images, PDF, Word, audio, vidéo.
 *
 * 1) Détecte le type (MIME + extension + magie).
 * 2) Route :
 *    - image  → vision LLM (GPT-4o / Gemini) en Base64
 *    - PDF    → extraction texte (+ 1re page vision si vide) / Gemini fichier brut
 *    - Word   → extraction XML / PhpWord
 *    - audio  → Whisper / gpt-4o-transcribe
 *    - vidéo  → Whisper + images + Gemini natif si le fichier est assez petit
 * 3) Assemble un bloc « analyse interne » pour le prompt Keyna.
 */
class PfKeynaMultimodal
{
    /**
     * @return array{ok:bool,text:string,kind:string,mime:string,message?:string}
     */
    public static function analyze(string $path, string $mime = '', string $filename = '', $cfg = null, string $caption = ''): array
    {
        $path = (string) $path;
        if ($path === '' || !is_file($path) || filesize($path) < 8) {
            return array('ok' => false, 'text' => '', 'kind' => '', 'mime' => '', 'message' => 'fichier_manquant');
        }
        $filename = basename($filename !== '' ? $filename : $path);
        $sniff = self::sniffFromBytes($path);
        if ($sniff['ext'] !== '' && (pathinfo($filename, PATHINFO_EXTENSION) === '' || preg_match('/^(bin|dat|tmp)$/i', (string) pathinfo($filename, PATHINFO_EXTENSION)))) {
            $filename .= '.' . $sniff['ext'];
        }
        $mime = self::detectMime($path, $mime !== '' ? $mime : $sniff['mime'], $filename);
        $kind = self::kindFromMime($mime, $filename);
        if ($kind === 'file' && $sniff['kind'] !== '') {
            $kind = $sniff['kind'];
            if ($sniff['mime'] !== '') {
                $mime = $sniff['mime'];
            }
        }
        self::log('analyze kind=' . $kind . ' mime=' . $mime . ' file=' . $filename . ' bytes=' . filesize($path));

        $extracted = '';
        $vision = '';
        $transcript = '';
        $gemini = '';

        if (in_array($kind, array('text', 'sheet', 'word', 'pdf'), true)) {
            $extracted = self::extractText($path, $kind, $filename);
        }

        if ($kind === 'audio' || $kind === 'video') {
            $transcript = self::transcribe($path, $mime !== '' ? $mime : ($kind === 'video' ? 'video/mp4' : 'audio/mpeg'), $cfg);
            if ($transcript === '' && $kind === 'video') {
                $wav = self::extractAudioTrack($path);
                if ($wav !== '' && is_file($wav)) {
                    $transcript = self::transcribe($wav, 'audio/wav', $cfg);
                    @unlink($wav);
                }
            }
        }

        if ($kind === 'image' || $kind === 'file') {
            $jpeg = self::toJpegFile($path);
            $vision = self::visionImage($jpeg !== '' ? $jpeg : $path, 'image/jpeg', $cfg, $caption);
            if ($jpeg !== '' && $jpeg !== $path) {
                @unlink($jpeg);
            }
            if ($vision === '') {
                $gemini = self::geminiInline($path, $mime, $caption, $cfg, 'image');
            }
        }
        if ($kind === 'pdf') {
            if (strlen(trim($extracted)) < 80) {
                $page = self::pdfFirstPageJpeg($path);
                if ($page !== '' && is_file($page)) {
                    $vision = self::visionImage($page, 'image/jpeg', $cfg, $caption);
                    @unlink($page);
                }
            }
            if (strlen(trim($extracted)) < 80 && $vision === '') {
                $gemini = self::geminiInline($path, 'application/pdf', $caption, $cfg, 'pdf');
            }
        }
        if ($kind === 'video') {
            if ($gemini === '') {
                $gemini = self::geminiInline($path, $mime !== '' ? $mime : 'video/mp4', $caption, $cfg, 'video');
            }
            if ($vision === '') {
                foreach (self::videoStills($path) as $still) {
                    if (!is_file($still)) {
                        continue;
                    }
                    $d = self::visionImage($still, 'image/jpeg', $cfg, $caption);
                    @unlink($still);
                    if ($d !== '') {
                        $vision = trim($vision . "\n---\n" . $d);
                    }
                }
            }
        }
        /* Dernier filet : octet-stream inconnu → tenter PDF puis audio. */
        if ($kind === 'file' && $extracted === '' && $vision === '' && $transcript === '') {
            $extracted = self::extractText($path, 'pdf', $filename . '.pdf');
            if ($extracted === '') {
                $transcript = self::transcribe($path, $mime !== '' ? $mime : 'audio/mpeg', $cfg);
            }
        }

        $bits = array();
        if (trim($caption) !== '') {
            $bits[] = 'Légende client : ' . trim($caption);
        }
        $bits[] = 'Fichier : ' . $filename . ' (' . $kind . ', ' . $mime . ')';
        $extracted = self::clip($extracted, 9000);
        $transcript = self::clip($transcript, 6000);
        $vision = self::clip($vision, 4000);
        $gemini = self::clip($gemini, 4000);
        if ($extracted !== '') {
            $bits[] = "Texte lu dans le fichier :\n" . $extracted;
        }
        if ($transcript !== '') {
            $bits[] = "Transcription audio :\n" . $transcript;
        }
        if ($vision !== '') {
            $bits[] = "Lecture visuelle :\n" . $vision;
        }
        if ($gemini !== '') {
            $bits[] = "Analyse multimodale (Gemini) :\n" . $gemini;
        }

        if (count($bits) <= 1) {
            return array(
                'ok' => true,
                'kind' => $kind,
                'mime' => $mime,
                'message' => 'lecture_vide',
                'text' => "analyse interne du fichier reçu : lecture_vide. "
                    . "Le média est illisible ou incomplet. Dis-le poliment au client et demande une photo plus nette, "
                    . "un PDF, ou une précision. N’invente pas le contenu.",
            );
        }

        return array(
            'ok' => true,
            'kind' => $kind,
            'mime' => $mime,
            'text' => "analyse interne du fichier reçu (ne pas recopier tel quel) :\n" . implode("\n\n", $bits),
        );
    }

    /**
     * @return array{ext:string,mime:string,kind:string}
     */
    public static function sniffFromBytes(string $path): array
    {
        $blank = array('ext' => '', 'mime' => '', 'kind' => '');
        $head = (string) @file_get_contents($path, false, null, 0, 16);
        if ($head === '') {
            return $blank;
        }
        if (strncmp($head, '%PDF', 4) === 0) {
            return array('ext' => 'pdf', 'mime' => 'application/pdf', 'kind' => 'pdf');
        }
        if (strlen($head) >= 3 && ord($head[0]) === 0xFF && ord($head[1]) === 0xD8) {
            return array('ext' => 'jpg', 'mime' => 'image/jpeg', 'kind' => 'image');
        }
        if (strncmp($head, "\x89PNG", 4) === 0) {
            return array('ext' => 'png', 'mime' => 'image/png', 'kind' => 'image');
        }
        if (strncmp($head, 'GIF8', 4) === 0) {
            return array('ext' => 'gif', 'mime' => 'image/gif', 'kind' => 'image');
        }
        if (strncmp($head, 'RIFF', 4) === 0 && strpos($head, 'WEBP') !== false) {
            return array('ext' => 'webp', 'mime' => 'image/webp', 'kind' => 'image');
        }
        if (strncmp($head, 'PK', 2) === 0) {
            return array('ext' => 'docx', 'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'kind' => 'word');
        }
        if (strncmp($head, 'ID3', 3) === 0 || (strlen($head) >= 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0)) {
            return array('ext' => 'mp3', 'mime' => 'audio/mpeg', 'kind' => 'audio');
        }
        if (strncmp($head, 'OggS', 4) === 0) {
            return array('ext' => 'ogg', 'mime' => 'audio/ogg', 'kind' => 'audio');
        }
        if (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp') {
            $brand = strtolower(substr($head, 8, 4));
            if (strpos($brand, 'm4a') !== false || $brand === 'M4A ') {
                return array('ext' => 'm4a', 'mime' => 'audio/mp4', 'kind' => 'audio');
            }
            return array('ext' => 'mp4', 'mime' => 'video/mp4', 'kind' => 'video');
        }
        return $blank;
    }

    /** Data-URL JPEG pour envoyer l’image dans le chat LLM. */
    public static function toJpegDataUrl(string $path): string
    {
        $jpeg = self::toJpegFile($path);
        $use = $jpeg !== '' ? $jpeg : $path;
        $bin = @file_get_contents($use);
        if ($jpeg !== '' && $jpeg !== $path) {
            @unlink($jpeg);
        }
        if (!is_string($bin) || strlen($bin) < 32) {
            return '';
        }
        if (strlen($bin) > 3500000) {
            return '';
        }
        return 'data:image/jpeg;base64,' . base64_encode($bin);
    }

    public static function looksLikeMediaMessage(string $text): bool
    {
        return (bool) preg_match(
            '/analyse interne|\[image reçue\]|\[document reçu\]|\[vidéo reçue\]|\[média\s|\[fichier reçu\]|lecture visuelle|transcription audio/iu',
            $text
        );
    }

    public static function detectMime(string $path, string $hintMime = '', string $filename = ''): string
    {
        $hintMime = strtolower(trim($hintMime));
        if ($hintMime !== '' && strpos($hintMime, '/') !== false && strpos($hintMime, 'octet-stream') === false) {
            return preg_replace('/;.*$/', '', $hintMime) ?? $hintMime;
        }
        if (function_exists('finfo_open')) {
            $fi = @finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $got = strtolower((string) @finfo_file($fi, $path));
                @finfo_close($fi);
                if ($got !== '' && $got !== 'application/octet-stream') {
                    return $got;
                }
            }
        }
        $ext = strtolower(pathinfo($filename !== '' ? $filename : $path, PATHINFO_EXTENSION));
        $map = array(
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
            'webp' => 'image/webp', 'bmp' => 'image/bmp', 'heic' => 'image/heic',
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'txt' => 'text/plain', 'md' => 'text/markdown', 'csv' => 'text/csv',
            'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm', '3gp' => 'video/3gpp',
            'ogg' => 'audio/ogg', 'opus' => 'audio/ogg', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4',
            'wav' => 'audio/wav', 'aac' => 'audio/aac',
        );
        if (isset($map[$ext])) {
            return $map[$ext];
        }
        $head = (string) @file_get_contents($path, false, null, 0, 8);
        if (strncmp($head, '%PDF', 4) === 0) {
            return 'application/pdf';
        }
        if (strlen($head) >= 3 && $head[0] === "\xFF" && $head[1] === "\xD8") {
            return 'image/jpeg';
        }
        if (strncmp($head, "\x89PNG", 4) === 0) {
            return 'image/png';
        }
        return 'application/octet-stream';
    }

    public static function kindFromMime(string $mime, string $filename = ''): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (strpos($mime, 'image/') === 0 || in_array($ext, array('jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'heic'), true)) {
            return 'image';
        }
        if (strpos($mime, 'video/') === 0 || in_array($ext, array('mp4', 'mov', '3gp', 'avi', 'mkv', 'webm'), true)) {
            return 'video';
        }
        if (strpos($mime, 'audio/') === 0 || in_array($ext, array('ogg', 'opus', 'mp3', 'm4a', 'wav', 'aac'), true)) {
            return 'audio';
        }
        if ($mime === 'application/pdf' || $ext === 'pdf') {
            return 'pdf';
        }
        if (strpos($mime, 'word') !== false || strpos($mime, 'officedocument.word') !== false
            || in_array($ext, array('doc', 'docx', 'rtf', 'odt'), true)) {
            return 'word';
        }
        if (strpos($mime, 'spreadsheet') !== false || strpos($mime, 'excel') !== false
            || in_array($ext, array('xls', 'xlsx', 'csv'), true)) {
            return 'sheet';
        }
        if (strpos($mime, 'text/') === 0 || in_array($ext, array('txt', 'md', 'log', 'json', 'xml', 'html', 'htm'), true)) {
            return 'text';
        }
        return 'file';
    }

    private static function extractText(string $path, string $kind, string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($kind === 'text' || $ext === 'csv' || $ext === 'txt' || $ext === 'md') {
            $raw = (string) @file_get_contents($path);
            $raw = html_entity_decode(strip_tags(str_replace(array('<br>', '</p>'), "\n", $raw)), ENT_QUOTES, 'UTF-8');
            return trim(preg_replace("/[ \t]+/u", ' ', $raw) ?? $raw);
        }
        if ($kind === 'pdf') {
            if (class_exists('\\Smalot\\PdfParser\\Parser')) {
                try {
                    $parser = new \Smalot\PdfParser\Parser();
                    $pdf = $parser->parseFile($path);
                    $t = trim((string) $pdf->getText());
                    if ($t !== '') {
                        return $t;
                    }
                } catch (Throwable $e) {
                }
            }
            if (function_exists('shell_exec')) {
                $out = trim((string) @shell_exec('pdftotext -enc UTF-8 -layout ' . escapeshellarg($path) . ' - 2>/dev/null'));
                if ($out !== '') {
                    return $out;
                }
            }
            $raw = (string) @file_get_contents($path);
            if ($raw !== '' && preg_match_all('/\((?:\\\\.|[^\\\\)]){3,}\)/', $raw, $mm)) {
                $parts = array();
                foreach ($mm[0] as $p) {
                    $t = str_replace(array('\\n', '\\r', '\\t', '\\(', '\\)'), array("\n", '', ' ', '(', ')'), substr($p, 1, -1));
                    if (trim($t) !== '') {
                        $parts[] = $t;
                    }
                }
                return trim(implode(' ', array_slice($parts, 0, 400)));
            }
            return '';
        }
        if ($kind === 'word') {
            if (class_exists('\\PhpOffice\\PhpWord\\IOFactory')) {
                try {
                    $phpWord = \PhpOffice\PhpWord\IOFactory::load($path);
                    $buf = '';
                    foreach ($phpWord->getSections() as $section) {
                        foreach ($section->getElements() as $el) {
                            if (method_exists($el, 'getText')) {
                                $buf .= (string) $el->getText() . "\n";
                            }
                        }
                    }
                    $buf = trim($buf);
                    if ($buf !== '') {
                        return $buf;
                    }
                } catch (Throwable $e) {
                }
            }
            if (!class_exists('ZipArchive', false)) {
                return '';
            }
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                return '';
            }
            $xml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
            if ($xml === '') {
                return '';
            }
            $xml = str_replace(array('</w:p>', '</w:tr>'), "\n", $xml);
            return trim(html_entity_decode(strip_tags($xml), ENT_QUOTES, 'UTF-8'));
        }
        if ($kind === 'sheet' && class_exists('ZipArchive', false)) {
            $zip = new ZipArchive();
            if ($zip->open($path) === true) {
                $shared = (string) $zip->getFromName('xl/sharedStrings.xml');
                $zip->close();
                if ($shared !== '') {
                    return trim(html_entity_decode(strip_tags(str_replace('</t>', "\n", $shared)), ENT_QUOTES, 'UTF-8'));
                }
            }
        }
        return '';
    }

    private static function transcribe(string $path, string $mime, $cfg): string
    {
        $tr = __DIR__ . '/PfChatTranscribe.php';
        if (is_file($tr)) {
            require_once $tr;
            if (class_exists('PfChatTranscribe', false) && method_exists('PfChatTranscribe', 'transcribeFile')) {
                try {
                    $stt = PfChatTranscribe::transcribeFile($path, 'fr', $cfg);
                    if (!empty($stt['ok'])) {
                        return trim((string) ($stt['text'] ?? ''));
                    }
                } catch (Throwable $e) {
                }
            }
        }
        $cred = self::openaiCreds($cfg);
        if ($cred['api_key'] === '') {
            return '';
        }
        if (!class_exists('CURLFile', false)) {
            return '';
        }
        $base = self::openaiBase($cred['base_url']);
        $cfile = new CURLFile($path, $mime !== '' ? $mime : 'application/octet-stream', basename($path));
        $ch = curl_init($base . '/audio/transcriptions');
        $hdrs = array('Authorization: Bearer ' . $cred['api_key']);
        if ($cred['org_id'] !== '') {
            $hdrs[] = 'OpenAI-Organization: ' . $cred['org_id'];
        }
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_POSTFIELDS => array(
                'model' => $cred['stt_model'] !== '' ? $cred['stt_model'] : 'whisper-1',
                'language' => 'fr',
                'file' => $cfile,
            ),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 90,
        ));
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code < 200 || $code >= 300) {
            return '';
        }
        $j = json_decode($raw, true);
        return is_array($j) ? trim((string) ($j['text'] ?? '')) : '';
    }

    private static function visionImage(string $path, string $mime, $cfg, string $caption): string
    {
        $bin = @file_get_contents($path);
        if (!is_string($bin) || $bin === '') {
            return '';
        }
        $mime = strtolower(trim($mime));
        if (strpos($mime, 'image/') !== 0) {
            $mime = 'image/jpeg';
        }
        if (strlen($bin) > 3500000 && function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring($bin);
            if ($im) {
                $w = imagesx($im);
                $h = imagesy($im);
                $max = 1280;
                if ($w > $max || $h > $max) {
                    $ratio = min($max / max(1, $w), $max / max(1, $h));
                    $nw = max(1, (int) round($w * $ratio));
                    $nh = max(1, (int) round($h * $ratio));
                    $dst = imagecreatetruecolor($nw, $nh);
                    imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    imagedestroy($im);
                    $im = $dst;
                }
                ob_start();
                imagejpeg($im, null, 72);
                $bin = (string) ob_get_clean();
                imagedestroy($im);
                $mime = 'image/jpeg';
            }
        }
        if (strlen($bin) > 4500000) {
            return '';
        }
        $cred = self::openaiCreds($cfg);
        if ($cred['api_key'] === '') {
            return '';
        }
        $hint = trim($caption) !== '' ? ('Légende client : ' . trim($caption) . "\n") : '';
        $payload = json_encode(array(
            'model' => $cred['chat_model'] !== '' ? $cred['chat_model'] : 'gpt-4o-mini',
            'messages' => array(array(
                'role' => 'user',
                'content' => array(
                    array(
                        'type' => 'text',
                        'text' => $hint
                            . "Analyse cette image pour Keyna (Paisible Fly). "
                            . "1) Décris le visuel. 2) OCR : tout le texte lisible. "
                            . "3) Type (photo, capture, schéma, document…). 4) Faits utiles. N’invente rien.",
                    ),
                    array(
                        'type' => 'image_url',
                        'image_url' => array('url' => 'data:' . $mime . ';base64,' . base64_encode($bin)),
                    ),
                ),
            )),
            'max_tokens' => 800,
        ), JSON_UNESCAPED_UNICODE);
        $base = self::openaiBase($cred['base_url']);
        $ch = curl_init($base . '/chat/completions');
        $hdrs = array(
            'Authorization: Bearer ' . $cred['api_key'],
            'Content-Type: application/json',
        );
        if ($cred['org_id'] !== '') {
            $hdrs[] = 'OpenAI-Organization: ' . $cred['org_id'];
        }
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 90,
        ));
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code < 200 || $code >= 300) {
            return '';
        }
        $body = json_decode($raw, true);
        return is_array($body) ? trim((string) ($body['choices'][0]['message']['content'] ?? '')) : '';
    }

    private static function geminiInline(string $path, string $mime, string $caption, $cfg, string $kind): string
    {
        $key = self::geminiKey($cfg);
        if ($key === '') {
            return '';
        }
        $size = (int) filesize($path);
        if ($size < 32 || $size > 15 * 1024 * 1024) {
            return '';
        }
        $bin = @file_get_contents($path);
        if (!is_string($bin) || $bin === '') {
            return '';
        }
        $hint = trim($caption) !== '' ? ('Légende : ' . trim($caption) . "\n") : '';
        $ask = $hint . 'Analyse ce fichier (' . $kind . ') pour Keyna / Paisible Fly. '
            . 'Décris, extraits le texte, résume les points clés. N’invente rien. Réponds en français.';
        $model = 'gemini-1.5-flash';
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($model) . ':generateContent?key=' . rawurlencode($key);
        $payload = json_encode(array(
            'contents' => array(array(
                'parts' => array(
                    array('text' => $ask),
                    array(
                        'inline_data' => array(
                            'mime_type' => $mime,
                            'data' => base64_encode($bin),
                        ),
                    ),
                ),
            )),
        ), JSON_UNESCAPED_UNICODE);
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 90,
        ));
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code < 200 || $code >= 300) {
            return '';
        }
        $j = json_decode($raw, true);
        if (!is_array($j)) {
            return '';
        }
        return trim((string) ($j['candidates'][0]['content']['parts'][0]['text'] ?? ''));
    }

    /** @return list<string> */
    private static function videoStills(string $path): array
    {
        if (!function_exists('shell_exec') || !is_file($path)) {
            return array();
        }
        $ffmpeg = trim((string) @shell_exec('command -v ffmpeg 2>/dev/null'));
        if ($ffmpeg === '') {
            $ffmpeg = 'ffmpeg';
        }
        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'pfmm' . substr(md5($path . microtime(true)), 0, 8);
        if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return array();
        }
        $pattern = $dir . DIRECTORY_SEPARATOR . 'f-%02d.jpg';
        @shell_exec(escapeshellcmd($ffmpeg) . ' -y -i ' . escapeshellarg($path)
            . ' -vf fps=1/6 -vframes 3 -q:v 4 ' . escapeshellarg($pattern) . ' 2>/dev/null');
        $out = array();
        foreach (glob($dir . DIRECTORY_SEPARATOR . 'f-*.jpg') ?: array() as $f) {
            if (is_file($f) && filesize($f) > 80) {
                $out[] = $f;
            }
        }
        return $out;
    }

    private static function pdfFirstPageJpeg(string $path): string
    {
        if (!function_exists('shell_exec') || !is_file($path)) {
            return '';
        }
        $base = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'pfmmpdf' . substr(md5($path . microtime(true)), 0, 8);
        $jpg = $base . '.jpg';
        $pdftoppm = trim((string) @shell_exec('command -v pdftoppm 2>/dev/null'));
        if ($pdftoppm !== '') {
            @shell_exec(escapeshellcmd($pdftoppm) . ' -jpeg -f 1 -l 1 -singlefile -r 110 '
                . escapeshellarg($path) . ' ' . escapeshellarg($base) . ' 2>/dev/null');
            if (is_file($jpg) && filesize($jpg) > 80) {
                return $jpg;
            }
        }
        return '';
    }

    /**
     * @return array{api_key:string,org_id:string,base_url:string,chat_model:string,stt_model:string}
     */
    private static function openaiCreds($cfg): array
    {
        if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
        }
        $out = array(
            'api_key' => '',
            'org_id' => '',
            'base_url' => '',
            'chat_model' => 'gpt-4o-mini',
            'stt_model' => 'whisper-1',
        );
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'openaiStoreCredentials')) {
            $s = PfAgentAi::openaiStoreCredentials($cfg);
            foreach ($out as $k => $_) {
                if (isset($s[$k]) && trim((string) $s[$k]) !== '') {
                    $out[$k] = trim((string) $s[$k]);
                }
            }
        }
        if (!class_exists('PfOpenAi', false) && is_file(__DIR__ . '/PfOpenAi.php')) {
            require_once __DIR__ . '/PfOpenAi.php';
        }
        if (class_exists('PfOpenAi', false) && method_exists('PfOpenAi', 'runtimeCredentials')) {
            $c = PfOpenAi::runtimeCredentials($cfg);
            if (is_array($c)) {
                foreach ($out as $k => $_) {
                    if (trim((string) ($c[$k] ?? '')) !== '') {
                        $out[$k] = trim((string) $c[$k]);
                    }
                }
            }
        }
        return $out;
    }

    private static function openaiBase(string $base): string
    {
        $base = trim($base);
        if ($base === '') {
            $base = 'https://api.openai.com/v1';
        }
        if (!preg_match('#^https?://#i', $base)) {
            $base = 'https://' . ltrim($base, '/');
        }
        $base = rtrim($base, '/');
        if (substr($base, -3) !== '/v1' && strpos($base, '/openai/v1') === false) {
            $base .= '/v1';
        }
        return $base;
    }

    private static function geminiKey($cfg): string
    {
        $env = trim((string) getenv('GEMINI_API_KEY'));
        if ($env !== '') {
            return $env;
        }
        $root = dirname(__DIR__);
        if (is_array($cfg) && !empty($cfg['paths']['root'])) {
            $root = (string) $cfg['paths']['root'];
        }
        foreach (array($root . '/generated/openai.json', $root . '/config/openai.json') as $p) {
            if (!is_file($p)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($p), true);
            if (!is_array($raw)) {
                continue;
            }
            foreach (array('gemini_api_key', 'google_api_key', 'gemini_key') as $k) {
                $v = trim((string) ($raw[$k] ?? ''));
                if ($v !== '') {
                    return $v;
                }
            }
        }
        return '';
    }

    private static function toJpegFile(string $path): string
    {
        if (!is_file($path)) {
            return '';
        }
        $bin = @file_get_contents($path);
        if (!is_string($bin) || $bin === '' || !function_exists('imagecreatefromstring')) {
            return $path;
        }
        $im = @imagecreatefromstring($bin);
        if (!$im) {
            return $path;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $max = 1280;
        if ($w > $max || $h > $max) {
            $ratio = min($max / max(1, $w), $max / max(1, $h));
            $nw = max(1, (int) round($w * $ratio));
            $nh = max(1, (int) round($h * $ratio));
            $dst = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($im);
            $im = $dst;
        }
        $out = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'pfmmjpg' . substr(md5($path . microtime(true)), 0, 8) . '.jpg';
        $ok = @imagejpeg($im, $out, 78);
        imagedestroy($im);
        return ($ok && is_file($out)) ? $out : $path;
    }

    private static function extractAudioTrack(string $path): string
    {
        if (!function_exists('shell_exec') || !is_file($path)) {
            return '';
        }
        $ffmpeg = trim((string) @shell_exec('command -v ffmpeg 2>/dev/null'));
        if ($ffmpeg === '') {
            $ffmpeg = 'ffmpeg';
        }
        $out = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'pfmma' . substr(md5($path . microtime(true)), 0, 8) . '.mp3';
        @shell_exec(escapeshellcmd($ffmpeg) . ' -y -i ' . escapeshellarg($path)
            . ' -vn -ac 1 -ar 16000 -b:a 64k ' . escapeshellarg($out) . ' 2>/dev/null');
        return (is_file($out) && filesize($out) > 80) ? $out : '';
    }

    private static function log(string $line): void
    {
        $f = dirname(__DIR__) . '/generated/keyna-media.log';
        $dir = dirname($f);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($f, date('c') . ' ' . $line . "\n", FILE_APPEND);
    }

    private static function clip(string $s, int $max): string
    {
        $s = trim($s);
        if ($s === '') {
            return '';
        }
        if (function_exists('mb_strlen') && mb_strlen($s, 'UTF-8') > $max) {
            return mb_substr($s, 0, $max, 'UTF-8') . "\n…";
        }
        if (strlen($s) > $max) {
            return substr($s, 0, $max) . "\n…";
        }
        return $s;
    }
}
