<?php
/**
 * Réservation RDV partagée — même stockage / PDF / e-mails que rendez-vous.php.
 * Utilisé par l’espace utilisateurs (api/espace-rdv.php) et réutilisable ailleurs.
 */
declare(strict_types=1);

class PfRdvBook
{
    public const BASE_URL = 'https://paisiblefly.com';
    public const MIN_MINUTES_AHEAD = 30;
    public const MAX_DAYS_AHEAD = 30;

    public static function apptDir(): string
    {
        $dir = dirname(__DIR__) . '/appointments';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Deny from all\n");
        }
        return $dir;
    }

    public static function normalizeDossier(string $raw): string
    {
        $raw = strtoupper(trim($raw));
        if ($raw === '') {
            return '';
        }
        $raw = preg_replace('/\s+/', '', $raw) ?? $raw;
        if (preg_match('/^(EEC|PP|PS|PB|PC|AB|AT|OE|DV|TV|TC|TA|BH|BB|AV|V|B|N|P)-?(\d{3})-?(\d{3})$/', $raw, $m)) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        return '';
    }

    public static function dossierExists(string $code): bool
    {
        $code = self::normalizeDossier($code);
        if ($code === '') {
            return false;
        }
        $root = dirname(__DIR__);
        $paths = array(
            $root . '/generated/jobs/' . $code . '.json',
            $root . '/generated/tombola/' . $code . '.json',
            $root . '/generated/nif/' . $code . '.json',
            $root . '/generated/' . $code . '.json',
            $root . '/generated/meta_' . $code . '.json',
            $root . '/generated/meta/' . $code . '.json',
            $root . '/generated/rappels/' . $code . '.json',
            $root . '/generated/voyage-reservations/' . $code . '.json',
            $root . '/generated/passeport-credit/' . $code . '.json',
            $root . '/generated/passeport-basic/' . $code . '.json',
            $root . '/generated/passeport-standard/' . $code . '.json',
            $root . '/generated/passeport-premium/' . $code . '.json',
        );
        foreach ($paths as $path) {
            if (is_file($path)) {
                return true;
            }
        }
        $index = $root . '/generated/jobs/.open-index.json';
        if (is_file($index)) {
            $map = json_decode((string) @file_get_contents($index), true);
            if (is_array($map) && !empty($map[$code])) {
                return true;
            }
        }
        return false;
    }

    public static function normalizeRdvCode(string $code): string
    {
        $code = strtoupper(trim($code));
        if (preg_match('/^(RDV)-?(\d{3})-?(\d{3})$/', $code, $m)) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        return $code;
    }

    public static function isValidEmail(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        return (bool) preg_match('/^[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}$/i', $email);
    }

    public static function isValidPhone(string $tel): bool
    {
        $digits = preg_replace('/\D+/', '', $tel) ?? '';
        return strlen($digits) >= 8 && strlen($digits) <= 15;
    }

    /** @return array<string,string> Y-m-d => label */
    public static function rdcLegalHolidays(): array
    {
        $y = (int) (new DateTime('now', new DateTimeZone('Africa/Kinshasa')))->format('Y');
        $out = [];
        for ($yy = $y - 1; $yy <= $y + 1; $yy++) {
            $fixed = [
                sprintf('%04d-01-01', $yy) => 'Jour de l’An',
                sprintf('%04d-01-04', $yy) => 'Jour des Martyrs',
                sprintf('%04d-01-16', $yy) => 'Jour des Héros nationaux',
                sprintf('%04d-01-17', $yy) => 'Jour de Laurent-Désiré Kabila',
                sprintf('%04d-05-01', $yy) => 'Fête du Travail',
                sprintf('%04d-05-17', $yy) => 'Journée de la Libération',
                sprintf('%04d-06-30', $yy) => 'Fête de l’Indépendance',
                sprintf('%04d-08-01', $yy) => 'Fête des Parents',
                sprintf('%04d-12-25', $yy) => 'Noël',
            ];
            $out = array_merge($out, $fixed);
        }
        return $out;
    }

    public static function holidayLabel(DateTimeInterface $dt): ?string
    {
        $key = $dt->format('Y-m-d');
        $h = self::rdcLegalHolidays();
        return $h[$key] ?? null;
    }

    /**
     * Créneaux 30 min (Kinshasa), même règles que rendez-vous.php.
     *
     * @return list<string> HH:MM
     */
    public static function slotsForDate(string $ymd): array
    {
        try {
            $tz = new DateTimeZone('Africa/Kinshasa');
            $d = DateTime::createFromFormat('Y-m-d', $ymd, $tz);
            if (!$d) {
                return [];
            }
            $dow = (int) $d->format('w');
            if ($dow === 0 || self::holidayLabel($d) !== null) {
                return [];
            }
            $start = ($dow === 6) ? (9 * 60) : (8 * 60);
            $end = ($dow === 6) ? (13 * 60) : (15 * 60 + 30);
            $slots = [];
            for ($m = $start; $m <= $end; $m += 30) {
                $slots[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            }
            $min = new DateTime('now', $tz);
            $min->modify('+' . self::MIN_MINUTES_AHEAD . ' minutes');
            $max = new DateTime('now', $tz);
            $max->modify('+' . self::MAX_DAYS_AHEAD . ' days');
            $max->setTime(23, 59, 59);
            $out = [];
            foreach ($slots as $hm) {
                $dt = DateTime::createFromFormat('Y-m-d H:i', $ymd . ' ' . $hm, $tz);
                if (!$dt) {
                    continue;
                }
                if ($dt < $min || $dt > $max) {
                    continue;
                }
                $out[] = $hm;
            }
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array<string,string> */
    public static function loadCodeIndex(): array
    {
        $file = self::apptDir() . '/_codes_index.json';
        if (!is_file($file)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($file), true);
        return is_array($raw) ? $raw : [];
    }

    /** @param array<string,string> $index */
    public static function saveCodeIndex(array $index): void
    {
        @file_put_contents(
            self::apptDir() . '/_codes_index.json',
            json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    public static function generateCode(): string
    {
        $taken = self::loadCodeIndex();
        $dirs = array(self::apptDir(), dirname(__DIR__) . '/generated/appointments');
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/RDV-*.json') ?: array() as $file) {
                $base = strtoupper((string) pathinfo($file, PATHINFO_FILENAME));
                if (preg_match('/^RDV-\d{3}-\d{3}$/', $base)) {
                    $taken[$base] = $base;
                }
            }
        }
        for ($i = 0; $i < 80; $i++) {
            $n = random_int(0, 999999);
            $code = sprintf('RDV-%03d-%03d', intdiv($n, 1000), $n % 1000);
            if (isset($taken[$code])) {
                continue;
            }
            return $code;
        }
        throw new RuntimeException('Impossible de générer un code RDV unique.');
    }

    public static function log(string $msg): void
    {
        $file = dirname(__DIR__) . '/reminder_log.txt';
        @file_put_contents($file, '[' . date('Y-m-d H:i:s') . '] [espace] ' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /** Comparaison stricte des textes (casse et espaces ignorés). */
    public static function normIdentity(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    public static function phoneDigits(string $tel): string
    {
        return preg_replace('/\D+/', '', $tel) ?? '';
    }

    /**
     * Doublon uniquement si mail, nom, téléphone, objet et dossier sont tous identiques.
     * Un rendez-vous annulé ne compte pas.
     *
     * @return array{action:string,appointment?:array<string,mixed>}
     */
    public static function assessDuplicate(string $nom, string $email, string $telephone, string $objet, string $dossier): array
    {
        $tz = new DateTimeZone('Africa/Kinshasa');
        $now = new DateTime('now', $tz);
        $today = $now->format('Y-m-d');
        $wantNom = self::normIdentity($nom);
        $wantMail = strtolower(trim($email));
        $wantTel = self::phoneDigits($telephone);
        $wantObjet = self::normIdentity($objet);
        $wantDos = self::normalizeDossier($dossier);

        $future = null;
        $futureTs = null;
        $missed = null;
        $missedTs = null;

        foreach (glob(self::apptDir() . '/*.json') ?: [] as $file) {
            $base = basename((string) $file);
            if ($base === '' || $base[0] === '_') {
                continue;
            }
            $row = json_decode((string) @file_get_contents($file), true);
            if (!is_array($row)) {
                continue;
            }
            $status = strtolower(trim((string) ($row['status'] ?? '')));
            if ($status === 'cancelled' || $status === 'canceled' || $status === 'annule' || $status === 'annulé'
                || strpos($status, 'annul') !== false) {
                continue;
            }
            $rowMail = strtolower(trim((string) ($row['email'] ?? '')));
            $rowNom = self::normIdentity((string) ($row['nom'] ?? ''));
            $rowTel = self::phoneDigits((string) ($row['telephone'] ?? ''));
            $rowObjet = self::normIdentity((string) ($row['objet'] ?? ''));
            $rowDos = self::normalizeDossier((string) ($row['dossier'] ?? ''));
            if ($rowMail !== $wantMail || $rowNom !== $wantNom || $rowTel !== $wantTel
                || $rowObjet !== $wantObjet || $rowDos !== $wantDos) {
                continue;
            }
            $date = trim((string) ($row['date_rdv'] ?? ''));
            $heure = trim((string) ($row['heure_rdv'] ?? ''));
            if ($date !== '' && $date < $today) {
                continue;
            }
            $dt = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $heure, $tz);
            if (!$dt) {
                continue;
            }
            $done = in_array($status, ['validated', 'valide', 'confirmed', 'done', 'completed'], true);
            if ($done && $dt < $now) {
                continue;
            }
            $ts = $dt->getTimestamp();
            if ($date === $today && $dt < $now) {
                if ($missedTs === null || $ts > $missedTs) {
                    $missed = $row;
                    $missedTs = $ts;
                }
                continue;
            }
            if ($futureTs === null || $ts < $futureTs) {
                $future = $row;
                $futureTs = $ts;
            }
        }

        if (is_array($future)) {
            return ['action' => 'active', 'appointment' => $future];
        }
        if (is_array($missed)) {
            return ['action' => 'missed_today', 'appointment' => $missed];
        }
        return ['action' => 'allow'];
    }

    /**
     * @param array<string,mixed> $input
     * @return array{success:bool,code?:string,message:string,pdf_url?:string,cancel_url?:string,report_url?:string,appointment?:array,mail_warning?:string}
     */
    public static function book(array $input, string $source = 'espace_utilisateurs'): array
    {
        $root = dirname(__DIR__);
        $nom = trim((string) ($input['nom'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $telephone = trim((string) ($input['telephone'] ?? ''));
        $dial = trim((string) ($input['dial'] ?? ''));
        $dialIso = strtoupper(trim((string) ($input['dial_iso'] ?? '')));
        if ($dial !== '' && $dialIso !== '') {
            $dialLib = __DIR__ . '/PfDialCodes.php';
            if (is_file($dialLib)) {
                require_once $dialLib;
            }
            if (!class_exists('PfDialCodes', false)) {
                return ['success' => false, 'message' => 'Choisissez l’indicatif du pays dans la liste.'];
            }
            try {
                $telephone = PfDialCodes::phone($telephone, $dial, $dialIso);
            } catch (RuntimeException $e) {
                return ['success' => false, 'message' => $e->getMessage()];
            }
        }
        $objet = trim((string) ($input['objet'] ?? ''));
        $objetAutre = trim((string) ($input['objet_autre'] ?? ''));
        $dateRdv = trim((string) ($input['date_rdv'] ?? ''));
        $heureRdv = trim((string) ($input['heure_rdv'] ?? ''));
        $message = trim((string) ($input['message'] ?? ''));
        $dossierRaw = trim((string) ($input['dossier'] ?? ''));
        $dossier = self::normalizeDossier($dossierRaw);
        $pour = strtolower(trim((string) ($input['pour'] ?? '')));
        if (!in_array($pour, array('moi', 'client', 'parrain'), true)) {
            $pour = '';
        }
        $workAgent = strtoupper(trim((string) ($input['work_agent'] ?? '')));
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $workAgent)) {
            $workAgent = '';
        }
        $fromWork = strtolower(trim((string) ($input['embed'] ?? ''))) === 'work'
            || strpos($source, 'work') !== false;
        $fromTombolaAdmin = $source === 'admin_tombola';
        if ($workAgent !== '' && $pour === '' && !$fromTombolaAdmin) {
            $pour = 'moi';
        }
        $adresse = trim((string) ($input['adresse'] ?? ''));
        $objetFinal = ($objet === 'autre' && $objetAutre !== '') ? $objetAutre : $objet;

        if ($nom === '' || (function_exists('mb_strlen') ? mb_strlen($nom) : strlen($nom)) < 2) {
            return ['success' => false, 'message' => 'Veuillez indiquer votre nom complet.'];
        }
        if (!self::isValidEmail($email)) {
            return ['success' => false, 'message' => 'Adresse e-mail incorrecte.'];
        }
        if (!self::isValidPhone($telephone)) {
            return ['success' => false, 'message' => 'Numéro de téléphone invalide.'];
        }
        if ($objet === '' || ($objet === 'autre' && $objetAutre === '')) {
            return ['success' => false, 'message' => 'L’objet du rendez-vous est obligatoire.'];
        }
        if ($dateRdv === '' || $heureRdv === '') {
            return ['success' => false, 'message' => 'Choisissez la date et l’heure du rendez-vous.'];
        }
        if ($dossierRaw !== '' && $dossier === '') {
            return ['success' => false, 'message' => 'N° dossier invalide. Exemples : PP, PS, PB, V, AB, OE, DV, EEC, TV, TC, TA, BH, BB, AV, B ou N, au format XX-123-456. Sinon laissez vide.'];
        }
        $ownAgent = $pour === 'moi' && $workAgent !== '' && $dossier === $workAgent;
        if ($dossier !== '' && !$ownAgent && !self::dossierExists($dossier)) {
            return ['success' => false, 'message' => 'Le numéro de dossier fourni n’existe plus dans notre base.'];
        }

        $tz = new DateTimeZone('Africa/Kinshasa');
        $rdvDt = DateTime::createFromFormat('Y-m-d H:i', $dateRdv . ' ' . $heureRdv, $tz);
        if (!$rdvDt) {
            return ['success' => false, 'message' => 'Date ou heure invalide.'];
        }
        $min = new DateTime('now', $tz);
        $min->modify('+' . self::MIN_MINUTES_AHEAD . ' minutes');
        if ($rdvDt < $min) {
            return ['success' => false, 'message' => 'Le rendez-vous doit être au moins 30 minutes à l’avance.'];
        }
        $max = new DateTime('now', $tz);
        $max->modify('+' . self::MAX_DAYS_AHEAD . ' days');
        $max->setTime(23, 59, 59);
        if ($rdvDt > $max) {
            return ['success' => false, 'message' => 'Le rendez-vous ne peut pas dépasser 30 jours.'];
        }
        if ((int) $rdvDt->format('w') === 0) {
            return ['success' => false, 'message' => 'Dimanche : l’agence est fermée.'];
        }
        $hol = self::holidayLabel($rdvDt);
        if ($hol !== null) {
            return ['success' => false, 'message' => 'Jour férié — ' . $hol . '. Choisissez une autre date.'];
        }
        $allowed = self::slotsForDate($dateRdv);
        if (!in_array($heureRdv, $allowed, true)) {
            return ['success' => false, 'message' => 'Ce créneau n’est pas disponible. Choisissez une autre heure.'];
        }

        $dup = self::assessDuplicate($nom, $email, $telephone, $objetFinal, $dossier);
        if (($dup['action'] ?? '') === 'active' && is_array($dup['appointment'] ?? null)) {
            $old = $dup['appointment'];
            $oldCode = self::normalizeRdvCode((string) ($old['code'] ?? ''));
            $cancelUrl = self::BASE_URL . '/annulation-rendez-vous?from=iframe&code=' . rawurlencode($oldCode);
            return [
                'success' => false,
                'duplicate' => 'active',
                'message' => 'Il y a déjà un rendez-vous valide pour les informations fournies. Soit vous annulez l’ancien pour prendre le nouveau.',
                'code' => $oldCode,
                'cancel_url' => $cancelUrl,
                'date_rdv' => (string) ($old['date_rdv'] ?? ''),
                'heure_rdv' => (string) ($old['heure_rdv'] ?? ''),
            ];
        }
        if (($dup['action'] ?? '') === 'missed_today' && is_array($dup['appointment'] ?? null)) {
            $oldHeure = trim((string) ($dup['appointment']['heure_rdv'] ?? ''));
            if ($oldHeure === '') {
                $oldHeure = 'l’heure prévue';
            }
            return [
                'success' => false,
                'duplicate' => 'missed_today',
                'message' => 'Votre rendez-vous était prévu à ' . $oldHeure . ' mais vous n’étiez pas passé. Vous devez attendre demain pour prendre un nouveau rendez-vous.',
                'heure_rdv' => $oldHeure,
            ];
        }

        $dir = self::apptDir();
        $token = bin2hex(random_bytes(20));
        $code = self::generateCode();
        $cancelUrl = self::BASE_URL . '/rendez-vous?action=annuler_page&code=' . rawurlencode($code);
        $reportUrl = self::BASE_URL . '/rendez-vous?action=reporter_page&code=' . rawurlencode($code);
        $apptData = [
            'token' => $token,
            'code' => $code,
            'nom' => $nom,
            'email' => $email,
            'telephone' => $telephone,
            'objet' => $objetFinal,
            'dossier' => $dossier,
            'date_rdv' => $dateRdv,
            'heure_rdv' => $heureRdv,
            'message' => $message,
            'adresse' => $adresse,
            'pour' => $pour,
            'work_agent' => $workAgent,
            'cancel_url' => $cancelUrl,
            'report_url' => $reportUrl,
            'created_at' => date('Y-m-d H:i:s'),
            'status' => 'pending',
            'source' => $source,
            'reminder_sent' => false,
            'reminder_1d_sent' => false,
            'reminder_45m_sent' => false,
        ];

        if (is_file($root . '/includes/PfRdvReminders.php')) {
            require_once $root . '/includes/PfRdvReminders.php';
            if (class_exists('PfRdvReminders', false)) {
                PfRdvReminders::ensurePlan($apptData);
            }
        }

        $index = self::loadCodeIndex();
        if (isset($index[$code])) {
            return ['success' => false, 'message' => 'Conflit de code RDV. Réessayez.'];
        }
        $index[$code] = $token . '.json';
        self::saveCodeIndex($index);
        @file_put_contents(
            $dir . '/' . $token . '.json',
            json_encode($apptData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        self::log("Nouveau RDV {$code} : {$nom} | {$dateRdv} {$heureRdv} | {$email} | src={$source}");

        if (is_file($root . '/includes/PfSmsBlocContacts.php')) {
            require_once $root . '/includes/PfSmsBlocContacts.php';
            if (class_exists('PfSmsBlocContacts', false)) {
                PfSmsBlocContacts::captureContact($nom, $telephone, $code, 'Rendez-vous');
            }
        }

        $pdfPath = '';
        $icsPath = '';
        try {
            if (is_file($root . '/includes/PfRdvPdf.php')) {
                require_once $root . '/includes/PfRdvPdf.php';
            }
            if (class_exists('PfRdvPdf', false)) {
                $pdfPath = (string) PfRdvPdf::generate($apptData);
                if (method_exists('PfRdvPdf', 'generateIcs')) {
                    $icsPath = (string) PfRdvPdf::generateIcs($apptData);
                }
                if (session_status() !== PHP_SESSION_ACTIVE) {
                    @session_start();
                }
                if (!isset($_SESSION['pf_rdv_pdf_appt']) || !is_array($_SESSION['pf_rdv_pdf_appt'])) {
                    $_SESSION['pf_rdv_pdf_appt'] = [];
                }
                $_SESSION['pf_rdv_pdf_appt'][$code] = $apptData;
            }
        } catch (Throwable $e) {
            self::log('[PDF RDV ERR] ' . $e->getMessage());
            $pdfPath = '';
            $icsPath = '';
        }

        try {
            if (is_file($root . '/includes/PfNewsletter.php')) {
                require_once $root . '/includes/PfNewsletter.php';
                $nlPrenom = $nom;
                if (preg_match('/^(\S+)/u', $nom, $m)) {
                    $nlPrenom = $m[1];
                }
                PfNewsletter::subscribe($nlPrenom, $email, (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'espace-rdv');
            }
        } catch (Throwable $e) {
            self::log('Newsletter ERR : ' . $e->getMessage());
        }

        $mailErrors = [];
        if (is_file($root . '/includes/PfRdvMails.php')) {
            require_once $root . '/includes/PfRdvMails.php';
        }
        if (is_file($root . '/includes/PfMail.php')) {
            require_once $root . '/includes/PfMail.php';
        }
        $agency = 'infos@paisiblefly.com';
        if (class_exists('PfMail', false) && method_exists('PfMail', 'agencyInbox')) {
            $agency = PfMail::agencyInbox() ?: $agency;
        }

        if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
            if (class_exists('PfRdvMails', false)) {
            try {
                $tplA = PfRdvMails::confirmAgency($apptData);
                $m = PfMail::createMailer();
                $m->clearAddresses();
                $m->clearBCCs();
                $m->addAddress($agency, 'Paisible Fly');
                if (self::isValidEmail($email)) {
                    $m->addReplyTo($email, $nom);
                }
                $m->Subject = (string) ($tplA['subject'] ?? 'Nouveau RDV');
                $m->isHTML(true);
                $m->Body = (string) ($tplA['html'] ?? '');
                $m->AltBody = (string) ($tplA['alt'] ?? strip_tags($m->Body));
                $m->send();
            } catch (Throwable $e) {
                $mailErrors[] = 'agence: ' . $e->getMessage();
                self::log('[ERREUR mail agence] ' . $e->getMessage());
            }
            }
            try {
                if ($source === 'admin_tombola' && class_exists('PfRdvMails', false) && method_exists('PfRdvMails', 'confirmTombolaAdmin')) {
                    $tplC = PfRdvMails::confirmTombolaAdmin($apptData);
                } elseif (($pour === 'client' || $pour === 'parrain') && $workAgent !== '') {
                    $tplC = self::workGuestMail($pour, $apptData, $workAgent);
                } elseif (class_exists('PfRdvMails', false)) {
                    $tplC = PfRdvMails::confirmClient($apptData);
                } else {
                    $tplC = null;
                }
                if (!is_array($tplC)) {
                    throw new RuntimeException('Modèle d’e-mail indisponible.');
                }
                $m = PfMail::createMailer();
                $m->clearAddresses();
                $m->clearBCCs();
                if ($source === 'admin_tombola' && method_exists($m, 'setFrom')) {
                    $fromAddr = trim((string) ($m->From ?? ''));
                    if ($fromAddr !== '') {
                        $m->setFrom($fromAddr, 'Paisible Fly - Agency');
                    }
                }
                $m->addAddress($email, $nom);
                $m->Subject = (string) ($tplC['subject'] ?? 'Confirmation RDV');
                $m->isHTML(true);
                $m->Body = (string) ($tplC['html'] ?? '');
                $m->AltBody = (string) ($tplC['alt'] ?? strip_tags($m->Body));
                if ($pdfPath !== '' && is_file($pdfPath)) {
                    $m->addAttachment($pdfPath, basename($pdfPath), 'base64', 'application/pdf');
                }
                if ($icsPath !== '' && is_file($icsPath)) {
                    $m->addAttachment($icsPath, basename($icsPath), 'base64', 'text/calendar; method=REQUEST; charset=UTF-8');
                }
                $m->send();
            } catch (Throwable $e) {
                $mailErrors[] = 'client: ' . $e->getMessage();
                self::log('[ERREUR mail client] ' . $e->getMessage());
            }
        }

        /* WhatsApp : confirmation du site, sinon accusé générique */
        try {
            if ($source === 'site_rendez_vous' && $telephone !== '') {
                self::sendSiteConfirm($telephone, $nom, $code, $dateRdv, $heureRdv);
            } elseif (is_file($root . '/includes/PfWaNotify.php')) {
                require_once $root . '/includes/PfWaNotify.php';
                if (class_exists('PfWaNotify', false) && $telephone !== '') {
                    PfWaNotify::notifyFormAck(
                        $telephone,
                        'Rendez-vous',
                        $code,
                        $nom,
                        ($pdfPath !== '' && is_file($pdfPath)) ? $pdfPath : '',
                        null,
                        'rdv|' . $code
                    );
                }
            }
        } catch (Throwable $eWa) {
            self::log('[WA RDV] ' . $eWa->getMessage());
        }

        try {
            if (is_file($root . '/includes/PfAdminNotif.php')) {
                require_once $root . '/includes/PfAdminNotif.php';
                if (class_exists('PfAdminNotif', false)) {
                    $fmt = (class_exists('PfRdvMails', false) && method_exists('PfRdvMails', 'fmtDate'))
                        ? PfRdvMails::fmtDate($dateRdv)
                        : $dateRdv;
                    $adminBody = $nom . ' — ' . $code . ' le ' . $fmt . ' à ' . $heureRdv . '.';
                    if ($source === 'admin_tombola') {
                        $adminBody = 'Vous venez de prendre rendez-vous pour un client du dossier ' . ($dossier !== '' ? $dossier : $code);
                    } elseif ($pour === 'moi' && $workAgent !== '') {
                        $adminBody = 'Votre agent ' . $workAgent . ' a pris un rendez-vous lui-même';
                    } elseif ($pour === 'client' && $workAgent !== '') {
                        $adminBody = 'L\'agent ' . $workAgent . ' vient de prendre un rendez-vous pour un client lié avec le dossier ' . ($dossier !== '' ? $dossier : $code);
                    } elseif ($pour === 'parrain' && $workAgent !== '') {
                        $adminBody = 'Le parrain ' . $workAgent . ' vient de réserver un rendez-vous pour son parrainage identifié par ' . ($dossier !== '' ? $dossier : $code);
                    } elseif ($fromWork && $workAgent !== '') {
                        $adminBody = 'Votre agent ' . $workAgent . ' a pris un rendez-vous lui-même';
                    }
                    $adminOk = PfAdminNotif::push([
                        'id' => 'rdv:new:' . $code,
                        'type' => 'rdv_new',
                        'title' => 'Nouveau rendez-vous',
                        'body' => $adminBody,
                        'action' => 'ouvrir_rdv',
                        'ref' => $code,
                        'unread' => true,
                        'scope' => 'all',
                        'at' => date('c'),
                    ]);
                    if (!$adminOk) {
                        self::log('[NOTIF ADMIN] échec écriture pour ' . $code);
                    }
                }
            }
        } catch (Throwable $eAd) {
            self::log('[NOTIF ADMIN] ' . $eAd->getMessage());
        }

        try {
            if ($workAgent !== '' && is_file($root . '/includes/PfWorkNotif.php')) {
                require_once $root . '/includes/PfWorkNotif.php';
                if (class_exists('PfWorkNotif', false)) {
                    $who = trim($nom . ($dossier !== '' ? ' / ' . $dossier : ''));
                    if ($source === 'admin_tombola') {
                        $workBody = 'L\'administration vient de prendre un rendez-vous pour votre client ' . ($dossier !== '' ? $dossier : $code);
                    } elseif ($pour === 'client') {
                        $workBody = 'Votre prise de rendez-vous pour le client ' . $who . ' a été enregistrée avec succès';
                    } elseif ($pour === 'parrain') {
                        $workBody = 'Votre prise de rendez-vous pour l\'agent parrainé ' . $who . ' a été enregistrée avec succès';
                    } else {
                        $workBody = 'Votre prise de rendez-vous a été enregistré avec succès';
                    }
                    $workOk = PfWorkNotif::push($workAgent, 'Rendez-vous', $workBody, 'rdv:' . $code);
                    if (!$workOk) {
                        self::log('[NOTIF WORK] échec écriture pour ' . $workAgent . ' / ' . $code);
                    }
                }
            } elseif ($fromWork) {
                self::log('[NOTIF WORK] agent manquant (pour=' . $pour . ') code=' . $code);
            }
        } catch (Throwable $eWn) {
            self::log('[NOTIF WORK] ' . $eWn->getMessage());
        }

        $pdfUrl = self::BASE_URL . '/rdv-pdf.php?code=' . rawurlencode($code) . '&download=1';
        $checkUrl = self::BASE_URL . '/checking?code=' . rawurlencode($code);
        $out = [
            'success' => true,
            'code' => $code,
            'message' => 'Rendez-vous enregistré. Un e-mail de confirmation avec PDF (QR checking) vous a été envoyé.',
            'pdf_url' => $pdfUrl,
            'check_url' => $checkUrl,
            'cancel_url' => $cancelUrl,
            'report_url' => $reportUrl,
            'appointment' => $apptData,
        ];
        if ($mailErrors !== []) {
            $out['mail_warning'] = 'RDV enregistré, mais l’e-mail a échoué : ' . implode(' | ', $mailErrors);
        }
        return $out;
    }

    /** @param array<string,mixed> $appt */
    private static function workGuestMail(string $pour, array $appt, string $agent): array
    {
        $tz = new DateTimeZone('Africa/Kinshasa');
        $hour = (int) (new DateTime('now', $tz))->format('G');
        $hello = $hour < 18 ? 'Bonjour' : 'Bonsoir';
        $whenDate = trim((string) ($appt['date_rdv'] ?? ''));
        $parsed = DateTime::createFromFormat('Y-m-d', $whenDate);
        if ($parsed instanceof DateTime) {
            $whenDate = $parsed->format('d/m/Y');
        }
        $when = trim($whenDate . ' à ' . (string) ($appt['heure_rdv'] ?? ''));
        $code = (string) ($appt['code'] ?? '');
        $check = self::BASE_URL . '/checking?code=' . rawurlencode($code);
        $cancel = self::BASE_URL . '/annulation-rendez-vous?code=' . rawurlencode($code);
        if ($pour === 'parrain') {
            $text = $hello . ', votre Parrain identifiant ' . $agent . ' a réservé un rendez-vous pour vous pour le ' . $when . '. Veuillez télécharger le PDF du rendez-vous ci-joint.';
            $subject = 'Rendez-vous réservé par votre parrain';
        } else {
            $text = 'Bonjour, l\'Agent de l\'Agence Paisible Fly identifié sous le N° ' . $agent . ' a pris rendez-vous pour vous pour la date du ' . $when . '. Veuillez télécharger le PDF du rendez-vous ci-joint.';
            $subject = 'Rendez-vous pris pour vous';
        }
        $btn = 'display:inline-block;margin:0 8px 8px 0;padding:12px 18px;border-radius:12px;background:#0b3d6e;color:#ffffff;font-weight:800;text-decoration:none;';
        $html = '<div style="font-family:Segoe UI,sans-serif;color:#0f172a;line-height:1.5;">'
            . '<p>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p><a style="' . $btn . '" href="' . htmlspecialchars($check, ENT_QUOTES, 'UTF-8') . '">Vérifier rendez-vous</a>'
            . '<a style="' . $btn . 'background:#b91c1c;" href="' . htmlspecialchars($cancel, ENT_QUOTES, 'UTF-8') . '">Annuler rendez-vous</a></p>'
            . '<p>Paisible Fly - Agency</p></div>';
        return array('subject' => $subject, 'html' => $html, 'alt' => $text . "\nVérifier : " . $check . "\nAnnuler : " . $cancel);
    }

    private static function sendSiteConfirm(string $telephone, string $nom, string $code, string $dateRdv, string $heureRdv): void
    {
        $meta = dirname(__DIR__) . '/includes/PfWhatsAppMeta.php';
        if (!is_file($meta)) {
            return;
        }
        require_once $meta;
        if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendRdvConfirm')) {
            return;
        }
        $body = self::siteConfirmText($nom, $code, $dateRdv, $heureRdv);
        $sent = PfWhatsAppMeta::sendRdvConfirm($telephone, $body, $code, $nom);
        if (empty($sent['ok'])) {
            self::log('[WA RDV CONFIRM] ' . $code . ' tel=' . preg_replace('/\D+/', '', $telephone) . ' ' . (string) ($sent['error'] ?? ''));
        }
    }

    private static function siteConfirmText(string $nom, string $code, string $dateRdv, string $heureRdv): string
    {
        $prenom = trim($nom);
        if (preg_match('/^(\S+)/u', $prenom, $m)) {
            $prenom = $m[1];
        }
        if ($prenom === '') {
            $prenom = 'client';
        }
        if (function_exists('mb_convert_case')) {
            $prenom = mb_convert_case($prenom, MB_CASE_TITLE, 'UTF-8');
        }
        $tz = new DateTimeZone('Africa/Kinshasa');
        $heureRdv = trim($heureRdv);
        if (!preg_match('/^(\d{1,2}):(\d{2})/', $heureRdv, $hm)) {
            $hm = array('', '9', '00');
        }
        $stamp = trim($dateRdv) . ' ' . sprintf('%02d:%02d', (int) $hm[1], (int) $hm[2]);
        $when = DateTime::createFromFormat('Y-m-d H:i', $stamp, $tz);
        $days = array('dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi');
        if ($when instanceof DateTime) {
            $day = $days[(int) $when->format('w')];
            $day = function_exists('mb_convert_case') ? mb_convert_case($day, MB_CASE_TITLE, 'UTF-8') : ucfirst($day);
            $clock = (int) $when->format('G') . 'h' . $when->format('i');
            $dateLabel = $when->format('d/m/Y');
            $today = (new DateTime('now', $tz))->format('Y-m-d') === $when->format('Y-m-d');
            $slot = $today
                ? ('aujourd’hui le ' . $dateLabel . ' à ' . $clock)
                : ($day . ' ' . $dateLabel . ' à ' . $clock);
        } else {
            $slot = trim($dateRdv . ' à ' . $heureRdv);
        }
        $address = 'Av. Lokolela, n°110, Immeuble Voici l’Homme, 2ème niveau, sur Prince Kasa-Vubu, non loin du pont Ngabi et du Stade des Martyrs, dans la commune de Kinshasa';
        $lines = array(
            'Cher monsieur, chère madame ' . $prenom . ', nous accusons réception de votre rendez-vous pour ' . $slot . '. Votre rendez-vous est enregistré sous le code ' . $code . ', merci de vous présenter 30 min avant. Notre adresse : ' . $address . '.',
            'Bonjour ' . $prenom . ', monsieur ou madame. Nous avons bien reçu votre rendez-vous pour ' . $slot . '. Il est enregistré sous le code ' . $code . '. Merci d’arriver 30 minutes à l’avance. Adresse du bureau : ' . $address . '.',
            'Cher monsieur ou chère madame ' . $prenom . ', accusé de réception pour le rendez-vous du ' . $slot . '. Code enregistré : ' . $code . '. Présentez-vous 30 minutes avant l’heure. Nous vous recevons au ' . $address . '.',
            'Madame, monsieur ' . $prenom . ', votre rendez-vous pour ' . $slot . ' est confirmé sous le code ' . $code . '. Merci de vous présenter 30 min avant. Notre adresse : ' . $address . '.',
            'Cher ' . $prenom . ', monsieur ou madame, nous accusons réception du rendez-vous prévu ' . $slot . '. Conservez le code ' . $code . ' et arrivez 30 minutes en avance. Bureau : ' . $address . '.',
            'Bonjour cher ' . $prenom . ', le rendez-vous demandé pour ' . $slot . ' porte le code ' . $code . '. Merci de vous présenter 30 minutes avant l’horaire. Notre adresse : ' . $address . '.',
        );
        $pick = abs((int) crc32($code . '|' . $prenom)) % count($lines);
        $mark = strtoupper(substr(hash('crc32b', $code . '|' . $prenom), 0, 4));
        return $lines[$pick] . ' Suivi ' . $mark . '.';
    }
}
