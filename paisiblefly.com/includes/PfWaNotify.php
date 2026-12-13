<?php
/**
 * Notifications WhatsApp Unipile (bourse, rappels paiement, formulaires, PDF).
 * Anti-spam : textes toujours reformulés + file PfWaBulk pour les lots.
 */
class PfWaNotify
{
    public const LOGIN_URL = 'https://paisiblefly.com/verification-etudiant.php';

    /**
     * Félicitations d’approbation bourse + lien espace étudiant.
     *
     * @param array<string,mixed>|null $meta
     * @return array{ok:bool,queued?:bool,sent?:bool,skipped?:bool,reason?:string,error?:string}
     */
    public static function notifyBourseApproved(string $dossier, $meta = null, $cfg = null, bool $force = false): array
    {
        $dossier = self::normalizeBourse($dossier);
        if ($dossier === '') {
            return ['ok' => false, 'error' => 'dossier invalide'];
        }
        if (!is_array($meta)) {
            $meta = self::loadMeta($dossier, $cfg);
        }
        if (!is_array($meta)) {
            $meta = ['dossier_number' => $dossier];
        }
        if (!$force && !self::isApproved($meta)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'not_approved'];
        }
        if (!$force && self::metaFlag($meta, 'wa_approved_notified_at') !== '') {
            return ['ok' => true, 'skipped' => true, 'reason' => 'already_sent'];
        }

        $phone = self::phoneFromMeta($meta);
        if ($phone === '') {
            return ['ok' => false, 'error' => 'téléphone absent'];
        }
        $nom = self::nameFromMeta($meta);
        $text = self::buildApprovalMessage($dossier, $nom, $dossier . '|' . $phone . '|' . date('Y-m-d-H'));
        $sent = self::sendTextNow($phone, $text, $cfg);
        if ($sent) {
            self::setMetaFlag($dossier, $meta, 'wa_approved_notified_at', date('c'), $cfg);
            self::setMetaFlag($dossier, $meta, 'wa_approved_notified_phone', $phone, $cfg);
            return ['ok' => true, 'sent' => true];
        }
        /* File d’attente si Unipile momentanément indisponible */
        $qid = self::enqueueJob([
            'phone' => $phone,
            'text' => $text,
            'dossier' => $dossier,
            'kind' => 'bourse_approved',
            'name' => $nom,
        ], $cfg);
        if ($qid !== '') {
            self::setMetaFlag($dossier, $meta, 'wa_approved_notified_at', date('c'), $cfg);
            return ['ok' => true, 'queued' => true];
        }
        return ['ok' => false, 'error' => 'envoi WhatsApp échoué'];
    }

    /**
     * Rappel de paiement / déblocage — toujours reformulé, via file anti-spam.
     *
     * @param array<string,mixed>|null $meta
     * @return array{ok:bool,queued?:bool,skipped?:bool,reason?:string,id?:string,error?:string}
     */
    public static function notifyPaymentReminder(
        string $dossier,
        $meta = null,
        string $kind = 'payment',
        $cfg = null,
        bool $force = false
    ): array {
        $dossier = self::normalizeBourse($dossier);
        if ($dossier === '') {
            return ['ok' => false, 'error' => 'dossier invalide'];
        }
        if (!is_array($meta)) {
            $meta = self::loadMeta($dossier, $cfg);
        }
        if (!is_array($meta)) {
            $meta = ['dossier_number' => $dossier];
        }
        $last = self::metaFlag($meta, 'wa_payment_reminder_last_at');
        if (!$force && $last !== '') {
            $ts = (int) @strtotime($last);
            if ($ts > 0 && (time() - $ts) < 18 * 3600) {
                return ['ok' => true, 'skipped' => true, 'reason' => 'cooldown'];
            }
        }
        $phone = self::phoneFromMeta($meta);
        if ($phone === '') {
            return ['ok' => false, 'error' => 'téléphone absent'];
        }
        $nom = self::nameFromMeta($meta);
        $seed = $dossier . '|' . $phone . '|' . $kind . '|' . date('Y-m-d-H') . '|' . bin2hex(random_bytes(2));
        $text = self::buildPaymentReminderMessage($dossier, $nom, $kind, $seed);
        $id = self::enqueueJob([
            'phone' => $phone,
            'text' => $text,
            'dossier' => $dossier,
            'kind' => 'payment_reminder_' . $kind,
            'name' => $nom,
        ], $cfg);
        if ($id === '') {
            return ['ok' => false, 'error' => 'queue failed'];
        }
        self::setMetaFlag($dossier, $meta, 'wa_payment_reminder_last_at', date('c'), $cfg);
        $count = (int) self::metaFlag($meta, 'wa_payment_reminder_count');
        self::setMetaFlag($dossier, $meta, 'wa_payment_reminder_count', (string) ($count + 1), $cfg);
        return ['ok' => true, 'queued' => true, 'id' => $id];
    }

    /**
     * Accusé de réception formulaire site (+ PDF optionnel).
     *
     * @return array{ok:bool,sent?:bool,pdf_sent?:bool,skipped?:bool,reason?:string,error?:string}
     */
    public static function notifyFormAck(
        string $phone,
        string $formLabel,
        string $code = '',
        string $nom = '',
        string $pdfPath = '',
        $cfg = null,
        string $dedupeKey = ''
    ): array {
        $phone = trim($phone);
        if ($phone === '' || strlen(preg_replace('/\D+/', '', $phone) ?? '') < 8) {
            return ['ok' => false, 'error' => 'téléphone invalide'];
        }
        $formLabel = trim($formLabel) !== '' ? trim($formLabel) : 'votre demande';
        $code = trim($code);
        $dedupeKey = $dedupeKey !== '' ? $dedupeKey : strtolower($formLabel . '|' . $code . '|' . preg_replace('/\D+/', '', $phone));
        if ($dedupeKey !== '' && self::wasAcked($dedupeKey, $cfg)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'already_acked'];
        }

        $seed = $dedupeKey . '|' . date('Y-m-d-H-i') . '|' . bin2hex(random_bytes(2));
        $text = self::buildFormAckMessage($formLabel, $code, $nom, $seed);
        $pdfPath = trim($pdfPath);
        $hasPdf = $pdfPath !== '' && is_file($pdfPath);

        if ($hasPdf) {
            $r = self::sendTextAndPdf($phone, $text, $pdfPath, $cfg);
            if (!empty($r['ok'])) {
                self::markAcked($dedupeKey, $cfg);
                return ['ok' => true, 'sent' => true, 'pdf_sent' => !empty($r['pdf_sent'])];
            }
            /* Fallback : texte seul puis PDF en file */
            if (self::sendTextNow($phone, $text, $cfg)) {
                self::markAcked($dedupeKey, $cfg);
                self::enqueuePdf($phone, $pdfPath, $text, $code, $cfg);
                return ['ok' => true, 'sent' => true, 'pdf_sent' => false];
            }
            return ['ok' => false, 'error' => (string) ($r['error'] ?? 'envoi échoué')];
        }

        if (self::sendTextNow($phone, $text, $cfg)) {
            self::markAcked($dedupeKey, $cfg);
            return ['ok' => true, 'sent' => true, 'pdf_sent' => false];
        }
        $id = self::enqueueJob([
            'phone' => $phone,
            'text' => $text,
            'dossier' => $code,
            'kind' => 'form_ack',
            'name' => $nom,
        ], $cfg);
        if ($id !== '') {
            self::markAcked($dedupeKey, $cfg);
            return ['ok' => true, 'sent' => false, 'queued' => true];
        }
        return ['ok' => false, 'error' => 'envoi WhatsApp échoué'];
    }

    /**
     * Envoie un PDF déjà généré dans la conversation WhatsApp du client.
     *
     * @return array{ok:bool,pdf_sent?:bool,chat_id?:string,error?:string}
     */
    public static function sendPdfToPhone(string $phone, string $pdfPath, string $caption = '', $cfg = null): array
    {
        $phone = trim($phone);
        $pdfPath = trim($pdfPath);
        if ($phone === '' || $pdfPath === '' || !is_file($pdfPath)) {
            return ['ok' => false, 'error' => 'phone/pdf manquant'];
        }
        $caption = trim($caption);
        if ($caption === '') {
            $caption = 'Voici votre document PDF Paisible Fly.';
        }
        return self::sendTextAndPdf($phone, $caption, $pdfPath, $cfg);
    }

    /**
     * Scan des meta_B-*.json : dossiers nouvellement approuvés sans notif WA.
     *
     * @return array{ok:bool,checked:int,sent:int,queued:int,skipped:int,errors:int,details:list<string>}
     */
    public static function scanNewApprovals($cfg = null, int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $files = self::listMetaFiles($cfg);
        $checked = 0;
        $sent = 0;
        $queued = 0;
        $skipped = 0;
        $errors = 0;
        $details = [];
        foreach ($files as $file) {
            if ($checked >= $limit) {
                break;
            }
            $base = basename($file);
            if (!preg_match('/^meta_(B-\d{3}-\d{3})\.json$/i', $base, $m)) {
                continue;
            }
            $dossier = strtoupper($m[1]);
            $raw = json_decode((string) @file_get_contents($file), true);
            if (!is_array($raw)) {
                continue;
            }
            $checked++;
            if (!self::isApproved($raw)) {
                $skipped++;
                continue;
            }
            if (self::metaFlag($raw, 'wa_approved_notified_at') !== '') {
                $skipped++;
                continue;
            }
            $r = self::notifyBourseApproved($dossier, $raw, $cfg, false);
            if (!empty($r['sent'])) {
                $sent++;
                $details[] = 'sent:' . $dossier;
            } elseif (!empty($r['queued'])) {
                $queued++;
                $details[] = 'queued:' . $dossier;
            } elseif (!empty($r['skipped'])) {
                $skipped++;
            } else {
                $errors++;
                $details[] = 'fail:' . $dossier . ':' . (string) ($r['error'] ?? '');
            }
            usleep(200000);
        }
        return [
            'ok' => true,
            'checked' => $checked,
            'sent' => $sent,
            'queued' => $queued,
            'skipped' => $skipped,
            'errors' => $errors,
            'details' => $details,
        ];
    }

    /**
     * File d’attente rappels paiement pour une liste de dossiers (force_rappels / cron).
     *
     * @param list<string> $dossiers
     * @return array{ok:bool,queued:int,skipped:int,errors:int}
     */
    public static function enqueuePaymentRemindersForDossiers(array $dossiers, $cfg = null, string $kind = 'payment', bool $force = false): array
    {
        $queued = 0;
        $skipped = 0;
        $errors = 0;
        foreach ($dossiers as $d) {
            $r = self::notifyPaymentReminder((string) $d, null, $kind, $cfg, $force);
            if (!empty($r['queued'])) {
                $queued++;
            } elseif (!empty($r['skipped'])) {
                $skipped++;
            } else {
                $errors++;
            }
        }
        return ['ok' => true, 'queued' => $queued, 'skipped' => $skipped, 'errors' => $errors];
    }

    /* ——— Message builders (variation anti-spam) ——— */

    public static function buildApprovalMessage(string $dossier, string $nom = '', string $seed = ''): string
    {
        $dossier = strtoupper(trim($dossier));
        $seed = $seed !== '' ? $seed : ($dossier . '|' . bin2hex(random_bytes(3)));
        $hello = self::pick([
            'Félicitations',
            'Bravo',
            'Excellente nouvelle',
            'Nous avons une belle nouvelle',
        ], $seed . 'h');
        $nameBit = trim($nom) !== '' ? (' ' . trim($nom)) : '';
        $middles = [
            "{$hello}{$nameBit} ! Votre dossier {$dossier} a été approuvé. Connectez-vous à votre espace étudiant pour finaliser et profiter de votre bourse :",
            "{$hello}{$nameBit} : le dossier {$dossier} est désormais approuvé. Accédez à votre espace de vérification étudiant ici :",
            "Bonne nouvelle{$nameBit} — votre candidature {$dossier} est approuvée. Voici le lien direct vers votre espace étudiant :",
            "{$hello}{$nameBit} ! Paisible Fly confirme l’approbation du dossier {$dossier}. Connectez-vous dès maintenant :",
        ];
        $closers = [
            "\n👉 " . self::LOGIN_URL,
            "\nLien : " . self::LOGIN_URL . "\nÀ très bientôt.",
            "\nEspace étudiant : " . self::LOGIN_URL,
            "\n" . self::LOGIN_URL . "\n— L’équipe Paisible Fly",
        ];
        return self::pick($middles, $seed . 'm') . self::pick($closers, $seed . 'c');
    }

    public static function buildPaymentReminderMessage(string $dossier, string $nom, string $kind, string $seed = ''): string
    {
        $dossier = strtoupper(trim($dossier));
        $seed = $seed !== '' ? $seed : ($dossier . '|' . $kind . '|' . bin2hex(random_bytes(3)));
        $opens = [
            'Cher/Chère client(e)',
            'Bonjour cher/chère client(e)',
            'Cher client, chère cliente',
            'Hello',
        ];
        if (trim($nom) !== '') {
            $opens[] = 'Bonjour ' . trim($nom);
            $opens[] = 'Cher/Chère ' . trim($nom);
        }
        $isLock = (strpos($kind, 'block') !== false || strpos($kind, 'lock') !== false || $kind === 'bloques');
        if ($isLock) {
            $middles = [
                "votre dossier {$dossier} nécessite une action urgente sur l’espace étudiant afin de débloquer votre compte et régulariser le paiement.",
                "le compte lié au dossier {$dossier} est temporairement bloqué. Merci de vous connecter pour débloquer et poursuivre le paiement.",
                "nous vous relançons au sujet du dossier {$dossier} : connectez-vous pour débloquer votre espace et finaliser le règlement.",
                "concernant {$dossier}, une connexion sur l’espace étudiant est requise pour lever le blocage et régulariser votre situation.",
            ];
        } else {
            $middles = [
                "nous vous rappelons le paiement lié à votre dossier {$dossier}. Merci de vous connecter à votre espace étudiant pour régulariser rapidement.",
                "un rappel concernant le règlement du dossier {$dossier} : connectez-vous à l’espace étudiant afin de finaliser le paiement.",
                "votre dossier {$dossier} attend encore le paiement. Accédez à votre espace pour procéder au règlement en toute sécurité.",
                "relance paiement pour le dossier {$dossier} — merci de finaliser via votre espace étudiant dès que possible.",
                "au sujet du dossier {$dossier}, pensez à régulariser le paiement depuis votre espace étudiant Paisible Fly.",
            ];
        }
        $closers = [
            "\n👉 " . self::LOGIN_URL,
            "\nLien : " . self::LOGIN_URL,
            "\nEspace : " . self::LOGIN_URL . "\nMerci.",
            "\n" . self::LOGIN_URL . "\n— Paisible Fly",
        ];
        $o = self::pick($opens, $seed . 'o');
        $m = self::pick($middles, $seed . 'm');
        $c = self::pick($closers, $seed . 'c');
        return $o . ', ' . $m . $c;
    }

    public static function buildFormAckMessage(string $formLabel, string $code = '', string $nom = '', string $seed = ''): string
    {
        $seed = $seed !== '' ? $seed : ($formLabel . '|' . $code . '|' . bin2hex(random_bytes(3)));
        $nameBit = trim($nom) !== '' ? (' ' . trim($nom)) : '';
        $ref = $code !== '' ? " (réf. {$code})" : '';
        $variants = [
            "Bonjour{$nameBit}, nous avons bien reçu votre demande « {$formLabel} »{$ref}. Elle est prise en compte par Paisible Fly – Agency.",
            "Cher/Chère client(e){$nameBit}, confirmation : votre formulaire {$formLabel}{$ref} a bien été enregistré. Notre équipe le traite.",
            "Merci{$nameBit} ! Votre soumission « {$formLabel} »{$ref} est bien arrivée. L’agence Paisible Fly s’en occupe.",
            "Accusé de réception{$nameBit} : la demande {$formLabel}{$ref} est prise en charge. Vous serez contacté(e) si besoin.",
            "Hello{$nameBit}, votre dossier {$formLabel}{$ref} est bien enregistré côté Paisible Fly. Merci pour votre confiance.",
        ];
        return self::pick($variants, $seed);
    }

    /* ——— Phone / meta helpers ——— */

    /** @param array<string,mixed> $meta */
    public static function phoneFromMeta(array $meta): string
    {
        $candidates = [
            $meta['telephone'] ?? '',
            $meta['phone'] ?? '',
            $meta['whatsapp'] ?? '',
            $meta['tel'] ?? '',
            $meta['mobile'] ?? '',
        ];
        if (!empty($meta['profil']) && is_array($meta['profil'])) {
            $candidates[] = $meta['profil']['telephone'] ?? '';
            $candidates[] = $meta['profil']['phone'] ?? '';
            $candidates[] = $meta['profil']['whatsapp'] ?? '';
        }
        foreach ($candidates as $c) {
            $c = trim((string) $c);
            if ($c !== '' && strlen(preg_replace('/\D+/', '', $c) ?? '') >= 8) {
                return $c;
            }
        }
        return '';
    }

    /** @param array<string,mixed> $meta */
    public static function nameFromMeta(array $meta): string
    {
        $n = trim((string) ($meta['nom_complet'] ?? $meta['nom'] ?? ''));
        if ($n !== '') {
            return $n;
        }
        if (!empty($meta['profil']) && is_array($meta['profil'])) {
            return trim((string) ($meta['profil']['nom_complet'] ?? $meta['profil']['nom'] ?? ''));
        }
        return '';
    }

    /** @param array<string,mixed> $meta */
    public static function isApproved(array $meta): bool
    {
        if (!empty($meta['approuve']) || !empty($meta['approved'])) {
            return true;
        }
        $pct = (int) ($meta['pourcentage'] ?? $meta['diagnostic'] ?? 0);
        return $pct >= 50;
    }

    /* ——— Internals ——— */

    /** @param array{phone:string,text:string,dossier?:string,kind?:string,name?:string} $job */
    private static function enqueueJob(array $job, $cfg = null): string
    {
        if (!is_file(__DIR__ . '/PfWaBulk.php')) {
            return '';
        }
        require_once __DIR__ . '/PfWaBulk.php';
        if (!class_exists('PfWaBulk', false)) {
            return '';
        }
        if (method_exists('PfWaBulk', 'enqueue')) {
            return (string) PfWaBulk::enqueue($job, $cfg);
        }
        return '';
    }

    private static function enqueuePdf(string $phone, string $pdfPath, string $caption, string $code, $cfg = null): void
    {
        /* Stocke un job spécial traité par runPdfDue */
        $dir = self::pdfQueueDir($cfg);
        $id = 'wapdf_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(3)), 0, 6);
        @file_put_contents($dir . '/' . $id . '.json', json_encode([
            'id' => $id,
            'phone' => $phone,
            'pdf' => $pdfPath,
            'text' => $caption,
            'dossier' => $code,
            'due_at' => time() + 8,
            'queued_at' => date('c'),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    /**
     * Traite la file PDF différée (appelée par le cron).
     *
     * @return array{ok:bool,processed:int,sent:int,errors:int}
     */
    public static function runPdfDue($cfg = null, int $max = 5): array
    {
        $max = max(1, min(15, $max));
        $processed = 0;
        $sent = 0;
        $errors = 0;
        $files = @glob(self::pdfQueueDir($cfg) . '/*.json') ?: [];
        usort($files, static function ($a, $b) {
            $ja = json_decode((string) @file_get_contents($a), true);
            $jb = json_decode((string) @file_get_contents($b), true);
            return ((int) ($ja['due_at'] ?? 0)) <=> ((int) ($jb['due_at'] ?? 0));
        });
        $now = time();
        foreach ($files as $file) {
            if ($processed >= $max) {
                break;
            }
            $job = json_decode((string) @file_get_contents($file), true);
            if (!is_array($job)) {
                @unlink($file);
                continue;
            }
            if ((int) ($job['due_at'] ?? 0) > $now) {
                continue;
            }
            $processed++;
            @unlink($file);
            $r = self::sendTextAndPdf(
                (string) ($job['phone'] ?? ''),
                (string) ($job['text'] ?? ''),
                (string) ($job['pdf'] ?? ''),
                $cfg
            );
            if (!empty($r['ok'])) {
                $sent++;
            } else {
                $errors++;
            }
            sleep(random_int(2, 4));
        }
        return ['ok' => true, 'processed' => $processed, 'sent' => $sent, 'errors' => $errors];
    }

    private static function sendTextNow(string $phone, string $text, $cfg = null): bool
    {
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return false;
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!class_exists('PfUnipile', false) || !method_exists('PfUnipile', 'startChatByPhone')) {
            return false;
        }
        try {
            $r = PfUnipile::startChatByPhone($phone, $text, '', $cfg);
            if (!empty($r['ok'])) {
                return true;
            }
            if (!empty($r['chat_id']) && method_exists('PfUnipile', 'sendChatMessage')) {
                $s = PfUnipile::sendChatMessage((string) $r['chat_id'], $text, (string) ($r['account_id'] ?? ''), $cfg);
                return !empty($s['ok']);
            }
        } catch (Throwable $e) {
            return false;
        }
        return false;
    }

    /**
     * @return array{ok:bool,pdf_sent?:bool,chat_id?:string,error?:string}
     */
    private static function sendTextAndPdf(string $phone, string $text, string $pdfPath, $cfg = null): array
    {
        if (!is_file(__DIR__ . '/PfUnipile.php')) {
            return ['ok' => false, 'error' => 'PfUnipile manquant'];
        }
        require_once __DIR__ . '/PfUnipile.php';
        if (!class_exists('PfUnipile', false)) {
            return ['ok' => false, 'error' => 'PfUnipile absent'];
        }
        try {
            $opened = PfUnipile::startChatByPhone($phone, $text !== '' ? $text : ' ', '', $cfg);
            $chatId = trim((string) ($opened['chat_id'] ?? ''));
            $accountId = trim((string) ($opened['account_id'] ?? ''));
            if ($chatId === '' && empty($opened['ok'])) {
                return ['ok' => false, 'error' => (string) ($opened['error'] ?? 'chat impossible')];
            }
            if ($chatId === '') {
                /* startChat a parfois envoyé le texte sans renvoyer l’id — retry ouverture sans texte */
                $opened2 = PfUnipile::startChatByPhone($phone, '', $accountId, $cfg);
                $chatId = trim((string) ($opened2['chat_id'] ?? ''));
                if ($accountId === '') {
                    $accountId = trim((string) ($opened2['account_id'] ?? ''));
                }
            }
            if ($chatId === '' || !method_exists('PfUnipile', 'sendChatAttachment')) {
                return ['ok' => !empty($opened['ok']), 'pdf_sent' => false, 'error' => 'chat_id manquant pour PDF'];
            }
            $att = PfUnipile::sendChatAttachment($chatId, $pdfPath, $accountId, $cfg, [
                'text' => $text !== '' ? $text : 'Document PDF Paisible Fly',
            ]);
            return [
                'ok' => !empty($att['ok']) || !empty($opened['ok']),
                'pdf_sent' => !empty($att['ok']),
                'chat_id' => $chatId,
                'error' => empty($att['ok']) ? (string) ($att['error'] ?? 'pdf fail') : '',
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** @return array<string,mixed>|null */
    private static function loadMeta(string $dossier, $cfg = null): ?array
    {
        if (is_file(__DIR__ . '/PfMail.php')) {
            require_once __DIR__ . '/PfMail.php';
            if (class_exists('PfMail', false) && method_exists('PfMail', 'loadMeta')) {
                try {
                    $m = PfMail::loadMeta($dossier);
                    return is_array($m) ? $m : null;
                } catch (Throwable $e) {
                    /* fall through */
                }
            }
        }
        foreach (self::metaPaths($dossier, $cfg) as $p) {
            if (is_file($p)) {
                $raw = json_decode((string) @file_get_contents($p), true);
                if (is_array($raw)) {
                    return $raw;
                }
            }
        }
        return null;
    }

    /** @param array<string,mixed> $meta */
    private static function metaFlag(array $meta, string $key): string
    {
        if (isset($meta['mails']) && is_array($meta['mails']) && isset($meta['mails'][$key])) {
            return trim((string) $meta['mails'][$key]);
        }
        return trim((string) ($meta[$key] ?? ''));
    }

    /** @param array<string,mixed> $meta */
    private static function setMetaFlag(string $dossier, array &$meta, string $key, string $value, $cfg = null): void
    {
        if (!isset($meta['mails']) || !is_array($meta['mails'])) {
            $meta['mails'] = [];
        }
        $meta['mails'][$key] = $value;
        if (is_file(__DIR__ . '/PfMail.php')) {
            require_once __DIR__ . '/PfMail.php';
            if (class_exists('PfMail', false) && method_exists('PfMail', 'saveMeta')) {
                try {
                    PfMail::saveMeta($dossier, $meta);
                    return;
                } catch (Throwable $e) {
                    /* fall through */
                }
            }
        }
        foreach (self::metaPaths($dossier, $cfg) as $p) {
            $dir = dirname($p);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents($p, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
            break;
        }
    }

    /** @return list<string> */
    private static function metaPaths(string $dossier, $cfg = null): array
    {
        $gen = self::generatedRoot($cfg);
        $root = dirname(__DIR__);
        return [
            $gen . '/meta_' . $dossier . '.json',
            $gen . '/meta/' . $dossier . '.json',
            $root . '/generated/meta_' . $dossier . '.json',
            $root . '/formulaire-bourse/generated/meta_' . $dossier . '.json',
        ];
    }

    /** @return list<string> */
    private static function listMetaFiles($cfg = null): array
    {
        $gen = self::generatedRoot($cfg);
        $out = [];
        foreach ([
            $gen . '/meta_B-*.json',
            $gen . '/meta/B-*.json',
            dirname(__DIR__) . '/generated/meta_B-*.json',
            dirname(__DIR__) . '/formulaire-bourse/generated/meta_B-*.json',
        ] as $pat) {
            $found = @glob($pat) ?: [];
            foreach ($found as $f) {
                $out[$f] = $f;
            }
        }
        return array_values($out);
    }

    private static function generatedRoot($cfg = null): string
    {
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            return rtrim((string) $cfg['paths']['generated'], '/\\');
        }
        $d = dirname(__DIR__) . '/generated';
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        return $d;
    }

    private static function pdfQueueDir($cfg = null): string
    {
        $d = self::generatedRoot($cfg) . '/wa-pdf-queue';
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        return $d;
    }

    private static function ackPath($cfg = null): string
    {
        return self::generatedRoot($cfg) . '/wa-form-acks.json';
    }

    private static function wasAcked(string $key, $cfg = null): bool
    {
        $path = self::ackPath($cfg);
        if (!is_file($path)) {
            return false;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return false;
        }
        $at = (int) ($raw[$key] ?? 0);
        return $at > 0 && (time() - $at) < 86400;
    }

    private static function markAcked(string $key, $cfg = null): void
    {
        $path = self::ackPath($cfg);
        $raw = [];
        if (is_file($path)) {
            $decoded = json_decode((string) @file_get_contents($path), true);
            if (is_array($decoded)) {
                $raw = $decoded;
            }
        }
        $now = time();
        $raw[$key] = $now;
        /* Purge > 7 jours */
        foreach ($raw as $k => $ts) {
            if (!is_int($ts) || ($now - $ts) > 7 * 86400) {
                unset($raw[$k]);
            }
        }
        @file_put_contents($path, json_encode($raw, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private static function normalizeBourse(string $dossier): string
    {
        $dossier = strtoupper(preg_replace('/\s+/', '', trim($dossier)) ?? '');
        if (preg_match('/^B-?(\d{3})-?(\d{3})$/', $dossier, $m)) {
            return 'B-' . $m[1] . '-' . $m[2];
        }
        return preg_match('/^B-\d{3}-\d{3}$/', $dossier) ? $dossier : '';
    }

    /** @param list<string> $items */
    private static function pick(array $items, string $seed): string
    {
        $n = count($items);
        if ($n === 0) {
            return '';
        }
        if ($n === 1) {
            return $items[0];
        }
        return $items[abs((int) sprintf('%u', crc32($seed))) % $n];
    }
}
