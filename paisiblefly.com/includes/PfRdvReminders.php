<?php
/**
 * Rappels RDV automatiques multi-étapes
 * - demain (≤1 j)  → 3 rappels
 * - dans 2 jours   → 5 rappels
 * - 3 à 30 jours   → 10 rappels
 */
class PfRdvReminders
{
    public static function daysUntil(string $dateRdv, string $heureRdv = '09:00', ?DateTimeZone $tz = null): int
    {
        $tz = $tz ?: new DateTimeZone('Africa/Kinshasa');
        $heureRdv = trim($heureRdv) !== '' ? $heureRdv : '09:00';
        $rdv = DateTime::createFromFormat('Y-m-d H:i', $dateRdv . ' ' . $heureRdv, $tz);
        if (!$rdv) {
            return -1;
        }
        $now = new DateTime('now', $tz);
        $now->setTime(0, 0, 0);
        $day = clone $rdv;
        $day->setTime(0, 0, 0);
        return (int) floor(($day->getTimestamp() - $now->getTimestamp()) / 86400);
    }

    public static function planKind(int $daysAhead): string
    {
        if ($daysAhead <= 1) {
            return 'd1';
        }
        if ($daysAhead === 2) {
            return 'd2';
        }
        return 'd30';
    }

    /** Offsets en minutes avant le RDV */
    public static function offsetsForKind(string $kind): array
    {
        if ($kind === 'd1') {
            return [20 * 60, 8 * 60, 30]; /* ~20h, ~8h, 30 min */
        }
        if ($kind === 'd2') {
            return [48 * 60, 36 * 60, 24 * 60, 12 * 60, 30];
        }
        /* 10 rappels sur ~30 jours — dernier = 30 min avant */
        return [
            29 * 1440, 21 * 1440, 14 * 1440, 10 * 1440, 7 * 1440,
            5 * 1440, 3 * 1440, 2 * 1440, 24 * 60, 30,
        ];
    }

    public static function humanRemain(int $minutes): string
    {
        $minutes = max(0, $minutes);
        if ($minutes < 60) {
            return $minutes . ' minute' . ($minutes > 1 ? 's' : '');
        }
        $h = (int) floor($minutes / 60);
        $m = $minutes % 60;
        if ($h < 48) {
            return $h . ' heure' . ($h > 1 ? 's' : '') . ($m > 0 ? ' et ' . $m . ' min' : '');
        }
        $d = (int) floor($h / 24);
        $rh = $h % 24;
        return $d . ' jour' . ($d > 1 ? 's' : '') . ($rh > 0 ? ' et ' . $rh . ' h' : '');
    }

    /**
     * SMS ~30 min avant le RDV (Infobip).
     *
     * @param array<string,mixed> $appt
     * @return array{success:bool,message:string}
     */
    public static function sendReminder30Sms(array $appt): array
    {
        $phone = trim((string) ($appt['telephone'] ?? ''));
        if ($phone === '') {
            $dial = trim((string) ($appt['dial'] ?? ''));
            $local = preg_replace('/\D+/', '', (string) ($appt['tel'] ?? $appt['phone'] ?? '')) ?: '';
            if ($dial !== '' && $local !== '') {
                $phone = $dial . $local;
            }
        }
        if ($phone === '') {
            return ['success' => false, 'message' => 'Aucun numéro de téléphone sur le RDV.'];
        }
        $code = trim((string) ($appt['code'] ?? ''));
        if ($code === '') {
            $code = 'RDV';
        }
        $text = 'Cher client, votre rendez-vous (' . $code . ') reste 30min veuillez vous présenter dans nos locaux.';
        $infobip = __DIR__ . '/PfInfobip.php';
        if (!is_file($infobip)) {
            return ['success' => false, 'message' => 'Module SMS Infobip indisponible.'];
        }
        require_once $infobip;
        if (!class_exists('PfInfobip', false)) {
            return ['success' => false, 'message' => 'Classe PfInfobip introuvable.'];
        }
        $r = PfInfobip::sendSms($phone, $text);
        if (empty($r['success'])) {
            return [
                'success' => false,
                'message' => (string) ($r['message'] ?? 'Envoi SMS impossible.'),
            ];
        }

        return ['success' => true, 'message' => 'SMS envoyé.'];
    }

    /**
     * Crée / met à jour le plan de rappels sur le RDV.
     * @return array plan
     */
    public static function ensurePlan(array &$appt): array
    {
        $tz = new DateTimeZone('Africa/Kinshasa');
        $date = (string) ($appt['date_rdv'] ?? '');
        $heure = (string) ($appt['heure_rdv'] ?? '09:00');
        $days = self::daysUntil($date, $heure, $tz);
        if ($days < 0) {
            return is_array($appt['reminder_plan'] ?? null) ? $appt['reminder_plan'] : [];
        }
        $kind = self::planKind($days);
        $existing = (isset($appt['reminder_plan']) && is_array($appt['reminder_plan']))
            ? $appt['reminder_plan']
            : null;

        /* Ne pas écraser un plan déjà partiellement envoyé pour le même créneau */
        if ($existing && ($existing['kind'] ?? '') === $kind
            && ($existing['date_rdv'] ?? '') === $date
            && ($existing['heure_rdv'] ?? '') === $heure
            && !empty($existing['steps']) && is_array($existing['steps'])) {
            /* Migrer ancien offset 45 min → 30 min (si pas encore envoyé) */
            $migrated = false;
            foreach ($existing['steps'] as &$s) {
                if (!is_array($s) || !empty($s['sent'])) {
                    continue;
                }
                if ((int) ($s['offset_min'] ?? 0) === 45) {
                    $s['offset_min'] = 30;
                    $migrated = true;
                }
            }
            unset($s);
            if ($migrated) {
                $appt['reminder_plan'] = $existing;
            }
            return $existing;
        }

        $offsets = self::offsetsForKind($kind);
        $steps = [];
        foreach ($offsets as $i => $off) {
            $prevSent = false;
            $prevAt = '';
            if ($existing && !empty($existing['steps'][$i]) && is_array($existing['steps'][$i])) {
                $prevSent = !empty($existing['steps'][$i]['sent']);
                $prevAt = (string) ($existing['steps'][$i]['sent_at'] ?? '');
            }
            $steps[] = [
                'id' => 'r' . ($i + 1),
                'index' => $i + 1,
                'offset_min' => (int) $off,
                'sent' => $prevSent,
                'sent_at' => $prevAt,
            ];
        }
        $plan = [
            'kind' => $kind,
            'count' => count($steps),
            'date_rdv' => $date,
            'heure_rdv' => $heure,
            'created_at' => date('c'),
            'steps' => $steps,
        ];
        $appt['reminder_plan'] = $plan;
        return $plan;
    }

    public static function messageCopy(string $kind, int $index, string $remain, string $nom, string $code): array
    {
        $nom = trim($nom) !== '' ? $nom : 'Client';
        $sets = [
            'd1' => [
                1 => [
                    'title' => 'Votre rendez-vous est demain',
                    'lead' => 'Très cher(e) ' . $nom . ', votre rendez-vous <strong>' . $code . '</strong> approche : il reste environ <strong>' . $remain . '</strong>.',
                    'tip' => 'Préparez vos documents et confirmez votre trajet dès maintenant.',
                ],
                2 => [
                    'title' => 'Rappel du jour',
                    'lead' => 'Bonjour ' . $nom . ', encore environ <strong>' . $remain . '</strong> avant votre rendez-vous <strong>' . $code . '</strong>.',
                    'tip' => 'Pensez à arriver quelques minutes en avance à l’agence.',
                ],
                3 => [
                    'title' => 'C’est bientôt !',
                    'lead' => $nom . ', votre rendez-vous <strong>' . $code . '</strong> commence dans environ <strong>' . $remain . '</strong>.',
                    'tip' => 'Nous vous attendons : 110, Av. Lokolela – Kinshasa.',
                ],
            ],
            'd2' => [
                1 => [
                    'title' => 'Rendez-vous dans 2 jours',
                    'lead' => 'Bonjour ' . $nom . ', votre RDV <strong>' . $code . '</strong> est dans environ <strong>' . $remain . '</strong>.',
                    'tip' => 'Notez bien la date dans votre agenda.',
                ],
                2 => [
                    'title' => 'On se rapproche',
                    'lead' => $nom . ', il reste environ <strong>' . $remain . '</strong> avant <strong>' . $code . '</strong>.',
                    'tip' => 'Vérifiez vos pièces d’identité et documents utiles.',
                ],
                3 => [
                    'title' => 'Rappel intermédiaire',
                    'lead' => 'Encore environ <strong>' . $remain . '</strong> pour votre rendez-vous <strong>' . $code . '</strong>.',
                    'tip' => 'Besoin de reporter ? Utilisez le bouton dans vos e-mails.',
                ],
                4 => [
                    'title' => 'Dernière ligne droite',
                    'lead' => $nom . ', plus que <strong>' . $remain . '</strong> avant <strong>' . $code . '</strong>.',
                    'tip' => 'Préparez vos questions pour l’échange avec l’agence.',
                ],
                5 => [
                    'title' => 'Presque l’heure',
                    'lead' => 'Votre rendez-vous <strong>' . $code . '</strong> est dans environ <strong>' . $remain . '</strong>.',
                    'tip' => 'À tout de suite chez Paisible Fly.',
                ],
            ],
            'd30' => [
                1 => ['title' => 'Bienvenue dans le parcours', 'lead' => $nom . ', votre RDV <strong>' . $code . '</strong> est prévu dans environ <strong>' . $remain . '</strong>.', 'tip' => 'Conservez ce code : il est unique.'],
                2 => ['title' => 'Rappel de planification', 'lead' => 'Toujours environ <strong>' . $remain . '</strong> avant <strong>' . $code . '</strong>.', 'tip' => 'Organisez-vous sereinement.'],
                3 => ['title' => 'À mi-parcours', 'lead' => $nom . ', il reste environ <strong>' . $remain . '</strong> avant votre rendez-vous.', 'tip' => 'Préparez progressivement vos documents.'],
                4 => ['title' => 'Compte à rebours', 'lead' => 'Rendez-vous <strong>' . $code . '</strong> : environ <strong>' . $remain . '</strong> restants.', 'tip' => 'Confirmez votre disponibilité.'],
                5 => ['title' => 'Une semaine approche', 'lead' => 'Bonjour ' . $nom . ', encore environ <strong>' . $remain . '</strong> avant <strong>' . $code . '</strong>.', 'tip' => 'Vérifiez l’adresse de l’agence.'],
                6 => ['title' => 'On accélère', 'lead' => 'Plus que <strong>' . $remain . '</strong> pour votre passage Paisible Fly.', 'tip' => 'Listez vos questions.'],
                7 => ['title' => 'Dans quelques jours', 'lead' => $nom . ', votre RDV <strong>' . $code . '</strong> est dans environ <strong>' . $remain . '</strong>.', 'tip' => 'Préparez vos documents finaux.'],
                8 => ['title' => 'Presque demain', 'lead' => 'Environ <strong>' . $remain . '</strong> avant <strong>' . $code . '</strong>.', 'tip' => 'Planifiez votre trajet.'],
                9 => ['title' => 'Rappel J-1', 'lead' => 'Votre rendez-vous est demain — il reste environ <strong>' . $remain . '</strong>.', 'tip' => 'Reposez-vous bien ce soir.'],
                10 => ['title' => 'Dernier rappel', 'lead' => $nom . ', <strong>' . $code . '</strong> dans environ <strong>' . $remain . '</strong>.', 'tip' => 'Nous vous attendons à l’agence.'],
            ],
        ];
        $pack = $sets[$kind][$index] ?? $sets['d1'][1];
        return $pack;
    }

    public static function buildMail(array $appt, array $step, int $remainMin): array
    {
        if (!class_exists('PfRdvMails', false) && is_file(__DIR__ . '/PfRdvMails.php')) {
            require_once __DIR__ . '/PfRdvMails.php';
        }
        $plan = $appt['reminder_plan'] ?? [];
        $kind = (string) ($plan['kind'] ?? 'd1');
        $index = (int) ($step['index'] ?? 1);
        $code = (string) ($appt['code'] ?? '');
        $nom = (string) ($appt['nom'] ?? 'Client');
        $remain = self::humanRemain($remainMin);
        $copy = self::messageCopy($kind, $index, $remain, $nom, $code);
        $total = (int) ($plan['count'] ?? count($plan['steps'] ?? []));

        $inner = '';
        if (!class_exists('PfMailTemplates', false) && is_file(__DIR__ . '/PfMailTemplates.php')) {
            require_once __DIR__ . '/PfMailTemplates.php';
        }
        if (!class_exists('PfRdvMails', false) && is_file(__DIR__ . '/PfRdvMails.php')) {
            require_once __DIR__ . '/PfRdvMails.php';
        }
        if (class_exists('PfMailTemplates', false) && class_exists('PfRdvMails', false)) {
            $tones = ['gold', 'navy', 'info', 'success', 'warn'];
            $tone = $tones[($index - 1) % count($tones)];
            $inner .= PfMailTemplates::badge('Rappel ' . $index . '/' . max(1, $total), $tone === 'warn' ? 'gold' : $tone);
            $inner .= '<div style="margin:8px 0 16px;padding:16px;border-radius:16px;background:linear-gradient(135deg,#eff6ff,#ecfdf5 50%,#fffbeb);border:1px solid #93c5fd;box-shadow:0 10px 28px rgba(11,61,110,.12);">'
                . '<div style="text-align:center;font-size:26px;margin-bottom:6px;">⏰</div>'
                . '<div style="text-align:center;font-size:18px;font-weight:800;color:#0b3d6e;">' . PfRdvMails::h($copy['title']) . '</div>'
                . '<div style="text-align:center;margin-top:8px;font-size:13px;font-weight:700;color:#047857;">Temps restant : ' . PfRdvMails::h($remain) . '</div>'
                . '</div>';
            $inner .= PfMailTemplates::p($copy['lead']);
            $inner .= PfMailTemplates::noteBox('💡 ' . $copy['tip'], 'info');
            $inner .= PfRdvMails::codeBadgePublic($code);
            $inner .= PfRdvMails::detailsCardPublic($appt);
            $inner .= PfMailTemplates::noteBox(
                '📍 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa.',
                'gold'
            );
            $inner .= PfRdvMails::manageBtnsPublic($code);
        } else {
            $inner = '<p>' . htmlspecialchars($copy['lead'], ENT_QUOTES, 'UTF-8') . '</p>'
                . '<p>' . htmlspecialchars($copy['tip'], ENT_QUOTES, 'UTF-8') . '</p>';
        }

        $html = class_exists('PfRdvMails', false)
            ? PfRdvMails::wrapPublic($copy['title'], $inner, 'navy')
            : '<html><body>' . $inner . '</body></html>';

        return [
            'subject' => 'Rappel ' . $index . '/' . max(1, $total) . ' – ' . $code . ' – ' . $remain,
            'html' => $html,
            'alt' => strip_tags($copy['lead'] . ' ' . $copy['tip']),
        ];
    }

    /**
     * Traite les rappels dus (y compris rattrapage).
     * Pour le rappel ~30 min : e-mail client + e-mail agence (infos@).
     * @param callable(string,string,array):void $sendMail function ($email, $nom, $tpl)
     * @return array{ensured:int,sent:int,errors:int,details:array}
     */
    public static function processDue(callable $sendMail, string $apptDir, string $agencyEmail = 'infos@paisiblefly.com'): array
    {
        $out = ['ensured' => 0, 'sent' => 0, 'errors' => 0, 'details' => []];
        $tz = new DateTimeZone('Africa/Kinshasa');
        $now = new DateTime('now', $tz);
        $nowTs = $now->getTimestamp();
        $files = glob(rtrim($apptDir, '/\\') . '/*.json') ?: [];
        $agencyEmail = strtolower(trim($agencyEmail));
        if ($agencyEmail === '' || !filter_var($agencyEmail, FILTER_VALIDATE_EMAIL)) {
            $agencyEmail = 'infos@paisiblefly.com';
        }

        foreach ($files as $file) {
            if (basename($file)[0] === '_') {
                continue;
            }
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            $status = strtolower((string) ($data['status'] ?? 'pending'));
            if ($status === 'cancelled' || in_array($status, ['validated', 'valide', 'confirmed', 'done', 'completed'], true)) {
                continue;
            }
            $email = strtolower(trim((string) ($data['email'] ?? '')));
            $emailOk = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL);
            $phoneOk = trim((string) ($data['telephone'] ?? '')) !== '';
            if (!$emailOk && !$phoneOk) {
                continue;
            }
            $dateStr = trim(($data['date_rdv'] ?? '') . ' ' . ($data['heure_rdv'] ?? ''));
            $rdvDt = DateTime::createFromFormat('Y-m-d H:i', $dateStr, $tz);
            if (!$rdvDt || $rdvDt->getTimestamp() <= $nowTs) {
                continue;
            }

            self::ensurePlan($data);
            $out['ensured']++;
            $plan = $data['reminder_plan'];
            $diffMin = (int) round(($rdvDt->getTimestamp() - $nowTs) / 60);
            $changed = false;

            foreach ($plan['steps'] as &$step) {
                if (!empty($step['sent'])) {
                    continue;
                }
                $target = (int) ($step['offset_min'] ?? 0);
                /* Trop tôt pour cette étape */
                if ($diffMin > ($target + 18)) {
                    continue;
                }
                /* Dû ou en retard */
                try {
                    $isFinal30 = ($target <= 40); /* ~30 min (ou ancien 45) */
                    if ($emailOk) {
                        if ($isFinal30 && class_exists('PfRdvMails', false) && method_exists('PfRdvMails', 'reminder30Min')) {
                            $tpl = PfRdvMails::reminder30Min($data);
                        } else {
                            $tpl = self::buildMail($data, $step, $diffMin);
                        }
                        $sendMail($email, (string) ($data['nom'] ?? ''), $tpl);
                    }

                    /* Rappel 30 min : aussi l’agence infos@ */
                    if ($emailOk && $isFinal30 && empty($data['reminder_30m_agency_sent'])) {
                        if (!class_exists('PfRdvMails', false) && is_file(__DIR__ . '/PfRdvMails.php')) {
                            require_once __DIR__ . '/PfRdvMails.php';
                        }
                        if (class_exists('PfRdvMails', false) && method_exists('PfRdvMails', 'reminder30MinAgency')) {
                            $tplA = PfRdvMails::reminder30MinAgency($data);
                            $sendMail($agencyEmail, 'Paisible Fly – Agency', $tplA);
                            $data['reminder_30m_agency_sent'] = true;
                            $data['reminder_30m_agency_at'] = date('Y-m-d H:i:s');
                            $out['details'][] = ($data['code'] ?? '') . ' → agence 30 min';
                        }
                    }

                    /* Rappel 30 min : SMS au client */
                    if ($isFinal30 && empty($data['reminder_30m_sms_sent'])) {
                        try {
                            $smsResult = self::sendReminder30Sms($data);
                            if (!empty($smsResult['success'])) {
                                $data['reminder_30m_sms_sent'] = true;
                                $data['reminder_30m_sms_at'] = date('Y-m-d H:i:s');
                                $out['details'][] = ($data['code'] ?? '') . ' → SMS 30 min';
                            } else {
                                $data['reminder_30m_sms_error'] = (string) ($smsResult['message'] ?? 'échec SMS');
                                $out['details'][] = 'SMS WARN ' . ($data['code'] ?? '') . ': ' . $data['reminder_30m_sms_error'];
                            }
                        } catch (Throwable $eSms) {
                            $data['reminder_30m_sms_error'] = $eSms->getMessage();
                            $out['details'][] = 'SMS ERR ' . ($data['code'] ?? '') . ': ' . $eSms->getMessage();
                        }
                    }

                    /* Miroir WhatsApp de chaque étape de rappel RDV */
                    try {
                        if (!class_exists('PfKeynaAutomation', false)
                            && is_file(__DIR__ . '/PfKeynaAutomation.php')) {
                            require_once __DIR__ . '/PfKeynaAutomation.php';
                        }
                        if (class_exists('PfKeynaAutomation', false)) {
                            $remainLbl = self::humanRemain(max(0, $diffMin));
                            PfKeynaAutomation::mirrorAdminReminder('rdv', [
                                'telephone' => (string) ($data['telephone'] ?? ''),
                                'nom' => (string) ($data['nom'] ?? ''),
                                'code' => (string) ($data['code'] ?? ''),
                                'date_rdv' => (string) ($data['date_rdv'] ?? ''),
                                'heure_rdv' => (string) ($data['heure_rdv'] ?? ''),
                                'remain_label' => $remainLbl,
                                'step' => (string) ($step['index'] ?? $target),
                            ]);
                            $out['details'][] = ($data['code'] ?? '') . ' → WA rappel planifié';
                        }
                    } catch (Throwable $eWa) {
                        $out['details'][] = 'WA WARN ' . ($data['code'] ?? '') . ': ' . $eWa->getMessage();
                    }

                    $step['sent'] = true;
                    $step['sent_at'] = date('Y-m-d H:i:s');
                    if ($diffMin < ($target - 18)) {
                        $step['caught_up'] = true;
                    }
                    $data['reminder_plan'] = $plan;
                    $data['reminder_last_sent_at'] = date('Y-m-d H:i:s');
                    $data['reminder_last_index'] = (int) ($step['index'] ?? 0);
                    if ($isFinal30) {
                        $data['reminder_30m_sent'] = true;
                        $data['reminder_45m_sent'] = true; /* compat */
                        $data['reminder_sent'] = true;
                        $data['reminded_at'] = date('Y-m-d H:i:s');
                        $data['status'] = 'reminded';
                    }
                    if ($target >= 20 * 60 && $target <= 26 * 60) {
                        $data['reminder_1d_sent'] = true;
                        $data['reminded_1d_at'] = date('Y-m-d H:i:s');
                    }
                    $changed = true;
                    $out['sent']++;
                    $out['details'][] = ($data['code'] ?? '') . ' step ' . ($step['index'] ?? '?')
                        . ($diffMin < ($target - 18) ? ' (rattrapage)' : '')
                        . ($isFinal30 ? ' [30 min]' : '');
                    if (is_file(__DIR__ . '/PfCronNotif.php')) {
                        require_once __DIR__ . '/PfCronNotif.php';
                        $codeN = (string) ($data['code'] ?? '');
                        PfCronNotif::sent(
                            'rdv',
                            $codeN,
                            'Rappel RDV envoyé à ' . ($data['nom'] ?? 'client') . ' — ' . $codeN
                            . ($isFinal30 ? ' (~30 min)' : '') . '.'
                        );
                    }
                } catch (Throwable $e) {
                    $out['errors']++;
                    $out['details'][] = 'ERR ' . ($data['code'] ?? '') . ': ' . $e->getMessage();
                    if (is_file(__DIR__ . '/PfCronNotif.php')) {
                        require_once __DIR__ . '/PfCronNotif.php';
                        PfCronNotif::failed('rdv', (string) ($data['code'] ?? ''), $e->getMessage());
                    }
                }
                /* Un rappel par RDV et par passage cron */
                break;
            }
            unset($step);

            if ($changed) {
                $data['reminder_plan'] = $plan;
                @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            } else {
                @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }
        }
        return $out;
    }

    /** Assure les plans sans envoyer */
    public static function ensureAllPlans(string $apptDir): int
    {
        $n = 0;
        $tz = new DateTimeZone('Africa/Kinshasa');
        $nowTs = (new DateTime('now', $tz))->getTimestamp();
        foreach (glob(rtrim($apptDir, '/\\') . '/*.json') ?: [] as $file) {
            if (basename($file)[0] === '_') {
                continue;
            }
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data) || ($data['status'] ?? '') === 'cancelled') {
                continue;
            }
            $dateStr = trim(($data['date_rdv'] ?? '') . ' ' . ($data['heure_rdv'] ?? ''));
            $rdvDt = DateTime::createFromFormat('Y-m-d H:i', $dateStr, $tz);
            if (!$rdvDt || $rdvDt->getTimestamp() <= $nowTs) {
                continue;
            }
            self::ensurePlan($data);
            @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $n++;
        }
        return $n;
    }

    /**
     * Prochaine étape de rappel à traiter (due ou en retard).
     * @return array{step:array,diff_min:int,state:string,late_min:int,target_min:int}|null
     */
    public static function nextActionable(array &$data, int $windowMin = 18): ?array
    {
        $tz = new DateTimeZone('Africa/Kinshasa');
        $nowTs = (new DateTime('now', $tz))->getTimestamp();
        $status = strtolower((string) ($data['status'] ?? 'pending'));
        if ($status === 'cancelled' || in_array($status, ['validated', 'valide', 'confirmed', 'done', 'completed'], true)) {
            return null;
        }
        $dateStr = trim(($data['date_rdv'] ?? '') . ' ' . ($data['heure_rdv'] ?? ''));
        $rdvDt = DateTime::createFromFormat('Y-m-d H:i', $dateStr, $tz);
        if (!$rdvDt || $rdvDt->getTimestamp() <= $nowTs) {
            return null;
        }
        self::ensurePlan($data);
        $plan = $data['reminder_plan'] ?? null;
        if (!is_array($plan) || empty($plan['steps']) || !is_array($plan['steps'])) {
            return null;
        }
        $diffMin = (int) round(($rdvDt->getTimestamp() - $nowTs) / 60);
        foreach ($plan['steps'] as $step) {
            if (!is_array($step) || !empty($step['sent'])) {
                continue;
            }
            $target = (int) ($step['offset_min'] ?? 0);
            /* Pas encore l’heure → ignorer */
            if ($diffMin > ($target + $windowMin)) {
                return null;
            }
            $lateMin = max(0, $target - $windowMin - $diffMin);
            $state = ($diffMin >= ($target - $windowMin)) ? 'due' : 'late';
            return [
                'step' => $step,
                'diff_min' => $diffMin,
                'state' => $state,
                'late_min' => $lateMin,
                'target_min' => $target,
            ];
        }
        return null;
    }

    /**
     * Force l’envoi des rappels dus / en léger retard (ignore la borne basse de la fenêtre cron).
     * @param array<int,string> $onlyCodes codes RDV-XXX-XXX (vide = tous)
     * @return array{sent:int,errors:int,forced:int,details:array}
     */
    public static function processForce(callable $sendMail, string $apptDir, array $onlyCodes = [], int $batch = 20): array
    {
        $out = ['sent' => 0, 'errors' => 0, 'forced' => 0, 'details' => []];
        $wanted = [];
        foreach ($onlyCodes as $c) {
            $safe = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $c));
            if (preg_match('/^RDV-\d{3}-\d{3}$/', $safe)) {
                $wanted[$safe] = true;
            }
        }
        $files = glob(rtrim($apptDir, '/\\') . '/*.json') ?: [];

        foreach ($files as $file) {
            if ($out['forced'] >= $batch) {
                break;
            }
            if (basename($file)[0] === '_') {
                continue;
            }
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            $code = strtoupper(trim((string) ($data['code'] ?? '')));
            if ($wanted && ($code === '' || !isset($wanted[$code]))) {
                continue;
            }
            $action = self::nextActionable($data, 18);
            if (!$action) {
                continue;
            }
            $email = strtolower(trim((string) ($data['email'] ?? '')));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out['errors']++;
                $out['details'][] = 'ERR ' . $code . ': e-mail invalide';
                continue;
            }
            $plan = $data['reminder_plan'];
            $stepIndex = (int) ($action['step']['index'] ?? 0);
            $changed = false;
            foreach ($plan['steps'] as &$step) {
                if ((int) ($step['index'] ?? 0) !== $stepIndex) {
                    continue;
                }
                if (!empty($step['sent'])) {
                    break;
                }
                $diffMin = (int) $action['diff_min'];
                try {
                    $tpl = self::buildMail($data, $step, $diffMin);
                    $sendMail($email, (string) ($data['nom'] ?? ''), $tpl);
                    $step['sent'] = true;
                    $step['sent_at'] = date('Y-m-d H:i:s');
                    $step['forced'] = true;
                    $data['reminder_plan'] = $plan;
                    $data['reminder_last_sent_at'] = date('Y-m-d H:i:s');
                    $data['reminder_last_index'] = $stepIndex;
                    $target = (int) ($step['offset_min'] ?? 0);
                    if ($target <= 60) {
                        $data['reminder_45m_sent'] = true;
                        $data['reminder_sent'] = true;
                        $data['reminded_at'] = date('Y-m-d H:i:s');
                        $data['status'] = 'reminded';
                    }
                    if ($target >= 20 * 60 && $target <= 26 * 60) {
                        $data['reminder_1d_sent'] = true;
                        $data['reminded_1d_at'] = date('Y-m-d H:i:s');
                    }
                    $changed = true;
                    $out['sent']++;
                    $out['forced']++;
                    $out['details'][] = $code . ' force step ' . $stepIndex
                        . ($action['state'] === 'late' ? (' (retard ' . $action['late_min'] . ' min)') : '');
                } catch (Throwable $e) {
                    $out['errors']++;
                    $out['details'][] = 'ERR ' . $code . ': ' . $e->getMessage();
                }
                break;
            }
            unset($step);
            if ($changed) {
                @file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }
        }
        return $out;
    }
}
