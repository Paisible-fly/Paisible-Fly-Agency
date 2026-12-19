<?php
/**
 * Paisible Fly – Annulation de rendez-vous
 * URL : /annulation-rendez-vous.php?code=RDV-XXX-XXX
 *
 * L’utilisateur saisit son code RDV + le motif d’annulation.
 * Confirmation → e-mails à l’agence et au client.
 */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

define('APPT_DIR', __DIR__ . '/appointments/');
define('LOG_FILE', __DIR__ . '/reminder_log.txt');
define('BASE_URL', 'https://paisiblefly.com');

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
    $c = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $raw));
    if (preg_match('/^RDV(\d{6})$/', $c, $m)) {
        return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
    }
    if (preg_match('/^(\d{6})$/', $c, $m)) {
        return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
    }
    if (preg_match('/^RDV-?(\d{3})-?(\d{3})$/i', (string) $raw, $m)) {
        return 'RDV-' . $m[1] . '-' . $m[2];
    }
    return '';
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
    $code = pfNormalizeRdvCode($code);
    if ($code === '' || !is_dir(APPT_DIR)) {
        return null;
    }
    $indexFile = APPT_DIR . '_codes_index.json';
    if (is_file($indexFile)) {
        $index = json_decode((string) @file_get_contents($indexFile), true);
        if (is_array($index) && !empty($index[$code]) && is_file(APPT_DIR . $index[$code])) {
            return APPT_DIR . $index[$code];
        }
    }
    foreach (glob(APPT_DIR . '*.json') ?: [] as $f) {
        if (basename($f) === '_codes_index.json') {
            continue;
        }
        $row = json_decode((string) @file_get_contents($f), true);
        if (!is_array($row)) {
            continue;
        }
        if (pfNormalizeRdvCode($row['code'] ?? '') === $code) {
            return $f;
        }
    }
    return null;
}

function pfSendRdvMail(string $toEmail, string $toName, array $tpl, bool $replyToClient = false, string $replyEmail = '', string $replyName = ''): void
{
    if (!pfIsValidEmail($toEmail)) {
        throw new RuntimeException('Adresse e-mail destinataire invalide.');
    }
    if (is_file(__DIR__ . '/includes/PfMail.php')) {
        require_once __DIR__ . '/includes/PfMail.php';
    }
    $subject = (string) ($tpl['subject'] ?? 'Paisible Fly');
    $html = (string) ($tpl['html'] ?? '');
    if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
        $m = PfMail::createMailer();
    } else {
        loadMailer();
        $m = buildMailer();
    }
    $m->clearAddresses();
    $m->addAddress($toEmail, $toName);
    if ($replyToClient && pfIsValidEmail($replyEmail)) {
        $m->addReplyTo($replyEmail, $replyName !== '' ? $replyName : $replyEmail);
    }
    $m->Subject = $subject;
    $m->isHTML(true);
    $m->Body = $html;
    $m->AltBody = (string) ($tpl['alt'] ?? strip_tags($html));
    $m->send();
    writeLog('[MAIL OK] → ' . $toEmail . ' | ' . $subject);
}

$state = 'form'; // form | done | already | error
$error = '';
$appt = null;
$prefillCode = pfNormalizeRdvCode($_GET['code'] ?? ($_POST['code'] ?? ''));
$reasonPosted = trim((string) ($_POST['reason'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $code = pfNormalizeRdvCode($_POST['code'] ?? '');
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $prefillCode = $code;

        if ($code === '') {
            throw new RuntimeException('Code rendez-vous invalide. Format attendu : RDV-XXX-XXX.');
        }
        if ($reason === '' || strlen($reason) < 5) {
            throw new RuntimeException('Veuillez indiquer la raison de l’annulation (au moins quelques mots).');
        }

        $file = pfFindApptFileByCode($code);
        if (!$file) {
            throw new RuntimeException('Aucun rendez-vous trouvé pour ce code. Vérifiez votre code RDV.');
        }

        $appt = json_decode((string) @file_get_contents($file), true);
        if (!is_array($appt)) {
            throw new RuntimeException('Dossier rendez-vous illisible. Contactez l’agence.');
        }

        if (($appt['status'] ?? '') === 'cancelled') {
            $state = 'already';
        } else {
            loadMailer();
            pfRdvLoadMails();
            $appt['status'] = 'cancelled';
            $appt['cancelled_at'] = date('Y-m-d H:i:s');
            $appt['cancel_reason'] = $reason;
            file_put_contents($file, json_encode($appt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            writeLog('Annulation ' . $code . ' – ' . ($appt['nom'] ?? '') . ' – motif: ' . $reason);

            $smtp = pfRdvSmtp();
            $agency = 'infos@paisiblefly.com';
            if (class_exists('PfMail', false) && method_exists('PfMail', 'agencyInbox')) {
                $agency = PfMail::agencyInbox() ?: $agency;
            } else {
                $agency = (string) ($smtp['agency_email'] ?? $agency);
            }
            $email = (string) ($appt['email'] ?? '');
            $nom = (string) ($appt['nom'] ?? '');

            /* Mail 1 : agence infos@ — notification d’annulation */
            try {
                $tplA = PfRdvMails::cancelAgency($appt);
                pfSendRdvMail($agency, 'Paisible Fly', $tplA, true, $email, $nom);
            } catch (Throwable $e) {
                writeLog('[ERREUR mail agence annulation] ' . $e->getMessage());
            }

            /* Mail 2 : client — accusé + bouton nouveau RDV */
            if (pfIsValidEmail($email)) {
                try {
                    $tplC = PfRdvMails::cancelClient($appt);
                    pfSendRdvMail($email, $nom, $tplC);
                } catch (Throwable $e) {
                    writeLog('[ERREUR mail client annulation] ' . $e->getMessage());
                }
            }

            $adminNotifLib = __DIR__ . '/includes/PfAdminNotif.php';
            if (is_file($adminNotifLib)) {
                require_once $adminNotifLib;
                if (class_exists('PfAdminNotif', false)) {
                    PfAdminNotif::push([
                        'id' => 'rdv:cancel:' . $code . ':' . date('YmdHis'),
                        'type' => 'rdv_cancel',
                        'title' => 'RDV annulé',
                        'body' => $nom . ' a annulé ' . $code . ($reason !== '' ? ' — ' . $reason : '') . '.',
                        'at' => date('c'),
                    ]);
                }
            }

            $state = 'done';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $state = 'error';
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
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Annuler un rendez-vous – Paisible Fly</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',Roboto,sans-serif;min-height:100vh;color:#1e293b;background:#e8eef8}
    .page{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:32px 16px;position:relative;overflow:hidden;background:#0b3d6e}
    .bg-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none}
    .bg-overlay{position:absolute;inset:0;z-index:1;background:linear-gradient(160deg,rgba(11,61,110,.75) 0%,rgba(21,101,192,.58) 55%,rgba(230,81,0,.48) 140%)}
    .card{position:relative;z-index:2;width:100%;max-width:520px;background:rgba(255,255,255,0.84);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);border:1px solid rgba(255,255,255,0.45);border-radius:22px;padding:32px 28px;
      box-shadow:0 24px 70px rgba(0,0,0,.28);animation:in .5s ease both}
    @keyframes in{from{opacity:0;transform:translateY(16px) scale(.98)}to{opacity:1;transform:none}}
    .brand{display:flex;align-items:center;gap:12px;margin-bottom:18px}
    .brand .ic{width:48px;height:48px;border-radius:14px;background:linear-gradient(135deg,#ef4444,#b91c1c);color:#fff;
      display:flex;align-items:center;justify-content:center;font-size:20px;box-shadow:0 10px 24px rgba(185,28,28,.35)}
    h1{font-size:1.35rem;color:#0b3d6e;font-weight:800}
    .sub{margin-top:6px;font-size:13px;color:#64748b;line-height:1.55}
    .field{margin-top:16px;display:flex;flex-direction:column;gap:6px}
    label{font-size:13px;font-weight:700;color:#334155}
    input,textarea{width:100%;padding:13px 14px;border:1.5px solid #cfd8e8;border-radius:12px;font-size:15px;background:#f8fafc;font-family:inherit}
    input:focus,textarea:focus{outline:none;border-color:#f57c00;background:#fff;box-shadow:0 0 0 3px rgba(245,124,0,.15)}
    input#code{font-size:clamp(1.1rem,5vw,1.35rem);font-weight:800;letter-spacing:1px;text-align:center;color:#0b3d6e;background:linear-gradient(180deg,#fffbeb,#fff);border-color:#fcd34d;user-select:all;-webkit-user-select:all}
    .hint{font-size:11px;color:#94a3b8;text-align:center}
    .code-box{margin-top:14px;padding:12px;border-radius:14px;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #93c5fd;font-size:12px;color:#1e3a8a;line-height:1.5}
    .err{margin-top:14px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:12px;padding:12px 14px;font-size:13px;font-weight:600;word-break:break-word}
    .btn{margin-top:20px;width:100%;border:0;border-radius:12px;padding:15px 18px;font-size:16px;font-weight:800;cursor:pointer;
      color:#fff;background:linear-gradient(135deg,#ef4444,#b91c1c);box-shadow:0 12px 28px rgba(185,28,28,.35);
      display:inline-flex;align-items:center;justify-content:center;gap:10px}
    .btn:disabled{opacity:.65;cursor:not-allowed}
    .btn-secondary{background:#e3f2fd;color:#1565c0;box-shadow:none;text-decoration:none;margin-top:12px}
    .orb{width:84px;height:84px;margin:0 auto 16px;border-radius:50%;display:flex;align-items:center;justify-content:center;
      font-size:34px;color:#fff;animation:pop .55s cubic-bezier(.2,.8,.2,1)}
    .orb.ok{background:linear-gradient(145deg,#10b981,#059669);box-shadow:0 16px 36px rgba(5,150,105,.35)}
    .orb.warn{background:linear-gradient(145deg,#f59e0b,#d97706);box-shadow:0 16px 36px rgba(217,119,6,.35)}
    @keyframes pop{from{transform:scale(.4);opacity:0}to{transform:scale(1);opacity:1}}
    .center{text-align:center}
    .detail{text-align:left;background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:14px 16px;margin:16px 0;font-size:14px;line-height:1.8;color:#334155;word-break:break-word}
    .detail strong{color:#0b3d6e}
    .code-pill{display:inline-block;margin-top:8px;background:#fffbeb;border:1px solid #fcd34d;color:#0b3d6e;font-weight:800;
      letter-spacing:.6px;padding:8px 14px;border-radius:999px;font-size:clamp(13px,4vw,16px);user-select:all;-webkit-user-select:all;max-width:100%;word-break:break-all}
    .spinner{display:none;width:18px;height:18px;border:3px solid rgba(255,255,255,.35);border-top-color:#fff;border-radius:50%;animation:spin .7s linear infinite}
    @keyframes spin{to{transform:rotate(360deg)}}
    @media (max-width:480px){
      .page{padding:16px 10px;align-items:flex-start}
      .card{padding:20px 14px;border-radius:16px}
      .brand{flex-direction:column;align-items:flex-start;gap:10px}
      h1{font-size:1.15rem}
      input,textarea{font-size:16px}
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
        <h1>Annulation confirmée</h1>
        <p class="sub">Votre rendez-vous a été annulé. Un e-mail de confirmation vous a été envoyé, ainsi qu’à l’agence.</p>
        <div class="code-pill"><?= $esc($appt['code'] ?? $prefillCode) ?></div>
        <div class="detail">
          <strong>Nom :</strong> <?= $esc($appt['nom'] ?? '') ?><br>
          <strong>Objet :</strong> <?= $esc($appt['objet'] ?? '') ?><br>
          <strong>Date :</strong> <?= $esc($fmtDate($appt['date_rdv'] ?? '')) ?>
          à <?= $esc($appt['heure_rdv'] ?? '') ?><br>
          <strong>Motif :</strong> <?= $esc($appt['cancel_reason'] ?? '') ?>
        </div>
        <a class="btn btn-secondary" href="/rendez-vous"><i class="fa fa-calendar-plus"></i> Prendre un nouveau rendez-vous</a>
      </div>

    <?php elseif ($state === 'already' && is_array($appt)): ?>
      <div class="center">
        <div class="orb warn"><i class="fa fa-info"></i></div>
        <h1>Déjà annulé</h1>
        <p class="sub">Ce rendez-vous est déjà annulé.</p>
        <div class="code-pill"><?= $esc($appt['code'] ?? $prefillCode) ?></div>
        <div class="detail">
          <strong>Objet :</strong> <?= $esc($appt['objet'] ?? '') ?><br>
          <strong>Date :</strong> <?= $esc($fmtDate($appt['date_rdv'] ?? '')) ?>
          à <?= $esc($appt['heure_rdv'] ?? '') ?>
        </div>
        <a class="btn btn-secondary" href="/rendez-vous"><i class="fa fa-calendar-plus"></i> Réserver à nouveau</a>
      </div>

    <?php else: ?>
      <div class="brand">
        <div class="ic"><i class="fa fa-ban"></i></div>
        <div>
          <h1>Annuler un rendez-vous</h1>
          <p class="sub">Entrez votre code personnel reçu par e-mail, puis la raison de l’annulation.</p>
        </div>
      </div>

      <div class="code-box">
        Format du code : <strong>RDV-XXX-XXX</strong> (exemple d’affichage uniquement — chaque client a un code différent).
      </div>

      <?php if ($error !== ''): ?>
        <div class="err"><i class="fa fa-triangle-exclamation"></i> <?= $esc($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="" id="cancelForm" novalidate>
        <div class="field">
          <label for="code"><i class="fa fa-ticket" style="color:#e65100"></i> Code rendez-vous</label>
          <input type="text" name="code" id="code" maxlength="11" placeholder="RDV-000-000"
                 value="<?= $esc($prefillCode) ?>" required autocomplete="off" inputmode="text">
          <span class="hint">Saisissez exactement le code reçu (lettres RDV + 6 chiffres)</span>
        </div>
        <div class="field">
          <label for="reason"><i class="fa fa-comment" style="color:#e65100"></i> Raison de l’annulation</label>
          <textarea name="reason" id="reason" rows="4" required
                    placeholder="Expliquez brièvement pourquoi vous annulez…"><?= $esc($reasonPosted) ?></textarea>
        </div>
        <button type="submit" class="btn" id="submitBtn">
          <i class="fa fa-check"></i>
          <span id="btnText">Confirmer l’annulation</span>
          <div class="spinner" id="spinner"></div>
        </button>
        <a class="btn btn-secondary" href="/rendez-vous"><i class="fa fa-arrow-left"></i> Retour à la prise de rendez-vous</a>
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
if (codeEl) {
  codeEl.addEventListener('input', function () { normalizeCode(this); });
  if (codeEl.value) normalizeCode(codeEl);
}
var form = document.getElementById('cancelForm');
if (form) {
  form.addEventListener('submit', function (e) {
    var code = (codeEl && codeEl.value || '').trim();
    var reason = (document.getElementById('reason').value || '').trim();
    if (!/^RDV-\d{3}-\d{3}$/.test(code)) {
      e.preventDefault();
      alert('Code invalide. Format : RDV-XXX-XXX');
      codeEl && codeEl.focus();
      return;
    }
    if (reason.length < 5) {
      e.preventDefault();
      alert('Veuillez indiquer la raison de l’annulation.');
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
