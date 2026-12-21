<?php
// ================================================================
//  PAISIBLE FLY – Prise de Rendez-Vous  ✅ VERSION CONFIGURÉE
//  Fichier unique – déposez comme  index.php  dans public_html
//
//  ✅ SMTP configuré  : infos@paisiblefly.com / 
//  ✅ Calendrier .ics : envoyé à l'agence ET au client
//  ✅ Rappel 45 min   : via Cron Job Hostinger
//
//  CE QUE VOUS DEVEZ ENCORE CHANGER :
//  → DB_NAME / DB_USER / DB_PASS  (vos identifiants MySQL Hostinger)
// ================================================================

// Empêcher les erreurs PHP de corrompre les réponses JSON
error_reporting(0);
ini_set('display_errors', 0);

define('DB_HOST',        'localhost');
define('DB_NAME',        'votre_base_de_donnees');   // ← Hostinger > Bases de données MySQL
define('DB_USER',        'votre_utilisateur_mysql'); // ← même panneau
define('DB_PASS',        'votre_mot_de_passe_mysql');// ← même panneau
define('SMTP_HOST',      'smtp.hostinger.com');
define('SMTP_PORT',      465);
define('SMTP_USER',      'infos@paisiblefly.com');
define('SMTP_PASS',      '');
define('AGENCY_EMAIL',   'infos@paisiblefly.com');
define('AGENCY_NAME',    'Paisible Fly – Agency');
define('BASE_URL',       'https://paisiblefly.com');
define('REMINDER_SECRET','PF2026_cron_secret_key');

// ================================================================
//  SQL – Exécutez UNE SEULE FOIS dans phpMyAdmin
// ================================================================
/*
CREATE TABLE IF NOT EXISTS appointments (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  token         VARCHAR(40)  NOT NULL UNIQUE,
  nom           VARCHAR(255) NOT NULL,
  email         VARCHAR(255) NOT NULL,
  telephone     VARCHAR(50)  NOT NULL,
  objet         VARCHAR(255) NOT NULL,
  date_rdv      DATE         NOT NULL,
  heure_rdv     TIME         NOT NULL,
  message       TEXT,
  status        ENUM('pending','reminded','cancelled') NOT NULL DEFAULT 'pending',
  reminder_sent TINYINT(1)   NOT NULL DEFAULT 0,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cancelled_at  DATETIME,
  reminded_at   DATETIME,
  INDEX idx_date_status (date_rdv, status),
  INDEX idx_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
*/

// ================================================================
//  CONNEXION BASE DE DONNÉES (silencieuse si non configurée)
// ================================================================
function getDB(): ?PDO {
    static $pdo = null;
    static $failed = false;
    if ($failed) return null;
    if ($pdo !== null) return $pdo;
    try {
        $dsn = 'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (Exception $e) {
        $failed = true;
        return null;
    }
    return $pdo;
}

// ================================================================
//  ENVOI SMTP SSL (port 465 – Hostinger) avec contexte SSL robuste
// ================================================================
function smtpSend(string $toEmail, string $toName, string $subject, string $html, ?string $icsContent = null): bool {
    $from     = SMTP_USER;
    $boundary = '----=_Alt_'.uniqid();
    $icsBound = '----=_Mix_'.uniqid();

    if ($icsContent) {
        $ctype = "multipart/mixed; boundary=\"{$icsBound}\"";
        $body  = "--{$icsBound}\r\nContent-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n\r\n"
               . "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n".strip_tags($html)."\r\n"
               . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n".$html."\r\n"
               . "--{$boundary}--\r\n"
               . "--{$icsBound}\r\nContent-Type: text/calendar; method=REQUEST; charset=UTF-8\r\n"
               . "Content-Disposition: attachment; filename=\"rendez-vous.ics\"\r\n\r\n"
               . $icsContent."\r\n--{$icsBound}--";
    } else {
        $ctype = "multipart/alternative; boundary=\"{$boundary}\"";
        $body  = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n".strip_tags($html)."\r\n"
               . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n".$html."\r\n"
               . "--{$boundary}--";
    }

    $enc = fn($s) => '=?UTF-8?B?'.base64_encode($s).'?=';
    $msg = "From: {$enc(AGENCY_NAME)} <{$from}>\r\n"
         . "To: {$enc($toName)} <{$toEmail}>\r\n"
         . "Subject: {$enc($subject)}\r\n"
         . "MIME-Version: 1.0\r\n"
         . "Content-Type: {$ctype}\r\n"
         . "Date: ".date('r')."\r\n\r\n"
         . $body;

    // Contexte SSL souple (compatible Hostinger)
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ]
    ]);

    $sock = @stream_socket_client(
        'ssl://'.SMTP_HOST.':'.SMTP_PORT,
        $errno, $errstr, 30,
        STREAM_CLIENT_CONNECT,
        $ctx
    );
    if (!$sock) {
        // Log l'erreur dans un fichier pour débogage
        @file_put_contents(__DIR__.'/smtp_error.log',
            date('[Y-m-d H:i:s] ')."Connexion SMTP échouée: {$errstr} ({$errno})\n",
            FILE_APPEND);
        return false;
    }

    stream_set_timeout($sock, 15);
    fgets($sock, 512);
    fputs($sock, "EHLO ".gethostname()."\r\n");
    while (($line = fgets($sock, 512)) !== false) {
        if (substr($line, 3, 1) === ' ') break;
    }
    fputs($sock, "AUTH LOGIN\r\n");              fgets($sock, 512);
    fputs($sock, base64_encode($from)."\r\n");   fgets($sock, 512);
    fputs($sock, base64_encode(SMTP_PASS)."\r\n");
    $auth = fgets($sock, 512);
    if (strpos($auth, '235') === false) {
        @file_put_contents(__DIR__.'/smtp_error.log',
            date('[Y-m-d H:i:s] ')."Auth échouée: {$auth}\n",
            FILE_APPEND);
        fclose($sock); return false;
    }
    fputs($sock, "MAIL FROM:<{$from}>\r\n");     fgets($sock, 512);
    fputs($sock, "RCPT TO:<{$toEmail}>\r\n");    fgets($sock, 512);
    fputs($sock, "DATA\r\n");                    fgets($sock, 512);
    fputs($sock, $msg."\r\n.\r\n");              fgets($sock, 512);
    fputs($sock, "QUIT\r\n");
    fclose($sock);
    return true;
}

// ================================================================
//  GÉNÉRATION FICHIER .ICS (invitation calendrier, durée 30 min)
// ================================================================
function buildIcs(string $uid, string $nom, string $email, string $objet, string $dateRdv, string $heureRdv): string {
    [$y, $mo, $d] = explode('-', $dateRdv);
    [$h, $m]      = explode(':', $heureRdv);
    $p  = fn($n) => str_pad($n, 2, '0', STR_PAD_LEFT);
    $start = "{$y}{$p($mo)}{$p($d)}T{$p($h)}{$p($m)}00";
    $em = (int)$m + 30;
    $eh = (int)$h + intdiv($em, 60);
    $em = $em % 60;
    $end = "{$y}{$p($mo)}{$p($d)}T{$p($eh)}{$p($em)}00";

    return implode("\r\n", [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Paisible Fly//RDV//FR',
        'CALSCALE:GREGORIAN',
        'METHOD:REQUEST',
        'BEGIN:VEVENT',
        "UID:{$uid}@paisiblefly.com",
        "DTSTAMP:".gmdate('Ymd\THis\Z'),
        "DTSTART;TZID=Africa/Kinshasa:{$start}",
        "DTEND;TZID=Africa/Kinshasa:{$end}",
        "SUMMARY:RDV Paisible Fly \xe2\x80\x93 {$objet}",
        "DESCRIPTION:Rendez-vous de {$nom} pour \"{$objet}\"",
        "LOCATION:110 Av. Lokolela\\, Immeuble Voici l'homme\\, Kinshasa RDC",
        "ORGANIZER;CN=Paisible Fly:mailto:".SMTP_USER,
        "ATTENDEE;ROLE=REQ-PARTICIPANT;CN={$nom}:mailto:{$email}",
        'STATUS:CONFIRMED',
        'END:VEVENT',
        'END:VCALENDAR',
    ]);
}

// ================================================================
//  FONCTIONS E-MAIL
// ================================================================
function yr(): int { return (int)date('Y'); }
function foot(): string {
    return '<div style="background:#e65100;padding:18px;text-align:center;">'
         . '<p style="color:#ffe0b2;margin:0;font-size:13px;">110 Av. Lokolela, Kinshasa &ndash; RDC</p>'
         . '<p style="color:#ffccbc;margin:6px 0 0;font-size:12px;">&copy; '.yr().' Paisible Fly</p>'
         . '</div>';
}
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function mailBookingAgency(array $d): void {
    $mr = !empty($d['message'])
        ? '<tr><td style="padding:10px;font-weight:bold;color:#e65100;vertical-align:top;">Message</td>'
          .'<td style="padding:10px;color:#333;">'.nl2br(h($d['message'])).'</td></tr>'
        : '';

    $html = '<div style="font-family:Segoe UI,sans-serif;max-width:650px;margin:auto;border:1px solid #ffe0b2;border-radius:12px;overflow:hidden;">'
          . '<div style="background:linear-gradient(135deg,#f57c00,#e65100);padding:28px;text-align:center;">'
          . '<div style="font-size:40px;">&#128197;</div>'
          . '<h1 style="color:#fff;margin:6px 0 0;font-size:22px;">Nouveau Rendez-Vous</h1></div>'
          . '<div style="padding:28px;background:#fffdf9;">'
          . '<table style="width:100%;border-collapse:collapse;font-size:15px;">'
          . '<tr><td style="padding:10px;font-weight:bold;color:#e65100;width:160px;">Nom</td><td style="padding:10px;">'.h($d['nom']).'</td></tr>'
          . '<tr style="background:#fff3e0;"><td style="padding:10px;font-weight:bold;color:#e65100;">E-mail</td><td style="padding:10px;">'.h($d['email']).'</td></tr>'
          . '<tr><td style="padding:10px;font-weight:bold;color:#e65100;">Téléphone</td><td style="padding:10px;">'.h($d['telephone']).'</td></tr>'
          . '<tr style="background:#fff3e0;"><td style="padding:10px;font-weight:bold;color:#e65100;">Objet</td><td style="padding:10px;">'.h($d['objet']).'</td></tr>'
          . '<tr><td style="padding:10px;font-weight:bold;color:#e65100;">Date</td><td style="padding:10px;">'.h($d['date_rdv']).'</td></tr>'
          . '<tr style="background:#fff3e0;"><td style="padding:10px;font-weight:bold;color:#e65100;">Heure</td><td style="padding:10px;">'.h($d['heure_rdv']).'</td></tr>'
          . $mr
          . '</table></div>'
          . foot().'</div>';

    smtpSend(
        AGENCY_EMAIL, AGENCY_NAME,
        'Nouveau Rendez-Vous – Paisible Fly',
        $html,
        buildIcs($d['token'], $d['nom'], $d['email'], $d['objet'], $d['date_rdv'], $d['heure_rdv'])
    );
}

function mailBookingClient(array $d): void {
    $cu  = BASE_URL.'/index.php?page=annuler&token='.$d['token'];
    $ics = buildIcs($d['token'], $d['nom'], $d['email'], $d['objet'], $d['date_rdv'], $d['heure_rdv']);

    $html = '<div style="font-family:Segoe UI,sans-serif;max-width:640px;margin:auto;border:1px solid #ffe0b2;border-radius:14px;overflow:hidden;">'
          . '<div style="background:linear-gradient(135deg,#f57c00,#e65100);padding:36px;text-align:center;">'
          . '<div style="font-size:52px;">&#9992;</div>'
          . '<h1 style="color:#fff;margin:8px 0 0;font-size:24px;">Paisible Fly – Agency</h1>'
          . '<p style="color:#ffe0b2;margin:6px 0 0;">Accusé de Réception – Rendez-Vous</p></div>'
          . '<div style="padding:36px;background:#fffdf9;">'
          . '<p style="font-size:17px;color:#bf360c;font-weight:bold;">Bonjour '.h($d['nom']).',</p>'
          . '<p style="color:#444;font-size:15px;line-height:1.7;">Votre rendez-vous a bien été enregistré. Un rappel automatique vous sera envoyé 45&nbsp;min avant.<br>'
          . '<strong style="color:#e65100;">La pièce jointe .ics vous permet d\'ajouter l\'événement dans votre calendrier (Google, Outlook, Apple).</strong></p>'
          . '<div style="background:#fff3e0;border-left:4px solid #f57c00;padding:16px 18px;border-radius:8px;margin:20px 0;font-size:14px;color:#444;line-height:1.9;">'
          . '&#128196; <strong>Objet :</strong> '.h($d['objet']).'<br>'
          . '&#128197; <strong>Date :</strong> '.h($d['date_rdv']).'<br>'
          . '&#128336; <strong>Heure :</strong> '.h($d['heure_rdv']).'<br>'
          . '&#128222; <strong>Téléphone :</strong> '.h($d['telephone']).'</div>'
          . '<div style="background:#e8f5e9;border-left:4px solid #43a047;padding:14px 16px;border-radius:8px;margin:20px 0;font-size:14px;color:#333;line-height:1.7;">'
          . '&#128205; <strong style="color:#2e7d32;">Adresse :</strong><br>'
          . '110, Av. Lokolela, Immeuble Voici l\'homme<br>2ème niveau – Commune de Kinshasa – RDC</div>'
          . '<div style="text-align:center;margin:24px 0;">'
          . '<a href="tel:+243844444486" style="display:inline-block;background:#1565c0;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:14px;margin:5px;">&#128222; +243 84 444 4486</a>'
          . '<a href="https://wa.me/12063363900" style="display:inline-block;background:#25D366;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:14px;margin:5px;">&#128172; WhatsApp</a>'
          . '</div>'
          . '<div style="border-top:1px solid #ffe0b2;padding-top:24px;text-align:center;">'
          . '<p style="color:#777;font-size:13px;margin-bottom:16px;">Vous souhaitez annuler votre rendez-vous ?</p>'
          . '<a href="'.$cu.'" style="display:inline-block;background:#fff;color:#c62828;border:2px solid #ef5350;padding:13px 32px;border-radius:10px;text-decoration:none;font-weight:bold;font-size:15px;">Annuler mon rendez-vous</a>'
          . '</div></div>'.foot().'</div>';

    smtpSend($d['email'], $d['nom'], 'Accusé de Réception – Rendez-Vous Paisible Fly', $html, $ics);
}

function mailCancelAgency(array $d): void {
    $html = '<div style="font-family:Segoe UI,sans-serif;max-width:640px;margin:auto;border:1px solid #ffcdd2;border-radius:12px;overflow:hidden;">'
          . '<div style="background:linear-gradient(135deg,#c62828,#b71c1c);padding:28px;text-align:center;">'
          . '<h1 style="color:#fff;font-size:22px;">&#10060; Annulation du Rendez-Vous</h1></div>'
          . '<div style="padding:28px;background:#fff8f8;">'
          . '<table style="width:100%;border-collapse:collapse;font-size:14px;">'
          . '<tr><td style="padding:9px;font-weight:bold;color:#c62828;width:150px;">Nom</td><td style="padding:9px;">'.h($d['nom']).'</td></tr>'
          . '<tr style="background:#fff0f0;"><td style="padding:9px;font-weight:bold;color:#c62828;">E-mail</td><td style="padding:9px;">'.h($d['email']).'</td></tr>'
          . '<tr><td style="padding:9px;font-weight:bold;color:#c62828;">Téléphone</td><td style="padding:9px;">'.h($d['telephone']).'</td></tr>'
          . '<tr style="background:#fff0f0;"><td style="padding:9px;font-weight:bold;color:#c62828;">Objet</td><td style="padding:9px;">'.h($d['objet']).'</td></tr>'
          . '<tr><td style="padding:9px;font-weight:bold;color:#c62828;">Date</td><td style="padding:9px;">'.h($d['date_rdv']).' à '.h($d['heure_rdv']).'</td></tr>'
          . '</table></div>'
          . '<div style="background:#b71c1c;padding:14px;text-align:center;color:#ffcdd2;font-size:13px;">&copy; '.yr().' Paisible Fly</div>'
          . '</div>';
    smtpSend(AGENCY_EMAIL, AGENCY_NAME, 'Annulation de Rendez-Vous – Paisible Fly', $html);
}

function mailCancelClient(array $d): void {
    $html = '<div style="font-family:Segoe UI,sans-serif;max-width:620px;margin:auto;border:1px solid #ffcdd2;border-radius:14px;overflow:hidden;">'
          . '<div style="background:linear-gradient(135deg,#c62828,#b71c1c);padding:36px;text-align:center;">'
          . '<h1 style="color:#fff;font-size:22px;">Paisible Fly – Agency</h1>'
          . '<p style="color:#ffcdd2;margin:6px 0 0;">Annulation confirmée</p></div>'
          . '<div style="padding:36px;background:#fff8f8;">'
          . '<p style="font-size:17px;color:#b71c1c;font-weight:bold;">Bonjour '.h($d['nom']).',</p>'
          . '<p style="color:#444;font-size:15px;line-height:1.7;">Votre rendez-vous a bien été <strong>annulé</strong>. Nous espérons vous revoir très prochainement.</p>'
          . '<div style="background:#fff0f0;border-left:4px solid #ef5350;padding:16px 18px;border-radius:8px;margin:20px 0;font-size:14px;color:#444;line-height:1.8;">'
          . '&#128196; Objet : '.h($d['objet']).'<br>&#128197; Date : '.h($d['date_rdv']).' à '.h($d['heure_rdv']).'</div>'
          . '<div style="text-align:center;">'
          . '<a href="'.BASE_URL.'" style="display:inline-block;background:linear-gradient(135deg,#f57c00,#e65100);color:#fff;padding:14px 32px;border-radius:10px;text-decoration:none;font-weight:bold;font-size:15px;">Réserver à nouveau</a>'
          . '</div></div>'.foot().'</div>';
    smtpSend($d['email'], $d['nom'], 'Annulation confirmée – Paisible Fly', $html);
}

function mailReminder(array $d): void {
    $cu   = BASE_URL.'/index.php?page=annuler&token='.$d['token'];
    $html = '<div style="font-family:Segoe UI,sans-serif;max-width:620px;margin:auto;border:1px solid #ffe0b2;border-radius:14px;overflow:hidden;">'
          . '<div style="background:linear-gradient(135deg,#f57c00,#e65100);padding:34px;text-align:center;">'
          . '<div style="font-size:54px;">&#9200;</div>'
          . '<h1 style="color:#fff;margin:8px 0 0;font-size:22px;">Rappel – Rendez-Vous dans 45 min</h1></div>'
          . '<div style="padding:34px;background:#fffdf9;">'
          . '<p style="font-size:17px;color:#bf360c;font-weight:bold;">Bonjour '.h($d['nom']).',</p>'
          . '<p style="color:#444;font-size:15px;line-height:1.7;">Votre rendez-vous est prévu <strong>dans environ 45 minutes</strong>.</p>'
          . '<div style="background:#fff3e0;border-left:4px solid #f57c00;padding:16px 18px;border-radius:8px;margin:20px 0;font-size:14px;color:#444;line-height:1.9;">'
          . '&#128196; <strong>Objet :</strong> '.h($d['objet']).'<br>'
          . '&#128197; <strong>Date :</strong> '.h($d['date_rdv']).'<br>'
          . '&#128336; <strong>Heure :</strong> '.h($d['heure_rdv']).'</div>'
          . '<div style="text-align:center;margin:20px 0;">'
          . '<a href="tel:+243844444486" style="display:inline-block;background:#1565c0;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:14px;margin:5px;">&#128222; +243 84 444 4486</a>'
          . '<a href="https://wa.me/12063363900" style="display:inline-block;background:#25D366;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:14px;margin:5px;">&#128172; WhatsApp</a>'
          . '</div>'
          . '<div style="border-top:1px solid #ffe0b2;padding-top:20px;text-align:center;">'
          . '<a href="'.$cu.'" style="display:inline-block;background:#fff;color:#c62828;border:2px solid #ef5350;padding:11px 28px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:14px;">Annuler mon rendez-vous</a>'
          . '</div></div>'.foot().'</div>';
    smtpSend($d['email'], $d['nom'], 'Rappel – Votre rendez-vous Paisible Fly dans 45 minutes !', $html);
}

// ================================================================
//  CRON : RAPPELS AUTOMATIQUES
//  URL cron : https://paisiblefly.com/index.php?action=reminder&secret=PF2026_cron_secret_key
// ================================================================
if (($_GET['action'] ?? '') === 'reminder') {
    if (($_GET['secret'] ?? '') !== REMINDER_SECRET) {
        http_response_code(403); exit('Accès refusé');
    }
    header('Content-Type: text/plain; charset=utf-8');
    $pdo = getDB();
    if (!$pdo) { echo "DB non disponible\n"; exit; }
    $now  = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));
    $stmt = $pdo->prepare("SELECT * FROM appointments WHERE status='pending' AND reminder_sent=0");
    $stmt->execute();
    $pending = $stmt->fetchAll();
    echo count($pending)." rendez-vous en attente\n";
    foreach ($pending as $appt) {
        $hr  = substr($appt['heure_rdv'], 0, 5);
        $rdv = new DateTime($appt['date_rdv'].' '.$hr.':00', new DateTimeZone('Africa/Kinshasa'));
        $diff = round(($rdv->getTimestamp() - $now->getTimestamp()) / 60);
        if ($diff < 40 || $diff > 50) continue;
        mailReminder([
            'nom'      => $appt['nom'],   'email'     => $appt['email'],
            'telephone'=> $appt['telephone'], 'objet' => $appt['objet'],
            'date_rdv' => $appt['date_rdv'], 'heure_rdv' => $hr,
            'token'    => $appt['token'],
        ]);
        $pdo->prepare("UPDATE appointments SET reminder_sent=1, status='reminded', reminded_at=NOW() WHERE id=?")
            ->execute([$appt['id']]);
        echo "Rappel envoyé – RDV #{$appt['id']} ({$appt['nom']})\n";
    }
    exit;
}

// ================================================================
//  API – CRÉNEAUX DISPONIBLES
//  ✅ Fonctionne même si la DB n'est pas encore configurée
// ================================================================
if (($_GET['action'] ?? '') === 'slots') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache');
    $from = $_GET['from'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-d');

    $hours = ['08:00','08:30','09:00','09:30','10:00','10:30','11:00','11:30',
              '12:00','12:30','13:00','13:30','14:00','14:30','15:00','15:30','16:00','16:30'];

    $days = []; $dc = 0; $off = 0;
    $fromTs = strtotime($from.' 00:00:00');
    $pdo    = getDB(); // peut être null si DB non configurée – OK

    while ($dc < 6) {
        $ts = strtotime("+{$off} days", $fromTs); $off++;
        if ((int)date('w', $ts) === 0) continue; // pas de dimanche
        $ds = date('Y-m-d', $ts);
        $now = time();

        // Récupérer les créneaux déjà réservés (silencieux si DB indisponible)
        $taken = [];
        if ($pdo) {
            try {
                $stmt = $pdo->prepare("SELECT heure_rdv FROM appointments WHERE date_rdv=? AND status='pending'");
                $stmt->execute([$ds]);
                $taken = array_flip(array_column($stmt->fetchAll(), 'heure_rdv'));
            } catch (Exception $e) { /* Ignore */ }
        }

        $slots = [];
        foreach ($hours as $t) {
            [$hh, $mm] = explode(':', $t);
            $sl = $ts + (int)$hh * 3600 + (int)$mm * 60;
            $slots[] = ['time' => $t, 'available' => $sl >= $now && !isset($taken[$t.':00'])];
        }
        $days[] = ['date' => $ds, 'slots' => $slots];
        $dc++;
    }
    echo json_encode(['days' => $days]);
    exit;
}

// ================================================================
//  API – RÉSERVATION
// ================================================================
if (($_GET['action'] ?? '') === 'book' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $in    = json_decode(file_get_contents('php://input'), true) ?? [];
    $nom   = trim($in['nom']       ?? '');
    $email = trim($in['email']     ?? '');
    $tel   = trim($in['telephone'] ?? '');
    $obj   = trim($in['objet']     ?? '');
    $dr    = trim($in['dateRdv']   ?? '');
    $hr    = trim($in['heureRdv']  ?? '');
    $msg   = trim($in['message']   ?? '');

    if (!$nom || !$email || !$tel || !$obj || !$dr || !$hr) {
        http_response_code(400); echo json_encode(['error' => 'Données invalides']); exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400); echo json_encode(['error' => 'E-mail invalide']); exit;
    }

    $pdo = getDB();
    if ($pdo) {
        // Vérifier la disponibilité du créneau
        $st = $pdo->prepare("SELECT id FROM appointments WHERE date_rdv=? AND heure_rdv=? AND status='pending'");
        $st->execute([$dr, $hr.':00']);
        if ($st->fetch()) {
            http_response_code(400); echo json_encode(['error' => "Ce créneau n'est plus disponible."]); exit;
        }
        // Enregistrer en base
        $token = bin2hex(random_bytes(20));
        $pdo->prepare("INSERT INTO appointments (token,nom,email,telephone,objet,date_rdv,heure_rdv,message,status,reminder_sent,created_at)
                       VALUES (?,?,?,?,?,?,?,?,'pending',0,NOW())")
            ->execute([$token, $nom, $email, $tel, $obj, $dr, $hr.':00', $msg ?: null]);
        $id = (int)$pdo->lastInsertId();
    } else {
        // DB non configurée : on génère quand même un token et on envoie les e-mails
        $token = bin2hex(random_bytes(20));
        $id    = 0;
    }

    $d = [
        'token'    => $token, 'nom'      => $nom,   'email' => $email,
        'telephone'=> $tel,   'objet'    => $obj,   'date_rdv' => $dr,
        'heure_rdv'=> $hr,    'message'  => $msg,
    ];

    // ✅ E-mail agence avec .ics
    mailBookingAgency($d);
    // ✅ E-mail client avec .ics
    mailBookingClient($d);

    echo json_encode(['id' => $id, 'token' => $token, 'status' => 'pending']);
    exit;
}

// ================================================================
//  PAGE ANNULATION
// ================================================================
if (($_GET['page'] ?? '') === 'annuler') {
    $token = preg_replace('/[^a-f0-9]/', '', ($_GET['token'] ?? ''));
    $state = 'invalid'; $appt = null;

    if ($token) {
        $pdo = getDB();
        if ($pdo) {
            $st = $pdo->prepare("SELECT * FROM appointments WHERE token=?");
            $st->execute([$token]); $row = $st->fetch();
            if ($row) {
                if ($row['status'] === 'cancelled') {
                    $state = 'already'; $appt = $row;
                } else {
                    $pdo->prepare("UPDATE appointments SET status='cancelled', cancelled_at=NOW() WHERE id=?")
                        ->execute([$row['id']]);
                    $state = 'done'; $appt = $row;
                    $d = [
                        'nom'       => $row['nom'],   'email'     => $row['email'],
                        'telephone' => $row['telephone'], 'objet' => $row['objet'],
                        'date_rdv'  => $row['date_rdv'],
                        'heure_rdv' => substr($row['heure_rdv'], 0, 5),
                    ];
                    mailCancelAgency($d);
                    mailCancelClient($d);
                }
            }
        }
    }
    $hd = $appt ? substr($appt['heure_rdv'], 0, 5) : '';
    $dd = $appt ? $appt['date_rdv'] : '';
?><!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Annulation – Paisible Fly</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',Arial,sans-serif;background:#fdf6ef;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px}
.card{background:#fff;border-radius:16px;box-shadow:0 4px 24px rgba(0,0,0,.1);max-width:460px;width:100%;overflow:hidden}
.ch{padding:36px;text-align:center}.icon{font-size:54px;margin-bottom:12px}
.ch h2{font-size:21px;font-weight:700;margin-bottom:6px}.ch p{color:#777;font-size:14px}
.db{background:#f5f5f5;margin:0 24px 24px;border-radius:10px;padding:16px}
.dr{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #e0e0e0;font-size:14px}
.dr:last-child{border:none}.dr span:first-child{color:#777;font-weight:500}.dr span:last-child{font-weight:600}
.cf{padding:16px 24px 28px;text-align:center}
.btn{display:block;text-align:center;padding:13px 32px;border-radius:10px;text-decoration:none;font-weight:700;font-size:15px;background:linear-gradient(135deg,#f57c00,#e65100);color:#fff}
</style></head><body>
<div class="card">
<?php if ($state === 'done'): ?>
  <div class="ch" style="background:linear-gradient(135deg,#e8f5e9,#f1f8e9)">
    <div class="icon">✅</div><h2 style="color:#2e7d32">Rendez-vous annulé</h2>
    <p>Votre rendez-vous a été annulé avec succès.</p></div>
<?php elseif ($state === 'already'): ?>
  <div class="ch" style="background:#f5f5f5">
    <div class="icon">❌</div><h2 style="color:#555">Déjà annulé</h2>
    <p>Ce rendez-vous a déjà été annulé.</p></div>
<?php else: ?>
  <div class="ch" style="background:linear-gradient(135deg,#fff8e1,#fde8e8)">
    <div class="icon">⚠️</div><h2 style="color:#c62828">Lien invalide ou expiré</h2>
    <p>Ce lien d'annulation n'est plus valide.</p></div>
<?php endif; ?>
<?php if ($appt): ?>
  <div class="db">
    <div class="dr"><span>Motif</span><span><?= h($appt['objet']) ?></span></div>
    <div class="dr"><span>Date</span><span><?= h($dd) ?></span></div>
    <div class="dr"><span>Heure</span><span><?= h($hd) ?></span></div>
  </div>
<?php endif; ?>
  <div class="cf"><a href="<?= BASE_URL ?>" class="btn">Prendre un nouveau rendez-vous</a></div>
</div></body></html><?php
    exit;
}

// ================================================================
//  PAGE PRINCIPALE
// ================================================================
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Paisible Fly – Prise de Rendez-Vous</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',Arial,sans-serif;background:#fdf6ef;color:#333;min-height:100vh}
.hdr{background:linear-gradient(135deg,#f57c00,#e65100);color:#fff;padding:18px 28px;display:flex;align-items:center;gap:12px}
.hdr h1{font-size:20px;font-weight:700}
.wrap{max-width:1080px;margin:0 auto;padding:28px 16px;display:grid;grid-template-columns:320px 1fr;gap:28px}
@media(max-width:768px){.wrap{grid-template-columns:1fr}}
.side h2{font-size:24px;font-weight:800;color:#bf360c;margin-bottom:10px;line-height:1.3}
.side p{color:#555;font-size:15px;line-height:1.7;margin-bottom:20px}
.icard{background:#e65100;color:#fff;border-radius:12px;padding:20px;margin-bottom:14px}
.icard h4{font-size:15px;margin-bottom:7px}
.icard p{font-size:13px;opacity:.9;line-height:1.6}
.card{background:#fff;border-radius:14px;box-shadow:0 4px 20px rgba(0,0,0,.08);border:1px solid #ffe0b2;overflow:hidden}
.card-hdr{background:#fdf6ef;border-bottom:1px solid #ffe0b2;padding:22px 26px}
.card-hdr h3{font-size:19px;font-weight:700;color:#bf360c}
.card-hdr p{color:#777;font-size:13px;margin-top:3px}
.card-body{padding:26px}
.cal-nav{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px}
.cal-nav h4{font-size:15px;font-weight:600}
.nav-btn{background:#fff;border:1px solid #ddd;border-radius:7px;padding:5px 11px;cursor:pointer;font-size:15px;line-height:1}
.nav-btn:hover{background:#fff3e0;border-color:#f57c00}
.nav-btn:disabled{opacity:.4;cursor:not-allowed}
.dgrid{display:grid;grid-template-columns:repeat(6,1fr);gap:10px}
@media(max-width:560px){.dgrid{grid-template-columns:repeat(3,1fr)}}
.dh{text-align:center;background:#fff3e0;border:1px solid #ffe0b2;border-radius:7px;padding:7px 3px;margin-bottom:7px}
.dh .dow{font-size:10px;text-transform:uppercase;font-weight:600;color:#e65100}
.dh .dom{font-size:18px;font-weight:800;color:#bf360c}
.slt{display:block;width:100%;background:#fff;border:1px solid #ddd;border-radius:6px;padding:7px 3px;font-size:13px;cursor:pointer;margin-bottom:5px;text-align:center;transition:all .15s}
.slt:hover:not(:disabled){background:#fff3e0;border-color:#f57c00;color:#e65100}
.slt.sel{background:#e65100;color:#fff;border-color:#e65100;font-weight:600}
.slt:disabled{opacity:.33;cursor:not-allowed}
.stitle{font-size:15px;font-weight:600;margin:22px 0 14px;padding-top:22px;border-top:1px solid #ffe0b2}
.fgrid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media(max-width:480px){.fgrid{grid-template-columns:1fr}}
.fg{display:flex;flex-direction:column;gap:5px}
.fg label{font-size:13px;font-weight:600;color:#555}
.fg input,.fg select,.fg textarea{border:1px solid #ddd;border-radius:7px;padding:9px 12px;font-size:14px;font-family:inherit;width:100%;transition:border-color .2s;background:#fff}
.fg input:focus,.fg select:focus,.fg textarea:focus{outline:none;border-color:#f57c00;box-shadow:0 0 0 3px rgba(245,124,0,.1)}
.fg textarea{resize:vertical;min-height:75px}
.full{grid-column:1/-1}
.sbtn{display:flex;align-items:center;justify-content:center;gap:8px;background:linear-gradient(135deg,#f57c00,#e65100);color:#fff;border:none;border-radius:10px;padding:13px 32px;font-size:15px;font-weight:700;cursor:pointer;width:100%;margin-top:6px;transition:opacity .2s}
.sbtn:hover{opacity:.9}.sbtn:disabled{opacity:.6;cursor:not-allowed}
.aerr{padding:12px 16px;border-radius:9px;font-size:13px;margin-bottom:14px;background:#ffebee;border:1px solid #ef9a9a;color:#c62828;display:none}
.ok-card{text-align:center;padding:44px 28px}
.ok-card .big{font-size:60px;margin-bottom:14px}
.ok-card h2{font-size:22px;font-weight:700;color:#2e7d32;margin-bottom:8px}
.ok-card p{color:#555;font-size:14px;margin-bottom:22px}
.dbox{background:#f5f5f5;border-radius:10px;padding:18px;text-align:left;margin-bottom:22px}
.drow{display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px solid #e0e0e0;font-size:14px}
.drow:last-child{border:none}.drow span:first-child{color:#777;font-weight:500}.drow span:last-child{font-weight:600}
.wa{display:inline-block;background:#25D366;color:#fff;padding:13px 26px;border-radius:9px;text-decoration:none;font-weight:700;font-size:14px;margin:5px}
.reb{display:inline-block;background:#fff;color:#e65100;border:2px solid #e65100;padding:11px 26px;border-radius:9px;font-weight:700;font-size:13px;cursor:pointer;margin:5px}
.spin{display:inline-block;width:16px;height:16px;border:2px solid rgba(255,255,255,.4);border-top-color:#fff;border-radius:50%;animation:sp .6s linear infinite;vertical-align:middle}
@keyframes sp{to{transform:rotate(360deg)}}
</style>
</head>
<body>

<div class="hdr"><span>✈️</span><h1>Paisible Fly – Prise de Rendez-Vous</h1></div>

<div class="wrap">
  <!-- SIDEBAR -->
  <div class="side">
    <h2>Prêt pour votre prochain voyage&nbsp;?</h2>
    <p>Prenez rendez-vous avec l'un de nos conseillers pour planifier votre séjour, obtenir votre visa ou réserver vos billets.</p>
    <div class="icard">
      <h4>📍 Notre agence</h4>
      <p>110, Av. Lokolela, Immeuble Voici l'homme<br>2ème niveau<br>Commune de Kinshasa, RDC</p>
    </div>
    <div class="icard">
      <h4>🏢 Service client</h4>
      <p>Une équipe dédiée à votre écoute pour vous accompagner dans toutes vos démarches.<br><br>📞 +243 84 444 4486</p>
    </div>
  </div>

  <!-- CARTE DE RÉSERVATION -->
  <div>
    <div class="card" id="bcard">
      <div class="card-hdr">
        <h3>Réserver un créneau</h3>
        <p>Sélectionnez la date et l'heure qui vous conviennent, puis renseignez vos coordonnées.</p>
      </div>
      <div class="card-body">
        <div class="cal-nav">
          <h4>Sélectionnez un créneau</h4>
          <div style="display:flex;align-items:center;gap:8px">
            <button class="nav-btn" id="prev-w" onclick="chWk(-1)" disabled>&#8249;</button>
            <span id="mlbl" style="font-size:13px;font-weight:600;min-width:110px;text-align:center"></span>
            <button class="nav-btn" onclick="chWk(1)">&#8250;</button>
          </div>
        </div>

        <div class="dgrid" id="dgrid">
          <p style="grid-column:1/-1;color:#aaa;text-align:center;padding:16px">Chargement...</p>
        </div>
        <p id="slt-err" style="color:#c62828;font-size:13px;display:none;margin-top:6px">
          Veuillez sélectionner un créneau horaire.
        </p>

        <div class="stitle">Vos coordonnées</div>
        <div id="gerr" class="aerr"></div>
        <form id="bform" onsubmit="doBook(event)">
          <div class="fgrid">
            <div class="fg">
              <label>Nom complet <span style="color:#c62828">*</span></label>
              <input type="text" id="nom" placeholder="Jean Dupont" required>
            </div>
            <div class="fg">
              <label>E-mail <span style="color:#c62828">*</span></label>
              <input type="email" id="email" placeholder="jean@exemple.com" required>
            </div>
            <div class="fg">
              <label>Téléphone <span style="color:#c62828">*</span></label>
              <input type="tel" id="tel" placeholder="+243..." required>
            </div>
            <div class="fg">
              <label>Objet du rendez-vous <span style="color:#c62828">*</span></label>
              <select id="obj" onchange="togOther()" required>
                <option value="">Sélectionnez un motif</option>
                <option>Renseignements</option>
                <option>Assistance Passeport</option>
                <option>Assistance Visa</option>
                <option>Réservation billet</option>
                <option>Réservation Hôtel</option>
                <option>Assurance Voyage</option>
                <option>Retrait ou Dépôt Document</option>
                <option>Paiement</option>
                <option>Autre</option>
              </select>
            </div>
            <div class="fg full" id="other-g" style="display:none">
              <label>Précisez l'objet <span style="color:#c62828">*</span></label>
              <input type="text" id="other-obj" placeholder="Ex : Informations entreprise">
            </div>
            <div class="fg full">
              <label>Message (optionnel)</label>
              <textarea id="msg" placeholder="Détails supplémentaires..."></textarea>
            </div>
          </div>
          <button class="sbtn" type="submit" id="sbtn">Réserver maintenant ➜</button>
        </form>
      </div>
    </div>

    <!-- Carte de confirmation -->
    <div class="card" id="ocard" style="display:none">
      <div class="ok-card">
        <div class="big">✅</div>
        <h2>Rendez-vous confirmé !</h2>
        <p>Un e-mail de confirmation avec votre invitation calendrier (.ics) vous a été envoyé.</p>
        <div class="dbox" id="odet"></div>
        <a href="https://wa.me/12063363900" target="_blank" class="wa">💬 Nous contacter sur WhatsApp</a>
        <button class="reb" onclick="resetF()">Prendre un autre rendez-vous</button>
      </div>
    </div>
  </div>
</div>

<script>
const MO  = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
const DOW = ['Dim','Lun','Mar','Mer','Jeu','Ven','Sam'];
let curFrom = todayStr(), selDate = '', selTime = '', cache = {};

function todayStr() { return new Date().toISOString().slice(0,10); }
function addDays(s,n){ const d=new Date(s+'T00:00:00'); d.setDate(d.getDate()+n); return d.toISOString().slice(0,10); }
function fmtMY(s)    { const d=new Date(s+'T00:00:00'); return MO[d.getMonth()]+' '+d.getFullYear(); }
function fmtDOW(s)   { return DOW[new Date(s+'T00:00:00').getDay()]; }
function fmtD(s)     { return parseInt(s.slice(8), 10); }

async function loadSlots(from) {
  if (cache[from]) return cache[from];
  try {
    const r = await fetch('index.php?action=slots&from='+from);
    if (!r.ok) throw new Error('HTTP '+r.status);
    const d = await r.json();
    cache[from] = d;
    return d;
  } catch(e) {
    return null;
  }
}

async function renderCal() {
  document.getElementById('mlbl').textContent = fmtMY(curFrom);
  document.getElementById('prev-w').disabled  = curFrom <= todayStr();
  const g = document.getElementById('dgrid');
  g.innerHTML = '<p style="grid-column:1/-1;color:#aaa;text-align:center;padding:16px">Chargement...</p>';
  const data = await loadSlots(curFrom);
  if (!data || !data.days) {
    g.innerHTML = '<p style="grid-column:1/-1;color:#c62828;text-align:center;padding:16px;">Erreur de chargement. Rechargez la page.</p>';
    return;
  }
  g.innerHTML = '';
  data.days.forEach(day => {
    const col = document.createElement('div');
    col.innerHTML = '<div class="dh"><div class="dow">'+fmtDOW(day.date)+'</div><div class="dom">'+fmtD(day.date)+'</div></div>';
    day.slots.forEach(sl => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'slt'+(selDate===day.date&&selTime===sl.time?' sel':'');
      b.textContent = sl.time;
      b.disabled    = !sl.available && !(selDate===day.date&&selTime===sl.time);
      b.onclick = () => {
        selDate = day.date; selTime = sl.time;
        document.getElementById('slt-err').style.display = 'none';
        document.querySelectorAll('.slt').forEach(x => x.classList.remove('sel'));
        b.classList.add('sel');
      };
      col.appendChild(b);
    });
    g.appendChild(col);
  });
}

function chWk(d) {
  const n = addDays(curFrom, d*7);
  if (n < todayStr()) return;
  curFrom = n; selDate = ''; selTime = '';
  renderCal();
}

function togOther() {
  document.getElementById('other-g').style.display =
    document.getElementById('obj').value === 'Autre' ? 'flex' : 'none';
}

async function doBook(e) {
  e.preventDefault();
  document.getElementById('gerr').style.display = 'none';
  if (!selDate || !selTime) { document.getElementById('slt-err').style.display='block'; return; }
  const nom    = document.getElementById('nom').value.trim();
  const email  = document.getElementById('email').value.trim();
  const tel    = document.getElementById('tel').value.trim();
  const objSel = document.getElementById('obj').value;
  const other  = document.getElementById('other-obj').value.trim();
  const msg    = document.getElementById('msg').value.trim();
  const obj    = objSel === 'Autre' ? other : objSel;
  if (!nom || !email || !tel || !obj) {
    const er = document.getElementById('gerr');
    er.textContent = 'Veuillez remplir tous les champs obligatoires.';
    er.style.display = 'block'; return;
  }
  const btn = document.getElementById('sbtn');
  btn.disabled = true;
  btn.innerHTML = '<span class="spin"></span> Réservation en cours...';
  try {
    const r = await fetch('index.php?action=book', {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({nom, email, telephone:tel, objet:obj, dateRdv:selDate, heureRdv:selTime, message:msg})
    });
    const data = await r.json();
    if (!r.ok) {
      const er = document.getElementById('gerr');
      er.textContent = data.error || 'Une erreur est survenue.';
      er.style.display = 'block';
      btn.disabled = false; btn.innerHTML = 'Réserver maintenant ➜'; return;
    }
    document.getElementById('bcard').style.display = 'none';
    document.getElementById('odet').innerHTML =
      '<div class="drow"><span>Motif</span><span>'+obj+'</span></div>'
    + '<div class="drow"><span>Date</span><span>'+selDate+'</span></div>'
    + '<div class="drow"><span>Heure</span><span>'+selTime+'</span></div>'
    + '<div class="drow"><span>Nom</span><span>'+nom+'</span></div>';
    document.getElementById('ocard').style.display = 'block';
    window.scrollTo({top:0, behavior:'smooth'});
  } catch(err) {
    const er = document.getElementById('gerr');
    er.textContent = 'Erreur réseau. Veuillez réessayer.';
    er.style.display = 'block';
    btn.disabled = false; btn.innerHTML = 'Réserver maintenant ➜';
  }
}

function resetF() {
  document.getElementById('bform').reset();
  document.getElementById('ocard').style.display = 'none';
  document.getElementById('bcard').style.display = 'block';
  selDate = ''; selTime = ''; cache = {}; curFrom = todayStr();
  renderCal();
}

renderCal();
</script>
</body>
</html>
