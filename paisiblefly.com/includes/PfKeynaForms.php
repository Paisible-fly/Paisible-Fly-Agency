<?php
/**
 * Formulaires Keyna — collecte guidée, récap, envoi / annulation / brouillon.
 * Marqueurs LLM : [[FORM:{...}]]
 */
class PfKeynaForms
{
    public const OP_START = 'start';
    public const OP_UPDATE = 'update';
    public const OP_RECAP = 'recap';
    public const OP_SUBMIT = 'submit';
    public const OP_CANCEL = 'cancel';
    public const OP_DRAFT = 'draft';
    public const OP_RESUME = 'resume';

    /**
     * Schémas de champs par type de formulaire (libellés FR).
     *
     * @return array<string,array{label:string,fields:list<array{key:string,label:string,required?:bool}>}>
     */
    public static function catalogs(): array
    {
        return [
            'rdv' => [
                'label' => 'Rendez-vous',
                'fields' => [
                    ['key' => 'nom', 'label' => 'Nom complet', 'required' => true],
                    ['key' => 'telephone', 'label' => 'Téléphone', 'required' => true],
                    ['key' => 'email', 'label' => 'E-mail', 'required' => true],
                    ['key' => 'motif', 'label' => 'Motif du rendez-vous', 'required' => true],
                    ['key' => 'date_souhaitee', 'label' => 'Date / créneau souhaité', 'required' => true],
                ],
            ],
            'voyage' => [
                'label' => 'Réservation de voyage',
                'fields' => [
                    ['key' => 'nom', 'label' => 'Nom complet', 'required' => true],
                    ['key' => 'telephone', 'label' => 'Téléphone', 'required' => true],
                    ['key' => 'email', 'label' => 'E-mail', 'required' => true],
                    ['key' => 'destination', 'label' => 'Destination', 'required' => true],
                    ['key' => 'dates', 'label' => 'Dates de voyage', 'required' => true],
                    ['key' => 'nb_personnes', 'label' => 'Nombre de personnes', 'required' => true],
                ],
            ],
            'bourse' => [
                'label' => 'Candidature bourse',
                'fields' => [
                    ['key' => 'nom', 'label' => 'Nom complet', 'required' => true],
                    ['key' => 'telephone', 'label' => 'Téléphone', 'required' => true],
                    ['key' => 'email', 'label' => 'E-mail', 'required' => true],
                    ['key' => 'pays', 'label' => 'Pays / destination d’études', 'required' => true],
                    ['key' => 'niveau', 'label' => 'Niveau d’études', 'required' => true],
                ],
            ],
            'annulation' => [
                'label' => 'Annulation de rendez-vous',
                'fields' => [
                    ['key' => 'nom', 'label' => 'Nom complet', 'required' => true],
                    ['key' => 'telephone', 'label' => 'Téléphone', 'required' => true],
                    ['key' => 'code_rdv', 'label' => 'Code RDV (si connu)', 'required' => false],
                    ['key' => 'motif', 'label' => 'Motif d’annulation', 'required' => true],
                ],
            ],
            'report' => [
                'label' => 'Report de rendez-vous',
                'fields' => [
                    ['key' => 'nom', 'label' => 'Nom complet', 'required' => true],
                    ['key' => 'telephone', 'label' => 'Téléphone', 'required' => true],
                    ['key' => 'code_rdv', 'label' => 'Code RDV (si connu)', 'required' => false],
                    ['key' => 'nouvelle_date', 'label' => 'Nouvelle date souhaitée', 'required' => true],
                ],
            ],
            'visa' => [
                'label' => 'Demande de visa / immigration',
                'fields' => [
                    ['key' => 'nom', 'label' => 'Nom complet', 'required' => true],
                    ['key' => 'telephone', 'label' => 'Téléphone', 'required' => true],
                    ['key' => 'email', 'label' => 'E-mail', 'required' => true],
                    ['key' => 'pays', 'label' => 'Pays concerné', 'required' => true],
                    ['key' => 'type_visa', 'label' => 'Type de visa / demande', 'required' => true],
                ],
            ],
            'nif' => [
                'label' => 'Demande NIF',
                'fields' => [
                    ['key' => 'nom', 'label' => 'Nom complet', 'required' => true],
                    ['key' => 'telephone', 'label' => 'Téléphone', 'required' => true],
                    ['key' => 'email', 'label' => 'E-mail', 'required' => true],
                    ['key' => 'nationalite', 'label' => 'Nationalité', 'required' => true],
                ],
            ],
        ];
    }

    public static function formLabel(string $form): string
    {
        $c = self::catalogs();
        $f = strtolower(trim($form));
        return (string) ($c[$f]['label'] ?? ucfirst($f !== '' ? $f : 'Formulaire'));
    }

    public static function normalizeFormId(string $form): string
    {
        $f = strtolower(trim($form));
        $map = [
            'rendez-vous' => 'rdv',
            'rendez_vous' => 'rdv',
            'reservation' => 'voyage',
            'réservation' => 'voyage',
            'form_rdv' => 'rdv',
            'form_voyage' => 'voyage',
            'form_bourse' => 'bourse',
            'form_annulation' => 'annulation',
            'form_report' => 'report',
            'form_visa' => 'visa',
            'form_nif' => 'nif',
        ];
        if (isset($map[$f])) {
            return $map[$f];
        }
        if (isset(self::catalogs()[$f])) {
            return $f;
        }
        return $f;
    }

    /**
     * Prompt système — workflow formulaires Keyna.
     */
    public static function workflowPromptBlock(): string
    {
        $lines = "FORMULAIRES — WORKFLOW OBLIGATOIRE (chat site, WhatsApp et autres canaux) :\n"
            . "Tu es Keyna, assistante Paisible Fly – Agency. Tu guides le client étape par étape pour remplir un formulaire "
            . "(espace client ou messagerie). Ton est patient, poli, clair. Français par défaut ; adapte-toi à la langue du client.\n\n"
            . "Étape 1 — Lancement : identifie le formulaire (rdv, voyage, bourse, annulation, report, visa, nif…). "
            . "Explique brièvement l’objectif et annonce que tu vas poser les questions une par une.\n"
            . "Étape 2 — Collecte : UNE question à la fois (ou petit bloc très clair). Valide chaque réponse avant la suivante. "
            . "Si format incorrect (tél., date, e-mail), demande poliment de corriger.\n"
            . "VALIDATION COORDONNÉES : e-mail = format réel (refuse test@…, jetables). "
            . "Téléphone = format international avec indicatif (+243 RDC, +33 France…). "
            . "Si le client donne un numéro local sans indicatif, demande l’indicatif ou confirme le pays.\n"
            . "Étape 3 — Récapitulatif : quand TOUS les champs requis sont connus, affiche un récapitulatif en liste puis EXACTEMENT :\n"
            . "« Voici le récapitulatif de vos informations :\n[liste]\n\n"
            . "Souhaitez-vous valider et envoyer ce formulaire ?\n"
            . "1. Oui (Envoyer maintenant)\n"
            . "2. Non (Annuler la saisie)\n"
            . "3. Enregistrer pour plus tard (Sauvegarder en brouillon pour le reprendre et le modifier plus tard) »\n"
            . "Sur le chat site, ajoute aussi les boutons UI : form_yes, form_no, form_draft.\n\n"
            . "Étape 4 — Décision :\n"
            . "- Oui / 1 → confirme, puis marqueur [[FORM:{\"op\":\"submit\",\"form\":\"…\",\"fields\":{…}}]]. "
            . "Message client : « ✅ Votre formulaire a bien été envoyé ! Notre équipe va le traiter dans les plus brefs délais. »\n"
            . "- Non / 2 → [[FORM:{\"op\":\"cancel\",\"form\":\"…\"}]]. "
            . "Message : « ❌ Vous avez annulé le remplissage de ce formulaire. Vos données n’ont pas été envoyées. Si vous avez besoin d’aide plus tard, je reste à votre écoute ! »\n"
            . "- Enregistrer / 3 → [[FORM:{\"op\":\"draft\",\"form\":\"…\",\"fields\":{…}}]]. "
            . "Message : « 💾 Votre formulaire a été sauvegardé en brouillon. Vous pourrez le reprendre en disant « reprendre mon formulaire [Nom] » ou via votre espace client. »\n"
            . "INTERDIT d’envoyer (op submit) sans confirmation explicite Oui / 1 / bouton Envoyer.\n\n"
            . "Étape 5 — Reprise : si le client dit reprendre / brouillon / continuer le formulaire, "
            . "affiche les données déjà remplies et demande : "
            . "« Voulez-vous continuer avec ces informations, ou souhaitez-vous modifier une réponse avant de valider ? » "
            . "Puis retour à l’étape 3 après modifications.\n\n"
            . "Pendant la collecte, mets à jour l’état avec "
            . "[[FORM:{\"op\":\"update\",\"form\":\"…\",\"fields\":{…},\"busy\":true}]] "
            . "(invisible pour le client). Au démarrage : op start. À la reprise : op resume.\n"
            . "Ne lance PAS ce questionnaire à chaque simple mention d’un service : seulement si le client veut que TU remplisses le formulaire à sa place "
            . "(« pour moi », « à ma place », « aide-moi à remplir », « on le fait ici »), ou s’il reprend un brouillon.\n"
            . "Sinon, oriente vers le lien officiel de la page formulaire.\n\n"
            . "Formulaires reconnus et champs typiques :\n";

        foreach (self::catalogs() as $id => $meta) {
            $labels = [];
            foreach ($meta['fields'] as $fld) {
                $labels[] = $fld['label'];
            }
            $lines .= '- ' . $id . ' (' . $meta['label'] . ') : ' . implode(', ', $labels) . "\n";
        }
        return $lines;
    }

    /**
     * @return array{text:string,form:?array}
     */
    public static function parseMarkers(string $reply): array
    {
        $form = null;
        $text = $reply;
        $extracted = self::extractFormJsonBlock($text);
        if ($extracted !== null) {
            $decoded = json_decode($extracted['json'], true);
            if (is_array($decoded)) {
                $form = $decoded;
                if (empty($form['op']) && !empty($form['fields'])) {
                    $form['op'] = self::OP_UPDATE;
                }
            }
            $text = trim($extracted['text']);
        }
        return ['text' => $text, 'form' => $form];
    }

    /**
     * Extrait [[FORM:{…}]] même avec JSON imbriqué (fields:{}).
     *
     * @return array{json:string,text:string}|null
     */
    public static function extractFormJsonBlock(string $reply): ?array
    {
        $pos = stripos($reply, '[[FORM:');
        if ($pos === false) {
            return null;
        }
        $start = $pos + strlen('[[FORM:');
        if (($reply[$start] ?? '') !== '{') {
            return null;
        }
        $depth = 0;
        $inStr = false;
        $esc = false;
        $end = -1;
        $len = strlen($reply);
        for ($i = $start; $i < $len; $i++) {
            $ch = $reply[$i];
            if ($inStr) {
                if ($esc) {
                    $esc = false;
                } elseif ($ch === '\\') {
                    $esc = true;
                } elseif ($ch === '"') {
                    $inStr = false;
                }
                continue;
            }
            if ($ch === '"') {
                $inStr = true;
                continue;
            }
            if ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    $end = $i;
                    break;
                }
            }
        }
        if ($end < 0) {
            return null;
        }
        $json = substr($reply, $start, $end - $start + 1);
        $after = $end + 1;
        if (substr($reply, $after, 2) === ']]') {
            $after += 2;
        }
        $text = trim(substr($reply, 0, $pos) . substr($reply, $after));
        return ['json' => $json, 'text' => $text];
    }

    /**
     * Résout une décision (boutons / texte) même si le LLM n’a pas mis [[FORM]].
     *
     * @param array<string,mixed>|null $parsedForm
     * @return array<string,mixed>|null
     */
    public static function resolveFormEvent(
        ?array $parsedForm,
        string $userText,
        string $uiAction,
        string $chatId,
        string $phone,
        $cfg = null
    ): ?array {
        if (is_array($parsedForm) && $parsedForm !== []) {
            if (empty($parsedForm['op'])) {
                $parsedForm['op'] = !empty($parsedForm['fields']) ? self::OP_UPDATE : self::OP_START;
            }
            return $parsedForm;
        }
        $active = self::findDraftForClient($chatId, $phone, '', $cfg);
        $act = strtolower(trim($uiAction));
        if (in_array($act, ['form_yes', 'form_no', 'form_draft'], true)) {
            $form = is_array($active) ? (string) ($active['form'] ?? '') : '';
            $fields = is_array($active) && is_array($active['fields'] ?? null) ? $active['fields'] : [];
            if ($act === 'form_yes') {
                return ['op' => self::OP_SUBMIT, 'form' => $form, 'fields' => $fields];
            }
            if ($act === 'form_no') {
                return ['op' => self::OP_CANCEL, 'form' => $form];
            }
            return ['op' => self::OP_DRAFT, 'form' => $form, 'fields' => $fields];
        }
        $dec = self::inferDecisionFromUserText($userText, $active);
        if (is_array($dec)) {
            return $dec;
        }
        /* Pendant la collecte : mémoriser la dernière réponse même sans marqueur LLM */
        if (is_array($active) && ($active['status'] ?? '') === 'active' && trim($userText) !== '') {
            $fields = is_array($active['fields'] ?? null) ? $active['fields'] : [];
            $nextKey = self::nextMissingFieldKey((string) ($active['form'] ?? ''), $fields);
            if ($nextKey !== '') {
                /* La réponse utilisateur est pour le champ en cours — fusion douce */
                $guess = self::guessFieldFromUserReply((string) ($active['form'] ?? ''), $fields, $userText);
                if ($guess !== []) {
                    return [
                        'op' => self::OP_UPDATE,
                        'form' => (string) ($active['form'] ?? ''),
                        'fields' => $guess,
                        'busy' => true,
                    ];
                }
            }
        }
        return null;
    }

    /**
     * @param array<string,mixed> $fields
     */
    public static function nextMissingFieldKey(string $form, array $fields): string
    {
        $form = self::normalizeFormId($form);
        $cat = self::catalogs()[$form] ?? null;
        if (!is_array($cat)) {
            return '';
        }
        foreach ($cat['fields'] as $fld) {
            $k = (string) ($fld['key'] ?? '');
            if ($k === '') {
                continue;
            }
            if (trim((string) ($fields[$k] ?? '')) === '') {
                return $k;
            }
        }
        return '';
    }

    /**
     * @param array<string,mixed> $fields
     * @return array<string,string>
     */
    public static function guessFieldFromUserReply(string $form, array $fields, string $userText): array
    {
        $key = self::nextMissingFieldKey($form, $fields);
        $val = trim($userText);
        if ($key === '' || $val === '' || mb_strlen($val, 'UTF-8') > 400) {
            return [];
        }
        /* Ne pas enregistrer une décision récap comme champ */
        if (preg_match('/^(oui|non|yes|no|1|2|3|envoyer|annuler|brouillon)$/iu', $val)) {
            return [];
        }
        $out = $fields;
        if (in_array($key, ['email', 'telephone', 'phone', 'tel'], true)) {
            if (!class_exists('PfKeynaIdentity', false) && is_file(__DIR__ . '/PfKeynaIdentity.php')) {
                require_once __DIR__ . '/PfKeynaIdentity.php';
            }
            if (class_exists('PfKeynaIdentity', false)) {
                $chk = PfKeynaIdentity::validateContactField($key === 'phone' || $key === 'tel' ? 'telephone' : $key, $val);
                if (empty($chk['ok'])) {
                    /* Ne pas enregistrer une valeur invalide — le LLM demandera une correction */
                    return [];
                }
                $val = (string) $chk['value'];
            }
        }
        $out[$key] = mb_substr($val, 0, 300, 'UTF-8');
        return $out;
    }

    /**
     * @param array<string,mixed> $event
     * @param array{nom?:string,telephone?:string,email?:string,chat_id?:string,channel?:string} $ctx
     * @return array{ok:bool,op?:string,draft_id?:string,message?:string,form_busy?:bool}
     */
    public static function applyEvent(array $event, array $ctx = [], $cfg = null): array
    {
        $op = strtolower(trim((string) ($event['op'] ?? '')));
        $form = self::normalizeFormId((string) ($event['form'] ?? $event['type'] ?? ''));
        $fields = is_array($event['fields'] ?? null) ? $event['fields'] : [];
        $fields = self::sanitizeContactFields($fields);
        $chatId = trim((string) ($ctx['chat_id'] ?? $event['chat_id'] ?? ''));
        $phone = trim((string) ($ctx['telephone'] ?? $ctx['phone'] ?? $fields['telephone'] ?? ''));
        if (class_exists('PfKeynaIdentity', false) || is_file(__DIR__ . '/PfKeynaIdentity.php')) {
            if (!class_exists('PfKeynaIdentity', false)) {
                require_once __DIR__ . '/PfKeynaIdentity.php';
            }
            $pn = PfKeynaIdentity::normalizePhone($phone);
            if (!empty($pn['ok'])) {
                $phone = (string) $pn['e164'];
            }
        }
        $name = trim((string) ($ctx['nom'] ?? $ctx['name'] ?? $fields['nom'] ?? ''));
        $channel = strtolower(trim((string) ($ctx['channel'] ?? 'whatsapp')));
        $clientKey = self::clientKey($chatId, $phone);

        if ($clientKey === '' || strpos($clientKey, 'anon_') === 0) {
            /* Toujours avoir une clé stable pour le chat site */
            if ($chatId !== '') {
                $clientKey = 'c_' . substr(hash('sha256', $chatId), 0, 20);
            }
        }

        try {
            self::stateDir($cfg); /* assure mkdir */
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Dossier brouillons inaccessible: ' . $e->getMessage()];
        }

        if ($op === self::OP_START || $op === self::OP_UPDATE || $op === self::OP_RECAP || $op === self::OP_RESUME) {
            $draft = self::upsertActive($clientKey, $form, $fields, $name, $phone, $channel, $chatId, $cfg);
            return [
                'ok' => true,
                'op' => $op,
                'draft_id' => (string) ($draft['id'] ?? ''),
                'form_busy' => true,
            ];
        }

        if ($op === self::OP_DRAFT) {
            if ($form === '' && $fields === []) {
                $active = self::loadActive($clientKey, $cfg);
                if (is_array($active)) {
                    $form = (string) ($active['form'] ?? '');
                    $fields = is_array($active['fields'] ?? null) ? $active['fields'] : [];
                }
            }
            $draft = self::saveDraft($clientKey, $form, $fields, $name, $phone, $channel, $chatId, $cfg);
            self::clearActive($clientKey, $cfg);
            return [
                'ok' => true,
                'op' => self::OP_DRAFT,
                'draft_id' => (string) ($draft['id'] ?? ''),
                'form_busy' => false,
                'message' => 'Brouillon enregistré.',
            ];
        }

        if ($op === self::OP_CANCEL) {
            self::clearActive($clientKey, $cfg);
            return ['ok' => true, 'op' => self::OP_CANCEL, 'form_busy' => false];
        }

        if ($op === self::OP_SUBMIT) {
            if ($fields === []) {
                $active = self::loadActive($clientKey, $cfg);
                if (is_array($active) && is_array($active['fields'] ?? null)) {
                    $fields = $active['fields'];
                    if ($form === '') {
                        $form = (string) ($active['form'] ?? '');
                    }
                }
            }
            $res = self::submitForm($form, $fields, $name, $phone, $channel, $chatId, $cfg);
            self::clearActive($clientKey, $cfg);
            self::markDraftSubmitted($clientKey, $form, $cfg);
            return [
                'ok' => !empty($res['ok']),
                'op' => self::OP_SUBMIT,
                'form_busy' => false,
                'message' => (string) ($res['message'] ?? ''),
            ];
        }

        return ['ok' => false, 'message' => 'Opération formulaire inconnue (' . $op . ').'];
    }

    /**
     * Détecte une demande de reprise de brouillon dans le texte client.
     */
    public static function wantsResume(string $text): bool
    {
        $t = mb_strtolower($text, 'UTF-8');
        return (bool) preg_match(
            '/\b(reprendre|reprends|continuer|reprendre\s+mon\s+formulaire|brouillon|draft|sauvegard[eé])\b/u',
            $t
        );
    }

    /**
     * Si le client répond 1/2/3 au récap sans que le LLM émette [[FORM]].
     *
     * @return array<string,mixed>|null
     */
    public static function inferDecisionFromUserText(string $text, ?array $activeDraft): ?array
    {
        if (!is_array($activeDraft) || ($activeDraft['status'] ?? '') !== 'active') {
            return null;
        }
        $t = trim(mb_strtolower($text, 'UTF-8'));
        if ($t === '' || mb_strlen($t, 'UTF-8') > 90) {
            return null;
        }
        $form = (string) ($activeDraft['form'] ?? '');
        $fields = is_array($activeDraft['fields'] ?? null) ? $activeDraft['fields'] : [];
        $filled = 0;
        foreach ($fields as $v) {
            if (trim((string) $v) !== '') {
                $filled++;
            }
        }
        /* Évite un faux « Oui » pendant la collecte des premiers champs */
        if ($filled < 2) {
            return null;
        }
        if (preg_match('/^(oui|yes|1|envoyer|valider)([!. ]*)$/u', $t)
            || preg_match('/^(oui\s*,?\s*)?(envoyer\s+maintenant|valider\s+et\s+envoyer)$/u', $t)) {
            return ['op' => self::OP_SUBMIT, 'form' => $form, 'fields' => $fields];
        }
        if (preg_match('/^(non|no|2|annuler|cancel)([!. ]*)$/u', $t)
            || preg_match('/^annuler\s+la\s+saisie$/u', $t)) {
            return ['op' => self::OP_CANCEL, 'form' => $form];
        }
        if (preg_match('/^(3|brouillon|draft|plus\s+tard)([!. ]*)$/u', $t)
            || preg_match('/^(enregistrer|sauvegarder)(\s+pour\s+plus\s+tard)?$/u', $t)
            || preg_match('/enregistrer\s+pour\s+plus\s+tard/u', $t)) {
            return ['op' => self::OP_DRAFT, 'form' => $form, 'fields' => $fields];
        }
        return null;
    }

    /**
     * Messages standards post-décision (si le LLM n’a pas encore répondu).
     */
    public static function decisionAckMessage(string $op, string $form = '', string $draftId = ''): string
    {
        if ($op === self::OP_SUBMIT) {
            return '✅ Votre formulaire a bien été envoyé ! Notre équipe va le traiter dans les plus brefs délais.';
        }
        if ($op === self::OP_CANCEL) {
            return '❌ Vous avez annulé le remplissage de ce formulaire. Vos données n’ont pas été envoyées. Si vous avez besoin d’aide plus tard, je reste à votre écoute !';
        }
        if ($op === self::OP_DRAFT) {
            $label = self::formLabel($form);
            $msg = '💾 Votre formulaire a été sauvegardé en brouillon. Vous pourrez le reprendre et le modifier à tout moment en me disant « reprendre mon formulaire '
                . $label . ' » ou via votre espace client.';
            if ($draftId !== '') {
                $msg .= "\n(Réf. brouillon : {$draftId})";
            }
            return $msg;
        }
        return '';
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findDraftForClient(string $chatId, string $phone = '', string $formHint = '', $cfg = null): ?array
    {
        $key = self::clientKey($chatId, $phone);
        $active = self::loadActive($key, $cfg);
        if (is_array($active) && ($active['status'] ?? '') === 'active') {
            return $active;
        }
        $list = self::listDrafts($key, $cfg);
        if ($list === []) {
            return null;
        }
        $hint = self::normalizeFormId($formHint);
        if ($hint !== '') {
            foreach ($list as $d) {
                if (($d['form'] ?? '') === $hint && ($d['status'] ?? '') === 'draft') {
                    return $d;
                }
            }
        }
        foreach ($list as $d) {
            if (($d['status'] ?? '') === 'draft') {
                return $d;
            }
        }
        return $list[0] ?? null;
    }

    /**
     * Bloc contexte pour le prompt système.
     *
     * @param array<string,mixed> $draft
     */
    public static function draftContextBlock(array $draft): string
    {
        $form = (string) ($draft['form'] ?? '');
        $label = self::formLabel($form);
        $id = (string) ($draft['id'] ?? '');
        $fields = is_array($draft['fields'] ?? null) ? $draft['fields'] : [];
        $lines = "——— BROUILLON FORMULAIRE KEYNA ———\n"
            . "Formulaire : {$label} ({$form})\n"
            . ($id !== '' ? "ID brouillon : {$id}\n" : '')
            . "Statut : " . (string) ($draft['status'] ?? 'draft') . "\n"
            . "Champs déjà saisis :\n";
        if ($fields === []) {
            $lines .= "- (aucun encore)\n";
        } else {
            foreach ($fields as $k => $v) {
                $v = trim((string) $v);
                if ($v === '') {
                    continue;
                }
                $lines .= '- ' . $k . ' : ' . $v . "\n";
            }
        }
        $lines .= "Propose de continuer ou de modifier un champ, puis ramène au récapitulatif (étape 3).\n"
            . "——— FIN BROUILLON ———\n";
        return $lines;
    }

    /**
     * @param array<string,mixed> $fields
     * @return array{ok:bool,message?:string}
     */
    public static function submitForm(
        string $form,
        array $fields,
        string $name,
        string $phone,
        string $channel,
        string $chatId,
        $cfg = null
    ): array {
        $form = self::normalizeFormId($form);
        $label = self::formLabel($form);
        $payload = [
            'id' => 'kf_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(3)), 0, 6),
            'at' => date('c'),
            'form' => $form,
            'label' => $label,
            'fields' => $fields,
            'name' => $name,
            'phone' => $phone,
            'channel' => $channel,
            'chat_id' => $chatId,
            'status' => 'submitted',
        ];
        $dir = self::submissionsDir($cfg);
        @file_put_contents(
            $dir . '/' . $payload['id'] . '.json',
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );

        if (is_file(__DIR__ . '/PfAdminNotif.php')) {
            require_once __DIR__ . '/PfAdminNotif.php';
            if (class_exists('PfAdminNotif', false)) {
                $bodyBits = [];
                foreach ($fields as $k => $v) {
                    $v = trim((string) $v);
                    if ($v !== '') {
                        $bodyBits[] = $k . '=' . $v;
                    }
                }
                PfAdminNotif::push([
                    'id' => 'keyna:form:' . $payload['id'],
                    'type' => 'keyna_form',
                    'title' => 'Formulaire Keyna · ' . $label,
                    'body' => trim($name . ' · ' . $phone . ' · ' . implode(' · ', array_slice($bodyBits, 0, 4))),
                    'unread' => true,
                ]);
            }
        }

        if (is_file(__DIR__ . '/PfKeynaAutomation.php')) {
            require_once __DIR__ . '/PfKeynaAutomation.php';
            if (class_exists('PfKeynaAutomation', false) && method_exists('PfKeynaAutomation', 'onFormSubmitted')) {
                try {
                    PfKeynaAutomation::onFormSubmitted($form, array_merge($fields, [
                        'telephone' => $phone,
                        'nom' => $name,
                        'code' => (string) ($fields['code'] ?? $payload['id']),
                    ]), $cfg);
                } catch (Throwable $e) {
                    /* non bloquant */
                }
            }
        }

        self::notifyEmail($payload, $cfg);

        return ['ok' => true, 'message' => 'Formulaire ' . $label . ' envoyé.'];
    }

    /** @param array<string,mixed> $payload */
    private static function notifyEmail(array $payload, $cfg = null): void
    {
        if (!is_file(__DIR__ . '/PfMail.php')) {
            return;
        }
        require_once __DIR__ . '/PfMail.php';
        if (!class_exists('PfMail', false) || !method_exists('PfMail', 'sendHtml')) {
            return;
        }
        $to = 'infos@paisiblefly.com';
        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false)) {
                $d = PfAgentAi::load($cfg, 'pub');
                $cand = trim((string) ($d['form_notify_email'] ?? $d['agency_notify_email'] ?? ''));
                if ($cand !== '' && filter_var($cand, FILTER_VALIDATE_EMAIL)) {
                    $to = $cand;
                }
            }
        }
        $rows = '';
        foreach ((array) ($payload['fields'] ?? []) as $k => $v) {
            $rows .= '<tr><td style="padding:6px 10px;border:1px solid #e2e8f0"><strong>'
                . htmlspecialchars((string) $k, ENT_QUOTES, 'UTF-8') . '</strong></td>'
                . '<td style="padding:6px 10px;border:1px solid #e2e8f0">'
                . htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }
        $html = '<p>Nouveau formulaire Keyna : <strong>'
            . htmlspecialchars((string) ($payload['label'] ?? ''), ENT_QUOTES, 'UTF-8')
            . '</strong></p>'
            . '<p>Client : ' . htmlspecialchars((string) ($payload['name'] ?? ''), ENT_QUOTES, 'UTF-8')
            . ' · ' . htmlspecialchars((string) ($payload['phone'] ?? ''), ENT_QUOTES, 'UTF-8')
            . ' · canal ' . htmlspecialchars((string) ($payload['channel'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>'
            . '<table style="border-collapse:collapse;width:100%;max-width:560px">' . $rows . '</table>';
        try {
            PfMail::sendHtml($to, 'Keyna Formulaires', '[Keyna] Formulaire ' . (string) ($payload['label'] ?? ''), $html, []);
        } catch (Throwable $e) {
            /* ignore */
        }
    }

    /**
     * @param array<string,mixed> $fields
     * @return array<string,mixed>
     */
    private static function upsertActive(
        string $clientKey,
        string $form,
        array $fields,
        string $name,
        string $phone,
        string $channel,
        string $chatId,
        $cfg = null
    ): array {
        $cur = self::loadActive($clientKey, $cfg);
        if (!is_array($cur)) {
            $cur = [
                'id' => 'KD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
                'created_at' => date('c'),
            ];
        }
        $merged = is_array($cur['fields'] ?? null) ? $cur['fields'] : [];
        foreach ($fields as $k => $v) {
            $v = trim((string) $v);
            if ($v !== '') {
                $merged[(string) $k] = $v;
            }
        }
        $cur['form'] = $form !== '' ? $form : (string) ($cur['form'] ?? '');
        $cur['fields'] = $merged;
        $cur['name'] = $name !== '' ? $name : (string) ($cur['name'] ?? '');
        $cur['phone'] = $phone !== '' ? $phone : (string) ($cur['phone'] ?? '');
        $cur['channel'] = $channel;
        $cur['chat_id'] = $chatId;
        $cur['client_key'] = $clientKey;
        $cur['status'] = 'active';
        $cur['updated_at'] = date('c');
        self::saveActive($clientKey, $cur, $cfg);
        return $cur;
    }

    /**
     * @param array<string,mixed> $fields
     * @return array<string,mixed>
     */
    private static function saveDraft(
        string $clientKey,
        string $form,
        array $fields,
        string $name,
        string $phone,
        string $channel,
        string $chatId,
        $cfg = null
    ): array {
        $draft = self::upsertActive($clientKey, $form, $fields, $name, $phone, $channel, $chatId, $cfg);
        $draft['status'] = 'draft';
        $draft['saved_at'] = date('c');
        $list = self::listDrafts($clientKey, $cfg);
        $kept = [];
        foreach ($list as $d) {
            if (!is_array($d)) {
                continue;
            }
            if (($d['id'] ?? '') === ($draft['id'] ?? '')) {
                continue;
            }
            $kept[] = $d;
        }
        array_unshift($kept, $draft);
        self::writeDrafts($clientKey, array_slice($kept, 0, 12), $cfg);
        return $draft;
    }

    private static function markDraftSubmitted(string $clientKey, string $form, $cfg = null): void
    {
        $list = self::listDrafts($clientKey, $cfg);
        $changed = false;
        foreach ($list as $i => $d) {
            if (!is_array($d)) {
                continue;
            }
            if (($d['form'] ?? '') === $form || ($d['status'] ?? '') === 'draft') {
                $list[$i]['status'] = 'submitted';
                $list[$i]['submitted_at'] = date('c');
                $changed = true;
            }
        }
        if ($changed) {
            self::writeDrafts($clientKey, $list, $cfg);
        }
    }

    public static function clientKey(string $chatId, string $phone): string
    {
        $pk = preg_replace('/\D+/', '', $phone) ?? '';
        if ($pk !== '') {
            return 'p_' . $pk;
        }
        $chatId = trim($chatId);
        if ($chatId !== '') {
            return 'c_' . substr(hash('sha256', $chatId), 0, 20);
        }
        return 'anon_' . substr(hash('sha256', microtime(true)), 0, 12);
    }

    /** @return array<string,mixed>|null */
    private static function loadActive(string $clientKey, $cfg = null): ?array
    {
        $path = self::activePath($clientKey, $cfg);
        if (!is_file($path)) {
            return null;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? $raw : null;
    }

    /** @param array<string,mixed> $data */
    private static function saveActive(string $clientKey, array $data, $cfg = null): void
    {
        $path = self::activePath($clientKey, $cfg);
        @file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    private static function clearActive(string $clientKey, $cfg = null): void
    {
        $path = self::activePath($clientKey, $cfg);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /** @return list<array<string,mixed>> */
    private static function listDrafts(string $clientKey, $cfg = null): array
    {
        $path = self::draftsPath($clientKey, $cfg);
        if (!is_file($path)) {
            return [];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? array_values(array_filter($raw, 'is_array')) : [];
    }

    /** @param list<array<string,mixed>> $list */
    private static function writeDrafts(string $clientKey, array $list, $cfg = null): void
    {
        $path = self::draftsPath($clientKey, $cfg);
        @file_put_contents($path, json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    private static function activePath(string $clientKey, $cfg = null): string
    {
        return self::stateDir($cfg) . '/active_' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $clientKey) . '.json';
    }

    private static function draftsPath(string $clientKey, $cfg = null): string
    {
        return self::stateDir($cfg) . '/drafts_' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $clientKey) . '.json';
    }

    private static function stateDir($cfg = null): string
    {
        $d = self::generatedRoot($cfg) . '/keyna-forms';
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        return $d;
    }

    private static function submissionsDir($cfg = null): string
    {
        $d = self::stateDir($cfg) . '/submissions';
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        return $d;
    }

    private static function generatedRoot($cfg = null): string
    {
        $dir = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        } elseif (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'generatedDir')) {
                $dir = PfAgentAi::generatedDir($cfg);
            }
        }
        return rtrim($dir, '/\\');
    }

    /**
     * Boutons récap si absents.
     *
     * @param array<string,mixed> $ui
     * @return array<string,mixed>
     */
    public static function ensureRecapButtons(array $ui, string $replyText): array
    {
        if (!preg_match('/Souhaitez-vous valider et envoyer|Enregistrer pour plus tard|Envoyer maintenant/iu', $replyText)) {
            return $ui;
        }
        $buttons = is_array($ui['buttons'] ?? null) ? $ui['buttons'] : [];
        $have = [];
        foreach ($buttons as $b) {
            $have[strtolower((string) ($b['action'] ?? ''))] = true;
        }
        if (empty($have['form_yes'])) {
            $buttons[] = ['label' => '1. Oui — Envoyer', 'url' => '', 'action' => 'form_yes'];
        }
        if (empty($have['form_no'])) {
            $buttons[] = ['label' => '2. Non — Annuler', 'url' => '', 'action' => 'form_no'];
        }
        if (empty($have['form_draft'])) {
            $buttons[] = ['label' => '3. Enregistrer pour plus tard', 'url' => '', 'action' => 'form_draft'];
        }
        $ui['buttons'] = $buttons;
        return $ui;
    }
}
