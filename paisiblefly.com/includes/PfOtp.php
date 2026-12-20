<?php
/**
 * OTP connexion — code 4 ou 6 chiffres, validité 5 minutes
 * Canaux : sms (Infobip), whatsapp (modèle Meta approuvé), email
 * Stockage : generated/otp/{challenge_id}.json
 */
class PfOtp
{
    public const TTL_SECONDS = 300;
    public const MAX_ATTEMPTS = 5;
    public const CODE_LENGTH = 4;
    public const CODE_LENGTH_USER = 6;

    public static function generatedDir(): string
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
                // défaut
            }
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/') . '/otp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function generateCode(int $length = self::CODE_LENGTH): string
    {
        if ($length !== 4 && $length !== 6) {
            $length = self::CODE_LENGTH;
        }
        $max = ((int) pow(10, $length)) - 1;
        return str_pad((string) random_int(0, $max), $length, '0', STR_PAD_LEFT);
    }

    public static function maskEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if ($email === '' || strpos($email, '@') === false) {
            return '••••@••••';
        }
        list($local, $domain) = explode('@', $email, 2);
        $keep = max(1, min(2, (int) floor(strlen($local) / 3)));
        $localMask = substr($local, 0, $keep) . str_repeat('•', max(2, strlen($local) - $keep));
        return $localMask . '@' . $domain;
    }

    /**
     * Normalise l’identité OTP.
     * Important : ":" était autrefois retiré → "u:abc" stocké comme "uabc" → échec à la vérif.
     */
    public static function normalizeIdentity(string $identity): string
    {
        $identity = trim($identity);
        $identity = str_replace(':', '_', $identity);
        return (string) preg_replace('/[^A-Za-z0-9_\-@.]/', '', $identity);
    }

    /** Forme legacy (":" purement supprimé) pour défis déjà émis. */
    public static function legacyIdentity(string $identity): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_\-@.]/', '', str_replace(':', '', trim($identity)));
    }

    /** Affichage SMS / WhatsApp : 6 chiffres → NNN-NNN (stockage / vérif restent sans tiret). */
    public static function formatSmsCode(string $code): string
    {
        $code = preg_replace('/\D/', '', $code) ?: '';
        if (strlen($code) === 6) {
            return substr($code, 0, 3) . '-' . substr($code, 3, 3);
        }
        return $code;
    }

    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?: '';
        if (strlen($digits) < 4) {
            return '••••';
        }
        return str_repeat('•', max(2, strlen($digits) - 4)) . substr($digits, -4);
    }

    /** Normalise le canal OTP : sms | email | whatsapp */
    public static function normalizeChannel(string $channel): string
    {
        $c = strtolower(trim($channel));
        if ($c === 'wa') {
            $c = 'whatsapp';
        }
        if (in_array($c, ['sms', 'email', 'whatsapp'], true)) {
            return $c;
        }
        return 'email';
    }

    /**
     * @return array{challenge_id:string,expires_in:int,email_masked:string,expires_at:int,otp_channel:string,phone_masked?:string}
     */
    public static function issueAndSend(
        string $scope,
        string $identity,
        string $email,
        string $name = '',
        string $channel = 'email',
        string $phone = '',
        bool $sendNow = true
    ): array {
        self::purgeExpired();
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Adresse e-mail invalide pour l’OTP.');
        }
        $scope = preg_replace('/[^a-z0-9_\-]/', '', strtolower($scope));
        $identity = self::normalizeIdentity($identity);
        if ($scope === '' || $identity === '') {
            throw new RuntimeException('Identité OTP invalide.');
        }

        $channel = self::normalizeChannel($channel);
        $phone = trim($phone);
        if (($channel === 'sms' || $channel === 'whatsapp') && $phone === '') {
            throw new RuntimeException(
                $channel === 'whatsapp'
                    ? 'Numéro de téléphone manquant pour l’OTP WhatsApp.'
                    : 'Numéro de téléphone manquant pour l’OTP SMS.'
            );
        }

        /* Invalider les anciens défis ouverts pour ce couple */
        self::invalidateOpen($scope, $identity);

        $digits = in_array($scope, ['user', 'espace'], true)
            ? self::CODE_LENGTH_USER
            : self::CODE_LENGTH;
        $code = self::generateCode($digits);
        $id = bin2hex(random_bytes(16));
        $now = time();
        $expires = $now + self::TTL_SECONDS;
        $row = [
            'id' => $id,
            'scope' => $scope,
            'identity' => $identity,
            'email' => $email,
            'name' => $name !== '' ? $name : $email,
            'code_hash' => hash('sha256', $code),
            'digits' => $digits,
            'channel' => $channel,
            /* Conserver le téléphone même en e-mail pour bascule WhatsApp */
            'phone' => $phone,
            'expires_at' => $expires,
            'attempts' => 0,
            'created_at' => date('c'),
        ];
        $path = self::generatedDir() . '/' . $id . '.json';
        if (!@file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX)) {
            throw new RuntimeException('Impossible d’enregistrer le défi OTP.');
        }

        $sendOk = true;
        $sendError = '';
        $smsOk = null;
        $waOk = null;
        if ($sendNow) {
            try {
                if ($channel === 'sms') {
                    self::sendCodeSms($phone, $code, $scope);
                } elseif ($channel === 'whatsapp') {
                    self::sendCodeWhatsApp($phone, $code, $scope);
                } else {
                    self::sendCodeEmail($email, (string) $row['name'], $code, $scope);
                }
            } catch (Throwable $eSend) {
                $sendOk = false;
                $sendError = trim($eSend->getMessage());
                $log = self::generatedDir() . '/send-errors.log';
                @file_put_contents(
                    $log,
                    '[' . date('c') . '] ' . $email . ' | ' . $channel . ' | ' . $eSend->getMessage() . "\n",
                    FILE_APPEND | LOCK_EX
                );
            }
            if ($sendOk && $scope === 'work' && $channel === 'email' && $phone !== '') {
                try {
                    self::sendCodeSms($phone, $code, $scope);
                    $smsOk = true;
                } catch (Throwable $eSms) {
                    $smsOk = false;
                    @file_put_contents(
                        self::generatedDir() . '/send-errors.log',
                        '[' . date('c') . '] SMS ' . $phone . ' | ' . $eSms->getMessage() . "\n",
                        FILE_APPEND | LOCK_EX
                    );
                }
            }
            if ($scope === 'espace' && strpos($identity, 'login_') === 0 && $channel !== 'whatsapp' && $phone !== '') {
                try {
                    self::sendCodeWhatsApp($phone, $code, $scope);
                    $waOk = true;
                } catch (Throwable $eWa) {
                    $waOk = false;
                    @file_put_contents(
                        self::generatedDir() . '/send-errors.log',
                        '[' . date('c') . '] WhatsApp ' . $phone . ' | ' . $eWa->getMessage() . "\n",
                        FILE_APPEND | LOCK_EX
                    );
                }
            }
        }

        $out = [
            'challenge_id' => $id,
            'expires_in' => self::TTL_SECONDS,
            'expires_at' => $expires,
            'email_masked' => self::maskEmail($email),
            'otp_channel' => $channel,
            'send_ok' => $sendOk,
        ];
        if ($sendError !== '') {
            $out['send_error'] = $sendError;
        }
        if ($smsOk !== null) {
            $out['sms_ok'] = $smsOk;
        }
        if ($waOk !== null) {
            $out['whatsapp_ok'] = $waOk;
        }
        if ($channel === 'sms' || $channel === 'whatsapp' || $phone !== '') {
            $out['phone_masked'] = self::maskPhone($phone);
        }
        return $out;
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public static function verify(
        string $challengeId,
        string $code,
        string $scope = '',
        string $identity = ''
    ): array {
        $challengeId = preg_replace('/[^a-f0-9]/', '', strtolower($challengeId));
        $code = preg_replace('/\D/', '', $code);
        if (strlen($challengeId) < 16) {
            return ['ok' => false, 'message' => 'Code OTP invalide.'];
        }
        $path = self::generatedDir() . '/' . $challengeId . '.json';
        if (!is_file($path)) {
            return ['ok' => false, 'message' => 'Code expiré ou introuvable. Demandez un nouveau code.'];
        }
        $row = json_decode((string) @file_get_contents($path), true);
        if (!is_array($row)) {
            @unlink($path);
            return ['ok' => false, 'message' => 'Défi OTP corrompu. Demandez un nouveau code.'];
        }
        $wantDigits = (int) ($row['digits'] ?? self::CODE_LENGTH);
        if ($wantDigits !== 4 && $wantDigits !== 6) {
            $wantDigits = self::CODE_LENGTH;
        }
        if (strlen($code) !== $wantDigits) {
            return ['ok' => false, 'message' => 'Code OTP invalide (' . $wantDigits . ' chiffres).'];
        }
        if ($scope !== '' && (string) ($row['scope'] ?? '') !== $scope) {
            return ['ok' => false, 'message' => 'Défi OTP non valide pour cette connexion.'];
        }
        if ($identity !== '') {
            $want = self::normalizeIdentity($identity);
            $wantLegacy = self::legacyIdentity($identity);
            $have = self::normalizeIdentity((string) ($row['identity'] ?? ''));
            $haveRaw = (string) preg_replace('/[^A-Za-z0-9_\-@.]/', '', (string) ($row['identity'] ?? ''));
            $okId = $want !== '' && (
                strcasecmp($have, $want) === 0
                || strcasecmp($haveRaw, $wantLegacy) === 0
                || strcasecmp($have, $wantLegacy) === 0
            );
            if (!$okId) {
                return ['ok' => false, 'message' => 'Défi OTP non valide pour ce compte.'];
            }
        }
        if ((int) ($row['expires_at'] ?? 0) < time()) {
            @unlink($path);
            return ['ok' => false, 'message' => 'Code OTP expiré (5 minutes). Demandez un nouveau code.'];
        }
        $attempts = (int) ($row['attempts'] ?? 0);
        if ($attempts >= self::MAX_ATTEMPTS) {
            @unlink($path);
            return ['ok' => false, 'message' => 'Trop de tentatives. Demandez un nouveau code.'];
        }
        if (!hash_equals((string) ($row['code_hash'] ?? ''), hash('sha256', $code))) {
            $row['attempts'] = $attempts + 1;
            @file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
            $left = self::MAX_ATTEMPTS - (int) $row['attempts'];
            return [
                'ok' => false,
                'message' => $left > 0
                    ? ('Code incorrect. Il vous reste ' . $left . ' tentative(s).')
                    : 'Trop de tentatives. Demandez un nouveau code.',
            ];
        }
        @unlink($path);
        return ['ok' => true, 'message' => 'OK'];
    }

    /**
     * @return array{challenge_id:string,expires_in:int,email_masked:string,expires_at:int,otp_channel:string,phone_masked?:string}
     */
    public static function resend(string $challengeId): array
    {
        return self::resendAs($challengeId, '');
    }

    /**
     * Renvoie un OTP existant, éventuellement en changeant de canal (SMS → WhatsApp / e-mail).
     * $forceChannel vide = conserver le canal du défi actuel.
     *
     * @return array{challenge_id:string,expires_in:int,email_masked:string,expires_at:int,otp_channel:string,phone_masked?:string}
     */
    public static function resendAs(string $challengeId, string $forceChannel = ''): array
    {
        $challengeId = preg_replace('/[^a-f0-9]/', '', strtolower($challengeId));
        $path = self::generatedDir() . '/' . $challengeId . '.json';
        if (!is_file($path)) {
            throw new RuntimeException('Session OTP introuvable. Recommencez la connexion.');
        }
        $row = json_decode((string) @file_get_contents($path), true);
        if (!is_array($row)) {
            @unlink($path);
            throw new RuntimeException('Session OTP invalide.');
        }
        $email = (string) ($row['email'] ?? '');
        $name = (string) ($row['name'] ?? '');
        $scope = (string) ($row['scope'] ?? '');
        $identity = (string) ($row['identity'] ?? '');
        $channel = self::normalizeChannel((string) ($row['channel'] ?? 'email'));
        $phone = trim((string) ($row['phone'] ?? ''));
        $force = strtolower(trim($forceChannel));
        if ($force !== '') {
            $channel = self::normalizeChannel($force);
        }
        if (($channel === 'sms' || $channel === 'whatsapp') && $phone === '') {
            throw new RuntimeException(
                $channel === 'whatsapp'
                    ? 'Numéro de téléphone manquant pour l’OTP WhatsApp.'
                    : 'Numéro de téléphone manquant pour l’OTP SMS.'
            );
        }
        @unlink($path);
        return self::issueAndSend($scope, $identity, $email, $name, $channel, $phone);
    }

    public static function sendCodeEmail(string $email, string $name, string $code, string $scope): void
    {
        if (strtolower(trim($scope)) === 'work') {
            self::sendAgentWorkspaceCode($email, $name, $code);
            return;
        }
        $errors = [];
        $mailLib = __DIR__ . '/PfMail.php';
        $tplLib = __DIR__ . '/PfMailTemplates.php';
        if (is_file($mailLib) && is_file($tplLib)) {
            try {
                require_once $mailLib;
                require_once $tplLib;
                $tpl = PfMailTemplates::otpLogin($scope, $code);
                PfMail::sendHtml(
                    $email,
                    $name !== '' ? $name : $email,
                    $tpl['subject'],
                    $tpl['html'],
                    [
                        'code_otp' => $code,
                        'otp_code' => $code,
                        'expires_minutes' => '5',
                    ]
                );
                return;
            } catch (Throwable $eMail) {
                $errors[] = trim($eMail->getMessage());
            }
        } else {
            $errors[] = 'Module SMTP (PfMail) absent';
        }
        /* Repli Hostinger : mail() PHP si SMTP timeout / 403 / module manquant. */
        $digits = preg_replace('/\D/', '', $code) ?: $code;
        $fmt = self::formatSmsCode($digits);
        $subject = 'Paisible Fly — Votre code OTP';
        $body = 'Bonjour' . ($name !== '' && $name !== $email ? (' ' . $name) : '') . ",\n\n"
            . 'Votre code de vérification OTP est : ' . $fmt . "\n"
            . "Valable 5 minutes. Ne le partagez pas.\n\nPaisible Fly";
        $encSub = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "From: Paisible Fly <noreply@paisiblefly.com>\r\n";
        $ok = @mail($email, $encSub, $body, $headers);
        if ($ok) {
            return;
        }
        throw new RuntimeException(
            'Envoi e-mail OTP bloqué'
            . ($errors !== [] ? (' : ' . $errors[0]) : '')
            . '. Utilisez SMS ou WhatsApp.'
        );
    }

    /** OTP de connexion à l'espace de travail agent (pas le message espace étudiant). */
    private static function sendAgentWorkspaceCode(string $email, string $name, string $code): void
    {
        $digits = preg_replace('/\D/', '', $code) ?: $code;
        $fmt = self::formatSmsCode($digits);
        $hello = ($name !== '' && strcasecmp($name, $email) !== 0) ? $name : '';
        $subject = 'Paisible Fly — Code OTP Espace Agent';
        $safeHello = htmlspecialchars($hello, ENT_QUOTES, 'UTF-8');
        $safeCode = htmlspecialchars($fmt, ENT_QUOTES, 'UTF-8');
        $greet = $safeHello !== '' ? ('Bonjour ' . $safeHello . ',') : 'Bonjour,';
        $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
            . '<style>@keyframes pfShift{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}'
            . '.pf-bar{height:8px;border-radius:99px;background:linear-gradient(90deg,#145c28,#3dce6a,#0b3d6e,#145c28);background-size:300% 100%;animation:pfShift 3s ease infinite}'
            . '.pf-code{display:inline-block;letter-spacing:.28em;font-size:28px;font-weight:800;color:#145c28}</style>'
            . '</head><body style="margin:0;padding:24px;background:#eef6f0;font-family:Segoe UI,Roboto,sans-serif;">'
            . '<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #d7eadc;">'
            . '<div class="pf-bar" style="height:8px;background:#145c28;"></div>'
            . '<div style="padding:28px 26px;">'
            . '<p style="margin:0 0 8px;font-size:13px;font-weight:800;letter-spacing:.08em;color:#17833a;">ESPACE AGENT</p>'
            . '<h1 style="margin:0 0 12px;font-size:22px;color:#12351c;">Connexion à votre espace de travail</h1>'
            . '<p style="margin:0 0 14px;font-size:16px;line-height:1.5;color:#1d3a24;">' . $greet . '</p>'
            . '<p style="margin:0 0 14px;font-size:16px;line-height:1.5;color:#1d3a24;">Voici votre code pour entrer dans l\'<strong>Espace Agent</strong>. Il ne sert pas à l\'espace étudiant.</p>'
            . '<p class="pf-code" style="margin:0 0 14px;">' . $safeCode . '</p>'
            . '<p style="margin:0;font-size:15px;line-height:1.5;color:#1d3a24;">Ce code est valable <strong>5 minutes</strong>. Ne le partagez pas.</p>'
            . '<p style="margin:16px 0 0;font-size:14px;color:#4b6354;">Paisible Fly — Agency</p>'
            . '</div></div></body></html>';
        $mailLib = __DIR__ . '/PfMail.php';
        if (is_file($mailLib)) {
            require_once $mailLib;
            if (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml')) {
                PfMail::sendHtml($email, $name !== '' ? $name : $email, $subject, $html, [
                    'code_otp' => $fmt,
                    'otp_code' => $fmt,
                    'expires_minutes' => '5',
                ]);
                return;
            }
        }
        $encSub = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = "MIME-Version: 1.0\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "From: Paisible Fly - Agency <noreply@paisiblefly.com>\r\n";
        if (!@mail($email, $encSub, $html, $headers)) {
            throw new RuntimeException('Envoi e-mail OTP Espace Agent bloqué.');
        }
    }

    /**
     * SMS Infobip.
     * — Connexion : « Votre code de Vérification OTP est : NNN-NNN »
     * — Suppression compte (espace_delete) : « Code de suppression compte est : XXXX » (4 chiffres, sans tiret)
     */
    public static function sendCodeSms(string $phone, string $code, string $scope = ''): void
    {
        $infobip = __DIR__ . '/PfInfobip.php';
        if (!is_file($infobip)) {
            throw new RuntimeException('Module SMS Infobip indisponible.');
        }
        require_once $infobip;
        $digits = preg_replace('/\D/', '', $code) ?: '';
        $scopeLc = strtolower(trim($scope));
        if ($scopeLc === 'espace_delete') {
            $text = 'Code de suppression compte est : ' . $digits;
        } elseif ($scopeLc === 'work') {
            $text = 'Paisible Fly — Espace Agent. Votre code OTP est : ' . $digits . '. Valable 5 minutes. Ne le partagez pas.';
        } else {
            $text = 'Votre code de Vérification OTP est : ' . self::formatSmsCode($digits);
        }
        $r = PfInfobip::sendSms($phone, $text);
        if (empty($r['success'])) {
            throw new RuntimeException((string) ($r['message'] ?? 'Envoi SMS impossible.'));
        }
    }

    /**
     * WhatsApp via le modèle Meta approuvé (le code remplit {{1}}).
     */
    public static function sendCodeWhatsApp(string $phone, string $code, string $scope = ''): void
    {
        $meta = __DIR__ . '/PfWhatsAppMeta.php';
        if (!is_file($meta)) {
            throw new RuntimeException('Module WhatsApp Meta indisponible.');
        }
        require_once $meta;
        $digits = preg_replace('/\D/', '', $code) ?: '';
        $r = PfWhatsAppMeta::sendOtpCode($phone, $digits);
        if (empty($r['ok'])) {
            throw new RuntimeException((string) ($r['error'] ?? 'Envoi WhatsApp impossible.'));
        }
    }

    public static function invalidateOpen(string $scope, string $identity): void
    {
        $dir = self::generatedDir();
        foreach (@glob($dir . '/*.json') ?: [] as $file) {
            $row = json_decode((string) @file_get_contents($file), true);
            if (!is_array($row)) {
                continue;
            }
            if ((string) ($row['scope'] ?? '') === $scope
                && strcasecmp((string) ($row['identity'] ?? ''), $identity) === 0) {
                @unlink($file);
            }
        }
    }

    public static function purgeExpired(): void
    {
        $now = time();
        foreach (@glob(self::generatedDir() . '/*.json') ?: [] as $file) {
            $row = json_decode((string) @file_get_contents($file), true);
            if (!is_array($row) || (int) ($row['expires_at'] ?? 0) < $now) {
                @unlink($file);
            }
        }
    }

    /** Supprime tous les défis OTP liés à une identité (ex. n° dossier). */
    public static function purgeIdentity(string $identity): int
    {
        $identity = trim($identity);
        if ($identity === '') {
            return 0;
        }
        $n = 0;
        foreach (@glob(self::generatedDir() . '/*.json') ?: [] as $file) {
            $row = json_decode((string) @file_get_contents($file), true);
            if (!is_array($row)) {
                if (@unlink($file)) {
                    $n++;
                }
                continue;
            }
            if (strcasecmp((string) ($row['identity'] ?? ''), $identity) === 0) {
                if (@unlink($file)) {
                    $n++;
                }
            }
        }
        return $n;
    }
}
