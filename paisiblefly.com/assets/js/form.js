/**
 * Formulaire Bourse Paisible Fly — Logique interactive
 */
(function () {
    'use strict';

    const form = document.getElementById('bourse-form');
    const formWrapper = document.getElementById('form-wrapper');
    const successScreen = document.getElementById('success-screen');
    const modal = document.getElementById('info-modal');
    const modalBody = document.getElementById('modal-body');
    const modalCloseBtn = document.getElementById('modal-close-btn');

    const photoInput = document.getElementById('photo');
    const photoPreview = document.getElementById('photo-preview');
    const phoneInput = document.getElementById('telephone');
    const countryCodeDisplay = document.getElementById('country-code');
    const codePaysHidden = document.getElementById('code_pays');
    const nationaliteSelect = document.getElementById('nationalite');
    const programmeSelect = document.getElementById('programme');
    const filiereSelect = document.getElementById('filiere');
    const professionField = document.getElementById('profession');
    const professionGroup = document.getElementById('profession-group');
    const employeRadios = document.querySelectorAll('input[name="employe"]');
    const submitBtn = document.getElementById('submit-btn');
    const btnRetour = document.getElementById('btn-retour');
    const btnDownload = document.getElementById('btn-download');
    const successMessage = document.getElementById('success-message');
    const numeroDossierInput = document.getElementById('numero_dossier');
    const dossierHidden = document.getElementById('dossier_number');

    // Soumission + téléchargement intégrés dans index.php (même config SMTP que le site)
    const SUBMIT_URL = form.getAttribute('data-submit-url') || 'index.php';
    const DOWNLOAD_BASE = form.getAttribute('data-download-url') || SUBMIT_URL;

    let downloadToken = null;
    let previewDossier = null;

    /** Génère un aperçu B-XXX-XXX (unique au chargement / refresh) */
    function generatePreviewDossier() {
        const a = String(Math.floor(Math.random() * 1000)).padStart(3, '0');
        const b = String(Math.floor(Math.random() * 1000)).padStart(3, '0');
        return 'B-' + a + '-' + b;
    }

    function refreshDossierDisplay() {
        previewDossier = generatePreviewDossier();
        if (numeroDossierInput) numeroDossierInput.value = previewDossier;
        if (dossierHidden) dossierHidden.value = previewDossier;
    }

    function initCountries() {
        if (typeof COUNTRIES === 'undefined') return;
        COUNTRIES.forEach(function (country) {
            const opt = document.createElement('option');
            opt.value = country.name;
            opt.textContent = country.name;
            if (country.code === 'CD') opt.selected = true;
            nationaliteSelect.appendChild(opt);
        });
    }

    function detectCountryCode(phone) {
        const digits = phone.replace(/\D/g, '');
        if (!digits) return 'CD';
        // Codes triés du plus long au plus court dans countries.js
        for (let i = 0; i < PHONE_CODES.length; i++) {
            if (digits.startsWith(PHONE_CODES[i][0])) {
                return PHONE_CODES[i][1];
            }
        }
        return '--';
    }

    function updatePhoneCode() {
        const code = detectCountryCode(phoneInput.value);
        countryCodeDisplay.textContent = code;
        codePaysHidden.value = code;
    }

    function handlePhotoPreview(e) {
        const file = e.target.files[0];
        if (!file) {
            photoPreview.innerHTML = '<span class="photo-placeholder">PHOTO</span>';
            return;
        }
        const allowed = ['image/jpeg', 'image/png'];
        if (!allowed.includes(file.type)) {
            alert('Formats acceptés : JPG et PNG uniquement.');
            photoInput.value = '';
            photoPreview.innerHTML = '<span class="photo-placeholder">PHOTO</span>';
            return;
        }
        const reader = new FileReader();
        reader.onload = function (ev) {
            photoPreview.innerHTML = '<img src="' + ev.target.result + '" alt="Aperçu photo">';
        };
        reader.readAsDataURL(file);
    }

    function toggleProfession() {
        const selected = document.querySelector('input[name="employe"]:checked');
        const active = selected && selected.value === 'Oui';
        professionField.disabled = !active;
        professionField.required = active;
        professionGroup.classList.toggle('disabled', !active);
        if (!active) professionField.value = '';
    }

    function updateFilieres() {
        const programme = programmeSelect.value;
        filiereSelect.innerHTML = '<option value="">— Sélectionnez —</option>';
        filiereSelect.required = false;

        if (programme === 'Enseignements Supérieures (Bachelor)') {
            filiereSelect.disabled = false;
            filiereSelect.required = true;
            FILIERES_BACHELOR.forEach(function (f) {
                const opt = document.createElement('option');
                opt.value = f;
                opt.textContent = f;
                filiereSelect.appendChild(opt);
            });
        } else if (programme === 'Mastère') {
            filiereSelect.disabled = false;
            filiereSelect.required = true;
            FILIERES_MASTERE.forEach(function (f) {
                const opt = document.createElement('option');
                opt.value = f;
                opt.textContent = f;
                filiereSelect.appendChild(opt);
            });
        } else {
            filiereSelect.disabled = true;
            filiereSelect.value = '';
        }
    }

    function showModal(text) {
        modalBody.textContent = text;
        modal.classList.add('active');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    function hideModal() {
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    function handleProgrammeChange() {
        const programme = programmeSelect.value;
        updateFilieres();

        if (programme === 'Doctorat en administration des affaires (DBA)') {
            showModal(MODAL_TEXTS.dba);
        } else if (programme === 'Formation Professionnelle') {
            showModal(MODAL_TEXTS.formation);
        }
    }

    function clearFieldErrors() {
        form.querySelectorAll('.error').forEach(function (el) {
            el.classList.remove('error');
        });
    }

    function validateForm() {
        clearFieldErrors();
        const errors = [];

        const requiredIds = [
            'nom_complet', 'lieu_naissance', 'date_naissance', 'adresse',
            'email', 'telephone', 'nationalite', 'niveau_etudes', 'annee_etudes',
            'institution', 'section_faculte', 'pourcentage', 'programme', 'pays_postuler'
        ];

        requiredIds.forEach(function (id) {
            const el = document.getElementById(id);
            if (el && !String(el.value).trim()) {
                el.classList.add('error');
                errors.push('Le champ « ' + (el.labels && el.labels[0] ? el.labels[0].textContent : id) + ' » est obligatoire.');
            }
        });

        if (!photoInput.files.length) {
            errors.push('La photo d\'identité est obligatoire (JPG/PNG).');
        }

        if (!document.querySelector('input[name="statut"]:checked')) {
            errors.push('Veuillez indiquer votre statut.');
        }
        if (!document.querySelector('input[name="genre"]:checked')) {
            errors.push('Veuillez indiquer votre genre.');
        }
        if (!document.querySelector('input[name="employe"]:checked')) {
            errors.push('Veuillez indiquer si vous êtes employé(e).');
        }
        if (!document.querySelector('input[name="distingue"]:checked')) {
            errors.push('Veuillez indiquer si vous avez été distingué.');
        }

        const email = form.email.value.trim();
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            form.email.classList.add('error');
            errors.push('Format d\'e-mail invalide.');
        }

        const phone = phoneInput.value.replace(/\D/g, '');
        if (phone.length < 8) {
            phoneInput.classList.add('error');
            errors.push('Numéro de téléphone invalide.');
        }

        const pct = parseInt(form.pourcentage.value, 10);
        if (isNaN(pct) || pct < 0 || pct > 100) {
            form.pourcentage.classList.add('error');
            errors.push('Le pourcentage doit être entre 0 et 100.');
        }

        const programme = programmeSelect.value;
        if (['Enseignements Supérieures (Bachelor)', 'Mastère'].includes(programme) && !filiereSelect.value) {
            filiereSelect.classList.add('error');
            errors.push('Veuillez sélectionner une filière.');
        }

        const employe = document.querySelector('input[name="employe"]:checked');
        if (employe && employe.value === 'Oui' && !professionField.value.trim()) {
            professionField.classList.add('error');
            errors.push('Profession requise si vous êtes employé(e).');
        }

        return errors;
    }

    async function handleSubmit(e) {
        e.preventDefault();

        const clientErrors = validateForm();
        if (clientErrors.length) {
            alert(clientErrors.join('\n'));
            return;
        }

        submitBtn.disabled = true;
        submitBtn.textContent = 'ENVOI EN COURS...';

        const formData = new FormData(form);
        formData.set('action', 'submit_bourse');
        if (previewDossier) {
            formData.set('dossier_number', previewDossier);
        }

        try {
            const response = await fetch(SUBMIT_URL, {
                method: 'POST',
                body: formData
            });

            const raw = await response.text();
            let result;
            try {
                result = JSON.parse(raw);
            } catch (parseErr) {
                const preview = (raw || '').replace(/\s+/g, ' ').trim().slice(0, 280);
                alert(
                    'Réponse serveur invalide (HTTP ' + response.status + '). ' +
                    (preview ? preview : 'Réponse vide — vérifiez includes/, vendor/ et les droits uploads/generated.')
                );
                return;
            }

            if (!result.success) {
                const msg = result.errors
                    ? Object.values(result.errors).join('\n')
                    : (result.message || 'Erreur lors de la soumission.');
                alert(msg);
                return;
            }

            downloadToken = result.download_token;
            if (result.dossier_number && numeroDossierInput) {
                numeroDossierInput.value = result.dossier_number;
            }

            successMessage.textContent =
                'Merci ! Candidat ' + result.nom_complet +
                ', votre candidature a été soumise avec succès' +
                (result.mail_ok === false
                    ? '. Le PDF est prêt à télécharger (e-mail non envoyé).'
                    : ', un mail vous a été envoyé veuillez le vérifier.');

            formWrapper.classList.add('hidden');
            successScreen.classList.remove('hidden');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (err) {
            alert('Erreur de connexion. Vérifiez votre réseau et réessayez.\n' + (err && err.message ? err.message : ''));
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'POSTULEZ';
        }
    }

    function resetForm() {
        form.reset();
        photoPreview.innerHTML = '<span class="photo-placeholder">PHOTO</span>';
        countryCodeDisplay.textContent = 'CD';
        codePaysHidden.value = 'CD';
        filiereSelect.disabled = true;
        filiereSelect.required = false;
        filiereSelect.innerHTML = '<option value="">— Sélectionnez —</option>';
        toggleProfession();
        if (COUNTRIES && COUNTRIES[0]) {
            nationaliteSelect.value = COUNTRIES[0].name;
        }
        refreshDossierDisplay();
        clearFieldErrors();
        formWrapper.classList.remove('hidden');
        successScreen.classList.add('hidden');
        downloadToken = null;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function downloadPdf() {
        if (!downloadToken) return;
        const sep = DOWNLOAD_BASE.indexOf('?') >= 0 ? '&' : '?';
        window.location.href = DOWNLOAD_BASE + sep + 'download=' + encodeURIComponent(downloadToken);
    }

    // Init
    initCountries();
    refreshDossierDisplay();
    toggleProfession();

    photoInput.addEventListener('change', handlePhotoPreview);
    phoneInput.addEventListener('input', updatePhoneCode);
    programmeSelect.addEventListener('change', handleProgrammeChange);
    employeRadios.forEach(function (r) {
        r.addEventListener('change', toggleProfession);
    });
    form.addEventListener('submit', handleSubmit);
    modalCloseBtn.addEventListener('click', hideModal);
    modal.addEventListener('click', function (e) {
        if (e.target === modal) hideModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('active')) hideModal();
    });
    btnRetour.addEventListener('click', resetForm);
    btnDownload.addEventListener('click', downloadPdf);
    updatePhoneCode();
})();
