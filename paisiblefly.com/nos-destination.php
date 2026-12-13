<?php
/**
 * Nos destinations — catalogue officiel (iframe du site).
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');

if (!$pfInIframe && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Paisible Fly – Nos destinations</title>'
        . '<script>try{sessionStorage.setItem("currentPage","nos-destinations");}catch(e){}'
        . 'location.replace("/");</script>'
        . '<noscript><meta http-equiv="refresh" content="0;url=/"></noscript>'
        . '</head><body><p><a href="/">Continuer vers Paisible Fly</a></p></body></html>';
    exit;
}

require_once __DIR__ . '/includes/PfKeynaDestinations.php';

$flagMap = [
    'Canada' => 'ca', 'Espagne' => 'es', 'Suisse' => 'ch', 'Grèce' => 'gr',
    'Belgique' => 'be', 'France' => 'fr', 'Turquie' => 'tr', 'États-Unis' => 'us',
    'Brésil' => 'br', 'Malaisie' => 'my', 'Serbie' => 'rs', 'Dubaï' => 'ae',
    'Albanie' => 'al', 'Chine' => 'cn', 'Algérie' => 'dz', 'Grande Bretagne UK' => 'gb',
    'Singapour' => 'sg', 'Afrique du Sud' => 'za', 'Géorgie' => 'ge', 'Indonésie' => 'id',
    'Corée du Sud' => 'kr', 'Inde' => 'in', 'Irlande' => 'ie', 'Moldavie' => 'md',
    'Tunisie' => 'tn', 'Thaïlande' => 'th', 'Portugal' => 'pt', 'Maroc' => 'ma', 'Japon' => 'jp',
];
$themes = ['gold', 'teal', 'navy', 'rose', 'indigo', 'forest', 'amber', 'sky', 'crimson', 'slate', 'violet', 'copper'];

$rows = [];
foreach (PfKeynaDestinations::catalog() as $i => $d) {
    $name = (string) ($d['name'] ?? '');
    $rows[] = [
        'name' => $name,
        'flag' => $flagMap[$name] ?? 'un',
        'theme' => $themes[$i % count($themes)],
        'visaType' => (string) ($d['visaType'] ?? ''),
        'duree' => (string) ($d['duree'] ?? ''),
        'avance' => (int) ($d['avance'] ?? 0),
        'apresVisa' => $d['apresVisa'] ?? null,
        'ouverture' => (int) ($d['ouverture'] ?? 0),
        'priceLabel' => (string) ($d['priceLabel'] ?? 'Avance'),
        'sansDoc' => !empty($d['sansDoc']),
        'docs' => array_values(is_array($d['docs'] ?? null) ? $d['docs'] : []),
        'note' => (string) ($d['note'] ?? ''),
        'evisa' => (string) ($d['evisa'] ?? ''),
    ];
}
$destJson = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!is_string($destJson)) {
    $destJson = '[]';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Nos Destinations – Paisible Fly</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://flagcdn.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Fraunces:opsz,wght@9..144,700;9..144,800&display=swap" rel="stylesheet">
  <style>
    :root {
      --ink: #102033;
      --muted: #5b6b7c;
      --paper: #f4efe6;
      --card: #fffdf9;
      --gold: #e8a317;
      --gold-2: #c4840e;
      --navy: #14324f;
      --shadow: 0 18px 40px rgba(16, 32, 51, .16);
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html, body { background: var(--paper); color: var(--ink); font-family: Outfit, system-ui, sans-serif; }
    body { overflow-x: hidden; }

    .nd-hero {
      position: relative;
      padding: 42px 20px 72px;
      text-align: center;
      background:
        radial-gradient(1100px 380px at 50% -30%, rgba(232,163,23,.45), transparent 55%),
        linear-gradient(165deg, #1a3d5c 0%, #102033 55%, #0c1826 100%);
      color: #fff;
      overflow: hidden;
    }
    .nd-hero::after {
      content: '';
      position: absolute; left: -10%; right: -10%; bottom: -1px; height: 68px;
      background: var(--paper);
      border-radius: 50% 50% 0 0 / 100% 100% 0 0;
    }
    .nd-kicker {
      font-size: .76rem; letter-spacing: .2em; text-transform: uppercase;
      font-weight: 700; color: #f6d58a; margin-bottom: 10px;
      animation: ndUp .7s ease both;
    }
    .nd-hero h1 {
      font-family: Fraunces, Georgia, serif;
      font-size: clamp(1.85rem, 4.6vw, 3.15rem);
      font-weight: 800;
      animation: ndUp .8s .06s ease both;
    }
    .nd-hero p {
      margin-top: 10px; color: rgba(255,255,255,.78); font-weight: 500;
      animation: ndUp .8s .14s ease both;
    }
    @keyframes ndUp {
      from { opacity: 0; transform: translateY(14px); }
      to { opacity: 1; transform: none; }
    }

    .nd-stage { position: relative; min-height: 520px; padding-bottom: 8px; }
    .nd-bg {
      position: absolute; inset: 0; pointer-events: none;
      background:
        radial-gradient(circle at 12% 18%, rgba(232,163,23,.16), transparent 38%),
        radial-gradient(circle at 88% 72%, rgba(20,50,79,.12), transparent 42%);
    }
    .nd-viewport { overflow: hidden; width: 100%; position: relative; z-index: 1; padding: 28px 0 8px; }
    .nd-track {
      display: flex; align-items: center;
      transition: transform .55s cubic-bezier(.22, 1, .36, 1);
      will-change: transform;
    }
    .nd-slot { flex: 0 0 300px; display: flex; justify-content: center; padding: 14px 0 22px; }
    .nd-card {
      width: 248px; background: var(--card); border-radius: 22px; overflow: hidden;
      box-shadow: 0 8px 22px rgba(16,32,51,.1);
      transform: scale(.84); opacity: .46; filter: saturate(.7);
      transition: transform .5s cubic-bezier(.22,1,.36,1), opacity .4s, box-shadow .4s, filter .4s;
    }
    .nd-card.is-on {
      transform: scale(1.08); opacity: 1; filter: none; z-index: 4;
      box-shadow: var(--shadow);
    }
    .nd-top {
      height: 132px; position: relative; color: #fff;
      display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px;
    }
    .nd-top img {
      width: 54px; height: 36px; object-fit: cover; border-radius: 5px;
      box-shadow: 0 6px 14px rgba(0,0,0,.28);
    }
    .nd-top h2 {
      font-size: .95rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase;
      text-align: center; padding: 0 10px; line-height: 1.2; text-shadow: 0 1px 8px rgba(0,0,0,.25);
    }
    .nd-wave { position: absolute; left: 0; right: 0; bottom: -1px; line-height: 0; }
    .nd-wave svg { display: block; width: 100%; }

    .t-gold { background: linear-gradient(160deg,#f0b429,#c4840e); }
    .t-teal { background: linear-gradient(160deg,#14b8a6,#0f766e); }
    .t-navy { background: linear-gradient(160deg,#1d4e7a,#102033); }
    .t-rose { background: linear-gradient(160deg,#e11d48,#9f1239); }
    .t-indigo { background: linear-gradient(160deg,#4f46e5,#312e81); }
    .t-forest { background: linear-gradient(160deg,#16a34a,#14532d); }
    .t-amber { background: linear-gradient(160deg,#f59e0b,#b45309); }
    .t-sky { background: linear-gradient(160deg,#0ea5e9,#075985); }
    .t-crimson { background: linear-gradient(160deg,#dc2626,#7f1d1d); }
    .t-slate { background: linear-gradient(160deg,#475569,#1e293b); }
    .t-violet { background: linear-gradient(160deg,#7c3aed,#5b21b6); }
    .t-copper { background: linear-gradient(160deg,#ea580c,#9a3412); }

    .nd-body { padding: 14px 15px 16px; }
    .nd-price { display: flex; align-items: baseline; gap: 8px; margin-bottom: 8px; }
    .nd-amt { font-size: 1.48rem; font-weight: 800; letter-spacing: -.03em; }
    .nd-sep { width: 2px; height: 18px; background: var(--ink); }
    .nd-lab { font-size: .86rem; font-weight: 650; color: var(--muted); }
    .nd-list { list-style: none; display: grid; gap: 5px; margin-bottom: 12px; }
    .nd-list li { font-size: .78rem; color: #3e4c5c; }
    .nd-list b { color: var(--ink); }
    .nd-chip {
      display: inline-flex; font-size: .68rem; font-weight: 750; border-radius: 999px;
      padding: 2px 8px; margin-left: 4px; background: #eef6ff; color: #075985; border: 1px solid #bae6fd;
    }
    .nd-chip.studies, .nd-chip.studies { background: #faf5ff; color: #6b21a8; border-color: #e9d5ff; }
    .nd-chip.mixed { background: #fff7ed; color: #c2410c; border-color: #fed7aa; }
    .nd-docs { display: flex; align-items: center; flex-wrap: wrap; gap: 5px; }
    .nd-i {
      width: 18px; height: 18px; border: 0; border-radius: 50%; background: var(--gold);
      color: #fff; font-weight: 800; font-size: .7rem; cursor: pointer; display: inline-grid; place-items: center;
    }
    .nd-i:hover { transform: scale(1.1); background: var(--gold-2); }
    .nd-i.grey { background: #64748b; }
    .nd-i.blue { background: #2563eb; }
    .nd-cta {
      display: block; width: 100%; text-align: center; text-decoration: none; color: #fff;
      background: linear-gradient(180deg, #1c3f5e, #102033); font-weight: 800; letter-spacing: .12em;
      text-transform: uppercase; font-size: .76rem; padding: 10px; border-radius: 10px;
    }
    .nd-cta:hover { filter: brightness(1.08); }

    .nd-nav {
      position: absolute; top: 46%; z-index: 6; width: 46px; height: 46px; border: 0; border-radius: 50%;
      background: rgba(255,255,255,.94); color: var(--navy); font-size: 1.5rem; font-weight: 700; cursor: pointer;
      box-shadow: 0 8px 20px rgba(16,32,51,.16); display: grid; place-items: center;
    }
    .nd-nav:hover { transform: scale(1.07); }
    .nd-prev { left: 10px; }
    .nd-next { right: 10px; }
    .nd-dots { display: flex; flex-wrap: wrap; justify-content: center; gap: 7px; padding: 6px 16px 18px; position: relative; z-index: 2; }
    .nd-dot {
      width: 8px; height: 8px; border: 0; border-radius: 50%; background: #c9c3b8; cursor: pointer; padding: 0;
    }
    .nd-dot.is-on { background: var(--gold); transform: scale(1.35); }

    .nd-foot { text-align: center; padding: 28px 18px 48px; background: #fff; }
    .nd-foot p { font-weight: 650; margin-bottom: 14px; color: #334155; }
    .nd-foot a {
      display: inline-block; text-decoration: none; color: #fff;
      background: linear-gradient(135deg, #f0b429, #d61f26);
      padding: 13px 28px; border-radius: 999px; font-weight: 800;
      box-shadow: 0 10px 24px rgba(214,31,38,.25);
    }

    .nd-modal {
      display: none; position: fixed; inset: 0; z-index: 40;
      background: rgba(10, 18, 28, .52); align-items: center; justify-content: center; padding: 18px;
    }
    .nd-modal.is-on { display: flex; }
    .nd-box {
      width: min(92vw, 420px); max-height: 80vh; overflow: auto; background: #fff;
      border-radius: 20px; padding: 24px 20px 20px; position: relative;
      box-shadow: 0 24px 60px rgba(0,0,0,.28);
      animation: ndPop .28s cubic-bezier(.22,1,.36,1);
    }
    @keyframes ndPop {
      from { opacity: 0; transform: scale(.88) translateY(8px); }
      to { opacity: 1; transform: none; }
    }
    .nd-box h3 { font-size: 1.05rem; margin-bottom: 12px; padding-right: 28px; color: var(--gold-2); }
    .nd-box ol { padding-left: 18px; color: #334155; font-size: .9rem; line-height: 1.6; }
    .nd-box p { font-size: .9rem; color: #475569; line-height: 1.65; }
    .nd-x { position: absolute; top: 10px; right: 12px; border: 0; background: none; font-size: 1.3rem; color: #94a3b8; cursor: pointer; }

    @media (max-width: 640px) {
      .nd-slot { flex-basis: 270px; }
      .nd-nav { width: 40px; height: 40px; }
      .nd-prev { left: 4px; } .nd-next { right: 4px; }
    }
  </style>
</head>
<body>
  <header class="nd-hero">
    <div class="nd-kicker">Paisible Fly</div>
    <h1>Nos Destinations</h1>
    <p>Tarifs, délais et documents — tels qu’affichés sur le site</p>
  </header>

  <section class="nd-stage">
    <div class="nd-bg"></div>
    <button type="button" class="nd-nav nd-prev" id="ndPrev" aria-label="Précédent">‹</button>
    <button type="button" class="nd-nav nd-next" id="ndNext" aria-label="Suivant">›</button>
    <div class="nd-viewport">
      <div class="nd-track" id="ndTrack"></div>
    </div>
    <div class="nd-dots" id="ndDots"></div>
  </section>

  <div class="nd-foot">
    <p>Destination non affichée ?</p>
    <a href="javascript:void(0)" id="ndCtaMore">Écrire votre destination</a>
  </div>

  <div class="nd-modal" id="ndModal" aria-hidden="true">
    <div class="nd-box" role="dialog" aria-modal="true">
      <button type="button" class="nd-x" id="ndClose" aria-label="Fermer">×</button>
      <h3 id="ndModalTitle"></h3>
      <div id="ndModalBody"></div>
    </div>
  </div>

<script>
(function () {
  const DEST = <?= $destJson ?>;
  const track = document.getElementById('ndTrack');
  const dotsEl = document.getElementById('ndDots');
  const modal = document.getElementById('ndModal');
  const mTitle = document.getElementById('ndModalTitle');
  const mBody = document.getElementById('ndModalBody');
  const SLOT = 300;
  let cur = 0;
  const wave = {
    gold: '#e8a317', teal: '#14b8a6', navy: '#14324f', rose: '#e11d48',
    indigo: '#4f46e5', forest: '#16a34a', amber: '#f59e0b', sky: '#0ea5e9',
    crimson: '#dc2626', slate: '#475569', violet: '#7c3aed', copper: '#ea580c'
  };

  function chip(v) {
    const s = String(v || '');
    let cls = 'nd-chip';
    const low = s.toLowerCase();
    if (low.indexOf('etude') !== -1 && low.indexOf('tourisme') !== -1) cls += ' mixed';
    else if (low.indexOf('etude') !== -1) cls += ' studies';
    return s ? '<span class="' + cls + '">' + s + '</span>' : '';
  }
  function svg(c) {
    return '<svg viewBox="0 0 300 36" preserveAspectRatio="none"><path d="M0,18 C60,36 120,0 180,18 C240,36 270,8 300,18 L300,36 L0,36 Z" fill="' + c + '"/></svg>';
  }
  function esc(s) {
    return String(s || '').replace(/[&<>"']/g, function (ch) {
      return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]);
    });
  }

  DEST.forEach(function (d, i) {
    const apres = (d.apresVisa === null || d.apresVisa === undefined)
      ? (d.note ? '<li>' + esc(d.note) + '</li>' : '')
      : '<li><b>Après visa :</b> $' + d.apresVisa + '</li>';
    const nodoc = d.sansDoc
      ? '<button type="button" class="nd-i grey" data-m="nodoc" data-i="' + i + '">?</button>' : '';
    const evisa = d.evisa
      ? '<li class="nd-docs"><b>Éligibilité e-visa</b> <button type="button" class="nd-i blue" data-m="evisa" data-i="' + i + '">?</button></li>' : '';
    const slot = document.createElement('div');
    slot.className = 'nd-slot';
    slot.innerHTML =
      '<article class="nd-card' + (i === 0 ? ' is-on' : '') + '">' +
        '<div class="nd-top t-' + d.theme + '">' +
          '<img src="https://flagcdn.com/w80/' + d.flag + '.png" alt="" loading="lazy">' +
          '<h2>' + esc(d.name) + '</h2>' +
          '<div class="nd-wave">' + svg(wave[d.theme] || '#e8a317') + '</div>' +
        '</div>' +
        '<div class="nd-body">' +
          '<div class="nd-price"><span class="nd-amt">$' + d.avance + '</span><span class="nd-sep"></span><span class="nd-lab">' + esc(d.priceLabel) + '</span></div>' +
          '<ul class="nd-list">' +
            apres +
            '<li><b>Type de visa :</b> ' + chip(d.visaType) + '</li>' +
            '<li class="nd-docs"><b>Documents</b> <button type="button" class="nd-i" data-m="docs" data-i="' + i + '">?</button>' + nodoc + '</li>' +
            evisa +
            '<li><b>Durée :</b> ' + esc(d.duree) + '</li>' +
            '<li><b>Ouverture de dossier :</b> $' + d.ouverture + '</li>' +
          '</ul>' +
          '<a class="nd-cta" href="javascript:void(0)" data-reserve="1">Réservez</a>' +
        '</div>' +
      '</article>';
    track.appendChild(slot);
    const dot = document.createElement('button');
    dot.type = 'button';
    dot.className = 'nd-dot' + (i === 0 ? ' is-on' : '');
    dot.setAttribute('aria-label', d.name);
    dot.addEventListener('click', function () { go(i); });
    dotsEl.appendChild(dot);
  });

  function layout(anim) {
    if (!anim) track.style.transition = 'none';
    const x = (window.innerWidth / 2) - SLOT * cur - SLOT / 2;
    track.style.transform = 'translateX(' + x + 'px)';
    track.querySelectorAll('.nd-card').forEach(function (c, i) {
      c.classList.toggle('is-on', i === cur);
    });
    dotsEl.querySelectorAll('.nd-dot').forEach(function (d, i) {
      d.classList.toggle('is-on', i === cur);
    });
    if (!anim) requestAnimationFrame(function () { track.style.transition = ''; });
    pingH();
  }
  function go(i) {
    const n = DEST.length;
    cur = ((i % n) + n) % n;
    layout(true);
  }
  document.getElementById('ndPrev').onclick = function () { go(cur - 1); };
  document.getElementById('ndNext').onclick = function () { go(cur + 1); };
  window.addEventListener('resize', function () { layout(false); });
  layout(false);

  let auto = setInterval(function () { go(cur + 1); }, 4200);
  track.addEventListener('mouseenter', function () { clearInterval(auto); });
  track.addEventListener('mouseleave', function () {
    auto = setInterval(function () { go(cur + 1); }, 4200);
  });

  let tx = 0;
  track.addEventListener('touchstart', function (e) { tx = e.touches[0].clientX; }, { passive: true });
  track.addEventListener('touchend', function (e) {
    const dx = tx - e.changedTouches[0].clientX;
    if (Math.abs(dx) > 36) go(dx > 0 ? cur + 1 : cur - 1);
  }, { passive: true });

  function openM(type, idx) {
    const d = DEST[idx];
    if (!d) return;
    if (type === 'docs') {
      mTitle.textContent = 'Documents requis — ' + d.name;
      mBody.innerHTML = '<ol>' + (d.docs || []).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ol>';
    } else if (type === 'nodoc') {
      mTitle.textContent = 'Aucun document ?';
      mBody.innerHTML = '<p>Si vous n’avez pas tous les documents, ou s’ils sont incomplets, passez tout de même à l’agence : nous vous guidons.</p>';
    } else if (type === 'evisa') {
      mTitle.textContent = 'Éligibilité e-visa — ' + d.name;
      mBody.innerHTML = '<p>' + esc(d.evisa).replace(/\n/g, '<br>') + '</p>';
    }
    modal.classList.add('is-on');
    modal.setAttribute('aria-hidden', 'false');
  }
  function closeM() {
    modal.classList.remove('is-on');
    modal.setAttribute('aria-hidden', 'true');
  }
  document.getElementById('ndClose').onclick = closeM;
  modal.addEventListener('click', function (e) { if (e.target === modal) closeM(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeM(); });
  track.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-m]');
    if (btn) { openM(btn.getAttribute('data-m'), parseInt(btn.getAttribute('data-i'), 10)); return; }
    if (e.target.closest('[data-reserve]')) goReserve();
  });

  function goReserve() {
    try {
      if (window.parent && window.parent !== window && typeof window.parent.showIframe === 'function') {
        window.parent.showIframe('reservez-voyage');
        return;
      }
    } catch (err) {}
    window.open('https://paisiblefly.com/reservez-voyage', '_blank');
  }
  document.getElementById('ndCtaMore').onclick = goReserve;

  function pingH() {
    if (window.parent === window) return;
    var h = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
    window.parent.postMessage({ type: 'pf-iframe-height', height: h }, '*');
  }
  pingH();
  window.addEventListener('load', pingH);
})();
</script>
</body>
</html>
