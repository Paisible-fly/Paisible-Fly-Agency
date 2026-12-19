<?php
// ============================================================
//  PAISIBLE FLY – contacts.php
//  PHPMailer doit être dans le dossier : phpmailer/
//  (comme dans votre index.php : require 'phpmailer/...')
// ============================================================

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$success = false;
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ---- Chemins PHPMailer identiques à votre index.php ----
    require 'phpmailer/Exception.php';
    require 'phpmailer/PHPMailer.php';
    require 'phpmailer/SMTP.php';

    // ---- Récupération & nettoyage des données ----
    $nom         = htmlspecialchars(trim($_POST['nom']           ?? ''));
    $email       = filter_var(trim($_POST['email']               ?? ''), FILTER_SANITIZE_EMAIL);
    $telephone   = htmlspecialchars(trim($_POST['telephone']     ?? ''));
    $adresse     = htmlspecialchars(trim($_POST['adresse']       ?? ''));
    $nationalite = htmlspecialchars(trim($_POST['nationalite']   ?? ''));
    $ville       = htmlspecialchars(trim($_POST['ville']         ?? ''));
    $raison      = htmlspecialchars(trim($_POST['raison']        ?? ''));
    $raisonAutre = htmlspecialchars(trim($_POST['raison_autre']  ?? ''));
    $passeport   = htmlspecialchars(trim($_POST['passeport']     ?? ''));
    $numPasseport= htmlspecialchars(trim($_POST['num_passeport'] ?? ''));
    $message     = htmlspecialchars(trim($_POST['message']       ?? ''));
    $dateNaiss   = htmlspecialchars(trim($_POST['date_naissance']?? ''));
    $service     = htmlspecialchars(trim($_POST['service']       ?? ''));

    $raisonFinal = ($raison === 'autre' && $raisonAutre) ? $raisonAutre : $raison;

    // ===================================================
    //  SMTP – identique à votre index.php (Hostinger)
    // ===================================================
    $smtpHost = 'smtp.hostinger.com';
    $smtpUser = 'infos@paisiblefly.com';
    $smtpPass = '';
    $smtpPort = 465;

    // ===================================================
    //  EMAIL 1 – Notification interne vers l'agence
    // ===================================================
    $mail1 = new PHPMailer(true);
    try {
        $mail1->isSMTP();
        $mail1->Host       = $smtpHost;
        $mail1->SMTPAuth   = true;
        $mail1->Username   = $smtpUser;
        $mail1->Password   = $smtpPass;
        $mail1->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail1->Port       = $smtpPort;
        $mail1->CharSet    = 'UTF-8';

        $mail1->setFrom($smtpUser, 'Paisible Fly – Agency');
        $mail1->addReplyTo($email, $nom);
        $mail1->addAddress('infos@paisiblefly.com', 'Paisible Fly');
        $mail1->Subject = 'Prise de Contact';
        $mail1->isHTML(true);
        $mail1->Body = "
        <div style='font-family:Segoe UI,sans-serif;max-width:650px;margin:auto;border:1px solid #dde3f0;border-radius:12px;overflow:hidden;'>
          <div style='background:linear-gradient(135deg,#1565c0,#0d47a1);padding:30px;text-align:center;'>
            <h1 style='color:#fff;margin:0;font-size:24px;'>&#9993; Nouvelle Prise de Contact</h1>
            <p style='color:#bbdefb;margin:6px 0 0;'>Paisible Fly &#8211; Agency</p>
          </div>
          <div style='padding:30px;background:#f9fbff;'>
            <table style='width:100%;border-collapse:collapse;font-size:15px;'>
              <tr><td style='padding:10px;font-weight:bold;color:#1565c0;width:200px;'>Nom complet</td><td style='padding:10px;color:#333;'>".($nom ?: '—')."</td></tr>
              <tr style='background:#eef3ff;'><td style='padding:10px;font-weight:bold;color:#1565c0;'>E-mail</td><td style='padding:10px;color:#333;'>".($email ?: '—')."</td></tr>
              <tr><td style='padding:10px;font-weight:bold;color:#1565c0;'>Téléphone</td><td style='padding:10px;color:#333;'>".($telephone ?: '—')."</td></tr>
              <tr style='background:#eef3ff;'><td style='padding:10px;font-weight:bold;color:#1565c0;'>Date de naissance</td><td style='padding:10px;color:#333;'>".($dateNaiss ?: '—')."</td></tr>
              <tr><td style='padding:10px;font-weight:bold;color:#1565c0;'>Service demandé</td><td style='padding:10px;color:#333;'>".($service ?: '—')."</td></tr>
              <tr style='background:#eef3ff;'><td style='padding:10px;font-weight:bold;color:#1565c0;'>Nationalité</td><td style='padding:10px;color:#333;'>".($nationalite ?: '—')."</td></tr>
              <tr><td style='padding:10px;font-weight:bold;color:#1565c0;'>Ville actuelle</td><td style='padding:10px;color:#333;'>".($ville ?: '—')."</td></tr>
              <tr style='background:#eef3ff;'><td style='padding:10px;font-weight:bold;color:#1565c0;'>Adresse</td><td style='padding:10px;color:#333;'>".($adresse ?: '—')."</td></tr>
              <tr><td style='padding:10px;font-weight:bold;color:#1565c0;'>Raison</td><td style='padding:10px;color:#333;'>".($raisonFinal ?: '—')."</td></tr>
              <tr style='background:#eef3ff;'><td style='padding:10px;font-weight:bold;color:#1565c0;'>Passeport</td><td style='padding:10px;color:#333;'>".($passeport ?: '—').($numPasseport ? " — N° {$numPasseport}" : '')."</td></tr>
              <tr><td style='padding:10px;font-weight:bold;color:#1565c0;vertical-align:top;'>Message</td><td style='padding:10px;color:#333;'>".nl2br($message ?: '—')."</td></tr>
            </table>
          </div>
          <div style='background:#1565c0;padding:16px;text-align:center;color:#bbdefb;font-size:13px;'>
            &copy; ".date('Y')." Paisible Fly &#8211; Agency &middot; infos@paisiblefly.com
          </div>
        </div>";
        $mail1->AltBody = "Nouvelle demande de {$nom} ({$email})\nTéléphone: {$telephone}\nRaison: {$raisonFinal}\nMessage: {$message}";
        $mail1->send();

    } catch (Exception $e) {
        $error .= 'Erreur envoi interne : ' . $mail1->ErrorInfo . ' ';
    }

    // ===================================================
    //  EMAIL 2 – Accusé de Réception vers l'utilisateur
    // ===================================================
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $mail2 = new PHPMailer(true);
        try {
            $mail2->isSMTP();
            $mail2->Host       = $smtpHost;
            $mail2->SMTPAuth   = true;
            $mail2->Username   = $smtpUser;
            $mail2->Password   = $smtpPass;
            $mail2->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail2->Port       = $smtpPort;
            $mail2->CharSet    = 'UTF-8';

            $mail2->setFrom($smtpUser, 'Paisible Fly – Agency');
            $mail2->addAddress($email, $nom);
            $mail2->Subject = "Accusé de Réception";
            $mail2->isHTML(true);
            $mail2->Body = "
            <div style='font-family:Segoe UI,sans-serif;max-width:620px;margin:auto;border:1px solid #dde3f0;border-radius:12px;overflow:hidden;'>
              <div style='background:linear-gradient(135deg,#1565c0,#0d47a1);padding:36px;text-align:center;'>
                <div style='font-size:52px;margin-bottom:10px;'>&#9992;</div>
                <h1 style='color:#fff;margin:0;font-size:26px;'>Paisible Fly &#8211; Agency</h1>
                <p style='color:#bbdefb;margin:8px 0 0;font-size:15px;'>Accusé de Réception</p>
              </div>
              <div style='padding:36px;background:#f9fbff;'>
                <p style='font-size:17px;color:#1a237e;font-weight:bold;'>Bonjour ".($nom ?: 'cher(e) client(e)').",</p>
                <p style='color:#444;font-size:15px;line-height:1.7;'>
                  Nous avons bien reçu votre demande et nous vous en remercions chaleureusement.<br>
                  Notre équipe prendra contact avec vous dans les plus brefs délais.
                </p>
                <div style='background:#e8eeff;border-left:4px solid #1565c0;padding:18px 20px;border-radius:8px;margin:24px 0;'>
                  <p style='margin:0;font-size:14px;color:#1565c0;font-weight:bold;'>Récapitulatif de votre demande :</p>
                  <p style='margin:8px 0 0;color:#333;font-size:14px;'>
                    <strong>Raison :</strong> ".($raisonFinal ?: '—')."<br>
                    <strong>Service :</strong> ".($service ?: '—')."<br>
                    <strong>Téléphone :</strong> ".($telephone ?: '—')."<br>
                    ".($message ? "<strong>Message :</strong> ".nl2br($message) : '')."
                  </p>
                </div>
                <p style='color:#444;font-size:15px;line-height:1.7;'>
                  Pour toute question urgente, n'hésitez pas à nous contacter directement :
                </p>
                <div style='text-align:center;margin:24px 0;'>
                  <a href='mailto:infos@paisiblefly.com' style='display:inline-block;background:#1565c0;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:15px;'>
                    &#128231; infos@paisiblefly.com
                  </a>
                </div>
                <div style='text-align:center;'>
                  <span style='display:inline-block;background:#e3f2fd;color:#1565c0;padding:8px 16px;border-radius:20px;font-size:13px;margin:4px;'>&#128222; +243 84 444 4486</span>
                  <span style='display:inline-block;background:#e8f5e9;color:#2e7d32;padding:8px 16px;border-radius:20px;font-size:13px;margin:4px;'>WhatsApp : +1 (206) 336-3900</span>
                </div>
              </div>
              <div style='background:#1565c0;padding:20px;text-align:center;'>
                <p style='color:#bbdefb;margin:0;font-size:13px;'>110 Av. Lokolela, Immeuble Voici l&#8217;Homme 2ème Niveau, Kinshasa &#8211; RDC</p>
                <p style='color:#90caf9;margin:6px 0 0;font-size:12px;'>&copy; ".date('Y')." Paisible Fly &#8211; Agency &middot; Tous droits réservés</p>
              </div>
            </div>";
            $mail2->AltBody = "Bonjour {$nom},\n\nNous avons bien reçu votre demande. Notre équipe vous contactera très prochainement.\n\nPaisible Fly – Agency\ninfos@paisiblefly.com\n+243 84 444 4486";
            $mail2->send();

        } catch (Exception $e) {
            // On ne bloque pas si l'email utilisateur échoue
        }
    }

    if (!$error) {
        $success = true;
    }
}

// Nom de la page courante (sans .php) utilisé par le script de redirection vers index
$nomPageCourante = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Contact – Paisible Fly Agency</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- =====================================================
       REDIRECTION AUTOMATIQUE VERS LE SITE PRINCIPAL
       Ce script vérifie si la page est ouverte directement
       (hors de l'iframe du site) — par exemple après un F5.
       Si oui, il redirige vers index.php qui rechargera
       cette page à l'intérieur avec l'en-tête et le pied de page.
  ====================================================== -->
  <script>
  (function() {
      if (window.self === window.top) {
          var nomPage = '<?php echo htmlspecialchars($nomPageCourante); ?>';
          try { sessionStorage.setItem('currentPage', nomPage); } catch(e) {}
          window.location.replace('/');
      }
  })();
  </script>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    /* ===== RESET & BASE ===== */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html { scroll-behavior: smooth; }

    body {
      font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      background: #f0f4ff;
      color: #222;
      line-height: 1.6;
      overflow-x: hidden;
    }

    a { color: #1565c0; text-decoration: none; }
    a:hover { text-decoration: underline; }

    /* ===== HEADER BANNER ===== */
    .page-header {
      background: linear-gradient(135deg, #1976d2 0%, #0d47a1 60%, #1565c0 100%);
      padding: 36px 30px;
      position: relative;
      overflow: hidden;
    }
    .page-header::before {
      content: '';
      position: absolute;
      top: -60px; right: -60px;
      width: 280px; height: 280px;
      border-radius: 50%;
      background: rgba(255,255,255,0.06);
      animation: pulseBg 6s ease-in-out infinite;
    }
    .page-header::after {
      content: '';
      position: absolute;
      bottom: -80px; left: 30%;
      width: 200px; height: 200px;
      border-radius: 50%;
      background: rgba(255,255,255,0.04);
      animation: pulseBg 8s ease-in-out infinite reverse;
    }
    @keyframes pulseBg {
      0%,100% { transform: scale(1); opacity:.6; }
      50%      { transform: scale(1.15); opacity:1; }
    }
    .page-header h1 {
      font-size: 2rem;
      font-weight: 800;
      color: #fff;
      position: relative; z-index:1;
      letter-spacing: 0.5px;
    }
    .page-header .breadcrumb {
      color: #bbdefb;
      font-size: 14px;
      margin-top: 4px;
      position: relative; z-index:1;
    }

    /* ===== CONTAINER ===== */
    .container {
      max-width: 1200px;
      margin: 0 auto;
      padding: 0 20px;
    }

    /* ===== SECTION FORMULAIRE ===== */
    .form-section { padding: 60px 0 40px; }

    .form-card {
      background: #fff;
      border-radius: 20px;
      box-shadow: 0 20px 60px rgba(21,101,192,0.12);
      overflow: hidden;
      display: grid;
      grid-template-columns: 1fr 1.4fr;
      animation: fadeUp 0.7s ease both;
    }
    @keyframes fadeUp {
      from { opacity:0; transform:translateY(30px); }
      to   { opacity:1; transform:translateY(0); }
    }
    @media (max-width: 768px) {
      .form-card { grid-template-columns: 1fr; }
      .form-image-col { height: 260px; }
    }

    /* ---- Colonne image gauche ---- */
    .form-image-col {
      position: relative;
      background: linear-gradient(160deg, #e3f2fd 0%, #bbdefb 100%);
      overflow: hidden;
      min-height: 500px;
    }
    .form-image-col img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      object-position: top center;
      display: block;
      transition: transform 0.6s ease;
    }
    .form-image-col:hover img { transform: scale(1.03); }
    .form-image-overlay {
      position: absolute;
      bottom: 0; left: 0; right: 0;
      background: linear-gradient(to top, rgba(13,71,161,0.55), transparent);
      padding: 24px 20px 20px;
    }
    .form-image-overlay p {
      color: #fff;
      font-size: 17px;
      font-weight: 700;
      text-shadow: 0 1px 6px rgba(0,0,0,0.4);
    }

    /* ---- Colonne formulaire ---- */
    .form-col {
      padding: 40px 36px;
    }
    .form-col h2 {
      font-size: 1.7rem;
      font-weight: 800;
      color: #0d47a1;
      margin-bottom: 6px;
    }
    .form-col .subtitle {
      color: #78909c;
      font-size: 14px;
      margin-bottom: 28px;
    }

    /* ---- Grille 2 colonnes ---- */
    .form-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 16px 20px;
    }
    .full { grid-column: 1 / -1; }
    @media (max-width: 540px) {
      .form-grid { grid-template-columns: 1fr; }
      .form-col { padding: 28px 20px; }
    }

    /* ---- Champs ---- */
    .field { display: flex; flex-direction: column; gap: 6px; }
    .field label {
      font-size: 13px;
      font-weight: 600;
      color: #1565c0;
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .field input,
    .field select,
    .field textarea {
      width: 100%;
      padding: 11px 14px;
      border: 1.5px solid #c5d8f5;
      border-radius: 9px;
      font-size: 14px;
      background: #f5f9ff;
      color: #222;
      transition: border-color .25s, box-shadow .25s, background .25s;
      outline: none;
      appearance: none;
      -webkit-appearance: none;
    }
    .field input:focus,
    .field select:focus,
    .field textarea:focus {
      border-color: #1976d2;
      background: #fff;
      box-shadow: 0 0 0 3px rgba(25,118,210,0.15);
    }
    .field textarea { resize: vertical; min-height: 90px; }

    /* Select custom arrow */
    .select-wrap { position: relative; }
    .select-wrap::after {
      content: '\f107';
      font-family: 'Font Awesome 6 Free';
      font-weight: 900;
      position: absolute;
      right: 14px; top: 50%;
      transform: translateY(-50%);
      color: #1976d2;
      pointer-events: none;
    }
    .select-wrap select { padding-right: 36px; cursor: pointer; }

    /* Hidden */
    .hidden { display: none !important; }

    /* ---- Bouton Soumettre ---- */
    .btn-submit {
      background: linear-gradient(135deg, #1976d2, #0d47a1);
      color: #fff;
      border: none;
      border-radius: 10px;
      padding: 14px 30px;
      font-size: 15px;
      font-weight: 700;
      cursor: pointer;
      width: 100%;
      transition: transform .2s, box-shadow .2s;
      position: relative;
      overflow: hidden;
      letter-spacing: 0.4px;
    }
    .btn-submit::after {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(120deg, transparent 30%, rgba(255,255,255,0.15) 50%, transparent 70%);
      transform: translateX(-100%);
      transition: transform 0.5s;
    }
    .btn-submit:hover::after { transform: translateX(100%); }
    .btn-submit:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(13,71,161,0.35);
    }
    .btn-submit:active { transform: translateY(0); }

    /* ===== SPINNER ===== */
    .spinner {
      display: none;
      width: 20px; height: 20px;
      border: 3px solid rgba(255,255,255,0.4);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin .7s linear infinite;
      margin: 0 auto;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* ===== MESSAGE SUCCÈS ===== */
    .success-card {
      display: none;
      background: #fff;
      border-radius: 20px;
      padding: 50px 36px;
      text-align: center;
      box-shadow: 0 20px 60px rgba(21,101,192,0.12);
      animation: fadeUp 0.6s ease both;
    }
    .success-card.visible { display: block; }
    .success-icon {
      width: 80px; height: 80px;
      background: linear-gradient(135deg, #1976d2, #42a5f5);
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      margin: 0 auto 20px;
      box-shadow: 0 8px 24px rgba(25,118,210,0.35);
      animation: bounce .6s .2s cubic-bezier(.36,.07,.19,.97) both;
    }
    @keyframes bounce {
      0%,100% { transform: scale(1); }
      40%      { transform: scale(1.15); }
      70%      { transform: scale(.95); }
    }
    .success-icon i { font-size: 36px; color: #fff; }
    .success-card h3 { font-size: 1.5rem; color: #0d47a1; margin-bottom: 10px; }
    .success-card p  { color: #555; font-size: 15px; line-height:1.7; max-width:500px; margin:0 auto 24px; }
    .btn-whatsapp {
      display: flex; align-items: center; justify-content: center; gap: 10px;
      background: #25D366; color: #fff;
      padding: 13px 26px; border-radius: 10px;
      font-size: 15px; font-weight: 700;
      margin-bottom: 14px;
      transition: background .3s, transform .2s;
      text-decoration: none;
    }
    .btn-whatsapp:hover { background: #128c7e; transform: translateY(-2px); color:#fff; text-decoration:none; }
    .btn-back {
      background: #e3f2fd; color: #1565c0;
      padding: 12px 24px; border-radius: 10px;
      font-size: 15px; font-weight: 600;
      border: none; cursor: pointer; width: 100%;
      transition: background .3s;
    }
    .btn-back:hover { background: #bbdefb; }

    /* ===== SECTION CALL ===== */
    .call-section { padding: 40px 0; }
    .call-card {
      background: #fff;
      border-radius: 20px;
      box-shadow: 0 10px 40px rgba(21,101,192,0.1);
      display: grid;
      grid-template-columns: 1fr 1fr;
      overflow: hidden;
    }
    @media (max-width: 640px) { .call-card { grid-template-columns: 1fr; } }

    .call-info { padding: 44px 40px; display: flex; flex-direction: column; justify-content: center; }
    .call-label {
      font-size: 12px; font-weight: 800;
      letter-spacing: 2px; text-transform: uppercase;
      color: #1976d2; margin-bottom: 10px;
    }
    .call-number {
      font-size: 2.2rem; font-weight: 900;
      color: #0d47a1; letter-spacing: 1px; margin-bottom: 14px;
    }
    .call-desc { font-size: 16px; color: #546e7a; font-weight: 600; line-height: 1.5; }
    .call-img { position: relative; overflow: hidden; min-height: 240px; }
    .call-img img { width:100%; height:100%; object-fit:cover; display:block; transition: transform .6s ease; }
    .call-img:hover img { transform: scale(1.05); }
    .call-badge {
      position: absolute; top: 16px; left: 16px;
      background: rgba(13,71,161,0.82);
      backdrop-filter: blur(4px);
      color: #fff; padding: 6px 14px; border-radius: 20px;
      font-size: 12px; font-weight: 700; letter-spacing: 1px;
    }

    /* ===== SECTION COORDONNÉES ===== */
    .info-section { padding: 40px 0 60px; }
    .info-title {
      text-align: center; font-size: 1.5rem; font-weight: 800;
      color: #0d47a1; margin-bottom: 30px;
    }
    .info-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
    @media (max-width: 768px) { .info-grid { grid-template-columns: 1fr; } }

    .info-card {
      background: linear-gradient(135deg, #1565c0 0%, #0d47a1 100%);
      border-radius: 16px; padding: 30px 24px; color: #fff;
      position: relative; overflow: hidden;
      transition: transform .3s, box-shadow .3s;
      animation: fadeUp .8s ease both;
    }
    .info-card:nth-child(2) { animation-delay: .1s; }
    .info-card:nth-child(3) { animation-delay: .2s; }
    .info-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 16px 40px rgba(13,71,161,0.4);
    }
    .info-card::before {
      content: '';
      position: absolute; top: -30px; right: -30px;
      width: 100px; height: 100px;
      border-radius: 50%; background: rgba(255,255,255,0.07);
    }
    .info-icon {
      width: 50px; height: 50px;
      background: rgba(255,255,255,0.18);
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      font-size: 20px; margin-bottom: 16px;
    }
    .info-card h3 { font-size: 15px; font-weight: 700; margin-bottom: 12px; color: #e3f2fd; }
    .info-card p  { font-size: 14px; color: #bbdefb; margin: 4px 0; display: flex; align-items: center; gap: 8px; }
    .info-card a  { color: #90caf9; }
    .info-card a:hover { color: #fff; text-decoration: none; }

    /* ===== FOOTER ===== */
    footer {
      background: linear-gradient(135deg, #0d47a1, #1565c0);
      color: #bbdefb; text-align: center;
      padding: 20px; font-size: 13px;
    }
    footer span { color: #fff; font-weight: 600; }

    /* ===== ANIMATIONS SCROLL ===== */
    .reveal { opacity: 0; transform: translateY(28px); transition: opacity .65s ease, transform .65s ease; }
    .reveal.visible { opacity: 1; transform: translateY(0); }

    /* ===== ALERT ERREUR ===== */
    .error-msg {
      background: #fff3e0; border: 1px solid #ff9800;
      color: #e65100; border-radius: 10px;
      padding: 14px 18px; margin-bottom: 20px; font-size: 14px;
    }
  </style>
</head>
<body>

<!-- ========== HEADER ========== -->
<div class="page-header">
  <div class="container">
    <h1><i class="fa fa-paper-plane" style="margin-right:10px;"></i> Contactez-Nous</h1>
    <p class="breadcrumb">Accueil &rsaquo; Contact &rsaquo; Prise de Contact</p>
  </div>
</div>

<!-- ========== FORMULAIRE ========== -->
<section class="form-section">
  <div class="container">

    <?php if ($error): ?>
    <div class="error-msg"><i class="fa fa-triangle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- Formulaire -->
    <div class="form-card" id="formCard" <?= $success ? 'style="display:none"' : '' ?>>

      <!-- Image gauche -->
      <div class="form-image-col">
        <img src="contactfille.png" alt="Conseillère Paisible Fly"
             onerror="this.onerror=null;this.style.background='linear-gradient(160deg,#1565c0,#42a5f5)';this.remove();">
        <div class="form-image-overlay">
          <p>&#9992; Votre voyage commence ici</p>
        </div>
      </div>

      <!-- Formulaire droite -->
      <div class="form-col">
        <h2>Prise de Contact</h2>
        <p class="subtitle">Remplissez le formulaire, notre équipe vous répondra rapidement.</p>

        <form id="contactForm" method="POST" action="" novalidate>
          <div class="form-grid">

            <div class="field">
              <label><i class="fa fa-user"></i> Votre nom complet</label>
              <input type="text" name="nom" placeholder="Ex : Keyna Tayler" required>
            </div>

            <div class="field">
              <label><i class="fa fa-envelope"></i> Votre mail</label>
              <input type="email" name="email" placeholder="exemple@mail.com" required>
            </div>

            <div class="field">
              <label><i class="fa fa-phone"></i> Numéro Téléphone</label>
              <input type="tel" name="telephone" placeholder="+243 84 444 4486" required>
            </div>

            <div class="field">
              <label><i class="fa fa-calendar"></i> Date de naissance</label>
              <input type="date" name="date_naissance">
            </div>

            <div class="field full">
              <label><i class="fa fa-concierge-bell"></i> Type de service</label>
              <div class="select-wrap">
                <select name="service">
                  <option value="">-- Type of Services --</option>
                  <option value="Assistance Visa">&#128706; Assistance Visa</option>
                  <option value="Achat Billet d'avion">&#9992; Achat Billet d'avion</option>
                  <option value="DV Lottery">&#127903; DV Lottery</option>
                  <option value="Infos Destination">&#129517; Infos Destination</option>
                  <option value="Autre">&#9997; Autre</option>
                </select>
              </div>
            </div>

            <div class="field">
              <label><i class="fa fa-question-circle"></i> Pourquoi nous contactez-vous ?</label>
              <div class="select-wrap">
                <select name="raison" id="raison" onchange="checkAutreOption()" required>
                  <option value="">-- Choisissez --</option>
                  <option value="Infos sur une destination">&#129517; Infos sur une destination</option>
                  <option value="Assistance Visa">&#128706; Assistance Visa</option>
                  <option value="DV Lottery">&#127903; DV Lottery</option>
                  <option value="Acheter un billet d'avion">&#9992; Acheter un billet d'avion</option>
                  <option value="autre">&#9997; Autre</option>
                </select>
              </div>
            </div>

            <div class="field">
              <label><i class="fa fa-passport"></i> Vous avez le Passeport ?</label>
              <div class="select-wrap">
                <select name="passeport" id="passeport" onchange="togglePassport(this.value)" required>
                  <option value="">-- Sélectionnez --</option>
                  <option value="Oui">&#9989; Oui</option>
                  <option value="Non">&#10060; Non</option>
                </select>
              </div>
            </div>

            <div id="raisonAutreDiv" class="field full hidden">
              <label><i class="fa fa-pen"></i> Précisez votre raison :</label>
              <input type="text" name="raison_autre" id="raison_autre" placeholder="Votre raison...">
            </div>

            <div id="passportNumDiv" class="field full hidden">
              <label><i class="fa fa-id-card"></i> Numéro de Passeport :</label>
              <input type="text" name="num_passeport" id="num_passeport" placeholder="Ex : AB1234567">
            </div>

            <div class="field">
              <label><i class="fa fa-flag"></i> Nationalité</label>
              <input type="text" name="nationalite" placeholder="Ex : Congolaise">
            </div>

            <div class="field">
              <label><i class="fa fa-city"></i> Ville actuelle</label>
              <input type="text" name="ville" placeholder="Ex : Kinshasa">
            </div>

            <div class="field full">
              <label><i class="fa fa-location-dot"></i> Adresse :</label>
              <input type="text" name="adresse" placeholder="Ex : 45, Av. des Voyageurs, Kinshasa">
            </div>

            <div class="field full">
              <label><i class="fa fa-comments"></i> Spécifiez votre demande :</label>
              <textarea name="message" rows="4" placeholder="Votre message..." required></textarea>
            </div>

            <div class="full">
              <button type="submit" class="btn-submit" id="submitBtn">
                <span id="btnText"><i class="fa fa-paper-plane" style="margin-right:8px;"></i> Soumettre la demande</span>
                <div class="spinner" id="spinner"></div>
              </button>
            </div>

          </div>
        </form>
      </div>
    </div>

    <!-- ===== MESSAGE DE SUCCÈS ===== -->
    <div class="success-card <?= $success ? 'visible' : '' ?>" id="successCard">
      <div class="success-icon"><i class="fa fa-check"></i></div>
      <h3>Demande envoyée avec succès !</h3>
      <p>
        Merci pour votre confiance. Votre message a bien été reçu par notre équipe.<br>
        Un <strong>Accusé de Réception</strong> vous a été envoyé à votre adresse e-mail.<br>
        Nous vous contacterons dans les plus brefs délais.
      </p>
      <a id="whatsappLink" href="https://wa.me/12063363900" target="_blank" class="btn-whatsapp">
        <i class="fab fa-whatsapp fa-lg"></i> Confirmer sur WhatsApp
      </a>
      <button class="btn-back" onclick="retourFormulaire()">
        <i class="fa fa-arrow-left"></i> Retour au formulaire
      </button>
    </div>

  </div>
</section>

<!-- ========== SECTION CALL ========== -->
<section class="call-section">
  <div class="container">
    <div class="call-card reveal">
      <div class="call-info">
        <p class="call-label"><i class="fa fa-phone-volume" style="margin-right:6px;"></i> Cas Urgents</p>
        <p class="call-number">+243 84 444 4486</p>
        <p class="call-desc">Appelez ce numéro aux heures<br>d'ouverture de nos locaux.</p>
      </div>
      <div class="call-img">
        <img src="call.jpg" alt="Contactez Paisible Fly"
             onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1534536281715-e28d76689b4d?w=600&q=80';">
        <span class="call-badge">&#128222; URGENCE</span>
      </div>
    </div>
  </div>
</section>

<!-- ========== COORDONNÉES ========== -->
<section class="info-section">
  <div class="container">
    <h2 class="info-title reveal">
      <i class="fa fa-address-book" style="margin-right:8px;color:#1976d2;"></i> Nos Coordonnées
    </h2>
    <div class="info-grid">

      <div class="info-card reveal">
        <div class="info-icon"><i class="fa fa-location-dot"></i></div>
        <h3>Adresse</h3>
        <p><i class="fa fa-map-pin"></i> 110 Av. Lokolela</p>
        <p><i class="fa fa-building"></i> Immeuble Voici l'Homme</p>
        <p><i class="fa fa-layer-group"></i> 2ème Niveau – Prince Kasa-Vubu</p>
        <p><i class="fa fa-city"></i> Kinshasa – RDC</p>
      </div>

      <div class="info-card reveal">
        <div class="info-icon"><i class="fa fa-phone"></i></div>
        <h3>Contact</h3>
        <p><i class="fa fa-envelope"></i> <a href="mailto:infos@paisiblefly.com">infos@paisiblefly.com</a></p>
        <p><i class="fa fa-phone"></i> +243 84 444 4486</p>
        <p><i class="fab fa-whatsapp" style="color:#81c784;"></i> <a href="https://wa.me/12063363900" target="_blank">+1 (206) 336-3900</a></p>
      </div>

      <div class="info-card reveal">
        <div class="info-icon"><i class="fa fa-clock"></i></div>
        <h3>Horaires d'ouverture</h3>
        <p><i class="fa fa-calendar-week"></i> Lun – Ven : 8h00 – 16h00</p>
        <p><i class="fa fa-calendar-day"></i> Samedi : 09h00 – 14h00</p>
        <p><i class="fa fa-ban"></i> Dimanche : Fermé</p>
      </div>

    </div>
  </div>
</section>

<!-- ========== SCRIPTS ========== -->
<script>
  function checkAutreOption() {
    var raison = document.getElementById('raison').value;
    var div    = document.getElementById('raisonAutreDiv');
    var input  = document.getElementById('raison_autre');
    if (raison === 'autre') {
      div.classList.remove('hidden');
      input.required = true;
    } else {
      div.classList.add('hidden');
      input.required = false;
    }
  }

  function togglePassport(val) {
    var div   = document.getElementById('passportNumDiv');
    var input = document.getElementById('num_passeport');
    if (val === 'Oui') {
      div.classList.remove('hidden');
      input.required = true;
    } else {
      div.classList.add('hidden');
      input.required = false;
    }
  }

  function retourFormulaire() {
    document.getElementById('successCard').classList.remove('visible');
    document.getElementById('formCard').style.display = '';
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  // Lien WhatsApp dynamique + spinner au submit
  var form = document.getElementById('contactForm');
  if (form) {
    form.addEventListener('submit', function(e) {
      var nom   = form.querySelector('[name="nom"]').value.trim();
      var email = form.querySelector('[name="email"]').value.trim();
      var msg   = form.querySelector('[name="message"]').value.trim();
      if (!nom || !email || !msg) return;

      var raisonEl = document.getElementById('raison');
      var raisonTxt = raisonEl ? raisonEl.options[raisonEl.selectedIndex].text : '';
      var text = 'Nouvelle demande \u2013 Paisible Fly\n\uD83D\uDC64 Nom : ' + nom + '\n\uD83D\uDD16 Sujet : ' + raisonTxt + '\n\uD83D\uDCDD Message : ' + msg;
      var el = document.getElementById('whatsappLink');
      if (el) el.href = 'https://wa.me/12063363900?text=' + encodeURIComponent(text);

      document.getElementById('btnText').style.display = 'none';
      document.getElementById('spinner').style.display = 'block';
      document.getElementById('submitBtn').disabled = true;
    });
  }

  // Reveal au scroll
  var observer = new IntersectionObserver(function(entries) {
    entries.forEach(function(entry) {
      if (entry.isIntersecting) entry.target.classList.add('visible');
    });
  }, { threshold: 0.12 });
  document.querySelectorAll('.reveal').forEach(function(el) { observer.observe(el); });
</script>

</body>
</html>
