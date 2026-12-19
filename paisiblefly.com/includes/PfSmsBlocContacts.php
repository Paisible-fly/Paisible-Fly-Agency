<?php
/**
 * SMS Infobip — catalogue Service → Bloc + normalisation contacts.
 */
class PfSmsBlocContacts
{
    /** @return array<int,array{id:string,label:string,icon:string,blocs:array<int,array{id:string,tag:string,label:string,hint:string}>}> */
    public static function catalog(): array
    {
        return [
            [
                'id' => 'bourses',
                'label' => 'Bourses d’études',
                'icon' => 'fa-graduation-cap',
                'blocs' => [
                    ['id' => 'tous', 'tag' => 'BLOC 01', 'label' => 'Tous les dossiers', 'hint' => 'Candidatures reçues'],
                    ['id' => 'approuves', 'tag' => 'BLOC 02', 'label' => 'Approuvés', 'hint' => 'Déjà connectés'],
                    ['id' => 'payes', 'tag' => 'BLOC 03', 'label' => 'Dossiers Payé', 'hint' => 'Frais confirmés'],
                    ['id' => 'refuses', 'tag' => 'BLOC 04', 'label' => 'Rappel Refusé', 'hint' => 'Retards / échecs rappel'],
                    ['id' => 'nonconnectes', 'tag' => 'BLOC 05', 'label' => 'Non Connecter', 'hint' => 'Approuvés non connectés'],
                    ['id' => 'rappels', 'tag' => 'BLOC 06', 'label' => 'Rappels', 'hint' => 'File de rappels'],
                    ['id' => 'bloques', 'tag' => 'BLOC 07', 'label' => 'Comptes Bloqué', 'hint' => 'Chrono écoulé'],
                    ['id' => 'photos', 'tag' => 'BLOC 08', 'label' => 'Photos non conformes', 'hint' => 'Photo hors norme'],
                    ['id' => 'attente24h', 'tag' => 'BLOC 10', 'label' => 'Attente 24H', 'hint' => 'Ouverture différée'],
                    ['id' => 'mails_invalides', 'tag' => 'BLOC 11', 'label' => 'Envoi refusé', 'hint' => 'E-mails injoignables'],
                ],
            ],
            [
                'id' => 'passeport',
                'label' => 'Passeport',
                'icon' => 'fa-passport',
                'blocs' => [
                    ['id' => 'formulaire', 'tag' => 'BLOC 1', 'label' => 'Formulaire Passeport', 'hint' => 'Dossiers en cours'],
                    ['id' => 'non_paye', 'tag' => 'BLOC 2', 'label' => 'Dossier non payé', 'hint' => 'En attente de règlement'],
                    ['id' => 'bank', 'tag' => 'BLOC 3', 'label' => 'Paiement Bank BCDC', 'hint' => 'Payés banque'],
                    ['id' => 'termine_paye', 'tag' => 'BLOC 4', 'label' => 'Terminés', 'hint' => 'Statut terminé / envoyé'],
                ],
            ],
            [
                'id' => 'nif',
                'label' => 'NIF',
                'icon' => 'fa-id-card',
                'blocs' => [
                    ['id' => 'nif', 'tag' => 'BLOC 1', 'label' => 'Demande NIF', 'hint' => 'Sans NIF publié'],
                    ['id' => 'paye', 'tag' => 'BLOC 3', 'label' => 'NIF en cours', 'hint' => 'Traitement en cours'],
                    ['id' => 'nif_dispo', 'tag' => 'BLOC 5', 'label' => 'NIF disponible', 'hint' => 'Numéro déjà publié'],
                ],
            ],
            [
                'id' => 'rdv',
                'label' => 'RDV',
                'icon' => 'fa-calendar-check',
                'blocs' => [
                    ['id' => 'nouveaux', 'tag' => 'BLOC 1', 'label' => 'Nouveaux', 'hint' => 'Moins de 24 h'],
                    ['id' => 'aujourdhui', 'tag' => 'BLOC 2', 'label' => 'Aujourd’hui', 'hint' => 'RDV du jour'],
                    ['id' => 'prochains', 'tag' => 'BLOC 3', 'label' => 'Prochains', 'hint' => 'À venir'],
                    ['id' => 'annulation', 'tag' => 'BLOC 4', 'label' => 'Annulation', 'hint' => 'Annulés'],
                    ['id' => 'valides', 'tag' => 'BLOC 5', 'label' => 'Validés', 'hint' => 'Présentés / validés'],
                    ['id' => 'rappels', 'tag' => 'BLOC 6', 'label' => 'Non respectés', 'hint' => 'Passés sans validation'],
                ],
            ],
        ];
    }

    public static function serviceLabel(string $serviceId): string
    {
        foreach (self::catalog() as $svc) {
            if ($svc['id'] === $serviceId) {
                return (string) $svc['label'];
            }
        }
        return $serviceId;
    }

    public static function blocLabel(string $serviceId, string $blocId): string
    {
        foreach (self::catalog() as $svc) {
            if ($svc['id'] !== $serviceId) {
                continue;
            }
            foreach ($svc['blocs'] as $b) {
                if ($b['id'] === $blocId) {
                    return (string) $b['tag'] . ' · ' . (string) $b['label'];
                }
            }
        }
        return $blocId;
    }

    /**
     * @param array<int,mixed> $rows
     * @return array<int,array{code:string,nom:string,telephone:string}>
     */
    public static function fromRows(array $rows, $cfg = null, bool $enrichMissingPhone = true): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $c = self::normalizeRow($row);
            if ($c === null) {
                continue;
            }
            $key = $c['code'] !== '' ? $c['code'] : preg_replace('/\D/', '', $c['telephone']);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $c;
        }

        if ($enrichMissingPhone && $out) {
            if (!class_exists('PfDossierContact', false) && is_file(__DIR__ . '/PfDossierContact.php')) {
                require_once __DIR__ . '/PfDossierContact.php';
            }
            if (class_exists('PfDossierContact', false)) {
                foreach ($out as $i => $c) {
                    if ($c['telephone'] !== '') {
                        continue;
                    }
                    if ($c['code'] === '' || !PfDossierContact::isValidCode($c['code'])) {
                        continue;
                    }
                    try {
                        $hit = PfDossierContact::lookup($c['code'], $cfg);
                        if (!empty($hit['found'])) {
                            if ($c['nom'] === '' && !empty($hit['nom'])) {
                                $out[$i]['nom'] = (string) $hit['nom'];
                            }
                            if (!empty($hit['telephone'])) {
                                $out[$i]['telephone'] = PfDossierContact::cleanPhone((string) $hit['telephone']);
                            }
                        }
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
            }
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $row
     * @return array{code:string,nom:string,telephone:string}|null
     */
    public static function normalizeRow(array $row): ?array
    {
        $code = strtoupper(trim((string) ($row['code'] ?? $row['dossier'] ?? '')));
        $code = preg_replace('/\s+/', '', $code) ?? $code;

        $nom = trim((string) ($row['nom_complet'] ?? ''));
        if ($nom === '' || $nom === '—') {
            $nom = trim(implode(' ', array_filter([
                (string) ($row['prenom'] ?? ''),
                (string) ($row['nom'] ?? ''),
                (string) ($row['postnom'] ?? ''),
            ])));
        }
        if ($nom === '' || $nom === '—') {
            $nom = trim((string) ($row['name'] ?? $row['client'] ?? ''));
        }

        $tel = trim((string) ($row['telephone'] ?? $row['tel'] ?? $row['phone'] ?? ''));
        if ($tel === '' && !empty($row['dial'])) {
            $tel = trim((string) $row['dial'] . (string) ($row['telephone'] ?? ''));
        }
        if (class_exists('PfDossierContact', false)) {
            $tel = PfDossierContact::cleanPhone($tel);
        } else {
            $tel = preg_replace('/[^\d+]/', '', $tel) ?? '';
        }

        if ($code === '' && $tel === '') {
            return null;
        }

        return [
            'code' => $code,
            'nom' => $nom,
            'telephone' => $tel,
        ];
    }

    /**
     * Mappe un id de bloc bourse vers la clé *_list de hub_stats.
     */
    public static function hubListKey(string $blocId): string
    {
        $map = [
            'tous' => 'tous_dossiers_list',
            'approuves' => 'approuves_list',
            'payes' => 'payes_list',
            'refuses' => 'refuses_list',
            'nonconnectes' => 'nonconnectes_list',
            'rappels' => 'rappels_list',
            'bloques' => 'bloques_list',
            'photos' => 'photos_bad_list',
            'attente24h' => 'attente_24h_list',
            'mails_invalides' => 'mails_invalides_list',
        ];
        return $map[$blocId] ?? '';
    }

    public static function hubCountKey(string $blocId): string
    {
        $map = [
            'tous' => 'tous_dossiers',
            'approuves' => 'approuves',
            'payes' => 'payes',
            'refuses' => 'refuses',
            'nonconnectes' => 'nonconnectes',
            'rappels' => 'rappels',
            'bloques' => 'bloques',
            'photos' => 'photos_bad',
            'attente24h' => 'attente_24h',
            'mails_invalides' => 'mails_invalides',
        ];
        return $map[$blocId] ?? '';
    }

    /** Clé téléphone normalisée (dédoublonnage strict, ex. +243 / 0…). */
    public static function phoneKey(string $tel): string
    {
        $digits = preg_replace('/\D/', '', $tel) ?? '';
        if ($digits === '') {
            return '';
        }
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }
        /* Mobile RDC local → international */
        if (preg_match('/^0([89]\d{8})$/', $digits, $m)) {
            $digits = '243' . $m[1];
        } elseif (preg_match('/^[89]\d{8}$/', $digits)) {
            $digits = '243' . $digits;
        }
        return $digits;
    }

    /**
     * Agrège nom + téléphone depuis tous les formulaires (sans doublon de numéro).
     * Sources : bourses, visa/voyage, NIF, passeports, RDV, utilisateurs espace.
     *
     * @return array{success:bool,contacts:array<int,array{nom:string,telephone:string,code:string,source:string}>,total:int,duplicates_removed:int,message?:string}
     */
    public static function collectDirectory($cfg = null): array
    {
        @set_time_limit(180);
        $root = dirname(__DIR__);
        if (is_array($cfg) && !empty($cfg['paths']['root'])) {
            $root = (string) $cfg['paths']['root'];
        }
        if (!class_exists('PfDossierContact', false) && is_file(__DIR__ . '/PfDossierContact.php')) {
            require_once __DIR__ . '/PfDossierContact.php';
        }

        /** @var array<string,array{nom:string,telephone:string,code:string,source:string}> $byPhone */
        $byPhone = [];
        $dupes = 0;

        $push = static function (string $nom, string $tel, string $code = '', string $source = '') use (&$byPhone, &$dupes): void {
            if (class_exists('PfDossierContact', false)) {
                $tel = PfDossierContact::cleanPhone($tel);
            } else {
                $tel = preg_replace('/[^\d+]/', '', $tel) ?? '';
            }
            $key = self::phoneKey($tel);
            if ($key === '' || strlen($key) < 8) {
                return;
            }
            /* Affichage normalisé */
            $display = (strpos($tel, '+') === 0) ? $tel : ('+' . $key);
            if (strpos($key, '243') === 0 && strpos($display, '+') !== 0) {
                $display = '+' . $key;
            }
            $nom = trim($nom);
            if ($nom === '' || $nom === '—') {
                $nom = 'Sans nom';
            }
            $code = strtoupper(trim(preg_replace('/\s+/', '', $code) ?? $code));
            if (isset($byPhone[$key])) {
                $dupes++;
                $cur = $byPhone[$key];
                if (($cur['nom'] === '' || $cur['nom'] === 'Sans nom') && $nom !== 'Sans nom') {
                    $byPhone[$key]['nom'] = $nom;
                }
                if ($cur['code'] === '' && $code !== '') {
                    $byPhone[$key]['code'] = $code;
                }
                return;
            }
            $byPhone[$key] = [
                'nom' => $nom,
                'telephone' => $display,
                'code' => $code,
                'source' => $source,
            ];
        };

        /* ——— Bourses : tous blocs + fichiers meta/connexion ——— */
        $bourseRows = [];
        $hub = null;
        $appendBourse = static function (array $row) use (&$bourseRows): void {
            $bourseRows[] = $row;
        };
        if (function_exists('pf_admin_build_hub_stats')) {
            try {
                $hub = pf_admin_build_hub_stats(is_array($cfg) ? $cfg : null);
                $listKeys = [
                    'tous_dossiers_list', 'messages_list', 'nouvelles_candidatures_list',
                    'approuves_list', 'payes_list', 'nonconnectes_list', 'rappels_list',
                    'refuses_list', 'bloques_list', 'attente_24h_list',
                    'photos_bad_list', 'mails_invalides_list',
                ];
                foreach ($listKeys as $lk) {
                    $chunk = is_array($hub[$lk] ?? null) ? $hub[$lk] : [];
                    foreach ($chunk as $row) {
                        if (is_array($row)) {
                            $appendBourse($row);
                        }
                    }
                }
            } catch (Throwable $e) {
                /* ignore */
            }
        }
        $generatedDirs = [$root . '/generated'];
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $generatedDirs[] = (string) $cfg['paths']['generated'];
        }
        $generatedDirs = array_unique($generatedDirs);
        foreach ($generatedDirs as $generated) {
            if (!is_dir($generated)) {
                continue;
            }
            foreach (array_merge(
                glob($generated . '/meta_B-*.json') ?: [],
                glob($generated . '/meta_b-*.json') ?: [],
                glob($generated . '/meta_T-*.json') ?: [],
                glob($generated . '/meta_t-*.json') ?: []
            ) as $mf) {
                $raw = json_decode((string) @file_get_contents($mf), true);
                if (!is_array($raw)) {
                    continue;
                }
                $code = '';
                if (preg_match('/meta_((?:B|T)-\d{3}-\d{3})\.json$/i', basename($mf), $m)) {
                    $code = strtoupper($m[1]);
                } else {
                    $code = strtoupper((string) ($raw['dossier_number'] ?? $raw['dossier'] ?? ''));
                }
                $appendBourse([
                    'code' => $code,
                    'dossier' => $code,
                    'nom_complet' => (string) ($raw['nom_complet'] ?? ''),
                    'prenom' => (string) ($raw['prenom'] ?? ''),
                    'nom' => (string) ($raw['nom'] ?? ''),
                    'postnom' => (string) ($raw['postnom'] ?? ''),
                    'telephone' => (string) ($raw['telephone'] ?? $raw['tel'] ?? $raw['phone'] ?? ''),
                ]);
            }
        }
        $connexionDirs = [$root . '/connexion'];
        if (is_array($cfg) && !empty($cfg['paths']['connexion'])) {
            $connexionDirs[] = (string) $cfg['paths']['connexion'];
        }
        foreach (array_unique($connexionDirs) as $connexion) {
            if (!is_dir($connexion)) {
                continue;
            }
            foreach (array_merge(
                glob($connexion . '/B-*/data.json') ?: [],
                glob($connexion . '/T-*/data.json') ?: []
            ) as $df) {
                $raw = json_decode((string) @file_get_contents($df), true);
                if (!is_array($raw)) {
                    continue;
                }
                $code = strtoupper(basename(dirname($df)));
                $appendBourse([
                    'code' => $code,
                    'dossier' => $code,
                    'nom_complet' => (string) ($raw['nom_complet'] ?? ''),
                    'prenom' => (string) ($raw['prenom'] ?? ''),
                    'nom' => (string) ($raw['nom'] ?? ''),
                    'postnom' => (string) ($raw['postnom'] ?? ''),
                    'telephone' => (string) ($raw['telephone'] ?? $raw['tel'] ?? $raw['phone'] ?? ''),
                ]);
            }
        }
        /* Priorité aux lignes qui ont déjà un téléphone */
        usort($bourseRows, static function ($a, $b): int {
            $ta = trim((string) ($a['telephone'] ?? $a['tel'] ?? $a['phone'] ?? ''));
            $tb = trim((string) ($b['telephone'] ?? $b['tel'] ?? $b['phone'] ?? ''));
            return ($tb !== '' ? 1 : 0) - ($ta !== '' ? 1 : 0);
        });
        $bourseContacts = self::fromRows($bourseRows, is_array($cfg) ? $cfg : null, true);
        foreach ($bourseContacts as $c) {
            if (($c['telephone'] ?? '') === '') {
                continue;
            }
            $push((string) ($c['nom'] ?? ''), (string) $c['telephone'], (string) ($c['code'] ?? ''), 'Bourse');
        }

        /* ——— NIF ——— */
        $nifLib = $root . '/includes/PfNifStore.php';
        if (is_file($nifLib)) {
            require_once $nifLib;
            if (class_exists('PfNifStore', false) && method_exists('PfNifStore', 'listRecent')) {
                try {
                    foreach (PfNifStore::listRecent(800) as $r) {
                        if (!is_array($r)) {
                            continue;
                        }
                        $nom = trim((string) ($r['nom_complet'] ?? ''));
                        if ($nom === '' || $nom === '—') {
                            $nom = trim(implode(' ', array_filter([
                                (string) ($r['prenom'] ?? ''),
                                (string) ($r['nom'] ?? ''),
                                (string) ($r['postnom'] ?? ''),
                            ])));
                        }
                        $push($nom, (string) ($r['telephone'] ?? ''), (string) ($r['code'] ?? ''), 'NIF');
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }

        /* ——— Passeports (basic / standard / premium) ——— */
        $ppLib = $root . '/includes/PfPasseportForms.php';
        if (is_file($ppLib)) {
            require_once $ppLib;
            if (class_exists('PfPasseportForms', false) && method_exists('PfPasseportForms', 'listRecent')) {
                try {
                    foreach (PfPasseportForms::listRecent(500) as $r) {
                        if (!is_array($r)) {
                            continue;
                        }
                        $plan = strtoupper((string) ($r['plan'] ?? ''));
                        $src = 'Passeport';
                        if ($plan === 'PB' || stripos((string) ($r['code'] ?? ''), 'PB-') === 0) {
                            $src = 'Passeport Basic';
                        } elseif ($plan === 'PS' || stripos((string) ($r['code'] ?? ''), 'PS-') === 0) {
                            $src = 'Passeport Standard';
                        } elseif ($plan === 'PP' || stripos((string) ($r['code'] ?? ''), 'PP-') === 0) {
                            $src = 'Passeport Premium';
                        }
                        $push(
                            (string) ($r['nom_complet'] ?? ''),
                            (string) ($r['telephone'] ?? ''),
                            (string) ($r['code'] ?? ''),
                            $src
                        );
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }

        /* ——— Visa / réservez-voyage (store) ——— */
        $vLib = $root . '/includes/PfVoyageStore.php';
        if (is_file($vLib)) {
            require_once $vLib;
            if (class_exists('PfVoyageStore', false) && method_exists('PfVoyageStore', 'listAll')) {
                try {
                    foreach (PfVoyageStore::listAll() as $r) {
                        if (!is_array($r)) {
                            continue;
                        }
                        $push(
                            (string) ($r['nom'] ?? $r['nom_complet'] ?? ''),
                            (string) ($r['telephone'] ?? ''),
                            (string) ($r['code'] ?? ''),
                            'Visa / Voyage'
                        );
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }

        /* ——— Réservations voyage (JSON) ——— */
        $vresDir = $root . '/generated/voyage-reservations';
        if (is_dir($vresDir)) {
            foreach (glob($vresDir . '/V-*.json') ?: [] as $f) {
                if (substr(strtoupper(basename($f, '.json')), -9) === '-MESSAGES') {
                    continue;
                }
                $raw = json_decode((string) @file_get_contents($f), true);
                if (!is_array($raw)) {
                    continue;
                }
                $nom = trim((string) ($raw['nom_complet'] ?? $raw['nom'] ?? ''));
                if ($nom === '') {
                    $nom = trim(implode(' ', array_filter([
                        (string) ($raw['prenom'] ?? ''),
                        (string) ($raw['nom'] ?? ''),
                        (string) ($raw['postnom'] ?? ''),
                    ])));
                }
                $tel = (string) ($raw['telephone'] ?? '');
                if ($tel === '' && !empty($raw['dial'])) {
                    $tel = (string) $raw['dial'] . (string) ($raw['telephone_local'] ?? '');
                }
                $push($nom, $tel, (string) ($raw['code'] ?? basename($f, '.json')), 'Réservez voyage');
            }
        }

        /* ——— RDV ——— */
        $idx = $root . '/appointments/_codes_index.json';
        if (is_file($idx)) {
            $map = json_decode((string) @file_get_contents($idx), true);
            if (is_array($map)) {
                foreach ($map as $code => $file) {
                    $path = $root . '/appointments/' . ltrim((string) $file, '/\\');
                    $row = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
                    if (!is_array($row)) {
                        continue;
                    }
                    $push(
                        (string) ($row['nom'] ?? $row['nom_complet'] ?? ''),
                        (string) ($row['telephone'] ?? ''),
                        strtoupper((string) $code),
                        'Rendez-vous'
                    );
                }
            }
        } elseif (function_exists('pf_admin_build_rdv_stats')) {
            try {
                $rdv = pf_admin_build_rdv_stats();
                foreach (['nouveaux', 'aujourdhui', 'prochains', 'annulation', 'valides', 'rappels'] as $k) {
                    $list = is_array($rdv[$k] ?? null) ? $rdv[$k] : [];
                    foreach ($list as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        $c = self::normalizeRow($row);
                        if ($c === null || $c['telephone'] === '') {
                            continue;
                        }
                        $push($c['nom'], $c['telephone'], $c['code'], 'Rendez-vous');
                    }
                }
            } catch (Throwable $e) {
                /* ignore */
            }
        }

        /* ——— Utilisateurs (espace) ——— */
        $euLib = $root . '/includes/PfEspaceUsers.php';
        if (is_file($euLib)) {
            require_once $euLib;
            if (class_exists('PfEspaceUsers', false) && method_exists('PfEspaceUsers', 'db')) {
                try {
                    $st = PfEspaceUsers::db()->query(
                        'SELECT nom, telephone FROM pf_espace_users WHERE telephone IS NOT NULL AND telephone != \'\''
                    );
                    $rows = $st ? $st->fetchAll() : [];
                    foreach ($rows as $r) {
                        if (!is_array($r)) {
                            continue;
                        }
                        $push((string) ($r['nom'] ?? ''), (string) ($r['telephone'] ?? ''), '', 'Utilisateur');
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }

        /* ——— Bourse : dossiers radiés / bloc Supprimés ——— */
        $deletedRows = [];
        $adelLib = $root . '/includes/PfAccountDelete.php';
        if (is_file($adelLib)) {
            require_once $adelLib;
            if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'listDeleted')) {
                try {
                    foreach (PfAccountDelete::listDeleted(is_array($cfg) ? $cfg : null) as $del) {
                        if (!is_array($del)) {
                            continue;
                        }
                        $deletedRows[] = [
                            'code' => (string) ($del['dossier'] ?? ''),
                            'dossier' => (string) ($del['dossier'] ?? ''),
                            'nom_complet' => (string) ($del['nom_complet'] ?? ''),
                            'telephone' => (string) ($del['telephone'] ?? $del['tel'] ?? $del['phone'] ?? ''),
                            'email' => (string) ($del['email'] ?? ''),
                        ];
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }
        if (is_array($hub)) {
            try {
                $sup = is_array($hub['supprimes_list'] ?? null) ? $hub['supprimes_list'] : [];
                foreach ($sup as $row) {
                    if (is_array($row)) {
                        $deletedRows[] = $row;
                    }
                }
                $tous = is_array($hub['tous_dossiers_list'] ?? null) ? $hub['tous_dossiers_list'] : [];
                foreach ($tous as $row) {
                    if (is_array($row) && !empty($row['is_deleted'])) {
                        $deletedRows[] = $row;
                    }
                }
            } catch (Throwable $e) {
                /* ignore */
            }
        }
        usort($deletedRows, static function ($a, $b): int {
            $ta = trim((string) ($a['telephone'] ?? $a['tel'] ?? ''));
            $tb = trim((string) ($b['telephone'] ?? $b['tel'] ?? ''));
            return ($tb !== '' ? 1 : 0) - ($ta !== '' ? 1 : 0);
        });
        $deletedContacts = self::fromRows($deletedRows, is_array($cfg) ? $cfg : null, true);
        foreach ($deletedContacts as $c) {
            if (($c['telephone'] ?? '') === '') {
                continue;
            }
            $push((string) ($c['nom'] ?? ''), (string) $c['telephone'], (string) ($c['code'] ?? ''), 'Bourse · Supprimé');
        }

        /* ——— Contacts importés / manuels persistés ——— */
        $store = self::loadStore($cfg);
        foreach ($store['contacts'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $push(
                (string) ($row['nom'] ?? ''),
                (string) ($row['telephone'] ?? ''),
                (string) ($row['code'] ?? ''),
                (string) ($row['source'] ?? 'Import')
            );
        }

        /* Exclusions (supprimés de la liste) */
        $removed = [];
        foreach ($store['removed'] as $rk) {
            $rk = self::phoneKey((string) $rk);
            if ($rk !== '') {
                $removed[$rk] = true;
            }
        }
        if ($removed) {
            foreach (array_keys($byPhone) as $pk) {
                if (isset($removed[$pk])) {
                    unset($byPhone[$pk]);
                }
            }
        }

        $contacts = array_values($byPhone);
        usort($contacts, static function ($a, $b): int {
            return strcasecmp((string) ($a['nom'] ?? ''), (string) ($b['nom'] ?? ''));
        });

        return [
            'success' => true,
            'contacts' => $contacts,
            'total' => count($contacts),
            'duplicates_removed' => $dupes,
            'stored' => count($store['contacts']),
            'message' => count($contacts) . ' contact(s) unique(s) — doublons exclus de la liste',
        ];
    }

    /** @return string */
    public static function storePath($cfg = null): string
    {
        $root = dirname(__DIR__);
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            return rtrim((string) $cfg['paths']['generated'], '/\\') . '/sms-pub-contacts.json';
        }
        if (is_array($cfg) && !empty($cfg['paths']['root'])) {
            $root = (string) $cfg['paths']['root'];
        }
        return $root . '/generated/sms-pub-contacts.json';
    }

    /**
     * @return array{contacts:array<int,array{nom:string,telephone:string,code:string,source:string,added_at?:string}>,removed:array<int,string>}
     */
    public static function loadStore($cfg = null): array
    {
        $path = self::storePath($cfg);
        $empty = ['contacts' => [], 'removed' => []];
        if (!is_file($path)) {
            return $empty;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return $empty;
        }
        $contacts = is_array($raw['contacts'] ?? null) ? $raw['contacts'] : [];
        $removed = is_array($raw['removed'] ?? null) ? $raw['removed'] : [];
        return [
            'contacts' => array_values(array_filter($contacts, 'is_array')),
            'removed' => array_values(array_map('strval', $removed)),
        ];
    }

    /**
     * @param array{contacts?:array,removed?:array} $store
     */
    public static function saveStore(array $store, $cfg = null): bool
    {
        $path = self::storePath($cfg);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $payload = [
            'contacts' => array_values(is_array($store['contacts'] ?? null) ? $store['contacts'] : []),
            'removed' => array_values(is_array($store['removed'] ?? null) ? $store['removed'] : []),
            'updated_at' => date('c'),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            return false;
        }
        return @file_put_contents($path, $json, LOCK_EX) !== false;
    }

    /**
     * Ajoute des contacts persistés (import / manuel). Doublons fusionnés.
     *
     * @param array<int,array{nom?:string,telephone?:string,code?:string,source?:string}> $rows
     * @return array{success:bool,added:int,skipped:int,total_stored:int,message:string}
     */
    public static function addStoredContacts(array $rows, $cfg = null): array
    {
        if (!class_exists('PfDossierContact', false) && is_file(__DIR__ . '/PfDossierContact.php')) {
            require_once __DIR__ . '/PfDossierContact.php';
        }
        $store = self::loadStore($cfg);
        $byPhone = [];
        foreach ($store['contacts'] as $c) {
            if (!is_array($c)) {
                continue;
            }
            $k = self::phoneKey((string) ($c['telephone'] ?? ''));
            if ($k !== '') {
                $byPhone[$k] = $c;
            }
        }
        $removedMap = [];
        foreach ($store['removed'] as $rk) {
            $k = self::phoneKey((string) $rk);
            if ($k !== '') {
                $removedMap[$k] = true;
            }
        }

        $added = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $tel = class_exists('PfDossierContact', false)
                ? PfDossierContact::cleanPhone((string) ($row['telephone'] ?? ''))
                : (preg_replace('/[^\d+]/', '', (string) ($row['telephone'] ?? '')) ?? '');
            $key = self::phoneKey($tel);
            if ($key === '' || strlen($key) < 8) {
                continue;
            }
            $nom = trim((string) ($row['nom'] ?? ''));
            if ($nom === '') {
                $nom = 'Sans nom';
            }
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            $source = trim((string) ($row['source'] ?? 'Import'));
            if ($source === '') {
                $source = 'Import';
            }
            $display = (strpos($tel, '+') === 0) ? $tel : ('+' . $key);

            /* Réimporter = sortir de la liste des exclus */
            if (isset($removedMap[$key])) {
                unset($removedMap[$key]);
            }

            if (isset($byPhone[$key])) {
                $skipped++;
                if (($byPhone[$key]['nom'] ?? '') === 'Sans nom' && $nom !== 'Sans nom') {
                    $byPhone[$key]['nom'] = $nom;
                }
                continue;
            }
            $byPhone[$key] = [
                'nom' => $nom,
                'telephone' => $display,
                'code' => $code,
                'source' => $source,
                'added_at' => date('c'),
            ];
            $added++;
        }

        $store['contacts'] = array_values($byPhone);
        $store['removed'] = array_keys($removedMap);
        self::saveStore($store, $cfg);

        return [
            'success' => true,
            'added' => $added,
            'skipped' => $skipped,
            'total_stored' => count($store['contacts']),
            'message' => $added . ' contact(s) enregistré(s) de façon permanente',
        ];
    }

    /**
     * Capture un contact formulaire → SMS PUB (silencieux, sans exception).
     */
    public static function captureContact(
        string $nom,
        string $telephone,
        string $code = '',
        string $source = 'Formulaire',
        $cfg = null
    ): void {
        try {
            $telephone = trim($telephone);
            if ($telephone === '') {
                return;
            }
            self::addStoredContacts([[
                'nom' => trim($nom) !== '' ? trim($nom) : 'Sans nom',
                'telephone' => $telephone,
                'code' => strtoupper(trim($code)),
                'source' => $source !== '' ? $source : 'Formulaire',
            ]], $cfg);
        } catch (Throwable $e) {
            /* ne jamais bloquer un formulaire */
        }
    }

    /**
     * Retire un contact de la liste affichée (persisté).
     * @return array{success:bool,message:string}
     */
    public static function removeStoredContact(string $telephone, $cfg = null): array
    {
        $key = self::phoneKey($telephone);
        if ($key === '') {
            return ['success' => false, 'message' => 'Numéro invalide.'];
        }
        $store = self::loadStore($cfg);
        $kept = [];
        foreach ($store['contacts'] as $c) {
            if (!is_array($c)) {
                continue;
            }
            if (self::phoneKey((string) ($c['telephone'] ?? '')) === $key) {
                continue;
            }
            $kept[] = $c;
        }
        $store['contacts'] = $kept;
        $removed = [];
        foreach ($store['removed'] as $rk) {
            $k = self::phoneKey((string) $rk);
            if ($k !== '') {
                $removed[$k] = true;
            }
        }
        $removed[$key] = true;
        $store['removed'] = array_keys($removed);
        self::saveStore($store, $cfg);
        return [
            'success' => true,
            'message' => 'Contact retiré de la liste.',
        ];
    }
}
