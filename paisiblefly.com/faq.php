<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$success = false;
$error   = false;

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_faq']) && $_POST['action_faq'] === 'faq_contact') {

    require 'phpmailer/Exception.php';
    require 'phpmailer/PHPMailer.php';
    require 'phpmailer/SMTP.php';

    $nom_client   = htmlspecialchars(trim($_POST['nom_client']   ?? ''));
    $email_client = htmlspecialchars(trim($_POST['email_client'] ?? ''));
    $msg_client   = htmlspecialchars(trim($_POST['message_client'] ?? ''));

    if ($nom_client && $email_client && $msg_client) {
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = 'smtp.hostinger.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'infos@paisiblefly.com';
            $mail->Password   = '';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port       = 465;
            $mail->CharSet    = 'UTF-8';
            $mail->setFrom('infos@paisiblefly.com', 'Paisible Fly – Agency');
            $mail->addAddress('infos@paisiblefly.com');
            $mail->isHTML(true);
            $mail->Subject = 'FAQ – ' . $nom_client;
            $body  = '<h2 style="color:#e61e25;">Nouveau message reçu via la FAQ</h2>';
            $body .= '<p><strong>Nom :</strong> ' . $nom_client . '</p>';
            $body .= '<p><strong>E-mail :</strong> ' . $email_client . '</p>';
            $body .= '<p><strong>Message :</strong><br>' . nl2br($msg_client) . '</p>';
            $body .= '<br><hr><p><small>Envoyé depuis la page FAQ de paisiblefly.com</small></p>';
            $mail->Body = $body;
            $mail->send();

            $mail2 = new PHPMailer(true);
            $mail2->isSMTP();
            $mail2->Host       = 'smtp.hostinger.com';
            $mail2->SMTPAuth   = true;
            $mail2->Username   = 'infos@paisiblefly.com';
            $mail2->Password   = '';
            $mail2->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail2->Port       = 465;
            $mail2->CharSet    = 'UTF-8';
            $mail2->setFrom('infos@paisiblefly.com', 'Paisible Fly – Agency');
            $mail2->addAddress($email_client, $nom_client);
            $mail2->isHTML(true);
            $mail2->Subject = 'Accusé de réception – Paisible Fly Agency';
            $b2  = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #eee;border-radius:8px;overflow:hidden;">';
            $b2 .= '<div style="background:#e61e25;padding:30px;text-align:center;"><h1 style="color:#fff;margin:0;">Paisible Fly – Agency</h1></div>';
            $b2 .= '<div style="padding:30px;"><p>Bonjour <strong>' . $nom_client . '</strong>,</p>';
            $b2 .= '<p>Nous avons bien reçu votre message. Notre équipe vous répondra dans les plus brefs délais.</p>';
            $b2 .= '<blockquote style="border-left:4px solid #e61e25;margin:20px 0;padding:10px 20px;background:#f9f9f9;color:#555;">' . nl2br($msg_client) . '</blockquote>';
            $b2 .= '<p>Pour toute urgence :<br>📞 +243 84 444 4486 &nbsp;|&nbsp; 💬 WhatsApp : +1 (206) 336-3900</p>';
            $b2 .= '<p style="margin-top:20px;">Cordialement,<br><strong style="color:#e61e25;">L\'équipe Paisible Fly – Agency</strong></p></div>';
            $b2 .= '<div style="background:#111;padding:15px;text-align:center;color:#888;font-size:12px;">© 2026 Paisible Fly – Agency.</div></div>';
            $mail2->Body = $b2;
            $mail2->send();

            $success = true;
        } catch (Exception $e) {
            $error = true;
        }
    } else {
        $error = true;
    }
}

// Nom de la page courante (sans .php) utilisé par le script de redirection vers index
$nomPageCourante = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FAQ – Paisible Fly Agency</title>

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
        :root {
            --rouge: #e61e25;
            --rouge-dark: #b71c1c;
            --blanc: #ffffff;
            --gris: #f4f4f4;
            --gris-bord: #e0e0e0;
            --texte: #333333;
            --texte-muted: #666666;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Arial, sans-serif; }
        body { background: #f0f0f0; color: var(--texte); }

        /* ICÔNES AU-DESSUS DE LA BARRE ROUGE */
        .cat-section { background: var(--blanc); padding: 30px 20px 20px; }
        .faq-categories { max-width: 860px; margin: 0 auto; display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
        .cat-card { background: var(--gris); border-radius: 14px; padding: 22px 10px; text-align: center; cursor: pointer; transition: all 0.3s ease; border: 2px solid transparent; }
        .cat-card:hover, .cat-card.active { border-color: var(--rouge); background: var(--blanc); transform: translateY(-3px); box-shadow: 0 6px 20px rgba(230,30,37,0.18); }
        .cat-card i { font-size: 30px; color: var(--rouge); margin-bottom: 10px; display: block; }
        .cat-card span { font-size: 13px; font-weight: 600; color: var(--texte); display: block; line-height: 1.3; }

        /* BARRE ROUGE */
        .faq-hero { background: linear-gradient(135deg, var(--rouge) 0%, var(--rouge-dark) 100%); padding: 40px 20px; text-align: center; color: var(--blanc); }
        .faq-hero h1 { font-size: 34px; font-weight: 800; margin-bottom: 10px; letter-spacing: 1px; }
        .faq-hero p { font-size: 15px; opacity: 0.92; max-width: 560px; margin: 0 auto; line-height: 1.7; }

        /* WRAPPER */
        .faq-wrapper { max-width: 860px; margin: 30px auto 50px; padding: 0 16px; }

        /* LANGUE */
        .lang-switcher { display: flex; gap: 10px; margin-bottom: 20px; }
        .lang-switcher button { cursor: pointer; font-weight: 600; background: transparent; color: var(--rouge); border: 2px solid var(--rouge); border-radius: 50px; padding: 8px 28px; transition: all 0.3s ease; font-size: 14px; }
        .lang-switcher button.active { background: var(--rouge); color: var(--blanc); }

        /* RECHERCHE */
        .faq-search { margin-bottom: 24px; position: relative; }
        .faq-search input { width: 100%; padding: 13px 20px 13px 46px; font-size: 15px; border: 2px solid var(--gris-bord); border-radius: 12px; outline: none; background: var(--blanc); transition: border-color 0.3s; }
        .faq-search input:focus { border-color: var(--rouge); }
        .faq-search i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #aaa; font-size: 17px; }

        /* ACCORDION */
        .faq-block { background: var(--blanc); border-radius: 14px; box-shadow: 0 4px 15px rgba(0,0,0,0.07); overflow: hidden; margin-bottom: 30px; }
        .faq-item { border-bottom: 1px solid var(--gris-bord); }
        .faq-item:last-child { border-bottom: none; }
        .faq-question { font-weight: 600; cursor: pointer; padding: 18px 22px; display: flex; justify-content: space-between; align-items: center; font-size: 15px; transition: background 0.2s; color: var(--texte); user-select: none; }
        .faq-question:hover { background: #fff5f5; }
        .faq-question.open { color: var(--rouge); background: #fff5f5; }
        .faq-question .arrow { color: var(--rouge); font-size: 16px; transition: transform 0.35s ease; flex-shrink: 0; margin-left: 12px; }
        .faq-question.open .arrow { transform: rotate(180deg); }
        .faq-answer { max-height: 0; overflow: hidden; transition: max-height 0.4s ease, padding 0.3s ease; padding: 0 22px; font-size: 14px; line-height: 1.75; color: var(--texte-muted); background: #fafafa; }
        .faq-answer.open { max-height: 400px; padding: 14px 22px 20px; }
        .faq-answer a { color: var(--rouge); font-weight: bold; text-decoration: none; }
        .faq-answer strong { color: var(--texte); }

        /* FORMULAIRE */
        .contact-block { background: var(--blanc); border-radius: 14px; box-shadow: 0 4px 15px rgba(0,0,0,0.07); padding: 38px; }
        .contact-block h2 { text-align: center; font-size: 21px; font-weight: 700; margin-bottom: 26px; }
        .contact-block h2 span { color: var(--rouge); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { font-size: 13px; font-weight: 600; color: #888; margin-bottom: 6px; }
        .form-group input, .form-group textarea { padding: 12px 15px; border: 2px solid var(--gris-bord); border-radius: 10px; font-size: 14px; outline: none; transition: border-color 0.3s; font-family: inherit; resize: none; }
        .form-group input:focus, .form-group textarea:focus { border-color: var(--rouge); }
        .form-group textarea { height: 120px; }
        .btn-envoyer { width: 100%; padding: 15px; background: var(--rouge); color: var(--blanc); border: none; border-radius: 10px; font-size: 16px; font-weight: 700; cursor: pointer; margin-top: 6px; transition: all 0.3s ease; display: flex; align-items: center; justify-content: center; gap: 10px; }
        .btn-envoyer:hover { background: var(--rouge-dark); transform: scale(1.02); }

        /* ALERTES */
        .alert-success { background: #e8f5e9; border-left: 5px solid #43a047; color: #2e7d32; border-radius: 10px; padding: 18px 22px; margin-bottom: 20px; display: flex; align-items: flex-start; gap: 14px; }
        .alert-success i { font-size: 22px; margin-top: 2px; }
        .alert-success strong { display: block; font-size: 15px; margin-bottom: 4px; }
        .alert-success span { font-size: 14px; }
        .alert-error { background: #ffebee; border-left: 5px solid var(--rouge); color: #c62828; border-radius: 10px; padding: 14px 20px; margin-bottom: 20px; font-size: 14px; }

        /* RESPONSIVE */
        @media (max-width: 640px) {
            .faq-categories { grid-template-columns: repeat(2, 1fr); }
            .form-row { grid-template-columns: 1fr; }
            .faq-hero h1 { font-size: 24px; }
            .contact-block { padding: 22px 16px; }
        }
    </style>
</head>
<body>

<!-- ===== ICÔNES AU-DESSUS DE LA BARRE ROUGE ===== -->
<div class="cat-section">
    <div class="faq-categories">
        <div class="cat-card active" onclick="filterCat('tous', this)">
            <i class="fas fa-plane-departure"></i>
            <span>Vols &amp; Réservations</span>
        </div>
        <div class="cat-card" onclick="filterCat('paiement', this)">
            <i class="fas fa-credit-card"></i>
            <span>Paiement &amp; Facturation</span>
        </div>
        <div class="cat-card" onclick="filterCat('visa', this)">
            <i class="fas fa-passport"></i>
            <span>Visa &amp; Documents</span>
        </div>
        <div class="cat-card" onclick="filterCat('cargo', this)">
            <i class="fas fa-box-open"></i>
            <span>Fret &amp; Cargo</span>
        </div>
    </div>
</div>

<!-- ===== BARRE ROUGE ===== -->
<div class="faq-hero">
    <h1><i class="fas fa-circle-question"></i> Questions Fréquentes</h1>
    <p>Trouvez rapidement des réponses à vos questions. Si vous ne trouvez pas ce que vous cherchez, contactez-nous via le formulaire ci-dessous.</p>
</div>

<!-- ===== CONTENU ===== -->
<div class="faq-wrapper">

    <div class="lang-switcher">
        <button id="btn-fr" class="active" onclick="switchLang('fr')">🇫🇷 FRANÇAIS</button>
        <button id="btn-en" onclick="switchLang('en')">🇬🇧 ENGLISH</button>
    </div>

    <div class="faq-search">
        <i class="fas fa-magnifying-glass"></i>
        <input type="text" id="search-input" placeholder="Une question ? Cherchez ici..." oninput="filterSearch(this.value)">
    </div>

    <!-- FAQ FRANÇAIS -->
    <div class="faq-block" id="faq-fr">

        <div class="faq-item" data-cat="tous">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>✈️ Comment réserver un billet d'avion ?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Réservez directement sur <a href="javascript:void(0)" onclick="parent.showIframe('reservez-voyage')">paisiblefly.com</a> via le bouton "Réservez". Notre équipe est également disponible 24h/24 par téléphone ou WhatsApp.
            </div>
        </div>

        <div class="faq-item" data-cat="cargo">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>📦 Proposez-vous un service de fret (cargo) ?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Oui, Paisible Fly gère l'envoi de vos colis et marchandises à l'international. Contactez-nous au <strong>+243 84 444 4486</strong> pour un devis basé sur le poids et la destination.
            </div>
        </div>

        <div class="faq-item" data-cat="visa">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>🛡️ Proposez-vous une assurance voyage ?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Absolument. Nous proposons des polices d'assurance couvrant les frais médicaux, les annulations et les bagages perdus pour voyager l'esprit tranquille.
            </div>
        </div>

        <div class="faq-item" data-cat="visa">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>📄 Offrez-vous une assistance Visa &amp; Passeport ?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Oui, notre équipe vous accompagne dans la constitution et le dépôt de votre dossier. Nous traitons les visas touristiques, d'affaires et d'immigration.
            </div>
        </div>

        <div class="faq-item" data-cat="paiement">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>💳 Quels sont les moyens de paiement acceptés ?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Nous acceptons Mobile Money (M-Pesa, Airtel, Orange Money), les cartes Visa/UBA et les transferts bancaires internationaux.
            </div>
        </div>

        <div class="faq-item" data-cat="tous">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>📞 Comment vous joindre en urgence ?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Par téléphone au <strong>+243 84 444 4486</strong> ou via <a href="https://wa.me/12063363900" target="_blank">WhatsApp au +1 (206) 336-3900</a>. Disponibles 24h/24 et 7j/7.
            </div>
        </div>

        <div class="faq-item" data-cat="tous">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>🌍 Quelles destinations desservez-vous ?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Nous couvrons l'Afrique, l'Europe, l'Amérique du Nord et du Sud, le Moyen-Orient et l'Asie. Consultez notre page "Nos Destinations" pour la liste complète.
            </div>
        </div>

        <div class="faq-item" data-cat="paiement">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>🔄 Quelle est la politique d'annulation et de remboursement ?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Les conditions varient selon la compagnie aérienne et le type de billet. Contactez-nous dès que possible pour étudier votre dossier et vous orienter vers la meilleure solution.
            </div>
        </div>

    </div>

    <!-- FAQ ANGLAIS (masqué par défaut) -->
    <div class="faq-block" id="faq-en" style="display:none;">

        <div class="faq-item" data-cat="tous">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>✈️ How to book a flight ticket?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Book directly on <a href="javascript:void(0)" onclick="parent.showIframe('reservez-voyage')">paisiblefly.com</a> by clicking "Réservez". Our team is also available 24/7 by phone or WhatsApp.
            </div>
        </div>

        <div class="faq-item" data-cat="cargo">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>📦 Do you offer cargo/freight services?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Yes, Paisible Fly handles international shipping for your packages and goods. Call us at <strong>+243 84 444 4486</strong> for a quote based on weight and destination.
            </div>
        </div>

        <div class="faq-item" data-cat="visa">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>🛡️ Do you provide travel insurance?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Absolutely. We offer insurance policies covering medical expenses, cancellations and lost luggage for a peaceful trip.
            </div>
        </div>

        <div class="faq-item" data-cat="visa">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>📄 Do you provide Visa &amp; Passport assistance?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Yes, our team assists you with document preparation and submission. We handle tourist, business and immigration visas.
            </div>
        </div>

        <div class="faq-item" data-cat="paiement">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>💳 What payment methods do you accept?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                We accept Mobile Money (M-Pesa, Airtel, Orange Money), Visa/UBA Cards, and international bank transfers.
            </div>
        </div>

        <div class="faq-item" data-cat="tous">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>📞 How to reach you in an emergency?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Call us at <strong>+243 84 444 4486</strong> or <a href="https://wa.me/12063363900" target="_blank">WhatsApp at +1 (206) 336-3900</a>. Available 24/7.
            </div>
        </div>

        <div class="faq-item" data-cat="tous">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>🌍 Which destinations do you serve?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                We cover Africa, Europe, North and South America, the Middle East and Asia. See our "Nos Destinations" page for the full list.
            </div>
        </div>

        <div class="faq-item" data-cat="paiement">
            <div class="faq-question" onclick="toggleFAQ(this)">
                <span>🔄 What is your cancellation and refund policy?</span>
                <i class="fas fa-chevron-down arrow"></i>
            </div>
            <div class="faq-answer">
                Conditions vary by airline and ticket type. Contact us as soon as possible so we can find the best solution for you.
            </div>
        </div>

    </div>

    <!-- FORMULAIRE DE CONTACT -->
    <div class="contact-block">
        <h2>Vous avez d'autres questions ? <span>Contactez-nous</span></h2>

        <?php if ($success): ?>
        <div class="alert-success">
            <i class="fas fa-circle-check"></i>
            <div>
                <strong>Message envoyé avec succès !</strong>
                <span>Merci ! Un accusé de réception a été envoyé à votre adresse e-mail. Notre équipe vous répondra très rapidement.</span>
            </div>
        </div>
        <?php elseif ($error): ?>
        <div class="alert-error">
            <i class="fas fa-triangle-exclamation"></i>
            Veuillez remplir tous les champs correctement et réessayer.
        </div>
        <?php endif; ?>

        <?php if (!$success): ?>
        <form method="POST" action="">
            <input type="hidden" name="action_faq" value="faq_contact">
            <div class="form-row">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Nom complet *</label>
                    <input type="text" name="nom_client" placeholder="Votre nom complet" required>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Adresse e-mail *</label>
                    <input type="email" name="email_client" placeholder="votre@email.com" required>
                </div>
            </div>
            <div class="form-group" style="margin-bottom:16px;">
                <label><i class="fas fa-comment-dots"></i> Votre message *</label>
                <textarea name="message_client" placeholder="Décrivez votre question ou demande..." required></textarea>
            </div>
            <button type="submit" class="btn-envoyer">
                <i class="fas fa-paper-plane"></i> Envoyer le message
            </button>
        </form>
        <?php endif; ?>
    </div>

</div>

<script>
    function toggleFAQ(btn) {
        var answer = btn.nextElementSibling;
        var isOpen = btn.classList.contains('open');
        document.querySelectorAll('.faq-question').forEach(function(q) { q.classList.remove('open'); });
        document.querySelectorAll('.faq-answer').forEach(function(a) { a.classList.remove('open'); });
        if (!isOpen) { btn.classList.add('open'); answer.classList.add('open'); }
    }

    function switchLang(lang) {
        document.getElementById('faq-fr').style.display = lang === 'fr' ? 'block' : 'none';
        document.getElementById('faq-en').style.display = lang === 'en' ? 'block' : 'none';
        document.getElementById('btn-fr').classList.toggle('active', lang === 'fr');
        document.getElementById('btn-en').classList.toggle('active', lang === 'en');
        document.getElementById('search-input').value = '';
    }

    function filterSearch(term) {
        var frVisible = document.getElementById('faq-en').style.display === 'none';
        var block = document.getElementById(frVisible ? 'faq-fr' : 'faq-en');
        block.querySelectorAll('.faq-item').forEach(function(item) {
            item.style.display = item.innerText.toLowerCase().includes(term.toLowerCase()) ? 'block' : 'none';
        });
    }

    function filterCat(cat, el) {
        document.querySelectorAll('.cat-card').forEach(function(c) { c.classList.remove('active'); });
        el.classList.add('active');
        document.querySelectorAll('.faq-item').forEach(function(item) {
            var itemCat = item.getAttribute('data-cat');
            item.style.display = (cat === 'tous' || itemCat === cat || itemCat === 'tous') ? 'block' : 'none';
        });
    }
</script>

</body>
</html>
