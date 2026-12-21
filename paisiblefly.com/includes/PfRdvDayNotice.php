<?php
/**
 * Le jour du rendez-vous : un WhatsApp, titre, texte varié, deux boutons.
 */
class PfRdvDayNotice
{
    public static function run(bool $waitLock = true): array
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $lockPath = $dir . '/rdv-day-wa.lock';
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
        $today = (new DateTime('now', $tz))->format('Y-m-d');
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
                $one = self::sendFile($file, $today, $seen);
                if ($one === 'sent') {
                    $sent++;
                } elseif ($one === 'fail') {
                    $failed++;
                }
            }
        }
        flock($fh, LOCK_UN);
        fclose($fh);
        return array('ok' => true, 'sent' => $sent, 'failed' => $failed, 'day' => $today);
    }

    /** @param array<string,bool> $seen */
    private static function sendFile(string $file, string $today, array &$seen): string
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
        $status = strtolower(trim((string) ($data['status'] ?? '')));
        $cancelled = $status === 'cancelled' || trim((string) ($data['cancelled_at'] ?? '')) !== '';
        $validated = in_array($status, array('validated', 'valide', 'confirmed', 'done', 'completed'), true);
        if ($cancelled || $validated) {
            return 'skip';
        }
        $date = self::ymd((string) ($data['date_rdv'] ?? ''));
        if ($date !== $today) {
            return 'skip';
        }
        $mark = trim((string) ($data['wa_rappel_jour'] ?? $raw['wa_rappel_jour'] ?? ''));
        if ($mark === $today) {
            return 'skip';
        }
        $phone = trim((string) ($data['telephone'] ?? $data['tel'] ?? $data['phone'] ?? $data['whatsapp'] ?? ''));
        if ($phone === '') {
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
        $meta = dirname(__DIR__) . '/includes/PfWhatsAppMeta.php';
        if (!is_file($meta)) {
            return 'fail';
        }
        require_once $meta;
        if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendRdvDayCard')) {
            return 'fail';
        }
        $body = self::message($code, $nom, $objet);
        $report = 'https://paisiblefly.com/reporter-rendez-vous?code=' . rawurlencode($code);
        $cancel = 'https://paisiblefly.com/annulation-rendez-vous?code=' . rawurlencode($code);
        $sent = PfWhatsAppMeta::sendRdvDayCard($phone, $body, $report, $cancel, $code, $nom);
        if (empty($sent['ok'])) {
            return 'fail';
        }
        self::mark($file, $raw, $today);
        return 'sent';
    }

    /** @param array<string,mixed> $raw */
    private static function mark(string $file, array $raw, string $today): void
    {
        $raw['wa_rappel_jour'] = $today;
        if (isset($raw['appointment']) && is_array($raw['appointment'])) {
            $raw['appointment']['wa_rappel_jour'] = $today;
        }
        @file_put_contents($file, json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    private static function message(string $code, string $nom, string $objet): string
    {
        $nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? $nom);
        $objet = trim(preg_replace('/\s+/u', ' ', $objet) ?? $objet);
        $lines = array(
            'Bonjour cher ' . $nom . ', vous avez un rendez-vous aujourd’hui concernant ' . $objet . '. Si vous pensez ne pas pouvoir vous présenter, veuillez le reporter ou l’annuler.',
            'Bonjour ' . $nom . ', votre passage est prévu aujourd’hui pour ' . $objet . '. Si vous ne pouvez pas venir, reportez ce rendez-vous ou annulez-le.',
            'Cher ' . $nom . ', un rendez-vous vous attend aujourd’hui au sujet de ' . $objet . '. S’il vous est impossible d’être présent, utilisez un bouton pour le reporter ou l’annuler.',
            'Bonjour ' . $nom . ', nous vous attendons aujourd’hui pour ' . $objet . '. Si vous ne pouvez pas honorer ce rendez-vous, merci de le reporter ou de l’annuler.',
            $nom . ', bonjour. Votre rendez-vous du jour porte sur ' . $objet . '. Au cas où vous ne pourriez pas venir, vous pouvez le reporter ou l’annuler.',
            'Bonjour cher ' . $nom . ', le rendez-vous d’aujourd’hui concerne ' . $objet . '. Si votre présence n’est plus possible, reportez-le ou annulez-le.',
            'Bonjour ' . $nom . ', pensez à votre rendez-vous d’aujourd’hui : ' . $objet . '. Si vous ne pouvez pas vous présenter, le report et l’annulation sont sur les boutons.',
            'Cher ' . $nom . ', aujourd’hui est le jour de votre rendez-vous pour ' . $objet . '. Si vous craignez de ne pas pouvoir venir, reportez ou annulez sans attendre.',
        );
        $n = count($lines);
        $pick = abs((int) crc32($code . '|' . $nom)) % $n;
        return "R A P P E L - RDV\n\n" . $lines[$pick];
    }

    private static function ymd(string $date): string
    {
        $date = trim($date);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date)) {
            return $date;
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $date, $m)) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        return '';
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
