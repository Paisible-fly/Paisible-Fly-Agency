<?php
/**
 * 24 h après une candidature Agent de Terrain :
 * e-mail de sélection + PDF from-jobs (photo + QR checking en bas). Pas de SMS.
 */
class PfJobsFollowup
{
    public static function jobsDir(): string
    {
        return dirname(__DIR__) . '/generated/jobs';
    }

    /** Fichiers AT-*.json et OE-*.json (dossiers offre d’emploi). */
    private static function jobFiles(string $dir): array
    {
        $out = array();
        foreach (array_merge(glob($dir . '/AT-*.json') ?: array(), glob($dir . '/OE-*.json') ?: array()) as $file) {
            $out[$file] = $file;
        }
        return array_values($out);
    }

    /** Premier modèle Meta nommé validation_candidature (APPROVED en priorité). */
    public static function jobsTemplateName($cfg = null): string
    {
        $want = 'validation_candidature';
        if (is_array($cfg) && trim((string) ($cfg['jobs_wa_template'] ?? '')) !== '') {
            $want = strtolower(trim((string) $cfg['jobs_wa_template']));
        }
        $lib = dirname(__DIR__) . '/includes/MetaTemplateManager.php';
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('MetaTemplateManager', false) && method_exists('MetaTemplateManager', 'fetchTemplates')) {
                $pack = MetaTemplateManager::fetchTemplates(false);
                $first = '';
                $approved = '';
                foreach ((isset($pack['templates']) && is_array($pack['templates'])) ? $pack['templates'] : array() as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $n = MetaTemplateManager::snakeName((string) ($row['name'] ?? ''));
                    if ($n !== $want) {
                        continue;
                    }
                    if ($first === '') {
                        $first = $n;
                    }
                    if (strtoupper((string) ($row['status'] ?? '')) === 'APPROVED' && $approved === '') {
                        $approved = $n;
                        break;
                    }
                }
                if ($approved !== '') {
                    return $approved;
                }
                if ($first !== '') {
                    return $first;
                }
            }
        }
        return $want;
    }

    public static function runDue($cfg = null, int $limit = 12, bool $ignoreDue = false): array
    {
        $out = array('checked' => 0, 'mailed' => 0, 'sms' => 0, 'wa' => 0, 'wa_skipped' => 0, 'errors' => array());
        $dir = self::jobsDir();
        if (!is_dir($dir)) {
            return $out;
        }
        $files = self::jobFiles($dir);
        $now = time();
        $seen = array();
        foreach ($files as $file) {
            if ($out['mailed'] + $out['sms'] + $out['wa'] >= $limit && $out['checked'] > $limit) {
                break;
            }
            $out['checked']++;
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
            $dueRaw = trim((string) ($data['followup_due_at'] ?? ''));
            if ($dueRaw === '') {
                $created = strtotime((string) ($data['created_at'] ?? ($payload['created_at'] ?? '')));
                $dueRaw = $created === false ? '' : date('c', $created + 86400);
            }
            $due = strtotime($dueRaw);
            if (!$ignoreDue && ($due === false || $now < $due)) {
                continue;
            }
            $code = strtoupper(trim((string) ($data['code'] ?? $payload['code'] ?? '')));
            $oe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) ($data['offre_code'] ?? $payload['offre_code'] ?? ''))) ?: '';
            $uniq = $oe !== '' ? $oe : $code;
            if ($uniq === '' || isset($seen[$uniq])) {
                continue;
            }
            $seen[$uniq] = true;
            $nom = trim((string) ($payload['nom_complet'] ?? ''));
            $email = strtolower(trim((string) ($payload['email'] ?? '')));
            $tel = trim((string) ($payload['telephone'] ?? ''));
            $dateRaw = trim((string) ($payload['date_candidature'] ?? ''));
            if ($code === '' || $nom === '') {
                continue;
            }
            if ($ignoreDue && !empty($data['followup_mail_at'])) {
                continue;
            }
            $variant = abs((int) crc32($code . '|' . $email)) % 6;
            $dateFr = self::dateFr($dateRaw !== '' ? $dateRaw : (string) ($data['created_at'] ?? ''));
            $changed = false;
            $stNow = strtolower(trim((string) ($data['status'] ?? '')));
            $isRejected = in_array($stNow, array('rejete', 'rejeté', 'refuse', 'refusé', 'rejected', 'non_retenu', 'non-retenu'), true);
            if (!$isRejected && empty($data['followup_mail_at']) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $ok = self::sendMail($email, $nom, $code, $dateFr, $variant, self::candidatePhotoPath($data, $payload, $code), $data);
                if ($ok) {
                    $data['followup_mail_at'] = date('c');
                    $data['followup_variant'] = $variant;
                    if ((string) ($data['status'] ?? '') !== 'rejete') {
                        $data['status'] = 'retenu';
                    }
                    $changed = true;
                    $out['mailed']++;
                    self::notifyParrain($data, 'retenu');
                } else {
                    $out['errors'][] = $code . ' mail';
                }
            }
            if (empty($data['followup_sms_at'])) {
                $data['followup_sms_at'] = 'skipped';
                $data['followup_sms_skipped_at'] = date('c');
                $changed = true;
            }
            // WhatsApp Cloud API : modèle approuvé validation_candidature, 24 h, dossiers OE-XXX-XXX.
            if (!$ignoreDue && empty($isRejected) && empty($data['followup_wa_at'])) {
                if (!self::hasWhatsAppConsent($data)) {
                    $data['followup_wa_skipped_at'] = date('c');
                    $data['followup_wa_status'] = 'skipped';
                    $data['followup_wa_skip_reason'] = 'no_whatsapp_consent';
                    $changed = true;
                    $out['wa_skipped']++;
                } else {
                    $waTo = trim((string) ($payload['whatsapp'] ?? $tel));
                    $dossier = $oe !== '' ? $oe : $code;
                    $wa = self::sendWhatsAppTemplate($waTo, $nom, $dossier, $cfg);
                    $data['followup_wa_status'] = !empty($wa['ok']) ? 'sent' : 'failed';
                    $data['followup_wa_template'] = (string) ($wa['template'] ?? self::jobsTemplateName($cfg));
                    $data['followup_wa_response'] = $wa;
                    $data['followup_wa_attempts'] = (int) ($data['followup_wa_attempts'] ?? 0) + 1;
                    $changed = true;
                    if (!empty($wa['ok'])) {
                        $data['followup_wa_at'] = date('c');
                        $data['followup_wa_message_id'] = (string) ($wa['message_id'] ?? '');
                        unset($data['followup_wa_error']);
                        $out['wa']++;
                    } else {
                        $data['followup_wa_error'] = (string) ($wa['error'] ?? 'envoi_echoue');
                        if ($waTo !== '') {
                            $out['errors'][] = $code . ' wa';
                        }
                    }
                }
            }
            if ($changed) {
                $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                @file_put_contents($file, $json);
                $atSafe = preg_replace('/[^A-Z0-9\-]/', '', $code);
                if ($atSafe !== '') {
                    @file_put_contents($dir . '/' . $atSafe . '.json', $json);
                }
                if ($oe !== '') {
                    @file_put_contents($dir . '/' . $oe . '.json', $json);
                }
            }
        }
        return $out;
    }

    /** Envoie tout de suite les mails 24 h qui n'ont pas encore partir. */
    public static function forceUnsentMails($cfg = null): array
    {
        return self::runDue($cfg, 500, true);
    }

    /**
     * Rappel d'approbation : un texte différent par dossier, même signification.
     *
     * @return array{mailed:int,errors:array<int,string>}
     */
    public static function sendApprovalReminders(): array
    {
        $out = array('mailed' => 0, 'errors' => array());
        $dir = self::jobsDir();
        if (!is_dir($dir)) {
            return $out;
        }
        $wa = dirname(__DIR__) . '/includes/PfWhatsAppMeta.php';
        if (!is_file($wa)) {
            $out['errors'][] = 'WhatsApp absent';
            return $out;
        }
        require_once $wa;
        if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendJobsReminder')) {
            $out['errors'][] = 'WhatsApp absent';
            return $out;
        }
        $seen = array();
        foreach (self::jobFiles($dir) as $file) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
            $oe = strtoupper(trim((string) ($data['offre_code'] ?? $payload['offre_code'] ?? '')));
            $code = preg_match('/^OE-\d{3}-\d{3}$/', $oe) ? $oe : '';
            if ($code === '' || isset($seen[$code]) || !self::onApprovedList($data)) {
                continue;
            }
            $seen[$code] = true;
            $nom = trim((string) ($payload['nom_complet'] ?? $data['nom_complet'] ?? $data['nom'] ?? ''));
            $prenom = self::firstName($nom);
            $phone = trim((string) ($payload['whatsapp'] ?? $data['whatsapp'] ?? $payload['telephone'] ?? $data['telephone'] ?? ''));
            if ($phone === '') {
                $out['errors'][] = $code . ' : numéro absent';
                continue;
            }
            $raw = (string) ($data['created_at'] ?? '');
            if ($raw === '') {
                $raw = trim((string) ($payload['date_candidature'] ?? ''));
            }
            $date = self::dateFr($raw);
            $variant = abs((int) crc32($code . '|' . $prenom));
            $body = self::rappelWhatsAppText($prenom, $code, $date, $variant);
            $sent = PfWhatsAppMeta::sendJobsReminder($phone, $body, $prenom, $code);
            if (empty($sent['ok'])) {
                $out['errors'][] = $code;
                continue;
            }
            $out['mailed']++;
            $data['rappel_wa_at'] = date('c');
            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if (is_string($json)) {
                @file_put_contents($file, $json, LOCK_EX);
                $at = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) ($data['code'] ?? '')));
                if ($at !== '') {
                    @file_put_contents($dir . '/' . $at . '.json', $json, LOCK_EX);
                }
                if (preg_match('/^OE-\d{3}-\d{3}$/', $oe)) {
                    @file_put_contents($dir . '/' . $oe . '.json', $json, LOCK_EX);
                }
            }
        }
        return $out;
    }

    /** Même liste que le bloc « Traitement Terminé et Approuvé ». */
    private static function onApprovedList(array $data): bool
    {
        $st = strtolower(trim((string) ($data['status'] ?? '')));
        if (in_array($st, array('rejete', 'rejeté', 'refuse', 'refusé', 'rejected', 'non_retenu', 'non-retenu'), true)) {
            return false;
        }
        $lock = (string) ($data['admin_bloc_lock'] ?? '');
        if (!empty($data['agent_valide']) || $lock === 'finale') {
            return false;
        }
        if ($lock === 'approuve') {
            return true;
        }
        $raw = (string) ($data['created_at'] ?? '');
        $ts = $raw !== '' ? strtotime($raw) : false;
        if ($ts === false) {
            $pl = is_array($data['payload'] ?? null) ? $data['payload'] : array();
            $d = trim((string) ($pl['date_candidature'] ?? ''));
            $ts = $d !== '' ? strtotime(str_replace('/', '-', $d)) : false;
        }
        return $ts !== false && (time() - $ts) >= 86400;
    }

    private static function firstName(string $nom): string
    {
        $nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? $nom);
        if ($nom === '') {
            return 'candidat';
        }
        $parts = preg_split('/\s+/u', $nom) ?: array();
        $last = trim((string) end($parts));
        if ($last === '') {
            $last = $nom;
        }
        if (function_exists('mb_convert_case')) {
            return mb_convert_case($last, MB_CASE_TITLE, 'UTF-8');
        }
        return ucfirst($last);
    }

    public static function rappelWhatsAppText(string $prenom, string $code, string $date, int $variant): string
    {
        $prenom = trim($prenom) !== '' ? trim($prenom) : 'candidat';
        $code = trim($code);
        $date = trim($date) !== '' ? trim($date) : date('d/m/Y');
        $lines = array(
            'Bonjour cher candidat ' . $prenom . ', enregistré sous le numéro d’offre d’emploi ' . $code . ', nous venons vous rappeler votre candidature déposée le ' . $date . '. Vous devez passer au bureau avec votre dossier physique pour l’entretien. Prenez rendez-vous avec le bouton ci-dessous afin de vous présenter dans nos locaux.',
            'Bonjour ' . $prenom . ', votre dossier ' . $code . ', déposé le ' . $date . ', attend votre passage au bureau. Apportez le dossier physique pour l’entretien. Le bouton ci-dessous ouvre la prise de rendez-vous avant votre venue dans nos locaux.',
            'Cher candidat ' . $prenom . ', nous rappelons la candidature ' . $code . ' déposée le ' . $date . '. Merci de venir au bureau avec votre dossier papier pour passer l’entretien. Réservez ce passage grâce au bouton ci-dessous.',
            'Bonjour cher ' . $prenom . ', le numéro ' . $code . ' correspond à votre dépôt du ' . $date . '. L’entretien a lieu au bureau, dossier physique en main. Utilisez le bouton pour fixer le rendez-vous et vous présenter dans nos locaux.',
            $prenom . ', bonjour. Vous êtes inscrit sous l’offre d’emploi ' . $code . ', déposée le ' . $date . '. Nous vous attendons au bureau avec le dossier physique pour l’entretien. Le bouton sert à prendre ce rendez-vous.',
            'Bonjour ' . $prenom . ', un rappel pour la candidature ' . $code . ' déposée le ' . $date . '. Venez au bureau muni de votre dossier physique afin de passer l’entretien. Choisissez l’horaire avec le bouton ci-dessous.',
            'Cher ' . $prenom . ', la candidature enregistrée sous ' . $code . ' le ' . $date . ' nécessite votre présence au bureau. Apportez le dossier physique pour l’entretien. Le rendez-vous se prend avec le bouton en bas de ce message.',
            'Bonjour cher candidat ' . $prenom . '. Depuis le ' . $date . ', votre offre d’emploi porte le numéro ' . $code . '. Passez au bureau avec le dossier papier pour l’entretien, après avoir réservé votre visite grâce au bouton.',
        );
        return $lines[abs($variant) % count($lines)];
    }

    /** Envoie les mails arrivés à échéance (24 h après la soumission from-jobs). */
    public static function tick($cfg = null): void
    {
        $dir = self::jobsDir();
        if (!is_dir($dir)) {
            return;
        }
        $lock = $dir . '/.followup-lock';
        $now = time();
        $last = is_file($lock) ? (int) @file_get_contents($lock) : 0;
        if ($last > 0 && ($now - $last) < 180) {
            return;
        }
        @file_put_contents($lock, (string) $now);
        try {
            self::runDue($cfg, 10);
        } catch (Throwable $e) {
        }
    }

    public static function dateFr(string $raw): string
    {
        $ts = strtotime($raw);
        if ($ts === false) {
            return $raw !== '' ? $raw : date('d/m/Y');
        }
        return date('d/m/Y', $ts);
    }

    /** Opt-in : case suivi, flag JSON, ou numéro WhatsApp/téléphone du formulaire. */
    public static function hasWhatsAppConsent(array $data): bool
    {
        $pl = is_array($data['payload'] ?? null) ? $data['payload'] : array();
        $v = $data['whatsapp_consent'] ?? $pl['whatsapp_consent'] ?? $pl['suivi_ok'] ?? 0;
        if ($v === true || $v === 1) {
            return true;
        }
        $s = strtolower(trim((string) $v));
        if (in_array($s, array('1', 'true', 'oui', 'on'), true)) {
            return true;
        }
        $wa = trim((string) ($pl['whatsapp'] ?? $data['whatsapp'] ?? $pl['telephone'] ?? $data['telephone'] ?? ''));
        return $wa !== '';
    }

    public static function phone(string $raw): string
    {
        $d = preg_replace('/\D+/', '', $raw) ?? '';
        if ($d === '') {
            return '';
        }
        if (strpos($d, '00') === 0) {
            $d = substr($d, 2);
        }
        if (isset($d[0]) && $d[0] === '0') {
            $d = '243' . substr($d, 1);
        } elseif (strlen($d) === 9) {
            $d = '243' . $d;
        }
        return $d;
    }

    /** @return array{subject:string,html:string} */
    /** @return array{subject:string,html:string,text:string} */
    public static function rappelVariant(string $nom, string $code, int $variant): array
    {
        $n = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
        $c = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $seed = $variant;
        $greet = array(
            'Bonjour ' . $n . ' !',
            'Bonjour ' . $n . ',',
            $n . ', bonjour.',
            'Madame, Monsieur ' . $n . ',',
            'Bonjour à vous, ' . $n . '.',
            $n . ', nous vous saluons.',
        );
        $intro = array(
            'Nous venons vous informer et vous rappeler que l’approbation de votre candidature <strong>' . $c . '</strong> est confirmée : elle a été retenue pour un entretien.',
            'Ce message confirme et rappelle que votre dossier <strong>' . $c . '</strong> a été approuvé et retenu pour un entretien.',
            'Nous vous écrivons pour rappeler que la candidature <strong>' . $c . '</strong> a été retenue. Un entretien vous est donc proposé.',
            'Votre dossier <strong>' . $c . '</strong> a bien été approuvé. Nous vous le rappelons afin que vous prépariez l’entretien.',
            'Nous avons le plaisir de vous rappeler l’approbation de la candidature <strong>' . $c . '</strong>, retenue pour un entretien.',
            'La décision est favorable : le dossier <strong>' . $c . '</strong> est approuvé et retenu pour un entretien. Merci d’en prendre note.',
        );
        $depot = array(
            'Veuillez passer dans nos locaux pour le dépôt de votre dossier physique. Merci d’apporter les pièces suivantes :',
            'Merci de vous présenter dans nos locaux avec le dossier papier. Les documents demandés sont les suivants :',
            'Pour ce dépôt, présentez-vous dans nos locaux muni(e) des documents ci-dessous :',
            'L’entretien demande le dépôt du dossier physique dans nos locaux. Préparez ces pièces :',
            'Nous vous invitons à déposer votre dossier dans nos locaux. Veuillez vous munir de :',
            'Avant l’entretien, le dossier physique se dépose dans nos locaux. Apportez :',
        );
        $close = array(
            'Veuillez prendre rendez-vous à l’aide du bouton ci-dessous.',
            'Choisissez ensuite votre créneau grâce au bouton ci-dessous.',
            'Le bouton ci-dessous vous permet de fixer ce rendez-vous.',
            'Merci de réserver votre passage avec le bouton ci-dessous.',
            'Prenez rendez-vous en cliquant sur le bouton ci-dessous.',
            'Pour confirmer votre venue, utilisez le bouton ci-dessous.',
        );
        $labels = array('Prendre rendez-vous', 'Réserver mon passage', 'Choisir un créneau', 'Fixer le rendez-vous');
        $g = $greet[$seed % 6];
        $i = $intro[($seed >> 3) % 6];
        $d = $depot[($seed >> 6) % 6];
        $k = $close[($seed >> 9) % 6];
        $label = $labels[($seed >> 12) % 4];
        $docs = '<ul style="margin:8px 0 18px;padding-left:20px;color:#0f172a;">'
            . '<li>CV</li><li>Copie de votre pièce d’identité</li><li>Lettre de motivation</li></ul>';
        $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"></head>'
            . '<body style="margin:0;background:#e8eef5;font-family:Segoe UI,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e8eef5;padding:28px 12px;">'
            . '<tr><td align="center"><table role="presentation" width="640" style="max-width:640px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #dbe4ee;">'
            . '<tr><td style="background:#0b3d6e;padding:22px 28px;color:#ffffff;">'
            . '<div style="font-size:12px;letter-spacing:.16em;font-weight:800;">PAISIBLE FLY - AGENCY</div>'
            . '<div style="font-size:20px;font-weight:800;margin-top:6px;">Approbation et rappel</div></td></tr>'
            . '<tr><td style="padding:26px 28px;color:#0f172a;font-size:16px;line-height:1.65;">'
            . '<p style="margin:0 0 14px;font-size:18px;">' . $g . '</p>'
            . '<p style="margin:0 0 14px;">' . $i . '</p>'
            . '<p style="margin:0;">' . $d . '</p>'
            . $docs
            . '<p style="margin:0 0 18px;">' . $k . '</p>'
            . '<p style="margin:0;text-align:center;">'
            . '<a href="https://paisiblefly.com/rendez-vous" style="display:inline-block;background:#16a34a;color:#ffffff;text-decoration:none;font-weight:800;padding:14px 28px;border-radius:10px;">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></p>'
            . '<p style="margin:16px 0 0;font-size:13px;color:#64748b;text-align:center;">https://paisiblefly.com/rendez-vous</p>'
            . '</td></tr>'
            . '<tr><td style="padding:14px 28px;background:#f8fafc;color:#64748b;font-size:12px;">Paisible Fly - Agency</td></tr>'
            . '</table></td></tr></table></body></html>';
        $text = $nom . ",\n\n"
            . 'Nous vous rappelons que votre candidature ' . $code . " a été approuvée et retenue pour un entretien.\n"
            . "Veuillez passer dans nos locaux pour le dépôt de votre dossier physique :\n"
            . "- CV\n- Copie de votre pièce d’identité\n- Lettre de motivation\n\n"
            . "Prenez rendez-vous : https://paisiblefly.com/rendez-vous\n\nPaisible Fly - Agency";
        return array(
            'subject' => 'Approbation Candidature ' . $code . ', et rappel',
            'html' => $html,
            'text' => $text,
        );
    }

    public static function sendRappelMail(string $to, string $nom, string $code, int $variant): bool
    {
        $built = self::rappelVariant($nom, $code, $variant);
        $mailFile = dirname(__DIR__) . '/includes/PfMail.php';
        if (is_file($mailFile)) {
            require_once $mailFile;
        }
        try {
            if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
                $m = PfMail::createMailer();
                $m->clearAddresses();
                if (method_exists($m, 'setFrom')) {
                    $m->setFrom('noreply@paisiblefly.com', 'Paisible Fly - Agency');
                }
                $m->addAddress($to, $nom);
                $m->Subject = $built['subject'];
                if (method_exists($m, 'isHTML')) {
                    $m->isHTML(true);
                }
                $m->Body = $built['html'];
                $m->AltBody = $built['text'];
                $m->send();
                return true;
            }
            if (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml')) {
                PfMail::sendHtml($to, $nom, $built['subject'], $built['html'], array());
                return true;
            }
        } catch (Throwable $e) {
            return false;
        }
        $headers = "MIME-Version: 1.0\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "From: Paisible Fly - Agency <noreply@paisiblefly.com>\r\n";
        return @mail($to, '=?UTF-8?B?' . base64_encode($built['subject']) . '?=', $built['html'], $headers);
    }

    public static function sendRejectNotice(string $to, string $nom, string $code): bool
    {
        $n = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
        $c = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $row = self::loadByCode($code);
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $genre = strtolower(trim((string) ($pl['genre'] ?? $pl['sexe'] ?? '')));
        $femme = $genre === 'f' || strpos($genre, 'fem') !== false;
        $agent = strtoupper(trim((string) ($row['code'] ?? '')));
        $role = strtoupper((string) ($row['agent_kind'] ?? '')) === 'AB' ? 'Agent de bureau' : 'Agent de terrain';
        $variant = abs((int) sprintf('%u', crc32($code . '|' . strtolower($to) . '|' . $nom))) % 6;
        $bodies = array(
            'Nous sommes désolés. Après analyse, votre dossier <strong>' . $c . '</strong> n’a pas été retenu. La décision finale est réfusée.',
            'Avec regret, nous vous écrivons : l’examen du dossier <strong>' . $c . '</strong> ne permet pas d’approuver la candidature. Décision finale : réfusé.',
            'Nous n’avons pas pu approuver la candidature <strong>' . $c . '</strong>. Des aspects constatés sur le dossier conduisent à une décision finale réfusée.',
            'Le dossier <strong>' . $c . '</strong> a été étudié. Nous sommes navrés : il n’est pas retenu. La décision finale est réfusée.',
            'Après examen de <strong>' . $c . '</strong>, la candidature n’est pas approuvée. Nous regrettons de vous notifier une décision finale réfusée.',
            'L’analyse du dossier <strong>' . $c . '</strong> est terminée. Nous sommes désolés : la décision finale est réfusée, le dossier n’est pas retenu.',
        );
        $pdfLines = array(
            'La lettre de non-retenue est jointe à ce message au format PDF, avec votre photo et le code QR de vérification.',
            'Vous trouverez en pièce jointe le PDF officiel : dossier non retenu, photo et QR vers la page de vérification.',
            'Le PDF joint confirme le refus après analyse. Il contient la photo du dossier et le QR de checking.',
            'Veuillez ouvrir la pièce jointe PDF : elle indique que le dossier n’est pas retenu et permet de vérifier le statut.',
            'La Direction joint la lettre PDF de refus, avec la photo et le QR qui ouvre la page de vérification.',
            'Ouvrez le PDF joint : décision finale réfusée, photo du candidat et QR de vérification.',
        );
        $subject = 'Candidature ' . $code . ' — dossier non retenu';
        $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"></head>'
            . '<body style="margin:0;background:#e8eef5;font-family:Segoe UI,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e8eef5;padding:28px 12px;">'
            . '<tr><td align="center"><table role="presentation" width="640" style="max-width:640px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #dbe4ee;">'
            . '<tr><td style="background:#0b3d6e;padding:22px 28px;color:#ffffff;">'
            . '<div style="font-size:12px;letter-spacing:.16em;font-weight:800;">PAISIBLE FLY - AGENCY</div>'
            . '<div style="font-size:20px;font-weight:800;margin-top:6px;">Candidature non retenue</div></td></tr>'
            . '<tr><td style="padding:26px 28px;color:#0f172a;font-size:16px;line-height:1.65;">'
            . '<p style="margin:0 0 14px;font-size:18px;">Bonjour ' . $n . ',</p>'
            . '<p style="margin:0 0 14px;">' . $bodies[$variant] . '</p>'
            . '<p style="margin:0 0 14px;">' . htmlspecialchars($pdfLines[$variant], ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p style="margin:0;">Nous vous remercions de l’intérêt porté à Paisible Fly et vous souhaitons une bonne continuation.</p>'
            . '</td></tr>'
            . '<tr><td style="padding:14px 28px;background:#f8fafc;color:#64748b;font-size:12px;">Paisible Fly - Agency</td></tr>'
            . '</table></td></tr></table></body></html>';
        $text = "Bonjour " . $nom . ",\n\n"
            . strip_tags($bodies[$variant]) . "\n\n"
            . $pdfLines[$variant] . "\n\n"
            . "Nous vous remercions de l’intérêt porté à Paisible Fly et vous souhaitons une bonne continuation.\n\n"
            . "Paisible Fly - Agency";
        $pdfBin = '';
        $pdfName = 'Lettre-refus.pdf';
        try {
            $pdfLib = dirname(__DIR__) . '/includes/PfJobsPdf.php';
            if (is_file($pdfLib)) {
                require_once $pdfLib;
                if (class_exists('PfJobsPdf', false) && method_exists('PfJobsPdf', 'buildRefusalLetter')) {
                    $ref = $agent !== '' ? $agent : strtoupper(trim($code));
                    $photo = self::approvalPhoto($code, $ref);
                    $pdfBin = PfJobsPdf::buildRefusalLetter($nom, $ref, $role, $femme, $variant, $photo, $code);
                    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code)) ?? '';
                    if ($safe !== '') {
                        $pdfName = 'Lettre-refus-' . $safe . '.pdf';
                    }
                    if (!is_string($pdfBin) || strpos($pdfBin, '%PDF') !== 0) {
                        $pdfBin = '';
                    }
                }
            }
        } catch (Throwable $ePdf) {
            $pdfBin = '';
        }
        $mailFile = dirname(__DIR__) . '/includes/PfMail.php';
        if (is_file($mailFile)) {
            require_once $mailFile;
        }
        try {
            if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
                $m = PfMail::createMailer();
                $m->clearAddresses();
                if (method_exists($m, 'setFrom')) {
                    $m->setFrom('noreply@paisiblefly.com', 'Paisible Fly - Agency');
                }
                $m->addAddress($to, $nom);
                $m->Subject = $subject;
                if (method_exists($m, 'isHTML')) {
                    $m->isHTML(true);
                }
                $m->Body = $html;
                $m->AltBody = $text;
                if ($pdfBin !== '' && method_exists($m, 'clearAttachments')) {
                    $m->clearAttachments();
                }
                if ($pdfBin !== '' && method_exists($m, 'addStringAttachment')) {
                    $m->addStringAttachment($pdfBin, $pdfName, 'base64', 'application/pdf');
                }
                $m->send();
                return true;
            }
            if (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml')) {
                $atts = array();
                if ($pdfBin !== '') {
                    $dir = self::jobsDir() . '/pdf';
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0775, true);
                    }
                    $path = $dir . '/' . $pdfName;
                    if (@file_put_contents($path, $pdfBin) !== false) {
                        $atts[] = $path;
                    }
                }
                PfMail::sendHtml($to, $nom, $subject, $html, $atts);
                return true;
            }
        } catch (Throwable $e) {
            return false;
        }
        $headers = "MIME-Version: 1.0\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "From: Paisible Fly - Agency <noreply@paisiblefly.com>\r\n";
        return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers);
    }

    public static function mailVariant(string $nom, string $code, string $dateFr, int $variant): array
    {
        $n = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
        $c = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $d = htmlspecialchars($dateFr, ENT_QUOTES, 'UTF-8');
        $opens = array(
            'Bonjour, <strong>' . $n . '</strong>. Nous avons bien examiné votre candidature : le dossier n° <strong>' . $c . '</strong> (Agent de terrain) a été sélectionné.',
            'Bonjour <strong>' . $n . '</strong>, votre dossier n° <strong>' . $c . '</strong> pour le poste d’Agent de terrain a été retenu.',
            '<strong>' . $n . '</strong>, nous avons la joie de vous confirmer la sélection du dossier n° <strong>' . $c . '</strong> (Agent de terrain).',
            'Madame, Monsieur <strong>' . $n . '</strong>, après examen, le dossier n° <strong>' . $c . '</strong> est retenu pour le poste d’Agent de terrain.',
            $n . ', votre candidature n° <strong>' . $c . '</strong> a été sélectionnée. Merci de finaliser sous 24 heures.',
            'Félicitations <strong>' . $n . '</strong> : le dossier n° <strong>' . $c . '</strong> (Agent de terrain) figure parmi les candidatures retenues.',
        );
        $mids = array(
            'Présentez-vous sous 24 heures au n° 110, avenue Lokolela, Kinshasa, avec CV signé au stylo, pièce d’identité valide et lettre de motivation. Scannez le QR du PDF joint pour prendre rendez-vous avant le dépôt.',
            'Rendez-vous dans les 24 heures à nos locaux (110, avenue Lokolela). Apportez le CV signé, une pièce d’identité (électeur ou passeport) et la lettre de motivation. Le QR du PDF joint sert à réserver le créneau.',
            'Pour clôturer, passez sous 24 h au siège, muni(e) du CV signé au stylo, d’une pièce d’identité valide et de la lettre de motivation. Prenez d’abord rendez-vous via le QR du document PDF.',
            'Le dépôt se fait sous 24 heures au n° 110, avenue Lokolela. Pièces : CV signé, identité valide, lettre de motivation. Scannez le code QR annexé avant de vous présenter.',
            'Nous vous attendons sous 24 heures au bureau (110, Av. Lokolela) avec le dossier papier. Le PDF joint contient le QR pour prendre rendez-vous avant le passage.',
            'Finalisez sous 24 heures : CV signé au stylo, pièce d’identité en cours de validité, lettre de motivation. Scannez le QR du PDF pour fixer le rendez-vous, puis déposez le dossier.',
        );
        $subjects = array(
            'Suite réservée à votre candidature – Dossier n° ' . $code,
            'Candidature sélectionnée — dossier n° ' . $code,
            'Décision favorable · Agent de terrain · ' . $code,
            $nom . ' — suite réservée, dossier ' . $code,
            'Convocation sous 24 h · dossier n° ' . $code,
            'Paisible Fly — votre dossier n° ' . $code . ' a été retenu',
        );
        $i = $variant % 6;
        $open = $opens[$i];
        $mid = $mids[$i];
        $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
            . '<style>'
            . '@keyframes pfPulse{0%{transform:scale(1);box-shadow:0 8px 18px rgba(11,61,110,.28)}'
            . '50%{transform:scale(1.045);box-shadow:0 12px 26px rgba(21,101,192,.45)}'
            . '100%{transform:scale(1);box-shadow:0 8px 18px rgba(11,61,110,.28)}}'
            . '.pf-btn{display:inline-block;background:linear-gradient(180deg,#1a6fbf,#0b4f96);color:#fff !important;'
            . 'text-decoration:none;font-weight:800;letter-spacing:.04em;padding:14px 28px;border-radius:999px;'
            . 'animation:pfPulse 1.6s ease-in-out infinite}'
            . '</style></head><body style="margin:0;background:#e8eef5;font-family:Segoe UI,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e8eef5;padding:28px 12px;">'
            . '<tr><td align="center"><table role="presentation" width="640" style="max-width:640px;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #dbe4ee;">'
            . '<tr><td style="background:linear-gradient(90deg,#0b3d6e,#1565c0);padding:22px 28px;color:#fff;">'
            . '<div style="font-size:12px;letter-spacing:.18em;font-weight:800;">PAISIBLE FLY - AGENCY</div>'
            . '<div style="font-size:22px;font-weight:800;margin-top:6px;">Candidature retenue</div></td></tr>'
            . '<tr><td style="padding:26px 28px;color:#0f172a;font-size:16px;line-height:1.6;">'
            . '<p style="margin:0 0 14px;font-size:18px;">' . $open . '</p>'
            . '<p style="margin:0 0 8px;">Code candidat : <strong style="color:#0b3d6e;letter-spacing:.06em;">' . $c . '</strong></p>'
            . '<p style="margin:0 0 18px;">Poste : <strong>Agent de terrain</strong> · date de candidature : <strong>' . $d . '</strong></p>'
            . '<p style="margin:0 0 12px;">La lettre officielle (PDF) est jointe à ce message : en-tête, pièces à apporter et <strong>code QR</strong> pour le rendez-vous.</p>'
            . '<p style="margin:0 0 22px;">' . htmlspecialchars($mid, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p style="margin:0 0 8px;text-align:center;">'
            . '<a id="pf-rdv" class="pf-btn" href="https://paisiblefly.com/rendez-vous" '
            . 'style="display:inline-block;background:#0b4f96;color:#ffffff;text-decoration:none;font-weight:800;padding:14px 28px;border-radius:999px;">'
            . 'Prendre rendez-vous</a></p>'
            . '<p style="margin:18px 0 0;font-size:13px;color:#64748b;text-align:center;">'
            . 'Lien direct : https://paisiblefly.com/rendez-vous</p>'
            . '</td></tr>'
            . '<tr><td style="padding:14px 28px;background:#f1f5f9;color:#64748b;font-size:12px;">'
            . '110, Av. Mbuku · Q/Nselo · C/Lemba · Kinshasa<br>jobs@paisiblefly.com</td></tr>'
            . '</table></td></tr></table>'
            . '<script>(function(){var b=document.getElementById("pf-rdv");if(!b)return;'
            . 'b.addEventListener("mouseenter",function(){b.style.transform="translateY(-3px) scale(1.06)";});'
            . 'b.addEventListener("mouseleave",function(){b.style.transform="";});})();</script>'
            . '</body></html>';
        return array('subject' => $subjects[$i], 'html' => $html);
    }

    public static function smsVariant(string $nom, string $dateFr, int $variant): string
    {
        $first = preg_split('/\s+/', trim($nom))[0] ?? $nom;
        $link = 'https://paisiblefly.com/rendez-vous';
        $texts = array(
            $first . ', candidature du ' . $dateFr . ' retenue. Passez au bureau avec CV physique et lettre de motivation. RDV : ' . $link,
            'Bonjour ' . $first . '. Dossier du ' . $dateFr . ' retenu. Apportez au bureau votre CV imprime et votre lettre de motivation. ' . $link,
            $first . ', vous etes retenu(e) (candidature ' . $dateFr . '). Venez au bureau avec le dossier papier : CV + lettre. Prenez RDV ' . $link,
            'Paisible Fly : ' . $first . ', decision favorable pour le ' . $dateFr . '. Depot physique au bureau (CV et lettre). Reservez : ' . $link,
            $first . ', merci de passer au siege avec CV et lettre de motivation papier. Candidature du ' . $dateFr . ' retenue. ' . $link,
            'Info ' . $first . ' : votre candidature du ' . $dateFr . ' est retenue. Bureau : dossier physique (CV + lettre). Rendez-vous ' . $link,
        );
        return $texts[$variant % 6];
    }

    /** Photo enregistrée avec la candidature (generated/jobs/files/OE-…-photo.*). */
    public static function candidatePhotoPath(array $data, array $payload, string $code): string
    {
        $cands = array(
            trim((string) ($data['photo_path'] ?? '')),
            trim((string) ($payload['photo_path'] ?? '')),
        );
        foreach ($cands as $p) {
            if ($p === '') {
                continue;
            }
            if (!preg_match('#^([a-z]:)?[/\\\\]#i', $p) && strpos($p, '/') !== 0) {
                $p = dirname(__DIR__) . '/' . ltrim(str_replace('\\', '/', $p), '/');
            }
            if (is_file($p)) {
                return $p;
            }
        }
        $keys = array($code);
        $oe = strtoupper(trim((string) ($data['offre_code'] ?? $payload['offre_code'] ?? '')));
        if ($oe !== '' && $oe !== strtoupper($code)) {
            $keys[] = $oe;
        }
        $agentCode = strtoupper(trim((string) ($data['code'] ?? $payload['code'] ?? '')));
        if ($agentCode !== '' && !in_array($agentCode, $keys, true)) {
            $keys[] = $agentCode;
        }
        foreach ($keys as $key) {
            $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($key));
            if ($safe === '') {
                continue;
            }
            foreach (glob(self::jobsDir() . '/files/' . $safe . '-photo.*') ?: array() as $f) {
                if (is_file($f)) {
                    return $f;
                }
            }
        }
        return '';
    }

    /** Photo du dossier, y compris si elle est enregistrée sous le code AT ou OE. */
    public static function approvalPhoto(string $offre, string $agent): string
    {
        $offre = strtoupper(trim($offre));
        $agent = strtoupper(trim($agent));
        $row = $offre !== '' ? self::loadByCode($offre) : null;
        if (!is_array($row) && $agent !== '') {
            $file = self::jobsDir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $agent) . '.json';
            if (is_file($file)) {
                $raw = json_decode((string) @file_get_contents($file), true);
                if (is_array($raw)) {
                    $row = $raw;
                }
            }
        }
        $payload = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $path = self::candidatePhotoPath(is_array($row) ? $row : array('offre_code' => $offre, 'code' => $agent), $payload, $offre !== '' ? $offre : $agent);
        if ($path !== '') {
            return $path;
        }
        $dir = self::jobsDir() . '/files';
        foreach (array($offre, $agent) as $key) {
            $safe = preg_replace('/[^A-Z0-9\-]/', '', $key) ?? '';
            if ($safe === '') {
                continue;
            }
            foreach (glob($dir . '/' . $safe . '-photo.*') ?: array() as $file) {
                if (is_file($file)) {
                    return $file;
                }
            }
            foreach (glob($dir . '/' . $safe . '.*') ?: array() as $file) {
                if (is_file($file) && preg_match('/\.(jpe?g|png|webp)$/i', $file)) {
                    return $file;
                }
            }
        }
        return '';
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function loadByCode(string $code): ?array
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^OE-\d{3}-\d{3}$/', $code)) {
            return null;
        }
        $dir = self::jobsDir();
        $direct = $dir . '/' . $code . '.json';
        if (is_file($direct)) {
            $raw = json_decode((string) @file_get_contents($direct), true);
            return is_array($raw) ? $raw : null;
        }
        foreach (glob($dir . '/AT-*.json') ?: array() as $jobFile) {
            $row = json_decode((string) @file_get_contents($jobFile), true);
            if (!is_array($row)) {
                continue;
            }
            $oe = strtoupper((string) ($row['offre_code'] ?? ''));
            if ($oe === '' && is_array($row['payload'] ?? null)) {
                $oe = strtoupper((string) ($row['payload']['offre_code'] ?? ''));
            }
            if ($oe === $code) {
                return $row;
            }
        }
        return null;
    }

    /**
     * PDF from-jobs (photo + QR checking en bas) — celui joint au mail 24 h.
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $payload
     */
    private static function candidaturePdfBinary(array $data, array $payload, string $code, string $photoPath): string
    {
        $oe = strtoupper(trim((string) ($data['offre_code'] ?? $payload['offre_code'] ?? '')));
        if (!preg_match('/^OE-\d{3}-\d{3}$/', $oe)) {
            $oe = preg_match('/^OE-\d{3}-\d{3}$/', strtoupper($code)) ? strtoupper($code) : $oe;
        }
        $ref = $oe !== '' ? $oe : strtoupper($code);
        if ($photoPath === '' || !is_file($photoPath)) {
            $photoPath = self::candidatePhotoPath($data, $payload, $ref);
        }
        $pdfLib = dirname(__DIR__) . '/includes/PfJobsPdf.php';
        if (!is_file($pdfLib)) {
            return '';
        }
        require_once $pdfLib;
        if (!class_exists('PfJobsPdf', false) || !method_exists('PfJobsPdf', 'build')) {
            return '';
        }
        $rows = array(
            array('Code de l’offre', $ref),
            array('Code candidat', $ref),
            array('Date', (string) ($payload['date_candidature'] ?? '')),
            array('Genre', (string) ($payload['genre'] ?? '')),
            array('Parrain', ((string) ($payload['parrain'] ?? '')) === 'Un Agent' && trim((string) ($payload['code_agent'] ?? '')) !== ''
                ? ('Un Agent — ' . (string) $payload['code_agent'])
                : ((trim((string) ($payload['parrain'] ?? '')) !== '' && (string) $payload['parrain'] !== 'Un Agent')
                    ? (string) $payload['parrain']
                    : 'Personne')),
            array('Nom complet', (string) ($payload['nom_complet'] ?? '')),
            array('Téléphone', (string) ($payload['telephone'] ?? '')),
            array('E-mail', (string) ($payload['email'] ?? '')),
            array('Adresse actuelle', (string) ($payload['adresse'] ?? '')),
            array('Même numéro WhatsApp', (string) ($payload['wa_same'] ?? '')),
            array('WhatsApp', (string) ($payload['whatsapp'] ?? '')),
            array('Âge', (string) ($payload['age'] ?? '')),
            array('Niveau d’études', (string) ($payload['etudes'] ?? '')),
            array('Capable de travailler comme agent de terrain', (string) ($payload['q_agent'] ?? '')),
            array('Expérience marketing ambulant / relationnel', (string) ($payload['q_marketing'] ?? '')),
            array('A déjà travaillé dans ces activités', (string) ($payload['q_avant'] ?? '')),
            array('Travail sous pression / promotion des offres', (string) ($payload['q_pression'] ?? '')),
            array('Disponible toute la journée / heures de service', (string) ($payload['q_dispo'] ?? '')),
            array('Secteur d’activité', (string) ($payload['zones'] ?? '')),
            array('Commune', (string) ($payload['commune'] ?? '')),
            array('Lettre de motivation', (string) ($payload['motivation'] ?? '')),
        );
        $checkUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode($ref);
        $bin = PfJobsPdf::build($rows, $ref, $checkUrl, 'Formulaire de recrutement : Agent de Terrain', $photoPath);
        return (is_string($bin) && strpos($bin, '%PDF') === 0) ? $bin : '';
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function sendMail(string $to, string $nom, string $code, string $dateFr, int $variant, string $photoPath = '', array $data = []): bool
    {
        $built = self::mailVariant($nom, $code, $dateFr, $variant);
        $mailFile = dirname(__DIR__) . '/includes/PfMail.php';
        if (!is_file($mailFile)) {
            return false;
        }
        require_once $mailFile;
        if (!class_exists('PfMail', false)) {
            return false;
        }
        $pdfBin = '';
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
        $oe = strtoupper(trim((string) ($data['offre_code'] ?? $payload['offre_code'] ?? '')));
        $pdfKey = preg_match('/^OE-\d{3}-\d{3}$/', $oe) ? $oe : strtoupper($code);
        $pdfName = preg_replace('/[^A-Z0-9\-]/', '', $pdfKey) . '-candidature.pdf';
        $pdfPath = '';
        try {
            if ($photoPath === '' || !is_file($photoPath)) {
                $photoPath = self::candidatePhotoPath($data, $payload, $pdfKey);
            }
            $pdfBin = self::candidaturePdfBinary($data, $payload, $code, $photoPath);
            if ($pdfBin === '' || strpos($pdfBin, '%PDF') !== 0) {
                $saved = trim((string) ($data['pdf_path'] ?? ''));
                if ($saved !== '' && is_file($saved) && filesize($saved) > 200) {
                    $raw = (string) @file_get_contents($saved);
                    if (strpos($raw, '%PDF') === 0) {
                        $pdfBin = $raw;
                        $pdfPath = $saved;
                    }
                }
            }
            if ($pdfBin !== '' && strpos($pdfBin, '%PDF') === 0) {
                $dir = self::jobsDir() . '/pdf';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $safe = preg_replace('/[^A-Z0-9\-]/', '', $pdfKey);
                $pdfPath = $dir . '/' . $safe . '-candidature.pdf';
                @file_put_contents($pdfPath, $pdfBin);
            }
        } catch (Throwable $ePdf) {
            $pdfBin = '';
            $pdfPath = '';
        }
        try {
            if (method_exists('PfMail', 'createMailer')) {
                $m = PfMail::createMailer();
                $m->clearAddresses();
                if (method_exists($m, 'clearAttachments')) {
                    $m->clearAttachments();
                }
                $m->addAddress($to, $nom);
                $m->Subject = $built['subject'];
                $m->isHTML(true);
                $m->Body = $built['html'];
                $m->AltBody = $nom . ', votre dossier ' . $code . ' a été sélectionné. '
                    . 'Présentez-vous sous 24 heures au 110, avenue Lokolela, Kinshasa, '
                    . 'avec CV signé, pièce d’identité et lettre de motivation. '
                    . 'Rendez-vous : https://paisiblefly.com/rendez-vous';
                if ($pdfBin !== '' && method_exists($m, 'addStringAttachment')) {
                    $m->addStringAttachment($pdfBin, $pdfName, 'base64', 'application/pdf');
                } elseif ($pdfPath !== '' && is_file($pdfPath) && method_exists($m, 'addAttachment')) {
                    $m->addAttachment($pdfPath, $pdfName, 'base64', 'application/pdf');
                }
                $m->send();
                return true;
            }
            if (method_exists('PfMail', 'sendHtml')) {
                $atts = ($pdfPath !== '' && is_file($pdfPath)) ? array($pdfPath) : array();
                PfMail::sendHtml($to, $nom, $built['subject'], $built['html'], $atts);
                return true;
            }
        } catch (Throwable $e) {
            return false;
        }
        return false;
    }

    /**
     * Convocation WhatsApp : modèle Meta approuvé (jamais type=text).
     * Body {{1}} = nom, {{2}} = dossier (OE-XXX-XXX), {{3}} = https://paisiblefly.com/rendez-vous.
     *
     * @param array{name?:string,body?:list<string>} $opts
     * @return array{ok:bool,template?:string,message_id?:string,error?:string,http?:int,response?:array}
     */
    public static function sendReceiptAck(string $tel, string $nom, string $dossier, $cfg = null): array
    {
        $tpl = 'accuser_reception';
        $lang = 'fr';
        $lib = dirname(__DIR__) . '/includes/MetaTemplateManager.php';
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('MetaTemplateManager', false) && method_exists('MetaTemplateManager', 'fetchTemplates')) {
                $pack = MetaTemplateManager::fetchTemplates(false);
                foreach ((isset($pack['templates']) && is_array($pack['templates'])) ? $pack['templates'] : array() as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $n = MetaTemplateManager::snakeName((string) ($row['name'] ?? ''));
                    if ($n !== $tpl) {
                        continue;
                    }
                    $st = strtoupper((string) ($row['status'] ?? ''));
                    $lang = self::metaLang((string) ($row['language'] ?? 'fr'));
                    if ($st === 'APPROVED') {
                        break;
                    }
                }
            }
        }
        $opts = array(
            'name' => $tpl,
            'language' => $lang,
            'skip_header' => true,
            'body' => array(
                $nom !== '' ? $nom : 'Candidat',
                $dossier !== '' ? $dossier : '—',
            ),
        );
        $res = self::sendWhatsAppTemplate($tel, $nom, $dossier, $cfg, $opts);
        if (empty($res['ok'])) {
            $opts['plain'] = true;
            $res = self::sendWhatsAppTemplate($tel, $nom, $dossier, $cfg, $opts);
        }
        return $res;
    }

    /**
     * @return array{name:string,language:string,body_n:int,header:string,buttons:array,found:bool}
     */
    public static function graphTemplateSpec(string $want): array
    {
        $want = strtolower(trim($want));
        $spec = array(
            'name' => $want,
            'language' => 'fr',
            'body_n' => $want === 'accuser_reception' ? 2 : 3,
            'header' => '',
            'buttons' => array(),
            'found' => false,
        );
        $lib = dirname(__DIR__) . '/includes/MetaTemplateManager.php';
        if (!is_file($lib)) {
            return $spec;
        }
        require_once $lib;
        if (!class_exists('MetaTemplateManager', false) || !method_exists('MetaTemplateManager', 'fetchTemplates')) {
            return $spec;
        }
        $pack = MetaTemplateManager::fetchTemplates(false);
        $pick = null;
        foreach ((isset($pack['templates']) && is_array($pack['templates'])) ? $pack['templates'] : array() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $n = MetaTemplateManager::snakeName((string) ($row['name'] ?? ''));
            if ($n !== $want) {
                continue;
            }
            $pick = $row;
            if (strtoupper((string) ($row['status'] ?? '')) === 'APPROVED') {
                break;
            }
        }
        if (!is_array($pick)) {
            return $spec;
        }
        $spec['found'] = true;
        $spec['name'] = $want;
        $lang = self::metaLang((string) ($pick['language'] ?? 'fr'));
        if ($lang !== '') {
            $spec['language'] = $lang;
        }
        $body = (string) ($pick['body'] ?? '');
        if ($body === '' && method_exists('MetaTemplateManager', 'bodyText')) {
            $body = MetaTemplateManager::bodyText($pick);
        }
        $max = 0;
        if (preg_match_all('/\{\{(\d+)\}\}/', $body, $m) && !empty($m[1])) {
            foreach ($m[1] as $n) {
                $i = (int) $n;
                if ($i > $max) {
                    $max = $i;
                }
            }
        }
        $spec['body_n'] = $max;
        $comps = isset($pick['components']) && is_array($pick['components']) ? $pick['components'] : array();
        foreach ($comps as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            $t = strtoupper((string) ($comp['type'] ?? ''));
            if ($t === 'HEADER') {
                $spec['header'] = strtoupper(trim((string) ($comp['format'] ?? '')));
            }
            if ($t === 'BUTTONS' && isset($comp['buttons']) && is_array($comp['buttons'])) {
                $spec['buttons'] = $comp['buttons'];
            }
        }
        return $spec;
    }

    /** Code langue Meta : fr, fr_FR, en_US. Jamais fr_fr. */
    private static function metaLang(string $lang): string
    {
        $lang = trim($lang);
        if ($lang === '') {
            return '';
        }
        if (strpos($lang, '_') !== false) {
            $bits = explode('_', $lang, 2);
            return strtolower($bits[0]) . '_' . strtoupper($bits[1]);
        }
        return strtolower($lang);
    }

    public static function sendWhatsAppTemplate(string $tel, string $nom, string $dossier, $cfg = null, array $opts = array()): array
    {
        $to = self::phone($tel);
        if ($to === '') {
            return array('ok' => false, 'error' => 'WhatsApp vide.');
        }
        $opts = is_array($opts) ? $opts : array();
        $tplName = strtolower(trim((string) ($opts['name'] ?? '')));
        if ($tplName === '') {
            $tplName = self::jobsTemplateName($cfg);
        }
        $creds = self::metaCloudCreds();
        if ($creds['phone_id'] === '' || $creds['token'] === '') {
            return array('ok' => false, 'error' => 'Meta Cloud non connecté.', 'template' => $tplName);
        }
        $ver = 'v21.0';
        $lib = dirname(__DIR__) . '/includes/PfWhatsAppMeta.php';
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('PfWhatsAppMeta', false) && defined('PfWhatsAppMeta::GRAPH_VER')) {
                $ver = (string) PfWhatsAppMeta::GRAPH_VER;
            }
        }
        $spec = self::graphTemplateSpec($tplName);
        $tplName = $spec['name'] !== '' ? $spec['name'] : $tplName;
        $optLang = self::metaLang((string) ($opts['language'] ?? ''));
        $langs = array();
        foreach (array($optLang, self::metaLang((string) $spec['language']), 'fr', 'fr_FR', 'en', 'en_US') as $lg) {
            $lg = self::metaLang((string) $lg);
            if ($lg !== '' && !in_array($lg, $langs, true)) {
                $langs[] = $lg;
            }
        }
        $allVals = (isset($opts['body']) && is_array($opts['body'])) ? $opts['body'] : array(
            $nom !== '' ? $nom : 'Candidat',
            $dossier !== '' ? $dossier : '—',
            'https://paisiblefly.com/rendez-vous',
        );
        $counts = array();
        foreach (array((int) $spec['body_n'], 2, 3, 1, 0) as $n) {
            $n = (int) $n;
            if ($n < 0) {
                continue;
            }
            if (!in_array($n, $counts, true)) {
                $counts[] = $n;
            }
        }
        $hdr = array();
        $hNeed = strtoupper(trim((string) $spec['header']));
        $plain = !empty($opts['plain']);
        $skipHdr = !empty($opts['skip_header']) || $plain || $hNeed === '' || $hNeed === 'NONE' || $hNeed === 'TEXT';
        if (!$skipHdr && is_array($cfg) && trim((string) ($cfg['jobs_wa_header_link'] ?? '')) !== '') {
            $hdr['link'] = trim((string) $cfg['jobs_wa_header_link']);
            $hdr['type'] = strtolower(trim((string) ($cfg['jobs_wa_header_type'] ?? ($hNeed === 'IMAGE' ? 'image' : 'document'))));
            $hdr['filename'] = trim((string) ($cfg['jobs_wa_header_file'] ?? 'Convocation.pdf'));
        }
        $last = array('ok' => false, 'error' => 'envoi_echoue', 'template' => $tplName);
        foreach ($langs as $tplLang) {
            foreach ($counts as $need) {
                $tplComps = self::templateComponents($allVals, $need, $hdr, $spec['buttons'], $hNeed, $skipHdr);
                $payload = array(
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'template',
                    'template' => array(
                        'name' => $tplName,
                        'language' => array('code' => $tplLang),
                        'components' => $tplComps,
                    ),
                );
                $res = self::postCloudTemplate($creds, $ver, $payload, $tplName);
                $last = $res;
                if (!empty($res['ok'])) {
                    return $res;
                }
                $err = strtolower((string) ($res['error'] ?? ''));
                $paramFail = (strpos($err, 'parameter') !== false || strpos($err, '132000') !== false);
                $langFail = (strpos($err, 'does not exist') !== false || strpos($err, '132001') !== false || strpos($err, 'translation') !== false);
                if ($paramFail) {
                    continue;
                }
                if ($langFail) {
                    break;
                }
                return $res;
            }
        }
        return $last;
    }

    /**
     * @param list<mixed> $allVals
     * @param array{link?:string,type?:string,filename?:string} $hdr
     * @param list<array> $graphButtons
     * @return list<array>
     */
    private static function templateComponents(array $allVals, int $need, array $hdr, array $graphButtons, string $hNeed, bool $skipHdr): array
    {
        $tplComps = array();
        $hType = strtolower(trim((string) ($hdr['type'] ?? '')));
        $hLink = trim((string) ($hdr['link'] ?? ''));
        if (!$skipHdr && $hLink !== '' && preg_match('#^https://#i', $hLink) && ($hNeed === 'IMAGE' || $hNeed === 'DOCUMENT')) {
            if ($hType === 'image' || $hNeed === 'IMAGE') {
                $tplComps[] = array(
                    'type' => 'header',
                    'parameters' => array(
                        array('type' => 'image', 'image' => array('link' => $hLink)),
                    ),
                );
            } else {
                $fname = trim((string) ($hdr['filename'] ?? 'Convocation.pdf'));
                if ($fname === '') {
                    $fname = 'Convocation.pdf';
                }
                $tplComps[] = array(
                    'type' => 'header',
                    'parameters' => array(
                        array(
                            'type' => 'document',
                            'document' => array(
                                'link' => $hLink,
                                'filename' => $fname,
                            ),
                        ),
                    ),
                );
            }
        }
        if ($need > 0) {
            $bodyParams = array();
            for ($i = 0; $i < $need; $i++) {
                $t = trim((string) ($allVals[$i] ?? ''));
                if ($t === '') {
                    $t = $i === 2 ? 'https://paisiblefly.com/rendez-vous' : '—';
                }
                $bodyParams[] = array('type' => 'text', 'text' => $t);
            }
            $tplComps[] = array(
                'type' => 'body',
                'parameters' => $bodyParams,
            );
        }
        $bIndex = 0;
        foreach ($graphButtons as $btn) {
            if (!is_array($btn)) {
                continue;
            }
            $bt = strtoupper(trim((string) ($btn['type'] ?? '')));
            if ($bt !== 'URL') {
                $bIndex++;
                continue;
            }
            $bu = trim((string) ($btn['url'] ?? ''));
            $dynamic = strpos($bu, '{{') !== false;
            if ($dynamic) {
                $tplComps[] = array(
                    'type' => 'button',
                    'sub_type' => 'url',
                    'index' => (string) $bIndex,
                    'parameters' => array(
                        array('type' => 'text', 'text' => 'rendez-vous'),
                    ),
                );
            }
            $bIndex++;
        }
        return $tplComps;
    }

    /**
     * @param array{phone_id:string,token:string} $creds
     * @param array<string,mixed> $payload
     * @return array{ok:bool,template?:string,message_id?:string,error?:string,http?:int,response?:array}
     */
    private static function postCloudTemplate(array $creds, string $ver, array $payload, string $tplName): array
    {
        $url = 'https://graph.facebook.com/' . $ver . '/' . rawurlencode($creds['phone_id']) . '/messages';
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $creds['token'],
                'Content-Type: application/json',
                'Accept: application/json',
            ),
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 10,
        ));
        $raw = curl_exec($ch);
        $errno = (int) curl_errno($ch);
        $cerr = (string) curl_error($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $errno) {
            return array('ok' => false, 'error' => 'curl_' . $errno . ' ' . $cerr, 'http' => $http, 'template' => $tplName);
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            $json = array();
        }
        $wamid = (string) ($json['messages'][0]['id'] ?? '');
        if ($http >= 400 || $wamid === '') {
            $err = (string) ($json['error']['message'] ?? ('HTTP ' . $http));
            $det = (string) ($json['error']['error_data']['details'] ?? ($json['error']['error_user_msg'] ?? ''));
            if ($det !== '') {
                $err .= ' ' . $det;
            }
            $code = (string) ($json['error']['code'] ?? '');
            if ($code !== '' && strpos($err, $code) === false) {
                $err .= ' [' . $code . ']';
            }
            return array(
                'ok' => false,
                'error' => $err,
                'http' => $http,
                'template' => $tplName,
                'response' => $json,
            );
        }
        return array(
            'ok' => true,
            'template' => $tplName,
            'message_id' => $wamid,
            'http' => $http,
            'response' => $json,
        );
    }

    /** @return array{phone_id:string,token:string} */
    private static function metaCloudCreds(): array
    {
        $phoneId = '';
        $token = '';
        $lib = dirname(__DIR__) . '/includes/PfWhatsAppMeta.php';
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('PfWhatsAppMeta', false) && method_exists('PfWhatsAppMeta', 'loadStore')) {
                $s = PfWhatsAppMeta::loadStore();
                $phoneId = trim((string) ($s['phone_number_id'] ?? ''));
                $token = trim((string) ($s['access_token'] ?? ''));
            }
        }
        $token = preg_replace('/^Bearer\s+/i', '', $token) ?? $token;
        $token = preg_replace('/\s+/', '', $token) ?? $token;
        if ($phoneId === '') {
            $phoneId = '1318075988064309';
        }
        return array('phone_id' => $phoneId, 'token' => $token);
    }

    public static function sendSms(string $tel, string $nom, string $dateFr, int $variant, $cfg = null): array
    {
        $to = self::phone($tel);
        if ($to === '') {
            return array('success' => false, 'message' => 'Téléphone vide.');
        }
        $lib = dirname(__DIR__) . '/includes/PfInfobip.php';
        if (!is_file($lib)) {
            return array('success' => false, 'message' => 'Infobip absent.');
        }
        require_once $lib;
        if (!class_exists('PfInfobip', false)) {
            return array('success' => false, 'message' => 'Infobip absent.');
        }
        try {
            return PfInfobip::sendSms($to, self::smsVariant($nom, $dateFr, $variant), $cfg);
        } catch (Throwable $e) {
            return array('success' => false, 'message' => $e->getMessage());
        }
    }

    public static function sendDecisionNotice(string $to, string $nom, string $offre, bool $femme, string $role, int $variant, string $agent = ''): bool
    {
        $to = strtolower(trim($to));
        $nom = trim($nom);
        $offre = strtoupper(trim($offre));
        $role = trim($role) !== '' ? trim($role) : 'Agent de terrain';
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || $nom === '' || $offre === '') {
            return false;
        }
        $n = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
        $c = htmlspecialchars($offre, ENT_QUOTES, 'UTF-8');
        $r = htmlspecialchars($role, ENT_QUOTES, 'UTF-8');
        $word = $femme ? 'retenue' : 'retenu';
        $declare = $femme ? 'déclarée' : 'déclaré';
        $hash = $variant % 6;
        $opens = array(
            'Félicitations ! <strong>' . $n . '</strong>, nous avons l’honneur de vous annoncer qu’après une étude approfondie de votre dossier n° <strong>' . $c . '</strong>, l’administration Paisible Fly vous ' . $declare . ' ' . $word . ' officiellement en tant qu’<strong>' . $r . '</strong>.',
            'Quelle excellente nouvelle, <strong>' . $n . '</strong> ! L’examen complet du dossier n° <strong>' . $c . '</strong> est clos : Paisible Fly vous reconnaît officiellement ' . $word . ' au poste d’<strong>' . $r . '</strong>.',
            '<strong>' . $n . '</strong>, l’administration a terminé l’étude de votre dossier n° <strong>' . $c . '</strong>. Vous êtes ' . $word . ' et confirmé(e) dans la fonction d’<strong>' . $r . '</strong>.',
            'Bonjour <strong>' . $n . '</strong>, nous sommes heureux de vous écrire : le dossier n° <strong>' . $c . '</strong> aboutit à une décision favorable. Vous êtes ' . $word . ' officiellement comme <strong>' . $r . '</strong>.',
            'Chère candidature retenue, <strong>' . $n . '</strong>. Après un examen attentif du dossier n° <strong>' . $c . '</strong>, Paisible Fly vous ' . $declare . ' ' . $word . ' pour exercer en qualité d’<strong>' . $r . '</strong>.',
            '<strong>' . $n . '</strong>, votre parcours a été étudié avec soin. Le dossier n° <strong>' . $c . '</strong> est accepté : vous êtes ' . $word . ' et intégré(e) officiellement comme <strong>' . $r . '</strong>.',
        );
        $nexts = array(
            'Nous vous prions de rester actif, car une formation de 3 jours vous sera communiquée avant le début du travail. Le contrat sera aussi signé sur papier.',
            'Merci de demeurer joignable. Une formation de trois jours vous sera indiquée avant la prise de poste, et la signature du contrat se fera sur papier.',
            'Gardez votre ligne ouverte : l’agence vous écrira pour une formation de 3 jours, puis vous signerez le contrat en version papier avant de commencer.',
            'Restez disponible. Avant d’entrer en service, vous suivrez une formation de trois jours et vous signerez le contrat papier qui vous sera remis.',
            'Nous reviendrons vers vous pour fixer la formation de 3 jours. En parallèle, le contrat devra être signé sur papier avant le premier jour de travail.',
            'Conservez ce message et restez actif. La formation de trois jours vous sera annoncée, et le contrat papier sera signé avant le démarrage.',
        );
        $closes = array(
            'Veuillez rejoindre le groupe WhatsApp ci-dessous, puis utiliser le bouton Crée Compte pour entrer dans l’espace de travail.',
            'Le premier bouton ouvre le groupe WhatsApp. Le second, Crée Compte, vous connecte à l’espace de travail.',
            'Rejoignez le groupe WhatsApp, puis créez votre compte de travail avec le bouton prévu à cet effet.',
            'Deux boutons vous attendent : Joindre groupe pour WhatsApp, et Crée Compte pour l’espace de travail.',
            'Passez par le groupe WhatsApp, puis ouvrez l’espace de travail en cliquant sur Crée Compte.',
            'Utilisez Joindre groupe pour WhatsApp et Crée Compte pour vous connecter à votre espace de travail.',
        );
        $pdfLines = array(
            'La lettre d’approbation est jointe à ce message au format PDF.',
            'Vous trouverez en pièce jointe la lettre officielle d’approbation (PDF).',
            'Le PDF joint contient votre lettre d’approbation signée par la Direction.',
            'Veuillez télécharger la lettre d’approbation au format PDF, jointe à ce courriel.',
            'La Direction joint à ce message la lettre d’approbation en PDF.',
            'Ouvrez la pièce jointe : il s’agit de votre lettre d’approbation (PDF).',
        );
        $subject = 'Decission Finale pour l\'offre ' . $offre;
        $wa = 'https://chat.whatsapp.com/I2wqpYcPWxs34jfnrIFLwM?s=cl&p=i&mlu=4&ilr=4&iam=2';
        $work = 'https://work.paisiblefly.com/';
        $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
            . '<style>'
            . '@keyframes pfJoin{0%{transform:translateY(0) scale(1)}50%{transform:translateY(-3px) scale(1.04)}100%{transform:translateY(0) scale(1)}}'
            . '@keyframes pfAccount{0%{box-shadow:0 8px 18px rgba(14,165,233,.35)}50%{box-shadow:0 14px 28px rgba(3,105,161,.55)}100%{box-shadow:0 8px 18px rgba(14,165,233,.35)}}'
            . '.pf-join{display:inline-block;background:linear-gradient(135deg,#22c55e,#15803d);color:#fff !important;text-decoration:none;font-weight:800;padding:14px 22px;border-radius:999px;animation:pfJoin 1.5s ease-in-out infinite}'
            . '.pf-account{display:inline-block;background:linear-gradient(135deg,#0ea5e9,#0369a1);color:#fff !important;text-decoration:none;font-weight:800;padding:14px 22px;border-radius:999px;animation:pfAccount 1.5s ease-in-out infinite}'
            . '</style></head><body style="margin:0;background:#e8eef5;font-family:Segoe UI,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e8eef5;padding:28px 12px;">'
            . '<tr><td align="center"><table role="presentation" width="640" style="max-width:640px;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #dbe4ee;">'
            . '<tr><td style="background:linear-gradient(90deg,#0b3d6e,#1565c0);padding:22px 28px;color:#fff;">'
            . '<div style="font-size:12px;letter-spacing:.16em;font-weight:800;">PAISIBLE FLY - AGENCY</div>'
            . '<div style="font-size:22px;font-weight:800;margin-top:6px;">Décision finale</div></td></tr>'
            . '<tr><td style="padding:26px 28px;color:#0f172a;font-size:16px;line-height:1.65;">'
            . '<p style="margin:0 0 14px;">' . $opens[$hash] . '</p>'
            . '<p style="margin:0 0 18px;">' . $nexts[$hash] . '</p>'
            . '<p style="margin:0 0 18px;">' . htmlspecialchars($closes[$hash], ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p style="margin:0 0 18px;">' . htmlspecialchars($pdfLines[$hash], ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p style="margin:0;text-align:center;">'
            . '<a id="pf-join" class="pf-join" href="' . htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#16a34a;color:#ffffff;text-decoration:none;font-weight:800;padding:14px 22px;border-radius:999px;margin:0 8px 10px;">Joindre groupe</a>'
            . '<a id="pf-account" class="pf-account" href="' . $work . '" style="display:inline-block;background:#0284c7;color:#ffffff;text-decoration:none;font-weight:800;padding:14px 22px;border-radius:999px;margin:0 8px 10px;">Crée Compte</a>'
            . '</p></td></tr>'
            . '<tr><td style="padding:14px 28px;background:#f8fafc;color:#64748b;font-size:12px;">Paisible Fly - Agency</td></tr>'
            . '</table></td></tr></table>'
            . '<script>(function(){var a=document.getElementById("pf-join"),b=document.getElementById("pf-account");'
            . 'if(a){a.addEventListener("mouseenter",function(){a.style.transform="translateY(-4px) scale(1.06)";});a.addEventListener("mouseleave",function(){a.style.transform="";});}'
            . 'if(b){b.addEventListener("mouseenter",function(){b.style.transform="translateY(-4px) scale(1.06)";});b.addEventListener("mouseleave",function(){b.style.transform="";});}'
            . '})();</script></body></html>';
        $text = $nom . ", votre dossier " . $offre . " est " . $word . " en tant que " . $role . ".\n"
            . $nexts[$hash] . "\n"
            . $pdfLines[$hash] . "\n"
            . "Groupe WhatsApp : " . $wa . "\n"
            . "Créer le compte : " . $work . "\n\nPaisible Fly - Agency";
        $pdfBin = '';
        $pdfName = 'Lettre-approbation.pdf';
        try {
            $pdfLib = dirname(__DIR__) . '/includes/PfJobsPdf.php';
            if (is_file($pdfLib)) {
                require_once $pdfLib;
                if (class_exists('PfJobsPdf', false) && method_exists('PfJobsPdf', 'buildApprovalLetter')) {
                    $ref = strtoupper(trim($agent)) !== '' ? strtoupper(trim($agent)) : $offre;
                    $photo = self::approvalPhoto($offre, $ref);
                    $pdfBin = PfJobsPdf::buildApprovalLetter($nom, $ref, $role, $femme, $variant, $photo, $offre);
                    $safe = preg_replace('/[^A-Z0-9\-]/', '', $ref) ?? '';
                    if ($safe !== '') {
                        $pdfName = 'Lettre-approbation-' . $safe . '.pdf';
                    }
                    if (!is_string($pdfBin) || strpos($pdfBin, '%PDF') !== 0) {
                        $pdfBin = '';
                    }
                }
            }
        } catch (Throwable $ePdf) {
            $pdfBin = '';
        }
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $mailFile = dirname(__DIR__) . '/includes/PfMail.php';
        if (is_file($mailFile)) {
            require_once $mailFile;
        }
        try {
            if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
                $m = PfMail::createMailer();
                $m->clearAddresses();
                if (method_exists($m, 'setFrom')) {
                    $m->setFrom('noreply@paisiblefly.com', 'Paisible Fly - Agency');
                }
                $m->addAddress($to, $nom);
                $m->Subject = $subject;
                if (method_exists($m, 'isHTML')) {
                    $m->isHTML(true);
                }
                $m->Body = $html;
                $m->AltBody = $text;
                if ($pdfBin !== '' && method_exists($m, 'clearAttachments')) {
                    $m->clearAttachments();
                }
                if ($pdfBin !== '' && method_exists($m, 'addStringAttachment')) {
                    $m->addStringAttachment($pdfBin, $pdfName, 'base64', 'application/pdf');
                }
                $m->send();
                return true;
            }
            if (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml')) {
                $atts = array();
                if ($pdfBin !== '') {
                    $dir = self::jobsDir() . '/pdf';
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0775, true);
                    }
                    $path = $dir . '/' . $pdfName;
                    if (@file_put_contents($path, $pdfBin) !== false) {
                        $atts[] = $path;
                    }
                }
                PfMail::sendHtml($to, $nom, $subject, $html, $atts);
                return true;
            }
        } catch (Throwable $e) {
            return false;
        }
        $headers = "MIME-Version: 1.0\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "From: Paisible Fly - Agency <noreply@paisiblefly.com>\r\n";
        return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers);
    }

    public static function decisionSmsText(string $nom, string $offre, int $variant): string
    {
        $parts = preg_split('/\s+/', trim($nom)) ?: array();
        $first = trim((string) ($parts[0] ?? ''));
        if ($first === '') {
            $first = 'bonjour';
        }
        $first = str_replace(array('é', 'è', 'ê', 'ë', 'à', 'â', 'ù', 'û', 'ô', 'î', 'ï', 'ç', 'É', 'À'), array('e', 'e', 'e', 'e', 'a', 'a', 'u', 'u', 'o', 'i', 'i', 'c', 'E', 'A'), $first);
        $code = strtoupper(trim($offre));
        $texts = array(
            'Salut ' . $first . ', dossier ' . $code . ' definitivement traite. Decision finale : Approuve. Verifie ton mail pour le PDF.',
            'Salut ' . $first . '. Ton dossier ' . $code . ' est cloture. Decision finale Approuve. Ouvre ton mail et telecharge le PDF.',
            $first . ', salut. Le dossier ' . $code . ' a ete traite. Verdict final : Approuve. Le PDF t attend dans ton mail.',
            'Salut ' . $first . ', ' . $code . ' est definitivement traite. Decision : Approuve. Consulte ton mail pour le PDF.',
            'Bonjour ' . $first . '. Dossier ' . $code . ' traite jusqu au bout. Decision finale Approuve. Telecharge le PDF dans ton mail.',
            'Salut ' . $first . ', decision finale du dossier ' . $code . ' : Approuve. Tout est traite. Regarde ton mail pour le PDF.',
        );
        $text = $texts[$variant % 6];
        if (strlen($text) > 160) {
            $text = 'Salut ' . $first . ', ' . $code . ' traite. Decision : Approuve. PDF dans ton mail.';
        }
        return $text;
    }

    public static function sendDecisionSms(string $tel, string $nom, string $offre, int $variant, $cfg = null): array
    {
        $to = self::phone($tel);
        if ($to === '') {
            return array('success' => false, 'message' => 'Téléphone vide.');
        }
        $lib = dirname(__DIR__) . '/includes/PfInfobip.php';
        if (!is_file($lib)) {
            return array('success' => false, 'message' => 'Infobip absent.');
        }
        require_once $lib;
        if (!class_exists('PfInfobip', false)) {
            return array('success' => false, 'message' => 'Infobip absent.');
        }
        try {
            return PfInfobip::sendSms($to, self::decisionSmsText($nom, $offre, $variant), $cfg);
        } catch (Throwable $e) {
            return array('success' => false, 'message' => $e->getMessage());
        }
    }

    /** Avertit le parrain (code_agent) sur son icône de notification Work. */
    public static function notifyParrain(array $data, string $kind): void
    {
        $pl = is_array($data['payload'] ?? null) ? $data['payload'] : array();
        if (strcasecmp(trim((string) ($pl['parrain'] ?? '')), 'Un Agent') !== 0) {
            return;
        }
        $sponsor = strtoupper(trim((string) ($pl['code_agent'] ?? '')));
        $agent = strtoupper(trim((string) ($data['code'] ?? ($pl['code'] ?? ''))));
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $sponsor) || !preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent) || $sponsor === $agent) {
            return;
        }
        if ($kind === 'approuve') {
            $id = 'parrain-approuve-' . $agent;
            $title = 'Parrainage approuvé';
            $body = 'Le dossier ' . $agent . ' de votre parrainage a été Approuvé par l\'administration veuillez faire le suivi de cet agent.';
        } elseif ($kind === 'retenu') {
            $id = 'parrain-retenu-' . $agent;
            $title = 'Parrainage retenu';
            $body = 'Dossier ' . $agent . ' de votre parrainage a été retenu il doit passer au bureau.';
        } else {
            return;
        }
        $dir = self::jobsDir();
        $path = $dir . '/' . $sponsor . '.json';
        if (!is_file($path)) {
            return;
        }
        $row = json_decode((string) @file_get_contents($path), true);
        if (!is_array($row)) {
            return;
        }
        $notes = is_array($row['parrain_notifs'] ?? null) ? $row['parrain_notifs'] : array();
        foreach ($notes as $note) {
            if (is_array($note) && (string) ($note['id'] ?? '') === $id) {
                return;
            }
        }
        $notes[] = array('id' => $id, 'title' => $title, 'body' => $body, 'at' => date('c'));
        $row['parrain_notifs'] = $notes;
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($json)) {
            return;
        }
        @file_put_contents($path, $json, LOCK_EX);
        $oe = strtoupper(trim((string) ($row['offre_code'] ?? '')));
        $plSponsor = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        if (!preg_match('/^OE-\d{3}-\d{3}$/', $oe)) {
            $oe = strtoupper(trim((string) ($plSponsor['offre_code'] ?? '')));
        }
        if (!preg_match('/^OE-\d{3}-\d{3}$/', $oe)) {
            return;
        }
        $oePath = $dir . '/' . $oe . '.json';
        if (!is_file($oePath)) {
            return;
        }
        $oeRow = json_decode((string) @file_get_contents($oePath), true);
        if (!is_array($oeRow) || strtoupper(trim((string) ($oeRow['code'] ?? ''))) !== $sponsor) {
            return;
        }
        $oeRow['parrain_notifs'] = $notes;
        $oeJson = json_encode($oeRow, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (is_string($oeJson)) {
            @file_put_contents($oePath, $oeJson, LOCK_EX);
        }
    }
}
