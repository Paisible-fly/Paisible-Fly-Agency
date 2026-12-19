<?php
/**
 * Réservation voyage — JSON local, PDF, e-mails agence + client.
 */
class PfVoyageReservation
{
    /** @return list<array{name:string,iso:string}> */
    /** @return list<array{name:string,iso:string}> */
    private static function destinationSeed(): array
    {
        return [
            ['name' => 'Albanie', 'iso' => 'al'],
            ['name' => 'Algerie', 'iso' => 'dz'],
            ['name' => 'Belgique', 'iso' => 'be'],
            ['name' => 'Canada', 'iso' => 'ca'],
            ['name' => 'Chine', 'iso' => 'cn'],
            ['name' => 'Dubai', 'iso' => 'ae'],
            ['name' => 'Egypte', 'iso' => 'eg'],
            ['name' => 'Espagne', 'iso' => 'es'],
            ['name' => 'Etats-Unis', 'iso' => 'us'],
            ['name' => 'France', 'iso' => 'fr'],
            ['name' => 'Georgie', 'iso' => 'ge'],
            ['name' => 'Grece', 'iso' => 'gr'],
            ['name' => 'Indonesie', 'iso' => 'id'],
            ['name' => 'Italie', 'iso' => 'it'],
            ['name' => 'Japon', 'iso' => 'jp'],
            ['name' => 'Malaisie', 'iso' => 'my'],
            ['name' => 'Maroc', 'iso' => 'ma'],
            ['name' => 'Moldavie', 'iso' => 'md'],
            ['name' => 'Portugal', 'iso' => 'pt'],
            ['name' => 'Serbie', 'iso' => 'rs'],
            ['name' => 'Singapour', 'iso' => 'sg'],
            ['name' => 'Suisse', 'iso' => 'ch'],
            ['name' => 'Thailande', 'iso' => 'th'],
            ['name' => 'Tunisie', 'iso' => 'tn'],
            ['name' => 'Turquie', 'iso' => 'tr'],
        ];
    }

    public static function destinations(): array
    {
        $by = [];
        foreach (self::destinationSeed() as $d) {
            $by[self::normalizeCountryName($d['name'])] = $d;
        }
        $lib = __DIR__ . '/PfKeynaDestinations.php';
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('PfKeynaDestinations', false)) {
                $isoHint = [
                    'turquie' => 'tr', 'bresil' => 'br', 'grande bretagne uk' => 'gb',
                    'afrique du sud' => 'za', 'coree du sud' => 'kr', 'inde' => 'in',
                    'irlande' => 'ie',
                ];
                foreach (PfKeynaDestinations::catalog() as $row) {
                    $name = trim((string) ($row['name'] ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $k = self::normalizeCountryName($name);
                    if (isset($by[$k])) {
                        continue;
                    }
                    $iso = $isoHint[$k] ?? '';
                    if ($iso === '') {
                        foreach (self::destinationSeed() as $s) {
                            if (self::normalizeCountryName($s['name']) === $k) {
                                $iso = $s['iso'];
                                break;
                            }
                        }
                    }
                    $by[$k] = ['name' => $name, 'iso' => $iso !== '' ? $iso : 'un'];
                }
            }
        }
        $out = array_values($by);
        usort($out, static function ($a, $b) {
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });
        return $out;
    }

    public static function flagUrl(string $iso): string
    {
        $iso = strtolower(preg_replace('/[^a-z]/i', '', $iso) ?? 'un');
        if ($iso === '') {
            $iso = 'un';
        }
        return 'https://flagcdn.com/w40/' . $iso . '.png';
    }

    public static function isoForCountry(string $name): string
    {
        $low = static function (string $s): string {
            $s = trim($s);
            $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
            return strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ù' => 'u', 'ç' => 'c']);
        };
        $n = $low($name);
        $aliases = [
            'dubai' => 'ae', 'emirats' => 'ae', 'uae' => 'ae',
            'etats-unis' => 'us', 'usa' => 'us', 'algerie' => 'dz',
            'rd congo' => 'cd', 'rdc' => 'cd', 'congo' => 'cd',
            'turquie' => 'tr', 'turkey' => 'tr',
            'bresil' => 'br', 'grande bretagne uk' => 'gb',
            'royaume uni' => 'gb', 'uk' => 'gb', 'afrique du sud' => 'za',
            'coree du sud' => 'kr', 'inde' => 'in', 'irlande' => 'ie',
            'thailande' => 'th', 'grece' => 'gr', 'georgie' => 'ge',
            'suisse' => 'ch', 'switzerland' => 'ch', 'confederation helvetique' => 'ch',
        ];
        if (isset($aliases[$n])) {
            return $aliases[$n];
        }
        foreach ($aliases as $alias => $iso) {
            if ($alias !== '' && strlen($alias) >= 4 && strpos($n, $alias) !== false) {
                return $iso;
            }
        }
        foreach (self::destinations() as $d) {
            $dn = $low((string) $d['name']);
            if ($dn === $n) {
                return (string) $d['iso'];
            }
        }
        foreach (self::destinations() as $d) {
            $dn = $low((string) $d['name']);
            if ($dn !== '' && strlen($dn) >= 4 && strpos($n, $dn) !== false) {
                return (string) $d['iso'];
            }
        }
        return '';
    }

    /** Pays lisible depuis un titre d’offre (« Offre Spéciale : Visa à crédit pour la Turquie » → Turquie). */
    public static function countryFromOfferText(string $text): string
    {
        $s = trim($text);
        if ($s === '') {
            return '';
        }
        $s = preg_replace('/offre\s*sp[ée]ciale\s*[:\-–]?\s*/iu', '', $s) ?? $s;
        if (preg_match('/pour\s+(?:la\s+|le\s+|l[\'’])?([A-Za-zÀ-ÿ][A-Za-zÀ-ÿ\- ]{2,})$/u', $s, $m)) {
            return trim($m[1]);
        }
        $s = preg_replace('/visa\s+[àa]\s+cr[ée]dit\s*(pour\s*)?(la\s+|le\s+|l[\'’])?/iu', '', $s) ?? $s;
        $s = trim((string) preg_replace('/^[:\-–\s]+/u', '', $s));
        return $s;
    }

    public static function normalizeCountryName(string $name): string
    {
        $s = trim($name);
        if (function_exists('mb_strtolower')) {
            $s = mb_strtolower($s, 'UTF-8');
        } else {
            $s = strtolower($s);
        }
        $s = strtr($s, [
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ô' => 'o', 'ö' => 'o', 'î' => 'i', 'ï' => 'i',
            'ç' => 'c', 'œ' => 'oe',
        ]);
        $s = preg_replace('/[^a-z0-9]+/i', ' ', $s) ?? $s;
        return trim(preg_replace('/\s+/', ' ', $s) ?? $s);
    }

    public static function destinationRequiresFee(string $name): ?bool
    {
        $want = self::normalizeCountryName($name);
        if ($want === '' || $want === 'autre' || $want === 'offres') {
            return null;
        }
        $lib = __DIR__ . '/PfKeynaDestinations.php';
        if (!is_file($lib)) {
            return null;
        }
        require_once $lib;
        if (!class_exists('PfKeynaDestinations', false)) {
            return null;
        }
        foreach (PfKeynaDestinations::catalog() as $row) {
            $n = self::normalizeCountryName((string) ($row['name'] ?? ''));
            if ($n !== '' && $n === $want) {
                return ((int) ($row['ouverture'] ?? 0)) > 0;
            }
        }
        return null;
    }

    /**
     * Avance + après visa + frais de dossier depuis nos-destinations.
     * @return array{avance:int,apresVisa:int,ouverture:int}|null
     */
    public static function destinationPriceParts(string $name): ?array
    {
        $lib = __DIR__ . '/PfKeynaDestinations.php';
        if (!is_file($lib)) {
            return null;
        }
        require_once $lib;
        if (!class_exists('PfKeynaDestinations', false)) {
            return null;
        }
        $found = PfKeynaDestinations::find($name);
        if (!is_array($found)) {
            return null;
        }
        $apres = 0;
        if (array_key_exists('apresVisa', $found) && $found['apresVisa'] !== null && $found['apresVisa'] !== '') {
            $apres = (int) $found['apresVisa'];
        }
        return [
            'avance' => (int) ($found['avance'] ?? 0),
            'apresVisa' => $apres,
            'ouverture' => (int) ($found['ouverture'] ?? 0),
        ];
    }

    /**
     * @param array<string,mixed> $off
     * @return array{avance:?int,apresVisa:?int,ouverture:?int}
     */
    public static function parseOfferPriceParts(array $off): array
    {
        $parts = ['avance' => null, 'apresVisa' => null, 'ouverture' => null];
        foreach (['avance' => ['avance', 'acompte', 'deposit'], 'apresVisa' => ['apresVisa', 'apres_visa', 'after_visa'], 'ouverture' => ['ouverture', 'frais_dossier', 'dossier_fee']] as $dest => $keys) {
            foreach ($keys as $k) {
                if (!array_key_exists($k, $off) || $off[$k] === '' || $off[$k] === null) {
                    continue;
                }
                if (is_numeric($off[$k])) {
                    $parts[$dest] = (int) round((float) $off[$k]);
                    break;
                }
            }
        }
        $text = (string) ($off['text'] ?? '');
        $num = static function (string $raw): int {
            $s = str_replace(["\u{00a0}", ' '], '', $raw);
            $s = str_replace(',', '.', $s);
            return (int) round((float) $s);
        };
        if ($parts['avance'] === null
            && preg_match('/(?:avance|acompte)[^\d]{0,48}(\d[\d\s.,]*)/iu', $text, $m)) {
            $parts['avance'] = $num($m[1]);
        }
        if ($parts['avance'] === null
            && preg_match('/(\d[\d\s.,]*)\s*\$[^\n]{0,48}(?:avance|acompte)/iu', $text, $m)) {
            $parts['avance'] = $num($m[1]);
        }
        if ($parts['apresVisa'] === null
            && preg_match('/apr[eè]s\s+(?:le\s+)?visa[^\d]{0,48}(\d[\d\s.,]*)/iu', $text, $m)) {
            $parts['apresVisa'] = $num($m[1]);
        }
        if ($parts['apresVisa'] === null
            && preg_match('/(\d[\d\s.,]*)\s*\$[^\n]{0,48}apr[eè]s\s+(?:le\s+)?visa/iu', $text, $m)) {
            $parts['apresVisa'] = $num($m[1]);
        }
        if (preg_match('/pas\s+de\s+frais\s+(d[’\']ouverture\s+)?de\s+dossier|aucun\s+frais\s+(d[’\']ouverture\s+)?de\s+dossier|sans\s+frais\s+de\s+dossier/iu', $text)) {
            $parts['ouverture'] = 0;
        } elseif ($parts['ouverture'] === null
            && preg_match('/(?:frais|ouverture)\s+(?:d[’\']ouverture\s+)?de\s+dossier[^\d]{0,24}(\d[\d\s.,]*)/iu', $text, $m)) {
            $parts['ouverture'] = $num($m[1]);
        }
        return $parts;
    }

    /**
     * Total à payer = avance/acompte + après visa + frais de dossier (destinations et offres).
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function payableForDossier(array $row): array
    {
        $dest = trim((string) ($row['destination'] ?? $row['pays'] ?? ''));
        $offreCountry = trim((string) ($row['offre_country'] ?? ''));
        $offreId = trim((string) ($row['offre_id'] ?? ''));
        $offreCode = trim((string) ($row['offre_code'] ?? ''));
        $parts = ['avance' => 0, 'apresVisa' => 0, 'ouverture' => 0];
        $known = false;

        $fromDest = self::destinationPriceParts($dest);
        if ($fromDest === null && $offreCountry !== '') {
            $fromDest = self::destinationPriceParts($offreCountry);
        }
        if (is_array($fromDest)) {
            $parts = $fromDest;
            $known = true;
        }

        if ($offreId !== '' || $offreCode !== '') {
            foreach (self::keynaOffers() as $o) {
                $idOk = $offreId !== '' && ((string) ($o['id'] ?? '') === $offreId);
                $codeOk = $offreCode !== '' && strcasecmp((string) ($o['code'] ?? ''), $offreCode) === 0;
                if (!$idOk && !$codeOk) {
                    continue;
                }
                $p = self::parseOfferPriceParts($o);
                foreach (['avance', 'apresVisa', 'ouverture'] as $k) {
                    if ($p[$k] !== null) {
                        $parts[$k] = (int) $p[$k];
                        $known = true;
                    }
                }
                break;
            }
        }

        $avance = (int) $parts['avance'];
        $apres = (int) $parts['apresVisa'];
        $ouv = (int) $parts['ouverture'];
        $total = $avance + $apres + $ouv;
        $pct = (int) ($row['reduction_pct'] ?? 0);
        if ($pct < 0) {
            $pct = 0;
        }
        if ($pct > 100) {
            $pct = 100;
        }
        $keep = (100 - $pct) / 100;
        $avNet = (int) round($avance * $keep);
        $apNet = (int) round($apres * $keep);
        $tripNet = $avNet + $apNet;
        $fmt = static function (int $n): string {
            return number_format($n, 2, ',', '') . ' $';
        };
        $rest = $tripNet + $ouv;
        if (!empty($row['pay_frais_dossier'])) {
            $rest -= $ouv;
        }
        if (!empty($row['pay_acompte'])) {
            $rest -= $avNet;
        }
        if (!empty($row['pay_totalite'])) {
            $rest -= $apNet;
        }
        if ($rest < 0) {
            $rest = 0;
        }
        return [
            'avance' => $avance,
            'apresVisa' => $apres,
            'ouverture' => $ouv,
            'reduction_pct' => $pct,
            'total' => $total,
            'reste' => $rest,
            'prix_total_a_payer' => $known ? $fmt($total) : '—',
            'prix_a_payer' => $known ? $fmt($rest) : '—',
            'known' => $known,
        ];
    }

    /**
     * @param array<string,mixed> $off
     */
    public static function offerRequiresFee(array $off, string $country = ''): bool
    {
        foreach (['frais_dossier', 'has_frais_dossier', 'ouverture_dossier', 'ouverture', 'file_fee', 'dossier_fee'] as $k) {
            if (!array_key_exists($k, $off)) {
                continue;
            }
            $v = $off[$k];
            if (is_bool($v)) {
                return $v;
            }
            if (is_numeric($v)) {
                return (float) $v > 0;
            }
            $s = strtolower(trim((string) $v));
            if (in_array($s, ['1', 'oui', 'yes', 'true', 'on'], true)) {
                return true;
            }
            if (in_array($s, ['0', 'non', 'no', 'false', 'off', 'aucun', ''], true)) {
                return false;
            }
        }
        $text = (string) ($off['text'] ?? '');
        if (preg_match('/pas\s+de\s+frais\s+(d[’\']ouverture\s+)?de\s+dossier|aucun\s+frais\s+(d[’\']ouverture\s+)?de\s+dossier|sans\s+frais\s+de\s+dossier/iu', $text)) {
            return false;
        }
        if (preg_match('/(?:frais|ouverture)\s+(?:d[’\']ouverture\s+)?de\s+dossier[^\d]{0,24}(\d+)/iu', $text, $m)) {
            return (int) $m[1] > 0;
        }
        if (preg_match('/frais\s+d[’\']ouverture\s+de\s+dossier|frais\s+de\s+dossier|ouverture\s+de\s+dossier/iu', $text)) {
            return true;
        }
        $fromDest = self::destinationRequiresFee($country !== '' ? $country : (string) ($off['country'] ?? ''));
        return $fromDest === true;
    }

    /** @return list<string> */
    public static function officialCountryNames(): array
    {
        $names = [];
        foreach (self::destinations() as $d) {
            $n = trim((string) ($d['name'] ?? ''));
            if ($n !== '') {
                $names[] = $n;
            }
        }
        $lib = __DIR__ . '/PfKeynaDestinations.php';
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('PfKeynaDestinations', false)) {
                foreach (PfKeynaDestinations::catalog() as $row) {
                    $n = trim((string) ($row['name'] ?? ''));
                    if ($n !== '') {
                        $names[] = $n;
                    }
                }
            }
        }
        foreach (self::keynaOffers() as $o) {
            $n = trim((string) ($o['country'] ?? ''));
            if ($n !== '' && !preg_match('/^CP-\d{3}-\d{3}$/i', $n)) {
                $names[] = $n;
            }
        }
        $out = [];
        $seen = [];
        foreach ($names as $n) {
            $k = self::normalizeCountryName($n);
            if ($k === '' || isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = $n;
        }
        return $out;
    }

    public static function matchOfficialCountry(string $typed): ?string
    {
        $want = self::normalizeCountryName($typed);
        if ($want === '') {
            return null;
        }
        foreach (self::officialCountryNames() as $n) {
            if (self::normalizeCountryName($n) === $want) {
                return $n;
            }
        }
        return null;
    }

    /** @return array{destFees:array<string,bool>,offers:list<array<string,mixed>>,official:list<string>} */
    public static function dossierFeesPayload(): array
    {
        $destFees = [];
        foreach (self::destinations() as $d) {
            $name = (string) ($d['name'] ?? '');
            $need = self::destinationRequiresFee($name);
            if ($need !== null) {
                $destFees[$name] = $need;
            }
        }
        $offers = [];
        foreach (self::keynaOffers() as $o) {
            $offers[] = [
                'id' => (string) ($o['id'] ?? ''),
                'code' => (string) ($o['code'] ?? ''),
                'country' => (string) ($o['country'] ?? ''),
                'requires_fee' => !empty($o['requires_fee']),
            ];
        }
        return [
            'destFees' => $destFees,
            'offers' => $offers,
            'official' => self::officialCountryNames(),
        ];
    }

    public static function generateCode(): string
    {
        $used = self::usedCodes();
        for ($i = 0; $i < 40; $i++) {
            $code = sprintf('V-%03d-%03d', random_int(0, 999), random_int(0, 999));
            if (!isset($used[$code])) {
                return $code;
            }
        }
        return sprintf('V-%03d-%03d', random_int(0, 999), random_int(0, 999));
    }

    /**
     * Offres Keyna admin (CP-XXX-XXX) + pays détecté + date de validité.
     * @return list<array{id:string,code:string,country:string,label:string,expired:bool,valid_until:string}>
     */
    public static function keynaOffers(): array
    {
        $path = __DIR__ . '/PfAgentAi.php';
        if (!is_file($path)) {
            return [];
        }
        require_once $path;
        $known = [];
        foreach (self::destinations() as $d) {
            $known[] = $d['name'];
        }
        if (class_exists('PfAgentAi', false)) {
            foreach (PfAgentAi::siteDestinationCountries() as $c) {
                if (!in_array($c, $known, true)) {
                    $known[] = $c;
                }
            }
        }
        $byId = [];
        foreach (['pub', 'site'] as $aid) {
            $data = PfAgentAi::load(null, $aid);
            foreach (PfAgentAi::normalizeOffers($data['offers'] ?? []) as $o) {
                $id = (string) ($o['id'] ?? '');
                if ($id === '' || isset($byId[$id])) {
                    continue;
                }
                $code = trim((string) ($o['promo_code'] ?? $o['newsletter_code'] ?? ''));
                if ($code === '') {
                    continue;
                }
                $country = class_exists('PfAgentAi', false)
                    ? PfAgentAi::offerCountryLabel($o, $known)
                    : '';
                $until = self::parseOfferValidUntil($o);
                $expired = ($until !== null && $until < strtotime('today'));
                $label = $code . ' — ' . ($country !== '' ? $country : 'Offre');
                $byId[$id] = [
                    'id' => $id,
                    'code' => $code,
                    'country' => $country,
                    'label' => $label,
                    'expired' => $expired,
                    'valid_until' => $until !== null ? date('Y-m-d', $until) : '',
                    'requires_fee' => self::offerRequiresFee($o, $country),
                    'text' => (string) ($o['text'] ?? ''),
                    'avance' => $o['avance'] ?? $o['acompte'] ?? null,
                    'apresVisa' => $o['apresVisa'] ?? $o['apres_visa'] ?? null,
                    'ouverture' => $o['ouverture'] ?? $o['frais_dossier'] ?? null,
                ];
            }
        }
        return array_values($byId);
    }

    /**
     * @param array<string,mixed> $off
     */
    public static function parseOfferValidUntil(array $off): ?int
    {
        $explicit = trim((string) ($off['valid_until'] ?? $off['expires_at'] ?? $off['date_validite'] ?? ''));
        if ($explicit !== '') {
            $t = strtotime($explicit);
            if ($t !== false) {
                return strtotime(date('Y-m-d', $t));
            }
        }
        $text = (string) ($off['text'] ?? '');
        if (preg_match('/(\d{4}-\d{2}-\d{2})/', $text, $m)) {
            $t = strtotime($m[1]);
            return $t !== false ? strtotime(date('Y-m-d', $t)) : null;
        }
        if (preg_match('/(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})/', $text, $m)) {
            $t = strtotime(sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]));
            return $t !== false ? $t : null;
        }
        $months = [
            'janvier' => 1, 'février' => 2, 'fevrier' => 2, 'mars' => 3, 'avril' => 4,
            'mai' => 5, 'juin' => 6, 'juillet' => 7, 'août' => 8, 'aout' => 8,
            'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'décembre' => 12, 'decembre' => 12,
        ];
        if (preg_match('/jusqu[\'’]?au\s+(\d{1,2})\s+([a-zéèêûàô]+)\s+(\d{4})/ui', $text, $m)) {
            $mo = $months[mb_strtolower($m[2], 'UTF-8')] ?? 0;
            if ($mo > 0) {
                $t = strtotime(sprintf('%04d-%02d-%02d', (int) $m[3], $mo, (int) $m[1]));
                return $t !== false ? $t : null;
            }
        }
        return null;
    }

    /**
     * Enregistre le dossier (sans envoi d’e-mail).
     * @param array<string,mixed> $post
     * @param array<string,mixed> $files
     * @return array{code:string,token:string}
     */
    public static function handle(array $post, array $files): array
    {
        $nom = trim((string) ($post['nom'] ?? ''));
        $telephone = trim((string) ($post['telephone'] ?? ''));
        $dial = trim((string) ($post['dial'] ?? '+243'));
        $local = trim((string) ($post['telephone_local'] ?? ''));
        if ($local !== '' || $telephone === '') {
            if (is_file(__DIR__ . '/PfEspaceUsers.php')) {
                require_once __DIR__ . '/PfEspaceUsers.php';
            }
            if (class_exists('PfEspaceUsers', false)) {
                $telephone = PfEspaceUsers::composePhone($local !== '' ? $local : $telephone, $dial !== '' ? $dial : '+243');
            } else {
                $d = preg_replace('/[^\d+]/', '', $dial);
                if ($d === '' || strpos($d, '+') !== 0) {
                    $d = '+243';
                }
                $num = preg_replace('/\D/', '', $local !== '' ? $local : $telephone);
                $num = ltrim((string) $num, '0');
                $telephone = $num === '' ? '' : ($d . $num);
            }
        }
        $email = strtolower(trim((string) ($post['email'] ?? '')));
        $adresse = trim((string) ($post['adresse'] ?? ''));
        $dateNaiss = trim((string) ($post['dateNaissance'] ?? ''));
        $genre = trim((string) ($post['genre'] ?? ''));
        $etatCivil = trim((string) ($post['etatCivil'] ?? ''));
        $pays = trim((string) ($post['pays'] ?? ''));
        $autrePays = trim((string) ($post['autrePays'] ?? ''));
        $typeVisa = trim((string) ($post['typeVisa'] ?? ''));
        $typeVoyage = trim((string) ($post['typeVoyage'] ?? ''));
        $passeport = trim((string) ($post['passeport'] ?? ''));
        $payFrais = trim((string) ($post['pay_frais'] ?? ''));
        $payAcompte = trim((string) ($post['pay_acompte'] ?? ''));
        $payTotalite = trim((string) ($post['pay_totalite'] ?? ''));
        $code = strtoupper(trim((string) ($post['reservation_code'] ?? '')));

        $visas = ['Visiteur', 'Maladie', 'Etudes', 'Tourisme', 'Immigration', 'Regroupement familliale'];
        $okFrais = ['non_paye', 'deja_paye', 'non_signale'];
        $okAcompte = ['non_paye', 'deja_paye'];
        $okTotal = ['non_soldee', 'deja_solde'];
        if ($nom === '' || $telephone === '' || $adresse === '' || $dateNaiss === ''
            || $genre === '' || $etatCivil === '' || $pays === '' || $passeport === ''
            || $typeVisa === '' || $typeVoyage === ''
            || !in_array($payFrais, $okFrais, true)
            || !in_array($payAcompte, $okAcompte, true)
            || !in_array($payTotalite, $okTotal, true)) {
            throw new InvalidArgumentException('Veuillez remplir tous les champs obligatoires.');
        }
        if (!in_array($typeVisa, $visas, true)) {
            throw new InvalidArgumentException('Type de visa invalide.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Adresse e-mail invalide.');
        }
        if ($pays === 'Autre' && $autrePays === '') {
            throw new InvalidArgumentException('Précisez la destination.');
        }
        if ($pays === 'Autre') {
            $dup = self::matchOfficialCountry($autrePays);
            if ($dup !== null) {
                throw new InvalidArgumentException(
                    '« ' . $dup . ' » figure déjà dans nos destinations ou offres. Choisissez-le dans la liste officielle, sans le saisir manuellement.'
                );
            }
        }

        $needFee = null;
        if ($pays !== '' && $pays !== 'Autre' && $pays !== 'OFFRES') {
            $needFee = self::destinationRequiresFee($pays);
        }

        $offreId = trim((string) ($post['offre_id'] ?? ''));
        $offreCode = '';
        $offreCountry = '';
        $offreExpired = false;
        if ($pays === 'OFFRES') {
            $hit = null;
            foreach (self::keynaOffers() as $o) {
                if ((string) $o['id'] === $offreId || (string) $o['code'] === $offreId) {
                    $hit = $o;
                    break;
                }
            }
            if ($hit === null) {
                throw new InvalidArgumentException('Veuillez choisir une offre spéciale.');
            }
            $offreCode = (string) $hit['code'];
            $offreCountry = (string) $hit['country'];
            $offreExpired = !empty($hit['expired']);
            $needFee = !empty($hit['requires_fee']);
        }

        if ($needFee === true && $payFrais === 'non_signale') {
            throw new InvalidArgumentException(
                'Cette destination ou offre exige des frais d’ouverture de dossier. Vous ne pouvez pas choisir « Aucun frais de dossier n’a été signalé ».'
            );
        }
        if ($needFee === false && $payFrais !== 'non_signale') {
            throw new InvalidArgumentException(
                'Aucun frais d’ouverture de dossier n’est demandé pour ce choix. L’option « Aucun frais de dossier n’a été signalé » est obligatoire.'
            );
        }

        if (!preg_match('/^V-\d{3}-\d{3}$/', $code)) {
            $code = self::generateCode();
        }
        $used = self::usedCodes();
        if (isset($used[$code])) {
            $code = self::generateCode();
        }

        $destination = $pays;
        if ($pays === 'Autre') {
            $destination = $autrePays;
        } elseif ($pays === 'OFFRES') {
            $destination = $offreCountry !== '' ? $offreCountry : $offreCode;
        }

        $enfants = [];
        for ($i = 1; $i <= 15; $i++) {
            $n = trim((string) ($post['enfantNom' . $i] ?? ''));
            if ($n === '') {
                continue;
            }
            $enfants[] = [
                'nom' => $n,
                'dob' => trim((string) ($post['enfantDob' . $i] ?? '')),
                'genre' => trim((string) ($post['enfantGenre' . $i] ?? '')),
                'passeport' => trim((string) ($post['enfantPasseport' . $i] ?? '')),
                'num' => trim((string) ($post['enfantNumPasseport' . $i] ?? '')),
                'documents' => trim((string) ($post['enfantADesDocuments' . $i] ?? '')),
            ];
        }

        $row = [
            'code' => $code,
            'agent_code' => preg_match('/^(AT|AB)-\d{3}-\d{3}$/', strtoupper(trim((string) ($post['agent_code'] ?? ''))))
                ? strtoupper(trim((string) ($post['agent_code'] ?? '')))
                : '',
            'dl_token' => bin2hex(random_bytes(8)),
            'created_at' => date('c'),
            'nom' => $nom,
            'telephone' => $telephone,
            'dial' => $dial,
            'email' => $email,
            'adresse' => $adresse,
            'date_naissance' => $dateNaiss,
            'age' => trim((string) ($post['age'] ?? '')),
            'genre' => $genre,
            'etat_civil' => $etatCivil,
            'pays' => $pays,
            'destination' => $destination,
            'type_visa' => $typeVisa,
            'type_voyage' => $typeVoyage,
            'passeport' => $passeport,
            'num_passeport' => trim((string) ($post['numPasseport'] ?? '')),
            'offre_id' => $offreId,
            'offre_code' => $offreCode,
            'offre_country' => $offreCountry,
            'offre_expired' => $offreExpired,
            'conjoint' => [
                'nom' => trim((string) ($post['conjointNom'] ?? '')),
                'dob' => trim((string) ($post['conjointDob'] ?? '')),
                'genre' => trim((string) ($post['conjointGenre'] ?? '')),
                'passeport' => trim((string) ($post['conjointPasseport'] ?? '')),
                'num' => trim((string) ($post['conjointNumPasseport'] ?? '')),
                'documents' => trim((string) ($post['conjointADesDocuments'] ?? '')),
            ],
            'enfants' => $enfants,
            'paiement' => [
                'frais' => $payFrais,
                'acompte' => $payAcompte,
                'totalite' => $payTotalite,
            ],
            'pay_frais_dossier' => $payFrais === 'deja_paye',
            'pay_acompte' => $payAcompte === 'deja_paye',
            'pay_totalite' => $payTotalite === 'deja_solde',
            'frais_ouverture' => ($payFrais === 'deja_paye' ? 'payé' : ($payFrais === 'non_signale' ? 'OFF' : 'aucun paiement')),
            'status' => 'recu',
            'admin_changed' => false,
            'allow_reply' => false,
            'rappels_bureau' => ($payFrais !== 'deja_paye' && $payAcompte !== 'deja_paye' && $payTotalite !== 'deja_solde'),
            'rappels' => [
                'active' => ($payFrais !== 'deja_paye' && $payAcompte !== 'deja_paye' && $payTotalite !== 'deja_solde'),
                'stopped' => false,
                'sent' => [],
            ],
        ];

        $dir = dirname(__DIR__) . '/generated/voyage-reservations';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?? $code;
        file_put_contents($dir . '/' . $safe . '.json', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        self::storeUploads($safe, $files);

        $pdfPath = '';
        try {
            require_once __DIR__ . '/PfVoyageReservationPdf.php';
            $pdfPath = PfVoyageReservationPdf::generate($row);
        } catch (Throwable $e) {
            if (is_file(__DIR__ . '/PfMail.php')) {
                require_once __DIR__ . '/PfMail.php';
                PfMail::logMailError((string) ($row['email'] ?? ''), 'PDF réservation voyage', $e->getMessage());
            }
        }

        try {
            if (is_file(__DIR__ . '/PfAdminNotif.php')) {
                require_once __DIR__ . '/PfAdminNotif.php';
                PfAdminNotif::push([
                    'id' => 'voyage:new:' . $code,
                    'type' => 'voyage_new',
                    'title' => 'Nouvelle réservation voyage',
                    'body' => $nom . ' — ' . $code
                        . ($destination !== '' ? ' · ' . $destination : '')
                        . ($email !== '' ? ' · ' . $email : ''),
                    'dossier' => $code,
                    'ref' => $code,
                    'action' => 'ouvrir_voyage',
                    'unread' => true,
                    'scope' => 'all',
                ]);
            }
        } catch (Throwable $e) {
            // cloche admin optionnelle
        }

        $row['dl_token'] = (string) ($row['dl_token'] ?? $row['dl_token'] ?? '');
        if ($row['dl_token'] === '') {
            $row['dl_token'] = bin2hex(random_bytes(8));
        }
        $row['dl_token'] = $row['dl_token'];
        file_put_contents($dir . '/' . $safe . '.json', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return ['code' => $code, 'token' => (string) $row['dl_token'], 'pdf' => $pdfPath];
    }

    public static function notifyReservation(string $code): void
    {
        $row = self::loadRow($code);
        if ($row === null) {
            return;
        }
        $pdfPath = '';
        try {
            require_once __DIR__ . '/PfVoyageReservationPdf.php';
            $pdfPath = PfVoyageReservationPdf::pathForCode($code);
            if (!is_file($pdfPath)) {
                $pdfPath = PfVoyageReservationPdf::generate($row);
            }
        } catch (Throwable $e) {
            $pdfPath = '';
        }
        try {
            self::dispatchMails($row, is_file($pdfPath) ? $pdfPath : '');
        } catch (Throwable $e) {
            if (is_file(__DIR__ . '/PfMail.php')) {
                require_once __DIR__ . '/PfMail.php';
                PfMail::logMailError((string) ($row['email'] ?? ''), 'Mails réservation voyage', $e->getMessage());
            }
        }
    }

    public static function jsonPath(string $code): string
    {
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code)) ?? '';
        return dirname(__DIR__) . '/generated/voyage-reservations/' . $safe . '.json';
    }

    /** @return array<string,mixed>|null */
    public static function loadRow(string $code): ?array
    {
        $path = self::jsonPath($code);
        if (!is_file($path)) {
            return null;
        }
        $raw = json_decode((string) file_get_contents($path), true);
        return is_array($raw) ? $raw : null;
    }

    /**
     * Agence : HTML complet, sans PDF. Client : HTML + PDF joint.
     * @param array<string,mixed> $row
     */
    private static function dispatchMails(array $row, string $pdfPath): void
    {
        require_once __DIR__ . '/PfMail.php';
        require_once __DIR__ . '/PfMailTemplates.php';

        $code = (string) ($row['code'] ?? '');
        $nom = (string) ($row['nom'] ?? '');
        $email = (string) ($row['email'] ?? '');
        $subject = 'Réservation voyage – ' . $code;

        try {
            PfMail::sendHtml(
                PfMail::agencyInbox(),
                'Paisible Fly – Agency',
                $subject,
                self::htmlAgence($row)
            );
        } catch (Throwable $e) {
            PfMail::logMailError(PfMail::agencyInbox(), $subject, $e->getMessage());
        }

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $bin = ($pdfPath !== '' && is_file($pdfPath)) ? (string) file_get_contents($pdfPath) : null;
            $pdfName = ($bin !== null && $bin !== '') ? ($code . '-reservation.pdf') : null;
            try {
                PfMail::sendHtml(
                    $email,
                    $nom !== '' ? $nom : 'Client',
                    $subject,
                    self::htmlClient($row),
                    [],
                    $bin,
                    $pdfName,
                    $pdfName ? 'application/pdf' : null
                );
            } catch (Throwable $e) {
                PfMail::logMailError($email, $subject, $e->getMessage());
            }
        }
    }

    /** @param array<string,mixed> $row */
    private static function htmlAgence(array $row): string
    {
        $h = static function ($v): string {
            $t = trim((string) $v);
            return $t === '' ? '—' : htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        };
        $ageBit = trim((string) ($row['age'] ?? ''));
        $rows = PfMailTemplates::infoRow('Code', $h($row['code'] ?? ''))
            . PfMailTemplates::infoRow('Nom', $h($row['nom'] ?? ''))
            . PfMailTemplates::infoRow('Téléphone', $h($row['telephone'] ?? ''))
            . PfMailTemplates::infoRow('E-mail', $h($row['email'] ?? ''))
            . PfMailTemplates::infoRow('Adresse', $h($row['adresse'] ?? ''))
            . PfMailTemplates::infoRow('Naissance', $h($row['date_naissance'] ?? '') . ($ageBit !== '' ? ' (' . $h($ageBit) . ')' : ''))
            . PfMailTemplates::infoRow('Genre', $h($row['genre'] ?? ''))
            . PfMailTemplates::infoRow('État civil', $h($row['etat_civil'] ?? ''))
            . PfMailTemplates::infoRow('Destination', $h($row['destination'] ?? ''))
            . PfMailTemplates::infoRow('Type de visa', $h($row['type_visa'] ?? ''))
            . PfMailTemplates::infoRow('Voyage avec', $h($row['type_voyage'] ?? ''))
            . PfMailTemplates::infoRow('Passeport', $h(trim((string) ($row['passeport'] ?? '') . ' ' . (string) ($row['num_passeport'] ?? ''))));
        if (!empty($row['offre_code'])) {
            $exp = !empty($row['offre_expired']) ? ' (date de validité écoulée)' : '';
            $rows .= PfMailTemplates::infoRow(
                'Offre spéciale',
                $h((string) $row['offre_code'] . ' — ' . (string) ($row['offre_country'] ?? '')) . $exp
            );
        }
        $cj = is_array($row['conjoint'] ?? null) ? $row['conjoint'] : [];
        if (trim((string) ($cj['nom'] ?? '')) !== '') {
            $rows .= PfMailTemplates::infoRow('Conjoint(e)', $h($cj['nom'] ?? ''))
                . PfMailTemplates::infoRow('Genre conjoint', $h($cj['genre'] ?? ''))
                . PfMailTemplates::infoRow('Naissance conjoint', $h($cj['dob'] ?? ''))
                . PfMailTemplates::infoRow('Passeport conjoint', $h(trim((string) ($cj['passeport'] ?? '') . ' ' . (string) ($cj['num'] ?? ''))));
        }
        $enfants = is_array($row['enfants'] ?? null) ? $row['enfants'] : [];
        foreach ($enfants as $i => $ch) {
            if (!is_array($ch)) {
                continue;
            }
            $n = $i + 1;
            $rows .= PfMailTemplates::infoRow('Enfant ' . $n, $h($ch['nom'] ?? ''))
                . PfMailTemplates::infoRow('Genre enfant ' . $n, $h($ch['genre'] ?? ''))
                . PfMailTemplates::infoRow('Naissance enfant ' . $n, $h($ch['dob'] ?? ''));
        }

        $inner = PfMailTemplates::badge('Nouveau dossier ' . $h($row['code'] ?? ''), 'navy')
            . PfMailTemplates::p('Une réservation voyage vient d’être enregistrée. Ci-dessous, l’ensemble des informations saisies.')
            . PfMailTemplates::infoCard($rows);

        return PfMailTemplates::wrap('Réservation voyage – ' . (string) ($row['code'] ?? ''), $inner, 'navy');
    }

    /** @param array<string,mixed> $row */
    private static function htmlClient(array $row): string
    {
        $code = htmlspecialchars((string) ($row['code'] ?? ''), ENT_QUOTES, 'UTF-8');
        $nom = htmlspecialchars((string) ($row['nom'] ?? 'client'), ENT_QUOTES, 'UTF-8');
        $rdv = 'https://paisiblefly.com/rendez-vous';

        $intros = [
            'Cher client, nous vous informons que votre réservation numéro <strong>' . $code . '</strong> a été enregistrée avec succès à l’agence Paisible Fly.',
            'Cher client, nous confirmons que votre dossier de réservation <strong>' . $code . '</strong> a bien été enregistré auprès de l’agence Paisible Fly.',
            'Cher client, votre réservation portant le numéro <strong>' . $code . '</strong> a été prise en compte avec succès par Paisible Fly – Agency.',
            'Cher client, l’agence Paisible Fly a bien enregistré votre réservation <strong>' . $code . '</strong>.',
        ];
        $deadlines = [
            'Si vous n’avez pas encore commencé vos démarches, cette réservation pourra être annulée dans les prochains jours. Nous vous invitons à prendre rendez-vous au bureau afin de les engager.',
            'Sans début de démarches de votre part, le dossier pourra être annulé dans les jours à venir. Prenez rendez-vous au bureau pour sécuriser votre réservation.',
            'Si les démarches n’ont pas encore été entamées, la réservation risque d’être annulée sous peu. Un rendez-vous au bureau permet de les lancer.',
            'Faute de démarches commencées, votre réservation pourra être clôturée dans les prochains jours. Convenez d’un rendez-vous au bureau pour y remédier.',
        ];
        $ignores = [
            'Si vous êtes déjà passé au bureau ou si vous avez réglé les frais de démarche, vous pouvez ignorer la prise de rendez-vous.',
            'Vous êtes déjà venu au bureau, ou les frais de démarche sont déjà payés ? Dans ce cas, ne tenez pas compte de l’invitation à prendre rendez-vous.',
            'Cette invitation au rendez-vous ne vous concerne pas si vous avez déjà effectué un passage au bureau ou réglé les frais de démarche.',
            'Ignorez la demande de rendez-vous si un passage au bureau a déjà eu lieu ou si les frais de démarche ont déjà été acquittés.',
        ];
        $i = random_int(0, 3);

        $inner = PfMailTemplates::p('Bonjour <strong>' . $nom . '</strong>,')
            . PfMailTemplates::p($intros[$i])
            . PfMailTemplates::badge($code, 'gold')
            . PfMailTemplates::highlightBox('Conserver votre code', 'Gardez précieusement le code <strong>' . $code . '</strong> : il identifie votre dossier.', 'gold')
            . PfMailTemplates::noteBox($deadlines[$i], 'warn')
            . PfMailTemplates::ctaBtn('Prendre rendez-vous au bureau', $rdv, 'navy')
            . PfMailTemplates::ctaBtn('Se connecter ou s’inscrire', 'https://paisiblefly.com/utilisateurs', 'gold')
            . PfMailTemplates::noteBox($ignores[$i], 'info')
            . PfMailTemplates::p('Le récapitulatif de votre réservation est joint à ce message au format PDF.')
            . PfMailTemplates::thanksBox('Paisible Fly – Agency', 'Kinshasa · infos@paisiblefly.com', 'navy');

        return PfMailTemplates::wrap('Réservation voyage – ' . (string) ($row['code'] ?? ''), $inner, 'success');
    }

    /** @return array<string,true> */
    private static function usedCodes(): array
    {
        $dir = dirname(__DIR__) . '/generated/voyage-reservations';
        $used = [];
        if (!is_dir($dir)) {
            return $used;
        }
        foreach (glob($dir . '/V-*.json') ?: [] as $f) {
            $n = strtoupper(basename($f, '.json'));
            if (substr($n, -9) === '-MESSAGES') {
                continue;
            }
            $used[$n] = true;
        }
        return $used;
    }

    /** @param array<string,mixed> $files */
    private static function storeUploads(string $code, array $files): void
    {
        $dir = dirname(__DIR__) . '/generated/voyage-uploads/' . $code;
        $saved = false;
        $max = 8 * 1024 * 1024;
        $map = [];
        $map['photo'] = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif'];
        for ($i = 1; $i <= 15; $i++) {
            $map['fichier_image_' . $i] = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $map['conjoint_image_' . $i] = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        }
        for ($i = 1; $i <= 10; $i++) {
            $map['fichier_pdf_' . $i] = ['pdf'];
            $map['conjoint_pdf_' . $i] = ['pdf'];
        }
        for ($e = 1; $e <= 15; $e++) {
            for ($i = 1; $i <= 15; $i++) {
                $map['enfant' . $e . '_image_' . $i] = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            }
            for ($i = 1; $i <= 10; $i++) {
                $map['enfant' . $e . '_pdf_' . $i] = ['pdf'];
            }
        }
        foreach ($map as $key => $extOk) {
            if (!isset($files[$key]) || !is_array($files[$key])) {
                continue;
            }
            $err = (int) ($files[$key]['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($err !== UPLOAD_ERR_OK) {
                continue;
            }
            $tmp = (string) ($files[$key]['tmp_name'] ?? '');
            $name = (string) ($files[$key]['name'] ?? 'fichier');
            $size = (int) ($files[$key]['size'] ?? 0);
            if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0 || $size > $max) {
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, $extOk, true)) {
                continue;
            }
            if (!$saved) {
                @mkdir($dir, 0755, true);
                $saved = true;
            }
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
            @move_uploaded_file($tmp, $dir . '/' . $key . '_' . $safe);
        }
        $blocked = ['php', 'phtml', 'phar', 'exe', 'js', 'sh', 'bat', 'cmd', 'htaccess', 'html', 'htm', 'shtml'];
        $proofMax = 20 * 1024 * 1024;
        foreach (['pay_preuve_frais', 'pay_preuve_acompte', 'pay_preuve_totalite'] as $key) {
            if (!isset($files[$key]) || !is_array($files[$key])) {
                continue;
            }
            $err = (int) ($files[$key]['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($err !== UPLOAD_ERR_OK) {
                continue;
            }
            $tmp = (string) ($files[$key]['tmp_name'] ?? '');
            $name = (string) ($files[$key]['name'] ?? 'preuve');
            $size = (int) ($files[$key]['size'] ?? 0);
            if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0 || $size > $proofMax) {
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($ext === '' || in_array($ext, $blocked, true)) {
                continue;
            }
            if (!$saved) {
                @mkdir($dir, 0755, true);
                $saved = true;
            }
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
            @move_uploaded_file($tmp, $dir . '/' . $key . '_' . $safe);
        }
    }
}
