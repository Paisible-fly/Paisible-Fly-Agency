<?php
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();
require_once __DIR__ . '/lib/pp-hub.php';
pf_sub_pp_handle_ajax();
$pageTitle = 'Paiement à la Bank BCDC';
$pageNav = 'services';
$pageService = 'passeport';
$pagePasseport = 'bcdc';
require __DIR__ . '/layout/header.php';
?>
<style>
.bcdc-stage{width:100%;max-width:920px;margin:0 auto}
.bcdc-head{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:1.1rem}
.bcdc-title{margin:0;font-size:1.25rem;font-weight:850;color:#0b3d6e;display:flex;align-items:center;gap:.55rem}
.bcdc-title i{color:#1565c0}
.bcdc-sub{margin:.35rem 0 0;font-size:.85rem;font-weight:600;color:#64748b}
.pp-refresh-btn{background:#fff;color:#0b3d6e;border:1px solid #cbd5e1;border-radius:999px;padding:.7rem 1.1rem;font-weight:800;cursor:pointer}
.bcdc-card{background:linear-gradient(180deg,#fff,#f8fafc);border:1px solid #e2e8f0;border-radius:1.25rem;padding:1.15rem 1.2rem 1.25rem;box-shadow:0 14px 36px rgba(15,40,80,.08)}
.bcdc-pick-row{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(180px,.9fr);gap:1rem;align-items:stretch;margin-bottom:1.15rem}
.bcdc-label{display:block;font-size:.72rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#64748b;margin-bottom:.4rem}
.bcdc-combo-row{display:flex;flex-direction:column;gap:.5rem}
.bcdc-input,.bcdc-select{width:100%;border:1px solid #cbd5e1;border-radius:.75rem;padding:.7rem .9rem;font-weight:700;color:#0b3d6e;background:#fff}
.bcdc-input:focus,.bcdc-select:focus{border-color:#0ea5e9;outline:0;box-shadow:0 0 0 3px rgba(14,165,233,.18)}
.bcdc-input.is-locked,.bcdc-input[readonly]{background:#f1f5f9;cursor:not-allowed}
.bcdc-hint{margin:.4rem 0 0;min-height:1.1em;font-size:.75rem;font-weight:600;color:#64748b}
.bcdc-hint.is-err{color:#b91c1c}
.bcdc-already{display:none;margin-top:.55rem;padding:.65rem .8rem;border-radius:.75rem;background:linear-gradient(135deg,#fff7ed,#ffedd5);border:1px solid #fdba74;color:#9a3412;font-size:.8rem;font-weight:700;line-height:1.45;align-items:flex-start;gap:.5rem}
.bcdc-already:not([hidden]){display:flex}
.bcdc-picked{border:1px dashed #94a3b8;border-radius:1rem;background:linear-gradient(145deg,#eff6ff,#f8fafc);padding:1rem 1.05rem;display:flex;flex-direction:column;justify-content:center;min-height:5.5rem}
.bcdc-picked.is-on{border-style:solid;border-color:#93c5fd;background:linear-gradient(145deg,#dbeafe,#eff6ff)}
.bcdc-picked-code{font-size:1.15rem;font-weight:900;letter-spacing:.04em;color:#0b3d6e}
.bcdc-picked-name{margin-top:.35rem;font-size:.92rem;font-weight:700;color:#334155;word-break:break-word}
.bcdc-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.85rem;margin-bottom:1.15rem}
.bcdc-submit-btn{border:none;background:linear-gradient(135deg,#0b3d6e,#1565c0);color:#fff;font-weight:850;font-size:.92rem;padding:.95rem 1.25rem;border-radius:.9rem;cursor:pointer;width:100%;display:inline-flex;align-items:center;justify-content:center;gap:.55rem}
.bcdc-submit-btn:disabled,.bcdc-submit-btn.is-blocked{opacity:.55;cursor:not-allowed;background:linear-gradient(135deg,#94a3b8,#64748b)}
.bcdc-submit-hint{margin:.45rem 0 0;min-height:1.1em;font-size:.78rem;font-weight:600;color:#64748b;text-align:center}
.bcdc-submit-hint.is-err{color:#b91c1c}.bcdc-submit-hint.is-ok{color:#047857}
@media(max-width:760px){.bcdc-pick-row,.bcdc-fields{grid-template-columns:1fr}}
</style>
<div class="bcdc-stage">
  <header class="bcdc-head">
    <div>
      <h2 class="bcdc-title"><i class="fa-solid fa-building-columns"></i> Paiement à la Bank BCDC</h2>
      <p class="bcdc-sub">Dossiers passeport dont le paiement est confirmé</p>
    </div>
    <button type="button" id="bcdc-refresh" class="pp-refresh-btn">Actualiser</button>
  </header>
  <div class="bcdc-card">
    <div class="bcdc-pick-row">
      <div class="bcdc-combo">
        <label class="bcdc-label" for="bcdc-filter">Dossier payé</label>
        <div class="bcdc-combo-row">
          <input type="text" id="bcdc-filter" class="bcdc-input" maxlength="12"
                 placeholder="Rechercher PB-XXX-XXX · PP-XXX-XXX · PS-XXX-XXX" autocomplete="off">
          <select id="bcdc-select" class="bcdc-select">
            <option value="">— Choisir un dossier —</option>
          </select>
        </div>
        <p class="bcdc-hint" id="bcdc-hint"></p>
        <div class="bcdc-already" id="bcdc-already" hidden>
          <i class="fa-solid fa-bell"></i>
          <span id="bcdc-already-text"></span>
        </div>
      </div>
      <div class="bcdc-picked" id="bcdc-picked">
        <div class="bcdc-picked-code" id="bcdc-picked-code">—</div>
        <div class="bcdc-picked-name" id="bcdc-picked-name">Aucun dossier sélectionné</div>
      </div>
    </div>
    <div class="bcdc-fields">
      <div class="bcdc-field">
        <label class="bcdc-label" for="bcdc-code-input">Code</label>
        <input type="text" id="bcdc-code-input" class="bcdc-input" autocomplete="off" placeholder="0001365893/15051/2026/KIN">
      </div>
      <div class="bcdc-field">
        <label class="bcdc-label" for="bcdc-code-ki">Code KI</label>
        <input type="text" id="bcdc-code-ki" class="bcdc-input" autocomplete="off" placeholder="KI02AA022677626">
      </div>
      <div class="bcdc-field">
        <label class="bcdc-label" for="bcdc-fait-a">Fait à :</label>
        <select id="bcdc-fait-a" class="bcdc-select">
          <option value="">— Choisir —</option>
          <option value="Kinshasa, le">Kinshasa, le</option>
          <option value="Lubumbashi, le">Lubumbashi, le</option>
          <option value="Kolwezi, le">Kolwezi, le</option>
        </select>
      </div>
      <div class="bcdc-field">
        <label class="bcdc-label" for="bcdc-date">Date :</label>
        <input type="date" id="bcdc-date" class="bcdc-input">
      </div>
    </div>
    <button type="button" id="bcdc-submit" class="bcdc-submit-btn">
      <i class="fa-solid fa-paper-plane"></i> Enregistré et envoyer
    </button>
    <p class="bcdc-submit-hint" id="bcdc-submit-hint"></p>
  </div>
</div>
<script>
(function () {
  function $(id){ return document.getElementById(id); }
  var filterEl=$('bcdc-filter'), selectEl=$('bcdc-select'), hintEl=$('bcdc-hint');
  var alreadyEl=$('bcdc-already'), alreadyText=$('bcdc-already-text');
  var picked=$('bcdc-picked'), pickedCode=$('bcdc-picked-code'), pickedName=$('bcdc-picked-name');
  var codeInput=$('bcdc-code-input'), codeKi=$('bcdc-code-ki'), faitA=$('bcdc-fait-a'), dateEl=$('bcdc-date');
  var submitBtn=$('bcdc-submit'), submitHint=$('bcdc-submit-hint');
  var allRows=[], loading=false;
  function setHint(msg, ok){ if(!hintEl) return; hintEl.textContent=msg||''; hintEl.classList.toggle('is-err', ok===false); }
  function setSubmitHint(msg, ok){ if(!submitHint) return; submitHint.textContent=msg||''; submitHint.className='bcdc-submit-hint'+(ok===false?' is-err':(ok===true?' is-ok':'')); }
  function fmtSentAt(iso){ var s=String(iso||''); var m=s.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/); return m?(m[3]+'/'+m[2]+'/'+m[1]+' '+m[4]+':'+m[5]):''; }
  function normalizeCode(raw){ var s=String(raw||'').toUpperCase().replace(/\s+/g,'').replace(/[^A-Z0-9\-]/g,''); var m=s.match(/^(PB|PP|PS)(\d{3})(\d{3})$/); return m?(m[1]+'-'+m[2]+'-'+m[3]):s; }
  function showAlready(row){
    if(!alreadyEl||!alreadyText) return;
    if(row&&row.bcdc_sent){
      var by=String(row.bcdc_sent_by||'un administrateur').trim()||'un administrateur';
      var when=fmtSentAt(row.bcdc_sent_at);
      alreadyText.textContent='Ce dossier a déjà reçu la preuve de paiement envoyée par '+by+(when?(' · '+when):'')+'. Envoi bloqué — dossier déjà traité.';
      alreadyEl.hidden=false;
    } else { alreadyText.textContent=''; alreadyEl.hidden=true; }
  }
  function syncSubmitState(row){
    var blocked=!!(row&&row.bcdc_sent);
    if(submitBtn){ submitBtn.disabled=blocked; submitBtn.classList.toggle('is-blocked', blocked); }
    if(blocked) setSubmitHint('Ce dossier est déjà traité. La preuve a déjà été envoyée'+(row.bcdc_sent_by?(' par '+row.bcdc_sent_by):'')+'.', false);
  }
  function syncCodeKiFromRow(row){
    if(!codeKi) return;
    var savedKi=row?String(row.code_ki||'').trim():'';
    if(savedKi!==''){ codeKi.value=savedKi; codeKi.readOnly=true; codeKi.classList.add('is-locked'); }
    else { if(codeKi.readOnly) codeKi.value=''; codeKi.readOnly=false; codeKi.classList.remove('is-locked'); }
  }
  function updatePicked(){
    var code=selectEl?String(selectEl.value||''):'';
    var row=allRows.find(function(r){ return r.code===code; });
    if(pickedCode) pickedCode.textContent=row?row.code:'—';
    if(pickedName) pickedName.textContent=row?(row.nom_complet||'—'):'Aucun dossier sélectionné';
    if(picked) picked.classList.toggle('is-on', !!row);
    showAlready(row||null); syncSubmitState(row||null); syncCodeKiFromRow(row||null);
  }
  function fillSelect(q){
    if(!selectEl) return;
    var query=normalizeCode(q||(filterEl&&filterEl.value)||'');
    var prev=String(selectEl.value||'');
    var filtered=!query?allRows.slice():allRows.filter(function(r){
      return String(r.code||'').indexOf(query)>=0 || String(r.nom_complet||'').toUpperCase().indexOf(query.toUpperCase())>=0;
    });
    selectEl.innerHTML='';
    var opt0=document.createElement('option'); opt0.value='';
    opt0.textContent=filtered.length?('— '+filtered.length+' dossier'+(filtered.length>1?'s':'')+' payé'+(filtered.length>1?'s':'')+' —'):'— Aucun dossier payé —';
    selectEl.appendChild(opt0);
    filtered.forEach(function(r){
      var opt=document.createElement('option'); opt.value=r.code;
      opt.textContent=(r.bcdc_sent?'✓ ':'')+r.code+' · '+(r.nom_complet||'—')+(r.bcdc_sent&&r.bcdc_sent_by?(' · envoyé par '+r.bcdc_sent_by):'');
      selectEl.appendChild(opt);
    });
    if(prev&&filtered.some(function(r){ return r.code===prev; })) selectEl.value=prev;
    else if(filtered.length===1&&query) selectEl.value=filtered[0].code;
    updatePicked();
    setHint(allRows.length?(filtered.length+' / '+allRows.length+' dossier(s) payé(s)'):'Aucun dossier avec paiement confirmé', true);
  }
  function loadList(){
    if(loading) return; loading=true; setHint('Chargement…', true);
    var fd=new FormData(); fd.append('ajax','passeport_bcdc_list');
    fetch('/bank.php',{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){ return r.json(); }).then(function(data){
      if(!data||!data.success) throw new Error((data&&data.message)||'Chargement impossible');
      allRows=Array.isArray(data.rows)?data.rows:[]; fillSelect();
    }).catch(function(ex){ allRows=[]; fillSelect(); setHint(ex.message||'Erreur réseau', false); }).finally(function(){ loading=false; });
  }
  if(filterEl) filterEl.addEventListener('input', function(){ fillSelect(filterEl.value); });
  if(selectEl) selectEl.addEventListener('change', updatePicked);
  if($('bcdc-refresh')) $('bcdc-refresh').addEventListener('click', loadList);
  if(dateEl&&!dateEl.value){ var d=new Date(); dateEl.value=d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0'); }
  if(submitBtn) submitBtn.addEventListener('click', function(){
    var codeDossier=selectEl?String(selectEl.value||''):'';
    var selected=allRows.find(function(r){ return r.code===codeDossier; });
    if(selected&&selected.bcdc_sent){ setSubmitHint('Ce dossier est déjà traité. Preuve déjà envoyée par '+(selected.bcdc_sent_by||'un administrateur')+'.', false); return; }
    var codeExtra=codeInput?String(codeInput.value||'').trim():'';
    var kiVal=codeKi?String(codeKi.value||'').trim():'';
    var lieu=faitA?String(faitA.value||''):'';
    var dateVal=dateEl?String(dateEl.value||''):'';
    if(!codeDossier){ setSubmitHint('Choisissez d’abord un dossier payé.', false); return; }
    if(!codeExtra){ setSubmitHint('Insérez le Code (ex. 0001365893/15051/2026/KIN).', false); return; }
    if(!kiVal){ setSubmitHint('Insérez le Code KI.', false); return; }
    if(!lieu){ setSubmitHint('Choisissez « Fait à ».', false); return; }
    if(!dateVal){ setSubmitHint('Choisissez une date.', false); return; }
    submitBtn.disabled=true; setSubmitHint('Génération de l’attestation et envoi du mail…', true);
    var fd=new FormData();
    fd.append('ajax','passeport_bcdc_send'); fd.append('code',codeDossier);
    fd.append('bank_code',codeExtra); fd.append('code_ki',kiVal); fd.append('fait_a',lieu); fd.append('date',dateVal);
    fetch('/bank.php',{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){ return r.text(); }).then(function(raw){
      var data=null; try{ data=JSON.parse(raw); }catch(_){ throw new Error('Réponse serveur illisible.'); }
      if(!data||!data.success) throw new Error((data&&data.message)||'Envoi impossible');
      setSubmitHint((data.message||'Envoyé')+(data.email?(' → '+data.email):'')+(data.bank_auto?' · Payé à la banque coché':''), true);
      var idx=allRows.findIndex(function(r){ return r.code===codeDossier; });
      if(idx>=0){ allRows[idx].bcdc_sent=true; allRows[idx].bcdc_sent_by=data.agent||''; allRows[idx].bcdc_sent_at=new Date().toISOString(); }
      fillSelect(filterEl?filterEl.value:'');
    }).catch(function(ex){ setSubmitHint(ex.message||'Erreur réseau', false); if(submitBtn) submitBtn.disabled=false; }).finally(function(){
      var rowNow=allRows.find(function(r){ return r.code===codeDossier; });
      if(rowNow&&rowNow.bcdc_sent) syncSubmitState(rowNow); else if(submitBtn) submitBtn.disabled=false;
    });
  });
  loadList();
})();
</script>
<?php require __DIR__ . '/layout/footer.php'; ?>
