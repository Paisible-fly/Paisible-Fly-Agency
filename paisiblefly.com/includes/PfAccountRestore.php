<?php
/**
 * Restauration / réactivation d’un compte bourse radié.
 * Travaille avec le journal PfAccountDelete (deleted-accounts.json) s’il est présent.
 */
class PfAccountRestore
{
    public const LOGIN_URL = 'https://paisiblefly.com/verification-etudiant.php';

    /**
     * @return array{ok:bool,message?:string,mail_sent?:bool,wa_sent?:bool,sms_sent?:bool,profil?:array}
     */
    public static function restoreAndNotify(string $dossier, $cfg = null): array
    {
        $dossier = self::normalizeDossier($dossier);
        if ($dossier === '') {
            return ['ok' => false, 'message' => 'Numéro de dossier invalide.'];
        }

        if (is_file(__DIR__ . '/PfAccountDelete.php')) {
            require_once __DIR__ . '/PfAccountDelete.php';
        }

        $row = self::findDeletedRow($dossier, $cfg);
        if ($row === null) {
            return ['ok' => false, 'message' => 'Ce dossier n’apparaît pas dans les comptes supprimés.'];
        }

        $profil = [
            'dossier' => $dossier,
            'nom_complet' => trim((string) ($row['nom_complet'] ?? $row['nom'] ?? 'Candidat')),
            'email' => trim((string) ($row['email'] ?? '')),
            'telephone' => trim((string) ($row['telephone'] ?? $row['phone'] ?? '')),
        ];

        /* Restaurer archive fichier si présente */
        self::restoreArchiveFiles($dossier, $cfg);

        /* Retirer du journal des radiés */
        if (!self::removeFromDeletedJournal($dossier, $cfg)) {
            return ['ok' => false, 'message' => 'Impossible de retirer le dossier du journal des suppressions.'];
        }

        /* Réactiver meta / flags si possible */
        self::reactivateMetaFlags($dossier, $cfg);

        /* Compléter téléphone / e-mail depuis la meta dossier si absents du journal */
        $fromMeta = self::loadDossierContacts($dossier, $cfg);
        if ($profil['telephone'] === '' && $fromMeta['telephone'] !== '') {
            $profil['telephone'] = $fromMeta['telephone'];
        }
        if ($profil['email'] === '' && $fromMeta['email'] !== '') {
            $profil['email'] = $fromMeta['email'];
        }
        if ($profil['nom_complet'] === 'Candidat' && $fromMeta['nom'] !== '') {
            $profil['nom_complet'] = $fromMeta['nom'];
        }

        $mailSent = false;
        $waSent = false;
        $smsSent = false;
        $errors = [];

        $email = $profil['email'];
        $nom = $profil['nom_complet'] !== '' ? $profil['nom_complet'] : 'Candidat';
        $phone = $profil['telephone'];

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                $mailSent = self::sendActivationEmail($email, $nom, $dossier, $cfg);
            } catch (Throwable $e) {
                $errors[] = 'mail: ' . $e->getMessage();
            }
        } else {
            $errors[] = 'mail: adresse absente ou invalide';
        }

        if ($phone !== '') {
            try {
                $waSent = self::sendActivationWhatsApp($phone, $nom, $dossier, $cfg);
            } catch (Throwable $e) {
                $errors[] = 'wa: ' . $e->getMessage();
            }
            try {
                $smsSent = self::sendActivationSms($phone, $dossier);
            } catch (Throwable $e) {
                $errors[] = 'sms: ' . $e->getMessage();
            }
        } else {
            $errors[] = 'téléphone absent (WhatsApp/SMS non envoyés)';
        }

        if (is_file(__DIR__ . '/PfAdminNotif.php')) {
            require_once __DIR__ . '/PfAdminNotif.php';
            if (class_exists('PfAdminNotif', false)) {
                PfAdminNotif::push([
                    'id' => 'account:restore:' . $dossier . ':' . date('YmdHis'),
                    'type' => 'account_restore',
                    'title' => 'Compte bourse réactivé',
                    'body' => $dossier . ' · ' . $nom . ' · ' . $email,
                    'unread' => true,
                ]);
            }
        }

        $msg = 'Compte ' . $dossier . ' restauré et activé.';
        if ($mailSent) {
            $msg .= ' E-mail envoyé.';
        }
        if ($waSent) {
            $msg .= ' WhatsApp envoyé.';
        }
        if ($smsSent) {
            $msg .= ' SMS envoyé.';
        }
        if ($errors !== []) {
            $msg .= ' Notes : ' . implode(' · ', $errors);
        }

        return [
            'ok' => true,
            'message' => $msg,
            'mail_sent' => $mailSent,
            'wa_sent' => $waSent,
            'sms_sent' => $smsSent,
            'profil' => $profil,
        ];
    }

    public static function normalizeDossier(string $dossier): string
    {
        $d = strtoupper(trim($dossier));
        $d = preg_replace('/[^A-Z0-9\-]/', '', $d) ?? '';
        if (!preg_match('/^B-\d{3}-\d{3}$/', $d)) {
            return '';
        }
        return $d;
    }

    /** @return array<string,mixed>|null */
    private static function findDeletedRow(string $dossier, $cfg = null): ?array
    {
        if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'listDeleted')) {
            foreach (PfAccountDelete::listDeleted($cfg) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $d = self::normalizeDossier((string) ($row['dossier'] ?? ''));
                if ($d === $dossier) {
                    return $row;
                }
            }
        }
        foreach (self::loadJournal($cfg) as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (self::normalizeDossier((string) ($row['dossier'] ?? '')) === $dossier) {
                return $row;
            }
        }
        return null;
    }

    private static function removeFromDeletedJournal(string $dossier, $cfg = null): bool
    {
        if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'undelete')) {
            try {
                $r = PfAccountDelete::undelete($dossier, $cfg);
                if (is_array($r) && array_key_exists('ok', $r)) {
                    return !empty($r['ok']);
                }
                if ($r === true) {
                    return true;
                }
            } catch (Throwable $e) {
                /* fallback journal */
            }
        }

        $path = self::journalPath($cfg);
        if (!is_file($path)) {
            return false;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        $list = [];
        if (is_array($raw)) {
            if (isset($raw['items']) && is_array($raw['items'])) {
                $list = $raw['items'];
                $wrap = 'items';
            } elseif ($raw !== [] && array_keys($raw) === range(0, count($raw) - 1)) {
                $list = $raw;
                $wrap = null;
            } else {
                /* map dossier => row */
                if (isset($raw[$dossier])) {
                    unset($raw[$dossier]);
                    return (bool) @file_put_contents($path, json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
                }
                return false;
            }
        } else {
            return false;
        }

        $kept = [];
        $found = false;
        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (self::normalizeDossier((string) ($row['dossier'] ?? '')) === $dossier) {
                $found = true;
                continue;
            }
            $kept[] = $row;
        }
        if (!$found) {
            return false;
        }
        $out = $wrap === 'items' ? ['items' => $kept] : $kept;
        return (bool) @file_put_contents($path, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    private static function restoreArchiveFiles(string $dossier, $cfg = null): void
    {
        $gen = self::generatedDir($cfg);
        $candidates = [
            $gen . '/deleted-archive/' . $dossier,
            $gen . '/deleted-archives/' . $dossier,
            $gen . '/account-delete/' . $dossier,
        ];
        foreach ($candidates as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (@glob($dir . '/*') ?: [] as $file) {
                $base = basename($file);
                if (is_file($file) && preg_match('/\.json$/i', $base)) {
                    $dest = $gen . '/' . $base;
                    if (!is_file($dest)) {
                        @copy($file, $dest);
                    }
                }
            }
        }
        /* Snapshot JSON unique */
        foreach ([
            $gen . '/deleted-archive/' . $dossier . '.json',
            $gen . '/deleted-archives/' . $dossier . '.json',
        ] as $snap) {
            if (!is_file($snap)) {
                continue;
            }
            $data = json_decode((string) @file_get_contents($snap), true);
            if (!is_array($data)) {
                continue;
            }
            if (!empty($data['meta']) && is_array($data['meta'])) {
                @file_put_contents(
                    $gen . '/meta_' . $dossier . '.json',
                    json_encode($data['meta'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                    LOCK_EX
                );
            }
            if (!empty($data['files']) && is_array($data['files'])) {
                foreach ($data['files'] as $rel => $content) {
                    $rel = ltrim(str_replace('\\', '/', (string) $rel), '/');
                    if ($rel === '' || strpos($rel, '..') !== false) {
                        continue;
                    }
                    $dest = $gen . '/' . $rel;
                    $parent = dirname($dest);
                    if (!is_dir($parent)) {
                        @mkdir($parent, 0755, true);
                    }
                    if (is_string($content)) {
                        @file_put_contents($dest, $content, LOCK_EX);
                    }
                }
            }
        }
    }

    private static function reactivateMetaFlags(string $dossier, $cfg = null): void
    {
        $gen = self::generatedDir($cfg);
        $paths = [
            $gen . '/meta_' . $dossier . '.json',
            $gen . '/rappels/' . $dossier . '.json',
        ];
        if (is_file(__DIR__ . '/PfMail.php')) {
            require_once __DIR__ . '/PfMail.php';
            if (class_exists('PfMail', false) && method_exists('PfMail', 'metaPath')) {
                $paths[] = PfMail::metaPath($dossier);
            }
        }
        foreach ($paths as $path) {
            if (!is_file($path)) {
                continue;
            }
            $meta = json_decode((string) @file_get_contents($path), true);
            if (!is_array($meta)) {
                continue;
            }
            unset($meta['deleted'], $meta['is_deleted'], $meta['account_deleted']);
            if (isset($meta['mails']) && is_array($meta['mails'])) {
                unset($meta['mails']['account_deleted'], $meta['mails']['deleted']);
                $meta['mails']['account_restored_at'] = date('c');
            }
            $meta['account_restored_at'] = date('c');
            $meta['account_active'] = true;
            @file_put_contents($path, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        }
    }

    private static function sendActivationEmail(string $email, string $nom, string $dossier, $cfg = null): bool
    {
        if (!is_file(__DIR__ . '/PfMail.php')) {
            return false;
        }
        require_once __DIR__ . '/PfMail.php';
        if (!class_exists('PfMail', false) || !method_exists('PfMail', 'sendHtml')) {
            return false;
        }
        $safeNom = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
        $safeDossier = htmlspecialchars($dossier, ENT_QUOTES, 'UTF-8');
        $login = self::LOGIN_URL;
        $btn = 'display:inline-block;background:#0b3d6e;color:#ffffff;text-decoration:none;'
            . 'padding:14px 28px;border-radius:10px;font-weight:700;font-size:16px;';
        $html = '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:0 auto;color:#0f172a">'
            . '<div style="background:linear-gradient(135deg,#0b3d6e,#1d4ed8);color:#fff;padding:22px 24px;border-radius:14px 14px 0 0">'
            . '<div style="font-size:13px;opacity:.9">Paisible Fly – Agency</div>'
            . '<h1 style="margin:8px 0 0;font-size:22px">Compte réactivé</h1>'
            . '</div>'
            . '<div style="border:1px solid #e2e8f0;border-top:0;padding:24px;border-radius:0 0 14px 14px;background:#fff">'
            . '<p>Bonjour <strong>' . $safeNom . '</strong>,</p>'
            . '<p>Bonne nouvelle : votre compte bourse <strong>' . $safeDossier . '</strong> a été '
            . '<strong>restauré et activé</strong> par notre équipe.</p>'
            . '<p>Vous pouvez dès maintenant vous reconnecter à votre espace étudiant :</p>'
            . '<p style="text-align:center;margin:28px 0">'
            . '<a href="' . htmlspecialchars($login, ENT_QUOTES, 'UTF-8') . '" style="' . $btn . '">Se connecter</a>'
            . '</p>'
            . '<p style="font-size:13px;color:#64748b">Lien direct :<br>'
            . '<a href="' . htmlspecialchars($login, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($login, ENT_QUOTES, 'UTF-8') . '</a></p>'
            . '<p>À très bientôt,<br><strong>L’équipe Paisible Fly</strong></p>'
            . '</div></div>';

        $subject = 'Compte ' . $dossier . ' réactivé — reconnectez-vous';
        return (bool) PfMail::sendHtml($email, $nom, $subject, $html, []);
    }

    private static function sendActivationWhatsApp(string $phone, string $nom, string $dossier, $cfg = null): bool
    {
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return false;
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!class_exists('PfUnipile', false) || !method_exists('PfUnipile', 'startChatByPhone')) {
            return false;
        }
        $nameBit = trim($nom) !== '' ? (' ' . trim($nom)) : '';
        $text = "Bonjour{$nameBit} !\n\n"
            . "✅ Votre compte bourse {$dossier} a été restauré et activé.\n\n"
            . "Reconnectez-vous dès maintenant :\n"
            . "👉 " . self::LOGIN_URL . "\n\n"
            . "— Paisible Fly – Agency";
        $r = PfUnipile::startChatByPhone($phone, $text, '', $cfg);
        if (!empty($r['ok'])) {
            return true;
        }
        /* Fallback : chat connu */
        if (method_exists('PfUnipile', 'sendChatMessage') && !empty($r['chat_id'])) {
            $s = PfUnipile::sendChatMessage((string) $r['chat_id'], $text, (string) ($r['account_id'] ?? ''), $cfg);
            return !empty($s['ok']);
        }
        return false;
    }

    /** @return array{telephone:string,email:string,nom:string} */
    private static function loadDossierContacts(string $dossier, $cfg = null): array
    {
        $out = ['telephone' => '', 'email' => '', 'nom' => ''];
        if (is_file(__DIR__ . '/PfMail.php')) {
            require_once __DIR__ . '/PfMail.php';
            if (class_exists('PfMail', false) && method_exists('PfMail', 'loadMeta')) {
                try {
                    $meta = PfMail::loadMeta($dossier);
                    if (is_array($meta)) {
                        $out['telephone'] = trim((string) ($meta['telephone'] ?? $meta['phone'] ?? $meta['whatsapp'] ?? ''));
                        $out['email'] = trim((string) ($meta['email'] ?? ''));
                        $out['nom'] = trim((string) ($meta['nom_complet'] ?? $meta['nom'] ?? ''));
                        if ($out['telephone'] === '' && !empty($meta['profil']) && is_array($meta['profil'])) {
                            $out['telephone'] = trim((string) ($meta['profil']['telephone'] ?? $meta['profil']['phone'] ?? ''));
                        }
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }
        return $out;
    }

    private static function sendActivationSms(string $phone, string $dossier): bool
    {
        /* Un seul SMS court — pas de second envoi */
        $text = 'Paisible Fly: compte ' . $dossier . ' reactive. Connexion: ' . self::LOGIN_URL;
        if (is_file(__DIR__ . '/PfInfobip.php')) {
            require_once __DIR__ . '/PfInfobip.php';
            if (class_exists('PfInfobip', false) && method_exists('PfInfobip', 'sendSms')) {
                $r = PfInfobip::sendSms($phone, $text);
                return !empty($r['success']) || !empty($r['ok']);
            }
        }
        if (is_file(__DIR__ . '/PfOtp.php')) {
            require_once __DIR__ . '/PfOtp.php';
            /* Pas d’API générique SMS hors OTP — tenter Infobip via reflection n’est pas souhaitable */
        }
        return false;
    }

    /** @return list<array<string,mixed>> */
    private static function loadJournal($cfg = null): array
    {
        $path = self::journalPath($cfg);
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return [];
        }
        if (isset($raw['items']) && is_array($raw['items'])) {
            return $raw['items'];
        }
        if ($raw !== [] && array_keys($raw) === range(0, count($raw) - 1)) {
            return $raw;
        }
        $out = [];
        foreach ($raw as $k => $v) {
            if (is_array($v)) {
                if (!isset($v['dossier'])) {
                    $v['dossier'] = $k;
                }
                $out[] = $v;
            }
        }
        return $out;
    }

    private static function journalPath($cfg = null): string
    {
        $gen = self::generatedDir($cfg);
        foreach ([
            $gen . '/deleted-accounts.json',
            $gen . '/account-deleted.json',
            $gen . '/supprimes.json',
        ] as $p) {
            if (is_file($p)) {
                return $p;
            }
        }
        if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'journalPath')) {
            try {
                return (string) PfAccountDelete::journalPath($cfg);
            } catch (Throwable $e) {
                /* fallback */
            }
        }
        return $gen . '/deleted-accounts.json';
    }

    private static function generatedDir($cfg = null): string
    {
        if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'generatedDir')) {
            return rtrim((string) PfAccountDelete::generatedDir($cfg), '/\\');
        }
        $dir = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        }
        return rtrim($dir, '/\\');
    }
}
