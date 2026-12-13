<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Assurance Voyage – Paisible Fly</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <style>
    :root {
      --bg-color: #0a0f1a;
      --card-bg: #1e293b;
      --accent-gold: #fbbf24;
      --text-main: #e2e8f0;
      --input-bg: #0f172a;
      --border: rgba(255, 255, 255, 0.1);
    }

    * { box-sizing: border-box; }
    
    body {
      font-family: 'Inter', 'Segoe UI', sans-serif;
      background-color: var(--bg-color);
      background-image: radial-gradient(circle at top, #1e293b, #0a0f1a);
      margin: 0;
      padding: 2rem 1rem;
      color: var(--text-main);
      display: flex;
      justify-content: center;
      min-height: 100vh;
    }

    .form-wrapper {
      background: var(--card-bg);
      border-radius: 20px;
      padding: 2.5rem;
      max-width: 600px;
      width: 100%;
      box-shadow: 0 20px 50px rgba(0,0,0,0.5);
      border: 1px solid var(--border);
      animation: fadeInUp 0.8s ease forwards;
      backdrop-filter: blur(10px);
      align-self: center;
    }

    h2 { text-align: center; margin-bottom: 2rem; color: #fff; font-size: 26px; }
    h2 i { color: var(--accent-gold); margin-right: 10px; }

    label {
      display: block;
      margin-top: 1.5rem;
      font-weight: 600;
      font-size: 13px;
      color: var(--accent-gold);
      text-transform: uppercase;
      margin-bottom: 8px;
    }

    input, textarea, select {
      width: 100%;
      padding: 14px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background-color: var(--input-bg);
      color: #fff;
      outline: none;
      font-size: 15px;
    }

    select[multiple] {
      height: 180px; /* Hauteur augmentée pour voir plus d'options */
      cursor: pointer;
    }

    select option {
      padding: 10px;
      background-color: var(--input-bg);
    }

    button {
      margin-top: 2rem;
      background: var(--accent-gold);
      border: none;
      border-radius: 12px;
      padding: 18px;
      width: 100%;
      font-size: 1.1rem;
      font-weight: 800;
      color: #000;
      cursor: pointer;
      text-transform: uppercase;
      transition: 0.3s;
    }

    button:hover { background: #f59e0b; }

    #successState {
      display: none;
      text-align: center;
      padding: 40px 0;
    }

    #successState i { font-size: 70px; color: #25D366; margin-bottom: 25px; }

    .whatsapp-btn {
      display: inline-block;
      background-color: #25D366;
      color: white;
      text-decoration: none;
      padding: 18px 35px;
      border-radius: 12px;
      margin-top: 30px;
      font-weight: bold;
      font-size: 1.1rem;
    }

    @keyframes fadeInUp {
      from { opacity: 0; transform: translateY(30px); }
      to { opacity: 1; transform: translateY(0); }
    }
  </style>
</head>
<body>

  <div class="form-wrapper">
    <div id="formState">
      <h2><i class="fas fa-shield-alt"></i> Assurance Voyage</h2>
      <form id="assuranceForm" action="https://formspree.io/f/mwpbjewr" method="POST">
        
        <label>Informations Client</label>
        <input type="text" id="mainNom" name="Nom" placeholder="Nom complet" required style="margin-bottom:12px;">
        
        <div style="display: flex; gap: 12px; margin-bottom:12px;">
          <input type="email" id="mainEmail" name="Email" placeholder="Email" required>
          <input type="tel" id="mainTel" name="Tel" placeholder="Téléphone" required>
        </div>

        <div style="display: flex; gap: 12px;">
          <div style="flex:1;">
            <label>Départ</label>
            <input type="date" id="mainDepart" name="Depart" required>
          </div>
          <div style="flex:1;">
            <label>Retour</label>
            <input type="date" id="mainRetour" name="Retour" required>
          </div>
        </div>

        <label>Type d'assurance <small style="text-transform:none; color:var(--text-main); opacity:0.6;">(Ctrl+clic pour plusieurs)</small></label>
        <select id="mainTypes" name="Type d'assurance" multiple required>
          <option value="Annulation voyage">📅 Annulation voyage</option>
          <option value="Assistance médicale">🏥 Assistance médicale</option>
          <option value="Responsabilité civile">⚖️ Responsabilité civile</option>
          <option value="Bagages et effets">🧳 Bagages et effets</option>
          <option value="Interruption voyage">✈️ Interruption voyage</option>
          <option value="Accident de voyage">🚑 Accident de voyage</option>
          <option value="Perte financière">💰 Perte financière</option>
          <option value="Multirisque">🛡️ Multirisque</option>
          <option value="Voyageurs fréquents">🔄 Voyageurs fréquents</option>
          <option value="Long séjour / Expat">🌍 Long séjour / Expatrié</option>
        </select>

        <label>Message / Précisions</label>
        <textarea id="mainMsg" name="Message" placeholder="Précisez vos besoins particuliers ici..." rows="4"></textarea>

        <button type="submit" id="submitBtn"><i class="fas fa-paper-plane"></i> Envoyer ma demande</button>
      </form>
    </div>

    <div id="successState">
      <i class="fas fa-check-circle"></i>
      <h3 style="color: #fff;">Demande envoyée !</h3>
      <p>Votre demande a été transmise. Cliquez ci-dessous pour finaliser avec un agent Paisible Fly sur WhatsApp.</p>
      <a href="#" id="waLinkBtn" target="_blank" class="whatsapp-btn">
        <i class="fab fa-whatsapp"></i> Finaliser sur WhatsApp
      </a>
    </div>
  </div>

  <script>
    const form = document.getElementById('assuranceForm');
    const inputDepart = document.getElementById('mainDepart');
    const inputRetour = document.getElementById('mainRetour');

    inputDepart.addEventListener('change', () => { inputRetour.min = inputDepart.value; });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      
      const submitBtn = document.getElementById('submitBtn');
      submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Envoi...';
      submitBtn.disabled = true;

      const selectElement = document.getElementById('mainTypes');
      const selected = Array.from(selectElement.selectedOptions).map(option => option.value);

      try {
        const res = await fetch(form.action, {
          method: form.method,
          body: new FormData(form),
          headers: { Accept: 'application/json' }
        });

        if (res.ok) {
          const waText = `*Nouvelle Demande d'Assurance*\n👤 *Nom:* ${document.getElementById('mainNom').value}\n🛫 *Voyage:* Du ${inputDepart.value} au ${inputRetour.value}\n🛡️ *Types:* ${selected.join(', ')}\n💬 *Message:* ${document.getElementById('mainMsg').value || 'Aucun'}`;
          
          document.getElementById('waLinkBtn').href = `https://wa.me/12063363900?text=${encodeURIComponent(waText)}`;

          document.getElementById('formState').style.display = 'none';
          document.getElementById('successState').style.display = 'block';
        } else {
          alert("Erreur lors de l'envoi.");
          submitBtn.disabled = false;
        }
      } catch {
        alert("Erreur de connexion.");
        submitBtn.disabled = false;
      }
    });
  </script>
</body>
</html>