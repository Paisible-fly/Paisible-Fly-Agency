<?php
/**
 * Contact dossier (nom + téléphone) pour envoi SMS admin.
 * Formats : B / PS / PP / PB / N / V / RDV (-XXX-XXX).
 */
class PfDossierContact
{
    public static function normalizeCode(string $raw): string
    {
        $raw = strtoupper(trim($raw));
        $raw = preg_replace('/\s+/', '', $raw) ?? $raw;
        if (preg_match('/^(RDV|DV|PS|PP|PB|B|T|N|V)-?(\d{3})-?(\d{3})$/', $raw, $m)) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        return $raw;
    }

    public static function isValidCode(string $code): bool
    {
        $code = self::normalizeCode($code);
        return (bool) preg_match('/^(RDV|DV|PS|PP|PB|B|T|N|V)-\d{3}-\d{3}$/', $code);
    }

    /**
     * @return array{success:bool,found?:bool,code?:string,kind?:string,nom?:string,telephone?:string,message?:string}
     */
    public static function lookup(string $raw, $cfg = null): array
    {
        $code = self::normalizeCode($raw);
        if (!self::isValidCode($code)) {
            return [
                'success' => false,
                'found' => false,
                'message' => 'Format invalide. Ex. B-123-456, PS-123-456, N-123-456, V-123-456, RDV-123-456.',
            ];
        }
        $prefix = explode('-', $code)[0];
        $root = dirname(__DIR__);
        if (is_array($cfg) && !empty($cfg['paths']['root'])) {
            $root = (string) $cfg['paths']['root'];
        }

        $hit = null;
        if ($prefix === 'B' || $prefix === 'T') {
            $hit = self::fromBourse($code, $root, $cfg);
        } elseif ($prefix === 'N') {
            $hit = self::fromNif($code, $root);
        } elseif (in_array($prefix, ['PS', 'PP', 'PB'], true)) {
            $hit = self::fromPasseport($code, $prefix, $root);
        } elseif ($prefix === 'V') {
            $hit = self::fromVisa($code, $root);
        } elseif ($prefix === 'RDV') {
            $hit = self::fromRdv($code, $root);
        } elseif ($prefix === 'DV') {
            $hit = self::fromGenericMeta($code, $root, 'DV Lottery');
        }

        if (!$hit) {
            return [
                'success' => true,
                'found' => false,
                'code' => $code,
                'kind' => $prefix,
                'nom' => '',
                'telephone' => '',
                'message' => 'Dossier introuvable.',
            ];
        }

        return [
            'success' => true,
            'found' => true,
            'code' => $code,
            'kind' => (string) ($hit['kind'] ?? $prefix),
            'nom' => (string) ($hit['nom'] ?? ''),
            'telephone' => self::cleanPhone((string) ($hit['telephone'] ?? '')),
            'message' => 'OK',
        ];
    }

    /**
     * Recherche légère par préfixe / fragment (listes récentes).
     * @return array{success:bool,results:array<int,array{code:string,nom:string,telephone:string,kind:string}>}
     */
    public static function search(string $q, $cfg = null, int $limit = 12): array
    {
        $q = strtoupper(trim($q));
        $q = preg_replace('/\s+/', '', $q) ?? $q;
        $results = [];
        if ($q === '' || strlen($q) < 2) {
            return ['success' => true, 'results' => []];
        }
        if (self::isValidCode($q)) {
            $one = self::lookup($q, $cfg);
            if (!empty($one['found'])) {
                $results[] = [
                    'code' => (string) $one['code'],
                    'nom' => (string) ($one['nom'] ?? ''),
                    'telephone' => (string) ($one['telephone'] ?? ''),
                    'kind' => (string) ($one['kind'] ?? ''),
                ];
            }
            return ['success' => true, 'results' => $results];
        }

        $root = dirname(__DIR__);
        if (is_array($cfg) && !empty($cfg['paths']['root'])) {
            $root = (string) $cfg['paths']['root'];
        }

        $needle = $q;
        $collect = static function (array $row) use (&$results, $needle, $limit): void {
            if (count($results) >= $limit) {
                return;
            }
            $code = strtoupper((string) ($row['code'] ?? ''));
            $nom = (string) ($row['nom'] ?? '');
            if ($code === '') {
                return;
            }
            if (strpos($code, $needle) === false
                && stripos($nom, $needle) === false) {
                return;
            }
            $results[] = [
                'code' => $code,
                'nom' => $nom,
                'telephone' => self::cleanPhone((string) ($row['telephone'] ?? '')),
                'kind' => (string) ($row['kind'] ?? explode('-', $code)[0]),
            ];
        };

        /* NIF */
        $nifLib = $root . '/includes/PfNifStore.php';
        if (is_file($nifLib)) {
            require_once $nifLib;
            if (class_exists('PfNifStore', false) && method_exists('PfNifStore', 'listRecent')) {
                try {
                    foreach (PfNifStore::listRecent(120) as $r) {
                        if (!is_array($r)) {
                            continue;
                        }
                        $nom = trim(implode(' ', array_filter([
                            (string) ($r['prenom'] ?? ''),
                            (string) ($r['nom'] ?? ''),
                            (string) ($r['postnom'] ?? ''),
                        ])));
                        if ($nom === '') {
                            $nom = (string) ($r['nom_complet'] ?? '');
                        }
                        $collect([
                            'code' => (string) ($r['code'] ?? ''),
                            'nom' => $nom,
                            'telephone' => (string) ($r['telephone'] ?? ''),
                            'kind' => 'N',
                        ]);
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }

        /* Passeports */
        $ppLib = $root . '/includes/PfPasseportForms.php';
        if (is_file($ppLib)) {
            require_once $ppLib;
            if (class_exists('PfPasseportForms', false) && method_exists('PfPasseportForms', 'listRecent')) {
                try {
                    foreach (PfPasseportForms::listRecent(150) as $r) {
                        if (!is_array($r)) {
                            continue;
                        }
                        $collect([
                            'code' => (string) ($r['code'] ?? ''),
                            'nom' => (string) ($r['nom_complet'] ?? ''),
                            'telephone' => (string) ($r['telephone'] ?? ''),
                            'kind' => strtoupper((string) ($r['plan'] ?? explode('-', (string) ($r['code'] ?? 'PS'))[0])),
                        ]);
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }

        /* Visa */
        $vLib = $root . '/includes/PfVoyageStore.php';
        if (is_file($vLib)) {
            require_once $vLib;
            if (class_exists('PfVoyageStore', false) && method_exists('PfVoyageStore', 'listAll')) {
                try {
                    foreach (PfVoyageStore::listAll() as $r) {
                        if (!is_array($r)) {
                            continue;
                        }
                        $collect([
                            'code' => (string) ($r['code'] ?? ''),
                            'nom' => (string) ($r['nom'] ?? ''),
                            'telephone' => (string) ($r['telephone'] ?? ''),
                            'kind' => 'V',
                        ]);
                        if (count($results) >= $limit) {
                            break;
                        }
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }

        /* RDV index */
        $idx = $root . '/appointments/_codes_index.json';
        if (is_file($idx) && strpos($needle, 'RDV') === 0) {
            $map = json_decode((string) @file_get_contents($idx), true);
            if (is_array($map)) {
                foreach ($map as $code => $file) {
                    $code = strtoupper((string) $code);
                    if (strpos($code, $needle) === false) {
                        continue;
                    }
                    $path = $root . '/appointments/' . ltrim((string) $file, '/\\');
                    $row = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
                    if (!is_array($row)) {
                        continue;
                    }
                    $collect([
                        'code' => $code,
                        'nom' => (string) ($row['nom'] ?? $row['nom_complet'] ?? ''),
                        'telephone' => (string) ($row['telephone'] ?? ''),
                        'kind' => 'RDV',
                    ]);
                    if (count($results) >= $limit) {
                        break;
                    }
                }
            }
        }

        return ['success' => true, 'results' => array_slice($results, 0, $limit)];
    }

    /** @return array{nom:string,telephone:string,kind:string}|null */
    private static function fromBourse(string $code, string $root, $cfg): ?array
    {
        $lib = $root . '/includes/PfAccountDelete.php';
        if (!is_file($lib)) {
            return self::fromGenericMeta($code, $root, 'Bourse');
        }
        require_once $lib;
        if (!class_exists('PfAccountDelete', false) || !method_exists('PfAccountDelete', 'preview')) {
            return self::fromGenericMeta($code, $root, 'Bourse');
        }
        try {
            $prev = PfAccountDelete::preview($code, $cfg);
            if (!is_array($prev) || empty($prev['ok']) || !is_array($prev['profil'] ?? null)) {
                return self::fromGenericMeta($code, $root, 'Bourse');
            }
            $p = $prev['profil'];
            return [
                'nom' => trim((string) ($p['nom_complet'] ?? '')),
                'telephone' => (string) ($p['telephone'] ?? ''),
                'kind' => 'B',
            ];
        } catch (Throwable $e) {
            return self::fromGenericMeta($code, $root, 'Bourse');
        }
    }

    /** @return array{nom:string,telephone:string,kind:string}|null */
    private static function fromNif(string $code, string $root): ?array
    {
        $lib = $root . '/includes/PfNifStore.php';
        if (!is_file($lib)) {
            return null;
        }
        require_once $lib;
        if (!class_exists('PfNifStore', false)) {
            return null;
        }
        try {
            $detail = method_exists('PfNifStore', 'adminDetail')
                ? PfNifStore::adminDetail($code)
                : PfNifStore::findByCode($code);
            if (!is_array($detail) || !$detail) {
                return null;
            }
            $nom = trim((string) ($detail['nom_complet'] ?? ''));
            if ($nom === '' || $nom === '—') {
                $nom = trim(implode(' ', array_filter([
                    (string) ($detail['prenom'] ?? ''),
                    (string) ($detail['nom'] ?? ''),
                    (string) ($detail['postnom'] ?? ''),
                ])));
            }
            return [
                'nom' => $nom,
                'telephone' => (string) ($detail['telephone'] ?? ''),
                'kind' => 'N',
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    /** @return array{nom:string,telephone:string,kind:string}|null */
    private static function fromPasseport(string $code, string $prefix, string $root): ?array
    {
        $map = [
            'PB' => 'PfPasseportBasicStore',
            'PP' => 'PfPasseportPremiumStore',
            'PS' => 'PfPasseportStandardStore',
        ];
        $class = $map[$prefix] ?? '';
        if ($class === '') {
            return null;
        }
        $file = $root . '/includes/' . $class . '.php';
        if (!is_file($file)) {
            return null;
        }
        require_once $file;
        if (!class_exists($class, false) || !method_exists($class, 'findByCode')) {
            return null;
        }
        try {
            $row = $class::findByCode($code);
            if (!is_array($row) || !$row) {
                return null;
            }
            $payload = [];
            if (!empty($row['payload_json'])) {
                $decoded = json_decode((string) $row['payload_json'], true);
                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            }
            $nom = trim(implode(' ', array_filter([
                (string) ($payload['prenom'] ?? $row['prenom'] ?? ''),
                (string) ($payload['nom'] ?? $row['nom'] ?? ''),
                (string) ($payload['postnom'] ?? $row['postnom'] ?? ''),
            ])));
            $tel = (string) ($payload['telephone'] ?? $row['telephone'] ?? '');
            return ['nom' => $nom, 'telephone' => $tel, 'kind' => $prefix];
        } catch (Throwable $e) {
            return null;
        }
    }

    /** @return array{nom:string,telephone:string,kind:string}|null */
    private static function fromVisa(string $code, string $root): ?array
    {
        $lib = $root . '/includes/PfVoyageStore.php';
        if (!is_file($lib)) {
            return null;
        }
        require_once $lib;
        if (!class_exists('PfVoyageStore', false) || !method_exists('PfVoyageStore', 'get')) {
            return null;
        }
        try {
            $row = PfVoyageStore::get($code);
            if (!is_array($row) || !$row) {
                return null;
            }
            return [
                'nom' => (string) ($row['nom'] ?? ''),
                'telephone' => (string) ($row['telephone'] ?? ''),
                'kind' => 'V',
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    /** @return array{nom:string,telephone:string,kind:string}|null */
    private static function fromRdv(string $code, string $root): ?array
    {
        $lib = $root . '/includes/PfRdvPdf.php';
        if (!is_file($lib)) {
            return null;
        }
        require_once $lib;
        if (!class_exists('PfRdvPdf', false) || !method_exists('PfRdvPdf', 'loadAppointment')) {
            return null;
        }
        try {
            $row = PfRdvPdf::loadAppointment($code);
            if (!is_array($row) || !$row) {
                return null;
            }
            return [
                'nom' => trim((string) ($row['nom'] ?? $row['nom_complet'] ?? '')),
                'telephone' => (string) ($row['telephone'] ?? ''),
                'kind' => 'RDV',
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    /** @return array{nom:string,telephone:string,kind:string}|null */
    private static function fromGenericMeta(string $code, string $root, string $kind): ?array
    {
        $candidates = [
            $root . '/generated/meta_' . $code . '.json',
            $root . '/connexion/' . $code . '/data.json',
        ];
        foreach ($candidates as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (!is_array($raw)) {
                continue;
            }
            $nom = trim((string) ($raw['nom_complet'] ?? ''));
            if ($nom === '') {
                $nom = trim(implode(' ', array_filter([
                    (string) ($raw['prenom'] ?? ''),
                    (string) ($raw['nom'] ?? ''),
                    (string) ($raw['postnom'] ?? ''),
                ])));
            }
            $tel = (string) ($raw['telephone'] ?? $raw['tel'] ?? $raw['phone'] ?? '');
            if ($nom === '' && $tel === '') {
                continue;
            }
            return ['nom' => $nom, 'telephone' => $tel, 'kind' => $kind];
        }
        return null;
    }

    public static function cleanPhone(string $tel): string
    {
        $tel = trim($tel);
        if ($tel === '') {
            return '';
        }
        /* Garder + et chiffres */
        $keep = preg_replace('/[^\d+]/', '', $tel) ?? '';
        if (strpos($keep, '00') === 0) {
            $keep = '+' . substr($keep, 2);
        }
        return $keep;
    }
}
