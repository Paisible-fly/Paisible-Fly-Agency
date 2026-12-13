<?php
/**
 * Paramètres → Réglage — Apparence, notifications, sonneries (comme admin.php).
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$root = pf_sub_site_root();

function pf_reg_path($root)
{
    return rtrim((string) $root, '/\\') . '/generated/admin-profile.json';
}
function pf_reg_read($root)
{
    $file = array();
    $path = pf_reg_path($root);
    if (is_file($path)) {
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw)) {
            $file = $raw;
        }
    }
    $vol = isset($file['sound_volume']) ? (int) $file['sound_volume'] : 80;
    if ($vol < 0) {
        $vol = 0;
    }
    if ($vol > 100) {
        $vol = 100;
    }
    return array(
        'compact' => !empty($file['compact']),
        'sound' => array_key_exists('sound', $file) ? !empty($file['sound']) : true,
        'ringtone_call' => trim((string) ($file['ringtone_call'] ?? $file['ringtone_id'] ?? 'opening')),
        'ringtone_msg' => trim((string) ($file['ringtone_msg'] ?? 'tritone')),
        'sound_volume' => $vol,
    );
}
function pf_reg_write($root, array $pack)
{
    $path = pf_reg_path($root);
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $cur = array();
    if (is_file($path)) {
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw)) {
            $cur = $raw;
        }
    }
    $next = array_merge($cur, $pack);
    $next['updated_at'] = date('c');
    @file_put_contents($path, json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    return $next;
}

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax !== '') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    try {
        if ($ajax === 'reglage_save') {
            $vol = (int) ($_POST['sound_volume'] ?? 80);
            if ($vol < 0) {
                $vol = 0;
            }
            if ($vol > 100) {
                $vol = 100;
            }
            pf_reg_write($root, array(
                'compact' => !empty($_POST['compact']),
                'sound' => !empty($_POST['sound']),
                'ringtone_call' => preg_replace('/[^a-z0-9_\-]/i', '', (string) ($_POST['ringtone_call'] ?? 'opening')) ?: 'opening',
                'ringtone_msg' => preg_replace('/[^a-z0-9_\-]/i', '', (string) ($_POST['ringtone_msg'] ?? 'tritone')) ?: 'tritone',
                'sound_volume' => $vol,
            ));
            echo json_encode(array('success' => true, 'message' => 'Paramètres enregistrés.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Action inconnue.'), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$pref = pf_reg_read($root);
$pageTitle = 'Réglage';
$pageSub = 'Sonnerie et mode sombre';
$pageNav = 'set';
$pageSetTab = 'reglage';
require __DIR__ . '/layout/header.php';
?>
<style>
.set-wrap{max-width:920px;margin:0 auto;padding:.15rem .1rem 1.5rem;display:flex;flex-direction:column;gap:.85rem}
.settings-card{background:#fff;border:1px solid #e8eef7;border-radius:1.15rem;padding:1.05rem 1.15rem 1.1rem;box-shadow:0 10px 24px rgba(15,40,80,.06)}
.settings-card h3{margin:0 0 .35rem;color:#0b3d6e;font-size:.98rem;font-weight:900}
.settings-card h3 i{margin-right:.35rem;color:#2563eb}
.settings-card .hint{margin:0 0 .75rem;color:#64748b;font-size:.8rem;font-weight:650;line-height:1.45}
.settings-switch{display:flex;align-items:center;justify-content:space-between;gap:.8rem;padding:.15rem 0}
.sw-text{min-width:0}
.sw-text strong{display:block;color:#0b3d6e;font-size:.88rem;font-weight:850}
.sw-text span{display:block;color:#64748b;font-size:.76rem;font-weight:650;margin-top:.12rem;line-height:1.4}
.settings-switch input[type=checkbox]{width:1.15rem;height:1.15rem;accent-color:#0b3d6e;flex:0 0 1.15rem;cursor:pointer}
.settings-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.55rem;margin-top:.55rem;padding-top:.7rem;border-top:1px solid #f1f5f9}
.btn-save{display:inline-flex;align-items:center;gap:.45rem;border:0;background:#0b3d6e;color:#fff;border-radius:999px;padding:.55rem 1.05rem;font-weight:850;font-size:.84rem;cursor:pointer}
.btn-reset{display:inline-flex;align-items:center;border:1.5px solid #cbd5e1;background:#fff;color:#0b3d6e;border-radius:999px;padding:.5rem 1rem;font-weight:850;font-size:.84rem;cursor:pointer}
.pf-sound-field{margin-top:.85rem}
.pf-sound-field label{display:block;font-size:.8rem;font-weight:850;color:#0b3d6e;margin-bottom:.35rem}
.pf-sound-row{display:flex;align-items:center;gap:.55rem}
.pf-sound-row select{flex:1;min-width:0;border:1.5px solid #e2e8f0;border-radius:.75rem;padding:.62rem .8rem;font-weight:750;color:#0b3d6e;background:#fff}
.rt-preview{flex:0 0 auto;display:inline-flex;align-items:center;gap:.4rem;border:0;background:#0b3d6e;color:#fff;border-radius:999px;padding:.5rem .95rem;font-weight:850;font-size:.8rem;cursor:pointer;white-space:nowrap}
.pf-vol-val{font-weight:800;color:#0b3d6e}
.pf-vol-row{display:flex;align-items:center;gap:.55rem}
.pf-vol-row i{color:#0b3d6e}
.pf-vol-row input[type=range]{flex:1;accent-color:#0b3d6e;height:.35rem;cursor:pointer}
.settings-status{margin:.55rem 0 0;min-height:1rem;font-size:.78rem;font-weight:750;color:#0b3d6e}
body.pf-compact .settings-card{padding:.7rem .9rem}
body.pf-compact .set-wrap{gap:.5rem}
@media(max-width:640px){.pf-sound-row{flex-direction:column;align-items:stretch}.rt-preview{justify-content:center}}
</style>
<div class="set-wrap">
  <div class="settings-card">
    <h3>Apparence</h3>
    <p class="hint">Réduit les espacements des cartes et du hub.</p>
    <label class="settings-switch">
      <span class="sw-text">
        <strong>Interface compacte</strong>
        <span>Réduit les espacements des cartes et du hub.</span>
      </span>
      <input type="checkbox" id="settings-compact"<?= !empty($pref['compact']) ? ' checked' : '' ?> />
    </label>
  </div>

  <div class="settings-card">
    <h3>Notifications</h3>
    <label class="settings-switch">
      <span class="sw-text">
        <strong>Sons activés (TTS, appels, alertes)</strong>
        <span>Activés automatiquement à la connexion. Les navigateurs peuvent exiger un premier clic sur la page.</span>
      </span>
      <input type="checkbox" id="settings-sound"<?= !empty($pref['sound']) ? ' checked' : '' ?> />
    </label>
    <div class="settings-actions">
      <button type="button" class="btn-save" id="settings-sound-test">
        <i class="fa-solid fa-volume-high"></i> Tester le son
      </button>
    </div>
  </div>

  <div class="settings-card">
    <h3><i class="fa-solid fa-bell"></i> Sonneries &amp; volume</h3>
    <p class="hint">Choisissez une sonnerie pour les appels et une pour les messages. Sur un nouveau message : sonnerie d’abord, puis voix (Siri).</p>

    <div class="pf-sound-field">
      <label for="settings-ringtone-call">Sonnerie d’appel</label>
      <div class="pf-sound-row">
        <select id="settings-ringtone-call" aria-label="Sonnerie d’appel"></select>
        <button type="button" class="rt-preview" id="settings-ringtone-call-preview"><i class="fa-solid fa-play"></i> Écouter</button>
      </div>
    </div>

    <div class="pf-sound-field">
      <label for="settings-ringtone-msg">Sonnerie de message</label>
      <div class="pf-sound-row">
        <select id="settings-ringtone-msg" aria-label="Sonnerie de message"></select>
        <button type="button" class="rt-preview" id="settings-ringtone-msg-preview"><i class="fa-solid fa-play"></i> Écouter</button>
      </div>
    </div>

    <div class="pf-sound-field">
      <label for="settings-sound-volume">Volume des sons <span id="settings-sound-volume-val" class="pf-vol-val"><?= (int) $pref['sound_volume'] ?>%</span></label>
      <div class="pf-vol-row">
        <i class="fa-solid fa-volume-low" aria-hidden="true"></i>
        <input type="range" id="settings-sound-volume" min="0" max="100" step="5" value="<?= (int) $pref['sound_volume'] ?>" aria-valuemin="0" aria-valuemax="100" />
        <i class="fa-solid fa-volume-high" aria-hidden="true"></i>
      </div>
    </div>

    <div class="settings-actions" style="margin-top:1rem;border-top:0;padding-top:0">
      <button type="button" class="btn-save" id="settings-save">
        <i class="fa-solid fa-floppy-disk"></i> Enregistrer les paramètres
      </button>
      <button type="button" class="btn-reset" id="settings-reset">Réinitialiser</button>
    </div>
    <p class="settings-status" id="settings-status" aria-live="polite"></p>
  </div>
</div>
<script>
(function () {
  var BOOT = <?= json_encode($pref, JSON_UNESCAPED_UNICODE) ?>;
  var CALLS = [
    {id:'opening', name:'Ouverture'},
    {id:'classic', name:'Classique'},
    {id:'radar', name:'Radar'},
    {id:'apex', name:'Apex'},
    {id:'beacon', name:'Beacon'},
    {id:'circuit', name:'Circuit'},
    {id:'cosmic', name:'Cosmic'},
    {id:'night', name:'Night Owl'},
    {id:'marimba', name:'Marimba'}
  ];
  var MSGS = [
    {id:'tritone', name:'Tri-tone'},
    {id:'note', name:'Note'},
    {id:'glass', name:'Glass'},
    {id:'bell', name:'Cloche'},
    {id:'pop', name:'Pop'},
    {id:'chime', name:'Carillon'},
    {id:'aurora', name:'Aurora'}
  ];
  var PAT = {
    opening:[[880,.18],[988,.18],[1174,.28]],
    classic:[[523,.2],[659,.2],[784,.35]],
    radar:[[740,.12],[740,.12],[740,.12],[740,.22]],
    apex:[[392,.16],[523,.16],[659,.28]],
    beacon:[[880,.08],[0,.12],[880,.08],[0,.12],[1320,.22]],
    circuit:[[600,.1],[800,.1],[1000,.1],[1200,.22]],
    cosmic:[[440,.22],[554,.22],[659,.3]],
    night:[[330,.25],[392,.25],[494,.4]],
    marimba:[[523,.14],[659,.14],[784,.14],[1046,.28]],
    tritone:[[880,.12],[1108,.12],[1318,.18]],
    note:[[988,.22]],
    glass:[[1760,.08],[1396,.16]],
    bell:[[784,.12],[1046,.28]],
    pop:[[600,.06],[400,.1]],
    chime:[[1046,.1],[1318,.1],[1568,.18]],
    aurora:[[659,.14],[784,.14],[987,.22]]
  };
  function $(id) { return document.getElementById(id); }
  function lsGet(k, d) { try { var v = localStorage.getItem(k); return v == null ? d : v; } catch (_) { return d; } }
  function lsSet(k, v) { try { localStorage.setItem(k, v); } catch (_) {} }
  function fill(sel, list, cur) {
    if (!sel) return;
    sel.innerHTML = list.map(function (t) {
      return '<option value="'+t.id+'">'+t.name+'</option>';
    }).join('');
    var ok = list.some(function (t) { return t.id === cur; });
    sel.value = ok ? cur : list[0].id;
  }
  var compact = $('settings-compact');
  var sound = $('settings-sound');
  var callSel = $('settings-ringtone-call');
  var msgSel = $('settings-ringtone-msg');
  var vol = $('settings-sound-volume');
  var volVal = $('settings-sound-volume-val');
  var status = $('settings-status');
  var compactOn = lsGet('pf_admin_compact', BOOT.compact ? '1' : '0') === '1';
  var soundOn = lsGet('pf_admin_sound', BOOT.sound ? '1' : '0') !== '0';
  var callId = lsGet('pf_admin_ringtone_call', BOOT.ringtone_call || 'opening');
  var msgId = lsGet('pf_admin_ringtone_msg', BOOT.ringtone_msg || 'tritone');
  var volume = parseInt(lsGet('pf_admin_sound_volume', String(BOOT.sound_volume || 80)), 10);
  if (isNaN(volume)) volume = 80;
  compact.checked = compactOn;
  sound.checked = soundOn;
  vol.value = String(volume);
  volVal.textContent = volume + '%';
  fill(callSel, CALLS, callId);
  fill(msgSel, MSGS, msgId);
  function applyCompact() {
    document.body.classList.toggle('pf-compact', compact.checked);
  }
  applyCompact();
  compact.addEventListener('change', function () {
    lsSet('pf_admin_compact', compact.checked ? '1' : '0');
    applyCompact();
  });
  sound.addEventListener('change', function () {
    lsSet('pf_admin_sound', sound.checked ? '1' : '0');
  });
  vol.addEventListener('input', function () {
    volVal.textContent = vol.value + '%';
  });
  var audioCtx = null;
  function ctx() {
    var C = window.AudioContext || window.webkitAudioContext;
    if (!C) return null;
    if (!audioCtx) audioCtx = new C();
    if (audioCtx.state === 'suspended') audioCtx.resume();
    return audioCtx;
  }
  function playId(id) {
    var c = ctx();
    if (!c) return;
    var notes = PAT[id] || PAT.opening;
    var gainMaster = Math.max(0, Math.min(1, (parseInt(vol.value, 10) || 0) / 100)) * 0.22;
    if (!sound.checked) gainMaster *= 0.15;
    var t = c.currentTime;
    notes.forEach(function (n) {
      var f = n[0], d = n[1];
      if (!f) { t += d; return; }
      var o = c.createOscillator();
      var g = c.createGain();
      o.type = 'sine';
      o.frequency.value = f;
      g.gain.setValueAtTime(0.0001, t);
      g.gain.exponentialRampToValueAtTime(Math.max(0.001, gainMaster), t + 0.02);
      g.gain.exponentialRampToValueAtTime(0.0001, t + d);
      o.connect(g); g.connect(c.destination);
      o.start(t); o.stop(t + d + 0.02);
      t += d + 0.04;
    });
  }
  $('settings-sound-test').addEventListener('click', function () { playId(msgSel.value || 'tritone'); });
  $('settings-ringtone-call-preview').addEventListener('click', function () { playId(callSel.value); });
  $('settings-ringtone-msg-preview').addEventListener('click', function () { playId(msgSel.value); });
  function persistLocal() {
    lsSet('pf_admin_compact', compact.checked ? '1' : '0');
    lsSet('pf_admin_sound', sound.checked ? '1' : '0');
    lsSet('pf_admin_ringtone_call', callSel.value);
    lsSet('pf_admin_ringtone_msg', msgSel.value);
    lsSet('pf_admin_sound_volume', vol.value);
  }
  function post(extra) {
    var fd = new FormData();
    fd.append('ajax', 'reglage_save');
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
    return fetch('reglage.php', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); });
  }
  function pack() {
    return {
      compact: compact.checked ? '1' : '',
      sound: sound.checked ? '1' : '',
      ringtone_call: callSel.value,
      ringtone_msg: msgSel.value,
      sound_volume: vol.value
    };
  }
  $('settings-save').addEventListener('click', function () {
    persistLocal();
    applyCompact();
    status.textContent = 'Enregistrement…';
    post(pack()).then(function (j) {
      status.textContent = (j && j.message) ? j.message : (j && j.success ? 'Paramètres enregistrés.' : 'Impossible d’enregistrer.');
      status.style.color = (j && j.success) ? '#15803d' : '#b91c1c';
    }).catch(function () {
      status.textContent = 'Préférences mémorisées sur cet appareil.';
      status.style.color = '#0b3d6e';
    });
  });
  $('settings-reset').addEventListener('click', function () {
    compact.checked = false;
    sound.checked = true;
    callSel.value = 'opening';
    msgSel.value = 'tritone';
    vol.value = '80';
    volVal.textContent = '80%';
    persistLocal();
    applyCompact();
    status.textContent = 'Valeurs d’origine. Cliquez sur Enregistrer pour confirmer.';
    status.style.color = '#0b3d6e';
  });
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
