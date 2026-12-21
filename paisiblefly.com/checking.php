<?php
/**
 * Suivi de candidature — checking.php
 * Le code QR du PDF ouvre cette page.
 */
declare(strict_types=1);

while (ob_get_level() > 0) {
    @ob_end_clean();
}

header('Cache-Control: no-store');
header('X-Frame-Options: SAMEORIGIN');

if (is_file(__DIR__ . '/includes/PfTombola.php')) {
    require_once __DIR__ . '/includes/PfTombola.php';
    if (class_exists('PfTombola', false)) {
        PfTombola::tick();
    }
}

function pf_check_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/** @param array<string,mixed> $row */
function pf_check_job_rejected(array $row): bool
{
    $st = strtolower(trim((string) ($row['status'] ?? $row['statut'] ?? '')));
    return in_array($st, array('rejete', 'rejeté', 'refuse', 'refusé', 'réfusé', 'rejected', 'non_retenu', 'non-retenu'), true);
}

/** @param array<string,mixed> $row */
function pf_check_send_job_pdf(array $row, string $oe): void
{
    $pdfLib = __DIR__ . '/includes/PfJobsPdf.php';
    if (!is_file($pdfLib)) {
        http_response_code(404);
        echo 'PDF indisponible.';
        exit;
    }
    require_once $pdfLib;
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $nom = trim((string) ($pl['nom_complet'] ?? $row['nom_complet'] ?? ''));
    $genre = strtolower(trim((string) ($pl['genre'] ?? $pl['sexe'] ?? '')));
    $femme = $genre === 'f' || strpos($genre, 'fem') !== false;
    $agent = strtoupper(trim((string) ($row['code'] ?? '')));
    $role = strtoupper((string) ($row['agent_kind'] ?? '')) === 'AB' ? 'Agent de bureau' : 'Agent de terrain';
    $variant = abs((int) sprintf('%u', crc32($agent . '|' . $oe)));
    $photo = '';
    foreach (array((string) ($row['photo_path'] ?? ''), (string) ($pl['photo_path'] ?? '')) as $path) {
        if ($path !== '' && is_file($path)) {
            $photo = $path;
            break;
        }
    }
    if ($photo === '') {
        $follow = __DIR__ . '/includes/PfJobsFollowup.php';
        if (is_file($follow)) {
            require_once $follow;
            if (class_exists('PfJobsFollowup', false)) {
                $photo = PfJobsFollowup::approvalPhoto($oe, $agent);
            }
        }
    }
    $refused = pf_check_job_rejected($row);
    $bin = '';
    if (class_exists('PfJobsPdf', false)) {
        $who = $nom !== '' ? $nom : 'Candidat';
        $letterCode = $agent !== '' ? $agent : $oe;
        $bin = $refused
            ? PfJobsPdf::buildRefusalLetter($who, $letterCode, $role, $femme, $variant, $photo, $oe)
            : PfJobsPdf::buildApprovalLetter($who, $letterCode, $role, $femme, $variant, $photo, $oe);
    }
    if (!is_string($bin) || strpos($bin, '%PDF') !== 0) {
        http_response_code(500);
        echo 'PDF indisponible.';
        exit;
    }
    $prefixName = $refused ? 'Lettre-refus-' : 'Lettre-approbation-';
    $name = $prefixName . (preg_replace('/[^A-Z0-9\-]/', '', $oe) ?? 'dossier') . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . (string) strlen($bin));
    echo $bin;
    exit;
}

/** @return array<string,string> */
function pf_check_catalog(): array
{
    return [
        'RDV' => 'Rendez-vous',
        'PP' => 'Passeport Premium',
        'PS' => 'Passeport Standard',
        'PB' => 'Passeport Basic',
        'PC' => 'Passeport à crédit',
        'V' => 'Visas',
        'AT' => 'Agent de Terrain',
        'AB' => 'Agent de Bureau',
        'OE' => 'Offre d’emploi',
        'DV' => 'DV Lottery',
        'EEC' => 'Entrée Express Canada',
        'TV' => 'Tombola Visa / Jeu concours',
        'TC' => 'Transport Colis',
        'TA' => 'Transfert d’argent',
        'BH' => 'Booking Hôtel',
        'BB' => 'Booking Billet d’avion',
        'AV' => 'Assurance Voyage',
        'B' => 'Bourses',
        'N' => 'NIF',
    ];
}

function pf_check_prefix_re(): string
{
    $keys = array_keys(pf_check_catalog());
    usort($keys, static function ($a, $b) {
        return strlen($b) <=> strlen($a);
    });
    return implode('|', $keys);
}

function pf_check_norm_code(string $raw): string
{
    $raw = strtoupper(trim($raw));
    $p = pf_check_prefix_re();
    $alnum = preg_replace('/[^A-Z0-9]/', '', $raw) ?? '';
    if (preg_match('/^(' . $p . ')(\d{5,6})$/', $alnum, $m)) {
        $digits = $m[2];
        if (strlen($digits) === 5) {
            return $m[1] . '-' . substr($digits, 0, 3) . '-' . substr($digits, 3, 2);
        }
        return $m[1] . '-' . substr($digits, 0, 3) . '-' . substr($digits, 3, 3);
    }
    if (preg_match('/^(' . $p . ')-(\d{3})-(\d{2,3})$/', $raw, $m)) {
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
    return strtoupper(preg_replace('/[^A-Z0-9\-]/', '', $raw) ?? '');
}

function pf_check_prefix(string $code): string
{
    $p = pf_check_prefix_re();
    if (preg_match('/^(' . $p . ')-/', $code, $m)) {
        return $m[1];
    }
    return '';
}

function pf_check_read_json(string $path): ?array
{
    if ($path === '' || !is_file($path)) {
        return null;
    }
    $data = json_decode((string) @file_get_contents($path), true);
    return is_array($data) ? $data : null;
}

function pf_check_scan_json(string $code): ?array
{
    $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?? $code;
    $paths = [
        __DIR__ . '/generated/jobs/' . $safe . '.json',
        __DIR__ . '/generated/nif/' . $safe . '.json',
        __DIR__ . '/generated/' . $safe . '.json',
        __DIR__ . '/generated/meta_' . $safe . '.json',
        __DIR__ . '/generated/meta/' . $safe . '.json',
        __DIR__ . '/generated/rappels/' . $safe . '.json',
        __DIR__ . '/generated/tombola/' . $safe . '.json',
    ];
    foreach ($paths as $p) {
        $hit = pf_check_read_json($p);
        if ($hit) {
            return $hit;
        }
    }
    foreach (['generated', 'candidatures', 'appointments'] as $rel) {
        $dir = __DIR__ . '/' . $rel;
        if (!is_dir($dir)) {
            continue;
        }
        $direct = $dir . '/' . $safe . '.json';
        $hit = pf_check_read_json($direct);
        if ($hit) {
            return $hit;
        }
        $it = @scandir($dir);
        if (!is_array($it)) {
            continue;
        }
        foreach ($it as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $sub = $dir . '/' . $f;
            if (is_dir($sub)) {
                $hit = pf_check_read_json($sub . '/' . $safe . '.json');
                if ($hit) {
                    return $hit;
                }
                $hit = pf_check_read_json($sub . '/donnees_candidat.json');
                if ($hit && (stripos(json_encode($hit), $safe) !== false || basename($sub) === $safe)) {
                    return $hit;
                }
            }
        }
    }
    return null;
}

/** @return array<string,mixed>|null */
function pf_check_load_store(string $prefix, string $code): ?array
{
    $root = __DIR__;
    if ($prefix === 'N' && is_file($root . '/includes/PfNifStore.php')) {
        require_once $root . '/includes/PfNifStore.php';
        if (class_exists('PfNifStore', false) && method_exists('PfNifStore', 'findByCode')) {
            try {
                $row = PfNifStore::findByCode($code);
                return is_array($row) ? $row : null;
            } catch (Throwable $e) {
                return null;
            }
        }
    }
    $pp = [
        'PB' => 'PfPasseportBasicStore',
        'PC' => 'PfPasseportCreditStore',
        'PP' => 'PfPasseportPremiumStore',
        'PS' => 'PfPasseportStandardStore',
    ];
    if (isset($pp[$prefix])) {
        $class = $pp[$prefix];
        $file = $root . '/includes/' . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            if (class_exists($class, false) && method_exists($class, 'findByCode')) {
                try {
                    $row = $class::findByCode($code);
                    return is_array($row) ? $row : null;
                } catch (Throwable $e) {
                    return null;
                }
            }
        }
    }
    if ($prefix === 'V' && is_file($root . '/includes/PfVoyageStore.php')) {
        require_once $root . '/includes/PfVoyageStore.php';
        if (class_exists('PfVoyageStore', false) && method_exists('PfVoyageStore', 'get')) {
            try {
                $row = PfVoyageStore::get($code);
                return is_array($row) ? $row : null;
            } catch (Throwable $e) {
                return null;
            }
        }
    }
    if ($prefix === 'B' && is_file($root . '/includes/CandidatureArchive.php')) {
        require_once $root . '/includes/CandidatureArchive.php';
        if (function_exists('loadCandidatureRecord')) {
            try {
                $rec = loadCandidatureRecord($root, $code);
                if (is_array($rec) && !empty($rec['found'])) {
                    return $rec;
                }
            } catch (Throwable $e) {
                return null;
            }
        }
    }
    return null;
}

/** @param array<string,mixed> $data @return list<array{0:string,1:string}> */
function pf_check_rows(array $data): array
{
    $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
    if ($payload === [] && !empty($data['payload_json']) && is_string($data['payload_json'])) {
        $decoded = json_decode($data['payload_json'], true);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }
    $nom = trim((string) ($payload['nom_complet'] ?? $data['nom_complet'] ?? $data['nom'] ?? ''));
    if ($nom === '') {
        $nom = trim(implode(' ', array_filter([
            (string) ($payload['prenom'] ?? $data['prenom'] ?? ''),
            (string) ($payload['nom'] ?? ''),
            (string) ($payload['postnom'] ?? $data['postnom'] ?? ''),
        ])));
    }
    $email = trim((string) ($payload['email'] ?? $data['email'] ?? ''));
    $tel = trim((string) ($payload['telephone'] ?? $data['telephone'] ?? ''));
    $st = trim((string) ($data['status_label'] ?? $payload['status'] ?? $data['status'] ?? $data['statut'] ?? ''));
    $dest = trim((string) ($data['destination'] ?? $payload['destination'] ?? ''));
    $objet = trim((string) ($data['objet'] ?? $payload['objet'] ?? ''));
    $decision = trim((string) ($data['_check_decision'] ?? $data['decision'] ?? ''));
    $rows = [];
    $isNif = strtolower((string) ($data['type'] ?? '')) === 'nif'
        || preg_match('/^N-\d{3}-\d{3}$/', strtoupper((string) ($data['code'] ?? '')));
    if ($isNif) {
        $prenom = trim((string) ($payload['prenom'] ?? $data['prenom'] ?? ''));
        $famille = trim((string) ($payload['nom'] ?? ''));
        if ($famille === '') {
            $famille = trim((string) ($data['nom'] ?? ''));
            if ($prenom !== '' && $famille !== '' && mb_stripos($famille, $prenom) !== false) {
                $famille = '';
            }
        }
        $postnom = trim((string) ($payload['postnom'] ?? $data['postnom'] ?? ''));
        $built = trim(implode(' ', array_filter([$prenom, $famille, $postnom], static function ($part) {
            return $part !== '' && $part !== '—';
        })));
        if ($built !== '') {
            $nom = $built;
        }
        if ($nom !== '' && $nom !== '—') {
            $nom = mb_strtoupper($nom, 'UTF-8');
        }
    }
    if ($nom !== '' && $nom !== '—') {
        $rows[] = ['Nom', $nom, 'text'];
    }
    if ($email !== '') {
        $rows[] = ['E-mail', pf_check_mask_email($email), 'email'];
    }
    if ($tel !== '') {
        $rows[] = ['Téléphone', pf_check_mask_phone($tel), 'phone'];
    }
    if ($objet !== '') {
        $rows[] = ['Objet', $objet, 'text'];
    }
    if ($dest !== '') {
        $rows[] = ['Destination', $dest, 'dest'];
    }
    $nifPub = strtoupper(preg_replace('/\s+/', '', (string) ($data['nif_value'] ?? $payload['nif_value'] ?? '')) ?? '');
    $nifShown = preg_match('/^[A-Z][0-9]{7}[A-Z]$/', $nifPub) ? $nifPub : '';
    if ($isNif) {
        $coursRaw = strtolower(trim((string) ($payload['nif_en_cours'] ?? $data['nif_en_cours'] ?? '')));
        $isCours = in_array($coursRaw, ['1', 'oui', 'true', 'cours'], true);
        if ($nifShown !== '') {
            $isCours = false;
        }
        $stFold = function_exists('mb_strtolower') ? mb_strtolower($st, 'UTF-8') : strtolower($st);
        if ($st === '' || preg_match('/^(pending|nouveau|new|found|ok|1)$/u', $stFold)) {
            $st = $isCours ? 'En cours' : 'nouveau';
        }
        $rows[] = ['NIF publié', $nifShown !== '' ? $nifShown : 'aucun', 'text'];
    } elseif ($nifShown !== '') {
        $rows[] = ['Nif publié', $nifShown, 'text'];
    }
    if ($st !== '' && strcasecmp($st, $decision) !== 0 && !preg_match('/^(en_cours|found|ok|1)$/i', $st)) {
        $rows[] = ['Statut', $st, 'status'];
    }
    if ($decision !== '' && $decision !== '—') {
        $rows[] = ['Décision', $decision, 'status'];
    }
    if (!empty($data['_check_certif'])) {
        $ok = !empty($data['_check_certif_ok']);
        $rows[] = ['Profil', (string) $data['_check_certif'], $ok ? 'cert' : 'uncert'];
    }
    if (!empty($data['_check_chrono'])) {
        $ck = (string) ($data['_check_chrono_kind'] ?? 'chrono');
        $remain = (int) ($data['_check_chrono_remain'] ?? 0);
        $rows[] = ['Compteur', (string) $data['_check_chrono'], $ck, $remain];
    }
    return $rows;
}

function pf_check_mask_email(string $email): string
{
    $email = trim($email);
    $at = strrpos($email, '@');
    if ($at === false) {
        return pf_check_mask_chars($email, 1, 1);
    }
    $local = substr($email, 0, $at);
    $domain = substr($email, $at);
    $len = strlen($local);
    if ($len <= 1) {
        return $local . $domain;
    }
    if ($len === 2) {
        return $local[0] . '•' . $local[1] . $domain;
    }
    $lastPos = $len - 1;
    for ($i = $len - 1; $i >= 1; $i--) {
        if (ctype_alnum($local[$i])) {
            $lastPos = $i;
            break;
        }
    }
    return $local[0] . str_repeat('•', max(1, $lastPos - 1)) . $local[$lastPos] . $domain;
}

function pf_check_mask_chars(string $s, int $keepStart, int $keepEnd): string
{
    $s = preg_replace('/\s+/', '', $s) ?? $s;
    $len = strlen($s);
    if ($len <= $keepStart + $keepEnd) {
        return $s;
    }
    return substr($s, 0, $keepStart) . str_repeat('•', $len - $keepStart - $keepEnd) . substr($s, -$keepEnd);
}

function pf_check_mask_phone(string $tel): string
{
    $raw = trim($tel);
    $plus = str_starts_with($raw, '+') || str_starts_with($raw, '00');
    $digits = preg_replace('/\D/', '', $raw) ?? '';
    if (str_starts_with($raw, '00')) {
        $digits = substr($digits, 2);
        $plus = true;
    }
    if ($digits === '') {
        return $raw;
    }
    $codes = ['243','242','241','240','237','236','235','234','233','232','231','230','229','228','227','226','225','224','223','222','221','220','218','216','213','212','211','258','260','261','262','263','264','265','266','267','268','269','250','251','252','253','254','255','256','257','27','20','33','32','31','34','39','41','43','44','45','46','47','48','49','351','352','353','358','36','30','90','91','92','93','94','95','96','97','98','81','82','86','852','853','971','972','973','974','966','212','1'];
    $cc = '';
    if ($plus) {
        foreach ($codes as $c) {
            if (str_starts_with($digits, $c)) {
                $cc = $c;
                break;
            }
        }
        if ($cc === '' && strlen($digits) > 4) {
            $cc = substr($digits, 0, 3);
        }
    }
    $rest = $cc !== '' ? substr($digits, strlen($cc)) : $digits;
    $tail = strlen($rest) <= 3 ? $rest : substr($rest, -3);
    $midLen = max(0, strlen($rest) - strlen($tail));
    $mid = str_repeat('•', $midLen);
    $prefix = $cc !== '' ? '+' . $cc . ' ' : '';
    return $prefix . $mid . $tail;
}

function pf_check_flag_iso(string $dest): string
{
    $k = mb_strtolower(trim($dest), 'UTF-8');
    $k = strtr($k, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c']);
    $map = [
        'suisse' => 'ch', 'switzerland' => 'ch', 'swiss' => 'ch',
        'france' => 'fr', 'belgique' => 'be', 'belgium' => 'be',
        'canada' => 'ca', 'etats-unis' => 'us', 'etats unis' => 'us', 'usa' => 'us', 'united states' => 'us', 'amerique' => 'us',
        'royaume-uni' => 'gb', 'royaume uni' => 'gb', 'angleterre' => 'gb', 'uk' => 'gb', 'grande-bretagne' => 'gb',
        'allemagne' => 'de', 'germany' => 'de', 'italie' => 'it', 'espagne' => 'es', 'portugal' => 'pt',
        'pays-bas' => 'nl', 'hollande' => 'nl', 'nederland' => 'nl',
        'rdc' => 'cd', 'congo' => 'cd', 'republique democratique du congo' => 'cd', 'kinshasa' => 'cd',
        'congo-brazzaville' => 'cg', 'angola' => 'ao', 'rwanda' => 'rw', 'burundi' => 'bi',
        'ouganda' => 'ug', 'kenya' => 'ke', 'tanzanie' => 'tz', 'afrique du sud' => 'za',
        'gabon' => 'ga', 'cameroun' => 'cm', 'senegal' => 'sn', 'cote d\'ivoire' => 'ci', 'cote divoire' => 'ci',
        'mali' => 'ml', 'togo' => 'tg', 'benin' => 'bj', 'niger' => 'ne', 'tchad' => 'td',
        'maroc' => 'ma', 'algerie' => 'dz', 'tunisie' => 'tn', 'egypte' => 'eg',
        'chine' => 'cn', 'inde' => 'in', 'japon' => 'jp', 'coree du sud' => 'kr', 'dubai' => 'ae', 'emirats' => 'ae', 'emirats arabes unis' => 'ae',
        'turquie' => 'tr', 'grece' => 'gr', 'pologne' => 'pl', 'suede' => 'se', 'norvege' => 'no', 'danemark' => 'dk',
        'finlande' => 'fi', 'irlande' => 'ie', 'autriche' => 'at', 'luxembourg' => 'lu', 'monaco' => 'mc',
        'australie' => 'au', 'nouvelle-zelande' => 'nz', 'bresil' => 'br', 'mexique' => 'mx',
        'qatar' => 'qa', 'arabie saoudite' => 'sa', 'israel' => 'il', 'liban' => 'lb',
    ];
    if (isset($map[$k])) {
        return $map[$k];
    }
    foreach ($map as $name => $iso) {
        if (str_contains($k, $name)) {
            return $iso;
        }
    }
    return '';
}

function pf_check_status_class(string $st): string
{
    $k = mb_strtolower(trim($st), 'UTF-8');
    $k = strtr($k, ['é' => 'e', 'è' => 'e', 'ê' => 'e']);
    if (str_contains($k, 'nouveau') || $k === 'new') {
        return 'pill-new';
    }
    if (str_contains($k, 'cours') || str_contains($k, 'trait')) {
        return 'pill-progress';
    }
    if (str_contains($k, 'valid') || str_contains($k, 'approuv') || str_contains($k, 'accepte') || str_contains($k, 'delivre')) {
        return 'pill-ok';
    }
    if (str_contains($k, 'rejet') || str_contains($k, 'refus') || str_contains($k, 'annul')) {
        return 'pill-no';
    }
    if (str_contains($k, 'attente') || str_contains($k, 'pending')) {
        return 'pill-wait';
    }
    if (str_contains($k, 'complet') || str_contains($k, 'termine')) {
        return 'pill-done';
    }
    if (str_contains($k, 'certifie') && str_contains($k, 'non')) {
        return 'pill-no';
    }
    if (str_contains($k, 'certifie')) {
        return 'pill-ok';
    }
    if (str_contains($k, 'epuise')) {
        return 'pill-epuise';
    }
    if (str_contains($k, 'non confirm') || str_contains($k, 'non commenc')) {
        return 'pill-other';
    }
    return 'pill-other';
}

function pf_check_fmt_remain(int $sec): string
{
    $sec = max(0, $sec);
    $h = intdiv($sec, 3600);
    $m = intdiv($sec % 3600, 60);
    $s = $sec % 60;
    return $h . ' h ' . sprintf('%02d', $m) . ' min ' . sprintf('%02d', $s) . ' s';
}

/** @param array<string,mixed> $data @return array<string,mixed> */
function pf_check_enrich_bourse(string $code, array $data): array
{
    $root = __DIR__;
    $meta = [];
    foreach ([
        $root . '/generated/meta_' . $code . '.json',
        $root . '/generated/rappels/' . $code . '.json',
    ] as $mp) {
        $hit = pf_check_read_json($mp);
        if (is_array($hit)) {
            $meta = array_merge($meta, $hit);
        }
    }
    $pfMeta = null;
    $mailFile = $root . '/includes/PfMail.php';
    if (is_file($mailFile)) {
        require_once $mailFile;
        if (class_exists('PfMail', false) && method_exists('PfMail', 'loadMeta')) {
            try {
                $loaded = PfMail::loadMeta($code);
                if (is_array($loaded)) {
                    $pfMeta = $loaded;
                    $meta = array_merge($meta, $loaded);
                }
            } catch (Throwable $e) {
                $pfMeta = null;
            }
        }
    }
    $profil = is_array($data['profil'] ?? null) ? $data['profil'] : [];
    $pct = $data['pourcentage'] ?? $profil['pourcentage'] ?? $meta['pourcentage'] ?? null;
    $decision = trim((string) ($data['decision'] ?? $profil['decision'] ?? $meta['decision'] ?? ''));
    if ($pct !== null && $pct !== '' && ($decision === '' || $decision === '—')) {
        $decision = ((int) $pct >= 50) ? 'Approuvée' : 'Refusée';
    }
    $data['_check_decision'] = $decision;
    $paye = !empty($meta['frais_dossier_paye'])
        || !empty($meta['frais_dossier_confirme'])
        || !empty($data['frais_dossier_paye'])
        || !empty($data['frais_dossier_confirme'])
        || !empty($meta['mails']['frais_admin_verified']);
    if (is_array($pfMeta) && !empty($pfMeta['paiement']) && is_array($pfMeta['paiement']) && !empty($pfMeta['paiement']['status'])) {
        $paye = true;
    }
    if (is_array($pfMeta) && class_exists('PfMail', false) && method_exists('PfMail', 'isFraisConfirm')) {
        try {
            if (PfMail::isFraisConfirm($code, $pfMeta)) {
                $paye = true;
            }
        } catch (Throwable $e) {
        }
    }
    $data['_check_certif'] = $paye ? 'Certifié' : 'non certifié';
    $data['_check_certif_ok'] = $paye;

    $remaining = null;
    $started = false;
    $pending = false;
    $ends = '';
    if (is_array($pfMeta) && class_exists('PfMail', false) && method_exists('PfMail', 'chronoStatus')) {
        try {
            $cs = PfMail::chronoStatus($pfMeta);
            if (is_array($cs)) {
                $remaining = $cs['chrono_remaining'] ?? null;
                $started = !empty($cs['chrono_started']);
                $pending = !empty($cs['chrono_pending']);
                $ends = (string) ($cs['chrono_ends_at'] ?? '');
            }
        } catch (Throwable $e) {
        }
    }
    if (!$started && $ends === '') {
        $mails = is_array($meta['mails'] ?? null) ? $meta['mails'] : [];
        $ends = trim((string) ($mails['chrono_ends_at'] ?? $meta['chrono_ends_at'] ?? ''));
        if ($ends !== '') {
            $started = true;
            try {
                $remaining = max(0, (new DateTime($ends))->getTimestamp() - time());
            } catch (Throwable $e) {
                $remaining = 0;
            }
        }
    }
    if ($started && $remaining !== null && (int) $remaining <= 0) {
        $data['_check_chrono'] = 'épuisé';
        $data['_check_chrono_kind'] = 'chrono-end';
        $data['_check_chrono_remain'] = 0;
    } else {
        $sec = (int) ($remaining ?? 0);
        if ($pending && $sec <= 0) {
            $sec = 720 * 3600 + 30 * 60;
        } elseif (!$started && $sec <= 0) {
            $sec = 72 * 3600 + 30 * 60;
        }
        $data['_check_chrono'] = 'en cours pour ' . pf_check_fmt_remain($sec);
        $data['_check_chrono_kind'] = 'chrono';
        $data['_check_chrono_remain'] = $sec;
    }
    return $data;
}

function pf_check_rdv_daydate(string $ymd): string
{
    $dt = DateTime::createFromFormat('Y-m-d', $ymd, new DateTimeZone('Africa/Kinshasa'));
    if (!$dt) {
        return $ymd;
    }
    $jours = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
    return $jours[(int) $dt->format('w')] . ' ' . $dt->format('d/m/Y');
}

/** @param array<string,mixed> $appt @return array{kind:string,class:string,badge:string,text:string,target_ms:?int} */
function pf_check_rdv_status(array $appt): array
{
    $tz = new DateTimeZone('Africa/Kinshasa');
    $now = new DateTime('now', $tz);
    $status = strtolower(trim((string) ($appt['status'] ?? 'pending')));
    $dateRdv = trim((string) ($appt['date_rdv'] ?? ''));
    $heureRdv = trim((string) ($appt['heure_rdv'] ?? ''));
    if ($heureRdv !== '' && preg_match('/^\d{2}:\d{2}$/', $heureRdv)) {
        $heureRdv .= ':00';
    }
    $slot = null;
    if ($dateRdv !== '') {
        try {
            $slot = new DateTime(trim($dateRdv . ' ' . ($heureRdv !== '' ? $heureRdv : '00:00:00')), $tz);
        } catch (Throwable $e) {
            $slot = null;
        }
    }
    $isCancelled = in_array($status, ['cancelled', 'canceled', 'annule', 'annulé'], true);
    $isValidated = in_array($status, ['validated', 'valide', 'confirmed', 'done', 'completed', 'honore', 'honoré'], true);
    $isNoShow = in_array($status, ['no_show', 'missed', 'non_respecte'], true) || !empty($appt['no_show_at']);
    $isPast = $slot instanceof DateTime && $slot < $now;
    $isToday = $slot instanceof DateTime && $slot->format('Y-m-d') === $now->format('Y-m-d');
    $created = null;
    try {
        $createdRaw = trim((string) ($appt['created_at'] ?? ''));
        if ($createdRaw !== '') {
            $created = new DateTime($createdRaw, $tz);
        }
    } catch (Throwable $e) {
        $created = null;
    }

    if ($isCancelled) {
        return ['kind' => 'cancelled', 'class' => 'st-cancelled', 'badge' => 'Annulé', 'text' => 'Statut : Rendez-vous Annulé', 'target_ms' => null];
    }
    if ($isValidated) {
        return ['kind' => 'validated', 'class' => 'st-validated', 'badge' => 'Confirmé', 'text' => 'Statut : Ce rendez-vous a été validé et présence signalée', 'target_ms' => null];
    }
    if ($isNoShow || ($isPast && !$isToday && !$isValidated)) {
        return ['kind' => 'no_show', 'class' => 'st-noshow', 'badge' => 'Confirmé', 'text' => 'Statut : Créneau expiré et présence non signalée', 'target_ms' => null];
    }
    if ($isToday && (!$slot || $slot >= $now || $isPast)) {
        return ['kind' => 'today', 'class' => 'st-today', 'badge' => 'Confirmé', 'text' => 'Statut : C\'est aujourd\'hui votre rendez-vous.', 'target_ms' => null];
    }
    if ($slot instanceof DateTime && $slot > $now) {
        $isNew = $created instanceof DateTime && ($now->getTimestamp() - $created->getTimestamp()) < 86400;
        if ($isNew) {
            $ago = max(1, (int) floor(($now->getTimestamp() - $created->getTimestamp()) / 3600));
            return ['kind' => 'new', 'class' => 'st-new', 'badge' => 'Confirmé', 'text' => 'Statut : Ce rendez-vous vient d\'être créé il y a ' . $ago . ' h', 'target_ms' => null];
        }
        $isRescheduled = !empty($appt['rescheduled_at']) || $status === 'rescheduled';
        if ($isRescheduled) {
            return ['kind' => 'rescheduled', 'class' => 'st-rescheduled', 'badge' => 'Confirmé', 'text' => 'Statut : Ce rendez-vous a été reporté', 'target_ms' => null];
        }
        return ['kind' => 'upcoming', 'class' => 'st-upcoming', 'badge' => 'Confirmé', 'text' => 'Statut : Ce rendez-vous est à venir', 'target_ms' => $slot->getTimestamp() * 1000];
    }
    return ['kind' => 'upcoming', 'class' => 'st-upcoming', 'badge' => 'Confirmé', 'text' => 'Statut : Rendez-vous enregistré', 'target_ms' => null];
}

function pf_check_load_rdv(string $code): ?array
{
    $dirs = [__DIR__ . '/appointments', __DIR__ . '/generated/appointments'];
    foreach ($dirs as $dir) {
        $indexFile = $dir . '/_codes_index.json';
        if (is_file($indexFile)) {
            $index = json_decode((string) file_get_contents($indexFile), true);
            if (is_array($index) && isset($index[$code])) {
                $json = $dir . '/' . ltrim((string) $index[$code], '/\\');
                if (is_file($json)) {
                    $data = json_decode((string) file_get_contents($json), true);
                    if (is_array($data)) {
                        if (isset($data['appointment']) && is_array($data['appointment'])) {
                            $data = array_merge($data, $data['appointment']);
                        }
                        $data['code'] = $code;
                        return $data;
                    }
                }
            }
        }
        $direct = $dir . '/' . $code . '.json';
        if (is_file($direct)) {
            $data = json_decode((string) file_get_contents($direct), true);
            if (is_array($data)) {
                if (isset($data['appointment']) && is_array($data['appointment'])) {
                    $data = array_merge($data, $data['appointment']);
                }
                $data['code'] = $code;
                return $data;
            }
        }
    }
    return null;
}

$codeIn = pf_check_norm_code((string) ($_GET['code'] ?? $_GET['c'] ?? $_POST['code'] ?? ''));
$fromForm = isset($_GET['src']) && (string) $_GET['src'] === 'form';
$pfScript = strtolower(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')));
$pfUri = strtolower((string) ($_SERVER['REQUEST_URI'] ?? ''));
$fromScan = !$fromForm && $codeIn !== '';
if (strpos($pfScript, 'checking-scan') !== false || strpos($pfUri, 'checking-scan') !== false) {
    $fromScan = true;
}
$found = null;
$kind = '';
$prefix = pf_check_prefix($codeIn);
$catalog = pf_check_catalog();
$typeLabel = $catalog[$prefix] ?? '';
$pRe = pf_check_prefix_re();
$valid = $codeIn !== '' && preg_match('/^(' . $pRe . ')-\d{3}-\d{2,3}$/', $codeIn);
if ($valid && $prefix === 'AT') {
    $kind = 'agent';
    $found = null;
} elseif ($valid && $prefix === 'OE') {
    $kind = 'job';
    $json = __DIR__ . '/generated/jobs/' . $codeIn . '.json';
    $found = pf_check_read_json($json);
    if ($found === null) {
        foreach (glob(__DIR__ . '/generated/jobs/AT-*.json') ?: [] as $jobFile) {
            $row = pf_check_read_json($jobFile);
            if (!is_array($row)) {
                continue;
            }
            $oe = strtoupper((string) ($row['offre_code'] ?? ''));
            if ($oe === '' && is_array($row['payload'] ?? null)) {
                $oe = strtoupper((string) ($row['payload']['offre_code'] ?? ''));
            }
            if ($oe === $codeIn) {
                $found = $row;
                break;
            }
        }
    }
} elseif ($valid && $prefix === 'RDV') {
    $kind = 'rdv';
    $found = pf_check_load_rdv($codeIn);
} elseif ($valid) {
    $kind = 'dossier';
    $found = null;
    if ($prefix === 'TV') {
        $found = pf_check_read_json(__DIR__ . '/generated/tombola/' . $codeIn . '.json');
    }
    if ($found === null) {
        $found = pf_check_load_store($prefix, $codeIn);
    }
    if ($found === null) {
        $found = pf_check_scan_json($codeIn);
    }
    if ($prefix === 'B' && is_array($found)) {
        $found = pf_check_enrich_bourse($codeIn, $found);
    }
}

$status = 'en_cours';
$nom = '';
$date = '';
if (is_array($found)) {
    $status = strtolower(trim((string) ($found['status'] ?? 'en_cours')));
    if ($status === '') {
        $status = 'en_cours';
    }
    $payload = is_array($found['payload'] ?? null) ? $found['payload'] : [];
    $nom = trim((string) ($payload['nom_complet'] ?? $found['nom'] ?? ''));
    $date = trim((string) ($payload['date_candidature'] ?? ''));
    if ($date === '') {
        $rdvDate = trim((string) ($found['date_rdv'] ?? ''));
        $rdvHeure = trim((string) ($found['heure_rdv'] ?? ''));
        $date = trim($rdvDate . ($rdvHeure !== '' ? ' · ' . $rdvHeure : ''));
    }
    if ($date === '' && !empty($found['created_at'])) {
        $ts = strtotime((string) $found['created_at']);
        $date = $ts ? date('d/m/Y', $ts) : '';
    }
}

$rdvUi = null;
$done = in_array($status, ['traite', 'traité', 'accepte', 'accepté', 'refuse', 'refusé', 'retenu', 'non_retenu', 'confirmed', 'done', 'completed'], true);
$title = 'Vérification';
$headline = 'Dossier en cours de traitement';
$detail = 'Votre dossier est en cours de traitement par l’équipe de Paisible Fly. Sous 24 heures, vous recevrez une notification de la décision finale.';
$tone = 'wait';
if ($codeIn !== '' && !$valid) {
    $headline = 'Code invalide';
    $detail = 'Format non reconnu. Exemples : RDV-XXX-XXX, B-XXX-XXX, PP-XXX-XXX, N-XXX-XXX, AT-XXX-XXX.';
    $tone = 'miss';
} elseif ($kind === 'agent') {
    $headline = 'Code agent';
    $detail = 'Ce code identifie un agent Paisible Fly. Il sera activé prochainement et ne donne pas accès aux informations de l’offre d’emploi. Pour suivre votre candidature, utilisez le code de l’offre (OE-XXX-XXX).';
    $tone = 'wait';
    $nom = '';
    $date = '';
    $found = null;
} elseif ($valid && !is_array($found)) {
    $headline = 'Dossier introuvable';
    $detail = ($typeLabel !== '' ? ($typeLabel . ' — ') : '')
        . 'Aucun dossier ne correspond à ce code. Vérifiez le code inscrit sur votre document.';
    $tone = 'miss';
} elseif ($kind === 'rdv' && is_array($found)) {
    $rdvUi = pf_check_rdv_status($found);
    $headline = 'Rendez-vous authentifié';
    $tone = $rdvUi['kind'] === 'cancelled' || $rdvUi['kind'] === 'no_show' ? 'miss' : 'ok';
} elseif ($done) {
    $headline = 'Document authentifié';
    $tone = 'ok';
    if (in_array($status, ['accepte', 'accepté', 'retenu'], true)) {
        $detail = 'Votre dossier a été traité. L’équipe de Paisible Fly a retenu votre candidature. Vous allez recevoir la notification de la décision finale.';
    } elseif (in_array($status, ['refuse', 'refusé', 'non_retenu'], true)) {
        $detail = 'Votre dossier a été traité. L’équipe de Paisible Fly n’a pas retenu votre candidature pour ce poste. La notification de la décision finale vous est envoyée.';
    } else {
        $detail = 'Votre dossier a été traité par l’équipe de Paisible Fly. La notification de la décision finale vous est envoyée.';
    }
} elseif ($kind === 'dossier' && is_array($found)) {
    $headline = ($typeLabel !== '' ? $typeLabel : 'Dossier') . ' authentifié';
    $tone = 'ok';
    $detail = 'Ce code est authentifié comme ' . ($typeLabel !== '' ? $typeLabel : 'document Paisible Fly') . '.';
} elseif ($valid && is_array($found)) {
    $tone = 'wait';
}
if (preg_match('/^N-\d{3}-\d{3}$/', $codeIn) && isset($_GET['photo']) && (string) $_GET['photo'] === '1') {
    $nifFile = '';
    $nifMime = 'image/jpeg';
    $nifLib = __DIR__ . '/includes/PfNifStore.php';
    if (is_file($nifLib)) {
        require_once $nifLib;
        if (class_exists('PfNifStore', false) && method_exists('PfNifStore', 'resolveFile')) {
            $got = PfNifStore::resolveFile($codeIn, 'photo');
            if (is_array($got) && !empty($got['path']) && is_file((string) $got['path'])) {
                $nifFile = (string) $got['path'];
                $maybeMime = (string) ($got['mime'] ?? '');
                if (strpos($maybeMime, 'image/') === 0) {
                    $nifMime = $maybeMime;
                }
            }
        }
    }
    if ($nifFile === '') {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Photo introuvable.');
    }
    header('Content-Type: ' . $nifMime);
    header('Content-Length: ' . (string) filesize($nifFile));
    header('Cache-Control: private, max-age=3600');
    readfile($nifFile);
    exit;
}
if ($prefix === 'TV' && isset($_GET['photo']) && (string) $_GET['photo'] === '1') {
    $tvFile = '';
    $tvLib = __DIR__ . '/includes/PfTombola.php';
    if (is_file($tvLib)) {
        require_once $tvLib;
        if (class_exists('PfTombola', false) && method_exists('PfTombola', 'photoPath')) {
            $resolved = PfTombola::photoPath($codeIn);
            if (is_string($resolved) && $resolved !== '' && is_file($resolved)) {
                $tvFile = $resolved;
            }
        }
    }
    if ($tvFile === '') {
        $tvShot = __DIR__ . '/generated/tombola/photos/' . $codeIn;
        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif'] as $tvExt) {
            if (is_file($tvShot . '.' . $tvExt)) {
                $tvFile = $tvShot . '.' . $tvExt;
                break;
            }
        }
    }
    if ($tvFile === '' && is_array($found)) {
        $storedShot = trim((string) ($found['photo_file'] ?? ''));
        if ($storedShot !== '') {
            $storedShot = str_replace('\\', '/', $storedShot);
            if (!preg_match('#^([a-z]:)?/#i', $storedShot) && strpos($storedShot, '/') !== 0) {
                $storedShot = __DIR__ . '/' . ltrim($storedShot, '/');
            }
            if (is_file($storedShot)) {
                $tvFile = $storedShot;
            } elseif (is_file(__DIR__ . '/generated/tombola/photos/' . basename($storedShot))) {
                $tvFile = __DIR__ . '/generated/tombola/photos/' . basename($storedShot);
            }
        }
    }
    if ($tvFile === '') {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Photo introuvable.');
    }
    $tvMime = 'image/jpeg';
    if (function_exists('mime_content_type')) {
        $detected = mime_content_type($tvFile);
        if (is_string($detected) && strpos($detected, 'image/') === 0) {
            $tvMime = $detected;
        }
    }
    header('Content-Type: ' . $tvMime);
    header('Content-Length: ' . (string) filesize($tvFile));
    header('Cache-Control: private, max-age=3600');
    readfile($tvFile);
    exit;
}
$tvReady = false;
$tvGreeting = '';
$tvRemain = 0;
$tvClock = '';
$tvPresenceOn = false;
if ($prefix === 'TV' && is_array($found)) {
    if (in_array(strtolower(trim((string) ($found['tv_bloc'] ?? ''))), array('refuse', 'supprime', 'refusé', 'supprimé'), true)) {
        $tvPresenceOn = false;
    } else {
        $tvFlag = $found['presence_ok'] ?? false;
        $tvPresenceOn = $tvFlag === true || $tvFlag === 1 || $tvFlag === '1' || $tvFlag === 'oui' || $tvFlag === 'true';
        if (!$tvPresenceOn) {
            $tvPresenceOn = in_array(strtolower(trim((string) ($found['tv_bloc'] ?? ''))), array('approuve', 'approuvé'), true);
        }
    }
}
if ($tvPresenceOn && is_array($found)) {
    $tvReady = true;
    $tvPlG = is_array($found['payload'] ?? null) ? $found['payload'] : array();
    $tvSex = strtolower(trim((string) ($tvPlG['sexe'] ?? $tvPlG['genre'] ?? '')));
    $tvSex = strtr($tvSex, array('é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e'));
    $tvCivil = '';
    if ($tvSex !== '' && ($tvSex[0] === 'f' || strpos($tvSex, 'fem') !== false)) {
        $tvCivil = 'Madame';
    } elseif ($tvSex !== '' && ($tvSex[0] === 'm' || $tvSex[0] === 'h' || strpos($tvSex, 'hom') !== false)) {
        $tvCivil = 'Monsieur';
    }
    $tvGreeting = 'Félicitations' . ($tvCivil !== '' ? ' ' . $tvCivil : '') . ', votre dossier est déjà validé et l’agence vous attend pour débuter vos démarches.';
    $tvStart = strtotime(trim((string) ($found['presence_at'] ?? $found['approuve_at'] ?? '')));
    if ($tvStart === false) {
        $tvStart = time();
    }
    $tvRemain = max(0, ($tvStart + (14 * 86400)) - time());
    $tvClock = intdiv($tvRemain, 86400)
        . ' : ' . sprintf('%02d', intdiv($tvRemain % 86400, 3600))
        . ' : ' . sprintf('%02d', intdiv($tvRemain % 3600, 60))
        . ' : ' . sprintf('%02d', $tvRemain % 60);
    if ($tvRemain <= 0) {
        $tvGreeting = 'Le délai de 14 jours est écoulé. Votre sélection n’est plus active. Pour recommencer, il faut participer à nouveau au jeu.';
    }
    $headline = 'Dossier validé';
    $tone = 'ok';
    $detail = $tvGreeting;
}
if ($prefix === 'TV' && is_array($found) && !$tvReady) {
    if (in_array($status, ['accepte', 'accepté', 'retenu', 'valide', 'validé', 'selectionne', 'sélectionné'], true)) {
        $headline = 'Sélectionné / Validé';
        $tone = 'ok';
        $detail = 'Votre dossier Tombola Visa a été retenu. Paisible Fly vous contacte par SMS et par e-mail.';
    } elseif (in_array($status, ['refuse', 'refusé', 'non_retenu', 'rejete', 'rejeté'], true)) {
        $headline = 'Non retenu';
        $tone = 'miss';
        $detail = 'Votre dossier Tombola Visa n’a pas été retenu pour cette édition.';
    } else {
        $headline = 'En cours d\'examen';
        $tone = 'wait';
        $detail = 'Votre dossier est en cours d’examen. Une réponse vous sera envoyée sous 24 h par SMS et par e-mail.';
    }
}
$hasResult = $codeIn !== '';
$jobRejected = $kind === 'job' && is_array($found) && pf_check_job_rejected($found);
$jobApproved = $kind === 'job' && is_array($found) && !$jobRejected && !empty($found['agent_valide']);
if (($jobApproved || $jobRejected) && isset($_GET['pdf'])) {
    pf_check_send_job_pdf($found, $codeIn);
}
$jobApprovedAt = '';
if ($jobApproved || $jobRejected) {
    $rawAt = $jobRejected
        ? trim((string) ($found['status_at'] ?? $found['reject_mail_at'] ?? ''))
        : trim((string) ($found['agent_valide_at'] ?? ''));
    if ($rawAt !== '') {
        try {
            $jobApprovedAt = (new DateTimeImmutable($rawAt))
                ->setTimezone(new DateTimeZone('Africa/Kinshasa'))
                ->format('d/m/Y H:i');
        } catch (Throwable $e) {
            $jobApprovedAt = $rawAt;
        }
    }
}
$jobName = '';
if ($kind === 'job' && is_array($found)) {
    $jobPl = is_array($found['payload'] ?? null) ? $found['payload'] : array();
    $jobName = trim((string) ($jobPl['nom_complet'] ?? $found['nom_complet'] ?? $nom));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?php echo pf_check_h($title); ?> — Paisible Fly</title>
<?php
$ogUrl = 'https://paisiblefly.com/checking' . ($codeIn !== '' ? ('?code=' . rawurlencode($codeIn)) : '');
$ogImg = 'https://paisiblefly.com/checking-icon.jpg';
$ogTitle = $codeIn !== '' ? ('Vérification ' . $codeIn . ' — Paisible Fly') : 'Vérification — Paisible Fly';
$ogDesc = 'Authentifiez votre document Paisible Fly. Saisissez votre code pour voir le statut de votre dossier.';
?>
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="Paisible Fly">
  <meta property="og:title" content="<?php echo pf_check_h($ogTitle); ?>">
  <meta property="og:description" content="<?php echo pf_check_h($ogDesc); ?>">
  <meta property="og:url" content="<?php echo pf_check_h($ogUrl); ?>">
  <meta property="og:image" content="<?php echo pf_check_h($ogImg); ?>">
  <meta property="og:image:secure_url" content="<?php echo pf_check_h($ogImg); ?>">
  <meta property="og:image:type" content="image/jpeg">
  <meta property="og:image:width" content="1024">
  <meta property="og:image:height" content="1024">
  <meta property="og:image:alt" content="Vérification Paisible Fly">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?php echo pf_check_h($ogTitle); ?>">
  <meta name="twitter:description" content="<?php echo pf_check_h($ogDesc); ?>">
  <meta name="twitter:image" content="<?php echo pf_check_h($ogImg); ?>">
  <link rel="image_src" href="<?php echo pf_check_h($ogImg); ?>">
  <script>
  if (window.top !== window.self) {
    try { window.top.location.replace(window.location.href); } catch (e) {}
  }
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root {
      --blue:#1d4ed8; --blue-deep:#1e3a8a; --glow:#60a5fa;
      --fire:#ff7a18; --gold:#ffd36a;
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; min-height: 100%; -webkit-text-size-adjust: 100%; }
    body {
      font-family: "Plus Jakarta Sans", "Segoe UI", Arial, sans-serif;
      color: #0f2744;
      background: #071428;
      overflow-x: hidden;
    }
    #pf-bg-video {
      position: fixed; inset: 0; width: 100%; height: 100%;
      object-fit: cover; z-index: 0; pointer-events: none;
      background: #071428;
    }
    body::before, body::after {
      content: ""; position: fixed; inset: 0; pointer-events: none; z-index: 1;
    }
    body::before {
      background:
        linear-gradient(180deg, rgba(7,20,40,.38) 0%, rgba(7,20,40,.55) 100%),
        radial-gradient(520px 380px at 50% 12%, rgba(37,99,235,.35), transparent 62%),
        radial-gradient(420px 300px at 12% 88%, rgba(255,122,24,.22), transparent 70%),
        radial-gradient(380px 260px at 90% 80%, rgba(255,211,106,.18), transparent 68%);
      animation: sky 8s ease-in-out infinite alternate;
    }
    body::after {
      background: radial-gradient(circle at 50% 18%, rgba(255,255,255,.12), transparent 46%);
    }
    @keyframes sky {
      from { filter: hue-rotate(0deg) saturate(1); }
      to { filter: hue-rotate(12deg) saturate(1.15); }
    }
    .wrap {
      position: relative; z-index: 2;
      min-height: 100vh; min-height: 100dvh; display: flex; flex-direction: column;
      align-items: center; justify-content: center;
      padding: max(48px, env(safe-area-inset-top, 0px)) 16px max(28px, env(safe-area-inset-bottom, 0px));
    }
    .card {
      width: min(560px, 100%);
      background: rgba(255,255,255,.92);
      backdrop-filter: blur(16px);
      border-radius: 36px;
      padding: 52px 28px 28px;
      text-align: center;
      box-shadow:
        0 0 0 1px rgba(255,255,255,.45),
        0 28px 80px rgba(8,22,44,.28),
        0 0 90px rgba(96,165,250,.35),
        0 0 48px rgba(255,122,24,.18);
      animation: cardIn .7s cubic-bezier(.2,.8,.2,1);
    }
    @keyframes cardIn {
      from { opacity: 0; transform: translateY(18px) scale(.98); }
      to { opacity: 1; transform: none; }
    }
    .shield-wrap {
      position: absolute; left: 50%; top: 0; transform: translate(-50%, -52%);
      width: 86px; height: 86px;
    }
    .card { position: relative; }
    .shield-fire, .shield-blue {
      position: absolute; inset: -18px; border-radius: 50%; pointer-events: none;
    }
    .shield-blue {
      background: radial-gradient(circle, rgba(59,130,246,.55), transparent 68%);
      animation: pulse 2.2s ease-in-out infinite;
    }
    .shield-fire {
      background: radial-gradient(circle, rgba(255,122,24,.45), rgba(255,211,106,.12) 46%, transparent 70%);
      animation: burn 1.6s ease-in-out infinite alternate;
    }
    @keyframes pulse {
      0%, 100% { transform: scale(.9); opacity: .7; }
      50% { transform: scale(1.18); opacity: 1; }
    }
    @keyframes burn {
      from { transform: scale(.95) rotate(-6deg); filter: brightness(1); }
      to { transform: scale(1.12) rotate(6deg); filter: brightness(1.25); }
    }
    .shield {
      position: relative; z-index: 2; width: 86px; height: 86px; display: block;
      filter: drop-shadow(0 10px 18px rgba(29,78,216,.35));
    }
    .badge {
      display: inline-block; margin: 8px 0 16px;
      background: linear-gradient(180deg, #2563eb, #1e3a8a);
      color: #fff; font-weight: 800; letter-spacing: .16em;
      font-size: 1.15rem; padding: .72rem 1.8rem; border-radius: 999px;
      box-shadow: 0 10px 24px rgba(29,78,216,.35);
      animation: badgeGlow 2.4s ease-in-out infinite;
    }
    @keyframes badgeGlow {
      0%, 100% { box-shadow: 0 10px 24px rgba(29,78,216,.35), 0 0 0 0 rgba(255,122,24,0); }
      50% { box-shadow: 0 14px 32px rgba(29,78,216,.5), 0 0 28px rgba(255,211,106,.45); }
    }
    .lead {
      margin: 0 auto 22px; max-width: 420px;
      font-size: 1.02rem; font-weight: 650; line-height: 1.45; color: #123056;
    }
    .lead b { color: #1d4ed8; font-weight: 800; letter-spacing: .04em; }
    .row {
      display: flex; gap: 10px; align-items: stretch;
      background: #fff; border: 1.5px solid #dbe7f6; border-radius: 999px;
      padding: 6px 6px 6px 16px;
      box-shadow: inset 0 1px 0 #fff, 0 8px 22px rgba(15,40,80,.06);
    }
    .row:focus-within {
      border-color: #2563eb;
      box-shadow: 0 0 0 4px rgba(37,99,235,.12), 0 8px 22px rgba(15,40,80,.08);
    }
    .ico { width: 22px; opacity: .45; flex: 0 0 22px; align-self: center; }
    .row input {
      flex: 1; border: 0; outline: 0; background: transparent;
      font: inherit; font-weight: 650; font-size: .98rem; color: #0f2744;
      min-width: 0; letter-spacing: .04em;
    }
    .row input::placeholder { color: #94a3b8; font-style: italic; letter-spacing: 0; font-weight: 500; }
    .go {
      appearance: none; border: 0; cursor: pointer; color: #fff; font-weight: 800;
      font-size: .95rem; padding: .78rem 1.15rem; border-radius: 999px;
      display: inline-flex; align-items: center; gap: 8px;
      background: linear-gradient(180deg, #3b82f6, #1d4ed8);
      box-shadow: 0 8px 18px rgba(29,78,216,.32);
      white-space: nowrap;
    }
    .go:hover { filter: brightness(1.06); }
    .go svg { width: 16px; height: 16px; }
    #pf-load {
      position: fixed; inset: 0; z-index: 40; display: none;
      align-items: center; justify-content: center; flex-direction: column; gap: 12px;
      background: rgba(7,20,40,.45); backdrop-filter: blur(10px);
      color: #fff; font-weight: 800;
    }
    #pf-load.is-on { display: flex; }
    .orb {
      width: 64px; height: 64px; border-radius: 50%;
      background:
        conic-gradient(from 0deg, #1d4ed8, #60a5fa, #ffd36a, #ff7a18, #1d4ed8);
      animation: spin 1s linear infinite;
      mask: radial-gradient(circle 22px at 50% 50%, transparent 98%, #000 100%);
      -webkit-mask: radial-gradient(circle 22px at 50% 50%, transparent 98%, #000 100%);
      filter: drop-shadow(0 0 12px rgba(255,122,24,.45));
    }
    @keyframes spin { to { transform: rotate(1turn); } }
    .result {
      width: min(560px, 100%); margin-top: 22px;
      background: rgba(255,255,255,.94); backdrop-filter: blur(16px);
      border-radius: 28px; padding: 22px 22px 20px; text-align: left;
      box-shadow: 0 18px 50px rgba(8,22,44,.22), 0 0 40px rgba(96,165,250,.2);
      display: none;
    }
    .result.is-on { display: block; animation: cardIn .55s ease both; }
    .card.is-away { display: none; }
    .result { position: relative; padding-top: 48px; }
    .result-close {
      position: absolute; top: 12px; right: 12px;
      appearance: none; border: 0; cursor: pointer;
      width: 36px; height: 36px; border-radius: 50%;
      background: #0b3d6e; color: #fff; font-size: 1.2rem; font-weight: 800;
      line-height: 1; display: grid; place-items: center;
      box-shadow: 0 8px 18px rgba(11,61,110,.25);
    }
    .result-close:hover { filter: brightness(1.08); }
    body.is-scan .result-close { display: none !important; pointer-events: none !important; }
    .result h2 { margin: 0 0 8px; font-size: 1.2rem; color: #1e3a8a; }
    .code {
      display: inline-block; margin: 4px 0 12px; padding: .4rem .8rem;
      border-radius: 12px; font-weight: 800; letter-spacing: .1em;
      background: #eff6ff; color: #1d4ed8;
    }
    .box { padding: 12px 14px; border-radius: 14px; line-height: 1.5; font-weight: 650; }
    .tone-ok { background: #ecfdf5; color: #065f46; }
    .tone-wait { background: #eff6ff; color: #1e3a8a; }
    .tone-miss { background: #fef2f2; color: #991b1b; }
    .badge-ok { display:inline-flex; align-items:center; gap:6px; border-radius:999px; padding:6px 12px; font-size:12px; font-weight:800; letter-spacing:.04em; text-transform:uppercase; background:#d1fae5; color:#065f46; }
    .code-hero { background:linear-gradient(145deg,#fffbeb,#fef3c7); border:1px solid #fcd34d; border-radius:16px; padding:16px; margin:12px 0; text-align:center; }
    .code-hero .lbl { font-size:11px; font-weight:800; letter-spacing:1px; text-transform:uppercase; color:#92400e; }
    .code-hero .val { margin-top:6px; font-size:1.35rem; font-weight:800; color:#0b3d6e; letter-spacing:1px; word-break:break-all; }
    .rdv-rows { background:#f8fafc; border:1px solid #e2e8f0; border-radius:14px; padding:4px 0; margin-top:8px; }
    .rdv-rows .kv { display:flex; justify-content:space-between; gap:12px; padding:10px 16px; border-bottom:1px solid #e2e8f0; font-size:14px; align-items:center; }
    .rdv-rows .kv:last-child { border-bottom:0; }
    .rdv-rows .kv span { color:#64748b; font-weight:600; }
    .rdv-rows .kv strong { color:#0b3d6e; text-align:right; }
    .rdv-rows .kv strong .st-pill { color:#fff !important; }
    .pro-rows { background:linear-gradient(180deg,#ffffff,#f4f8ff); border:1px solid #d6e4f7; box-shadow:inset 0 1px 0 #fff; }
    .pro-rows .kv { padding:12px 16px; }
    .mono-mask { font-variant-numeric:tabular-nums; letter-spacing:.04em; font-weight:800; color:#0f172a !important; }
    .dest-cell { display:inline-flex; align-items:center; justify-content:flex-end; gap:8px; flex-wrap:wrap; }
    .flag { width:28px; height:21px; object-fit:cover; border-radius:4px; box-shadow:0 2px 8px rgba(15,40,80,.22); border:1px solid rgba(15,40,80,.12); flex:0 0 auto; }
    .st-pill { display:inline-flex; align-items:center; justify-content:center; min-width:96px; padding:7px 16px; border-radius:999px; font-size:12px; font-weight:800; letter-spacing:.04em; color:#fff; border:1px solid rgba(255,255,255,.45); text-shadow:0 1px 0 rgba(0,0,0,.18); }
    .pill-new { background:linear-gradient(135deg,#22d3ee,#2563eb); box-shadow:0 8px 22px rgba(37,99,235,.45); }
    .pill-progress { background:linear-gradient(135deg,#fbbf24,#f97316); box-shadow:0 8px 22px rgba(249,115,22,.45); }
    .pill-ok { background:linear-gradient(135deg,#4ade80,#16a34a 40%,#15803d); box-shadow:0 10px 24px rgba(34,197,94,.55), 0 0 18px rgba(74,222,128,.45); }
    .pill-cert { background:linear-gradient(135deg,#38bdf8,#22d3ee 35%,#0ea5e9); box-shadow:0 10px 24px rgba(14,165,233,.55), 0 0 18px rgba(56,189,248,.5); }
    .pill-no { background:linear-gradient(135deg,#fb7185,#e11d48); box-shadow:0 8px 22px rgba(225,29,72,.45); }
    .pill-wait { background:linear-gradient(135deg,#c084fc,#7c3aed); box-shadow:0 8px 22px rgba(124,58,237,.45); }
    .pill-done { background:linear-gradient(135deg,#60a5fa,#2563eb); box-shadow:0 8px 22px rgba(37,99,235,.45); }
    .pill-other { background:linear-gradient(135deg,#f472b6,#db2777); box-shadow:0 8px 22px rgba(219,39,119,.45); color:#fff !important; }
    .pill-chrono { background:linear-gradient(135deg,#fde047,#f97316 55%,#ea580c); white-space:normal; text-align:center; max-width:240px; line-height:1.35; color:#1c1917 !important; text-shadow:none; box-shadow:0 10px 24px rgba(234,88,12,.5); }
    .pill-epuise { background:linear-gradient(135deg,#fb7185,#ef4444 40%,#7c3aed); box-shadow:0 10px 26px rgba(239,68,68,.5), 0 0 20px rgba(124,58,237,.4); }
    .kv-status strong, .kv-cert strong, .kv-uncert strong, .kv-chrono strong, .kv-chrono-end strong { display:flex; justify-content:flex-end; }
    .status-box { margin-top:14px; border-radius:14px; padding:14px 16px; border:1.5px solid transparent; display:flex; gap:12px; align-items:flex-start; }
    .status-box .st-ico { width:38px; height:38px; border-radius:11px; display:flex; align-items:center; justify-content:center; flex-shrink:0; color:#fff; font-weight:800; }
    .st-title { font-size:11px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; margin-bottom:4px; opacity:.85; }
    .st-text { font-size:14px; font-weight:700; line-height:1.45; }
    .st-noshow { background:#fff1f2; border-color:#fecdd3; color:#9f1239; } .st-noshow .st-ico { background:linear-gradient(135deg,#e11d48,#be123c); }
    .st-validated { background:#ecfdf5; border-color:#a7f3d0; color:#065f46; } .st-validated .st-ico { background:linear-gradient(135deg,#059669,#047857); }
    .st-cancelled { background:#fef2f2; border-color:#fecaca; color:#991b1b; } .st-cancelled .st-ico { background:linear-gradient(135deg,#dc2626,#991b1b); }
    .st-upcoming { background:#eff6ff; border-color:#bfdbfe; color:#1e40af; } .st-upcoming .st-ico { background:linear-gradient(135deg,#2563eb,#1d4ed8); }
    .st-today { background:#fff7ed; border-color:#fdba74; color:#9a3412; } .st-today .st-ico { background:linear-gradient(135deg,#f57c00,#e65100); }
    .st-new { background:#f5f3ff; border-color:#c4b5fd; color:#5b21b6; } .st-new .st-ico { background:linear-gradient(135deg,#7c3aed,#5b21b6); }
    .st-rescheduled { background:#fffbeb; border-color:#fcd34d; color:#92400e; } .st-rescheduled .st-ico { background:linear-gradient(135deg,#f59e0b,#d97706); }
    .btn-pdf { display:block; text-align:center; margin-top:12px; text-decoration:none; color:#fff; font-weight:800; padding:12px 16px; border-radius:12px; background:linear-gradient(135deg,#b91c1c,#7f1d1d); }
    .addr { margin-top:16px; background:#fff7ed; border:1.5px solid #fb923c; border-radius:14px; padding:14px 16px; text-align:center; }
    .addr strong { display:block; color:#e65100; font-size:13px; margin-bottom:4px; }
    .addr p { margin:0; color:#0b3d6e; font-weight:700; font-size:14px; line-height:1.45; }
    @media (max-width: 560px) {
      .wrap {
        justify-content: center;
        padding: max(36px, env(safe-area-inset-top, 0px)) 10px max(28px, env(safe-area-inset-bottom, 0px));
      }
      .card, .result { width: 100%; max-width: 100%; border-radius: 22px; }
      .card { padding: 50px 14px 18px; }
      .result { margin-top: 12px; padding: 46px 12px 16px; }
      .result-close { top: 8px; right: 8px; width: 42px; height: 42px; }
      .shield-wrap, .shield { width: 70px; height: 70px; }
      .badge { font-size: .9rem; padding: .55rem 1.15rem; letter-spacing: .1em; }
      .lead { font-size: .9rem; margin-bottom: 14px; }
      .row { flex-wrap: wrap; border-radius: 18px; padding: 8px; gap: 8px; }
      .row input { font-size: 16px; min-height: 42px; }
      .go { width: 100%; justify-content: center; min-height: 46px; }
      .code-hero { padding: 12px 10px; margin: 10px 0 12px; border-radius: 14px; }
      .code-hero .val { font-size: 1.12rem; letter-spacing: .03em; }
      .rdv-rows { border-radius: 12px; overflow: hidden; }
      .rdv-rows .kv {
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
        padding: 12px;
      }
      .rdv-rows .kv span { font-size: 12px; }
      .rdv-rows .kv strong {
        width: 100%;
        text-align: left;
        word-break: break-word;
        overflow-wrap: anywhere;
      }
      .dest-cell { justify-content: flex-start; }
      .kv-status strong, .kv-cert strong, .kv-uncert strong, .kv-chrono strong, .kv-chrono-end strong { justify-content: flex-start; }
      .st-pill { max-width: 100%; min-width: 0; white-space: normal; padding: 8px 14px; }
      .pill-chrono { max-width: 100%; }
      .mono-mask { word-break: break-all; letter-spacing: .02em; font-size: 13px; }
      .box { font-size: 13px; }
      .btn-pdf { padding: 14px 12px; }
      .addr { padding: 12px; }
      .flag { width: 28px; height: 21px; }
    }
    .oe-card{animation:oeIn .55s ease both}
    @keyframes oeIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}
    .oe-badge{display:inline-flex;align-items:center;border-radius:999px;padding:.4rem .8rem;font-size:.75rem;font-weight:800;letter-spacing:.04em}
    .oe-badge.is-ok{background:#d1fae5;color:#047857}
    .oe-badge.is-no{background:#ffe4e6;color:#be123c}
    .oe-badge.is-wait{background:#fef3c7;color:#92400e}
    .oe-code{display:flex;align-items:center;justify-content:space-between;gap:.6rem;margin:.85rem 0 .35rem}
    .oe-code strong{font-size:1.35rem;letter-spacing:.04em;color:#0b3d6e}
    .oe-copy{border:0;background:#eff6ff;color:#1d4ed8;border-radius:.7rem;padding:.4rem .7rem;font:inherit;font-weight:800;cursor:pointer;transition:transform .2s ease,background .2s ease}
    .oe-copy:hover{transform:translateY(-1px);background:#dbeafe}
    .oe-list{margin:.4rem 0 0;background:#fff;border-radius:1rem;padding:.15rem 1rem;box-shadow:0 12px 28px rgba(15,23,42,.08)}
    .oe-list div{display:flex;justify-content:space-between;gap:.8rem;padding:.72rem 0;border-bottom:1px solid #e2e8f0}
    .oe-list div:last-child{border-bottom:0}
    .oe-list span{color:#64748b;font-size:.8rem;font-weight:700}
    .oe-list b{color:#0f172a;text-align:right}
    .oe-btn{display:flex;align-items:center;justify-content:center;width:100%;margin-top:1rem;border-radius:.95rem;padding:.85rem 1rem;font-weight:800;text-decoration:none;color:#fff;background:linear-gradient(135deg,#059669,#047857);box-shadow:0 10px 22px rgba(5,150,105,.28);transition:transform .2s ease,box-shadow .2s ease}
    .oe-btn:hover{transform:translateY(-2px);box-shadow:0 14px 26px rgba(5,150,105,.38)}
    .oe-btn.is-no{background:linear-gradient(135deg,#e11d48,#be123c);box-shadow:0 10px 22px rgba(225,29,72,.28)}
    .oe-btn.is-no:hover{box-shadow:0 14px 26px rgba(225,29,72,.38)}
    .oe-wait{margin-top:.8rem;background:#fffbeb;border:1px solid #fcd34d;color:#78350f;border-radius:1rem;padding:1rem 1.05rem;line-height:1.5}
    .result.is-nif{width:min(680px,100%);padding:18px 18px 0;overflow:hidden;background:linear-gradient(180deg,#f8fbff 0%,#fff 42%,#fff 100%)}
    .nif-pro{position:relative}
    .nif-top{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding-right:42px}
    .nif-auth{display:inline-flex;align-items:center;gap:6px;background:#d1fae5;color:#047857;border-radius:999px;padding:7px 12px;font-size:12px;font-weight:800;letter-spacing:.04em;text-transform:uppercase}
    .nif-auth svg,.nif-okline svg{width:16px;height:16px}
    .nif-sep{width:1px;height:18px;background:#dbe3ef}
    .nif-okline{display:inline-flex;align-items:center;gap:6px;color:#1e3a8a;font-weight:700;font-size:.92rem}
    .nif-okline svg{color:#2563eb}
    .nif-plane{position:absolute;top:36px;right:8px;width:118px;height:48px;opacity:.9;pointer-events:none}
    .nif-banner-wrap{margin:22px 0 14px;position:relative}
    .nif-tab{position:relative;z-index:1;display:table;margin:0 auto -12px;background:linear-gradient(180deg,#1d4ed8,#1e40af);color:#fff;font-size:12px;font-weight:800;letter-spacing:.14em;padding:6px 28px 14px;border-radius:12px 12px 0 0}
    .nif-banner{display:flex;align-items:center;gap:16px;background:linear-gradient(90deg,#1d4ed8,#2563eb 45%,#1e3a8a);color:#fff;border-radius:18px;padding:16px 22px;box-shadow:0 10px 24px rgba(29,78,216,.28)}
    .nif-idico{width:54px;height:42px;border-radius:10px;background:#fff;display:grid;place-items:center;flex:0 0 54px}
    .nif-idico svg{width:28px;height:28px}
    .nif-banner strong{font-size:2rem;letter-spacing:.04em;font-weight:800}
    .nif-rows{background:#fff;border:1px solid #e6eef8;border-radius:18px;overflow:hidden;box-shadow:0 8px 24px rgba(15,23,42,.04)}
    .nif-row{display:grid;grid-template-columns:28px 140px 1fr;gap:10px;align-items:center;padding:13px 16px;border-bottom:1px solid #eef3f9}
    .nif-row:last-child{border-bottom:0}
    .nif-ico{color:#64748b;display:grid;place-items:center}
    .nif-ico svg{width:20px;height:20px}
    .nif-lab{color:#64748b;font-weight:700}
    .nif-row strong{text-align:right;color:#0f2744;font-weight:800}
    .nif-name{display:flex;flex-wrap:wrap;justify-content:flex-end;column-gap:1.15em;row-gap:4px}
    .nif-pill{justify-self:end;display:inline-flex;align-items:center;gap:6px;background:#22c55e;color:#fff!important;border-radius:999px;padding:6px 12px;font-size:.86rem}
    .nif-pill:before{content:"";width:14px;height:14px;border-radius:50%;background:#fff;box-shadow:inset 0 0 0 4px #22c55e}
    .nif-pill.is-wait{background:#f97316}
    .nif-pill.is-wait:before{box-shadow:inset 0 0 0 4px #f97316}
    .nif-pill.is-no{background:#e11d48}
    .nif-pill.is-no:before{box-shadow:inset 0 0 0 4px #e11d48}
    .nif-end{border:0;border-radius:999px;padding:12px 22px;background:linear-gradient(180deg,#2563eb,#1e3a8a);color:#fff;font:inherit;font-weight:800;cursor:pointer;white-space:nowrap}
    .nif-foot{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:14px 0 18px;flex-wrap:wrap}
    .nif-note{display:flex;align-items:center;gap:12px;flex:1;min-width:240px;background:linear-gradient(180deg,#ecfdf5,#f0fdf4);border:1px solid #bbf7d0;border-radius:16px;padding:12px 14px}
    .nif-shield{width:42px;height:42px;border-radius:12px;background:#dcfce7;color:#16a34a;display:grid;place-items:center;flex:0 0 42px}
    .nif-shield svg{width:24px;height:24px}
    .nif-note strong{display:block;color:#166534;font-size:.95rem}
    .nif-note span{display:block;color:#3f6212;font-size:.82rem;margin-top:2px}
    .result.is-nif .result-close{top:14px;right:14px;z-index:4}
    .nif-pro:after{content:"";display:block;height:28px;margin:0 -18px;background:radial-gradient(120% 80% at 50% -20%,transparent 58%,#1d4ed8 59% 72%,#f5c542 73% 78%,#1e3a8a 79%)}
    @media (max-width:640px){
      .result.is-nif{padding:14px 12px 0}
      .nif-plane{display:none}
      .nif-top{padding-right:46px}
      .nif-sep{display:none}
      .nif-okline{width:100%;font-size:.82rem}
      .nif-banner{padding:12px 14px;gap:10px}
      .nif-banner strong{font-size:1.25rem;letter-spacing:.02em}
      .nif-idico{width:42px;height:36px;flex-basis:42px}
      .nif-row{grid-template-columns:22px minmax(0,1fr);align-items:start;padding:12px}
      .nif-lab,.nif-row strong,.nif-pill{grid-column:2}
      .nif-row strong{text-align:left}
      .nif-name{justify-content:flex-start}
      .nif-pill{justify-self:start}
      .nif-foot{margin:12px 0}
      .nif-note{min-width:0;width:100%}
      .nif-pro:after{margin:0 -12px}
    }
    .result.is-visa{width:min(680px,100%);padding:clamp(12px,3vw,18px) clamp(12px,3vw,18px) 0;overflow:hidden;background:linear-gradient(180deg,#f3f8ff 0%,#fff 38%)}
    .result.is-visa .result-close{top:clamp(10px,2.5vw,14px);right:clamp(10px,2.5vw,14px);z-index:4}
    .visa-pro{display:flex;flex-direction:column;gap:clamp(10px,2.6vw,16px);position:relative}
    .visa-auth{display:inline-flex;align-items:center;gap:6px;align-self:flex-start;background:#d1fae5;color:#047857;border-radius:999px;padding:7px 12px;font-size:clamp(11px,2.8vw,12px);font-weight:800;letter-spacing:.04em;text-transform:uppercase}
    .visa-auth svg{width:16px;height:16px}
    .visa-banner{display:flex;align-items:center;gap:clamp(10px,3vw,18px);background:linear-gradient(100deg,#1d4ed8 0%,#2563eb 55%,#1e40af 100%);color:#fff;border-radius:clamp(16px,3vw,22px);padding:clamp(12px,3vw,18px) clamp(14px,3.5vw,22px);box-shadow:0 12px 26px rgba(29,78,216,.28);min-width:0}
    .visa-book{width:clamp(52px,14vw,68px);height:clamp(64px,16vw,82px);flex:0 0 auto;border-radius:8px;background:#0b2a6b;border:2px solid #f5c542;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;color:#f5c542}
    .visa-book svg{width:58%;height:auto}
    .visa-book b{font-size:8px;letter-spacing:.08em}
    .visa-code{min-width:0;display:flex;flex-direction:column;gap:2px}
    .visa-code span{font-size:clamp(12px,3vw,15px);font-weight:800;letter-spacing:.16em}
    .visa-code strong{font-size:clamp(1.35rem,6.2vw,2.15rem);letter-spacing:.03em;line-height:1.05;overflow-wrap:anywhere}
    .visa-rows{background:#fff;border:1px solid #e6eef8;border-radius:clamp(14px,3vw,18px);overflow:hidden}
    .visa-row{display:grid;grid-template-columns:clamp(22px,6vw,28px) minmax(5.2rem,32%) minmax(0,1fr);gap:clamp(6px,2vw,12px);align-items:center;padding:clamp(10px,2.4vw,14px) clamp(10px,2.6vw,16px);border-bottom:1px solid #eef3f9}
    .visa-row:last-child{border-bottom:0}
    .visa-ico{color:#334155;display:grid;place-items:center}
    .visa-ico svg{width:20px;height:20px}
    .visa-lab{color:#64748b;font-weight:700;font-size:clamp(.86rem,3.2vw,.98rem)}
    .visa-row strong{text-align:right;color:#0f2744;font-weight:800;min-width:0;overflow-wrap:anywhere;font-size:clamp(.86rem,3.2vw,1rem)}
    .visa-dest{display:inline-flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap}
    .visa-pill{justify-self:end;display:inline-flex;align-items:center;border-radius:999px;padding:6px 14px;color:#fff!important;font-size:clamp(.78rem,3vw,.9rem);background:#f97316}
    .visa-pill.is-ok{background:#16a34a}
    .visa-pill.is-no{background:#e11d48}
    .visa-note{display:flex;align-items:center;gap:clamp(8px,2vw,12px);background:linear-gradient(180deg,#ecfdf5,#f0fdf4);border:1px solid #bbf7d0;border-radius:16px;padding:clamp(10px,2.4vw,14px);margin-bottom:clamp(12px,3vw,18px)}
    .visa-shield{width:42px;height:42px;border-radius:12px;background:#dcfce7;color:#16a34a;display:grid;place-items:center;flex:0 0 42px}
    .visa-shield svg{width:24px;height:24px}
    .visa-note strong{color:#166534;font-size:clamp(.86rem,3.2vw,.98rem)}
    .visa-pro:after{content:"";display:block;height:26px;margin:0 calc(clamp(12px,3vw,18px) * -1);background:radial-gradient(120% 80% at 50% -30%,transparent 60%,#1d4ed8 61%)}
    @media (max-width:480px){
      .visa-row{grid-template-columns:22px minmax(0,1fr)}
      .visa-lab,.visa-row strong,.visa-pill{grid-column:2}
      .visa-row strong{text-align:left}
      .visa-dest{justify-content:flex-start}
      .visa-pill{justify-self:start}
    }
    .result.is-bourse{width:min(680px,100%);padding:clamp(12px,3vw,18px) clamp(12px,3vw,18px) 0;overflow:hidden;background:linear-gradient(180deg,#f4f8ff 0%,#fff 36%)}
    .result.is-bourse .result-close{top:clamp(10px,2.5vw,14px);right:clamp(10px,2.5vw,14px);z-index:4}
    .bourse-pro{display:flex;flex-direction:column;gap:clamp(10px,2.6vw,16px);position:relative}
    .bourse-top{display:flex;align-items:center;gap:clamp(8px,2vw,12px);flex-wrap:wrap;padding-right:46px;min-width:0}
    .bourse-auth{display:inline-flex;align-items:center;gap:6px;background:#d1fae5;color:#047857;border-radius:999px;padding:7px 12px;font-size:clamp(11px,2.8vw,12px);font-weight:800;letter-spacing:.04em;text-transform:uppercase}
    .bourse-auth svg{width:16px;height:16px}
    .bourse-sep{width:1px;height:18px;background:#dbe3ef}
    .bourse-fly{display:inline-flex;align-items:center;gap:6px;color:#1e3a8a;font-weight:700;font-size:clamp(.78rem,3vw,.92rem);min-width:0}
    .bourse-fly svg{width:18px;height:18px;flex:0 0 18px;color:#2563eb}
    .bourse-banner{display:flex;align-items:center;gap:clamp(10px,3vw,16px);background:linear-gradient(100deg,#1d4ed8 0%,#2563eb 48%,#1e40af 100%);color:#fff;border-radius:clamp(16px,3vw,22px);padding:clamp(12px,3vw,16px) clamp(14px,3.5vw,22px);box-shadow:0 12px 26px rgba(29,78,216,.28);min-width:0}
    .bourse-ticket{width:clamp(46px,12vw,58px);height:clamp(36px,10vw,44px);flex:0 0 auto;border-radius:10px;background:rgba(255,255,255,.16);display:grid;place-items:center}
    .bourse-ticket svg{width:70%;height:auto}
    .bourse-code{min-width:0;display:flex;flex-direction:column;gap:2px}
    .bourse-code span{font-size:clamp(12px,3vw,15px);font-weight:800;letter-spacing:.16em}
    .bourse-code strong{font-size:clamp(1.35rem,6.2vw,2.15rem);letter-spacing:.03em;line-height:1.05;overflow-wrap:anywhere}
    .bourse-rows{background:#fff;border:1px solid #e6eef8;border-radius:clamp(14px,3vw,18px);overflow:hidden}
    .bourse-row{display:grid;grid-template-columns:clamp(22px,6vw,28px) minmax(5.2rem,32%) minmax(0,1fr);gap:clamp(6px,2vw,12px);align-items:center;padding:clamp(10px,2.4vw,14px) clamp(10px,2.6vw,16px);border-bottom:1px solid #eef3f9}
    .bourse-row:last-child{border-bottom:0}
    .bourse-ico{color:#334155;display:grid;place-items:center}
    .bourse-ico svg{width:20px;height:20px}
    .bourse-lab{color:#64748b;font-weight:700;font-size:clamp(.86rem,3.2vw,.98rem)}
    .bourse-row strong{text-align:right;color:#0f2744;font-weight:800;min-width:0;overflow-wrap:anywhere;font-size:clamp(.86rem,3.2vw,1rem)}
    .bourse-pill{justify-self:end;display:inline-flex;align-items:center;justify-content:center;gap:6px;max-width:100%;border-radius:999px;padding:6px 12px;color:#fff!important;font-size:clamp(.76rem,2.8vw,.88rem);line-height:1.3;text-align:center;white-space:normal}
    .bourse-pill svg{width:14px;height:14px;flex:0 0 14px}
    .bourse-pill.is-ok{background:#16a34a}
    .bourse-pill.is-no{background:#e11d48}
    .bourse-pill.is-wait{background:#f97316}
    .bourse-pill.is-cert{background:#2563eb}
    .bourse-pill.is-uncert{background:#64748b}
    .bourse-pill.is-run{background:#7c3aed}
    .bourse-pill.is-end{background:#7c3aed}
    .bourse-note{display:flex;align-items:center;gap:clamp(8px,2vw,12px);background:linear-gradient(180deg,#ecfdf5,#f0fdf4);border:1px solid #bbf7d0;border-radius:16px;padding:clamp(10px,2.4vw,14px);margin-bottom:clamp(12px,3vw,18px)}
    .bourse-shield{width:42px;height:42px;border-radius:12px;background:#dcfce7;color:#16a34a;display:grid;place-items:center;flex:0 0 42px}
    .bourse-shield svg{width:24px;height:24px}
    .bourse-note strong{display:block;color:#166534;font-size:clamp(.86rem,3.2vw,.98rem)}
    .bourse-note span{display:block;color:#3f6212;font-size:clamp(.78rem,2.8vw,.86rem);font-style:italic;margin-top:2px}
    .bourse-pro:after{content:"";display:block;height:26px;margin:0 calc(clamp(12px,3vw,18px) * -1);background:radial-gradient(120% 80% at 50% -30%,transparent 58%,#1d4ed8 59% 72%,#f5c542 73% 78%,#1e3a8a 79%)}
    .tv-hello{margin:14px 0 0;background:#f0fdf4;border:1px solid #86efac;border-radius:16px;padding:16px 18px;color:#14532d;font-weight:750;line-height:1.5;text-align:center;font-size:clamp(.95rem,3.4vw,1.05rem)}
    .tv-hello.is-end{background:#fff7ed;border-color:#fdba74;color:#9a3412}
    .tv-clock{margin-top:14px;background:#0b3d6e;color:#fff;border-radius:16px;padding:16px 12px 14px;text-align:center;box-shadow:0 12px 26px rgba(11,61,110,.22)}
    .tv-clock b{display:block;font-size:clamp(1.45rem,6vw,2rem);letter-spacing:.06em;font-variant-numeric:tabular-nums;font-weight:800}
    .tv-clock span{display:block;margin-top:6px;font-size:.72rem;letter-spacing:.12em;text-transform:uppercase;color:#dbe7f5;font-weight:700}
    @media (max-width:480px){
      .bourse-sep{display:none}
      .bourse-fly{width:100%}
      .bourse-row{grid-template-columns:22px minmax(0,1fr)}
      .bourse-lab,.bourse-row strong,.bourse-pill{grid-column:2}
      .bourse-row strong{text-align:left}
      .bourse-pill{justify-self:start}
    }
  </style>
</head>
<body<?php echo $fromScan ? ' class="is-scan"' : ''; ?>>
  <video id="pf-bg-video" autoplay muted loop playsinline>
    <source src="https://paisiblefly.com/checking.mp4" type="video/mp4">
  </video>
  <div class="wrap">
    <form class="card<?php echo $hasResult ? ' is-away' : ''; ?>" method="get" action="/checking" id="check-form">
      <input type="hidden" name="src" value="form">
      <div class="shield-wrap" aria-hidden="true">
        <span class="shield-fire"></span>
        <span class="shield-blue"></span>
        <svg class="shield" viewBox="0 0 86 86">
          <defs>
            <linearGradient id="sg" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0" stop-color="#60a5fa"/>
              <stop offset=".5" stop-color="#2563eb"/>
              <stop offset="1" stop-color="#1e3a8a"/>
            </linearGradient>
          </defs>
          <path fill="url(#sg)" d="M43 8 L72 18 V40 C72 58 60 72 43 80 C26 72 14 58 14 40 V18 Z"/>
          <path fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round" d="M30 44 L40 54 L58 32"/>
        </svg>
      </div>
      <div class="badge">VERIFICATION</div>
      <p class="lead">Veuillez saisir votre code ex : <b>RDV-XXX-XXX</b> pour voir l’authentification de votre document</p>
      <div class="row">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
        <input id="code" name="code" type="text" required maxlength="14" placeholder="Entrez votre code ici..." autocomplete="off" value="<?php echo $hasResult ? pf_check_h($codeIn) : ''; ?>">
        <button class="go" type="submit">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
          Rechercher
        </button>
      </div>
    </form>

    <?php if ($hasResult): ?>
    <div class="result<?php echo ($prefix === 'N' && $kind === 'dossier' && is_array($found)) ? ' is-nif' : ((($prefix === 'V' && $kind === 'dossier' && is_array($found)) || ($prefix === 'TV' && is_array($found))) ? ' is-visa' : (($prefix === 'B' && $kind === 'dossier' && is_array($found)) ? ' is-bourse' : '')); ?>" id="pf-result">
      <?php if (!$fromScan): ?>
      <button type="button" class="result-close" id="pf-result-close" aria-label="Fermer">×</button>
      <?php endif; ?>
      <?php if ($prefix === 'TV' && is_array($found)): ?>
        <?php
          $tvPl = is_array($found['payload'] ?? null) ? $found['payload'] : [];
          $tvNom = function_exists('mb_strtoupper') ? mb_strtoupper($nom, 'UTF-8') : strtoupper($nom);
          $tvMail = pf_check_mask_email((string) ($tvPl['email'] ?? ''));
          $tvTel = pf_check_mask_phone((string) ($tvPl['telephone'] ?? ''));
          $tvPart = trim((string) ($tvPl['type_label'] ?? ''));
          $tvPill = '';
          $tvStatut = 'En cours';
          if ($tvReady) {
              $tvPill = 'is-ok';
              $tvStatut = 'Validé';
          } elseif ($tone === 'ok') {
              $tvPill = 'is-ok';
              $tvStatut = 'Sélectionné';
          } elseif ($tone === 'miss') {
              $tvPill = 'is-no';
              $tvStatut = 'Non retenu';
          }
          $tvIcons = [
              'Nom' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3.2"/><path d="M5 19c1.4-3 3.8-4.5 7-4.5S17.6 16 19 19"/></svg>',
              'E-mail' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="M4 7l8 6 8-6"/></svg>',
              'Téléphone' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 3.5h3l1.5 4-2 1.2a12 12 0 0 0 5.8 5.8l1.2-2 4 1.5v3A2 2 0 0 1 18.5 19 15.5 15.5 0 0 1 5 5.5 2 2 0 0 1 7 3.5z"/></svg>',
              'Participation' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="6" y="3.5" width="12" height="17" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>',
              'Statut' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg>',
          ];
        ?>
        <div class="visa-pro">
          <span class="visa-auth"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/></svg> Authentifié</span>
          <div class="visa-banner">
            <span class="visa-book" aria-hidden="true"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2"><circle cx="24" cy="22" r="8"/><path d="M24 14v16M16 22h16"/><path d="M18 16c2 2 4 3 6 3s4-1 6-3M18 28c2-2 4-3 6-3s4 1 6 3"/></svg><b>TOMBOLA</b></span>
            <div class="visa-code"><span>TOMBOLA</span><strong><?php echo pf_check_h($codeIn); ?></strong></div>
          </div>
          <div class="visa-rows">
            <div class="visa-row">
              <span class="visa-ico"><?php echo $tvIcons['Nom']; ?></span>
              <span class="visa-lab">Nom</span>
              <strong><?php echo pf_check_h($tvNom); ?></strong>
            </div>
            <?php if ($tvMail !== ''): ?>
            <div class="visa-row">
              <span class="visa-ico"><?php echo $tvIcons['E-mail']; ?></span>
              <span class="visa-lab">E-mail</span>
              <strong><?php echo pf_check_h($tvMail); ?></strong>
            </div>
            <?php endif; ?>
            <?php if ($tvTel !== ''): ?>
            <div class="visa-row">
              <span class="visa-ico"><?php echo $tvIcons['Téléphone']; ?></span>
              <span class="visa-lab">Téléphone</span>
              <strong><?php echo pf_check_h($tvTel); ?></strong>
            </div>
            <?php endif; ?>
            <?php if ($tvPart !== ''): ?>
            <div class="visa-row">
              <span class="visa-ico"><?php echo $tvIcons['Participation']; ?></span>
              <span class="visa-lab">Participation</span>
              <strong><?php echo pf_check_h($tvPart); ?></strong>
            </div>
            <?php endif; ?>
            <div class="visa-row">
              <span class="visa-ico"><?php echo $tvIcons['Statut']; ?></span>
              <span class="visa-lab">Statut</span>
              <strong class="visa-pill<?php echo $tvPill !== '' ? ' ' . pf_check_h($tvPill) : ''; ?>"><?php echo pf_check_h($tvStatut); ?></strong>
            </div>
          </div>
          <?php if ($tvReady): ?>
          <div class="tv-hello<?php echo $tvRemain <= 0 ? ' is-end' : ''; ?>"><?php echo pf_check_h($tvGreeting); ?></div>
          <div class="tv-clock" id="pf-tv-chrono" data-remain="<?php echo (int) $tvRemain; ?>">
            <b id="pf-tv-clock"><?php echo pf_check_h($tvClock); ?></b>
            <span>Jour · Heure · Minute · Seconde</span>
          </div>
          <?php else: ?>
          <div class="visa-note">
            <span class="visa-shield" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg></span>
            <strong>Ce code est authentifié comme Tombola Visa.</strong>
          </div>
          <?php endif; ?>
        </div>
      <?php elseif ($kind === 'job' && is_array($found)): ?>
        <div class="oe-card">
          <?php if ($jobApproved || $jobRejected): ?>
            <span class="oe-badge <?php echo $jobRejected ? 'is-no' : 'is-ok'; ?>"><?php echo $jobRejected ? 'Décision finale réfusé' : 'Décision finale approuvé'; ?></span>
            <div class="oe-code">
              <strong id="oe-code-val"><?php echo pf_check_h($codeIn); ?></strong>
              <button type="button" class="oe-copy" id="oe-copy" data-code="<?php echo pf_check_h($codeIn); ?>">Copier</button>
            </div>
            <div class="oe-list">
              <div><span>Code</span><b><?php echo pf_check_h($codeIn); ?></b></div>
              <div><span>Nom complet</span><b><?php echo pf_check_h($jobName !== '' ? $jobName : '—'); ?></b></div>
              <div><span><?php echo $jobRejected ? 'Date de rejet' : 'Date d’approbation'; ?></span><b><?php echo pf_check_h($jobApprovedAt !== '' ? $jobApprovedAt : '—'); ?></b></div>
              <div><span>Statut</span><b><?php echo $jobRejected ? 'Réfusé' : 'Décision finale approuvé'; ?></b></div>
            </div>
            <a class="oe-btn<?php echo $jobRejected ? ' is-no' : ''; ?>" href="/checking?code=<?php echo rawurlencode($codeIn); ?>&amp;pdf=1">Télécharger PDF</a>
          <?php else: ?>
            <span class="oe-badge is-wait">En attente de validation</span>
            <div class="oe-code"><strong><?php echo pf_check_h($codeIn); ?></strong></div>
            <p class="oe-wait">Ce dossier n’est pas encore approuvé. Le bouton Valider l’agent n’a pas été utilisé. La décision finale et la lettre PDF ne sont pas disponibles.</p>
          <?php endif; ?>
        </div>
      <?php elseif ($kind === 'rdv' && is_array($found) && is_array($rdvUi)): ?>
        <span class="badge-ok"><?php echo pf_check_h((string) $rdvUi['badge']); ?></span>
        <div class="code-hero">
          <div class="lbl">Code rendez-vous</div>
          <div class="val"><?php echo pf_check_h($codeIn); ?></div>
        </div>
        <div class="rdv-rows">
          <div class="kv"><span>Jour et date</span><strong><?php echo pf_check_h(pf_check_rdv_daydate((string) ($found['date_rdv'] ?? ''))); ?></strong></div>
          <div class="kv"><span>Heure</span><strong><?php echo pf_check_h((string) ($found['heure_rdv'] ?? '')); ?></strong></div>
          <div class="kv"><span>Nom</span><strong><?php echo pf_check_h((string) ($found['nom'] ?? '')); ?></strong></div>
          <div class="kv"><span>E-mail</span><strong class="mono-mask"><?php echo pf_check_h(pf_check_mask_email((string) ($found['email'] ?? ''))); ?></strong></div>
          <div class="kv"><span>Téléphone</span><strong class="mono-mask"><?php echo pf_check_h(pf_check_mask_phone((string) ($found['telephone'] ?? ''))); ?></strong></div>
          <div class="kv"><span>Objet</span><strong><?php echo pf_check_h((string) ($found['objet'] ?? '')); ?></strong></div>
        </div>
        <div class="status-box <?php echo pf_check_h((string) $rdvUi['class']); ?>" id="rdvStatusBox" data-kind="<?php echo pf_check_h((string) $rdvUi['kind']); ?>" data-target-ms="<?php echo $rdvUi['target_ms'] ? (int) $rdvUi['target_ms'] : ''; ?>">
          <div class="st-ico" aria-hidden="true">✓</div>
          <div>
            <div class="st-title">Statut du rendez-vous</div>
            <div class="st-text" id="rdvStatusText"><?php echo pf_check_h((string) $rdvUi['text']); ?></div>
          </div>
        </div>
        <a class="btn-pdf" href="/rdv-pdf?code=<?php echo rawurlencode($codeIn); ?>&download=1" target="_blank" rel="noopener">Télécharger mon PDF de rendez-vous</a>
        <div class="addr">
          <strong>Adresse de l’agence</strong>
          <p>110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa</p>
          <p>Tél. fixe : +243 84 444 4486</p>
        </div>
      <?php elseif ($prefix === 'V' && $kind === 'dossier' && is_array($found)): ?>
        <?php
          $gRows = pf_check_rows($found);
          $visaIcons = [
              'Nom' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3.2"/><path d="M5 19c1.4-3 3.8-4.5 7-4.5S17.6 16 19 19"/></svg>',
              'E-mail' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="M4 7l8 6 8-6"/></svg>',
              'Téléphone' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 3.5h3l1.5 4-2 1.2a12 12 0 0 0 5.8 5.8l1.2-2 4 1.5v3A2 2 0 0 1 18.5 19 15.5 15.5 0 0 1 5 5.5 2 2 0 0 1 7 3.5z"/></svg>',
              'Destination' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.2"/></svg>',
              'Statut' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg>',
          ];
        ?>
        <div class="visa-pro">
          <span class="visa-auth"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/></svg> Authentifié</span>
          <div class="visa-banner">
            <span class="visa-book" aria-hidden="true"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2"><circle cx="24" cy="22" r="8"/><path d="M24 14v16M16 22h16"/><path d="M18 16c2 2 4 3 6 3s4-1 6-3M18 28c2-2 4-3 6-3s4 1 6 3"/></svg><b>PASSPORT</b></span>
            <div class="visa-code"><span>VISAS</span><strong><?php echo pf_check_h($codeIn); ?></strong></div>
          </div>
          <?php if ($gRows): ?>
          <div class="visa-rows">
            <?php foreach ($gRows as $gr):
                $gLabel = (string) $gr[0];
                $gKind = (string) ($gr[2] ?? 'text');
                $gVal = (string) $gr[1];
                if (!isset($visaIcons[$gLabel])) {
                    continue;
                }
                $pill = 'is-wait';
                $showVal = $gVal;
                if ($gKind === 'status') {
                    $stFold = function_exists('mb_strtolower') ? mb_strtolower($gVal, 'UTF-8') : strtolower($gVal);
                    if (preg_match('/refus|rejet|annul/u', $stFold)) {
                        $pill = 'is-no';
                    } elseif (preg_match('/termin|valid|approuv|accept|ok/u', $stFold)) {
                        $pill = 'is-ok';
                    } else {
                        $showVal = 'En cours';
                    }
                }
            ?>
            <div class="visa-row">
              <span class="visa-ico"><?php echo $visaIcons[$gLabel]; ?></span>
              <span class="visa-lab"><?php echo pf_check_h($gLabel); ?></span>
              <?php if ($gKind === 'status'): ?>
                <strong class="visa-pill <?php echo pf_check_h($pill); ?>"><?php echo pf_check_h($showVal); ?></strong>
              <?php elseif ($gKind === 'dest'):
                  $iso = pf_check_flag_iso($gVal);
              ?>
                <strong class="visa-dest"><?php echo pf_check_h($gVal); ?><?php if ($iso !== ''): ?> <img class="flag" src="https://flagcdn.com/w40/<?php echo rawurlencode($iso); ?>.png" width="28" height="21" alt=""><?php endif; ?></strong>
              <?php else: ?>
                <strong><?php echo pf_check_h($gVal); ?></strong>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <div class="visa-note">
            <span class="visa-shield" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg></span>
            <strong>Ce code est authentifié comme Visas.</strong>
          </div>
        </div>
      <?php elseif ($prefix === 'N' && $kind === 'dossier' && is_array($found)): ?>
        <?php
          $gRows = pf_check_rows($found);
          $nifIcons = [
              'Nom' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3.2"/><path d="M5 19c1.4-3 3.8-4.5 7-4.5S17.6 16 19 19"/></svg>',
              'E-mail' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="M4 7l8 6 8-6"/></svg>',
              'Téléphone' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 3.5h3l1.5 4-2 1.2a12 12 0 0 0 5.8 5.8l1.2-2 4 1.5v3A2 2 0 0 1 18.5 19 15.5 15.5 0 0 1 5 5.5 2 2 0 0 1 7 3.5z"/></svg>',
              'NIF publié' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="6" y="3.5" width="12" height="17" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>',
              'Statut' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg>',
          ];
        ?>
        <?php
          $hasNifPub = false;
          foreach ($gRows as $grPub) {
              if ((string) ($grPub[0] ?? '') === 'NIF publié') {
                  $hasNifPub = true;
                  break;
              }
          }
          if (!$hasNifPub) {
              $pubRaw = strtoupper(preg_replace('/\s+/', '', (string) ($found['nif_value'] ?? '')) ?? '');
              $pubPl = is_array($found['payload'] ?? null) ? $found['payload'] : [];
              if ($pubRaw === '' && isset($pubPl['nif_value'])) {
                  $pubRaw = strtoupper(preg_replace('/\s+/', '', (string) $pubPl['nif_value']) ?? '');
              }
              $pubShow = preg_match('/^[A-Z][0-9]{7}[A-Z]$/', $pubRaw) ? $pubRaw : 'aucun';
              $inserted = false;
              $nextRows = [];
              foreach ($gRows as $grPub) {
                  if (!$inserted && (string) ($grPub[0] ?? '') === 'Statut') {
                      $nextRows[] = ['NIF publié', $pubShow, 'text'];
                      $inserted = true;
                  }
                  $nextRows[] = $grPub;
              }
              if (!$inserted) {
                  $nextRows[] = ['NIF publié', $pubShow, 'text'];
              }
              $gRows = $nextRows;
          }
        ?>
        <div class="nif-pro">
          <div class="nif-top">
            <span class="nif-auth"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/></svg> Authentifié</span>
            <span class="nif-sep"></span>
            <span class="nif-okline">Votre document est vérifié avec succès <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/></svg></span>
          </div>
          <svg class="nif-plane" viewBox="0 0 120 48" aria-hidden="true"><path d="M8 30c28-8 52-16 96-22" fill="none" stroke="#93c5fd" stroke-width="1.4" stroke-dasharray="3 4"/><path fill="#2563eb" d="M96 6l18 4-14 6 2 6-8-4-6 3 2-8-8-2 8-3 6-2z"/></svg>
          <div class="nif-banner-wrap">
            <div class="nif-tab">NIF</div>
            <div class="nif-banner">
              <span class="nif-idico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#1d4ed8" stroke-width="1.7"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6.5 16c.6-1.6 1.8-2.4 2.5-2.4s1.9.8 2.5 2.4M14 10h5M14 13h5M14 16h3"/></svg></span>
              <strong><?php echo pf_check_h($codeIn); ?></strong>
            </div>
          </div>
          <?php if ($gRows): ?>
          <div class="nif-rows">
            <?php foreach ($gRows as $gr):
                $gLabel = (string) $gr[0];
                if (!isset($nifIcons[$gLabel])) {
                    continue;
                }
                $gKind = (string) ($gr[2] ?? 'text');
                $gVal = (string) $gr[1];
                $showVal = $gVal;
                if ($gKind === 'status') {
                    $stFold = function_exists('mb_strtolower') ? mb_strtolower($gVal, 'UTF-8') : strtolower($gVal);
                    if (preg_match('/termin|valid|disponib|ready|authent/u', $stFold)) {
                        $showVal = 'Valide';
                    } elseif (preg_match('/cours/u', $stFold)) {
                        $showVal = 'En cours';
                    } else {
                        $showVal = 'nouveau';
                    }
                }
            ?>
            <div class="nif-row">
              <span class="nif-ico"><?php echo $nifIcons[$gLabel] ?? ''; ?></span>
              <span class="nif-lab"><?php echo pf_check_h($gLabel); ?></span>
              <?php if ($gKind === 'status'): ?>
                <strong class="nif-pill"><?php echo pf_check_h($showVal); ?></strong>
              <?php elseif ($gLabel === 'Nom'): ?>
                <strong class="nif-name"><?php
                  foreach (preg_split('/\s+/u', trim($showVal)) ?: [] as $namePart) {
                      if ($namePart === '') {
                          continue;
                      }
                      echo '<span>' . pf_check_h($namePart) . '</span>';
                  }
                ?></strong>
              <?php else: ?>
                <strong><?php echo pf_check_h($showVal); ?></strong>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <div class="nif-foot">
            <div class="nif-note">
              <span class="nif-shield" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg></span>
              <div>
                <strong>Ce code est authentifié comme NIF.</strong>
                <span>Vous pouvez continuer vos démarches en toute confiance.</span>
              </div>
            </div>
          </div>
        </div>
      <?php elseif ($prefix === 'B' && $kind === 'dossier' && is_array($found)): ?>
        <?php
          $gRows = pf_check_rows($found);
          $bourseIcons = [
              'Nom' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3.2"/><path d="M5 19c1.4-3 3.8-4.5 7-4.5S17.6 16 19 19"/></svg>',
              'E-mail' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="M4 7l8 6 8-6"/></svg>',
              'Téléphone' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 3.5h3l1.5 4-2 1.2a12 12 0 0 0 5.8 5.8l1.2-2 4 1.5v3A2 2 0 0 1 18.5 19 15.5 15.5 0 0 1 5 5.5 2 2 0 0 1 7 3.5z"/></svg>',
              'Décision' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><path d="M8.5 12.2l2.3 2.3 4.7-5"/></svg>',
              'Profil' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V10M10 19V5M16 19v-7M22 19H2"/></svg>',
              'Compteur' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 20h8M12 16v4M7 4h10v3a5 5 0 0 1-10 0V4z"/><path d="M7 6H5a3 3 0 0 0 3 3M17 6h2a3 3 0 0 1-3 3"/></svg>',
          ];
          $bourseKeep = array_fill_keys(array_keys($bourseIcons), true);
        ?>
        <div class="bourse-pro">
          <div class="bourse-top">
            <span class="bourse-auth"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg> Authentifié</span>
            <span class="bourse-sep"></span>
            <span class="bourse-fly"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21 16v-2l-8-5V3.5a1.5 1.5 0 0 0-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5l8 2.5z"/></svg> Voyagez en toute confiance</span>
          </div>
          <div class="bourse-banner">
            <span class="bourse-ticket" aria-hidden="true"><svg viewBox="0 0 48 36" fill="none" stroke="#fff" stroke-width="2"><path d="M6 8h28a6 6 0 0 1 0 12H6a4 4 0 0 1-4-4v-4a4 4 0 0 1 4-4z"/><path d="M22 8v20M16 16h4"/></svg></span>
            <div class="bourse-code"><span>BOURSES</span><strong><?php echo pf_check_h($codeIn); ?></strong></div>
          </div>
          <?php if ($gRows): ?>
          <div class="bourse-rows">
            <?php foreach ($gRows as $gr):
                $gLabel = (string) $gr[0];
                if (!isset($bourseKeep[$gLabel])) {
                    continue;
                }
                $gKind = (string) ($gr[2] ?? 'text');
                $gVal = (string) $gr[1];
                $pill = '';
                $showVal = $gVal;
                $pillIco = '';
                if ($gLabel === 'Décision') {
                    $stFold = function_exists('mb_strtolower') ? mb_strtolower($gVal, 'UTF-8') : strtolower($gVal);
                    if (preg_match('/refus|rejet|annul/u', $stFold)) {
                        $pill = 'is-no';
                    } elseif (preg_match('/approuv|valid|accept/u', $stFold)) {
                        $pill = 'is-ok';
                        $pillIco = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12.5l4.5 4.5L19 7"/></svg>';
                    } else {
                        $pill = 'is-wait';
                    }
                } elseif ($gKind === 'cert') {
                    $pill = 'is-cert';
                    $showVal = 'Certifié';
                    $pillIco = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/></svg>';
                } elseif ($gKind === 'uncert') {
                    $pill = 'is-uncert';
                    $showVal = 'Non certifié';
                } elseif ($gKind === 'chrono-end') {
                    $pill = 'is-end';
                    $showVal = 'Épuisé';
                    $pillIco = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="13" r="7"/><path d="M12 10v4l2 2M9 3h6"/></svg>';
                } elseif ($gKind === 'chrono') {
                    $pill = 'is-run';
                    $pillIco = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="13" r="7"/><path d="M12 10v4l2 2M9 3h6"/></svg>';
                }
            ?>
            <div class="bourse-row">
              <span class="bourse-ico"><?php echo $bourseIcons[$gLabel]; ?></span>
              <span class="bourse-lab"><?php echo pf_check_h($gLabel); ?></span>
              <?php if ($pill !== ''): ?>
                <strong class="bourse-pill <?php echo pf_check_h($pill); ?>"<?php echo $gKind === 'chrono' ? ' id="pf-chrono" data-remain="' . (int) ($gr[3] ?? 0) . '"' : ''; ?>><?php echo $pillIco; ?><?php if ($gKind === 'chrono' || $gKind === 'chrono-end'): ?><span class="bourse-chrono-txt"><?php echo pf_check_h($showVal); ?></span><?php else: ?><?php echo pf_check_h($showVal); ?><?php endif; ?></strong>
              <?php else: ?>
                <strong><?php echo pf_check_h($gVal); ?></strong>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <div class="bourse-note">
            <span class="bourse-shield" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg></span>
            <div>
              <strong>Ce code est authentifié comme Bourses.</strong>
              <span>Merci de votre confiance.</span>
            </div>
          </div>
        </div>
      <?php elseif ($kind === 'dossier' && is_array($found)): ?>
        <span class="badge-ok">Authentifié</span>
        <div class="code-hero">
          <div class="lbl"><?php echo pf_check_h($typeLabel !== '' ? $typeLabel : 'Document'); ?></div>
          <div class="val"><?php echo pf_check_h($codeIn); ?></div>
        </div>
        <?php $gRows = pf_check_rows($found); ?>
        <?php if ($gRows): ?>
        <div class="rdv-rows pro-rows">
          <?php foreach ($gRows as $gr):
              $gKind = (string) ($gr[2] ?? 'text');
              $gVal = (string) $gr[1];
          ?>
            <div class="kv kv-<?php echo pf_check_h($gKind); ?>">
              <span><?php echo pf_check_h((string) $gr[0]); ?></span>
              <?php if ($gKind === 'dest'):
                  $iso = pf_check_flag_iso($gVal);
              ?>
                <strong class="dest-cell">
                  <?php echo pf_check_h($gVal); ?>
                  <?php if ($iso !== ''): ?>
                    <img class="flag" src="https://flagcdn.com/w40/<?php echo rawurlencode($iso); ?>.png" srcset="https://flagcdn.com/w80/<?php echo rawurlencode($iso); ?>.png 2x" width="28" height="21" alt="" loading="lazy">
                  <?php endif; ?>
                </strong>
              <?php elseif ($gKind === 'status'): ?>
                <strong><span class="st-pill <?php echo pf_check_h(pf_check_status_class($gVal)); ?>"><?php echo pf_check_h($gVal); ?></span></strong>
              <?php elseif ($gKind === 'cert'): ?>
                <strong><span class="st-pill pill-cert">Certifié</span></strong>
              <?php elseif ($gKind === 'uncert'): ?>
                <strong><span class="st-pill pill-no">non certifié</span></strong>
              <?php elseif ($gKind === 'chrono'): ?>
                <strong><span class="st-pill pill-chrono" id="pf-chrono" data-remain="<?php echo (int) ($gr[3] ?? 0); ?>"><?php echo pf_check_h($gVal); ?></span></strong>
              <?php elseif ($gKind === 'chrono-end'): ?>
                <strong><span class="st-pill pill-epuise">épuisé</span></strong>
              <?php elseif ($gKind === 'email' || $gKind === 'phone'): ?>
                <strong class="mono-mask"><?php echo pf_check_h($gVal); ?></strong>
              <?php else: ?>
                <strong><?php echo pf_check_h($gVal); ?></strong>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="box tone-ok" style="margin-top:12px;"><?php echo pf_check_h($detail); ?></div>
      <?php else: ?>
        <h2><?php echo pf_check_h($headline); ?></h2>
        <div class="code"><?php echo pf_check_h($codeIn); ?></div>
        <?php if ($nom !== '' && is_array($found)): ?>
          <p style="margin:0 0 10px;font-weight:700;"><?php echo pf_check_h($nom); ?><?php echo $date !== '' ? ' · ' . pf_check_h($date) : ''; ?></p>
        <?php endif; ?>
        <div class="box tone-<?php echo pf_check_h($tone); ?>"><?php echo pf_check_h($detail); ?></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <div id="pf-load"<?php echo $hasResult ? ' class="is-on"' : ''; ?> aria-live="polite">
    <div class="orb"></div>
    <div><?php echo $fromScan ? 'Scan en cours…' : 'Vérification du document…'; ?></div>
  </div>
  <noscript><style>#pf-load{display:none!important}.result{display:block!important}</style></noscript>
  <script>
  (function () {
    var form = document.getElementById('check-form');
    var load = document.getElementById('pf-load');
    var result = document.getElementById('pf-result');
    var go = form && form.querySelector('.go');
    function showLoad() {
      if (load) load.classList.add('is-on');
    }
    function hideLoad() {
      if (load) load.classList.remove('is-on');
    }
    function qsHas(loc, key) {
      try {
        return new RegExp('(?:^|[?&])' + key + '=').test((loc && loc.search) || '');
      } catch (eQ) { return false; }
    }
    function locIsForm(loc) { return qsHas(loc, 'src'); }
    function locHasCode(loc) { return qsHas(loc, 'code') || qsHas(loc, 'c'); }
    function locIsScan(loc) {
      if (!loc || locIsForm(loc)) return false;
      try {
        if (locHasCode(loc)) return true;
        if (/checking-scan/i.test(loc.pathname || '')) return true;
      } catch (eL) {}
      return false;
    }
    var fromScan = <?php echo $fromScan ? 'true' : 'false'; ?>;
    if (locIsForm(window.location)) fromScan = false;
    else if (locIsScan(window.location)) fromScan = true;
    try {
      if (parent !== window) {
        if (locIsForm(parent.location)) fromScan = false;
        else if (locIsScan(parent.location)) fromScan = true;
      }
    } catch (eS) {}
    if (fromScan) document.body.classList.add('is-scan');
    function lockCloseBtn(btn) {
      if (!btn) return;
      btn.disabled = true;
      btn.hidden = true;
      btn.setAttribute('aria-hidden', 'true');
      btn.style.display = 'none';
      btn.style.pointerEvents = 'none';
      if (btn.parentNode) btn.parentNode.removeChild(btn);
    }
    if (result) {
      showLoad();
      if (form) form.classList.add('is-away');
      if (fromScan) lockCloseBtn(document.getElementById('pf-result-close'));
      setTimeout(function () {
        hideLoad();
        result.classList.add('is-on');
        if (fromScan) lockCloseBtn(document.getElementById('pf-result-close'));
      }, fromScan ? 5000 : 1600);
    }
    if (fromScan) {
      try {
        history.replaceState({ pfScan: 1 }, '', location.href);
        window.addEventListener('popstate', function () {
          history.pushState({ pfScan: 1 }, '', location.href);
        });
      } catch (eB) {}
    }
    function closeResult() {
      if (result) result.classList.remove('is-on');
      if (form) {
        form.classList.remove('is-away');
        form.removeAttribute('data-ready');
        var inp = document.getElementById('code');
        if (inp) inp.value = '';
        if (go) go.disabled = false;
      }
      try { history.replaceState({}, '', '/checking'); } catch (eH) {}
    }
    var closeBtn = document.getElementById('pf-result-close');
    if (closeBtn && !fromScan && !closeBtn.disabled) {
      closeBtn.addEventListener('click', closeResult);
    }
    var tvEnd = document.getElementById('pf-tv-end');
    if (tvEnd && !fromScan) tvEnd.addEventListener('click', closeResult);
    var oeCopy = document.getElementById('oe-copy');
    if (oeCopy) {
      oeCopy.addEventListener('click', function () {
        var value = oeCopy.getAttribute('data-code') || '';
        if (!value || !navigator.clipboard) return;
        navigator.clipboard.writeText(value).then(function () {
          oeCopy.textContent = 'Copié';
          setTimeout(function () { oeCopy.textContent = 'Copier'; }, 1400);
        });
      });
    }
    if (form) {
      form.addEventListener('submit', function (e) {
        if (form.getAttribute('data-ready') === '1') return;
        e.preventDefault();
        if (!form.checkValidity()) { form.reportValidity(); return; }
        showLoad();
        if (go) go.disabled = true;
        setTimeout(function () {
          form.setAttribute('data-ready', '1');
          form.submit();
        }, 900);
      });
    }
    (function liveCountdown() {
      var box = document.getElementById('rdvStatusBox');
      var text = document.getElementById('rdvStatusText');
      if (!box || !text || box.getAttribute('data-kind') !== 'upcoming') return;
      var targetMs = parseInt(box.getAttribute('data-target-ms') || '', 10);
      if (!targetMs) return;
      function fmt(sec) {
        sec = Math.max(0, sec);
        var days = Math.floor(sec / 86400);
        var rem = sec % 86400;
        var hours = Math.floor(rem / 3600);
        var mins = Math.floor((rem % 3600) / 60);
        if (days > 0) {
          var out = days + ' jour' + (days > 1 ? 's' : '');
          if (hours > 0) out += ' et ' + hours + ' heure' + (hours > 1 ? 's' : '');
          else if (mins > 0) out += ' et ' + mins + ' min';
          return out;
        }
        if (hours > 0) {
          var o = hours + ' heure' + (hours > 1 ? 's' : '');
          if (mins > 0) o += ' et ' + mins + ' min';
          return o;
        }
        if (mins > 0) return mins + ' min';
        return 'moins d’une minute';
      }
      function tick() {
        var left = Math.floor((targetMs - Date.now()) / 1000);
        if (left <= 0) {
          text.textContent = 'Statut : C\'est aujourd\'hui votre rendez-vous.';
          box.className = 'status-box st-today';
          return;
        }
        text.textContent = 'Statut : Ce rendez-vous est dans ' + fmt(left);
        setTimeout(tick, 30000);
      }
      tick();
    })();
    (function tvPresenceClock() {
      var box = document.getElementById('pf-tv-chrono');
      var out = document.getElementById('pf-tv-clock');
      if (!box || !out) return;
      var left = parseInt(box.getAttribute('data-remain') || '0', 10);
      if (isNaN(left)) left = 0;
      function pad(n) { return (n < 10 ? '0' : '') + n; }
      function paint() {
        var sec = Math.max(0, left);
        var days = Math.floor(sec / 86400);
        var hours = Math.floor((sec % 86400) / 3600);
        var mins = Math.floor((sec % 3600) / 60);
        var secs = sec % 60;
        out.textContent = days + ' : ' + pad(hours) + ' : ' + pad(mins) + ' : ' + pad(secs);
        if (left <= 0) {
          box.classList.add('is-end');
          return;
        }
        left -= 1;
        setTimeout(paint, 1000);
      }
      paint();
    })();
    (function chronoTick() {
      var el = document.getElementById('pf-chrono');
      if (!el) return;
      var left = parseInt(el.getAttribute('data-remain') || '0', 10);
      if (!left && left !== 0) return;
      function pad(n) { return (n < 10 ? '0' : '') + n; }
      function fmt(sec) {
        sec = Math.max(0, sec);
        return Math.floor(sec / 3600) + ' h ' + pad(Math.floor((sec % 3600) / 60)) + ' min ' + pad(sec % 60) + ' s';
      }
      function tick() {
        var chronoTxt = el.querySelector('.bourse-chrono-txt');
        function setChrono(text) {
          if (chronoTxt) chronoTxt.textContent = text;
          else el.textContent = text;
        }
        if (left <= 0) {
          var onBourse = !!el.closest('.bourse-pro');
          setChrono(onBourse ? 'Épuisé' : 'épuisé');
          el.className = onBourse ? 'bourse-pill is-end' : 'st-pill pill-epuise';
          return;
        }
        setChrono('en cours pour ' + fmt(left));
        left -= 1;
        setTimeout(tick, 1000);
      }
      tick();
    })();
  })();
  </script>
</body>
</html>
<?php
exit;
