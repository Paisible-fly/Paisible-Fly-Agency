<?php
/**
 * Politique de confidentialité — Paisible Fly Agency
 * Page autonome (comme conditions.php) — pas dans l’iframe du site.
 * URL Meta : https://paisiblefly.com/politique.php
 */
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Politique de Confidentialité - Paisible Fly</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Politique de confidentialité de Paisible Fly - Agency (voyage, fret, messagerie).">
  <link rel="icon" href="https://paisiblefly.com/logo.jpg">

  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet" />
  <style>
    :root {
      --bg-dark: #0a192f;
      --card-bg: rgba(17, 34, 64, 0.8);
      --accent-gold: #ffcc00;
      --accent-blue: #00d2ff;
      --text-main: #e6f1ff;
      --text-dim: #8892b0;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      background: var(--bg-dark);
      background-image: radial-gradient(circle at 50% -20%, #112240, #0a192f);
      color: var(--text-main);
      line-height: 1.8;
    }

    header {
      padding: 80px 20px;
      text-align: center;
      background: linear-gradient(rgba(0,0,0,0.3), transparent);
    }

    header h1 {
      font-size: clamp(28px, 5vw, 42px);
      margin: 0;
      color: #fff;
      text-transform: uppercase;
      letter-spacing: 2px;
    }

    header p {
      color: var(--accent-blue);
      font-weight: 600;
      margin-top: 10px;
    }

    .container {
      max-width: 950px;
      margin: -40px auto 60px;
      background: var(--card-bg);
      padding: 50px 40px;
      border-radius: 20px;
      border: 1px solid rgba(255, 255, 255, 0.1);
      box-shadow: 0 20px 40px rgba(0,0,0,0.4);
      backdrop-filter: blur(10px);
    }

    .intro-box {
      border-bottom: 1px solid rgba(255,255,255,0.1);
      margin-bottom: 40px;
      padding-bottom: 20px;
      text-align: center;
    }

    .section { margin-bottom: 45px; }

    .section h2 {
      color: var(--accent-gold);
      font-size: 22px;
      display: flex;
      align-items: center;
      gap: 15px;
      margin-bottom: 20px;
    }

    .section h2 i {
      font-size: 18px;
      background: rgba(255, 204, 0, 0.1);
      padding: 10px;
      border-radius: 8px;
    }

    .section p, .section li {
      color: var(--text-dim);
      font-size: 16px;
    }

    ul {
      list-style: none;
      padding: 0;
    }

    ul li {
      margin-bottom: 12px;
      padding-left: 30px;
      position: relative;
    }

    ul li::before {
      content: "→";
      position: absolute;
      left: 0;
      color: var(--accent-blue);
      font-weight: bold;
    }

    .highlight {
      color: var(--text-main);
      font-weight: 600;
    }

    a { color: var(--accent-blue); font-weight: 700; text-decoration: none; }
    a:hover { text-decoration: underline; }

    footer {
      text-align: center;
      padding: 40px;
      color: var(--text-dim);
      font-size: 14px;
      border-top: 1px solid rgba(255,255,255,0.05);
    }

    .contact-cta {
      background: rgba(0, 210, 255, 0.05);
      border: 1px dashed var(--accent-blue);
      padding: 25px;
      border-radius: 12px;
      text-align: center;
    }

    @media (max-width: 768px) {
      .container { margin: 20px; padding: 30px 20px; }
      header { padding: 50px 20px; }
    }
  </style>
</head>
<body>

  <header>
    <h1>Engagement de Confidentialité</h1>
    <p>Paisible Fly – Votre Partenaire Voyage en RDC</p>
  </header>

  <div class="container">
    <div class="intro-box">
      <p>Chez <span class="highlight">Paisible Fly</span>, nous comprenons que la sécurité de vos données est aussi importante que la sécurité de votre vol. Cette politique définit notre engagement à protéger vos informations personnelles conformément aux standards internationaux et aux lois en vigueur en République Démocratique du Congo.</p>
      <p style="margin-top:12px;font-size:14px;opacity:.85;">Dernière mise à jour : <?= date('d/m/Y') ?></p>
    </div>

    <div class="section">
      <h2><i class="fas fa-database"></i> 1. Quelles informations collectons-nous ?</h2>
      <p>Pour organiser votre voyage et nos services sans faille, nous pouvons recueillir :</p>
      <ul>
        <li><span class="highlight">Identité :</span> Noms, prénoms et informations de votre passeport ou carte d'identité.</li>
        <li><span class="highlight">Contact :</span> Adresse e-mail, numéro de téléphone et adresse physique.</li>
        <li><span class="highlight">Voyage :</span> Destinations, dates, préférences et besoins spécifiques (santé / mobilité).</li>
        <li><span class="highlight">Dossiers administratifs :</span> Références de dossiers, pièces justificatives et informations liées aux formalités (visa, NIF, etc.).</li>
        <li><span class="highlight">Preuves de paiement :</span> Captures ou références de transactions (Mobile Money, virements) pour validation.</li>
        <li><span class="highlight">Messagerie :</span> Contenu et métadonnées nécessaires aux échanges de support (y compris via WhatsApp Business / Meta lorsque vous nous contactez).</li>
      </ul>
    </div>

    <div class="section">
      <h2><i class="fas fa-shield-alt"></i> 2. Pourquoi vos données sont-elles entre de bonnes mains ?</h2>
      <p>L'utilisation de vos données est strictement limitée à l'excellence de notre service :</p>
      <ul>
        <li>Émission et suivi de vos billets auprès des compagnies locales et internationales.</li>
        <li>Assistance proactive en cas de modification de vol ou d'urgence.</li>
        <li>Simplification de vos démarches administratives (visas, formalités, dossiers).</li>
        <li>Réponses à vos demandes via nos canaux officiels (site, e-mail, messagerie professionnelle).</li>
        <li>Envoi d'informations utiles ou d'offres liées à nos services, lorsque vous y avez consenti.</li>
      </ul>
    </div>

    <div class="section">
      <h2><i class="fas fa-handshake"></i> 3. Partage et Transparence</h2>
      <p>Nous ne vendons jamais vos données. Elles sont partagées uniquement avec :</p>
      <ul>
        <li>Les <span class="highlight">prestataires de services</span> directs (compagnies aériennes, hôtels, assureurs).</li>
        <li>Les <span class="highlight">autorités</span> lorsque la réglementation l'exige pour votre voyage ou votre dossier.</li>
        <li>Nos <span class="highlight">partenaires technologiques</span> qui sécurisent notre plateforme (hébergement, messagerie Meta / WhatsApp Business API, outils internes).</li>
      </ul>
    </div>

    <div class="section">
      <h2><i class="fas fa-comments"></i> 4. Messagerie et API WhatsApp (Meta)</h2>
      <p>
        Lorsque vous échangez avec Paisible Fly via WhatsApp Business, les messages et informations
        techniques associées peuvent être traités pour assurer le support client, dans le respect
        des politiques de Meta et de la présente politique.
      </p>
      <ul>
        <li>Usage limité au suivi de vos demandes et dossiers.</li>
        <li>Pas de revente des conversations à des tiers.</li>
        <li>Conservation uniquement pour la durée nécessaire au service et aux obligations légales.</li>
      </ul>
    </div>

    <div class="section">
      <h2><i class="fas fa-lock"></i> 5. Sécurité : Une priorité absolue</h2>
      <p>Dans un environnement numérique dynamique, nous protégeons vos données via :</p>
      <ul>
        <li>Un accès chiffré (HTTPS / SSL) sur notre site.</li>
        <li>Un accès restreint : seuls les agents autorisés consultent les pièces de votre dossier.</li>
        <li>Des mesures techniques et organisationnelles pour prévenir les accès non autorisés.</li>
      </ul>
    </div>

    <div class="section">
      <h2><i class="fas fa-user-check"></i> 6. Vos Droits &amp; Contrôle</h2>
      <p>En tant que client Paisible Fly, vous gardez le contrôle. Vous pouvez demander :</p>
      <ul>
        <li>L'accès aux informations que nous détenons sur vous.</li>
        <li>La correction d'une erreur sur votre dossier.</li>
        <li>La limitation ou la suppression de certaines données, dans les limites légales et opérationnelles.</li>
        <li>Le retrait du consentement pour les communications marketing.</li>
      </ul>
    </div>

    <div class="section">
      <h2><i class="fas fa-child"></i> 7. Mineurs</h2>
      <p>
        Nos services s'adressent principalement aux adultes. Les dossiers de mineurs sont traités
        avec le consentement et sous la responsabilité du parent ou tuteur légal.
      </p>
    </div>

    <div class="section">
      <h2><i class="fas fa-sync-alt"></i> 8. Mises à jour</h2>
      <p>
        Nous pouvons actualiser cette politique pour refléter l'évolution de nos services ou de la loi.
        La date de mise à jour figurant en tête de page fait foi.
      </p>
    </div>

    <div class="section">
      <div class="contact-cta">
        <h2 style="justify-content: center; border:none;"><i class="fas fa-globe"></i> Une question ?</h2>
        <p>Notre équipe est à votre disposition pour clarifier tout point relatif à votre vie privée.</p>
        <p><span class="highlight">Email :</span> <a href="mailto:infos@paisiblefly.com">infos@paisiblefly.com</a></p>
        <p><span class="highlight">Site :</span> <a href="https://paisiblefly.com" target="_blank" rel="noopener">https://paisiblefly.com</a></p>
      </div>
    </div>
  </div>

  <footer>
    &copy; <?= date('Y') ?> <strong style="color:var(--text-main);">Paisible Fly Agency</strong> &mdash; Tous droits réservés
    <br><a href="https://paisiblefly.com" style="color:var(--accent-blue);">Retour au site</a>
    · <a href="https://paisiblefly.com/conditions.php" style="color:var(--accent-blue);">Conditions de service</a>
  </footer>

</body>
</html>
