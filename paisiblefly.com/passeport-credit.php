<?php
$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');
$pfWorkEmbed = (isset($_GET['embed']) && (string) $_GET['embed'] === 'work')
    || (isset($_POST['embed']) && (string) $_POST['embed'] === 'work');
$formAction = '/passeport-credit.php'
    . ($pfInIframe ? '?from=iframe' : '')
    . ($pfWorkEmbed ? ($pfInIframe ? '&embed=work' : '?embed=work') : '');
$pfCreditAgent = strtoupper(trim((string) ($_POST['agent_code'] ?? $_GET['agent'] ?? '')));
$pfCreditAgent = preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfCreditAgent) ? $pfCreditAgent : '';

require_once __DIR__ . '/includes/PfPasseportCreditStore.php';
require_once __DIR__ . '/includes/PfPasseportCreditPdf.php';

if (isset($_GET['ajax']) && (string) $_GET['ajax'] === 'check_nif') {
    header('Content-Type: application/json; charset=UTF-8');
    $nifFile = __DIR__ . '/includes/PfNifStore.php';
    if (!is_file($nifFile)) {
        echo json_encode(['ok' => false, 'exists' => false, 'match' => false, 'message' => 'Vérification NIF indisponible.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once $nifFile;
    $res = PfNifStore::validateNifEmailPair((string) ($_GET['nif'] ?? ''), (string) ($_GET['email'] ?? ''));
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

if (isset($_GET['download_pdf'])) {
    $code = strtoupper(trim((string) $_GET['download_pdf']));
    $path = PfPasseportCreditStore::pdfPath($code);
    if (!preg_match('/^PC-\d{3}-\d{3}$/', $code) || !is_file($path)) {
        http_response_code(404);
        echo 'PDF indisponible.';
        exit;
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Formulaire-Passeport-a-credit-' . $code . '.pdf"');
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $confirm = strtolower(trim((string) ($_POST['confirm-email'] ?? '')));
    if ($email === '' || $email !== $confirm || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Les adresses e-mail ne correspondent pas.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $nifFile = __DIR__ . '/includes/PfNifStore.php';
    if (!is_file($nifFile)) {
        echo json_encode(['success' => false, 'message' => 'Vérification NIF indisponible.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once $nifFile;
    $nifCheck = PfNifStore::validateNifEmailPair((string) ($_POST['nif'] ?? ''), $email);
    if (empty($nifCheck['match'])) {
        echo json_encode(['success' => false, 'message' => (string) ($nifCheck['message'] ?? 'NIF non reconnu.')], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $data = [];
    foreach ($_POST as $key => $value) {
        if (is_string($key) && is_scalar($value)) {
            $data[$key] = trim((string) $value);
        }
    }
    $data['email'] = $email;
    require_once __DIR__ . '/includes/pf-dial-widget.php';
    try {
        $data['telephone'] = pf_dial_normalize($data, 'telephone');
    } catch (RuntimeException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $loc = (string) ($data['localisation'] ?? '');
    $price = PfPasseportCreditStore::priceFor('credit', $loc);
    $data['prix_service'] = $price;
    $code = PfPasseportCreditStore::nextCode();
    $pdfPath = PfPasseportCreditPdf::generate($data, $code);
    $piecePath = '';
    if (!empty($_FILES['preuve_paiement']['tmp_name']) && is_uploaded_file((string) $_FILES['preuve_paiement']['tmp_name'])) {
        $ext = strtolower(pathinfo((string) ($_FILES['preuve_paiement']['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
            $ext = 'bin';
        }
        $piecePath = PfPasseportCreditStore::dataDir() . '/pieces/' . $code . '.' . $ext;
        @move_uploaded_file((string) $_FILES['preuve_paiement']['tmp_name'], $piecePath);
    }
    PfPasseportCreditStore::save($code, $data, $pdfPath, $piecePath);
    $mailOk = PfPasseportCreditStore::mailDossier($code, $data, $pdfPath);
    try {
        $waNom = trim(implode(' ', array_filter([
            (string) ($data['prenom'] ?? ''),
            (string) ($data['nom'] ?? ''),
            (string) ($data['post-nom'] ?? $data['postnom'] ?? ''),
        ])));
        $waFile = __DIR__ . '/includes/PfPasseportWaNotice.php';
        if (is_file($waFile)) {
            require_once $waFile;
            if (class_exists('PfPasseportWaNotice', false)) {
                PfPasseportWaNotice::notify(
                    (string) ($data['telephone'] ?? ''),
                    $waNom,
                    'Crédit',
                    $price,
                    (string) ($data['nif'] ?? ''),
                    $code
                );
            }
        }
    } catch (Throwable $waEx) {
    }
    $pdfUrl = '/passeport-credit.php?download_pdf=' . rawurlencode($code);
    if ($pfInIframe) {
        $pdfUrl .= '&from=iframe';
    }
    if ($pfWorkEmbed) {
        $pdfUrl .= '&embed=work';
    }
    echo json_encode([
        'success' => true,
        'code' => $code,
        'pdf_url' => $pdfUrl,
        'mail_client' => $mailOk,
        'declared_paid' => strtolower((string) ($data['deja-paye'] ?? '')) === 'oui',
        'price' => $price,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Passeport A CREDIT - RDC</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="/assets/js/pf-passeport-thanks-loader.js"></script>
    <style>
        :root {
            --rdc-blue: #007FFF;
            --rdc-yellow: #F7D618;
            --rdc-red: #CE1021;
            --navy: #0D1B3E;
            --navy-light: #1A2D5A;
            --success: #28a745;
            --danger: #dc3545;
            --shadow: 0 8px 32px rgba(0,0,0,0.12);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Poppins', sans-serif;
            background: url('basic.jpg') center center / cover fixed;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 20px;
        }
        body.is-work-embed, html:has(body.is-work-embed) { background: transparent !important; background-image: none !important; }
        body.in-iframe {
            background-attachment: scroll;
            min-height: 0;
            padding: 12px 10px 28px;
        }
        /* Jamais de chrome site dans cette page (évite double menu) */
        body nav.navbar,
        body .navbar,
        body header.navbar,
        body #navbar,
        body .site-header,
        body .main-header,
        body .pf-site-chrome {
            display: none !important;
        }
        .form-container {
            width: 100%;
            max-width: 860px;
            background: #fff;
            border-radius: 20px;
            box-shadow: var(--shadow);
            overflow: hidden;
            margin: 20px 0;
            animation: slideUp 0.6s ease;
        }
        body.in-iframe .form-container { margin: 0 auto; }
        .form-container.is-thanks .progress-wrapper { display: none !important; }
        .form-container.is-thanks .form-body { padding: 28px 32px 36px; }
        .form-container.is-thanks .form-header { min-height: 140px; padding: 28px 36px 32px; }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(40px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .form-header {
            background: var(--navy);
            position: relative;
            padding: 36px 40px 40px;
            overflow: hidden;
            min-height: 170px;
        }
        .form-header::before {
            content: '';
            position: absolute;
            top: -60px; right: -60px;
            width: 320px; height: 320px;
            border-radius: 50%;
            border: 2px solid rgba(255,255,255,0.08);
            animation: pfPulseRing 4s ease-in-out infinite;
        }
        .form-header::after {
            content: '';
            position: absolute;
            top: -20px; right: 40px;
            width: 180px; height: 180px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(0,127,255,.18), transparent 70%);
            animation: pfFloat 6s ease-in-out infinite;
        }
        @keyframes pfPulseRing {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.08); opacity: .65; }
        }
        @keyframes pfFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(12px); }
        }
        .header-top {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 14px;
            position: relative;
            z-index: 2;
        }
        .header-brand { position: relative; z-index: 2; }
        .header-brand .org-name {
            font-size: 0.72rem; font-weight: 500;
            color: rgba(255,255,255,0.6);
            letter-spacing: 2px; text-transform: uppercase;
        }
        .header-brand h1 {
            font-size: 2.6rem; font-weight: 800;
            line-height: 1.05; letter-spacing: -0.5px;
        }
        .tricolor-bar {
            display: flex; height: 5px;
            border-radius: 3px; overflow: hidden;
            width: 200px; margin-top: 10px;
        }
        .tricolor-bar span:nth-child(1) { flex: 1; background: var(--rdc-blue); }
        .tricolor-bar span:nth-child(2) { flex: 1; background: var(--rdc-yellow); }
        .tricolor-bar span:nth-child(3) { flex: 1; background: var(--rdc-red); }
        .drc-flag-animated {
            width: 54px; height: auto;
            border-radius: 4px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.4);
            transform-origin: left center;
            animation: pfFlagWave 3.2s ease-in-out infinite;
        }
        @keyframes pfFlagWave {
            0%, 100% { transform: rotate(0deg) skewY(0deg); }
            25% { transform: rotate(1.8deg) skewY(.4deg); }
            75% { transform: rotate(-1.2deg) skewY(-.3deg); }
        }
        .header-brand h1 .word-passport {
            color: var(--rdc-yellow);
            display: block;
            animation: pfTitleIn .7s cubic-bezier(.2,.8,.2,1) both;
        }
        .header-brand h1 .word-basic {
            color: #fff;
            display: block;
            animation: pfTitleIn .7s cubic-bezier(.2,.8,.2,1) .12s both;
        }
        @keyframes pfTitleIn {
            from { opacity: 0; transform: translateY(14px); }
            to { opacity: 1; transform: none; }
        }
        .tricolor-bar span {
            transform-origin: left center;
            animation: pfBarGrow .8s ease both;
        }
        .tricolor-bar span:nth-child(2) { animation-delay: .1s; }
        .tricolor-bar span:nth-child(3) { animation-delay: .2s; }
        @keyframes pfBarGrow {
            from { transform: scaleX(0); }
            to { transform: scaleX(1); }
        }
        .step-bubble {
            transition: transform .35s cubic-bezier(.2,.8,.2,1), background .3s, border-color .3s, box-shadow .3s;
        }
        .step.active .step-bubble {
            box-shadow: 0 0 0 6px rgba(0,127,255,.18);
            animation: pfStepPop .45s cubic-bezier(.2,.8,.2,1);
        }
        @keyframes pfStepPop {
            0% { transform: scale(.85); }
            60% { transform: scale(1.18); }
            100% { transform: scale(1.12); }
        }
        .progress-fill {
            background: linear-gradient(90deg, var(--rdc-blue), var(--rdc-yellow), var(--rdc-red));
            background-size: 200% 100%;
            animation: pfProgressShine 2.8s linear infinite;
        }
        @keyframes pfProgressShine {
            0% { background-position: 0% 50%; }
            100% { background-position: 200% 50%; }
        }
        .form-step.active {
            animation: pfStepSlide .48s cubic-bezier(.2,.8,.2,1);
        }
        @keyframes pfStepSlide {
            from { opacity: 0; transform: translateX(28px); filter: blur(2px); }
            to { opacity: 1; transform: none; filter: none; }
        }
        .input-group input:focus,
        .input-group select:focus {
            transform: translateY(-1px);
        }
        .btn {
            transition: transform .2s ease, box-shadow .25s ease, filter .2s ease;
            position: relative;
            overflow: hidden;
        }
        .btn:hover { transform: translateY(-2px); }
        .btn:active { transform: scale(.97); }
        .btn::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(120deg, transparent 30%, rgba(255,255,255,.28) 50%, transparent 70%);
            transform: translateX(-120%);
            transition: transform .55s ease;
        }
        .btn:hover::after { transform: translateX(120%); }
        #thank-you-message.is-on {
            display: block;
            animation: pfSuccessIn .55s cubic-bezier(.2,.8,.2,1);
        }
        @keyframes pfSuccessIn {
            from { opacity: 0; transform: scale(.92) translateY(16px); }
            to { opacity: 1; transform: none; }
        }
        .ty-icon {
            animation: pfBounceIn .65s cubic-bezier(.68,-.55,.27,1.55);
        }
        @keyframes pfBounceIn {
            0% { transform: scale(0); opacity: 0; }
            60% { transform: scale(1.2); }
            100% { transform: scale(1); opacity: 1; }
        }
        .ty-ref-card {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, #f0f7ff, #fff8e1);
            border: 1.5px solid #007FFF;
            border-radius: 14px;
            padding: 16px 22px;
            margin-bottom: 22px;
            animation: pfRefGlow 2.4s ease-in-out infinite;
            max-width: 100%;
        }
        @keyframes pfRefGlow {
            0%, 100% { box-shadow: 0 0 0 0 rgba(0,127,255,.25); }
            50% { box-shadow: 0 0 0 10px rgba(0,127,255,0); }
        }
        .ty-ref-card .ty-ref-label {
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            color: #64748b;
        }
        #ty-ref {
            color: #0D1B3E;
            font-size: 1.45rem;
            font-weight: 800;
            letter-spacing: 2px;
            font-variant-numeric: tabular-nums;
        }
        #ty-ref.is-revealed {
            animation: pfCodeReveal .7s cubic-bezier(.2,.8,.2,1);
        }
        @keyframes pfCodeReveal {
            0% { opacity: 0; transform: scale(.8) translateY(8px); letter-spacing: 8px; }
            100% { opacity: 1; transform: none; letter-spacing: 2px; }
        }
        .ty-copy-btn {
            border: 0;
            background: #0D1B3E;
            color: #fff;
            font-size: .75rem;
            font-weight: 700;
            padding: 6px 12px;
            border-radius: 999px;
            cursor: pointer;
            font-family: inherit;
        }
        .ty-copy-btn.copied { background: var(--success); }
        .pf-confetti {
            pointer-events: none;
            position: absolute;
            inset: 0;
            overflow: hidden;
            z-index: 2;
        }
        .pf-confetti i {
            position: absolute;
            top: -12px;
            width: 8px;
            height: 12px;
            border-radius: 2px;
            opacity: .9;
            animation: pfConfettiFall linear forwards;
        }
        @keyframes pfConfettiFall {
            to { transform: translateY(110vh) rotate(720deg); opacity: 0; }
        }
        .shake-error {
            animation: pfShake .4s ease;
        }
        @keyframes pfShake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-6px); }
            75% { transform: translateX(6px); }
        }
        .progress-wrapper { padding: 24px 40px 0; background: #fff; }
        .progress-container { position: relative; }
        .progress-track {
            position: absolute;
            top: 20px; left: 20px;
            width: calc(100% - 40px); height: 4px;
            background: #e9ecef; border-radius: 2px; z-index: 1;
        }
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--rdc-blue), var(--rdc-yellow), var(--rdc-red));
            background-size: 200% 100%;
            border-radius: 2px; width: 0;
            transition: width 0.5s cubic-bezier(0.4, 0, 0.2, 1);
            animation: pfProgressShine 2.8s linear infinite;
        }
        .progress-bar {
            display: flex; justify-content: space-between;
            list-style: none; position: relative; z-index: 2; padding: 0;
        }
        .progress-bar .step {
            display: flex; flex-direction: column;
            align-items: center; text-align: center; flex: 1;
        }
        .step-bubble {
            width: 42px; height: 42px; border-radius: 50%;
            background: #e9ecef; border: 3px solid #e9ecef;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.1rem;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .step-label {
            font-size: 0.72rem; font-weight: 500;
            color: #adb5bd; margin-top: 7px;
            white-space: nowrap;
        }
        .step.active .step-bubble {
            background: var(--rdc-blue); border-color: var(--rdc-blue);
            transform: scale(1.12);
        }
        .step.active .step-label { color: var(--rdc-blue); font-weight: 600; }
        .step.completed .step-bubble { background: var(--success); border-color: var(--success); }
        .step.completed .step-label { color: var(--success); }
        .form-body { padding: 30px 40px 36px; }
        form { width: 100%; }
        .form-step {
            display: none;
            animation: fadeSlide 0.45s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .form-step.active { display: block; }
        @keyframes fadeSlide {
            from { opacity: 0; transform: translateX(24px); }
            to   { opacity: 1; transform: translateX(0); }
        }
        .section-header { display: flex; align-items: center; gap: 10px; margin-bottom: 24px; }
        .section-icon {
            width: 40px; height: 40px; border-radius: 10px;
            background: linear-gradient(135deg, var(--rdc-blue), var(--navy-light));
            display: flex; align-items: center; justify-content: center;
            font-size: 1.2rem; flex-shrink: 0;
        }
        .section-title-block h2 { font-size: 1.25rem; font-weight: 700; color: var(--navy); }
        .section-title-block p { font-size: 0.78rem; color: #6c757d; margin-top: 2px; }
        .sub-section {
            display: flex; align-items: center; gap: 10px;
            margin: 24px 0 16px;
            font-size: 0.82rem; font-weight: 700;
            color: var(--navy); text-transform: uppercase; letter-spacing: 1px;
        }
        .sub-section::before, .sub-section::after { content: ''; flex: 1; height: 1px; background: #e9ecef; }
        .fields-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 24px; }
        .fields-grid .full-width { grid-column: 1 / -1; }
        .input-group { margin-bottom: 18px; position: relative; }
        .input-group label {
            display: block; font-size: 0.8rem; font-weight: 600;
            color: #495057; margin-bottom: 7px;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .input-group label.required::after { content: none; }
        .input-group input,
        .input-group select {
            width: 100%; padding: 11px 14px;
            border: 1.5px solid #dee2e6; border-radius: 8px;
            font-size: 0.95rem; font-family: 'Poppins', sans-serif;
            background: #fafbfc; color: var(--navy);
        }
        .input-group input:focus,
        .input-group select:focus {
            outline: none; border-color: var(--rdc-blue); background: #fff;
            box-shadow: 0 0 0 3px rgba(0,127,255,0.1);
        }
        .input-group input[readonly],
        .input-group select[readonly] {
            background: #f0f2f5; color: #6c757d;
            cursor: not-allowed; border-style: dashed;
        }
        .radio-group { display: flex; gap: 12px; flex-wrap: wrap; }
        .radio-option {
            display: flex; align-items: center; gap: 8px;
            padding: 9px 16px; border: 1.5px solid #dee2e6;
            border-radius: 8px; cursor: pointer;
            font-size: 0.9rem; color: #495057; background: #fafbfc;
        }
        .radio-option:hover { border-color: var(--rdc-blue); background: #f0f7ff; }
        .radio-option input[type="radio"] { display: none; }
        .radio-option .radio-dot {
            width: 16px; height: 16px; border-radius: 50%;
            border: 2px solid #adb5bd;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .radio-option input[type="radio"]:checked ~ .radio-dot {
            border-color: var(--rdc-blue); background: var(--rdc-blue);
            box-shadow: inset 0 0 0 3px #fff;
        }
        .radio-option:has(input:checked) {
            border-color: var(--rdc-blue); background: #f0f7ff;
            color: var(--rdc-blue); font-weight: 500;
        }
        .error-message {
            color: var(--danger); font-size: 0.78rem;
            margin-top: 5px; display: none;
            align-items: center; gap: 4px;
        }
        .pf-proof-block {
            margin-top: 1.25rem;
            padding: 1.1rem 1.15rem 1.2rem;
            border-radius: 14px;
            border: 1.5px solid #93c5fd;
            background: linear-gradient(145deg, #eff6ff, #ffffff 55%, #ecfeff);
            box-shadow: 0 10px 28px rgba(14, 165, 233, .12);
            animation: pfProofIn .45s cubic-bezier(.2,.8,.2,1) both;
        }
        .pf-proof-block[hidden] { display: none !important; }
        .pf-proof-block h3 {
            margin: 0 0 .45rem;
            font-size: 1rem;
            font-weight: 800;
            color: #0b3d6e;
            display: flex; align-items: center; gap: .4rem;
        }
        .pf-proof-block .pf-proof-hint {
            margin: 0 0 .85rem;
            font-size: .84rem;
            line-height: 1.5;
            color: #334155;
        }
        .pf-proof-block label { display: block; font-weight: 700; font-size: .82rem; margin-bottom: .4rem; color: #0f172a; }
        .pf-proof-block input[type="file"] {
            width: 100%;
            padding: .7rem .8rem;
            border: 1.5px dashed #60a5fa;
            border-radius: 10px;
            background: #fff;
            font-size: .88rem;
        }
        .pf-proof-block.is-missing {
            border-color: #f87171;
            background: linear-gradient(145deg, #fef2f2, #fff);
            animation: pfProofShake .45s ease;
        }
        @keyframes pfProofIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: none; }
        }
        @keyframes pfProofShake {
            0%,100% { transform: none; }
            25% { transform: translateX(-4px); }
            75% { transform: translateX(4px); }
        }
        .nif-link { font-size: 0.8rem; margin-top: 6px; }
        .nif-link a { color: var(--rdc-blue); text-decoration: none; font-weight: 500; cursor: pointer; }
        .nif-link a:hover { text-decoration: underline; }
        .summary-wrapper { display: grid; gap: 16px; }
        .summary-section { border: 1.5px solid #e9ecef; border-radius: 12px; overflow: hidden; }
        .summary-section-title {
            background: linear-gradient(90deg, var(--navy) 0%, var(--navy-light) 100%);
            color: #fff; padding: 10px 16px;
            font-size: 0.82rem; font-weight: 700;
            letter-spacing: 0.8px; text-transform: uppercase;
        }
        .summary-item {
            display: flex; justify-content: space-between;
            align-items: center; padding: 10px 16px;
            border-bottom: 1px solid #f0f2f5;
        }
        .summary-item:last-child { border-bottom: none; }
        .summary-item:nth-child(even) { background: #fafbfc; }
        .summary-item .s-label { font-size: 0.82rem; font-weight: 600; color: #6c757d; }
        .summary-item .s-value { font-size: 0.88rem; color: var(--navy); font-weight: 500; text-align: right; max-width: 60%; }
        .btn-group {
            display: flex; justify-content: space-between;
            align-items: center; margin-top: 28px;
            padding-top: 20px; border-top: 1.5px solid #f0f2f5;
        }
        .btn-right { display: flex; gap: 10px; }
        .btn {
            padding: 12px 28px; border: none; border-radius: 10px;
            font-size: 0.95rem; font-weight: 600; cursor: pointer;
            font-family: 'Poppins', sans-serif;
            display: inline-flex; align-items: center; gap: 8px; text-decoration: none;
        }
        .btn-next, .btn-submit {
            background: linear-gradient(135deg, var(--rdc-blue), #005fcc);
            color: #fff; box-shadow: 0 4px 14px rgba(0,127,255,0.3);
        }
        .btn-prev { background: #f0f2f5; color: #495057; }
        #renew-btn {
            background: linear-gradient(135deg, var(--rdc-yellow), #e6c200);
            color: var(--navy); font-weight: 700;
        }
        #thank-you-message {
            display: none; text-align: center;
            padding: 28px 12px 12px;
            position: relative;
            min-height: 320px;
        }
        .ty-icon { font-size: 3.2rem; margin-bottom: 10px; line-height: 1; }
        #thank-you-message h2 { font-size: 1.65rem; font-weight: 800; color: var(--navy); margin-bottom: 10px; }
        #thank-you-message #ty-message {
            color: #64748b;
            font-size: .95rem;
            margin-bottom: 18px;
            max-width: 460px;
            margin-left: auto;
            margin-right: auto;
            line-height: 1.55;
        }
        #ty-mail-hint {
            margin-top: 14px;
            font-size: .82rem;
            color: #64748b;
            max-width: 420px;
            margin-left: auto;
            margin-right: auto;
        }
        .pf-warn {
            margin-top: 10px;
            padding: 12px 14px;
            border-radius: 10px;
            background: #fff7ed;
            border: 1px solid #fdba74;
            color: #9a3412;
            font-size: .82rem;
            line-height: 1.55;
            animation: pfStepSlide .35s ease;
        }
        .pf-warn a { color: #c2410c; font-weight: 700; }
        .pf-info {
            margin-top: 10px;
            padding: 12px 14px;
            border-radius: 10px;
            background: #eff6ff;
            border: 1px solid #93c5fd;
            color: #1e40af;
            font-size: .82rem;
            line-height: 1.55;
            animation: pfStepSlide .35s ease;
        }
        .pf-info.is-ok {
            background: #f0fdf4;
            border-color: #86efac;
            color: #166534;
        }
        .ty-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
        }
        #pdf-btn {
            background: linear-gradient(135deg, var(--rdc-blue), #005fcc) !important;
            color: #fff !important;
            display: inline-flex !important;
            visibility: visible !important;
            opacity: 1 !important;
            min-width: 240px;
            justify-content: center;
            box-shadow: 0 6px 18px rgba(0,127,255,.35);
        }
        #pdf-btn.loading { opacity: 0.7; pointer-events: none; }
        #back-home-btn {
            background: #e2e8f0;
            color: var(--navy);
        }
        #restart-btn { background: linear-gradient(135deg, var(--rdc-red), #a80019); color: #fff; }
        #whatsapp-btn { background: #25D366; color: #fff; display: none; }
        #pdf-content { display: none; }
        .pdf-page { font-family: 'Poppins', Arial, sans-serif; color: #0D1B3E; background: #fff; padding: 0; width: 210mm; }
        .pdf-header { background: #0D1B3E; padding: 28px 32px 22px; }
        .pdf-header-top { display: flex; align-items: center; gap: 16px; margin-bottom: 6px; }
        .pdf-flag { width: 52px; border-radius: 4px; }
        .pdf-title-block .pdf-org { font-size: 9px; color: rgba(255,255,255,0.55); letter-spacing: 2px; text-transform: uppercase; margin-bottom: 3px; }
        .pdf-title-block .pdf-h1 { font-size: 26px; font-weight: 800; line-height: 1.05; color: #fff; }
        .pdf-title-block .pdf-h1 span { color: #F7D618; }
        .pdf-tricolor { display: flex; height: 4px; width: 180px; border-radius: 2px; overflow: hidden; margin-top: 10px; }
        .pdf-tricolor div:nth-child(1) { flex: 1; background: #007FFF; }
        .pdf-tricolor div:nth-child(2) { flex: 1; background: #F7D618; }
        .pdf-tricolor div:nth-child(3) { flex: 1; background: #CE1021; }
        .pdf-meta { display: flex; justify-content: space-between; align-items: center; padding: 10px 32px; background: #f0f4ff; border-bottom: 2px solid #e9ecef; font-size: 9px; color: #6c757d; }
        .pdf-meta-ref { font-weight: 700; color: #0D1B3E; font-size: 10px; }
        .pdf-body { padding: 18px 32px 24px; }
        .pdf-section { margin-bottom: 14px; }
        .pdf-section-title { background: linear-gradient(90deg, #0D1B3E, #1A2D5A); color: #fff; padding: 7px 12px; font-size: 9px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; border-radius: 6px 6px 0 0; }
        .pdf-section-body { border: 1.5px solid #e9ecef; border-top: none; border-radius: 0 0 6px 6px; overflow: hidden; }
        .pdf-row { display: flex; justify-content: space-between; align-items: center; padding: 6px 12px; border-bottom: 1px solid #f0f2f5; font-size: 9.5px; }
        .pdf-row:last-child { border-bottom: none; }
        .pdf-row:nth-child(even) { background: #fafbfc; }
        .pdf-row-label { font-weight: 600; color: #6c757d; flex: 1; }
        .pdf-row-value { color: #0D1B3E; font-weight: 500; text-align: right; max-width: 55%; }
        .pdf-footer { background: #0D1B3E; padding: 12px 32px; display: flex; justify-content: space-between; align-items: center; font-size: 8px; color: rgba(255,255,255,0.5); }
        .pdf-signature-line { border-bottom: 1px solid rgba(255,255,255,0.3); min-width: 120px; text-align: center; padding-bottom: 2px; font-style: italic; }
        .pdf-stamp { text-align: center; margin: 18px 0; padding: 12px; border: 2px dashed #CE1021; border-radius: 50%; width: 90px; height: 90px; display: flex; flex-direction: column; align-items: center; justify-content: center; color: #CE1021; font-size: 7px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; margin-left: auto; margin-right: 32px; }
        .pdf-stamp-inner { font-size: 9px; }
        @media (max-width: 640px) {
            body { padding: 10px; }
            .form-header { padding: 24px 20px; }
            .header-brand h1 { font-size: 1.9rem; }
            .progress-wrapper { padding: 18px 12px 0; overflow-x: auto; -webkit-overflow-scrolling: touch; }
            .progress-container { min-width: 320px; }
            .form-body { padding: 22px 18px 24px; }
            .fields-grid { grid-template-columns: 1fr; }
            .step-label { display: none; }
            .step-bubble { width: 32px; height: 32px; font-size: 0.9rem; }
            .btn-group { flex-direction: column-reverse; gap: 12px; }
            .btn-right { flex-direction: column; width: 100%; }
            .btn { width: 100%; justify-content: center; }
            .radio-group { flex-direction: column; }
            .radio-option { width: 100%; }
            input[type="text"], input[type="email"], input[type="tel"], input[type="date"],
            input[type="number"], select, textarea { font-size: 16px !important; }
        }
        @media (max-width: 400px) {
            body { padding: 6px; }
            .form-header { padding: 18px 14px; }
            .form-body { padding: 16px 12px 20px; }
        }
    </style>
<?php require_once __DIR__ . '/includes/pf-dial-widget.php'; pf_dial_css(); ?>
</head>
<body class="<?= ($pfInIframe || $pfWorkEmbed) ? 'in-iframe' : '' ?><?= $pfWorkEmbed ? ' is-work-embed' : '' ?>">
<?php
if ($pfWorkEmbed && $pfCreditAgent !== '') {
    require_once __DIR__ . '/includes/pf-work-share.php';
    pf_work_share_button('https://paisiblefly.com/passeport-credit/?agent=' . rawurlencode($pfCreditAgent), 'Passeport à crédit');
}
?>

<div class="form-container">
    <div class="form-header">
        <div class="header-top">
            <svg class="drc-flag-animated" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 900 600" aria-hidden="true">
                <rect width="900" height="600" fill="#007FFF"/>
                <polygon points="0,492 738,0 900,0 900,108 163,600 0,600" fill="#F7D618"/>
                <polygon points="0,528 792,0 900,0 900,72 108,600 0,600" fill="#CE1021"/>
                <polygon points="90,55 103,92 142,93 111,117 122,155 90,132 58,155 69,117 38,93 77,92" fill="#F7D618"/>
            </svg>
            <div class="header-brand">
                <div class="org-name">République Démocratique du Congo</div>
                <h1>
                    <span class="word-passport">PASSEPORT</span>
                    <span class="word-basic">A CREDIT</span>
                </h1>
                <div class="tricolor-bar"><span></span><span></span><span></span></div>
            </div>
        </div>
    </div>

    <div class="progress-wrapper">
        <div class="progress-container">
            <div class="progress-track"><div class="progress-fill" id="progress-fill"></div></div>
            <ul class="progress-bar">
                <li class="step active" data-step="1"><div class="step-bubble">1</div><span class="step-label">Demande</span></li>
                <li class="step" data-step="2"><div class="step-bubble">2</div><span class="step-label">Identité</span></li>
                <li class="step" data-step="3"><div class="step-bubble">3</div><span class="step-label">Physique</span></li>
                <li class="step" data-step="4"><div class="step-bubble">4</div><span class="step-label">Origine</span></li>
                <li class="step" data-step="5"><div class="step-bubble">5</div><span class="step-label">Parents</span></li>
                <li class="step" data-step="6"><div class="step-bubble">6</div><span class="step-label">Contact</span></li>
                <li class="step" data-step="7"><div class="step-bubble">7</div><span class="step-label">Résumé</span></li>
            </ul>
        </div>
    </div>

    <div class="form-body">
        <form action="<?= htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8') ?>" method="POST" enctype="multipart/form-data" id="passport-form">
            <?php if ($pfInIframe): ?><input type="hidden" name="from_iframe" value="1"><?php endif; ?><?php if ($pfWorkEmbed): ?><input type="hidden" name="embed" value="work"><?php endif; ?><?php if ($pfCreditAgent !== ''): ?><input type="hidden" name="agent_code" value="<?= htmlspecialchars($pfCreditAgent, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
            <div class="form-step active" data-step="1">
                <div class="section-header">
                    <div class="section-icon">📝</div>
                    <div class="section-title-block">
                        <h2>Informations de la Demande</h2>
                        <p>Étape 1 sur 7 — Renseignez vos coordonnées de base</p>
                    </div>
                </div>
                <div class="fields-grid">
                    <div class="input-group full-width">
                        <label for="email" class="required">Adresse e-mail</label>
                        <input type="email" id="email" name="email" placeholder="exemple@email.com" required>
                        <p class="nif-link" style="margin-top:6px;">Utilisez le même e-mail que lors de votre demande de numéro NIF.</p>
                    </div>
                    <div class="input-group full-width">
                        <label for="confirm-email" class="required">Confirmer l'e-mail</label>
                        <input type="email" id="confirm-email" name="confirm-email" placeholder="exemple@email.com" required>
                        <div class="error-message" id="email-error">Les adresses e-mail ne correspondent pas.</div>
                    </div>
                    <div class="input-group">
                        <label for="doc-type" class="required">Type de document</label>
                        <input type="text" id="doc-type" name="doc-type" value="Ordinaire" readonly>
                    </div>
                    <div class="input-group">
                        <label for="request-type" class="required">Type de demande</label>
                        <input type="text" id="request-type" name="request-type" readonly placeholder="Sera rempli automatiquement">
                    </div>
                    <div class="input-group full-width">
                        <label class="required">J'ai déjà un passeport délivré après le 05/06/2025</label>
                        <div class="radio-group">
                            <label class="radio-option">
                                <input type="radio" name="has-passport" value="oui" required>
                                <span class="radio-dot"></span> Oui
                            </label>
                            <label class="radio-option">
                                <input type="radio" name="has-passport" value="non">
                                <span class="radio-dot"></span> Non
                            </label>
                        </div>
                    </div>
                    <div class="input-group full-width" id="passport-number-group" style="display:none;">
                        <label for="passport-number" class="required">Numéro du document précédent</label>
                        <input type="text" id="passport-number" name="passport-number" placeholder="OP5487521">
                    </div>
                    <div class="input-group full-width">
                        <label for="localisation" class="required">Vous êtes à Kinshasa ou en province ?</label>
                        <select id="localisation" name="localisation" required>
                            <option value="">Sélectionnez…</option>
                            <option value="Kinshasa">Kinshasa</option>
                            <option value="Lubumbashi">Lubumbashi</option>
                            <option value="Kolwezi">Kolwezi</option>
                            <option value="Aucun sur la liste">Aucun sur la liste</option>
                        </select>
                        <div class="pf-warn" id="localisation-warn" hidden>
                            Si votre ville ne figure pas sur cette liste, contactez l’agence pour savoir comment obtenir
                            le passeport depuis votre ville.
                            <a href="https://wa.me/12063363620?text=Bonjour%20Paisible%20Fly%2C%20j%27aimerais%20savoir%20comment%20faire%20pour%20demander%20un%20passeport%20depuis%20une%20province%20qui%20ne%20figure%20pas%20sur%20la%20liste%20de%20votre%20formulaire." target="_blank" rel="noopener">Cliquez ici…</a>
                            soit écrivez à <a href="/cdn-cgi/l/email-protection#58303d3428182839312b313a343d3e3421763b3735"><strong><span class="__cf_email__" data-cfemail="e38b868f93a393828a908a818f86858f9acd808c8e">[email&#160;protected]</span></strong></a>.
                        </div>
                    </div>
                    <div class="input-group full-width">
                        <label for="deja-paye" class="required">Vous avez déjà payé pour ce service ?</label>
                        <select id="deja-paye" name="deja-paye" required>
                            <option value="">Sélectionnez…</option>
                            <option value="oui">Oui</option>
                            <option value="non">Non</option>
                        </select>
                        <div class="pf-info" id="paye-info-non" hidden>
                            Vous pouvez continuer le formulaire et régler le paiement plus tard (<strong id="paye-price-label">—</strong>). Aucune preuve n’est demandée à la soumission.
                        </div>
                        <div class="pf-info is-ok" id="paye-info-oui" hidden>
                            À la dernière étape, vous devrez <strong>joindre obligatoirement</strong> votre preuve de paiement avant de soumettre.
                        </div>
                        <div class="pf-info" id="paye-info-auto" hidden style="border-color:#93c5fd;background:#eff6ff;color:#1e40af;">
                            Réponse préremplie selon votre dossier NIF — vous pouvez la modifier.
                        </div>
                    </div>
                    <div class="input-group full-width">
                        <label for="nif" class="required">Numéro NIF</label>
                        <input type="text" id="nif" name="nif" placeholder="Z4787269M" required style="text-transform:uppercase" autocomplete="off">
                        <div class="error-message" id="nif-error">Le NIF doit être au format A1234567B (1 lettre, 7 chiffres, 1 lettre).</div>
                        <div class="error-message" id="nif-unknown-error">Ce NIF ne correspond pas à cet e-mail, ou n’existe pas chez Paisible Fly.</div>
                        <p class="nif-link">
                            Le NIF doit être celui délivré pour cet e-mail. Un même e-mail peut avoir plusieurs NIF ; chaque NIF est lié à son e-mail d’origine.<br>
                            <a href="/nif.php?from=iframe" id="nif-obtain-link">Cliquez ici pour obtenir votre NIF.</a>
                        </p>
                    </div>
                </div>
            </div>

            <div class="form-step" data-step="2">
                <div class="section-header">
                    <div class="section-icon">👤</div>
                    <div class="section-title-block">
                        <h2>Votre Identité</h2>
                        <p>Étape 2 sur 7 — Au moins deux noms sont requis</p>
                    </div>
                </div>
                <div class="fields-grid">
                    <div class="input-group">
                        <label for="nom" class="required">Nom</label>
                        <input type="text" id="nom" name="nom" placeholder="Lundvall" required>
                    </div>
                    <div class="input-group">
                        <label for="post-nom" class="required">Post-nom</label>
                        <input type="text" id="post-nom" name="post-nom" placeholder="Nkori" required>
                    </div>
                    <div class="input-group full-width">
                        <label for="prenom" class="required">Prénom(s)</label>
                        <input type="text" id="prenom" name="prenom" placeholder="Keyna" required>
                    </div>
                    <div class="input-group">
                        <label for="sexe" class="required">Sexe</label>
                        <select id="sexe" name="sexe" required>
                            <option value="">Sélectionnez...</option>
                            <option value="Masculin">Masculin</option>
                            <option value="Féminin">Féminin</option>
                        </select>
                    </div>
                    <div class="input-group">
                        <label for="etat-civil" class="required">État Civil</label>
                        <select id="etat-civil" name="etat-civil" required>
                            <option value="">Sélectionnez...</option>
                            <option value="Célibataire">Célibataire</option>
                            <option value="Marié(e)">Marié(e)</option>
                            <option value="Divorcé(e)">Divorcé(e)</option>
                            <option value="Veuf(ve)">Veuf(ve)</option>
                        </select>
                    </div>
                    <div class="input-group">
                        <label for="date-naissance" class="required">Date de naissance</label>
                        <input type="date" id="date-naissance" name="date-naissance" required>
                    </div>
                    <div class="input-group">
                        <label for="lieu-naissance" class="required">Lieu de naissance</label>
                        <input type="text" id="lieu-naissance" name="lieu-naissance" placeholder="Kinshasa" required>
                    </div>
                    <div class="input-group full-width">
                        <label for="nationalite-actuelle" class="required">Nationalité actuelle</label>
                        <input type="text" id="nationalite-actuelle" name="nationalite-actuelle" value="République Démocratique du Congo" readonly>
                    </div>
                    <div class="input-group">
                        <label for="nationalite-origine" class="required">Nationalité d'origine</label>
                        <select id="nationalite-origine" name="nationalite-origine" required></select>
                    </div>
                    <div class="input-group">
                        <label for="pays-naissance" class="required">Pays de naissance</label>
                        <select id="pays-naissance" name="pays-naissance" required></select>
                    </div>
                    <div class="input-group">
                        <label for="profession" class="required">Profession</label>
                        <input type="text" id="profession" name="profession" placeholder="Informaticien" required>
                    </div>
                    <div class="input-group">
                        <label for="groupe-ethique" class="required">Groupe ethnique</label>
                        <input type="text" id="groupe-ethique" name="groupe-ethique" required>
                    </div>
                </div>
            </div>

            <div class="form-step" data-step="3">
                <div class="section-header">
                    <div class="section-icon">👁</div>
                    <div class="section-title-block">
                        <h2>Caractéristiques Physiques</h2>
                        <p>Étape 3 sur 7 — Traits distinctifs pour le document</p>
                    </div>
                </div>
                <div class="fields-grid">
                    <div class="input-group">
                        <label for="couleur-yeux" class="required">Couleur des yeux</label>
                        <select id="couleur-yeux" name="couleur-yeux" required>
                            <option value="">Sélectionnez...</option>
                            <option value="Marron">Marron</option>
                            <option value="Bleu">Bleu</option>
                            <option value="Gris">Gris</option>
                            <option value="Vert">Vert</option>
                            <option value="Autre">Autre</option>
                        </select>
                    </div>
                    <div class="input-group">
                        <label for="taille" class="required">Taille (cm)</label>
                        <input type="number" id="taille" name="taille" required placeholder="175" min="100" max="230">
                    </div>
                    <div class="input-group full-width">
                        <label for="signe-particulier" class="required">Signe particulier</label>
                        <input type="text" id="signe-particulier" name="signe-particulier" placeholder="Cicatrice front droit, tatouage..." required>
                    </div>
                </div>
            </div>

            <div class="form-step" data-step="4">
                <div class="section-header">
                    <div class="section-icon">🌍</div>
                    <div class="section-title-block">
                        <h2>Origine</h2>
                        <p>Étape 4 sur 7 — Province et territoire d'origine</p>
                    </div>
                </div>
                <div class="fields-grid">
                    <div class="input-group">
                        <label for="pays-origine" class="required">Pays d'origine</label>
                        <select id="pays-origine" name="pays-origine" required></select>
                    </div>
                    <div class="input-group">
                        <label for="province" class="required">Province</label>
                        <select id="province" name="province" required>
                            <option value="">Sélectionnez une province...</option>
                            <option value="Services Centraux">Services Centraux</option>
                            <option value="Kinshasa">Kinshasa</option>
                            <option value="Kongo-Central">Kongo-Central</option>
                            <option value="Kwango">Kwango</option>
                            <option value="Kwilu">Kwilu</option>
                            <option value="Maï-Ndombe">Maï-Ndombe</option>
                            <option value="Equateur">Equateur</option>
                            <option value="Sud-Ubangi">Sud-Ubangi</option>
                            <option value="Nord-Ubangi">Nord-Ubangi</option>
                            <option value="Mongala">Mongala</option>
                            <option value="Tshuapa">Tshuapa</option>
                            <option value="Tshopo">Tshopo</option>
                            <option value="Bas-Uele">Bas-Uele</option>
                            <option value="Haut-Uele">Haut-Uele</option>
                            <option value="Ituri">Ituri</option>
                            <option value="Nord-Kivu">Nord-Kivu</option>
                            <option value="Sud-Kivu">Sud-Kivu</option>
                            <option value="Maniema">Maniema</option>
                            <option value="Haut-Katanga">Haut-Katanga</option>
                            <option value="Lualaba">Lualaba</option>
                            <option value="Haut-Lomami">Haut-Lomami</option>
                            <option value="Tanganyika">Tanganyika</option>
                            <option value="Lomami">Lomami</option>
                            <option value="Kasaï-Oriental">Kasaï-Oriental</option>
                            <option value="Sankuru">Sankuru</option>
                            <option value="Kasaï-Central">Kasaï-Central</option>
                            <option value="Kasaï">Kasaï</option>
                        </select>
                    </div>
                    <div class="input-group" id="territoire-group">
                        <label for="territoire" class="required">Territoire</label>
                        <select id="territoire" name="territoire" required>
                            <option value="">Sélectionnez d'abord une province</option>
                        </select>
                    </div>
                    <div class="input-group">
                        <label for="secteur" class="required">Secteur / Chefferie / Commune</label>
                        <input type="text" id="secteur" name="secteur" required>
                    </div>
                </div>
            </div>

            <div class="form-step" data-step="5">
                <div class="section-header">
                    <div class="section-icon">👨‍👩‍👧</div>
                    <div class="section-title-block">
                        <h2>Informations des Parents</h2>
                        <p>Étape 5 sur 7 — Obligatoire</p>
                    </div>
                </div>
                <div class="sub-section">Père</div>
                <div class="fields-grid">
                    <div class="input-group">
                        <label for="pere-nom" class="required">Nom du père</label>
                        <input type="text" id="pere-nom" name="pere-nom" required>
                    </div>
                    <div class="input-group">
                        <label for="pere-postnom" class="required">Post-nom du père</label>
                        <input type="text" id="pere-postnom" name="pere-postnom" required>
                    </div>
                    <div class="input-group full-width">
                        <label for="pere-prenom" class="required">Prénom du père</label>
                        <input type="text" id="pere-prenom" name="pere-prenom" required>
                    </div>
                </div>
                <div class="sub-section">Mère</div>
                <div class="fields-grid">
                    <div class="input-group">
                        <label for="mere-nom" class="required">Nom de la mère</label>
                        <input type="text" id="mere-nom" name="mere-nom" required>
                    </div>
                    <div class="input-group">
                        <label for="mere-postnom" class="required">Post-nom de la mère</label>
                        <input type="text" id="mere-postnom" name="mere-postnom" required>
                    </div>
                    <div class="input-group full-width">
                        <label for="mere-prenom" class="required">Prénom de la mère</label>
                        <input type="text" id="mere-prenom" name="mere-prenom" required>
                    </div>
                </div>
            </div>

            <div class="form-step" data-step="6">
                <div class="section-header">
                    <div class="section-icon">📞</div>
                    <div class="section-title-block">
                        <h2>Vos Coordonnées</h2>
                        <p>Étape 6 sur 7 — Informations de contact</p>
                    </div>
                </div>
                <div class="fields-grid">
                    <div class="input-group full-width">
                        <label for="contact-email" class="required">E-mail</label>
                        <input type="email" id="contact-email" name="contact-email" readonly required>
                    </div>
                    <div class="input-group">
                        <label for="telephone" class="required">Téléphone</label>
                        <?php pf_dial_field('telephone', 'telephone', array('required' => true)); ?>
                    </div>
                    <div class="input-group">
                        <label for="pays-residence" class="required">Pays de résidence</label>
                        <select id="pays-residence" name="pays-residence" required></select>
                    </div>
                    <div class="input-group full-width">
                        <label for="adresse-residence" class="required">Adresse de résidence</label>
                        <input type="text" id="adresse-residence" name="adresse-residence" placeholder="Avenue, Quartier, Commune..." required>
                    </div>
                </div>
            </div>

            <div class="form-step" data-step="7">
                <div class="section-header">
                    <div class="section-icon">✅</div>
                    <div class="section-title-block">
                        <h2>Résumé de votre Demande</h2>
                        <p>Étape 7 sur 7 — Vérifiez avant de soumettre</p>
                    </div>
                </div>
                <div id="summary" class="summary-wrapper"></div>
                <div class="pf-proof-block" id="pf-proof-block" hidden>
                    <h3><span aria-hidden="true">📎</span> Preuve de paiement</h3>
                    <p class="pf-proof-hint">Vous avez indiqué avoir déjà payé. Joignez le reçu / capture (JPG, PNG, WEBP ou PDF — max 10&nbsp;Mo).</p>
                    <label for="preuve_paiement" class="required">Fichier de preuve</label>
                    <input type="file" id="preuve_paiement" name="preuve_paiement" accept="image/jpeg,image/png,image/webp,application/pdf,.pdf,.jpg,.jpeg,.png,.webp">
                    <div class="error-message" id="preuve-error">Veuillez joindre la preuve de paiement avant de soumettre.</div>
                </div>
            </div>

            <div class="btn-group">
                <div>
                    <button type="button" class="btn btn-prev" style="display:none;">Retour</button>
                </div>
                <div class="btn-right">
                    <button type="button" id="renew-btn" class="btn" style="display:none;">Renouveler (prise de RDV)</button>
                    <button type="button" class="btn btn-next">Suivant</button>
                    <button type="submit" class="btn btn-submit" style="display:none;">Soumettre la demande</button>
                </div>
            </div>
        </form>

        <div id="thank-you-message">
            <div class="pf-confetti" id="pf-confetti" aria-hidden="true"></div>
            <div class="ty-icon" aria-hidden="true">🎉</div>
            <h2>Demande envoyée !</h2>
            <p id="ty-message">Nous avons bien reçu votre formulaire. Un e-mail avec le PDF en pièce jointe vous a été envoyé. Conservez votre numéro de dossier et imprimez le formulaire.</p>
            <div class="ty-ref-card">
                <span class="ty-ref-label">Référence dossier</span>
                <strong id="ty-ref">—</strong>
                <button type="button" class="ty-copy-btn" id="ty-copy-btn">Copier</button>
            </div>
            <div class="ty-actions">
                <a href="#" id="pdf-btn" class="btn" download>Télécharger formulaire en PDF</a>
                <button type="button" id="back-home-btn" class="btn">Retour</button>
            </div>
            <p id="ty-mail-hint"></p>
        </div>
        <div id="pdf-content"></div>
    </div>
</div>

<script data-cfasync="false" src="/cdn-cgi/scripts/5c5dd728/cloudflare-static/email-decode.min.js"></script><script src="/assets/js/pf-passeport-pay.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const PF_IN_IFRAME = <?= $pfInIframe ? 'true' : 'false' ?>;
    const FORM_ACTION = <?= json_encode($formAction) ?>;
    try { sessionStorage.setItem('currentPage', 'passeport-credit'); } catch (e) {}

    function pfGoIframe(slug) {
        try {
            if (window.parent && window.parent !== window && typeof window.parent.showIframe === 'function') {
                window.parent.showIframe(slug);
                return true;
            }
        } catch (e) {}
        return false;
    }

    function pfNotifyParentHeight() {
        try {
            if (!window.parent || window.parent === window) return;
            var box = document.querySelector('.form-container');
            var h = Math.max(
                document.documentElement.scrollHeight || 0,
                document.body.scrollHeight || 0,
                document.documentElement.offsetHeight || 0,
                box ? box.scrollHeight + 40 : 0,
                box ? box.offsetHeight + 40 : 0
            );
            if (h < 520) h = 520;
            window.parent.postMessage({ type: 'pf-iframe-height', height: Math.ceil(h) }, '*');
        } catch (e) {}
    }

    function pfPulseHeight() {
        [80, 200, 450, 900, 1600].forEach(function (ms) {
            setTimeout(pfNotifyParentHeight, ms);
        });
    }

    const form = document.getElementById('passport-form');
    const formSteps = Array.from(form.querySelectorAll('.form-step'));
    const progressSteps = Array.from(document.querySelectorAll('.progress-bar .step'));
    const progressFill = document.getElementById('progress-fill');
    const nextBtn = form.querySelector('.btn-next');
    const prevBtn = form.querySelector('.btn-prev');
    const submitBtn = form.querySelector('.btn-submit');
    const renewBtn = document.getElementById('renew-btn');
    const thankYouMsg = document.getElementById('thank-you-message');

    let currentStep = 0;
    let savedFormData = null;
    let savedRef = null;
    let savedPdfUrl = null;

    const countries = ["Afghanistan","Afrique du Sud","Albanie","Algérie","Allemagne","Andorre","Angola","Antigua-et-Barbuda","Arabie Saoudite","Argentine","Arménie","Australie","Autriche","Azerbaïdjan","Bahamas","Bahreïn","Bangladesh","Barbade","Belgique","Belize","Bénin","Bhoutan","Biélorussie","Birmanie","Bolivie","Bosnie-Herzégovine","Botswana","Brésil","Brunei","Bulgarie","Burkina Faso","Burundi","Cambodge","Cameroun","Canada","Cap-Vert","Chili","Chine","Chypre","Colombie","Comores","Corée du Nord","Corée du Sud","Costa Rica","Côte d'Ivoire","Croatie","Cuba","Danemark","Djibouti","Dominique","Égypte","Émirats arabes unis","Équateur","Érythrée","Espagne","Estonie","Eswatini","États-Unis","Éthiopie","Fidji","Finlande","France","Gabon","Gambie","Géorgie","Ghana","Grèce","Grenade","Guatemala","Guinée","Guinée-Bissau","Guinée équatoriale","Guyana","Haïti","Honduras","Hongrie","Îles Cook","Îles Marshall","Îles Salomon","Inde","Indonésie","Irak","Iran","Irlande","Islande","Israël","Italie","Jamaïque","Japon","Jordanie","Kazakhstan","Kenya","Kirghizistan","Kiribati","Koweït","Laos","Lesotho","Lettonie","Liban","Liberia","Libye","Liechtenstein","Lituanie","Luxembourg","Macédoine du Nord","Madagascar","Malaisie","Malawi","Maldives","Mali","Malte","Maroc","Maurice","Mauritanie","Mexique","Micronésie","Moldavie","Monaco","Mongolie","Monténégro","Mozambique","Namibie","Nauru","Népal","Nicaragua","Niger","Nigeria","Niue","Norvège","Nouvelle-Zélande","Oman","Ouganda","Ouzbékistan","Pakistan","Palaos","Palestine","Panama","Papouasie-Nouvelle-Guinée","Paraguay","Pays-Bas","Pérou","Philippines","Pologne","Portugal","Qatar","République centrafricaine","République Démocratique du Congo","République Dominicaine","République du Congo","République tchèque","Roumanie","Royaume-Uni","Russie","Rwanda","Saint-Christophe-et-Niévès","Saint-Marin","Saint-Vincent-et-les-Grenadines","Sainte-Lucie","Salvador","Samoa","São Tomé-et-Príncipe","Sénégal","Serbie","Seychelles","Sierra Leone","Singapour","Slovaquie","Slovénie","Somalie","Soudan","Soudan du Sud","Sri Lanka","Suède","Suisse","Suriname","Syrie","Tadjikistan","Tanzanie","Tchad","Thaïlande","Timor oriental","Togo","Tonga","Trinité-et-Tobago","Tunisie","Turkménistan","Turquie","Tuvalu","Ukraine","Uruguay","Vanuatu","Vatican","Venezuela","Viêt Nam","Yémen","Zambie","Zimbabwe"];

    const territories = {
        'Services Centraux':['Ville de Kinshasa'],'Kinshasa':['Kinshasa'],
        'Kongo-Central':['Matadi','Boma','Moanda','Lulula','Tshela','Seke-Banza','Luozi','Songololo','Bangu','Mbanza-Ngungu','Kasangulu','Madimba','Inkisi','Kimvula','Autre'],
        'Kwango':['Kenge','Feshi','Kahemba','Kasongo-Lunda','Popokabaka','Autre'],
        'Kwilu':['Bandundu','Bagata','Kikwit','Bulungu','Idiofa','Mangai','Dibaya-Lubwe','Gungu','Masi-Manimba','Autre'],
        'Maï-Ndombe':['Inongo','Kiri','Oshwe','Nioki','Kulu','Kwamouth','Bolobo','Yumbi','Mushie','Autre'],
        'Equateur':['Mbandaka','Bikoro','Lukolela','Bomongo','Makanza','Basankusu','Bolomba','Ingende','Autre'],
        'Sud-Ubangi':['Gemena','Budjala','Kungu','Libenge','Zongo','Autre'],
        'Nord-Ubangi':['Gbadolite','Mobayi-Mbongo','Yakoma','Businga','Bosobolo','Autre'],
        'Mongala':['Lisala','Bumba','Bongandanga','Autre'],
        'Tshuapa':['Boende','Befale','Djolu','Ikela','Bokungu','Monkoto','Autre'],
        'Tshopo':['Kisangani','Ubundu','Opala','Isangi','Yangambi','Yahuma','Basoko','Banalia','Bafwasende','Autre'],
        'Bas-Uele':['Buta','Aketi','Bondo','Ango','Poko','Bambesa','Dingila','Autre'],
        'Haut-Uele':['Isiro','Rungu','Niangara','Dungu','Aba','Faradje','Watsa','Wamba','Autre'],
        'Ituri':['Bunia','Irumu','Mambasa','Mongwalu','Djugu','Mahagi','Aru','Ariwara','Ingbokolo','Autre'],
        'Nord-Kivu':['Goma','Nyiragongo','Masisi','Lubero','Oïcha','Beni','Butembo','Rutshuru','Autre'],
        'Sud-Kivu':['Bukavu','Kabare','Shabunda','Kalehe','Idjwi','Walungu','Uvira','Fizi','Baraka','Mwenga','Kamitunga','Autre'],
        'Maniema':['Kindu','Kailo','Punia','Lubutu','Pangi','Kalima','Kabambare','Namoya','Kasongo','Kibomba','Autre'],
        'Haut-Katanga':['Lubumbashi','Kipushi','Sakania','Kambove','Likasi','Kasenga','Mitwaba','Pweto','Autre'],
        'Lualaba':['Kolwezi','Mutshatsha','Lududi','Kasaji','Dilolo','Sandoa','Kapanga','Autre'],
        'Haut-Lomami':['Kamina','Kaniama','Kabongo','Malemba-Nkulu','Bukama','Autre'],
        'Tanganyika':['Kalemie','Kaoze','Moba','Monono','Kabalo','Kangolo','Nyunzu','Autre'],
        'Lomami':['Kabinda','Mwene-Ditu','Luilu','Kamiji','Ngandajika','Lubao','Autre'],
        'Kasaï-Oriental':['Mbuji-Mayi','Tshilenge','Lukalaba','Miabi','Kabeya-Kamwanga','Lupatapata','Katanda','Autre'],
        'Sankuru':['Lusambo','Lodja','Bena-Dibele','Kole','Lomela','Katako-Kombe','Lubefu','Tshumbe','Autre'],
        'Kasaï-Central':['Kananga','Dibaya','Tshimbulu','Luiza','Kazumba','Demba','Dimbelenge','Autre'],
        'Kasaï':['Tshikapa','Kamonia','Luebo','Ilebo','Mweka','Dekese','Autre']
    };

    function populateCountryLists() {
        ['nationalite-origine','pays-naissance','pays-origine','pays-residence'].forEach(function (id) {
            const sel = document.getElementById(id);
            if (!sel) return;
            countries.forEach(function (c) {
                const opt = document.createElement('option');
                opt.value = c;
                opt.textContent = c;
                if (c === 'République Démocratique du Congo') opt.selected = true;
                sel.appendChild(opt);
            });
        });
    }

    function showStep(idx) {
        formSteps.forEach(function (s, i) { s.classList.toggle('active', i === idx); });
        updateProgress(idx);
        updateButtons(idx);
        setTimeout(pfNotifyParentHeight, 80);
    }

    function updateProgress(idx) {
        progressSteps.forEach(function (s, i) {
            s.classList.toggle('completed', i < idx);
            s.classList.toggle('active', i === idx);
            if (i > idx) s.classList.remove('active', 'completed');
        });
        progressFill.style.width = (idx / (formSteps.length - 1)) * 100 + '%';
    }

    function updateButtons(idx) {
        prevBtn.style.display = idx > 0 ? 'inline-flex' : 'none';
        const hasPP = document.querySelector('input[name="has-passport"]:checked');
        if (idx === 0 && hasPP && hasPP.value === 'oui') {
            nextBtn.style.display = 'none';
            renewBtn.style.display = 'inline-flex';
        } else {
            nextBtn.style.display = idx < formSteps.length - 1 ? 'inline-flex' : 'none';
            renewBtn.style.display = 'none';
        }
        submitBtn.style.display = idx === formSteps.length - 1 ? 'inline-flex' : 'none';
    }

    function validateStep(idx) {
        const step = formSteps[idx];
        const inputs = step.querySelectorAll('input[required], select[required]');
        let valid = true;
        inputs.forEach(function (inp) {
            if (inp.disabled || inp.style.display === 'none') return;
            const ok = inp.type === 'radio'
                ? !!form.querySelector('input[name="' + inp.name + '"]:checked')
                : !!String(inp.value || '').trim();
            inp.style.borderColor = ok ? '' : 'var(--danger)';
            if (!ok) valid = false;
        });
        if (step.querySelector('[data-pf-dial]') && window.pfDialOk && !window.pfDialOk(true)) valid = false;
        if (idx === 0) {
            const email = document.getElementById('email');
            const ce = document.getElementById('confirm-email');
            const ee = document.getElementById('email-error');
            const nif = document.getElementById('nif');
            const ne = document.getElementById('nif-error');
            const nue = document.getElementById('nif-unknown-error');
            if (nue) nue.style.display = 'none';
            if (email.value !== ce.value) {
                ee.style.display = 'flex';
                ce.style.borderColor = 'var(--danger)';
                valid = false;
            } else {
                ee.style.display = 'none';
            }
            nif.value = String(nif.value || '').toUpperCase().replace(/\s+/g, '');
            if (!/^[A-Z]\d{7}[A-Z]$/.test(nif.value)) {
                ne.style.display = 'flex';
                nif.style.borderColor = 'var(--danger)';
                valid = false;
            } else {
                ne.style.display = 'none';
            }
        }
        if (!valid) {
            step.classList.remove('shake-error');
            void step.offsetWidth;
            step.classList.add('shake-error');
        }
        return valid;
    }

    function checkNifInRegistry() {
        const nif = document.getElementById('nif');
        const emailEl = document.getElementById('email');
        const nue = document.getElementById('nif-unknown-error');
        const val = String((nif && nif.value) || '').toUpperCase().replace(/\s+/g, '');
        const email = String((emailEl && emailEl.value) || '').trim().toLowerCase();
        if (!email) {
            if (nue) {
                nue.textContent = 'Indiquez d’abord l’adresse e-mail utilisée lors de votre demande NIF.';
                nue.style.display = 'flex';
            }
            if (emailEl) emailEl.style.borderColor = 'var(--danger)';
            return Promise.resolve(false);
        }
        if (emailEl) emailEl.style.borderColor = '';
        const qs = 'ajax=check_nif&nif=' + encodeURIComponent(val) + '&email=' + encodeURIComponent(email);
        return fetch('/passeport-credit.php?' + qs, {
            credentials: 'same-origin',
            cache: 'no-store'
        }).then(function (res) { return res.json(); }).then(function (data) {
            if (data && data.exists && data.match) {
                if (nue) {
                    nue.textContent = '';
                    nue.style.display = 'none';
                }
                if (nif) nif.style.borderColor = '';
                if (window.pfPayCtl && typeof window.pfPayCtl.applyAutoFromNif === 'function') {
                    window.pfPayCtl.applyAutoFromNif(data);
                }
                return true;
            }
            if (nue) {
                nue.textContent = (data && data.message) || 'Ce NIF ne correspond pas à cet e-mail ou n’existe pas chez Paisible Fly.';
                nue.style.display = 'flex';
            }
            if (nif) nif.style.borderColor = 'var(--danger)';
            return false;
        }).catch(function () {
            if (nue) {
                nue.textContent = 'Impossible de vérifier le NIF pour le moment. Réessayez.';
                nue.style.display = 'flex';
            }
            return false;
        });
    }

    const sectionEmojis = { Demande: '📝', Identité: '👤', Caractéristiques: '👁', Origine: '🌍', Parents: '👨‍👩‍👧', Contact: '📞' };

    function cleanLabel(text) {
        return String(text || '')
            .replace(/\s*★/g, '')
            .replace(/[\u{1F300}-\u{1FFFF}]/gu, '')
            .replace(/[\u{2600}-\u{26FF}]/gu, '')
            .replace(/[\u{2700}-\u{27BF}]/gu, '')
            .trim();
    }

    function generateSummary() {
        const summaryDiv = document.getElementById('summary');
        summaryDiv.innerHTML = '';
        const fd = new FormData(form);
        const sections = {
            Demande: ['email', 'doc-type', 'has-passport', 'passport-number', 'request-type', 'localisation', 'deja-paye', 'nif'],
            Identité: ['nom', 'post-nom', 'prenom', 'sexe', 'nationalite-actuelle', 'date-naissance', 'lieu-naissance', 'nationalite-origine', 'pays-naissance', 'etat-civil', 'profession', 'groupe-ethique'],
            Caractéristiques: ['couleur-yeux', 'taille', 'signe-particulier'],
            Origine: ['pays-origine', 'province', 'territoire', 'secteur'],
            Parents: ['pere-nom', 'pere-postnom', 'pere-prenom', 'mere-nom', 'mere-postnom', 'mere-prenom'],
            Contact: ['contact-email', 'telephone', 'pays-residence', 'adresse-residence']
        };
        Object.keys(sections).forEach(function (sec) {
            const items = [];
            sections[sec].forEach(function (name) {
                const val = fd.get(name);
                if (!val) return;
                let label = name;
                try {
                    const el = form.querySelector('[name="' + name + '"]');
                    label = cleanLabel(el.closest('.input-group').querySelector('label').textContent);
                } catch (e) {}
                items.push('<div class="summary-item"><span class="s-label">' + label + '</span><span class="s-value">' + val + '</span></div>');
            });
            if (!items.length) return;
            summaryDiv.innerHTML += '<div class="summary-section"><div class="summary-section-title">' + (sectionEmojis[sec] || '') + ' ' + sec + '</div>' + items.join('') + '</div>';
        });
    }

    document.getElementById('province').addEventListener('change', function () {
        const sel = document.getElementById('territoire');
        const oldInput = document.getElementById('territoire-autre-input');
        if (oldInput) oldInput.remove();
        sel.style.display = 'block';
        sel.disabled = false;
        sel.setAttribute('name', 'territoire');
        sel.innerHTML = '<option value="">Sélectionnez un territoire...</option>';
        (territories[this.value] || []).forEach(function (t) {
            const o = document.createElement('option');
            o.value = t;
            o.textContent = t;
            sel.appendChild(o);
        });
    });

    document.getElementById('territoire-group').addEventListener('change', function (e) {
        if (e.target.id === 'territoire' && e.target.value === 'Autre') {
            const existing = document.getElementById('territoire-autre-input');
            if (existing) existing.remove();
            const inp = document.createElement('input');
            inp.type = 'text';
            inp.name = 'territoire';
            inp.id = 'territoire-autre-input';
            inp.placeholder = 'Précisez votre territoire';
            inp.required = true;
            e.target.removeAttribute('name');
            e.target.required = false;
            e.target.style.display = 'none';
            e.target.after(inp);
            inp.focus();
        }
    });

    form.querySelectorAll('input[name="has-passport"]').forEach(function (r) {
        r.addEventListener('change', function () {
            const pg = document.getElementById('passport-number-group');
            const pni = document.getElementById('passport-number');
            const rt = document.getElementById('request-type');
            if (this.value === 'oui') {
                pg.style.display = 'block';
                pni.required = true;
                rt.value = 'Rénouvellement';
                nextBtn.style.display = 'none';
                renewBtn.style.display = 'inline-flex';
            } else {
                pg.style.display = 'none';
                pni.required = false;
                pni.value = '';
                rt.value = 'Nouveau';
                nextBtn.style.display = 'inline-flex';
                renewBtn.style.display = 'none';
            }
            setTimeout(pfNotifyParentHeight, 60);
        });
    });

    renewBtn.addEventListener('click', function () {
        if (!pfGoIframe('rendez-vous')) {
            window.location.href = '/rendez-vous.php?from=iframe';
        }
    });

    const nifLink = document.getElementById('nif-obtain-link');
    if (nifLink) {
        nifLink.addEventListener('click', function (e) {
            if (PF_IN_IFRAME || (window.parent && window.parent !== window)) {
                e.preventDefault();
                if (!pfGoIframe('nif')) {
                    window.location.href = '/nif.php?from=iframe';
                }
            }
        });
    }

    nextBtn.addEventListener('click', function () {
        if (!validateStep(currentStep)) return;
        if (currentStep === 0) {
            nextBtn.disabled = true;
            const prevLabel = nextBtn.textContent;
            nextBtn.textContent = 'Vérification NIF…';
            checkNifInRegistry().then(function (ok) {
                nextBtn.disabled = false;
                nextBtn.textContent = prevLabel;
                if (!ok) {
                    formSteps[0].classList.remove('shake-error');
                    void formSteps[0].offsetWidth;
                    formSteps[0].classList.add('shake-error');
                    return;
                }
                currentStep++;
                if (currentStep === 5) {
                    document.getElementById('contact-email').value = document.getElementById('email').value;
                }
                if (currentStep === formSteps.length - 1) generateSummary();
                showStep(currentStep);
                try { window.scrollTo({ top: 0, behavior: 'smooth' }); } catch (e2) {}
            });
            return;
        }
        currentStep++;
        if (currentStep === 5) {
            document.getElementById('contact-email').value = document.getElementById('email').value;
        }
        if (currentStep === formSteps.length - 1) {
            generateSummary();
            if (window.pfPayCtl && typeof window.pfPayCtl.refreshPayInfos === 'function') {
                window.pfPayCtl.refreshPayInfos();
            }
        }
        showStep(currentStep);
        try { window.scrollTo({ top: 0, behavior: 'smooth' }); } catch (e) {}
    });

    prevBtn.addEventListener('click', function () {
        if (currentStep > 0) {
            currentStep--;
            showStep(currentStep);
            try { window.scrollTo({ top: 0, behavior: 'smooth' }); } catch (e) {}
        }
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!validateStep(currentStep)) {
            form.classList.remove('shake-error');
            void form.offsetWidth;
            form.classList.add('shake-error');
            return;
        }
        if (window.pfPayCtl && typeof window.pfPayCtl.validateProofForSubmit === 'function') {
            if (!window.pfPayCtl.validateProofForSubmit()) {
                form.classList.remove('shake-error');
                void form.offsetWidth;
                form.classList.add('shake-error');
                return;
            }
        }
        submitBtn.disabled = true;
        submitBtn.textContent = 'Vérification NIF…';
        checkNifInRegistry().then(function (ok) {
            if (!ok) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Soumettre la demande';
                return;
            }
            const rtField = document.getElementById('request-type');
            const hasPass = (form.querySelector('input[name="has-passport"]:checked') || {}).value;
            if (rtField && !rtField.value) {
                rtField.value = hasPass === 'oui' ? 'Rénouvellement' : 'Nouveau';
            }
            const fd = new FormData(form);
            if (!fd.get('from_iframe') && PF_IN_IFRAME) {
                fd.set('from_iframe', '1');
            }
            savedFormData = fd;
            savedRef = null;
            savedPdfUrl = null;
            submitBtn.textContent = 'Envoi en cours...';

            fetch(FORM_ACTION, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (res) {
                    return res.text().then(function (text) {
                        var data = null;
                        try {
                            data = text ? JSON.parse(text) : null;
                        } catch (err) {
                            data = null;
                        }
                        return { ok: res.ok, status: res.status, data: data, raw: text };
                    });
                })
                .then(function (result) {
                    if (result.ok && result.data && result.data.success) {
                        savedRef = String(result.data.code || '').toUpperCase();
                        savedPdfUrl = result.data.pdf_url || ('/passeport-credit.php?download_pdf=' + encodeURIComponent(savedRef));
                        if (!/^PC-\d{3}-\d{3}$/.test(savedRef)) {
                            alert('Référence dossier invalide. Contactez l’agence.');
                            submitBtn.disabled = false;
                            submitBtn.textContent = 'Soumettre la demande';
                            return;
                        }
                        form.style.display = 'none';
                        var prog = document.querySelector('.progress-wrapper');
                        if (prog) prog.style.display = 'none';
                        var shell = document.querySelector('.form-container');
                        if (shell) shell.classList.add('is-thanks');
                        thankYouMsg.style.display = 'block';
                        thankYouMsg.classList.add('is-on');
                        const paid = !!result.data.declared_paid;
                        const priceShown = String(result.data.price || pfServicePriceLabel() || '250 USD');
                        const tyMsg = document.getElementById('ty-message');
                        if (tyMsg) {
                            tyMsg.textContent = paid
                                ? 'Nous avons bien reçu votre formulaire et votre preuve de paiement. Un e-mail avec le PDF vous a été envoyé — veuillez l’imprimer.'
                                : ('Nous avons bien reçu votre formulaire. Un e-mail avec le PDF vous a été envoyé — veuillez l’imprimer. Votre dossier ne sera considéré qu’après règlement des frais (' + priceShown + '), sinon il sera rejeté automatiquement.');
                        }
                        const refDisplay = document.getElementById('ty-ref');
                        if (refDisplay) {
                            refDisplay.textContent = savedRef;
                            refDisplay.classList.remove('is-revealed');
                            void refDisplay.offsetWidth;
                            refDisplay.classList.add('is-revealed');
                        }
                        const pdfBtn = document.getElementById('pdf-btn');
                        if (pdfBtn) {
                            pdfBtn.href = savedPdfUrl;
                            pdfBtn.setAttribute('download', 'Formulaire-Passeport-a-credit-' + savedRef + '.pdf');
                            pdfBtn.style.display = 'inline-flex';
                            pdfBtn.style.visibility = 'visible';
                        }
                        const mailHint = document.getElementById('ty-mail-hint');
                        if (mailHint) {
                            mailHint.textContent = result.data.mail_client === false
                                ? 'Si vous ne recevez pas l’e-mail, téléchargez le PDF ci-dessous.'
                                : 'PDF joint à votre e-mail — téléchargez-le aussi ici.';
                        }
                        spawnConfetti();
                        pfPulseHeight();
                        try { window.scrollTo(0, 0); } catch (e) {}
                    } else {
                        var msg = (result.data && result.data.message) ? String(result.data.message) : '';
                        if (!msg || msg === '?' || msg.length < 3) {
                            var raw = (result.raw || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
                            msg = raw
                                ? ('Erreur serveur (' + result.status + ') : ' + raw.slice(0, 220))
                                : "Une erreur s'est produite lors de la soumission. Veuillez réessayer.";
                        }
                        alert(msg);
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Soumettre la demande';
                    }
                })
                .catch(function () {
                    alert('Erreur réseau. Veuillez vérifier votre connexion et réessayer.');
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Soumettre la demande';
                });
        });
    });

    function spawnConfetti() {
        const box = document.getElementById('pf-confetti');
        if (!box) return;
        box.innerHTML = '';
        const colors = ['#007FFF', '#F7D618', '#CE1021', '#0D1B3E', '#28a745'];
        for (let i = 0; i < 28; i++) {
            const el = document.createElement('i');
            el.style.left = (Math.random() * 100) + '%';
            el.style.background = colors[i % colors.length];
            el.style.animationDuration = (1.4 + Math.random() * 1.6) + 's';
            el.style.animationDelay = (Math.random() * 0.35) + 's';
            box.appendChild(el);
        }
        setTimeout(function () { box.innerHTML = ''; }, 3200);
    }

    const copyBtn = document.getElementById('ty-copy-btn');
    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            const code = (document.getElementById('ty-ref') || {}).textContent || '';
            if (!code || code === '—') return;
            const done = function () {
                copyBtn.textContent = 'Copié !';
                copyBtn.classList.add('copied');
                setTimeout(function () {
                    copyBtn.textContent = 'Copier';
                    copyBtn.classList.remove('copied');
                }, 1600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).then(done).catch(function () {
                    window.prompt('Copiez la référence :', code);
                });
            } else {
                window.prompt('Copiez la référence :', code);
                done();
            }
        });
    }

    document.getElementById('back-home-btn').addEventListener('click', function () {
        try {
            if (window.parent && window.parent !== window && typeof window.parent.showHome === 'function') {
                window.parent.showHome();
                return;
            }
        } catch (e) {}
        window.location.href = '/';
    });

    document.getElementById('pdf-btn').addEventListener('click', function (e) {
        if (!savedPdfUrl && savedRef) {
            savedPdfUrl = '/passeport-credit.php?download_pdf=' + encodeURIComponent(savedRef);
        }
        if (!savedPdfUrl) {
            e.preventDefault();
            alert('PDF non disponible. Conservez votre numéro de dossier et contactez l’agence.');
            return;
        }
        this.href = savedPdfUrl;
    });

    const locSel = document.getElementById('localisation');
    const locWarn = document.getElementById('localisation-warn');
    const paySel = document.getElementById('deja-paye');
    const payOui = document.getElementById('paye-info-oui');
    const payNon = document.getElementById('paye-info-non');
    const payPriceLabel = document.getElementById('paye-price-label');

    /* Kinshasa = tarifs passeport.php ; autre lieu = tarifs province */
    const PF_PRICES = {
        kinshasa: { basic: 230, standard: 170, premium: 300, credit: 200 },
        province: { basic: 250, standard: 200, premium: 350, credit: 200 }
    };
    const PF_PLAN = 'credit';

    function pfServicePriceLabel() {
        const loc = locSel ? String(locSel.value || '') : '';
        if (!loc) return '—';
        const table = (loc === 'Kinshasa') ? PF_PRICES.kinshasa : PF_PRICES.province;
        return String(table[PF_PLAN] || table.basic) + ' USD';
    }

    function pfUpdatePayPriceUi() {
        const label = pfServicePriceLabel();
        if (payPriceLabel) payPriceLabel.textContent = label;
    }

    function pfRefreshPayInfos() {
        pfUpdatePayPriceUi();
        if (window.pfPayCtl && typeof window.pfPayCtl.refreshPayInfos === 'function') {
            window.pfPayCtl.refreshPayInfos();
        } else {
            const v = paySel ? paySel.value : '';
            if (payOui) payOui.hidden = v !== 'oui';
            if (payNon) payNon.hidden = v !== 'non';
            setTimeout(pfNotifyParentHeight, 60);
        }
    }

    if (typeof pfBindPasseportPay === 'function') {
        window.pfPayCtl = pfBindPasseportPay({
            priceLabelFn: pfServicePriceLabel,
            onHeight: pfNotifyParentHeight
        });
    }

    if (locSel && locWarn) {
        locSel.addEventListener('change', function () {
            locWarn.hidden = this.value !== 'Aucun sur la liste';
            pfRefreshPayInfos();
        });
    }
    pfUpdatePayPriceUi();
    pfRefreshPayInfos();

    populateCountryLists();
    showStep(0);
    window.addEventListener('load', pfNotifyParentHeight);
    window.addEventListener('resize', pfNotifyParentHeight);
    setTimeout(pfNotifyParentHeight, 300);
    setTimeout(pfNotifyParentHeight, 1000);
});
</script>
<script src="/assets/js/pf-visitors.js?v=20260802v" defer></script>
<?php pf_dial_script(); ?>
</body>
</html>
