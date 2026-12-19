<?php
/**
 * Bouton Partage des formulaires ouverts dans Work.
 * $url : lien public avec le code agent. $title : titre du partage.
 */
function pf_work_share_button(string $url, string $title, string $agent = '', array $pages = []): void
{
    $url = trim($url);
    $agent = strtoupper(trim($agent));
    if ($url === '' && $pages === []) {
        return;
    }
    $urlJs = json_encode($url, JSON_UNESCAPED_UNICODE);
    $titleJs = json_encode($title, JSON_UNESCAPED_UNICODE);
    $agentJs = json_encode($agent, JSON_UNESCAPED_UNICODE);
    $pagesJs = json_encode(array_values($pages), JSON_UNESCAPED_UNICODE);
    $pageButtons = '';
    foreach ($pages as $page) {
        if (!is_array($page) || count($page) < 2) {
            continue;
        }
        $pageButtons .= '<button type="button" data-page="' . htmlspecialchars((string) $page[0], ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars((string) $page[1], ENT_QUOTES, 'UTF-8') . '</button>';
    }
    ?>
<style>
body.is-work-embed .pf-share{position:fixed;z-index:400000;top:max(12px, env(safe-area-inset-top));right:max(12px, env(safe-area-inset-right));display:flex;flex-direction:column;align-items:flex-end;gap:8px}
body.is-work-embed .pf-share-btn{width:54px;height:54px;border:0;border-radius:50%;background:linear-gradient(180deg,#ff4d4d,#e10600);color:#fff;display:grid;place-items:center;cursor:pointer;box-shadow:0 10px 22px rgba(225,6,0,.35);animation:pfSharePulse 1.8s ease-in-out infinite}
body.is-work-embed .pf-share-btn svg{width:22px;height:22px;display:block}
body.is-work-embed .pf-share-btn span{position:absolute;top:58px;right:0;font-size:.68rem;font-weight:800;color:#e10600;letter-spacing:.02em;font-family:Segoe UI,sans-serif}
body.is-work-embed .pf-share-menu{min-width:196px;margin-top:18px;padding:8px;border:0;border-radius:16px;background:#fff;box-shadow:0 18px 40px rgba(15,23,42,.18);display:flex;flex-direction:column;gap:4px;transform-origin:top right;animation:pfShareIn .28s cubic-bezier(.2,.8,.2,1)}
body.is-work-embed .pf-share-menu[hidden]{display:none}
body.is-work-embed .pf-share-menu button{display:flex;align-items:center;gap:10px;width:100%;border:0;background:transparent;border-radius:12px;padding:10px 12px;font:750 .92rem Segoe UI,sans-serif;color:#0f172a;cursor:pointer;text-align:left}
body.is-work-embed .pf-share-menu button.is-on{background:#eff6ff;color:#0b3d6e}
body.is-work-embed .pf-share-toast{position:fixed;left:50%;bottom:max(24px, env(safe-area-inset-bottom));transform:translateX(-50%);background:#0b3d6e;color:#fff;border-radius:999px;padding:10px 16px;font:700 .86rem Segoe UI,sans-serif;z-index:91}
body.is-work-embed .pf-share-toast[hidden]{display:none}
@keyframes pfSharePulse{0%,100%{transform:translateY(0) scale(1)}50%{transform:translateY(-3px) scale(1.06)}}
@keyframes pfShareIn{from{opacity:0;transform:translateY(-8px) scale(.94)}to{opacity:1;transform:none}}
@media (min-width:901px){
  body.is-work-embed .pf-share{right:2px;top:8px}
  body.is-work-embed .pf-share-btn{width:auto;height:34px;border-radius:999px;padding:0 11px 0 9px;display:inline-flex;align-items:center;gap:6px}
  body.is-work-embed .pf-share-btn svg{width:16px;height:16px}
  body.is-work-embed .pf-share-btn span{position:static;color:#fff;font-size:.78rem}
  body.is-work-embed .pf-share-menu{margin-top:0}
}
</style>
<div class="pf-share">
  <button type="button" class="pf-share-btn" id="pfShareBtn" aria-expanded="false" aria-haspopup="true" aria-label="Partager">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3v12"/><path d="M8 7l4-4 4 4"/><path d="M5 13v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6"/></svg>
    <span>Partage</span>
  </button>
  <div class="pf-share-menu" id="pfShareMenu" hidden>
    <?= $pageButtons ?>
    <button type="button" data-share="whatsapp">WhatsApp</button>
    <button type="button" data-share="instagram">Instagram</button>
    <button type="button" data-share="copy">Copier le lien</button>
  </div>
</div>
<p class="pf-share-toast" id="pfShareToast" hidden>Lien copié</p>
<script>
(function () {
  if (window.parent && window.parent !== window) {
    var boxed = document.querySelector('.pf-share');
    if (boxed) boxed.style.display = 'none';
    return;
  }
  var shareUrl = <?= $urlJs ?>;
  var shareTitle = <?= $titleJs ?>;
  var shareAgent = <?= $agentJs ?>;
  var sharePages = <?= $pagesJs ?>;
  var shareBtn = document.getElementById('pfShareBtn');
  var shareMenu = document.getElementById('pfShareMenu');
  var shareToast = document.getElementById('pfShareToast');
  if (!shareBtn || !shareMenu || (!shareUrl && !sharePages.length)) return;
  function pageUrl(slug) {
    return 'https://paisiblefly.com/' + slug + '/?agent=' + shareAgent;
  }
  function copied(text) {
    if (!shareToast) return;
    shareToast.textContent = text || 'Lien copié';
    shareToast.hidden = false;
    setTimeout(function () { shareToast.hidden = true; shareToast.textContent = 'Lien copié'; }, 2200);
  }
  function currentUrl() {
    if (shareUrl) return shareUrl;
    var on = shareMenu.querySelector('[data-page].is-on');
    return on ? pageUrl(on.getAttribute('data-page')) : '';
  }
  function copyShare() {
    var link = currentUrl();
    if (!link) { copied('Choisissez Basic, Standard, Premium ou Crédit'); return; }
    var area = document.createElement('textarea');
    area.value = link;
    area.setAttribute('readonly', 'readonly');
    area.style.cssText = 'position:fixed;top:8px;left:8px;width:2px;height:2px;opacity:0;';
    document.body.appendChild(area);
    area.focus();
    area.select();
    try { area.setSelectionRange(0, link.length); } catch (e) {}
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e2) {}
    area.remove();
    if (ok) { copied('Lien copié'); return; }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(link).then(function () { copied('Lien copié'); }).catch(function () { copied(link); });
      return;
    }
    copied(link);
  }
  window.pfSetSharePage = function (slug) {
    shareMenu.querySelectorAll('[data-page]').forEach(function (b) {
      b.classList.toggle('is-on', b.getAttribute('data-page') === slug);
    });
  };
  function closeShare() {
    shareMenu.hidden = true;
    shareBtn.setAttribute('aria-expanded', 'false');
  }
  shareBtn.addEventListener('click', function () {
    var phone = window.matchMedia('(max-width: 900px)').matches || window.navigator.standalone;
    var link = currentUrl();
    if (phone && navigator.share && link && !sharePages.length) {
      navigator.share({ title: shareTitle, text: shareTitle, url: link }).catch(function (err) {
        if (err && err.name === 'AbortError') return;
        shareMenu.hidden = false;
        shareBtn.setAttribute('aria-expanded', 'true');
      });
      return;
    }
    var open = shareMenu.hidden;
    shareMenu.hidden = !open;
    shareBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  shareMenu.addEventListener('click', function (e) {
    var page = e.target.closest('[data-page]');
    if (page) {
      window.pfSetSharePage(page.getAttribute('data-page'));
      return;
    }
    var b = e.target.closest('[data-share]');
    if (!b) return;
    var link = currentUrl();
    if (!link) { copied('Choisissez Basic, Standard, Premium ou Crédit'); return; }
    var kind = b.getAttribute('data-share');
    if (kind === 'whatsapp') {
      window.open('https://wa.me/?text=' + encodeURIComponent(shareTitle + ' : ' + link), '_blank', 'noopener');
    } else if (kind === 'instagram' && navigator.share) {
      navigator.share({ title: shareTitle, url: link }).catch(function () { copyShare(); });
    } else {
      copyShare();
    }
    if (kind !== 'copy') closeShare();
  });
  document.addEventListener('click', function (e) {
    if (!shareBtn.contains(e.target) && !shareMenu.contains(e.target)) closeShare();
  });
})();
</script>
    <?php
}
