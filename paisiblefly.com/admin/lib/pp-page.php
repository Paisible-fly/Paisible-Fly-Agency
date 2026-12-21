<?php
if (!isset($ppMode)) {
    $ppMode = 'passeports';
}
$ppStats = pf_sub_pp_stats();
$ppBoot = pf_sub_pp_boot($ppStats);
$ppCounts = $ppBoot['counts'];
$ppJson = json_encode($ppBoot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
if ($ppJson === false) {
    $ppJson = '{"success":false,"counts":{}}';
}
$isNif = ($ppMode === 'nif');
function pf_pp_bloc(string $key, string $tag, string $ico, string $label, string $hint, $num, string $cls): void
{
    ?>
    <article class="pp-bloc <?= htmlspecialchars($cls) ?>" data-pp-bloc="<?= htmlspecialchars($key) ?>" role="button" tabindex="0">
      <div class="pp-bloc-toggle">
        <div class="pp-bloc-top">
          <span class="pp-bloc-tag"><?= htmlspecialchars($tag) ?></span>
          <span class="pp-bloc-ico"><i class="fa-solid <?= htmlspecialchars($ico) ?>"></i></span>
        </div>
        <div class="pp-bloc-label"><?= htmlspecialchars($label) ?></div>
        <div class="pp-bloc-num" id="pp-stat-<?= htmlspecialchars($key) ?>"><?= (int) $num ?></div>
        <div class="pp-bloc-hint"><?= htmlspecialchars($hint) ?></div>
      </div>
    </article>
    <?php
}
?>
<style>
.pp-stage{width:100%;max-width:1100px;margin:0 auto}
.pp-stage.is-dossier .pp-toolbar,.pp-stage.is-dossier .pp-blocs{display:none}
.pp-toolbar{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:1rem}
.pp-search-bar{flex:1 1 320px;background:linear-gradient(180deg,#fff,#f8fafc);border:1px solid #e2e8f0;border-radius:1.1rem;padding:.9rem 1rem;box-shadow:0 10px 28px rgba(15,40,80,.06)}
.pp-search-label{display:block;font-size:.72rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#64748b;margin-bottom:.45rem}
.pp-search-row{display:flex;gap:.55rem;flex-wrap:wrap}
.pp-search-input{flex:1 1 180px;border:1px solid #cbd5e1;border-radius:.75rem;padding:.7rem .9rem;font-weight:800;color:#0b3d6e}
.pp-search-btn{border:0;background:linear-gradient(135deg,#0b3d6e,#1565c0);color:#fff;font-weight:800;font-size:.78rem;padding:.7rem 1.1rem;border-radius:.75rem;cursor:pointer}
.pp-refresh-btn{background:#fff;color:#0b3d6e;border:1px solid #cbd5e1;border-radius:999px;padding:.7rem 1.1rem;font-weight:800;cursor:pointer}
.pp-search-hint{margin:.45rem 0 0;font-size:.75rem;font-weight:600;color:#64748b}
.pp-search-hint.is-err{color:#b91c1c}.pp-search-hint.is-ok{color:#047857}
.pp-blocs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem;align-items:start}
.pp-bloc{--pp-a:#0b3d6e;--pp-b:#1565c0;position:relative;border-radius:1.25rem;overflow:hidden;border:1px solid #e8eef7;background:linear-gradient(145deg,#fff,#f8fafc);box-shadow:0 14px 36px rgba(15,40,80,.1);cursor:pointer}
.pp-bloc::after{content:'';position:absolute;left:0;right:0;top:0;height:4px;background:linear-gradient(90deg,var(--pp-a),var(--pp-b),#e4c35a)}
.pp-bloc-toggle{padding:1.1rem 1.1rem 1rem;display:grid;grid-template-columns:1fr auto;gap:.55rem .85rem;align-items:center}
.pp-bloc-top{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between}
.pp-bloc-tag{font-size:.65rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#fff;background:linear-gradient(135deg,var(--pp-a),var(--pp-b));padding:.28rem .55rem;border-radius:999px}
.pp-bloc-ico{width:42px;height:42px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;color:var(--pp-a);background:#f1f5f9}
.pp-bloc-label{font-size:1.05rem;font-weight:800;color:#0f172a}
.pp-bloc-num{font-size:1.85rem;font-weight:900;line-height:1;color:var(--pp-a)}
.pp-bloc-hint{grid-column:1/-1;font-size:.72rem;font-weight:600;color:#64748b}
.pp-bloc.b-nif{--pp-a:#0369a1;--pp-b:#0ea5e9}.pp-bloc.b-form{--pp-a:#7c3aed;--pp-b:#a78bfa}
.pp-bloc.b-pay{--pp-a:#64748b;--pp-b:#94a3b8}.pp-bloc.b-unpay{--pp-a:#c2410c;--pp-b:#fb923c}
.pp-bloc.b-nif-dispo{--pp-a:#1d4ed8;--pp-b:#38bdf8}.pp-bloc.b-bank{--pp-a:#6d28d9;--pp-b:#a855f7}
.pp-bloc.b-termine-paye{--pp-a:#047857;--pp-b:#10b981}
#modal-hub-list{display:none;position:fixed;inset:0;z-index:280;align-items:center;justify-content:center;padding:1rem}
#modal-hub-list.is-on{display:flex}
.hub-list-veil{position:absolute;inset:0;background:rgba(2,12,27,.55);backdrop-filter:blur(3px)}
.hub-list-panel{position:relative;z-index:1;width:min(640px,100%);max-height:min(82vh,720px);background:#fff;border-radius:1.15rem;box-shadow:0 24px 60px rgba(2,12,27,.28);display:flex;flex-direction:column;overflow:hidden}
.hub-list-head{padding:1rem 1.15rem .85rem;border-bottom:1px solid #e2e8f0;display:flex;align-items:flex-start;gap:.75rem}
.hub-list-head h3{margin:0;font-size:1.05rem;font-weight:900;color:#0b3d6e}
.hub-list-head p{margin:.2rem 0 0;font-size:.8rem;color:#64748b}
.hub-list-search-wrap{padding:.65rem 1rem;border-bottom:1px solid #e2e8f0}
.hub-list-search{width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:.55rem .75rem;font-weight:700}
.hub-list-close{margin-left:auto;border:0;background:transparent;color:#94a3b8;font-size:1.15rem;cursor:pointer}
.hub-list-body{overflow:auto;padding:.65rem .85rem .85rem;flex:1}
.hub-list-row{display:grid;grid-template-columns:1fr auto;gap:.3rem .75rem;padding:.7rem .75rem;border:1px solid #e2e8f0;border-radius:.75rem;margin-bottom:.5rem;background:#f8fafc;width:100%;text-align:left;font:inherit;cursor:pointer}
.hub-list-row:hover{border-color:#93c5fd;background:#eff6ff}
.hub-list-code{font-weight:900;color:#0b3d6e;font-size:.88rem}
.hub-list-name{font-weight:750}
.hub-list-meta{font-size:.74rem;color:#64748b;grid-column:1/-1}
.hub-list-open{font-size:.72rem;font-weight:800;color:#2563eb}
.hub-list-empty{text-align:center;color:#94a3b8;padding:1.5rem}
#view-pp-dossier{display:none;margin-top:.25rem}
#view-pp-dossier.is-on{display:block}
.pp-dossier-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:1rem}
.pp-dossier-code{font-size:1.25rem;font-weight:900;color:#0b3d6e}
.pp-dossier-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
.pp-col{position:relative;border:1px solid #e2e8f0;border-radius:1.15rem;background:linear-gradient(165deg,#fff,#f8fbff);padding:1.05rem 1.1rem;box-shadow:0 12px 28px rgba(11,61,110,.07)}
.pp-col::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,#0b3d6e,#0ea5e9)}
.pp-col.docs::before{background:linear-gradient(90deg,#0f766e,#2563eb)}
.pp-col h3{margin:0 0 .75rem;padding-bottom:.55rem;border-bottom:1px solid #e2e8f0;font-size:.76rem;font-weight:900;letter-spacing:.08em;text-transform:uppercase;color:#0b3d6e}
.pp-info-row{display:grid;grid-template-columns:38% 1fr;gap:.4rem;padding:.45rem .3rem;font-size:.86rem}
.pp-info-row .k{color:#64748b;font-weight:700;font-size:.72rem;text-transform:uppercase}
.pp-info-row .v{font-weight:750;word-break:break-word}
.pp-docs-stack{display:flex;flex-direction:column;gap:.65rem}
.pp-doc-card{display:grid;grid-template-columns:auto 1fr auto;gap:.65rem;align-items:center;border:1px solid #e2e8f0;border-radius:1rem;padding:.75rem .85rem;background:#fff}
.pp-doc-card.is-missing{opacity:.7}
.pp-doc-ico{width:2.4rem;height:2.4rem;border-radius:.8rem;display:flex;align-items:center;justify-content:center;background:#e0f2fe;color:#0369a1}
.pp-doc-title{font-weight:800;color:#0f172a;font-size:.88rem}
.pp-doc-meta{margin:.15rem 0 0;font-size:.72rem;color:#64748b}
.pp-doc-dl{background:#0b3d6e;color:#fff;text-decoration:none;border-radius:.7rem;padding:.5rem .7rem;font-size:.72rem;font-weight:800}
.pp-doc-dl.is-off{background:#e2e8f0;color:#94a3b8;pointer-events:none}
.pp-status-pill,.pp-pay-pill{display:inline-flex;padding:.15rem .5rem;border-radius:999px;font-size:.72rem;font-weight:800;background:#ffedd5;color:#c2410c}
.pp-status-pill.is-done,.pp-pay-pill.is-paid{background:#d1fae5;color:#047857}
.pp-status-pill.is-new{background:#dbeafe;color:#1d4ed8}
.pp-nif-photo{width:96px;height:120px;object-fit:cover;border-radius:14px;border:1px solid #e2e8f0;display:block;margin:0 0 .75rem}
.pp-dossier-foot{margin-top:1rem}
.pp-actions-bar{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.55rem;margin-top:.75rem}
.pp-validate-btn{border:0;border-radius:.8rem;padding:.7rem .6rem;font-weight:850;cursor:pointer;background:#e2e8f0;color:#334155}
.pp-validate-btn.is-on{background:#10b981;color:#fff}
.pp-validate-btn.is-locked{opacity:.5;cursor:not-allowed}
.pp-ki-card,.pp-nif-box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:.9rem;padding:.85rem;margin-bottom:.75rem}
.pp-ki-card input,.pp-nif-box input{width:100%;border:1px solid #cbd5e1;border-radius:.65rem;padding:.55rem .7rem;font-weight:800;margin:.4rem 0}
.pp-ki-save,#pp-nif-send{border:0;border-radius:.7rem;background:#0b3d6e;color:#fff;font-weight:800;padding:.5rem .8rem;cursor:pointer}
.pp-ki-hint,.pp-nif-box .hint{font-size:.72rem;color:#64748b;margin:.4rem 0 0}
@media(max-width:860px){.pp-blocs,.pp-dossier-grid,.pp-actions-bar{grid-template-columns:1fr}}
</style>
<div class="pp-stage" id="pp-stage">
  <div class="pp-toolbar">
    <div class="pp-search-bar">
      <label class="pp-search-label" for="pp-search-input">Numéro de dossier</label>
      <div class="pp-search-row">
        <input type="text" id="pp-search-input" class="pp-search-input" maxlength="<?= $isNif ? 11 : 14 ?>"
               placeholder="<?= $isNif ? 'N-XXX-XXX' : 'PB-XXX-XXX · PP-XXX-XXX · PS-XXX-XXX' ?>" autocomplete="off">
        <button type="button" id="pp-search-btn" class="pp-search-btn">Rechercher</button>
      </div>
      <p class="pp-search-hint" id="pp-search-hint"></p>
    </div>
    <button type="button" id="pp-refresh" class="pp-refresh-btn">Actualiser</button>
  </div>
  <div class="pp-blocs" role="list">
    <?php if ($isNif): ?>
      <?php pf_pp_bloc('nif', 'BLOC 1', 'fa-id-card', 'Demande Nif', 'Demandes reçues (sans NIF publié)', $ppCounts['nif'] ?? 0, 'b-nif'); ?>
      <?php pf_pp_bloc('paye', 'BLOC 3', 'fa-hourglass-half', 'Nif en cours', 'Dossiers marqués NIF en cours', $ppCounts['paye'] ?? 0, 'b-pay'); ?>
      <?php pf_pp_bloc('nif_dispo', 'BLOC 5', 'fa-hashtag', 'NIF disponible', 'Numéro NIF déjà publié au client', $ppCounts['nif_dispo'] ?? 0, 'b-nif-dispo'); ?>
    <?php else: ?>
      <?php pf_pp_bloc('formulaire', 'BLOC 1', 'fa-passport', 'Formulaire Passeport', 'Dossiers passeport en cours (non terminés)', $ppCounts['formulaire'] ?? 0, 'b-form'); ?>
      <?php pf_pp_bloc('non_paye', 'BLOC 2', 'fa-clock', 'Dossier non payé', 'En attente de règlement', $ppCounts['non_paye'] ?? 0, 'b-unpay'); ?>
      <?php pf_pp_bloc('bank', 'BLOC 3', 'fa-building-columns', 'Dossier déjà payé à la Banque', 'Passeport Payé à la Bank confirmé', $ppCounts['bank'] ?? 0, 'b-bank'); ?>
      <?php pf_pp_bloc('termine_paye', 'BLOC 4', 'fa-circle-check', 'Terminé et envoyé', 'Statut Validé (Terminé) par l’admin', $ppCounts['termine_paye'] ?? 0, 'b-termine-paye'); ?>
    <?php endif; ?>
  </div>
  <section id="view-pp-dossier">
    <div class="pp-dossier-head">
      <div>
        <div class="pp-dossier-code" id="pp-dossier-code">—</div>
        <p id="pp-dossier-sub" style="margin:.3rem 0 0;color:#64748b;font-size:.82rem;font-weight:650"></p>
      </div>
      <button type="button" id="pp-dossier-back" class="pp-refresh-btn">Retour aux blocs</button>
    </div>
    <div id="pp-dossier-body"></div>
  </section>
</div>
<div id="modal-hub-list" aria-hidden="true">
  <div class="hub-list-veil" id="hub-list-veil"></div>
  <div class="hub-list-panel" role="dialog">
    <div class="hub-list-head">
      <div>
        <h3 id="hub-list-title">Dossiers</h3>
        <p id="hub-list-desc">Cliquez un dossier pour ouvrir la fiche complète.</p>
      </div>
      <button type="button" class="hub-list-close" id="hub-list-close"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="hub-list-search-wrap">
      <input type="search" id="hub-list-search" class="hub-list-search" placeholder="Code, nom ou e-mail…" autocomplete="off" />
    </div>
    <div class="hub-list-body" id="hub-list-body"></div>
  </div>
</div>
<script>
window.PF_PP_BOOT = <?= $ppJson ?>;
(function () {
  var cache = window.PF_PP_BOOT || {};
  var titles = { nif:'Demande Nif', paye:'Nif en cours', nif_dispo:'NIF disponible', formulaire:'Formulaire Passeport', non_paye:'Dossier non payé', bank:'Dossier déjà payé à la Banque', termine_paye:'Terminé et envoyé' };
  var currentRows = [];
  var currentCode = '';
  function $(id){ return document.getElementById(id); }
  function esc(s){ return String(s==null?'':s).replace(/[&<>"]/g,function(c){return({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'})[c];}); }
  function personName(row){
    return [row.prenom,row.nom,row.postnom].filter(Boolean).join(' ').trim() || String(row.nom_complet||'').trim() || '—';
  }
  function fmtDate(iso){
    var s=String(iso||'');
    var m=s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if(!m) return s||'—';
    return m[3]+'/'+m[2]+'/'+m[1]+(m[4]?' '+m[4]+':'+m[5]:'');
  }
  function fmtBirth(raw){
    var s=String(raw||'').trim();
    var m=s.match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? (m[3]+'/'+m[2]+'/'+m[1]) : (s||'—');
  }
  function ajaxUrl(){ return window.location.pathname || '/passeport.php'; }
  function fdAjax(action, extra){
    var fd=new FormData();
    fd.append('ajax', action);
    if(extra) Object.keys(extra).forEach(function(k){ fd.append(k, extra[k]); });
    return fetch(ajaxUrl(), {method:'POST', body:fd, credentials:'same-origin'}).then(function(r){ return r.json(); });
  }
  function fileUrl(code, kind){
    return ajaxUrl() + '?ajax=passeport_nif_file&code=' + encodeURIComponent(code) + '&kind=' + encodeURIComponent(kind);
  }
  function closeList(){
    var m=$('modal-hub-list');
    if(m){ m.classList.remove('is-on'); m.setAttribute('aria-hidden','true'); }
  }
  function paintRows(rows){
    var body=$('hub-list-body');
    if(!body) return;
    if(!rows.length){ body.innerHTML='<p class="hub-list-empty">Aucun dossier dans ce bloc.</p>'; return; }
    body.innerHTML=rows.map(function(r){
      var extra=[r.email,r.telephone].filter(Boolean).join(' · ');
      return '<button type="button" class="hub-list-row" data-open="'+esc(r.code)+'">'
        +'<span class="hub-list-code">'+esc(r.code||'—')+'</span>'
        +'<span class="hub-list-open">Ouvrir</span>'
        +'<span class="hub-list-name">'+esc(personName(r))+'</span>'
        +(extra?'<span class="hub-list-meta">'+esc(extra)+'</span>':'')
        +'</button>';
    }).join('');
  }
  function openList(key){
    currentRows = cache[key] || [];
    $('hub-list-title').textContent = titles[key] || 'Dossiers';
    $('hub-list-desc').textContent = currentRows.length + ' dossier(s) — cliquez pour ouvrir la fiche.';
    $('hub-list-search').value = '';
    paintRows(currentRows);
    var m=$('modal-hub-list');
    m.classList.add('is-on');
    m.setAttribute('aria-hidden','false');
  }
  function statusPill(row){
    if(row.is_termine) return '<span class="pp-status-pill is-done">Terminé</span>';
    var isNif = row.type === 'nif' || /^N-\d{3}-\d{3}$/.test(String(row.code || ''));
    if(isNif){
      if(row.is_nif_en_cours) return '<span class="pp-status-pill">En cours</span>';
      return '<span class="pp-status-pill is-new">Nouveau</span>';
    }
    if(row.is_nif_en_cours) return '<span class="pp-status-pill">NIF en cours</span>';
    return '<span class="pp-status-pill is-new">En cours</span>';
  }
  function payPill(row){
    if(row.is_bank_paye) return '<span class="pp-pay-pill is-paid">Payé à la Bank</span>';
    if(row.is_paye) return '<span class="pp-pay-pill is-paid">Payé</span>';
    return '<span class="pp-pay-pill">Non payé</span>';
  }
  function showDossier(on){
    var stage=$('pp-stage');
    var view=$('view-pp-dossier');
    if(stage) stage.classList.toggle('is-dossier', !!on);
    if(view) view.classList.toggle('is-on', !!on);
  }
  function renderPpDossier(row, code, type){
    var body=$('pp-dossier-body');
    if(!body) return;
    if(!row){ body.innerHTML='<p class="hub-list-empty">Dossier introuvable.</p>'; return; }
    currentCode = String(row.code || code || '');
    var isForm = type === 'passeport' || /^(PB|PP|PS)-/.test(currentCode);
    $('pp-dossier-code').textContent = currentCode;
    $('pp-dossier-sub').textContent = isForm ? 'Dossier passeport' : 'Dossier NIF';
    var nifVal = String(row.nif_value || row.nif || '').trim();
    var codeKi = String(row.code_ki || '').trim();
    var pdfOk=!!row.has_pdf, appOk=!!row.has_application, pieceOk=!!row.has_piece, preuveOk=!!row.has_preuve;
    function docCard(ok, ico, title, meta, kind){
      return '<div class="pp-doc-card'+(ok?'':' is-missing')+'"><span class="pp-doc-ico"><i class="fa-solid '+ico+'"></i></span>'
        +'<div><div class="pp-doc-title">'+title+'</div><p class="pp-doc-meta">'+meta+'</p></div>'
        +'<a class="pp-doc-dl'+(ok?'':' is-off')+'" href="'+(ok?fileUrl(currentCode,kind):'#')+'" '+(ok?'download':'aria-disabled="true"')+'><i class="fa-solid fa-download"></i> Télécharger</a></div>';
    }
    var docs = docCard(pdfOk,'fa-file-pdf','Formulaire PDF','PDF généré à la soumission — '+esc(currentCode),'pdf');
    if(isForm) docs += docCard(appOk,'fa-passport','Application e-passeport', appOk?'Document Application':'Non encore généré','application');
    if(!isForm) docs += docCard(pieceOk,'fa-id-card', esc(row.type_piece||'Pièce jointe'), 'Pièce jointe du formulaire NIF','piece');
    docs += docCard(preuveOk,'fa-receipt','Preuve de paiement', preuveOk?'Reçu joint au dossier':'Aucune preuve','preuve');
    if(!isForm && row.has_notif_pdf) docs += docCard(true,'fa-file-contract','Notification NIF','PDF généré à l’envoi','notif');
    var extra = isForm
      ? ('<div class="pp-info-row"><span class="k">Formule</span><span class="v">'+esc(row.plan_label||row.plan||'—')+'</span></div>'
        +'<div class="pp-info-row"><span class="k">NIF déclaré</span><span class="v">'+esc(nifVal||'—')+'</span></div>'
        +'<div class="pp-info-row"><span class="k">Localisation</span><span class="v">'+esc(row.localisation||'—')+'</span></div>')
      : ('<div class="pp-info-row"><span class="k">Naissance</span><span class="v">'+esc(fmtBirth(row.date_naissance))+'</span></div>');
    var foot = isForm
      ? ('<div class="pp-ki-card"><div class="pp-ki-label"><i class="fa-solid fa-barcode"></i> Code KI</div>'
        +'<input type="text" id="pp-code-ki" value="'+esc(codeKi)+'" placeholder="KI02AA022677626">'
        +'<button type="button" class="pp-ki-save" id="pp-ki-save">Enregistrer</button>'
        +'<p class="pp-ki-hint" id="pp-ki-hint">'+(codeKi?'Code KI enregistré.':'Obligatoire avant « Validé statut ».')+'</p></div>'
        +'<div class="pp-actions-bar">'
        +'<button type="button" class="pp-validate-btn btn-status'+(row.is_termine?' is-on':'')+(codeKi?'':' is-locked')+'" id="pp-btn-status"'+(codeKi?'':' disabled')+'><span class="box">✓</span> Validé statut</button>'
        +'<button type="button" class="pp-validate-btn btn-pay'+(row.is_paye?' is-on':'')+'" id="pp-btn-pay">Validé le paiement</button>'
        +'<button type="button" class="pp-validate-btn btn-bank'+(row.is_bank_paye?' is-on':'')+'" id="pp-btn-bank">Payé à la Bank</button></div>')
      : ('<div class="pp-nif-box"><h4 style="margin:0 0 .35rem">Entré le NIF disponible</h4>'
        +'<input type="text" id="pp-nif-input" value="'+esc(nifVal)+'" placeholder="Ex. H2653536R" maxlength="9">'
        +'<button type="button" id="pp-nif-send">'+(nifVal?'Mettre à jour':'Envoyé')+'</button>'
        +'<p class="hint" id="pp-nif-hint">'+(nifVal?'NIF publié.':'Format : H2653536R')+'</p></div>'
        +'<div class="pp-actions-bar is-nif">'
        +'<button type="button" class="pp-validate-btn btn-status'+(row.is_termine?' is-on':'')+'" id="pp-btn-status">Validé statut</button>'
        +'<button type="button" class="pp-validate-btn btn-pay'+(row.is_paye?' is-on':'')+'" id="pp-btn-pay">Validé le paiement</button>'
        +'<button type="button" class="pp-validate-btn btn-nif-cours'+(row.is_nif_en_cours?' is-on':'')+'" id="pp-btn-nif-cours">NIF en cours</button>'
        +'<button type="button" class="pp-validate-btn btn-bank'+(row.is_bank_paye?' is-on':'')+'" id="pp-btn-bank">Payé à la Bank</button></div>');
    var photoHtml = (!isForm && row.has_photo)
      ? '<img class="pp-nif-photo" src="'+fileUrl(currentCode,'photo')+'" alt="Photo du client">'
      : '';
    var provenance = (!isForm)
      ? '<div class="pp-info-row"><span class="k">Provenance</span><span class="v">'+esc(row.provenance || 'nulle')+'</span></div>'
      : '';
    body.innerHTML = '<div class="pp-dossier-grid"><div class="pp-col info"><h3><i class="fa-solid fa-user"></i> Informations client</h3>'
      + photoHtml
      +'<div class="pp-info-row"><span class="k">Nom complet</span><span class="v">'+esc(row.nom_complet||personName(row))+'</span></div>'
      +'<div class="pp-info-row"><span class="k">Téléphone</span><span class="v">'+esc(row.telephone||'—')+'</span></div>'
      +'<div class="pp-info-row"><span class="k">E-mail</span><span class="v">'+esc(row.email||'—')+'</span></div>'
      + extra
      +(isForm && codeKi ? '<div class="pp-info-row"><span class="k">Code KI</span><span class="v">'+esc(codeKi)+'</span></div>' : '')
      +'<div class="pp-info-row"><span class="k">Soumission</span><span class="v">'+esc(fmtDate(row.created_at))+'</span></div>'
      + provenance
      +'<div class="pp-info-row"><span class="k">Statut</span><span class="v">'+statusPill(row)+'</span></div>'
      +'<div class="pp-info-row"><span class="k">Paiement</span><span class="v">'+payPill(row)+'</span></div>'
      +'</div><div class="pp-col docs"><h3><i class="fa-solid fa-paperclip"></i> Documents</h3><div class="pp-docs-stack">'+docs+'</div></div></div>'
      +'<div class="pp-dossier-foot">'+foot+'</div>';
    bindActions(row, isForm);
  }
  function bindActions(row, isForm){
    function flag(name, on){
      return fdAjax('passeport_nif_flag', {code: currentCode, flag: name, on: on ? '1' : '0'}).then(function(res){
        if(res && res.success && res.row) renderPpDossier(res.row, currentCode, isForm?'passeport':'nif');
        else alert((res && res.message) || 'Erreur');
      });
    }
    var st=$('pp-btn-status'); if(st) st.onclick=function(){ flag('status', !st.classList.contains('is-on')); };
    var pay=$('pp-btn-pay'); if(pay) pay.onclick=function(){ flag('paiement', !pay.classList.contains('is-on')); };
    var bank=$('pp-btn-bank'); if(bank) bank.onclick=function(){ flag('bank', !bank.classList.contains('is-on')); };
    var cours=$('pp-btn-nif-cours'); if(cours) cours.onclick=function(){ flag('nif_cours', !cours.classList.contains('is-on')); };
    var ki=$('pp-ki-save');
    if(ki) ki.onclick=function(){
      fdAjax('passeport_save_ki', {code: currentCode, code_ki: ($('pp-code-ki')||{}).value||''}).then(function(res){
        var h=$('pp-ki-hint'); if(h) h.textContent=(res&&res.message)||'Erreur';
        if(res&&res.success&&res.row) renderPpDossier(res.row, currentCode, 'passeport');
      });
    };
    var send=$('pp-nif-send');
    if(send) send.onclick=function(){
      fdAjax('passeport_nif_assign', {code: currentCode, nif: ($('pp-nif-input')||{}).value||''}).then(function(res){
        var h=$('pp-nif-hint'); if(h) h.textContent=(res&&res.message)||'Erreur';
        if(res&&res.success&&res.row) renderPpDossier(res.row, currentCode, 'nif');
      });
    };
  }
  function openDossier(code){
    closeList();
    showDossier(true);
    $('pp-dossier-body').innerHTML='<p class="hub-list-empty">Chargement…</p>';
    fdAjax('passeport_lookup', {code: code}).then(function(res){
      if(!res || !res.found || !res.row){
        $('pp-dossier-body').innerHTML='<p class="hub-list-empty">'+(res&&res.message?res.message:'Dossier introuvable.')+'</p>';
        return;
      }
      renderPpDossier(res.row, res.code, res.type);
    }).catch(function(){
      $('pp-dossier-body').innerHTML='<p class="hub-list-empty">Erreur réseau.</p>';
    });
  }
  document.querySelectorAll('.pp-bloc').forEach(function(bloc){
    bloc.addEventListener('click', function(){ openList(bloc.getAttribute('data-pp-bloc')||''); });
  });
  $('hub-list-close').addEventListener('click', closeList);
  $('hub-list-veil').addEventListener('click', closeList);
  $('hub-list-search').addEventListener('input', function(){
    var q=String(this.value||'').toLowerCase();
    paintRows(currentRows.filter(function(r){
      return [r.code, personName(r), r.email, r.telephone].join(' ').toLowerCase().indexOf(q)!==-1;
    }));
  });
  $('hub-list-body').addEventListener('click', function(e){
    var row=e.target.closest('[data-open]');
    if(row) openDossier(row.getAttribute('data-open')||'');
  });
  $('pp-dossier-back').addEventListener('click', function(){ showDossier(false); });
  $('pp-search-btn').addEventListener('click', function(){ openDossier(($('pp-search-input')||{}).value||''); });
  $('pp-refresh').addEventListener('click', function(){ window.location.reload(); });
})();
</script>
