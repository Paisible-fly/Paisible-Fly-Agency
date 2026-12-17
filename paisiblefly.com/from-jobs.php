<?php declare(strict_types=1);
/**
 * Formulaire de recrutement — Agent de Terrain
 * Paisible Fly - Agency  ·  from-jobs.php
 */

while (ob_get_level() > 0) {
    @ob_end_clean();
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

header('Cache-Control: no-store');

register_shutdown_function(static function (): void {
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    }
    $lib = __DIR__ . '/includes/PfJobsFollowup.php';
    if (!is_file($lib)) {
        return;
    }
    require_once $lib;
    if (!class_exists('PfJobsFollowup', false)) {
        return;
    }
    $cfg = null;
    if (is_file(__DIR__ . '/config/config.php')) {
        try {
            $loaded = require __DIR__ . '/config/config.php';
            $cfg = is_array($loaded) ? $loaded : null;
        } catch (Throwable $e) {
            $cfg = null;
        }
    }
    PfJobsFollowup::tick($cfg);
});

$root = __DIR__;
date_default_timezone_set('Africa/Kinshasa');

function pf_jobs_dir(): string
{
    $dir = __DIR__ . '/generated/jobs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    foreach (['files', 'pdf'] as $sub) {
        if (!is_dir($dir . '/' . $sub)) {
            @mkdir($dir . '/' . $sub, 0755, true);
        }
    }
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Deny from all\n");
    }
    return $dir;
}

function pf_jobs_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function pf_jobs_phone_ok(string $raw): bool
{
    $d = preg_replace('/\D+/', '', $raw) ?? '';
    $n = strlen($d);
    return $n >= 10 && $n <= 15;
}

function pf_jobs_email_ok(string $raw): bool
{
    if (!filter_var($raw, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    return (bool) preg_match('/^[^@\s]+@[^@\s]+\.[A-Za-z]{2,}$/', $raw);
}

function pf_jobs_norm_name(string $s): string
{
    $s = trim($s);
    if (function_exists('mb_strtolower')) {
        $s = mb_strtolower($s, 'UTF-8');
    } else {
        $s = strtolower($s);
    }
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    if (is_string($ascii) && $ascii !== '') {
        $s = $ascii;
    }
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? $s;
    return trim(preg_replace('/\s+/', ' ', $s) ?? $s);
}

function pf_jobs_norm_phone(string $s): string
{
    $d = preg_replace('/\D+/', '', $s) ?? '';
    if (strlen($d) >= 9) {
        return substr($d, -9);
    }
    return $d;
}

/** @return array<string, list<string>> */
function pf_jobs_communes_map(): array
{
    return [
        'Lukunga' => ['Barumbu', 'La Gombe', 'Kinshasa', 'Kintambo', 'Lingwala', 'Mont-Ngafula', 'Ngaliema'],
        'Funa' => ['Bumbu', 'Kasa-Vubu', 'Kalamu', 'Makala', 'Ngiri-Ngiri', 'Selembao', 'Bandalungwa'],
        'Mont-Amba' => ['Lemba', 'Matete', 'Ngaba', 'Kisenso'],
        'Tshangu' => ['Kimbanseke', 'Masina', 'Ndjili', 'Nsele', 'Maluku'],
    ];
}

/** @param list<string> $zones @return list<string> */
function pf_jobs_communes_for(array $zones): array
{
    $map = pf_jobs_communes_map();
    $out = [];
    foreach ($zones as $z) {
        foreach ($map[$z] ?? [] as $c) {
            $out[$c] = $c;
        }
    }
    return array_values($out);
}

function pf_jobs_norm_zones($zones): string
{
    if (is_string($zones)) {
        $zones = preg_split('/\s*,\s*/', $zones) ?: [];
    }
    if (!is_array($zones)) {
        return '';
    }
    $zones = array_values(array_filter(array_map('strval', $zones)));
    sort($zones, SORT_STRING);
    return implode('|', $zones);
}

function pf_jobs_file_hash(string $path): string
{
    if ($path === '' || !is_file($path) || !is_readable($path)) {
        return '';
    }
    $h = @hash_file('sha256', $path);
    return is_string($h) ? $h : '';
}

function pf_jobs_extract_text(string $path): string
{
    if ($path === '' || !is_file($path) || !is_readable($path)) {
        return '';
    }
    $raw = (string) @file_get_contents($path, false, null, 0, 2_000_000);
    if ($raw === '') {
        return '';
    }
    $out = '';
    if (strncmp($raw, '%PDF', 4) === 0) {
        if (preg_match_all('/\((?:\\\\.|[^\\\\)]){2,}\)/s', $raw, $m)) {
            foreach ($m[0] as $chunk) {
                $t = substr($chunk, 1, -1);
                $t = str_replace(['\\n', '\\r', '\\t', '\\(', '\\)'], [' ', ' ', ' ', '(', ')'], $t);
                $out .= ' ' . $t;
            }
        }
        if (preg_match_all('/BT(.*?)ET/s', $raw, $m2)) {
            $out .= ' ' . implode(' ', $m2[1]);
        }
    } else {
        $out = preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', ' ', $raw) ?? '';
    }
    return pf_jobs_norm_name($out);
}

function pf_jobs_id_keys(string $text): string
{
    if ($text === '') {
        return '';
    }
    if (!preg_match_all('/\d{6,}/', $text, $m)) {
        return '';
    }
    $nums = array_values(array_unique($m[0]));
    sort($nums, SORT_STRING);
    return implode('|', $nums);
}

/** @return array{name:string,phone:string,wa:string,age:int,zones:string,cv_hash:string,cv_text:string,id_hash:string,id_keys:string} */
function pf_jobs_dup_fp(string $nom, string $tel, string $wa, int $age, array $zones, string $cvPath, string $piecePath): array
{
    $cvText = pf_jobs_extract_text($cvPath);
    $idText = pf_jobs_extract_text($piecePath);
    return [
        'name' => pf_jobs_norm_name($nom),
        'phone' => pf_jobs_norm_phone($tel),
        'wa' => pf_jobs_norm_phone($wa),
        'age' => $age,
        'zones' => pf_jobs_norm_zones($zones),
        'cv_hash' => pf_jobs_file_hash($cvPath),
        'cv_text' => substr($cvText, 0, 1800),
        'id_hash' => pf_jobs_file_hash($piecePath),
        'id_keys' => pf_jobs_id_keys($idText),
    ];
}

function pf_jobs_fp_from_record(array $rec): ?array
{
    if (isset($rec['dup']) && is_array($rec['dup'])) {
        $d = $rec['dup'];
        return [
            'name' => (string) ($d['name'] ?? ''),
            'phone' => (string) ($d['phone'] ?? ''),
            'wa' => (string) ($d['wa'] ?? ''),
            'age' => (int) ($d['age'] ?? 0),
            'zones' => (string) ($d['zones'] ?? ''),
            'cv_hash' => (string) ($d['cv_hash'] ?? ''),
            'cv_text' => (string) ($d['cv_text'] ?? ''),
            'id_hash' => (string) ($d['id_hash'] ?? ''),
            'id_keys' => (string) ($d['id_keys'] ?? ''),
        ];
    }
    $p = is_array($rec['payload'] ?? null) ? $rec['payload'] : [];
    $ageRaw = (string) ($p['age'] ?? '');
    $ageN = (int) preg_replace('/\D+/', '', $ageRaw);
    $zones = (string) ($p['zones'] ?? '');
    $cv = (string) ($rec['cv_path'] ?? '');
    $piece = (string) ($rec['piece_path'] ?? '');
    if (($p['nom_complet'] ?? '') === '' && $cv === '') {
        return null;
    }
    return pf_jobs_dup_fp(
        (string) ($p['nom_complet'] ?? ''),
        (string) ($p['telephone'] ?? ''),
        (string) ($p['whatsapp'] ?? $p['telephone'] ?? ''),
        $ageN,
        preg_split('/\s*,\s*/', $zones) ?: [],
        $cv,
        $piece
    );
}

function pf_jobs_cv_same(array $a, array $b): bool
{
    if ($a['cv_hash'] !== '' && $a['cv_hash'] === $b['cv_hash']) {
        return true;
    }
    $ta = (string) $a['cv_text'];
    $tb = (string) $b['cv_text'];
    if (strlen($ta) < 40 || strlen($tb) < 40) {
        return false;
    }
    return $ta === $tb;
}

function pf_jobs_id_same(array $a, array $b): bool
{
    if ($a['id_hash'] !== '' && $a['id_hash'] === $b['id_hash']) {
        return true;
    }
    if ($a['id_keys'] !== '' && $a['id_keys'] === $b['id_keys']) {
        return true;
    }
    return false;
}

function pf_jobs_is_duplicate(array $new, array $old): bool
{
    if ($new['name'] === '' || $old['name'] === '' || $new['name'] !== $old['name']) {
        return false;
    }
    if ($new['phone'] === '' || $old['phone'] === '' || $new['phone'] !== $old['phone']) {
        return false;
    }
    if ($new['wa'] === '' || $old['wa'] === '' || $new['wa'] !== $old['wa']) {
        return false;
    }
    if ($new['age'] < 1 || $new['age'] !== $old['age']) {
        return false;
    }
    if ($new['zones'] === '' || $new['zones'] !== $old['zones']) {
        return false;
    }
    if (!pf_jobs_cv_same($new, $old)) {
        return false;
    }
    if (!pf_jobs_id_same($new, $old)) {
        return false;
    }
    return true;
}

/** @return array{code:string}|null */
function pf_jobs_find_duplicate(array $fp): ?array
{
    $dir = pf_jobs_dir();
    $files = glob($dir . '/AT-*.json') ?: [];
    foreach ($files as $file) {
        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            continue;
        }
        $rec = json_decode($raw, true);
        if (!is_array($rec)) {
            continue;
        }
        $old = pf_jobs_fp_from_record($rec);
        if ($old === null) {
            continue;
        }
        if (pf_jobs_is_duplicate($fp, $old)) {
            return ['code' => (string) ($rec['code'] ?? basename($file, '.json'))];
        }
    }
    return null;
}

function pf_jobs_log_block(array $info): void
{
    $info['at'] = date('c');
    $info['ip'] = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $line = json_encode($info, JSON_UNESCAPED_UNICODE) . "\n";
    @file_put_contents(pf_jobs_dir() . '/blocked.log', $line, FILE_APPEND | LOCK_EX);
}

function pf_jobs_code_exists(string $code): bool
{
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
    return $safe !== '' && is_file(pf_jobs_dir() . '/' . $safe . '.json');
}

/** Dossier agent (AT ou AB) tel que l’admin le range dans generated/jobs. */
function pf_jobs_agent_row(string $code): ?array
{
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper(trim($code))) ?? '';
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $safe)) {
        return null;
    }
    $direct = pf_jobs_dir() . '/' . $safe . '.json';
    if (is_file($direct)) {
        $row = json_decode((string) @file_get_contents($direct), true);
        if (is_array($row) && strtoupper((string) ($row['code'] ?? '')) === $safe) {
            return $row;
        }
    }
    $files = array_merge(
        glob(pf_jobs_dir() . '/OE-*.json') ?: [],
        glob(pf_jobs_dir() . '/AT-*.json') ?: [],
        glob(pf_jobs_dir() . '/AB-*.json') ?: []
    );
    foreach ($files as $file) {
        $raw = (string) @file_get_contents($file);
        if ($raw === '' || strpos($raw, $safe) === false) {
            continue;
        }
        $row = json_decode($raw, true);
        if (is_array($row) && strtoupper((string) ($row['code'] ?? '')) === $safe) {
            return $row;
        }
    }
    return null;
}

/** Présent dans Agent AT (blocs) ou Agent AB (agent_kind), après Valider l'agent. */
function pf_jobs_agent_listed(array $row, string $code): bool
{
    if (empty($row['agent_valide'])) {
        return false;
    }
    if (strpos($code, 'AT-') === 0) {
        $known = ['lukunga' => true, 'mont-amba' => true, 'tshangu' => true, 'funa' => true];
        $blocs = is_array($row['agent_blocs'] ?? null) ? $row['agent_blocs'] : [];
        foreach ($blocs as $bloc) {
            if (isset($known[(string) $bloc])) {
                return true;
            }
        }
        return false;
    }
    return strtoupper((string) ($row['agent_kind'] ?? '')) === 'AB';
}

/** @return array{ok:bool,state:string,message:string} */
function pf_jobs_agent_status(string $code): array
{
    $code = strtoupper(preg_replace('/\s+/', '', trim($code)) ?? '');
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $code)) {
        return [
            'ok' => false,
            'state' => 'format',
            'message' => 'Saisissez le code agent, par exemple AT-XXX-XXX ou AB-XXX-XXX.',
        ];
    }
    $row = pf_jobs_agent_row($code);
    if ($row === null) {
        return [
            'ok' => false,
            'state' => 'missing',
            'message' => "le agent fourni n'existe pas sur la bas de l'Agence Paisible Fly",
        ];
    }
    if (!pf_jobs_agent_listed($row, $code)) {
        return [
            'ok' => false,
            'state' => 'pending',
            'message' => "nous avons bien vérifier ce code mais il semble que cette personne n'est plus encore l'agent officiel de Paisible Fly, veuillez choisir personne pour continuer.",
        ];
    }
    return [
        'ok' => true,
        'state' => 'ok',
        'message' => 'Code agent confirmé.',
    ];
}

function pf_jobs_new_code(): string
{
    return pf_jobs_new_prefixed_code('AT');
}

function pf_jobs_new_prefixed_code(string $prefix): string
{
    $prefix = $prefix === 'AB' ? 'AB' : 'AT';
    for ($i = 0; $i < 80; $i++) {
        $code = sprintf('%s-%03d-%03d', $prefix, random_int(100, 999), random_int(100, 999));
        if (!pf_jobs_code_exists($code)) {
            return $code;
        }
    }
    return sprintf('%s-%03d-%03d', $prefix, random_int(100, 999), random_int(100, 999));
}

function pf_jobs_ensure_code(): string
{
    $c = strtoupper(trim((string) ($_SESSION['pf_job_code'] ?? '')));
    if (!preg_match('/^AT-\d{3}-\d{3}$/', $c) || pf_jobs_code_exists($c)) {
        $c = pf_jobs_new_code();
        $_SESSION['pf_job_code'] = $c;
    }
    return $c;
}

function pf_jobs_norm_offre(string $raw): string
{
    $raw = strtoupper(trim($raw));
    if (preg_match('/^OE-\d{3}-\d{3}$/', $raw)) {
        return $raw;
    }
    $alnum = preg_replace('/[^A-Z0-9]/', '', $raw) ?? '';
    if (preg_match('/^OE(\d{6})$/', $alnum, $m)) {
        return 'OE-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
    }
    return '';
}

function pf_jobs_offre_exists(string $code): bool
{
    $code = strtoupper(trim($code));
    if (!preg_match('/^OE-\d{3}-\d{3}$/', $code)) {
        return false;
    }
    $dir = pf_jobs_dir();
    if (is_file($dir . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json')) {
        return true;
    }
    foreach (glob($dir . '/AT-*.json') ?: [] as $file) {
        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            continue;
        }
        $rec = json_decode($raw, true);
        if (!is_array($rec)) {
            continue;
        }
        $oe = strtoupper((string) ($rec['offre_code'] ?? ''));
        if ($oe === '') {
            $oe = strtoupper((string) (($rec['payload']['offre_code'] ?? '') ));
        }
        if ($oe === $code) {
            return true;
        }
    }
    return false;
}

function pf_jobs_new_offre_code(): string
{
    for ($i = 0; $i < 80; $i++) {
        $code = sprintf('OE-%03d-%03d', random_int(100, 999), random_int(100, 999));
        if (!pf_jobs_offre_exists($code)) {
            return $code;
        }
    }
    return sprintf('OE-%03d-%03d', random_int(100, 999), random_int(100, 999));
}

function pf_jobs_offer_code(): string
{
    $c = pf_jobs_norm_offre((string) ($_SESSION['pf_job_offre'] ?? ''));
    if ($c === '' || pf_jobs_offre_exists($c)) {
        $c = pf_jobs_new_offre_code();
        $_SESSION['pf_job_offre'] = $c;
    }
    return $c;
}

function pf_jobs_latin(string $s): string
{
    $latin = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
    if (!is_string($latin) || $latin === '') {
        $latin = preg_replace('/[^\x20-\x7E]/', '?', $s) ?? $s;
    }
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $latin);
}

function pf_jobs_wrap(string $text, int $width): array
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    if ($text === '') {
        return ['—'];
    }
    $words = explode(' ', $text);
    $lines = [];
    $cur = '';
    foreach ($words as $w) {
        $try = $cur === '' ? $w : ($cur . ' ' . $w);
        $len = function_exists('mb_strlen') ? mb_strlen($try, 'UTF-8') : strlen($try);
        if ($len > $width && $cur !== '') {
            $lines[] = $cur;
            $cur = $w;
        } else {
            $cur = $try;
        }
    }
    if ($cur !== '') {
        $lines[] = $cur;
    }
    return $lines ?: ['—'];
}

/** @param list<array{0:string,1:string}> $rows */
function pf_jobs_build_pdf(array $rows, string $code, string $checkUrl = '', string $photoPath = ''): string
{
    $lib = __DIR__ . '/includes/PfJobsPdf.php';
    if (is_file($lib)) {
        try {
            require_once $lib;
            if (class_exists('PfJobsPdf', false)) {
                return PfJobsPdf::build($rows, $code, $checkUrl, 'Formulaire de recrutement : Agent de Terrain', $photoPath);
            }
        } catch (Throwable $e) {
            return '';
        }
    }
    return '';
}

function pf_jobs_check_url(string $code): string
{
    return 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
}

/** @return array<string,mixed>|null */
function pf_jobs_load_any(string $code): ?array
{
    $code = preg_replace('/[^A-Z0-9\-]/', '', strtoupper(trim($code))) ?: '';
    if ($code === '') {
        return null;
    }
    $dir = pf_jobs_dir();
    $direct = $dir . '/' . $code . '.json';
    if (is_file($direct)) {
        $raw = json_decode((string) @file_get_contents($direct), true);
        if (is_array($raw)) {
            return $raw;
        }
    }
    foreach (array_merge(glob($dir . '/OE-*.json') ?: [], glob($dir . '/AT-*.json') ?: []) as $file) {
        $raw = json_decode((string) @file_get_contents($file), true);
        if (!is_array($raw)) {
            continue;
        }
        $pl = is_array($raw['payload'] ?? null) ? $raw['payload'] : [];
        $oe = strtoupper((string) ($raw['offre_code'] ?? $pl['offre_code'] ?? ''));
        $at = strtoupper((string) ($raw['code'] ?? $pl['code'] ?? ''));
        if ($oe === $code || $at === $code) {
            return $raw;
        }
    }
    return null;
}

function pf_jobs_edit_ok(array $row, string $token): bool
{
    $tok = (string) ($row['edit_token'] ?? '');
    $exp = (int) ($row['edit_token_exp'] ?? 0);
    return $tok !== '' && $token !== '' && $exp >= time() && hash_equals($tok, $token);
}

/**
 * @param array<string,mixed> $before
 * @param array<string,mixed> $after
 * @param list<string> $files
 * @return list<string>
 */
function pf_jobs_change_labels(array $before, array $after, array $files): array
{
    $map = [
        'nom_complet' => 'Nom complet',
        'telephone' => 'Téléphone',
        'email' => 'E-mail',
        'adresse' => 'Adresse',
        'whatsapp' => 'WhatsApp',
        'wa_same' => 'WhatsApp identique au téléphone',
        'age' => 'Âge',
        'etudes' => 'Niveau d’études',
        'genre' => 'Genre',
        'parrain' => 'Parrain',
        'code_agent' => 'Code du parrain',
        'q_agent' => 'Agent de terrain',
        'q_marketing' => 'Marketing',
        'q_avant' => 'Expérience antérieure',
        'q_pression' => 'Travail sous pression',
        'q_dispo' => 'Disponibilité',
        'zones' => 'Secteur',
        'commune' => 'Commune',
        'motivation' => 'Lettre de motivation',
        'date_candidature' => 'Date de candidature',
    ];
    $out = [];
    foreach ($map as $key => $label) {
        $a = trim((string) ($before[$key] ?? ''));
        $b = trim((string) ($after[$key] ?? ''));
        if ($a !== $b) {
            $out[] = $label;
        }
    }
    foreach ($files as $label) {
        if ($label !== '' && !in_array($label, $out, true)) {
            $out[] = $label;
        }
    }
    return $out;
}

function pf_jobs_save_upload(string $code, string $kind, array $file, array $extOk, int $maxBytes): string
{
    $upErr = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($upErr === UPLOAD_ERR_INI_SIZE || $upErr === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('Fichier trop volumineux (' . $kind . '). Compressez-le puis réessayez.');
    }
    if ($upErr !== UPLOAD_ERR_OK) {
        return '';
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return '';
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        throw new RuntimeException('Fichier trop volumineux (' . $kind . ').');
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, $extOk, true)) {
        $mime = '';
        if (function_exists('finfo_open') && is_file($tmp)) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $mime = strtolower((string) finfo_file($fi, $tmp));
                finfo_close($fi);
            }
        }
        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/heic' => 'heic',
            'image/heif' => 'heif',
            'application/pdf' => 'pdf',
        ];
        if (isset($mimeMap[$mime]) && in_array($mimeMap[$mime], $extOk, true)) {
            $ext = $mimeMap[$mime];
        }
    }
    if (!in_array($ext, $extOk, true)) {
        throw new RuntimeException('Format non accepté pour ' . $kind . '.');
    }
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
    $dest = pf_jobs_dir() . '/files/' . $safe . '-' . $kind . '.' . $ext;
    if (!@move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('Impossible d’enregistrer ' . $kind . '.');
    }
    return $dest;
}

function pf_jobs_agency_mail(): string
{
    $agency = 'jobs@paisiblefly.com';
    $mailFile = __DIR__ . '/includes/PfMail.php';
    if (is_file($mailFile)) {
        require_once $mailFile;
        if (class_exists('PfMail', false) && method_exists('PfMail', 'agencyInbox')) {
            $inbox = trim((string) PfMail::agencyInbox());
            if ($inbox !== '' && filter_var($inbox, FILTER_VALIDATE_EMAIL)) {
                $agency = $inbox;
            }
        }
    }
    return $agency;
}

function pf_jobs_mail_html_wrap(string $title, string $inner): string
{
    return pf_jobs_mail_shell('#0b3d6e', $title, $inner);
}

function pf_jobs_mail_shell(string $accent, string $title, string $inner, string $kicker = 'PAISIBLE FLY - AGENCY'): string
{
    $css = '@keyframes pfIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}'
        . '@keyframes pfPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.04)}}'
        . '@keyframes pfBar{from{width:12%}to{width:100%}}'
        . '.pf-in{animation:pfIn .7s ease both}'
        . '.pf-pulse{animation:pfPulse 2.4s ease-in-out infinite}'
        . '.pf-btn:hover{filter:brightness(1.08);transform:translateY(-1px)}';
    $js = '(function(){try{var b=document.querySelector(".pf-btn");if(!b)return;b.addEventListener("mouseenter",function(){this.style.boxShadow="0 12px 24px rgba(11,61,110,.28)";});}catch(e){}})();';
    return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<style>' . $css . '</style></head>'
        . '<body style="margin:0;padding:0;background:#e8eef6;font-family:Segoe UI,Arial,sans-serif;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:linear-gradient(180deg,#d7e4f2,#eef3f8);padding:28px 12px;">'
        . '<tr><td align="center">'
        . '<table class="pf-in" role="presentation" width="640" cellpadding="0" cellspacing="0" style="max-width:640px;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #d5e0ec;box-shadow:0 18px 40px rgba(15,40,80,.12);">'
        . '<tr><td style="background:linear-gradient(100deg,' . $accent . ',#1d4ed8 62%,#c1121f);padding:22px 26px;color:#fff;">'
        . '<div class="pf-pulse" style="display:inline-block;font-size:11px;letter-spacing:.18em;font-weight:800;opacity:.9;">' . pf_jobs_h($kicker) . '</div>'
        . '<div style="font-size:22px;font-weight:800;margin-top:8px;line-height:1.25;">' . pf_jobs_h($title) . '</div>'
        . '<div style="margin-top:12px;height:4px;border-radius:99px;background:rgba(255,255,255,.22);overflow:hidden;"><div style="height:100%;width:70%;background:#ffd36a;animation:pfBar 1.6s ease both;"></div></div>'
        . '</td></tr>'
        . '<tr><td style="padding:24px 26px 8px;color:#0f172a;font-size:15px;line-height:1.6;">' . $inner . '</td></tr>'
        . '<tr><td style="padding:14px 26px 20px;background:#f8fafc;color:#64748b;font-size:12px;">110, Av. Mbuku · Q/Nselo · C/Lemba · Kinshasa<br>jobs@paisiblefly.com · paisiblefly.com</td></tr>'
        . '</table></td></tr></table>'
        . '<script>' . $js . '</script>'
        . '</body></html>';
}

function pf_jobs_mail_variant(string $seed, int $n): int
{
    return abs(crc32($seed)) % max(1, $n);
}

function pf_jobs_mail_client(string $nom, string $offre, string $at): string
{
    $v = pf_jobs_mail_variant($offre . '|' . $at . '|c', 4);
    $hello = [
        'Bonjour <strong>' . pf_jobs_h($nom) . '</strong>,',
        'Cher(e) <strong>' . pf_jobs_h($nom) . '</strong>,',
        'Salutations <strong>' . pf_jobs_h($nom) . '</strong>,',
        'Madame, Monsieur <strong>' . pf_jobs_h($nom) . '</strong>,',
    ][$v];
    $intro = [
        'Paisible Fly - Agency a bien enregistré votre dépôt de candidature pour le poste d’<strong>Agent de Terrain</strong>.',
        'Nous confirmons la réception de votre dossier de candidature au poste d’<strong>Agent de Terrain</strong>.',
        'Votre candidature pour devenir <strong>Agent de Terrain</strong> est bien parvenue à notre service recrutement.',
        'Le dépôt de votre dossier (Agent de Terrain) a été pris en charge par l’agence Paisible Fly.',
    ][$v];
    $codes = [
        'Conservez précieusement ces deux codes. Le <strong>code de l’offre</strong> identifie votre candidature au sein de Paisible Fly - Agency. Le <strong>code candidat</strong> vous servira uniquement si votre dossier est retenu.',
        'Notez bien vos deux références : le code offre est celui qui rattache votre dossier à l’agence ; le code candidat est celui que vous utiliserez si l’administration retient votre profil.',
        'Deux codes vous sont attribués. Celui de l’offre permet de reconnaître votre candidature chez Paisible Fly. Celui du candidat sera demandé si votre dossier passe l’étape de sélection.',
        'Gardez ces identifiants. Le code offre suit votre dossier dans nos services. Le code candidat n’entre en jeu que lorsque la candidature est retenue.',
    ][$v];
    $delay = [
        'Un nouveau message vous sera envoyé dans les <strong>24 heures</strong> pour vous communiquer la décision de l’administration chargée du dossier.',
        'Sous <strong>24 heures</strong>, vous recevrez un autre e-mail indiquant la décision de l’équipe qui traite les dossiers.',
        'L’administration reviendra vers vous dans un délai de <strong>24 heures</strong> avec la décision relative à votre dépôt.',
        'Dans les <strong>24 heures</strong> qui viennent, un second courriel vous informera si le dossier est approuvé ou non.',
    ][$v];
    $btn = [
        'Vérifier l’état de mon dossier',
        'Consulter le statut du dossier',
        'Voir si mon dossier est approuvé',
        'Suivre ma candidature',
    ][$v];
    $bye = [
        'Nous vous remercions pour votre confiance.<br>L’équipe Recrutement · Paisible Fly - Agency',
        'Merci pour l’intérêt porté à Paisible Fly.<br>Service Recrutement · Paisible Fly - Agency',
        'Bien cordialement,<br>Paisible Fly - Agency · Recrutement',
        'Avec nos salutations,<br>Paisible Fly - Agency',
    ][$v];
    $check = 'https://paisiblefly.com/checking';
    $inner = '<p class="pf-in">' . $hello . '</p>'
        . '<p>' . $intro . '</p>'
        . '<p>' . $codes . '</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0 18px;">'
        . '<tr><td style="padding:12px 14px;border-radius:14px;background:#fff5f5;border:1.5px solid #c1121f;width:50%;">'
        . '<div style="font-size:11px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#9b1c1c;">Code de l’offre</div>'
        . '<div style="font-size:24px;font-weight:800;color:#9b1c1c;letter-spacing:.08em;margin-top:4px;">' . pf_jobs_h($offre) . '</div>'
        . '<div style="font-size:12px;color:#7f1d1d;margin-top:4px;">Identifie votre candidature à l’agence</div></td>'
        . '<td width="10"></td>'
        . '<td style="padding:12px 14px;border-radius:14px;background:#eef4ff;border:1.5px solid #0b3d6e;width:50%;">'
        . '<div style="font-size:11px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#0b3d6e;">Code candidat</div>'
        . '<div style="font-size:22px;font-weight:800;color:#0b3d6e;letter-spacing:.08em;margin-top:4px;">' . pf_jobs_h($at) . '</div>'
        . '<div style="font-size:12px;color:#334155;margin-top:4px;">À utiliser si le dossier est retenu</div></td></tr></table>'
        . '<p>' . $delay . '</p>'
        . '<p>Pour savoir si le dossier est <strong>approuvé</strong> ou non, ouvrez la page de vérification puis saisissez votre <strong>code de l’offre</strong>.</p>'
        . '<p style="text-align:center;margin:22px 0 8px;">'
        . '<a class="pf-btn" href="' . pf_jobs_h($check) . '" style="display:inline-block;background:linear-gradient(180deg,#1d4ed8,#0b3d6e);color:#fff;text-decoration:none;font-weight:800;padding:12px 22px;border-radius:999px;box-shadow:0 10px 22px rgba(11,61,110,.22);">' . pf_jobs_h($btn) . '</a>'
        . '</p>'
        . '<p style="font-size:13px;color:#64748b;">Le PDF de votre dépôt est joint à ce message.</p>'
        . '<p>' . $bye . '</p>';
    $titles = [
        'Accusé de réception de votre dépôt',
        'Confirmation de votre candidature',
        'Votre dossier a bien été reçu',
        'Réception de votre offre d’emploi',
    ];
    return pf_jobs_mail_shell('#0b3d6e', $titles[$v], $inner);
}

function pf_jobs_mail_agency(string $nom, string $offre, string $at, string $table, string $motivation, bool $hasPhoto): string
{
    $v = pf_jobs_mail_variant($offre . '|' . $at . '|a', 3);
    $lead = [
        'Un nouveau dépôt vient d’être enregistré sur le formulaire Agent de Terrain.',
        'Candidature fraîchement reçue via from-jobs — merci de traiter ce dossier.',
        'Notification interne : un candidat vient de déposer son dossier d’offre d’emploi.',
    ][$v];
    $inner = '<p>' . $lead . '</p>'
        . '<p style="margin:8px 0 16px;font-size:22px;font-weight:800;color:#9b1c1c;letter-spacing:.04em;">Offre ' . pf_jobs_h($offre) . '</p>'
        . '<p style="margin:0 0 16px;font-size:17px;font-weight:800;color:#0b3d6e;">Candidat ' . pf_jobs_h($at) . ' · ' . pf_jobs_h($nom) . '</p>'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">' . $table . '</table>'
        . '<p style="margin-top:16px;"><strong>Lettre de motivation</strong></p>'
        . '<div style="border:1px solid #dbe4ee;padding:12px;background:#f8fafc;white-space:pre-wrap;border-radius:10px;">'
        . nl2br(pf_jobs_h($motivation)) . '</div>'
        . '<p>Pièces jointes : PDF récapitulatif, CV, pièce d’identité' . ($hasPhoto ? ', photo' : '') . '.</p>';
    $titles = [
        'Nouveau dépôt — offre d’emploi',
        'Dossier candidat à traiter',
        'Entrée d’une nouvelle candidature',
    ];
    return pf_jobs_mail_shell('#9b1c1c', $titles[$v], $inner, 'RECRUTEMENT · PAISIBLE FLY');
}

function pf_jobs_send_mail(string $to, string $toName, string $subject, string $html, array $attachments, string $replyTo = '', string $replyName = ''): bool
{
    $mailFile = __DIR__ . '/includes/PfMail.php';
    if (!is_file($mailFile)) {
        return false;
    }
    require_once $mailFile;
    if (!class_exists('PfMail', false) || !method_exists('PfMail', 'createMailer')) {
        if (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml')) {
            try {
                PfMail::sendHtml($to, $toName, $subject, $html, $attachments);
                return true;
            } catch (Throwable $e) {
                return false;
            }
        }
        return false;
    }
    try {
        $m = PfMail::createMailer();
        $fromMail = '';
        if (isset($m->From) && is_string($m->From) && $m->From !== '') {
            $fromMail = $m->From;
        }
        if ($fromMail !== '' && method_exists($m, 'setFrom')) {
            $m->setFrom($fromMail, 'Paisible Fly - Agency');
        } elseif (property_exists($m, 'FromName')) {
            $m->FromName = 'Paisible Fly - Agency';
        }
        if (property_exists($m, 'Timeout')) {
            $m->Timeout = 15;
        }
        $m->clearAddresses();
        if (method_exists($m, 'clearBCCs')) {
            $m->clearBCCs();
        }
        if (method_exists($m, 'clearAttachments')) {
            $m->clearAttachments();
        }
        $m->addAddress($to, $toName);
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $m->addReplyTo($replyTo, $replyName !== '' ? $replyName : $replyTo);
        }
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body = $html;
        $m->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html)), ENT_QUOTES, 'UTF-8'));
        foreach ($attachments as $path) {
            if (is_string($path) && $path !== '' && is_file($path)) {
                $m->addAttachment($path, basename($path));
            }
        }
        $m->send();
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/* ——— Téléchargement PDF ——— */
if (isset($_GET['pdf'])) {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $code = strtoupper(trim((string) $_GET['pdf']));
    $tok = (string) ($_GET['t'] ?? '');
    if (!preg_match('/^(OE|AT)-\d{3}-\d{3}$/', $code)) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Code invalide.');
    }
    $safe = preg_replace('/[^A-Z0-9\-]/', '', $code);
    $json = pf_jobs_dir() . '/' . $safe . '.json';
    if (!is_file($json) && preg_match('/^OE-\d{3}-\d{3}$/', $code)) {
        foreach (glob(pf_jobs_dir() . '/AT-*.json') ?: [] as $atFile) {
            $try = json_decode((string) @file_get_contents($atFile), true);
            $oe = strtoupper((string) ($try['offre_code'] ?? ($try['payload']['offre_code'] ?? '')));
            if (is_array($try) && $oe === $code) {
                $json = $atFile;
                $dataTry = $try;
                break;
            }
        }
    }
    if (!isset($dataTry)) {
        if (!is_file($json)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Dossier introuvable.');
        }
        $dataTry = json_decode((string) file_get_contents($json), true);
    }
    $data = $dataTry;
    if (!is_array($data) || !hash_equals((string) ($data['dl_token'] ?? ''), $tok)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Lien invalide.');
    }
    $oe = pf_jobs_norm_offre((string) ($data['offre_code'] ?? ($data['payload']['offre_code'] ?? '')));
    if ($oe === '') {
        $oe = preg_match('/^OE-\d{3}-\d{3}$/', $code) ? $code : $code;
    }
    $pdf = (string) ($data['pdf_path'] ?? '');
    {
        $p = is_array($data['payload'] ?? null) ? $data['payload'] : [];
        $rowsRebuild = [
            ['Code de l’offre', $oe],
            ['Code agent', preg_match('/^AT-\d{3}-\d{3}$/', strtoupper((string) ($data['code'] ?? ''))) ? strtoupper((string) $data['code']) : strtoupper((string) ($p['code'] ?? ''))],
            ['Date', (string) ($p['date_candidature'] ?? '')],
            ['Genre', (string) ($p['genre'] ?? '')],
            ['Nom complet', (string) ($p['nom_complet'] ?? '')],
            ['Téléphone', (string) ($p['telephone'] ?? '')],
            ['E-mail', (string) ($p['email'] ?? '')],
            ['Adresse actuelle', (string) ($p['adresse'] ?? '')],
            ['Même numéro WhatsApp', (string) ($p['wa_same'] ?? '')],
            ['WhatsApp', (string) ($p['whatsapp'] ?? '')],
            ['Âge', (string) ($p['age'] ?? '')],
            ['Niveau d’études', (string) ($p['etudes'] ?? '')],
            ['Capable de travailler comme agent de terrain', (string) ($p['q_agent'] ?? '')],
            ['Expérience marketing ambulant / relationnel', (string) ($p['q_marketing'] ?? '')],
            ['A déjà travaillé dans ces activités', (string) ($p['q_avant'] ?? '')],
            ['Travail sous pression / promotion des offres', (string) ($p['q_pression'] ?? '')],
            ['Disponible toute la journée / heures de service', (string) ($p['q_dispo'] ?? '')],
            ['Secteur d’activité', (string) ($p['zones'] ?? '')],
            ['Commune', (string) ($p['commune'] ?? '')],
            ['Lettre de motivation', (string) ($p['motivation'] ?? '')],
        ];
        $checkUrl = pf_jobs_check_url($oe);
        $atPdf = strtoupper((string) ($data['code'] ?? ''));
        if (!preg_match('/^AT-\d{3}-\d{3}$/', $atPdf)) {
            $atPdf = strtoupper((string) ($p['code'] ?? ''));
        }
        $pdfBin = pf_jobs_build_pdf($rowsRebuild, preg_match('/^AT-\d{3}-\d{3}$/', $atPdf) ? $atPdf : $oe, $checkUrl, (string) ($data['photo_path'] ?? ''));
        if ($pdfBin !== '' && strpos($pdfBin, '%PDF') === 0) {
            $pdfDir = pf_jobs_dir() . '/pdf';
            if (!is_dir($pdfDir)) {
                @mkdir($pdfDir, 0755, true);
            }
            $pdf = $pdfDir . '/' . preg_replace('/[^A-Z0-9\-]/', '', $oe) . '-candidature.pdf';
            @file_put_contents($pdf, $pdfBin);
            $data['pdf_path'] = $pdf;
            @file_put_contents($json, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
    }
    if ($pdf === '' || !is_file($pdf) || filesize($pdf) < 200) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('PDF indisponible.');
    }
    $fname = $oe . '-candidature.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $fname . '"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . (string) filesize($pdf));
    readfile($pdf);
    exit;
}

$pfJobsEmbed = ((string) ($_GET['embed'] ?? $_POST['embed'] ?? '')) === 'work';
$pfJobsAgentRaw = strtoupper(trim((string) ($_GET['agent'] ?? $_POST['work_agent'] ?? '')));
$pfJobsAgent = preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfJobsAgentRaw) ? $pfJobsAgentRaw : '';
$pfJobsShareOn = false;
$pfJobsShareUrl = '';
$pfJobsEmbedQuery = '';
if ($pfJobsEmbed) {
    $pfJobsEmbedQuery = 'embed=work';
    if ($pfJobsAgent !== '') {
        $pfJobsEmbedQuery .= '&agent=' . rawurlencode($pfJobsAgent);
    }
}
$pfJobsParrain = ($pfJobsAgent !== '') ? 'Un Agent' : (string) ($_POST['parrain'] ?? '');
$pfJobsCodeAgent = ($pfJobsAgent !== '') ? $pfJobsAgent : (string) ($_POST['code_agent'] ?? '');
$pfJobsSharedCode = '';

$err = '';
$editRow = null;
$editTokenView = '';
$editSaved = false;
$editKeyIn = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $editKeyIn = pf_jobs_norm_offre((string) ($_POST['modifier'] ?? ''));
    if ($editKeyIn === '') {
        $editKeyIn = strtoupper(trim((string) ($_POST['modifier'] ?? '')));
    }
    $editTokenView = trim((string) ($_POST['edit_token'] ?? ''));
} else {
    $editKeyIn = pf_jobs_norm_offre((string) ($_GET['modifier'] ?? ''));
    $editTokenView = trim((string) ($_GET['t'] ?? ''));
    $editSaved = isset($_GET['saved']);
}
if ($editKeyIn !== '' && $editTokenView !== '') {
    $editCand = pf_jobs_load_any($editKeyIn);
    if (is_array($editCand) && pf_jobs_edit_ok($editCand, $editTokenView)) {
        $editRow = $editCand;
    } elseif (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        $err = 'Lien de modification expiré. Rouvrez le dossier depuis l’administration.';
    }
}
if (is_array($editRow) && isset($_GET['photo']) && (string) $_GET['photo'] === '1' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $photo = (string) ($editRow['photo_path'] ?? '');
    if ($photo !== '' && is_file($photo)) {
        $ext = strtolower((string) pathinfo($photo, PATHINFO_EXTENSION));
        $mime = 'image/jpeg';
        if ($ext === 'png') {
            $mime = 'image/png';
        } elseif ($ext === 'webp') {
            $mime = 'image/webp';
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($photo));
        header('Cache-Control: private, max-age=120');
        readfile($photo);
        exit;
    }
    http_response_code(404);
    exit;
}
if (is_array($editRow) && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $epl = is_array($editRow['payload'] ?? null) ? $editRow['payload'] : [];
    $ageRaw = (string) ($epl['age'] ?? '');
    $ageNum = '';
    if (preg_match('/(\d{1,2})/', $ageRaw, $am)) {
        $ageNum = $am[1];
    }
    $zoneRaw = (string) ($epl['zones'] ?? '');
    $zoneOne = trim((string) (preg_split('/\s*,\s*/', $zoneRaw)[0] ?? ''));
    $_POST = array_merge([
        'nom_complet' => (string) ($epl['nom_complet'] ?? ''),
        'telephone' => (string) ($epl['telephone'] ?? ''),
        'email' => (string) ($epl['email'] ?? ''),
        'adresse' => (string) ($epl['adresse'] ?? ''),
        'wa_same' => (string) ($epl['wa_same'] ?? ''),
        'wa_alt' => ((string) ($epl['wa_same'] ?? '')) === 'Non' ? (string) ($epl['whatsapp'] ?? '') : '',
        'age' => $ageNum,
        'etudes' => (string) ($epl['etudes'] ?? ''),
        'genre' => (string) ($epl['genre'] ?? ''),
        'parrain' => (string) ($epl['parrain'] ?? 'Personne'),
        'code_agent' => (string) ($epl['code_agent'] ?? ''),
        'date_candidature' => (string) ($epl['date_candidature'] ?? date('Y-m-d')),
        'q_agent' => (string) ($epl['q_agent'] ?? ''),
        'q_marketing' => (string) ($epl['q_marketing'] ?? ''),
        'q_avant' => (string) ($epl['q_avant'] ?? ''),
        'q_pression' => (string) ($epl['q_pression'] ?? ''),
        'q_dispo' => (string) ($epl['q_dispo'] ?? ''),
        'zones' => $zoneOne !== '' ? [$zoneOne] : [],
        'commune' => (string) ($epl['commune'] ?? ''),
        'motivation' => (string) ($epl['motivation'] ?? ''),
        'suivi_ok' => '1',
    ], $_POST);
}
$merci = false;
$merciCode = '';
$merciPdf = '';
$today = date('Y-m-d');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string) ($_POST['ajax'] ?? '') === 'agent_code') {
    header('Content-Type: application/json; charset=utf-8');
    $csrfAjax = (string) ($_POST['csrf'] ?? '');
    $sessAjax = (string) ($_SESSION['pf_job_csrf'] ?? '');
    if ($sessAjax === '' || !hash_equals($sessAjax, $csrfAjax)) {
        echo json_encode([
            'ok' => false,
            'state' => 'format',
            'message' => 'Session expirée. Rechargez la page.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(pf_jobs_agent_status((string) ($_POST['code_agent'] ?? '')), JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    @set_time_limit(90);
    @ini_set('memory_limit', '256M');
    try {
        $clenEarly = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($clenEarly > 200000 && empty($_POST['csrf'])) {
            throw new RuntimeException('Les fichiers sont trop lourds pour le serveur. Photo et pièces sous 8 Mo chacune, puis renvoyez.');
        }
        $csrf = (string) ($_POST['csrf'] ?? '');
        $sess = (string) ($_SESSION['pf_job_csrf'] ?? '');
        if ($sess === '' || !hash_equals($sess, $csrf)) {
            throw new RuntimeException('Session expirée. Rechargez la page.');
        }
        if ((trim((string) ($_POST['modifier'] ?? '')) !== '' || trim((string) ($_POST['edit_token'] ?? '')) !== '') && !is_array($editRow)) {
            throw new RuntimeException('Lien de modification expiré. Rouvrez le dossier depuis l’administration.');
        }
        $isEdit = is_array($editRow);
        if ($isEdit) {
            $plKeep = is_array($editRow['payload'] ?? null) ? $editRow['payload'] : [];
            $code = strtoupper(trim((string) ($editRow['code'] ?? $plKeep['code'] ?? '')));
            $offreCode = pf_jobs_norm_offre((string) ($editRow['offre_code'] ?? $plKeep['offre_code'] ?? ''));
            if (!preg_match('/^AT-\d{3}-\d{3}$/', $code) || !preg_match('/^OE-\d{3}-\d{3}$/', $offreCode)) {
                throw new RuntimeException('Codes du dossier introuvables.');
            }
        } else {
            $code = strtoupper(trim((string) ($_POST['code'] ?? pf_jobs_ensure_code())));
            if (!preg_match('/^AT-\d{3}-\d{3}$/', $code) || pf_jobs_code_exists($code)) {
                $code = pf_jobs_new_code();
            }
            $offreCode = pf_jobs_norm_offre((string) ($_POST['offre_code'] ?? ''));
            if ($offreCode === '' || pf_jobs_offre_exists($offreCode)) {
                $offreCode = pf_jobs_new_offre_code();
            }
        }
        $nom = trim((string) ($_POST['nom_complet'] ?? ''));
        $tel = trim((string) ($_POST['telephone'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $adresse = trim((string) ($_POST['adresse'] ?? ''));
        $waSame = (string) ($_POST['wa_same'] ?? '');
        $waAlt = trim((string) ($_POST['wa_alt'] ?? ''));
        $age = (string) ($_POST['age'] ?? '');
        $etudes = trim((string) ($_POST['etudes'] ?? ''));
        $genre = trim((string) ($_POST['genre'] ?? ''));
        $dateCandidature = trim((string) ($_POST['date_candidature'] ?? $today));
        $q1 = (string) ($_POST['q_agent'] ?? '');
        $q2 = (string) ($_POST['q_marketing'] ?? '');
        $q3 = (string) ($_POST['q_avant'] ?? '');
        $q4 = (string) ($_POST['q_pression'] ?? '');
        $q5 = (string) ($_POST['q_dispo'] ?? '');
        $zones = $_POST['zones'] ?? [];
        if (!is_array($zones)) {
            $zones = trim((string) $zones) !== '' ? [trim((string) $zones)] : [];
        }
        $zones = array_values(array_intersect($zones, ['Tshangu', 'Mont-Amba', 'Lukunga', 'Funa']));
        if (count($zones) > 1) {
            $zones = [ $zones[0] ];
        }
        $commune = trim((string) ($_POST['commune'] ?? ''));
        $communesOk = pf_jobs_communes_for($zones);
        $motivation = trim((string) ($_POST['motivation'] ?? ''));
        if (function_exists('mb_strlen') ? mb_strlen($motivation, 'UTF-8') > 15000 : strlen($motivation) > 15000) {
            throw new RuntimeException('La lettre de motivation dépasse 15 000 caractères.');
        }
        if ($nom === '' || $tel === '' || $email === '' || $adresse === '') {
            throw new RuntimeException('Complétez les informations du candidat.');
        }
        if (!pf_jobs_email_ok($email)) {
            throw new RuntimeException('Adresse e-mail invalide.');
        }
        if (!pf_jobs_phone_ok($tel)) {
            throw new RuntimeException('Numéro de téléphone incomplet.');
        }
        if (!in_array($waSame, ['Oui', 'Non'], true)) {
            throw new RuntimeException('Indiquez si le numéro WhatsApp est le même.');
        }
        if ($waSame === 'Non' && $waAlt === '') {
            throw new RuntimeException('Saisissez le numéro WhatsApp alternatif.');
        }
        if ($waSame === 'Non' && !pf_jobs_phone_ok($waAlt)) {
            throw new RuntimeException('Numéro WhatsApp incomplet.');
        }
        $optinRaw = strtolower(trim((string) ($_POST['suivi_ok'] ?? '')));
        $waConsent = in_array($optinRaw, array('1', 'on', 'true', 'oui'), true);
        if (!$waConsent) {
            throw new RuntimeException('Cochez l’autorisation de recevoir le suivi de candidature par message.');
        }
        $consentDatetime = date('c');
        $ageN = (int) $age;
        if ($ageN < 17 || $ageN > 30) {
            throw new RuntimeException('L’âge doit être compris entre 17 et 30 ans.');
        }
        $etudesOk = ['Diplôme d’Etat (D6)', 'Gradué(e)', 'Licencié(e)'];
        if (!in_array($etudes, $etudesOk, true)) {
            throw new RuntimeException('Choisissez un niveau d’études.');
        }
        if (!in_array($genre, ['Homme', 'Femme'], true)) {
            throw new RuntimeException('Choisissez le genre.');
        }
        $parrain = trim((string) ($_POST['parrain'] ?? ''));
        $codeAgent = strtoupper(trim((string) ($_POST['code_agent'] ?? '')));
        if ($pfJobsAgent !== '') {
            $parrain = 'Un Agent';
            $codeAgent = $pfJobsAgent;
        } elseif ($parrain === '') {
            $parrain = 'Personne';
            $codeAgent = '';
        }
        if (!in_array($parrain, ['Personne', 'Un Agent'], true)) {
            throw new RuntimeException('Indiquez qui vous a parrainé.');
        }
        if ($parrain === 'Un Agent' && $pfJobsAgent === '') {
            $agentStatus = pf_jobs_agent_status($codeAgent);
            if (empty($agentStatus['ok'])) {
                throw new RuntimeException((string) ($agentStatus['message'] ?? 'Saisissez le code agent, par exemple AT-XXX-XXX ou AB-XXX-XXX.'));
            }
        } elseif ($parrain !== 'Un Agent') {
            $codeAgent = '';
        }
        foreach ([$q1, $q2, $q3, $q4, $q5] as $qx) {
            if (!in_array($qx, ['Oui', 'Non'], true)) {
                throw new RuntimeException('Répondez à toutes les questions de capacités.');
            }
        }
        if ($zones === []) {
            throw new RuntimeException('Choisissez un seul secteur d’activité.');
        }
        if ($commune === '' || !in_array($commune, $communesOk, true)) {
            throw new RuntimeException('Choisissez votre commune.');
        }
        if ($motivation === '') {
            throw new RuntimeException('La lettre de motivation est obligatoire.');
        }
        foreach (['photo' => 'photo', 'cv' => 'CV', 'piece' => 'pièce d’identité'] as $fk => $flab) {
            $upErr = (int) ($_FILES[$fk]['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($upErr === UPLOAD_ERR_INI_SIZE || $upErr === UPLOAD_ERR_FORM_SIZE) {
                throw new RuntimeException('Fichier trop volumineux (' . $flab . '). Compressez-le (moins de 8 Mo) puis réessayez.');
            }
        }
        $oldPhoto = $isEdit ? (string) ($editRow['photo_path'] ?? '') : '';
        $oldCv = $isEdit ? (string) ($editRow['cv_path'] ?? '') : '';
        $oldPiece = $isEdit ? (string) ($editRow['piece_path'] ?? '') : '';
        if (empty($_FILES['photo']['tmp_name']) && !($isEdit && $oldPhoto !== '' && is_file($oldPhoto))) {
            throw new RuntimeException('Insérez votre photo.');
        }
        if (empty($_FILES['cv']['tmp_name']) && !($isEdit && $oldCv !== '' && is_file($oldCv))) {
            throw new RuntimeException('Joignez votre CV en PDF.');
        }
        if (empty($_FILES['piece']['tmp_name']) && !($isEdit && $oldPiece !== '' && is_file($oldPiece))) {
            throw new RuntimeException('Joignez une pièce d’identité.');
        }

        $whatsapp = $waSame === 'Oui' ? $tel : $waAlt;
        $cvTmp = (string) ($_FILES['cv']['tmp_name'] ?? '');
        $pieceTmp = (string) ($_FILES['piece']['tmp_name'] ?? '');
        $fp = pf_jobs_dup_fp($nom, $tel, $whatsapp, $ageN, $zones, $cvTmp, $pieceTmp);
        $hit = pf_jobs_find_duplicate($fp);
        if ($hit !== null && (!$isEdit || strtoupper((string) ($hit['code'] ?? '')) !== $code)) {
            pf_jobs_log_block([
                'event' => 'duplicate_blocked',
                'matched_code' => $hit['code'],
                'nom' => $nom,
                'telephone' => $tel,
                'whatsapp' => $whatsapp,
                'age' => $ageN,
                'zones' => $fp['zones'],
                'cv_hash' => $fp['cv_hash'],
                'id_hash' => $fp['id_hash'],
                'email' => $email,
            ]);
            throw new RuntimeException('Il existe déjà une candidature enregistrée avec ces informations.');
        }

        $photoPath = pf_jobs_save_upload($code, 'photo', $_FILES['photo'] ?? [], ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'], 12 * 1024 * 1024);
        $cvPath = pf_jobs_save_upload($code, 'cv', $_FILES['cv'] ?? [], ['pdf'], 8 * 1024 * 1024);
        $piecePath = pf_jobs_save_upload($code, 'piece', $_FILES['piece'] ?? [], ['jpg', 'jpeg', 'png', 'webp', 'pdf'], 8 * 1024 * 1024);
        if ($isEdit) {
            if ($photoPath === '' && $oldPhoto !== '' && is_file($oldPhoto)) {
                $photoPath = $oldPhoto;
            }
            if ($cvPath === '' && $oldCv !== '' && is_file($oldCv)) {
                $cvPath = $oldCv;
            }
            if ($piecePath === '' && $oldPiece !== '' && is_file($oldPiece)) {
                $piecePath = $oldPiece;
            }
        }
        if ($cvPath === '' || $piecePath === '') {
            throw new RuntimeException('CV (PDF) et pièce d’identité sont obligatoires.');
        }

        $payload = [
            'code' => $code,
            'offre_code' => $offreCode,
            'nom_complet' => $nom,
            'telephone' => $tel,
            'email' => $email,
            'adresse' => $adresse,
            'wa_same' => $waSame,
            'whatsapp' => $whatsapp,
            'whatsapp_consent' => 1,
            'consent_datetime' => $consentDatetime,
            'age' => $ageN . ' ans',
            'etudes' => $etudes,
            'genre' => $genre,
            'parrain' => $parrain,
            'code_agent' => $codeAgent,
            'date_candidature' => $dateCandidature,
            'q_agent' => $q1,
            'q_marketing' => $q2,
            'q_avant' => $q3,
            'q_pression' => $q4,
            'q_dispo' => $q5,
            'zones' => implode(', ', $zones),
            'commune' => $commune,
            'motivation' => $motivation,
            'created_at' => date('c'),
        ];
        $rows = [
            ['Code de l’offre', $offreCode],
            ['Code agent', $code],
            ['Date', $dateCandidature],
            ['Genre', $genre],
            ['Parrain', $parrain === 'Un Agent' ? ('Un Agent — ' . $codeAgent) : 'Personne'],
            ['Nom complet', $nom],
            ['Téléphone', $tel],
            ['E-mail', $email],
            ['Adresse actuelle', $adresse],
            ['Même numéro WhatsApp', $waSame],
            ['WhatsApp', $whatsapp],
            ['Âge', $ageN . ' ans'],
            ['Niveau d’études', $etudes],
            ['Capable de travailler comme agent de terrain', $q1],
            ['Expérience marketing ambulant / relationnel', $q2],
            ['A déjà travaillé dans ces activités', $q3],
            ['Travail sous pression / promotion des offres', $q4],
            ['Disponible toute la journée / heures de service', $q5],
            ['Secteur d’activité', implode(', ', $zones)],
            ['Commune', $commune],
            ['Lettre de motivation', $motivation],
        ];
        $oeSafePdf = preg_replace('/[^A-Z0-9\-]/', '', $offreCode);
        $pdfPath = pf_jobs_dir() . '/pdf/' . ($oeSafePdf !== '' ? $oeSafePdf : preg_replace('/[^A-Z0-9\-]/', '', $code)) . '-candidature.pdf';
        $oeForQr = pf_jobs_norm_offre($offreCode);
        $checkUrl = pf_jobs_check_url($oeForQr !== '' ? $oeForQr : $offreCode);
        $pdfBin = '';
        try {
            $pdfBin = pf_jobs_build_pdf($rows, $code, $checkUrl, $photoPath);
        } catch (Throwable $ePdf) {
            $pdfBin = '';
        }
        if ($pdfBin !== '' && strpos($pdfBin, '%PDF') === 0) {
            $pdfDir = pf_jobs_dir() . '/pdf';
            if (!is_dir($pdfDir)) {
                @mkdir($pdfDir, 0755, true);
            }
            @file_put_contents($pdfPath, $pdfBin);
        } else {
            $pdfPath = '';
        }
        $token = bin2hex(random_bytes(12));
        $record = [
            'code' => $code,
            'offre_code' => $offreCode,
            'payload' => $payload,
            'pdf_path' => $pdfPath,
            'cv_path' => $cvPath,
            'piece_path' => $piecePath,
            'photo_path' => $photoPath,
            'dl_token' => $token,
            'status' => 'en_cours',
            'created_at' => date('c'),
            'whatsapp_consent' => 1,
            'consent_datetime' => $consentDatetime,
            'dup' => $fp,
        ];
        if ($isEdit) {
            $record['dl_token'] = (string) ($editRow['dl_token'] ?? $token);
            $record['status'] = (string) ($editRow['status'] ?? 'en_cours');
            $record['created_at'] = (string) ($editRow['created_at'] ?? $record['created_at']);
            $record['edit_token'] = $editTokenView;
            $record['edit_token_exp'] = (int) ($editRow['edit_token_exp'] ?? 0);
            foreach ($editRow as $keepKey => $keepVal) {
                if (strpos((string) $keepKey, 'followup_') === 0) {
                    $record[$keepKey] = $keepVal;
                }
            }
            foreach (array('ack_wa_template', 'ack_wa_status', 'ack_wa_response', 'ack_wa_at', 'ack_wa_message_id', 'ack_wa_error', 'status_at') as $keepKey) {
                if (array_key_exists($keepKey, $editRow)) {
                    $record[$keepKey] = $editRow[$keepKey];
                }
            }
            $oldPl = is_array($editRow['payload'] ?? null) ? $editRow['payload'] : array();
            if (trim((string) ($oldPl['created_at'] ?? '')) !== '') {
                $payload['created_at'] = (string) $oldPl['created_at'];
                $record['payload'] = $payload;
            }
            $filesChanged = array();
            if ($photoPath !== $oldPhoto) {
                $filesChanged[] = 'Photo';
            }
            if ($cvPath !== $oldCv) {
                $filesChanged[] = 'CV';
            }
            if ($piecePath !== $oldPiece) {
                $filesChanged[] = 'Pièce d’identité';
            }
            $changed = pf_jobs_change_labels($oldPl, $payload, $filesChanged);
            if (trim((string) ($record['followup_due_at'] ?? '')) === '') {
                $dueBase = strtotime((string) ($record['created_at'] ?? ''));
                $record['followup_due_at'] = date('c', ($dueBase === false ? time() : $dueBase) + 86400);
            }
            $jsonEdit = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            @file_put_contents(pf_jobs_dir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json', $jsonEdit);
            $oeKeep = preg_replace('/[^A-Z0-9\-]/', '', $offreCode);
            if ($oeKeep !== '') {
                @file_put_contents(pf_jobs_dir() . '/' . $oeKeep . '.json', $jsonEdit);
            }
            if ($changed !== array()) {
                $lis = '';
                foreach ($changed as $part) {
                    $lis .= '<li style="margin:0 0 6px;">' . pf_jobs_h($part) . '</li>';
                }
                $editHtml = '<div style="font-family:Segoe UI,Arial,sans-serif;background:#eef3f8;padding:24px;">'
                    . '<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #dbe4ee;">'
                    . '<div style="background:#0b3d6e;color:#fff;padding:16px 22px;font-weight:800;">Paisible Fly - Agency</div>'
                    . '<div style="padding:22px;color:#0f172a;line-height:1.6;">'
                    . '<p>Bonjour ' . pf_jobs_h($nom) . ',</p>'
                    . '<p>Votre dossier <strong>' . pf_jobs_h($offreCode) . '</strong> a été modifié. Les parties concernées sont :</p>'
                    . '<ul style="padding-left:18px;">' . $lis . '</ul>'
                    . '<p>Les codes <strong>' . pf_jobs_h($offreCode) . '</strong> et <strong>' . pf_jobs_h($code) . '</strong> restent les mêmes. Le PDF du dossier a été mis à jour.</p>'
                    . '</div></div></div>';
                try {
                    $atts = ($pdfPath !== '' && is_file($pdfPath)) ? array($pdfPath) : array();
                    pf_jobs_send_mail($email, $nom, 'Votre dossier ' . $offreCode . ' a été modifié', $editHtml, $atts);
                } catch (Throwable $eEditMail) {
                }
            }
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            header('Location: /jobs-send/?modifier=' . rawurlencode($offreCode) . '&t=' . rawurlencode($editTokenView) . '&saved=1' . ($pfJobsEmbedQuery !== '' ? '&' . $pfJobsEmbedQuery : ''), true, 303);
            exit;
        }
        $dueBase = strtotime((string) ($record['created_at'] ?? ''));
        $record['followup_due_at'] = date('c', ($dueBase === false ? time() : $dueBase) + 86400);
        $jsonBody = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        @file_put_contents(pf_jobs_dir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json', $jsonBody);
        $oeSafe = preg_replace('/[^A-Z0-9\-]/', '', $offreCode);
        if ($oeSafe !== '') {
            @file_put_contents(pf_jobs_dir() . '/' . $oeSafe . '.json', $jsonBody);
        }

        $table = '';
        foreach ($rows as $row) {
            if ($row[0] === 'Lettre de motivation') {
                continue;
            }
            $table .= '<tr><td style="padding:7px 10px;border:1px solid #dbe4ee;font-weight:700;width:42%;color:#0b3d6e;">'
                . pf_jobs_h($row[0]) . '</td><td style="padding:7px 10px;border:1px solid #dbe4ee;">'
                . nl2br(pf_jobs_h($row[1])) . '</td></tr>';
        }
        $agencyHtml = pf_jobs_mail_agency($nom, $offreCode, $code, $table, $motivation, $photoPath !== '');
        $clientHtml = pf_jobs_mail_client($nom, $offreCode, $code);
        $agencyTo = pf_jobs_agency_mail();
        $agencySubject = 'Nouveau dépôt Offre d’emploi suivi du code de l’offre ' . $offreCode;
        $clientSubject = 'Accusé de reception dossier ' . $offreCode;
        $agencyAtts = array_values(array_filter([$pdfPath, $cvPath]));
        $clientAtts = ($pdfPath !== '' && is_file($pdfPath)) ? [$pdfPath] : [];

        $_SESSION['pf_job_merci'] = [
            'code' => $code,
            'offre' => $offreCode,
            'nom' => $nom,
            'token' => $token,
        ];
        unset($_SESSION['pf_job_code'], $_SESSION['pf_job_offre']);
        if (function_exists('session_write_close')) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Location: /jobs-send/?merci=1' . ($pfJobsEmbedQuery !== '' ? '&' . $pfJobsEmbedQuery : ''), true, 303);
        header('Content-Length: 0');
        header('Connection: close');
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } else {
            @flush();
        }
        @ignore_user_abort(true);
        @set_time_limit(45);

        try {
            pf_jobs_send_mail($agencyTo, 'Paisible Fly Recrutement', $agencySubject, $agencyHtml, $agencyAtts, $email, $nom);
        } catch (Throwable $eMailA) {
        }
        try {
            pf_jobs_send_mail($email, $nom, $clientSubject, $clientHtml, $clientAtts);
        } catch (Throwable $eMailC) {
        }

        $waAck = array('ok' => false);
        try {
            require_once __DIR__ . '/includes/PfJobsFollowup.php';
            if (class_exists('PfJobsFollowup', false)) {
                $waTo = trim((string) $whatsapp) !== '' ? $whatsapp : $tel;
                $waAck = PfJobsFollowup::sendReceiptAck($waTo, $nom, $offreCode);
                if (empty($waAck['ok']) && $tel !== '' && $waTo !== $tel) {
                    $waAck = PfJobsFollowup::sendReceiptAck($tel, $nom, $offreCode);
                }
            } else {
                $waAck = array('ok' => false, 'error' => 'PfJobsFollowup absent');
            }
        } catch (Throwable $eWaAck) {
            $waAck = array('ok' => false, 'error' => $eWaAck->getMessage());
        }
        $record['ack_wa_template'] = 'accuser_reception';
        $record['ack_wa_status'] = !empty($waAck['ok']) ? 'sent' : 'failed';
        $record['ack_wa_response'] = $waAck;
        if (!empty($waAck['ok'])) {
            $record['ack_wa_at'] = date('c');
            $record['ack_wa_message_id'] = (string) ($waAck['message_id'] ?? '');
            unset($record['ack_wa_error']);
        } else {
            $record['ack_wa_error'] = (string) ($waAck['error'] ?? 'envoi_echoue');
        }
        $jsonBody = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        @file_put_contents(pf_jobs_dir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json', $jsonBody);
        if ($oeSafe !== '') {
            @file_put_contents(pf_jobs_dir() . '/' . $oeSafe . '.json', $jsonBody);
        }

        exit;
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$merci = false;
$merciCode = '';
$merciOffre = '';
$merciPdf = '';
if (isset($_GET['merci']) && is_array($_SESSION['pf_job_merci'] ?? null)) {
    $merci = true;
    $merciCode = (string) $_SESSION['pf_job_merci']['code'];
    $merciOffre = pf_jobs_norm_offre((string) ($_SESSION['pf_job_merci']['offre'] ?? ''));
    $tok = (string) $_SESSION['pf_job_merci']['token'];
    $pdfKey = $merciOffre !== '' ? $merciOffre : $merciCode;
    $merciPdf = '/jobs-send/?pdf=' . rawurlencode($pdfKey) . '&t=' . rawurlencode($tok);
}

if (isset($_GET['nouveau'])) {
    unset($_SESSION['pf_job_merci'], $_SESSION['pf_job_code'], $_SESSION['pf_job_offre']);
}
if (!is_array($editRow) && !isset($_GET['merci'])) {
    $givenCode = strtoupper(trim((string) ($_GET['code'] ?? '')));
    if (preg_match('/^AT-\d{3}-\d{3}$/', $givenCode) && !pf_jobs_code_exists($givenCode)) {
        $_SESSION['pf_job_code'] = $givenCode;
        $pfJobsSharedCode = $givenCode;
    }
}
if (empty($_SESSION['pf_job_csrf'])) {
    $_SESSION['pf_job_csrf'] = bin2hex(random_bytes(16));
}
if (is_array($editRow)) {
    $eplShow = is_array($editRow['payload'] ?? null) ? $editRow['payload'] : array();
    $codeAffiche = strtoupper((string) ($editRow['code'] ?? $eplShow['code'] ?? ''));
    $offreAffiche = pf_jobs_norm_offre((string) ($editRow['offre_code'] ?? $eplShow['offre_code'] ?? ''));
} else {
    $codeAffiche = $merci ? $merciCode : pf_jobs_ensure_code();
    $offreAffiche = $merci && $merciOffre !== '' ? $merciOffre : pf_jobs_offer_code();
}
if ($pfJobsSharedCode === '' && (string) ($_POST['shared_code'] ?? '') === '1') {
    $postedShared = strtoupper(trim((string) ($_POST['code'] ?? '')));
    if (preg_match('/^AT-\d{3}-\d{3}$/', $postedShared)) {
        $pfJobsSharedCode = $postedShared;
    }
}
$csrf = (string) $_SESSION['pf_job_csrf'];
if (is_file(__DIR__ . '/includes/pf-loader.php')) {
    require_once __DIR__ . '/includes/pf-loader.php';
}
?>
<!DOCTYPE html>
<html lang="fr"<?php echo $pfJobsEmbed ? ' class="is-work-embed"' : ''; ?>>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Offres d’emploi — Paisible Fly</title>
  <meta name="description" content="Postulez comme Agent de Terrain chez Paisible Fly. Formulaire de candidature en ligne, code de suivi et confirmation par e-mail.">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="Paisible Fly">
  <meta property="og:title" content="Offres d’emploi — Paisible Fly">
  <meta property="og:description" content="Postulez comme Agent de Terrain chez Paisible Fly. Formulaire de candidature en ligne, code de suivi et confirmation par e-mail.">
  <meta property="og:url" content="https://paisiblefly.com/from-jobs">
  <meta property="og:image" content="https://paisiblefly.com/from-jobs-og.jpg">
  <meta property="og:image:secure_url" content="https://paisiblefly.com/from-jobs-og.jpg">
  <meta property="og:image:type" content="image/jpeg">
  <meta property="og:image:width" content="735">
  <meta property="og:image:height" content="561">
  <meta property="og:image:alt" content="Offres d’emploi Paisible Fly">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="Offres d’emploi — Paisible Fly">
  <meta name="twitter:description" content="Postulez comme Agent de Terrain chez Paisible Fly. Formulaire de candidature en ligne, code de suivi et confirmation par e-mail.">
  <meta name="twitter:image" content="https://paisiblefly.com/from-jobs-og.jpg">
  <link rel="image_src" href="https://paisiblefly.com/from-jobs-og.jpg">
  <link rel="canonical" href="https://paisiblefly.com/from-jobs">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <style>
    :root {
      --navy:#0b3d6e; --red:#c1121f; --red-deep:#9b1c1c; --ink:#1a2332;
      --muted:#5b6b7c; --line:#d7dee8; --paper:#fff; --wash:#f4f7fb;
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; }
    body {
      min-height: 100vh; color: var(--ink);
      font-family: "Plus Jakarta Sans", "Segoe UI", Arial, sans-serif;
      background: radial-gradient(1200px 600px at 50% -10%, #dbe7f5 0%, #eef3f8 42%, #d9e3ee 100%);
    }
    #pf-bg-video {
      position: fixed; inset: 0; width: 100%; height: 100%;
      object-fit: cover; z-index: 0; pointer-events: none;
      background: #0b1c33;
    }
    body::before {
      content: ""; position: fixed; inset: 0; pointer-events: none; z-index: 1;
      background: linear-gradient(180deg, rgba(8,22,44,.42) 0%, rgba(8,22,44,.58) 100%);
    }
    @keyframes pfGlow { from { opacity: .7; } to { opacity: 1; } }
    .sheet {
      position: relative; z-index: 2;
      width: min(860px, calc(100% - 22px));
      margin: 10px auto 56px; background: var(--paper);
      box-shadow: 0 28px 80px rgba(15, 40, 80, .16), 0 2px 0 rgba(193,18,31,.35);
      padding: 0 0 0; overflow: hidden;
      animation: pfSheet .8s cubic-bezier(.2,.8,.2,1) both;
    }
    @keyframes pfSheet {
      from { opacity: 0; transform: translateY(22px) scale(.985); }
      to { opacity: 1; transform: none; }
    }
    @keyframes pfIn {
      from { opacity: 0; transform: translateY(10px); }
      to { opacity: 1; transform: none; }
    }
    .sheet-top {
      padding: 28px 34px 18px;
      background: linear-gradient(180deg, #fff 0%, #fbfdff 100%);
    }
    .head {
      display: grid;
      grid-template-columns: minmax(0,1fr) 112px;
      gap: 16px; align-items: start;
    }
    .brand { display: flex; gap: 14px; align-items: center; min-width: 0; }
    .logo {
      width: 72px; height: 72px; flex: 0 0 72px; border-radius: 50%;
      overflow: hidden; background: #fff;
      box-shadow: 0 8px 22px rgba(11,61,110,.22);
      border: 2px solid #e8eef6;
    }
    .logo img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .brand-txt { min-width: 0; }
    .brand h1 {
      margin: 0; font-family: "Plus Jakarta Sans", "Segoe UI", sans-serif;
      font-size: 1.42rem; color: var(--navy); letter-spacing: .04em; line-height: 1.15;
    }
    .brand p {
      margin: .28rem 0 0; font-size: .72rem; font-weight: 800; color: var(--muted);
      letter-spacing: .16em; text-transform: uppercase;
    }
    .photo-box {
      width: 112px; height: 128px; border: 1.5px dashed #9aa8b8;
      background: repeating-linear-gradient(-45deg, #f8fafc, #f8fafc 8px, #f1f5f9 8px, #f1f5f9 16px);
      position: relative; overflow: hidden; text-align: center;
      display: flex; flex-direction: column; align-items: center; justify-content: center;
      color: #7b8794; font-size: .68rem; font-weight: 800; text-transform: uppercase;
      letter-spacing: .06em; cursor: pointer; transition: border-color .2s, box-shadow .2s;
    }
    .photo-box:hover { border-color: var(--navy); box-shadow: 0 0 0 4px rgba(11,61,110,.08); }
    .photo-box.has-img { border-style: solid; border-color: var(--navy); background: #fff; }
    .photo-box img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .photo-box input {
      position: absolute; left: 0; top: 0; width: 1px; height: 1px;
      opacity: 0; overflow: hidden; pointer-events: none;
    }
    .banner {
      display: flex; justify-content: center; margin: 18px 0 8px;
    }
    .banner span {
      background: linear-gradient(180deg, #d12a36, var(--red-deep));
      color: #fff; font-weight: 800; letter-spacing: .12em; font-size: 1.12rem;
      padding: .72rem 1.7rem; border-radius: 999px;
      box-shadow: 0 10px 22px rgba(193,18,31,.28);
      animation: bannerPulse 1.8s ease-in-out infinite;
    }
    @keyframes bannerPulse {
      0%, 100% { transform: scale(1); box-shadow: 0 10px 22px rgba(193,18,31,.28); }
      50% { transform: scale(1.06); box-shadow: 0 16px 32px rgba(193,18,31,.45); }
    }
    .rule {
      height: 2px; background: linear-gradient(90deg, transparent, var(--navy) 12%, var(--red) 50%, var(--navy) 88%, transparent);
      margin: 10px 0 14px; opacity: .85;
    }
    .meta-row {
      display: flex; align-items: center; gap: 18px; flex-wrap: wrap;
      font-size: 1.02rem; font-weight: 700; color: #000;
    }
    .meta-row input[type=date] {
      border: 0; border-bottom: 1.5px solid #94a3b8; background: transparent;
      padding: .15rem .2rem; font: inherit; color: var(--ink);
    }
    .codes-wrap {
      margin-left: auto; display: flex; flex-wrap: wrap; align-items: stretch; gap: 8px;
      justify-content: flex-end;
    }
    .code-chip {
      display: flex; align-items: center; gap: .45rem;
      font-size: .78rem; letter-spacing: .04em; font-weight: 750;
    }
    .code-chip b {
      color: var(--red-deep); border: 1.5px solid var(--red);
      padding: .2rem .55rem; letter-spacing: .08em; font-size: .95rem;
      background: #fff5f5;
    }
    .code-chip.code-offre {
      font-size: .8rem; font-weight: 800; padding: .2rem .15rem .2rem .45rem;
      background: #fff5f5; border: 1.5px solid var(--red); border-radius: 10px;
      box-shadow: 0 8px 18px rgba(193,18,31,.18);
    }
    .code-chip.code-offre b {
      color: #fff; background: var(--red-deep); border-color: var(--red-deep);
      font-size: 1.08rem; padding: .28rem .7rem; letter-spacing: .1em;
    }
    .field-code-at {
      display: flex; flex-direction: row; flex-wrap: wrap; align-items: center;
      justify-content: flex-start; gap: 10px 12px; grid-column: 1;
    }
    .field-code-at .lab {
      display: inline-block; margin: 0; width: auto; text-align: left;
      font-size: 1.12rem; font-weight: 800; color: #000; letter-spacing: .02em;
    }
    .field-code-at .code-chip {
      margin: 0; width: auto; display: inline-flex;
    }
    .field-code-at .code-chip b {
      font-size: 1.05rem; font-weight: 800;
    }
    .sheet-body { padding: 6px 34px 8px; }
    .sec { margin: 0 0 22px; animation: pfIn .6s ease both; }
    .sec:nth-child(2) { animation-delay: .05s; }
    .sec:nth-child(3) { animation-delay: .1s; }
    .sec:nth-child(4) { animation-delay: .15s; }
    .sec:nth-child(5) { animation-delay: .2s; }
    .sec-h {
      font-family: "Plus Jakarta Sans", "Segoe UI", sans-serif;
      font-size: 1.42rem; font-weight: 800; color: #000;
      letter-spacing: .04em; text-transform: uppercase;
      margin: 0 0 14px; padding-bottom: 8px;
      border-bottom: 1px solid #e5e7eb;
    }
    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 28px; }
    .full { grid-column: 1 / -1; }
    label.lab {
      display: block; font-size: 1.12rem; font-weight: 800; color: #000;
      letter-spacing: .02em; margin-bottom: 6px;
    }
    .uline, input[type=text], input[type=email], input[type=tel], select, textarea {
      width: 100%; border: 0; border-bottom: 1.5px solid #b7c2d0; border-radius: 0;
      padding: .42rem 0 .35rem; font: inherit; color: var(--ink); background: transparent;
      transition: border-color .2s, box-shadow .2s;
    }
    input:focus, select:focus, textarea:focus {
      outline: 0; border-bottom-color: var(--navy);
      box-shadow: 0 6px 14px -10px rgba(11,61,110,.55);
    }
    textarea {
      min-height: 128px; resize: vertical; border: 1.5px solid #d7dee8;
      padding: .65rem .7rem; background: #fbfdff;
    }
    .radios { display: flex; flex-wrap: wrap; gap: .45rem .7rem; padding: .2rem 0 .15rem; }
    .radios label {
      display: inline-flex; align-items: center; gap: .4rem; cursor: pointer;
      font-weight: 700; font-size: .88rem; color: var(--navy);
    }
    .radios input { accent-color: var(--red); width: 1rem; height: 1rem; }
    .q-row {
      display: grid; grid-template-columns: 42px minmax(0,1fr) auto; gap: 12px 14px;
      align-items: center; padding: 14px 16px; margin: 0 0 10px;
      border: 1px solid #e2e8f0; border-radius: 14px; background: #f8fbff;
    }
    .q-n {
      width: 36px; height: 36px; border-radius: 10px; display: grid; place-items: center;
      background: #0b3d6e; color: #fff; font-size: .75rem; font-weight: 800;
    }
    .q-row p { margin: 0; font-size: 1.05rem; font-weight: 700; color: #000; line-height: 1.35; }
    .q-row .radios { gap: .4rem; }
    .q-row .radios label { min-width: 72px; justify-content: center; padding: .45rem .85rem; }
    .q-row .radios label.is-on { background: var(--navy); color: #fff; border-color: var(--navy); }
    .zones { display: flex; flex-wrap: wrap; gap: 8px; padding: 4px 0 2px; }
    .zones label {
      display: flex; align-items: center; gap: 8px; cursor: pointer;
      font-weight: 750; font-size: .88rem; color: var(--navy);
      border: 1px solid #d7dee8; border-radius: 999px; padding: .38rem .85rem;
      background: #fff; transition: .18s ease;
    }
    .zones label:has(input:checked) {
      border-color: var(--navy); background: #eef4ff; box-shadow: 0 0 0 3px rgba(11,61,110,.08);
    }
    .zones input { accent-color: var(--navy); }
    .keep-file{margin:0 0 .35rem;font-size:.78rem;font-weight:700;color:#047857}
    .pf-edit-pop{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;padding:18px;background:rgba(7,16,32,.55);backdrop-filter:blur(4px)}
    .pf-edit-pop.is-on{display:flex}
    .pf-edit-pop-card{width:min(420px,100%);background:#fff;border-radius:18px;padding:1.4rem 1.3rem 1.2rem;text-align:center;box-shadow:0 24px 50px rgba(7,16,32,.28);animation:pfIn .35s ease both}
    .pf-edit-pop-card h3{margin:0 0 .45rem;color:#0b3d6e;font-size:1.25rem}
    .pf-edit-pop-card p{margin:0 0 1rem;color:#334155;font-weight:650;line-height:1.45}
    .pf-edit-ok-btn{display:inline-block;min-width:120px;background:#0b3d6e;color:#fff;text-decoration:none;font-weight:800;border-radius:999px;padding:.7rem 1.4rem}
    .commune-wrap { margin-top: 14px; max-width: 420px; }
    .commune-wrap[hidden] { display: none !important; }
    .file-row {
      display: grid; grid-template-columns: minmax(0, 240px) minmax(0,1fr);
      gap: 10px; align-items: center; margin: 10px 0;
    }
    .file-row input[type=file] { font-size: .82rem; }
    .hint { font-size: .75rem; color: var(--muted); font-weight: 650; }
    .count { text-align: right; font-size: .75rem; color: var(--muted); font-weight: 700; }
    .signs {
      display: grid; grid-template-columns: 1fr 1fr; gap: 28px;
      margin: 22px 0 8px; color: var(--muted); font-size: .8rem; font-weight: 700;
    }
    .signs i {
      display: block; border-bottom: 1.5px solid #94a3b8; height: 28px; margin-bottom: 6px;
      font-style: normal;
    }
    .actions { text-align: center; padding: 8px 34px 28px; }
    .btn-go {
      appearance: none; border: 0; cursor: pointer; color: #fff; font-weight: 800;
      letter-spacing: .04em; font-size: 1.12rem; padding: 1.15rem 1.4rem; border-radius: 14px;
      width: auto; min-width: 220px; max-width: 280px; display: inline-block;
      background: linear-gradient(180deg, #1a5f9e, var(--navy));
      box-shadow: 0 12px 28px rgba(11,61,110,.28);
      transition: transform .15s, filter .15s;
    }
    .btn-go:hover { filter: brightness(1.07); transform: translateY(-1px); }
    .btn-go:disabled { opacity: .7; cursor: wait; transform: none; }
    .btn-go { touch-action: manipulation; -webkit-appearance: none; }
    .sheet-foot {
      position: relative; height: 54px; margin-top: 4px;
      background: linear-gradient(90deg, var(--red) 0 42%, #e5e7eb 42% 100%);
    }
    .sheet-foot::after {
      content: ""; position: absolute; right: 0; bottom: 0;
      border-style: solid; border-width: 0 0 54px 70px;
      border-color: transparent transparent #111827 transparent;
    }
    #pf-load {
      position: fixed; inset: 0; z-index: 90; display: none;
      align-items: center; justify-content: center; flex-direction: column; gap: .9rem;
      background: rgba(8, 22, 44, .55); backdrop-filter: blur(10px);
      color: #fff; text-align: center; font-weight: 800;
    }
    #pf-load.is-on { display: flex; }
    #pf-photo-hint {
      position: fixed; inset: 0; z-index: 95; display: none;
      align-items: center; justify-content: center; padding: 18px;
      background: rgba(8, 22, 44, .62); backdrop-filter: blur(8px);
    }
    #pf-photo-hint.is-on { display: flex; }
    #pf-photo-hint .card {
      width: min(420px, 100%); background: #fff; border-radius: 18px;
      padding: 22px 20px 18px; text-align: center;
      box-shadow: 0 24px 60px rgba(8,22,44,.35);
      font-family: "Plus Jakarta Sans", "Segoe UI", sans-serif;
    }
    #pf-photo-hint img {
      width: min(220px, 70%); aspect-ratio: 3/4; object-fit: cover; object-position: top;
      border-radius: 12px; display: block; margin: 0 auto 14px;
      box-shadow: 0 12px 28px rgba(11,61,110,.22);
    }
    #pf-photo-hint h3 { margin: 0 0 8px; color: var(--navy); font-size: 1.05rem; }
    #pf-photo-hint p { margin: 0 0 16px; color: var(--muted); font-size: .92rem; line-height: 1.45; font-weight: 600; }
    #pf-photo-ok {
      appearance: none; border: 0; width: 100%; cursor: pointer; color: #fff; font-weight: 800;
      font-size: 1rem; padding: .85rem 1rem; border-radius: 12px;
      background: linear-gradient(180deg, #1a5f9e, var(--navy));
      display: block; text-align: center; text-decoration: none;
    }
    #pf-load .orb {
      width: 72px; height: 72px; border-radius: 50%;
      background: radial-gradient(circle at 35% 30%, #fff, #7eb6e6 38%, #0b3d6e 70%);
      box-shadow: 0 0 0 8px rgba(255,255,255,.12), 0 0 48px rgba(126,182,230,.65);
      animation: pfPulse 1.2s ease-in-out infinite;
    }
    #pf-load .bar {
      width: min(240px, 70vw); height: 5px; border-radius: 999px;
      background: rgba(255,255,255,.2); overflow: hidden;
    }
    #pf-load .bar i {
      display: block; height: 100%; width: 0; background: #fff;
      animation: pfBar 2.5s linear forwards;
    }
    <?php if (function_exists('pf_loader_css')) echo pf_loader_css(); ?>
    #pf-load.pf-ld-overlay { display: none; }
    #pf-load.pf-ld-overlay.is-on { display: flex; }
    .merci.is-wait { visibility: hidden; height: 0; overflow: hidden; padding: 0; margin: 0; }
    @keyframes pfPulse {
      0%, 100% { transform: scale(1); filter: brightness(1); }
      50% { transform: scale(1.08); filter: brightness(1.25); }
    }
    @keyframes pfBar { from { width: 0; } to { width: 100%; } }
    .err {
      background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
      padding: 10px 12px; margin: 0 0 14px; font-weight: 700; font-size: .9rem;
    }
    .merci { text-align: center; padding: 22px 22px 24px; animation: pfSheet .6s ease both; }
    .merci-check {
      width: 56px; height: 56px; margin: 0 auto 8px; position: relative;
    }
    .merci-check i {
      position: absolute; inset: -10px; border-radius: 50%;
      border: 2px solid rgba(16,185,129,.28);
      animation: merciRing 1.8s ease-out 1;
    }
    .merci-check svg { width: 56px; height: 56px; display: block; }
    .merci-check .ring { fill: none; stroke: #d1fae5; stroke-width: 3; }
    .merci-check .spin {
      fill: none; stroke: #10b981; stroke-width: 3; stroke-linecap: round;
      stroke-dasharray: 220; stroke-dashoffset: 220;
      animation: merciDraw .9s ease forwards;
    }
    .merci-check .mark {
      fill: none; stroke: #047857; stroke-width: 3.2; stroke-linecap: round; stroke-linejoin: round;
      stroke-dasharray: 40; stroke-dashoffset: 40;
      animation: merciDraw .45s ease .55s forwards;
    }
    @keyframes merciDraw { to { stroke-dashoffset: 0; } }
    @keyframes merciRing {
      from { transform: scale(.7); opacity: .9; }
      to { transform: scale(1.35); opacity: 0; }
    }
    .merci-kicker {
      margin: 0 0 4px; font-size: .65rem; font-weight: 800; letter-spacing: .16em;
      text-transform: uppercase; color: #059669;
    }
    .merci h2 {
      font-family: "Plus Jakarta Sans", "Segoe UI", sans-serif;
      color: var(--navy); margin: 0 0 6px; font-size: 1.15rem; letter-spacing: -.02em;
    }
    .merci-lead { margin: 0 auto 12px; max-width: 400px; color: var(--muted); font-weight: 600; line-height: 1.4; font-size: .82rem; }
    .merci-codes { display: flex; flex-direction: column; gap: 8px; margin: 0 auto 12px; max-width: 280px; width: 100%; }
    .merci-code {
      display: flex; flex-direction: column; align-items: center; gap: 4px;
      margin: 0; padding: 8px 12px;
      border: 1px solid #e2e8f0; border-radius: 12px; background: linear-gradient(180deg, #fff, #f8fafc);
      box-shadow: 0 6px 16px rgba(15,40,80,.06);
    }
    .merci-code span { font-size: .62rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: var(--muted); }
    .merci-code b {
      color: var(--navy); font-size: 1.05rem; letter-spacing: .08em; font-weight: 800;
    }
    .merci-code.merci-offre {
      border: 1.5px solid var(--red); background: linear-gradient(180deg, #fff7f7, #fff);
      box-shadow: 0 8px 18px rgba(193,18,31,.12);
    }
    .merci-code.merci-offre span { color: var(--red-deep); }
    .merci-code.merci-offre b {
      color: var(--red-deep); font-size: 1.05rem; letter-spacing: .08em;
    }
    .merci-copy {
      appearance: none; border: 1px solid #d7dee8; background: #fff; color: var(--navy);
      font-weight: 800; font-size: .68rem; letter-spacing: .04em; cursor: pointer;
      padding: .28rem .7rem; border-radius: 999px; font-family: inherit;
    }
    .merci-copy.is-ok { border-color: #10b981; color: #047857; background: #ecfdf5; }
    .merci-steps {
      list-style: none; margin: 0 auto 14px; padding: 0; max-width: 380px; text-align: left;
    }
    .merci-steps li {
      display: grid; grid-template-columns: 22px 1fr; gap: 8px; align-items: start;
      padding: 6px 0; border-bottom: 1px solid #eef2f6;
      font-size: .78rem; font-weight: 650; color: #243044;
      opacity: 0; transform: translateY(8px);
      animation: pfIn .5s ease forwards;
    }
    .merci-steps li:nth-child(1) { animation-delay: .15s; }
    .merci-steps li:nth-child(2) { animation-delay: .3s; }
    .merci-steps li:nth-child(3) { animation-delay: .45s; }
    .merci-steps li:last-child { border-bottom: 0; }
    .merci-steps b {
      width: 22px; height: 22px; border-radius: 50%; display: grid; place-items: center;
      background: #eef4ff; color: var(--navy); font-size: .65rem;
    }
    .merci-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; }
    .merci a {
      display: inline-flex; align-items: center; justify-content: center;
      text-decoration: none; font-weight: 800; padding: .5rem .9rem; border-radius: 999px;
      min-width: 132px; font-size: .82rem;
    }
    .merci .dl { background: var(--navy); color: #fff; box-shadow: 0 10px 22px rgba(11,61,110,.22); }
    .merci .back { background: #e8eef6; color: var(--navy); }
    #wa-alt-wrap { display: none; }
    #wa-alt-wrap.is-on { display: block; }
    #agent-code-wrap { display: none; margin-top: .55rem; }
    #agent-code-wrap.is-on { display: block; }
    .agent-note { margin: 6px 0 0; font-size: .78rem; font-weight: 800; color: #15803d; }
    .wa-consent { grid-column: 1 / -1; margin: 4px 0 8px; }
    .wa-consent .lab { margin-bottom: 8px; }
    .wa-consent-box {
      display: flex; align-items: flex-start; gap: 12px; margin: 0;
      padding: 14px 16px; border: 2px solid var(--navy); border-radius: 14px; background: #eef5ff;
      cursor: pointer; font-weight: 700; color: #0f172a; line-height: 1.4; font-size: .95rem;
    }
    .wa-consent-box input { margin-top: 3px; accent-color: var(--navy); width: 1.15rem; height: 1.15rem; flex-shrink: 0; }
    html, body { height: 100%; }
    body { background: #0b1c33; }
    .field-miss {
      box-shadow: 0 0 0 2px #dc2626, 0 0 0 6px rgba(220,38,38,.16) !important;
      border-radius: 12px;
    }
    .photo-box.field-miss { border-color: #dc2626; border-style: solid; }
    .field-msg {
      display: none; margin: 6px 0 0; color: #dc2626;
      font-size: .78rem; font-weight: 800;
    }
    .field-miss .field-msg, .field-miss + .field-msg { display: block; }
    .win {
      position: relative; z-index: 2;
      width: min(920px, calc(100% - 16px));
      margin: 14px auto 28px;
      border-radius: 18px;
      overflow: hidden;
      background: #fff;
      box-shadow:
        0 0 0 1px rgba(11,61,110,.08),
        0 24px 60px rgba(15, 40, 80, .22);
      animation: pfSheet .75s cubic-bezier(.2,.8,.2,1) both;
    }
    .win-bar {
      display: flex; align-items: center; gap: 12px;
      padding: 10px 16px;
      background: linear-gradient(180deg, #143f6b, #0b3d6e);
      color: #fff;
    }
    .win-dots { display: flex; gap: 6px; }
    .win-dots i {
      width: 10px; height: 10px; border-radius: 50%; display: block;
      box-shadow: inset 0 -1px 1px rgba(0,0,0,.18);
    }
    .win-dots i:nth-child(1) { background: #ff5f57; }
    .win-dots i:nth-child(2) { background: #febc2e; }
    .win-dots i:nth-child(3) { background: #28c840; }
    .win-title {
      flex: 1; text-align: center; font-weight: 800; letter-spacing: .14em;
      font-size: .78rem; text-transform: uppercase; opacity: .95;
    }
    .win-pct {
      font-size: .72rem; font-weight: 800; letter-spacing: .06em;
      background: rgba(255,255,255,.14); padding: .22rem .55rem; border-radius: 999px;
    }
    .win-track { height: 3px; background: #e8eef6; }
    .win-track b {
      display: block; height: 100%; width: 0;
      background: linear-gradient(90deg, var(--red), #f59e0b 55%, #10b981);
      transition: width .35s ease;
    }
    .sheet {
      width: 100%; margin: 0; box-shadow: none; animation: none;
    }
    .radios label {
      border: 1px solid #d7dee8; border-radius: 999px; padding: .32rem .7rem;
      background: #fff; transition: .18s ease;
    }
    .radios label.is-on {
      border-color: var(--navy); background: #eef4ff; color: var(--navy);
      box-shadow: 0 0 0 3px rgba(11,61,110,.08);
    }
    .file-chip {
      margin-top: 4px; font-size: .75rem; font-weight: 700; color: var(--navy);
    }
    .field-ok input, .field-ok select, .field-ok textarea {
      border-bottom-color: #10b981;
    }
    @media (max-width: 760px) {
      .head, .grid-2, .file-row { grid-template-columns: 1fr; }
      .q-row { grid-template-columns: 42px minmax(0,1fr); }
      .q-row .radios { grid-column: 1 / -1; }
      .sheet-top, .sheet-body, .actions { padding-left: 18px; padding-right: 18px; }
      .codes-wrap { margin-left: 0; width: 100%; justify-content: stretch; }
      .code-chip { width: 100%; justify-content: space-between; }
      .code-chip.code-offre b { font-size: 1.02rem; }
      .field-code-at { align-items: center; }
      .photo-box { justify-self: end; }
      .win { margin: 8px auto 16px; border-radius: 12px; }
    .btn-go { width: 100%; max-width: none; min-width: 0; }
    .actions { padding-bottom: calc(28px + env(safe-area-inset-bottom, 0px)); }
    }
    body.is-work-embed .pf-share{position:fixed;z-index:90;top:max(12px, env(safe-area-inset-top));right:max(12px, env(safe-area-inset-right));display:flex;flex-direction:column;align-items:flex-end;gap:8px}
    body.is-work-embed .pf-share-btn{width:54px;height:54px;border:0;border-radius:50%;background:linear-gradient(180deg,#ff4d4d,#e10600);color:#fff;display:grid;place-items:center;cursor:pointer;box-shadow:0 10px 22px rgba(225,6,0,.35);animation:pfSharePulse 1.8s ease-in-out infinite}
    body.is-work-embed .pf-share-btn i{font-size:1.15rem}
    body.is-work-embed .pf-share-btn span{position:absolute;top:58px;right:0;font-size:.68rem;font-weight:800;color:#e10600;letter-spacing:.02em}
    body.is-work-embed .pf-share-menu{min-width:196px;margin-top:18px;padding:8px;border:0;border-radius:16px;background:#fff;box-shadow:0 18px 40px rgba(15,23,42,.18);display:flex;flex-direction:column;gap:4px;transform-origin:top right;animation:pfShareIn .28s cubic-bezier(.2,.8,.2,1)}
    body.is-work-embed .pf-share-menu[hidden]{display:none}
    body.is-work-embed .pf-share-menu button{display:flex;align-items:center;gap:10px;width:100%;border:0;background:transparent;border-radius:12px;padding:10px 12px;font:inherit;font-weight:750;color:#0f172a;cursor:pointer;text-align:left}
    body.is-work-embed .pf-share-menu button:hover{background:#f8fafc}
    body.is-work-embed .pf-share-menu i{width:18px;text-align:center}
    body.is-work-embed .pf-share-toast{position:fixed;left:50%;bottom:max(24px, env(safe-area-inset-bottom));transform:translateX(-50%);background:#0b3d6e;color:#fff;border-radius:999px;padding:10px 16px;font-size:.86rem;font-weight:700;z-index:91}
    body.is-work-embed .pf-share-toast[hidden]{display:none}
    @keyframes pfSharePulse{0%,100%{transform:translateY(0) scale(1)}50%{transform:translateY(-3px) scale(1.06)}}
    @keyframes pfShareIn{from{opacity:0;transform:translateY(-8px) scale(.94)}to{opacity:1;transform:none}}
    @media (min-width:901px){
      body.is-work-embed .pf-share{right:2px;top:8px}
      body.is-work-embed .pf-share-btn{width:auto;height:34px;border-radius:999px;padding:0 11px 0 9px;display:inline-flex;align-items:center;gap:6px;grid-template-columns:none}
      body.is-work-embed .pf-share-btn i{font-size:.85rem}
      body.is-work-embed .pf-share-btn span{position:static;color:#fff;font-size:.78rem}
      body.is-work-embed .pf-share-menu{margin-top:0}
    }
    @media (max-width:900px){
      body.is-work-embed .pf-share{top:16px;right:12px}
      body.is-work-embed .pf-share-btn{width:auto;height:42px;border-radius:999px;padding:0 14px 0 12px;display:inline-flex;align-items:center;gap:6px;background:#fff;color:#e10600;box-shadow:0 8px 20px rgba(15,23,42,.28);animation:none}
      body.is-work-embed .pf-share-btn i{font-size:.95rem;color:#e10600}
      body.is-work-embed .pf-share-btn span{position:static;color:#e10600;font-size:.84rem}
      body.is-work-embed .pf-share-menu{margin-top:0}
    }
    html.is-work-embed,
    html.is-work-embed body {
      background: transparent !important;
      background-image: none !important;
      color-scheme: normal;
    }
    html.is-work-embed body::before,
    html.is-work-embed #pf-bg-video { display: none !important; }
    html.is-work-embed .win { margin: 8px auto 20px; }
    body.is-work-embed select[data-locked],
    body.is-work-embed input[data-locked],
    select[data-locked],
    input[data-locked] { pointer-events: none; background: #f8fafc; }
  </style>
</head>
<body<?php echo $pfJobsEmbed ? ' class="is-work-embed"' : ''; ?>>
  <?php if ($pfJobsShareOn): ?>
  <div class="pf-share">
    <button type="button" class="pf-share-btn" id="pfShareBtn" aria-expanded="false" aria-haspopup="true" aria-label="Partager">
      <i class="fa-solid fa-share" aria-hidden="true"></i>
      <span>Partage</span>
    </button>
    <div class="pf-share-menu" id="pfShareMenu" hidden>
      <button type="button" data-share="whatsapp"><i class="fa-brands fa-whatsapp" style="color:#25d366"></i> WhatsApp</button>
      <button type="button" data-share="instagram"><i class="fa-brands fa-instagram" style="color:#e1306c"></i> Instagram</button>
      <button type="button" data-share="copy"><i class="fa-solid fa-link" style="color:#2563eb"></i> Copier le lien</button>
    </div>
  </div>
  <p class="pf-share-toast" id="pfShareToast" hidden>Lien copié</p>
  <?php endif; ?>
  <?php if (!$pfJobsEmbed): ?>
  <video id="pf-bg-video" autoplay muted loop playsinline preload="auto">
    <source src="https://paisiblefly.com/jobs.mp4" type="video/mp4">
    <source src="https://paisiblefly.com/jobs" type="video/mp4">
  </video>
  <?php endif; ?>
  <script>
  (function () {
    var v = document.getElementById('pf-bg-video');
    if (!v) return;
    v.muted = true;
    v.defaultMuted = true;
    v.playsInline = true;
    function startBg() {
      var p = v.play();
      if (p && p.catch) p.catch(function () {});
    }
    if (v.readyState >= 2) startBg();
    else v.addEventListener('canplay', startBg);
    startBg();
  })();
  </script>
  <div class="win" id="pf-win">
    <div class="win-bar">
      <span class="win-dots" aria-hidden="true"><i></i><i></i><i></i></span>
      <span class="win-title">Offre d’emploi · Agent de terrain</span>
      <span class="win-pct" id="win-pct">0%</span>
    </div>
    <div class="win-track" aria-hidden="true"><b id="win-bar"></b></div>
  <div class="sheet">
    <?php if ($merci): ?>
      <div class="merci" id="pf-merci">
        <div class="merci-check" aria-hidden="true">
          <i></i>
          <svg viewBox="0 0 84 84">
            <circle class="ring" cx="42" cy="42" r="35"></circle>
            <circle class="spin" cx="42" cy="42" r="35"></circle>
            <path class="mark" d="M28 43 l10 10 18-20"></path>
          </svg>
        </div>
        <p class="merci-kicker">Dossier reçu</p>
        <h2>Candidature envoyée</h2>
        <p class="merci-lead">Dossier transmis à Paisible Fly - Agency. Conservez le <strong>code de l’offre</strong> pour le suivi.</p>
        <div class="merci-codes">
          <div class="merci-code merci-offre">
            <span>Code de l’offre</span>
            <b id="merci-offre"><?php echo pf_jobs_h($offreAffiche); ?></b>
            <button type="button" class="merci-copy" id="merci-copy-offre">Copier le code de l’offre</button>
          </div>
        </div>
        <ol class="merci-steps">
          <li><b>1</b><span>Un e-mail d’accusé de réception vous a été envoyé.</span></li>
          <li><b>2</b><span>Traitement de votre dossier sous <strong>24 heures</strong>.</span></li>
          <li><b>3</b><span>Vous recevrez ensuite la notification de la décision.</span></li>
        </ol>
        <div class="merci-actions">
          <a class="dl" id="btn-pdf" href="<?php echo pf_jobs_h($merciPdf); ?>" target="_blank" rel="noopener">Télécharger le PDF</a>
          <a class="back" id="btn-retour" href="/jobs-send/?nouveau=1<?php echo $pfJobsEmbedQuery !== '' ? '&amp;' . pf_jobs_h($pfJobsEmbedQuery) : ''; ?>">Retour</a>
        </div>
      </div>
      <div class="sheet-foot" aria-hidden="true"></div>
    <?php else: ?>
    <form method="post" action="/jobs-send/<?php
      $pfJobsActionQs = $pfJobsEmbedQuery;
      if ($pfJobsAgent !== '' && strpos($pfJobsActionQs, 'agent=') === false) {
          $pfJobsActionQs .= ($pfJobsActionQs !== '' ? '&' : '') . 'agent=' . rawurlencode($pfJobsAgent);
      }
      echo $pfJobsActionQs !== '' ? '?' . pf_jobs_h($pfJobsActionQs) : '';
    ?>" enctype="multipart/form-data" id="job-form" novalidate>
      <input type="hidden" name="pf_jobs_form" value="1">
      <?php if ($pfJobsEmbed): ?>
      <input type="hidden" name="embed" value="work">
      <?php endif; ?>
      <?php if ($pfJobsAgent !== ''): ?>
      <input type="hidden" name="work_agent" value="<?php echo pf_jobs_h($pfJobsAgent); ?>">
      <?php endif; ?>
      <input type="hidden" name="csrf" value="<?php echo pf_jobs_h($csrf); ?>">
      <input type="hidden" name="code" value="<?php echo pf_jobs_h($codeAffiche); ?>">
      <?php if ($pfJobsSharedCode !== ''): ?>
      <input type="hidden" name="shared_code" value="1">
      <?php endif; ?>
      <input type="hidden" name="offre_code" value="<?php echo pf_jobs_h($offreAffiche); ?>">
      <?php if (is_array($editRow)): ?>
      <input type="hidden" name="modifier" value="<?php echo pf_jobs_h($offreAffiche); ?>">
      <input type="hidden" name="edit_token" value="<?php echo pf_jobs_h($editTokenView); ?>">
      <?php endif; ?>
      <div class="sheet-top">
        <header class="head">
          <div class="brand">
            <div class="logo"><img src="https://paisiblefly.com/logo.jpg" alt="Paisible Fly - Agency"></div>
            <div class="brand-txt">
              <h1>PAISIBLE FLY - AGENCY</h1>
              <p>Toujours à quel que soit la destination</p>
            </div>
          </div>
          <div class="photo-box<?php echo (is_array($editRow) && is_file((string) ($editRow['photo_path'] ?? ''))) ? ' has-img' : ''; ?>" id="photo-box" role="button" tabindex="0">
            Photo
            <img id="photo-preview" alt=""<?php
              if (is_array($editRow) && is_file((string) ($editRow['photo_path'] ?? ''))) {
                  $photoSrc = '/jobs-send/?modifier=' . rawurlencode($offreAffiche) . '&t=' . rawurlencode($editTokenView) . '&photo=1';
                  echo ' src="' . pf_jobs_h($photoSrc) . '"';
              } else {
                  echo ' hidden';
              }
            ?>>
            <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,image/*"<?php echo (is_array($editRow) && is_file((string) ($editRow['photo_path'] ?? ''))) ? ' data-keep="1"' : ' required'; ?>>
          </div>
        </header>
        <div class="banner"><span><?php echo is_array($editRow) ? 'MODIFICATION DOSSIER ' . pf_jobs_h($offreAffiche) : 'DEPOT CANDIDATURE'; ?></span></div>
        <?php if (is_array($editRow) && $editSaved): ?>
        <div id="pf-edit-ok" class="pf-edit-pop is-on" role="dialog" aria-modal="true" aria-labelledby="pf-edit-ok-title">
          <div class="pf-edit-pop-card">
            <h3 id="pf-edit-ok-title">Enregistrement réussi</h3>
            <p>Merci. Les modifications du dossier <strong><?php echo pf_jobs_h($offreAffiche); ?></strong> ont bien été enregistrées.</p>
            <a class="pf-edit-ok-btn" href="https://admin.paisiblefly.com/offre-emploi.php?dossier=<?php echo rawurlencode($offreAffiche); ?>">OK</a>
          </div>
        </div>
        <?php endif; ?>
        <div class="rule"></div>
        <div class="meta-row">
          <label>Date :
            <input type="date" name="date_candidature" value="<?php echo pf_jobs_h((string) ($_POST['date_candidature'] ?? $today)); ?>" required>
          </label>
          <div class="codes-wrap">
            <span class="code-chip code-offre">Code de l’offre <b><?php echo pf_jobs_h($offreAffiche); ?></b></span>
            <?php if ($pfJobsAgent !== ''): ?>
            <span class="code-chip">Parrain <b><?php echo pf_jobs_h($pfJobsAgent); ?></b></span>
            <?php endif; ?>
            <?php if ($pfJobsSharedCode !== ''): ?>
            <span class="code-chip">Code agent <b><?php echo pf_jobs_h($pfJobsSharedCode); ?></b></span>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="sheet-body">
      <?php if ($err !== ''): ?>
        <div class="err"><?php echo pf_jobs_h($err); ?></div>
      <?php endif; ?>

      <section class="sec">
        <h2 class="sec-h">Informations personnelles</h2>
        <div class="grid-2">
          <div class="full">
            <label class="lab" for="nom_complet">Nom complet</label>
            <input type="text" id="nom_complet" name="nom_complet" required placeholder="Nom et prénom" maxlength="120"
                   value="<?php echo pf_jobs_h((string) ($_POST['nom_complet'] ?? '')); ?>">
          </div>
          <div>
            <label class="lab" for="telephone">Téléphone</label>
            <input type="tel" id="telephone" name="telephone" required placeholder="+243 8XX XXX XXX" maxlength="20" inputmode="tel" autocomplete="tel"
                   value="<?php echo pf_jobs_h((string) ($_POST['telephone'] ?? '')); ?>">
          </div>
          <div>
            <label class="lab" for="email">Email</label>
            <input type="email" id="email" name="email" required placeholder="vous@email.com" maxlength="160"
                   value="<?php echo pf_jobs_h((string) ($_POST['email'] ?? '')); ?>">
          </div>
          <div class="full">
            <label class="lab" for="adresse">Adresse actuelle</label>
            <input type="text" id="adresse" name="adresse" required placeholder="Avenue, quartier, commune" maxlength="220"
                   value="<?php echo pf_jobs_h((string) ($_POST['adresse'] ?? '')); ?>">
          </div>
          <div>
            <label class="lab">WhatsApp identique au téléphone ?</label>
            <div class="radios">
              <label><input type="radio" name="wa_same" value="Oui" required<?php echo (($_POST['wa_same'] ?? '') === 'Oui') ? ' checked' : ''; ?>> Oui</label>
              <label><input type="radio" name="wa_same" value="Non"<?php echo (($_POST['wa_same'] ?? '') === 'Non') ? ' checked' : ''; ?>> Non</label>
            </div>
          </div>
          <div>
            <label class="lab" for="age">Date of birth / Âge</label>
            <select id="age" name="age" required>
              <option value="">— Choisir —</option>
              <?php for ($a = 17; $a <= 30; $a++): ?>
                <option value="<?php echo $a; ?>"<?php echo ((string) ($_POST['age'] ?? '') === (string) $a) ? ' selected' : ''; ?>><?php echo $a; ?> ans</option>
              <?php endfor; ?>
            </select>
          </div>
          <div id="wa-alt-wrap" class="full">
            <label class="lab" for="wa_alt">Numéro WhatsApp</label>
            <input type="tel" id="wa_alt" name="wa_alt" placeholder="+1 …" maxlength="30"
                   value="<?php echo pf_jobs_h((string) ($_POST['wa_alt'] ?? '')); ?>">
          </div>
          <div>
            <label class="lab" for="etudes">Niveau d’études</label>
            <select id="etudes" name="etudes" required>
              <option value="">— Choisir —</option>
              <?php
              $niv = ['Diplôme d’Etat (D6)', 'Gradué(e)', 'Licencié(e)'];
              foreach ($niv as $n) {
                  $sel = (($_POST['etudes'] ?? '') === $n) ? ' selected' : '';
                  echo '<option value="' . pf_jobs_h($n) . '"' . $sel . '>' . pf_jobs_h($n) . '</option>';
              }
              ?>
            </select>
          </div>
          <div>
            <label class="lab" for="genre">Genre</label>
            <select id="genre" name="genre" required>
              <option value="">— Choisir —</option>
              <?php foreach (['Homme', 'Femme'] as $g): ?>
                <option value="<?php echo pf_jobs_h($g); ?>"<?php echo ((string) ($_POST['genre'] ?? '') === $g) ? ' selected' : ''; ?>><?php echo pf_jobs_h($g); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php if ($pfJobsAgent !== ''): ?>
          <input type="hidden" name="parrain" value="Un Agent">
          <input type="hidden" name="code_agent" value="<?php echo pf_jobs_h($pfJobsAgent); ?>">
          <?php else: ?>
          <input type="hidden" name="parrain" value="Personne">
          <?php endif; ?>
        </div>
      </section>

      <section class="sec">
        <h2 class="sec-h">Coordonnées · Capacités</h2>
        <div>
          <?php
          $qs = [
              'q_agent' => 'Êtes-vous capable de travailler comme agent de terrain ?',
              'q_marketing' => 'Avez-vous l’expérience d’un marketing ambulant ou relationnel ?',
              'q_avant' => 'Avez-vous déjà travaillé dans ces activités auparavant ?',
              'q_pression' => 'Pouvez-vous travailler sous pression et promouvoir nos offres ?',
              'q_dispo' => 'Êtes-vous disponible toute la journée / aux heures de service ?',
          ];
          $qn = 0;
          foreach ($qs as $name => $label) {
              $qn++;
              $cur = (string) ($_POST[$name] ?? '');
              echo '<div class="q-row"><span class="q-n">' . sprintf('%02d', $qn) . '</span><p>' . pf_jobs_h($label) . '</p><div class="radios">';
              echo '<label><input type="radio" name="' . pf_jobs_h($name) . '" value="Oui" required' . ($cur === 'Oui' ? ' checked' : '') . '> Oui</label>';
              echo '<label><input type="radio" name="' . pf_jobs_h($name) . '" value="Non"' . ($cur === 'Non' ? ' checked' : '') . '> Non</label>';
              echo '</div></div>';
          }
          ?>
        </div>
      </section>

      <section class="sec">
        <h2 class="sec-h">CHOISI VOTRE SECTEUR</h2>
        <div class="zones">
            <?php
            $postedZ = $_POST['zones'] ?? [];
            if (!is_array($postedZ)) {
                $postedZ = trim((string) $postedZ) !== '' ? [trim((string) $postedZ)] : [];
            }
            foreach (['Tshangu', 'Mont-Amba', 'Lukunga', 'Funa'] as $z) {
                $ck = in_array($z, $postedZ, true) ? ' checked' : '';
                echo '<label><input type="radio" name="zones" value="' . pf_jobs_h($z) . '"' . $ck . '> ' . pf_jobs_h($z) . '</label>';
            }
            ?>
        </div>
        <div class="commune-wrap" id="commune-wrap" hidden>
          <label class="lab" for="commune">Votre commune</label>
          <select id="commune" name="commune">
            <option value="">— Choisir votre commune —</option>
          </select>
        </div>
      </section>

      <section class="sec">
        <h2 class="sec-h">Documents &amp; lettre de motivation</h2>
        <div class="file-row">
          <label class="lab" for="cv">CV (PDF)</label>
          <?php if (is_array($editRow) && is_file((string) ($editRow['cv_path'] ?? ''))): ?>
          <p class="keep-file">CV déjà enregistré. Laissez vide pour le conserver.</p>
          <?php endif; ?>
          <input type="file" id="cv" name="cv" accept="application/pdf,.pdf"<?php echo (is_array($editRow) && is_file((string) ($editRow['cv_path'] ?? ''))) ? ' data-keep="1"' : ' required'; ?>>
        </div>
        <div class="file-row">
          <label class="lab" for="piece">Pièce d’identité</label>
          <?php if (is_array($editRow) && is_file((string) ($editRow['piece_path'] ?? ''))): ?>
          <p class="keep-file">Pièce d’identité déjà enregistrée. Laissez vide pour la conserver.</p>
          <?php endif; ?>
          <input type="file" id="piece" name="piece" accept=".jpg,.jpeg,.png,.webp,.pdf,application/pdf,image/*"<?php echo (is_array($editRow) && is_file((string) ($editRow['piece_path'] ?? ''))) ? ' data-keep="1"' : ' required'; ?>>
        </div>
        <label class="lab" for="motivation">Lettre de motivation</label>
        <textarea id="motivation" name="motivation" maxlength="15000" required placeholder="Écrivez ici votre lettre de motivation…"><?php echo pf_jobs_h((string) ($_POST['motivation'] ?? '')); ?></textarea>
        <div class="count"><span id="mot-count">0</span> / 15 000</div>
        <div class="wa-consent">
          <label class="lab" for="suivi_ok">Suivi de candidature (obligatoire)</label>
          <label class="wa-consent-box">
            <input type="checkbox" id="suivi_ok" name="suivi_ok" value="1" required
              <?php echo !empty($_POST['suivi_ok']) ? ' checked' : ''; ?>>
            <span>Oui, envoyez-moi le suivi de dossier par message (convocation et statut).</span>
          </label>
        </div>
      </section>
      </div>
      <div class="actions">
        <button type="submit" class="btn-go"><?php echo is_array($editRow) ? 'Enregistrer les modifications' : 'Postulez Maintenant'; ?></button>
      </div>
      <div class="sheet-foot" aria-hidden="true"></div>
    </form>
    <?php endif; ?>
  </div>
  </div>
  <div id="pf-photo-hint" role="dialog" aria-modal="true" aria-labelledby="pf-photo-title">
    <div class="card">
      <img src="/photo-passeport-exemple.jpg" alt="Exemple de photo format passeport">
      <h3 id="pf-photo-title">Photo format passeport</h3>
      <p>Votre photo doit être identique à une photo d’identité / passeport : visage de face, fond clair, épaules visibles, sans lunettes de soleil ni filtre.</p>
      <label for="photo" id="pf-photo-ok">Ok</label>
    </div>
  </div>
  <?php
    if (function_exists('pf_loader_markup')) {
        $ld = pf_loader_markup(array('id' => 'pf-load', 'text' => 'Envoi de votre dossier…'));
        if ($merci) {
            $ld = str_replace('class="pf-ld-overlay"', 'class="pf-ld-overlay is-on"', $ld);
        }
        echo $ld;
    } else {
        echo '<div id="pf-load" aria-live="polite"><div class="orb" aria-hidden="true"></div><div>Envoi de votre dossier…</div><div class="bar"><i></i></div></div>';
    }
  ?>
  <script>
  (function () {
    try {
      if (window.top !== window.self) {
        var alone = '/from-jobs.php' + (window.location.search || '');
        var topPath = String(window.top.location.pathname || '');
        if (topPath.indexOf('from-jobs.php') === -1) window.top.location.replace(alone);
      }
    } catch (e) {}
    var merci = document.getElementById('pf-merci');
    if (merci) {
      var loadMerci = document.getElementById('pf-load');
      if (loadMerci) loadMerci.classList.remove('is-on');
      merci.classList.remove('is-wait');
      var barDone = document.getElementById('win-bar');
      var pctDone = document.getElementById('win-pct');
      if (barDone) barDone.style.width = '100%';
      if (pctDone) pctDone.textContent = '100%';
      function bindCopy(btnId, codeId, label) {
        var copyBtn = document.getElementById(btnId);
        var codeEl = document.getElementById(codeId);
        if (!copyBtn || !codeEl) return;
        copyBtn.addEventListener('click', function () {
          var txt = (codeEl.textContent || '').trim();
          function ok() {
            copyBtn.textContent = 'Code copié';
            copyBtn.classList.add('is-ok');
            setTimeout(function () {
              copyBtn.textContent = label;
              copyBtn.classList.remove('is-ok');
            }, 2200);
          }
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(txt).then(ok).catch(function () {
              window.prompt('Copiez ce code :', txt);
            });
          } else {
            window.prompt('Copiez ce code :', txt);
          }
        });
      }
      bindCopy('merci-copy-offre', 'merci-offre', 'Copier le code de l’offre');
      var backBtn = document.getElementById('btn-retour');
      if (backBtn) {
        backBtn.addEventListener('click', function (e) {
          e.preventDefault();
          var url = '/jobs-send/?nouveau=1<?php echo $pfJobsEmbedQuery !== '' ? '&' . $pfJobsEmbedQuery : ''; ?>';
          try {
            if (<?php echo $pfJobsEmbed ? 'false' : 'true'; ?> && window.top && window.top !== window) window.top.location.replace(url);
            else window.location.replace(url);
          } catch (errGo) {
            window.location.replace(url);
          }
        });
      }
    }
    var photo = document.getElementById('photo');
    var preview = document.getElementById('photo-preview');
    var box = document.getElementById('photo-box');
    var hint = document.getElementById('pf-photo-hint');
    var hintOk = document.getElementById('pf-photo-ok');
    function openPhotoHint() {
      if (hint) hint.classList.add('is-on');
    }
    function closePhotoHint() {
      if (hint) hint.classList.remove('is-on');
    }
    if (photo) {
      photo.addEventListener('click', function (e) { e.stopPropagation(); });
    }
    if (box) {
      box.addEventListener('click', function (e) {
        if (photo && (e.target === photo || photo.contains(e.target))) return;
        e.preventDefault();
        e.stopPropagation();
        openPhotoHint();
      });
      box.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openPhotoHint(); }
      });
    }
    if (hintOk) {
      hintOk.addEventListener('click', function () {
        setTimeout(closePhotoHint, 50);
      });
    }
    if (photo && preview) {
      photo.addEventListener('change', function () {
        closePhotoHint();
        var f = photo.files && photo.files[0];
        if (!f) { preview.hidden = true; preview.removeAttribute('src'); if (box) box.classList.remove('has-img'); return; }
        preview.src = URL.createObjectURL(f);
        preview.hidden = false;
        if (box) box.classList.add('has-img');
        if (typeof tick === 'function') tick();
      });
    }
    var waRadios = document.querySelectorAll('input[name="wa_same"]');
    var wrap = document.getElementById('wa-alt-wrap');
    var alt = document.getElementById('wa_alt');
    function syncWa() {
      var on = false;
      waRadios.forEach(function (r) { if (r.checked && r.value === 'Non') on = true; });
      if (wrap) wrap.classList.toggle('is-on', !!on);
      if (alt) alt.required = !!on;
      tick();
    }
    waRadios.forEach(function (r) { r.addEventListener('change', syncWa); });
    syncWa();
    var parrainSel = document.getElementById('parrain');
    var agentWrap = document.getElementById('agent-code-wrap');
    var agentCode = document.getElementById('code_agent');
    function syncParrain() {
      var on = !!(parrainSel && parrainSel.value === 'Un Agent');
      if (agentWrap) agentWrap.classList.toggle('is-on', on);
      if (agentCode) {
        agentCode.required = on;
        if (!on) {
          agentCode.value = '';
          agentCheck.code = '';
          agentCheck.ok = false;
          agentCheck.message = '';
          clearAgentNote();
        }
      }
    }
    var agentCheck = { code: '', ok: false, message: '' };
    function pfFormatAgentCode(raw) {
      var clean = String(raw || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
      if (!clean || clean.charAt(0) !== 'A') return '';
      var prefix = 'A';
      var rest = clean.slice(1);
      if (rest.charAt(0) === 'T' || rest.charAt(0) === 'B') {
        prefix += rest.charAt(0);
        rest = rest.slice(1);
      } else {
        rest = rest.replace(/[^0-9]/g, '');
      }
      if (prefix.length < 2) return 'A';
      var digits = rest.replace(/\D/g, '').slice(0, 6);
      var out = prefix + '-' + digits.slice(0, 3);
      if (digits.length >= 3) out += '-' + digits.slice(3);
      return out;
    }
    function clearAgentNote() {
      var note = agentWrap && agentWrap.querySelector('.agent-note');
      if (note) note.remove();
    }
    function showAgentOk(msg) {
      if (!agentWrap) return;
      agentWrap.classList.remove('field-miss');
      var old = agentWrap.querySelector('.field-msg');
      if (old) old.remove();
      var note = agentWrap.querySelector('.agent-note');
      if (!note) {
        note = document.createElement('div');
        note.className = 'agent-note';
        agentWrap.appendChild(note);
      }
      note.textContent = msg;
    }
    function showAgentBad(msg) {
      clearAgentNote();
      if (!agentWrap) return;
      var old = agentWrap.querySelector('.field-msg');
      if (old) old.remove();
      agentWrap.classList.remove('field-miss');
      miss(agentWrap, msg);
    }
    function askAgent(code) {
      var csrfEl = document.querySelector('#job-form input[name="csrf"]');
      var body = 'ajax=agent_code&csrf=' + encodeURIComponent(csrfEl ? csrfEl.value : '') + '&code_agent=' + encodeURIComponent(code);
      return fetch('/jobs-send/', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body
      }).then(function (r) { return r.json(); }).then(function (j) {
        if (!agentCode || pfFormatAgentCode(agentCode.value) !== code) return;
        agentCheck.code = code;
        agentCheck.ok = !!(j && j.ok);
        agentCheck.message = (j && j.message) ? String(j.message) : '';
        if (agentCheck.ok) showAgentOk(agentCheck.message);
        else showAgentBad(agentCheck.message);
      }).catch(function () {
        if (!agentCode || pfFormatAgentCode(agentCode.value) !== code) return;
        agentCheck.code = code;
        agentCheck.ok = false;
        agentCheck.message = 'Session expirée. Rechargez la page.';
        showAgentBad(agentCheck.message);
      });
    }
    if (agentCode) {
      agentCode.value = pfFormatAgentCode(agentCode.value);
      agentCode.addEventListener('keydown', function (e) {
        if (e.key !== 'Backspace') return;
        var v = agentCode.value;
        var pos = agentCode.selectionStart || 0;
        if ((agentCode.selectionEnd || 0) !== pos || pos < 1 || v.charAt(pos - 1) !== '-') return;
        e.preventDefault();
        agentCode.value = pfFormatAgentCode(v.slice(0, pos - 2) + v.slice(pos));
      });
      agentCode.addEventListener('input', function () {
        var end = (agentCode.selectionStart || 0) >= agentCode.value.length;
        agentCode.value = pfFormatAgentCode(agentCode.value);
        if (end) agentCode.setSelectionRange(agentCode.value.length, agentCode.value.length);
        var code = agentCode.value;
        if (!/^(AT|AB)-\d{3}-\d{3}$/.test(code)) {
          agentCheck.code = '';
          agentCheck.ok = false;
          agentCheck.message = '';
          clearAgentNote();
          return;
        }
        if (agentCheck.code === code) {
          if (agentCheck.ok) showAgentOk(agentCheck.message);
          else if (agentCheck.message) showAgentBad(agentCheck.message);
          return;
        }
        askAgent(code);
      });
      if (/^(AT|AB)-\d{3}-\d{3}$/.test(agentCode.value)) askAgent(agentCode.value);
    }
    if (parrainSel) {
      parrainSel.addEventListener('change', syncParrain);
      syncParrain();
    }
    var mot = document.getElementById('motivation');
    var cnt = document.getElementById('mot-count');
    function syncMot() {
      if (!mot || !cnt) return;
      cnt.textContent = String(mot.value.length);
    }
    if (mot) { mot.addEventListener('input', syncMot); syncMot(); }
    function fileChip(input) {
      if (!input) return;
      var chip = input.parentNode && input.parentNode.querySelector('.file-chip');
      if (!chip) {
        chip = document.createElement('div');
        chip.className = 'file-chip';
        input.parentNode.appendChild(chip);
      }
      input.addEventListener('change', function () {
        var f = input.files && input.files[0];
        chip.textContent = f ? f.name : '';
        tick();
      });
    }
    var cv = document.getElementById('cv');
    var piece = document.getElementById('piece');
    fileChip(cv);
    fileChip(piece);
    if (cv) {
      cv.addEventListener('change', function () {
        var f = cv.files && cv.files[0];
        if (!f) return;
        var ok = (f.type === 'application/pdf') || /\.pdf$/i.test(f.name);
        if (!ok) { alert('Le CV doit être un fichier PDF.'); cv.value = ''; }
      });
    }
    document.querySelectorAll('.radios').forEach(function (group) {
      group.addEventListener('change', function () {
        group.querySelectorAll('label').forEach(function (lab) {
          var inp = lab.querySelector('input');
          lab.classList.toggle('is-on', !!(inp && inp.checked));
        });
        tick();
      });
      group.querySelectorAll('label').forEach(function (lab) {
        var inp = lab.querySelector('input');
        lab.classList.toggle('is-on', !!(inp && inp.checked));
      });
    });
    var PF_COMMUNES = <?php echo json_encode(pf_jobs_communes_map(), JSON_UNESCAPED_UNICODE); ?>;
    var communeWrap = document.getElementById('commune-wrap');
    var communeSel = document.getElementById('commune');
    var postedCommune = <?php echo json_encode(trim((string) ($_POST['commune'] ?? '')), JSON_UNESCAPED_UNICODE); ?>;
    function selectedZones() {
      if (!form) return [];
      return Array.prototype.map.call(form.querySelectorAll('input[name="zones"]:checked'), function (el) {
        return el.value;
      });
    }
    function fillCommunes() {
      if (!communeSel || !communeWrap) return;
      var zones = selectedZones();
      var list = [];
      var seen = {};
      zones.forEach(function (z) {
        (PF_COMMUNES[z] || []).forEach(function (c) {
          if (!seen[c]) { seen[c] = true; list.push(c); }
        });
      });
      var keep = communeSel.value || postedCommune || '';
      communeSel.innerHTML = '<option value="">— Choisir votre commune —</option>';
      list.forEach(function (c) {
        var opt = document.createElement('option');
        opt.value = c;
        opt.textContent = c;
        if (c === keep) opt.selected = true;
        communeSel.appendChild(opt);
      });
      if (list.length) {
        communeWrap.hidden = false;
        communeSel.required = true;
      } else {
        communeWrap.hidden = true;
        communeSel.required = false;
        communeSel.value = '';
      }
    }
    var form = document.getElementById('job-form');
    var load = document.getElementById('pf-load');
    var go = form && form.querySelector('.btn-go');
    var bar = document.getElementById('win-bar');
    var pct = document.getElementById('win-pct');
    function tick() {
      if (!form) return;
      var fields = form.querySelectorAll('input[required], select[required], textarea[required]');
      var total = fields.length + 1;
      var done = 0;
      fields.forEach(function (el) {
        var ok = false;
        if (el.type === 'file') ok = !!(el.files && el.files[0]);
        else if (el.type === 'radio') ok = !!form.querySelector('input[name="' + el.name + '"]:checked');
        else ok = String(el.value || '').trim() !== '';
        if (ok) done++;
        var wrapEl = el.closest('div');
        if (wrapEl) wrapEl.classList.toggle('field-ok', ok && el.type !== 'radio' && el.type !== 'file');
      });
      if (form.querySelectorAll('input[name="zones"]:checked').length) done++;
      var p = Math.round((done / total) * 100);
      if (bar) bar.style.width = p + '%';
      if (pct) pct.textContent = p + '%';
    }
    if (form) {
      form.addEventListener('input', tick);
      form.addEventListener('change', function (e) {
        if (e.target && e.target.name === 'zones') {
          fillCommunes();
        }
        tick();
      });
      fillCommunes();
      tick();
    }
    function clearMiss() {
      if (!form) return;
      form.querySelectorAll('.field-miss').forEach(function (el) { el.classList.remove('field-miss'); });
      form.querySelectorAll('.field-msg').forEach(function (el) { el.remove(); });
    }
    function miss(box, msg) {
      if (!box) return;
      box.classList.add('field-miss');
      if (!box.querySelector('.field-msg')) {
        var p = document.createElement('div');
        p.className = 'field-msg';
        p.textContent = msg;
        box.appendChild(p);
      }
    }
    function wrapOf(el) {
      return el.closest('.q-row, .file-row, .photo-box, #wa-alt-wrap, #agent-code-wrap, .field-parrain, .wa-consent, .grid-2 > div') || el.parentNode;
    }
    function validForm() {
      clearMiss();
      var first = null;
      function fail(box, msg) {
        miss(box, msg);
        if (!first && box) first = box;
      }
      var keepPhoto = photo && photo.getAttribute('data-keep') === '1';
      if (!keepPhoto && (!photo || !photo.files || !photo.files[0])) {
        fail(box, 'Ajoutez une photo format passeport.');
      }
      function phoneOk(v) {
        var d = String(v || '').replace(/\D/g, '');
        return d.length >= 10 && d.length <= 15;
      }
      function emailOk(v) {
        return /^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/.test(String(v || '').trim());
      }
      ['nom_complet', 'telephone', 'email', 'adresse', 'age', 'etudes', 'genre', 'motivation'].forEach(function (id) {
        var el = document.getElementById(id);
        if (!el || String(el.value || '').trim() === '') fail(wrapOf(el), 'Ce champ est obligatoire.');
      });
      var telEl = document.getElementById('telephone');
      if (telEl && String(telEl.value || '').trim() !== '' && !phoneOk(telEl.value)) {
        fail(wrapOf(telEl), 'Numéro incomplet. Exemple : +243 8XX XXX XXX');
      }
      var emEl = document.getElementById('email');
      if (emEl && String(emEl.value || '').trim() !== '' && !emailOk(emEl.value)) {
        fail(wrapOf(emEl), 'E-mail invalide. Exemple : nom@domaine.com');
      }
      var groups = ['wa_same', 'q_agent', 'q_marketing', 'q_avant', 'q_pression', 'q_dispo'];
      groups.forEach(function (name) {
        var checked = form.querySelector('input[name="' + name + '"]:checked');
        var any = form.querySelector('input[name="' + name + '"]');
        if (!checked) fail(wrapOf(any), 'Choisissez Oui ou Non.');
      });
      var parrainEl = document.getElementById('parrain');
      var agentEl = document.getElementById('code_agent');
      var agentBox = document.getElementById('agent-code-wrap');
      if (parrainEl && parrainEl.value === 'Un Agent') {
        var typed = pfFormatAgentCode(agentEl && agentEl.value || '');
        if (!/^(AT|AB)-\d{3}-\d{3}$/.test(typed)) {
          fail(agentBox || wrapOf(agentEl || parrainEl), 'Indiquez le code agent. Exemple : AT-XXX-XXX');
        } else if (agentCheck.code === typed && !agentCheck.ok) {
          fail(agentBox || wrapOf(agentEl || parrainEl), agentCheck.message);
        }
      }
      if (wrap && wrap.classList.contains('is-on')) {
        var wa = document.getElementById('wa_alt');
        if (!wa || String(wa.value || '').trim() === '') fail(wrap, 'Indiquez le numéro WhatsApp.');
        else if (!phoneOk(wa.value)) fail(wrap, 'Numéro WhatsApp incomplet.');
      }
      var optinEl = document.getElementById('suivi_ok');
      if (!optinEl || !optinEl.checked) {
        fail(wrapOf(optinEl), 'Cochez l’autorisation de suivi de candidature.');
      }
      if (!form.querySelectorAll('input[name="zones"]:checked').length) {
        fail(form.querySelector('.zones'), 'Choisissez un seul secteur d’activité.');
      } else if (!communeSel || String(communeSel.value || '').trim() === '') {
        fail(communeWrap || wrapOf(communeSel), 'Choisissez votre commune.');
      }
      var cvEl = document.getElementById('cv');
      var pieceEl = document.getElementById('piece');
      if (!(cvEl && cvEl.getAttribute('data-keep') === '1') && (!cvEl || !cvEl.files || !cvEl.files[0])) fail(wrapOf(cvEl), 'Joignez votre CV en PDF.');
      if (!(pieceEl && pieceEl.getAttribute('data-keep') === '1') && (!pieceEl || !pieceEl.files || !pieceEl.files[0])) fail(wrapOf(pieceEl), 'Joignez une pièce d’identité.');
      if (first) {
        first.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var focusEl = first.querySelector('input, select, textarea');
        if (focusEl && focusEl.type !== 'file' && focusEl.type !== 'radio' && focusEl.type !== 'checkbox') {
          try { focusEl.focus(); } catch (eF) {}
        }
        return false;
      }
      return true;
    }
    if (form) {
      form.addEventListener('input', clearMiss);
      form.addEventListener('change', clearMiss);
    }
    function safeFileName(file, prefix) {
      var n = String((file && file.name) || prefix || 'fichier');
      var ext = '';
      var m = n.match(/(\.[A-Za-z0-9]{1,8})$/);
      if (m) ext = m[1].toLowerCase();
      var base = n.slice(0, n.length - ext.length);
      try { base = base.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); } catch (eN) {}
      base = base.replace(/[^A-Za-z0-9._-]+/g, '-').replace(/^-+|-+$/g, '');
      if (!base) base = prefix || 'fichier';
      return base.slice(0, 48) + ext;
    }
    function isTouchIos() {
      try {
        return /iP(hone|ad|od)/.test(navigator.userAgent)
          || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
      } catch (eI) { return false; }
    }
    function sanitizeInputFile(input, prefix) {
      if (!input || !input.files || !input.files[0]) return;
      if (isTouchIos()) return;
      var f = input.files[0];
      var safe = safeFileName(f, prefix);
      if (safe === f.name) return;
      try {
        var renamed = new File([f], safe, { type: f.type || '', lastModified: f.lastModified });
        var dt = new DataTransfer();
        dt.items.add(renamed);
        input.files = dt.files;
      } catch (eR) {}
    }
    function compressPhotoThen(done) {
      var input = document.getElementById('photo');
      var f = input && input.files && input.files[0];
      if (!f) { done(); return; }
      /* iOS : ne pas recompresser au submit (le POST asynchrone perd les fichiers). */
      if (isTouchIos()) { done(); return; }
      var heavy = f.size > 4.5 * 1024 * 1024;
      var heic = /heic|heif/i.test(String(f.type || '')) || /\.hei[cf]$/i.test(String(f.name || ''));
      if (!heavy && !heic) { done(); return; }
      var img = new Image();
      var url = URL.createObjectURL(f);
      var doneOnce = false;
      var finish = function () {
        if (doneOnce) return;
        doneOnce = true;
        try { URL.revokeObjectURL(url); } catch (eU) {}
        done();
      };
      setTimeout(finish, 2800);
      img.onload = function () {
        try {
          var w = img.naturalWidth || img.width;
          var h = img.naturalHeight || img.height;
          var max = 1600;
          if (w > max || h > max) {
            var r = Math.min(max / w, max / h);
            w = Math.round(w * r);
            h = Math.round(h * r);
          }
          var c = document.createElement('canvas');
          c.width = Math.max(1, w);
          c.height = Math.max(1, h);
          var ctx = c.getContext('2d');
          if (ctx) ctx.drawImage(img, 0, 0, c.width, c.height);
          c.toBlob(function (blob) {
            if (blob && window.DataTransfer && window.File) {
              try {
                var nf = new File([blob], 'photo.jpg', { type: 'image/jpeg' });
                var dt = new DataTransfer();
                dt.items.add(nf);
                input.files = dt.files;
              } catch (eC) {}
            }
            finish();
          }, 'image/jpeg', 0.82);
        } catch (eD) { finish(); }
      };
      img.onerror = finish;
      img.src = url;
    }
    ['photo', 'cv', 'piece'].forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('change', function () { sanitizeInputFile(el, id); });
    });
    function sendJobForm(e) {
      if (load) load.classList.add('is-on');
      form.setAttribute('data-sending', '1');
      var mobile = isTouchIos()
        || /Android|Mobile|webOS|iPhone|iPad/i.test(navigator.userAgent || '');
      if (e && mobile) return;
      if (e) e.preventDefault();
      compressPhotoThen(function () {
        try {
          HTMLFormElement.prototype.submit.call(form);
        } catch (eS) {
          form.submit();
        }
      });
    }
    if (form) {
      form.addEventListener('submit', function (e) {
        if (form.getAttribute('data-sending') === '1') {
          e.preventDefault();
          return;
        }
        if (!validForm()) {
          e.preventDefault();
          return;
        }
        var need = !!(parrainSel && parrainSel.value === 'Un Agent');
        var typed = need ? pfFormatAgentCode(agentCode && agentCode.value || '') : '';
        if (need && !(agentCheck.code === typed && agentCheck.ok)) {
          e.preventDefault();
          if (form.getAttribute('data-agent-wait') === '1') return;
          form.setAttribute('data-agent-wait', '1');
          askAgent(typed).then(function () {
            form.removeAttribute('data-agent-wait');
            if (!agentCheck.ok || agentCheck.code !== typed) {
              if (!validForm() && agentWrap && agentWrap.scrollIntoView) {
                agentWrap.scrollIntoView({ block: 'center', behavior: 'smooth' });
              }
              return;
            }
            sendJobForm(null);
          });
          return;
        }
        sendJobForm(e);
      });
    }
  })();
  </script>
  <?php if ($pfJobsShareOn): ?>
  <script>
  (function () {
    var shareBtn = document.getElementById('pfShareBtn');
    var shareMenu = document.getElementById('pfShareMenu');
    var shareToast = document.getElementById('pfShareToast');
    var shareUrl = <?= json_encode($pfJobsShareUrl, JSON_UNESCAPED_UNICODE) ?>;
    function shareCopied() {
      if (!shareToast) return;
      shareToast.hidden = false;
      window.setTimeout(function () { shareToast.hidden = true; }, 1800);
    }
    function copyShare() {
      if (!shareUrl) return;
      var area = document.createElement('textarea');
      area.value = shareUrl;
      area.setAttribute('readonly', 'readonly');
      area.style.cssText = 'position:fixed;top:8px;left:8px;width:2px;height:2px;opacity:0;';
      document.body.appendChild(area);
      area.focus();
      area.select();
      try { area.setSelectionRange(0, shareUrl.length); } catch (e) {}
      var ok = false;
      try { ok = document.execCommand('copy'); } catch (e2) {}
      area.remove();
      if (ok) { shareCopied(); return; }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(shareUrl).then(shareCopied).catch(function () {});
      }
    }
    function closeShare() {
      if (!shareMenu || !shareBtn) return;
      shareMenu.hidden = true;
      shareBtn.setAttribute('aria-expanded', 'false');
    }
    if (!shareBtn || !shareMenu || !shareUrl) return;
    shareBtn.addEventListener('click', function () {
      var phone = window.matchMedia('(max-width: 900px)').matches || window.navigator.standalone;
      if (phone && navigator.share) {
        navigator.share({ title: 'Paisible Fly', text: 'Postulez chez Paisible Fly.', url: shareUrl }).catch(function (err) {
          if (err && err.name === 'AbortError') return;
          shareMenu.hidden = false;
          shareBtn.setAttribute('aria-expanded', 'true');
        });
        return;
      }
      var open = shareMenu.hidden;
      shareMenu.hidden = !open;
      shareBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    shareMenu.addEventListener('click', function (e) {
      var b = e.target.closest('[data-share]');
      if (!b) return;
      var kind = b.getAttribute('data-share');
      if (kind === 'whatsapp') {
        window.open('https://wa.me/?text=' + encodeURIComponent('Postulez chez Paisible Fly : ' + shareUrl), '_blank', 'noopener');
      } else if (kind === 'instagram') {
        if (navigator.share) {
          navigator.share({ title: 'Paisible Fly', text: 'Postulez chez Paisible Fly.', url: shareUrl }).catch(function () { copyShare(); });
        } else {
          copyShare();
        }
      } else {
        copyShare();
      }
      closeShare();
    });
    document.addEventListener('click', function (e) {
      if (!shareBtn.contains(e.target) && !shareMenu.contains(e.target)) closeShare();
    });
  })();
  </script>
  <?php endif; ?>
</body>
</html>
<?php
exit;

