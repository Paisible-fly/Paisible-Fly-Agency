<?php
/** Mode instructions WhatsApp Keyna (Taylor) — KEY-1102 / KEY-1102-OFF. */
class PfKeynaAdminChat
{
    private const TRIGGER = 'KEY-1102';
    private const TRIGGER_OFF = 'KEY-1102-OFF';
    private const DEFAULT_EMAIL = 'infos@paisiblefly.com';
    private const DEFAULT_PASSWORD = '';
    private const AUTH_VERSION = 4;
    private const SESSION_TTL = 7200;
    private const OTP_TTL = 600;
    private const AGENT_ID = 'pub';

    /** Détecte KEY-1102 (tirets unicode WhatsApp, espaces, casse). */
    public static function looksLikeTrigger(string $text): bool
    {
        return self::isTrigger($text);
    }

    public static function tryHandle(string $chatId, string $phone, string $name, string $text, $cfg = null): ?array
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $phoneDigits = self::digits($phone);
        if ($phoneDigits === '') {
            $phoneDigits = 'unknown';
        }
        $session = self::getSession($phoneDigits, $cfg);
        $isOff = self::isOffTrigger($text);
        $isTrigger = self::isTrigger($text);
        $active = is_array($session) && self::sessionActive($session);

        /* Fermeture mode instructions — toujours intercepté. */
        if ($isOff) {
            self::clearSession($phoneDigits, $cfg);
            return self::pack(
                "✅ *Session d’instructions fermée.*\n\n"
                . "Keyna reprend le mode client normal : tu peux discuter comme un client."
            );
        }

        if (!$active && !$isTrigger) {
            return null;
        }

        /* Sécurité : e-mail agence + 1 mot de passe + OTP e-mail uniquement. */
        if ($isTrigger) {
            self::putSession($phoneDigits, [
                'phase' => 'await_credentials',
                'name' => trim($name),
                'chat_id' => $chatId,
                'started_at' => time(),
                'expires_at' => time() + self::SESSION_TTL,
                'otp_hash' => '',
                'otp_expires' => 0,
                'fails' => 0,
            ], $cfg);
            return self::pack(
                "✅ Mode instructions Keyna — *Taylor* (Paisible Fly).\n\n"
                . "Envoie sur *2 lignes* :\n"
                . "1) e-mail agence\n"
                . "2) mot de passe\n\n"
                . "_Pour quitter plus tard : *KEY-1102-OFF*_"
            );
        }
        $phase = (string) ($session['phase'] ?? '');
        if ($phase === 'await_credentials') {
            return self::handleCredentials($phoneDigits, $text, $session, $cfg);
        }
        if ($phase === 'await_otp') {
            return self::handleOtp($phoneDigits, $text, $session, $cfg);
        }
        if ($phase === 'admin') {
            return self::handleAdminCommand($phoneDigits, $text, $session, $cfg);
        }
        self::clearSession($phoneDigits, $cfg);
        return null;
    }

    private static function handleCredentials(string $phone, string $text, array $session, $cfg): array
    {
        /* Identifiants forcés : infos@paisiblefly.com +  (indépendant du JSON serveur). */
        self::authConfig($cfg);
        $parsed = self::parseCredentials($text);
        if ($parsed['email'] === '' || $parsed['password'] === '') {
            return self::pack(
                "⚠️ Format incorrect.\nEnvoie *2 lignes* :\n"
                . "infos@paisiblefly.com\n"
                . ""
            );
        }
        $ok = self::credentialsMatch($parsed['email'], $parsed['password']);
        $fails = (int) ($session['fails'] ?? 0) + 1;
        if (!$ok) {
            $session['fails'] = $fails;
            $session['expires_at'] = time() + self::SESSION_TTL;
            self::putSession($phone, $session, $cfg);
            if ($fails >= 5) {
                self::clearSession($phone, $cfg);
                return self::pack("⛔ Trop d’essais. Relance avec *KEY-1102*.");
            }
            return self::pack(
                "❌ Identifiants incorrects (" . $fails . "/5).\n"
                . "Envoie exactement :\n"
                . "infos@paisiblefly.com\n"
                . ""
            );
        }
        $otp = self::generateOtp();
        $session['phase'] = 'await_otp';
        $session['fails'] = 0;
        $session['otp_hash'] = hash('sha256', $otp);
        $session['otp_expires'] = time() + self::OTP_TTL;
        $session['expires_at'] = time() + self::SESSION_TTL;
        self::putSession($phone, $session, $cfg);
        $emailTo = self::DEFAULT_EMAIL;
        $sentMail = self::sendOtpEmail($emailTo, $otp);
        if (!$sentMail) {
            return self::pack(
                "⚠️ Impossible d’envoyer l’OTP par e-mail pour le moment.\n"
                . "Code de secours (10 min) : *" . $otp . "*\n\n"
                . "Réponds avec ce code à 6 chiffres."
            );
        }
        return self::pack(
            "✅ Identifiants validés.\n"
            . "Code OTP envoyé par e-mail à *" . $emailTo . "*.\n"
            . "Valable *10 minutes*.\n\n"
            . "Réponds avec le code à *6 chiffres*."
        );
    }

    private static function handleOtp(string $phone, string $text, array $session, $cfg): array
    {
        $code = preg_replace('/\D+/', '', $text) ?: '';
        if (strcasecmp(trim($text), 'RENVOYER') === 0 || strcasecmp(trim($text), 'RESEND') === 0) {
            $auth = self::authConfig($cfg);
            $otp = self::generateOtp();
            $session['otp_hash'] = hash('sha256', $otp);
            $session['otp_expires'] = time() + self::OTP_TTL;
            $session['expires_at'] = time() + self::SESSION_TTL;
            self::putSession($phone, $session, $cfg);
            $ok = self::sendOtpEmail((string) $auth['email'], $otp);
            if (!$ok) {
                return self::pack(
                    "⚠️ E-mail indisponible.\nCode de secours : *" . $otp . "*\nRéponds avec ces 6 chiffres."
                );
            }
            return self::pack("✅ Nouveau code OTP envoyé par e-mail. Réponds avec les 6 chiffres.");
        }
        if (strlen($code) !== 6) {
            return self::pack("⚠️ Envoie le code OTP à *6 chiffres* (ou *RENVOYER*).");
        }
        if ((int) ($session['otp_expires'] ?? 0) < time()) {
            self::clearSession($phone, $cfg);
            return self::pack("⌛ Code expiré. Relance avec *KEY-1102*.");
        }
        $want = (string) ($session['otp_hash'] ?? '');
        if ($want === '' || !hash_equals($want, hash('sha256', $code))) {
            $fails = (int) ($session['fails'] ?? 0) + 1;
            $session['fails'] = $fails;
            self::putSession($phone, $session, $cfg);
            if ($fails >= 5) {
                self::clearSession($phone, $cfg);
                return self::pack("⛔ Trop d’essais OTP. Relance avec *KEY-1102*.");
            }
            return self::pack("❌ Code incorrect (" . $fails . "/5). Réessaie.");
        }
        $session['phase'] = 'admin';
        $session['otp_hash'] = '';
        $session['otp_expires'] = 0;
        $session['fails'] = 0;
        $session['expires_at'] = time() + self::SESSION_TTL;
        $session['admin_since'] = time();
        self::putSession($phone, $session, $cfg);
        return self::pack(
            "✅ *Session d’instructions active* (Taylor).\n\n"
            . "*Pour enregistrer* (préfixe obligatoire) :\n"
            . "• `/base` texte… → Base de reconnaissance ✅\n"
            . "• `/page-site` id-page + contenu → Pages du site ✅\n"
            . "• `/offres-agence` texte (+ liens) → Offre + code *CP-XXX-XXX* ✅\n"
            . "• `/Service-Agence` type + texte → Services ✅\n\n"
            . "*Pour consulter* : pose ta question sans préfixe\n"
            . "(ex. « quel CP de la dernière offre ? »).\n\n"
            . "• *KEY-1102-OFF* → quitter le mode instructions"
        );
    }

    private static function handleAdminCommand(string $phone, string $text, array $session, $cfg): array
    {
        $session['expires_at'] = time() + self::SESSION_TTL;
        self::putSession($phone, $session, $cfg);
        if (self::isOffTrigger($text)
            || in_array(strtoupper(trim($text)), ['FIN', 'STOP', 'EXIT', 'DECONNEXION', 'DÉCONNEXION', 'QUIT'], true)
        ) {
            self::clearSession($phone, $cfg);
            return self::pack(
                "✅ *Session d’instructions fermée.*\n\n"
                . "Keyna reprend le mode client normal : tu peux discuter comme un client."
            );
        }

        /* Pause / reprise Keyna pour laisser Meta Business Agent (même numéro incompatible). */
        if (preg_match('/^\/?meta[-_]?ba[-_]?(pause|off)\b/iu', $text)) {
            return self::setMetaBaPause(true, $cfg);
        }
        if (preg_match('/^\/?meta[-_]?ba[-_]?(resume|on)\b/iu', $text)) {
            return self::setMetaBaPause(false, $cfg);
        }

        $routed = self::parseAdminRoute($text);
        if ($routed['section'] !== '') {
            $body = trim($routed['body']);
            if ($body === '') {
                return self::pack(self::helpForSection($routed['section']));
            }
            if ($routed['section'] === 'base') {
                return self::saveKnowledge($body, $cfg);
            }
            if ($routed['section'] === 'page') {
                return self::savePage($body, $cfg);
            }
            if ($routed['section'] === 'offre') {
                return self::saveOffer($body, $cfg);
            }
            if ($routed['section'] === 'service') {
                return self::saveService($body, $cfg);
            }
        }

        /* Compat anciennes commandes. */
        if (preg_match('/^OFFRE\s*[:\-]\s*(.+)$/is', $text, $m)) {
            return self::saveOffer(trim($m[1]), $cfg);
        }
        if (preg_match('/^IMAGE\s*[:\-]\s*(\S+)(?:\s+(.+))?$/is', $text, $m)) {
            return self::saveImageOffer(trim($m[1]), trim((string) ($m[2] ?? '')), $cfg);
        }
        if (preg_match('/^KB\s*[:\-]\s*(.+)$/is', $text, $m)) {
            return self::saveKnowledge(trim($m[1]), $cfg);
        }

        /* Sans préfixe = consultation / question (pas d’enregistrement). */
        return self::answerAdminQuestion($text, $cfg);
    }

    /**
     * @return array{section:string,body:string}
     */
    private static function parseAdminRoute(string $text): array
    {
        $t = trim($text);
        if (!preg_match(
            '/^\/?\s*(base|page[-_]?site|pages?|offres?[-_]?agence|offre|service[-_]?agence|services?)\b\s*[:\-]?\s*/iu',
            $t,
            $m,
            PREG_OFFSET_CAPTURE
        )) {
            return ['section' => '', 'body' => $t];
        }
        $raw = strtolower(preg_replace('/[^a-z0-9]+/i', '', $m[1][0]) ?: '');
        $section = '';
        if ($raw === 'base') {
            $section = 'base';
        } elseif (strpos($raw, 'page') === 0) {
            $section = 'page';
        } elseif (strpos($raw, 'offre') === 0) {
            $section = 'offre';
        } elseif (strpos($raw, 'service') === 0) {
            $section = 'service';
        }
        $body = trim(substr($t, (int) $m[0][1] + strlen($m[0][0])));
        return ['section' => $section, 'body' => $body];
    }

    private static function helpForSection(string $section): string
    {
        if ($section === 'base') {
            return "📘 `/base`\nEnvoie le texte de la fiche à enregistrer dans *Base de reconnaissance*.\n\nExemple :\n/base\nHoraires Kinshasa : Lun–Ven 9h–17h";
        }
        if ($section === 'page') {
            return "📄 `/page-site`\nLigne 1 : id de page (ex. nos-destinations, faq, passeport)\nPuis le contenu.\n\nExemple :\n/page-site nos-destinations\nCanada, France, USA…";
        }
        if ($section === 'offre') {
            return "🎁 `/offres-agence`\nTexte de l’offre (+ liens pub éventuels).\nKeyna génère un code *CP-XXX-XXX*.\n\nExemple :\n/offres-agence\nCircuit Canada 7j — promo printemps\nhttps://facebook.com/…";
        }
        return "🛠️ `/Service-Agence`\nLigne 1 : type (assistance-visa, passeport, reservation, assurance-voyage, dv-lottery-canada, fret-transfert)\nPuis le texte.\n\nExemple :\n/Service-Agence passeport\nDélai 15 jours…";
    }

    private static function saveKnowledge(string $body, $cfg): array
    {
        require_once __DIR__ . '/PfAgentAi.php';
        $d = PfAgentAi::load($cfg, self::AGENT_ID);
        $entries = is_array($d['knowledge_entries'] ?? null) ? $d['knowledge_entries'] : [];
        $urls = PfAgentAi::extractUrlsFromText($body);
        $title = self::titleFromBody($body);
        $id = 'kb_wa_' . substr(bin2hex(random_bytes(5)), 0, 10);
        $entries[] = [
            'id' => $id,
            'category' => 'autre',
            'title' => $title,
            'body' => $body,
            'created_at' => date('c'),
        ];
        $d['knowledge_entries'] = PfAgentAi::normalizeKnowledgeEntries($entries);
        $d['knowledge_base'] = PfAgentAi::compileKnowledgeBase(
            $d['knowledge_entries'],
            (string) ($d['knowledge_base'] ?? '')
        );
        if (!PfAgentAi::save($d, $cfg, self::AGENT_ID)) {
            return self::pack("❌ Échec d’enregistrement de la connaissance.");
        }
        $extra = $urls !== [] ? ("\n🔗 " . implode("\n🔗 ", $urls)) : '';
        return self::pack("✅ */base* — fiche enregistrée.\n*" . $title . "*" . $extra);
    }

    private static function saveOffer(string $payload, $cfg): array
    {
        require_once __DIR__ . '/PfAgentAi.php';
        $d = PfAgentAi::load($cfg, self::AGENT_ID);
        $offers = is_array($d['offers'] ?? null) ? $d['offers'] : [];
        $urls = PfAgentAi::extractUrlsFromText($payload);
        $text = trim($payload);
        foreach ($urls as $u) {
            $text = trim(str_replace($u, '', $text));
        }
        $text = trim(preg_replace("/[ \t]+/u", ' ', $text) ?: $text);
        if ($text === '' && $urls === []) {
            return self::pack("⚠️ Offre vide.\n" . self::helpForSection('offre'));
        }
        $promo = PfAgentAi::generatePromoCode();
        $id = 'off_wa_' . substr(bin2hex(random_bytes(5)), 0, 10);
        $offers[] = [
            'id' => $id,
            'text' => $text !== '' ? $text : 'Offre WhatsApp',
            'promo_code' => $promo,
            'newsletter_code' => $promo,
            'pub_urls' => $urls,
            'agent' => self::AGENT_ID,
            'button_label' => '',
            'button_url' => $urls[0] ?? '',
        ];
        $d['offers'] = PfAgentAi::normalizeOffers($offers);
        if (!PfAgentAi::save($d, $cfg, self::AGENT_ID)) {
            return self::pack("❌ Échec d’enregistrement de l’offre.");
        }
        $linkLine = $urls !== [] ? ("\n🔗 " . implode("\n🔗 ", $urls)) : '';
        return self::pack(
            "✅ */offres-agence* — offre enregistrée.\n"
            . "*" . ($text !== '' ? self::titleFromBody($text) : $id) . "*\n"
            . "Code promo : *" . $promo . "*" . $linkLine
        );
    }

    private static function saveImageOffer(string $url, string $caption, $cfg): array
    {
        require_once __DIR__ . '/PfAgentAi.php';
        if (!preg_match('#^https?://#i', $url)) {
            return self::pack("⚠️ IMAGE: fournis une URL https://…");
        }
        $d = PfAgentAi::load($cfg, self::AGENT_ID);
        $offers = is_array($d['offers'] ?? null) ? $d['offers'] : [];
        $promo = PfAgentAi::generatePromoCode();
        $id = 'off_wa_' . substr(bin2hex(random_bytes(5)), 0, 10);
        $text = $caption !== '' ? $caption : 'Visuel offre (WhatsApp admin)';
        $offers[] = [
            'id' => $id,
            'text' => $text,
            'promo_code' => $promo,
            'newsletter_code' => $promo,
            'promo_image_url' => $url,
            'image_url' => $url,
            'pub_urls' => [],
            'agent' => self::AGENT_ID,
        ];
        $d['offers'] = PfAgentAi::normalizeOffers($offers);
        if (!PfAgentAi::save($d, $cfg, self::AGENT_ID)) {
            return self::pack("❌ Échec d’enregistrement de l’image.");
        }
        return self::pack(
            "✅ Image / offre enregistrée.\n*" . $text . "*\n"
            . "Code promo : *" . $promo . "*\n🖼️ " . $url
        );
    }

    private static function savePage(string $body, $cfg): array
    {
        require_once __DIR__ . '/PfAgentAi.php';
        $lines = preg_split('/\R+/u', trim($body)) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), static function ($l) {
            return $l !== '';
        }));
        if ($lines === []) {
            return self::pack(self::helpForSection('page'));
        }
        $pageKey = $lines[0];
        $content = trim(implode("\n", array_slice($lines, 1)));
        if ($content === '' && count($lines) === 1) {
            /* Une seule ligne = contenu pour page à deviner via mots-clés ? Non → aide. */
            return self::pack(
                "⚠️ Indique l’id de page puis le contenu.\n" . self::helpForSection('page')
            );
        }
        if ($content === '') {
            return self::pack("⚠️ Contenu de page vide.");
        }
        try {
            $page = PfAgentAi::findOfficialPage($pageKey);
            if ($page === null && preg_match('#https?://#i', $pageKey)) {
                $page = PfAgentAi::findOfficialPage($pageKey);
            }
            if ($page === null) {
                /* Tolérance : premier token = id, reste = contenu sur même ligne. */
                $parts = preg_split('/\s+/u', $pageKey, 2) ?: [];
                if (count($parts) === 2) {
                    $page = PfAgentAi::findOfficialPage($parts[0]);
                    if ($page !== null) {
                        $content = trim($parts[1] . "\n" . $content);
                    }
                }
            }
            if ($page === null) {
                $ids = [];
                foreach (PfAgentAi::officialPages() as $p) {
                    $ids[] = (string) ($p['id'] ?? '');
                }
                return self::pack(
                    "⚠️ Page inconnue : *" . $pageKey . "*\n"
                    . "Ids possibles : " . implode(', ', array_slice($ids, 0, 12)) . '…'
                );
            }
            $res = PfAgentAi::saveOfficialPageManual((string) $page['id'], $content, $cfg);
            return self::pack(
                "✅ */page-site* — page enregistrée.\n"
                . "*" . (string) ($res['title'] ?? $page['title']) . "*\n"
                . ((int) ($res['chars'] ?? 0)) . " caractères."
            );
        } catch (Throwable $e) {
            return self::pack("❌ " . $e->getMessage());
        }
    }

    private static function saveService(string $body, $cfg): array
    {
        require_once __DIR__ . '/PfAgentAi.php';
        $allowed = [
            'assistance-visa' => 'Assistance Visa - Nos Destinations',
            'dv-lottery-canada' => 'DV Lottery et Entrée Express Canada',
            'reservation' => 'Reservation',
            'passeport' => 'Passeport',
            'assurance-voyage' => 'Assurance Voyage',
            'fret-transfert' => 'Fret & Transfert',
        ];
        $lines = preg_split('/\R+/u', trim($body)) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), static function ($l) {
            return $l !== '';
        }));
        if ($lines === []) {
            return self::pack(self::helpForSection('service'));
        }
        $typeRaw = strtolower(preg_replace('/[^a-z0-9\-]+/i', '-', $lines[0]) ?: '');
        $typeRaw = trim($typeRaw, '-');
        $aliases = [
            'visa' => 'assistance-visa',
            'assistance' => 'assistance-visa',
            'dv' => 'dv-lottery-canada',
            'lottery' => 'dv-lottery-canada',
            'canada' => 'dv-lottery-canada',
            'fret' => 'fret-transfert',
            'transfert' => 'fret-transfert',
            'assurance' => 'assurance-voyage',
        ];
        $type = isset($allowed[$typeRaw]) ? $typeRaw : (string) ($aliases[$typeRaw] ?? '');
        if ($type === '' || !isset($allowed[$type])) {
            return self::pack(
                "⚠️ Type de service inconnu : *" . $lines[0] . "*\n"
                . "Types : " . implode(', ', array_keys($allowed))
            );
        }
        $text = trim(implode("\n", array_slice($lines, 1)));
        if ($text === '') {
            return self::pack("⚠️ Ajoute le texte du service après le type.");
        }
        $d = PfAgentAi::load($cfg, self::AGENT_ID);
        $services = is_array($d['services'] ?? null) ? $d['services'] : [];
        $replaced = false;
        foreach ($services as $i => $s) {
            if (!is_array($s)) {
                continue;
            }
            if ((string) ($s['type'] ?? '') === $type) {
                $services[$i]['text'] = $text;
                $services[$i]['agent'] = self::AGENT_ID;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $services[] = [
                'id' => 'srv_wa_' . substr(bin2hex(random_bytes(5)), 0, 10),
                'type' => $type,
                'text' => $text,
                'agent' => self::AGENT_ID,
            ];
        }
        $d['services'] = PfAgentAi::normalizeServices($services);
        if (!PfAgentAi::save($d, $cfg, self::AGENT_ID)) {
            return self::pack("❌ Échec d’enregistrement du service.");
        }
        return self::pack(
            "✅ */Service-Agence* — service enregistré.\n"
            . "*" . $allowed[$type] . "*"
        );
    }

    private static function answerAdminQuestion(string $text, $cfg): array
    {
        require_once __DIR__ . '/PfAgentAi.php';
        $text = trim($text);
        if ($text === '') {
            return self::pack("⚠️ Pose une question, ou utilise un préfixe `/base`, `/offres-agence`…");
        }

        /* Réponse directe codes CP / dernière offre. */
        $d = PfAgentAi::load($cfg, self::AGENT_ID);
        $offers = PfAgentAi::normalizeOffers($d['offers'] ?? []);
        if (preg_match('/\bCP[-\s]?\d{2,4}[-\s]?\d{2,4}\b/i', $text, $cm)) {
            $want = strtoupper(preg_replace('/\s+/', '', $cm[0]) ?: '');
            $want = preg_replace('/^CP/', 'CP-', $want) ?: $want;
            $want = preg_replace('/CP-?(\d+)[-\s]?(\d+)/', 'CP-$1-$2', $want) ?: $want;
            foreach ($offers as $o) {
                $code = strtoupper(trim((string) ($o['promo_code'] ?? '')));
                if ($code !== '' && ($code === $want || str_replace('-', '', $code) === str_replace('-', '', $want))) {
                    return self::pack(
                        "✅ Offre trouvée pour *" . $code . "* :\n"
                        . trim((string) ($o['text'] ?? ''))
                    );
                }
            }
        }
        if (preg_match('/\b(code|cp|promo|derni[eè]re\s+offre|offre\s+enregistr)/iu', $text) && $offers !== []) {
            $last = $offers[count($offers) - 1];
            $code = trim((string) ($last['promo_code'] ?? ''));
            $snippet = self::titleFromBody((string) ($last['text'] ?? ''));
            if ($code !== '') {
                return self::pack(
                    "✅ Dernière offre enregistrée :\n*" . $snippet . "*\n"
                    . "Code promo : *" . $code . "*"
                );
            }
        }

        try {
            $ask = "[Consultation admin Taylor — réponds seulement avec la base Keyna "
                . "(offres/CP, services, fiches, pages). Sois concise.]\n\n" . $text;
            $result = PfAgentAi::chat(
                [['role' => 'user', 'content' => $ask]],
                $cfg,
                self::AGENT_ID,
                [
                    'language' => 'fr',
                    'channel' => 'whatsapp',
                    'admin_consult' => true,
                ]
            );
            $reply = trim((string) ($result['reply'] ?? ''));
            if ($reply === '') {
                $reply = "Je n’ai pas trouvé cette info dans la base. "
                    . "Enregistre-la avec `/base`, `/offres-agence`, `/page-site` ou `/Service-Agence`.";
            }
            return self::pack($reply);
        } catch (Throwable $e) {
            return self::pack("❌ Consultation impossible : " . $e->getMessage());
        }
    }

    private static function setMetaBaPause(bool $pause, $cfg): array
    {
        if (!is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
            return self::pack("⚠️ Module Meta indisponible.");
        }
        require_once __DIR__ . '/PfWhatsAppMeta.php';
        if (!class_exists('PfWhatsAppMeta', false)) {
            return self::pack("⚠️ Module Meta indisponible.");
        }
        /* Pause désactivée : Keyna doit toujours répondre sur le numéro Cloud API. */
        try {
            if (method_exists('PfWhatsAppMeta', 'forceResumeKeyna')) {
                PfWhatsAppMeta::forceResumeKeyna();
            } else {
                $store = PfWhatsAppMeta::loadStore();
                $store['meta_ba_pause_keyna'] = false;
                $store['meta_ba_pause_at'] = date('c');
                $store['keyna'] = true;
                PfWhatsAppMeta::saveStore($store);
            }
        } catch (Throwable $e) {
            return self::pack("❌ " . $e->getMessage());
        }
        if ($pause) {
            return self::pack(
                "✅ Pause refusée : Keyna reste *active* sur le numéro Cloud API.\n"
                . "La pause Meta Business Agent est désactivée pour ne plus couper Keyna."
            );
        }
        return self::pack(
            "✅ Keyna *réactivée* sur WhatsApp Cloud API.\n"
            . "Elle répond à nouveau sur le numéro lié (ex. +1 206 336 3620)."
        );
    }

    private static function titleFromBody(string $body): string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', $body));
        if (function_exists('mb_substr')) {
            $line = mb_substr($line, 0, 80, 'UTF-8');
        } else {
            $line = substr($line, 0, 80);
        }
        return $line !== '' ? $line : 'Maj WhatsApp ' . date('Y-m-d H:i');
    }

    /** Retire caractères invisibles WhatsApp (ZWSP, BOM, etc.). */
    private static function stripInvisible(string $s): string
    {
        $s = (string) preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00A0}\x{202A}-\x{202E}\x{2060}]/u', '', $s);
        return trim($s);
    }

    private static function normalizeEmailInput(string $email): string
    {
        $email = self::stripInvisible($email);
        $email = preg_replace('/^mailto:/i', '', $email) ?: $email;
        $email = preg_replace('/^(e-?mails?|courriel)\s*[:\-]\s*/iu', '', $email) ?: $email;
        return strtolower(trim($email));
    }

    private static function normalizePasswordInput(string $password): string
    {
        $password = self::stripInvisible($password);
        $password = preg_replace('/^(mot\s*de\s*passe|password|mdp|pass)\s*[:\-]\s*/iu', '', $password) ?: $password;
        return trim($password);
    }

    /**
     * Comparaison forcée avec les identifiants agence (tolère espaces / tirets WhatsApp).
     */
    private static function credentialsMatch(string $email, string $password): bool
    {
        $email = self::normalizeEmailInput($email);
        $password = self::normalizePasswordInput($password);
        $passCompact = preg_replace('/\s+/', '', $password) ?: $password;

        $emailOk = hash_equals(strtolower(self::DEFAULT_EMAIL), $email);
        $want = self::DEFAULT_PASSWORD; /*  */
        $passOk = hash_equals($want, $password)
            || hash_equals($want, $passCompact)
            || hash_equals('T@yler 1102', $password)
            || hash_equals(strtolower($want), strtolower($passCompact));

        return $emailOk && $passOk;
    }

    /** @return array{email:string,password:string} */
    private static function parseCredentials(string $text): array
    {
        $text = self::stripInvisible($text);
        $lines = preg_split('/\R+/u', $text) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            $line = self::stripInvisible((string) $line);
            $line = preg_replace('/^\d+[\).\-\:\s]+/', '', $line) ?: $line;
            $line = trim($line);
            if ($line !== '') {
                $clean[] = $line;
            }
        }

        $email = '';
        $password = '';

        /* Cherche l’e-mail partout dans le message. */
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m)) {
            $email = $m[0];
        }

        if ($email !== '') {
            foreach ($clean as $line) {
                if (stripos($line, '@') !== false) {
                    continue;
                }
                $candidate = self::normalizePasswordInput($line);
                if ($candidate !== '') {
                    $password = $candidate;
                    break;
                }
            }
            if ($password === '' && preg_match(
                '/' . preg_quote($email, '/') . '\s+(\S.+)$/iu',
                $text,
                $m2
            )) {
                $password = self::normalizePasswordInput($m2[1]);
            }
        } elseif (count($clean) >= 2) {
            $email = $clean[0];
            $password = $clean[1];
        }

        return [
            'email' => self::normalizeEmailInput($email),
            'password' => self::normalizePasswordInput($password),
        ];
    }

    private static function normalizeCode(string $text): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $text));
    }

    private static function isTrigger(string $text): bool
    {
        /* WhatsApp envoie parfois KEY‐1102 (tiret unicode) → A-Z0-9 seulement. */
        $norm = self::normalizeCode($text);
        if ($norm === '' || self::isOffTrigger($text)) {
            return false;
        }
        return $norm === 'KEY1102'
            || $norm === 'KEYNA1102'
            || $norm === 'ADMINKEY1102'
            || $norm === 'KEYNAADMIN1102';
    }

    private static function isOffTrigger(string $text): bool
    {
        $norm = self::normalizeCode($text);
        return $norm === 'KEY1102OFF'
            || $norm === 'KEYNA1102OFF'
            || $norm === 'KEY1102STOP'
            || $norm === 'KEYNAOFF';
    }

    private static function sessionActive(array $session): bool
    {
        $phase = (string) ($session['phase'] ?? '');
        if (!in_array($phase, ['await_credentials', 'await_otp', 'admin'], true)) {
            return false;
        }
        return (int) ($session['expires_at'] ?? 0) >= time();
    }

    /** @return array{ok:bool,reply:string,ui:array,handoff:?array,farewell:bool,admin:bool} */
    private static function pack(string $reply): array
    {
        return [
            'ok' => true,
            'reply' => $reply,
            'ui' => [],
            'handoff' => null,
            'farewell' => false,
            'admin' => true,
        ];
    }

    private static function generateOtp(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private static function digits(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?: '';
    }

    private static function verifyPassword(string $plain, string $hash): bool
    {
        if ($hash === '' || $plain === '') {
            return false;
        }
        if (strpos($hash, '$2') === 0 || strpos($hash, '$argon') === 0) {
            return password_verify($plain, $hash);
        }
        return hash_equals($hash, hash('sha256', $plain));
    }

    private static function sendOtpEmail(string $email, string $code): bool
    {
        $mailLib = __DIR__ . '/PfMail.php';
        if (!is_file($mailLib)) {
            return false;
        }
        require_once $mailLib;
        if (!class_exists('PfMail', false)) {
            return false;
        }
        $subject = 'Paisible Fly — code admin Keyna';
        $html = '<p>Bonjour Taylor,</p><p>Code OTP mode admin WhatsApp Keyna :</p>'
            . '<p style="font-size:28px;font-weight:bold;letter-spacing:4px;">'
            . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p>Valable 10 minutes.</p>';
        try {
            if (method_exists('PfMail', 'sendHtml')) {
                PfMail::sendHtml($email, 'Taylor', $subject, $html, []);
                return true;
            }
            if (method_exists('PfMail', 'createMailer')) {
                $m = PfMail::createMailer();
                $m->clearAddresses();
                $m->addAddress($email, 'Taylor');
                $m->Subject = $subject;
                $m->isHTML(true);
                $m->Body = $html;
                $m->AltBody = 'Code OTP admin Keyna : ' . $code . ' (10 min)';
                $m->send();
                return true;
            }
        } catch (Throwable $e) {
            return false;
        }
        return false;
    }

    /** @return array{email:string,password_hash:string} */
    private static function authConfig($cfg): array
    {
        $path = self::authPath($cfg);
        $email = self::DEFAULT_EMAIL;
        $row = [];
        if (is_file($path)) {
            $decoded = json_decode((string) @file_get_contents($path), true);
            if (is_array($decoded)) {
                $row = $decoded;
            }
        }
        $ver = (int) ($row['auth_version'] ?? 0);
        $hash = (string) ($row['password_hash'] ?? '');
        if ($hash === '' || $ver < self::AUTH_VERSION || strcasecmp((string) ($row['email'] ?? ''), $email) !== 0) {
            $hash = password_hash(self::DEFAULT_PASSWORD, PASSWORD_DEFAULT);
            self::writeJson($path, [
                'email' => $email,
                'password_hash' => $hash,
                'auth_version' => self::AUTH_VERSION,
                'trigger' => self::TRIGGER,
                'trigger_off' => self::TRIGGER_OFF,
                'otp_channel' => 'email',
                'updated_at' => date('c'),
            ]);
        }
        return [
            'email' => $email,
            'password_hash' => $hash,
        ];
    }

    /** @return array<string,mixed>|null */
    private static function getSession(string $phone, $cfg): ?array
    {
        if ($phone === '') {
            return null;
        }
        $all = self::loadSessions($cfg);
        $row = $all[$phone] ?? null;
        if (!is_array($row)) {
            return null;
        }
        if ((int) ($row['expires_at'] ?? 0) < time()) {
            unset($all[$phone]);
            self::saveSessions($all, $cfg);
            return null;
        }
        return $row;
    }

    /** @param array<string,mixed> $session */
    private static function putSession(string $phone, array $session, $cfg): void
    {
        if ($phone === '') {
            return;
        }
        $all = self::loadSessions($cfg);
        $session['phone'] = $phone;
        $session['updated_at'] = date('c');
        $all[$phone] = $session;
        self::saveSessions($all, $cfg);
    }

    private static function clearSession(string $phone, $cfg): void
    {
        $all = self::loadSessions($cfg);
        unset($all[$phone]);
        self::saveSessions($all, $cfg);
    }

    /** @return array<string,array<string,mixed>> */
    private static function loadSessions($cfg): array
    {
        $path = self::sessionsPath($cfg);
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) @file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string,array<string,mixed>> $all */
    private static function saveSessions(array $all, $cfg): void
    {
        $now = time();
        foreach ($all as $k => $row) {
            if (!is_array($row) || (int) ($row['expires_at'] ?? 0) < $now) {
                unset($all[$k]);
            }
        }
        self::writeJson(self::sessionsPath($cfg), $all);
    }

    private static function authPath($cfg): string
    {
        return self::generatedRoot($cfg) . '/keyna-admin-auth.json';
    }

    private static function sessionsPath($cfg): string
    {
        return self::generatedRoot($cfg) . '/keyna-admin-sessions.json';
    }

    private static function generatedRoot($cfg): string
    {
        if (is_file(__DIR__ . '/PfAgentAi.php')) {
            require_once __DIR__ . '/PfAgentAi.php';
            if (class_exists('PfAgentAi', false) && method_exists('PfAgentAi', 'generatedDir')) {
                $dir = PfAgentAi::generatedDir($cfg);
                if (is_string($dir) && $dir !== '') {
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0755, true);
                    }
                    return rtrim(str_replace('\\', '/', $dir), '/');
                }
            }
        }
        $dir = dirname(__DIR__) . '/generated';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return rtrim(str_replace('\\', '/', $dir), '/');
    }

    /** @param mixed $data */
    private static function writeJson(string $path, $data): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json !== false) {
            @file_put_contents($path, $json, LOCK_EX);
        }
    }
}
