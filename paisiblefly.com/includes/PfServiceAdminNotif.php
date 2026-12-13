<?php
/**
 * Notifications cloche admin — NIF + Passeport Basic / Standard / Premium.
 * Ne bloque jamais le parcours client (try/catch silencieux).
 */
class PfServiceAdminNotif
{
    /** @param array<string,mixed> $item */
    private static function pushSafe(array $item): void
    {
        try {
            if (!class_exists('PfAdminNotif', false) && is_file(__DIR__ . '/PfAdminNotif.php')) {
                require_once __DIR__ . '/PfAdminNotif.php';
            }
            if (!class_exists('PfAdminNotif', false)) {
                return;
            }
            PfAdminNotif::push($item);
        } catch (Throwable $e) {
            // ignore
        }
    }

    private static function planLabel(string $plan): string
    {
        $map = [
            'basic' => 'Basic',
            'standard' => 'Standard',
            'premium' => 'Premium',
        ];
        $k = strtolower(trim($plan));
        return $map[$k] ?? 'Passeport';
    }

    private static function personLine(array $payload): string
    {
        $nom = trim(
            (string) ($payload['prenom'] ?? '') . ' '
            . (string) ($payload['nom'] ?? '') . ' '
            . (string) ($payload['post-nom'] ?? $payload['postnom'] ?? '')
        );
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $tel = trim((string) ($payload['telephone'] ?? ''));
        $parts = [];
        if ($nom !== '') {
            $parts[] = $nom;
        }
        if ($email !== '') {
            $parts[] = $email;
        }
        if ($tel !== '') {
            $parts[] = $tel;
        }
        return implode(' · ', $parts);
    }

    /** @param array<string,mixed> $payload */
    public static function passportSubmitted(string $plan, string $code, array $payload): void
    {
        $label = self::planLabel($plan);
        $paid = strtolower(trim((string) ($payload['deja-paye'] ?? $payload['deja_paye'] ?? ''))) === 'oui';
        $who = self::personLine($payload);
        self::pushSafe([
            'id' => 'pp:new:' . strtoupper($code),
            'type' => 'passeport_new',
            'title' => 'Nouvelle demande Passeport ' . $label,
            'body' => ($who !== '' ? $who . ' — ' : '') . strtoupper($code)
                . ($paid ? ' · Déjà payé déclaré' : ' · Paiement non effectué'),
            'action' => 'ouvrir_passeport',
            'ref' => strtoupper($code),
            'scope' => 'all',
            'unread' => true,
            'at' => date('c'),
        ]);
    }

    /** @param array<string,mixed> $row */
    public static function passportProof(string $plan, string $code, array $row = []): void
    {
        $label = self::planLabel($plan);
        $who = '';
        if ($row !== []) {
            $who = self::personLine([
                'prenom' => $row['prenom'] ?? '',
                'nom' => $row['nom'] ?? '',
                'postnom' => $row['postnom'] ?? '',
                'email' => $row['email'] ?? '',
                'telephone' => $row['telephone'] ?? '',
            ]);
        }
        self::pushSafe([
            'id' => 'pp:proof:' . strtoupper($code) . ':' . date('YmdHis'),
            'type' => 'passeport_proof',
            'title' => 'Preuve de paiement — Passeport ' . $label,
            'body' => ($who !== '' ? $who . ' — ' : '') . 'Preuve reçue pour ' . strtoupper($code),
            'action' => 'ouvrir_passeport',
            'ref' => strtoupper($code),
            'scope' => 'all',
            'unread' => true,
            'at' => date('c'),
        ]);
    }

    /** @param array<string,mixed> $payload */
    public static function nifSubmitted(string $code, array $payload): void
    {
        $who = self::personLine([
            'prenom' => $payload['prenom'] ?? '',
            'nom' => $payload['nom'] ?? '',
            'postnom' => $payload['postnom'] ?? '',
            'email' => $payload['email'] ?? '',
            'telephone' => $payload['telephone'] ?? '',
        ]);
        $hasProof = !empty($payload['preuve_paiement'])
            || !empty($payload['preuve_paiement_path'])
            || strtolower((string) ($payload['paiement_declare'] ?? '')) === 'oui'
            || strtolower((string) ($payload['paiement'] ?? '')) === 'paye';

        self::pushSafe([
            'id' => 'nif:new:' . strtoupper($code),
            'type' => 'nif_new',
            'title' => 'Nouvelle demande NIF',
            'body' => ($who !== '' ? $who . ' — ' : '') . strtoupper($code)
                . ($hasProof ? ' · Preuve de paiement jointe' : ' · Sans preuve de paiement'),
            'action' => 'ouvrir_nif',
            'ref' => strtoupper($code),
            'scope' => 'all',
            'unread' => true,
            'at' => date('c'),
        ]);

        if ($hasProof) {
            self::pushSafe([
                'id' => 'nif:proof:' . strtoupper($code) . ':' . date('YmdHis'),
                'type' => 'nif_proof',
                'title' => 'Preuve de paiement — Demande NIF',
                'body' => ($who !== '' ? $who . ' — ' : '') . 'Preuve reçue pour ' . strtoupper($code),
                'action' => 'ouvrir_nif',
                'ref' => strtoupper($code),
                'scope' => 'all',
                'unread' => true,
                'at' => date('c'),
            ]);
        }
    }

    public static function nifAssigned(string $code, string $nifValue): void
    {
        self::pushSafe([
            'id' => 'nif:assign:' . strtoupper($code) . ':' . strtoupper($nifValue),
            'type' => 'nif_assign',
            'title' => 'NIF délivré',
            'body' => 'Dossier ' . strtoupper($code) . ' — NIF ' . strtoupper($nifValue),
            'action' => 'ouvrir_nif',
            'ref' => strtoupper($code),
            'scope' => 'all',
            'unread' => true,
            'at' => date('c'),
        ]);
    }
}
