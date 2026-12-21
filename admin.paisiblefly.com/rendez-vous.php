<?php
/**
 * Rendez-vous — un seul fichier pour la racine du sous-domaine.
 * URL : https://admin.paisiblefly.com/rendez-vous.php
 * Données : mêmes JSON appointments/ que admin.php
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

function pf_rv_appt_dirs(): array
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $out = array();
    foreach (array($root . '/appointments', $root . '/generated/appointments') as $dir) {
        if (is_dir($dir)) {
            $out[] = $dir;
        }
    }
    return $out;
}

function pf_rv_parse_dt($raw, DateTimeZone $tz)
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    foreach (array('Y-m-d H:i:s', 'Y-m-d H:i') as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $raw, $tz);
        if ($dt instanceof DateTime) {
            return $dt;
        }
    }
    try {
        return new DateTime($raw, $tz);
    } catch (Throwable $e) {
        return null;
    }
}

function pf_rv_json(array $out): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

function pf_rv_norm_code(string $code): string
{
    $c = strtoupper(preg_replace('/[^A-Z0-9]/', '', $code) ?? '');
    if (preg_match('/^RDV(\d{6})$/', $c, $m)) {
        return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
    }
    return '';
}

function pf_rv_book_ok(): bool
{
    $path = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/PfRdvBook.php';
    if (!is_file($path)) {
        return false;
    }
    require_once $path;
    return class_exists('PfRdvBook', false);
}

/** @return array<string,string> */
function pf_rv_holidays(): array
{
    if (!pf_rv_book_ok()) {
        return array();
    }
    try {
        $h = PfRdvBook::rdcLegalHolidays();
        return is_array($h) ? $h : array();
    } catch (Throwable $e) {
        return array();
    }
}

function pf_rv_fmt_when(string $date, string $heure): string
{
    $d = trim($date);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) {
        $d = $m[3] . '/' . $m[2] . '/' . $m[1];
    }
    $h = trim($heure);
    return trim($d . ($h !== '' ? ' à ' . $h : ''));
}

/** @return array{file:string,data:array<string,mixed>}|null */
function pf_rv_find(string $code): ?array
{
    $code = pf_rv_norm_code($code);
    if ($code === '') {
        return null;
    }
    foreach (pf_rv_appt_dirs() as $dir) {
        $indexFile = $dir . '/_codes_index.json';
        if (is_file($indexFile)) {
            $index = json_decode((string) @file_get_contents($indexFile), true);
            if (is_array($index) && !empty($index[$code])) {
                $json = $dir . '/' . ltrim(str_replace('\\', '/', (string) $index[$code]), '/');
                if (is_file($json)) {
                    $data = json_decode((string) @file_get_contents($json), true);
                    if (is_array($data)) {
                        if (isset($data['appointment']) && is_array($data['appointment'])) {
                            $data = array_merge($data, $data['appointment']);
                        }
                        $data['code'] = $code;
                        return array('file' => $json, 'data' => $data);
                    }
                }
            }
        }
        $direct = $dir . '/' . $code . '.json';
        if (is_file($direct)) {
            $data = json_decode((string) @file_get_contents($direct), true);
            if (is_array($data)) {
                if (isset($data['appointment']) && is_array($data['appointment'])) {
                    $data = array_merge($data, $data['appointment']);
                }
                $data['code'] = $code;
                return array('file' => $direct, 'data' => $data);
            }
        }
    }
    foreach (pf_rv_appt_dirs() as $dir) {
        $scan = @scandir($dir);
        if (!is_array($scan)) {
            continue;
        }
        foreach ($scan as $base) {
            if ($base === '.' || $base === '..' || strcasecmp((string) $base, '_codes_index.json') === 0) {
                continue;
            }
            if (!preg_match('/\.json$/i', (string) $base)) {
                continue;
            }
            $file = $dir . '/' . $base;
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            if (isset($data['appointment']) && is_array($data['appointment'])) {
                $data = array_merge($data, $data['appointment']);
            }
            $got = pf_rv_norm_code((string) ($data['code'] ?? $data['rdv_code'] ?? $data['numero'] ?? ''));
            if ($got === $code) {
                $data['code'] = $code;
                return array('file' => $file, 'data' => $data);
            }
        }
    }
    return null;
}

function pf_rv_save(string $file, array $data): bool
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    return $json !== false && @file_put_contents($file, $json, LOCK_EX) !== false;
}

function pf_rv_mail_wrap(string $title, string $inner, string $accentHex, string $btnLabel = '', string $btnUrl = ''): string
{
    $accent = preg_replace('/[^#A-Fa-f0-9]/', '', $accentHex) ?: '#0b3d6e';
    $btn = '';
    if ($btnLabel !== '' && $btnUrl !== '') {
        $btn = '<p style="text-align:center;margin:28px 0 8px">'
            . '<a href="' . htmlspecialchars($btnUrl, ENT_QUOTES, 'UTF-8') . '" class="pf-mail-btn" '
            . 'style="display:inline-block;background:linear-gradient(135deg,' . $accent . ',#0ea5e9);color:#fff;'
            . 'text-decoration:none;font-weight:800;padding:14px 28px;border-radius:999px;letter-spacing:.02em">'
            . htmlspecialchars($btnLabel, ENT_QUOTES, 'UTF-8') . '</a></p>';
    }
    return '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>'
        . '<style>'
        . '@keyframes pfFade{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}'
        . '@keyframes pfShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
        . '@keyframes pfPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.04)}}'
        . 'body{margin:0;background:#eef3f9;font-family:Segoe UI,Arial,sans-serif;color:#0f172a}'
        . '.pf-mail-shell{padding:24px 12px}'
        . '.pf-mail-card{max-width:560px;margin:0 auto;background:#fff;border-radius:18px;overflow:hidden;'
        . 'box-shadow:0 18px 40px rgba(11,61,110,.14);animation:pfFade .7s ease}'
        . '.pf-mail-head{background:linear-gradient(120deg,#0b3d6e,#1565c0,#0ea5e9);background-size:180% 180%;'
        . 'animation:pfShine 4s ease infinite alternate;color:#fff;padding:22px 24px}'
        . '.pf-mail-btn{animation:pfPulse 2.4s ease-in-out infinite}'
        . '</style></head><body>'
        . '<div class="pf-mail-shell"><div class="pf-mail-card">'
        . '<div class="pf-mail-head"><div style="font-size:11px;letter-spacing:.14em;text-transform:uppercase;opacity:.85">Paisible Fly - Agency</div>'
        . '<h1 style="margin:8px 0 0;font-size:22px">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1></div>'
        . '<div style="padding:24px 26px 28px;line-height:1.55;font-size:15px">' . $inner . $btn
        . '<p style="margin:28px 0 0;font-size:12px;color:#64748b">110, Av. Lokolela · Kinshasa · infos@paisiblefly.com · +243 84 444 4486</p>'
        . '</div></div></div>'
        . '<script>document.addEventListener("DOMContentLoaded",function(){var c=document.querySelector(".pf-mail-card");'
        . 'if(c){c.style.opacity="1";}});</script>'
        . '</body></html>';
}

function pf_rv_send_mail(string $to, string $nom, string $subject, string $html, string $pdfPath = ''): bool
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $mailFile = $root . '/includes/PfMail.php';
    if (!is_file($mailFile)) {
        return false;
    }
    require_once $mailFile;
    if (!class_exists('PfMail', false)) {
        return false;
    }
    $to = strtolower(trim($to));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    try {
        if (method_exists('PfMail', 'createMailer')) {
            $m = PfMail::createMailer();
            $fromMail = (isset($m->From) && is_string($m->From) && $m->From !== '') ? $m->From : 'infos@paisiblefly.com';
            if (method_exists($m, 'setFrom')) {
                $m->setFrom($fromMail, 'Paisible Fly - Agency');
            } elseif (property_exists($m, 'FromName')) {
                $m->FromName = 'Paisible Fly - Agency';
            }
            $m->clearAddresses();
            if (method_exists($m, 'clearBCCs')) {
                $m->clearBCCs();
            }
            if (method_exists($m, 'clearAttachments')) {
                $m->clearAttachments();
            }
            $m->addAddress($to, $nom !== '' ? $nom : $to);
            $m->Subject = $subject;
            $m->isHTML(true);
            $m->Body = $html;
            $m->AltBody = trim(preg_replace('/\s+/', ' ', strip_tags($html)) ?? '');
            if ($pdfPath !== '' && is_file($pdfPath) && method_exists($m, 'addAttachment')) {
                $m->addAttachment($pdfPath, basename($pdfPath), 'base64', 'application/pdf');
            }
            $m->send();
            return true;
        }
        if (method_exists('PfMail', 'sendHtml')) {
            $atts = ($pdfPath !== '' && is_file($pdfPath)) ? array($pdfPath) : array();
            return (bool) PfMail::sendHtml($to, $nom !== '' ? $nom : $to, $subject, $html, $atts);
        }
    } catch (Throwable $e) {
        return false;
    }
    return false;
}

function pf_rv_rebuild_pdf(array $data): string
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $lib = $root . '/includes/PfRdvPdf.php';
    if (!is_file($lib)) {
        return '';
    }
    require_once $lib;
    if (!class_exists('PfRdvPdf', false) || !method_exists('PfRdvPdf', 'generate')) {
        return '';
    }
    try {
        $path = (string) PfRdvPdf::generate($data);
        return (is_file($path) ? $path : '');
    } catch (Throwable $e) {
        $code = pf_rv_norm_code((string) ($data['code'] ?? ''));
        if ($code !== '' && method_exists('PfRdvPdf', 'pathForCode')) {
            $p = PfRdvPdf::pathForCode($code);
            return is_file($p) ? $p : '';
        }
        return '';
    }
}

function pf_rv_admin_name(): string
{
    return trim((string) ($_SESSION['pf_admin_name'] ?? 'Admin'));
}

function pf_rv_row(array $data): array
{
    return array(
        'code' => (string) ($data['code'] ?? ''),
        'nom' => (string) ($data['nom'] ?? ''),
        'email' => (string) ($data['email'] ?? ''),
        'telephone' => (string) ($data['telephone'] ?? ''),
        'objet' => (string) ($data['objet'] ?? ''),
        'dossier' => (string) ($data['dossier'] ?? $data['dossier_number'] ?? $data['code_dossier'] ?? ''),
        'message' => (string) ($data['message'] ?? $data['notes'] ?? $data['commentaire'] ?? ''),
        'date_rdv' => (string) ($data['date_rdv'] ?? ''),
        'heure_rdv' => (string) ($data['heure_rdv'] ?? ''),
        'status' => (string) ($data['status'] ?? ''),
        'created_at' => (string) ($data['created_at'] ?? ''),
        'cancelled_at' => (string) ($data['cancelled_at'] ?? ''),
        'rescheduled' => !empty($data['rescheduled_at'])
            || strtolower(trim((string) ($data['status'] ?? ''))) === 'rescheduled',
        'no_show_at' => (string) ($data['no_show_at'] ?? ''),
        'rappel_ecoule' => (string) ($data['rappel_rdv_ecoule_at'] ?? ''),
        'rappel_ecoule_wa' => (string) ($data['rappel_rdv_ecoule_wa'] ?? ''),
        'rappel_ecoule_mail' => (string) ($data['rappel_rdv_ecoule_mail'] ?? ''),
    );
}

function pf_rv_stats(): array
{
    $tz = new DateTimeZone('Africa/Kinshasa');
    $now = new DateTime('now', $tz);
    $today = $now->format('Y-m-d');
    $cutoff = clone $now;
    $cutoff->modify('-24 hours');
    $buckets = array(
        'nouveaux' => array(), 'aujourdhui' => array(), 'prochains' => array(),
        'annulation' => array(), 'valides' => array(), 'rappels' => array(),
    );
    $files = array();
    foreach (pf_rv_appt_dirs() as $dir) {
        $scan = @scandir($dir);
        if (!is_array($scan)) {
            continue;
        }
        foreach ($scan as $base) {
            if ($base === '.' || $base === '..' || strcasecmp((string) $base, '_codes_index.json') === 0) {
                continue;
            }
            if (!preg_match('/\.json$/i', (string) $base)) {
                continue;
            }
            $files[$dir . DIRECTORY_SEPARATOR . $base] = true;
        }
        $indexFile = $dir . '/_codes_index.json';
        if (is_file($indexFile)) {
            $index = json_decode((string) @file_get_contents($indexFile), true);
            if (is_array($index)) {
                foreach ($index as $fname) {
                    $rel = ltrim(str_replace('\\', '/', (string) $fname), '/');
                    if ($rel !== '' && is_file($dir . '/' . $rel)) {
                        $files[$dir . '/' . $rel] = true;
                    }
                }
            }
        }
    }
    $ouverts = 0;
    $soon = array();
    foreach (array_keys($files) as $file) {
        $base = basename((string) $file);
        $raw = @file_get_contents($file);
        if ($raw === false || trim($raw) === '') {
            continue;
        }
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            continue;
        }
        if (isset($data['appointment']) && is_array($data['appointment'])) {
            $data = array_merge($data, $data['appointment']);
        }
        if (trim((string) ($data['code'] ?? '')) === '') {
            $data['code'] = trim((string) ($data['rdv_code'] ?? $data['numero'] ?? ''));
        }
        if (trim((string) ($data['code'] ?? '')) === '' && preg_match('/RDV/i', $base)) {
            $data['code'] = preg_replace('/\.json$/i', '', $base);
        }
        $hasPerson = trim((string) ($data['nom'] ?? $data['nom_complet'] ?? '')) !== ''
            || trim((string) ($data['email'] ?? '')) !== ''
            || trim((string) ($data['date_rdv'] ?? '')) !== '';
        if (trim((string) ($data['code'] ?? '')) === '' && trim((string) ($data['token'] ?? '')) === '' && !$hasPerson) {
            continue;
        }
        $status = strtolower(trim((string) ($data['status'] ?? 'pending')));
        $dateRdv = trim((string) ($data['date_rdv'] ?? ''));
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $dateRdv, $dm)) {
            $dateRdv = $dm[3] . '-' . $dm[2] . '-' . $dm[1];
            $data['date_rdv'] = $dateRdv;
        }
        $created = pf_rv_parse_dt($data['created_at'] ?? '', $tz);
        $isNew = ($created instanceof DateTime) && ($created > $cutoff);
        $isValidated = in_array($status, array('validated', 'valide', 'confirmed', 'done', 'completed'), true);
        $isPast = ($dateRdv !== '' && $dateRdv < $today);
        $isFuture = ($dateRdv !== '' && $dateRdv > $today);
        $isCancelled = $status === 'cancelled' || !empty($data['cancelled_at']);
        $isReported = $status === 'rescheduled' || !empty($data['rescheduled_at']);
        if ($dateRdv !== '' && $dateRdv >= $today && !$isValidated && !$isCancelled && !$isReported) {
            $ouverts++;
        }
        if (trim((string) ($data['nom'] ?? '')) === '' && trim((string) ($data['nom_complet'] ?? '')) !== '') {
            $data['nom'] = trim((string) $data['nom_complet']);
        }
        $row = pf_rv_row($data);
        $isNoShow = in_array($status, array('no_show', 'missed', 'non_respecte'), true) || !empty($data['no_show_at']);
        if ($status === 'cancelled') {
            $buckets['annulation'][] = $row;
            continue;
        }
        if ($isValidated) {
            $buckets['valides'][] = $row;
            continue;
        }
        if ($isPast || $isNoShow) {
            $buckets['rappels'][] = $row;
            continue;
        }
        if ($dateRdv === $today) {
            $buckets['aujourdhui'][] = $row;
            $heureRaw = trim((string) ($data['heure_rdv'] ?? ''));
            if (preg_match('/^(\d{1,2}):(\d{2})/', $heureRaw, $hm)) {
                $start = DateTime::createFromFormat('Y-m-d H:i', $today . ' ' . sprintf('%02d:%02d', (int) $hm[1], (int) $hm[2]), $tz);
                if ($start instanceof DateTime) {
                    $left = $start->getTimestamp() - $now->getTimestamp();
                    if ($left > 0 && $left <= 1800) {
                        $mins = (int) ceil($left / 60);
                        if ($mins < 1) {
                            $mins = 1;
                        }
                        $soon[] = array(
                            'code' => (string) ($row['code'] ?? ''),
                            'nom' => (string) ($row['nom'] ?? ''),
                            'heure' => $start->format('H:i'),
                            'minutes' => $mins,
                        );
                    }
                }
            }
        } elseif (!empty($row['rescheduled']) && $isFuture) {
            $buckets['prochains'][] = $row;
        } elseif ($isNew && $isFuture) {
            $buckets['nouveaux'][] = $row;
        } elseif ($isFuture) {
            $buckets['prochains'][] = $row;
        } else {
            $buckets['nouveaux'][] = $row;
        }
    }
    return array(
        'success' => true,
        'csrf' => class_exists('PfAdminSecurity', false) ? PfAdminSecurity::csrfToken() : (string) ($_SESSION['pf_csrf'] ?? ''),
        'wa_channel' => 'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22',
        'holidays' => pf_rv_holidays(),
        'counts' => array(
            'nouveaux' => count($buckets['nouveaux']),
            'aujourdhui' => count($buckets['aujourdhui']),
            'prochains' => count($buckets['prochains']),
            'annulation' => count($buckets['annulation']),
            'valides' => count($buckets['valides']),
            'rappels' => count($buckets['rappels']),
            'ouverts' => $ouverts,
        ),
        'soon' => $soon,
        'today_key' => $today,
        'nouveaux' => $buckets['nouveaux'],
        'aujourdhui' => $buckets['aujourdhui'],
        'prochains' => $buckets['prochains'],
        'annulation' => $buckets['annulation'],
        'valides' => $buckets['valides'],
        'rappels' => $buckets['rappels'],
        'all' => array_merge(
            $buckets['nouveaux'], $buckets['aujourdhui'], $buckets['prochains'],
            $buckets['annulation'], $buckets['valides'], $buckets['rappels']
        ),
    );
}

$ajaxAct = strtolower(trim((string) ($_GET['ajax'] ?? $_POST['ajax'] ?? '')));
if ($ajaxAct !== '') {
    if ($ajaxAct === 'badge') {
        $n = 0;
        try {
            $badge = pf_rv_stats();
            $n = (int) ($badge['counts']['ouverts'] ?? 0);
            $todayN = (int) ($badge['counts']['aujourdhui'] ?? 0);
            $soon = is_array($badge['soon'] ?? null) ? $badge['soon'] : array();
            $todayKey = (string) ($badge['today_key'] ?? '');
        } catch (Throwable $e) {
            $n = 0;
            $todayN = 0;
            $soon = array();
            $todayKey = '';
        }
        pf_rv_json(array(
            'success' => true,
            'count' => $n,
            'today' => $todayN,
            'today_key' => $todayKey,
            'soon' => $soon,
        ));
    }
    if ($ajaxAct === 'slots') {
        $date = trim((string) ($_GET['date'] ?? $_POST['date'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            pf_rv_json(array('success' => false, 'message' => 'Date invalide.'));
        }
        $slots = array();
        $holiday = null;
        if (pf_rv_book_ok()) {
            try {
                $slots = PfRdvBook::slotsForDate($date);
                $holiday = PfRdvBook::holidayLabel(new DateTime($date, new DateTimeZone('Africa/Kinshasa')));
            } catch (Throwable $e) {
                $slots = array();
            }
        }
        pf_rv_json(array(
            'success' => true,
            'date' => $date,
            'slots' => $slots,
            'holiday' => $holiday,
            'holidays' => pf_rv_holidays(),
        ));
    }

    $csrf = (string) ($_POST['csrf'] ?? '');
    $want = class_exists('PfAdminSecurity', false) ? PfAdminSecurity::csrfToken() : (string) ($_SESSION['pf_csrf'] ?? '');
    if ($want === '' || !hash_equals($want, $csrf)) {
        pf_rv_json(array('success' => false, 'message' => 'Session expirée. Rechargez la page.'));
    }

    $code = pf_rv_norm_code((string) ($_POST['code'] ?? ''));
    $found = $code !== '' ? pf_rv_find($code) : null;
    if ($found === null) {
        pf_rv_json(array('success' => false, 'message' => 'Rendez-vous introuvable.'));
    }
    $file = $found['file'];
    $data = $found['data'];
    $nom = trim((string) ($data['nom'] ?? $data['nom_complet'] ?? ''));
    $email = strtolower(trim((string) ($data['email'] ?? '')));
    $by = pf_rv_admin_name();

    if ($ajaxAct === 'reporter') {
        $cause = trim((string) ($_POST['cause'] ?? ''));
        $date = trim((string) ($_POST['date_rdv'] ?? ''));
        $heure = trim((string) ($_POST['heure_rdv'] ?? ''));
        if ($cause === '') {
            pf_rv_json(array('success' => false, 'message' => 'Indiquez la cause du report.'));
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $heure)) {
            pf_rv_json(array('success' => false, 'message' => 'Choisissez une nouvelle date et une heure.'));
        }
        if (pf_rv_book_ok()) {
            $allowed = PfRdvBook::slotsForDate($date);
            if (!in_array($heure, $allowed, true)) {
                pf_rv_json(array('success' => false, 'message' => 'Ce créneau n’est pas disponible.'));
            }
        }
        $oldDate = (string) ($data['date_rdv'] ?? '');
        $oldHeure = (string) ($data['heure_rdv'] ?? '');
        $data['previous_date_rdv'] = $oldDate;
        $data['previous_heure_rdv'] = $oldHeure;
        $data['date_rdv'] = $date;
        $data['heure_rdv'] = $heure;
        $data['status'] = 'rescheduled';
        $data['rescheduled_at'] = date('Y-m-d H:i:s');
        $data['reschedule_reason'] = $cause;
        $data['rescheduled_by'] = $by;
        $data['cancelled_at'] = '';
        $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
        if (is_file($root . '/includes/PfRdvReminders.php')) {
            require_once $root . '/includes/PfRdvReminders.php';
            if (class_exists('PfRdvReminders', false) && method_exists('PfRdvReminders', 'ensurePlan')) {
                PfRdvReminders::ensurePlan($data);
            }
        }
        if (!pf_rv_save($file, $data)) {
            pf_rv_json(array('success' => false, 'message' => 'Enregistrement impossible.'));
        }
        $pdfPath = pf_rv_rebuild_pdf($data);
        $when = pf_rv_fmt_when($date, $heure);
        $inner = '<p>Bonjour <strong>' . htmlspecialchars($nom !== '' ? $nom : 'client', ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
            . '<p>Votre rendez-vous <strong>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</strong> a été <strong>reporté</strong> par l’agence Paisible Fly.</p>'
            . '<p>Nouvelle date et heure : <strong style="color:#0b3d6e">' . htmlspecialchars($when, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
            . '<p>Cause du report : <em>' . htmlspecialchars($cause, ENT_QUOTES, 'UTF-8') . '</em>.</p>'
            . '<p>Votre code <strong>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</strong> n’a pas changé. Le PDF de confirmation (mis à jour) est joint à ce message.</p>';
        $html = pf_rv_mail_wrap('Rendez-vous reporté', $inner, '#d97706');
        $subject = 'Rendez-vous ' . $code . ' a été reporter par l’agence Paisible Fly';
        $mailOk = pf_rv_send_mail($email, $nom, $subject, $html, $pdfPath);
        pf_rv_json(array(
            'success' => true,
            'message' => $mailOk
                ? 'Rendez-vous reporté. Un e-mail a été envoyé au client.'
                : 'Date enregistrée, mais l’e-mail n’a pas pu partir.',
            'mail' => $mailOk,
            'row' => pf_rv_row($data),
        ));
    }

    if ($ajaxAct === 'annuler') {
        $cause = trim((string) ($_POST['cause'] ?? ''));
        if ($cause === '') {
            pf_rv_json(array('success' => false, 'message' => 'Indiquez la raison de l’annulation.'));
        }
        $data['status'] = 'cancelled';
        $data['cancelled_at'] = date('Y-m-d H:i:s');
        $data['cancel_reason'] = $cause;
        $data['cancelled_by'] = $by;
        if (!pf_rv_save($file, $data)) {
            pf_rv_json(array('success' => false, 'message' => 'Enregistrement impossible.'));
        }
        $inner = '<p>Bonjour <strong>' . htmlspecialchars($nom !== '' ? $nom : 'client', ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
            . '<p>L’administration Paisible Fly vient d’annuler votre rendez-vous <strong>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</strong></p>'
            . '<p>pour une cause de : <em>' . htmlspecialchars($cause, ENT_QUOTES, 'UTF-8') . '</em>.</p>'
            . '<p>Vous pouvez prendre un nouveau rendez-vous quand vous le souhaitez.</p>';
        $html = pf_rv_mail_wrap(
            'Rendez-vous annulé',
            $inner,
            '#be123c',
            'Prendre un nouveau rendez-vous',
            'https://paisiblefly.com/rendez-vous'
        );
        $subject = 'Rendez-vous annuler  code : ' . $code;
        $mailOk = pf_rv_send_mail($email, $nom, $subject, $html);
        pf_rv_json(array(
            'success' => true,
            'message' => $mailOk
                ? 'Rendez-vous annulé. Un e-mail a été envoyé au client.'
                : 'Annulation enregistrée, mais l’e-mail n’a pas pu partir.',
            'mail' => $mailOk,
            'row' => pf_rv_row($data),
        ));
    }

    if ($ajaxAct === 'valider') {
        $tzNow = new DateTimeZone('Africa/Kinshasa');
        $todayNow = (new DateTime('now', $tzNow))->format('Y-m-d');
        $dateNow = trim((string) ($data['date_rdv'] ?? ''));
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $dateNow, $dmNow)) {
            $dateNow = $dmNow[3] . '-' . $dmNow[2] . '-' . $dmNow[1];
        }
        if ($dateNow === '' || $dateNow !== $todayNow) {
            pf_rv_json(array(
                'success' => false,
                'message' => 'La validation n’est possible que le jour du rendez-vous.',
            ));
        }
        $data['status'] = 'validated';
        $data['validated_at'] = date('Y-m-d H:i:s');
        $data['validated_by'] = $by;
        if (!pf_rv_save($file, $data)) {
            pf_rv_json(array('success' => false, 'message' => 'Enregistrement impossible.'));
        }
        $when = pf_rv_fmt_when((string) ($data['date_rdv'] ?? ''), (string) ($data['heure_rdv'] ?? ''));
        $inner = '<p>Bonjour cher client <strong>' . htmlspecialchars($nom !== '' ? $nom : '', ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
            . '<p>Suite à votre rendez-vous respecté du <strong>' . htmlspecialchars($when, ENT_QUOTES, 'UTF-8') . '</strong>, '
            . 'notre équipe tient à vous remercier d’avoir honoré votre rendez-vous et de votre passage dans nos locaux.</p>'
            . '<p>Nous vous invitons à intégrer notre chaîne WhatsApp pour ne pas manquer nos offres.</p>';
        $html = pf_rv_mail_wrap(
            'Remerciement de votre passage',
            $inner,
            '#25D366',
            'Rejoindre la chaîne WhatsApp',
            'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22'
        );
        $subject = 'Remerciement de votre Passage au bureau';
        $mailOk = pf_rv_send_mail($email, $nom, $subject, $html);
        pf_rv_json(array(
            'success' => true,
            'message' => $mailOk
                ? 'Rendez-vous validé. E-mail de remerciement envoyé.'
                : 'Validation enregistrée, mais l’e-mail n’a pas pu partir.',
            'mail' => $mailOk,
            'row' => pf_rv_row($data),
        ));
    }

    pf_rv_json(array('success' => false, 'message' => 'Action inconnue.'));
}

$boot = array('success' => false, 'counts' => array(), 'all' => array());
try {
    $boot = pf_rv_stats();
} catch (Throwable $e) {
    $boot['message'] = $e->getMessage();
}
$c = is_array($boot['counts'] ?? null) ? $boot['counts'] : array();
$rdvJson = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
if ($rdvJson === false) {
    $rdvJson = '{}';
}

$rdvNotice = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/PfRdvDayNotice.php';
if (is_file($rdvNotice)) {
    require_once $rdvNotice;
    if (class_exists('PfRdvDayNotice', false)) {
        try {
            PfRdvDayNotice::run(false);
        } catch (Throwable $eNotice) {
        }
    }
}
$rdvElapsed = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/PfRdvElapsedNotice.php';
if (is_file($rdvElapsed)) {
    require_once $rdvElapsed;
    if (class_exists('PfRdvElapsedNotice', false)) {
        try {
            PfRdvElapsedNotice::run(false);
        } catch (Throwable $eElapsed) {
        }
    }
}

$pageTitle = 'Rendez-vous';
$pageNav = 'rdv';
require __DIR__ . '/layout/header.php';
?>
<style>
.app-content{padding:0 !important;background:#070b1c}
#view-rdv{
  position:relative;overflow:hidden;min-height:calc(100vh - 72px);
  padding:.9rem 1rem 1.4rem;background:#070b1c;
}
#view-rdv .rdv-bg-video{
  position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center;
  z-index:0;pointer-events:none;background:#070b1c;
}
#view-rdv::after{
  content:'';position:absolute;inset:0;z-index:1;pointer-events:none;
  background:rgba(7,11,28,.22);
}
.rdv-stage{position:relative;z-index:2;width:100%;max-width:1180px;margin:0 auto}
@media (prefers-reduced-motion: reduce){
  #view-rdv .rdv-bg-video{display:none}
}
.rdv-search-bar{margin:0 0 1.1rem;padding:1rem 1.1rem;border-radius:16px;background:linear-gradient(180deg,#fff,#f8fafc);border:1px solid #e2e8f0;box-shadow:0 8px 24px rgba(15,23,42,.04)}
.rdv-search-head{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.45rem}
.rdv-search-actions{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap}
.rdv-search-label{display:block;font-size:.75rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase;color:#64748b;margin:0}
.rdv-search-row{display:flex;gap:.55rem;flex-wrap:wrap}
.rdv-search-input{flex:1 1 180px;min-width:0;border:1.5px solid #cfd8e8;border-radius:12px;padding:.7rem .9rem;font-weight:800;letter-spacing:.5px;color:#0b3d6e;background:#fff;font-family:ui-monospace,Menlo,Consolas,monospace}
.rdv-search-btn{border:0;border-radius:12px;padding:.7rem 1.1rem;font-weight:800;font-size:.85rem;color:#fff;background:linear-gradient(135deg,#1d4ed8,#0b3d6e);cursor:pointer}
.rdv-search-hint{margin:.45rem 0 0;font-size:.75rem;color:#64748b;min-height:1em}
.rdv-search-hint.is-err{color:#be123c;font-weight:700}
.rdv-search-hint.is-ok{color:#047857;font-weight:700}
.rdv-reminders-btn{border:0;border-radius:12px;padding:.55rem .85rem;font-weight:800;font-size:.75rem;color:#fff;background:linear-gradient(135deg,#f59e0b,#d97706);display:inline-flex;align-items:center;gap:.35rem}
.rdv-refresh-btn{border:1px solid #cbd5e1;background:#fff;color:#0b3d6e;font-size:.75rem;font-weight:800;border-radius:.7rem;padding:.4rem .75rem;cursor:pointer}
.rdv-blocs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem}
.rdv-bloc{--rdv-a:#0b3d6e;--rdv-b:#1565c0;--rdv-glow:rgba(21,101,192,.35);position:relative;border-radius:1.25rem;padding:1.15rem 1.1rem;min-height:168px;overflow:hidden;cursor:pointer;border:1px solid rgba(255,255,255,.55);background:linear-gradient(145deg,#fff,#f8fafc);box-shadow:0 14px 36px rgba(15,40,80,.1)}
.rdv-bloc::before{content:'';position:absolute;inset:-40% -20% auto auto;width:160px;height:160px;border-radius:50%;background:radial-gradient(circle,var(--rdv-glow),transparent 70%);pointer-events:none}
.rdv-bloc::after{content:'';position:absolute;left:0;right:0;top:0;height:4px;background:linear-gradient(90deg,var(--rdv-a),var(--rdv-b),#e4c35a)}
.rdv-bloc-inner{position:relative;z-index:2;height:100%;display:flex;flex-direction:column;gap:.65rem}
.rdv-bloc-top{display:flex;align-items:center;justify-content:space-between}
.rdv-bloc-tag{font-size:.65rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#fff;background:linear-gradient(135deg,var(--rdv-a),var(--rdv-b));padding:.28rem .55rem;border-radius:999px}
.rdv-bloc-ico{width:44px;height:44px;border-radius:14px;display:flex;align-items:center;justify-content:center;color:var(--rdv-a);background:#fff}
.rdv-bloc-label{font-size:1.05rem;font-weight:800;color:#0f172a}
.rdv-bloc-num{font-size:2rem;font-weight:900;line-height:1;color:var(--rdv-a)}
.rdv-bloc-hint{margin-top:auto;font-size:.72rem;font-weight:600;color:#64748b}
.rdv-bloc.b-new{--rdv-a:#0369a1;--rdv-b:#0ea5e9;--rdv-glow:rgba(14,165,233,.38)}
.rdv-bloc.b-today{--rdv-a:#b45309;--rdv-b:#f59e0b;--rdv-glow:rgba(245,158,11,.4)}
.rdv-bloc.b-next{--rdv-a:#047857;--rdv-b:#10b981;--rdv-glow:rgba(16,185,129,.36)}
.rdv-bloc.b-cancel{--rdv-a:#be123c;--rdv-b:#f43f5e;--rdv-glow:rgba(244,63,94,.34)}
.rdv-bloc.b-valid{--rdv-a:#5b21b6;--rdv-b:#8b5cf6;--rdv-glow:rgba(139,92,246,.36)}
.rdv-bloc.b-remind{--rdv-a:#9a3412;--rdv-b:#ea580c;--rdv-glow:rgba(234,88,12,.38)}
.rdv-bloc.is-active{box-shadow:0 0 0 2px var(--rdv-a)}
.rdv-stage.is-fiche .rdv-search-bar,.rdv-stage.is-fiche .rdv-blocs{display:none}
#modal-rdv-list{display:none;position:fixed;inset:0;z-index:280;align-items:center;justify-content:center;padding:1rem}
#modal-rdv-list.is-on{display:flex}
.rdv-list-veil{position:absolute;inset:0;background:rgba(2,12,27,.55);backdrop-filter:blur(3px)}
.rdv-list-panel{position:relative;z-index:1;width:min(520px,100%);max-height:min(78vh,640px);background:#fff;border-radius:1.1rem;box-shadow:0 24px 60px rgba(2,12,27,.28);display:flex;flex-direction:column;overflow:hidden}
.rdv-list-head{padding:1rem 1.1rem .8rem;border-bottom:1px solid #e2e8f0;display:flex;align-items:flex-start;gap:.75rem}
.rdv-list-head h3{margin:0;font-size:1.02rem;font-weight:900;color:#0b3d6e}
.rdv-list-head p{margin:.2rem 0 0;font-size:.78rem;color:#64748b}
.rdv-list-close{margin-left:auto;border:0;background:transparent;color:#94a3b8;font-size:1.15rem;cursor:pointer}
.rdv-list-search-wrap{padding:.6rem 1rem;border-bottom:1px solid #e2e8f0}
.rdv-list-search{width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:.5rem .75rem;font-weight:700}
.rdv-list-body{overflow:auto;padding:.65rem .85rem .85rem;flex:1}
.rdv-list-row{display:grid;grid-template-columns:1fr auto;gap:.25rem .7rem;padding:.65rem .75rem;border:1px solid #e2e8f0;border-radius:.75rem;margin-bottom:.45rem;background:#f8fafc;width:100%;text-align:left;font:inherit;cursor:pointer}
.rdv-list-row:hover{border-color:#93c5fd;background:#eff6ff}
.rdv-list-code{font-weight:900;color:#0b3d6e;font-size:.86rem;font-family:ui-monospace,Menlo,Consolas,monospace}
.rdv-list-open{font-size:.72rem;font-weight:800;color:#2563eb}
.rdv-list-name{font-weight:750}
.rdv-list-meta{font-size:.74rem;color:#64748b;grid-column:1/-1}
.rdv-list-empty{text-align:center;color:#94a3b8;padding:1.4rem}
#view-rdv-fiche{display:none;margin-top:.25rem}
#view-rdv-fiche.is-on{display:block}
.rdv-fiche-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:1rem}
.rdv-fiche-code,.rdv-fiche-sub{font-size:1.2rem;font-weight:900;color:#fff !important;text-shadow:0 1px 8px rgba(0,0,0,.45)}
.rdv-fiche-sub{font-size:.82rem;font-weight:650;margin:.3rem 0 0}
.rdv-fiche-card{border:1px solid #e2e8f0;border-radius:1.15rem;background:linear-gradient(165deg,#fff,#f8fbff);padding:1.1rem 1.15rem;box-shadow:0 12px 28px rgba(11,61,110,.07);position:relative}
.rdv-fiche-card::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,#0b3d6e,#0ea5e9)}
.rdv-fiche-card h3{margin:0 0 .75rem;padding-bottom:.55rem;border-bottom:1px solid #e2e8f0;font-size:.76rem;font-weight:900;letter-spacing:.08em;text-transform:uppercase;color:#0b3d6e}
.rdv-fiche-body{display:grid;grid-template-columns:1fr minmax(210px,260px);gap:1rem;align-items:stretch}
.rdv-info-col{min-width:0}
.rdv-info-row{display:grid;grid-template-columns:38% 1fr;gap:.4rem;padding:.5rem .3rem;font-size:.9rem}
.rdv-info-row .k{color:#64748b;font-weight:700;font-size:.72rem;text-transform:uppercase}
.rdv-info-row .v{font-weight:750;word-break:break-word}
.rdv-dossier-link{color:#0b3d6e;font-weight:800;text-decoration:underline;text-underline-offset:2px}
.rdv-count{border-radius:1.15rem;min-height:168px;padding:.95rem .85rem;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.55rem;color:#fff;background:linear-gradient(155deg,#2563eb,#0b3d6e);box-shadow:0 12px 28px rgba(37,99,235,.28)}
.rdv-count.is-soon{background:linear-gradient(155deg,#d97706,#b45309)}
.rdv-count.is-now{background:linear-gradient(155deg,#047857,#065f46)}
.rdv-count.is-past{background:linear-gradient(155deg,#be123c,#9f1239)}
.rdv-count-label{margin:0;font-size:.68rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;opacity:.9}
.rdv-count-units{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.35rem;width:100%}
.rdv-count-unit{text-align:center;background:rgba(255,255,255,.14);border-radius:.7rem;padding:.4rem .15rem}
.rdv-count-num{font-size:1.28rem;font-weight:900;line-height:1.1;font-variant-numeric:tabular-nums}
.rdv-count-lab{display:block;margin-top:.15rem;font-size:.58rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;opacity:.85}
.rdv-count-status{margin:0;font-size:.78rem;font-weight:700;text-align:center;opacity:.95}
.rdv-fiche-actions{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.55rem;margin-top:1.1rem}
.rdv-act{border:0;border-radius:.85rem;padding:.8rem .6rem;font-weight:850;cursor:pointer;color:#fff}
.rdv-act-report{background:linear-gradient(135deg,#d97706,#f59e0b)}
.rdv-act-cancel{background:linear-gradient(135deg,#be123c,#f43f5e)}
.rdv-act-valid{background:linear-gradient(135deg,#047857,#10b981)}
.rdv-act:disabled{opacity:.45;cursor:not-allowed}
.rdv-act.is-busy{opacity:.7}
#modal-rdv-act{display:none;position:fixed;inset:0;z-index:320;align-items:center;justify-content:center;padding:1rem}
#modal-rdv-act.is-on{display:flex}
.rdv-act-veil{position:absolute;inset:0;background:rgba(2,12,27,.55);backdrop-filter:blur(4px)}
.rdv-act-panel{position:relative;z-index:1;width:min(560px,100%);max-height:min(88vh,760px);background:#fff;border-radius:1.15rem;box-shadow:0 24px 60px rgba(2,12,27,.3);display:flex;flex-direction:column;overflow:hidden}
.rdv-act-head{display:flex;align-items:flex-start;gap:.7rem;padding:1rem 1.1rem .85rem;border-bottom:1px solid #e2e8f0}
.rdv-act-head h3{margin:0;font-size:1.05rem;font-weight:900;color:#0b3d6e}
.rdv-act-head p{margin:.2rem 0 0;font-size:.78rem;color:#64748b}
.rdv-act-x{margin-left:auto;width:36px;height:36px;border:0;border-radius:10px;background:#f1f5f9;color:#334155;cursor:pointer;font-size:1.1rem}
.rdv-act-body{overflow:auto;padding:1rem 1.1rem 1.15rem;display:flex;flex-direction:column;gap:.85rem}
.rdv-act-lab{display:block;font-size:.72rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase;color:#64748b;margin:0 0 .35rem}
.rdv-act-body textarea{width:100%;min-height:88px;border:1.5px solid #cfd8e8;border-radius:12px;padding:.7rem .8rem;font:inherit;resize:vertical}
.rdv-cal-nav{display:flex;align-items:center;justify-content:space-between;gap:.5rem}
.rdv-cal-nav strong{font-size:.95rem;color:#0b3d6e}
.rdv-cal-nav button{border:1px solid #cbd5e1;background:#fff;border-radius:8px;width:32px;height:32px;cursor:pointer;font-weight:800}
.rdv-cal-dow,.rdv-cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px}
.rdv-cal-dow span{text-align:center;font-size:.65rem;font-weight:800;color:#94a3b8;text-transform:uppercase}
.rdv-cal-cell{border:1px solid #e2e8f0;background:#f8fafc;border-radius:8px;min-height:38px;font-size:.78rem;font-weight:750;cursor:pointer}
.rdv-cal-cell.is-out,.rdv-cal-cell.is-closed{opacity:.35;cursor:not-allowed;background:#f1f5f9}
.rdv-cal-cell.is-today{box-shadow:inset 0 0 0 1.5px #0ea5e9}
.rdv-cal-cell.is-sel{background:linear-gradient(135deg,#0b3d6e,#1565c0);color:#fff;border-color:#0b3d6e}
.rdv-slots{display:flex;flex-wrap:wrap;gap:.4rem}
.rdv-slot{border:1px solid #cbd5e1;background:#fff;border-radius:999px;padding:.35rem .7rem;font-size:.8rem;font-weight:800;cursor:pointer;color:#0b3d6e}
.rdv-slot.is-on{background:#0b3d6e;color:#fff;border-color:#0b3d6e}
.rdv-act-foot{display:flex;justify-content:flex-end;gap:.5rem;padding-top:.2rem}
.rdv-act-ok{border:0;border-radius:12px;padding:.7rem 1.1rem;font-weight:850;color:#fff;cursor:pointer}
.rdv-act-ok.report{background:linear-gradient(135deg,#d97706,#f59e0b)}
.rdv-act-ok.cancel{background:linear-gradient(135deg,#be123c,#f43f5e)}
.rdv-act-msg{min-height:1.1em;font-size:.8rem;font-weight:700;color:#be123c}
.rdv-toast{position:fixed;right:1rem;bottom:1rem;z-index:400;background:#0b3d6e;color:#fff;padding:.75rem 1rem;border-radius:12px;font-weight:750;box-shadow:0 12px 30px rgba(11,61,110,.3);display:none}
.rdv-toast.is-on{display:block}
@media(max-width:1100px){.rdv-blocs{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:860px){.rdv-fiche-body{grid-template-columns:1fr}}
@media(max-width:640px){.rdv-blocs,.rdv-fiche-actions{grid-template-columns:1fr}.rdv-search-head,.rdv-search-row{flex-direction:column}}
</style>
<section id="view-rdv">
  <video class="rdv-bg-video" id="rdv-bg-video" autoplay muted loop playsinline preload="metadata" aria-hidden="true">
    <source src="https://paisiblefly.com/rdv.mp4" type="video/mp4">
  </video>
  <div class="rdv-stage">
    <div class="rdv-search-bar">
      <div class="rdv-search-head">
        <label class="rdv-search-label" for="rdv-search-input">Numéro de rendez-vous</label>
        <div class="rdv-search-actions">
          <button type="button" class="rdv-reminders-btn" disabled><i class="fa-solid fa-bell"></i> Rappels auto</button>
          <button type="button" id="rdv-refresh" class="rdv-refresh-btn">Actualiser</button>
        </div>
      </div>
      <div class="rdv-search-row">
        <input type="text" id="rdv-search-input" class="rdv-search-input" maxlength="11" placeholder="RDV-XXX-XXX" autocomplete="off" inputmode="text" autocapitalize="characters" spellcheck="false" />
        <button type="button" id="rdv-search-btn" class="rdv-search-btn">Rechercher</button>
      </div>
      <p class="rdv-search-hint" id="rdv-search-hint"></p>
    </div>
    <div class="rdv-blocs">
      <article class="rdv-bloc b-new" data-rdv-bloc="nouveaux" role="button" tabindex="0">
        <div class="rdv-bloc-inner">
          <div class="rdv-bloc-top"><span class="rdv-bloc-tag">BLOC 1</span><span class="rdv-bloc-ico"><i class="fa-solid fa-star"></i></span></div>
          <div class="rdv-bloc-label">Nouveaux</div>
          <div class="rdv-bloc-num"><?= (int) ($c['nouveaux'] ?? 0) ?></div>
          <div class="rdv-bloc-hint">Entrés depuis moins de 24 h</div>
        </div>
      </article>
      <article class="rdv-bloc b-today" data-rdv-bloc="aujourdhui" role="button" tabindex="0">
        <div class="rdv-bloc-inner">
          <div class="rdv-bloc-top"><span class="rdv-bloc-tag">BLOC 2</span><span class="rdv-bloc-ico"><i class="fa-solid fa-calendar-day"></i></span></div>
          <div class="rdv-bloc-label">Aujourd'hui</div>
          <div class="rdv-bloc-num"><?= (int) ($c['aujourdhui'] ?? 0) ?></div>
          <div class="rdv-bloc-hint">Rendez-vous du jour</div>
        </div>
      </article>
      <article class="rdv-bloc b-next" data-rdv-bloc="prochains" role="button" tabindex="0">
        <div class="rdv-bloc-inner">
          <div class="rdv-bloc-top"><span class="rdv-bloc-tag">BLOC 3</span><span class="rdv-bloc-ico"><i class="fa-solid fa-calendar-week"></i></span></div>
          <div class="rdv-bloc-label">Prochains</div>
          <div class="rdv-bloc-num"><?= (int) ($c['prochains'] ?? 0) ?></div>
          <div class="rdv-bloc-hint">À venir (après 24 h)</div>
        </div>
      </article>
      <article class="rdv-bloc b-cancel" data-rdv-bloc="annulation" role="button" tabindex="0">
        <div class="rdv-bloc-inner">
          <div class="rdv-bloc-top"><span class="rdv-bloc-tag">BLOC 4</span><span class="rdv-bloc-ico"><i class="fa-solid fa-ban"></i></span></div>
          <div class="rdv-bloc-label">Annulation</div>
          <div class="rdv-bloc-num"><?= (int) ($c['annulation'] ?? 0) ?></div>
          <div class="rdv-bloc-hint">Rendez-vous annulés</div>
        </div>
      </article>
      <article class="rdv-bloc b-valid" data-rdv-bloc="valides" role="button" tabindex="0">
        <div class="rdv-bloc-inner">
          <div class="rdv-bloc-top"><span class="rdv-bloc-tag">BLOC 5</span><span class="rdv-bloc-ico"><i class="fa-solid fa-circle-check"></i></span></div>
          <div class="rdv-bloc-label">Rendez-vous Validés</div>
          <div class="rdv-bloc-num"><?= (int) ($c['valides'] ?? 0) ?></div>
          <div class="rdv-bloc-hint">Présentés et validés par l'agence</div>
        </div>
      </article>
      <article class="rdv-bloc b-remind" data-rdv-bloc="rappels" role="button" tabindex="0">
        <div class="rdv-bloc-inner">
          <div class="rdv-bloc-top"><span class="rdv-bloc-tag">BLOC 6</span><span class="rdv-bloc-ico"><i class="fa-solid fa-user-xmark"></i></span></div>
          <div class="rdv-bloc-label">Rendez-vous non respecté</div>
          <div class="rdv-bloc-num"><?= (int) ($c['rappels'] ?? 0) ?></div>
          <div class="rdv-bloc-hint">Jour passé · absence (non validé)</div>
        </div>
      </article>
    </div>
    <section id="view-rdv-fiche">
      <div class="rdv-fiche-head">
        <div>
          <div class="rdv-fiche-code" id="rdv-fiche-code">—</div>
          <p class="rdv-fiche-sub">Fiche rendez-vous</p>
        </div>
        <button type="button" id="rdv-fiche-back" class="rdv-refresh-btn">Retour aux blocs</button>
      </div>
      <div class="rdv-fiche-card">
        <h3>Détails du rendez-vous</h3>
        <div class="rdv-fiche-body">
          <div class="rdv-info-col">
            <div class="rdv-info-row"><span class="k">Nom</span><span class="v" id="rdv-fiche-nom">—</span></div>
            <div class="rdv-info-row"><span class="k">Objet du rendez-vous</span><span class="v" id="rdv-fiche-objet">—</span></div>
            <div class="rdv-info-row"><span class="k">Jour et heure</span><span class="v" id="rdv-fiche-when">—</span></div>
            <div class="rdv-info-row"><span class="k">Dossier existant</span><span class="v" id="rdv-fiche-dossier">—</span></div>
            <div class="rdv-info-row"><span class="k">E-mail</span><span class="v" id="rdv-fiche-email">—</span></div>
            <div class="rdv-info-row"><span class="k">Numéro de téléphone</span><span class="v" id="rdv-fiche-tel">—</span></div>
            <div class="rdv-info-row"><span class="k">Message</span><span class="v" id="rdv-fiche-message">—</span></div>
            <div class="rdv-info-row" id="rdv-fiche-relance-row" hidden><span class="k">Relance heure écoulée</span><span class="v" id="rdv-fiche-relance">—</span></div>
          </div>
          <aside class="rdv-count" id="rdv-count" aria-live="polite">
            <p class="rdv-count-label">Temps restant</p>
            <div class="rdv-count-units">
              <div class="rdv-count-unit"><span class="rdv-count-num" id="rdv-cd-d">00</span><span class="rdv-count-lab">Jours</span></div>
              <div class="rdv-count-unit"><span class="rdv-count-num" id="rdv-cd-h">00</span><span class="rdv-count-lab">Heures</span></div>
              <div class="rdv-count-unit"><span class="rdv-count-num" id="rdv-cd-m">00</span><span class="rdv-count-lab">Min</span></div>
              <div class="rdv-count-unit"><span class="rdv-count-num" id="rdv-cd-s">00</span><span class="rdv-count-lab">Sec</span></div>
            </div>
            <p class="rdv-count-status" id="rdv-count-status">Jusqu’au rendez-vous</p>
          </aside>
        </div>
        <div class="rdv-fiche-actions">
          <button type="button" class="rdv-act rdv-act-report" id="rdv-btn-reporter">Reporter ce rendez-vous</button>
          <button type="button" class="rdv-act rdv-act-cancel" id="rdv-btn-annuler">Annuler ce rendez-vous</button>
          <button type="button" class="rdv-act rdv-act-valid" id="rdv-btn-valider">Valider ce rendez-vous</button>
        </div>
      </div>
    </section>
  </div>
</section>
<div id="modal-rdv-list" aria-hidden="true">
  <div class="rdv-list-veil" id="rdv-list-veil"></div>
  <div class="rdv-list-panel" role="dialog">
    <div class="rdv-list-head">
      <div>
        <h3 id="rdv-list-title">Rendez-vous</h3>
        <p id="rdv-list-desc">Cliquez un rendez-vous pour ouvrir la fiche.</p>
      </div>
      <button type="button" class="rdv-list-close" id="rdv-list-close"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="rdv-list-search-wrap">
      <input type="search" id="rdv-list-search" class="rdv-list-search" placeholder="Code, nom ou objet…" autocomplete="off" />
    </div>
    <div class="rdv-list-body" id="rdv-list-body"></div>
  </div>
</div>
<div id="modal-rdv-act" aria-hidden="true">
  <div class="rdv-act-veil" id="rdv-act-veil"></div>
  <div class="rdv-act-panel" role="dialog" aria-modal="true">
    <div class="rdv-act-head">
      <div>
        <h3 id="rdv-act-title">Action</h3>
        <p id="rdv-act-sub">Le code du rendez-vous reste inchangé.</p>
      </div>
      <button type="button" class="rdv-act-x" id="rdv-act-close" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="rdv-act-body">
      <div>
        <label class="rdv-act-lab" for="rdv-act-cause" id="rdv-act-cause-lab">Cause</label>
        <textarea id="rdv-act-cause" maxlength="600" placeholder="Écrivez la raison…"></textarea>
      </div>
      <div id="rdv-act-cal-wrap">
        <label class="rdv-act-lab">Nouvelle date et heure</label>
        <div class="rdv-cal-nav">
          <button type="button" id="rdv-cal-prev" aria-label="Mois précédent">‹</button>
          <strong id="rdv-cal-label">—</strong>
          <button type="button" id="rdv-cal-next" aria-label="Mois suivant">›</button>
        </div>
        <div class="rdv-cal-dow" aria-hidden="true"><span>Lun</span><span>Mar</span><span>Mer</span><span>Jeu</span><span>Ven</span><span>Sam</span><span>Dim</span></div>
        <div class="rdv-cal-grid" id="rdv-cal-grid"></div>
        <label class="rdv-act-lab" style="margin-top:.7rem">Créneau</label>
        <div class="rdv-slots" id="rdv-act-slots"><span style="color:#94a3b8;font-size:.8rem">Choisissez un jour.</span></div>
      </div>
      <p class="rdv-act-msg" id="rdv-act-msg"></p>
      <div class="rdv-act-foot">
        <button type="button" class="rdv-act-ok report" id="rdv-act-ok">Confirmer</button>
      </div>
    </div>
  </div>
</div>
<div class="rdv-toast" id="rdv-toast" role="status"></div>
<script>
window.PF_RDV_BOOT = <?= $rdvJson ?>;
(function () {
  var boot = window.PF_RDV_BOOT || {};
  var titles = {nouveaux:'Nouveaux',aujourdhui:"Aujourd'hui",prochains:'Prochains',annulation:'Annulation',valides:'Rendez-vous Validés',rappels:'Rendez-vous non respecté'};
  var currentRows = [];
  var countTimer = null;
  var countTarget = 0;
  function $(id){ return document.getElementById(id); }
  function esc(s){return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
  function when(row){
    var d=String(row.date_rdv||'');
    var m=d.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if(m) d=m[3]+'/'+m[2]+'/'+m[1];
    if(row.heure_rdv) d=(d?d+' · ':'')+row.heure_rdv;
    return d||'—';
  }
  function closeList(){
    var m=$('modal-rdv-list');
    if(m){ m.classList.remove('is-on'); m.setAttribute('aria-hidden','true'); }
    document.querySelectorAll('.rdv-bloc').forEach(function(b){ b.classList.remove('is-active'); });
  }
  function paintRows(rows){
    var body=$('rdv-list-body');
    if(!body) return;
    if(!rows.length){ body.innerHTML='<p class="rdv-list-empty">Aucun rendez-vous dans ce bloc.</p>'; return; }
    body.innerHTML=rows.map(function(r){
      return '<button type="button" class="rdv-list-row" data-code="'+esc(r.code||'')+'">'
        +'<span class="rdv-list-code">'+esc(r.code||'—')+'</span>'
        +'<span class="rdv-list-open">Ouvrir</span>'
        +'<span class="rdv-list-name">'+esc(r.nom||'—')+'</span>'
        +'<span class="rdv-list-meta">'+esc(when(r)+(r.objet?' · '+r.objet:''))+'</span>'
        +'</button>';
    }).join('');
  }
  function openList(key, rows, title){
    currentRows = rows || [];
    $('rdv-list-title').textContent = title || titles[key] || 'Rendez-vous';
    $('rdv-list-desc').textContent = currentRows.length+' rendez-vous — cliquez pour ouvrir la fiche.';
    $('rdv-list-search').value = '';
    paintRows(currentRows);
    var m=$('modal-rdv-list');
    m.classList.add('is-on');
    m.setAttribute('aria-hidden','false');
    document.querySelectorAll('.rdv-bloc').forEach(function(b){ b.classList.toggle('is-active', b.getAttribute('data-rdv-bloc')===key); });
  }
  function showFiche(on){
    var stage=document.querySelector('.rdv-stage');
    var view=$('view-rdv-fiche');
    if(stage) stage.classList.toggle('is-fiche', !!on);
    if(view) view.classList.toggle('is-on', !!on);
    if(!on) stopCount();
  }
  function pad2(n){ return String(n<10?'0':'')+n; }
  function rdvTargetMs(row){
    var d=String(row.date_rdv||'').trim();
    var h=String(row.heure_rdv||'00:00').trim();
    var dm=d.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if(dm) d=dm[3]+'-'+dm[2]+'-'+dm[1];
    if(!/^\d{4}-\d{2}-\d{2}$/.test(d)) return 0;
    var hm=h.match(/^(\d{1,2}):(\d{2})/);
    h = hm ? (pad2(parseInt(hm[1],10))+':'+hm[2]) : '00:00';
    var t=Date.parse(d+'T'+h+':00+01:00');
    return isNaN(t)?0:t;
  }
  function paintCount(){
    var box=$('rdv-count'), st=$('rdv-count-status');
    if(!box) return;
    box.classList.remove('is-soon','is-now','is-past');
    if(!countTarget){
      $('rdv-cd-d').textContent=$('rdv-cd-h').textContent=$('rdv-cd-m').textContent=$('rdv-cd-s').textContent='00';
      st.textContent='Date du rendez-vous inconnue';
      return;
    }
    var diff=countTarget-Date.now();
    if(diff<=0){
      $('rdv-cd-d').textContent=$('rdv-cd-h').textContent=$('rdv-cd-m').textContent=$('rdv-cd-s').textContent='00';
      box.classList.add('is-past');
      st.textContent='Rendez-vous passé';
      stopCount();
      return;
    }
    var sec=Math.floor(diff/1000);
    var d=Math.floor(sec/86400); sec-=d*86400;
    var h=Math.floor(sec/3600); sec-=h*3600;
    var m=Math.floor(sec/60); sec-=m*60;
    $('rdv-cd-d').textContent=pad2(d);
    $('rdv-cd-h').textContent=pad2(h);
    $('rdv-cd-m').textContent=pad2(m);
    $('rdv-cd-s').textContent=pad2(sec);
    if(diff<=60*60*1000){ box.classList.add('is-now'); st.textContent='C’est bientôt l’heure'; }
    else if(diff<=24*60*60*1000){ box.classList.add('is-soon'); st.textContent='Dans moins de 24 h'; }
    else st.textContent='Jusqu’au rendez-vous';
  }
  function stopCount(){
    if(countTimer){ clearInterval(countTimer); countTimer=null; }
  }
  function startCount(row){
    stopCount();
    countTarget=rdvTargetMs(row);
    paintCount();
    if(countTarget && countTarget>Date.now()){
      countTimer=setInterval(paintCount, 1000);
    }
  }
  function openFiche(row){
    if(!row) return;
    closeList();
    applyRow(row);
    showFiche(true);
  }
  document.querySelectorAll('.rdv-bloc[data-rdv-bloc]').forEach(function(el){
    el.addEventListener('click', function(){
      var k=el.getAttribute('data-rdv-bloc');
      openList(k, boot[k]||[], titles[k]||k);
    });
  });
  $('rdv-list-close').addEventListener('click', closeList);
  $('rdv-list-veil').addEventListener('click', closeList);
  $('rdv-list-body').addEventListener('click', function(e){
    var btn=e.target.closest('.rdv-list-row');
    if(!btn) return;
    var code=String(btn.getAttribute('data-code')||'');
    var row=currentRows.filter(function(r){ return String(r.code||'')===code; })[0];
    openFiche(row);
  });
  $('rdv-list-search').addEventListener('input', function(){
    var q=String(this.value||'').toLowerCase().trim();
    if(!q){ paintRows(currentRows); return; }
    paintRows(currentRows.filter(function(r){
      return [r.code,r.nom,r.objet,r.email].join(' ').toLowerCase().indexOf(q)!==-1;
    }));
  });
  $('rdv-fiche-back').addEventListener('click', function(){ showFiche(false); });
  var refresh=$('rdv-refresh');
  if(refresh) refresh.addEventListener('click', function(){ location.reload(); });
  function maskRdv(raw){
    var digits=String(raw||'').replace(/\D/g,'').slice(0,6);
    if(!digits) return String(raw||'').length ? 'RDV-' : '';
    var out='RDV-'+digits.slice(0,3);
    if(digits.length>3) out+='-'+digits.slice(3);
    return out;
  }
  function search(){
    var input=$('rdv-search-input'), hint=$('rdv-search-hint');
    var q=String(input&&input.value||'').toUpperCase().replace(/[^A-Z0-9]/g,'');
    hint.className='rdv-search-hint';
    if(!q){ hint.textContent=''; return; }
    var hit=(boot.all||[]).filter(function(r){ return String(r.code||'').toUpperCase().replace(/[^A-Z0-9]/g,'').indexOf(q)!==-1; });
    if(!hit.length){ hint.classList.add('is-err'); hint.textContent='Aucun rendez-vous pour ce numéro.'; return; }
    hint.classList.add('is-ok'); hint.textContent=hit.length+' résultat(s).';
    if(hit.length===1) openFiche(hit[0]);
    else openList('search', hit, 'Recherche');
  }
  var btn=$('rdv-search-btn'), inp=$('rdv-search-input');
  if(btn) btn.addEventListener('click', search);
  if(inp){
    inp.addEventListener('focus', function(){ if(!inp.value) inp.value='RDV-'; });
    inp.addEventListener('input', function(){ var next=maskRdv(inp.value); if(inp.value!==next) inp.value=next; });
    inp.addEventListener('blur', function(){ if(inp.value==='RDV' || inp.value==='RDV-') inp.value=''; });
    inp.addEventListener('keydown', function(e){ if(e.key==='Enter'){ e.preventDefault(); search(); } });
  }

  var currentFiche = null;
  var actMode = '';
  var calCursor = new Date();
  var selDate = '';
  var selSlot = '';
  var holidays = boot.holidays || {};
  function toast(msg){
    var t=$('rdv-toast');
    if(!t){ window.alert(msg); return; }
    t.textContent=msg;
    t.classList.add('is-on');
    setTimeout(function(){ t.classList.remove('is-on'); }, 4200);
  }
  function ymd(d){
    return d.getFullYear()+'-'+pad2(d.getMonth()+1)+'-'+pad2(d.getDate());
  }
  function monthLabel(d){
    try { return d.toLocaleDateString('fr-FR',{month:'long',year:'numeric'}); }
    catch(e){ return (d.getMonth()+1)+'/'+d.getFullYear(); }
  }
  function dayStatus(iso){
    var p=iso.split('-');
    var d=new Date(parseInt(p[0],10), parseInt(p[1],10)-1, parseInt(p[2],10));
    if(d.getDay()===0) return {closed:true};
    if(holidays[iso]) return {closed:true};
    var t=new Date(); t.setHours(0,0,0,0);
    var max=new Date(t.getTime()); max.setDate(max.getDate()+30);
    if(d<t || d>max) return {closed:true};
    return {closed:false};
  }
  function paintCal(){
    var grid=$('rdv-cal-grid'), lab=$('rdv-cal-label');
    if(!grid) return;
    if(lab) lab.textContent=monthLabel(calCursor);
    var y=calCursor.getFullYear(), m=calCursor.getMonth();
    var first=new Date(y,m,1);
    var pad=(first.getDay()+6)%7;
    var html='';
    var today=ymd(new Date());
    for(var i=0;i<42;i++){
      var dd=new Date(y,m,1-pad+i);
      var iso=ymd(dd);
      var st=dayStatus(iso);
      var cls='rdv-cal-cell';
      if(dd.getMonth()!==m) cls+=' is-out';
      if(st.closed) cls+=' is-closed';
      if(iso===today) cls+=' is-today';
      if(iso===selDate) cls+=' is-sel';
      html+='<button type="button" class="'+cls+'" data-ymd="'+iso+'" '+(st.closed?'disabled':'')+'>'+dd.getDate()+'</button>';
    }
    grid.innerHTML=html;
  }
  function loadSlots(iso){
    var box=$('rdv-act-slots');
    if(!box) return;
    box.innerHTML='<span style="color:#94a3b8;font-size:.8rem">Chargement…</span>';
    selSlot='';
    fetch('/rendez-vous.php?ajax=slots&date='+encodeURIComponent(iso), {credentials:'same-origin', cache:'no-store'})
      .then(function(r){ return r.json(); })
      .then(function(j){
        if(j && j.holidays) holidays=j.holidays;
        var slots=(j && j.slots) || [];
        if(!slots.length){
          box.innerHTML='<span style="color:#be123c;font-size:.8rem">'+(j && j.holiday ? ('Férié : '+j.holiday) : 'Aucun créneau ce jour.')+'</span>';
          return;
        }
        box.innerHTML=slots.map(function(s){
          return '<button type="button" class="rdv-slot" data-slot="'+esc(s)+'">'+esc(s)+'</button>';
        }).join('');
      })
      .catch(function(){ box.innerHTML='<span style="color:#be123c;font-size:.8rem">Impossible de charger les heures.</span>'; });
  }
  function closeAct(){
    var m=$('modal-rdv-act');
    if(m){ m.classList.remove('is-on'); m.setAttribute('aria-hidden','true'); }
    actMode='';
  }
  function openAct(mode){
    if(!currentFiche){ toast('Ouvrez d’abord un rendez-vous.'); return; }
    actMode=mode;
    selDate=''; selSlot='';
    calCursor=new Date();
    $('rdv-act-cause').value='';
    $('rdv-act-msg').textContent='';
    var wrap=$('rdv-act-cal-wrap');
    var ok=$('rdv-act-ok');
    if(mode==='reporter'){
      $('rdv-act-title').textContent='Reporter ce rendez-vous';
      $('rdv-act-sub').textContent='Le code '+(currentFiche.code||'')+' reste le même. Le PDF est conservé (date mise à jour).';
      $('rdv-act-cause-lab').textContent='Cause du report';
      wrap.style.display='block';
      ok.className='rdv-act-ok report';
      ok.textContent='Confirmer le report';
      paintCal();
      $('rdv-act-slots').innerHTML='<span style="color:#94a3b8;font-size:.8rem">Choisissez un jour.</span>';
    } else {
      $('rdv-act-title').textContent='Annuler ce rendez-vous';
      $('rdv-act-sub').textContent='Le client recevra un e-mail avec un bouton pour reprendre rendez-vous.';
      $('rdv-act-cause-lab').textContent='Raison de l’annulation';
      wrap.style.display='none';
      ok.className='rdv-act-ok cancel';
      ok.textContent='Valider l’annulation';
    }
    var m=$('modal-rdv-act');
    m.classList.add('is-on');
    m.setAttribute('aria-hidden','false');
  }
  function applyRow(row){
    if(!row) return;
    currentFiche=row;
    $('rdv-fiche-code').textContent = row.code || '—';
    $('rdv-fiche-nom').textContent = row.nom || '—';
    $('rdv-fiche-objet').textContent = row.objet || '—';
    $('rdv-fiche-when').textContent = when(row);
    var dos = String(row.dossier || '').trim();
    var dosBox = $('rdv-fiche-dossier');
    if (dosBox) {
      if (/^(EEC|PP|PS|PB|AB|OE|DV|TV|TC|TA|BH|BB|AV|AT|V|B|N|P)-\d{3}-\d{3}$/.test(dos)) {
        var href = /^TV-/.test(dos)
          ? ('/tombola-visa.php?dossier=' + encodeURIComponent(dos))
          : (/^(OE|AT|AB)-/.test(dos)
            ? ('/offre-emploi.php?dossier=' + encodeURIComponent(dos))
            : ('https://paisiblefly.com/checking?code=' + encodeURIComponent(dos)));
        dosBox.innerHTML = '<a class="rdv-dossier-link" href="' + href + '">' + esc(dos) + '</a>';
      } else {
        dosBox.textContent = dos || '—';
      }
    }
    $('rdv-fiche-email').textContent = row.email || '—';
    $('rdv-fiche-tel').textContent = row.telephone || '—';
    $('rdv-fiche-message').textContent = row.message || '—';
    var relRow = $('rdv-fiche-relance-row');
    var rel = $('rdv-fiche-relance');
    if (relRow && rel) {
      var at = String(row.rappel_ecoule || '').trim();
      if (!at) {
        relRow.hidden = true;
      } else {
        var bits = [];
        if (row.rappel_ecoule_wa === 'ok') bits.push('WhatsApp envoyé');
        else if (row.rappel_ecoule_wa && row.rappel_ecoule_wa !== 'absent') bits.push('WhatsApp non parti');
        if (row.rappel_ecoule_mail === 'ok') bits.push('e-mail envoyé');
        else if (row.rappel_ecoule_mail && row.rappel_ecoule_mail !== 'absent') bits.push('e-mail non parti');
        rel.textContent = (bits.join(' · ') || 'Enregistrée') + ' · ' + at.replace('T', ' ').slice(0, 16);
        relRow.hidden = false;
      }
    }
    startCount(row);
    var st=String(row.status||'').toLowerCase();
    var cancelled = st==='cancelled' || !!row.cancelled_at;
    var validated = ['validated','valide','confirmed','done','completed'].indexOf(st)!==-1;
    $('rdv-btn-reporter').disabled = cancelled;
    $('rdv-btn-annuler').disabled = cancelled;
    var ymd = String(row.date_rdv||'').trim();
    var ymdM = ymd.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (ymdM) ymd = ymdM[3] + '-' + ymdM[2] + '-' + ymdM[1];
    var sameDay = ymd !== '' && ymd === String(boot.today_key||'');
    var validBtn = $('rdv-btn-valider');
    validBtn.disabled = cancelled || validated || !sameDay;
    validBtn.title = (!cancelled && !validated && !sameDay) ? 'La validation s’ouvre le jour du rendez-vous.' : '';
  }
  function postAct(body){
    var fd=new FormData();
    Object.keys(body).forEach(function(k){ fd.set(k, String(body[k]==null?'':body[k])); });
    fd.set('csrf', boot.csrf||'');
    return fetch('/rendez-vous.php', {method:'POST', body:fd, credentials:'same-origin', headers:{'Accept':'application/json'}})
      .then(function(r){ return r.json(); });
  }
  $('rdv-cal-grid').addEventListener('click', function(e){
    var b=e.target.closest('.rdv-cal-cell');
    if(!b || b.disabled) return;
    selDate=b.getAttribute('data-ymd')||'';
    paintCal();
    loadSlots(selDate);
  });
  $('rdv-act-slots').addEventListener('click', function(e){
    var b=e.target.closest('.rdv-slot');
    if(!b) return;
    selSlot=b.getAttribute('data-slot')||'';
    document.querySelectorAll('.rdv-slot').forEach(function(x){ x.classList.toggle('is-on', x===b); });
  });
  $('rdv-cal-prev').addEventListener('click', function(){ calCursor.setMonth(calCursor.getMonth()-1); paintCal(); });
  $('rdv-cal-next').addEventListener('click', function(){ calCursor.setMonth(calCursor.getMonth()+1); paintCal(); });
  $('rdv-act-close').addEventListener('click', closeAct);
  $('rdv-act-veil').addEventListener('click', closeAct);
  $('rdv-btn-reporter').addEventListener('click', function(){ openAct('reporter'); });
  $('rdv-btn-annuler').addEventListener('click', function(){ openAct('annuler'); });
  $('rdv-btn-valider').addEventListener('click', function(){
    if(!currentFiche) return;
    var b=$('rdv-btn-valider');
    if(b.disabled) return;
    b.disabled=true; b.classList.add('is-busy');
    postAct({ajax:'valider', code: currentFiche.code||''}).then(function(j){
      toast((j&&j.message)||'Terminé.');
      if(j&&j.row) applyRow(j.row);
      else b.disabled=false;
    }).catch(function(){ toast('Erreur réseau.'); b.disabled=false; }).then(function(){ b.classList.remove('is-busy'); });
  });
  $('rdv-act-ok').addEventListener('click', function(){
    var cause=String($('rdv-act-cause').value||'').trim();
    var msg=$('rdv-act-msg');
    msg.textContent='';
    if(!cause){ msg.textContent= actMode==='reporter' ? 'Écrivez la cause du report.' : 'Écrivez la raison de l’annulation.'; return; }
    var payload={ ajax: actMode, code: currentFiche&&currentFiche.code||'', cause: cause };
    if(actMode==='reporter'){
      if(!selDate || !selSlot){ msg.textContent='Choisissez une date et une heure.'; return; }
      payload.date_rdv=selDate;
      payload.heure_rdv=selSlot;
    }
    var ok=$('rdv-act-ok');
    ok.disabled=true;
    postAct(payload).then(function(j){
      if(!j || !j.success){ msg.textContent=(j&&j.message)||'Échec.'; return; }
      closeAct();
      toast(j.message||'OK');
      if(j.row) applyRow(j.row);
    }).catch(function(){ msg.textContent='Erreur réseau.'; }).then(function(){ ok.disabled=false; });
  });
})();
(function () {
  var v = document.getElementById('rdv-bg-video');
  if (!v) return;
  v.muted = true;
  v.addEventListener('error', function () {
    v.pause();
    v.removeAttribute('src');
    while (v.firstChild) v.removeChild(v.firstChild);
  });
  var p = v.play();
  if (p && p.catch) p.catch(function () {});
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
