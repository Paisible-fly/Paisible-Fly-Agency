<?php
/**
 * Envois WhatsApp en masse avec anti-spam Meta :
 * — textes toujours reformulés
 * — lots de 5, pause 3–5 s entre messages
 * — pause 60–120 s entre lots
 * — plafonds horaire / journalier
 * — file d’attente + cron
 */
class PfWaBulk
{
    public static $lastSendError = '';
    public const BATCH_SIZE = 5;
    public const DELAY_MIN_SEC = 3;
    public const DELAY_MAX_SEC = 5;
    public const BATCH_PAUSE_MIN_SEC = 60;
    public const BATCH_PAUSE_MAX_SEC = 120;
    public const MAX_PER_HOUR = 40;
    public const MAX_PER_DAY = 200;
    public const MAX_PER_RUN = 10;
    public const LOGIN_URL = 'https://paisiblefly.com/verification-etudiant.php';
    public const PHOTO_EXAMPLE_URL = 'https://paisiblefly.com/profil-passeport.php';

    /**
     * @param list<array{phone:string,text:string,dossier?:string,kind?:string,name?:string,media?:string}> $jobs
     * @return array{queued:int,ids:list<string>}
     */
    public static function enqueueMany(array $jobs, $cfg = null): array
    {
        $ids = [];
        $due = time();
        $i = 0;
        foreach ($jobs as $job) {
            if (!is_array($job)) {
                continue;
            }
            $phone = trim((string) ($job['phone'] ?? ''));
            $text = trim((string) ($job['text'] ?? ''));
            if ($phone === '' || $text === '') {
                continue;
            }
            /* Étaler : chaque lot de 5 commence +70–110 s après le précédent */
            $batchIndex = intdiv($i, self::BATCH_SIZE);
            $inBatch = $i % self::BATCH_SIZE;
            $jobDue = $due
                + ($batchIndex * (self::BATCH_PAUSE_MIN_SEC + 10))
                + ($inBatch * (self::DELAY_MIN_SEC + 1));
            $id = self::enqueue(array_merge($job, [
                'due_at' => $jobDue,
                'phone' => $phone,
                'text' => $text,
            ]), $cfg);
            if ($id !== '') {
                $ids[] = $id;
                $i++;
            }
        }
        return ['queued' => count($ids), 'ids' => $ids];
    }

    /**
     * @param array<string,mixed> $job
     */
    public static function enqueue(array $job, $cfg = null): string
    {
        $id = 'wab_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
        $job['id'] = $id;
        $job['queued_at'] = date('c');
        $job['due_at'] = (int) ($job['due_at'] ?? time());
        $job['attempt'] = (int) ($job['attempt'] ?? 0);
        $path = self::queueDir($cfg) . '/' . $id . '.json';
        $ok = @file_put_contents($path, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        return $ok ? $id : '';
    }

    /**
     * @return array{ok:bool,processed:int,sent:int,skipped:int,errors:int,rate_limited:bool,details:list<string>}
     */
    public static function runDue($cfg = null, int $max = 0, bool $pause = true): array
    {
        $max = $max > 0 ? $max : self::MAX_PER_RUN;
        $processed = 0;
        $sent = 0;
        $skipped = 0;
        $errors = 0;
        $rateLimited = false;
        $details = [];
        $now = time();
        $files = self::listQueueFiles($cfg);
        usort($files, static function ($a, $b) {
            $ja = json_decode((string) @file_get_contents($a), true);
            $jb = json_decode((string) @file_get_contents($b), true);
            return ((int) ($ja['due_at'] ?? 0)) <=> ((int) ($jb['due_at'] ?? 0));
        });

        $batchCount = 0;
        foreach ($files as $file) {
            if ($processed >= $max) {
                break;
            }
            $job = json_decode((string) @file_get_contents($file), true);
            if (!is_array($job)) {
                @unlink($file);
                continue;
            }
            if ((int) ($job['due_at'] ?? 0) > $now) {
                break;
            }
            if (!self::withinLimits($cfg)) {
                $rateLimited = true;
                $details[] = 'rate_limit';
                break;
            }
            $text = self::varyText(trim((string) ($job['text'] ?? '')), (string) ($job['dossier'] ?? '') . '|' . $processed);
            $phone = trim((string) ($job['phone'] ?? ''));
            $media = trim((string) ($job['media'] ?? ''));
            if ($phone === '' || $text === '') {
                $skipped++;
                @unlink($file);
                continue;
            }
            $processed++;
            $fromLine = trim((string) ($job['from_phone_id'] ?? ''));
            $ok = self::sendWhatsApp($phone, $text, $cfg, $media !== '' ? $media : null, $fromLine);
            if ($ok) {
                @unlink($file);
                $sent++;
                self::recordSend($cfg);
                $details[] = 'ok:' . ($job['dossier'] ?? $phone);
            } else {
                $errors++;
                $job['attempt'] = (int) ($job['attempt'] ?? 0) + 1;
                $job['due_at'] = time() + 120;
                $job['text'] = $text;
                $job['last_error'] = self::$lastSendError !== '' ? self::$lastSendError : 'envoi refusé';
                $job['last_fail_at'] = date('c');
                if ((int) $job['attempt'] < 8) {
                    @file_put_contents($file, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
                } else {
                    @unlink($file);
                }
                $details[] = 'fail:' . ($job['dossier'] ?? $phone) . ':' . $job['last_error'];
            }
            $batchCount++;
            if ($pause && $batchCount < self::BATCH_SIZE && $processed < $max) {
                sleep(random_int(self::DELAY_MIN_SEC, self::DELAY_MAX_SEC));
            } elseif ($batchCount >= self::BATCH_SIZE) {
                $batchCount = 0;
            }
        }

        return [
            'ok' => true,
            'processed' => $processed,
            'sent' => $sent,
            'skipped' => $skipped,
            'errors' => $errors,
            'rate_limited' => $rateLimited,
            'details' => $details,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function status($cfg = null): array
    {
        $now = time();
        $pending = 0;
        $due = 0;
        foreach (self::listQueueFiles($cfg) as $file) {
            $job = json_decode((string) @file_get_contents($file), true);
            if (!is_array($job)) {
                continue;
            }
            $pending++;
            if ((int) ($job['due_at'] ?? 0) <= $now) {
                $due++;
            }
        }
        $st = self::loadStats($cfg);
        $hourKey = date('Y-m-d-H');
        $dayKey = date('Y-m-d');
        $hour = (($st['hour_key'] ?? '') === $hourKey) ? (int) ($st['hour_count'] ?? 0) : 0;
        $day = (($st['day_key'] ?? '') === $dayKey) ? (int) ($st['day_count'] ?? 0) : 0;
        return array(
            'pending' => $pending,
            'due' => $due,
            'hour_count' => $hour,
            'day_count' => $day,
            'max_hour' => self::MAX_PER_HOUR,
            'max_day' => self::MAX_PER_DAY,
            'last_send_at' => (string) ($st['last_send_at'] ?? ''),
            'rate_limited' => $hour >= self::MAX_PER_HOUR || $day >= self::MAX_PER_DAY,
        );
    }

    /**
     * Message « non connecté » avec variation anti-spam.
     */
    public static function buildNonConnectedMessage(string $dossier, string $temps, string $seed = ''): string
    {
        $dossier = strtoupper(trim($dossier));
        $temps = trim($temps) !== '' ? trim($temps) : 'plusieurs jours';
        $seed = $seed !== '' ? $seed : ($dossier . '|' . date('Y-m-d-H') . '|' . bin2hex(random_bytes(2)));
        $opens = self::openers();
        $middles = [
            "votre dossier {$dossier} a été approuvé depuis {$temps}, veuillez vous connecter sur votre espace étudiant afin de profiter de votre bourse d’études.",
            "votre dossier {$dossier} est approuvé depuis {$temps} : connectez-vous à votre espace étudiant pour profiter de votre bourse d’études.",
            "le dossier {$dossier} figure comme approuvé depuis {$temps}. Merci de vous connecter sur l’espace étudiant pour bénéficier de votre bourse d’études.",
            "nous vous rappelons que le dossier {$dossier} a été approuvé il y a {$temps}. Connectez-vous à votre espace étudiant pour profiter de votre bourse.",
            "votre dossier {$dossier}, approuvé depuis {$temps}, attend votre connexion sur l’espace étudiant afin que vous profitiez de votre bourse d’études.",
        ];
        return self::compose($opens, $middles, self::loginClosers(), $seed);
    }

    /**
     * Photo non conforme — texte varié + lien espace étudiant (image jointe à part).
     */
    public static function buildPhotoBadMessage(string $dossier, string $nom = '', string $seed = ''): string
    {
        $dossier = strtoupper(trim($dossier));
        $seed = $seed !== '' ? $seed : ($dossier . '|photo|' . date('Y-m-d-H') . '|' . bin2hex(random_bytes(2)));
        $opens = self::openers($nom);
        $middles = [
            "concernant votre dossier {$dossier}, la photo de profil actuelle n’est pas au format passeport. Merci de la remplacer (fond uni, visage bien visible). Un exemple correct est joint à ce message.",
            "pour le dossier {$dossier}, votre photo de profil n’est pas conforme au format passeport. Veuillez la mettre à jour : fond clair uni, posture correcte. Voici un exemple à suivre.",
            "nous vous contactons au sujet du dossier {$dossier} : la photo déposée n’est pas au format passeport. Remplacez-la depuis votre espace étudiant. Exemple joint.",
            "votre dossier {$dossier} nécessite une nouvelle photo de profil au format passeport (fond uni, propre). Merci de vous connecter pour la mettre à jour — un modèle est joint.",
            "relance photo pour {$dossier} : le cliché actuel n’est pas conforme. Changez-le via l’espace étudiant en vous inspirant de l’exemple envoyé ci-dessous.",
        ];
        $closers = [
            "\n👉 Connexion : " . self::LOGIN_URL,
            "\nEspace étudiant : " . self::LOGIN_URL . "\nMerci de votre collaboration.",
            "\nLien : " . self::LOGIN_URL . "\n— Paisible Fly",
            "\nConnectez-vous ici : " . self::LOGIN_URL,
        ];
        return self::compose($opens, $middles, $closers, $seed);
    }

    /** Compte bloqué — texte varié. */
    public static function buildBlockedMessage(string $dossier, string $temps = '', string $seed = ''): string
    {
        $dossier = strtoupper(trim($dossier));
        $temps = trim($temps) !== '' ? trim($temps) : 'quelques heures';
        $seed = $seed !== '' ? $seed : ($dossier . '|block|' . date('Y-m-d-H') . '|' . bin2hex(random_bytes(2)));
        $opens = self::openers();
        $middles = [
            "votre compte lié au dossier {$dossier} est bloqué depuis {$temps}. Connectez-vous à l’espace étudiant pour le débloquer rapidement.",
            "le dossier {$dossier} est temporairement verrouillé (depuis {$temps}). Merci de vous connecter pour lever le blocage.",
            "nous vous alertons : le compte {$dossier} reste bloqué depuis {$temps}. Accédez à votre espace étudiant pour le réactiver.",
            "concernant {$dossier}, un blocage est actif depuis {$temps}. Connectez-vous sans délai pour débloquer votre espace.",
            "relance urgente — dossier {$dossier} bloqué depuis {$temps}. Utilisez le lien ci-dessous pour débloquer votre compte.",
        ];
        return self::compose($opens, $middles, self::loginClosers(), $seed);
    }

    /** Rappel paiement / rappel refusé — texte varié. */
    public static function buildPaymentReminderMessage(string $dossier, string $nom = '', string $seed = ''): string
    {
        $dossier = strtoupper(trim($dossier));
        $seed = $seed !== '' ? $seed : ($dossier . '|pay|' . date('Y-m-d-H') . '|' . bin2hex(random_bytes(2)));
        $opens = self::openers($nom);
        $middles = [
            "nous vous rappelons le paiement lié à votre dossier {$dossier}. Merci de vous connecter à votre espace étudiant pour régulariser.",
            "un rappel concernant le règlement du dossier {$dossier} : finalisez le paiement via l’espace étudiant dès que possible.",
            "votre dossier {$dossier} attend encore le paiement. Accédez à votre espace pour procéder au règlement en toute sécurité.",
            "relance paiement pour {$dossier} — merci de finaliser depuis votre espace étudiant Paisible Fly.",
            "au sujet du dossier {$dossier}, pensez à régulariser le paiement depuis votre espace étudiant.",
        ];
        return self::compose($opens, $middles, self::loginClosers(), $seed);
    }

    /**
     * Fichier image d’exemple photo passeport (cache local ou téléchargement).
     */
    public static function resolvePhotoExamplePath($cfg = null): string
    {
        $root = dirname(__DIR__);
        $candidates = [
            $root . '/assets/images/profil-passeport.jpg',
            $root . '/assets/images/profil-passeport.jpeg',
            $root . '/assets/images/profil-passeport.png',
            $root . '/profil-passeport.jpg',
            $root . '/profil-passeport.png',
        ];
        foreach ($candidates as $p) {
            if (is_file($p) && filesize($p) > 200) {
                return $p;
            }
        }
        $cacheDir = self::root($cfg) . '/wa-media';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $cacheJpg = $cacheDir . '/profil-passeport.jpg';
        $cachePng = $cacheDir . '/profil-passeport.png';
        if (is_file($cacheJpg) && (time() - (int) @filemtime($cacheJpg)) < 86400 && filesize($cacheJpg) > 200) {
            return $cacheJpg;
        }
        if (is_file($cachePng) && (time() - (int) @filemtime($cachePng)) < 86400 && filesize($cachePng) > 200) {
            return $cachePng;
        }
        $bin = self::httpGetBinary(self::PHOTO_EXAMPLE_URL);
        if ($bin === null || strlen($bin) < 200) {
            return is_file($cacheJpg) ? $cacheJpg : (is_file($cachePng) ? $cachePng : '');
        }
        $isPng = (strncmp($bin, "\x89PNG", 4) === 0);
        $dest = $isPng ? $cachePng : $cacheJpg;
        if (@file_put_contents($dest, $bin, LOCK_EX) !== false) {
            return $dest;
        }
        return '';
    }

    public static function varyText(string $text, string $seed = ''): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $seed = $seed !== '' ? $seed : bin2hex(random_bytes(3));
        /* Légères permutations d’espaces / ponctuation pour casser l’empreinte exacte */
        $variants = [
            $text,
            preg_replace('/,\s+/u', ', ', $text) ?? $text,
            preg_replace('/\s+/u', ' ', $text) ?? $text,
        ];
        if (preg_match('/^(Cher\/Chère client\(e\)|Bonjour cher\/chère client\(e\)|Cher client, chère cliente|Hello cher\/chère client\(e\)|Bonjour )/u', $text)) {
            return $text; /* déjà varié en amont */
        }
        $pick = $variants[self::pick($seed, count($variants))];
        $tags = ['', "\n— Paisible Fly", "\nMerci.", ''];
        $tag = $tags[self::pick($seed . 't', count($tags))];
        if ($tag !== '' && stripos($pick, 'Paisible Fly') === false && stripos($pick, 'Merci') === false) {
            $pick .= $tag;
        }
        return $pick;
    }

    private static function sendWhatsApp(string $phone, string $text, $cfg = null, ?string $mediaPath = null, string $fromPhoneId = ''): bool
    {
        self::$lastSendError = '';
        if (is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
            require_once __DIR__ . '/PfWhatsAppMeta.php';
            if (class_exists('PfWhatsAppMeta', false) && method_exists('PfWhatsAppMeta', 'sendAutomationMessage')) {
                try {
                    $sentMeta = PfWhatsAppMeta::sendAutomationMessage($phone, $text, array(), $cfg, $fromPhoneId);
                    if (!empty($sentMeta['ok'])) {
                        return true;
                    }
                    self::$lastSendError = trim((string) ($sentMeta['error'] ?? 'Meta a refusé l’envoi'));
                } catch (Throwable $eMeta) {
                    self::$lastSendError = $eMeta->getMessage();
                }
            }
        }
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            if (self::$lastSendError === '') {
                self::$lastSendError = 'Aucun canal WhatsApp disponible';
            }
            return false;
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!class_exists('PfUnipile', false)) {
            return false;
        }
        try {
            if (!method_exists('PfUnipile', 'startChatByPhone')) {
                return false;
            }
            $r = PfUnipile::startChatByPhone($phone, $text, '', $cfg);
            $textOk = !empty($r['ok']);
            $chatId = trim((string) ($r['chat_id'] ?? ''));
            $accountId = trim((string) ($r['account_id'] ?? ''));
            $mediaPath = $mediaPath !== null ? trim($mediaPath) : '';
            if ($mediaPath !== '' && is_file($mediaPath) && method_exists('PfUnipile', 'sendChatAttachment')) {
                if ($chatId === '') {
                    $r2 = PfUnipile::startChatByPhone($phone, '', $accountId, $cfg);
                    $chatId = trim((string) ($r2['chat_id'] ?? ''));
                    if ($accountId === '') {
                        $accountId = trim((string) ($r2['account_id'] ?? ''));
                    }
                }
                if ($chatId !== '') {
                    $att = PfUnipile::sendChatAttachment($chatId, $mediaPath, $accountId, $cfg, [
                        'text' => '', /* légende déjà dans le message texte */
                    ]);
                    if (!empty($att['ok'])) {
                        return true;
                    }
                }
            }
            if (!$textOk && self::$lastSendError === '') {
                self::$lastSendError = trim((string) ($r['error'] ?? 'Unipile a refusé l’envoi'));
            }
            return $textOk;
        } catch (Throwable $e) {
            if (self::$lastSendError === '') {
                self::$lastSendError = $e->getMessage();
            }
            return false;
        }
    }

    /** @return list<string> */
    private static function openers(string $nom = ''): array
    {
        $opens = [
            'Cher/Chère client(e)',
            'Bonjour cher/chère client(e)',
            'Cher client, chère cliente',
            'Hello cher/chère client(e)',
        ];
        $nom = trim($nom);
        if ($nom !== '') {
            $opens[] = 'Bonjour ' . $nom;
            $opens[] = 'Cher/Chère ' . $nom;
        }
        return $opens;
    }

    /** @return list<string> */
    private static function loginClosers(): array
    {
        return [
            "\n👉 " . self::LOGIN_URL,
            "\nLien : " . self::LOGIN_URL,
            "\nEspace étudiant : " . self::LOGIN_URL,
            "\n" . self::LOGIN_URL . "\nÀ très bientôt.",
        ];
    }

    /**
     * @param list<string> $opens
     * @param list<string> $middles
     * @param list<string> $closers
     */
    private static function compose(array $opens, array $middles, array $closers, string $seed): string
    {
        $o = $opens[self::pick($seed, count($opens))];
        $m = $middles[self::pick($seed . 'm', count($middles))];
        $c = $closers[self::pick($seed . 'c', count($closers))];
        return $o . ', ' . $m . $c;
    }

    private static function httpGetBinary(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 25,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'PaisibleFly-WA/1.0',
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code >= 200 && $code < 300 && is_string($body) && $body !== '') {
                return $body;
            }
        }
        $ctx = stream_context_create([
            'http' => ['timeout' => 25, 'header' => "User-Agent: PaisibleFly-WA/1.0\r\n"],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        return is_string($body) && $body !== '' ? $body : null;
    }

    private static function withinLimits($cfg = null): bool
    {
        $st = self::loadStats($cfg);
        $hour = (int) ($st['hour_count'] ?? 0);
        $day = (int) ($st['day_count'] ?? 0);
        $hourKey = date('Y-m-d-H');
        $dayKey = date('Y-m-d');
        if (($st['hour_key'] ?? '') !== $hourKey) {
            $hour = 0;
        }
        if (($st['day_key'] ?? '') !== $dayKey) {
            $day = 0;
        }
        return $hour < self::MAX_PER_HOUR && $day < self::MAX_PER_DAY;
    }

    private static function recordSend($cfg = null): void
    {
        $st = self::loadStats($cfg);
        $hourKey = date('Y-m-d-H');
        $dayKey = date('Y-m-d');
        if (($st['hour_key'] ?? '') !== $hourKey) {
            $st['hour_key'] = $hourKey;
            $st['hour_count'] = 0;
        }
        if (($st['day_key'] ?? '') !== $dayKey) {
            $st['day_key'] = $dayKey;
            $st['day_count'] = 0;
        }
        $st['hour_count'] = (int) ($st['hour_count'] ?? 0) + 1;
        $st['day_count'] = (int) ($st['day_count'] ?? 0) + 1;
        $st['last_send_at'] = date('c');
        @file_put_contents(self::statsPath($cfg), json_encode($st, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    /** @return array<string,mixed> */
    private static function loadStats($cfg = null): array
    {
        $path = self::statsPath($cfg);
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? $raw : [];
    }

    /** @return list<string> */
    private static function listQueueFiles($cfg = null): array
    {
        return @glob(self::queueDir($cfg) . '/*.json') ?: [];
    }

    private static function queueDir($cfg = null): string
    {
        $d = self::root($cfg) . '/wa-bulk-queue';
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        return $d;
    }

    private static function statsPath($cfg = null): string
    {
        return self::root($cfg) . '/wa-bulk-stats.json';
    }

    private static function root($cfg = null): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return rtrim($dir, '/\\');
    }

    private static function pick(string $seed, int $n): int
    {
        if ($n <= 1) {
            return 0;
        }
        return abs((int) sprintf('%u', crc32($seed))) % $n;
    }
}
