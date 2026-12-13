<?php
/**
 * Service d'envoi d'e-mails SMTP — PHPMailer
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$phpmailerPaths = [
    dirname(__DIR__) . '/phpmailer/src/',
    dirname(__DIR__) . '/phpmailer/',
    __DIR__ . '/../phpmailer/src/',
    __DIR__ . '/../phpmailer/',
    dirname(__DIR__) . '/vendor/phpmailer/phpmailer/src/',
];

$phpmailerLoaded = false;
foreach ($phpmailerPaths as $p) {
    if (file_exists($p . 'PHPMailer.php')) {
        require_once $p . 'Exception.php';
        require_once $p . 'PHPMailer.php';
        require_once $p . 'SMTP.php';
        $phpmailerLoaded = true;
        break;
    }
}
if (!$phpmailerLoaded) {
    throw new Exception('PHPMailer introuvable');
}

if (is_file(__DIR__ . '/PfBourseMails.php')) {
    require_once __DIR__ . '/PfBourseMails.php';
}

class MailerService
{
    private $config;

    public function __construct($config)
    {
        $this->config = $config;
    }

    private function createMailer()
    {
        $smtp = $this->config['smtp'];
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $smtp['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $smtp['username'];
        $mail->Password = $smtp['password'];
        $mail->SMTPSecure = $smtp['encryption'] === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $smtp['port'];
        $mail->CharSet = 'UTF-8';
        $fromName = !empty($smtp['from_name']) ? $smtp['from_name'] : 'Paisible Fly - Agency';
        $mail->setFrom($smtp['from_email'], $fromName);

        return $mail;
    }

    /**
     * Accusé candidat — Welcome + bouton WhatsApp « Suivez-nous » (+ PDF).
     * (Ancien mail « Vérifier vos résultats ici » SUPPRIMÉ.)
     */
    public function sendCandidateReceipt($data, $dossierNumber, $pdfPath)
    {
        $this->sendBourseCandidateReceipt($data, $dossierNumber, $pdfPath);
    }

    /**
     * Retrouve le fichier photo (chemin fourni, sinon archive candidatures/).
     */
    private function resolveAgencyPhoto($photoPath, $dossierNumber)
    {
        if ($photoPath && is_file($photoPath) && is_readable($photoPath)) {
            $real = realpath($photoPath);
            return $real !== false ? $real : $photoPath;
        }

        $root = (string) ($this->config['paths']['root'] ?? dirname(__DIR__));
        $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $dossierNumber));

        if (!function_exists('findCandidatureFolder') && is_file(__DIR__ . '/CandidatureArchive.php')) {
            require_once __DIR__ . '/CandidatureArchive.php';
        }
        if (function_exists('findCandidatureFolder') && function_exists('findCandidaturePhotoPath')) {
            $folder = findCandidatureFolder($root, $dossier);
            if ($folder) {
                $found = findCandidaturePhotoPath($folder, $dossier);
                if ($found && is_file($found) && is_readable($found)) {
                    $real = realpath($found);
                    return $real !== false ? $real : $found;
                }
            }
        }

        foreach (['candidatures', 'Candidatures'] as $dirName) {
            $base = $root . DIRECTORY_SEPARATOR . $dirName;
            if (!is_dir($base)) {
                continue;
            }
            $matches = glob($base . DIRECTORY_SEPARATOR . '*_' . $dossier . DIRECTORY_SEPARATOR . $dossier . '.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE);
            if (!$matches) {
                $matches = glob($base . DIRECTORY_SEPARATOR . '*_' . $dossier . DIRECTORY_SEPARATOR . '*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE);
            }
            if (!empty($matches) && is_file($matches[0])) {
                $real = realpath($matches[0]);
                return $real !== false ? $real : $matches[0];
            }
        }

        return null;
    }

    /**
     * Mail agence #1 — intégralité + PHOTO, puis enchaîne FORCÉMENT le mail #2 résumé.
     */
    public function sendAgencyNotification($data, $dossierNumber, $photoPath = null)
    {
        $mail = $this->createMailer();
        $mail->SMTPKeepAlive = false;
        $mail->setFrom($this->config['smtp']['from_email'], 'Paisible Fly - Agency');
        $mail->clearAddresses();
        $mail->clearCCs();
        $mail->clearBCCs();
        $mail->addAddress($this->agencyOnlyAddress());
        $mail->MessageID = '<pf-full-' . time() . '-' . mt_rand(1000, 9999) . '@paisiblefly.com>';

        $resolvedPhoto = $this->resolveAgencyPhoto($photoPath, $dossierNumber);

        if (class_exists('PfBourseMails', false) && method_exists('PfBourseMails', 'submissionAgencyFull')) {
            $tpl = PfBourseMails::submissionAgencyFull($data, $dossierNumber);
            $mail->Subject = $tpl['subject'];
            $html = $tpl['html'];
            $mail->AltBody = $tpl['alt'];
        } else {
            $mail->Subject = 'Candidature complète (avec photo) — Numéro : ' . $dossierNumber;
            $html = '<p>Nouvelle candidature : ' . htmlspecialchars((string) $dossierNumber, ENT_QUOTES, 'UTF-8') . '</p>';
            $mail->AltBody = 'Nouvelle candidature ' . $dossierNumber;
        }

        if ($resolvedPhoto) {
            $ext = strtolower(pathinfo($resolvedPhoto, PATHINFO_EXTENSION) ?: 'jpg');
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                $ext = 'jpg';
            }
            $attachName = 'Photo_Identite_' . preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber)) . '.' . $ext;
            $mail->addAttachment($resolvedPhoto, $attachName);
            try {
                $mail->addEmbeddedImage($resolvedPhoto, 'photo_identite_cid', $attachName);
                $preview = '<p style="margin:20px 0 8px;font-weight:700;color:#1a1a2e;">Photo d\'identité :</p>'
                    . '<p style="margin:0 0 15px 0;"><img src="cid:photo_identite_cid" alt="Photo candidat" '
                    . 'style="max-width:220px;height:auto;border-radius:8px;border:1px solid #e8eaef;"></p>';
                if (stripos($html, 'La photo d') !== false) {
                    $replaced = preg_replace(
                        '/<p[^>]*>\s*La photo d[^<]*<\/p>/iu',
                        $preview . '<p style="margin:0 0 15px 0;font-size:13px;color:#6b7280;">La photo est aussi jointe en pièce jointe à cet e-mail.</p>',
                        $html,
                        1
                    );
                    if (is_string($replaced) && $replaced !== '') {
                        $html = $replaced;
                    }
                } elseif (stripos($html, 'photo_identite_cid') === false) {
                    $html .= $preview;
                }
            } catch (Throwable $e) {
                // pièce jointe déjà ajoutée
            }
        } else {
            $html .= '<p style="margin:15px 0;color:#b91c1c;"><strong>Attention :</strong> photo d\'identité introuvable sur le serveur au moment de l\'envoi.</p>';
        }

        $mail->isHTML(true);
        $mail->Body = $html;
        $mail->send();
        try {
            $mail->smtpClose();
        } catch (Throwable $e) {
            // ignore
        }
        unset($mail);
        $this->logAgencyMail('FULL+PHOTO OK ' . $dossierNumber);
    }

    /**
     * Destinataire unique des mails agence (jamais le candidat).
     */
    private function agencyOnlyAddress()
    {
        return 'infos@paisiblefly.com';
    }

    /**
     * Mail agence #2 — résumé court « Nouveau dépôt de dossier ».
     * Uniquement vers infos@paisiblefly.com (pas le mail candidat).
     */
    public function sendAgencySummaryNotification($data, $dossierNumber)
    {
        $toAgency = $this->agencyOnlyAddress();
        $mail = $this->createMailer();
        $mail->SMTPKeepAlive = false;
        $mail->setFrom($this->config['smtp']['from_email'], 'Paisible Fly - Agency');
        $mail->clearAddresses();
        $mail->clearCCs();
        $mail->clearBCCs();
        $mail->addAddress($toAgency);
        $mail->MessageID = '<pf-sum-' . time() . '-' . mt_rand(1000, 9999) . '@paisiblefly.com>';

        $nom = (string) ($data['nom_complet'] ?? '');
        $emailCand = (string) ($data['email'] ?? '');
        $tel = (string) ($data['telephone'] ?? '');

        $mail->Subject = 'Nouveau dépôt de dossier - Numéro : ' . $dossierNumber;
        if (class_exists('PfBourseMails', false)) {
            $tpl = PfBourseMails::submissionAgency($nom, $emailCand, $tel, $dossierNumber);
            $mail->Subject = $tpl['subject'];
            $mail->Body    = $tpl['html'];
            $mail->AltBody = $tpl['alt'];
        } else {
            $n = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
            $e = htmlspecialchars($emailCand, ENT_QUOTES, 'UTF-8');
            $t = htmlspecialchars($tel, ENT_QUOTES, 'UTF-8');
            $d = htmlspecialchars((string) $dossierNumber, ENT_QUOTES, 'UTF-8');
            $mail->Body = '<p style="margin:0 0 15px 0;">Vous venez de recevoir une nouvelle demande de bourse d\'études sur votre site.</p>'
                . '<p style="margin:0 0 15px 0;"><strong>Candidat(e) :</strong></p>'
                . '<ul><li><strong>Nom :</strong> ' . $n . '</li><li><strong>Mail :</strong> ' . $e . '</li>'
                . '<li><strong>Téléphone :</strong> ' . $t . '</li><li><strong>N° dossier :</strong> ' . $d . '</li></ul>'
                . '<p style="margin:0 0 15px 0;">Si vous souhaitez voir plus de détails, veuillez vérifier son dossier complet sur le tableau de bord.</p>';
            $mail->AltBody = "Nouveau dépôt {$dossierNumber}\nNom: {$nom}\nMail: {$emailCand}\nTél: {$tel}";
        }
        $mail->isHTML(true);
        $ok = $mail->send();
        try {
            $mail->smtpClose();
        } catch (Throwable $e) {
            // ignore
        }
        $this->logAgencyMail('SUMMARY send()=' . ($ok ? '1' : '0') . ' dossier=' . $dossierNumber . ' to=' . $toAgency . ' (agency-only)');
        if (!$ok) {
            throw new \RuntimeException('SMTP summary send failed: ' . $mail->ErrorInfo);
        }
    }

    /**
     * Welcome + WhatsApp + PDF.
     */
    public function sendBourseCandidateReceipt($data, $dossierNumber, $pdfPath)
    {
        $mail = $this->createMailer();
        $mail->setFrom($this->config['smtp']['from_email'], 'Paisible Fly - Agency');
        $mail->addAddress($data['email'], $data['nom_complet']);

        if (class_exists('PfBourseMails', false)) {
            $tpl = PfBourseMails::submissionCandidate($data['nom_complet'], $dossierNumber);
            $mail->Subject = $tpl['subject'];
            $mail->isHTML(true);
            $mail->Body    = $tpl['html'];
            $mail->AltBody = $tpl['alt'];
        } else {
            $wa = 'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22';
            $nom = htmlspecialchars((string) $data['nom_complet'], ENT_QUOTES, 'UTF-8');
            $dos = htmlspecialchars((string) $dossierNumber, ENT_QUOTES, 'UTF-8');
            $mail->Subject = 'Accusé de Réception – Inscription Bourse';
            $mail->isHTML(true);
            $mail->Body = '<p style="margin:0 0 15px 0;">Welcome ! Bonjour cher(e) <strong>' . $nom . '</strong>,</p>'
                . '<p style="margin:0 0 15px 0;">nous vous accusons réception de votre dossier. Votre inscription sous le numéro <strong>'
                . $dos . '</strong> a été enregistrée avec succès.</p>'
                . '<p style="margin:0 0 15px 0;">Pour ne plus rien manquer de nos informations, offres et opportunités de voyage à travers le monde, '
                . 'veuillez rejoindre notre chaîne WhatsApp en cliquant sur le bouton ci-dessous.</p>'
                . '<p style="text-align:center;margin:28px 0;"><a href="' . $wa . '" style="display:inline-block;background:#c9a227;color:#1a1a2e;'
                . 'padding:14px 36px;text-decoration:none;font-weight:700;border-radius:10px;">Suivez-nous</a></p>';
            $mail->AltBody = "Welcome ! Bonjour cher(e) {$data['nom_complet']}, dossier {$dossierNumber}. WhatsApp: {$wa}";
        }

        if ($pdfPath && is_file($pdfPath)) {
            $mail->addAttachment($pdfPath, 'Accuse_Reception_' . $dossierNumber . '.pdf');
        }

        $mail->send();
    }

    /**
     * Dossier file d'attente résumés agence (secours si sleep coupé par Hostinger).
     */
    private function pendingSummaryDir()
    {
        $gen = (string) ($this->config['paths']['generated'] ?? (dirname(__DIR__) . '/generated'));
        $dir = rtrim($gen, '/\\') . '/pending_agency_summary';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    private function logAgencyMail($line)
    {
        $gen = (string) ($this->config['paths']['generated'] ?? (dirname(__DIR__) . '/generated'));
        if (!is_dir($gen)) {
            @mkdir($gen, 0755, true);
        }
        @file_put_contents(
            rtrim($gen, '/\\') . '/mail-agency.log',
            '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    private function queueAgencySummary(array $data, $dossierNumber, $delaySeconds = 5)
    {
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber));
        if ($safe === '') {
            return false;
        }
        $payload = [
            'dossier_number' => $safe,
            'send_at'        => time() + max(1, (int) $delaySeconds),
            'nom_complet'    => (string) ($data['nom_complet'] ?? ''),
            'email'          => (string) ($data['email'] ?? ''),
            'telephone'      => (string) ($data['telephone'] ?? ''),
            'queued_at'      => date('c'),
        ];
        $path = $this->pendingSummaryDir() . '/' . $safe . '.json';
        $ok = (bool) @file_put_contents(
            $path,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
        $this->logAgencyMail('QUEUE summary ' . $safe . ' send_at=' . $payload['send_at'] . ' ok=' . ($ok ? '1' : '0'));
        return $ok;
    }

    private function clearQueuedAgencySummary($dossierNumber)
    {
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber));
        $path = $this->pendingSummaryDir() . '/' . $safe . '.json';
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Envoie les résumés en file d'attente dont le délai est écoulé.
     * Appelé par le cron chaque minute (secours Hostinger).
     *
     * @return array{sent:int,pending:int,errors:int}
     */
    public static function processPendingAgencySummaries($config = null)
    {
        $stats = ['sent' => 0, 'pending' => 0, 'errors' => 0];
        $root = dirname(__DIR__);
        if ($config === null) {
            $config = [
                'smtp' => [
                    'host'       => 'smtp.hostinger.com',
                    'port'       => 465,
                    'username'   => 'infos@paisiblefly.com',
                    'password'   => '',
                    'encryption' => 'ssl',
                    'from_email' => 'infos@paisiblefly.com',
                    'from_name'  => 'Paisible Fly - Agency',
                ],
                'agency_email' => 'infos@paisiblefly.com',
                'paths' => [
                    'root'      => $root,
                    'generated' => $root . '/generated',
                ],
            ];
        }
        if (!class_exists('PfBourseMails', false) && is_file($root . '/includes/PfBourseMails.php')) {
            require_once $root . '/includes/PfBourseMails.php';
        }

        $dir = rtrim((string) ($config['paths']['generated'] ?? ($root . '/generated')), '/\\') . '/pending_agency_summary';
        if (!is_dir($dir)) {
            return $stats;
        }

        $mailer = new self($config);
        $now = time();
        foreach (glob($dir . '/B-*.json') ?: [] as $file) {
            $row = json_decode((string) @file_get_contents($file), true);
            if (!is_array($row) || empty($row['dossier_number'])) {
                @unlink($file);
                continue;
            }
            $sendAt = (int) ($row['send_at'] ?? 0);
            if ($sendAt > $now) {
                $stats['pending']++;
                continue;
            }
            try {
                $mailer->sendAgencySummaryNotification($row, $row['dossier_number']);
                @unlink($file);
                $stats['sent']++;
                $mailer->logAgencyMail('CRON summary OK ' . $row['dossier_number']);
            } catch (Throwable $e) {
                $stats['errors']++;
                $mailer->logAgencyMail('CRON summary FAIL ' . $row['dossier_number'] . ' ' . $e->getMessage());
            }
        }
        return $stats;
    }

    /**
     * Agence : dossier complet + photo uniquement au Postulez.
     * Le résumé « Nouveau dépôt » part via l’automatisation cron (~90 s).
     */
    public function sendBourseAgencyNotification($data, $dossierNumber, $photoPath = null)
    {
        @ignore_user_abort(true);
        @set_time_limit(120);

        try {
            $this->sendAgencyNotification($data, $dossierNumber, $photoPath);
            $this->logAgencyMail('FULL+PHOTO OK ' . $dossierNumber);
        } catch (Throwable $e) {
            $this->logAgencyMail('FULL FAIL ' . $dossierNumber . ' ' . $e->getMessage());
            throw $e;
        }
    }
}
