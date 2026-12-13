<?php
/**
 * Visiteurs — mêmes données que admin.php (PfVisitors::adminSnapshot).
 * URL : https://admin.paisiblefly.com/visiteurs.php
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax === 'visitors_list') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $root = pf_sub_site_root();
    $file = $root . '/includes/PfVisitors.php';
    if (!is_file($file)) {
        echo json_encode(array('success' => false, 'message' => 'PfVisitors introuvable sur le site principal.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once $file;
    $q = trim((string) ($_POST['q'] ?? $_GET['q'] ?? ''));
    $limit = (int) ($_POST['limit'] ?? $_GET['limit'] ?? 80);
    if ($limit < 10) {
        $limit = 10;
    }
    if ($limit > 200) {
        $limit = 200;
    }
    try {
        if (!class_exists('PfVisitors', false) || !method_exists('PfVisitors', 'adminSnapshot')) {
            echo json_encode(array('success' => false, 'message' => 'adminSnapshot indisponible.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $ref = new ReflectionMethod('PfVisitors', 'adminSnapshot');
        $n = $ref->getNumberOfParameters();
        if ($n >= 2) {
            $pack = PfVisitors::adminSnapshot($limit, $q);
        } elseif ($n === 1) {
            $pack = PfVisitors::adminSnapshot($limit);
        } else {
            $pack = PfVisitors::adminSnapshot();
        }
        if (!is_array($pack)) {
            $pack = array();
        }
        $pack['success'] = $pack['success'] ?? true;
        echo json_encode($pack, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$pageTitle = 'Visiteurs';
$pageSub = 'Même suivi que admin.php';
$pageNav = 'visiteurs';
require __DIR__ . '/layout/header.php';
?>
<style>
.vis-wrap{max-width:1100px;margin:0 auto;padding:.15rem .1rem 1.5rem}
.vis-hero{background:#fff;border:1px solid #e2e8f0;border-radius:1.1rem;padding:1rem 1.1rem;box-shadow:0 8px 22px rgba(15,40,80,.06);margin-bottom:.85rem}
.vis-hero h2{margin:0 0 .25rem;color:#0b3d6e;font-size:1.05rem;font-weight:900}
.vis-hero p{margin:0;color:#64748b;font-size:.8rem;font-weight:650}
.vis-toolbar{display:flex;flex-wrap:wrap;gap:.45rem;align-items:center;margin-top:.75rem}
.vis-search{flex:1;min-width:12rem;border:1.5px solid #e2e8f0;border-radius:.7rem;padding:.5rem .75rem;font-weight:700}
.vis-btn{border:1px solid #cbd5e1;background:#fff;border-radius:.65rem;padding:.45rem .75rem;font-weight:800;cursor:pointer;font-size:.78rem}
.vis-btn.primary{background:#0b3d6e;border-color:#0b3d6e;color:#fff}
.vis-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.7rem;margin-bottom:.85rem}
.vis-kpi{background:#fff;border:1px solid #e8eef7;border-radius:1rem;padding:.85rem .9rem;box-shadow:0 8px 20px rgba(15,40,80,.06)}
.vis-kpi .lab{font-size:.72rem;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.04em}
.vis-kpi .val{margin-top:.2rem;font-size:1.55rem;font-weight:900;color:#0b3d6e}
.vis-kpi .hint{font-size:.7rem;color:#94a3b8;font-weight:700}
.vis-kpi.is-live .val{color:#059669}
.vis-cols{display:grid;grid-template-columns:1.4fr .9fr;gap:.75rem}
.vis-card{background:#fff;border:1px solid #e8eef7;border-radius:1rem;padding:.85rem;box-shadow:0 8px 20px rgba(15,40,80,.06);min-height:12rem}
.vis-card h3{margin:0 0 .55rem;color:#0b3d6e;font-size:.88rem;font-weight:900}
.vis-list{max-height:28rem;overflow:auto}
.vis-row{display:grid;grid-template-columns:1fr auto;gap:.3rem;padding:.55rem .45rem;border-bottom:1px solid #f1f5f9}
.vis-row strong{display:block;color:#0b3d6e;font-size:.82rem}
.vis-row span{display:block;color:#64748b;font-size:.72rem;font-weight:700}
.vis-bar{display:flex;align-items:center;gap:.45rem;margin:.35rem 0}
.vis-bar i{flex:1;height:.45rem;border-radius:999px;background:#e2e8f0;overflow:hidden}
.vis-bar i em{display:block;height:100%;background:#0ea5e9}
.vis-bar b{min-width:1.6rem;text-align:right;font-size:.72rem;color:#0b3d6e}
.vis-empty,.vis-err{color:#64748b;font-weight:750;padding:.7rem .2rem}
.vis-err{color:#b91c1c}
@media(max-width:900px){.vis-kpis,.vis-cols{grid-template-columns:1fr 1fr}}
@media(max-width:640px){.vis-kpis,.vis-cols{grid-template-columns:1fr}}
</style>
<section class="vis-wrap">
  <div class="vis-hero">
    <h2><i class="fa-solid fa-globe"></i> Visiteurs du site</h2>
    <p>Sessions, pays et pages — même source que admin.php.</p>
    <div class="vis-toolbar">
      <input type="search" class="vis-search" id="vis-search" placeholder="IP, pays, ville, page…" autocomplete="off" />
      <button type="button" class="vis-btn primary" id="vis-refresh"><i class="fa-solid fa-rotate"></i> Actualiser</button>
    </div>
  </div>
  <div class="vis-kpis">
    <div class="vis-kpi is-live"><div class="lab">En ligne</div><div class="val" id="vis-online">0</div><div class="hint">Actifs récemment</div></div>
    <div class="vis-kpi"><div class="lab">Aujourd’hui</div><div class="val" id="vis-today">0</div><div class="hint">Sessions du jour</div></div>
    <div class="vis-kpi"><div class="lab">Temps moyen</div><div class="val" id="vis-avg" style="font-size:1.2rem">—</div><div class="hint">Durée de visite</div></div>
    <div class="vis-kpi"><div class="lab">Total</div><div class="val" id="vis-total">0</div><div class="hint">Sessions enregistrées</div></div>
  </div>
  <div class="vis-cols">
    <div class="vis-card">
      <h3>Sessions</h3>
      <div class="vis-list" id="vis-sessions"></div>
    </div>
    <div>
      <div class="vis-card" style="margin-bottom:.75rem">
        <h3>Répartition pays</h3>
        <div id="vis-countries"></div>
      </div>
      <div class="vis-card">
        <h3>Pages populaires</h3>
        <div id="vis-pages"></div>
      </div>
    </div>
  </div>
</section>
<script>
(function () {
  var busy = false;
  function $(id){ return document.getElementById(id); }
  function esc(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  function num(v){ var n = parseInt(v,10); return isNaN(n)?0:n; }
  async function loadVis() {
    if (busy) return;
    busy = true;
    try {
      var fd = new FormData();
      fd.append('ajax', 'visitors_list');
      fd.append('q', String(($('vis-search') && $('vis-search').value) || ''));
      fd.append('limit', '80');
      var res = await fetch('/visiteurs.php', { method:'POST', body:fd, credentials:'same-origin' });
      var t = await res.text();
      var d = {};
      try { d = JSON.parse(t); } catch(_) {
        var a=t.indexOf('{'), b=t.lastIndexOf('}');
        if (a>=0&&b>a) try { d = JSON.parse(t.slice(a,b+1)); } catch(e){}
      }
      paint(d || {});
    } finally {
      busy = false;
    }
  }
  function pick(d, keys, fb) {
    for (var i=0;i<keys.length;i++) {
      var k = keys[i], cur = d;
      var parts = k.split('.');
      for (var p=0;p<parts.length && cur;p++) cur = cur[parts[p]];
      if (cur != null && cur !== '') return cur;
    }
    return fb;
  }
  function paint(d) {
    if (d.success === false) {
      $('vis-sessions').innerHTML = '<div class="vis-err">'+(esc(d.message)||'Chargement impossible.')+'</div>';
      return;
    }
    var online = num(pick(d, ['online','online_now','kpi.online','counts.online'], 0));
    var today = num(pick(d, ['today','today_sessions','kpi.today','counts.today'], 0));
    var total = num(pick(d, ['total','count','kpi.total','counts.total'], 0));
    var avg = pick(d, ['avg','avg_label','avg_duration','kpi.avg'], '—');
    $('vis-online').textContent = String(online);
    $('vis-today').textContent = String(today);
    $('vis-total').textContent = String(total || (Array.isArray(d.sessions)?d.sessions.length:0));
    $('vis-avg').textContent = (avg === '' || avg == null) ? '—' : String(avg);
    var sessions = d.sessions || d.items || d.visitors || d.list || [];
    if (!Array.isArray(sessions) || !sessions.length) {
      $('vis-sessions').innerHTML = '<div class="vis-empty">Aucune session pour le moment.</div>';
    } else {
      $('vis-sessions').innerHTML = sessions.slice(0,80).map(function(s){
        var who = s.ip || s.visitor_id || s.id || 'Visiteur';
        var geo = [s.city||s.ville, s.country||s.pays].filter(Boolean).join(' · ');
        var page = s.page || s.path || s.url || s.last_page || '';
        var when = s.last_at || s.seen_at || s.updated_at || s.created_at || '';
        return '<div class="vis-row"><div><strong>'+esc(who)+(geo?' · '+esc(geo):'')+'</strong><span>'+esc(page)+'</span></div><span>'+esc(when)+'</span></div>';
      }).join('');
    }
    function bars(boxId, rows, labKey, nKey) {
      var box = $(boxId);
      if (!box) return;
      rows = Array.isArray(rows) ? rows : [];
      if (!rows.length) { box.innerHTML = '<div class="vis-empty">—</div>'; return; }
      var max = 1;
      rows.forEach(function(r){ max = Math.max(max, num(r[nKey] || r.count || r.n || r.hits)); });
      box.innerHTML = rows.slice(0,12).map(function(r){
        var lab = r[labKey] || r.label || r.name || r.page || r.country || r.pays || '—';
        var n = num(r[nKey] || r.count || r.n || r.hits);
        var pct = Math.max(4, Math.round(n * 100 / max));
        return '<div class="vis-bar"><span style="min-width:7rem;font-size:.75rem;font-weight:800;color:#0b3d6e">'+esc(lab)+'</span><i><em style="width:'+pct+'%"></em></i><b>'+n+'</b></div>';
      }).join('');
    }
    bars('vis-countries', d.countries || d.by_country || d.pays || [], 'country', 'count');
    bars('vis-pages', d.pages || d.top_pages || d.popular_pages || [], 'page', 'count');
  }
  if ($('vis-refresh')) $('vis-refresh').addEventListener('click', loadVis);
  var t = null;
  if ($('vis-search')) $('vis-search').addEventListener('input', function(){
    clearTimeout(t);
    t = setTimeout(loadVis, 400);
  });
  loadVis();
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
