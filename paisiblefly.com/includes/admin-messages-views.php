<?php
/** Vues Messages : TikTok, Instagram, Messenger, Agent AI, SMS. */
?>
        <section id="view-tiktok" class="soc-view" hidden aria-label="TikTok">
          <div class="soc-app soc-tiktok" data-soc-platform="tiktok">
            <aside class="soc-side">
              <div class="soc-side-head">
                <h2><i class="fa-brands fa-tiktok"></i> TikTok</h2>
                <div class="soc-side-actions">
                  <button type="button" class="soc-ico soc-refresh" title="Actualiser"><i class="fa-solid fa-rotate"></i></button>
                  <button type="button" class="soc-ico soc-settings" title="Paramètres"><i class="fa-solid fa-gear"></i></button>
                  <button type="button" class="soc-ico soc-back" title="Retour au menu"><i class="fa-solid fa-arrow-left"></i></button>
                  <button type="button" class="soc-ico soc-back" title="Fermer"><i class="fa-solid fa-xmark"></i></button>
                </div>
              </div>
              <div class="soc-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" class="soc-inbox-search" placeholder="Rechercher" autocomplete="off" />
              </div>
              <div class="soc-inbox-list"><div class="soc-empty">Chargement des messages…</div></div>
            </aside>
            <div class="soc-main">
              <div class="soc-thread-head">
                <div class="soc-thread-head-left">
                  <button type="button" class="soc-mob-back" title="Discussions"><i class="fa-solid fa-arrow-left"></i></button>
                  <div class="soc-av">TT</div>
                  <div>
                    <h3 class="soc-thread-title">Sélectionnez une conversation</h3>
                    <p class="soc-thread-sub">TikTok · Paisible Fly</p>
                  </div>
                </div>
              </div>
              <div class="soc-inbox-thread"><div class="soc-empty">Sélectionnez une conversation</div></div>
              <div class="soc-composer">
                <input type="text" class="soc-composer-input" placeholder="Sélectionnez une conversation…" disabled />
                <button type="button" class="soc-send" disabled><i class="fa-solid fa-paper-plane"></i></button>
              </div>
            </div>
          </div>
        </section>

        <section id="view-instagram" class="soc-view" hidden aria-label="Instagram">
          <div class="soc-app soc-instagram" data-soc-platform="instagram">
            <aside class="soc-side">
              <div class="soc-side-head">
                <h2><i class="fa-brands fa-instagram"></i> Instagram</h2>
                <div class="soc-side-actions">
                  <button type="button" class="soc-ico soc-refresh" title="Actualiser"><i class="fa-solid fa-rotate"></i></button>
                  <button type="button" class="soc-ico soc-settings" title="Paramètres"><i class="fa-solid fa-gear"></i></button>
                  <button type="button" class="soc-ico soc-back" title="Retour au menu"><i class="fa-solid fa-arrow-left"></i></button>
                  <button type="button" class="soc-ico soc-back" title="Fermer"><i class="fa-solid fa-xmark"></i></button>
                </div>
              </div>
              <div class="soc-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" class="soc-inbox-search" placeholder="Rechercher" autocomplete="off" />
              </div>
              <div class="soc-inbox-list"><div class="soc-empty">Chargement des messages…</div></div>
            </aside>
            <div class="soc-main">
              <div class="soc-thread-head">
                <div class="soc-thread-head-left">
                  <button type="button" class="soc-mob-back" title="Discussions"><i class="fa-solid fa-arrow-left"></i></button>
                  <div class="soc-av">IG</div>
                  <div>
                    <h3 class="soc-thread-title">Sélectionnez une conversation</h3>
                    <p class="soc-thread-sub">Instagram · Paisible Fly</p>
                  </div>
                </div>
              </div>
              <div class="soc-inbox-thread"><div class="soc-empty">Sélectionnez une conversation</div></div>
              <div class="soc-composer">
                <input type="text" class="soc-composer-input" placeholder="Sélectionnez une conversation…" disabled />
                <button type="button" class="soc-send" disabled><i class="fa-solid fa-paper-plane"></i></button>
              </div>
            </div>
          </div>
        </section>

        <section id="view-messenger" class="soc-view" hidden aria-label="Messenger">
          <div class="soc-app soc-messenger" data-soc-platform="messenger">
            <aside class="soc-side">
              <div class="soc-side-head">
                <h2><i class="fa-brands fa-facebook-messenger"></i> Messenger</h2>
                <div class="soc-side-actions">
                  <button type="button" class="soc-ico soc-refresh" title="Actualiser"><i class="fa-solid fa-rotate"></i></button>
                  <button type="button" class="soc-ico soc-settings" title="Paramètres"><i class="fa-solid fa-gear"></i></button>
                  <button type="button" class="soc-ico soc-back" title="Retour au menu"><i class="fa-solid fa-arrow-left"></i></button>
                  <button type="button" class="soc-ico soc-back" title="Fermer"><i class="fa-solid fa-xmark"></i></button>
                </div>
              </div>
              <p class="soc-page-wa" id="ms-inbox-wa" hidden></p>
              <div class="soc-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" class="soc-inbox-search" placeholder="Rechercher" autocomplete="off" />
              </div>
              <div class="soc-inbox-list"><div class="soc-empty">Chargement des messages…</div></div>
            </aside>
            <div class="soc-main">
              <div class="soc-thread-head">
                <div class="soc-thread-head-left">
                  <button type="button" class="soc-mob-back" title="Discussions"><i class="fa-solid fa-arrow-left"></i></button>
                  <div class="soc-av">MS</div>
                  <div>
                    <h3 class="soc-thread-title">Sélectionnez une conversation</h3>
                    <p class="soc-thread-sub">Messenger · Paisible Fly</p>
                  </div>
                </div>
              </div>
              <div class="soc-inbox-thread"><div class="soc-empty">Sélectionnez une conversation</div></div>
              <div class="soc-composer">
                <input type="text" class="soc-composer-input" placeholder="Sélectionnez une conversation…" disabled />
                <button type="button" class="soc-send" disabled><i class="fa-solid fa-paper-plane"></i></button>
              </div>
            </div>
          </div>
        </section>

        <section id="view-keyna" hidden aria-label="Agent AI">
          <div class="wa-app" id="keyna-app">
            <aside class="wa-rail" aria-label="Navigation Agent AI">
              <button type="button" class="wa-rail-btn is-on" title="Discussions" id="keyna-rail-chats">
                <i class="fa-solid fa-comments"></i>
                <span class="wa-rail-badge" id="keyna-rail-unread" hidden>0</span>
              </button>
              <button type="button" class="wa-rail-btn" title="Actualiser" id="keyna-inbox-refresh"><i class="fa-solid fa-rotate"></i></button>
              <button type="button" class="wa-rail-btn" title="Paramètres" id="keyna-rail-settings"><i class="fa-solid fa-gear"></i></button>
              <div class="wa-rail-spacer"></div>
              <button type="button" class="wa-rail-btn" title="Retour au menu" id="keyna-app-back"><i class="fa-solid fa-arrow-left"></i></button>
            </aside>
            <aside class="wa-side">
              <div class="wa-side-head">
                <h2><i class="fa-solid fa-robot"></i> Agent AI</h2>
                <div class="wa-side-actions">
                  <button type="button" class="wa-ico" id="keyna-side-refresh" title="Actualiser"><i class="fa-solid fa-rotate"></i></button>
                  <button type="button" class="wa-ico" id="keyna-open-win" title="Ouvrir Keyna"><i class="fa-solid fa-up-right-from-square"></i></button>
                  <button type="button" class="wa-ico" id="keyna-app-back-side" title="Retour"><i class="fa-solid fa-xmark"></i></button>
                </div>
              </div>
              <div class="wa-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="keyna-inbox-search" placeholder="Rechercher un client" autocomplete="off" />
              </div>
              <div class="wa-filters" role="tablist">
                <button type="button" class="wa-filter is-on" data-keyna-filter="all">Toutes</button>
                <button type="button" class="wa-filter" data-keyna-filter="unread">Non lues <span id="keyna-filter-unread-n"></span></button>
                <button type="button" class="wa-filter" data-keyna-filter="transferred">Transfert <span id="keyna-filter-transfer-n"></span></button>
                <button type="button" class="wa-filter" data-keyna-filter="treated">Traité <span id="keyna-filter-treated-n"></span></button>
              </div>
              <div class="wa-inbox-list" id="keyna-inbox-list">
                <div class="wa-inbox-empty">Chargement des clients…</div>
              </div>
            </aside>
            <div class="wa-main">
              <div class="wa-thread-head">
                <div class="wa-thread-head-left">
                  <button type="button" class="wa-mob-back" id="keyna-mob-back" title="Discussions"><i class="fa-solid fa-arrow-left"></i></button>
                  <div class="wa-av" id="keyna-thread-av">AI</div>
                  <div class="min-w-0">
                    <h3 id="keyna-thread-title">Sélectionnez une conversation</h3>
                    <p class="sub" id="keyna-thread-sub">Keyna Lundvall · Paisible Fly</p>
                  </div>
                </div>
              </div>
              <div class="wa-inbox-thread" id="keyna-inbox-thread">
                <div class="wa-inbox-empty">Sélectionnez une conversation</div>
              </div>
              <div id="keyna-form-lock" hidden></div>
              <p id="keyna-form-lock-txt" hidden></p>
              <div class="wa-composer" id="keyna-composer">
                <button type="button" class="wa-ico" id="keyna-attach" title="Joindre" disabled><i class="fa-solid fa-plus"></i></button>
                <button type="button" class="wa-ico" id="keyna-emoji" title="Emoji" disabled><i class="fa-regular fa-face-smile"></i></button>
                <input type="text" id="keyna-composer-input" placeholder="Écrire à ce client" autocomplete="off" disabled />
                <button type="button" class="wa-ico" id="keyna-send" title="Envoyer" disabled><i class="fa-solid fa-paper-plane"></i></button>
              </div>
            </div>
          </div>
        </section>

        <section id="view-sms-infobip" hidden aria-label="SMS Infobip">
          <div class="pf-sms-shell">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin:0 0 .65rem;">
              <button type="button" class="js-pf-msg-back" id="pf-sms-back" title="Retour au menu" style="background:#0b3d6e;color:#fff;border:0;border-radius:.85rem;padding:.55rem .9rem;font-weight:800;cursor:pointer;">
                <i class="fa-solid fa-arrow-left"></i> Retour au menu
              </button>
              <button type="button" class="js-pf-msg-back" id="pf-sms-close" title="Fermer" style="width:2.4rem;height:2.4rem;border:0;border-radius:.7rem;background:#e2e8f0;color:#0f172a;font-weight:900;cursor:pointer;">
                <i class="fa-solid fa-xmark"></i>
              </button>
            </div>
            <h2 class="pf-sms-pane-title"><i class="fa-solid fa-comment-sms"></i> SMS Infobip</h2>
            <div class="pf-sms-layout" id="pf-sms-root">
              <div class="pf-sms-top">
                <div class="settings-card">
                  <h3><i class="fa-solid fa-magnifying-glass"></i> Recherche</h3>
                  <p class="hint">Dossier, nom ou numéro de téléphone.</p>
                  <div class="pf-sms-search-wrap">
                    <div class="pf-sms-search-row">
                      <i class="fa-solid fa-magnifying-glass"></i>
                      <input type="search" id="pf-sms-search" placeholder="B-534-242, nom ou +243…" autocomplete="off" />
                    </div>
                    <div class="pf-sms-suggest" id="pf-sms-suggest"></div>
                  </div>
                  <div class="pf-sms-pills" id="pf-sms-pills"></div>
                </div>
                <div class="settings-card">
                  <div class="settings-card-head">
                    <h3><i class="fa-solid fa-layer-group"></i> Blocs de contacts</h3>
                  </div>
                  <p class="hint">Choisissez un service, puis un dossier pour remplir les destinataires.</p>
                  <div class="settings-field">
                    <label for="pf-sms-service">Service</label>
                    <select id="pf-sms-service" class="pf-sms-select">
                      <option value="">Choisir un service</option>
                      <option value="bourses">Bourses</option>
                      <option value="passeport">Passeport</option>
                      <option value="nif">NIF</option>
                      <option value="rdv">Rendez-vous</option>
                    </select>
                  </div>
                  <p class="pf-sms-bloc-banner" id="pf-sms-bloc-banner" hidden></p>
                  <p class="pf-sms-bloc-status" id="pf-sms-bloc-status"></p>
                  <div class="pf-sms-blocs-wrap">
                    <div class="pf-sms-blocs" id="pf-sms-blocs"></div>
                  </div>
                </div>
              </div>
              <div class="pf-sms-mid">
                <div class="settings-card pf-sms-manual-card">
                  <div class="settings-card-head">
                    <h3><i class="fa-solid fa-address-book"></i> Annuaire <span class="pf-sms-count-pill" id="pf-sms-dir-count">0</span></h3>
                    <button type="button" id="pf-sms-dir-toggle" class="pf-sms-dir-btn" aria-expanded="true">
                      <i class="fa-solid fa-chevron-up" aria-hidden="true"></i> Masquer la liste
                    </button>
                  </div>
                  <div class="pf-sms-dir-body" id="pf-sms-dir-body">
                    <div class="pf-sms-dir-actions">
                      <button type="button" class="pf-sms-dir-btn pf-sms-dir-btn-primary" id="pf-sms-dir-select-all">Tout sélectionner</button>
                      <button type="button" class="pf-sms-dir-btn" id="pf-sms-clear-recipients">Vider</button>
                      <button type="button" class="pf-sms-dir-btn" id="pf-sms-dir-reload">Actualiser</button>
                    </div>
                    <div class="pf-sms-dir-filter">
                      <input type="search" id="pf-sms-dir-filter" class="pf-sms-select" placeholder="Filtrer nom, numéro ou dossier" autocomplete="off" />
                    </div>
                    <p class="pf-sms-dir-status" id="pf-sms-dir-status"></p>
                    <div class="pf-sms-dir-list" id="pf-sms-dir-list"></div>
                  </div>
                  <h3 style="margin-top:.8rem"><i class="fa-solid fa-user-plus"></i> Ajout manuel</h3>
                  <div class="pf-sms-manual pf-sms-manual-named">
                    <input type="text" id="pf-sms-manual-name" placeholder="Nom" autocomplete="off" />
                    <input type="tel" id="pf-sms-manual-tel" placeholder="Téléphone" autocomplete="off" />
                    <button type="button" id="pf-sms-manual-add">Ajouter</button>
                  </div>
                  <div class="pf-sms-import-row">
                    <button type="button" class="pf-sms-import-btn" id="pf-sms-import-btn"><i class="fa-solid fa-file-import"></i> Importer</button>
                    <input type="file" id="pf-sms-import-file" accept=".csv,.txt,.xlsx,.vcf" hidden />
                    <span class="pf-sms-import-hint">CSV : nom, téléphone</span>
                  </div>
                  <div class="pf-sms-import-loading" id="pf-sms-import-loading" hidden>
                    <span class="pf-sms-import-spinner"></span> Lecture du fichier…
                  </div>
                  <div class="pf-sms-import-preview" id="pf-sms-import-preview" hidden>
                    <p class="pf-sms-import-preview-msg" id="pf-sms-import-preview-msg"></p>
                    <div class="pf-sms-import-preview-actions" id="pf-sms-import-preview-actions"></div>
                  </div>
                </div>
              </div>
              <div class="pf-sms-bottom">
                <div class="settings-card">
                  <h3><i class="fa-solid fa-comment-sms"></i> Message</h3>
                  <p class="hint">Le texte part vers les destinataires choisis.</p>
                  <textarea id="pf-sms-text" class="pf-sms-text" rows="5" placeholder="Votre message…"></textarea>
                  <div class="pf-sms-meta" id="pf-sms-meta">
                    <span id="pf-sms-counter">0 caractère · 0 SMS</span>
                    <span id="pf-sms-encoding">GSM-7</span>
                    <span><span class="pf-sms-count-pill" id="pf-sms-count-pill">0</span> destinataire(s)</span>
                  </div>
                  <div class="pf-sms-actions">
                    <button type="button" class="pf-sms-send" id="pf-sms-send"><i class="fa-solid fa-paper-plane"></i> <span>Envoyer</span></button>
                  </div>
                  <p class="pf-sms-status" id="pf-sms-status"></p>
                </div>
              </div>
            </div>
          </div>
        </section>
