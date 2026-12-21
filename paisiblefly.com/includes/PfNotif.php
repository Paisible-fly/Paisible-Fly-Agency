<?php
/**
 * Journal notifications candidat — connexion/{dossier}/notifications.json
 */
class PfNotif
{
    public static function connexionDir(): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/connexion';
        $cfgFile = $root . '/config/config.php';
        if (is_file($cfgFile)) {
            try {
                $cfg = require $cfgFile;
                if (is_array($cfg) && !empty($cfg['paths']['connexion'])) {
                    $dir = (string) $cfg['paths']['connexion'];
                }
            } catch (Throwable $e) {
                // défaut
            }
        }
        return rtrim(str_replace('\\', '/', $dir), '/');
    }

    public static function storePath(string $dossier): string
    {
        $dossier = strtoupper(trim($dossier));
        return self::connexionDir() . '/' . $dossier . '/notifications.json';
    }

    /**
     * @param array{id?:string,type?:string,title:string,body?:string,action?:string,unread?:bool,at?:string} $item
     */
    public static function push(string $dossier, array $item): bool
    {
        $dossier = strtoupper(trim($dossier));
        if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
            return false;
        }
        $dir = self::connexionDir() . '/' . $dossier;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $path = $dir . '/notifications.json';
        $list = [];
        if (is_file($path)) {
            $prev = json_decode((string) @file_get_contents($path), true);
            if (is_array($prev)) {
                $list = $prev;
            }
        }
        $id = (string) ($item['id'] ?? ('n:' . date('YmdHis') . ':' . substr(md5((string) microtime(true)), 0, 8)));
        foreach ($list as $row) {
            if (is_array($row) && isset($row['id']) && (string) $row['id'] === $id) {
                return true; // déjà présent
            }
        }
        $entry = [
            'id' => $id,
            'type' => (string) ($item['type'] ?? 'info'),
            'title' => (string) ($item['title'] ?? 'Notification'),
            'body' => (string) ($item['body'] ?? ''),
            'action' => (string) ($item['action'] ?? ''),
            'unread' => array_key_exists('unread', $item) ? (bool) $item['unread'] : true,
            'at' => (string) ($item['at'] ?? date('c')),
        ];
        array_unshift($list, $entry);
        $list = array_slice($list, 0, 80);
        return (bool) @file_put_contents(
            $path,
            json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }
}
