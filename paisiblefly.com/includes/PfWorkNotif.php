<?php
/**
 * Notifications Work, une ligne par compte AT/AB.
 * Fichier : generated/work-notifications.json
 */
class PfWorkNotif
{
    public static function storePath(): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        $cfgFile = $root . '/config/config.php';
        if (is_file($cfgFile)) {
            try {
                $cfg = require $cfgFile;
                if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
                    $dir = (string) $cfg['paths']['generated'];
                }
            } catch (Throwable $e) {
            }
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/work-notifications.json';
    }

    /** @return array<int,array> */
    public static function all(): array
    {
        $path = self::storePath();
        if (!is_file($path)) {
            return array();
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? $raw : array();
    }

    /** @return array<int,array> */
    public static function forAgent(string $agent): array
    {
        $agent = strtoupper(trim($agent));
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
            return array();
        }
        $out = array();
        foreach (self::all() as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (strtoupper(trim((string) ($row['agent'] ?? ''))) !== $agent) {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    public static function push(string $agent, string $title, string $body, string $id): bool
    {
        $agent = strtoupper(trim($agent));
        $body = trim($body);
        $id = trim($id);
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent) || $body === '' || $id === '') {
            return false;
        }
        $list = self::all();
        foreach ($list as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $id && strtoupper((string) ($row['agent'] ?? '')) === $agent) {
                return true;
            }
        }
        array_unshift($list, array(
            'id' => $id,
            'agent' => $agent,
            'dossier' => '',
            'title' => $title !== '' ? $title : 'Notification',
            'body' => $body,
            'at' => date('c'),
            'unread' => true,
        ));
        if (count($list) > 400) {
            $list = array_slice($list, 0, 400);
        }
        return self::write($list);
    }

    public static function pushForm(string $agent, string $dossier, bool $shared): bool
    {
        $agent = strtoupper(trim($agent));
        $dossier = strtoupper(trim($dossier));
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
            return false;
        }
        $kind = self::kindOf($dossier);
        $body = self::bodyFor($kind, $dossier, $shared);
        if ($kind === '' || $body === '') {
            return false;
        }
        $id = 'wn:' . $kind . ':' . $dossier;
        $list = self::all();
        foreach ($list as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $id && strtoupper((string) ($row['agent'] ?? '')) === $agent) {
                return true;
            }
        }
        array_unshift($list, array(
            'id' => $id,
            'agent' => $agent,
            'dossier' => $dossier,
            'title' => self::titleFor($kind),
            'body' => $body,
            'at' => date('c'),
            'unread' => true,
        ));
        if (count($list) > 400) {
            $list = array_slice($list, 0, 400);
        }
        return self::write($list);
    }

    public static function markRead(string $agent, string $id): bool
    {
        $agent = strtoupper(trim($agent));
        $id = trim($id);
        if ($id === '' || !preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
            return false;
        }
        $list = self::all();
        $changed = false;
        foreach ($list as $i => $row) {
            if (!is_array($row) || (string) ($row['id'] ?? '') !== $id) {
                continue;
            }
            if (strtoupper(trim((string) ($row['agent'] ?? ''))) !== $agent) {
                continue;
            }
            if (empty($row['unread'])) {
                return true;
            }
            $list[$i]['unread'] = false;
            $changed = true;
        }
        return $changed ? self::write($list) : true;
    }

    public static function markAllRead(string $agent): bool
    {
        $agent = strtoupper(trim($agent));
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
            return false;
        }
        $list = self::all();
        $changed = false;
        foreach ($list as $i => $row) {
            if (!is_array($row) || empty($row['unread'])) {
                continue;
            }
            if (strtoupper(trim((string) ($row['agent'] ?? ''))) !== $agent) {
                continue;
            }
            $list[$i]['unread'] = false;
            $changed = true;
        }
        return $changed ? self::write($list) : true;
    }

    private static function kindOf(string $dossier): string
    {
        if (preg_match('/^N-\d{3}-\d{3}$/', $dossier)) {
            return 'nif';
        }
        if (preg_match('/^V-\d{3}-\d{3}$/', $dossier)) {
            return 'visa';
        }
        if (preg_match('/^TV-\d{3}-\d{3}$/', $dossier)) {
            return 'tombola';
        }
        if (preg_match('/^(PB|PP|PS|PC)-\d{3}-\d{3}$/', $dossier)) {
            return 'passeport';
        }
        return '';
    }

    private static function titleFor(string $kind): string
    {
        if ($kind === 'nif') {
            return 'Demande NIF';
        }
        if ($kind === 'passeport') {
            return 'Demande Passeport';
        }
        if ($kind === 'visa') {
            return 'Demande Visa';
        }
        if ($kind === 'tombola') {
            return 'Tombola Visa';
        }
        return 'Notification';
    }

    private static function bodyFor(string $kind, string $dossier, bool $shared): string
    {
        if ($kind === 'nif') {
            return $shared
                ? 'Votre lien de demande NIF partagé a été soumis et enregistré sous le N° ' . $dossier
                : 'Le formulaire demande NIF a été envoyé avec succès pour le dossier est ' . $dossier;
        }
        if ($kind === 'passeport') {
            return $shared
                ? 'Le dossier ' . $dossier . ' a été enregistré depuis votre lien partagé pour demande Passeport.'
                : 'Formulaire demande Passeport est enregistré sous le numéro dossier ' . $dossier;
        }
        if ($kind === 'visa') {
            return $shared
                ? 'L\'enregistrement du N° ' . $dossier . ' viens d\'être soumis via votre lien partagé pour Assistance Visa'
                : 'Le formulaire demande de Visa est bien envoyé avec succès pour le dossier est ' . $dossier;
        }
        if ($kind === 'tombola') {
            return $shared
                ? 'Un candidat bien s\'incrire au Jeu Concours Tombola Visa sous le N° ' . $dossier . ' avec votre lien partagé.'
                : 'La soumission de Jeux Concours Tombola Visa a été inscrit sous le N° ' . $dossier;
        }
        return '';
    }

    /** @param array<int,array> $list */
    private static function write(array $list): bool
    {
        $json = json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($json)) {
            return false;
        }
        return @file_put_contents(self::storePath(), $json, LOCK_EX) !== false;
    }
}
