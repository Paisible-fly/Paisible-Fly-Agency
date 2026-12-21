<?php
/**
 * Stockage demandes Passeport Standard — code PS-XXX-XXX
 */
class PfPasseportStandardStore
{
    /** Prix par défaut (province / Standard) — préférer priceFor() */
    public const PRICE = '200 USD';

    /** Tarifs Kinshasa = blocs passeport.php ; hors Kinshasa = tarifs province */
    public const PRICES_KINSHASA = [
        'basic' => 230,
        'standard' => 170,
        'premium' => 300,
    ];
    public const PRICES_PROVINCE = [
        'basic' => 250,
        'standard' => 200,
        'premium' => 350,
    ];

    public const CONFIRM_URL = 'https://paisiblefly.com/ps-confirmation.php';
    public const ACCOUNT_URL = 'https://paisiblefly.com/utilisateurs.php';
    public const RDV_URL = 'https://paisiblefly.com/rendez-vous.php';
    public const PAY_URL = 'https://paisiblefly.com/paiement.php';

    /**
     * Prix affiché / facturé selon localisation et formule.
     * Kinshasa → tarifs passeport.php ; autre lieu → 250 / 200 / 350.
     */
    public static function priceFor(string $plan = 'standard', string $localisation = ''): string
    {
        $plan = strtolower(trim($plan));
        if (!isset(self::PRICES_KINSHASA[$plan])) {
            $plan = 'standard';
        }
        $isKinshasa = (strcasecmp(trim($localisation), 'Kinshasa') === 0);
        $table = $isKinshasa ? self::PRICES_KINSHASA : self::PRICES_PROVINCE;
        return ((int) $table[$plan]) . ' USD';
    }

    public static function priceAmount(string $plan = 'standard', string $localisation = ''): int
    {
        return (int) preg_replace('/\D+/', '', self::priceFor($plan, $localisation));
    }

    /** @var PDO|null */
    private static $pdo = null;

    public static function dataDir(): string
    {
        $dir = dirname(__DIR__) . '/generated/passeport-standard';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        foreach (['preuves', 'pdf'] as $sub) {
            $p = $dir . '/' . $sub;
            if (!is_dir($p)) {
                @mkdir($p, 0755, true);
            }
        }
        return $dir;
    }

    public static function db(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $path = self::dataDir() . '/passeport-standard.sqlite';
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS ps_demandes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT NOT NULL UNIQUE,
                nom TEXT NOT NULL,
                postnom TEXT NOT NULL,
                prenom TEXT NOT NULL,
                email TEXT NOT NULL,
                telephone TEXT NOT NULL,
                nif TEXT,
                payload_json TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT \'pending\',
                declared_paid INTEGER NOT NULL DEFAULT 0,
                proof_path TEXT,
                pdf_path TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        self::ensureColumn($pdo, 'declared_paid', 'INTEGER NOT NULL DEFAULT 0');
        self::ensureColumn($pdo, 'proof_path', 'TEXT');
        self::ensureColumn($pdo, 'pdf_path', 'TEXT');
        self::$pdo = $pdo;
        return $pdo;
    }

    private static function ensureColumn(PDO $pdo, string $name, string $ddl): void
    {
        $cols = $pdo->query('PRAGMA table_info(ps_demandes)')->fetchAll();
        foreach ($cols as $c) {
            if (($c['name'] ?? '') === $name) {
                return;
            }
        }
        $pdo->exec('ALTER TABLE ps_demandes ADD COLUMN ' . $name . ' ' . $ddl);
    }

    public static function normalizeCode(string $raw): string
    {
        $s = strtoupper(trim($raw));
        $s = preg_replace('/\s+/', '', $s) ?? $s;
        if (preg_match('/^PS-?(\d{3})-?(\d{3})$/', $s, $m)) {
            return 'PS-' . $m[1] . '-' . $m[2];
        }
        return $s;
    }

    public static function codeExists(string $code): bool
    {
        $code = self::normalizeCode($code);
        $st = self::db()->prepare('SELECT 1 FROM ps_demandes WHERE code = ? LIMIT 1');
        $st->execute([$code]);
        return (bool) $st->fetchColumn();
    }

    public static function generateCode(): string
    {
        for ($i = 0; $i < 120; $i++) {
            $code = sprintf('PS-%03d-%03d', random_int(100, 999), random_int(100, 999));
            if (!self::codeExists($code)) {
                return $code;
            }
        }
        throw new RuntimeException('Impossible de générer un code PS unique.');
    }

    public static function followUrl(string $code): string
    {
        return self::CONFIRM_URL . '?code=' . rawurlencode(self::normalizeCode($code));
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function insert(string $code, array $payload, ?string $pdfPath = null): void
    {
        $code = self::normalizeCode($code);
        $now = date('c');
        $declared = (strtolower((string) ($payload['deja-paye'] ?? $payload['deja_paye'] ?? '')) === 'oui') ? 1 : 0;
        $st = self::db()->prepare(
            'INSERT INTO ps_demandes
            (code, nom, postnom, prenom, email, telephone, nif, payload_json, status, declared_paid, pdf_path, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'pending\', ?, ?, ?, ?)'
        );
        $st->execute([
            $code,
            (string) ($payload['nom'] ?? ''),
            (string) ($payload['post-nom'] ?? $payload['postnom'] ?? ''),
            (string) ($payload['prenom'] ?? ''),
            strtolower((string) ($payload['email'] ?? '')),
            (string) ($payload['telephone'] ?? ''),
            strtoupper((string) ($payload['nif'] ?? '')),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            $declared,
            $pdfPath,
            $now,
            $now,
        ]);
        self::writeMirror($code, [
            'code' => $code,
            'status' => 'pending',
            'declared_paid' => $declared,
            'created_at' => $now,
            'payload' => $payload,
            'pdf_path' => $pdfPath,
        ]);
        if (!class_exists('PfServiceAdminNotif', false) && is_file(__DIR__ . '/PfServiceAdminNotif.php')) {
            require_once __DIR__ . '/PfServiceAdminNotif.php';
        }
        if (class_exists('PfServiceAdminNotif', false)) {
            PfServiceAdminNotif::passportSubmitted('standard', $code, $payload);
        }
    }

    public static function findByCode(string $code): ?array
    {
        $code = self::normalizeCode($code);
        if (!preg_match('/^PS-\d{3}-\d{3}$/', $code)) {
            return null;
        }
        $st = self::db()->prepare('SELECT * FROM ps_demandes WHERE code = ? LIMIT 1');
        $st->execute([$code]);
        $row = $st->fetch();
        return is_array($row) ? $row : null;
    }

    public static function setPdfPath(string $code, string $pdfPath): void
    {
        $code = self::normalizeCode($code);
        $st = self::db()->prepare('UPDATE ps_demandes SET pdf_path = ?, updated_at = ? WHERE code = ?');
        $st->execute([$pdfPath, date('c'), $code]);
        $row = self::findByCode($code);
        if ($row) {
            $payload = json_decode((string) ($row['payload_json'] ?? '{}'), true) ?: [];
            self::writeMirror($code, [
                'code' => $code,
                'status' => $row['status'] ?? 'pending',
                'declared_paid' => (int) ($row['declared_paid'] ?? 0),
                'created_at' => $row['created_at'] ?? date('c'),
                'payload' => $payload,
                'pdf_path' => $pdfPath,
                'proof_path' => $row['proof_path'] ?? null,
            ]);
        }
    }

    public static function savePaymentProof(string $code, array $file): string
    {
        $code = self::normalizeCode($code);
        $row = self::findByCode($code);
        if (!$row) {
            throw new RuntimeException('Dossier introuvable.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Échec du téléversement de la preuve.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('Fichier invalide.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 10 * 1024 * 1024) {
            throw new RuntimeException('La preuve doit faire moins de 10 Mo.');
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!preg_match('/^(jpe?g|png|webp|pdf)$/', $ext)) {
            throw new RuntimeException('Formats acceptés : JPG, PNG, WEBP, PDF.');
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', $code);
        $dest = self::dataDir() . '/preuves/' . $safe . '-preuve.' . $ext;
        if (!@move_uploaded_file($tmp, $dest)) {
            throw new RuntimeException('Impossible d’enregistrer la preuve.');
        }
        $st = self::db()->prepare(
            'UPDATE ps_demandes SET proof_path = ?, declared_paid = 1, status = ?, updated_at = ? WHERE code = ?'
        );
        $st->execute([$dest, 'proof_uploaded', date('c'), $code]);
        if (!class_exists('PfServiceAdminNotif', false) && is_file(__DIR__ . '/PfServiceAdminNotif.php')) {
            require_once __DIR__ . '/PfServiceAdminNotif.php';
        }
        if (class_exists('PfServiceAdminNotif', false)) {
            PfServiceAdminNotif::passportProof('standard', $code, is_array($row) ? $row : []);
        }
        return $dest;
    }

    /** @param array<string,mixed> $data */
    private static function writeMirror(string $code, array $data): void
    {
        $jsonPath = self::dataDir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json';
        @file_put_contents($jsonPath, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }
}
