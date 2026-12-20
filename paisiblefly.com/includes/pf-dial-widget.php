<?php
/**
 * Liste d’indicatifs : drapeau + code, numéro national strict.
 * RDC par défaut : 9 chiffres, sans 0 et sans +243. Exemple 996372328.
 */
declare(strict_types=1);

function pf_dial_countries(): array
{
    $lib = __DIR__ . '/PfDialCodes.php';
    if (!is_file($lib)) {
        return array(array('iso' => 'CD', 'dial' => '+243', 'name' => 'RD Congo', 'min' => 9, 'max' => 9, 'drop0' => true));
    }
    require_once $lib;
    $out = array();
    foreach (PfDialCodes::all() as $c) {
        if (!is_array($c)) {
            continue;
        }
        $n = PfDialCodes::national((string) ($c['iso'] ?? ''));
        $c['min'] = $n['min'];
        $c['max'] = $n['max'];
        $c['drop0'] = $n['drop0'];
        $out[] = $c;
    }
    return $out;
}

function pf_dial_normalize(array $post, string $field): string
{
    $lib = __DIR__ . '/PfDialCodes.php';
    if (!is_file($lib)) {
        throw new RuntimeException('Choisissez l’indicatif du pays dans la liste.');
    }
    require_once $lib;
    $raw = trim((string) ($post[$field] ?? ''));
    $dial = trim((string) ($post['dial'] ?? '+243'));
    $iso = strtoupper(trim((string) ($post['dial_iso'] ?? 'CD')));
    return PfDialCodes::phone($raw, $dial !== '' ? $dial : '+243', $iso !== '' ? $iso : 'CD');
}

function pf_dial_css(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    echo <<<'CSS'
<style>
.pf-dial-row{display:flex;gap:8px;align-items:stretch}
.pf-dial{position:relative;flex:0 0 auto}
.pf-dial-btn{display:inline-flex;align-items:center;gap:6px;height:48px;min-width:0;padding:0 8px;border:1.5px solid #d7dee8;border-radius:10px;background:#fff;color:#0b3d6e;font-family:inherit;font-size:14px;font-weight:500;line-height:1;letter-spacing:0;cursor:pointer}
.pf-dial-code{font-size:14px;font-weight:500;line-height:1;letter-spacing:0}
.pf-dial-btn img{width:16px;height:11px;object-fit:cover;border-radius:2px;display:block}
.pf-dial-btn:disabled{cursor:default;opacity:.85}
.pf-dial-row input.pf-dial-num{flex:1;min-width:0;width:auto}
.pf-dial-pop{position:fixed;z-index:200;width:min(320px,calc(100vw - 16px));background:#fff;border:1px solid #d7dee8;border-radius:14px;box-shadow:0 16px 40px rgba(8,16,48,.18);padding:8px}
.pf-dial-pop[hidden]{display:none !important}
.pf-dial-pop input{width:100% !important;height:42px !important;margin:0 0 8px;border-radius:10px;box-sizing:border-box}
.pf-dial-list{max-height:240px;overflow:auto}
.pf-dial-item{width:100%;display:flex;align-items:center;gap:8px;padding:8px 10px;border:0;background:transparent;font:inherit;font-weight:700;color:#0b3d6e;cursor:pointer;border-radius:10px;text-align:left}
.pf-dial-item:hover,.pf-dial-item.is-on{background:#f1f5ff}
.pf-dial-item img{width:22px;height:15px;object-fit:cover;border-radius:2px}
.pf-dial-item span{margin-left:auto;color:#64748b;font-weight:800}
.pf-dial-note{margin:6px 0 0;color:#64748b;font-size:.78rem;font-weight:650;line-height:1.4}
.pf-dial-note.is-bad{color:#b91c1c}
.pf-dial-num.is-bad{border-color:#f87171 !important}
</style>
CSS;
}

function pf_dial_field(string $name, string $id, array $opt = array()): void
{
    $value = (string) ($opt['value'] ?? '');
    $required = !empty($opt['required']);
    $readonly = !empty($opt['readonly']);
    $extra = trim((string) ($opt['class'] ?? ''));
    $class = trim('pf-dial-num ' . $extra);
    echo '<div class="pf-dial-row" data-pf-dial>';
    echo '<div class="pf-dial">';
    echo '<button type="button" class="pf-dial-btn" aria-haspopup="listbox" aria-expanded="false"' . ($readonly ? ' disabled' : '') . '>';
    echo '<img src="https://flagcdn.com/w40/cd.png" width="22" height="15" alt="RD Congo">';
    echo '<span class="pf-dial-code">+243</span>';
    echo '</button>';
    echo '<div class="pf-dial-pop" hidden>';
    echo '<input type="search" placeholder="Pays ou indicatif" autocomplete="off" aria-label="Rechercher un pays">';
    echo '<div class="pf-dial-list" role="listbox"></div>';
    echo '</div></div>';
    echo '<input type="tel" class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"';
    echo ' id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '"';
    echo ' name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"';
    echo ' inputmode="numeric" autocomplete="tel-national" maxlength="18" placeholder="996372328"';
    if ($value !== '') {
        echo ' value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
    }
    if ($required) {
        echo ' required';
    }
    if ($readonly) {
        echo ' readonly';
    }
    echo '>';
    echo '<input type="hidden" name="dial" value="+243">';
    echo '<input type="hidden" name="dial_iso" value="CD">';
    echo '</div>';
    echo '<p class="pf-dial-note">RD Congo : 9 chiffres, sans le 0 et sans +243. Exemple : 996372328.</p>';
}

function pf_dial_script(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $json = json_encode(pf_dial_countries(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    if ($json === false) {
        $json = '[]';
    }
    echo '<script>window.PF_DIALS=' . $json . ';</script>';
    echo <<<'JS'
<script>
(function () {
  if (window.pfDialReady) return;
  window.pfDialReady = true;
  var dials = Array.isArray(window.PF_DIALS) && window.PF_DIALS.length ? window.PF_DIALS : [{ iso: "CD", dial: "+243", name: "RD Congo", min: 9, max: 9, drop0: true }];
  var widgets = [];
  function flagUrl(iso) {
    return "https://flagcdn.com/w40/" + String(iso || "cd").toLowerCase() + ".png";
  }
  function mount(row) {
    var btn = row.querySelector(".pf-dial-btn");
    var pop = row.querySelector(".pf-dial-pop");
    var list = row.querySelector(".pf-dial-list");
    var search = row.querySelector('input[type="search"]');
    var tel = row.querySelector(".pf-dial-num");
    var note = row.nextElementSibling && row.nextElementSibling.classList.contains("pf-dial-note") ? row.nextElementSibling : null;
    var hid = row.querySelector('input[name="dial"]');
    var isoEl = row.querySelector('input[name="dial_iso"]');
    if (!btn || !pop || !tel) return;
    var current = dials[0];
    dials.forEach(function (c) { if (c.iso === "CD") current = c; });
    function noteFor(c, bad) {
      if (!note) return;
      var n = c.min === c.max ? (c.min + " chiffres") : (c.min + " à " + c.max + " chiffres");
      var zero = c.drop0 ? ("sans le 0 et sans " + c.dial) : ("sans " + c.dial);
      var sample = c.iso === "CD" ? " Exemple : 996372328." : "";
      note.textContent = c.name + " : " + n + ", " + zero + "." + sample;
      note.classList.toggle("is-bad", !!bad);
    }
    function cleanTel() {
      var v = String(tel.value || "").replace(/\D/g, "");
      var dialDigits = String(current.dial || "").replace(/\D/g, "");
      if (current.drop0) v = v.replace(/^0+/, "");
      if (dialDigits && v.indexOf(dialDigits) === 0) {
        var rest = v.slice(dialDigits.length);
        if (current.drop0) rest = rest.replace(/^0+/, "");
        if (rest.length >= current.min) v = rest;
      }
      if (v.length > current.max) v = v.slice(0, current.max);
      if (tel.value !== v) tel.value = v;
    }
    function apply(c) {
      current = c;
      var img = btn.querySelector("img");
      if (img) { img.src = flagUrl(c.iso); img.alt = c.name; }
      var code = btn.querySelector(".pf-dial-code");
      if (code) code.textContent = c.dial;
      if (hid) hid.value = c.dial;
      if (isoEl) isoEl.value = c.iso;
      tel.placeholder = c.iso === "CD" ? "996372328" : "";
      cleanTel();
      noteFor(c, false);
      tel.classList.remove("is-bad");
    }
    function ok(strict) {
      cleanTel();
      var len = String(tel.value || "").length;
      var good = len >= current.min && len <= current.max;
      var show = !good && (strict || len > 0);
      tel.classList.toggle("is-bad", show);
      noteFor(current, show);
      return good;
    }
    function render(q) {
      q = String(q || "").trim().toLowerCase();
      list.innerHTML = "";
      dials.forEach(function (c) {
        var blob = (c.name + " " + c.dial + " " + c.iso).toLowerCase();
        if (q && blob.indexOf(q) === -1) return;
        var b = document.createElement("button");
        b.type = "button";
        b.className = "pf-dial-item" + (c.iso === current.iso ? " is-on" : "");
        b.setAttribute("role", "option");
        var img = document.createElement("img");
        img.alt = "";
        img.src = flagUrl(c.iso);
        var name = document.createElement("b");
        name.textContent = c.name;
        var dial = document.createElement("span");
        dial.textContent = c.dial;
        b.appendChild(img);
        b.appendChild(name);
        b.appendChild(dial);
        b.addEventListener("click", function () { apply(c); close(); });
        list.appendChild(b);
      });
    }
    function place() {
      var r = btn.getBoundingClientRect();
      var width = Math.min(320, window.innerWidth - 16);
      pop.style.width = width + "px";
      pop.style.left = Math.max(8, Math.min(r.left, window.innerWidth - width - 8)) + "px";
      var top = r.bottom + 6;
      if (top + 280 > window.innerHeight) top = Math.max(8, r.top - 286);
      pop.style.top = top + "px";
    }
    function open() {
      if (pop.parentElement !== document.body) document.body.appendChild(pop);
      pop.hidden = false;
      btn.setAttribute("aria-expanded", "true");
      render(search ? search.value : "");
      place();
      if (search) search.focus();
    }
    function close() {
      pop.hidden = true;
      btn.setAttribute("aria-expanded", "false");
    }
    btn.addEventListener("click", function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (btn.disabled) return;
      if (pop.hidden) open(); else close();
    });
    if (search) {
      search.addEventListener("input", function () { render(search.value); });
      search.addEventListener("keydown", function (e) { if (e.key === "Enter") e.preventDefault(); });
    }
    tel.addEventListener("input", function () {
      if (tel.readOnly) return;
      cleanTel();
      if (!tel.value) { tel.classList.remove("is-bad"); noteFor(current, false); return; }
      ok(false);
    });
    document.addEventListener("click", function (e) {
      if (!pop.hidden && !pop.contains(e.target) && !btn.contains(e.target)) close();
    });
    window.addEventListener("resize", function () { if (!pop.hidden) place(); });
    apply(current);
    widgets.push({ ok: ok, tel: tel });
  }
  function boot() {
    document.querySelectorAll("[data-pf-dial]").forEach(mount);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();
  window.pfDialOk = function (strict) {
    if (!widgets.length) boot();
    var good = true;
    widgets.forEach(function (w) { if (!w.ok(!!strict)) good = false; });
    return good;
  };
})();
</script>
JS;
}
