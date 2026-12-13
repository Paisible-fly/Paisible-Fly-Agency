<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Assurance Voyage – Paisible Fly</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700;800&display=swap');

    :root {
      --gold: #fbbf24;
      --gold-2: #f59e0b;
      --gold-glow: rgba(251,191,36,0.35);
      --sky: #38bdf8;
      --sky-glow: rgba(56,189,248,0.3);
      --card-bg: rgba(15, 23, 42, 0.82);
      --input-bg: rgba(2, 8, 23, 0.75);
      --border: rgba(255,255,255,0.12);
      --text: #e2e8f0;
      --muted: #94a3b8;
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Inter', 'Segoe UI', sans-serif;
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: flex-start;
      padding: 2.5rem 1rem;
      color: var(--text);
      position: relative;
      overflow-x: hidden;
    }

    /* ── Background image ── */
    body::before {
      content: '';
      position: fixed;
      inset: 0;
      background: url('assurance.jpg') center center / cover no-repeat;
      z-index: -2;
    }
    /* Overlay gradient over the image */
    body::after {
      content: '';
      position: fixed;
      inset: 0;
      background: linear-gradient(
        135deg,
        rgba(3, 10, 30, 0.78) 0%,
        rgba(10, 20, 50, 0.70) 50%,
        rgba(3, 10, 30, 0.82) 100%
      );
      z-index: -1;
    }

    /* ── Animated colour-shift glow blobs ── */
    .blob {
      position: fixed;
      border-radius: 50%;
      filter: blur(90px);
      opacity: 0.28;
      pointer-events: none;
      z-index: 0;
      animation: drift 10s ease-in-out infinite alternate;
    }
    .blob-1 { width: 420px; height: 420px; background: #fbbf24; top: -80px; left: -80px; animation-delay: 0s; }
    .blob-2 { width: 380px; height: 380px; background: #38bdf8; bottom: -60px; right: -60px; animation-delay: -5s; }
    .blob-3 { width: 300px; height: 300px; background: #818cf8; top: 40%; left: 50%; transform: translate(-50%,-50%); animation-delay: -3s; }

    @keyframes drift {
      0%   { transform: translate(0, 0) scale(1); }
      100% { transform: translate(30px, 20px) scale(1.08); }
    }

    /* ── Card ── */
    .form-wrapper {
      position: relative;
      z-index: 1;
      background: var(--card-bg);
      border-radius: 24px;
      padding: 2.8rem 2.5rem;
      max-width: 620px;
      width: 100%;
      box-shadow:
        0 0 0 1px var(--border),
        0 0 40px rgba(251,191,36,0.12),
        0 30px 80px rgba(0,0,0,0.55);
      backdrop-filter: blur(22px) saturate(180%);
      -webkit-backdrop-filter: blur(22px) saturate(180%);
      animation: fadeUp 0.7s cubic-bezier(.22,.68,0,1.2) forwards;
    }

    @keyframes fadeUp {
      from { opacity: 0; transform: translateY(40px) scale(.97); }
      to   { opacity: 1; transform: translateY(0) scale(1); }
    }

    /* ── Header ── */
    .form-header {
      text-align: center;
      margin-bottom: 2.2rem;
    }
    .form-header .icon-ring {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 72px; height: 72px;
      border-radius: 50%;
      background: linear-gradient(135deg, #1e3a5f, #0e1e3a);
      border: 2px solid var(--gold);
      box-shadow: 0 0 24px var(--gold-glow);
      margin-bottom: 14px;
    }
    .form-header .icon-ring i { font-size: 28px; color: var(--gold); }
    .form-header h2 { font-size: 26px; font-weight: 800; color: #fff; letter-spacing: .4px; }
    .form-header p  { color: var(--muted); font-size: 14px; margin-top: 6px; }

    /* ── Divider ── */
    .divider {
      display: flex; align-items: center; gap: 12px;
      margin: 1.8rem 0 1rem;
    }
    .divider span { color: var(--gold); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.2px; white-space: nowrap; }
    .divider::before, .divider::after {
      content: ''; flex: 1; height: 1px;
      background: linear-gradient(90deg, transparent, rgba(251,191,36,0.4), transparent);
    }

    /* ── Labels ── */
    label {
      display: block;
      font-size: 11.5px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 1px;
      color: var(--gold);
      margin-bottom: 8px;
    }

    /* ── Inputs ── */
    input, textarea, select {
      width: 100%;
      padding: 13px 16px;
      border-radius: 12px;
      border: 1.5px solid var(--border);
      background: var(--input-bg);
      color: #fff;
      font-size: 15px;
      font-family: inherit;
      outline: none;
      transition: border-color .25s, box-shadow .25s;
      backdrop-filter: blur(8px);
    }
    input::placeholder, textarea::placeholder { color: #475569; }
    input:focus, textarea:focus, select:focus {
      border-color: var(--gold);
      box-shadow: 0 0 0 3px var(--gold-glow), 0 4px 20px rgba(0,0,0,.3);
    }
    input:focus, textarea:focus { background: rgba(2, 8, 23, 0.9); }

    /* Date inputs colour fix */
    input[type="date"]::-webkit-calendar-picker-indicator { filter: invert(1); opacity: .6; cursor: pointer; }

    /* ── Select multiple ── */
    select[multiple] {
      height: 190px;
      cursor: pointer;
      padding: 6px;
    }
    select option {
      padding: 10px 12px;
      border-radius: 8px;
      margin-bottom: 2px;
      background: #0f172a;
      color: #e2e8f0;
      transition: background .15s;
    }
    select option:checked {
      background: linear-gradient(90deg, rgba(251,191,36,0.22), rgba(251,191,36,0.08));
      color: var(--gold);
      font-weight: 600;
    }

    /* ── Row ── */
    .row { display: flex; gap: 14px; }
    .row > * { flex: 1; min-width: 0; }

    /* ── Field group ── */
    .field { margin-bottom: 1.2rem; }

    /* ── Submit button ── */
    .btn-submit {
      width: 100%;
      margin-top: 1.8rem;
      padding: 17px;
      border: none;
      border-radius: 14px;
      font-family: inherit;
      font-size: 16px;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 1.2px;
      cursor: pointer;
      position: relative;
      overflow: hidden;
      background: linear-gradient(135deg, #fbbf24, #f97316, #fbbf24);
      background-size: 200% 200%;
      color: #000;
      box-shadow: 0 6px 30px rgba(251,191,36,0.45), 0 2px 8px rgba(0,0,0,.3);
      transition: transform .2s, box-shadow .2s;
      animation: shimmer 3s ease infinite;
    }
    @keyframes shimmer {
      0%   { background-position: 0% 50%; }
      50%  { background-position: 100% 50%; }
      100% { background-position: 0% 50%; }
    }
    .btn-submit:hover  { transform: translateY(-2px); box-shadow: 0 10px 40px rgba(251,191,36,0.6); }
    .btn-submit:active { transform: translateY(0); }
    .btn-submit:disabled { opacity: .65; cursor: not-allowed; transform: none; }
    .btn-submit i { margin-right: 8px; }

    /* ── Error banner ── */
    .error-banner {
      display: none;
      background: rgba(239,68,68,0.15);
      border: 1px solid rgba(239,68,68,0.4);
      border-radius: 10px;
      padding: 12px 16px;
      color: #fca5a5;
      font-size: 14px;
      margin-top: 14px;
      text-align: center;
    }

    /* ── Success state ── */
    #successState {
      display: none;
      text-align: center;
      padding: 40px 10px;
      animation: fadeUp .6s ease forwards;
    }
    #successState .check-ring {
      display: inline-flex; align-items: center; justify-content: center;
      width: 90px; height: 90px; border-radius: 50%;
      background: linear-gradient(135deg, rgba(37,211,102,.2), rgba(37,211,.1));
      border: 2px solid #25D366;
      box-shadow: 0 0 30px rgba(37,211,102,.35);
      margin-bottom: 24px;
    }
    #successState .check-ring i { font-size: 42px; color: #25D366; }
    #successState h3 { color: #fff; font-size: 22px; margin-bottom: 12px; }
    #successState p  { color: var(--muted); font-size: 15px; line-height: 1.7; max-width: 400px; margin: 0 auto 8px; }

    .highlight-box {
      background: linear-gradient(135deg, rgba(251,191,36,.12), rgba(251,191,36,.04));
      border: 1px solid rgba(251,191,36,.3);
      border-radius: 12px;
      padding: 16px 20px;
      margin: 20px auto;
      max-width: 420px;
      font-size: 14px;
      color: #e2e8f0;
      line-height: 1.7;
    }
    .highlight-box strong { color: var(--gold); }

    .wa-btn {
      display: inline-flex; align-items: center; gap: 10px;
      background: #25D366;
      color: #fff;
      text-decoration: none;
      padding: 15px 32px;
      border-radius: 14px;
      margin-top: 24px;
      font-weight: 700;
      font-size: 15px;
      box-shadow: 0 6px 24px rgba(37,211,102,.4);
      transition: transform .2s, box-shadow .2s;
    }
    .wa-btn:hover { transform: translateY(-2px); box-shadow: 0 10px 30px rgba(37,211,102,.5); }
    .wa-btn i { font-size: 20px; }

    /* ── Footer note ── */
    .form-note {
      text-align: center;
      color: #334155;
      font-size: 12px;
      margin-top: 20px;
    }
    .form-note a { color: var(--gold); text-decoration: none; }

    /* ── Responsive ── */
    @media (max-width: 520px) {
      .form-wrapper { padding: 2rem 1.4rem; }
      .row { flex-direction: column; gap: 0; }
    }
  </style>
</head>
<body>

  <!-- Colour blobs -->
  <div class="blob blob-1"></div>
  <div class="blob blob-2"></div>
  <div class="blob blob-3"></div>

  <div class="form-wrapper">

    <!-- ── FORM STATE ── -->
    <div id="formState">
      <div class="form-header">
        <div class="icon-ring"><i class="fas fa-shield-alt"></i></div>
        <h2>Assurance Voyage</h2>
        <p>Protégez votre voyage en toute sérénité avec Paisible Fly</p>
      </div>

      <form id="assuranceForm">

        <div class="divider"><span>Informations client</span></div>

        <div class="field">
          <label><i class="fas fa-user" style="margin-right:6px;"></i>Nom complet *</label>
          <input type="text" id="nom" name="nom" placeholder="Ex : Marie Dupont" required />
        </div>

        <div class="field row">
          <div>
            <label><i class="fas fa-envelope" style="margin-right:6px;"></i>Email *</label>
            <input type="email" id="email" name="email" placeholder="exemple@mail.com" required />
          </div>
          <div>
            <label><i class="fas fa-phone" style="margin-right:6px;"></i>Téléphone *</label>
            <input type="tel" id="tel" name="tel" placeholder="+33 6 00 00 00 00" required />
          </div>
        </div>

        <div class="divider"><span>Dates de voyage</span></div>

        <div class="field row">
          <div>
            <label><i class="fas fa-plane-departure" style="margin-right:6px;"></i>Départ *</label>
            <input type="date" id="depart" name="depart" required />
          </div>
          <div>
            <label><i class="fas fa-plane-arrival" style="margin-right:6px;"></i>Retour *</label>
            <input type="date" id="retour" name="retour" required />
          </div>
        </div>

        <div class="divider"><span>Couverture souhaitée</span></div>

        <div class="field">
          <label>
            <i class="fas fa-shield-alt" style="margin-right:6px;"></i>Type d'assurance *
            <small style="text-transform:none;color:var(--muted);font-weight:400;font-size:10px;margin-left:6px;">(Ctrl+clic pour plusieurs)</small>
          </label>
          <select id="types" name="types[]" multiple required>
            <option value="Annulation voyage">📅 Annulation voyage</option>
            <option value="Assistance médicale">🏥 Assistance médicale</option>
            <option value="Responsabilité civile">⚖️ Responsabilité civile</option>
            <option value="Bagages et effets">🧳 Bagages et effets</option>
            <option value="Interruption voyage">✈️ Interruption voyage</option>
            <option value="Accident de voyage">🚑 Accident de voyage</option>
            <option value="Perte financière">💰 Perte financière</option>
            <option value="Multirisque">🛡️ Multirisque</option>
            <option value="Voyageurs fréquents">🔄 Voyageurs fréquents</option>
            <option value="Long séjour / Expatrié">🌍 Long séjour / Expatrié</option>
          </select>
        </div>

        <div class="field">
          <label><i class="fas fa-comment-alt" style="margin-right:6px;"></i>Message / Précisions</label>
          <textarea id="message" name="message" rows="4" placeholder="Précisez vos besoins particuliers (nombre de voyageurs, destinations, options spéciales…)"></textarea>
        </div>

        <div class="error-banner" id="errorBanner">
          <i class="fas fa-exclamation-circle"></i> <span id="errorMsg">Une erreur est survenue.</span>
        </div>

        <button type="submit" class="btn-submit" id="submitBtn">
          <i class="fas fa-paper-plane"></i> Envoyer ma demande
        </button>
      </form>

      <p class="form-note">
        En soumettant ce formulaire, vous acceptez d'être contacté(e) par notre équipe.<br>
        <a href="mailto:infos@paisiblefly.com">infos@paisiblefly.com</a>
      </p>
    </div>

    <!-- ── SUCCESS STATE ── -->
    <div id="successState">
      <div class="check-ring"><i class="fas fa-check"></i></div>
      <h3>Demande envoyée avec succès !</h3>
      <p>Votre demande d'assurance voyage a bien été reçue par notre équipe.</p>

      <div class="highlight-box">
        ⏱️ Vous recevrez une réponse dans un délai de <strong>20 minutes à 24 heures</strong>.<br><br>
        Une fois votre paiement réglé, notre équipe vous transmettra les <strong>modalités de paiement par email ou SMS</strong>.
      </div>

      <p style="margin-top:4px;">Cliquez ci-dessous pour finaliser avec un agent sur WhatsApp :</p>

      <a href="#" id="waBtn" target="_blank" class="wa-btn">
        <i class="fab fa-whatsapp"></i> Finaliser sur WhatsApp
      </a>
    </div>

  </div><!-- /.form-wrapper -->

  <script>
    const form      = document.getElementById('assuranceForm');
    const depart    = document.getElementById('depart');
    const retour    = document.getElementById('retour');
    const submitBtn = document.getElementById('submitBtn');
    const errorBanner = document.getElementById('errorBanner');
    const errorMsg    = document.getElementById('errorMsg');

    /* Retour min = date départ */
    depart.addEventListener('change', () => { retour.min = depart.value; });

    /* ── Soumission ── */
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      errorBanner.style.display = 'none';

      const types = Array.from(document.getElementById('types').selectedOptions).map(o => o.value);
      if (types.length === 0) {
        errorMsg.textContent = "Veuillez sélectionner au moins un type d'assurance.";
        errorBanner.style.display = 'block';
        return;
      }

      submitBtn.disabled = true;
      submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Envoi en cours…';

      const data = new FormData(form);

      try {
        const res  = await fetch('send.php', { method: 'POST', body: data });
        const json = await res.json();

        if (json.success) {
          /* Lien WhatsApp pré-rempli */
          const nom    = document.getElementById('nom').value;
          const email  = document.getElementById('email').value;
          const tel    = document.getElementById('tel').value;
          const dep    = depart.value;
          const ret    = retour.value;
          const msg    = document.getElementById('message').value || 'Aucun';

          const waText = `*Nouvelle Demande d'Assurance Voyage – Paisible Fly*\n\n👤 *Nom :* ${nom}\n📧 *Email :* ${email}\n📞 *Tél :* ${tel}\n🛫 *Départ :* ${dep}\n🛬 *Retour :* ${ret}\n🛡️ *Types :* ${types.join(', ')}\n💬 *Message :* ${msg}`;

          document.getElementById('waBtn').href = `https://wa.me/12063363900?text=${encodeURIComponent(waText)}`;

          document.getElementById('formState').style.display    = 'none';
          document.getElementById('successState').style.display = 'block';
        } else {
          throw new Error(json.message || 'Erreur inconnue');
        }
      } catch (err) {
        errorMsg.textContent = err.message || "Erreur de connexion. Veuillez réessayer.";
        errorBanner.style.display = 'block';
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Envoyer ma demande';
      }
    });
  </script>
</body>
</html>
