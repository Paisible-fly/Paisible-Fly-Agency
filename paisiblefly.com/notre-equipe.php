<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <base target="fenetre_affichage" />
  <title>Meet Our Team — Paisible Fly</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
      --rose:    #fb7185;
      --violet:  #a78bfa;
      --cyan:    #22d3ee;
      --amber:   #fbbf24;
      --emerald: #34d399;
      --pink:    #f472b6;
    }

    html { scroll-behavior: smooth; }

    body {
      font-family: 'Segoe UI', system-ui, sans-serif;
      background: #020817;
      color: #f1f5f9;
      overflow-x: hidden;
      min-height: 100vh;
    }

    .blob {
      position: fixed;
      border-radius: 50%;
      filter: blur(80px);
      opacity: .15;
      animation: pulse 6s ease-in-out infinite;
      pointer-events: none;
      z-index: 0;
    }
    @keyframes pulse {
      0%,100% { transform: scale(1); opacity: .15; }
      50%      { transform: scale(1.15); opacity: .25; }
    }

    .rainbow-bar {
      position: fixed;
      top: 0; left: 0; right: 0;
      height: 4px;
      background: linear-gradient(90deg, #f43f5e, #8b5cf6, #06b6d4, #10b981);
      z-index: 100;
    }

    .page { position: relative; z-index: 1; }

    header { text-align: center; padding: 6rem 1rem 4rem; }
    .company {
      font-size: .75rem;
      letter-spacing: .3em;
      text-transform: uppercase;
      color: #94a3b8;
      margin-bottom: 1rem;
    }
    h1 { font-size: clamp(3rem, 10vw, 6rem); font-weight: 900; line-height: 1; }
    h1 .italic { font-style: italic; font-weight: 300; color: rgba(255,255,255,.8); margin-right: .2em; }
    h1 .gradient {
      background: linear-gradient(90deg, var(--rose), var(--violet), var(--cyan), var(--emerald));
      -webkit-background-clip: text; background-clip: text;
      -webkit-text-fill-color: transparent;
    }
    .subtitle { color: #94a3b8; margin-top: 1.5rem; font-size: 1.1rem; }
    .hint     { color: #64748b; margin-top: .5rem; font-size: .875rem; }
    .divider  {
      width: 0; height: 4px; border-radius: 99px; margin: 2rem auto 0;
      background: linear-gradient(90deg, transparent, var(--violet), transparent);
      transition: width 1s ease .5s;
    }
    .divider.visible { width: 200px; }

    main { max-width: 1100px; margin: 0 auto; padding: 0 1.5rem 6rem; }

    .row {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 4rem;
      margin-bottom: 5rem;
    }

    .card {
      display: flex;
      flex-direction: column;
      align-items: center;
      max-width: 210px;
      opacity: 0;
      transform: translateY(60px);
      transition: opacity .7s ease, transform .7s ease;
      cursor: pointer;
    }
    .card.visible { opacity: 1; transform: translateY(0); }

    .photo-wrap { position: relative; width: 144px; height: 144px; transition: transform .4s; }
    .card:hover .photo-wrap { transform: scale(1.05); }

    .photo-glow {
      position: absolute; inset: -6px;
      border-radius: 50%;
      filter: blur(14px);
      opacity: .55;
      transition: opacity .4s, transform .4s;
    }
    .card:hover .photo-glow { opacity: .9; transform: scale(1.1); }

    .photo-circle {
      position: relative;
      width: 100%; height: 100%;
      border-radius: 50%;
      overflow: hidden;
      border: 4px solid;
      transition: transform .4s;
    }
    .photo-circle img {
      width: 100%; height: 100%;
      object-fit: cover;
      transition: transform .4s;
    }
    .card:hover .photo-circle img { transform: scale(1.1); }

    .photo-overlay {
      position: absolute; inset: 0;
      background: rgba(0,0,0,.55);
      display: flex; align-items: center; justify-content: center;
      border-radius: 50%;
      opacity: 0; transition: opacity .3s;
      font-size: .8rem; font-weight: 700; text-align: center; padding: .5rem;
      color: #fff;
    }
    .card:hover .photo-overlay { opacity: 1; }

    .badge {
      position: absolute;
      bottom: -10px; left: 50%;
      transform: translateX(-50%);
      padding: 3px 12px;
      border-radius: 99px;
      font-size: .72rem;
      font-weight: 700;
      color: #fff;
      white-space: nowrap;
      box-shadow: 0 4px 15px rgba(0,0,0,.4);
      transition: transform .3s;
    }
    .card:hover .badge { transform: translateX(-50%) scale(1.1); }

    .name { margin-top: 2rem; font-size: 1.15rem; font-weight: 800; transition: transform .3s; }
    .card:hover .name { transform: scale(1.04); }

    .details { margin-top: .6rem; list-style: none; font-size: .85rem; color: #cbd5e1; width: 100%; }
    .details li { display: flex; align-items: center; gap: .5rem; margin-bottom: .35rem; }
    .dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
    .details .meta { color: #94a3b8; font-size: .8rem; }
    .details a { color: #94a3b8; text-decoration: none; font-size: .78rem; }
    .details a:hover { color: #f1f5f9; }

    .modal-backdrop {
      display: none;
      position: fixed; inset: 0;
      background: rgba(0,0,0,.75);
      backdrop-filter: blur(6px);
      z-index: 200;
      align-items: center;
      justify-content: center;
      padding: 1rem;
    }
    .modal-backdrop.open { display: flex; }

    .modal {
      background: #0f172a;
      border: 1px solid rgba(255,255,255,.1);
      border-radius: 1.25rem;
      max-width: 520px;
      width: 100%;
      overflow: hidden;
      animation: modalIn .3s ease;
    }
    @keyframes modalIn {
      from { opacity:0; transform: scale(.9) translateY(20px); }
      to   { opacity:1; transform: scale(1) translateY(0); }
    }

    .modal-top-bar { height: 5px; }
    .modal-body { padding: 1.5rem; }
    .modal-header { display: flex; align-items: center; gap: 1rem; margin-bottom: 1.25rem; }
    .modal-photo-wrap { position: relative; flex-shrink: 0; }
    .modal-photo-glow { position: absolute; inset: -4px; border-radius: 50%; filter: blur(10px); opacity: .6; }
    .modal-photo { position: relative; width: 64px; height: 64px; border-radius: 50%; object-fit: cover; border: 2px solid; }
    .modal-name { font-size: 1.15rem; font-weight: 800; background-clip: text; -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
    .modal-title { color: #94a3b8; font-size: .85rem; margin-top: 2px; }
    .modal-meta  { color: #64748b; font-size: .75rem; margin-top: 4px; }
    .modal-close {
      margin-left: auto; background: none; border: none;
      color: #64748b; font-size: 1.25rem; cursor: pointer;
      line-height: 1; padding: 4px; transition: color .2s;
    }
    .modal-close:hover { color: #f1f5f9; }

    .modal-bio {
      font-size: .875rem; line-height: 1.75; color: #cbd5e1;
      max-height: 260px; overflow-y: auto; padding-right: 6px;
    }
    .modal-bio p { margin-bottom: .75rem; }
    .modal-bio::-webkit-scrollbar { width: 4px; }
    .modal-bio::-webkit-scrollbar-thumb { background: rgba(255,255,255,.2); border-radius: 99px; }

    #contenu-dynamique { width: 100%; display: none; }

    @media (max-width: 600px) {
      .row { gap: 3rem; }
      .card { max-width: 90%; }
    }
  </style>
</head>
<body>

<div class="rainbow-bar"></div>

<div class="blob" style="width:200px;height:200px;left:3%;top:8%;background:linear-gradient(135deg,#f472b6,#a855f7);animation-duration:6s;"></div>
<div class="blob" style="width:150px;height:150px;left:88%;top:12%;background:linear-gradient(135deg,#34d399,#06b6d4);animation-duration:8s;"></div>
<div class="blob" style="width:120px;height:120px;left:12%;top:55%;background:linear-gradient(135deg,#f59e0b,#ef4444);animation-duration:5s;"></div>
<div class="blob" style="width:180px;height:180px;left:78%;top:50%;background:linear-gradient(135deg,#818cf8,#c084fc);animation-duration:7s;"></div>
<div class="blob" style="width:100px;height:100px;left:48%;top:75%;background:linear-gradient(135deg,#2dd4bf,#34d399);animation-duration:9s;"></div>
<div class="blob" style="width:130px;height:130px;left:33%;top:4%;background:linear-gradient(135deg,#fb923c,#f472b6);animation-duration:6.5s;"></div>

<div class="page">
  <header>
    <p class="company js-reveal" data-delay="0">Paisible Fly</p>
    <h1 class="js-reveal" data-delay="100">
      <span class="italic">Meet</span>
      <span class="gradient">OUR TEAM</span>
    </h1>
    <p class="subtitle js-reveal" data-delay="200">Des talents passionnés qui donnent vie à nos projets chaque jour.</p>
    <p class="hint js-reveal" data-delay="300">Cliquez sur une photo pour découvrir l'historique du membre.</p>
    <div class="divider js-divider"></div>
  </header>

  <main>
    <div class="row" id="row1"></div>
    <div class="row" id="row2"></div>
    <div class="row" id="row3"></div>
  </main>
</div>

<!-- Modal -->
<div class="modal-backdrop" id="modal" role="dialog" aria-modal="true">
  <div class="modal" id="modal-box">
    <div class="modal-top-bar" id="modal-bar"></div>
    <div class="modal-body">
      <div class="modal-header">
        <div class="modal-photo-wrap">
          <div class="modal-photo-glow" id="modal-photo-glow"></div>
          <img class="modal-photo" id="modal-photo" src="" alt="" />
        </div>
        <div>
          <div class="modal-name" id="modal-name"></div>
          <div class="modal-title" id="modal-title"></div>
          <div class="modal-meta" id="modal-meta"></div>
        </div>
        <button class="modal-close" id="modal-close" aria-label="Fermer">✕</button>
      </div>
      <div class="modal-bio" id="modal-bio"></div>
    </div>
  </div>
</div>

<!-- Fenêtre d'affichage dynamique (héritée de index.php) -->
<div id="contenu-dynamique">
  <iframe id="fenetre_affichage" name="fenetre_affichage" src="" style="width:100%; height:800px; border:none; display:block;"></iframe>
</div>

<script>
const TEAM = [
  {
    name: "Tayler Lundvall",
    title: "Chef d'Agence",
    details: ["Direction & vision globale", "Développement stratégique"],
    email: "lundvall@paisiblefly.com",
    residence: "Norway",
    bio: "Tayler est né et a grandi à Kinshasa. Il a étudié l'entrepreneuriat à l'Université de Kinshasa et a suivi des formations approfondies dans l'assistance aux visas ainsi que dans les procédures d'immigration.\n\nDepuis la création de sa première entreprise, il est passionné par ce que l'entrepreneuriat moderne peut accomplir. Cette passion, devenue contagieuse, a été le moteur de l'entreprise qu'il a fondée après l'obtention de son diplôme en gestion des entreprises.",
    gradient: "linear-gradient(135deg,#fbbf24,#d97706)",
    border: "#fbbf24",
    photo: "image1.jpg",
    photoPos: "center",
    row: 1,
  },
  {
    name: "Francis Kazadi",
    title: "Adjoint Principal",
    details: ["Relation partenaire", "Développement commercial"],
    email: "francis@paisiblefly.com",
    residence: "RD. Congo",
    bio: "Francis est né et a grandi à Kinshasa. Il a terminé ses études en marketing numérique et s'est très tôt passionné pour l'ingénierie ainsi que pour l'entrepreneuriat.\n\nInfluencé par ses différentes expériences dans le domaine entrepreneurial, il a développé un intérêt particulier pour les questions liées à l'immigration vers plusieurs pays.\n\nDepuis qu'il s'est lancé dans les activités de voyage, il cumule aujourd'hui quatre années d'expérience dans ce domaine.",
    gradient: "linear-gradient(135deg,#fb7185,#e11d48)",
    border: "#fb7185",
    photo: "image2.jpg",
    photoPos: "center",
    row: 2,
  },
  {
    name: "Clara Kapinga",
    title: "Secrétaire Principale",
    details: ["Accueil Client", "Gestion financière"],
    email: "clara@paisiblefly.com",
    residence: "RD. Congo",
    bio: "Clara Kapinga est née et a grandi à Kinshasa. Elle a terminé ses études en communication et réseaux.\n\nGrâce à ses compétences en communication, elle est capable d'interagir efficacement avec les clients et de répondre à leurs différentes questions.\n\nElle est toujours disponible pour assurer le service client et accompagner les clients selon leurs besoins.",
    gradient: "linear-gradient(135deg,#a78bfa,#7c3aed)",
    border: "#a78bfa",
    photo: "image3.jpg",
    photoPos: "center",
    row: 2,
  },
  {
    name: "Rachidy Mweyalo",
    title: "Conseiller",
    details: ["Guide et intégration", "Gestion étudiant"],
    email: "rachidy@paisiblefly.com",
    residence: "Canada",
    bio: "Rachidy est né à Kinshasa, en République Démocratique du Congo. Il a terminé ses études en gestion des entreprises et s'est ensuite lancé dans le monde des affaires.\n\nIl possède une expérience professionnelle dans le domaine du voyage ainsi que dans d'autres secteurs. Il a également la capacité de gérer plusieurs membres d'une équipe et de les encadrer efficacement, avec des qualités de leadership qui lui permettent d'assurer une bonne organisation et un bon suivi des activités.",
    gradient: "linear-gradient(135deg,#22d3ee,#0e7490)",
    border: "#22d3ee",
    photo: "image4.jpg",
    photoPos: "center",
    row: 3,
  },
  {
    name: "Mechack MK",
    title: "Agent d'agence",
    details: ["Gestion Freet Chine", "Développement commercial"],
    email: "mechack@paisiblefly.com",
    residence: "RD. Congo",
    bio: "Né et grandi à Kinshasa, il a fini ses études universitaires avec distinction. Il est passionné en ce qui concerne les voyages.\n\nGrâce à des voyages effectués dans le groupe, cela lui a permis d'avoir une connaissance approfondie dans le domaine touristique pour les différents types de pays.",
    gradient: "linear-gradient(135deg,#fbbf24,#ea580c)",
    border: "#fbbf24",
    photo: "image5.jpg",
    photoPos: "center",
    row: 3,
  },
  {
    name: "Christian Koubaka",
    title: "Chef Marketing",
    details: ["Gestion Freet Dubaï", "Marketing Digital", "Développement commercial"],
    email: "koubaka@paisiblefly.com",
    residence: "Émirats Arabes Unis",
    bio: "Né et ayant grandi à Kinshasa, il a terminé ses études universitaires avec distinction. Il est passionné par les voyages et le secteur touristique.\n\nGrâce aux différents voyages effectués au sein du groupe, il a acquis une connaissance approfondie du domaine touristique ainsi que des particularités de plusieurs pays.\n\nIl possède également une expérience en fret ainsi qu'en publicité numérique, ce qui lui permet de mieux comprendre les aspects logistiques et promotionnels liés au secteur du voyage.",
    gradient: "linear-gradient(135deg,#34d399,#059669)",
    border: "#34d399",
    photo: "image5.jpg",
    photoPos: "center",
    row: 3,
  },
];

TEAM.forEach((m, idx) => {
  const delay = (idx % 3) * 120;
  const card = document.createElement('div');
  card.className = 'card';
  card.dataset.delay = delay;
  card.setAttribute('tabindex', '0');
  card.setAttribute('role', 'button');
  card.setAttribute('aria-label', `Voir l'historique de ${m.name}`);

  card.innerHTML = `
    <div class="photo-wrap">
      <div class="photo-glow" style="background:${m.gradient}"></div>
      <div class="photo-circle" style="border-color:${m.border}">
        <img src="${m.photo}" alt="${m.name}" style="object-position:${m.photoPos}" />
        <div class="photo-overlay">Voir l'historique</div>
      </div>
      <div class="badge" style="background:${m.gradient}">${m.title}</div>
    </div>
    <div class="name"><span style="background:${m.gradient};-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;">${m.name}</span></div>
    <ul class="details">
      ${m.details.map(d => `<li><span class="dot" style="background:${m.gradient}"></span>${d}</li>`).join('')}
      <li class="meta"><span style="font-size:1rem">📍</span> Résident / ${m.residence}</li>
      <li class="meta"><span style="font-size:1rem">✉️</span> <a href="mailto:${m.email}" onclick="event.stopPropagation()">${m.email}</a></li>
    </ul>
  `;

  card.addEventListener('click', () => openModal(m));
  card.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') openModal(m); });
  document.getElementById('row' + m.row).appendChild(card);
});

function openModal(m) {
  document.getElementById('modal-bar').style.background = m.gradient;
  document.getElementById('modal-photo-glow').style.background = m.gradient;
  const photo = document.getElementById('modal-photo');
  photo.src = m.photo; photo.alt = m.name;
  photo.style.borderColor = m.border;
  photo.style.objectPosition = m.photoPos;
  document.getElementById('modal-name').style.background = m.gradient;
  document.getElementById('modal-name').textContent = m.name;
  document.getElementById('modal-title').textContent = m.title;
  document.getElementById('modal-meta').textContent = `📍 ${m.residence}  ✉️ ${m.email}`;
  document.getElementById('modal-bio').innerHTML = m.bio.split('\n\n').map(p => `<p>${p}</p>`).join('');
  document.getElementById('modal').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeModal() {
  document.getElementById('modal').classList.remove('open');
  document.body.style.overflow = '';
}

document.getElementById('modal-close').addEventListener('click', closeModal);
document.getElementById('modal').addEventListener('click', e => {
  if (e.target === document.getElementById('modal')) closeModal();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });

const observer = new IntersectionObserver(entries => {
  entries.forEach(entry => {
    if (!entry.isIntersecting) return;
    const el = entry.target;
    setTimeout(() => el.classList.add('visible'), parseInt(el.dataset.delay || 0));
    observer.unobserve(el);
  });
}, { threshold: 0.1 });

document.querySelectorAll('.card, .js-reveal, .js-divider').forEach(el => observer.observe(el));
</script>
</body>
</html>
