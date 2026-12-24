<?php
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();
$pfLoaderFile = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/pf-loader.php';
if (is_file($pfLoaderFile)) {
    require_once $pfLoaderFile;
}

function pf_tv_stamp(array $row): int
{
    $ts = strtotime((string) ($row['created_at'] ?? ''));
    if ($ts !== false) {
        return $ts;
    }
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $raw = trim((string) ($pl['date_candidature'] ?? ''));
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})(?:\s+(\d{2}):(\d{2}))?$/', $raw, $m)) {
        $ts = strtotime($m[3] . '-' . $m[2] . '-' . $m[1] . ' ' . ($m[4] ?? '00') . ':' . ($m[5] ?? '00') . ':00');
        return $ts === false ? 0 : $ts;
    }
    return 0;
}

function pf_tv_bloc(array $row): string
{
    $flag = strtolower(trim((string) ($row['tv_bloc'] ?? '')));
    if (in_array($flag, array('refuse', 'supprime'), true)) {
        return $flag;
    }
    if (!empty($row['presence_ok'])) {
        return 'approuve';
    }
    $known = array('traitement', 'refuse', 'supprime', 'approuve');
    if (in_array($flag, $known, true)) {
        return $flag;
    }
    $st = strtolower(trim((string) ($row['status'] ?? '')));
    $map = array(
        'traitement' => 'traitement',
        'en_traitement' => 'traitement',
        'refuse' => 'refuse',
        'refusé' => 'refuse',
        'réfusé' => 'refuse',
        'rejete' => 'refuse',
        'rejeté' => 'refuse',
        'supprime' => 'supprime',
        'supprimé' => 'supprime',
        'approuve' => 'approuve',
        'approuvé' => 'approuve',
    );
    if (isset($map[$st]) && $st !== 'en_cours') {
        return $map[$st];
    }
    $ts = pf_tv_stamp($row);
    if ($ts > 0 && (time() - $ts) >= 86400) {
        return 'non_presente';
    }
    return 'nouveaux';
}

function pf_tv_provenance(array $row): string
{
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    foreach (array($row['agent_code'] ?? '', $pl['agent_code'] ?? '', $pl['agent'] ?? '') as $raw) {
        $agent = strtoupper(trim((string) $raw));
        if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
            return $agent;
        }
    }
    return 'Source d\'origine';
}

function pf_tv_wa_digits(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if (strpos($digits, '00') === 0) {
        $digits = substr($digits, 2);
    }
    if (strlen($digits) === 10 && $digits[0] === '0') {
        $digits = '243' . substr($digits, 1);
    } elseif (strlen($digits) === 9 && ($digits[0] === '8' || $digits[0] === '9')) {
        $digits = '243' . $digits;
    }
    if (strlen($digits) < 8 || strlen($digits) > 15) {
        return '';
    }
    return $digits;
}

function pf_tv_phone_in(array $bag): string
{
    foreach (array('whatsapp', 'telephone', 'tel', 'phone', 'mobile') as $key) {
        $digits = pf_tv_wa_digits((string) ($bag[$key] ?? ''));
        if ($digits !== '') {
            return $digits;
        }
    }
    return '';
}

function pf_tv_agent_phone(string $agent): string
{
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
        return '';
    }
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $files = array(
        $root . '/generated/jobs/' . $agent . '.json',
        $root . '/generated/agents/' . $agent . '.json',
        $root . '/generated/' . $agent . '.json',
    );
    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row)) {
            continue;
        }
        $bags = array($row);
        if (is_array($row['payload'] ?? null)) {
            $bags[] = $row['payload'];
        }
        foreach ($bags as $bag) {
            if (!is_array($bag)) {
                continue;
            }
            $phone = pf_tv_phone_in($bag);
            if ($phone !== '') {
                return $phone;
            }
        }
    }
    return '';
}

function pf_tv_variant(string $seed, array $options): string
{
    if ($options === array()) {
        return '';
    }
    $index = abs(crc32($seed)) % count($options);
    return (string) $options[$index];
}

/** @param array<string,mixed> $row */
function pf_tv_send_approval(array &$row, string $code): bool
{
    $agent = pf_tv_provenance($row);
    $hasAgent = preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent) === 1;
    $agentDone = !$hasAgent || !empty($row['tv_wa_agent_ok']) || (($row['tv_wa_agent_error'] ?? '') === 'numero_absent');
    $clientDone = !empty($row['tv_wa_client_ok']) || (($row['tv_wa_client_error'] ?? '') === 'numero_absent');
    if ($agentDone && $clientDone) {
        return true;
    }
    try {
        pf_sub_require('includes/PfWhatsAppMeta.php');
    } catch (Throwable $e) {
        return false;
    }
    if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendAutomationMessage')) {
        return false;
    }
    if (!$agentDone) {
        $phone = pf_tv_agent_phone($agent);
        if ($phone === '') {
            $row['tv_wa_agent_error'] = 'numero_absent';
        } else {
            $text = pf_tv_variant($code . ':agent', array(
                "Bonjour 👋\n\nCher agent {$agent},\n\nLe dossier de votre client {$code} a été retenu. ✅\n\nConnectez-vous à votre espace pour le vérifier.",
                "Bonjour,\n\nAgent {$agent}, une bonne nouvelle vous attend. 🎉\n\nLe dossier {$code} de votre client vient d’être approuvé.\n\nOuvrez votre application pour en prendre connaissance.",
                "Cher agent {$agent},\n\nNous confirmons que le dossier de votre client {$code} est retenu. 🟢\n\nMerci de vous connecter afin de le consulter.",
            ));
            try {
                $sent = PfWhatsAppMeta::sendAutomationMessage($phone, $text, array(
                    array('label' => 'Se connecter', 'url' => 'https://work.paisiblefly.com'),
                ), null, '12063363620');
            } catch (Throwable $e) {
                $sent = array('ok' => false);
            }
            if (!empty($sent['ok'])) {
                $row['tv_wa_agent_ok'] = true;
                unset($row['tv_wa_agent_error']);
            } else {
                $row['tv_wa_agent_error'] = 'envoi';
            }
        }
    }
    if (!$clientDone) {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $phone = pf_tv_phone_in($pl);
        if ($phone === '') {
            $phone = pf_tv_phone_in($row);
        }
        if ($phone === '') {
            $row['tv_wa_client_error'] = 'numero_absent';
        } else {
            $sex = strtolower(trim((string) ($pl['sexe'] ?? '')));
            $fold = strtr($sex, array('é' => 'e', 'è' => 'e', 'ê' => 'e'));
            $title = (strpos($fold, 'f') === 0) ? 'Madame' : ((strpos($fold, 'm') === 0 || strpos($fold, 'h') === 0) ? 'Monsieur' : '');
            $hello = $title !== '' ? 'Bonjour ' . $title : 'Bonjour';
            $text = pf_tv_variant($code . ':client', array(
                "{$hello} 🌷\n\nVotre candidature au Jeu Concours Tombola Visa, 2ᵉ édition, a été sélectionnée.\n\nMerci de passer au bureau dans les 48 heures.\n\nAppuyez sur le bouton ci-dessous pour prendre rendez-vous.",
                "{$hello} 👋\n\nFélicitations : votre participation au Jeu Concours Tombola Visa (2ᵉ édition) est retenue.\n\nPrésentez-vous au bureau avant 48 h.\n\nLe bouton Rendez-vous vous permet de choisir votre créneau.",
                "{$hello},\n\nVotre dossier pour le concours Tombola Visa, deuxième édition, a été retenu. 🎯\n\nPassez au bureau sous 48 heures, puis fixez votre passage avec le bouton.",
            ));
            try {
                $sent = PfWhatsAppMeta::sendAutomationMessage($phone, $text, array(
                    array('label' => 'Rendez-vous', 'url' => 'https://paisiblefly.com/rendez-vous'),
                ), null, '12063363620');
            } catch (Throwable $e) {
                $sent = array('ok' => false);
            }
            if (!empty($sent['ok'])) {
                $row['tv_wa_client_ok'] = true;
                unset($row['tv_wa_client_error']);
            } else {
                $row['tv_wa_client_error'] = 'envoi';
            }
        }
    }
    $agentDone = !$hasAgent || !empty($row['tv_wa_agent_ok']) || (($row['tv_wa_agent_error'] ?? '') === 'numero_absent');
    $clientDone = !empty($row['tv_wa_client_ok']) || (($row['tv_wa_client_error'] ?? '') === 'numero_absent');
    return $agentDone && $clientDone;
}

/** Informe le client par WhatsApp que l’administration a supprimé son dossier. */
function pf_tv_send_deletion(array &$row, string $code): bool
{
    if (!empty($row['tv_wa_delete_ok'])) {
        return true;
    }
    try {
        pf_sub_require('includes/PfWhatsAppMeta.php');
    } catch (Throwable $e) {
        $row['tv_wa_delete_error'] = 'module';
        return false;
    }
    if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendAutomationMessage')) {
        $row['tv_wa_delete_error'] = 'module';
        return false;
    }
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $phone = pf_tv_phone_in($pl);
    if ($phone === '') {
        $phone = pf_tv_phone_in($row);
    }
    if ($phone === '') {
        $row['tv_wa_delete_error'] = 'numero_absent';
        return false;
    }
    $sex = strtolower(trim((string) ($pl['sexe'] ?? '')));
    $fold = strtr($sex, array('é' => 'e', 'è' => 'e', 'ê' => 'e'));
    $title = (strpos($fold, 'f') === 0) ? 'Madame' : ((strpos($fold, 'm') === 0 || strpos($fold, 'h') === 0) ? 'Monsieur' : '');
    $hello = $title !== '' ? 'Bonjour ' . $title : 'Bonjour';
    $text = $hello . "\n\nL’administration Paisible Fly vous informe que votre dossier " . $code . " a été supprimé.";
    try {
        $sent = PfWhatsAppMeta::sendAutomationMessage($phone, $text, array(), null, '12063363620');
    } catch (Throwable $e) {
        $sent = array('ok' => false);
    }
    if (!empty($sent['ok'])) {
        $row['tv_wa_delete_ok'] = true;
        unset($row['tv_wa_delete_error']);
        return true;
    }
    $row['tv_wa_delete_error'] = 'envoi';
    return false;
}

function pf_tv_pack(): array
{
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/tombola';
    $lists = array(
        'nouveaux' => array(),
        'non_presente' => array(),
        'traitement' => array(),
        'refuse' => array(),
        'supprime' => array(),
        'approuve' => array(),
    );
    pf_tv_migrate_dubai();
    foreach (glob($dir . '/TV-*.json') ?: array() as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row)) {
            continue;
        }
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            continue;
        }
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $bloc = pf_tv_bloc($row);
        $nom = trim((string) ($pl['nom_complet'] ?? ''));
        if ($nom === '') {
            $nom = trim((string) (($pl['prenom'] ?? '') . ' ' . ($pl['nom'] ?? '')));
        }
        if ($nom === '') {
            $nom = trim((string) ($row['nom'] ?? ''));
        }
        $tel = '';
        foreach (array('telephone', 'whatsapp', 'tel', 'phone', 'mobile') as $telKey) {
            $tel = trim((string) ($pl[$telKey] ?? ($row[$telKey] ?? '')));
            if ($tel !== '') {
                break;
            }
        }
        $lists[$bloc][] = array(
            'code' => $code,
            'nom' => $nom,
            'tel' => $tel,
            'email' => trim((string) ($pl['email'] ?? '')),
            'date' => trim((string) ($pl['date_candidature'] ?? '')),
            'type' => trim((string) ($pl['type_label'] ?? '')),
            'provenance' => pf_tv_provenance($row),
            'ts' => pf_tv_stamp($row),
        );
    }
    foreach ($lists as $key => $rows) {
        usort($rows, static function ($a, $b) {
            return ((int) $b['ts']) <=> ((int) $a['ts']);
        });
        $lists[$key] = $rows;
    }
    $counts = array();
    foreach ($lists as $key => $rows) {
        $counts[$key] = count($rows);
    }
    return array('lists' => $lists, 'counts' => $counts);
}

function pf_tv_dir(): string
{
    if (!function_exists('pf_sub_site_root')) {
        return '';
    }
    return rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/tombola';
}

function pf_tv_current_country(string $pays): string
{
    $pays = trim($pays);
    if ($pays !== '' && pf_tv_fold($pays) === 'dubai') {
        return 'Japon';
    }
    return $pays;
}

function pf_tv_store(array $row, string $code): void
{
    $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json !== false) {
        file_put_contents(pf_tv_dir() . '/' . $code . '.json', $json, LOCK_EX);
    }
}

function pf_tv_migrate_dubai(): void
{
    $dir = pf_tv_dir();
    if ($dir === '' || !is_dir($dir)) {
        return;
    }
    foreach (glob($dir . '/TV-*.json') ?: array() as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row)) {
            continue;
        }
        $code = strtoupper(trim((string) ($row['code'] ?? pathinfo($file, PATHINFO_FILENAME))));
        if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            continue;
        }
        $before = trim((string) ($row['pays_attribue'] ?? ''));
        $after = pf_tv_current_country($before);
        if ($after === $before) {
            continue;
        }
        $row['pays_attribue'] = $after;
        pf_tv_store($row, $code);
    }
}

function pf_tv_read(string $code): ?array
{
    $code = strtoupper(trim($code));
    if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
        return null;
    }
    $file = pf_tv_dir() . '/' . $code . '.json';
    if (!is_file($file)) {
        return null;
    }
    $row = json_decode((string) file_get_contents($file), true);
    if (!is_array($row)) {
        return null;
    }
    $before = trim((string) ($row['pays_attribue'] ?? ''));
    $after = pf_tv_current_country($before);
    if ($after !== $before) {
        $row['pays_attribue'] = $after;
        pf_tv_store($row, $code);
    }
    return $row;
}

function pf_tv_fee_label(string $type): string
{
    if ($type === 'couple') {
        return '20,00 $';
    }
    if ($type === 'famille' || $type === 'enfants_uniquement') {
        return '30,00 $';
    }
    return '10,00 $';
}

function pf_tv_fiche_usd(string $type): float
{
    if ($type === 'couple') {
        return 20.0;
    }
    if ($type === 'famille' || $type === 'enfants_uniquement') {
        return 30.0;
    }
    return 10.0;
}

function pf_tv_fc_usd(string $type): float
{
    $fc = 5000;
    if ($type === 'couple') {
        $fc = 10000;
    } elseif ($type === 'famille' || $type === 'enfants_uniquement') {
        $fc = 15000;
    }
    return $fc / 2260.94;
}

function pf_tv_money(float $amount): string
{
    if ($amount < 0.005) {
        $amount = 0.0;
    }
    return number_format($amount, 2, ',', ' ') . ' $';
}

function pf_tv_total_label(string $type): string
{
    return pf_tv_money(pf_tv_fiche_usd($type) + pf_tv_fc_usd($type));
}

/** @return array{prix:string,prix_total:string,reste:string} */
function pf_tv_prices(string $type, bool $fichePaid, bool $partPaid): array
{
    $fiche = pf_tv_fiche_usd($type);
    $fc = pf_tv_fc_usd($type);
    $total = $fiche + $fc;
    $shown = $fichePaid ? $fc : $total;
    $reste = $shown;
    if ($partPaid) {
        $reste = $fichePaid ? 0.0 : $fiche;
    }
    return array(
        'prix' => pf_tv_money($fiche),
        'prix_total' => pf_tv_money($shown),
        'reste' => pf_tv_money($reste),
    );
}

function pf_tv_frais_parts(string $type, bool $paid): array
{
    $n = '5 000 FC';
    if ($type === 'couple') {
        $n = '10 000 FC';
    } elseif ($type === 'famille' || $type === 'enfants_uniquement') {
        $n = '15 000 FC';
    }
    return array($n, $paid ? ' déjà payé' : ' à payé');
}

function pf_tv_fold(string $value): string
{
    $value = trim($value);
    $value = strtr($value, array(
        'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'À' => 'a', 'Â' => 'a', 'Ä' => 'a',
        'à' => 'a', 'â' => 'a', 'ä' => 'a',
        'Î' => 'i', 'Ï' => 'i', 'î' => 'i', 'ï' => 'i',
        'Ô' => 'o', 'Ö' => 'o', 'ô' => 'o', 'ö' => 'o',
        'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'Ç' => 'c', 'ç' => 'c',
    ));
    return strtolower($value);
}

function pf_tv_is_oui(string $value): bool
{
    $value = pf_tv_fold($value);
    return $value === 'oui' || $value === 'yes' || $value === '1';
}

/** @return array<string,int> */
function pf_tv_weights(): array
{
    $weights = array();
    foreach (array(
        'Suisse',
        'Égypte',
        'Algérie',
        'Russie',
        'Maroc',
        'Corée du Sud',
        'Brésil',
        'Japon',
        'Turquie',
        'Canada',
    ) as $name) {
        $weights[$name] = 1;
    }
    return $weights;
}

/**
 * Aucune condition. Les dix pays restent ouverts à tout dossier.
 * @return list<string>
 */
function pf_tv_eligible(array $pl): array
{
    unset($pl);
    return array_keys(pf_tv_weights());
}

function pf_tv_canon(string $pays, array $eligible): string
{
    $pays = pf_tv_current_country($pays);
    $fold = pf_tv_fold($pays);
    foreach ($eligible as $name) {
        if (pf_tv_fold($name) === $fold) {
            return $name;
        }
    }
    return '';
}

function pf_tv_flag_iso(string $pays): string
{
    $map = array(
        'suisse' => 'ch',
        'egypte' => 'eg',
        'algerie' => 'dz',
        'russie' => 'ru',
        'maroc' => 'ma',
        'coree du sud' => 'kr',
        'bresil' => 'br',
        'dubai' => 'jp',
        'turquie' => 'tr',
        'canada' => 'ca',
        'japon' => 'jp',
    );
    return $map[pf_tv_fold($pays)] ?? '';
}

function pf_tv_pick_country(string $code, array $eligible): string
{
    $weights = pf_tv_weights();
    $total = 0;
    foreach ($eligible as $name) {
        $total += (int) ($weights[$name] ?? 0);
    }
    if ($total < 1) {
        return '';
    }
    $n = abs(crc32($code)) % $total;
    foreach ($eligible as $name) {
        $n -= (int) ($weights[$name] ?? 0);
        if ($n < 0) {
            return $name;
        }
    }
    return (string) $eligible[count($eligible) - 1];
}

function pf_tv_photo_file(array $row, string $code): string
{
    $dir = pf_tv_dir();
    $stored = (string) ($row['photo_file'] ?? '');
    if ($stored !== '' && is_file($stored)) {
        return $stored;
    }
    foreach (array('jpg', 'jpeg', 'png', 'webp', 'gif') as $ext) {
        $cand = $dir . '/photos/' . $code . '.' . $ext;
        if (is_file($cand)) {
            return $cand;
        }
    }
    return '';
}

function pf_tv_inside(string $path, string $dir): bool
{
    $real = $path !== '' ? realpath($path) : false;
    $root = $dir !== '' ? realpath($dir) : false;
    if ($real === false || $root === false) {
        return false;
    }
    $real = str_replace('\\', '/', $real);
    $root = rtrim(str_replace('\\', '/', $root), '/');
    return strpos($real, $root . '/') === 0;
}

$pfTvAjax = strtolower(trim((string) ($_GET['ajax'] ?? $_POST['ajax'] ?? '')));
if ($pfTvAjax === 'mail_one' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
        echo json_encode(array('ok' => false, 'error' => 'Code TV invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        pf_sub_require('includes/PfTombola.php');
    } catch (Throwable $eReq) {
    }
    if (!class_exists('PfTombola', false) || !method_exists('PfTombola', 'sendSelectionMailByCode')) {
        echo json_encode(array('ok' => false, 'code' => $code, 'error' => 'Module e-mail Tombola indisponible.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $sent = PfTombola::sendSelectionMailByCode($code);
    echo json_encode(array(
        'ok' => !empty($sent['ok']),
        'code' => (string) ($sent['code'] ?? $code),
        'nom' => (string) ($sent['nom'] ?? ''),
        'email' => (string) ($sent['email'] ?? ''),
        'error' => !empty($sent['ok']) ? '' : trim((string) ($sent['error'] ?? 'Envoi e-mail refusé.')),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($pfTvAjax === 'rdv_slots' || ($pfTvAjax === 'rdv_book' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        pf_sub_require('includes/PfRdvBook.php');
    } catch (Throwable $eReq) {
    }
    if (!class_exists('PfRdvBook', false)) {
        echo json_encode(array('success' => false, 'message' => 'Module rendez-vous indisponible.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($pfTvAjax === 'rdv_slots') {
        $date = trim((string) ($_GET['date'] ?? $_POST['date'] ?? ''));
        $slots = array();
        $holiday = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            try {
                $slots = PfRdvBook::slotsForDate($date);
                $dt = DateTime::createFromFormat('Y-m-d', $date, new DateTimeZone('Africa/Kinshasa'));
                if ($dt instanceof DateTime) {
                    $holiday = PfRdvBook::holidayLabel($dt);
                }
            } catch (Throwable $eSlots) {
                $slots = array();
            }
        }
        echo json_encode(array(
            'success' => true,
            'date' => $date,
            'slots' => $slots,
            'holiday' => $holiday,
            'holidays' => PfRdvBook::rdcLegalHolidays(),
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $date = trim((string) ($_POST['date_rdv'] ?? ''));
    $heure = trim((string) ($_POST['heure_rdv'] ?? ''));
    if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
        echo json_encode(array('success' => false, 'message' => 'Code dossier invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $row = pf_tv_read($code);
    if (!is_array($row)) {
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $nom = trim((string) ($pl['nom_complet'] ?? ''));
    if ($nom === '') {
        $nom = trim((string) (($pl['prenom'] ?? '') . ' ' . ($pl['nom'] ?? '')));
    }
    if ($nom === '') {
        $nom = trim((string) ($row['nom'] ?? ''));
    }
    $email = trim((string) ($pl['email'] ?? ($row['email'] ?? '')));
    $tel = trim((string) ($pl['telephone'] ?? ($pl['whatsapp'] ?? ($row['telephone'] ?? ''))));
    if ($tel === '') {
        $tel = pf_tv_phone_in($pl);
    }
    $agent = pf_tv_provenance($row);
    $work = preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent) === 1 ? $agent : '';
    $booked = PfRdvBook::book(array(
        'nom' => $nom,
        'email' => $email,
        'telephone' => $tel,
        'objet' => 'Tombola Visa',
        'date_rdv' => $date,
        'heure_rdv' => $heure,
        'dossier' => $code,
        'message' => 'Rendez-vous pris par l’administration pour le dossier ' . $code,
        'work_agent' => $work,
    ), 'admin_tombola');
    echo json_encode($booked, JSON_UNESCAPED_UNICODE);
    exit;
}
if ($pfTvAjax === 'dossier' || $pfTvAjax === 'file' || $pfTvAjax === 'message' || $pfTvAjax === 'bloc' || $pfTvAjax === 'frais' || $pfTvAjax === 'fiche' || $pfTvAjax === 'presence' || $pfTvAjax === 'pays') {
    $code = strtoupper(trim((string) ($_GET['code'] ?? $_POST['code'] ?? '')));
    $row = pf_tv_read($code);
    $dir = pf_tv_dir();
    if ($pfTvAjax === 'file') {
        $kind = (string) ($_GET['kind'] ?? '');
        $path = '';
        if (is_array($row) && $kind === 'photo') {
            $path = pf_tv_photo_file($row, $code);
        } elseif (is_array($row) && $kind === 'preuve') {
            $stored = (string) ($row['preuve_paiement'] ?? '');
            if ($stored !== '' && is_file($stored)) {
                $path = $stored;
            } else {
                foreach (array('jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf') as $ext) {
                    $cand = $dir . '/preuves/' . $code . '.' . $ext;
                    if (is_file($cand)) {
                        $path = $cand;
                        break;
                    }
                }
            }
        } elseif ($kind === 'pdf') {
            foreach (array($dir . '/pdf/' . $code . '.pdf', $dir . '/pdf/Convocation-' . $code . '.pdf') as $cand) {
                if (is_file($cand)) {
                    $path = $cand;
                    break;
                }
            }
        }
        if (!pf_tv_inside($path, $dir)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Fichier introuvable.';
            exit;
        }
        $real = (string) realpath($path);
        $mime = 'application/octet-stream';
        if (function_exists('mime_content_type')) {
            $detected = mime_content_type($real);
            if (is_string($detected) && $detected !== '') {
                $mime = $detected;
            }
        }
        header('Content-Type: ' . $mime);
        $disp = $kind === 'pdf' ? 'attachment' : 'inline';
        header('Content-Disposition: ' . $disp . '; filename="' . basename($real) . '"');
        header('Content-Length: ' . (string) filesize($real));
        readfile($real);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!is_array($row)) {
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($pfTvAjax === 'message' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
        $row['auth_texte'] = trim((string) ($_POST['texte'] ?? ''));
        $row['allow_reply'] = (string) ($_POST['allow_reply'] ?? '') === '1';
        $row['allow_file'] = (string) ($_POST['allow_file'] ?? '') === '1';
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json !== false) {
            file_put_contents($dir . '/' . $code . '.json', $json, LOCK_EX);
        }
    }
    if ($pfTvAjax === 'pays' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
        $eligibleNow = pf_tv_eligible(is_array($row['payload'] ?? null) ? $row['payload'] : array());
        $want = pf_tv_canon(trim((string) ($_POST['pays'] ?? '')), $eligibleNow);
        $stamp = pf_tv_stamp($row);
        $ready = $stamp > 0 && (time() - $stamp) >= 86400 && in_array(pf_tv_bloc($row), array('approuve', 'non_presente'), true);
        $current = pf_tv_canon(trim((string) ($row['pays_attribue'] ?? '')), $eligibleNow);
        if (!$ready || $current === '') {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(array('success' => false, 'message' => 'Le pays attribué n’est pas encore disponible.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($want === '') {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(array('success' => false, 'message' => 'Choisissez un pays de la Tombola Visa.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($want === $current) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(array('success' => false, 'message' => 'Ce pays est déjà choisi.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $row['pays_attribue'] = $want;
        $row['pays_attribue_at'] = date('Y-m-d H:i:s');
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json !== false) {
            file_put_contents($dir . '/' . $code . '.json', $json, LOCK_EX);
        }
    }
    if ($pfTvAjax === 'bloc' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
        $next = strtolower(trim((string) ($_POST['bloc'] ?? '')));
        if ($next === 'supprime') {
            $row['tv_bloc'] = 'supprime';
            $row['status'] = 'supprime';
            if (trim((string) ($row['supprime_at'] ?? '')) === '') {
                $row['supprime_at'] = date('Y-m-d H:i:s');
            }
            pf_tv_send_deletion($row, $code);
            $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if ($json !== false) {
                file_put_contents($dir . '/' . $code . '.json', $json, LOCK_EX);
            }
        } elseif (in_array($next, array('traitement', 'refuse', 'approuve', 'non_presente'), true)) {
            $row['tv_bloc'] = $next;
            if ($next === 'approuve' && trim((string) ($row['approuve_at'] ?? '')) === '') {
                $row['approuve_at'] = date('Y-m-d H:i:s');
            }
            if ($next === 'approuve') {
                pf_tv_send_approval($row, $code);
            }
            if (in_array($next, array('approuve', 'non_presente'), true)) {
                $eligibleNow = pf_tv_eligible(is_array($row['payload'] ?? null) ? $row['payload'] : array());
                $kept = pf_tv_canon(trim((string) ($row['pays_attribue'] ?? '')), $eligibleNow);
                $row['pays_attribue'] = $kept !== '' ? $kept : pf_tv_pick_country($code, $eligibleNow);
            }
            $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if ($json !== false) {
                file_put_contents($dir . '/' . $code . '.json', $json, LOCK_EX);
            }
        }
    }
    if ($pfTvAjax === 'frais' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
        $paidNow = (string) ($_POST['paye'] ?? '') === '1';
        $row['frais_participation_paye'] = $paidNow;
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json !== false) {
            file_put_contents($dir . '/' . $code . '.json', $json, LOCK_EX);
        }
        $whoId = (string) ($_SESSION['pf_admin_user_id'] ?? '');
        $whoName = trim((string) ($_SESSION['pf_admin_name'] ?? ''));
        if ($whoName === '') {
            $whoName = 'Admin';
        }
        try {
            pf_sub_require('includes/PfAdminNotif.php');
        } catch (Throwable $e) {
        }
        if (class_exists('PfAdminNotif', false)) {
            PfAdminNotif::push(array(
                'type' => $paidNow ? 'tv_frais' : 'tv_frais_off',
                'title' => 'Frais de participation',
                'body' => $paidNow
                    ? ($whoName . ' à valider le frais de participation pour le dossier ' . $code)
                    : ($whoName . ' a désactivé le frais de participation pour le dossier ' . $code),
                'action' => 'ouvrir_admin',
                'ref' => '/tombola-visa.php',
                'actor_id' => $whoId,
                'actor_name' => $whoName,
            ));
        }
    }
    if ($pfTvAjax === 'fiche' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST' && is_array($row) && empty($row['frais_fiche_paye'])) {
        $row['frais_fiche_paye'] = true;
        $row['frais_fiche_at'] = date('Y-m-d H:i:s');
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json !== false) {
            file_put_contents($dir . '/' . $code . '.json', $json, LOCK_EX);
        }
        $agent = pf_tv_provenance($row);
        if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent) === 1) {
            try {
                pf_sub_require('includes/PfWorkNotif.php');
            } catch (Throwable $e) {
            }
            if (class_exists('PfWorkNotif', false)) {
                try {
                    $plNow = is_array($row['payload'] ?? null) ? $row['payload'] : array();
                    $usd = (int) pf_tv_fiche_usd((string) ($plNow['type'] ?? 'individuel'));
                    PfWorkNotif::push(
                        $agent,
                        'Tombola Visa',
                        'Votre client du dossier ' . $code . ' vient de payer le ' . $usd . '$ de frais pour la fiche',
                        'tv-fiche:' . $code
                    );
                } catch (Throwable $e) {
                }
            }
        }
    }
    $pfTvMailState = '';
    $pfTvMailDetail = '';
    $pfTvPresenceBlocked = false;
    $pfTvPresenceBlock = '';
    if ($pfTvAjax === 'presence' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST' && is_array($row)) {
        $lockDir = $dir . '/locks';
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $lockFh = @fopen($lockDir . '/' . $code . '.presence.lock', 'c');
        if (is_resource($lockFh)) {
            flock($lockFh, LOCK_EX);
        }
        $fresh = pf_tv_read($code);
        if (is_array($fresh)) {
            $row = $fresh;
        }
        $on = (string) ($_POST['on'] ?? '') === '1';
        $alreadyOn = !empty($row['presence_ok']);
        $feesReady = !empty($row['frais_fiche_paye']) && !empty($row['frais_participation_paye']);
        $sentTs = strtotime((string) ($row['presence_doc_sent_at'] ?? ''));
        $duplicate = $on && $alreadyOn && $sentTs !== false && (time() - $sentTs) < 120;
        if ($on && !$alreadyOn && !$feesReady) {
            $pfTvPresenceBlocked = true;
            $missing = array();
            if (empty($row['frais_fiche_paye'])) {
                $missing[] = 'Frais de fiche';
            }
            if (empty($row['frais_participation_paye'])) {
                $missing[] = 'Frais de participation';
            }
            $pfTvPresenceBlock = count($missing) === 1
                ? ('Activez d’abord ' . $missing[0] . '.')
                : 'Activez d’abord Frais de fiche et Frais de participation.';
        } elseif (!$duplicate) {
            $row['presence_ok'] = $on;
            if ($on) {
                $row['presence_at'] = date('Y-m-d H:i:s');
                $row['tv_bloc'] = 'approuve';
                if (trim((string) ($row['approuve_at'] ?? '')) === '') {
                    $row['approuve_at'] = (string) $row['presence_at'];
                }
                $plNow = is_array($row['payload'] ?? null) ? $row['payload'] : array();
                $eligibleNow = pf_tv_eligible($plNow);
                $paysNow = pf_tv_canon(trim((string) ($row['pays_attribue'] ?? '')), $eligibleNow);
                if ($paysNow === '') {
                    $paysNow = pf_tv_pick_country($code, $eligibleNow);
                }
                if ($paysNow !== '') {
                    $row['pays_attribue'] = $paysNow;
                }
                unset($row['presence_doc_error']);
            } elseif (strtolower(trim((string) ($row['tv_bloc'] ?? ''))) === 'approuve') {
                unset($row['tv_bloc']);
            }
        }
        if (!$pfTvPresenceBlocked) {
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json !== false) {
            file_put_contents($dir . '/' . $code . '.json', $json, LOCK_EX);
        }
        if ($duplicate) {
            $pfTvMailState = 'sent';
            $pfTvMailDetail = 'Document déjà envoyé à ' . trim((string) ((is_array($row['payload'] ?? null) ? $row['payload'] : array())['email'] ?? '')) . '.';
        } elseif ($on) {
            try {
                pf_sub_require('includes/PfTombolaPresenceDoc.php');
                if (!class_exists('PfTombolaPresenceDoc', false)) {
                    throw new RuntimeException('Le document Présence est indisponible.');
                }
                $sentDoc = PfTombolaPresenceDoc::send($row, $code);
                $row['presence_doc_sent_at'] = date('c');
                $row['presence_doc_file'] = (string) ($sentDoc['file'] ?? '');
                unset($row['presence_doc_error']);
                $savedDoc = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                if ($savedDoc !== false) {
                    file_put_contents($dir . '/' . $code . '.json', $savedDoc, LOCK_EX);
                }
                $pfTvMailState = 'sent';
                $pfTvMailDetail = (string) ($sentDoc['detail'] ?? 'Document PDF envoyé.');
            } catch (Throwable $e) {
                $public = class_exists('PfTombolaPresenceDoc', false)
                    ? PfTombolaPresenceDoc::publicError($e)
                    : 'L’e-mail n’a pas pu être envoyé.';
                $row['presence_doc_error'] = $public;
                $savedDoc = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                if ($savedDoc !== false) {
                    file_put_contents($dir . '/' . $code . '.json', $savedDoc, LOCK_EX);
                }
                $pfTvMailState = 'failed';
                $pfTvMailDetail = $public;
            }
        }
        }
        if (is_resource($lockFh)) {
            flock($lockFh, LOCK_UN);
            fclose($lockFh);
        }
        if ($on && !$duplicate && !$pfTvPresenceBlocked) {
            $whoId = (string) ($_SESSION['pf_admin_user_id'] ?? '');
            $whoName = trim((string) ($_SESSION['pf_admin_name'] ?? ''));
            if ($whoName === '') {
                $whoName = 'Admin';
            }
            try {
                pf_sub_require('includes/PfAdminNotif.php');
            } catch (Throwable $e) {
            }
            if (class_exists('PfAdminNotif', false)) {
                PfAdminNotif::push(array(
                    'id' => 'tv-presence:' . $code . ':' . date('YmdHis'),
                    'type' => 'tv_presence',
                    'title' => 'Tombola Visa',
                    'body' => 'Vous venez de valider la présence du client Tombola Visa numéro ' . $code,
                    'action' => 'ouvrir_admin',
                    'ref' => '/tombola-visa.php',
                    'actor_id' => $whoId,
                    'actor_name' => $whoName,
                ));
            }
            $agent = pf_tv_provenance($row);
            if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent) === 1) {
                try {
                    pf_sub_require('includes/PfWorkNotif.php');
                } catch (Throwable $e) {
                }
                if (class_exists('PfWorkNotif', false)) {
                    try {
                        PfWorkNotif::push(
                            $agent,
                            'Tombola Visa',
                            'L’administration Paisible Fly vient de confirmer le passage de votre client enregistré sous le numéro ' . $code,
                            'tv-presence:' . $code . ':' . date('YmdHis')
                        );
                    } catch (Throwable $e) {
                    }
                }
            }
        }
    }
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $type = (string) ($pl['type'] ?? 'individuel');
    $bloc = pf_tv_bloc($row);
    $statusMap = array(
        'nouveaux' => array('Nouveau', 'is-new'),
        'traitement' => array('En cours', ''),
        'non_presente' => array('Sélectionné', 'is-done'),
        'approuve' => array('Approuvé', 'is-done'),
        'refuse' => array('Refusé', 'is-no'),
        'supprime' => array('Supprimé', 'is-no'),
    );
    $st = $statusMap[$bloc] ?? array('Nouveau', 'is-new');
    $photo = pf_tv_photo_file($row, $code);
    $pdf = '';
    foreach (array($dir . '/pdf/' . $code . '.pdf', $dir . '/pdf/Convocation-' . $code . '.pdf') as $cand) {
        if (is_file($cand)) {
            $pdf = $cand;
            break;
        }
    }
    $showDest = in_array($bloc, array('approuve', 'non_presente'), true);
    $eligible = pf_tv_eligible($pl);
    $weights = pf_tv_weights();
    $pays = pf_tv_canon(trim((string) ($row['pays_attribue'] ?? '')), $eligible);
    if ($showDest && $pays === '') {
        $pays = pf_tv_pick_country($code, $eligible);
    }
    if ($showDest && (string) ($row['pays_attribue'] ?? '') !== $pays) {
        $row['pays_attribue'] = $pays;
        $saved = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($saved !== false) {
            file_put_contents($dir . '/' . $code . '.json', $saved, LOCK_EX);
        }
    }
    $fichePaid = !empty($row['frais_fiche_paye']);
    $partPaid = !empty($row['frais_participation_paye']);
    $prices = pf_tv_prices($type, $fichePaid, $partPaid);
    $frais = pf_tv_frais_parts($type, $partPaid);
    $profilBits = array(
        'Travail ' . (pf_tv_is_oui((string) ($pl['travail'] ?? '')) ? 'Oui' : 'Non'),
        'Passeport ' . (pf_tv_is_oui((string) ($pl['passeport'] ?? '')) ? 'Oui' : 'Non'),
        'Voyage ' . (pf_tv_is_oui((string) ($pl['voyage'] ?? '')) ? 'Oui' : 'Non'),
    );
    if ($pfTvMailState === '' && !empty($row['presence_ok']) && trim((string) ($row['presence_doc_sent_at'] ?? '')) === '' && trim((string) ($row['presence_doc_error'] ?? '')) !== '') {
        $pfTvMailState = 'failed';
        $pfTvMailDetail = trim((string) $row['presence_doc_error']);
    }
    $pfTvPresenceDeadline = 0;
    if (!empty($row['presence_ok']) || $bloc === 'approuve') {
        $clockRaw = trim((string) ($row['presence_at'] ?? ''));
        if ($clockRaw === '') {
            $clockRaw = trim((string) ($row['approuve_at'] ?? ''));
        }
        $clockStart = $clockRaw !== '' ? strtotime($clockRaw) : false;
        if ($clockStart) {
            $pfTvPresenceDeadline = $clockStart + (14 * 86400);
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(array(
        'success' => true,
        'delete_wa' => !empty($row['tv_wa_delete_ok']),
        'presence_blocked' => $pfTvPresenceBlocked,
        'presence_block' => $pfTvPresenceBlock,
        'dossier' => array(
            'code' => $code,
            'nom' => trim((string) ($pl['nom_complet'] ?? ($row['nom'] ?? ''))),
            'email' => trim((string) ($pl['email'] ?? '')),
            'telephone' => trim((string) ($pl['telephone'] ?? '')),
            'naissance' => trim((string) ($pl['naissance'] ?? '')),
            'genre' => trim((string) ($pl['sexe'] ?? '')),
            'etat_civil' => trim((string) ($pl['etat_civil'] ?? '')),
            'passeport' => (pf_tv_is_oui((string) ($pl['passeport'] ?? '')) && trim((string) ($pl['passeport_numero'] ?? '')) !== '') ? trim((string) ($pl['passeport_numero'] ?? '')) : '',
            'destination' => $showDest ? $pays : '',
            'dest_flag' => ($showDest && $pays !== '') ? pf_tv_flag_iso($pays) : '',
            'dest_pct' => ($pays !== '' && isset($weights[$pays])) ? (int) $weights[$pays] : 0,
            'show_dest' => $showDest,
            'pays_change_ok' => $showDest && $pays !== '' && pf_tv_stamp($row) > 0 && (time() - pf_tv_stamp($row)) >= 86400,
            'pays_options' => array_keys(pf_tv_weights()),
            'profil' => implode(' · ', $profilBits),
            'bloc' => $bloc,
            'type' => trim((string) ($pl['type_label'] ?? '')),
            'provenance' => pf_tv_provenance($row),
            'soumission' => trim((string) ($pl['date_candidature'] ?? '')),
            'prix' => $prices['prix'],
            'prix_total' => $prices['prix_total'],
            'reste' => $prices['reste'],
            'frais_montant' => $frais[0],
            'frais_suite' => $frais[1],
            'frais_paid' => $partPaid,
            'fiche_paid' => $fichePaid,
            'presence_ok' => !empty($row['presence_ok']),
            'presence_deadline' => $pfTvPresenceDeadline,
            'presence_mail' => $pfTvMailState,
            'presence_mail_detail' => $pfTvMailDetail,
            'presence_doc_sent' => ($sentNice = trim((string) ($row['presence_doc_sent_at'] ?? ''))) !== '' && ($sentTsShow = strtotime($sentNice)) ? date('d/m/Y H:i', $sentTsShow) : '',
            'status_label' => $st[0],
            'status_class' => $st[1],
            'has_photo' => $photo !== '',
            'has_pdf' => $pdf !== '',
            'has_preuve' => trim((string) ($row['preuve_paiement'] ?? '')) !== '' && is_file((string) ($row['preuve_paiement'] ?? '')),
            'auth_texte' => (string) ($row['auth_texte'] ?? ''),
            'allow_reply' => !empty($row['allow_reply']),
            'allow_file' => !empty($row['allow_file']),
        ),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

$tv = pf_tv_pack();
$c = $tv['counts'];
$tvJson = json_encode($tv['lists'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
if ($tvJson === false) {
    $tvJson = '{}';
}
$pageTitle = 'Tombola Visa';
$pageSub = 'Inscriptions';
$pageNav = 'services';
$pageService = 'tombola';
require __DIR__ . '/layout/header.php';
?>
<style>
.tv-find{position:relative;z-index:30;max-width:920px;width:100%;margin:0 0 1rem}
.tv-find-bar{display:flex;align-items:center;gap:.7rem;background:#fff;border:1px solid #e8eef7;border-radius:1rem;padding:.75rem 1rem;box-shadow:0 8px 22px rgba(15,40,80,.08)}
.tv-find-bar i{color:#0b3d6e;font-size:1rem}
.tv-find-bar input{flex:1;min-width:0;border:0;outline:none;background:transparent;font:inherit;font-size:.98rem;color:#0f172a}
.tv-find-bar input::placeholder{color:#94a3b8}
.tv-find-list{position:absolute;left:0;right:0;top:calc(100% + 6px);z-index:40;background:#fff;border:1px solid #e2e8f0;border-radius:1rem;box-shadow:0 16px 40px rgba(15,40,80,.16);max-height:340px;overflow:auto;padding:.35rem}
.tv-find-list[hidden]{display:none !important}
.tv-find-row{display:grid;grid-template-columns:auto 1fr;gap:.12rem .75rem;width:100%;text-align:left;border:0;background:transparent;border-radius:.75rem;padding:.6rem .75rem;font:inherit;cursor:pointer;color:inherit}
.tv-find-row:hover{background:#eff6ff}
.tv-find-code{font-weight:900;color:#0b3d6e}
.tv-find-bloc{justify-self:end;font-size:.72rem;font-weight:800;color:#64748b}
.tv-find-sub{grid-column:1 / -1;font-size:.82rem;color:#334155}
.tv-find-empty{margin:0;padding:.75rem .85rem;color:#64748b;font-size:.86rem}
.tv-blocs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem;max-width:920px;width:100%}
.hub-bloc{--bloc-accent:#0b3d6e;position:relative;background:#fff;border-radius:1rem;border:1px solid #e8eef7;padding:1.15rem 1rem 1rem 1.15rem;min-height:108px;overflow:hidden;box-shadow:0 8px 22px rgba(15,40,80,.08);cursor:pointer}
.hub-bloc::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--bloc-accent)}
.hub-bloc::after{content:'';position:absolute;left:0;right:0;bottom:0;height:4px;background:linear-gradient(90deg,var(--bloc-accent),transparent 85%)}
.hub-bloc-tag{position:absolute;top:0;left:0;padding:.28rem .65rem;border-radius:0 0 .75rem 0;font-size:.62rem;font-weight:900;letter-spacing:.06em;color:#fff;background:var(--bloc-accent)}
.hub-bloc-body{display:flex;align-items:center;gap:.75rem;margin-top:1.35rem}
.hub-bloc-ico{width:2.6rem;height:2.6rem;border-radius:.85rem;display:inline-flex;align-items:center;justify-content:center;font-size:1.25rem;color:var(--bloc-accent);background:#f8fafc}
.hub-bloc-label{flex:1;font-size:.92rem;font-weight:800;color:var(--bloc-accent);line-height:1.25}
.hub-bloc-num{font-size:1.65rem;font-weight:900;color:var(--bloc-accent)}
.hub-bloc.is-on{outline:2px solid var(--bloc-accent);outline-offset:2px}
.b-tv-new{--bloc-accent:#2563eb}
.b-tv-np{--bloc-accent:#f97316}
.b-tv-go{--bloc-accent:#0ea5e9}
.b-tv-no{--bloc-accent:#e11d48}
.b-tv-del{--bloc-accent:#b91c1c}
.b-tv-ok{--bloc-accent:#22c55e}
#modal-hub-list{display:none;position:fixed;inset:0;z-index:280;align-items:center;justify-content:center;padding:1rem}
#modal-hub-list.is-on{display:flex}
.hub-list-veil{position:absolute;inset:0;background:rgba(2,12,27,.55);backdrop-filter:blur(3px)}
.hub-list-panel{position:relative;z-index:1;width:min(640px,100%);max-height:min(82vh,720px);background:#fff;border-radius:1.15rem;box-shadow:0 24px 60px rgba(2,12,27,.28);display:flex;flex-direction:column;overflow:hidden}
.hub-list-head{padding:1rem 1.15rem .85rem;border-bottom:1px solid #e2e8f0;display:flex;align-items:flex-start;gap:.75rem}
.hub-list-head h3{margin:0;font-size:1.05rem;font-weight:900;color:#0b3d6e}
.hub-list-head p{margin:.2rem 0 0;font-size:.8rem;color:#64748b}
.hub-list-close{margin-left:auto;color:#94a3b8;font-size:1.15rem;background:transparent;border:0;cursor:pointer}
.hub-list-body{overflow:auto;padding:.65rem .85rem .85rem;flex:1}
.hub-list-row{display:grid;grid-template-columns:1fr auto;gap:.35rem .75rem;padding:.7rem .75rem;border:1px solid #e2e8f0;border-radius:.75rem;margin-bottom:.5rem;background:#f8fafc;width:100%;text-align:left;font:inherit;cursor:pointer;text-decoration:none;color:inherit}
.tv-list-tools{display:flex;flex-direction:column;gap:.55rem;padding:.65rem .85rem .35rem;border-bottom:1px solid #e8eef5;background:#fff}
.tv-search{width:100%;border:1px solid #cbd5e1;border-radius:.65rem;padding:.55rem .75rem;font:inherit;font-size:.92rem}
.tv-search:focus{outline:2px solid #0b3d6e33;border-color:#0b3d6e}
.tv-list-foot{display:flex;flex-direction:column;gap:.45rem;padding:.75rem .85rem .9rem;border-top:1px solid #e8eef5;background:#f8fafc}
.tv-mail-btn{display:inline-flex;align-items:center;justify-content:center;gap:.45rem;width:100%;border:0;border-radius:.75rem;padding:.75rem 1rem;background:#0b3d6e;color:#fff;font:inherit;font-weight:800;cursor:pointer;box-shadow:0 8px 18px rgba(11,61,110,.28)}
.tv-mail-btn:hover{filter:brightness(1.05)}
.tv-mail-btn:disabled{opacity:.55;cursor:not-allowed;box-shadow:none}
.tv-mail-status{min-height:1.2em;font-size:.86rem;color:#334155;font-weight:600}
.tv-mail-status.is-err{color:#b91c1c}
.tv-mail-status.is-ok{color:#047857}
.hub-list-row:hover{border-color:#93c5fd;background:#eff6ff}
.hub-list-code{font-weight:900;color:#0b3d6e;font-size:.88rem}
.hub-list-name{font-weight:750;color:#0f172a}
.hub-list-meta{font-size:.74rem;color:#64748b;grid-column:1/-1}
.hub-list-prov{font-size:.74rem;font-weight:800;color:#0b3d6e;grid-column:1/-1}
.hub-list-open{font-size:.72rem;font-weight:800;color:#2563eb}
.hub-list-empty{text-align:center;color:#94a3b8;padding:1.5rem}
.tv-back{border:0;background:#eff6ff;color:#1d4ed8;border-radius:.7rem;padding:.4rem .75rem;font-weight:800;cursor:pointer;margin-bottom:.7rem}
.visa-pro{display:flex;flex-direction:column;gap:.85rem}
.visa-auth{display:inline-flex;align-items:center;gap:6px;align-self:flex-start;background:#d1fae5;color:#047857;border-radius:999px;padding:7px 12px;font-size:.72rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase}
.visa-auth svg{width:16px;height:16px}
.visa-banner{display:flex;align-items:center;gap:.85rem;background:linear-gradient(100deg,#1d4ed8 0%,#2563eb 55%,#1e40af 100%);color:#fff;border-radius:1.1rem;padding:.9rem 1rem;box-shadow:0 12px 26px rgba(29,78,216,.28)}
.visa-book{width:58px;height:72px;flex:0 0 auto;border-radius:8px;background:#0b2a6b;border:2px solid #f5c542;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;color:#f5c542}
.visa-book svg{width:34px;height:34px}
.visa-book b{font-size:8px;letter-spacing:.08em}
.visa-code{min-width:0;display:flex;flex-direction:column}
.visa-code span{font-size:.78rem;font-weight:800;letter-spacing:.16em}
.visa-code strong{font-size:1.45rem;letter-spacing:.03em;line-height:1.1}
.visa-rows{background:#fff;border:1px solid #e6eef8;border-radius:1rem;overflow:hidden}
.visa-row{display:grid;grid-template-columns:22px 7.2rem minmax(0,1fr);gap:.55rem;align-items:center;padding:.7rem .8rem;border-bottom:1px solid #eef3f9}
.visa-row:last-child{border-bottom:0}
.visa-ico{color:#334155;display:grid}
.visa-ico svg{width:18px;height:18px}
.visa-lab{color:#64748b;font-weight:700;font-size:.86rem}
.visa-row strong{text-align:right;color:#0f2744;font-weight:800;overflow-wrap:anywhere}
.visa-pill{justify-self:end;display:inline-flex;border-radius:999px;padding:6px 12px;color:#fff!important;background:#f97316;font-size:.82rem}
.visa-pill.is-ok{background:#16a34a}
.visa-pill.is-no{background:#e11d48}
.visa-note{display:flex;align-items:center;gap:.7rem;background:linear-gradient(180deg,#ecfdf5,#f0fdf4);border:1px solid #bbf7d0;border-radius:1rem;padding:.75rem .85rem}
.visa-shield{width:42px;height:42px;border-radius:12px;background:#dcfce7;color:#16a34a;display:grid;place-items:center;flex:0 0 42px}
.visa-shield svg{width:22px;height:22px}
.visa-note strong{color:#166534;font-size:.9rem}
#tv-detail[hidden],.tv-blocs[hidden]{display:none!important}
#tv-detail{max-width:1100px}
.tv-detail-head{display:flex;justify-content:space-between;gap:1rem;align-items:center;margin:0 0 .8rem}
.tv-detail-head strong{color:#0b3d6e;font-size:1.35rem;font-weight:900;letter-spacing:.04em}
.tv-detail-head button{background:#0b3d6e;border:0;color:#fff;border-radius:.7rem;padding:.45rem .9rem;font-weight:800;cursor:pointer}
.tv-detail-head button#tv-detail-delete{background:#b91c1c}
.pp-dossier-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:.9rem}
.pp-col{position:relative;display:flex;flex-direction:column;border:1px solid rgba(148,163,184,.28);border-radius:1.15rem;background:linear-gradient(165deg,#fff,#f8fbff);padding:.85rem .9rem 1rem;box-shadow:0 12px 28px rgba(11,61,110,.07)}
.pp-col::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,#0b3d6e,#0ea5e9 55%,#14b8a6)}
.pp-col.docs::before{background:linear-gradient(90deg,#0f766e,#0891b2 50%,#2563eb)}
.pp-col h3{margin:0 0 .55rem;color:#0b3d6e;font-size:.95rem}
.visa-id{display:flex;align-items:center;gap:.7rem;margin-bottom:.45rem;padding-bottom:.45rem;border-bottom:1px solid #e2e8f0;flex-wrap:wrap}
.visa-id img{width:3.4rem;height:3.4rem;border-radius:.9rem;object-fit:cover;border:2px solid #bae6fd}
.visa-id-meta{min-width:0;flex:1}
.visa-id-meta b{display:block;color:#0b3d6e;font-size:.95rem}
.visa-id-meta span{display:block;color:#64748b;font-size:.75rem;font-weight:650}
.visa-id-price{margin-left:auto;text-align:right;padding:.35rem .55rem;border:1.5px solid #0b3d6e;border-radius:.45rem;background:#f8fafc}
.visa-id-price small{display:block;color:#64748b;font-size:.62rem;font-weight:800;text-transform:uppercase}
.visa-id-price b{display:block;color:#0b3d6e;font-size:1.05rem}
.pp-info-row{display:grid;grid-template-columns:minmax(0,42%) minmax(0,1fr);gap:.2rem .5rem;align-items:center;padding:.22rem .3rem;font-size:.8rem}
.pp-info-row .k{color:#64748b;font-weight:700;font-size:.65rem;letter-spacing:.02em;text-transform:uppercase}
.pp-info-row .v{color:#0f172a;font-weight:750}
.pp-status-pill{display:inline-flex;padding:.15rem .55rem;border-radius:999px;font-size:.72rem;font-weight:800;background:#ffedd5;color:#c2410c}
.pp-status-pill.is-done{background:#d1fae5;color:#047857}
.pp-status-pill.is-new{background:#dbeafe;color:#1d4ed8}
.pp-status-pill.is-no{background:#ffe4e6;color:#be123c}
.tv-flag{width:22px;height:16px;object-fit:cover;border-radius:2px;vertical-align:-3px;margin-right:.35rem;box-shadow:0 0 0 1px rgba(15,23,42,.12)}
.tv-due{color:#dc2626;font-weight:800}
.tv-paid{color:#1d4ed8;font-weight:800}
.tv-prov{color:#1d4ed8;font-weight:800;text-decoration:none}
.tv-prov:hover{text-decoration:underline}
.tv-match{color:#047857;font-weight:800}
.tv-miss{color:#be123c;font-weight:800}
.visa-id img.tv-zoomable{cursor:zoom-in}
#tv-zoom{position:fixed;inset:0;z-index:80;display:flex;align-items:center;justify-content:center;background:rgba(8,16,48,.72);padding:24px}
#tv-zoom[hidden]{display:none!important}
#tv-zoom img{max-width:min(92vw,920px);max-height:78vh;border-radius:16px;transform-origin:center;transition:transform .12s ease;box-shadow:0 20px 50px rgba(0,0,0,.35)}
.tv-zoom-tools{position:absolute;top:16px;right:16px;display:flex;gap:.4rem}
.tv-zoom-tools button{border:0;border-radius:999px;min-width:42px;height:42px;background:#fff;color:#0b3d6e;font-weight:800;cursor:pointer}
.tv-st-btns,.tv-pay-btns{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.55rem;margin:.75rem 0 0}
.tv-st-btn,.tv-pay-btn{border:0;border-radius:999px;min-height:46px;background:#94a3b8;color:#fff;font-weight:800;cursor:pointer}
.tv-st-btn.is-on{background:#0b3d6e}
.tv-st-btn.is-busy,.tv-pay-btn.is-busy{pointer-events:none}
.tv-st-btn .tv-spin,.tv-pay-btn .tv-spin{display:inline-block;width:16px;height:16px;border:2px solid rgba(255,255,255,.45);border-top-color:#fff;border-radius:50%;animation:tv-spin .7s linear infinite;vertical-align:middle}
@keyframes tv-spin{to{transform:rotate(360deg)}}
.tv-pay-btn.is-on{background:#16a34a}
.tv-flip{display:flex;gap:.55rem;align-items:flex-start;margin:.85rem 0 .1rem;flex-wrap:wrap}
.tv-flip-unit{width:68px;text-align:center}
.tv-flip-card{position:relative;height:68px;border-radius:12px;background:#fff;box-shadow:0 8px 18px rgba(15,40,80,.12);display:flex;align-items:center;justify-content:center;font-size:1.85rem;font-weight:900;letter-spacing:.02em;font-variant-numeric:tabular-nums;color:#16a34a}
.tv-flip-card::after{content:"";position:absolute;left:8px;right:8px;top:50%;height:1px;background:rgba(15,23,42,.14)}
.tv-flip-unit small{display:block;margin-top:.32rem;font-size:.62rem;letter-spacing:.1em;color:#94a3b8;font-weight:800}
.tv-flip.is-warn .tv-flip-card{color:#dc2626;animation:tv-flip-blink 1s steps(2,end) infinite}
.tv-flip.is-end .tv-flip-card{color:#dc2626;animation:none}
@keyframes tv-flip-blink{50%{opacity:.2}}
.tv-pay-btn.is-locked{opacity:.55;cursor:not-allowed}
.tv-st-btn.is-locked{opacity:.55;cursor:not-allowed}
#tv-pays-pop{position:fixed;inset:0;z-index:92;display:none;align-items:center;justify-content:center;padding:18px;background:rgba(8,16,48,.45)}
#tv-pays-pop.is-on{display:flex}
.tv-pays-card{width:min(460px,100%);background:#fff;border-radius:18px;padding:18px 16px 16px;box-shadow:0 18px 44px rgba(11,61,110,.28)}
.tv-pays-card h3{margin:0 0 .35rem;color:#0b3d6e}
.tv-pays-card p{margin:0 0 .8rem;color:#475569;font-weight:700;font-size:.86rem}
.tv-pays-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.45rem}
.tv-pays-list button{display:flex;align-items:center;gap:.45rem;border:1px solid #e2e8f0;background:#f8fafc;border-radius:.8rem;padding:.55rem .65rem;font:inherit;font-weight:800;color:#0b3d6e;cursor:pointer;text-align:left}
.tv-pays-list button.is-on{background:#e2e8f0;color:#475569;border-color:#cbd5e1;cursor:not-allowed}
.tv-pays-list button.is-on small{margin-left:auto;font-size:.68rem;font-weight:800;color:#64748b}
.tv-pays-list img{width:22px;height:16px;object-fit:cover;border-radius:2px}
#pf-load.pf-ld-overlay{display:none}
#pf-load.pf-ld-overlay.is-on{display:flex}
.tv-mail-ok,.tv-mail-bad,.tv-mail-note{margin:0 0 .85rem;padding:.75rem .9rem;border-radius:.8rem;font-weight:700;line-height:1.4}
.tv-mail-ok{background:#ecfdf3;color:#166534;border:1px solid #86efac}
.tv-mail-bad{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
.tv-mail-note{background:#f8fafc;color:#475569;border:1px solid #e2e8f0;font-weight:600}
#tv-pay-pop{position:fixed;inset:0;z-index:90;display:none;align-items:center;justify-content:center;padding:18px;background:rgba(8,16,48,.45)}
#tv-pay-pop.is-on{display:flex}
.tv-pay-card{width:min(420px,100%);background:#fff;border-radius:18px;padding:22px 18px 16px;text-align:center;box-shadow:0 18px 44px rgba(11,61,110,.28)}
.tv-pay-card p{margin:0 0 16px;color:#0b3d6e;font-weight:750;line-height:1.4}
.tv-pay-actions{display:flex;gap:10px}
.tv-pay-actions[hidden],#tv-pay-done[hidden]{display:none !important}
.tv-pay-actions button{flex:1;min-height:44px;border:0;border-radius:999px;color:#fff;font-weight:800;cursor:pointer}
#tv-pay-ok,#tv-pay-done{background:#16a34a}
#tv-pay-no{background:#64748b}
#tv-pay-done{display:block;width:100%;min-height:44px;border:0;border-radius:999px;color:#fff;font-weight:800;cursor:pointer}
#tv-rdv-pop{position:fixed;inset:0;z-index:95;display:none;align-items:center;justify-content:center;padding:18px;background:rgba(8,16,48,.45)}
#tv-rdv-pop.is-on{display:flex}
.tv-rdv-card{width:min(460px,100%);max-height:min(92vh,720px);overflow:auto;background:#fff;border-radius:18px;padding:18px 16px 16px;box-shadow:0 18px 44px rgba(11,61,110,.28)}
.tv-rdv-card h3{margin:0;color:#0b3d6e}
.tv-rdv-who{margin:.2rem 0 .75rem;color:#475569;font-size:.82rem;font-weight:700}
.tv-rdv-nav{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.35rem}
.tv-rdv-nav strong{color:#0b3d6e;text-transform:capitalize;font-size:.95rem}
.tv-rdv-nav button{border:1px solid #cbd5e1;background:#fff;border-radius:8px;width:32px;height:32px;cursor:pointer;font-weight:800;color:#0b3d6e}
.tv-rdv-dow,.tv-rdv-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px}
.tv-rdv-dow span{text-align:center;font-size:.65rem;font-weight:800;color:#94a3b8;text-transform:uppercase}
.tv-rdv-cell{border:1px solid #e2e8f0;background:#f8fafc;border-radius:8px;min-height:36px;font-size:.78rem;font-weight:750;cursor:pointer;color:#0f172a}
.tv-rdv-cell.is-out,.tv-rdv-cell.is-closed{opacity:.35;cursor:not-allowed;background:#f1f5f9}
.tv-rdv-cell.is-today{box-shadow:inset 0 0 0 1.5px #0ea5e9}
.tv-rdv-cell.is-sel{background:linear-gradient(135deg,#0b3d6e,#1565c0);color:#fff;border-color:#0b3d6e}
.tv-rdv-slots{display:flex;flex-wrap:wrap;gap:.4rem;margin:.7rem 0 .45rem;min-height:42px}
.tv-rdv-slot{border:1px solid #cbd5e1;background:#fff;border-radius:999px;padding:.35rem .7rem;font-weight:800;font-size:.78rem;cursor:pointer;color:#0b3d6e}
.tv-rdv-slot.is-on{background:#0b3d6e;color:#fff;border-color:#0b3d6e}
.tv-rdv-note{margin:0 0 .55rem;min-height:1.1em;font-size:.78rem;font-weight:700;color:#be123c}
.tv-rdv-note.is-ok{color:#15803d}
.tv-rdv-actions{display:flex;gap:10px}
.tv-rdv-actions button{flex:1;min-height:44px;border:0;border-radius:999px;color:#fff;font-weight:800;cursor:pointer}
#tv-rdv-ok{background:#16a34a}
#tv-rdv-ok:disabled{opacity:.55;cursor:not-allowed}
#tv-rdv-no{background:#64748b}
.tv-io-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:.9rem;margin-top:.85rem}
.tv-io{background:#fff;border:1px solid #e2e8f0;border-radius:1.1rem;padding:.95rem 1rem 1.1rem}
.tv-io h3{margin:0;color:#0b3d6e}
.tv-io.msg{border-color:#bbf7d0}
.tv-io.msg h3{color:#047857}
.tv-io-top{display:flex;justify-content:space-between;align-items:center;gap:.6rem;margin-bottom:.7rem}
.tv-dl{background:#e2e8f0;color:#334155;border-radius:999px;padding:.4rem .8rem;font-weight:800;font-size:.75rem;text-decoration:none}
.tv-io p{margin:.45rem 0;color:#334155;font-size:.9rem}
.tv-io p b{display:block;margin-bottom:.15rem}
.tv-msg-box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:.8rem;padding:.7rem .8rem;margin:.55rem 0 .8rem}
.tv-msg-box span{display:block;color:#64748b;font-size:.75rem}
.tv-msg-box b{color:#0f172a}
.pp-docs-stack{display:flex;flex-direction:column;gap:.65rem;margin-bottom:.65rem}
.pp-doc-card{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:.65rem .75rem;align-items:center;border:1px solid #e2e8f0;border-radius:1rem;padding:.75rem .85rem;background:#fff}
.pp-doc-card.is-missing{opacity:.72}
.pp-doc-ico{width:2.4rem;height:2.4rem;border-radius:.8rem;display:inline-flex;align-items:center;justify-content:center;background:#e0f2fe;color:#0369a1}
.pp-doc-title{font-weight:800;color:#0b3d6e;font-size:.86rem}
.pp-doc-meta{margin:.15rem 0 0;font-size:.74rem;color:#64748b}
.pp-doc-dl{color:#0369a1;font-size:.75rem;font-weight:800;text-decoration:none}
.pp-doc-dl.is-off{color:#94a3b8;pointer-events:none}
.tv-auth{background:linear-gradient(180deg,#faf5ff,#fff);border:1px solid #e9d5ff;border-radius:.9rem;padding:.65rem .7rem}
.tv-auth h4{margin:0 0 .5rem;color:#6d28d9;font-size:.78rem;font-weight:900;letter-spacing:.06em;text-transform:uppercase}
.tv-auth-checks{display:grid;grid-template-columns:1fr 1fr;gap:.4rem;margin-bottom:.5rem}
.tv-chk{display:flex;align-items:flex-start;gap:.4rem;border:1px solid #e9d5ff;border-radius:.65rem;padding:.4rem .5rem;background:#fff;margin:0}
.tv-chk b{display:block;font-size:.76rem}
.tv-chk small{display:block;font-size:.65rem;color:#64748b;font-weight:600}
.tv-auth-grid{display:grid;grid-template-columns:1.2fr .9fr;gap:.5rem}
.tv-auth-grid textarea{width:100%;min-height:64px;border:1px solid #ddd6fe;border-radius:.6rem;padding:.45rem .55rem;font:inherit;font-size:.8rem}
.tv-auth-save{margin-top:.55rem;width:100%;border:0;border-radius:.7rem;padding:.55rem .8rem;font-weight:900;font-size:.78rem;color:#fff;background:#10b981;cursor:pointer}
.tv-auth-status{margin:.35rem 0 0;text-align:center;font-size:.72rem;font-weight:700;color:#64748b}
.tv-auth-status.ok{color:#15803d}
@media(max-width:900px){.tv-blocs,.pp-dossier-grid,.tv-auth-checks,.tv-auth-grid{grid-template-columns:1fr}}
@media(max-width:900px){.tv-blocs{grid-template-columns:1fr}}
</style>
<div class="tv-find" id="tv-find">
  <label class="tv-find-bar">
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
    <input type="search" id="tv-find-q" placeholder="Code TV, nom ou téléphone" autocomplete="off" spellcheck="false" aria-label="Rechercher un dossier par code TV, nom ou téléphone">
  </label>
  <div class="tv-find-list" id="tv-find-list" hidden></div>
</div>
<section class="tv-blocs" id="tv-blocs">
  <article class="hub-bloc b-tv-new" role="button" tabindex="0" data-tv="nouveaux">
    <span class="hub-bloc-tag">BLOC 01</span>
    <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-star"></i></span><span class="hub-bloc-label">Nouveaux</span><span class="hub-bloc-num"><?= (int) $c['nouveaux'] ?></span></div>
  </article>
  <article class="hub-bloc b-tv-np" role="button" tabindex="0" data-tv="non_presente">
    <span class="hub-bloc-tag">BLOC 02</span>
    <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-regular fa-clock"></i></span><span class="hub-bloc-label">Approuvé non présenté</span><span class="hub-bloc-num"><?= (int) $c['non_presente'] ?></span></div>
  </article>
  <article class="hub-bloc b-tv-go" role="button" tabindex="0" data-tv="traitement">
    <span class="hub-bloc-tag">BLOC 03</span>
    <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-spinner"></i></span><span class="hub-bloc-label">Traitement en cours</span><span class="hub-bloc-num"><?= (int) $c['traitement'] ?></span></div>
  </article>
  <article class="hub-bloc b-tv-no" role="button" tabindex="0" data-tv="refuse">
    <span class="hub-bloc-tag">BLOC 04</span>
    <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-ban"></i></span><span class="hub-bloc-label">Candidature réfusé</span><span class="hub-bloc-num"><?= (int) $c['refuse'] ?></span></div>
  </article>
  <article class="hub-bloc b-tv-del" role="button" tabindex="0" data-tv="supprime">
    <span class="hub-bloc-tag">BLOC 05</span>
    <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-trash"></i></span><span class="hub-bloc-label">Dossier supprimer</span><span class="hub-bloc-num"><?= (int) $c['supprime'] ?></span></div>
  </article>
  <article class="hub-bloc b-tv-ok" role="button" tabindex="0" data-tv="approuve">
    <span class="hub-bloc-tag">BLOC 06</span>
    <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-circle-check"></i></span><span class="hub-bloc-label">Présence approuvé</span><span class="hub-bloc-num"><?= (int) $c['approuve'] ?></span></div>
  </article>
</section>
<div id="tv-detail" hidden></div>
<div id="tv-zoom" hidden>
  <div class="tv-zoom-tools">
    <button type="button" id="tv-zoom-out">−</button>
    <button type="button" id="tv-zoom-in">+</button>
    <button type="button" id="tv-zoom-x">Fermer</button>
  </div>
  <img id="tv-zoom-img" alt="Photo du candidat">
</div>
<div id="modal-hub-list" aria-hidden="true">
  <div class="hub-list-veil" id="tv-veil"></div>
  <div class="hub-list-panel" role="dialog">
    <div class="hub-list-head">
      <div>
        <h3 id="tv-title">Dossiers</h3>
        <p id="tv-desc"></p>
      </div>
      <button type="button" class="hub-list-close" id="tv-close" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="tv-list-tools">
      <input type="search" class="tv-search" id="tv-search" placeholder="Code TV, nom ou téléphone" autocomplete="off" spellcheck="false">
    </div>
    <div class="hub-list-body" id="tv-body"></div>
    <div class="tv-list-foot">
      <button type="button" class="tv-mail-btn" id="tv-mail-btn"><i class="fa-solid fa-envelope"></i> Envoie sur mail</button>
      <div class="tv-mail-status" id="tv-mail-status" aria-live="polite"></div>
    </div>
  </div>
</div>
<script>
(function () {
  var lists = <?= $tvJson ?>;
  var titles = {
    nouveaux: 'Nouveaux',
    non_presente: 'Approuvé non présenté',
    traitement: 'Traitement en cours',
    refuse: 'Candidature réfusé',
    supprime: 'Dossier supprimer',
    approuve: 'Présence approuvé'
  };
  var modal = document.getElementById('modal-hub-list');
  var body = document.getElementById('tv-body');
  function esc(s) {
    return String(s || '').replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  var zoomScale = 1;
  function paintZoom() {
    var img = document.getElementById('tv-zoom-img');
    if (img) img.style.transform = 'scale(' + zoomScale + ')';
  }
  function openZoom(src) {
    var box = document.getElementById('tv-zoom');
    var img = document.getElementById('tv-zoom-img');
    if (!box || !img) return;
    zoomScale = 1;
    img.src = src;
    paintZoom();
    box.hidden = false;
  }
  var zoomBox = document.getElementById('tv-zoom');
  var zoomIn = document.getElementById('tv-zoom-in');
  var zoomOut = document.getElementById('tv-zoom-out');
  var zoomX = document.getElementById('tv-zoom-x');
  if (zoomIn) zoomIn.onclick = function () { zoomScale = Math.min(4, zoomScale + 0.25); paintZoom(); };
  if (zoomOut) zoomOut.onclick = function () { zoomScale = Math.max(1, zoomScale - 0.25); paintZoom(); };
  if (zoomX) zoomX.onclick = function () { if (zoomBox) zoomBox.hidden = true; };
  if (zoomBox) {
    zoomBox.addEventListener('wheel', function (e) {
      e.preventDefault();
      zoomScale = Math.min(4, Math.max(1, zoomScale + (e.deltaY < 0 ? 0.15 : -0.15)));
      paintZoom();
    }, { passive: false });
    zoomBox.addEventListener('click', function (e) {
      if (e.target === zoomBox) zoomBox.hidden = true;
    });
  }
  function closeList() {
    modal.classList.remove('is-on');
    modal.setAttribute('aria-hidden', 'true');
  }
  var currentKey = '';
  var presenceClockTimer = null;
  var detail = document.getElementById('tv-detail');
  var blocs = document.getElementById('tv-blocs');
  function infoRow(k, v) {
    return '<div class="pp-info-row"><span class="k">' + k + '</span><span class="v">' + v + '</span></div>';
  }
  function showBlocs(on) {
    if (blocs) blocs.hidden = !on;
    if (detail) detail.hidden = on;
  }
  function placeInBloc(code, nextBloc) {
    var moved = null;
    var fromBloc = '';
    ['nouveaux', 'non_presente', 'traitement', 'refuse', 'supprime', 'approuve'].forEach(function (key) {
      if (!lists[key]) return;
      lists[key] = lists[key].filter(function (row) {
        if (String(row.code || '') === code) {
          moved = row;
          fromBloc = key;
          return false;
        }
        return true;
      });
    });
    if (moved && nextBloc) {
      lists[nextBloc] = lists[nextBloc] || [];
      lists[nextBloc].unshift(moved);
    }
    ['nouveaux', 'non_presente', 'traitement', 'refuse', 'supprime', 'approuve'].forEach(function (key) {
      var num = document.querySelector('#tv-blocs [data-tv="' + key + '"] .hub-bloc-num');
      if (num && lists[key]) num.textContent = String(lists[key].length);
    });
    if (currentKey && (currentKey === fromBloc || currentKey === nextBloc) && modal.classList.contains('is-on')) paintList();
  }
  function renderDetail(d) {
    if (!detail || !d) return;
    closeList();
    showBlocs(false);
    var photo = d.has_photo
      ? ('/tombola-visa.php?ajax=file&kind=photo&code=' + encodeURIComponent(d.code))
      : ('https://ui-avatars.com/api/?name=' + encodeURIComponent(d.nom || 'Client') + '&background=0b3d6e&color=fff&size=128');
    var pdfHref = '/tombola-visa.php?ajax=file&kind=pdf&code=' + encodeURIComponent(d.code);
    var pieceMeta = d.has_photo ? 'Photo du candidat' : 'Aucune pièce jointe fournie';
    var destHtml = '—';
    if (d.show_dest && d.destination) {
      destHtml = (d.dest_flag ? '<img class="tv-flag" src="https://flagcdn.com/w40/' + esc(d.dest_flag) + '.png" alt="">' : '') + esc(d.destination);
    }
    var fraisHtml = '<span class="' + (d.frais_paid ? 'tv-paid' : 'tv-due') + '">' + esc(d.frais_montant || '') + '</span>' + esc(d.frais_suite || '');
    var reste = d.reste || (d.frais_paid ? (d.prix || '—') : (d.prix_total || d.prix || '—'));
    var passHtml = d.passeport ? '<span class="tv-paid">' + esc(d.passeport) + '</span>' : 'Aucun';
    function stBtn(bloc, label) {
      return '<button type="button" class="tv-st-btn' + (d.bloc === bloc ? ' is-on' : '') + '" data-bloc="' + bloc + '">' + label + '</button>';
    }
    var mailBanner = '';
    var feesReady = !!(d.fiche_paid && d.frais_paid);
    var presenceLocked = !d.presence_ok && !feesReady;
    var presenceLockMsg = 'Activez d’abord Frais de fiche et Frais de participation.';
    if (!d.fiche_paid && d.frais_paid) presenceLockMsg = 'Activez d’abord Frais de fiche.';
    if (d.fiche_paid && !d.frais_paid) presenceLockMsg = 'Activez d’abord Frais de participation.';
    if (d.presence_mail === 'sent') {
      mailBanner = '<div class="tv-mail-ok"><i class="fa-solid fa-circle-check"></i> ' + esc(d.presence_mail_detail || 'Document PDF envoyé.') + '</div>';
    } else if (d.presence_mail === 'failed') {
      mailBanner = '<div class="tv-mail-bad"><i class="fa-solid fa-triangle-exclamation"></i> ' + esc(d.presence_mail_detail || 'L’e-mail n’a pas pu être envoyé.') + '</div>';
    } else if (d.presence_doc_sent) {
      mailBanner = '<div class="tv-mail-note">Document envoyé le ' + esc(d.presence_doc_sent) + '.</div>';
    }
    detail.innerHTML = mailBanner + '<div class="tv-detail-head"><strong>' + esc(d.code) + '</strong>'
      + '<div style="display:flex;gap:.45rem;flex-wrap:wrap">'
      + '<button type="button" id="tv-detail-delete">Supprimer</button>'
      + '<button type="button" id="tv-detail-change">Changer dossier</button>'
      + '<button type="button" id="tv-detail-close">Fermer</button></div></div>'
      + '<div class="pp-dossier-grid">'
      + '<div class="pp-col info"><h3><i class="fa-solid fa-user"></i> Informations client</h3>'
      + '<div class="visa-id"><img class="' + (d.has_photo ? 'tv-zoomable' : '') + '" id="tv-photo" src="' + esc(photo) + '" alt="Photo">'
      + '<div class="visa-id-meta"><b>' + esc(d.nom || '—') + '</b><span>' + esc(d.telephone || '—') + '</span><span>' + esc(d.email || '') + '</span></div>'
      + '<div class="visa-id-price"><small>Reste à payer</small><b>' + esc(reste) + '</b></div></div>'
      + infoRow('Naissance', esc(d.naissance || '—'))
      + infoRow('Genre', esc(d.genre || '—'))
      + infoRow('État civil', esc(d.etat_civil || '—'))
      + infoRow('Passeport', passHtml)
      + infoRow('Destination', destHtml)
      + infoRow('Type', esc(d.type || '—'))
      + infoRow('Provenance', (function () {
        var prov = String(d.provenance || 'Source d\'origine');
        if (!/^(AT|AB)-\d{3}-\d{3}$/.test(prov)) return esc(prov);
        var href = (prov.indexOf('AB-') === 0 ? '/agents/bureau.php?dossier=' : '/agents/terrain.php?dossier=') + encodeURIComponent(prov);
        return '<a class="tv-prov" href="' + href + '">' + esc(prov) + '</a>';
      })())
      + infoRow('Soumission', esc(d.soumission || '—'))
      + infoRow('Prix total à payer', esc(d.prix_total || d.prix || '—'))
      + infoRow('Frais de participation', fraisHtml)
      + infoRow('Reduction %', 'Aucune')
      + infoRow('Frais d\'ouverture de dossier', d.fiche_paid ? '<span class="tv-paid">Payé</span>' : 'OFF')
      + '<div class="pp-info-row"><span class="k">Statut</span><span class="v"><span class="pp-status-pill ' + esc(d.status_class || '') + '">' + esc(d.status_label || 'Nouveau') + '</span></span></div>'
      + ((d.presence_ok || d.bloc === 'approuve') && d.presence_deadline
        ? '<div class="tv-flip" id="tv-presence-clock" data-deadline="' + esc(String(d.presence_deadline)) + '">'
          + '<div class="tv-flip-unit"><div class="tv-flip-card" data-unit="days">00</div><small>DAYS</small></div>'
          + '<div class="tv-flip-unit"><div class="tv-flip-card" data-unit="hours">00</div><small>HOURS</small></div>'
          + '<div class="tv-flip-unit"><div class="tv-flip-card" data-unit="minutes">00</div><small>MINUTES</small></div>'
          + '<div class="tv-flip-unit"><div class="tv-flip-card" data-unit="seconds">00</div><small>SECONDS</small></div>'
          + '</div>'
        : '')
      + '</div>'
      + '<div class="pp-col docs"><h3><i class="fa-solid fa-paperclip"></i> Documents &amp; pièces jointes</h3>'
      + '<div class="pp-docs-stack">'
      + '<div class="pp-doc-card' + (d.has_pdf ? '' : ' is-missing') + '"><span class="pp-doc-ico"><i class="fa-solid fa-file-pdf"></i></span><div class="pp-doc-body"><div class="pp-doc-title">Formulaire PDF</div><p class="pp-doc-meta">Dossier complet soumis — ' + esc(d.code) + '</p></div>'
      + '<a class="pp-doc-dl' + (d.has_pdf ? '' : ' is-off') + '" href="' + (d.has_pdf ? pdfHref : '#') + '"' + (d.has_pdf ? ' download' : '') + '><i class="fa-solid fa-download"></i> Télécharger</a></div>'
      + '<div class="pp-doc-card' + (d.has_photo ? '' : ' is-missing') + '"><span class="pp-doc-ico"><i class="fa-solid fa-folder-open"></i></span><div class="pp-doc-body"><div class="pp-doc-title">Pièces jointes client</div><p class="pp-doc-meta">' + esc(pieceMeta) + '</p></div>'
      + '<a class="pp-doc-dl' + (d.has_photo ? '' : ' is-off') + '" href="' + (d.has_photo ? photo : '#') + '"' + (d.has_photo ? ' download' : '') + '><i class="fa-solid fa-download"></i> Télécharger</a></div>'
      + '<div class="pp-doc-card' + (d.has_preuve ? '' : ' is-missing') + '"><span class="pp-doc-ico"><i class="fa-solid fa-receipt"></i></span><div class="pp-doc-body"><div class="pp-doc-title">Preuve de paiement</div><p class="pp-doc-meta">' + (d.has_preuve ? 'Image ou PDF joint à l’inscription' : 'Aucune preuve jointe') + '</p></div>'
      + '<a class="pp-doc-dl' + (d.has_preuve ? '' : ' is-off') + '" href="' + (d.has_preuve ? ('/tombola-visa.php?ajax=file&kind=preuve&code=' + encodeURIComponent(d.code)) : '#') + '"' + (d.has_preuve ? ' target="_blank" rel="noopener"' : '') + '><i class="fa-solid fa-download"></i> Télécharger</a></div>'
      + '</div>'
      + '<div class="tv-auth"><h4>Autorisations</h4><div class="tv-auth-checks">'
      + '<label class="tv-chk"><input type="checkbox" id="tv-allow-reply"' + (d.allow_reply ? ' checked' : '') + '><span><b>L\'utilisateur vous écrit ?</b><small>Case vide = champ écriture invisible chez le demandeur</small></span></label>'
      + '<label class="tv-chk"><input type="checkbox" id="tv-allow-file"' + (d.allow_file ? ' checked' : '') + '><span><b>Il vous envoie un fichier ?</b><small>Case vide = zone upload invisible chez le demandeur</small></span></label>'
      + '</div><div class="tv-auth-grid"><div><label for="tv-auth-text">Message pour le demandeur</label>'
      + '<textarea id="tv-auth-text">' + esc(d.auth_texte || '') + '</textarea></div>'
      + '<div><label for="tv-auth-docs">Documents à télécharger (optionnel)</label>'
      + '<input id="tv-auth-docs" type="file" multiple accept=".jpg,.jpeg,.png,.gif,.tif,.tiff,.pdf,image/*,application/pdf">'
      + '<p class="pp-doc-meta">JPG, PNG, GIF, TIFF, PDF — max 20 Mo / fichier</p></div></div>'
      + '<button type="button" class="tv-auth-save" id="tv-auth-save"><i class="fa-solid fa-paper-plane"></i> ENREGISTRER LE MESSAGE</button>'
      + '<p class="tv-auth-status" id="tv-auth-status">Dossier prêt.</p></div></div></div>'
      + '<div class="tv-st-btns">'
      + '<button type="button" class="tv-st-btn' + (d.pays_change_ok ? '' : ' is-locked') + '" id="tv-pays-btn" data-ready="' + (d.pays_change_ok ? '1' : '0') + '">Changer le pays</button>'
      + stBtn('refuse', 'Dossier Refus')
      + '<button type="button" class="tv-st-btn' + (d.fiche_paid ? ' is-on' : '') + '" id="tv-fiche-btn" data-code="' + esc(d.code) + '" data-paid="' + (d.fiche_paid ? '1' : '0') + '"' + (d.fiche_paid ? ' disabled' : '') + '>Frais de fiche</button>'
      + stBtn('approuve', 'Dossier Approuvé')
      + '</div>'
      + '<div class="tv-pay-btns">'
      + '<button type="button" class="tv-pay-btn" id="tv-rdv-btn" data-code="' + esc(d.code) + '" data-nom="' + esc(d.nom || '') + '">Rendez-vous</button>'
      + '<button type="button" class="tv-pay-btn' + (d.frais_paid ? ' is-on' : '') + '" id="tv-frais-btn">Frais de participation</button>'
      + '<button type="button" class="tv-pay-btn">Acompte</button>'
      + '<button type="button" class="tv-pay-btn' + (d.presence_ok ? ' is-on' : '') + (presenceLocked ? ' is-locked' : '') + '" id="tv-presence-btn" data-code="' + esc(d.code) + '" data-on="' + (d.presence_ok ? '1' : '0') + '" data-bloc="' + esc(d.bloc || '') + '" data-locked="' + (presenceLocked ? '1' : '0') + '" data-lock-msg="' + esc(presenceLockMsg) + '">' + (d.presence_ok ? 'Présence approuvé' : 'Présence') + '</button>'
      + '</div>'
      + '<div class="tv-io-grid"><section class="tv-io"><div class="tv-io-top"><h3>Fichiers</h3>'
      + (d.has_pdf ? '<a class="tv-dl" href="' + pdfHref + '" download>TÉLÉCHARGER</a>' : '<span class="tv-dl">TÉLÉCHARGER</span>')
      + '</div><p><b>Documents publiés pour le demandeur</b><br>Aucun</p><p><b>Fichiers envoyés par le demandeur</b><br>'
      + (d.has_photo ? 'Photo reçue' : 'Aucun fichier reçu') + '</p></section>'
      + '<section class="tv-io msg"><h3>Messages</h3><div class="tv-msg-box"><span>Message admin actuel</span><b>'
      + (d.auth_texte ? esc(d.auth_texte) : 'Aucun message') + '</b></div><p><b>Réponses reçues du demandeur</b><br>Aucune</p></section></div>';
    if (presenceClockTimer) {
      clearInterval(presenceClockTimer);
      presenceClockTimer = null;
    }
    var clock = document.getElementById('tv-presence-clock');
    if (clock) {
      var deadline = parseInt(clock.getAttribute('data-deadline') || '0', 10) * 1000;
      var daysEl = clock.querySelector('[data-unit="days"]');
      var hoursEl = clock.querySelector('[data-unit="hours"]');
      var minsEl = clock.querySelector('[data-unit="minutes"]');
      var secsEl = clock.querySelector('[data-unit="seconds"]');
      function padClock(n) { return (n < 10 ? '0' : '') + n; }
      function paintClock() {
        var left = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
        var days = Math.floor(left / 86400);
        var hours = Math.floor((left % 86400) / 3600);
        var mins = Math.floor((left % 3600) / 60);
        var secs = left % 60;
        if (daysEl) daysEl.textContent = padClock(days);
        if (hoursEl) hoursEl.textContent = padClock(hours);
        if (minsEl) minsEl.textContent = padClock(mins);
        if (secsEl) secsEl.textContent = padClock(secs);
        clock.classList.toggle('is-warn', left > 0 && left <= 3 * 86400);
        clock.classList.toggle('is-end', left <= 0);
      }
      paintClock();
      presenceClockTimer = setInterval(paintClock, 1000);
    }
    var photoEl = document.getElementById('tv-photo');
    if (photoEl && d.has_photo) photoEl.onclick = function () { openZoom(photo); };
    document.getElementById('tv-detail-close').onclick = function () { showBlocs(true); };
    document.getElementById('tv-detail-change').onclick = function () { showBlocs(true); openList(currentKey); };
    var deleteBtn = document.getElementById('tv-detail-delete');
    if (deleteBtn) deleteBtn.onclick = function () {
      var pop = document.getElementById('tv-pay-pop');
      var msg = document.getElementById('tv-pay-msg');
      var ok = document.getElementById('tv-pay-ok');
      if (!pop || !msg || !ok) return;
      var actions0 = pop.querySelector('.tv-pay-actions');
      var done0 = document.getElementById('tv-pay-done');
      if (actions0) actions0.hidden = false;
      if (done0) done0.hidden = true;
      var code = d.code || '';
      msg.textContent = 'Supprimer la candidature ' + code + ' ? Elle sera placée dans le bloc Dossier supprimer.';
      ok.textContent = 'Supprimer';
      pop.classList.add('is-on');
      ok.onclick = function () {
        pop.classList.remove('is-on');
        ok.disabled = true;
        var load = document.getElementById('pf-load');
        var loadText = load ? load.querySelector('.pf-ld-text') : null;
        var prevText = loadText ? loadText.textContent : '';
        var started = Date.now();
        if (load) {
          if (loadText) loadText.textContent = 'Suppression de la candidature…';
          load.setAttribute('aria-label', 'Suppression de la candidature…');
          load.classList.add('is-on');
        }
        var fd = new FormData();
        fd.append('ajax', 'bloc');
        fd.append('code', code);
        fd.append('bloc', 'supprime');
        var req = fetch('/tombola-visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); });
        var wait = new Promise(function (resolve) {
          setTimeout(resolve, Math.max(0, 5000 - (Date.now() - started)));
        });
        Promise.all([req, wait]).then(function (pack) {
          if (loadText && prevText) loadText.textContent = prevText;
          if (load) {
            if (prevText) load.setAttribute('aria-label', prevText);
            load.classList.remove('is-on');
          }
          ok.disabled = false;
          ok.textContent = 'Accepter';
          var res = pack[0];
          if (res && res.success && res.dossier) {
            placeInBloc(code, res.dossier.bloc || 'supprime');
            renderDetail(res.dossier);
            var donePop = document.getElementById('tv-pay-pop');
            var doneMsg = document.getElementById('tv-pay-msg');
            var doneActions = donePop ? donePop.querySelector('.tv-pay-actions') : null;
            var doneBtn = document.getElementById('tv-pay-done');
            if (donePop && doneMsg) {
              doneMsg.textContent = res.delete_wa
                ? ('La candidature ' + code + ' a été supprimée. Le client a reçu le message WhatsApp.')
                : ('La candidature ' + code + ' a été supprimée. Le message WhatsApp n’a pas pu être envoyé.');
              if (doneActions) doneActions.hidden = true;
              if (doneBtn) {
                doneBtn.hidden = false;
                doneBtn.textContent = 'Fermer';
              }
              donePop.classList.add('is-on');
            }
          }
        }).catch(function () {
          if (loadText && prevText) loadText.textContent = prevText;
          if (load) {
            if (prevText) load.setAttribute('aria-label', prevText);
            load.classList.remove('is-on');
          }
          ok.disabled = false;
          ok.textContent = 'Accepter';
        });
      };
    };
    var save = document.getElementById('tv-auth-save');
    if (save) save.onclick = function () {
      var stEl = document.getElementById('tv-auth-status');
      var fd = new FormData();
      fd.append('ajax', 'message');
      fd.append('code', d.code || '');
      fd.append('texte', (document.getElementById('tv-auth-text') || {}).value || '');
      fd.append('allow_reply', (document.getElementById('tv-allow-reply') && document.getElementById('tv-allow-reply').checked) ? '1' : '0');
      fd.append('allow_file', (document.getElementById('tv-allow-file') && document.getElementById('tv-allow-file').checked) ? '1' : '0');
      if (stEl) stEl.textContent = 'Enregistrement…';
      fetch('/tombola-visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.success && res.dossier) renderDetail(res.dossier);
          var done = document.getElementById('tv-auth-status');
          if (done) { done.textContent = 'Message enregistré.'; done.classList.add('ok'); }
        })
        .catch(function () { if (stEl) stEl.textContent = 'Erreur enregistrement'; });
    };
    var fraisBtn = document.getElementById('tv-frais-btn');
    if (fraisBtn) fraisBtn.onclick = function () {
      var pop = document.getElementById('tv-pay-pop');
      var msg = document.getElementById('tv-pay-msg');
      var ok = document.getElementById('tv-pay-ok');
      if (!pop || !msg || !ok) return;
      var actions0 = pop.querySelector('.tv-pay-actions');
      var done0 = document.getElementById('tv-pay-done');
      if (actions0) actions0.hidden = false;
      if (done0) done0.hidden = true;
      var code = d.code || '';
      var turningOn = !d.frais_paid;
      msg.textContent = turningOn
        ? 'En appuyant sur Accepter, vous confirmez le paiement du dossier ' + code + '.'
        : 'Le frais de participation est déjà payé. Souhaitez-vous vraiment le désactiver pour le dossier ' + code + ' ?';
      ok.textContent = turningOn ? 'Accepter' : 'Désactivé';
      pop.classList.add('is-on');
      ok.onclick = function () {
        pop.classList.remove('is-on');
        var load = document.getElementById('pf-load');
        if (load) load.classList.add('is-on');
        var started = Date.now();
        var fd = new FormData();
        fd.append('ajax', 'frais');
        fd.append('code', code);
        fd.append('paye', turningOn ? '1' : '0');
        var req = fetch('/tombola-visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); });
        var wait = new Promise(function (resolve) {
          setTimeout(resolve, Math.max(0, 5000 - (Date.now() - started)));
        });
        Promise.all([req, wait]).then(function (pack) {
          if (load) load.classList.remove('is-on');
          var res = pack[0];
          if (res && res.success && res.dossier) renderDetail(res.dossier);
          if (pop && msg) {
            msg.textContent = turningOn
              ? ('Paiement confirmé pour le dossier ' + code + '.')
              : ('Frais de participation désactivé pour le dossier ' + code + '.');
            var actions = pop.querySelector('.tv-pay-actions');
            var done = document.getElementById('tv-pay-done');
            if (actions) actions.hidden = true;
            if (done) done.hidden = false;
            pop.classList.add('is-on');
          }
        }).catch(function () {
          if (load) load.classList.remove('is-on');
        });
      };
    };
    var paysBtn = document.getElementById('tv-pays-btn');
    if (paysBtn) paysBtn.onclick = function () {
      if (paysBtn.getAttribute('data-ready') !== '1') return;
      var popPays = document.getElementById('tv-pays-pop');
      var listPays = document.getElementById('tv-pays-list');
      if (!popPays || !listPays) return;
      var flags = { 'Suisse': 'ch', 'Égypte': 'eg', 'Algérie': 'dz', 'Russie': 'ru', 'Maroc': 'ma', 'Corée du Sud': 'kr', 'Brésil': 'br', 'Japon': 'jp', 'Turquie': 'tr', 'Canada': 'ca' };
      var options = Array.isArray(d.pays_options) ? d.pays_options : [];
      listPays.innerHTML = options.map(function (name) {
        var iso = flags[name] || '';
        var chosen = String(d.destination || '') === name;
        return '<button type="button" class="' + (chosen ? 'is-on' : '') + '"' + (chosen ? ' disabled' : ' data-pays="' + esc(name) + '"') + '>'
          + (iso ? '<img src="https://flagcdn.com/w40/' + iso + '.png" alt="">' : '')
          + esc(name) + (chosen ? '<small>Déjà choisi</small>' : '') + '</button>';
      }).join('');
      popPays.classList.add('is-on');
      listPays.querySelectorAll('[data-pays]').forEach(function (choice) {
        choice.onclick = function () {
          var nextPays = choice.getAttribute('data-pays') || '';
          popPays.classList.remove('is-on');
          var load = document.getElementById('pf-load');
          var loadText = load ? load.querySelector('.pf-ld-text') : null;
          var prevText = loadText ? loadText.textContent : '';
          var started = Date.now();
          if (load) {
            if (loadText) loadText.textContent = 'Changement du pays…';
            load.setAttribute('aria-label', 'Changement du pays…');
            load.classList.add('is-on');
          }
          var fd = new FormData();
          fd.append('ajax', 'pays');
          fd.append('code', d.code || '');
          fd.append('pays', nextPays);
          var req = fetch('/tombola-visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); });
          var wait = new Promise(function (resolve) {
            setTimeout(resolve, Math.max(0, 5000 - (Date.now() - started)));
          });
          Promise.all([req, wait]).then(function (pack) {
            if (loadText && prevText) loadText.textContent = prevText;
            if (load) {
              if (prevText) load.setAttribute('aria-label', prevText);
              load.classList.remove('is-on');
            }
            var res = pack[0];
            if (res && res.success && res.dossier) renderDetail(res.dossier);
            var donePop = document.getElementById('tv-pay-pop');
            var doneMsg = document.getElementById('tv-pay-msg');
            var doneActions = donePop ? donePop.querySelector('.tv-pay-actions') : null;
            var doneBtn = document.getElementById('tv-pay-done');
            if (donePop && doneMsg) {
              doneMsg.textContent = (res && res.success)
                ? ('Le pays attribué du dossier ' + (d.code || '') + ' est maintenant ' + nextPays + '.')
                : ((res && res.message) || 'Le pays n’a pas pu être changé.');
              if (doneActions) doneActions.hidden = true;
              if (doneBtn) {
                doneBtn.hidden = false;
                doneBtn.textContent = 'Fermer';
              }
              donePop.classList.add('is-on');
            }
          }).catch(function () {
            if (loadText && prevText) loadText.textContent = prevText;
            if (load) {
              if (prevText) load.setAttribute('aria-label', prevText);
              load.classList.remove('is-on');
            }
          });
        };
      });
    };
    detail.querySelectorAll('[data-bloc]').forEach(function (btn) {
      btn.onclick = function () {
        var fd = new FormData();
        fd.append('ajax', 'bloc');
        fd.append('code', d.code || '');
        fd.append('bloc', btn.getAttribute('data-bloc') || '');
        fetch('/tombola-visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (res) { if (res && res.success && res.dossier) renderDetail(res.dossier); })
          .catch(function () {});
      };
    });
    detail.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  if (detail && !detail.dataset.ficheBound) {
    detail.dataset.ficheBound = '1';
    detail.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('#tv-fiche-btn') : null;
      if (!btn || btn.disabled || btn.classList.contains('is-busy') || btn.getAttribute('data-paid') === '1') return;
      e.preventDefault();
      var code = btn.getAttribute('data-code') || '';
      btn.classList.add('is-busy');
      btn.disabled = true;
      btn.innerHTML = '<span class="tv-spin"></span>';
      var started = Date.now();
      var fd = new FormData();
      fd.append('ajax', 'fiche');
      fd.append('code', code);
      function finish(res) {
        var wait = Math.max(0, 700 - (Date.now() - started));
        setTimeout(function () {
          if (res && res.success && res.dossier) renderDetail(res.dossier);
          else {
            btn.classList.remove('is-busy');
            btn.disabled = false;
            btn.textContent = 'Réessayez';
          }
        }, wait);
      }
      fetch('/tombola-visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(finish)
        .catch(function () { finish(null); });
    });
    detail.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('#tv-presence-btn') : null;
      if (!btn || btn.disabled || btn.classList.contains('is-busy')) return;
      e.preventDefault();
      if (btn.getAttribute('data-locked') === '1') {
        var gatePop = document.getElementById('tv-pay-pop');
        var gateMsg = document.getElementById('tv-pay-msg');
        if (gatePop && gateMsg) {
          var gateActions = gatePop.querySelector('.tv-pay-actions');
          var gateDone = document.getElementById('tv-pay-done');
          gateMsg.textContent = btn.getAttribute('data-lock-msg') || 'Activez d’abord Frais de fiche et Frais de participation.';
          if (gateActions) gateActions.hidden = true;
          if (gateDone) {
            gateDone.hidden = false;
            gateDone.textContent = 'Fermer';
          }
          gatePop.classList.add('is-on');
        }
        return;
      }
      var code = btn.getAttribute('data-code') || '';
      var turningOn = btn.getAttribute('data-on') !== '1';
      var fromBloc = btn.getAttribute('data-bloc') || '';
      var label = btn.textContent;
      var load = document.getElementById('pf-load');
      var loadText = load ? load.querySelector('.pf-ld-text') : null;
      var prevText = loadText ? loadText.textContent : '';
      var started = Date.now();
      btn.disabled = true;
      if (turningOn && load) {
        if (loadText) loadText.textContent = 'Chargement…';
        load.setAttribute('aria-label', 'Chargement…');
        load.classList.add('is-on');
      } else {
        btn.classList.add('is-busy');
        btn.disabled = true;
        btn.innerHTML = '<span class="tv-spin"></span>';
      }
      var fd = new FormData();
      fd.append('ajax', 'presence');
      fd.append('code', code);
      fd.append('on', turningOn ? '1' : '0');
      var req = fetch('/tombola-visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); });
      var wait = turningOn
        ? new Promise(function (resolve) { setTimeout(resolve, Math.max(0, 5000 - (Date.now() - started))); })
        : Promise.resolve();
      Promise.all([req, wait]).then(function (pack) {
        if (loadText && prevText) loadText.textContent = prevText;
        if (load) {
          if (prevText) load.setAttribute('aria-label', prevText);
          load.classList.remove('is-on');
        }
        var res = pack[0];
        if (res && res.presence_blocked) {
          var blockPop = document.getElementById('tv-pay-pop');
          var blockMsg = document.getElementById('tv-pay-msg');
          if (blockPop && blockMsg) {
            var blockActions = blockPop.querySelector('.tv-pay-actions');
            var blockDone = document.getElementById('tv-pay-done');
            blockMsg.textContent = res.presence_block || 'Activez d’abord Frais de fiche et Frais de participation.';
            if (blockActions) blockActions.hidden = true;
            if (blockDone) {
              blockDone.hidden = false;
              blockDone.textContent = 'Fermer';
            }
            blockPop.classList.add('is-on');
          }
          if (res.dossier) renderDetail(res.dossier);
          return;
        }
        if (res && res.success && res.dossier) {
          var nextBloc = String(res.dossier.bloc || '');
          if (fromBloc && nextBloc && fromBloc !== nextBloc && lists[fromBloc]) {
            var moved = null;
            lists[fromBloc] = lists[fromBloc].filter(function (row) {
              if (String(row.code || '') === code) { moved = row; return false; }
              return true;
            });
            if (moved) {
              lists[nextBloc] = lists[nextBloc] || [];
              lists[nextBloc].unshift(moved);
            }
            ['nouveaux', 'non_presente', 'traitement', 'refuse', 'supprime', 'approuve'].forEach(function (key) {
              var num = document.querySelector('#tv-blocs [data-tv="' + key + '"] .hub-bloc-num');
              if (num && lists[key]) num.textContent = String(lists[key].length);
            });
            if (currentKey === fromBloc || currentKey === nextBloc) paintList();
          }
          renderDetail(res.dossier);
          if (turningOn) {
            var okPop = document.getElementById('tv-pay-pop');
            var okMsg = document.getElementById('tv-pay-msg');
            var okActions = okPop ? okPop.querySelector('.tv-pay-actions') : null;
            var okDone = document.getElementById('tv-pay-done');
            if (okPop && okMsg) {
              var mailState = String(res.dossier.presence_mail || '');
              var mailDetail = String(res.dossier.presence_mail_detail || '').trim();
              var okText = 'La présence du dossier ' + code + ' est confirmée.';
              if (mailState === 'failed') {
                okText += ' ' + (mailDetail || 'L’e-mail n’a pas pu être envoyé.');
              } else if (mailDetail) {
                okText += ' ' + mailDetail;
              } else {
                okText += ' Le document a été envoyé.';
              }
              okMsg.textContent = okText;
              if (okActions) okActions.hidden = true;
              if (okDone) {
                okDone.hidden = false;
                okDone.textContent = 'Fermer';
              }
              okPop.classList.add('is-on');
            }
          }
        } else {
          btn.classList.remove('is-busy');
          btn.disabled = false;
          btn.textContent = label;
          if (turningOn) {
            var failPop = document.getElementById('tv-pay-pop');
            var failMsg = document.getElementById('tv-pay-msg');
            var failActions = failPop ? failPop.querySelector('.tv-pay-actions') : null;
            var failDone = document.getElementById('tv-pay-done');
            if (failPop && failMsg) {
              failMsg.textContent = (res && res.message) || 'La présence n’a pas pu être confirmée.';
              if (failActions) failActions.hidden = true;
              if (failDone) {
                failDone.hidden = false;
                failDone.textContent = 'Fermer';
              }
              failPop.classList.add('is-on');
            }
          }
        }
      }).catch(function () {
        if (loadText && prevText) loadText.textContent = prevText;
        if (load) {
          if (prevText) load.setAttribute('aria-label', prevText);
          load.classList.remove('is-on');
        }
        btn.classList.remove('is-busy');
        btn.disabled = false;
        btn.textContent = label;
        if (turningOn) {
          var errPop = document.getElementById('tv-pay-pop');
          var errMsg = document.getElementById('tv-pay-msg');
          var errActions = errPop ? errPop.querySelector('.tv-pay-actions') : null;
          var errDone = document.getElementById('tv-pay-done');
          if (errPop && errMsg) {
            errMsg.textContent = 'La présence n’a pas pu être confirmée.';
            if (errActions) errActions.hidden = true;
            if (errDone) {
              errDone.hidden = false;
              errDone.textContent = 'Fermer';
            }
            errPop.classList.add('is-on');
          }
        }
      });
    });
  }
  function openCard(r) {
    fetch('/tombola-visa.php?ajax=dossier&code=' + encodeURIComponent(r.code || ''), { credentials: 'same-origin', cache: 'no-store' })
      .then(function (res) { return res.json(); })
      .then(function (j) {
        if (j && j.success && j.dossier) renderDetail(j.dossier);
      })
      .catch(function () {});
  }
  var visibleRows = [];
  var mailBusy = false;
  var searchEl = document.getElementById('tv-search');
  var mailBtn = document.getElementById('tv-mail-btn');
  var mailStatus = document.getElementById('tv-mail-status');
  function normCode(s) {
    return String(s || '').toUpperCase().replace(/\s+/g, '');
  }
  function foldText(s) {
    return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  }
  function digitsOnly(s) {
    return String(s || '').replace(/\D+/g, '');
  }
  function matchesQuery(r, raw) {
    var q = String(raw || '').trim();
    if (!q) return true;
    var qCode = normCode(q);
    if (qCode && normCode(r.code).indexOf(qCode) !== -1) return true;
    if (q.length < 2) return false;
    if (foldText(r.nom).indexOf(foldText(q)) !== -1) return true;
    var qd = digitsOnly(q);
    if (qd.length >= 4 && digitsOnly(r.tel).indexOf(qd) !== -1) return true;
    return false;
  }
  function filteredRows() {
    var rows = lists[currentKey] || [];
    var q = searchEl ? searchEl.value : '';
    if (!String(q).trim()) return rows.slice();
    return rows.filter(function (r) { return matchesQuery(r, q); });
  }
  function setMailStatus(msg, kind) {
    if (!mailStatus) return;
    mailStatus.textContent = msg || '';
    mailStatus.classList.remove('is-err', 'is-ok');
    if (kind === 'err') mailStatus.classList.add('is-err');
    if (kind === 'ok') mailStatus.classList.add('is-ok');
  }
  function paintList() {
    visibleRows = filteredRows();
    var total = (lists[currentKey] || []).length;
    document.getElementById('tv-title').textContent = titles[currentKey] || 'Dossiers';
    document.getElementById('tv-desc').textContent = visibleRows.length === total
      ? (total + ' dossier(s).')
      : (visibleRows.length + ' / ' + total + ' dossier(s) filtrés.');
    if (!visibleRows.length) {
      body.innerHTML = '<p class="hub-list-empty">' + (total ? 'Aucun dossier pour ce code, ce nom ou ce numéro.' : 'Aucun dossier dans ce bloc.') + '</p>';
    } else {
      body.innerHTML = visibleRows.map(function (r, i) {
        var meta = [r.tel, r.email, r.date, r.type].filter(Boolean).join(' · ');
        return '<button type="button" class="hub-list-row" data-tv-i="' + i + '">'
          + '<span class="hub-list-code">' + esc(r.code) + '</span>'
          + '<span class="hub-list-open">Ouvrir</span>'
          + '<span class="hub-list-name">' + esc(r.nom || '—') + '</span>'
          + '<span class="hub-list-prov">Provenance : ' + esc(r.provenance || 'nulle') + '</span>'
          + '<span class="hub-list-meta">' + esc(meta) + '</span></button>';
      }).join('');
      body.querySelectorAll('[data-tv-i]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var row = visibleRows[parseInt(btn.getAttribute('data-tv-i'), 10)];
          if (row) openCard(row);
        });
      });
    }
    if (mailBtn) mailBtn.disabled = mailBusy || !visibleRows.length;
  }
  function openList(key) {
    currentKey = key;
    if (searchEl) searchEl.value = '';
    if (!mailBusy) setMailStatus('');
    document.querySelectorAll('#tv-blocs [data-tv]').forEach(function (b) {
      b.classList.toggle('is-on', b.getAttribute('data-tv') === key);
    });
    paintList();
    modal.classList.add('is-on');
    modal.setAttribute('aria-hidden', 'false');
    if (searchEl) setTimeout(function () { searchEl.focus(); }, 30);
  }
  function sleep(ms) {
    return new Promise(function (resolve) { setTimeout(resolve, ms); });
  }
  function sendOneMail(code) {
    var fd = new FormData();
    fd.append('ajax', 'mail_one');
    fd.append('code', code);
    return fetch('/tombola-visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }
  async function runMailCampaign() {
    if (mailBusy) return;
    var rows = filteredRows();
    if (!rows.length) {
      setMailStatus('Aucun dossier à envoyer.', 'err');
      return;
    }
    var okConfirm = window.confirm(
      'Envoyer le mail de sélection à ' + rows.length + ' participant(s) de la liste affichée ?\n'
      + 'Envoi un par un avec une pause de 5 à 10 secondes.'
    );
    if (!okConfirm) return;
    mailBusy = true;
    if (mailBtn) mailBtn.disabled = true;
    var okN = 0;
    var failN = 0;
    var total = rows.length;
    for (var i = 0; i < total; i++) {
      var row = rows[i];
      setMailStatus('Envoi mail ' + (i + 1) + ' / ' + total + ' en cours… (' + (row.code || '') + ')');
      try {
        var res = await sendOneMail(row.code || '');
        if (res && res.ok) okN++;
        else {
          failN++;
          setMailStatus(
            'Envoi mail ' + (i + 1) + ' / ' + total + ' — échec ' + (row.code || '') + ' : '
              + ((res && res.error) ? res.error : 'refus'),
            'err'
          );
        }
      } catch (e) {
        failN++;
        setMailStatus('Envoi mail ' + (i + 1) + ' / ' + total + ' — erreur réseau sur ' + (row.code || ''), 'err');
      }
      if (i < total - 1) {
        var waitSec = 5 + Math.floor(Math.random() * 6);
        setMailStatus('Envoi mail ' + (i + 1) + ' / ' + total + ' terminé — pause ' + waitSec + ' s…');
        await sleep(waitSec * 1000);
      }
    }
    mailBusy = false;
    if (mailBtn) mailBtn.disabled = !filteredRows().length;
    setMailStatus(
      'Terminé : ' + okN + ' mail(s) envoyé(s), ' + failN + ' échec(s) sur ' + total + '.',
      failN && !okN ? 'err' : 'ok'
    );
  }
  if (searchEl) {
    searchEl.addEventListener('input', function () {
      if (!currentKey) return;
      paintList();
    });
  }
  var findQ = document.getElementById('tv-find-q');
  var findList = document.getElementById('tv-find-list');
  var findHits = [];
  function paintFind() {
    if (!findQ || !findList) return;
    var q = String(findQ.value || '').trim();
    if (q.length < 2) {
      findHits = [];
      findList.hidden = true;
      findList.innerHTML = '';
      return;
    }
    findHits = [];
    Object.keys(titles).forEach(function (key) {
      (lists[key] || []).forEach(function (r) {
        if (matchesQuery(r, q)) findHits.push({ row: r, bloc: key });
      });
    });
    findHits = findHits.slice(0, 20);
    findList.hidden = false;
    if (!findHits.length) {
      findList.innerHTML = '<p class="tv-find-empty">Aucun dossier pour ce code, ce nom ou ce numéro.</p>';
      return;
    }
    findList.innerHTML = findHits.map(function (item, i) {
      var r = item.row;
      var sub = esc(r.nom || '—') + (r.tel ? ' · ' + esc(r.tel) : '');
      return '<button type="button" class="tv-find-row" data-find-i="' + i + '">'
        + '<span class="tv-find-code">' + esc(r.code) + '</span>'
        + '<span class="tv-find-bloc">' + esc(titles[item.bloc] || '') + '</span>'
        + '<span class="tv-find-sub">' + sub + '</span></button>';
    }).join('');
    findList.querySelectorAll('[data-find-i]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var item = findHits[parseInt(btn.getAttribute('data-find-i'), 10)];
        if (!item) return;
        findList.hidden = true;
        openCard(item.row);
      });
    });
  }
  if (findQ) {
    findQ.addEventListener('input', paintFind);
    findQ.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      var first = findList && findList.querySelector('[data-find-i]');
      if (first) first.click();
    });
  }
  document.addEventListener('click', function (e) {
    var box = document.getElementById('tv-find');
    if (!box || !findList || box.contains(e.target)) return;
    findList.hidden = true;
  });
  if (mailBtn) mailBtn.addEventListener('click', function () { runMailCampaign(); });
  document.getElementById('tv-blocs').addEventListener('click', function (e) {
    var bloc = e.target.closest('[data-tv]');
    if (bloc) openList(bloc.getAttribute('data-tv'));
  });
  document.getElementById('tv-close').addEventListener('click', closeList);
  document.getElementById('tv-veil').addEventListener('click', closeList);
  var openCode = '';
  try {
    openCode = new URLSearchParams(window.location.search).get('dossier') || '';
  } catch (e) {
    openCode = '';
  }
  openCode = String(openCode).toUpperCase().replace(/\s+/g, '');
  if (/^TV-\d{3}-\d{3}$/.test(openCode)) {
    openCard({ code: openCode });
  }
})();
</script>
<div id="tv-rdv-pop" role="dialog" aria-modal="true" aria-labelledby="tv-rdv-title" hidden>
  <div class="tv-rdv-card">
    <h3 id="tv-rdv-title">Rendez-vous</h3>
    <p class="tv-rdv-who" id="tv-rdv-who"></p>
    <div class="tv-rdv-nav">
      <button type="button" id="tv-rdv-prev" aria-label="Mois précédent">‹</button>
      <strong id="tv-rdv-label">—</strong>
      <button type="button" id="tv-rdv-next" aria-label="Mois suivant">›</button>
    </div>
    <div class="tv-rdv-dow" aria-hidden="true"><span>Lun</span><span>Mar</span><span>Mer</span><span>Jeu</span><span>Ven</span><span>Sam</span><span>Dim</span></div>
    <div class="tv-rdv-grid" id="tv-rdv-grid"></div>
    <div class="tv-rdv-slots" id="tv-rdv-slots"></div>
    <p class="tv-rdv-note" id="tv-rdv-note"></p>
    <div class="tv-rdv-actions">
      <button type="button" id="tv-rdv-ok" disabled>Valider</button>
      <button type="button" id="tv-rdv-no">Fermer</button>
    </div>
  </div>
</div>
<div id="tv-pays-pop" role="dialog" aria-modal="true" aria-labelledby="tv-pays-title">
  <div class="tv-pays-card">
    <h3 id="tv-pays-title">Changer le pays</h3>
    <p>Choisissez le pays attribué parmi les 10 pays de la Tombola Visa.</p>
    <div class="tv-pays-list" id="tv-pays-list"></div>
  </div>
</div>
<div id="tv-pay-pop" role="dialog" aria-modal="true" aria-labelledby="tv-pay-msg">
  <div class="tv-pay-card">
    <p id="tv-pay-msg"></p>
    <div class="tv-pay-actions">
      <button type="button" id="tv-pay-ok">Accepter</button>
      <button type="button" id="tv-pay-no">Annuler</button>
    </div>
    <button type="button" id="tv-pay-done" hidden>Fermer</button>
  </div>
</div>
<script>
(function () {
  var no = document.getElementById('tv-pay-no');
  var pop = document.getElementById('tv-pay-pop');
  function closePay() {
    if (pop) pop.classList.remove('is-on');
  }
  if (no && pop) no.addEventListener('click', closePay);
  var done = document.getElementById('tv-pay-done');
  if (done) done.addEventListener('click', closePay);
  if (pop) pop.addEventListener('click', function (e) {
    if (e.target === pop) closePay();
  });
  var paysPop = document.getElementById('tv-pays-pop');
  if (paysPop) paysPop.addEventListener('click', function (e) {
    if (e.target === paysPop) paysPop.classList.remove('is-on');
  });
})();
</script>
<script>
(function () {
  var pop = document.getElementById('tv-rdv-pop');
  var grid = document.getElementById('tv-rdv-grid');
  var slotsBox = document.getElementById('tv-rdv-slots');
  var note = document.getElementById('tv-rdv-note');
  var who = document.getElementById('tv-rdv-who');
  var label = document.getElementById('tv-rdv-label');
  var ok = document.getElementById('tv-rdv-ok');
  var no = document.getElementById('tv-rdv-no');
  if (!pop || !grid || !ok) return;
  var holidays = {};
  var cal = new Date();
  var selDate = '';
  var selSlot = '';
  var currentCode = '';
  var busy = false;
  function pad2(n) { return (n < 10 ? '0' : '') + n; }
  function ymd(d) { return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()); }
  function monthLabel(d) {
    try { return d.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' }); }
    catch (e) { return (d.getMonth() + 1) + '/' + d.getFullYear(); }
  }
  function setNote(text, okState) {
    if (!note) return;
    note.textContent = text || '';
    note.classList.toggle('is-ok', !!okState);
  }
  function dayStatus(iso) {
    var p = iso.split('-');
    var d = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
    if (d.getDay() === 0) return { closed: true };
    if (holidays[iso]) return { closed: true };
    var t = new Date(); t.setHours(0, 0, 0, 0);
    var max = new Date(t.getTime()); max.setDate(max.getDate() + 30);
    if (d < t || d > max) return { closed: true };
    return { closed: false };
  }
  function paintCal() {
    if (label) label.textContent = monthLabel(cal);
    var y = cal.getFullYear(), m = cal.getMonth();
    var first = new Date(y, m, 1);
    var pad = (first.getDay() + 6) % 7;
    var html = '';
    var today = ymd(new Date());
    for (var i = 0; i < 42; i++) {
      var dd = new Date(y, m, 1 - pad + i);
      var iso = ymd(dd);
      var st = dayStatus(iso);
      var cls = 'tv-rdv-cell';
      if (dd.getMonth() !== m) cls += ' is-out';
      if (st.closed) cls += ' is-closed';
      if (iso === today) cls += ' is-today';
      if (iso === selDate) cls += ' is-sel';
      html += '<button type="button" class="' + cls + '" data-ymd="' + iso + '"' + (st.closed ? ' disabled' : '') + '>' + dd.getDate() + '</button>';
    }
    grid.innerHTML = html;
  }
  function loadSlots(iso) {
    selSlot = '';
    if (ok) ok.disabled = true;
    if (slotsBox) slotsBox.innerHTML = '<span style="color:#94a3b8;font-size:.8rem">Chargement…</span>';
    fetch('/tombola-visa.php?ajax=rdv_slots&date=' + encodeURIComponent(iso), { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.holidays) holidays = j.holidays;
        paintCal();
        var slots = (j && j.slots) || [];
        if (!slotsBox) return;
        if (!slots.length) {
          slotsBox.innerHTML = '<span style="color:#be123c;font-size:.8rem">' + (j && j.holiday ? ('Férié : ' + j.holiday) : 'Aucun créneau ce jour.') + '</span>';
          return;
        }
        slotsBox.innerHTML = slots.map(function (hm) {
          return '<button type="button" class="tv-rdv-slot" data-hm="' + hm + '">' + hm + '</button>';
        }).join('');
      })
      .catch(function () {
        if (slotsBox) slotsBox.innerHTML = '<span style="color:#be123c;font-size:.8rem">Créneaux indisponibles.</span>';
      });
  }
  function openRdv(btn) {
    currentCode = btn.getAttribute('data-code') || '';
    var nom = btn.getAttribute('data-nom') || '';
    selDate = '';
    selSlot = '';
    busy = false;
    cal = new Date();
    if (who) who.textContent = (nom ? nom + ' · ' : '') + currentCode;
    setNote('', false);
    if (ok) { ok.disabled = true; ok.textContent = 'Valider'; }
    if (slotsBox) slotsBox.innerHTML = '';
    pop.hidden = false;
    pop.classList.add('is-on');
    paintCal();
    fetch('/tombola-visa.php?ajax=rdv_slots', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j && j.holidays) holidays = j.holidays; paintCal(); })
      .catch(function () {});
  }
  function closeRdv() {
    if (busy) return;
    pop.classList.remove('is-on');
    pop.hidden = true;
  }
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('#tv-rdv-btn') : null;
    if (!btn) return;
    e.preventDefault();
    openRdv(btn);
  });
  grid.addEventListener('click', function (e) {
    var cell = e.target && e.target.closest ? e.target.closest('.tv-rdv-cell') : null;
    if (!cell || cell.disabled || busy) return;
    selDate = cell.getAttribute('data-ymd') || '';
    setNote('', false);
    paintCal();
    if (selDate) loadSlots(selDate);
  });
  if (slotsBox) {
    slotsBox.addEventListener('click', function (e) {
      var slot = e.target && e.target.closest ? e.target.closest('.tv-rdv-slot') : null;
      if (!slot || busy) return;
      selSlot = slot.getAttribute('data-hm') || '';
      Array.prototype.forEach.call(slotsBox.querySelectorAll('.tv-rdv-slot'), function (el) {
        el.classList.toggle('is-on', el === slot);
      });
      if (ok) ok.disabled = !(selDate && selSlot);
    });
  }
  var prev = document.getElementById('tv-rdv-prev');
  var next = document.getElementById('tv-rdv-next');
  if (prev) prev.addEventListener('click', function () { if (busy) return; cal.setMonth(cal.getMonth() - 1); paintCal(); });
  if (next) next.addEventListener('click', function () { if (busy) return; cal.setMonth(cal.getMonth() + 1); paintCal(); });
  if (no) no.addEventListener('click', closeRdv);
  pop.addEventListener('click', function (e) { if (e.target === pop) closeRdv(); });
  ok.addEventListener('click', function () {
    if (busy || !currentCode || !selDate || !selSlot) return;
    busy = true;
    ok.disabled = true;
    setNote('', false);
    var load = document.getElementById('pf-load');
    var loadText = load ? load.querySelector('.pf-ld-text') : null;
    var prevText = loadText ? loadText.textContent : '';
    var started = Date.now();
    if (load) {
      if (loadText) loadText.textContent = 'Prise du rendez-vous…';
      load.setAttribute('aria-label', 'Prise du rendez-vous…');
      load.classList.add('is-on');
    }
    var fd = new FormData();
    fd.append('ajax', 'rdv_book');
    fd.append('code', currentCode);
    fd.append('date_rdv', selDate);
    fd.append('heure_rdv', selSlot);
    var req = fetch('/tombola-visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .catch(function () { return null; });
    var wait = new Promise(function (resolve) { setTimeout(resolve, Math.max(0, 5000 - (Date.now() - started))); });
    Promise.all([req, wait]).then(function (pack) {
      if (loadText && prevText) loadText.textContent = prevText;
      if (load) {
        if (prevText) load.setAttribute('aria-label', prevText);
        load.classList.remove('is-on');
      }
      busy = false;
      var res = pack[0];
      if (res && res.success) {
        var when = selDate.split('-');
        var shown = (when.length === 3 ? (when[2] + '/' + when[1] + '/' + when[0]) : selDate) + ' à ' + selSlot;
        setNote('Rendez-vous ' + (res.code || '') + ' enregistré le ' + shown + '. Le client a reçu l’e-mail et le PDF.', true);
        ok.textContent = 'Enregistré';
        if (slotsBox) slotsBox.innerHTML = '';
        return;
      }
      ok.disabled = false;
      setNote((res && res.message) ? res.message : 'Enregistrement impossible.', false);
    });
  });
})();
</script>
<?php
if (function_exists('pf_loader_css')) {
    echo '<style>' . pf_loader_css() . '</style>';
}
if (function_exists('pf_loader_markup')) {
    echo pf_loader_markup(array('id' => 'pf-load', 'text' => 'Confirmation du paiement…'));
}
require __DIR__ . '/layout/footer.php';
?>
