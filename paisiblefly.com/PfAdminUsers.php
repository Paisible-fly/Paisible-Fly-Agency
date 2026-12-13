<?php
/**
 * Comptes administrateurs — invitations + mots de passe.
 * Stockage : generated/admin-users.json
 */
class PfAdminUsers
{
    public const ACCESS_FULL = 'full';
    public const ACCESS_GESTION = 'gestion';
    public const ACCESS_LECTURE = 'lecture';
    public const INVITE_TTL = 172800; /* 48 h */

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

    public static function storePath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/admin-users.json';
    }

    /** @return array{users:array<int,array>} */
    public static function load($cfg = null): array
    {
        $path = self::storePath($cfg);
        if (!is_file($path)) {
            return ['users' => []];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return ['users' => []];
        }
        $users = isset($raw['users']) && is_array($raw['users']) ? $raw['users'] : [];
        return ['users' => array_values($users)];
    }

    public static function save(array $data, $cfg = null): bool
    {
        $users = isset($data['users']) && is_array($data['users']) ? array_values($data['users']) : [];
        return (bool) @file_put_contents(
            self::storePath($cfg),
            json_encode(['users' => $users], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    public static function accessLabels(): array
    {
        return [
            self::ACCESS_FULL => 'Accès complet',
            self::ACCESS_GESTION => 'Gestion dossiers',
            self::ACCESS_LECTURE => 'Lecture seule',
        ];
    }

    public static function normalizeAccess(string $access): string
    {
        $access = strtolower(trim($access));
        $ok = [self::ACCESS_FULL, self::ACCESS_GESTION, self::ACCESS_LECTURE];
        return in_array($access, $ok, true) ? $access : self::ACCESS_LECTURE;
    }

    public static function publicRow(array $u): array
    {
        $labels = self::accessLabels();
        $access = self::normalizeAccess((string) ($u['access'] ?? self::ACCESS_LECTURE));
        return [
            'id' => (string) ($u['id'] ?? ''),
            'name' => (string) ($u['name'] ?? ''),
            'role' => (string) ($u['role'] ?? ''),
            'access' => $access,
            'access_label' => $labels[$access] ?? $access,
            'phone' => (string) ($u['phone'] ?? ''),
            'email' => (string) ($u['email'] ?? ''),
            'active' => !empty($u['active']),
            'has_password' => !empty($u['password_hash']),
            'invite_pending' => empty($u['password_hash']) && !empty($u['invite_token']),
            'created_at' => (string) ($u['created_at'] ?? ''),
            'password_set_at' => (string) ($u['password_set_at'] ?? ''),
        ];
    }

    /** @return array<int,array> */
    public static function listPublic($cfg = null): array
    {
        $out = [];
        foreach (self::load($cfg)['users'] as $u) {
            if (!is_array($u)) {
                continue;
            }
            $out[] = self::publicRow($u);
        }
        return $out;
    }

    public static function findById(string $id, $cfg = null): ?array
    {
        $id = trim($id);
        if ($id === '') {
            return null;
        }
        foreach (self::load($cfg)['users'] as $u) {
            if (is_array($u) && (string) ($u['id'] ?? '') === $id) {
                return $u;
            }
        }
        return null;
    }

    public static function findByEmail(string $email, $cfg = null): ?array
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        foreach (self::load($cfg)['users'] as $u) {
            if (!is_array($u)) {
                continue;
            }
            if (strcasecmp((string) ($u['email'] ?? ''), $email) === 0) {
                return $u;
            }
        }
        return null;
    }

    public static function findByInviteToken(string $token, $cfg = null): ?array
    {
        $token = preg_replace('/[^a-f0-9]/', '', strtolower($token));
        if (strlen($token) < 32) {
            return null;
        }
        foreach (self::load($cfg)['users'] as $u) {
            if (!is_array($u)) {
                continue;
            }
            if (!hash_equals((string) ($u['invite_token'] ?? ''), $token)) {
                continue;
            }
            $exp = (int) ($u['invite_expires'] ?? 0);
            if ($exp > 0 && $exp < time()) {
                return null;
            }
            return $u;
        }
        return null;
    }

    /**
     * @return array{ok:bool,message:string,user?:array,invite_url?:string,mail_sent?:bool}
     */
    public static function createAndInvite(array $input, $cfg = null): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $role = trim((string) ($input['role'] ?? ''));
        $access = self::normalizeAccess((string) ($input['access'] ?? self::ACCESS_LECTURE));
        $phone = trim((string) ($input['phone'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));

        if ($name === '') {
            return ['ok' => false, 'message' => 'Le nom est obligatoire.'];
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'E-mail administrateur invalide.'];
        }
        if (self::findByEmail($email, $cfg)) {
            return ['ok' => false, 'message' => 'Cet e-mail est déjà enregistré comme administrateur.'];
        }

        $token = bin2hex(random_bytes(24));
        $id = bin2hex(random_bytes(8));
        $user = [
            'id' => $id,
            'name' => $name,
            'role' => $role !== '' ? $role : 'Administrateur',
            'access' => $access,
            'phone' => $phone,
            'email' => $email,
            'password_hash' => '',
            'active' => true,
            'invite_token' => $token,
            'invite_expires' => time() + self::INVITE_TTL,
            'created_at' => date('c'),
            'password_set_at' => '',
        ];

        $data = self::load($cfg);
        $data['users'][] = $user;
        if (!self::save($data, $cfg)) {
            return ['ok' => false, 'message' => 'Impossible d’enregistrer l’administrateur.'];
        }

        $inviteUrl = self::inviteUrl($token);
        $mailSent = self::sendInviteMail($user, $inviteUrl);

        return [
            'ok' => true,
            'message' => $mailSent
                ? 'Administrateur ajouté — e-mail d’invitation envoyé à ' . $email . '.'
                : 'Administrateur ajouté, mais l’e-mail d’invitation a échoué. Utilisez « Renvoyer l’invitation ».',
            'user' => self::publicRow($user),
            'invite_url' => $inviteUrl,
            'mail_sent' => $mailSent,
        ];
    }

    /**
     * @return array{ok:bool,message:string,mail_sent?:bool}
     */
    public static function resendInvite(string $id, $cfg = null): array
    {
        $data = self::load($cfg);
        $found = false;
        $user = null;
        foreach ($data['users'] as &$u) {
            if (!is_array($u) || (string) ($u['id'] ?? '') !== $id) {
                continue;
            }
            if (empty($u['active'])) {
                return ['ok' => false, 'message' => 'Ce compte est désactivé.'];
            }
            $u['invite_token'] = bin2hex(random_bytes(24));
            $u['invite_expires'] = time() + self::INVITE_TTL;
            $user = $u;
            $found = true;
            break;
        }
        unset($u);
        if (!$found || !is_array($user)) {
            return ['ok' => false, 'message' => 'Administrateur introuvable.'];
        }
        if (!self::save($data, $cfg)) {
            return ['ok' => false, 'message' => 'Échec d’enregistrement.'];
        }
        $url = self::inviteUrl((string) $user['invite_token']);
        $mailSent = self::sendInviteMail($user, $url);
        return [
            'ok' => true,
            'message' => $mailSent
                ? 'Invitation renvoyée à ' . $user['email'] . '.'
                : 'Échec d’envoi de l’e-mail d’invitation.',
            'mail_sent' => $mailSent,
        ];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function setActive(string $id, bool $active, $cfg = null): array
    {
        $data = self::load($cfg);
        $found = false;
        foreach ($data['users'] as &$u) {
            if (!is_array($u) || (string) ($u['id'] ?? '') !== $id) {
                continue;
            }
            $u['active'] = $active;
            $found = true;
            break;
        }
        unset($u);
        if (!$found) {
            return ['ok' => false, 'message' => 'Administrateur introuvable.'];
        }
        self::save($data, $cfg);
        return ['ok' => true, 'message' => $active ? 'Compte activé.' : 'Compte désactivé.'];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function delete(string $id, $cfg = null): array
    {
        $data = self::load($cfg);
        $before = count($data['users']);
        $data['users'] = array_values(array_filter($data['users'], static function ($u) use ($id) {
            return !(is_array($u) && (string) ($u['id'] ?? '') === $id);
        }));
        if (count($data['users']) === $before) {
            return ['ok' => false, 'message' => 'Administrateur introuvable.'];
        }
        self::save($data, $cfg);
        return ['ok' => true, 'message' => 'Administrateur supprimé.'];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function setPasswordWithToken(string $token, string $password, string $confirm, $cfg = null): array
    {
        if (strlen($password) < 8) {
            return ['ok' => false, 'message' => 'Le mot de passe doit contenir au moins 8 caractères.'];
        }
        if (!hash_equals($password, $confirm)) {
            return ['ok' => false, 'message' => 'La confirmation ne correspond pas au mot de passe.'];
        }
        $user = self::findByInviteToken($token, $cfg);
        if (!$user) {
            return ['ok' => false, 'message' => 'Lien invalide ou expiré. Demandez une nouvelle invitation.'];
        }
        if (empty($user['active'])) {
            return ['ok' => false, 'message' => 'Ce compte est désactivé.'];
        }

        $data = self::load($cfg);
        foreach ($data['users'] as &$u) {
            if (!is_array($u) || (string) ($u['id'] ?? '') !== (string) $user['id']) {
                continue;
            }
            $u['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $u['password_set_at'] = date('c');
            $u['invite_token'] = '';
            $u['invite_expires'] = 0;
            break;
        }
        unset($u);
        self::save($data, $cfg);
        return [
            'ok' => true,
            'message' => 'Mot de passe enregistré. Vous pouvez vous connecter sur la page admin.',
        ];
    }

    /**
     * @return array{ok:bool,message?:string,user?:array}
     */
    public static function verifyLogin(string $email, string $password, $cfg = null): array
    {
        $user = self::findByEmail($email, $cfg);
        if (!$user) {
            return ['ok' => false, 'message' => 'E-mail ou mot de passe incorrect.'];
        }
        if (empty($user['active'])) {
            return ['ok' => false, 'message' => 'Ce compte administrateur est désactivé.'];
        }
        if (empty($user['password_hash'])) {
            return ['ok' => false, 'message' => 'Compte non activé. Ouvrez le lien reçu par e-mail pour créer votre mot de passe.'];
        }
        if (!password_verify($password, (string) $user['password_hash'])) {
            return ['ok' => false, 'message' => 'E-mail ou mot de passe incorrect.'];
        }
        return ['ok' => true, 'user' => $user];
    }

    public static function masterPassPath($cfg = null): string
    {
        return self::generatedDir($cfg) . '/admin-master-pass.json';
    }

    /** Mot de passe maître (compte principal) — hash dans generated si modifié. */
    public static function verifyMasterPassword(string $password, string $configFallback, $cfg = null): bool
    {
        $path = self::masterPassPath($cfg);
        if (is_file($path)) {
            $raw = json_decode((string) @file_get_contents($path), true);
            $hash = is_array($raw) ? (string) ($raw['password_hash'] ?? '') : '';
            if ($hash !== '') {
                return password_verify($password, $hash);
            }
        }
        return hash_equals($configFallback, $password);
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function changeMasterPassword(string $current, string $newPass, string $confirm, string $configFallback, $cfg = null): array
    {
        if (!self::verifyMasterPassword($current, $configFallback, $cfg)) {
            return ['ok' => false, 'message' => 'Mot de passe actuel incorrect.'];
        }
        if (strlen($newPass) < 8) {
            return ['ok' => false, 'message' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.'];
        }
        if (!hash_equals($newPass, $confirm)) {
            return ['ok' => false, 'message' => 'La confirmation ne correspond pas.'];
        }
        $ok = (bool) @file_put_contents(
            self::masterPassPath($cfg),
            json_encode([
                'password_hash' => password_hash($newPass, PASSWORD_DEFAULT),
                'updated_at' => date('c'),
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
        return $ok
            ? ['ok' => true, 'message' => 'Mot de passe principal mis à jour.']
            : ['ok' => false, 'message' => 'Impossible d’enregistrer le nouveau mot de passe.'];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function changeOwnPassword(string $userId, string $current, string $newPass, string $confirm, $cfg = null): array
    {
        if (strlen($newPass) < 8) {
            return ['ok' => false, 'message' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.'];
        }
        if (!hash_equals($newPass, $confirm)) {
            return ['ok' => false, 'message' => 'La confirmation ne correspond pas.'];
        }
        $user = self::findById($userId, $cfg);
        if (!$user || empty($user['password_hash'])) {
            return ['ok' => false, 'message' => 'Compte introuvable ou non activé.'];
        }
        if (!password_verify($current, (string) $user['password_hash'])) {
            return ['ok' => false, 'message' => 'Mot de passe actuel incorrect.'];
        }
        $data = self::load($cfg);
        foreach ($data['users'] as &$u) {
            if (!is_array($u) || (string) ($u['id'] ?? '') !== $userId) {
                continue;
            }
            $u['password_hash'] = password_hash($newPass, PASSWORD_DEFAULT);
            $u['password_set_at'] = date('c');
            break;
        }
        unset($u);
        self::save($data, $cfg);
        return ['ok' => true, 'message' => 'Mot de passe mis à jour.'];
    }

    public static function inviteUrl(string $token): string
    {
        return 'https://paisiblefly.com/admin-set-password.php?token=' . rawurlencode($token);
    }

    public static function sendInviteMail(array $user, string $inviteUrl): bool
    {
        $email = (string) ($user['email'] ?? '');
        $name = (string) ($user['name'] ?? 'Administrateur');
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $mailLib = __DIR__ . '/PfMail.php';
        $tplLib = __DIR__ . '/PfMailTemplates.php';
        if (!is_file($mailLib) || !is_file($tplLib)) {
            return false;
        }
        try {
            require_once $mailLib;
            require_once $tplLib;
            $labels = self::accessLabels();
            $access = self::normalizeAccess((string) ($user['access'] ?? ''));
            $tpl = PfMailTemplates::adminInvite(
                $name,
                (string) ($user['role'] ?? 'Administrateur'),
                $labels[$access] ?? $access,
                $inviteUrl
            );
            PfMail::sendHtml(
                $email,
                $name,
                $tpl['subject'],
                $tpl['html'],
                [
                    'nom_complet' => $name,
                    'login_url' => $inviteUrl,
                ]
            );
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function sessionCanManageAdmins(): bool
    {
        if (empty($_SESSION['pf_admin_msg'])) {
            return false;
        }
        /* Compte maître (ancien login) */
        if (!empty($_SESSION['pf_admin_is_owner'])) {
            return true;
        }
        $access = (string) ($_SESSION['pf_admin_access'] ?? '');
        return $access === self::ACCESS_FULL;
    }
}
