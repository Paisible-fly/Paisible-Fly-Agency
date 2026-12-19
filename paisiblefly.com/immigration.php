<?php
// Nom de la page courante (sans .php) - utilisé par le script de redirection vers index
$nomPageCourante = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Services d'Immigration – PaisibleFly</title>

  <!-- ============================================================
       REDIRECTION VERS INDEX.PHP (affichage à l'intérieur de l'iframe)
       Si cette page est ouverte directement (ou via F5), on la recharge
       à l'intérieur d'index.php pour conserver l'en-tête et le pied de
       page du site.
       ============================================================ -->
  <script>
    (function () {
      if (window.self === window.top) {
        try { sessionStorage.setItem('currentPage', '<?php echo $nomPageCourante; ?>'); } catch (e) {}
        window.location.replace('/');
      }
    })();
  </script>

  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;600;700;800&display=swap" rel="stylesheet" />
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html { scroll-behavior: smooth; }
    body { font-family: 'Montserrat', sans-serif; color: #1a1a1a; overflow-x: hidden; background: #f4f8ff; }

    /* ===== SECTION 1 : HERO IMAGE PLEIN ÉCRAN ===== */
    .hero { position: relative; width: 100%; height: 100vh; min-height: 550px; overflow: hidden; display: flex; align-items: center; justify-content: center; }
    .hero-bg { position: absolute; inset: 0; background: url('immigration.jpg') center center / cover no-repeat; background-color: #0d2c6e; }
    .hero-bg::after { content: ''; position: absolute; inset: 0; background: linear-gradient(160deg, rgba(5,20,70,0.72) 0%, rgba(10,50,130,0.55) 50%, rgba(20,80,180,0.45) 100%); }
    .hero-content { position: relative; z-index: 2; text-align: center; color: #fff; padding: 0 24px; max-width: 780px; }
    .hero-badge { display: inline-block; background: rgba(255,255,255,0.18); border: 1px solid rgba(255,255,255,0.35); backdrop-filter: blur(8px); color: #fff; font-size: 13px; font-weight: 600; letter-spacing: 2px; text-transform: uppercase; padding: 8px 20px; border-radius: 50px; margin-bottom: 28px; opacity: 0; animation: fadeDown 0.8s ease 0.3s forwards; }

    .hero-title { margin-bottom: 22px; opacity: 0; animation: fadeDown 0.9s ease 0.6s forwards; }
    .hero-title img.title-img { width: min(700px, 90vw); height: auto; display: block; margin: 0 auto; filter: drop-shadow(0 0 30px rgba(120,200,255,0.55)) drop-shadow(0 4px 18px rgba(0,0,0,0.45)); }

    .hero-sub { font-size: clamp(16px, 2.2vw, 20px); font-weight: 400; line-height: 1.65; color: rgba(255,255,255,0.88); max-width: 520px; margin: 0 auto 40px; opacity: 0; animation: fadeDown 0.9s ease 0.9s forwards; }
    .hero-scroll { position: absolute; bottom: 36px; left: 50%; transform: translateX(-50%); z-index: 2; display: flex; flex-direction: column; align-items: center; gap: 8px; color: rgba(255,255,255,0.7); font-size: 12px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; cursor: pointer; animation: bounce 2s infinite 1.8s; }
    .hero-scroll svg { width: 24px; height: 24px; stroke: rgba(255,255,255,0.7); }

    /* ===== SECTION 2 : BLOCS BOUTONS PLEIN ÉCRAN ===== */
    .services { width: 100%; min-height: 100vh; background: linear-gradient(135deg, #f0f6ff 0%, #e4eeff 50%, #f8f4ff 100%); display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 80px 24px; position: relative; overflow: hidden; }
    .services::before { content: ''; position: absolute; top: -120px; right: -120px; width: 500px; height: 500px; background: radial-gradient(circle, rgba(100,180,255,0.18) 0%, transparent 70%); pointer-events: none; }
    .services::after { content: ''; position: absolute; bottom: -100px; left: -100px; width: 420px; height: 420px; background: radial-gradient(circle, rgba(160,120,255,0.12) 0%, transparent 70%); pointer-events: none; }
    .services-label { font-size: 13px; font-weight: 700; letter-spacing: 3px; text-transform: uppercase; color: #1e6fdb; margin-bottom: 16px; opacity: 0; transform: translateY(20px); transition: opacity 0.7s ease, transform 0.7s ease; }
    .services-label.show { opacity: 1; transform: translateY(0); }
    .services-heading { font-size: clamp(28px, 4vw, 48px); font-weight: 800; color: #0d2152; text-align: center; margin-bottom: 14px; max-width: 680px; opacity: 0; transform: translateY(24px); transition: opacity 0.8s ease 0.15s, transform 0.8s ease 0.15s; }
    .services-heading.show { opacity: 1; transform: translateY(0); }
    .services-desc { font-size: 17px; color: #4a5e8a; text-align: center; max-width: 520px; line-height: 1.7; margin-bottom: 64px; opacity: 0; transform: translateY(20px); transition: opacity 0.8s ease 0.3s, transform 0.8s ease 0.3s; }
    .services-desc.show { opacity: 1; transform: translateY(0); }
    .cards-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; width: 100%; max-width: 960px; position: relative; z-index: 1; }
    @media (max-width: 680px) { .cards-grid { grid-template-columns: 1fr; } }
    .card { background: #ffffff; border-radius: 28px; padding: 48px 36px 44px; box-shadow: 0 4px 20px rgba(30,70,170,0.08), 0 1px 4px rgba(30,70,170,0.05); display: flex; flex-direction: column; align-items: center; text-align: center; position: relative; overflow: hidden; border: 1px solid rgba(180,210,255,0.4); opacity: 0; transform: translateY(40px); transition: opacity 0.7s ease, transform 0.7s ease, box-shadow 0.35s ease; }
    .card.show { opacity: 1; transform: translateY(0); }
    .card:hover { transform: translateY(-8px); box-shadow: 0 20px 50px rgba(30,70,170,0.15), 0 6px 16px rgba(30,70,170,0.08); }
    .card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 5px; background: linear-gradient(90deg, #1e6fdb, #42a5f5); border-radius: 28px 28px 0 0; }
    .card-icon { width: 72px; height: 72px; border-radius: 20px; background: linear-gradient(135deg, #e8f3ff, #d0e9ff); display: flex; align-items: center; justify-content: center; margin-bottom: 24px; }
    .card-icon img.flag { width: 44px; height: auto; border-radius: 6px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); animation: flagPulse 3s infinite ease-in-out; }
    .card h2 { font-size: 26px; font-weight: 800; color: #0d2152; margin-bottom: 16px; line-height: 1.2; }
    .card p { font-size: 16px; line-height: 1.7; color: #4a5e8a; margin-bottom: 36px; flex-grow: 1; }
    .btn { padding: 16px 44px; border: none; border-radius: 14px; background: linear-gradient(135deg, #1e6fdb, #42a5f5); color: #fff; font-family: 'Montserrat', sans-serif; font-weight: 700; font-size: 16px; cursor: pointer; text-decoration: none; display: inline-block; box-shadow: 0 8px 24px rgba(30,111,219,0.4); transition: all 0.3s ease; letter-spacing: 0.5px; position: relative; overflow: hidden; }
    .btn::after { content: ''; position: absolute; inset: 0; background: linear-gradient(135deg, rgba(255,255,255,0.15), transparent); opacity: 0; transition: opacity 0.3s ease; }
    .btn:hover::after { opacity: 1; }
    .btn:hover { transform: scale(1.06); box-shadow: 0 14px 36px rgba(30,111,219,0.55); }
    .btn:active { transform: scale(0.98); }

    /* ===== SECTION 3 : TÉMOIGNAGES — FOND immigration.jpg ===== */
    .testimonial { width: 100%; min-height: 100vh; position: relative; display: flex; align-items: center; justify-content: center; overflow: hidden; background: #0d2c6e; }
    .testimonial-bg { position: absolute; inset: 0; background: url('immigration.jpg') center center / cover no-repeat; }
    .testimonial-bg::after { content: ''; position: absolute; inset: 0; background: linear-gradient(135deg, rgba(8,25,80,0.78) 0%, rgba(15,55,140,0.72) 100%); }
    .testimonial-glow { position: absolute; border-radius: 50%; pointer-events: none; z-index: 1; }
    .testimonial-glow-1 { width: 600px; height: 600px; top: -200px; right: -100px; background: radial-gradient(circle, rgba(100,170,255,0.22) 0%, transparent 70%); }
    .testimonial-glow-2 { width: 400px; height: 400px; bottom: -100px; left: -80px; background: radial-gradient(circle, rgba(160,130,255,0.18) 0%, transparent 70%); }
    .testimonial-content { position: relative; z-index: 2; max-width: 820px; padding: 80px 40px; text-align: center; color: #fff; width: 100%; }
    .stars { display: flex; justify-content: center; gap: 8px; margin-bottom: 32px; }
    .star { width: 32px; height: 32px; color: #ffd700; opacity: 0; transform: scale(0.5) rotate(-30deg); transition: opacity 0.5s ease, transform 0.5s ease; }
    .star.show { opacity: 1; transform: scale(1) rotate(0deg); }
    .quote-mark { font-size: 100px; line-height: 0.5; color: rgba(255,255,255,0.14); font-family: Georgia, serif; margin-bottom: 20px; display: block; }

    /* Carrousel de témoignages */
    .testi-track { position: relative; min-height: 300px; }
    .testi-slide {
      position: absolute; inset: 0;
      opacity: 0; transform: translateY(20px);
      transition: opacity 0.7s ease, transform 0.7s ease;
      pointer-events: none;
    }
    .testi-slide.active { opacity: 1; transform: translateY(0); pointer-events: auto; position: relative; }
    .testimonial-text { font-size: clamp(17px, 2.2vw, 23px); font-weight: 400; line-height: 1.7; color: rgba(255,255,255,0.95); margin-bottom: 44px; font-style: italic; }
    .testimonial-author { display: flex; flex-direction: column; align-items: center; gap: 10px; }
    .author-avatar { width: 74px; height: 74px; border-radius: 50%; border: 3px solid rgba(255,255,255,0.5); background: linear-gradient(135deg, #42a5f5, #1e3c72); display: flex; align-items: center; justify-content: center; font-size: 26px; font-weight: 700; color: #fff; box-shadow: 0 4px 20px rgba(0,0,0,0.3); }
    .author-name { font-size: 18px; font-weight: 700; color: #fff; letter-spacing: 0.5px; }
    .author-role { font-size: 14px; color: rgba(255,255,255,0.7); font-weight: 500; }
    .divider { width: 50px; height: 2px; background: rgba(255,255,255,0.35); margin: 6px auto; }

    /* Indicateurs (puces) du carrousel */
    .testi-dots { display: flex; justify-content: center; gap: 10px; margin-top: 28px; }
    .testi-dot {
      width: 11px; height: 11px; border-radius: 50%;
      background: rgba(255,255,255,0.35); border: none; cursor: pointer;
      transition: background 0.3s ease, transform 0.3s ease;
    }
    .testi-dot.active { background: #fff; transform: scale(1.25); }

    @keyframes fadeDown { from { opacity: 0; transform: translateY(-30px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
    @keyframes bounce { 0%, 100% { transform: translateX(-50%) translateY(0); } 50% { transform: translateX(-50%) translateY(10px); } }
    @keyframes flagPulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.1); } }
    @keyframes ripple { to { transform: scale(4); opacity: 0; } }
    @keyframes starPop { 0% { transform: scale(0.4) rotate(-25deg); opacity: 0; } 70% { transform: scale(1.25) rotate(5deg); opacity: 1; } 100% { transform: scale(1) rotate(0deg); opacity: 1; } }
  </style>
</head>
<body>

  <!-- SECTION 1 : HERO IMAGE PLEIN ÉCRAN -->
  <section class="hero" id="hero">
    <div class="hero-bg"></div>

    <div class="hero-content">
      <div class="hero-badge">Services d'immigration</div>

      <h1 class="hero-title">
        <img class="title-img" alt="Immigration"
          src="data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 900 160' width='900' height='160'%3E%3Cdefs%3E%3ClinearGradient id='g1' x1='0%25' y1='0%25' x2='100%25' y2='0%25'%3E%3Cstop offset='0%25' stop-color='%23e0f3ff'/%3E%3Cstop offset='40%25' stop-color='%23ffffff'/%3E%3Cstop offset='75%25' stop-color='%23b8e4ff'/%3E%3Cstop offset='100%25' stop-color='%2390ccff'/%3E%3C/linearGradient%3E%3C/defs%3E%3Ctext x='50%25' y='55%25' text-anchor='middle' font-family='Georgia, serif' font-style='italic' font-weight='700' font-size='140' fill='url(%23g1)'%3EImmigration%3C/text%3E%3C/svg%3E"
        />
      </h1>

      <p class="hero-sub">
        Rejoignez-nous pour jouer à l'Express Canada<br>et à la loterie DV facilement.
      </p>
    </div>

    <div class="hero-scroll" onclick="document.getElementById('services').scrollIntoView({behavior:'smooth'})">
      <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="6 9 12 15 18 9"></polyline>
      </svg>
      Découvrir
    </div>
  </section>

  <!-- SECTION 2 : BLOCS BOUTONS PLEIN ÉCRAN (2 COLONNES) -->
  <section class="services" id="services">
    <p class="services-label" id="lbl">Nos services</p>
    <h2 class="services-heading" id="svc-heading">Choisissez votre programme d'immigration</h2>
    <p class="services-desc" id="svc-desc">Des experts dédiés pour vous accompagner à chaque étape de votre parcours vers une nouvelle vie.</p>
    <div class="cards-grid">
      <div class="card" id="card1">
        <div class="card-icon">
          <img class="flag" src="https://flagcdn.com/us.svg" alt="Drapeau des États-Unis" />
        </div>
        <h2>DV Lottery</h2>
        <p>Participez à la loterie de la carte verte américaine avec notre assistance et nos conseils experts. Maximisez vos chances dès aujourd'hui.</p>
        <a href="https://paisiblefly.com/dv-lottery" class="btn" target="_blank" rel="noopener">Commencer →</a>
      </div>
      <div class="card" id="card2">
        <div class="card-icon">
          <img class="flag" src="https://flagcdn.com/ca.svg" alt="Drapeau du Canada" />
        </div>
        <h2>Entrée Express Canada</h2>
        <p>Inscrivez-vous facilement pour participer à l'Express Canada et intégrez le sol canadien dès aujourd'hui avec notre soutien.</p>
        <a href="https://paisiblefly.com/entree-express-canada" class="btn" target="_blank" rel="noopener">Commencer →</a>
      </div>
    </div>
  </section>

  <!-- SECTION 3 : TÉMOIGNAGES (CARROUSEL 3 CLIENTS) -->
  <section class="testimonial" id="testimonial">
    <div class="testimonial-bg"></div>
    <div class="testimonial-glow testimonial-glow-1"></div>
    <div class="testimonial-glow testimonial-glow-2"></div>

    <div class="testimonial-content">
      <div class="stars" id="stars">
        <svg class="star" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
        <svg class="star" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
        <svg class="star" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
        <svg class="star" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
        <svg class="star" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
      </div>

      <span class="quote-mark">"</span>

      <div class="testi-track" id="testi-track">
        <!-- Témoignage 1 : Giscard Mavungu -->
        <div class="testi-slide active">
          <p class="testimonial-text">
            J'ai eu une expérience incroyable en participant à l'Express Canada et à la loterie DV. Les boutons d'action sont très utiles et faciles à utiliser.
          </p>
          <div class="testimonial-author">
            <div class="author-avatar">GM</div>
            <div class="divider"></div>
            <div class="author-name">Giscard Mavungu</div>
            <div class="author-role">Client satisfait — Express Canada</div>
          </div>
        </div>

        <!-- Témoignage 2 : Émilie Tshibanda -->
        <div class="testi-slide">
          <p class="testimonial-text">
            Grâce à Paisible Fly, j'ai pu déposer mon dossier de loterie DV en toute sérénité. L'équipe est très professionnelle, à l'écoute et m'a accompagnée à chaque étape. Je recommande à 100 % !
          </p>
          <div class="testimonial-author">
            <div class="author-avatar">ÉT</div>
            <div class="divider"></div>
            <div class="author-name">Émilie Tshibanda</div>
            <div class="author-role">Cliente satisfaite — DV Lottery</div>
          </div>
        </div>

        <!-- Témoignage 3 : Jean-Marc Kabwe -->
        <div class="testi-slide">
          <p class="testimonial-text">
            Un accompagnement de qualité du début à la fin pour mon dossier Entrée Express Canada. Les conseils étaient clairs, les délais respectés et le suivi exemplaire. Merci à toute l'équipe Paisible Fly !
          </p>
          <div class="testimonial-author">
            <div class="author-avatar">JK</div>
            <div class="divider"></div>
            <div class="author-name">Jean-Marc Kabwe</div>
            <div class="author-role">Client satisfait — Entrée Express Canada</div>
          </div>
        </div>
      </div>

      <!-- Puces de navigation -->
      <div class="testi-dots" id="testi-dots">
        <button class="testi-dot active" data-i="0" aria-label="Témoignage 1"></button>
        <button class="testi-dot" data-i="1" aria-label="Témoignage 2"></button>
        <button class="testi-dot" data-i="2" aria-label="Témoignage 3"></button>
      </div>
    </div>
  </section>

  <script>
    // ─── ANIMATIONS D'APPARITION ───────────────────────────────────────
    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('show');
        if (entry.target.id === 'stars') animateStars();
        observer.unobserve(entry.target);
      });
    }, { threshold: 0.18 });

    ['#lbl','#svc-heading','#svc-desc','#card1','#card2','#stars'].forEach(sel => {
      const el = document.querySelector(sel);
      if (el) observer.observe(el);
    });

    document.querySelectorAll('.card').forEach((card, i) => {
      card.style.transitionDelay = (i * 0.18) + 's';
    });

    function animateStars() {
      document.querySelectorAll('.star').forEach((star, i) => {
        setTimeout(() => {
          star.classList.add('show');
          star.style.animation = 'starPop 0.5s ease forwards';
        }, i * 120);
      });
    }

    // ─── PARALLAXE HERO ────────────────────────────────────────────────
    window.addEventListener('scroll', () => {
      const hero = document.querySelector('.hero-bg');
      if (hero) hero.style.transform = `translateY(${window.scrollY * 0.3}px)`;
    }, { passive: true });

    // ─── EFFET RIPPLE BOUTONS ──────────────────────────────────────────
    document.querySelectorAll('.btn').forEach(btn => {
      btn.addEventListener('click', function(e) {
        const circle = document.createElement('span');
        const d = Math.max(this.clientWidth, this.clientHeight);
        const r = d / 2;
        circle.style.cssText = `position:absolute;width:${d}px;height:${d}px;left:${e.clientX-this.getBoundingClientRect().left-r}px;top:${e.clientY-this.getBoundingClientRect().top-r}px;background:rgba(255,255,255,0.35);border-radius:50%;transform:scale(0);animation:ripple 0.6s linear;pointer-events:none;`;
        this.appendChild(circle);
        circle.addEventListener('animationend', () => circle.remove());
      });
    });

    // ─── CARROUSEL DE TÉMOIGNAGES ──────────────────────────────────────
    (function () {
      const slides = document.querySelectorAll('.testi-slide');
      const dots = document.querySelectorAll('.testi-dot');
      let current = 0;
      let timer = null;

      function show(i) {
        slides[current].classList.remove('active');
        dots[current].classList.remove('active');
        current = (i + slides.length) % slides.length;
        slides[current].classList.add('active');
        dots[current].classList.add('active');
      }

      function next() { show(current + 1); }

      function start() {
        stop();
        timer = setInterval(next, 6000);
      }
      function stop() { if (timer) { clearInterval(timer); timer = null; } }

      dots.forEach(dot => {
        dot.addEventListener('click', () => {
          show(parseInt(dot.dataset.i, 10));
          start();
        });
      });

      const wrap = document.getElementById('testimonial');
      if (wrap) {
        wrap.addEventListener('mouseenter', stop);
        wrap.addEventListener('mouseleave', start);
      }

      start();
    })();
  </script>

</body>
</html>
