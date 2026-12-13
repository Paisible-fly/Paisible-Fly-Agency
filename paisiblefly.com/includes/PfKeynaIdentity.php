<?php
/**
 * Identité clients Keyna — collecte nom + téléphone + e-mail au 1er contact,
 * sauvegarde durable, rappel par le nom dans les conversations suivantes.
 */
class PfKeynaIdentity
{
    /**
     * @return array{
     *   key:string,chat_id:string,nom:string,telephone:string,email:string,
     *   complete:bool,awaiting:string,pending_intent:string,
     *   created_at:string,updated_at:string,source:string
     * }
     */
    public static function load(string $chatId, string $phone = '', $cfg = null): array
    {
        $key = self::storageKey($chatId, $phone);
        $blank = self::blank($key, $chatId, $phone);
        if ($key === '') {
            return $blank;
        }
        $path = self::pathForKey($key, $cfg);
        if (!is_file($path)) {
            /* Essayer la clé téléphone si on a d’abord cherché le chat */
            $pk = self::phoneKey($phone);
            if ($pk !== '' && $key !== 'p_' . $pk) {
                $alt = self::pathForKey('p_' . $pk, $cfg);
                if (is_file($alt)) {
                    $path = $alt;
                }
            }
        }
        if (!is_file($path)) {
            return $blank;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return $blank;
        }
        $out = array_merge($blank, $raw);
        $out['key'] = $key;
        if ($chatId !== '') {
            $out['chat_id'] = $chatId;
        }
        if ($phone !== '' && trim((string) ($out['telephone'] ?? '')) === '') {
            $out['telephone'] = trim($phone);
        }
        $out['complete'] = self::computeComplete($out);
        return $out;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function save(array $data, $cfg = null): bool
    {
        $chatId = trim((string) ($data['chat_id'] ?? ''));
        $phone = trim((string) ($data['telephone'] ?? $data['phone'] ?? ''));
        $key = trim((string) ($data['key'] ?? ''));
        if ($key === '') {
            $key = self::storageKey($chatId, $phone);
        }
        if ($key === '') {
            return false;
        }
        $data['key'] = $key;
        $data['nom'] = self::cleanName((string) ($data['nom'] ?? $data['nom_complet'] ?? ''));
        $data['telephone'] = self::cleanPhone((string) ($data['telephone'] ?? $phone));
        $data['email'] = self::cleanEmail((string) ($data['email'] ?? ''));
        $data['complete'] = self::computeComplete($data);
        $data['awaiting'] = $data['complete'] ? '' : self::nextMissing($data);
        $data['updated_at'] = date('c');
        if (empty($data['created_at'])) {
            $data['created_at'] = date('c');
        }
        $path = self::pathForKey($key, $cfg);
        $ok = @file_put_contents(
            $path,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        ) !== false;

        /* Miroir téléphone → chat pour retrouver l’identité */
        if ($ok && $chatId !== '' && strpos($key, 'p_') === 0) {
            $mirror = $data;
            $mirror['key'] = 'c_' . substr(hash('sha256', $chatId), 0, 20);
            @file_put_contents(
                self::pathForKey($mirror['key'], $cfg),
                json_encode($mirror, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                LOCK_EX
            );
        }
        if ($ok && $data['telephone'] !== '') {
            if ($data['nom'] !== '') {
                self::syncPhonebook($data['telephone'], $data['nom'], $cfg);
            }
            self::syncSmsBloc($data);
        }
        return $ok;
    }

    /**
     * Enrichit le profil avec le message client (+ éventuel marqueur IA).
     *
     * @param array<string,mixed>|null $fromMarker
     * @return array{profile:array,changed:bool,just_completed:bool}
     */
    public static function ingestUserMessage(
        string $chatId,
        string $channelPhone,
        string $userText,
        $fromMarker = null,
        $cfg = null
    ): array {
        $prof = self::load($chatId, $channelPhone, $cfg);
        $before = self::fingerprint($prof);
        $wasComplete = !empty($prof['complete']);

        /* Téléphone du canal WhatsApp déjà connu → préremplir (avec format E.164) */
        $chNorm = self::normalizePhone($channelPhone);
        if (!empty($chNorm['ok']) && self::cleanPhone((string) ($prof['telephone'] ?? '')) === '') {
            $prof['telephone'] = (string) $chNorm['e164'];
        }

        $prof['validation_hint'] = (string) ($prof['validation_hint'] ?? '');
        $awaiting = (string) ($prof['awaiting'] ?? '');

        if (is_array($fromMarker)) {
            if (!empty($fromMarker['nom'])) {
                $prof['nom'] = self::cleanName((string) $fromMarker['nom']);
            }
            if (!empty($fromMarker['telephone']) || !empty($fromMarker['phone'])) {
                $pn = self::normalizePhone((string) ($fromMarker['telephone'] ?? $fromMarker['phone']));
                if (!empty($pn['ok'])) {
                    $prof['telephone'] = (string) $pn['e164'];
                } elseif (!empty($pn['needs_country'])) {
                    $prof['validation_hint'] = 'phone_indicatif';
                    $awaiting = 'telephone';
                }
            }
            if (!empty($fromMarker['email'])) {
                $ev = self::validateEmail((string) $fromMarker['email']);
                if (!empty($ev['ok'])) {
                    $prof['email'] = (string) $ev['email'];
                } else {
                    $prof['validation_hint'] = 'email_invalid';
                    $awaiting = 'email';
                }
            }
        }

        $extracted = self::extractFromText($userText, $awaiting !== '' ? $awaiting : (string) ($prof['awaiting'] ?? ''));
        if ($extracted['nom'] !== '' && (string) ($prof['nom'] ?? '') === '') {
            $prof['nom'] = $extracted['nom'];
        } elseif ($extracted['nom'] !== '' && self::isPlaceholderName((string) $prof['nom'])) {
            $prof['nom'] = $extracted['nom'];
        }

        /* E-mail : n’enregistrer que si réellement valide / non suspect */
        if ($extracted['email_raw'] !== '') {
            $ev = self::validateEmail($extracted['email_raw']);
            if (!empty($ev['ok'])) {
                $prof['email'] = (string) $ev['email'];
                if (($prof['validation_hint'] ?? '') === 'email_invalid') {
                    $prof['validation_hint'] = '';
                }
            } else {
                $prof['validation_hint'] = 'email_invalid';
                $awaiting = 'email';
            }
        } elseif ($extracted['email'] !== '') {
            $prof['email'] = $extracted['email'];
        }

        /* Téléphone : format avec indicatif pays (ex. +243) */
        if ($extracted['telephone_raw'] !== '' || $extracted['telephone'] !== '') {
            $pn = self::normalizePhone(
                $extracted['telephone_raw'] !== '' ? $extracted['telephone_raw'] : $extracted['telephone']
            );
            if (!empty($pn['ok'])) {
                $prof['telephone'] = (string) $pn['e164'];
                if (($prof['validation_hint'] ?? '') === 'phone_indicatif'
                    || ($prof['validation_hint'] ?? '') === 'phone_invalid') {
                    $prof['validation_hint'] = '';
                }
            } elseif (!empty($pn['needs_country'])) {
                $prof['validation_hint'] = 'phone_indicatif';
                $awaiting = 'telephone';
            } else {
                $prof['validation_hint'] = 'phone_invalid';
                $awaiting = 'telephone';
            }
        }

        /* Si le client pose une vraie question avant la fin de l’identité, la mémoriser */
        if (empty($prof['complete']) && self::looksLikeIntent($userText) && trim((string) ($prof['pending_intent'] ?? '')) === '') {
            $prof['pending_intent'] = trim(mb_substr($userText, 0, 400, 'UTF-8'));
        }

        $prof['chat_id'] = $chatId !== '' ? $chatId : (string) ($prof['chat_id'] ?? '');
        $prof['source'] = 'whatsapp';
        /* Re-normaliser le tél déjà stocké (anciens profils sans +) */
        if (trim((string) ($prof['telephone'] ?? '')) !== '') {
            $pnFix = self::normalizePhone((string) $prof['telephone']);
            if (!empty($pnFix['ok'])) {
                $prof['telephone'] = (string) $pnFix['e164'];
            } elseif (!empty($pnFix['needs_country']) && empty($prof['complete'])) {
                $prof['validation_hint'] = $prof['validation_hint'] !== '' ? $prof['validation_hint'] : 'phone_indicatif';
            }
        }
        $prof['complete'] = self::computeComplete($prof);
        if (!empty($prof['validation_hint']) && in_array((string) $prof['validation_hint'], ['email_invalid', 'phone_indicatif', 'phone_invalid'], true)) {
            $prof['complete'] = false;
            $prof['awaiting'] = strpos((string) $prof['validation_hint'], 'email') !== false ? 'email' : 'telephone';
        } else {
            $prof['awaiting'] = $prof['complete'] ? '' : self::nextMissing($prof);
        }

        $changed = self::fingerprint($prof) !== $before;
        $justCompleted = !$wasComplete && !empty($prof['complete']);
        if ($changed || $justCompleted) {
            self::save($prof, $cfg);
        }

        return [
            'profile' => $prof,
            'changed' => $changed,
            'just_completed' => $justCompleted,
        ];
    }

    /**
     * 1er message WhatsApp : nom (profil ou saisi) + numéro du fil → liste Admin « nos numéros ».
     */
    public static function registerWhatsAppLead(
        string $chatId,
        string $phone,
        string $name = '',
        string $need = '',
        $cfg = null
    ): void {
        $prof = self::load($chatId, $phone, $cfg);
        $pn = self::normalizePhone($phone);
        if (!empty($pn['ok'])) {
            $prof['telephone'] = (string) $pn['e164'];
        } elseif (trim((string) ($prof['telephone'] ?? '')) === '') {
            $prof['telephone'] = self::cleanPhone($phone);
        }
        $nm = self::cleanName($name);
        if ($nm !== '' && !self::isPlaceholderName($nm) && trim((string) ($prof['nom'] ?? '')) === '') {
            $prof['nom'] = $nm;
        }
        $need = trim($need);
        if ($need !== '' && trim((string) ($prof['pending_intent'] ?? '')) === '' && self::looksLikeIntent($need)) {
            $cut = function_exists('mb_substr') ? mb_substr($need, 0, 400, 'UTF-8') : substr($need, 0, 400);
            $prof['pending_intent'] = $cut;
        }
        $prof['chat_id'] = $chatId !== '' ? $chatId : (string) ($prof['chat_id'] ?? '');
        $prof['source'] = 'whatsapp';
        self::save($prof, $cfg);
    }

    /** @param array<string,mixed> $prof */
    public static function profileForAi(array $prof, string $fallbackPhone = ''): array
    {
        $nom = self::cleanName((string) ($prof['nom'] ?? ''));
        if (self::isPlaceholderName($nom)) {
            $nom = '';
        }
        $tel = self::cleanPhone((string) ($prof['telephone'] ?? ''));
        if ($tel === '') {
            $tel = self::cleanPhone($fallbackPhone);
        }
        return [
            'nom' => $nom,
            'telephone' => $tel,
            'email' => self::cleanEmail((string) ($prof['email'] ?? '')),
            'identity_complete' => !empty($prof['complete']),
            'identity_awaiting' => (string) ($prof['awaiting'] ?? ''),
            'pending_intent' => trim((string) ($prof['pending_intent'] ?? '')),
            'validation_hint' => (string) ($prof['validation_hint'] ?? ''),
        ];
    }

    /**
     * Bloc système pour forcer la collecte avant le reste.
     *
     * @param array<string,mixed> $prof
     */
    public static function systemGateBlock(array $prof): string
    {
        $hint = (string) ($prof['validation_hint'] ?? '');
        if (!empty($prof['complete']) || !empty($prof['identity_complete'])) {
            $nom = self::cleanName((string) ($prof['nom'] ?? ''));
            $pending = trim((string) ($prof['pending_intent'] ?? ''));
            $extra = $pending !== ''
                ? "Le client avait demandé auparavant : « {$pending} ». Après l’accueil par son nom, traite cette demande.\n"
                : '';
            return "\n\n——— IDENTITÉ CLIENT (COMPLÈTE) ——-\n"
                . "Nom connu : {$nom}. Adresse-le/la TOUJOURS par son nom (Monsieur/Madame + nom) de façon naturelle.\n"
                . $extra
                . "——— FIN IDENTITÉ ———\n";
        }

        $await = (string) ($prof['awaiting'] ?? self::nextMissing($prof));
        if ($hint === 'email_invalid') {
            $await = 'email';
        } elseif ($hint === 'phone_indicatif' || $hint === 'phone_invalid') {
            $await = 'telephone';
        }
        $have = [];
        if (trim((string) ($prof['nom'] ?? '')) !== '' && !self::isPlaceholderName((string) $prof['nom'])) {
            $have[] = 'nom=' . trim((string) $prof['nom']);
        }
        if (trim((string) ($prof['telephone'] ?? '')) !== '' && $hint !== 'phone_indicatif' && $hint !== 'phone_invalid') {
            $have[] = 'tél=' . trim((string) $prof['telephone']);
        }
        if (trim((string) ($prof['email'] ?? '')) !== '' && $hint !== 'email_invalid') {
            $have[] = 'email=' . trim((string) $prof['email']);
        }
        $haveLine = $have !== [] ? ('Déjà obtenu : ' . implode(' · ', $have) . "\n") : "Rien d’enregistré encore.\n";
        $askMap = [
            'nom' => 'Demande UNIQUEMENT son nom complet (prénom + nom de famille). Une seule question, chaleureuse.',
            'telephone' => 'Demande UNIQUEMENT son numéro de téléphone WhatsApp / joignable AVEC indicatif pays (ex. +243… pour la RDC, +33… pour la France).',
            'email' => 'Demande UNIQUEMENT une adresse e-mail RÉELLE et valable (ex. nom@gmail.com).',
        ];
        $ask = $askMap[$await] ?? 'Demande le prochain champ manquant (nom, téléphone ou e-mail).';
        if ($hint === 'email_invalid') {
            $ask = 'L’e-mail fourni est invalide ou suspect. Demande POLIMENT une adresse e-mail réelle et valable '
                . '(format correct, boîte utilisable) AVANT de poursuivre. Ne valide pas un e-mail fantaisiste.';
        } elseif ($hint === 'phone_indicatif') {
            $ask = 'Le numéro donné n’a pas d’indicatif pays clair. Demande POLIMENT de préciser l’indicatif '
                . '(ex. +243 pour la RDC, +33 pour la France, +1 pour USA/Canada) ou de renvoyer le numéro au format international (+…).';
        } elseif ($hint === 'phone_invalid') {
            $ask = 'Le numéro fourni semble incorrect. Demande POLIMENT un numéro valide avec indicatif pays (+243…).';
        }

        return "\n\n——— IDENTITÉ CLIENT OBLIGATOIRE (NOUVEAU CONTACT) ——-\n"
            . "AVANT toute autre aide (offre, dossier, lien, formulaire), tu DOIS obtenir :\n"
            . "1) Nom complet  2) Numéro de téléphone (format international +indicatif)  3) Adresse e-mail VALIDE\n"
            . $haveLine
            . "Champ à obtenir MAINTENANT : {$await}\n"
            . "{$ask}\n"
            . "RÈGLES VALIDATION :\n"
            . "- E-mail : format correct obligatoire ; refuse test@test, asdf@…, domaines jetables / inventés.\n"
            . "- Téléphone : toujours avec indicatif pays (+243 RDC par défaut si numéro local congolais reconnu). "
            . "Si l’indicatif est ambigu : demande-le. Dans [[IDENTITY]] écris le numéro en +E.164.\n"
            . "INTERDIT de traiter une autre demande tant que les 3 infos ne sont pas connues et VALIDÉES "
            . "(sauf urgence extrême / danger — alors propose un agent humain).\n"
            . "Si le client pose une autre question : dis poliment que tu notes, et que tu as besoin de ces infos pour mieux l’assister, puis repose le champ manquant.\n"
            . "Dès qu’il donne une info, confirme brièvement et passe au champ suivant.\n"
            . "Quand tu as les 3 infos VALIDES, émets une ligne invisible :\n"
            . "[[IDENTITY:{\"nom\":\"…\",\"telephone\":\"+243…\",\"email\":\"…\"}]]\n"
            . "Puis accueille-le par son nom et continue.\n"
            . "——— FIN IDENTITÉ OBLIGATOIRE ———\n";
    }

    /**
     * Extrait [[IDENTITY:{…}]] et le retire du texte.
     *
     * @return array{text:string,identity:?array}
     */
    public static function parseIdentityMarker(string $reply): array
    {
        $identity = null;
        $text = $reply;
        if (preg_match('/\[\[IDENTITY:(\{.*?\})\]\]/su', $reply, $m)) {
            $decoded = json_decode($m[1], true);
            if (is_array($decoded)) {
                $pn = self::normalizePhone((string) ($decoded['telephone'] ?? $decoded['phone'] ?? ''));
                $ev = self::validateEmail((string) ($decoded['email'] ?? ''));
                $identity = [
                    'nom' => self::cleanName((string) ($decoded['nom'] ?? $decoded['name'] ?? $decoded['nom_complet'] ?? '')),
                    'telephone' => !empty($pn['ok']) ? (string) $pn['e164'] : '',
                    'email' => !empty($ev['ok']) ? (string) $ev['email'] : '',
                ];
            }
            $text = trim(preg_replace('/\[\[IDENTITY:\{.*?\}\]\]/su', '', $reply) ?? $reply);
        }
        return ['text' => $text, 'identity' => $identity];
    }

    /* ——— Internals ——— */

    /**
     * @return array{nom:string,telephone:string,email:string,telephone_raw:string,email_raw:string}
     */
    public static function extractFromText(string $text, string $awaiting = ''): array
    {
        $out = ['nom' => '', 'telephone' => '', 'email' => '', 'telephone_raw' => '', 'email_raw' => ''];
        $text = trim($text);
        if ($text === '') {
            return $out;
        }

        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $em)) {
            $out['email_raw'] = trim($em[0]);
            $ev = self::validateEmail($em[0]);
            $out['email'] = !empty($ev['ok']) ? (string) $ev['email'] : '';
        }

        if (preg_match('/(?:\+|00)?[\d][\d\s.\-]{6,18}\d/', $text, $pm)) {
            $out['telephone_raw'] = trim($pm[0]);
            $pn = self::normalizePhone($pm[0]);
            if (!empty($pn['ok'])) {
                $out['telephone'] = (string) $pn['e164'];
            }
        }

        $awaiting = strtolower(trim($awaiting));
        $noEmail = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '', $text) ?? $text;
        $noPhone = preg_replace('/(?:\+|00)?[\d][\d\s.\-]{6,18}\d/', '', $noEmail) ?? $noEmail;
        $noPhone = trim(preg_replace('/\s+/u', ' ', $noPhone) ?? $noPhone);
        $noPhone = trim(preg_replace('/^(?:je\s+m[\'’]appelle|mon\s+nom\s+est|c[\'’]est|je\s+suis)\s+/iu', '', $noPhone) ?? $noPhone);

        if ($awaiting === 'nom' || ($awaiting === '' && $out['email'] === '' && $out['telephone'] === '' && $out['email_raw'] === '' && $out['telephone_raw'] === '')) {
            if (self::looksLikePersonName($noPhone)) {
                $out['nom'] = self::cleanName($noPhone);
            }
        } elseif ($awaiting === 'nom' && self::looksLikePersonName($noPhone)) {
            $out['nom'] = self::cleanName($noPhone);
        }

        return $out;
    }

    public static function looksLikePersonName(string $s): bool
    {
        $s = trim($s);
        if ($s === '' || mb_strlen($s, 'UTF-8') < 3 || mb_strlen($s, 'UTF-8') > 80) {
            return false;
        }
        if (preg_match('/@|https?:|\d{5,}/u', $s)) {
            return false;
        }
        if (preg_match('/\b(bonjour|salut|merci|oui|non|ok|d[\'’]?accord|aide|bourse|visa|passeport|rdv|rendez)\b/iu', $s)) {
            return false;
        }
        /* Au moins 2 mots alphabétiques, ou un seul mot long (≥ 4) si on attend le nom */
        $words = preg_split('/\s+/u', $s) ?: [];
        $alpha = 0;
        foreach ($words as $w) {
            if (preg_match('/^[\p{L}\'\-.]{2,}$/u', $w)) {
                $alpha++;
            }
        }
        return $alpha >= 2 || ($alpha === 1 && mb_strlen($s, 'UTF-8') >= 4);
    }

    public static function looksLikeIntent(string $text): bool
    {
        $t = mb_strtolower(trim($text), 'UTF-8');
        if ($t === '' || mb_strlen($t, 'UTF-8') < 8) {
            return false;
        }
        if (self::looksLikePersonName($text) && !preg_match('/\?|bourse|visa|passeport|rdv|voyage|prix|tarif|aide|besoin/iu', $text)) {
            return false;
        }
        return (bool) preg_match('/\?|bourse|visa|passeport|rdv|voyage|prix|tarif|aide|besoin|je\s+veux|je\s+cherche|information|offre/iu', $text);
    }

    /** @param array<string,mixed> $prof */
    public static function computeComplete(array $prof): bool
    {
        $nom = self::cleanName((string) ($prof['nom'] ?? ''));
        $telNorm = self::normalizePhone((string) ($prof['telephone'] ?? ''));
        $email = self::validateEmail((string) ($prof['email'] ?? ''));
        if (self::isPlaceholderName($nom) || $nom === '') {
            return false;
        }
        if (empty($telNorm['ok'])) {
            return false;
        }
        if (empty($email['ok'])) {
            return false;
        }
        return true;
    }

    /** @param array<string,mixed> $prof */
    public static function nextMissing(array $prof): string
    {
        $nom = self::cleanName((string) ($prof['nom'] ?? ''));
        if ($nom === '' || self::isPlaceholderName($nom)) {
            return 'nom';
        }
        $telNorm = self::normalizePhone((string) ($prof['telephone'] ?? ''));
        if (empty($telNorm['ok'])) {
            return 'telephone';
        }
        $email = self::validateEmail((string) ($prof['email'] ?? ''));
        if (empty($email['ok'])) {
            return 'email';
        }
        return '';
    }

    public static function isPlaceholderName(string $nom): bool
    {
        $n = mb_strtolower(trim($nom), 'UTF-8');
        if ($n === '' || $n === 'contact' || $n === 'client' || $n === 'candidat') {
            return true;
        }
        if (preg_match('/^\+?\d[\d\s\-.]{5,}$/', $nom)) {
            return true;
        }
        return false;
    }

    public static function cleanName(string $s): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
        $s = trim($s, " \t\n\r\0\x0B.,;:!?'\"«»");
        return mb_substr($s, 0, 120, 'UTF-8');
    }

    /**
     * Validation e-mail stricte (format + anti-suspect).
     *
     * @return array{ok:bool,email:string,reason:string}
     */
    public static function validateEmail(string $s): array
    {
        $s = strtolower(trim($s));
        $s = trim($s, " \t\n\r\0\x0B.,;:!?<>\"'");
        if ($s === '') {
            return ['ok' => false, 'email' => '', 'reason' => 'empty'];
        }
        if (!filter_var($s, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'email' => '', 'reason' => 'format'];
        }
        if (preg_match('/\.\./', $s) || preg_match('/^\.|\.$/', $s)) {
            return ['ok' => false, 'email' => '', 'reason' => 'dots'];
        }
        $parts = explode('@', $s, 2);
        $local = (string) ($parts[0] ?? '');
        $domain = (string) ($parts[1] ?? '');
        if (strlen($local) < 2 || strlen($domain) < 4) {
            return ['ok' => false, 'email' => '', 'reason' => 'short'];
        }
        /* Typos TLD fréquents */
        if (preg_match('/\.(con|cmo|comn|gmal|gmial|hotmial|yaho|iclod)$/i', $domain)) {
            return ['ok' => false, 'email' => '', 'reason' => 'typo_tld'];
        }
        $fakeLocal = ['test', 'asdf', 'aaa', 'abc', 'xyz', 'qwerty', 'none', 'null', 'noreply', 'noemail', 'fake', 'exemple', 'example', 'mail', 'email'];
        if (in_array($local, $fakeLocal, true) || preg_match('/^(test|fake|xxx+)\d*$/i', $local)) {
            return ['ok' => false, 'email' => '', 'reason' => 'fake_local'];
        }
        $fakeDomains = [
            'test.com', 'test.fr', 'example.com', 'example.org', 'email.com', 'mail.com',
            'localhost', 'domain.com', 'xxx.com', 'asdf.com', 'tempmail.com', 'mailinator.com',
            'guerrillamail.com', '10minutemail.com', 'yopmail.com', 'trashmail.com',
            'fakeinbox.com', 'temp-mail.org', 'sharklasers.com',
        ];
        if (in_array($domain, $fakeDomains, true)) {
            return ['ok' => false, 'email' => '', 'reason' => 'disposable'];
        }
        if (!preg_match('/\.[a-z]{2,24}$/i', $domain)) {
            return ['ok' => false, 'email' => '', 'reason' => 'tld'];
        }
        return ['ok' => true, 'email' => $s, 'reason' => ''];
    }

    public static function cleanEmail(string $s): string
    {
        $v = self::validateEmail($s);
        return !empty($v['ok']) ? (string) $v['email'] : '';
    }

    /**
     * Normalise un téléphone en E.164 (+indicatif).
     * RDC (+243) : numéros locaux 08… / 09… / 9 chiffres mobiles.
     *
     * @return array{ok:bool,e164:string,needs_country:bool,reason:string}
     */
    public static function normalizePhone(string $s, string $defaultCc = '243'): array
    {
        $s = trim($s);
        if ($s === '') {
            return ['ok' => false, 'e164' => '', 'needs_country' => false, 'reason' => 'empty'];
        }
        $raw = preg_replace('/[^\d+]/', '', $s) ?? '';
        if (strpos($raw, '00') === 0) {
            $raw = '+' . substr($raw, 2);
        }
        $hasPlus = strpos($raw, '+') === 0;
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return ['ok' => false, 'e164' => '', 'needs_country' => false, 'reason' => 'length'];
        }

        /* Déjà international */
        if ($hasPlus) {
            if (strlen($digits) < 10) {
                return ['ok' => false, 'e164' => '', 'needs_country' => true, 'reason' => 'short_intl'];
            }
            return ['ok' => true, 'e164' => '+' . $digits, 'needs_country' => false, 'reason' => ''];
        }

        /* France : 0X XX XX XX XX (10 chiffres) */
        if (preg_match('/^0[1-9]\d{8}$/', $digits)) {
            return ['ok' => true, 'e164' => '+33' . substr($digits, 1), 'needs_country' => false, 'reason' => ''];
        }

        /* RDC : 0XXXXXXXXX (10) ou 9 chiffres mobiles (81/82/84/85/89/97/99…) */
        if (preg_match('/^0(8|9)\d{8}$/', $digits)) {
            return ['ok' => true, 'e164' => '+243' . substr($digits, 1), 'needs_country' => false, 'reason' => ''];
        }
        if (preg_match('/^(8[1-9]|9[0-9])\d{7}$/', $digits)) {
            return ['ok' => true, 'e164' => '+243' . $digits, 'needs_country' => false, 'reason' => ''];
        }
        /* Déjà digits RDC avec 243 sans + */
        if (preg_match('/^243(8|9)\d{8}$/', $digits)) {
            return ['ok' => true, 'e164' => '+' . $digits, 'needs_country' => false, 'reason' => ''];
        }
        /* Belgique 04… */
        if (preg_match('/^04\d{8}$/', $digits)) {
            return ['ok' => true, 'e164' => '+32' . substr($digits, 1), 'needs_country' => false, 'reason' => ''];
        }
        /* USA/Canada 10 digits sans + (ambigu — ne pas forcer sauf si demandé) */
        if (strlen($digits) === 10 && preg_match('/^[2-9]\d{9}$/', $digits) && $defaultCc === '1') {
            return ['ok' => true, 'e164' => '+1' . $digits, 'needs_country' => false, 'reason' => ''];
        }

        /* 243… sans + déjà */
        if (strpos($digits, '243') === 0 && strlen($digits) >= 12) {
            return ['ok' => true, 'e164' => '+' . $digits, 'needs_country' => false, 'reason' => ''];
        }
        if (strpos($digits, '33') === 0 && strlen($digits) >= 11) {
            return ['ok' => true, 'e164' => '+' . $digits, 'needs_country' => false, 'reason' => ''];
        }

        /* Ambigu : demander l’indicatif */
        if (strlen($digits) >= 8 && strlen($digits) <= 11) {
            /* Dernier recours RDC si defaultCc = 243 et longueur mobile plausible */
            if ($defaultCc === '243' && strlen($digits) === 9 && preg_match('/^[89]/', $digits)) {
                return ['ok' => true, 'e164' => '+243' . $digits, 'needs_country' => false, 'reason' => ''];
            }
            return ['ok' => false, 'e164' => '', 'needs_country' => true, 'reason' => 'no_cc'];
        }

        return ['ok' => false, 'e164' => '', 'needs_country' => true, 'reason' => 'unknown'];
    }

    public static function cleanPhone(string $s): string
    {
        $n = self::normalizePhone($s);
        if (!empty($n['ok'])) {
            return (string) $n['e164'];
        }
        /* Fallback léger (compat ancienne API) */
        $s = trim($s);
        if ($s === '') {
            return '';
        }
        $s = preg_replace('/[^\d+]/', '', $s) ?? $s;
        if (strpos($s, '00') === 0) {
            $s = '+' . substr($s, 2);
        }
        return $s;
    }

    /**
     * Valide / normalise un champ formulaire (email ou téléphone).
     *
     * @return array{ok:bool,value:string,hint:string,message:string}
     */
    public static function validateContactField(string $key, string $value): array
    {
        $key = strtolower(trim($key));
        $value = trim($value);
        if ($key === 'email' || $key === 'e-mail' || $key === 'mail') {
            $ev = self::validateEmail($value);
            if (!empty($ev['ok'])) {
                return ['ok' => true, 'value' => (string) $ev['email'], 'hint' => '', 'message' => ''];
            }
            return [
                'ok' => false,
                'value' => '',
                'hint' => 'email_invalid',
                'message' => 'Merci de fournir une adresse e-mail réelle et valable (ex. nom@gmail.com).',
            ];
        }
        if (in_array($key, ['telephone', 'phone', 'tel', 'whatsapp', 'mobile'], true)) {
            $pn = self::normalizePhone($value);
            if (!empty($pn['ok'])) {
                return ['ok' => true, 'value' => (string) $pn['e164'], 'hint' => '', 'message' => ''];
            }
            if (!empty($pn['needs_country'])) {
                return [
                    'ok' => false,
                    'value' => '',
                    'hint' => 'phone_indicatif',
                    'message' => 'Merci d’indiquer l’indicatif pays (ex. +243 pour la RDC) avec votre numéro.',
                ];
            }
            return [
                'ok' => false,
                'value' => '',
                'hint' => 'phone_invalid',
                'message' => 'Ce numéro ne semble pas valide. Envoyez-le au format international (+243…).',
            ];
        }
        return ['ok' => true, 'value' => $value, 'hint' => '', 'message' => ''];
    }

    public static function phoneKey(string $phone): string
    {
        $d = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($d) > 15) {
            $d = substr($d, -15);
        }
        return $d;
    }

    public static function storageKey(string $chatId, string $phone): string
    {
        $pk = self::phoneKey($phone);
        if ($pk !== '') {
            return 'p_' . $pk;
        }
        $chatId = trim($chatId);
        if ($chatId !== '') {
            return 'c_' . substr(hash('sha256', $chatId), 0, 20);
        }
        return '';
    }

    /** @return array<string,mixed> */
    private static function blank(string $key, string $chatId, string $phone): array
    {
        return [
            'key' => $key,
            'chat_id' => $chatId,
            'nom' => '',
            'telephone' => self::cleanPhone($phone),
            'email' => '',
            'complete' => false,
            'awaiting' => 'nom',
            'validation_hint' => '',
            'pending_intent' => '',
            'created_at' => '',
            'updated_at' => '',
            'source' => '',
        ];
    }

    /** @param array<string,mixed> $prof */
    private static function fingerprint(array $prof): string
    {
        return md5(json_encode([
            $prof['nom'] ?? '',
            $prof['telephone'] ?? '',
            $prof['email'] ?? '',
            $prof['pending_intent'] ?? '',
        ], JSON_UNESCAPED_UNICODE) ?: '');
    }

    private static function pathForKey(string $key, $cfg = null): string
    {
        $dir = self::dir($cfg);
        $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '', $key) ?? '';
        return $dir . '/' . $safe . '.json';
    }

    private static function dir($cfg = null): string
    {
        $root = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $root = rtrim((string) $cfg['paths']['generated'], '/\\');
        }
        $d = $root . '/keyna-identity';
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        return $d;
    }

    private static function syncPhonebook(string $phone, string $name, $cfg = null): void
    {
        $pk = self::phoneKey($phone);
        $name = self::cleanName($name);
        if ($pk === '' || $name === '') {
            return;
        }
        $root = dirname(__DIR__) . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $root = rtrim((string) $cfg['paths']['generated'], '/\\');
        }
        $file = $root . '/unipile-contact-names.json';
        $map = [];
        if (is_file($file)) {
            $raw = json_decode((string) @file_get_contents($file), true);
            if (is_array($raw)) {
                $map = $raw;
            }
        }
        $map[$pk] = $name;
        @file_put_contents($file, json_encode($map, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        /* Invalider cache annuaire */
        $cache = $root . '/unipile-phonebook-cache.json';
        if (is_file($cache)) {
            @unlink($cache);
        }
    }

    /** @param array<string,mixed> $data */
    private static function syncSmsBloc(array $data): void
    {
        $nom = trim((string) ($data['nom'] ?? ''));
        $tel = trim((string) ($data['telephone'] ?? ''));
        if ($tel === '') {
            return;
        }
        if ($nom === '' || self::isPlaceholderName($nom)) {
            $nom = 'Client WhatsApp';
        }
        if (is_file(__DIR__ . '/PfSmsBlocContacts.php')) {
            require_once __DIR__ . '/PfSmsBlocContacts.php';
            if (class_exists('PfSmsBlocContacts', false) && method_exists('PfSmsBlocContacts', 'captureContact')) {
                try {
                    PfSmsBlocContacts::captureContact($nom, $tel, 'KEYNA', 'Keyna WhatsApp');
                    return;
                } catch (Throwable $e) {
                    /* fallback fichier ci-dessous */
                }
            }
        }
        self::appendAdminNumbersFile($tel, $nom);
    }

    private static function appendAdminNumbersFile(string $telephone, string $nom): void
    {
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file = $dir . '/sms-stored-contacts.json';
        $list = [];
        if (is_file($file)) {
            $raw = json_decode((string) @file_get_contents($file), true);
            if (is_array($raw)) {
                $list = isset($raw['contacts']) && is_array($raw['contacts']) ? $raw['contacts'] : $raw;
            }
        }
        $pk = self::phoneKey($telephone);
        $found = false;
        foreach ($list as &$row) {
            if (!is_array($row)) {
                continue;
            }
            if (self::phoneKey((string) ($row['telephone'] ?? '')) === $pk) {
                if ($nom !== '' && $nom !== 'Client WhatsApp') {
                    $row['nom'] = $nom;
                }
                $row['telephone'] = $telephone;
                $row['source'] = 'Keyna WhatsApp';
                $row['updated_at'] = date('c');
                $found = true;
                break;
            }
        }
        unset($row);
        if (!$found) {
            $list[] = [
                'nom' => $nom,
                'telephone' => $telephone,
                'code' => 'KEYNA',
                'source' => 'Keyna WhatsApp',
                'created_at' => date('c'),
            ];
        }
        @file_put_contents(
            $file,
            json_encode(['contacts' => array_values($list)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }
}
