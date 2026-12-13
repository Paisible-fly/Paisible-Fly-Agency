<?php
// ============================================================
//  PAISIBLE FLY – booking.php
//  Page Booking + traitement du formulaire "Besoin d'aide"
//  PHPMailer doit etre dans le dossier : phpmailer/
// ============================================================

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Nom de page courant (pour le retour vers index.php via iframe)
$nomPageCourante = basename($_SERVER['PHP_SELF'], '.php');

$success = false;
$error   = '';
$nomEnv  = '';
$emailEnv = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['besoin_aide_booking'])) {

    require 'phpmailer/Exception.php';
    require 'phpmailer/PHPMailer.php';
    require 'phpmailer/SMTP.php';

    // ---- Recuperation & nettoyage ----
    $nom              = htmlspecialchars(trim($_POST['nom']              ?? ''));
    $email            = filter_var(trim($_POST['email']                  ?? ''), FILTER_SANITIZE_EMAIL);
    $typeReservation  = htmlspecialchars(trim($_POST['type_reservation'] ?? ''));
    $preoccupation    = htmlspecialchars(trim($_POST['preoccupation']    ?? ''));

    $nomEnv   = $nom;
    $emailEnv = $email;

    $labelsType = ['billet' => 'Billet', 'hotel' => 'Hotel', 'voyage' => 'Voyage'];
    $typeLisible = $labelsType[$typeReservation] ?? $typeReservation;

    // ---- SMTP Hostinger ----
    $smtpHost = 'smtp.hostinger.com';
    $smtpUser = 'infos@paisiblefly.com';
    $smtpPass = '';
    $smtpPort = 465;

    // ===================================================
    //  EMAIL 1 — Notification interne vers l'agence
    //  De : Paisible Fly - Agency
    //  Objet : Besoin d'aide - Booking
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

        $mail1->setFrom($smtpUser, 'Paisible Fly - Agency');
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $mail1->addReplyTo($email, $nom);
        }
        $mail1->addAddress('infos@paisiblefly.com', 'Paisible Fly');
        $mail1->Subject = "Besoin d'aide - Booking";
        $mail1->isHTML(true);
        $mail1->Body = "
        <div style='font-family:Segoe UI,sans-serif;max-width:650px;margin:auto;border:1px solid #dde3f0;border-radius:12px;overflow:hidden;'>
          <div style='background:linear-gradient(135deg,#1e3a5f,#0d47a1);padding:30px;text-align:center;'>
            <h1 style='color:#fff;margin:0;font-size:24px;'>&#128221; Nouveau Besoin d'aide - Booking</h1>
            <p style='color:#bbdefb;margin:6px 0 0;'>Paisible Fly - Agency</p>
          </div>
          <div style='padding:30px;background:#f9fbff;'>
            <table style='width:100%;border-collapse:collapse;font-size:15px;'>
              <tr><td style='padding:10px;font-weight:bold;color:#1565c0;width:200px;'>Nom complet</td><td style='padding:10px;color:#333;'>".($nom ?: '—')."</td></tr>
              <tr style='background:#eef3ff;'><td style='padding:10px;font-weight:bold;color:#1565c0;'>E-mail</td><td style='padding:10px;color:#333;'>".($email ?: '—')."</td></tr>
              <tr><td style='padding:10px;font-weight:bold;color:#1565c0;'>Type de reservation</td><td style='padding:10px;color:#333;'>".($typeLisible ?: '—')."</td></tr>
              <tr style='background:#eef3ff;'><td style='padding:10px;font-weight:bold;color:#1565c0;vertical-align:top;'>Preoccupation</td><td style='padding:10px;color:#333;'>".nl2br($preoccupation ?: '—')."</td></tr>
              <tr><td style='padding:10px;font-weight:bold;color:#1565c0;'>Date</td><td style='padding:10px;color:#333;'>".date('d/m/Y H:i')."</td></tr>
            </table>
          </div>
          <div style='background:#1e3a5f;padding:16px;text-align:center;color:#bbdefb;font-size:13px;'>
            &copy; ".date('Y')." Paisible Fly - Agency &middot; infos@paisiblefly.com
          </div>
        </div>";
        $mail1->AltBody = "Nouveau besoin d'aide Booking de {$nom} ({$email})\nType: {$typeLisible}\nPreoccupation: {$preoccupation}";
        $mail1->send();
        $success = true;

    } catch (Exception $e) {
        $error .= 'Erreur envoi interne : ' . $mail1->ErrorInfo . ' ';
    }

    // ===================================================
    //  EMAIL 2 — Accuse de Reception vers l'utilisateur
    //  De : Paisible Fly - Agency
    //  Objet : Accuse de Reception
    //  Avec un bouton WhatsApp +1 (206) 336-3900
    // ===================================================
    if ($success && filter_var($email, FILTER_VALIDATE_EMAIL)) {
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

            $mail2->setFrom($smtpUser, 'Paisible Fly - Agency');
            $mail2->addAddress($email, $nom);
            $mail2->Subject = "Accusé de Réception";
            $mail2->isHTML(true);

            $whatsappLink = "https://wa.me/12063363900";

            $mail2->Body = "
            <div style='font-family:Segoe UI,sans-serif;max-width:620px;margin:auto;border:1px solid #dde3f0;border-radius:12px;overflow:hidden;'>
              <div style='background:linear-gradient(135deg,#1e3a5f,#0d47a1);padding:36px;text-align:center;'>
                <div style='font-size:52px;margin-bottom:10px;'>&#9992;</div>
                <h1 style='color:#fff;margin:0;font-size:26px;'>Paisible Fly - Agency</h1>
                <p style='color:#bbdefb;margin:8px 0 0;font-size:15px;'>Accusé de Réception</p>
              </div>
              <div style='padding:36px;background:#f9fbff;'>
                <p style='font-size:17px;color:#1a237e;font-weight:bold;'>Bonjour ".($nom ?: 'cher(e) client(e)').",</p>
                <p style='color:#444;font-size:15px;line-height:1.7;'>
                  Nous avons bien reçu votre message et nous vous en remercions chaleureusement.<br>
                  <strong>Notre équipe va vous rappeler au plus tôt possible</strong> pour vous accompagner dans votre demande.
                </p>

                <div style='background:#e8eeff;border-left:4px solid #1e3a5f;padding:18px 20px;border-radius:8px;margin:24px 0;'>
                  <p style='margin:0;font-size:14px;color:#1e3a5f;font-weight:bold;'>Récapitulatif de votre demande :</p>
                  <p style='margin:8px 0 0;color:#333;font-size:14px;'>
                    <strong>Type de réservation :</strong> ".($typeLisible ?: '—')."<br>
                    ".($preoccupation ? "<strong>Votre message :</strong> ".nl2br($preoccupation) : '')."
                  </p>
                </div>

                <p style='color:#444;font-size:15px;line-height:1.7;text-align:center;'>
                  Vous pouvez également nous contacter directement sur WhatsApp :
                </p>

                <!-- BOUTON WHATSAPP -->
                <div style='text-align:center;margin:24px 0 12px;'>
                  <a href='{$whatsappLink}' target='_blank' style='display:inline-block;background:#25D366;color:#fff;padding:16px 36px;border-radius:50px;text-decoration:none;font-weight:bold;font-size:16px;box-shadow:0 4px 14px rgba(37,211,102,0.4);'>
                    &#128241; Contactez-nous sur WhatsApp
                  </a>
                </div>
                <p style='text-align:center;color:#666;font-size:13px;margin:6px 0 24px;'>
                  +1 (206) 336-3900
                </p>

                <div style='text-align:center;margin-top:20px;'>
                  <a href='mailto:infos@paisiblefly.com' style='display:inline-block;background:#1e3a5f;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:14px;'>
                    &#128231; infos@paisiblefly.com
                  </a>
                </div>
              </div>
              <div style='background:#1e3a5f;padding:20px;text-align:center;'>
                <p style='color:#bbdefb;margin:0;font-size:13px;'>110 Av. Lokolela, Immeuble Voici l'Homme 2ème Niveau, Kinshasa - RDC</p>
                <p style='color:#90caf9;margin:6px 0 0;font-size:12px;'>&copy; ".date('Y')." Paisible Fly - Agency &middot; Tous droits réservés</p>
              </div>
            </div>";
            $mail2->AltBody = "Bonjour {$nom},\n\nNous avons bien reçu votre message. Notre équipe va vous rappeler au plus tôt possible.\n\nContactez-nous sur WhatsApp : +1 (206) 336-3900\n\nPaisible Fly - Agency\ninfos@paisiblefly.com";
            $mail2->send();

        } catch (Exception $e) {
            // On ne bloque pas si l'accuse de reception client echoue
        }
    }
}

// Anti-cache pour que l'image booking.jpg soit toujours fraiche
$cacheBust = time();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Booking - Réservation de Voyages</title>

  <!-- ============================================================
       REDIRECTION VERS INDEX.PHP (affichage à l'intérieur de l'iframe)
       Si cette page est ouverte directement (ou via F5), on la recharge
       dans index.php pour conserver l'en-tête et le pied de page.
       ============================================================ -->
  <script>
    (function () {
      if (window.self === window.top) {
        try { sessionStorage.setItem('currentPage', '<?php echo $nomPageCourante; ?>'); } catch (e) {}
        window.location.replace('/');
      }
    })();
  </script>

  <!-- Anti-cache : image booking.jpg toujours rafraichie immediatement -->
  <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
  <meta http-equiv="Pragma" content="no-cache">
  <meta http-equiv="Expires" content="0">

  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Inter', sans-serif; background-color: #f5ebe0; color: #1e3a5f; min-height: 100vh; }

    .hero { position: relative; height: 50vh; min-height: 350px; overflow: hidden; }
    .hero-bg {
      position: absolute; inset: 0;
      background-image: url('booking.jpg?v=<?php echo $cacheBust; ?>');
      background-size: cover; background-position: center;
      background-color: #1e3a5f;
    }
    .hero-overlay { position: absolute; inset: 0; background: linear-gradient(to bottom, rgba(0,0,0,0.4), rgba(0,0,0,0.2), rgba(0,0,0,0.5)); }
    .hero-content { position: relative; z-index: 10; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 1rem; text-align: center; color: white; }
    .hero-title { font-family: 'Playfair Display', serif; font-size: 4rem; font-weight: 700; letter-spacing: 0.05em; text-shadow: 0 4px 6px rgba(0,0,0,0.3); animation: fadeIn 1s ease-out forwards; }
    .hero-subtitle { margin-top: 1rem; font-size: 1.25rem; font-weight: 300; letter-spacing: 0.05em; text-shadow: 0 2px 4px rgba(0,0,0,0.3); max-width: 32rem; }

    @keyframes fadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes floatPulse { 0%, 100% { transform: translateY(0) scale(1); } 50% { transform: translateY(-10px) scale(1.05); } }
    @keyframes glowRing { 0%, 100% { box-shadow: 0 10px 25px -5px rgba(0,0,0,0.2), 0 0 0 0 rgba(252,211,77,0); } 50% { box-shadow: 0 20px 40px -10px rgba(0,0,0,0.3), 0 0 0 8px rgba(252,211,77,0.4); } }
    @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }

    .quick-links { display: flex; justify-content: center; gap: 2.5rem; margin-top: -3rem; position: relative; z-index: 20; padding: 0 1rem; flex-wrap: wrap; }
    .quick-link-btn { display: flex; flex-direction: column; align-items: center; gap: 0.75rem; cursor: pointer; text-decoration: none; color: #1e3a5f; background: none; border: none; animation: floatPulse 2.6s ease-in-out infinite; }
    .quick-link-btn:nth-child(2) { animation-delay: 0.5s; }
    .quick-link-btn:nth-child(3) { animation-delay: 1s; }
    .quick-link-icon { width: 6rem; height: 6rem; background: white; border-radius: 9999px; display: flex; align-items: center; justify-content: center; animation: glowRing 2.6s ease-in-out infinite; transition: background 0.3s; }
    .quick-link-btn:nth-child(2) .quick-link-icon { animation-delay: 0.5s; }
    .quick-link-btn:nth-child(3) .quick-link-icon { animation-delay: 1s; }
    .quick-link-btn:hover .quick-link-icon { background: #fcd34d; }
    .quick-link-icon svg { width: 2.5rem; height: 2.5rem; color: #1e3a5f; transition: transform 0.3s; }
    .quick-link-btn:hover .quick-link-icon svg { transform: rotate(15deg) scale(1.1); }
    .quick-link-label { font-weight: 600; font-size: 1rem; letter-spacing: 0.02em; }

    .main-content { padding: 3rem 1rem; }
    .booking-card { max-width: 56rem; margin: 0 auto; background: white; border-radius: 1rem; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); overflow: hidden; display: flex; flex-direction: column; }
    @media (min-width: 1024px) { .booking-card { flex-direction: row; } }

    .tarifs-section { background-color: #1e3a5f; padding: 1.5rem; color: white; }
    @media (min-width: 1024px) { .tarifs-section { width: 33.333%; } }
    .tarifs-title { font-family: 'Playfair Display', serif; font-size: 1.5rem; font-weight: 700; margin-bottom: 1.5rem; }
    .tarif-item { display: flex; align-items: center; justify-content: space-between; padding-bottom: 0.75rem; margin-bottom: 1rem; border-bottom: 1px solid rgba(255,255,255,0.2); }
    .tarif-label { display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; }
    .tarif-label svg { width: 1.25rem; height: 1.25rem; flex-shrink: 0; }
    .tarif-price { font-weight: 600; color: #fcd34d; }
    .tarif-price.free { color: #4ade80; }
    .help-section { margin-top: 2rem; }
    .help-link { display: inline-block; color: #fcd34d; text-decoration: underline; text-underline-offset: 4px; font-weight: 600; transition: color 0.2s; }
    .help-link:hover { color: #fde68a; }
    .help-notice { margin-top: 0.75rem; font-size: 0.775rem; color: rgba(255,255,255,0.72); line-height: 1.55; }

    .form-section { padding: 1.5rem; }
    @media (min-width: 1024px) { .form-section { width: 66.666%; } }
    .form-grid { display: grid; gap: 1rem; margin-bottom: 1rem; }
    @media (min-width: 768px) { .form-grid { grid-template-columns: 1fr 1fr; } }
    .form-input, .form-select, .form-textarea { width: 100%; padding: 0.75rem 1rem; border: 1px solid #e5e7eb; border-radius: 0.75rem; font-family: 'Inter', sans-serif; font-size: 1rem; color: #1e3a5f; background-color: #f9fafb; transition: all 0.2s; margin-bottom: 1rem; }
    .form-input:focus, .form-select:focus, .form-textarea:focus { outline: none; border-color: #1e3a5f; box-shadow: 0 0 0 3px rgba(30,58,95,0.1); }
    .form-input::placeholder, .form-textarea::placeholder { color: #9ca3af; }
    .form-textarea { resize: none; }

    .submit-btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 1rem 3rem; background-color: #1e3a5f; color: white; font-family: 'Inter', sans-serif; font-size: 1rem; font-weight: 600; border: none; border-radius: 9999px; cursor: pointer; transition: all 0.2s; }
    .submit-btn:hover:not(:disabled) { transform: scale(1.02); box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
    .submit-btn:disabled { opacity: 0.7; cursor: not-allowed; }
    .submit-btn svg { width: 1.25rem; height: 1.25rem; }

    .success-message { display: none; flex-direction: column; align-items: center; justify-content: center; padding: 2rem; text-align: center; gap: 1rem; }
    .success-message.show { display: flex; }
    .success-icon { width: 4rem; height: 4rem; background-color: #dcfce7; border-radius: 9999px; display: flex; align-items: center; justify-content: center; }
    .success-icon svg { width: 2rem; height: 2rem; color: #16a34a; }
    .success-text { font-size: 1.125rem; font-weight: 600; color: #16a34a; }
    .success-info { color: #444; font-size: 0.95rem; line-height: 1.6; max-width: 28rem; }

    .whatsapp-btn { display: inline-flex; align-items: center; gap: 0.6rem; background: #25D366; color: #fff; padding: 0.9rem 2rem; border-radius: 9999px; text-decoration: none; font-weight: 700; font-size: 1rem; box-shadow: 0 6px 18px rgba(37,211,102,0.4); transition: all 0.2s; }
    .whatsapp-btn:hover { background: #1ebe57; transform: scale(1.04); }
    .whatsapp-btn svg { width: 1.3rem; height: 1.3rem; fill: #fff; }

    .reset-btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.75rem 2rem; background-color: #fbbf24; color: #1e3a5f; font-family: 'Inter', sans-serif; font-size: 1rem; font-weight: 600; border: none; border-radius: 9999px; cursor: pointer; transition: all 0.2s; }
    .reset-btn:hover { background-color: #f59e0b; transform: scale(1.02); }
    .reset-btn svg { width: 1.25rem; height: 1.25rem; }

    .error-box { background: #fee2e2; border: 1px solid #fca5a5; color: #991b1b; padding: 1rem; border-radius: 0.75rem; margin-bottom: 1rem; font-size: 0.9rem; }

    @media (max-width: 768px) {
      .hero-title { font-size: 2.5rem; }
      .hero-subtitle { font-size: 1rem; }
      .quick-links { gap: 1.5rem; margin-top: -2rem; }
      .quick-link-icon { width: 5rem; height: 5rem; }
      .quick-link-icon svg { width: 2rem; height: 2rem; }
    }
  </style>
</head>
<body>
  <main>
    <!-- Hero Section -->
    <section class="hero">
      <div class="hero-bg">
        <div class="hero-overlay"></div>
      </div>
      <div class="hero-content">
        <h1 class="hero-title">Booking</h1>
        <p class="hero-subtitle">Réservez maintenant et voyagez sereinement</p>
      </div>
    </section>

    <!-- Quick Links -->
    <div class="quick-links">
      <a href="https://paisiblefly.com/reservez-billet" target="_blank" rel="noopener noreferrer" class="quick-link-btn">
        <div class="quick-link-icon">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
        </div>
        <span class="quick-link-label">Billet</span>
      </a>
      <a href="https://paisiblefly.com/reservez-hotel" target="_blank" rel="noopener noreferrer" class="quick-link-btn">
        <div class="quick-link-icon">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
        </div>
        <span class="quick-link-label">Hotel</span>
      </a>
      <a href="https://paisiblefly.com/reservez-voyage" target="_blank" rel="noopener noreferrer" class="quick-link-btn">
        <div class="quick-link-icon">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
        <span class="quick-link-label">Voyage</span>
      </a>
    </div>

    <!-- Main Content -->
    <section class="main-content" id="bookingSection">
      <div class="booking-card">
        <!-- Tarifs -->
        <div class="tarifs-section">
          <h2 class="tarifs-title">Nos Tarifs</h2>
          <div class="tarif-item">
            <span class="tarif-label">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
              Réservation Billet
            </span>
            <span class="tarif-price">20$</span>
          </div>
          <div class="tarif-item">
            <span class="tarif-label">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
              Réservation Hotel
            </span>
            <span class="tarif-price">15$</span>
          </div>
          <div class="tarif-item">
            <span class="tarif-label">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
              Réservation Voyage
            </span>
            <span class="tarif-price free">Gratuit</span>
          </div>
          <div class="help-section">
            <a href="#bookingSection" class="help-link">Besoin d'aide ?</a>
            <p class="help-notice">Ce formulaire est uniquement pour un besoin d'aide au cas que vous n'arrivez pas de faire la réservation mais pour réservez veuillez cliquez les trois boutons ci-dessus.</p>
          </div>
        </div>

        <!-- Form -->
        <div class="form-section">

          <?php if (!$success): ?>
            <?php if ($error): ?>
              <div class="error-box"><strong>Erreur :</strong> <?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form id="bookingForm" method="POST" action="">
              <input type="hidden" name="besoin_aide_booking" value="1">
              <div class="form-grid">
                <input type="text"  name="nom"   placeholder="Votre Nom"   required class="form-input">
                <input type="email" name="email" placeholder="Votre Email" required class="form-input">
              </div>
              <select name="type_reservation" id="typeReservation" required class="form-select">
                <option value="" disabled selected>Type de réservation</option>
                <option value="billet">Billet</option>
                <option value="hotel">Hotel</option>
                <option value="voyage">Voyage</option>
              </select>
              <textarea name="preoccupation" rows="3" placeholder="Votre préoccupation ou message ici (optionnel)" class="form-textarea"></textarea>
              <button type="submit" class="submit-btn" id="submitBtn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                Envoyer
              </button>
            </form>
          <?php else: ?>

            <!-- ÉCRAN DE SUCCÈS -->
            <div class="success-message show">
              <div class="success-icon">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
              </div>
              <p class="success-text">Merci <?php echo htmlspecialchars($nomEnv); ?>, votre message a bien été envoyé.</p>
              <p class="success-info">
                Un email de confirmation vient de vous être envoyé à
                <strong><?php echo htmlspecialchars($emailEnv); ?></strong>.<br>
                Notre équipe va vous rappeler au plus tôt possible.
              </p>

              <a href="https://wa.me/12063363900" target="_blank" rel="noopener" class="whatsapp-btn">
                <svg viewBox="0 0 24 24"><path d="M20.52 3.48A11.83 11.83 0 0012.04 0C5.5 0 .2 5.3.2 11.84c0 2.09.55 4.13 1.6 5.93L0 24l6.39-1.68a11.83 11.83 0 005.65 1.44h.01c6.54 0 11.85-5.3 11.85-11.84 0-3.17-1.23-6.15-3.38-8.44zM12.05 21.6h-.01a9.74 9.74 0 01-4.96-1.36l-.36-.21-3.79 1 .96-3.7-.23-.38a9.78 9.78 0 01-1.5-5.21c0-5.41 4.4-9.8 9.81-9.8 2.62 0 5.08 1.02 6.93 2.87a9.74 9.74 0 012.87 6.94c0 5.41-4.4 9.8-9.72 9.85zm5.36-7.34c-.29-.15-1.74-.86-2.01-.96-.27-.1-.47-.15-.66.15-.2.29-.76.96-.93 1.16-.17.2-.34.22-.63.07-.29-.15-1.24-.46-2.36-1.46-.87-.78-1.46-1.74-1.63-2.03-.17-.29-.02-.45.13-.59.13-.13.29-.34.44-.51.15-.17.2-.29.29-.49.1-.2.05-.37-.02-.51-.07-.15-.66-1.59-.9-2.18-.24-.57-.48-.49-.66-.5-.17-.01-.37-.01-.57-.01s-.51.07-.78.37c-.27.29-1.02 1-1.02 2.44s1.05 2.83 1.2 3.03c.15.2 2.07 3.16 5.02 4.43.7.3 1.25.48 1.68.62.71.22 1.35.19 1.86.12.57-.09 1.74-.71 1.99-1.4.24-.69.24-1.27.17-1.4-.07-.13-.27-.2-.56-.34z"/></svg>
                Contactez-nous sur WhatsApp
              </a>
              <p style="color:#666;font-size:0.85rem;margin-top:-0.3rem;">+1 (206) 336-3900</p>

              <a href="booking.php" class="reset-btn">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                Nouvelle Demande
              </a>
            </div>

          <?php endif; ?>
        </div>
      </div>
    </section>
  </main>

  <script>
    // Spinner de chargement pendant l'envoi
    var formEl = document.getElementById('bookingForm');
    if (formEl) {
      formEl.addEventListener('submit', function () {
        var submitBtn = document.getElementById('submitBtn');
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.innerHTML = '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="animation: spin 1s linear infinite; width: 1.25rem; height: 1.25rem;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg> Envoi en cours...';
        }
      });
    }
  </script>
</body>
</html>
