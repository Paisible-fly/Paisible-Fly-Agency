<?php
/**
 * Conditions de service — Paisible Fly Agency
 * URL Meta : https://paisiblefly.com/conditions.php
 */
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$updated = '26 juillet 2026';
?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Conditions de service — Paisible Fly Agency</title>
  <meta name="description" content="Conditions de service de Paisible Fly - Agency (voyage, fret, transferts, messagerie WhatsApp).">
  <link rel="icon" href="https://paisiblefly.com/logo.jpg">
  <style>
    :root {
      --navy: #0b3d6e;
      --ink: #0f172a;
      --muted: #64748b;
      --line: #e2e8f0;
      --bg: #f8fafc;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      color: var(--ink);
      background:
        radial-gradient(1200px 500px at 10% -10%, rgba(11,61,110,.12), transparent 60%),
        linear-gradient(180deg, #fff 0%, var(--bg) 100%);
      line-height: 1.65;
    }
    .top {
      background: var(--navy);
      color: #fff;
      padding: 1.1rem 1.25rem;
    }
    .top-inner {
      max-width: 860px;
      margin: 0 auto;
      display: flex;
      align-items: center;
      gap: .75rem;
    }
    .top img {
      width: 42px; height: 42px; border-radius: 999px;
      object-fit: cover; background: #fff;
    }
    .top strong { display: block; font-size: 1.05rem; }
    .top span { opacity: .85; font-size: .82rem; }
    main {
      max-width: 860px;
      margin: 0 auto;
      padding: 1.75rem 1.25rem 3rem;
    }
    h1 {
      margin: 0 0 .35rem;
      color: var(--navy);
      font-size: clamp(1.45rem, 3vw, 1.9rem);
      font-weight: 800;
    }
    .meta { color: var(--muted); font-size: .9rem; margin: 0 0 1.5rem; }
    h2 {
      margin: 1.6rem 0 .55rem;
      color: var(--navy);
      font-size: 1.1rem;
      font-weight: 800;
      border-top: 1px solid var(--line);
      padding-top: 1.1rem;
    }
    p, li { color: #334155; }
    ul { padding-left: 1.2rem; }
    a { color: var(--navy); font-weight: 700; }
    .card {
      background: #fff;
      border: 1px solid var(--line);
      border-radius: 1rem;
      padding: 1.25rem 1.35rem 1.5rem;
      box-shadow: 0 10px 30px rgba(15, 23, 42, .05);
    }
    footer {
      margin-top: 1.5rem;
      color: var(--muted);
      font-size: .82rem;
      text-align: center;
    }
  </style>
</head>
<body>
  <header class="top">
    <div class="top-inner">
      <img src="https://paisiblefly.com/logo.jpg" alt="Paisible Fly">
      <div>
        <strong>Paisible Fly - Agency</strong>
        <span>Conditions de service</span>
      </div>
    </div>
  </header>

  <main>
    <div class="card">
      <h1>Conditions de service</h1>
      <p class="meta"><strong>Dernière mise à jour :</strong> <?= htmlspecialchars($updated, ENT_QUOTES, 'UTF-8') ?></p>

      <h2>1. Introduction</h2>
      <p>
        Bienvenue sur <strong>Paisible Fly - Agency</strong>. En utilisant notre site web, nos applications
        et nos services (voyage, fret, transferts, solutions administratives et messagerie),
        vous acceptez les présentes conditions de service.
      </p>

      <h2>2. Services proposés</h2>
      <p>Paisible Fly - Agency propose notamment&nbsp;:</p>
      <ul>
        <li>l’accompagnement et la gestion de dossiers liés au voyage et aux formalités&nbsp;;</li>
        <li>des services de fret et de transfert&nbsp;;</li>
        <li>des outils digitaux de suivi, de rendez-vous et de communication&nbsp;;</li>
        <li>des canaux de messagerie connectés, y compris via l’API WhatsApp Business (Meta).</li>
      </ul>

      <h2>3. Utilisation des données et de l’API WhatsApp</h2>
      <p>
        Dans le cadre de nos services de messagerie et d’assistance, nous pouvons traiter les
        conversations et métadonnées nécessaires pour répondre aux demandes des clients,
        dans le respect des politiques de Meta / WhatsApp et de la confidentialité.
      </p>
      <p>
        Ces données sont utilisées strictement pour le support client, le suivi des dossiers
        et l’amélioration de nos services. Elles ne sont pas vendues à des tiers.
      </p>

      <h2>4. Obligations de l’utilisateur</h2>
      <p>
        Vous vous engagez à fournir des informations exactes, à utiliser les services de façon
        licite, et à ne pas détourner les outils de communication (spam, harcèlement, fraude).
      </p>

      <h2>5. Limitation de responsabilité</h2>
      <p>
        Paisible Fly - Agency s’efforce d’assurer la disponibilité et la fiabilité de ses services,
        sans garantir une absence totale d’interruption. Nous ne saurions être tenus responsables
        des dommages indirects résultant d’une utilisation non conforme des services ou
        d’incidents liés à des plateformes tierces (Meta, opérateurs télécoms, etc.).
      </p>

      <h2>6. Contact</h2>
      <p>
        Pour toute question relative à ces conditions&nbsp;:
        <br>E-mail&nbsp;: <a href="mailto:infos@paisiblefly.com">infos@paisiblefly.com</a>
        <br>Site&nbsp;: <a href="https://paisiblefly.com">https://paisiblefly.com</a>
        <br>Siège&nbsp;: Kinshasa, République Démocratique du Congo
      </p>
    </div>

    <footer>
      © <?= date('Y') ?> Paisible Fly - Agency — Tous droits réservés
    </footer>
  </main>
</body>
</html>
