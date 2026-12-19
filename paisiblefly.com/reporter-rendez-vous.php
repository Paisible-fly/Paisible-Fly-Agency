<?php
/**
 * Paisible Fly – Reporter un rendez-vous
 * URL propre : /reporter-rendez-vous?code=RDV-XXX-XXX (page autonome, hors iframe)
 */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

define('APPT_DIR', __DIR__ . '/appointments/');
define('LOG_FILE', __DIR__ . '/reminder_log.txt');
define('BASE_URL', 'https://paisiblefly.com');
define('MIN_MINUTES_AHEAD', 30);
define('MAX_DAYS_AHEAD', 30);
define('SLOT_DURATION', 30);

function writeLog(string $msg): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    @file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

function loadMailer(): void
{
    $roots = [
        __DIR__ . '/phpmailer/',
        __DIR__ . '/phpmailer/src/',
        __DIR__ . '/vendor/phpmailer/phpmailer/src/',
    ];
    foreach ($roots as $dir) {
        if (is_file($dir . 'PHPMailer.php')) {
            require_once $dir . 'Exception.php';
            require_once $dir . 'PHPMailer.php';
            require_once $dir . 'SMTP.php';
            return;
        }
    }
    throw new RuntimeException('PHPMailer introuvable.');
}

function pfRdvLoadMails(): void
{
    if (!class_exists('PfRdvMails', false) && is_file(__DIR__ . '/includes/PfRdvMails.php')) {
        require_once __DIR__ . '/includes/PfRdvMails.php';
    }
}

function pfRdvSmtp(): array
{
    $smtp = [
        'host' => 'smtp.hostinger.com',
        'port' => 465,
        'username' => 'infos@paisiblefly.com',
        'password' => '',
        'encryption' => 'ssl',
        'from_email' => 'infos@paisiblefly.com',
        'from_name' => 'Paisible Fly – Agency',
        'agency_email' => 'infos@paisiblefly.com',
    ];
    if (is_file(__DIR__ . '/includes/PfMail.php')) {
        require_once __DIR__ . '/includes/PfMail.php';
        if (class_exists('PfMail', false) && method_exists('PfMail', 'smtpConfig')) {
            $smtp = array_merge($smtp, PfMail::smtpConfig());
            if (method_exists('PfMail', 'agencyInbox')) {
                $smtp['agency_email'] = PfMail::agencyInbox();
            }
        }
    }
    if (trim((string) ($smtp['password'] ?? '')) === '') {
        $smtp['password'] = '';
    }
    return $smtp;
}

function buildMailer(): PHPMailer
{
    if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
        return PfMail::createMailer();
    }
    $smtp = pfRdvSmtp();
    $m = new PHPMailer(true);
    $m->isSMTP();
    $m->Host = (string) ($smtp['host'] ?? 'smtp.hostinger.com');
    $m->SMTPAuth = true;
    $m->Username = (string) ($smtp['username'] ?? '');
    $m->Password = (string) ($smtp['password'] ?? '');
    $enc = strtolower((string) ($smtp['encryption'] ?? 'ssl'));
    $m->SMTPSecure = ($enc === 'tls') ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
    $m->Port = (int) ($smtp['port'] ?? 465);
    $m->CharSet = 'UTF-8';
    $m->Timeout = 30;
    $from = (string) ($smtp['from_email'] ?? 'infos@paisiblefly.com');
    $m->setFrom($from, (string) ($smtp['from_name'] ?? 'Paisible Fly – Agency'));
    return $m;
}

function pfNormalizeRdvCode($raw): string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    $c = strtoupper(preg_replace('/[^A-Z0-9]/', '', $raw));
    if (preg_match('/^RDV(\d{6})$/', $c, $m)) {
        return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
    }
    if (preg_match('/^(\d{6})$/', $c, $m)) {
        return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
    }
    if (preg_match('/RDV.*?(\d{3}).*?(\d{3})/i', $raw, $m)) {
        return 'RDV-' . $m[1] . '-' . $m[2];
    }
    return '';
}

function pfRdvDigits(string $code): string
{
    $n = pfNormalizeRdvCode($code);
    return $n !== '' ? preg_replace('/\D/', '', $n) : preg_replace('/\D/', '', $code);
}

function pfIsValidEmail(string $email): bool
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $domain = substr(strrchr($email, '@') ?: '', 1);
    if ($domain === '' || strpos($domain, '.') === false) {
        return false;
    }
    $tld = substr(strrchr($domain, '.') ?: '', 1);
    return $tld !== '' && strlen($tld) >= 2;
}

function pfFindApptFileByCode(string $code): ?string
{
    $want = pfNormalizeRdvCode($code);
    $wantDigits = pfRdvDigits($code);
    if (($want === '' && $wantDigits === '') || !is_dir(APPT_DIR)) {
        return null;
    }
    $indexFile = APPT_DIR . '_codes_index.json';
    if (is_file($indexFile)) {
        $index = json_decode((string) @file_get_contents($indexFile), true);
        if (is_array($index)) {
            if ($want !== '' && !empty($index[$want]) && is_file(APPT_DIR . $index[$want])) {
                return APPT_DIR . $index[$want];
            }
            foreach ($index as $k => $fname) {
                $kNorm = pfNormalizeRdvCode((string) $k);
                $kDig = pfRdvDigits((string) $k);
                if (($want !== '' && $kNorm === $want) || ($wantDigits !== '' && $kDig === $wantDigits)) {
                    if (!empty($fname) && is_file(APPT_DIR . $fname)) {
                        return APPT_DIR . $fname;
                    }
                }
            }
        }
    }
    foreach (glob(APPT_DIR . '*.json') ?: [] as $f) {
        if (basename($f) === '_codes_index.json' || basename($f)[0] === '_') {
            continue;
        }
        $row = json_decode((string) @file_get_contents($f), true);
        if (!is_array($row)) {
            continue;
        }
        $got = pfNormalizeRdvCode($row['code'] ?? '');
        $gotDigits = pfRdvDigits((string) ($row['code'] ?? ''));
        if (($want !== '' && $got === $want) || ($wantDigits !== '' && strlen($wantDigits) === 6 && $gotDigits === $wantDigits)) {
            return $f;
        }
    }
    return null;
}

function pfSendRdvMail(
    string $toEmail,
    string $toName,
    array $tpl,
    bool $replyToClient = false,
    string $replyEmail = '',
    string $replyName = '',
    string $bccEmail = '',
    string $attachPath = '',
    string $attachIcsPath = ''
): void {
    if (!pfIsValidEmail($toEmail)) {
        throw new RuntimeException('Adresse e-mail destinataire invalide.');
    }
    if (is_file(__DIR__ . '/includes/PfMail.php')) {
        require_once __DIR__ . '/includes/PfMail.php';
    }
    $subject = (string) ($tpl['subject'] ?? 'Paisible Fly');
    $html = (string) ($tpl['html'] ?? '');
    $alt = (string) ($tpl['alt'] ?? strip_tags($html));
    if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
        $m = PfMail::createMailer();
    } else {
        loadMailer();
        $m = buildMailer();
    }
    $m->clearAddresses();
    if (method_exists($m, 'clearBCCs')) {
        $m->clearBCCs();
    }
    $m->addAddress($toEmail, $toName);
    if ($bccEmail !== '' && pfIsValidEmail($bccEmail) && strcasecmp($bccEmail, $toEmail) !== 0) {
        $m->addBCC($bccEmail, 'Paisible Fly');
    }
    if ($replyToClient && pfIsValidEmail($replyEmail)) {
        $m->addReplyTo($replyEmail, $replyName !== '' ? $replyName : $replyEmail);
    }
    $m->Subject = $subject;
    $m->isHTML(true);
    $m->Body = $html;
    $m->AltBody = $alt;
    if ($attachPath !== '' && is_file($attachPath)) {
        $m->addAttachment($attachPath, basename($attachPath), 'base64', 'application/pdf');
    }
    if ($attachIcsPath !== '' && is_file($attachIcsPath)) {
        $m->addAttachment(
            $attachIcsPath,
            basename($attachIcsPath),
            'base64',
            'text/calendar; method=REQUEST'
        );
    }
    $m->send();
    writeLog('[MAIL OK] → ' . $toEmail . ' | ' . $subject
        . ($attachPath !== '' && is_file($attachPath) ? ' +PDF' : '')
        . ($attachIcsPath !== '' && is_file($attachIcsPath) ? ' +ICS' : ''));
}

function pfMinBookDateTime(): DateTime
{
    $tz = new DateTimeZone('Africa/Kinshasa');
    $dt = new DateTime('now', $tz);
    $dt->modify('+' . MIN_MINUTES_AHEAD . ' minutes');
    return $dt;
}

function pfMaxBookDateTime(): DateTime
{
    $tz = new DateTimeZone('Africa/Kinshasa');
    $d = new DateTime('now', $tz);
    $d->setTime(23, 59, 59);
    $d->modify('+' . MAX_DAYS_AHEAD . ' days');
    return $d;
}

function pfPushRdvAdminNotif(string $type, string $title, string $body, string $code = ''): void
{
    $lib = __DIR__ . '/includes/PfAdminNotif.php';
    if (!is_file($lib)) {
        return;
    }
    require_once $lib;
    if (!class_exists('PfAdminNotif', false)) {
        return;
    }
    PfAdminNotif::push([
        'id' => 'rdv:' . $type . ':' . ($code !== '' ? $code . ':' : '') . date('YmdHis') . ':' . substr(md5((string) microtime(true)), 0, 5),
        'type' => $type,
        'title' => $title,
        'body' => $body,
        'scope' => 'all',
        'at' => date('c'),
    ]);
}

$state = 'form'; // form | done | cancelled | error
$error = '';
$appt = null;
$prefillCode = pfNormalizeRdvCode($_GET['code'] ?? ($_POST['code'] ?? ''));
$reasonPosted = trim((string) ($_POST['reason'] ?? ''));
$datePosted = trim((string) ($_POST['date_rdv'] ?? ''));
$heurePosted = trim((string) ($_POST['heure_rdv'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $code = pfNormalizeRdvCode($_POST['code'] ?? '');
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $dateRdv = trim((string) ($_POST['date_rdv'] ?? ''));
        $heureRdv = trim((string) ($_POST['heure_rdv'] ?? ''));
        $prefillCode = $code;
        $reasonPosted = $reason;
        $datePosted = $dateRdv;
        $heurePosted = $heureRdv;

        if ($code === '') {
            throw new RuntimeException('Code rendez-vous invalide. Format attendu : RDV-XXX-XXX.');
        }
        if ($reason === '' || strlen($reason) < 5) {
            throw new RuntimeException('Veuillez indiquer la raison du report (au moins quelques mots).');
        }
        if ($dateRdv === '' || $heureRdv === '' || !preg_match('/^\d{2}:\d{2}$/', $heureRdv)) {
            throw new RuntimeException('Choisissez une nouvelle date et une heure dans le calendrier.');
        }

        $tz = new DateTimeZone('Africa/Kinshasa');
        $rdvDt = DateTime::createFromFormat('Y-m-d H:i', $dateRdv . ' ' . $heureRdv, $tz);
        if (!$rdvDt) {
            throw new RuntimeException('Date ou heure invalide.');
        }
        if ($rdvDt < pfMinBookDateTime()) {
            throw new RuntimeException(
                'Le nouveau créneau doit être au moins ' . MIN_MINUTES_AHEAD
                . ' minutes à l’avance.'
            );
        }
        $maxDt = new DateTime('now', $tz);
        $maxDt->setTime(23, 59, 59);
        $maxDt->modify('+' . MAX_DAYS_AHEAD . ' days');
        if ($rdvDt > $maxDt) {
            throw new RuntimeException(
                'Impossible de reporter au-delà de ' . MAX_DAYS_AHEAD . ' jours.'
            );
        }
        $hm = explode(':', $heureRdv);
        $mins = ((int) ($hm[0] ?? 0)) * 60 + ((int) ($hm[1] ?? 0));
        $dow = (int) $rdvDt->format('w');
        if ($dow === 6) {
            if ($mins < 8 * 60 || $mins > 13 * 60) {
                throw new RuntimeException(
                    'Le samedi, les rendez-vous sont possibles de 8h00 à 13h00 (fermeture à 13h30). Choisissez un autre créneau.'
                );
            }
        } elseif ($mins < 8 * 60 || $mins >= 16 * 60) {
            throw new RuntimeException(
                'Les rendez-vous sont possibles de 8h00 à 15h30 en semaine. Choisissez un autre créneau.'
            );
        }
        if ($mins % 30 !== 0) {
            throw new RuntimeException('Heure de rendez-vous invalide (créneaux de 30 minutes).');
        }

        $file = pfFindApptFileByCode($code);
        if (!$file) {
            throw new RuntimeException('Aucun rendez-vous trouvé pour ce code.');
        }

        $appt = json_decode((string) @file_get_contents($file), true);
        if (!is_array($appt)) {
            throw new RuntimeException('Dossier rendez-vous illisible. Contactez l’agence.');
        }

        if (($appt['status'] ?? '') === 'cancelled') {
            $state = 'cancelled';
        } else {
            loadMailer();
            pfRdvLoadMails();

            $prevDate = (string) ($appt['date_rdv'] ?? '');
            $prevHeure = (string) ($appt['heure_rdv'] ?? '');

            $appt['previous_date_rdv'] = $prevDate;
            $appt['previous_heure_rdv'] = $prevHeure;
            $appt['date_rdv'] = $dateRdv;
            $appt['heure_rdv'] = $heureRdv;
            $appt['status'] = 'rescheduled';
            $appt['rescheduled_at'] = date('Y-m-d H:i:s');
            $appt['reschedule_reason'] = $reason;
            $appt['rescheduled_by'] = 'client';
            $appt['reminder_sent'] = false;
            $appt['reminder_1d_sent'] = false;
            $appt['reminder_45m_sent'] = false;
            unset(
                $appt['reminded_at'],
                $appt['reminded_1d_at'],
                $appt['reminder_plan'],
                $appt['no_show_at'],
                $appt['no_show_mail_sent'],
                $appt['no_show_mail_sent_at'],
                $appt['no_show_mail_error'],
                $appt['previous_status']
            );
            if (is_file(__DIR__ . '/includes/PfRdvReminders.php')) {
                require_once __DIR__ . '/includes/PfRdvReminders.php';
                PfRdvReminders::ensurePlan($appt);
            }

            file_put_contents($file, json_encode($appt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            writeLog('Report client ' . $code . ' – ' . ($appt['nom'] ?? '') . ' → ' . $dateRdv . ' ' . $heureRdv);

            $pdfPath = '';
            $icsPath = '';
            try {
                if (is_file(__DIR__ . '/includes/PfRdvPdf.php')) {
                    require_once __DIR__ . '/includes/PfRdvPdf.php';
                    if (class_exists('PfRdvPdf', false)) {
                        $pdfPath = PfRdvPdf::generate($appt);
                        if (method_exists('PfRdvPdf', 'generateIcs')) {
                            $icsPath = PfRdvPdf::generateIcs($appt);
                        }
                        if (!isset($_SESSION['pf_rdv_pdf_appt']) || !is_array($_SESSION['pf_rdv_pdf_appt'])) {
                            $_SESSION['pf_rdv_pdf_appt'] = [];
                        }
                        $_SESSION['pf_rdv_pdf_appt'][$code] = $appt;
                    }
                }
            } catch (Throwable $e) {
                writeLog('[ERREUR PDF report] ' . $e->getMessage());
                $pdfPath = '';
                $icsPath = '';
            }

            $gcalLib = __DIR__ . '/includes/PfRdvGoogleCalendar.php';
            if (is_file($gcalLib)) {
                require_once $gcalLib;
                if (class_exists('PfRdvGoogleCalendar', false) && PfRdvGoogleCalendar::isConfigured()) {
                    PfRdvGoogleCalendar::storePending([
                        'code' => $code,
                        'nom' => (string) ($appt['nom'] ?? ''),
                        'email' => (string) ($appt['email'] ?? ''),
                        'objet' => (string) ($appt['objet'] ?? 'Rendez-vous'),
                        'date_rdv' => $dateRdv,
                        'heure_rdv' => $heureRdv,
                    ]);
                    $_SESSION['pf_rdv_gcal_offer'] = true;
                }
            }

            $smtp = pfRdvSmtp();
            $agency = 'infos@paisiblefly.com';
            if (class_exists('PfMail', false) && method_exists('PfMail', 'agencyInbox')) {
                $agency = PfMail::agencyInbox() ?: $agency;
            } else {
                $agency = (string) ($smtp['agency_email'] ?? $agency);
            }
            $email = (string) ($appt['email'] ?? '');
            $nom = (string) ($appt['nom'] ?? '');

            try {
                $tplA = PfRdvMails::rescheduleAgencyClient($appt);
                pfSendRdvMail($agency, 'Paisible Fly', $tplA, true, $email, $nom);
            } catch (Throwable $e) {
                writeLog('[ERREUR mail agence report] ' . $e->getMessage());
            }

            if (pfIsValidEmail($email)) {
                try {
                    $tplC = PfRdvMails::rescheduleClient($appt);
                    pfSendRdvMail($email, $nom, $tplC, false, '', '', '', $pdfPath, $icsPath);
                } catch (Throwable $e) {
                    writeLog('[ERREUR mail client report] ' . $e->getMessage());
                }
            }

            pfPushRdvAdminNotif(
                'rdv_reschedule',
                'RDV reporté (client)',
                $nom . ' a reporté ' . $code . ' → ' . PfRdvMails::fmtDate($dateRdv) . ' · ' . $heureRdv . '.',
                $code
            );

            $state = 'done';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $state = 'error';
    }
} elseif ($prefillCode !== '') {
    $file = pfFindApptFileByCode($prefillCode);
    if ($file) {
        $tmp = json_decode((string) @file_get_contents($file), true);
        if (is_array($tmp)) {
            $appt = $tmp;
            if (($appt['status'] ?? '') === 'cancelled') {
                $state = 'cancelled';
            }
        }
    }
}

$esc = static function ($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};
$fmtDate = static function ($iso) {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $iso, $m)) {
        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }
    return (string) $iso;
};

$pfKinTz = new DateTimeZone('Africa/Kinshasa');
$pfKinNow = new DateTime('now', $pfKinTz);
$pfKinMinBook = pfMinBookDateTime();
$pfKinMaxBook = pfMaxBookDateTime();
$pfKinOffset = $pfKinNow->format('P');
$pfKinToday = $pfKinNow->format('Y-m-d');
$pfKinDow = (int) $pfKinNow->format('w');
$pfKinY = (int) $pfKinNow->format('Y');
$pfKinM = (int) $pfKinNow->format('n') - 1;
$pfKinD = (int) $pfKinNow->format('j');

$successCode = '';
$pdfHref = '';
$gcalOffer = false;
$gcalAddUrl = '/rendez-vous?action=gcal_add';
if ($state === 'done' && is_array($appt)) {
    $successCode = pfNormalizeRdvCode((string) ($appt['code'] ?? $prefillCode));
    if ($successCode !== '') {
        $pdfHref = '/rdv-pdf?code=' . rawurlencode($successCode) . '&download=1';
    }
    if (!empty($_SESSION['pf_rdv_gcal_offer']) && !empty($_SESSION['pf_rdv_gcal_pending'])) {
        $gcalLib = __DIR__ . '/includes/PfRdvGoogleCalendar.php';
        if (is_file($gcalLib)) {
            require_once $gcalLib;
            if (class_exists('PfRdvGoogleCalendar', false) && PfRdvGoogleCalendar::isConfigured()) {
                $gcalOffer = true;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reporter un rendez-vous – Paisible Fly</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',Roboto,sans-serif;min-height:100vh;color:#1e293b;background:#e8eef8}
    .page{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:28px 14px;position:relative;overflow:hidden;background:#0b3d6e}
    .bg-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none}
    .bg-overlay{position:absolute;inset:0;z-index:1;background:linear-gradient(160deg,rgba(11,61,110,.78) 0%,rgba(21,101,192,.55) 55%,rgba(230,81,0,.42) 140%)}
    .card{position:relative;z-index:2;width:100%;max-width:720px;background:rgba(255,255,255,0.9);backdrop-filter:blur(12px);border:1px solid rgba(255,255,255,0.5);border-radius:22px;padding:28px 24px;box-shadow:0 24px 70px rgba(0,0,0,.28);animation:in .5s ease both}
    @keyframes in{from{opacity:0;transform:translateY(16px) scale(.98)}to{opacity:1;transform:none}}
    .brand{display:flex;align-items:center;gap:12px;margin-bottom:14px}
    .brand .ic{width:48px;height:48px;border-radius:14px;background:linear-gradient(135deg,#1d4ed8,#0b3d6e);color:#fff;display:flex;align-items:center;justify-content:center;font-size:20px;box-shadow:0 10px 24px rgba(11,61,110,.35)}
    h1{font-size:1.3rem;color:#0b3d6e;font-weight:800}
    .sub{margin-top:6px;font-size:13px;color:#64748b;line-height:1.55}
    .field{margin-top:14px;display:flex;flex-direction:column;gap:6px}
    label{font-size:13px;font-weight:700;color:#334155}
    input,textarea{width:100%;padding:13px 14px;border:1.5px solid #cfd8e8;border-radius:12px;font-size:15px;background:#f8fafc;font-family:inherit}
    input:focus,textarea:focus{outline:none;border-color:#f57c00;background:#fff;box-shadow:0 0 0 3px rgba(245,124,0,.15)}
    input#code{font-size:clamp(1.1rem,5vw,1.35rem);font-weight:800;letter-spacing:1px;text-align:center;color:#0b3d6e;background:linear-gradient(180deg,#eff6ff,#fff);border-color:#93c5fd}
    .hint{font-size:11px;color:#94a3b8;text-align:center}
    .curr{margin-top:12px;padding:12px 14px;border-radius:14px;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #93c5fd;font-size:13px;color:#1e3a8a;line-height:1.55}
    .err{margin-top:14px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:12px;padding:12px 14px;font-size:13px;font-weight:600}
    .btn{margin-top:18px;width:100%;border:0;border-radius:12px;padding:15px 18px;font-size:16px;font-weight:800;cursor:pointer;color:#fff;background:linear-gradient(135deg,#1d4ed8,#0b3d6e);box-shadow:0 12px 28px rgba(11,61,110,.35);display:inline-flex;align-items:center;justify-content:center;gap:10px}
    .btn:disabled{opacity:.65;cursor:not-allowed}
    .btn-secondary{background:#e3f2fd;color:#1565c0;box-shadow:none;text-decoration:none;margin-top:12px}
    .btn-pdf{background:linear-gradient(135deg,#b91c1c,#7f1d1d);box-shadow:0 12px 28px rgba(185,28,28,.3);margin-top:12px}
    .btn-gcal{background:linear-gradient(135deg,#4285f4,#1a73e8);box-shadow:0 12px 28px rgba(66,133,244,.3);margin-top:12px}
    .success-actions{display:flex;flex-direction:column;gap:0;margin-top:8px;max-width:420px;margin-left:auto;margin-right:auto}
    .orb{width:84px;height:84px;margin:0 auto 16px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:34px;color:#fff;animation:pop .55s cubic-bezier(.2,.8,.2,1)}
    .orb.ok{background:linear-gradient(145deg,#10b981,#059669);box-shadow:0 16px 36px rgba(5,150,105,.35)}
    .orb.warn{background:linear-gradient(145deg,#f59e0b,#d97706);box-shadow:0 16px 36px rgba(217,119,6,.35)}
    @keyframes pop{from{transform:scale(.4);opacity:0}to{transform:scale(1);opacity:1}}
    .center{text-align:center}
    .detail{text-align:left;background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:14px 16px;margin:16px 0;font-size:14px;line-height:1.8;color:#334155}
    .detail strong{color:#0b3d6e}
    .code-pill{display:inline-block;margin-top:8px;background:#eff6ff;border:1px solid #93c5fd;color:#0b3d6e;font-weight:800;letter-spacing:.6px;padding:8px 14px;border-radius:999px;font-size:clamp(13px,4vw,16px)}
    .spinner{display:none;width:18px;height:18px;border:3px solid rgba(255,255,255,.35);border-top-color:#fff;border-radius:50%;animation:spin .7s linear infinite}
    @keyframes spin{to{transform:rotate(360deg)}}
    .cal-wrap{margin-top:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:14px}
    .cal-nav{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px}
    .cal-nav button{border:0;background:#e3f2fd;color:#0b3d6e;border-radius:10px;padding:8px 12px;font-weight:800;cursor:pointer}
    .week-label{font-size:13px;font-weight:800;color:#0b3d6e}
    .cal-hint{display:none}
    .cal-grid{display:grid;grid-template-columns:repeat(7,minmax(80px,1fr));gap:8px;min-width:640px}
    .cal-day-header{text-align:center;margin-bottom:6px}
    .day-name{font-size:11px;font-weight:800;color:#64748b}
    .day-date{font-size:12px;font-weight:700;color:#0b3d6e}
    .time-slot{background:#1565c0;color:#fff;border-radius:8px;padding:10px 4px;text-align:center;font-size:12px;font-weight:700;cursor:pointer;margin-bottom:6px;transition:.15s}
    .time-slot:hover{background:#0d47a1}
    .time-slot.selected{background:#f57c00}
    .time-slot.past{background:#cfd8dc;color:#90a4ae;cursor:not-allowed}
    .selected-badge{display:none;margin-top:10px;background:linear-gradient(135deg,#e65100,#f57c00);color:#fff;border-radius:10px;padding:11px 14px;font-size:13px;font-weight:700;text-align:center}
    .selected-badge.visible{display:block;animation:pop .35s ease}
    @media(max-width:640px){
      .card{padding:16px 12px;border-radius:16px}
      .page{padding:16px 10px}
      .cal-hint{display:block;font-size:11px;color:#64748b;text-align:center;margin:0 0 8px;font-weight:600}
      .cal-grid{min-width:520px}
      input,select,textarea,button{font-size:16px}
    }
  </style>
</head>
<body>
<div class="page">
  <video class="bg-video" autoplay muted loop playsinline preload="auto" aria-hidden="true">
    <source src="https://paisiblefly.com/rdv.mp4" type="video/mp4">
  </video>
  <div class="bg-overlay"></div>
  <div class="card">
    <?php if ($state === 'done' && is_array($appt)): ?>
      <div class="center">
        <div class="orb ok"><i class="fa fa-check"></i></div>
        <h1>Rendez-vous reporté</h1>
        <p class="sub">Votre nouvelle date est confirmée. Le PDF mis à jour (avec QR) vous a été envoyé par e-mail.</p>
        <div class="code-pill"><?= $esc($successCode !== '' ? $successCode : ($appt['code'] ?? $prefillCode)) ?></div>
        <div class="success-actions">
          <?php if ($pdfHref !== ''): ?>
          <a class="btn btn-pdf" href="<?= $esc($pdfHref) ?>" target="_blank" rel="noopener">
            <i class="fa fa-file-pdf"></i> Télécharger le PDF du rendez-vous reporté
          </a>
          <?php endif; ?>
          <?php if ($gcalOffer): ?>
          <a class="btn btn-gcal" href="<?= $esc($gcalAddUrl) ?>" rel="noopener">
            <i class="fab fa-google"></i> Ajouter à Google Agenda
          </a>
          <?php endif; ?>
          <a class="btn btn-secondary" href="/rendez-vous"><i class="fa fa-calendar"></i> Retour</a>
        </div>
      </div>

    <?php elseif ($state === 'cancelled' && is_array($appt)): ?>
      <div class="center">
        <div class="orb warn"><i class="fa fa-ban"></i></div>
        <h1>Rendez-vous annulé</h1>
        <p class="sub">Ce rendez-vous est annulé et ne peut plus être reporté.</p>
        <div class="code-pill"><?= $esc($appt['code'] ?? $prefillCode) ?></div>
        <a class="btn btn-secondary" href="/rendez-vous"><i class="fa fa-calendar-plus"></i> Prendre un nouveau rendez-vous</a>
      </div>

    <?php else: ?>
      <div class="brand">
        <div class="ic"><i class="fa fa-calendar-plus"></i></div>
        <div>
          <h1>Reporter un rendez-vous</h1>
          <p class="sub">Votre code et vos informations restent les mêmes. Indiquez seulement la raison et choisissez une nouvelle date.</p>
        </div>
      </div>

      <?php if ($error !== ''): ?>
        <div class="err"><i class="fa fa-triangle-exclamation"></i> <?= $esc($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="/reporter-rendez-vous" id="reportForm" novalidate>
        <?php if (is_array($appt) && $prefillCode !== ''): ?>
          <input type="hidden" name="code" id="code" value="<?= $esc($prefillCode) ?>">
          <div class="code-pill" style="display:block;text-align:center;margin:8px 0 12px"><?= $esc($prefillCode) ?></div>
          <div class="detail">
            <strong>Nom :</strong> <?= $esc($appt['nom'] ?? '') ?><br>
            <strong>E-mail :</strong> <?= $esc($appt['email'] ?? '') ?><br>
            <strong>Téléphone :</strong> <?= $esc($appt['telephone'] ?? '') ?><br>
            <?php if (!empty($appt['dossier'])): ?>
              <strong>N° dossier :</strong> <?= $esc($appt['dossier']) ?><br>
            <?php endif; ?>
            <strong>Objet :</strong> <?= $esc($appt['objet'] ?? '') ?><br>
            <strong>Date actuelle :</strong> <?= $esc($fmtDate($appt['date_rdv'] ?? '')) ?>
            à <?= $esc($appt['heure_rdv'] ?? '') ?><br>
            <strong>Adresse :</strong> 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa
          </div>
        <?php else: ?>
          <div class="field">
            <label for="code"><i class="fa fa-ticket" style="color:#e65100"></i> Code rendez-vous</label>
            <input type="text" name="code" id="code" maxlength="14" placeholder="RDV-000-000"
                   value="<?= $esc($prefillCode) ?>" required autocomplete="off">
            <span class="hint">Saisissez le code reçu par e-mail (RDV-XXX-XXX)</span>
          </div>
        <?php endif; ?>

        <div class="field">
          <label for="reason"><i class="fa fa-comment" style="color:#e65100"></i> Raison du report</label>
          <textarea name="reason" id="reason" rows="3" required
                    placeholder="Expliquez brièvement pourquoi vous reportez…"><?= $esc($reasonPosted) ?></textarea>
        </div>

        <div class="field">
          <label><i class="fa fa-calendar-days" style="color:#e65100"></i> Nouvelle date</label>
          <div class="cal-wrap">
            <div class="cal-nav">
              <button type="button" id="prevWeek" aria-label="Semaine précédente"><i class="fa fa-chevron-left"></i></button>
              <div class="week-label" id="weekLabel">—</div>
              <button type="button" id="nextWeek" aria-label="Semaine suivante"><i class="fa fa-chevron-right"></i></button>
            </div>
            <div class="cal-scroll">
              <p class="cal-hint"><i class="fa fa-hand-point-right"></i> Glissez pour voir tous les jours</p>
              <div class="cal-grid" id="calGrid"></div>
            </div>
            <div class="selected-badge" id="selectedBadge"><span id="badgeText">Sélectionnez un créneau</span></div>
          </div>
          <input type="hidden" name="date_rdv" id="date_rdv" value="<?= $esc($datePosted) ?>">
          <input type="hidden" name="heure_rdv" id="heure_rdv" value="<?= $esc($heurePosted) ?>">
        </div>

        <button type="submit" class="btn" id="submitBtn">
          <i class="fa fa-check"></i>
          <span id="btnText">Confirmer le report</span>
          <div class="spinner" id="spinner"></div>
        </button>
        <a class="btn btn-secondary" href="/annulation-rendez-vous<?= $prefillCode !== '' ? ('?code=' . rawurlencode($prefillCode)) : '' ?>">
          <i class="fa fa-ban"></i> Annuler plutôt mon rendez-vous
        </a>
      </form>
    <?php endif; ?>
  </div>
</div>
<script>
function normalizeCode(el) {
  var v = String(el.value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  if (v.indexOf('RDV') === 0) v = v.slice(3);
  v = v.replace(/\D/g, '').slice(0, 6);
  var out = 'RDV';
  if (v.length > 0) out += '-' + v.slice(0, 3);
  if (v.length > 3) out += '-' + v.slice(3);
  el.value = (v.length === 0) ? '' : out;
}
var codeEl = document.getElementById('code');
if (codeEl && codeEl.tagName === 'INPUT' && String(codeEl.type || '').toLowerCase() !== 'hidden') {
  codeEl.addEventListener('input', function () { normalizeCode(this); });
  if (codeEl.value) normalizeCode(codeEl);
}

var SLOT_DURATION = <?= (int) SLOT_DURATION ?>;
var MIN_MINUTES = <?= (int) MIN_MINUTES_AHEAD ?>;
var MAX_DAYS = <?= (int) MAX_DAYS_AHEAD ?>;
var PF_KIN_OFFSET = '<?= $pfKinOffset ?>';
var PF_MIN_BOOK_MS = <?= (int) ($pfKinMinBook->getTimestamp() * 1000) ?>;
var PF_MAX_BOOK_MS = <?= (int) ($pfKinMaxBook->getTimestamp() * 1000) ?>;
var PF_TODAY_KIN = '<?= $pfKinToday ?>';
var PF_KIN_DOW = <?= $pfKinDow ?>;
var PF_KIN_Y = <?= $pfKinY ?>;
var PF_KIN_M = <?= $pfKinM ?>;
var PF_KIN_D = <?= $pfKinD ?>;
function slotMs(iso, time) {
  return Date.parse(String(iso) + 'T' + String(time) + ':00' + PF_KIN_OFFSET);
}
function daysAheadIso(iso) {
  var t = Date.parse(String(iso) + 'T12:00:00' + PF_KIN_OFFSET);
  var td = Date.parse(PF_TODAY_KIN + 'T12:00:00' + PF_KIN_OFFSET);
  return Math.round((t - td) / 86400000);
}
function getSlots(d) {
  /* Lun–ven : 8h–16h. Samedi : fin 13h30 → dernier RDV 13h00. */
  if (d === 6) return gen(8, 0, 13, 30);
  return gen(8, 0, 16, 0);
}
function gen(sh, sm, eh, em) {
  var s = [], c = sh * 60 + sm, e = eh * 60 + em;
  while (c < e) { s.push(p(Math.floor(c / 60)) + ':' + p(c % 60)); c += SLOT_DURATION; }
  return s;
}
function p(n) { return n < 10 ? '0' + n : '' + n; }
function getMon(off) {
  var diff = (PF_KIN_DOW === 0 ? -6 : 1 - PF_KIN_DOW);
  return new Date(PF_KIN_Y, PF_KIN_M, PF_KIN_D + diff + off * 7);
}
function fmtD(d) { return p(d.getDate()) + '/' + p(d.getMonth() + 1) + '/' + d.getFullYear(); }
function fmtISO(d) { return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); }
function minBookDateTime() { return new Date(PF_MIN_BOOK_MS); }
function maxBookDate() { return new Date(PF_MAX_BOOK_MS); }
function daysAheadCal(dObj) {
  return daysAheadIso(fmtISO(dObj));
}
var weekOff = 0, selDate = document.getElementById('date_rdv') ? document.getElementById('date_rdv').value : '', selTime = document.getElementById('heure_rdv') ? document.getElementById('heure_rdv').value : '';
var DN = ['DIM.', 'LUN.', 'MAR.', 'MER.', 'JEU.', 'VEN.', 'SAM.'];
function avail(dObj, t) {
  var iso = fmtISO(dObj);
  if (daysAheadCal(dObj) > MAX_DAYS || daysAheadCal(dObj) < 0) return false;
  var ms = slotMs(iso, t);
  if (ms < PF_MIN_BOOK_MS) return false;
  if (ms > PF_MAX_BOOK_MS) return false;
  return true;
}
function maxWeekOff() {
  var mon0 = getMon(0);
  var max = maxBookDate();
  var diffDays = Math.ceil((max - mon0) / 86400000);
  return Math.max(0, Math.ceil(diffDays / 7));
}
function renderCal() {
  var grid = document.getElementById('calGrid');
  if (!grid) return;
  var mon = getMon(weekOff), days = [];
  for (var i = 0; i < 7; i++) days.push(new Date(mon.getFullYear(), mon.getMonth(), mon.getDate() + i));
  document.getElementById('weekLabel').textContent = fmtD(mon) + ' – ' + fmtD(days[6]);
  var prev = document.getElementById('prevWeek');
  if (prev) {
    prev.disabled = (weekOff <= 0);
    prev.style.opacity = prev.disabled ? '.3' : '1';
  }
  var next = document.getElementById('nextWeek');
  if (next) {
    next.disabled = (weekOff >= maxWeekOff());
    next.style.opacity = next.disabled ? '.3' : '1';
  }
  grid.innerHTML = '';
  days.forEach(function (d) {
    var col = document.createElement('div');
    var slots = getSlots(d.getDay());
    var hdr = document.createElement('div'); hdr.className = 'cal-day-header';
    hdr.innerHTML = '<div class="day-name">' + DN[d.getDay()] + '</div><div class="day-date">' + fmtD(d) + '</div>';
    col.appendChild(hdr);
    if (!slots.length) {
      var em = document.createElement('div'); em.style.height = '38px'; em.style.background = '#f5f5f5'; em.style.borderRadius = '8px';
      col.appendChild(em);
    } else {
      slots.forEach(function (time) {
        var av = avail(d, time), iso = fmtISO(d), isSel = (selDate === iso && selTime === time);
        var slot = document.createElement('div');
        slot.className = 'time-slot' + (!av ? ' past' : '') + (isSel ? ' selected' : '');
        slot.textContent = time;
        if (av) slot.addEventListener('click', function () { selSlot(iso, time); });
        col.appendChild(slot);
      });
    }
    grid.appendChild(col);
  });
  if (selDate && selTime) {
    var parts = selDate.split('-');
    var badge = document.getElementById('selectedBadge');
    var txt = document.getElementById('badgeText');
    if (badge && txt) {
      txt.textContent = 'Sélectionné : ' + parts[2] + '/' + parts[1] + '/' + parts[0] + ' à ' + selTime;
      badge.classList.add('visible');
    }
  }
}
function selSlot(iso, time) {
  selDate = iso; selTime = time;
  document.getElementById('date_rdv').value = iso;
  document.getElementById('heure_rdv').value = time;
  var parts = iso.split('-');
  document.getElementById('badgeText').textContent = 'Sélectionné : ' + parts[2] + '/' + parts[1] + '/' + parts[0] + ' à ' + time;
  document.getElementById('selectedBadge').classList.add('visible');
  renderCal();
}
var prevBtn = document.getElementById('prevWeek');
var nextBtn = document.getElementById('nextWeek');
if (prevBtn) prevBtn.addEventListener('click', function () { if (weekOff <= 0) return; weekOff--; renderCal(); });
if (nextBtn) nextBtn.addEventListener('click', function () {
  if (weekOff >= maxWeekOff()) return;
  weekOff++;
  renderCal();
});
renderCal();

var form = document.getElementById('reportForm');
if (form) {
  form.addEventListener('submit', function (e) {
    var code = (codeEl && codeEl.value || '').trim();
    var reason = (document.getElementById('reason').value || '').trim();
    var date = (document.getElementById('date_rdv').value || '').trim();
    var heure = (document.getElementById('heure_rdv').value || '').trim();
    if (!/^RDV-\d{3}-\d{3}$/.test(code)) {
      e.preventDefault();
      alert('Code invalide. Format : RDV-XXX-XXX');
      return;
    }
    if (reason.length < 5) {
      e.preventDefault();
      alert('Veuillez indiquer la raison du report.');
      return;
    }
    if (!date || !heure) {
      e.preventDefault();
      alert('Choisissez une nouvelle date dans le calendrier.');
      return;
    }
    document.getElementById('btnText').style.display = 'none';
    document.getElementById('spinner').style.display = 'block';
    document.getElementById('submitBtn').disabled = true;
  });
}
</script>
</body>
</html>
