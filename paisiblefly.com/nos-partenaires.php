<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Nos Partenaires - Paisible Fly</title>
  <style>
    /* Styles Globaux */
    * { box-sizing: border-box; }
    
    body {
      margin: 0;
      font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      /* Fond sombre global */
      background-color: #0f172a; 
      /* Texte clair principal */
      color: #e2e8f0; 
      line-height: 1.6;
    }

    /* Conteneur principal */
    .container {
      max-width: 1000px;
      margin: 50px auto;
      padding: 40px;
      /* Fond de carte légèrement plus clair pour le relief */
      background-color: #1e293b; 
      border-radius: 16px;
      /* Ombre douce pour le mode sombre */
      box-shadow: 0 10px 30px rgba(0,0,0,0.3); 
      border: 1px solid #334155; /* Fine bordure pour définir la carte */
    }

    /* Titre Principal (H1) */
    h1 {
      text-align: center;
      /* Vert émeraude clair pour ressortir sur le sombre */
      color: #2dd4bf; 
      margin-bottom: 50px;
      font-size: 36px;
      font-weight: 800;
      letter-spacing: -1px;
    }

    /* Sections */
    .section {
      margin-bottom: 45px;
    }

    /* Titres de section (H2) */
    .section h2 {
      color: #f1f5f9; /* Texte presque blanc */
      /* Bordure d'accentuation en vert émeraude */
      border-left: 6px solid #2dd4bf; 
      padding-left: 15px;
      font-size: 24px;
      margin-bottom: 25px;
      font-weight: 600;
    }

    /* Éléments de liste */
    .item {
      margin: 15px 0;
      padding-left: 30px;
      position: relative;
      font-size: 17px;
      color: #cbd5e1; /* Gris clair pour la lecture prolongée */
    }

    /* Icône de liste (🔸) */
    .item::before {
      content: "🔸";
      position: absolute;
      left: 0;
      top: 2px;
      /* Optionnel : donner une légère lueur */
      filter: drop-shadow(0 0 3px rgba(251, 191, 36, 0.4));
    }

    /* Accentuation (em) */
    em {
      font-style: italic;
      /* Doré clair pour les mots-clés importants */
      color: #fbbf24; 
      font-weight: 500;
    }

    /* Responsive Design */
    @media (max-width: 768px) {
      .container {
        margin: 20px;
        padding: 25px;
      }
      
      h1 {
        font-size: 28px;
        margin-bottom: 30px;
      }

      .section h2 {
        font-size: 20px;
      }

      .item {
        font-size: 16px;
        padding-left: 25px;
      }
    }
  </style>
</head>
<body>

  <div class="container">
    <h1>Nos Partenaires</h1>

    <div class="section">
      <h2>1. Mise en avant des hébergements</h2>
      <div class="item">Hôtels et resorts de luxe : Nous avons sélectionné pour vous les meilleurs hôtels et resorts de luxe, offrant un service irréprochable et des installations haut de gamme.</div>
      <div class="item">Hébergements insolites : Pour une expérience unique, nous collaborons avec des hébergements insolites tels que des lodges écologiques, des maisons d'hôtes de charme ou des bateaux de croisière.</div>
      <div class="item"><em>Hébergements locaux :</em> En choisissant de séjourner dans des hébergements locaux, vous contribuez au développement économique des régions que vous visitez et vous vivez une expérience plus authentique.</div>
    </div>

    <div class="section">
      <h2>2. Mise en avant des compagnies aériennes</h2>
      <div class="item">Compagnies régulières : Nous travaillons avec les principales compagnies aériennes régulières pour vous garantir des vols confortables et ponctuels.</div>
      <div class="item">Compagnies low-cost : Pour les budgets plus serrés, nous proposons des vols avec des compagnies low-cost, tout en privilégiant la sécurité et le confort.</div>
      <div class="item">Compagnies spécialisées : Pour les voyageurs exigeants, nous avons sélectionné des compagnies aériennes spécialisées dans le tourisme de luxe ou les vols long-courriers.</div>
    </div>

    <div class="section">
      <h2>3. Mise en avant des prestataires d'activités</h2>
      <div class="item">Agences de location de voitures : Louez un véhicule pour explorer les régions à votre rythme, grâce à nos partenariats avec les principales agences de location.</div>
      <div class="item">Guides locaux : Découvrez les secrets de chaque destination grâce à nos guides locaux passionnés et expérimentés.</div>
      <div class="item">Organismes de sports d'aventure : Pour les amateurs de sensations fortes, nous proposons une large gamme d'activités sportives en collaboration avec des organismes spécialisés.</div>
    </div>

    <div class="section">
      <h2>4. Mise en avant d'autres partenaires</h2>
      <div class="item">Assureurs voyage : Nous vous proposons des assurances voyage complètes pour voyager en toute sérénité.</div>
      <div class="item">Agences de visa : Simplifiez vos démarches administratives grâce à notre partenariat avec des agences spécialisées dans les demandes de visa.</div>
      <div class="item">Organismes touristiques : Nous collaborons avec les offices de tourisme locaux pour vous offrir les meilleures informations et les dernières nouveautés.</div>
    </div>

  </div>

</body>
</html>