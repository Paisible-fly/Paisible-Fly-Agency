<?php
/**
 * Paramètres → Templates — liste, création et suivi des modèles WhatsApp Cloud API.
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$pageTitle = 'Templates';
$pageSub = 'Modèles WhatsApp Business';
$pageNav = 'set';
$pageSetTab = 'templates';

pf_sub_require('includes/MetaTemplateManager.php');

if (empty($_SESSION['pf_csrf']) && class_exists('PfAdminSecurity', false)) {
    PfAdminSecurity::csrfToken();
}

$flashOk = '';
$flashErr = '';
$tab = strtolower(trim((string) ($_GET['tab'] ?? $_POST['tab'] ?? 'list')));
if ($tab !== 'create') {
    $tab = 'list';
}

$postedName = '';
$postedCat = 'UTILITY';
$postedLang = 'fr';
$postedBody = '';
$postedFooter = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string) ($_POST['csrf'] ?? '');
    $want = class_exists('PfAdminSecurity', false) ? PfAdminSecurity::csrfToken() : (string) ($_SESSION['pf_csrf'] ?? '');
    if ($want === '' || !hash_equals($want, $csrf)) {
        $flashErr = 'Session expirée. Rechargez la page.';
    } else {
        $act = strtolower(trim((string) ($_POST['act'] ?? '')));
        if ($act === 'refresh') {
            $res = MetaTemplateManager::fetchTemplates(true);
            if ($res['ok']) {
                $flashOk = count($res['templates']) . ' modèle(s) synchronisé(s) avec Meta.';
            } else {
                $flashErr = $res['error'] !== '' ? $res['error'] : 'Synchronisation Meta impossible.';
            }
            $tab = 'list';
        } elseif ($act === 'delete') {
            $delName = (string) ($_POST['name'] ?? '');
            $delLang = (string) ($_POST['language'] ?? '');
            $res = MetaTemplateManager::deleteTemplate($delName, $delLang);
            if ($res['ok']) {
                $flashOk = 'Modèle « ' . MetaTemplateManager::snakeName($delName) . ' » supprimé chez Meta.';
            } else {
                $flashErr = $res['error'];
            }
            $tab = 'list';
        } elseif ($act === 'create') {
            $postedName = trim((string) ($_POST['name'] ?? ''));
            $postedCat = strtoupper(trim((string) ($_POST['category'] ?? 'UTILITY')));
            $postedLang = strtolower(trim((string) ($_POST['language'] ?? 'fr')));
            $postedBody = (string) ($_POST['body'] ?? '');
            $postedFooter = trim((string) ($_POST['footer'] ?? ''));
            $headerType = strtoupper(trim((string) ($_POST['header_type'] ?? 'NONE')));
            $headerUrl = trim((string) ($_POST['header_url'] ?? ''));
            $headerFile = trim((string) ($_POST['header_filename'] ?? ''));
            $btns = array();
            $types = isset($_POST['btn_type']) && is_array($_POST['btn_type']) ? $_POST['btn_type'] : array();
            $texts = isset($_POST['btn_text']) && is_array($_POST['btn_text']) ? $_POST['btn_text'] : array();
            $urls = isset($_POST['btn_url']) && is_array($_POST['btn_url']) ? $_POST['btn_url'] : array();
            for ($i = 0; $i < 3; $i++) {
                $btns[] = array(
                    'type' => (string) ($types[$i] ?? ''),
                    'text' => (string) ($texts[$i] ?? ''),
                    'url' => (string) ($urls[$i] ?? ''),
                );
            }
            $res = MetaTemplateManager::createTemplate(array(
                'name' => $postedName,
                'category' => $postedCat,
                'language' => $postedLang !== '' ? $postedLang : 'fr',
                'body' => $postedBody,
                'footer' => $postedFooter,
                'header_type' => $headerType,
                'header_url' => $headerUrl,
                'header_filename' => $headerFile,
                'buttons' => $btns,
            ));
            $ajax = strtolower(trim((string) ($_POST['ajax'] ?? '')));
            if ($ajax === '1' || $ajax === 'create') {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store');
                while (ob_get_level() > 0) {
                    @ob_end_clean();
                }
                if ($res['ok']) {
                    MetaTemplateManager::fetchTemplates(true);
                }
                echo json_encode(array(
                    'success' => !empty($res['ok']),
                    'message' => !empty($res['ok'])
                        ? 'Soumission réussie avec succès'
                        : (string) ($res['error'] !== '' ? $res['error'] : 'Soumission Meta refusée.'),
                    'id' => (string) ($res['id'] ?? ''),
                ), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($res['ok']) {
                $flashOk = 'Soumission réussie avec succès';
                $postedName = $postedBody = $postedFooter = '';
                $tab = 'list';
                MetaTemplateManager::fetchTemplates(true);
            } else {
                $flashErr = $res['error'] !== '' ? $res['error'] : 'Soumission Meta refusée.';
                $tab = 'create';
            }
        }
    }
}

$force = isset($_GET['refresh']);
$pack = MetaTemplateManager::fetchTemplates($force);
$templates = $pack['templates'];
if ($flashErr === '' && !$pack['ok'] && $pack['error'] !== '') {
    $flashErr = $pack['error'];
}

$csrfField = class_exists('PfAdminSecurity', false)
    ? PfAdminSecurity::csrfField()
    : '<input type="hidden" name="csrf" value="' . htmlspecialchars((string) ($_SESSION['pf_csrf'] ?? ''), ENT_QUOTES, 'UTF-8') . '">';

require __DIR__ . '/layout/header.php';

function pf_tpl_badge_class(string $st): string
{
    if ($st === 'APPROVED') {
        return 'tpl-ok';
    }
    if ($st === 'REJECTED' || $st === 'DISABLED' || $st === 'PAUSED' || $st === 'FLAGGED') {
        return 'tpl-no';
    }
    return 'tpl-wait';
}
?>
<style>
.set-wrap{max-width:1080px;margin:0 auto;padding:.15rem .1rem 1.6rem}
.tpl-flash{border-radius:.85rem;padding:.7rem .9rem;font-size:.82rem;font-weight:750;margin-bottom:.8rem}
.tpl-flash.ok{background:#dcfce7;color:#166534}
.tpl-flash.err{background:#fef2f2;color:#9f1239}
.tpl-tabs{display:flex;gap:.45rem;margin-bottom:.85rem;flex-wrap:wrap}
.tpl-tabs a,.tpl-tabs button{display:inline-flex;align-items:center;gap:.4rem;border:0;border-radius:999px;padding:.5rem 1rem;font-weight:850;font-size:.84rem;cursor:pointer;text-decoration:none}
.tpl-tabs .is-on{background:#0b3d6e;color:#fff}
.tpl-tabs .is-off{background:#e8eef7;color:#0b3d6e}
.tpl-card{background:#fff;border:1px solid #e8eef7;border-radius:1.05rem;padding:.85rem 1rem;box-shadow:0 8px 20px rgba(15,40,80,.06)}
.tpl-toolbar{display:flex;justify-content:space-between;gap:.7rem;align-items:flex-start;flex-wrap:wrap;margin-bottom:.7rem}
.tpl-toolbar h3{margin:0;color:#0b3d6e;font-size:1.02rem;font-weight:900}
.tpl-toolbar p{margin:.25rem 0 0;color:#64748b;font-size:.78rem;font-weight:650}
.btn-refresh{display:inline-flex;align-items:center;gap:.4rem;border:0;background:#0b3d6e;color:#fff;border-radius:999px;padding:.5rem .95rem;font-weight:850;font-size:.8rem;cursor:pointer}
.tpl-meta{font-size:.75rem;color:#64748b;font-weight:650;margin-bottom:.55rem}
.tpl-table-wrap{overflow:auto}
.tpl-table{width:100%;border-collapse:collapse;font-size:.83rem;min-width:640px}
.tpl-table th{text-align:left;color:#64748b;font-size:.7rem;letter-spacing:.04em;text-transform:uppercase;padding:.5rem .4rem;border-bottom:1px solid #e8eef7}
.tpl-table td{padding:.7rem .4rem;border-bottom:1px solid #f1f5f9;vertical-align:top;color:#0f172a;font-weight:700}
.tpl-name{font-family:ui-monospace,Consolas,monospace;font-size:.78rem;color:#0b3d6e}
.tpl-body{font-weight:600;color:#475569;font-size:.78rem;line-height:1.4;max-width:280px}
.tpl-badge{display:inline-block;border-radius:999px;padding:.16rem .55rem;font-size:.68rem;font-weight:800}
.tpl-ok{background:#dcfce7;color:#166534}
.tpl-wait{background:#fef9c3;color:#854d0e}
.tpl-no{background:#fee2e2;color:#991b1b}
.tpl-empty{padding:1.3rem .2rem;color:#64748b;font-weight:650;text-align:center}
.btn-del{border:0;background:#fef2f2;color:#9f1239;border-radius:.65rem;padding:.32rem .55rem;cursor:pointer;font-weight:800;font-size:.75rem}
.tpl-grid{display:grid;grid-template-columns:1.2fr .8fr;gap:.7rem .9rem;align-items:start}
@media(max-width:860px){.tpl-grid{grid-template-columns:1fr}}
.tpl-row2{display:grid;grid-template-columns:1fr 1fr;gap:.5rem}
@media(max-width:560px){.tpl-row2{grid-template-columns:1fr}}
.tpl-field{margin-bottom:.48rem}
.tpl-field[hidden]{display:none!important}
.tpl-field label{display:block;font-size:.74rem;font-weight:850;color:#0b3d6e;margin-bottom:.16rem}
.tpl-field input,.tpl-field select,.tpl-field textarea{width:100%;border:1.5px solid #e2e8f0;border-radius:.6rem;padding:.42rem .65rem;font-weight:700;color:#0b3d6e;background:#fff;font-family:inherit;font-size:.84rem}
.tpl-field textarea{min-height:88px;resize:vertical;line-height:1.4}
.tpl-hint{margin:.12rem 0 0;color:#64748b;font-size:.7rem;font-weight:650;line-height:1.35}
.tpl-snake{margin-top:.18rem;font-size:.72rem;font-weight:750;color:#0369a1}
.tpl-grid > .tpl-preview{position:sticky;top:.6rem}
.btn-submit{display:inline-flex;align-items:center;gap:.4rem;border:0;background:#16a34a;color:#fff;border-radius:999px;padding:.62rem 1.15rem;font-weight:850;font-size:.86rem;cursor:pointer}
.wa-chat{background:#0b141a;border-radius:1rem;padding:.75rem .7rem .85rem;min-height:0;background-image:linear-gradient(180deg,rgba(11,20,26,.92),rgba(11,20,26,.92)),url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='%231d3a32' fill-opacity='.35'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/svg%3E")}
.wa-label{color:#86efac;font-size:.7rem;font-weight:800;margin-bottom:.45rem}
.wa-bubble{background:#d9fdd3;color:#111b21;border-radius:.35rem .7rem .7rem .7rem;padding:.65rem .75rem .45rem;max-width:92%;margin-left:auto;box-shadow:0 1px 1px rgba(0,0,0,.12);position:relative}
.wa-bubble .wa-head{font-weight:800;font-size:.78rem;margin-bottom:.25rem;color:#075e54}
.wa-bubble .wa-body{font-size:.8rem;line-height:1.4;white-space:pre-wrap;word-break:break-word;min-height:1.6rem}
.wa-bubble .wa-foot{margin-top:.35rem;font-size:.72rem;color:#667781}
.wa-bubble .wa-time{display:block;text-align:right;font-size:.65rem;color:#667781;margin-top:.2rem}
.wa-var{background:#fff3;border-radius:.25rem;padding:0 .15rem;color:#0b3d6e;font-weight:800}
.tpl-btn-row{display:grid;grid-template-columns:.9fr 1fr 1.2fr;gap:.3rem;margin-top:.28rem}
@media(max-width:860px){.tpl-btn-row{grid-template-columns:1fr}}
.wa-media{display:flex;align-items:center;gap:.45rem;background:#fff;color:#0b3d6e;border-radius:.45rem;padding:.35rem .45rem;margin:0 0 .4rem auto;max-width:92%;font-size:.72rem;font-weight:800}
.wa-media[hidden],.wa-head[hidden],.wa-foot[hidden]{display:none!important}
.wa-btns{display:flex;flex-direction:column;gap:.28rem;margin:.45rem 0 0 auto;max-width:92%}
.wa-btns span{display:block;text-align:center;background:#fff;color:#027eb5;border-radius:.45rem;padding:.38rem .4rem;font-size:.78rem;font-weight:800}
.tpl-load{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;background:rgba(11,20,32,.55)}
.tpl-load.is-on{display:flex}
.tpl-load-box{background:#fff;border-radius:1.15rem;padding:1.4rem 1.6rem;text-align:center;max-width:22rem;box-shadow:0 18px 40px rgba(0,0,0,.22)}
.tpl-load-box .spin{width:2.2rem;height:2.2rem;border:3px solid #dbeafe;border-top-color:#0b3d6e;border-radius:50%;margin:0 auto .75rem;animation:tplspin .8s linear infinite}
.tpl-load-box h4{margin:0;color:#0b3d6e;font-size:1.05rem;font-weight:900}
.tpl-load-box p{margin:.4rem 0 0;color:#64748b;font-size:.82rem;font-weight:650}
.tpl-load-box.is-ok .spin{display:none}
.tpl-load-box.is-ok .okico{display:block}
.okico{display:none;font-size:2rem;color:#16a34a;margin-bottom:.45rem}
@keyframes tplspin{to{transform:rotate(360deg)}}
</style>
<div class="set-wrap">
  <?php if ($flashOk !== '') { ?><div class="tpl-flash ok"><?= htmlspecialchars($flashOk) ?></div><?php } ?>
  <?php if ($flashErr !== '') { ?><div class="tpl-flash err"><?= htmlspecialchars($flashErr) ?></div><?php } ?>

  <nav class="tpl-tabs" aria-label="Sections Templates">
    <a class="<?= $tab === 'list' ? 'is-on' : 'is-off' ?>" href="/templates.php?tab=list"><i class="fa-solid fa-table-list"></i> Liste des Modèles</a>
    <a class="<?= $tab === 'create' ? 'is-on' : 'is-off' ?>" href="/templates.php?tab=create"><i class="fa-solid fa-plus"></i> Créer un Modèle</a>
  </nav>

<?php if ($tab === 'list') { ?>
  <div class="tpl-card">
    <div class="tpl-toolbar">
      <div>
        <h3>Liste des Modèles</h3>
        <p>Statuts Meta : APPROVED (vert), PENDING (jaune), REJECTED (rouge).</p>
      </div>
      <form method="post" action="/templates.php?tab=list">
        <?= $csrfField ?>
        <input type="hidden" name="act" value="refresh" />
        <button type="submit" class="btn-refresh"><i class="fa-solid fa-rotate"></i> Rafraîchir Meta</button>
      </form>
    </div>
    <div class="tpl-meta">
      WABA <?= htmlspecialchars($pack['waba_id'] !== '' ? $pack['waba_id'] : '—') ?>
      · Graph <?= htmlspecialchars($pack['graph_ver']) ?>
      · <?= count($templates) ?> modèle(s)
      <?= !empty($pack['cached']) ? ' · cache local' : '' ?>
    </div>
    <?php if (!$templates) { ?>
      <p class="tpl-empty">Aucun modèle pour le moment. Créez-en un ou rafraîchissez après connexion WhatsApp.</p>
    <?php } else { ?>
    <div class="tpl-table-wrap">
      <table class="tpl-table">
        <thead>
          <tr>
            <th>Nom</th>
            <th>Catégorie</th>
            <th>Langue</th>
            <th>Statut</th>
            <th>Aperçu</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($templates as $t) {
            if (!is_array($t)) {
                continue;
            }
            $name = (string) ($t['name'] ?? '');
            $cat = (string) ($t['category'] ?? '');
            $lang = (string) ($t['language'] ?? '');
            $st = strtoupper((string) ($t['status'] ?? ''));
            $body = MetaTemplateManager::bodyText($t);
            $reason = trim((string) ($t['rejected_reason'] ?? ''));
            ?>
          <tr>
            <td class="tpl-name"><?= htmlspecialchars($name) ?></td>
            <td><?= htmlspecialchars($cat !== '' ? $cat : '—') ?></td>
            <td><?= htmlspecialchars($lang !== '' ? $lang : '—') ?></td>
            <td>
              <span class="tpl-badge <?= pf_tpl_badge_class($st) ?>"><?= htmlspecialchars($st !== '' ? $st : '—') ?></span>
              <?php if ($reason !== '') { ?><div class="tpl-hint"><?= htmlspecialchars($reason) ?></div><?php } ?>
            </td>
            <td class="tpl-body"><?= htmlspecialchars($body !== '' ? $body : '—') ?></td>
            <td>
              <form method="post" action="/templates.php?tab=list" onsubmit="return confirm('Supprimer ce modèle chez Meta ?');">
                <?= $csrfField ?>
                <input type="hidden" name="act" value="delete" />
                <input type="hidden" name="name" value="<?= htmlspecialchars($name) ?>" />
                <input type="hidden" name="language" value="<?= htmlspecialchars($lang) ?>" />
                <button type="submit" class="btn-del" title="Supprimer"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </div>
<?php } else { ?>
  <div class="tpl-card">
    <h3 style="margin:0 0 .4rem;color:#0b3d6e;font-weight:900;font-size:1.02rem">Créer un Modèle</h3>
    <p class="tpl-hint" style="margin:0 0 .65rem">L’ancien modèle du même nom est d’abord supprimé chez Meta, puis le nouveau est enregistré.</p>
    <form method="post" action="/templates.php?tab=create" class="tpl-grid" id="tpl-form" autocomplete="off">
      <?= $csrfField ?>
      <input type="hidden" name="act" value="create" />
      <input type="hidden" name="ajax" value="1" />
      <div>
        <div class="tpl-row2">
          <div class="tpl-field">
            <label for="tpl-name">Nom du modèle</label>
            <input type="text" id="tpl-name" name="name" required maxlength="512" value="<?= htmlspecialchars($postedName) ?>" placeholder="nom_du_modele" autocomplete="off" />
            <div class="tpl-snake" id="tpl-snake">Nom envoyé : —</div>
          </div>
          <div class="tpl-field">
            <label for="tpl-lang">Langue</label>
            <input type="text" id="tpl-lang" name="language" value="<?= htmlspecialchars($postedLang !== '' ? $postedLang : 'fr') ?>" maxlength="12" />
          </div>
        </div>
        <div class="tpl-row2">
          <div class="tpl-field">
            <label for="tpl-cat">Catégorie</label>
            <select id="tpl-cat" name="category">
              <option value="UTILITY"<?= $postedCat === 'UTILITY' ? ' selected' : '' ?>>Utility</option>
              <option value="MARKETING"<?= $postedCat === 'MARKETING' ? ' selected' : '' ?>>Marketing</option>
            </select>
          </div>
          <div class="tpl-field">
            <label for="tpl-header-type">En-tête</label>
            <select id="tpl-header-type" name="header_type">
              <option value="NONE">Aucun</option>
              <option value="DOCUMENT">Document (PDF)</option>
              <option value="IMAGE">Image</option>
            </select>
          </div>
        </div>
        <div class="tpl-field" id="tpl-header-media" hidden>
          <label for="tpl-header-url">URL publique https du PDF / de l’image</label>
          <input type="url" id="tpl-header-url" name="header_url" placeholder="https://paisiblefly.com/documents/convocation.pdf" />
          <input type="text" id="tpl-header-file" name="header_filename" placeholder="Convocation.pdf" style="margin-top:.35rem" />
        </div>
        <div class="tpl-field">
          <label for="tpl-body">Contenu du corps</label>
          <textarea id="tpl-body" name="body" required maxlength="1024" placeholder="Bonjour {{1}}, …"><?= htmlspecialchars($postedBody !== '' ? MetaTemplateManager::sanitizeBodyForMeta($postedBody) : '') ?></textarea>
        </div>
        <div class="tpl-field">
          <label for="tpl-footer">Pied de page (optionnel)</label>
          <input type="text" id="tpl-footer" name="footer" maxlength="60" value="<?= htmlspecialchars($postedFooter) ?>" placeholder="Paisible Fly" />
        </div>
        <div class="tpl-field">
          <label>Boutons (jusqu’à 3)</label>
          <?php for ($bi = 0; $bi < 3; $bi++) { ?>
          <div class="tpl-btn-row">
            <select name="btn_type[]" data-btn-row="<?= $bi ?>">
              <option value="">—</option>
              <option value="URL">URL</option>
              <option value="QUICK_REPLY">Réponse rapide</option>
            </select>
            <input type="text" name="btn_text[]" maxlength="25" placeholder="Libellé" value="" />
            <input type="url" name="btn_url[]" placeholder="https://…" value="" />
          </div>
          <?php } ?>
        </div>
        <button type="submit" class="btn-submit"><i class="fa-solid fa-paper-plane"></i> Remplacer et soumettre</button>
      </div>
      <div class="tpl-preview">
        <div class="wa-chat">
          <div class="wa-label"><i class="fa-brands fa-whatsapp"></i> Aperçu</div>
          <div class="wa-media" id="pv-media" hidden><i class="fa-solid fa-file-pdf"></i> <span id="pv-media-name">Document.pdf</span></div>
          <div class="wa-bubble">
            <div class="wa-head" id="pv-head" hidden></div>
            <div class="wa-body" id="pv-body">Votre message apparaîtra ici.</div>
            <div class="wa-foot" id="pv-foot" hidden></div>
            <span class="wa-time">12:00</span>
          </div>
          <div class="wa-btns" id="pv-btns"></div>
        </div>
      </div>
    </form>
  </div>
  <div class="tpl-load" id="tpl-load" hidden>
    <div class="tpl-load-box" id="tpl-load-box">
      <div class="spin" aria-hidden="true"></div>
      <div class="okico"><i class="fa-solid fa-circle-check"></i></div>
      <h4 id="tpl-load-title">Envoi vers Meta…</h4>
      <p id="tpl-load-sub">Veuillez patienter 5 secondes.</p>
    </div>
  </div>
  <script>
  (function () {
    var nameEl = document.getElementById('tpl-name');
    var snakeEl = document.getElementById('tpl-snake');
    var bodyEl = document.getElementById('tpl-body');
    var footEl = document.getElementById('tpl-footer');
    var pvBody = document.getElementById('pv-body');
    var pvFoot = document.getElementById('pv-foot');
    var hdrType = document.getElementById('tpl-header-type');
    var hdrMedia = document.getElementById('tpl-header-media');
    var hdrUrl = document.getElementById('tpl-header-url');
    var hdrFile = document.getElementById('tpl-header-file');
    var pvMedia = document.getElementById('pv-media');
    var pvMediaName = document.getElementById('pv-media-name');
    var pvBtns = document.getElementById('pv-btns');
    var form = document.getElementById('tpl-form');
    var load = document.getElementById('tpl-load');
    var loadBox = document.getElementById('tpl-load-box');
    var loadTitle = document.getElementById('tpl-load-title');
    var loadSub = document.getElementById('tpl-load-sub');
    function snake(s) {
      return String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    }
    function esc(s) {
      return String(s || '').replace(/[&<>]/g, function (c) {
        return ({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]);
      });
    }
    function paint() {
      if (snakeEl && nameEl) {
        var n = snake(nameEl.value);
        snakeEl.textContent = 'Nom envoyé : ' + (n || '—');
      }
      var raw = bodyEl ? bodyEl.value : '';
      var html = esc(raw).replace(/\{\{(\d+)\}\}/g, '<span class="wa-var">{{$1}}</span>');
      if (pvBody) pvBody.innerHTML = html || 'Votre message apparaîtra ici.';
      var f = footEl ? footEl.value.trim() : '';
      if (pvFoot) {
        pvFoot.hidden = !f;
        pvFoot.textContent = f;
      }
      var ht = hdrType ? String(hdrType.value || 'NONE') : 'NONE';
      if (hdrMedia) {
        var showH = ht === 'DOCUMENT' || ht === 'IMAGE';
        hdrMedia.hidden = !showH;
        hdrMedia.style.display = showH ? '' : 'none';
      }
      if (pvMedia) {
        var showM = ht === 'DOCUMENT' || ht === 'IMAGE';
        pvMedia.hidden = !showM;
        if (pvMediaName) {
          pvMediaName.textContent = (hdrFile && hdrFile.value.trim())
            ? hdrFile.value.trim()
            : (ht === 'IMAGE' ? 'Image' : 'Document.pdf');
        }
      }
      if (pvBtns) {
        pvBtns.innerHTML = '';
        var rows = form ? form.querySelectorAll('[data-btn-row]') : [];
        rows.forEach(function (sel) {
          var row = sel.closest('.tpl-btn-row');
          if (!row) return;
          var kind = sel.value;
          var lab = row.querySelector('input[name="btn_text[]"]');
          var t = lab ? String(lab.value || '').trim() : '';
          if (!kind || !t) return;
          var sp = document.createElement('span');
          sp.textContent = t;
          pvBtns.appendChild(sp);
        });
      }
    }
    if (nameEl) {
      nameEl.addEventListener('blur', function () {
        var n = snake(nameEl.value);
        if (n) nameEl.value = n;
        paint();
      });
      nameEl.addEventListener('input', paint);
    }
    if (bodyEl) bodyEl.addEventListener('input', paint);
    if (footEl) footEl.addEventListener('input', paint);
    if (hdrType) hdrType.addEventListener('change', paint);
    if (hdrFile) hdrFile.addEventListener('input', paint);
    if (form) {
      form.querySelectorAll('[name="btn_type[]"], [name="btn_text[]"]').forEach(function (el) {
        el.addEventListener('input', paint);
        el.addEventListener('change', paint);
      });
    }
    paint();
    function showLoad(mode, title, sub) {
      if (!load || !loadBox) return;
      load.hidden = false;
      load.classList.add('is-on');
      loadBox.classList.toggle('is-ok', mode === 'ok');
      loadBox.classList.toggle('is-err', mode === 'err');
      if (loadTitle) loadTitle.textContent = title;
      if (loadSub) loadSub.textContent = sub || '';
    }
    function hideLoad() {
      if (!load) return;
      load.hidden = true;
      load.classList.remove('is-on');
    }
    if (form) {
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (nameEl) {
          var n = snake(nameEl.value);
          if (n) nameEl.value = n;
        }
        if (bodyEl) {
          var b = String(bodyEl.value || '').replace(/\s+$/, '');
          if (/^\{\{\d+\}\}/.test(b)) b = 'Bonjour ' + b;
          if (/\{\{\d+\}\}[\s.]*$/.test(b) && !/Merci\.?\s*$/.test(b)) {
            b = b.replace(/[\s.]+$/, '') + ' Merci.';
          }
          bodyEl.value = b;
          paint();
        }
        showLoad('wait', 'Remplacement chez Meta…', 'Suppression de l’ancien modèle, puis enregistrement.');
        var started = Date.now();
        var fd = new FormData(form);
        fd.set('ajax', '1');
        fd.set('act', 'create');
        if (bodyEl) fd.set('body', bodyEl.value);
        fetch('/templates.php?tab=create', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            var wait = Math.max(0, 5000 - (Date.now() - started));
            setTimeout(function () {
              if (res && res.success) {
                showLoad('ok', 'Soumission réussie avec succès', 'Le modèle a été envoyé à Meta.');
                try {
                  form.reset();
                  if (nameEl) nameEl.value = '';
                  if (bodyEl) bodyEl.value = '';
                  if (footEl) footEl.value = '';
                  if (hdrType) hdrType.value = 'NONE';
                  if (hdrUrl) hdrUrl.value = '';
                  if (hdrFile) hdrFile.value = '';
                  form.querySelectorAll('[name="btn_type[]"]').forEach(function (el) { el.value = ''; });
                  form.querySelectorAll('[name="btn_text[]"], [name="btn_url[]"]').forEach(function (el) { el.value = ''; });
                  paint();
                } catch (eRst) {}
                setTimeout(function () { window.location.href = '/templates.php?tab=list'; }, 1600);
              } else {
                hideLoad();
                var msg = (res && res.message) ? res.message : 'Soumission Meta refusée.';
                var flash = document.querySelector('.tpl-flash.err');
                if (!flash) {
                  flash = document.createElement('div');
                  flash.className = 'tpl-flash err';
                  var wrap = document.querySelector('.set-wrap');
                  if (wrap) wrap.insertBefore(flash, wrap.firstChild);
                }
                flash.textContent = msg;
                flash.scrollIntoView({ behavior: 'smooth', block: 'start' });
              }
            }, wait);
          })
          .catch(function () {
            var wait = Math.max(0, 5000 - (Date.now() - started));
            setTimeout(function () {
              hideLoad();
              alert('Impossible de joindre le serveur. Réessayez.');
            }, wait);
          });
      });
    }
  })();
  </script>
<?php } ?>
</div>
<?php require __DIR__ . '/layout/footer.php';
