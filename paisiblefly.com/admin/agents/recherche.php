<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
pf_sub_require_login();

function pf_agent_search_find(string $code): ?array
{
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $code)) {
        return null;
    }
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $path = $dir . '/' . $code . '.json';
    $row = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    if (!is_array($row) || empty($row['agent_valide'])) {
        return null;
    }
    $st = strtolower(trim((string) ($row['status'] ?? '')));
    if (in_array($st, array('rejete', 'rejeté', 'refuse', 'refusé', 'rejected', 'non_retenu', 'non-retenu'), true)) {
        return null;
    }
    $prefix = substr($code, 0, 2);
    if ($prefix === 'AT') {
        $known = array('lukunga' => true, 'mont-amba' => true, 'tshangu' => true, 'funa' => true);
        $blocs = is_array($row['agent_blocs'] ?? null) ? $row['agent_blocs'] : array();
        $placed = false;
        foreach ($blocs as $bloc) {
            if (isset($known[(string) $bloc])) {
                $placed = true;
                break;
            }
        }
        if (!$placed) {
            return null;
        }
        return array('kind' => 'at', 'url' => '/agents/terrain.php?dossier=' . rawurlencode($code));
    }
    if (strtoupper((string) ($row['agent_kind'] ?? '')) !== 'AB') {
        return null;
    }
    return array('kind' => 'ab', 'url' => '/agents/bureau.php?dossier=' . rawurlencode($code));
}

if ((string) ($_POST['ajax'] ?? '') === 'lookup') {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $found = pf_agent_search_find($code);
    if ($found === null) {
        $where = (strpos($code, 'AB-') === 0) ? 'Agent AB' : 'Agent AT';
        echo json_encode(array(
            'success' => false,
            'message' => 'Ce code n’existe pas dans ' . $where . '.',
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(array('success' => true, 'url' => $found['url'], 'kind' => $found['kind']), JSON_UNESCAPED_UNICODE);
    exit;
}

$pageTitle = 'Agents';
$pageNav = 'agents';
$pageAgentKind = 'search';
$pageSub = 'Recherche d’un agent';
require dirname(__DIR__) . '/layout/header.php';
$loaderFile = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/pf-loader.php';
if (is_file($loaderFile)) {
    require_once $loaderFile;
}
?>
<style>
.ag-search-page{position:relative;min-height:calc(100vh - 92px);margin:-.2rem -1rem -1.5rem;border-radius:0;overflow:hidden;display:flex;align-items:center;justify-content:center;padding:1.5rem 1rem 2rem}
.ag-search-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0}
.ag-search-shade{position:absolute;inset:0;z-index:1;background:linear-gradient(160deg,rgba(7,18,48,.55),rgba(11,61,110,.38))}
.ag-search-card{position:relative;z-index:2;width:min(34rem,100%);background:rgba(255,255,255,.94);border:1px solid rgba(255,255,255,.7);border-radius:1.25rem;padding:1.25rem 1.15rem 1.1rem;box-shadow:0 22px 50px rgba(15,23,42,.28)}
.ag-search-card h2{margin:0 0 .35rem;color:#0b3d6e;font-size:1.15rem}
.ag-search-card p{margin:0 0 .9rem;color:#334155;font-size:.86rem;line-height:1.45}
.ag-search-row{display:flex;gap:.5rem;flex-wrap:wrap}
.ag-search-row input{flex:1 1 12rem;border:1px solid #cbd5e1;border-radius:.75rem;padding:.7rem .8rem;font:inherit;font-size:1rem;font-weight:800;letter-spacing:.04em;color:#0b3d6e;background:#f8fafc}
.ag-search-row input:focus{outline:none;border-color:#f57c00;background:#fff}
.ag-search-row button{border:0;border-radius:.75rem;padding:.7rem 1rem;font:inherit;font-weight:800;color:#fff;background:linear-gradient(135deg,#f57c00,#e65100);cursor:pointer}
.ag-search-err{display:none;margin:.65rem 0 0;color:#b91c1c;font-size:.8rem;font-weight:700}
.ag-search-err.is-on{display:block}
.ag-found{display:none;margin-top:.9rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:.85rem;padding:.75rem .85rem}
.ag-found.is-on{display:block}
.ag-found strong{color:#0b3d6e;letter-spacing:.04em}
#pf-load.pf-ld-overlay{display:none}
#pf-load.pf-ld-overlay.is-on{display:flex}
</style>
<section class="ag-search-page">
  <video class="ag-search-video" autoplay muted loop playsinline preload="auto" aria-hidden="true">
    <source src="https://paisiblefly.com/univer-4" type="video/mp4">
    <source src="https://paisiblefly.com/univer-4.mp4" type="video/mp4">
  </video>
  <div class="ag-search-shade"></div>
  <form class="ag-search-card" id="ag-search-form" autocomplete="off">
    <h2>Recherche agent</h2>
    <p>Saisissez un code <strong>AT-XXX-XXX</strong> ou <strong>AB-XXX-XXX</strong>.</p>
    <div class="ag-search-row">
      <input type="text" id="ag-search-code" maxlength="11" placeholder="AT-000-000" inputmode="text">
      <button type="submit">Rechercher</button>
    </div>
    <p class="ag-search-err" id="ag-search-err">Le code doit être AT-XXX-XXX ou AB-XXX-XXX.</p>
    <div class="ag-found" id="ag-found">
      <strong id="ag-found-code"></strong>
    </div>
  </form>
</section>
<?php
if (function_exists('pf_loader_css')) {
    echo '<style>' . pf_loader_css() . '</style>';
}
if (function_exists('pf_loader_markup')) {
    echo pf_loader_markup(array('id' => 'pf-load', 'text' => 'Chargement…'));
}
?>
<script>
(function () {
  var form = document.getElementById('ag-search-form');
  var input = document.getElementById('ag-search-code');
  var err = document.getElementById('ag-search-err');
  var found = document.getElementById('ag-found');
  var foundCode = document.getElementById('ag-found-code');
  var load = document.getElementById('pf-load');
  function formatCode(raw) {
    var v = String(raw || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    var lead = '';
    if (v.indexOf('AT') === 0) lead = 'AT';
    else if (v.indexOf('AB') === 0) lead = 'AB';
    else if (v.charAt(0) === 'A') lead = 'A';
    if (!lead) return '';
    var rest = v.slice(lead.length).replace(/\D/g, '').slice(0, 6);
    if (lead === 'A') return 'A';
    var out = lead;
    if (rest.length) out += '-' + rest.slice(0, 3);
    if (rest.length > 3) out += '-' + rest.slice(3);
    return out;
  }
  if (input) {
    input.addEventListener('input', function () { input.value = formatCode(input.value); });
  }
  if (!form) return;
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var code = formatCode(input ? input.value : '');
    if (input) input.value = code;
    var ok = /^(AT|AB)-\d{3}-\d{3}$/.test(code);
    if (err) {
      err.textContent = 'Le code doit être AT-XXX-XXX ou AB-XXX-XXX.';
      err.classList.toggle('is-on', !ok);
    }
    if (found) found.classList.remove('is-on');
    if (!ok) return;
    if (load) load.classList.add('is-on');
    var fd = new FormData();
    fd.append('ajax', 'lookup');
    fd.append('code', code);
    var wait = new Promise(function (resolve) { window.setTimeout(resolve, 3000); });
    var ask = fetch('/agents/recherche.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .catch(function () { return { success: false, message: 'Recherche impossible.' }; });
    Promise.all([ask, wait]).then(function (pair) {
      var j = pair[0] || {};
      if (!j.success || !j.url) {
        if (load) load.classList.remove('is-on');
        if (err) {
          err.textContent = j.message || 'Ce code n’existe pas.';
          err.classList.add('is-on');
        }
        return;
      }
      window.location.href = j.url;
    });
  });
})();
</script>
<?php require dirname(__DIR__) . '/layout/footer.php'; ?>
