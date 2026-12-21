<?php
/**
 * Stockage des demandes NIF (SQLite + JSON miroir).
 * Code unique : N-XXX-XXX
 */
class PfNifStore
{
    /** @var PDO|null */
    private static $pdo = null;

    public static function dataDir(): string
    {
        $dir = dirname(__DIR__) . '/generated/nif';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $pieces = $dir . '/pieces';
        if (!is_dir($pieces)) {
            @mkdir($pieces, 0755, true);
        }
        $pdfs = $dir . '/pdf';
        if (!is_dir($pdfs)) {
            @mkdir($pdfs, 0755, true);
        }
        return $dir;
    }

    public static function db(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $path = self::dataDir() . '/nif.sqlite';
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS nif_demandes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT NOT NULL UNIQUE,
                nom TEXT NOT NULL,
                postnom TEXT NOT NULL,
                prenom TEXT NOT NULL,
                email TEXT NOT NULL,
                telephone TEXT NOT NULL,
                payload_json TEXT NOT NULL,
                piece_path TEXT,
                pdf_path TEXT,
                status TEXT NOT NULL DEFAULT \'pending\',
                nif_value TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        self::$pdo = $pdo;
        self::ensureNifRegistry($pdo);
        return $pdo;
    }

    private static function ensureNifRegistry(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS nif_registry (
                nif TEXT NOT NULL PRIMARY KEY,
                dossier_code TEXT,
                email TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        try {
            $cols = $pdo->query('PRAGMA table_info(nif_registry)')->fetchAll();
            $names = [];
            foreach ($cols as $c) {
                $names[] = (string) ($c['name'] ?? '');
            }
            if (!in_array('email', $names, true)) {
                $pdo->exec('ALTER TABLE nif_registry ADD COLUMN email TEXT');
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    /** Normalise un e-mail (minuscules, trim). */
    public static function normalizeEmail(string $raw): string
    {
        return strtolower(trim($raw));
    }

    /** Normalise un NIF (lettres majuscules, sans espaces). */
    public static function normalizeNifValue(string $raw): string
    {
        return strtoupper(trim(preg_replace('/\s+/', '', $raw) ?? ''));
    }

    public static function isValidNifFormat(string $nif): bool
    {
        return (bool) preg_match('/^[A-Z][0-9]{7}[A-Z]$/', self::normalizeNifValue($nif));
    }

    /** Enregistre un NIF publié par l’admin (lettre + 7 chiffres + lettre), lié à l’e-mail de la demande. */
    public static function registerIssuedNif(string $nif, string $dossierCode = '', string $email = ''): void
    {
        $nif = self::normalizeNifValue($nif);
        if (!self::isValidNifFormat($nif)) {
            return;
        }
        $now = date('c');
        $code = self::normalizeCode($dossierCode);
        $codeOk = preg_match('/^N-\d{3}-\d{3}$/', $code) ? $code : null;
        $emailNorm = self::normalizeEmail($email);
        if ($emailNorm === '' && $codeOk) {
            try {
                $stMail = self::db()->prepare('SELECT email FROM nif_demandes WHERE code = ? LIMIT 1');
                $stMail->execute([$codeOk]);
                $emailNorm = self::normalizeEmail((string) ($stMail->fetchColumn() ?: ''));
            } catch (Throwable $e) {
                $emailNorm = '';
            }
        }
        $st = self::db()->prepare(
            'INSERT INTO nif_registry (nif, dossier_code, email, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(nif) DO UPDATE SET
               dossier_code = COALESCE(excluded.dossier_code, nif_registry.dossier_code),
               email = CASE
                 WHEN excluded.email IS NOT NULL AND excluded.email != \'\' THEN excluded.email
                 ELSE nif_registry.email
               END,
               updated_at = excluded.updated_at'
        );
        $st->execute([$nif, $codeOk, $emailNorm !== '' ? $emailNorm : null, $now, $now]);
    }

    /** Remplit le registre à partir des NIF déjà enregistrés sur les dossiers. */
    public static function syncNifRegistryFromDemandes(): void
    {
        try {
            $rows = self::db()->query(
                "SELECT code, nif_value, email FROM nif_demandes WHERE nif_value IS NOT NULL AND TRIM(nif_value) != ''"
            )->fetchAll();
            foreach ($rows as $r) {
                self::registerIssuedNif(
                    (string) ($r['nif_value'] ?? ''),
                    (string) ($r['code'] ?? ''),
                    (string) ($r['email'] ?? '')
                );
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    /** E-mail lié à un NIF délivré (registre ou dossier nif_demandes). */
    public static function emailLinkedToNif(string $nif): string
    {
        $nif = self::normalizeNifValue($nif);
        if (!self::isValidNifFormat($nif)) {
            return '';
        }
        self::syncNifRegistryFromDemandes();
        try {
            $st = self::db()->prepare('SELECT email FROM nif_registry WHERE nif = ? LIMIT 1');
            $st->execute([$nif]);
            $mail = self::normalizeEmail((string) ($st->fetchColumn() ?: ''));
            if ($mail !== '') {
                return $mail;
            }
        } catch (Throwable $e) {
            // continue
        }
        try {
            $st2 = self::db()->prepare(
                "SELECT email FROM nif_demandes
                 WHERE UPPER(REPLACE(TRIM(nif_value), ' ', '')) = ?
                 ORDER BY updated_at DESC
                 LIMIT 1"
            );
            $st2->execute([$nif]);
            $mail2 = self::normalizeEmail((string) ($st2->fetchColumn() ?: ''));
            if ($mail2 !== '') {
                self::registerIssuedNif($nif, '', $mail2);
                return $mail2;
            }
        } catch (Throwable $e) {
            // ignore
        }
        return '';
    }

    /**
     * Vérifie que le NIF existe chez Paisible Fly ET qu’il est lié au même e-mail que la demande NIF.
     * Un même e-mail peut avoir plusieurs NIF ; chaque NIF n’est valide qu’avec son e-mail d’origine.
     *
     * @return array{ok:bool,exists:bool,match:bool,message:string,nif:string}
     */
    public static function validateNifEmailPair(string $nif, string $email): array
    {
        $nif = self::normalizeNifValue($nif);
        $email = self::normalizeEmail($email);
        if (!self::isValidNifFormat($nif)) {
            return [
                'ok' => false,
                'exists' => false,
                'match' => false,
                'nif' => $nif,
                'message' => 'Format NIF invalide : 1 lettre + 7 chiffres + 1 lettre (ex. Z4787269M).',
            ];
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'ok' => false,
                'exists' => false,
                'match' => false,
                'nif' => $nif,
                'message' => 'Indiquez d’abord l’adresse e-mail utilisée lors de votre demande NIF.',
            ];
        }
        if (!self::nifExistsInRegistry($nif)) {
            return [
                'ok' => false,
                'exists' => false,
                'match' => false,
                'nif' => $nif,
                'message' => 'Ce numéro NIF est incorrect ou n’existe pas chez Paisible Fly. Assurez-vous de posséder un NIF délivré par notre agence.',
            ];
        }
        $linked = self::emailLinkedToNif($nif);
        if ($linked === '') {
            return [
                'ok' => false,
                'exists' => true,
                'match' => false,
                'nif' => $nif,
                'message' => 'Ce NIF n’est pas encore lié à un e-mail dans nos dossiers. Contactez l’agence Paisible Fly.',
            ];
        }
        if ($linked !== $email) {
            return [
                'ok' => false,
                'exists' => true,
                'match' => false,
                'nif' => $nif,
                'message' => 'Ce NIF ne correspond pas à cette adresse e-mail. Utilisez le même e-mail que lors de votre demande de numéro NIF.',
            ];
        }
        $isPaye = self::isDossierPaidForNif($nif, $email);
        return [
            'ok' => true,
            'exists' => true,
            'match' => true,
            'nif' => $nif,
            'is_paye' => $isPaye,
            'deja_paye' => $isPaye ? 'oui' : 'non',
            'message' => 'NIF et e-mail reconnus.',
        ];
    }

    /**
     * Indique si le dossier NIF lié (nif + e-mail) a été marqué payé
     * (déclaration client à la soumission ou validation admin).
     */
    public static function isDossierPaidForNif(string $nif, string $email = ''): bool
    {
        $nif = self::normalizeNifValue($nif);
        if (!self::isValidNifFormat($nif)) {
            return false;
        }
        $emailNorm = $email !== '' ? self::normalizeEmail($email) : '';
        try {
            $st = self::db()->prepare(
                "SELECT email, payload_json FROM nif_demandes
                 WHERE UPPER(REPLACE(TRIM(nif_value), ' ', '')) = ?
                 ORDER BY datetime(updated_at) DESC, datetime(created_at) DESC
                 LIMIT 8"
            );
            $st->execute([$nif]);
            $rows = $st->fetchAll() ?: [];
        } catch (Throwable $e) {
            return false;
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if ($emailNorm !== '') {
                $rowEmail = self::normalizeEmail((string) ($row['email'] ?? ''));
                if ($rowEmail !== '' && $rowEmail !== $emailNorm) {
                    continue;
                }
            }
            $payload = [];
            if (!empty($row['payload_json'])) {
                $decoded = json_decode((string) $row['payload_json'], true);
                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            }
            $payRaw = strtolower(trim((string) ($payload['paiement'] ?? '')));
            if (in_array($payRaw, ['paye', 'payé', 'paid', 'oui', '1', 'true'], true)) {
                return true;
            }
            $adminPay = strtolower(trim((string) ($payload['admin_paye'] ?? '')));
            if (in_array($adminPay, ['1', 'oui', 'true', 'paye', 'payé'], true)) {
                return true;
            }
            $decl = strtolower(trim((string) ($payload['paiement_declare'] ?? $payload['frais_paye'] ?? '')));
            if (in_array($decl, ['oui', '1', 'paye', 'payé', 'true'], true)) {
                return true;
            }
        }
        return false;
    }

    /** Vérifie si un NIF a bien été délivré par Paisible Fly. */
    public static function nifExistsInRegistry(string $nif): bool
    {
        $nif = self::normalizeNifValue($nif);
        if (!self::isValidNifFormat($nif)) {
            return false;
        }
        self::syncNifRegistryFromDemandes();
        $st = self::db()->prepare('SELECT 1 FROM nif_registry WHERE nif = ? LIMIT 1');
        $st->execute([$nif]);
        if ($st->fetchColumn()) {
            return true;
        }
        /* Secours : colonne nif_value des demandes */
        $st2 = self::db()->prepare(
            "SELECT 1 FROM nif_demandes WHERE UPPER(REPLACE(TRIM(nif_value), ' ', '')) = ? LIMIT 1"
        );
        $st2->execute([$nif]);
        if ($st2->fetchColumn()) {
            self::registerIssuedNif($nif);
            return true;
        }
        return false;
    }

    public static function codeExists(string $code): bool
    {
        $st = self::db()->prepare('SELECT 1 FROM nif_demandes WHERE code = ? LIMIT 1');
        $st->execute([$code]);
        return (bool) $st->fetchColumn();
    }

    /** Génère N-XXX-XXX unique */
    public static function generateCode(): string
    {
        for ($i = 0; $i < 80; $i++) {
            $code = sprintf('N-%03d-%03d', random_int(100, 999), random_int(100, 999));
            if (!self::codeExists($code)) {
                return $code;
            }
        }
        throw new RuntimeException('Impossible de générer un code NIF unique.');
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function insert(string $code, array $payload, ?string $piecePath, ?string $pdfPath, bool $notify = true): void
    {
        if (!is_string($pdfPath) || $pdfPath === '' || !is_file($pdfPath)) {
            try {
                $pdfPath = self::ensureRecapPdf($code, $payload);
            } catch (Throwable $e) {
                $pdfPath = is_string($pdfPath) ? $pdfPath : null;
            }
        }
        $photoPath = trim((string) ($payload['photo_path'] ?? ''));
        if ($photoPath === '' && isset($_FILES['photo_client']) && is_array($_FILES['photo_client'])) {
            try {
                $photoPath = self::saveUploadedPhoto($code, $_FILES['photo_client']);
                $payload['photo_path'] = $photoPath;
            } catch (Throwable $e) {
                $photoPath = '';
            }
        }
        $now = date('c');
        $st = self::db()->prepare(
            'INSERT INTO nif_demandes
            (code, nom, postnom, prenom, email, telephone, payload_json, piece_path, pdf_path, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\', ?, ?)'
        );
        $st->execute([
            $code,
            (string) ($payload['nom'] ?? ''),
            (string) ($payload['postnom'] ?? ''),
            (string) ($payload['prenom'] ?? ''),
            strtolower((string) ($payload['email'] ?? '')),
            (string) ($payload['telephone'] ?? ''),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            $piecePath,
            $pdfPath,
            $now,
            $now,
        ]);

        $jsonPath = self::dataDir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json';
        @file_put_contents($jsonPath, json_encode([
            'code' => $code,
            'status' => 'pending',
            'created_at' => $now,
            'payload' => $payload,
            'piece_path' => $piecePath,
            'photo_path' => $photoPath,
            'pdf_path' => $pdfPath,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        if ($notify) {
            self::afterSave($code, $payload, is_string($pdfPath) ? $pdfPath : '', is_string($piecePath) ? $piecePath : '', $photoPath);
        }
    }

    /**
     * Mails, SMS et WhatsApp après l’enregistrement.
     * @param array<string,mixed> $payload
     */
    public static function afterSave(string $code, array $payload, string $pdfPath, string $piecePath, string $photoPath): void
    {
        if (!class_exists('PfServiceAdminNotif', false) && is_file(__DIR__ . '/PfServiceAdminNotif.php')) {
            require_once __DIR__ . '/PfServiceAdminNotif.php';
        }
        if (class_exists('PfServiceAdminNotif', false)) {
            try {
                PfServiceAdminNotif::nifSubmitted($code, $payload);
            } catch (Throwable $e) {
            }
        }
        try {
            self::mailAgencySubmission($code, $payload);
        } catch (Throwable $e) {
            /* l’enregistrement reste valide même si le mail échoue */
        }
        try {
            self::mailClientSubmission($code, $payload, $pdfPath);
        } catch (Throwable $e) {
        }
        if (is_file(__DIR__ . '/PfSmsBlocContacts.php')) {
            require_once __DIR__ . '/PfSmsBlocContacts.php';
            if (class_exists('PfSmsBlocContacts', false)) {
                $nomSms = trim(implode(' ', array_filter([
                    (string) ($payload['prenom'] ?? ''),
                    (string) ($payload['nom'] ?? ''),
                    (string) ($payload['postnom'] ?? ''),
                ])));
                PfSmsBlocContacts::captureContact(
                    $nomSms,
                    (string) ($payload['telephone'] ?? ''),
                    $code,
                    'NIF'
                );
            }
        }

        try {
            self::notifyClientWhatsApp($code, $payload);
        } catch (Throwable $e) {
            /* non bloquant */
        }
    }

    /**
     * Un seul message WhatsApp : texte et bouton « Vérifiez votre Nif ».
     * @param array<string,mixed> $payload
     */
    private static function notifyClientWhatsApp(string $code, array $payload): void
    {
        $phone = self::waDigits((string) ($payload['telephone'] ?? ''));
        if ($phone === '' || !preg_match('/^N-\d{3}-\d{3}$/', $code)) {
            return;
        }
        $wa = __DIR__ . '/PfWhatsAppMeta.php';
        if (!is_file($wa)) {
            return;
        }
        require_once $wa;
        if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendSelectionNotice')) {
            return;
        }
        $hour = (int) (new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa')))->format('G');
        $hello = ($hour >= 18 || $hour < 5) ? 'Bonsoir' : 'Bonjour';
        $body = $hello . ', votre formulaire de demande NIF a été bien envoyé. Une fois que son statut passe en cours, nous allons vous informer. Votre numéro NIF sera disponible dans 24 h.'
            . "\n\nCode : " . $code;
        $url = 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
        PfWhatsAppMeta::sendSelectionNotice($phone, $body, $url, '', 'Vérifiez votre Nif');
    }

    /** Numéro local RDC (9 chiffres ou 0 + 9) → 243. Un numéro déjà international est gardé. */
    private static function waDigits(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }
        if ($digits === '') {
            return '';
        }
        if (strlen($digits) === 10 && $digits[0] === '0') {
            $digits = '243' . substr($digits, 1);
        } elseif (strlen($digits) === 9) {
            $digits = '243' . $digits;
        }
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return '';
        }
        return $digits;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function ensureRecapPdf(string $code, array $payload): string
    {
        $cls = __DIR__ . '/PfNifPdf.php';
        if (is_file($cls)) {
            require_once $cls;
        }
        if (!class_exists('PfNifPdf', false)) {
            throw new RuntimeException('Générateur PDF NIF introuvable.');
        }
        return PfNifPdf::generate($payload, $code);
    }

    /**
     * Mail agence : le formulaire en HTML coloré, sans PDF ni images.
     * @param array<string,mixed> $payload
     */
    public static function mailAgencySubmission(string $code, array $payload, string $pdfPath = '', string $piecePath = '', string $photoPath = ''): void
    {
        unset($pdfPath, $piecePath, $photoPath);
        $mailFile = __DIR__ . '/PfMail.php';
        if (!is_file($mailFile)) {
            return;
        }
        require_once $mailFile;
        if (!class_exists('PfMail', false)) {
            return;
        }
        $agency = 'infos@paisiblefly.com';
        if (method_exists('PfMail', 'agencyInbox')) {
            $inbox = trim((string) PfMail::agencyInbox());
            if ($inbox !== '' && filter_var($inbox, FILTER_VALIDATE_EMAIL)) {
                $agency = $inbox;
            }
        }
        $nom = trim(implode(' ', array_filter([
            (string) ($payload['prenom'] ?? ''),
            (string) ($payload['nom'] ?? ''),
            (string) ($payload['postnom'] ?? ''),
        ])));
        $email = trim((string) ($payload['email'] ?? ''));
        $html = self::formMailHtml($code, $payload);
        $subject = 'Demande NIF ' . $code . ($nom !== '' ? ' — ' . $nom : '');
        $alt = 'Nouvelle demande NIF ' . $code . ($nom !== '' ? ' — ' . $nom : '');

        if (method_exists('PfMail', 'createMailer')) {
            $m = PfMail::createMailer();
            $m->clearAddresses();
            if (method_exists($m, 'clearBCCs')) {
                $m->clearBCCs();
            }
            if (method_exists($m, 'clearAttachments')) {
                $m->clearAttachments();
            }
            $m->addAddress($agency, 'Paisible Fly');
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $m->addReplyTo($email, $nom !== '' ? $nom : $email);
            }
            $m->Subject = $subject;
            $m->isHTML(true);
            $m->Body = $html;
            $m->AltBody = $alt;
            $m->send();
            return;
        }
        if (method_exists('PfMail', 'sendHtml')) {
            PfMail::sendHtml($agency, 'Paisible Fly', $subject, $html, []);
        }
    }

    /**
     * Mail client : accusé NIF + bouton Vérifier NIF.
     * @param array<string,mixed> $payload
     */
    public static function mailClientSubmission(string $code, array $payload, string $pdfPath = ''): void
    {
        $mailFile = __DIR__ . '/PfMail.php';
        if (!is_file($mailFile)) {
            return;
        }
        require_once $mailFile;
        if (!class_exists('PfMail', false)) {
            return;
        }
        $email = trim((string) ($payload['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $nom = trim(implode(' ', array_filter([
            (string) ($payload['prenom'] ?? ''),
            (string) ($payload['nom'] ?? ''),
        ])));
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $check = 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
        $hello = $nom !== '' ? htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') : 'Bonjour';
        $html = '<div style="margin:0;padding:24px 12px;background:#f4f7fb;font-family:Segoe UI,Arial,sans-serif;color:#1a1a1a">'
            . '<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #e6eef8">'
            . '<div style="background:#0b3d6e;color:#fff;padding:18px 22px;font-weight:800;font-size:18px">Paisible Fly — Agency</div>'
            . '<div style="padding:22px">'
            . '<p style="margin:0 0 12px;font-size:16px">Bonjour ' . $hello . ',</p>'
            . '<p style="margin:0 0 12px;line-height:1.55">Votre demande de numéro NIF a bien réussi. Dans 24 heures, votre numéro NIF sera disponible afin de poursuivre le reste de votre demande de passeport.</p>'
            . '<p style="margin:0 0 18px;line-height:1.55">Conservez votre code <strong style="color:#0b3d6e;letter-spacing:.04em">' . $safeCode . '</strong>.</p>'
            . '<p style="margin:0 0 8px;text-align:center"><a href="' . htmlspecialchars($check, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#f93835;color:#fff;text-decoration:none;font-weight:800;padding:12px 22px;border-radius:999px">Vérifier NIF</a></p>'
            . '</div></div></div>';
        $subject = 'Demande NIF reçue — ' . $code;
        if (method_exists('PfMail', 'createMailer')) {
            $m = PfMail::createMailer();
            $m->clearAddresses();
            if (method_exists($m, 'clearBCCs')) {
                $m->clearBCCs();
            }
            if (method_exists($m, 'clearAttachments')) {
                $m->clearAttachments();
            }
            $m->addAddress($email, $nom !== '' ? $nom : $email);
            $m->Subject = $subject;
            $m->isHTML(true);
            $m->Body = $html;
            $m->AltBody = 'Votre demande de numéro NIF a bien réussi. Code ' . $code . '. Dans 24 heures, votre numéro NIF sera disponible. Vérifier : ' . $check;
            if ($pdfPath !== '' && is_file($pdfPath)) {
                $m->addAttachment($pdfPath, 'Demande-NIF-' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.pdf', 'base64', 'application/pdf');
            }
            $m->send();
            return;
        }
        if (method_exists('PfMail', 'sendHtml')) {
            $atts = ($pdfPath !== '' && is_file($pdfPath)) ? [$pdfPath] : [];
            PfMail::sendHtml($email, $nom !== '' ? $nom : $email, $subject, $html, $atts);
        }
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function formMailHtml(string $code, array $payload): string
    {
        $pdfCls = __DIR__ . '/PfNifPdf.php';
        if (is_file($pdfCls) && !class_exists('PfNifPdf', false)) {
            require_once $pdfCls;
        }
        $rows = [['Code dossier', $code]];
        if (class_exists('PfNifPdf', false)) {
            foreach (PfNifPdf::rows($payload) as $row) {
                $rows[] = [(string) $row[0], (string) $row[1]];
            }
        }
        $body = '';
        foreach ($rows as $i => $row) {
            $bg = $i % 2 === 0 ? '#f8fbff' : '#ffffff';
            $body .= '<tr>'
                . '<td style="padding:10px 12px;border-bottom:1px solid #e6eef8;width:38%;color:#5c5c5c;font-weight:700;font-size:13px;background:' . $bg . '">'
                . htmlspecialchars($row[0], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="padding:10px 12px;border-bottom:1px solid #e6eef8;color:#151515;font-size:14px;background:' . $bg . '">'
                . htmlspecialchars($row[1], ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }
        $safe = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        return '<div style="margin:0;padding:24px 12px;background:#f4f7fb;font-family:Segoe UI,Arial,sans-serif">'
            . '<div style="max-width:640px;margin:0 auto;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #e6eef8">'
            . '<div style="background:#0b3d6e;color:#fff;padding:16px 20px">'
            . '<div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;opacity:.8">Paisible Fly — Agency</div>'
            . '<div style="font-size:20px;font-weight:800;margin-top:4px">Nouvelle demande NIF</div>'
            . '<div style="margin-top:6px;font-weight:800;letter-spacing:.04em;color:#fecaca">' . $safe . '</div>'
            . '</div>'
            . '<div style="height:4px;background:linear-gradient(90deg,#007fff,#f7d618,#ce1021)"></div>'
            . '<table role="presentation" style="border-collapse:collapse;width:100%">' . $body . '</table>'
            . '<p style="margin:0;padding:14px 20px 18px;color:#5c5c5c;font-size:12px">110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa</p>'
            . '</div></div>';
    }

    public static function saveUploadedPiece(string $code, array $file): string
    {
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext === '' || !preg_match('/^(jpe?g|png|webp|heic|heif)$/', $ext)) {
            $ext = 'jpg';
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
        $dest = self::dataDir() . '/pieces/' . $safe . '.' . $ext;
        if (!@move_uploaded_file((string) $file['tmp_name'], $dest)) {
            if (!@copy((string) $file['tmp_name'], $dest)) {
                throw new RuntimeException('Impossible d’enregistrer la pièce jointe.');
            }
        }
        return $dest;
    }

    /** Photo du demandeur (portrait), distincte de la pièce d'identité. */
    public static function saveUploadedPhoto(string $code, array $file): string
    {
        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('La photo est obligatoire.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('La photo est obligatoire.');
        }
        if ((int) ($file['size'] ?? 0) > 10 * 1024 * 1024) {
            throw new RuntimeException('La photo dépasse 10 MB.');
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext === '' || !preg_match('/^(jpe?g|png|webp|heic|heif)$/', $ext)) {
            $ext = 'jpg';
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
        $dest = self::dataDir() . '/pieces/' . $safe . '-photo.' . $ext;
        if (!@move_uploaded_file($tmp, $dest)) {
            if (!@copy($tmp, $dest)) {
                throw new RuntimeException('Impossible d’enregistrer la photo.');
            }
        }
        return $dest;
    }

    /** Preuve de paiement (image ou PDF). */
    public static function saveUploadedProof(string $code, array $file): string
    {
        $dir = self::dataDir() . '/preuves';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext === '' || !preg_match('/^(jpe?g|png|webp|pdf|heic|heif)$/', $ext)) {
            $ext = 'jpg';
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
        $dest = $dir . '/' . $safe . '-preuve.' . $ext;
        if (!@move_uploaded_file((string) $file['tmp_name'], $dest)) {
            if (!@copy((string) $file['tmp_name'], $dest)) {
                throw new RuntimeException('Impossible d’enregistrer la preuve de paiement.');
            }
        }
        return $dest;
    }

    public static function normalizeCode(string $raw): string
    {
        $s = strtoupper(trim($raw));
        $s = preg_replace('/\s+/', '', $s);
        $s = preg_replace('/[^A-Z0-9\-]/', '', $s);
        if (preg_match('/^N(\d{3})(\d{3})$/', $s, $m)) {
            return 'N-' . $m[1] . '-' . $m[2];
        }
        if (preg_match('/^N-?(\d{3})-?(\d{3})$/', $s, $m)) {
            return 'N-' . $m[1] . '-' . $m[2];
        }
        return $s;
    }

    /**
     * Liste récente des demandes (admin).
     * @return list<array<string,mixed>>
     */
    public static function listRecent(int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        try {
            $st = self::db()->query(
                'SELECT code, nom, postnom, prenom, email, telephone, status, nif_value, created_at, updated_at
                 FROM nif_demandes
                 ORDER BY datetime(created_at) DESC
                 LIMIT ' . (int) $limit
            );
            $rows = $st ? $st->fetchAll() : [];
            if (is_array($rows)) {
                return $rows;
            }
        } catch (Throwable $e) {
            // fallback JSON ci-dessous
        }
        $out = [];
        foreach (glob(self::dataDir() . '/N-*.json') ?: [] as $file) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
            $out[] = [
                'code' => (string) ($data['code'] ?? ''),
                'nom' => (string) ($payload['nom'] ?? ''),
                'postnom' => (string) ($payload['postnom'] ?? ''),
                'prenom' => (string) ($payload['prenom'] ?? ''),
                'email' => (string) ($payload['email'] ?? ''),
                'telephone' => (string) ($payload['telephone'] ?? ''),
                'status' => (string) ($data['status'] ?? 'pending'),
                'nif_value' => (string) ($data['nif_value'] ?? ''),
                'created_at' => (string) ($data['created_at'] ?? ''),
                'updated_at' => (string) ($data['updated_at'] ?? $data['created_at'] ?? ''),
            ];
        }
        usort($out, static function ($a, $b) {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        return array_slice($out, 0, $limit);
    }

    /** @return array<string,mixed>|null */
    public static function findByCode(string $code): ?array
    {
        $code = self::normalizeCode($code);
        if (!preg_match('/^N-\d{3}-\d{3}$/', $code)) {
            return null;
        }
        try {
            $st = self::db()->prepare('SELECT * FROM nif_demandes WHERE code = ? LIMIT 1');
            $st->execute([$code]);
            $row = $st->fetch();
            if (is_array($row)) {
                if (trim((string) ($row['nif_value'] ?? '')) === '' && !empty($row['payload_json'])) {
                    $pj = json_decode((string) $row['payload_json'], true);
                    if (is_array($pj) && !empty($pj['nif_value'])) {
                        $row['nif_value'] = (string) $pj['nif_value'];
                    }
                    if (is_array($pj) && !empty($pj['notification_pdf'])) {
                        $row['notification_pdf'] = (string) $pj['notification_pdf'];
                    }
                }
                return $row;
            }
        } catch (Throwable $e) {
            // fallback JSON
        }
        $jsonPath = self::dataDir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json';
        if (!is_file($jsonPath)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($jsonPath), true);
        if (!is_array($data)) {
            return null;
        }
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
        return [
            'code' => (string) ($data['code'] ?? $code),
            'nom' => (string) ($payload['nom'] ?? ''),
            'postnom' => (string) ($payload['postnom'] ?? ''),
            'prenom' => (string) ($payload['prenom'] ?? ''),
            'email' => (string) ($payload['email'] ?? ''),
            'telephone' => (string) ($payload['telephone'] ?? ''),
            'status' => (string) ($data['status'] ?? 'pending'),
            'nif_value' => (string) ($data['nif_value'] ?? $payload['nif_value'] ?? ''),
            'created_at' => (string) ($data['created_at'] ?? ''),
            'piece_path' => (string) ($data['piece_path'] ?? ''),
            'pdf_path' => (string) ($data['pdf_path'] ?? ''),
            'notification_pdf' => (string) ($data['notification_pdf'] ?? $payload['notification_pdf'] ?? ''),
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * Fiche admin (infos client + fichiers).
     * @return array<string,mixed>|null
     */
    public static function adminDetail(string $code): ?array
    {
        $row = self::findByCode($code);
        if (!is_array($row)) {
            return null;
        }
        $payload = [];
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }
        $code = (string) ($row['code'] ?? $code);
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
        $pdfPath = trim((string) ($row['pdf_path'] ?? ''));
        if ($pdfPath === '' || !is_file($pdfPath)) {
            $guess = self::dataDir() . '/pdf/' . $safe . '-recap.pdf';
            if (is_file($guess)) {
                $pdfPath = $guess;
            }
        }
        $photoPath = trim((string) ($payload['photo_path'] ?? ''));
        if ($photoPath === '' || !is_file($photoPath)) {
            foreach (glob(self::dataDir() . '/pieces/' . $safe . '-photo.*') ?: [] as $f) {
                if (is_file($f)) {
                    $photoPath = $f;
                    break;
                }
            }
        }
        $agentCode = strtoupper(trim((string) ($payload['agent_code'] ?? '')));
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agentCode)) {
            $agentCode = '';
        }
        $piecePath = trim((string) ($row['piece_path'] ?? ''));
        if ($piecePath === '' || !is_file($piecePath)) {
            foreach (glob(self::dataDir() . '/pieces/' . $safe . '.*') ?: [] as $f) {
                if (is_file($f) && !str_contains($f, $safe . '-photo.')) {
                    $piecePath = $f;
                    break;
                }
            }
        }
        $preuvePath = trim((string) ($payload['preuve_paiement_path'] ?? ''));
        if ($preuvePath === '' || !is_file($preuvePath)) {
            foreach (glob(self::dataDir() . '/preuves/' . $safe . '-preuve.*') ?: [] as $f) {
                if (is_file($f)) {
                    $preuvePath = $f;
                    break;
                }
            }
        }
        if (($preuvePath === '' || !is_file($preuvePath)) && !empty($payload['preuve_paiement'])) {
            $guessPreuve = self::dataDir() . '/preuves/' . basename((string) $payload['preuve_paiement']);
            if (is_file($guessPreuve)) {
                $preuvePath = $guessPreuve;
            }
        }
        $notifPath = trim((string) ($payload['notification_pdf'] ?? ''));
        if ($notifPath === '' || !is_file($notifPath)) {
            $guessNotif = self::dataDir() . '/notifications/' . $safe . '-notification.pdf';
            if (is_file($guessNotif)) {
                $notifPath = $guessNotif;
            }
        }
        $nom = trim((string) ($payload['nom'] ?? $row['nom'] ?? ''));
        $postnom = trim((string) ($payload['postnom'] ?? $row['postnom'] ?? ''));
        $prenom = trim((string) ($payload['prenom'] ?? $row['prenom'] ?? ''));
        $full = trim($prenom . ' ' . $nom . ' ' . $postnom);
        $typePiece = trim((string) ($payload['type_piece'] ?? ''));
        if ($typePiece === '') {
            $typePiece = 'Pièce jointe';
        }
        $st = strtolower(trim((string) ($row['status'] ?? 'pending')));
        $isTermine = in_array($st, ['termine', 'terminé', 'completed', 'done'], true);
        $nifVal = trim((string) ($row['nif_value'] ?? $payload['nif_value'] ?? ''));
        $isReady = $nifVal !== '' || in_array($st, ['ready', 'delivered'], true);
        $payRaw = strtolower(trim((string) ($payload['paiement'] ?? '')));
        $isPaye = in_array($payRaw, ['paye', 'payé', 'paid', 'oui', '1', 'true'], true);
        $bankRaw = strtolower(trim((string) ($payload['bank_paye'] ?? '')));
        $isBank = in_array($bankRaw, ['1', 'oui', 'true', 'paye', 'payé', 'bank'], true);
        $nifCoursRaw = strtolower(trim((string) ($payload['nif_en_cours'] ?? '')));
        $isNifCours = in_array($nifCoursRaw, ['1', 'oui', 'true', 'cours'], true);
        /* NIF publié ⇒ plus « en cours » */
        if ($nifVal !== '') {
            $isNifCours = false;
        }
        $preuveExt = is_file($preuvePath) ? strtolower(pathinfo($preuvePath, PATHINFO_EXTENSION)) : '';
        $preuveLabel = $preuveExt === 'pdf' ? 'Preuve de paiement (PDF)' : 'Preuve de paiement';

        /* Formulaire passeport lié au même NIF délivré → active le bouton admin */
        $hasPpForm = false;
        $ppFormCode = '';
        $ppFormPlan = '';
        if ($nifVal !== '') {
            if (!class_exists('PfPasseportForms', false) && is_file(__DIR__ . '/PfPasseportForms.php')) {
                require_once __DIR__ . '/PfPasseportForms.php';
            }
            if (class_exists('PfPasseportForms', false)) {
                try {
                    $ppMatch = PfPasseportForms::findByNif($nifVal);
                    if (is_array($ppMatch)) {
                        $hasPpForm = true;
                        $ppFormCode = (string) ($ppMatch['code'] ?? '');
                        $ppFormPlan = (string) ($ppMatch['plan_label'] ?? $ppMatch['plan'] ?? '');
                    }
                } catch (Throwable $e) {
                    $hasPpForm = false;
                }
            }
        }

        return [
            'code' => $code,
            'type' => 'nif',
            'nom_complet' => $full !== '' ? $full : '—',
            'nom' => $nom,
            'postnom' => $postnom,
            'prenom' => $prenom,
            'telephone' => (string) ($payload['telephone'] ?? $row['telephone'] ?? ''),
            'email' => (string) ($payload['email'] ?? $row['email'] ?? ''),
            'date_naissance' => (string) ($payload['date_naissance'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'status' => $isTermine ? 'termine' : ($isReady ? 'ready' : 'pending'),
            'status_label' => $isTermine ? 'Terminé' : ($isReady ? 'NIF disponible' : ($isNifCours ? 'En cours' : 'Nouveau')),
            'is_termine' => $isTermine,
            'paiement' => $isPaye ? 'paye' : 'aucun',
            'paiement_label' => $isPaye ? 'Payé' : 'aucun reçu',
            'is_paye' => $isPaye,
            'bank_paye' => $isBank ? '1' : '0',
            'is_bank_paye' => $isBank,
            'nif_en_cours' => $isNifCours ? '1' : '0',
            'is_nif_en_cours' => $isNifCours,
            'nif_value' => $nifVal,
            'has_nif_value' => $nifVal !== '',
            'has_passeport_form' => $hasPpForm,
            'is_formulaire_passeport' => $hasPpForm,
            'passeport_form_code' => $ppFormCode,
            'passeport_form_plan' => $ppFormPlan,
            'type_piece' => $typePiece,
            'provenance' => $agentCode !== '' ? $agentCode : 'nulle',
            'has_photo' => is_file($photoPath),
            'has_pdf' => is_file($pdfPath),
            'has_piece' => is_file($piecePath),
            'has_preuve' => is_file($preuvePath),
            'has_notif_pdf' => is_file($notifPath),
            'pdf_name' => 'Formulaire PDF — ' . $code . '.pdf',
            'piece_name' => $typePiece,
            'preuve_name' => $preuveLabel,
            'notification_ref' => (string) ($payload['notification_ref'] ?? ''),
            'nif_sent_at' => (string) ($payload['nif_sent_at'] ?? ''),
            '_photo_path' => is_file($photoPath) ? $photoPath : '',
            '_pdf_path' => is_file($pdfPath) ? $pdfPath : '',
            '_piece_path' => is_file($piecePath) ? $piecePath : '',
            '_preuve_path' => is_file($preuvePath) ? $preuvePath : '',
            '_notif_path' => is_file($notifPath) ? $notifPath : '',
        ];
    }

    /**
     * Enregistre le NIF, génère la notification PDF, rend le dossier immédiatement disponible.
     * @return array<string,mixed> adminDetail enrichi
     */
    public static function assignNif(string $code, string $nifValue): array
    {
        $code = self::normalizeCode($code);
        $nifRaw = trim(preg_replace('/\s+/', '', $nifValue) ?? '');
        if (!preg_match('/^N-\d{3}-\d{3}$/', $code)) {
            throw new InvalidArgumentException('Code dossier invalide.');
        }
        /* Format strict : 1 lettre MAJ + 7 chiffres + 1 lettre MAJ (ex. H2653536R) */
        if ($nifRaw === '' || preg_match('/[a-z]/', $nifRaw)) {
            throw new InvalidArgumentException(
                'NIF refusé : les lettres doivent être en MAJUSCULES (ex. H2653536R).'
            );
        }
        if (!preg_match('/^[A-Z][0-9]{7}[A-Z]$/', $nifRaw)) {
            if (preg_match('/^[A-Za-z][0-9]{6}[A-Za-z]$/', $nifRaw)) {
                throw new InvalidArgumentException(
                    'NIF refusé : il faut exactement 7 chiffres au milieu (pas 6). Ex. H2653536R.'
                );
            }
            throw new InvalidArgumentException(
                'Format NIF invalide : 1 lettre majuscule + 7 chiffres + 1 lettre majuscule (ex. H2653536R).'
            );
        }
        $nifValue = $nifRaw;

        $row = self::findByCode($code);
        if (!is_array($row)) {
            throw new RuntimeException('Dossier introuvable.');
        }
        $payload = [];
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $now = date('c');
        $seqMeta = self::nextNotificationSequence();
        $dt = new DateTimeImmutable('now');
        $dateFr = $dt->format('d/m/Y'); /* ex. 22/07/2026 */
        $dateLine = 'Kinshasa, le ' . $dateFr;
        $year = (int) $dt->format('Y');
        $ref = sprintf(
            'N°%02d/%sP/DGI/DIRAF/DIGR/IM/%d',
            $seqMeta['seq'],
            $seqMeta['middle'],
            $year
        );

        $prenom = trim((string) ($payload['prenom'] ?? $row['prenom'] ?? ''));
        $nom = trim((string) ($payload['nom'] ?? $row['nom'] ?? ''));
        $postnom = trim((string) ($payload['postnom'] ?? $row['postnom'] ?? ''));
        $fullName = trim($prenom . ' ' . $nom . ' ' . $postnom);
        $adresse = self::formatAddress($payload);

        $pdfClassFile = __DIR__ . '/PfNifNotificationPdf.php';
        if (!is_file($pdfClassFile)) {
            throw new RuntimeException(
                'Fichier manquant sur le serveur : includes/PfNifNotificationPdf.php — uploadez-le depuis le ZIP.'
            );
        }
        require_once $pdfClassFile;
        if (!class_exists('PfNifNotificationPdf', false)) {
            throw new RuntimeException('Classe PfNifNotificationPdf introuvable après chargement du fichier.');
        }
        $notifPath = PfNifNotificationPdf::generate([
            'nif' => $nifValue,
            'date_fr' => $dateFr,
            'date_line' => $dateLine,
            'ref' => $ref,
            'nom_complet' => $fullName !== '' ? $fullName : '—',
            'adresse' => $adresse,
            'code' => $code,
        ], $code);

        $payload['nif_value'] = $nifValue;
        $payload['nif_sent_at'] = $now;
        $payload['notification_ref'] = $ref;
        $payload['notification_seq'] = $seqMeta['seq'];
        $payload['notification_pdf'] = $notifPath;
        $payload['notification_date_fr'] = $dateFr;
        /* Envoi NIF ⇒ désactive automatiquement « NIF en cours » */
        $payload['nif_en_cours'] = '0';
        $payload['nif_en_cours_at'] = '';
        /* Envoi NIF = statut Validé automatiquement */
        $statusDone = 'termine';

        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        try {
            $st = self::db()->prepare(
                'UPDATE nif_demandes
                 SET nif_value = ?, status = ?, payload_json = ?, updated_at = ?
                 WHERE code = ?'
            );
            $st->execute([$nifValue, $statusDone, $payloadJson, $now, $code]);
        } catch (Throwable $e) {
            // miroir JSON
        }

        $jsonPath = self::dataDir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json';
        $mirror = [];
        if (is_file($jsonPath)) {
            $mirror = json_decode((string) @file_get_contents($jsonPath), true) ?: [];
        }
        if (!is_array($mirror)) {
            $mirror = [];
        }
        $mirror['code'] = $code;
        $mirror['status'] = $statusDone;
        $mirror['nif_value'] = $nifValue;
        $mirror['payload'] = $payload;
        $mirror['notification_pdf'] = $notifPath;
        $mirror['updated_at'] = $now;
        if (!isset($mirror['created_at'])) {
            $mirror['created_at'] = (string) ($row['created_at'] ?? $now);
        }
        @file_put_contents($jsonPath, json_encode($mirror, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $detail = self::adminDetail($code);
        if (!is_array($detail)) {
            throw new RuntimeException('Dossier mis à jour mais lecture impossible.');
        }
        /* Registre central des NIF délivrés (lettre + 7 chiffres + lettre) + e-mail du dossier */
        $emailForNif = self::normalizeEmail((string) ($row['email'] ?? $payload['email'] ?? ''));
        self::registerIssuedNif($nifValue, $code, $emailForNif);
        if (!class_exists('PfServiceAdminNotif', false) && is_file(__DIR__ . '/PfServiceAdminNotif.php')) {
            require_once __DIR__ . '/PfServiceAdminNotif.php';
        }
        if (class_exists('PfServiceAdminNotif', false)) {
            PfServiceAdminNotif::nifAssigned($code, $nifValue);
        }

        /* WhatsApp : notification NIF + PDF */
        try {
            if (is_file(__DIR__ . '/PfWaNotify.php')) {
                require_once __DIR__ . '/PfWaNotify.php';
                if (class_exists('PfWaNotify', false)) {
                    $phoneWa = trim((string) ($row['telephone'] ?? $payload['telephone'] ?? ''));
                    if ($phoneWa !== '' && is_file($notifPath)) {
                        $caption = PfWaNotify::buildFormAckMessage('Notification NIF', $code, $fullName, $code . '|nif|' . $nifValue);
                        $caption .= "\nVotre NIF : " . $nifValue;
                        PfWaNotify::sendPdfToPhone($phoneWa, $notifPath, $caption);
                    } elseif ($phoneWa !== '') {
                        PfWaNotify::notifyFormAck($phoneWa, 'Notification NIF', $code, $fullName, '', null, 'nif-assign|' . $code);
                    }
                }
            }
        } catch (Throwable $e) {
            /* non bloquant */
        }

        $detail['_notif_path'] = $notifPath;
        $detail['has_notif_pdf'] = is_file($notifPath);
        return $detail;
    }

    /** @return array{seq:int,middle:string} */
    public static function nextNotificationSequence(): array
    {
        $file = self::dataDir() . '/notification-counter.json';
        $data = ['seq' => 0, 'middle_base' => 1196090];
        if (is_file($file)) {
            $raw = json_decode((string) @file_get_contents($file), true);
            if (is_array($raw)) {
                $data['seq'] = (int) ($raw['seq'] ?? 0);
                $data['middle_base'] = (int) ($raw['middle_base'] ?? 1196090);
            }
        }
        $data['seq'] = max(0, (int) $data['seq']) + 1;
        $middleNum = (int) $data['middle_base'] + ($data['seq'] - 1);
        @file_put_contents($file, json_encode([
            'seq' => $data['seq'],
            'middle_base' => (int) $data['middle_base'],
            'updated_at' => date('c'),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return [
            'seq' => $data['seq'],
            'middle' => str_pad((string) $middleNum, 8, '0', STR_PAD_LEFT),
        ];
    }

    public static function formatDateFr(DateTimeInterface $dt): string
    {
        $months = [
            1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
            5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
            9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
        ];
        $m = (int) $dt->format('n');
        return $dt->format('j') . ' ' . ($months[$m] ?? $dt->format('m')) . ' ' . $dt->format('Y');
    }

    /** @param array<string,mixed> $payload */
    public static function formatAddress(array $payload): string
    {
        $parts = array_filter([
            trim((string) ($payload['avenue'] ?? '')),
            trim((string) ($payload['quartier'] ?? '')),
            trim((string) ($payload['commune'] ?? '')),
            trim((string) ($payload['ville'] ?? '')),
            trim((string) ($payload['province'] ?? '')),
        ], static function ($v) {
            return $v !== '';
        });
        return $parts ? implode(', ', $parts) : '—';
    }

    /** Chemin notification PDF (si générée). */
    public static function notificationPdfPath(string $code): string
    {
        $detail = self::adminDetail($code);
        if (!$detail) {
            return '';
        }
        $path = (string) ($detail['_notif_path'] ?? '');
        return ($path !== '' && is_file($path)) ? $path : '';
    }

    /**
     * Met à jour statut / paiement / bank_paye / nif_en_cours (payload + SQLite + JSON).
     * @return array<string,mixed>|null adminDetail
     */
    public static function updateAdminFlags(
        string $code,
        ?bool $termine = null,
        ?bool $paye = null,
        ?bool $bank = null,
        ?bool $nifEnCours = null
    ): ?array {
        $row = self::findByCode($code);
        if (!is_array($row)) {
            return null;
        }
        $code = self::normalizeCode($code);
        $payload = [];
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }
        $status = strtolower(trim((string) ($row['status'] ?? 'pending')));
        if ($termine !== null) {
            $status = $termine ? 'termine' : 'pending';
        }
        if ($paye !== null) {
            $payload['paiement'] = $paye ? 'paye' : 'aucun';
            $payload['paiement_at'] = $paye ? date('c') : '';
        }
        if ($bank !== null) {
            $payload['bank_paye'] = $bank ? '1' : '0';
            $payload['bank_paye_at'] = $bank ? date('c') : '';
        }
        if ($nifEnCours !== null) {
            $existingNif = trim((string) ($row['nif_value'] ?? $payload['nif_value'] ?? ''));
            if ($nifEnCours && $existingNif !== '') {
                throw new InvalidArgumentException(
                    'Impossible d’activer « NIF en cours » : un NIF est déjà publié.'
                );
            }
            $payload['nif_en_cours'] = $nifEnCours ? '1' : '0';
            $payload['nif_en_cours_at'] = $nifEnCours ? date('c') : '';
        }
        $now = date('c');
        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        try {
            $st = self::db()->prepare(
                'UPDATE nif_demandes SET status = ?, payload_json = ?, updated_at = ? WHERE code = ?'
            );
            $st->execute([$status, $payloadJson, $now, $code]);
        } catch (Throwable $e) {
            // continue JSON mirror
        }
        $jsonPath = self::dataDir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json';
        $mirror = [];
        if (is_file($jsonPath)) {
            $mirror = json_decode((string) @file_get_contents($jsonPath), true) ?: [];
        }
        if (!is_array($mirror)) {
            $mirror = [];
        }
        $mirror['code'] = $code;
        $mirror['status'] = $status;
        $mirror['payload'] = $payload;
        $mirror['updated_at'] = $now;
        if (!isset($mirror['created_at'])) {
            $mirror['created_at'] = (string) ($row['created_at'] ?? $now);
        }
        if (!isset($mirror['piece_path'])) {
            $mirror['piece_path'] = (string) ($row['piece_path'] ?? '');
        }
        if (!isset($mirror['pdf_path'])) {
            $mirror['pdf_path'] = (string) ($row['pdf_path'] ?? '');
        }
        @file_put_contents($jsonPath, json_encode($mirror, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return self::adminDetail($code);
    }

    /** Chemin fichier sécurisé (pdf|piece|preuve) ou null. */
    public static function resolveFile(string $code, string $kind): ?array
    {
        $detail = self::adminDetail($code);
        if (!$detail) {
            return null;
        }
        $kind = strtolower(trim($kind));
        $mimeMap = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'webp' => 'image/webp', 'pdf' => 'application/pdf', 'heic' => 'image/heic',
        ];
        if ($kind === 'photo') {
            $path = (string) ($detail['_photo_path'] ?? '');
            if ($path === '' || !is_file($path)) {
                return null;
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if ($ext === '') {
                $ext = 'jpg';
            }
            return [
                'path' => $path,
                'mime' => $mimeMap[$ext] ?? 'image/jpeg',
                'filename' => 'Photo-' . ($detail['code'] ?? $code) . '.' . $ext,
            ];
        }
        if ($kind === 'pdf') {
            $path = (string) ($detail['_pdf_path'] ?? '');
            if ($path === '' || !is_file($path)) {
                return null;
            }
            return [
                'path' => $path,
                'mime' => 'application/pdf',
                'filename' => 'Recap-NIF-' . ($detail['code'] ?? $code) . '.pdf',
            ];
        }
        if ($kind === 'piece') {
            $path = (string) ($detail['_piece_path'] ?? '');
            if ($path === '' || !is_file($path)) {
                return null;
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if ($ext === '') {
                $ext = 'jpg';
            }
            $safeLabel = preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string) ($detail['type_piece'] ?? 'piece'));
            return [
                'path' => $path,
                'mime' => $mimeMap[$ext] ?? 'application/octet-stream',
                'filename' => $safeLabel . '-' . ($detail['code'] ?? $code) . '.' . $ext,
            ];
        }
        if ($kind === 'preuve') {
            $path = (string) ($detail['_preuve_path'] ?? '');
            if ($path === '' || !is_file($path)) {
                return null;
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if ($ext === '') {
                $ext = 'jpg';
            }
            return [
                'path' => $path,
                'mime' => $mimeMap[$ext] ?? 'application/octet-stream',
                'filename' => 'Preuve-paiement-' . ($detail['code'] ?? $code) . '.' . $ext,
            ];
        }
        if ($kind === 'notif' || $kind === 'notification') {
            $path = (string) ($detail['_notif_path'] ?? '');
            if ($path === '' || !is_file($path)) {
                return null;
            }
            return [
                'path' => $path,
                'mime' => 'application/pdf',
                'filename' => 'Notification-NIF-' . ($detail['code'] ?? $code) . '.pdf',
            ];
        }
        return null;
    }
}
