<?php
/**
 * Facade admin — formulaires passeport PB / PP / PS
 * (passeport-basic, passeport-premium, passeport-standard)
 */
declare(strict_types=1);

class PfPasseportForms
{
    /** @return list<array{prefix:string,plan:string,class:string,table:string,file:string}> */
    private static function specs(): array
    {
        return [
            [
                'prefix' => 'PB',
                'plan' => 'basic',
                'label' => 'Basic',
                'class' => 'PfPasseportBasicStore',
                'file' => __DIR__ . '/PfPasseportBasicStore.php',
                'table' => 'pb_demandes',
            ],
            [
                'prefix' => 'PP',
                'plan' => 'premium',
                'label' => 'Premium',
                'class' => 'PfPasseportPremiumStore',
                'file' => __DIR__ . '/PfPasseportPremiumStore.php',
                'table' => 'pp_demandes',
            ],
            [
                'prefix' => 'PS',
                'plan' => 'standard',
                'label' => 'Standard',
                'class' => 'PfPasseportStandardStore',
                'file' => __DIR__ . '/PfPasseportStandardStore.php',
                'table' => 'ps_demandes',
            ],
        ];
    }

    public static function normalizeCode(string $raw): string
    {
        $s = strtoupper(trim($raw));
        $s = preg_replace('/\s+/', '', $s) ?? $s;
        $s = preg_replace('/[^A-Z0-9\-]/', '', $s) ?? $s;
        if (preg_match('/^(PB|PP|PS)(\d{3})(\d{3})$/', $s, $m)) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        if (preg_match('/^(PB|PP|PS)-?(\d{3})-?(\d{3})$/', $s, $m)) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        return $s;
    }

    public static function isValidCode(string $code): bool
    {
        return (bool) preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', self::normalizeCode($code));
    }

    /** @return ?array{prefix:string,plan:string,label:string,class:string,file:string,table:string} */
    public static function specForCode(string $code): ?array
    {
        $code = self::normalizeCode($code);
        if (!preg_match('/^(PB|PP|PS)-/', $code, $m)) {
            return null;
        }
        foreach (self::specs() as $spec) {
            if ($spec['prefix'] === $m[1]) {
                return $spec;
            }
        }
        return null;
    }

    private static function ensureStore(array $spec): bool
    {
        $class = (string) $spec['class'];
        if (!class_exists($class, false) && is_file((string) $spec['file'])) {
            require_once (string) $spec['file'];
        }
        return class_exists($class, false);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function listRecent(int $limit = 250): array
    {
        $limit = max(10, min(500, $limit));
        $all = [];
        foreach (self::specs() as $spec) {
            if (!self::ensureStore($spec)) {
                continue;
            }
            try {
                $class = (string) $spec['class'];
                /** @var PDO $pdo */
                $pdo = $class::db();
                $table = (string) $spec['table'];
                $st = $pdo->query(
                    'SELECT * FROM ' . $table . ' ORDER BY datetime(created_at) DESC LIMIT ' . (int) $limit
                );
                $rows = $st ? $st->fetchAll() : [];
                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $detail = self::detailFromRow($row, $spec);
                    if ($detail) {
                        $all[] = $detail;
                    }
                }
            } catch (Throwable $e) {
                // ignore store indisponible
            }
        }
        usort($all, static function ($a, $b): int {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        return array_slice($all, 0, $limit);
    }

    public static function findRaw(string $code): ?array
    {
        $code = self::normalizeCode($code);
        $spec = self::specForCode($code);
        if (!$spec || !self::ensureStore($spec)) {
            return null;
        }
        $class = (string) $spec['class'];
        $row = $class::findByCode($code);
        return is_array($row) ? $row : null;
    }

    /**
     * Trouve un formulaire passeport dont le NIF déclaré correspond.
     * @return ?array<string,mixed> détail admin (premier match le plus récent)
     */
    public static function findByNif(string $nif): ?array
    {
        $nif = strtoupper(trim(preg_replace('/\s+/', '', $nif) ?? $nif));
        if ($nif === '' || !preg_match('/^[A-Z][0-9]{7}[A-Z]$/', $nif)) {
            return null;
        }
        $best = null;
        $bestAt = '';
        foreach (self::specs() as $spec) {
            if (!self::ensureStore($spec)) {
                continue;
            }
            try {
                $class = (string) $spec['class'];
                $pdo = $class::db();
                $table = (string) $spec['table'];
                $st = $pdo->prepare(
                    'SELECT * FROM ' . $table . ' WHERE UPPER(TRIM(nif)) = ? ORDER BY datetime(created_at) DESC LIMIT 5'
                );
                $st->execute([$nif]);
                $rows = $st->fetchAll();
                foreach ($rows ?: [] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $detail = self::detailFromRow($row, $spec);
                    $at = (string) ($detail['created_at'] ?? '');
                    if ($best === null || strcmp($at, $bestAt) > 0) {
                        $best = $detail;
                        $bestAt = $at;
                    }
                }
            } catch (Throwable $e) {
                // store indisponible
            }
        }
        return $best;
    }

    public static function adminDetail(string $code): ?array
    {
        $code = self::normalizeCode($code);
        $spec = self::specForCode($code);
        if (!$spec || !self::ensureStore($spec)) {
            return null;
        }
        $class = (string) $spec['class'];
        $row = $class::findByCode($code);
        if (!is_array($row)) {
            return null;
        }
        return self::detailFromRow($row, $spec);
    }

    /**
     * @param array<string,mixed> $row
     * @param array{prefix:string,plan:string,label:string,class:string,file:string,table:string} $spec
     * @return array<string,mixed>
     */
    private static function detailFromRow(array $row, array $spec): array
    {
        $code = self::normalizeCode((string) ($row['code'] ?? ''));
        $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?? $code;
        $payload = [];
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        $class = (string) $spec['class'];
        $dataDir = $class::dataDir();

        $pdfPath = trim((string) ($row['pdf_path'] ?? ''));
        if ($pdfPath === '' || !is_file($pdfPath)) {
            foreach ([
                $dataDir . '/pdf/' . $safe . '-recap.pdf',
                $dataDir . '/pdf/' . $safe . '.pdf',
            ] as $guess) {
                if (is_file($guess)) {
                    $pdfPath = $guess;
                    break;
                }
            }
            if ($pdfPath === '' || !is_file($pdfPath)) {
                foreach (glob($dataDir . '/pdf/' . $safe . '*') ?: [] as $f) {
                    if (is_file($f) && preg_match('/\.pdf$/i', $f)) {
                        $pdfPath = $f;
                        break;
                    }
                }
            }
        }

        $preuvePath = trim((string) ($row['proof_path'] ?? ''));
        if ($preuvePath === '' || !is_file($preuvePath)) {
            foreach (glob($dataDir . '/preuves/' . $safe . '-preuve.*') ?: [] as $f) {
                if (is_file($f)) {
                    $preuvePath = $f;
                    break;
                }
            }
        }
        if (($preuvePath === '' || !is_file($preuvePath)) && !empty($payload['preuve_paiement_path'])) {
            $g = (string) $payload['preuve_paiement_path'];
            if (is_file($g)) {
                $preuvePath = $g;
            }
        }

        $nom = trim((string) ($row['nom'] ?? $payload['nom'] ?? ''));
        $postnom = trim((string) ($row['postnom'] ?? $payload['post-nom'] ?? $payload['postnom'] ?? ''));
        $prenom = trim((string) ($row['prenom'] ?? $payload['prenom'] ?? ''));
        $full = trim($prenom . ' ' . $nom . ' ' . $postnom);

        $st = strtolower(trim((string) ($row['status'] ?? 'pending')));
        $isTermine = in_array($st, ['termine', 'terminé', 'completed', 'done', 'valide', 'validé'], true)
            || !empty($payload['admin_termine']);
        $isPaye = !empty($row['declared_paid'])
            || in_array(strtolower((string) ($payload['paiement'] ?? '')), ['paye', 'payé', 'paid', 'oui', '1'], true)
            || !empty($payload['admin_paye'])
            || in_array($st, ['proof_uploaded', 'paid'], true);
        $bankRaw = strtolower(trim((string) ($payload['bank_paye'] ?? '')));
        $isBank = in_array($bankRaw, ['1', 'oui', 'true', 'paye', 'payé', 'bank'], true);

        $preuveExt = is_file($preuvePath) ? strtolower(pathinfo($preuvePath, PATHINFO_EXTENSION)) : '';
        $preuveLabel = $preuveExt === 'pdf' ? 'Preuve de paiement (PDF)' : 'Preuve de paiement';
        $planLabel = (string) ($spec['label'] ?? $spec['plan']);

        $appPath = trim((string) ($payload['application_pdf_final_path'] ?? $payload['application_pdf_path'] ?? ''));
        if ($appPath === '' || !is_file($appPath)) {
            $appGuess = $dataDir . '/pdf/' . $safe . '-application-final.pdf';
            if (is_file($appGuess)) {
                $appPath = $appGuess;
            } else {
                $appGuess = $dataDir . '/pdf/' . $safe . '-application.pdf';
                if (is_file($appGuess)) {
                    $appPath = $appGuess;
                }
            }
        }

        return [
            'code' => $code,
            'type' => 'passeport',
            'plan' => (string) $spec['plan'],
            'plan_label' => $planLabel,
            'nom_complet' => $full !== '' ? $full : '—',
            'nom' => $nom,
            'postnom' => $postnom,
            'prenom' => $prenom,
            'telephone' => (string) ($row['telephone'] ?? $payload['telephone'] ?? ''),
            'email' => (string) ($row['email'] ?? $payload['email'] ?? ''),
            'date_naissance' => (string) ($payload['date-naissance'] ?? $payload['date_naissance'] ?? ''),
            'nif' => (string) ($row['nif'] ?? $payload['nif'] ?? ''),
            'localisation' => (string) ($payload['localisation'] ?? $payload['ville'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'status' => $isTermine ? 'termine' : $st,
            'status_label' => $isTermine ? 'Terminé' : ($isPaye ? 'Payé' : 'Nouveau'),
            'is_termine' => $isTermine,
            'paiement' => $isPaye ? 'paye' : 'aucun',
            'paiement_label' => $isPaye ? 'Payé' : 'aucun reçu',
            'is_paye' => $isPaye,
            'bank_paye' => $isBank ? '1' : '0',
            'is_bank_paye' => $isBank,
            'bcdc_sent' => !empty($payload['bcdc_sent']),
            'bcdc_sent_by' => trim((string) ($payload['bcdc_sent_by'] ?? '')),
            'bcdc_sent_at' => trim((string) ($payload['bcdc_sent_at'] ?? '')),
            'code_ki' => trim((string) ($payload['bcdc_code_ki'] ?? $payload['code_ki'] ?? '')),
            'application_sent' => !empty($payload['application_sent']),
            'is_nif_en_cours' => false,
            'nif_value' => '',
            'has_pdf' => is_file($pdfPath),
            'has_application' => is_file($appPath),
            'has_piece' => false,
            'has_preuve' => is_file($preuvePath),
            'has_notif' => false,
            'piece_name' => '',
            'preuve_name' => $preuveLabel,
            'price' => (string) ($payload['prix'] ?? $payload['price'] ?? ''),
            '_pdf_path' => is_file($pdfPath) ? $pdfPath : '',
            '_application_path' => is_file($appPath) ? $appPath : '',
            '_preuve_path' => is_file($preuvePath) ? $preuvePath : '',
            '_piece_path' => '',
            '_notif_path' => '',
        ];
    }

    /**
     * @return ?array<string,mixed>
     */
    public static function updateAdminFlags(string $code, ?bool $termine, ?bool $paye, ?bool $bank): ?array
    {
        $code = self::normalizeCode($code);
        $spec = self::specForCode($code);
        if (!$spec || !self::ensureStore($spec)) {
            return null;
        }
        $class = (string) $spec['class'];
        $row = $class::findByCode($code);
        if (!is_array($row)) {
            return null;
        }
        $payload = [];
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }
        $status = (string) ($row['status'] ?? 'pending');
        $declared = (int) ($row['declared_paid'] ?? 0);
        if ($termine !== null) {
            if ($termine) {
                $ki = trim((string) ($payload['bcdc_code_ki'] ?? $payload['code_ki'] ?? ''));
                if ($ki === '') {
                    throw new RuntimeException(
                        'Impossible d’activer « Validé statut » : enregistrez d’abord le Code KI sur ce dossier.'
                    );
                }
            }
            $payload['admin_termine'] = $termine ? '1' : '0';
            $status = $termine ? 'termine' : (in_array($status, ['termine', 'terminé', 'done'], true) ? 'pending' : $status);
            if ($termine) {
                $payload['statut_valide_at'] = date('c');
            }
        }
        if ($paye !== null) {
            $payload['admin_paye'] = $paye ? '1' : '0';
            $payload['paiement'] = $paye ? 'paye' : 'aucun';
            $declared = $paye ? 1 : 0;
        }
        if ($bank !== null) {
            $payload['bank_paye'] = $bank ? '1' : '0';
        }
        $pdo = $class::db();
        $table = (string) $spec['table'];
        $st = $pdo->prepare(
            'UPDATE ' . $table . ' SET status = ?, declared_paid = ?, payload_json = ?, updated_at = ? WHERE code = ?'
        );
        $st->execute([
            $status,
            $declared,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            date('c'),
            $code,
        ]);
        return self::adminDetail($code);
    }

    /**
     * Après envoi attestation Equity BCDC : mémorise l’agent + coche « Payé à la banque ».
     *
     * @return ?array<string,mixed>
     */
    public static function markBcdcSent(string $code, string $agentName, array $extra = []): ?array
    {
        $code = self::normalizeCode($code);
        $spec = self::specForCode($code);
        if (!$spec || !self::ensureStore($spec)) {
            return null;
        }
        $class = (string) $spec['class'];
        $row = $class::findByCode($code);
        if (!is_array($row)) {
            return null;
        }
        $payload = [];
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }
        $agent = trim($agentName);
        if ($agent === '') {
            $agent = 'Administrateur';
        }
        $payload['bank_paye'] = '1';
        $payload['bcdc_sent'] = '1';
        $payload['bcdc_sent_by'] = $agent;
        $payload['bcdc_sent_by_id'] = trim((string) ($extra['agent_id'] ?? ''));
        $payload['bcdc_sent_at'] = date('c');
        if (!empty($extra['bank_code'])) {
            $payload['bcdc_bank_code'] = trim((string) $extra['bank_code']);
        }
        if (!empty($extra['code_ki'])) {
            $payload['bcdc_code_ki'] = trim((string) $extra['code_ki']);
        }
        if (!empty($extra['fait_a'])) {
            $payload['bcdc_fait_a'] = trim((string) $extra['fait_a']);
        }
        if (!empty($extra['date'])) {
            $payload['bcdc_date'] = trim((string) $extra['date']);
        }
        $pdo = $class::db();
        $table = (string) $spec['table'];
        $st = $pdo->prepare(
            'UPDATE ' . $table . ' SET payload_json = ?, updated_at = ? WHERE code = ?'
        );
        $st->execute([
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            date('c'),
            $code,
        ]);
        return self::adminDetail($code);
    }

    /**
     * Enregistre le Code KI sur un dossier passeport.
     *
     * @return ?array<string,mixed>
     */
    public static function saveCodeKi(string $code, string $codeKi): ?array
    {
        $code = self::normalizeCode($code);
        $spec = self::specForCode($code);
        if (!$spec || !self::ensureStore($spec)) {
            return null;
        }
        $class = (string) $spec['class'];
        $row = $class::findByCode($code);
        if (!is_array($row)) {
            return null;
        }
        $ki = strtoupper(trim($codeKi));
        $ki = preg_replace('/\s+/', '', $ki);
        if ($ki === '') {
            throw new InvalidArgumentException('Code KI requis.');
        }
        $payload = [];
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }
        $payload['bcdc_code_ki'] = $ki;
        $payload['code_ki'] = $ki;
        $pdo = $class::db();
        $table = (string) $spec['table'];
        $st = $pdo->prepare(
            'UPDATE ' . $table . ' SET payload_json = ?, updated_at = ? WHERE code = ?'
        );
        $st->execute([
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            date('c'),
            $code,
        ]);
        return self::adminDetail($code);
    }

    /**
     * Finalise le PDF Application (KI + date) et l’envoie au client après Validé statut.
     *
     * @return array{ok:bool,mail_sent:bool,message:string,path?:string}
     */
    public static function finalizeApplicationOnStatus(string $code, string $agentName = ''): array
    {
        $code = self::normalizeCode($code);
        $detail = self::adminDetail($code);
        if (!$detail) {
            return ['ok' => false, 'mail_sent' => false, 'message' => 'Dossier introuvable.'];
        }
        $ki = trim((string) ($detail['code_ki'] ?? ''));
        if ($ki === '') {
            return ['ok' => false, 'mail_sent' => false, 'message' => 'Code KI manquant.'];
        }
        $spec = self::specForCode($code);
        if (!$spec || !self::ensureStore($spec)) {
            return ['ok' => false, 'mail_sent' => false, 'message' => 'Store indisponible.'];
        }
        $class = (string) $spec['class'];
        $row = $class::findByCode($code);
        if (!is_array($row)) {
            return ['ok' => false, 'mail_sent' => false, 'message' => 'Dossier introuvable.'];
        }
        $payload = [];
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }
        if (!class_exists('PfPasseportApplicationPdf', false)) {
            require_once __DIR__ . '/PfPasseportApplicationPdf.php';
        }
        $when = (string) ($payload['statut_valide_at'] ?? date('c'));
        try {
            $finalPath = PfPasseportApplicationPdf::generateFinal($payload, $code, $ki, $when);
        } catch (Throwable $e) {
            return ['ok' => false, 'mail_sent' => false, 'message' => 'PDF Application : ' . $e->getMessage()];
        }
        $payload['application_pdf_final_path'] = $finalPath;
        $payload['application_pdf_path'] = $finalPath;
        $payload['application_sent_at'] = date('c');
        $agent = trim($agentName);
        if ($agent === '') {
            $agent = 'Administrateur';
        }
        $payload['application_sent_by'] = $agent;

        $mailSent = false;
        $mailMsg = '';
        $email = trim((string) ($detail['email'] ?? ''));
        $nom = trim((string) ($detail['nom_complet'] ?? 'Client'));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                if (!class_exists('PfMail', false)) {
                    require_once __DIR__ . '/PfMail.php';
                }
                if (!class_exists('PfMailTemplates', false)) {
                    require_once __DIR__ . '/PfMailTemplates.php';
                }
                $bin = (string) file_get_contents($finalPath);
                $tpl = PfMailTemplates::passeportApplicationReady(
                    $code,
                    $nom,
                    'https://paisiblefly.com/utilisateurs'
                );
                PfMail::sendHtml(
                    $email,
                    $nom,
                    $tpl['subject'],
                    $tpl['html'],
                    [],
                    $bin !== '' ? $bin : null,
                    'Application_e-passeport_' . $code . '.pdf',
                    'application/pdf'
                );
                $mailSent = true;
                $payload['application_sent'] = '1';
                $mailMsg = 'E-mail envoyé à ' . $email;
            } catch (Throwable $mailEx) {
                $mailMsg = 'PDF prêt, e-mail non envoyé : ' . $mailEx->getMessage();
            }
        } else {
            $mailMsg = 'PDF prêt — e-mail client manquant ou invalide.';
        }

        $pdo = $class::db();
        $table = (string) $spec['table'];
        $st = $pdo->prepare(
            'UPDATE ' . $table . ' SET payload_json = ?, updated_at = ? WHERE code = ?'
        );
        $st->execute([
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            date('c'),
            $code,
        ]);

        return [
            'ok' => true,
            'mail_sent' => $mailSent,
            'message' => $mailMsg,
            'path' => $finalPath,
        ];
    }

    /**
     * @return ?array{path:string,mime:string,filename:string}
     */
    public static function resolveFile(string $code, string $kind): ?array
    {
        $detail = self::adminDetail($code);
        if (!$detail) {
            return null;
        }
        $kind = strtolower(trim($kind));
        $path = '';
        $filename = self::normalizeCode($code);
        if ($kind === 'pdf') {
            $path = (string) ($detail['_pdf_path'] ?? '');
            $filename .= '-formulaire.pdf';
        } elseif ($kind === 'application' || $kind === 'application_code') {
            $path = (string) ($detail['_application_path'] ?? '');
            $filename .= '-application.pdf';
        } elseif ($kind === 'preuve') {
            $path = (string) ($detail['_preuve_path'] ?? '');
            $ext = is_file($path) ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : 'pdf';
            $filename .= '-preuve.' . ($ext !== '' ? $ext : 'pdf');
        } else {
            return null;
        }
        if ($path === '' || !is_file($path)) {
            return null;
        }
        $mime = 'application/octet-stream';
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'pdf') {
            $mime = 'application/pdf';
        } elseif (in_array($ext, ['jpg', 'jpeg'], true)) {
            $mime = 'image/jpeg';
        } elseif ($ext === 'png') {
            $mime = 'image/png';
        } elseif ($ext === 'webp') {
            $mime = 'image/webp';
        }
        return [
            'path' => $path,
            'mime' => $mime,
            'filename' => $filename,
        ];
    }
}
