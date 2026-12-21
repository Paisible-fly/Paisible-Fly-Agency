<?php
function pf_sub_pp_stats(): array
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $nifFile = $root . '/includes/PfNifStore.php';
    $formFile = $root . '/includes/PfPasseportForms.php';
    if (is_file($nifFile)) {
        require_once $nifFile;
    }
    if (is_file($formFile)) {
        require_once $formFile;
    }

    $nifRows = array();
    if (class_exists('PfNifStore', false) && method_exists('PfNifStore', 'listRecent')) {
        try {
            foreach (PfNifStore::listRecent(250) as $row) {
                if (is_array($row)) {
                    $nifRows[] = $row;
                }
            }
        } catch (Throwable $e) {
            $nifRows = array();
        }
    }

    $formulaire = array();
    if (class_exists('PfPasseportForms', false) && method_exists('PfPasseportForms', 'listRecent')) {
        try {
            foreach (PfPasseportForms::listRecent(300) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                unset($row['_pdf_path'], $row['_piece_path'], $row['_preuve_path'], $row['_notif_path']);
                $formulaire[] = $row;
            }
        } catch (Throwable $e) {
            $formulaire = array();
        }
    }

    $nifDemandes = array();
    $nifEnCours = array();
    $formulaireActifs = array();
    $nonPayes = array();
    $nifDispo = array();
    $bankPayes = array();
    $termineEnvoye = array();

    foreach ($formulaire as $f) {
        $isTermine = !empty($f['is_termine']);
        $isPaye = !empty($f['is_paye']);
        $isBank = !empty($f['is_bank_paye']);
        if ($isTermine) {
            $termineEnvoye[] = $f;
            continue;
        }
        $formulaireActifs[] = $f;
        if (!$isPaye && !$isBank) {
            $nonPayes[] = $f;
        }
        if ($isBank) {
            $bankPayes[] = $f;
        }
    }

    foreach ($nifRows as $n) {
        $detail = null;
        if (class_exists('PfNifStore', false) && method_exists('PfNifStore', 'adminDetail')) {
            try {
                $detail = PfNifStore::adminDetail((string) ($n['code'] ?? ''));
            } catch (Throwable $e) {
                $detail = null;
            }
        }
        $rowOut = is_array($detail) ? $detail : $n;
        $hasNif = is_array($detail)
            ? (trim((string) ($detail['nif_value'] ?? '')) !== '')
            : (trim((string) ($n['nif_value'] ?? '')) !== '');
        $isNifCours = is_array($detail) && !empty($detail['is_nif_en_cours']);
        if ($isNifCours) {
            $nifEnCours[] = $rowOut;
            continue;
        }
        if (!$hasNif) {
            $nifDemandes[] = $rowOut;
        }
        if ($hasNif) {
            $nifDispo[] = $rowOut;
        }
    }

    return array(
        'success' => true,
        'counts' => array(
            'nif' => count($nifDemandes),
            'formulaire' => count($formulaireActifs),
            'paye' => count($nifEnCours),
            'non_paye' => count($nonPayes),
            'nif_dispo' => count($nifDispo),
            'bank' => count($bankPayes),
            'termine_paye' => count($termineEnvoye),
        ),
        'nif' => $nifDemandes,
        'formulaire' => $formulaireActifs,
        'paye' => $nifEnCours,
        'non_paye' => $nonPayes,
        'nif_dispo' => $nifDispo,
        'bank' => $bankPayes,
        'termine_paye' => $termineEnvoye,
    );
}

function pf_sub_pp_json_row(array $row): array
{
    return array(
        'code' => (string) ($row['code'] ?? ''),
        'type' => (string) ($row['type'] ?? ''),
        'nom' => (string) ($row['nom'] ?? ''),
        'postnom' => (string) ($row['postnom'] ?? ''),
        'prenom' => (string) ($row['prenom'] ?? ''),
        'nom_complet' => (string) ($row['nom_complet'] ?? ''),
        'email' => (string) ($row['email'] ?? ''),
        'telephone' => (string) ($row['telephone'] ?? ''),
        'status' => (string) ($row['status'] ?? ''),
        'nif_value' => (string) ($row['nif_value'] ?? ''),
        'plan' => (string) ($row['plan'] ?? ''),
        'plan_label' => (string) ($row['plan_label'] ?? ''),
        'created_at' => (string) ($row['created_at'] ?? ''),
        'is_termine' => !empty($row['is_termine']),
        'is_paye' => !empty($row['is_paye']),
        'is_bank_paye' => !empty($row['is_bank_paye']),
        'is_nif_en_cours' => !empty($row['is_nif_en_cours']),
    );
}

function pf_sub_pp_boot(array $stats): array
{
    $out = array('success' => !empty($stats['success']), 'counts' => $stats['counts'] ?? array());
    foreach (array('nif', 'formulaire', 'paye', 'non_paye', 'nif_dispo', 'bank', 'termine_paye') as $k) {
        $rows = isset($stats[$k]) && is_array($stats[$k]) ? $stats[$k] : array();
        $out[$k] = array();
        foreach ($rows as $row) {
            if (is_array($row)) {
                $out[$k][] = pf_sub_pp_json_row($row);
            }
        }
    }
    return $out;
}

function pf_sub_pp_norm_code($raw): string
{
    $s = strtoupper(trim((string) $raw));
    $s = preg_replace('/\s+/', '', $s) ?? $s;
    $s = preg_replace('/[^A-Z0-9\-]/', '', $s) ?? $s;
    if (preg_match('/^(PB|PP|PS)(\d{3})(\d{3})$/', $s, $m)) {
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
    if (preg_match('/^(PB|PP|PS)-?(\d{3})-?(\d{3})$/', $s, $m)) {
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
    if (preg_match('/^N(\d{3})(\d{3})$/', $s, $m)) {
        return 'N-' . $m[1] . '-' . $m[2];
    }
    if (preg_match('/^N-?(\d{3})-?(\d{3})$/', $s, $m)) {
        return 'N-' . $m[1] . '-' . $m[2];
    }
    return $s;
}

function pf_sub_pp_load_stores(): void
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    if (is_file($root . '/includes/PfNifStore.php')) {
        require_once $root . '/includes/PfNifStore.php';
    }
    if (is_file($root . '/includes/PfPasseportForms.php')) {
        require_once $root . '/includes/PfPasseportForms.php';
    }
}

function pf_sub_pp_clean_row($row)
{
    if (!is_array($row)) {
        return null;
    }
    unset($row['_pdf_path'], $row['_piece_path'], $row['_preuve_path'], $row['_notif_path'], $row['_application_path'], $row['_photo_path']);
    return $row;
}

function pf_sub_pp_lookup(string $code): array
{
    pf_sub_pp_load_stores();
    $code = pf_sub_pp_norm_code($code);
    $isNif = (bool) preg_match('/^N-\d{3}-\d{3}$/', $code);
    $isPp = (bool) preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code);
    if (!$isNif && !$isPp) {
        return array('success' => false, 'found' => false, 'message' => 'Code invalide.');
    }
    $type = $isPp ? 'passeport' : 'nif';
    $row = null;
    try {
        if ($type === 'nif' && class_exists('PfNifStore', false)) {
            $row = PfNifStore::adminDetail($code);
        } elseif ($type === 'passeport' && class_exists('PfPasseportForms', false)) {
            $row = PfPasseportForms::adminDetail($code);
        }
    } catch (Throwable $e) {
        $row = null;
    }
    $row = pf_sub_pp_clean_row($row);
    return array(
        'success' => true,
        'found' => is_array($row),
        'type' => $type,
        'code' => $code,
        'row' => $row,
        'message' => is_array($row) ? 'Dossier trouvé.' : 'Dossier introuvable.',
    );
}

function pf_sub_pp_json($out): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $flags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    echo json_encode($out, $flags);
    exit;
}

function pf_sub_pp_handle_ajax(): void
{
    if (!isset($_POST['ajax']) && !isset($_GET['ajax'])) {
        return;
    }
    $ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
    pf_sub_pp_load_stores();

    if ($ajax === 'passeport_nif_file') {
        $code = pf_sub_pp_norm_code($_GET['code'] ?? ($_POST['code'] ?? ''));
        $kind = strtolower(trim((string) ($_GET['kind'] ?? ($_POST['kind'] ?? ''))));
        $isNif = (bool) preg_match('/^N-\d{3}-\d{3}$/', $code);
        $isPp = (bool) preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code);
        if ($isPp && class_exists('PfPasseportForms', false) && method_exists('PfPasseportForms', 'resolveFile')) {
            if (!in_array($kind, array('pdf', 'preuve', 'application', 'application_code'), true)) {
                http_response_code(400);
                echo 'Fichier invalide.';
                exit;
            }
            $file = PfPasseportForms::resolveFile($code, $kind);
        } elseif ($isNif && class_exists('PfNifStore', false) && method_exists('PfNifStore', 'resolveFile')) {
            if (!in_array($kind, array('pdf', 'piece', 'preuve', 'notif', 'notification', 'photo'), true)) {
                http_response_code(400);
                echo 'Fichier invalide.';
                exit;
            }
            $file = PfNifStore::resolveFile($code, $kind);
        } else {
            $file = null;
        }
        if (!$file || empty($file['path']) || !is_file($file['path'])) {
            http_response_code(404);
            echo 'Fichier introuvable.';
            exit;
        }
        header('Content-Type: ' . (string) ($file['mime'] ?? 'application/octet-stream'));
        $disp = $kind === 'photo' ? 'inline' : 'attachment';
        header('Content-Disposition: ' . $disp . '; filename="' . (string) ($file['filename'] ?? 'fichier') . '"');
        header('Content-Length: ' . (string) filesize($file['path']));
        header('Cache-Control: no-store');
        readfile($file['path']);
        exit;
    }

    if ($ajax === 'passeport_lookup') {
        pf_sub_pp_json(pf_sub_pp_lookup((string) ($_POST['code'] ?? $_GET['code'] ?? '')));
    }

    if ($ajax === 'passeport_nif_flag') {
        $code = pf_sub_pp_norm_code($_POST['code'] ?? '');
        $flag = strtolower(trim((string) ($_POST['flag'] ?? '')));
        $on = !empty($_POST['on']) && (string) $_POST['on'] !== '0';
        $isNif = (bool) preg_match('/^N-\d{3}-\d{3}$/', $code);
        $isPp = (bool) preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code);
        try {
            $detail = null;
            if ($isPp && class_exists('PfPasseportForms', false)) {
                if ($flag === 'bank' && $on) {
                    pf_sub_pp_json(array('success' => false, 'message' => '« Payé à la banque » se coche après l’envoi BCDC.'));
                }
                if ($flag === 'status') {
                    $detail = PfPasseportForms::updateAdminFlags($code, $on, null, null);
                } elseif ($flag === 'paiement') {
                    $detail = PfPasseportForms::updateAdminFlags($code, null, $on, null);
                } elseif ($flag === 'bank') {
                    $detail = PfPasseportForms::updateAdminFlags($code, null, null, $on);
                }
            } elseif ($isNif && class_exists('PfNifStore', false)) {
                if ($flag === 'status') {
                    $detail = PfNifStore::updateAdminFlags($code, $on, null, null, null);
                } elseif ($flag === 'paiement') {
                    $detail = PfNifStore::updateAdminFlags($code, null, $on, null, null);
                } elseif ($flag === 'bank') {
                    $detail = PfNifStore::updateAdminFlags($code, null, null, $on, null);
                } elseif ($flag === 'nif_cours') {
                    $detail = PfNifStore::updateAdminFlags($code, null, null, null, $on);
                }
            }
            if (!$detail) {
                pf_sub_pp_json(array('success' => false, 'message' => 'Dossier introuvable.'));
            }
            pf_sub_pp_json(array('success' => true, 'message' => 'Mis à jour.', 'row' => pf_sub_pp_clean_row($detail)));
        } catch (Throwable $e) {
            pf_sub_pp_json(array('success' => false, 'message' => $e->getMessage()));
        }
    }

    if ($ajax === 'passeport_save_ki') {
        $code = pf_sub_pp_norm_code($_POST['code'] ?? '');
        $codeKi = trim((string) ($_POST['code_ki'] ?? ''));
        if (!preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code) || $codeKi === '' || !class_exists('PfPasseportForms', false)) {
            pf_sub_pp_json(array('success' => false, 'message' => 'Code KI requis.'));
        }
        try {
            $detail = PfPasseportForms::saveCodeKi($code, $codeKi);
            pf_sub_pp_json(array('success' => true, 'message' => 'Code KI enregistré.', 'row' => pf_sub_pp_clean_row($detail)));
        } catch (Throwable $e) {
            pf_sub_pp_json(array('success' => false, 'message' => $e->getMessage()));
        }
    }

    if ($ajax === 'passeport_nif_assign') {
        $code = pf_sub_pp_norm_code($_POST['code'] ?? '');
        $nifVal = trim(preg_replace('/\s+/', '', (string) ($_POST['nif'] ?? '')) ?? '');
        if (!preg_match('/^N-\d{3}-\d{3}$/', $code) || !class_exists('PfNifStore', false)) {
            pf_sub_pp_json(array('success' => false, 'message' => 'Code NIF invalide.'));
        }
        if (!preg_match('/^[A-Z][0-9]{7}[A-Z]$/', $nifVal)) {
            pf_sub_pp_json(array('success' => false, 'message' => 'Format NIF invalide (ex. H2653536R).'));
        }
        try {
            $detail = PfNifStore::assignNif($code, $nifVal);
            pf_sub_pp_json(array('success' => true, 'message' => 'NIF publié.', 'row' => pf_sub_pp_clean_row($detail)));
        } catch (Throwable $e) {
            pf_sub_pp_json(array('success' => false, 'message' => $e->getMessage()));
        }
    }

    if ($ajax === 'passeport_bcdc_list') {
        $rows = array();
        if (class_exists('PfPasseportForms', false) && method_exists('PfPasseportForms', 'listRecent')) {
            try {
                foreach (PfPasseportForms::listRecent(400) as $row) {
                    if (!is_array($row) || empty($row['is_paye'])) {
                        continue;
                    }
                    $code = strtoupper(trim((string) ($row['code'] ?? '')));
                    if (!preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code)) {
                        continue;
                    }
                    $nom = trim((string) ($row['nom_complet'] ?? ''));
                    if ($nom === '' || $nom === '—') {
                        $nom = trim((string) ($row['prenom'] ?? '') . ' ' . (string) ($row['nom'] ?? '') . ' ' . (string) ($row['postnom'] ?? ''));
                        $nom = trim((string) preg_replace('/\s+/', ' ', $nom));
                    }
                    $rows[] = array(
                        'code' => $code,
                        'nom_complet' => $nom !== '' ? $nom : '—',
                        'bcdc_sent' => !empty($row['bcdc_sent']),
                        'bcdc_sent_by' => trim((string) ($row['bcdc_sent_by'] ?? '')),
                        'bcdc_sent_at' => trim((string) ($row['bcdc_sent_at'] ?? '')),
                        'code_ki' => trim((string) ($row['code_ki'] ?? '')),
                    );
                }
            } catch (Throwable $e) {
                pf_sub_pp_json(array('success' => false, 'message' => $e->getMessage()));
            }
        }
        usort($rows, function ($a, $b) {
            return strcmp((string) ($a['code'] ?? ''), (string) ($b['code'] ?? ''));
        });
        pf_sub_pp_json(array('success' => true, 'count' => count($rows), 'rows' => $rows));
    }

    if ($ajax === 'passeport_bcdc_send') {
        $code = pf_sub_pp_norm_code($_POST['code'] ?? '');
        $bankCode = trim((string) ($_POST['bank_code'] ?? ''));
        $codeKi = trim((string) ($_POST['code_ki'] ?? ''));
        $faitA = trim((string) ($_POST['fait_a'] ?? ''));
        $dateRaw = trim((string) ($_POST['date'] ?? ''));
        if (!preg_match('/^(PB|PP|PS)-\d{3}-\d{3}$/', $code)) {
            pf_sub_pp_json(array('success' => false, 'message' => 'Code dossier invalide (PB/PP/PS-XXX-XXX).'));
        }
        if ($bankCode === '' || $codeKi === '' || $faitA === '' || $dateRaw === '') {
            pf_sub_pp_json(array('success' => false, 'message' => 'Complétez Code, Code KI, Fait à et Date.'));
        }
        $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
        if (is_file($root . '/includes/PfEquityBcdcAttestation.php')) {
            require_once $root . '/includes/PfEquityBcdcAttestation.php';
        }
        if (!class_exists('PfPasseportForms', false) || !class_exists('PfEquityBcdcAttestation', false)) {
            pf_sub_pp_json(array('success' => false, 'message' => 'Module attestation indisponible.'));
        }
        try {
            @set_time_limit(120);
            $detail = PfPasseportForms::adminDetail($code);
            if (!$detail) {
                pf_sub_pp_json(array('success' => false, 'message' => 'Dossier introuvable.'));
            }
            if (empty($detail['is_paye'])) {
                pf_sub_pp_json(array('success' => false, 'message' => 'Ce dossier n’est pas marqué payé.'));
            }
            if (!empty($detail['bcdc_sent'])) {
                $by = trim((string) ($detail['bcdc_sent_by'] ?? 'un administrateur'));
                pf_sub_pp_json(array(
                    'success' => false,
                    'message' => 'Ce dossier est déjà traité. La preuve de paiement a déjà été envoyée par ' . ($by !== '' ? $by : 'un administrateur') . '.',
                    'bcdc_sent' => true,
                    'bcdc_sent_by' => $by,
                ));
            }
            $savedKi = strtoupper(trim((string) ($detail['code_ki'] ?? '')));
            $savedKi = preg_replace('/\s+/', '', $savedKi) ?? $savedKi;
            if ($savedKi !== '') {
                $codeKi = $savedKi;
            }
            $nom = trim((string) ($detail['nom_complet'] ?? ''));
            if ($nom === '' || $nom === '—') {
                $nom = trim((string) ($detail['prenom'] ?? '') . ' ' . (string) ($detail['nom'] ?? '') . ' ' . (string) ($detail['postnom'] ?? ''));
                $nom = trim((string) preg_replace('/\s+/', ' ', $nom));
            }
            $email = trim((string) ($detail['email'] ?? ''));
            $agentName = trim((string) ($_SESSION['pf_admin_name'] ?? 'Administrateur'));
            if ($agentName === '') {
                $agentName = 'Administrateur';
            }
            $result = PfEquityBcdcAttestation::generateAndSend(array(
                'dossier' => $code,
                'nom_complet' => $nom,
                'email' => $email,
                'bank_code' => $bankCode,
                'code_ki' => $codeKi,
                'fait_a' => $faitA,
                'date' => $dateRaw,
            ));
            PfPasseportForms::markBcdcSent($code, $agentName, array(
                'agent_id' => (string) ($_SESSION['pf_admin_user_id'] ?? ''),
                'bank_code' => $bankCode,
                'code_ki' => $codeKi,
                'fait_a' => $faitA,
                'date' => $dateRaw,
            ));
            pf_sub_pp_json(array(
                'success' => true,
                'message' => (string) ($result['message'] ?? 'Envoyé.'),
                'filename' => (string) ($result['filename'] ?? ''),
                'mail_sent' => !empty($result['mail_sent']),
                'email' => $email,
                'agent' => $agentName,
                'bcdc_sent' => true,
                'bcdc_sent_by' => $agentName,
                'bank_auto' => true,
            ));
        } catch (Throwable $e) {
            pf_sub_pp_json(array('success' => false, 'message' => $e->getMessage()));
        }
    }
}
