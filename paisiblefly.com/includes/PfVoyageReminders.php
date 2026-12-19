<?php
/**
 * Rappels e-mail (24 h / jour 3 / jour 5) pour dossiers voyage
 * sans paiement signalé → puis bloc « non confirmé ».
 */
require_once __DIR__ . '/PfVoyageStore.php';
require_once __DIR__ . '/PfVoyageReservation.php';

class PfVoyageReminders
{
    public const RDV_URL = 'https://paisiblefly.com/rendez-vous';
    public const DAY_SECS = 86400;

    /**
     * @return array{scanned:int,sent:int,stopped:int,expired:int,errors:int,details:list<string>}
     */
    public static function run(): array
    {
        $out = [
            'scanned' => 0,
            'sent' => 0,
            'stopped' => 0,
            'expired' => 0,
            'errors' => 0,
            'details' => [],
        ];
        $dir = PfVoyageStore::dir();
        if (!is_dir($dir)) {
            return $out;
        }
        $files = glob($dir . '/V-*.json');
        if (!is_array($files)) {
            return $out;
        }
        foreach ($files as $f) {
            if (substr(basename($f), -14) === '-messages.json') {
                continue;
            }
            try {
                $raw = json_decode((string) file_get_contents($f), true);
                if (!is_array($raw) || empty($raw['code'])) {
                    continue;
                }
                $out['scanned']++;
                $res = self::processRow($raw);
                if (!empty($res['sent'])) {
                    $out['sent']++;
                    $out['details'][] = $res['detail'];
                }
                if (!empty($res['stopped'])) {
                    $out['stopped']++;
                }
                if (!empty($res['expired'])) {
                    $out['expired']++;
                }
            } catch (Throwable $e) {
                $out['errors']++;
                $out['details'][] = basename($f) . ': ' . $e->getMessage();
            }
        }
        return $out;
    }

    /**
     * Stoppe les rappels de tous les dossiers voyage liés à cet e-mail (RDV validé).
     */
    public static function stopForEmail(string $email): int
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 0;
        }
        $n = 0;
        $dir = PfVoyageStore::dir();
        if (!is_dir($dir)) {
            return 0;
        }
        $files = glob($dir . '/V-*.json');
        if (!is_array($files)) {
            return 0;
        }
        foreach ($files as $f) {
            if (substr(basename($f), -14) === '-messages.json') {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($f), true);
            if (!is_array($raw)) {
                continue;
            }
            if (strtolower(trim((string) ($raw['email'] ?? ''))) !== $email) {
                continue;
            }
            $rappels = is_array($raw['rappels'] ?? null) ? $raw['rappels'] : [];
            if (!empty($rappels['stopped'])) {
                continue;
            }
            $rappels['stopped'] = true;
            $rappels['stopped_at'] = date('c');
            $rappels['stopped_reason'] = 'rdv_valide';
            $raw['rappels'] = $rappels;
            $raw['rappels_bureau'] = false;
            try {
                PfVoyageStore::saveRow($raw);
                $n++;
            } catch (Throwable $e) {
                continue;
            }
        }
        return $n;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function processRow(array $row): array
    {
        $code = PfVoyageStore::safeCode((string) ($row['code'] ?? ''));
        $rappels = is_array($row['rappels'] ?? null) ? $row['rappels'] : [];
        $active = !empty($row['rappels_bureau']) || !empty($rappels['active']);
        if (!$active && empty($rappels['sent'])) {
            $active = self::inferActive($row);
        }
        if (!empty($rappels['stopped']) || !$active) {
            return ['sent' => false, 'stopped' => !empty($rappels['stopped']), 'expired' => false];
        }

        $st = strtolower(trim((string) ($row['status'] ?? 'recu')));
        if (in_array($st, ['valide', 'refuse', 'en_cours', 'rdv'], true) || !empty($row['admin_changed'])) {
            return ['sent' => false, 'stopped' => false, 'expired' => false];
        }

        $email = strtolower(trim((string) ($row['email'] ?? '')));
        if ($email !== '' && self::hasValidatedRdv($email)) {
            $rappels['stopped'] = true;
            $rappels['stopped_at'] = date('c');
            $rappels['stopped_reason'] = 'rdv_valide';
            $row['rappels'] = $rappels;
            $row['rappels_bureau'] = false;
            PfVoyageStore::saveRow($row);
            return ['sent' => false, 'stopped' => true, 'expired' => false, 'detail' => $code . ' stoppé (RDV validé)'];
        }

        $created = strtotime((string) ($row['created_at'] ?? $row['created_at'] ?? '')) ?: time();
        $age = time() - $created;
        $deadline = $created + (PfVoyageStore::NEW_DAYS * self::DAY_SECS);
        $joursRestants = (int) max(0, ceil(($deadline - time()) / self::DAY_SECS));
        $sent = is_array($rappels['sent'] ?? null) ? $rappels['sent'] : [];

        $step = 0;
        if ($age >= self::DAY_SECS && empty($sent['1'])) {
            $step = 1;
            if ($joursRestants < 1) {
                $joursRestants = 4;
            }
        }
        if ($age >= 3 * self::DAY_SECS && empty($sent['2'])) {
            $step = 2;
        }
        if ($age >= 5 * self::DAY_SECS && empty($sent['3'])) {
            $step = 3;
            $joursRestants = 0;
        }

        $didSend = false;
        $detail = '';
        if ($step > 0) {
            self::sendStep($row, $step, $joursRestants);
            $sent[(string) $step] = date('c');
            $rappels['sent'] = $sent;
            $rappels['active'] = true;
            $row['rappels'] = $rappels;
            PfVoyageStore::saveRow($row);
            $didSend = true;
            $detail = $code . ' rappel ' . $step;
        }

        $expired = false;
        if ($age >= 5 * self::DAY_SECS && $st === 'recu' && empty($row['admin_changed'])) {
            $row = PfVoyageStore::maybeExpireNouveau($row);
            $expired = strtolower((string) ($row['status'] ?? '')) === 'non_confirme';
        }

        return [
            'sent' => $didSend,
            'stopped' => false,
            'expired' => $expired,
            'detail' => $detail,
        ];
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function inferActive(array $row): bool
    {
        $st = strtolower(trim((string) ($row['status'] ?? 'recu')));
        if ($st !== 'recu' || !empty($row['admin_changed'])) {
            return false;
        }
        if (!empty($row['pay_frais_dossier']) || !empty($row['pay_acompte']) || !empty($row['pay_totalite'])) {
            return false;
        }
        $pay = is_array($row['paiement'] ?? null) ? $row['paiement'] : [];
        $frais = strtolower(trim((string) ($pay['frais'] ?? '')));
        $ac = strtolower(trim((string) ($pay['acompte'] ?? '')));
        $tot = strtolower(trim((string) ($pay['totalite'] ?? '')));
        if ($frais === 'deja_paye' || $ac === 'deja_paye' || $tot === 'deja_solde') {
            return false;
        }
        return true;
    }

    public static function hasValidatedRdv(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return false;
        }
        $dir = dirname(__DIR__) . '/appointments';
        if (!is_dir($dir)) {
            return false;
        }
        $files = glob($dir . '/*.json');
        if (!is_array($files)) {
            return false;
        }
        $ok = ['validated', 'valide', 'confirmed', 'done', 'completed'];
        foreach ($files as $f) {
            $raw = json_decode((string) @file_get_contents($f), true);
            if (!is_array($raw)) {
                continue;
            }
            if (strtolower(trim((string) ($raw['email'] ?? ''))) !== $email) {
                continue;
            }
            $st = strtolower(trim((string) ($raw['status'] ?? '')));
            if (in_array($st, $ok, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function sendStep(array $row, int $step, int $joursRestants): void
    {
        $email = trim((string) ($row['email'] ?? ''));
        $nom = trim((string) ($row['nom'] ?? 'Client'));
        $code = strtoupper((string) ($row['code'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('E-mail client manquant pour ' . $code);
        }
        try {
            require_once __DIR__ . '/PfMail.php';
            require_once __DIR__ . '/PfMailTemplates.php';
            $tpl = PfMailTemplates::voyageRappelBureau($step, $code, $nom, $joursRestants, self::RDV_URL);
            PfMail::sendHtml($email, $nom, $tpl['subject'], $tpl['html'], []);
            require_once __DIR__ . '/PfCronNotif.php';
            PfCronNotif::sent(
                'voyage',
                $code,
                'Rappel ' . $step . '/3 envoyé au client pour le dossier ' . $code . '.'
            );
            try {
                if (!class_exists('PfKeynaAutomation', false)
                    && is_file(__DIR__ . '/PfKeynaAutomation.php')) {
                    require_once __DIR__ . '/PfKeynaAutomation.php';
                }
                if (class_exists('PfKeynaAutomation', false)) {
                    PfKeynaAutomation::mirrorAdminReminder('voyage', [
                        'telephone' => (string) ($row['telephone'] ?? ''),
                        'nom' => $nom,
                        'code' => $code,
                        'step' => $step,
                        'jours_restants' => $joursRestants,
                    ]);
                }
            } catch (Throwable $eWa) {
                /* WA optionnel */
            }
        } catch (Throwable $e) {
            require_once __DIR__ . '/PfCronNotif.php';
            PfCronNotif::failed('voyage', $code, $e->getMessage());
            throw $e;
        }
    }
}
