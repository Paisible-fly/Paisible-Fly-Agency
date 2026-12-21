<?php
/**
 * Catalogue officiel des destinations (page nos-destinations.php).
 * Source : const DEST dans nos-destinations.php, sinon fallback embarqué.
 */
class PfKeynaDestinations
{
    /** @var list<array<string,mixed>>|null */
    private static $cache = null;

    /** @return list<array<string,mixed>> */
    public static function refresh(): void
    {
        self::$cache = null;
    }

    public static function catalog(): array
    {
        if (is_array(self::$cache)) {
            return self::$cache;
        }
        $fromFile = self::loadFromSiteFile();
        $extra = self::loadExtra();
        $merged = self::mergeByName($fromFile, $extra);
        if ($merged !== []) {
            self::$cache = $merged;
            return self::$cache;
        }
        $inc = __DIR__ . '/pf-destinations-catalog.inc.php';
        if (is_file($inc)) {
            $raw = include $inc;
            if (is_array($raw)) {
                self::$cache = self::mergeByName(self::normalizeList($raw), $extra);
                return self::$cache;
            }
        }
        self::$cache = $extra;
        return self::$cache;
    }

    /** Code ISO drapeau (aligné sur nos-destinations.php). */
    public static function flagIso(string $name): string
    {
        $row = self::find($name);
        if (is_array($row)) {
            $flag = strtolower(trim((string) ($row['flag'] ?? '')));
            if (preg_match('/^[a-z]{2}$/', $flag)) {
                return $flag;
            }
        }
        static $map = [
            'Canada' => 'ca', 'Espagne' => 'es', 'Suisse' => 'ch', 'Grèce' => 'gr',
            'Belgique' => 'be', 'France' => 'fr', 'Turquie' => 'tr', 'États-Unis' => 'us',
            'Brésil' => 'br', 'Malaisie' => 'my', 'Serbie' => 'rs', 'Dubaï' => 'ae',
            'Albanie' => 'al', 'Chine' => 'cn', 'Algérie' => 'dz', 'Grande Bretagne UK' => 'gb',
            'Singapour' => 'sg', 'Afrique du Sud' => 'za', 'Géorgie' => 'ge', 'Indonésie' => 'id',
            'Corée du Sud' => 'kr', 'Inde' => 'in', 'Irlande' => 'ie', 'Moldavie' => 'md',
            'Tunisie' => 'tn', 'Thaïlande' => 'th', 'Portugal' => 'pt', 'Maroc' => 'ma', 'Japon' => 'jp',
        ];
        $name = trim($name);

        return $map[$name] ?? 'un';
    }

    /**
     * Destinations officielles pour les formulaires (ordre alphabétique).
     *
     * @return list<array{name:string,iso:string}>
     */
    public static function listedForForms(): array
    {
        $out = [];
        foreach (self::catalog() as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $iso = strtolower(trim((string) ($row['flag'] ?? '')));
            if (!preg_match('/^[a-z]{2}$/', $iso)) {
                $iso = self::flagIso($name);
            }
            $out[] = ['name' => $name, 'iso' => $iso];
        }
        usort($out, static function ($a, $b) {
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        return $out;
    }

    /** @return list<string> */
    public static function countryNames(): array
    {
        $out = [];
        foreach (self::catalog() as $row) {
            $n = trim((string) ($row['name'] ?? ''));
            if ($n !== '' && !in_array($n, $out, true)) {
                $out[] = $n;
            }
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public static function find(string $country): ?array
    {
        $needle = self::slug($country);
        if ($needle === '') {
            return null;
        }
        foreach (self::catalog() as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '' && self::slug($name) === $needle) {
                return $row;
            }
            if ($name !== '' && mb_stripos($country, $name, 0, 'UTF-8') !== false) {
                return $row;
            }
        }
        return null;
    }

    /** Titre carousel grand format : « Visa Visiteur - SUISSE ». */
    public static function carouselTitle(array $row): string
    {
        $name = trim((string) ($row['name'] ?? ''));
        $nameUp = function_exists('mb_strtoupper')
            ? mb_strtoupper($name, 'UTF-8')
            : strtoupper($name);
        $vt = trim((string) ($row['visaType'] ?? 'Tourisme'));
        $hasTourisme = (bool) preg_match('/tourisme/ui', $vt);
        $hasEtudes = (bool) preg_match('/[eé]tudes/ui', $vt);
        if ($hasTourisme && $hasEtudes) {
            $label = 'Visa Visiteur / Études';
        } elseif ($hasEtudes) {
            $label = 'Visa Études';
        } else {
            $label = 'Visa Visiteur';
        }
        return $label . ' - ' . ($nameUp !== '' ? $nameUp : 'DESTINATION');
    }

    public static function compactLine(array $row): string
    {
        $title = self::carouselTitle($row);
        $duree = trim((string) ($row['duree'] ?? ''));
        $avance = $row['avance'] ?? '';
        $parts = [$title];
        if ($duree !== '') {
            $parts[] = 'Délai ' . $duree;
        }
        if ($avance !== '' && $avance !== null) {
            $parts[] = 'Avance $' . $avance;
        }
        return implode(' · ', $parts);
    }

    public static function detailText(array $row): string
    {
        $lines = [];
        $lines[] = '*' . self::carouselTitle($row) . '*';
        $vt = trim((string) ($row['visaType'] ?? ''));
        if ($vt !== '') {
            $lines[] = 'Type : ' . $vt;
        }
        $duree = trim((string) ($row['duree'] ?? ''));
        if ($duree !== '') {
            $lines[] = 'Délai de traitement : ' . $duree;
        }
        if (isset($row['avance']) && $row['avance'] !== '' && $row['avance'] !== null) {
            $lines[] = 'Avance : $' . $row['avance'];
        }
        if (isset($row['apresVisa']) && $row['apresVisa'] !== '' && $row['apresVisa'] !== null) {
            $lines[] = 'Après visa : $' . $row['apresVisa'];
        }
        if (isset($row['ouverture']) && $row['ouverture'] !== '' && $row['ouverture'] !== null) {
            $lines[] = 'Ouverture de dossier : $' . $row['ouverture'];
        }
        $docs = is_array($row['docs'] ?? null) ? $row['docs'] : [];
        if ($docs !== []) {
            $lines[] = '';
            $lines[] = 'Documents :';
            foreach ($docs as $d) {
                $d = trim((string) $d);
                if ($d !== '') {
                    $lines[] = '• ' . $d;
                }
            }
        }
        $note = trim((string) ($row['note'] ?? ''));
        if ($note !== '') {
            $lines[] = '';
            $lines[] = $note;
        }
        $lines[] = '';
        $lines[] = 'Page : https://paisiblefly.com/nos-destinations';
        $lines[] = 'Réservation : https://paisiblefly.com/reservez-voyage';
        return implode("\n", $lines);
    }

    public static function knowledgePlain(): string
    {
        $lines = ["DESTINATIONS OFFICIELLES (nos-destinations.php) :"];
        foreach (self::catalog() as $row) {
            $lines[] = self::compactLine($row);
        }
        return implode("\n", $lines);
    }

    public static function flagImageUrl(array $row): string
    {
        $flag = strtolower(trim((string) ($row['flag'] ?? '')));
        if ($flag !== '' && preg_match('/^[a-z]{2}$/', $flag)) {
            return 'https://flagcdn.com/w640/' . $flag . '.png';
        }
        return 'https://paisiblefly.com/favicon.png';
    }

    /**
     * Enregistre les destinations collées (page admin) ou le bloc DEST du site.
     * @return int nombre de fiches fusionnées
     */
    public static function ingestFromSource(string $raw): int
    {
        $list = self::parseDestBlock($raw);
        if ($list === []) {
            $list = self::namesFromPlain($raw);
        }
        if ($list === []) {
            return 0;
        }
        $path = self::extraPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $existing = self::loadExtra();
        $merged = self::mergeByName($existing, $list);
        $ok = @file_put_contents(
            $path,
            json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
        self::$cache = null;
        return $ok === false ? 0 : count($merged);
    }

    private static function extraPath(): string
    {
        return dirname(__DIR__) . '/generated/pf-destinations-extra.json';
    }

    /** @return list<array<string,mixed>> */
    private static function loadExtra(): array
    {
        $path = self::extraPath();
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? self::normalizeList($raw) : [];
    }

    /**
     * @param list<array<string,mixed>> $base
     * @param list<array<string,mixed>> $more
     * @return list<array<string,mixed>>
     */
    private static function mergeByName(array $base, array $more): array
    {
        $out = [];
        $seen = [];
        foreach (array_merge($base, $more) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $key = self::slug($name);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $row;
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private static function parseDestBlock(string $raw): array
    {
        if ($raw === '') {
            return [];
        }
        if (!preg_match('/(?:const|let|var)?\s*DEST\s*=\s*(\[[\s\S]*\])/u', $raw, $m)) {
            return [];
        }
        $block = trim((string) $m[1]);
        $end = strrpos($block, ']');
        if ($end !== false) {
            $block = substr($block, 0, $end + 1);
        }
        $block = preg_replace('/,\s*([\]\}])/', '$1', $block) ?? $block;
        $decoded = json_decode($block, true);
        if (!is_array($decoded)) {
            return [];
        }
        return self::normalizeList($decoded);
    }

    /** @return list<array<string,mixed>> */
    private static function namesFromPlain(string $raw): array
    {
        $out = [];
        if (preg_match_all('/"name"\s*:\s*"([^"]{2,80})"/u', $raw, $m)) {
            foreach ($m[1] as $name) {
                $name = trim((string) $name);
                if ($name !== '') {
                    $out[] = ['name' => $name];
                }
            }
        }
        return self::normalizeList($out);
    }

    /** @return list<array<string,mixed>> */
    private static function loadFromSiteFile(): array
    {
        $candidates = array(
            dirname(__DIR__) . '/nos-destinations.php',
            dirname(__DIR__) . '/public/nos-destinations.php',
            $_SERVER['DOCUMENT_ROOT'] . '/nos-destinations.php',
        );
        foreach ($candidates as $path) {
            $path = (string) $path;
            if ($path === '' || !is_file($path)) {
                continue;
            }
            $raw = (string) @file_get_contents($path);
            $list = self::parseDestBlock($raw);
            if ($list !== []) {
                return $list;
            }
        }
        return [];
    }

    /**
     * @param list<mixed> $raw
     * @return list<array<string,mixed>>
     */
    private static function normalizeList(array $raw): array
    {
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    private static function slug(string $s): string
    {
        $s = trim(mb_strtolower($s, 'UTF-8'));
        $s = strtr($s, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);
        $s = preg_replace('/[^a-z0-9]+/', '_', $s) ?? '';
        return trim($s, '_');
    }
}
