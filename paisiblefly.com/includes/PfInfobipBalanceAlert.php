<?php
/**
 * Alertes solde Infobip — seuils 5 USD et 3 USD (cloche admin + mail agence).
 */
declare(strict_types=1);

class PfInfobipBalanceAlert
{
    public const PORTAL_URL = 'https://portal.infobip.com/login';

    /** @var list<float> */
    private const THRESHOLDS = [5.0, 3.0];

    public static function statePath($cfg = null): string
    {
        require_once __DIR__ . '/PfInfobip.php';
        return PfInfobip::generatedDir($cfg) . '/infobip-balance-alerts.json';
    }

    /**
     * @return array<string,mixed>
     */
    private static function loadState($cfg = null): array
    {
        $path = self::statePath($cfg);
        if (!is_file($path)) {
            return ['alerted' => []];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? $raw : ['alerted' => []];
    }

    /**
     * @param array<string,mixed> $state
     */
    private static function saveState(array $state, $cfg = null): void
    {
        $path = self::statePath($cfg);
        @file_put_contents(
            $path,
            json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    /**
     * Vérifie le solde au plus toutes les $minIntervalSec (ex. poll cloche admin).
     *
     * @return ?array Balance enrichie ou null si ignoré / erreur
     */
    public static function maybeCheck($cfg = null, int $minIntervalSec = 1800): ?array
    {
        require_once __DIR__ . '/PfInfobip.php';
        $state = self::loadState($cfg);
        $lastPoll = strtotime((string) ($state['last_poll'] ?? '')) ?: 0;
        if ($lastPoll > 0 && (time() - $lastPoll) < max(300, $minIntervalSec)) {
            return null;
        }
        try {
            $bal = PfInfobip::fetchBalance($cfg);
            return self::process($bal, $cfg, true);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Applique seuils + notifications après lecture solde.
     *
     * @param array{ok?:bool,amount?:float|int,currency?:string,label?:string} $balance
     * @return array<string,mixed>
     */
    public static function process(array $balance, $cfg = null, bool $markPoll = false): array
    {
        if (empty($balance['ok']) || !isset($balance['amount']) || !is_numeric($balance['amount'])) {
            return $balance;
        }

        $amount = (float) $balance['amount'];
        $currency = strtoupper(trim((string) ($balance['currency'] ?? '')));
        if ($currency === '') {
            $currency = 'USD';
        }

        $balance['alert_level'] = self::alertLevel($amount, $currency);
        $balance['portal_url'] = self::PORTAL_URL;

        if ($currency !== 'USD') {
            $state = self::loadState($cfg);
            if ($markPoll) {
                $state['last_poll'] = gmdate('c');
                self::saveState($state, $cfg);
            }
            return $balance;
        }

        $state = self::loadState($cfg);
        if (!isset($state['alerted']) || !is_array($state['alerted'])) {
            $state['alerted'] = [];
        }

        foreach (self::THRESHOLDS as $threshold) {
            $key = 'usd_' . (int) $threshold;
            if ($amount <= $threshold) {
                if (empty($state['alerted'][$key])) {
                    self::fireAlert($amount, $currency, $threshold, $cfg);
                    $state['alerted'][$key] = gmdate('c');
                }
            } else {
                unset($state['alerted'][$key]);
            }
        }

        $state['last_amount'] = $amount;
        $state['last_currency'] = $currency;
        $state['last_check'] = gmdate('c');
        if ($markPoll) {
            $state['last_poll'] = gmdate('c');
        }
        self::saveState($state, $cfg);

        return $balance;
    }

    private static function alertLevel(float $amount, string $currency): string
    {
        if ($currency !== 'USD') {
            return 'ok';
        }
        if ($amount <= 3) {
            return 'critical';
        }
        if ($amount <= 5) {
            return 'warning';
        }
        return 'ok';
    }

    private static function fireAlert(float $amount, string $currency, float $threshold, $cfg): void
    {
        $label = number_format($amount, 2, ',', ' ') . ' ' . $currency;
        $thresholdInt = (int) $threshold;
        $title = 'Solde Infobip — seuil ' . $thresholdInt . ' USD';
        $body = 'Le solde Infobip est à ' . $label
            . ' (≤ ' . $thresholdInt . ' USD). Rechargez vos crédits pour éviter l’interruption des SMS.';

        $notifLib = __DIR__ . '/PfAdminNotif.php';
        if (is_file($notifLib)) {
            require_once $notifLib;
            if (class_exists('PfAdminNotif', false)) {
                try {
                    PfAdminNotif::push([
                        'type' => 'infobip_balance',
                        'title' => $title,
                        'body' => $body,
                        'action' => 'ouvrir_infobip',
                        'scope' => 'all',
                        'unread' => true,
                    ]);
                } catch (Throwable $e) {
                    // optionnel
                }
            }
        }

        self::sendAgencyEmail($amount, $currency, $thresholdInt, $label, $cfg);
    }

    private static function sendAgencyEmail(
        float $amount,
        string $currency,
        int $threshold,
        string $label,
        $cfg
    ): void {
        $mailLib = __DIR__ . '/PfMail.php';
        $tplLib = __DIR__ . '/PfMailTemplates.php';
        if (!is_file($mailLib) || !is_file($tplLib)) {
            return;
        }
        require_once $mailLib;
        require_once $tplLib;
        if (!class_exists('PfMail', false) || !class_exists('PfMailTemplates', false)) {
            return;
        }

        $to = PfMail::agencyInbox();
        if ($to === '') {
            return;
        }

        $subject = 'Alerte solde Infobip — ' . $threshold . ' USD (actuel : ' . $label . ')';
        $inner = PfMailTemplates::badge('Solde Infobip bas', $threshold <= 3 ? 'urgent' : 'warn');
        $inner .= PfMailTemplates::p(
            'Bonjour,<br><br>Le solde de votre compte <strong>Infobip</strong> est descendu à '
            . '<strong>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</strong>'
            . ' (seuil d’alerte : <strong>' . $threshold . ' USD</strong>).'
        );
        $inner .= PfMailTemplates::p(
            'Rechargez vos crédits dès que possible pour continuer à envoyer des SMS '
            . '(Keyna, rappels, notifications clients).'
        );
        $inner .= PfMailTemplates::ctaBtn(
            'Connexion portail Infobip',
            self::PORTAL_URL,
            $threshold <= 3 ? 'urgent' : 'gold'
        );
        $inner .= PfMailTemplates::p(
            '<span style="font-size:12px;color:#64748b">'
            . 'Vous pouvez aussi consulter le solde dans Admin → Paramètres → API → Infobip.'
            . '</span>'
        );
        $html = PfMailTemplates::wrap('Alerte solde Infobip', $inner, $threshold <= 3 ? 'urgent' : 'navy');

        try {
            PfMail::sendHtml($to, PfMail::FROM_NAME, $subject, $html);
        } catch (Throwable $e) {
            // mail optionnel
        }
    }
}
