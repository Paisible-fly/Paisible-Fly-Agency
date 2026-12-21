<?php
/**
 * Dossiers liés manuellement à un compte espace (V-XXX-XXX, PS/PP/PB-XXX-XXX).
 */
class PfEspaceDossiers
{
    public const DOSSIER_PAYMENT_BLOCK_MESSAGE = 'Nous sommes désolés, le système indique que ce dossier n\'a rien payé, ni frais de dossier ni acompte. Vous devez toutefois régler les frais avant d\'ajouter votre dossier sur l\'espace. Si vous estimez avoir déjà payé, veuillez cliquer sur ce bouton d\'alerte pour que l\'équipe vérifie le blocage de votre dossier.';

    public static function dir(): string
    {
        $dir = dirname(__DIR__) . '/generated/espace-links';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Deny from all\n");
        }
        return $dir;
    }

    public static function pathForUser(int $userId): string
    {
        return self::dir() . '/u' . max(1, $userId) . '.json';
    }

    /**
     * IDs des comptes espace ayant lié ce code dossier.
     *
     * @return list<int>
     */
    public static function userIdsLinkedToCode(string $code): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return [];
        }
        $ids = [];
        foreach (glob(self::dir() . '/u*.json') ?: [] as $f) {
            $base = basename((string) $f);
            if (!preg_match('/^u(\d+)\.json$/', $base, $m)) {
                continue;
            }
            $uid = (int) $m[1];
            foreach (self::listForUser($uid) as $it) {
                if (strtoupper((string) ($it['code'] ?? '')) === $code) {
                    $ids[] = $uid;
                    break;
                }
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Comptes espace qui ont ajouté ce dossier au tableau de bord.
     *
     * @return list<int>
     */
    public static function userIdsOnDashboardForCode(string $code): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return [];
        }
        $ids = [];
        foreach (self::userIdsLinkedToCode($code) as $uid) {
            foreach (self::listForUser((int) $uid) as $it) {
                if (strtoupper((string) ($it['code'] ?? '')) !== $code) {
                    continue;
                }
                $auto = !empty($it['auto_linked']);
                $onDash = array_key_exists('on_dashboard', $it)
                    ? !empty($it['on_dashboard'])
                    : !$auto;
                if ($onDash) {
                    $ids[] = (int) $uid;
                }
                break;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Auto-lie un dossier NIF au compte espace dont l’e-mail correspond (mouvements admin).
     * Ne bloque pas sur le paiement : le dossier existe déjà côté admin.
     */
    public static function ensureAutoLinkNifByEmail(string $code): ?int
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^N-\d{3}-\d{3}$/', $code)) {
            return null;
        }
        if (!is_file(__DIR__ . '/PfNifStore.php')) {
            return null;
        }
        require_once __DIR__ . '/PfNifStore.php';
        if (!class_exists('PfNifStore', false)) {
            return null;
        }
        $row = method_exists('PfNifStore', 'adminDetail')
            ? PfNifStore::adminDetail($code)
            : PfNifStore::findByCode($code);
        if (!is_array($row)) {
            return null;
        }
        $email = self::emailFromDossierRow($row);
        if ($email === '') {
            return null;
        }
        if (!is_file(__DIR__ . '/PfEspaceUsers.php')) {
            return null;
        }
        require_once __DIR__ . '/PfEspaceUsers.php';
        if (!class_exists('PfEspaceUsers', false) || !method_exists('PfEspaceUsers', 'findByEmail')) {
            return null;
        }
        $user = PfEspaceUsers::findByEmail($email);
        if (!is_array($user) || empty($user['id'])) {
            return null;
        }
        $uid = (int) $user['id'];
        foreach (self::listForUser($uid) as $it) {
            if (strtoupper((string) ($it['code'] ?? '')) === $code) {
                return $uid;
            }
        }
        $linkedAt = date('c');
        $list = self::listForUser($uid);
        $list[] = [
            'code' => $code,
            'type' => 'nif',
            'linked_at' => $linkedAt,
            'email_verified' => self::normalizeEmail($email),
            'auto_linked' => true,
            'on_dashboard' => false,
        ];
        self::saveForUser($uid, $list);
        return $uid;
    }

    /**
     * Lie silencieusement un dossier déjà connu (même e-mail) — sans contrôle paiement.
     * Utilisé à l’inscription / sync espace.
     */
    public static function softLink(int $userId, string $code, string $type, string $accountEmail): bool
    {
        $userId = max(1, $userId);
        $code = strtoupper(trim($code));
        $type = strtolower(trim($type));
        $accountEmail = self::normalizeEmail($accountEmail);
        if ($code === '' || $type === '' || $accountEmail === '') {
            return false;
        }
        foreach (self::listForUser($userId) as $it) {
            if (strtoupper((string) ($it['code'] ?? '')) === $code) {
                return false;
            }
        }
        $list = self::listForUser($userId);
        $list[] = [
            'code' => $code,
            'type' => $type,
            'linked_at' => date('c'),
            'email_verified' => $accountEmail,
            'auto_linked' => true,
            'on_dashboard' => false,
        ];
        self::saveForUser($userId, $list);
        return true;
    }

    /**
     * À l’inscription / ouverture espace : rattache tous les dossiers dont l’e-mail
     * correspond au compte (NIF, visa, passeport si stores présents).
     *
     * @return int Nombre de nouveaux liens créés
     */
    public static function autoLinkAllForUser(int $userId, string $email): int
    {
        $userId = max(1, $userId);
        $email = self::normalizeEmail($email);
        if ($userId < 1 || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 0;
        }
        $added = 0;
        $have = [];
        foreach (self::listForUser($userId) as $it) {
            $c = strtoupper((string) ($it['code'] ?? ''));
            if ($c !== '') {
                $have[$c] = true;
            }
        }

        /* ——— NIF ——— */
        if (is_file(__DIR__ . '/PfNifStore.php')) {
            require_once __DIR__ . '/PfNifStore.php';
            if (class_exists('PfNifStore', false) && method_exists('PfNifStore', 'listRecent')) {
                try {
                    foreach (PfNifStore::listRecent(500) as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        $code = strtoupper(trim((string) ($row['code'] ?? '')));
                        if ($code === '' || isset($have[$code])) {
                            continue;
                        }
                        if (self::normalizeEmail(self::emailFromDossierRow($row)) !== $email) {
                            continue;
                        }
                        if (self::softLink($userId, $code, 'nif', $email)) {
                            $have[$code] = true;
                            $added++;
                        }
                    }
                } catch (Throwable $e) {
                    // ignore
                }
            }
        }

        /* ——— Visa / voyage ——— */
        if (is_file(__DIR__ . '/PfVoyageStore.php')) {
            require_once __DIR__ . '/PfVoyageStore.php';
            if (class_exists('PfVoyageStore', false) && method_exists('PfVoyageStore', 'listByEmail')) {
                try {
                    foreach (PfVoyageStore::listByEmail($email) as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        $code = strtoupper(trim((string) ($row['code'] ?? '')));
                        if ($code === '' || isset($have[$code])) {
                            continue;
                        }
                        if (self::softLink($userId, $code, 'visa', $email)) {
                            $have[$code] = true;
                            $added++;
                        }
                    }
                } catch (Throwable $e) {
                    // ignore
                }
            }
        }

        /* ——— Passeport ——— */
        if (is_file(__DIR__ . '/PfPasseportForms.php')) {
            require_once __DIR__ . '/PfPasseportForms.php';
            if (class_exists('PfPasseportForms', false)) {
                try {
                    $rows = [];
                    if (method_exists('PfPasseportForms', 'listByEmail')) {
                        $rows = PfPasseportForms::listByEmail($email);
                    } elseif (method_exists('PfPasseportForms', 'listRecent')) {
                        foreach (PfPasseportForms::listRecent(500) as $r) {
                            if (!is_array($r)) {
                                continue;
                            }
                            if (self::normalizeEmail(self::emailFromDossierRow($r)) === $email) {
                                $rows[] = $r;
                            }
                        }
                    }
                    if (is_array($rows)) {
                        foreach ($rows as $row) {
                            if (!is_array($row)) {
                                continue;
                            }
                            $code = strtoupper(trim((string) ($row['code'] ?? '')));
                            if ($code === '' || isset($have[$code])) {
                                continue;
                            }
                            if (self::softLink($userId, $code, 'passeport', $email)) {
                                $have[$code] = true;
                                $added++;
                            }
                        }
                    }
                } catch (Throwable $e) {
                    // ignore
                }
            }
        }

        return $added;
    }

    /** @return list<array{code:string,type:string,linked_at:string}> */
    public static function listForUser(int $userId): array
    {
        $path = self::pathForUser($userId);
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            $type = strtolower(trim((string) ($row['type'] ?? '')));
            if ($code === '' || $type === '') {
                continue;
            }
            $out[] = [
                'code' => $code,
                'type' => $type,
                'linked_at' => (string) ($row['linked_at'] ?? ''),
                'email_verified' => self::normalizeEmail((string) ($row['email_verified'] ?? '')),
                'auto_linked' => !empty($row['auto_linked']),
                'on_dashboard' => array_key_exists('on_dashboard', $row)
                    ? !empty($row['on_dashboard'])
                    : empty($row['auto_linked']),
            ];
        }
        return $out;
    }

    /**
     * @param list<array{code:string,type:string,linked_at:string}> $rows
     */
    public static function saveForUser(int $userId, array $rows): void
    {
        $path = self::pathForUser($userId);
        @file_put_contents(
            $path,
            json_encode(array_values($rows), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public static function normalizeVisaCode(string $raw): string
    {
        $s = strtoupper(trim($raw));
        $s = preg_replace('/\s+/', '', $s) ?? $s;
        if (preg_match('/^V-?(\d{3})-?(\d{3})$/', $s, $m)) {
            return 'V-' . $m[1] . '-' . $m[2];
        }
        $digits = preg_replace('/\D/', '', $s) ?? '';
        if (strlen($digits) === 6) {
            return 'V-' . substr($digits, 0, 3) . '-' . substr($digits, 3, 3);
        }
        return strtoupper(trim($raw));
    }

    public static function formatDate(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '—';
        }
        $ts = strtotime($raw);
        if ($ts === false) {
            return $raw;
        }
        return date('d/m/Y', $ts);
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /** Extrait l’e-mail propriétaire depuis une fiche dossier (visa / passeport / nif). */
    public static function emailFromDossierRow(array $row): string
    {
        $candidates = [
            $row['email'] ?? '',
            $row['mail'] ?? '',
            $row['client_email'] ?? '',
            $row['email_client'] ?? '',
            $row['user_email'] ?? '',
        ];
        if (isset($row['payload']) && is_array($row['payload'])) {
            $candidates[] = $row['payload']['email'] ?? '';
            $candidates[] = $row['payload']['mail'] ?? '';
        }
        if (isset($row['data']) && is_array($row['data'])) {
            $candidates[] = $row['data']['email'] ?? '';
        }
        foreach ($candidates as $c) {
            $e = self::normalizeEmail((string) $c);
            if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                return $e;
            }
        }
        return '';
    }

    public static function securityMismatchMessage(string $code): string
    {
        $code = strtoupper(trim($code));
        return 'Erreur de sécurité : L\'adresse email associée au dossier '
            . ($code !== '' ? $code : 'indiqué')
            . ' ne correspond pas à celle de votre compte actuel. Veuillez vous connecter ou créer un compte sur l\'espace utilisateur avec la même adresse, ou demandez au propriétaire du dossier de vous accorder l\'accès.';
    }

    /**
     * Double contrôle obligatoire : code trouvé + e-mail dossier === e-mail compte.
     *
     * @param array<string,mixed> $row
     * @return array{ok:bool,message?:string}
     */
    public static function assertEmailOwnsDossier(string $accountEmail, array $row, string $code): array
    {
        $account = self::normalizeEmail($accountEmail);
        if ($account === '' || !filter_var($account, FILTER_VALIDATE_EMAIL)) {
            return [
                'ok' => false,
                'message' => 'Compte utilisateur invalide. Reconnectez-vous pour ajouter un dossier.',
            ];
        }
        $dossierEmail = self::emailFromDossierRow($row);
        if ($dossierEmail === '') {
            return [
                'ok' => false,
                'message' => 'Erreur de sécurité : aucune adresse e-mail n’est associée au dossier '
                    . strtoupper(trim($code))
                    . '. Contactez l’agence pour vérifier ce dossier.',
            ];
        }
        if ($dossierEmail !== $account) {
            return [
                'ok' => false,
                'message' => self::securityMismatchMessage($code),
            ];
        }
        return ['ok' => true];
    }

    /**
     * Cas 1 : frais de dossier OU acompte activés côté admin → OK.
     * Cas 2 : aucun des deux → blocage espace client.
     *
     * @param array<string,mixed> $row
     * @return array{ok:bool,code?:string,message?:string}
     */
    public static function assertAdminPaymentAllowsLink(string $type, array $row): array
    {
        $flags = self::adminPaymentFlags($type, $row);
        if (!empty($flags['frais']) || !empty($flags['acompte'])) {
            return ['ok' => true];
        }
        return [
            'ok' => false,
            'code' => 'payment_blocked',
            'message' => self::DOSSIER_PAYMENT_BLOCK_MESSAGE,
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array{frais:bool,acompte:bool}
     */
    private static function adminPaymentFlags(string $type, array $row): array
    {
        $frais = self::truthy($row['pay_frais_dossier'] ?? false)
            || self::truthy($row['admin_pay_frais'] ?? false);
        $acompte = self::truthy($row['pay_acompte'] ?? false)
            || self::truthy($row['admin_pay_acompte'] ?? false);

        if ($type === 'visa') {
            if (!$frais && (
                self::truthy($row['pay_totalite'] ?? false)
                || self::truthy($row['is_paye'] ?? false)
            )) {
                $frais = true;
            }
        } elseif ($type === 'passeport') {
            if (!$frais && self::truthy($row['is_paye'] ?? false)) {
                $frais = true;
            }
            if (!$acompte && self::truthy($row['is_bank_paye'] ?? false)) {
                $acompte = true;
            }
        } elseif ($type === 'nif') {
            $payload = [];
            if (!empty($row['payload_json'])) {
                $decoded = json_decode((string) $row['payload_json'], true);
                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            }
            if (!$frais) {
                $frais = self::truthy($payload['pay_frais_dossier'] ?? false)
                    || self::truthy($payload['admin_pay_frais'] ?? false)
                    || self::truthy($payload['admin_paye_frais'] ?? false);
            }
            if (!$acompte) {
                $acompte = self::truthy($payload['pay_acompte'] ?? false)
                    || self::truthy($payload['admin_pay_acompte'] ?? false)
                    || self::truthy($payload['admin_paye_acompte'] ?? false);
            }
            if (!$frais && !$acompte) {
                if (self::truthy($payload['declared_paid'] ?? false) || self::truthy($payload['admin_paye'] ?? false)) {
                    $frais = true;
                }
            }
            /* Admin « Validé le paiement » → payload.paiement = paye */
            if (!$frais && (
                self::truthy($row['is_paye'] ?? false)
                || self::truthy($payload['paiement'] ?? false)
            )) {
                $frais = true;
            }
        }

        if (!$frais && !$acompte) {
            $st = strtolower(trim((string) ($row['paiement'] ?? $row['status'] ?? $row['pay_status'] ?? '')));
            if (in_array($st, ['approved', 'approuve', 'approuvé', 'active', 'actif', 'paye', 'payé', 'paid', 'ok'], true)) {
                $frais = true;
            }
        }

        return ['frais' => $frais, 'acompte' => $acompte];
    }

    public static function guessTypeFromCode(string $code): string
    {
        $c = strtoupper(trim($code));
        if (preg_match('/^V-\d{3}-\d{3}$/', $c)) {
            return 'visa';
        }
        if (preg_match('/^(PS|PP|PB)-\d{3}-\d{3}$/', $c)) {
            return 'passeport';
        }
        if (preg_match('/^N-\d{3}-\d{3}$/', $c)) {
            return 'nif';
        }
        if (strpos($c, 'DV-') === 0) {
            return 'dv';
        }
        if (strpos($c, 'TV-') === 0) {
            return 'tombola';
        }
        if (strpos($c, 'EEC-') === 0) {
            return 'eec';
        }
        if (strpos($c, 'TC-') === 0) {
            return 'colis';
        }
        if (strpos($c, 'TA-') === 0) {
            return 'transfert';
        }
        if (preg_match('/^(BH|BB)-/', $c)) {
            return 'booking';
        }
        if (strpos($c, 'AV-') === 0) {
            return 'assurance';
        }
        return '';
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function loadStoreRow(string $type, string $code): ?array
    {
        $type = strtolower(trim($type));
        $code = strtoupper(trim($code));
        try {
            if ($type === 'visa') {
                if (!class_exists('PfVoyageStore', false) && is_file(__DIR__ . '/PfVoyageStore.php')) {
                    require_once __DIR__ . '/PfVoyageStore.php';
                }
                if (class_exists('PfVoyageStore', false) && method_exists('PfVoyageStore', 'get')) {
                    $row = PfVoyageStore::get($code);
                    return is_array($row) ? $row : null;
                }
            }
            if ($type === 'passeport') {
                if (!class_exists('PfPasseportForms', false) && is_file(__DIR__ . '/PfPasseportForms.php')) {
                    require_once __DIR__ . '/PfPasseportForms.php';
                }
                if (class_exists('PfPasseportForms', false) && method_exists('PfPasseportForms', 'adminDetail')) {
                    $row = PfPasseportForms::adminDetail($code);
                    return is_array($row) ? $row : null;
                }
            }
            if ($type === 'nif') {
                if (!class_exists('PfNifStore', false) && is_file(__DIR__ . '/PfNifStore.php')) {
                    require_once __DIR__ . '/PfNifStore.php';
                }
                if (class_exists('PfNifStore', false)) {
                    $row = method_exists('PfNifStore', 'adminDetail')
                        ? PfNifStore::adminDetail($code)
                        : PfNifStore::findByCode($code);
                    return is_array($row) ? $row : null;
                }
            }
        } catch (Throwable $e) {
            return null;
        }
        return null;
    }

    private static function truthy($v): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        if (is_int($v) || is_float($v)) {
            return (int) $v !== 0;
        }
        $s = strtolower(trim((string) $v));
        return in_array($s, ['1', 'true', 'on', 'yes', 'oui', 'paye', 'payé', 'paid'], true);
    }

    /**
     * Alerte admin : client estime avoir payé mais l’ajout espace est bloqué.
     */
    public static function notifyPaymentBlockAlert(int $userId, string $kind, string $code, string $accountEmail): void
    {
        if (!self::rateLimitAlert($userId, $code)) {
            return;
        }
        $kind = strtolower(trim($kind));
        $code = strtoupper(trim($code));
        $email = self::normalizeEmail($accountEmail);
        $nom = 'Client espace';
        try {
            require_once __DIR__ . '/PfEspaceUsers.php';
            $u = PfEspaceUsers::findById($userId);
            if (is_array($u)) {
                $nom = trim((string) ($u['nom'] ?? ''));
                if ($nom === '') {
                    $nom = 'Client espace';
                }
            }
        } catch (Throwable $e) {
        }
        if (!is_file(__DIR__ . '/PfAdminNotif.php')) {
            return;
        }
        require_once __DIR__ . '/PfAdminNotif.php';
        $action = 'ouvrir_voyage';
        if ($kind === 'passeport') {
            $action = 'ouvrir_passeport';
        } elseif ($kind === 'nif') {
            $action = 'ouvrir_nif';
        }
        try {
            PfAdminNotif::push([
                'id' => 'espace:pay_alert:' . preg_replace('/[^A-Za-z0-9\-]/', '', $code) . ':' . date('YmdHis'),
                'type' => 'espace_payment_alert',
                'title' => 'Alerte paiement — espace client',
                'body' => $nom . ' (' . $email . ') indique avoir payé mais l’ajout du dossier '
                    . $code . ' est bloqué (ni frais de dossier ni acompte actifs côté admin).',
                'dossier' => $code,
                'ref' => $code,
                'action' => $action,
                'scope' => 'all',
                'unread' => true,
            ]);
        } catch (Throwable $e) {
        }
    }

    private static function rateLimitAlert(int $userId, string $code): bool
    {
        $dir = self::dir() . '/../espace-rl';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $key = 'pay_alert_u' . max(1, $userId) . '_' . preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
        $path = $dir . '/' . $key . '.txt';
        $now = time();
        if (is_file($path)) {
            $last = (int) @file_get_contents($path);
            if ($last > 0 && ($now - $last) < 300) {
                return false;
            }
        }
        @file_put_contents($path, (string) $now, LOCK_EX);
        return true;
    }

    public static function fullNameFromRow(array $row): string
    {
        $full = trim((string) ($row['nom_complet'] ?? ''));
        if ($full !== '' && $full !== '—') {
            return $full;
        }
        $prenom = trim((string) ($row['prenom'] ?? ''));
        $nom = trim((string) ($row['nom'] ?? ''));
        $postnom = trim((string) ($row['postnom'] ?? ''));
        $built = trim($prenom . ' ' . $nom . ' ' . $postnom);
        if ($built !== '') {
            return $built;
        }
        $name = trim((string) ($row['name'] ?? $row['client_nom'] ?? ''));
        return $name !== '' ? $name : '—';
    }

    /**
     * @return array{ok:bool,message:string,item?:array<string,string>}
     */
    public static function linkVisa(int $userId, string $rawCode, string $accountEmail): array
    {
        require_once __DIR__ . '/PfVoyageStore.php';
        $code = self::normalizeVisaCode($rawCode);
        if (!PfVoyageStore::validCode($code)) {
            return ['ok' => false, 'message' => 'Format invalide. Utilisez V-XXX-XXX (ex. V-123-456).'];
        }
        $row = PfVoyageStore::get($code);
        if ($row === null) {
            return ['ok' => false, 'message' => 'Aucun dossier visa trouvé pour ce numéro.'];
        }
        $check = self::assertEmailOwnsDossier($accountEmail, $row, $code);
        if (empty($check['ok'])) {
            return ['ok' => false, 'message' => (string) ($check['message'] ?? self::securityMismatchMessage($code))];
        }
        $pay = self::assertAdminPaymentAllowsLink('visa', $row);
        if (empty($pay['ok'])) {
            return [
                'ok' => false,
                'code' => (string) ($pay['code'] ?? 'payment_blocked'),
                'message' => (string) ($pay['message'] ?? self::DOSSIER_PAYMENT_BLOCK_MESSAGE),
            ];
        }
        return self::persistLink($userId, $code, 'visa', $row, 'Dossier visa ajouté à votre espace.', $accountEmail);
    }

    /**
     * @return array{ok:bool,message:string,item?:array<string,string>}
     */
    public static function linkPasseport(int $userId, string $rawCode, string $accountEmail): array
    {
        require_once __DIR__ . '/PfPasseportForms.php';
        $code = PfPasseportForms::normalizeCode($rawCode);
        if (!PfPasseportForms::isValidCode($code)) {
            return ['ok' => false, 'message' => 'Format invalide. Utilisez PS-XXX-XXX, PP-XXX-XXX ou PB-XXX-XXX.'];
        }
        $row = PfPasseportForms::adminDetail($code);
        if ($row === null) {
            return ['ok' => false, 'message' => 'Aucun dossier passeport trouvé pour ce numéro.'];
        }
        $check = self::assertEmailOwnsDossier($accountEmail, $row, $code);
        if (empty($check['ok'])) {
            return ['ok' => false, 'message' => (string) ($check['message'] ?? self::securityMismatchMessage($code))];
        }
        $pay = self::assertAdminPaymentAllowsLink('passeport', $row);
        if (empty($pay['ok'])) {
            return [
                'ok' => false,
                'code' => (string) ($pay['code'] ?? 'payment_blocked'),
                'message' => (string) ($pay['message'] ?? self::DOSSIER_PAYMENT_BLOCK_MESSAGE),
            ];
        }
        return self::persistLink($userId, $code, 'passeport', $row, 'Dossier passeport ajouté à votre espace.', $accountEmail);
    }

    /**
     * @return array{ok:bool,message:string,item?:array<string,string>}
     */
    public static function linkNif(int $userId, string $rawCode, string $accountEmail): array
    {
        require_once __DIR__ . '/PfNifStore.php';
        $code = PfNifStore::normalizeCode($rawCode);
        if (!preg_match('/^N-\d{3}-\d{3}$/', $code)) {
            return ['ok' => false, 'message' => 'Format invalide. Utilisez N-XXX-XXX (ex. N-123-456).'];
        }
        $row = PfNifStore::findByCode($code);
        if ($row === null) {
            return ['ok' => false, 'message' => 'Aucun dossier NIF trouvé pour ce numéro.'];
        }
        $check = self::assertEmailOwnsDossier($accountEmail, $row, $code);
        if (empty($check['ok'])) {
            return ['ok' => false, 'message' => (string) ($check['message'] ?? self::securityMismatchMessage($code))];
        }
        $pay = self::assertAdminPaymentAllowsLink('nif', $row);
        if (empty($pay['ok'])) {
            return [
                'ok' => false,
                'code' => (string) ($pay['code'] ?? 'payment_blocked'),
                'message' => (string) ($pay['message'] ?? self::DOSSIER_PAYMENT_BLOCK_MESSAGE),
            ];
        }
        return self::persistLink($userId, $code, 'nif', $row, 'Dossier NIF ajouté à votre espace.', $accountEmail);
    }

    /**
     * @param array<string,mixed> $row
     * @return array{ok:bool,message:string,item?:array<string,string>}
     */
    private static function persistLink(
        int $userId,
        string $code,
        string $type,
        array $row,
        string $okMsg,
        string $accountEmail = ''
    ): array {
        /* Garde-fou final : jamais lier sur le seul code de référence */
        if ($accountEmail !== '') {
            $check = self::assertEmailOwnsDossier($accountEmail, $row, $code);
            if (empty($check['ok'])) {
                return [
                    'ok' => false,
                    'message' => (string) ($check['message'] ?? self::securityMismatchMessage($code)),
                ];
            }
        } else {
            return [
                'ok' => false,
                'message' => 'Compte utilisateur invalide. Reconnectez-vous pour ajouter un dossier.',
            ];
        }

        $list = self::listForUser($userId);
        foreach ($list as $idx => $it) {
            if (($it['code'] ?? '') === $code) {
                /* Déjà en Mes dossiers (auto) → basculer sur le tableau de bord */
                if (empty($it['on_dashboard'])) {
                    $list[$idx]['on_dashboard'] = true;
                    $list[$idx]['auto_linked'] = !empty($it['auto_linked']);
                    self::saveForUser($userId, $list);
                    $item = self::summarizeLinked($type, $code, $row, (string) ($it['linked_at'] ?? ''));
                    $item['on_dashboard'] = true;
                    $item['auto_linked'] = !empty($it['auto_linked']);
                    return [
                        'ok' => true,
                        'message' => 'Dossier ajouté au tableau de bord.',
                        'item' => $item,
                    ];
                }
                return [
                    'ok' => true,
                    'message' => 'Ce dossier est déjà dans votre espace.',
                    'item' => self::summarizeLinked($type, $code, $row, (string) ($it['linked_at'] ?? '')),
                ];
            }
        }
        $linkedAt = date('c');
        $list[] = [
            'code' => $code,
            'type' => $type,
            'linked_at' => $linkedAt,
            'email_verified' => self::normalizeEmail($accountEmail),
            'auto_linked' => false,
            'on_dashboard' => true,
        ];
        self::saveForUser($userId, $list);
        $item = self::summarizeLinked($type, $code, $row, $linkedAt);
        $item['on_dashboard'] = true;
        $item['auto_linked'] = false;
        return [
            'ok' => true,
            'message' => $okMsg,
            'item' => $item,
        ];
    }

    /** Ajoute un dossier (Mes dossiers) au tableau de bord — seulement si le paiement admin est validé. */
    public static function pinToDashboard(int $userId, string $code): array
    {
        $code = strtoupper(trim($code));
        $list = self::listForUser($userId);
        $idx = -1;
        $found = null;
        foreach ($list as $i => $it) {
            if (strtoupper((string) ($it['code'] ?? '')) !== $code) {
                continue;
            }
            $idx = $i;
            $found = $it;
            break;
        }
        if ($idx < 0 || !is_array($found)) {
            return ['ok' => false, 'message' => 'Dossier introuvable dans Mes dossiers.'];
        }
        $type = strtolower(trim((string) ($found['type'] ?? '')));
        if ($type === '') {
            $type = self::guessTypeFromCode($code);
        }
        $row = self::loadStoreRow($type, $code);
        if (!is_array($row) && in_array($type, ['visa', 'passeport', 'nif'], true)) {
            return [
                'ok' => false,
                'code' => 'payment_blocked',
                'message' => 'Désolé, après l’analyse nous affirmons que ce dossier n’a pas réglé ses frais. Veuillez consulter l’équipe Paisible Fly ou demander un paiement de votre dossier.',
            ];
        }
        if (is_array($row)) {
            $pay = self::assertAdminPaymentAllowsLink($type !== '' ? $type : 'visa', $row);
            if (empty($pay['ok'])) {
                return [
                    'ok' => false,
                    'code' => 'payment_blocked',
                    'message' => 'Désolé, après l’analyse nous affirmons que ce dossier n’a pas réglé ses frais. Veuillez consulter l’équipe Paisible Fly ou demander un paiement de votre dossier.',
                ];
            }
        }
        $list[$idx]['on_dashboard'] = true;
        self::saveForUser($userId, $list);
        return [
            'ok' => true,
            'message' => 'Ajout du dossier au tableau de bord avec succès.',
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array{code:string,type:string,linked_at:string,label:string,status:string,detail:string,date:string,nom:string}
     */
    public static function summarizeLinked(string $type, string $code, array $row, string $linkedAt = ''): array
    {
        $created = (string) ($row['created_at'] ?? $row['created'] ?? $linkedAt);
        $nom = self::fullNameFromRow($row);

        if ($type === 'visa') {
            $st = strtolower(trim((string) ($row['status'] ?? '')));
            $visaMap = [
                'recu' => 'Nouveau',
                'en_cours' => 'En cours',
                'rdv' => 'En cours',
                'valide' => 'Approuvé',
                'refuse' => 'Refusé',
                'non_confirme' => 'Non confirmé',
            ];
            $status = (string) ($row['status_label'] ?? '');
            if ($status === '' || $status === $st) {
                $status = $visaMap[$st] ?? 'Nouveau';
            }
            if ($st === 'en_cours' || $st === 'rdv') {
                $status = 'En cours';
            }
            $detail = trim((string) ($row['destination'] ?? '') . ' · ' . (string) ($row['type_visa'] ?? ''), ' ·');
            return [
                'code' => $code,
                'type' => 'visa',
                'linked_at' => $linkedAt,
                'label' => 'Demande Visa',
                'status' => $status !== '' ? $status : 'Reçu',
                'detail' => $detail !== '' ? $detail : 'Réservation voyage',
                'date' => self::formatDate($created),
                'nom' => $nom,
            ];
        }

        if ($type === 'passeport') {
            $plan = (string) ($row['plan_label'] ?? $row['plan'] ?? '');
            $status = (string) ($row['status_label'] ?? '');
            if ($status === '') {
                $st = strtolower((string) ($row['status'] ?? 'pending'));
                $status = 'En cours';
                if (in_array($st, ['termine', 'terminé', 'completed', 'done', 'valide', 'validé'], true) || !empty($row['is_termine'])) {
                    $status = 'Terminé';
                } elseif (in_array($st, ['refuse', 'refusé', 'cancelled', 'annule', 'annulé'], true)) {
                    $status = 'Annulé';
                }
            }
            return [
                'code' => $code,
                'type' => 'passeport',
                'linked_at' => $linkedAt,
                'label' => 'Demande Passeport',
                'status' => $status,
                'detail' => $plan !== '' ? ('Formule ' . $plan) : 'Passeport',
                'date' => self::formatDate($created),
                'nom' => $nom,
            ];
        }

        if ($type === 'nif') {
            $nifVal = trim((string) ($row['nif_value'] ?? ''));
            $isCours = !empty($row['is_nif_en_cours']);
            if (!$isCours) {
                $payload = [];
                if (!empty($row['payload_json'])) {
                    $decoded = json_decode((string) $row['payload_json'], true);
                    if (is_array($decoded)) {
                        $payload = $decoded;
                    }
                }
                $rawCours = strtolower(trim((string) ($payload['nif_en_cours'] ?? $row['nif_en_cours'] ?? '')));
                $isCours = in_array($rawCours, ['1', 'oui', 'true', 'cours'], true) && $nifVal === '';
            }
            $st = strtolower((string) ($row['status'] ?? 'pending'));
            $statusMap = [
                'pending' => 'Reçu',
                'recu' => 'Reçu',
                'en_cours' => 'En cours',
                'ready' => 'NIF disponible',
                'nif_ready' => 'NIF disponible',
                'delivered' => 'NIF disponible',
                'done' => 'Terminé',
                'termine' => 'Terminé',
                'paid' => 'Payé',
                'refuse' => 'Refusé',
                'annule' => 'Annulé',
            ];
            if ($nifVal !== '') {
                $status = 'NIF disponible';
                $detail = 'NIF : ' . $nifVal;
            } elseif ($isCours) {
                $status = 'NIF en cours';
                $detail = 'Demande NIF en traitement';
            } else {
                $status = $statusMap[$st] ?? (string) ($row['status_label'] ?? 'En cours');
                if ($status === '' || $status === $st) {
                    $status = 'En cours';
                }
                $detail = 'Demande NIF';
            }
            return [
                'code' => $code,
                'type' => 'nif',
                'linked_at' => $linkedAt,
                'label' => 'Demande NIF',
                'status' => $status,
                'detail' => $detail,
                'date' => self::formatDate($created),
                'nom' => $nom,
                'nif_value' => $nifVal,
                'is_nif_en_cours' => $isCours && $nifVal === '',
            ];
        }

        return [
            'code' => $code,
            'type' => $type,
            'linked_at' => $linkedAt,
            'label' => 'Dossier',
            'status' => (string) ($row['status'] ?? '—'),
            'detail' => '',
            'date' => self::formatDate($created),
            'nom' => $nom,
        ];
    }

    /**
     * @return list<array{code:string,type:string,label:string,status:string,detail:string,linked_at:string,date:string,nom:string}>
     */
    public static function hydrateForUser(int $userId, string $email = ''): array
    {
        require_once __DIR__ . '/PfVoyageStore.php';
        require_once __DIR__ . '/PfPasseportForms.php';
        require_once __DIR__ . '/PfNifStore.php';
        $accountEmail = self::normalizeEmail($email);
        $seen = [];
        $out = [];
        $keptLinks = [];

        foreach (self::listForUser($userId) as $it) {
            $code = (string) ($it['code'] ?? '');
            $type = (string) ($it['type'] ?? '');
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $row = null;
            if ($type === 'visa') {
                $row = PfVoyageStore::get($code);
            } elseif ($type === 'passeport') {
                $row = PfPasseportForms::adminDetail($code);
            } elseif ($type === 'nif') {
                $row = method_exists('PfNifStore', 'adminDetail')
                    ? PfNifStore::adminDetail($code)
                    : PfNifStore::findByCode($code);
            }
            $stored = self::normalizeEmail((string) ($it['email_verified'] ?? ''));
            $linkedAt = (string) ($it['linked_at'] ?? '');
            $autoLinked = !empty($it['auto_linked']);
            $onDash = array_key_exists('on_dashboard', $it)
                ? !empty($it['on_dashboard'])
                : !$autoLinked;
            /* Lien déjà validé au moment de l’ajout : toujours visible, même si fiche absente. */
            $trustedLink = ($accountEmail !== '' && $stored !== '' && $stored === $accountEmail)
                || ($stored === '' && $linkedAt !== '');

            if (!$row || !is_array($row)) {
                if (!$trustedLink) {
                    continue;
                }
                $seen[$code] = true;
                $keptLinks[] = [
                    'code' => $code,
                    'type' => $type,
                    'linked_at' => $linkedAt,
                    'email_verified' => $stored !== '' ? $stored : $accountEmail,
                    'auto_linked' => $autoLinked,
                    'on_dashboard' => $onDash,
                ];
                $labels = ['visa' => 'Demande Visa', 'passeport' => 'Demande Passeport', 'nif' => 'Demande NIF'];
                $out[] = [
                    'code' => $code,
                    'type' => $type,
                    'linked_at' => $linkedAt,
                    'label' => $labels[$type] ?? 'Dossier',
                    'status' => 'En cours',
                    'detail' => '—',
                    'date' => self::formatDate($linkedAt),
                    'nom' => '—',
                    'auto_linked' => $autoLinked,
                    'on_dashboard' => $onDash,
                ];
                continue;
            }
            /* Ne jamais masquer un dossier déjà lié au compte */
            if ($accountEmail !== '' && !$trustedLink) {
                $check = self::assertEmailOwnsDossier($accountEmail, $row, $code);
                if (empty($check['ok'])) {
                    continue;
                }
            }
            $seen[$code] = true;
            $keptLinks[] = [
                'code' => $code,
                'type' => $type,
                'linked_at' => $linkedAt,
                'email_verified' => $accountEmail !== '' ? $accountEmail : $stored,
                'auto_linked' => $autoLinked,
                'on_dashboard' => $onDash,
            ];
            $sum = self::summarizeLinked($type, $code, $row, $linkedAt);
            $sum['auto_linked'] = $autoLinked;
            $sum['on_dashboard'] = $onDash;
            $out[] = $sum;
        }

        /* Réécrire les liens pour conserver email_verified — ne pas purger les dossiers liés */
        if ($accountEmail !== '' && count($keptLinks) > 0) {
            $prev = self::listForUser($userId);
            $prevJson = json_encode($prev);
            $nextJson = json_encode($keptLinks);
            if ($prevJson !== $nextJson) {
                self::saveForUser($userId, $keptLinks);
            }
        }

        return $out;
    }

    /**
     * @return array{code:string,type:string}|null
     */
    public static function findLink(int $userId, string $code): ?array
    {
        $code = strtoupper(trim($code));
        foreach (self::listForUser($userId) as $it) {
            if (strtoupper((string) ($it['code'] ?? '')) === $code) {
                return [
                    'code' => (string) ($it['code'] ?? $code),
                    'type' => (string) ($it['type'] ?? ''),
                    'linked_at' => (string) ($it['linked_at'] ?? ''),
                ];
            }
        }
        return null;
    }

    /**
     * Retire un dossier du tableau de bord (pas de suppression métier côté agence).
     *
     * @return array{ok:bool,message:string}
     */
    public static function unlinkForUser(int $userId, string $code): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return ['ok' => false, 'message' => 'Référence manquante.'];
        }
        $list = self::listForUser($userId);
        $next = [];
        $found = false;
        foreach ($list as $it) {
            if (strtoupper((string) ($it['code'] ?? '')) === $code) {
                $found = true;
                continue;
            }
            $next[] = $it;
        }
        if (!$found) {
            return ['ok' => false, 'message' => 'Dossier introuvable sur votre tableau de bord.'];
        }
        self::saveForUser($userId, $next);
        return [
            'ok' => true,
            'message' => 'Dossier retiré de votre tableau de bord. Vous pourrez le rajouter à tout moment.',
        ];
    }

    /**
     * Récapitulatif détaillé pour l’œil (visa / passeport / nif).
     *
     * @return array{ok:bool,message?:string,title?:string,code?:string,type?:string,status?:string,fields?:list<array{label:string,value:string}>,has_result?:bool}
     */
    public static function detailForUser(int $userId, string $email, string $code): array
    {
        require_once __DIR__ . '/PfVoyageStore.php';
        require_once __DIR__ . '/PfPasseportForms.php';
        require_once __DIR__ . '/PfNifStore.php';

        $link = self::findLink($userId, $code);
        if ($link === null) {
            return ['ok' => false, 'message' => 'Ce dossier n’est pas lié à votre espace.'];
        }
        $type = (string) ($link['type'] ?? '');
        $code = (string) ($link['code'] ?? $code);
        $accountEmail = self::normalizeEmail($email);

        if ($type === 'visa') {
            $row = PfVoyageStore::get($code);
            if (!$row || !is_array($row)) {
                return [
                    'ok' => true,
                    'title' => 'Demande Visa',
                    'code' => $code,
                    'type' => 'visa',
                    'status' => 'En cours',
                    'fields' => [
                        ['label' => 'Référence', 'value' => $code],
                        ['label' => 'Statut', 'value' => 'Dossier en attente / fiche indisponible'],
                    ],
                    'has_result' => false,
                ];
            }
            if ($accountEmail !== '') {
                /* Lien déjà enregistré : on affiche le récap même si e-mail divergé légèrement */
            }
            $fields = [
                ['label' => 'Référence', 'value' => $code],
                ['label' => 'Nom & prénom', 'value' => self::fullNameFromRow($row) ?: '—'],
                ['label' => 'E-mail', 'value' => (string) ($row['email'] ?? '—')],
                ['label' => 'Téléphone', 'value' => trim((string) ($row['dial'] ?? '') . ' ' . (string) ($row['telephone'] ?? '')) ?: '—'],
                ['label' => 'Destination', 'value' => (string) ($row['destination'] ?? $row['pays'] ?? '—')],
                ['label' => 'Type de visa', 'value' => (string) ($row['type_visa'] ?? '—')],
                ['label' => 'Type de voyage', 'value' => (string) ($row['type_voyage'] ?? '—')],
                ['label' => 'Offre', 'value' => (string) ($row['offre_code'] ?? '—')],
                ['label' => 'Date de dépôt', 'value' => self::formatDate((string) ($row['created_at'] ?? $link['linked_at'] ?? ''))],
                ['label' => 'Statut', 'value' => (string) ($row['status_label'] ?? $row['status'] ?? 'En cours')],
            ];
            $hasPdf = !empty($row['has_pdf']) || (method_exists('PfVoyageStore', 'pdfPath') && is_file(PfVoyageStore::pdfPath($code)));
            return [
                'ok' => true,
                'title' => 'Demande Visa',
                'code' => $code,
                'type' => 'visa',
                'status' => (string) ($row['status_label'] ?? 'En cours'),
                'fields' => $fields,
                'has_result' => $hasPdf,
            ];
        }

        if ($type === 'passeport') {
            $row = PfPasseportForms::adminDetail($code);
            if (!$row || !is_array($row)) {
                return [
                    'ok' => true,
                    'title' => 'Demande Passeport',
                    'code' => $code,
                    'type' => 'passeport',
                    'status' => 'En cours',
                    'fields' => [
                        ['label' => 'Référence', 'value' => $code],
                        ['label' => 'Statut', 'value' => 'Dossier en attente / fiche indisponible'],
                    ],
                    'has_result' => false,
                ];
            }
            $fields = [
                ['label' => 'Référence', 'value' => $code],
                ['label' => 'Formule', 'value' => (string) ($row['plan_label'] ?? $row['plan'] ?? '—')],
                ['label' => 'Nom & prénom', 'value' => (string) ($row['nom_complet'] ?? self::fullNameFromRow($row) ?: '—')],
                ['label' => 'E-mail', 'value' => (string) ($row['email'] ?? '—')],
                ['label' => 'Téléphone', 'value' => (string) ($row['telephone'] ?? '—')],
                ['label' => 'Date de naissance', 'value' => (string) ($row['date_naissance'] ?? '—')],
                ['label' => 'NIF', 'value' => (string) ($row['nif'] ?? '—')],
                ['label' => 'Localisation', 'value' => (string) ($row['localisation'] ?? '—')],
                ['label' => 'Date de dépôt', 'value' => self::formatDate((string) ($row['created_at'] ?? $link['linked_at'] ?? ''))],
                ['label' => 'Statut', 'value' => (string) ($row['status_label'] ?? 'En cours')],
            ];
            $hasPdf = !empty($row['has_pdf'])
                || (!empty($row['_pdf_path']) && is_file((string) $row['_pdf_path']))
                || (!empty($row['_application_path']) && is_file((string) $row['_application_path']));
            return [
                'ok' => true,
                'title' => 'Demande Passeport',
                'code' => $code,
                'type' => 'passeport',
                'status' => (string) ($row['status_label'] ?? 'En cours'),
                'fields' => $fields,
                'has_result' => $hasPdf,
            ];
        }

        if ($type === 'nif') {
            $row = PfNifStore::findByCode($code);
            if (!$row || !is_array($row)) {
                return [
                    'ok' => true,
                    'title' => 'Demande NIF',
                    'code' => $code,
                    'type' => 'nif',
                    'status' => 'En cours',
                    'fields' => [
                        ['label' => 'Référence', 'value' => $code],
                        ['label' => 'Statut', 'value' => 'Dossier en attente / fiche indisponible'],
                    ],
                    'has_result' => false,
                ];
            }
            $sum = self::summarizeLinked('nif', $code, $row, (string) ($link['linked_at'] ?? ''));
            $fields = [
                ['label' => 'Référence', 'value' => $code],
                ['label' => 'Nom & prénom', 'value' => (string) (($sum['nom'] ?? '') ?: ($row['nom'] ?? '—'))],
                ['label' => 'E-mail', 'value' => (string) ($row['email'] ?? '—')],
                ['label' => 'Téléphone', 'value' => (string) ($row['telephone'] ?? '—')],
                ['label' => 'NIF', 'value' => (string) ($row['nif_value'] ?? '—')],
                ['label' => 'Date de dépôt', 'value' => (string) ($sum['date'] ?? self::formatDate((string) ($link['linked_at'] ?? '')))],
                ['label' => 'Statut', 'value' => (string) ($sum['status'] ?? 'En cours')],
            ];
            return [
                'ok' => true,
                'title' => 'Demande NIF',
                'code' => $code,
                'type' => 'nif',
                'status' => (string) ($sum['status'] ?? 'En cours'),
                'fields' => $fields,
                'has_result' => trim((string) ($row['nif_value'] ?? '')) !== '',
            ];
        }

        return ['ok' => false, 'message' => 'Type de dossier inconnu.'];
    }

    /**
     * Chemin PDF résultat pour un dossier lié (visa / passeport).
     */
    public static function resultPdfPathForUser(int $userId, string $email, string $code): ?array
    {
        require_once __DIR__ . '/PfVoyageStore.php';
        require_once __DIR__ . '/PfPasseportForms.php';
        $link = self::findLink($userId, $code);
        if ($link === null) {
            return null;
        }
        $type = (string) ($link['type'] ?? '');
        $code = (string) ($link['code'] ?? $code);
        if ($type === 'visa') {
            $path = PfVoyageStore::pdfPath($code);
            if (!is_file($path)) {
                try {
                    $path = PfVoyageStore::ensurePdf($code);
                } catch (Throwable $e) {
                    $path = '';
                }
            }
            if ($path !== '' && is_file($path)) {
                return ['path' => $path, 'filename' => $code . '-reservation.pdf', 'type' => 'visa'];
            }
            return null;
        }
        if ($type === 'passeport') {
            $row = PfPasseportForms::adminDetail($code);
            if (!$row) {
                return null;
            }
            foreach (['_pdf_path', '_application_path', 'pdf_path'] as $k) {
                $path = trim((string) ($row[$k] ?? ''));
                if ($path !== '' && is_file($path)) {
                    return ['path' => $path, 'filename' => $code . '-passeport.pdf', 'type' => 'passeport'];
                }
            }
        }
        return null;
    }
}
