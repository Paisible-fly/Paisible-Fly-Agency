<?php
declare(strict_types=1);

/**
 * Inscription Tombola Visa : dossier TV-XXX-XXX, reçu PDF, deux e-mails.
 */
class PfTombola
{
    public static function handlePost(): void
    {
        @set_time_limit(60);
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        try {
            $out = self::register();
            echo json_encode($out, JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    public static function sendPdf(string $code, string $token): void
    {
        $code = strtoupper(trim($code));
        $row = self::read($code);
        $pdf = self::pdfPath($code);
        $saved = is_array($row) ? (string) ($row['token'] ?? '') : '';
        if (!is_array($row) || $saved === '' || !hash_equals($saved, $token) || !is_file($pdf)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Reçu introuvable.');
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $code . '.pdf"');
        header('Content-Length: ' . (string) filesize($pdf));
        readfile($pdf);
        exit;
    }

    /**
     * Indicatif + numéro national. RDC : exactement 9 chiffres, sans 0 et sans +243.
     */
    public static function normalizeTel(string $raw, string $dial, string $iso): string
    {
        $lib = __DIR__ . '/PfDialCodes.php';
        if (is_file($lib)) {
            require_once $lib;
        }
        if (!class_exists('PfDialCodes', false)) {
            throw new RuntimeException('Choisissez l’indicatif du pays dans la liste.');
        }
        return PfDialCodes::phone($raw, $dial, $iso);
    }

    /** @return array<string,mixed> */
    private static function register(): array
    {
        $nom = trim((string) ($_POST['Nom'] ?? ''));
        $email = trim((string) ($_POST['Email'] ?? ''));
        $dialPosted = trim((string) ($_POST['dial'] ?? '+243'));
        $isoPosted = strtoupper(trim((string) ($_POST['dial_iso'] ?? 'CD')));
        $tel = self::normalizeTel(
            (string) ($_POST['Tel'] ?? ''),
            $dialPosted,
            $isoPosted
        );
        $e164Posted = preg_replace('/\D+/', '', (string) ($_POST['whatsapp_e164'] ?? '')) ?? '';
        if ($e164Posted !== '' && class_exists('PfDialCodes', false)) {
            $rebuilt = PfDialCodes::e164((string) ($_POST['Tel'] ?? ''), $dialPosted, $isoPosted);
            if ($rebuilt !== '') {
                $tel = '+' . $rebuilt;
            }
        }
        $naissance = trim((string) ($_POST['Date_Naissance'] ?? ''));
        if ($nom === '' || $email === '' || $tel === '') {
            throw new RuntimeException('Nom, e-mail et téléphone sont obligatoires.');
        }
        self::assertMail($email);
        $sexe = trim((string) ($_POST['Sexe'] ?? ''));
        $passeport = trim((string) ($_POST['Numero_Passeport'] ?? ''));
        if ($naissance === '' || $sexe === '') {
            throw new RuntimeException('La date de naissance et le sexe du candidat principal sont obligatoires.');
        }
        self::assertUniquePrincipal($nom, $naissance, $sexe, $passeport, $tel);
        $photo = self::storeUpload($_FILES['Photo'] ?? null, '');
        if ($photo === '') {
            throw new RuntimeException('La photo du participant est obligatoire.');
        }
        $paidFee = (string) ($_POST['frais_participation_paye'] ?? '') === '1';
        $proofTmp = '';
        if ($paidFee) {
            $proofTmp = self::storeProof($_FILES['preuve_paiement'] ?? null);
            if ($proofTmp === '') {
                throw new RuntimeException('Joignez la preuve de paiement : une image ou un PDF.');
            }
        }

        $enfants = self::enfants();
        foreach ($enfants as $kid) {
            $age = self::ageYears((string) ($kid['naissance'] ?? ''));
            if ($age !== null && $age >= 18) {
                throw new RuntimeException("Information : Seuls les enfants mineurs (moins de 18 ans) sont autorisés à être inscrits sur ce formulaire. Si l'enfant a 18 ans ou plus, il doit s'inscrire et jouer seul.");
            }
        }

        $code = self::allocCode((string) ($_POST['ID_Participant'] ?? ''));
        $dir = self::baseDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new RuntimeException('Dossier d’enregistrement indisponible.');
        }
        $photoDir = $dir . '/photos';
        if (!is_dir($photoDir)) {
            @mkdir($photoDir, 0755, true);
        }
        $photoPath = self::asJpeg(self::moveStored($photo, $photoDir . '/' . $code));
        $proofPath = '';
        if ($proofTmp !== '') {
            $proofDir = $dir . '/preuves';
            if (!is_dir($proofDir)) {
                @mkdir($proofDir, 0755, true);
            }
            $proofPath = self::moveStored($proofTmp, $proofDir . '/' . $code);
            if ($proofPath === '') {
                throw new RuntimeException('La preuve de paiement n’a pas pu être enregistrée.');
            }
        }
        $conjoint = self::conjoint($photoDir, $code);
        $kidSaved = [];
        $n = 0;
        foreach ($enfants as $kid) {
            $n++;
            $src = (string) ($kid['_photo'] ?? '');
            unset($kid['_photo']);
            if ($src !== '') {
                $moved = self::moveStored($src, $photoDir . '/' . $code . '-enfant-' . $n);
                if ($moved !== '') {
                    $kid['photo'] = self::publicUrl($moved);
                }
            }
            $kidSaved[] = $kid;
        }

        $token = bin2hex(random_bytes(16));
        $when = (new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa')))->format('d/m/Y H:i');
        $type = (string) ($_POST['type_participation'] ?? 'individuel');
        $labels = [
            'individuel' => 'Individuel',
            'couple' => 'En couple',
            'famille' => 'En famille',
            'enfants_uniquement' => 'Avec les enfants uniquement',
        ];
        $typeLabel = $labels[$type] ?? 'Individuel';
        $prenom = self::prenom($nom);
        $revenu = trim((string) ($_POST['Revenu'] ?? ''));
        if (($_POST['Revenu_Autre'] ?? '') !== '' && $revenu === 'Autre') {
            $revenu = trim((string) $_POST['Revenu_Autre']);
        }
        $payload = [
            'nom_complet' => $nom,
            'date_candidature' => $when,
            'email' => $email,
            'telephone' => $tel,
            'dial' => trim((string) ($_POST['dial'] ?? '')),
            'dial_iso' => strtoupper(trim((string) ($_POST['dial_iso'] ?? ''))),
            'naissance' => self::frDate($naissance),
            'sexe' => trim((string) ($_POST['Sexe'] ?? '')),
            'etat_civil' => trim((string) ($_POST['Etat_Civil'] ?? '')),
            'etudes' => trim((string) ($_POST['Niveau_Etudes'] ?? '')),
            'profession' => trim((string) ($_POST['Profession'] ?? '')),
            'travail' => trim((string) ($_POST['Travail'] ?? '')),
            'revenu' => $revenu,
            'voyage' => trim((string) ($_POST['Deja_Voyage'] ?? '')),
            'pays' => trim((string) ($_POST['Pays_Visites'] ?? '')),
            'passeport' => trim((string) ($_POST['A_Passeport'] ?? '')),
            'passeport_numero' => trim((string) ($_POST['Numero_Passeport'] ?? '')),
            'type' => $type,
            'type_label' => $typeLabel,
            'conjoint' => $conjoint,
            'enfants' => $kidSaved,
        ];
        $checkUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
        $photoUrl = $photoPath !== '' ? ('https://paisiblefly.com/checking?code=' . rawurlencode($code) . '&photo=1') : '';
        $submitted = new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa'));
        $draw = self::draw($payload);
        $agent = strtoupper(trim((string) ($_POST['agent_code'] ?? '')));
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
            $agent = '';
        }
        $fromWork = $agent !== '' && (string) ($_POST['from_work'] ?? '') === '1';
        $row = [
            'code' => $code,
            'status' => 'en_attente',
            'created_at' => $submitted->format('c'),
            'date_soumission' => $submitted->format('c'),
            'pays_attribue' => $draw,
            'agent_code' => $agent,
            'from_work' => $fromWork,
            'decision_envoyee' => false,
            'frais_participation_paye' => $paidFee,
            'preuve_paiement' => $proofPath,
            'token' => $token,
            'nom' => $nom,
            'photo' => $photoUrl,
            'photo_file' => $photoPath,
            'payload' => $payload,
        ];
        $pdfFile = self::writePdf($row, $photoPath, $checkUrl);
        $row['pdf'] = $pdfFile !== '' ? basename($pdfFile) : '';
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false || file_put_contents(self::jsonPath($code), $json, LOCK_EX) === false) {
            throw new RuntimeException('Enregistrement du dossier impossible.');
        }
        self::rememberContact($nom, $email, $tel, $code);
        if ($agent !== '' && is_file(__DIR__ . '/PfWorkNotif.php')) {
            require_once __DIR__ . '/PfWorkNotif.php';
            PfWorkNotif::pushForm($agent, $code, !$fromWork);
        }

        $pdfUrl = 'https://paisiblefly.com/tombola-visa/?pdf=' . rawurlencode($code) . '&t=' . rawurlencode($token);
        $mailCandidat = self::mailCandidat($email, $prenom, $nom, $code, $checkUrl, $pdfFile);
        $mailAgence = self::mailAgence($row, $checkUrl);
        $waReceipt = false;
        try {
            $waReceipt = self::sendReceipt($row);
        } catch (Throwable $e) {
            $waReceipt = false;
        }

        return [
            'ok' => true,
            'code' => $code,
            'token' => $token,
            'prenom' => $prenom,
            'pdf' => '/tombola-visa/?pdf=' . rawurlencode($code) . '&t=' . rawurlencode($token),
            'pdf_url' => $pdfUrl,
            'mail_candidat' => $mailCandidat,
            'mail_agence' => $mailAgence,
            'whatsapp' => $waReceipt,
        ];
    }

    /** @param array<string,mixed> $row */
    private static function writePdf(array $row, string $photoPath, string $checkUrl): string
    {
        $pdfLib = __DIR__ . '/PfJobsPdf.php';
        if (!is_file($pdfLib)) {
            return '';
        }
        require_once $pdfLib;
        if (!class_exists('PfJobsPdf', false)) {
            return '';
        }
        $p = is_array($row['payload'] ?? null) ? $row['payload'] : [];
        $cj = is_array($p['conjoint'] ?? null) ? $p['conjoint'] : [];
        $kids = is_array($p['enfants'] ?? null) ? $p['enfants'] : [];
        $kidLine = [];
        foreach ($kids as $kid) {
            if (!is_array($kid)) {
                continue;
            }
            $bit = trim((string) ($kid['nom'] ?? ''));
            if ($bit === '') {
                continue;
            }
            $dn = trim((string) ($kid['naissance'] ?? ''));
            $kidLine[] = $bit . ($dn !== '' ? ' (' . $dn . ')' : '');
        }
        $cjLine = trim((string) ($cj['nom'] ?? ''));
        if ($cjLine !== '' && !empty($cj['naissance'])) {
            $cjLine .= ' (' . $cj['naissance'] . ')';
        }
        $rows = [
            ['Inscription', (string) ($p['date_candidature'] ?? '')],
            ['Participation', (string) ($p['type_label'] ?? '')],
            ['Nom complet', (string) ($p['nom_complet'] ?? '')],
            ['E-mail', (string) ($p['email'] ?? '')],
            ['Telephone', (string) ($p['telephone'] ?? '')],
            ['Date de naissance', (string) ($p['naissance'] ?? '')],
            ['Sexe', (string) ($p['sexe'] ?? '')],
            ['Etat civil', (string) ($p['etat_civil'] ?? '')],
            ['Niveau d\'etudes', (string) ($p['etudes'] ?? '')],
            ['Profession', (string) ($p['profession'] ?? '')],
            ['Travail', (string) ($p['travail'] ?? '')],
            ['Revenu', (string) ($p['revenu'] ?? '')],
            ['Passeport', trim((string) ($p['passeport'] ?? '') . ' ' . (string) ($p['passeport_numero'] ?? ''))],
            ['Voyage', trim((string) ($p['voyage'] ?? '') . (($p['pays'] ?? '') !== '' ? ' — ' . $p['pays'] : ''))],
            ['Conjoint', $cjLine],
        ];
        if ($kidLine) {
            $rows[] = ['Enfants', implode(', ', $kidLine)];
        }
        $rows = array_values(array_filter($rows, static function (array $r): bool {
            return trim((string) ($r[1] ?? '')) !== '';
        }));
        try {
            $bin = PfJobsPdf::build($rows, (string) $row['code'], $checkUrl, 'Tombola Visa - 2eme edition 2027', $photoPath);
        } catch (Throwable $e) {
            return '';
        }
        if ($bin === '') {
            return '';
        }
        $path = self::pdfPath((string) $row['code']);
        $folder = dirname($path);
        if (!is_dir($folder)) {
            @mkdir($folder, 0755, true);
        }
        if (file_put_contents($path, $bin, LOCK_EX) === false) {
            return '';
        }
        return $path;
    }

    /**
     * Tirage à chances égales à l’inscription. Les dix pays sont ouverts à tous.
     * @param array<string,mixed> $payload
     */
    private static function draw(array $payload): string
    {
        $countries = self::eligibleCountries($payload);
        $n = count($countries);
        if ($n < 1) {
            return '';
        }
        return $countries[random_int(1, $n) - 1];
    }

    /** @return array<string,int> */
    private static function countryWeights(): array
    {
        $weights = [];
        foreach ([
            'Suisse',
            'Égypte',
            'Algérie',
            'Russie',
            'Maroc',
            'Corée du Sud',
            'Brésil',
            'Dubaï',
            'Turquie',
            'Canada',
        ] as $name) {
            $weights[$name] = 1;
        }
        return $weights;
    }

    /**
     * Aucune condition. Passeport et voyage ne ferment aucun pays.
     * @param array<string,mixed> $payload
     * @return list<string>
     */
    private static function eligibleCountries(array $payload): array
    {
        unset($payload);
        return array_keys(self::countryWeights());
    }

    private static function isOui(string $value): bool
    {
        $value = self::fold($value);
        return $value === 'oui' || $value === 'yes' || $value === '1';
    }

    /** @return array{sent:int,waiting:int,skipped:int,items:list<array<string,mixed>>} */
    public static function runDue(int $limit = 40): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa'));
        $sent = 0;
        $waiting = 0;
        $skipped = 0;
        $items = [];
        $files = glob(self::baseDir() . '/TV-*.json') ?: [];
        foreach ($files as $file) {
            if ($sent + $skipped >= $limit) {
                break;
            }
            $raw = @file_get_contents($file);
            $row = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($row) || !array_key_exists('pays_attribue', $row)) {
                continue;
            }
            if (!empty($row['decision_envoyee'])) {
                if (($row['status'] ?? '') === 'selectionne' && empty($row['sms_envoye']) && self::smsSelection($row)) {
                    $row['sms_envoye'] = true;
                    self::save($row);
                }
                continue;
            }
            $at = self::submittedAt($row);
            if (!$at instanceof DateTimeImmutable) {
                $skipped++;
                continue;
            }
            if ($at->modify('+24 hours') > $now) {
                $waiting++;
                continue;
            }
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            $country = trim((string) ($row['pays_attribue'] ?? ''));
            if ($country === '') {
                $row['status'] = 'non_selectionne';
                $row['decision_envoyee'] = true;
                $row['decision_at'] = $now->format('c');
                self::save($row);
                $skipped++;
                $items[] = ['code' => $code, 'status' => 'non_selectionne'];
                continue;
            }
            $mailOk = !empty($row['mail_envoye']) || !empty($row['decision_envoyee']);
            if (!$mailOk) {
                $mailOk = self::mailSelection($row);
            }
            $smsOk = !empty($row['sms_envoye']);
            if (!$smsOk) {
                $smsOk = self::smsSelection($row);
            }
            if (!$mailOk && !$smsOk) {
                $items[] = ['code' => $code, 'status' => 'en_attente', 'mail' => false, 'sms' => false];
                continue;
            }
            if ($mailOk) {
                $row['status'] = 'selectionne';
                $row['mail_envoye'] = true;
                $row['decision_envoyee'] = true;
                if (trim((string) ($row['decision_at'] ?? '')) === '') {
                    $row['decision_at'] = $now->format('c');
                }
            }
            $row['sms_envoye'] = $smsOk;
            self::save($row);
            if ($mailOk && $smsOk) {
                $sent++;
            }
            $items[] = ['code' => $code, 'status' => $mailOk && $smsOk ? 'selectionne' : 'en_attente', 'mail' => $mailOk, 'sms' => $smsOk];
        }
        return ['sent' => $sent, 'waiting' => $waiting, 'skipped' => $skipped, 'items' => $items];
    }

    /** Lance les mails et SMS arrivés à 24 h, sans attendre un cron séparé. */
    public static function tick(): void
    {
        try {
            self::syncContactsOnce();
        } catch (Throwable $e) {
        }
        $dir = self::baseDir();
        if (!is_dir($dir)) {
            return;
        }
        $lock = $dir . '/.decision-lock';
        $now = time();
        $last = is_file($lock) ? (int) @file_get_contents($lock) : 0;
        if ($last > 0 && ($now - $last) < 120) {
            return;
        }
        @file_put_contents($lock, (string) $now);
        register_shutdown_function(static function (): void {
            try {
                self::runDue(20);
            } catch (Throwable $e) {
            }
        });
    }

    /**
     * E-mails et téléphones des dossiers TV déjà enregistrés, sans doublon.
     *
     * @return array{emails:list<array<string,string>>,phones:list<array<string,string>>}
     */
    public static function contactsFromDir(string $dir): array
    {
        $emails = [];
        $seenMail = [];
        $phones = [];
        $seenPhone = [];
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if ($dir === '' || !is_dir($dir)) {
            return ['emails' => [], 'phones' => []];
        }
        foreach (glob($dir . '/TV-*.json') ?: [] as $file) {
            $row = json_decode((string) @file_get_contents($file), true);
            if (!is_array($row)) {
                continue;
            }
            $payload = is_array($row['payload'] ?? null) ? $row['payload'] : [];
            $email = strtolower(trim((string) ($payload['email'] ?? '')));
            $nom = trim((string) ($payload['nom_complet'] ?? ($row['nom'] ?? '')));
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            $tel = trim((string) ($payload['telephone'] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !isset($seenMail[$email])) {
                $seenMail[$email] = true;
                $prenom = self::prenom($nom);
                $short = function_exists('mb_strlen') ? mb_strlen($prenom) < 2 : strlen($prenom) < 2;
                if ($prenom === '' || $short) {
                    $prenom = 'Client';
                }
                $emails[] = [
                    'prenom' => $prenom,
                    'email' => $email,
                    'nom' => $nom,
                    'source' => 'tombola-visa',
                ];
            }
            $phoneKey = preg_replace('/\D+/', '', $tel) ?? '';
            if ($phoneKey !== '' && !isset($seenPhone[$phoneKey])) {
                $seenPhone[$phoneKey] = true;
                $phones[] = [
                    'nom' => $nom !== '' ? $nom : 'Sans nom',
                    'telephone' => $tel,
                    'code' => $code,
                    'source' => 'Tombola Visa',
                ];
            }
        }
        return ['emails' => $emails, 'phones' => $phones];
    }

    /**
     * Place les dossiers déjà enregistrés dans la newsletter et dans SMS Infobip.
     *
     * @return array{newsletter:array<string,mixed>,sms:array<string,mixed>}
     */
    public static function syncContacts(): array
    {
        $pack = self::contactsFromDir(self::baseDir());
        $mail = ['ok' => true, 'added' => 0, 'duplicates' => 0, 'skipped_bad' => 0];
        $sms = ['success' => true, 'added' => 0, 'skipped' => 0];
        if ($pack['emails'] !== []) {
            $lib = __DIR__ . '/PfNewsletter.php';
            if (is_file($lib)) {
                require_once $lib;
                if (class_exists('PfNewsletter', false)) {
                    $mail = PfNewsletter::importContacts($pack['emails'], 'tombola-visa');
                }
            }
        }
        if ($pack['phones'] !== []) {
            $lib = __DIR__ . '/PfSmsBlocContacts.php';
            if (is_file($lib)) {
                require_once $lib;
                if (class_exists('PfSmsBlocContacts', false)) {
                    $sms = PfSmsBlocContacts::addStoredContacts($pack['phones']);
                }
            }
        }
        return ['newsletter' => $mail, 'sms' => $sms];
    }

    /** Une seule passe sur les dossiers déjà là. Les suivantes passent par l’inscription. */
    public static function syncContactsOnce(): array
    {
        $dir = self::baseDir();
        if (!is_dir($dir)) {
            return ['skipped' => true];
        }
        $stamp = $dir . '/.contacts-sync';
        if (is_file($stamp)) {
            return ['skipped' => true];
        }
        $out = self::syncContacts();
        $mailOk = !array_key_exists('ok', $out['newsletter']) || $out['newsletter']['ok'] === true;
        $smsOk = !array_key_exists('success', $out['sms']) || $out['sms']['success'] === true;
        if ($mailOk && $smsOk) {
            @file_put_contents($stamp, date('c'));
        }
        return $out;
    }

    private static function rememberContact(string $nom, string $email, string $tel, string $code): void
    {
        try {
            $lib = __DIR__ . '/PfNewsletter.php';
            if (is_file($lib)) {
                require_once $lib;
                if (class_exists('PfNewsletter', false)) {
                    $prenom = self::prenom($nom);
                    $short = function_exists('mb_strlen') ? mb_strlen($prenom) < 2 : strlen($prenom) < 2;
                    if ($prenom === '' || $short) {
                        $prenom = 'Client';
                    }
                    PfNewsletter::subscribe($prenom, $email, '', 'tombola-visa');
                }
            }
        } catch (Throwable $e) {
        }
        try {
            $lib = __DIR__ . '/PfSmsBlocContacts.php';
            if (is_file($lib)) {
                require_once $lib;
                if (class_exists('PfSmsBlocContacts', false)) {
                    PfSmsBlocContacts::captureContact($nom, $tel, $code, 'Tombola Visa');
                }
            }
        } catch (Throwable $e) {
        }
    }

    /** @param array<string,mixed> $row */
    private static function submittedAt(array $row): ?DateTimeImmutable
    {
        $raw = trim((string) ($row['date_soumission'] ?? $row['created_at'] ?? ''));
        if ($raw === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($raw);
        } catch (Throwable $e) {
            return null;
        }
    }

    /** @param array<string,mixed> $row */
    private static function save(array $row): void
    {
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            return;
        }
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }
        file_put_contents(self::jsonPath($code), $json, LOCK_EX);
    }

    /** @param array<string,mixed> $row */
    /**
     * Envoi manuel (admin) du mail de sélection Tombola.
     *
     * @return array{ok:bool,error:string,code:string,email:string,nom:string}
     */
    public static function sendSelectionMailByCode(string $code): array
    {
        $code = strtoupper(trim($code));
        $out = array('ok' => false, 'error' => '', 'code' => $code, 'email' => '', 'nom' => '');
        if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            $out['error'] = 'Code TV invalide.';
            return $out;
        }
        $row = self::read($code);
        if (!is_array($row)) {
            $out['error'] = 'Dossier introuvable.';
            return $out;
        }
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $out['nom'] = trim((string) ($pl['nom_complet'] ?? $row['nom'] ?? ''));
        $out['email'] = trim((string) ($pl['email'] ?? ''));
        if ($out['email'] === '' || !filter_var($out['email'], FILTER_VALIDATE_EMAIL)) {
            $out['error'] = 'Adresse e-mail manquante ou invalide.';
            return $out;
        }
        if ($out['nom'] === '') {
            $out['error'] = 'Nom du participant manquant.';
            return $out;
        }
        if (!self::mailSelection($row)) {
            $out['error'] = 'Envoi e-mail refusé.';
            return $out;
        }
        $out['ok'] = true;
        return $out;
    }

    private static function mailSelection(array $row): bool
    {
        $p = is_array($row['payload'] ?? null) ? $row['payload'] : [];
        $email = trim((string) ($p['email'] ?? ''));
        $nom = trim((string) ($p['nom_complet'] ?? $row['nom'] ?? ''));
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        if ($email === '' || $nom === '' || $code === '') {
            return false;
        }
        $fee = self::feeLine((string) ($p['type'] ?? ''));
        $rdv = 'https://paisiblefly.com/rendez-vous?code=' . rawurlencode($code);
        if ($nom !== '') {
            $rdv .= '&nom=' . rawurlencode($nom);
        }
        $tel = trim((string) ($p['telephone'] ?? ''));
        if ($tel !== '') {
            $rdv .= '&tel=' . rawurlencode($tel);
        }
        $safeNom = self::h($nom);
        $safeCode = self::h($code);
        $spin = self::waSelectionSpin($nom, $code);
        $safeSpin = self::h($spin);
        $inner = '<p style="margin:0 0 14px;font-size:16px;line-height:1.6;color:#1c2434;">' . nl2br($safeSpin) . '</p>'
            . '<p style="margin:0 0 14px;font-size:15px;line-height:1.55;color:#1c2434;">' . self::h($fee) . '</p>'
            . '<p style="margin:0 0 14px;font-size:15px;line-height:1.55;color:#1c2434;">Imprimez le document PDF joint à ce message, puis prenez rendez-vous via le bouton ci-dessous avant de passer au bureau.</p>'
            . '<p style="margin:0 0 18px;font-size:15px;line-height:1.55;color:#1c2434;"><strong>Vous n’avez que 24 à 48h pour prendre rendez-vous et vous présenter dans nos locaux.</strong></p>'
            . '<p style="margin:8px 0 0;text-align:center;">'
            . '<a class="pf-btn" href="' . self::h($rdv) . '" style="display:inline-block;padding:14px 28px;border-radius:999px;background:linear-gradient(180deg,#1a1f71,#24308f);color:#fff;font-weight:800;text-decoration:none;">Prendre rendez-vous</a>'
            . '</p>'
            . '<p style="margin:16px 0 0;font-size:13px;color:#64748b;">Dossier ' . $safeCode . ' — ' . $safeNom . '</p>';
        $html = self::shell('Candidature retenue', $inner, 'TOMBOLA VISA · 2ème Édition');
        $pdf = self::writeConvocation($row);
        return self::send($email, $nom, 'Candidature TOMBOLA VISA ' . $code, $html, $pdf !== '' && is_file($pdf) ? [$pdf] : []);
    }

    /** Un seul SMS candidat, texte différent à chaque envoi. */
    private static function smsSelection(array $row): bool
    {
        if (!empty($row['sms_envoye'])) {
            return true;
        }
        $p = is_array($row['payload'] ?? null) ? $row['payload'] : [];
        $nom = trim((string) ($p['nom_complet'] ?? $row['nom'] ?? ''));
        $tel = trim((string) ($p['telephone'] ?? ''));
        $prenom = self::prenom($nom);
        if ($prenom === '' || $tel === '') {
            return false;
        }
        $file = __DIR__ . '/PfInfobip.php';
        if (!is_file($file)) {
            return false;
        }
        require_once $file;
        if (!class_exists('PfInfobip', false)) {
            return false;
        }
        $to = self::smsPhone($tel);
        if ($to === '') {
            return false;
        }
        $variant = abs(crc32($prenom . '|' . (string) ($row['code'] ?? ''))) % 4;
        try {
            $res = PfInfobip::sendSms($to, self::smsText($prenom, $variant));
        } catch (Throwable $e) {
            return false;
        }
        return is_array($res) && !empty($res['success']);
    }

    private static function smsText(string $prenom, int $variant): string
    {
        $lines = [
            $prenom . ', felicitation : vous etes retenu(e) pour le jeu concours Tombola Visa, 2e edition. Imprimez le PDF recu dans votre e-mail et passez au bureau dans les 24 h.',
            'Bonne nouvelle ' . $prenom . '. Votre place au jeu concours Tombola Visa 2e edition est confirmee. Pensez a imprimer le document PDF envoye par mail, puis presente-vous au bureau avant 24 heures.',
            $prenom . ', le jeu concours Tombola Visa 2e edition vous selectionne. Le PDF se trouve dans votre boite mail : imprimez-le et venez au bureau sous 24 h.',
            'Bravo ' . $prenom . '. Vous figurez parmi les personnes retenues au jeu concours Tombola Visa, deuxieme edition. Imprimez le PDF de votre message mail et rendez-vous au bureau d ici 24 h.',
        ];
        return $lines[$variant] ?? $lines[0];
    }

    private static function smsPhone(string $raw): string
    {
        return self::waPhone($raw);
    }

    /**
     * Numéro WhatsApp avec son indicatif.
     * Un +1, +33 ou autre indicatif déjà choisi n’est pas remplacé par +243.
     */
    public static function waPhone(string $raw, string $dial = '', string $iso = ''): string
    {
        $d = preg_replace('/\D+/', '', $raw) ?? '';
        if ($d === '') {
            return '';
        }
        if (strpos($d, '00') === 0) {
            $d = substr($d, 2);
        }
        /* Déjà complet dans le dossier admin, ex. +17026021720. Ne pas recoller l’indicatif. */
        if (self::completeIntl($d)) {
            return $d;
        }
        $dialDigits = preg_replace('/\D+/', '', $dial) ?? '';
        if ($dialDigits !== '') {
            if (!class_exists('PfDialCodes', false) && is_file(__DIR__ . '/PfDialCodes.php')) {
                require_once __DIR__ . '/PfDialCodes.php';
            }
            if (class_exists('PfDialCodes', false)) {
                $joined = PfDialCodes::e164($d, $dialDigits, $iso);
                if ($joined !== '') {
                    return $joined;
                }
            }
            $national = $d;
            if (strpos($national, $dialDigits) === 0) {
                $rest = substr($national, strlen($dialDigits));
                if (strlen($rest) >= 8) {
                    $national = $rest;
                }
            }
            $national = ltrim($national, '0');
            $full = $dialDigits . $national;
            if ($national !== '' && strlen($full) >= 8 && strlen($full) <= 15) {
                return $full;
            }
        }
        $known = self::splitKnownDial($d);
        if ($known !== null) {
            return $known['dial'] . $known['national'];
        }
        if (preg_match('/^0(\d{9})$/', $d, $m)) {
            return '243' . $m[1];
        }
        if (strlen($d) === 9) {
            return '243' . $d;
        }
        if (strlen($d) >= 8 && strlen($d) <= 15) {
            return $d;
        }
        return '';
    }

    /** 11 à 15 chiffres : numéro déjà international (USA 1702…, RDC 243…, France 33…). */
    private static function completeIntl(string $digits): bool
    {
        $n = strlen($digits);
        if ($n < 11 || $n > 15) {
            return false;
        }
        if (strpos($digits, '243') === 0) {
            return $n === 12;
        }
        return true;
    }

    /**
     * @return array{dial:string,national:string}|null
     */
    private static function splitKnownDial(string $digits): ?array
    {
        if ($digits === '') {
            return null;
        }
        if (!class_exists('PfDialCodes', false) && is_file(__DIR__ . '/PfDialCodes.php')) {
            require_once __DIR__ . '/PfDialCodes.php';
        }
        if (!class_exists('PfDialCodes', false)) {
            return null;
        }
        $rows = PfDialCodes::all();
        usort($rows, static function (array $a, array $b): int {
            $da = strlen(preg_replace('/\D+/', '', (string) ($a['dial'] ?? '')) ?? '');
            $db = strlen(preg_replace('/\D+/', '', (string) ($b['dial'] ?? '')) ?? '');
            return $db <=> $da;
        });
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $dial = preg_replace('/\D+/', '', (string) ($row['dial'] ?? '')) ?? '';
            if ($dial === '' || strpos($digits, $dial) !== 0) {
                continue;
            }
            $rest = substr($digits, strlen($dial));
            $rule = PfDialCodes::national((string) ($row['iso'] ?? ''));
            $min = (int) ($rule['min'] ?? 8);
            $max = (int) ($rule['max'] ?? 12);
            $trunk = (string) ($rule['trunk'] ?? '');
            $cmp = !empty($rule['drop0']) ? ltrim($rest, '0') : $rest;
            $len = strlen($cmp);
            $trunkLen = ($trunk !== '' && strpos($rest, $trunk) === 0) ? strlen(substr($rest, strlen($trunk))) : -1;
            if (!(($len >= $min && $len <= $max) || ($trunkLen >= $min && $trunkLen <= $max))) {
                continue;
            }
            if ($trunk !== '' && strpos($cmp, $trunk) !== 0) {
                $cmp = $trunk . $cmp;
            }
            if ($cmp === '') {
                continue;
            }
            return array('dial' => $dial, 'national' => $cmp);
        }
        return null;
    }

    /** @param array<string,mixed> $row */
    private static function dialOf(array $row): string
    {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        return trim((string) ($pl['dial'] ?? $row['dial'] ?? ''));
    }

    /** @param array<string,mixed> $row */
    private static function dialIsoOf(array $row): string
    {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        return strtoupper(trim((string) ($pl['dial_iso'] ?? $row['dial_iso'] ?? '')));
    }

    /**
     * Message WhatsApp gagnant Tombola (variations FR) + URL CTA RDV.
     *
     * @return array{text:string,rdv_url:string,phone:string,nom:string,code:string}
     */
    public static function waSelectionPayload(string $code, string $nom = '', string $tel = ''): array
    {
        $code = strtoupper(trim($code));
        $nom = trim($nom);
        $tel = trim($tel);
        if ($nom === '' || $tel === '') {
            $row = self::read($code);
            if (is_array($row)) {
                $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
                if ($nom === '') {
                    $nom = trim((string) ($pl['nom_complet'] ?? $row['nom'] ?? ''));
                }
                if ($tel === '') {
                    $tel = trim((string) ($pl['telephone'] ?? ''));
                }
            }
        }
        $phone = self::waPhone($tel, is_array($row ?? null) ? self::dialOf($row) : '', is_array($row ?? null) ? self::dialIsoOf($row) : '');
        $rdv = 'https://paisiblefly.com/rendez-vous?code=' . rawurlencode($code);
        if ($nom !== '') {
            $rdv .= '&nom=' . rawurlencode($nom);
        }
        if ($tel !== '') {
            $rdv .= '&tel=' . rawurlencode($tel);
        }
        return array(
            'text' => self::waSelectionSpin($nom !== '' ? $nom : 'client(e)', $code),
            'rdv_url' => $rdv,
            'phone' => $phone,
            'nom' => $nom,
            'code' => $code,
        );
    }

    /** Variations FR soignées (même sens) pour anti-spam Meta. */
    public static function waSelectionSpin(string $nom, string $code): string
    {
        $code = strtoupper(trim($code));
        $nom = trim($nom);
        if ($nom === '') {
            $nom = 'client(e)';
        }
        $seed = abs(crc32($code . '|' . $nom . '|' . date('Y-m-d')));
        $greet = array(
            'Bonjour cher(e) client(e) ' . $nom . ',',
            'Toutes nos félicitations ' . $nom . ',',
            'Cher(e) candidat(e) ' . $nom . ',',
            'Bonjour ' . $nom . ',',
            'Félicitations ' . $nom . ',',
        );
        $annonce = array(
            'votre candidature ' . $code . ' a été retenue et vous êtes sélectionné(e) parmi les gagnants du Jeu Concours Tombola Visa 2ème Édition.',
            'nous avons le plaisir de vous informer que votre dossier ' . $code . ' est sélectionné parmi les gagnants du Jeu Concours Tombola Visa 2ème Édition.',
            'votre participation sous le numéro ' . $code . ' fait partie des gagnants du Jeu Concours Tombola Visa 2ème Édition.',
            'votre dossier ' . $code . ' a été retenu : vous figurez parmi les gagnants du Jeu Concours Tombola Visa 2ème Édition.',
            'bonne nouvelle concernant ' . $code . ' : vous êtes sélectionné(e) au Jeu Concours Tombola Visa 2ème Édition.',
        );
        $cta = array(
            'Veuillez prendre rendez-vous via le bouton ci-dessous pour passer au bureau et savoir comment commencer vos démarches, car vous n’avez que 24 à 48h pour passer dans nos locaux, sans oublier de télécharger le document PDF envoyé sur votre adresse e-mail.',
            'Merci de réserver un créneau avec le bouton ci-dessous afin de vous présenter au bureau : vous disposez de 24 à 48h. Pensez aussi à télécharger le PDF reçu par e-mail.',
            'Utilisez le bouton ci-dessous pour prendre rendez-vous au bureau et démarrer vos démarches sous 24 à 48h. Le document PDF vous a déjà été envoyé par e-mail.',
            'Prenez rendez-vous dès maintenant via le bouton ci-dessous (délai 24 à 48h pour venir au bureau) et consultez le PDF transmis sur votre adresse e-mail.',
            'Cliquez sur le bouton ci-dessous pour fixer votre passage au bureau dans les 24 à 48h, et n’oubliez pas le PDF déjà envoyé par e-mail.',
        );
        $g = $greet[$seed % count($greet)];
        $a = $annonce[intdiv($seed, 7) % count($annonce)];
        $c = $cta[intdiv($seed, 13) % count($cta)];
        return $g . ' ' . $a . ' ' . $c;
    }

    /** Frais de fiche affichés dans le WhatsApp de sélection. */
    public static function ficheFeeLabel(string $type, string $label = ''): string
    {
        $blob = strtolower(trim($type) . ' ' . trim($label));
        if (strpos($blob, 'couple') !== false) {
            return '20 $';
        }
        if (strpos($blob, 'famille') !== false || strpos($blob, 'enfant') !== false) {
            return '30 $';
        }
        return '10 $';
    }

    /** Pause aléatoire entre deux envois WhatsApp du même passage cron. */
    public static function waThrottleMicros(): int
    {
        return random_int(800000, 2500000);
    }

    /**
     * Texte WhatsApp (variantes) : mêmes faits, tournures différentes.
     */
    public static function waSelectionNotice(string $nom, string $code, string $amount): string
    {
        $code = strtoupper(trim($code));
        $nom = trim($nom);
        $upper = function_exists('mb_strtoupper') ? mb_strtoupper($nom, 'UTF-8') : strtoupper($nom);
        if ($upper === '') {
            $upper = 'CANDIDAT(E)';
        }
        $amount = trim($amount) !== '' ? trim($amount) : '10 $';
        $pick = static function (array $lines): string {
            return $lines[random_int(0, count($lines) - 1)];
        };
        $greet = $pick(array(
            'Félicitations très cher(e) candidat(e) *' . $upper . '*,',
            'Bravo, très cher(e) candidat(e) *' . $upper . '*,',
            'Toutes nos félicitations, très cher(e) candidat(e) *' . $upper . '*,',
            'Cher(e) candidat(e) *' . $upper . '*, félicitations :',
        ));
        $sel = $pick(array(
            'vous êtes sélectionné(e) au concours Tombola Visa 2ème Édition.',
            'votre dossier est retenu : vous êtes sélectionné(e) au concours Tombola Visa 2ème Édition.',
            'nous confirmons que vous êtes sélectionné(e) au concours Tombola Visa 2ème Édition.',
        ));
        $office = $pick(array(
            'Veuillez passer au bureau pour savoir comment procéder aux démarches de votre voyage.',
            'Merci de vous présenter au bureau afin de savoir comment procéder aux démarches de votre voyage.',
            'Passez au bureau pour connaître la suite des démarches de votre voyage.',
        ));
        $bring = $pick(array(
            'Vous devez passer au bureau avec :',
            'Présentez-vous au bureau avec :',
            'Lors de votre passage au bureau, apportez :',
        ));
        $pdf = $pick(array(
            'Le document PDF de la décision finale qui se trouve sur votre adresse e-mail',
            'Le PDF de la décision finale, disponible sur votre adresse e-mail',
        ));
        $fiche = $pick(array(
            'Les frais de fiche qui s\'élèvent à *' . $amount . '*',
            'Les frais de fiche, d\'un montant de *' . $amount . '*',
        ));
        $part = $pick(array(
            'Les frais de participation de *5 000 FC*.',
            'Les frais de participation, d\'un montant de *5 000 FC*.',
        ));
        $note = $pick(array(
            "À noter :\nVeuillez noter que vous avez seulement *2 à 3 jours* pour passer au bureau ; après cette durée, votre candidature sera annulée.",
            "Important :\nVous disposez seulement de *2 à 3 jours* pour passer au bureau. Passé ce délai, votre candidature sera annulée.",
            "À retenir :\nLe passage au bureau doit se faire dans *2 à 3 jours* seulement ; ensuite, votre candidature sera annulée.",
        ));
        $codeLine = $pick(array(
            'Au cas où vous ne retrouvez pas le document PDF sur votre mail, veuillez venir avec ce code : *' . $code . '*.',
            'Si le document PDF n\'est pas dans votre e-mail, venez avec ce code : *' . $code . '*.',
            'En l\'absence du PDF dans votre boîte mail, présentez ce code : *' . $code . '*.',
        ));
        $click = $pick(array(
            'Veuillez cliquer sur ce bouton pour prendre rendez-vous :',
            'Cliquez sur le bouton ci-dessous pour prendre rendez-vous :',
            'Appuyez sur le bouton pour prendre rendez-vous :',
        ));
        return "*Jeu Concours TOMBOLA VISA*\n\n"
            . $greet . ' ' . $sel . ' ' . $office . "\n\n"
            . $bring . "\n"
            . '- ' . $pdf . " ;\n"
            . '- ' . $fiche . " ;\n"
            . '- ' . $part . "\n\n"
            . $note . "\n"
            . $codeLine . "\n\n"
            . $click;
    }

    /**
     * Bloc prêt à envoyer (texte, URL, photo, téléphone). N’appelle pas Meta.
     *
     * @param array<string,mixed> $row
     * @return array{phone:string,body:string,url:string,image:string,amount:string,nom:string,code:string}
     */
    public static function selectionNotice(array $row): array
    {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        $nom = trim((string) ($pl['nom_complet'] ?? $row['nom'] ?? ''));
        $type = (string) ($pl['type'] ?? '');
        $typeLabel = (string) ($pl['type_label'] ?? '');
        $amount = self::ficheFeeLabel($type, $typeLabel);
        $phone = self::waPhone((string) ($pl['telephone'] ?? $row['telephone'] ?? ''), self::dialOf($row), self::dialIsoOf($row));
        $url = 'https://paisiblefly.com/rendez-vous?' . http_build_query(array(
            'nom' => $nom,
            'but' => 'Tombola Visa',
            'code' => $code,
        ));
        $image = trim((string) ($row['photo'] ?? ''));
        if ($image === '' && preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            $image = 'https://paisiblefly.com/checking?code=' . rawurlencode($code) . '&photo=1';
        }
        return array(
            'phone' => $phone,
            'dial' => self::dialOf($row),
            'dial_iso' => self::dialIsoOf($row),
            'body' => self::waSelectionNotice($nom, $code, $amount),
            'url' => $url,
            'image' => $image,
            'amount' => $amount,
            'nom' => $nom,
            'code' => $code,
        );
    }

    /**
     * sent | wait | skip | retry_later | ready
     *
     * @param array<string,mixed> $row
     */
    public static function whatsAppDue(array $row, ?DateTimeImmutable $now = null): string
    {
        $now = $now ?: new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa'));
        if (!empty($row['wa_selection_ok'])) {
            return 'sent';
        }
        $status = strtolower(trim((string) ($row['status'] ?? '')));
        if (in_array($status, array('non_selectionne', 'annule', 'annulee', 'refuse', 'refusee'), true)) {
            return 'skip';
        }
        $at = self::submittedAt($row);
        if (!$at instanceof DateTimeImmutable) {
            return 'skip';
        }
        if ($at->modify('+24 hours') > $now) {
            return 'wait';
        }
        $try = trim((string) ($row['wa_selection_try_at'] ?? ''));
        if ($try !== '') {
            try {
                $tried = new DateTimeImmutable($try);
                if ($tried->modify('+30 minutes') > $now) {
                    return 'retry_later';
                }
            } catch (Throwable $e) {
            }
        }
        return 'ready';
    }

    /**
     * Envoie l’avis WhatsApp aux dossiers arrivés à 24 h, une seule fois.
     *
     * @return array{sent:int,waiting:int,skipped:int,failed:int,items:list<array<string,mixed>>}
     */
    public static function runWhatsAppDue(int $limit = 12): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa'));
        $sent = 0;
        $waiting = 0;
        $skipped = 0;
        $failed = 0;
        $items = array();
        $queue = array();
        foreach (glob(self::baseDir() . '/TV-*.json') ?: array() as $file) {
            $raw = @file_get_contents($file);
            $row = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($row)) {
                continue;
            }
            $state = self::whatsAppDue($row, $now);
            if ($state === 'wait') {
                $waiting++;
                continue;
            }
            if ($state !== 'ready') {
                $skipped++;
                continue;
            }
            $at = self::submittedAt($row);
            $queue[] = array('row' => $row, 'at' => $at instanceof DateTimeImmutable ? $at->format('c') : '');
        }
        usort($queue, static function (array $a, array $b): int {
            return strcmp((string) $a['at'], (string) $b['at']);
        });
        $calls = 0;
        foreach ($queue as $item) {
            if ($calls >= $limit) {
                break;
            }
            $row = $item['row'];
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
                $skipped++;
                continue;
            }
            if ($calls > 0) {
                usleep(self::waThrottleMicros());
            }
            $calls++;
            $row['wa_selection_try_at'] = $now->format('c');
            $notice = self::selectionNotice($row);
            if ($notice['phone'] === '') {
                $row['wa_selection_error'] = 'numero_absent';
                self::save($row);
                $failed++;
                $items[] = array('code' => $code, 'ok' => false, 'error' => 'numero_absent');
                continue;
            }
            $res = self::deliverSelection($notice);
            if (!empty($res['ok'])) {
                $row['wa_selection_ok'] = true;
                $row['wa_selection_at'] = $now->format('c');
                $row['wa_selection_error'] = '';
                self::save($row);
                $sent++;
                $items[] = array('code' => $code, 'ok' => true);
                continue;
            }
            $err = trim((string) ($res['error'] ?? 'envoi_refuse'));
            $row['wa_selection_error'] = $err !== '' ? $err : 'envoi_refuse';
            self::save($row);
            $failed++;
            $items[] = array('code' => $code, 'ok' => false, 'error' => $row['wa_selection_error']);
        }
        return array('sent' => $sent, 'waiting' => $waiting, 'skipped' => $skipped, 'failed' => $failed, 'items' => $items);
    }

    /** Canal WhatsApp de l’agence. */
    public static function waChannelUrl(): string
    {
        return 'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22';
    }

    /** Monsieur ou Madame, selon le sexe enregistré. */
    public static function civility(string $sexe): string
    {
        $s = strtolower(trim($sexe));
        $s = strtr($s, array('é' => 'e', 'è' => 'e', 'ê' => 'e', 'É' => 'e', 'È' => 'e'));
        if (in_array($s, array('masculin', 'homme', 'm', 'monsieur'), true)) {
            return 'Monsieur';
        }
        if (in_array($s, array('feminin', 'femme', 'f', 'madame'), true)) {
            return 'Madame';
        }
        return 'Madame, Monsieur';
    }

    /** Accusé de réception WhatsApp, tournures différentes, mêmes informations. */
    public static function receiptText(string $civility): string
    {
        $civility = trim($civility) !== '' ? trim($civility) : 'Madame, Monsieur';
        $informed = $civility === 'Madame' ? 'informée' : 'informé';
        $pick = static function (array $lines): string {
            return $lines[random_int(0, count($lines) - 1)];
        };
        $hello = $pick(array(
            'Nos salutations, ' . $civility . '.',
            $civility . ', nos salutations.',
            'Nous vous adressons nos salutations, ' . $civility . '.',
            'Bonjour ' . $civility . '. Nos salutations.',
        ));
        $ok = $pick(array(
            'Votre candidature au Jeu Concours Tombola Visa a été envoyée avec succès.',
            'Nous confirmons que votre candidature au Jeu Concours Tombola Visa a été envoyée avec succès.',
            'Votre candidature au Jeu Concours Tombola Visa vient d’être envoyée avec succès.',
            'C’est confirmé : votre candidature au Jeu Concours Tombola Visa a été envoyée avec succès.',
        ));
        $wait = $pick(array(
            'Nous traitons votre dossier pendant 24 heures et vous aurez une réponse après cette durée.',
            'Votre dossier est traité pendant 24 heures. Vous aurez une réponse après cette durée.',
            'Le traitement de votre dossier dure 24 heures, et une réponse vous sera donnée après cette durée.',
            'Nous examinons votre dossier pendant 24 heures. Vous recevrez une réponse après cette durée.',
        ));
        $thanks = $pick(array(
            'Merci de votre participation et bonne chance.',
            'Nous vous remercions de votre participation et vous souhaitons bonne chance.',
            'Merci pour votre participation. Nous vous souhaitons bonne chance.',
            'Toute l’équipe vous remercie de votre participation et vous souhaite bonne chance.',
        ));
        $channel = $pick(array(
            'Nous vous invitons à suivre notre canal WhatsApp.',
            'Rejoignez notre canal WhatsApp pour suivre nos informations.',
            'Notre canal WhatsApp vous attend : suivez-le pour rester ' . $informed . '.',
            'Pensez à suivre notre canal WhatsApp afin de rester ' . $informed . '.',
        ));
        return $hello . "\n\n"
            . $ok . "\n\n"
            . $wait . "\n\n"
            . $thanks . "\n\n"
            . $channel . "\n\n"
            . 'Team Paisible Fly';
    }

    /**
     * Message d’accusé, sans appel à Meta.
     *
     * @param array<string,mixed> $row
     * @return array{phone:string,body:string,url:string,image:string,button:string}
     */
    public static function receiptNotice(array $row): array
    {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $sexe = (string) ($pl['sexe'] ?? $row['sexe'] ?? '');
        $nom = trim((string) ($pl['nom_complet'] ?? $row['nom'] ?? ''));
        return array(
            'phone' => self::waPhone((string) ($pl['telephone'] ?? $row['telephone'] ?? ''), self::dialOf($row), self::dialIsoOf($row)),
            'dial' => self::dialOf($row),
            'dial_iso' => self::dialIsoOf($row),
            'prenom' => self::prenom($nom),
            'dossier' => strtoupper(trim((string) ($row['code'] ?? ''))),
            'body' => self::receiptText(self::civility($sexe)),
            'url' => self::waChannelUrl(),
            'image' => '',
            'button' => 'Notre canal WhatsApp',
        );
    }

    /** @param array<string,mixed> $row */
    private static function sendReceipt(array $row): bool
    {
        $notice = self::receiptNotice($row);
        $now = new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa'));
        if ($notice['phone'] === '') {
            $row['wa_receipt_error'] = 'numero_absent';
            $row['wa_receipt_try_at'] = $now->format('c');
            self::save($row);
            return false;
        }
        $res = self::deliverSelection($notice);
        if (!empty($res['ok'])) {
            $row['wa_receipt_ok'] = true;
            $row['wa_receipt_at'] = $now->format('c');
            $row['wa_receipt_error'] = '';
            self::save($row);
            return true;
        }
        $err = trim((string) ($res['error'] ?? 'envoi_refuse'));
        $row['wa_receipt_error'] = $err !== '' ? $err : 'envoi_refuse';
        $row['wa_receipt_try_at'] = $now->format('c');
        self::save($row);
        return false;
    }

    /**
     * @param array{phone:string,body:string,url:string,image?:string,button?:string} $notice
     * @return array{ok:bool,error:string}
     */
    private static function deliverSelection(array $notice): array
    {
        $lib = __DIR__ . '/PfWhatsAppMeta.php';
        if (!is_file($lib)) {
            return array('ok' => false, 'error' => 'whatsapp_absent');
        }
        require_once $lib;
        if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendSelectionNotice')) {
            return array('ok' => false, 'error' => 'whatsapp_absent');
        }
        $res = PfWhatsAppMeta::sendSelectionNotice(
            (string) $notice['phone'],
            (string) $notice['body'],
            (string) $notice['url'],
            (string) ($notice['image'] ?? ''),
            (string) ($notice['button'] ?? 'Prendre rendez-vous'),
            (string) ($notice['dial'] ?? ''),
            (string) ($notice['dial_iso'] ?? ''),
            (string) ($notice['prenom'] ?? ''),
            (string) ($notice['dossier'] ?? '')
        );
        return array(
            'ok' => !empty($res['ok']),
            'error' => (string) ($res['error'] ?? ''),
        );
    }

    /** Lettre de convocation jointe au mail des 24 h. Le pays n’y figure pas. */
    private static function writeConvocation(array $row): string
    {
        if (!self::loadTcpdf()) {
            return '';
        }
        $p = is_array($row['payload'] ?? null) ? $row['payload'] : [];
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        $nom = trim((string) ($p['nom_complet'] ?? $row['nom'] ?? ''));
        $type = (string) ($p['type'] ?? 'individuel');
        if (!preg_match('/^TV-\d{3}-\d{3}$/', $code) || $nom === '') {
            return '';
        }
        $path = self::convocationPath($code);
        $folder = dirname($path);
        if (!is_dir($folder) && !@mkdir($folder, 0755, true)) {
            return '';
        }
        $when = (new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa')))->format('d/m/Y');
        $checkUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
        $qr = self::qrPng($checkUrl, $path);
        $e = static function (string $s): string {
            return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        };
        $fee = self::feeAmount($type);
        $cat = self::categoryLabel($type);
        $part = self::participationCell($row);
        $qrHtml = '';
        if ($qr !== null && is_file($qr)) {
            $qrHtml = '<img src="' . $e(str_replace('\\', '/', $qr)) . '" width="62" height="62" />';
        }
        $logo = self::logoPath();
        $logoHtml = '';
        if ($logo !== null) {
            $logoHtml = '<img src="' . $e(str_replace('\\', '/', $logo)) . '" width="42" height="42" />';
        }
        $html = '<style>table{border-collapse:collapse;} td{vertical-align:middle;}</style>'
            . '<table width="100%" cellpadding="0" cellspacing="0"><tr>'
            . '<td width="12%">' . $logoHtml . '</td>'
            . '<td width="50%"><div style="color:#0b3d6e;font-size:15px;font-weight:bold;">PAISIBLE FLY – AGENCY</div>'
            . '<div style="color:#1e3a8a;font-size:8px;font-weight:bold;">JEU CONCOURS TOMBOLA VISA · 2ÈME ÉDITION</div></td>'
            . '<td width="38%" align="right" style="font-size:8px;color:#334155;line-height:1.45;">'
            . 'Ref. Dossier : <b style="color:#0b3d6e;">' . $e($code) . '</b><br />'
            . 'Date d\'émission : ' . $e($when) . '<br />Validité : <b>24 heures</b></td></tr></table>'
            . '<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:4px;"><tr>'
            . '<td style="background-color:#0b3d6e;height:3px;font-size:1px;"> </td></tr></table>'
            . '<table width="100%" cellpadding="4" cellspacing="0" border="1" style="margin-top:6px;border-color:#c5d4ea;">'
            . '<tr><td width="50%" style="background-color:#f4f7fb;border-color:#c5d4ea;">'
            . '<div style="color:#64748b;font-size:7px;font-weight:bold;">CANDIDAT(E) SÉLECTIONNÉ(E)</div>'
            . '<div style="color:#0f172a;font-size:10px;font-weight:bold;">' . $e($nom) . '</div></td>'
            . '<td width="50%" style="background-color:#f4f7fb;border-color:#c5d4ea;">'
            . '<div style="color:#64748b;font-size:7px;font-weight:bold;">CATÉGORIE DE CANDIDATURE</div>'
            . '<div style="color:#0f172a;font-size:10px;font-weight:bold;">' . $e($cat) . '</div></td></tr></table>'
            . '<table width="100%" cellpadding="4" cellspacing="0" border="1" style="border-color:#c5d4ea;">'
            . '<tr><td width="34%" style="border-color:#c5d4ea;">'
            . '<div style="color:#64748b;font-size:7px;font-weight:bold;">STATUT DU DOSSIER</div>'
            . '<div style="color:#0b3d6e;font-size:8px;font-weight:bold;">ADMIS(E) – CONVOCATION AU BUREAU</div></td>'
            . '<td width="33%" style="border-color:#c5d4ea;">'
            . '<div style="color:#64748b;font-size:7px;font-weight:bold;">FRAIS À PRÉVOIR</div>'
            . '<div style="color:#0f172a;font-size:11px;font-weight:bold;">' . $e($fee) . '</div></td>'
            . '<td width="33%" style="border-color:#c5d4ea;">'
            . '<div style="color:#64748b;font-size:7px;font-weight:bold;">' . $e($part[0]) . '</div>'
            . '<div style="color:#0f172a;font-size:11px;font-weight:bold;">' . $e($part[1]) . '</div></td></tr></table>'
            . '<table width="100%" cellpadding="3" cellspacing="0" style="margin-top:3px;"><tr>'
            . '<td style="background-color:#e8eef8;color:#0b3d6e;font-size:8px;font-weight:bold;">OBJET : Convocation officielle au bureau — Lancement des démarches (TOMBOLA VISA 2ème Edition)</td></tr></table>'
            . '<p style="margin:3px 0 2px;font-size:9px;color:#0f172a;">Cher(e) <b>' . $e($nom) . '</b>,</p>'
            . '<p style="margin:0 0 2px;font-size:8px;line-height:1.28;color:#1e293b;">La direction de <b>Paisible Fly – Agency</b> a le grand plaisir de vous adresser toutes ses félicitations. À l\'issue de l\'étude et de la sélection officielle des candidatures du <b>Jeu Concours TOMBOLA VISA – 2ème Edition</b>, votre dossier portant la référence <b>' . $e($code) . '</b> a été retenu.</p>'
            . '<p style="margin:0 0 2px;font-size:8px;line-height:1.28;color:#1e293b;">Par la présente lettre officielle, nous vous invitons à vous rendre physiquement à notre bureau afin d\'entamer immédiatement la procédure administrative liée à votre sélection.</p>'
            . '<table width="100%" cellpadding="3" cellspacing="0"><tr><td style="background-color:#0b3d6e;color:#ffffff;font-size:8px;font-weight:bold;">INFORMATIONS ESSENTIELLES &amp; MODALITÉS DE PASSAGE</td></tr></table>'
            . '<p style="margin:3px 0 2px;font-size:8px;line-height:1.28;color:#1e293b;"><b style="color:#0b3d6e;">Révélation officielle de votre destination :</b> Conformément au règlement de la Tombola Visa, votre pays de destination n\'est pas communiqué à distance. Une fois sur place à notre bureau, vous recevrez personnellement votre affiche officielle mentionnant le pays pour lequel vous avez été sélectionné(e).</p>'
            . '<p style="margin:0 0 2px;font-size:8px;line-height:1.28;color:#1e293b;"><b style="color:#0b3d6e;">Délai impératif de 24 heures :</b> Vous disposez uniquement de <b>24 heures</b> à compter de la réception de votre notification pour prendre rendez-vous et vous présenter au bureau. Passé ce délai, votre place pourra être réattribuée.</p>'
            . '<p style="margin:0 0 2px;font-size:8px;line-height:1.28;color:#1e293b;"><b style="color:#0b3d6e;">Frais de dossier :</b> Veuillez vous munir de la somme de <b>' . $e($fee) . '</b> correspondant à votre profil d\'inscription lors de votre passage.</p>'
            . '<p style="margin:0 0 2px;font-size:8px;line-height:1.28;color:#1e293b;"><b style="color:#0b3d6e;">Pièce obligatoire :</b> Veuillez imprimer la présente lettre de convocation et la présenter à l\'accueil de votre arrivée, accompagnée d\'une pièce d\'identité valide.</p>'
            . '<p style="margin:0 0 2px;font-size:8px;line-height:1.28;color:#1e293b;">Nos conseillers vous attendent pour vous accompagner étape par étape dans la concrétisation de votre projet de voyage. En vous renouvelant nos vives félicitations pour cette réussite, nous vous prions d\'agréer, Cher(e) candidat(e), l\'expression de nos salutations distinguées.</p>'
            . '<table width="100%" cellpadding="0" cellspacing="0"><tr>'
            . '<td width="58%" style="color:#b91c1c;font-size:8px;"><b>Note :</b> Document officiel à présenter impérativement imprimé le jour du rendez-vous.</td>'
            . '<td width="42%" align="right" style="color:#0b3d6e;font-size:8px;"><b>La Direction Générale</b><br />Paisible Fly – Agency<br /><span style="color:#1d4ed8;font-size:12px;font-style:italic;">Paisible Fly</span></td></tr></table>';
        try {
            $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->SetCreator('Paisible Fly Agency');
            $pdf->SetAuthor('Paisible Fly – Agency');
            $pdf->SetTitle('Convocation ' . $code);
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(10, 6, 10);
            $pdf->SetAutoPageBreak(false, 0);
            $pdf->AddPage();
            $pdf->SetFont('dejavusans', '', 8);
            $pdf->writeHTML($html, true, false, true, false, '');
            $pageH = $pdf->getPageHeight();
            $footerH = 12.0;
            $qrSize = 22.0;
            $footerY = $pageH - $footerH;
            $qrY = $footerY - $qrSize - 3.0;
            if ($qr !== null && is_file($qr)) {
                $pdf->Image($qr, 10, $qrY, $qrSize, $qrSize, 'PNG');
            }
            $pdf->SetFillColor(11, 61, 110);
            $pdf->Rect(0, $footerY, $pdf->getPageWidth(), $footerH, 'F');
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('dejavusans', 'B', 7);
            $pdf->SetXY(8, $footerY + 1.6);
            $pdf->Cell(0, 3.4, 'Paisible Fly – Agency · Tombola Visa 2ème Edition', 0, 1, 'L');
            $pdf->SetX(8);
            $pdf->SetFont('dejavusans', '', 6.4);
            $pdf->Cell(0, 3.2, '110, Av. Lokolela, Immeuble Voici l\'homme, 2ème niveau – Kinshasa · TÉL. +243 84 444 4486 · Page 1 of 1', 0, 1, 'L');
            $pdf->Output($path, 'F');
        } catch (Throwable $e) {
            return '';
        }
        return is_file($path) && filesize($path) > 400 ? $path : '';
    }

    private static function loadTcpdf(): bool
    {
        if (class_exists('TCPDF', false)) {
            return true;
        }
        foreach ([
            dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf.php',
            dirname(__DIR__) . '/formulaire-bourse/vendor/tecnickcom/tcpdf/tcpdf.php',
        ] as $file) {
            if (is_file($file)) {
                require_once $file;
                return class_exists('TCPDF', false);
            }
        }
        return false;
    }

    private static function qrPng(string $url, string $pdfPath): ?string
    {
        if (!class_exists('TCPDF2DBarcode', false)) {
            $file = dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
            if (!is_file($file)) {
                $file = dirname(__DIR__) . '/formulaire-bourse/vendor/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
            }
            if (is_file($file)) {
                require_once $file;
            }
        }
        if (!class_exists('TCPDF2DBarcode', false)) {
            return null;
        }
        try {
            $bar = new TCPDF2DBarcode($url, 'QRCODE,M');
            $bin = $bar->getBarcodePngData(4, 4, [11, 61, 110]);
        } catch (Throwable $e) {
            return null;
        }
        if (!is_string($bin) || $bin === '') {
            return null;
        }
        $dest = dirname($pdfPath) . '/' . preg_replace('/[^A-Z0-9\-]/', '', basename($pdfPath, '.pdf')) . '-qr.png';
        if (@file_put_contents($dest, $bin) === false) {
            return null;
        }
        return $dest;
    }

    private static function convocationPath(string $code): string
    {
        return self::baseDir() . '/pdf/Convocation-' . $code . '.pdf';
    }

    /** @param array<string,mixed> $row @return array{0:string,1:string} */
    private static function participationCell(array $row): array
    {
        $agent = strtoupper(trim((string) ($row['agent_code'] ?? '')));
        if (!empty($row['from_work']) && preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
            return ['AGENT', $agent];
        }
        $type = (string) (is_array($row['payload'] ?? null) ? ($row['payload']['type'] ?? '') : '');
        if ($type === 'couple') {
            return ['FRAIS DE PARTICIPATION', '10 000 FC'];
        }
        if ($type === 'famille' || $type === 'enfants_uniquement') {
            return ['FRAIS DE PARTICIPATION', '30 000 FC'];
        }
        return ['FRAIS DE PARTICIPATION', '5 000 FC'];
    }

    private static function logoPath(): ?string
    {
        $local = dirname(__DIR__) . '/logo.jpg';
        if (is_file($local) && filesize($local) > 500) {
            return $local;
        }
        $cache = self::baseDir() . '/logo.jpg';
        if (is_file($cache) && filesize($cache) > 500) {
            return $cache;
        }
        $bin = @file_get_contents('https://paisiblefly.com/logo.jpg');
        if (!is_string($bin) || $bin === '') {
            return null;
        }
        if (!is_dir(self::baseDir())) {
            @mkdir(self::baseDir(), 0755, true);
        }
        if (@file_put_contents($cache, $bin) === false) {
            return null;
        }
        return $cache;
    }

    private static function feeAmount(string $type): string
    {
        if ($type === 'couple') {
            return '20$';
        }
        if ($type === 'famille' || $type === 'enfants_uniquement') {
            return '30$';
        }
        return '10$';
    }

    private static function categoryLabel(string $type): string
    {
        if ($type === 'couple') {
            return 'Couple';
        }
        if ($type === 'famille') {
            return 'Famille';
        }
        if ($type === 'enfants_uniquement') {
            return 'Enfants';
        }
        return 'Individuelle';
    }

    private static function feeLine(string $type): string
    {
        return 'Lors de votre passage au bureau, veuillez amener ' . self::feeAmount($type) . '.';
    }

    private static function mailCandidat(string $email, string $prenom, string $nom, string $code, string $checkUrl, string $pdfFile): bool
    {
        $safePre = self::h($prenom !== '' ? $prenom : $nom);
        $safeCode = self::h($code);
        $url = self::h($checkUrl);
        $inner = '<p style="margin:0 0 14px;font-size:16px;line-height:1.55;color:#1c2434;">Cher participant ' . $safePre . ', nous accusons réception de votre participation à notre Jeu Concours TOMBOLA VISA 2ème Ed. 2027.</p>'
            . '<p style="margin:0 0 16px;font-size:15px;line-height:1.55;color:#334155;">Nous sommes en train d\'examiner votre dossier minutieusement afin de vous répondre dans 24h à compter de l\'heure d\'inscription.</p>'
            . '<div style="margin:0 0 18px;padding:16px 18px;border-radius:14px;background:linear-gradient(145deg,#fffbeb,#fef3c7);border:1px solid #f5b400;">'
            . '<p style="margin:0;font-size:15px;line-height:1.55;color:#1a1f71;">Le code de votre dossier est <strong style="font-size:20px;letter-spacing:.04em;">' . $safeCode . '</strong>, préservez-le jalousement, vous pouvez vérifier votre résultat à tout moment sur le bouton en bas.</p>'
            . '</div>'
            . '<p style="margin:8px 0 0;text-align:center;">'
            . '<a class="pf-btn" href="' . $url . '" style="display:inline-block;padding:14px 28px;border-radius:999px;background:linear-gradient(180deg,#3dce4a,#22a334);color:#fff;font-weight:800;text-decoration:none;letter-spacing:.02em;">Vérifier Résultat</a>'
            . '</p>';
        $html = self::shell('Accusé de réception', $inner, 'TOMBOLA VISA · 2ème Éd. 2027');
        return self::send($email, $nom, 'Accusé de réception au participation jeu concours Tombola Visa', $html, $pdfFile !== '' ? [$pdfFile] : []);
    }

    /** @param array<string,mixed> $row */
    private static function mailAgence(array $row, string $checkUrl): bool
    {
        $p = is_array($row['payload'] ?? null) ? $row['payload'] : [];
        $code = (string) ($row['code'] ?? '');
        $lines = [
            'Code' => $code,
            'Inscription' => (string) ($p['date_candidature'] ?? ''),
            'Participation' => (string) ($p['type_label'] ?? ''),
            'Nom complet' => (string) ($p['nom_complet'] ?? ''),
            'E-mail' => (string) ($p['email'] ?? ''),
            'Téléphone' => (string) ($p['telephone'] ?? ''),
            'Date de naissance' => (string) ($p['naissance'] ?? ''),
            'Sexe' => (string) ($p['sexe'] ?? ''),
            'État civil' => (string) ($p['etat_civil'] ?? ''),
            'Niveau d\'études' => (string) ($p['etudes'] ?? ''),
            'Profession' => (string) ($p['profession'] ?? ''),
            'Travail' => (string) ($p['travail'] ?? ''),
            'Revenu' => (string) ($p['revenu'] ?? ''),
            'Déjà voyagé' => (string) ($p['voyage'] ?? ''),
            'Pays visités' => (string) ($p['pays'] ?? ''),
            'Passeport' => (string) ($p['passeport'] ?? ''),
            'N° passeport' => (string) ($p['passeport_numero'] ?? ''),
            'Pays attribué' => trim((string) ($row['pays_attribue'] ?? '')),
        ];
        $table = '';
        foreach ($lines as $lab => $val) {
            if (trim($val) === '') {
                continue;
            }
            $show = self::h($val);
            if ($lab === 'E-mail') {
                $show = '<a href="mailto:' . self::h($val) . '" style="color:#1d4ed8;">' . self::h($val) . '</a>';
            } elseif ($lab === 'Téléphone') {
                $digits = preg_replace('/\D+/', '', $val) ?? '';
                $show = '<a href="tel:' . self::h($digits) . '" style="color:#1d4ed8;">' . self::h($val) . '</a>';
                if ($digits !== '') {
                    $show .= ' · <a href="https://wa.me/' . self::h($digits) . '" style="color:#15803d;">WhatsApp</a>';
                }
            }
            $table .= '<tr><td style="padding:8px 10px;border-bottom:1px solid #e6ebf2;color:#64748b;font-size:13px;width:38%;">' . self::h($lab) . '</td>'
                . '<td style="padding:8px 10px;border-bottom:1px solid #e6ebf2;color:#0b3d6e;font-weight:700;font-size:14px;">' . $show . '</td></tr>';
        }
        $cj = is_array($p['conjoint'] ?? null) ? $p['conjoint'] : [];
        if (trim((string) ($cj['nom'] ?? '')) !== '') {
            $table .= '<tr><td style="padding:8px 10px;border-bottom:1px solid #e6ebf2;color:#64748b;font-size:13px;">Conjoint(e)</td><td style="padding:8px 10px;border-bottom:1px solid #e6ebf2;color:#0b3d6e;font-weight:700;">'
                . self::h(trim((string) $cj['nom'] . ' · ' . (string) ($cj['naissance'] ?? '') . ' · passeport ' . (string) ($cj['passeport'] ?? '') . ' ' . (string) ($cj['passeport_numero'] ?? '')))
                . '</td></tr>';
        }
        $kids = is_array($p['enfants'] ?? null) ? $p['enfants'] : [];
        $i = 0;
        foreach ($kids as $kid) {
            if (!is_array($kid) || trim((string) ($kid['nom'] ?? '')) === '') {
                continue;
            }
            $i++;
            $table .= '<tr><td style="padding:8px 10px;border-bottom:1px solid #e6ebf2;color:#64748b;font-size:13px;">Enfant ' . $i . '</td><td style="padding:8px 10px;border-bottom:1px solid #e6ebf2;color:#0b3d6e;font-weight:700;">'
                . self::h(trim((string) $kid['nom'] . ' · ' . (string) ($kid['naissance'] ?? ''))) . '</td></tr>';
        }
        $photoFile = (string) ($row['photo_file'] ?? '');
        $photoUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode($code) . '&photo=1';
        $inline = [];
        if ($photoFile !== '' && is_file($photoFile)) {
            $inline['tvphoto'] = $photoFile;
        }
        $photoSrc = $inline ? 'cid:tvphoto' : $photoUrl;
        $photoHtml = '<p style="margin:0 0 14px;"><a href="' . self::h($photoUrl) . '"><img src="' . self::h($photoSrc) . '" alt="Photo du participant" width="120" height="150" style="width:120px;height:150px;object-fit:cover;border-radius:12px;border:1px solid #dbe4ee;display:block;"></a></p>';
        $inner = '<p style="margin:0 0 8px;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#b45309;font-weight:800;">Nouvelle inscription</p>'
            . '<p style="margin:0 0 14px;font-size:22px;font-weight:800;color:#1a1f71;">' . self::h($code) . '</p>'
            . $photoHtml
            . '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;background:#fff;border:1px solid #e6ebf2;border-radius:12px;">' . $table . '</table>'
            . '<p style="margin:18px 0 0;text-align:center;"><a class="pf-btn" href="' . self::h($checkUrl) . '" style="display:inline-block;padding:12px 22px;border-radius:999px;background:linear-gradient(180deg,#1a1f71,#24308f);color:#fff;font-weight:800;text-decoration:none;">Ouvrir la vérification</a></p>';
        $html = self::shell('Nouvelle inscription', $inner, 'NOTIFICATION INTERNE');
        return self::send(self::agencyInbox(), 'Paisible Fly – Agency', 'Nouvelle inscription TOMBOLA VISA ' . $code, $html, [], (string) ($p['email'] ?? ''), (string) ($p['nom_complet'] ?? ''), $inline);
    }

    private static function shell(string $title, string $inner, string $kicker): string
    {
        return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
            . '<style>@keyframes pfGlow{0%,100%{box-shadow:0 8px 18px rgba(26,31,113,.28)}50%{box-shadow:0 12px 28px rgba(245,180,0,.55)}}'
            . '.pf-btn{animation:pfGlow 1.8s ease-in-out infinite;transition:filter .2s ease,transform .2s ease}'
            . '.pf-btn:hover{filter:brightness(1.08);transform:translateY(-1px)}</style></head>'
            . '<body style="margin:0;padding:0;background:#eef2f7;font-family:Segoe UI,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:24px 12px;"><tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #e6ebf2;">'
            . '<tr><td style="padding:22px 24px;background:linear-gradient(120deg,#1a1f71,#2a3ea8);color:#fff;">'
            . '<div style="font-size:12px;letter-spacing:.12em;font-weight:800;color:#f5b400;">PAISIBLE FLY – AGENCY</div>'
            . '<div style="margin-top:6px;font-size:13px;opacity:.9;">' . self::h($kicker) . '</div>'
            . '<div style="margin-top:8px;font-size:20px;font-weight:800;">' . self::h($title) . '</div>'
            . '</td></tr><tr><td style="padding:22px 24px;">' . $inner . '</td></tr>'
            . '<tr><td style="padding:14px 24px 18px;background:#f8fafc;color:#64748b;font-size:12px;line-height:1.5;">'
            . 'Paisible Fly – Agency<br>110, Av. Lokolela, Immeuble Voici l\'homme, 2ème niveau — Kinshasa<br>infos@paisiblefly.com · +243 84 444 4486 · paisiblefly.com'
            . '</td></tr></table></td></tr></table></body></html>';
    }

    /** @param list<string> $attachments */
    /** @param array<string,string> $inline */
    private static function send(string $to, string $toName, string $subject, string $html, array $attachments, string $replyTo = '', string $replyName = '', array $inline = []): bool
    {
        $mailFile = __DIR__ . '/PfMail.php';
        if (!is_file($mailFile) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        require_once $mailFile;
        if (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml') && !method_exists('PfMail', 'createMailer')) {
            try {
                PfMail::sendHtml($to, $toName, $subject, $html, $attachments);
                return true;
            } catch (Throwable $e) {
                return false;
            }
        }
        if (!class_exists('PfMail', false) || !method_exists('PfMail', 'createMailer')) {
            return false;
        }
        try {
            $m = PfMail::createMailer();
            $fromMail = (isset($m->From) && is_string($m->From)) ? $m->From : '';
            if ($fromMail !== '' && method_exists($m, 'setFrom')) {
                $m->setFrom($fromMail, 'Paisible Fly – Agency');
            } elseif (property_exists($m, 'FromName')) {
                $m->FromName = 'Paisible Fly – Agency';
            }
            $m->clearAddresses();
            if (method_exists($m, 'clearAttachments')) {
                $m->clearAttachments();
            }
            $m->addAddress($to, $toName);
            if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL) && method_exists($m, 'addReplyTo')) {
                $m->addReplyTo($replyTo, $replyName !== '' ? $replyName : $replyTo);
            }
            $m->Subject = $subject;
            $m->isHTML(true);
            $m->Body = $html;
            $m->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html)), ENT_QUOTES, 'UTF-8'));
            foreach ($attachments as $path) {
                if ($path !== '' && is_file($path)) {
                    $m->addAttachment($path, basename($path));
                }
            }
            foreach ($inline as $cid => $path) {
                if ($cid !== '' && $path !== '' && is_file($path) && method_exists($m, 'addEmbeddedImage')) {
                    $m->addEmbeddedImage($path, $cid, basename($path));
                }
            }
            $m->send();
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function agencyInbox(): string
    {
        $mailFile = __DIR__ . '/PfMail.php';
        if (is_file($mailFile)) {
            require_once $mailFile;
            if (class_exists('PfMail', false) && method_exists('PfMail', 'agencyInbox')) {
                $box = PfMail::agencyInbox();
                if (is_string($box) && filter_var($box, FILTER_VALIDATE_EMAIL)) {
                    return $box;
                }
            }
        }
        return 'jobs@paisiblefly.com';
    }

    private static function assertMail(string $email): void
    {
        $email = trim($email);
        if (substr_count($email, '@') !== 1 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Indiquez une adresse e-mail valide, avec un @.');
        }
        $domain = substr(strrchr($email, '@') ?: '', 1);
        if ($domain === '' || strpos($domain, '.') === false) {
            throw new RuntimeException('Indiquez une adresse e-mail valide, avec un @.');
        }
        if (function_exists('checkdnsrr') && !@checkdnsrr($domain, 'MX') && !@checkdnsrr($domain, 'A')) {
            throw new RuntimeException('Cette adresse e-mail ne semble pas exister. Vérifiez-la avant d’envoyer.');
        }
    }

    private static function fold(string $value): string
    {
        $value = trim($value);
        if (function_exists('mb_strtolower')) {
            $value = mb_strtolower($value, 'UTF-8');
        } else {
            $value = strtolower($value);
        }
        $value = strtr($value, array(
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', '’' => "'",
        ));
        $value = preg_replace('/[^a-z0-9]+/', '', $value);
        return is_string($value) ? $value : '';
    }

    private static function normPass(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9]/', '', $value);
        return strtoupper(is_string($value) ? $value : '');
    }

    private static function normSex(string $value): string
    {
        $value = self::fold($value);
        if ($value !== '' && $value[0] === 'f') {
            return 'f';
        }
        if ($value !== '' && $value[0] === 'm') {
            return 'm';
        }
        return $value;
    }

    private static function normBirth(string $value): string
    {
        $value = trim($value);
        foreach (array('Y-m-d', 'd/m/Y', 'd-m-Y') as $format) {
            $date = DateTime::createFromFormat($format, $value);
            if ($date instanceof DateTime) {
                return $date->format('Y-m-d');
            }
        }
        return '';
    }

    private static function normPhone(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value);
        $digits = is_string($digits) ? $digits : '';
        if (strpos($digits, '243') === 0 && strlen($digits) > 9) {
            $digits = substr($digits, 3);
        }
        if (strpos($digits, '0') === 0) {
            $digits = substr($digits, 1);
        }
        return $digits;
    }

    private static function assertUniquePrincipal(string $nom, string $naissance, string $sexe, string $passeport, string $tel): void
    {
        $name = self::fold($nom);
        $birth = self::normBirth($naissance);
        $sex = self::normSex($sexe);
        $pass = self::normPass($passeport);
        $phone = self::normPhone($tel);
        $files = glob(self::baseDir() . '/TV-*.json') ?: array();
        foreach ($files as $file) {
            $raw = @file_get_contents($file);
            $rec = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($rec)) {
                continue;
            }
            $payload = is_array($rec['payload'] ?? null) ? $rec['payload'] : array();
            $oldPass = self::normPass((string) ($payload['passeport_numero'] ?? ''));
            if ($pass !== '' && $oldPass !== '' && $pass === $oldPass) {
                throw new RuntimeException('Ce candidat a déjà une participation. Un même numéro de passeport ne peut pas postuler deux fois.');
            }
            $oldName = self::fold((string) ($payload['nom_complet'] ?? ($rec['nom'] ?? '')));
            $oldBirth = self::normBirth((string) ($payload['naissance'] ?? ''));
            $oldSex = self::normSex((string) ($payload['sexe'] ?? ''));
            $oldPhone = self::normPhone((string) ($payload['telephone'] ?? ''));
            $sameIdentity = $name !== '' && $name === $oldName && $birth !== '' && $birth === $oldBirth && $sex !== '' && $sex === $oldSex;
            $samePhone = $phone !== '' && $phone === $oldPhone && $birth !== '' && $birth === $oldBirth && $sex !== '' && $sex === $oldSex;
            if ($sameIdentity || $samePhone) {
                throw new RuntimeException('Ce candidat a déjà une participation enregistrée avec ces informations.');
            }
        }
    }

    private static function allocCode(string $preferred): string
    {
        $preferred = strtoupper(trim($preferred));
        if (preg_match('/^TV-\d{3}-\d{3}$/', $preferred) && !is_file(self::jsonPath($preferred))) {
            return $preferred;
        }
        for ($i = 0; $i < 40; $i++) {
            $code = sprintf('TV-%03d-%03d', random_int(100, 999), random_int(100, 999));
            if (!is_file(self::jsonPath($code))) {
                return $code;
            }
        }
        return sprintf('TV-%03d-%03d', random_int(100, 999), random_int(100, 999));
    }

    /**
     * Chemin absolu de la photo de profil TV-XXX-XXX (WhatsApp / checking / API).
     */
    public static function photoPath(string $code): string
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            return '';
        }
        $root = str_replace('\\', '/', dirname(__DIR__));
        $dir = str_replace('\\', '/', self::baseDir());
        $photos = $dir . '/photos';
        foreach (array('jpg', 'jpeg', 'png', 'webp', 'gif') as $ext) {
            $cand = $photos . '/' . $code . '.' . $ext;
            if (is_file($cand)) {
                return $cand;
            }
        }
        foreach (glob($photos . '/' . $code . '*') ?: array() as $hit) {
            if (is_file($hit) && preg_match('/\.(jpe?g|png|webp|gif)$/i', $hit)) {
                return (string) $hit;
            }
        }
        $row = self::read($code);
        if (!is_array($row)) {
            return '';
        }
        $cands = array(
            trim((string) ($row['photo_file'] ?? '')),
            trim((string) ($row['photo_path'] ?? '')),
        );
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $cands[] = trim((string) ($pl['photo_file'] ?? ''));
        $cands[] = trim((string) ($pl['photo_path'] ?? ''));
        $photoUrl = trim((string) ($row['photo'] ?? ''));
        if ($photoUrl !== '' && preg_match('#paisiblefly\.com(/generated/tombola/.+)$#i', $photoUrl, $um)) {
            $cands[] = $root . str_replace('\\', '/', $um[1]);
        }
        foreach ($cands as $p) {
            if ($p === '') {
                continue;
            }
            $p = str_replace('\\', '/', $p);
            if (!preg_match('#^([a-z]:)?/#i', $p) && strpos($p, '/') !== 0) {
                $try = array(
                    $root . '/' . ltrim($p, '/'),
                    $dir . '/' . ltrim($p, '/'),
                    $photos . '/' . basename($p),
                );
            } else {
                $try = array($p, $photos . '/' . basename($p));
            }
            foreach ($try as $path) {
                if ($path !== '' && is_file($path)) {
                    return $path;
                }
            }
        }
        return '';
    }

    /** @return array<string,mixed>|null */
    private static function read(string $code): ?array
    {
        if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            return null;
        }
        $raw = @file_get_contents(self::jsonPath($code));
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    private static function baseDir(): string
    {
        return dirname(__DIR__) . '/generated/tombola';
    }

    private static function jsonPath(string $code): string
    {
        return self::baseDir() . '/' . $code . '.json';
    }

    private static function pdfPath(string $code): string
    {
        return self::baseDir() . '/pdf/' . $code . '.pdf';
    }

    /** @param array<string,mixed>|null $file */
    private static function storeUpload(?array $file, string $unused): string
    {
        unset($unused);
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return '';
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmp === '' || !is_uploaded_file($tmp) || $size < 1 || $size > 8 * 1024 * 1024) {
            return '';
        }
        $info = @getimagesize($tmp);
        if (!is_array($info)) {
            return '';
        }
        $mime = (string) ($info['mime'] ?? '');
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? '';
        if ($ext === '') {
            return '';
        }
        $dest = self::baseDir() . '/tmp-' . bin2hex(random_bytes(6)) . '.' . $ext;
        $folder = dirname($dest);
        if (!is_dir($folder)) {
            @mkdir($folder, 0755, true);
        }
        if (!@move_uploaded_file($tmp, $dest)) {
            return '';
        }
        return $dest;
    }

    /** @param array<string,mixed>|null $file */
    private static function storeProof(?array $file): string
    {
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return '';
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmp === '' || !is_uploaded_file($tmp) || $size < 1 || $size > 10 * 1024 * 1024) {
            return '';
        }
        $ext = '';
        $info = @getimagesize($tmp);
        if (is_array($info)) {
            $mime = (string) ($info['mime'] ?? '');
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? '';
        }
        if ($ext === '') {
            $head = (string) @file_get_contents($tmp, false, null, 0, 5);
            if (strncmp($head, '%PDF-', 5) === 0) {
                $ext = 'pdf';
            }
        }
        if ($ext === '') {
            return '';
        }
        $dest = self::baseDir() . '/tmp-' . bin2hex(random_bytes(6)) . '.' . $ext;
        $folder = dirname($dest);
        if (!is_dir($folder)) {
            @mkdir($folder, 0755, true);
        }
        if (!@move_uploaded_file($tmp, $dest)) {
            return '';
        }
        return $dest;
    }

    private static function moveStored(string $src, string $destBase): string
    {
        if ($src === '' || !is_file($src)) {
            return '';
        }
        $ext = pathinfo($src, PATHINFO_EXTENSION);
        $dest = $destBase . ($ext !== '' ? '.' . $ext : '');
        $folder = dirname($dest);
        if (!is_dir($folder)) {
            @mkdir($folder, 0755, true);
        }
        if (!@rename($src, $dest)) {
            return '';
        }
        return $dest;
    }

    private static function asJpeg(string $path): string
    {
        if ($path === '' || !is_file($path) || !function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return $path;
        }
        $raw = (string) @file_get_contents($path);
        if ($raw === '') {
            return $path;
        }
        $im = @imagecreatefromstring($raw);
        if (!$im) {
            return $path;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $max = 900;
        if ($w > $max || $h > $max) {
            $ratio = min($max / $w, $max / $h);
            $nw = max(1, (int) round($w * $ratio));
            $nh = max(1, (int) round($h * $ratio));
            $dst = imagecreatetruecolor($nw, $nh);
            if ($dst) {
                $white = imagecolorallocate($dst, 255, 255, 255);
                imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
                imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagedestroy($im);
                $im = $dst;
            }
        }
        $dest = preg_replace('/\.[a-z0-9]+$/i', '', $path) . '.jpg';
        $ok = @imagejpeg($im, $dest, 86);
        imagedestroy($im);
        if (!$ok || !is_file((string) $dest)) {
            return $path;
        }
        if ($dest !== $path) {
            @unlink($path);
        }
        return (string) $dest;
    }

    /** @return array<string,string> */
    private static function conjoint(string $photoDir, string $code): array
    {
        $in = $_POST['conjoint'] ?? null;
        if (!is_array($in)) {
            return [];
        }
        $nom = trim((string) ($in['nom'] ?? ''));
        if ($nom === '') {
            return [];
        }
        $out = [
            'nom' => $nom,
            'naissance' => self::frDate((string) ($in['naissance'] ?? '')),
            'passeport' => trim((string) ($in['passeport'] ?? '')),
            'passeport_numero' => trim((string) ($in['passeport_numero'] ?? '')),
            'voyage' => trim((string) ($in['voyage'] ?? '')),
            'pays' => trim((string) ($in['pays'] ?? '')),
        ];
        $file = self::groupFile('conjoint', 'photo');
        $saved = self::storeUpload($file, '');
        if ($saved === '') {
            throw new RuntimeException('La photo du conjoint doit être une image.');
        }
        if ($saved !== '') {
            $moved = self::moveStored($saved, $photoDir . '/' . $code . '-conjoint');
            if ($moved !== '') {
                $out['photo'] = self::publicUrl($moved);
            }
        }
        return $out;
    }

    /** @return list<array<string,string>> */
    private static function enfants(): array
    {
        $in = $_POST['enfants'] ?? null;
        if (!is_array($in)) {
            return [];
        }
        $out = [];
        foreach ($in as $idx => $kid) {
            if (!is_array($kid)) {
                continue;
            }
            $nom = trim((string) ($kid['nom'] ?? ''));
            $nais = trim((string) ($kid['naissance'] ?? ''));
            if ($nom === '' && $nais === '') {
                continue;
            }
            $row = [
                'nom' => $nom,
                'naissance' => self::frDate($nais),
                'passeport' => trim((string) ($kid['passeport'] ?? '')),
                'passeport_numero' => trim((string) ($kid['passeport_numero'] ?? '')),
                'voyage' => trim((string) ($kid['voyage'] ?? '')),
                'pays' => trim((string) ($kid['pays'] ?? '')),
            ];
            $file = self::nestedFile('enfants', (string) $idx, 'photo');
            $saved = self::storeUpload($file, '');
            if ($saved === '') {
                throw new RuntimeException('La photo de chaque enfant doit être une image.');
            }
            if ($saved !== '') {
                $row['_photo'] = $saved;
            }
            $out[] = $row;
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    private static function groupFile(string $key, string $field): ?array
    {
        $bag = $_FILES[$key] ?? null;
        if (!is_array($bag) || !isset($bag['tmp_name'][$field])) {
            return null;
        }
        return [
            'name' => $bag['name'][$field] ?? '',
            'type' => $bag['type'][$field] ?? '',
            'tmp_name' => $bag['tmp_name'][$field] ?? '',
            'error' => $bag['error'][$field] ?? UPLOAD_ERR_NO_FILE,
            'size' => $bag['size'][$field] ?? 0,
        ];
    }

    /** @return array<string,mixed>|null */
    private static function nestedFile(string $key, string $index, string $field): ?array
    {
        $bag = $_FILES[$key] ?? null;
        if (!is_array($bag) || !isset($bag['tmp_name'][$index][$field])) {
            return null;
        }
        return [
            'name' => $bag['name'][$index][$field] ?? '',
            'type' => $bag['type'][$index][$field] ?? '',
            'tmp_name' => $bag['tmp_name'][$index][$field] ?? '',
            'error' => $bag['error'][$index][$field] ?? UPLOAD_ERR_NO_FILE,
            'size' => $bag['size'][$index][$field] ?? 0,
        ];
    }

    private static function ageYears(string $ymd): ?int
    {
        $raw = trim($ymd);
        if ($raw === '') {
            return null;
        }
        $d = DateTime::createFromFormat('Y-m-d', $raw) ?: DateTime::createFromFormat('d/m/Y', $raw);
        if (!$d) {
            return null;
        }
        return (int) $d->diff(new DateTimeImmutable('today'))->y;
    }

    private static function frDate(string $ymd): string
    {
        $ymd = trim($ymd);
        $d = DateTime::createFromFormat('Y-m-d', $ymd);
        return $d ? $d->format('d/m/Y') : $ymd;
    }

    private static function prenom(string $nom): string
    {
        $parts = preg_split('/\s+/', trim($nom)) ?: [];
        return (string) ($parts[0] ?? $nom);
    }

    private static function publicUrl(string $abs): string
    {
        $root = str_replace('\\', '/', dirname(__DIR__));
        $abs = str_replace('\\', '/', $abs);
        if (strpos($abs, $root) !== 0) {
            return '';
        }
        return 'https://paisiblefly.com' . substr($abs, strlen($root));
    }

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
}
