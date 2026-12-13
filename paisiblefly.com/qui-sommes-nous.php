<?php
// Nom de la page courante (sans .php) utilisé par le script de redirection vers index
$nomPageCourante = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Qui Sommes-Nous - Paisible Fly Agency</title>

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

<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800;900&family=Open+Sans:ital,wght@0,400;0,600;1,400&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
--red: #e61e25; --red-dark: #c0161c;
--red-glow: rgba(230,30,37,0.4);
--dark: #0f0f0f; --dark2: #1a1a1a; --white: #ffffff;
}
body { font-family: 'Open Sans','Segoe UI',sans-serif; color: var(--dark); background: var(--white); overflow-x: hidden; }
.accent-bar { height: 5px; background: linear-gradient(90deg, var(--red-dark), #ff6b35, var(--red-dark)); }
/* HERO */
.hero { position: relative; min-height: 70vh; display: flex; align-items: center; justify-content: center; overflow: hidden; background-color: #1a1a1a; }
.hero-bg { position: absolute; inset: 0; overflow: hidden; }
.hero-bg img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: center center; transform: scale(1.05); animation: heroZoom 18s ease-in-out infinite alternate; display: block; }
@keyframes heroZoom { from { transform: scale(1.05); } to { transform: scale(1.15); } }
.hero-overlay { position: absolute; inset: 0; background: linear-gradient(160deg, rgba(10,10,10,0.45) 0%, rgba(10,10,10,0.25) 50%, rgba(10,10,10,0.65) 100%); }
.hero-fade { position: absolute; bottom: 0; left: 0; right: 0; height: 120px; background: linear-gradient(to bottom, transparent, #ffffff); }
.hero-content { position: relative; z-index: 2; text-align: center; padding: 40px 24px 80px; max-width: 760px; }
.hero-eyebrow { display: inline-flex; align-items: center; gap: 12px; font-family: 'Montserrat',sans-serif; font-size: 0.68rem; font-weight: 700; letter-spacing: 3px; text-transform: uppercase; color: var(--red); margin-bottom: 16px; opacity: 0; animation: fadeUp 0.8s ease-out 0.1s forwards; }
.hero-eyebrow::before, .hero-eyebrow::after { content: ''; display: block; width: 28px; height: 2px; background: var(--red); border-radius: 2px; }
.hero-title { font-family: 'Montserrat',sans-serif; font-size: clamp(1.6rem,3.6vw,2.9rem); font-weight: 900; color: var(--white); line-height: 1.15; letter-spacing: -0.5px; margin-bottom: 18px; opacity: 0; animation: fadeUp 0.9s ease-out 0.3s forwards; }
.hero-title span { color: var(--red); }
.hero-sub { font-size: clamp(0.85rem,1.5vw,0.98rem); color: rgba(255,255,255,0.82); line-height: 1.65; max-width: 540px; margin: 0 auto 28px; opacity: 0; animation: fadeUp 0.9s ease-out 0.5s forwards; }
.hero-stats { display: flex; justify-content: center; flex-wrap: wrap; opacity: 0; animation: fadeUp 0.9s ease-out 0.7s forwards; }
.stat-item { padding: 10px 22px; border-right: 1px solid rgba(255,255,255,0.18); text-align: center; transition: transform 0.3s ease; }
.stat-item:hover { transform: translateY(-4px); }
.stat-item:last-child { border-right: none; }
.stat-number { font-family: 'Montserrat',sans-serif; font-size: 1.55rem; font-weight: 900; color: var(--white); line-height: 1; margin-bottom: 4px; }
.stat-number span { color: var(--red); }
.stat-label { font-size: 0.62rem; font-weight: 600; letter-spacing: 1.2px; text-transform: uppercase; color: rgba(255,255,255,0.6); }
@keyframes fadeUp { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: translateY(0); } }
.reveal { opacity: 0; transform: translateY(30px); transition: opacity 0.8s ease, transform 0.8s ease; }
.reveal.visible { opacity: 1; transform: translateY(0); }
@media (max-width: 600px) {
.stat-item { padding: 12px 20px; border-right: none; border-bottom: 1px solid rgba(255,255,255,0.15); width: 50%; }
.stat-item:nth-child(odd) { border-right: 1px solid rgba(255,255,255,0.15); }
}
/* SECTIONS HISTOIRE / MISSION */
.section-wrap { max-width: 1120px; margin: 0 auto; padding: 0 28px 100px; }
.content-block { display: grid; grid-template-columns: 1fr 1.9fr; gap: 60px; align-items: start; padding: 72px 0; border-bottom: 1px solid #ebebeb; }
.content-block:last-of-type { border-bottom: none; }
@media (max-width: 768px) { .content-block { grid-template-columns: 1fr; gap: 24px; padding: 52px 0; } }
.block-label { position: sticky; top: 40px; }
.label-chip { display: inline-block; background: var(--red); color: var(--white); font-family: 'Montserrat',sans-serif; font-size: 0.68rem; font-weight: 700; letter-spacing: 2.5px; text-transform: uppercase; padding: 5px 14px; border-radius: 30px; margin-bottom: 18px; }
.block-title { font-family: 'Montserrat',sans-serif; font-size: clamp(2rem,3.5vw,2.8rem); font-weight: 900; color: var(--dark2); line-height: 1.1; }
.block-body p { font-size: 1.05rem; line-height: 1.85; color: #4a4a4a; margin-bottom: 20px; text-align: justify; }
.block-body p:last-of-type { margin-bottom: 0; }
.highlight-date { font-weight: 700; color: var(--dark2); }
.pull-quote { margin: 30px 0 26px; border-left: 4px solid var(--red); padding: 18px 24px; background: #fff5f5; border-radius: 0 8px 8px 0; font-family: 'Montserrat',sans-serif; font-size: 1.05rem; font-weight: 700; color: var(--dark2); line-height: 1.5; font-style: italic; }
.cta-btn { display: inline-flex; align-items: center; gap: 10px; margin-top: 36px; padding: 16px 40px; background: var(--red); color: var(--white); border-radius: 50px; text-decoration: none; font-family: 'Montserrat',sans-serif; font-weight: 700; font-size: 0.92rem; letter-spacing: 0.8px; box-shadow: 0 6px 24px var(--red-glow); transition: background 0.25s, transform 0.2s, box-shadow 0.25s; }
.cta-btn:hover { background: var(--red-dark); transform: translateY(-2px); box-shadow: 0 10px 32px var(--red-glow); }
.cta-arrow { font-size: 1.1rem; transition: transform 0.2s; }
.cta-btn:hover .cta-arrow { transform: translateX(4px); }
/* NOS ENGAGEMENTS */
.values-strip { background: var(--dark2); padding: 64px 0; }
.values-inner { max-width: 1120px; margin: 0 auto; padding: 0 28px; }
.values-heading { font-family: 'Montserrat',sans-serif; font-size: 0.72rem; font-weight: 700; letter-spacing: 3px; text-transform: uppercase; color: var(--red); text-align: center; margin-bottom: 40px; }
.values-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 2px; }
.value-card { padding: 36px 28px; background: #1f1f1f; text-align: center; transition: background 0.25s; }
.value-card:hover { background: #2a2a2a; }
.value-icon { width: 48px; height: 48px; margin: 0 auto 18px; background: rgba(230,30,37,0.12); border-radius: 50%; display: flex; align-items: center; justify-content: center; }
.value-icon svg { width: 22px; height: 22px; stroke: var(--red); fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.value-title { font-family: 'Montserrat',sans-serif; font-size: 0.88rem; font-weight: 700; color: var(--white); letter-spacing: 0.5px; margin-bottom: 8px; }
.value-desc { font-size: 0.82rem; color: rgba(255,255,255,0.50); line-height: 1.6; }
/* FOOTER */
.footer-strip { background: var(--dark); padding: 24px 28px; text-align: center; }
.footer-strip p { font-size: 0.82rem; color: rgba(255,255,255,0.35); font-family: 'Montserrat',sans-serif; letter-spacing: 0.5px; }
.footer-strip strong { color: var(--red); }
</style>
</head>
<body>
<div class="accent-bar"></div>
<!-- ══ HERO : QUI SOMMES-NOUS ══ -->
<section class="hero">
<div class="hero-bg">
<img id="heroImg" src="images/historique.jpg" alt="" onerror="if(this.dataset.s==null){this.dataset.s=0;}this.dataset.s++;var p=['historique.jpg','./images/historique.jpg','/images/historique.jpg','assets/historique.jpg','img/historique.jpg','images/Historique.jpg','images/historique.JPG','images/historique.jpeg','images/historique.png'];if(this.dataset.s<=p.length){this.src=p[this.dataset.s-1]+'?v='+Date.now();}else{this.style.display='none';}">
</div>
<div class="hero-overlay"></div>
<div class="hero-content">
<div class="hero-eyebrow">Qui sommes-nous</div>
<h1 class="hero-title">
L'agence qui transforme<br>
vos r&#234;ves en <span>aventures r&#233;elles</span>
</h1>
<p class="hero-sub">
Fond&#233;e en 2022, Paisible Fly est votre partenaire de confiance
pour des voyages sur mesure, pens&#233;s avec passion et expertise.
</p>
<div class="hero-stats">
<div class="stat-item">
<div class="stat-number">3<span>+</span></div>
<div class="stat-label">Ann&#233;es d&#8217;expertise</div>
</div>
<div class="stat-item">
<div class="stat-number">80<span>+</span></div>
<div class="stat-label">Voyageurs satisfaits</div>
</div>
<div class="stat-item">
<div class="stat-number">15<span>+</span></div>
<div class="stat-label">Destinations couvertes</div>
</div>
<div class="stat-item">
<div class="stat-number">100<span>%</span></div>
<div class="stat-label">Sur mesure</div>
</div>
</div>
</div>
<div class="hero-fade"></div>
</section>
<!-- ══ NOTRE HISTOIRE & MISSION ══ -->
<div class="section-wrap">
<div class="content-block">
<div class="block-label">
<span class="label-chip">Depuis 2022</span>
<h2 class="block-title">Notre<br>Histoire</h2>
</div>
<div class="block-body">
<p>
L&#8217;agence Paisible Fly a &#233;t&#233; officiellement cr&#233;&#233;e le
<span class="highlight-date">23 F&#233;vrier 2022</span> par Monsieur
<strong>Lundvall Tayler</strong>, avec l&#8217;ambition d&#8217;offrir &#224; la population une
opportunit&#233; unique d&#8217;explorer le monde dans toute sa diversit&#233;.
</p>
<div class="pull-quote">
&#171;&nbsp;Nous croyons que chaque voyageur m&#233;rite une exp&#233;rience taill&#233;e sur mesure, pas un forfait standardis&#233;.&nbsp;&#187;
</div>
<p>
Fort de notre exp&#233;rience dans le secteur du tourisme, notre &#233;quipe de sp&#233;cialistes
est d&#233;di&#233;e &#224; vous accompagner tout au long de votre voyage. Nous comprenons que chaque
voyageur a des attentes et des besoins sp&#233;cifiques, c&#8217;est pourquoi nous mettons &#224; votre
disposition notre connaissance approfondie des destinations ainsi que notre r&#233;seau de
partenaires privil&#233;gi&#233;s.
</p>
<p>
Que vous souhaitiez d&#233;couvrir des paysages &#233;poustouflants, savourer une cuisine locale
d&#233;licieuse ou plonger dans la culture d&#8217;un pays, nous concevons des s&#233;jours sur mesure
pour r&#233;pondre &#224; vos d&#233;sirs. Notre objectif est de vous offrir des exp&#233;riences uniques
et m&#233;morables qui resteront grav&#233;es dans votre esprit.
</p>
</div>
</div>
<div class="content-block">
<div class="block-label">
<span class="label-chip">Notre vision</span>
<h2 class="block-title">Notre<br>Mission</h2>
</div>
<div class="block-body">
<p>
Notre objectif est de transformer vos r&#234;ves de voyage en r&#233;alit&#233;. Que vous souhaitiez
un forfait tout compris pour une escapade sans souci ou un itin&#233;raire sur mesure qui
refl&#232;te vos passions, notre &#233;quipe se consacre &#224; vous fournir un service exceptionnel.
</p>
<p>
En &#233;coutant attentivement vos envies, nous prenons le temps de cerner chaque d&#233;tail,
afin de concevoir un voyage qui vous ressemble et qui correspond &#224; votre budget. Gr&#226;ce
&#224; notre expertise et &#224; un r&#233;seau de partenaires fiables, nous vous garantissons une
exp&#233;rience unique et m&#233;morable.
</p>
<div class="pull-quote">
&#171;&nbsp;Ensemble, cr&#233;ons le voyage qui surpassera vos attentes et gravera des souvenirs inoubliables dans votre c&#339;ur.&nbsp;&#187;
</div>
<p>
Laissez-nous vous accompagner dans cette aventure, pour que chaque moment de votre
voyage soit synonyme de d&#233;couvertes et de bonheur.
</p>
<a href="javascript:void(0)" onclick="parent.showIframe('reservez-voyage')" class="cta-btn">
Planifier mon voyage
<span class="cta-arrow">&#8594;</span>
</a>
</div>
</div>
</div>
<!-- ══ NOS ENGAGEMENTS ══ -->
<div class="values-strip">
<div class="values-inner">
<p class="values-heading">Nos engagements</p>
<div class="values-grid">
<div class="value-card">
<div class="value-icon">
<svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
</div>
<div class="value-title">Confiance</div>
<div class="value-desc">Un r&#233;seau de partenaires fiables et certifi&#233;s &#224; travers le monde.</div>
</div>
<div class="value-card">
<div class="value-icon">
<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/></svg>
</div>
<div class="value-title">R&#233;activit&#233;</div>
<div class="value-desc">Une &#233;quipe disponible pour r&#233;pondre &#224; chaque question, &#224; tout moment.</div>
</div>
<div class="value-card">
<div class="value-icon">
<svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
</div>
<div class="value-title">Passion</div>
<div class="value-desc">Chaque voyage est con&#231;u avec l&#8217;enthousiasme de ceux qui aiment voyager.</div>
</div>
<div class="value-card">
<div class="value-icon">
<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
</div>
<div class="value-title">Expertise</div>
<div class="value-desc">Une connaissance approfondie des destinations pour vous guider parfaitement.</div>
</div>
</div>
</div>
</div>
<script>
(function(){
  var els = document.querySelectorAll('.content-block, .value-card');
  els.forEach(function(el){ el.classList.add('reveal'); });
  if ('IntersectionObserver' in window) {
    var obs = new IntersectionObserver(function(entries){
      entries.forEach(function(e){
        if (e.isIntersecting) { e.target.classList.add('visible'); obs.unobserve(e.target); }
      });
    }, { threshold: 0.12 });
    els.forEach(function(el){ obs.observe(el); });
  } else {
    els.forEach(function(el){ el.classList.add('visible'); });
  }
})();
</script>
</body>
</html>
