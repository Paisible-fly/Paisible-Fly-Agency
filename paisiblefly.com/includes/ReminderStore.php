<?php
/**
 * Stockage des candidatures — séquence 5 courriels bourse uniquement.
 * (Ancien système J+3 / J+7 SUPPRIMÉ)
 */

if (is_file(__DIR__ . '/PfBourseMails.php')) {
    require_once __DIR__ . '/PfBourseMails.php';
}

function rappelsDir($generatedDir)
{
    $dir = rtrim($generatedDir, '/\\') . '/rappels';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/**
 * Alias : tout enregistrement passe par la séquence bourse.
 */
function registerCandidatureForReminders($generatedDir, array $data, $dossierNumber)
{
    return registerCandidatureForBourseSequence($generatedDir, $data, $dossierNumber);
}

/**
 * Enregistre une candidature pour la séquence 5 mails bourse.
 */
function registerCandidatureForBourseSequence($generatedDir, array $data, $dossierNumber)
{
    $dir = rappelsDir($generatedDir);
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber));
    if ($safe === '') {
        return false;
    }

    $path = $dir . '/' . $safe . '.json';
    $now = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));

    $record = [];
    if (is_file($path)) {
        $existing = json_decode((string) file_get_contents($path), true);
        if (is_array($existing)) {
            $record = $existing;
        }
    }

    $record['dossier_number']   = $safe;
    $record['nom_complet']      = (string) ($data['nom_complet'] ?? ($record['nom_complet'] ?? ''));
    $record['email']            = strtolower(trim((string) ($data['email'] ?? ($record['email'] ?? ''))));
    $record['telephone']        = (string) ($data['telephone'] ?? ($record['telephone'] ?? ''));
    $record['programme']        = (string) ($data['programme'] ?? ($record['programme'] ?? ''));
    $record['filiere']          = (string) ($data['filiere'] ?? ($record['filiere'] ?? ''));
    $record['pourcentage']      = (int) preg_replace('/\D/', '', (string) ($data['pourcentage'] ?? ($record['pourcentage'] ?? '0')));
    $record['date_soumission']  = $record['date_soumission'] ?? $now->format('d / m / Y');
    $record['heure_soumission'] = $record['heure_soumission'] ?? $now->format('H : i');
    if (empty($record['submitted_at'])) {
        $record['submitted_at'] = !empty($data['submitted_at'])
            ? (string) $data['submitted_at']
            : $now->format('c');
    }

    for ($i = 1; $i <= 5; $i++) {
        if (!array_key_exists('rappel_' . $i . '_sent', $record)) {
            $record['rappel_' . $i . '_sent'] = false;
        }
        if (!array_key_exists('rappel_' . $i . '_at', $record)) {
            $record['rappel_' . $i . '_at'] = null;
        }
    }

    // Mail résumé agence « Nouveau dépôt » — automatisation (seul mail agence de la séquence)
    if (!array_key_exists('agency_summary_sent', $record)) {
        $record['agency_summary_sent'] = false;
    }
    if (!array_key_exists('agency_summary_at', $record)) {
        $record['agency_summary_at'] = null;
    }
    if (empty($record['agency_summary_due_at']) && empty($record['agency_summary_sent'])) {
        $due = clone $now;
        $due->modify('+10 seconds');
        $record['agency_summary_due_at'] = $due->format('c');
    }

    $record['sequence_bourse'] = true;
    unset($record['rappel_j3_sent'], $record['rappel_j7_sent'], $record['rappel_j3_at'], $record['rappel_j7_at']);

    $wasNew = !is_file($path);
    $ok = (bool) file_put_contents(
        $path,
        json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
    if ($ok && $wasNew) {
        $submittedTs = strtotime((string) ($record['submitted_at'] ?? '')) ?: 0;
        $fresh = $submittedTs > 0 && (time() - $submittedTs) < 600;
        if ($fresh) {
            try {
                if (!class_exists('PfKeynaAutomation', false)
                    && is_file(__DIR__ . '/PfKeynaAutomation.php')) {
                    require_once __DIR__ . '/PfKeynaAutomation.php';
                }
                if (class_exists('PfKeynaAutomation', false)) {
                    PfKeynaAutomation::onFormSubmitted('bourse', [
                        'telephone' => (string) ($record['telephone'] ?? ''),
                        'email' => (string) ($record['email'] ?? ''),
                        'nom' => (string) ($record['nom_complet'] ?? ''),
                        'code' => $safe,
                    ]);
                }
            } catch (Throwable $e) {
                /* WhatsApp optionnel */
            }
        }
    }
    return $ok;
}

/**
 * Force l'entrée d'un dossier dans TOUTES les files cron mails :
 * - generated/rappels/B-XXX-XXX.json  (séquence 5 Postulez)
 * - generated/meta_B-XXX-XXX.json     (mails verification-etudiant / chrono — chrono démarre à la 1re connexion)
 *
 * @return array{rappels:bool,meta:bool,meta_action:string}
 */
function enrollDossierForMailCrons($generatedDir, array $data, $dossierNumber)
{
    $out = ['rappels' => false, 'meta' => false, 'meta_action' => 'none'];
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber));
    if ($safe === '' || !preg_match('/^B-\d{3}-\d{3}$/', $safe)) {
        return $out;
    }

    $out['rappels'] = (bool) registerCandidatureForBourseSequence($generatedDir, $data, $safe);

    $gen = rtrim(str_replace('\\', '/', (string) $generatedDir), '/');
    if (!is_dir($gen)) {
        @mkdir($gen, 0755, true);
    }
    $metaPath = $gen . '/meta_' . $safe . '.json';
    $email = strtolower(trim((string) ($data['email'] ?? '')));

    $existing = [];
    if (is_file($metaPath)) {
        $decoded = json_decode((string) file_get_contents($metaPath), true);
        if (is_array($decoded)) {
            $existing = $decoded;
        }
    }

    // Ne jamais écraser un suivi chrono / login déjà démarré
    $mails = (isset($existing['mails']) && is_array($existing['mails'])) ? $existing['mails'] : [];
    $hasChrono = !empty($mails['chrono_started_at']) || !empty($mails['first_login_at']);

    $meta = $existing;
    $meta['dossier_number'] = $safe;
    if (!empty($data['nom_complet'])) {
        $meta['nom_complet'] = (string) $data['nom_complet'];
    }
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $meta['email'] = $email;
    }
    if (!empty($data['telephone'])) {
        $meta['telephone'] = (string) $data['telephone'];
    }
    if (!empty($data['programme'])) {
        $meta['programme'] = (string) $data['programme'];
    }
    if (!empty($data['filiere'])) {
        $meta['filiere'] = (string) $data['filiere'];
    }
    if (isset($data['pourcentage'])) {
        $meta['pourcentage'] = (int) preg_replace('/\D/', '', (string) $data['pourcentage']);
    }
    if (empty($meta['submitted_at']) && !empty($data['submitted_at'])) {
        $meta['submitted_at'] = (string) $data['submitted_at'];
    }
    if (!isset($meta['mails']) || !is_array($meta['mails'])) {
        $meta['mails'] = [];
    }
    if (!$hasChrono) {
        $meta['enrolled_cron_at'] = $meta['enrolled_cron_at'] ?? date('c');
        $meta['source'] = $meta['source'] ?? 'enroll-submit';
    }
    $meta['updated_at'] = date('c');

    $out['meta'] = (bool) @file_put_contents(
        $metaPath,
        json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
    $out['meta_action'] = $existing === [] ? 'created' : ($hasChrono ? 'kept_chrono' : 'updated');

    return $out;
}

/**
 * Crée les meta_B manquants depuis rappels/ (sans démarrer le chrono).
 *
 * @return array{added:int,updated:int,skipped:int,total:int,details:string[]}
 */
function syncMetaFromRappels($generatedDir)
{
    $report = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'total' => 0, 'details' => []];
    $gen = rtrim(str_replace('\\', '/', (string) $generatedDir), '/');
    $rappels = $gen . '/rappels';
    if (!is_dir($rappels)) {
        return $report;
    }

    foreach (glob($rappels . '/B-*.json') ?: [] as $file) {
        $row = json_decode((string) file_get_contents($file), true);
        if (!is_array($row) || empty($row['dossier_number']) || empty($row['email'])) {
            $report['skipped']++;
            continue;
        }
        $report['total']++;
        $before = is_file($gen . '/meta_' . strtoupper($row['dossier_number']) . '.json');
        $enroll = enrollDossierForMailCrons($generatedDir, $row, $row['dossier_number']);
        if (!$enroll['meta']) {
            $report['skipped']++;
            $report['details'][] = 'ECHEC meta ' . $row['dossier_number'];
            continue;
        }
        if (!$before && $enroll['meta_action'] === 'created') {
            $report['added']++;
            $report['details'][] = 'META+ ' . $row['dossier_number'];
        } elseif ($enroll['meta_action'] === 'updated') {
            $report['updated']++;
        } else {
            $report['skipped']++;
        }
    }

    return $report;
}

/**
 * @return array<int, array>
 */
/**
 * @return array<string,true>
 */
/**
 * @return array<string,true>
 */
function pfDeletedDossierSet($forceReload = false)
{
    if (!$forceReload && array_key_exists('pf_deleted_dossier_set', $GLOBALS) && is_array($GLOBALS['pf_deleted_dossier_set'])) {
        return $GLOBALS['pf_deleted_dossier_set'];
    }
    $set = [];
    $lib = __DIR__ . '/PfAccountDelete.php';
    if (is_file($lib)) {
        require_once $lib;
        if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'deletedSet')) {
            /* Utiliser le même cfg/chemin generated que le hub admin si dispo */
            $cfg = (isset($GLOBALS['pf_hub_cfg']) && is_array($GLOBALS['pf_hub_cfg']))
                ? $GLOBALS['pf_hub_cfg']
                : null;
            $set = PfAccountDelete::deletedSet($cfg);
        }
    }
    $GLOBALS['pf_deleted_dossier_set'] = $set;
    return $set;
}

/** Invalide le cache des radiés (après une suppression admin). */
function pfClearDeletedDossierCache()
{
    $GLOBALS['pf_deleted_dossier_set'] = null;
}

function pfIsDossierDeleted($dossier)
{
    $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $dossier));
    if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
        return false;
    }
    $set = pfDeletedDossierSet();
    return !empty($set[$dossier]);
}

function loadCandidaturesForReminders($generatedDir)
{
    $dir = rappelsDir($generatedDir);
    $files = glob($dir . '/B-*.json') ?: [];
    $list = [];
    foreach ($files as $file) {
        $raw = @file_get_contents($file);
        if ($raw === false) {
            continue;
        }
        $row = json_decode($raw, true);
        if (!is_array($row) || empty($row['email']) || empty($row['dossier_number'])) {
            continue;
        }
        $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $row['dossier_number']));
        /* Dossier radié : effacer le fichier rappel et ne jamais le lister / cron */
        if (pfIsDossierDeleted($dossier)) {
            @unlink($file);
            continue;
        }
        $row['_file'] = $file;
        $list[] = $row;
    }
    return $list;
}

function updateCandidatureReminder(array $record)
{
    if (empty($record['_file']) || !is_file($record['_file'])) {
        return false;
    }
    $file = $record['_file'];
    unset($record['_file']);
    return (bool) file_put_contents(
        $file,
        json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
}

/**
 * Marque le mail résumé agence comme envoyé (infos@).
 */
function markAgencySummarySent($generatedDir, $dossierNumber, $sentAt = null)
{
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber));
    if ($safe === '') {
        return false;
    }
    $path = rappelsDir($generatedDir) . '/' . $safe . '.json';
    if (!is_file($path)) {
        return false;
    }
    $row = json_decode((string) file_get_contents($path), true);
    if (!is_array($row)) {
        return false;
    }
    $row['agency_summary_sent'] = true;
    $row['agency_summary_at'] = $sentAt ?: (new DateTime('now', new DateTimeZone('Africa/Kinshasa')))->format('c');
    return (bool) file_put_contents(
        $path,
        json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
}

/**
 * Importe dans rappels/ les candidatures depuis les archives
 * (donnees_candidat.json) et generated/meta_B-*.json
 * (corrige les dossiers soumis sans enregistrement sequence).
 *
 * @return array
 */
function syncRappelsFromArchives($rootDir, $generatedDir)
{
    $report = [
        'added' => 0,
        'updated' => 0,
        'skipped' => 0,
        'total_archives' => 0,
        'details' => [],
    ];

    $candidates = []; // dossier => data

    // 1) Archives candidatures/
    if (function_exists('candidaturesArchiveDir') || is_file(__DIR__ . '/CandidatureArchive.php')) {
        if (!function_exists('candidaturesArchiveDir')) {
            require_once __DIR__ . '/CandidatureArchive.php';
        }
        $base = candidaturesArchiveDir($rootDir);
        if ($base && is_dir($base)) {
            foreach (@scandir($base) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || !is_dir($base . DIRECTORY_SEPARATOR . $entry)) {
                    continue;
                }
                /* Archives radiées : ne jamais réinjecter dans rappels/ */
                if (function_exists('isDeletedArchiveEntry') && isDeletedArchiveEntry($entry)) {
                    continue;
                }
                if (strncmp((string) $entry, '_DELETED_', 9) === 0) {
                    continue;
                }
                $jsonPath = $base . DIRECTORY_SEPARATOR . $entry . DIRECTORY_SEPARATOR . 'donnees_candidat.json';
                if (!is_file($jsonPath)) {
                    continue;
                }
                $raw = json_decode((string) file_get_contents($jsonPath), true);
                if (!is_array($raw)) {
                    continue;
                }
                $metaArr = (isset($raw['_meta']) && is_array($raw['_meta'])) ? $raw['_meta'] : [];
                $dossierRaw = (string) ($raw['N° Dossier'] ?? ($metaArr['dossier'] ?? ($raw['dossier_number'] ?? '')));
                $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', $dossierRaw));
                if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
                    if (preg_match('/_(B-\d{3}-\d{3})$/i', $entry, $m)) {
                        $dossier = strtoupper($m[1]);
                    } else {
                        continue;
                    }
                }
                if (pfIsDossierDeleted($dossier)) {
                    continue;
                }
                $email = strtolower(trim((string) ($raw['E-Mail'] ?? ($raw['email'] ?? ''))));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $submitted = (string) ($metaArr['submitted_at'] ?? '');
                if ($submitted === '' && !empty($metaArr['date_soumission'])) {
                    try {
                        $d = (string) $metaArr['date_soumission'];
                        $h = (string) ($metaArr['heure_soumission'] ?? '00:00:00');
                        if (substr_count($h, ':') === 1) {
                            $h .= ':00';
                        }
                        $dt = DateTime::createFromFormat('d/m/Y H:i:s', $d . ' ' . $h, new DateTimeZone('Africa/Kinshasa'));
                        if ($dt instanceof DateTime) {
                            $submitted = $dt->format('c');
                        }
                    } catch (Throwable $e) {
                        // ignore
                    }
                }
                $candidates[$dossier] = [
                    'nom_complet' => (string) ($raw['Nom Complet'] ?? ''),
                    'email' => $email,
                    'telephone' => (string) ($raw['Téléphone'] ?? ''),
                    'programme' => (string) ($raw['Programme'] ?? ''),
                    'filiere' => (string) ($raw['Filière'] ?? ''),
                    'pourcentage' => (string) ($raw['Pourcentage (%)'] ?? '0'),
                    'submitted_at' => $submitted,
                    'source' => 'archive',
                ];
            }
        }
    }

    // 2) meta_B-*.json (profil)
    $gen = rtrim(str_replace('\\', '/', $generatedDir), '/');
    foreach (glob($gen . '/meta_B-*.json') ?: [] as $metaFile) {
        $meta = json_decode((string) file_get_contents($metaFile), true);
        if (!is_array($meta)) {
            continue;
        }
        $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) ($meta['dossier_number'] ?? '')));
        if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
            continue;
        }
        if (pfIsDossierDeleted($dossier)) {
            @unlink($metaFile);
            continue;
        }
        $email = strtolower(trim((string) ($meta['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        // Ne pas écraser une archive plus complète, sauf si absente
        if (isset($candidates[$dossier])) {
            continue;
        }
        $candidates[$dossier] = [
            'nom_complet' => (string) ($meta['nom_complet'] ?? ''),
            'email' => $email,
            'telephone' => (string) ($meta['telephone'] ?? ''),
            'programme' => (string) ($meta['programme'] ?? ''),
            'filiere' => (string) ($meta['filiere'] ?? ''),
            'pourcentage' => (string) ($meta['pourcentage'] ?? '0'),
            'submitted_at' => (string) ($meta['submitted_at'] ?? ''),
            'source' => 'meta',
        ];
    }

    $report['total_archives'] = count($candidates);
    $rappels = rappelsDir($generatedDir);

    foreach ($candidates as $dossier => $data) {
        if (pfIsDossierDeleted($dossier)) {
            $pathDel = $rappels . '/' . $dossier . '.json';
            if (is_file($pathDel)) {
                @unlink($pathDel);
            }
            $report['skipped']++;
            continue;
        }
        $path = $rappels . '/' . $dossier . '.json';
        $exists = is_file($path);

        if ($exists) {
            $existing = json_decode((string) file_get_contents($path), true);
            if (is_array($existing) && !empty($existing['sequence_bourse']) && !empty($existing['email'])) {
                $report['skipped']++;
                continue;
            }
        }

        // Préserver submitted_at réel si connu
        $payload = $data;
        if (!empty($data['submitted_at'])) {
            // registerCandidatureForBourseSequence ne force submitted_at que s'il est absent
            // → on crée/complète puis on force submitted_at
        }

        $ok = registerCandidatureForBourseSequence($generatedDir, $payload, $dossier);
        if (!$ok) {
            $report['skipped']++;
            $report['details'][] = "ECHEC $dossier";
            continue;
        }

        // Forcer submitted_at d'origine (sinon la séquence repart de "maintenant")
        // Sync archive = pas de mail « Nouveau dépôt » agence
        if (is_file($path)) {
            $row = json_decode((string) file_get_contents($path), true);
            if (is_array($row)) {
                if (!empty($data['submitted_at'])) {
                    $row['submitted_at'] = $data['submitted_at'];
                }
                $row['sequence_bourse'] = true;
                $row['agency_summary_sent'] = true;
                $row['agency_summary_due_at'] = null;
                @file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
            }
        }

        if ($exists) {
            $report['updated']++;
            $report['details'][] = "MAJ $dossier ({$data['source']})";
        } else {
            $report['added']++;
            $report['details'][] = "AJOUT $dossier ({$data['email']}, {$data['source']})";
        }
    }

    return $report;
}

function bourseReminderOffsets()
{
    if (class_exists('PfBourseMails', false)) {
        return PfBourseMails::SEQUENCE_OFFSETS;
    }
    return [
        1 => 17280,
        2 => 51840,
        3 => 103680,
        4 => 172800,
        5 => 259200,
    ];
}

function bourseReminderGaps()
{
    if (class_exists('PfBourseMails', false)) {
        return PfBourseMails::SEQUENCE_GAPS;
    }
    return [
        1 => 17280,
        2 => 34560,
        3 => 51840,
        4 => 69120,
        5 => 86400,
    ];
}

/**
 * Prochain numéro de rappel (1..5), ou 0.
 */
function nextReminderStep(array $row, DateTime $now)
{
    $gaps = bourseReminderGaps();

    for ($step = 1; $step <= 5; $step++) {
        $sentKey = 'rappel_' . $step . '_sent';
        if (!empty($row[$sentKey])) {
            continue;
        }

        if ($step === 1) {
            $baseRaw = (string) ($row['submitted_at'] ?? '');
        } else {
            $prevAt = $row['rappel_' . ($step - 1) . '_at'] ?? null;
            if (empty($prevAt)) {
                return 0;
            }
            $baseRaw = (string) $prevAt;
        }

        try {
            $base = new DateTime($baseRaw);
        } catch (Exception $e) {
            return 0;
        }
        $base->setTimezone($now->getTimezone());
        if ($base > $now) {
            return 0;
        }

        $gap = $gaps[$step] ?? null;
        if ($gap === null) {
            return 0;
        }
        $dueTs = $base->getTimestamp() + (int) $gap;
        if ($now->getTimestamp() >= $dueTs) {
            return $step;
        }
        return 0;
    }
    return 0;
}

/**
 * Indique si la séquence 5 rappels est terminée.
 */
function isReminderSequenceComplete(array $row)
{
    for ($i = 1; $i <= 5; $i++) {
        if (empty($row['rappel_' . $i . '_sent'])) {
            return false;
        }
    }
    return true;
}

/**
 * Timestamp dû du prochain rappel non envoyé, ou null.
 */
function reminderNextDueTimestamp(array $row, DateTimeZone $tz = null)
{
    $gaps = bourseReminderGaps();
    $tz = $tz ?: new DateTimeZone('Africa/Kinshasa');

    for ($step = 1; $step <= 5; $step++) {
        if (!empty($row['rappel_' . $step . '_sent'])) {
            continue;
        }
        if ($step === 1) {
            $baseRaw = (string) ($row['submitted_at'] ?? '');
        } else {
            $prevAt = $row['rappel_' . ($step - 1) . '_at'] ?? null;
            if (empty($prevAt)) {
                return null;
            }
            $baseRaw = (string) $prevAt;
        }
        try {
            $base = new DateTime($baseRaw);
            $base->setTimezone($tz);
        } catch (Exception $e) {
            return null;
        }
        $gap = (int) ($gaps[$step] ?? 0);
        return $base->getTimestamp() + $gap;
    }
    return null;
}

/**
 * Stats hub Étudiants — file cron rappels + retards (mails non envoyés).
 *
 * @return array{
 *   rappels:int,
 *   refuses:int,
 *   rappels_list:array,
 *   refuses_list:array
 * }
 */
/**
 * E-mail candidat « mal écrit » (rappels impossibles).
 * @return string raison lisible, ou '' si OK
 */
function pfEmailMalformedReason($email)
{
    $email = strtolower(trim((string) $email));
    if ($email === '') {
        return 'Adresse e-mail manquante';
    }
    if (preg_match('/\s/', $email)) {
        return 'E-mail contient des espaces';
    }
    if (substr_count($email, '@') !== 1) {
        return 'E-mail sans @ valide';
    }
    if (strpos($email, '..') !== false) {
        return 'E-mail avec points consécutifs';
    }
    $parts = explode('@', $email, 2);
    $local = (string) ($parts[0] ?? '');
    $domain = (string) ($parts[1] ?? '');
    if ($local === '' || $domain === '') {
        return 'E-mail incomplet';
    }
    if (strpos($domain, '.') === false) {
        return 'Domaine incomplet (ex. gmail.com)';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Format e-mail invalide';
    }
    /* Fautes fréquentes qui passent parfois le filtre basique */
    $badDomains = [
        'gmial.com', 'gamil.com', 'gmai.com', 'gmail.con', 'gmail.co', 'gmail.cm',
        'hotmial.com', 'hotmal.com', 'yahooo.com', 'yaho.com', 'outlok.com',
        'icloud.con', 'icoud.com',
    ];
    if (in_array($domain, $badDomains, true)) {
        return 'Domaine probablement mal orthographié (' . $domain . ')';
    }
    return '';
}

function pfEmailIsMalformed($email): bool
{
    return pfEmailMalformedReason($email) !== '';
}

/**
 * Erreur SMTP = destinataire injoignable (pas un souci d’auth serveur).
 * @return string raison lisible, ou ''
 */
function pfEmailDestinationRejectedReason($error)
{
    $raw = trim((string) $error);
    if ($raw === '') {
        return '';
    }
    $low = strtolower($raw);
    $needles = [
        'user unknown', 'unknown user', 'no such user', 'user not found',
        'mailbox full', 'mailbox unavailable', 'mailbox not found',
        'does not exist', 'address rejected', 'recipient rejected',
        'invalid recipient', 'undeliverable', 'delivery failed',
        '550 5.1.1', '550-5.1.1', '550 5.1.10', '551 5.1.1',
        '553 5.1.2', '552 5.2.2', 'rcptexists', 'no mailbox',
        'recipient address rejected', 'domain not found', 'host not found',
        'dns', 'relay access denied',
    ];
    foreach ($needles as $n) {
        if (strpos($low, $n) !== false) {
            if (strpos($low, 'authenticat') !== false && strpos($low, 'recipient') === false) {
                return '';
            }
            return 'E-mail injoignable / refusé à la destination';
        }
    }
    /* Échecs répétés clairement côté boîte (pas auth Hostinger) */
    if ((strpos($low, '550') !== false || strpos($low, '551') !== false || strpos($low, '552') !== false || strpos($low, '553') !== false)
        && strpos($low, 'authenticat') === false) {
        return 'Serveur distant a refusé la livraison';
    }
    return '';
}

/**
 * Message hub après envoi forcé (partiel / total / échec).
 */
function pfHubForceSendMessage($attempted, $sent, $errors, $stillLeft, $label = 'mail')
{
    $attempted = max(0, (int) $attempted);
    $sent = max(0, (int) $sent);
    $errors = max(0, (int) $errors);
    $stillLeft = max(0, (int) $stillLeft);
    $label = trim((string) $label) !== '' ? trim((string) $label) : 'mail';

    if ($sent > 0 && $errors === 0 && $stillLeft === 0) {
        return 'Tout est envoyé : ' . $sent . ' ' . $label . '(s) parti(s) avec succès.';
    }
    if ($sent > 0) {
        $msg = 'Sur ' . $attempted . ' ' . $label . '(s) forcé(s), ' . $sent . ' sont partis';
        if ($errors > 0) {
            $msg .= ' et ' . $errors . ' ont échoué';
        }
        $msg .= '.';
        if ($stillLeft > 0 || $errors > 0) {
            $msg .= ' Veuillez forcer à nouveau pour renvoyer les autres ('
                . max($stillLeft, $errors) . ' restant(s)).';
        }
        return $msg;
    }
    if ($errors > 0) {
        return 'Aucun mail envoyé (' . $errors . ' échec(s) sur ' . $attempted
            . '). Vérifiez SMTP puis forcez à nouveau.';
    }
    return 'Aucun envoi effectué.';
}

function computeHubReminderStats($generatedDir, DateTime $now = null)
{
    $tz = new DateTimeZone('Africa/Kinshasa');
    $now = $now ?: new DateTime('now', $tz);
    $list = loadCandidaturesForReminders($generatedDir);

    $rappelsList = [];
    $refusesList = [];
    $mailsInvalides = [];

    foreach ($list as $row) {
        $dossier = strtoupper((string) ($row['dossier_number'] ?? ''));
        if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
            continue;
        }
        if (pfIsDossierDeleted($dossier)) {
            continue;
        }

        $email = strtolower(trim((string) ($row['email'] ?? '')));
        $malReason = pfEmailMalformedReason($email);
        if ($malReason !== '') {
            $mailsInvalides[] = [
                'dossier' => $dossier,
                'nom_complet' => (string) ($row['nom_complet'] ?? ''),
                'email' => $email !== '' ? $email : '(vide)',
                'email_reason' => $malReason,
                'submitted_at' => (string) ($row['submitted_at'] ?? ''),
                'source' => 'rappels',
                'kind' => 'malformed',
            ];
            /* Exclus des blocs Rappels / Rappel Refusé — les mails ne peuvent pas partir */
            continue;
        }

        $complete = isReminderSequenceComplete($row);
        $sentCount = 0;
        for ($i = 1; $i <= 5; $i++) {
            if (!empty($row['rappel_' . $i . '_sent'])) {
                $sentCount++;
            }
        }
        $dueStep = nextReminderStep($row, $now);
        $dueTs = reminderNextDueTimestamp($row, $tz);
        $failCount = (int) ($row['rappel_fail_count'] ?? 0);
        $lastError = (string) ($row['rappel_last_error'] ?? '');
        $destReject = pfEmailDestinationRejectedReason($lastError);
        if ($destReject !== '' && $failCount > 0) {
            $mailsInvalides[] = [
                'dossier' => $dossier,
                'nom_complet' => (string) ($row['nom_complet'] ?? ''),
                'email' => $email,
                'email_reason' => $destReject . ($lastError !== '' ? ' — ' . pfHumanizeSmtpError($lastError) : ''),
                'submitted_at' => (string) ($row['submitted_at'] ?? ''),
                'source' => 'rappels',
                'kind' => 'undeliverable',
                'fail_count' => $failCount,
                'last_error' => $lastError,
            ];
            /* Envoi refusé : exclus des rappels / retard SMTP générique */
            continue;
        }

        $overdueSec = ($dueStep > 0 && $dueTs !== null) ? max(0, $now->getTimestamp() - (int) $dueTs) : 0;

        $item = [
            'dossier' => $dossier,
            'nom_complet' => (string) ($row['nom_complet'] ?? ''),
            'email' => $email,
            'sent_count' => $sentCount,
            'next_step' => $complete ? 5 : ($dueStep > 0 ? $dueStep : min(5, $sentCount + 1)),
            'due_at' => $dueTs !== null ? date('c', $dueTs) : null,
            'overdue_seconds' => $overdueSec,
            'fail_count' => $failCount,
            'last_error' => $lastError,
            'last_error_label' => pfHumanizeSmtpError($lastError),
            'last_fail_at' => (string) ($row['rappel_last_fail_at'] ?? ''),
            'submitted_at' => (string) ($row['submitted_at'] ?? ''),
            'sequence_complete' => $complete,
            'status' => $complete ? 'termine' : ($dueStep > 0 || $failCount > 0 ? 'retard' : 'en_file'),
        ];

        $rappelsList[] = $item;

        if (!$complete) {
            $isLate = $dueStep > 0;
            $hasMailboxFail = $failCount > 0 || $lastError !== '';
            if ($isLate || $hasMailboxFail) {
                if (!$isLate && $hasMailboxFail) {
                    $item['next_step'] = max(1, (int) ($row['rappel_pending_step'] ?? ($sentCount + 1)));
                }
                $refusesList[] = $item;
            }
        }
    }

    usort($rappelsList, function ($a, $b) {
        return strcmp((string) $a['dossier'], (string) $b['dossier']);
    });
    usort($refusesList, function ($a, $b) {
        return ((int) $b['overdue_seconds']) - ((int) $a['overdue_seconds']);
    });
    usort($mailsInvalides, function ($a, $b) {
        return strcmp((string) $a['dossier'], (string) $b['dossier']);
    });

    return [
        'rappels' => count($rappelsList),
        'refuses' => count($refusesList),
        'mails_invalides' => count($mailsInvalides),
        'rappels_list' => $rappelsList,
        'refuses_list' => $refusesList,
        'mails_invalides_list' => $mailsInvalides,
    ];
}

/**
 * Message d’erreur SMTP lisible (admin) — évite le jargon PHPMailer brut.
 */
function pfHumanizeSmtpError($raw)
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    $low = strtolower($raw);
    if (strpos($low, 'could not authenticate') !== false
        || strpos($low, 'authentication failed') !== false
        || strpos($low, '535') !== false
        || (strpos($low, 'auth') !== false && strpos($low, 'fail') !== false)) {
        return 'Échec d’authentification SMTP (boîte infos@paisiblefly.com). '
            . 'Vérifiez le mot de passe e-mail Hostinger, puis recliquez « Forcer l’envoi ».';
    }
    if (strpos($low, 'could not connect') !== false
        || strpos($low, 'connection refused') !== false
        || strpos($low, 'timed out') !== false) {
        return 'Impossible de joindre le serveur SMTP Hostinger. Réessayez dans quelques minutes.';
    }
    if (strpos($low, 'smtp error') === 0 || strpos($low, 'smtp error:') !== false) {
        $clean = preg_replace('/^SMTP Error:\s*/i', '', $raw);
        return 'Erreur d’envoi e-mail : ' . trim((string) $clean);
    }
    return $raw;
}

/**
 * Durée lisible en français (ex. "2 jours 5 heures").
 */
function formatDurationFr($seconds)
{
    $seconds = max(0, (int) $seconds);
    if ($seconds < 60) {
        return 'moins d\'une minute';
    }
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $mins = intdiv($seconds % 3600, 60);
    $parts = [];
    if ($days > 0) {
        $parts[] = $days . ' jour' . ($days > 1 ? 's' : '');
    }
    if ($hours > 0) {
        $parts[] = $hours . ' heure' . ($hours > 1 ? 's' : '');
    }
    if ($days === 0 && ($mins > 0 || $hours === 0)) {
        $parts[] = max(1, $mins) . ' minute' . (max(1, $mins) > 1 ? 's' : '');
    }
    return $parts ? implode(' ', $parts) : 'quelques instants';
}

/**
 * Résout tous les dossiers generated/ possibles (Hostinger / sous-dossiers).
 *
 * @return string[]
 */
function resolveGeneratedDirs($primaryDir, $rootDir = null)
{
    $dirs = [];
    $candidates = [
        $primaryDir,
        $rootDir ? rtrim($rootDir, '/\\') . '/generated' : null,
        dirname(__DIR__) . '/generated',
        dirname(__DIR__) . '/formulaire-bourse/generated',
    ];
    foreach ($candidates as $d) {
        if (!$d) {
            continue;
        }
        $norm = rtrim(str_replace('\\', '/', (string) $d), '/');
        if ($norm !== '' && is_dir($norm)) {
            $dirs[$norm] = $norm;
        }
    }
    return array_values($dirs);
}

/**
 * Charge tous les dossiers connus (meta + rappels + connexion + archives).
 *
 * @return array<string,array>
 */
function loadHubDossierIndex($generatedDir, $connexionDir = null, $rootDir = null)
{
    $index = [];
    $gens = resolveGeneratedDirs($generatedDir, $rootDir);
    if (!$gens && $generatedDir) {
        $gens = [rtrim(str_replace('\\', '/', (string) $generatedDir), '/')];
    }

    $ensure = static function ($dossier) use (&$index) {
        if (!isset($index[$dossier])) {
            $index[$dossier] = [
                'dossier' => $dossier,
                'nom_complet' => '',
                'email' => '',
                'telephone' => '',
                'programme' => '',
                'filiere' => '',
                'pourcentage' => 0,
                'approuve_flag' => false,
                'approuve_at' => '',
                'submitted_at' => '',
                'date_soumission' => '',
                'heure_soumission' => '',
                'first_login_at' => '',
                'first_login_sent' => false,
                'last_daily_login_at' => '',
                'chrono_started_at' => '',
                'chrono_ends_at' => '',
                'account_locked' => false,
                'account_locked_at' => '',
                'frais_dossier_paye' => false,
                'paiement_status' => '',
                'paiement_at' => '',
                'paiement_method' => '',
                'has_message' => false,
                'message_preview' => '',
                'source' => '',
                '_meta' => null,
                '_meta_path' => null,
            ];
        }
        return $dossier;
    };

    foreach ($gens as $gen) {
        $metaFiles = array_merge(
            glob($gen . '/meta_B-*.json') ?: [],
            glob($gen . '/meta_b-*.json') ?: []
        );
        $metaFiles = array_unique($metaFiles);
        foreach ($metaFiles as $file) {
            $meta = json_decode((string) @file_get_contents($file), true);
            if (!is_array($meta)) {
                continue;
            }
            $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) ($meta['dossier_number'] ?? '')));
            if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
                if (preg_match('/meta_(B-\d{3}-\d{3})\.json$/i', basename($file), $m)) {
                    $dossier = strtoupper($m[1]);
                } else {
                    continue;
                }
            }
            if (pfIsDossierDeleted($dossier)) {
                @unlink($file);
                continue;
            }
            $ensure($dossier);
            $mails = (isset($meta['mails']) && is_array($meta['mails'])) ? $meta['mails'] : [];
            $paiement = (isset($meta['paiement']) && is_array($meta['paiement'])) ? $meta['paiement'] : [];
            $index[$dossier]['nom_complet'] = (string) ($meta['nom_complet'] ?? $index[$dossier]['nom_complet']);
            $email = strtolower(trim((string) ($meta['email'] ?? '')));
            if ($email !== '') {
                $index[$dossier]['email'] = $email;
            }
            $index[$dossier]['telephone'] = (string) ($meta['telephone'] ?? $index[$dossier]['telephone']);
            $index[$dossier]['programme'] = (string) ($meta['programme'] ?? $index[$dossier]['programme']);
            $index[$dossier]['filiere'] = (string) ($meta['filiere'] ?? $index[$dossier]['filiere']);
            $pct = (int) preg_replace('/\D/', '', (string) ($meta['pourcentage'] ?? '0'));
            if ($pct > 0) {
                $index[$dossier]['pourcentage'] = $pct;
            }
            if (!empty($meta['approuve'])) {
                $index[$dossier]['approuve_flag'] = true;
            }
            if (!empty($meta['approuve_at'])) {
                $index[$dossier]['approuve_at'] = (string) $meta['approuve_at'];
            }
            if (!empty($meta['submitted_at'])) {
                $index[$dossier]['submitted_at'] = (string) $meta['submitted_at'];
            }
            if (!empty($meta['date_soumission'])) {
                $index[$dossier]['date_soumission'] = (string) $meta['date_soumission'];
            }
            if (!empty($meta['heure_soumission'])) {
                $index[$dossier]['heure_soumission'] = (string) $meta['heure_soumission'];
            }
            if (!empty($mails['first_login_at'])) {
                $index[$dossier]['first_login_at'] = (string) $mails['first_login_at'];
            }
            if (!empty($mails['first_login_sent'])) {
                $index[$dossier]['first_login_sent'] = true;
            }
            if (!empty($mails['last_daily_login_at'])) {
                $index[$dossier]['last_daily_login_at'] = (string) $mails['last_daily_login_at'];
            }
            $chronoStarted = (string) ($mails['chrono_started_at'] ?? ($meta['chrono_started_at'] ?? ''));
            if ($chronoStarted !== '') {
                $index[$dossier]['chrono_started_at'] = $chronoStarted;
            }
            $chronoEnds = (string) ($mails['chrono_ends_at'] ?? ($meta['chrono_ends_at'] ?? ''));
            if ($chronoEnds !== '') {
                $index[$dossier]['chrono_ends_at'] = $chronoEnds;
            }
            if (!empty($mails['account_locked']) || !empty($meta['account_locked'])) {
                $index[$dossier]['account_locked'] = true;
            }
            $lockedAt = (string) ($mails['account_locked_at'] ?? ($meta['account_locked_at'] ?? ''));
            if ($lockedAt !== '') {
                $index[$dossier]['account_locked_at'] = $lockedAt;
            }
            if (!empty($mails['timer_lock_disabled'])) {
                $index[$dossier]['timer_lock_disabled'] = true;
            }
            $index[$dossier]['block_campaign_sent_count'] = (int) ($mails['block_campaign_sent_count'] ?? 0);
            $index[$dossier]['block_campaign_fail_count'] = (int) ($mails['block_campaign_fail_count'] ?? 0);
            if (!empty($mails['block_campaign_pending_fail'])) {
                $index[$dossier]['block_campaign_pending_fail'] = true;
            }
            $campErr = (string) ($mails['block_campaign_last_error'] ?? '');
            if ($campErr !== '') {
                $index[$dossier]['block_campaign_last_error'] = $campErr;
            }
            $campFailAt = (string) ($mails['block_campaign_last_fail_at'] ?? '');
            if ($campFailAt !== '') {
                $index[$dossier]['block_campaign_last_fail_at'] = $campFailAt;
            }
            $campLastAt = (string) ($mails['block_campaign_last_at'] ?? '');
            if ($campLastAt !== '') {
                $index[$dossier]['block_campaign_last_at'] = $campLastAt;
            }
            if (!empty($mails['chrono_0h_sent'])) {
                $index[$dossier]['chrono_0h_sent'] = true;
            }
            $blockDelAt = (string) ($mails['block_delete_at'] ?? '');
            if ($blockDelAt !== '') {
                $index[$dossier]['block_delete_at'] = $blockDelAt;
            }
            if (!empty($meta['frais_dossier_paye'])) {
                $index[$dossier]['frais_dossier_paye'] = true;
            }
            if (!empty($paiement['status'])) {
                $index[$dossier]['paiement_status'] = (string) $paiement['status'];
            }
            $payAt = (string) ($paiement['submitted_at'] ?? ($paiement['paid_at'] ?? ($paiement['at'] ?? '')));
            if ($payAt !== '') {
                $index[$dossier]['paiement_at'] = $payAt;
            }
            $payMethod = (string) ($paiement['method_label'] ?? ($paiement['method'] ?? ''));
            if ($payMethod !== '') {
                $index[$dossier]['paiement_method'] = $payMethod;
            }
            $index[$dossier]['source'] = 'meta';
            $index[$dossier]['_meta'] = $meta;
            $index[$dossier]['_meta_path'] = $file;
        }

        foreach (loadCandidaturesForReminders($gen) as $row) {
            $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) ($row['dossier_number'] ?? '')));
            if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
                continue;
            }
            if (pfIsDossierDeleted($dossier)) {
                continue;
            }
            $ensure($dossier);
            if ($index[$dossier]['nom_complet'] === '' && !empty($row['nom_complet'])) {
                $index[$dossier]['nom_complet'] = (string) $row['nom_complet'];
            }
            if ($index[$dossier]['email'] === '' && !empty($row['email'])) {
                $index[$dossier]['email'] = strtolower(trim((string) $row['email']));
            }
            if ((int) $index[$dossier]['pourcentage'] <= 0 && !empty($row['pourcentage'])) {
                $index[$dossier]['pourcentage'] = (int) preg_replace('/\D/', '', (string) $row['pourcentage']);
            }
            if ($index[$dossier]['submitted_at'] === '' && !empty($row['submitted_at'])) {
                $index[$dossier]['submitted_at'] = (string) $row['submitted_at'];
            }
            if ($index[$dossier]['source'] === '') {
                $index[$dossier]['source'] = 'rappels';
            }
        }
    }

    // Connexion : paiements + messages (force détection paiement même sans meta)
    $conn = $connexionDir
        ? rtrim(str_replace('\\', '/', (string) $connexionDir), '/')
        : ($rootDir ? rtrim(str_replace('\\', '/', (string) $rootDir), '/') . '/connexion' : '');
    if ($conn === '' || !is_dir($conn)) {
        $alt = dirname(__DIR__) . '/connexion';
        if (is_dir($alt)) {
            $conn = rtrim(str_replace('\\', '/', $alt), '/');
        }
    }
    if ($conn !== '' && is_dir($conn)) {
        foreach (@scandir($conn) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', $entry));
            if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
                continue;
            }
            if (pfIsDossierDeleted($dossier)) {
                continue;
            }
            $dir = $conn . '/' . $entry;
            if (!is_dir($dir)) {
                continue;
            }
            $ensure($dossier);

            $msgFile = $dir . '/message.json';
            if (is_file($msgFile)) {
                $msg = json_decode((string) @file_get_contents($msgFile), true);
                if (is_array($msg) && trim((string) ($msg['texte'] ?? '')) !== '') {
                    $index[$dossier]['has_message'] = true;
                    $index[$dossier]['message_preview'] = mb_substr(trim((string) $msg['texte']), 0, 120);
                }
            }

            $payDir = $dir . '/paiements';
            if (is_dir($payDir)) {
                $latest = 0;
                $latestName = '';
                foreach (@scandir($payDir) ?: [] as $pf) {
                    if ($pf === '.' || $pf === '..') {
                        continue;
                    }
                    $full = $payDir . '/' . $pf;
                    if (!is_file($full)) {
                        continue;
                    }
                    $mt = (int) @filemtime($full);
                    if ($mt >= $latest) {
                        $latest = $mt;
                        $latestName = $pf;
                    }
                }
                if ($latest > 0) {
                    $index[$dossier]['frais_dossier_paye'] = true;
                    if ($index[$dossier]['paiement_at'] === '') {
                        $index[$dossier]['paiement_at'] = date('c', $latest);
                    }
                    if ($index[$dossier]['paiement_status'] === '') {
                        $index[$dossier]['paiement_status'] = 'submitted';
                    }
                    if ($index[$dossier]['paiement_method'] === '' && $latestName !== '') {
                        if (stripos($latestName, 'mpesa') !== false) {
                            $index[$dossier]['paiement_method'] = 'M-Pesa';
                        } elseif (stripos($latestName, 'orange') !== false) {
                            $index[$dossier]['paiement_method'] = 'Orange Money';
                        } elseif (stripos($latestName, 'airtel') !== false) {
                            $index[$dossier]['paiement_method'] = 'Airtel Money';
                        } elseif (stripos($latestName, 'bureau') !== false) {
                            $index[$dossier]['paiement_method'] = 'Bureau local';
                        }
                    }
                }
            }
        }
    }

    // Archives candidatures : pourcentage / email manquants
    if ($rootDir && is_file(__DIR__ . '/CandidatureArchive.php')) {
        require_once __DIR__ . '/CandidatureArchive.php';
        if (function_exists('candidaturesArchiveDir')) {
            $base = candidaturesArchiveDir($rootDir);
            if ($base && is_dir($base)) {
                foreach (@scandir($base) ?: [] as $entry) {
                    if ($entry === '.' || $entry === '..' || !is_dir($base . DIRECTORY_SEPARATOR . $entry)) {
                        continue;
                    }
                    if (function_exists('isDeletedArchiveEntry') && isDeletedArchiveEntry($entry)) {
                        continue;
                    }
                    if (strncmp((string) $entry, '_DELETED_', 9) === 0) {
                        continue;
                    }
                    $jsonPath = $base . DIRECTORY_SEPARATOR . $entry . DIRECTORY_SEPARATOR . 'donnees_candidat.json';
                    if (!is_file($jsonPath)) {
                        continue;
                    }
                    $raw = json_decode((string) @file_get_contents($jsonPath), true);
                    if (!is_array($raw)) {
                        continue;
                    }
                    $metaArr = (isset($raw['_meta']) && is_array($raw['_meta'])) ? $raw['_meta'] : [];
                    $dossierRaw = (string) ($raw['N° Dossier'] ?? ($metaArr['dossier'] ?? ($raw['dossier_number'] ?? '')));
                    $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', $dossierRaw));
                    if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
                        if (preg_match('/_(B-\d{3}-\d{3})$/i', $entry, $m)) {
                            $dossier = strtoupper($m[1]);
                        } else {
                            continue;
                        }
                    }
                    if (pfIsDossierDeleted($dossier)) {
                        continue;
                    }
                    $ensure($dossier);
                    if ($index[$dossier]['nom_complet'] === '') {
                        $index[$dossier]['nom_complet'] = (string) ($raw['Nom Complet'] ?? '');
                    }
                    if ($index[$dossier]['email'] === '') {
                        $index[$dossier]['email'] = strtolower(trim((string) ($raw['E-Mail'] ?? ($raw['email'] ?? ''))));
                    }
                    $pctRaw = (string) ($raw['Pourcentage (%)'] ?? ($raw['pourcentage'] ?? ($metaArr['pourcentage'] ?? '0')));
                    $pct = (int) preg_replace('/\D/', '', $pctRaw);
                    if ($pct > (int) $index[$dossier]['pourcentage']) {
                        $index[$dossier]['pourcentage'] = $pct;
                    }
                    if ($index[$dossier]['submitted_at'] === '' && !empty($metaArr['submitted_at'])) {
                        $index[$dossier]['submitted_at'] = (string) $metaArr['submitted_at'];
                    }
                    if ($index[$dossier]['source'] === '') {
                        $index[$dossier]['source'] = 'archive';
                    }
                }
            }
        }
    }

    return $index;
}

/**
 * Motifs e-mail / journal — radiation auto après 7 jours de blocage.
 *
 * @return list<string>
 */
function pfBlockedAccountAutoDeleteReasons()
{
    return [
        'Votre compte est resté bloqué plus de 7 jours après l’échéance du chronomètre 72 h 30.',
        'Vous n’avez pas régularisé le déblocage (frais de dossier de 20 $) malgré les rappels automatiques.',
        'Votre demande de bourse a été rejetée et votre profil retiré de la liste des boursiers.',
    ];
}

/**
 * Stats hub : Approuvés / Non connectés / Payés.
 *
 * @return array{
 *   approuves:int,
 *   nonconnectes:int,
 *   payes:int,
 *   approuves_list:array,
 *   nonconnectes_list:array,
 *   payes_list:array
 * }
 */
function computeHubStudentStats($generatedDir, DateTime $now = null, $connexionDir = null, $rootDir = null)
{
    $tz = new DateTimeZone('Africa/Kinshasa');
    $now = $now ?: new DateTime('now', $tz);
    $index = loadHubDossierIndex($generatedDir, $connexionDir, $rootDir);

    $approuves = [];
    $nonconnectes = [];
    $payes = [];
    $messages = [];
    $bloques = [];
    $photosBad = [];
    $attente24h = [];
    $mailsInvalides = [];
    $mailsInvalidesSeen = [];

    $rootForPhotos = $rootDir
        ? rtrim(str_replace('\\', '/', (string) $rootDir), '/')
        : dirname(__DIR__);
    $uploadsForPhotos = $rootForPhotos . '/uploads';
    $cfgPhoto = dirname(__DIR__) . '/config/config.php';
    if (is_file($cfgPhoto)) {
        try {
            $cfgArr = require $cfgPhoto;
            if (is_array($cfgArr) && !empty($cfgArr['paths']['uploads'])) {
                $uploadsForPhotos = (string) $cfgArr['paths']['uploads'];
            }
        } catch (Throwable $e) {
            // défaut
        }
    }
    $gensForPhotos = resolveGeneratedDirs($generatedDir, $rootDir);
    $generatedForPhotos = $gensForPhotos ? $gensForPhotos[0] : ($rootForPhotos . '/generated');
    $connexionForPhotos = $connexionDir
        ? rtrim(str_replace('\\', '/', (string) $connexionDir), '/')
        : ($rootForPhotos . '/connexion');

    foreach ($index as $dossier => $row) {
        if (pfIsDossierDeleted($dossier)) {
            continue;
        }

        $emailRaw = strtolower(trim((string) ($row['email'] ?? '')));
        $malReason = pfEmailMalformedReason($emailRaw);
        if ($malReason !== '') {
            if (empty($mailsInvalidesSeen[$dossier])) {
                $mailsInvalidesSeen[$dossier] = true;
                $mailsInvalides[] = [
                    'dossier' => $dossier,
                    'nom_complet' => (string) ($row['nom_complet'] ?? ''),
                    'email' => $emailRaw !== '' ? $emailRaw : '(vide)',
                    'email_reason' => $malReason,
                    'submitted_at' => (string) ($row['submitted_at'] ?? ''),
                    'source' => 'dossier',
                ];
            }
            /* Exclu de tous les autres blocs hub */
            continue;
        }

        $pct = (int) ($row['pourcentage'] ?? 0);
        $approved = $pct >= 50 || !empty($row['approuve_flag']);
        /* Déjà connecté = 1re connexion (ou reconnexion) réelle sur verification-etudiant */
        $loggedIn = !empty($row['first_login_at'])
            || !empty($row['first_login_sent'])
            || !empty($row['last_daily_login_at']);
        $paid = !empty($row['frais_dossier_paye'])
            || in_array(strtolower((string) ($row['paiement_status'] ?? '')), ['submitted', 'paid', 'ok', 'valide', 'validé'], true)
            || !empty($row['paiement_at']);

        /* Compte bloqué = chrono 72h30 écoulé (ou flag account_locked) */
        $chronoEndsRaw = (string) ($row['chrono_ends_at'] ?? '');
        $chronoEndsTs = null;
        if ($chronoEndsRaw !== '') {
            try {
                $ced = new DateTime($chronoEndsRaw);
                $ced->setTimezone($tz);
                $chronoEndsTs = $ced->getTimestamp();
            } catch (Exception $e) {
                $chronoEndsTs = null;
            }
        }
        $chronoExpired = ($chronoEndsTs !== null && $chronoEndsTs <= $now->getTimestamp());
        $isBlocked = $chronoExpired || !empty($row['account_locked']);
        $lockedAtRaw = (string) ($row['account_locked_at'] ?? '');
        if ($isBlocked && $lockedAtRaw === '' && $chronoEndsRaw !== '') {
            $lockedAtRaw = $chronoEndsRaw;
        }
        if ($isBlocked && !empty($row['_meta']) && !empty($row['_meta_path'])) {
            $metaLock = $row['_meta'];
            if (!isset($metaLock['mails']) || !is_array($metaLock['mails'])) {
                $metaLock['mails'] = [];
            }
            $dirtyLock = false;
            if (empty($metaLock['mails']['account_locked'])) {
                $metaLock['mails']['account_locked'] = true;
                $dirtyLock = true;
            }
            if (empty($metaLock['mails']['account_locked_at']) && $lockedAtRaw !== '') {
                $metaLock['mails']['account_locked_at'] = $lockedAtRaw;
                $dirtyLock = true;
            }
            if (empty($metaLock['mails']['block_delete_at'])) {
                $baseLockTs = time();
                if ($lockedAtRaw !== '') {
                    try {
                        $baseLockTs = (new DateTime($lockedAtRaw))->getTimestamp();
                    } catch (Exception $e) {
                        $baseLockTs = time();
                    }
                }
                $metaLock['mails']['block_delete_at'] = date('c', $baseLockTs + (7 * 86400));
                $dirtyLock = true;
            }
            if ($dirtyLock) {
                @file_put_contents(
                    $row['_meta_path'],
                    json_encode($metaLock, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                    LOCK_EX
                );
                $row['_meta'] = $metaLock;
                $row['account_locked'] = true;
                if ($lockedAtRaw !== '') {
                    $row['account_locked_at'] = $lockedAtRaw;
                }
                if (!empty($metaLock['mails']['block_delete_at'])) {
                    $row['block_delete_at'] = (string) $metaLock['mails']['block_delete_at'];
                }
                if (is_file(__DIR__ . '/PfAdminNotif.php')) {
                    require_once __DIR__ . '/PfAdminNotif.php';
                    PfAdminNotif::push([
                        'id' => 'admin:blocked:' . $dossier . ':' . ($lockedAtRaw ?: date('Ymd')),
                        'type' => 'blocked',
                        'title' => 'Compte bloqué',
                        'body' => 'Chrono 72h30 écoulé — profil verrouillé.',
                        'dossier' => $dossier,
                        'at' => $lockedAtRaw !== '' ? $lockedAtRaw : date('c'),
                    ]);
                }
            }
        }

        /* Bloqué depuis ≥ 7 jours → BLOC 09 + mail de suppression (immédiat) */
        if ($isBlocked && empty($row['timer_lock_disabled'])) {
            static $pfBlockAutoDelCount = 0;
            $lockedTsPurge = null;
            if ($lockedAtRaw !== '') {
                try {
                    $lockedTsPurge = (new DateTime($lockedAtRaw))->getTimestamp();
                } catch (Exception $e) {
                    $lockedTsPurge = null;
                }
            }
            if ($lockedTsPurge === null && $chronoEndsRaw !== '') {
                try {
                    $lockedTsPurge = (new DateTime($chronoEndsRaw))->getTimestamp();
                } catch (Exception $e) {
                    $lockedTsPurge = null;
                }
            }
            $deleteTsPurge = null;
            $deleteAtRawPurge = (string) ($row['block_delete_at'] ?? '');
            if ($deleteAtRawPurge === '' && !empty($row['_meta']['mails']['block_delete_at'])) {
                $deleteAtRawPurge = (string) $row['_meta']['mails']['block_delete_at'];
            }
            if ($deleteAtRawPurge !== '') {
                try {
                    $deleteTsPurge = (new DateTime($deleteAtRawPurge))->getTimestamp();
                } catch (Exception $e) {
                    $deleteTsPurge = null;
                }
            }
            if ($deleteTsPurge === null && $lockedTsPurge !== null) {
                $deleteTsPurge = $lockedTsPurge + (7 * 86400);
            }
            $nowTsPurge = $now->getTimestamp();
            $past7Days = ($lockedTsPurge !== null && ($nowTsPurge - $lockedTsPurge) >= (7 * 86400))
                || ($deleteTsPurge !== null && $nowTsPurge >= $deleteTsPurge);
            if ($past7Days && $pfBlockAutoDelCount < 20) {
                if (!class_exists('PfAccountDelete', false)
                    && is_file(__DIR__ . '/PfAccountDelete.php')) {
                    require_once __DIR__ . '/PfAccountDelete.php';
                }
                if (class_exists('PfAccountDelete', false)) {
                    try {
                        $delAuto = PfAccountDelete::deleteAndNotify((string) $dossier, null, [
                            'reasons_override' => pfBlockedAccountAutoDeleteReasons(),
                        ]);
                        if (!empty($delAuto['ok'])) {
                            $pfBlockAutoDelCount++;
                            if (function_exists('pfClearDeletedDossierCache')) {
                                pfClearDeletedDossierCache();
                            }
                            /* Plus dans BLOC 07 / 04 — journal Supprimé compte (BLOC 09) */
                            continue;
                        }
                    } catch (Throwable $eDel) {
                        // laisse le dossier en bloqué si échec ; cron réessaiera
                    }
                }
            }
            /* Cap / échec : reste visible dans BLOC 07 jusqu’à radiation effective */
        }

        $approuveAtRaw = (string) ($row['approuve_at'] ?? '');
        if ($approved && $approuveAtRaw === '') {
            $approuveAtRaw = (string) ($row['submitted_at'] ?? '');
        }
        $approuveTs = null;
        if ($approuveAtRaw !== '') {
            try {
                $dt = new DateTime($approuveAtRaw);
                $dt->setTimezone($tz);
                $approuveTs = $dt->getTimestamp();
            } catch (Exception $e) {
                $approuveTs = null;
            }
        }
        $sinceSec = ($approuveTs !== null) ? max(0, $now->getTimestamp() - $approuveTs) : 0;
        $sinceLabel = $approuveTs !== null ? formatDurationFr($sinceSec) : '—';

        // Persistance lazy de approuve_at pour les prochains mails
        if ($approved && empty($row['approuve_at']) && !empty($row['_meta']) && !empty($row['_meta_path'])) {
            $meta = $row['_meta'];
            $wasApprovedFlag = !empty($meta['approuve']);
            $meta['approuve'] = true;
            if ($approuveAtRaw !== '') {
                $meta['approuve_at'] = $approuveAtRaw;
            } else {
                $meta['approuve_at'] = $now->format('c');
                $approuveTs = $now->getTimestamp();
                $sinceSec = 0;
                $sinceLabel = formatDurationFr(0);
            }
            @file_put_contents(
                $row['_meta_path'],
                json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                LOCK_EX
            );
            if (!$wasApprovedFlag && is_file(__DIR__ . '/PfAdminNotif.php')) {
                require_once __DIR__ . '/PfAdminNotif.php';
                PfAdminNotif::push([
                    'id' => 'admin:approved:' . $dossier,
                    'type' => 'approved',
                    'title' => 'Profil approuvé',
                    'body' => 'Dossier approuvé (≥ 50 %). Score : ' . $pct . '%.',
                    'dossier' => $dossier,
                    'at' => (string) ($meta['approuve_at'] ?? date('c')),
                ]);
            }
        }

        $base = [
            'dossier' => $dossier,
            'nom_complet' => (string) ($row['nom_complet'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'telephone' => (string) ($row['telephone'] ?? ''),
            'pourcentage' => $pct,
            'approuve_at' => $approuveTs !== null ? date('c', $approuveTs) : null,
            'approuve_since' => $sinceLabel,
            'approuve_since_seconds' => $sinceSec,
            'submitted_at' => (string) ($row['submitted_at'] ?? ''),
            'first_login_at' => (string) ($row['first_login_at'] ?? ''),
            'logged_in' => $loggedIn,
        ];

        /* Pipeline : 24H → Non connectés → Approuvés (déjà connectés).
         * Un compte bloqué sort d’Approuvés / Non connectés → uniquement Bloqués. */
        $hold24 = pfDossierPending24hFromRow($row, $now, $tz);
        $isPending24h = ($hold24 !== null);

        if ($isPending24h && !$isBlocked) {
            $attente24h[] = array_merge($base, $hold24);
        } elseif ($approved && !$isBlocked) {
            if ($loggedIn) {
                $approuves[] = $base;
            } else {
                $nonconnectes[] = $base;
            }
        }

        if ($paid) {
            $payAtRaw = (string) ($row['paiement_at'] ?? '');
            $payLabel = '—';
            if ($payAtRaw !== '') {
                try {
                    $pdt = new DateTime($payAtRaw);
                    $pdt->setTimezone($tz);
                    $payLabel = $pdt->format('d/m/Y H:i');
                } catch (Exception $e) {
                    $payLabel = $payAtRaw;
                }
            }
            $payes[] = array_merge($base, [
                'paiement_at' => $payAtRaw !== '' ? $payAtRaw : null,
                'paiement_at_label' => $payLabel,
                'paiement_method' => (string) ($row['paiement_method'] ?? ''),
                'paiement_status' => (string) ($row['paiement_status'] ?? ''),
            ]);
        }

        if (!empty($row['has_message'])) {
            $messages[] = array_merge($base, [
                'message_preview' => (string) ($row['message_preview'] ?? ''),
            ]);
        }

        if ($isBlocked) {
            $lockedTs = null;
            $lockedLabel = '—';
            if ($lockedAtRaw !== '') {
                try {
                    $ldt = new DateTime($lockedAtRaw);
                    $ldt->setTimezone($tz);
                    $lockedTs = $ldt->getTimestamp();
                    $lockedLabel = $ldt->format('d/m/Y H:i:s');
                } catch (Exception $e) {
                    $lockedLabel = $lockedAtRaw;
                }
            }
            $blockedSinceSec = ($lockedTs !== null) ? max(0, $now->getTimestamp() - $lockedTs) : 0;
            $bloques[] = array_merge($base, [
                'blocked_at' => $lockedAtRaw !== '' ? $lockedAtRaw : null,
                'blocked_at_label' => $lockedLabel,
                'blocked_since' => $lockedTs !== null ? formatDurationFr($blockedSinceSec) : '—',
                'blocked_since_seconds' => $blockedSinceSec,
                'chrono_ends_at' => $chronoEndsRaw !== '' ? $chronoEndsRaw : null,
            ]);
        }

        /* Photo hors norme (BLOC 08) :
         * — jamais si compte déjà radié
         * — jamais si encore en attente 24H (BLOC 10)
         * — jamais si Non Connecter (BLOC 05) : reste uniquement au BLOC 05
         */
        $isNonConnecte = $approved && !$loggedIn && !$isBlocked && !$isPending24h;
        if (!$isPending24h && !$isNonConnecte && !pfIsDossierDeleted($dossier)) {
            $photoPath = findDossierPhotoPath(
                $dossier,
                $rootForPhotos,
                $uploadsForPhotos,
                $generatedForPhotos,
                $connexionForPhotos
            );
            $photoCheck = assessPassportPhotoCompliance($photoPath);
            if (empty($photoCheck['ok'])) {
                $photosBad[] = array_merge($base, [
                    'photo_reason' => (string) ($photoCheck['reason'] ?? 'Non conforme'),
                    'photo_width' => (int) ($photoCheck['width'] ?? 0),
                    'photo_height' => (int) ($photoCheck['height'] ?? 0),
                    'photo_ratio' => $photoCheck['ratio'],
                    'photo_url' => '/api/photo-dossier.php?dossier=' . rawurlencode($dossier),
                ]);
            }
        }
    }

    // Rappels multi-dossiers : fusionner toutes les files generated/
    $rappelsMerged = [
        'rappels' => 0,
        'refuses' => 0,
        'mails_invalides' => 0,
        'rappels_list' => [],
        'refuses_list' => [],
        'mails_invalides_list' => [],
    ];
    $seenR = [];
    $seenF = [];
    foreach (resolveGeneratedDirs($generatedDir, $rootDir) as $gen) {
        $chunk = computeHubReminderStats($gen, $now);
        foreach ($chunk['rappels_list'] as $item) {
            $d = (string) ($item['dossier'] ?? '');
            if ($d === '' || isset($seenR[$d])) {
                continue;
            }
            $seenR[$d] = true;
            $rappelsMerged['rappels_list'][] = $item;
        }
        foreach ($chunk['refuses_list'] as $item) {
            $d = (string) ($item['dossier'] ?? '');
            if ($d === '' || isset($seenF[$d])) {
                continue;
            }
            $seenF[$d] = true;
            $rappelsMerged['refuses_list'][] = $item;
        }
        foreach (($chunk['mails_invalides_list'] ?? []) as $item) {
            $d = (string) ($item['dossier'] ?? '');
            if ($d === '' || isset($mailsInvalidesSeen[$d])) {
                continue;
            }
            $mailsInvalidesSeen[$d] = true;
            $mailsInvalides[] = $item;
        }
    }
    /* BLOC 04 : rappels déblocage (comptes bloqués) — échec SMTP OU créneau dû / en retard */
    $seenRefuse = [];
    foreach ($rappelsMerged['refuses_list'] as $rf) {
        $rd = strtoupper((string) ($rf['dossier'] ?? ''));
        if ($rd !== '') {
            $seenRefuse[$rd] = true;
        }
    }
    $nowTs = $now->getTimestamp();
    foreach ($index as $dossierKey => $rowBlock) {
        if (!is_array($rowBlock)) {
            continue;
        }
        $d = strtoupper((string) ($rowBlock['dossier'] ?? $dossierKey));
        if (!preg_match('/^B-\d{3}-\d{3}$/', $d) || pfIsDossierDeleted($d) || !empty($seenRefuse[$d])) {
            continue;
        }
        if (!empty($rowBlock['timer_lock_disabled'])) {
            continue;
        }
        $chronoEnds = (string) ($rowBlock['chrono_ends_at'] ?? '');
        $chronoDone = false;
        if ($chronoEnds !== '') {
            try {
                $chronoDone = (new DateTime($chronoEnds))->getTimestamp() <= $nowTs;
            } catch (Exception $e) {
                $chronoDone = false;
            }
        }
        $isBlocked = $chronoDone || !empty($rowBlock['account_locked']);
        if (!$isBlocked) {
            continue;
        }

        $lockedAtRaw = (string) ($rowBlock['account_locked_at'] ?? '');
        if ($lockedAtRaw === '' && $chronoEnds !== '') {
            $lockedAtRaw = $chronoEnds;
        }
        $lockedTs = 0;
        if ($lockedAtRaw !== '') {
            try {
                $lockedTs = (new DateTime($lockedAtRaw))->getTimestamp();
            } catch (Exception $e) {
                $lockedTs = 0;
            }
        }
        if ($lockedTs <= 0) {
            $lockedTs = $nowTs;
        }

        $deleteAtRaw = (string) ($rowBlock['block_delete_at'] ?? '');
        $deleteTs = 0;
        if ($deleteAtRaw !== '') {
            try {
                $deleteTs = (new DateTime($deleteAtRaw))->getTimestamp();
            } catch (Exception $e) {
                $deleteTs = 0;
            }
        }
        if ($deleteTs <= 0) {
            $deleteTs = $lockedTs + (7 * 86400);
        }
        /* Après fenêtre 7 j → suppression auto (BLOC 09), plus de rappel déblocage ici */
        if ($nowTs >= $deleteTs || ($nowTs - $lockedTs) >= (7 * 86400)) {
            continue;
        }

        $sentCamp = (int) ($rowBlock['block_campaign_sent_count'] ?? 0);
        if ($sentCamp >= 14) {
            continue;
        }

        $failCount = (int) ($rowBlock['block_campaign_fail_count'] ?? 0);
        $pendingFail = !empty($rowBlock['block_campaign_pending_fail']);
        $lastError = (string) ($rowBlock['block_campaign_last_error'] ?? '');
        $hasMailboxFail = ($failCount > 0 || $pendingFail || $lastError !== '');

        $elapsed = max(0, $nowTs - $lockedTs);
        $slotIndex = intdiv($elapsed, 12 * 3600);
        if ($slotIndex > 13) {
            $slotIndex = 13;
        }
        $lastCampAt = 0;
        $lastCampRaw = (string) ($rowBlock['block_campaign_last_at'] ?? '');
        if ($lastCampRaw !== '') {
            try {
                $lastCampAt = (new DateTime($lastCampRaw))->getTimestamp();
            } catch (Exception $e) {
                $lastCampAt = 0;
            }
        }
        $due = ($sentCamp <= $slotIndex)
            && ($lastCampAt <= 0 || ($nowTs - $lastCampAt) >= (11 * 3600));
        /* Amorce chrono_0h : 1er créneau campagne après ~11 h */
        if ($sentCamp === 0 && $elapsed < (11 * 3600) && !empty($rowBlock['chrono_0h_sent'])) {
            $due = false;
        }
        /* Compte bloqué sans aucun rappel campagne après 11 h → afficher pour forcer */
        if ($sentCamp === 0 && $elapsed >= (11 * 3600)) {
            $due = true;
        }

        if (!$due && !$hasMailboxFail) {
            continue;
        }

        $failAt = (string) ($rowBlock['block_campaign_last_fail_at'] ?? '');
        $dueAtTs = $lockedTs + max(0, $sentCamp) * (12 * 3600);
        if ($sentCamp === 0 && !empty($rowBlock['chrono_0h_sent'])) {
            $dueAtTs = $lockedTs + (11 * 3600);
        }
        $overdue = 0;
        if ($hasMailboxFail && $failAt !== '') {
            try {
                $overdue = max(0, $nowTs - (new DateTime($failAt))->getTimestamp());
            } catch (Exception $e) {
                $overdue = max(0, $nowTs - $dueAtTs);
            }
        } elseif ($due) {
            $overdue = max(0, $nowTs - $dueAtTs);
        }

        $seenRefuse[$d] = true;
        $rappelsMerged['refuses_list'][] = [
            'dossier' => $d,
            'nom_complet' => (string) ($rowBlock['nom_complet'] ?? ''),
            'email' => strtolower(trim((string) ($rowBlock['email'] ?? ''))),
            'sent_count' => $sentCamp,
            'next_step' => min(14, $sentCamp + 1),
            'due_at' => date('c', $dueAtTs),
            'overdue_seconds' => $overdue,
            'fail_count' => $hasMailboxFail ? max(1, $failCount) : $failCount,
            'last_error' => $lastError,
            'last_error_label' => $lastError !== ''
                ? pfHumanizeSmtpError($lastError)
                : ($due ? 'Rappel déblocage dû / en retard — forcer l’envoi' : ''),
            'last_fail_at' => $failAt,
            'submitted_at' => (string) ($rowBlock['submitted_at'] ?? ''),
            'sequence_complete' => false,
            'status' => 'retard',
            'kind' => 'block_campaign',
            'source' => 'compte_bloque',
            'label' => 'Rappel déblocage (compte bloqué)',
            'blocked_at' => $lockedAtRaw !== '' ? $lockedAtRaw : date('c', $lockedTs),
            'block_campaign_due' => $due,
        ];
    }

    /* BLOC 06 : tous les messages de rappel (file + refusés + déblocage) */
    $rappelsHub = [];
    foreach ($rappelsMerged['rappels_list'] as $rp) {
        if (!is_array($rp)) {
            continue;
        }
        $rappelsHub[] = array_merge($rp, [
            'rappel_label' => 'Rappel candidature (file cron)',
            'rappel_scope' => 'file',
        ]);
    }
    foreach ($rappelsMerged['refuses_list'] as $rf) {
        if (!is_array($rf)) {
            continue;
        }
        $isBlock = (($rf['kind'] ?? '') === 'block_campaign' || ($rf['source'] ?? '') === 'compte_bloque');
        $rappelsHub[] = array_merge($rf, [
            'rappel_label' => $isBlock
                ? 'Rappel déblocage (compte bloqué)'
                : 'Rappel refusé / en retard',
            'rappel_scope' => $isBlock ? 'deblocage' : 'refuse',
        ]);
    }
    $rappelsMerged['rappels_list'] = $rappelsHub;
    $rappelsMerged['rappels'] = count($rappelsHub);
    $rappelsMerged['refuses'] = count($rappelsMerged['refuses_list']);
    $rappelsMerged['mails_invalides_list'] = $mailsInvalides;
    $rappelsMerged['mails_invalides'] = count($mailsInvalides);

    usort($approuves, function ($a, $b) {
        return strcmp((string) $a['dossier'], (string) $b['dossier']);
    });
    usort($nonconnectes, function ($a, $b) {
        return ((int) $b['approuve_since_seconds']) - ((int) $a['approuve_since_seconds']);
    });
    usort($payes, function ($a, $b) {
        return strcmp((string) ($b['paiement_at'] ?? ''), (string) ($a['paiement_at'] ?? ''));
    });
    usort($bloques, function ($a, $b) {
        return strcmp((string) ($b['blocked_at'] ?? ''), (string) ($a['blocked_at'] ?? ''));
    });
    usort($photosBad, function ($a, $b) {
        return strcmp((string) $a['dossier'], (string) $b['dossier']);
    });
    usort($attente24h, function ($a, $b) {
        return ((int) ($a['remaining_seconds'] ?? 0)) - ((int) ($b['remaining_seconds'] ?? 0));
    });

    /* BLOC 01 : tous les dossiers reçus du formulaire (y compris radiés, avec statut) */
    $nonconnectesSet = [];
    foreach ($nonconnectes as $nc) {
        $nd = strtoupper((string) ($nc['dossier'] ?? ''));
        if ($nd !== '') {
            $nonconnectesSet[$nd] = true;
        }
    }
    $bloquesSet = [];
    foreach ($bloques as $bl) {
        $bd = strtoupper((string) ($bl['dossier'] ?? ''));
        if ($bd !== '') {
            $bloquesSet[$bd] = true;
        }
    }
    $attenteSet = [];
    foreach ($attente24h as $at) {
        $ad = strtoupper((string) ($at['dossier'] ?? ''));
        if ($ad !== '') {
            $attenteSet[$ad] = true;
        }
    }
    $approuvesSet = [];
    foreach ($approuves as $ap) {
        $apd = strtoupper((string) ($ap['dossier'] ?? ''));
        if ($apd !== '') {
            $approuvesSet[$apd] = true;
        }
    }
    $deletedSetHub = [];
    if (class_exists('PfAccountDelete', false) || is_file(__DIR__ . '/PfAccountDelete.php')) {
        if (!class_exists('PfAccountDelete', false)) {
            require_once __DIR__ . '/PfAccountDelete.php';
        }
        if (class_exists('PfAccountDelete', false)) {
            $deletedSetHub = PfAccountDelete::deletedSet(
                isset($GLOBALS['pf_hub_cfg']) ? $GLOBALS['pf_hub_cfg'] : null
            );
        }
    }

    $tousDossiers = [];
    $tousSeen = [];
    if ($rootDir && is_file(__DIR__ . '/CandidatureArchive.php')) {
        require_once __DIR__ . '/CandidatureArchive.php';
        if (function_exists('listNouvellesCandidaturesHub')) {
            $tousRaw = listNouvellesCandidaturesHub($rootDir, true);
            foreach ($tousRaw as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $d = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) ($item['dossier'] ?? '')));
                if ($d === '' || !empty($tousSeen[$d])) {
                    continue;
                }
                $em = strtolower(trim((string) ($item['email'] ?? '')));
                $mal = pfEmailMalformedReason($em);
                /* Mail invalide : reste listé dans « Tous les dossiers » avec statut, et aussi BLOC 11 */
                if ($mal !== '' && empty($mailsInvalidesSeen[$d])) {
                    $mailsInvalidesSeen[$d] = true;
                    $mailsInvalides[] = [
                        'dossier' => $d,
                        'nom_complet' => trim((string) (($item['prenom'] ?? '') . ' ' . ($item['nom'] ?? ''))),
                        'email' => $em !== '' ? $em : '(vide)',
                        'email_reason' => $mal,
                        'submitted_at' => (string) ($item['submitted_at'] ?? ''),
                        'source' => 'tous_dossiers',
                    ];
                }
                $isDel = !empty($item['is_deleted']) || !empty($deletedSetHub[$d]) || pfIsDossierDeleted($d);
                $status = 'reçu';
                if ($isDel) {
                    $status = 'supprimé';
                } elseif (!empty($bloquesSet[$d])) {
                    $status = 'bloqué';
                } elseif (!empty($nonconnectesSet[$d])) {
                    $status = 'non connecter';
                } elseif (!empty($attenteSet[$d])) {
                    $status = 'attente 24H';
                } elseif (!empty($approuvesSet[$d])) {
                    $status = 'approuvé';
                }
                $tousSeen[$d] = true;
                $tousDossiers[] = array_merge($item, [
                    'dossier' => $d,
                    'hub_status' => $status,
                    'is_deleted' => $isDel,
                    'email' => $em,
                ]);
            }
        }
    }
    /* Radiés encore dans le journal mais plus en archive */
    if ($deletedSetHub) {
        $deletedLog = class_exists('PfAccountDelete', false)
            ? PfAccountDelete::listDeleted(isset($GLOBALS['pf_hub_cfg']) ? $GLOBALS['pf_hub_cfg'] : null)
            : [];
        foreach ($deletedLog as $delRow) {
            if (!is_array($delRow)) {
                continue;
            }
            $d = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) ($delRow['dossier'] ?? '')));
            if ($d === '' || !empty($tousSeen[$d])) {
                continue;
            }
            $tousSeen[$d] = true;
            $nomDel = trim((string) ($delRow['nom_complet'] ?? ''));
            $parts = preg_split('/\s+/', $nomDel, -1, PREG_SPLIT_NO_EMPTY);
            $prenom = (is_array($parts) && count($parts) >= 2) ? (string) $parts[0] : '—';
            $nomSeul = (is_array($parts) && count($parts) >= 2)
                ? implode(' ', array_slice($parts, 1))
                : ($nomDel !== '' ? $nomDel : '—');
            $at = (string) ($delRow['deleted_at'] ?? '');
            $date = '—';
            $heure = '—';
            if ($at !== '') {
                try {
                    $dt = new DateTime($at);
                    $dt->setTimezone(new DateTimeZone('Africa/Kinshasa'));
                    $date = $dt->format('d/m/Y');
                    $heure = $dt->format('H:i:s');
                } catch (Exception $e) {
                }
            }
            $tousDossiers[] = [
                'dossier' => $d,
                'nom' => $nomSeul,
                'prenom' => $prenom,
                'nom_complet' => $nomDel !== '' ? $nomDel : '—',
                'email' => strtolower(trim((string) ($delRow['email'] ?? ''))),
                'telephone' => (string) ($delRow['telephone'] ?? ''),
                'date_soumission' => $date,
                'heure_soumission' => $heure,
                'submitted_at' => $at,
                'hub_status' => 'supprimé',
                'is_deleted' => true,
            ];
        }
    }
    usort($tousDossiers, static function ($a, $b) {
        return strcmp((string) ($b['submitted_at'] ?? ''), (string) ($a['submitted_at'] ?? ''));
    });

    usort($mailsInvalides, function ($a, $b) {
        return strcmp((string) ($a['dossier'] ?? ''), (string) ($b['dossier'] ?? ''));
    });
    $rappelsMerged['mails_invalides_list'] = $mailsInvalides;
    $rappelsMerged['mails_invalides'] = count($mailsInvalides);

    return array_merge($rappelsMerged, [
        'approuves' => count($approuves),
        'nonconnectes' => count($nonconnectes),
        'payes' => count($payes),
        /* BLOC 01 — tous les dossiers formulaire */
        'tous_dossiers' => count($tousDossiers),
        'tous_dossiers_list' => $tousDossiers,
        /* Alias historiques (ancien BLOC 06 nouvelles candidatures) */
        'messages' => count($tousDossiers),
        'nouvelles_candidatures' => count($tousDossiers),
        'bloques' => count($bloques),
        'photos_bad' => count($photosBad),
        'attente_24h' => count($attente24h),
        'mails_invalides' => count($mailsInvalides),
        'approuves_list' => $approuves,
        'nonconnectes_list' => $nonconnectes,
        'payes_list' => $payes,
        'messages_list' => $tousDossiers,
        'nouvelles_candidatures_list' => $tousDossiers,
        'bloques_list' => $bloques,
        'photos_bad_list' => $photosBad,
        'attente_24h_list' => $attente24h,
        'mails_invalides_list' => $mailsInvalides,
        'debug_index_count' => count($index),
        'debug_generated_dirs' => resolveGeneratedDirs($generatedDir, $rootDir),
    ]);
}

/**
 * Dossier soumis depuis moins de 24 h → encore en traitement admin.
 *
 * @return array{remaining_seconds:int,remaining_hours:int,remaining_label:string,submitted_at:string,open_at:string}|null
 */
function pfDossierPending24hFromRow(array $row, DateTime $now = null, DateTimeZone $tz = null)
{
    $tz = $tz ?: new DateTimeZone('Africa/Kinshasa');
    $now = $now ?: new DateTime('now', $tz);
    $submittedRaw = trim((string) ($row['submitted_at'] ?? ''));
    if ($submittedRaw === '') {
        $date = trim((string) ($row['date_soumission'] ?? ''));
        $heure = trim((string) ($row['heure_soumission'] ?? ''));
        if ($date !== '') {
            $dateNorm = preg_replace('/\s+/', '', str_replace('.', '/', $date));
            $heureNorm = $heure !== '' ? preg_replace('/\s+/', '', $heure) : '00:00:00';
            if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $dateNorm, $dm)) {
                $submittedRaw = sprintf(
                    '%04d-%02d-%02d %s',
                    (int) $dm[3],
                    (int) $dm[2],
                    (int) $dm[1],
                    $heureNorm
                );
            }
        }
    }
    if ($submittedRaw === '') {
        return null;
    }
    try {
        $dt = new DateTime($submittedRaw);
        $dt->setTimezone($tz);
    } catch (Exception $e) {
        return null;
    }
    $submittedTs = $dt->getTimestamp();
    $age = $now->getTimestamp() - $submittedTs;
    if ($age < 0 || $age >= 86400) {
        return null;
    }
    $remain = 86400 - $age;
    $hoursCeil = (int) max(1, (int) ceil($remain / 3600));
    $openAt = (clone $dt)->modify('+24 hours');
    return [
        'remaining_seconds' => $remain,
        'remaining_hours' => $hoursCeil,
        'remaining_label' => formatDurationFr($remain),
        'submitted_at' => $dt->format('c'),
        'open_at' => $openAt->format('c'),
    ];
}

/**
 * Vérifie si un dossier est encore en attente 24 h (pour ouvrir_dossier).
 *
 * @return array{pending:bool,message?:string,remaining_seconds?:int,remaining_hours?:int,remaining_label?:string}|array{pending:false}
 */
function pfAdminDossierPending24h($dossier, $generatedDir = null, $connexionDir = null, $rootDir = null)
{
    $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $dossier));
    if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
        return ['pending' => false];
    }
    $tz = new DateTimeZone('Africa/Kinshasa');
    $now = new DateTime('now', $tz);
    $rootDir = $rootDir ?: dirname(__DIR__);
    $generatedDir = $generatedDir ?: ($rootDir . '/generated');
    $index = loadHubDossierIndex($generatedDir, $connexionDir, $rootDir);
    $row = isset($index[$dossier]) && is_array($index[$dossier]) ? $index[$dossier] : null;
    if (!$row) {
        /* Fallback méta directe */
        foreach (resolveGeneratedDirs($generatedDir, $rootDir) as $gen) {
            $mp = $gen . '/meta_' . $dossier . '.json';
            if (!is_file($mp)) {
                continue;
            }
            $meta = json_decode((string) @file_get_contents($mp), true);
            if (!is_array($meta)) {
                continue;
            }
            $row = [
                'submitted_at' => (string) ($meta['submitted_at'] ?? ''),
                'date_soumission' => (string) ($meta['date_soumission'] ?? ''),
                'heure_soumission' => (string) ($meta['heure_soumission'] ?? ''),
            ];
            break;
        }
    }
    if (!$row) {
        return ['pending' => false];
    }
    $hold = pfDossierPending24hFromRow($row, $now, $tz);
    if ($hold === null) {
        return ['pending' => false];
    }
    $h = (int) ($hold['remaining_hours'] ?? 0);
    $label = (string) ($hold['remaining_label'] ?? ($h . ' heure(s)'));
    return [
        'pending' => true,
        'remaining_seconds' => (int) ($hold['remaining_seconds'] ?? 0),
        'remaining_hours' => $h,
        'remaining_label' => $label,
        'message' => 'Ce dossier est en cours de traitement. Veuillez réessayer après 24 h.'
            . ' Il reste encore ' . $label . ' avant qu’il puisse être ouvert.',
    ];
}

/**
 * Stats hub complètes (rappels + étudiants).
 */
function computeHubFullStats($generatedDir, DateTime $now = null, $connexionDir = null, $rootDir = null)
{
    // Student stats already merges multi-dir rappels
    return computeHubStudentStats($generatedDir, $now, $connexionDir, $rootDir);
}

/**
 * Cherche le fichier photo d’un dossier (mêmes priorités que api/photo-dossier.php).
 */
function findDossierPhotoPath($dossier, $rootDir = null, $uploadsDir = null, $generatedDir = null, $connexionDir = null)
{
    $dossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $dossier));
    if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
        return null;
    }
    $root = $rootDir ? rtrim(str_replace('\\', '/', (string) $rootDir), '/') : dirname(__DIR__);
    $uploads = $uploadsDir
        ? rtrim(str_replace('\\', '/', (string) $uploadsDir), '/')
        : ($root . '/uploads');
    $generated = $generatedDir
        ? rtrim(str_replace('\\', '/', (string) $generatedDir), '/')
        : ($root . '/generated');
    $connexion = $connexionDir
        ? rtrim(str_replace('\\', '/', (string) $connexionDir), '/')
        : ($root . '/connexion');

    $findNamed = static function ($dir) use ($dossier) {
        if ($dir === '' || !is_dir($dir)) {
            return null;
        }
        foreach (['jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG'] as $ext) {
            $path = $dir . '/' . $dossier . '.' . $ext;
            if (is_file($path)) {
                return $path;
            }
        }
        foreach (@scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (!preg_match('/\.(jpe?g|png)$/i', $entry)) {
                continue;
            }
            if (stripos($entry, $dossier) === false) {
                continue;
            }
            return $dir . '/' . $entry;
        }
        return null;
    };

    $p = $findNamed($generated . '/photos');
    if ($p) {
        return $p;
    }
    if (is_file(__DIR__ . '/CandidatureArchive.php')) {
        require_once __DIR__ . '/CandidatureArchive.php';
        if (function_exists('findCandidatureFolder') && function_exists('findCandidaturePhotoPath')) {
            $folder = findCandidatureFolder($root, $dossier);
            if ($folder) {
                $photoPath = findCandidaturePhotoPath($folder, $dossier);
                if ($photoPath && is_file($photoPath)) {
                    return $photoPath;
                }
            }
        }
    }
    $p = $findNamed($connexion . '/' . $dossier);
    if ($p) {
        return $p;
    }
    return $findNamed($uploads);
}

/**
 * Norme photo passeport : ratio ≈ 35×45 (portrait), sans exigence de résolution.
 * @return array{ok:bool,reason:string,width:int,height:int,ratio:float|null,path:?string}
 */
function assessPassportPhotoCompliance($photoPath)
{
    $target = 35 / 45; // ≈ 0.7778
    $minRatio = $target * 0.88; // ~0.68
    $maxRatio = $target * 1.14; // ~0.89

    if ($photoPath === null || $photoPath === '' || !is_file($photoPath)) {
        return [
            'ok' => false,
            'reason' => 'Photo manquante',
            'width' => 0,
            'height' => 0,
            'ratio' => null,
            'path' => null,
        ];
    }
    $info = @getimagesize($photoPath);
    if (!is_array($info) || empty($info[0]) || empty($info[1])) {
        return [
            'ok' => false,
            'reason' => 'Photo illisible',
            'width' => 0,
            'height' => 0,
            'ratio' => null,
            'path' => $photoPath,
        ];
    }
    $w = (int) $info[0];
    $h = (int) $info[1];
    if ($w < 1 || $h < 1) {
        return [
            'ok' => false,
            'reason' => 'Dimensions invalides',
            'width' => $w,
            'height' => $h,
            'ratio' => null,
            'path' => $photoPath,
        ];
    }
    $ratio = $w / $h;
    if ($w > $h) {
        return [
            'ok' => false,
            'reason' => 'Format paysage (attendu : portrait passeport)',
            'width' => $w,
            'height' => $h,
            'ratio' => round($ratio, 3),
            'path' => $photoPath,
        ];
    }
    if ($ratio < $minRatio || $ratio > $maxRatio) {
        return [
            'ok' => false,
            'reason' => 'Ratio hors norme passeport 35×45',
            'width' => $w,
            'height' => $h,
            'ratio' => round($ratio, 3),
            'path' => $photoPath,
        ];
    }
    return [
        'ok' => true,
        'reason' => 'Conforme',
        'width' => $w,
        'height' => $h,
        'ratio' => round($ratio, 3),
        'path' => $photoPath,
    ];
}
