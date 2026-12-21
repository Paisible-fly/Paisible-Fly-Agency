<?php
/**
 * Offre d’emploi — candidatures from-jobs.php
 * URL : https://admin.paisiblefly.com/offre-emploi.php
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();
date_default_timezone_set('Africa/Kinshasa');

register_shutdown_function(static function (): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    $ajaxNow = strtolower(trim((string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '')));
    if (in_array($ajaxNow, array('get', 'file', 'list'), true)) {
        return;
    }
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    @flush();
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    }
    if (!function_exists('pf_sub_site_root')) {
        return;
    }
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $lib = $root . '/includes/PfJobsFollowup.php';
    if ($root === '' || !is_file($lib)) {
        return;
    }
    require_once $lib;
    if (!class_exists('PfJobsFollowup', false)) {
        return;
    }
    $cfg = null;
    if (is_file($root . '/config/config.php')) {
        try {
            $loaded = require $root . '/config/config.php';
            $cfg = is_array($loaded) ? $loaded : null;
        } catch (Throwable $e) {
            $cfg = null;
        }
    }
    PfJobsFollowup::tick($cfg);
});

function pf_jobs_admin_dir(): string
{
    return rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
}

function pf_jobs_admin_json(array $out): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

function pf_jobs_admin_is_rejected(array $row): bool
{
    $st = strtolower(trim((string) ($row['status'] ?? '')));
    return in_array($st, array('rejete', 'rejeté', 'refuse', 'refusé', 'rejected', 'non_retenu', 'non-retenu'), true);
}

function pf_jobs_admin_age_hours(array $row): float
{
    $raw = (string) ($row['created_at'] ?? '');
    $ts = $raw !== '' ? strtotime($raw) : false;
    if ($ts === false) {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $d = trim((string) ($pl['date_candidature'] ?? ''));
        $ts = $d !== '' ? strtotime(str_replace('/', '-', $d)) : false;
    }
    if ($ts === false) {
        return 0;
    }
    return max(0, (time() - $ts) / 3600);
}

function pf_jobs_admin_bloc(array $row): string
{
    if (pf_jobs_admin_is_rejected($row)) {
        return 'rejete';
    }
    $lock = (string) ($row['admin_bloc_lock'] ?? '');
    if (!empty($row['agent_valide']) || $lock === 'finale') {
        return 'finale';
    }
    if ($lock === 'approuve') {
        return 'approuve';
    }
    return pf_jobs_admin_age_hours($row) >= 24 ? 'approuve' : 'nouveau';
}

/** @return array<string,mixed>|null */
function pf_jobs_admin_read(string $path): ?array
{
    if (!is_file($path)) {
        return null;
    }
    $raw = json_decode((string) @file_get_contents($path), true);
    return is_array($raw) ? $raw : null;
}

function pf_jobs_admin_norm(string $code): string
{
    return preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code)) ?: '';
}

function pf_jobs_admin_oe(array $row): string
{
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $oe = pf_jobs_admin_norm((string) ($row['offre_code'] ?? $pl['offre_code'] ?? ''));
    if (strpos($oe, 'OE-') === 0) {
        return $oe;
    }
    return $oe;
}

function pf_jobs_admin_index_file(): string
{
    return pf_jobs_admin_dir() . '/.open-index.json';
}

function pf_jobs_admin_find(string $code): ?array
{
    $code = pf_jobs_admin_norm($code);
    if ($code === '') {
        return null;
    }
    $dir = pf_jobs_admin_dir();
    $direct = pf_jobs_admin_read($dir . '/' . $code . '.json');
    if (is_array($direct)) {
        return $direct;
    }
    $indexPath = pf_jobs_admin_index_file();
    if (is_file($indexPath)) {
        $index = json_decode((string) @file_get_contents($indexPath), true);
        $hit = is_array($index) ? basename((string) ($index[$code] ?? '')) : '';
        if ($hit !== '' && preg_match('/^(OE|AT|AB)-\d{3}-\d{3}\.json$/', $hit)) {
            $row = pf_jobs_admin_read($dir . '/' . $hit);
            if (is_array($row)) {
                return $row;
            }
        }
    }
    foreach (array_merge(glob($dir . '/OE-*.json') ?: array(), glob($dir . '/AT-*.json') ?: array(), glob($dir . '/AB-*.json') ?: array()) as $file) {
        $raw = (string) @file_get_contents($file);
        if ($raw === '' || strpos($raw, $code) === false) {
            continue;
        }
        $row = json_decode($raw, true);
        if (!is_array($row)) {
            continue;
        }
        $oe = pf_jobs_admin_oe($row);
        $at = pf_jobs_admin_norm((string) ($row['code'] ?? ''));
        if ($oe === $code || $at === $code) {
            return $row;
        }
    }
    return null;
}

function pf_jobs_admin_write(array $row): bool
{
    $dir = pf_jobs_admin_dir();
    $at = pf_jobs_admin_norm((string) ($row['code'] ?? ''));
    $oe = pf_jobs_admin_oe($row);
    if ($oe === '' && $at === '') {
        return false;
    }
    $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $ok = false;
    if ($oe !== '') {
        $ok = @file_put_contents($dir . '/' . $oe . '.json', $json, LOCK_EX) !== false;
    }
    if ($at !== '') {
        $ok = (@file_put_contents($dir . '/' . $at . '.json', $json, LOCK_EX) !== false) || $ok;
    }
    return $ok;
}

function pf_jobs_admin_safe_file(string $path): string
{
    $path = str_replace('\\', '/', trim($path));
    if ($path === '' || !is_file($path)) {
        return '';
    }
    $real = realpath($path);
    $root = realpath(pf_jobs_admin_dir());
    if ($real === false || $root === false) {
        return '';
    }
    $realN = str_replace('\\', '/', $real);
    $rootN = rtrim(str_replace('\\', '/', $root), '/');
    if (strpos($realN, $rootN . '/') !== 0) {
        return '';
    }
    return $realN;
}

function pf_jobs_admin_kind_path(array $row, string $kind): string
{
    $map = array('photo' => 'photo_path', 'cv' => 'cv_path', 'piece' => 'piece_path');
    $key = (string) ($map[$kind] ?? '');
    if ($key === '') {
        return '';
    }
    $p = pf_jobs_admin_safe_file((string) ($row[$key] ?? ''));
    if ($p !== '') {
        return $p;
    }
    $dir = pf_jobs_admin_dir() . '/files';
    foreach (array(pf_jobs_admin_oe($row), pf_jobs_admin_norm((string) ($row['code'] ?? ''))) as $c) {
        if ($c === '') {
            continue;
        }
        foreach (glob($dir . '/' . $c . '-' . $kind . '.*') ?: array() as $f) {
            $ok = pf_jobs_admin_safe_file((string) $f);
            if ($ok !== '') {
                return $ok;
            }
        }
    }
    return '';
}

function pf_jobs_admin_card(array $row): array
{
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $nom = trim((string) ($pl['nom_complet'] ?? $row['nom_complet'] ?? $row['nom'] ?? ''));
    $email = trim((string) ($pl['email'] ?? $row['email'] ?? ''));
    $tel = trim((string) ($pl['telephone'] ?? $row['telephone'] ?? ''));
    $created = (string) ($row['created_at'] ?? '');
    $ts = $created !== '' ? strtotime($created) : false;
    $oe = pf_jobs_admin_oe($row);
    return array(
        'code' => $oe !== '' ? $oe : pf_jobs_admin_norm((string) ($row['code'] ?? '')),
        'offre' => $oe,
        'at' => pf_jobs_admin_norm((string) ($row['code'] ?? '')),
        'nom' => $nom,
        'email' => $email,
        'tel' => $tel,
        'commune' => (string) ($pl['commune'] ?? ''),
        'created_at' => $created,
        'created_label' => $ts ? date('d/m/Y H:i', $ts) : '',
        'hours' => round(pf_jobs_admin_age_hours($row), 1),
        'bloc' => pf_jobs_admin_bloc($row),
        'status' => (string) ($row['status'] ?? 'en_cours'),
        'has_photo' => pf_jobs_admin_kind_path($row, 'photo') !== '',
        'has_cv' => pf_jobs_admin_kind_path($row, 'cv') !== '',
        'has_piece' => pf_jobs_admin_kind_path($row, 'piece') !== '',
    );
}

function pf_jobs_admin_payload(): array
{
    $counts = array('nouveau' => 0, 'approuve' => 0, 'rejete' => 0, 'mail24' => 0, 'finale' => 0);
    $lists = array('nouveau' => array(), 'approuve' => array(), 'rejete' => array(), 'mail24' => array(), 'finale' => array());
    $dir = pf_jobs_admin_dir();
    if (!is_dir($dir)) {
        return array('counts' => $counts, 'lists' => $lists);
    }
    $seen = array();
    $index = array();
    $files = array_merge(glob($dir . '/OE-*.json') ?: array(), glob($dir . '/AT-*.json') ?: array());
    foreach ($files as $file) {
        $row = pf_jobs_admin_read($file);
        if (!is_array($row)) {
            continue;
        }
        $oe = pf_jobs_admin_oe($row);
        $id = $oe !== '' ? $oe : pf_jobs_admin_norm((string) ($row['code'] ?? basename($file, '.json')));
        if ($id === '' || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        $base = basename($file);
        $index[$id] = $base;
        $atCode = pf_jobs_admin_norm((string) ($row['code'] ?? ''));
        if ($atCode !== '') {
            $index[$atCode] = $base;
        }
        $card = pf_jobs_admin_card($row);
        $bloc = (string) $card['bloc'];
        if (!isset($counts[$bloc])) {
            continue;
        }
        $counts[$bloc]++;
        $lists[$bloc][] = $card;
        $mailAt = trim((string) ($row['followup_mail_at'] ?? ''));
        $mail = strtolower(trim((string) ($card['email'] ?? '')));
        if ($bloc !== 'rejete' && $bloc !== 'finale' && $mailAt === '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            $counts['mail24']++;
            $lists['mail24'][] = $card;
        }
    }
    foreach ($lists as $k => $rows) {
        usort($lists[$k], static function ($a, $b) {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
    }
    @file_put_contents(pf_jobs_admin_index_file(), json_encode($index), LOCK_EX);
    return array('counts' => $counts, 'lists' => $lists);
}

function pf_jobs_admin_send_file(string $path, string $downloadName, bool $inline): void
{
    $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
    $mime = 'application/octet-stream';
    if (in_array($ext, array('jpg', 'jpeg'), true)) {
        $mime = 'image/jpeg';
    } elseif ($ext === 'png') {
        $mime = 'image/png';
    } elseif ($ext === 'webp') {
        $mime = 'image/webp';
    } elseif ($ext === 'gif') {
        $mime = 'image/gif';
    } elseif ($ext === 'pdf') {
        $mime = 'application/pdf';
    }
    $disp = $inline ? 'inline' : 'attachment';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . $disp . '; filename="' . $downloadName . '"');
    header('Content-Length: ' . (string) filesize($path));
    header('Cache-Control: private, max-age=120');
    readfile($path);
    exit;
}

$ajax = strtolower(trim((string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '')));
if (in_array($ajax, array('get', 'file', 'list'), true) && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
if ($ajax === 'file') {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $code = pf_jobs_admin_norm((string) ($_GET['code'] ?? $_POST['code'] ?? ''));
    $kind = strtolower(trim((string) ($_GET['kind'] ?? $_POST['kind'] ?? '')));
    if (!in_array($kind, array('photo', 'cv', 'piece'), true)) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Fichier invalide.';
        exit;
    }
    $row = $code !== '' ? pf_jobs_admin_find($code) : null;
    $path = is_array($row) ? pf_jobs_admin_kind_path($row, $kind) : '';
    if ($path === '') {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Fichier introuvable.';
        exit;
    }
    $oe = is_array($row) ? pf_jobs_admin_oe($row) : $code;
    $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
    $names = array('photo' => 'photo', 'cv' => 'cv', 'piece' => 'piece-identite');
    $inline = $kind === 'photo' || (isset($_GET['inline']) && (string) $_GET['inline'] === '1');
    pf_jobs_admin_send_file($path, ($oe !== '' ? $oe : $code) . '-' . $names[$kind] . '.' . $ext, $inline);
}
if ($ajax === 'force_mail24') {
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $lib = $root . '/includes/PfJobsFollowup.php';
    if ($root === '' || !is_file($lib)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Module d\'envoi introuvable.'));
    }
    require_once $lib;
    $cfg = null;
    if (is_file($root . '/config/config.php')) {
        try {
            $loaded = require $root . '/config/config.php';
            $cfg = is_array($loaded) ? $loaded : null;
        } catch (Throwable $e) {
            $cfg = null;
        }
    }
    $sent = class_exists('PfJobsFollowup', false) ? PfJobsFollowup::forceUnsentMails($cfg) : array('mailed' => 0, 'errors' => array('module'));
    $n = (int) ($sent['mailed'] ?? 0);
    $errs = is_array($sent['errors'] ?? null) ? count($sent['errors']) : 0;
    pf_jobs_admin_json(array(
        'success' => true,
        'message' => $n . ' mail(s) envoyé(s).' . ($errs > 0 ? ' ' . $errs . ' échec(s).' : ''),
    ) + pf_jobs_admin_payload());
}
if ($ajax === 'rappel_approuve') {
    @set_time_limit(180);
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $lib = $root . '/includes/PfJobsFollowup.php';
    if ($root === '' || !is_file($lib)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Module d\'envoi introuvable.'));
    }
    require_once $lib;
    $sent = class_exists('PfJobsFollowup', false) ? PfJobsFollowup::sendApprovalReminders() : array('mailed' => 0, 'errors' => array('module'));
    $n = (int) ($sent['mailed'] ?? 0);
    $errs = is_array($sent['errors'] ?? null) ? $sent['errors'] : array();
    if ($n < 1) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Aucun rappel n\'a pu être envoyé.'));
    }
    pf_jobs_admin_json(array(
        'success' => true,
        'message' => $n . ' rappel(s) envoyé(s).' . (count($errs) > 0 ? ' ' . count($errs) . ' dossier(s) sans envoi.' : ''),
    ));
}
if ($ajax === 'list') {
    pf_jobs_admin_json(array('success' => true) + pf_jobs_admin_payload());
}
if ($ajax === 'get') {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $code = pf_jobs_admin_norm((string) ($_POST['code'] ?? $_GET['code'] ?? ''));
    $row = $code !== '' ? pf_jobs_admin_find($code) : null;
    if (!is_array($row)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Dossier introuvable.'));
    }
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    pf_jobs_admin_json(array(
        'success' => true,
        'item' => pf_jobs_admin_card($row) + array(
            'adresse' => (string) ($pl['adresse'] ?? ''),
            'whatsapp' => (string) ($pl['whatsapp'] ?? ''),
            'age' => (string) ($pl['age'] ?? ''),
            'etudes' => (string) ($pl['etudes'] ?? ''),
            'genre' => (string) ($pl['genre'] ?? ''),
            'zones' => (string) ($pl['zones'] ?? ''),
            'q_agent' => (string) ($pl['q_agent'] ?? ''),
            'q_marketing' => (string) ($pl['q_marketing'] ?? ''),
            'q_avant' => (string) ($pl['q_avant'] ?? ''),
            'q_pression' => (string) ($pl['q_pression'] ?? ''),
            'q_dispo' => (string) ($pl['q_dispo'] ?? ''),
            'motivation' => (string) ($pl['motivation'] ?? ''),
            'parrain' => (string) ($pl['parrain'] ?? ''),
            'code_agent' => (string) ($pl['code_agent'] ?? ''),
        ),
    ));
}
if ($ajax === 'edit_link') {
    $code = pf_jobs_admin_norm((string) ($_POST['code'] ?? ''));
    $row = $code !== '' ? pf_jobs_admin_find($code) : null;
    if (!is_array($row)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Dossier introuvable.'));
    }
    $oe = pf_jobs_admin_oe($row);
    if (!preg_match('/^OE-\d{3}-\d{3}$/', $oe)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Code offre introuvable.'));
    }
    $row['edit_token'] = bin2hex(random_bytes(16));
    $row['edit_token_exp'] = time() + 7200;
    $blocNow = pf_jobs_admin_bloc($row);
    if ($blocNow === 'finale' || $blocNow === 'approuve') {
        $row['admin_bloc_lock'] = $blocNow;
    }
    if (!pf_jobs_admin_write($row)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Impossible d’ouvrir la modification.'));
    }
    $agentCode = strtoupper(trim((string) ($row['code'] ?? '')));
    if ($agentCode === '' && is_array($row['payload'] ?? null)) {
        $agentCode = strtoupper(trim((string) ($row['payload']['code'] ?? '')));
    }
    $editBase = strpos($agentCode, 'AB-') === 0
        ? 'https://paisiblefly.com/from-jobs-ab/?modifier='
        : 'https://paisiblefly.com/jobs-send/?modifier=';
    pf_jobs_admin_json(array(
        'success' => true,
        'url' => $editBase . rawurlencode($oe) . '&t=' . rawurlencode((string) $row['edit_token']),
    ));
}
function pf_jobs_admin_secteurs(string $zones): array
{
    $map = array(
        'lukunga' => 'lukunga',
        'funa' => 'funa',
        'tshangu' => 'tshangu',
        'mont-amba' => 'mont-amba',
        'mont amba' => 'mont-amba',
        'mot amba' => 'mont-amba',
        'montamba' => 'mont-amba',
    );
    $parts = preg_split('/\s*[,|]\s*/', $zones) ?: array();
    $out = array();
    foreach ($parts as $part) {
        $key = strtolower(trim((string) $part));
        $key = str_replace(array('_', '–', '—'), '-', $key);
        if (isset($map[$key])) {
            $out[$map[$key]] = true;
        }
    }
    return array_keys($out);
}

if ($ajax === 'validate_agent') {
    @set_time_limit(180);
    $code = pf_jobs_admin_norm((string) ($_POST['code'] ?? ''));
    $row = $code !== '' ? pf_jobs_admin_find($code) : null;
    if (!is_array($row)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Dossier introuvable.'));
    }
    if (pf_jobs_admin_is_rejected($row)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Ce dossier est rejeté.'));
    }
    if (!empty($row['agent_valide'])) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Cet agent est déjà validé.'));
    }
    $agent = pf_jobs_admin_norm((string) ($row['code'] ?? ''));
    $isAt = (bool) preg_match('/^AT-\d{3}-\d{3}$/', $agent);
    $isAb = (bool) preg_match('/^AB-\d{3}-\d{3}$/', $agent);
    if (!$isAt && !$isAb) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Ce dossier n\'a pas un code agent AT ou AB.'));
    }
    $blocs = array();
    $place = '';
    if ($isAt) {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $blocs = pf_jobs_admin_secteurs((string) ($pl['zones'] ?? ''));
        if ($blocs === array()) {
            pf_jobs_admin_json(array('success' => false, 'message' => 'Secteur introuvable. Le dossier doit indiquer Lukunga, Mont Amba, Tshangu ou Funa.'));
        }
        $labels = array(
            'lukunga' => 'Lukunga',
            'mont-amba' => 'Mont Amba',
            'tshangu' => 'Tshangu',
            'funa' => 'Funa',
        );
        $names = array();
        foreach ($blocs as $bloc) {
            $names[] = $labels[$bloc] ?? $bloc;
        }
        $row['agent_kind'] = 'AT';
        $place = 'Dossier ' . $agent . ' placé dans Agent Terrain, bloc ' . implode(' et ', $names) . '.';
    } else {
        $row['agent_kind'] = 'AB';
        $place = 'Dossier ' . $agent . ' placé dans Agent Bureau.';
    }
    $row['agent_valide'] = true;
    $row['agent_blocs'] = $blocs;
    $row['agent_valide_at'] = date('c');
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $nom = trim((string) ($pl['nom_complet'] ?? $row['nom_complet'] ?? ''));
    $email = strtolower(trim((string) ($pl['email'] ?? $row['email'] ?? '')));
    $tel = trim((string) ($pl['telephone'] ?? $pl['whatsapp'] ?? $row['telephone'] ?? ''));
    $genre = strtolower(trim((string) ($pl['genre'] ?? $pl['sexe'] ?? '')));
    $femme = $genre === 'femme' || $genre === 'f' || strpos($genre, 'fem') !== false;
    $offre = pf_jobs_admin_oe($row);
    if ($offre === '') {
        $offre = $code;
    }
    $role = $isAt ? 'Agent de terrain' : 'Agent de bureau';
    $variant = abs((int) crc32($agent . '|' . $email . '|' . $offre)) % 6;
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $lib = $root . '/includes/PfJobsFollowup.php';
    if ($root !== '' && is_file($lib)) {
        require_once $lib;
    }
    if (!pf_jobs_admin_write($row)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Impossible d\'enregistrer le dossier.'));
    }
    if (class_exists('PfJobsFollowup', false)) {
        PfJobsFollowup::notifyParrain($row, 'approuve');
    }
    $out = array(
        'success' => true,
        'message' => $place,
    ) + pf_jobs_admin_payload();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } else {
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        @flush();
    }
    @ignore_user_abort(true);
    if (class_exists('PfJobsFollowup', false) && empty($row['decision_mail_at']) && $nom !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $sent = PfJobsFollowup::sendDecisionNotice($email, $nom, $offre, $femme, $role, $variant, $agent);
        if ($sent) {
            $row['decision_mail_at'] = date('c');
        }
    }
    if (class_exists('PfJobsFollowup', false) && empty($row['decision_sms_at']) && $tel !== '') {
        $cfg = array();
        if ($root !== '' && is_file($root . '/config/config.php')) {
            $loaded = @include $root . '/config/config.php';
            if (is_array($loaded)) {
                $cfg = $loaded;
            }
        }
        $sms = PfJobsFollowup::sendDecisionSms($tel, $nom, $offre, $variant + 1, $cfg);
        if (!empty($sms['success'])) {
            $row['decision_sms_at'] = date('c');
        }
    }
    if (!empty($row['decision_mail_at']) || !empty($row['decision_sms_at'])) {
        pf_jobs_admin_write($row);
    }
    exit;
}
if ($ajax === 'reject' || $ajax === 'restore') {
    $code = pf_jobs_admin_norm((string) ($_POST['code'] ?? ''));
    $row = $code !== '' ? pf_jobs_admin_find($code) : null;
    if (!is_array($row)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Dossier introuvable.'));
    }
    $row['status'] = $ajax === 'reject' ? 'rejete' : 'en_cours';
    $row['status_at'] = date('c');
    if ($ajax === 'reject') {
        $row['agent_valide'] = false;
        $row['agent_blocs'] = array();
        $row['agent_kind'] = '';
    }
    $mailNote = '';
    if ($ajax === 'reject') {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $nom = trim((string) ($pl['nom_complet'] ?? $row['nom_complet'] ?? ''));
        $email = strtolower(trim((string) ($pl['email'] ?? $row['email'] ?? '')));
        $ref = pf_jobs_admin_oe($row);
        if ($ref === '') {
            $ref = $code;
        }
        $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
        $lib = $root . '/includes/PfJobsFollowup.php';
        $sent = false;
        if ($root !== '' && is_file($lib) && $nom !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            require_once $lib;
            if (class_exists('PfJobsFollowup', false)) {
                $sent = PfJobsFollowup::sendRejectNotice($email, $nom, $ref);
            }
        }
        if ($sent) {
            $row['reject_mail_at'] = date('c');
            $mailNote = 'Le mail de rejet a été envoyé.';
        } else {
            $mailNote = 'Le dossier est rejeté. Le mail n’a pas pu être envoyé.';
        }
    }
    if (!pf_jobs_admin_write($row)) {
        pf_jobs_admin_json(array('success' => false, 'message' => 'Impossible d\'enregistrer le dossier.'));
    }
    pf_jobs_admin_json(array('success' => true, 'message' => $mailNote) + pf_jobs_admin_payload());
}

$openDossier = pf_jobs_admin_norm((string) ($_GET['dossier'] ?? ''));
$boot = pf_jobs_admin_payload();
$c = $boot['counts'];
$bootJson = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
if ($bootJson === false) {
    $bootJson = '{"counts":{"nouveau":0,"approuve":0,"rejete":0,"mail24":0,"finale":0},"lists":{}}';
}

$pageTitle = 'Offre d’emploi';
$pageNav = 'agents';
$pageAgent = 'jobs';
$pageSub = 'Candidatures Agent de Terrain';
require __DIR__ . '/layout/header.php';
$pfLoaderFile = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/pf-loader.php';
if (is_file($pfLoaderFile)) {
    require_once $pfLoaderFile;
}
?>
<style>
.jobs-wrap{max-width:980px;margin:0 auto;padding:.2rem 0 2rem}
.hub-blocs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem;width:100%}
.hub-bloc{--bloc-accent:#2563eb;position:relative;background:#fff;border-radius:1.35rem;border:1px solid #e8eef7;padding:1.2rem 1.05rem 1.05rem 1.2rem;min-height:112px;overflow:hidden;box-shadow:0 10px 26px rgba(15,40,80,.08);cursor:pointer}
.hub-bloc::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--bloc-accent)}
.hub-bloc-tag{position:absolute;top:0;left:0;padding:.3rem .7rem;border-radius:0 0 .85rem 0;font-size:.62rem;font-weight:900;letter-spacing:.08em;color:#fff;background:var(--bloc-accent)}
.hub-bloc-body{display:flex;align-items:center;gap:.75rem;margin-top:1.4rem}
.hub-bloc-ico{width:2.7rem;height:2.7rem;border-radius:.9rem;display:inline-flex;align-items:center;justify-content:center;font-size:1.25rem;color:var(--bloc-accent);background:#eff6ff}
.hub-bloc-label{flex:1;font-size:.95rem;font-weight:800;color:#0f172a;line-height:1.25}
.hub-bloc-num{font-size:1.7rem;font-weight:900;color:var(--bloc-accent)}
.hub-bloc.is-on{outline:2px solid var(--bloc-accent);outline-offset:2px}
.b-job-new{--bloc-accent:#2563eb}
.b-job-ok{--bloc-accent:#059669}
.b-job-no{--bloc-accent:#e11d48}
.b-job-mail{--bloc-accent:#b45309}
.b-job-fin{--bloc-accent:#0f766e}
.b-job-ok .hub-bloc-ico{background:#ecfdf5}
.b-job-no .hub-bloc-ico{background:#fff1f2}
.b-job-mail .hub-bloc-ico{background:#fff7ed}
.b-job-fin .hub-bloc-ico{background:#ccfbf1}
.jobs-force{display:block;width:calc(100% - 2rem);margin:.15rem 1rem 1rem;border:0;background:#22c55e;color:#fff;border-radius:.7rem;padding:.78rem 1rem;font:inherit;font-weight:800;font-size:.95rem;cursor:pointer;text-align:center}
.jobs-force[hidden]{display:none}
.jobs-force:disabled{opacity:.65;cursor:wait}
.jobs-rappel{position:relative;display:flex;align-items:center;justify-content:center;gap:.55rem;width:calc(100% - 2rem);margin:.15rem 1rem .85rem;border:0;overflow:hidden;background:linear-gradient(180deg,#22c55e 0%,#16a34a 100%);color:#fff;border-radius:.75rem;padding:.82rem 1rem;font:inherit;font-weight:800;font-size:.98rem;letter-spacing:.01em;cursor:pointer;box-shadow:0 10px 22px rgba(22,163,74,.28);animation:jobsRappelPulse 2.4s ease-in-out infinite}
.jobs-rappel[hidden]{display:none}
.jobs-rappel::after{content:"";position:absolute;inset:0;background:linear-gradient(110deg,transparent 28%,rgba(255,255,255,.38) 50%,transparent 72%);transform:translateX(-130%);animation:jobsRappelShine 2.8s ease-in-out infinite}
.jobs-rappel:hover{transform:translateY(-1px)}
.jobs-rappel.is-load{animation:none;cursor:wait;background:#15803d}
.jobs-rappel.is-load::after{display:none}
.jobs-rappel-spin{width:.95rem;height:.95rem;border:2px solid rgba(255,255,255,.35);border-top-color:#fff;border-radius:50%;animation:jobsSpin .7s linear infinite}
.jobs-rappel-bar{position:absolute;left:0;bottom:0;height:3px;width:0;background:#dcfce7}
.jobs-rappel.is-load .jobs-rappel-bar{animation:jobsFill 5s linear forwards}
.jobs-rappel-note{margin:0 1rem .9rem;padding:.75rem .9rem;border-radius:.7rem;background:#ecfdf5;color:#166534;font-weight:700;text-align:center;line-height:1.4}
.jobs-rappel-note[hidden]{display:none}
.jobs-rappel-note.is-err{background:#fef2f2;color:#b91c1c}
@keyframes jobsRappelPulse{0%,100%{box-shadow:0 10px 22px rgba(22,163,74,.28)}50%{box-shadow:0 12px 28px rgba(22,163,74,.45)}}
@keyframes jobsRappelShine{0%,55%{transform:translateX(-130%)}100%{transform:translateX(130%)}}
@keyframes jobsSpin{to{transform:rotate(360deg)}}
@keyframes jobsFill{to{width:100%}}
#modal-hub-list{display:none;position:fixed;inset:0;z-index:280;align-items:center;justify-content:center;padding:1rem}
#modal-hub-list.is-on{display:flex}
.hub-list-veil{position:absolute;inset:0;background:rgba(2,12,27,.55);backdrop-filter:blur(3px)}
.hub-list-panel{position:relative;z-index:1;width:min(640px,100%);max-height:min(82vh,720px);background:#fff;border-radius:1.15rem;box-shadow:0 24px 60px rgba(2,12,27,.28);display:flex;flex-direction:column;overflow:hidden}
.hub-list-head{padding:1rem 1.15rem .85rem;border-bottom:1px solid #e2e8f0;display:flex;align-items:flex-start;gap:.75rem}
.hub-list-head h3{margin:0;font-size:1.05rem;font-weight:900;color:#0b3d6e}
.hub-list-head p{margin:.2rem 0 0;font-size:.8rem;color:#64748b}
.hub-list-search-wrap{padding:.75rem 1rem;border-bottom:1px solid #e2e8f0}
.hub-list-search{width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:.55rem .75rem;font-size:.9rem;font-weight:700}
.hub-list-close{margin-left:auto;color:#94a3b8;font-size:1.15rem;background:transparent;border:0;cursor:pointer}
.hub-list-body{overflow:auto;padding:.65rem .85rem .85rem;flex:1}
.hub-list-row{display:grid;grid-template-columns:1fr auto;gap:.35rem .75rem;padding:.7rem .75rem;border:1px solid #e2e8f0;border-radius:.75rem;margin-bottom:.5rem;background:#f8fafc;width:100%;text-align:left;font:inherit;cursor:pointer}
.hub-list-row:hover{border-color:#93c5fd;background:#eff6ff}
.hub-list-code{font-weight:900;color:#0b3d6e;font-size:.88rem}
.hub-list-name{font-weight:750;color:#0f172a}
.hub-list-meta{font-size:.74rem;color:#64748b;grid-column:1/-1}
.hub-list-open{font-size:.72rem;font-weight:800;color:#2563eb}
.hub-list-empty{text-align:center;color:#94a3b8;padding:1.5rem}
#jobs-browse.is-off{display:none}
.jobs-detail{display:none;background:#fff;border:1px solid #e8eef7;border-radius:1.15rem;padding:1rem 1.1rem 1.15rem;box-shadow:0 10px 26px rgba(15,40,80,.07)}
.jobs-detail.is-on{display:block}
.jobs-detail-head{display:flex;justify-content:space-between;gap:.75rem;align-items:flex-start;margin-bottom:.85rem}
.jobs-detail-head strong{display:block;color:#0b3d6e;font-size:1.15rem}
.jobs-detail-head span{display:block;color:#64748b;font-size:.82rem;font-weight:700;margin-top:.15rem}
.jobs-detail-head button{background:#0b3d6e;border:0;color:#fff;border-radius:.7rem;padding:.45rem .9rem;font-weight:800;cursor:pointer;flex-shrink:0}
.jobs-head-acts{display:flex;gap:.45rem;flex-wrap:wrap}
.jobs-detail-head .jobs-edit{background:#d97706}
.jobs-id{display:flex;align-items:center;gap:.9rem;margin-bottom:.85rem;padding-bottom:.85rem;border-bottom:1px solid #e2e8f0}
.jobs-id img{width:5.6rem;height:5.6rem;border-radius:1.05rem;object-fit:cover;border:2px solid #bae6fd;background:#f1f5f9;flex-shrink:0;display:block}
.jobs-id-photo{padding:0;border:0;background:transparent;cursor:zoom-in;flex-shrink:0;position:relative;border-radius:1.05rem}
.jobs-id-photo:after{content:'\f00e';font-family:"Font Awesome 6 Free";font-weight:900;position:absolute;right:.2rem;bottom:.2rem;width:1.35rem;height:1.35rem;border-radius:999px;background:rgba(11,61,110,.88);color:#fff;font-size:.62rem;display:flex;align-items:center;justify-content:center}
.jobs-id-ph{width:5.6rem;height:5.6rem;border-radius:1.05rem;background:#eff6ff;color:#2563eb;display:inline-flex;align-items:center;justify-content:center;font-size:1.8rem;flex-shrink:0}
.jobs-photo-veil{position:fixed;inset:0;z-index:240;display:none;align-items:center;justify-content:center;background:rgba(7,18,40,.78);backdrop-filter:blur(8px);padding:1rem}
.jobs-photo-veil.is-on{display:flex}
.jobs-photo-box{position:relative;max-width:min(92vw,720px);max-height:88vh;display:flex;flex-direction:column;align-items:center;gap:.65rem}
.jobs-photo-stage{overflow:hidden;border-radius:1.1rem;background:#0b1230;max-width:100%;max-height:calc(88vh - 3.2rem);touch-action:none}
.jobs-photo-stage img{display:block;max-width:min(88vw,680px);max-height:calc(88vh - 3.4rem);object-fit:contain;transform-origin:center center;transition:transform .12s ease;cursor:grab;user-select:none}
.jobs-photo-tools{display:flex;align-items:center;gap:.4rem}
.jobs-photo-tools button{width:2.35rem;height:2.35rem;border:0;border-radius:999px;background:#fff;color:#0b3d6e;font-weight:900;cursor:pointer;box-shadow:0 8px 20px rgba(0,0,0,.2)}
.jobs-photo-tools .jobs-photo-close{width:auto;padding:0 .85rem;font-size:.82rem}
.jobs-id-meta b{display:block;color:#0b3d6e;font-size:1.05rem}
.jobs-id-meta span{display:block;color:#64748b;font-size:.78rem;font-weight:650}
.jobs-main{display:grid;grid-template-columns:minmax(0,1fr) minmax(240px,320px);gap:.9rem 1.1rem;align-items:start}
.jobs-dl{display:grid;grid-template-columns:minmax(0,34%) minmax(0,1fr);gap:.25rem .7rem;font-size:.88rem}
.jobs-dl dt{color:#64748b;font-weight:700;font-size:.72rem;text-transform:uppercase}
.jobs-dl dd{margin:0;font-weight:750;color:#0f172a;word-break:break-word}
.jobs-parrain{color:#1d4ed8;font-weight:800;text-decoration:none}
.jobs-parrain:hover{text-decoration:underline}
.jobs-qa{width:100%;margin:.75rem 0 0;border:1px solid #cbd5e1;border-radius:.75rem;padding:.55rem .7rem;font:inherit;font-size:.86rem;font-weight:750;color:#0f172a;background:#f8fafc}
.jobs-mot-title{margin:.85rem 0 .35rem;font-size:.78rem;font-weight:900;letter-spacing:.04em;text-transform:uppercase;color:#0b3d6e}
.jobs-motivation{white-space:pre-wrap;background:#f8fafc;border:1px solid #e2e8f0;border-radius:.75rem;padding:.7rem .8rem;margin:0;font-size:.86rem;max-height:7.2rem;overflow:hidden}
.jobs-motivation.is-open{max-height:none}
.jobs-mot-actions{display:block;margin-top:.45rem}
.jobs-mot-btn{display:block;width:100%;text-align:left;position:relative;border:1px solid #cbd5e1;border-radius:.75rem;padding:.55rem 2rem .55rem .7rem;font:inherit;font-size:.86rem;font-weight:750;color:#0f172a;background:#f8fafc;cursor:pointer}
.jobs-mot-btn:after{content:'\f078';font-family:"Font Awesome 6 Free";font-weight:900;position:absolute;right:.75rem;top:50%;transform:translateY(-50%);font-size:.7rem;color:#64748b}
.jobs-mot-btn.is-close{background:#f8fafc;color:#0f172a}
.jobs-mot-btn.is-close:after{content:'\f077'}
.jobs-docs{display:flex;flex-direction:column;gap:.55rem;margin:0}
.jobs-doc{display:flex;align-items:center;gap:.65rem;border:1px solid #dbeafe;border-radius:1rem;padding:.7rem .8rem;background:#f0f7ff}
.jobs-doc.is-off{opacity:.65}
.jobs-doc-ico{width:2.5rem;height:2.5rem;border-radius:.8rem;display:inline-flex;align-items:center;justify-content:center;background:#e0f2fe;color:#0369a1;flex-shrink:0}
.jobs-doc-title{font-weight:800;color:#0b3d6e;font-size:.86rem}
.jobs-doc-meta{margin:.12rem 0 0;font-size:.73rem;color:#64748b}
.jobs-doc a{margin-left:auto;color:#0369a1;font-size:.75rem;font-weight:800;text-decoration:none;white-space:nowrap}
.jobs-doc a.is-off{color:#94a3b8;pointer-events:none}
.jobs-acts{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.9rem}
.jobs-acts button{border:0;border-radius:.75rem;padding:.55rem .9rem;font-weight:800;cursor:pointer;color:#fff}
.jobs-acts .jobs-edit{background:#d97706}
.jobs-acts .rej{background:#e11d48}
.jobs-acts .ok{background:#059669}
.jobs-acts .ok:disabled{background:#94a3b8;cursor:not-allowed;opacity:.8}
.jobs-find{display:flex;align-items:center;gap:.6rem;margin:0 0 1rem;padding:.85rem .9rem;background:#fff;border:1px solid #e8eef7;border-radius:1.15rem;box-shadow:0 10px 26px rgba(15,40,80,.08)}
.jobs-find label{font-size:.78rem;font-weight:800;color:#0b3d6e;white-space:nowrap}
.jobs-find input{flex:1;min-width:0;height:46px;border:1.5px solid #dbe4ee;border-radius:.8rem;padding:0 .85rem;font:inherit;font-size:1rem;font-weight:800;letter-spacing:.06em;color:#0f172a;text-transform:uppercase}
.jobs-find input:focus{outline:none;border-color:#2563eb;box-shadow:0 0 0 4px rgba(37,99,235,.12)}
.jobs-find button{border:0;border-radius:.8rem;background:#0b3d6e;color:#fff;font:inherit;font-weight:800;padding:.7rem 1rem;cursor:pointer}
.jobs-find-err{display:none;margin:-.35rem 0 .9rem;color:#be123c;font-size:.82rem;font-weight:750}
.jobs-find-err.is-on{display:block}
.jobs-confirm{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;padding:1.2rem;background:rgba(8,18,40,.46)}
.jobs-confirm.is-on{display:flex}
.jobs-confirm-card{width:min(26rem,100%);background:#fff;border-radius:1.35rem;padding:1.35rem 1.25rem 1.15rem;box-shadow:0 28px 70px rgba(15,23,42,.28)}
.jobs-confirm-card h3{margin:0 0 .4rem;font-size:1.15rem;color:#0f172a}
.jobs-confirm-card p{margin:0 0 1.1rem;color:#475569;font-size:.95rem;line-height:1.45}
.jobs-confirm-acts{display:flex;justify-content:flex-end;gap:.55rem}
.jobs-confirm-acts button{border:0;border-radius:.8rem;padding:.65rem 1rem;font:inherit;font-weight:800;cursor:pointer}
.jobs-confirm-no{background:#f1f5f9;color:#0f172a}
.jobs-confirm-yes{background:#059669;color:#fff}
#pf-load.pf-ld-overlay{display:none;z-index:100000}
#pf-load.pf-ld-overlay.is-on{display:flex}
@media(max-width:900px){.hub-blocs,.jobs-main{grid-template-columns:1fr}.jobs-find{flex-wrap:wrap}}
</style>
<section class="jobs-wrap">
  <div id="jobs-browse">
  <form class="jobs-find" id="jobs-find" autocomplete="off">
    <label for="jobs-find-code">Code dossier</label>
    <input type="text" id="jobs-find-code" maxlength="11" placeholder="OE-000-000" inputmode="text" spellcheck="false">
    <button type="submit">Rechercher</button>
  </form>
  <p class="jobs-find-err" id="jobs-find-err">Le code doit être OE-XXX-XXX.</p>
  <div class="hub-blocs" id="jobs-kpis">
    <article class="hub-bloc b-job-new" role="button" tabindex="0" data-jobs-filter="nouveau">
      <span class="hub-bloc-tag">BLOC 01</span>
      <div class="hub-bloc-body">
        <span class="hub-bloc-ico"><i class="fa-solid fa-folder-open"></i></span>
        <span class="hub-bloc-label">Nouveau demande</span>
        <span class="hub-bloc-num" id="jobs-c-nouveau"><?= (int) ($c['nouveau'] ?? 0) ?></span>
      </div>
    </article>
    <article class="hub-bloc b-job-ok" role="button" tabindex="0" data-jobs-filter="approuve">
      <span class="hub-bloc-tag">BLOC 02</span>
      <div class="hub-bloc-body">
        <span class="hub-bloc-ico"><i class="fa-solid fa-circle-check"></i></span>
        <span class="hub-bloc-label">Traitement Terminé et Approuvé</span>
        <span class="hub-bloc-num" id="jobs-c-approuve"><?= (int) ($c['approuve'] ?? 0) ?></span>
      </div>
    </article>
    <article class="hub-bloc b-job-no" role="button" tabindex="0" data-jobs-filter="rejete">
      <span class="hub-bloc-tag">BLOC 03</span>
      <div class="hub-bloc-body">
        <span class="hub-bloc-ico"><i class="fa-solid fa-circle-xmark"></i></span>
        <span class="hub-bloc-label">Traitement Terminé et Rejeté</span>
        <span class="hub-bloc-num" id="jobs-c-rejete"><?= (int) ($c['rejete'] ?? 0) ?></span>
      </div>
    </article>
    <article class="hub-bloc b-job-fin" role="button" tabindex="0" data-jobs-filter="finale">
      <span class="hub-bloc-tag">BLOC 05</span>
      <div class="hub-bloc-body">
        <span class="hub-bloc-ico"><i class="fa-solid fa-award"></i></span>
        <span class="hub-bloc-label">Décission finale approuvée</span>
        <span class="hub-bloc-num" id="jobs-c-finale"><?= (int) ($c['finale'] ?? 0) ?></span>
      </div>
    </article>
    <article class="hub-bloc b-job-mail" role="button" tabindex="0" data-jobs-filter="mail24">
      <span class="hub-bloc-tag">BLOC 04</span>
      <div class="hub-bloc-body">
        <span class="hub-bloc-ico"><i class="fa-solid fa-envelope"></i></span>
        <span class="hub-bloc-label">Mail 24H non envoyé</span>
        <span class="hub-bloc-num" id="jobs-c-mail24"><?= (int) ($c['mail24'] ?? 0) ?></span>
      </div>
    </article>
  </div>
  </div>
  <div class="jobs-detail" id="jobs-detail"></div>
</section>
<div id="modal-hub-list" aria-hidden="true">
  <div class="hub-list-veil" id="hub-list-veil"></div>
  <div class="hub-list-panel" role="dialog">
    <div class="hub-list-head">
      <div>
        <h3 id="hub-list-title">Dossiers</h3>
        <p id="hub-list-desc"></p>
      </div>
      <button type="button" class="hub-list-close" id="hub-list-close" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="hub-list-search-wrap">
      <input type="search" id="hub-list-search" class="hub-list-search" placeholder="Code, nom ou e-mail…" autocomplete="off" />
    </div>
    <div class="hub-list-body" id="hub-list-body"></div>
    <button type="button" class="jobs-force" id="jobs-force-mail" hidden>Forcer l'envoi</button>
    <button type="button" class="jobs-rappel" id="jobs-rappel" hidden><span class="jobs-rappel-label">Envoyer rappel</span><span class="jobs-rappel-bar"></span></button>
    <p class="jobs-rappel-note" id="jobs-rappel-note" hidden></p>
  </div>
</div>
<div class="jobs-photo-veil" id="jobs-photo-veil" aria-hidden="true">
  <div class="jobs-photo-box">
    <div class="jobs-photo-stage" id="jobs-photo-stage">
      <img id="jobs-photo-full" alt="Photo du candidat en grand" />
    </div>
    <div class="jobs-photo-tools">
      <button type="button" id="jobs-photo-out" title="Zoom arrière"><i class="fa-solid fa-minus"></i></button>
      <button type="button" id="jobs-photo-in" title="Zoom avant"><i class="fa-solid fa-plus"></i></button>
      <button type="button" class="jobs-photo-close" id="jobs-photo-close">Fermer</button>
    </div>
  </div>
</div>
<div class="jobs-confirm" id="jobs-confirm" aria-hidden="true">
  <div class="jobs-confirm-card" role="dialog" aria-modal="true" aria-labelledby="jobs-confirm-title">
    <h3 id="jobs-confirm-title">Valider cet agent</h3>
    <p id="jobs-confirm-msg">Voulez-vous vraiment valider cet agent ?</p>
    <div class="jobs-confirm-acts">
      <button type="button" class="jobs-confirm-no" id="jobs-confirm-no">Annuler</button>
      <button type="button" class="jobs-confirm-yes" id="jobs-confirm-yes">Confirmer</button>
    </div>
  </div>
</div>
<?php
if (function_exists('pf_loader_css')) {
    echo '<style>' . pf_loader_css() . '</style>';
}
if (function_exists('pf_loader_markup')) {
    echo pf_loader_markup(array('id' => 'pf-load', 'text' => 'Chargement…'));
}
?>
<script>
window.PF_JOBS_BOOT = <?= $bootJson ?>;
window.PF_JOBS_OPEN = <?= json_encode($openDossier, JSON_UNESCAPED_UNICODE) ?>;
(function () {
  var boot = window.PF_JOBS_BOOT || {};
  var lists = boot.lists || {};
  var counts = boot.counts || {};
  var currentKey = 'nouveau';
  var currentRows = [];
  var titles = {
    nouveau: 'Nouveau demande',
    approuve: 'Traitement Terminé et Approuvé',
    rejete: 'Traitement Terminé et Rejeté',
    mail24: 'Mail 24H non envoyé',
    finale: 'Décission finale approuvée'
  };
  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  function paintCounts(c) {
    c = c || {};
    ['nouveau', 'approuve', 'rejete', 'mail24', 'finale'].forEach(function (k) {
      var el = $('jobs-c-' + k);
      if (el) el.textContent = String(c[k] || 0);
    });
  }
  function paintRows(rows) {
    var body = $('hub-list-body');
    if (!body) return;
    if (!rows.length) {
      body.innerHTML = '<p class="hub-list-empty">Aucun dossier dans ce bloc.</p>';
      return;
    }
    body.innerHTML = rows.map(function (r) {
      var oe = r.offre || r.code || '';
      var extra = [r.created_label || '', r.commune || ''].filter(Boolean).join(' · ');
      return '<button type="button" class="hub-list-row" data-open="' + esc(oe) + '">'
        + '<span class="hub-list-code">' + esc(oe || '—') + '</span>'
        + '<span class="hub-list-open">Ouvrir</span>'
        + '<span class="hub-list-name">' + esc(r.nom || '—') + '</span>'
        + '<span class="hub-list-meta">' + esc(extra) + '</span></button>';
    }).join('');
  }
  function closeModal() {
    var m = $('modal-hub-list');
    if (m) { m.classList.remove('is-on'); m.setAttribute('aria-hidden', 'true'); }
  }
  function openList(key) {
    currentKey = key;
    document.querySelectorAll('#jobs-kpis [data-jobs-filter]').forEach(function (b) {
      b.classList.toggle('is-on', b.getAttribute('data-jobs-filter') === key);
    });
    currentRows = lists[key] || [];
    $('hub-list-title').textContent = titles[key] || 'Dossiers';
    $('hub-list-desc').textContent = currentRows.length + ' dossier(s) dans ce bloc.';
    var force = $('jobs-force-mail');
    if (force) force.hidden = key !== 'mail24';
    var rappel = $('jobs-rappel');
    if (rappel) {
      rappel.hidden = key !== 'approuve';
      rappel.classList.remove('is-load');
      rappel.disabled = false;
      var lab = rappel.querySelector('.jobs-rappel-label');
      if (lab) lab.textContent = 'Envoyer rappel';
    }
    var note = $('jobs-rappel-note');
    if (note) { note.hidden = true; note.textContent = ''; note.classList.remove('is-err'); }
    $('hub-list-search').value = '';
    paintRows(currentRows);
    var m = $('modal-hub-list');
    m.classList.add('is-on');
    m.setAttribute('aria-hidden', 'false');
  }
  var rappelBtn = $('jobs-rappel');
  if (rappelBtn) rappelBtn.addEventListener('click', function () {
    if (rappelBtn.classList.contains('is-load')) return;
    var label = rappelBtn.querySelector('.jobs-rappel-label');
    var noteEl = $('jobs-rappel-note');
    rappelBtn.classList.add('is-load');
    rappelBtn.disabled = true;
    if (label) label.innerHTML = '<span class="jobs-rappel-spin"></span>Envoi en cours…';
    if (noteEl) { noteEl.hidden = true; noteEl.classList.remove('is-err'); }
    var wait = new Promise(function (resolve) { setTimeout(resolve, 5000); });
    Promise.all([fdAjax('rappel_approuve'), wait]).then(function (pair) {
      var j = pair[0];
      if (!noteEl) return;
      noteEl.hidden = false;
      if (!j || !j.success) {
        noteEl.classList.add('is-err');
        noteEl.textContent = (j && j.message) || 'L’envoi n’a pas abouti.';
        return;
      }
      noteEl.textContent = j.message || 'Les rappels ont été envoyés.';
    }).catch(function () {
      if (!noteEl) return;
      noteEl.hidden = false;
      noteEl.classList.add('is-err');
      noteEl.textContent = 'Erreur réseau. Les rappels n’ont pas été confirmés.';
    }).then(function () {
      rappelBtn.classList.remove('is-load');
      rappelBtn.disabled = false;
      if (label) label.textContent = 'Envoyer rappel';
    });
  });
  var forceBtn = $('jobs-force-mail');
  if (forceBtn) forceBtn.addEventListener('click', function () {
    forceBtn.disabled = true;
    fdAjax('force_mail24').then(function (j) {
      if (!j || !j.success) { alert((j && j.message) || 'Envoi impossible.'); return; }
      applyBoot(j);
      alert(j.message || 'Mails envoyés.');
      if (currentKey === 'mail24') openList('mail24');
    }).catch(function () { alert('Erreur réseau.'); }).then(function () { forceBtn.disabled = false; });
  });
  function applyBoot(data) {
    if (!data) return;
    lists = data.lists || lists;
    counts = data.counts || counts;
    paintCounts(counts);
  }
  function fdAjax(action, extra) {
    var fd = new FormData();
    fd.append('ajax', action);
    if (extra) Object.keys(extra).forEach(function (k) { fd.append(k, extra[k]); });
    return fetch('/offre-emploi.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }
  function fileUrl(code, kind, inline) {
    return '/offre-emploi.php?ajax=file&code=' + encodeURIComponent(code)
      + '&kind=' + encodeURIComponent(kind) + (inline ? '&inline=1' : '');
  }
  var pendingValidate = null;
  function closeValidate() {
    var box = $('jobs-confirm');
    if (box) { box.classList.remove('is-on'); box.setAttribute('aria-hidden', 'true'); }
    pendingValidate = null;
  }
  function askValidate(code, nom, btn) {
    pendingValidate = { code: code, btn: btn };
    var msg = $('jobs-confirm-msg');
    if (msg) msg.textContent = nom ? ('Voulez-vous vraiment valider ' + nom + ' ?') : 'Voulez-vous vraiment valider cet agent ?';
    var box = $('jobs-confirm');
    if (box) { box.classList.add('is-on'); box.setAttribute('aria-hidden', 'false'); }
  }
  var confirmNo = $('jobs-confirm-no');
  var confirmYes = $('jobs-confirm-yes');
  if (confirmNo) confirmNo.addEventListener('click', closeValidate);
  if (confirmYes) confirmYes.addEventListener('click', function () {
    var job = pendingValidate;
    closeValidate();
    if (!job || !job.code) return;
    if (job.btn) job.btn.disabled = true;
    var load = $('pf-load');
    if (load) load.classList.add('is-on');
    fdAjax('validate_agent', { code: job.code }).then(function (j) {
      j = j || {};
      if (load) load.classList.remove('is-on');
      if (!j.success) { alert(j.message || 'Validation impossible.'); return; }
      applyBoot(j);
      showBrowse(true);
      openList('finale');
    }).catch(function () {
      if (load) load.classList.remove('is-on');
      alert('Erreur réseau.');
    }).then(function () {
      if (job.btn) job.btn.disabled = false;
    });
  });
  function showBrowse(on) {
    var b = $('jobs-browse');
    var d = $('jobs-detail');
    if (b) b.classList.toggle('is-off', !on);
    if (d) {
      d.classList.toggle('is-on', !on);
      if (on) d.innerHTML = '';
    }
  }
  function showDetail(d) {
    closeModal();
    var el = $('jobs-detail');
    if (!el || !d) return;
    var oe = d.offre || d.code || '';
    var rej = d.bloc === 'rejete';
    var photoSrc = d.has_photo ? fileUrl(oe, 'photo', true) : '';
    var photoHtml = d.has_photo
      ? '<button type="button" class="jobs-id-photo" data-photo="' + esc(photoSrc) + '" title="Agrandir la photo"><img src="' + esc(photoSrc) + '" alt="Photo du candidat"></button>'
      : '<span class="jobs-id-ph"><i class="fa-solid fa-user"></i></span>';
    var cvOk = !!d.has_cv;
    var pieceOk = !!d.has_piece;
    showBrowse(false);
    var qs = [
      ['Êtes-vous capable de travailler comme agent de terrain ?', d.q_agent],
      ['Avez-vous l’expérience d’un marketing ambulant ou relationnel ?', d.q_marketing],
      ['Avez-vous déjà travaillé dans ces activités auparavant ?', d.q_avant],
      ['Pouvez-vous travailler sous pression et promouvoir nos offres ?', d.q_pression],
      ['Êtes-vous disponible toute la journée / aux heures de service ?', d.q_dispo]
    ];
    var qaOpts = qs.map(function (q) {
      return '<option>' + esc(q[0]) + ' — ' + esc(q[1] || '—') + '</option>';
    }).join('');
    var parrainTxt = 'Personne';
    if (String(d.parrain || '') === 'Un Agent' && String(d.code_agent || '').trim()) parrainTxt = String(d.code_agent).trim();
    else if (String(d.code_agent || '').trim() && String(d.parrain || '') !== 'Personne') parrainTxt = String(d.code_agent).trim();
    var parrainHtml = esc(parrainTxt);
    if (/^(AT|AB)-\d{3}-\d{3}$/.test(parrainTxt)) {
      var parrainHref = (parrainTxt.indexOf('AB-') === 0 ? '/agents/bureau.php?dossier=' : '/agents/terrain.php?dossier=') + encodeURIComponent(parrainTxt);
      parrainHtml = '<a class="jobs-parrain" href="' + parrainHref + '">' + esc(parrainTxt) + '</a>';
    }
    el.innerHTML = '<div class="jobs-detail-head"><div><strong>' + esc(oe || 'Dossier') + '</strong></div>'
      + '<div class="jobs-head-acts"><button type="button" class="jobs-edit" data-act="edit">Modifier dossier</button>'
      + '<button type="button" data-act="close">Fermer</button></div></div>'
      + '<div class="jobs-id">' + photoHtml
      + '<div class="jobs-id-meta"><b>' + esc(d.nom || '—') + '</b>'
      + '<span>' + esc(d.tel || '') + '</span><span>' + esc(d.email || '') + '</span></div></div>'
      + '<div class="jobs-main"><dl class="jobs-dl">'
      + '<dt>Code Agent</dt><dd>' + esc(d.at || '—') + '</dd>'
      + '<dt>Âge</dt><dd>' + esc(d.age || '—') + '</dd>'
      + '<dt>Parrain</dt><dd>' + parrainHtml + '</dd>'
      + '<dt>Téléphone</dt><dd>' + esc(d.tel || '—') + '</dd>'
      + '<dt>WhatsApp</dt><dd>' + esc(d.whatsapp || '—') + '</dd>'
      + '<dt>E-mail</dt><dd>' + esc(d.email || '—') + '</dd>'
      + '<dt>Commune</dt><dd>' + esc(d.commune || '—') + '</dd>'
      + '<dt>Secteur</dt><dd>' + esc(d.zones || '—') + '</dd>'
      + '<dt>Déposé</dt><dd>' + esc(d.created_label || '—') + ' (' + esc(String(d.hours || 0)) + ' h)</dd>'
      + '<dt>Sexe</dt><dd>' + esc(d.genre || '—') + '</dd>'
      + '</dl>'
      + '<div class="jobs-docs">'
      + '<div class="jobs-doc' + (cvOk ? '' : ' is-off') + '"><span class="jobs-doc-ico"><i class="fa-solid fa-file-pdf"></i></span>'
      + '<div><div class="jobs-doc-title">CV joint</div><p class="jobs-doc-meta">' + (cvOk ? 'PDF du candidat' : 'Aucun CV') + '</p></div>'
      + '<a class="' + (cvOk ? '' : 'is-off') + '" href="' + (cvOk ? esc(fileUrl(oe, 'cv', false)) : '#') + '"' + (cvOk ? ' download' : ' aria-disabled="true"') + '><i class="fa-solid fa-download"></i> Télécharger</a></div>'
      + '<div class="jobs-doc' + (pieceOk ? '' : ' is-off') + '"><span class="jobs-doc-ico"><i class="fa-solid fa-id-card"></i></span>'
      + '<div><div class="jobs-doc-title">Pièce d’identité</div><p class="jobs-doc-meta">' + (pieceOk ? 'Document du candidat' : 'Aucune pièce') + '</p></div>'
      + '<a class="' + (pieceOk ? '' : 'is-off') + '" href="' + (pieceOk ? esc(fileUrl(oe, 'piece', false)) : '#') + '"' + (pieceOk ? ' download' : ' aria-disabled="true"') + '><i class="fa-solid fa-download"></i> Télécharger</a></div>'
      + '</div></div>'
      + '<select class="jobs-qa" aria-label="Réponses Oui / Non du formulaire">' + qaOpts + '</select>'
      + '<div class="jobs-mot-title">Lettre de Motivation</div>'
      + '<div class="jobs-motivation" id="jobs-motivation">' + esc(d.motivation || '—') + '</div>'
      + '<div class="jobs-mot-actions"><button type="button" class="jobs-mot-btn" id="jobs-mot-open">Afficher tout</button>'
      + '<button type="button" class="jobs-mot-btn is-close" id="jobs-mot-close" hidden>Fermer</button></div>'
      + '<div class="jobs-acts">'
      + (rej
        ? '<button type="button" class="ok" data-act="restore">Remettre en traitement</button>'
        : '<button type="button" class="ok" data-act="validate_agent"' + (d.bloc === 'finale' ? ' disabled' : '') + '>Valider l\'agent</button>'
        + '<button type="button" class="rej" data-act="reject">Rejeter</button>')
      + '</div>';
    var motBox = document.getElementById('jobs-motivation');
    var motOpen = document.getElementById('jobs-mot-open');
    var motClose = document.getElementById('jobs-mot-close');
    function setMotivation(open) {
      if (!motBox) return;
      motBox.classList.toggle('is-open', !!open);
      if (motOpen) motOpen.hidden = !!open;
      if (motClose) motClose.hidden = !open;
    }
    if (motOpen) motOpen.addEventListener('click', function () { setMotivation(true); });
    if (motClose) motClose.addEventListener('click', function () { setMotivation(false); });
    var photoBtn = el.querySelector('[data-photo]');
    if (photoBtn) {
      photoBtn.addEventListener('click', function () { openPhoto(photoBtn.getAttribute('data-photo') || ''); });
    }
    el.querySelectorAll('[data-act]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var act = btn.getAttribute('data-act');
        if (act === 'close') { showBrowse(true); return; }
        if (act === 'validate_agent') {
          if (btn.disabled || d.bloc === 'finale') return;
          askValidate(oe, d.nom || '', btn);
          return;
        }
        if (act === 'edit') {
          btn.disabled = true;
          fdAjax('edit_link', { code: oe }).then(function (j) {
            if (!j || !j.success || !j.url) { alert((j && j.message) || 'Ouverture impossible.'); return; }
            window.open(j.url, '_blank', 'noopener');
          }).catch(function () { alert('Erreur réseau.'); }).then(function () { btn.disabled = false; });
          return;
        }
        fdAjax(act, { code: oe }).then(function (j) {
          if (!j || !j.success) { alert((j && j.message) || 'Action impossible.'); return; }
          if (act === 'reject' && j.message) alert(j.message);
          applyBoot(j);
          showBrowse(true);
        }).catch(function () { alert('Erreur réseau.'); });
      });
    });
  }
  var photoZoom = 1;
  var photoX = 0;
  var photoY = 0;
  var photoDrag = false;
  var dragSX = 0;
  var dragSY = 0;
  function applyPhotoZoom() {
    var img = $('jobs-photo-full');
    if (!img) return;
    img.style.transform = 'translate(' + photoX + 'px,' + photoY + 'px) scale(' + photoZoom + ')';
  }
  function openPhoto(src) {
    if (!src) return;
    var veil = $('jobs-photo-veil');
    var img = $('jobs-photo-full');
    if (!veil || !img) return;
    photoZoom = 1;
    photoX = 0;
    photoY = 0;
    img.src = src;
    applyPhotoZoom();
    veil.classList.add('is-on');
    veil.setAttribute('aria-hidden', 'false');
  }
  function closePhoto() {
    var veil = $('jobs-photo-veil');
    if (!veil) return;
    veil.classList.remove('is-on');
    veil.setAttribute('aria-hidden', 'true');
  }
  $('jobs-photo-close').addEventListener('click', closePhoto);
  $('jobs-photo-veil').addEventListener('click', function (e) {
    if (e.target === this) closePhoto();
  });
  $('jobs-photo-in').addEventListener('click', function () {
    photoZoom = Math.min(4, photoZoom + 0.35);
    applyPhotoZoom();
  });
  $('jobs-photo-out').addEventListener('click', function () {
    photoZoom = Math.max(1, photoZoom - 0.35);
    if (photoZoom === 1) { photoX = 0; photoY = 0; }
    applyPhotoZoom();
  });
  var stage = $('jobs-photo-stage');
  if (stage) {
    stage.addEventListener('wheel', function (e) {
      e.preventDefault();
      photoZoom = Math.min(4, Math.max(1, photoZoom + (e.deltaY < 0 ? 0.2 : -0.2)));
      if (photoZoom === 1) { photoX = 0; photoY = 0; }
      applyPhotoZoom();
    }, { passive: false });
    stage.addEventListener('pointerdown', function (e) {
      if (photoZoom <= 1) return;
      photoDrag = true;
      dragSX = e.clientX - photoX;
      dragSY = e.clientY - photoY;
      try { stage.setPointerCapture(e.pointerId); } catch (err) {}
    });
    stage.addEventListener('pointermove', function (e) {
      if (!photoDrag) return;
      photoX = e.clientX - dragSX;
      photoY = e.clientY - dragSY;
      applyPhotoZoom();
    });
    stage.addEventListener('pointerup', function () { photoDrag = false; });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closePhoto();
  });
  paintCounts(counts);
  function formatOe(raw) {
    var v = String(raw || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    var lead = '';
    if (v.indexOf('OE') === 0) lead = 'OE';
    else if (v.charAt(0) === 'O') lead = 'O';
    if (!lead) return '';
    var rest = v.slice(lead.length).replace(/\D/g, '').slice(0, 6);
    if (lead === 'O') return 'O';
    var out = lead;
    if (rest.length) out += '-' + rest.slice(0, 3);
    if (rest.length > 3) out += '-' + rest.slice(3);
    return out;
  }
  var findForm = $('jobs-find');
  var findInput = $('jobs-find-code');
  var findErr = $('jobs-find-err');
  var findLoad = $('pf-load');
  if (findInput) findInput.addEventListener('input', function () { findInput.value = formatOe(findInput.value); });
  if (findForm) findForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var code = formatOe(findInput ? findInput.value : '');
    if (findInput) findInput.value = code;
    var ok = /^OE-\d{3}-\d{3}$/.test(code);
    if (findErr) {
      findErr.textContent = 'Le code doit être OE-XXX-XXX.';
      findErr.classList.toggle('is-on', !ok);
    }
    if (!ok) return;
    if (findLoad) findLoad.classList.add('is-on');
    var wait = new Promise(function (resolve) { setTimeout(resolve, 3000); });
    Promise.all([fdAjax('get', { code: code }), wait]).then(function (pair) {
      var j = pair[0] || {};
      if (findLoad) findLoad.classList.remove('is-on');
      if (!j.success || !j.item) {
        if (findErr) {
          findErr.textContent = (j && j.message) || 'Ce dossier n’existe pas.';
          findErr.classList.add('is-on');
        }
        return;
      }
      if (findErr) findErr.classList.remove('is-on');
      showDetail(j.item);
    }).catch(function () {
      if (findLoad) findLoad.classList.remove('is-on');
      if (findErr) {
        findErr.textContent = 'Recherche impossible.';
        findErr.classList.add('is-on');
      }
    });
  });
  document.querySelectorAll('#jobs-kpis [data-jobs-filter]').forEach(function (b) {
    b.addEventListener('click', function () { openList(b.getAttribute('data-jobs-filter')); });
  });
  $('hub-list-close').addEventListener('click', closeModal);
  $('hub-list-veil').addEventListener('click', closeModal);
  $('hub-list-search').addEventListener('input', function () {
    var q = String(this.value || '').toLowerCase();
    paintRows(currentRows.filter(function (r) {
      return ((r.offre || r.code || '') + ' ' + r.nom + ' ' + r.email).toLowerCase().indexOf(q) !== -1;
    }));
  });
  var openNow = String(window.PF_JOBS_OPEN || '');
  if (/^OE-\d{3}-\d{3}$/.test(openNow)) {
    fdAjax('get', { code: openNow }).then(function (j) {
      if (j && j.success && j.item) showDetail(j.item);
    });
  }
  $('hub-list-body').addEventListener('click', function (e) {
    var btn = e.target.closest('[data-open]');
    if (!btn) return;
    var code = btn.getAttribute('data-open') || '';
    var known = null;
    currentRows.forEach(function (r) {
      if ((r.offre || r.code || '') === code) known = r;
    });
    if (known) showDetail(known);
    fdAjax('get', { code: code }).then(function (j) {
      if (j && j.success && j.item) showDetail(j.item);
    });
  });
})();
</script>
<?php
require __DIR__ . '/layout/footer.php';
