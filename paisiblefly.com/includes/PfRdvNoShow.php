<?php
/**
 * RDV non respecté : jour du rendez-vous passé sans validation admin.
 */
class PfRdvNoShow
{
    /**
     * Marque les RDV du jour précédent (non validés, non annulés)
     * et envoie l’e-mail client une seule fois.
     *
     * @return array{marked:int,mailed:int,errors:int,details:string[]}
     */
    public static function process(string $dir): array
    {
        $out = array(
            'marked' => 0,
            'mailed' => 0,
            'errors' => 0,
            'details' => array(),
        );
        $dir = rtrim($dir, '/\\');
        if ($dir === '' || !is_dir($dir)) {
            return $out;
        }

        $tz = new DateTimeZone('Africa/Kinshasa');
        $today = (new DateTime('now', $tz))->format('Y-m-d');

        if (!class_exists('PfRdvMails', false) && is_file(__DIR__ . '/PfRdvMails.php')) {
            require_once __DIR__ . '/PfRdvMails.php';
        }
        if (!class_exists('PfMail', false) && is_file(__DIR__ . '/PfMail.php')) {
            require_once __DIR__ . '/PfMail.php';
        }

        foreach (glob($dir . '/*.json') ?: array() as $file) {
            $base = basename((string) $file);
            if ($base === '' || $base[0] === '_') {
                continue;
            }
            $raw = @file_get_contents($file);
            if ($raw === false || $raw === '') {
                continue;
            }
            $appt = json_decode($raw, true);
            if (!is_array($appt)) {
                continue;
            }

            $status = strtolower(trim((string) ($appt['status'] ?? 'pending')));
            if ($status === 'cancelled') {
                continue;
            }
            if (in_array($status, array('validated', 'valide', 'confirmed', 'done', 'completed'), true)) {
                continue;
            }

            $dateRdv = trim((string) ($appt['date_rdv'] ?? ''));
            if ($dateRdv === '' || $dateRdv >= $today) {
                continue;
            }

            $alreadyMarked = in_array($status, array('no_show', 'missed', 'non_respecte'), true)
                || !empty($appt['no_show_at']);
            $mailAlready = !empty($appt['no_show_mail_sent']);

            if (!$alreadyMarked) {
                $appt['status'] = 'no_show';
                $appt['no_show_at'] = (new DateTime('now', $tz))->format('Y-m-d H:i:s');
                $appt['previous_status'] = $status !== '' ? $status : 'pending';
                $out['marked']++;
            } elseif ($status !== 'no_show' && $status !== 'missed' && $status !== 'non_respecte') {
                $appt['status'] = 'no_show';
                if (empty($appt['no_show_at'])) {
                    $appt['no_show_at'] = (new DateTime('now', $tz))->format('Y-m-d H:i:s');
                }
            }

            $saved = (bool) @file_put_contents(
                $file,
                json_encode($appt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
            if (!$saved) {
                $out['errors']++;
                $out['details'][] = ($appt['code'] ?? $base) . ' : écriture impossible';
                continue;
            }

            if ($mailAlready) {
                continue;
            }

            $email = strtolower(trim((string) ($appt['email'] ?? '')));
            $nom = trim((string) ($appt['nom'] ?? 'Client'));
            $code = (string) ($appt['code'] ?? $base);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $appt['no_show_mail_sent'] = false;
                $appt['no_show_mail_error'] = 'E-mail client manquant ou invalide.';
                @file_put_contents($file, json_encode($appt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $out['errors']++;
                $out['details'][] = $code . ' : e-mail invalide';
                continue;
            }

            try {
                if (!class_exists('PfRdvMails', false) || !method_exists('PfRdvMails', 'noShowClient')) {
                    throw new RuntimeException('Modèle e-mail indisponible.');
                }
                $tpl = PfRdvMails::noShowClient($appt);
                if (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml')) {
                    PfMail::sendHtml(
                        $email,
                        $nom !== '' ? $nom : 'Client',
                        (string) ($tpl['subject'] ?? ''),
                        (string) ($tpl['html'] ?? ''),
                        array()
                    );
                } elseif (function_exists('pfSendRdvMail')) {
                    pfSendRdvMail($email, $nom, $tpl);
                } else {
                    throw new RuntimeException('Envoi mail indisponible.');
                }
                $appt['no_show_mail_sent'] = true;
                $appt['no_show_mail_sent_at'] = (new DateTime('now', $tz))->format('Y-m-d H:i:s');
                unset($appt['no_show_mail_error']);
                @file_put_contents($file, json_encode($appt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $out['mailed']++;
                $out['details'][] = $code . ' : mail envoyé à ' . $email;
            } catch (Throwable $e) {
                $appt['no_show_mail_sent'] = false;
                $appt['no_show_mail_error'] = $e->getMessage();
                @file_put_contents($file, json_encode($appt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $out['errors']++;
                $out['details'][] = $code . ' : ' . $e->getMessage();
            }
        }

        return $out;
    }
}
