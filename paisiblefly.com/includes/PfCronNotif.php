<?php
/**
 * Notifications cloche admin pour tous les crons de rappels
 * (voyage, RDV, bourse, étudiants).
 */
class PfCronNotif
{
    /**
     * @param array{channel?:string,ref?:string,title?:string,body?:string,action?:string,type?:string,ok?:bool} $item
     */
    public static function push(array $item): void
    {
        $lib = __DIR__ . '/PfAdminNotif.php';
        if (!is_file($lib)) {
            return;
        }
        require_once $lib;
        if (!class_exists('PfAdminNotif', false)) {
            return;
        }
        $ok = array_key_exists('ok', $item) ? (bool) $item['ok'] : true;
        $channel = strtolower(trim((string) ($item['channel'] ?? 'cron')));
        $ref = strtoupper(trim((string) ($item['ref'] ?? $item['dossier'] ?? '')));
        $type = (string) ($item['type'] ?? ($ok ? 'cron_rappel' : 'cron_rappel_fail'));
        $action = (string) ($item['action'] ?? self::defaultAction($channel, $ref));
        $id = (string) ($item['id'] ?? (
            ($ok ? 'cron:ok:' : 'cron:fail:') . $channel . ':' . ($ref !== '' ? $ref . ':' : '')
            . date($ok ? 'YmdHis' : 'YmdH')
        ));
        try {
            PfAdminNotif::push([
                'id' => $id,
                'type' => $type,
                'title' => (string) ($item['title'] ?? ($ok ? 'Rappel envoyé' : 'Rappel non envoyé')),
                'body' => (string) ($item['body'] ?? ''),
                'dossier' => $ref,
                'ref' => $ref,
                'action' => $action,
                'scope' => 'all',
                'unread' => true,
            ]);
        } catch (Throwable $e) {
            // cloche optionnelle
        }
    }

    public static function sent(string $channel, string $ref, string $body, string $title = 'Rappel envoyé'): void
    {
        self::push([
            'ok' => true,
            'channel' => $channel,
            'ref' => $ref,
            'title' => $title,
            'body' => $body,
        ]);
    }

    public static function failed(string $channel, string $ref, string $reason, string $title = 'Rappel non envoyé — forcer manuellement'): void
    {
        $reason = trim($reason);
        self::push([
            'ok' => false,
            'channel' => $channel,
            'ref' => $ref,
            'title' => $title,
            'body' => ($ref !== '' ? $ref . ' — ' : '') . ($reason !== '' ? $reason : 'Échec d’envoi. Relancez depuis Admin → Rappel.'),
            'type' => 'cron_rappel_fail',
        ]);
    }

    private static function defaultAction(string $channel, string $ref): string
    {
        if ($channel === 'voyage' || preg_match('/^V-\d{3}-\d{3}$/', $ref)) {
            return 'ouvrir_voyage';
        }
        if ($channel === 'rdv' || strpos($ref, 'RDV') === 0) {
            return 'ouvrir_rdv';
        }
        if ($channel === 'bourse' || $channel === 'etudiant' || preg_match('/^B-\d{3}-\d{3}$/', $ref)) {
            return 'ouvrir_dossier';
        }
        return 'ouvrir_rappel';
    }
}
