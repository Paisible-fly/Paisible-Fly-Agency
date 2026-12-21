<?php
/**
 * Traitement soumission Passeport Basic (mails + PDF).
 * @return array{success:bool,code?:string,message:string,pdf_url?:string,declared_paid?:bool}
 */
function pf_passeport_basic_handle_submit(array $post, ?array $files = null): array
{
    require_once __DIR__ . '/PfMail.php';
    require_once __DIR__ . '/PfPasseportBasicStore.php';
    require_once __DIR__ . '/PfPasseportBasicPdf.php';
    $files = is_array($files) ? $files : (isset($_FILES) && is_array($_FILES) ? $_FILES : []);

    $raw = static function (string $key) use ($post): string {
        return trim((string) ($post[$key] ?? ''));
    };
    $f = static function (string $key) use ($raw): string {
        return htmlspecialchars($raw($key), ENT_QUOTES, 'UTF-8');
    };

    $required = [
        'email', 'doc-type', 'request-type', 'has-passport', 'nif', 'localisation', 'deja-paye',
        'nom', 'post-nom', 'prenom', 'sexe', 'etat-civil', 'date-naissance', 'lieu-naissance',
        'nationalite-actuelle', 'nationalite-origine', 'pays-naissance', 'profession', 'groupe-ethique',
        'couleur-yeux', 'taille', 'signe-particulier',
        'pays-origine', 'province', 'territoire', 'secteur',
        'pere-nom', 'pere-postnom', 'pere-prenom', 'mere-nom', 'mere-postnom', 'mere-prenom',
        'telephone', 'pays-residence', 'adresse-residence',
    ];
    if ($raw('has-passport') === 'oui') {
        $required[] = 'passport-number';
    }
    foreach ($required as $k) {
        if ($raw($k) === '') {
            return ['success' => false, 'message' => 'Tous les champs sont obligatoires. Champ manquant : ' . $k];
        }
    }

    $emailRaw = $raw('email');
    if ($emailRaw === '' || !filter_var($emailRaw, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Adresse e-mail invalide.'];
    }

    require_once __DIR__ . '/PfNifStore.php';
    $nifCheck = PfNifStore::normalizeNifValue($raw('nif'));
    $emailPair = PfNifStore::validateNifEmailPair($nifCheck, $emailRaw);
    if (empty($emailPair['ok'])) {
        return [
            'success' => false,
            'message' => (string) ($emailPair['message'] ?? 'NIF et e-mail non reconnus.'),
        ];
    }

    $nom = $f('nom');
    $postNom = $f('post-nom');
    $prenom = $f('prenom');
    $email = $f('email');
    try {
        require_once __DIR__ . '/pf-dial-widget.php';
        $telephonePlain = pf_dial_normalize($post, 'telephone');
    } catch (RuntimeException $e) {
        return ['success' => false, 'message' => $e->getMessage()];
    }
    $telephone = $telephonePlain;
    $nif = $f('nif');
    $requestType = $f('request-type');
    $docType = $f('doc-type');
    $hasPassport = $f('has-passport');
    $passNum = $f('passport-number');
    $localisation = $f('localisation');
    $dejaPaye = strtolower($raw('deja-paye'));
    $isPaid = ($dejaPaye === 'oui');
    $proofFile = (isset($files['preuve_paiement']) && is_array($files['preuve_paiement']))
        ? $files['preuve_paiement']
        : null;
    if ($isPaid) {
        $proofOk = is_array($proofFile)
            && (int) ($proofFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_uploaded_file((string) ($proofFile['tmp_name'] ?? ''));
        if (!$proofOk) {
            return [
                'success' => false,
                'message' => 'Vous avez indiqué avoir déjà payé : veuillez joindre la preuve de paiement (JPG, PNG, WEBP ou PDF) avant de soumettre.',
            ];
        }
    }

    $keys = [
        'localisation', 'deja-paye', 'email', 'doc-type', 'request-type', 'has-passport', 'passport-number', 'nif',
        'nom', 'post-nom', 'prenom', 'sexe', 'etat-civil', 'date-naissance', 'lieu-naissance',
        'nationalite-actuelle', 'nationalite-origine', 'pays-naissance', 'profession', 'groupe-ethique',
        'couleur-yeux', 'taille', 'signe-particulier',
        'pays-origine', 'province', 'territoire', 'secteur',
        'pere-nom', 'pere-postnom', 'pere-prenom', 'mere-nom', 'mere-postnom', 'mere-prenom',
        'contact-email', 'telephone', 'pays-residence', 'adresse-residence',
    ];
    $payloadAll = [];
    foreach ($keys as $k) {
        $payloadAll[$k] = ($k === 'telephone') ? $telephonePlain : $raw($k);
    }
    if (($payloadAll['contact-email'] ?? '') === '') {
        $payloadAll['contact-email'] = $emailRaw;
    }

    $dossierCode = PfPasseportBasicStore::generateCode();
    $codeHtml = htmlspecialchars($dossierCode, ENT_QUOTES, 'UTF-8');
    $price = PfPasseportBasicStore::priceFor('basic', $raw('localisation'));
    $payloadAll['prix_service'] = $price;
    $followUrl = PfPasseportBasicStore::followUrl($dossierCode);

    $pdfPath = PfPasseportBasicPdf::generate($payloadAll, $dossierCode);
    if ($pdfPath === '' || !is_file($pdfPath) || filesize($pdfPath) < 50) {
        return ['success' => false, 'message' => 'Impossible de generer le PDF. Reessayez dans un instant.'];
    }
    /* 2e PDF Application_code — stocké admin uniquement (pas d’envoi à la soumission) */
    try {
        if (!class_exists('PfPasseportApplicationPdf', false)) {
            require_once __DIR__ . '/PfPasseportApplicationPdf.php';
        }
        $appPath = PfPasseportApplicationPdf::generateDraft($payloadAll, $dossierCode);
        if ($appPath !== '' && is_file($appPath)) {
            $payloadAll['application_pdf_path'] = $appPath;
        }
    } catch (Throwable $appEx) {
        /* Ne bloque pas la soumission si le modèle Application manque */
        $payloadAll['application_pdf_error'] = $appEx->getMessage();
    }
    PfPasseportBasicStore::insert($dossierCode, $payloadAll, $pdfPath);
    if (is_file(__DIR__ . '/PfSmsBlocContacts.php')) {
        require_once __DIR__ . '/PfSmsBlocContacts.php';
        if (class_exists('PfSmsBlocContacts', false)) {
            $nomSms = trim(implode(' ', array_filter([
                (string) ($payloadAll['prenom'] ?? ''),
                (string) ($payloadAll['nom'] ?? ''),
                (string) ($payloadAll['postnom'] ?? ''),
            ])));
            PfSmsBlocContacts::captureContact($nomSms, $telephone, $dossierCode, 'Passeport Basic');
        }
    }

    $proofPath = '';
    if ($isPaid && is_array($proofFile)) {
        try {
            $proofPath = PfPasseportBasicStore::savePaymentProof($dossierCode, $proofFile);
            $payloadAll['preuve_paiement_path'] = $proofPath;
        } catch (Throwable $proofErr) {
            return [
                'success' => false,
                'message' => 'Preuve de paiement refusée : ' . $proofErr->getMessage(),
            ];
        }
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    if (!isset($_SESSION['pb_pdf_codes']) || !is_array($_SESSION['pb_pdf_codes'])) {
        $_SESSION['pb_pdf_codes'] = [];
    }
    $_SESSION['pb_pdf_codes'][$dossierCode] = $pdfPath;

    $row = static function (string $label, string $value): string {
        if ($value === '') {
            return '';
        }
        return '<tr><td style="padding:8px 12px;font-weight:600;color:#64748b;width:42%;border-bottom:1px solid #e2e8f0;background:#f8fafc;">'
            . $label . '</td><td style="padding:8px 12px;color:#0d1b3e;border-bottom:1px solid #e2e8f0;">'
            . $value . '</td></tr>';
    };

    $agencyRows = '';
    $labels = [
        'localisation' => 'Ville / localisation',
        'deja-paye' => 'Deja paye',
        'email' => 'E-mail',
        'doc-type' => 'Type de document',
        'request-type' => 'Type de demande',
        'has-passport' => 'Passeport existant',
        'passport-number' => 'N passeport precedent',
        'nif' => 'NIF',
        'nom' => 'Nom',
        'post-nom' => 'Post-nom',
        'prenom' => 'Prenom',
        'sexe' => 'Sexe',
        'etat-civil' => 'Etat civil',
        'date-naissance' => 'Date de naissance',
        'lieu-naissance' => 'Lieu de naissance',
        'nationalite-actuelle' => 'Nationalite actuelle',
        'nationalite-origine' => "Nationalite d'origine",
        'pays-naissance' => 'Pays de naissance',
        'profession' => 'Profession',
        'groupe-ethique' => 'Groupe ethnique',
        'couleur-yeux' => 'Couleur des yeux',
        'taille' => 'Taille (cm)',
        'signe-particulier' => 'Signe particulier',
        'pays-origine' => "Pays d'origine",
        'province' => 'Province',
        'territoire' => 'Territoire',
        'secteur' => 'Secteur',
        'pere-nom' => 'Pere — nom',
        'pere-postnom' => 'Pere — post-nom',
        'pere-prenom' => 'Pere — prenom',
        'mere-nom' => 'Mere — nom',
        'mere-postnom' => 'Mere — post-nom',
        'mere-prenom' => 'Mere — prenom',
        'telephone' => 'Telephone',
        'pays-residence' => 'Pays de residence',
        'adresse-residence' => 'Adresse',
    ];
    foreach ($labels as $k => $lab) {
        $agencyRows .= $row($lab, $k === 'telephone' ? htmlspecialchars($telephonePlain, ENT_QUOTES, 'UTF-8') : $f($k));
    }

    $agencyBody = '<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;background:#f1f5f9;padding:24px;">'
        . '<div style="max-width:680px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden;">'
        . '<div style="background:#0d1b3e;color:#fff;padding:22px 26px;">'
        . '<div style="font-size:11px;opacity:.7;letter-spacing:1px;text-transform:uppercase;">Paisible Fly - Agency</div>'
        . '<div style="font-size:20px;font-weight:800;margin-top:4px;">Nouvelle demande Passeport Basic</div>'
        . '<div style="margin-top:12px;display:inline-block;background:#f7d618;color:#0d1b3e;font-weight:800;padding:8px 12px;border-radius:8px;">'
        . $codeHtml . '</div></div>'
        . '<div style="padding:20px 26px;"><p style="color:#334155;font-size:14px;line-height:1.6;">'
        . 'Une nouvelle demande a ete soumise. Voici toutes les informations renseignees par le client.</p>'
        . '<table style="width:100%;border-collapse:collapse;font-size:13px;">' . $agencyRows . '</table></div>'
        . '<div style="background:#0d1b3e;color:rgba(255,255,255,.55);padding:12px 26px;font-size:11px;">infos@paisiblefly.com</div>'
        . '</div></body></html>';

    $mailAgencyOk = false;
    $mailClientOk = false;
    try {
        PfMail::sendHtml(
            PfMail::agencyInbox(),
            'Paisible Fly - Agency',
            'Nouvelle demande Passeport - Basic',
            $agencyBody
        );
        $mailAgencyOk = true;
    } catch (Throwable $agencyMailErr) {
        /* non bloquant */
    }

    $btn = static function (string $href, string $label, string $bg): string {
        return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;margin:6px 6px 6px 0;background:'
            . $bg . ';color:#fff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 18px;border-radius:10px;">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
    };

    if ($isPaid) {
        $buttons = $btn(PfPasseportBasicStore::ACCOUNT_URL, 'Suivre votre dossier (creer un compte)', '#0d1b3e');
        $payNote = ($proofPath !== '')
            ? 'Nous avons bien recu votre preuve de paiement jointe au formulaire. Notre equipe la verifiera rapidement.'
            : 'Vous avez indique avoir deja regle les frais.';
    } else {
        $buttons = $btn(PfPasseportBasicStore::RDV_URL, 'Prendre rendez-vous', 'linear-gradient(135deg,#007fff,#005fcc)')
            . $btn(PfPasseportBasicStore::PAY_URL, 'Payer en distance', 'linear-gradient(135deg,#ce1021,#a80019)')
            . $btn(PfPasseportBasicStore::ACCOUNT_URL, 'Suivre votre dossier', '#0d1b3e');
        $payNote = 'Votre dossier ne sera considere que si les frais de service (' . htmlspecialchars($price, ENT_QUOTES, 'UTF-8')
            . ') ont ete regles. A defaut, la demande sera rejetee automatiquement dans le systeme.';
    }

    $clientBody = '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#eef4ff;font-family:Arial,sans-serif;">'
        . '<div style="max-width:640px;margin:28px auto;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 8px 30px rgba(15,40,80,.12);">'
        . '<div style="background:#0d1b3e;padding:28px 30px;color:#fff;">'
        . '<div style="font-size:11px;opacity:.65;letter-spacing:1.5px;text-transform:uppercase;">Paisible Fly - Agency</div>'
        . '<div style="font-size:22px;font-weight:800;margin-top:6px;"><span style="color:#f7d618;">PASSEPORT</span> BASIC</div>'
        . '<div style="margin-top:14px;display:inline-block;background:#f7d618;color:#0d1b3e;font-weight:800;padding:10px 14px;border-radius:10px;letter-spacing:1px;">'
        . 'Dossier ' . $codeHtml . '</div></div>'
        . '<div style="padding:28px 30px;color:#334155;font-size:14px;line-height:1.7;">'
        . '<p style="font-size:16px;font-weight:700;color:#0d1b3e;margin:0 0 14px;">Cher(e) ' . $nom . ' ' . $prenom . ',</p>'
        . '<p>Nous avons bien recu votre formulaire de demande de <strong>passeport Basic</strong>.</p>'
        . '<p>' . $payNote . '</p>'
        . '<p>Vous pouvez suivre votre dossier en scannant le <strong>code QR</strong> present sur le PDF joint, '
        . 'ou en utilisant le bouton ci-dessous.</p>'
        . '<div style="background:#fff8e1;border-left:4px solid #f7d618;padding:12px 14px;border-radius:0 10px 10px 0;margin:16px 0;color:#7c5e00;font-size:13px;">'
        . 'Votre formulaire PDF est joint a cet e-mail. <strong>Veuillez l\'imprimer</strong> et le conserver precieusement.</div>'
        . '<div style="text-align:center;margin:22px 0 8px;">' . $buttons . '</div>'
        . '<p style="font-size:12px;color:#64748b;text-align:center;margin-top:18px;">Lien de suivi : '
        . '<a href="' . htmlspecialchars($followUrl, ENT_QUOTES, 'UTF-8') . '" style="color:#007fff;">' . htmlspecialchars($followUrl, ENT_QUOTES, 'UTF-8') . '</a></p>'
        . '</div>'
        . '<div style="background:#0d1b3e;color:rgba(255,255,255,.55);padding:14px;text-align:center;font-size:11px;">+243 84 444 4486 · www.paisiblefly.com</div>'
        . '</div></body></html>';

    $pdfBin = (string) file_get_contents($pdfPath);
    if ($pdfBin === '') {
        $pdfBin = null;
    }
    try {
        PfMail::sendHtml(
            $emailRaw,
            trim($raw('nom') . ' ' . $raw('prenom')),
            'Demande Passeport - Basic',
            $clientBody,
            [],
            $pdfBin,
            'Formulaire-Passeport-Basic-' . $dossierCode . '.pdf',
            'application/pdf'
        );
        $mailClientOk = true;
    } catch (Throwable $clientMailErr) {
        /* non bloquant : le client peut telecharger via le bouton */
    }

    try {
        $waNom = trim(implode(' ', array_filter([$raw('prenom'), $raw('nom'), $raw('post-nom')])));
        $waFile = __DIR__ . '/PfPasseportWaNotice.php';
        if (is_file($waFile)) {
            require_once $waFile;
            if (class_exists('PfPasseportWaNotice', false)) {
                PfPasseportWaNotice::notify($telephonePlain, $waNom, 'Basic', $price, $nifCheck, $dossierCode);
            }
        }
    } catch (Throwable $waEx) {
    }

    return [
        'success' => true,
        'code' => $dossierCode,
        'message' => 'Demande envoyee avec succes.',
        'pdf_url' => '/passeport-basic.php?from=iframe&download_pdf=' . rawurlencode($dossierCode),
        'declared_paid' => $isPaid,
        'price' => $price,
        'follow_url' => $followUrl,
        'mail_agency' => $mailAgencyOk,
        'mail_client' => $mailClientOk,
        'pdf_attached' => ($pdfBin !== null && $pdfBin !== ''),
    ];
}
