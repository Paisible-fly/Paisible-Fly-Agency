<?php
/**
 * Exécution de la séquence 5 mails bourse (partagé cron-rappels + cron-mails).
 */

class PfBourseCronRunner
{
    /** @var array|null profil SMTP qui a marché dans ce run */
    private static $workingSmtp = null;

    /**
     * @param bool $force
     * @param string[]|null $onlyDossiers Liste B-XXX-XXX (null = tous)
     * @return array{ok:bool,lines:string[],sent:array,attente:int,termines:int,errors:int,scanned:int}
     */
    public static function run($force = false, $onlyDossiers = null)
    {
        @set_time_limit(300);
        self::$workingSmtp = null;
        $root = dirname(__DIR__);
        $filter = null;
        if (is_array($onlyDossiers) && $onlyDossiers) {
            $filter = [];
            foreach ($onlyDossiers as $d) {
                $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $d));
                if (preg_match('/^B-\d{3}-\d{3}$/', $safe)) {
                    $filter[$safe] = true;
                }
            }
            if (!$filter) {
                $filter = null;
            }
        }

        if (!class_exists('PHPMailer\PHPMailer\PHPMailer', false)) {
            $phpmailerDirs = [
                $root . '/phpmailer/',
                $root . '/phpmailer/src/',
                $root . '/vendor/phpmailer/phpmailer/src/',
            ];
            foreach ($phpmailerDirs as $dir) {
                if (is_file($dir . 'PHPMailer.php')) {
                    require_once $dir . 'Exception.php';
                    require_once $dir . 'PHPMailer.php';
                    require_once $dir . 'SMTP.php';
                    break;
                }
            }
        }

        require_once $root . '/includes/ReminderStore.php';
        if (is_file($root . '/includes/PfMail.php')) {
            require_once $root . '/includes/PfMail.php';
        }
        if (is_file($root . '/includes/PfBourseMails.php')) {
            require_once $root . '/includes/PfBourseMails.php';
        }

        $result = [
            'ok'       => true,
            'lines'    => [],
            'sent'     => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
            'agency_summary' => 0,
            'attente'  => 0,
            'termines' => 0,
            'errors'   => 0,
            'scanned'  => 0,
        ];

        if (!class_exists('PfBourseMails', false) || !function_exists('nextReminderStep')) {
            $result['ok'] = false;
            $result['lines'][] = 'ERREUR: PfBourseMails / nextReminderStep introuvable.';
            self::log(implode("\n", $result['lines']));
            return $result;
        }

        if (!class_exists('PHPMailer\PHPMailer\PHPMailer', false)) {
            $result['ok'] = false;
            $result['lines'][] = 'ERREUR: PHPMailer introuvable.';
            self::log(implode("\n", $result['lines']));
            return $result;
        }

        $generatedDir = $root . '/generated';

        if (!class_exists('MailerService', false) && is_file($root . '/includes/MailerService.php')) {
            require_once $root . '/includes/MailerService.php';
        }

        // Rattrapage : importer candidatures récentes absentes de rappels/
        if (function_exists('syncRappelsFromArchives') || true) {
            require_once $root . '/includes/ReminderStore.php';
            if (function_exists('syncRappelsFromArchives')) {
                $sync = syncRappelsFromArchives($root, $generatedDir);
                if (($sync['added'] ?? 0) > 0 || ($sync['updated'] ?? 0) > 0) {
                    $result['lines'][] = 'SYNC +' . (int) $sync['added'] . ' maj=' . (int) $sync['updated']
                        . ' (sources=' . (int) $sync['total_archives'] . ')';
                }
            }
        }

        $verifyUrl = 'https://paisiblefly.com/verification-etudiant.php';
        $tz = new DateTimeZone('Africa/Kinshasa');
        $now = new DateTime('now', $tz);
        $candidatures = loadCandidaturesForReminders($generatedDir);
        $result['scanned'] = count($candidatures);

        $result['lines'][] = 'RUN ' . $now->format('Y-m-d H:i:s') . ' force=' . ($force ? '1' : '0')
            . ' scanned=' . $result['scanned'];

        /* Réutiliser le profil SMTP validé par « Tester SMTP » */
        if (class_exists('PfMail', false) && method_exists('PfMail', 'smtpAttempts')) {
            $pref = method_exists('PfMail', 'loadPreferredSmtpLabel') ? PfMail::loadPreferredSmtpLabel() : '';
            foreach (PfMail::smtpAttempts() as $smtp) {
                if ($pref !== '' && (string) ($smtp['label'] ?? '') === $pref) {
                    self::$workingSmtp = $smtp;
                    $result['lines'][] = 'SMTP preferé=' . $pref;
                    break;
                }
            }
            if (!self::$workingSmtp && $pref === '') {
                /* Défaut après test réussi souvent en 587 */
                foreach (PfMail::smtpAttempts() as $smtp) {
                    if ((string) ($smtp['label'] ?? '') === 'tls-587') {
                        self::$workingSmtp = $smtp;
                        break;
                    }
                }
            }
            /* Force manuel : si aucun profil mémorisé, warm-up rapide */
            if ($force && !self::$workingSmtp && method_exists('PfMail', 'testSmtp')) {
                $warm = @PfMail::testSmtp('infos@paisiblefly.com');
                if (is_array($warm) && !empty($warm['ok'])) {
                    $result['lines'][] = 'SMTP warm-up OK via ' . (string) ($warm['label'] ?? '?');
                    $pref2 = method_exists('PfMail', 'loadPreferredSmtpLabel') ? PfMail::loadPreferredSmtpLabel() : '';
                    foreach (PfMail::smtpAttempts() as $smtp) {
                        if ($pref2 !== '' && (string) ($smtp['label'] ?? '') === $pref2) {
                            self::$workingSmtp = $smtp;
                            break;
                        }
                    }
                } elseif (is_array($warm) && empty($warm['ok'])) {
                    $result['lines'][] = 'SMTP warm-up ECHEC: ' . (string) ($warm['error'] ?? 'auth');
                }
            }
        }

        $agencyMailer = null;
        if (class_exists('MailerService', false)) {
            $agencyMailer = new MailerService([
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
                    'generated' => $generatedDir,
                ],
            ]);
        }

        foreach ($candidatures as $row) {
            $dossier = (string) ($row['dossier_number'] ?? '?');
            $dossierSafe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($dossier));
            if ($filter !== null && empty($filter[$dossierSafe])) {
                continue;
            }
            /* Compte radié : jamais de mail cron / rappel */
            if (function_exists('pfIsDossierDeleted') && pfIsDossierDeleted($dossierSafe)) {
                if (!empty($row['_file']) && is_file($row['_file'])) {
                    @unlink($row['_file']);
                }
                $result['lines'][] = "SKIP_DELETED {$dossierSafe}";
                continue;
            }
            if (is_file($root . '/includes/PfAccountDelete.php')) {
                require_once $root . '/includes/PfAccountDelete.php';
                if (class_exists('PfAccountDelete', false) && PfAccountDelete::isDeleted($dossierSafe)) {
                    if (!empty($row['_file']) && is_file($row['_file'])) {
                        @unlink($row['_file']);
                    }
                    $result['lines'][] = "SKIP_DELETED {$dossierSafe}";
                    continue;
                }
            }

            if (empty($row['sequence_bourse'])) {
                $row['sequence_bourse'] = true;
                for ($i = 1; $i <= 5; $i++) {
                    if (!array_key_exists('rappel_' . $i . '_sent', $row)) {
                        $row['rappel_' . $i . '_sent'] = false;
                    }
                    if (!array_key_exists('rappel_' . $i . '_at', $row)) {
                        $row['rappel_' . $i . '_at'] = null;
                    }
                }
                updateCandidatureReminder($row);
                $result['lines'][] = "MIGRE {$dossier}";
            }

            // Automatisation : résumé agence (seul mail agence de la séquence)
            if ($agencyMailer && empty($row['agency_summary_sent'])) {
                if (empty($row['agency_summary_due_at'])) {
                    // Anciens dossiers (avant cette feature) → ne pas spammer
                    $row['agency_summary_sent'] = true;
                    updateCandidatureReminder($row);
                } else {
                    $dueOk = $force;
                    if (!$dueOk) {
                        try {
                            $dueDt = new DateTime((string) $row['agency_summary_due_at']);
                            $dueDt->setTimezone($tz);
                            $dueOk = $dueDt <= $now;
                        } catch (Exception $e) {
                            $dueOk = true;
                        }
                    }
                    if ($dueOk) {
                        try {
                            $agencyMailer->sendAgencySummaryNotification($row, $dossier);
                            $row['agency_summary_sent'] = true;
                            $row['agency_summary_at'] = $now->format('c');
                            updateCandidatureReminder($row);
                            $result['agency_summary']++;
                            $result['lines'][] = "AGENCY_SUMMARY OK {$dossier}";
                        } catch (Throwable $e) {
                            $result['errors']++;
                            $result['lines'][] = "AGENCY_SUMMARY ECHEC {$dossier}: " . $e->getMessage();
                        }
                    }
                }
            }

            try {
                $submitted = new DateTime((string) $row['submitted_at']);
                $submitted->setTimezone($tz);
            } catch (Exception $e) {
                $result['attente']++;
                $result['lines'][] = "SKIP date {$dossier}";
                continue;
            }

            if ($submitted > $now) {
                $result['attente']++;
                continue;
            }

            $step = nextReminderStep($row, $now);

            /* Force : reprendre le step en échec SMTP, sinon 1er non envoyé (ignore le délai). */
            if ($force) {
                $pending = (int) ($row['rappel_pending_step'] ?? 0);
                if ($pending >= 1 && $pending <= 5 && empty($row['rappel_' . $pending . '_sent'])) {
                    $step = $pending;
                } elseif ($step < 1) {
                    for ($i = 1; $i <= 5; $i++) {
                        if (empty($row['rappel_' . $i . '_sent'])) {
                            $step = $i;
                            break;
                        }
                    }
                }
            }

            if ($step < 1) {
                $allDone = true;
                for ($i = 1; $i <= 5; $i++) {
                    if (empty($row['rappel_' . $i . '_sent'])) {
                        $allDone = false;
                        break;
                    }
                }
                if ($allDone) {
                    $result['termines']++;
                } else {
                    $result['attente']++;
                }
                continue;
            }

            $emailTo = trim((string) ($row['email'] ?? ''));
            if ($emailTo === '' || !filter_var($emailTo, FILTER_VALIDATE_EMAIL)) {
                $result['errors']++;
                $result['lines'][] = "SEQ #{$step} ECHEC {$dossier}: e-mail candidat invalide";
                if (is_file(__DIR__ . '/PfCronNotif.php')) {
                    require_once __DIR__ . '/PfCronNotif.php';
                    PfCronNotif::failed('bourse', $dossierSafe, 'E-mail candidat invalide');
                }
                continue;
            }

            $tpl = PfBourseMails::sequenceMail(
                $step,
                $row['nom_complet'] ?? '',
                $dossier,
                $verifyUrl
            );
            $send = self::sendMailDetailed(
                $emailTo,
                $row['nom_complet'] ?? '',
                $tpl['subject'],
                $tpl['html'],
                $tpl['alt']
            );
            if (!empty($send['ok'])) {
                $row['rappel_' . $step . '_sent'] = true;
                $row['rappel_' . $step . '_at'] = $now->format('c');
                $row['rappel_pending_step'] = null;
                $row['rappel_last_error'] = null;
                $row['rappel_fail_count'] = 0;
                $row['rappel_last_fail_at'] = null;
                updateCandidatureReminder($row);
                $result['sent'][$step]++;
                $via = !empty($send['label']) ? (' via ' . $send['label']) : '';
                $result['lines'][] = "SEQ #{$step} OK {$dossier} {$emailTo}{$via}";
                if (is_file(__DIR__ . '/PfCronNotif.php')) {
                    require_once __DIR__ . '/PfCronNotif.php';
                    PfCronNotif::sent('bourse', $dossierSafe, 'Rappel bourse #' . $step . '/5 envoyé — ' . $dossierSafe . '.');
                }
                /* Petite pause anti rate-limit Hostinger */
                usleep(250000);
            } else {
                $row['rappel_fail_count'] = (int) ($row['rappel_fail_count'] ?? 0) + 1;
                $row['rappel_last_fail_at'] = $now->format('c');
                $row['rappel_last_error'] = (string) ($send['error'] ?? 'SMTP fail');
                $row['rappel_pending_step'] = $step;
                updateCandidatureReminder($row);
                $result['errors']++;
                $result['lines'][] = "SEQ #{$step} ECHEC {$dossier}: " . $row['rappel_last_error'];
                if (is_file(__DIR__ . '/PfCronNotif.php')) {
                    require_once __DIR__ . '/PfCronNotif.php';
                    PfCronNotif::failed('bourse', $dossierSafe, (string) $row['rappel_last_error']);
                }
                /* Si auth casse en masse, arrêter pour ne pas aggraver le blocage Hostinger */
                $errLow = strtolower($row['rappel_last_error']);
                if (strpos($errLow, 'authenticat') !== false && $result['errors'] >= 3 && $result['sent'][1] + $result['sent'][2] + $result['sent'][3] + $result['sent'][4] + $result['sent'][5] === 0) {
                    $result['lines'][] = 'STOP: authentification SMTP en échec — relancez « Tester SMTP » puis réessayez.';
                    break;
                }
            }
        }

        // File legacy pending_agency_summary/ (anciennes soumissions)
        try {
            if (class_exists('MailerService', false)) {
                $pendingSum = MailerService::processPendingAgencySummaries();
                if (($pendingSum['sent'] ?? 0) > 0 || ($pendingSum['pending'] ?? 0) > 0 || ($pendingSum['errors'] ?? 0) > 0) {
                    $result['agency_summary'] += (int) ($pendingSum['sent'] ?? 0);
                    $result['lines'][] = 'SUMMARY_QUEUE sent=' . (int) ($pendingSum['sent'] ?? 0)
                        . ' pending=' . (int) ($pendingSum['pending'] ?? 0)
                        . ' errors=' . (int) ($pendingSum['errors'] ?? 0);
                }
            }
        } catch (Throwable $e) {
            $result['lines'][] = 'SUMMARY_QUEUE ERREUR: ' . $e->getMessage();
        }

        $summary = 'AGENCY_SUMMARY=' . $result['agency_summary']
            . ' SEQ #1=' . $result['sent'][1]
            . ' #2=' . $result['sent'][2]
            . ' #3=' . $result['sent'][3]
            . ' #4=' . $result['sent'][4]
            . ' #5=' . $result['sent'][5]
            . ' attente=' . $result['attente']
            . ' termines=' . $result['termines']
            . ' errors=' . $result['errors'];
        $result['lines'][] = $summary;
        self::log(implode("\n", $result['lines']));

        return $result;
    }

    private static function sendMail($email, $nom, $subject, $html, $alt)
    {
        $r = self::sendMailDetailed($email, $nom, $subject, $html, $alt);
        return !empty($r['ok']);
    }

    /**
     * @return array{ok:bool,error:?string,label:?string}
     */
    private static function sendMailDetailed($email, $nom, $subject, $html, $alt)
    {
        try {
            if (is_file(__DIR__ . '/PfMail.php')) {
                require_once __DIR__ . '/PfMail.php';
            }
            if (!class_exists('PfMail', false) || !method_exists('PfMail', 'createMailer')) {
                return ['ok' => false, 'error' => 'PfMail introuvable', 'label' => null];
            }

            $attempts = [];
            if (is_array(self::$workingSmtp)) {
                $attempts[] = self::$workingSmtp;
            }
            if (method_exists('PfMail', 'smtpAttempts')) {
                foreach (PfMail::smtpAttempts() as $smtp) {
                    $attempts[] = $smtp;
                }
            } else {
                $attempts[] = PfMail::smtpConfig();
            }

            /* Dédupliquer */
            $seen = [];
            $unique = [];
            foreach ($attempts as $smtp) {
                if (!is_array($smtp)) {
                    continue;
                }
                $k = strtolower(($smtp['host'] ?? '') . ':' . ($smtp['port'] ?? '') . ':' . ($smtp['label'] ?? ''));
                if (isset($seen[$k])) {
                    continue;
                }
                $seen[$k] = true;
                $unique[] = $smtp;
            }

            $lastErr = null;
            foreach ($unique as $smtp) {
                $label = (string) ($smtp['label'] ?? ($smtp['host'] . ':' . $smtp['port']));
                try {
                    $mail = PfMail::createMailer($smtp);
                    $mail->clearAddresses();
                    $mail->addAddress($email, $nom);
                    $mail->isHTML(true);
                    $mail->Subject = $subject;
                    $mail->Body    = $html;
                    $mail->AltBody = $alt;
                    $mail->send();
                    self::$workingSmtp = $smtp;
                    if (method_exists('PfMail', 'savePreferredSmtpLabel')) {
                        PfMail::savePreferredSmtpLabel($label);
                    }
                    return ['ok' => true, 'error' => null, 'label' => $label];
                } catch (Throwable $e) {
                    $lastErr = $e->getMessage();
                    /* Profil mémorisé devenu mauvais → oublier */
                    if (is_array(self::$workingSmtp)
                        && (string) (self::$workingSmtp['label'] ?? '') === $label) {
                        self::$workingSmtp = null;
                    }
                }
            }
            $msg = $lastErr ?: 'SMTP fail';
            self::log('SMTP FAIL: ' . $msg);
            return ['ok' => false, 'error' => $msg, 'label' => null];
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            self::log('SMTP FAIL: ' . $msg);
            return ['ok' => false, 'error' => $msg, 'label' => null];
        }
    }

    private static function log($text)
    {
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            $dir . '/cron-rappels.log',
            '[' . date('Y-m-d H:i:s') . "]\n" . $text . "\n\n",
            FILE_APPEND | LOCK_EX
        );
    }
}
