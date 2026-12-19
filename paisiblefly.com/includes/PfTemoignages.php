<?php
/**
 * Témoignages clients — SQLite (défaut) ou MySQL si config db est complète.
 */
class PfTemoignages
{
    public const CATEGORIES = [
        'vol' => 'Billets d\'avion',
        'fret' => 'Fret / Cargo',
        'tourisme' => 'Tourisme',
        'reservation' => 'Réservation',
        'passeport' => 'Passeport',
        'visa' => 'Visa / Immigration',
        'autre' => 'Autre',
    ];

    /** @var PDO|null */
    private static $pdo = null;

    public static function cfg(): array
    {
        $file = dirname(__DIR__) . '/config/config.php';
        if (is_file($file)) {
            try {
                $c = require $file;
                if (is_array($c)) {
                    return $c;
                }
            } catch (Throwable $e) {
            }
        }
        return [];
    }

    public static function dataDir(): string
    {
        $dir = dirname(__DIR__) . '/generated/temoignages';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $media = $dir . '/media';
        if (!is_dir($media)) {
            @mkdir($media, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Deny from all\n");
        }
        return $dir;
    }

    public static function mediaDir(): string
    {
        return self::dataDir() . '/media';
    }

    public static function db(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $cfg = self::cfg();
        $db = is_array($cfg['db'] ?? null) ? $cfg['db'] : [];
        $driver = strtolower(trim((string) ($db['driver'] ?? 'sqlite')));
        $name = trim((string) ($db['name'] ?? ''));
        $user = trim((string) ($db['user'] ?? ''));
        if ($driver === 'mysql' && $name !== '' && $user !== '') {
            $host = trim((string) ($db['host'] ?? 'localhost'));
            $pass = (string) ($db['pass'] ?? '');
            $dsn = 'mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4';
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } else {
            $path = self::dataDir() . '/temoignages.sqlite';
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        }
        self::ensureSchema($pdo);
        self::$pdo = $pdo;
        self::seedIfEmpty($pdo);
        return $pdo;
    }

    private static function isMysql(PDO $pdo): bool
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    private static function ensureSchema(PDO $pdo): void
    {
        if (self::isMysql($pdo)) {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS pf_temoignages (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    nom VARCHAR(120) NOT NULL,
                    destination VARCHAR(160) NOT NULL DEFAULT "",
                    note TINYINT UNSIGNED NOT NULL DEFAULT 5,
                    categorie VARCHAR(40) NOT NULL DEFAULT "autre",
                    message TEXT NOT NULL,
                    media_path VARCHAR(255) DEFAULT NULL,
                    media_type VARCHAR(20) DEFAULT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT "pending",
                    verified TINYINT(1) NOT NULL DEFAULT 0,
                    featured TINYINT(1) NOT NULL DEFAULT 0,
                    ip VARCHAR(64) DEFAULT NULL,
                    created_at DATETIME NOT NULL,
                    moderated_at DATETIME DEFAULT NULL,
                    INDEX idx_status (status),
                    INDEX idx_cat (categorie),
                    INDEX idx_featured (featured)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            return;
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS pf_temoignages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                destination TEXT NOT NULL DEFAULT "",
                note INTEGER NOT NULL DEFAULT 5,
                categorie TEXT NOT NULL DEFAULT "autre",
                message TEXT NOT NULL,
                media_path TEXT,
                media_type TEXT,
                status TEXT NOT NULL DEFAULT "pending",
                verified INTEGER NOT NULL DEFAULT 0,
                featured INTEGER NOT NULL DEFAULT 0,
                ip TEXT,
                created_at TEXT NOT NULL,
                moderated_at TEXT
            )'
        );
    }

    private static function seedIfEmpty(PDO $pdo): void
    {
        $n = (int) $pdo->query('SELECT COUNT(*) FROM pf_temoignages')->fetchColumn();
        if ($n > 0) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $seeds = [
            [
                'nom' => 'Grace M.',
                'destination' => 'Paris, France',
                'note' => 5,
                'categorie' => 'vol',
                'message' => 'Billet trouvé rapidement et accompagnement jusqu’à l’aéroport. Équipe professionnelle et rassurante.',
                'featured' => 1,
                'verified' => 1,
            ],
            [
                'nom' => 'Jonathan N.',
                'destination' => 'Dubaï – Kinshasa (Cargo)',
                'note' => 5,
                'categorie' => 'fret',
                'message' => 'Mon colis cargo est arrivé dans les délais annoncés. Suivi clair et communication régulière.',
                'featured' => 1,
                'verified' => 1,
            ],
            [
                'nom' => 'Sarah K.',
                'destination' => 'Istanbul, Turquie',
                'note' => 5,
                'categorie' => 'tourisme',
                'message' => 'Voyage de rêve organisé de A à Z. Visa, hôtel et transferts : tout était impeccable.',
                'featured' => 1,
                'verified' => 1,
            ],
            [
                'nom' => 'Patrick L.',
                'destination' => 'Kinshasa',
                'note' => 4,
                'categorie' => 'passeport',
                'message' => 'Dossier passeport traité avec sérieux. Je recommande Paisible Fly pour la transparence.',
                'featured' => 0,
                'verified' => 1,
            ],
            [
                'nom' => 'Divine T.',
                'destination' => 'Bruxelles, Belgique',
                'note' => 5,
                'categorie' => 'visa',
                'message' => 'Assistance visa claire, rendez-vous bien géré. Merci à toute l’équipe !',
                'featured' => 1,
                'verified' => 1,
            ],
        ];
        $st = $pdo->prepare(
            'INSERT INTO pf_temoignages
            (nom, destination, note, categorie, message, media_path, media_type, status, verified, featured, ip, created_at, moderated_at)
            VALUES (?, ?, ?, ?, ?, NULL, NULL, \'approved\', ?, ?, NULL, ?, ?)'
        );
        foreach ($seeds as $s) {
            $st->execute([
                $s['nom'],
                $s['destination'],
                (int) $s['note'],
                $s['categorie'],
                $s['message'],
                (int) $s['verified'],
                (int) $s['featured'],
                $now,
                $now,
            ]);
        }
    }

    public static function normalizeCategory(string $raw): string
    {
        $c = strtolower(trim($raw));
        $map = [
            'vol' => 'vol', 'billets' => 'vol', 'avion' => 'vol', 'flight' => 'vol',
            'fret' => 'fret', 'cargo' => 'fret',
            'tourisme' => 'tourisme', 'tourism' => 'tourisme',
            'reservation' => 'reservation', 'réservation' => 'reservation',
            'passeport' => 'passeport',
            'visa' => 'visa', 'immigration' => 'visa',
            'autre' => 'autre',
        ];
        return $map[$c] ?? (isset(self::CATEGORIES[$c]) ? $c : 'autre');
    }

    public static function categoryLabel(string $cat): string
    {
        $cat = self::normalizeCategory($cat);
        return self::CATEGORIES[$cat] ?? self::CATEGORIES['autre'];
    }

    /** @return list<array<string,mixed>> */
    public static function listApproved(?string $category = null, int $limit = 60): array
    {
        $pdo = self::db();
        $limit = max(1, min(120, $limit));
        if ($category !== null && $category !== '' && $category !== 'tous') {
            $cat = self::normalizeCategory($category);
            $st = $pdo->prepare(
                'SELECT * FROM pf_temoignages WHERE status = \'approved\' AND categorie = ?
                 ORDER BY featured DESC, created_at DESC LIMIT ' . $limit
            );
            $st->execute([$cat]);
        } else {
            $st = $pdo->query(
                'SELECT * FROM pf_temoignages WHERE status = \'approved\'
                 ORDER BY featured DESC, created_at DESC LIMIT ' . $limit
            );
        }
        $rows = $st->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /** @return list<array<string,mixed>> */
    public static function listFeatured(int $limit = 8): array
    {
        $pdo = self::db();
        $limit = max(1, min(20, $limit));
        $st = $pdo->query(
            'SELECT * FROM pf_temoignages WHERE status = \'approved\' AND featured = 1
             ORDER BY created_at DESC LIMIT ' . $limit
        );
        $rows = $st->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /** @return list<array<string,mixed>> */
    public static function listPending(int $limit = 50): array
    {
        $pdo = self::db();
        $limit = max(1, min(100, $limit));
        $st = $pdo->query(
            'SELECT * FROM pf_temoignages WHERE status = \'pending\'
             ORDER BY created_at DESC LIMIT ' . $limit
        );
        $rows = $st->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /** @return array{count:int,avg:float,recommend:int,verified:int} */
    public static function stats(): array
    {
        $pdo = self::db();
        $row = $pdo->query(
            'SELECT COUNT(*) AS c,
                    COALESCE(AVG(note), 0) AS a,
                    SUM(CASE WHEN note >= 4 THEN 1 ELSE 0 END) AS r,
                    SUM(CASE WHEN verified = 1 THEN 1 ELSE 0 END) AS v
             FROM pf_temoignages WHERE status = \'approved\''
        )->fetch();
        $count = (int) ($row['c'] ?? 0);
        $avg = round((float) ($row['a'] ?? 0), 1);
        $rec = $count > 0 ? (int) round(((int) ($row['r'] ?? 0) / $count) * 100) : 0;
        return [
            'count' => $count,
            'avg' => $avg,
            'recommend' => $rec,
            'verified' => (int) ($row['v'] ?? 0),
        ];
    }

    /**
     * @param array{nom:string,destination:string,note:int,categorie:string,message:string,media_path?:?string,media_type?:?string,ip?:?string} $data
     * @return array{ok:bool,id?:int,message:string}
     */
    public static function submit(array $data): array
    {
        $nom = trim((string) ($data['nom'] ?? ''));
        $destination = trim((string) ($data['destination'] ?? ''));
        $message = trim((string) ($data['message'] ?? ''));
        $note = (int) ($data['note'] ?? 0);
        $cat = self::normalizeCategory((string) ($data['categorie'] ?? 'autre'));
        if (function_exists('mb_strlen')) {
            $nomOk = mb_strlen($nom) >= 2 && mb_strlen($nom) <= 120;
            $msgOk = mb_strlen($message) >= 20 && mb_strlen($message) <= 2000;
        } else {
            $nomOk = strlen($nom) >= 2 && strlen($nom) <= 120;
            $msgOk = strlen($message) >= 20 && strlen($message) <= 2000;
        }
        if (!$nomOk) {
            return ['ok' => false, 'message' => 'Indiquez votre nom complet.'];
        }
        if ($destination === '') {
            return ['ok' => false, 'message' => 'Indiquez la destination du voyage.'];
        }
        if ($note < 1 || $note > 5) {
            return ['ok' => false, 'message' => 'Choisissez une note de 1 à 5 étoiles.'];
        }
        if (!$msgOk) {
            return ['ok' => false, 'message' => 'Le témoignage doit contenir entre 20 et 2000 caractères.'];
        }

        $pdo = self::db();
        $st = $pdo->prepare(
            'INSERT INTO pf_temoignages
            (nom, destination, note, categorie, message, media_path, media_type, status, verified, featured, ip, created_at, moderated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, \'pending\', 0, 0, ?, ?, NULL)'
        );
        $st->execute([
            $nom,
            $destination,
            $note,
            $cat,
            $message,
            $data['media_path'] ?? null,
            $data['media_type'] ?? null,
            $data['ip'] ?? null,
            date('Y-m-d H:i:s'),
        ]);
        $id = (int) $pdo->lastInsertId();
        return ['ok' => true, 'id' => $id, 'message' => 'Merci ! Votre avis est en cours de modération.'];
    }

    public static function setStatus(int $id, string $status, bool $featured = false, bool $verified = false): bool
    {
        $status = strtolower($status);
        if (!in_array($status, ['approved', 'rejected', 'pending'], true)) {
            return false;
        }
        $pdo = self::db();
        $st = $pdo->prepare(
            'UPDATE pf_temoignages SET status = ?, featured = ?, verified = ?, moderated_at = ? WHERE id = ?'
        );
        $st->execute([
            $status,
            $featured ? 1 : 0,
            $verified ? 1 : 0,
            date('Y-m-d H:i:s'),
            $id,
        ]);
        return $st->rowCount() > 0;
    }

    public static function find(int $id): ?array
    {
        $st = self::db()->prepare('SELECT * FROM pf_temoignages WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        return is_array($row) ? $row : null;
    }

    public static function mediaPublicUrl(string $filename): string
    {
        $filename = basename($filename);
        return '/temoignages.php?media=' . rawurlencode($filename);
    }

    public static function safeMediaName(string $raw): string
    {
        $raw = basename($raw);
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $raw)) {
            return '';
        }
        return $raw;
    }

    /**
     * @return array{ok:bool,path?:string,type?:string,message?:string}
     */
    public static function storeUpload(?array $file): array
    {
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true];
        }
        if ((int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Échec du téléversement du média.'];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        $name = (string) ($file['name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'message' => 'Fichier invalide.'];
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $imageExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $videoExt = ['mp4', 'webm', 'mov'];
        if (in_array($ext, $imageExt, true)) {
            if ($size > 5 * 1024 * 1024) {
                return ['ok' => false, 'message' => 'Photo trop lourde (max 5 Mo).'];
            }
            $type = 'image';
        } elseif (in_array($ext, $videoExt, true)) {
            if ($size > 40 * 1024 * 1024) {
                return ['ok' => false, 'message' => 'Vidéo trop lourde (max 40 Mo).'];
            }
            $type = 'video';
        } else {
            return ['ok' => false, 'message' => 'Formats acceptés : JPG, PNG, WEBP, MP4, WEBM.'];
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        $okMime = [
            'image/jpeg', 'image/png', 'image/webp', 'image/gif',
            'video/mp4', 'video/webm', 'video/quicktime',
        ];
        if (!in_array($mime, $okMime, true)) {
            return ['ok' => false, 'message' => 'Type de fichier non autorisé.'];
        }
        $safe = 't' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = self::mediaDir() . '/' . $safe;
        if (!@move_uploaded_file($tmp, $dest)) {
            return ['ok' => false, 'message' => 'Impossible d’enregistrer le média.'];
        }
        return ['ok' => true, 'path' => $safe, 'type' => $type];
    }
}
