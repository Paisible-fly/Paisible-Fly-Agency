<?php
/**
 * Stockage messages admin ↔ candidat sous /connexion/B-XXX-XXX/
 */

class ConnexionStore
{
    public static function root(): string
    {
        $cfg = @include dirname(__DIR__) . '/config/config.php';
        if (is_array($cfg) && !empty($cfg['paths']['connexion'])) {
            return (string) $cfg['paths']['connexion'];
        }
        return dirname(__DIR__) . '/connexion';
    }

    public static function isValidDossier(string $dossier): bool
    {
        return (bool) preg_match('/^B-\d{3}-\d{3}$/', strtoupper(trim($dossier)));
    }

    public static function normalizeDossier(string $dossier): string
    {
        return strtoupper(trim($dossier));
    }

    public static function dossierDir(string $dossier): string
    {
        $d = self::normalizeDossier($dossier);
        return self::root() . DIRECTORY_SEPARATOR . $d;
    }

    public static function ensureDossier(string $dossier): string
    {
        $root = self::root();
        if (!is_dir($root) && !@mkdir($root, 0755, true) && !is_dir($root)) {
            throw new RuntimeException('Impossible de créer le dossier connexion/ (permissions Hostinger).');
        }
        $dir = self::dossierDir($dossier);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Impossible de créer connexion/' . self::normalizeDossier($dossier));
        }
        foreach (['docs', 'reponses'] as $sub) {
            $p = $dir . DIRECTORY_SEPARATOR . $sub;
            if (!is_dir($p) && !@mkdir($p, 0755, true) && !is_dir($p)) {
                throw new RuntimeException('Impossible de créer le sous-dossier ' . $sub);
            }
        }
        $deny = $root . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($deny)) {
            @file_put_contents($deny, "Require all denied\nDeny from all\n");
        }
        return $dir;
    }

    public static function messagePath(string $dossier): string
    {
        return self::dossierDir($dossier) . DIRECTORY_SEPARATOR . 'message.json';
    }

    public static function loadMessage(string $dossier): ?array
    {
        $path = self::messagePath($dossier);
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        $data = json_decode((string) $raw, true);
        return is_array($data) ? $data : null;
    }

    public static function saveMessage(string $dossier, array $payload): bool
    {
        self::ensureDossier($dossier);
        $path = self::messagePath($dossier);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return $json !== false && @file_put_contents($path, $json, LOCK_EX) !== false;
    }

    public static function docsDir(string $dossier): string
    {
        return self::ensureDossier($dossier) . DIRECTORY_SEPARATOR . 'docs';
    }

    public static function reponsesDir(string $dossier): string
    {
        return self::ensureDossier($dossier) . DIRECTORY_SEPARATOR . 'reponses';
    }

    public static function safeFilename(string $name): string
    {
        $base = basename(str_replace(["\0", '\\', '/'], '', $name));
        $base = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', $base);
        $base = trim((string) $base);
        if ($base === '' || $base === '.' || $base === '..') {
            $base = 'fichier_' . date('Ymd_His');
        }
        return $base;
    }

    public static function allowedExt(string $ext): bool
    {
        static $ok = ['jpg', 'jpeg', 'png', 'gif', 'tif', 'tiff', 'pdf'];
        return in_array(strtolower($ext), $ok, true);
    }
}
