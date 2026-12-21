<?php
/**
 * Paisible Fly — moteur d'envoi SMTP + tracking meta + rendu {{ variables }}
 */

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/PfMailTemplates.php';

class PfMail
{
    public const AGENCY_EMAIL = 'infos@paisiblefly.com';
    public const HELP_EMAIL   = 'help@paisiblefly.com';
    public const FROM_NAME    = 'Paisible Fly – Agency';
    public const LOGIN_URL    = 'https://paisiblefly.com/verification-etudiant.php';
    public const RDV_URL      = 'https://paisiblefly.com/rendez-vous';
    public const WHATSAPP_LOCK_URL = 'https://wa.me/12063363920?text=Bonjour%20%21%20Paisible%20Fly%2C%20je%20vous%20contacte%20parce%20que%20mon%20compte%20a%20%C3%A9t%C3%A9%20verrouill%C3%A9.%20Je%20souhaite%20finaliser%20mes%20d%C3%A9marches%20pour%20cette%20bourse%20d%27%C3%A9tudes.%20Merci%20de%20me%20dire%20quoi%20faire.%20Je%20reste%20en%20attente';

    /** Durée chrono : 72h30 */
    public const CHRONO_SECONDS = (72 * 3600) + (30 * 60);

    /** Durée chrono après paiement validé + PIN : 720h30 (≈ 30 jours) */
    public const CHRONO_POST_PAY_SECONDS = (720 * 3600) + (30 * 60);

    public static function smtpConfig(): array
    {
        $smtp = [
            'host'       => 'smtp.hostinger.com',
            'port'       => 465,
            'username'   => 'infos@paisiblefly.com',
            'password'   => '',
            'encryption' => 'ssl',
            'from_email' => 'infos@paisiblefly.com',
            'from_name'  => self::FROM_NAME,
            'agency_email' => self::AGENCY_EMAIL,
        ];
        $configFile = dirname(__DIR__) . '/config/config.php';
        if (is_file($configFile)) {
            try {
                $config = require $configFile;
                if (!empty($config['smtp']) && is_array($config['smtp'])) {
                    $smtp = array_merge($smtp, $config['smtp']);
                }
                if (!empty($config['agency_email'])) {
                    $smtp['agency_email'] = trim((string) $config['agency_email']);
                }
            } catch (Throwable $e) {
                // défauts
            }
        }
        /* Garantir identité / mot de passe (évite override env vide ou faux sur Hostinger) */
        $smtp['username'] = trim((string) ($smtp['username'] ?? 'infos@paisiblefly.com'));
        $smtp['from_email'] = trim((string) ($smtp['from_email'] ?? $smtp['username']));
        $pass = (string) ($smtp['password'] ?? '');
        if ($pass === '') {
            $pass = '';
        }
        $smtp['password'] = $pass;
        return $smtp;
    }

    /** Destinataire agence (config prioritaire). */
    public static function agencyInbox(): string
    {
        $smtp = self::smtpConfig();
        if (!empty($smtp['agency_email'])) {
            return trim((string) $smtp['agency_email']);
        }
        return self::AGENCY_EMAIL;
    }

    public static function generatedDir(): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        $configFile = $root . '/config/config.php';
        if (is_file($configFile)) {
            try {
                $config = require $configFile;
                if (!empty($config['paths']['generated'])) {
                    $dir = $config['paths']['generated'];
                }
            } catch (Throwable $e) {
                // défaut
            }
        }
        return rtrim(str_replace('\\', '/', $dir), '/');
    }

    public static function findPhpMailerDir(): ?string
    {
        $dirs = [
            dirname(__DIR__) . '/phpmailer/src/',
            dirname(__DIR__) . '/phpmailer/',
            dirname(__DIR__) . '/vendor/phpmailer/phpmailer/src/',
        ];
        foreach ($dirs as $dir) {
            if (is_file($dir . 'PHPMailer.php')) {
                return $dir;
            }
        }
        return null;
    }

    public static function bootMailer(): void
    {
        $dir = self::findPhpMailerDir();
        if ($dir === null) {
            throw new RuntimeException('PHPMailer introuvable.');
        }
        require_once $dir . 'Exception.php';
        require_once $dir . 'PHPMailer.php';
        require_once $dir . 'SMTP.php';
    }

    /**
     * Profils SMTP à essayer (Hostinger : 465 SSL puis 587 STARTTLS).
     * Le profil qui a déjà marché (test / envoi) est tenté en premier.
     *
     * @return array<int,array>
     */
    public static function smtpAttempts(): array
    {
        $base = self::smtpConfig();
        $user = (string) $base['username'];
        $pass = (string) $base['password'];
        $from = (string) ($base['from_email'] ?? $user);
        $name = (string) ($base['from_name'] ?? self::FROM_NAME);
        $host = trim((string) ($base['host'] ?? 'smtp.hostinger.com'));
        if ($host === '') {
            $host = 'smtp.hostinger.com';
        }

        $mk = function ($label, $h, $port, $enc) use ($user, $pass, $from, $name) {
            return [
                'label' => $label,
                'host' => $h,
                'port' => (int) $port,
                'encryption' => $enc,
                'username' => $user,
                'password' => $pass,
                'from_email' => $from,
                'from_name' => $name,
            ];
        };

        /* 587 d’abord : moins d’échecs Auth répétés sur 465 (Hostinger). */
        $attempts = [];
        $attempts[] = $mk('tls-587', $host, 587, 'tls');
        $attempts[] = $mk('ssl-465', $host, 465, 'ssl');
        if (stripos($host, 'hostinger') !== false) {
            $attempts[] = $mk('domain-tls-587', 'smtp.paisiblefly.com', 587, 'tls');
            $attempts[] = $mk('domain-ssl-465', 'smtp.paisiblefly.com', 465, 'ssl');
        }

        $preferred = self::loadPreferredSmtpLabel();
        if ($preferred !== '') {
            usort($attempts, function ($a, $b) use ($preferred) {
                $ap = (($a['label'] ?? '') === $preferred) ? 0 : 1;
                $bp = (($b['label'] ?? '') === $preferred) ? 0 : 1;
                return $ap - $bp;
            });
        }

        /* Dédupliquer host+port */
        $seen = [];
        $out = [];
        foreach ($attempts as $a) {
            $k = strtolower($a['host'] . ':' . $a['port']);
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = $a;
        }
        return $out;
    }

    public static function preferredSmtpPath(): string
    {
        return self::generatedDir() . '/smtp-preferred.json';
    }

    public static function loadPreferredSmtpLabel(): string
    {
        $path = self::preferredSmtpPath();
        if (!is_file($path)) {
            return '';
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return '';
        }
        return trim((string) ($raw['label'] ?? ''));
    }

    public static function savePreferredSmtpLabel(string $label): void
    {
        $label = trim($label);
        if ($label === '') {
            return;
        }
        $dir = self::generatedDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            self::preferredSmtpPath(),
            json_encode([
                'label' => $label,
                'saved_at' => date('c'),
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public static function configureMailer(PHPMailer $mail, array $smtp): void
    {
        $mail->isSMTP();
        $mail->Host       = (string) ($smtp['host'] ?? 'smtp.hostinger.com');
        $mail->SMTPAuth   = true;
        $mail->AuthType   = 'LOGIN';
        $mail->Username   = (string) ($smtp['username'] ?? '');
        $mail->Password   = (string) ($smtp['password'] ?? '');
        $enc = strtolower((string) ($smtp['encryption'] ?? 'ssl'));
        $mail->SMTPSecure = ($enc === 'tls' || $enc === 'starttls')
            ? PHPMailer::ENCRYPTION_STARTTLS
            : PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = (int) ($smtp['port'] ?? 465);
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 25;
        $mail->SMTPAutoTLS = true;
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ];
        $from = (string) ($smtp['from_email'] ?? $smtp['username'] ?? 'infos@paisiblefly.com');
        $mail->setFrom($from, (string) ($smtp['from_name'] ?? self::FROM_NAME));
        $mail->clearReplyTos();
        $mail->addReplyTo($from, (string) ($smtp['from_name'] ?? self::FROM_NAME));
    }

    public static function createMailer(?array $smtpOverride = null): PHPMailer
    {
        self::bootMailer();
        $smtp = $smtpOverride ?: self::smtpConfig();
        $mail = new PHPMailer(true);
        self::configureMailer($mail, $smtp);
        return $mail;
    }

    /**
     * Test rapide SMTP (sans corps utile) — retourne le profil qui a fonctionné.
     *
     * @return array{ok:bool,label:?string,error:?string,tried:string[]}
     */
    public static function testSmtp(?string $toEmail = null): array
    {
        $to = $toEmail ?: self::agencyInbox();
        $tried = [];
        $lastErr = null;
        foreach (self::smtpAttempts() as $smtp) {
            $label = (string) ($smtp['label'] ?? ($smtp['host'] . ':' . $smtp['port']));
            $tried[] = $label;
            try {
                $mail = self::createMailer($smtp);
                $mail->addAddress($to, 'Paisible Fly Test');
                $mail->isHTML(false);
                $mail->Subject = 'Test SMTP Paisible Fly';
                $mail->Body = 'OK — test SMTP ' . $label . ' @ ' . date('c');
                $mail->send();
                self::savePreferredSmtpLabel($label);
                return ['ok' => true, 'label' => $label, 'error' => null, 'tried' => $tried];
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
                self::logMailError($to, 'Test SMTP ' . $label, $lastErr);
            }
        }
        return ['ok' => false, 'label' => null, 'error' => $lastErr, 'tried' => $tried];
    }

    public static function render(string $html, array $vars): string
    {
        foreach ($vars as $key => $value) {
            $html = str_replace('{{ ' . $key . ' }}', (string) $value, $html);
            $html = str_replace('{{' . $key . '}}', (string) $value, $html);
        }
        return $html;
    }

    public static function sendHtml(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        array $vars = [],
        ?string $attachmentBinary = null,
        ?string $attachmentName = null,
        ?string $attachmentMime = null
    ): void {
        $subjectR = self::render($subject, $vars);
        $body = self::render($htmlBody, $vars);
        $alt = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $body)), ENT_QUOTES, 'UTF-8'));
        $lastErr = null;
        foreach (self::smtpAttempts() as $smtp) {
            try {
                $mail = self::createMailer($smtp);
                $mail->addAddress($toEmail, $toName);
                $mail->isHTML(true);
                $mail->Subject = $subjectR;
                $mail->Body = $body;
                $mail->AltBody = $alt;
                if ($attachmentBinary !== null && $attachmentBinary !== '' && $attachmentName) {
                    $mime = $attachmentMime ?: 'application/octet-stream';
                    $mail->addStringAttachment($attachmentBinary, $attachmentName, PHPMailer::ENCODING_BASE64, $mime);
                }
                $mail->send();
                $label = (string) ($smtp['label'] ?? '');
                if ($label !== '') {
                    self::savePreferredSmtpLabel($label);
                }
                return;
            } catch (Throwable $e) {
                $lastErr = $e->getMessage();
            }
        }
        $msg = $lastErr ?: 'SMTP fail';
        self::logMailError($toEmail, $subjectR, $msg);
        throw new RuntimeException($msg);
    }

    public static function logMailError(string $to, string $subject, string $error): void
    {
        $dir = self::generatedDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $line = '[' . date('c') . '] to=' . $to . ' | subject=' . $subject . ' | ' . $error . "\n";
        @file_put_contents($dir . '/mail-errors.log', $line, FILE_APPEND | LOCK_EX);
    }

    public static function metaPath(string $dossier): string
    {
        return self::generatedDir() . '/meta_' . strtoupper($dossier) . '.json';
    }

    public static function loadMeta(string $dossier): array
    {
        $path = self::metaPath($dossier);
        if (!is_file($path)) {
            return ['dossier_number' => strtoupper($dossier), 'mails' => []];
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            $data = ['dossier_number' => strtoupper($dossier)];
        }
        if (!isset($data['mails']) || !is_array($data['mails'])) {
            $data['mails'] = [];
        }
        return $data;
    }

    public static function saveMeta(string $dossier, array $meta): bool
    {
        $dir = self::generatedDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $meta['dossier_number'] = strtoupper($dossier);
        $meta['updated_at'] = date('c');
        return (bool) @file_put_contents(
            self::metaPath($dossier),
            json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /** Fichier dédié : confirmation frais (survit même si meta est réécrit) */
    public static function fraisConfirmPath(string $dossier): string
    {
        return self::generatedDir() . '/frais_confirm_' . strtoupper($dossier) . '.json';
    }

    public static function setFraisConfirmFlag(string $dossier, bool $enabled, array $extra = []): bool
    {
        $dir = self::generatedDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $path = self::fraisConfirmPath($dossier);
        if (!$enabled) {
            if (is_file($path)) {
                @unlink($path);
            }
            return true;
        }
        $payload = array_merge([
            'dossier' => strtoupper($dossier),
            'frais_dossier_confirme' => true,
            'updated_at' => date('c'),
        ], $extra);
        return (bool) @file_put_contents(
            $path,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public static function isFraisConfirm(string $dossier, ?array $meta = null): bool
    {
        if ($meta === null) {
            $meta = self::loadMeta($dossier);
        }
        if (!empty($meta['frais_dossier_confirme']) || !empty($meta['mails']['frais_admin_verified'])) {
            return true;
        }
        $path = self::fraisConfirmPath($dossier);
        if (!is_file($path)) {
            return false;
        }
        $data = json_decode((string) @file_get_contents($path), true);
        return is_array($data) && !empty($data['frais_dossier_confirme']);
    }

    /**
     * Démarre le chronomètre 72h30 si absent.
     * Si le candidat a déjà un chrono local (clientEndsAt), on le reprend
     * pour rester aligné avec le tableau de bord étudiant.
     */
    public static function ensureChrono(array &$meta, ?string $clientEndsAt = null): void
    {
        if (!isset($meta['mails']) || !is_array($meta['mails'])) {
            $meta['mails'] = [];
        }
        $mails = &$meta['mails'];

        /* Chrono 720h30 programmé après paiement : démarre à la connexion (sauf attente PIN) */
        if (!empty($mails['chrono_pending_start']) && ($mails['chrono_mode'] ?? '') === 'post_pay') {
            if (!empty($mails['payment_verified_needs_pin'])) {
                return;
            }
            self::restartChronoPostPay($meta);
            return;
        }

        if (!empty($mails['chrono_started_at']) && !empty($mails['chrono_ends_at'])) {
            return;
        }
        /* Reprise d’un chrono déjà démarré côté navigateur */
        if ($clientEndsAt !== null && $clientEndsAt !== '') {
            try {
                $endTs = (new DateTime($clientEndsAt))->getTimestamp();
                $now = time();
                if ($endTs > $now && $endTs <= ($now + self::CHRONO_SECONDS + 120)) {
                    $startTs = $endTs - self::CHRONO_SECONDS;
                    $mails['chrono_started_at'] = date('c', $startTs);
                    $mails['chrono_ends_at'] = date('c', $endTs);
                    return;
                }
                /* Chrono local déjà écoulé : figer la fin passée */
                if ($endTs <= $now && $endTs >= ($now - self::CHRONO_SECONDS)) {
                    $mails['chrono_started_at'] = date('c', $endTs - self::CHRONO_SECONDS);
                    $mails['chrono_ends_at'] = date('c', $endTs);
                    return;
                }
            } catch (Throwable $e) {
                // ignorer et démarrer maintenant
            }
        }
        if (!empty($mails['chrono_ends_at']) && empty($mails['chrono_started_at'])) {
            try {
                $endTs = (new DateTime((string) $mails['chrono_ends_at']))->getTimestamp();
                $mails['chrono_started_at'] = date('c', $endTs - self::CHRONO_SECONDS);
                return;
            } catch (Throwable $e) {
                // fallback ci-dessous
            }
        }
        $start = time();
        $mails['chrono_started_at'] = date('c', $start);
        $mails['chrono_ends_at'] = date('c', $start + self::CHRONO_SECONDS);
    }

    /** Statut chrono pour admin / API (source unique). */
    public static function chronoStatus(array $meta): array
    {
        $mails = (isset($meta['mails']) && is_array($meta['mails'])) ? $meta['mails'] : [];

        /* Programmée (720h30) : pas encore démarrée */
        if (!empty($mails['chrono_pending_start']) && ($mails['chrono_mode'] ?? '') === 'post_pay') {
            return [
                'chrono_ends_at' => null,
                'chrono_started' => false,
                'chrono_remaining' => self::CHRONO_POST_PAY_SECONDS,
                'chrono_started_at' => null,
                'first_login_at' => !empty($mails['first_login_at'])
                    ? (string) $mails['first_login_at']
                    : null,
                'chrono_pending' => true,
                'chrono_mode' => 'post_pay',
            ];
        }

        $ends = '';
        if (!empty($mails['chrono_ends_at'])) {
            $ends = (string) $mails['chrono_ends_at'];
        } elseif (!empty($meta['chrono_ends_at'])) {
            $ends = (string) $meta['chrono_ends_at'];
        }
        $started = $ends !== ''
            || !empty($mails['chrono_started_at'])
            || !empty($mails['first_login_at']);
        $remaining = null;
        if ($ends !== '') {
            try {
                $ts = (new DateTime($ends))->getTimestamp();
                $remaining = max(0, $ts - time());
            } catch (Throwable $e) {
                $remaining = 0;
            }
        }
        return [
            'chrono_ends_at' => $ends !== '' ? $ends : null,
            'chrono_started' => $started && $ends !== '',
            'chrono_remaining' => $remaining,
            'chrono_started_at' => !empty($mails['chrono_started_at'])
                ? (string) $mails['chrono_started_at']
                : null,
            'first_login_at' => !empty($mails['first_login_at'])
                ? (string) $mails['first_login_at']
                : null,
            'chrono_pending' => false,
            'chrono_mode' => !empty($mails['chrono_mode']) ? (string) $mails['chrono_mode'] : null,
        ];
    }

    public static function chronoRemainingSeconds(array $meta): int
    {
        $status = self::chronoStatus($meta);
        if ($status['chrono_remaining'] !== null) {
            return (int) $status['chrono_remaining'];
        }
        return self::CHRONO_SECONDS;
    }

    /**
     * Programme le chronomètre 720h30 après confirmation paiement.
     * Remplace tout chrono 72h30 en cours. Le décompte démarre
     * uniquement à la prochaine connexion (ensureChrono) / déblocage PIN.
     */
    public static function scheduleChronoPostPay(array &$meta): void
    {
        if (!isset($meta['mails']) || !is_array($meta['mails'])) {
            $meta['mails'] = [];
        }
        $mails = &$meta['mails'];
        unset($mails['chrono_started_at'], $mails['chrono_ends_at']);
        $mails['chrono_mode'] = 'post_pay';
        $mails['chrono_pending_start'] = true;
        $mails['chrono_pending_seconds'] = self::CHRONO_POST_PAY_SECONDS;
        $mails['chrono_scheduled_at'] = date('c');
    }

    /**
     * Relance le chronomètre après déblocage PIN / connexion (paiement frais confirmé).
     * Affichage cible côté profil : 720 : 30 : 00
     */
    public static function restartChronoPostPay(array &$meta): void
    {
        if (!isset($meta['mails']) || !is_array($meta['mails'])) {
            $meta['mails'] = [];
        }
        $mails = &$meta['mails'];
        $start = time();
        $mails['chrono_started_at'] = date('c', $start);
        $mails['chrono_ends_at'] = date('c', $start + self::CHRONO_POST_PAY_SECONDS);
        $mails['chrono_mode'] = 'post_pay';
        $mails['account_locked'] = false;
        $mails['timer_lock_disabled'] = true;
        $mails['post_pay_chrono_at'] = date('c', $start);
        unset($mails['chrono_pending_start']);
    }

    /** Date/heure de paiement formatée pour les e-mails (fallback : maintenant). */
    public static function paymentDateLabel(array $meta): string
    {
        $raw = '';
        if (!empty($meta['paiement']['submitted_at'])) {
            $raw = (string) $meta['paiement']['submitted_at'];
        } elseif (!empty($meta['mails']['payment_verified_at'])) {
            $raw = (string) $meta['mails']['payment_verified_at'];
        }
        $ts = $raw !== '' ? strtotime($raw) : false;
        if ($ts === false) {
            $ts = time();
        }
        return date('d/m/Y \à H:i', $ts);
    }

    public static function formatTempsRestant(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;
        return sprintf('%02d : %02d : %02d', $h, $m, $s);
    }

    public static function hasDownloaded(array $meta): bool
    {
        return !empty($meta['mails']['download_count']) || !empty($meta['mails']['first_download_at']);
    }

    public static function profileVars(array $data): array
    {
        $approuve = !empty($data['approuve']);
        $esc = static function ($v): string {
            return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        };
        return [
            'numero_dossier'       => $esc($data['dossier'] ?? $data['numero_dossier'] ?? ''),
            'nom_complet'          => $esc($data['nom_complet'] ?? ''),
            'programme'            => $esc(($data['programme'] ?? '') !== '' ? $data['programme'] : '—'),
            'filiere'              => $esc(($data['filiere'] ?? '') !== '' ? $data['filiere'] : '—'),
            'email_candidat'       => $esc($data['email'] ?? $data['email_candidat'] ?? ''),
            'telephone_candidat'   => $esc((($data['telephone'] ?? $data['telephone_candidat'] ?? '') !== '') ? ($data['telephone'] ?? $data['telephone_candidat']) : '—'),
            'pourcentage_analyse'  => $esc($data['diagnostic'] ?? $data['pourcentage_analyse'] ?? $data['pourcentage'] ?? '—'),
            'decision_statut'      => $approuve ? 'Approuvé(e)' : 'Refusé(e)',
            'login_url'            => self::LOGIN_URL,
            'rdv_url'              => self::RDV_URL,
            'whatsapp_url'         => self::WHATSAPP_LOCK_URL,
            'agency_email'         => self::agencyInbox(),
            'help_email'           => self::HELP_EMAIL,
            'temps_restant'        => $esc($data['temps_restant'] ?? '—'),
        ];
    }

    public static function mailtoReclamation(array $vars): string
    {
        $subject = rawurlencode('Réclamation d\'accessibilité de mon compte');
        $body = rawurlencode(
            'Bonjour Paisible Fly - Agency, je viens vous signaler que mon compte a été activé sans mon consentement. '
            . 'Prière de vérifier ce problème et d\'assurer la sécurité de mon compte. '
            . 'Nom complet : ' . ($vars['nom_complet'] ?? '') . ' | Numéro de dossier : ' . ($vars['numero_dossier'] ?? '') . '.'
        );
        return 'mailto:' . self::HELP_EMAIL . '?subject=' . $subject . '&body=' . $body;
    }

    /** PIN attendu = 3 derniers chiffres du n° dossier (jamais exposé côté UI). */
    public static function expectedPin(string $dossier): string
    {
        $digits = preg_replace('/\D+/', '', strtoupper($dossier));
        if ($digits === null || strlen($digits) < 3) {
            return '';
        }
        return substr($digits, -3);
    }

    public static function normalizeName(string $name): string
    {
        $name = trim($name);
        if (function_exists('mb_strtolower')) {
            $name = mb_strtolower($name, 'UTF-8');
        } else {
            $name = strtolower($name);
        }
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        if (class_exists('Normalizer')) {
            $normalized = \Normalizer::normalize($name, \Normalizer::FORM_D);
            if (is_string($normalized)) {
                $name = $normalized;
            }
        }
        $name = preg_replace('/[\x{0300}-\x{036f}]/u', '', $name) ?? $name;
        return $name;
    }

    public static function namesMatch(string $a, string $b): bool
    {
        return self::normalizeName($a) !== '' && self::normalizeName($a) === self::normalizeName($b);
    }

    public static function unlockCooldownSeconds(): int
    {
        return 30 * 60;
    }

    /**
     * Normalise le cooldown PIN (plus de blocage définitif).
     * Migre les anciens unlock_permanently_blocked vers 30 minutes.
     * @return bool true si meta a changé
     */
    public static function applyUnlockCooldownRules(array &$meta): bool
    {
        if (!isset($meta['mails']) || !is_array($meta['mails'])) {
            $meta['mails'] = [];
        }
        $mails = &$meta['mails'];
        $modified = false;
        $cooldownSec = self::unlockCooldownSeconds();

        if (!empty($mails['unlock_permanently_blocked'])) {
            $base = strtotime((string) ($mails['last_unlock_fail_at'] ?? '')) ?: time();
            $until = $base + $cooldownSec;
            if ($until <= time()) {
                $mails['unlock_attempts'] = 0;
                unset($mails['unlock_cooldown_until']);
            } else {
                $mails['unlock_cooldown_until'] = date('c', $until);
            }
            $mails['unlock_permanently_blocked'] = false;
            $modified = true;
        }

        if ((int) ($mails['unlock_attempts'] ?? 0) >= 3 && empty($mails['unlock_cooldown_until'])) {
            $base = strtotime((string) ($mails['last_unlock_fail_at'] ?? '')) ?: time();
            $until = $base + $cooldownSec;
            if ($until <= time()) {
                $mails['unlock_attempts'] = 0;
            } else {
                $mails['unlock_cooldown_until'] = date('c', $until);
            }
            $mails['unlock_permanently_blocked'] = false;
            $modified = true;
        }

        if (!empty($mails['unlock_cooldown_until'])) {
            $ts = strtotime((string) $mails['unlock_cooldown_until']);
            if ($ts !== false && $ts <= time()) {
                $mails['unlock_attempts'] = 0;
                unset($mails['unlock_cooldown_until']);
                $mails['unlock_permanently_blocked'] = false;
                $modified = true;
            }
        }

        return $modified;
    }

    public static function lockStatus(array $meta): array
    {
        $mails = $meta['mails'] ?? [];
        $disabled = !empty($mails['timer_lock_disabled']);
        $adminDisabled = !empty($mails['admin_account_disabled']);
        $attempts = (int) ($mails['unlock_attempts'] ?? 0);
        $cooldownUntil = $mails['unlock_cooldown_until'] ?? null;
        $cooldownActive = false;
        $cooldownRemaining = 0;
        if (!empty($cooldownUntil)) {
            $ts = strtotime((string) $cooldownUntil);
            if ($ts !== false && $ts > time()) {
                $cooldownActive = true;
                $cooldownRemaining = $ts - time();
            }
        }
        /* Compat anciens clients : permanently_blocked = cooldown actif */
        $blocked = $cooldownActive;
        $locked = $adminDisabled || (!$disabled && (
            !empty($mails['account_locked'])
            || self::chronoRemainingSeconds($meta) <= 0
            || $cooldownActive
        ));
        return [
            'timer_lock_disabled' => $disabled && !$adminDisabled,
            'account_locked' => $locked,
            'admin_account_disabled' => $adminDisabled,
            'unlock_attempts' => $attempts,
            'unlock_permanently_blocked' => $blocked,
            'unlock_cooldown_active' => $cooldownActive,
            'unlock_cooldown_until' => $cooldownActive ? $cooldownUntil : null,
            'unlock_cooldown_remaining' => $cooldownRemaining,
            'attempts_left' => $cooldownActive ? 0 : max(0, 3 - $attempts),
        ];
    }
}
