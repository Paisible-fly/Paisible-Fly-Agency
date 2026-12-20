<?php
$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');
$pfWorkEmbed = (isset($_GET['embed']) && (string) $_GET['embed'] === 'work')
    || (isset($_POST['embed']) && (string) $_POST['embed'] === 'work');
$formQuery = [];
if ($pfInIframe) {
    $formQuery[] = 'from=iframe';
}
if ($pfWorkEmbed) {
    $formQuery[] = 'embed=work';
}
$formAction = '/nif' . ($formQuery !== [] ? '?' . implode('&', $formQuery) : '');
$pfAgentRaw = strtoupper(trim((string) ($_POST['agent_code'] ?? $_GET['agent'] ?? '')));
$pfAgentCode = preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfAgentRaw) ? $pfAgentRaw : '';

if (isset($_GET['pdf']) && (string) $_GET['pdf'] !== '') {
    require_once __DIR__ . '/includes/PfNifStore.php';
    $pdfCode = PfNifStore::normalizeCode((string) $_GET['pdf']);
    $pdfSafe = preg_replace('/[^A-Z0-9\-]/', '', $pdfCode) ?: '';
    $pdfFile = $pdfSafe !== '' ? PfNifStore::dataDir() . '/pdf/' . $pdfSafe . '-recap.pdf' : '';
    if ($pdfFile === '' || !is_file($pdfFile)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'PDF introuvable.';
        exit;
    }
    header('Content-Type: application/pdf');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Content-Disposition: attachment; filename="Demande-NIF-' . $pdfSafe . '.pdf"');
    header('Content-Length: ' . (string) filesize($pdfFile));
    readfile($pdfFile);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_once __DIR__ . '/includes/PfNifStore.php';
    header('Content-Type: text/html; charset=UTF-8');
    $fail = static function (string $message): void {
        http_response_code(422);
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Demande NIF</title></head><body style="font-family:Poppins,sans-serif;padding:32px"><p>'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '</p><p><a href="javascript:history.back()">Retour</a></p></body></html>';
        exit;
    };
    $photo = $_FILES['photo_client'] ?? null;
    if (!is_array($photo) || (int) ($photo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $fail('La photo est obligatoire.');
    }
    $piece = $_FILES['capture_piece'] ?? null;
    if (!is_array($piece) || (int) ($piece['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $fail('La photo de la pièce d’identité est obligatoire.');
    }
    $nom = trim((string) ($_POST['Nom'] ?? ''));
    $postnom = trim((string) ($_POST['PostNom'] ?? ''));
    $prenom = trim((string) ($_POST['Prenom'] ?? ''));
    $email = strtolower(trim((string) ($_POST['Email'] ?? '')));
    if ($nom === '' || $prenom === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $fail('Complétez le nom, le prénom et un e-mail valide.');
    }
    $province = trim((string) ($_POST['Province'] ?? ''));
    if ($province === 'Autre') {
        $autre = trim((string) ($_POST['AutreProvince'] ?? ''));
        if ($autre !== '') {
            $province = $autre;
        }
    }
    require_once __DIR__ . '/includes/pf-dial-widget.php';
    try {
        $telephone = pf_dial_normalize($_POST, 'Telephone');
    } catch (RuntimeException $e) {
        $fail($e->getMessage());
    }
    $paid = (string) ($_POST['frais_paye'] ?? '') === '1';
    $payload = [
        'nom' => $nom,
        'postnom' => $postnom,
        'prenom' => $prenom,
        'sexe' => trim((string) ($_POST['Sexe'] ?? '')),
        'email' => $email,
        'telephone' => $telephone,
        'lieu_naissance' => trim((string) ($_POST['LieuNaissance'] ?? '')),
        'date_naissance' => trim((string) ($_POST['DateNaissance'] ?? '')),
        'etat_civil' => trim((string) ($_POST['EtatCivil'] ?? '')),
        'nationalite' => trim((string) ($_POST['Nationalite'] ?? '')),
        'nb_charge' => trim((string) ($_POST['NbCharge'] ?? '')),
        'province' => $province,
        'ville' => trim((string) ($_POST['Ville'] ?? '')),
        'commune' => trim((string) ($_POST['Commune'] ?? '')),
        'quartier' => trim((string) ($_POST['Quartier'] ?? '')),
        'avenue' => trim((string) ($_POST['Avenue'] ?? '')),
        'type_piece' => trim((string) ($_POST['TypePiece'] ?? '')),
        'numero_piece' => trim((string) ($_POST['NumPiece'] ?? '')),
        'lieu_delivrance' => trim((string) ($_POST['LieuDelivrance'] ?? '')),
        'date_delivrance' => trim((string) ($_POST['DateDelivrance'] ?? '')),
        'nom_pere' => trim((string) ($_POST['NomPere'] ?? '')),
        'nom_mere' => trim((string) ($_POST['NomMere'] ?? '')),
        'frais_paye' => $paid ? '1' : '0',
        'paiement' => $paid ? 'déclaré payé' : 'non payé',
        'objet' => 'Demande NIF',
        'agent_code' => $pfAgentCode,
    ];
    try {
        $code = PfNifStore::generateCode();
        $photoPath = PfNifStore::saveUploadedPhoto($code, $photo);
        $piecePath = PfNifStore::saveUploadedPiece($code, $piece);
        $payload['photo_path'] = $photoPath;
        if ($paid && isset($_FILES['preuve_paiement']) && is_array($_FILES['preuve_paiement']) && (int) ($_FILES['preuve_paiement']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $payload['preuve_paiement_path'] = PfNifStore::saveUploadedProof($code, $_FILES['preuve_paiement']);
        }
        $pdfPath = PfNifStore::ensureRecapPdf($code, $payload);
        PfNifStore::insert($code, $payload, $piecePath, $pdfPath, false);
    } catch (Throwable $e) {
        $fail('Envoi impossible. Réessayez dans un instant.');
    }
    $safe = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
    $back = htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8');
    $pdfName = 'Demande-NIF-' . (preg_replace('/[^A-Z0-9\-]/', '', $code) ?: 'demande') . '.pdf';
    $pdfHref = htmlspecialchars('/nif/?pdf=' . rawurlencode($code), ENT_QUOTES, 'UTF-8');
    $pdfNameAttr = htmlspecialchars($pdfName, ENT_QUOTES, 'UTF-8');
    $thanks = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Demande NIF reçue</title>'
        . '<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">'
        . '<style>'
        . 'html,body{height:100%;margin:0}'
        . 'body{min-height:100vh;box-sizing:border-box;display:flex;align-items:center;justify-content:center;padding:32px 16px;font-family:Poppins,sans-serif;background:transparent}'
        . '.merci{width:min(560px,100%);box-sizing:border-box;background:#fff;border-radius:22px;padding:32px 22px;box-shadow:0 18px 45px rgba(17,24,39,.08);text-align:center}'
        . '.ok{width:64px;height:64px;margin:0 auto 14px;border-radius:50%;background:#d1fae5;color:#047857;display:grid;place-items:center;font-size:32px;font-weight:800}'
        . 'h1{margin:0 0 10px;color:#f93835;font-size:clamp(22px,5vw,28px)}'
        . 'p{margin:0;color:#5c5c5c;font-size:15px;line-height:1.55}'
        . '.code{margin:16px auto 0;font-size:clamp(22px,5vw,28px);font-weight:800;letter-spacing:.04em;color:#0b3d6e}'
        . '.actions{display:flex;justify-content:space-between;gap:12px;margin-top:22px}'
        . '.actions a{flex:1;display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:12px 10px;border-radius:999px;color:#fff;text-decoration:none;font-weight:700;font-size:14px}'
        . '.back{background:#475569}'
        . '.pdf{background:#b91c1c}'
        . '@media (max-width:420px){.merci{padding:28px 14px}.actions a{font-size:13px;padding:12px 8px}}'
        . '</style></head><body><div class="merci">'
        . '<div class="ok">✓</div>'
        . '<h1>Demande reçue</h1>'
        . '<p>Conservez votre code <strong>' . $safe . '</strong>. Dans 24 heures, votre numéro NIF sera disponible.</p>'
        . '<div class="code">' . $safe . '</div>'
        . '<div class="actions">'
        . '<a class="back" href="' . $back . '">Retour</a>'
        . '<a class="pdf" id="nif-pdf-dl" href="' . $pdfHref . '" download="' . $pdfNameAttr . '">Télécharger PDF</a>'
        . '</div></div>'
        . '<script>try{if(window.parent&&window.parent!==window){window.parent.postMessage({type:"pf-iframe-height",height:Math.max(document.documentElement.scrollHeight,window.innerHeight)},"*");}}catch(e){}</script>'
        . '<script>(function(){var a=document.getElementById("nif-pdf-dl");if(!a)return;a.addEventListener("click",function(e){e.preventDefault();var name=a.getAttribute("download")||"Demande-NIF.pdf";fetch(a.href,{credentials:"same-origin",cache:"no-store"}).then(function(r){var type=r.headers.get("content-type")||"";if(!r.ok||type.indexOf("pdf")===-1)throw new Error("pdf");return r.blob();}).then(function(blob){var url=URL.createObjectURL(blob);var link=document.createElement("a");link.href=url;link.download=name;document.body.appendChild(link);link.click();link.remove();setTimeout(function(){URL.revokeObjectURL(url);},2500);}).catch(function(){window.location.href=a.href;});});})();</script>'
        . '</body></html>';
    if (!function_exists('fastcgi_finish_request')) {
        ignore_user_abort(true);
        header('Connection: close');
        header('Content-Length: ' . (string) strlen($thanks));
    }
    echo $thanks;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        @ob_flush();
        @flush();
    }
    try {
        PfNifStore::afterSave($code, $payload, is_string($pdfPath) ? $pdfPath : '', is_string($piecePath) ? $piecePath : '', (string) ($payload['photo_path'] ?? ''));
    } catch (Throwable $e) {
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <title>Demande NIF — Agence Paisible Fly</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
  <script src="/assets/js/pf-passeport-thanks-loader.js"></script>
  <style>
    :root {
      --accent: #f93835;
      --accent-soft: rgba(249, 56, 53, 0.12);
      --accent-strong: #d92623;
      --navy: #0b3d6e;
      --muted: #5c5c5c;
      --border: rgba(26, 26, 26, 0.12);
      --shadow: 0 18px 45px rgba(17, 24, 39, 0.08);
      --radius-lg: 22px;
      --radius-md: 14px;
      --radius-pill: 999px;
      --safe-bottom: env(safe-area-inset-bottom, 0px);
    }
    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; }
    body {
      margin: 0;
      min-height: 100vh;
      font-family: 'Poppins', sans-serif;
      color: #1a1a1a;
      background:
        radial-gradient(circle at 12% 8%, rgba(249, 56, 53, 0.14), transparent 42%),
        radial-gradient(circle at 88% 92%, rgba(11, 61, 110, 0.12), transparent 46%),
        linear-gradient(145deg, #fff7f2 0%, #fdeef0 45%, #f6f8ff 100%);
      padding: clamp(20px, 4vw, 48px) clamp(12px, 4vw, 28px) calc(72px + var(--safe-bottom));
      overflow-x: hidden;
      -webkit-tap-highlight-color: transparent;
    }
    .page {
      max-width: 960px;
      margin: 0 auto;
      position: relative;
      z-index: 1;
      animation: pageIn .55s ease both;
    }
    @keyframes pageIn {
      from { opacity: 0; transform: translateY(14px); }
      to { opacity: 1; transform: translateY(0); }
    }
    @keyframes riseIn {
      from { opacity: 0; transform: translateY(18px); }
      to { opacity: 1; transform: translateY(0); }
    }
    @keyframes softPulse {
      0%, 100% { transform: scale(1); }
      50% { transform: scale(1.03); }
    }
    .page-title-bar {
      text-align: center;
      margin-bottom: 28px;
      padding-bottom: 20px;
      border-bottom: 2px solid rgba(249, 56, 53, 0.15);
      animation: riseIn .6s ease both;
    }
    .page-title-bar h1 {
      margin: 0;
      font-size: clamp(22px, 4vw, 30px);
      font-weight: 700;
      letter-spacing: .05em;
      text-transform: uppercase;
      color: var(--navy);
    }
    .page-title-bar p {
      margin: 8px auto 0;
      max-width: 34rem;
      font-size: 14px;
      color: var(--muted);
      line-height: 1.6;
    }
    .outer-card, .card {
      background: #fff;
      border-radius: var(--radius-lg);
      box-shadow: var(--shadow);
      border: 1px solid rgba(255, 255, 255, .65);
    }
    .outer-card {
      padding: clamp(16px, 4vw, 26px);
      margin-bottom: 24px;
      animation: riseIn .65s ease .08s both;
    }
    .card {
      padding: clamp(18px, 4vw, 28px);
      margin-bottom: 22px;
      animation: riseIn .55s ease both;
      transition: transform .2s ease, box-shadow .2s ease;
    }
    .card:nth-of-type(1) { animation-delay: .1s; }
    .card:nth-of-type(2) { animation-delay: .16s; }
    .card:nth-of-type(3) { animation-delay: .22s; }
    .card:hover {
      transform: translateY(-2px);
      box-shadow: 0 22px 48px rgba(17, 24, 39, 0.1);
    }
    .card-header {
      display: flex;
      align-items: flex-start;
      gap: 14px;
      margin-bottom: 20px;
    }
    .chip {
      flex-shrink: 0;
      width: 42px;
      height: 42px;
      border-radius: 14px;
      display: grid;
      place-items: center;
      background: var(--accent-soft);
      color: var(--accent);
      font-size: 18px;
    }
    .card-title { margin: 0; font-size: 17px; font-weight: 600; color: #151515; }
    .card-desc { margin: 4px 0 0; font-size: 13px; color: var(--muted); line-height: 1.5; }
    .grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 18px;
    }
    .two-col {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 22px;
    }
    .field { margin-bottom: 16px; min-width: 0; }
    label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      color: #333;
      margin-bottom: 6px;
    }
    label .req {
      color: var(--accent);
      margin-left: 2px;
    }
    input[type="text"],
    input[type="email"],
    input[type="tel"],
    input[type="number"],
    input[type="date"],
    input[type="file"],
    select {
      width: 100%;
      max-width: 100%;
      border: 1px solid var(--border);
      border-radius: var(--radius-md);
      padding: 12px 14px;
      font-family: inherit;
      font-size: 16px; /* évite le zoom iOS */
      outline: none;
      background: #fafafa;
      transition: border-color .2s, box-shadow .2s, background .2s;
      appearance: auto;
      -webkit-appearance: auto;
    }
    select {
      min-height: 48px;
      background-image: linear-gradient(45deg, transparent 50%, #666 50%),
                        linear-gradient(135deg, #666 50%, transparent 50%);
      background-position: calc(100% - 18px) calc(50% - 3px), calc(100% - 12px) calc(50% - 3px);
      background-size: 6px 6px, 6px 6px;
      background-repeat: no-repeat;
      padding-right: 36px;
    }
    input[type="file"] {
      padding: 10px 12px;
      cursor: pointer;
      background: #fff;
    }
    input:focus, select:focus {
      border-color: var(--accent);
      box-shadow: 0 0 0 3px var(--accent-soft);
      background: #fff;
    }
    .pill-note {
      margin-top: 4px;
      padding: 10px 12px;
      border-radius: var(--radius-md);
      background: #f4f7ff;
      border: 1px dashed rgba(26, 26, 26, .15);
      font-size: 12px;
      color: var(--muted);
      line-height: 1.5;
    }
    .submit-bar {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 12px;
      margin-top: 12px;
      animation: riseIn .55s ease .28s both;
    }
    .submit-btn {
      width: min(100%, 380px);
      border: none;
      border-radius: var(--radius-pill);
      padding: 15px 28px;
      font-size: 17px;
      font-weight: 600;
      color: #fff;
      background: linear-gradient(135deg, var(--accent), var(--accent-strong));
      cursor: pointer;
      box-shadow: 0 14px 30px rgba(249, 56, 53, .35);
      font-family: inherit;
      transition: transform .15s ease, box-shadow .15s ease;
    }
    .submit-btn:hover {
      transform: translateY(-1px);
      box-shadow: 0 18px 36px rgba(249, 56, 53, .45);
    }
    .submit-btn:active { transform: scale(.985); }
    .fine-print {
      font-size: 12px;
      color: var(--muted);
      text-align: center;
      max-width: 26rem;
      line-height: 1.5;
    }
    .alert-error {
      background: #fff0f0;
      border: 1px solid var(--accent);
      border-radius: 12px;
      padding: 14px 18px;
      color: #c0392b;
      font-size: 14px;
      margin-bottom: 16px;
      animation: riseIn .4s ease both;
    }
    .merci {
      text-align: center;
      padding: clamp(28px, 6vw, 48px) clamp(14px, 4vw, 28px);
      animation: riseIn .55s ease both;
    }
    .merci .ok-ico {
      font-size: 56px;
      margin-bottom: 16px;
      animation: softPulse 1.6s ease-in-out infinite;
    }
    .merci h2 {
      margin: 0 0 12px;
      font-size: clamp(22px, 4vw, 28px);
      color: var(--accent);
    }
    .merci p { margin: 0; color: var(--muted); font-size: 15px; }
    .action-buttons {
      display: flex;
      justify-content: center;
      gap: 14px;
      margin-top: 28px;
      flex-wrap: wrap;
    }
    .btn-action {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 12px 22px;
      font-size: 15px;
      font-weight: 500;
      color: #fff;
      border: none;
      border-radius: var(--radius-pill);
      cursor: pointer;
      text-decoration: none;
      transition: transform .15s;
      font-family: inherit;
      min-height: 48px;
    }
    .btn-action:hover { transform: translateY(-1px); }
    .btn-whatsapp { background: #25d366; box-shadow: 0 10px 22px rgba(37, 211, 102, .35); }
    .btn-print { background: #111827; box-shadow: 0 10px 22px rgba(17, 24, 39, .35); }
    .ref-box {
      margin: 18px auto 8px;
      max-width: 320px;
      padding: 16px 18px;
      border-radius: 16px;
      background: linear-gradient(135deg, #eff6ff, #fff7ed);
      border: 1px solid #93c5fd;
      text-align: center;
    }
    .ref-box .lbl {
      font-size: 12px;
      font-weight: 700;
      letter-spacing: .06em;
      text-transform: uppercase;
      color: var(--navy);
    }
    .ref-box .code {
      margin-top: 6px;
      font-size: clamp(22px, 5vw, 28px);
      font-weight: 800;
      color: var(--accent);
      font-family: Consolas, ui-monospace, monospace;
      letter-spacing: .04em;
    }
    .btn-espace { background: var(--navy); box-shadow: 0 10px 22px rgba(11, 61, 110, .35); }
    .btn-cherche { background: var(--accent); box-shadow: 0 10px 22px rgba(249, 56, 53, .35); }
    .btn-pdf { background: #b91c1c; box-shadow: 0 10px 22px rgba(185, 28, 28, .3); }
    .btn-retour { background: #475569; box-shadow: 0 10px 22px rgba(71, 85, 105, .28); }
    .pf-loading {
      display: none;
      position: fixed;
      inset: 0;
      z-index: 20000;
      background: rgba(15, 23, 42, .45);
      backdrop-filter: blur(2px);
      align-items: center;
      justify-content: center;
      flex-direction: column;
      gap: 14px;
    }
    .pf-loading.is-on { display: flex; }
    .pf-loading .spin {
      width: 48px;
      height: 48px;
      border: 4px solid rgba(255,255,255,.25);
      border-top-color: #fff;
      border-radius: 50%;
      animation: pfSpin .8s linear infinite;
    }
    .pf-loading p {
      margin: 0;
      color: #fff;
      font-weight: 700;
      font-size: 15px;
    }
    @keyframes pfSpin { to { transform: rotate(360deg); } }

    .pf-pay-modal {
      display: none;
      position: fixed;
      inset: 0;
      z-index: 21000;
      background: rgba(15, 23, 42, .5);
      backdrop-filter: blur(3px);
      align-items: center;
      justify-content: center;
      padding: 18px;
      animation: pfPayFade .25s ease both;
    }
    .pf-pay-modal.is-on { display: flex; }
    @keyframes pfPayFade {
      from { opacity: 0; }
      to { opacity: 1; }
    }
    .pf-pay-dialog {
      width: min(480px, 100%);
      background: linear-gradient(180deg, #fff, #f8fafc);
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 24px 50px rgba(15, 40, 80, .28);
      overflow: hidden;
      animation: pfPayPop .32s cubic-bezier(.2,.8,.2,1) both;
    }
    .pf-pay-proof {
      display: none;
      padding: 4px 18px 8px;
      text-align: left;
    }
    .pf-pay-proof.is-on { display: block; animation: pfPayPop .28s ease both; }
    .pf-pay-proof label {
      display: block;
      font-size: 13px;
      font-weight: 700;
      color: #0b3d6e;
      margin-bottom: 8px;
    }
    .pf-pay-proof input[type="file"] {
      width: 100%;
      border: 1px dashed #94a3b8;
      border-radius: 10px;
      padding: 12px;
      background: #f8fafc;
      font-size: 13px;
      box-sizing: border-box;
    }
    .pf-pay-proof .hint {
      margin: 8px 0 0;
      font-size: 11px;
      color: #64748b;
      font-weight: 600;
      line-height: 1.4;
    }
    .pf-pay-proof-err {
      display: none;
      margin-top: 8px;
      color: #b91c1c;
      font-size: 12px;
      font-weight: 700;
    }
    .pf-pay-proof-err.is-on { display: block; }
    .pf-pay-actions.is-proof { grid-template-columns: 1fr 1.2fr; }
    .pf-pay-back {
      background: linear-gradient(135deg, #94a3b8, #64748b) !important;
      box-shadow: 0 10px 22px rgba(100, 116, 139, .28) !important;
    }
    .pf-pay-send {
      background: linear-gradient(135deg, #10b981, #047857) !important;
      box-shadow: 0 10px 22px rgba(16, 185, 129, .32) !important;
    }
    @keyframes pfPayPop {
      from { opacity: 0; transform: translateY(16px) scale(.96); }
      to { opacity: 1; transform: none; }
    }
    .pf-pay-dialog .head {
      padding: 14px 18px;
      background: linear-gradient(135deg, #0b3d6e, #1565c0);
      color: #fff;
      font-weight: 800;
      font-size: 14px;
      letter-spacing: .02em;
    }
    .pf-pay-table {
      width: 100%;
      border-collapse: collapse;
    }
    .pf-pay-table td {
      padding: 18px 18px 8px;
      font-size: 15px;
      font-weight: 700;
      color: #0f172a;
      line-height: 1.45;
      text-align: center;
    }
    .pf-pay-table .sub {
      display: block;
      margin-top: 8px;
      font-size: 12px;
      font-weight: 600;
      color: #64748b;
    }
    .pf-pay-actions {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 10px;
      padding: 8px 18px 18px;
    }
    .pf-pay-actions button {
      border: 0;
      border-radius: 10px;
      padding: 12px 14px;
      font-weight: 800;
      font-size: 14px;
      cursor: pointer;
      color: #fff;
      transition: transform .18s ease, box-shadow .18s ease;
    }
    .pf-pay-actions button:hover { transform: translateY(-2px); }
    .pf-pay-yes {
      background: linear-gradient(135deg, #10b981, #047857);
      box-shadow: 0 10px 22px rgba(16, 185, 129, .32);
    }
    .pf-pay-no {
      background: linear-gradient(135deg, #64748b, #334155);
      box-shadow: 0 10px 22px rgba(51, 65, 85, .28);
    }

    #autre-province-box { display: none; }
    #autre-province-box.is-on { display: block; animation: riseIn .35s ease both; }

    @media (max-width: 768px) {
      .grid, .two-col { grid-template-columns: 1fr; gap: 0; }
      .two-col { gap: 0; }
      .card { margin-bottom: 16px; }
      .card:hover { transform: none; }
      .page-title-bar { margin-bottom: 18px; }
      .outer-card { padding: 14px; }
      .action-buttons { flex-direction: column; align-items: stretch; }
      .btn-action { width: 100%; }
      .submit-btn { width: 100%; }
      .pf-pay-actions, .pf-pay-actions.is-proof { grid-template-columns: 1fr; }
    }
    @media (max-width: 400px) {
      body.in-iframe { padding: 8px 6px 20px !important; }
      input, select, textarea { font-size: 16px !important; }
    }

    @media (prefers-reduced-motion: reduce) {
      *, *::before, *::after {
        animation: none !important;
        transition: none !important;
      }
    }
    body.pf-embed {
      padding: 12px !important;
      background: #fff !important;
      min-height: auto;
    }
    body.pf-embed::before,
    body.pf-embed::after { display: none !important; }
    body.in-iframe {
      padding: 12px 10px 24px !important;
      background: transparent !important;
      min-height: 0;
    }
    body.in-iframe::before,
    body.in-iframe::after { display: none !important; }
    body.in-iframe .page { max-width: 960px; }
    .client-layout {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 156px;
      gap: 20px;
      align-items: start;
    }
    .photo-slot { text-align: center; }
    .photo-slot label.photo-label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      color: #333;
      margin-bottom: 6px;
      text-align: left;
    }
    .photo-box {
      position: relative;
      display: flex;
      align-items: center;
      justify-content: center;
      width: 156px;
      height: 196px;
      margin-left: auto;
      border: 1.5px dashed rgba(11, 61, 110, .35);
      border-radius: 16px;
      background: #f7f9fc;
      overflow: hidden;
      cursor: pointer;
    }
    .photo-box input[type="file"] {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      opacity: 0;
      cursor: pointer;
      padding: 0;
    }
    .photo-box img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .photo-hint {
      font-size: 12px;
      line-height: 1.35;
      color: var(--navy);
      font-weight: 600;
      padding: 8px;
      pointer-events: none;
    }
    .photo-note {
      margin: 6px 0 0;
      font-size: 11px;
      color: var(--muted);
      text-align: left;
    }
    @media (max-width: 768px) {
      .client-layout { display: contents; }
      .card:has(.photo-slot) { display: flex; flex-direction: column; }
      .card:has(.photo-slot) .photo-slot { order: -1; align-self: center; width: 156px; margin: 0 0 16px; }
      .card:has(.photo-slot) .card-header { order: 0; }
      .card:has(.photo-slot) .grid { order: 1; }
    }  </style>
</head>
<body class="<?= ($pfInIframe || $pfWorkEmbed) ? 'in-iframe' : '' ?><?= $pfWorkEmbed ? ' is-work-embed' : '' ?>">
<?php
if ($pfWorkEmbed && $pfAgentCode !== '') {
    require_once __DIR__ . '/includes/pf-work-share.php';
    pf_work_share_button('https://paisiblefly.com/nif/?agent=' . rawurlencode($pfAgentCode), 'Demande NIF');
}
?>
<div class="page">

  <div class="page-title-bar">
    <h1>Demande NIF</h1>
    <p>Complétez tous les champs avec soin. Les informations doivent correspondre à votre pièce d'identité.
       Une photo <strong>obligatoire</strong> de votre document est requise.</p>
  </div>


  <div class="outer-card">

    
    <form method="POST" enctype="multipart/form-data" id="nif-form" action="<?= htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="from_iframe" value="1">
      <input type="hidden" name="agent_code" value="<?= htmlspecialchars($pfAgentCode, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="frais_paye" id="frais_paye" value="">

      <div class="card">
        <div class="card-header">
          <div class="chip"><i class="fas fa-user"></i></div>
          <div>
            <h2 class="card-title">Informations client</h2>
            <p class="card-desc">Identité et coordonnées telles qu'elles figurent sur vos documents officiels.</p>
          </div>
        </div>
        <div class="client-layout">
        <div class="grid">          <div class="field">
            <label>Nom <span class="req">*</span></label>
            <input type="text" name="Nom" value="" required autocomplete="family-name" />
          </div>
          <div class="field">
            <label>Post-nom <span class="req">*</span></label>
            <input type="text" name="PostNom" value="" required />
          </div>
          <div class="field">
            <label>Prénom <span class="req">*</span></label>
            <input type="text" name="Prenom" value="" required autocomplete="given-name" />
          </div>
          <div class="field">
            <label>Sexe <span class="req">*</span></label>
            <select name="Sexe" required>
              <option value="" disabled selected>Sélectionnez…</option>
              <option value="Masculin" >Masculin</option>
              <option value="Féminin" >Féminin</option>
            </select>
          </div>
          <div class="field">
            <label>E-mail <span class="req">*</span></label>
            <input type="email" name="Email" value="" required autocomplete="email" inputmode="email" />
          </div>
          <div class="field">
            <label for="Telephone">Téléphone <span class="req">*</span></label>
            <?php
            require_once __DIR__ . '/includes/pf-dial-widget.php';
            pf_dial_css();
            pf_dial_field('Telephone', 'Telephone', array('required' => true));
            ?>
          </div>
          <div class="field">
            <label>Lieu de naissance <span class="req">*</span></label>
            <input type="text" name="LieuNaissance" value="" required />
          </div>
          <div class="field">
            <label>Date de naissance <span class="req">*</span></label>
            <input type="date" name="DateNaissance" value="" required />
          </div>
        </div>
        <div class="photo-slot">
          <label class="photo-label">Photo <span class="req">*</span></label>
          <label class="photo-box">
            <input type="file" name="photo_client" id="photo-client" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" required />
            <img id="photo-preview" alt="" hidden />
            <span class="photo-hint" id="photo-hint">Ajouter la photo</span>
          </label>
          <p class="photo-note">Obligatoire. JPG, PNG ou WEBP — max 10 MB.</p>
        </div>
        </div>
      </div>

      <div class="two-col">
        <div class="card">
          <div class="card-header">
            <div class="chip"><i class="fas fa-house-chimney"></i></div>
            <div>
              <h2 class="card-title">Situation actuelle</h2>
              <p class="card-desc">État civil, charge de famille et adresse.</p>
            </div>
          </div>

          <div class="field">
            <label>État civil <span class="req">*</span></label>
            <select name="EtatCivil" required>
              <option value="" disabled selected>Sélectionnez…</option>
                              <option value="Marié(e)" >Marié(e)</option>
                              <option value="Célibataire" >Célibataire</option>
                              <option value="Divorcé(e)" >Divorcé(e)</option>
                              <option value="Veuf(ve)" >Veuf(ve)</option>
                          </select>
          </div>

          <div class="field">
            <label>Nationalité <span class="req">*</span></label>
            <select name="Nationalite" required>
              <option value="" disabled selected>Sélectionnez…</option>
                              <option value="Congolaise (République Démocratique)" >Congolaise (République Démocratique)</option>
                              <option value="Afghane" >Afghane</option>
                              <option value="Albanaise" >Albanaise</option>
                              <option value="Française" >Française</option>
                              <option value="Belge" >Belge</option>
                              <option value="Américaine" >Américaine</option>
                          </select>
          </div>

          <div class="field">
            <label>Nombre de personnes à charge <span class="req">*</span></label>
            <input type="number" name="NbCharge" min="0" step="1" value="" required inputmode="numeric" />
          </div>

          <div class="field">
            <label>Province <span class="req">*</span></label>
            <select name="Province" id="province-sel" required onchange="toggleAutre(this.value)">
              <option value="" disabled selected>Sélectionnez…</option>
                              <option value="Kinshasa" >Kinshasa</option>
                              <option value="Bandundu" >Bandundu</option>
                              <option value="Bas-Congo" >Bas-Congo</option>
                              <option value="Kasaï Occidental" >Kasaï Occidental</option>
                              <option value="Kasaï Oriental" >Kasaï Oriental</option>
                              <option value="Katanga" >Katanga</option>
                              <option value="Maniema" >Maniema</option>
                              <option value="Nord-Kivu" >Nord-Kivu</option>
                              <option value="Province Orientale" >Province Orientale</option>
                              <option value="Sud-Kivu" >Sud-Kivu</option>
                              <option value="Autre" >Autre</option>
                          </select>
          </div>

          <div class="field" id="autre-province-box">
            <label>Précisez la province <span class="req">*</span></label>
            <input type="text" name="AutreProvince" id="autre-province-input" value="" />
          </div>

          <div class="field">
            <label>Ville <span class="req">*</span></label>
            <input type="text" name="Ville" value="" required />
          </div>
          <div class="field">
            <label>Commune <span class="req">*</span></label>
            <input type="text" name="Commune" value="" required />
          </div>
          <div class="field">
            <label>Quartier <span class="req">*</span></label>
            <input type="text" name="Quartier" value="" required />
          </div>
          <div class="field">
            <label>Avenue &amp; numéro <span class="req">*</span></label>
            <input type="text" name="Avenue" value="" required />
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <div class="chip"><i class="fas fa-id-card"></i></div>
            <div>
              <h2 class="card-title">Type de pièce</h2>
              <p class="card-desc">Document de référence et copie conforme en photo.</p>
            </div>
          </div>

          <div class="pill-note">
            Indiquez la pièce d'identité utilisée pour cette demande.
            Joignez une <strong>photo obligatoire</strong> de ce document.
          </div>

          <div style="margin-top:14px;">
            <div class="field">
              <label>Type de document <span class="req">*</span></label>
              <select name="TypePiece" required>
                <option value="" disabled selected>Sélectionnez…</option>
                                  <option value="Passeport" >Passeport</option>
                                  <option value="Carte d&#039;électeur" >Carte d&#039;électeur</option>
                                  <option value="Permis de Conduire" >Permis de Conduire</option>
                                  <option value="Acte de Naissance" >Acte de Naissance</option>
                              </select>
            </div>
            <div class="field">
              <label>N° de pièce d'identité <span class="req">*</span></label>
              <input type="text" name="NumPiece" value="" required />
            </div>
            <div class="field">
              <label>Lieu de délivrance <span class="req">*</span></label>
              <input type="text" name="LieuDelivrance" value="" required />
            </div>
            <div class="field">
              <label>Date de délivrance <span class="req">*</span></label>
              <input type="date" name="DateDelivrance" value="" required />
            </div>
            <div class="field">
              <label>
                Capture de la pièce d'identité
                <span class="req">*</span>
              </label>
              <input type="file" name="capture_piece"
                     accept="image/jpeg,image/png,image/webp,image/heic,image/heif" required />
              <p style="margin-top:6px;font-size:12px;color:var(--muted);">
                <strong>Obligatoire.</strong> JPG, PNG, WEBP ou HEIC/HEIF — max 10 MB.
              </p>
            </div>
          </div>
        </div>
      </div>

      <div class="two-col">
        <div class="card">
          <div class="card-header">
            <div class="chip"><i class="fas fa-mars"></i></div>
            <div>
              <h2 class="card-title">Identité papa</h2>
              <p class="card-desc">Nom complet du père tel qu'il apparaît sur l'acte.</p>
            </div>
          </div>
          <div class="field">
            <label>Nom complet du père <span class="req">*</span></label>
            <input type="text" name="NomPere"
                   placeholder="Nom, Post-nom, Prénom"
                   value="" required />
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <div class="chip"><i class="fas fa-venus"></i></div>
            <div>
              <h2 class="card-title">Identité maman</h2>
              <p class="card-desc">Nom complet de la mère tel qu'il apparaît sur l'acte.</p>
            </div>
          </div>
          <div class="field">
            <label>Nom complet de la mère <span class="req">*</span></label>
            <input type="text" name="NomMere"
                   placeholder="Nom, Post-nom, Prénom"
                   value="" required />
          </div>
        </div>
      </div>

      <div class="submit-bar">
        <button type="submit" class="submit-btn">Soumettre la demande</button>
        <p class="fine-print">
          En envoyant ce formulaire, vous confirmez l'exactitude des renseignements fournis
          et l'authenticité de la pièce jointe.
        </p>
      </div>

    </form>
  </div>

</div>

<div class="pf-loading" id="pf-loading" aria-live="polite" aria-busy="true">
  <div class="spin" aria-hidden="true"></div>
  <p>Envoi de votre demande…</p>
</div>

<div class="pf-pay-modal" id="pf-pay-modal" role="dialog" aria-modal="true" aria-labelledby="pf-pay-title" hidden>
  <div class="pf-pay-dialog">
    <div class="head" id="pf-pay-title">Confirmation avant envoi</div>
    <table class="pf-pay-table" id="pf-pay-question">
      <tr>
        <td>
          Avant de valider avez-vous déjà payé le frais de ce service ?
          <span class="sub">Cette information apparaîtra dans votre dossier administrateur.</span>
        </td>
      </tr>
    </table>
    <div class="pf-pay-proof" id="pf-pay-proof">
      <label for="preuve_paiement">Joindre la preuve de paiement <span style="color:#e11d48;">*</span></label>
      <input type="file" id="preuve_paiement" name="preuve_paiement" accept="image/*,.pdf,application/pdf">
      <p class="hint">Reçu Mobile Money, capture bancaire ou PDF — formats : JPG, PNG, WEBP, PDF.</p>
      <p class="pf-pay-proof-err" id="pf-pay-proof-err">Veuillez sélectionner un fichier de preuve de paiement.</p>
    </div>
    <div class="pf-pay-actions" id="pf-pay-actions">
      <button type="button" class="pf-pay-yes" id="pf-pay-yes">Oui</button>
      <button type="button" class="pf-pay-no" id="pf-pay-no">Non</button>
    </div>
  </div>
</div>

<script>
function toggleAutre(val) {
  var box = document.getElementById('autre-province-box');
  var input = document.getElementById('autre-province-input');
  if (!box || !input) return;
  var isAutre = val === 'Autre';
  box.classList.toggle('is-on', isAutre);
  box.style.display = isAutre ? 'block' : 'none';
  input.required = isAutre;
  if (!isAutre) input.value = '';
}
window.addEventListener('DOMContentLoaded', function () {
  var sel = document.getElementById('province-sel');
  if (sel) toggleAutre(sel.value || '');
  var form = document.getElementById('nif-form');
  var load = document.getElementById('pf-loading');
  var payModal = document.getElementById('pf-pay-modal');
  var fraisInput = document.getElementById('frais_paye');
  var proofBox = document.getElementById('pf-pay-proof');
  var proofInput = document.getElementById('preuve_paiement');
  var proofErr = document.getElementById('pf-pay-proof-err');
  var question = document.getElementById('pf-pay-question');
  var actions = document.getElementById('pf-pay-actions');
  var submitting = false;
  var proofStep = false;

  function openPayModal() {
    if (!payModal) return;
    proofStep = false;
    if (question) question.style.display = '';
    if (proofBox) proofBox.classList.remove('is-on');
    if (proofErr) proofErr.classList.remove('is-on');
    if (proofInput) proofInput.value = '';
    if (actions) {
      actions.classList.remove('is-proof');
      actions.innerHTML =
        '<button type="button" class="pf-pay-yes" id="pf-pay-yes">Oui</button>' +
        '<button type="button" class="pf-pay-no" id="pf-pay-no">Non</button>';
      bindPayButtons();
    }
    payModal.hidden = false;
    payModal.classList.add('is-on');
  }
  function closePayModal() {
    if (!payModal) return;
    payModal.classList.remove('is-on');
    payModal.hidden = true;
  }
  function showLoading() {
    if (load) load.classList.add('is-on');
    var btn = form ? form.querySelector('.submit-btn') : null;
    if (btn) {
      btn.disabled = true;
      btn.textContent = 'Envoi en cours…';
    }
  }
  function showProofStep() {
    proofStep = true;
    if (question) question.style.display = 'none';
    if (proofBox) proofBox.classList.add('is-on');
    if (actions) {
      actions.classList.add('is-proof');
      actions.innerHTML =
        '<button type="button" class="pf-pay-back" id="pf-pay-back">Retour</button>' +
        '<button type="button" class="pf-pay-send" id="pf-pay-send">Envoyer avec preuve</button>';
      var back = document.getElementById('pf-pay-back');
      var send = document.getElementById('pf-pay-send');
      if (back) back.addEventListener('click', function () {
        openPayModal();
      });
      if (send) send.addEventListener('click', function () {
        if (!proofInput || !proofInput.files || !proofInput.files.length) {
          if (proofErr) proofErr.classList.add('is-on');
          return;
        }
        if (proofErr) proofErr.classList.remove('is-on');
        confirmPayAndSubmit(true);
      });
    }
  }
  function confirmPayAndSubmit(paid) {
    if (!form || !fraisInput || submitting) return;
    if (paid && (!proofInput || !proofInput.files || !proofInput.files.length)) {
      showProofStep();
      return;
    }
    submitting = true;
    fraisInput.value = paid ? '1' : '0';
    closePayModal();
    showLoading();
    var action = form.getAttribute('action') || '/nif';
    var fd = new FormData(form);
    if (paid && proofInput && proofInput.files && proofInput.files[0]) {
      fd.set('preuve_paiement', proofInput.files[0], proofInput.files[0].name);
    } else {
      fd.delete('preuve_paiement');
    }
    fetch(action, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      redirect: 'follow'
    }).then(function (res) {
      return res.text().then(function (html) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        document.open();
        document.write(html);
        document.close();
      });
    }).catch(function (err) {
      submitting = false;
      if (load) load.classList.remove('is-on');
      var btn = form.querySelector('.submit-btn');
      if (btn) {
        btn.disabled = false;
        btn.textContent = 'Soumettre la demande';
      }
      alert('Envoi impossible. Vérifiez votre connexion puis réessayez.\n' + (err && err.message ? err.message : ''));
    });
  }
  function bindPayButtons() {
    var yesBtn = document.getElementById('pf-pay-yes');
    var noBtn = document.getElementById('pf-pay-no');
    if (yesBtn) yesBtn.addEventListener('click', function () { showProofStep(); });
    if (noBtn) noBtn.addEventListener('click', function () { confirmPayAndSubmit(false); });
  }
  if (form) {
    form.addEventListener('submit', function (e) {
      if (submitting) return;
      e.preventDefault();
      e.stopPropagation();
      if (form.checkValidity && !form.checkValidity()) {
        if (typeof form.reportValidity === 'function') form.reportValidity();
        return;
      }
      if (window.pfDialOk && !window.pfDialOk(true)) return;
      openPayModal();
    });
  }
  bindPayButtons();
  if (payModal) {
    payModal.addEventListener('click', function (e) {
      if (e.target === payModal && !submitting) closePayModal();
    });
  }
  function pfNotifyHeight() {
    try {
      var h = Math.max(document.documentElement.scrollHeight, document.body.scrollHeight);
      if (window.parent && window.parent !== window) {
        window.parent.postMessage({ type: 'pf-iframe-height', height: h }, '*');
      }
    } catch (e) {}
  }
  pfNotifyHeight();
  window.addEventListener('resize', pfNotifyHeight);
  setTimeout(pfNotifyHeight, 300);
});
</script>
<script src="/assets/js/pf-visitors.js?v=20260802v" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var input = document.getElementById('photo-client');
  var img = document.getElementById('photo-preview');
  var hint = document.getElementById('photo-hint');
  if (!input || !img) return;
  input.addEventListener('change', function () {
    var file = input.files && input.files[0];
    if (!file) {
      img.hidden = true;
      img.removeAttribute('src');
      if (hint) hint.hidden = false;
      return;
    }
    var reader = new FileReader();
    reader.onload = function () {
      img.src = String(reader.result || '');
      img.hidden = false;
      if (hint) hint.hidden = true;
    };
    reader.readAsDataURL(file);
  });
});
</script>
<?php pf_dial_script(); ?>
</body>
</html>
