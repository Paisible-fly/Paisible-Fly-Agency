<?php
/**
 * Indicatifs téléphoniques (espace utilisateurs).
 */
class PfDialCodes
{
    /** @return list<array{iso:string,dial:string,name:string}> */
    public static function all(): array
    {
        return array(
            array('iso' => 'CD', 'dial' => '+243', 'name' => 'RD Congo'),
            array('iso' => 'CG', 'dial' => '+242', 'name' => 'Congo'),
            array('iso' => 'AO', 'dial' => '+244', 'name' => 'Angola'),
            array('iso' => 'RW', 'dial' => '+250', 'name' => 'Rwanda'),
            array('iso' => 'BI', 'dial' => '+257', 'name' => 'Burundi'),
            array('iso' => 'UG', 'dial' => '+256', 'name' => 'Ouganda'),
            array('iso' => 'KE', 'dial' => '+254', 'name' => 'Kenya'),
            array('iso' => 'TZ', 'dial' => '+255', 'name' => 'Tanzanie'),
            array('iso' => 'ZM', 'dial' => '+260', 'name' => 'Zambie'),
            array('iso' => 'ZW', 'dial' => '+263', 'name' => 'Zimbabwe'),
            array('iso' => 'ZA', 'dial' => '+27', 'name' => 'Afrique du Sud'),
            array('iso' => 'CM', 'dial' => '+237', 'name' => 'Cameroun'),
            array('iso' => 'GA', 'dial' => '+241', 'name' => 'Gabon'),
            array('iso' => 'CI', 'dial' => '+225', 'name' => 'Côte d’Ivoire'),
            array('iso' => 'SN', 'dial' => '+221', 'name' => 'Sénégal'),
            array('iso' => 'ML', 'dial' => '+223', 'name' => 'Mali'),
            array('iso' => 'BF', 'dial' => '+226', 'name' => 'Burkina Faso'),
            array('iso' => 'NE', 'dial' => '+227', 'name' => 'Niger'),
            array('iso' => 'NG', 'dial' => '+234', 'name' => 'Nigeria'),
            array('iso' => 'GH', 'dial' => '+233', 'name' => 'Ghana'),
            array('iso' => 'TG', 'dial' => '+228', 'name' => 'Togo'),
            array('iso' => 'BJ', 'dial' => '+229', 'name' => 'Bénin'),
            array('iso' => 'GN', 'dial' => '+224', 'name' => 'Guinée'),
            array('iso' => 'MA', 'dial' => '+212', 'name' => 'Maroc'),
            array('iso' => 'DZ', 'dial' => '+213', 'name' => 'Algérie'),
            array('iso' => 'TN', 'dial' => '+216', 'name' => 'Tunisie'),
            array('iso' => 'EG', 'dial' => '+20', 'name' => 'Égypte'),
            array('iso' => 'FR', 'dial' => '+33', 'name' => 'France'),
            array('iso' => 'BE', 'dial' => '+32', 'name' => 'Belgique'),
            array('iso' => 'CH', 'dial' => '+41', 'name' => 'Suisse'),
            array('iso' => 'CA', 'dial' => '+1', 'name' => 'Canada'),
            array('iso' => 'US', 'dial' => '+1', 'name' => 'États-Unis'),
            array('iso' => 'GB', 'dial' => '+44', 'name' => 'Royaume-Uni'),
            array('iso' => 'DE', 'dial' => '+49', 'name' => 'Allemagne'),
            array('iso' => 'IT', 'dial' => '+39', 'name' => 'Italie'),
            array('iso' => 'ES', 'dial' => '+34', 'name' => 'Espagne'),
            array('iso' => 'PT', 'dial' => '+351', 'name' => 'Portugal'),
            array('iso' => 'CN', 'dial' => '+86', 'name' => 'Chine'),
            array('iso' => 'IN', 'dial' => '+91', 'name' => 'Inde'),
            array('iso' => 'TR', 'dial' => '+90', 'name' => 'Turquie'),
            array('iso' => 'AE', 'dial' => '+971', 'name' => 'Émirats arabes unis'),
            array('iso' => 'SA', 'dial' => '+966', 'name' => 'Arabie saoudite'),
        );
    }

    /**
     * Longueur du numéro national, sans le 0 de début et sans l’indicatif.
     *
     * @return array{min:int,max:int,drop0:bool,trunk:string}
     */
    public static function national(string $iso): array
    {
        $iso = strtoupper(trim($iso));
        $map = array(
            'CD' => array(9, 9, true),
            'CG' => array(9, 9, true),
            'AO' => array(9, 9, true),
            'RW' => array(9, 9, true),
            'BI' => array(8, 8, true),
            'UG' => array(9, 9, true),
            'KE' => array(9, 9, true),
            'TZ' => array(9, 9, true),
            'ZM' => array(9, 9, true),
            'ZW' => array(9, 9, true),
            'ZA' => array(9, 9, true),
            'CM' => array(9, 9, true),
            'GA' => array(8, 8, true),
            'CI' => array(9, 9, true, '0'),
            'SN' => array(9, 9, true),
            'ML' => array(8, 8, true),
            'BF' => array(8, 8, true),
            'NE' => array(8, 8, true),
            'NG' => array(10, 10, true),
            'GH' => array(9, 9, true),
            'TG' => array(8, 8, true),
            'BJ' => array(8, 8, true),
            'GN' => array(9, 9, true),
            'MA' => array(9, 9, true),
            'DZ' => array(9, 9, true),
            'TN' => array(8, 8, true),
            'EG' => array(10, 10, true),
            'FR' => array(9, 9, true),
            'BE' => array(9, 9, true),
            'CH' => array(9, 9, true),
            'CA' => array(10, 10, true),
            'US' => array(10, 10, true),
            'GB' => array(10, 10, true),
            'DE' => array(10, 11, true),
            'IT' => array(9, 10, true),
            'ES' => array(9, 9, true),
            'PT' => array(9, 9, true),
            'CN' => array(11, 11, true),
            'IN' => array(10, 10, true),
            'TR' => array(10, 10, true),
            'AE' => array(9, 9, true),
            'SA' => array(9, 9, true),
        );
        $row = $map[$iso] ?? array(8, 12, true, '');
        return array(
            'min' => (int) $row[0],
            'max' => (int) $row[1],
            'drop0' => (bool) $row[2],
            'trunk' => (string) ($row[3] ?? ''),
        );
    }

    /**
     * Numéro international. RDC : 9 chiffres, sans 0 et sans +243, exemple 996372328.
     */
    public static function phone(string $raw, string $dial, string $iso): string
    {
        $iso = strtoupper(trim($iso));
        $dial = trim($dial);
        if ($dial === '') {
            $dial = '+243';
        }
        if ($iso === '') {
            $iso = 'CD';
        }
        $rule = array('min' => 9, 'max' => 9, 'drop0' => true, 'trunk' => '');
        $name = 'RD Congo';
        $known = false;
        foreach (self::all() as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (strtoupper((string) ($row['iso'] ?? '')) === $iso && (string) ($row['dial'] ?? '') === $dial) {
                $known = true;
                $name = (string) ($row['name'] ?? $name);
                $rule = self::national($iso);
                break;
            }
        }
        if (!$known) {
            throw new RuntimeException('Choisissez l’indicatif du pays dans la liste.');
        }
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        $dialDigits = preg_replace('/\D+/', '', $dial) ?? '';
        $min = (int) $rule['min'];
        $max = (int) $rule['max'];
        if (!empty($rule['drop0'])) {
            $digits = ltrim($digits, '0');
        }
        if ($dialDigits !== '' && strpos($digits, $dialDigits) === 0) {
            $rest = substr($digits, strlen($dialDigits));
            if (!empty($rule['drop0'])) {
                $rest = ltrim($rest, '0');
            }
            if (strlen($rest) >= $min && strlen($rest) <= $max) {
                $digits = $rest;
            }
        }
        $len = strlen($digits);
        $span = $min === $max ? ($min . ' chiffres') : ($min . ' à ' . $max . ' chiffres');
        $zero = !empty($rule['drop0']) ? 'sans le 0 et sans ' . $dial : 'sans ' . $dial;
        if ($digits === '' || !preg_match('/^\d+$/', $digits) || $len < $min || $len > $max) {
            $sample = $iso === 'CD' ? ' Exemple : 996372328.' : '';
            throw new RuntimeException('Pour ' . $name . ', écrivez exactement ' . $span . ', ' . $zero . '.' . $sample);
        }
        $trunk = (string) ($rule['trunk'] ?? '');
        if ($trunk !== '' && strpos($digits, $trunk) !== 0) {
            $digits = $trunk . $digits;
        }
        return '+' . $dialDigits . $digits;
    }

    /**
     * Indicatif choisi + chiffres saisis, sans +.
     * États-Unis : +1 puis les 10 chiffres. RDC : +243 puis les 9 chiffres.
     */
    public static function e164(string $raw, string $dial, string $iso = ''): string
    {
        $dialDigits = preg_replace('/\D+/', '', $dial) ?? '';
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($dialDigits === '' || $digits === '') {
            return '';
        }
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }
        $iso = strtoupper(trim($iso));
        $rule = $iso !== '' ? self::national($iso) : null;
        $national = $digits;
        if (strpos($digits, $dialDigits) === 0) {
            $rest = substr($digits, strlen($dialDigits));
            if (is_array($rule)) {
                $cmp = !empty($rule['drop0']) ? ltrim($rest, '0') : $rest;
                if (strlen($cmp) >= (int) $rule['min'] && strlen($cmp) <= (int) $rule['max']) {
                    $national = $cmp;
                }
            } elseif (strlen($rest) >= 8 && strlen($rest) <= 12) {
                $national = ltrim($rest, '0');
            }
        } elseif (is_array($rule) && !empty($rule['drop0'])) {
            $national = ltrim($national, '0');
        } else {
            $national = ltrim($national, '0');
        }
        if ($national === '') {
            return '';
        }
        if (strpos($national, $dialDigits) === 0 && strlen($national) > strlen($dialDigits) + 7) {
            return $national;
        }
        $full = $dialDigits . $national;
        if (strlen($full) < 8 || strlen($full) > 15) {
            return '';
        }
        return $full;
    }
}
