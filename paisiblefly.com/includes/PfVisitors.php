<?php
/**
 * Suivi visiteurs site — generated/visitors-sessions.json
 * IP, pays (GeoIP), pages, clics, durée.
 */
declare(strict_types=1);

class PfVisitors
{
    private const MAX_SESSIONS = 2500;
    private const MAX_PAGES = 80;
    private const MAX_CLICKS = 120;
    private const ONLINE_SEC = 120;
    private const GEO_CACHE_TTL = 86400 * 7;

    public static function dataFile(): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/visitors-sessions.json';
    }

    public static function geoCacheFile(): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/visitors-geo-cache.json';
    }

    /** @return array{sessions:list<array>,updated_at?:string} */
    private static function emptyData(): array
    {
        return ['sessions' => []];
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
            throw new RuntimeException('Impossible d’ouvrir le stockage visiteurs.');
        }
        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Serveur occupé.');
            }
            rewind($fp);
            $raw = stream_get_contents($fp);
            $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if (!is_array($data)) {
                $data = self::emptyData();
            }
            if (!isset($data['sessions']) || !is_array($data['sessions'])) {
                $data['sessions'] = [];
            }
            $result = $fn($data);
            $data['sessions'] = array_values($data['sessions'] ?? []);
            if (count($data['sessions']) > self::MAX_SESSIONS) {
                $data['sessions'] = array_slice($data['sessions'], 0, self::MAX_SESSIONS);
            }
            $data['updated_at'] = gmdate('c');
            $json = json_encode($data, JSON_UNESCAPED_UNICODE);
            if ($json !== false) {
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, $json);
                fflush($fp);
            }
            return $result;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public static function clientIp(): string
    {
        $candidates = [];
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $candidates[] = (string) $_SERVER['HTTP_CF_CONNECTING_IP'];
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
            $candidates[] = trim((string) ($parts[0] ?? ''));
        }
        if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $candidates[] = (string) $_SERVER['HTTP_X_REAL_IP'];
        }
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $candidates[] = (string) $_SERVER['REMOTE_ADDR'];
        }
        foreach ($candidates as $ip) {
            $ip = trim($ip);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return '0.0.0.0';
    }

    /** @return array{country:string,country_code:string,city:string,region:string,lat:?float,lon:?float} */
    public static function resolveGeo(string $ip): array
    {
        $empty = [
            'country' => 'Inconnu',
            'country_code' => '',
            'city' => '',
            'region' => '',
            'lat' => null,
            'lon' => null,
        ];
        if ($ip === '' || $ip === '0.0.0.0' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return $empty;
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return [
                'country' => 'Réseau local',
                'country_code' => 'LAN',
                'city' => '',
                'region' => '',
                'lat' => null,
                'lon' => null,
            ];
        }

        $cf = strtoupper(trim((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
        if ($cf !== '' && $cf !== 'XX' && strlen($cf) === 2) {
            $names = self::countryNames();
            $base = [
                'country' => $names[$cf] ?? $cf,
                'country_code' => $cf,
                'city' => '',
                'region' => '',
                'lat' => null,
                'lon' => null,
            ];
        } else {
            $base = $empty;
        }

        $cached = self::geoFromCache($ip);
        if ($cached !== null) {
            return $cached;
        }

        $looked = self::geoLookupRemote($ip);
        if ($looked !== null) {
            self::geoToCache($ip, $looked);
            return $looked;
        }

        return $base['country_code'] !== '' ? $base : $empty;
    }

    /** @return array<string,string> */
    private static function countryNames(): array
    {
        return [
            'AF' => 'Afghanistan', 'AL' => 'Albanie', 'DZ' => 'Algérie', 'AO' => 'Angola',
            'AR' => 'Argentine', 'AU' => 'Australie', 'AT' => 'Autriche', 'BE' => 'Belgique',
            'BJ' => 'Bénin', 'BR' => 'Brésil', 'BF' => 'Burkina Faso', 'BI' => 'Burundi',
            'CM' => 'Cameroun', 'CA' => 'Canada', 'CF' => 'Centrafrique', 'TD' => 'Tchad',
            'CL' => 'Chili', 'CN' => 'Chine', 'CG' => 'Congo', 'CD' => 'RD Congo',
            'CI' => 'Côte d’Ivoire', 'HR' => 'Croatie', 'CU' => 'Cuba', 'CZ' => 'Tchéquie',
            'DK' => 'Danemark', 'DJ' => 'Djibouti', 'EG' => 'Égypte', 'GQ' => 'Guinée équatoriale',
            'ET' => 'Éthiopie', 'FI' => 'Finlande', 'FR' => 'France', 'GA' => 'Gabon',
            'GM' => 'Gambie', 'DE' => 'Allemagne', 'GH' => 'Ghana', 'GN' => 'Guinée',
            'GW' => 'Guinée-Bissau', 'HT' => 'Haïti', 'IN' => 'Inde', 'IT' => 'Italie',
            'JP' => 'Japon', 'KE' => 'Kenya', 'LR' => 'Libéria', 'LY' => 'Libye',
            'MG' => 'Madagascar', 'ML' => 'Mali', 'MR' => 'Mauritanie', 'MU' => 'Maurice',
            'MA' => 'Maroc', 'MZ' => 'Mozambique', 'NE' => 'Niger', 'NG' => 'Nigéria',
            'NL' => 'Pays-Bas', 'NO' => 'Norvège', 'PK' => 'Pakistan', 'PT' => 'Portugal',
            'RW' => 'Rwanda', 'SN' => 'Sénégal', 'SL' => 'Sierra Leone', 'SO' => 'Somalie',
            'ZA' => 'Afrique du Sud', 'ES' => 'Espagne', 'SD' => 'Soudan', 'SE' => 'Suède',
            'CH' => 'Suisse', 'TZ' => 'Tanzanie', 'TG' => 'Togo', 'TN' => 'Tunisie',
            'TR' => 'Turquie', 'UG' => 'Ouganda', 'GB' => 'Royaume-Uni', 'US' => 'États-Unis',
            'ZM' => 'Zambie', 'ZW' => 'Zimbabwe',
        ];
    }

    /** @return ?array{country:string,country_code:string,city:string,region:string,lat:?float,lon:?float} */
    private static function geoFromCache(string $ip): ?array
    {
        $file = self::geoCacheFile();
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || !isset($data[$ip]) || !is_array($data[$ip])) {
            return null;
        }
        $row = $data[$ip];
        $ts = (int) ($row['_ts'] ?? 0);
        if ($ts > 0 && (time() - $ts) > self::GEO_CACHE_TTL) {
            return null;
        }
        unset($row['_ts']);
        return [
            'country' => (string) ($row['country'] ?? 'Inconnu'),
            'country_code' => (string) ($row['country_code'] ?? ''),
            'city' => (string) ($row['city'] ?? ''),
            'region' => (string) ($row['region'] ?? ''),
            'lat' => isset($row['lat']) ? (float) $row['lat'] : null,
            'lon' => isset($row['lon']) ? (float) $row['lon'] : null,
        ];
    }

    /** @param array{country:string,country_code:string,city:string,region:string,lat:?float,lon:?float} $geo */
    private static function geoToCache(string $ip, array $geo): void
    {
        $file = self::geoCacheFile();
        $data = [];
        if (is_file($file)) {
            $raw = @file_get_contents($file);
            $prev = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($prev)) {
                $data = $prev;
            }
        }
        $geo['_ts'] = time();
        $data[$ip] = $geo;
        if (count($data) > 4000) {
            $data = array_slice($data, -3000, null, true);
        }
        @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** @return ?array{country:string,country_code:string,city:string,region:string,lat:?float,lon:?float} */
    private static function geoLookupRemote(string $ip): ?array
    {
        $url = 'http://ip-api.com/json/' . rawurlencode($ip)
            . '?fields=status,country,countryCode,regionName,city,lat,lon&lang=fr';
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 2.5,
                'ignore_errors' => true,
                'header' => "Accept: application/json\r\nUser-Agent: PaisibleFlyVisitors/1.0\r\n",
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $j = json_decode($raw, true);
        if (!is_array($j) || ($j['status'] ?? '') !== 'success') {
            return null;
        }
        return [
            'country' => (string) ($j['country'] ?? 'Inconnu'),
            'country_code' => strtoupper((string) ($j['countryCode'] ?? '')),
            'city' => (string) ($j['city'] ?? ''),
            'region' => (string) ($j['regionName'] ?? ''),
            'lat' => isset($j['lat']) ? (float) $j['lat'] : null,
            'lon' => isset($j['lon']) ? (float) $j['lon'] : null,
        ];
    }

    public static function newSid(): string
    {
        try {
            return bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            return md5(uniqid((string) mt_rand(), true));
        }
    }

    private static function sanitizePath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '/';
        }
        if (strlen($path) > 300) {
            $path = substr($path, 0, 300);
        }
        return $path;
    }

    private static function sanitizeLabel(string $label): string
    {
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        if (strlen($label) > 160) {
            $label = substr($label, 0, 157) . '…';
        }
        return $label;
    }

    /** Clé canonique pour agréger les stats pages (/foo et /foo.php → /foo). */
    public static function normalizePageKey(string $path): string
    {
        $path = self::sanitizePath($path);
        $p = strtolower((string) (parse_url($path, PHP_URL_PATH) ?? $path));
        if ($p !== '/' && str_ends_with($p, '.php')) {
            $p = substr($p, 0, -4);
        }
        return $p !== '' ? $p : '/';
    }

    /** Libellé lisible pour une URL de page (analytics). */
    public static function pathLabel(string $path): string
    {
        $key = self::normalizePageKey($path);
        static $map = null;
        if ($map === null) {
            $map = [
                '/' => 'Accueil',
                '/assistance' => 'Assistance Keyna',
                '/assistance-call' => 'Appel Keyna',
                '/verification-etudiant' => 'Vérification étudiant',
                '/formulaire-bourse' => 'Formulaire bourse',
                '/nif' => 'Demande NIF',
                '/recherche-nif' => 'Recherche NIF',
                '/passeport' => 'Passeport',
                '/passeport-basic' => 'Passeport Basic',
                '/passeport-standard' => 'Passeport Standard',
                '/passeport-premium' => 'Passeport Premium',
                '/rendez-vous' => 'Rendez-vous',
                '/reservez-voyage' => 'Réserver voyage',
                '/utilisateurs' => 'Espace client',
            ];
        }
        return $map[$key] ?? ($key === '/' ? '/' : $key);
    }

    /**
     * Ingestion beacon (public).
     *
     * @param array<string,mixed> $payload
     * @return array{success:bool,sid:string,message?:string}
     */
    public static function ingest(array $payload): array
    {
        $sid = preg_replace('/[^a-f0-9]/', '', strtolower((string) ($payload['sid'] ?? '')));
        if ($sid === '' || strlen($sid) < 16) {
            $sid = self::newSid();
        }
        $event = strtolower(trim((string) ($payload['event'] ?? 'page')));
        if (!in_array($event, ['page', 'click', 'heartbeat', 'end', 'start'], true)) {
            $event = 'page';
        }

        $ip = self::clientIp();
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 280);
        $referrer = substr((string) ($payload['referrer'] ?? $_SERVER['HTTP_REFERER'] ?? ''), 0, 400);
        $path = self::sanitizePath((string) ($payload['path'] ?? '/'));
        $title = self::sanitizeLabel((string) ($payload['title'] ?? ''));
        $label = self::sanitizeLabel((string) ($payload['label'] ?? ''));
        $href = self::sanitizePath((string) ($payload['href'] ?? ''));
        $delta = max(0, min(120, (int) ($payload['duration_delta'] ?? 0)));
        $now = time();
        $geoPre = null;

        try {
            // Pré-résolution hors lock si nouvelle session probable
            $needGeo = true;
            if (is_file(self::dataFile())) {
                $peek = json_decode((string) @file_get_contents(self::dataFile()), true);
                if (is_array($peek) && isset($peek['sessions']) && is_array($peek['sessions'])) {
                    foreach ($peek['sessions'] as $row) {
                        if (is_array($row) && ($row['sid'] ?? '') === $sid) {
                            $needGeo = false;
                            break;
                        }
                    }
                }
            }
            if ($needGeo) {
                $geoPre = self::resolveGeo($ip);
            }

            self::withLock(function (array &$data) use (
                $sid, $event, $ip, $ua, $referrer, $path, $title, $label, $href, $delta, $now, $geoPre
            ) {
                $idx = -1;
                foreach ($data['sessions'] as $i => $row) {
                    if (is_array($row) && ($row['sid'] ?? '') === $sid) {
                        $idx = (int) $i;
                        break;
                    }
                }

                if ($idx < 0) {
                    $geo = is_array($geoPre) ? $geoPre : self::resolveGeo($ip);
                    $session = [
                        'id' => self::newSid(),
                        'sid' => $sid,
                        'ip' => $ip,
                        'country' => $geo['country'],
                        'country_code' => $geo['country_code'],
                        'city' => $geo['city'],
                        'region' => $geo['region'],
                        'lat' => $geo['lat'],
                        'lon' => $geo['lon'],
                        'ua' => $ua,
                        'referrer' => $referrer,
                        'started_at' => $now,
                        'last_seen' => $now,
                        'duration_sec' => 0,
                        'pages' => [],
                        'clicks' => [],
                        'page_count' => 0,
                        'click_count' => 0,
                    ];
                    array_unshift($data['sessions'], $session);
                    $idx = 0;
                }

                $s = &$data['sessions'][$idx];
                if (!is_array($s)) {
                    return null;
                }
                $s['last_seen'] = $now;
                if (($s['ip'] ?? '') === '' || ($s['ip'] ?? '') === '0.0.0.0') {
                    $s['ip'] = $ip;
                }
                if ($delta > 0) {
                    $s['duration_sec'] = (int) ($s['duration_sec'] ?? 0) + $delta;
                } else {
                    $elapsed = max(0, $now - (int) ($s['started_at'] ?? $now));
                    $cur = (int) ($s['duration_sec'] ?? 0);
                    if ($elapsed > $cur && ($event === 'heartbeat' || $event === 'end')) {
                        $s['duration_sec'] = min($elapsed, $cur + 30);
                    }
                }

                if ($event === 'page' || $event === 'start') {
                    $pages = is_array($s['pages'] ?? null) ? $s['pages'] : [];
                    $lastPath = '';
                    if ($pages) {
                        $last = $pages[count($pages) - 1];
                        $lastPath = is_array($last) ? (string) ($last['path'] ?? '') : '';
                    }
                    if ($path !== $lastPath || !$pages) {
                        $pages[] = [
                            'path' => $path,
                            'title' => $title,
                            'at' => $now,
                        ];
                        if (count($pages) > self::MAX_PAGES) {
                            $pages = array_slice($pages, -self::MAX_PAGES);
                        }
                        $s['pages'] = $pages;
                        $s['page_count'] = count($pages);
                    }
                }

                if ($event === 'click') {
                    $clicks = is_array($s['clicks'] ?? null) ? $s['clicks'] : [];
                    $clicks[] = [
                        'label' => $label !== '' ? $label : ($href !== '' ? $href : 'Clic'),
                        'href' => $href,
                        'path' => $path,
                        'at' => $now,
                    ];
                    if (count($clicks) > self::MAX_CLICKS) {
                        $clicks = array_slice($clicks, -self::MAX_CLICKS);
                    }
                    $s['clicks'] = $clicks;
                    $s['click_count'] = count($clicks);
                }

                unset($s);
                return null;
            });
        } catch (Throwable $e) {
            return ['success' => false, 'sid' => $sid, 'message' => $e->getMessage()];
        }

        return ['success' => true, 'sid' => $sid];
    }

    public static function formatDuration(int $sec): array
    {
        $sec = max(0, $sec);
        $h = intdiv($sec, 3600);
        $m = intdiv($sec % 3600, 60);
        $s = $sec % 60;
        $totalMin = intdiv($sec, 60);
        $label = '';
        if ($h > 0) {
            $label = $h . ' h ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . ' min';
        } elseif ($m > 0) {
            $label = $m . ' min ' . str_pad((string) $s, 2, '0', STR_PAD_LEFT) . ' s';
        } else {
            $label = $s . ' s';
        }
        return [
            'sec' => $sec,
            'hours' => $h,
            'minutes' => $m,
            'total_minutes' => $totalMin,
            'label' => $label,
        ];
    }

    /** @return array{success:bool,stats:array,sessions:list,online:int} */
    public static function adminSnapshot(int $limit = 80, string $q = ''): array
    {
        $limit = max(10, min(200, $limit));
        $q = mb_strtolower(trim($q));
        $now = time();
        $dayStart = strtotime('today');

        $raw = [];
        if (is_file(self::dataFile())) {
            $j = json_decode((string) @file_get_contents(self::dataFile()), true);
            if (is_array($j) && isset($j['sessions']) && is_array($j['sessions'])) {
                $raw = $j['sessions'];
            }
        }

        $online = 0;
        $today = 0;
        $durSum = 0;
        $durN = 0;
        $countries = [];
        $pagesTop = [];
        $clicksTop = [];
        $sessions = [];

        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $last = (int) ($row['last_seen'] ?? 0);
            $started = (int) ($row['started_at'] ?? 0);
            $dur = (int) ($row['duration_sec'] ?? 0);
            if ($last >= ($now - self::ONLINE_SEC)) {
                $online++;
            }
            if ($started >= $dayStart || $last >= $dayStart) {
                $today++;
            }
            if ($dur > 0) {
                $durSum += $dur;
                $durN++;
            }
            $cc = (string) ($row['country_code'] ?? '');
            $cname = (string) ($row['country'] ?? 'Inconnu');
            $ck = $cc !== '' ? $cc : $cname;
            if (!isset($countries[$ck])) {
                $countries[$ck] = ['code' => $cc, 'name' => $cname, 'count' => 0];
            }
            $countries[$ck]['count']++;

            foreach ((array) ($row['pages'] ?? []) as $p) {
                if (!is_array($p)) {
                    continue;
                }
                $path = (string) ($p['path'] ?? '/');
                $pkey = self::normalizePageKey($path);
                if (!isset($pagesTop[$pkey])) {
                    $pagesTop[$pkey] = [
                        'path' => $path,
                        'label' => self::pathLabel($path),
                        'count' => 0,
                    ];
                }
                $pagesTop[$pkey]['count']++;
            }
            foreach ((array) ($row['clicks'] ?? []) as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $lab = (string) ($c['label'] ?? 'Clic');
                if ($lab === '') {
                    $lab = 'Clic';
                }
                $clicksTop[$lab] = ($clicksTop[$lab] ?? 0) + 1;
            }

            if ($q !== '') {
                $hay = mb_strtolower(implode(' ', [
                    (string) ($row['ip'] ?? ''),
                    (string) ($row['country'] ?? ''),
                    (string) ($row['city'] ?? ''),
                    (string) ($row['region'] ?? ''),
                    (string) ($row['sid'] ?? ''),
                ]));
                $match = strpos($hay, $q) !== false;
                if (!$match) {
                    foreach ((array) ($row['pages'] ?? []) as $p) {
                        if (is_array($p) && strpos(mb_strtolower((string) ($p['path'] ?? '')), $q) !== false) {
                            $match = true;
                            break;
                        }
                    }
                }
                if (!$match) {
                    continue;
                }
            }

            $fd = self::formatDuration($dur);
            $sessions[] = [
                'id' => (string) ($row['id'] ?? ''),
                'sid' => (string) ($row['sid'] ?? ''),
                'ip' => (string) ($row['ip'] ?? ''),
                'country' => $cname,
                'country_code' => $cc,
                'city' => (string) ($row['city'] ?? ''),
                'region' => (string) ($row['region'] ?? ''),
                'lat' => $row['lat'] ?? null,
                'lon' => $row['lon'] ?? null,
                'started_at' => $started,
                'started_label' => $started ? date('d/m/Y H:i', $started) : '—',
                'last_seen' => $last,
                'last_label' => $last ? date('d/m/Y H:i', $last) : '—',
                'online' => $last >= ($now - self::ONLINE_SEC),
                'duration_sec' => $dur,
                'duration' => $fd,
                'page_count' => (int) ($row['page_count'] ?? count((array) ($row['pages'] ?? []))),
                'click_count' => (int) ($row['click_count'] ?? count((array) ($row['clicks'] ?? []))),
                'pages' => array_values(array_filter(array_map(static function ($p) {
                    if (!is_array($p)) {
                        return null;
                    }
                    $at = (int) ($p['at'] ?? 0);
                    return [
                        'path' => (string) ($p['path'] ?? '/'),
                        'title' => (string) ($p['title'] ?? ''),
                        'label' => self::pathLabel((string) ($p['path'] ?? '/')),
                        'at' => $at,
                        'at_label' => $at ? date('H:i:s', $at) : '',
                    ];
                }, (array) ($row['pages'] ?? [])))),
                'clicks' => array_values(array_filter(array_map(static function ($c) {
                    if (!is_array($c)) {
                        return null;
                    }
                    $at = (int) ($c['at'] ?? 0);
                    return [
                        'label' => (string) ($c['label'] ?? 'Clic'),
                        'href' => (string) ($c['href'] ?? ''),
                        'path' => (string) ($c['path'] ?? ''),
                        'at' => $at,
                        'at_label' => $at ? date('H:i:s', $at) : '',
                    ];
                }, (array) ($row['clicks'] ?? [])))),
                'referrer' => (string) ($row['referrer'] ?? ''),
                'ua' => (string) ($row['ua'] ?? ''),
            ];
        }

        usort($sessions, static function ($a, $b) {
            return ((int) ($b['last_seen'] ?? 0)) <=> ((int) ($a['last_seen'] ?? 0));
        });
        $total = count($sessions);
        $sessions = array_slice($sessions, 0, $limit);

        uasort($countries, static function ($a, $b) {
            return ((int) $b['count']) <=> ((int) $a['count']);
        });
        uasort($pagesTop, static function ($a, $b) {
            return ((int) ($b['count'] ?? 0)) <=> ((int) ($a['count'] ?? 0));
        });
        arsort($clicksTop);

        $avg = $durN > 0 ? (int) round($durSum / $durN) : 0;

        return [
            'success' => true,
            'online' => $online,
            'stats' => [
                'online' => $online,
                'today' => $today,
                'total' => count($raw),
                'avg_duration' => self::formatDuration($avg),
                'countries' => array_values(array_slice($countries, 0, 12)),
                'pages_top' => array_values(array_slice($pagesTop, 0, 12)),
                'clicks_top' => array_map(static function ($label, $count) {
                    return ['label' => $label, 'count' => $count];
                }, array_keys(array_slice($clicksTop, 0, 8, true)), array_values(array_slice($clicksTop, 0, 8, true))),
            ],
            'sessions' => $sessions,
            'filtered' => $total,
        ];
    }
}
