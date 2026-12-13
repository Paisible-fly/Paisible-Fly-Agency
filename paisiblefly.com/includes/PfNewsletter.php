<?php
/**
 * Newsletter Paisible Fly (remplace Hostinger Reach).
 * Stockage : generated/newsletter-subscribers.json
 *  - subscribers, codes, campaigns
 */
declare(strict_types=1);

class PfNewsletter
{
    public static function dataFile(): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false)) {
                try {
                    $dir = PfAgentAi::generatedDir();
                } catch (Throwable $e) {
                    $dir = $root . '/generated';
                }
            }
        }
        $candidates = [
            rtrim(str_replace('\\', '/', $dir), '/') . '/newsletter-subscribers.json',
            $root . '/generated/newsletter-subscribers.json',
            $root . '/_recover/newsletter-subscribers.json',
            $root . '/_nif_recover/newsletter-subscribers.json',
        ];
        $best = $candidates[0];
        $bestScore = -1;
        foreach (array_unique($candidates) as $file) {
            if (!is_file($file)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($file), true);
            if (!is_array($raw)) {
                continue;
            }
            $score = count($raw['subscribers'] ?? []) + count($raw['codes'] ?? []) + count($raw['campaigns'] ?? []);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $file;
            }
        }
        $outDir = dirname($best);
        if (!is_dir($outDir)) {
            @mkdir($outDir, 0755, true);
        }
        return $best;
    }

    /** @return array{subscribers:list,codes:list,campaigns:list,updated_at?:string} */
    private static function emptyData(): array
    {
        return [
            'subscribers' => [],
            'codes' => [],
            'campaigns' => [],
            'hidden_offers' => [],
        ];
    }

    /**
     * @return array{subscribers:list,codes:list,campaigns:list,updated_at?:string}
     */
    public static function load(): array
    {
        $file = self::dataFile();
        if (!is_file($file)) {
            return self::emptyData();
        }
        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return self::emptyData();
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return self::emptyData();
        }
        if (!isset($data['subscribers']) || !is_array($data['subscribers'])) {
            $data['subscribers'] = [];
        }
        if (!isset($data['codes']) || !is_array($data['codes'])) {
            $data['codes'] = [];
        }
        if (!isset($data['campaigns']) || !is_array($data['campaigns'])) {
            $data['campaigns'] = [];
        }
        if (!isset($data['hidden_offers']) || !is_array($data['hidden_offers'])) {
            $data['hidden_offers'] = [];
        }
        return $data;
    }

    /** @param array{subscribers?:list,codes?:list,campaigns?:list} $data */
    private static function saveLocked($fp, array $data): bool
    {
        $data['subscribers'] = array_values($data['subscribers'] ?? []);
        $data['codes'] = array_values($data['codes'] ?? []);
        $data['campaigns'] = array_values($data['campaigns'] ?? []);
        $data['updated_at'] = gmdate('c');
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            return false;
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, $json);
        fflush($fp);
        return true;
    }

    /**
     * @template T
     * @param callable(array):T $fn
     * @return T
     */
    private static function withLock(callable $fn)
    {
        $file = self::dataFile();
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            throw new RuntimeException('Impossible d’ouvrir le stockage newsletter.');
        }
        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Serveur occupé. Réessayez.');
            }
            rewind($fp);
            $raw = stream_get_contents($fp);
            $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if (!is_array($data)) {
                $data = self::emptyData();
            }
            if (!isset($data['subscribers']) || !is_array($data['subscribers'])) {
                $data['subscribers'] = [];
            }
            if (!isset($data['codes']) || !is_array($data['codes'])) {
                $data['codes'] = [];
            }
            if (!isset($data['campaigns']) || !is_array($data['campaigns'])) {
                $data['campaigns'] = [];
            }
            return $fn($fp, $data);
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /** @return list<array{id:string,prenom:string,email:string,created_at:string,ip:string}> */
    public static function all(): array
    {
        return array_values(self::load()['subscribers']);
    }

    public static function count(): int
    {
        return count(self::all());
    }

    /**
     * @return array{ok:bool,message:string,count?:int,duplicate?:bool}
     */
    public static function subscribe(string $prenom, string $email, string $ip = '', string $source = ''): array
    {
        $prenom = trim(preg_replace('/\s+/u', ' ', $prenom) ?? '');
        $email = strtolower(trim($email));
        $source = preg_replace('/[^a-z0-9_\-]/i', '', strtolower(trim($source))) ?: '';

        if ($prenom === '' || mb_strlen($prenom) < 2) {
            return ['ok' => false, 'message' => 'Veuillez indiquer votre prénom.'];
        }
        if ($email === '' || !self::isSendableEmail($email)) {
            return ['ok' => false, 'message' => 'Adresse e-mail invalide.'];
        }
        if (mb_strlen($prenom) > 80 || mb_strlen($email) > 180) {
            return ['ok' => false, 'message' => 'Données trop longues.'];
        }

        try {
            return self::withLock(static function ($fp, array $data) use ($prenom, $email, $ip, $source): array {
                foreach ($data['subscribers'] as &$row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    if (strtolower((string) ($row['email'] ?? '')) === $email) {
                        $changed = false;
                        if ($prenom !== '' && trim((string) ($row['prenom'] ?? '')) !== $prenom) {
                            $row['prenom'] = $prenom;
                            $changed = true;
                        }
                        if ($source !== '' && empty($row['source'])) {
                            $row['source'] = $source;
                            $changed = true;
                        }
                        if ($changed) {
                            self::saveLocked($fp, $data);
                        }
                        return [
                            'ok' => true,
                            'message' => 'Vous êtes déjà inscrit(e). Merci !',
                            'duplicate' => true,
                            'count' => count($data['subscribers']),
                        ];
                    }
                }
                unset($row);
                $entry = [
                    'id' => bin2hex(random_bytes(8)),
                    'prenom' => $prenom,
                    'email' => $email,
                    'created_at' => gmdate('c'),
                    'ip' => $ip,
                ];
                if ($source !== '') {
                    $entry['source'] = $source;
                }
                $data['subscribers'][] = $entry;
                if (!self::saveLocked($fp, $data)) {
                    return ['ok' => false, 'message' => 'Erreur d’enregistrement.'];
                }
                return [
                    'ok' => true,
                    'message' => 'Merci ! Votre inscription est confirmée.',
                    'count' => count($data['subscribers']),
                ];
            });
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Importe tous les e-mails des rendez-vous (appointments/*.json) dans la newsletter.
     * @return array{ok:bool,added:int,duplicates:int,skipped_bad:int,total:int,message:string}
     */
    public static function importRdvEmails(string $apptDir): array
    {
        $contacts = [];
        $dir = rtrim(str_replace('\\', '/', $apptDir), '/');
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            if (basename($file)[0] === '_') {
                continue;
            }
            $row = json_decode((string) @file_get_contents($file), true);
            if (!is_array($row)) {
                continue;
            }
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($email === '') {
                continue;
            }
            $nom = trim((string) ($row['nom'] ?? 'Client'));
            $prenom = $nom;
            if ($nom !== '' && preg_match('/^(\S+)/u', $nom, $m)) {
                $prenom = $m[1];
            }
            if (mb_strlen($prenom) < 2) {
                $prenom = 'Client';
            }
            $contacts[] = [
                'prenom' => $prenom,
                'email' => $email,
                'nom' => $nom,
                'source' => 'rendez-vous',
            ];
        }
        return self::importContacts($contacts, 'rendez-vous');
    }

    /**
     * Import générique (sans doublon).
     * @param list<array{prenom?:string,nom?:string,nom_complet?:string,email:string,source?:string}> $contacts
     * @return array{ok:bool,added:int,duplicates:int,skipped_bad:int,total:int,message:string}
     */
    public static function importContacts(array $contacts, string $defaultSource = ''): array
    {
        try {
            return self::withLock(static function ($fp, array $data) use ($contacts, $defaultSource): array {
                $added = 0;
                $duplicates = 0;
                $skippedBad = 0;
                $existing = [];
                foreach ($data['subscribers'] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $e = strtolower(trim((string) ($row['email'] ?? '')));
                    if ($e !== '') {
                        $existing[$e] = true;
                    }
                }

                foreach ($contacts as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $email = strtolower(trim((string) ($c['email'] ?? '')));
                    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $skippedBad++;
                        continue;
                    }
                    if (isset($existing[$email])) {
                        $duplicates++;
                        continue;
                    }
                    $prenom = trim((string) ($c['prenom'] ?? ''));
                    if ($prenom === '') {
                        $full = trim((string) ($c['nom_complet'] ?? ''));
                        if ($full !== '') {
                            $parts = preg_split('/\s+/u', $full) ?: [];
                            $prenom = (string) ($parts[0] ?? 'Client');
                        } else {
                            $prenom = trim((string) ($c['nom'] ?? 'Client'));
                        }
                    }
                    if ($prenom === '' || mb_strlen($prenom) < 2) {
                        $prenom = 'Client';
                    }
                    if (mb_strlen($prenom) > 80) {
                        $prenom = mb_substr($prenom, 0, 80);
                    }
                    $src = preg_replace('/[^a-z0-9_\-]/i', '', strtolower(trim((string) ($c['source'] ?? $defaultSource)))) ?: '';
                    $entry = [
                        'id' => bin2hex(random_bytes(8)),
                        'prenom' => $prenom,
                        'email' => $email,
                        'created_at' => gmdate('c'),
                        'ip' => '',
                    ];
                    if ($src !== '') {
                        $entry['source'] = $src;
                    }
                    $data['subscribers'][] = $entry;
                    $existing[$email] = true;
                    $added++;
                }

                if ($added > 0 && !self::saveLocked($fp, $data)) {
                    return [
                        'ok' => false,
                        'added' => 0,
                        'duplicates' => $duplicates,
                        'skipped_bad' => $skippedBad,
                        'total' => count($data['subscribers']),
                        'message' => 'Erreur d’enregistrement newsletter.',
                    ];
                }
                return [
                    'ok' => true,
                    'added' => $added,
                    'duplicates' => $duplicates,
                    'skipped_bad' => $skippedBad,
                    'total' => count($data['subscribers']),
                    'message' => $added > 0
                        ? ($added . ' contact(s) ajouté(s) à la newsletter.')
                        : 'Aucun nouveau contact (déjà inscrits ou invalides).',
                ];
            });
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'added' => 0,
                'duplicates' => 0,
                'skipped_bad' => 0,
                'total' => 0,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Importe les e-mails bourse valides dans la newsletter (sans doublon).
     * @param list<array{prenom?:string,nom?:string,nom_complet?:string,email:string,dossier?:string}> $contacts
     * @return array{ok:bool,added:int,duplicates:int,skipped_bad:int,total:int,message:string}
     */
    public static function importBourseContacts(array $contacts): array
    {
        try {
            return self::withLock(static function ($fp, array $data) use ($contacts): array {
                $added = 0;
                $duplicates = 0;
                $skippedBad = 0;
                $existing = [];
                foreach ($data['subscribers'] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $e = strtolower(trim((string) ($row['email'] ?? '')));
                    if ($e !== '') {
                        $existing[$e] = true;
                    }
                }

                foreach ($contacts as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $email = strtolower(trim((string) ($c['email'] ?? '')));
                    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $skippedBad++;
                        continue;
                    }
                    if (isset($existing[$email])) {
                        $duplicates++;
                        continue;
                    }
                    $prenom = trim((string) ($c['prenom'] ?? ''));
                    if ($prenom === '') {
                        $full = trim((string) ($c['nom_complet'] ?? ''));
                        if ($full !== '') {
                            $parts = preg_split('/\s+/u', $full) ?: [];
                            $prenom = (string) ($parts[0] ?? 'Candidat');
                        } else {
                            $prenom = trim((string) ($c['nom'] ?? 'Candidat'));
                        }
                    }
                    if ($prenom === '' || mb_strlen($prenom) < 2) {
                        $prenom = 'Candidat';
                    }
                    if (mb_strlen($prenom) > 80) {
                        $prenom = mb_substr($prenom, 0, 80);
                    }
                    $data['subscribers'][] = [
                        'id' => bin2hex(random_bytes(8)),
                        'prenom' => $prenom,
                        'email' => $email,
                        'created_at' => gmdate('c'),
                        'ip' => 'bourse-import',
                        'source' => 'bourse',
                        'dossier' => (string) ($c['dossier'] ?? ''),
                    ];
                    $existing[$email] = true;
                    $added++;
                }

                if ($added > 0 && !self::saveLocked($fp, $data)) {
                    return [
                        'ok' => false,
                        'added' => 0,
                        'duplicates' => $duplicates,
                        'skipped_bad' => $skippedBad,
                        'total' => count($data['subscribers']),
                        'message' => 'Erreur d’enregistrement newsletter.',
                    ];
                }

                $total = count($data['subscribers']);
                return [
                    'ok' => true,
                    'added' => $added,
                    'duplicates' => $duplicates,
                    'skipped_bad' => $skippedBad,
                    'total' => $total,
                    'message' => $added > 0
                        ? ('Newsletter : +' . $added . ' e-mail(s) bourse (total ' . $total . ').')
                        : ('Newsletter à jour — aucun nouvel e-mail (' . $total . ' abonné(s)).'),
                ];
            });
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'added' => 0,
                'duplicates' => 0,
                'skipped_bad' => 0,
                'total' => 0,
                'message' => $e->getMessage(),
            ];
        }
    }

    /** @var array<string,bool> */
    private static $mxOk = [];

    public static function isSendableEmail(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '' || strlen($email) > 180) {
            return false;
        }
        if (strpos($email, ' ') !== false || strpos($email, '..') !== false) {
            return false;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $at = strrpos($email, '@');
        if ($at === false) {
            return false;
        }
        $local = substr($email, 0, $at);
        $domain = substr($email, $at + 1);
        if ($local === '' || $domain === '' || strpos($domain, '.') === false) {
            return false;
        }
        if ($local[0] === '.' || substr($local, -1) === '.') {
            return false;
        }
        $typos = [
            'example.com', 'example.org', 'test.com', 'localhost',
            'mailinator.com', 'guerrillamail.com', 'tempmail.com', 'yopmail.com',
            'gmial.com', 'gmal.com', 'gmaill.com', 'gmail.con', 'gmail.co', 'gmail.cm',
            'gnail.com', 'gamil.com', 'gmai.com', 'googlemail.con',
            'yahooo.com', 'yaho.com', 'yahoou.com', 'yahoo.con',
            'hotmial.com', 'hotmal.com', 'hotmail.con',
            'outlok.com', 'outlook.con', 'outlook.cm',
            'icoud.com', 'iclod.com',
        ];
        if (in_array($domain, $typos, true)) {
            return false;
        }
        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/i', $domain)) {
            return false;
        }
        if (isset(self::$mxOk[$domain])) {
            return self::$mxOk[$domain];
        }
        $ok = true;
        if (function_exists('checkdnsrr')) {
            $ok = @checkdnsrr($domain, 'MX') || @checkdnsrr($domain, 'A') || @checkdnsrr($domain, 'AAAA');
        }
        self::$mxOk[$domain] = $ok;
        return $ok;
    }

    /**
     * Vérifie le destinataire auprès du serveur MX (RCPT). Un 5xx = boîte inexistante.
     * Si le port 25 est bloqué, on considère l’adresse encore envoyable.
     */
    public static function mailboxAccepts(string $email): bool
    {
        /* Pas de sonde SMTP (port 25) : ça allonge le PHP Hostinger et déclenche des 429. */
        return self::isSendableEmail($email);
    }

    public static function deleteSubscriberByEmail(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return false;
        }
        return (bool) self::withLock(static function ($fp, array $data) use ($email): bool {
            $before = count($data['subscribers']);
            $data['subscribers'] = array_values(array_filter(
                $data['subscribers'],
                static function ($row) use ($email): bool {
                    return is_array($row) && strtolower(trim((string) ($row['email'] ?? ''))) !== $email;
                }
            ));
            if (count($data['subscribers']) === $before) {
                return true;
            }
            return self::saveLocked($fp, $data);
        });
    }

    /** Retire les adresses invalides / domaines inexistants. @return array{ok:bool,removed:int,kept:int} */
    public static function purgeInvalidSubscribers(): array
    {
        return self::withLock(static function ($fp, array $data): array {
            $kept = [];
            $removed = 0;
            foreach ($data['subscribers'] as $row) {
                if (!is_array($row)) {
                    $removed++;
                    continue;
                }
                if (self::isSendableEmail((string) ($row['email'] ?? ''))) {
                    $kept[] = $row;
                } else {
                    $removed++;
                }
            }
            $data['subscribers'] = array_values($kept);
            if ($removed > 0 && !self::saveLocked($fp, $data)) {
                return ['ok' => false, 'removed' => 0, 'kept' => count($kept)];
            }
            return ['ok' => true, 'removed' => $removed, 'kept' => count($kept)];
        });
    }

    public static function deleteSubscriber(string $id): bool
    {
        $id = trim($id);
        if ($id === '') {
            return false;
        }
        return (bool) self::withLock(static function ($fp, array $data) use ($id): bool {
            $before = count($data['subscribers']);
            $data['subscribers'] = array_values(array_filter(
                $data['subscribers'],
                static function ($row) use ($id): bool {
                    return is_array($row) && (string) ($row['id'] ?? '') !== $id;
                }
            ));
            if (count($data['subscribers']) === $before) {
                return false;
            }
            return self::saveLocked($fp, $data);
        });
    }

    /**
     * Code promo par défaut : CP-XXX-XXX (chiffres aléatoires).
     * $len est ignoré (conservé pour compatibilité d’appel).
     */
    public static function generateCode(int $len = 8): string
    {
        return sprintf('CP-%03d-%03d', random_int(0, 999), random_int(0, 999));
    }

    /** Code alphanumérique type GDTSFFE (Newsletter). */
    public static function generateAlphaCode(int $len = 7): string
    {
        $len = max(5, min(12, $len));
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        $max = strlen($chars) - 1;
        for ($i = 0; $i < $len; $i++) {
            $out .= $chars[random_int(0, $max)];
        }
        return $out;
    }

    /** Normalise / valide un code promo (accepte CP-XXX-XXX ou ancien format alphanum). */
    public static function normalizePromoCode(string $code): string
    {
        $code = strtoupper(trim(preg_replace('/\s+/', '', $code) ?? ''));
        if (preg_match('/^CP-(\d{1,3})-(\d{1,3})$/', $code, $m)) {
            return sprintf('CP-%03d-%03d', (int) $m[1], (int) $m[2]);
        }
        return $code;
    }

    public static function uploadsDir(): string
    {
        $dir = dirname(__DIR__) . '/uploads/newsletter';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function publicUploadUrl(string $filename): string
    {
        return 'https://paisiblefly.com/uploads/newsletter/' . ltrim($filename, '/');
    }

    /** Transforme une URL relative (/api/…) en URL absolue pour les e-mails. */
    public static function absoluteUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        if (strpos($url, '//') === 0) {
            return 'https:' . $url;
        }
        if (strpos($url, '/') === 0) {
            return 'https://paisiblefly.com' . $url;
        }
        return $url;
    }

    /**
     * @param array{tmp_name?:string,error?:int,size?:int,name?:string,type?:string}|null $file
     * @return array{ok:bool,message?:string,url?:string,file?:string}
     */
    public static function saveUpload(?array $file): array
    {
        if ($file === null || empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
            return ['ok' => false, 'message' => 'Aucune image.'];
        }
        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Échec upload image.'];
        }
        if ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
            return ['ok' => false, 'message' => 'Image trop lourde (max 3 Mo).'];
        }
        $info = @getimagesize((string) $file['tmp_name']);
        if ($info === false) {
            return ['ok' => false, 'message' => 'Fichier image invalide.'];
        }
        $mime = (string) ($info['mime'] ?? '');
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        if (!isset($map[$mime])) {
            return ['ok' => false, 'message' => 'Formats acceptés : JPG, PNG, WEBP, GIF.'];
        }
        $fname = 'nl_' . bin2hex(random_bytes(8)) . '.' . $map[$mime];
        $dest = self::uploadsDir() . '/' . $fname;
        if (!@move_uploaded_file((string) $file['tmp_name'], $dest)) {
            return ['ok' => false, 'message' => 'Impossible d’enregistrer l’image.'];
        }
        return ['ok' => true, 'url' => self::publicUploadUrl($fname), 'file' => $fname];
    }

    /**
     * Thème unique (couleurs, lumière, CSS) pour un e-mail donné.
     * Note : le JS interactif est bloqué par Gmail/Outlook — on génère du HTML/CSS unique.
     *
     * @return array{id:string,primary:string,accent:string,bg:string,card:string,text:string,muted:string,radius:int,glow:string,layout:string,css:string}
     */
    public static function generateTheme(string $seed = ''): array
    {
        if ($seed === '') {
            $seed = bin2hex(random_bytes(8));
        }
        $h = unpack('N*', hash('sha256', $seed, true));
        $n1 = (int) ($h[1] ?? random_int(1, 0x7fffffff));
        $n2 = (int) ($h[2] ?? random_int(1, 0x7fffffff));
        $n3 = (int) ($h[3] ?? random_int(1, 0x7fffffff));

        $palettes = [
            ['#0b3d6e', '#e61e25', '#0f172a', '#f8fafc'],
            ['#111827', '#f59e0b', '#0f172a', '#fffbeb'],
            ['#14532d', '#22c55e', '#052e16', '#f0fdf4'],
            ['#4c1d95', '#ec4899', '#1e1b4b', '#faf5ff'],
            ['#0e7490', '#06b6d4', '#083344', '#ecfeff'],
            ['#7c2d12', '#ef4444', '#1c1917', '#fff7ed'],
            ['#1e3a8a', '#38bdf8', '#0f172a', '#eff6ff'],
            ['#881337', '#fb7185', '#1f0a12', '#fff1f2'],
        ];
        $p = $palettes[abs($n1) % count($palettes)];
        $layouts = ['classic', 'glow', 'banner', 'spotlight'];
        $layout = $layouts[abs($n2) % count($layouts)];
        $radius = 10 + (abs($n3) % 14);
        $glowAlpha = 0.18 + ((abs($n2) % 20) / 100);
        $uid = 'pf' . substr(hash('crc32b', $seed), 0, 8);

        $primary = $p[0];
        $accent = $p[1];
        $text = $p[2];
        $bg = $p[3];
        $card = '#ffffff';
        $muted = '#64748b';
        $glow = '0 12px 40px rgba(' . self::hexToRgbCsv($accent) . ',' . number_format($glowAlpha, 2, '.', '') . ')';

        $css = '.' . $uid . '-wrap{background:' . $bg . ' !important;}'
            . '.' . $uid . '-card{border-radius:' . $radius . 'px;box-shadow:' . $glow . ';}'
            . '.' . $uid . '-head{background:linear-gradient(135deg,' . $primary . ' 0%,' . $accent . ' 100%);}'
            . '.' . $uid . '-btn{background:' . $accent . ';color:#fff;border-radius:' . max(6, $radius - 4) . 'px;}'
            . '.' . $uid . '-code{background:' . $primary . ';box-shadow:inset 0 0 0 1px rgba(255,255,255,.12),0 8px 28px rgba(' . self::hexToRgbCsv($primary) . ',.35);}'
            . '.' . $uid . '-light{background:radial-gradient(ellipse at top,rgba(255,255,255,.55),transparent 65%);}';

        return [
            'id' => $uid,
            'seed' => $seed,
            'primary' => $primary,
            'accent' => $accent,
            'bg' => $bg,
            'card' => $card,
            'text' => $text,
            'muted' => $muted,
            'radius' => $radius,
            'glow' => $glow,
            'layout' => $layout,
            'css' => $css,
        ];
    }

    private static function hexToRgbCsv(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6) {
            return '11,61,110';
        }
        return hexdec(substr($hex, 0, 2)) . ',' . hexdec(substr($hex, 2, 2)) . ',' . hexdec(substr($hex, 4, 2));
    }

    /**
     * @param array{tmp_name?:string,error?:int,size?:int,name?:string,type?:string}|null $imageFile
     * @return array{ok:bool,message:string,code?:array}
     */
    public static function createCode(
        string $code,
        string $text,
        string $by = '',
        ?array $imageFile = null,
        string $btnLabel = '',
        string $btnUrl = '',
        string $imageUrlExisting = '',
        string $kind = 'newsletter',
        string $sourceId = ''
    ): array {
        $code = self::normalizePromoCode($code);
        if ($code === '' || !preg_match('/^CP-\d{3}-\d{3}$/', $code)) {
            $code = self::generateCode();
        }
        $text = trim($text);
        $btnLabel = trim($btnLabel);
        $btnUrl = trim($btnUrl);
        $kind = ($kind === 'keyna') ? 'keyna' : 'newsletter';
        if ($code === '' || !preg_match('/^[A-Z0-9\-]{4,32}$/', $code)) {
            return ['ok' => false, 'message' => 'Code invalide (ex. GDTSFFE ou CP-123-456).'];
        }
        if ($text === '' || mb_strlen($text) < 2) {
            return ['ok' => false, 'message' => 'Ajoutez un texte pour ce code.'];
        }
        if (mb_strlen($text) > 2000) {
            return ['ok' => false, 'message' => 'Texte trop long.'];
        }
        if ($btnLabel !== '' && ($btnUrl === '' || !filter_var($btnUrl, FILTER_VALIDATE_URL))) {
            return ['ok' => false, 'message' => 'Bouton du code : URL https valide requise.'];
        }
        if ($btnUrl !== '' && stripos($btnUrl, 'http') !== 0) {
            return ['ok' => false, 'message' => 'L’URL du bouton doit commencer par https://'];
        }

        $imageUrl = self::absoluteUrl(trim($imageUrlExisting));
        if ($imageFile !== null && !empty($imageFile['tmp_name'])) {
            $up = self::saveUpload($imageFile);
            if (empty($up['ok'])) {
                return ['ok' => false, 'message' => (string) ($up['message'] ?? 'Upload image impossible.')];
            }
            $imageUrl = (string) ($up['url'] ?? '');
        }

        $sourceId = trim($sourceId);
        return self::withLock(static function ($fp, array $data) use ($code, $text, $by, $imageUrl, $btnLabel, $btnUrl, $kind, $sourceId): array {
            foreach ($data['codes'] as $row) {
                if (is_array($row) && strtoupper((string) ($row['code'] ?? '')) === $code) {
                    return ['ok' => false, 'message' => 'Ce code existe déjà.'];
                }
            }
            $row = [
                'id' => bin2hex(random_bytes(8)),
                'code' => $code,
                'text' => $text,
                'image_url' => $imageUrl,
                'button_label' => $btnLabel,
                'button_url' => $btnUrl,
                'kind' => $kind,
                'source_id' => $sourceId,
                'created_at' => gmdate('c'),
                'created_by' => $by,
            ];
            $data['codes'][] = $row;
            if (!self::saveLocked($fp, $data)) {
                return ['ok' => false, 'message' => 'Erreur d’enregistrement.'];
            }
            return ['ok' => true, 'message' => 'Offre enregistrée.', 'code' => $row];
        });
    }

    /**
     * @param array{tmp_name?:string,error?:int,size?:int,name?:string,type?:string}|null $imageFile
     * @return array{ok:bool,message:string,code?:array}
     */
    public static function updateCode(
        string $id,
        string $code,
        string $text,
        string $by = '',
        ?array $imageFile = null,
        string $btnLabel = '',
        string $btnUrl = '',
        string $imageUrlExisting = '',
        string $kind = ''
    ): array {
        $id = trim($id);
        if ($id === '') {
            return ['ok' => false, 'message' => 'Offre introuvable.'];
        }
        $code = self::normalizePromoCode($code);
        $text = trim($text);
        $btnLabel = trim($btnLabel);
        $btnUrl = trim($btnUrl);
        if ($code === '' || !preg_match('/^[A-Z0-9\-]{4,32}$/', $code)) {
            return ['ok' => false, 'message' => 'Code invalide.'];
        }
        if ($text === '' || mb_strlen($text) < 2) {
            return ['ok' => false, 'message' => 'Ajoutez un texte pour ce code.'];
        }
        if ($btnLabel !== '' && ($btnUrl === '' || !filter_var($btnUrl, FILTER_VALIDATE_URL))) {
            return ['ok' => false, 'message' => 'Bouton du code : URL https valide requise.'];
        }

        $newImage = self::absoluteUrl(trim($imageUrlExisting));
        if ($imageFile !== null && !empty($imageFile['tmp_name'])) {
            $up = self::saveUpload($imageFile);
            if (empty($up['ok'])) {
                return ['ok' => false, 'message' => (string) ($up['message'] ?? 'Upload image impossible.')];
            }
            $newImage = (string) ($up['url'] ?? '');
        }

        return self::withLock(static function ($fp, array $data) use ($id, $code, $text, $by, $btnLabel, $btnUrl, $newImage, $kind): array {
            $found = null;
            $idx = -1;
            foreach ($data['codes'] as $i => $row) {
                if (!is_array($row)) {
                    continue;
                }
                if ((string) ($row['id'] ?? '') === $id) {
                    $found = $row;
                    $idx = $i;
                    break;
                }
                if (strtoupper((string) ($row['code'] ?? '')) === $code && (string) ($row['id'] ?? '') !== $id) {
                    return ['ok' => false, 'message' => 'Ce code existe déjà.'];
                }
            }
            if ($found === null || $idx < 0) {
                return ['ok' => false, 'message' => 'Offre introuvable.'];
            }
            foreach ($data['codes'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if ((string) ($row['id'] ?? '') !== $id && strtoupper((string) ($row['code'] ?? '')) === $code) {
                    return ['ok' => false, 'message' => 'Ce code existe déjà.'];
                }
            }
            $row = $found;
            $row['code'] = $code;
            $row['text'] = $text;
            $row['button_label'] = $btnLabel;
            $row['button_url'] = $btnUrl;
            if ($newImage !== '') {
                $row['image_url'] = $newImage;
            }
            if ($kind === 'keyna' || $kind === 'newsletter') {
                $row['kind'] = $kind;
            }
            $row['updated_at'] = gmdate('c');
            $row['updated_by'] = $by;
            $data['codes'][$idx] = $row;
            if (!self::saveLocked($fp, $data)) {
                return ['ok' => false, 'message' => 'Erreur d’enregistrement.'];
            }
            return ['ok' => true, 'message' => 'Offre mise à jour.', 'code' => $row];
        });
    }

    public static function hideOffer(string $id): bool
    {
        $id = trim($id);
        if ($id === '') {
            return false;
        }
        return (bool) self::withLock(static function ($fp, array $data) use ($id): bool {
            $hidden = isset($data['hidden_offers']) && is_array($data['hidden_offers']) ? $data['hidden_offers'] : [];
            if (!in_array($id, $hidden, true)) {
                $hidden[] = $id;
            }
            $data['hidden_offers'] = array_values($hidden);
            $data['codes'] = array_values(array_filter(
                $data['codes'],
                static function ($row) use ($id): bool {
                    if (!is_array($row)) {
                        return false;
                    }
                    return (string) ($row['id'] ?? '') !== $id
                        && (string) ($row['code'] ?? '') !== $id
                        && (string) ($row['source_id'] ?? '') !== $id;
                }
            ));
            return self::saveLocked($fp, $data);
        });
    }

    public static function deleteCode(string $id): bool
    {
        $id = trim($id);
        if ($id === '') {
            return false;
        }
        return (bool) self::withLock(static function ($fp, array $data) use ($id): bool {
            $before = count($data['codes']);
            $data['codes'] = array_values(array_filter(
                $data['codes'],
                static function ($row) use ($id): bool {
                    return is_array($row) && (string) ($row['id'] ?? '') !== $id;
                }
            ));
            if (count($data['codes']) === $before) {
                return false;
            }
            return self::saveLocked($fp, $data);
        });
    }

    /** Image actuelle d’une offre Keyna / code newsletter (sans cache). */
    public static function liveOfferImage(string $codeId): string
    {
        $codeId = trim($codeId);
        if ($codeId === '') {
            return '';
        }
        clearstatcache();
        if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
        }
        if (class_exists('PfAgentAi', false)) {
            $off = PfAgentAi::findOfferById($codeId);
            if (!is_array($off)) {
                foreach (PfAgentAi::offersForNewsletter() as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $rid = (string) ($row['id'] ?? '');
                    $rcode = (string) ($row['code'] ?? '');
                    if ($rid === $codeId || strcasecmp($rcode, $codeId) === 0) {
                        $off = $row;
                        break;
                    }
                }
            }
            if (is_array($off)) {
                $img = self::absoluteUrl(trim((string) (
                    $off['promo_image_url'] ?? $off['newsletter_image_url'] ?? $off['image_url'] ?? ''
                )));
                if ($img !== '') {
                    return $img;
                }
            }
        }
        foreach (self::load()['codes'] as $c) {
            if (is_array($c) && ((string) ($c['id'] ?? '') === $codeId || (string) ($c['code'] ?? '') === $codeId)) {
                $img = self::absoluteUrl(trim((string) ($c['image_url'] ?? $c['promo_image_url'] ?? '')));
                if ($img !== '') {
                    return $img;
                }
            }
        }
        return '';
    }

    /** @return list<array> */
    public static function codes(): array
    {
        $list = array_values(self::load()['codes']);
        usort($list, static function ($a, $b): int {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        return $list;
    }

    /** @return list<array> */
    public static function campaigns(): array
    {
        $list = array_values(self::load()['campaigns']);
        usort($list, static function ($a, $b): int {
            return strcmp((string) ($b['sent_at'] ?? ''), (string) ($a['sent_at'] ?? ''));
        });
        return array_slice($list, 0, 40);
    }

    /**
     * @param array{
     *   code?:string,code_text?:string,code_image?:string,code_button_label?:string,code_button_url?:string,
     *   mail_image?:string,buttons?:list<array{label:string,url:string}>,theme?:array
     * } $opts
     */
    public static function buildEmailHtml(string $prenom, string $bodyText, array $opts = []): string
    {
        $theme = isset($opts['theme']) && is_array($opts['theme'])
            ? $opts['theme']
            : self::generateTheme(bin2hex(random_bytes(6)));
        $uid = (string) ($theme['id'] ?? 'pfmail');
        $primary = (string) ($theme['primary'] ?? '#0b3d6e');
        $accent = (string) ($theme['accent'] ?? '#e61e25');
        $bg = (string) ($theme['bg'] ?? '#f1f5f9');
        $text = (string) ($theme['text'] ?? '#0f172a');
        $muted = (string) ($theme['muted'] ?? '#64748b');
        $radius = (int) ($theme['radius'] ?? 14);
        $layout = (string) ($theme['layout'] ?? 'classic');
        $css = (string) ($theme['css'] ?? '');

        $prenomSafe = htmlspecialchars($prenom !== '' ? $prenom : 'Ami(e)', ENT_QUOTES, 'UTF-8');
        $paragraphs = preg_split("/\r\n|\n|\r/", $bodyText) ?: [];
        $bodyHtml = '';
        foreach ($paragraphs as $line) {
            $line = trim($line);
            if ($line === '') {
                $bodyHtml .= '<p style="margin:0 0 12px;">&nbsp;</p>';
                continue;
            }
            $bodyHtml .= '<p style="margin:0 0 12px;font-size:15px;line-height:1.55;color:' . $text . ';">'
                . nl2br(htmlspecialchars($line, ENT_QUOTES, 'UTF-8'))
                . '</p>';
        }

        $mailImage = self::absoluteUrl(trim((string) ($opts['mail_image'] ?? '')));
        $hero = '';
        if ($mailImage !== '' && filter_var($mailImage, FILTER_VALIDATE_URL)) {
            $hero = '<div style="margin:0 0 18px;border-radius:' . $radius . 'px;overflow:hidden;">'
                . '<img src="' . htmlspecialchars($mailImage, ENT_QUOTES, 'UTF-8') . '" alt="" width="520" '
                . 'style="display:block;width:100%;max-width:520px;height:auto;border:0;" />'
                . '</div>';
        }

        $code = trim((string) ($opts['code'] ?? ''));
        $codeText = trim((string) ($opts['code_text'] ?? ''));
        $codeImage = self::absoluteUrl(trim((string) ($opts['code_image'] ?? '')));
        $codeBtnLabel = trim((string) ($opts['code_button_label'] ?? ''));
        $codeBtnUrl = self::absoluteUrl(trim((string) ($opts['code_button_url'] ?? '')));
        $codeKind = (string) ($opts['code_kind'] ?? 'keyna');
        $codeLabel = ($codeKind === 'newsletter')
            ? 'Code'
            : (trim((string) ($opts['code_label'] ?? '')) !== ''
                ? trim((string) $opts['code_label'])
                : 'Code de l’offre');
        /* Image séparée ; fond du bloc code = couleur unie (pas de dégradé photo) */
        $codeBlock = '';
        if ($code !== '' || ($codeImage !== '' && filter_var($codeImage, FILTER_VALIDATE_URL))) {
            $css .= '@keyframes ' . $uid . 'Glow{0%,100%{box-shadow:0 0 0 0 rgba(' . self::hexToRgbCsv($accent)
                . ',.55),0 8px 18px rgba(' . self::hexToRgbCsv($accent) . ',.28);}'
                . '50%{box-shadow:0 0 18px 4px rgba(' . self::hexToRgbCsv($accent)
                . ',.65),0 10px 24px rgba(' . self::hexToRgbCsv($accent) . ',.4);}}'
                . '.' . $uid . '-btn{animation:' . $uid . 'Glow 2.2s ease-in-out infinite;}'
                . '.' . $uid . '-btn-main{display:inline-block;padding:13px 24px;font-size:15px;font-weight:800;'
                . 'border-radius:10px;background:' . $accent . ';color:#fff!important;text-decoration:none;}'
                . '.' . $uid . '-btn-extra{display:inline-block;padding:8px 14px;font-size:12px;font-weight:800;'
                . 'border-radius:8px;background:' . $accent . ';color:#fff!important;text-decoration:none;}';

            $codeBlock = '<div class="' . $uid . '-code" style="margin:22px 0;padding:18px;border-radius:' . $radius
                . 'px;background:' . $primary . ';color:#fff;text-align:center;">';
            if ($codeImage !== '' && filter_var($codeImage, FILTER_VALIDATE_URL)) {
                $imgEsc = htmlspecialchars($codeImage, ENT_QUOTES, 'UTF-8');
                $codeBlock .= '<div style="margin:0 auto 14px;max-width:520px;text-align:center;">'
                    . '<a href="' . $imgEsc . '" target="_blank" rel="noopener noreferrer" '
                    . 'title="Ouvrir l’image en plein écran" style="display:block;text-decoration:none;">'
                    . '<img src="' . $imgEsc . '" alt="Offre code promo" width="520" '
                    . 'style="display:block;width:100%;max-width:520px;height:auto;border-radius:12px;border:0;'
                    . 'box-shadow:0 10px 28px rgba(0,0,0,.22);" />'
                    . '</a></div>'
                    . '<div style="margin-top:8px;margin-bottom:10px;">'
                    . '<a href="' . $imgEsc . '" target="_blank" rel="noopener noreferrer" '
                    . 'style="display:inline-block;font-size:12px;font-weight:800;color:#fff;'
                    . 'text-decoration:underline;opacity:.95;">Voir l’image en plein écran</a>'
                    . '</div>';
            }
            if ($code !== '') {
                $codeBlock .= '<div style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;opacity:.88;margin-bottom:6px;">'
                    . htmlspecialchars($codeLabel, ENT_QUOTES, 'UTF-8') . '</div>'
                    . '<div style="font-size:28px;font-weight:800;letter-spacing:.14em;">'
                    . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</div>';
            }
            if ($codeText !== '') {
                $codeBlock .= '<div style="margin-top:10px;font-size:13px;line-height:1.45;opacity:.95;">'
                    . nl2br(htmlspecialchars($codeText, ENT_QUOTES, 'UTF-8')) . '</div>';
            }
            if ($codeBtnLabel !== '' && $codeBtnUrl !== '' && filter_var($codeBtnUrl, FILTER_VALIDATE_URL)) {
                $codeBlock .= '<div style="margin-top:16px;">'
                    . '<a class="' . $uid . '-btn ' . $uid . '-btn-main" href="'
                    . htmlspecialchars($codeBtnUrl, ENT_QUOTES, 'UTF-8') . '" '
                    . 'style="display:inline-block;padding:13px 24px;background:' . $accent
                    . ';color:#fff;text-decoration:none;font-weight:800;border-radius:10px;font-size:15px;'
                    . 'box-shadow:0 0 14px rgba(' . self::hexToRgbCsv($accent) . ',.55);">'
                    . htmlspecialchars($codeBtnLabel, ENT_QUOTES, 'UTF-8') . '</a></div>';
            }
            $codeBlock .= '</div>';
        }

        $buttonsHtml = '';
        $buttons = isset($opts['buttons']) && is_array($opts['buttons']) ? $opts['buttons'] : [];
        $validBtns = [];
        foreach ($buttons as $btn) {
            if (!is_array($btn)) {
                continue;
            }
            $lab = trim((string) ($btn['label'] ?? ''));
            $url = trim((string) ($btn['url'] ?? ''));
            if ($lab === '' || $url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }
            $validBtns[] = ['label' => $lab, 'url' => $url];
            if (count($validBtns) >= 3) {
                break;
            }
        }
        $nBtn = count($validBtns);
        if ($nBtn > 0) {
            $accentRgb = self::hexToRgbCsv($accent);
            $mkExtra = static function (array $b) use ($uid, $accent, $accentRgb): string {
                return '<a class="' . $uid . '-btn ' . $uid . '-btn-extra" href="'
                    . htmlspecialchars($b['url'], ENT_QUOTES, 'UTF-8') . '" '
                    . 'style="display:inline-block;padding:8px 14px;background:' . $accent
                    . ';color:#ffffff;text-decoration:none;font-weight:800;border-radius:8px;font-size:12px;'
                    . 'box-shadow:0 0 12px rgba(' . $accentRgb . ',.5);">'
                    . htmlspecialchars($b['label'], ENT_QUOTES, 'UTF-8') . '</a>';
            };
            if ($nBtn === 1) {
                $buttonsHtml = '<div style="margin:20px 0 8px;text-align:left;">' . $mkExtra($validBtns[0]) . '</div>';
            } elseif ($nBtn === 2) {
                $buttonsHtml = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0 8px;border-collapse:collapse;">'
                    . '<tr>'
                    . '<td align="left" style="width:50%;padding:4px 6px 4px 0;">' . $mkExtra($validBtns[0]) . '</td>'
                    . '<td align="right" style="width:50%;padding:4px 0 4px 6px;">' . $mkExtra($validBtns[1]) . '</td>'
                    . '</tr></table>';
            } else {
                $buttonsHtml = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0 8px;border-collapse:collapse;">'
                    . '<tr>'
                    . '<td align="left" style="width:33%;padding:4px 4px 4px 0;">' . $mkExtra($validBtns[0]) . '</td>'
                    . '<td align="center" style="width:34%;padding:4px;">' . $mkExtra($validBtns[1]) . '</td>'
                    . '<td align="right" style="width:33%;padding:4px 0 4px 4px;">' . $mkExtra($validBtns[2]) . '</td>'
                    . '</tr></table>';
            }
        }

        $lightLayer = '';
        if ($layout === 'glow' || $layout === 'spotlight') {
            $lightLayer = '<div class="' . $uid . '-light" style="height:70px;margin:-8px 0 10px;border-radius:' . $radius
                . 'px;background:radial-gradient(ellipse at top,rgba(255,255,255,.7),transparent 70%);"></div>';
        }

        $headStyle = 'background:linear-gradient(135deg,' . $primary . ' 0%,' . $accent . ' 100%);padding:18px 22px;color:#fff;font-weight:800;font-size:18px;';
        if ($layout === 'banner') {
            $headStyle = 'background:' . $primary . ';padding:22px;color:#fff;font-weight:800;font-size:20px;letter-spacing:.04em;';
        }

        return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<!-- pf-mail-theme:' . htmlspecialchars($uid, ENT_QUOTES, 'UTF-8') . ' layout:' . htmlspecialchars($layout, ENT_QUOTES, 'UTF-8') . ' -->'
            . '<style type="text/css">' . $css . '</style>'
            . '</head><body class="' . $uid . '-wrap" style="margin:0;padding:0;background:' . $bg
            . ';font-family:Segoe UI,Arial,sans-serif;">'
            . '<div class="' . $uid . '-card" style="max-width:560px;margin:24px auto;background:#ffffff;border-radius:'
            . $radius . 'px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:' . htmlspecialchars((string) ($theme['glow'] ?? ''), ENT_QUOTES, 'UTF-8') . ';">'
            . '<div class="' . $uid . '-head" style="' . $headStyle . '">'
            . 'Paisible Fly <span style="color:#fff;opacity:.95;">Agency</span></div>'
            . '<div style="padding:26px 22px;position:relative;">'
            . $lightLayer
            . $hero
            . '<p style="margin:0 0 16px;font-size:16px;color:' . $text . ';">Bonjour <strong>' . $prenomSafe . '</strong>,</p>'
            . $bodyHtml
            . $codeBlock
            . $buttonsHtml
            . '<p style="margin:24px 0 0;font-size:13px;color:' . $muted . ';">Paisible Fly – Agency<br>'
            . '<a href="https://paisiblefly.com" style="color:' . $primary . ';">paisiblefly.com</a></p>'
            . '</div></div>'
            . '<!-- generated theme css/js-id=' . htmlspecialchars($uid, ENT_QUOTES, 'UTF-8') . ' -->'
            . '</body></html>';
    }

    /**
     * Lot HTTP très petit : SMTP Hostinger est lent, proxy ~30–60 s.
     * L’admin enchaîne automatiquement jusqu’à SEND_WAVE (1000), puis demande un clic.
     */
    public const SEND_BATCH = 12;
    public const SEND_WAVE = 1000;

    public static function progressFile(): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/newsletter-send-progress.json';
    }

    /** @return ?array<string,mixed> */
    public static function loadProgress(): ?array
    {
        $file = self::progressFile();
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($data) ? $data : null;
    }

    /** @param array<string,mixed> $progress */
    public static function saveProgress(array $progress): void
    {
        $progress['updated_at'] = gmdate('c');
        @file_put_contents(
            self::progressFile(),
            json_encode($progress, JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }

    public static function clearProgress(): void
    {
        $file = self::progressFile();
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * @param list<array{label:string,url:string}> $buttons
     * @param array{tmp_name?:string,error?:int,size?:int,name?:string,type?:string}|null $mailImageFile
     * @return array{
     *   ok:bool,message:string,sent?:int,failed?:int,total?:int,
     *   sent_total?:int,failed_total?:int,offset?:int,remaining?:int,
     *   done?:bool,need_continue?:bool,job_id?:string,batch_limit?:int,wave?:int,
     *   campaign?:array
     * }
     */
    public static function sendCampaign(
        string $subject,
        string $bodyText,
        string $codeId = '',
        string $by = '',
        array $buttons = [],
        ?array $mailImageFile = null,
        int $offset = 0,
        string $jobId = '',
        bool $newWave = false,
        string $testEmail = '',
        string $codeTextOverride = '',
        string $codeBtnLabelOverride = '',
        string $codeBtnUrlOverride = '',
        string $customCode = '',
        string $codeKindForce = '',
        string $codeImageOverride = ''
    ): array {
        $offset = max(0, $offset);
        $jobId = preg_replace('/[^a-f0-9]/', '', strtolower($jobId)) ?? '';
        $testEmail = strtolower(trim($testEmail));
        $isTest = $testEmail !== '' && (bool) filter_var($testEmail, FILTER_VALIDATE_EMAIL);
        if ($testEmail !== '' && !$isTest) {
            return ['ok' => false, 'message' => 'Adresse e-mail de test invalide.'];
        }
        $progress = self::loadProgress();

        // Reprise d’un envoi en cours (pas en mode essai)
        if (!$isTest && $jobId !== '' && is_array($progress) && (string) ($progress['job_id'] ?? '') === $jobId) {
            $subject = (string) ($progress['subject'] ?? $subject);
            $bodyText = (string) ($progress['body'] ?? $bodyText);
            $codeId = (string) ($progress['code_id'] ?? $codeId);
            $buttons = is_array($progress['buttons'] ?? null) ? $progress['buttons'] : $buttons;
            $mailImage = (string) ($progress['mail_image'] ?? '');
            $campaignId = (string) ($progress['campaign_id'] ?? $jobId);
            $sentTotal = (int) ($progress['sent_total'] ?? 0);
            $failedTotal = (int) ($progress['failed_total'] ?? 0);
            $errors = is_array($progress['errors'] ?? null) ? $progress['errors'] : [];
            $themesUsed = is_array($progress['themes_sample'] ?? null) ? $progress['themes_sample'] : [];
            $code = (string) ($progress['code'] ?? '');
            $codeText = (string) ($progress['code_text'] ?? '');
            $codeImage = (string) ($progress['code_image'] ?? '');
            $codeBtnLabel = (string) ($progress['code_button_label'] ?? '');
            $codeBtnUrl = (string) ($progress['code_button_url'] ?? '');
            $codeKind = (string) ($progress['code_kind'] ?? 'keyna');
            $cleanButtons = is_array($progress['buttons'] ?? null) ? $progress['buttons'] : [];
            $waveStart = (int) ($progress['wave_start'] ?? 0);
            if ($newWave) {
                $waveStart = $offset;
            }
            /* Image relue à chaque lot : une offre mise à jour à l’instant est prise en compte. */
            $freshImg = self::liveOfferImage($codeId);
            if ($freshImg !== '') {
                $codeImage = $freshImg;
            }
            if (trim($codeImageOverride) !== '') {
                $codeImage = self::absoluteUrl(trim($codeImageOverride));
            }
        } else {
            // Nouvel envoi
            $subject = trim($subject);
            $bodyText = trim($bodyText);
            if ($subject === '' || mb_strlen($subject) < 3) {
                return ['ok' => false, 'message' => 'Objet du mail trop court.'];
            }
            if ($bodyText === '' || mb_strlen($bodyText) < 5) {
                return ['ok' => false, 'message' => 'Rédigez le texte du message.'];
            }
            if (mb_strlen($subject) > 180 || mb_strlen($bodyText) > 8000) {
                return ['ok' => false, 'message' => 'Message trop long.'];
            }

            $cleanButtons = [];
            foreach ($buttons as $btn) {
                if (!is_array($btn)) {
                    continue;
                }
                $lab = trim((string) ($btn['label'] ?? ''));
                $url = trim((string) ($btn['url'] ?? ''));
                if ($lab === '' && $url === '') {
                    continue;
                }
                if ($lab === '' || $url === '' || !filter_var($url, FILTER_VALIDATE_URL) || stripos($url, 'http') !== 0) {
                    return ['ok' => false, 'message' => 'Bouton invalide : libellé + URL https:// requis.'];
                }
                $cleanButtons[] = ['label' => $lab, 'url' => $url];
                if (count($cleanButtons) >= 3) {
                    break;
                }
            }

            $mailImage = '';
            if ($mailImageFile !== null && !empty($mailImageFile['tmp_name'])) {
                $up = self::saveUpload($mailImageFile);
                if (empty($up['ok'])) {
                    return ['ok' => false, 'message' => (string) ($up['message'] ?? 'Upload image mail impossible.')];
                }
                $mailImage = (string) ($up['url'] ?? '');
            }

            $code = '';
            $codeText = '';
            $codeImage = '';
            $codeBtnLabel = '';
            $codeBtnUrl = '';
            $codeKind = 'keyna';
            $customCode = self::normalizePromoCode($customCode);
            if ($codeId !== '') {
                /* D’abord : offre Keyna (Agent AI) — code + image */
                if (!class_exists('PfAgentAi', false) && is_file(__DIR__ . '/PfAgentAi.php')) {
                    require_once __DIR__ . '/PfAgentAi.php';
                }
                $keynaOff = class_exists('PfAgentAi', false) ? PfAgentAi::findOfferById($codeId) : null;
                if (!is_array($keynaOff) && class_exists('PfAgentAi', false)) {
                    foreach (PfAgentAi::offersForNewsletter() as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        if ((string) ($row['id'] ?? '') === $codeId
                            || strcasecmp((string) ($row['code'] ?? ''), $codeId) === 0) {
                            $keynaOff = $row;
                            break;
                        }
                    }
                }
                if (is_array($keynaOff)) {
                    $code = (string) ($keynaOff['promo_code'] ?? $keynaOff['newsletter_code'] ?? '');
                    $codeText = (string) ($keynaOff['text'] ?? '');
                    $codeImage = self::absoluteUrl((string) ($keynaOff['promo_image_url'] ?? $keynaOff['newsletter_image_url'] ?? $keynaOff['image_url'] ?? ''));
                    $codeBtnLabel = (string) ($keynaOff['button_label'] ?? '');
                    $codeBtnUrl = self::absoluteUrl((string) ($keynaOff['button_url'] ?? ''));
                    $codeKind = 'keyna';
                } else {
                    $dataCodes = self::load();
                    foreach ($dataCodes['codes'] as $c) {
                        if (is_array($c) && ((string) ($c['id'] ?? '') === $codeId
                            || strcasecmp((string) ($c['code'] ?? ''), $codeId) === 0)) {
                            $code = (string) ($c['code'] ?? '');
                            $codeText = (string) ($c['text'] ?? '');
                            $codeImage = self::absoluteUrl((string) ($c['image_url'] ?? ''));
                            $codeBtnLabel = (string) ($c['button_label'] ?? '');
                            $codeBtnUrl = self::absoluteUrl((string) ($c['button_url'] ?? ''));
                            $codeKind = ((string) ($c['kind'] ?? 'newsletter') === 'keyna') ? 'keyna' : 'newsletter';
                            break;
                        }
                    }
                }
                $freshImg = self::liveOfferImage($codeId);
                if ($freshImg !== '') {
                    $codeImage = $freshImg;
                }
                if ($code === '' && $codeImage === '') {
                    return ['ok' => false, 'message' => 'Offre / code introuvable.'];
                }
            } elseif ($customCode !== '') {
                $code = $customCode;
                $codeKind = 'newsletter';
            }
            if ($codeKindForce === 'newsletter' || $codeKindForce === 'keyna') {
                $codeKind = $codeKindForce;
            }
            /* Surcharges depuis le formulaire Newsletter (texte + bouton du code) */
            if ($codeTextOverride !== '') {
                $codeText = $codeTextOverride;
            }
            if ($codeBtnLabelOverride !== '') {
                $codeBtnLabel = $codeBtnLabelOverride;
            }
            if ($codeBtnUrlOverride !== '') {
                $codeBtnUrl = self::absoluteUrl($codeBtnUrlOverride);
            }
            if (trim($codeImageOverride) !== '') {
                $codeImage = self::absoluteUrl(trim($codeImageOverride));
            }

            try {
                $campaignId = bin2hex(random_bytes(8));
            } catch (Throwable $e) {
                $campaignId = md5(uniqid('nl', true));
            }
            $jobId = $campaignId;
            $sentTotal = 0;
            $failedTotal = 0;
            $errors = [];
            $themesUsed = [];
            $offset = 0;
            $waveStart = 0;
        }

        if ($isTest) {
            $subs = [[
                'id' => 'test',
                'prenom' => 'Test',
                'email' => $testEmail,
            ]];
            $total = 1;
            $offset = 0;
            $waveStart = 0;
        } else {
            if ($jobId === '') {
                self::purgeInvalidSubscribers();
            }
            $data = self::load();
            $subs = array_values(array_filter($data['subscribers'], static function ($row): bool {
                return is_array($row) && self::isSendableEmail((string) ($row['email'] ?? ''));
            }));
            $total = count($subs);
        }
        if ($total === 0) {
            self::clearProgress();
            return ['ok' => false, 'message' => 'Aucun abonné pour l’instant.'];
        }
        if ($offset >= $total) {
            self::clearProgress();
            return [
                'ok' => true,
                'message' => 'Envoi déjà terminé.',
                'sent' => 0,
                'failed' => 0,
                'sent_total' => $sentTotal,
                'failed_total' => $failedTotal,
                'total' => $total,
                'offset' => $total,
                'remaining' => 0,
                'done' => true,
                'need_continue' => false,
                'job_id' => $jobId,
                'batch_limit' => self::SEND_BATCH,
                'wave' => self::SEND_WAVE,
            ];
        }

        $waveSent = max(0, $offset - $waveStart);
        $waveLeft = self::SEND_WAVE - $waveSent;
        if ($waveLeft <= 0) {
            self::saveProgress([
                'job_id' => $jobId,
                'campaign_id' => $campaignId,
                'subject' => $subject,
                'body' => $bodyText,
                'code_id' => $codeId,
                'code' => $code,
                'code_text' => $codeText,
                'code_image' => $codeImage,
                'code_button_label' => $codeBtnLabel,
                'code_button_url' => $codeBtnUrl,
                'code_kind' => $codeKind ?? 'keyna',
                'mail_image' => $mailImage,
                'buttons' => $cleanButtons,
                'sent_total' => $sentTotal,
                'failed_total' => $failedTotal,
                'errors' => $errors,
                'themes_sample' => $themesUsed,
                'offset' => $offset,
                'wave_start' => $waveStart,
                'created_by' => $by,
            ]);
            $remaining = $total - $offset;
            return [
                'ok' => true,
                'message' => 'Lot de ' . self::SEND_WAVE . ' terminé. Cliquez pour envoyer les '
                    . $remaining . ' restant(s).',
                'sent' => 0,
                'failed' => 0,
                'sent_total' => $sentTotal,
                'failed_total' => $failedTotal,
                'total' => $total,
                'offset' => $offset,
                'remaining' => $remaining,
                'done' => false,
                'need_continue' => true,
                'job_id' => $jobId,
                'batch_limit' => self::SEND_BATCH,
                'wave' => self::SEND_WAVE,
            ];
        }

        $batchLimit = min(self::SEND_BATCH, $waveLeft, $total - $offset);
        $slice = array_slice($subs, $offset, $batchLimit);

        require_once __DIR__ . '/PfMail.php';
        @set_time_limit(90);
        @ignore_user_abort(true);

        // Sauvegarde immédiate : reprise possible même si le proxy coupe en cours de lot
        self::saveProgress([
            'job_id' => $jobId,
            'campaign_id' => $campaignId,
            'subject' => $subject,
            'body' => $bodyText,
            'code_id' => $codeId,
            'code' => $code,
            'code_text' => $codeText,
            'code_image' => $codeImage,
            'code_button_label' => $codeBtnLabel,
            'code_button_url' => $codeBtnUrl,
            'code_kind' => $codeKind ?? 'keyna',
            'mail_image' => $mailImage,
            'buttons' => $cleanButtons,
            'sent_total' => $sentTotal,
            'failed_total' => $failedTotal,
            'errors' => $errors,
            'themes_sample' => $themesUsed,
            'offset' => $offset,
            'wave_start' => $waveStart,
            'created_by' => $by,
        ]);

        $sent = 0;
        $failed = 0;
        $processed = 0;
        foreach ($slice as $row) {
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            $prenom = (string) ($row['prenom'] ?? '');
            $idRow = (string) ($row['id'] ?? '');
            if (!self::isSendableEmail($email) || !self::mailboxAccepts($email)) {
                if ($idRow !== '') {
                    self::deleteSubscriber($idRow);
                } else {
                    self::deleteSubscriberByEmail($email);
                }
                $processed++;
                $curOffset = $offset + $processed;
                self::saveProgress([
                    'job_id' => $jobId,
                    'campaign_id' => $campaignId,
                    'subject' => $subject,
                    'body' => $bodyText,
                    'code_id' => $codeId,
                    'code' => $code,
                    'code_text' => $codeText,
                    'code_image' => $codeImage,
                    'code_button_label' => $codeBtnLabel,
                    'code_button_url' => $codeBtnUrl,
                    'code_kind' => $codeKind ?? 'keyna',
                    'mail_image' => $mailImage,
                    'buttons' => $cleanButtons,
                    'sent_total' => $sentTotal,
                    'failed_total' => $failedTotal,
                    'errors' => $errors,
                    'themes_sample' => $themesUsed,
                    'offset' => $curOffset,
                    'wave_start' => $waveStart,
                    'created_by' => $by,
                ]);
                continue;
            }
            try {
                $theme = self::generateTheme($campaignId . '|' . strtolower($email) . '|' . bin2hex(random_bytes(3)));
            } catch (Throwable $e) {
                $theme = self::generateTheme($campaignId . '|' . strtolower($email) . '|' . uniqid('', true));
            }
            if (count($themesUsed) < 5) {
                $themesUsed[] = $theme['id'] ?? '';
            }
            $html = self::buildEmailHtml($prenom, $bodyText, [
                'code' => $code,
                'code_text' => $codeText,
                'code_image' => $codeImage,
                'code_button_label' => $codeBtnLabel,
                'code_button_url' => $codeBtnUrl,
                'code_kind' => $codeKind ?? 'keyna',
                'mail_image' => $mailImage,
                'buttons' => $cleanButtons,
                'theme' => $theme,
            ]);
            try {
                $mailOk = PfMail::sendHtml($email, $prenom, $subject, $html);
                if ($mailOk === false) {
                    throw new RuntimeException('envoi refusé');
                }
                $sent++;
                $sentTotal++;
            } catch (Throwable $e) {
                $msg = $e->getMessage();
                if (preg_match('/550|5\.1\.1|does not exist|user unknown|mailbox unavailable|invalid/i', $msg)) {
                    if ($idRow !== '') {
                        self::deleteSubscriber($idRow);
                    } else {
                        self::deleteSubscriberByEmail($email);
                    }
                } else {
                    $failed++;
                    $failedTotal++;
                    if (count($errors) < 8) {
                        $errors[] = $email . ' : ' . $msg;
                    }
                }
            }
            $processed++;
            $curOffset = $offset + $processed;
            self::saveProgress([
                'job_id' => $jobId,
                'campaign_id' => $campaignId,
                'subject' => $subject,
                'body' => $bodyText,
                'code_id' => $codeId,
                'code' => $code,
                'code_text' => $codeText,
                'code_image' => $codeImage,
                'code_button_label' => $codeBtnLabel,
                'code_button_url' => $codeBtnUrl,
                'code_kind' => $codeKind ?? 'keyna',
                'mail_image' => $mailImage,
                'buttons' => $cleanButtons,
                'sent_total' => $sentTotal,
                'failed_total' => $failedTotal,
                'errors' => $errors,
                'themes_sample' => $themesUsed,
                'offset' => $curOffset,
                'wave_start' => $waveStart,
                'created_by' => $by,
            ]);
            usleep(12000);
        }

        $newOffset = $offset + $processed;
        $remaining = max(0, $total - $newOffset);
        $done = $remaining === 0;
        $waveSentAfter = $newOffset - $waveStart;
        $needContinue = !$done && $waveSentAfter >= self::SEND_WAVE;

        $campaign = [
            'id' => $campaignId,
            'subject' => $subject,
            'body' => $bodyText,
            'code' => $code,
            'code_text' => $codeText,
            'code_image' => $codeImage,
            'mail_image' => $mailImage,
            'buttons' => $cleanButtons,
            'themes_sample' => array_slice(array_values(array_filter($themesUsed)), 0, 5),
            'sent' => $sentTotal,
            'failed' => $failedTotal,
            'total' => $total,
            'sent_at' => gmdate('c'),
            'created_by' => $by,
            'errors' => $errors,
            'status' => $done ? 'done' : ($needContinue ? 'paused' : 'running'),
            'offset' => $newOffset,
        ];

        if ($done) {
            self::clearProgress();
            if (!empty($isTest)) {
                return [
                    'ok' => true,
                    'message' => 'Mail d’essai envoyé à ' . $testEmail . '.',
                    'sent' => $sent,
                    'failed' => $failed,
                    'sent_total' => $sentTotal,
                    'failed_total' => $failedTotal,
                    'total' => 1,
                    'offset' => 1,
                    'remaining' => 0,
                    'done' => true,
                    'need_continue' => false,
                    'job_id' => '',
                    'batch_limit' => self::SEND_BATCH,
                    'wave' => self::SEND_WAVE,
                    'test' => true,
                ];
            }
            self::withLock(static function ($fp, array $locked) use ($campaign): bool {
                $found = false;
                foreach ($locked['campaigns'] as $i => $c) {
                    if (is_array($c) && (string) ($c['id'] ?? '') === (string) $campaign['id']) {
                        $locked['campaigns'][$i] = $campaign;
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $locked['campaigns'][] = $campaign;
                }
                if (count($locked['campaigns']) > 80) {
                    $locked['campaigns'] = array_slice($locked['campaigns'], -80);
                }
                return self::saveLocked($fp, $locked);
            });
            $who = trim($by) !== '' ? trim($by) : 'Admin';
            $notifTitle = $sentTotal . ' mail' . ($sentTotal > 1 ? 's' : '') . ' de newsletter ont été envoyé'
                . ($sentTotal > 1 ? 's' : '');
            if (is_file(__DIR__ . '/PfAdminNotif.php')) {
                require_once __DIR__ . '/PfAdminNotif.php';
                if (class_exists('PfAdminNotif', false)) {
                    try {
                        PfAdminNotif::push([
                            'type' => 'newsletter',
                            'title' => $notifTitle,
                            'body' => 'par ' . $who
                                . ($failedTotal > 0 ? (' · ' . $failedTotal . ' échec(s)') : '')
                                . ' · sur ' . $total . ' abonné(s)',
                            'action' => 'ouvrir_newsletter',
                            'ref' => (string) $campaignId,
                        ]);
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
            }
            $msg = 'Envoi terminé : ' . $sentTotal . ' envoyé(s)';
            if ($failedTotal > 0) {
                $msg .= ', ' . $failedTotal . ' échec(s)';
            }
            $msg .= ' sur ' . $total . '.';
        } else {
            self::saveProgress([
                'job_id' => $jobId,
                'campaign_id' => $campaignId,
                'subject' => $subject,
                'body' => $bodyText,
                'code_id' => $codeId,
                'code' => $code,
                'code_text' => $codeText,
                'code_image' => $codeImage,
                'code_button_label' => $codeBtnLabel,
                'code_button_url' => $codeBtnUrl,
                'code_kind' => $codeKind ?? 'keyna',
                'mail_image' => $mailImage,
                'buttons' => $cleanButtons,
                'sent_total' => $sentTotal,
                'failed_total' => $failedTotal,
                'errors' => $errors,
                'themes_sample' => $themesUsed,
                'offset' => $newOffset,
                'wave_start' => $waveStart,
                'created_by' => $by,
            ]);
            // Historique partiel mis à jour
            self::withLock(static function ($fp, array $locked) use ($campaign): bool {
                $found = false;
                foreach ($locked['campaigns'] as $i => $c) {
                    if (is_array($c) && (string) ($c['id'] ?? '') === (string) $campaign['id']) {
                        $locked['campaigns'][$i] = $campaign;
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $locked['campaigns'][] = $campaign;
                }
                if (count($locked['campaigns']) > 80) {
                    $locked['campaigns'] = array_slice($locked['campaigns'], -80);
                }
                return self::saveLocked($fp, $locked);
            });
            if ($needContinue) {
                $msg = 'Premier millier envoyé (' . $sentTotal . '/' . $total
                    . '). Cliquez pour envoyer les ' . $remaining . ' restant(s).';
            } else {
                $msg = 'Lot envoyé : +' . $sent . ' (total ' . $sentTotal . '/' . $total . ')…';
            }
        }

        return [
            'ok' => true,
            'message' => $msg,
            'sent' => $sent,
            'failed' => $failed,
            'sent_total' => $sentTotal,
            'failed_total' => $failedTotal,
            'total' => $total,
            'offset' => $newOffset,
            'remaining' => $remaining,
            'done' => $done,
            'need_continue' => $needContinue,
            'job_id' => $jobId,
            'batch_limit' => self::SEND_BATCH,
            'wave' => self::SEND_WAVE,
            'campaign' => $campaign,
        ];
    }

    /** @return array{success:bool,count:int,subscribers:list,codes:list,campaigns:list,send_progress?:?array} */
    public static function adminSnapshot(): array
    {
        try {
            self::hydrateFromKnownSources();
        } catch (Throwable $e) {
            /* snapshot même si l’import annexe échoue */
        }
        $subs = self::all();
        usort($subs, static function ($a, $b): int {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        $prog = self::loadProgress();
        $sendProgress = null;
        if (is_array($prog) && !empty($prog['job_id'])) {
            $total = count(array_values(array_filter($subs, static function ($row): bool {
                return is_array($row) && filter_var((string) ($row['email'] ?? ''), FILTER_VALIDATE_EMAIL);
            })));
            $offset = (int) ($prog['offset'] ?? 0);
            $sendProgress = [
                'job_id' => (string) $prog['job_id'],
                'offset' => $offset,
                'sent_total' => (int) ($prog['sent_total'] ?? 0),
                'failed_total' => (int) ($prog['failed_total'] ?? 0),
                'total' => $total,
                'remaining' => max(0, $total - $offset),
                'subject' => (string) ($prog['subject'] ?? ''),
            ];
        }
        $keyna = self::keynaOffersForPick();
        $codes = self::codes();
        $hidden = self::load()['hidden_offers'] ?? [];
        if (!is_array($hidden)) {
            $hidden = [];
        }
        $isHidden = static function ($row) use ($hidden): bool {
            if (!is_array($row)) {
                return true;
            }
            $ids = array((string) ($row['id'] ?? ''), (string) ($row['code'] ?? ''), (string) ($row['source_id'] ?? ''));
            foreach ($ids as $id) {
                if ($id !== '' && in_array($id, $hidden, true)) {
                    return true;
                }
            }
            return false;
        };
        $keyna = array_values(array_filter($keyna, static function ($row) use ($isHidden) {
            return !$isHidden($row);
        }));
        $codes = array_values(array_filter($codes, static function ($row) use ($isHidden) {
            return !$isHidden($row);
        }));
        if ($codes === [] && $keyna !== []) {
            $codes = $keyna;
        }
        return [
            'success' => true,
            'count' => count($subs),
            'subscribers' => $subs,
            'codes' => $codes,
            'keyna_offers' => $keyna,
            'campaigns' => self::campaigns(),
            'send_progress' => $sendProgress,
        ];
    }

    /** Complète les abonnés depuis Keyna / Espace (sans doublon). */
    private static function hydrateFromKnownSources(): void
    {
        $contacts = [];
        $idDir = dirname(__DIR__) . '/generated/keyna-identity';
        if (is_dir($idDir)) {
            foreach (glob($idDir . '/*.json') ?: [] as $file) {
                $row = json_decode((string) @file_get_contents($file), true);
                if (!is_array($row)) {
                    continue;
                }
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if ($email === '') {
                    continue;
                }
                $contacts[] = [
                    'email' => $email,
                    'prenom' => (string) ($row['prenom'] ?? $row['nom'] ?? ''),
                    'nom' => (string) ($row['nom'] ?? ''),
                    'nom_complet' => (string) ($row['nom'] ?? ''),
                    'dossier' => '',
                ];
            }
        }
        if (is_file(__DIR__ . '/PfEspaceUsers.php')) {
            try {
                require_once __DIR__ . '/PfEspaceUsers.php';
                if (class_exists('PfEspaceUsers', false)) {
                    $st = PfEspaceUsers::db()->query('SELECT nom, email FROM pf_espace_users');
                    if ($st) {
                        foreach ($st->fetchAll() as $u) {
                            if (!is_array($u)) {
                                continue;
                            }
                            $contacts[] = [
                                'email' => (string) ($u['email'] ?? ''),
                                'prenom' => '',
                                'nom' => (string) ($u['nom'] ?? ''),
                                'nom_complet' => (string) ($u['nom'] ?? ''),
                                'dossier' => '',
                            ];
                        }
                    }
                }
            } catch (Throwable $e) {
                /* ignore */
            }
        }
        if ($contacts !== []) {
            self::importBourseContacts($contacts);
        }
    }

    /**
     * Offres enregistrées côté Agent AI Keyna (pour liste déroulante Newsletter).
     * @return list<array{id:string,code:string,text:string,image_url:string,button_label?:string,button_url?:string}>
     */
    public static function keynaOffersForPick(): array
    {
        if (!is_file(__DIR__ . '/PfAgentAi.php')) {
            return [];
        }
        require_once __DIR__ . '/PfAgentAi.php';
        if (!class_exists('PfAgentAi', false)) {
            return [];
        }
        try {
            return PfAgentAi::offersForNewsletter();
        } catch (Throwable $e) {
            return [];
        }
    }
}
