<?php
/**
 * OAuth Google pour l’espace utilisateur.
 * Identifiants : config.php → oauth.google (client_id / client_secret)
 * ou variables d’environnement GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET.
 */
class PfEspaceOAuth
{
    public static function providers(): array
    {
        $cfg = PfEspaceUsers::cfg();
        $o = isset($cfg['oauth']) && is_array($cfg['oauth']) ? $cfg['oauth'] : [];
        $g = isset($o['google']) && is_array($o['google']) ? $o['google'] : [];
        foreach (array(
            dirname(__DIR__) . '/generated/google-oauth.json',
            dirname(__DIR__) . '/config/google-oauth.json',
        ) as $jsonFile) {
            if (!is_file($jsonFile)) {
                continue;
            }
            $j = json_decode((string) @file_get_contents($jsonFile), true);
            if (!is_array($j)) {
                continue;
            }
            if (isset($j['google']) && is_array($j['google'])) {
                $j = $j['google'];
            }
            foreach (array('client_id', 'client_secret', 'redirect') as $k) {
                if (empty($g[$k]) && !empty($j[$k])) {
                    $g[$k] = $j[$k];
                }
            }
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'paisiblefly.com'));
        $redirect = trim((string) ($g['redirect'] ?? ''));
        if ($redirect === '') {
            $redirect = 'https://' . $host . '/login_google.php';
        }
        $cid = trim((string) ($g['client_id'] ?? ''));
        $sec = trim((string) ($g['client_secret'] ?? ''));
        if ($cid === '') {
            $cid = trim((string) (getenv('GOOGLE_CLIENT_ID') ?: ''));
        }
        if ($sec === '') {
            $sec = trim((string) (getenv('GOOGLE_CLIENT_SECRET') ?: ''));
        }
        return [
            'google' => [
                'client_id' => $cid,
                'client_secret' => $sec,
                'redirect' => $redirect,
            ],
        ];
    }

    public static function startUrl(string $provider = 'google'): string
    {
        $provider = strtolower(trim($provider));
        if ($provider !== 'google') {
            throw new RuntimeException('Seul Google est activé pour le moment.');
        }
        $p = self::providers()['google'];
        if ($p['client_id'] === '' || $p['client_secret'] === '') {
            throw new RuntimeException('Google OAuth non configuré (client_id / client_secret).');
        }
        if (class_exists('PfEspaceUsers', false) && method_exists('PfEspaceUsers', 'bootSession')) {
            PfEspaceUsers::bootSession();
        } elseif (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $state = bin2hex(random_bytes(16));
        $_SESSION['pf_espace_oauth_state'] = $state;
        $_SESSION['pf_espace_oauth_provider'] = 'google';

        $q = http_build_query([
            'client_id' => $p['client_id'],
            'redirect_uri' => $p['redirect'],
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'access_type' => 'online',
            'include_granted_scopes' => 'true',
            'prompt' => 'select_account',
            'state' => $state,
        ]);
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $q;
    }

    /**
     * Après Google : OTP e-mail (pas encore de session compte).
     */
    public static function afterOtpUrl(string $challengeId, string $emailMasked = ''): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'paisiblefly.com'));
        $q = [
            'view' => 'otp',
            'oauth_otp' => '1',
            'cid' => $challengeId,
        ];
        if ($emailMasked !== '') {
            $q['em'] = $emailMasked;
        }
        return 'https://' . $host . '/utilisateurs?' . http_build_query($q);
    }

    /** Ancien retour (session immédiate) — conservé pour compat. */
    public static function afterLoginUrl(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'paisiblefly.com'));
        return 'https://' . $host . '/utilisateurs?view=account&oauth=1';
    }

    public static function loginUrl(string $err = ''): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'paisiblefly.com'));
        $q = ['view' => 'login'];
        if ($err !== '') {
            $q['oauth_err'] = $err;
        }
        return 'https://' . $host . '/utilisateurs?' . http_build_query($q);
    }

    /**
     * Échange le code Google → profil, crée/lie le compte, démarre l’OTP e-mail.
     *
     * @return array{otp:array{challenge_id:string,expires_in:int,email_masked:string,otp_channel?:string},email:string}
     */
    public static function handleGoogleCallback(string $code, string $state): array
    {
        if (class_exists('PfEspaceUsers', false) && method_exists('PfEspaceUsers', 'bootSession')) {
            PfEspaceUsers::bootSession();
        } elseif (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $want = (string) ($_SESSION['pf_espace_oauth_state'] ?? '');
        unset($_SESSION['pf_espace_oauth_state'], $_SESSION['pf_espace_oauth_provider']);
        if ($want === '' || !hash_equals($want, $state)) {
            throw new RuntimeException('Session Google expirée. Réessayez « Se connecter avec Google ».');
        }
        $p = self::providers()['google'];
        if ($p['client_id'] === '' || $p['client_secret'] === '') {
            throw new RuntimeException('Google OAuth non configuré.');
        }

        $tokenRaw = PfEspaceUsers::httpGet('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $p['client_id'],
            'client_secret' => $p['client_secret'],
            'redirect_uri' => $p['redirect'],
            'grant_type' => 'authorization_code',
        ]);
        $token = json_decode($tokenRaw, true);
        if (!is_array($token) || empty($token['access_token'])) {
            throw new RuntimeException('Échange du code Google impossible. Réessayez.');
        }

        $infoRaw = '';
        if (function_exists('curl_init')) {
            $ch = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $token['access_token'],
                    'Accept: application/json',
                ],
            ]);
            $infoRaw = (string) curl_exec($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => "Authorization: Bearer {$token['access_token']}\r\nAccept: application/json\r\n",
                    'timeout' => 20,
                ],
            ]);
            $infoRaw = (string) @file_get_contents('https://www.googleapis.com/oauth2/v3/userinfo', false, $ctx);
        }
        $info = json_decode($infoRaw, true);
        if (!is_array($info) || empty($info['email'])) {
            throw new RuntimeException('Profil Google incomplet (e-mail manquant).');
        }

        return PfEspaceUsers::loginOrCreateFromGoogle([
            'email' => (string) $info['email'],
            'prenom' => (string) ($info['given_name'] ?? ''),
            'nom' => (string) ($info['family_name'] ?? ''),
            'name' => (string) ($info['name'] ?? ''),
            'photo' => (string) ($info['picture'] ?? ''),
            'oauth_id' => (string) ($info['sub'] ?? ''),
        ]);
    }
}
