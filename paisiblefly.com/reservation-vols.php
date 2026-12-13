<?php
/**
 * Recherche / réservation de vols — Duffel (iframe : ?from=iframe)
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
require_once __DIR__ . '/includes/PfEspaceUsers.php';

$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');

if (!$pfInIframe && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    require_once __DIR__ . '/includes/PfOpenInShell.php';
    pfOpenInSiteShell('reservation-vols');
}

try {
    $csrf = PfEspaceUsers::csrfToken();
} catch (Throwable $e) {
    if (empty($_SESSION[PfEspaceUsers::SESSION_CSRF])) {
        $_SESSION[PfEspaceUsers::SESSION_CSRF] = bin2hex(random_bytes(16));
    }
    $csrf = (string) $_SESSION[PfEspaceUsers::SESSION_CSRF];
}
$minDate = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Réserver un vol – Paisible Fly</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: Poppins, sans-serif; background: linear-gradient(180deg, #e8eef8, #f4f7fb); color: #0f172a; min-height: 100vh; padding: 24px 16px 48px; }
    .box { max-width: 980px; margin: 0 auto; }
    h1 { color: #0b3d6e; font-size: 1.6rem; margin-bottom: 6px; }
    .lead { color: #64748b; margin-bottom: 20px; font-size: .92rem; }
    .card { background: #fff; border-radius: 18px; padding: 22px; box-shadow: 0 16px 40px rgba(15,23,42,.08); margin-bottom: 18px; }
    .grid { display: grid; grid-template-columns: 1fr 1fr 1fr 110px; gap: 12px; }
    label { display: block; font-size: .78rem; font-weight: 600; color: #334155; margin-bottom: 6px; }
    input, select { width: 100%; border: 1px solid #dbe3ef; border-radius: 12px; padding: 11px 12px; font: inherit; background: #f8fafc; }
    .btn { border: 0; border-radius: 12px; padding: 12px 22px; font: inherit; font-weight: 600; color: #fff; cursor: pointer; background: linear-gradient(135deg, #0b3d6e, #1d4ed8); }
    .btn:disabled { opacity: .6; cursor: wait; }
    .sug { position: relative; }
    .sug ul { list-style: none; position: absolute; left: 0; right: 0; top: 100%; z-index: 5; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; max-height: 220px; overflow: auto; display: none; }
    .sug ul.open { display: block; }
    .sug li { padding: 8px 12px; cursor: pointer; font-size: .85rem; }
    .sug li:hover { background: #eff6ff; }
    .msg { margin-top: 10px; font-size: .85rem; color: #b91c1c; }
    .offer { display: grid; grid-template-columns: 1fr auto; gap: 12px; align-items: center; padding: 14px 0; border-bottom: 1px solid #eef2f7; }
    .offer:last-child { border: 0; }
    .air { font-weight: 600; color: #0b3d6e; }
    .meta { font-size: .82rem; color: #475569; margin-top: 4px; }
    .price { font-size: 1.15rem; font-weight: 700; color: #0b3d6e; text-align: right; }
    .modal { display: none; position: fixed; inset: 0; background: rgba(6,16,28,.45); z-index: 20; align-items: center; justify-content: center; padding: 16px; }
    .modal.on { display: flex; }
    .modal .inner { background: #fff; border-radius: 16px; padding: 22px; width: min(520px, 100%); max-height: 90vh; overflow: auto; }
    @media (max-width: 800px) { .grid { grid-template-columns: 1fr 1fr; } }
  </style>
</head>
<body>
  <div class="box">
    <h1>Réserver un vol</h1>
    <p class="lead">Recherche en direct via Duffel (mode test). Choisissez un aéroport dans la liste (code IATA).</p>
    <form class="card" id="search-form">
      <div class="grid">
        <div class="sug">
          <label for="origin-txt">Ville / aéroport de départ</label>
          <input id="origin-txt" type="text" placeholder="Kinshasa, Paris…" autocomplete="off" required>
          <input type="hidden" id="origin" name="origin">
          <ul id="sug-o"></ul>
        </div>
        <div class="sug">
          <label for="dest-txt">Ville / aéroport d’arrivée</label>
          <input id="dest-txt" type="text" placeholder="Bruxelles, Dubai…" autocomplete="off" required>
          <input type="hidden" id="dest" name="destination">
          <ul id="sug-d"></ul>
        </div>
        <div>
          <label for="date">Date aller</label>
          <input id="date" type="date" min="<?= htmlspecialchars($minDate) ?>" required>
        </div>
        <div>
          <label for="pax">Passagers</label>
          <select id="pax">
            <?php for ($i = 1; $i <= 6; $i++): ?>
              <option value="<?= $i ?>"><?= $i ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div>
          <label for="ret">Retour (optionnel)</label>
          <input id="ret" type="date" min="<?= htmlspecialchars($minDate) ?>">
        </div>
      </div>
      <p style="margin-top:16px"><button class="btn" type="submit" id="btn-search">Rechercher</button></p>
      <p class="msg" id="err"></p>
    </form>
    <div class="card" id="results" hidden>
      <h2 style="font-size:1.05rem;margin-bottom:8px;color:#0b3d6e">Vols disponibles</h2>
      <div id="list"></div>
    </div>
  </div>
  <div class="modal" id="modal">
    <div class="inner">
      <h2 style="margin-bottom:12px;color:#0b3d6e">Passager 1</h2>
      <form id="book-form">
        <input type="hidden" id="offer-id">
        <label>Prénom</label><input id="gn" required style="margin-bottom:8px">
        <label>Nom</label><input id="fn" required style="margin-bottom:8px">
        <label>Date de naissance</label><input id="bd" type="date" required style="margin-bottom:8px">
        <label>Genre</label>
        <select id="gd" style="margin-bottom:8px"><option value="m">Homme</option><option value="f">Femme</option></select>
        <label>E-mail</label><input id="em" type="email" required style="margin-bottom:8px">
        <label>Téléphone (ex. +2438…)</label><input id="ph" required placeholder="+243" style="margin-bottom:12px">
        <button class="btn" type="submit">Confirmer la réservation</button>
        <button class="btn" type="button" id="cancel" style="background:#64748b;margin-left:8px">Annuler</button>
        <p class="msg" id="berr"></p>
      </form>
    </div>
  </div>
  <script>
    (function () {
      var CSRF = <?= json_encode($csrf, JSON_UNESCAPED_UNICODE) ?>;
      function pfH() {
        if (window.parent === window) return;
        var h = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
        window.parent.postMessage({ type: 'pf-iframe-height', height: h }, '*');
      }
      function api(payload) {
        payload.csrf = CSRF;
        return fetch('/api/duffel.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          credentials: 'same-origin', body: JSON.stringify(payload)
        }).then(function (r) { return r.json(); });
      }
      function places(q, ul, hidden, txt) {
        if (q.length < 2) { ul.classList.remove('open'); return; }
        fetch('/api/duffel.php?action=places&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            ul.innerHTML = '';
            (res.places || []).forEach(function (p) {
              var li = document.createElement('li');
              li.textContent = (p.city ? p.city + ' — ' : '') + p.name + ' (' + p.iata + ')';
              li.addEventListener('click', function () {
                hidden.value = p.iata;
                txt.value = (p.city || p.name) + ' (' + p.iata + ')';
                ul.classList.remove('open');
              });
              ul.appendChild(li);
            });
            ul.classList.toggle('open', (res.places || []).length > 0);
            pfH();
          });
      }
      var ot = document.getElementById('origin-txt'), oh = document.getElementById('origin'), ou = document.getElementById('sug-o');
      var dt = document.getElementById('dest-txt'), dh = document.getElementById('dest'), du = document.getElementById('sug-d');
      var t1, t2;
      ot.addEventListener('input', function () { oh.value = ''; clearTimeout(t1); t1 = setTimeout(function () { places(ot.value, ou, oh, ot); }, 280); });
      dt.addEventListener('input', function () { dh.value = ''; clearTimeout(t2); t2 = setTimeout(function () { places(dt.value, du, dh, dt); }, 280); });
      document.getElementById('search-form').addEventListener('submit', function (e) {
        e.preventDefault();
        var err = document.getElementById('err');
        err.textContent = '';
        var origin = oh.value || ot.value.replace(/.*\(([A-Z]{3})\).*/, '$1');
        var dest = dh.value || dt.value.replace(/.*\(([A-Z]{3})\).*/, '$1');
        var btn = document.getElementById('btn-search');
        btn.disabled = true;
        api({
          action: 'search', origin: origin, destination: dest,
          date: document.getElementById('date').value,
          return_date: document.getElementById('ret').value,
          passengers: document.getElementById('pax').value
        }).then(function (res) {
          if (!res.success) { err.textContent = res.message || 'Erreur'; return; }
          var list = document.getElementById('list');
          list.innerHTML = '';
          (res.offers || []).forEach(function (o) {
            var d = document.createElement('div');
            d.className = 'offer';
            var legs = (o.legs || []).map(function (l) {
              return l.from + ' → ' + l.to + ' · ' + (l.depart || '').replace('T', ' ').slice(0, 16)
                + ' · ' + (l.airline || '') + (l.stops ? ' · ' + l.stops + ' escale(s)' : ' · direct');
            }).join('<br>');
            d.innerHTML = '<div><div class="air">' + (o.owner || 'Vol') + '</div><div class="meta">' + legs + '</div></div>'
              + '<div><div class="price">' + o.amount + ' ' + o.currency + '</div>'
              + '<button type="button" class="btn" style="margin-top:8px" data-off="' + o.id + '">Réserver</button></div>';
            list.appendChild(d);
          });
          if (!(res.offers || []).length) list.innerHTML = '<p class="meta">Aucun vol pour ces critères (mode test Duffel : essayez des dates à +2 semaines, ex. LHR → JFK).</p>';
          document.getElementById('results').hidden = false;
          list.querySelectorAll('[data-off]').forEach(function (b) {
            b.addEventListener('click', function () {
              document.getElementById('offer-id').value = b.getAttribute('data-off');
              document.getElementById('modal').classList.add('on');
            });
          });
          pfH();
        }).finally(function () { btn.disabled = false; pfH(); });
      });
      document.getElementById('cancel').addEventListener('click', function () { document.getElementById('modal').classList.remove('on'); });
      document.getElementById('book-form').addEventListener('submit', function (e) {
        e.preventDefault();
        var berr = document.getElementById('berr');
        berr.textContent = '';
        api({
          action: 'book',
          offer_id: document.getElementById('offer-id').value,
          passengers: [{
            given_name: document.getElementById('gn').value,
            family_name: document.getElementById('fn').value,
            born_on: document.getElementById('bd').value,
            gender: document.getElementById('gd').value,
            title: document.getElementById('gd').value === 'f' ? 'ms' : 'mr',
            email: document.getElementById('em').value,
            phone: document.getElementById('ph').value
          }]
        }).then(function (res) {
          if (!res.success) { berr.textContent = res.message || 'Réservation refusée'; return; }
          document.getElementById('modal').classList.remove('on');
          alert('Réservation test OK. Réf. ' + ((res.order && (res.order.booking_reference || res.order.id)) || ''));
        });
      });
      window.addEventListener('load', pfH);
      setTimeout(pfH, 300);
    })();
  </script>
</body>
</html>
