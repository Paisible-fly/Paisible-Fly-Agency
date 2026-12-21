<?php
/**
 * Marketing WhatsApp — +1 206-336-3620 et +1 206-336-3900 (PfWaMarketing).
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax !== '') {
    $root = pf_sub_site_root();
    $nlFile = $root . '/includes/PfNewsletter.php';
    $aiFile = $root . '/includes/PfAgentAi.php';
    if (is_file($nlFile)) {
        require_once $nlFile;
    }
    if (is_file($aiFile)) {
        require_once $aiFile;
    }
    $pfWmSafe = static function (string $s): string {
        return (string) (preg_replace('/[^a-zA-Z0-9_\-.]/', '', $s) ?? '');
    };
    $pfWmFindOffer = static function (string $id) use ($root): array {
        $id = trim($id);
        if ($id === '') {
            return array();
        }
        $pool = array();
        if (class_exists('PfNewsletter', false) && method_exists('PfNewsletter', 'keynaOffersForPick')) {
            $pool = array_merge($pool, PfNewsletter::keynaOffersForPick());
        }
        if (class_exists('PfNewsletter', false) && method_exists('PfNewsletter', 'codes')) {
            $pool = array_merge($pool, PfNewsletter::codes());
        }
        if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'findOfferById')) {
            $hit = PfAgentAi::findOfferById($id);
            if (is_array($hit)) {
                $pool[] = $hit;
            }
        }
        foreach ($pool as $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach (array($row['id'] ?? '', $row['code'] ?? '', $row['source_id'] ?? '') as $k) {
                if ((string) $k === $id) {
                    return $row;
                }
            }
        }
        return array();
    };
    $pfWmImgFile = static function (array $row) use ($root, $pfWmSafe): string {
        $cands = array();
        $names = array();
        $fn = $pfWmSafe((string) ($row['image'] ?? ''));
        if ($fn !== '') {
            $names[] = $fn;
        }
        foreach (array($row['promo_image_url'] ?? '', $row['newsletter_image_url'] ?? '', $row['image_url'] ?? '') as $url) {
            $url = trim((string) $url);
            if ($url === '') {
                continue;
            }
            $path = (string) (parse_url($url, PHP_URL_PATH) ?: '');
            $q = array();
            parse_str((string) (parse_url($url, PHP_URL_QUERY) ?: ''), $q);
            $f = $pfWmSafe((string) ($q['f'] ?? $q['file'] ?? ''));
            $agent = strtolower($pfWmSafe((string) ($q['agent'] ?? '')));
            if ($f !== '') {
                $names[] = $f;
                if ($agent === 'pub' || $agent === 'site') {
                    $cands[] = $root . '/generated/agent-kb/' . $agent . '/' . $f;
                }
            }
            if ($path !== '' && preg_match('#^/(uploads|generated)/#', $path)) {
                $cands[] = $root . str_replace('/', DIRECTORY_SEPARATOR, $path);
            }
            $base = $pfWmSafe(basename($path));
            if ($base !== '' && preg_match('/\.(jpe?g|png|webp|gif)$/i', $base)) {
                $names[] = $base;
            }
        }
        foreach (array_unique($names) as $name) {
            if ($name === '') {
                continue;
            }
            $cands[] = $root . '/generated/agent-kb/pub/' . $name;
            $cands[] = $root . '/generated/agent-kb/site/' . $name;
            $cands[] = $root . '/generated/agent-kb/' . $name;
            $cands[] = $root . '/uploads/newsletter/' . $name;
            $cands[] = $root . '/uploads/' . $name;
        }
        $rootReal = realpath($root) ?: $root;
        foreach ($cands as $c) {
            if (!is_file($c) || (int) @filesize($c) < 32) {
                continue;
            }
            $real = realpath($c);
            if ($real && strpos($real, $rootReal) === 0) {
                return $real;
            }
        }
        return '';
    };
    if ($ajax === 'wa_mkt_img') {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        $row = $pfWmFindOffer((string) ($_GET['id'] ?? $_POST['id'] ?? ''));
        $path = $row ? $pfWmImgFile($row) : '';
        if ($path === '') {
            header('HTTP/1.0 404 Not Found');
            header('Content-Type: image/gif');
            echo base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
            exit;
        }
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $map = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif');
        header('Content-Type: ' . ($map[$ext] ?? 'image/jpeg'));
        header('Cache-Control: private, max-age=120');
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $file = $root . '/includes/PfWaMarketing.php';
    if (!is_file($file)) {
        echo json_encode(array('success' => false, 'message' => 'PfWaMarketing introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once $file;
    $cfgLocal = isset($cfg) && is_array($cfg) ? $cfg : array();
    try {
        if ($ajax === 'wa_mkt_contacts') {
            $pack = PfWaMarketing::listContacts($cfgLocal);
            $offers = array();
            $nl = $root . '/includes/PfNewsletter.php';
            if (is_file($nl)) {
                require_once $nl;
                if (class_exists('PfNewsletter', false) && method_exists('PfNewsletter', 'keynaOffersForPick')) {
                    $offers = PfNewsletter::keynaOffersForPick();
                }
            }
            $codes = array();
            if (class_exists('PfNewsletter', false) && method_exists('PfNewsletter', 'codes')) {
                $codes = PfNewsletter::codes();
            }
            foreach ($offers as $i => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $kid = (string) ($row['id'] ?? '');
                $kcode = (string) ($row['code'] ?? '');
                $ktxt = mb_strtolower(trim((string) ($row['text'] ?? '')));
                $img = trim((string) ($row['promo_image_url'] ?? $row['newsletter_image_url'] ?? $row['image_url'] ?? ''));
                if ($kid !== '' && method_exists('PfNewsletter', 'liveOfferImage')) {
                    $live = PfNewsletter::liveOfferImage($kid);
                    if ($live !== '') {
                        $img = $live;
                    }
                }
                foreach ($codes as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $same = ($kid !== '' && ((string) ($c['source_id'] ?? '') === $kid || (string) ($c['id'] ?? '') === $kid));
                    if (!$same && $kcode !== '' && strcasecmp((string) ($c['code'] ?? ''), $kcode) === 0) {
                        $same = true;
                    }
                    if (!$same && $ktxt !== '' && mb_strtolower(trim((string) ($c['text'] ?? ''))) === $ktxt) {
                        $same = true;
                    }
                    if (!$same) {
                        continue;
                    }
                    $cimg = trim((string) ($c['image_url'] ?? $c['promo_image_url'] ?? ''));
                    if ($cimg !== '') {
                        $img = $cimg;
                    }
                    break;
                }
                if ($img !== '' && method_exists('PfNewsletter', 'absoluteUrl')) {
                    $img = PfNewsletter::absoluteUrl($img);
                }
                $oid = $kid !== '' ? $kid : $kcode;
                $local = $pfWmImgFile($row);
                if ($local === '' && $oid !== '') {
                    $full = $pfWmFindOffer($oid);
                    if ($full) {
                        $local = $pfWmImgFile($full);
                        if (!empty($full['image'])) {
                            $offers[$i]['image'] = $full['image'];
                        }
                    }
                }
                $preview = $oid !== ''
                    ? ('/wa-marketing.php?ajax=wa_mkt_img&id=' . rawurlencode($oid) . '&v=' . ($local !== '' ? (string) filemtime($local) : (string) time()))
                    : $img;
                $offers[$i]['image_url'] = $preview;
                $offers[$i]['promo_image_url'] = $preview;
                $offers[$i]['newsletter_image_url'] = $preview;
                $offers[$i]['source_image_url'] = $img;
            }
            $pack['keyna_offers'] = is_array($offers) ? $offers : array();
            $q = class_exists('PfWaMarketing', false) && method_exists('PfWaMarketing', 'pendingQueue')
                ? PfWaMarketing::pendingQueue($cfgLocal)
                : array('items' => array(), 'count' => 0);
            $pack['queue'] = $q['items'] ?? array();
            $pack['queue_count'] = (int) ($q['count'] ?? 0);
            echo json_encode($pack, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ($ajax === 'wa_mkt_send') {
            $phones = json_decode((string) ($_POST['phones'] ?? '[]'), true);
            if (!is_array($phones)) {
                $phones = preg_split('/[\s,;]+/', (string) ($_POST['phones'] ?? '')) ?: array();
            }
            $lines = json_decode((string) ($_POST['lines'] ?? '[]'), true);
            if (!is_array($lines)) {
                $lines = array();
            }
            echo json_encode(PfWaMarketing::enqueueCampaign(
                (string) ($_POST['text'] ?? ''),
                $lines,
                $phones,
                $cfgLocal
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'wa_mkt_queue') {
            $q = method_exists('PfWaMarketing', 'flushAndList')
                ? PfWaMarketing::flushAndList($cfgLocal, 4)
                : (method_exists('PfWaMarketing', 'pendingQueue')
                    ? PfWaMarketing::pendingQueue($cfgLocal)
                    : array('success' => true, 'items' => array(), 'count' => 0));
            echo json_encode($q, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Action inconnue.'), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$pageTitle = 'WhatsApp';
$pageSub = '+1 206-336-3620 et +1 206-336-3900';
$pageNav = 'marketing';
$pageMktChannel = 'whatsapp';
require __DIR__ . '/layout/header.php';
?>
<style>
.app-content{padding:0!important;background:#071018}
.wm-sky{position:relative;min-height:calc(100vh - 72px);overflow:hidden;padding:.85rem 1rem 1.6rem}
.wm-sky-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none;background:#071018}
.wm-sky:after{content:'';position:absolute;inset:0;z-index:1;pointer-events:none;background:linear-gradient(180deg,rgba(7,16,24,.28),rgba(7,16,24,.18) 40%,rgba(7,16,24,.35))}
.wm-wrap{position:relative;z-index:2;max-width:920px;margin:0 auto;display:flex;flex-direction:column;gap:.75rem}
.wm-card{background:#fff;border:1px solid #e2e8f0;border-radius:1rem;padding:.9rem 1rem;box-shadow:0 8px 22px rgba(15,40,80,.06)}
.wm-card h2,.wm-card h3{margin:0 0 .35rem;color:#0b3d6e;font-size:1.02rem;font-weight:900;display:flex;align-items:center;gap:.4rem}
.wm-card .sub{margin:0 0 .65rem;color:#64748b;font-size:.8rem}
.wm-lines{display:flex;flex-wrap:wrap;gap:.45rem;margin-bottom:.55rem}
.wm-chip{display:inline-flex;align-items:center;gap:.4rem;border:1.5px solid #bbf7d0;background:#f0fdf4;color:#166534;border-radius:999px;padding:.35rem .75rem;font-weight:800;font-size:.8rem;cursor:default}
.wm-actions{display:flex;flex-wrap:wrap;gap:.4rem;margin:.45rem 0}
.wm-btn{border:1px solid #cbd5e1;background:#fff;border-radius:.55rem;padding:.35rem .7rem;font-weight:800;cursor:pointer;font-size:.75rem}
.wm-btn.primary{background:#0d9488;border-color:#0d9488;color:#fff}
.wm-list{max-height:calc(5 * 3.05rem);overflow:auto;border:1.5px solid #e2e8f0;border-radius:.75rem}
.wm-item{display:grid;grid-template-columns:1fr auto;gap:.35rem;align-items:center;height:3.05rem;padding:.4rem .75rem;border-bottom:1px solid #f1f5f9;cursor:pointer}
.wm-item.is-on{background:#ecfdf5}
.wm-item strong{display:block;color:#0b3d6e;font-size:.84rem}
.wm-item span{display:block;color:#64748b;font-size:.72rem;font-weight:700}
.wm-text{width:100%;min-height:5rem;border:1.5px solid #e2e8f0;border-radius:.75rem;padding:.65rem .8rem;font:inherit;font-weight:650}
.wm-send{border:0;border-radius:.7rem;padding:.55rem 1rem;font-weight:900;cursor:pointer;color:#fff;background:linear-gradient(135deg,#25d366,#128c7e)}
.wm-send i{color:#fff}
.wm-send-row{display:flex;flex-wrap:wrap;gap:.45rem;justify-content:flex-end;margin-top:.55rem}
.wm-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:.2rem;margin:.2rem 0 .4rem;padding:.28rem .45rem;border-radius:999px;background:#f1f5f9;border:1px solid #e2e8f0}
.wm-toolbar button,.wm-toolbar select{border:0;background:transparent;color:#334155;border-radius:.45rem;padding:.28rem .4rem;cursor:pointer;font-weight:800;font-size:.78rem}
.wm-toolbar button:hover,.wm-toolbar select:hover{background:#e2e8f0}
.wm-toolbar input[type=color]{width:1.35rem;height:1.35rem;border:0;padding:0;background:transparent;cursor:pointer}
.wm-editor{min-height:6.5rem;border:1.5px solid #e2e8f0;border-radius:.65rem;padding:.55rem .7rem;font-weight:650;outline:none;background:#fff}
.wm-card-preview .wm-card-body p{white-space:normal}
.wm-status{margin-top:.5rem;font-weight:800;font-size:.84rem;min-height:1.1em}
.wm-status.ok{color:#047857}.wm-status.err{color:#b91c1c}
.wm-count{display:inline-flex;min-width:1.2rem;padding:0 .4rem;border-radius:999px;background:#25d366;color:#064e3b;font-size:.72rem;font-weight:900;align-items:center;justify-content:center}
.wm-search{width:100%;margin:.55rem 0 .5rem;border:1.5px solid #e2e8f0;border-radius:.7rem;padding:.5rem .75rem;font-weight:700}
.wm-offer-dd{position:relative}
.wm-offer-btn{width:100%;text-align:left;border:1.5px solid #e2e8f0;border-radius:.65rem;padding:.5rem .7rem;font-weight:700;background:#fff;cursor:pointer;display:flex;align-items:center;gap:.45rem;min-height:2.5rem}
.wm-offer-btn span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.wm-offer-menu{position:absolute;left:0;right:0;top:calc(100% + .3rem);z-index:12;background:#fff;border:1px solid #e2e8f0;border-radius:.75rem;max-height:14rem;overflow:auto;box-shadow:0 12px 28px rgba(15,23,42,.14);display:none}
.wm-offer-menu.is-open{display:block}
.wm-offer-item{display:flex;align-items:center;gap:.5rem;width:100%;border:0;background:#fff;padding:.55rem .7rem;cursor:pointer;text-align:left;font-weight:700;font-size:.82rem;color:#0b3d6e}
.wm-offer-item:hover,.wm-offer-item.is-on{background:#f0f9ff}
.wm-flag{width:20px;height:14px;min-width:20px;object-fit:cover;border-radius:2px;flex-shrink:0}
.wm-thumb{width:28px;height:20px;min-width:28px;object-fit:cover;border-radius:3px;flex-shrink:0;background:#e2e8f0}
.wm-card-preview{margin-top:.65rem;border:1px solid #e2e8f0;border-radius:1rem;overflow:hidden;background:#fff;max-width:22rem}
.wm-card-preview[hidden]{display:none!important}
.wm-card-preview img{display:block;width:100%;height:10.5rem;object-fit:cover;background:#e2e8f0}
.wm-card-preview .wm-card-body{padding:.7rem .8rem}
.wm-card-preview #wm-offer-txt{margin:0 0 .55rem;color:#334155;font-size:.82rem;font-weight:650}
.wm-card-preview a{display:inline-flex;align-items:center;justify-content:center;min-width:8rem;padding:.4rem .8rem;border-radius:.65rem;background:#25d366;color:#fff;font-weight:850;font-size:.8rem;text-decoration:none}
.wm-fields label{display:block;font-size:.72rem;font-weight:800;color:#0b3d6e;margin:.45rem 0 .25rem}
.wm-row-2{display:grid;grid-template-columns:1fr 1fr;gap:.55rem}
.wm-fields input,.wm-fields textarea{width:100%;border:1.5px solid #e2e8f0;border-radius:.65rem;padding:.5rem .7rem;font-weight:700}
.wm-fields textarea{min-height:4.2rem;resize:vertical}
.wm-ed-bar{display:flex;flex-wrap:wrap;align-items:center;gap:.2rem;margin:.2rem 0 .4rem;padding:.28rem .4rem;border:1px solid #e2e8f0;border-radius:999px;background:#f8fafc}
.wm-ed-bar button,.wm-ed-bar select{border:0;background:transparent;color:#334155;border-radius:.4rem;padding:.22rem .38rem;cursor:pointer;font-weight:800;font-size:.78rem}
.wm-ed-bar button:hover,.wm-ed-bar select:hover{background:#e2e8f0}
.wm-ed-bar select{max-width:7.5rem}
.wm-ed-bar input[type=color]{width:1.4rem;height:1.4rem;border:0;padding:0;background:transparent;cursor:pointer}
.wm-editor{min-height:6.5rem;border:1.5px solid #e2e8f0;border-radius:.65rem;padding:.55rem .7rem;font-weight:650;background:#fff;outline:none}
.wm-send-row{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:.4rem;margin-top:.55rem}
.wm-add-btn{margin-top:.45rem;border:1.5px dashed #cbd5e1;background:#fff;color:#0b3d6e;border-radius:.7rem;padding:.4rem .75rem;font-weight:800;font-size:.78rem;cursor:pointer;display:inline-flex;align-items:center;gap:.35rem}
.wm-btn-block[hidden]{display:none!important}
.wm-card-preview .wm-offer-btns{display:flex;flex-wrap:wrap;gap:.4rem}
.wm-picked{margin:.35rem 0 0;color:#0b3d6e;font-size:.78rem;font-weight:800}
.wm-q-item{display:grid;grid-template-columns:1fr auto;gap:.35rem;align-items:center;padding:.55rem .75rem;border-bottom:1px solid #f1f5f9}
.wm-q-item strong{display:block;color:#0b3d6e;font-size:.84rem}
.wm-q-item span{display:block;color:#64748b;font-size:.72rem;font-weight:700}
.wm-q-eta{display:inline-flex;align-items:center;justify-content:center;border-radius:999px;background:#ecfdf5;color:#047857;font-size:.72rem;font-weight:900;padding:.28rem .65rem;white-space:nowrap}
.wm-q-eta.is-now{background:#fff7ed;color:#c2410c}
@media(max-width:800px){.wm-row-2{grid-template-columns:1fr}}
</style>
<section class="wm-sky">
  <video class="wm-sky-video" autoplay muted loop playsinline preload="auto" aria-hidden="true">
    <source src="https://paisiblefly.com/univer-2.mp4" type="video/mp4" />
  </video>
  <div class="wm-wrap">
  <div class="wm-card">
    <h2><i class="fa-brands fa-whatsapp" style="color:#25d366"></i> WhatsApp Marketing</h2>
    <p class="sub">Chaque destinataire reçoit le message depuis le numéro avec lequel il discute déjà (3620 ou 3900).</p>
    <div class="wm-lines">
      <span class="wm-chip">+1 206-336-3620</span>
      <span class="wm-chip">+1 206-336-3900</span>
    </div>
  </div>
  <div class="wm-card">
    <div style="display:flex;justify-content:space-between;gap:.65rem;flex-wrap:wrap;align-items:center">
      <h3>File d’attente <span class="wm-count" id="wm-q-count">0</span></h3>
      <button type="button" class="wm-btn primary" id="wm-q-reload">Envoyer maintenant</button>
    </div>
    <p class="sub" id="wm-q-hint">Les messages dus partent ici, quelques-uns à la fois. Cliquez Envoyer maintenant pour débloquer la file.</p>
    <div class="wm-list" id="wm-queue" style="max-height:calc(4 * 3.05rem)"></div>
  </div>
  <div class="wm-card">
    <div style="display:flex;justify-content:space-between;gap:.65rem;flex-wrap:wrap;align-items:center">
      <h3>Contacts <span class="wm-count" id="wm-count">0</span></h3>
      <div class="wm-actions">
        <button type="button" class="wm-btn primary" id="wm-all">Tout sélectionner</button>
        <button type="button" class="wm-btn" id="wm-clear">Vider</button>
        <button type="button" class="wm-btn" id="wm-reload">Actualiser</button>
      </div>
    </div>
    <p class="sub" style="margin:.15rem 0 .35rem">Avant d’envoyer : Ajouter un contact, ou Tout sélectionner pour tout le monde.</p>
    <input type="search" class="wm-search" id="wm-search" placeholder="Rechercher un nom ou un numéro…" autocomplete="off" />
    <p class="wm-picked" id="wm-picked">Aucun destinataire sélectionné.</p>
    <div class="wm-list" id="wm-list"></div>
  </div>
  <div class="wm-card">
    <h3>Offre spécial</h3>
    <p class="sub">Même liste que la Newsletter. L’image, le texte et le bouton partent dans la carte WhatsApp.</p>
    <div class="wm-fields">
      <label>Offre enregistrée</label>
      <input type="hidden" id="wm-offer-id" value="" />
      <div class="wm-offer-dd">
        <button type="button" class="wm-offer-btn" id="wm-offer-btn"><span>— Aucune —</span></button>
        <div class="wm-offer-menu" id="wm-offer-menu"></div>
      </div>
      <label>Texte au-dessus du bouton</label>
      <div class="wm-ed-bar" id="wm-ed-bar">
        <button type="button" data-ed="undo" title="Annuler"><i class="fa-solid fa-rotate-left"></i></button>
        <button type="button" data-ed="redo" title="Rétablir"><i class="fa-solid fa-rotate-right"></i></button>
        <select data-ed-font title="Police">
          <option value="sans-serif">Sans Serif</option>
          <option value="serif">Serif</option>
          <option value="Arial, sans-serif">Arial</option>
          <option value="Georgia, serif">Georgia</option>
        </select>
        <select data-ed-size title="Taille">
          <option value="3">T</option>
          <option value="2">petit</option>
          <option value="4">moyen</option>
          <option value="5">grand</option>
        </select>
        <button type="button" data-ed="bold" title="Gras"><b>B</b></button>
        <button type="button" data-ed="italic" title="Italique"><i>I</i></button>
        <button type="button" data-ed="underline" title="Souligner"><u>U</u></button>
        <input type="color" id="wm-ed-color" value="#0f172a" title="Couleur" />
        <button type="button" data-ed="insertUnorderedList" title="Liste"><i class="fa-solid fa-list-ul"></i></button>
        <button type="button" data-ed="insertOrderedList" title="Liste numérotée"><i class="fa-solid fa-list-ol"></i></button>
      </div>
      <div class="wm-editor" id="wm-card-text" contenteditable="true" data-placeholder="Texte affiché dans la carte, au-dessus du bouton."></div>
      <div id="wm-btn-wrap">
        <div class="wm-row-2 wm-btn-block" data-wm-btn="1">
          <div>
            <label for="wm-card-btn-label">Bouton — libellé</label>
            <input type="text" id="wm-card-btn-label" maxlength="60" placeholder="Ça m’intéresse" />
          </div>
          <div>
            <label for="wm-card-btn-url">Bouton — lien</label>
            <input type="url" id="wm-card-btn-url" placeholder="https://…" />
          </div>
        </div>
        <div class="wm-row-2 wm-btn-block" data-wm-btn="2" hidden>
          <div>
            <label for="wm-card-btn-label-2">Bouton 2 — libellé</label>
            <input type="text" id="wm-card-btn-label-2" maxlength="60" placeholder="Libellé" />
          </div>
          <div>
            <label for="wm-card-btn-url-2">Bouton 2 — lien</label>
            <input type="url" id="wm-card-btn-url-2" placeholder="https://…" />
          </div>
        </div>
        <div class="wm-row-2 wm-btn-block" data-wm-btn="3" hidden>
          <div>
            <label for="wm-card-btn-label-3">Bouton 3 — libellé</label>
            <input type="text" id="wm-card-btn-label-3" maxlength="60" placeholder="Libellé" />
          </div>
          <div>
            <label for="wm-card-btn-url-3">Bouton 3 — lien</label>
            <input type="url" id="wm-card-btn-url-3" placeholder="https://…" />
          </div>
        </div>
        <button type="button" class="wm-add-btn" id="wm-add-btn"><i class="fa-solid fa-plus"></i> Ajouter un bouton</button>
      </div>
    </div>
    <div class="wm-card-preview" id="wm-offer-preview" hidden>
      <img id="wm-offer-img" alt="Image de l’offre" />
      <div class="wm-card-body">
        <div id="wm-offer-txt"></div>
        <div class="wm-offer-btns" id="wm-offer-btns">
          <a id="wm-offer-btn-link" href="#" target="_blank" rel="noopener">Ça m’intéresse</a>
        </div>
      </div>
    </div>
  </div>
  <div class="wm-card">
    <h3>Message</h3>
    <textarea class="wm-text" id="wm-text" placeholder="Votre campagne WhatsApp…"></textarea>
    <div class="wm-send-row">
      <button type="button" class="wm-send" id="wm-send"><i class="fa-solid fa-paper-plane"></i> Envoyer</button>
    </div>
    <p class="wm-status" id="wm-status"></p>
  </div>
  </div>
</section>
<script>
(function () {
  var contacts = [];
  var offers = [];
  var selected = {};
  var queueItems = [];
  var busy = false;
  function $(id){ return document.getElementById(id); }
  function esc(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  async function postWm(action, fields) {
    if (busy) return { success:false, message:'Patientez…' };
    busy = true;
    try {
      var fd = new FormData();
      fd.append('ajax', action);
      Object.keys(fields||{}).forEach(function(k){ fd.append(k, fields[k]==null?'':String(fields[k])); });
      var res = await fetch('/wa-marketing.php', { method:'POST', body:fd, credentials:'same-origin' });
      var t = await res.text();
      try { return JSON.parse(t); } catch(_) {
        var a=t.indexOf('{'), b=t.lastIndexOf('}');
        if (a>=0&&b>a) try { return JSON.parse(t.slice(a,b+1)); } catch(e){}
        return { success:false, message:'Réponse invalide.' };
      }
    } finally {
      busy = false;
    }
  }
  function offerCountry(text) {
    var t = String(text||'').toLowerCase();
    var map = [['turquie','tr'],['norvège','no'],['norvege','no'],['portugal','pt'],['canada','ca'],['france','fr'],['belgique','be'],['suisse','ch'],['espagne','es'],['italie','it'],['allemagne','de'],['grèce','gr'],['grece','gr'],['maroc','ma'],['tunisie','tn'],['rwanda','rw'],['brésil','br'],['bresil','br']];
    for (var i=0;i<map.length;i++) if (t.indexOf(map[i][0])>=0) return map[i][1];
    return '';
  }
  function offerAbout(r) {
    var about = String((r && (r.text||r.label||r.title))||'').replace(/\s+/g,' ').trim();
    if (!about) about = 'Offre spéciale';
    if (about.length > 72) about = about.slice(0, 70) + '…';
    return about;
  }
  function offerLabel(r) {
    var code = String((r&&r.code)||'').trim();
    return (code ? (code + ' — ') : '') + offerAbout(r);
  }
  function offerImage(r) {
    var id = String((r && (r.id || r.code)) || '').trim();
    if (id) return '/wa-marketing.php?ajax=wa_mkt_img&id=' + encodeURIComponent(id);
    var src = String((r && (r.promo_image_url || r.newsletter_image_url || r.image_url)) || '').trim();
    return src;
  }
  function flagImg(text) {
    var cc = offerCountry(text);
    if (!cc) return '';
    return '<img class="wm-flag" src="https://flagcdn.com/w40/'+cc+'.png" width="20" height="14" alt="">';
  }
  function visibleContacts() {
    var q = String(($('wm-search') && $('wm-search').value) || '').toLowerCase().replace(/\s+/g,' ').trim();
    if (!q) return contacts;
    var qn = q.replace(/\D+/g,'');
    return contacts.filter(function(c){
      var name = String(c.name||'').toLowerCase();
      var phone = String(c.phone||'');
      return name.indexOf(q) >= 0 || phone.indexOf(q) >= 0 || (qn && phone.replace(/\D+/g,'').indexOf(qn) >= 0);
    });
  }
  function paint() {
    var vis = visibleContacts();
    if ($('wm-count')) $('wm-count').textContent = String(vis.length);
    var nSel = Object.keys(selected).length;
    var pick = $('wm-picked');
    if (pick) {
      pick.textContent = nSel
        ? (nSel === contacts.length && contacts.length
          ? 'Tous les contacts seront destinataires ('+nSel+').'
          : nSel+' destinataire(s) sélectionné(s).')
        : 'Aucun destinataire sélectionné.';
    }
    var list = $('wm-list');
    if (!list) return;
    if (!vis.length) {
      list.innerHTML = '<div class="wm-item"><span>'+(contacts.length?'Aucun résultat.':'Aucun contact WhatsApp.')+'</span></div>';
      return;
    }
    list.innerHTML = vis.map(function(c){
      var on = !!selected[c.phone];
      return '<div class="wm-item'+(on?' is-on':'')+'" data-phone="'+esc(c.phone)+'"><div><strong>'+esc(c.name||c.phone)+'</strong><span>'+esc(c.phone)+' · '+esc(c.line_label||'')+'</span></div><button type="button" class="wm-btn '+(on?'primary':'')+'">'+(on?'Retirer':'Ajouter')+'</button></div>';
    }).join('');
  }
  var queueMeta = {};
  function queueEta(it) {
    var err = String((it && it.last_error) || '').trim();
    if (err) return { t: (it.eta || ('échec : '+err)).slice(0, 56), now:true, fail:true };
    var due = parseInt(it && it.due_at, 10) || 0;
    var wait = Math.max(0, due - Math.floor(Date.now()/1000));
    if (wait <= 20) return { t:'dû maintenant', now:true, fail:false };
    var mins = Math.ceil(wait / 60);
    if (mins <= 1) return { t:'environ 1 min', now:false, fail:false };
    return { t:'dans '+mins+' min', now:false, fail:false };
  }
  function paintQueue() {
    var box = $('wm-queue');
    if ($('wm-q-count')) $('wm-q-count').textContent = String(queueItems.length);
    var hint = $('wm-q-hint');
    if (hint) {
      var st = queueMeta.status || {};
      var fl = queueMeta.flush || {};
      var parts = [];
      if (fl.sent) parts.push(fl.sent+' envoyé(s) à l’instant');
      if (fl.errors) parts.push(fl.errors+' échec(s)');
      if (st.due) parts.push(st.due+' déjà dû(s)');
      if (st.rate_limited) parts.push('plafond horaire/jour atteint ('+(st.hour_count||0)+'/'+(st.max_hour||40)+' h)');
      else if (st.hour_count != null) parts.push((st.hour_count||0)+'/'+(st.max_hour||40)+' envois cette heure');
      hint.textContent = parts.length
        ? parts.join(' · ') + '. Cliquez Envoyer maintenant pour faire partir les suivants.'
        : 'Les messages dus partent ici, quelques-uns à la fois. Cliquez Envoyer maintenant pour débloquer la file.';
    }
    if (!box) return;
    if (!queueItems.length) {
      box.innerHTML = '<div class="wm-q-item"><span>Aucun message en file.</span></div>';
      return;
    }
    box.innerHTML = queueItems.map(function(it){
      var eta = queueEta(it);
      var who = (it.name || it.phone || 'Destinataire') + (it.phone && it.name ? ' · '+it.phone : '');
      return '<div class="wm-q-item"><div><strong>'+esc(who)+'</strong><span>'+esc(it.line_label||'')+' · '+esc(it.text||'')+'</span></div><span class="wm-q-eta'+(eta.now?' is-now':'')+'">'+esc(eta.t)+'</span></div>';
    }).join('');
  }
  function setQueue(list, extra) {
    queueItems = Array.isArray(list) ? list : [];
    if (extra && typeof extra === 'object') queueMeta = extra;
    paintQueue();
  }
  function cardHtml() {
    var ed = $('wm-card-text');
    return ed ? String(ed.innerHTML || '') : '';
  }
  function cardPlain() {
    var ed = $('wm-card-text');
    return ed ? String(ed.innerText || '').trim() : '';
  }
  function extraBtns() {
    var out = [];
    [
      ['wm-card-btn-label','wm-card-btn-url'],
      ['wm-card-btn-label-2','wm-card-btn-url-2'],
      ['wm-card-btn-label-3','wm-card-btn-url-3']
    ].forEach(function(ids, i){
      var block = document.querySelector('.wm-btn-block[data-wm-btn="'+(i+1)+'"]');
      if (block && block.hidden) return;
      var lab = String(($(ids[0]) && $(ids[0]).value) || '').trim();
      var url = String(($(ids[1]) && $(ids[1]).value) || '').trim();
      if (!lab && !url) return;
      out.push({ label: lab || 'Ça m’intéresse', url: url || '#' });
    });
    return out;
  }
  function resetExtraBtns() {
    ['wm-card-btn-label-2','wm-card-btn-url-2','wm-card-btn-label-3','wm-card-btn-url-3'].forEach(function(id){
      if ($(id)) $(id).value = '';
    });
    document.querySelectorAll('.wm-btn-block[data-wm-btn]').forEach(function(el){
      el.hidden = el.getAttribute('data-wm-btn') !== '1';
    });
    if ($('wm-add-btn')) $('wm-add-btn').hidden = false;
  }
  function syncPreview() {
    var box = $('wm-offer-preview');
    var txt = $('wm-offer-txt');
    var wrap = $('wm-offer-btns');
    var body = cardHtml();
    var btns = extraBtns();
    if (!btns.length) btns = [{ label:'Ça m’intéresse', url:'#' }];
    if (txt) txt.innerHTML = body;
    if (wrap) {
      wrap.innerHTML = btns.map(function(b){
        return '<a href="'+esc(b.url)+'" target="_blank" rel="noopener">'+esc(b.label)+'</a>';
      }).join('');
    }
    if (box) box.hidden = !(($('wm-offer-id') && $('wm-offer-id').value) || cardPlain() || btns.some(function(b){ return b.url && b.url !== '#'; }));
  }
  function showOffer(r) {
    var box = $('wm-offer-preview');
    var img = $('wm-offer-img');
    var ed = $('wm-card-text');
    if (!r) {
      if (box) box.hidden = true;
      if ($('wm-offer-id')) $('wm-offer-id').value = '';
      if (ed) ed.innerHTML = '';
      if ($('wm-card-btn-label')) $('wm-card-btn-label').value = '';
      if ($('wm-card-btn-url')) $('wm-card-btn-url').value = '';
      resetExtraBtns();
      if (img) { img.removeAttribute('src'); img.hidden = true; }
      return;
    }
    if ($('wm-offer-id')) $('wm-offer-id').value = String(r.id||r.code||'');
    var src = offerImage(r);
    if (img) {
      if (src) { img.src = src; img.hidden = false; }
      else { img.removeAttribute('src'); img.hidden = true; }
    }
    var raw = String(r.text||offerAbout(r));
    if (ed) ed.innerHTML = esc(raw).replace(/\n/g, '<br>');
    resetExtraBtns();
    if ($('wm-card-btn-label')) $('wm-card-btn-label').value = String(r.button_label||'Ça m’intéresse');
    if ($('wm-card-btn-url')) $('wm-card-btn-url').value = String(r.button_url||'');
    if ($('wm-text') && !String($('wm-text').value||'').trim()) {
      $('wm-text').value = raw;
    }
    syncPreview();
  }
  function fillOffers() {
    var btn = $('wm-offer-btn');
    var menu = $('wm-offer-menu');
    var hidden = $('wm-offer-id');
    if (!btn || !menu || !hidden) return;
    var cur = hidden.value;
    var html = '<button type="button" class="wm-offer-item" data-val="">— Aucune —</button>';
    offers.forEach(function(r){
      var val = String(r.id||r.code||'');
      var lab = offerLabel(r);
      var src = offerImage(r);
      var thumb = src ? '<img class="wm-thumb" src="'+esc(src)+'" alt="" loading="lazy">' : '';
      html += '<button type="button" class="wm-offer-item'+(val===cur?' is-on':'')+'" data-val="'+esc(val)+'">'+thumb+flagImg(lab)+'<span>'+esc(lab)+'</span></button>';
    });
    menu.innerHTML = html;
    var picked = offers.find(function(r){ return String(r.id||r.code||'')===cur; });
    btn.innerHTML = picked
      ? ((offerImage(picked)?'<img class="wm-thumb" src="'+esc(offerImage(picked))+'" alt="" loading="lazy">':'')+flagImg(offerLabel(picked))+'<span>'+esc(offerLabel(picked))+'</span>')
      : '<span>— Aucune —</span>';
    showOffer(picked || null);
  }
  async function load() {
    var st = $('wm-status');
    if (st) { st.className='wm-status'; st.textContent='Chargement…'; }
    var data = await postWm('wa_mkt_contacts', {});
    contacts = (data && data.contacts) || [];
    offers = (data && data.keyna_offers) || [];
    setQueue((data && data.queue) || [], { status: data && data.status });
    fillOffers();
    paint();
    await loadQueue();
    if (st) st.textContent = contacts.length ? contacts.length+' contact(s)' : ((data&&data.message)||'Aucun contact.');
  }
  $('wm-list').addEventListener('click', function(e){
    var row = e.target.closest('.wm-item');
    if (!row) return;
    var p = row.getAttribute('data-phone')||'';
    if (!p) return;
    if (selected[p]) delete selected[p]; else selected[p] = true;
    paint();
  });
  if ($('wm-search')) {
    $('wm-search').addEventListener('input', paint);
  }
  ['wm-card-btn-label','wm-card-btn-url','wm-card-btn-label-2','wm-card-btn-url-2','wm-card-btn-label-3','wm-card-btn-url-3'].forEach(function(id){
    if ($(id)) $(id).addEventListener('input', syncPreview);
  });
  if ($('wm-add-btn')) {
    $('wm-add-btn').addEventListener('click', function(){
      var next = document.querySelector('.wm-btn-block[hidden]');
      if (!next) return;
      next.hidden = false;
      if (!document.querySelector('.wm-btn-block[hidden]')) this.hidden = true;
      syncPreview();
    });
  }
  if ($('wm-card-text')) $('wm-card-text').addEventListener('input', syncPreview);
  if ($('wm-ed-bar')) {
    $('wm-ed-bar').addEventListener('mousedown', function(e){
      if (e.target.closest('button')) e.preventDefault();
    });
    $('wm-ed-bar').addEventListener('click', function(e){
      var btn = e.target.closest('button[data-ed]');
      if (!btn) return;
      document.execCommand(btn.getAttribute('data-ed'), false, null);
      $('wm-card-text').focus();
      syncPreview();
    });
    var fontSel = $('wm-ed-bar').querySelector('[data-ed-font]');
    var sizeSel = $('wm-ed-bar').querySelector('[data-ed-size]');
    if (fontSel) fontSel.addEventListener('change', function(){
      document.execCommand('fontName', false, this.value);
      $('wm-card-text').focus();
      syncPreview();
    });
    if (sizeSel) sizeSel.addEventListener('change', function(){
      document.execCommand('fontSize', false, this.value);
      $('wm-card-text').focus();
      syncPreview();
    });
    if ($('wm-ed-color')) $('wm-ed-color').addEventListener('input', function(){
      document.execCommand('foreColor', false, this.value);
      $('wm-card-text').focus();
      syncPreview();
    });
  }
  $('wm-offer-btn').addEventListener('click', function(e){
    e.preventDefault();
    e.stopPropagation();
    $('wm-offer-menu').classList.toggle('is-open');
  });
  $('wm-offer-menu').addEventListener('click', function(e){
    var item = e.target.closest('.wm-offer-item');
    if (!item) return;
    $('wm-offer-id').value = item.getAttribute('data-val')||'';
    $('wm-offer-menu').classList.remove('is-open');
    fillOffers();
  });
  document.addEventListener('click', function(e){
    if (!e.target.closest('.wm-offer-dd')) {
      var m = $('wm-offer-menu');
      if (m) m.classList.remove('is-open');
    }
  });
  $('wm-all').addEventListener('click', function(){
    visibleContacts().forEach(function(c){ if (c.phone) selected[c.phone]=true; });
    paint();
  });
  $('wm-clear').addEventListener('click', function(){ selected={}; paint(); });
  $('wm-reload').addEventListener('click', load);
  async function loadQueue() {
    var data = await postWm('wa_mkt_queue', {});
    setQueue((data && (data.items || data.queue)) || [], data || {});
  }
  if ($('wm-q-reload')) $('wm-q-reload').addEventListener('click', loadQueue);
  async function doSend(phones) {
    var st = $('wm-status');
    var text = String($('wm-text').value||'').trim() || cardPlain();
    if (!phones.length) { st.className='wm-status err'; st.textContent='Sélectionnez au moins un contact dans la liste.'; return; }
    if (!text) { st.className='wm-status err'; st.textContent='Écrivez le message.'; return; }
    st.className='wm-status'; st.textContent='Mise en file…';
    var res = await postWm('wa_mkt_send', { text:text, phones: JSON.stringify(phones) });
    st.className='wm-status '+(res&&res.success?'ok':'err');
    st.textContent=(res&&res.message)|| (res&&res.success?'Envoyé.':'Envoi impossible.');
    loadQueue();
  }
  $('wm-send').addEventListener('click', function(){ doSend(Object.keys(selected)); });
  setInterval(function(){ if (queueItems.length) paintQueue(); }, 10000);
  load();
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
