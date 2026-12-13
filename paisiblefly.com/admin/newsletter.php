<?php
/**
 * Newsletter — mêmes abonnés / codes / envois que admin.php (PfNewsletter).
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax !== '') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $root = pf_sub_site_root();
    $file = $root . '/includes/PfNewsletter.php';
    if (!is_file($file)) {
        echo json_encode(array('success' => false, 'message' => 'PfNewsletter introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    require_once $file;
    $who = trim((string) ($_SESSION['pf_admin_name'] ?? 'Admin'));
    $pfNlFreshImage = static function ($url) use ($root): string {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '');
        $v = (string) time();
        if ($path !== '') {
            $file = rtrim($root, '/\\') . str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (is_file($file)) {
                $v = (string) filemtime($file);
            }
        }
        return $url . (strpos($url, '?') === false ? '?' : '&') . 'v=' . $v;
    };
    $pfNlSnapshot = static function () use ($pfNlFreshImage): array {
        clearstatcache();
        $snap = PfNewsletter::adminSnapshot();
        foreach (array('keyna_offers', 'codes') as $key) {
            if (empty($snap[$key]) || !is_array($snap[$key])) {
                continue;
            }
            foreach ($snap[$key] as $i => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $img = trim((string) ($row['promo_image_url'] ?? $row['newsletter_image_url'] ?? $row['image_url'] ?? ''));
                if ($img !== '') {
                    $img = $pfNlFreshImage($img);
                }
                $snap[$key][$i]['image_url'] = $img;
                $snap[$key][$i]['promo_image_url'] = $img;
                $snap[$key][$i]['newsletter_image_url'] = $img;
            }
        }
        $codes = is_array($snap['codes'] ?? null) ? $snap['codes'] : array();
        if (!empty($snap['keyna_offers']) && is_array($snap['keyna_offers'])) {
            foreach ($snap['keyna_offers'] as $i => $k) {
                if (!is_array($k)) {
                    continue;
                }
                $kid = (string) ($k['id'] ?? '');
                $ktxt = mb_strtolower(trim((string) ($k['text'] ?? '')));
                foreach ($codes as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $same = ($kid !== '' && ((string) ($c['source_id'] ?? '') === $kid || (string) ($c['id'] ?? '') === $kid));
                    if (!$same && $ktxt !== '' && mb_strtolower(trim((string) ($c['text'] ?? ''))) === $ktxt) {
                        $same = true;
                    }
                    if (!$same) {
                        continue;
                    }
                    if (!empty($c['code'])) {
                        $snap['keyna_offers'][$i]['code'] = (string) $c['code'];
                    }
                    $cimg = trim((string) ($c['image_url'] ?? ''));
                    if ($cimg !== '') {
                        $snap['keyna_offers'][$i]['image_url'] = $cimg;
                        $snap['keyna_offers'][$i]['promo_image_url'] = $cimg;
                        $snap['keyna_offers'][$i]['newsletter_image_url'] = $cimg;
                    }
                    break;
                }
            }
        }
        $saved = PfNewsletter::codes();
        $hidden = array();
        try {
            $raw = PfNewsletter::load();
            $hidden = is_array($raw['hidden_offers'] ?? null) ? $raw['hidden_offers'] : array();
        } catch (Throwable $e) {
            $hidden = array();
        }
        $saved = array_values(array_filter($saved, static function ($row) use ($hidden) {
            if (!is_array($row)) {
                return false;
            }
            foreach (array($row['id'] ?? '', $row['code'] ?? '', $row['source_id'] ?? '') as $id) {
                if ($id !== '' && in_array((string) $id, $hidden, true)) {
                    return false;
                }
            }
            return true;
        }));
        foreach ($saved as $i => $row) {
            $img = trim((string) ($row['promo_image_url'] ?? $row['newsletter_image_url'] ?? $row['image_url'] ?? ''));
            if ($img !== '') {
                $img = $pfNlFreshImage($img);
            }
            $saved[$i]['image_url'] = $img;
            $saved[$i]['promo_image_url'] = $img;
            $saved[$i]['newsletter_image_url'] = $img;
        }
        $snap['codes'] = $saved;
        PfNewsletter::purgeInvalidSubscribers();
        $subs = array_values(array_filter(PfNewsletter::all(), static function ($row): bool {
            return is_array($row) && PfNewsletter::isSendableEmail((string) ($row['email'] ?? ''));
        }));
        $snap['subscribers'] = $subs;
        $snap['count'] = count($subs);
        return $snap;
    };
    try {
        if ($ajax === 'newsletter_list') {
            echo json_encode($pfNlSnapshot(), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'newsletter_code_generate') {
            $style = strtolower(trim((string) ($_POST['style'] ?? 'alpha')));
            $code = ($style === 'cp') ? PfNewsletter::generateCode() : PfNewsletter::generateAlphaCode(7);
            echo json_encode(array('success' => true, 'code' => $code), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'newsletter_delete') {
            $ok = PfNewsletter::deleteSubscriber(trim((string) ($_POST['id'] ?? '')));
            echo json_encode(array_merge($pfNlSnapshot(), array('success' => $ok, 'message' => $ok ? 'Abonné retiré.' : 'Abonné introuvable.')), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'newsletter_code_delete') {
            $id = trim((string) ($_POST['id'] ?? ''));
            $ok = PfNewsletter::hideOffer($id);
            echo json_encode(array_merge($pfNlSnapshot(), array(
                'success' => $ok,
                'message' => $ok ? 'Offre retirée.' : 'Offre introuvable.',
            )), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'newsletter_code_create') {
            $res = PfNewsletter::createCode(
                (string) ($_POST['code'] ?? ''),
                (string) ($_POST['text'] ?? ''),
                $who,
                isset($_FILES['image']) && is_array($_FILES['image']) ? $_FILES['image'] : null,
                (string) ($_POST['button_label'] ?? ''),
                (string) ($_POST['button_url'] ?? ''),
                (string) ($_POST['image_url'] ?? ''),
                (string) ($_POST['kind'] ?? 'newsletter'),
                (string) ($_POST['source_id'] ?? '')
            );
            echo json_encode(array_merge($pfNlSnapshot(), array(
                'success' => !empty($res['ok']),
                'message' => (string) ($res['message'] ?? ''),
            )), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'newsletter_send') {
            @set_time_limit(120);
            $buttons = array();
            for ($i = 1; $i <= 3; $i++) {
                $buttons[] = array(
                    'label' => (string) ($_POST['btn' . $i . '_label'] ?? ''),
                    'url' => (string) ($_POST['btn' . $i . '_url'] ?? ''),
                );
            }
            $newWave = !empty($_POST['new_wave']) && in_array((string) $_POST['new_wave'], array('1', 'true', 'on'), true);
            $res = PfNewsletter::sendCampaign(
                (string) ($_POST['subject'] ?? ''),
                (string) ($_POST['body'] ?? ''),
                trim((string) ($_POST['code_id'] ?? '')),
                $who,
                $buttons,
                null,
                (int) ($_POST['offset'] ?? 0),
                trim((string) ($_POST['job_id'] ?? '')),
                $newWave,
                trim((string) ($_POST['test_email'] ?? '')),
                trim((string) ($_POST['code_text'] ?? '')),
                trim((string) ($_POST['code_button_label'] ?? '')),
                trim((string) ($_POST['code_button_url'] ?? '')),
                trim((string) ($_POST['custom_code'] ?? '')),
                trim((string) ($_POST['code_kind'] ?? '')),
                trim((string) ($_POST['code_image'] ?? ''))
            );
            echo json_encode(array(
                'success' => !empty($res['ok']),
                'message' => (string) ($res['message'] ?? ''),
                'sent' => (int) ($res['sent'] ?? 0),
                'sent_total' => (int) ($res['sent_total'] ?? $res['sent'] ?? 0),
                'remaining' => (int) ($res['remaining'] ?? 0),
                'total' => (int) ($res['total'] ?? 0),
                'offset' => (int) ($res['offset'] ?? 0),
                'done' => !empty($res['done']),
                'need_continue' => !empty($res['need_continue']),
                'job_id' => (string) ($res['job_id'] ?? ''),
                'batch_limit' => (int) ($res['batch_limit'] ?? 12),
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'newsletter_send_cancel') {
            PfNewsletter::clearProgress();
            echo json_encode(array(
                'success' => true,
                'message' => 'Envoi interrompu.',
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Action inconnue.'), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$pageTitle = 'Newsletter';
$pageSub = 'Abonnés, codes promo et e-mails';
$pageNav = 'marketing';
$pageMktChannel = 'newsletter';
require __DIR__ . '/layout/header.php';
?>
<style>
.app-content{padding:0!important;background:#0b1230}
.nl-sky{position:relative;min-height:calc(100vh - 72px);overflow:hidden;padding:.85rem 1rem 1.6rem;background:#071018}
.nl-sky-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none;background:#071018}
.nl-sky:after{content:'';position:absolute;inset:0;z-index:1;pointer-events:none;background:linear-gradient(180deg,rgba(7,16,24,.28),rgba(7,16,24,.18) 40%,rgba(7,16,24,.35))}
.nl-stars{position:absolute;inset:0;pointer-events:none;z-index:1}
.nl-star{position:absolute;width:3px;height:3px;border-radius:999px;background:#fff;box-shadow:0 0 8px #fff,0 0 16px rgba(255,255,255,.7);animation:nlTwinkle 2.4s ease-in-out infinite}
@keyframes nlTwinkle{0%,100%{opacity:.25;transform:scale(.7)}50%{opacity:1;transform:scale(1.35)}}
.nl-wrap{position:relative;z-index:2;max-width:920px;margin:0 auto;display:flex;flex-direction:column;gap:.65rem}
.nl-toolbar{display:flex;justify-content:flex-end;gap:.4rem}
.nl-toggle{border:1px solid #cbd5e1;background:#fff;color:#0b3d6e;border-radius:.7rem;padding:.4rem .75rem;font-weight:850;cursor:pointer;font-size:.78rem;display:inline-flex;align-items:center;gap:.4rem}
.nl-toggle.is-on{background:#0b3d6e;color:#fff;border-color:#0b3d6e}
.nl-card{background:#fff;border:1px solid #e2e8f0;border-radius:1rem;padding:.7rem .9rem;box-shadow:0 8px 22px rgba(15,40,80,.06)}
.nl-card-head{display:flex;align-items:center;justify-content:space-between;gap:.65rem;cursor:pointer;user-select:none}
.nl-card h3{margin:0;color:#0b3d6e;font-size:1.02rem;font-weight:900;display:flex;align-items:center;gap:.4rem}
.nl-fold{border:0;background:#f1f5f9;color:#0b3d6e;width:2.1rem;height:2.1rem;border-radius:.65rem;cursor:pointer;flex-shrink:0}
.nl-card.is-closed .nl-body{display:none}
.nl-card.is-closed{padding:.55rem .9rem}
.nl-body{margin-top:.55rem}
.nl-card .sub{margin:0 0 .65rem;color:#64748b;font-size:.8rem}
.nl-stat{display:inline-flex;align-items:center;gap:.4rem;background:#fef2f2;color:#b91c1c;border-radius:999px;padding:.28rem .7rem;font-weight:850;font-size:.82rem}
.nl-fields label{display:block;font-size:.72rem;font-weight:800;color:#0b3d6e;margin:.4rem 0 .2rem}
.nl-fields input,.nl-fields select,.nl-fields textarea{width:100%;border:1.5px solid #e2e8f0;border-radius:.65rem;padding:.5rem .7rem;font-weight:700}
.nl-fields textarea{min-height:5.5rem;resize:vertical}
.nl-row-2{display:grid;grid-template-columns:1fr 1fr;gap:.55rem}
.nl-btn{border:0;border-radius:.7rem;padding:.5rem .9rem;font-weight:850;cursor:pointer;background:#0b3d6e;color:#fff;display:inline-flex;align-items:center;gap:.4rem}
.nl-btn:disabled{opacity:.7;cursor:wait}
.nl-btn .spin{width:.9rem;height:.9rem;border:2px solid rgba(255,255,255,.35);border-top-color:#fff;border-radius:999px;animation:nlSpin .7s linear infinite}
@keyframes nlSpin{to{transform:rotate(360deg)}}
.nl-toast-veil{position:fixed;inset:0;z-index:90;display:none;align-items:center;justify-content:center;background:rgba(7,18,48,.28);backdrop-filter:blur(4px)}
.nl-toast-veil.is-on{display:flex}
.nl-toast-card{background:linear-gradient(180deg,#ecfdf5,#d1fae5);border:1.5px solid #6ee7b7;color:#065f46;border-radius:1.15rem;padding:1.1rem 1.25rem;min-width:16rem;max-width:22rem;box-shadow:0 18px 40px rgba(16,185,129,.25);text-align:center;font-weight:850;animation:nlPop .3s ease}
.nl-toast-card.err{background:linear-gradient(180deg,#fef2f2,#fee2e2);border-color:#fca5a5;color:#991b1b;box-shadow:0 18px 40px rgba(239,68,68,.18)}
.nl-toast-card i{display:inline-flex;width:2.3rem;height:2.3rem;border-radius:999px;align-items:center;justify-content:center;background:#10b981;color:#fff;margin-bottom:.45rem}
.nl-toast-card.err i{background:#ef4444}
.nl-toast-card strong{display:block;font-size:1.02rem}
.nl-toast-card span{display:block;margin-top:.25rem;font-size:.78rem;opacity:.85}
@keyframes nlPop{from{opacity:0;transform:translateY(8px) scale(.96)}to{opacity:1;transform:none}}
.nl-flag{width:20px;height:14px;min-width:20px;max-width:20px;object-fit:cover;border-radius:2px;display:inline-block;vertical-align:middle;margin:0;box-shadow:0 0 0 1px rgba(15,23,42,.18);flex-shrink:0;pointer-events:none;-webkit-user-drag:none}
.nl-offer-dd{position:relative}
.nl-offer-btn{width:100%;text-align:left;border:1.5px solid #e2e8f0;border-radius:.65rem;padding:.5rem .7rem;font-weight:700;background:#fff;cursor:pointer;display:flex;align-items:center;gap:.45rem;min-height:2.5rem}
.nl-offer-btn span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.nl-offer-menu{position:absolute;left:0;right:0;top:calc(100% + .3rem);z-index:12;background:#fff;border:1px solid #e2e8f0;border-radius:.75rem;max-height:14rem;overflow:auto;box-shadow:0 12px 28px rgba(15,23,42,.14);display:none}
.nl-offer-menu.is-open{display:block}
.nl-offer-item{display:flex;align-items:center;gap:.5rem;width:100%;border:0;background:#fff;padding:.55rem .7rem;cursor:pointer;text-align:left;font-weight:700;font-size:.82rem;color:#0b3d6e}
.nl-offer-item:hover,.nl-offer-item.is-on{background:#f0f9ff}
.nl-offer-item img.nl-flag{margin:0}
.nl-offer-line{display:flex;align-items:stretch;width:100%}
.nl-offer-line .nl-offer-item{flex:1;min-width:0}
.nl-offer-del{flex-shrink:0;width:2.1rem;border:0;background:transparent;color:#94a3b8;cursor:pointer}
.nl-offer-del:hover{color:#b91c1c;background:#fef2f2}
.nl-add-btn{margin-top:.45rem;border:1.5px dashed #cbd5e1;background:#fff;color:#0b3d6e;border-radius:.7rem;padding:.4rem .75rem;font-weight:800;font-size:.78rem;cursor:pointer;display:inline-flex;align-items:center;gap:.35rem}
.nl-btn-block[hidden]{display:none!important}
.nl-offer-thumb{width:28px;height:20px;min-width:28px;object-fit:cover;border-radius:3px;flex-shrink:0;background:#e2e8f0;pointer-events:none}
.nl-offer-preview{margin:.55rem 0 .15rem;display:flex;align-items:center;gap:.65rem;padding:.45rem;border:1px dashed #cbd5e1;border-radius:.75rem;background:#f8fafc}
.nl-offer-preview[hidden]{display:none!important}
.nl-offer-preview img{width:88px;height:56px;object-fit:cover;border-radius:.5rem;flex-shrink:0;background:#e2e8f0}
.nl-offer-preview span{font-size:.75rem;font-weight:750;color:#475569}
.nl-code-gen{display:flex;gap:.35rem;align-items:stretch}
.nl-code-gen input{flex:1;min-width:0}
.nl-code-gen .nl-btn{flex-shrink:0}
.nl-mode{display:grid;grid-template-columns:1fr 1fr;gap:.55rem;margin:.7rem 0 .4rem}
.nl-mode-btn{position:relative;display:flex;align-items:center;justify-content:center;gap:.45rem;min-height:2.85rem;padding:.55rem .7rem;border:1.5px solid #e2e8f0;border-radius:.9rem;background:#fff;color:#0b3d6e;font-weight:850;font-size:.84rem;cursor:pointer;text-align:center;white-space:nowrap}
.nl-mode-btn input{position:absolute;opacity:0;pointer-events:none}
.nl-mode-btn i{color:#64748b}
.nl-mode-btn.is-on{border-color:#0b3d6e;background:#0b3d6e;color:#fff;box-shadow:0 8px 18px rgba(11,61,110,.18)}
.nl-mode-btn.is-on i{color:#fff}
.nl-photo-box{margin:.65rem 0 .2rem;padding:.75rem;border:1.5px dashed #93c5fd;border-radius:.9rem;background:#eff6ff}
.nl-photo-box[hidden]{display:none!important}
.nl-photo-box label.nl-photo-title{display:block;font-size:.72rem;font-weight:800;color:#0b3d6e;margin:0 0 .45rem}
.nl-photo-drop{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.35rem;min-height:7.2rem;border:1.5px dashed #bfdbfe;border-radius:.75rem;background:#fff;cursor:pointer;padding:.7rem;text-align:center;color:#334155;font-weight:750;font-size:.8rem}
.nl-photo-drop:hover{border-color:#0b3d6e;background:#f8fafc}
.nl-photo-drop img{max-width:100%;max-height:9rem;border-radius:.55rem;object-fit:contain}
.nl-progress{margin-top:.7rem;padding:.75rem .8rem;border-radius:.85rem;background:#0b1230;color:#fff}
.nl-progress[hidden]{display:none!important}
.nl-progress-title{font-weight:900;font-size:.82rem;margin-bottom:.45rem}
.nl-progress-bar{height:.55rem;border-radius:999px;background:rgba(255,255,255,.18);overflow:hidden}
.nl-progress-bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,#22d3ee,#34d399,#fbbf24);transition:width .35s ease}
.nl-progress-meta{display:flex;justify-content:space-between;gap:.5rem;margin-top:.4rem;font-size:.75rem;font-weight:750;opacity:.9}
.nl-lot-veil{position:fixed;inset:0;z-index:92;display:none;align-items:center;justify-content:center;background:rgba(7,18,48,.4);backdrop-filter:blur(5px);padding:1rem}
.nl-lot-veil.is-on{display:flex}
.nl-lot-card{background:#fff;border-radius:1.15rem;padding:1.15rem 1.2rem;max-width:26rem;width:100%;box-shadow:0 20px 46px rgba(2,12,27,.28);text-align:center}
.nl-lot-card h4{margin:0 0 .35rem;color:#0b3d6e;font-size:1.05rem}
.nl-lot-card p{margin:0 0 .85rem;color:#475569;font-size:.84rem;font-weight:650}
.nl-lot-timer{font-weight:900;color:#0d9488;margin-bottom:.75rem}
.nl-lot-actions{display:flex;flex-wrap:wrap;gap:.45rem;justify-content:center}
.nl-lot-actions .nl-btn.cancel{background:#fee2e2;color:#b91c1c}
.nl-btn.secondary{background:#e2e8f0;color:#0f172a}
.nl-btn.send{background:linear-gradient(135deg,#e61e25,#b91c1c)}
.nl-actions{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.65rem}
.nl-list{max-height:calc(5 * 2.7rem);overflow:auto;border:1px solid #e2e8f0;border-radius:.75rem}
.nl-item{display:flex;justify-content:space-between;gap:.5rem;padding:.5rem .7rem;border-bottom:1px solid #f1f5f9;font-size:.82rem}
.nl-item b{color:#0b3d6e}
.nl-item span{color:#64748b;font-weight:700}
.nl-status{min-height:1.1em;font-weight:800;font-size:.82rem;margin-top:.5rem}
.nl-status.ok{color:#047857}.nl-status.err{color:#b91c1c}
@media(max-width:800px){
  .nl-row-2{grid-template-columns:1fr}
  .nl-flag{width:22px;height:16px;min-width:22px;max-width:22px}
  .nl-offer-btn{min-height:2.7rem}
  .nl-offer-menu{max-height:16rem;-webkit-overflow-scrolling:touch}
  .nl-mode{grid-template-columns:1fr}
  .nl-mode-btn{white-space:normal}
}
</style>
<section class="nl-sky" id="view-newsletter">
  <video class="nl-sky-video" autoplay muted loop playsinline preload="auto" aria-hidden="true">
    <source src="https://paisiblefly.com/univer-2.mp4" type="video/mp4" />
  </video>
  <div class="nl-stars" id="nl-stars"></div>
  <div class="nl-wrap">
  <div class="nl-toolbar">
    <button type="button" class="nl-toggle" id="nl-expand-all"><i class="fa-solid fa-up-right-and-down-left-from-center"></i> Afficher tout</button>
    <button type="button" class="nl-toggle" id="nl-collapse-all"><i class="fa-solid fa-down-left-and-up-right-to-center"></i> Réduire</button>
  </div>
  <div class="nl-card is-closed" data-nl-part="1">
    <div class="nl-card-head" data-nl-fold>
      <h3>1 · Offre / code</h3>
      <button type="button" class="nl-fold" aria-label="Ouvrir"><i class="fa-solid fa-chevron-down"></i></button>
    </div>
    <div class="nl-body">
    <div class="nl-fields">
      <div class="nl-row-2">
        <div>
          <label>Offre spécial :</label>
          <input type="hidden" id="nl-code-pick" value="" />
          <div class="nl-offer-dd" data-offer-dd="nl-code-pick">
            <button type="button" class="nl-offer-btn" id="nl-code-pick-btn"><span>— Aucune —</span></button>
            <div class="nl-offer-menu" id="nl-code-pick-menu"></div>
          </div>
        </div>
        <div>
          <label for="nl-custom-code">Code généré</label>
          <div class="nl-code-gen">
            <input type="text" id="nl-custom-code" maxlength="32" value="" placeholder="Cliquez sur ✨ pour générer" autocomplete="off" />
            <button type="button" class="nl-btn secondary" id="nl-custom-gen" title="Générer un code"><i class="fa-solid fa-wand-magic-sparkles"></i></button>
          </div>
        </div>
      </div>
      <div class="nl-offer-preview" id="nl-offer-preview" hidden>
        <img id="nl-offer-preview-img" alt="Image de l’offre" />
        <span>Image actuelle de l’offre — mise à jour en direct.</span>
      </div>
      <div class="nl-photo-box" id="nl-photo-box" hidden>
        <label class="nl-photo-title">Photo à coller dans le mail avec ce code</label>
        <label class="nl-photo-drop" for="nl-code-image">
          <input type="file" id="nl-code-image" accept="image/jpeg,image/png,image/webp,image/gif" hidden />
          <i class="fa-solid fa-image" id="nl-photo-icon"></i>
          <span id="nl-photo-hint">Cliquez pour ajouter une photo (max. 3 Mo)</span>
          <img id="nl-photo-preview" alt="Aperçu" hidden />
        </label>
      </div>
      <label for="nl-code-text">Texte sous le code</label>
      <textarea id="nl-code-text" rows="2" placeholder="Ex. -15 % jusqu’au 31 août."></textarea>
      <div class="nl-row-2">
        <div>
          <label for="nl-code-btn-label">Bouton — libellé</label>
          <input type="text" id="nl-code-btn-label" placeholder="Réserver" />
        </div>
        <div>
          <label for="nl-code-btn-url">Bouton — lien</label>
          <input type="url" id="nl-code-btn-url" placeholder="https://…" />
        </div>
      </div>
      <div class="nl-actions">
        <button type="button" class="nl-btn" id="nl-offer-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
      </div>
    </div>
    </div>
  </div>
  <div class="nl-card is-closed" data-nl-part="2">
    <div class="nl-card-head" data-nl-fold>
      <h3>2 · Rédiger et envoyer</h3>
      <button type="button" class="nl-fold" aria-label="Ouvrir"><i class="fa-solid fa-chevron-down"></i></button>
    </div>
    <div class="nl-body">
    <div class="nl-fields">
      <label>Offre enregistrée</label>
      <input type="hidden" id="nl-send-offer" value="" />
      <div class="nl-offer-dd" data-offer-dd="nl-send-offer">
        <button type="button" class="nl-offer-btn" id="nl-send-offer-btn"><span>— Aucune —</span></button>
        <div class="nl-offer-menu" id="nl-send-offer-menu"></div>
      </div>
      <div class="nl-offer-preview" id="nl-send-preview" hidden>
        <img id="nl-send-preview-img" alt="Photo de l’offre" />
        <span>Cette offre et sa photo partiront dans le mail.</span>
      </div>
      <div class="nl-mode">
        <label class="nl-mode-btn"><input type="radio" name="nl-mode" value="test" /><i class="fa-solid fa-flask"></i><span>Faire un test</span></label>
        <label class="nl-mode-btn"><input type="radio" name="nl-mode" value="all" /><i class="fa-solid fa-users"></i><span>Envoyer à tout le monde</span></label>
      </div>
      <p class="sub" id="nl-mode-hint">Choisissez un test (tayler@paisiblefly.com) ou l’envoi à toute la base.</p>
      <label for="nl-subject">Objet</label>
      <input type="text" id="nl-subject" maxlength="180" placeholder="Offre exclusive Paisible Fly" />
      <label for="nl-body">Message</label>
      <textarea id="nl-body" placeholder="Écrivez votre message. Le prénom sera ajouté automatiquement."></textarea>
      <div id="nl-btn-wrap">
        <div class="nl-row-2 nl-btn-block" data-nl-btn="1">
          <div><label>Bouton 1 libellé</label><input type="text" id="nl-btn1-label" /></div>
          <div><label>Bouton 1 lien</label><input type="url" id="nl-btn1-url" /></div>
        </div>
        <div class="nl-row-2 nl-btn-block" data-nl-btn="2" hidden>
          <div><label>Bouton 2 libellé</label><input type="text" id="nl-btn2-label" /></div>
          <div><label>Bouton 2 lien</label><input type="url" id="nl-btn2-url" /></div>
        </div>
        <div class="nl-row-2 nl-btn-block" data-nl-btn="3" hidden>
          <div><label>Bouton 3 libellé</label><input type="text" id="nl-btn3-label" /></div>
          <div><label>Bouton 3 lien</label><input type="url" id="nl-btn3-url" /></div>
        </div>
        <button type="button" class="nl-add-btn" id="nl-add-btn"><i class="fa-solid fa-plus"></i> Ajouter un bouton</button>
      </div>
      <div class="nl-actions">
        <button type="button" class="nl-btn send" id="nl-send"><i class="fa-solid fa-paper-plane"></i> Envoyer</button>
        <button type="button" class="nl-btn secondary" id="nl-cancel">Interrompre</button>
      </div>
      <p class="nl-status" id="nl-status"></p>
      <div class="nl-progress" id="nl-progress" hidden>
        <div class="nl-progress-title" id="nl-progress-title">Envoi en cours</div>
        <div class="nl-progress-bar"><i id="nl-progress-fill"></i></div>
        <div class="nl-progress-meta">
          <span id="nl-progress-pct">0 %</span>
          <span id="nl-progress-count">0 / 0</span>
        </div>
      </div>
    </div>
    </div>
  </div>
  <div class="nl-card is-closed" data-nl-part="3">
    <div class="nl-card-head" data-nl-fold>
      <h3>3 · Abonnés <span class="nl-stat" style="margin-left:.35rem"><i class="fa-solid fa-users"></i> <span id="nl-count">0</span></span></h3>
      <button type="button" class="nl-fold" aria-label="Ouvrir"><i class="fa-solid fa-chevron-down"></i></button>
    </div>
    <div class="nl-body">
    <p class="sub">5 visibles — faites défiler pour le reste.</p>
    <div class="nl-list" id="nl-list"></div>
    </div>
  </div>
  </div>
  <div class="nl-toast-veil" id="nl-toast" hidden>
    <div class="nl-toast-card" id="nl-toast-card">
      <i class="fa-solid fa-circle-check"></i>
      <strong id="nl-toast-title">Offre enregistrée</strong>
      <span id="nl-toast-sub">Votre offre a bien été enregistrée.</span>
    </div>
  </div>
  <div class="nl-lot-veil" id="nl-lot-veil">
    <div class="nl-lot-card">
      <h4>Lot envoyé</h4>
      <p id="nl-lot-msg">Validez le passage au lot suivant.</p>
      <div class="nl-lot-timer" id="nl-lot-timer">15 s</div>
      <div class="nl-lot-actions">
        <button type="button" class="nl-btn cancel" id="nl-lot-cancel">Annuler l’envoi de ce lot</button>
        <button type="button" class="nl-btn" id="nl-lot-ok">Accepter et continuer</button>
      </div>
    </div>
  </div>
</section>
<script>
(function () {
  function $(id){ return document.getElementById(id); }
  function esc(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  function sleep(ms){ return new Promise(function(r){ setTimeout(r, ms); }); }
  function parseNlJson(t) {
    t = String(t||'').replace(/^\uFEFF/, '').trim();
    if (!t) return null;
    try { return JSON.parse(t); } catch(_) {}
    var a=t.indexOf('{'), b=t.lastIndexOf('}');
    if (a>=0&&b>a) try { return JSON.parse(t.slice(a,b+1)); } catch(e){}
    return null;
  }
  async function postNl(action, fields, tries) {
    var fd = new FormData();
    fd.append('ajax', action);
    Object.keys(fields||{}).forEach(function(k){
      var v = fields[k];
      if (v instanceof File) fd.append(k, v, v.name);
      else fd.append(k, v==null?'':String(v));
    });
    tries = tries || 0;
    try {
      var res = await fetch('/newsletter.php', { method:'POST', body:fd, credentials:'same-origin', cache:'no-store' });
      var t = await res.text();
      var data = parseNlJson(t);
      if (data) return data;
      if (tries < 1 && action === 'newsletter_send') {
        await sleep(res.status === 429 ? 15000 : 4000);
        return postNl(action, fields, tries + 1);
      }
      return { success:false, message: res.status === 429 ? 'Serveur occupé (429). Réessayez dans une minute.' : 'Réponse invalide.' };
    } catch (_) {
      if (tries < 1 && action === 'newsletter_send') {
        await sleep(8000);
        return postNl(action, fields, tries + 1);
      }
      return { success:false, message:'Erreur réseau.' };
    }
  }
  function offerCountry(text) {
    var t = String(text||'').toLowerCase();
    var map = [
      ['turquie','tr','🇹🇷'],['turkey','tr','🇹🇷'],
      ['suisse','ch','🇨🇭'],['switzerland','ch','🇨🇭'],
      ['canada','ca','🇨🇦'],['espagne','es','🇪🇸'],['spain','es','🇪🇸'],
      ['france','fr','🇫🇷'],['belgique','be','🇧🇪'],['grèce','gr','🇬🇷'],['grece','gr','🇬🇷'],
      ['états-unis','us','🇺🇸'],['etats-unis','us','🇺🇸'],['usa','us','🇺🇸'],
      ['brésil','br','🇧🇷'],['bresil','br','🇧🇷'],['malaisie','my','🇲🇾'],
      ['italie','it','🇮🇹'],['allemagne','de','🇩🇪'],['portugal','pt','🇵🇹'],
      ['maroc','ma','🇲🇦'],['tunisie','tn','🇹🇳'],['rwanda','rw','🇷🇼'],
      ['norvège','no','🇳🇴'],['norvege','no','🇳🇴'],['norway','no','🇳🇴']
    ];
    for (var i=0;i<map.length;i++) {
      if (t.indexOf(map[i][0]) >= 0) return map[i];
    }
    return null;
  }
  function offerAbout(r) {
    var about = String((r&& (r.text||r.label||r.title))||'').replace(/\s+/g,' ').trim();
    if (!about) about = 'Offre spéciale';
    if (about.length > 72) about = about.slice(0, 70) + '…';
    return about;
  }
  function isCpCode(c) {
    return /^CP-\d{1,3}-\d{1,3}$/i.test(String(c||'').trim());
  }
  function offerLabel(r) {
    var code = String((r&&r.code)||'').trim();
    if (code && !isCpCode(code) && String((r&&r.cp_code)||'').trim()) code = String(r.cp_code);
    var about = offerAbout(r);
    return (code ? (code + ' — ') : '') + about;
  }
  function flagImg(text) {
    var c = offerCountry(text);
    if (!c) return '';
    return '<img class="nl-flag" src="https://flagcdn.com/w40/'+c[1]+'.png" srcset="https://flagcdn.com/w80/'+c[1]+'.png 2x" width="20" height="14" alt="" loading="lazy">';
  }
  var nlOfferRows = {};
  function offerImage(r) {
    return String((r && (r.promo_image_url || r.newsletter_image_url || r.image_url)) || '').trim();
  }
  function mergeOffers(a, b) {
    var map = [];
    function score(r) {
      return (offerImage(r) ? 4 : 0) + (isCpCode(r && r.code) ? 3 : 0) + (String((r && r.code) || '') ? 1 : 0);
    }
    function textKey(r) {
      return offerAbout(r).toLowerCase().replace(/[^a-z0-9àâäéèêëïîôùüç]+/gi, ' ').trim();
    }
    function consider(r) {
      if (!r) return;
      var keys = [String(r.id || ''), String(r.source_id || ''), String(r.code || ''), textKey(r)];
      var idx = -1;
      for (var i = 0; i < map.length; i++) {
        var e = map[i];
        var ek = [String(e.id || ''), String(e.source_id || ''), String(e.code || ''), textKey(e)];
        var hit = keys.some(function(k){ return k && ek.indexOf(k) >= 0; });
        if (hit) { idx = i; break; }
      }
      if (idx < 0) map.push(r);
      else if (score(r) > score(map[idx])) {
        var keep = Object.assign({}, map[idx], r);
        if (!isCpCode(r.code) && isCpCode(map[idx].code)) keep.code = map[idx].code;
        if (!offerImage(r) && offerImage(map[idx])) {
          keep.image_url = offerImage(map[idx]);
          keep.promo_image_url = keep.image_url;
        }
        map[idx] = keep;
      } else {
        var cur = map[idx];
        if (!isCpCode(cur.code) && isCpCode(r.code)) cur.code = r.code;
        if (!offerImage(cur) && offerImage(r)) {
          cur.image_url = offerImage(r);
          cur.promo_image_url = cur.image_url;
        }
        map[idx] = cur;
      }
    }
    (a || []).forEach(consider);
    (b || []).forEach(consider);
    return map;
  }
  function offerThumb(r) {
    var src = offerImage(r);
    if (!src) return '';
    return '<img class="nl-offer-thumb" src="'+esc(src)+'" alt="" width="28" height="20" loading="lazy">';
  }
  function setPreviewBox(boxId, imgId, r) {
    var box = $(boxId);
    var img = $(imgId);
    if (!box || !img) return;
    var src = r ? offerImage(r) : '';
    if (!src) {
      box.hidden = true;
      img.removeAttribute('src');
      return;
    }
    img.src = src + (src.indexOf('?') >= 0 ? '&' : '?') + 't=' + Date.now();
    box.hidden = false;
  }
  function setOfferPreview(r) { setPreviewBox('nl-offer-preview', 'nl-offer-preview-img', r); }
  function setSendPreview(r) { setPreviewBox('nl-send-preview', 'nl-send-preview-img', r); }
  function applyPickedOffer(r) {
    if (!r) {
      setOfferPreview(null);
      return;
    }
    if (r.text) $('nl-code-text').value = String(r.text);
    if (r.button_label) $('nl-code-btn-label').value = String(r.button_label);
    if (r.button_url) $('nl-code-btn-url').value = String(r.button_url);
    var code = String(r.code||'').trim();
    $('nl-custom-code').value = isCpCode(code) ? code : '';
    setOfferPreview(r);
    if (!offerImage(r)) {
      resetPhotoBox();
      showPhotoBox(true);
    } else {
      showPhotoBox(false);
    }
  }
  function fillOfferMenu(hiddenId, rows) {
    var hidden = $(hiddenId);
    var btn = $(hiddenId+'-btn');
    var menu = $(hiddenId+'-menu');
    if (!hidden || !btn || !menu) return;
    nlOfferRows[hiddenId] = rows || [];
    var cur = hidden.value;
    var html = '<button type="button" class="nl-offer-item" data-val="">— Aucune —</button>';
    nlOfferRows[hiddenId].forEach(function(r){
      var val = String(r.id||r.code||'');
      var lab = offerLabel(r);
      var inner = offerThumb(r)+flagImg(lab)+'<span>'+esc(lab)+'</span>';
      if (hiddenId === 'nl-send-offer') {
        html += '<div class="nl-offer-line"><button type="button" class="nl-offer-item'+(val===cur?' is-on':'')+'" data-val="'+esc(val)+'">'+inner+'</button><button type="button" class="nl-offer-del" data-del="'+esc(val)+'" title="Retirer cette offre"><i class="fa-solid fa-xmark"></i></button></div>';
      } else {
        html += '<button type="button" class="nl-offer-item'+(val===cur?' is-on':'')+'" data-val="'+esc(val)+'">'+inner+'</button>';
      }
    });
    menu.innerHTML = html;
    var picked = nlOfferRows[hiddenId].find(function(r){ return String(r.id||r.code||'')===cur; });
    btn.innerHTML = picked
      ? (offerThumb(picked)+flagImg(offerLabel(picked))+'<span>'+esc(offerLabel(picked))+'</span>')
      : '<span>— Aucune —</span>';
    if (hiddenId === 'nl-code-pick') setOfferPreview(picked || null);
    if (hiddenId === 'nl-send-offer') setSendPreview(picked || null);
    if (!btn.dataset.bound) {
      btn.dataset.bound = '1';
      btn.addEventListener('click', function(e){
        e.preventDefault();
        e.stopPropagation();
        var open = menu.classList.contains('is-open');
        if (!open) {
          loadList().then(function(){
            $(hiddenId+'-menu').classList.add('is-open');
          });
        } else {
          menu.classList.remove('is-open');
        }
      });
      menu.addEventListener('click', function(e){
        var del = e.target.closest('.nl-offer-del');
        if (del) {
          e.preventDefault();
          e.stopPropagation();
          var did = del.getAttribute('data-del')||'';
          if (!did) return;
          postNl('newsletter_code_delete', { id: did }).then(function(data){
            if (hidden.value === did) hidden.value = '';
            paint(data);
            if (data && data.success) showToast(true, 'Offre retirée', 'Cette offre a été retirée de la liste.');
            else showToast(false, 'Impossible de retirer', (data && data.message) || '');
          });
          return;
        }
        var item = e.target.closest('.nl-offer-item');
        if (!item) return;
        hidden.value = item.getAttribute('data-val')||'';
        menu.classList.remove('is-open');
        fillOfferMenu(hiddenId, nlOfferRows[hiddenId]);
        var row = nlOfferRows[hiddenId].find(function(r){ return String(r.id||r.code||'')===hidden.value; });
        if (hiddenId === 'nl-code-pick') {
          if (!row) {
            setOfferPreview(null);
          } else {
            applyPickedOffer(row);
            showPhotoBox(false);
            resetPhotoBox();
          }
        }
        if (hiddenId === 'nl-send-offer') setSendPreview(row || null);
      });
    }
  }
  var toastTimer = null;
  function hideToast() {
    var veil = $('nl-toast');
    if (veil) { veil.hidden = true; veil.classList.remove('is-on'); }
    if (toastTimer) { clearTimeout(toastTimer); toastTimer = null; }
  }
  function showToast(ok, title, sub, sticky) {
    var veil = $('nl-toast');
    var card = $('nl-toast-card');
    var ic = card && card.querySelector('i');
    if (!veil || !card) return;
    card.className = 'nl-toast-card'+(ok?'':' err');
    if (ic) ic.className = ok ? 'fa-solid fa-circle-check' : 'fa-solid fa-circle-xmark';
    if ($('nl-toast-title')) $('nl-toast-title').textContent = title;
    if ($('nl-toast-sub')) $('nl-toast-sub').textContent = sub || '';
    veil.hidden = false;
    veil.classList.add('is-on');
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = sticky ? null : setTimeout(hideToast, 12000);
  }
  function paint(data) {
    var subs = (data && data.subscribers) || [];
    if ($('nl-count')) $('nl-count').textContent = String(data && data.count != null ? data.count : subs.length);
    fillOfferMenu('nl-code-pick', data && data.keyna_offers);
    fillOfferMenu('nl-send-offer', (data && data.codes) || []);
    var list = $('nl-list');
    if (list) {
      if (!subs.length) list.innerHTML = '<div class="nl-item"><span>Aucun abonné.</span></div>';
      else list.innerHTML = subs.map(function(s){
        return '<div class="nl-item"><div><b>'+esc(s.prenom||s.nom||s.email||'')+'</b><div>'+esc(s.email||'')+'</div></div><span>'+esc(s.source||'')+'</span></div>';
      }).join('');
    }
  }
  async function loadList() {
    var data = await postNl('newsletter_list', {});
    paint(data);
  }
  function showPhotoBox(on) {
    var box = $('nl-photo-box');
    if (!box) return;
    box.hidden = !on;
    if (on && box.scrollIntoView) box.scrollIntoView({ behavior:'smooth', block:'nearest' });
  }
  function resetPhotoBox() {
    var input = $('nl-code-image');
    var prev = $('nl-photo-preview');
    var hint = $('nl-photo-hint');
    var ico = $('nl-photo-icon');
    if (input) input.value = '';
    if (prev) { prev.hidden = true; prev.removeAttribute('src'); }
    if (hint) hint.hidden = false;
    if (ico) ico.hidden = false;
  }
  $('nl-custom-gen').addEventListener('click', async function(){
    var data = await postNl('newsletter_code_generate', { style:'cp' });
    if (data && data.code) {
      $('nl-custom-code').value = data.code;
      resetPhotoBox();
      showPhotoBox(true);
    }
  });
  if ($('nl-code-image')) {
    $('nl-code-image').addEventListener('change', function(){
      var f = this.files && this.files[0];
      var prev = $('nl-photo-preview');
      var hint = $('nl-photo-hint');
      var ico = $('nl-photo-icon');
      if (!f || !prev) return;
      prev.src = URL.createObjectURL(f);
      prev.hidden = false;
      if (hint) hint.hidden = true;
      if (ico) ico.hidden = true;
    });
  }
  $('nl-offer-save').addEventListener('click', async function(){
    var btn = $('nl-offer-save');
    var html = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spin"></span> Enregistrement…';
    var data = {};
    try {
      var pickId = $('nl-code-pick').value;
      var picked = (nlOfferRows['nl-code-pick']||[]).find(function(r){ return String(r.id||r.code||'')===pickId; });
      var photoBox = $('nl-photo-box');
      var photo = $('nl-code-image');
      var photoOn = photoBox && !photoBox.hidden;
      var file = photo && photo.files && photo.files[0] ? photo.files[0] : null;
      if (photoOn && !file) {
        btn.disabled = false;
        btn.innerHTML = html;
        showToast(false, 'Photo requise', 'Ajoutez une photo à coller dans le mail avec ce code.');
        return;
      }
      var codeVal = String($('nl-custom-code').value||'').trim();
      if (!isCpCode(codeVal)) {
        var gen = await postNl('newsletter_code_generate', { style:'cp' });
        if (gen && gen.code) {
          codeVal = gen.code;
          $('nl-custom-code').value = codeVal;
        }
      }
      var payload = {
        code: codeVal,
        text: $('nl-code-text').value,
        button_label: $('nl-code-btn-label').value,
        button_url: $('nl-code-btn-url').value,
        image_url: (!file && picked) ? offerImage(picked) : '',
        kind: 'newsletter',
        source_id: pickId
      };
      if (file) payload.image = file;
      data = await postNl('newsletter_code_create', payload);
    } catch (_) {
      data = { success:false, message:'Erreur réseau.' };
    }
    btn.disabled = false;
    btn.innerHTML = html;
    paint(data);
    if (data && data.success) {
      showToast(true, 'Offre enregistrée', 'Votre offre a bien été enregistrée avec succès.');
    } else {
      showToast(false, 'Enregistrement impossible', (data && data.message) || 'Réessayez dans un instant.');
    }
  });
  var nlJob = { id:'', offset:0, sending:false, stop:false, needContinue:false };
  var lotTimer = null;
  function sendMode() {
    var el = document.querySelector('input[name="nl-mode"]:checked');
    return el ? el.value : '';
  }
  if ($('nl-add-btn')) {
    $('nl-add-btn').addEventListener('click', function(){
      var next = document.querySelector('.nl-btn-block[hidden]');
      if (!next) return;
      next.hidden = false;
      if (!document.querySelector('.nl-btn-block[hidden]')) this.hidden = true;
    });
  }
  document.querySelectorAll('input[name="nl-mode"]').forEach(function(r){
    r.addEventListener('change', function(){
      document.querySelectorAll('.nl-mode label').forEach(function(lab){ lab.classList.toggle('is-on', lab.querySelector('input').checked); });
      var hint = $('nl-mode-hint');
      if (hint) hint.textContent = sendMode()==='test'
        ? 'Le test part uniquement vers tayler@paisiblefly.com.'
        : 'L’e-mail sera envoyé à tous les abonnés, par lots.';
    });
  });
  function setProgress(on, title, count, pct) {
    var box = $('nl-progress');
    if (!box) return;
    box.hidden = !on;
    if ($('nl-progress-title')) $('nl-progress-title').textContent = title || 'Envoi en cours';
    if ($('nl-progress-count')) $('nl-progress-count').textContent = count || '';
    if ($('nl-progress-pct')) $('nl-progress-pct').textContent = (pct||0)+' %';
    if ($('nl-progress-fill')) $('nl-progress-fill').style.width = Math.max(0, Math.min(100, pct||0))+'%';
  }
  function hideLot() {
    var veil = $('nl-lot-veil');
    if (veil) veil.classList.remove('is-on');
    if (lotTimer) { clearInterval(lotTimer); lotTimer = null; }
  }
  function waitNextLot(msg) {
    return new Promise(function(resolve){
      var veil = $('nl-lot-veil');
      var left = 15;
      var settled = false;
      if ($('nl-lot-msg')) $('nl-lot-msg').textContent = msg || 'Validez le passage au lot suivant.';
      if ($('nl-lot-timer')) $('nl-lot-timer').textContent = left+' s';
      if (veil) veil.classList.add('is-on');
      function finish(v){
        if (settled) return;
        settled = true;
        hideLot();
        resolve(v);
      }
      lotTimer = setInterval(function(){
        left--;
        if ($('nl-lot-timer')) $('nl-lot-timer').textContent = left+' s';
        if (left <= 0) finish('continue');
      }, 1000);
      $('nl-lot-ok').onclick = function(){ finish('continue'); };
      $('nl-lot-cancel').onclick = function(){ finish('cancel'); };
    });
  }
  function sendFields(testOn) {
    var offerId = $('nl-send-offer').value || '';
    var row = (nlOfferRows['nl-send-offer'] || []).find(function(r){ return String(r.id||r.code||'')===offerId; });
    var img = row ? offerImage(row) : '';
    return {
      subject: $('nl-subject').value,
      body: $('nl-body').value,
      code_id: offerId,
      custom_code: row ? String(row.code || '') : '',
      code_text: row ? String(row.text || '') : '',
      code_button_label: row ? String(row.button_label || '') : '',
      code_button_url: row ? String(row.button_url || '') : '',
      code_image: img,
      btn1_label: $('nl-btn1-label').value,
      btn1_url: $('nl-btn1-url').value,
      btn2_label: $('nl-btn2-label') ? $('nl-btn2-label').value : '',
      btn2_url: $('nl-btn2-url') ? $('nl-btn2-url').value : '',
      btn3_label: $('nl-btn3-label') ? $('nl-btn3-label').value : '',
      btn3_url: $('nl-btn3-url') ? $('nl-btn3-url').value : '',
      test_email: testOn ? 'tayler@paisiblefly.com' : '',
      offset: String(nlJob.offset||0),
      job_id: testOn ? '' : (nlJob.id||''),
      new_wave: nlJob.needContinue ? '1' : '0'
    };
  }
  $('nl-send').addEventListener('click', async function(){
    var mode = sendMode();
    var st = $('nl-status');
    if (!mode) { st.className='nl-status err'; st.textContent='Choisissez « Faire un test » ou « Envoyer à tout le monde ».'; return; }
    var testOn = mode === 'test';
    var totalGuess = testOn ? 1 : (parseInt(($('nl-count')&&$('nl-count').textContent)||'0',10)||0);
    var resume = !testOn && nlJob && nlJob.id && Number(nlJob.offset||0) > 0 && !nlJob.done;
    nlJob = { id: resume ? nlJob.id : '', offset: resume ? Number(nlJob.offset||0) : 0, sending:true, stop:false, needContinue:!!(resume && nlJob.needContinue), done:false };
    $('nl-send').disabled = true;
    setProgress(true, testOn ? 'Envoi du test' : 'Envoi du lot', '0 / '+totalGuess, 0);
    st.className='nl-status'; st.textContent = testOn ? 'Envoi du test vers tayler@paisiblefly.com…' : 'Envoi en cours…';
    try {
      while (nlJob.sending && !nlJob.stop) {
        var data = await postNl('newsletter_send', sendFields(testOn));
        if (!data || !data.success) {
          st.className='nl-status err';
          st.textContent = (data&&data.message)||'Envoi impossible. Cliquez Envoyer pour reprendre le lot.';
          break;
        }
        nlJob.id = String(data.job_id||nlJob.id||'');
        nlJob.offset = Number(data.offset||0);
        nlJob.needContinue = !!data.need_continue && !data.done;
        var total = Number(data.total||totalGuess||0);
        var sent = Number(data.sent_total!=null?data.sent_total:data.offset||0);
        var pct = total>0 ? Math.round((sent/total)*100) : 0;
        setProgress(true, data.done ? 'Terminé' : 'Lot envoyé', sent+' / '+total, pct);
        if (data.done || testOn) {
          st.className='nl-status ok';
          var n = sent || (testOn ? 1 : 0);
          var msg = n+' e-mail'+(n>1?'s':'')+' '+(n>1?'ont':'a')+' reçu votre message avec succès';
          st.textContent = msg;
          showToast(true, 'Envoi terminé', msg, true);
          nlJob.sending = false;
          nlJob.done = true;
          break;
        }
        var choice = await waitNextLot('Lot envoyé : '+sent+' / '+total+'. Continuer le lot suivant ?');
        if (choice === 'cancel' || nlJob.stop) {
          await postNl('newsletter_send_cancel', {});
          st.className='nl-status err';
          st.textContent='Envoi annulé.';
          nlJob.sending = false;
          break;
        }
      }
    } catch (_) {
      st.className='nl-status err';
      st.textContent='Erreur réseau.';
    }
    $('nl-send').disabled = false;
  });
  $('nl-cancel').addEventListener('click', async function(){
    nlJob.stop = true;
    nlJob.sending = false;
    nlJob.done = true;
    nlJob.id = '';
    nlJob.offset = 0;
    hideLot();
    var data = await postNl('newsletter_send_cancel', {});
    paint(data);
    $('nl-status').className = 'nl-status ok';
    $('nl-status').textContent = (data&&data.message) || 'Envoi interrompu.';
  });
  function setPartsOpen(open) {
    document.querySelectorAll('.nl-card[data-nl-part]').forEach(function(card){
      card.classList.toggle('is-closed', !open);
      var ico = card.querySelector('.nl-fold i');
      if (ico) ico.className = open ? 'fa-solid fa-chevron-up' : 'fa-solid fa-chevron-down';
    });
    $('nl-expand-all').classList.toggle('is-on', !!open);
    $('nl-collapse-all').classList.toggle('is-on', !open);
  }
  document.querySelectorAll('[data-nl-fold]').forEach(function(head){
    head.addEventListener('click', function(){
      var card = head.closest('.nl-card');
      if (!card) return;
      card.classList.toggle('is-closed');
      var ico = card.querySelector('.nl-fold i');
      if (ico) ico.className = card.classList.contains('is-closed') ? 'fa-solid fa-chevron-down' : 'fa-solid fa-chevron-up';
    });
  });
  $('nl-expand-all').addEventListener('click', function(){ setPartsOpen(true); });
  $('nl-collapse-all').addEventListener('click', function(){ setPartsOpen(false); });
  setPartsOpen(false);
  var stars = $('nl-stars');
  if (stars) {
    var html = '';
    for (var s = 0; s < 48; s++) {
      html += '<span class="nl-star" style="left:'+(Math.random()*100)+'%;top:'+(Math.random()*100)+'%;animation-delay:'+(Math.random()*2.4)+'s;width:'+(2+Math.random()*3)+'px;height:'+(2+Math.random()*3)+'px"></span>';
    }
    stars.innerHTML = html;
  }
  var veil = $('nl-toast');
  if (veil) {
    veil.addEventListener('click', function(e){
      if (e.target === veil) hideToast();
    });
  }
  document.addEventListener('click', function(e){
    if (!e.target.closest('.nl-offer-dd')) {
      document.querySelectorAll('.nl-offer-menu.is-open').forEach(function(m){ m.classList.remove('is-open'); });
    }
  });
  loadList();
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
