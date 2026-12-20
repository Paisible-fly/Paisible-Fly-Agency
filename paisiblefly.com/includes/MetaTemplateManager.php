<?php
/**
 * Gestion des modèles WhatsApp Business (Cloud API / Graph).
 * Réutilise le jeton et le WABA ID déjà stockés (whatsapp-meta.json / PfWhatsAppMeta).
 */
class MetaTemplateManager
{
    /** Durée du cache local (secondes) avant un nouvel appel Graph. */
    public const CACHE_TTL = 180;

    /**
     * Identifiants Graph : store Meta existant, puis config.php, puis variables d’environnement.
     *
     * @return array{token:string,waba_id:string,graph_ver:string,ok:bool,error:string}
     */
    public static function creds(): array
    {
        $token = '';
        $waba = '';
        $ver = '';
        $appId = '';

        $storeFile = dirname(__DIR__) . '/includes/PfWhatsAppMeta.php';
        if (is_file($storeFile)) {
            require_once $storeFile;
            if (class_exists('PfWhatsAppMeta', false)) {
                if (defined('PfWhatsAppMeta::GRAPH_VER')) {
                    $ver = (string) PfWhatsAppMeta::GRAPH_VER;
                }
                try {
                    $s = PfWhatsAppMeta::loadStore();
                    $token = trim((string) ($s['access_token'] ?? ''));
                    $waba = trim((string) ($s['waba_id'] ?? ''));
                    $appId = trim((string) ($s['app_id'] ?? ''));
                } catch (Throwable $e) {
                    /* lecture JSON ci-dessous */
                }
            }
        }

        foreach (array(
            dirname(__DIR__) . '/generated/whatsapp-meta.json',
            dirname(__DIR__) . '/config/whatsapp-meta.json',
        ) as $path) {
            if ($token !== '' && $waba !== '') {
                break;
            }
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (!is_array($raw)) {
                continue;
            }
            if ($token === '') {
                $token = trim((string) ($raw['access_token'] ?? ''));
            }
            if ($waba === '') {
                $waba = trim((string) ($raw['waba_id'] ?? ''));
            }
            if ($appId === '') {
                $appId = trim((string) ($raw['app_id'] ?? ''));
            }
        }

        $cfgFile = dirname(__DIR__) . '/config/config.php';
        if (is_file($cfgFile) && ($token === '' || $waba === '' || $ver === '')) {
            try {
                $cfg = include $cfgFile;
                if (is_array($cfg)) {
                    $m = isset($cfg['meta']) && is_array($cfg['meta']) ? $cfg['meta'] : array();
                    $w = isset($cfg['whatsapp']) && is_array($cfg['whatsapp']) ? $cfg['whatsapp'] : array();
                    if ($token === '') {
                        $token = trim((string) ($m['access_token'] ?? $w['access_token'] ?? ''));
                    }
                    if ($waba === '') {
                        $waba = trim((string) ($m['waba_id'] ?? $w['waba_id'] ?? ''));
                    }
                    if ($ver === '') {
                        $ver = trim((string) ($m['graph_ver'] ?? $w['graph_ver'] ?? ''));
                    }
                }
            } catch (Throwable $e) {
            }
        }

        if ($token === '') {
            $token = trim((string) (getenv('META_ACCESS_TOKEN') ?: getenv('WHATSAPP_ACCESS_TOKEN') ?: ''));
        }
        if ($waba === '') {
            $waba = trim((string) (getenv('META_WABA_ID') ?: getenv('WHATSAPP_WABA_ID') ?: ''));
        }
        if ($ver === '') {
            $ver = trim((string) (getenv('META_GRAPH_VER') ?: getenv('GRAPH_API_VERSION') ?: 'v21.0'));
        }
        if ($ver !== '' && $ver[0] !== 'v') {
            $ver = 'v' . $ver;
        }

        $err = '';
        if ($token === '' || $waba === '') {
            $err = 'WhatsApp Meta n’est pas lié (jeton ou WABA ID manquant). Ouvrez Intégrations → WhatsApp.';
        }

        return array(
            'token' => $token,
            'waba_id' => $waba,
            'app_id' => $appId,
            'graph_ver' => $ver !== '' ? $ver : 'v21.0',
            'ok' => $err === '',
            'error' => $err,
        );
    }

    /**
     * GET /{WABA_ID}/message_templates — liste complète (pagination Graph).
     *
     * @return array{ok:bool,templates:array,cached:bool,error:string,waba_id:string,graph_ver:string}
     */
    public static function fetchTemplates(bool $force = false): array
    {
        $c = self::creds();
        if (!$c['ok']) {
            $cached = self::cacheRead();
            return array(
                'ok' => false,
                'templates' => $cached['templates'],
                'cached' => $cached['templates'] !== array(),
                'error' => $c['error'],
                'waba_id' => $c['waba_id'],
                'graph_ver' => $c['graph_ver'],
            );
        }

        if (!$force) {
            $cached = self::cacheRead();
            if ($cached['fresh'] && $cached['templates'] !== array()) {
                return array(
                    'ok' => true,
                    'templates' => $cached['templates'],
                    'cached' => true,
                    'error' => '',
                    'waba_id' => $c['waba_id'],
                    'graph_ver' => $c['graph_ver'],
                );
            }
        }

        try {
            $all = array();
            $after = '';
            $pages = 0;
            do {
                $pages++;
                $q = array(
                    'limit' => 100,
                    'fields' => 'name,status,language,category,components,rejected_reason',
                );
                if ($after !== '') {
                    $q['after'] = $after;
                }
                $json = self::graph('GET', '/' . rawurlencode($c['waba_id']) . '/message_templates', $q, null, $c);
                $chunk = isset($json['data']) && is_array($json['data']) ? $json['data'] : array();
                foreach ($chunk as $row) {
                    if (is_array($row)) {
                        $all[] = self::normalizeRow($row);
                    }
                }
                $after = (string) ($json['paging']['cursors']['after'] ?? '');
                $hasNext = !empty($json['paging']['next']);
            } while ($hasNext && $after !== '' && $pages < 8);

            self::cacheWrite($all);
            return array(
                'ok' => true,
                'templates' => $all,
                'cached' => false,
                'error' => '',
                'waba_id' => $c['waba_id'],
                'graph_ver' => $c['graph_ver'],
            );
        } catch (Throwable $e) {
            $cached = self::cacheRead();
            return array(
                'ok' => false,
                'templates' => $cached['templates'],
                'cached' => $cached['templates'] !== array(),
                'error' => $e->getMessage(),
                'waba_id' => $c['waba_id'],
                'graph_ver' => $c['graph_ver'],
            );
        }
    }

    /**
     * POST /{WABA_ID}/message_templates — soumission à la validation Meta.
     *
     * @param array{name?:string,category?:string,language?:string,body?:string,footer?:string,header?:string,header_type?:string,header_url?:string,header_filename?:string,buttons?:array} $data
     * @return array{ok:bool,id:string,error:string,response:array}
     */
    public static function createTemplate(array $data): array
    {
        $c = self::creds();
        if (!$c['ok']) {
            return array('ok' => false, 'id' => '', 'error' => $c['error'], 'response' => array());
        }

        $name = self::snakeName((string) ($data['name'] ?? ''));
        $category = strtoupper(trim((string) ($data['category'] ?? 'UTILITY')));
        $language = strtolower(trim((string) ($data['language'] ?? 'fr')));
        $body = self::sanitizeBodyForMeta((string) ($data['body'] ?? ''));
        $footer = trim((string) ($data['footer'] ?? ''));
        $header = trim((string) ($data['header'] ?? ($data['header_text'] ?? '')));
        $headerType = strtoupper(trim((string) ($data['header_type'] ?? 'NONE')));
        $headerUrl = trim((string) ($data['header_url'] ?? ''));
        $headerFile = trim((string) ($data['header_filename'] ?? ''));
        $buttonsIn = isset($data['buttons']) && is_array($data['buttons']) ? $data['buttons'] : array();

        if ($name === '' || !preg_match('/^[a-z0-9_]{3,512}$/', $name)) {
            return array('ok' => false, 'id' => '', 'error' => 'Nom invalide. Utilisez des minuscules, chiffres et underscores (ex. convocation_candidat).', 'response' => array());
        }
        if (!in_array($category, array('UTILITY', 'MARKETING', 'AUTHENTICATION'), true)) {
            return array('ok' => false, 'id' => '', 'error' => 'Catégorie invalide (UTILITY, MARKETING ou AUTHENTICATION).', 'response' => array());
        }
        if ($language === '') {
            $language = 'fr';
        }
        if ($body === '') {
            return array('ok' => false, 'id' => '', 'error' => 'Le corps du modèle est obligatoire.', 'response' => array());
        }
        if (strlen($body) > 1024) {
            return array('ok' => false, 'id' => '', 'error' => 'Le corps dépasse 1024 caractères.', 'response' => array());
        }

        self::replaceExistingByName($name, $language);

        $components = array();
        if ($headerType === 'DOCUMENT' || $headerType === 'IMAGE') {
            if ($headerUrl === '' || !preg_match('#^https://#i', $headerUrl)) {
                return array('ok' => false, 'id' => '', 'error' => 'L’en-tête média exige une URL https publique (PDF ou image).', 'response' => array());
            }
            $handle = self::uploadHeaderHandle($headerUrl, $headerType, $c);
            $components[] = array(
                'type' => 'HEADER',
                'format' => $headerType,
                'example' => array(
                    'header_handle' => array($handle !== '' ? $handle : $headerUrl),
                ),
            );
        } elseif ($header !== '') {
            $components[] = array(
                'type' => 'HEADER',
                'format' => 'TEXT',
                'text' => $header,
            );
        }

        $bodyComp = array(
            'type' => 'BODY',
            'text' => $body,
        );
        $examples = self::bodyExamples($body);
        if ($examples !== null) {
            $bodyComp['example'] = array('body_text' => array($examples));
        }
        $components[] = $bodyComp;

        if ($footer !== '') {
            $components[] = array(
                'type' => 'FOOTER',
                'text' => $footer,
            );
        }

        $btnsMeta = array();
        $btnsSave = array();
        foreach (array_slice($buttonsIn, 0, 3) as $b) {
            if (!is_array($b)) {
                continue;
            }
            $bt = strtoupper(trim((string) ($b['type'] ?? '')));
            $label = trim((string) ($b['text'] ?? ''));
            if ($label === '') {
                continue;
            }
            $label = function_exists('mb_substr') ? mb_substr($label, 0, 25, 'UTF-8') : substr($label, 0, 25);
            if ($bt === 'URL') {
                $u = trim((string) ($b['url'] ?? ''));
                if ($u === '' || !preg_match('#^https://#i', $u)) {
                    continue;
                }
                $oneBtn = array('type' => 'URL', 'text' => $label, 'url' => $u);
                if (strpos($u, '{{') !== false) {
                    $sample = trim((string) ($b['example'] ?? 'N-242-434'));
                    $sample = preg_replace('/\s+/', '', $sample) ?: 'N-242-434';
                    $oneBtn['example'] = array($sample);
                }
                $btnsMeta[] = $oneBtn;
                $btnsSave[] = array(
                    'type' => 'url',
                    'text' => $label,
                    'url' => $u,
                    'dynamic' => strpos($u, '{{') !== false,
                );
            } elseif ($bt === 'QUICK_REPLY' || $bt === 'REPLY') {
                $btnsMeta[] = array('type' => 'QUICK_REPLY', 'text' => $label);
                $btnsSave[] = array('type' => 'quick_reply', 'text' => $label);
            }
        }
        if ($btnsMeta) {
            $components[] = array(
                'type' => 'BUTTONS',
                'buttons' => $btnsMeta,
            );
        }

        $payload = array(
            'name' => $name,
            'language' => $language,
            'category' => $category,
            'allow_category_change' => true,
            'components' => $components,
        );

        try {
            try {
                $json = self::graph(
                    'POST',
                    '/' . rawurlencode($c['waba_id']) . '/message_templates',
                    array(),
                    $payload,
                    $c
                );
            } catch (Throwable $e) {
                if (!self::isNameTakenError($e->getMessage())) {
                    return array('ok' => false, 'id' => '', 'error' => $e->getMessage(), 'response' => array());
                }
                self::deleteTemplate($name, '');
                usleep(1200000);
                $json = self::graph(
                    'POST',
                    '/' . rawurlencode($c['waba_id']) . '/message_templates',
                    array(),
                    $payload,
                    $c
                );
            }
            $id = (string) ($json['id'] ?? '');
            if ($id === '' && empty($json['success'])) {
                $msg = (string) ($json['error']['message'] ?? 'Meta n’a pas confirmé la création.');
                return array('ok' => false, 'id' => '', 'error' => $msg, 'response' => $json);
            }
            /* Invalider le cache : le nouveau modèle est PENDING chez Meta. */
            self::cacheTouchStale();
            $hdrSave = array('type' => 'none', 'link' => '', 'filename' => '');
            if ($headerType === 'DOCUMENT' || $headerType === 'IMAGE') {
                $hdrSave = array(
                    'type' => strtolower($headerType),
                    'link' => $headerUrl,
                    'filename' => $headerFile !== '' ? $headerFile : ($headerType === 'IMAGE' ? 'Image.jpg' : 'Document.pdf'),
                );
            }
            self::saveSendLayout($name, array(
                'header' => $hdrSave,
                'buttons' => $btnsSave,
            ));
            return array('ok' => true, 'id' => $id, 'error' => '', 'response' => $json);
        } catch (Throwable $e) {
            return array('ok' => false, 'id' => '', 'error' => $e->getMessage(), 'response' => array());
        }
    }

    /**
     * DELETE /{WABA_ID}/message_templates?name=
     *
     * @return array{ok:bool,error:string}
     */
    public static function deleteTemplate(string $name, string $language = ''): array
    {
        $c = self::creds();
        if (!$c['ok']) {
            return array('ok' => false, 'error' => $c['error']);
        }
        $name = self::snakeName($name);
        if ($name === '') {
            return array('ok' => false, 'error' => 'Nom de modèle manquant.');
        }
        $q = array('name' => $name);
        $lang = trim($language);
        if ($lang !== '') {
            $q['language'] = $lang;
        }
        try {
            self::graph(
                'DELETE',
                '/' . rawurlencode($c['waba_id']) . '/message_templates',
                $q,
                null,
                $c
            );
            self::cacheDeleteRow($name, $lang);
            return array('ok' => true, 'error' => '');
        } catch (Throwable $e) {
            return array('ok' => false, 'error' => $e->getMessage());
        }
    }

    /** Supprime chez Meta tout modèle du même nom (toutes langues) avant une recréation. */
    private static function replaceExistingByName(string $name, string $language = ''): void
    {
        $name = self::snakeName($name);
        if ($name === '') {
            return;
        }
        $pack = self::fetchTemplates(true);
        $hit = false;
        foreach ($pack['templates'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (self::snakeName((string) ($row['name'] ?? '')) === $name) {
                $hit = true;
                break;
            }
        }
        if (!$hit) {
            return;
        }
        self::deleteTemplate($name, '');
        if ($language !== '') {
            self::deleteTemplate($name, $language);
        }
        usleep(900000);
    }

    private static function isNameTakenError(string $msg): bool
    {
        $m = strtolower($msg);
        return strpos($m, 'already exists') !== false
            || strpos($m, 'already been taken') !== false
            || strpos($m, 'name already') !== false
            || strpos($m, 'duplicate') !== false
            || strpos($m, 'existe déjà') !== false
            || strpos($m, '(#2388024)') !== false
            || strpos($m, '2388023') !== false;
    }

    /** Layout d’envoi (header média + boutons) par nom de modèle. */
    public static function sendLayout(string $name): array
    {
        $name = self::snakeName($name);
        $all = self::sendLayoutAll();
        $row = isset($all[$name]) && is_array($all[$name]) ? $all[$name] : array();
        return array(
            'header' => isset($row['header']) && is_array($row['header']) ? $row['header'] : array(),
            'buttons' => isset($row['buttons']) && is_array($row['buttons']) ? $row['buttons'] : array(),
        );
    }

    /** @param array{header?:array,buttons?:array} $layout */
    public static function saveSendLayout(string $name, array $layout): void
    {
        $name = self::snakeName($name);
        if ($name === '') {
            return;
        }
        $all = self::sendLayoutAll();
        $all[$name] = $layout;
        $path = self::sendLayoutPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            $path,
            json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /** @return array<string,array> */
    private static function sendLayoutAll(): array
    {
        $path = self::sendLayoutPath();
        if (!is_file($path)) {
            return array();
        }
        $j = json_decode((string) @file_get_contents($path), true);
        return is_array($j) ? $j : array();
    }

    private static function sendLayoutPath(): string
    {
        return dirname(__DIR__) . '/generated/wa-tpl-send.json';
    }

    /**
     * Handle Resumable Upload pour l’exemple d’en-tête Meta.
     */
    private static function uploadHeaderHandle(string $fileUrl, string $format, array $creds): string
    {
        $bin = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($fileUrl);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 30,
            ));
            $raw = curl_exec($ch);
            curl_close($ch);
            $bin = is_string($raw) ? $raw : '';
        }
        if ($bin === '' || strlen($bin) < 40) {
            return $fileUrl;
        }
        $appId = trim((string) ($creds['app_id'] ?? ''));
        if ($appId === '') {
            return $fileUrl;
        }
        $isImg = strtoupper($format) === 'IMAGE';
        $mime = $isImg ? 'image/jpeg' : 'application/pdf';
        $low = strtolower($fileUrl);
        if (strpos($low, '.png') !== false) {
            $mime = 'image/png';
        } elseif (strpos($low, '.webp') !== false) {
            $mime = 'image/webp';
        }
        $fname = $isImg ? 'header.jpg' : 'header.pdf';
        try {
            $start = self::graph('POST', '/' . rawurlencode($appId) . '/uploads', array(
                'file_name' => $fname,
                'file_length' => (string) strlen($bin),
                'file_type' => $mime,
            ), null, $creds);
            $sid = (string) ($start['id'] ?? '');
            if ($sid === '') {
                return $fileUrl;
            }
            $up = 'https://graph.facebook.com/' . $creds['graph_ver'] . '/' . $sid;
            $ch2 = curl_init($up);
            curl_setopt_array($ch2, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => array(
                    'Authorization: OAuth ' . $creds['token'],
                    'file_offset: 0',
                    'Content-Type: application/octet-stream',
                ),
                CURLOPT_POSTFIELDS => $bin,
                CURLOPT_TIMEOUT => 45,
            ));
            $raw2 = curl_exec($ch2);
            curl_close($ch2);
            $j2 = json_decode((string) $raw2, true);
            $h = is_array($j2) ? trim((string) ($j2['h'] ?? '')) : '';
            return $h !== '' ? $h : $fileUrl;
        } catch (Throwable $e) {
            return $fileUrl;
        }
    }

    /**
     * Meta 2388299 : une variable ne peut pas commencer ni terminer le corps.
     * Un point ne suffit pas : il faut un mot après {{3}} (ex. « Merci. »).
     */
    public static function sanitizeBodyForMeta(string $body): string
    {
        $body = str_replace("\r\n", "\n", $body);
        $body = trim($body);
        if ($body === '') {
            return '';
        }
        if (preg_match('/^\{\{\d+\}\}/', $body)) {
            $body = 'Bonjour ' . $body;
        }
        if (preg_match('/\{\{\d+\}\}[\s.]*$/', $body) && !preg_match('/Merci\.?\s*$/u', $body)) {
            $body = rtrim($body, " \t.") . ' Merci.';
        }
        return $body;
    }

    /** Texte convocation ({{3}} n’est plus en dernière position). */
    public static function convocationBody(): string
    {
        return "Bonjour {{1}}, votre candidature numéro {{2}} a été retenue veuillez passer au bureau pour déposer vos documents physiques.\n\nAvant de passer veuillez prendre rendez-vous ici : {{3}} Merci.";
    }

    /** Minuscules + underscores (ex. Convocation Candidat → convocation_candidat). */
    public static function snakeName(string $name): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/[^a-z0-9]+/', '_', $name) ?? $name;
        $name = trim($name, '_');
        return substr($name, 0, 512);
    }

    /** Texte BODY d’un modèle Graph. */
    public static function bodyText(array $row): string
    {
        $comps = isset($row['components']) && is_array($row['components']) ? $row['components'] : array();
        foreach ($comps as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            if (strtoupper((string) ($comp['type'] ?? '')) === 'BODY') {
                return trim((string) ($comp['text'] ?? ''));
            }
        }
        return trim((string) ($row['body'] ?? ''));
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed>|null $body
     * @param array{token:string,graph_ver:string} $creds
     * @return array<string,mixed>
     */
    private static function graph(string $method, string $path, array $query, $body, array $creds): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL PHP est requis pour l’API Meta.');
        }
        $query['access_token'] = $creds['token'];
        $url = 'https://graph.facebook.com/' . $creds['graph_ver'] . $path;
        if ($query) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($query);
        }

        $ch = curl_init($url);
        $headers = array('Accept: application/json');
        $opts = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
        );
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_HTTPHEADER] = $headers;
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($payload === false) {
                throw new RuntimeException('Impossible d’encoder le modèle JSON.');
            }
            $opts[CURLOPT_POSTFIELDS] = $payload;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $errno = (int) curl_errno($ch);
        $cerr = (string) curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $errno) {
            throw new RuntimeException('Erreur réseau Meta (cURL ' . $errno . ') ' . $cerr);
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            $json = array();
        }
        if ($code >= 400) {
            throw new RuntimeException(self::metaErrorMessage($json, $code));
        }
        return $json;
    }

    /**
     * @param array<string,mixed> $json
     */
    private static function metaErrorMessage(array $json, int $http): string
    {
        $err = isset($json['error']) && is_array($json['error']) ? $json['error'] : array();
        $msg = trim((string) ($err['message'] ?? ''));
        if ($msg === '') {
            $msg = 'Erreur Meta HTTP ' . $http;
        }
        $user = trim((string) ($err['error_user_msg'] ?? ($err['error_user_title'] ?? '')));
        $det = '';
        if (isset($err['error_data']) && is_array($err['error_data'])) {
            $det = trim((string) ($err['error_data']['details'] ?? ($err['error_data']['blame_field_specs'][0] ?? '')));
            if (is_array($det)) {
                $det = '';
            }
        }
        $sub = trim((string) ($err['error_subcode'] ?? ''));
        if ($user !== '' && stripos($msg, $user) === false) {
            $msg .= ' — ' . $user;
        }
        if ($det !== '' && stripos($msg, $det) === false) {
            $msg .= ' ' . $det;
        }
        if ($sub !== '') {
            $msg .= ' [' . $sub . ']';
        }
        return $msg;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function normalizeRow(array $row): array
    {
        $lang = $row['language'] ?? 'fr';
        if (is_array($lang)) {
            $lang = (string) ($lang['code'] ?? 'fr');
        }
        return array(
            'name' => (string) ($row['name'] ?? ''),
            'status' => strtoupper((string) ($row['status'] ?? '')),
            'language' => (string) $lang,
            'category' => strtoupper((string) ($row['category'] ?? '')),
            'components' => isset($row['components']) && is_array($row['components']) ? $row['components'] : array(),
            'rejected_reason' => (string) ($row['rejected_reason'] ?? ''),
            'body' => self::bodyText($row),
        );
    }

    /**
     * Exemples obligatoires dès qu’il y a des {{n}}.
     *
     * @return list<string>|null
     */
    private static function bodyExamples(string $body): ?array
    {
        if (!preg_match_all('/\{\{(\d+)\}\}/', $body, $m) || empty($m[1])) {
            return null;
        }
        $max = 0;
        foreach ($m[1] as $n) {
            $i = (int) $n;
            if ($i > $max) {
                $max = $i;
            }
        }
        if ($max < 1) {
            return null;
        }
        $out = array();
        for ($i = 1; $i <= $max; $i++) {
            $out[] = 'exemple' . $i;
        }
        return $out;
    }

    /**
     * @return array{templates:array,fresh:bool}
     */
    private static function cacheRead(): array
    {
        $empty = array('templates' => array(), 'fresh' => false);
        try {
            $pdo = self::pdo();
            $st = $pdo->query('SELECT payload, updated_at FROM pf_wa_tpl_cache WHERE id = 1 LIMIT 1');
            $row = $st ? $st->fetch() : false;
            if (!$row) {
                return $empty;
            }
            $list = json_decode((string) ($row['payload'] ?? ''), true);
            if (!is_array($list)) {
                return $empty;
            }
            $age = time() - strtotime((string) ($row['updated_at'] ?? ''));
            return array(
                'templates' => $list,
                'fresh' => $age >= 0 && $age < self::CACHE_TTL,
            );
        } catch (Throwable $e) {
            return $empty;
        }
    }

    /** @param list<array<string,mixed>> $templates */
    private static function cacheWrite(array $templates): void
    {
        try {
            $pdo = self::pdo();
            $now = date('c');
            $json = json_encode($templates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $pdo->prepare(
                'INSERT INTO pf_wa_tpl_cache (id, payload, updated_at) VALUES (1, ?, ?)
                 ON CONFLICT(id) DO UPDATE SET payload = excluded.payload, updated_at = excluded.updated_at'
            )->execute(array($json, $now));
        } catch (Throwable $e) {
        }
    }

    private static function cacheTouchStale(): void
    {
        try {
            self::pdo()->exec("UPDATE pf_wa_tpl_cache SET updated_at = '2000-01-01T00:00:00+00:00' WHERE id = 1");
        } catch (Throwable $e) {
        }
    }

    private static function cacheDeleteRow(string $name, string $language): void
    {
        $cached = self::cacheRead();
        if ($cached['templates'] === array()) {
            return;
        }
        $keep = array();
        foreach ($cached['templates'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $n = (string) ($row['name'] ?? '');
            $l = (string) ($row['language'] ?? '');
            if ($n === $name && ($language === '' || $l === $language)) {
                continue;
            }
            $keep[] = $row;
        }
        self::cacheWrite($keep);
    }

    private static function pdo(): PDO
    {
        static $pdo = null;
        if ($pdo instanceof PDO) {
            return $pdo;
        }
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $path = $dir . '/whatsapp-templates.sqlite';
        $pdo = new PDO('sqlite:' . $path, null, null, array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ));
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS pf_wa_tpl_cache (
                id INTEGER PRIMARY KEY,
                payload TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        return $pdo;
    }
}
