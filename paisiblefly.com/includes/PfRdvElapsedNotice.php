<?php
/**
 * Heure du rendez-vous dépassée, client non présenté : WhatsApp + e-mail, une seule fois.
 */
class PfRdvElapsedNotice
{
    public static function run(bool $waitLock = true): array
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $lockPath = $dir . '/rdv-elapsed.lock';
        $fh = @fopen($lockPath, 'c');
        if ($fh === false) {
            return array('ok' => false, 'sent' => 0, 'error' => 'lock');
        }
        $flag = $waitLock ? LOCK_EX : (LOCK_EX | LOCK_NB);
        if (!flock($fh, $flag)) {
            fclose($fh);
            return array('ok' => true, 'sent' => 0, 'skipped' => 'locked');
        }
        $tz = new DateTimeZone('Africa/Kinshasa');
        $now = new DateTime('now', $tz);
        $sent = 0;
        $failed = 0;
        $seen = array();
        foreach (self::dirs($root) as $folder) {
            $scan = @scandir($folder);
            if (!is_array($scan)) {
                continue;
            }
            foreach ($scan as $base) {
                if (!preg_match('/\.json$/i', (string) $base) || strcasecmp((string) $base, '_codes_index.json') === 0) {
                    continue;
                }
                $file = $folder . '/' . $base;
                $one = self::sendFile($file, $now, $seen);
                if ($one === 'sent' || $one === 'partial') {
                    $sent++;
                    usleep(400000 + (abs((int) crc32($file)) % 500) * 1000);
                } elseif ($one === 'fail') {
                    $failed++;
                }
            }
        }
        flock($fh, LOCK_UN);
        fclose($fh);
        return array('ok' => true, 'sent' => $sent, 'failed' => $failed, 'day' => $now->format('Y-m-d'));
    }

    /** @param array<string,bool> $seen */
    private static function sendFile(string $file, DateTime $now, array &$seen): string
    {
        $raw = json_decode((string) @file_get_contents($file), true);
        if (!is_array($raw)) {
            return 'skip';
        }
        $data = $raw;
        if (isset($raw['appointment']) && is_array($raw['appointment'])) {
            $data = array_merge($raw, $raw['appointment']);
        }
        $code = strtoupper(trim((string) ($data['code'] ?? $data['rdv_code'] ?? '')));
        if ($code === '' && preg_match('/^(RDV-\d{3}-\d{3})/i', basename($file), $m)) {
            $code = strtoupper($m[1]);
        }
        if (!preg_match('/^RDV-\d{3}-\d{3}$/', $code) || isset($seen[$code])) {
            return 'skip';
        }
        $seen[$code] = true;
        if (trim((string) ($data['rappel_rdv_ecoule_at'] ?? $raw['rappel_rdv_ecoule_at'] ?? '')) !== '') {
            return 'skip';
        }
        if (self::closed($data)) {
            return 'skip';
        }
        $when = self::moment($data, $now->getTimezone());
        if (!$when instanceof DateTime || $when->format('Y-m-d') !== $now->format('Y-m-d') || $when >= $now) {
            return 'skip';
        }
        $nom = trim((string) ($data['nom'] ?? $data['nom_complet'] ?? ''));
        if ($nom === '') {
            $nom = 'client';
        }
        $objet = trim((string) ($data['objet'] ?? $data['but'] ?? ''));
        if ($objet === '') {
            $objet = 'votre dossier';
        }
        $heure = trim((string) ($data['heure_rdv'] ?? ''));
        $phone = trim((string) ($data['telephone'] ?? $data['tel'] ?? $data['phone'] ?? $data['whatsapp'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $emailOk = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL);
        if ($phone === '' && !$emailOk) {
            self::log($code, 'aucun', 'aucun', 'aucun canal');
            self::mark($file, $raw, 'absent', 'absent');
            return 'skip';
        }
        $variant = abs((int) crc32($code . '|' . $nom));
        $body = self::message($nom, $heure, $variant);
        $report = 'https://paisiblefly.com/reporter-rendez-vous?code=' . rawurlencode($code);
        $cancel = 'https://paisiblefly.com/annulation-rendez-vous?code=' . rawurlencode($code);
        $waState = 'absent';
        $mailState = 'absent';
        if ($phone !== '') {
            $waState = self::whatsapp($phone, $body, $report, $cancel, $code, $nom) ? 'ok' : 'echec';
        }
        if ($emailOk) {
            $mailState = self::mail($email, $nom, $code, $objet, $when, $body, $report, $cancel, $variant) ? 'ok' : 'echec';
        }
        self::log($code, $waState, $mailState, $when->format('Y-m-d H:i'));
        if ($waState !== 'ok' && $mailState !== 'ok') {
            return 'fail';
        }
        self::mark($file, $raw, $waState, $mailState);
        return ($waState === 'echec' || $mailState === 'echec') ? 'partial' : 'sent';
    }

    /** @param array<string,mixed> $data */
    private static function closed(array $data): bool
    {
        $status = strtolower(trim((string) ($data['status'] ?? '')));
        if (trim((string) ($data['cancelled_at'] ?? '')) !== '' || strpos($status, 'annul') !== false || $status === 'canceled') {
            return true;
        }
        if (trim((string) ($data['rescheduled_at'] ?? '')) !== '' || in_array($status, array('rescheduled', 'reporte', 'reporté'), true)) {
            return true;
        }
        return in_array($status, array('validated', 'valide', 'confirmed', 'done', 'completed', 'honore', 'honoré'), true);
    }

    /** @param array<string,mixed> $data */
    private static function moment(array $data, DateTimeZone $tz): ?DateTime
    {
        $date = trim((string) ($data['date_rdv'] ?? ''));
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $date, $m)) {
            $date = $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }
        $heure = trim((string) ($data['heure_rdv'] ?? ''));
        if (!preg_match('/^(\d{1,2}):(\d{2})/', $heure, $hm)) {
            return null;
        }
        $stamp = $date . ' ' . sprintf('%02d:%02d', (int) $hm[1], (int) $hm[2]);
        $when = DateTime::createFromFormat('Y-m-d H:i', $stamp, $tz);
        return $when instanceof DateTime ? $when : null;
    }

    private static function whatsapp(string $phone, string $body, string $report, string $cancel, string $code, string $nom): bool
    {
        $meta = __DIR__ . '/PfWhatsAppMeta.php';
        if (!is_file($meta)) {
            return false;
        }
        require_once $meta;
        if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendRdvDayCard')) {
            return false;
        }
        $sent = PfWhatsAppMeta::sendRdvDayCard($phone, $body, $report, $cancel, $code, $nom);
        return !empty($sent['ok']);
    }

    private static function mail(
        string $email,
        string $nom,
        string $code,
        string $objet,
        DateTime $when,
        string $text,
        string $report,
        string $cancel,
        int $variant
    ): bool {
        $mail = __DIR__ . '/PfMail.php';
        $rdv = __DIR__ . '/PfRdvMails.php';
        if (!is_file($mail) || !is_file($rdv)) {
            return false;
        }
        require_once $mail;
        require_once $rdv;
        if (!class_exists('PfMail', false) || !method_exists('PfMail', 'sendHtml')) {
            return false;
        }
        $subjects = array(
            'R A P P E L - RDV ' . $code . ' — l’heure est passée',
            'Votre rendez-vous ' . $code . ' : l’heure prévue est écoulée',
            $code . ' — vous pouvez encore passer aujourd’hui',
            'Rappel ' . $code . ' : le créneau est dépassé',
            'Heure écoulée pour le rendez-vous ' . $code,
            $nom . ', le rendez-vous ' . $code . ' peut encore avoir lieu aujourd’hui',
        );
        $subject = $subjects[abs($variant) % count($subjects)];
        $paragraphs = array_filter(preg_split("/\n+/", $text) ?: array());
        $inner = '';
        foreach ($paragraphs as $p) {
            $inner .= '<p style="margin:0 0 14px;font-size:16px;line-height:1.6;color:#0f172a;">'
                . htmlspecialchars($p, ENT_QUOTES, 'UTF-8') . '</p>';
        }
        if (class_exists('PfRdvMails', false)) {
            $inner .= PfRdvMails::detailsCardPublic(array(
                'code' => $code,
                'nom' => $nom,
                'objet' => $objet,
                'date_rdv' => $when->format('Y-m-d'),
                'heure_rdv' => $when->format('H:i'),
            ));
        }
        $inner .= '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:18px 0 8px;">'
            . '<tr><td align="center" style="padding:6px;">'
            . '<a href="' . htmlspecialchars($report, ENT_QUOTES, 'UTF-8') . '" '
            . 'style="display:inline-block;min-width:220px;padding:14px 22px;font-size:15px;font-weight:800;color:#ffffff;text-decoration:none;border-radius:12px;background:#f59e0b;">Reporter rendez-vous</a>'
            . '</td></tr><tr><td align="center" style="padding:6px;">'
            . '<a href="' . htmlspecialchars($cancel, ENT_QUOTES, 'UTF-8') . '" '
            . 'style="display:inline-block;min-width:220px;padding:14px 22px;font-size:15px;font-weight:800;color:#ffffff;text-decoration:none;border-radius:12px;background:#e11d48;">Annuler rendez-vous</a>'
            . '</td></tr></table>';
        $html = class_exists('PfRdvMails', false)
            ? PfRdvMails::wrapPublic('R A P P E L - RDV', $inner, 'navy')
            : '<html><body>' . $inner . '</body></html>';
        try {
            PfMail::sendHtml($email, $nom, $subject, $html);
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function message(string $nom, string $heure, int $variant): string
    {
        $nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? $nom);
        if ($nom === '') {
            $nom = 'client';
        }
        $heure = trim($heure) !== '' ? trim($heure) : 'l’heure prévue';
        $lines = array(
            'Cher Monsieur, chère Madame ' . $nom . ', nous vous informons que l’heure de votre rendez-vous (' . $heure . ') est écoulée. Vous pouvez toutefois toujours passer aujourd’hui. Si vous pensez ne pas pouvoir vous présenter, nous vous prions de reporter ou d’annuler ce rendez-vous. Merci et à tout à l’heure.',
            'Bonjour ' . $nom . ', le créneau de ' . $heure . ' est maintenant dépassé. Vous pouvez encore venir aujourd’hui. Si votre venue n’est plus possible, reportez le rendez-vous ou annulez-le avec les boutons. Merci, à tout à l’heure.',
            'Madame, Monsieur ' . $nom . ', l’heure prévue (' . $heure . ') est passée et nous n’avons pas encore confirmé votre passage. La journée n’est pas terminée : vous pouvez toujours vous présenter. Sinon, merci de reporter ou d’annuler. À tout à l’heure.',
            'Bonjour cher ' . $nom . ', votre rendez-vous de ' . $heure . ' est écoulé. Passez encore aujourd’hui si vous le pouvez. Dans le cas contraire, le report et l’annulation sont sur les boutons. Merci et à tout à l’heure.',
            $nom . ', bonjour. L’horaire de ' . $heure . ' est derrière nous. Vous restez le bienvenu aujourd’hui. Si vous ne pouvez plus venir, veuillez reporter ou annuler ce rendez-vous. À tout à l’heure.',
            'Cher ' . $nom . ', nous constatons que ' . $heure . ' est passée. Vous pouvez malgré tout vous présenter dans la journée. Si ce n’est plus possible, merci de reporter ou d’annuler. À tout à l’heure.',
            'Bonjour ' . $nom . ', le rendez-vous fixé à ' . $heure . ' n’a pas encore été honoré. Il est encore temps de passer aujourd’hui. Autrement, utilisez un bouton pour le reporter ou l’annuler. Merci.',
            'Madame, Monsieur ' . $nom . ', l’heure de ' . $heure . ' est écoulée. Notre accueil reste ouvert pour vous aujourd’hui. Si vous ne pouvez pas venir, reportez ou annulez sans attendre. À tout à l’heure.',
        );
        $text = $lines[abs($variant) % count($lines)];
        return "R A P P E L - RDV\n\n" . $text;
    }

    /** @param array<string,mixed> $raw */
    private static function mark(string $file, array $raw, string $wa, string $mail): void
    {
        $stamp = (new DateTime('now', new DateTimeZone('Africa/Kinshasa')))->format('c');
        $raw['rappel_rdv_ecoule_at'] = $stamp;
        $raw['rappel_rdv_ecoule_envoye'] = 1;
        $raw['rappel_rdv_ecoule_wa'] = $wa;
        $raw['rappel_rdv_ecoule_mail'] = $mail;
        if (isset($raw['appointment']) && is_array($raw['appointment'])) {
            $raw['appointment']['rappel_rdv_ecoule_at'] = $stamp;
            $raw['appointment']['rappel_rdv_ecoule_envoye'] = 1;
            $raw['appointment']['rappel_rdv_ecoule_wa'] = $wa;
            $raw['appointment']['rappel_rdv_ecoule_mail'] = $mail;
        }
        @file_put_contents($file, json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    private static function log(string $code, string $wa, string $mail, string $detail): void
    {
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = (new DateTime('now', new DateTimeZone('Africa/Kinshasa')))->format('Y-m-d H:i:s')
            . ' ' . $code . ' whatsapp=' . $wa . ' email=' . $mail . ' ' . $detail . "\n";
        @file_put_contents($dir . '/rdv-elapsed.log', $line, FILE_APPEND | LOCK_EX);
    }

    /** @return list<string> */
    private static function dirs(string $root): array
    {
        $out = array();
        foreach (array($root . '/appointments', $root . '/generated/appointments') as $dir) {
            if (is_dir($dir)) {
                $out[] = $dir;
            }
        }
        return $out;
    }
}
