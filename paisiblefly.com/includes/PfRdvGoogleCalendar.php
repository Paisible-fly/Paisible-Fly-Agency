<?php
/**
 * Google Calendar — ajout d’événement après réservation RDV (OAuth utilisateur).
 */
class PfRdvGoogleCalendar
{
    public const LOCATION = '110, Av. Lokolela, Immeuble Voici l\'homme 2ème niveau – Kinshasa';
    public const TZ = 'Africa/Kinshasa';

    public static function redirectUri(): string
    {
        return 'https://paisiblefly.com/rdv-google-callback.php';
    }

    /** @return array{client_id:string,client_secret:string} */
    public static function credentials(): array
    {
        $id = '';
        $secret = '';
        $cfgFile = dirname(__DIR__) . '/config/config.php';
        if (is_file($cfgFile)) {
            $cfg = require $cfgFile;
            if (is_array($cfg)) {
                $g = $cfg['google_calendar'] ?? [];
                if (is_array($g)) {
                    $id = trim((string) ($g['client_id'] ?? ''));
                    $secret = trim((string) ($g['client_secret'] ?? ''));
                }
            }
        }
        if ($id === '') {
            $id = trim((string) (getenv('GOOGLE_CALENDAR_CLIENT_ID') ?: ''));
        }
        if ($secret === '') {
            $secret = trim((string) (getenv('GOOGLE_CALENDAR_CLIENT_SECRET') ?: ''));
        }
        return ['client_id' => $id, 'client_secret' => $secret];
    }

    public static function isConfigured(): bool
    {
        $c = self::credentials();
        return $c['client_id'] !== '' && $c['client_secret'] !== '';
    }

    public static function authUrl(): string
    {
        $c = self::credentials();
        if ($c['client_id'] === '') {
            throw new RuntimeException('Google Calendar n’est pas configuré.');
        }
        $state = bin2hex(random_bytes(16));
        $_SESSION['pf_rdv_gcal_state'] = $state;
        $qs = http_build_query([
            'client_id' => $c['client_id'],
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/calendar.events',
            'state' => $state,
            'access_type' => 'online',
            'include_granted_scopes' => 'true',
            'prompt' => 'select_account consent',
        ]);
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $qs;
    }

    /**
     * @param array<string,mixed> $pending
     */
    public static function storePending(array $pending): void
    {
        $_SESSION['pf_rdv_gcal_pending'] = $pending;
    }

    public static function finishCallback(string $code, string $state): void
    {
        $want = (string) ($_SESSION['pf_rdv_gcal_state'] ?? '');
        unset($_SESSION['pf_rdv_gcal_state']);
        if ($want === '' || !hash_equals($want, $state)) {
            throw new RuntimeException('Session Google expirée.');
        }
        $pending = $_SESSION['pf_rdv_gcal_pending'] ?? null;
        if (!is_array($pending) || empty($pending['date_rdv']) || empty($pending['heure_rdv'])) {
            throw new RuntimeException('Aucun rendez-vous en attente pour le calendrier.');
        }
        $token = self::exchangeCode($code);
        $access = (string) ($token['access_token'] ?? '');
        if ($access === '') {
            throw new RuntimeException('Jeton Google invalide.');
        }
        self::insertEvent($access, $pending);
        unset($_SESSION['pf_rdv_gcal_pending']);
    }

    /**
     * @return array<string,mixed>
     */
    private static function exchangeCode(string $code): array
    {
        $c = self::credentials();
        $raw = self::http('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $c['client_id'],
            'client_secret' => $c['client_secret'],
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ], false);
        $tok = json_decode($raw, true);
        if (!is_array($tok) || empty($tok['access_token'])) {
            throw new RuntimeException('Échange du code Google impossible.');
        }
        return $tok;
    }

    /**
     * @param array<string,mixed> $pending
     */
    private static function insertEvent(string $accessToken, array $pending): void
    {
        $date = (string) $pending['date_rdv'];
        $heure = (string) $pending['heure_rdv'];
        $tz = new DateTimeZone(self::TZ);
        $start = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $heure, $tz);
        if (!$start) {
            throw new RuntimeException('Date/heure du rendez-vous invalide.');
        }
        $end = clone $start;
        $end->modify('+30 minutes');
        $code = (string) ($pending['code'] ?? '');
        $objet = (string) ($pending['objet'] ?? 'Rendez-vous');
        $nom = (string) ($pending['nom'] ?? '');
        $tel = (string) ($pending['telephone'] ?? '');
        $email = (string) ($pending['email'] ?? '');
        $desc = "Rendez-vous Paisible Fly\nCode : " . $code
            . "\nClient : " . $nom
            . ($tel !== '' ? "\nTél. : " . $tel : '')
            . "\nObjet : " . $objet
            . "\nLieu : " . self::LOCATION;
        $event = [
            'summary' => 'Paisible Fly – ' . $objet . ($code !== '' ? ' (' . $code . ')' : ''),
            'location' => self::LOCATION,
            'description' => $desc,
            'start' => [
                'dateTime' => $start->format('Y-m-d\TH:i:s'),
                'timeZone' => self::TZ,
            ],
            'end' => [
                'dateTime' => $end->format('Y-m-d\TH:i:s'),
                'timeZone' => self::TZ,
            ],
            'reminders' => [
                'useDefault' => false,
                'overrides' => [
                    ['method' => 'popup', 'minutes' => 45],
                    ['method' => 'email', 'minutes' => 24 * 60],
                ],
            ],
        ];
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $event['attendees'] = [['email' => $email]];
        }
        $raw = self::http(
            'https://www.googleapis.com/calendar/v3/calendars/primary/events?sendUpdates=none',
            $event,
            true,
            $accessToken
        );
        $out = json_decode($raw, true);
        if (!is_array($out) || empty($out['id'])) {
            $err = is_array($out) ? (string) ($out['error']['message'] ?? 'erreur Calendar') : 'réponse vide';
            throw new RuntimeException('Création de l’événement impossible : ' . $err);
        }
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function http(string $url, array $payload, bool $jsonBody, string $bearer = ''): string
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL est requis pour Google Calendar.');
        }
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        if ($bearer !== '') {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }
        if ($jsonBody) {
            $headers[] = 'Content-Type: application/json';
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        } else {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $body = http_build_query($payload);
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
        ]);
        $raw = (string) curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            throw new RuntimeException('Connexion Google : ' . $err);
        }
        return $raw;
    }
}
