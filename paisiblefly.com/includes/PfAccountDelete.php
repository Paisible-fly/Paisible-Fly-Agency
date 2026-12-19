<?php
/**
 * Suppression de compte étudiant (admin) + analyse des motifs + journal.
 */
class PfAccountDelete
{
    public static function generatedDir($cfg = null): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        } elseif (is_file($root . '/config/config.php')) {
            try {
                $c = require $root . '/config/config.php';
                if (is_array($c) && !empty($c['paths']['generated'])) {
                    $dir = (string) $c['paths']['generated'];
                }
            } catch (Throwable $e) {
                // défaut
            }
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function logPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/deleted-accounts.json';
    }

    /**
     * @return array<int,array>
     */
    public static function listDeleted($cfg = null): array
    {
        $path = self::logPath($cfg);
        if (!is_file($path)) {
            return [];
        }
        $prev = json_decode((string) @file_get_contents($path), true);
        return is_array($prev) ? $prev : [];
    }

    public static function deletedCount($cfg = null): int
    {
        return count(self::listDeleted($cfg));
    }

    /**
     * @return array<string,true> n° radiés indexés
     */
    public static function deletedSet($cfg = null): array
    {
        $set = [];
        foreach (self::listDeleted($cfg) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $d = self::normalizeDossier((string) ($row['dossier'] ?? ''));
            if ($d !== '') {
                $set[$d] = true;
            }
        }
        return $set;
    }

    /** Vrai si le n° figure dans le journal des comptes radiés. */
    public static function isDeleted(string $dossier, $cfg = null): bool
    {
        $dossier = self::normalizeDossier($dossier);
        if ($dossier === '') {
            return false;
        }
        return isset(self::deletedSet($cfg)[$dossier]);
    }

    /**
     * Traces actives encore présentes (ignore le journal radié).
     */
    public static function hasActiveTraces(string $dossier, $cfg = null): bool
    {
        $dossier = self::normalizeDossier($dossier);
        if ($dossier === '') {
            return false;
        }
        $root = (is_array($cfg) && !empty($cfg['paths']['root']))
            ? rtrim(str_replace('\\', '/', (string) $cfg['paths']['root']), '/')
            : rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
        $generated = self::generatedDir($cfg);
        $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
            ? rtrim(str_replace('\\', '/', (string) $cfg['paths']['connexion']), '/')
            : ($root . '/connexion');

        foreach ([
            $generated . '/meta_' . $dossier . '.json',
            $generated . '/rappels/' . $dossier . '.json',
            $root . '/generated/meta_' . $dossier . '.json',
            $root . '/generated/rappels/' . $dossier . '.json',
            $root . '/formulaire-bourse/generated/meta_' . $dossier . '.json',
            $root . '/formulaire-bourse/generated/rappels/' . $dossier . '.json',
        ] as $p) {
            if (is_file($p)) {
                return true;
            }
        }
        if (is_dir($connexion . '/' . $dossier)) {
            return true;
        }
        if (is_file(__DIR__ . '/CandidatureArchive.php')) {
            require_once __DIR__ . '/CandidatureArchive.php';
            if (function_exists('findAllCandidatureFolders')) {
                foreach (findAllCandidatureFolders($root, $dossier) as $folder) {
                    if (is_dir($folder)) {
                        return true;
                    }
                }
            } elseif (function_exists('findCandidatureFolder')) {
                $folder = findCandidatureFolder($root, $dossier);
                if ($folder && is_dir($folder)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Ré-efface toute trace active des dossiers déjà radiés (hub / cron / sync).
     */
    public static function scrubDeletedTraces($cfg = null): int
    {
        $n = 0;
        foreach (self::deletedSet($cfg) as $dossier => $_) {
            if (self::hasActiveTraces($dossier, $cfg)) {
                $n += self::purgeDossierFiles($dossier, $cfg);
            }
        }
        return $n;
    }

    /**
     * Présence réelle sur le serveur (meta, rappels, connexion ou archive active).
     */
    public static function existsOnServer(string $dossier, $cfg = null): bool
    {
        $dossier = self::normalizeDossier($dossier);
        if ($dossier === '') {
            return false;
        }
        if (self::isDeleted($dossier, $cfg)) {
            return false;
        }
        $root = (is_array($cfg) && !empty($cfg['paths']['root']))
            ? rtrim(str_replace('\\', '/', (string) $cfg['paths']['root']), '/')
            : rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
        $generated = self::generatedDir($cfg);
        $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
            ? rtrim(str_replace('\\', '/', (string) $cfg['paths']['connexion']), '/')
            : ($root . '/connexion');

        $paths = [
            $generated . '/meta_' . $dossier . '.json',
            $generated . '/rappels/' . $dossier . '.json',
            $root . '/generated/meta_' . $dossier . '.json',
            $root . '/generated/rappels/' . $dossier . '.json',
        ];
        foreach ($paths as $p) {
            if (is_file($p)) {
                return true;
            }
        }
        if (is_dir($connexion . '/' . $dossier)) {
            return true;
        }
        if (is_file(__DIR__ . '/CandidatureArchive.php')) {
            require_once __DIR__ . '/CandidatureArchive.php';
            if (function_exists('findCandidatureFolder')) {
                $folder = findCandidatureFolder($root, $dossier);
                if ($folder && is_dir($folder)) {
                    $base = basename($folder);
                    if (!function_exists('isDeletedArchiveEntry') || !isDeletedArchiveEntry($base)) {
                        if (strncmp($base, '_DELETED_', 9) !== 0) {
                            return true;
                        }
                    }
                }
            }
        }
        return false;
    }

    public static function normalizeDossier(string $dossier): string
    {
        $dossier = strtoupper(trim($dossier));
        $dossier = preg_replace('/\s+/', '', $dossier);
        if (preg_match('/^\d{6}$/', $dossier)) {
            $dossier = 'B-' . substr($dossier, 0, 3) . '-' . substr($dossier, 3, 3);
        }
        if (preg_match('/^B-?(\d{3})-?(\d{3})$/', $dossier, $m)) {
            return 'B-' . $m[1] . '-' . $m[2];
        }
        return '';
    }

    /**
     * @return array{ok:bool,message?:string,profil?:array,reasons?:array<int,string>}
     */
    public static function preview(string $dossier, $cfg = null): array
    {
        $dossier = self::normalizeDossier($dossier);
        if ($dossier === '') {
            return ['ok' => false, 'message' => 'Numéro de dossier invalide.'];
        }
        $root = (is_array($cfg) && !empty($cfg['paths']['root']))
            ? (string) $cfg['paths']['root']
            : dirname(__DIR__);
        $generated = self::generatedDir($cfg);
        $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
            ? (string) $cfg['paths']['connexion']
            : ($root . '/connexion');
        $uploads = (is_array($cfg) && !empty($cfg['paths']['uploads']))
            ? (string) $cfg['paths']['uploads']
            : ($root . '/uploads');

        $meta = [];
        $metaPath = $generated . '/meta_' . $dossier . '.json';
        if (is_file($metaPath)) {
            $meta = json_decode((string) @file_get_contents($metaPath), true) ?: [];
        }
        if (!$meta) {
            $alt = $root . '/generated/meta_' . $dossier . '.json';
            if (is_file($alt)) {
                $meta = json_decode((string) @file_get_contents($alt), true) ?: [];
                $metaPath = $alt;
            }
        }

        $profil = [
            'dossier' => $dossier,
            'nom_complet' => (string) ($meta['nom_complet'] ?? ''),
            'email' => strtolower(trim((string) ($meta['email'] ?? ''))),
            'telephone' => (string) ($meta['telephone'] ?? ''),
            'programme' => (string) ($meta['programme'] ?? ''),
            'filiere' => (string) ($meta['filiere'] ?? ''),
            'pourcentage' => isset($meta['pourcentage']) ? (int) preg_replace('/\D/', '', (string) $meta['pourcentage']) : null,
            'approuve' => !empty($meta['approuve']),
            'photo_url' => '/api/photo-dossier.php?dossier=' . rawurlencode($dossier) . '&t=' . time(),
            'exists' => false,
        ];

        $hubRow = [];
        /* Enrichir depuis archive / rappels */
        if (is_file(__DIR__ . '/ReminderStore.php')) {
            require_once __DIR__ . '/ReminderStore.php';
            if (function_exists('loadHubDossierIndex')) {
                $index = loadHubDossierIndex($generated, $connexion, $root);
                if (isset($index[$dossier]) && is_array($index[$dossier])) {
                    $hubRow = $index[$dossier];
                    $profil['exists'] = true;
                    foreach (['nom_complet', 'email', 'telephone', 'programme', 'filiere'] as $k) {
                        if ($profil[$k] === '' && !empty($hubRow[$k])) {
                            $profil[$k] = (string) $hubRow[$k];
                        }
                    }
                    if ($profil['pourcentage'] === null && isset($hubRow['pourcentage'])) {
                        $profil['pourcentage'] = (int) $hubRow['pourcentage'];
                    }
                    if (!empty($hubRow['approuve_flag'])) {
                        $profil['approuve'] = true;
                    }
                    if (isset($hubRow['_meta']) && is_array($hubRow['_meta'])) {
                        $meta = array_merge($hubRow['_meta'], is_array($meta) ? $meta : []);
                    }
                }
            }
        }

        if (!$profil['exists'] && (is_file($metaPath) || is_dir(rtrim(str_replace('\\', '/', $connexion), '/') . '/' . $dossier))) {
            $profil['exists'] = true;
        }

        if (self::isDeleted($dossier, $cfg)) {
            return [
                'ok' => false,
                'message' => 'Le dossier ' . $dossier . ' a été supprimé — il n’existe plus sur le serveur.',
            ];
        }

        if (!$profil['exists'] && !self::existsOnServer($dossier, $cfg)) {
            return ['ok' => false, 'message' => 'Aucun profil trouvé pour ' . $dossier . '.'];
        }

        if (!$profil['exists']) {
            return ['ok' => false, 'message' => 'Aucun profil trouvé pour ' . $dossier . '.'];
        }

        if ($profil['pourcentage'] !== null) {
            $profil['decision'] = ((int) $profil['pourcentage'] >= 50 || $profil['approuve'])
                ? 'Approuvée' : 'Refusée';
        } else {
            $profil['decision'] = $profil['approuve'] ? 'Approuvée' : '—';
        }

        $reasons = self::analyzeReasons($profil, is_array($meta) ? $meta : [], $hubRow);
        return [
            'ok' => true,
            'profil' => $profil,
            'reasons' => $reasons,
        ];
    }

    /**
     * @param array $profil
     * @param array $meta
     * @param array $hubRow
     * @return array<int,string>
     */
    public static function analyzeReasons(array $profil, array $meta, array $hubRow = []): array
    {
        $reasons = [];
        $mails = (isset($meta['mails']) && is_array($meta['mails'])) ? $meta['mails'] : [];
        $pct = $profil['pourcentage'];
        $approved = !empty($profil['approuve']) || ($pct !== null && (int) $pct >= 50);

        $loggedIn = !empty($hubRow['first_login_at'])
            || !empty($mails['first_login_at'])
            || !empty($mails['first_login_sent'])
            || !empty($hubRow['first_login_sent']);
        if (!$loggedIn) {
            $reasons[] = 'Aucune connexion à l’espace étudiant n’a été enregistrée depuis l’approbation / l’inscription.';
        }

        if ($pct !== null && (int) $pct < 50 && !$approved) {
            $reasons[] = 'Le score d’analyse du profil (' . (int) $pct . ' %) est inférieur au seuil d’admissibilité (50 %), ce qui correspond à une décision de refus.';
        }

        $paid = !empty($hubRow['frais_dossier_paye'])
            || !empty($meta['frais_dossier_paye'])
            || !empty($hubRow['paiement_at'])
            || (isset($meta['paiement']) && is_array($meta['paiement']) && !empty($meta['paiement']['status']));
        $payStatus = strtolower((string) ($hubRow['paiement_status'] ?? ''));
        if (in_array($payStatus, ['submitted', 'paid', 'ok', 'valide', 'validé'], true)) {
            $paid = true;
        }
        if ($approved && !$paid) {
            $reasons[] = 'Les frais de dossier (20 $) n’ont pas été réglés dans les délais impartis.';
        } elseif (!$paid && $pct !== null) {
            $reasons[] = 'Aucun paiement des frais de dossier n’a été constaté sur ce compte.';
        }

        $locked = !empty($hubRow['account_locked']) || !empty($mails['account_locked']);
        $chronoEnds = (string) ($hubRow['chrono_ends_at'] ?? ($mails['chrono_ends_at'] ?? ''));
        $chronoExpired = false;
        if ($chronoEnds !== '') {
            try {
                $chronoExpired = (new DateTime($chronoEnds))->getTimestamp() <= time();
            } catch (Throwable $e) {
                $chronoExpired = false;
            }
        }
        if ($locked || $chronoExpired) {
            $reasons[] = 'Le chronomètre de 72 h 30 a expiré (ou le compte a été verrouillé) sans finalisation des démarches au bureau / en ligne.';
        }

        if ($approved && $loggedIn && !$paid) {
            $reasons[] = 'Malgré une connexion au profil, les démarches obligatoires (paiement / présentation) n’ont pas été complétées.';
        }

        if (!$reasons) {
            $reasons[] = 'Le dossier ne respecte plus les conditions de maintien sur la liste des boursiers, suite à la revue de la gestion.';
        }

        return $reasons;
    }

    /**
     * @return array{ok:bool,message:string,mail_sent?:bool,deleted?:int,profil?:array,reasons?:array}
     */
    public static function deleteAndNotify(string $dossier, $cfg = null, array $options = []): array
    {
        $byStudent = !empty($options['by_student']);
        $preview = self::preview($dossier, $cfg);
        if (empty($preview['ok'])) {
            return ['ok' => false, 'message' => $preview['message'] ?? 'Profil introuvable.'];
        }
        $profil = $preview['profil'];
        $reasons = $byStudent
            ? [
                'Suppression demandée par le candidat depuis son espace profil.',
                'Profil et approbation déclassés de la liste des boursiers à sa demande.',
            ]
            : $preview['reasons'];
        if (!empty($options['reasons_override']) && is_array($options['reasons_override'])) {
            $override = [];
            foreach ($options['reasons_override'] as $r) {
                $r = trim((string) $r);
                if ($r !== '') {
                    $override[] = $r;
                }
            }
            if ($override) {
                $reasons = $override;
            }
        }
        $dossier = $profil['dossier'];
        $email = (string) ($profil['email'] ?? '');
        $nom = (string) ($profil['nom_complet'] ?? 'Candidat');
        $telDel = (string) ($profil['telephone'] ?? '');
        /* Conserver le n° pour SMS PUB même après radiation */
        if ($telDel !== '' && is_file(__DIR__ . '/PfSmsBlocContacts.php')) {
            require_once __DIR__ . '/PfSmsBlocContacts.php';
            if (class_exists('PfSmsBlocContacts', false)) {
                PfSmsBlocContacts::captureContact($nom, $telDel, $dossier, 'Bourse · Supprimé', $cfg);
            }
        }

        if ($byStudent) {
            $expectedEmail = strtolower(trim((string) ($options['email'] ?? '')));
            if ($expectedEmail === '' || !filter_var($expectedEmail, FILTER_VALIDATE_EMAIL)) {
                return ['ok' => false, 'message' => 'E-mail de session invalide.'];
            }
            if ($email !== '' && strcasecmp($email, $expectedEmail) !== 0) {
                return ['ok' => false, 'message' => 'E-mail ne correspond pas à ce dossier.'];
            }
            if ($email === '') {
                $email = $expectedEmail;
                $profil['email'] = $email;
            }
        }

        $mailSent = false;
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                require_once __DIR__ . '/PfMail.php';
                require_once __DIR__ . '/PfMailTemplates.php';
                $tpl = ($byStudent && method_exists('PfMailTemplates', 'accountSelfDeleted'))
                    ? PfMailTemplates::accountSelfDeleted($dossier, $nom)
                    : (
                        (!empty($options['mail_template']) && (string) $options['mail_template'] === 'post_pay_720'
                            && method_exists('PfMailTemplates', 'accountDeletedPostPay720'))
                            ? PfMailTemplates::accountDeletedPostPay720($dossier, $nom, $reasons)
                            : PfMailTemplates::accountDeleted($dossier, $nom, $reasons)
                    );
                PfMail::sendHtml(
                    $email,
                    $nom,
                    $tpl['subject'],
                    $tpl['html'],
                    PfMail::profileVars([
                        'dossier' => $dossier,
                        'nom_complet' => $nom,
                        'email' => $email,
                    ])
                );
                $mailSent = true;
            } catch (Throwable $e) {
                $mailSent = false;
            }
        }

        $removed = self::purgeDossierFiles($dossier, $cfg);

        $log = self::listDeleted($cfg);
        array_unshift($log, [
            'dossier' => $dossier,
            'nom_complet' => $nom,
            'email' => $email,
            'telephone' => (string) ($profil['telephone'] ?? ''),
            'reasons' => $reasons,
            'mail_sent' => $mailSent,
            'deleted_at' => date('c'),
            'files_removed' => $removed,
            'by_student' => $byStudent,
            'mail_template' => (string) ($options['mail_template'] ?? ''),
        ]);
        $log = array_slice($log, 0, 500);
        @file_put_contents(
            self::logPath($cfg),
            json_encode($log, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );

        if (is_file(__DIR__ . '/ReminderStore.php')) {
            require_once __DIR__ . '/ReminderStore.php';
            if (function_exists('pfClearDeletedDossierCache')) {
                pfClearDeletedDossierCache();
            }
        }

        /* Seconde passe : aucune trace active ne doit rester */
        $removed += self::purgeDossierFiles($dossier, $cfg);

        if (is_file(__DIR__ . '/PfAdminNotif.php')) {
            require_once __DIR__ . '/PfAdminNotif.php';
            /* Pas d’action « ouvrir dossier » : le n° n’existe plus côté listes */
            PfAdminNotif::push([
                'id' => 'admin:deleted:' . $dossier . ':' . date('YmdHis'),
                'type' => 'deleted',
                'title' => $byStudent ? 'Compte auto-supprimé' : 'Compte radié',
                'body' => ($nom !== '' ? $nom . ' — ' : '')
                    . ($byStudent
                        ? 'Le candidat a supprimé son compte depuis son profil (' . $dossier . ').'
                        : 'Profil retiré définitivement (rappels, cron, blocs).'),
                'dossier' => '',
                'action' => '',
            ]);
        }

        return [
            'ok' => true,
            'message' => 'Compte ' . $dossier . ' supprimé définitivement'
                . ($mailSent ? ' — e-mail envoyé à ' . $email : ' — e-mail non envoyé (adresse manquante ou erreur SMTP)')
                . ' — retiré des rappels, du cron et de tous les blocs.',
            'mail_sent' => $mailSent,
            'deleted' => $removed,
            'profil' => $profil,
            'reasons' => $reasons,
            'supprimes' => self::deletedCount($cfg),
            'by_student' => $byStudent,
        ];
    }

    public static function purgeDossierFiles(string $dossier, $cfg = null): int
    {
        $dossier = self::normalizeDossier($dossier);
        if ($dossier === '') {
            return 0;
        }
        $root = (is_array($cfg) && !empty($cfg['paths']['root']))
            ? rtrim(str_replace('\\', '/', (string) $cfg['paths']['root']), '/')
            : rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
        $generated = self::generatedDir($cfg);
        $connexion = (is_array($cfg) && !empty($cfg['paths']['connexion']))
            ? rtrim(str_replace('\\', '/', (string) $cfg['paths']['connexion']), '/')
            : ($root . '/connexion');
        $uploads = (is_array($cfg) && !empty($cfg['paths']['uploads']))
            ? rtrim(str_replace('\\', '/', (string) $cfg['paths']['uploads']), '/')
            : ($root . '/uploads');

        $genDirs = array_unique(array_filter([
            $generated,
            $root . '/generated',
            $root . '/formulaire-bourse/generated',
        ]));

        $n = 0;
        $files = [];
        foreach ($genDirs as $gen) {
            $gen = rtrim(str_replace('\\', '/', $gen), '/');
            $files[] = $gen . '/meta_' . $dossier . '.json';
            $files[] = $gen . '/meta_' . strtolower($dossier) . '.json';
            $files[] = $gen . '/rappels/' . $dossier . '.json';
            $files[] = $gen . '/rappels/' . strtolower($dossier) . '.json';
            foreach (['jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG', 'webp', 'WEBP'] as $ext) {
                $files[] = $gen . '/photos/' . $dossier . '.' . $ext;
            }
            foreach (@glob($gen . '/accuse_' . $dossier . '*.pdf') ?: [] as $pdf) {
                $files[] = $pdf;
            }
            foreach (@glob($gen . '/accuse_' . strtolower($dossier) . '*.pdf') ?: [] as $pdf) {
                $files[] = $pdf;
            }
        }
        foreach (['jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG', 'webp', 'WEBP'] as $ext) {
            $files[] = $uploads . '/' . $dossier . '.' . $ext;
            $files[] = $connexion . '/' . $dossier . '/' . $dossier . '.' . $ext;
        }
        foreach ($files as $f) {
            if (is_file($f) && @unlink($f)) {
                $n++;
            }
        }

        $connDir = $connexion . '/' . $dossier;
        if (is_dir($connDir)) {
            $n += self::rmTree($connDir);
        }

        /* Source archive Candidatures/ : suppression réelle (plus de simple rename) */
        if (is_file(__DIR__ . '/CandidatureArchive.php')) {
            require_once __DIR__ . '/CandidatureArchive.php';
            $folders = [];
            if (function_exists('findAllCandidatureFolders')) {
                $folders = findAllCandidatureFolders($root, $dossier);
            } elseif (function_exists('findCandidatureFolder')) {
                $one = findCandidatureFolder($root, $dossier);
                if ($one) {
                    $folders[] = $one;
                }
            }
            foreach ($folders as $folder) {
                if (is_dir($folder)) {
                    $n += self::rmTree($folder);
                }
            }
        }

        /* OTP ouverts pour ce dossier */
        if (is_file(__DIR__ . '/PfOtp.php')) {
            require_once __DIR__ . '/PfOtp.php';
            if (class_exists('PfOtp', false) && method_exists('PfOtp', 'purgeIdentity')) {
                $n += (int) PfOtp::purgeIdentity($dossier);
            }
        }

        /* Anciennes notifs admin liées au dossier (la notif « Compte radié » est ajoutée après) */
        if (is_file(__DIR__ . '/PfAdminNotif.php')) {
            require_once __DIR__ . '/PfAdminNotif.php';
            if (class_exists('PfAdminNotif', false) && method_exists('PfAdminNotif', 'purgeDossier')) {
                $n += (int) PfAdminNotif::purgeDossier($dossier);
            }
        }

        /* Filet : tout fichier généré dont le nom contient le n° (sauf journal radiés) */
        foreach ($genDirs as $gen) {
            $gen = rtrim(str_replace('\\', '/', $gen), '/');
            if (!is_dir($gen)) {
                continue;
            }
            foreach (@glob($gen . '/*' . $dossier . '*') ?: [] as $hit) {
                $base = basename((string) $hit);
                if (strcasecmp($base, 'deleted-accounts.json') === 0) {
                    continue;
                }
                if (is_file($hit) && @unlink($hit)) {
                    $n++;
                }
            }
            $rappelsDir = $gen . '/rappels';
            if (is_dir($rappelsDir)) {
                foreach (@glob($rappelsDir . '/*' . $dossier . '*') ?: [] as $hit) {
                    if (is_file($hit) && @unlink($hit)) {
                        $n++;
                    }
                }
            }
        }

        return $n;
    }

    public static function rmTree(string $dir): int
    {
        $n = 0;
        if (!is_dir($dir)) {
            return 0;
        }
        foreach (@scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path)) {
                $n += self::rmTree($path);
            } elseif (@unlink($path)) {
                $n++;
            }
        }
        if (@rmdir($dir)) {
            $n++;
        }
        return $n;
    }
}
