<?php
/**
 * SMS Infobip — mêmes contacts / envoi que admin.php (PfInfobip, PfDossierContact, PfSmsBlocContacts).
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

function pf_sms_require_live(string $rel): bool
{
    $path = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/' . ltrim($rel, '/');
    if (!is_file($path)) {
        return false;
    }
    require_once $path;
    return true;
}

function pf_sms_bourse_hub(array $cfg): array
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $generated = (is_array($cfg) && !empty($cfg['paths']['generated']))
        ? (string) $cfg['paths']['generated']
        : ($root . '/generated');
    $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
        ? (string) $cfg['paths']['connexion']
        : ($root . '/connexion');
    $siteRoot = (is_array($cfg) && !empty($cfg['paths']['root']))
        ? (string) $cfg['paths']['root']
        : $root;
    $empty = array('success' => false);
    $store = $root . '/includes/ReminderStore.php';
    if (!is_file($store)) {
        return $empty;
    }
    require_once $store;
    if (!function_exists('computeHubFullStats')) {
        return $empty;
    }
    $GLOBALS['pf_hub_cfg'] = $cfg;
    if (function_exists('syncRappelsFromArchives')) {
        @syncRappelsFromArchives($siteRoot, $generated);
    }
    $stats = computeHubFullStats($generated, null, $connexion, $siteRoot);
    return is_array($stats) ? $stats : $empty;
}

function pf_sms_generated_dir(array $cfg): string
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    if (!empty($cfg['paths']['generated'])) {
        return rtrim(str_replace('\\', '/', (string) $cfg['paths']['generated']), '/');
    }
    return $root . '/generated';
}

function pf_sms_phone_key(string $tel): string
{
    $d = preg_replace('/\D+/', '', $tel) ?: '';
    if ($d === '') {
        return '';
    }
    if (strlen($d) >= 9) {
        return substr($d, -9);
    }
    return $d;
}

function pf_sms_is_weak_name(string $nom): bool
{
    $n = strtolower(trim($nom));
    return $n === '' || in_array($n, array('sans nom', 'client whatsapp', 'visiteur', 'inconnu', 'unknown', 'contact'), true);
}

function pf_sms_push_contact(array &$byKey, $row, string $source = ''): void
{
    if (!is_array($row)) {
        return;
    }
    $tel = trim((string) ($row['telephone'] ?? $row['phone'] ?? $row['tel'] ?? $row['whatsapp'] ?? $row['wa_id'] ?? ''));
    $key = pf_sms_phone_key($tel);
    if ($key === '' || strlen($key) < 8) {
        return;
    }
    $nom = trim((string) ($row['nom_complet'] ?? $row['nom'] ?? $row['name'] ?? $row['full_name'] ?? ''));
    $code = trim((string) ($row['dossier'] ?? $row['code'] ?? ''));
    $src = trim((string) ($row['source'] ?? $source));
    $digits = preg_replace('/\D+/', '', $tel) ?: $key;
    if (!isset($byKey[$key])) {
        $byKey[$key] = array(
            'nom' => $nom,
            'telephone' => $tel !== '' ? $tel : $digits,
            'dossier' => $code,
            'source' => $src,
        );
        return;
    }
    $cur = $byKey[$key];
    $curDigits = preg_replace('/\D+/', '', (string) $cur['telephone']) ?: '';
    if (strlen($digits) > strlen($curDigits)) {
        $cur['telephone'] = $tel;
    }
    if (pf_sms_is_weak_name((string) $cur['nom']) && !pf_sms_is_weak_name($nom)) {
        $cur['nom'] = $nom;
    } elseif (!pf_sms_is_weak_name($nom) && strlen($nom) > strlen((string) $cur['nom'])) {
        $cur['nom'] = $nom;
    }
    if ((string) $cur['dossier'] === '' && $code !== '') {
        $cur['dossier'] = $code;
    }
    if ($src !== '') {
        $have = array_filter(array_map('trim', explode(' · ', (string) $cur['source'])));
        if (!in_array($src, $have, true)) {
            $have[] = $src;
            $cur['source'] = implode(' · ', $have);
        }
    }
    $byKey[$key] = $cur;
}

function pf_sms_ingest_json_file(array &$byKey, string $path, string $source): void
{
    if (!is_file($path)) {
        return;
    }
    $raw = json_decode((string) @file_get_contents($path), true);
    if (!is_array($raw)) {
        return;
    }
    if (isset($raw['contacts']) && is_array($raw['contacts'])) {
        $raw = $raw['contacts'];
    } elseif (isset($raw['directory']) && is_array($raw['directory'])) {
        $raw = $raw['directory'];
    }
    $isMap = true;
    foreach ($raw as $k => $v) {
        if (is_array($v)) {
            $isMap = false;
            break;
        }
        if (!is_string($k) && !is_numeric($k)) {
            $isMap = false;
            break;
        }
    }
    if ($isMap && $raw !== array() && !isset($raw[0])) {
        foreach ($raw as $phone => $name) {
            if (is_array($name)) {
                pf_sms_push_contact($byKey, $name, $source);
            } else {
                pf_sms_push_contact($byKey, array('telephone' => (string) $phone, 'nom' => (string) $name), $source);
            }
        }
        return;
    }
    foreach ($raw as $row) {
        pf_sms_push_contact($byKey, $row, $source);
    }
}

function pf_sms_ingest_csv_file(array &$byKey, string $path): void
{
    if (!is_file($path)) {
        return;
    }
    $fh = @fopen($path, 'r');
    if (!is_resource($fh)) {
        return;
    }
    $first = true;
    while (($cols = fgetcsv($fh, 0, ',')) !== false) {
        if (!is_array($cols) || $cols === array()) {
            continue;
        }
        $a = trim((string) ($cols[0] ?? ''));
        $b = trim((string) ($cols[1] ?? ''));
        if ($first) {
            $first = false;
            $head = strtolower($a . ' ' . $b);
            if (strpos($head, 'nom') !== false || strpos($head, 'name') !== false || strpos($head, 'tel') !== false || strpos($head, 'phone') !== false) {
                continue;
            }
        }
        $tel = $b !== '' && preg_match('/\d{8,}/', $b) ? $b : (preg_match('/\d{8,}/', $a) ? $a : '');
        $nom = ($tel === $b) ? $a : (($tel === $a) ? $b : $a);
        if ($tel === '') {
            foreach ($cols as $cell) {
                if (preg_match('/\d{8,}/', (string) $cell)) {
                    $tel = trim((string) $cell);
                    break;
                }
            }
        }
        pf_sms_push_contact($byKey, array('nom' => $nom, 'telephone' => $tel), 'CSV');
    }
    fclose($fh);
}

function pf_sms_collect_all_directory(array $cfg): array
{
    $byKey = array();
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $gen = pf_sms_generated_dir($cfg);

    if (class_exists('PfSmsBlocContacts', false) && method_exists('PfSmsBlocContacts', 'collectDirectory')) {
        try {
            $dir = PfSmsBlocContacts::collectDirectory($cfg);
            $rows = array();
            if (is_array($dir)) {
                if (isset($dir['contacts']) && is_array($dir['contacts'])) {
                    $rows = $dir['contacts'];
                } elseif (isset($dir[0])) {
                    $rows = $dir;
                }
            }
            foreach ($rows as $row) {
                $src = trim((string) (is_array($row) ? ($row['source'] ?? '') : ''));
                if ($src === '') {
                    $src = 'Formulaire';
                }
                pf_sms_push_contact($byKey, $row, $src);
            }
        } catch (Throwable $e) {
            /* continue with other sources */
        }
    }

    pf_sms_ingest_json_file($byKey, $gen . '/sms-stored-contacts.json', 'CSV');
    pf_sms_ingest_json_file($byKey, $gen . '/sms-csv-contacts.json', 'CSV');
    pf_sms_ingest_json_file($byKey, $root . '/config/sms-stored-contacts.json', 'CSV');
    pf_sms_ingest_json_file($byKey, $gen . '/unipile-contact-names.json', 'WhatsApp');
    pf_sms_ingest_json_file($byKey, $gen . '/unipile-known-contacts.json', 'WhatsApp');
    foreach (array($gen, $root . '/config') as $dirCsv) {
        if (!is_dir($dirCsv)) {
            continue;
        }
        $scan = @scandir($dirCsv);
        if (!is_array($scan)) {
            continue;
        }
        foreach ($scan as $base) {
            if (!preg_match('/\.(csv|txt)$/i', (string) $base)) {
                continue;
            }
            if (!preg_match('/sms|contact|annuaire|csv/i', (string) $base)) {
                continue;
            }
            pf_sms_ingest_csv_file($byKey, $dirCsv . '/' . $base);
        }
    }

    pf_sms_require_live('includes/PfWhatsAppMeta.php');
    if (class_exists('PfWhatsAppMeta', false) && method_exists('PfWhatsAppMeta', 'loadInbox')) {
        try {
            $box = PfWhatsAppMeta::loadInbox();
            $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
            foreach ($convs as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $tel = (string) ($c['wa_id'] ?? $c['phone'] ?? '');
                $nom = trim((string) ($c['name'] ?? ''));
                if ($nom === '' && isset($c['profile']) && is_array($c['profile'])) {
                    $nom = trim((string) ($c['profile']['name'] ?? ''));
                }
                pf_sms_push_contact($byKey, array('telephone' => $tel, 'nom' => $nom), 'WhatsApp');
            }
        } catch (Throwable $e) {
        }
    }

    pf_sms_require_live('includes/PfAgentInbox.php');
    if (class_exists('PfAgentInbox', false) && method_exists('PfAgentInbox', 'publicInbox')) {
        try {
            $box = PfAgentInbox::publicInbox($cfg);
            $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
            foreach ($convs as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $p = is_array($c['profile'] ?? null) ? $c['profile'] : array();
                pf_sms_push_contact($byKey, array(
                    'nom' => (string) ($p['nom'] ?? $c['name'] ?? ''),
                    'telephone' => (string) ($p['telephone'] ?? $p['phone'] ?? ''),
                    'dossier' => (string) ($p['dossier'] ?? $c['dossier'] ?? ''),
                ), 'Keyna');
            }
        } catch (Throwable $e) {
        }
    }

    try {
        $hub = pf_sms_bourse_hub($cfg);
        foreach ($hub as $k => $rows) {
            if (!is_array($rows) || substr((string) $k, -5) !== '_list') {
                continue;
            }
            foreach ($rows as $row) {
                pf_sms_push_contact($byKey, $row, 'Bourse');
            }
        }
    } catch (Throwable $e) {
    }

    try {
        require_once __DIR__ . '/lib/pp-hub.php';
        $pp = pf_sub_pp_stats();
        foreach (array('nif', 'formulaire', 'paye', 'non_paye', 'nif_dispo', 'bank', 'termine_paye') as $k) {
            $rows = isset($pp[$k]) && is_array($pp[$k]) ? $pp[$k] : array();
            foreach ($rows as $row) {
                pf_sms_push_contact($byKey, $row, $k === 'nif' ? 'NIF' : 'Passeport');
            }
        }
    } catch (Throwable $e) {
    }

    try {
        require_once __DIR__ . '/lib/rdv-stats.php';
        $rdv = pf_sub_build_rdv_stats();
        foreach (array('nouveaux', 'aujourdhui', 'prochains', 'annulation', 'valides', 'rappels', 'all') as $k) {
            $rows = isset($rdv[$k]) && is_array($rdv[$k]) ? $rdv[$k] : array();
            foreach ($rows as $row) {
                pf_sms_push_contact($byKey, $row, 'Rendez-vous');
            }
        }
    } catch (Throwable $e) {
    }

    try {
        $visa = pf_sms_visa_stats();
        $visaRows = isset($visa['lists']['tous']) && is_array($visa['lists']['tous']) ? $visa['lists']['tous'] : array();
        foreach ($visaRows as $row) {
            pf_sms_push_contact($byKey, $row, 'Visa');
        }
    } catch (Throwable $e) {
    }

    $contacts = array_values($byKey);
    usort($contacts, static function ($a, $b) {
        return strcasecmp((string) ($a['nom'] ?? ''), (string) ($b['nom'] ?? ''));
    });
    return array(
        'success' => true,
        'contacts' => $contacts,
        'total' => count($contacts),
        'message' => count($contacts) . ' contact(s) unique(s)',
    );
}

function pf_sms_visa_stats(): array
{
    $counts = array(
        'nouveaux' => 0, 'en_cours' => 0, 'refus' => 0, 'approuve' => 0, 'non_confirme' => 0,
    );
    $lists = array(
        'nouveaux' => array(), 'en_cours' => array(), 'refus' => array(),
        'approuve' => array(), 'non_confirme' => array(),
    );
    $file = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/PfVoyageStore.php';
    if (!is_file($file)) {
        return array('counts' => $counts, 'lists' => $lists);
    }
    require_once $file;
    if (!class_exists('PfVoyageStore', false) || !method_exists('PfVoyageStore', 'listAll')) {
        return array('counts' => $counts, 'lists' => $lists);
    }
    $raw = PfVoyageStore::listAll();
    if (!is_array($raw)) {
        return array('counts' => $counts, 'lists' => $lists);
    }
    foreach ($raw as $row) {
        if (!is_array($row)) {
            continue;
        }
        $st = strtolower(trim((string) ($row['status'] ?? $row['etat'] ?? $row['bloc'] ?? 'recu')));
        $bloc = 'nouveaux';
        if (in_array($st, array('refuse', 'refus', 'rejected'), true)) {
            $bloc = 'refus';
        } elseif (in_array($st, array('valide', 'approuve', 'approved', 'ok'), true)) {
            $bloc = 'approuve';
        } elseif (in_array($st, array('en_cours', 'rdv', 'cours', 'traitement'), true)) {
            $bloc = 'en_cours';
        } elseif (in_array($st, array('non_confirme', 'nonconfirme', 'non-confirme'), true)) {
            $bloc = 'non_confirme';
        } elseif (in_array($st, array('nouveaux', 'en_cours', 'refus', 'approuve', 'non_confirme'), true)) {
            $bloc = $st;
        }
        $item = array(
            'code' => (string) ($row['code'] ?? ''),
            'nom' => (string) ($row['nom'] ?? $row['nom_complet'] ?? ''),
            'telephone' => trim((string) (($row['dial'] ?? '') . ' ' . ($row['telephone'] ?? $row['phone'] ?? ''))),
            'dossier' => (string) ($row['code'] ?? ''),
        );
        $counts[$bloc]++;
        $lists[$bloc][] = $item;
    }
    $lists['tous'] = array_merge(
        $lists['nouveaux'],
        $lists['en_cours'],
        $lists['approuve'],
        $lists['refus'],
        $lists['non_confirme']
    );
    $counts['tous'] = count($lists['tous']);
    return array('counts' => $counts, 'lists' => $lists);
}

function pf_sms_visa_catalog_service(): array
{
    return array(
        'id' => 'visa',
        'label' => 'Visa',
        'blocs' => array(
            array('id' => 'tous', 'label' => 'Tous les dossiers'),
            array('id' => 'nouveaux', 'label' => 'Nouveaux dossiers'),
            array('id' => 'en_cours', 'label' => 'Dossier en cours'),
            array('id' => 'refus', 'label' => 'Dossier Refus'),
            array('id' => 'approuve', 'label' => 'Dossier Approuvé'),
            array('id' => 'non_confirme', 'label' => 'Dossier non confirmé'),
        ),
    );
}

function pf_sms_service_catalog(): array
{
    $services = array();
    if (class_exists('PfSmsBlocContacts', false) && method_exists('PfSmsBlocContacts', 'catalog')) {
        $raw = PfSmsBlocContacts::catalog();
        if (is_array($raw)) {
            $services = $raw;
        }
    }
    $hasVisa = false;
    foreach ($services as $svc) {
        if (is_array($svc) && strtolower((string) ($svc['id'] ?? '')) === 'visa') {
            $hasVisa = true;
            break;
        }
    }
    if (!$hasVisa) {
        $services[] = pf_sms_visa_catalog_service();
    }
    return $services;
}

function pf_sms_from_rows(array $rows, $cfg): array
{
    if (class_exists('PfSmsBlocContacts', false) && method_exists('PfSmsBlocContacts', 'fromRows')) {
        $out = PfSmsBlocContacts::fromRows($rows, $cfg, true);
        return is_array($out) ? $out : array();
    }
    $contacts = array();
    foreach ($rows as $r) {
        if (!is_array($r)) {
            continue;
        }
        $tel = trim((string) ($r['telephone'] ?? $r['phone'] ?? $r['tel'] ?? $r['whatsapp'] ?? ''));
        $nom = trim((string) ($r['nom_complet'] ?? $r['nom'] ?? ''));
        $code = trim((string) ($r['dossier'] ?? $r['code'] ?? ''));
        if ($tel === '') {
            continue;
        }
        $contacts[] = array('nom' => $nom, 'telephone' => $tel, 'dossier' => $code);
    }
    return $contacts;
}

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax !== '') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $cfgLocal = isset($cfg) && is_array($cfg) ? $cfg : array();
    pf_sms_require_live('includes/PfInfobip.php');
    pf_sms_require_live('includes/PfDossierContact.php');
    pf_sms_require_live('includes/PfSmsBlocContacts.php');
    try {
        if ($ajax === 'sms_dossier_lookup' && class_exists('PfDossierContact', false)) {
            echo json_encode(PfDossierContact::lookup((string) ($_POST['code'] ?? $_GET['code'] ?? ''), $cfgLocal), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'sms_dossier_search' && class_exists('PfDossierContact', false)) {
            echo json_encode(PfDossierContact::search((string) ($_POST['q'] ?? $_GET['q'] ?? ''), $cfgLocal, 12), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'sms_contacts_directory') {
            @set_time_limit(90);
            echo json_encode(pf_sms_collect_all_directory($cfgLocal), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'sms_bloc_catalog') {
            echo json_encode(array('success' => true, 'services' => pf_sms_service_catalog()), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'sms_bloc_preview' || $ajax === 'sms_bloc_contacts') {
            $service = strtolower(trim((string) ($_POST['service'] ?? $_GET['service'] ?? '')));
            $bloc = strtolower(trim((string) ($_POST['bloc'] ?? $_GET['bloc'] ?? '')));
            $services = pf_sms_service_catalog();
            $picked = null;
            foreach ($services as $svc) {
                if ((string) ($svc['id'] ?? '') === $service) {
                    $picked = $svc;
                    break;
                }
            }
            if (!$picked) {
                echo json_encode(array('success' => false, 'message' => 'Service inconnu.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($ajax === 'sms_bloc_preview') {
                $counts = array();
                if ($service === 'bourses') {
                    $hub = pf_sms_bourse_hub($cfgLocal);
                    foreach ($picked['blocs'] as $b) {
                        $id = (string) $b['id'];
                        $ck = (class_exists('PfSmsBlocContacts', false) && method_exists('PfSmsBlocContacts', 'hubCountKey'))
                            ? PfSmsBlocContacts::hubCountKey($id) : $id;
                        $counts[$id] = $ck !== '' ? (int) ($hub[$ck] ?? 0) : 0;
                    }
                } elseif ($service === 'passeport' || $service === 'nif') {
                    require_once __DIR__ . '/lib/pp-hub.php';
                    $pp = pf_sub_pp_stats();
                    $c = is_array($pp['counts'] ?? null) ? $pp['counts'] : array();
                    foreach ($picked['blocs'] as $b) {
                        $id = (string) $b['id'];
                        $counts[$id] = (int) ($c[$id] ?? 0);
                    }
                } elseif ($service === 'rdv') {
                    require_once __DIR__ . '/lib/rdv-stats.php';
                    $rdv = pf_sub_build_rdv_stats();
                    foreach ($picked['blocs'] as $b) {
                        $id = (string) $b['id'];
                        $list = is_array($rdv[$id] ?? null) ? $rdv[$id] : array();
                        $counts[$id] = count($list);
                    }
                } elseif ($service === 'visa') {
                    $visa = pf_sms_visa_stats();
                    $c = is_array($visa['counts'] ?? null) ? $visa['counts'] : array();
                    foreach ($picked['blocs'] as $b) {
                        $id = (string) $b['id'];
                        $counts[$id] = (int) ($c[$id] ?? 0);
                    }
                }
                $blocs = array();
                foreach ($picked['blocs'] as $b) {
                    $id = (string) $b['id'];
                    $blocs[] = array_merge($b, array('count' => (int) ($counts[$id] ?? 0)));
                }
                echo json_encode(array(
                    'success' => true,
                    'service' => $picked['id'],
                    'label' => $picked['label'] ?? $service,
                    'blocs' => $blocs,
                ), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($service === '' || $bloc === '') {
                echo json_encode(array('success' => false, 'message' => 'Service et bloc requis.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $rows = array();
            if ($service === 'bourses') {
                $hub = pf_sms_bourse_hub($cfgLocal);
                $lk = (class_exists('PfSmsBlocContacts', false) && method_exists('PfSmsBlocContacts', 'hubListKey'))
                    ? PfSmsBlocContacts::hubListKey($bloc) : ($bloc . '_list');
                $rows = ($lk !== '' && isset($hub[$lk]) && is_array($hub[$lk])) ? $hub[$lk] : array();
            } elseif ($service === 'passeport' || $service === 'nif') {
                require_once __DIR__ . '/lib/pp-hub.php';
                $pp = pf_sub_pp_stats();
                $rows = isset($pp[$bloc]) && is_array($pp[$bloc]) ? $pp[$bloc] : array();
            } elseif ($service === 'rdv') {
                require_once __DIR__ . '/lib/rdv-stats.php';
                $rdv = pf_sub_build_rdv_stats();
                $rows = isset($rdv[$bloc]) && is_array($rdv[$bloc]) ? $rdv[$bloc] : array();
            } elseif ($service === 'visa') {
                $visa = pf_sms_visa_stats();
                $lists = is_array($visa['lists'] ?? null) ? $visa['lists'] : array();
                $rows = isset($lists[$bloc]) && is_array($lists[$bloc]) ? $lists[$bloc] : array();
            }
            $contacts = pf_sms_from_rows($rows, $cfgLocal);
            if (!$contacts) {
                foreach ($rows as $r) {
                    if (!is_array($r)) {
                        continue;
                    }
                    $tel = trim((string) ($r['telephone'] ?? $r['phone'] ?? $r['tel'] ?? ''));
                    if ($tel === '') {
                        continue;
                    }
                    $contacts[] = array(
                        'nom' => trim((string) ($r['nom_complet'] ?? $r['nom'] ?? '')),
                        'telephone' => $tel,
                        'dossier' => trim((string) ($r['dossier'] ?? $r['code'] ?? '')),
                    );
                }
            }
            $withPhone = array();
            $withoutPhone = 0;
            foreach ($contacts as $c) {
                if (!empty($c['telephone'])) {
                    $withPhone[] = $c;
                } else {
                    $withoutPhone++;
                }
            }
            $blocLabel = $bloc;
            foreach ($picked['blocs'] as $b) {
                if ((string) ($b['id'] ?? '') === $bloc && !empty($b['label'])) {
                    $blocLabel = (string) $b['label'];
                    break;
                }
            }
            if ($service !== 'visa' && class_exists('PfSmsBlocContacts', false) && method_exists('PfSmsBlocContacts', 'blocLabel')) {
                $blocLabel = PfSmsBlocContacts::blocLabel($service, $bloc);
            }
            echo json_encode(array(
                'success' => true,
                'service' => $service,
                'bloc' => $bloc,
                'bloc_label' => $blocLabel,
                'total' => count($contacts),
                'with_phone' => count($withPhone),
                'without_phone' => $withoutPhone,
                'contacts' => $withPhone,
                'message' => count($withPhone) > 0
                    ? (count($withPhone) . ' destinataire(s) pour ' . $blocLabel)
                    : ('Aucun téléphone exploitable dans ' . $blocLabel),
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'infobip_send_sms') {
            @set_time_limit(120);
            if (!class_exists('PfInfobip', false)) {
                echo json_encode(array('success' => false, 'message' => 'PfInfobip introuvable.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $toRaw = (string) ($_POST['to'] ?? '');
            $text = (string) ($_POST['text'] ?? '');
            $from = (string) ($_POST['from'] ?? '');
            $parts = array();
            $jsonList = json_decode($toRaw, true);
            if (is_array($jsonList)) {
                foreach ($jsonList as $item) {
                    if (is_string($item) || is_numeric($item)) {
                        $parts[] = trim((string) $item);
                    }
                }
            } else {
                $parts = preg_split('/[\s,;]+/', $toRaw) ?: array();
                $parts = array_values(array_filter(array_map('trim', $parts)));
            }
            if (count($parts) === 0) {
                echo json_encode(array('success' => false, 'message' => 'Aucun destinataire.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (count($parts) === 1) {
                echo json_encode(PfInfobip::sendSms($parts[0], $text, $cfgLocal, $from), JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode(PfInfobip::sendSmsBulk($parts, $text, $cfgLocal, $from, 200), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Action inconnue.'), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (!empty($PF_SMS_AS_MARKETING)) {
    $pageTitle = 'SMS PUB';
    $pageSub = 'Campagnes SMS par blocs';
    $pageNav = 'marketing';
    $pageMktChannel = 'sms_pub';
} else {
    $pageTitle = 'SMS Infobip';
    $pageSub = 'Envoi par dossier / téléphone';
    $pageNav = 'messages';
    $pageMsgChannel = 'sms_infobip';
}
require __DIR__ . '/layout/header.php';
?>
<style>
:root{--sms-line:#e2e8f0;--sms-ink:#0f172a;--sms-muted:#64748b;--sms-navy:#0b3d6e}
.app-content{padding:0!important;background:#f8fafc}
.pf-sms-shell{max-width:none;margin:0;padding:.85rem 1rem 1.25rem;min-height:calc(100vh - 72px)}
<?php if (!empty($PF_SMS_AS_MARKETING)) { ?>
.app-content{background:#071018!important}
#view-sms-infobip{position:relative;overflow:hidden;min-height:calc(100vh - 72px)}
.pf-sms-sky-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none;background:#071018}
#view-sms-infobip:after{content:'';position:absolute;inset:0;z-index:1;pointer-events:none;background:linear-gradient(180deg,rgba(7,16,24,.28),rgba(7,16,24,.18) 40%,rgba(7,16,24,.35))}
.pf-sms-shell{position:relative;z-index:2}
<?php } ?>
.pf-sms-pane-title{margin:0 0 .65rem;color:#0b3d6e;font-weight:900;font-size:1.05rem;display:flex;align-items:center;gap:.45rem}
.pf-sms-pane-title i{color:#0d9488}
<?php if (!empty($PF_SMS_AS_MARKETING)) { ?>
.pf-sms-pane-title{color:#fff!important}
.pf-sms-pane-title i{color:#ff8a4c!important}
<?php } ?>
.pf-sms-layout{display:flex;flex-direction:column;gap:.65rem}
.pf-sms-top{display:flex;flex-wrap:nowrap;align-items:stretch;gap:.65rem}
.pf-sms-layout .settings-card{background:#fff;border:1px solid #e2e8f0;border-radius:.85rem;padding:.7rem .8rem;box-shadow:0 4px 14px rgba(15,23,42,.04);flex:1 1 0;min-width:0}
.pf-sms-layout .settings-card h3{display:flex;align-items:center;gap:.4rem;margin:0 0 .2rem;color:#0b3d6e;font-size:.88rem;font-weight:800}
.pf-sms-layout .settings-card .hint{margin:0 0 .55rem;font-size:.72rem;color:#64748b}
.pf-sms-layout .settings-field label{display:block;margin-bottom:.2rem;font-size:.72rem;color:#0b3d6e;font-weight:750}
.pf-sms-search-wrap{position:relative}
.pf-sms-search-row{display:flex;align-items:center;gap:.55rem;border:1.5px solid var(--sms-line);border-radius:.9rem;padding:.55rem .75rem;background:#f8fafc}
.pf-sms-search-row input{flex:1;border:0;outline:0;background:transparent;font-size:.95rem;font-weight:700;min-width:0}
.pf-sms-suggest{position:absolute;left:0;right:0;top:calc(100% + .35rem);z-index:20;background:#fff;border:1px solid var(--sms-line);border-radius:.9rem;box-shadow:0 16px 36px rgba(15,23,42,.14);max-height:240px;overflow:auto;display:none}
.pf-sms-suggest.is-open{display:block}
.pf-sms-suggest button{display:flex;flex-direction:column;width:100%;border:0;background:transparent;cursor:pointer;text-align:left;padding:.7rem .85rem;border-bottom:1px solid #f1f5f9}
.pf-sms-suggest strong{font-size:.88rem;color:var(--sms-navy)}
.pf-sms-suggest span{font-size:.75rem;color:var(--sms-muted)}
.pf-sms-pills{display:flex;flex-wrap:wrap;gap:.4rem;min-height:2rem;max-height:7.5rem;overflow:auto;padding:.45rem;border:1.5px dashed var(--sms-line);border-radius:.75rem;background:#f8fafc;margin-top:.5rem}
.pf-sms-pills:empty::before{content:'Aucun destinataire — recherche, bloc, annuaire ou ajout manuel';color:#94a3b8;font-size:.8rem;font-weight:650;padding:.35rem}
.pf-sms-pill{display:inline-flex;align-items:center;gap:.4rem;background:#ecfeff;border:1px solid #bae6fd;color:#0c4a6e;border-radius:999px;padding:.35rem .55rem .35rem .7rem;font-size:.78rem;font-weight:800}
.pf-sms-pill button{border:0;background:rgba(12,74,110,.12);width:1.35rem;height:1.35rem;border-radius:999px;cursor:pointer}
.pf-sms-select{width:100%;border:1.5px solid var(--sms-line);border-radius:.55rem;padding:.45rem .65rem;font-weight:700}
.pf-sms-blocs{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.35rem}
.pf-sms-bloc{border:1px solid #cbd5e1;background:#fff;border-radius:.7rem;padding:.45rem .65rem;cursor:pointer;font-weight:800;font-size:.78rem;color:#0b3d6e}
.pf-sms-bloc.is-on{background:#0d9488;border-color:#0d9488;color:#fff}
.pf-sms-bloc em{font-style:normal;opacity:.75;margin-left:.25rem}
.pf-sms-dir-actions{display:flex;flex-wrap:wrap;gap:.35rem;position:relative;z-index:6}
.pf-sms-dir-btn{border:1px solid #cbd5e1;background:#fff;color:#334155;border-radius:.5rem;padding:.32rem .65rem;font-size:.72rem;font-weight:800;cursor:pointer;pointer-events:auto;position:relative;z-index:7}
.pf-sms-dir-btn-primary{background:#0d9488;border-color:#0d9488;color:#fff}
.pf-sms-dir-list{max-height:calc(5 * 3.05rem);overflow-y:auto;overflow-x:hidden;border:1.5px solid var(--sms-line);border-radius:.75rem;background:#fff;margin-top:.4rem;-webkit-overflow-scrolling:touch}
.pf-sms-dir-item{display:grid;grid-template-columns:1fr auto;gap:.15rem .75rem;align-items:center;height:3.05rem;box-sizing:border-box;padding:.4rem .75rem;border-bottom:1px solid #f1f5f9;cursor:pointer}
.pf-sms-dir-item.is-on{background:#ecfeff}
.pf-sms-dir-item strong{display:block;font-size:.84rem;color:var(--sms-navy)}
.pf-sms-dir-item span{display:block;font-size:.72rem;color:var(--sms-muted);font-weight:700}
.pf-sms-manual{display:grid;grid-template-columns:1fr 1fr auto;gap:.45rem;margin-top:.55rem}
.pf-sms-manual input{border:1.5px solid var(--sms-line);border-radius:.55rem;padding:.42rem .65rem;font-weight:700}
.pf-sms-manual button,.pf-sms-send{border:0;border-radius:.55rem;cursor:pointer;font-weight:900;padding:.42rem .75rem}
.pf-sms-manual button{background:#e2e8f0}
.pf-sms-text{width:100%;min-height:5rem;border:1.5px solid var(--sms-line);border-radius:.75rem;padding:.65rem .8rem;font:inherit;font-weight:650}
.pf-sms-meta{display:flex;justify-content:space-between;flex-wrap:wrap;gap:.75rem;margin-top:.55rem;font-size:.78rem;font-weight:750;color:var(--sms-muted)}
.pf-sms-count-pill{display:inline-flex;min-width:1.2rem;padding:0 .35rem;border-radius:999px;background:#0d9488;color:#fff;font-size:.7rem;align-items:center;justify-content:center}
.pf-sms-actions{display:flex;justify-content:flex-end;margin-top:.55rem}
.pf-sms-send{display:inline-flex;align-items:center;gap:.45rem;background:linear-gradient(135deg,#ff5a00,#ea580c);color:#fff;box-shadow:0 8px 18px rgba(255,90,0,.22);padding:.55rem 1rem}
.pf-sms-send.is-busy{opacity:.72;cursor:wait;pointer-events:none}
.pf-sms-send-overlay{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;background:rgba(7,32,58,.42);backdrop-filter:blur(7px)}
.pf-sms-send-overlay.is-on{display:flex;animation:pfSmsFadeIn .22s ease}
.pf-sms-loader-card{display:flex;flex-direction:column;align-items:center;gap:.85rem;padding:1.6rem 1.8rem;border-radius:1.25rem;background:linear-gradient(180deg,#ffffff,#ecfeff);box-shadow:0 24px 50px rgba(14,116,144,.28),0 0 0 1px rgba(45,212,191,.35);min-width:16rem;text-align:center}
.pf-sms-ring{width:3.4rem;height:3.4rem;border-radius:999px;border:4px solid #ccfbf1;border-top-color:#0d9488;border-right-color:#38bdf8;animation:pfSmsSpin .85s linear infinite;box-shadow:0 0 0 6px rgba(13,148,136,.08)}
.pf-sms-loader-card p{margin:0;font-weight:900;font-size:1.02rem;color:#0b3d6e}
.pf-sms-loader-sub{font-size:.78rem;font-weight:750;color:#0f766e}
.pf-sms-toast{margin-top:.7rem;display:none;align-items:flex-start;gap:.7rem;padding:.85rem 1rem;border-radius:1rem;font-weight:800;line-height:1.35;animation:pfSmsPop .35s ease}
.pf-sms-toast.is-on{display:flex}
.pf-sms-toast.ok{background:linear-gradient(135deg,#ecfdf5,#d1fae5);border:1.5px solid #6ee7b7;color:#065f46;box-shadow:0 10px 24px rgba(16,185,129,.18)}
.pf-sms-toast.err{background:linear-gradient(135deg,#fef2f2,#fee2e2);border:1.5px solid #fca5a5;color:#991b1b;box-shadow:0 10px 24px rgba(239,68,68,.14)}
.pf-sms-toast i{width:2rem;height:2rem;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;font-size:.95rem}
.pf-sms-toast.ok i{background:#10b981;color:#fff}
.pf-sms-toast.err i{background:#ef4444;color:#fff}
.pf-sms-toast strong{display:block;font-size:.95rem}
.pf-sms-toast span{display:block;font-size:.78rem;font-weight:700;opacity:.85;margin-top:.12rem}
@keyframes pfSmsSpin{to{transform:rotate(360deg)}}
@keyframes pfSmsFadeIn{from{opacity:0}to{opacity:1}}
@keyframes pfSmsPop{from{opacity:0;transform:translateY(8px) scale(.98)}to{opacity:1;transform:none}}
.pf-sms-status{margin-top:.55rem;font-size:.84rem;font-weight:750;min-height:1.2em}
.pf-sms-status.ok{color:#047857}.pf-sms-status.err{color:#b91c1c}
.pf-sms-bloc-status,.pf-sms-dir-status{font-size:.72rem;font-weight:750;color:var(--sms-muted);min-height:1em}
@media(max-width:900px){.pf-sms-top,.pf-sms-manual{display:block}.pf-sms-manual>*{width:100%;margin-top:.35rem}}
</style>
<section id="view-sms-infobip">
<?php if (!empty($PF_SMS_AS_MARKETING)) { ?>
  <video class="pf-sms-sky-video" autoplay muted loop playsinline preload="auto" aria-hidden="true">
    <source src="https://paisiblefly.com/univer-2.mp4" type="video/mp4" />
  </video>
<?php } ?>
  <div class="pf-sms-shell">
    <h2 class="pf-sms-pane-title"><i class="fa-solid fa-comment-sms"></i> SMS Infobip</h2>
    <div class="pf-sms-layout" id="pf-sms-root">
      <div class="pf-sms-top">
        <div class="settings-card">
          <h3><i class="fa-solid fa-magnifying-glass"></i> Recherche</h3>
          <p class="hint">Dossier, nom ou numéro de téléphone.</p>
          <div class="pf-sms-search-wrap" id="pf-sms-search-wrap">
            <div class="pf-sms-search-row">
              <i class="fa-solid fa-magnifying-glass"></i>
              <input type="search" id="pf-sms-search" placeholder="B-534-242, nom ou +243…" autocomplete="off" />
            </div>
            <div class="pf-sms-suggest" id="pf-sms-suggest"></div>
          </div>
          <div class="pf-sms-pills" id="pf-sms-pills"></div>
        </div>
        <div class="settings-card">
          <h3><i class="fa-solid fa-layer-group"></i> Blocs de contacts</h3>
          <p class="hint">Choisissez un service, puis un dossier pour remplir les destinataires.</p>
          <div class="settings-field">
            <label for="pf-sms-service">Service</label>
            <select id="pf-sms-service" class="pf-sms-select">
              <option value="">Choisir un service</option>
              <option value="bourses">Bourses</option>
              <option value="passeport">Passeport</option>
              <option value="nif">NIF</option>
              <option value="rdv">Rendez-vous</option>
              <option value="visa">Visa</option>
            </select>
          </div>
          <p class="pf-sms-bloc-status" id="pf-sms-bloc-status"></p>
          <div class="pf-sms-blocs" id="pf-sms-blocs"></div>
        </div>
      </div>
      <div class="settings-card">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:.65rem;flex-wrap:wrap">
          <h3><i class="fa-solid fa-address-book"></i> Annuaire <span class="pf-sms-count-pill" id="pf-sms-dir-count">0</span></h3>
          <div class="pf-sms-dir-actions">
            <button type="button" class="pf-sms-dir-btn pf-sms-dir-btn-primary" id="pf-sms-dir-select-all">Tout sélectionner</button>
            <button type="button" class="pf-sms-dir-btn" id="pf-sms-clear-recipients">Vider</button>
            <button type="button" class="pf-sms-dir-btn" id="pf-sms-dir-reload">Actualiser</button>
          </div>
        </div>
        <div class="pf-sms-dir-filter" style="margin:.4rem 0">
          <input type="search" id="pf-sms-dir-filter" class="pf-sms-select" placeholder="Filtrer nom, numéro ou dossier" autocomplete="off" />
        </div>
        <p class="pf-sms-dir-status" id="pf-sms-dir-status"></p>
        <div class="pf-sms-dir-list" id="pf-sms-dir-list"></div>
        <h3 style="margin-top:.8rem"><i class="fa-solid fa-user-plus"></i> Ajout manuel</h3>
        <div class="pf-sms-manual">
          <input type="text" id="pf-sms-manual-name" placeholder="Nom" autocomplete="off" />
          <input type="tel" id="pf-sms-manual-tel" placeholder="Téléphone" autocomplete="off" />
          <button type="button" id="pf-sms-manual-add">Ajouter</button>
        </div>
      </div>
      <div class="settings-card">
        <h3><i class="fa-solid fa-comment-sms"></i> Message</h3>
        <p class="hint">Le texte part vers les destinataires choisis.</p>
        <textarea id="pf-sms-text" class="pf-sms-text" rows="5" placeholder="Votre message…"></textarea>
        <div class="pf-sms-meta">
          <span id="pf-sms-counter">0 caractère · 0 SMS</span>
          <span><span class="pf-sms-count-pill" id="pf-sms-count-pill">0</span> destinataire(s)</span>
        </div>
        <div class="pf-sms-actions">
          <button type="button" class="pf-sms-send" id="pf-sms-send"><i class="fa-solid fa-paper-plane"></i> <span>Envoyer</span></button>
        </div>
        <p class="pf-sms-status" id="pf-sms-status" hidden></p>
        <div class="pf-sms-toast" id="pf-sms-toast" hidden>
          <i class="fa-solid fa-circle-check"></i>
          <div>
            <strong id="pf-sms-toast-title">Message envoyé avec succès</strong>
            <span id="pf-sms-toast-sub"></span>
          </div>
        </div>
      </div>
    </div>
  </div>
  <div class="pf-sms-send-overlay" id="pf-sms-send-overlay" hidden>
    <div class="pf-sms-loader-card">
      <span class="pf-sms-ring" aria-hidden="true"></span>
      <p>Envoi en cours…</p>
      <span class="pf-sms-loader-sub" id="pf-sms-loader-sub">Préparation du SMS</span>
    </div>
  </div>
</section>
<script>
(function () {
  var recipients = [];
  var selectedKeys = {};
  var directory = [];
  var searchTimer = null;
  var dirBound = false;
  function $(id){ return document.getElementById(id); }
  function esc(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function normTel(t){
    var d = String(t||'').replace(/\D+/g,'');
    return d.length >= 9 ? d.slice(-9) : d;
  }
  async function postSms(action, fields) {
    var fd = new FormData();
    fd.append('ajax', action);
    Object.keys(fields||{}).forEach(function(k){ fd.append(k, fields[k]==null?'':String(fields[k])); });
    var res = await fetch(window.location.pathname || '/sms.php', { method:'POST', body:fd, credentials:'same-origin' });
    var t = await res.text();
    try { return JSON.parse(t); } catch(_) {
      var a=t.indexOf('{'), b=t.lastIndexOf('}');
      if (a>=0&&b>a) try { return JSON.parse(t.slice(a,b+1)); } catch(e){}
      return { success:false, message:'Réponse invalide.' };
    }
  }
  function contactRow(item) {
    var tel = String((item&& (item.telephone || item.phone || item.tel)) || '').trim();
    return {
      nom: String((item&& (item.nom || item.nom_complet || item.name)) || '').trim(),
      telephone: tel,
      dossier: String((item&& (item.dossier || item.code)) || '').trim()
    };
  }
  function syncKeys() {
    selectedKeys = {};
    recipients.forEach(function(r){
      var k = normTel(r.telephone);
      if (k) selectedKeys[k] = true;
    });
  }
  function isSelected(tel){ return !!selectedKeys[normTel(tel)]; }
  function addRecipient(item, silent) {
    var row = contactRow(item || {});
    var tel = normTel(row.telephone);
    if (!tel || selectedKeys[tel]) return false;
    recipients.push(row);
    selectedKeys[tel] = true;
    if (!silent) { paintRecipients(); paintDirectory(); }
    return true;
  }
  function addMany(list) {
    var n = 0;
    (list || []).forEach(function(item){ if (addRecipient(item, true)) n++; });
    paintRecipients();
    paintDirectory();
    return n;
  }
  function selectAllDirectory() {
    var n = addMany(directory);
    var st = $('pf-sms-dir-status');
    if (st) st.textContent = n ? (recipients.length+' destinataire(s) sélectionné(s)') : 'Aucun nouveau numéro à sélectionner.';
  }
  function clearSelection() {
    recipients = [];
    selectedKeys = {};
    paintRecipients();
    paintDirectory();
    var st = $('pf-sms-dir-status');
    if (st) st.textContent = 'Sélection vidée.';
  }
  function removeRecipient(tel) {
    var n = normTel(tel);
    recipients = recipients.filter(function(r){ return normTel(r.telephone)!==n; });
    delete selectedKeys[n];
    paintRecipients();
    paintDirectory();
  }
  function paintRecipients() {
    var box = $('pf-sms-pills');
    var pillN = $('pf-sms-count-pill');
    if (pillN) pillN.textContent = String(recipients.length);
    if (!box) return;
    if (recipients.length > 40) {
      box.innerHTML = '<span class="pf-sms-pill"><b>'+recipients.length+' destinataires sélectionnés</b></span>';
      updateCounter();
      return;
    }
    box.innerHTML = recipients.map(function(r){
      return '<span class="pf-sms-pill"><b>'+esc(r.nom||r.telephone)+'</b><em>'+esc(r.telephone)+'</em><button type="button" data-rm="'+esc(r.telephone)+'">×</button></span>';
    }).join('');
    box.querySelectorAll('[data-rm]').forEach(function(btn){
      btn.addEventListener('click', function(){ removeRecipient(btn.getAttribute('data-rm')); });
    });
    updateCounter();
  }
  function paintDirectory() {
    var list = $('pf-sms-dir-list');
    var q = String(($('pf-sms-dir-filter')&&$('pf-sms-dir-filter').value)||'').trim().toLowerCase();
    var rows = directory;
    if (q) rows = rows.filter(function(c){
      return (String(c.nom||'')+' '+String(c.telephone||'')+' '+String(c.dossier||'')+' '+String(c.source||'')).toLowerCase().indexOf(q)>=0;
    });
    if ($('pf-sms-dir-count')) $('pf-sms-dir-count').textContent = String(directory.length);
    if (!list) return;
    if (!rows.length) {
      list.innerHTML = '<div style="padding:.85rem;color:#94a3b8;font-weight:650">Aucun contact.</div>';
      return;
    }
    list.innerHTML = rows.map(function(c){
      var on = isSelected(c.telephone);
      var meta = esc(c.telephone||'')+(c.dossier?' · '+esc(c.dossier):'')+(c.source?' · '+esc(c.source):'');
      return '<div class="pf-sms-dir-item'+(on?' is-on':'')+'" data-tel="'+esc(c.telephone)+'">'
        +'<div><strong>'+esc(c.nom||c.telephone||'')+'</strong><span>'+meta+'</span></div>'
        +'<button type="button" class="pf-sms-dir-btn '+(on?'pf-sms-dir-btn-primary':'')+'">'+(on?'Retirer':'Ajouter')+'</button></div>';
    }).join('');
    if (!dirBound) {
      dirBound = true;
      list.addEventListener('click', function(e){
        var row = e.target.closest('.pf-sms-dir-item');
        if (!row) return;
        e.preventDefault();
        var tel = row.getAttribute('data-tel')||'';
        var hit = directory.find(function(c){ return normTel(c.telephone)===normTel(tel); }) || { telephone: tel };
        if (isSelected(tel)) removeRecipient(tel);
        else addRecipient(hit);
      });
    }
  }
  function updateCounter() {
    var text = String(($('pf-sms-text')&&$('pf-sms-text').value)||'');
    var n = text.length;
    var segs = n===0 ? 0 : (n<=160 ? 1 : Math.ceil(n/153));
    if ($('pf-sms-counter')) $('pf-sms-counter').textContent = n+' caractère'+(n>1?'s':'')+' · '+segs+' SMS';
  }
  async function loadDirectory() {
    var st = $('pf-sms-dir-status');
    var reloadBtn = $('pf-sms-dir-reload');
    if (st) st.textContent = 'Chargement des nouveaux numéros…';
    if (reloadBtn) { reloadBtn.disabled = true; reloadBtn.textContent = 'Actualisation…'; }
    var data = {};
    try {
      data = await postSms('sms_contacts_directory', {});
    } catch (_) {
      data = { success:false, message:'Erreur réseau.' };
    }
    var rows = [];
    if (Array.isArray(data)) rows = data;
    else if (Array.isArray(data.contacts)) rows = data.contacts;
    else if (Array.isArray(data.directory)) rows = data.directory;
    var uniq = {};
    rows.forEach(function(c){
      var tel = String(c.telephone||c.phone||c.tel||'').trim();
      var k = normTel(tel);
      if (!k) return;
      var next = {
        nom: String(c.nom||c.nom_complet||c.name||'').trim(),
        telephone: tel,
        dossier: String(c.dossier||c.code||'').trim(),
        source: String(c.source||'').trim()
      };
      if (!uniq[k]) { uniq[k] = next; return; }
      if (!uniq[k].nom && next.nom) uniq[k].nom = next.nom;
      if (!uniq[k].dossier && next.dossier) uniq[k].dossier = next.dossier;
      if (next.source && String(uniq[k].source||'').indexOf(next.source) < 0) {
        uniq[k].source = uniq[k].source ? uniq[k].source+' · '+next.source : next.source;
      }
    });
    directory = Object.keys(uniq).map(function(k){ return uniq[k]; });
    if (st) st.textContent = directory.length ? directory.length+' contact(s)' : ((data&&data.message)||'Annuaire vide.');
    paintDirectory();
    if (reloadBtn) { reloadBtn.disabled = false; reloadBtn.textContent = 'Actualiser'; }
  }
  async function searchNow() {
    var q = String(($('pf-sms-search')&&$('pf-sms-search').value)||'').trim();
    var box = $('pf-sms-suggest');
    if (!box) return;
    if (q.length < 2) { box.classList.remove('is-open'); box.innerHTML=''; return; }
    var data = await postSms('sms_dossier_search', { q: q });
    var hits = Array.isArray(data) ? data : (data.results || data.contacts || data.items || []);
    if (!hits.length) {
      box.innerHTML = '<button type="button"><strong>Aucun résultat</strong><span>'+esc(q)+'</span></button>';
      box.classList.add('is-open');
      return;
    }
    box.innerHTML = hits.map(function(h,i){
      return '<button type="button" data-i="'+i+'"><strong>'+esc(h.nom||h.nom_complet||h.dossier||h.code||'')+'</strong><span>'+esc((h.telephone||h.phone||'')+' '+(h.dossier||h.code||''))+'</span></button>';
    }).join('');
    box.classList.add('is-open');
    box.querySelectorAll('button[data-i]').forEach(function(btn){
      btn.addEventListener('click', function(){
        addRecipient(hits[parseInt(btn.getAttribute('data-i'),10)||0]);
        box.classList.remove('is-open');
        $('pf-sms-search').value = '';
      });
    });
  }
  async function loadBlocs() {
    var service = String(($('pf-sms-service')&&$('pf-sms-service').value)||'');
    var wrap = $('pf-sms-blocs');
    var st = $('pf-sms-bloc-status');
    wrap.innerHTML = '';
    if (!service) { if (st) st.textContent=''; return; }
    if (st) st.textContent = 'Chargement des blocs…';
    var data = await postSms('sms_bloc_preview', { service: service });
    var blocs = (data && data.blocs) || [];
    if (!blocs.length) {
      if (st) st.textContent = (data && data.message) || 'Aucun bloc.';
      return;
    }
    if (st) st.textContent = data.label || service;
    wrap.innerHTML = blocs.map(function(b){
      return '<button type="button" class="pf-sms-bloc" data-bloc="'+esc(b.id)+'">'+esc(b.label||b.id)+'<em>'+esc(String(b.count||0))+'</em></button>';
    }).join('');
    wrap.querySelectorAll('.pf-sms-bloc').forEach(function(btn){
      btn.addEventListener('click', async function(){
        wrap.querySelectorAll('.pf-sms-bloc').forEach(function(b){ b.classList.remove('is-on'); });
        btn.classList.add('is-on');
        if (st) st.textContent = 'Chargement des contacts…';
        var res = await postSms('sms_bloc_contacts', { service: service, bloc: btn.getAttribute('data-bloc')||'' });
        var list = (res && res.contacts) || [];
        var added = addMany(list);
        if (st) st.textContent = (res && res.message) || (added+' destinataire(s)');
      });
    });
  }
  async function fillServices() {
    var sel = $('pf-sms-service');
    if (!sel) return;
    var data = await postSms('sms_bloc_catalog', {});
    var services = (data && data.services) || [];
    if (!services.length) return;
    var current = sel.value;
    var html = '<option value="">Choisir un service</option>';
    services.forEach(function(s){
      var id = String(s.id||'');
      if (!id) return;
      html += '<option value="'+esc(id)+'">'+esc(s.label||id)+'</option>';
    });
    sel.innerHTML = html;
    if (current) sel.value = current;
  }
  var root = $('view-sms-infobip') || document;
  root.addEventListener('click', function(e){
    var btn = e.target.closest('button');
    if (!btn) return;
    if (btn.id === 'pf-sms-dir-select-all') {
      e.preventDefault();
      e.stopPropagation();
      selectAllDirectory();
    } else if (btn.id === 'pf-sms-clear-recipients') {
      e.preventDefault();
      e.stopPropagation();
      clearSelection();
    } else if (btn.id === 'pf-sms-dir-reload') {
      e.preventDefault();
      e.stopPropagation();
      loadDirectory();
    }
  });
  $('pf-sms-search').addEventListener('input', function(){
    clearTimeout(searchTimer);
    searchTimer = setTimeout(searchNow, 280);
  });
  $('pf-sms-service').addEventListener('change', loadBlocs);
  $('pf-sms-dir-filter').addEventListener('input', paintDirectory);
  $('pf-sms-manual-add').addEventListener('click', function(){
    addRecipient({ nom: $('pf-sms-manual-name').value, telephone: $('pf-sms-manual-tel').value });
    $('pf-sms-manual-name').value=''; $('pf-sms-manual-tel').value='';
  });
  $('pf-sms-text').addEventListener('input', updateCounter);
  function waitMs(ms){ return new Promise(function(ok){ setTimeout(ok, ms); }); }
  function sendWaitMs(n){
    n = Math.max(1, n|0);
    return Math.max(5000, Math.min(18000, 4200 + n * 80));
  }
  function showToast(ok, title, sub){
    var box = $('pf-sms-toast');
    var ic = box && box.querySelector('i');
    if (!box) return;
    box.hidden = false;
    box.className = 'pf-sms-toast is-on '+(ok?'ok':'err');
    if (ic) ic.className = ok ? 'fa-solid fa-circle-check' : 'fa-solid fa-circle-xmark';
    if ($('pf-sms-toast-title')) $('pf-sms-toast-title').textContent = title;
    if ($('pf-sms-toast-sub')) $('pf-sms-toast-sub').textContent = sub || '';
  }
  function setSending(on, n){
    var overlay = $('pf-sms-send-overlay');
    var btn = $('pf-sms-send');
    var sub = $('pf-sms-loader-sub');
    if (overlay) {
      overlay.hidden = !on;
      overlay.classList.toggle('is-on', !!on);
    }
    if (btn) {
      btn.disabled = !!on;
      btn.classList.toggle('is-busy', !!on);
      btn.setAttribute('aria-busy', on ? 'true' : 'false');
    }
    if (sub && on) {
      var wait = sendWaitMs(n);
      sub.textContent = n>1
        ? ('Envoi vers '+n+' destinataires · environ '+Math.round(wait/1000)+' s')
        : 'Envoi du SMS · environ 5 s';
    }
  }
  $('pf-sms-send').addEventListener('click', async function(){
    var st = $('pf-sms-status');
    var text = String(($('pf-sms-text')&&$('pf-sms-text').value)||'').trim();
    if (st) { st.hidden = true; st.textContent = ''; }
    var toast = $('pf-sms-toast');
    if (toast) { toast.hidden = true; toast.classList.remove('is-on','ok','err'); }
    if (!recipients.length) { showToast(false, 'Aucun destinataire', 'Ajoutez au moins un numéro avant d’envoyer.'); return; }
    if (!text) { showToast(false, 'Message vide', 'Saisissez le texte du SMS.'); return; }
    var n = recipients.length;
    var tos = recipients.map(function(r){ return r.telephone; });
    setSending(true, n);
    var res = { success:false, message:'Envoi impossible.' };
    try {
      var pack = await Promise.all([
        postSms('infobip_send_sms', { to: JSON.stringify(tos), text: text }),
        waitMs(sendWaitMs(n))
      ]);
      res = pack[0] || res;
    } catch (_) {
      res = { success:false, message:'Erreur réseau.' };
    }
    setSending(false, n);
    if (res && res.success) {
      var sent = parseInt(res.sent, 10);
      if (!(sent > 0)) sent = n;
      showToast(true, 'Message envoyé avec succès', sent>1 ? (sent+' SMS ont bien été envoyés.') : 'Votre SMS a bien été envoyé.');
    } else {
      showToast(false, 'Envoi impossible', (res && res.message) || 'Réessayez dans un instant.');
    }
  });
  document.addEventListener('click', function(e){
    if (!e.target.closest('#pf-sms-search-wrap') && !e.target.closest('#pf-sms-suggest')) {
      var s = $('pf-sms-suggest'); if (s) s.classList.remove('is-open');
    }
  });
  fillServices();
  loadDirectory();
  paintRecipients();
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
