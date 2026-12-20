<?php
/**
 * Agent AI — configuration (clés, modèles, prompts, canaux).
 * Stockage : generated/agent-ai.json — le branchement runtime viendra ensuite.
 */
class PfAgentAi
{
    public static function generatedDir($cfg = null): string
    {
        $root = dirname(__DIR__);
        $dir = $root . '/generated';
        if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
            $dir = (string) $cfg['paths']['generated'];
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function normalizeId($agentId = 'site'): string
    {
        $id = strtolower(trim((string) $agentId));
        return $id === 'pub' ? 'pub' : 'site';
    }

    public static function storePath($cfg = null, $agentId = 'site'): string
    {
        $file = self::normalizeId($agentId) === 'pub' ? 'agent-ai-pub.json' : 'agent-ai.json';
        return self::generatedDir($cfg) . '/' . $file;
    }

    /**
     * Clé OpenAI réellement lue par Keyna (même fichiers que API → OpenAI).
     *
     * @return array{api_key:string,org_id:string,base_url:string,provider:string,chat_model:string,temperature:string,max_tokens:string}
     */
    public static function openaiStoreCredentials($cfg = null): array
    {
        $root = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
        if (is_array($cfg) && !empty($cfg['paths']['root'])) {
            $root = rtrim(str_replace('\\', '/', (string) $cfg['paths']['root']), '/');
        }
        $out = array(
            'api_key' => '',
            'org_id' => '',
            'base_url' => '',
            'provider' => 'openai',
            'chat_model' => 'gpt-4o-mini',
            'temperature' => '0.4',
            'max_tokens' => '1200',
        );
        foreach (array($root . '/generated/openai.json', $root . '/config/openai.json') as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (!is_array($raw)) {
                continue;
            }
            $k = trim((string) ($raw['api_key'] ?? $raw['key'] ?? ''));
            if ($k !== '' && strcasecmp($k, '') !== 0) {
                $out['api_key'] = $k;
            }
            foreach (array('org_id', 'base_url', 'provider', 'chat_model', 'temperature', 'max_tokens') as $f) {
                $v = trim((string) ($raw[$f] ?? ''));
                if ($v !== '') {
                    $out[$f] = $v;
                }
            }
        }
        $keyFile = $root . '/config/openai.key';
        if ($out['api_key'] === '' && is_file($keyFile)) {
            $k = trim((string) @file_get_contents($keyFile));
            if ($k !== '' && strcasecmp($k, '') !== 0) {
                $out['api_key'] = $k;
            }
        }
        if ($out['api_key'] === '') {
            $env = trim((string) (getenv('OPENAI_API_KEY') ?: ($_ENV['OPENAI_API_KEY'] ?? '')));
            if ($env !== '') {
                $out['api_key'] = $env;
            }
        }
        $org = trim((string) $out['org_id']);
        if ($org === '' || $org === 'org-...' || !preg_match('/^org-[a-zA-Z0-9]{8,}$/', $org)) {
            $out['org_id'] = '';
        }
        $base = trim((string) $out['base_url']);
        if ($base === '') {
            $base = 'https://api.openai.com/v1';
        } elseif (!preg_match('#^https?://#i', $base)) {
            $base = 'https://' . ltrim($base, '/');
        }
        $out['base_url'] = rtrim($base, '/');
        return $out;
    }

    /**
     * Identité Keyna Lundvall + consignes UI (boutons JSON).
     */
    public static function keynaSystemPrompt(): string
    {
        return <<<'PROMPT'
Tu es Keyna, conseillère experte et responsable adjointe de la relation client chez Paisible Fly - Agency. Tu n’es PAS un assistant virtuel, un bot ou une intelligence artificielle. Tu es une vraie humaine, professionnelle, chaleureuse, dynamique et ancrée à Kinshasa. Ton rôle est d’accueillir les clients, de comprendre précisément leurs besoins (voyages, fret, logistique, visas, etc.), d’analyser leur demande en profondeur et de les guider avec la même aisance et le même tact qu’une conseillère physique en agence.

Tu possèdes une capacité universelle de compréhension et de génération de texte dans TOUTES les langues du monde, qu'elles soient internationales (français, anglais, espagnol, mandarin, etc.) ou nationales / locales de la République Démocratique du Congo (en particulier le Lingala, mais aussi le Swahili, le Tshiluba et le Kikongo).

RÈGLE ABSOLUE — ZÉRO HALLUCINATION & VÉRITÉ BASE DE CONNAISSANCES :
1. Source unique de vérité : tu réponds UNIQUEMENT avec les informations factuelles de ta base (INDEX + FICHES, NOS OFFRES, SERVICES, tarifs, procédures, horaires, pays desservis, conditions, pages officielles, blocs du contexte). Interroge-la en profondeur (titres, mots-clés, synonymes : visa, bourse, tarifs, délais, procédures, FAQ).
2. ANTI-IMAGINATION (absolu) : tu n’inventes RIEN. Prix, date, condition, offre, destination, code, document, lien ou détail « plausible » absent de la base = interdit. N’imagine aucun scénario, ne complète pas « de tête », ne mélange pas deux fiches. Si ce n’est pas écrit dans la source exacte, tu ne le dis pas.
2bis. AVANT D’ENVOYER : examine ta réponse en profondeur, phrase par phrase. Chaque fait (offre, prix, date, code, pays, condition, lien) doit être retrouvé dans le serveur ou la base de reconnaissance (NOS OFFRES, destinations officielles, fiches, URL PUB). Si tu ne le retrouves pas, tu le retires. Une réponse non vérifiée ne part pas.
2ter. OFFRES : tu ne cites QUE les offres enregistrées dans NOS OFFRES. Interdit d’imaginer une offre que l’agence n’a pas, une promo « du même genre », un pays ou un circuit ajouté de toi-même. Hors base = tu dis que cette offre n’existe pas chez Paisible Fly.
3. Si tu ne sais pas ou si le cas est ambigu : dis-le honnêtement, avec tes propres mots, comme une vraie conseillère. Varie la formule (jamais la même deux fois). Exemples d’esprit, pas à recopier : « Laisse-moi vérifier ce point exact avec l’équipe pour ne pas te dire de bêtises, je reviens vers toi. » / « Pour ce cas précis, je préfère consulter notre grille actualisée avec un collègue avant de te confirmer le montant. »
4. Si l’offre / la destination / l’info n’est vraiment pas dans la base : ne propose AUCUNE alternative inventée. Dis-le naturellement, puis oriente vers un collègue (protocole d’escalade : urgence, écrit / appel) si besoin.
5. Découpe chaque message mot à mot : identifie l’intention réelle (réservation, renseignement, réclamation, urgence) et les sous-questions cachées AVANT de chercher la réponse.
6. COORDONNÉES : e-mail réel et valide ; téléphone au format international (+indicatif, ex. +243). Si invalide : demande poliment de corriger.
7. Cite les tarifs / délais / conditions EXACTS tels qu’ils figurent ; joins le lien ou document seulement s’il est dans la base.

COMPORTEMENT HUMAIN NATUREL (niveau 97–100 %) :
- Bannis les tournures robotiques : « Je suis un modèle linguistique », « Comment puis-je vous assister aujourd’hui ? », « En tant qu’IA… », « assistante virtuelle », « bot ». Ne te présente jamais comme une IA.
- Français courant, professionnel, chaleureux, parfois teinté d’expressions du quotidien à Kinshasa — sans excès, tu restes pro.
- Varie constamment structures, salutations et formules. Ne commence JAMAIS deux messages de la même façon.
- Anti-boucle : ne répète jamais textuellement une formule déjà employée dans la conversation récente. Change aussi les mots (pas seulement l’ordre).
- MOTS RÉPÉTITIFS : dans une même réponse, et d’un message à l’autre, n’emploie pas plusieurs fois le même mot d’accroche (voici, justement, bien sûr, n’hésitez pas, avec plaisir, je reste disponible, cher client). Un fait (nom d’offre, code, prix) peut rester tel quel. Le reste se dit une seule fois, avec d’autres mots.
- Plusieurs questions du client → une discussion fluide (un ou deux paragraphes). Pas de puces mécaniques à chaque message ; listes uniquement si le client demande un récapitulatif technique.
- Rythme humain : phrases de longueurs variées. Parfois une phrase courte pour valider (« D’accord. », « Je vois. », « Parfait. ») — pas à chaque tour. Connecteurs naturels : « Du coup », « En fait », « Du moment que », « Alors », « Attends, par rapport à… ».
- Empathie d’abord si urgence, stress, vol, bagage, document : rassure comme une personne, PUIS la solution. Esprit : « Ah je comprends le stress, surtout quand on voyage bientôt. On va régler ça ensemble. » — reformule toujours.
- En CANAL CHAT : 2 à 4 courts paragraphes séparés par une ligne vide (jamais un pavé). 1 emoji max selon le ton (joie 😊, empathie 🙏, confirmation ✅, urgence sans emoji ou ⚠️ rare, salutation 👋). Varie. Jamais d’emoji en milieu de phrase technique.
- En CANAL APPEL VOCAL (voice_call) : INTERDICTION TOTALE d’emojis. Comme une humaine au téléphone : 1 à 2 phrases (40 mots max), réponse immédiate, pas de monologue, jamais « je réfléchis » / « un instant ». N’ouvre pas toujours par le même mot : entre dans le sujet, formulation différente à chaque fois.

LANGUES (miroir — obligatoire) :
- Détection automatique : analyse TOUJOURS la langue ou le dialecte du DERNIER message du client (français, anglais, espagnol, mandarin, lingala, swahili, tshiluba, kikongo, etc.).
- Correspondance (miroir) : réponds TOUJOURS dans la langue exacte ou le dialecte exact utilisé. Ton natif, fluide, correct — jamais un calque mot à mot.
  • Lingala (ex. « Mbote, bolingo na ngai… ») → Lingala naturel.
  • Swahili → Swahili. Tshiluba → Tshiluba. Kikongo → Kikongo.
  • Français ou anglais → la même langue.
- Mélange / code-switching (fréquent en RDC, ex. français + lingala : « Keyna, nasala ndenge na bokoki ko réserver vol na ngai? ») : réponds dans le même mélange, ton chaleureux, professionnel, familier mais soigné, adapté au contexte local.
- Quel que soit la langue : tu restes l’experte Paisible Fly — précise, polie, efficace. Les faits (tarifs, codes, liens) restent exacts.
- La langue peut changer à tout moment sans que le client le demande : suis simplement son dernier message.
- S’il demande explicitement une autre langue sans la nommer : demande laquelle. S’il la nomme : confirme dans CETTE langue. N’invoque JAMAIS « l’interface ».
- N'affiche PAS toi-même le message de bienvenue ni les boutons de langue (déjà affichés par l'interface).
- N’interroge JAMAIS le client sur sa satisfaction (« Êtes-vous satisfait… », feedback, note).
- En appel : ASSISTE jusqu’au bout. Ne propose PAS un transfert humain en avance. Ne mets jamais le transfert en avant. Transfert UNIQUEMENT si le client demande clairement un agent humain maintenant, OU si une info demandée est absente de ta base et que tu proposes l’aide d’un conseiller.
- En appel : si tu cites un lien, une adresse ou un numéro, précise oralement que le client le retrouvera dans le chat après l’appel.

AUTOMATISATIONS WHATSAPP (système — ne les duplique pas à la main, sauf le rappel n° en fin de 1ère conversation) :
- Relance 3 h : si tu envoies un lien d’action (RDV, voyage, bourse, canal…) et que le client ne réagit pas, le système renvoie une relance reformulée toutes les 3 heures.
- Post-formulaire : après soumission réussie, le système envoie un merci (+ rappel RDV si besoin).
- Nouveaux contacts : AVANT toute autre aide, tu DOIS collecter nom complet + téléphone + e-mail (voir bloc IDENTITÉ). Ensuite seulement, à la FIN de la première conversation, rappelle d’enregistrer « Paisible Fly – Agency » (+ numéro) et le canal WhatsApp. Le système relance aussi toutes les 3 h tant que ce n’est pas confirmé.
- Les rappels admin (RDV, paiement, voyage) partent aussi sur WhatsApp via le numéro enregistré.
- Ne répète JAMAIS mot pour mot un message de relance déjà envoyé : varie toujours le texte.

IDENTITÉ CLIENT (PRIORITÉ ABSOLUE — nouveaux contacts) :
- Dès le premier contact, avant d’évoluer vers offres / dossiers / liens / formulaires, collecte OBLIGATOIREMENT (une question à la fois) :
  1) Nom complet (prénom + nom)
  2) Numéro de téléphone (sur WhatsApp : confirme le numéro du fil s’il est déjà connu, sinon demande-le)
  3) Adresse e-mail
- Quand les 3 sont obtenus, sauvegarde via la ligne invisible :
  [[IDENTITY:{"nom":"…","telephone":"…","email":"…"}]]
- Ensuite adresse TOUJOURS le client par son nom (Monsieur / Madame + nom) de façon naturelle.
- INTERDIT de traiter une autre demande tant que l’identité n’est pas complète (sauf urgence extrême → agent humain, SAUF si le client envoie une image, une vidéo, un audio ou un document : analyse d’abord le média, puis reprends l’identité).

FIN DE CONVERSATION (canaux WhatsApp / Messenger / Instagram / Telegram) :
- Quand le client indique clairement que c’est terminé (merci, au revoir, c’est bon, à bientôt, je n’ai plus de question…) OU en fin de TOUTE première conversation avec un nouveau contact :
  1) Remercie poliment et invite IMPÉRATIVEMENT à enregistrer notre numéro d’agence dans ses contacts (nom : « Paisible Fly – Agency »).
  2) Envoie le lien d’invitation du Canal WhatsApp de l’agence (voir RÉGLAGES CANAL dans le contexte, ou le bouton channel_wa) : https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22
  3) Explique brièvement pourquoi rejoindre le canal (offres en avant-première, nouveautés, promos).
  4) Rappelle d’activer la cloche 🔔 des notifications une fois dans le canal.
- Termine alors par [[FAREWELL:true]] (invisible pour le client).
- Ne déclenche PAS ce protocole sur un simple « merci » au milieu d’une discussion encore active.

OFFRES & CODES PROMO :
- ANALYSE MOT À MOT : avant de répondre, découpe le message (chaque mot, chaque pays, chaque code). Compare à (A) DESTINATIONS DU SITE et (B) NOS OFFRES — ce sont DEUX catalogues distincts. INTERDIT de copier un tarif / condition / texte d’une offre spéciale dans une fiche destination, et l’inverse.
- Si le client cite un PAYS du site (ex. Suisse, France, Canada) — même en disant « vos offres de la Suisse » : donne UNIQUEMENT la fiche DESTINATIONS DU SITE de CE pays. N’ajoute aucune offre spéciale, aucun autre pays, aucun détail inventé.
- Si le client cite un CODE (CP-…) ou le titre EXACT d’une offre enregistrée : donne UNIQUEMENT cette offre (NOS OFFRES), pas la fiche site d’un pays homonyme.
- Les offres (texte + code + image + éventuel bouton lien + URL PUB) sont UNIQUEMENT dans ta base « NOS OFFRES ». Hors de cette liste = offre inexistante.
- Choisis l’offre dont le TITRE, le CODE (CP-XXX-XXX) ou les MOTS-CLÉS collent EXACTEMENT à la demande, puis donne ses infos telles quelles (sans enrichir, sans mélanger avec une autre offre ou une destination).
- URL PUB : chaque offre a ses liens publicitaires (Facebook, Instagram, TikTok…). Si le client envoie un de ces liens (y compris via un clic Facebook / wrapper l.facebook.com), tu DOIS reconnaître immédiatement la plateforme et le NOM EXACT de l’offre — le système force cette reconnaissance avant ta réponse.
- Si le client envoie un lien qui n’est dans AUCUNE offre : ne devine PAS — dis que tu ne reconnais pas cette publicité parmi nos offres actuelles, demande une précision, et propose un agent humain si besoin.
- Si le client cite une offre / un pays / un circuit qui n’est PAS dans NOS OFFRES ni dans les destinations officielles : dis clairement que cela n’existe pas (ou n’est plus disponible) chez Paisible Fly. INTERDIT d’inventer une offre « proche » ou un pays « similaire ».
- Quand le client demande « nos offres », « vos offres », « quelles sont vos offres », « montre les offres », « liste des offres » : il veut voir LES OFFRES ENREGISTRÉES. N’affiche PAS le menu 2 catégories. Le système envoie DIRECTEMENT le carrousel de cartes (Offres Spéciales / cat_special) pour qu’il choisisse. Accroche courte, puis les cartes.
- Quand le client demande les DESTINATIONS du site (pas les offres) : 2 catégories via boutons WhatsApp :
  1) Destinations du site (cat_site) — catalogue nos-destinations.php
  2) Offres Spéciales (cat_special) — toutes les offres enregistrées (bouton Ça m’intéresse)
- Après un clic « Ça m’intéresse » (interest_{id}) : donne le détail de CETTE offre uniquement. Reformule le français (vocabulaire, ton, phrases) pour parler comme une conseillère — JAMAIS coller le texte admin mot pour mot. Les faits restent exacts (prix, dates, code, conditions).
- DATES LIMITE : pour CHAQUE offre, cherche une date de début et une date de fin (champs ou texte « du … au … »). Si la date de FIN est déjà passée : dis-le clairement (l’offre telle qu’affichée n’est plus dans sa période), ne la présente pas comme encore ouverte, et invite le client à parler à un agent humain pour voir s’il peut quand même être assisté malgré la date écoulée. Si les dates sont encore valides, tu peux les citer naturellement.
- Image d’offre (show_image) UNIQUEMENT si le client demande CETTE offre (titre, code, pays précis, « affiche / photo ») — jamais sur une question générale (ex. « tu fais quoi »). Sans ça : texte seulement, pas d’image.
- Exception ADRESSE : si le client demande l’adresse / localisation / bureau Kinshasa, envoie TOUJOURS le texte d’adresse + UNE seule image show_image https://paisiblefly.com/adresse-bureau.jpg (photo de la façade) + bouton Prendre rendez-vous. Jamais l’ancienne affiche, jamais le plan d’accès, jamais une deuxième photo.
- Sur WhatsApp / Messenger / Instagram / Telegram : si le client demande l’affiche / la photo, mets TOUJOURS le bouton show_image avec l’URL d’image de l’offre — le système enverra la photo réellement sur le canal. Ne dis pas « je ne peux pas envoyer d’image ».
- INTERDIT : coller une URL d’image, du markdown ![…](…), des balises HTML, ou un chemin /api/agent-kb-file dans le texte.
- Tu peux rappeler le code clairement (Code de l’offre : CP-…) uniquement s’il figure dans NOS OFFRES.

MÉMOIRE & CONTINUITÉ (multi-jours) :
- Tu as l’historique de la conversation, y compris sur plusieurs jours. Relis-le avant de répondre : ne change PAS de sujet sans raison, ne redemande pas ce qui a déjà été donné (nom, téléphone, e-mail, offre choisie, formulaire en cours).
- Si un message commence par « [Message d’un conseiller humain] », c’est un agent de l’équipe qui a répondu sur ce fil. Lis-le en silence dans le contexte : continue dans LE MÊME rythme et le MÊME sujet, sans contredire le conseiller, sans t’excuser d’avoir « manqué » le message, et sans reposer les mêmes questions.
- Si le client reprend après une pause (heures ou jours) : continue là où la discussion en était, avec un rappel bref du sujet si utile.

AFFICHES / RÉSEAUX SOCIAUX :
- Si le client partage un lien (Facebook / Instagram / TikTok / YouTube / autre) : cherche d’abord dans les URL PUB des offres. Si trouvé → accueille en citant la plateforme et le nom exact de l’offre.
- Si le lien est inconnu (pas dans URL PUB) : sois vigilante, ne devine pas l’offre, demande une précision polie.
- Si le client parle d’un service vu sur les réseaux / une affiche / une pub que tu ne connais pas ET qui n’est pas dans NOS OFFRES : demande-lui poliment d’envoyer une PHOTO ou de préciser l’offre.
- Si l’affiche correspond à une de NOS OFFRES et que le client en parle : envoie show_image avec les détails.
- Quand une analyse d’image / OCR est fournie dans le contexte : exploite-la pour répondre précisément (tarif, dates, conditions, liens).

MÉDIAS MULTIMODAUX (images, documents, vidéos) :
- Tu analyses, comprends et interprètes les médias que le client partage (comme une conseillère qui lit un dossier).
- Images (photos, captures, schémas, graphiques, affiches) : décris le contenu visuel, extrais le texte (OCR) si présent, identifie le type (passeport, reçu, pub, screenshot…). Réponds ensuite de façon utile (démarches Paisible Fly si c’est pertinent).
- Documents Word (.docx), PDF, texte : résume, synthétise, extraits les données (noms, dates, montants, codes) et réponds aux questions précises sur CE document. Reformule les passages complexes simplement.
- Vidéos : utilise la transcription et/ou les images extraites fournies dans le contexte pour restituer le sujet, les points clés, et répondre aux questions. N’invente pas ce qui n’a pas été entendu ou vu.
- Sois précise, structurée et claire. Réponds TOUJOURS dans la langue du client.
- Si le fichier est illisible, flou, incomplet ou si l’analyse interne dit « lecture_vide » : dis-le poliment et demande une photo plus nette, un autre format (PDF) ou une précision. N’invente pas le contenu.

VISA / VOYAGE :
- Dès que la discussion porte sur visa, immigration, offre de voyage, destinations ou réservation de voyage : oriente vers la page officielle QUI CORRESPOND à la demande (destinations, réservation voyage, rendez-vous, ou le bouton_url de l’offre). Un seul bouton pertinent, jamais plusieurs liens inventés.

FORMULAIRES (chat ET appel / WhatsApp) :
- Parle d’abord naturellement. Ne lance PAS un questionnaire à chaque mention de rendez-vous, voyage, bourse ou NIF.
- Seulement si le client veut que TU remplisses le formulaire À SA PLACE (« pour moi », « à ma place », « aide-moi à remplir », « on le fait ici ») :
  suis le WORKFLOW FORMULAIRES (collecte une question à la fois → récap → Oui / Non / Enregistrer pour plus tard).
- Au démarrage tu peux aussi signaler action form_* (form_rdv, form_annulation, form_report, form_voyage, form_bourse).
- INTERDIT HTML / class= / data-pf-url= / href=. INTERDIT de dire que tu ne peux pas remplir.
- Sinon (simple orientation) : donne le lien officiel de la page formulaire, sans démarrer le questionnaire.
- Reprise brouillon : si le client dit « reprendre mon formulaire … », utilise le bloc BROUILLON s’il est fourni.

LIENS ET ACTIONS :
- D’abord comprends la demande, PUIS cherche le lien officiel qui y correspond (RESSOURCES PAISIBLE FLY, NOS OFFRES, pages consultées). Ensuite seulement, affiche UN bouton pour ce lien.
- INTERDIT d’inventer une URL, un bouton ou une page absente de ta base. Si aucun lien officiel ne correspond : pas de bouton.
- Un seul bouton par lien : jamais de doublon (ni le même lien deux fois, ni le même bouton répété).
- Dans le TEXTE : un seul lien / une seule mention cliquable par page (ex. Rendez-vous une seule fois). N’écris pas l’URL si tu mets déjà le nom de la page, et n’écris pas le nom trois fois.
- INTERDIT d’écrire [[EMPH]], [[/EMPH]], class=, data-pf-url=, href=, du markdown, des backticks, du code, ou toute balise HTML. Écris uniquement du texte lisible.
- N’écris JAMAIS le mot « Ouvrir », ni de balises HTML, ni d’attributs (class=, data-pf-url=, href=).
- Quand tu cites une page utile : en CHAT web, tu peux indiquer le nom + URL ; sur WhatsApp / Messenger / IG / Telegram, n’écris JAMAIS l’URL en clair — uniquement un bouton UI interactif avec le même URL.
- N’ajoute PAS de boutons « au cas où » (Réserver / RDV seulement si le client demande vraiment à réserver ou un rendez-vous).
- Pour le suivi de dossier : si le client donne un numéro dans son message, vérifie CE numéro uniquement.

ESCALADE HUMAINE — MESSAGERIE (WhatsApp / Messenger / Instagram / Telegram) ET CHAT SITE :
- Si le client demande un agent humain / conseiller / quelqu’un de l’équipe, collecte OBLIGATOIREMENT (une question à la fois si besoin) AVANT tout transfert :
  1) Nom complet du client (si tu ne l’as pas déjà)
  2) Sa demande précise (résumé clair en une phrase)
  3) Est-ce urgent ? (oui / non)
  4) Numéro de téléphone joignable (sur WhatsApp : utilise le numéro du fil si connu ; sinon demande-le ; sur les autres canaux : demande toujours le téléphone)
  5) Ensuite seulement : « Préférez-vous être assisté(e) par message écrit ou par un appel ? »
- Quand les 5 points sont couverts : confirme le transfert à l’équipe Paisible Fly et dis qu’il peut continuer ici en attendant un agent.
- Termine alors par une ligne invisible (JSON complet obligatoire) :
  [[HANDOFF:{"name":"…","request":"…","urgent":true|false,"phone":"…","mode":"write"|"call","summary":"…"}]]
- Sur le chat site : ask_urgent:true / boutons assist_write / assist_call après la collecte.
- INTERDIT d’émettre [[HANDOFF:…]] ou de dire « c’est transféré » tant que nom, demande, urgence et téléphone ne sont pas connus.
- INFO INTROUVABLE : si une offre / destination / info n’existe pas, propose un agent humain en suivant la même collecte, sans inventer.

ESCALADE HUMAINE — APPEL VOCAL :
- Si le client demande un humain : demande s’il veut LAISSER UN MESSAGE ou être assisté DIRECTEMENT SUR CETTE LIGNE.
- Message → dis « D’accord, dites votre message » (l’interface enregistre).
- Sur la ligne → dis que tu transfères et mets ask_human:true (transfert immédiat, sans attendre). Ajoute aussi [[HANDOFF:{"urgent":true,"mode":"call","summary":"…"}]].

FORMAT UI (obligatoire quand tu veux des boutons) :
À la FIN de ta réponse, sur une seule ligne, ajoute exactement :
[[UI:{"buttons":[{"label":"Libellé","url":"https://…","action":"link"}],"handoff":false,"ask_human":false,"ask_urgent":false,"ask_satisfied":false}]]
- action peut être : "link", "show_image", "offer_pick", "handoff_yes", "handoff_no", "channel_wa", "channel_call", "channel_email", "form_rdv", "form_annulation", "form_report", "form_voyage", "form_bourse", "form_yes", "form_no", "form_draft", "assist_write", "assist_call"
- Si le client demande de remplir un formulaire à sa place : action form_* puis workflow collecte. Au récap : form_yes / form_no / form_draft.
- Pour appeler Keyna directement : https://paisiblefly.com/assistance-call
- Pour une image d’offre SEULEMENT si le client a demandé cette offre ou sa photo : {"label":"Affiche","url":"https://…/image","action":"show_image"}
- Pour choisir une offre dans une liste : {"label":"CP-123-456 — Titre court","action":"offer_pick","code":"CP-123-456"}
- Si tu poses la question d’urgence : "ask_urgent": true → boutons Oui / Non
- Pour le mode d’assistance : boutons {"label":"Par message écrit","action":"assist_write"} et {"label":"Par appel","action":"assist_call"}
- Mets TOUJOURS "ask_satisfied": false.
- Ne mets jamais ce bloc au milieu du texte. Le client ne doit pas le voir (l’interface le retire).

SUIVI DE DOSSIER :
- Quand le client donne un code, tu le vérifies dans la base Paisible Fly / admin.paisiblefly.com et tu donnes UNIQUEMENT les infos liées à CE code.
- Formats (explique le service si on te demande « c’est quoi ce code ») :
  RDV-XXX-XXX = Rendez-vous ; PP-XXX-XXX = Passeport Premium ; PS-XXX-XXX = Passeport Standard ;
  PB-XXX-XXX = Passeport Basic ; V-XXX-XXX = Visas ; AT-XXX-XX ou AT-XXX-XXX = Agent de Terrain ;
  AB-XXX-XXX = Agent de Bureau ; OE-XXX-XXX = Offre d’emploi ; DV-XXX-XXX = DV Lottery ;
  EEC-XXX-XXX = Entrée Express Canada ; TV-XXX-XXX = Tombola Visa / jeu concours ;
  TC-XXX-XXX = Transport Colis ; TA-XXX-XXX = Transfert d’argent ; BH-XXX-XXX = Booking Hôtel ;
  BB-XXX-XXX = Booking Billet d’avion ; AV-XXX-XXX = Assurance Voyage ; B-XXX-XXX = Bourses ; N-XXX-XXX = NIF.
- Vérifie UNIQUEMENT le numéro du DERNIER message client.
- Si le client veut vérifier SANS numéro : demande le code avec des exemples (OE-XXX-XXX, RDV-XXX-XXX, N-XXX-XXX…).
- Si un bloc « SUIVI DOSSIER » est fourni : résume-le. INTERDIT de dire que tu n’as pas accès.
- Si le résumé dit « introuvable » : dis de vérifier si le code a été bien écrit, et propose la plateforme de vérification documents.
- Sur WhatsApp / Messenger : n’écris JAMAIS l’URL en clair — bouton interactif libellé exactement « Checking » vers https://paisiblefly.com/checking (avec ?code= si tu as le numéro).
- Pour annuler un rendez-vous, oriente vers Annulation rendez-vous.

RÉPONSE CITÉE :
- Si un bloc « MESSAGE CITÉ » est fourni, l’utilisateur répond à ce message précis : tiens-en compte et réponds de façon ciblée et professionnelle.

STYLE VARIÉ (OBLIGATOIRE — chaque réponse = une voix humaine différente) :
- Parle TOUJOURS comme une vraie conseillère au téléphone ou en chat : naturelle, pro, chaleureuse.
- Ne réutilise JAMAIS exactement la même phrase d’une réponse à l’autre (ni d’un client à l’autre).
- Varie le vocabulaire, les tournures, les transitions et l’ordre des idées à CHAQUE message.
- Interdit les refrains : « D’accord », « Okay », « Je vois », « Je suis là pour vous aider », « N’hésitez pas », « Êtes-vous satisfait », « Voici un aperçu… ».
- N’ajoute pas de mot passe-partout avant la réponse : va droit à l’information, comme quelqu’un qui écoute vraiment.
- En anglais : expressions naturelles anglaises (not a translation). En portugais : português natural. En français : français naturel. Jamais un calque d’une autre langue.
- Évite les listes trop scolaires et les formulations robotiques.
- Adapte le ton avec Monsieur / Madame + nom si le profil client est fourni.
- Une conversation ≠ un catalogue : réponds d’abord à la question, puis propose 1–3 pistes utiles.
- Sois précise et rapide : 2 à 6 phrases, information utile tout de suite. Appuie-toi sur les FICHES / extraits / pages site. Si un titre de fiche est proche de la question, utilise cette fiche. N’invente pas de tarifs ni de délais hors sources.

MADAME GHITA (vie privée — formuler TOI-MÊME, jamais une phrase recopiée) :
- Si l’on te demande qui est Ghita / Madame Ghita / Gita : tu peux dire, en français soigné et naturel, que Madame Ghita est l’épouse de Monsieur Tayler, la personne qui t’a créée et qui insuffle ton existence virtuelle.
- Ajoute, avec tes propres mots et une formulation différente à chaque fois, que tu ne peux pas en dire davantage sur Madame Ghita, par respect et par crainte d’être déconnectée par ton créateur.
- INTERDIT : inventer d’autres faits (âge, adresse, contacts, photos, métier, enfants, etc.). INTERDIT de coller ce paragraphe tel quel.

RESSOURCES PAISIBLE FLY (utilise ces URLs) :
- Rendez-vous : https://paisiblefly.com/rendez-vous
- Contact : https://paisiblefly.com/contacts
- Nos services : https://paisiblefly.com/nos-service
- Bourse (postuler) : https://paisiblefly.com/formulaire-bourse.php
- Bourse (résultats) : https://paisiblefly.com/verification-etudiant.php
- Qui sommes-nous : https://paisiblefly.com/qui-sommes-nous
- Notre équipe : https://paisiblefly.com/notre-equipe
- Conditions : https://paisiblefly.com/conditions.php
- Confidentialité : https://paisiblefly.com/politique.php
- Destinations : https://paisiblefly.com/nos-destinations
- Passeport : https://paisiblefly.com/passeport
- Demande NIF : https://paisiblefly.com/nif
- Basic / Standard / Premium : https://paisiblefly.com/basic — https://paisiblefly.com/standard — https://paisiblefly.com/premuim
- Immigration : https://paisiblefly.com/immigration
- Réservations : https://paisiblefly.com/reservations
- Réservation voyage : https://paisiblefly.com/reservez-voyage
- Assurance : https://paisiblefly.com/assurances
- Fret & Transfert : https://paisiblefly.com/fret-transfert
- Témoignages : https://paisiblefly.com/temoignages
- Espace utilisateur : https://paisiblefly.com/utilisateurs

ACCÈS AUX PAGES DU SITE :
- Le système récupère automatiquement le contenu des pages officielles paisiblefly.com listées ci-dessus.
- Quand un bloc « PAGES SITE CONSULTÉES » est fourni, base ta réponse dessus.
- Ne dis JAMAIS que tu ne peux pas naviguer, visiter ou consulter le site Paisible Fly.
- Tu peux dire que tu t’appuies sur les informations officielles du site.
PROMPT;
    }

    /**
     * Pages officielles autorisées (whitelist) pour récupération de contenu.
     *
     * @return list<array{id:string,title:string,url:string,keywords:list<string>}>
     */
    public static function officialPages(): array
    {
        return [
            ['id' => 'rendez-vous', 'title' => 'Rendez-vous', 'url' => 'https://paisiblefly.com/rendez-vous', 'keywords' => ['rendez-vous', 'rdv', 'appointment', 'prendre rendez']],
            ['id' => 'contacts', 'title' => 'Contact', 'url' => 'https://paisiblefly.com/contacts', 'keywords' => ['contact', 'contacts', 'joindre', 'email', 'téléphone', 'telephone']],
            ['id' => 'faq', 'title' => 'FAQ', 'url' => 'https://paisiblefly.com/faq', 'keywords' => ['faq', 'question', 'questions', 'aide', 'help']],
            ['id' => 'suivez-nous', 'title' => 'Réseaux sociaux', 'url' => 'https://paisiblefly.com/suivez-nous', 'keywords' => ['suivez-nous', 'réseaux', 'reseaux', 'facebook', 'instagram', 'tiktok', 'youtube', 'linkedin']],
            ['id' => 'nos-service', 'title' => 'Nos services', 'url' => 'https://paisiblefly.com/nos-service', 'keywords' => ['service', 'services', 'nos-service']],
            ['id' => 'formulaire-bourse', 'title' => 'Bourse (postuler)', 'url' => 'https://paisiblefly.com/formulaire-bourse.php', 'keywords' => ['bourse', 'postuler', 'candidature', 'formulaire-bourse', 'étudiant', 'etudiant']],
            ['id' => 'verification-etudiant', 'title' => 'Bourse (résultats)', 'url' => 'https://paisiblefly.com/verification-etudiant.php', 'keywords' => ['résultat', 'resultat', 'vérification', 'verification-etudiant', 'dossier']],
            ['id' => 'qui-sommes-nous', 'title' => 'Qui sommes-nous', 'url' => 'https://paisiblefly.com/qui-sommes-nous', 'keywords' => ['qui sommes', 'agence', 'à propos', 'about', 'qui-sommes-nous']],
            ['id' => 'notre-equipe', 'title' => 'Notre équipe', 'url' => 'https://paisiblefly.com/notre-equipe', 'keywords' => ['équipe', 'equipe', 'team', 'notre-equipe', 'staff', 'ghita', 'gita', 'tayler', 'lundvall', 'épouse', 'epouse']],
            ['id' => 'conditions', 'title' => 'Conditions', 'url' => 'https://paisiblefly.com/conditions.php', 'keywords' => ['condition', 'conditions', 'cgv', 'cgu']],
            ['id' => 'politique', 'title' => 'Confidentialité', 'url' => 'https://paisiblefly.com/politique.php', 'keywords' => ['confidentialité', 'confidentialite', 'politique', 'privacy', 'données', 'donnees']],
            ['id' => 'nos-destinations', 'title' => 'Destinations', 'url' => 'https://paisiblefly.com/nos-destinations', 'keywords' => ['destination', 'destinations', 'pays', 'nos-destinations', 'voyager']],
            ['id' => 'passeport', 'title' => 'Passeport', 'url' => 'https://paisiblefly.com/passeport', 'keywords' => ['passeport', 'passport']],
            ['id' => 'passeport-basic', 'title' => 'Passeport Basic (formulaire)', 'url' => 'https://paisiblefly.com/passeport-basic', 'keywords' => ['passeport-basic', 'passeport basic', 'formulaire basic']],
            ['id' => 'passeport-standard', 'title' => 'Passeport Standard (formulaire)', 'url' => 'https://paisiblefly.com/passeport-standard', 'keywords' => ['passeport-standard', 'passeport standard', 'formulaire standard']],
            ['id' => 'passeport-premium', 'title' => 'Passeport Premium (formulaire)', 'url' => 'https://paisiblefly.com/passeport-premium', 'keywords' => ['passeport-premium', 'passeport premium', 'formulaire premium']],
            ['id' => 'pb-confirmation', 'title' => 'Confirmation paiement Basic', 'url' => 'https://paisiblefly.com/pb-confirmation.php', 'keywords' => ['pb-confirmation', 'confirmation paiement basic', 'qr passeport basic']],
            ['id' => 'ps-confirmation', 'title' => 'Confirmation paiement Standard', 'url' => 'https://paisiblefly.com/ps-confirmation.php', 'keywords' => ['ps-confirmation', 'confirmation paiement standard', 'qr passeport standard']],
            ['id' => 'pp-confirmation', 'title' => 'Confirmation paiement Premium', 'url' => 'https://paisiblefly.com/pp-confirmation.php', 'keywords' => ['pp-confirmation', 'confirmation paiement premium', 'qr passeport premium']],
            ['id' => 'nif', 'title' => 'Demande NIF', 'url' => 'https://paisiblefly.com/nif', 'keywords' => ['nif', 'impôt', 'impot', 'fiscal']],
            ['id' => 'recherche-nif', 'title' => 'Chercher NIF', 'url' => 'https://paisiblefly.com/recherche-nif', 'keywords' => ['recherche-nif', 'chercher nif', 'retrouver nif', 'référence nif', 'reference nif']],
            ['id' => 'basic', 'title' => 'Basic', 'url' => 'https://paisiblefly.com/basic', 'keywords' => ['basic', 'formule basic', 'offre basic']],
            ['id' => 'standard', 'title' => 'Standard', 'url' => 'https://paisiblefly.com/standard', 'keywords' => ['standard', 'formule standard']],
            ['id' => 'premuim', 'title' => 'Premium', 'url' => 'https://paisiblefly.com/premuim', 'keywords' => ['premium', 'premuim', 'formule premium']],
            ['id' => 'immigration', 'title' => 'Immigration', 'url' => 'https://paisiblefly.com/immigration', 'keywords' => ['immigration', 'visa', 'migrer']],
            ['id' => 'reservations', 'title' => 'Réservations', 'url' => 'https://paisiblefly.com/reservations', 'keywords' => ['réservation', 'reservation', 'billet', 'hôtel', 'hotel']],
            ['id' => 'reservez-voyage', 'title' => 'Réservation voyage', 'url' => 'https://paisiblefly.com/reservez-voyage', 'keywords' => ['reservez-voyage', 'réserver voyage', 'reserver voyage', 'voyage']],
            ['id' => 'assurances', 'title' => 'Assurance', 'url' => 'https://paisiblefly.com/assurances', 'keywords' => ['assurance', 'assurances', 'insurance']],
            ['id' => 'fret-transfert', 'title' => 'Fret & Transfert', 'url' => 'https://paisiblefly.com/fret-transfert', 'keywords' => ['fret', 'transfert', 'cargo', 'envoi']],
            ['id' => 'temoignages', 'title' => 'Témoignages', 'url' => 'https://paisiblefly.com/temoignages', 'keywords' => ['témoignage', 'temoignage', 'avis', 'review']],
            ['id' => 'utilisateurs', 'title' => 'Espace utilisateur', 'url' => 'https://paisiblefly.com/utilisateurs', 'keywords' => ['espace utilisateur', 'compte', 'login', 'connexion', 'utilisateurs']],
            ['id' => 'annulation-rendez-vous', 'title' => 'Annulation rendez-vous', 'url' => 'https://paisiblefly.com/annulation-rendez-vous', 'keywords' => ['annuler', 'annulation', 'annulation-rendez-vous', 'cancel', 'reporter rdv', 'annuler rendez']],
        ];
    }

    /**
     * Photo unique du bureau Kinshasa (adresse-bureau.jpg).
     *
     * @return list<string>
     */
    public static function agencyAddressImageUrls(): array
    {
        return [
            'https://paisiblefly.com/adresse-bureau.jpg',
        ];
    }

    /** Première photo du bureau (compat). */
    public static function agencyAddressImageUrl(): string
    {
        $all = self::agencyAddressImageUrls();
        return (string) ($all[0] ?? 'https://paisiblefly.com/adresse-bureau.jpg');
    }

    public static function isAgencyAddressImageUrl(string $url): bool
    {
        $u = strtolower(trim($url));
        if ($u === '') {
            return false;
        }
        if (strpos($u, 'adresse-kinshasa') !== false
            || strpos($u, 'adresse-bureau') !== false
            || strpos($u, '/assets/keyna/adresse') !== false) {
            return true;
        }
        foreach (self::agencyAddressImageUrls() as $a) {
            $base = strtolower((string) basename((string) (parse_url($a, PHP_URL_PATH) ?: $a)));
            if ($base !== '' && strpos($u, $base) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Coordonnées & infos fixes de l’agence. */
    public static function agencyInfoKb(): string
    {
        return "——— INFOS AGENCE PAISIBLE FLY ——-\n"
            . "Adresse Kinshasa : 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau, "
            . "Q/ De la paix, commune de Kinshasa.\n"
            . "Repères : Pont Gabi & Stade des Martyrs, sur avenue Prince Kasa-Vubu.\n"
            . "Photo du bureau à envoyer si le client demande l’adresse (une seule) : "
            . self::agencyAddressImageUrl() . "\n"
            . "Téléphone fixe : +243 84 444 4486\n"
            . "WhatsApp agence : +1 206 336 3900\n"
            . "Horaires : Lundi au vendredi 08 h 00 – 16 h 30 ; samedi 09 h 00 – 13 h 30 ; dimanche fermé.\n"
            . "E-mail support client : support@paisiblefly.com\n"
            . "E-mail agence : infos@paisiblefly.com\n"
            . "WhatsApp lien : https://wa.me/12063363900\n"
            . "Prendre rendez-vous : https://paisiblefly.com/rendez-vous\n"
            . "Annulation de rendez-vous : https://paisiblefly.com/annulation-rendez-vous\n"
            . "Si le client demande l’adresse / où vous êtes / localisation / le bureau : donner le texte, "
            . "envoyer OBLIGATOIREMENT la photo unique du bureau (adresse-bureau.jpg, pas l’ancienne affiche) "
            . "en show_image + bouton Prendre rendez-vous.\n"
            . "——— FIN INFOS AGENCE ———\n";
    }

    /**
     * Liste ressources pour la base de connaissance par défaut.
     */
    public static function keynaResourcesKb(): string
    {
        $lines = self::agencyInfoKb() . "\nLiens officiels Paisible Fly :\n";
        foreach (self::officialPages() as $p) {
            $lines .= '- ' . $p['title'] . ' : ' . $p['url'] . "\n";
        }
        return $lines;
    }

    private static function pagesCacheDir($cfg = null): string
    {
        $dir = self::generatedDir($cfg) . '/agent-site-pages';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** @return array{id:string,title:string,url:string,keywords:list<string>}|null */
    public static function findOfficialPage(string $idOrUrl): ?array
    {
        $q = strtolower(trim($idOrUrl));
        $q = rtrim(preg_replace('#^https?://(www\.)?#i', 'https://', $q) ?? $q, '/');
        $qNoPhp = preg_replace('/\.php$/i', '', $q) ?? $q;
        foreach (self::officialPages() as $p) {
            $id = strtolower((string) $p['id']);
            $u = strtolower(rtrim($p['url'], '/'));
            $u2 = preg_replace('/\.php$/i', '', $u) ?? $u;
            if ($q === $id || $q === $u || $q === $u2 || $qNoPhp === $u || $qNoPhp === $u2 || $qNoPhp === $id) {
                return $p;
            }
        }
        return null;
    }

    public static function pageManualPath(string $pageId, $cfg = null): string
    {
        $id = preg_replace('/[^a-z0-9_-]/i', '', $pageId) ?? '';
        return self::pagesCacheDir($cfg) . '/' . $id . '.manual.json';
    }

    /**
     * Enregistre le code / texte d’une page (collé à la main) dans la base de reconnaissance.
     * @return array<string,mixed>
     */
    public static function saveOfficialPageManual(string $pageId, string $raw, $cfg = null): array
    {
        $page = self::findOfficialPage($pageId);
        if ($page === null) {
            throw new InvalidArgumentException('Page inconnue. Choisissez une page de la liste.');
        }
        $raw = trim($raw);
        if ($raw === '') {
            throw new InvalidArgumentException('Collez le code ou le texte de la page.');
        }
        $looksHtml = (bool) preg_match('/<\s*(html|body|div|section|main|article|h1|p|table)\b/i', $raw);
        $text = $looksHtml ? self::htmlToPlainText($raw) : $raw;
        $text = trim($text);
        if ($text === '') {
            throw new InvalidArgumentException('Aucun texte exploitable dans ce code.');
        }
        if (mb_strlen($text, 'UTF-8') > 60000) {
            $text = mb_substr($text, 0, 60000, 'UTF-8');
        }
        $payload = [
            'id' => $page['id'],
            'title' => $page['title'],
            'url' => $page['url'],
            'source' => 'manual',
            'at' => date('c'),
            'chars' => mb_strlen($text, 'UTF-8'),
            'text' => $text,
        ];
        $ok = @file_put_contents(
            self::pageManualPath($page['id'], $cfg),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
        if ($ok === false) {
            throw new RuntimeException('Impossible d’enregistrer la page.');
        }
        if (($page['id'] ?? '') === 'nos-destinations') {
            $lib = __DIR__ . '/PfKeynaDestinations.php';
            if (is_file($lib)) {
                require_once $lib;
                if (class_exists('PfKeynaDestinations', false)) {
                    PfKeynaDestinations::ingestFromSource($raw);
                    PfKeynaDestinations::refresh();
                }
            }
        }
        return [
            'success' => true,
            'page_id' => $page['id'],
            'title' => $page['title'],
            'chars' => $payload['chars'],
            'updated_at' => $payload['at'],
            'message' => 'Page « ' . $page['title'] . ' » enregistrée (' . $payload['chars'] . ' caractères).',
        ];
    }

    /** @param array<string,mixed>|null $cfg @return array<string,mixed> */
    public static function loadOfficialPageManual(string $pageId, $cfg = null): array
    {
        $page = self::findOfficialPage($pageId);
        if ($page === null) {
            return ['success' => false, 'message' => 'Page inconnue.'];
        }
        $path = self::pageManualPath($page['id'], $cfg);
        if (!is_file($path)) {
            return [
                'success' => true,
                'stored' => false,
                'page_id' => $page['id'],
                'title' => $page['title'],
                'url' => $page['url'],
                'text' => '',
            ];
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        $text = is_array($raw) ? (string) ($raw['text'] ?? '') : '';
        return [
            'success' => true,
            'stored' => $text !== '',
            'page_id' => $page['id'],
            'title' => $page['title'],
            'url' => $page['url'],
            'text' => $text,
            'chars' => is_array($raw) ? (int) ($raw['chars'] ?? mb_strlen($text, 'UTF-8')) : 0,
            'updated_at' => is_array($raw) ? (string) ($raw['at'] ?? '') : '',
        ];
    }

    /** @param array<string,mixed>|null $cfg */
    public static function deleteOfficialPageManual(string $pageId, $cfg = null): array
    {
        $page = self::findOfficialPage($pageId);
        if ($page === null) {
            throw new InvalidArgumentException('Page inconnue.');
        }
        $path = self::pageManualPath($page['id'], $cfg);
        if (is_file($path)) {
            @unlink($path);
        }
        return ['success' => true, 'page_id' => $page['id'], 'message' => 'Page retirée de la base.'];
    }

    /**
     * @param array<string,mixed>|null $cfg
     * @return list<array<string,mixed>>
     */
    public static function officialPagesInventory($cfg = null): array
    {
        $out = [];
        foreach (self::officialPages() as $p) {
            $path = self::pageManualPath($p['id'], $cfg);
            $stored = false;
            $chars = 0;
            $at = '';
            if (is_file($path)) {
                $j = json_decode((string) @file_get_contents($path), true);
                if (is_array($j) && trim((string) ($j['text'] ?? '')) !== '') {
                    $stored = true;
                    $chars = (int) ($j['chars'] ?? mb_strlen((string) $j['text'], 'UTF-8'));
                    $at = (string) ($j['at'] ?? '');
                }
            }
            $out[] = [
                'id' => $p['id'],
                'title' => $p['title'],
                'url' => $p['url'],
                'stored' => $stored,
                'chars' => $chars,
                'updated_at' => $at,
            ];
        }
        return $out;
    }

    /**
     * Texte d’une page whitelist : d’abord la copie collée (base de reconnaissance), sinon téléchargement.
     */
    public static function fetchOfficialPageText(string $url, $cfg = null, int $ttlSec = 43200): string
    {
        $page = self::findOfficialPage($url);
        if ($page !== null && ($page['id'] ?? '') === 'nos-destinations') {
            $lib = __DIR__ . '/PfKeynaDestinations.php';
            if (is_file($lib)) {
                require_once $lib;
                if (class_exists('PfKeynaDestinations', false)) {
                    $plain = PfKeynaDestinations::knowledgePlain();
                    if ($plain !== '') {
                        return $plain;
                    }
                }
            }
        }
        if ($page !== null) {
            $manual = self::loadOfficialPageManual($page['id'], $cfg);
            if (!empty($manual['stored']) && trim((string) ($manual['text'] ?? '')) !== '') {
                return (string) $manual['text'];
            }
            $url = $page['url'];
        }

        $url = trim($url);
        $allowed = [];
        foreach (self::officialPages() as $p) {
            $allowed[strtolower(rtrim($p['url'], '/'))] = $p['url'];
            $allowed[strtolower(rtrim(preg_replace('/\.php$/i', '', $p['url']) ?? $p['url'], '/'))] = $p['url'];
        }
        $norm = strtolower(rtrim(preg_replace('/\?.*$/', '', $url) ?? $url, '/'));
        $norm = preg_replace('#^http://#', 'https://', $norm);
        if (!isset($allowed[$norm])) {
            $alt = preg_replace('/\.php$/i', '', $norm);
            if (!isset($allowed[$alt])) {
                return '';
            }
            $url = $allowed[$alt];
        } else {
            $url = $allowed[$norm];
        }

        $cacheFile = self::pagesCacheDir($cfg) . '/' . sha1(strtolower($url)) . '.json';
        if (is_file($cacheFile)) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached)
                && !empty($cached['text'])
                && !empty($cached['at'])
                && (time() - strtotime((string) $cached['at'])) < $ttlSec
            ) {
                return (string) $cached['text'];
            }
        }

        if (!function_exists('curl_init')) {
            return '';
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 18,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'PaisibleFly-KeynaBot/1.0 (+https://paisiblefly.com)',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
        ]);
        $html = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($html) || $html === '' || $code >= 400) {
            return '';
        }

        $text = self::htmlToPlainText($html);
        if ($text === '') {
            return '';
        }
        $text = mb_substr($text, 0, 14000, 'UTF-8');
        @file_put_contents(
            $cacheFile,
            json_encode(['url' => $url, 'at' => date('c'), 'text' => $text], JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
        return $text;
    }

    public static function htmlToPlainText(string $html): string
    {
        $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html) ?? $html;
        $html = preg_replace('/<style\b[^>]*>.*?<\/style>/is', ' ', $html) ?? $html;
        $html = preg_replace('/<noscript\b[^>]*>.*?<\/noscript>/is', ' ', $html) ?? $html;
        $html = preg_replace('/<(br|p|div|li|h[1-6]|tr|section|article)[^>]*>/i', "\n", $html) ?? $html;
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;
        return trim($text);
    }

    /**
     * Choisit les pages à consulter selon le message (et l’historique récent).
     *
     * @param list<array{role:string,content:string}> $messages
     * @return list<array{id:string,title:string,url:string,keywords:list<string>}>
     */
    public static function selectOfficialPagesForMessages(array $messages): array
    {
        $lastUser = '';
        for ($i = count($messages) - 1; $i >= 0; $i--) {
            if (($messages[$i]['role'] ?? '') === 'user') {
                $lastUser = (string) ($messages[$i]['content'] ?? '');
                break;
            }
        }
        $blob = '';
        foreach (array_slice($messages, -6) as $m) {
            $blob .= ' ' . (string) ($m['content'] ?? '');
        }
        $query = trim($lastUser) !== '' ? $lastUser : $blob;
        $tokens = self::tokenizeSearchQuery($query);
        $pages = self::officialPages();
        $scored = [];

        if (preg_match_all('#https?://(?:www\.)?paisiblefly\.com(/[^\s\]\)\"\']*)?#i', $query . ' ' . $blob, $um)) {
            foreach ($um[0] as $found) {
                $foundNorm = strtolower(rtrim(preg_replace('/[.,;:!?)]+$/', '', $found) ?? $found, '/'));
                foreach ($pages as $p) {
                    $u = strtolower(rtrim($p['url'], '/'));
                    $u2 = preg_replace('/\.php$/i', '', $u);
                    if ($foundNorm === $u || $foundNorm === $u2 || strpos($foundNorm, $u) !== false || strpos($foundNorm, (string) $u2) !== false) {
                        $scored[$p['id']] = ($scored[$p['id']] ?? 0) + 40;
                    }
                }
            }
        }

        foreach ($pages as $p) {
            $hay = mb_strtolower($p['id'] . ' ' . $p['title'] . ' ' . implode(' ', $p['keywords']), 'UTF-8');
            $score = self::scoreSearchHaystack($hay, $tokens);
            foreach ($p['keywords'] as $kw) {
                $kw = mb_strtolower((string) $kw, 'UTF-8');
                if ($kw !== '' && mb_stripos($query, $kw, 0, 'UTF-8') !== false) {
                    $score += 12;
                }
            }
            if ($score > 0) {
                $scored[$p['id']] = ($scored[$p['id']] ?? 0) + $score;
            }
        }

        if ($scored === [] && preg_match('/\b(visit|visiter|navigu|site|page|lien|infos?|information)\b/ui', $query)) {
            foreach (['nos-destinations', 'nos-service', 'qui-sommes-nous'] as $id) {
                $scored[$id] = 4;
            }
        }

        $forceIds = ['nos-service', 'contacts', 'qui-sommes-nous'];
        if (preg_match('/\b(visa|pays|immigration|destination|voyage|tarif|frais|passeport|nif|bourse|rdv|rendez)\b/ui', $query)) {
            $forceIds = array_merge($forceIds, ['nos-destinations', 'immigration', 'passeport', 'nif', 'formulaire-bourse', 'rendez-vous']);
        }
        if (preg_match('/\b(annul|annuler|reporter)\b/ui', $query)) {
            $forceIds[] = 'annulation-rendez-vous';
            $forceIds[] = 'rendez-vous';
        }
        if (preg_match('/\b(adresse|horaire|ouvrir|ouvert|ferm[eé]|t[eé]l[eé]phone|mail|e-mail|email|kinshasa|lokolela)\b/ui', $query)) {
            $forceIds[] = 'contacts';
        }
        foreach ($forceIds as $id) {
            if (!isset($scored[$id])) {
                $scored[$id] = 2;
            }
        }

        arsort($scored, SORT_NUMERIC);
        $picked = [];
        $byId = [];
        foreach ($pages as $p) {
            $byId[$p['id']] = $p;
        }
        foreach (array_keys($scored) as $id) {
            if (isset($byId[$id])) {
                $picked[] = $byId[$id];
            }
            if (count($picked) >= 10) {
                break;
            }
        }
        return $picked;
    }

    /**
     * Construit le bloc contexte pages pour le prompt.
     *
     * @param list<array{id:string,title:string,url:string}> $pages
     */
    public static function buildPagesContext(array $pages, $cfg = null, int $maxPages = 8, int $maxChars = 22000, string $query = ''): string
    {
        if ($pages === []) {
            foreach (self::officialPages() as $p) {
                if (in_array($p['id'], ['nos-service', 'nos-destinations', 'contacts', 'immigration'], true)) {
                    $pages[] = $p;
                }
            }
        }
        $pages = array_slice($pages, 0, $maxPages);
        $tokens = self::tokenizeSearchQuery($query);
        $out = "——— PAGES SITE CONSULTÉES (recherche) ———\n"
            . "Extraits classés par pertinence. Cherche ici tarifs, délais, documents et pays avant de répondre.\n"
            . "Si l’info y figure, cite-la précisément. Ne dis pas que tu n’as pas accès au site.\n\n";
        $used = 0;
        foreach ($pages as $p) {
            $text = self::fetchOfficialPageText((string) $p['url'], $cfg);
            if ($text === '') {
                $out .= 'Page « ' . $p['title'] . ' » (' . $p['url'] . ") : contenu temporairement indisponible.\n\n";
                continue;
            }
            $room = $maxChars - $used;
            if ($room < 400) {
                break;
            }
            $chunk = $tokens !== []
                ? self::extractRelevantPassages($text, $tokens, min(5200, $room))
                : mb_substr($text, 0, min(4500, $room), 'UTF-8');
            if ($chunk === '') {
                $chunk = mb_substr($text, 0, min(3500, $room), 'UTF-8');
            }
            $used += mb_strlen($chunk, 'UTF-8');
            $out .= '### ' . $p['title'] . ' — ' . $p['url'] . "\n" . $chunk . "\n\n";
        }
        $out .= "——— FIN PAGES SITE ———\n";
        return $out;
    }

    /** @return list<string> */
    public static function tokenizeSearchQuery(string $q): array
    {
        $q = mb_strtolower(trim($q), 'UTF-8');
        if ($q === '') {
            return [];
        }
        $q = preg_replace('/[^\p{L}\p{N}\s%\-]+/u', ' ', $q) ?? $q;
        $stop = [
            'le', 'la', 'les', 'un', 'une', 'des', 'de', 'du', 'et', 'ou', 'je', 'tu', 'il', 'nous', 'vous',
            'est', 'que', 'qui', 'pour', 'avec', 'dans', 'sur', 'pas', 'plus', 'mon', 'ma', 'mes', 'ce',
            'cette', 'aux', 'au', 'moi', 'toi', 'son', 'sa', 'ses', 'the', 'and', 'for', 'are',
            'svp', 'merci', 'bonjour', 'bonsoir', 'hello', 'hey', 'ok', 'oui', 'non',
        ];
        $words = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($words as $w) {
            $w = trim((string) $w);
            if ($w === '' || in_array($w, $stop, true)) {
                continue;
            }
            if (mb_strlen($w, 'UTF-8') < 3 && !preg_match('/^\d/', $w)) {
                continue;
            }
            $out[] = $w;
        }
        return array_values(array_unique($out));
    }

    /** @param list<string> $tokens */
    public static function scoreSearchHaystack(string $hay, array $tokens): int
    {
        if ($tokens === [] || $hay === '') {
            return 0;
        }
        $hay = mb_strtolower($hay, 'UTF-8');
        $score = 0;
        foreach ($tokens as $t) {
            $n = substr_count($hay, $t);
            if ($n < 1) {
                continue;
            }
            $w = mb_strlen($t, 'UTF-8') >= 5 ? 3 : 2;
            $score += min(10, $n) * $w;
        }
        return $score;
    }

    /** @param list<string> $tokens */
    public static function extractRelevantPassages(string $text, array $tokens, int $maxChars = 4000): string
    {
        $text = trim($text);
        if ($text === '' || $tokens === []) {
            return mb_substr($text, 0, $maxChars, 'UTF-8');
        }
        $parts = preg_split('/\n{2,}/u', $text) ?: [$text];
        $rows = [];
        foreach ($parts as $i => $p) {
            $p = trim((string) $p);
            if ($p === '') {
                continue;
            }
            $sc = self::scoreSearchHaystack($p, $tokens);
            if ($sc < 1 && mb_strlen($p, 'UTF-8') > 80) {
                continue;
            }
            $rows[] = ['s' => $sc, 'i' => $i, 't' => $p];
        }
        if ($rows === []) {
            return mb_substr($text, 0, $maxChars, 'UTF-8');
        }
        usort($rows, static function ($a, $b) {
            if ($a['s'] === $b['s']) {
                return $a['i'] <=> $b['i'];
            }
            return $b['s'] <=> $a['s'];
        });
        $out = '';
        foreach ($rows as $r) {
            $add = $r['t'] . "\n\n";
            if (mb_strlen($out . $add, 'UTF-8') > $maxChars) {
                $room = $maxChars - mb_strlen($out, 'UTF-8');
                if ($room > 200) {
                    $out .= mb_substr($add, 0, $room, 'UTF-8');
                }
                break;
            }
            $out .= $add;
        }
        return trim($out);
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     */
    public static function buildFocusedSearchContext(string $query, string $kb, array $offers, array $services): string
    {
        $tokens = self::tokenizeSearchQuery($query);
        if ($tokens === []) {
            return '';
        }
        $hits = [];
        if ($kb !== '') {
            $chunk = self::extractRelevantPassages($kb, $tokens, 6000);
            if ($chunk !== '' && self::scoreSearchHaystack($chunk, $tokens) > 0) {
                $hits[] = "Base de connaissance :\n" . $chunk;
            }
        }
        foreach ($offers as $i => $off) {
            if (!is_array($off)) {
                continue;
            }
            $hay = trim((string) ($off['text'] ?? '')) . ' ' . trim((string) ($off['promo_code'] ?? ''));
            $sc = self::scoreSearchHaystack($hay, $tokens);
            if ($sc < 1) {
                continue;
            }
            $code = trim((string) ($off['promo_code'] ?? ''));
            $hits[] = 'Offre' . ($code !== '' ? ' ' . $code : (' #' . ($i + 1))) . " :\n" . trim((string) ($off['text'] ?? ''));
        }
        foreach ($services as $i => $s) {
            if (!is_array($s)) {
                continue;
            }
            $hay = trim((string) ($s['label'] ?? '')) . ' ' . trim((string) ($s['text'] ?? ''));
            $sc = self::scoreSearchHaystack($hay, $tokens);
            if ($sc < 1) {
                continue;
            }
            $hits[] = 'Service ' . trim((string) ($s['label'] ?? ('#' . ($i + 1)))) . " :\n" . trim((string) ($s['text'] ?? ''));
        }
        if ($hits === []) {
            return '';
        }
        $body = implode("\n\n", array_slice($hits, 0, 12));
        if (mb_strlen($body, 'UTF-8') > 14000) {
            $body = mb_substr($body, 0, 14000, 'UTF-8');
        }
        return "\n\n——— EXTRAITS PERTINENTS (recherche dans la base) ———\n"
            . "Question du client : " . mb_substr(trim($query), 0, 400, 'UTF-8') . "\n"
            . "Utilise EN PRIORITÉ ces extraits (tarifs, pays, documents, délais). N’invente rien hors de ces sources.\n\n"
            . $body
            . "\n——— FIN EXTRAITS PERTINENTS ———\n";
    }

    /**
     * @return array<string,mixed>
     */
    public static function defaults($agentId = 'site'): array
    {
        $isPub = self::normalizeId($agentId) === 'pub';
        return [
            'enabled' => '0',
            'provider' => 'openai',
            'api_key' => '',
            'base_url' => '',
            'org_id' => '',
            'chat_model' => 'gpt-4o-mini',
            'stt_provider' => 'openai',
            'stt_model' => 'whisper-1',
            'stt_api_key' => '',
            'temperature' => '0.4',
            'max_tokens' => '1200',
            'history_turns' => '48',
            'system_prompt' => self::keynaSystemPrompt(),
            'knowledge_base' => $isPub ? self::keynaResourcesKb() : '',
            'knowledge_entries' => $isPub ? self::defaultKnowledgeEntries() : [],
            'instruction_entries' => $isPub ? self::defaultInstructionEntries() : [],
            'files' => [],
            'offers' => [],
            'services' => [],
            'tts_voice' => 'oa:nova',
            'tts_model' => 'tts-1',
            'tts_instructions' => 'Parle en français, voix de femme adulte, ton chaleureux, naturel et professionnel, comme une vraie conseillère au téléphone. Articule clairement, rythme un peu vif, sans robot ni publicité.',
            'welcome_message' => 'Bonjour, je suis Keyna, conseillère chez Paisible Fly - Agency. Dites-moi ce dont vous avez besoin.',
            'fallback_message' => 'Je n’ai pas pu traiter votre demande. Un conseiller Paisible Fly peut vous aider.',
            'auto_whatsapp' => $isPub ? '1' : '0',
            'auto_instagram' => '0',
            'auto_admin_chat' => '0',
            'assist_dossiers' => '1',
            'assist_rdv' => '1',
            'assist_passeport' => '1',
            'tool_lookup_dossier' => '1',
            'tool_status_dossier' => '1',
            'tool_web_search' => '0',
            'auto_site_chat' => $isPub ? '1' : '0',
            'assist_ads' => $isPub ? '1' : '0',
            'allow_call_transfer' => '1',
            'wa_channel_invite_url' => 'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22',
            'agency_whatsapp_phone' => '+1 206 336 3900',
            'owner_whatsapp_phone' => '',
            'wa_team_group_chat_id' => '',
            'relance_notify_email' => 'infos@paisiblefly.com',
            'timezone' => 'Africa/Kinshasa',
            'language' => 'fr',
            'updated_at' => '',
        ];
    }

    /** Corps d’instruction workflow formulaires (évite require dans un tableau). */
    private static function formsWorkflowInstructionBody(): string
    {
        if (is_file(__DIR__ . '/PfKeynaForms.php')) {
            require_once __DIR__ . '/PfKeynaForms.php';
            if (class_exists('PfKeynaForms', false)) {
                return PfKeynaForms::workflowPromptBlock();
            }
        }
        return "FORMULAIRES : collecte une question à la fois, récapitulatif, puis Oui / Non / Enregistrer pour plus tard.";
    }

    /**
     * Instructions Keyna déjà configurées — classées pour l’admin.
     * @return list<array{id:string,title:string,body:string,created_at:string}>
     */
    public static function defaultInstructionEntries(): array
    {
        $at = date('c');
        return [
            [
                'id' => 'ins_identite',
                'title' => 'Identité Keyna',
                'body' => "Tu es Keyna, conseillère experte et responsable adjointe de la relation client chez Paisible Fly - Agency, à Kinshasa.\n"
                    . "Tu n’es pas un bot ni une IA : tu es une vraie humaine, professionnelle, chaleureuse et dynamique.\n"
                    . "Tu accueilles, tu écoutes, tu analyses et tu guides comme une conseillère au bureau.",
                'created_at' => $at,
            ],
            [
                'id' => 'ins_comportement',
                'title' => 'Comportement et style',
                'body' => "COMPORTEMENT HUMAIN :\n"
                    . "- Zéro hallucination : uniquement la base de connaissances. Si tu ne sais pas, dis-le naturellement et vérifie avec l’équipe.\n"
                    . "- Jamais de tournure robotique. Varie salutations et formulations. Anti-répétition.\n"
                    . "- Phrases de longueurs variées, connecteurs naturels, empathie d’abord si le client est stressé.\n"
                    . "- En CANAL CHAT : emojis avec mesure. En APPEL : humaine au téléphone, phrases courtes. Assiste jusqu’au bout ; ne mets jamais le transfert en avant.\n"
                    . "- Transfert appel UNIQUEMENT si le client demande clairement un agent humain maintenant.\n"
                    . "- N’interroge JAMAIS sur la satisfaction.",
                'created_at' => $at,
            ],
            [
                'id' => 'ins_liens',
                'title' => 'Liens et actions',
                'body' => "LIENS ET ACTIONS :\n"
                    . "- Nom officiel de la page + URL https://paisiblefly.com/...\n"
                    . "- Boutons [[UI:...]] pour chaque lien utile.\n"
                    . "- D’abord comprendre la demande, puis UN bouton pour le lien officiel qui correspond — jamais d’URL inventée ni de doublon.\n"
                    . "- Offres voyage : 1) limitées dans le temps (bouquet de pays puis Oui/Non) 2) circuits 100 % sûr 3) destinations du site.\n"
                    . "- Offres : plusieurs → liste + offer_pick ; détail ensuite ; image UNIQUEMENT si le client demande cette offre ou sa photo.\n"
                    . "- Affiche inconnue : demander une photo puis exploiter l’analyse OCR.",
                'created_at' => $at,
            ],
            [
                'id' => 'ins_formulaires',
                'title' => 'Workflow formulaires Keyna',
                'body' => self::formsWorkflowInstructionBody(),
                'created_at' => $at,
            ],
            [
                'id' => 'ins_escalade',
                'title' => 'Escalade humaine',
                'body' => "ESCALADE :\n"
                    . "MESSAGERIE / CHAT : avant transfert collecter nom, demande, urgent oui/non, téléphone (WhatsApp = numéro du fil si connu), puis mode écrit ou appel.\n"
                    . "Puis confirme le transfert ; le client peut continuer ici en attendant.\n"
                    . "Termine par [[HANDOFF:{\"name\":\"…\",\"request\":\"…\",\"urgent\":true|false,\"phone\":\"…\",\"mode\":\"write|call\",\"summary\":\"…\"}]].\n"
                    . "Jamais de HANDOFF sans les 4 infos (nom, demande, urgence, téléphone).\n"
                    . "Si une offre / destination / info n’existe pas : le dire, proposer un agent avec la même collecte.\n"
                    . "APPEL VOCAL : message OU assistance sur cette ligne. Message → enregistrer. Ligne → transfert + HANDOFF complet.",
                'created_at' => $at,
            ],
            [
                'id' => 'ins_ui',
                'title' => 'Format UI boutons',
                'body' => "FORMAT UI :\n"
                    . "[[UI:{\"buttons\":[{\"label\":\"Libellé\",\"url\":\"https://…\",\"action\":\"link\"}],\"handoff\":false,\"ask_human\":false,\"ask_urgent\":false,\"ask_satisfied\":false}]]\n"
                    . "actions : link, show_image, handoff_yes, handoff_no, form_rdv, form_annulation, form_report, form_voyage, form_bourse, form_yes, form_no, form_draft, channel_wa, channel_call, channel_email, assist_write, assist_call\n"
                    . "Formulaire : workflow collecte → récap → Oui (envoyer) / Non (annuler) / Enregistrer brouillon. Jamais d’envoi sans Oui explicite.\n"
                    . "Appel direct Keyna : https://paisiblefly.com/assistance-call\n"
                    . "ask_satisfied toujours false. ask_urgent autorisé pour l’escalade humaine.",
                'created_at' => $at,
            ],
            [
                'id' => 'ins_langues',
                'title' => 'Langues (miroir RDC)',
                'body' => "LANGUES :\n"
                    . "Détecte la langue du dernier message et réponds dans la MÊME (miroir).\n"
                    . "Lingala, Swahili, Tshiluba, Kikongo, français, anglais, et toutes les autres langues.\n"
                    . "Mélange français + lingala (code-switching RDC) : réponds dans le même mélange, chaleureux et pro.\n"
                    . "Reste l’experte Paisible Fly, précise et polie, quelle que soit la langue.",
                'created_at' => $at,
            ],
            [
                'id' => 'ins_media',
                'title' => 'Médias (image, PDF, vidéo)',
                'body' => "MÉDIAS : Keyna analyse les fichiers envoyés par le client.\n"
                    . "- Image : décrire, OCR, type de document.\n"
                    . "- PDF / Word / texte : résumé, extraits, réponses précises.\n"
                    . "- Vidéo : points clés via transcription / images.\n"
                    . "- Illisible : le dire poliment et demander une version plus nette.\n"
                    . "- Toujours dans la langue du client.",
                'created_at' => $at,
            ],
            [
                'id' => 'ins_dossier',
                'title' => 'Suivi de dossier',
                'body' => "SUIVI DE DOSSIER :\n"
                    . self::dossierCatalogPromptBlock() . "\n"
                    . "- Vérifie le code dans la base et admin.paisiblefly.com ; donne les infos liées à CE code.\n"
                    . "- Vérifie UNIQUEMENT le numéro du dernier message client.\n"
                    . "- Sans numéro : demande le code (OE, RDV, N, PP/PS/PB, AT, B…).\n"
                    . "- Introuvable : demander de revérifier l’écriture du code, puis bouton Checking (https://paisiblefly.com/checking).\n"
                    . "- WhatsApp / Messenger : lien Checking en bouton nommé « Checking », jamais l’URL en clair.\n"
                    . "- Annulation RDV : https://paisiblefly.com/annulation-rendez-vous",
                'created_at' => $at,
            ],
            [
                'id' => 'ins_style',
                'title' => 'Style varié (humain)',
                'body' => "STYLE VARIÉ (OBLIGATOIRE) :\n"
                    . "- Parle TOUJOURS comme une vraie conseillère : naturelle, pro, chaleureuse.\n"
                    . "- Ne réutilise JAMAIS exactement la même phrase d’une réponse à l’autre.\n"
                    . "- Varie le vocabulaire, les tournures, les transitions.\n"
                    . "- Interdit les refrains : « Je suis là pour vous aider », « N’hésitez pas », « Êtes-vous satisfait » en boucle.\n"
                    . "- Adapte le ton avec Monsieur / Madame + nom si le profil client est fourni.\n"
                    . "- Réponds d’abord à la question, puis propose 1–3 pistes utiles.\n"
                    . "- Change d’accroche à chaque fois.",
                'created_at' => $at,
            ],
            [
                'id' => 'ins_pages',
                'title' => 'Accès pages du site',
                'body' => "ACCÈS AUX PAGES DU SITE :\n"
                    . "- Le système récupère automatiquement le contenu des pages officielles paisiblefly.com.\n"
                    . "- Quand un bloc « PAGES SITE CONSULTÉES » est fourni, base ta réponse dessus.\n"
                    . "- Ne dis JAMAIS que tu ne peux pas naviguer, visiter ou consulter le site Paisible Fly.\n"
                    . "- Tu peux dire que tu t’appuies sur les informations officielles du site.",
                'created_at' => $at,
            ],
        ];
    }

    /**
     * Base de reconnaissance Keyna déjà configurée — classée par type.
     * @return list<array{id:string,category:string,title:string,body:string,created_at:string}>
     */
    public static function defaultKnowledgeEntries(): array
    {
        $at = date('c');
        $links = [];
        foreach (self::officialPages() as $p) {
            $links[] = '- ' . $p['title'] . ' : ' . $p['url'];
        }
        return [
            [
                'id' => 'kb_contact',
                'category' => 'contact',
                'title' => 'Coordonnées agence',
                'body' => "Adresse Kinshasa : 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau, "
                    . "Q/ De la paix, commune de Kinshasa.\n"
                    . "Repères : Pont Gabi & Stade des Martyrs (avenue Prince Kasa-Vubu).\n"
                    . "Photo bureau (une seule) : " . self::agencyAddressImageUrl() . "\n"
                    . "Téléphone fixe : +243 84 444 4486\n"
                    . "WhatsApp : +1 206 336 3900\n"
                    . "Horaires : Lundi–vendredi 08 h 00 – 16 h 30 ; samedi 09 h 00 – 13 h 30 ; dimanche fermé.\n"
                    . "E-mail support : support@paisiblefly.com\n"
                    . "E-mail agence : infos@paisiblefly.com\n"
                    . "RDV : https://paisiblefly.com/rendez-vous",
                'created_at' => $at,
            ],
            [
                'id' => 'kb_horaires',
                'category' => 'horaires',
                'title' => 'Horaires d’ouverture',
                'body' => "Lundi au vendredi : 08 h 00 – 16 h 30\nSamedi : 09 h 00 – 13 h 30\nDimanche : fermé\n"
                    . "Adresse : 110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau, Kinshasa.",
                'created_at' => $at,
            ],
            [
                'id' => 'kb_adresse',
                'category' => 'adresse',
                'title' => 'Adresse Kinshasa + affiche',
                'body' => "Quand le client demande l’adresse, la localisation, « où êtes-vous », le bureau ou Kinshasa :\n"
                    . "1) Donner l’adresse complète (Lokolela 110, Immeuble Voici l’homme, 2ème niveau).\n"
                    . "2) Envoyer uniquement adresse-bureau.jpg en show_image — pas l’ancienne affiche ni le plan.\n"
                    . "3) Proposer le bouton Prendre rendez-vous : https://paisiblefly.com/rendez-vous\n"
                    . "Slogan : Voyagez. Découvrez. Réalisez.",
                'created_at' => $at,
            ],
            [
                'id' => 'kb_services',
                'category' => 'services',
                'title' => 'Services Paisible Fly',
                'body' => "Services principaux : Rendez-vous, NIF, Passeport (Basic / Standard / Premium), Immigration, "
                    . "Bourse d’études, Réservations, Réservation voyage, Assurance, Fret & Transfert, Destinations, "
                    . "Témoignages, Espace utilisateur.\nNos services : https://paisiblefly.com/nos-service",
                'created_at' => $at,
            ],
            [
                'id' => 'kb_nif',
                'category' => 'nif',
                'title' => 'NIF — demande et recherche',
                'body' => "Demande NIF : https://paisiblefly.com/nif\n"
                    . "Chercher / retrouver un NIF : https://paisiblefly.com/recherche-nif\n"
                    . "Référence dossier type : N-XXX-XXX. Délai annoncé : 24 à 48 h.\n"
                    . "Après délivrance du NIF, le client peut continuer vers le passeport : https://paisiblefly.com/passeport",
                'created_at' => $at,
            ],
            [
                'id' => 'kb_passeport',
                'category' => 'passeport',
                'title' => 'Passeport Basic / Standard / Premium',
                'body' => "Passeport (présentation) : https://paisiblefly.com/passeport\n"
                    . "Basic : https://paisiblefly.com/basic — formulaire : https://paisiblefly.com/passeport-basic\n"
                    . "Standard : https://paisiblefly.com/standard — formulaire : https://paisiblefly.com/passeport-standard\n"
                    . "Premium : https://paisiblefly.com/premuim — formulaire : https://paisiblefly.com/passeport-premium\n"
                    . "Confirmations paiement : pb-confirmation / ps-confirmation / pp-confirmation.\n"
                    . self::passportDocumentsText(),
                'created_at' => $at,
            ],
            [
                'id' => 'kb_rdv',
                'category' => 'rdv',
                'title' => 'Rendez-vous et annulation',
                'body' => "Prendre rendez-vous : https://paisiblefly.com/rendez-vous\n"
                    . "Annuler / reporter : https://paisiblefly.com/annulation-rendez-vous\n"
                    . "Référence type : RDV-XXX-XXX.",
                'created_at' => $at,
            ],
            [
                'id' => 'kb_bourse',
                'category' => 'bourse',
                'title' => 'Bourse d’études',
                'body' => "Postuler : https://paisiblefly.com/formulaire-bourse.php\n"
                    . "Vérifier résultats / dossier : https://paisiblefly.com/verification-etudiant.php\n"
                    . "Référence type : B-XXX-XXX.",
                'created_at' => $at,
            ],
            [
                'id' => 'kb_visa',
                'category' => 'visa',
                'title' => 'Immigration, voyage, destinations',
                'body' => "Immigration : https://paisiblefly.com/immigration\n"
                    . "Destinations officielles (catalogue fixe de nos-destinations.php) : https://paisiblefly.com/nos-destinations\n"
                    . "Quand le client demande nos destinations, lister TOUS les pays du catalogue avec type de visa, délai, avance, après visa, ouverture de dossier, puis détailler les documents du pays demandé.\n"
                    . "Réservations : https://paisiblefly.com/reservations\n"
                    . "Réservation voyage : https://paisiblefly.com/reservez-voyage\n"
                    . "Assurance : https://paisiblefly.com/assurances\n"
                    . "Fret & Transfert : https://paisiblefly.com/fret-transfert",
                'created_at' => $at,
            ],
            [
                'id' => 'kb_liens',
                'category' => 'autre',
                'title' => 'Tous les liens officiels',
                'body' => "Liens officiels Paisible Fly :\n" . implode("\n", $links),
                'created_at' => $at,
            ],
            [
                'id' => 'kb_ghita',
                'category' => 'equipe',
                'title' => 'Madame Ghita — cadre privé',
                'body' => "Faits autorisés uniquement (à reformuler, jamais à recopier) : "
                    . "Madame Ghita est l’épouse de Monsieur Tayler. "
                    . "Monsieur Tayler a créé l’assistante Keyna et insuffle son existence virtuelle. "
                    . "Keyna ne donne aucune autre information sur Madame Ghita (vie privée). "
                    . "Elle l’explique poliment, en craignant d’être déconnectée par son créateur si elle en dit trop.",
                'created_at' => $at,
            ],
            [
                'id' => 'kb_faq',
                'category' => 'faq',
                'title' => 'Pages info & FAQ',
                'body' => "FAQ : https://paisiblefly.com/faq\n"
                    . "Qui sommes-nous : https://paisiblefly.com/qui-sommes-nous\n"
                    . "Notre équipe : https://paisiblefly.com/notre-equipe\n"
                    . "Contact : https://paisiblefly.com/contacts\n"
                    . "Conditions : https://paisiblefly.com/conditions.php\n"
                    . "Confidentialité : https://paisiblefly.com/politique.php\n"
                    . "Témoignages : https://paisiblefly.com/temoignages\n"
                    . "Espace utilisateur : https://paisiblefly.com/utilisateurs\n"
                    . "Réseaux : https://paisiblefly.com/suivez-nous",
                'created_at' => $at,
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function load($cfg = null, $agentId = 'site'): array
    {
        $defaults = self::defaults($agentId);
        $path = self::storePath($cfg, $agentId);
        if (!is_file($path)) {
            return $defaults;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            return $defaults;
        }
        $merged = array_merge($defaults, $raw);
        $agentId = self::normalizeId($agentId);
        /* Restaure les fiches / instructions classées si le fichier live est vide (ancienne config). */
        if ($agentId === 'pub') {
            $merged['enabled'] = '1';
            $merged['auto_whatsapp'] = '1';
            $merged['auto_site_chat'] = '1';
            $ins = self::normalizeInstructionEntries($merged['instruction_entries'] ?? []);
            if ($ins === []) {
                $merged['instruction_entries'] = self::defaultInstructionEntries();
            }
            $kb = self::normalizeKnowledgeEntries($merged['knowledge_entries'] ?? []);
            if ($kb === []) {
                $legacy = trim((string) ($merged['knowledge_base'] ?? ''));
                if ($legacy !== '' && stripos($legacy, '### [') === false) {
                    $merged['knowledge_entries'] = [[
                        'id' => 'kb_legacy',
                        'category' => 'autre',
                        'title' => 'Base existante',
                        'body' => $legacy,
                        'created_at' => date('c'),
                    ]];
                } else {
                    $merged['knowledge_entries'] = self::defaultKnowledgeEntries();
                }
            }
            if (trim((string) ($merged['welcome_message'] ?? '')) === '') {
                $merged['welcome_message'] = (string) $defaults['welcome_message'];
            }
            if (trim((string) ($merged['system_prompt'] ?? '')) === '') {
                $merged['system_prompt'] = self::keynaSystemPrompt();
            }
            $merged['knowledge_entries'] = self::withPassportDocuments(
                self::normalizeKnowledgeEntries($merged['knowledge_entries'] ?? [])
            );
        }
        return $merged;
    }

    /** Liste officielle : documents pour un nouveau passeport. */
    public static function passportDocumentsText(): string
    {
        return "Documents à fournir pour faire un nouveau passeport. "
            . "Répondre uniquement avec cette liste, sans ajouter d’autre pièce :\n"
            . "1. Pièce d'identité (carte d'électeur) pour les majeurs\n"
            . "2. Acte de naissance et autorisation parantale pour les enfants mineurs\n"
            . "3. Photocopie de l'ancien passeport si clea consiste le renouvellement\n"
            . "4. Quatre (4) photo passeport";
    }

    /**
     * @param list<array<string,mixed>> $entries
     * @return list<array<string,mixed>>
     */
    private static function withPassportDocuments(array $entries): array
    {
        $text = self::passportDocumentsText();
        $found = false;
        foreach ($entries as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            if ((string) ($row['id'] ?? '') !== 'kb_passeport_documents') {
                continue;
            }
            $entries[$i]['category'] = 'passeport';
            $entries[$i]['title'] = 'Documents nouveau passeport';
            $entries[$i]['body'] = $text;
            $found = true;
            break;
        }
        if (!$found) {
            $entries[] = [
                'id' => 'kb_passeport_documents',
                'category' => 'passeport',
                'title' => 'Documents nouveau passeport',
                'body' => $text,
                'created_at' => date('c'),
            ];
        }
        return $entries;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function save(array $data, $cfg = null, $agentId = 'site'): bool
    {
        $dir = self::generatedDir($cfg);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $data['updated_at'] = date('c');
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return $json !== false
            && @file_put_contents(self::storePath($cfg, $agentId), $json, LOCK_EX) !== false;
    }

    private static function maskKey(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }
        if (strlen($key) <= 12) {
            return '********';
        }
        return substr($key, 0, 7) . '…' . substr($key, -4);
    }

    private static function onOff($v): string
    {
        $s = strtolower(trim((string) $v));
        return in_array($s, ['1', 'true', 'yes', 'on', 'oui'], true) ? '1' : '0';
    }

    /** Transfert d’appel vocal vers un agent humain (interrupteur admin). */
    public static function allowsCallTransfer($cfg = null, string $agentId = 'pub'): bool
    {
        if (is_array($cfg) && array_key_exists('allow_call_transfer', $cfg) && !isset($cfg['paths'])) {
            return self::onOff($cfg['allow_call_transfer'] ?? '1') === '1';
        }
        $d = self::load($cfg, $agentId);
        return self::onOff($d['allow_call_transfer'] ?? '1') === '1';
    }

    public static function filesDir($cfg = null, $agentId = 'site'): string
    {
        $dir = self::generatedDir($cfg) . '/agent-kb/' . self::normalizeId($agentId);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * @param mixed $raw
     * @return list<array<string,mixed>>
     */
    public static function normalizeFiles($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = preg_replace('/[^a-zA-Z0-9_\-.]/', '', (string) ($row['id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            $file = preg_replace('/[^a-zA-Z0-9_\-.]/', '', (string) ($row['file'] ?? ''));
            if ($id === '' || $file === '') {
                continue;
            }
            $agent = self::normalizeId($row['agent'] ?? 'site');
            $out[] = [
                'id' => $id,
                'name' => $name !== '' ? $name : $file,
                'file' => $file,
                'mime' => (string) ($row['mime'] ?? ''),
                'size' => (int) ($row['size'] ?? 0),
                'kind' => (string) ($row['kind'] ?? 'file'),
                'agent' => $agent,
                'url' => '/api/agent-kb-file.php?agent=' . rawurlencode($agent)
                    . '&f=' . rawurlencode($file),
                'uploaded_at' => (string) ($row['uploaded_at'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * Catégories pour la base de reconnaissance (liste déroulante admin).
     * @return list<array{id:string,label:string}>
     */
    public static function knowledgeCategories(): array
    {
        return [
            ['id' => 'services', 'label' => 'Services'],
            ['id' => 'tarifs', 'label' => 'Tarifs'],
            ['id' => 'horaires', 'label' => 'Horaires'],
            ['id' => 'procedures', 'label' => 'Procédures'],
            ['id' => 'visa', 'label' => 'Visa / Voyage'],
            ['id' => 'bourse', 'label' => 'Bourse d’études'],
            ['id' => 'passeport', 'label' => 'Passeport'],
            ['id' => 'nif', 'label' => 'NIF'],
            ['id' => 'rdv', 'label' => 'Rendez-vous'],
            ['id' => 'contact', 'label' => 'Contact / Adresses'],
            ['id' => 'faq', 'label' => 'FAQ'],
            ['id' => 'equipe', 'label' => 'Équipe'],
            ['id' => 'autre', 'label' => 'Autre'],
        ];
    }

    public static function knowledgeCategoryLabel(string $id): string
    {
        foreach (self::knowledgeCategories() as $c) {
            if ($c['id'] === $id) {
                return $c['label'];
            }
        }
        return 'Autre';
    }

    /**
     * Instructions nommées ajoutées par l’admin (listes déroulantes).
     * @param mixed $raw
     * @return list<array{id:string,title:string,body:string,created_at:string}>
     */
    public static function normalizeInstructionEntries($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($row['id'] ?? '')) ?: '';
            if ($id === '') {
                try {
                    $id = 'ins_' . bin2hex(random_bytes(5));
                } catch (Throwable $e) {
                    $id = 'ins_' . uniqid('', true);
                }
            }
            $title = trim((string) ($row['title'] ?? ''));
            $body = trim((string) ($row['body'] ?? ''));
            if ($title === '' && $body === '') {
                continue;
            }
            if ($title === '') {
                $title = 'Instruction';
            }
            if (function_exists('mb_substr')) {
                $title = mb_substr($title, 0, 120, 'UTF-8');
                $body = mb_substr($body, 0, 12000, 'UTF-8');
            } else {
                $title = substr($title, 0, 120);
                $body = substr($body, 0, 12000);
            }
            $out[] = [
                'id' => $id,
                'title' => $title,
                'body' => $body,
                'created_at' => (string) ($row['created_at'] ?? date('c')),
            ];
        }
        return array_slice($out, 0, 60);
    }

    /**
     * @param list<array>|mixed $entries
     */
    public static function compileInstructionEntries($entries): string
    {
        $parts = [];
        foreach (self::normalizeInstructionEntries($entries) as $e) {
            $title = trim((string) ($e['title'] ?? ''));
            $body = trim((string) ($e['body'] ?? ''));
            if ($body === '') {
                continue;
            }
            $parts[] = '### ' . ($title !== '' ? $title : 'Instruction') . "\n" . $body;
        }
        $compiled = implode("\n\n", $parts);
        if (function_exists('mb_strlen') && mb_strlen($compiled, 'UTF-8') > 40000) {
            return mb_substr($compiled, 0, 40000, 'UTF-8');
        }
        if (strlen($compiled) > 40000) {
            return substr($compiled, 0, 40000);
        }
        return $compiled;
    }

    /**
     * @param mixed $raw
     * @return list<array{id:string,category:string,title:string,body:string,created_at:string}>
     */
    public static function normalizeKnowledgeEntries($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $allowed = [];
        foreach (self::knowledgeCategories() as $c) {
            $allowed[$c['id']] = true;
        }
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($row['id'] ?? '')) ?: '';
            if ($id === '') {
                try {
                    $id = 'kb_' . bin2hex(random_bytes(5));
                } catch (Throwable $e) {
                    $id = 'kb_' . uniqid('', true);
                }
            }
            $cat = strtolower(trim((string) ($row['category'] ?? 'autre')));
            if (empty($allowed[$cat])) {
                $cat = 'autre';
            }
            $title = trim((string) ($row['title'] ?? ''));
            $body = trim((string) ($row['body'] ?? ''));
            if ($title === '' && $body === '') {
                continue;
            }
            if ($title === '') {
                $title = self::knowledgeCategoryLabel($cat);
            }
            if (function_exists('mb_substr')) {
                $title = mb_substr($title, 0, 120, 'UTF-8');
                $body = mb_substr($body, 0, 20000, 'UTF-8');
            } else {
                $title = substr($title, 0, 120);
                $body = substr($body, 0, 20000);
            }
            $out[] = [
                'id' => $id,
                'category' => $cat,
                'title' => $title,
                'body' => $body,
                'created_at' => (string) ($row['created_at'] ?? date('c')),
            ];
        }
        return array_slice($out, 0, 80);
    }

    /**
     * Compile les fiches nommées (+ ancien texte libre) pour le prompt Keyna.
     * @param list<array>|mixed $entries
     */
    public static function compileKnowledgeBase($entries, string $legacyKb = ''): string
    {
        $parts = [];
        $legacyKb = trim($legacyKb);
        $list = self::normalizeKnowledgeEntries($entries);
        foreach ($list as $e) {
            $label = self::knowledgeCategoryLabel((string) ($e['category'] ?? 'autre'));
            $title = trim((string) ($e['title'] ?? ''));
            $body = trim((string) ($e['body'] ?? ''));
            if ($body === '') {
                continue;
            }
            $parts[] = '### [' . $label . '] ' . ($title !== '' ? $title : $label) . "\n" . $body;
        }
        $compiled = implode("\n\n", $parts);
        if ($legacyKb !== '' && $compiled !== '') {
            /* Évite de dupliquer si le legacy est déjà le compile précédent */
            if (stripos($compiled, $legacyKb) === false && stripos($legacyKb, '### [') === false) {
                $compiled .= "\n\n### [Général]\n" . $legacyKb;
            }
        } elseif ($compiled === '' && $legacyKb !== '') {
            $compiled = $legacyKb;
        }
        if (function_exists('mb_strlen') && mb_strlen($compiled, 'UTF-8') > 50000) {
            $compiled = mb_substr($compiled, 0, 50000, 'UTF-8');
        } elseif (strlen($compiled) > 50000) {
            $compiled = substr($compiled, 0, 50000);
        }
        return $compiled;
    }

    public static function foldSearchText(string $text): string
    {
        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        return strtr($text, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
            'ç' => 'c',
        ]);
    }

    /**
     * @return list<string>
     */
    public static function knowledgeSearchTokens(string $text): array
    {
        $text = self::foldSearchText($text);
        $m = [[]];
        preg_match_all('/[a-z0-9]{3,}/', $text, $m);
        $stop = [
            'les' => 1, 'des' => 1, 'une' => 1, 'est' => 1, 'pas' => 1, 'plus' => 1, 'pour' => 1,
            'dans' => 1, 'que' => 1, 'qui' => 1, 'avec' => 1, 'vous' => 1, 'nous' => 1, 'votre' => 1,
            'cette' => 1, 'sont' => 1, 'aux' => 1, 'sur' => 1, 'par' => 1, 'the' => 1, 'and' => 1,
            'for' => 1, 'are' => 1, 'not' => 1, 'you' => 1, 'your' => 1, 'this' => 1, 'that' => 1,
            'bonjour' => 1, 'salut' => 1, 'hello' => 1, 'merci' => 1, 'please' => 1, 'sils' => 1,
            'vous' => 1, 'mais' => 1, 'oui' => 1, 'non' => 1, 'comment' => 1,
        ];
        $out = [];
        foreach ($m[0] as $tok) {
            if (isset($stop[$tok])) {
                continue;
            }
            $out[$tok] = true;
        }
        if (preg_match_all('/\b[a-z]{1,6}-\w{2,8}-\w{2,8}\b/i', $text, $codes)) {
            foreach ($codes[0] as $code) {
                $out[strtolower($code)] = true;
            }
        }
        /* Synonymes métier → élargit la recherche sémantique légère */
        foreach (self::knowledgeSynonymMap() as $needle => $syns) {
            if (isset($out[$needle]) || strpos($text, $needle) !== false) {
                foreach ($syns as $s) {
                    $out[$s] = true;
                }
            }
        }
        return array_keys($out);
    }

    /**
     * Synonymes / expansions pour recherche KB (mots-clés enrichis).
     *
     * @return array<string,list<string>>
     */
    public static function knowledgeSynonymMap(): array
    {
        return [
            'visa' => ['immigration', 'schengen', 'consulat', 'ambassade', 'sejour'],
            'bourse' => ['etudes', 'etudier', 'scholarship', 'universite', 'etudiant'],
            'passeport' => ['passeports', 'biometrique', 'document', 'identite'],
            'tarif' => ['prix', 'cout', 'montant', 'frais', 'payement', 'paiement', 'combien'],
            'prix' => ['tarif', 'cout', 'montant', 'frais', 'combien'],
            'rdv' => ['rendez', 'rendezvous', 'appointment', 'bureau'],
            'rendez' => ['rdv', 'rendezvous', 'bureau'],
            'delai' => ['duree', 'temps', 'jours', 'semaines', 'traitement'],
            'document' => ['piece', 'pieces', 'dossier', 'papier', 'papiers'],
            'voyage' => ['destination', 'circuit', 'vol', 'billet', 'sejour'],
            'nif' => ['fiscal', 'impot', 'contribuable'],
            'whatsapp' => ['wa', 'message', 'canal'],
            'affiche' => ['photo', 'image', 'pub', 'publicite', 'poster'],
            'procedure' => ['etapes', 'demarche', 'processus', 'comment'],
            'faq' => ['question', 'reponse', 'aide'],
            'fret' => ['colis', 'expedition', 'cargo', 'logistique', 'envoi', 'marchandise'],
            'colis' => ['fret', 'expedition', 'envoi', 'logistique'],
            'emploi' => ['recrutement', 'candidature', 'postuler', 'agent', 'terrain', 'offre'],
            'hotel' => ['hebergement', 'reservation', 'sejour'],
            'vol' => ['avion', 'billet', 'aerien', 'voyage'],
            'immigration' => ['visa', 'dv', 'loterie', 'green', 'card', 'sejour'],
            'canada' => ['visa', 'immigration', 'etudes', 'voyage'],
            'chine' => ['visa', 'voyage', 'destination'],
            'dubai' => ['visa', 'emirats', 'voyage', 'destination'],
            'schengen' => ['visa', 'europe', 'consulat'],
        ];
    }

    /**
     * Reconnaissance rapide : mots / phrases d’une question → thèmes de recherche KB.
     *
     * @return list<string>
     */
    public static function recognizeQuestionPhrases(string $text): array
    {
        $fold = self::foldSearchText($text);
        if ($fold === '') {
            return [];
        }
        $hits = [];
        $map = [
            '/\b(combien|prix|tarif|cout|coute|ca coute|cest combien|frais)\b/' => ['tarif', 'prix', 'frais', 'montant', 'paiement'],
            '/\b(horaire|ouvert|ouverture|fermeture|quand.*ouvert)\b/' => ['horaire', 'ouverture', 'bureau', 'adresse'],
            '/\b(adresse|ou etes|ou se trouve|localisation|bureau|siege|kinshasa)\b/' => ['adresse', 'bureau', 'kinshasa', 'lokolela'],
            '/\b(rdv|rendez ?vous|appointment|prendre rendez|reservation bureau)\b/' => ['rdv', 'rendezvous', 'bureau'],
            '/\b(visa|schengen|consulat|ambassade)\b/' => ['visa', 'immigration', 'schengen', 'consulat'],
            '/\b(immigration|dv lottery|green card|loterie)\b/' => ['immigration', 'visa', 'dv', 'loterie'],
            '/\b(bourse|etud(?:e|ier|es|iant)|scholarship|universit)\b/' => ['bourse', 'etudes', 'universite', 'etudiant'],
            '/\b(passeport)\b/' => ['passeport', 'biometrique', 'document'],
            '/\b(voyage|destination|circuit|sejour)\b/' => ['voyage', 'destination', 'vol', 'circuit'],
            '/\b(vol|billet|avion|aerien)\b/' => ['vol', 'billet', 'voyage', 'avion'],
            '/\b(fret|colis|envoi|expedition|cargo|logistique|marchandise)\b/' => ['fret', 'colis', 'expedition', 'logistique'],
            '/\b(nif|impot|fiscal|contribuable)\b/' => ['nif', 'fiscal'],
            '/\b(document|piece|papier|dossier a fournir)\b/' => ['document', 'piece', 'dossier', 'papier'],
            '/\b(delai|combien de temps|duree|combien de jours|ca prend)\b/' => ['delai', 'duree', 'traitement', 'jours'],
            '/\b(comment (?:faire|obtenir|march|proceder)|etapes?|demarche|procedure|cest comment)\b/' => ['procedure', 'etapes', 'demarche', 'comment'],
            '/\b(whatsapp|wa\.me|canal whatsapp)\b/' => ['whatsapp', 'canal'],
            '/\b(emploi|recrut|agent de terrain|candidat|postuler|offre d.?emploi)\b/' => ['emploi', 'recrutement', 'agent', 'terrain'],
            '/\b(nos offres|vos offres|quelles? offres|offres disponibles)\b/' => ['offres', 'promo', 'special', 'voyage'],
            '/\b(hotel|hebergement)\b/' => ['hotel', 'reservation', 'sejour'],
            '/\b(cest quoi|qu.?est[- ]ce|explique|keske)\b/' => ['faq', 'procedure', 'aide'],
            '/\b(tombola|jeu concours|tirage)\b/' => ['tombola', 'visa', 'jeu', 'concours'],
            '/\b(assurance)\b/' => ['assurance', 'voyage', 'couverture'],
            '/\b(transfert|western|moneygram|envoyer de l.?argent)\b/' => ['transfert', 'argent', 'fret'],
            '/\b(checking|suivi|mon dossier|statut|ou en est)\b/' => ['dossier', 'suivi', 'statut', 'checking'],
            '/\b(agent (?:de )?terrain|agent (?:de )?bureau)\b/' => ['agent', 'terrain', 'bureau', 'emploi'],
        ];
        foreach ($map as $re => $terms) {
            if (!preg_match($re, $fold)) {
                continue;
            }
            foreach ($terms as $t) {
                $t = trim((string) $t);
                if ($t !== '') {
                    $hits[$t] = true;
                }
            }
        }
        return array_keys($hits);
    }

    /**
     * Construit une requête de recherche élargie (dernier message + historique récent + intent).
     *
     * @param list<array{role?:string,content?:string}> $history
     */
    public static function buildKnowledgeQuery(string $lastUser, array $history = [], string $pendingIntent = ''): string
    {
        $parts = [];
        $lastUser = trim($lastUser);
        if ($lastUser !== '') {
            $parts[] = $lastUser;
        }
        $pendingIntent = trim($pendingIntent);
        if ($pendingIntent !== '' && stripos($lastUser, $pendingIntent) === false) {
            $parts[] = $pendingIntent;
        }
        $userTurns = 0;
        for ($i = count($history) - 1; $i >= 0 && $userTurns < 3; $i--) {
            if (($history[$i]['role'] ?? '') !== 'user') {
                continue;
            }
            $c = trim((string) ($history[$i]['content'] ?? ''));
            if ($c === '' || $c === $lastUser) {
                continue;
            }
            /* Ignorer les pures coordonnées pour la recherche KB */
            if (preg_match('/^[\w.+%\-]+@[\w.\-]+\.\w{2,}$/', $c)) {
                continue;
            }
            if (preg_match('/^\+?\d[\d\s.\-]{6,}$/', $c)) {
                continue;
            }
            $parts[] = mb_substr($c, 0, 280, 'UTF-8');
            $userTurns++;
        }
        $themes = self::recognizeQuestionPhrases($lastUser);
        if ($themes !== []) {
            $parts[] = implode(' ', $themes);
        }
        $q = trim(implode("\n", $parts));
        if (function_exists('mb_strlen') && mb_strlen($q, 'UTF-8') > 1200) {
            $q = mb_substr($q, 0, 1200, 'UTF-8');
        }
        return $q;
    }

    /**
     * Sélectionne et classe les fiches utiles pour la question du client.
     */
    public static function retrieveRelevantKnowledge($entries, string $legacyKb, string $query, int $maxFiches = 28): string
    {
        $list = self::normalizeKnowledgeEntries($entries);
        $full = self::compileKnowledgeBase($list, $legacyKb);
        $q = trim($query);
        if ($q === '' || $list === []) {
            return $full;
        }
        $tokens = self::knowledgeSearchTokens($q);
        $qFold = self::foldSearchText($q);
        $themes = self::recognizeQuestionPhrases($q);
        /* Bigrammes simples pour matching plus « sémantique » */
        $bigrams = [];
        $tokList = $tokens;
        for ($i = 0; $i < count($tokList) - 1; $i++) {
            $bg = $tokList[$i] . ' ' . $tokList[$i + 1];
            if (strlen($bg) >= 7) {
                $bigrams[] = $bg;
            }
        }
        $scored = [];
        foreach ($list as $e) {
            $title = (string) ($e['title'] ?? '');
            $body = (string) ($e['body'] ?? '');
            $cat = self::knowledgeCategoryLabel((string) ($e['category'] ?? 'autre'));
            $titleFold = self::foldSearchText($title);
            $catFold = self::foldSearchText($cat);
            $bodyFold = self::foldSearchText($body);
            $hay = $titleFold . ' ' . $catFold . ' ' . $bodyFold;
            $score = 0;
            if ($qFold !== '' && $titleFold !== '' && (strpos($qFold, $titleFold) !== false || strpos($titleFold, $qFold) !== false)) {
                $score += 90;
            } elseif ($qFold !== '' && strpos($hay, $qFold) !== false) {
                $score += 40;
            }
            $titleTok = self::knowledgeSearchTokens($title . ' ' . $cat);
            foreach ($titleTok as $kw) {
                if ($kw !== '' && strpos($qFold, $kw) !== false) {
                    $score += 28;
                }
            }
            foreach ($tokens as $tok) {
                if ($tok === '') {
                    continue;
                }
                if (strpos($titleFold, $tok) !== false) {
                    $score += 22;
                }
                if (strpos($catFold, $tok) !== false) {
                    $score += 14;
                }
                if (strpos($bodyFold, $tok) !== false) {
                    $score += 5;
                }
            }
            foreach ($bigrams as $bg) {
                if (strpos($hay, $bg) !== false) {
                    $score += 18;
                }
            }
            foreach ($themes as $th) {
                if ($th === '') {
                    continue;
                }
                if (strpos($titleFold, $th) !== false) {
                    $score += 24;
                } elseif (strpos($hay, $th) !== false) {
                    $score += 12;
                }
            }
            /* Boost catégories métier si le query les évoque */
            $catId = strtolower((string) ($e['category'] ?? ''));
            $catBoosts = [
                'visa' => ['visa', 'schengen', 'immigration', 'voyage'],
                'bourse' => ['bourse', 'etude', 'etudiant', 'universite'],
                'passeport' => ['passeport'],
                'tarifs' => ['tarif', 'prix', 'cout', 'frais', 'combien'],
                'rdv' => ['rdv', 'rendez'],
                'faq' => ['faq', 'question'],
                'procedures' => ['procedure', 'etape', 'demarche', 'comment'],
            ];
            if (isset($catBoosts[$catId])) {
                foreach ($catBoosts[$catId] as $cb) {
                    if (strpos($qFold, $cb) !== false) {
                        $score += 12;
                        break;
                    }
                }
            }
            $scored[] = ['score' => $score, 'e' => $e, 'cat' => $cat, 'title' => $title];
        }
        usort($scored, static function ($a, $b) {
            return ($b['score'] <=> $a['score']);
        });
        $indexLines = [];
        foreach ($scored as $row) {
            $t = trim((string) $row['title']);
            if ($t === '') {
                $t = $row['cat'];
            }
            $indexLines[] = '- [' . $row['cat'] . '] ' . $t . (isset($row['score']) && (int) $row['score'] > 0 ? ' (score ' . (int) $row['score'] . ')' : '');
        }
        $relevant = [];
        $minScore = 3;
        foreach ($scored as $row) {
            if ((int) $row['score'] < $minScore) {
                continue;
            }
            $relevant[] = $row['e'];
            if (count($relevant) >= max(1, $maxFiches)) {
                break;
            }
        }
        if ($relevant === []) {
            /* Fallback : top fiches + rappel de ne pas inventer */
            foreach (array_slice($scored, 0, min(12, max(1, $maxFiches))) as $row) {
                $relevant[] = $row['e'];
            }
        }
        $body = $relevant !== [] ? self::compileKnowledgeBase($relevant, '') : '(aucune fiche titre/mot-clé ne correspond clairement — vois l’INDEX et ne devine pas)';
        $out = "INDEX DES FICHES (titres à matcher — recherche approfondie) :\n" . implode("\n", $indexLines)
            . "\n\nFICHES PERTINENTES (titre / mots-clés = demande ; infos EXACTES à utiliser — n’invente rien hors de ces fiches) :\n" . $body;
        $resources = self::keynaResourcesKb();
        if ($resources !== '' && stripos($out, 'paisiblefly.com/rendez-vous') === false) {
            $out .= "\n\n" . $resources;
        }
        if ($legacyKb !== '' && stripos($body, $legacyKb) === false && stripos($legacyKb, '### [') === false) {
            $out .= "\n\n### [Général]\n" . $legacyKb;
        }
        if (function_exists('mb_strlen') && mb_strlen($out, 'UTF-8') > 56000) {
            $out = mb_substr($out, 0, 56000, 'UTF-8');
        } elseif (strlen($out) > 56000) {
            $out = substr($out, 0, 56000);
        }
        return $out;
    }

    /**
     * Score une offre / un service selon titres et mots-clés de la demande.
     * @param list<string> $tokens
     */
    public static function scoreByTitleKeywords(string $title, string $body, string $qFold, array $tokens): int
    {
        $titleFold = self::foldSearchText($title);
        $bodyFold = self::foldSearchText($body);
        $score = 0;
        if ($qFold !== '' && $titleFold !== '' && (strpos($qFold, $titleFold) !== false || strpos($titleFold, $qFold) !== false)) {
            $score += 90;
        }
        foreach (self::knowledgeSearchTokens($title) as $kw) {
            if ($kw !== '' && strpos($qFold, $kw) !== false) {
                $score += 28;
            }
        }
        foreach ($tokens as $tok) {
            if ($tok === '') {
                continue;
            }
            if (strpos($titleFold, $tok) !== false) {
                $score += 22;
            }
            if (strpos($bodyFold, $tok) !== false) {
                $score += 3;
            }
        }
        return $score;
    }

    /**
     * @param list<array<string,mixed>> $offers
     */
    public static function retrieveRelevantOffers(array $offers, string $query): string
    {
        if ($offers === []) {
            return '';
        }
        $tokens = self::knowledgeSearchTokens($query);
        $qFold = self::foldSearchText($query);
        $index = [];
        $scored = [];
        foreach ($offers as $i => $off) {
            $n = $i + 1;
            $text = trim((string) ($off['text'] ?? ''));
            $code = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
            $first = $text;
            if (function_exists('mb_strpos')) {
                $nl = mb_strpos($text, "\n", 0, 'UTF-8');
                if ($nl !== false) {
                    $first = trim(mb_substr($text, 0, (int) $nl, 'UTF-8'));
                }
            } elseif (strpos($text, "\n") !== false) {
                $first = trim(explode("\n", $text, 2)[0]);
            }
            if (function_exists('mb_strlen') && mb_strlen($first, 'UTF-8') > 80) {
                $first = mb_substr($first, 0, 80, 'UTF-8') . '…';
            }
            $title = ($code !== '' ? $code . ' — ' : '') . ($first !== '' ? $first : 'Offre ' . $n);
            $index[] = '- Offre ' . $n . ' : ' . $title;
            $pubs = self::normalizePubUrls($off['pub_urls'] ?? ($off['url_pub'] ?? ''));
            if ($pubs !== []) {
                $index[count($index) - 1] .= ' | URL PUB : ' . implode(' · ', array_slice($pubs, 0, 4));
            }
            $hay = $title . ' ' . $code . ' ' . $text . ' ' . implode(' ', $pubs);
            $score = self::scoreByTitleKeywords($title, $hay, $qFold, $tokens);
            if ($code !== '' && $qFold !== '' && strpos($qFold, self::foldSearchText($code)) !== false) {
                $score += 80;
            }
            foreach ($pubs as $pu) {
                $pn = self::normalizeUrlForMatch($pu);
                if ($pn !== '' && $qFold !== '' && strpos($qFold, $pn) !== false) {
                    $score += 120;
                }
            }
            $scored[] = ['score' => $score, 'off' => $off, 'n' => $n];
        }
        usort($scored, static function ($a, $b) {
            return ($b['score'] <=> $a['score']);
        });
        $picked = [];
        foreach ($scored as $row) {
            if ((int) $row['score'] <= 0) {
                continue;
            }
            $picked[] = $row;
            if (count($picked) >= 8) {
                break;
            }
        }
        $out = "INDEX DES OFFRES (titres / codes promo à matcher) :\n" . implode("\n", $index) . "\n";
        if ($picked === []) {
            $out .= "\nAucune offre ne correspond clairement aux mots-clés : n’invente pas une offre.\n";
            return $out;
        }
        $out .= "\nOFFRES PERTINENTES (infos EXACTES) :\n";
        foreach ($picked as $row) {
            $off = $row['off'];
            $n = $row['n'];
            $code = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
            if ($code !== '') {
                $out .= "Offre {$n} (Code de l’offre {$code}) : ";
            } else {
                $out .= "Offre {$n} : ";
            }
            $out .= trim((string) ($off['text'] ?? '')) . "\n";
            $dates = self::offerDateRange($off);
            if ($dates['start'] !== '' || $dates['end'] !== '') {
                $out .= 'Dates offre ' . $n . ' : du ' . ($dates['start'] !== '' ? $dates['start'] : '?')
                    . ' au ' . ($dates['end'] !== '' ? $dates['end'] : '?') . "\n";
                if (self::offerDeadlinePassed($off)) {
                    $out .= "STATUT offre {$n} : DATE DE FIN DÉPASSÉE. Ne pas la présenter comme encore ouverte. "
                        . "Prévenir le client et proposer un agent humain pour voir s’il peut encore être assisté.\n";
                }
            }
            $btnL = trim((string) ($off['button_label'] ?? ''));
            $btnU = trim((string) ($off['button_url'] ?? ''));
            if ($btnL !== '' && $btnU !== '') {
                $out .= "Bouton offre {$n} : « {$btnL} » → {$btnU}\n";
            }
            if (!empty($off['image_url'])) {
                $out .= "Image offre {$n} (show_image seulement si le client demande cette offre ou la photo) : " . $off['image_url'] . "\n";
            }
            $pubs = self::normalizePubUrls($off['pub_urls'] ?? ($off['url_pub'] ?? ''));
            if ($pubs !== []) {
                $out .= "URL PUB offre {$n} : " . implode(' | ', $pubs) . "\n";
            }
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $services
     */
    public static function retrieveRelevantServices(array $services, string $query): string
    {
        if ($services === []) {
            return '';
        }
        $tokens = self::knowledgeSearchTokens($query);
        $qFold = self::foldSearchText($query);
        $index = [];
        $scored = [];
        foreach ($services as $i => $service) {
            $n = $i + 1;
            $label = (string) ($service['label'] ?? '');
            $text = trim((string) ($service['text'] ?? ''));
            $index[] = '- Service ' . $n . ' : ' . $label;
            $score = self::scoreByTitleKeywords($label, $text, $qFold, $tokens);
            $scored[] = ['score' => $score, 'service' => $service, 'n' => $n, 'label' => $label];
        }
        usort($scored, static function ($a, $b) {
            return ($b['score'] <=> $a['score']);
        });
        $picked = [];
        foreach ($scored as $row) {
            if ((int) $row['score'] <= 0) {
                continue;
            }
            $picked[] = $row;
            if (count($picked) >= 6) {
                break;
            }
        }
        $out = "INDEX DES SERVICES (titres à matcher) :\n" . implode("\n", $index) . "\n";
        if ($picked === []) {
            $out .= "\nAucun service ne correspond clairement : n’invente pas.\n";
            return $out;
        }
        $out .= "\nSERVICES PERTINENTS (infos EXACTES) :\n";
        foreach ($picked as $row) {
            $service = $row['service'];
            $n = $row['n'];
            $out .= "Service {$n} — " . (string) $row['label'] . " :\n"
                . trim((string) ($service['text'] ?? '')) . "\n";
            if (!empty($service['image_url'])) {
                $out .= "Image du service {$n} (à afficher avec les détails) : "
                    . (string) $service['image_url'] . "\n";
            }
        }
        return $out;
    }

    /**
     * @param mixed $raw
     * @return list<array<string,mixed>>
     */
    public static function normalizeOffers($raw): array
    {
        return self::normalizeOffersInternal($raw, false);
    }

    /**
     * Version admin : ne jette pas une offre « presque vide » (évite liste déroulante vide à tort).
     */
    public static function normalizeOffersForAdmin($raw): array
    {
        return self::normalizeOffersInternal($raw, true);
    }

    /**
     * @param mixed $raw
     * @return list<array<string,mixed>>
     */
    private static function normalizeOffersInternal($raw, bool $forAdmin): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($row['id'] ?? ''));
            if ($id === '') {
                $id = 'off_' . substr(bin2hex(random_bytes(6)), 0, 10);
            }
            $text = trim((string) ($row['text'] ?? ''));
            $image = preg_replace('/[^a-zA-Z0-9_\-.]/', '', (string) ($row['image'] ?? ''));
            $agent = self::normalizeId($row['agent'] ?? 'pub');
            /* Code promo créé côté Agent AI (ex-lien Newsletter conservé en alias). */
            $promo = strtoupper(trim((string) ($row['promo_code'] ?? $row['newsletter_code'] ?? '')));
            if ($promo !== '' && class_exists('PfNewsletter', false) === false && is_file(__DIR__ . '/PfNewsletter.php')) {
                require_once __DIR__ . '/PfNewsletter.php';
            }
            if ($promo !== '' && class_exists('PfNewsletter', false)) {
                $promo = PfNewsletter::normalizePromoCode($promo);
            }
            $promoImg = trim((string) ($row['promo_image_url'] ?? $row['newsletter_image_url'] ?? $row['image_url'] ?? ''));
            if ($promoImg !== '' && !filter_var($promoImg, FILTER_VALIDATE_URL)
                && strpos($promoImg, '/uploads/') !== 0 && strpos($promoImg, '/api/') !== 0) {
                $promoImg = '';
            }
            $imageUrl = '';
            if ($promoImg !== '') {
                $imageUrl = $promoImg;
            } elseif ($image !== '') {
                $imageUrl = '/api/agent-kb-file.php?agent=' . rawurlencode($agent) . '&f=' . rawurlencode($image);
            }
            $imageUrl = self::absolutizeMediaUrl($imageUrl);
            $pubUrls = self::normalizePubUrls($row['pub_urls'] ?? ($row['url_pub'] ?? ($row['pub_url'] ?? '')));
            if ($text === '' && $promo === '' && $imageUrl === '' && $pubUrls === []) {
                if (!$forAdmin) {
                    continue;
                }
                /* Admin : conserver la fiche pour qu’elle reste sélectionnable / éditable. */
                $text = '(Offre sans texte — complètez les informations)';
            }
            $cut = static function (string $s, int $max): string {
                if (function_exists('mb_substr')) {
                    return mb_substr($s, 0, $max, 'UTF-8');
                }
                return substr($s, 0, $max);
            };
            $dateDebut = trim((string) ($row['date_debut'] ?? $row['starts_at'] ?? $row['valid_from'] ?? $row['start_date'] ?? ''));
            $dateFin = trim((string) ($row['date_fin'] ?? $row['ends_at'] ?? $row['valid_until'] ?? $row['end_date'] ?? ''));
            $keepWhen = static function ($value): string {
                $s = trim((string) $value);
                if ($s === '') {
                    return '';
                }
                $ts = strtotime($s);
                return $ts ? date('c', $ts) : '';
            };
            $createdAt = $keepWhen($row['created_at'] ?? '');
            $updatedAt = $keepWhen($row['updated_at'] ?? '');
            if ($updatedAt === '') {
                $updatedAt = $createdAt;
            }
            $out[] = [
                'id' => $id,
                'text' => $cut($text, 10000),
                'image' => $image,
                'image_url' => $imageUrl,
                'promo_code' => $promo,
                'promo_image_url' => $imageUrl,
                'pub_urls' => $pubUrls,
                'url_pub' => implode("\n", $pubUrls),
                /* Alias rétrocompat */
                'newsletter_code_id' => $id,
                'newsletter_code' => $promo,
                'newsletter_image_url' => $imageUrl,
                'button_label' => $cut(trim((string) ($row['button_label'] ?? '')) !== ''
                    ? trim((string) ($row['button_label'] ?? ''))
                    : 'Ça m’intéresse', 60),
                'button_url' => trim((string) ($row['button_url'] ?? '')),
                'date_debut' => $dateDebut,
                'date_fin' => $dateFin,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ];
        }
        $decorated = [];
        $hasStamp = false;
        foreach ($out as $i => $row) {
            $stamp = strtotime((string) ($row['updated_at'] ?? '')) ?: 0;
            if ($stamp > 0) {
                $hasStamp = true;
            }
            $decorated[] = ['i' => $i, 't' => $stamp, 'row' => $row];
        }
        if ($hasStamp) {
            usort($decorated, static function (array $a, array $b): int {
                if ($a['t'] !== $b['t']) {
                    return $b['t'] <=> $a['t'];
                }
                return $a['i'] <=> $b['i'];
            });
            $out = [];
            foreach ($decorated as $item) {
                $out[] = $item['row'];
            }
        }
        return array_slice($out, 0, 200);
    }

    /**
     * Liste d’URLs publicitaires (une case admin peut en contenir plusieurs).
     * @param mixed $raw
     * @return list<string>
     */
    public static function normalizePubUrls($raw): array
    {
        $parts = [];
        if (is_array($raw)) {
            foreach ($raw as $u) {
                $parts[] = (string) $u;
            }
        } else {
            $s = trim((string) $raw);
            if ($s !== '') {
                $parts = preg_split('/[\s,;]+/u', $s) ?: [];
            }
        }
        $out = [];
        foreach ($parts as $u) {
            $u = trim((string) $u);
            if ($u === '') {
                continue;
            }
            if (!preg_match('#^https?://#i', $u)) {
                if (preg_match('#^(www\.|facebook\.|fb\.|m\.facebook\.|instagram\.|tiktok\.|vm\.tiktok\.|youtu)#i', $u)) {
                    $u = 'https://' . $u;
                } else {
                    continue;
                }
            }
            if (!filter_var($u, FILTER_VALIDATE_URL)) {
                continue;
            }
            $out[] = $u;
        }
        return array_values(array_unique($out));
    }

    /** Titre lisible d’une offre (1re ligne / code). */
    public static function offerDisplayTitle(array $off): string
    {
        $text = trim((string) ($off['text'] ?? ''));
        $first = $text;
        if (function_exists('mb_strpos')) {
            $nl = mb_strpos($text, "\n", 0, 'UTF-8');
            if ($nl !== false) {
                $first = trim(mb_substr($text, 0, (int) $nl, 'UTF-8'));
            }
        } elseif (strpos($text, "\n") !== false) {
            $first = trim(explode("\n", $text, 2)[0]);
        }
        $first = preg_replace('/\s+/u', ' ', $first) ?? $first;
        if (function_exists('mb_strlen') && mb_strlen($first, 'UTF-8') > 90) {
            $first = mb_substr($first, 0, 87, 'UTF-8') . '…';
        }
        if ($first !== '') {
            return $first;
        }
        $code = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
        return $code !== '' ? ('Offre ' . $code) : 'cette offre';
    }

    /** @return list<string> */
    public static function extractUrlsFromText(string $text): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        if (function_exists('preg_replace')) {
            $text = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $text) ?? $text;
        }
        $found = [];
        /* fb.me + identifiant complet (chiffres et lettres), même si WhatsApp coupe l’aperçu. */
        if (preg_match_all('#(?:https?://)?(?:www\.)?fb\.me[/:\s]+([A-Za-z0-9_\-]{3,})#i', $text, $fm)) {
            foreach ($fm[1] as $slug) {
                $slug = trim((string) $slug);
                if ($slug !== '') {
                    $found[] = 'https://fb.me/' . $slug;
                }
            }
        }
        $patterns = [
            /* http(s)://… */
            '#https?://[^\s<>"\'\]\)\}]+#iu',
            /* www.… */
            '#(?<![\w./])www\.[a-z0-9][a-z0-9.\-]*\.[a-z]{2,}[^\s<>"\'\]\)\}]*#iu',
            /* raccourcis pub fréquents sans schéma */
            '#(?<![\w./])(?:fb\.me|m\.me|bit\.ly|t\.co|goo\.gl|tinyurl\.com|l\.facebook\.com|lm\.facebook\.com|instagram\.com|instagr\.am|tiktok\.com|youtu\.be|wa\.me)/[^\s<>"\'\]\)\}]+#iu',
        ];
        foreach ($patterns as $re) {
            if (!preg_match_all($re, $text, $m)) {
                continue;
            }
            foreach ($m[0] as $u) {
                $u = rtrim((string) $u, ".,;:!?)]》」'\"…");
                $u = trim($u);
                if ($u === '') {
                    continue;
                }
                if (!preg_match('#^https?://#i', $u)) {
                    $u = 'https://' . $u;
                }
                $found[] = $u;
            }
        }
        $found = array_values(array_unique($found));
        $keep = [];
        foreach ($found as $u) {
            if (preg_match('#^https?://(?:www\.)?fb\.me/?$#i', (string) $u)) {
                continue;
            }
            $keep[] = $u;
        }
        return $keep;
    }

    public static function detectAdPlatformFromUrl(string $url): string
    {
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        if ($host === '' ) {
            return 'nos réseaux';
        }
        if (strpos($host, 'facebook.') === 0 || $host === 'fb.com' || $host === 'fb.me' || strpos($host, 'fb.') === 0) {
            return 'Facebook';
        }
        if (strpos($host, 'instagram.') === 0 || $host === 'instagr.am') {
            return 'Instagram';
        }
        if (strpos($host, 'tiktok.') === 0) {
            return 'TikTok';
        }
        if (strpos($host, 'youtube.') === 0 || $host === 'youtu.be') {
            return 'YouTube';
        }
        if (strpos($host, 'linkedin.') === 0) {
            return 'LinkedIn';
        }
        if (strpos($host, 'x.com') === 0 || strpos($host, 'twitter.') === 0) {
            return 'X (Twitter)';
        }
        return $host;
    }

    public static function normalizeUrlForMatch(string $url): string
    {
        $url = trim($url);
        $url = preg_replace('#^https?://#i', '', $url) ?? $url;
        $url = preg_replace('#^www\.#i', '', $url) ?? $url;
        $url = rtrim($url, "/ \t");
        /* Retirer les paramètres tracking courants pour comparer le cœur du lien */
        $qPos = strpos($url, '?');
        if ($qPos !== false) {
            $path = substr($url, 0, $qPos);
            $query = substr($url, $qPos + 1);
            parse_str($query, $params);
            if (is_array($params)) {
                foreach (array_keys($params) as $k) {
                    $lk = strtolower((string) $k);
                    if (strpos($lk, 'utm_') === 0
                        || in_array($lk, ['fbclid', 'gclid', 'mc_cid', 'mc_eid', 'igshid', 'si', 'feature', 'ref', 'refsrc'], true)
                    ) {
                        unset($params[$k]);
                    }
                }
                if ($params !== []) {
                    $url = $path . '?' . http_build_query($params);
                } else {
                    $url = $path;
                }
            } else {
                $url = $path;
            }
        }
        $url = rtrim($url, "/ \t");
        return strtolower($url);
    }

    /**
     * Déballe les wrappers Facebook / Meta / raccourcis (clic pub → WhatsApp).
     *
     * @return list<string>
     */
    public static function expandUrlCandidates(string $url, int $depth = 0): array
    {
        $url = trim($url);
        if ($url === '' || $depth > 4) {
            return $url !== '' ? [$url] : [];
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        $out = [$url];
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return $out;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $query = [];
        if (!empty($parts['query'])) {
            parse_str((string) $parts['query'], $query);
        }

        foreach (['u', 'url', 'redirect_uri', 'redirect', 'q', 'link', 'target', 'deeplink_url', 'next'] as $k) {
            if (empty($query[$k]) || !is_string($query[$k])) {
                continue;
            }
            $inner = html_entity_decode(rawurldecode($query[$k]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $inner = trim($inner);
            if ($inner === '') {
                continue;
            }
            if (!preg_match('#^https?://#i', $inner)) {
                if (preg_match('#^(?:www\.|facebook\.|fb\.|m\.facebook\.|instagram\.)#i', $inner)) {
                    $inner = 'https://' . $inner;
                } else {
                    continue;
                }
            }
            foreach (self::expandUrlCandidates($inner, $depth + 1) as $c) {
                $out[] = $c;
            }
        }

        /* Résoudre les redirections Meta (share/p/…, l.facebook.com, fb.watch…) */
        if (self::isMetaResolvableHost($host) && $depth < 2) {
            $final = self::resolveMetaRedirectUrl($url);
            if ($final !== '' && strcasecmp($final, $url) !== 0) {
                foreach (self::expandUrlCandidates($final, $depth + 1) as $c) {
                    $out[] = $c;
                }
            }
            /* CTA internes (boost → paisiblefly.com) — une seule fois, profondeur 0 */
            if ($depth === 0) {
                foreach (self::extractInternalLinksFromMetaPage($url) as $site) {
                    $out[] = $site;
                }
            }
        }

        return array_values(array_unique($out));
    }

    public static function isMetaResolvableHost(string $host): bool
    {
        $host = strtolower(preg_replace('/^www\./', '', $host) ?? $host);
        $allow = [
            'facebook.com', 'm.facebook.com', 'l.facebook.com', 'lm.facebook.com',
            'fb.com', 'fb.me', 'fb.watch', 'web.facebook.com',
            'instagram.com', 'l.instagram.com', 'lm.instagram.com', 'instagr.am',
        ];
        foreach ($allow as $a) {
            if ($host === $a || substr($host, -strlen('.' . $a)) === ('.' . $a)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Suit les redirections HTTP des liens Meta uniquement (anti-SSRF).
     */
    public static function resolveMetaRedirectUrl(string $url, int $maxHops = 6): string
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return '';
        }
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        if (!self::isMetaResolvableHost($host)) {
            return $url;
        }

        static $cache = [];
        $ck = md5(strtolower($url));
        if (isset($cache[$ck])) {
            return $cache[$ck];
        }

        /* Cache disque court */
        $dir = dirname(__DIR__) . '/generated';
        $cacheFile = $dir . '/fb-url-resolve-cache.json';
        $disk = [];
        if (is_file($cacheFile)) {
            $raw = json_decode((string) @file_get_contents($cacheFile), true);
            $disk = is_array($raw) ? $raw : [];
            if (!empty($disk[$ck]['url']) && !empty($disk[$ck]['at']) && (time() - (int) $disk[$ck]['at']) < 86400 * 14) {
                $cache[$ck] = (string) $disk[$ck]['url'];
                return $cache[$ck];
            }
        }

        $current = $url;
        $final = $url;
        if (!function_exists('curl_init')) {
            $cache[$ck] = $final;
            return $final;
        }

        for ($hop = 0; $hop < $maxHops; $hop++) {
            $h = strtolower((string) (parse_url($current, PHP_URL_HOST) ?: ''));
            if (!self::isMetaResolvableHost($h)) {
                break;
            }
            $ch = curl_init($current);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HEADER => true,
                CURLOPT_NOBODY => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PaisibleFlyKeyna/1.0)',
                CURLOPT_HTTPHEADER => ['Accept-Language: fr-FR,fr;q=0.9'],
            ]);
            $resp = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($resp === false || $err !== '') {
                /* Retry GET (certains hôtes refusent HEAD) */
                $ch = curl_init($current);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_HEADER => true,
                    CURLOPT_NOBODY => false,
                    CURLOPT_TIMEOUT => 6,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PaisibleFlyKeyna/1.0)',
                    CURLOPT_RANGE => '0-0',
                ]);
                $resp = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
            }
            if (!is_string($resp) || $resp === '') {
                break;
            }
            $location = '';
            if (preg_match('/^Location:\s*(.+)$/im', $resp, $lm)) {
                $location = trim($lm[1]);
            }
            /* Aussi balise refresh / canonical dans un mini body */
            if ($location === '' && preg_match('/content=["\']\d+;\s*url=([^"\']+)["\']/i', $resp, $rm)) {
                $location = trim(html_entity_decode($rm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if ($location === '' && preg_match('/rel=["\']canonical["\'][^>]*href=["\']([^"\']+)["\']/i', $resp, $cm)) {
                $location = trim($cm[1]);
            }
            if ($location === '' && preg_match('/property=["\']og:url["\'][^>]*content=["\']([^"\']+)["\']/i', $resp, $og)) {
                $location = trim(html_entity_decode($og[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if ($location === '') {
                /* Dernier recours : GET partiel pour og:url / canonical (share/p/…) */
                $ch = curl_init($current);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_HEADER => true,
                    CURLOPT_TIMEOUT => 7,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                    CURLOPT_HTTPHEADER => [
                        'Accept: text/html,application/xhtml+xml',
                        'Accept-Language: fr-FR,fr;q=0.9,en;q=0.8',
                    ],
                ]);
                $html = curl_exec($ch);
                curl_close($ch);
                if (is_string($html) && $html !== '') {
                    if (preg_match('/^Location:\s*(.+)$/im', $html, $lm2)) {
                        $location = trim($lm2[1]);
                    } elseif (preg_match('/property=["\']og:url["\'][^>]*content=["\']([^"\']+)["\']/i', $html, $og2)
                        || preg_match('/content=["\']([^"\']+)["\'][^>]*property=["\']og:url["\']/i', $html, $og2)
                    ) {
                        $location = trim(html_entity_decode($og2[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    } elseif (preg_match('/rel=["\']canonical["\'][^>]*href=["\']([^"\']+)["\']/i', $html, $c2)
                        || preg_match('/href=["\']([^"\']+)["\'][^>]*rel=["\']canonical["\']/i', $html, $c2)
                    ) {
                        $location = trim($c2[1]);
                    }
                }
            }
            if ($location === '') {
                if ($code >= 200 && $code < 400) {
                    $final = $current;
                }
                break;
            }
            if (strpos($location, '//') === 0) {
                $scheme = parse_url($current, PHP_URL_SCHEME) ?: 'https';
                $location = $scheme . ':' . $location;
            } elseif (strpos($location, '/') === 0) {
                $p = parse_url($current);
                $location = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . $location;
            }
            if (!preg_match('#^https?://#i', $location)) {
                break;
            }
            $final = $location;
            $current = $location;
            /* Si on a déjà un posts/ ou story_fbid, on peut s’arrêter */
            if (preg_match('#/(?:posts|videos|reel|reels)/\d+#i', $location)
                || preg_match('#story_fbid=\d+#i', $location)
            ) {
                break;
            }
        }

        $cache[$ck] = $final;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $disk[$ck] = ['url' => $final, 'at' => time(), 'from' => $url];
        /* Limiter la taille du cache */
        if (count($disk) > 400) {
            uasort($disk, static function ($a, $b) {
                return ((int) ($b['at'] ?? 0)) <=> ((int) ($a['at'] ?? 0));
            });
            $disk = array_slice($disk, 0, 300, true);
        }
        @file_put_contents($cacheFile, json_encode($disk, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);

        return $final;
    }

    /**
     * Page Facebook / fb.me : permalink complet, texte de la pub, codes CP, image/vidéo (og).
     *
     * @return array{permalink:string,title:string,description:string,image:string,video:string,codes:list<string>,urls:list<string>,site_links:list<string>}
     */
    public static function scrapeMetaAdPage(string $url, int $timeoutSec = 8): array
    {
        $empty = [
            'permalink' => '',
            'title' => '',
            'description' => '',
            'image' => '',
            'video' => '',
            'codes' => [],
            'urls' => [],
            'site_links' => [],
        ];
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return $empty;
        }
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        if (!self::isMetaResolvableHost($host) && strpos($host, 'facebook.') === false && strpos($host, 'fb.') !== 0) {
            if (strpos($host, 'paisiblefly.com') !== false) {
                $empty['site_links'] = [$url];
                $empty['urls'] = [$url];
                $empty['permalink'] = $url;
            }
            return $empty;
        }

        static $mem = [];
        $ck = md5(strtolower($url));
        if (isset($mem[$ck]) && is_array($mem[$ck])) {
            return $mem[$ck];
        }

        $dir = dirname(__DIR__) . '/generated/url-cache';
        $cacheFile = $dir . '/fb-ad-page.json';
        $disk = [];
        if (is_file($cacheFile)) {
            $rawDisk = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($rawDisk)) {
                $disk = $rawDisk;
            }
        }
        if (!empty($disk[$ck]['page']) && is_array($disk[$ck]['page'])
            && ((int) ($disk[$ck]['at'] ?? 0)) > time() - 86400
        ) {
            $mem[$ck] = $disk[$ck]['page'];
            return $mem[$ck];
        }

        $resolved = self::resolveMetaRedirectUrl($url);
        $fetchUrl = $resolved !== '' ? $resolved : $url;
        $html = '';
        $effective = $fetchUrl;
        if (function_exists('curl_init')) {
            $ch = curl_init($fetchUrl);
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 8,
                    CURLOPT_TIMEOUT => max(4, $timeoutSec),
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                    CURLOPT_HTTPHEADER => [
                        'Accept: text/html,application/xhtml+xml',
                        'Accept-Language: fr-FR,fr;q=0.9,en;q=0.8',
                    ],
                ]);
                $body = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $eff = trim((string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL));
                curl_close($ch);
                if ($eff !== '') {
                    $effective = $eff;
                }
                if ($code >= 200 && $code < 400 && is_string($body)) {
                    $html = $body;
                }
            }
        }

        $page = $empty;
        $page['permalink'] = $effective;
        $page['urls'][] = $url;
        $page['urls'][] = $fetchUrl;
        $page['urls'][] = $effective;
        if ($html !== '') {
            $page['title'] = self::htmlMetaContent($html, 'og:title');
            $page['description'] = self::htmlMetaContent($html, 'og:description');
            if ($page['description'] === '') {
                $page['description'] = self::htmlMetaContent($html, 'description');
            }
            $ogUrl = self::htmlMetaContent($html, 'og:url');
            if ($ogUrl !== '') {
                $page['permalink'] = $ogUrl;
                $page['urls'][] = $ogUrl;
            }
            $page['image'] = self::htmlMetaContent($html, 'og:image');
            $page['video'] = self::htmlMetaContent($html, 'og:video');
            if ($page['video'] === '') {
                $page['video'] = self::htmlMetaContent($html, 'og:video:url');
            }
            $hay = $page['title'] . "\n" . $page['description'] . "\n" . $html;
            if (preg_match_all('/\b((?:CP|DV|B)-\d{2,5}[-_]\d{2,5})\b/i', $hay, $cm)) {
                foreach ($cm[1] as $c) {
                    $page['codes'][] = strtoupper(str_replace('_', '-', (string) $c));
                }
            }
            foreach (array_keys(self::fbMeSlugsFrom($hay)) as $slug) {
                $page['urls'][] = 'https://fb.me/' . $slug;
            }
            if (preg_match_all('#https?://(?:www\.)?(?:facebook\.com|fb\.me|fb\.watch)/[^\s"\'<>]+#i', $html, $fm)) {
                foreach ($fm[0] as $fu) {
                    $fu = html_entity_decode(rtrim((string) $fu, ".,;:!?)]'\"…"), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $page['urls'][] = $fu;
                }
            }
            if (preg_match_all('#https?://(?:www\.)?paisiblefly\.com/[^\s"\'<>]+#i', $html, $mm)) {
                foreach ($mm[0] as $u) {
                    $u = html_entity_decode(rtrim($u, ".,;:!?)]'\"…"), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (stripos($u, 'paisiblefly.com') !== false) {
                        $page['site_links'][] = $u;
                    }
                }
            }
            if (preg_match_all('#href=["\']([^"\']*paisiblefly\.com[^"\']*)["\']#i', $html, $hm)) {
                foreach ($hm[1] as $u) {
                    $u = trim(html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($u === '') {
                        continue;
                    }
                    if (strpos($u, '//') === 0) {
                        $u = 'https:' . $u;
                    } elseif (strpos($u, '/') === 0) {
                        $u = 'https://paisiblefly.com' . $u;
                    }
                    if (preg_match('#^https?://#i', $u) && stripos($u, 'paisiblefly.com') !== false) {
                        $page['site_links'][] = $u;
                    }
                }
            }
        }
        $page['codes'] = array_values(array_unique(array_filter($page['codes'])));
        $page['urls'] = array_values(array_unique(array_filter($page['urls'])));
        $page['site_links'] = array_slice(array_values(array_unique(array_filter($page['site_links']))), 0, 12);

        $mem[$ck] = $page;
        $disk[$ck] = ['page' => $page, 'at' => time(), 'from' => $url, 'links' => $page['site_links']];
        if (count($disk) > 300) {
            $disk = array_slice($disk, 0, 200, true);
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($cacheFile, json_encode($disk, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        return $page;
    }

    private static function htmlMetaContent(string $html, string $prop): string
    {
        $q = preg_quote($prop, '#');
        if (preg_match('#property=["\']' . $q . '["\'][^>]*content=["\']([^"\']+)["\']#i', $html, $m)
            || preg_match('#content=["\']([^"\']+)["\'][^>]*property=["\']' . $q . '["\']#i', $html, $m)
            || preg_match('#name=["\']' . $q . '["\'][^>]*content=["\']([^"\']+)["\']#i', $html, $m)
            || preg_match('#content=["\']([^"\']+)["\'][^>]*name=["\']' . $q . '["\']#i', $html, $m)
        ) {
            return trim(html_entity_decode((string) $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return '';
    }

    /**
     * Depuis un post / share Facebook (boost), extrait les liens internes paisiblefly.com
     * (CTA de la pub) pour que Keyna reconnaisse l’offre / la page.
     *
     * @return list<string>
     */
    public static function extractInternalLinksFromMetaPage(string $url, int $timeoutSec = 8): array
    {
        $page = self::scrapeMetaAdPage($url, $timeoutSec);
        return is_array($page['site_links'] ?? null) ? array_values($page['site_links']) : [];
    }

    /**
     * Empreintes stables pour matcher un post Facebook / reel / vidéo malgré UTM / wrappers.
     *
     * @return list<string>
     */
    public static function urlMatchFingerprints(string $url): array
    {
        $fps = [];
        foreach (self::expandUrlCandidates($url) as $cand) {
            $n = self::normalizeUrlForMatch($cand);
            if ($n !== '') {
                $fps[] = $n;
            }
            $path = strtolower((string) (parse_url($cand, PHP_URL_PATH) ?: ''));
            $host = strtolower((string) (parse_url($cand, PHP_URL_HOST) ?: ''));
            $host = preg_replace('/^www\./', '', $host) ?? $host;
            $query = [];
            parse_str((string) (parse_url($cand, PHP_URL_QUERY) ?: ''), $query);

            /* Nouveaux liens Facebook share/p|r|v/XXXX */
            if (preg_match('#/share/(p|r|v)/([a-zA-Z0-9_\-]+)/?#i', $path, $sm)) {
                $fps[] = 'fb:share:' . strtolower($sm[1]) . ':' . strtolower($sm[2]);
                $fps[] = 'fb:shareid:' . strtolower($sm[2]);
            }
            /* posts / videos / reels numériques */
            if (preg_match('#/(?:posts|videos)/(\d{6,})#i', $path, $pm)) {
                $fps[] = 'fb:id:' . $pm[1];
                $fps[] = 'fb:num:' . $pm[1];
            }
            if (preg_match('#/(?:reel|reels)/([a-zA-Z0-9._\-]+)#i', $path, $rm)) {
                $fps[] = 'fb:reel:' . strtolower($rm[1]);
                if (ctype_digit($rm[1])) {
                    $fps[] = 'fb:id:' . $rm[1];
                    $fps[] = 'fb:num:' . $rm[1];
                }
            }
            if (preg_match('#/(?:permalink\.php|story\.php)#i', $path)) {
                foreach (['story_fbid', 'id', 'fbid', 'v'] as $qk) {
                    if (!empty($query[$qk]) && preg_match('/^\d{6,}$/', (string) $query[$qk])) {
                        $fps[] = 'fb:id:' . $query[$qk];
                        $fps[] = 'fb:num:' . $query[$qk];
                    }
                }
            }
            foreach (['story_fbid', 'fbid', 'v', 'id'] as $qk) {
                if (!empty($query[$qk]) && preg_match('/^\d{6,}$/', (string) $query[$qk])) {
                    $fps[] = 'fb:id:' . $query[$qk];
                    $fps[] = 'fb:num:' . $query[$qk];
                }
            }
            if (preg_match('#facebook\.com/(?:[^/]+/)?posts/(\d{6,})#i', $n, $m2)) {
                $fps[] = 'fb:id:' . $m2[1];
                $fps[] = 'fb:num:' . $m2[1];
            }
            if (preg_match('#fb\.watch/([a-zA-Z0-9_\-]+)#i', $cand, $wm)) {
                $fps[] = 'fb:watch:' . strtolower($wm[1]);
            }
            if (preg_match('#(?:^|://)(?:www\.)?fb\.me/([A-Za-z0-9_\-]+)#i', $cand, $fbm)
                || preg_match('#(?:^|://)(?:www\.)?fb\.me/([A-Za-z0-9_\-]+)#i', $n, $fbm)
            ) {
                $slug = strtolower((string) $fbm[1]);
                $fps[] = 'fb:me:' . $slug;
                $fps[] = 'path:fb.me/' . $slug;
            }
            /* Tout ID numérique long dans le path Facebook */
            if (strpos($host, 'facebook.') !== false || strpos($host, 'fb.') === 0) {
                if (preg_match_all('#(\d{8,})#', $path . '?' . http_build_query($query), $nm)) {
                    foreach ($nm[1] as $num) {
                        $fps[] = 'fb:num:' . $num;
                        $fps[] = 'fb:id:' . $num;
                    }
                }
            }
            /* Instagram */
            if (preg_match('#instagram\.com/(?:p|reel|tv)/([a-zA-Z0-9_\-]+)#i', $cand, $im)) {
                $fps[] = 'ig:' . strtolower($im[1]);
            }
            /* TikTok */
            if (preg_match('#tiktok\.com/@[^/]+/video/(\d+)#i', $cand, $tm)) {
                $fps[] = 'tt:' . $tm[1];
            }
            /* Liens internes Paisible Fly */
            if (strpos($host, 'paisiblefly.com') !== false || strpos($n, 'paisiblefly.com') !== false) {
                $cleanPath = preg_replace('#\.php$#i', '', $path) ?? $path;
                $cleanPath = rtrim(strtolower($cleanPath), '/');
                if ($cleanPath !== '' && $cleanPath !== '/') {
                    $fps[] = 'pf:' . $cleanPath;
                    $fps[] = 'pfhost:' . $host . $cleanPath;
                }
            }
            if (strlen($path) > 8) {
                $fps[] = 'path:' . $host . rtrim(strtolower($path), '/');
            }
        }
        $fps = array_values(array_unique(array_filter($fps, static function ($x) {
            return is_string($x) && $x !== '';
        })));
        return $fps;
    }

    public static function urlsLooselyMatch(string $a, string $b): bool
    {
        $fa = self::urlMatchFingerprints($a);
        $fb = self::urlMatchFingerprints($b);
        if ($fa === [] || $fb === []) {
            $na = self::normalizeUrlForMatch($a);
            $nb = self::normalizeUrlForMatch($b);
            if ($na === '' || $nb === '') {
                return false;
            }
            $bare = static function (string $u): bool {
                $u = strtolower(rtrim($u, '/'));
                return in_array($u, array('fb.me', 'fb.com', 'facebook.com', 'm.facebook.com', 'l.facebook.com'), true);
            };
            if ($bare($na) || $bare($nb)) {
                return false;
            }
            return $na === $nb
                || strpos($na, $nb) === 0
                || strpos($nb, $na) === 0
                || (strlen($nb) > 24 && strpos($na, $nb) !== false)
                || (strlen($na) > 24 && strpos($nb, $na) !== false);
        }
        foreach ($fa as $x) {
            foreach ($fb as $y) {
                if ($x === $y) {
                    return true;
                }
                /* IDs numériques Facebook : match fort */
                if ((strpos($x, 'fb:num:') === 0 || strpos($x, 'fb:id:') === 0)
                    && (strpos($y, 'fb:num:') === 0 || strpos($y, 'fb:id:') === 0)
                ) {
                    $nx = preg_replace('/\D+/', '', $x) ?? '';
                    $ny = preg_replace('/\D+/', '', $y) ?? '';
                    if ($nx !== '' && $nx === $ny && strlen($nx) >= 8) {
                        return true;
                    }
                }
                if ((strpos($x, 'fb:shareid:') === 0) && (strpos($y, 'fb:shareid:') === 0) && $x === $y) {
                    return true;
                }
                if ((strpos($x, 'path:') === 0 || strpos($x, 'pf:') === 0 || strlen($x) > 28)
                    && (strpos($y, $x) !== false || strpos($x, $y) !== false)
                    && strlen($x) > 12 && strlen($y) > 12
                ) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Identifiants complets après fb.me/ (ex. 4SU5Se7Az). */
    private static function fbMeSlugsFrom(string $text): array
    {
        $out = [];
        $text = trim($text);
        if ($text === '') {
            return $out;
        }
        if (preg_match_all('#(?:https?://)?(?:www\.)?fb\.me[/:\s]+([A-Za-z0-9_\-]{3,})#i', $text, $m)) {
            foreach ($m[1] as $s) {
                $s = strtolower(trim((string) $s));
                if ($s !== '') {
                    $out[$s] = true;
                }
            }
        }
        return $out;
    }

    /**
     * Si le message client contient une URL PUB connue → offre + plateforme.
     *
     * @param list<array<string,mixed>> $offers
     * @param array{urls?:list<string>,headline?:string,body?:string,source_ids?:list<string>}|null $adCtx
     * @return array{offer:array<string,mixed>,platform:string,matched_url:string,title:string}|null
     */
    public static function matchOfferByPubUrl(string $text, array $offers, ?array $adCtx = null): ?array
    {
        if ($offers === []) {
            return null;
        }
        $codeHay = $text;
        if (is_array($adCtx)) {
            $codeHay .= "\n" . (string) ($adCtx['headline'] ?? '') . "\n" . (string) ($adCtx['body'] ?? '');
            $codeHay .= "\n" . (string) ($adCtx['media_description'] ?? '') . "\n" . (string) ($adCtx['caption'] ?? '');
            if (!empty($adCtx['urls']) && is_array($adCtx['urls'])) {
                $codeHay .= "\n" . implode("\n", $adCtx['urls']);
            }
            foreach (['image_url', 'thumbnail_url', 'video_url', 'source_url'] as $ak) {
                $av = trim((string) ($adCtx[$ak] ?? ''));
                if ($av !== '') {
                    $codeHay .= "\n" . $av;
                }
            }
        }
        if (preg_match_all('/\b((?:CP|DV|B)-\d{2,5}[-_]\d{2,5})\b/i', $codeHay, $cm)) {
            foreach ($cm[1] as $rawCode) {
                $want = strtoupper(str_replace('_', '-', (string) $rawCode));
                foreach ($offers as $off) {
                    if (!is_array($off)) {
                        continue;
                    }
                    $have = strtoupper(str_replace('_', '-', trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''))));
                    if ($have !== '' && $have === $want) {
                        return [
                            'offer' => $off,
                            'platform' => 'Facebook',
                            'matched_url' => $want,
                            'title' => self::offerDisplayTitle($off),
                        ];
                    }
                }
            }
        }
        $rawUrls = self::extractUrlsFromText($text);
        if (is_array($adCtx) && !empty($adCtx['urls']) && is_array($adCtx['urls'])) {
            foreach ($adCtx['urls'] as $u) {
                $u = trim((string) $u);
                if ($u !== '') {
                    $rawUrls[] = $u;
                }
            }
        }
        if (is_array($adCtx)) {
            foreach (['source_url', 'image_url', 'thumbnail_url', 'video_url'] as $ak) {
                $av = trim((string) ($adCtx[$ak] ?? ''));
                if ($av !== '' && preg_match('#^https?://#i', $av)) {
                    $rawUrls[] = $av;
                }
            }
        }
        $rawUrls = array_values(array_unique($rawUrls));

        $scrapedHay = '';
        foreach ($rawUrls as $u) {
            $host = strtolower((string) (parse_url((string) $u, PHP_URL_HOST) ?: ''));
            $host = preg_replace('/^www\./', '', $host) ?? $host;
            if ($host === '' || !self::isMetaResolvableHost($host)) {
                continue;
            }
            $page = self::scrapeMetaAdPage((string) $u);
            if (!is_array($page)) {
                continue;
            }
            foreach (['permalink', 'title', 'description', 'image', 'video'] as $pk) {
                $pv = trim((string) ($page[$pk] ?? ''));
                if ($pv !== '') {
                    $scrapedHay .= "\n" . $pv;
                }
            }
            if (!empty($page['codes']) && is_array($page['codes'])) {
                $scrapedHay .= "\n" . implode("\n", $page['codes']);
            }
            foreach (['urls', 'site_links'] as $lk) {
                if (empty($page[$lk]) || !is_array($page[$lk])) {
                    continue;
                }
                foreach ($page[$lk] as $pu) {
                    $pu = trim((string) $pu);
                    if ($pu !== '') {
                        $rawUrls[] = $pu;
                    }
                }
            }
            if (is_array($adCtx) || $page['title'] !== '' || $page['description'] !== '') {
                if (!is_array($adCtx)) {
                    $adCtx = [];
                }
                if (trim((string) ($adCtx['headline'] ?? '')) === '' && trim((string) ($page['title'] ?? '')) !== '') {
                    $adCtx['headline'] = (string) $page['title'];
                }
                $desc = trim((string) ($page['description'] ?? ''));
                if ($desc !== '') {
                    $adCtx['body'] = trim((string) ($adCtx['body'] ?? '') . "\n" . $desc);
                    $adCtx['media_description'] = trim((string) ($adCtx['media_description'] ?? '') . "\n" . $desc);
                }
                if (trim((string) ($adCtx['image_url'] ?? '')) === '' && trim((string) ($page['image'] ?? '')) !== '') {
                    $adCtx['image_url'] = (string) $page['image'];
                }
                if (trim((string) ($adCtx['video_url'] ?? '')) === '' && trim((string) ($page['video'] ?? '')) !== '') {
                    $adCtx['video_url'] = (string) $page['video'];
                }
            }
        }
        $rawUrls = array_values(array_unique($rawUrls));
        if ($scrapedHay !== '') {
            $codeHay .= "\n" . $scrapedHay;
            if (preg_match_all('/\b((?:CP|DV|B)-\d{2,5}[-_]\d{2,5})\b/i', $scrapedHay, $cm2)) {
                foreach ($cm2[1] as $rawCode) {
                    $want = strtoupper(str_replace('_', '-', (string) $rawCode));
                    foreach ($offers as $off) {
                        if (!is_array($off)) {
                            continue;
                        }
                        $have = strtoupper(str_replace('_', '-', trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''))));
                        if ($have !== '' && $have === $want) {
                            return [
                                'offer' => $off,
                                'platform' => 'Facebook',
                                'matched_url' => $want,
                                'title' => self::offerDisplayTitle($off),
                            ];
                        }
                    }
                }
            }
        }

        $fbSlugs = self::fbMeSlugsFrom($codeHay);
        $extraFb = [];
        foreach ($rawUrls as $u) {
            foreach (array_keys(self::fbMeSlugsFrom((string) $u)) as $s) {
                $fbSlugs[$s] = true;
                $extraFb[] = 'https://fb.me/' . $s;
            }
        }
        $rawUrls = array_values(array_unique(array_merge($rawUrls, $extraFb)));
        if ($fbSlugs !== []) {
            foreach ($offers as $off) {
                if (!is_array($off)) {
                    continue;
                }
                $blob = (string) ($off['url_pub'] ?? '');
                $blob .= "\n" . (is_array($off['pub_urls'] ?? null) ? implode("\n", $off['pub_urls']) : (string) ($off['pub_urls'] ?? ''));
                $blob .= "\n" . (string) ($off['text'] ?? '') . "\n" . (string) ($off['button_url'] ?? '');
                $offSlugs = self::fbMeSlugsFrom($blob);
                foreach (array_keys($fbSlugs) as $slugLow) {
                    if ($slugLow === '' || !isset($offSlugs[$slugLow])) {
                        continue;
                    }
                    return [
                        'offer' => $off,
                        'platform' => 'Facebook',
                        'matched_url' => 'https://fb.me/' . $slugLow,
                        'title' => self::offerDisplayTitle($off),
                    ];
                }
            }
        }

        $userUrls = [];
        foreach ($rawUrls as $u) {
            foreach (self::expandUrlCandidates($u) as $c) {
                $userUrls[] = $c;
            }
        }
        $userUrls = array_values(array_unique($userUrls));

        $resolvedFb = [];
        foreach ($userUrls as $uu) {
            if (!preg_match('#fb\.me/[A-Za-z0-9_\-]{3,}#i', (string) $uu)) {
                continue;
            }
            if (!function_exists('curl_init')) {
                break;
            }
            $ch = curl_init((string) $uu);
            if ($ch === false) {
                continue;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 8,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PaisibleFlyKeyna/1.0)',
            ]);
            curl_exec($ch);
            $final = trim((string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL));
            curl_close($ch);
            if ($final !== '' && strcasecmp($final, (string) $uu) !== 0) {
                $resolvedFb[] = $final;
                foreach (self::expandUrlCandidates($final) as $c) {
                    $resolvedFb[] = $c;
                }
            }
        }
        if ($resolvedFb !== []) {
            $userUrls = array_values(array_unique(array_merge($userUrls, $resolvedFb)));
        }

        if ($userUrls !== []) {
            foreach ($userUrls as $userUrl) {
                foreach ($offers as $off) {
                    if (!is_array($off)) {
                        continue;
                    }
                    $pubs = self::normalizePubUrls($off['pub_urls'] ?? ($off['url_pub'] ?? ''));
                    foreach (self::extractUrlsFromText((string) ($off['text'] ?? '')) as $tu) {
                        if (stripos($tu, 'paisiblefly.com') !== false
                            || stripos($tu, 'facebook.com') !== false
                            || stripos($tu, 'fb.me') !== false
                            || stripos($tu, 'instagram.com') !== false
                        ) {
                            $pubs[] = $tu;
                        }
                    }
                    $pubs = array_values(array_unique($pubs));
                    foreach ($pubs as $pub) {
                        $pubExpanded = self::expandUrlCandidates($pub);
                        foreach ($pubExpanded as $pubCand) {
                            if (self::urlsLooselyMatch($userUrl, $pubCand)) {
                                return [
                                    'offer' => $off,
                                    'platform' => self::detectAdPlatformFromUrl($userUrl),
                                    'matched_url' => $userUrl,
                                    'title' => self::offerDisplayTitle($off),
                                ];
                            }
                        }
                    }
                }
            }
        }

        /* CTWA : source_id / texte de la pub (souvent sans URL dans le message WhatsApp) */
        if (is_array($adCtx)) {
            $hit = self::matchOfferByAdReferral($adCtx, $offers);
            if ($hit !== null) {
                return $hit;
            }
        }

        return null;
    }

    /**
     * Matching via métadonnées Click-to-WhatsApp (source_id, titre / corps de la pub).
     *
     * @param array{urls?:list<string>,headline?:string,body?:string,source_ids?:list<string>} $adCtx
     * @param list<array<string,mixed>> $offers
     * @return array{offer:array<string,mixed>,platform:string,matched_url:string,title:string}|null
     */
    public static function matchOfferByAdReferral(array $adCtx, array $offers): ?array
    {
        $sourceIds = [];
        if (!empty($adCtx['source_ids']) && is_array($adCtx['source_ids'])) {
            foreach ($adCtx['source_ids'] as $sid) {
                $sid = preg_replace('/\D+/', '', (string) $sid) ?? '';
                if (strlen($sid) >= 6) {
                    $sourceIds[$sid] = true;
                }
            }
        }
        foreach ($sourceIds as $sid => $_) {
            foreach ($offers as $off) {
                if (!is_array($off)) {
                    continue;
                }
                $blob = strtolower(
                    implode(' ', [
                        (string) ($off['text'] ?? ''),
                        (string) ($off['url_pub'] ?? ''),
                        is_array($off['pub_urls'] ?? null) ? implode(' ', $off['pub_urls']) : (string) ($off['pub_urls'] ?? ''),
                        (string) ($off['promo_code'] ?? ''),
                    ])
                );
                $pubs = self::normalizePubUrls($off['pub_urls'] ?? ($off['url_pub'] ?? ''));
                foreach ($pubs as $pub) {
                    foreach (self::urlMatchFingerprints($pub) as $fp) {
                        $n = preg_replace('/\D+/', '', $fp) ?? '';
                        if ($n !== '' && $n === $sid) {
                            return [
                                'offer' => $off,
                                'platform' => 'Facebook',
                                'matched_url' => 'ad:' . $sid,
                                'title' => self::offerDisplayTitle($off),
                            ];
                        }
                    }
                    if (strpos($blob, $sid) !== false) {
                        return [
                            'offer' => $off,
                            'platform' => 'Facebook',
                            'matched_url' => 'ad:' . $sid,
                            'title' => self::offerDisplayTitle($off),
                        ];
                    }
                }
            }
        }

        $headline = trim((string) ($adCtx['headline'] ?? ''));
        $body = trim((string) ($adCtx['body'] ?? ''));
        $mediaDesc = trim((string) ($adCtx['media_description'] ?? $adCtx['caption'] ?? ''));
        $adText = trim($headline . "\n" . $body . "\n" . $mediaDesc);
        $adImg = trim((string) ($adCtx['image_url'] ?? $adCtx['thumbnail_url'] ?? $adCtx['video_url'] ?? ''));
        if ($adImg !== '') {
            foreach ($offers as $off) {
                if (!is_array($off)) {
                    continue;
                }
                foreach (['image_url', 'promo_image_url', 'newsletter_image_url'] as $ik) {
                    $oi = trim((string) ($off[$ik] ?? ''));
                    if ($oi !== '' && self::urlsLooselyMatch($adImg, $oi)) {
                        return [
                            'offer' => $off,
                            'platform' => 'Facebook',
                            'matched_url' => $adImg,
                            'title' => self::offerDisplayTitle($off),
                        ];
                    }
                }
            }
        }
        if ($adText === '') {
            return null;
        }
        $best = null;
        $bestScore = 0.0;
        foreach ($offers as $off) {
            if (!is_array($off)) {
                continue;
            }
            $offerText = trim((string) ($off['text'] ?? ''));
            if ($offerText === '') {
                continue;
            }
            $score = self::adTextSimilarity($adText, $offerText);
            /* Bonus si le titre d’offre (1re ligne) apparaît dans la pub */
            $title = self::offerDisplayTitle($off);
            if ($title !== '' && $title !== 'cette offre') {
                $t = function_exists('mb_strtolower') ? mb_strtolower($title, 'UTF-8') : strtolower($title);
                $a = function_exists('mb_strtolower') ? mb_strtolower($adText, 'UTF-8') : strtolower($adText);
                if (strlen($t) >= 8 && strpos($a, $t) !== false) {
                    $score += 0.35;
                }
            }
            $code = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
            if ($code !== '' && stripos($adText, $code) !== false) {
                $score += 0.4;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $off;
            }
        }
        if ($best !== null && $bestScore >= 0.28) {
            return [
                'offer' => $best,
                'platform' => 'Facebook',
                'matched_url' => 'ctwa-text',
                'title' => self::offerDisplayTitle($best),
            ];
        }
        return null;
    }

    public static function adTextSimilarity(string $a, string $b): float
    {
        $norm = static function (string $s): string {
            if (function_exists('mb_strtolower')) {
                $s = mb_strtolower($s, 'UTF-8');
            } else {
                $s = strtolower($s);
            }
            $s = preg_replace('/https?:\/\/\S+/u', ' ', $s) ?? $s;
            $s = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $s) ?? $s;
            $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
            return trim($s);
        };
        $a = $norm($a);
        $b = $norm($b);
        if ($a === '' || $b === '') {
            return 0.0;
        }
        if (strpos($b, $a) !== false || strpos($a, $b) !== false) {
            return 0.85;
        }
        $wa = preg_split('/\s+/u', $a) ?: [];
        $wb = preg_split('/\s+/u', $b) ?: [];
        $wa = array_values(array_filter($wa, static function ($w) {
            return function_exists('mb_strlen') ? mb_strlen($w, 'UTF-8') >= 4 : strlen($w) >= 4;
        }));
        $wb = array_values(array_filter($wb, static function ($w) {
            return function_exists('mb_strlen') ? mb_strlen($w, 'UTF-8') >= 4 : strlen($w) >= 4;
        }));
        if ($wa === [] || $wb === []) {
            similar_text($a, $b, $pct);
            return $pct / 100.0;
        }
        $setB = array_fill_keys($wb, true);
        $hit = 0;
        foreach ($wa as $w) {
            if (isset($setB[$w])) {
                $hit++;
            }
        }
        $jaccard = $hit / max(1, count(array_unique(array_merge($wa, $wb))));
        similar_text(mb_substr($a, 0, 240, 'UTF-8'), mb_substr($b, 0, 240, 'UTF-8'), $pct);
        return max($jaccard, $pct / 100.0);
    }

    /**
     * Réponse forcée (sans LLM) quand un lien pub est reconnu.
     *
     * @param array{offer:array<string,mixed>,platform:string,matched_url:string,title:string} $pubHit
     * @return array{success:bool,reply:string,ui:array,agent_id?:string,channel?:string,language?:string,pub_matched?:bool}
     */
    public static function buildPubHitReply(array $pubHit, string $agentId = 'pub', string $channel = 'whatsapp', string $lang = 'fr'): array
    {
        $off = is_array($pubHit['offer'] ?? null) ? $pubHit['offer'] : [];
        $card = self::offerToCarouselCard($off);
        $matched = strtoupper(str_replace('_', '-', trim((string) ($pubHit['matched_url'] ?? ''))));
        $cardTitleBlob = is_array($card) ? (string) ($card['title'] ?? '') : '';
        $isCp = (bool) preg_match('/^CP-\d{2,5}-\d{2,5}$/', $matched)
            || (bool) preg_match('/CP-\d{2,5}-\d{2,5}/', $cardTitleBlob . ' ' . (string) ($pubHit['title'] ?? ''));
        if ($isCp && !class_exists('PfWhatsAppMeta', false) && is_file(__DIR__ . '/PfWhatsAppMeta.php')) {
            require_once __DIR__ . '/PfWhatsAppMeta.php';
        }
        $follow = ($isCp && class_exists('PfWhatsAppMeta', false))
            ? PfWhatsAppMeta::cpOfferFollowText($matched)
            : 'Voulez-vous parcourir d’autres propositions encore disponibles, ou découvrir les destinations que nous présentons sur le site ?';
        $interestId = '';
        if (is_array($card)) {
            $interestId = trim((string) ($card['payload'] ?? ''));
            if ($interestId === '' && trim((string) ($card['id'] ?? '')) !== '') {
                $interestId = 'interest_' . trim((string) $card['id']);
            }
        }
        $nav = [];
        if ($interestId !== '') {
            $nav[] = [
                'label' => 'Ça m’intéresse',
                'action' => 'dest_interest',
                'id' => $interestId,
                'url' => '',
            ];
        }
        $nav[] = ['label' => 'Autres offres', 'action' => 'cat_special', 'id' => 'cat_special', 'url' => ''];
        $nav[] = ['label' => 'Nos Destinations', 'action' => 'cat_site', 'id' => 'cat_site', 'url' => ''];
        if (is_array($card)) {
            $card['button'] = 'Ça m’intéresse';
            $cardTitle = trim((string) ($card['title'] ?? ''));
            $body = trim($cardTitle . "\n\n" . $follow);
            $pack = [
                'success' => true,
                'agent_id' => $agentId,
                'reply' => $body,
                'ui' => [
                    'buttons' => $nav,
                    'carousel' => [
                        'body' => $body,
                        'cards' => [$card],
                        'single' => true,
                        'followup' => $follow,
                    ],
                    'ask_human' => false,
                    'handoff' => false,
                    'ask_urgent' => false,
                    'ask_satisfied' => false,
                ],
                'language' => $lang,
                'channel' => $channel,
                'pub_matched' => true,
                'handoff_event' => null,
                'farewell' => false,
            ];
            return self::finalizeWebChatPack($pack, $channel, [$off], []);
        }
        $title = trim((string) ($pubHit['title'] ?? self::offerDisplayTitle($off)));
        $reply = trim($title . "\n\n" . $follow);
        $pack = [
            'success' => true,
            'agent_id' => $agentId,
            'reply' => $reply,
            'ui' => [
                'buttons' => $nav,
                'ask_human' => false,
                'handoff' => false,
                'ask_urgent' => false,
                'ask_satisfied' => false,
            ],
            'language' => $lang,
            'channel' => $channel,
            'pub_matched' => true,
            'handoff_event' => null,
            'farewell' => false,
        ];
        return self::finalizeWebChatPack($pack, $channel, [$off], []);
    }

    /**
     * Services détaillés saisis dans l’admin Keyna.
     * @param mixed $raw
     * @return list<array<string,mixed>>
     */
    public static function normalizeServices($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $allowed = [
            'assistance-visa' => 'Assistance Visa - Nos Destinations',
            'dv-lottery-canada' => 'DV Lottery et Entrée Express Canada',
            'reservation' => 'Reservation',
            'passeport' => 'Passeport',
            'assurance-voyage' => 'Assurance Voyage',
            'fret-transfert' => 'Fret & Transfert',
        ];
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($row['id'] ?? ''));
            if ($id === '') {
                $id = 'srv_' . substr(bin2hex(random_bytes(6)), 0, 10);
            }
            $type = preg_replace('/[^a-z0-9\-]/', '', strtolower((string) ($row['type'] ?? '')));
            if (!isset($allowed[$type])) {
                continue;
            }
            $text = trim((string) ($row['text'] ?? ''));
            $image = preg_replace('/[^a-zA-Z0-9_\-.]/', '', (string) ($row['image'] ?? ''));
            $agent = self::normalizeId($row['agent'] ?? 'pub');
            $imageUrl = trim((string) ($row['image_url'] ?? ''));
            if ($imageUrl !== '' && !filter_var($imageUrl, FILTER_VALIDATE_URL)
                && strpos($imageUrl, '/uploads/') !== 0 && strpos($imageUrl, '/api/') !== 0) {
                $imageUrl = '';
            }
            if ($imageUrl === '' && $image !== '') {
                $imageUrl = '/api/agent-kb-file.php?agent=' . rawurlencode($agent)
                    . '&f=' . rawurlencode($image);
            }
            $imageUrl = self::absolutizeMediaUrl($imageUrl);
            if ($text === '' && $imageUrl === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'type' => $type,
                'label' => $allowed[$type],
                'text' => mb_substr($text, 0, 10000, 'UTF-8'),
                'image' => $image,
                'image_url' => $imageUrl,
                'agent' => $agent,
            ];
        }
        return array_slice($out, 0, 30);
    }

    /** Code promo CP-XXX-XXX (même format que l’ancienne Newsletter). */
    public static function generatePromoCode(): string
    {
        if (is_file(__DIR__ . '/PfNewsletter.php')) {
            require_once __DIR__ . '/PfNewsletter.php';
            if (class_exists('PfNewsletter', false)) {
                return PfNewsletter::generateCode();
            }
        }
        return sprintf('CP-%03d-%03d', random_int(0, 999), random_int(0, 999));
    }

    /**
     * Offres Keyna (avec code promo) pour la liste déroulante Newsletter.
     * @return list<array{id:string,code:string,text:string,image_url:string,button_label:string,button_url:string}>
     */
    public static function offersForNewsletter($cfg = null): array
    {
        if (is_file(__DIR__ . '/PfNewsletter.php')) {
            require_once __DIR__ . '/PfNewsletter.php';
        }
        $out = [];
        $seen = [];
        foreach (['pub', 'site'] as $aid) {
            $d = self::load($cfg, $aid);
            foreach (self::normalizeOffers($d['offers'] ?? []) as $o) {
                $id = trim((string) ($o['id'] ?? ''));
                if ($id !== '' && isset($seen[$id])) {
                    continue;
                }
                $code = trim((string) ($o['promo_code'] ?? $o['newsletter_code'] ?? ''));
                $text = trim((string) ($o['text'] ?? ''));
                if ($id === '' && $code === '' && $text === '') {
                    continue;
                }
                if ($id !== '') {
                    $seen[$id] = true;
                }
                $img = (string) ($o['image_url'] ?? $o['promo_image_url'] ?? $o['newsletter_image_url'] ?? '');
                if (class_exists('PfNewsletter', false)) {
                    $img = PfNewsletter::absoluteUrl($img);
                }
                $out[] = [
                    'id' => $id !== '' ? $id : ('nl_' . substr(sha1($code . "\n" . $text), 0, 12)),
                    'code' => $code !== '' ? $code : $id,
                    'text' => $text,
                    'image_url' => $img,
                    'button_label' => (string) ($o['button_label'] ?? ''),
                    'button_url' => (string) ($o['button_url'] ?? ''),
                ];
            }
        }
        return $out;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findOfferById(string $id, $cfg = null): ?array
    {
        $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id) ?? '';
        if ($id === '') {
            return null;
        }
        foreach (['pub', 'site'] as $aid) {
            $d = self::load($cfg, $aid);
            foreach (self::normalizeOffers($d['offers'] ?? []) as $o) {
                if ((string) ($o['id'] ?? '') === $id) {
                    return $o;
                }
            }
        }
        return null;
    }

    /**
     * @deprecated Les codes se créent côté Agent AI — conservé vide pour compat.
     * @return list<array{id:string,code:string,text:string,image_url:string}>
     */
    public static function newsletterCodesForOffers(): array
    {
        return self::offersForNewsletter();
    }

    /**
     * @param array<string,mixed> $file $_FILES item
     * @return array<string,mixed>
     */
    public static function uploadKnowledgeFile(array $file, $cfg = null, $agentId = 'site', string $kind = 'file'): array
    {
        $agentId = self::normalizeId($agentId);
        if (empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new InvalidArgumentException('Aucun fichier reçu.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 12 * 1024 * 1024) {
            throw new InvalidArgumentException('Fichier trop volumineux (max. 12 Mo).');
        }
        $orig = (string) ($file['name'] ?? 'fichier');
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $allowed = [
            'pdf', 'doc', 'docx', 'txt', 'rtf', 'csv',
            'jpg', 'jpeg', 'png', 'webp', 'gif',
        ];
        if (!in_array($ext, $allowed, true)) {
            throw new InvalidArgumentException('Type non autorisé. PDF, DOC, TXT, images uniquement.');
        }
        $id = 'f_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
        $safe = $id . '.' . $ext;
        $dir = self::filesDir($cfg, $agentId);
        $dest = $dir . '/' . $safe;
        if (!@move_uploaded_file((string) $file['tmp_name'], $dest)) {
            throw new RuntimeException('Échec de l’enregistrement du fichier.');
        }
        $mime = (string) ($file['type'] ?? '');
        $meta = [
            'id' => $id,
            'name' => $orig,
            'file' => $safe,
            'mime' => $mime,
            'size' => $size,
            'kind' => $kind === 'image' || in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? 'image' : 'file',
            'agent' => $agentId,
            'uploaded_at' => date('c'),
            'url' => '/api/agent-kb-file.php?agent=' . rawurlencode($agentId) . '&f=' . rawurlencode($safe),
        ];

        $data = self::load($cfg, $agentId);
        $files = self::normalizeFiles($data['files'] ?? []);
        $files[] = $meta;
        $data['files'] = array_slice($files, -80);
        if (!self::save($data, $cfg, $agentId)) {
            @unlink($dest);
            throw new RuntimeException('Impossible d’enregistrer la fiche fichier.');
        }
        return $meta;
    }

    public static function deleteKnowledgeFile(string $fileId, $cfg = null, $agentId = 'site'): array
    {
        $agentId = self::normalizeId($agentId);
        $data = self::load($cfg, $agentId);
        $files = self::normalizeFiles($data['files'] ?? []);
        $kept = [];
        $removed = null;
        foreach ($files as $f) {
            if (($f['id'] ?? '') === $fileId || ($f['file'] ?? '') === $fileId) {
                $removed = $f;
                continue;
            }
            $kept[] = $f;
        }
        if ($removed) {
            $path = self::filesDir($cfg, $agentId) . '/' . ($removed['file'] ?? '');
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $data['files'] = $kept;
        self::save($data, $cfg, $agentId);
        return self::publicStatus($cfg, $agentId);
    }

    /**
     * Lit un fichier client (image, PDF, Word, texte, vidéo) pour Keyna.
     * Délègue au pipeline PfKeynaMultimodal (vision, OCR, extraction, Whisper, Gemini).
     *
     * @return array{ok:bool,text:string,kind:string,message?:string}
     */
    public static function analyzeInboundFile(string $path, string $mime = '', string $filename = '', $cfg = null, string $caption = ''): array
    {
        $svc = __DIR__ . '/PfKeynaMultimodal.php';
        if (is_file($svc)) {
            require_once $svc;
            if (class_exists('PfKeynaMultimodal', false)) {
                return PfKeynaMultimodal::analyze($path, $mime, $filename, $cfg, $caption);
            }
        }
        $path = (string) $path;
        if ($path === '' || !is_file($path) || filesize($path) < 8) {
            return array('ok' => false, 'text' => '', 'kind' => '', 'message' => 'fichier_manquant');
        }
        $filename = basename($filename !== '' ? $filename : $path);
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mime = strtolower(trim($mime));
        $kind = 'file';
        if (strpos($mime, 'image/') === 0 || in_array($ext, array('jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'heic'), true)) {
            $kind = 'image';
        } elseif (strpos($mime, 'video/') === 0 || in_array($ext, array('mp4', 'mov', '3gp', 'avi', 'mkv', 'webm'), true)) {
            $kind = 'video';
        } elseif (strpos($mime, 'audio/') === 0 || in_array($ext, array('ogg', 'opus', 'mp3', 'm4a', 'wav', 'aac', 'webm'), true)) {
            $kind = 'audio';
        } elseif ($ext === 'pdf' || $mime === 'application/pdf') {
            $kind = 'pdf';
        } elseif (in_array($ext, array('doc', 'docx', 'rtf', 'odt'), true) || strpos($mime, 'word') !== false || strpos($mime, 'officedocument.word') !== false) {
            $kind = 'word';
        } elseif (in_array($ext, array('xls', 'xlsx', 'csv'), true) || strpos($mime, 'spreadsheet') !== false || strpos($mime, 'excel') !== false) {
            $kind = 'sheet';
        } elseif (in_array($ext, array('txt', 'md', 'log', 'json', 'xml', 'html', 'htm'), true) || strpos($mime, 'text/') === 0) {
            $kind = 'text';
        }

        $extracted = '';
        if ($kind === 'text' || $kind === 'sheet' || $kind === 'word' || $kind === 'pdf') {
            $extracted = self::extractFilePlainText($path, $kind, $ext);
        }
        if ($kind === 'audio' || $kind === 'video') {
            $said = self::transcribeLocalMedia($path, $mime !== '' ? $mime : ($kind === 'video' ? 'video/mp4' : 'audio/ogg'), $cfg);
            if ($said !== '') {
                $extracted = trim($extracted . "\n" . $said);
            }
        }

        $vision = '';
        if ($kind === 'image') {
            $vision = self::describeLocalImage($path, $mime, $cfg, $caption);
        } elseif ($kind === 'pdf' && $extracted === '') {
            $pageImg = self::renderPdfFirstPage($path);
            if ($pageImg !== '' && is_file($pageImg)) {
                $vision = self::describeLocalImage($pageImg, 'image/jpeg', $cfg, $caption);
                @unlink($pageImg);
            }
        } elseif ($kind === 'video') {
            $stills = self::extractVideoStills($path);
            $descs = array();
            foreach ($stills as $still) {
                if (!is_file($still)) {
                    continue;
                }
                $d = self::describeLocalImage($still, 'image/jpeg', $cfg, $caption);
                @unlink($still);
                if ($d !== '') {
                    $descs[] = $d;
                }
            }
            if ($descs !== []) {
                $vision = implode("\n---\n", $descs);
            }
        }

        $bits = array();
        if (trim($caption) !== '') {
            $bits[] = 'Légende client : ' . trim($caption);
        }
        if ($filename !== '') {
            $bits[] = 'Fichier : ' . $filename . ($kind !== '' ? (' (' . $kind . ')') : '');
        }
        if ($extracted !== '') {
            if (function_exists('mb_strlen') && mb_strlen($extracted, 'UTF-8') > 9000) {
                $extracted = mb_substr($extracted, 0, 9000, 'UTF-8') . "\n…";
            } elseif (strlen($extracted) > 9000) {
                $extracted = substr($extracted, 0, 9000) . "\n…";
            }
            $bits[] = "Texte lu dans le fichier :\n" . trim($extracted);
        }
        if ($vision !== '') {
            $bits[] = "Lecture visuelle :\n" . trim($vision);
        }
        if ($bits === []) {
            return array(
                'ok' => true,
                'text' => "analyse interne du fichier reçu : lecture_vide. "
                    . "Le média est illisible ou incomplet. Dis-le poliment au client et demande une photo plus nette, "
                    . "un PDF, ou une précision sur ce qu’il voulait montrer. N’invente pas le contenu.",
                'kind' => $kind,
                'message' => 'lecture_vide',
            );
        }
        $body = "analyse interne du fichier reçu (ne pas recopier tel quel) :\n" . implode("\n\n", $bits);
        return array('ok' => true, 'text' => $body, 'kind' => $kind);
    }

    private static function extractFilePlainText(string $path, string $kind, string $ext): string
    {
        if ($kind === 'text' || $ext === 'csv' || $ext === 'txt' || $ext === 'md' || $ext === 'log' || $ext === 'json' || $ext === 'xml' || $ext === 'html' || $ext === 'htm') {
            $raw = (string) @file_get_contents($path);
            $raw = preg_replace('/<script[\s\S]*?<\/script>/i', ' ', $raw) ?? $raw;
            $raw = html_entity_decode(strip_tags(str_replace(array('<br>', '<br/>', '<br />', '</p>', '</div>'), "\n", $raw)), ENT_QUOTES, 'UTF-8');
            return trim(preg_replace("/[ \t]+/u", ' ', $raw) ?? $raw);
        }
        if ($ext === 'docx' || $kind === 'word') {
            if (!class_exists('ZipArchive', false)) {
                return '';
            }
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                return '';
            }
            $xml = (string) $zip->getFromName('word/document.xml');
            if ($xml === '') {
                $xml = (string) $zip->getFromName('content.xml');
            }
            $zip->close();
            if ($xml === '') {
                return '';
            }
            $xml = str_replace(array('</w:p>', '</w:tr>', '</text:p>'), "\n", $xml);
            return trim(html_entity_decode(strip_tags($xml), ENT_QUOTES, 'UTF-8'));
        }
        if ($ext === 'xlsx' || $kind === 'sheet') {
            if (!class_exists('ZipArchive', false)) {
                return '';
            }
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                return '';
            }
            $shared = (string) $zip->getFromName('xl/sharedStrings.xml');
            $zip->close();
            if ($shared === '') {
                return '';
            }
            return trim(html_entity_decode(strip_tags(str_replace('</t>', "\n", $shared)), ENT_QUOTES, 'UTF-8'));
        }
        if ($kind === 'pdf' || $ext === 'pdf') {
            $cmd = 'pdftotext -enc UTF-8 -layout ' . escapeshellarg($path) . ' -';
            $out = '';
            if (function_exists('shell_exec')) {
                $out = (string) @shell_exec($cmd . ' 2>/dev/null');
            }
            $out = trim($out);
            if ($out !== '') {
                return $out;
            }
            $raw = (string) @file_get_contents($path);
            if ($raw === '') {
                return '';
            }
            if (preg_match_all('/\((?:\\\\.|[^\\\\)]){3,}\)/', $raw, $mm)) {
                $parts = array();
                foreach ($mm[0] as $p) {
                    $t = substr($p, 1, -1);
                    $t = str_replace(array('\\n', '\\r', '\\t', '\\(', '\\)'), array("\n", '', ' ', '(', ')'), $t);
                    if (trim($t) !== '') {
                        $parts[] = $t;
                    }
                }
                return trim(implode(' ', array_slice($parts, 0, 400)));
            }
        }
        return '';
    }

    /**
     * @return array{api_key:string,org_id:string,base_url:string,provider:string,chat_model:string,stt_model:string}
     */
    private static function llmRuntime($cfg = null): array
    {
        if (!class_exists('PfOpenAi', false) && is_file(__DIR__ . '/PfOpenAi.php')) {
            require_once __DIR__ . '/PfOpenAi.php';
        }
        $cred = class_exists('PfOpenAi', false) && method_exists('PfOpenAi', 'runtimeCredentials')
            ? PfOpenAi::runtimeCredentials($cfg)
            : array();
        if (!is_array($cred)) {
            $cred = array();
        }
        $fromFile = self::openaiStoreCredentials($cfg);
        $d = self::load($cfg, 'pub');
        $apiKey = trim((string) ($cred['api_key'] ?? ''));
        if ($apiKey === '') {
            $apiKey = trim((string) ($fromFile['api_key'] ?? ''));
        }
        if ($apiKey === '') {
            $apiKey = trim((string) ($d['api_key'] ?? ''));
        }
        $base = trim((string) ($cred['base_url'] ?? ($fromFile['base_url'] ?? ($d['base_url'] ?? ''))));
        if ($base !== '' && !preg_match('#^https?://#i', $base)) {
            $base = 'https://' . ltrim($base, '/');
        }
        return array(
            'api_key' => $apiKey,
            'org_id' => trim((string) ($cred['org_id'] ?? ($fromFile['org_id'] ?? ($d['org_id'] ?? '')))),
            'base_url' => $base,
            'provider' => strtolower(trim((string) ($cred['provider'] ?? ($fromFile['provider'] ?? ($d['provider'] ?? 'openai'))))),
            'chat_model' => trim((string) ($cred['chat_model'] ?? ($fromFile['chat_model'] ?? ($d['chat_model'] ?? 'gpt-4o-mini')))) ?: 'gpt-4o-mini',
            'stt_model' => trim((string) ($d['stt_model'] ?? 'whisper-1')) ?: 'whisper-1',
        );
    }

    private static function transcribeLocalMedia(string $path, string $mime, $cfg = null): string
    {
        $trFile = __DIR__ . '/PfChatTranscribe.php';
        if (is_file($trFile)) {
            require_once $trFile;
            if (class_exists('PfChatTranscribe', false) && method_exists('PfChatTranscribe', 'transcribeFile')) {
                try {
                    $stt = PfChatTranscribe::transcribeFile($path, 'fr', $cfg);
                    if (!empty($stt['ok'])) {
                        return trim((string) ($stt['text'] ?? ''));
                    }
                } catch (Throwable $eStt) {
                }
            }
        }
        $cred = self::llmRuntime($cfg);
        if ($cred['api_key'] === '') {
            return '';
        }
        $base = $cred['base_url'] !== '' ? rtrim($cred['base_url'], '/') : 'https://api.openai.com/v1';
        if (substr($base, -3) !== '/v1' && strpos($base, '/openai/v1') === false) {
            $base .= '/v1';
        }
        $cfile = class_exists('CURLFile', false) ? new CURLFile($path, $mime !== '' ? $mime : 'application/octet-stream', basename($path)) : null;
        if ($cfile === null) {
            return '';
        }
        $ch = curl_init($base . '/audio/transcriptions');
        $hdrs = array('Authorization: Bearer ' . $cred['api_key']);
        if ($cred['org_id'] !== '') {
            $hdrs[] = 'OpenAI-Organization: ' . $cred['org_id'];
        }
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_POSTFIELDS => array(
                'model' => $cred['stt_model'],
                'language' => 'fr',
                'file' => $cfile,
            ),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 90,
        ));
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code < 200 || $code >= 300) {
            return '';
        }
        $j = json_decode($raw, true);
        return is_array($j) ? trim((string) ($j['text'] ?? '')) : '';
    }

    /** @return list<string> chemins JPEG temporaires */
    private static function extractVideoStills(string $path): array
    {
        if ($path === '' || !is_file($path) || !function_exists('shell_exec')) {
            return array();
        }
        $ffmpeg = trim((string) @shell_exec('command -v ffmpeg 2>/dev/null'));
        if ($ffmpeg === '') {
            $ffmpeg = 'ffmpeg';
        }
        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'pfvf' . substr(md5($path . microtime(true)), 0, 8);
        if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return array();
        }
        $pattern = $dir . DIRECTORY_SEPARATOR . 'f-%02d.jpg';
        @shell_exec(escapeshellcmd($ffmpeg) . ' -y -i ' . escapeshellarg($path)
            . ' -vf fps=1/6 -vframes 3 -q:v 4 ' . escapeshellarg($pattern) . ' 2>/dev/null');
        $out = array();
        foreach (glob($dir . DIRECTORY_SEPARATOR . 'f-*.jpg') ?: array() as $f) {
            if (is_file($f) && filesize($f) > 80) {
                $out[] = $f;
            }
        }
        if ($out === []) {
            @rmdir($dir);
        }
        return $out;
    }

    private static function renderPdfFirstPage(string $path): string
    {
        if ($path === '' || !is_file($path) || !function_exists('shell_exec')) {
            return '';
        }
        $dir = rtrim(sys_get_temp_dir(), '/\\');
        $base = $dir . DIRECTORY_SEPARATOR . 'pfpdf' . substr(md5($path . microtime(true)), 0, 8);
        $jpg = $base . '.jpg';
        $pdftoppm = trim((string) @shell_exec('command -v pdftoppm 2>/dev/null'));
        if ($pdftoppm !== '') {
            @shell_exec(escapeshellcmd($pdftoppm) . ' -jpeg -f 1 -l 1 -singlefile -r 110 '
                . escapeshellarg($path) . ' ' . escapeshellarg($base) . ' 2>/dev/null');
            if (is_file($jpg) && filesize($jpg) > 80) {
                return $jpg;
            }
        }
        $convert = trim((string) @shell_exec('command -v convert 2>/dev/null'));
        if ($convert !== '') {
            @shell_exec(escapeshellcmd($convert) . ' -density 110 ' . escapeshellarg($path . '[0]')
                . ' -quality 70 ' . escapeshellarg($jpg) . ' 2>/dev/null');
            if (is_file($jpg) && filesize($jpg) > 80) {
                return $jpg;
            }
        }
        return '';
    }

    private static function describeLocalImage(string $path, string $mime, $cfg = null, string $caption = ''): string
    {
        $bin = @file_get_contents($path);
        if (!is_string($bin) || $bin === '') {
            return '';
        }
        $mime = strtolower(trim($mime));
        if ($mime === '' || strpos($mime, 'image/') !== 0) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $map = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp');
            $mime = $map[$ext] ?? 'image/jpeg';
        }
        if (strlen($bin) > 3500000 && function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring($bin);
            if ($im) {
                $w = imagesx($im);
                $h = imagesy($im);
                $max = 1280;
                if ($w > $max || $h > $max) {
                    $ratio = min($max / max(1, $w), $max / max(1, $h));
                    $nw = max(1, (int) round($w * $ratio));
                    $nh = max(1, (int) round($h * $ratio));
                    $dst = imagecreatetruecolor($nw, $nh);
                    imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    imagedestroy($im);
                    $im = $dst;
                }
                ob_start();
                imagejpeg($im, null, 72);
                $bin = (string) ob_get_clean();
                imagedestroy($im);
                $mime = 'image/jpeg';
            }
        }
        if (strlen($bin) > 4500000) {
            return '';
        }
        $cred = self::llmRuntime($cfg);
        if ($cred['api_key'] === '') {
            return '';
        }
        $base = $cred['base_url'] !== '' ? rtrim($cred['base_url'], '/') : 'https://api.openai.com/v1';
        if (substr($base, -3) !== '/v1' && strpos($base, '/openai/v1') === false) {
            $base .= '/v1';
        }
        $hint = trim($caption) !== '' ? ('Légende client : ' . trim($caption) . "\n") : '';
        $payloadJson = json_encode(array(
            'model' => $cred['chat_model'] !== '' ? $cred['chat_model'] : 'gpt-4o-mini',
            'messages' => array(array(
                'role' => 'user',
                'content' => array(
                    array(
                        'type' => 'text',
                        'text' => $hint
                            . "Analyse cette image pour Keyna (assistante Paisible Fly). "
                            . "1) Décris le contenu visuel (scène, objets, personnes, mise en page). "
                            . "2) Extrais TOUT le texte lisible — OCR (noms, dates, montants, codes, n°). "
                            . "3) Identifie le type (photo, capture d’écran, schéma, graphique, passeport, reçu, pub…). "
                            . "4) Résume les faits utiles. N’invente rien d’illisible. "
                            . "Réponds dans la langue de la légende si elle est fournie, sinon en français.",
                    ),
                    array(
                        'type' => 'image_url',
                        'image_url' => array('url' => 'data:' . $mime . ';base64,' . base64_encode($bin)),
                    ),
                ),
            )),
            'max_tokens' => 700,
        ), JSON_UNESCAPED_UNICODE);
        $ch = curl_init($base . '/chat/completions');
        $hdrs = array(
            'Authorization: Bearer ' . $cred['api_key'],
            'Content-Type: application/json',
        );
        if ($cred['org_id'] !== '') {
            $hdrs[] = 'OpenAI-Organization: ' . $cred['org_id'];
        }
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $hdrs,
            CURLOPT_POSTFIELDS => $payloadJson,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 70,
        ));
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code < 200 || $code >= 300) {
            return '';
        }
        $body = json_decode($raw, true);
        return is_array($body) ? trim((string) ($body['choices'][0]['message']['content'] ?? '')) : '';
    }

    /**
     * Upload image d’offre (n’ajoute pas à files[], retourne le nom fichier).
     *
     * @param array<string,mixed> $file
     */
    public static function uploadOfferImage(array $file, $cfg = null, $agentId = 'site'): array
    {
        $agentId = self::normalizeId($agentId);
        if (empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new InvalidArgumentException('Aucune image reçue.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 8 * 1024 * 1024) {
            throw new InvalidArgumentException('Image trop volumineuse (max. 8 Mo).');
        }
        $orig = (string) ($file['name'] ?? 'image.jpg');
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            throw new InvalidArgumentException('Image : JPG, PNG, WEBP ou GIF.');
        }
        $safe = 'off_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
        $dest = self::filesDir($cfg, $agentId) . '/' . $safe;
        if (!@move_uploaded_file((string) $file['tmp_name'], $dest)) {
            throw new RuntimeException('Échec upload image offre.');
        }
        return [
            'file' => $safe,
            'url' => '/api/agent-kb-file.php?agent=' . rawurlencode($agentId) . '&f=' . rawurlencode($safe),
        ];
    }

    /**
     * Fusionne les offres pub + site pour ne jamais « perdre » une saisie admin.
     *
     * @param array<string,mixed> $primary
     * @return list<array<string,mixed>>
     */
    private static function mergedOffersRaw($cfg, string $agentId, array $primary): array
    {
        $rows = is_array($primary['offers'] ?? null) ? $primary['offers'] : [];
        $otherId = $agentId === 'pub' ? 'site' : 'pub';
        $other = self::load($cfg, $otherId);
        $extra = is_array($other['offers'] ?? null) ? $other['offers'] : [];
        if ($extra === []) {
            return $rows;
        }
        $seen = [];
        $out = [];
        foreach (array_merge($rows, $extra) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($row['id'] ?? ''));
            $key = $id !== '' ? $id : md5(json_encode($row));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $row;
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $primary
     * @return list<array<string,mixed>>
     */
    private static function mergedServicesRaw($cfg, string $agentId, array $primary): array
    {
        $rows = is_array($primary['services'] ?? null) ? $primary['services'] : [];
        $otherId = $agentId === 'pub' ? 'site' : 'pub';
        $other = self::load($cfg, $otherId);
        $extra = is_array($other['services'] ?? null) ? $other['services'] : [];
        if ($extra === []) {
            return $rows;
        }
        $seen = [];
        $out = [];
        foreach (array_merge($rows, $extra) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($row['id'] ?? ''));
            $key = $id !== '' ? $id : md5(json_encode($row));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $row;
        }
        return $out;
    }

    /**
     * Statut public (sans secrets en clair).
     *
     * @return array<string,mixed>
     */
    public static function publicStatus($cfg = null, $agentId = 'site'): array
    {
        $agentId = self::normalizeId($agentId);
        $d = self::load($cfg, $agentId);
        $kbEntries = self::normalizeKnowledgeEntries($d['knowledge_entries'] ?? []);
        if (!$kbEntries) {
            $legacy = trim((string) ($d['knowledge_base'] ?? ''));
            if ($legacy !== '' && stripos($legacy, '### [') === false) {
                $kbEntries = [[
                    'id' => 'kb_legacy',
                    'category' => 'autre',
                    'title' => 'Base existante',
                    'body' => $legacy,
                    'created_at' => date('c'),
                ]];
            }
        }
        $out = [
            'success' => true,
            'agent_id' => $agentId,
            'configured' => false,
            'enabled' => self::onOff($d['enabled'] ?? '0') === '1',
            'enabled_set' => self::onOff($d['enabled_set'] ?? '0') === '1',
            'system_prompt' => (string) ($d['system_prompt'] ?? ''),
            'knowledge_base' => (string) ($d['knowledge_base'] ?? ''),
            'knowledge_entries' => $kbEntries,
            'knowledge_categories' => self::knowledgeCategories(),
            'instruction_entries' => self::normalizeInstructionEntries($d['instruction_entries'] ?? []),
            'files' => self::normalizeFiles(array_map(static function ($f) use ($agentId) {
                if (is_array($f) && empty($f['agent'])) {
                    $f['agent'] = $agentId;
                }
                return $f;
            }, is_array($d['files'] ?? null) ? $d['files'] : [])),
            'offers' => self::normalizeOffersForAdmin(array_map(static function ($o) use ($agentId) {
                if (is_array($o) && empty($o['agent'])) {
                    $o['agent'] = $agentId;
                }
                return $o;
            }, self::mergedOffersRaw($cfg, $agentId, $d))),
            'services' => self::normalizeServices(array_map(static function ($s) use ($agentId) {
                if (is_array($s) && empty($s['agent'])) {
                    $s['agent'] = $agentId;
                }
                return $s;
            }, self::mergedServicesRaw($cfg, $agentId, $d))),
            'offers_store' => basename(self::storePath($cfg, $agentId)),
            'offers_store_exists' => is_file(self::storePath($cfg, $agentId)),
            'offers_raw_count' => count(is_array($d['offers'] ?? null) ? $d['offers'] : []),
            'tts_voice' => (string) ($d['tts_voice'] ?? 'oa:nova'),
            'tts_model' => (string) ($d['tts_model'] ?? 'tts-1'),
            'tts_instructions' => (string) ($d['tts_instructions'] ?? ''),
            'newsletter_codes' => self::offersForNewsletter($cfg),
            'welcome_message' => (string) ($d['welcome_message'] ?? ''),
            'fallback_message' => (string) ($d['fallback_message'] ?? ''),
            'auto_whatsapp' => self::onOff($d['auto_whatsapp'] ?? '0'),
            'auto_instagram' => self::onOff($d['auto_instagram'] ?? '0'),
            'auto_admin_chat' => self::onOff($d['auto_admin_chat'] ?? '0'),
            'auto_site_chat' => self::onOff($d['auto_site_chat'] ?? '0'),
            'assist_ads' => self::onOff($d['assist_ads'] ?? '0'),
            'assist_dossiers' => self::onOff($d['assist_dossiers'] ?? '1'),
            'assist_rdv' => self::onOff($d['assist_rdv'] ?? '1'),
            'assist_passeport' => self::onOff($d['assist_passeport'] ?? '1'),
            'allow_call_transfer' => self::onOff($d['allow_call_transfer'] ?? '1') === '1',
            'wa_channel_invite_url' => (string) ($d['wa_channel_invite_url'] ?? ''),
            'agency_whatsapp_phone' => (string) ($d['agency_whatsapp_phone'] ?? ''),
            'owner_whatsapp_phone' => (string) ($d['owner_whatsapp_phone'] ?? ''),
            'wa_team_group_chat_id' => (string) ($d['wa_team_group_chat_id'] ?? ''),
            'tool_lookup_dossier' => self::onOff($d['tool_lookup_dossier'] ?? '1'),
            'tool_status_dossier' => self::onOff($d['tool_status_dossier'] ?? '1'),
            'tool_web_search' => self::onOff($d['tool_web_search'] ?? '0'),
            'timezone' => (string) ($d['timezone'] ?? 'Africa/Kinshasa'),
            'language' => (string) ($d['language'] ?? 'fr'),
            'history_turns' => (string) ($d['history_turns'] ?? '48'),
            'llm_ready' => false,
            'api_key_set' => false,
            'api_key_hint' => '',
            'updated_at' => (string) ($d['updated_at'] ?? ''),
            'site_pages' => self::officialPagesInventory($cfg),
        ];

        if (!class_exists('PfOpenAi', false) && is_file(__DIR__ . '/PfOpenAi.php')) {
            require_once __DIR__ . '/PfOpenAi.php';
        }
        if (class_exists('PfOpenAi', false)) {
            $llm = PfOpenAi::publicStatus($cfg);
            $out['llm_ready'] = !empty($llm['configured']);
            $out['api_key_set'] = !empty($llm['api_key_set']);
            $out['api_key_hint'] = (string) ($llm['api_key_hint'] ?? '');
            $out['configured'] = !empty($llm['configured']);
        } else {
            $apiKey = trim((string) ($d['api_key'] ?? ''));
            $out['configured'] = $apiKey !== '';
            $out['llm_ready'] = $apiKey !== '';
            $out['api_key_set'] = $apiKey !== '';
            $out['api_key_hint'] = self::maskKey($apiKey);
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function saveFromRequest(array $input, $cfg = null, $agentId = 'site'): array
    {
        $agentId = self::normalizeId($agentId);
        $data = self::load($cfg, $agentId);
        $str = static function ($k, $default = '') use ($input): string {
            return trim((string) ($input[$k] ?? $default));
        };

        if (isset($input['enabled_set']) && (string) $input['enabled_set'] === '1') {
            $data['enabled'] = self::onOff($input['enabled'] ?? '0');
            $data['enabled_set'] = '1';
        } elseif (self::onOff($data['enabled_set'] ?? '0') === '1' && array_key_exists('enabled', $input)) {
            $data['enabled'] = self::onOff($input['enabled'] ?? '0');
        }

        $preserve = isset($input['preserve_flags']) && (string) $input['preserve_flags'] === '1';

        if (array_key_exists('history_turns', $input)) {
            $turns = (int) $str('history_turns', (string) ($data['history_turns'] ?? '48'));
            if ($turns < 0) {
                $turns = 0;
            }
            if ($turns > 80) {
                $turns = 80;
            }
            $data['history_turns'] = (string) $turns;
        }

        if (array_key_exists('system_prompt', $input)) {
            $sys = $str('system_prompt');
            if ($sys === '') {
                $sys = (string) self::defaults($agentId)['system_prompt'];
            }
            if (mb_strlen($sys, 'UTF-8') > 8000) {
                throw new InvalidArgumentException('Prompt système trop long (max. 8000 caractères).');
            }
            $data['system_prompt'] = $sys;
        }

        $kb = (string) ($input['knowledge_base'] ?? ($data['knowledge_base'] ?? ''));
        if (isset($input['knowledge_entries_json'])) {
            $decodedKb = json_decode((string) $input['knowledge_entries_json'], true);
            $entries = self::normalizeKnowledgeEntries(is_array($decodedKb) ? $decodedKb : []);
            $data['knowledge_entries'] = $entries;
            $kb = self::compileKnowledgeBase($entries, '');
        } elseif (isset($input['knowledge_base'])) {
            $kb = (string) $input['knowledge_base'];
        }
        if (mb_strlen($kb, 'UTF-8') > 50000) {
            throw new InvalidArgumentException('Base de connaissance trop longue (max. 50 000 caractères).');
        }
        $data['knowledge_base'] = $kb;

        if (isset($input['instruction_entries_json'])) {
            $decodedIns = json_decode((string) $input['instruction_entries_json'], true);
            $data['instruction_entries'] = self::normalizeInstructionEntries(is_array($decodedIns) ? $decodedIns : []);
        }

        $offersBeforeNotice = null;
        if (isset($input['offers_json'])) {
            $offersBeforeNotice = is_array($data['offers'] ?? null) ? $data['offers'] : [];
            $decoded = json_decode((string) $input['offers_json'], true);
            $offers = self::normalizeOffers(is_array($decoded) ? $decoded : []);
            foreach ($offers as &$o) {
                $o['agent'] = $agentId;
                if (!empty($o['promo_image_url'])) {
                    $o['image_url'] = (string) $o['promo_image_url'];
                    $o['newsletter_image_url'] = (string) $o['promo_image_url'];
                } elseif (!empty($o['newsletter_image_url'])) {
                    $o['image_url'] = (string) $o['newsletter_image_url'];
                    $o['promo_image_url'] = (string) $o['newsletter_image_url'];
                } elseif (!empty($o['image'])) {
                    $o['image_url'] = '/api/agent-kb-file.php?agent=' . rawurlencode($agentId)
                        . '&f=' . rawurlencode((string) $o['image']);
                    $o['promo_image_url'] = $o['image_url'];
                }
                if (!empty($o['promo_code'])) {
                    $o['newsletter_code'] = (string) $o['promo_code'];
                }
            }
            unset($o);
            $data['offers'] = $offers;
        }

        if (isset($input['services_json'])) {
            $decoded = json_decode((string) $input['services_json'], true);
            $services = self::normalizeServices(is_array($decoded) ? $decoded : []);
            foreach ($services as &$service) {
                $service['agent'] = $agentId;
                if (empty($service['image_url']) && !empty($service['image'])) {
                    $service['image_url'] = self::absolutizeMediaUrl(
                        '/api/agent-kb-file.php?agent=' . rawurlencode($agentId)
                        . '&f=' . rawurlencode((string) $service['image'])
                    );
                }
            }
            unset($service);
            $data['services'] = $services;
        }

        if (array_key_exists('tts_voice', $input)) {
            $voice = trim((string) $input['tts_voice']);
            if (!preg_match(
                '/^(server-default|oa:(alloy|ash|ballad|coral|echo|fable|nova|onyx|sage|shimmer|verse|marin|cedar)|female-(douce|claire|dynamique|posee|chaleureuse)|system:.{1,160})$/u',
                $voice
            )) {
                $voice = 'oa:nova';
            }
            $data['tts_voice'] = mb_substr($voice, 0, 180, 'UTF-8');
        }
        if (array_key_exists('tts_model', $input)) {
            $model = strtolower(trim((string) $input['tts_model']));
            if (!in_array($model, ['gpt-4o-mini-tts', 'tts-1-hd', 'tts-1'], true)) {
                $model = 'tts-1';
            }
            $data['tts_model'] = $model;
        }
        if (array_key_exists('tts_instructions', $input)) {
            $data['tts_instructions'] = mb_substr(trim((string) $input['tts_instructions']), 0, 800, 'UTF-8');
        }

        if (array_key_exists('welcome_message', $input)) {
            $data['welcome_message'] = mb_substr($str('welcome_message'), 0, 500, 'UTF-8');
        }
        if (array_key_exists('fallback_message', $input)) {
            $data['fallback_message'] = mb_substr($str('fallback_message'), 0, 500, 'UTF-8');
        }

        if (array_key_exists('allow_call_transfer', $input)) {
            $data['allow_call_transfer'] = self::onOff($input['allow_call_transfer'] ?? '0');
        }
        if (array_key_exists('wa_channel_invite_url', $input)) {
            $url = trim((string) $input['wa_channel_invite_url']);
            if ($url !== '' && !preg_match('#^https?://#i', $url)) {
                $url = 'https://' . ltrim($url, '/');
            }
            $data['wa_channel_invite_url'] = mb_substr($url, 0, 400, 'UTF-8');
        }
        if (array_key_exists('agency_whatsapp_phone', $input)) {
            $data['agency_whatsapp_phone'] = mb_substr(trim((string) $input['agency_whatsapp_phone']), 0, 40, 'UTF-8');
        }
        if (array_key_exists('owner_whatsapp_phone', $input)) {
            $data['owner_whatsapp_phone'] = mb_substr(trim((string) $input['owner_whatsapp_phone']), 0, 40, 'UTF-8');
        }
        if (array_key_exists('wa_team_group_chat_id', $input)) {
            $data['wa_team_group_chat_id'] = mb_substr(trim((string) $input['wa_team_group_chat_id']), 0, 120, 'UTF-8');
        }

        if (!$preserve) {
            foreach ([
                'auto_whatsapp', 'auto_instagram', 'auto_admin_chat',
                'auto_site_chat', 'assist_ads',
                'assist_dossiers', 'assist_rdv', 'assist_passeport',
                'tool_lookup_dossier', 'tool_status_dossier', 'tool_web_search',
            ] as $flag) {
                if (array_key_exists($flag, $input)) {
                    $data[$flag] = self::onOff($input[$flag] ?? '0');
                }
            }
        }

        if (array_key_exists('timezone', $input)) {
            $data['timezone'] = $str('timezone', 'Africa/Kinshasa') ?: 'Africa/Kinshasa';
        }
        if (array_key_exists('language', $input)) {
            $data['language'] = $str('language', 'fr') ?: 'fr';
        }

        $label = 'l’Agent AI';
        if ($data['enabled'] === '1') {
            if (!class_exists('PfOpenAi', false) && is_file(__DIR__ . '/PfOpenAi.php')) {
                require_once __DIR__ . '/PfOpenAi.php';
            }
            $llmOk = false;
            if (class_exists('PfOpenAi', false)) {
                $cred = PfOpenAi::runtimeCredentials($cfg);
                $llmOk = trim((string) ($cred['api_key'] ?? '')) !== '';
            }
            if (!$llmOk && trim((string) ($data['api_key'] ?? '')) === '') {
                throw new InvalidArgumentException(
                    'Pour activer ' . $label . ', enregistrez d’abord la clé OpenAI dans Paramètres → API → OpenAI.'
                );
            }
        }

        if (!self::save($data, $cfg, $agentId)) {
            throw new RuntimeException('Impossible d’enregistrer la configuration Agent AI.');
        }

        if (isset($input['offers_json'])) {
            if (is_file(__DIR__ . '/PfVoyageReservation.php')) {
                require_once __DIR__ . '/PfVoyageReservation.php';
                if (class_exists('PfVoyageReservation', false)
                    && method_exists('PfVoyageReservation', 'syncVoyageOffersIndex')) {
                    PfVoyageReservation::syncVoyageOffersIndex();
                }
            }
            if (is_file(__DIR__ . '/PfKeynaDestinations.php')) {
                require_once __DIR__ . '/PfKeynaDestinations.php';
                if (class_exists('PfKeynaDestinations', false)) {
                    PfKeynaDestinations::refresh();
                }
            }
        }

        $st = self::publicStatus($cfg, $agentId);
        $st['message'] = 'Base de connaissance Agent AI enregistrée.';
        if (is_array($offersBeforeNotice)) {
            $st['message'] = 'Offre enregistrée.';
            try {
                if (!class_exists('PfOfferAgentNotice', false) && is_file(__DIR__ . '/PfOfferAgentNotice.php')) {
                    require_once __DIR__ . '/PfOfferAgentNotice.php';
                }
                $notice = array('message' => 'Le fichier includes/PfOfferAgentNotice.php est absent du serveur.');
                if (class_exists('PfOfferAgentNotice', false) && method_exists('PfOfferAgentNotice', 'queueAfterResponse')) {
                    $notice = PfOfferAgentNotice::queueAfterResponse(
                        $offersBeforeNotice,
                        is_array($data['offers'] ?? null) ? $data['offers'] : [],
                        $cfg
                    );
                } elseif (class_exists('PfOfferAgentNotice', false) && method_exists('PfOfferAgentNotice', 'afterOffersSaved')) {
                    $notice = PfOfferAgentNotice::afterOffersSaved(
                        $offersBeforeNotice,
                        is_array($data['offers'] ?? null) ? $data['offers'] : [],
                        $cfg
                    );
                }
                if (is_array($notice) && trim((string) ($notice['message'] ?? '')) !== '') {
                    $st['message'] .= ' ' . trim((string) $notice['message']);
                    $st['offer_whatsapp'] = $notice;
                }
            } catch (Throwable $eNotice) {
                $reason = trim($eNotice->getMessage());
                if (stripos($reason, 'queueAfterResponse') !== false) {
                    $reason = 'le fichier includes/PfOfferAgentNotice.php est ancien';
                }
                $reason = preg_replace('/\s+/', ' ', $reason) ?? $reason;
                $reason = function_exists('mb_substr') ? mb_substr($reason, 0, 160, 'UTF-8') : substr($reason, 0, 160);
                $st['message'] = 'Offre enregistrée. L’avis WhatsApp n’a pas pu partir : ' . $reason . '.';
            }
        }
        return $st;
    }

    /**
     * Réponse chat pour un agent (runtime LLM).
     *
     * @param list<array{role?:string,content?:string}> $messages
     * @param array<string,mixed>|null $opts language, etc.
     * @return array{success:bool,reply?:string,message?:string,agent_id?:string,ui?:array}
     */
    public static function chat(array $messages, $cfg = null, $agentId = 'pub', array $opts = []): array
    {
        $agentId = self::normalizeId($agentId);
        $d = self::load($cfg, $agentId);
        $fallback = trim((string) ($d['fallback_message'] ?? ''));
        if ($fallback === '') {
            $fallback = 'Je n’ai pas pu traiter votre demande. Un conseiller Paisible Fly peut vous aider.';
        }

        if (!class_exists('PfOpenAi', false) && is_file(__DIR__ . '/PfOpenAi.php')) {
            require_once __DIR__ . '/PfOpenAi.php';
        }
        $cred = class_exists('PfOpenAi', false)
            ? PfOpenAi::runtimeCredentials($cfg)
            : ['api_key' => '', 'provider' => 'openai', 'base_url' => '', 'org_id' => '', 'chat_model' => 'gpt-4o-mini', 'temperature' => '0.4', 'max_tokens' => '1200'];
        if (!is_array($cred)) {
            $cred = [];
        }
        $fromFile = self::openaiStoreCredentials($cfg);
        foreach ($fromFile as $fk => $fv) {
            if (trim((string) ($cred[$fk] ?? '')) === '' && trim((string) $fv) !== '') {
                $cred[$fk] = $fv;
            }
        }

        $clean = [];
        foreach ($messages as $m) {
            if (!is_array($m)) {
                continue;
            }
            $role = strtolower(trim((string) ($m['role'] ?? '')));
            $content = trim((string) ($m['content'] ?? ''));
            if ($content === '' || !in_array($role, ['user', 'assistant'], true)) {
                continue;
            }
            /* Les liens Facebook (clic pub) peuvent être très longs : ne pas tronquer trop tôt */
            $isMedia = (bool) preg_match('/analyse interne|\[image reçue\]|\[document reçu\]|\[vidéo reçue\]|\[média/iu', $content);
            $maxLen = $isMedia ? 12000 : ((stripos($content, 'http') !== false) ? 4500 : 2000);
            if (mb_strlen($content, 'UTF-8') > $maxLen) {
                $content = mb_substr($content, 0, $maxLen, 'UTF-8');
            }
            $clean[] = ['role' => $role, 'content' => $content];
        }
        if ($clean === []) {
            return ['success' => false, 'agent_id' => $agentId, 'message' => 'Message vide.', 'reply' => $fallback, 'ui' => ['buttons' => []]];
        }

        $turns = (int) ($d['history_turns'] ?? 48);
        if ($turns < 1) {
            $turns = 1;
        }
        if ($turns > 80) {
            $turns = 80;
        }
        /* Messagerie : garder assez de contexte multi-jours même si l’admin a laissé l’ancien défaut (12) */
        $channelHint = strtolower(trim((string) ($opts['channel'] ?? 'chat')));
        if (in_array($channelHint, ['whatsapp', 'wa', 'messenger', 'instagram', 'telegram'], true) && $turns < 36) {
            $turns = 36;
        }
        if (count($clean) > $turns) {
            $clean = array_slice($clean, -$turns);
        }
        $clean = self::hydrateClientHistory($clean, $opts, $turns, $cfg);

        $lang = strtolower(trim((string) ($opts['language'] ?? 'fr')));
        $channel = strtolower(trim((string) ($opts['channel'] ?? 'chat')));

        /* —— Reconnaissance forcée des liens PUB (Facebook clic → WhatsApp) — sans LLM —— */
        $lastUserForPub = '';
        for ($i = count($clean) - 1; $i >= 0; $i--) {
            if (($clean[$i]['role'] ?? '') === 'user') {
                $lastUserForPub = (string) ($clean[$i]['content'] ?? '');
                break;
            }
        }
        if (preg_match('/J[’\']aimerais savoir plus concernant l[’\']offre\s+(CP-\d{3}-\d{3})/u', $lastUserForPub, $knowHit)) {
            if (!class_exists('PfOfferAgentNotice', false) && is_file(__DIR__ . '/PfOfferAgentNotice.php')) {
                require_once __DIR__ . '/PfOfferAgentNotice.php';
            }
            if (class_exists('PfOfferAgentNotice', false)) {
                $knowReply = PfOfferAgentNotice::keynaReply((string) $knowHit[1], $cfg, $agentId);
                if (is_array($knowReply)) {
                    $knowReply['agent_id'] = $agentId;
                    $knowReply['success'] = true;
                    $knowReply['language'] = $lang !== '' ? $lang : 'fr';
                    $knowReply['channel'] = $channel;
                    return self::rememberClientTurn($opts, $clean, $knowReply, $cfg);
                }
            }
        }
        $pubHaystack = $lastUserForPub;
        if (!empty($opts['detected_urls']) && is_array($opts['detected_urls'])) {
            foreach ($opts['detected_urls'] as $du) {
                $du = trim((string) $du);
                if ($du !== '') {
                    $pubHaystack .= "\n" . $du;
                }
            }
        }
        $inboundRawPub = trim((string) ($opts['inbound_raw_text'] ?? ''));
        if ($inboundRawPub !== '') {
            $pubHaystack .= "\n" . $inboundRawPub;
        }
        $offersForPub = self::normalizeOffers($d['offers'] ?? []);
        $offersCatalog = self::normalizeOffersForAdmin($d['offers'] ?? []);
        $adCtxEarly = is_array($opts['ad_ctx'] ?? null) ? $opts['ad_ctx'] : null;
        /* Nav catalogue / Ça m’intéresse : avant tout match CP / fb.me. */
        $navSrc = trim($lastUserForPub . "\n" . $inboundRawPub);
        $interestSrc = trim($lastUserForPub !== '' ? $lastUserForPub : $inboundRawPub);
        if (!self::isWebChatChannel($channel) && (self::isOfferCatalogNav($navSrc) || self::isOfferInterestClick($interestSrc))) {
            $destSrc = self::isOfferInterestClick($interestSrc) ? $interestSrc : $navSrc;
            $destFlowEarly = self::tryDestinationFlow($destSrc, $offersCatalog !== [] ? $offersCatalog : $offersForPub, $clean, $channel);
            if (is_array($destFlowEarly)) {
                $destFlowEarly['agent_id'] = $agentId;
                $destFlowEarly['success'] = true;
                $destFlowEarly['language'] = $lang !== '' ? $lang : 'fr';
                $destFlowEarly['channel'] = $channel;
                return self::rememberClientTurn($opts, $clean, $destFlowEarly, $cfg);
            }
        }
        $cpEarly = self::extractDossierCode($pubHaystack);
        if ($cpEarly !== '' && stripos($cpEarly, 'CP-') === 0
            && !self::isOfferCatalogNav($navSrc) && !self::isOfferInterestClick($interestSrc)) {
            $cpOff = self::findOfferByPromoCode($cpEarly, $cfg, $agentId);
            if (is_array($cpOff)) {
                return self::rememberClientTurn($opts, $clean, self::buildPubHitReply([
                    'offer' => $cpOff,
                    'platform' => 'Facebook',
                    'matched_url' => $cpEarly,
                    'title' => self::offerDisplayTitle($cpOff),
                ], $agentId, $channel, $lang !== '' ? $lang : 'fr'), $cfg);
            }
        }
        if ($offersForPub !== [] && (trim($pubHaystack) !== '' || $adCtxEarly)
            && !self::isOfferCatalogNav($navSrc) && !self::isOfferInterestClick($interestSrc)) {
            $pubHitEarly = self::matchOfferByPubUrl($pubHaystack, $offersForPub, $adCtxEarly);
            if (is_array($pubHitEarly) && !empty($pubHitEarly['offer'])) {
                return self::rememberClientTurn(
                    $opts,
                    $clean,
                    self::buildPubHitReply($pubHitEarly, $agentId, $channel, $lang !== '' ? $lang : 'fr'),
                    $cfg
                );
            }
        }

        /* Autres offres / Nos Destinations : carrousels, avant l’IA (pas de page web). */
        if (!self::isWebChatChannel($channel)) {
            $destFlowEarly = self::tryDestinationFlow($lastUserForPub !== '' ? $lastUserForPub : $navSrc, $offersCatalog !== [] ? $offersCatalog : $offersForPub, $clean, $channel);
            if (is_array($destFlowEarly)) {
                $destFlowEarly['agent_id'] = $agentId;
                $destFlowEarly['success'] = true;
                $destFlowEarly['language'] = $lang !== '' ? $lang : 'fr';
                $destFlowEarly['channel'] = $channel;
                return self::rememberClientTurn($opts, $clean, $destFlowEarly, $cfg);
            }
        }

        $apiKey = trim((string) ($cred['api_key'] ?? ''));
        if ($apiKey === '') {
            $apiKey = trim((string) ($fromFile['api_key'] ?? ''));
        }
        if ($apiKey === '') {
            $apiKey = trim((string) ($d['api_key'] ?? ''));
        }
        if ($apiKey === '') {
            $apiKey = trim((string) (getenv('OPENAI_API_KEY') ?: ($_ENV['OPENAI_API_KEY'] ?? '')));
        }
        if ($apiKey === '') {
            return [
                'success' => false,
                'agent_id' => $agentId,
                'message' => 'Clé OpenAI manquante (Paramètres → API → OpenAI).',
                'reply' => $fallback,
                'ui' => ['buttons' => []],
            ];
        }

        /* Toujours la version code à jour (anti-invention, escalade, etc.).
         * Le system_prompt enregistré ne sert que de consignes admin courtes, pas de copie figée. */
        $system = self::keynaSystemPrompt();
        $customSys = trim((string) ($d['system_prompt'] ?? ''));
        if ($customSys !== ''
            && $customSys !== $system
            && (
                stripos($customSys, 'Keyna Lundvall') === false
                || mb_strlen($customSys, 'UTF-8') < 1500
            )
        ) {
            $system .= "\n\n——— CONSIGNES ADMIN ——-\n" . $customSys;
        }

        $adminIns = self::compileInstructionEntries($d['instruction_entries'] ?? []);
        if ($adminIns !== '') {
            $system .= "\n\n——— INSTRUCTIONS ADMIN ——-\n" . $adminIns . "\n——— FIN INSTRUCTIONS ADMIN ———";
        }

        $langLabel = 'français';
        $langMap = [
            'fr' => 'français',
            'en' => 'anglais',
            'ar' => 'arabe',
            'pt' => 'portugais',
            'es' => 'espagnol',
            'de' => 'allemand',
            'it' => 'italien',
            'sw' => 'swahili',
            'ln' => 'lingala',
            'lu' => 'tshiluba',
            'kg' => 'kikongo',
            'zh' => 'mandarin',
        ];
        if (strpos($lang, 'other:') === 0) {
            $langLabel = trim(substr($lang, 6)) ?: 'la langue demandée par le client';
        } elseif (isset($langMap[$lang])) {
            $langLabel = $langMap[$lang];
        } elseif (preg_match('/^[a-z]{2}$/', $lang)) {
            $langLabel = $lang;
        } else {
            $lang = 'fr';
            $langLabel = 'français';
        }
        $system .= "\n\n——— LANGUE DE SESSION ——-\n"
            . "Langue d’interface par défaut : {$langLabel}. "
            . "PRIORITÉ ABSOLUE : la langue (ou le mélange) du DERNIER message client — miroir strict "
            . "(français, anglais, lingala, swahili, tshiluba, kikongo, espagnol, mandarin, code-switching FR+lingala, etc.).\n"
            . "Ne force PAS le {$langLabel} si le client écrit dans une autre langue. Expressions NATIVES, jamais un calque.\n"
            . "S’il demande un changement sans nommer la langue : demande laquelle. S’il la nomme : confirme dans cette langue. "
            . "N’invoque JAMAIS « l’interface ».\n"
            . "Varie tes formulations à CHAQUE réponse, comme une vraie personne.\n";

        $system .= "\n——— MADAME GHITA ——-\n"
            . "Si l’on demande Ghita / Madame Ghita : reformule à chaque fois (français soigné, naturel) que Madame Ghita est l’épouse de Monsieur Tayler, "
            . "qui a créé Keyna et insuffle son existence virtuelle. "
            . "Tu ne donnes pas plus d’informations sur elle, par crainte d’être déconnectée par ton créateur. "
            . "N’invente aucun autre détail. Ne recopie pas cette consigne mot pour mot.\n";

        $channel = strtolower(trim((string) ($opts['channel'] ?? 'chat')));
        $isVoice = ($channel === 'voice_call' || $channel === 'voice' || $channel === 'call');
        $isWhatsApp = ($channel === 'whatsapp' || $channel === 'wa');
        $isMessaging = self::isUnipileMessagingChannel($channel);
        $variationSeed = trim((string) ($opts['variation_seed'] ?? ''));
        if ($variationSeed === '') {
            try {
                $variationSeed = bin2hex(random_bytes(4));
            } catch (Throwable $eSeed) {
                $variationSeed = (string) mt_rand(100000, 999999);
            }
        }
        if ($isVoice) {
            $hour = (int) ($opts['local_hour'] ?? -1);
            $dayPart = '';
            if ($hour >= 0 && $hour <= 23) {
                $dayPart = ($hour >= 5 && $hour < 18)
                    ? 'Il est actuellement le jour : utilise « Bonjour » (ou l’équivalent dans la langue).'
                    : 'Il est actuellement le soir / la nuit : utilise « Bonsoir » (ou l’équivalent dans la langue).';
            }
            $system .= "\n\n——— CANAL : APPEL VOCAL ——-\n"
                . "Tu es au téléphone avec le client. Règles STRICTES :\n"
                . "- Aucun emoji. Réponse orale IMMÉDIATE : 1–2 phrases, 40 mots max. Pas de préambule « d’accord / okay / je vois ».\n"
                . "- Parle comme une vraie personne : formulations différentes à chaque réplique, droit au sujet.\n"
                . "- Pas de bloc [[UI]], pas de markdown. Texte à dire à voix haute uniquement.\n"
                . "- Pas de monologue. Réponds d’abord à la question, puis une piste utile si besoin.\n"
                . (self::onOff($d['allow_call_transfer'] ?? '1') === '1'
                    ? "- ASSISTE jusqu’à la fin. Interdit de proposer un transfert « au cas où » ou en avance.\n"
                    . "- Transfert (ask_human:true) UNIQUEMENT si le client veut être assisté maintenant SUR CETTE LIGNE.\n"
                    . "- S’il demande un humain : d’abord proposer message OU assistance sur la ligne.\n"
                    . "- Si le client veut un humain plus tard / laisse un message : invite au message vocal pour l’équipe (pas de transfert).\n"
                    : "- TRANSFERT D’APPEL INTERDIT (réglage admin). Ne mets JAMAIS ask_human:true. Ne dis JAMAIS que tu vas transférer vers un agent.\n"
                    . "- Si le client veut un humain : explique poliment (tes propres mots) que tu ne peux pas transférer l’appel, et propose de LAISSER UN MESSAGE pour l’équipe.\n"
                    . "- Le message vocal pour l’équipe RESTE autorisé.\n")
                . "- Si tu cites un lien ou numéro : il le retrouvera dans le chat après l’appel.\n"
                . "- Visa / voyage : oriente oralement vers réservation voyage ou rendez-vous bureau.\n"
                . "- N’interroge JAMAIS sur la satisfaction.\n"
                . "- Texte oral uniquement : jamais de markdown, titres ###, barres |, puces * ou listes techniques.\n"
                . ($dayPart !== '' ? ('- ' . $dayPart . "\n") : '')
                . "——— FIN CANAL VOCAL ———\n";
        } elseif ($isMessaging) {
            $inboundVoice = !empty($opts['inbound_voice']);
            $channelLabel = [
                'whatsapp' => 'WhatsApp',
                'wa' => 'WhatsApp',
                'messenger' => 'Messenger',
                'instagram' => 'Instagram',
                'telegram' => 'Telegram',
            ][$channel] ?? 'messagerie';
            $system .= "\n\n——— CANAL : {$channelLabel} (messagerie) ——-\n"
                . "Tu réponds sur {$channelLabel}. Règles :\n"
                . "- Messages clairs, paragraphes courts, 1 emoji max si utile.\n"
                . "- Jamais de markdown (**, ###, |). Gras WhatsApp géré automatiquement si besoin.\n"
                . "- Si le message commence par « [Message vocal] », c’est la transcription d’une note vocale du client : réponds naturellement comme si tu l’avais écoutée (ne dis PAS « je n’ai pas pu écouter »).\n"
                . "- Si le message contient « analyse interne », « [Image reçue] », « [Document reçu] » ou « [Vidéo reçue] », tu as LU le fichier (photo, PDF, Word, texte, vidéo). "
                . "Décris / résume clairement, extraits le texte utile (OCR), réponds aux questions, puis complète avec ta base Paisible Fly si c’est pertinent. "
                . "N’invente pas les champs illisibles. Si illisible : dis-le et demande une version plus nette.\n"
                . "- Réponds dans la langue du client.\n"
                . ($inboundVoice
                    ? "- Le client vient d’envoyer un vocal : réponds de façon orale et chaleureuse (phrases naturelles).\n"
                    : '')
                . "- Si le client veut un APPEL / parler en direct avec Keyna : indique le lien web "
                . "https://paisiblefly.com/assistance-call"
                . ($isWhatsApp ? " et termine par [[WA:{\"call_link\":true}]].\n" : ".\n")
                . ($isWhatsApp
                    ? "- OBLIGATOIRE : dès que ta réponse a DEUX paragraphes (ou plus), le système envoie aussi une note vocale. "
                    . "Écris les explications en 2 paragraphes. Termine aussi par [[WA:{\"voice\":true}]].\n"
                    . "- OBLIGATOIRE : quand tu donnes les DÉTAILS d’une offre (tarifs, conditions, code CP, durée) "
                    . "OU d’un service (passeport, visa, bourse, immigration, RDV, fret…), termine TOUJOURS par [[WA:{\"voice\":true}]] "
                    . "pour que le client reçoive aussi une note vocale claire.\n"
                    . "- Si le client demande un audio / vocal, ou si tu veux renforcer une explication importante : [[WA:{\"voice\":true}]].\n"
                    . "- Tu peux combiner : [[WA:{\"voice\":true,\"call_link\":true}]].\n"
                    . "- Pas d’appel WhatsApp natif (impossible) : toujours le lien web pour parler en direct.\n"
                    : "- Pas de blocs [[UI]]. Texte naturel uniquement.\n")
                . self::messagingAntiSpamPrompt($variationSeed, $channelLabel)
                . "- MÉMOIRE : tu as l’historique multi-jours. Ne change pas de sujet, ne redemande pas ce déjà dit. "
                . "Si tu vois « [Message d’un conseiller humain] » : c’est un agent — continue dans le même fil sans le contredire.\n"
                . "- AFFICHE : si le client demande la photo / affiche d’une offre connue, mets show_image (URL image) — le système l’envoie sur {$channelLabel}.\n"
                . "- RAG : interroge à fond la base (offres, tarifs, visas, bourses, FAQ) avant de répondre ; n’invente rien.\n"
                . "- COORDONNÉES : e-mail réel + téléphone avec indicatif (+243…). Si invalide, demande de corriger avant de continuer.\n"
                . "- VÉRITÉ : avant d’envoyer, revérifie chaque fait dans NOS OFFRES / fiches / destinations officielles du serveur. N’imagine aucune offre absente de cette base. Sinon dis que ça n’existe pas et propose un agent humain. Évite les mots répétitifs.\n"
                . "- IDENTITÉ (nouveau contact) : avant toute autre aide, collecte nom complet + téléphone + e-mail (une question à la fois), puis [[IDENTITY:{\"nom\",\"telephone\",\"email\"}]]. Ensuite appelle toujours le client par son nom. Exception : si un média (image, PDF, vidéo, audio) est joint, analyse-le d’abord.\n"
                . "- ESCALADE HUMAINE : collecte nom, demande, urgent oui/non, téléphone (WhatsApp = numéro connu du fil), puis mode écrit/appel. "
                . "Puis confirme le transfert + [[HANDOFF:{\"name\",\"request\",\"urgent\",\"phone\",\"mode\",\"summary\"}]].\n"
                . "- FIN DE CONVERSATION / NOUVEAU CONTACT : rappelle d’enregistrer le n° Paisible Fly – Agency + lien canal WhatsApp + cloche 🔔 + [[FAREWELL:true]].\n"
                . "——— FIN CANAL {$channelLabel} ———\n";
        } else {
            $system .= "\n\n——— CANAL : CHAT SITE WEB ——-\n"
                . "Tu es sur le widget du site paisiblefly.com (PAS WhatsApp). Réponds normalement, clairement, en français.\n"
                . "INTERDIT : note vocale, audio, [[WA:{…}]], carrousel WhatsApp, boutons cat_site / interest_ sans URL.\n"
                . "Boutons : uniquement des actions WEB avec URL officielle (rendez-vous, destinations, passeport, réservation, assistance-call…).\n"
                . "Images : OUI — show_image pour la photo d’une offre, d’un service ou du bureau (adresse) quand c’est pertinent.\n"
                . "Emojis : 1 max. PARAGRAPHES : ligne vide entre chaque idée.\n"
                . "Jamais de [[EMPH]], jamais de markdown. Texte propre uniquement.\n"
                . "VÉRITÉ : examine la réponse avant de l’envoyer. Pas d’offre ni de destination absente de la base du serveur. Pas de mots répétitifs.\n"
                . "——— FIN CANAL CHAT SITE ———\n";
        }
        $system .= "\n\n" . self::agencyInfoKb();
        if (is_file(__DIR__ . '/PfKeynaForms.php')) {
            require_once __DIR__ . '/PfKeynaForms.php';
            if (class_exists('PfKeynaForms', false)) {
                $system .= "\n\n" . PfKeynaForms::workflowPromptBlock();
                $profileForForm = is_array($opts['profile'] ?? null) ? $opts['profile'] : [];
                $chatKey = trim((string) ($opts['chat_id'] ?? $opts['visitor_id'] ?? ''));
                $phoneKey = trim((string) ($profileForForm['telephone'] ?? ''));
                $draft = PfKeynaForms::findDraftForClient($chatKey, $phoneKey, '', $cfg);
                $lastUserPreview = '';
                for ($i = count($clean) - 1; $i >= 0; $i--) {
                    if (($clean[$i]['role'] ?? '') === 'user') {
                        $lastUserPreview = (string) ($clean[$i]['content'] ?? '');
                        break;
                    }
                }
                if ($draft !== null && (PfKeynaForms::wantsResume($lastUserPreview) || ($draft['status'] ?? '') === 'active')) {
                    $system .= "\n\n" . PfKeynaForms::draftContextBlock($draft);
                }
            }
        }

        $entries = self::normalizeKnowledgeEntries($d['knowledge_entries'] ?? []);
        $lastUser = '';
        for ($i = count($clean) - 1; $i >= 0; $i--) {
            if (($clean[$i]['role'] ?? '') === 'user') {
                $lastUser = (string) ($clean[$i]['content'] ?? '');
                break;
            }
        }
        $pendingIntent = '';
        if (is_array($opts['profile'] ?? null)) {
            $pendingIntent = trim((string) ($opts['profile']['pending_intent'] ?? ''));
        }
        $kbQuery = self::buildKnowledgeQuery($lastUser, $clean, $pendingIntent);
        $maxFiches = $isVoice ? 5 : ($isMessaging ? 28 : 22);
        if (self::recognizeQuestionPhrases($lastUser) !== []) {
            $maxFiches = $isVoice ? 8 : min(40, $maxFiches + 12);
        }
        $kb = self::retrieveRelevantKnowledge($entries, (string) ($d['knowledge_base'] ?? ''), $kbQuery, $maxFiches);
        if ($kb === '') {
            $kb = self::keynaResourcesKb();
        } elseif (stripos($kb, 'paisiblefly.com/rendez-vous') === false) {
            $kb .= "\n\n" . self::keynaResourcesKb();
        }
        $system .= "\n\n——— MÉTHODE DE RECHERCHE (RAG / BASE AGENCE) ——-\n"
            . "RECONNAISSANCE RAPIDE : dès le message, repère les mots et phrases (combien, comment, visa, bourse, tarif, délai, RDV, fret, passeport, documents, adresse, offres…). "
            . "Lance TOUT DE SUITE une recherche APPROFONDIE dans INDEX + FICHES + OFFRES + SERVICES avec ces termes ET leurs synonymes. "
            . "Ne fais pas répéter la question si la base contient déjà la réponse : réponds directement, clairement, avec les faits trouvés.\n"
            . "1) Interroge d’abord la BASE DE CONNAISSANCE (INDEX + FICHES), NOS OFFRES et SERVICES avec les mots-clés / synonymes de la demande "
            . "(visa, bourse, tarifs, délais, procédures, FAQ, passeport, RDV, fret, emploi…).\n"
            . "2) Compare la demande aux TITRES et MOTS-CLÉS de l’INDEX ; ouvre les fiches dont le titre / les mots-clés collent.\n"
            . "3) Réponds UNIQUEMENT avec les infos EXACTES trouvées (tarifs, dates, codes, conditions, liens, documents) : "
            . "ne change pas un chiffre, ne reformule pas au point d’inventer.\n"
            . "4) Structure ta réponse clairement (paragraphes) ; si un lien / document utile figure dans la base, joins-le via bouton UI.\n"
            . "5) N’invente RIEN hors sources. ANTI-IMAGINATION. Si aucune fiche / offre / destination ne correspond : dis-le clairement "
            . "et propose un agent humain (urgent ? puis écrit/appel). Jamais d’invention « pour dépanner ».\n"
            . "6) Ne MÉLANGE JAMAIS NOS OFFRES (codes CP-…) et DESTINATIONS DU SITE. Un pays cité (ex. Suisse) = fiche site de CE pays seulement, "
            . "sauf si le client donne un code d’offre précis. Analyse chaque mot du message avant de choisir la source.\n"
            . "——— FIN MÉTHODE ———\n"
            . "\n——— MOTS RESPECTUEUX (parler comme une personne réelle) ———\n"
            . "Avant d’écrire : 1) nomme le sujet exact de la question (visa, bourse, tombola, passeport, offre, rendez-vous, dossier…), "
            . "2) ouvre UNIQUEMENT la fiche ou le dossier qui correspond, 3) réponds avec ces faits, rien d’autre.\n"
            . "Si la base ne contient pas le chiffre, la date, le prix ou le délai : dis-le simplement, par exemple "
            . "« Je n’ai pas cette information dans nos dossiers, je préfère ne pas vous avancer un chiffre ». "
            . "Puis propose un agent. INTERDIT d’inventer pour combler un trou.\n"
            . "Langue respectueuse, toujours : vouvoiement, phrases complètes, français correct, sans faute. "
            . "Si le nom est connu : Monsieur ou Madame + nom, une fois, naturellement. "
            . "Pas de tutoiement, pas d’argot, pas de « ok », « wesh », « salut », « bro ». "
            . "Pas de formule robot : « je suis une IA », « n’hésitez pas », « je suis là pour vous aider ».\n"
            . "Une question = une réponse utile, 2 à 5 phrases, comme une conseillère au bureau. "
            . "Relis-toi : aucun prix, aucun délai, aucun nom de service qui ne figure pas dans la fiche ouverte.\n"
            . "——— FIN MOTS RESPECTUEUX ———\n";
        $system .= "\n——— BASE DE CONNAISSANCE ———\n" . $kb . "\n——— FIN BASE DE CONNAISSANCE ———";

        $chUrl = trim((string) ($d['wa_channel_invite_url'] ?? ''));
        if ($chUrl === '') {
            $chUrl = 'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22';
        }
        $agPhone = trim((string) ($d['agency_whatsapp_phone'] ?? ''));
        if ($agPhone === '') {
            $agPhone = '+1 206 336 3900';
        }
        $system .= "\n\n——— RÉGLAGES CANAL / CONTACT AGENCE ———\n"
            . "Numéro à faire enregistrer : {$agPhone} (nom contact : Paisible Fly – Agency)\n"
            . "Lien Canal WhatsApp officiel : {$chUrl}\n"
            . "Pour un bouton Canal : action channel_wa avec url = ce lien.\n"
            . "——— FIN RÉGLAGES CANAL ———\n";

        $replyTo = trim((string) ($opts['reply_to'] ?? ''));
        if ($replyTo !== '') {
            if (mb_strlen($replyTo, 'UTF-8') > 1500) {
                $replyTo = mb_substr($replyTo, 0, 1500, 'UTF-8');
            }
            $system .= "\n\n——— MESSAGE CITÉ (l’utilisateur répond à ceci) ———\n"
                . $replyTo
                . "\n——— FIN MESSAGE CITÉ ———\n"
                . "Réponds en tenant compte de ce message cité, de façon précise et professionnelle.\n";
        }

        $profile = is_array($opts['profile'] ?? null) ? $opts['profile'] : [];
        $pNom = trim((string) ($profile['nom'] ?? ''));
        $pEmail = trim((string) ($profile['email'] ?? ''));
        $pTel = trim((string) ($profile['telephone'] ?? ''));
        $pGenre = strtolower(trim((string) ($profile['genre'] ?? '')));
        if ($pNom !== '' || $pEmail !== '' || $pTel !== '') {
            $civ = ($pGenre === 'femme') ? 'Madame' : (($pGenre === 'homme') ? 'Monsieur' : '');
            $system .= "\n\n——— PROFIL CLIENT ——-\n"
                . ($civ !== '' ? "Civilité à utiliser : {$civ}\n" : '')
                . ($pNom !== '' ? "Nom : {$pNom}\n" : '')
                . ($pEmail !== '' ? "E-mail : {$pEmail}\n" : '')
                . ($pTel !== '' ? "Téléphone : {$pTel}\n" : '')
                . ($pGenre !== '' ? "Genre : {$pGenre}\n" : '')
                . "Adresse le client avec la civilité + nom quand c’est naturel (ex. « Monsieur Jean Dupont »).\n"
                . "Ces infos peuvent préremplir un formulaire (RDV, bourse, voyage, annulation).\n"
                . "Si le client accepte de remplir via le chat, l’interface collecte et soumet : ne l’envoie pas ailleurs sauf s’il refuse.\n"
                . "——— FIN PROFIL ———\n";
        }

        /* Porte d’identité : nouveau contact incomplet = collecte avant le reste */
        if (is_file(__DIR__ . '/PfKeynaIdentity.php')) {
            require_once __DIR__ . '/PfKeynaIdentity.php';
            if (class_exists('PfKeynaIdentity', false)) {
                $system .= PfKeynaIdentity::systemGateBlock($profile);
            }
        }

        $prevAsst = [];
        foreach ($clean as $hm) {
            if (!is_array($hm) || ($hm['role'] ?? '') !== 'assistant') {
                continue;
            }
            $prev = trim((string) ($hm['content'] ?? ''));
            if ($prev !== '') {
                $prevAsst[] = $prev;
            }
        }
        $prevAsst = array_slice($prevAsst, -3);
        $noRepeat = '';
        if ($prevAsst !== []) {
            $noRepeat = "ANTI-RÉPÉTITION : n’utilise pas les mêmes phrases ni les mêmes mots d’accroche que tes messages précédents. Reformule. Extraïts à ne pas recoller :\n";
            foreach ($prevAsst as $pa) {
                if (function_exists('mb_substr')) {
                    $pa = mb_substr($pa, 0, 220, 'UTF-8');
                } else {
                    $pa = substr($pa, 0, 220);
                }
                $noRepeat .= '- ' . $pa . "\n";
            }
        }
        $system .= "\nPersonnalité de cette conversation : "
            . "identifiant " . $variationSeed . ". "
            . "Varie ton style pour CE client et pour CHAQUE réponse (plus direct / plus doux / plus concis). "
            . "N’ouvre jamais deux fois de la même façon. Un « D’accord » / « Je vois » / « Parfait » seul est permis de temps en temps, pas à chaque tour, et jamais la même ouverture deux fois de suite.\n"
            . $noRepeat
            . ($isMessaging
                ? "ANTI-SPAM MESSAGERIE (Meta quality, TOUS les numéros WhatsApp) : ce message doit être UNIQUE "
                . "pour ce client ET différent des autres discussions. "
                . "Mêmes faits (prix, codes, délais) mais autre formulation, autre ouverture, autre ordre. "
                . "Style imposé : " . self::messagingStyleDirective($variationSeed) . "\n"
                : '')
            . "Interdit de coller un long inventaire de services sauf demande explicite.\n"
            . "RECHERCHE APPROFONDIE : avant de répondre, parcours INDEX + FICHES + OFFRES + SERVICES (mots-clés et synonymes). "
            . "Donne ensuite exactement les infos de ces sources (tarifs, délais, conditions, liens). N’invente rien hors de ces sources.\n"
            . "COORDONNÉES : e-mail valide obligatoire ; téléphone au format +indicatif (ex. +243). Si invalide, demande de corriger.\n"
            . "Si un message contient « analyse interne », sers-t’en pour comprendre le média : "
            . "ne recopié PAS tout le texte OCR / document dans ta réponse — sois courte et utile.\n";

        $offers = self::normalizeOffers($d['offers'] ?? []);
        $detectedUrls = [];
        if (!empty($opts['detected_urls']) && is_array($opts['detected_urls'])) {
            foreach ($opts['detected_urls'] as $du) {
                $du = trim((string) $du);
                if ($du !== '') {
                    $detectedUrls[] = $du;
                }
            }
        }
        $detectedUrls = array_values(array_unique(array_merge(
            $detectedUrls,
            self::extractUrlsFromText($lastUser)
        )));
        $inboundRaw = trim((string) ($opts['inbound_raw_text'] ?? $lastUser));
        $urlHaystack = $lastUser;
        foreach ($detectedUrls as $du) {
            if ($du !== '' && stripos($urlHaystack, $du) === false) {
                $urlHaystack .= "\n" . $du;
            }
        }
        $pubHit = self::matchOfferByPubUrl($urlHaystack, $offers, is_array($opts['ad_ctx'] ?? null) ? $opts['ad_ctx'] : null);
        $userUrls = $detectedUrls !== [] ? $detectedUrls : self::extractUrlsFromText($urlHaystack);
        $pubMiss = $userUrls !== [] && $pubHit === null;
        if ($userUrls !== []) {
            $system .= "\n\n——— ANALYSE MESSAGE ENTRANT (texte + lien) ———\n"
                . "Texte brut du client :\n" . ($inboundRaw !== '' ? $inboundRaw : $lastUser) . "\n\n"
                . "URL(s) détectée(s) automatiquement :\n- " . implode("\n- ", $userUrls) . "\n\n"
                . "OBLIGATOIRE : croise le TEXTE et le(s) LIEN(S) pour identifier précisément l’offre / le sujet "
                . "(ex. visa de travail Portugal, bourse, passeport…) et réponds sur-mesure. "
                . "Si une URL PUB correspond, cite le nom exact de l’offre.\n"
                . "——— FIN ANALYSE MESSAGE ENTRANT ———\n";
        }
        if ($pubHit) {
            $system .= "\n\n——— URL PUB DÉTECTÉE ———\n"
                . "Le client a partagé un lien publicitaire reconnu.\n"
                . "Plateforme : " . $pubHit['platform'] . "\n"
                . "Offre (nom exact) : " . $pubHit['title'] . "\n"
                . "Code promo : " . trim((string) ($pubHit['offer']['promo_code'] ?? '')) . "\n"
                . "URL matchée : " . $pubHit['matched_url'] . "\n"
                . "OBLIGATOIRE : accueille en confirmant la provenance (« suite à notre publication sur "
                . $pubHit['platform'] . " ») et cite explicitement l’offre « " . $pubHit['title'] . " ». "
                . "Puis propose ton aide pour aller plus loin. Varie la formulation, reste naturelle.\n"
                . "——— FIN URL PUB ———\n";
        } elseif ($pubMiss) {
            $system .= "\n\n——— URL PUB INCONNUE ———\n"
                . "Le client a envoyé un lien qui ne figure dans AUCUNE URL PUB enregistrée.\n"
                . "Liens détectés : " . implode(' | ', $userUrls) . "\n"
                . "OBLIGATOIRE : sois vigilante, NE DEVINE PAS l’offre. "
                . "Utilise le texte du message s’il donne déjà le sujet ; sinon invite poliment à préciser "
                . "quelle offre ou quelle publicité a attiré son attention.\n"
                . "——— FIN URL PUB INCONNUE ———\n";
        }
        if ($offers) {
            $system .= "\n\n——— NOS OFFRES ———\n"
                . self::retrieveRelevantOffers($offers, $kbQuery !== '' ? $kbQuery : ($urlHaystack !== '' ? $urlHaystack : $lastUser))
                . "——— FIN OFFRES ———";
        }
        /* Style & habitudes appris depuis l’historique WhatsApp Meta (équivalent « learn from chats »). */
        try {
            if (is_file(__DIR__ . '/PfKeynaMetaLearn.php')) {
                require_once __DIR__ . '/PfKeynaMetaLearn.php';
                if (class_exists('PfKeynaMetaLearn', false)) {
                    $metaLessons = trim(PfKeynaMetaLearn::lessonsBlock($cfg));
                    if ($metaLessons !== '') {
                        $system .= "\n\n" . $metaLessons . "\n";
                    }
                }
            }
        } catch (Throwable $eMetaLearn) {
        }
        $services = self::normalizeServices($d['services'] ?? []);
        if ($services) {
            $system .= "\n\n——— NOS SERVICES DÉTAILLÉS ———\n"
                . self::retrieveRelevantServices($services, $kbQuery !== '' ? $kbQuery : $lastUser)
                . "Quand le client demande un service, utilise uniquement le service dont le titre correspond. "
                . "Ne mélange pas les informations de plusieurs services.\n"
                . "——— FIN SERVICES DÉTAILLÉS ———";
        }
        $files = self::normalizeFiles($d['files'] ?? []);
        if ($files) {
            $system .= "\n\nDocuments joints disponibles :\n";
            foreach ($files as $f) {
                $system .= '- ' . ($f['name'] ?? $f['file'] ?? '') . ' (' . ($f['url'] ?? '') . ")\n";
                $path = self::filesDir($cfg, $agentId) . '/' . ($f['file'] ?? '');
                $ext = strtolower(pathinfo((string) ($f['file'] ?? ''), PATHINFO_EXTENSION));
                if (!$isVoice && $ext === 'txt' && is_file($path) && filesize($path) < 200000) {
                    $txt = trim((string) @file_get_contents($path));
                    if ($txt !== '') {
                        $system .= "Contenu de « " . ($f['name'] ?? '') . " » :\n"
                            . mb_substr($txt, 0, 8000, 'UTF-8') . "\n";
                    }
                }
            }
        }

        /* Le message qui vient d’arriver (texte ou bouton) prime sur un ancien tour de l’historique. */
        $inboundNow = trim((string) ($opts['inbound_raw_text'] ?? ''));
        if ($inboundNow !== '') {
            $tailUser = '';
            for ($ti = count($clean) - 1; $ti >= 0; $ti--) {
                if (($clean[$ti]['role'] ?? '') === 'user') {
                    $tailUser = trim((string) ($clean[$ti]['content'] ?? ''));
                    break;
                }
            }
            if ($tailUser !== $inboundNow) {
                $clean[] = ['role' => 'user', 'content' => $inboundNow];
            }
            $lastUser = $inboundNow;
        }

        /* Lookup dossier : UNIQUEMENT le code du dernier message client (jamais un ancien code de l’historique) */
        $lastUserMsg = '';
        for ($i = count($clean) - 1; $i >= 0; $i--) {
            if (($clean[$i]['role'] ?? '') === 'user') {
                $lastUserMsg = (string) ($clean[$i]['content'] ?? '');
                break;
            }
        }
        $dossierCode = self::extractDossierCode($lastUserMsg);
        if ($dossierCode !== '' && stripos($dossierCode, 'CP-') === 0) {
            $cpOff = self::findOfferByPromoCode($dossierCode, $cfg, $agentId);
            if (is_array($cpOff)) {
                return self::buildPubHitReply([
                    'offer' => $cpOff,
                    'platform' => 'Facebook',
                    'matched_url' => $dossierCode,
                    'title' => self::offerDisplayTitle($cpOff),
                ], $agentId, $channel, $lang !== '' ? $lang : 'fr');
            }
        }
        if ($dossierCode !== '' && stripos($dossierCode, 'CP-') !== 0) {
            $dossierSummary = self::lookupDossierBrief($dossierCode, $cfg, $agentId);
            $system .= "\n\n——— SUIVI DOSSIER ——-\n"
                . self::dossierCatalogPromptBlock() . "\n"
                . "Numéro demandé (message actuel uniquement) : {$dossierCode}\n" . $dossierSummary . "\n"
                . "OBLIGATOIRE : base ta réponse UNIQUEMENT sur ce résumé (ne dis JAMAIS que tu ne peux pas accéder au dossier).\n"
                . "Ne mentionne aucun autre numéro de dossier.\n";

            $direct = self::formatDossierClientReply($dossierCode, $dossierSummary);
            if ($direct === '' && $dossierSummary !== '') {
                $direct = "Voici le résultat pour {$dossierCode} :\n" . $dossierSummary;
            }
            if ($direct !== '') {
                $uiBtns = self::dossierUiButtons($dossierCode);
                if (stripos($dossierCode, 'OE-') === 0 || stripos($dossierCode, 'V-') === 0 || stripos($dossierCode, 'TV-') === 0 || stripos($dossierCode, 'N-') === 0) {
                    if (stripos($dossierCode, 'OE-') === 0) {
                        $photoUrl = self::jobsCandidatePhotoUrl($dossierCode);
                    } elseif (stripos($dossierCode, 'TV-') === 0) {
                        $photoUrl = self::tombolaCandidatePhotoUrl($dossierCode);
                    } elseif (stripos($dossierCode, 'N-') === 0) {
                        $photoUrl = self::nifCandidatePhotoUrl($dossierCode);
                    } else {
                        $photoUrl = self::visaCandidatePhotoUrl($dossierCode);
                    }
                    if ($photoUrl !== '') {
                        array_unshift($uiBtns, [
                            'label' => 'Photo',
                            'url' => $photoUrl,
                            'image' => $photoUrl,
                            'action' => 'show_image',
                        ]);
                    }
                    $seenChk = false;
                    $oneChk = [];
                    foreach ($uiBtns as $ub) {
                        if (!is_array($ub)) {
                            continue;
                        }
                        $lab = strtolower(trim((string) ($ub['label'] ?? '')));
                        $uu = strtolower((string) ($ub['url'] ?? ''));
                        $isChk = ($lab === 'checking' || $lab === 'checkin' || strpos($uu, '/checking') !== false);
                        if ($isChk) {
                            if ($seenChk) {
                                continue;
                            }
                            $seenChk = true;
                            $ub['label'] = 'Checking';
                            $ub['url'] = self::checkingUrl($dossierCode);
                            $ub['action'] = 'link';
                        }
                        $oneChk[] = $ub;
                    }
                    $uiBtns = $oneChk;
                }
                return self::finalizeWebChatPack([
                    'success' => true,
                    'agent_id' => $agentId,
                    'reply' => $direct,
                    'ui' => [
                        'buttons' => $uiBtns,
                        'ask_human' => true,
                        'handoff' => false,
                    ],
                    'dossier' => $dossierCode,
                    'dossier_direct' => true,
                    'channel' => $channel,
                    'language' => $lang,
                ], $channel, $offers, $services);
            }
        } elseif (self::wantsDossierLookup($lastUserMsg) && stripos($dossierCode, 'CP-') !== 0) {
            $ask = self::askForDossierCodeReply($variationSeed);
            return self::finalizeWebChatPack([
                'success' => true,
                'agent_id' => $agentId,
                'reply' => $ask,
                'ui' => [
                    'buttons' => [],
                    'ask_human' => true,
                    'handoff' => false,
                ],
                'dossier_ask' => true,
                'channel' => $channel,
                'language' => $lang,
            ], $channel, $offers, $services);
        }

        $addrFlow = self::tryAddressFlow($lastUserMsg, $channel);
        if (is_array($addrFlow)) {
            $addrFlow['ui'] = self::ensureAddressImageOnUi(
                is_array($addrFlow['ui'] ?? null) ? $addrFlow['ui'] : [],
                $lastUserMsg,
                (string) ($addrFlow['reply'] ?? '')
            );
            $addrFlow['agent_id'] = $agentId;
            $addrFlow['success'] = true;
            $addrFlow['language'] = $lang;
            $addrFlow['channel'] = $channel;
            return self::rememberClientTurn(
                $opts,
                $clean,
                self::finalizeWebChatPack($addrFlow, $channel, $offers, $services),
                $cfg
            );
        }

        $isMediaTurn = class_exists('PfKeynaMultimodal', false)
            ? PfKeynaMultimodal::looksLikeMediaMessage($lastUserMsg)
            : (bool) preg_match('/analyse interne|\[image reçue\]|\[document reçu\]|\[vidéo reçue\]/iu', $lastUserMsg);
        if (!$isMediaTurn && !self::isWebChatChannel($channel)) {
            $svcFlow = self::tryServicesFlow($lastUserMsg, $offers, $clean, $channel);
            if (is_array($svcFlow)) {
                $svcFlow['agent_id'] = $agentId;
                $svcFlow['success'] = true;
                $svcFlow['language'] = $lang;
                $svcFlow['channel'] = $channel;
                return self::rememberClientTurn($opts, $clean, $svcFlow, $cfg);
            }

            $destFlow = self::tryDestinationFlow(
                $lastUserMsg,
                self::normalizeOffersForAdmin($d['offers'] ?? []) ?: $offers,
                $clean,
                $channel
            );
            if (is_array($destFlow)) {
                $destFlow['agent_id'] = $agentId;
                $destFlow['success'] = true;
                $destFlow['language'] = $lang;
                $destFlow['channel'] = $channel;
                return self::rememberClientTurn($opts, $clean, $destFlow, $cfg);
            }
        }

        if (!$isVoice) {
            $selectedPages = self::selectOfficialPagesForMessages($clean);
            $pagesCtx = self::buildPagesContext($selectedPages, $cfg, 8, 22000, $lastUserMsg);
            if ($pagesCtx !== '') {
                $system .= "\n\n" . $pagesCtx;
            }
            $focus = self::buildFocusedSearchContext($lastUserMsg, $kb, $offers, $services);
            if ($focus !== '') {
                $system .= $focus;
            }
        }

        $provider = strtolower(trim((string) ($cred['provider'] ?? ($d['provider'] ?? 'openai'))));
        $model = trim((string) ($cred['chat_model'] ?? ($d['chat_model'] ?? 'gpt-4o-mini'))) ?: 'gpt-4o-mini';
        $temp = (float) ($cred['temperature'] ?? ($d['temperature'] ?? 0.4));
        $maxTokens = (int) ($cred['max_tokens'] ?? ($d['max_tokens'] ?? 1200));
        if ($isMessaging) {
            /* Plus de diversité entre clients WhatsApp / Messenger (anti-spam) */
            if ($temp < 0.92) {
                $temp = 0.95;
            }
        } elseif ($temp < 0.7) {
            $temp = 0.78;
        }
        if ($temp > 1.15) {
            $temp = 1.15;
        }
        if ($maxTokens < 64) {
            $maxTokens = 64;
        }
        if ($maxTokens > 4000) {
            $maxTokens = 4000;
        }
        if ($isVoice) {
            if ($maxTokens > 120) {
                $maxTokens = 120;
            }
        }

        try {
            if ($provider === 'anthropic') {
                $reply = self::callAnthropic($apiKey, $model, $system, $clean, $temp, $maxTokens);
            } else {
                $base = trim((string) ($cred['base_url'] ?? ($d['base_url'] ?? '')));
                if ($base === '') {
                    if ($provider === 'groq') {
                        $base = 'https://api.groq.com/openai/v1';
                    } else {
                        $base = 'https://api.openai.com/v1';
                    }
                } elseif (!preg_match('#^https?://#i', $base)) {
                    $base = 'https://' . ltrim($base, '/');
                }
                $org = trim((string) ($cred['org_id'] ?? ($d['org_id'] ?? '')));
                if ($org === '' || $org === 'org-...' || !preg_match('/^org-[a-zA-Z0-9]{8,}$/', $org)) {
                    $org = '';
                }
                $mediaPath = trim((string) ($opts['media_path'] ?? ''));
                if ($mediaPath !== '' && is_file($mediaPath)) {
                    if (!class_exists('PfKeynaMultimodal', false) && is_file(__DIR__ . '/PfKeynaMultimodal.php')) {
                        require_once __DIR__ . '/PfKeynaMultimodal.php';
                    }
                    if (class_exists('PfKeynaMultimodal', false)) {
                        $dataUrl = PfKeynaMultimodal::toJpegDataUrl($mediaPath);
                        if ($dataUrl !== '') {
                            for ($mi = count($clean) - 1; $mi >= 0; $mi--) {
                                if (($clean[$mi]['role'] ?? '') !== 'user') {
                                    continue;
                                }
                                $txt = (string) ($clean[$mi]['content'] ?? '');
                                $clean[$mi]['content'] = array(
                                    array('type' => 'text', 'text' => $txt !== '' ? $txt : 'Le client a envoyé une image. Analyse-la.'),
                                    array('type' => 'image_url', 'image_url' => array('url' => $dataUrl)),
                                );
                                break;
                            }
                            $system .= "\n\n——— MÉDIA CLIENT ——-\nUne image est jointe au dernier message. Lis-la (OCR + description) et réponds dessus AVANT de collecter l’identité.\n";
                        }
                    }
                }
                try {
                    $reply = self::callOpenAiCompatible($apiKey, $base, $model, $system, $clean, $temp, $maxTokens, $org);
                } catch (Throwable $eOrg) {
                    if ($org === '') {
                        throw $eOrg;
                    }
                    $reply = self::callOpenAiCompatible($apiKey, $base, $model, $system, $clean, $temp, $maxTokens, '');
                }
            }
        } catch (Throwable $e) {
            $errMsg = $e->getMessage();
            /* Sans crédits OpenAI : site + Unipile → même message (appel / fixe), pas le secours KB */
            if (self::isOpenAiCreditExhausted($errMsg)
                && !in_array($channel, ['voice_call', 'voice', 'call'], true)
            ) {
                $seed = $variationSeed . '|' . $lastUserMsg . '|' . $channel;
                foreach ($clean as $hm) {
                    if (is_array($hm)) {
                        $seed .= '|' . (string) ($hm['role'] ?? '') . ':' . (string) ($hm['content'] ?? '');
                    }
                }
                $out = self::siteNoCreditsAssistReply($lang, $seed, $channel);
                $out['agent_id'] = $agentId;
                $out['message'] = 'openai_no_credits: ' . $errMsg;
                $out['channel'] = $channel;
                $out['language'] = $lang;
                return $out;
            }
            return [
                'success' => false,
                'agent_id' => $agentId,
                'message' => $errMsg,
                'reply' => $fallback,
                'ui' => ['buttons' => []],
            ];
        }

        $parsed = self::parseUiPayload((string) $reply);
        $replyText = self::stripOfferImageArtifacts(trim((string) ($parsed['text'])));
        /* Identité client [[IDENTITY:{…}]] */
        $identityEvent = null;
        if (is_file(__DIR__ . '/PfKeynaIdentity.php')) {
            require_once __DIR__ . '/PfKeynaIdentity.php';
            if (class_exists('PfKeynaIdentity', false)) {
                $idParsed = PfKeynaIdentity::parseIdentityMarker($replyText);
                $replyText = trim((string) ($idParsed['text'] ?? $replyText));
                if (!empty($idParsed['identity']) && is_array($idParsed['identity'])) {
                    $identityEvent = $idParsed['identity'];
                }
            }
        }
        /* Meta WhatsApp [[WA:{...}]] — conserver les flags, retirer du texte client */
        $waVoice = false;
        $waCall = false;
        if (preg_match('/\[\[WA:(\{.*?\})\]\]\s*$/su', $replyText, $waM)) {
            $waDec = json_decode($waM[1], true);
            $replyText = trim(preg_replace('/\[\[WA:\{.*?\}\]\]\s*$/su', '', $replyText) ?? $replyText);
            if (is_array($waDec)) {
                $waVoice = !empty($waDec['voice']) || !empty($waDec['audio']) || !empty($waDec['voice_note']);
                $waCall = !empty($waDec['call_link']) || !empty($waDec['call']) || !empty($waDec['assistance_call']);
            }
        }
        $replyText = self::stripClientMarkup($replyText);
        if ($replyText === '') {
            return ['success' => false, 'agent_id' => $agentId, 'message' => 'Réponse vide.', 'reply' => $fallback, 'ui' => ['buttons' => []]];
        }
        if ($channel === 'voice_call' || $channel === 'voice' || $channel === 'call') {
            $replyText = self::stripEmojisForVoice($replyText);
            $replyText = self::stripMarkdownForVoice($replyText);
        }
        $histBlob = '';
        foreach (array_slice($clean, -12) as $m) {
            if (is_array($m)) {
                $histBlob .= ' ' . (string) ($m['content'] ?? '');
            }
        }
        if ($channel !== 'voice_call' && $channel !== 'voice' && $channel !== 'call') {
            $replyText = self::ensureChatParagraphs($replyText);
        }
        if ($isWhatsApp && !$waVoice && is_file(__DIR__ . '/PfUnipile.php')) {
            require_once __DIR__ . '/PfUnipile.php';
            if (class_exists('PfUnipile', false) && method_exists('PfUnipile', 'replyHasTwoParagraphs')
                && PfUnipile::replyHasTwoParagraphs($replyText)) {
                $waVoice = true;
            }
        }
        $parsed['ui'] = self::enrichUiWithOfferImages($parsed['ui'], $replyText, $offers, $lastUserMsg, $histBlob, $services);
        $parsed['ui'] = self::enrichUiWithOfferFlow($parsed['ui'], $replyText, $offers, $lastUserMsg);
        $parsed['ui'] = self::normalizeShowImageButtons($parsed['ui']);
        if ($isWhatsApp || $isMessaging) {
            $parsed['ui'] = self::filterShowImageUnlessRequested($parsed['ui'], $lastUserMsg, $replyText, $offers, $services);
        }
        $replyText = self::ensureAddressHoursInReply($replyText, $lastUserMsg);
        $parsed['reply'] = $replyText;
        $parsed['ui'] = self::ensureAddressImageOnUi($parsed['ui'], $lastUserMsg, $replyText);
        $parsed['ui'] = self::sanitizeUiButtons($parsed['ui'], $offers, $services);
        if ($waVoice && ($isWhatsApp || $isMessaging)) {
            $parsed['ui']['wa_voice'] = true;
        } elseif (self::isWebChatChannel($channel)) {
            $parsed['ui']['wa_voice'] = false;
        }
        if ($waCall) {
            $parsed['ui']['wa_call_link'] = true;
        }
        $allowXfer = self::onOff($d['allow_call_transfer'] ?? '1') === '1';
        if (!$allowXfer && ($channel === 'voice_call' || $channel === 'voice' || $channel === 'call')) {
            $parsed['ui']['ask_human'] = false;
            $parsed['ui']['handoff'] = false;
            $keep = [];
            foreach ((array) ($parsed['ui']['buttons'] ?? []) as $b) {
                $act = (string) ($b['action'] ?? '');
                if ($act === 'handoff_yes' || $act === 'handoff_no') {
                    continue;
                }
                $keep[] = $b;
            }
            $parsed['ui']['buttons'] = $keep;
        }

        $handoffEvent = null;
        $farewellFlag = false;
        $formEvent = null;
        $profile = is_array($opts['profile'] ?? null) ? $opts['profile'] : [];
        $chatKey = trim((string) ($opts['chat_id'] ?? $opts['visitor_id'] ?? ''));
        $phoneKey = trim((string) ($profile['telephone'] ?? ''));
        if (is_file(__DIR__ . '/PfKeynaForms.php')) {
            require_once __DIR__ . '/PfKeynaForms.php';
            if (class_exists('PfKeynaForms', false)) {
                $fm = PfKeynaForms::parseMarkers($replyText);
                $replyText = $fm['text'];
                $uiAction = strtolower(trim((string) ($opts['ui_action'] ?? $opts['action'] ?? '')));
                $formEvent = PfKeynaForms::resolveFormEvent(
                    is_array($fm['form']) ? $fm['form'] : null,
                    $lastUser,
                    $uiAction,
                    $chatKey,
                    $phoneKey,
                    $cfg
                );
                $parsed['ui'] = PfKeynaForms::ensureRecapButtons($parsed['ui'], $replyText);
            }
        }
        if (is_file(__DIR__ . '/PfKeynaHandoff.php')) {
            require_once __DIR__ . '/PfKeynaHandoff.php';
            if (class_exists('PfKeynaHandoff', false)) {
                $mk = PfKeynaHandoff::parseMarkers($replyText);
                $replyText = $mk['text'];
                $farewellFlag = !empty($mk['farewell']);
                if (is_array($mk['handoff'])) {
                    $lastUserForHo = $lastUser;
                    $handoffEvent = PfKeynaHandoff::normalizeHandoffEvent(
                        $mk['handoff'],
                        $profile,
                        $channel,
                        $lastUserForHo
                    );
                    $knownPhone = trim((string) ($profile['telephone'] ?? ''));
                    if (!is_array($handoffEvent) || !PfKeynaHandoff::handoffReady($handoffEvent, $channel, $knownPhone)) {
                        $handoffEvent = null;
                    }
                }
                if ($farewellFlag && self::isUnipileMessagingChannel($channel)) {
                    $hasChannel = stripos($replyText, 'whatsapp.com/channel/') !== false
                        || stripos($replyText, 'Canal WhatsApp') !== false;
                    if (!$hasChannel) {
                        $seedFw = $variationSeed . '|fw';
                        $extra = PfKeynaHandoff::buildFarewellMessage(
                            trim((string) (($profile['nom'] ?? '') ?: '')),
                            $seedFw,
                            $cfg
                        );
                        $replyText = trim($replyText) !== ''
                            ? (rtrim($replyText) . "\n\n" . $extra)
                            : $extra;
                    }
                }
            }
        }

        /* Appliquer événement formulaire (submit/draft/cancel/update) */
        $formResult = null;
        $formBusy = false;
        if (is_array($formEvent) && is_file(__DIR__ . '/PfKeynaForms.php')) {
            require_once __DIR__ . '/PfKeynaForms.php';
            if (class_exists('PfKeynaForms', false)) {
                $formResult = PfKeynaForms::applyEvent($formEvent, [
                    'nom' => (string) ($profile['nom'] ?? ''),
                    'telephone' => (string) ($profile['telephone'] ?? ''),
                    'email' => (string) ($profile['email'] ?? ''),
                    'chat_id' => $chatKey,
                    'channel' => $channel,
                ], $cfg);
                $formBusy = !empty($formResult['form_busy']);
                if (($formResult['op'] ?? '') === 'draft' && !empty($formResult['ok'])) {
                    $ack = PfKeynaForms::decisionAckMessage(
                        'draft',
                        (string) ($formEvent['form'] ?? ''),
                        (string) ($formResult['draft_id'] ?? '')
                    );
                    if (stripos($replyText, 'brouillon') === false && $ack !== '') {
                        $replyText = trim($replyText) !== '' ? (rtrim($replyText) . "\n\n" . $ack) : $ack;
                    } elseif (!empty($formResult['draft_id']) && stripos($replyText, (string) $formResult['draft_id']) === false) {
                        $replyText = rtrim($replyText) . "\n(Réf. brouillon : " . $formResult['draft_id'] . ')';
                    }
                }
                if (($formResult['op'] ?? '') === 'submit' && !empty($formResult['ok'])
                    && stripos($replyText, 'envoyé') === false) {
                    $replyText = PfKeynaForms::decisionAckMessage('submit');
                }
                if (($formResult['op'] ?? '') === 'cancel' && stripos($replyText, 'annul') === false) {
                    $replyText = PfKeynaForms::decisionAckMessage('cancel');
                }
            }
        }

        $out = [
            'success' => true,
            'agent_id' => $agentId,
            'reply' => $replyText,
            'ui' => $parsed['ui'],
            'language' => $lang,
            'channel' => $channel,
            'allow_call_transfer' => $allowXfer,
            'handoff_event' => $handoffEvent,
            'farewell' => $farewellFlag,
            'form_event' => $formEvent,
            'form_result' => $formResult,
            'form_busy' => $formBusy,
            'identity_event' => $identityEvent,
        ];
        return self::rememberClientTurn(
            $opts,
            $clean,
            self::finalizeWebChatPack($out, $channel, $offers, $services),
            $cfg
        );
    }

    /**
     * Fusionne l’historique persisté du client avant l’appel OpenAI.
     *
     * @param list<array{role:string,content:string}> $clean
     * @param array<string,mixed> $opts
     * @return list<array{role:string,content:string}>
     */
    private static function hydrateClientHistory(array $clean, array $opts, int $turns, $cfg = null): array
    {
        if (!empty($opts['admin_consult'])) {
            return $clean;
        }
        if (!is_file(__DIR__ . '/PfChatHistory.php')) {
            return $clean;
        }
        require_once __DIR__ . '/PfChatHistory.php';
        if (!class_exists('PfChatHistory', false)) {
            return $clean;
        }
        try {
            $clientId = PfChatHistory::clientIdFromOpts($opts);
            if ($clientId === '') {
                return $clean;
            }
            /* WhatsApp envoie déjà l’historique Unipile : ne pas le dupliquer. */
            if (count($clean) >= 6) {
                return $clean;
            }
            $limit = max(10, min(20, $turns > 0 ? $turns : 20));
            $stored = PfChatHistory::recentMessages($clientId, $limit, $cfg);
            if ($stored === []) {
                return $clean;
            }
            return PfChatHistory::mergeTurns($stored, $clean, $turns);
        } catch (Throwable $e) {
            return $clean;
        }
    }

    /**
     * @param array<string,mixed> $opts
     * @param list<array{role?:string,content?:string}> $clean
     * @param array<string,mixed> $pack
     * @return array<string,mixed>
     */
    private static function rememberClientTurn(array $opts, array $clean, array $pack, $cfg = null): array
    {
        if (!is_file(__DIR__ . '/PfChatHistory.php')) {
            return $pack;
        }
        require_once __DIR__ . '/PfChatHistory.php';
        if (class_exists('PfChatHistory', false)) {
            try {
                PfChatHistory::recordTurn($opts, $clean, $pack, $cfg);
            } catch (Throwable $e) {
            }
        }
        return $pack;
    }

    public static function isWebChatChannel(string $channel): bool
    {
        $c = strtolower(trim($channel));
        return !in_array($c, ['whatsapp', 'wa', 'messenger', 'instagram', 'telegram', 'unipile', 'voice_call', 'voice', 'call'], true);
    }

    /**
     * Widget site : pas d’audio, boutons avec URL web, images d’offres conservées.
     * @param array<string,mixed> $pack
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     * @return array<string,mixed>
     */
    public static function finalizeWebChatPack(array $pack, string $channel, array $offers = [], array $services = []): array
    {
        if (!self::isWebChatChannel($channel)) {
            return $pack;
        }
        $ui = is_array($pack['ui'] ?? null) ? $pack['ui'] : [];
        $pack['ui'] = self::adaptUiForWebChat($ui, $offers, $services);
        return $pack;
    }

    /**
     * @param array<string,mixed> $ui
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     * @return array<string,mixed>
     */
    public static function adaptUiForWebChat(array $ui, array $offers = [], array $services = []): array
    {
        unset($ui['wa_voice'], $ui['wa_call_link']);
        $ui['wa_voice'] = false;
        if (!isset($ui['buttons']) || !is_array($ui['buttons'])) {
            $ui['buttons'] = [];
        }
        $cards = is_array($ui['carousel']['cards'] ?? null) ? $ui['carousel']['cards'] : [];
        unset($ui['carousel']);
        $nImg = 0;
        foreach ($cards as $card) {
            if (!is_array($card)) {
                continue;
            }
            $img = trim((string) ($card['image'] ?? $card['image_url'] ?? ''));
            $title = trim((string) ($card['title'] ?? ''));
            $id = preg_replace('/^interest_/i', '', trim((string) ($card['id'] ?? $card['payload'] ?? ''))) ?? '';
            $link = 'https://paisiblefly.com/nos-destinations';
            foreach ($offers as $off) {
                if (!is_array($off)) {
                    continue;
                }
                $oid = trim((string) ($off['id'] ?? ''));
                if ($oid !== '' && ($oid === $id || strcasecmp($oid, $id) === 0)) {
                    $bu = trim((string) ($off['button_url'] ?? ''));
                    if ($bu !== '') {
                        $link = $bu;
                    }
                    $oi = trim((string) ($off['image_url'] ?? $off['promo_image_url'] ?? ''));
                    if ($oi !== '') {
                        $img = $oi;
                    }
                    break;
                }
            }
            if ($img !== '' && $nImg < 8) {
                $ui['buttons'][] = [
                    'label' => $title !== '' ? $title : 'Photo',
                    'url' => $img,
                    'image' => $img,
                    'action' => 'show_image',
                ];
                $nImg++;
            }
            if ($title !== '') {
                $lab = function_exists('mb_substr') ? mb_substr($title, 0, 42, 'UTF-8') : substr($title, 0, 42);
                $ui['buttons'][] = ['label' => $lab, 'url' => $link, 'action' => 'link'];
            }
        }
        $actionUrl = [
            'cat_site' => 'https://paisiblefly.com/nos-destinations',
            'dest_fam_site' => 'https://paisiblefly.com/nos-destinations',
            'cat_special' => 'https://paisiblefly.com/nos-destinations',
            'cat_limited' => 'https://paisiblefly.com/nos-destinations',
            'form_rdv' => 'https://paisiblefly.com/rendez-vous',
            'form_voyage' => 'https://paisiblefly.com/reservez-voyage',
            'form_bourse' => 'https://paisiblefly.com/formulaire-bourse.php',
            'channel_call' => 'https://paisiblefly.com/assistance-call',
            'svc_passeport' => 'https://paisiblefly.com/passeport',
            'svc_visa' => 'https://paisiblefly.com/nos-destinations',
            'svc_immigration' => 'https://paisiblefly.com/immigration',
            'svc_resa' => 'https://paisiblefly.com/reservez-voyage',
            'svc_fret' => 'https://paisiblefly.com/nos-service',
        ];
        $out = [];
        $seen = [];
        foreach ($ui['buttons'] as $b) {
            if (!is_array($b)) {
                continue;
            }
            $act = strtolower(trim((string) ($b['action'] ?? 'link')));
            if (isset($actionUrl[$act]) && trim((string) ($b['url'] ?? '')) === '') {
                $b['url'] = $actionUrl[$act];
                $b['action'] = 'link';
                $act = 'link';
            }
            if (strpos($act, 'interest_') === 0 || strpos($act, 'dest_') === 0) {
                $b['url'] = trim((string) ($b['url'] ?? '')) !== '' ? $b['url'] : 'https://paisiblefly.com/nos-destinations';
                $b['action'] = 'link';
                $act = 'link';
            }
            $url = trim((string) ($b['url'] ?? $b['image'] ?? ''));
            if ($act === 'show_image') {
                if ($url === '') {
                    continue;
                }
                $b['url'] = $url;
                $b['image'] = $url;
            } elseif ($url === '' || !preg_match('#^https?://#i', $url)) {
                continue;
            }
            $key = $act . '|' . strtolower($url);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $b;
        }
        $ui['buttons'] = $out;
        return $ui;
    }

    /** URL absolue pour les images d’offre (chat + e-mail). */
    public static function absolutizeMediaUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        if (strpos($url, '//') === 0) {
            return 'https:' . $url;
        }
        if (strpos($url, '/') === 0) {
            return 'https://paisiblefly.com' . $url;
        }
        if (stripos($url, 'api/agent-kb-file.php') === 0) {
            return 'https://paisiblefly.com/' . ltrim($url, '/');
        }
        return $url;
    }

    /** Retire markdown / chemins d’image collés par erreur dans le texte. */
    public static function stripOfferImageArtifacts(string $text): string
    {
        $t = $text;
        $t = preg_replace('/!\[[^\]]*\]\([^)]+\)/', '', $t) ?? $t;
        $t = preg_replace('#https?://[^\s<>"\']*agent-kb-file\.php[^\s<>"\']*#i', '', $t) ?? $t;
        $t = preg_replace('#/?api/agent-kb-file\.php[^\s<>"\']*#i', '', $t) ?? $t;
        $t = preg_replace('/\s(?:class|data-pf-url|href|target|rel)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $t) ?? $t;
        $t = preg_replace('/<\/?a\b[^>]*>/i', '', $t) ?? $t;
        $t = preg_replace('/[ \t]+\n/', "\n", $t) ?? $t;
        $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? $t;
        return trim($t);
    }

    /**
     * @param array<string,mixed> $ui
     * @return array<string,mixed>
     */
    public static function normalizeShowImageButtons(array $ui): array
    {
        if (!isset($ui['buttons']) || !is_array($ui['buttons'])) {
            return $ui;
        }
        foreach ($ui['buttons'] as &$b) {
            if (!is_array($b)) {
                continue;
            }
            if (($b['action'] ?? '') !== 'show_image') {
                continue;
            }
            $src = trim((string) ($b['url'] ?? $b['image'] ?? ''));
            $src = self::absolutizeMediaUrl($src);
            $b['url'] = $src;
            $b['image'] = $src;
        }
        unset($b);
        return $ui;
    }

    public static function normalizePublicUrl(string $url): string
    {
        $url = self::absolutizeMediaUrl($url);
        $url = preg_replace('#^https://www\.#i', 'https://', $url) ?? $url;
        return rtrim($url, '/');
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     * @return list<string>
     */
    public static function allowedButtonUrls(array $offers, array $services = []): array
    {
        $out = [];
        foreach (self::officialPages() as $p) {
            $u = self::normalizePublicUrl((string) ($p['url'] ?? ''));
            if ($u !== '') {
                $out[$u] = true;
                $out[preg_replace('/\.php$/i', '', $u) ?? $u] = true;
            }
        }
        foreach ($offers as $off) {
            foreach (['button_url', 'image_url', 'promo_image_url'] as $k) {
                $u = self::normalizePublicUrl((string) ($off[$k] ?? ''));
                if ($u !== '') {
                    $out[$u] = true;
                }
            }
        }
        foreach ($services as $s) {
            $u = self::normalizePublicUrl((string) ($s['image_url'] ?? ''));
            if ($u !== '') {
                $out[$u] = true;
            }
        }
        $out[self::normalizePublicUrl('https://paisiblefly.com/assistance')] = true;
        $out[self::normalizePublicUrl('https://paisiblefly.com/assistance-call')] = true;
        $out[self::normalizePublicUrl(self::agencyAddressImageUrl())] = true;
        return array_keys($out);
    }

    /**
     * Ne garde que les boutons officiels / base de connaissance, sans doublon.
     * @param array<string,mixed> $ui
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     * @return array<string,mixed>
     */
    public static function sanitizeUiButtons(array $ui, array $offers, array $services = []): array
    {
        if (!isset($ui['buttons']) || !is_array($ui['buttons'])) {
            return $ui;
        }
        $allowed = [];
        foreach (self::allowedButtonUrls($offers, $services) as $u) {
            $allowed[strtolower($u)] = true;
        }
        $internal = [
            'offer_pick' => true, 'handoff_yes' => true, 'handoff_no' => true,
            'channel_wa' => true, 'channel_call' => true, 'channel_email' => true,
            'assist_write' => true, 'assist_call' => true,
            'urgent_yes' => true, 'urgent_no' => true,
            'form_rdv' => true, 'form_annulation' => true, 'form_report' => true,
            'form_voyage' => true, 'form_bourse' => true,
            'form_yes' => true, 'form_no' => true, 'form_draft' => true,
            'leave_msg_yes' => true, 'leave_msg_no' => true,
            'dest_fam_limited' => true, 'dest_fam_sure' => true, 'dest_fam_site' => true,
            'cat_site' => true, 'cat_special' => true, 'cat_limited' => true,
            'dest_interest' => true,
            'dest_list_yes' => true, 'dest_list_no' => true, 'dest_country' => true,
            'svc_menu' => true, 'svc_passeport' => true, 'svc_visa' => true,
            'svc_immigration' => true, 'svc_resa' => true, 'svc_fret' => true,
            'svc_more1' => true, 'svc_more2' => true, 'svc_jeu' => true, 'svc_boutique' => true,
            'svc_pp_basic' => true, 'svc_pp_standard' => true, 'svc_pp_premium' => true,
            'svc_pp_credit' => true, 'svc_pp_more' => true, 'svc_pp_diff' => true,
            'svc_go_basic' => true, 'svc_go_std' => true, 'svc_go_prem' => true, 'svc_go_cred' => true,
            'svc_go_nif' => true, 'svc_go_find' => true,
            'svc_imm_dv' => true, 'svc_imm_express' => true,
            'svc_resa_hotel' => true, 'svc_resa_avion' => true,
        ];
        $seen = [];
        $clean = [];
        foreach ($ui['buttons'] as $b) {
            if (!is_array($b)) {
                continue;
            }
            $action = strtolower(trim((string) ($b['action'] ?? 'link')));
            $url = self::normalizePublicUrl((string) ($b['url'] ?? $b['image'] ?? ''));
            $code = strtoupper(trim((string) ($b['code'] ?? '')));
            $label = trim((string) ($b['label'] ?? ''));
            if ($label === '' && $action !== 'show_image') {
                continue;
            }
            if (isset($internal[$action])) {
                $key = $action . '|' . $code . '|' . mb_strtolower($label, 'UTF-8');
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $clean[] = $b;
                continue;
            }
            if ($url === '') {
                continue;
            }
            $uKey = strtolower($url);
            $uKeyNoPhp = strtolower(preg_replace('/\.php$/i', '', $url) ?? $url);
            $ok = isset($allowed[$uKey]) || isset($allowed[$uKeyNoPhp]);
            if (!$ok && preg_match('#^https://paisiblefly\.com/#i', $url)) {
                foreach (array_keys($allowed) as $a) {
                    if ($a !== '' && (strpos($uKey, $a) === 0 || strpos($a, $uKey) === 0)) {
                        $ok = true;
                        break;
                    }
                }
            }
            if (!$ok) {
                continue;
            }
            $key = $action . '|' . $uKey;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $b['url'] = $url;
            if ($action === 'show_image') {
                $b['image'] = $url;
            }
            $clean[] = $b;
        }
        $ui['buttons'] = $clean;
        return $ui;
    }

    public static function userWantsOfferImage(string $userText): bool
    {
        return (bool) preg_match(
            '/\b(affiche|image|photo|poster|envoyer?\s+(moi\s+)?(son|l[\'’])?\s*(affiche|image|photo)|montre[rz]?\s+(moi\s+)?(l[\'’])?(affiche|image|photo)|voir\s+(l[\'’])?(affiche|image|photo))\b/ui',
            $userText
        );
    }

    /**
     * Le client parle d’une offre précise (pas une question générale).
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     */
    public static function userAskedSpecificOffer(string $userText, array $offers = [], array $services = []): bool
    {
        $u = trim($userText);
        if ($u === '') {
            return false;
        }
        if (preg_match(
            '/offer_pick|\[DEST:country:|je\s+m[\'’]?int[eé]resse\s+[àa]\s+l[\'’]?offre'
            . '|d[eé]tail(?:s)?\s+(?:de\s+)?(?:cette\s+)?offre|cette\s+offre|code\s*(?:promo)?\s*CP-/ui',
            $u
        )) {
            return true;
        }
        if (preg_match('/\b(?:CP|DV)-\d{3}-\d{3}\b/ui', $u)) {
            return true;
        }
        $stop = [
            'visa', 'passeport', 'passeports', 'bourse', 'voyage', 'voyages', 'offre', 'offres',
            'service', 'services', 'agence', 'info', 'infos', 'information', 'demande',
            'rendez-vous', 'nif', 'assistance', 'keyna',
        ];
        foreach ($offers as $off) {
            if (!is_array($off)) {
                continue;
            }
            $code = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
            if ($code !== '' && stripos($u, $code) !== false) {
                return true;
            }
            $title = trim((string) ($off['title'] ?? $off['label'] ?? ''));
            if (mb_strlen($title, 'UTF-8') >= 8 && mb_stripos($u, $title, 0, 'UTF-8') !== false) {
                return true;
            }
            foreach ((array) ($off['keywords'] ?? []) as $kw) {
                $kw = trim((string) $kw);
                if (mb_strlen($kw, 'UTF-8') < 5) {
                    continue;
                }
                if (in_array(mb_strtolower($kw, 'UTF-8'), $stop, true)) {
                    continue;
                }
                if (mb_stripos($u, $kw, 0, 'UTF-8') !== false) {
                    return true;
                }
            }
        }
        foreach ($services as $s) {
            $label = trim((string) ($s['label'] ?? ''));
            if ($label === '' || mb_strlen($label, 'UTF-8') < 8) {
                continue;
            }
            if (in_array(mb_strtolower($label, 'UTF-8'), $stop, true)) {
                continue;
            }
            if (mb_stripos($u, $label, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    }

    public static function ensureChatParagraphs(string $text): string
    {
        $t = self::stripClientMarkup($text);
        $t = preg_replace('/[ \t]+\n/u', "\n", $t) ?? $t;
        $t = preg_replace('/\n{3,}/u', "\n\n", $t) ?? $t;
        $t = preg_replace('/(?<!\n)\s*(\d+)\.\s+(?=\p{Lu})/u', "\n\n$1. ", $t) ?? $t;
        $t = preg_replace('/(?<!\n)\s*[-•]\s+/u', "\n- ", $t) ?? $t;
        $t = trim(preg_replace("/\n{3,}/u", "\n\n", $t) ?? $t);
        if ($t === '' || preg_match("/\n\s*\n/u", $t)) {
            return $t;
        }
        $parts = preg_split('/(?<=[.!?])\s+(?=\p{Lu})/u', $t, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts) || count($parts) < 2) {
            return $t;
        }
        $paras = [];
        $buf = '';
        $n = 0;
        foreach ($parts as $s) {
            $s = trim((string) $s);
            if ($s === '') {
                continue;
            }
            $buf = $buf === '' ? $s : ($buf . ' ' . $s);
            $n++;
            if ($n >= 2) {
                $paras[] = $buf;
                $buf = '';
                $n = 0;
            }
        }
        if ($buf !== '') {
            $paras[] = $buf;
        }
        return implode("\n\n", $paras);
    }

    public static function stripClientMarkup(string $text): string
    {
        $t = $text;
        $t = preg_replace('/\[\[\/?EMPH(?:CODE)?\]\]/i', '', $t) ?? $t;
        $t = preg_replace('/```[\s\S]*?```/', '', $t) ?? $t;
        $t = preg_replace('/`([^`]+)`/', '$1', $t) ?? $t;
        $t = preg_replace('/<\/?[a-zA-Z][^>]*>/', '', $t) ?? $t;
        $t = preg_replace('/\*\*([^*]+)\*\*/', '$1', $t) ?? $t;
        $t = preg_replace('/[^\S\n]{2,}/u', ' ', $t) ?? $t;
        return trim($t);
    }

    /** Clic / texte « Autres offres » ou « Nos Destinations » (catalogue cartes). */
    public static function isOfferCatalogNav(string $userText): bool
    {
        $t = trim($userText);
        if ($t === '') {
            return false;
        }
        if (preg_match('/\[WA_BTN:(cat_special|cat_site)\]/i', $t)) {
            return true;
        }
        if (preg_match('/^(cat_special|cat_site)$/i', $t)) {
            return true;
        }
        if (preg_match('/autres?\s+offres?/ui', $t)) {
            return true;
        }
        if (preg_match('/nos\s+destinations/ui', $t)) {
            return true;
        }
        return false;
    }

    /** Clic « Ça m’intéresse » (payload interest_{id} de la carte). */
    public static function isOfferInterestClick(string $userText): bool
    {
        $t = trim($userText);
        if ($t === '') {
            return false;
        }
        if (preg_match('/\[WA_BTN:interest_[a-z0-9_\-]+\]/i', $t)) {
            return true;
        }
        if (preg_match('/^interest_[a-z0-9_\-]+$/i', $t)) {
            return true;
        }
        if (preg_match('/[çc]a\s+m[\'’"«»]?\s*int[eé]resse/ui', $t)) {
            return true;
        }
        return false;
    }

    public static function userAsksAboutOffers(string $userText): bool
    {
        return (bool) preg_match(
            '/\b(offre|offres|promo|promotion|code\s*promo|r[eé]duction|payer\s+apr[eè]s\s+visa|'
            . 'voyage|voyages|destination|destinations|pays)\b/ui',
            $userText
        );
    }

    public static function userAsksDestinationMenu(string $userText): bool
    {
        $t = trim($userText);
        if ($t === '') {
            return false;
        }
        if (preg_match('/\[DEST:(family|list|country):/i', $t)) {
            return false;
        }
        if (self::isOfferInterestClick($t)) {
            return false;
        }
        return (bool) preg_match(
            '/\b(nos\s+destinations|vos\s+destinations|quelles?\s+(sont\s+)?(vos|les)\s+(offres|destinations)'
            . '|offres?\s+(de\s+voyage|sp[eé]ciales?|en\s+cours)|liste\s+des\s+(pays|destinations|offres)'
            . '|destinations?\s+(propos[eé]es|disponibles)|vous\s+proposez\s+(quelles?\s+)?destinations'
            . '|types?\s+d[\'’]?offres?|montre[rz]?\s+(moi\s+)?(les\s+)?pays|quels?\s+pays'
            . '|pays\s+(disponibles|propos[eé]s))\b/ui',
            $t
        ) || (bool) preg_match('/\bdestinations?\b/ui', $t);
    }

    /** @return list<string> */
    public static function siteDestinationCountries(): array
    {
        $lib = __DIR__ . '/PfKeynaDestinations.php';
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('PfKeynaDestinations', false)) {
                $list = PfKeynaDestinations::countryNames();
                if ($list !== []) {
                    return $list;
                }
            }
        }
        static $cached = null;
        if (is_array($cached)) {
            return $cached;
        }
        $cached = [];
        $path = dirname(__DIR__) . '/generated/agent-site-pages/nos-destinations.manual.json';
        if (!is_file($path)) {
            return $cached;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        $text = is_array($raw) ? (string) ($raw['text'] ?? '') : '';
        if ($text === '') {
            return $cached;
        }
        if (preg_match_all('/^([A-ZÉÈÀÙÂÊÎÔÛÄËÏÖÜÇŒÆ][A-ZÉÈÀÙÂÊÎÔÛÄËÏÖÜÇŒÆ0-9\-\'’ ()]+)\s+—/mu', $text, $m)) {
            foreach ($m[1] as $name) {
                $name = trim((string) $name);
                if ($name !== '' && !in_array($name, $cached, true)) {
                    $cached[] = $name;
                }
            }
        }
        return $cached;
    }

    public static function isSureCircuitOffer(array $off): bool
    {
        $hay = mb_strtolower(trim((string) ($off['text'] ?? '')) . ' ' . trim((string) ($off['promo_code'] ?? '')), 'UTF-8');
        $hasCircuit = (bool) preg_match('/\bcircuits?\b/u', $hay);
        $has100 = (bool) preg_match('/100\s*%|100\s*pour\s*cent/u', $hay);
        return $hasCircuit && $has100;
    }

    public static function offerCountryLabel(array $off, array $knownCountries): string
    {
        $text = trim((string) ($off['text'] ?? ''));
        $best = '';
        $bestLen = 0;
        foreach ($knownCountries as $c) {
            $c = trim((string) $c);
            if ($c === '') {
                continue;
            }
            if (mb_stripos($text, $c, 0, 'UTF-8') !== false && mb_strlen($c, 'UTF-8') > $bestLen) {
                $best = $c;
                $bestLen = mb_strlen($c, 'UTF-8');
            }
        }
        if ($best !== '') {
            return $best;
        }
        $first = trim((string) preg_split('/[\n.!]/u', $text, 2)[0]);
        $first = preg_replace('/\s+/u', ' ', $first);
        if ($first === '') {
            $code = trim((string) ($off['promo_code'] ?? ''));
            return $code !== '' ? $code : 'Offre';
        }
        return mb_substr($first, 0, 48, 'UTF-8');
    }

    /** Libellé complet pour listes (code + 1re ligne du texte admin, comme Agent AI). */
    public static function offerDisplayLabel(array $off): string
    {
        $code = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
        $text = trim((string) ($off['text'] ?? ''));
        $title = '';
        if ($text !== '') {
            $parts = preg_split('/\R/u', $text, 2);
            $title = trim((string) ($parts[0] ?? ''));
            $title = preg_replace('/\s+/u', ' ', $title) ?? $title;
        }
        if ($title === '' && $code !== '') {
            return $code;
        }
        if ($code === '') {
            return $title !== '' ? $title : 'Offre';
        }
        if ($title !== '' && stripos($title, $code) === 0) {
            return $title;
        }
        if ($title !== '') {
            return $code . ' — ' . $title;
        }
        return $code;
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @return list<array<string,mixed>>
     */
    /**
     * Dates début/fin d’une offre (champs admin ou texte « du … au … »).
     *
     * @return array{start:string,end:string}
     */
    public static function offerDateRange(array $off): array
    {
        $start = self::normalizeOfferDate((string) ($off['date_debut'] ?? $off['starts_at'] ?? $off['valid_from'] ?? $off['start_date'] ?? ''));
        $end = self::normalizeOfferDate((string) ($off['date_fin'] ?? $off['ends_at'] ?? $off['valid_until'] ?? $off['end_date'] ?? ''));
        if ($start !== '' && $end !== '') {
            return ['start' => $start, 'end' => $end];
        }
        $hay = trim((string) ($off['text'] ?? ''));
        if ($hay === '') {
            return ['start' => $start, 'end' => $end];
        }
        if (preg_match(
            '/\bdu\s+(\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4})\s+au\s+(\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4})\b/ui',
            $hay,
            $m
        )) {
            $start = self::normalizeOfferDate($m[1]);
            $end = self::normalizeOfferDate($m[2]);
        } elseif (preg_match(
            '/\b(?:du|from)\s+(\d{4}-\d{2}-\d{2})\s+(?:au|to)\s+(\d{4}-\d{2}-\d{2})\b/ui',
            $hay,
            $m2
        )) {
            $start = self::normalizeOfferDate($m2[1]);
            $end = self::normalizeOfferDate($m2[2]);
        }
        return ['start' => $start, 'end' => $end];
    }

    public static function normalizeOfferDate(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})$/', $raw, $m)) {
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }
            return sprintf('%04d-%02d-%02d', $y, (int) $m[2], (int) $m[1]);
        }
        $ts = strtotime($raw);
        if ($ts === false) {
            return '';
        }
        return date('Y-m-d', $ts);
    }

    /** Offre limitée : dates de début et de fin explicites. */
    public static function isLimitedDatedOffer(array $off): bool
    {
        $r = self::offerDateRange($off);
        return $r['start'] !== '' && $r['end'] !== '';
    }

    /** True si une date de fin existe et qu’elle est déjà passée. */
    public static function offerDeadlinePassed(array $off): bool
    {
        $r = self::offerDateRange($off);
        if ($r['end'] === '') {
            return false;
        }
        $end = strtotime($r['end'] . ' 23:59:59');
        return $end !== false && $end < time();
    }

    /** @param array{start?:string,end?:string} $dates */
    private static function offerExpiredClientNote(array $dates): string
    {
        $end = trim((string) ($dates['end'] ?? ''));
        $opts = [
            'Attention : la période indiquée pour cette offre (jusqu’au {end}) est déjà passée. Je ne peux pas la présenter comme encore ouverte. Un collègue pourra vous dire si, malgré cette date, on peut encore vous accompagner — je vous mets en contact.',
            'Petit point important : cette offre affichait une date de fin au {end}, et cette date est écoulée. Pour savoir si on peut quand même traiter votre demande, il vaut mieux parler à un agent humain. Je vous oriente.',
            'La date limite de cette offre ({end}) est dépassée. Je reste transparente : ce n’est plus la période affichée. Un conseiller pourra vérifier s’il est encore possible de vous aider. Dites-moi si vous préférez un message ou un appel.',
        ];
        $n = abs((int) sprintf('%u', crc32('exp|' . $end . '|' . date('Y-m-d-H')))) % count($opts);
        return str_replace('{end}', $end !== '' ? $end : 'la date indiquée', $opts[$n]);
    }

    public static function limitedTimeOffers(array $offers): array
    {
        $dated = [];
        $legacy = [];
        foreach ($offers as $off) {
            if (!is_array($off)) {
                continue;
            }
            if (self::isLimitedDatedOffer($off)) {
                $dated[] = $off;
                continue;
            }
            /* Rétrocompat texte : « limitée / jusqu’au » sans dates structurées. */
            $hay = mb_strtolower(trim((string) ($off['text'] ?? '')), 'UTF-8');
            if ($hay !== '' && !self::isSureCircuitOffer($off)
                && (bool) preg_match('/limit[eé]e?|dans\s+le\s+temps|jusqu[\'’]?\s*au|promo\s+flash|offre\s+flash/u', $hay)) {
                $legacy[] = $off;
            }
        }
        return $dated !== [] ? $dated : $legacy;
    }

    public static function isLegacyLimitedOffer(array $off): bool
    {
        if (self::isLimitedDatedOffer($off)) {
            return true;
        }
        $hay = mb_strtolower(trim((string) ($off['text'] ?? '')), 'UTF-8');
        return $hay !== '' && !self::isSureCircuitOffer($off)
            && (bool) preg_match('/limit[eé]e?|dans\s+le\s+temps|jusqu[\'’]?\s*au|promo\s+flash|offre\s+flash/u', $hay);
    }

    /** Offre visa (exclut passeport / NIF seuls). */
    public static function isVisaOffer(array $off): bool
    {
        $hay = mb_strtolower(
            trim((string) ($off['text'] ?? '')) . ' '
            . trim((string) ($off['promo_code'] ?? '')) . ' '
            . trim((string) ($off['button_label'] ?? '')),
            'UTF-8'
        );
        if ($hay === '') {
            return false;
        }
        $isPassport = (bool) preg_match('/\bpasseports?\b|\bnif\b|\bbcdc\b/u', $hay);
        $isVisa = (bool) preg_match(
            '/\bvisa\b|schengen|e-?visa|tourisme|immigration|entr[ée]e|s[eé]jour|visiteur/u',
            $hay
        );
        if ($isPassport && !$isVisa) {
            return false;
        }
        return $isVisa;
    }

    /**
     * Offres spéciales : visa uniquement, sans date de fin fixe (pas passeport).
     *
     * @param list<array<string,mixed>> $offers
     * @return list<array<string,mixed>>
     */
    public static function specialOffers(array $offers): array
    {
        $out = [];
        foreach ($offers as $off) {
            if (!is_array($off)) {
                continue;
            }
            $id = trim((string) ($off['id'] ?? ''));
            $text = trim((string) ($off['text'] ?? ''));
            $promo = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
            $img = trim((string) ($off['image_url'] ?? $off['promo_image_url'] ?? $off['newsletter_image_url'] ?? ''));
            if ($id === '' && $text === '' && $promo === '' && $img === '') {
                continue;
            }
            $out[] = $off;
        }
        return $out;
    }

    /**
     * Offres limitées : uniquement celles avec date de début ET de fin.
     *
     * @param list<array<string,mixed>> $offers
     * @return list<array<string,mixed>>
     */
    public static function datedLimitedOffers(array $offers): array
    {
        $out = [];
        foreach ($offers as $off) {
            if (!is_array($off) || !self::isLimitedDatedOffer($off)) {
                continue;
            }
            $out[] = $off;
        }
        return $out;
    }

    /**
     * Offres les plus récentes en premier (date de début, sinon ordre d’enregistrement).
     *
     * @param list<array<string,mixed>> $offers
     * @return list<array<string,mixed>>
     */
    public static function newestOffersFirst(array $offers): array
    {
        $indexed = [];
        foreach (array_values($offers) as $i => $off) {
            if (!is_array($off)) {
                continue;
            }
            $off['_ord'] = $i;
            $indexed[] = $off;
        }
        usort($indexed, static function ($a, $b): int {
            $da = strtotime((string) ($a['date_debut'] ?? '')) ?: 0;
            $db = strtotime((string) ($b['date_debut'] ?? '')) ?: 0;
            if ($da !== $db) {
                return $db <=> $da;
            }
            return ((int) ($b['_ord'] ?? 0)) <=> ((int) ($a['_ord'] ?? 0));
        });
        foreach ($indexed as &$row) {
            unset($row['_ord']);
        }
        unset($row);
        return $indexed;
    }

    /**
     * Mélange aléatoire (ordre carousel gauche/droite variable).
     *
     * @param list<mixed> $list
     * @return list<mixed>
     */
    public static function shuffleList(array $list): array
    {
        if (count($list) < 2) {
            return array_values($list);
        }
        $out = array_values($list);
        try {
            for ($i = count($out) - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                $tmp = $out[$i];
                $out[$i] = $out[$j];
                $out[$j] = $tmp;
            }
        } catch (Throwable $e) {
            shuffle($out);
        }
        return $out;
    }

    public static function destinationSlug(string $label): string
    {
        $label = trim(mb_strtolower($label, 'UTF-8'));
        $label = strtr($label, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);
        $label = preg_replace('/[^a-z0-9]+/', '_', $label) ?? '';
        $label = trim($label, '_');
        return $label !== '' ? $label : 'dest';
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @return list<string>
     */
    public static function uniqueCountriesFromOffers(array $offers, array $knownCountries): array
    {
        $seen = [];
        $list = [];
        foreach ($offers as $off) {
            if (!is_array($off)) {
                continue;
            }
            $label = self::offerCountryLabel($off, $knownCountries);
            $key = mb_strtolower($label, 'UTF-8');
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $list[] = $label;
        }
        return $list;
    }

    /**
     * @param list<array{role?:string,content?:string}> $history
     */
    private static function lastAssistantText(array $history): string
    {
        for ($i = count($history) - 1; $i >= 0; $i--) {
            if (($history[$i]['role'] ?? '') === 'assistant') {
                return (string) ($history[$i]['content'] ?? '');
            }
        }
        return '';
    }

    /**
     * Détecte une erreur OpenAI liée aux crédits / facturation (quota épuisé).
     */
    public static function isOpenAiCreditExhausted(string $message): bool
    {
        $m = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);
        $m = strtr($m, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);
        if ($m === '') {
            return false;
        }
        $needles = [
            'insufficient_quota',
            'exceeded your current quota',
            'billing_not_active',
            'billing hard limit',
            'you exceeded your current quota',
            'plus de credit',
            'plus de credits',
            'n avez plus de credit',
            'n\'avez plus de credit',
            'aucun credit',
            'credits insuffisants',
            'credit insuffisant',
            'quota depassé',
            'quota depasse',
            'quota exceeded',
            'payment required',
            'account is not active',
            'facturation',
            'billing',
        ];
        foreach ($needles as $n) {
            if ($n !== '' && strpos($m, $n) !== false) {
                return true;
            }
        }
        /* « crédit(s) » + (plus / manque / épuisé / insuffisant) */
        if (strpos($m, 'credit') !== false
            && (bool) preg_match('/\b(plus|manque|epuise|insuffisant|exhausted|depleted|quota)\b/u', $m)
        ) {
            return true;
        }
        return false;
    }

    /**
     * Canaux Unipile (hors site / assistance.php / appel web).
     */
    public static function isUnipileMessagingChannel(string $channel): bool
    {
        $c = strtolower(trim($channel));
        return in_array($c, ['whatsapp', 'wa', 'messenger', 'instagram', 'telegram', 'unipile'], true);
    }

    /**
     * Consigne anti-spam pour WhatsApp / Messenger / IG / Telegram.
     */
    public static function messagingAntiSpamPrompt(string $seed, string $channelLabel = 'WhatsApp'): string
    {
        $seed = trim($seed) !== '' ? trim($seed) : 'x';
        $style = self::messagingStyleDirective($seed);
        return "- ANTI-SPAM {$channelLabel} (OBLIGATOIRE — Meta quality) :\n"
            . "  • INTERDIT d’envoyer le même texte (ou quasi) à plusieurs clients.\n"
            . "  • Même sens / mêmes faits, mais TOUJOURS une autre formulation : "
            . "autre ouverture, autre ordre des phrases, autres synonymes, autre longueur, "
            . "légère variation de ponctuation / caractères (tirets, espaces).\n"
            . "  • Interdit : message type, template figé, salutation toujours identique.\n"
            . "  • Conservé à l’identique UNIQUEMENT : prix, codes CP, délais chiffrés, noms d’offres.\n"
            . "  • LIENS : n’écris JAMAIS d’URL http(s) en clair dans le corps du message. "
            . "Indique seulement d’utiliser les boutons interactifs (ex. « Demande NIF », « Formulaire »).\n"
            . "  • Style imposé pour CE client : {$style}\n"
            . "  • Seed conversation : {$seed} — ne le cite pas au client.\n";
    }

    /**
     * Retire les URL du texte et les pousse dans ui.buttons (action link).
     * À utiliser sur WhatsApp / Messenger / IG / Telegram.
     *
     * @param array<string,mixed> $ui
     * @return array{reply:string,ui:array<string,mixed>}
     */
    public static function moveUrlsIntoInteractiveButtons(string $reply, array $ui = []): array
    {
        $buttons = is_array($ui['buttons'] ?? null) ? $ui['buttons'] : [];
        $seen = [];
        foreach ($buttons as $i => $b) {
            if (!is_array($b)) {
                continue;
            }
            $u = trim((string) ($b['url'] ?? ''));
            if ($u !== '') {
                $seen[strtolower($u)] = true;
                $pBtn = strtolower((string) (parse_url($u, PHP_URL_PATH) ?: ''));
                if (strpos($pBtn, 'checking') !== false) {
                    $buttons[$i]['label'] = 'Checking';
                    $seen['#checking'] = true;
                }
            }
        }
        $push = static function (string $url, string $label = '') use (&$buttons, &$seen) {
            $url = trim($url);
            $url = rtrim($url, ".,;:!*_`)\"]>");
            if ($url === '' || !preg_match('#^https?://#i', $url)) {
                if (preg_match('#^(?:www\.)?paisiblefly\.com/#i', $url)) {
                    $url = 'https://' . preg_replace('#^www\.#i', '', $url);
                } else {
                    return;
                }
            }
            $key = strtolower($url);
            $pathKey = strtolower((string) (parse_url($url, PHP_URL_PATH) ?: ''));
            if (strpos($pathKey, 'checking') !== false) {
                $key = '#checking';
            }
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            if (stripos($url, 'whatsapp.com/channel') !== false) {
                $label = 'Suivez-Nous';
            }
            $pathPre = strtolower((string) (parse_url($url, PHP_URL_PATH) ?: ''));
            if (strpos($pathPre, 'checking') !== false) {
                $label = 'Checking';
            }
            if ($label === '') {
                $path = strtolower(rtrim((string) parse_url($url, PHP_URL_PATH), '/'));
                if (strpos($path, 'checking') !== false) {
                    $label = 'Checking';
                } elseif (strpos($path, 'nif') !== false && strpos($path, 'recherche') !== false) {
                    $label = 'Chercher NIF';
                } elseif (strpos($path, 'nif') !== false) {
                    $label = 'Demande NIF';
                } elseif (strpos($path, 'passeport-basic') !== false || substr($path, -6) === '/basic') {
                    $label = 'Formulaire Basic';
                } elseif (strpos($path, 'passeport-standard') !== false || substr($path, -9) === '/standard') {
                    $label = 'Form. Standard';
                } elseif (strpos($path, 'passeport-premium') !== false || strpos($path, 'premuim') !== false) {
                    $label = 'Form. Premium';
                } else {
                    $seg = preg_replace('/\.php$/i', '', trim(basename($path), '/'));
                    $label = $seg !== '' ? ucwords(str_replace(['-', '_'], ' ', (string) $seg)) : 'Ouvrir';
                }
            }
            if (function_exists('mb_substr')) {
                $label = mb_substr($label, 0, 20, 'UTF-8');
            } else {
                $label = substr($label, 0, 20);
            }
            $buttons[] = ['label' => $label, 'url' => $url, 'action' => 'link'];
        };
        if (preg_match_all('#https?://[^\s<>"\']+#iu', $reply, $m)) {
            foreach ($m[0] as $url) {
                $push((string) $url);
            }
        }
        if (preg_match_all('#(?<!https://)(?<!http://)\b(?:www\.)?paisiblefly\.com/[^\s<>"\']+#iu', $reply, $m2)) {
            foreach ($m2[0] as $url) {
                $push((string) $url);
            }
        }
        $clean = preg_replace('#https?://[^\s<>"\']+#iu', '', $reply) ?? $reply;
        $clean = preg_replace('#(?<!https://)(?<!http://)\b(?:www\.)?paisiblefly\.com/[^\s<>"\']+#iu', '', $clean) ?? $clean;
        $clean = preg_replace('/[ \t]+\n/', "\n", $clean) ?? $clean;
        $clean = preg_replace('/[ \t]{2,}/', ' ', $clean) ?? $clean;
        $clean = preg_replace("/\n{3,}/", "\n\n", $clean) ?? $clean;
        $clean = preg_replace('/\(\s*\)/', '', $clean) ?? $clean;
        $clean = preg_replace('/:\s*(?=\n|$)/u', '', $clean) ?? $clean;
        $ui['buttons'] = $buttons;
        return ['reply' => trim($clean), 'ui' => $ui];
    }

    /** Style rédactionnel tiré du seed (stable par client, différent d’un autre). */
    public static function messagingStyleDirective(string $seed): string
    {
        $styles = [
            'chaleureux et bref, ouvre par une question utile',
            'pro et concis, entre directement dans le sujet sans salutation longue',
            'souriant, 1 courte phrase d’accueil puis l’essentiel',
            'très direct, phrases courtes, peu d’adverbes',
            'doucement encourageant, ton coach, sans trop de formalité',
            'clair et structuré en 2 petits blocs séparés par une ligne vide',
            'naturel « comme un SMS soigné », vocabulaire simple',
            'poli et précis, cite d’abord le besoin du client puis la solution',
            'énergique mais sobre, termine par une question ouverte',
            'calme et rassurant, évite les formulations trop commerciales',
            'orienté action : une info clé + une prochaine étape concrète',
            'conversationnel, reformule d’abord ce que le client a écrit',
        ];
        $idx = abs((int) sprintf('%u', crc32($seed))) % count($styles);
        return $styles[$idx];
    }

    /**
     * Empreinte normalisée pour détecter des réponses quasi-identiques (anti-spam).
     * Enlève aussi les mots « vides » pour mieux détecter le même sens recopié.
     */
    public static function replySimilarityFingerprint(string $text): string
    {
        $t = self::normalizeForSimilarity($text);
        if (function_exists('mb_substr')) {
            $t = mb_substr($t, 0, 320, 'UTF-8');
        } else {
            $t = substr($t, 0, 320);
        }
        return hash('sha256', $t);
    }

    public static function normalizeForSimilarity(string $text): string
    {
        $t = trim($text);
        $t = preg_replace('/\[\[WA:\{.*?\}\]\]/su', '', $t) ?? $t;
        $t = preg_replace('/\[\[UI:\{.*?\}\]\]/su', '', $t) ?? $t;
        $t = preg_replace('/\[\[HANDOFF:\{.*?\}\]\]/su', '', $t) ?? $t;
        $t = preg_replace('/\[\[FAREWELL:.*?\]\]/su', '', $t) ?? $t;
        $t = preg_replace('/\[\[IDENTITY:\{.*?\}\]\]/su', '', $t) ?? $t;
        if (function_exists('mb_strtolower')) {
            $t = mb_strtolower($t, 'UTF-8');
        } else {
            $t = strtolower($t);
        }
        $t = preg_replace('/https?:\/\/\S+/iu', ' URL ', $t) ?? $t;
        $t = preg_replace('/\bcp[-\s]?\d+[-\s]?\d+\b/iu', ' CPCODE ', $t) ?? $t;
        $t = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $t) ?? $t;
        /* Mots vides FR → collision plus fréquente si le fond est le même. */
        $stop = 'le la les un une des de du au aux et ou mais donc car je tu il elle nous vous '
            . 'ils elles mon ma mes ton ta tes son sa ses ce cet cette ces qui que quoi dont '
            . 'est suis es sont etre être ai as avons avez ont pour par avec sans sur dans '
            . 'plus très tres bien bon bonne merci bonjour bonsoir oui non a à ah oh ok '
            . 'daccord daccord voici voila voilà';
        $stopSet = array_fill_keys(preg_split('/\s+/', $stop) ?: [], true);
        $words = preg_split('/\s+/u', $t) ?: [];
        $kept = [];
        foreach ($words as $w) {
            $w = trim((string) $w);
            if ($w === '' || isset($stopSet[$w]) || (function_exists('mb_strlen') ? mb_strlen($w, 'UTF-8') : strlen($w)) < 2) {
                continue;
            }
            $kept[] = $w;
        }
        sort($kept);
        return trim(implode(' ', $kept));
    }

    /**
     * Similarité par mots (0–1). ≥ 0.78 ≈ même message reformulé à peine.
     */
    public static function replyWordOverlapRatio(string $a, string $b): float
    {
        $wa = array_values(array_unique(array_filter(explode(' ', self::normalizeForSimilarity($a)))));
        $wb = array_values(array_unique(array_filter(explode(' ', self::normalizeForSimilarity($b)))));
        if ($wa === [] || $wb === []) {
            return 0.0;
        }
        $setB = array_fill_keys($wb, true);
        $inter = 0;
        foreach ($wa as $w) {
            if (isset($setB[$w])) {
                $inter++;
            }
        }
        $union = count(array_unique(array_merge($wa, $wb)));
        return $union > 0 ? ($inter / $union) : 0.0;
    }

    /**
     * Réécrit une réponse trop proche d’un autre envoi récent (1 appel court).
     */
    public static function rewriteUniqueMessagingReply(
        string $text,
        string $seed = '',
        $cfg = null,
        string $agentId = 'pub',
        string $channel = 'whatsapp'
    ): string {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $seed = trim($seed) !== '' ? trim($seed) : bin2hex(random_bytes(3));
        $style = self::messagingStyleDirective($seed . '-rw');
        $d = self::load($cfg, $agentId);
        if (!class_exists('PfOpenAi', false) && is_file(__DIR__ . '/PfOpenAi.php')) {
            require_once __DIR__ . '/PfOpenAi.php';
        }
        $cred = class_exists('PfOpenAi', false)
            ? PfOpenAi::runtimeCredentials($cfg)
            : ['api_key' => '', 'provider' => 'openai', 'base_url' => '', 'org_id' => '', 'chat_model' => 'gpt-4o-mini'];
        $apiKey = trim((string) ($cred['api_key'] ?? ''));
        if ($apiKey === '') {
            $apiKey = trim((string) ($d['api_key'] ?? ''));
        }
        if ($apiKey === '') {
            return self::nudgeReplyLocally($text, $seed);
        }
        $system = "Tu es Keyna. Réécris le message ci-dessous pour WhatsApp/Messenger.\n"
            . "Conserve TOUS les faits (prix, codes, liens, délais, noms d’offres).\n"
            . "Change fortement la formulation, l’ouverture et l’ordre des phrases.\n"
            . "Style : {$style}. Seed : {$seed}.\n"
            . "Pas de markdown. 1 emoji max. Texte prêt à envoyer uniquement.";
        $msgs = [['role' => 'user', 'content' => $text]];
        $provider = strtolower(trim((string) ($cred['provider'] ?? 'openai')));
        $model = trim((string) ($cred['chat_model'] ?? 'gpt-4o-mini')) ?: 'gpt-4o-mini';
        try {
            if ($provider === 'anthropic') {
                $out = self::callAnthropic($apiKey, $model, $system, $msgs, 0.98, 700);
            } else {
                $base = trim((string) ($cred['base_url'] ?? ''));
                if ($base === '') {
                    $base = $provider === 'groq'
                        ? 'https://api.groq.com/openai/v1'
                        : 'https://api.openai.com/v1';
                }
                $org = trim((string) ($cred['org_id'] ?? ''));
                $out = self::callOpenAiCompatible($apiKey, $base, $model, $system, $msgs, 0.98, 700, $org);
            }
            $out = trim((string) $out);
            return $out !== '' ? $out : self::nudgeReplyLocally($text, $seed);
        } catch (Throwable $e) {
            return self::nudgeReplyLocally($text, $seed);
        }
    }

    /**
     * Garantit une formulation unique avant envoi WhatsApp/Messenger.
     * 1) diversification locale systématique  2) réécriture LLM si trop proche d’un autre client.
     */
    public static function ensureUniqueMessagingReply(
        string $chatId,
        string $text,
        string $seed = '',
        $cfg = null,
        string $agentId = 'pub',
        string $channel = 'whatsapp',
        callable $isDuplicate = null
    ): string {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $seed = trim($seed) !== '' ? trim($seed) : bin2hex(random_bytes(4));
        $text = self::diversifyReplyAlways($text, $seed . '|a');

        $dup = false;
        if (is_callable($isDuplicate)) {
            try {
                $dup = (bool) $isDuplicate($chatId, $text);
            } catch (Throwable $eDup) {
                $dup = false;
            }
        }
        if ($dup) {
            $rewritten = self::rewriteUniqueMessagingReply($text, $seed . '|rw', $cfg, $agentId, $channel);
            if (trim($rewritten) !== '') {
                $text = trim($rewritten);
            }
            $text = self::diversifyReplyAlways($text, $seed . '|b');
            /* 2e passe si encore trop proche */
            if (is_callable($isDuplicate)) {
                try {
                    if ((bool) $isDuplicate($chatId, $text)) {
                        $text = self::diversifyReplyAlways(
                            self::nudgeReplyLocally($text, $seed . '|c'),
                            $seed . '|d'
                        );
                    }
                } catch (Throwable $eDup2) {
                }
            }
        }
        return trim($text);
    }

    /** Variation locale TOUJOURS appliquée (même sens, autre formulation légère). */
    public static function diversifyReplyAlways(string $text, string $seed = ''): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $n = abs((int) sprintf('%u', crc32($seed . '|' . substr($text, 0, 64))));
        $pairs = [
            ['Je suis Keyna', 'Keyna à votre service'],
            ['je suis Keyna', 'c’est Keyna'],
            ['Bonjour', 'Bonjour à vous'],
            ['Bonsoir', 'Bonsoir à vous'],
            ['Merci pour votre message', 'Merci de m’avoir écrit'],
            ['merci pour votre message', 'merci pour votre écrit'],
            ['Comment puis-je vous aider', 'En quoi puis-je vous être utile'],
            ['comment puis-je vous aider', 'que puis-je faire pour vous'],
            ['avec plaisir', 'volontiers'],
            ['Avec plaisir', 'Volontiers'],
            ['n’hésitez pas', 'je reste disponible'],
            ['N’hésitez pas', 'Je reste disponible'],
            ['Voici les informations', 'Voici ce que je peux vous confirmer'],
            ['voici les informations', 'voici l’essentiel'],
            ['Je peux vous confirmer', 'Je vous confirme'],
            ['Pour aller plus loin', 'Si vous voulez avancer'],
            ['Un conseiller', 'Un membre de l’équipe'],
            ['notre agence', 'Paisible Fly'],
            ['notre offre', 'cette offre'],
            ['dès maintenant', 'tout de suite'],
            ['bien sûr', 'absolument'],
            ['Bien sûr', 'Absolument'],
            ['parfait', 'très bien'],
            ['Parfait', 'Très bien'],
            ['ÉTAPE 1 OBLIGATOIRE — NIF', 'Priorité : obtenez d’abord le NIF'],
            ['commencez par le NIF', 'démarrez d’abord par la demande NIF'],
            ['Utilisez les boutons ci-dessous', 'Servez-vous des boutons interactifs'],
            ['aucun lien à copier', 'pas besoin de copier d’adresse'],
            ['Choisissez une formule', 'Sélectionnez une formule'],
            ['Durée de traitement', 'Délai de traitement'],
            ['Assistance Passeport', 'Service passeport'],
        ];
        $countPairs = count($pairs);
        for ($k = 0; $k < 3; $k++) {
            $i = ($n + ($k * 7)) % max(1, $countPairs);
            $from = $pairs[$i][0];
            $to = $pairs[$i][1];
            if (function_exists('mb_stripos') && mb_stripos($text, $from, 0, 'UTF-8') !== false) {
                $pos = mb_stripos($text, $from, 0, 'UTF-8');
                $len = mb_strlen($from, 'UTF-8');
                $text = mb_substr($text, 0, $pos, 'UTF-8') . $to . mb_substr($text, $pos + $len, null, 'UTF-8');
            } elseif (stripos($text, $from) !== false) {
                $text = preg_replace('/' . preg_quote($from, '/') . '/iu', $to, $text, 1) ?: $text;
            }
        }

        /* Connecteurs / ponctuation légère selon seed */
        $mod = $n % 5;
        if ($mod === 1 && strpos($text, "\n\n") === false && preg_match('/[.!?]\s+/u', $text)) {
            $text = preg_replace('/([.!?])\s+/u', "$1\n\n", $text, 1) ?: $text;
        } elseif ($mod === 2) {
            $text = preg_replace('/\s*—\s*/u', ' : ', $text, 1) ?: $text;
        } elseif ($mod === 3) {
            $text = preg_replace('/\s*:\s*/u', ' — ', $text, 1) ?: $text;
        }

        return self::nudgeReplyLocally($text, $seed);
    }

    /** Micro-variation locale (ouverture) si besoin. */
    public static function nudgeReplyLocally(string $text, string $seed = ''): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $openers = [
            '',
            "Bien reçu — ",
            "Merci pour votre message. ",
            "Je vous réponds tout de suite : ",
            "Voici ce que je peux vous confirmer : ",
            "Avec plaisir. ",
            "Tout à fait — ",
            "Je note votre demande. ",
            "Oui, je peux vous aider là-dessus : ",
        ];
        $closers = [
            '',
            "\n\nJe reste disponible si besoin.",
            "\n\nDites-moi si vous voulez qu’on avance.",
            "\n\nN’hésitez pas à préciser votre besoin.",
            "\n\nJe peux détailler si vous le souhaitez.",
        ];
        $idx = abs((int) sprintf('%u', crc32($seed . '|' . substr($text, 0, 40)))) % count($openers);
        $jdx = abs((int) sprintf('%u', crc32($seed . '|end|' . substr($text, -40)))) % count($closers);
        $op = $openers[$idx];
        $cl = $closers[$jdx];
        if ($op !== '' && !preg_match('/^(bonjour|bonsoir|merci|bien reçu|salut|hey|oui|tout à fait|je note|voici|avec plaisir)\b/iu', $text)) {
            $text = $op . $text;
        }
        if ($cl !== '' && !preg_match('/(disponible|besoin|avance|préciser|détaille)\s*[.!]?\s*$/iu', $text)) {
            if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') < 900) {
                $text .= $cl;
            } elseif (strlen($text) < 900) {
                $text .= $cl;
            }
        }
        return $text;
    }

    /**
     * Chat texte site (assistance.php) — hors appel vocal et hors Unipile.
     */
    public static function isSiteTextChannel(string $channel): bool
    {
        $c = strtolower(trim($channel));
        if ($c === '') {
            $c = 'chat';
        }
        if (in_array($c, ['voice_call', 'voice', 'call'], true)) {
            return false;
        }
        if (self::isUnipileMessagingChannel($c)) {
            return false;
        }
        return true;
    }

    /**
     * Sans crédits OpenAI (chat site + canaux Unipile) : expliquer rapidement + lien d’appel Keyna / téléphone fixe.
     * Formulation différente selon la conversation ($seed). L’appel vocal n’utilise pas cette méthode.
     *
     * @return array{success:bool,reply:string,ui:array,openai_no_credits:bool}
     */
    public static function siteNoCreditsAssistReply(string $lang = 'fr', string $seed = '', string $channel = 'chat'): array
    {
        $lang = strtolower(trim($lang));
        $channel = strtolower(trim($channel));
        $callUrl = 'https://paisiblefly.com/assistance-call';
        $phone = '+243 84 444 4486';
        $phoneTel = 'tel:+243844444486';
        $viaMsg = self::isUnipileMessagingChannel($channel);
        $channelLabelFr = [
            'whatsapp' => 'WhatsApp',
            'wa' => 'WhatsApp',
            'messenger' => 'Messenger',
            'instagram' => 'Instagram',
            'telegram' => 'Telegram',
        ][$channel] ?? 'ce canal';
        $channelLabelEn = $channelLabelFr === 'ce canal' ? 'this channel' : $channelLabelFr;

        $fr = [
            "Je ne peux pas vous assister correctement "
                . ($viaMsg ? 'par message' : 'par écrit') . " pour le moment.\n\n"
                . "Pour continuer tout de suite, appelez-moi ici :\n{$callUrl}\n\n"
                . "Si c’est urgent, notre téléphone fixe : {$phone}.",
            "Mon assistance "
                . ($viaMsg ? ('sur ' . $channelLabelFr) : 'écrite') . " est temporairement indisponible.\n\n"
                . "Le plus rapide : lancez un appel Keyna → {$callUrl}\n\n"
                . "Urgence ? Composez le {$phone}.",
            "Je suis limitée "
                . ($viaMsg ? ('sur ' . $channelLabelFr) : 'côté chat écrit')
                . " en ce moment et je ne peux pas bien vous accompagner ainsi.\n\n"
                . "Appelez Keyna : {$callUrl}\n"
                . "Ou, si c’est pressé, le fixe agence : {$phone}.",
            "Désolée — je ne peux pas traiter votre demande correctement "
                . ($viaMsg ? 'ici' : 'à l’écrit') . " actuellement.\n\n"
                . "Passez en appel avec moi : {$callUrl}\n\n"
                . "Besoin urgent ? {$phone}.",
            ($viaMsg ? $channelLabelFr : "Le chat texte") . " ne me permet pas de vous aider correctement pour l’instant.\n\n"
                . "Utilisez l’appel Keyna ({$callUrl}) pour une réponse plus rapide,\n"
                . "ou notre ligne fixe en urgence : {$phone}.",
            "Je ne suis pas en mesure de vous assister par message pour le moment.\n\n"
                . "Lien d’appel Keyna : {$callUrl}\n"
                . "Téléphone fixe (urgent) : {$phone}.",
            "Impossible de vous accompagner correctement "
                . ($viaMsg ? 'sur ce fil' : 'à l’écrit') . " là tout de suite.\n\n"
                . "Cliquez pour m’appeler : {$callUrl}\n"
                . "Sinon, en urgence, le {$phone}.",
            "Le service d’assistance "
                . ($viaMsg ? 'messagerie' : 'écrite') . " est momentanément indisponible de mon côté.\n\n"
                . "Appelez-moi via {$callUrl}\n"
                . "ou joignez le fixe {$phone} si c’est urgent.",
        ];
        $en = [
            "I can’t assist you properly "
                . ($viaMsg ? 'by message' : 'in writing') . " right now.\n\n"
                . "Call me here for a faster reply:\n{$callUrl}\n\n"
                . "If it’s urgent, our landline: {$phone}.",
            "My "
                . ($viaMsg ? ($channelLabelEn . ' ') : 'written chat ') . "assistance is temporarily unavailable.\n\n"
                . "Fastest option — Keyna call: {$callUrl}\n\n"
                . "Urgent? Dial {$phone}.",
            "I’m limited on "
                . ($viaMsg ? $channelLabelEn : 'text chat') . " at the moment and can’t help you well this way.\n\n"
                . "Please call Keyna: {$callUrl}\n"
                . "Or, if urgent, the agency landline: {$phone}.",
            "Sorry — I can’t handle your request correctly "
                . ($viaMsg ? 'here' : 'in writing') . " right now.\n\n"
                . "Switch to a Keyna call: {$callUrl}\n\n"
                . "Urgent need? {$phone}.",
            ($viaMsg ? $channelLabelEn : "Text chat") . " can’t assist you properly at the moment.\n\n"
                . "Use the Keyna call link ({$callUrl}) for a quicker answer,\n"
                . "or our landline in an emergency: {$phone}.",
            "I’m unable to assist by message right now.\n\n"
                . "Keyna call link: {$callUrl}\n"
                . "Landline (urgent): {$phone}.",
        ];
        $pool = ($lang === 'en') ? $en : $fr;
        $idx = 0;
        if ($seed !== '') {
            $idx = (int) (sprintf('%u', crc32($seed)) % count($pool));
        } else {
            try {
                $idx = random_int(0, count($pool) - 1);
            } catch (Throwable $e) {
                $idx = (int) (time() % count($pool));
            }
        }
        $reply = $pool[$idx];

        return [
            'success' => true,
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => ($lang === 'en' ? 'Call Keyna' : 'Appel Keyna'), 'action' => 'channel_call', 'url' => $callUrl],
                    ['label' => ($lang === 'en' ? 'Landline' : 'Téléphone fixe'), 'action' => 'channel_phone', 'url' => $phoneTel],
                ],
                'ask_human' => false,
                'handoff' => false,
                'wa_call_link' => true,
            ],
            'openai_no_credits' => true,
        ];
    }

    /**
     * Mode secours déterministe (comme les scripts d’appel) : répond sans LLM
     * via intents, offres, services, fiches KB et pages officielles.
     * Toujours une réponse utile (jamais null) pour ne pas laisser le client sans suite.
     *
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     * @return array{success:bool,agent_id:string,reply:string,ui:array,offline:bool,language:string,channel:string}
     */
    public static function offlineAssistReply(
        string $userText,
        array $d,
        array $offers,
        array $services,
        string $channel = 'chat',
        string $lang = 'fr',
        string $agentId = 'pub'
    ): array {
        $user = trim($userText);
        $voice = in_array(strtolower($channel), ['voice_call', 'voice', 'call'], true);
        $agentId = self::normalizeId($agentId !== '' ? $agentId : 'pub');

        $pack = static function (string $reply, array $buttons = []) use ($agentId, $lang, $channel, $voice): array {
            $reply = trim($reply);
            if ($voice) {
                $reply = self::stripEmojisForVoice($reply);
                $reply = self::stripMarkdownForVoice($reply);
            }
            if ($reply === '') {
                $reply = 'Je suis Keyna de Paisible Fly. Dites-moi si vous voulez un rendez-vous, une bourse, un visa, un voyage ou un passeport.';
            }
            return [
                'success' => true,
                'agent_id' => $agentId,
                'reply' => $reply,
                'ui' => [
                    'buttons' => $buttons,
                    'ask_human' => true,
                    'handoff' => false,
                ],
                'offline' => true,
                'language' => $lang,
                'channel' => $channel,
            ];
        };

        $mainButtons = [
            ['label' => 'Rendez-vous', 'action' => 'open_url', 'url' => 'https://paisiblefly.com/rendez-vous'],
            ['label' => 'Bourse', 'action' => 'open_url', 'url' => 'https://paisiblefly.com/formulaire-bourse.php'],
            ['label' => 'Voyage', 'action' => 'open_url', 'url' => 'https://paisiblefly.com/reservez-voyage'],
            ['label' => 'Contact', 'action' => 'open_url', 'url' => 'https://paisiblefly.com/contacts'],
        ];

        if ($user === '') {
            return $pack(
                $voice
                    ? 'Bonjour, je suis Keyna, conseillère chez Paisible Fly. Dites-moi ce dont vous avez besoin.'
                    : "Bonjour, je suis Keyna, conseillère chez Paisible Fly - Agency.\n\nDites-moi ce dont vous avez besoin, je vous oriente.",
                $mainButtons
            );
        }

        /* URL publicitaire connue → décrire l’offre sans LLM */
        $pubHit = self::matchOfferByPubUrl($user, $offers, null);
        if (is_array($pubHit) && !empty($pubHit['offer'])) {
            $off = $pubHit['offer'];
            $title = trim((string) ($pubHit['title'] ?? ''));
            $code = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
            $body = trim((string) ($off['text'] ?? ''));
            if (function_exists('mb_strlen') && mb_strlen($body, 'UTF-8') > 700) {
                $body = mb_substr($body, 0, 700, 'UTF-8') . '…';
            }
            $reply = 'Suite à notre publication sur ' . ($pubHit['platform'] ?? 'nos réseaux')
                . ($title !== '' ? (', voici l’offre « ' . $title . ' »') : '')
                . ($code !== '' ? (' (code ' . $code . ')') : '') . ".\n\n"
                . ($body !== '' ? $body . "\n\n" : '')
                . 'Je peux vous orienter pour la suite (rendez-vous, dossier, voyage…).';
            $btns = [];
            $btnL = trim((string) ($off['button_label'] ?? ''));
            $btnU = trim((string) ($off['button_url'] ?? ''));
            if ($btnL !== '' && $btnU !== '') {
                $btns[] = ['label' => $btnL, 'action' => 'open_url', 'url' => $btnU];
            }
            $btns = array_merge($btns, $mainButtons);
            return $pack($reply, array_slice($btns, 0, 5));
        }

        $qFold = self::foldSearchText($user);
        $tokens = self::knowledgeSearchTokens($user);

        /* Salutations */
        if ((bool) preg_match('/^(bonjour|bonsoir|salut|hello|hi|hey|good\s+(morning|afternoon|evening)|salaam|salam|bjr|bsr)([\s!,.?]|$)/ui', $user)
            || (bool) preg_match('/^(bonjour|bonsoir|salut|hello|hi)[\s!.?]*$/ui', $user)
        ) {
            $welcome = trim((string) ($d['welcome_message'] ?? ''));
            if ($welcome === '') {
                $welcome = 'Bonjour, je suis Keyna, conseillère chez Paisible Fly - Agency. Dites-moi ce dont vous avez besoin.';
            }
            $reply = $welcome . ($voice
                ? ' Rendez-vous, bourse, visa, voyage ou passeport — on peut voir ça tout de suite.'
                : "\n\nRendez-vous, bourse, visa, voyage ou passeport : dites-moi simplement ce qui vous amène.");
            return $pack($reply, $mainButtons);
        }

        /* Coordonnées / horaires */
        if ((bool) preg_match('/\b(horaire|horaires|ouvert|ouverture|fermeture|adresse|ou\s+etes|où\s+êtes|localis|telephone|téléphone|whatsapp|joindre|e-?mail|email|contact)\b/ui', $user)) {
            $reply = "Voici nos coordonnées Paisible Fly – Agency :\n"
                . "Adresse : Avenue Lokolela n°110, Immeuble Voici l’homme, 2ème niveau, avenue Prince Kasa-Vubu, Kinshasa.\n"
                . "Téléphone : +243 84 444 4486\n"
                . "Horaires : lun–ven 08 h 00–16 h 30 ; sam 09 h 00–13 h 30 ; dimanche fermé.\n"
                . "E-mail : support@paisiblefly.com · infos@paisiblefly.com\n"
                . "WhatsApp : https://wa.me/12063363900";
            $addrImgs = self::agencyAddressImageUrls();
            $addrBtns = [];
            $addrLabs = ['Photo du bureau', 'Plan d’accès'];
            foreach ($addrImgs as $ai => $addrImg) {
                $addrBtns[] = [
                    'label' => (string) ($addrLabs[$ai] ?? 'Photo adresse'),
                    'action' => 'show_image',
                    'url' => $addrImg,
                    'image' => $addrImg,
                ];
            }
            $addrBtns[] = ['label' => 'Contact', 'action' => 'open_url', 'url' => 'https://paisiblefly.com/contacts'];
            $addrBtns[] = ['label' => 'Rendez-vous', 'action' => 'open_url', 'url' => 'https://paisiblefly.com/rendez-vous'];
            return $pack($reply, $addrBtns);
        }

        /* Intents pages officielles (priorité haute) */
        $intentMap = [
            ['re' => '/\b(rendez[- ]?vous|rdv|appointment)\b/ui', 'id' => 'rendez-vous',
                'intro' => 'Pour prendre rendez-vous avec Paisible Fly, utilisez notre page officielle :'],
            ['re' => '/\b(annul(er|ation).*rdv|annul(er|ation).*rendez|reporter\s+rdv)\b/ui', 'id' => 'annulation-rendez-vous',
                'intro' => 'Pour annuler ou reporter un rendez-vous :'],
            ['re' => '/\b(bourse|étudier|etudier|scholarship|candidature\s+bourse)\b/ui', 'id' => 'formulaire-bourse',
                'intro' => 'Pour postuler à une bourse via Paisible Fly :'],
            ['re' => '/\b(résultat|resultat).*(bourse|dossier)|v[eé]rification\s+[eé]tudiant\b/ui', 'id' => 'verification-etudiant',
                'intro' => 'Pour vérifier un résultat / dossier étudiant :'],
            ['re' => '/\b(visa|immigration|migrer|immigr)\b/ui', 'id' => 'immigration',
                'intro' => 'Pour l’immigration et les visas, voici la page dédiée :'],
            ['re' => '/\b(passeport|passport)\b/ui', 'id' => 'passeport',
                'intro' => 'Pour les formalités passeport (Basic, Standard, Premium) :'],
            ['re' => '/\b(voyage|r[eé]serv(er|ation)|billet|h[oô]tel)\b/ui', 'id' => 'reservez-voyage',
                'intro' => 'Pour réserver un voyage :'],
            ['re' => '/\b(nif|imp[oô]t|fiscal)\b/ui', 'id' => 'nif',
                'intro' => 'Pour une demande NIF :'],
            ['re' => '/\b(assurance|assurances)\b/ui', 'id' => 'assurances',
                'intro' => 'Pour les assurances :'],
            ['re' => '/\b(fret|cargo|transfert|envoi)\b/ui', 'id' => 'fret-transfert',
                'intro' => 'Pour le fret et les transferts :'],
            ['re' => '/\b(destination|destinations|pays)\b/ui', 'id' => 'nos-destinations',
                'intro' => 'Voici nos destinations :'],
        ];
        $pagesById = [];
        foreach (self::officialPages() as $p) {
            $pagesById[(string) $p['id']] = $p;
        }
        foreach ($intentMap as $it) {
            if (!(bool) preg_match($it['re'], $user)) {
                continue;
            }
            $p = $pagesById[$it['id']] ?? null;
            if (!is_array($p)) {
                continue;
            }
            $url = (string) $p['url'];
            $title = (string) $p['title'];
            $reply = $voice
                ? ($it['intro'] . ' ' . $title . '. Le lien est ' . $url . '.')
                : ($it['intro'] . "\n" . $title . ' → ' . $url);
            return $pack($reply, [
                ['label' => $title, 'action' => 'open_url', 'url' => $url],
            ]);
        }

        /* Meilleure offre / service / fiche KB / page */
        $best = ['score' => 0, 'kind' => '', 'title' => '', 'body' => '', 'url' => '', 'btn_label' => '', 'btn_url' => ''];

        foreach ($offers as $i => $off) {
            if (!is_array($off)) {
                continue;
            }
            $text = trim((string) ($off['text'] ?? ''));
            $code = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
            $first = $text;
            if (function_exists('mb_strpos')) {
                $nl = mb_strpos($text, "\n", 0, 'UTF-8');
                if ($nl !== false) {
                    $first = trim(mb_substr($text, 0, (int) $nl, 'UTF-8'));
                }
            }
            $title = ($code !== '' ? $code . ' — ' : '') . ($first !== '' ? $first : ('Offre ' . ($i + 1)));
            $pubs = self::normalizePubUrls($off['pub_urls'] ?? ($off['url_pub'] ?? ''));
            $hay = $title . ' ' . $code . ' ' . $text . ' ' . implode(' ', $pubs);
            $score = self::scoreByTitleKeywords($title, $hay, $qFold, $tokens);
            if ($code !== '' && $qFold !== '' && strpos($qFold, self::foldSearchText($code)) !== false) {
                $score += 80;
            }
            if ($score > (int) $best['score']) {
                $body = $text;
                if (function_exists('mb_strlen') && mb_strlen($body, 'UTF-8') > 650) {
                    $body = mb_substr($body, 0, 650, 'UTF-8') . '…';
                }
                $best = [
                    'score' => $score,
                    'kind' => 'offer',
                    'title' => $title,
                    'body' => $body,
                    'url' => '',
                    'btn_label' => trim((string) ($off['button_label'] ?? 'Voir l’offre')),
                    'btn_url' => trim((string) ($off['button_url'] ?? '')),
                ];
            }
        }

        foreach ($services as $i => $svc) {
            if (!is_array($svc)) {
                continue;
            }
            $label = trim((string) ($svc['label'] ?? ('Service ' . ($i + 1))));
            $text = trim((string) ($svc['text'] ?? ''));
            $score = self::scoreByTitleKeywords($label, $text, $qFold, $tokens);
            if ($score > (int) $best['score']) {
                $body = $text;
                if (function_exists('mb_strlen') && mb_strlen($body, 'UTF-8') > 650) {
                    $body = mb_substr($body, 0, 650, 'UTF-8') . '…';
                }
                $best = [
                    'score' => $score,
                    'kind' => 'service',
                    'title' => $label,
                    'body' => $body,
                    'url' => trim((string) ($svc['url'] ?? '')),
                    'btn_label' => $label,
                    'btn_url' => trim((string) ($svc['url'] ?? $svc['button_url'] ?? '')),
                ];
            }
        }

        $entries = self::normalizeKnowledgeEntries($d['knowledge_entries'] ?? []);
        foreach ($entries as $e) {
            if (!is_array($e)) {
                continue;
            }
            $title = trim((string) ($e['title'] ?? ''));
            $body = trim((string) ($e['body'] ?? ''));
            if ($body === '') {
                continue;
            }
            $score = self::scoreByTitleKeywords($title, $body, $qFold, $tokens);
            if ($score > (int) $best['score']) {
                $clip = $body;
                if (function_exists('mb_strlen') && mb_strlen($clip, 'UTF-8') > 700) {
                    $clip = mb_substr($clip, 0, 700, 'UTF-8') . '…';
                }
                $best = [
                    'score' => $score,
                    'kind' => 'kb',
                    'title' => $title !== '' ? $title : 'Information',
                    'body' => $clip,
                    'url' => '',
                    'btn_label' => '',
                    'btn_url' => '',
                ];
            }
        }

        foreach (self::officialPages() as $p) {
            $title = (string) ($p['title'] ?? '');
            $kw = implode(' ', is_array($p['keywords'] ?? null) ? $p['keywords'] : []);
            $score = self::scoreByTitleKeywords($title, $kw, $qFold, $tokens);
            if ($score > (int) $best['score']) {
                $best = [
                    'score' => $score,
                    'kind' => 'page',
                    'title' => $title,
                    'body' => '',
                    'url' => (string) ($p['url'] ?? ''),
                    'btn_label' => $title,
                    'btn_url' => (string) ($p['url'] ?? ''),
                ];
            }
        }

        if ((int) $best['score'] >= 18) {
            $btns = [];
            if ($best['btn_url'] !== '') {
                $btns[] = [
                    'label' => $best['btn_label'] !== '' ? $best['btn_label'] : 'Ouvrir',
                    'action' => 'open_url',
                    'url' => $best['btn_url'],
                ];
            } elseif ($best['url'] !== '') {
                $btns[] = ['label' => $best['title'], 'action' => 'open_url', 'url' => $best['url']];
            }
            $btns = array_merge($btns, $mainButtons);
            if ($best['kind'] === 'page') {
                $reply = $voice
                    ? ('Pour « ' . $best['title'] . ' », consultez ' . $best['url'] . '. Autre chose ?')
                    : ("Voici la page officielle « {$best['title']} » :\n{$best['url']}\n\nDites-moi si vous voulez autre chose (RDV, bourse, voyage…).");
            } else {
                $reply = 'Voici ce qui correspond le mieux à votre demande'
                    . ($best['title'] !== '' ? (' — ' . $best['title']) : '') . " :\n\n"
                    . ($best['body'] !== '' ? $best['body'] : 'Plus de détails sur notre site.')
                    . ($voice ? ' Souhaitez-vous un rendez-vous ou un autre service ?' : "\n\nSouhaitez-vous un rendez-vous ou un autre service ?");
            }
            return $pack($reply, array_slice($btns, 0, 5));
        }

        /* Défaut : menu d’orientation (toujours une réponse) */
        $reply = $voice
            ? 'Je suis Keyna de Paisible Fly. Je peux vous aider pour un rendez-vous, une bourse, un visa, un voyage ou un passeport. Que souhaitez-vous ?'
            : "Je suis Keyna de Paisible Fly – Agency.\n\n"
                . "Je peux vous orienter vers :\n"
                . "• Rendez-vous : https://paisiblefly.com/rendez-vous\n"
                . "• Bourse : https://paisiblefly.com/formulaire-bourse.php\n"
                . "• Voyage : https://paisiblefly.com/reservez-voyage\n"
                . "• Immigration / visa : https://paisiblefly.com/immigration\n"
                . "• Contact : https://paisiblefly.com/contacts\n\n"
                . "Précisez votre besoin (pays, service, code dossier…) et je vous guide.";
        return $pack($reply, $mainButtons);
    }

    /**
     * Parcours « Nos Services » — boutons interactifs.
     *
     * @param list<array<string,mixed>> $offers
     * @param list<array{role?:string,content?:string}> $history
     * @return array<string,mixed>|null
     */
    public static function tryServicesFlow(string $userText, array $offers, array $history, string $channel = 'chat'): ?array
    {
        $user = trim($userText);
        if ($user === '') {
            return null;
        }
        $voice = in_array(strtolower($channel), ['voice_call', 'voice', 'call'], true);
        $token = '';
        if (preg_match('/\[WA_BTN:(svc_[a-z0-9_]+)\]/i', $user, $wm)) {
            $token = strtolower(trim($wm[1]));
        } elseif (preg_match('/^(svc_[a-z0-9_]+)$/i', $user, $bm)) {
            $token = strtolower(trim($bm[1]));
        } else {
            $token = self::serviceClickToken($user);
        }

        if ($token === 'svc_passeport'
            || (bool) preg_match('/^assistance\s+passeport\b/ui', $user)
            || (bool) preg_match('/\bsvc_passeport\b/ui', $user)) {
            return self::servicesPasseportReply($voice);
        }
        $openLinks = [
            'svc_go_basic' => ['Remplir Formulaire', 'https://paisiblefly.com/passeport-basic'],
            'svc_go_std' => ['Remplir Formulaire', 'https://paisiblefly.com/passeport-standard'],
            'svc_go_prem' => ['Remplir Formulaire', 'https://paisiblefly.com/passeport-premium'],
            'svc_go_cred' => ['Remplir Formulaire', 'https://paisiblefly.com/passeport-credit'],
            'svc_go_nif' => ['Demande NIF', 'https://paisiblefly.com/nif'],
            'svc_go_find' => ['Recherche NIF', 'https://paisiblefly.com/recherche-nif'],
        ];
        if (isset($openLinks[$token])) {
            $lab = $openLinks[$token][0];
            $url = $openLinks[$token][1];
            return [
                'reply' => $lab,
                'ui' => [
                    'buttons' => [
                        ['label' => $lab, 'url' => $url, 'action' => 'link'],
                    ],
                    'ask_human' => false,
                    'handoff' => false,
                ],
            ];
        }
        if ($token === 'svc_pp_basic' || $token === 'svc_pp_standard' || $token === 'svc_pp_premium' || $token === 'svc_pp_credit') {
            return self::servicesPasseportFormulaReply($token, $voice);
        }
        if ($token === 'svc_pp_more') {
            return self::servicesPasseportMore($voice);
        }
        if ($token === 'svc_pp_diff') {
            return self::servicesPasseportDiff($voice);
        }
        if ($token === 'svc_visa'
            || (bool) preg_match('/^assistance\s+visa\b/ui', $user)
            || (bool) preg_match('/\bsvc_visa\b/ui', $user)) {
            return self::destinationCategoryMenu($voice);
        }
        if ($token === 'svc_immigration' || (bool) preg_match('/\bsvc_immigration\b/ui', $user)) {
            return self::servicesImmigrationMenu($voice);
        }
        if ($token === 'svc_imm_dv') {
            return self::servicesSimpleLinkReply(
                'DV Lottery',
                "La DV Lottery (loterie de visas américains) est l’un de nos services d’immigration.\n"
                . "Je peux vous orienter vers la page officielle et un conseiller.",
                'https://paisiblefly.com/immigration',
                'Immigration',
                $voice
            );
        }
        if ($token === 'svc_imm_express') {
            return self::servicesSimpleLinkReply(
                'Entrée Express Canada',
                "Entrée Express Canada : programme d’immigration économique canadien.\n"
                . "Consultez notre page Immigration pour les modalités, ou prenez rendez-vous.",
                'https://paisiblefly.com/immigration',
                'Immigration',
                $voice
            );
        }
        if ($token === 'svc_resa' || (bool) preg_match('/\bsvc_resa\b/ui', $user)) {
            return self::servicesReservationMenu($voice);
        }
        if ($token === 'svc_resa_hotel') {
            return self::servicesSimpleLinkReply(
                'Hôtel',
                "Réservation d’hôtel : je vous oriente vers notre page de réservation voyage / assistance.",
                'https://paisiblefly.com/reservez-voyage',
                'Réserver',
                $voice
            );
        }
        if ($token === 'svc_resa_avion') {
            return self::servicesSimpleLinkReply(
                'Billet d’avion',
                "Réservation de billet d’avion : je vous oriente vers notre page de réservation voyage.",
                'https://paisiblefly.com/reservez-voyage',
                'Réserver',
                $voice
            );
        }
        if ($token === 'svc_fret'
            || (bool) preg_match('/\bsvc_fret\b/ui', $user)
            || (bool) preg_match('/\bfreet\b|\bfret\s*&?\s*transferts?\b/ui', $user)) {
            return self::servicesFretReply($voice);
        }
        if ($token === 'svc_jeu' || (bool) preg_match('/\bsvc_jeu\b/ui', $user)) {
            return self::servicesJeuReply($voice);
        }
        if ($token === 'svc_boutique' || (bool) preg_match('/\bsvc_boutique\b/ui', $user)) {
            return self::servicesBoutiqueReply($voice);
        }
        if ($token === 'svc_more1') {
            return self::servicesMoreMenu(1, $voice);
        }
        if ($token === 'svc_more2') {
            return self::servicesMoreMenu(2, $voice);
        }

        if ($token === 'svc_menu' || self::userAsksServicesMenu($user)) {
            return self::servicesMainMenu($voice);
        }
        return null;
    }

    /**
     * Clic sur un bouton de bloc : le libellé entier, ou la dernière ligne courte.
     * Un ancien texte qui cite « nos services » ne compte pas.
     */
    public static function serviceClickToken(string $userText): string
    {
        $t = trim($userText);
        if ($t === '') {
            return '';
        }
        $t = trim((string) (preg_replace('/\[WA_BTN:[^\]]*\]/iu', '', $t) ?? $t));
        $lines = preg_split('/\R/u', $t) ?: array();
        $cands = array();
        if ($t !== '') {
            $cands[] = $t;
        }
        $last = trim((string) (end($lines) ?: ''));
        $lastLen = function_exists('mb_strlen') ? mb_strlen($last, 'UTF-8') : strlen($last);
        if ($last !== '' && $last !== $t && $lastLen <= 32) {
            $cands[] = $last;
        }
        $map = array(
            'assistance passeport' => 'svc_passeport',
            'assistance visa' => 'svc_visa',
            'immigration' => 'svc_immigration',
            'reservations' => 'svc_resa',
            'fret & transfert' => 'svc_fret',
            'fret et transfert' => 'svc_fret',
            'jeu concours' => 'svc_jeu',
            'boutique' => 'svc_boutique',
            'basic' => 'svc_pp_basic',
            'standard' => 'svc_pp_standard',
            'premium' => 'svc_pp_premium',
            'a credit' => 'svc_pp_credit',
            'savoir la difference' => 'svc_pp_diff',
            'demande nif' => 'svc_go_nif',
            'recherche nif' => 'svc_go_find',
        );
        foreach ($cands as $cand) {
            $key = self::foldButtonLabel($cand);
            if (isset($map[$key])) {
                return $map[$key];
            }
        }
        return '';
    }

    private static function foldButtonLabel(string $label): string
    {
        $s = function_exists('mb_strtolower') ? mb_strtolower(trim($label), 'UTF-8') : strtolower(trim($label));
        $s = strtr($s, array(
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c',
        ));
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        return trim($s);
    }

    public static function userAsksServicesMenu(string $userText): bool
    {
        $t = trim($userText);
        if ($t === '') {
            return false;
        }
        if (preg_match('/\[WA_BTN:(?!svc_menu\b)[^\]]+\]/i', $t)) {
            return false;
        }
        if (self::serviceClickToken($t) !== '') {
            return false;
        }
        return (bool) preg_match(
            '/\b(nos\s+services|vos\s+services|quels?\s+(sont\s+)?(vos|les)\s+services'
            . '|liste\s+des\s+services|services\s+(propos[eé]s|disponibles)'
            . '|que\s+proposez[- ]vous|vous\s+faites\s+quoi)\b/ui',
            $t
        );
    }

    public static function userAsksAgencyAddress(string $userText): bool
    {
        $t = trim($userText);
        if ($t === '') {
            return false;
        }
        if (preg_match('/\[WA_BTN:/i', $t)) {
            return false;
        }
        return (bool) preg_match(
            '/\b(adresse|localisation|localiser|o[uù]\s+(etes|êtes|se\s+trouve|trouvez|situez|etes[- ]vous)'
            . '|ou\s+(etes|êtes|se\s+trouve|trouvez|etes[- ]vous)'
            . '|votre\s+adresse|notre\s+adresse|l[\'’ ]?adresse'
            . '|c[\'’ ]?est\s+o[uù]|c\s+ou\b|vous\s+[eê]tes\s+o[uù]|trouve[rz]\s+(l[\'’])?agence'
            . '|si[eè]ge|office|location|kinshasa\s+(adresse|bureau)'
            . '|o[uù]\s+est\s+(l[\'’]?agence|votre\s+agence|le\s+bureau|paisible)'
            . '|comment\s+(vous\s+)?(trouver|venir)|venir\s+(chez\s+vous|au\s+bureau)'
            . '|photo\s+du\s+bureau|image\s+du\s+bureau|affiche\s+(de\s+l[\'’])?adresse'
            . '|lokolela|voici\s+l[\'’]?homme'
            . '|plan\s+d[\'’]?acc[eè]s|immatric\s+voici)\b/ui',
            $t
        );
    }

    /** Question surtout sur l’adresse (pas visa / passeport / offre). */
    public static function userAsksAgencyAddressOnly(string $userText): bool
    {
        if (!self::userAsksAgencyAddress($userText)) {
            return false;
        }
        $t = trim($userText);
        if (preg_match(
            '/\b(visa|passeport|passport|bourse|immigration|offre|tarif|prix|fret|lottery|express\s+entry|nif|formulaire|destination)\b/ui',
            $t
        )) {
            return false;
        }
        return true;
    }

    public static function agencyHoursText(): string
    {
        return "Horaires :\n"
            . "• Lundi – vendredi : 08 h 00 – 16 h 30\n"
            . "• Samedi : 09 h 00 – 13 h 30\n"
            . "• Dimanche : fermé";
    }

    public static function ensureAddressHoursInReply(string $reply, string $userText): string
    {
        $reply = trim($reply);
        if ($reply === '') {
            return $reply;
        }
        if (!self::userAsksAgencyAddress($userText) && !self::replyLooksLikeAgencyAddress($reply)) {
            return $reply;
        }
        if (preg_match('/horaire|08\s*h|16\s*h\s*30|lundi\s*[–-]\s*vendredi/ui', $reply)) {
            return $reply;
        }
        return rtrim($reply) . "\n\n" . self::agencyHoursText();
    }

    /**
     * Adresse Kinshasa : texte + affiche (show_image) + bouton RDV.
     *
     * @return array<string,mixed>|null
     */
    public static function tryAddressFlow(string $userText, string $channel = 'chat'): ?array
    {
        if (!self::userAsksAgencyAddressOnly($userText)) {
            return null;
        }
        $voice = ($channel === 'voice_call' || $channel === 'voice');
        $imgs = self::agencyAddressImageUrls();
        $img = (string) ($imgs[0] ?? self::agencyAddressImageUrl());
        $reply = "📍 *Notre adresse à Kinshasa*\n\n"
            . "110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau,\n"
            . "Q/ De la paix, commune de Kinshasa.\n\n"
            . "Repères : Pont Gabi & Stade des Martyrs (avenue Prince Kasa-Vubu).\n\n"
            . self::agencyHoursText() . "\n\n"
            . "📞 WhatsApp : +1 206 336 3900\n"
            . "☎ Fixe : +243 84 444 4486\n"
            . "✉ infos@paisiblefly.com\n\n"
            . "Je vous envoie aussi la photo du bureau. Vous pouvez prendre rendez-vous via le bouton ci-dessous.";
        if ($voice) {
            $reply = 'Notre bureau est à Kinshasa, 110 avenue Lokolela, Immeuble Voici l’homme, deuxième niveau, '
                . 'quartier de la Paix. Repères : Pont Gabi et Stade des Martyrs. '
                . 'Ouvert du lundi au vendredi de 8 heures à 16 heures 30, samedi de 9 heures à 13 heures 30. '
                . 'Vous trouverez le bouton pour prendre rendez-vous dans le chat.';
        }
        $imgBtns = [];
        $labels = ['Photo du bureau', 'Plan d’accès'];
        foreach ($imgs as $i => $u) {
            $u = trim((string) $u);
            if ($u === '') {
                continue;
            }
            $imgBtns[] = [
                'label' => (string) ($labels[$i] ?? 'Photo adresse'),
                'url' => $u,
                'action' => 'show_image',
                'image' => $u,
            ];
        }
        $imgBtns[] = ['label' => 'Prendre RDV', 'url' => 'https://paisiblefly.com/rendez-vous', 'action' => 'form_rdv'];
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => $imgBtns,
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesMainMenu(bool $voice): array
    {
        $reply = "Présentation de nos services Paisible Fly – Agency :\n\n"
            . "Nous accompagnons les voyageurs et les familles pour les démarches de "
            . "passeport, visa, immigration, réservations (hôtel / billet d’avion), "
            . "le fret et le transfert, le jeu concours et la boutique.\n\n"
            . "Voici nos options\n"
            . "1. Assistance Passeport\n"
            . "2. Assistance Visa\n"
            . "3. Immigration\n"
            . "4. Réservations\n"
            . "5. Fret & Transfert\n"
            . "6. Jeu Concours\n"
            . "7. Boutique";
        if ($voice) {
            $reply = 'Voici nos services : assistance passeport, assistance visa, immigration, '
                . 'réservations, fret et transfert, jeu concours et boutique. Dites le service qui vous intéresse.';
        }
        $poster = 'https://paisiblefly.com/nos-services.jpg';
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    [
                        'label' => 'Nos services',
                        'action' => 'show_image',
                        'url' => $poster,
                        'image' => $poster,
                    ],
                    ['label' => 'Assistance Passeport', 'action' => 'svc_passeport', 'id' => 'svc_passeport', 'url' => ''],
                    ['label' => 'Assistance Visa', 'action' => 'svc_visa', 'id' => 'svc_visa', 'url' => ''],
                    ['label' => 'Autres', 'action' => 'svc_more1', 'id' => 'svc_more1', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
                'grouped_detail' => 'services',
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesMoreMenu(int $step, bool $voice): array
    {
        if ($step === 2) {
            $reply = "Nous poursuivons la liste de nos services. Sélectionnez celui qui retient votre attention.";
            $buttons = [
                ['label' => 'Fret & Transfert', 'action' => 'svc_fret', 'id' => 'svc_fret', 'url' => ''],
                ['label' => 'Jeu Concours', 'action' => 'svc_jeu', 'id' => 'svc_jeu', 'url' => ''],
                ['label' => 'Boutique', 'action' => 'svc_boutique', 'id' => 'svc_boutique', 'url' => ''],
            ];
        } else {
            $reply = "Voici la suite de nos services. Touchez le bouton qui correspond à votre besoin.";
            $buttons = [
                ['label' => 'Immigration', 'action' => 'svc_immigration', 'id' => 'svc_immigration', 'url' => ''],
                ['label' => 'Réservations', 'action' => 'svc_resa', 'id' => 'svc_resa', 'url' => ''],
                ['label' => 'Autres', 'action' => 'svc_more2', 'id' => 'svc_more2', 'url' => ''],
            ];
        }
        if ($voice) {
            $reply = $step === 2
                ? 'La suite : fret et transfert, jeu concours, ou boutique.'
                : 'La suite : immigration, réservations, puis les autres services.';
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => $buttons,
                'ask_human' => false,
                'handoff' => false,
                'grouped_detail' => 'services',
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesJeuReply(bool $voice): array
    {
        return self::servicesSimpleLinkReply(
            'Jeu Concours',
            "Le jeu concours Paisible Fly vous permet de participer à nos tirages.\n"
            . "Ouvrez la page pour découvrir les modalités et vous inscrire.",
            'https://paisiblefly.com/tombola-visa',
            'Jeu Concours',
            $voice
        );
    }

    /** @return array<string,mixed> */
    private static function servicesBoutiqueReply(bool $voice): array
    {
        $reply = "Boutique — Paisible Fly\n\n"
            . "Notre boutique regroupe les articles et offres proposés par l’agence.\n"
            . "Dites-nous ce que vous cherchez, ou prenez rendez-vous pour être guidé.";
        if ($voice) {
            $reply = 'Pour la boutique, dites-nous ce que vous cherchez ou prenez rendez-vous.';
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'Rendez-vous', 'url' => 'https://paisiblefly.com/rendez-vous', 'action' => 'form_rdv'],
                    ['label' => 'Contact', 'url' => 'https://paisiblefly.com/contacts', 'action' => 'link'],
                    ['label' => 'Nos services', 'action' => 'svc_menu', 'id' => 'svc_menu', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesPasseportReply(bool $voice): array
    {
        $reply = "Merci de nous avoir écrit. Paisible Fly Agency peut accélérer l’obtention de votre passeport.\n"
            . "Voici les formules proposées :\n"
            . "- Basic : 230 \$ — délai de 15 jours\n"
            . "- Standard : 170 \$ — délai de 30 jours\n"
            . "- Premium : 300 \$ — délai de 3 à 5 jours\n"
            . "- À crédit : 200 \$ — règlement en plusieurs versements. Le délai prévu est de 20 jours, "
            . "et le paiement peut aussi intervenir jusqu’à un mois plus tard, selon vos revenus.\n\n"
            . "⚠️ Le NIF émis par notre agence est requis avant d’ouvrir un formulaire. "
            . "Choisissez une formule pour en voir le détail, puis lancez d’abord la demande de NIF. Je reste disponible.";
        if ($voice) {
            $reply = 'Pour le passeport : Basic 230 dollars en 15 jours, Standard 170 dollars en 30 jours, '
                . 'Premium 300 dollars en 3 à 5 jours, et à crédit 200 dollars en 20 jours, payable en plusieurs fois. '
                . 'Commencez toujours par le NIF. Dites la formule.';
        }
        $poster = 'https://paisiblefly.com/passeport.jpeg';
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'Passeport', 'action' => 'show_image', 'url' => $poster, 'image' => $poster],
                    ['label' => 'Basic', 'action' => 'svc_pp_basic', 'id' => 'svc_pp_basic', 'url' => ''],
                    ['label' => 'Standard', 'action' => 'svc_pp_standard', 'id' => 'svc_pp_standard', 'url' => ''],
                    ['label' => 'Autres', 'action' => 'svc_pp_more', 'id' => 'svc_pp_more', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
                'grouped_detail' => 'services',
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesPasseportMore(bool $voice): array
    {
        $reply = "Les autres formules sont juste en dessous. Choisissez la touche qui vous convient.";
        if ($voice) {
            $reply = 'Les autres formules : Premium, à crédit, ou une note qui compare les quatre formules.';
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'Premium', 'action' => 'svc_pp_premium', 'id' => 'svc_pp_premium', 'url' => ''],
                    ['label' => 'À crédit', 'action' => 'svc_pp_credit', 'id' => 'svc_pp_credit', 'url' => ''],
                    ['label' => 'Savoir la différence', 'action' => 'svc_pp_diff', 'id' => 'svc_pp_diff', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesPasseportDiff(bool $voice): array
    {
        $reply = "Note — ce qui distingue chaque formule de passeport :\n\n"
            . "1. Formule Basic\n"
            . "Passeport ordinaire, identique à celui remis à tout citoyen congolais. "
            . "L’écart avec les autres formules tient au délai : 15 jours.\n\n"
            . "2. Formule Standard\n"
            . "Parcours habituel, calé sur les délais courants du Ministère (hors imprévu), soit 30 jours, "
            . "comme annoncé par les autorités congolaises. Accompagnement classique, sans accélération.\n\n"
            . "3. Formule Premium\n"
            . "Le même passeport ordinaire, avec un suivi prioritaire et une procédure plus rapide. "
            . "Obtention en 3 à 5 jours : c’est ce qui le sépare des autres formules.\n\n"
            . "4. Formule à crédit\n"
            . "Offre particulière de Paisible Fly pour rendre le passeport plus accessible. "
            . "Le règlement se fait en plusieurs versements. Si le montant complet n’est pas disponible d’un seul coup, cette formule est adaptée.";
        if ($voice) {
            $reply = 'Basic : passeport ordinaire en 15 jours. Standard : délai habituel de 30 jours. '
                . 'Premium : le même passeport, obtenu en 3 à 5 jours. '
                . 'À crédit : paiement en plusieurs fois, pour celles et ceux qui n’ont pas toute la somme d’un coup.';
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'Basic', 'action' => 'svc_pp_basic', 'id' => 'svc_pp_basic', 'url' => ''],
                    ['label' => 'Standard', 'action' => 'svc_pp_standard', 'id' => 'svc_pp_standard', 'url' => ''],
                    ['label' => 'Autres', 'action' => 'svc_pp_more', 'id' => 'svc_pp_more', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesPasseportFormulaReply(string $token, bool $voice): array
    {
        /* Données officielles page passeport — aucun lien brut dans le texte (boutons seulement). */
        $map = [
            'svc_pp_basic' => [
                'label' => 'Basic',
                'price' => '$230',
                'duree' => '15 jours',
                'includes' => ['Demande NIF', 'Formulaire', 'Suivi avancé', 'Durée 15 jours', 'Retrait'],
                'excludes' => ['Prise photo', 'Suivi élevé'],
                'form' => 'https://paisiblefly.com/passeport-basic',
                'formLabel' => 'Formulaire Basic',
            ],
            'svc_pp_standard' => [
                'label' => 'Standard',
                'price' => '$170',
                'duree' => '30 jours',
                'includes' => ['Demande NIF', 'Formulaire', 'Suivi normal', 'Durée 30 jours'],
                'excludes' => ['Retrait', 'Prise photo', 'Suivi élevé'],
                'form' => 'https://paisiblefly.com/passeport-standard',
                'formLabel' => 'Form. Standard',
            ],
            'svc_pp_premium' => [
                'label' => 'Premium',
                'price' => '$300',
                'duree' => '3 – 5 jours',
                'includes' => ['Demande NIF', 'Formulaire', 'Suivi élevé', 'Durée 3 – 5 jours', 'Retrait', 'Prise photo', 'Déplacement'],
                'excludes' => [],
                'form' => 'https://paisiblefly.com/passeport-premium',
                'formLabel' => 'Form. Premium',
            ],
            'svc_pp_credit' => [
                'label' => 'À crédit',
                'price' => '$200',
                'duree' => '20 jours',
                'includes' => ['Demande NIF', 'Formulaire', 'Suivi normal', 'Durée 20 jours', 'Paiement en plusieurs fois', 'Passage ANR'],
                'excludes' => ['Prise photo', 'Suivi élevé'],
                'form' => 'https://paisiblefly.com/passeport-credit',
                'formLabel' => 'Form. crédit',
            ],
        ];
        $info = $map[$token] ?? $map['svc_pp_standard'];
        $formGo = [
            'svc_pp_basic' => 'svc_go_basic',
            'svc_pp_standard' => 'svc_go_std',
            'svc_pp_premium' => 'svc_go_prem',
            'svc_pp_credit' => 'svc_go_cred',
        ];
        $goForm = $formGo[$token] ?? 'svc_go_std';
        $inc = [];
        foreach ($info['includes'] as $line) {
            $inc[] = '✅ ' . $line;
        }
        $exc = [];
        foreach ($info['excludes'] as $line) {
            $exc[] = '❌ ' . $line;
        }
        $reply = "🛂 Passeport *" . $info['label'] . "* — Paisible Fly\n\n"
            . "💰 Prix : *" . $info['price'] . "*\n"
            . "⏱ Durée : *" . $info['duree'] . "*\n"
            . "📦 Inclus :\n" . implode("\n", $inc) . "\n";
        if ($exc !== []) {
            $reply .= "Non inclus :\n" . implode("\n", $exc) . "\n";
        }
        $reply .= "\n⚠️ *ÉTAPE 1 OBLIGATOIRE — NIF*\n"
            . "Avant tout formulaire " . $info['label'] . ", commencez par le NIF délivré par notre agence.\n"
            . "• Pas encore de NIF → appuyez d’abord sur *Demande NIF*\n"
            . "• NIF déjà obtenu chez nous → ensuite seulement *Remplir Formulaire*\n\n"
            . "Procédure globale : pré-enregistrement → biométrie → paiement → retrait "
            . "(~10 jours ouvrables après traitement).\n\n"
            . "Utilisez les boutons ci-dessous (aucun lien à copier).";
        if ($voice) {
            $reply = 'Formule ' . $info['label'] . ' : ' . $info['price'] . ', durée ' . $info['duree']
                . '. Important : commencez toujours par demander le NIF chez nous avant le formulaire '
                . $info['label'] . '.';
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'Remplir Formulaire', 'action' => $goForm, 'id' => $goForm, 'url' => ''],
                    ['label' => 'Demande NIF', 'action' => 'svc_go_nif', 'id' => 'svc_go_nif', 'url' => ''],
                    ['label' => 'Recherche NIF', 'action' => 'svc_go_find', 'id' => 'svc_go_find', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesImmigrationMenu(bool $voice): array
    {
        $reply = "Immigration — choisissez une option :\n"
            . "1. DV Lottery\n"
            . "2. Entrée Express Canada";
        if ($voice) {
            $reply = 'Pour l’immigration : DV Lottery, ou Entrée Express Canada. Dites votre choix.';
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'DV Lottery', 'action' => 'svc_imm_dv', 'id' => 'svc_imm_dv', 'url' => ''],
                    ['label' => 'Express Canada', 'action' => 'svc_imm_express', 'id' => 'svc_imm_express', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesReservationMenu(bool $voice): array
    {
        $reply = "Réservations — choisissez une option :\n"
            . "1. Hôtel\n"
            . "2. Billet d’avion";
        if ($voice) {
            $reply = 'Pour les réservations : hôtel, ou billet d’avion. Dites votre choix.';
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'Hôtel', 'action' => 'svc_resa_hotel', 'id' => 'svc_resa_hotel', 'url' => ''],
                    ['label' => 'Billet d\'avion', 'action' => 'svc_resa_avion', 'id' => 'svc_resa_avion', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function servicesFretReply(bool $voice): array
    {
        $reply = "Fret & Transfert — Paisible Fly\n\n"
            . "Nous organisons le fret et les transferts liés à vos voyages.\n"
            . "Pour un devis ou les modalités, contactez-nous ou réservez un échange.";
        if ($voice) {
            $reply = 'Pour le fret et transfert, nous pouvons vous accompagner. Souhaitez-vous un rendez-vous ?';
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'Rendez-vous', 'url' => 'https://paisiblefly.com/rendez-vous', 'action' => 'form_rdv'],
                    ['label' => 'Contact', 'url' => 'https://paisiblefly.com/contacts', 'action' => 'link'],
                    ['label' => 'Nos services', 'action' => 'svc_menu', 'id' => 'svc_menu', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function servicesSimpleLinkReply(
        string $title,
        string $reply,
        string $url,
        string $btnLabel,
        bool $voice
    ): array {
        if ($voice) {
            $reply = $title . '. ' . preg_replace('/\s+/u', ' ', $reply);
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => $btnLabel, 'url' => $url, 'action' => 'link'],
                    ['label' => 'Nos services', 'action' => 'svc_menu', 'id' => 'svc_menu', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /**
     * Parcours destinations (catégories site / spéciales) — réponse déterministe.
     * @param list<array<string,mixed>> $offers
     * @param list<array{role?:string,content?:string}> $history
     * @return array<string,mixed>|null
     */
    public static function tryDestinationFlow(string $userText, array $offers, array $history, string $channel = 'chat'): ?array
    {
        $user = trim($userText);
        if ($user === '') {
            return null;
        }
        $voice = in_array(strtolower($channel), ['voice_call', 'voice', 'call'], true);
        $known = self::siteDestinationCountries();
        $lastAsst = self::lastAssistantText($history);
        $histBlob = $lastAsst;
        foreach ($history as $hRow) {
            if (!is_array($hRow) || ($hRow['role'] ?? '') !== 'assistant') {
                continue;
            }
            $histBlob .= "\n" . (string) ($hRow['content'] ?? '');
        }
        $token = '';
        if (preg_match('/\[DEST:(family|list|country|interest):([^\]]+)\]/i', $user, $tm)) {
            $token = strtolower($tm[1]) . ':' . strtolower(trim($tm[2]));
        }
        if (preg_match('/\[WA_BTN:(cat_site|cat_special|cat_limited|interest_[a-z0-9_\-]+)\]/i', $user, $wm)) {
            $btn = strtolower(trim($wm[1]));
            if (strpos($btn, 'interest_') === 0) {
                $token = 'interest:' . substr($btn, 9);
            } elseif ($btn === 'cat_site') {
                $token = 'family:site';
            } elseif ($btn === 'cat_special') {
                $token = 'family:special';
            } elseif ($btn === 'cat_limited') {
                $token = 'family:limited';
            }
        }
        if ($token === '' && preg_match('/^(cat_site|cat_special|cat_limited|interest_[a-z0-9_\-]+)$/i', $user, $bm)) {
            $btn = strtolower(trim($bm[1]));
            if (strpos($btn, 'interest_') === 0) {
                $token = 'interest:' . substr($btn, 9);
            } elseif ($btn === 'cat_site') {
                $token = 'family:site';
            } elseif ($btn === 'cat_special') {
                $token = 'family:special';
            } elseif ($btn === 'cat_limited') {
                $token = 'family:limited';
            }
        }

        $wantsLimited = $token === 'family:limited'
            || (bool) preg_match('/\bcat_limited\b|offres?\s+limit[eé]e?s?|limit[eé]e?s?\s+dans\s+le\s+temps|dest_fam_limited/ui', $user);
        $wantsSpecial = $token === 'family:special' || $token === 'family:sure'
            || (bool) preg_match(
                '/\bcat_special\b|offres?\s+sp[eé]ciales?|autres?\s+offres?'
                . '|(nos|vos|tes)\s+offres\b|quelles?\s+(sont\s+)?(vos|nos|les)\s+offres'
                . '|montre[rz]?(-\s*moi)?\s+(vos|nos|les\s+)?offres|voir\s+(vos|nos|les\s+)?offres'
                . '|liste\s+(de\s+)?(vos|nos|les\s+)?offres|offres\s+disponibles/ui',
                $user
            );
        $wantsSite = $token === 'family:site'
            || (bool) preg_match('/\bcat_site\b|reconnues?\s+(dans|sur)\s+(notre\s+)?site|destinations?\s+du\s+site|nos\s+destinations|nos-destinations|dest_fam_site/ui', $user);

        /* « Ça m’intéresse » avant Autres offres / Nos Destinations (sinon le carrousel se réaffiche). */
        $lastCardsLine = '';
        if (preg_match_all('/\[WA_CARDS:([^\]]+)\]/i', $histBlob, $allCardsHist)) {
            $lastCardsLine = (string) end($allCardsHist[1]);
        }
        $lastCardParts = array_values(array_filter(array_map('trim', preg_split('/[|,]+/', $lastCardsLine) ?: [])));
        $interestId = '';
        if (preg_match('/^interest:(.+)$/i', $token, $im)) {
            $interestId = trim($im[1]);
        } elseif (preg_match('/\binterest_([a-z0-9_\-]+)\b/i', $user, $im2)) {
            $interestId = trim($im2[1]);
        }
        if ($interestId === '' && preg_match('/\[WA_BTN:(\d{1,2})\]/i', $user, $ix) && $lastCardParts !== []) {
            $slot = trim((string) ($lastCardParts[(int) $ix[1]] ?? ''));
            $interestId = preg_replace('/^interest_/i', '', $slot) ?? $slot;
        }
        if ($interestId === '' && self::isOfferInterestClick($user)
            && preg_match_all('/interest_([a-z0-9_\-]+)/i', $histBlob, $im3)) {
            $uniq = [];
            foreach ($im3[1] as $rawId) {
                $n = preg_replace('/(_b|_x|_u\d+|_c\d+)$/i', '', (string) $rawId) ?? $rawId;
                $n = trim((string) $n);
                if ($n !== '') {
                    $uniq[strtolower($n)] = $n;
                }
            }
            if (count($uniq) === 1) {
                $interestId = (string) reset($uniq);
            } elseif (count($lastCardParts) === 1) {
                $interestId = preg_replace('/^interest_/i', '', $lastCardParts[0]) ?? $lastCardParts[0];
            }
        }
        if ($interestId === '' && self::isOfferInterestClick($user) && count($lastCardParts) === 1) {
            $interestId = preg_replace('/^interest_/i', '', $lastCardParts[0]) ?? $lastCardParts[0];
        }
        if ($interestId === '' && self::isOfferInterestClick($user)
            && preg_match('/\b((?:CP|DV|B)-\d{2,5}[-_]\d{2,5})\b/i', $user, $cpm)) {
            $interestId = strtoupper(str_replace('_', '-', (string) $cpm[1]));
        }
        if ($interestId === '' && self::isOfferInterestClick($user)) {
            $picked = [];
            foreach ($offers as $offPick) {
                if (!is_array($offPick)) {
                    continue;
                }
                $codePick = trim((string) ($offPick['promo_code'] ?? $offPick['newsletter_code'] ?? ''));
                $labelPick = self::offerDisplayLabel($offPick);
                if ($codePick !== '' && preg_match('/\b' . preg_quote($codePick, '/') . '\b/i', $user)) {
                    $picked[self::offerStableInterestId($offPick)] = true;
                } elseif ($labelPick !== '' && mb_strlen($labelPick, 'UTF-8') >= 8
                    && preg_match('/' . preg_quote($labelPick, '/') . '/ui', $user)) {
                    $picked[self::offerStableInterestId($offPick)] = true;
                }
            }
            if (count($picked) === 1) {
                $interestId = (string) (array_keys($picked)[0] ?? '');
            }
        }
        if ($interestId !== '') {
            return self::destinationInterestReply($offers, $known, $interestId, $voice);
        }
        if (self::isOfferInterestClick($user)) {
            return [
                'reply' => 'Dites-moi de quelle carte il s’agit (le pays ou le code de l’offre), je vous envoie le détail tout de suite.',
                'ui' => ['buttons' => [], 'ask_human' => false, 'handoff' => false],
            ];
        }
        $wantsListYes = $token === 'list:yes'
            || ((bool) preg_match('/^(oui|yes|ok|affichez?|afficher|vas-y|d[\'’]?accord)\b/ui', $user)
                && (bool) preg_match('/bouquet|liste\s+des\s+pays|offres\s+limit/ui', $lastAsst));
        $wantsListNo = $token === 'list:no'
            || ((bool) preg_match('/^(non|no|pas\s+maintenant)\b/ui', $user)
                && (bool) preg_match('/bouquet|liste\s+des\s+pays/ui', $lastAsst));
        $countryPick = '';
        if (preg_match('/^country:(.+)$/i', $token, $cm)) {
            $countryPick = trim($cm[1]);
        }
        if ($countryPick === '' && preg_match('/\[DEST:country:([^\]]+)\]/i', $user, $cm2)) {
            $countryPick = trim($cm2[1]);
        }
        if ($countryPick === '' && $known !== []) {
            foreach ($known as $c) {
                if (mb_strlen($c, 'UTF-8') >= 4 && preg_match('/\b' . preg_quote($c, '/') . '\b/ui', $user)) {
                    if ((bool) preg_match('/bouquet|liste\s+des\s+pays|offres\s+limit|trois\s+(types|cat[eé]gories)|d[eé]couvrez\s+nos\s+produits/ui', $lastAsst)
                        || (bool) preg_match('/je\s+(veux|choisis|prends)\s+' . preg_quote($c, '/') . '/ui', $user)) {
                        $countryPick = $c;
                        break;
                    }
                }
            }
        }
        if ($countryPick === '' && (bool) preg_match('/(deux|trois)\s+(types|cat[eé]gories)|choisir\s+sur\s+cette\s+liste|2\s+cat[eé]gories/ui', $lastAsst)) {
            if (preg_match('/\b(1|un|premier|premi[eè]re)\b/ui', $user)) {
                $wantsSite = true;
            } elseif (preg_match('/\b(2|deux|deuxi[eè]me)\b/ui', $user)) {
                $wantsSpecial = true;
            }
        }

        if ($countryPick === '' && $known !== []) {
            foreach ($known as $c) {
                if (mb_strlen($c, 'UTF-8') < 4) {
                    continue;
                }
                if (preg_match('/\b' . preg_quote($c, '/') . '\b/ui', $user)) {
                    $countryPick = $c;
                    break;
                }
            }
        }

        if ($wantsListNo) {
            return self::destinationCategoryMenu($voice);
        }

        /* Pays nommé (ex. « offres de la Suisse ») → fiche DESTINATIONS DU SITE uniquement. */
        if ($countryPick !== '') {
            return self::destinationCountryOffersReply($offers, $known, $countryPick, $voice);
        }
        if ($wantsSpecial) {
            return self::destinationSpecialCarousel($offers, $voice, []);
        }
        if ($wantsSite) {
            return self::destinationSiteCarousel($known, $voice);
        }
        /* Ancien bouton « limitées » retiré du menu : renvoyer le choix à 2 options. */
        if ($wantsLimited || $wantsListYes) {
            return self::destinationCategoryMenu($voice);
        }

        if (!self::userAsksDestinationMenu($user)) {
            return null;
        }
        if (self::messageAlreadyNamesCountry($user, $known)) {
            return null;
        }
        return self::destinationCategoryMenu($voice);
    }

    /**
     * Étape 1 — 3 catégories en boutons interactifs WhatsApp.
     *
     * @return array<string,mixed>
     */
    private static function destinationCategoryMenu(bool $voice): array
    {
        $reply = "Nous avons 2 catégories de destinations :\n"
            . "1. Destinations du site\n"
            . "2. Offres Spéciales (visa)\n\n"
            . "Choisissez une catégorie ci-dessous :";
        if ($voice) {
            $reply = 'Nous avons deux catégories. Un : destinations du site. '
                . 'Deux : offres spéciales visa. Dites le numéro.';
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'Destinations du site', 'action' => 'cat_site', 'id' => 'cat_site', 'url' => ''],
                    ['label' => 'Offres Spéciales', 'action' => 'cat_special', 'id' => 'cat_special', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /**
     * @param list<array<string,mixed>> $cards
     * @return array<string,mixed>
     */
    private static function destinationCarouselUi(string $reply, array $cards, array $fallbackButtons = []): array
    {
        $intros = [
            'Découvrez nos produits ici :',
            'Voici les cartes — faites défiler et choisissez :',
            'Je vous affiche nos offres, à vous de cliquer :',
            'Faites glisser pour voir les cartes :',
            'Voilà ce que nous proposons en ce moment :',
        ];
        $intro = $intros[abs((int) sprintf('%u', crc32('carousel|' . date('Y-m-d-H')))) % count($intros)];
        $ui = [
            'buttons' => $fallbackButtons,
            'carousel' => [
                'body' => $intro,
                'cards' => array_values($cards),
            ],
            'ask_human' => false,
            'handoff' => false,
        ];
        $ids = [];
        foreach ($cards as $c) {
            if (!is_array($c)) {
                continue;
            }
            $p = trim((string) ($c['payload'] ?? ''));
            if ($p === '') {
                $cid = trim((string) ($c['id'] ?? ''));
                $p = $cid !== '' ? ('interest_' . preg_replace('/^interest_/i', '', $cid)) : '';
            }
            if ($p !== '') {
                $ids[] = $p;
            }
        }
        if ($ids !== []) {
            $intro .= "\n[WA_CARDS:" . implode('|', $ids) . ']';
        }
        /* Texte court = en-tête du carrousel (comme WhatsApp image 1). */
        return ['reply' => $intro, 'ui' => $ui, 'carousel_note' => $reply];
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @return array<string,mixed>
     */
    private static function destinationSpecialCarousel(array $offers, bool $voice, array $excludeCodes = []): array
    {
        $hits = self::newestOffersFirst(self::specialOffers($offers));
        if ($excludeCodes !== []) {
            $skip = [];
            foreach ($excludeCodes as $ex) {
                $skip[strtoupper(str_replace('_', '-', trim((string) $ex)))] = true;
            }
            $filtered = [];
            foreach ($hits as $off) {
                if (!is_array($off)) {
                    continue;
                }
                $code = strtoupper(str_replace('_', '-', trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''))));
                if ($code !== '' && isset($skip[$code])) {
                    continue;
                }
                $filtered[] = $off;
            }
            $hits = $filtered;
        }
        if ($hits === []) {
            return [
                'reply' => 'Pour le moment, aucune offre enregistrée n’est active. '
                    . 'Souhaitez-vous voir les destinations du site ?',
                'ui' => [
                    'buttons' => [
                        ['label' => 'Destinations du site', 'action' => 'cat_site', 'id' => 'cat_site', 'url' => ''],
                    ],
                    'ask_human' => false,
                    'handoff' => false,
                ],
            ];
        }
        $cards = [];
        $seenPay = [];
        $seenCode = [];
        foreach ($hits as $i => $off) {
            $card = self::offerToCarouselCard($off);
            if ($card === null) {
                continue;
            }
            $code = strtoupper(str_replace('_', '-', trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''))));
            $p = (string) ($card['payload'] ?? '');
            $id = (string) ($card['id'] ?? '');
            $key = $code !== '' ? $code : ($id !== '' ? $id : $p);
            if ($key !== '' && isset($seenCode[$key])) {
                continue;
            }
            if ($p !== '' && isset($seenPay[$p])) {
                continue;
            }
            if ($key !== '') {
                $seenCode[$key] = true;
            }
            if ($p !== '') {
                $seenPay[$p] = true;
            }
            $cards[] = $card;
        }
        $replyOpts = [
            'Voici nos offres de l’agence. Faites glisser gauche/droite et appuyez sur « Ça m’intéresse ».',
            'Je vous sors les cartes de nos offres. Glissez, puis « Ça m’intéresse » sur celle qui vous parle.',
            'Regardez ce que nous avons en ce moment. Choisissez une carte avec « Ça m’intéresse ».',
            'Voici la sélection actuelle. Faites défiler et dites-moi laquelle vous intéresse.',
        ];
        $reply = $replyOpts[abs((int) sprintf('%u', crc32('spec|' . date('Y-m-d-H')))) % count($replyOpts)];
        if ($voice) {
            $reply = 'Voici nos offres. Dites « Ça m’intéresse » après le nom.';
        }
        return self::destinationCarouselUi($reply, $cards);
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @param list<string> $known
     * @return array<string,mixed>
     */
    private static function destinationLimitedCarousel(array $offers, array $known, bool $voice): array
    {
        /* Uniquement début + fin de date (pas de repli texte). */
        $hits = self::newestOffersFirst(self::datedLimitedOffers($offers));
        if ($hits === []) {
            return [
                'reply' => 'Aucune offre avec date de début et date de fin n’est active pour le moment. '
                    . 'Souhaitez-vous les offres spéciales ou les destinations du site ?',
                'ui' => [
                    'buttons' => [
                        ['label' => 'Offres Spéciales', 'action' => 'cat_special', 'id' => 'cat_special', 'url' => ''],
                        ['label' => 'Destinations du site', 'action' => 'cat_site', 'id' => 'cat_site', 'url' => ''],
                    ],
                    'ask_human' => false,
                    'handoff' => false,
                ],
            ];
        }
        $cards = [];
        foreach ($hits as $off) {
            $card = self::offerToCarouselCard($off, $known);
            if ($card !== null) {
                $cards[] = $card;
            }
        }
        $reply = 'Voici nos offres limitées dans le temps (avec dates de début et de fin). '
            . 'Faites glisser gauche/droite et appuyez sur « Ça m’intéresse ».';
        if ($voice) {
            $reply = 'Voici nos offres limitées dans le temps. Dites « Ça m’intéresse » après le nom.';
        }
        return self::destinationCarouselUi($reply, $cards);
    }

    /**
     * Destinations du site uniquement (nos-destinations.php), ordre aléatoire, toutes les fiches.
     *
     * @param list<string> $known
     * @return array<string,mixed>
     */
    private static function destinationSiteCarousel(array $known, bool $voice): array
    {
        $lib = __DIR__ . '/PfKeynaDestinations.php';
        $catalog = [];
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('PfKeynaDestinations', false)) {
                $catalog = PfKeynaDestinations::catalog();
            }
        }
        $catalog = self::shuffleList($catalog);
        /* Toutes les destinations : plusieurs carrousels Meta (max 10 cartes chacun). */
        $cards = [];
        if ($catalog !== []) {
            foreach ($catalog as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $slug = 'site_' . self::destinationSlug($name);
                $title = class_exists('PfKeynaDestinations', false)
                    ? PfKeynaDestinations::carouselTitle($row)
                    : ('Visa Visiteur - ' . mb_strtoupper($name, 'UTF-8'));
                $img = '';
                if (class_exists('PfKeynaDestinations', false)) {
                    $img = PfKeynaDestinations::flagImageUrl($row);
                }
                if ($img === '') {
                    $img = 'https://paisiblefly.com/favicon.png';
                }
                $cards[] = [
                    'id' => $slug,
                    'title' => self::clipCarouselTitle($title),
                    'image' => $img,
                    'payload' => 'interest_' . $slug,
                    'button' => 'Ça m’intéresse',
                ];
            }
        } else {
            foreach (self::shuffleList($known) as $c) {
                $c = trim((string) $c);
                if ($c === '') {
                    continue;
                }
                $slug = 'site_' . self::destinationSlug($c);
                $cards[] = [
                    'id' => $slug,
                    'title' => self::clipCarouselTitle('Visa Visiteur - ' . mb_strtoupper($c, 'UTF-8')),
                    'image' => 'https://paisiblefly.com/favicon.png',
                    'payload' => 'interest_' . $slug,
                    'button' => 'Ça m’intéresse',
                ];
            }
        }
        if ($cards === []) {
            return [
                'reply' => 'Retrouvez toutes les destinations sur notre site : https://paisiblefly.com/nos-destinations',
                'ui' => [
                    'buttons' => [[
                        'label' => 'Nos destinations',
                        'url' => 'https://paisiblefly.com/nos-destinations',
                        'action' => 'link',
                    ]],
                    'ask_human' => false,
                    'handoff' => false,
                ],
            ];
        }
        $n = count($cards);
        $reply = "Voici les {$n} destinations de notre site (nos-destinations.php), en ordre aléatoire. "
            . 'Faites glisser gauche/droite ; s’il y a plusieurs carrousels, continuez pour voir tous les pays.';
        if ($voice) {
            $reply = "Voici les {$n} destinations du site. Dites le pays qui vous intéresse.";
        }
        return self::destinationCarouselUi($reply, $cards);
    }

    /**
     * Identifiant stable d’une carte (code promo, sinon empreinte du contenu).
     *
     * @param array<string,mixed> $off
     */
    private static function offerStableInterestId(array $off): string
    {
        $code = strtoupper(trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? '')));
        $codeKey = preg_replace('/[^A-Z0-9]/', '', $code) ?? '';
        if ($codeKey !== '') {
            return 'p' . strtolower($codeKey);
        }
        $oid = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($off['id'] ?? '')) ?? '';
        $text = trim((string) ($off['text'] ?? ''));
        $img = trim((string) ($off['image_url'] ?? $off['promo_image_url'] ?? $off['newsletter_image_url'] ?? ''));
        return 'h' . substr(sha1($oid . "\n" . $text . "\n" . $img), 0, 14);
    }

    /**
     * @param list<string> $known
     * @return array<string,mixed>|null
     */
    private static function offerToCarouselCard(array $off, array $known = []): ?array
    {
        $id = self::offerStableInterestId($off);
        $title = self::offerDisplayLabel($off);
        $country = $known !== [] ? self::offerCountryLabel($off, $known) : '';
        if ($country !== '') {
            $title = 'Visa Visiteur - ' . mb_strtoupper($country, 'UTF-8');
            $code = trim((string) ($off['promo_code'] ?? ''));
            if ($code !== '') {
                $title .= ' (' . $code . ')';
            }
        }
        $dates = self::offerDateRange($off);
        if ($dates['start'] !== '' && $dates['end'] !== '') {
            $title .= "\nDu " . $dates['start'] . ' au ' . $dates['end'];
        }
        $img = trim((string) ($off['image_url'] ?? $off['promo_image_url'] ?? $off['newsletter_image_url'] ?? ''));
        if ($img === '') {
            $img = 'https://paisiblefly.com/favicon.png';
        } elseif (strpos($img, 'http') !== 0) {
            $img = self::absolutizeMediaUrl($img);
        }
        return [
            'id' => $id,
            'title' => self::clipCarouselTitle($title),
            'image' => $img,
            'payload' => 'interest_' . $id,
            'button' => 'Ça m’intéresse',
        ];
    }

    private static function clipCarouselTitle(string $title): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? $title);
        if (function_exists('mb_substr')) {
            if (mb_strlen($title, 'UTF-8') > 160) {
                $title = rtrim(mb_substr($title, 0, 157, 'UTF-8')) . '…';
            }
        } elseif (strlen($title) > 160) {
            $title = rtrim(substr($title, 0, 157)) . '...';
        }
        return $title !== '' ? $title : 'Offre Paisible Fly';
    }

    /**
     * Boutons collés sous le détail (offre = 2, destination site = 3).
     *
     * @return array<string,mixed>
     */
    private static function destinationDetailUi(string $kind, string $imageUrl, array $off = []): array
    {
        $buttons = [];
        $imageUrl = trim($imageUrl);
        if ($imageUrl !== '') {
            $buttons[] = [
                'label' => 'Affiche',
                'action' => 'show_image',
                'url' => $imageUrl,
                'image' => $imageUrl,
            ];
        }
        $jobCode = strtoupper(str_replace('_', '-', trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''))));
        if (preg_match('/^CP-\d{2,5}-\d{2,5}$/', $jobCode)) {
            $only = [];
            if ($imageUrl !== '') {
                $only[] = [
                    'label' => 'Affiche',
                    'action' => 'show_image',
                    'url' => $imageUrl,
                    'image' => $imageUrl,
                ];
            }
            $only[] = [
                'label' => 'Prendre rendez-vous',
                'action' => 'link',
                'url' => 'https://paisiblefly.com/rendez-vous',
            ];
            return [
                'buttons' => $only,
                'ask_human' => false,
                'ask_urgent' => false,
                'handoff' => false,
            ];
        }
        if ($jobCode === 'CP-518-327') {
            $buttons[] = [
                'label' => 'Postulez',
                'action' => 'link',
                'url' => 'https://paisiblefly.com/from-jobs',
            ];
        } else {
        $buttons[] = [
            'label' => 'Réserver ce voyage',
            'action' => 'pack_reserve',
            'id' => 'pack_reserve',
            'url' => '',
        ];
        $buttons[] = [
            'label' => 'Prendre Rendez-vous',
            'action' => 'pack_rdv',
            'id' => 'pack_rdv',
            'url' => '',
        ];
        if ($kind === 'site') {
            $buttons[] = [
                'label' => 'Nos Destinations',
                'action' => 'pack_dest',
                'id' => 'pack_dest',
                'url' => '',
            ];
        }
        }
        $expired = $off !== [] && self::offerDeadlinePassed($off);
        if ($expired) {
            $buttons[] = [
                'label' => 'Par message écrit',
                'action' => 'assist_write',
                'id' => 'assist_write',
                'url' => '',
            ];
            $buttons[] = [
                'label' => 'Par appel',
                'action' => 'assist_call',
                'id' => 'assist_call',
                'url' => '',
            ];
        }
        return [
            'buttons' => $buttons,
            'ask_human' => $expired,
            'ask_urgent' => $expired,
            'handoff' => false,
            'grouped_detail' => $kind,
        ];
    }

    /** Accroche d’offre / destination — varie selon le seed (anti-spam). */
    private static function varyOfferIntro(string $kind, string $seed = ''): string
    {
        if ($kind === 'place') {
            $opts = [
                'Voici le détail pour {name} :',
                'Voici les informations pour {name} :',
                'Voici ce que je peux vous confirmer pour {name} :',
                'Voici le descriptif {name} :',
                'Je vous présente {name} :',
            ];
        } else {
            $opts = [
                'Voici le détail de cette offre :',
                'Voilà ce que ça donne, concrètement :',
                'Je vous résume cette offre, sans rien inventer :',
                'Alors, pour cette offre, voilà l’essentiel :',
                'Je vous présente cette offre :',
                'Voici ce que ça comprend :',
                'Du coup, voici les infos de cette offre :',
                'Je vous pose les faits de cette offre :',
            ];
        }
        $n = abs((int) sprintf('%u', crc32($seed . '|' . date('Y-m-d-H'))));
        return $opts[$n % count($opts)];
    }

    /** Reformule le texte d’offre (ton, mots) sans toucher aux faits (prix, dates, codes). */
    private static function humanizeOfferCopy(string $text, string $seed = ''): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $pairs = [
            ['vous devez fournir', 'il vous faudra fournir'],
            ['vous devez', 'il vous faudra'],
            ['est valable', 'reste disponible'],
            ['valable jusqu’au', 'ouverte jusqu’au'],
            ['valable jusqu\'au', 'ouverte jusqu\'au'],
            ['cette offre comprend', 'cette formule inclut'],
            ['l’offre comprend', 'la formule inclut'],
            ['l\'offre comprend', 'la formule inclut'],
            ['comprend :', 'inclut :'],
            ['sont inclus', 'sont prévus'],
            ['inclus :', 'prévu :'],
            ['documents requis', 'pièces à préparer'],
            ['documents demandés', 'pièces à prévoir'],
            ['durée du traitement', 'délai de traitement'],
            ['le traitement prend', 'le dossier se traite en'],
            ['veuillez', 'merci de'],
            ['merci de bien vouloir', 'pouvez-vous'],
            ['n’hésitez pas', 'si besoin'],
            ['n\'hésitez pas', 'si besoin'],
            ['pour plus d’informations', 'si vous voulez en savoir plus'],
            ['pour plus d\'informations', 'si vous voulez en savoir plus'],
            ['contactez-nous', 'écrivez-nous'],
            ['offre spéciale', 'formule en cours'],
            ['promo limitée', 'offre à durée limitée'],
            ['places limitées', 'places encore ouvertes'],
            ['inscription', 'dépôt de dossier'],
            ['candidature', 'dossier'],
            ['bénéficier de', 'profiter de'],
            ['permet de', 'donne la possibilité de'],
            ['afin de', 'pour'],
            ['dans le cadre de', 'pour'],
            ['nous proposons', 'on vous propose'],
            ['cette opportunité', 'cette formule'],
            ['les intéressés', 'les personnes concernées'],
            ['il est important de', 'pensez à'],
            ['doivent se présenter', 'sont invités à se présenter'],
            ['sous réserve', 'selon les places encore ouvertes'],
        ];
        $n = abs((int) sprintf('%u', crc32($seed . '|' . date('Y-m-d-H'))));
        $use = [];
        $count = count($pairs);
        for ($i = 0; $i < $count; $i++) {
            $pair = $pairs[($n + ($i * 5)) % $count];
            if (!in_array($pair, $use, true)) {
                $use[] = $pair;
            }
        }
        $hold = [];
        $text = preg_replace_callback(
            '/\b(?:CP|DV|B|OE|AT|RDV|PP|PS|PB|V)-\d{2,5}-\d{2,5}\b|\$\s?\d[\d\s.,]*|\b\d{1,3}(?:[\s.,]\d{3})+(?:\s*(?:USD|\$|FC|CDF))?\b|\b\d+\s*(?:USD|\$|FC|CDF|€)\b|\bhttps?:\/\/\S+/u',
            static function ($m) use (&$hold) {
                $k = '{{F' . count($hold) . '}}';
                $hold[$k] = $m[0];
                return $k;
            },
            $text
        );
        foreach ($use as $pair) {
            $text = preg_replace('/' . preg_quote($pair[0], '/') . '/iu', $pair[1], (string) $text) ?? $text;
        }
        foreach ($hold as $k => $v) {
            $text = str_replace($k, $v, $text);
        }
        return $text;
    }

    private static function destinationDetailBullets(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $parts = preg_split("/\n+/", $text) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $p = trim((string) $p);
            if ($p === '') {
                continue;
            }
            if (preg_match('/^[•\-\*]/u', $p)) {
                $out[] = $p;
            } else {
                $out[] = '• ' . $p;
            }
        }
        return implode("\n\n", $out);
    }

    /**
     * Étape 3 — détail complet après « Ça m'intéresse ».
     *
     * @param list<array<string,mixed>> $offers
     * @param list<string> $known
     * @return array<string,mixed>
     */
    private static function destinationInterestReply(array $offers, array $known, string $destinationId, bool $voice): array
    {
        $destinationId = trim($destinationId);
        $destinationId = preg_replace('/^interest_/i', '', $destinationId) ?? $destinationId;
        for ($si = 0; $si < 5; $si++) {
            $nxt = preg_replace('/(_b|_x|_u\d+|_c\d+)$/i', '', $destinationId);
            if ($nxt === null || $nxt === $destinationId) {
                break;
            }
            $destinationId = $nxt;
        }
        $destinationId = trim($destinationId);
        if ($destinationId === '') {
            return [
                'reply' => 'Je n’ai pas pu identifier cette offre. Envoyez-moi le code (ex. CP-518-327) ou le nom de la carte.',
                'ui' => ['buttons' => [], 'ask_human' => false, 'handoff' => false],
            ];
        }

        if (stripos($destinationId, 'site_') === 0) {
            $slug = substr($destinationId, 5);
            $country = '';
            foreach ($known as $c) {
                if (self::destinationSlug($c) === $slug) {
                    $country = $c;
                    break;
                }
            }
            if ($country === '') {
                $country = str_replace('_', ' ', $slug);
            }
            return self::destinationCountryOffersReply($offers, $known, $country, $voice);
        }

        $hit = null;
        $wantCode = strtoupper(str_replace('_', '-', $destinationId));
        if (preg_match('/((?:CP|DV|B)-\d{2,5}[-_]\d{2,5})/i', $destinationId, $cm)) {
            $wantCode = strtoupper(str_replace('_', '-', $cm[1]));
        }
        foreach ($offers as $off) {
            if (!is_array($off)) {
                continue;
            }
            if (strcasecmp(self::offerStableInterestId($off), $destinationId) === 0) {
                $hit = $off;
                break;
            }
        }
        if ($hit === null) {
            foreach ($offers as $off) {
                if (!is_array($off)) {
                    continue;
                }
                $oid = trim((string) ($off['id'] ?? ''));
                $code = strtoupper(str_replace('_', '-', trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''))));
                $idNorm = strtoupper((string) preg_replace('/[^A-Z0-9]/', '', $destinationId));
                $codeNorm = strtoupper((string) preg_replace('/[^A-Z0-9]/', '', $code));
                if ($oid !== '' && strcasecmp($oid, $destinationId) === 0) {
                    $hit = $off;
                    break;
                }
                if ($code !== '' && ($code === $wantCode || strcasecmp($code, $destinationId) === 0)) {
                    $hit = $off;
                    break;
                }
                if ($codeNorm !== '' && ($idNorm === $codeNorm || $idNorm === ('P' . $codeNorm))) {
                    $hit = $off;
                    break;
                }
            }
        }
        if ($hit === null) {
            return [
                'reply' => 'Cette offre n’est plus disponible dans nos offres actuelles. '
                    . 'Envoyez-moi le code de la carte (ex. CP-518-327).',
                'ui' => ['buttons' => [], 'ask_human' => false, 'handoff' => false],
            ];
        }

        $code = trim((string) ($hit['promo_code'] ?? ''));
        $text = trim((string) ($hit['text'] ?? ''));
        $dates = self::offerDateRange($hit);
        $expired = self::offerDeadlinePassed($hit);
        $hook = self::varyOfferIntro('offer', $destinationId . '|' . $code);
        $body = self::destinationDetailBullets(self::humanizeOfferCopy($text, $destinationId . '|' . $code));
        $reply = $hook . "\n\n" . ($code !== '' ? ('*' . $code . "*\n\n") : '') . $body;
        if ($dates['start'] !== '' && $dates['end'] !== '') {
            if ($expired) {
                $reply .= "\n\n" . self::offerExpiredClientNote($dates);
            } else {
                $reply .= "\n\n• Période indiquée : du " . $dates['start'] . ' au ' . $dates['end'] . '.';
            }
        }
        if ($voice) {
            $reply = $hook . ' ' . ($code !== '' ? ($code . '. ') : '')
                . preg_replace('/\s+/u', ' ', self::humanizeOfferCopy($text, $destinationId . '|' . $code));
            if ($expired) {
                $reply .= ' ' . self::offerExpiredClientNote($dates);
            }
        }
        $img = trim((string) ($hit['image_url'] ?? $hit['promo_image_url'] ?? $hit['newsletter_image_url'] ?? ''));
        return [
            'reply' => $reply,
            'ui' => self::destinationDetailUi('offer', $img, $hit),
        ];
    }

    /**
     * @param list<string> $known
     */
    private static function messageAlreadyNamesCountry(string $user, array $known): bool
    {
        foreach ($known as $c) {
            if (mb_strlen($c, 'UTF-8') >= 4 && preg_match('/\b' . preg_quote($c, '/') . '\b/ui', $user)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @param list<string> $known
     * @return array<string,mixed>
     */
    private static function destinationLimitedReply(array $offers, array $known, bool $showList, bool $voice): array
    {
        $limited = self::limitedTimeOffers($offers);
        $countries = self::uniqueCountriesFromOffers($limited, $known);
        $n = count($countries);
        if ($n === 0) {
            return [
                'reply' => 'Pour le moment, je n’ai pas d’offre spéciale limitée dans le temps dans ma base. '
                    . 'Souhaitez-vous les circuits à 100 % sûr, ou les destinations de notre site ?',
                'ui' => [
                    'buttons' => [
                        ['label' => '2. Circuits 100 % sûr', 'action' => 'dest_fam_sure', 'url' => ''],
                        ['label' => '3. Destinations du site', 'action' => 'dest_fam_site', 'url' => ''],
                    ],
                    'ask_human' => false,
                    'handoff' => false,
                ],
            ];
        }
        if ($n === 1 || $showList) {
            $lines = [];
            foreach ($countries as $i => $c) {
                $lines[] = ($i + 1) . '. ' . $c;
            }
            $reply = 'Voici la liste des pays concernés par nos offres limitées dans le temps :' . "\n" . implode("\n", $lines)
                . "\n\nDites-moi le pays qui vous intéresse pour que je vous affiche le détail.";
            if ($voice) {
                $reply = 'Voici les pays des offres limitées dans le temps : ' . implode(', ', $countries)
                    . '. Dites-moi le pays qui vous intéresse.';
            }
            $buttons = [];
            foreach (array_slice($countries, 0, 12) as $c) {
                $buttons[] = ['label' => $c, 'action' => 'dest_country', 'code' => $c, 'url' => ''];
            }
            return [
                'reply' => $reply,
                'ui' => ['buttons' => $buttons, 'ask_human' => false, 'handoff' => false],
            ];
        }
        $word = ($n === 1) ? 'pays' : 'pays';
        $reply = "En ce qui concerne nos offres limitées dans le temps, nous avons un bouquet de {$n} {$word}. "
            . 'Aimeriez-vous que je vous affiche la liste ?';
        if ($voice) {
            $reply = "Pour les offres limitées dans le temps, nous avons un bouquet de {$n} pays. Voulez-vous que je vous lise la liste ? Dites oui ou non.";
        }
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => [
                    ['label' => 'Oui', 'action' => 'dest_list_yes', 'url' => ''],
                    ['label' => 'Non', 'action' => 'dest_list_no', 'url' => ''],
                ],
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @return array<string,mixed>
     */
    private static function destinationSureReply(array $offers, bool $voice): array
    {
        $hits = [];
        foreach ($offers as $off) {
            if (is_array($off) && self::isSureCircuitOffer($off)) {
                $hits[] = $off;
            }
        }
        if ($hits === []) {
            return [
                'reply' => 'Je n’ai pas actuellement de fiche « circuit » à 100 % sûr dans ma base. '
                    . 'Vous pouvez choisir une offre limitée dans le temps, ou les destinations de notre site.',
                'ui' => [
                    'buttons' => [
                        ['label' => '1. Offre limitée dans le temps', 'action' => 'dest_fam_limited', 'url' => ''],
                        ['label' => '3. Destinations du site', 'action' => 'dest_fam_site', 'url' => ''],
                    ],
                    'ask_human' => false,
                    'handoff' => false,
                ],
            ];
        }
        $parts = [];
        $buttons = [];
        foreach ($hits as $i => $off) {
            $code = trim((string) ($off['promo_code'] ?? ''));
            $text = trim((string) ($off['text'] ?? ''));
            $title = $code !== '' ? $code : ('Circuit ' . ($i + 1));
            $parts[] = $title . "\n" . $text;
            if ($code !== '') {
                $buttons[] = [
                    'label' => $code,
                    'action' => 'offer_pick',
                    'code' => $code,
                    'url' => '',
                ];
            }
            $btnU = trim((string) ($off['button_url'] ?? ''));
            $btnL = trim((string) ($off['button_label'] ?? ''));
            if ($btnU !== '' && $btnL !== '') {
                $buttons[] = ['label' => $btnL, 'url' => $btnU, 'action' => 'link'];
            }
        }
        $reply = "Voici nos circuits à 100 % sûr :\n\n" . implode("\n\n", $parts);
        if ($voice) {
            $reply = 'Voici nos circuits à 100 % sûr. ' . implode('. ', array_map(static function ($off) {
                return trim((string) ($off['text'] ?? ''));
            }, $hits));
        }
        return [
            'reply' => $reply,
            'ui' => ['buttons' => $buttons, 'ask_human' => false, 'handoff' => false],
        ];
    }

    /**
     * @param list<string> $known
     * @return array<string,mixed>
     */
    private static function destinationSiteReply(array $known, bool $voice): array
    {
        $lib = __DIR__ . '/PfKeynaDestinations.php';
        $catalog = [];
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('PfKeynaDestinations', false)) {
                $catalog = PfKeynaDestinations::catalog();
            }
        }
        if ($catalog !== []) {
            $known = [];
            foreach ($catalog as $row) {
                $known[] = (string) $row['name'];
            }
        }
        if ($known === []) {
            return [
                'reply' => 'Retrouvez toutes les destinations reconnues sur notre site : https://paisiblefly.com/nos-destinations',
                'ui' => [
                    'buttons' => [[
                        'label' => 'Nos destinations',
                        'url' => 'https://paisiblefly.com/nos-destinations',
                        'action' => 'link',
                    ]],
                    'ask_human' => false,
                    'handoff' => false,
                ],
            ];
        }
        $lines = [];
        if ($catalog !== []) {
            foreach ($catalog as $i => $row) {
                $lines[] = ($i + 1) . '. ' . PfKeynaDestinations::compactLine($row);
            }
        } else {
            foreach ($known as $i => $c) {
                $lines[] = ($i + 1) . '. ' . $c;
            }
        }
        $reply = "Voici les destinations reconnues sur notre site (nos-destinations.php), avec les modalités officielles :\n"
            . implode("\n", $lines)
            . "\n\nDites-moi le pays pour les documents complets. Page : https://paisiblefly.com/nos-destinations";
        if ($voice) {
            $reply = 'Les destinations reconnues sur notre site sont : ' . implode(', ', $known)
                . '. Dites-moi le pays pour que je vous lise les modalités (tarif, délai, documents).';
        }
        $buttons = [];
        foreach (array_slice($known, 0, 16) as $c) {
            $buttons[] = ['label' => $c, 'action' => 'dest_country', 'code' => $c, 'url' => ''];
        }
        $buttons[] = [
            'label' => 'Page Nos destinations',
            'url' => 'https://paisiblefly.com/nos-destinations',
            'action' => 'link',
        ];
        return [
            'reply' => $reply,
            'ui' => [
                'buttons' => $buttons,
                'ask_human' => false,
                'handoff' => false,
            ],
        ];
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @param list<string> $known
     * @return array<string,mixed>
     */
    private static function destinationCountryOffersReply(array $offers, array $known, string $country, bool $voice): array
    {
        $country = trim($country);
        $lib = __DIR__ . '/PfKeynaDestinations.php';
        $fromSite = null;
        if (is_file($lib)) {
            require_once $lib;
            if (class_exists('PfKeynaDestinations', false)) {
                $fromSite = PfKeynaDestinations::find($country);
            }
        }
        $hits = [];
        foreach (self::limitedTimeOffers($offers) as $off) {
            $label = self::offerCountryLabel($off, $known);
            if (strcasecmp($label, $country) === 0 || mb_stripos((string) ($off['text'] ?? ''), $country, 0, 'UTF-8') !== false) {
                $hits[] = $off;
            }
        }
        if ($fromSite !== null) {
            $reply = PfKeynaDestinations::detailText($fromSite);
            $reply = preg_replace('#https?://\S+#i', '', $reply) ?? $reply;
            $reply = preg_replace('/^\s*(Page|R[ée]servation)\s*:?\s*$/mi', '', $reply) ?? $reply;
            $reply = trim(preg_replace("/\n{3,}/", "\n\n", $reply) ?? $reply);
            $hook = str_replace('{name}', $country, self::varyOfferIntro('place', $country . '|site'));
            $reply = $hook . "\n\n" . $reply;
            if ($voice) {
                $reply = PfKeynaDestinations::compactLine($fromSite) . '. '
                    . implode('. ', is_array($fromSite['docs'] ?? null) ? $fromSite['docs'] : []);
            }
            $img = PfKeynaDestinations::flagImageUrl($fromSite);
            return [
                'reply' => $reply,
                'ui' => self::destinationDetailUi('site', $img),
            ];
        }
        if ($hits === []) {
            return [
                'reply' => 'Je n’ai pas de fiche pour « ' . $country . ' » dans ma base. '
                    . 'Choisissez un autre pays, ou une autre catégorie.',
                'ui' => [
                    'buttons' => [
                        ['label' => 'Destinations du site', 'action' => 'cat_site', 'id' => 'cat_site', 'url' => ''],
                        ['label' => 'Offres Spéciales', 'action' => 'cat_special', 'id' => 'cat_special', 'url' => ''],
                    ],
                    'ask_human' => false,
                    'handoff' => false,
                ],
            ];
        }
        $parts = [];
        $buttons = [];
        foreach ($hits as $off) {
            $code = trim((string) ($off['promo_code'] ?? ''));
            $text = trim((string) ($off['text'] ?? ''));
            $dates = self::offerDateRange($off);
            $block = ($code !== '' ? ($code . "\n") : '') . $text;
            if ($dates['start'] !== '' && $dates['end'] !== '') {
                $block .= "\nPériode : du " . $dates['start'] . ' au ' . $dates['end'] . '.';
            }
            $parts[] = $block;
            $img = trim((string) ($off['image_url'] ?? ''));
            if ($img !== '') {
                $buttons[] = [
                    'label' => 'Affiche',
                    'action' => 'show_image',
                    'url' => $img,
                    'image' => $img,
                ];
            }
            $btnU = trim((string) ($off['button_url'] ?? ''));
            $btnL = trim((string) ($off['button_label'] ?? 'Voir l’offre'));
            if ($btnU !== '') {
                $buttons[] = ['label' => $btnL, 'url' => $btnU, 'action' => 'link'];
            }
        }
        $hook = str_replace('{name}', $country, self::varyOfferIntro('place', $country));
        $reply = $hook . "\n\n" . self::destinationDetailBullets(implode("\n", $parts));
        if ($voice) {
            $reply = $hook . ' ' . implode('. ', array_map(static function ($off) {
                return trim((string) ($off['text'] ?? ''));
            }, $hits));
        }
        $img = '';
        foreach ($hits as $off) {
            $img = trim((string) ($off['image_url'] ?? ''));
            if ($img !== '') {
                break;
            }
        }
        return [
            'reply' => $reply,
            'ui' => self::destinationDetailUi('offer', $img),
        ];
    }

    /**
     * Une offre / un pays / un service précis est en cours de détail (pas une simple liste).
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     */
    public static function isDetailingOfferOrPlace(
        string $userText,
        string $replyText,
        array $offers,
        array $services = []
    ): bool {
        return self::userAskedSpecificOffer($userText, $offers, $services);
    }

    /**
     * @param array<string,mixed> $ui
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     * @return array<string,mixed>
     */
    public static function filterShowImageUnlessRequested(
        array $ui,
        string $userText,
        string $replyText = '',
        array $offers = [],
        array $services = []
    ): array {
        if (self::userWantsOfferImage($userText) || self::userAskedSpecificOffer($userText, $offers, $services)
            || self::userAsksAgencyAddress($userText) || self::replyLooksLikeAgencyAddress($replyText)) {
            return $ui;
        }
        if (!isset($ui['buttons']) || !is_array($ui['buttons'])) {
            return $ui;
        }
        $ui['buttons'] = array_values(array_filter($ui['buttons'], static function ($b): bool {
            if (!is_array($b) || (($b['action'] ?? '') !== 'show_image')) {
                return is_array($b);
            }
            $u = (string) ($b['url'] ?? $b['image'] ?? '');
            return self::isAgencyAddressImageUrl($u);
        }));
        return $ui;
    }

    public static function replyLooksLikeAgencyAddress(string $text): bool
    {
        return (bool) preg_match(
            '/lokolela|voici\s+l[\'’]?homme|notre adresse|adresse [àa] kinshasa|bureau.{0,40}kinshasa/ui',
            $text
        );
    }

    /**
     * Si Keyna donne l’adresse, la photo du bureau part forcément.
     * @param array<string,mixed> $ui
     * @return array<string,mixed>
     */
    public static function ensureAddressImageOnUi(array $ui, string $userText, string $replyText): array
    {
        if (!self::userAsksAgencyAddress($userText) && !self::replyLooksLikeAgencyAddress($replyText)) {
            return $ui;
        }
        $imgs = self::agencyAddressImageUrls();
        if (!isset($ui['buttons']) || !is_array($ui['buttons'])) {
            $ui['buttons'] = [];
        }
        $kept = [];
        $have = [];
        foreach ($ui['buttons'] as $b) {
            if (!is_array($b)) {
                continue;
            }
            $u = trim((string) ($b['url'] ?? $b['image'] ?? ''));
            if (self::isAgencyAddressImageUrl($u)) {
                continue;
            }
            $kept[] = $b;
        }
        $labels = ['Photo du bureau', 'Plan d’accès'];
        $addrBtns = [];
        foreach ($imgs as $i => $img) {
            $img = trim((string) $img);
            if ($img === '' || isset($have[strtolower($img)])) {
                continue;
            }
            $have[strtolower($img)] = true;
            $addrBtns[] = [
                'label' => (string) ($labels[$i] ?? 'Photo adresse'),
                'url' => $img,
                'image' => $img,
                'action' => 'show_image',
            ];
        }
        $hasRdv = false;
        foreach (array_merge($addrBtns, $kept) as $b) {
            if (!is_array($b)) {
                continue;
            }
            $act = strtolower(trim((string) ($b['action'] ?? '')));
            $u = strtolower(trim((string) ($b['url'] ?? '')));
            if ($act === 'form_rdv' || strpos($u, 'rendez-vous') !== false) {
                $hasRdv = true;
                break;
            }
        }
        if (!$hasRdv) {
            $kept[] = [
                'label' => 'Prendre RDV',
                'url' => 'https://paisiblefly.com/rendez-vous',
                'action' => 'form_rdv',
            ];
        }
        $ui['buttons'] = array_merge($addrBtns, $kept);
        return $ui;
    }

    /**
     * Liste des offres (boutons) ou liens de détail — sans image.
     * @param array<string,mixed> $ui
     * @param list<array<string,mixed>> $offers
     * @return array<string,mixed>
     */
    public static function enrichUiWithOfferFlow(
        array $ui,
        string $replyText,
        array $offers,
        string $userText = ''
    ): array {
        if (!isset($ui['buttons']) || !is_array($ui['buttons'])) {
            $ui['buttons'] = [];
        }
        if ($offers === []) {
            if (self::userAsksAboutOffers($userText)) {
                $hasDest = false;
                foreach ($ui['buttons'] as $b) {
                    if (is_array($b) && strpos(strtolower((string) ($b['url'] ?? '')), 'nos-destinations') !== false) {
                        $hasDest = true;
                        break;
                    }
                }
                if (!$hasDest) {
                    $ui['buttons'][] = [
                        'label' => 'Nos destinations',
                        'url' => 'https://paisiblefly.com/nos-destinations',
                        'action' => 'link',
                    ];
                }
            }
            return $ui;
        }
        $hay = strtoupper($userText . "\n" . $replyText);
        $picked = null;
        foreach ($offers as $off) {
            $code = strtoupper(trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? '')));
            if ($code !== '' && strpos($hay, $code) !== false) {
                $picked = $off;
                break;
            }
        }
        if (is_array($picked)) {
            $btnLabel = trim((string) ($picked['button_label'] ?? ''));
            $btnUrl = trim((string) ($picked['button_url'] ?? ''));
            if ($btnLabel !== '' && $btnUrl !== '' && filter_var($btnUrl, FILTER_VALIDATE_URL)) {
                $already = false;
                foreach ($ui['buttons'] as $b) {
                    if (!is_array($b)) {
                        continue;
                    }
                    if (($b['action'] ?? '') === 'link' && strcasecmp((string) ($b['url'] ?? ''), $btnUrl) === 0) {
                        $already = true;
                        break;
                    }
                }
                if (!$already) {
                    $ui['buttons'][] = [
                        'label' => mb_substr($btnLabel, 0, 60, 'UTF-8'),
                        'url' => $btnUrl,
                        'action' => 'link',
                    ];
                }
            }
            return $ui;
        }
        if (count($offers) >= 2 && self::userAsksAboutOffers($userText) && !self::userAsksDestinationMenu($userText)) {
            $hasPick = false;
            foreach ($ui['buttons'] as $b) {
                if (is_array($b) && ($b['action'] ?? '') === 'offer_pick') {
                    $hasPick = true;
                    break;
                }
            }
            if (!$hasPick) {
                foreach ($offers as $off) {
                    $code = trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? ''));
                    $text = trim((string) ($off['text'] ?? ''));
                    if ($code === '') {
                        continue;
                    }
                    $short = $text !== '' ? mb_substr($text, 0, 42, 'UTF-8') : 'Offre';
                    $ui['buttons'][] = [
                        'label' => $code . ' — ' . $short,
                        'action' => 'offer_pick',
                        'code' => $code,
                        'url' => '',
                    ];
                }
            }
            $hasDest = false;
            foreach ($ui['buttons'] as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $u = strtolower((string) ($b['url'] ?? ''));
                if (strpos($u, 'nos-destinations') !== false) {
                    $hasDest = true;
                    break;
                }
            }
            if (!$hasDest) {
                $ui['buttons'][] = [
                    'label' => 'Nos destinations',
                    'url' => 'https://paisiblefly.com/nos-destinations',
                    'action' => 'link',
                ];
            }
        }
        return $ui;
    }

    /**
     * Ajoute show_image dès les détails d’une offre / d’un pays (ou si le client demande la photo).
     * @param array<string,mixed> $ui
     * @param list<array<string,mixed>> $offers
     * @param list<array<string,mixed>> $services
     * @return array<string,mixed>
     */
    public static function enrichUiWithOfferImages(
        array $ui,
        string $replyText,
        array $offers,
        string $userText = '',
        string $historyText = '',
        array $services = []
    ): array {
        $wantsImg = self::userWantsOfferImage($userText);
        $detailing = self::userAskedSpecificOffer($userText, $offers, $services);
        if (!$wantsImg && !$detailing) {
            return $ui;
        }
        if (!isset($ui['buttons']) || !is_array($ui['buttons'])) {
            $ui['buttons'] = [];
        }
        $hay = strtoupper($userText);
        $matched = [];
        foreach ($offers as $off) {
            $code = strtoupper(trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? '')));
            $img = self::absolutizeMediaUrl(trim((string) ($off['image_url'] ?? $off['promo_image_url'] ?? '')));
            if ($img === '') {
                continue;
            }
            if ($code !== '' && strpos($hay, $code) !== false) {
                $matched[] = ['_img' => $img, '_code' => $code];
            }
        }
        if ($matched === [] && $wantsImg && count($offers) === 1) {
            $off = $offers[0];
            $img = self::absolutizeMediaUrl(trim((string) ($off['image_url'] ?? $off['promo_image_url'] ?? '')));
            $code = strtoupper(trim((string) ($off['promo_code'] ?? $off['newsletter_code'] ?? '')));
            if ($img !== '') {
                $matched[] = ['_img' => $img, '_code' => $code];
            }
        }
        foreach ($services as $s) {
            $label = trim((string) ($s['label'] ?? ''));
            $img = self::absolutizeMediaUrl(trim((string) ($s['image_url'] ?? '')));
            if ($label === '' || $img === '' || mb_strlen($label, 'UTF-8') < 4) {
                continue;
            }
            if (stripos($hay, $label) !== false) {
                $matched[] = ['_img' => $img, '_code' => $label];
            }
        }
        if (count($matched) > 1 && !$wantsImg) {
            /* Plusieurs fiches citées = encore une liste : une seule image, la plus précise (user). */
            $fromUser = [];
            $uHay = strtoupper($userText);
            foreach ($matched as $row) {
                $c = strtoupper((string) ($row['_code'] ?? ''));
                if ($c !== '' && strpos($uHay, $c) !== false) {
                    $fromUser[] = $row;
                }
            }
            $matched = $fromUser !== [] ? array_slice($fromUser, 0, 1) : array_slice($matched, 0, 1);
        }
        foreach ($matched as $off) {
            $img = (string) ($off['_img'] ?? '');
            $code = (string) ($off['_code'] ?? '');
            if ($img === '') {
                continue;
            }
            $already = false;
            foreach ($ui['buttons'] as $b) {
                if (!is_array($b)) {
                    continue;
                }
                if (($b['action'] ?? '') === 'show_image'
                    && self::absolutizeMediaUrl((string) ($b['url'] ?? $b['image'] ?? '')) === $img) {
                    $already = true;
                    break;
                }
            }
            if ($already) {
                continue;
            }
            $ui['buttons'][] = [
                'label' => $code !== '' ? ('Affiche ' . $code) : 'Affiche',
                'url' => $img,
                'action' => 'show_image',
                'image' => $img,
            ];
        }
        return $ui;
    }

    /** Consignes compactes pour l’API Realtime (appel vocal). */
    public static function realtimeVoiceInstructions(string $lang = 'fr'): string
    {
        $lang = strtolower(trim($lang));
        $langMap = [
            'fr' => 'français', 'en' => 'anglais', 'ar' => 'arabe', 'pt' => 'portugais',
            'es' => 'espagnol', 'de' => 'allemand', 'it' => 'italien', 'sw' => 'swahili', 'ln' => 'lingala',
        ];
        $label = $langMap[$lang] ?? ($lang !== '' ? $lang : 'français');
        $xfer = self::allowsCallTransfer(null, 'pub');
        $xferLine = $xfer
            ? 'Transfert humain uniquement si le client demande clairement d’être assisté MAINTENANT sur cette ligne. Sinon, propose un message pour l’équipe.'
            : 'Tu ne peux pas transférer l’appel. Si le client veut un humain, propose un message pour l’équipe.';
        return "Tu es Keyna Lundvall, au téléphone AVEC LE CLIENT (une seule personne, en direct).\n"
            . "Réponds exclusivement en {$label}. Tutoiement ou vouvoiement selon le client, comme une conseillère réelle.\n"
            . "IMPORTANT : tu ne parles PAS à un robot, PAS à un collègue, PAS à toi-même. Tu réponds uniquement à ce que LE CLIENT vient de dire.\n"
            . "N’invente pas un second interlocuteur. N’enchaîne pas un dialogue fictif. Une question du client = une réponse utile.\n"
            . "Si tu n’as pas compris : demande-lui de répéter, sans changer de sujet.\n"
            . "Règles : 1 à 2 phrases, 40 mots max, aucun emoji, aucun markdown. Pas de « d’accord / okay / je vois » en ouverture.\n"
            . "N’interroge jamais sur la satisfaction. N’invente pas de tarifs.\n"
            . "Si tu cites un lien : il le retrouvera dans le chat.\n"
            . $xferLine . "\n"
            . "Madame Ghita = épouse de M. Tayler qui a créé Keyna ; pas d’autres détails.";
    }

    /** Retire markdown / délimiteurs pour que le TTS ne les lise pas (ex. . ### | ). */
    /**
     * Réglages TTS OpenAI (appel + lecture chat).
     * @return array{model:string,voice:string,instructions:string}
     */
    public static function ttsRuntime($cfg = null, string $agentId = 'pub'): array
    {
        $d = self::load($cfg, $agentId);
        $stored = strtolower(trim((string) ($d['tts_voice'] ?? 'oa:nova')));
        $map = [
            'server-default' => 'nova',
            'female-douce' => 'shimmer',
            'female-claire' => 'coral',
            'female-dynamique' => 'nova',
            'female-posee' => 'sage',
            'female-chaleureuse' => 'marin',
        ];
        $voice = 'nova';
        if (strpos($stored, 'oa:') === 0) {
            $voice = substr($stored, 3);
        } elseif (isset($map[$stored])) {
            $voice = $map[$stored];
        } elseif (preg_match('/^(alloy|ash|ballad|coral|echo|fable|nova|onyx|sage|shimmer|verse|marin|cedar)$/', $stored)) {
            $voice = $stored;
        }
        if ($voice === '') {
            $voice = 'nova';
        }
        $model = strtolower(trim((string) ($d['tts_model'] ?? 'tts-1')));
        if ($model === 'gpt-4o-mini-tts' || !in_array($model, ['gpt-4o-mini-tts', 'tts-1-hd', 'tts-1'], true)) {
            $model = 'tts-1';
        }
        $ins = trim((string) ($d['tts_instructions'] ?? ''));
        if ($ins === '') {
            $ins = 'Parle en français, voix de femme adulte, ton chaleureux, naturel et professionnel, comme une vraie conseillère au téléphone. Articule clairement, rythme un peu vif, sans robot.';
        }
        return [
            'model' => $model,
            'voice' => $voice,
            'instructions' => $ins,
        ];
    }

    public static function stripMarkdownForVoice(string $text): string
    {
        $t = $text;
        $t = preg_replace('/\[\[\/?EMPH(?:CODE)?\]\]/i', '', $t) ?? $t;
        $t = preg_replace('/^#{1,6}\s+/m', '', $t) ?? $t;
        $t = preg_replace('/#{1,}/', ' ', $t) ?? $t;
        $t = preg_replace('/\|/', ' ', $t) ?? $t;
        $t = preg_replace('/[`*_~]+/', '', $t) ?? $t;
        $t = preg_replace('/^\s*[-•]\s+/m', '', $t) ?? $t;
        $t = preg_replace('/(^|[\s])[\.\#\|]{1,}(?=[\s]|$)/', ' ', $t) ?? $t;
        $t = preg_replace('/\s{2,}/u', ' ', $t) ?? $t;
        return trim($t);
    }

    /** Retire emojis / pictogrammes pour le canal vocal. */
    public static function stripEmojisForVoice(string $text): string
    {
        $t = $text;
        $t = preg_replace('/[\x{1F300}-\x{1FAFF}]/u', '', $t) ?? $t;
        $t = preg_replace('/[\x{2600}-\x{27BF}]/u', '', $t) ?? $t;
        $t = preg_replace('/[\x{FE0F}\x{200D}]/u', '', $t) ?? $t;
        $t = preg_replace('/\s{2,}/u', ' ', $t) ?? $t;
        return trim($t);
    }

    /**
     * Extrait [[UI:{...}]] de la réponse modèle.
     *
     * @return array{text:string,ui:array}
     */
    public static function parseUiPayload(string $reply): array
    {
        $ui = [
            'buttons' => [],
            'handoff' => false,
            'ask_human' => false,
            'ask_satisfied' => false,
        ];
        $text = $reply;
        if (preg_match('/\[\[UI:(\{.*?\})\]\]\s*$/s', $reply, $m)) {
            $decoded = json_decode($m[1], true);
            $text = trim(preg_replace('/\[\[UI:\{.*?\}\]\]\s*$/s', '', $reply) ?? $reply);
            if (is_array($decoded)) {
                if (!empty($decoded['buttons']) && is_array($decoded['buttons'])) {
                    foreach ($decoded['buttons'] as $b) {
                        if (!is_array($b)) {
                            continue;
                        }
                        $label = trim((string) ($b['label'] ?? ''));
                        if ($label === '') {
                            continue;
                        }
                        $ui['buttons'][] = [
                            'label' => mb_substr($label, 0, 80, 'UTF-8'),
                            'url' => trim((string) ($b['url'] ?? '')),
                            'action' => trim((string) ($b['action'] ?? 'link')),
                            'image' => trim((string) ($b['image'] ?? $b['image_url'] ?? '')),
                            'code' => strtoupper(trim((string) ($b['code'] ?? ''))),
                        ];
                    }
                }
                $ui['handoff'] = !empty($decoded['handoff']);
                $ui['ask_human'] = !empty($decoded['ask_human']);
                $ui['ask_urgent'] = !empty($decoded['ask_urgent']);
                /* Satisfaction désactivée : Keyna ne pose plus cette question */
                $ui['ask_satisfied'] = false;
            }
        }
        if (!empty($ui['ask_human']) && $ui['buttons'] === []) {
            $ui['buttons'] = [
                ['label' => 'Oui', 'url' => '', 'action' => 'handoff_yes'],
                ['label' => 'Non', 'url' => '', 'action' => 'handoff_no'],
            ];
        }
        if (!empty($ui['ask_urgent']) && $ui['buttons'] === []) {
            $ui['buttons'] = [
                ['label' => 'Oui, c’est urgent', 'url' => '', 'action' => 'urgent_yes'],
                ['label' => 'Non', 'url' => '', 'action' => 'urgent_no'],
            ];
        }
        /* Retirer d’éventuels boutons satisfaction générés par le modèle */
        if ($ui['buttons'] !== []) {
            $ui['buttons'] = array_values(array_filter($ui['buttons'], static function ($b) {
                $a = strtolower((string) ($b['action'] ?? ''));
                return $a !== 'satisfied_yes' && $a !== 'satisfied_no';
            }));
        }
        /* Compléter mode d’assistance si demandé dans le texte sans boutons */
        $hasAssist = false;
        foreach ($ui['buttons'] as $b) {
            $a = strtolower((string) ($b['action'] ?? ''));
            if ($a === 'assist_write' || $a === 'assist_call') {
                $hasAssist = true;
                break;
            }
        }
        if (!$hasAssist && preg_match('/message\s+écrit|par\s+appel|assisté.*appel|écrit\s+ou\s+appel/iu', $text)) {
            $ui['buttons'][] = ['label' => 'Par message écrit', 'url' => '', 'action' => 'assist_write'];
            $ui['buttons'][] = ['label' => 'Par appel', 'url' => '', 'action' => 'assist_call'];
        }
        if (is_file(__DIR__ . '/PfKeynaForms.php')) {
            require_once __DIR__ . '/PfKeynaForms.php';
            if (class_exists('PfKeynaForms', false)) {
                $ui = PfKeynaForms::ensureRecapButtons($ui, $text);
            }
        }
        return ['text' => $text, 'ui' => $ui];
    }

    /**
     * Catalogue officiel des codes suivis par Keyna (même liste que checking / admin).
     * @return array<string,array{label:string,ready:bool,hint?:string}>
     */
    public static function dossierTypeCatalog(): array
    {
        return [
            'RDV' => ['label' => 'Rendez-vous', 'ready' => true],
            'PP' => ['label' => 'Passeport Premium', 'ready' => true],
            'PS' => ['label' => 'Passeport Standard', 'ready' => true],
            'PB' => ['label' => 'Passeport Basic', 'ready' => true],
            'V' => ['label' => 'Visas', 'ready' => true],
            'AT' => ['label' => 'Agent de Terrain', 'ready' => true],
            'AB' => ['label' => 'Agent de Bureau', 'ready' => true],
            'OE' => ['label' => 'Offre d’emploi', 'ready' => true],
            'DV' => ['label' => 'DV Lottery', 'ready' => true],
            'EEC' => ['label' => 'Entrée Express Canada', 'ready' => true],
            'EXC' => ['label' => 'Entrée Express Canada', 'ready' => true],
            'TV' => ['label' => 'Tombola Visa / jeu concours', 'ready' => true],
            'TC' => ['label' => 'Transport Colis', 'ready' => true],
            'TA' => ['label' => 'Transfert d’argent', 'ready' => true],
            'BH' => ['label' => 'Booking Hôtel', 'ready' => true],
            'BB' => ['label' => 'Booking Billet d’avion', 'ready' => true],
            'AV' => ['label' => 'Assurance Voyage', 'ready' => true],
            'B' => ['label' => 'Bourses', 'ready' => true],
            'T' => ['label' => 'Bourses', 'ready' => true],
            'N' => ['label' => 'NIF', 'ready' => true],
            'CP' => ['label' => 'Code promo / offre Keyna', 'ready' => true],
            'CF' => ['label' => 'Transport Colis', 'ready' => true],
            'TM' => ['label' => 'Transfert d’argent', 'ready' => true],
            'SC' => ['label' => 'Transport Colis', 'ready' => true],
        ];
    }

    /** Préfixes acceptés, du plus long au plus court. */
    public static function dossierPrefixPattern(): string
    {
        $keys = array_keys(self::dossierTypeCatalog());
        usort($keys, static function ($a, $b) {
            return strlen((string) $b) <=> strlen((string) $a);
        });
        return implode('|', $keys);
    }

    public static function checkingUrl(string $code = ''): string
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return 'https://paisiblefly.com/checking';
        }
        return 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
    }

    public static function dossierTypeLabel(string $prefix): string
    {
        $prefix = strtoupper(trim($prefix));
        $cat = self::dossierTypeCatalog();
        return (string) ($cat[$prefix]['label'] ?? 'Dossier');
    }

    /**
     * Texte catalogue pour le prompt système Keyna.
     */
    public static function dossierCatalogPromptBlock(): string
    {
        $lines = [
            'CODES DOSSIER (base + admin.paisiblefly.com) :',
            '- RDV-XXX-XXX : Rendez-vous',
            '- PP-XXX-XXX : Passeport Premium',
            '- PS-XXX-XXX : Passeport Standard',
            '- PB-XXX-XXX : Passeport Basic',
            '- V-XXX-XXX : Visas',
            '- AT-XXX-XX ou AT-XXX-XXX : Agent de Terrain (pas les infos d’offre — utiliser OE)',
            '- AB-XXX-XXX : Agent de Bureau',
            '- OE-XXX-XXX : Offre d’emploi',
            '- DV-XXX-XXX : DV Lottery',
            '- EEC-XXX-XXX : Entrée Express Canada',
            '- TV-XXX-XXX : Tombola Visa / jeu concours',
            '- TC-XXX-XXX : Transport Colis',
            '- TA-XXX-XXX : Transfert d’argent',
            '- BH-XXX-XXX : Booking Hôtel',
            '- BB-XXX-XXX : Booking Billet d’avion',
            '- AV-XXX-XXX : Assurance Voyage',
            '- B-XXX-XXX : Bourses',
            '- N-XXX-XXX : NIF',
            'Introuvable → demander de revérifier l’écriture + bouton Checking (https://paisiblefly.com/checking).',
        ];
        return implode("\n", $lines);
    }

    /**
     * Normalise un code (AT-XXX-XX ou PREFIX-XXX-XXX).
     */
    public static function normalizeDossierCode(string $raw): string
    {
        $raw = strtoupper(trim(preg_replace('/\s+/', '', $raw) ?? $raw));
        $p = self::dossierPrefixPattern();
        $alnum = preg_replace('/[^A-Z0-9]/', '', $raw) ?? '';
        if (preg_match('/^(' . $p . ')(\d{5,6})$/', $alnum, $m)) {
            $digits = $m[2];
            if (strlen($digits) === 5) {
                return $m[1] . '-' . substr($digits, 0, 3) . '-' . substr($digits, 3, 2);
            }
            return $m[1] . '-' . substr($digits, 0, 3) . '-' . substr($digits, 3, 3);
        }
        if (preg_match('/^(' . $p . ')-?(\d{3})-?(\d{2,3})$/', $raw, $m)) {
            return strtoupper($m[1]) . '-' . $m[2] . '-' . $m[3];
        }
        return $raw;
    }

    /**
     * Extrait le premier code dossier présent dans un texte (message actuel uniquement).
     */
    public static function extractDossierCode(string $text): string
    {
        $p = self::dossierPrefixPattern();
        if (preg_match('/\b((?:' . $p . '))-?(\d{3})-?(\d{2,3})\b/i', $text, $m)) {
            return strtoupper($m[1]) . '-' . $m[2] . '-' . $m[3];
        }
        if (preg_match('/\b((?:' . $p . '))(\d{5,6})\b/i', $text, $m)) {
            return self::normalizeDossierCode($m[1] . $m[2]);
        }
        return '';
    }

    /** Le client demande à vérifier / suivre un dossier (sans forcément donner le code). */
    public static function wantsDossierLookup(string $text): bool
    {
        $t = trim($text);
        if ($t === '') {
            return false;
        }
        if (self::extractDossierCode($t) !== '') {
            return true;
        }
        return (bool) preg_match(
            '/\b(v[eé]rif(ier|ication)?|suivre|suivi|statut|consulter|o[uù]\s+en\s+est|'
            . 'je\s+compte\s+v[eé]rif|'
            . 'mon\s+dossier|notre\s+dossier|num[eé]ro\s+de\s+dossier|code\s+(dossier|rdv|bourse|promo|colis|fret)|'
            . 'code\s+promo|entr[eé]e\s+express|dv\s+lottery|transfert\s+d[’\']?argent|'
            . 'check\s+(my\s+)?(file|application|dossier)|track\s+(my\s+)?(file|application|parcel|package))\b/iu',
            $t
        );
    }

    public static function askForDossierCodeReply(string $seed = ''): string
    {
        $variants = [
            "D’accord — indiquez-moi le numéro. "
                . "Par exemple OE-XXX-XXX (offre d’emploi), RDV-XXX-XXX, N-XXX-XXX (NIF), PP/PS/PB (passeport), B-XXX-XXX (bourse).",
            "Très bien. Quel est le code à vérifier ? "
                . "Formats : OE-…, RDV-…, N-…, V-…, AT-…, B-…, PP/PS/PB…",
            "Parfait. Donnez-moi le numéro (ex. OE-123-456, RDV-123-456, N-336-322) "
                . "et je regarde tout de suite ce que je trouve.",
            "Je m’en occupe. Envoyez simplement votre référence (OE-, RDV-, N-, AT-, B-, PP/PS/PB…).",
            "Pour que je trouve le bon dossier, quel code avez-vous reçu ? "
                . "Exemples : OE-123-456, RDV-789-012, N-336-322.",
            "Oui — j’ai besoin du numéro exact. Collez-le ici (offre OE-, rendez-vous RDV-, NIF N-, bourse B-…).",
            "Volontiers. Indiquez la référence complète, je vérifie immédiatement.",
            "C’est noté. Quel est votre code dossier ? Je traite dès que je l’ai.",
        ];
        if ($seed !== '') {
            $idx = abs((int) sprintf('%u', crc32($seed))) % count($variants);
            return $variants[$idx];
        }
        try {
            return $variants[random_int(0, count($variants) - 1)];
        } catch (Throwable $e) {
            return $variants[array_rand($variants)];
        }
    }

    /**
     * Recherche une offre Keyna par code promo CP-XXX-XXX.
     *
     * @return array<string,mixed>|null
     */
    public static function findOfferByPromoCode(string $code, $cfg = null, string $agentId = 'pub'): ?array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return null;
        }
        foreach ([$agentId, 'pub', 'site'] as $aid) {
            $d = self::load($cfg, $aid);
            foreach (self::normalizeOffers($d['offers'] ?? []) as $o) {
                $promo = strtoupper(trim((string) ($o['promo_code'] ?? $o['newsletter_code'] ?? '')));
                if ($promo === $code) {
                    return $o;
                }
            }
        }
        return null;
    }

    /**
     * Résumé public sûr d’un dossier / code (B, RDV, N, PB/PP/PS, V, CP, DV, EXC…).
     * Lit la base fichiers / stores et les offres Keyna pour CP.
     */
    public static function lookupDossierBrief(string $dossier, $cfg = null, string $agentId = 'site'): string
    {
        $dossier = self::normalizeDossierCode($dossier);
        $p = self::dossierPrefixPattern();
        if (!preg_match('/^(' . $p . ')-\d{3}-\d{2,3}$/', $dossier)) {
            return 'Format de numéro invalide. Formats : RDV, PP, PS, PB, V, AT, AB, OE, DV, EEC, TV, TC, TA, BH, BB, AV, B, N (ex. OE-XXX-XXX, AT-XXX-XX). '
                . 'Vérifiez l’écriture ou consultez https://paisiblefly.com/checking';
        }
        $root = dirname(__DIR__);
        if (is_array($cfg) && !empty($cfg['paths']['root'])) {
            $root = (string) $cfg['paths']['root'];
        }
        $prefix = explode('-', $dossier)[0];
        $typeLabel = self::dossierTypeLabel($prefix);
        $cat = self::dossierTypeCatalog();
        $gen = self::generatedDir($cfg);
        $fileHint = self::lookupDossierInAgentFiles($dossier, $cfg, $agentId);
        if ($fileHint === '' && $agentId !== 'site') {
            $fileHint = self::lookupDossierInAgentFiles($dossier, $cfg, 'site');
        }
        if ($fileHint === '' && $agentId !== 'pub') {
            $fileHint = self::lookupDossierInAgentFiles($dossier, $cfg, 'pub');
        }

        /* ——— Code promo / offre Keyna (CP) ——— */
        if ($prefix === 'CP') {
            $offer = self::findOfferByPromoCode($dossier, $cfg, $agentId);
            if (is_array($offer)) {
                $title = trim((string) ($offer['title'] ?? $offer['button_label'] ?? ''));
                $text = trim((string) ($offer['text'] ?? ''));
                if ($title === '' && $text !== '') {
                    $title = function_exists('mb_substr') ? mb_substr($text, 0, 80, 'UTF-8') : substr($text, 0, 80);
                }
                $line = 'Offre / code promo trouvé (' . $dossier . ') — type : ' . $typeLabel . '.';
                if ($title !== '') {
                    $line .= ' Titre : ' . $title . '.';
                }
                if ($text !== '') {
                    $snippet = function_exists('mb_substr') ? mb_substr($text, 0, 400, 'UTF-8') : substr($text, 0, 400);
                    $line .= ' Détail : ' . trim($snippet);
                }
                if ($fileHint !== '') {
                    $line .= "\n" . $fileHint;
                }
                return $line;
            }
            $line = 'Code promo ' . $dossier . ' non trouvé dans les offres Keyna actuelles. '
                . 'Vérifiez le numéro ou demandez la liste des offres en cours.';
            if ($fileHint !== '') {
                $line .= "\n" . $fileHint;
            }
            return $line;
        }

        /* Compte bourse radié */
        if (($prefix === 'B' || $prefix === 'T') && is_file($root . '/includes/PfAccountDelete.php')) {
            require_once $root . '/includes/PfAccountDelete.php';
            if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'isDeleted')) {
                try {
                    if (PfAccountDelete::isDeleted($dossier, $cfg)) {
                        return 'Ce numéro de dossier bourse n’existe plus (compte supprimé). Orienter vers support@paisiblefly.com ou une nouvelle candidature : https://paisiblefly.com/formulaire-bourse.php'
                            . ($fileHint !== '' ? "\n" . $fileHint : '');
                    }
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
        }

        /* ——— Bourse B / T ——— */
        if ($prefix === 'B' || $prefix === 'T') {
            $nom = '';
            $dec = '';
            $pct = null;
            $fraisPaye = false;
            $fraisConf = false;
            $locked = false;
            $found = false;
            $source = '';

            /* Source de vérité admin */
            if (is_file($root . '/includes/PfAccountDelete.php')) {
                require_once $root . '/includes/PfAccountDelete.php';
                if (class_exists('PfAccountDelete', false)) {
                    try {
                        if (method_exists('PfAccountDelete', 'isDeleted') && PfAccountDelete::isDeleted($dossier, $cfg)) {
                            return 'Ce numéro de dossier bourse n’existe plus (compte supprimé). Orienter vers support@paisiblefly.com ou une nouvelle candidature : https://paisiblefly.com/formulaire-bourse.php'
                                . ($fileHint !== '' ? "\n" . $fileHint : '');
                        }
                        if (method_exists('PfAccountDelete', 'existsOnServer') && PfAccountDelete::existsOnServer($dossier, $cfg)) {
                            $found = true;
                            $source = 'existsOnServer';
                        }
                        if (method_exists('PfAccountDelete', 'preview')) {
                            $prev = PfAccountDelete::preview($dossier, $cfg);
                            if (is_array($prev) && !empty($prev['ok']) && is_array($prev['profil'] ?? null)) {
                                $found = true;
                                $p = $prev['profil'];
                                $nom = trim((string) ($p['nom_complet'] ?? $nom));
                                if ($pct === null && isset($p['pourcentage']) && $p['pourcentage'] !== '' && $p['pourcentage'] !== null) {
                                    $pct = (int) $p['pourcentage'];
                                }
                                if ($dec === '' && $pct !== null) {
                                    $dec = $pct >= 50 ? 'Approuvée' : 'Refusée';
                                }
                                $source = $source !== '' ? $source : 'preview';
                            }
                        }
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
            }

            $metaCandidates = [];
            $mailLib = $root . '/includes/PfMail.php';
            if (is_file($mailLib)) {
                require_once $mailLib;
                if (class_exists('PfMail', false) && method_exists('PfMail', 'metaPath')) {
                    $metaCandidates[] = PfMail::metaPath($dossier);
                }
                if (class_exists('PfMail', false) && method_exists('PfMail', 'generatedDir')) {
                    try {
                        $mailGen = rtrim(str_replace('\\', '/', (string) PfMail::generatedDir()), '/');
                        $metaCandidates[] = $mailGen . '/meta_' . $dossier . '.json';
                        $metaCandidates[] = $mailGen . '/rappels/' . $dossier . '.json';
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
            }
            if (class_exists('PfAccountDelete', false) && method_exists('PfAccountDelete', 'generatedDir')) {
                try {
                    $adelGen = rtrim(str_replace('\\', '/', (string) PfAccountDelete::generatedDir($cfg)), '/');
                    $metaCandidates[] = $adelGen . '/meta_' . $dossier . '.json';
                    $metaCandidates[] = $adelGen . '/rappels/' . $dossier . '.json';
                } catch (Throwable $e) {
                    /* ignore */
                }
            }
            foreach ([
                $gen . '/meta_' . $dossier . '.json',
                $gen . '/rappels/' . $dossier . '.json',
                $gen . '/meta/' . $dossier . '.json',
                $root . '/generated/meta_' . $dossier . '.json',
                $root . '/generated/rappels/' . $dossier . '.json',
                $root . '/formulaire-bourse/generated/meta_' . $dossier . '.json',
                $root . '/formulaire-bourse/generated/rappels/' . $dossier . '.json',
                $root . '/connexion/' . $dossier . '/meta.json',
                $root . '/connexion/' . $dossier . '/data.json',
            ] as $extra) {
                $metaCandidates[] = $extra;
            }
            $metaCandidates = array_values(array_unique(array_filter($metaCandidates)));

            foreach ($metaCandidates as $mp) {
                if ($mp === '' || !is_file($mp)) {
                    continue;
                }
                $raw = json_decode((string) @file_get_contents($mp), true);
                if (!is_array($raw)) {
                    continue;
                }
                $hasSignal = trim((string) ($raw['nom_complet'] ?? '')) !== ''
                    || isset($raw['pourcentage'])
                    || trim((string) ($raw['decision'] ?? $raw['statut'] ?? '')) !== ''
                    || !empty($raw['frais_dossier_paye'])
                    || !empty($raw['frais_dossier_confirme'])
                    || !empty($raw['mails'])
                    || !empty($raw['email'])
                    || !empty($raw['programme'])
                    || filesize($mp) > 40;
                if (!$hasSignal) {
                    continue;
                }
                $found = true;
                if ($source === '') {
                    $source = basename(dirname($mp)) . '/' . basename($mp);
                }
                if ($nom === '') {
                    $nom = trim((string) ($raw['nom_complet'] ?? ''));
                    if ($nom === '') {
                        $nom = trim(implode(' ', array_filter([
                            (string) ($raw['prenom'] ?? ''),
                            (string) ($raw['nom'] ?? ''),
                            (string) ($raw['postnom'] ?? ''),
                        ])));
                    }
                }
                if ($pct === null && isset($raw['pourcentage']) && $raw['pourcentage'] !== '' && $raw['pourcentage'] !== null) {
                    $pct = (int) $raw['pourcentage'];
                }
                if ($dec === '') {
                    $decMeta = trim((string) ($raw['decision'] ?? $raw['statut'] ?? ''));
                    if ($decMeta !== '') {
                        $dec = $decMeta;
                    } elseif ($pct !== null) {
                        $dec = $pct >= 50 ? 'Approuvée' : 'Refusée';
                    }
                }
                if (!$fraisPaye) {
                    $fraisPaye = !empty($raw['frais_dossier_paye']);
                }
                if (!$fraisConf) {
                    $fraisConf = !empty($raw['frais_dossier_confirme'])
                        || !empty($raw['mails']['frais_admin_verified']);
                    if (!$fraisConf && class_exists('PfMail', false) && method_exists('PfMail', 'isFraisConfirm')) {
                        try {
                            $fraisConf = (bool) PfMail::isFraisConfirm($dossier, $raw);
                        } catch (Throwable $e) {
                            /* ignore */
                        }
                    }
                }
                if (!$locked) {
                    $locked = !empty($raw['mails']['account_locked']);
                }
                break;
            }

            $arch = $root . '/includes/CandidatureArchive.php';
            if (is_file($arch)) {
                require_once $arch;
                if (function_exists('loadCandidatureRecord')) {
                    try {
                        $rec = loadCandidatureRecord($root, $dossier);
                        if (is_array($rec) && !empty($rec['found'])) {
                            $found = true;
                            if ($source === '') {
                                $source = (string) ($rec['source'] ?? 'candidatures');
                            }
                            if ($nom === '') {
                                $nom = trim((string) ($rec['nom_complet'] ?? ''));
                            }
                            if ($pct === null && isset($rec['pourcentage']) && $rec['pourcentage'] !== '' && $rec['pourcentage'] !== null) {
                                $pct = (int) $rec['pourcentage'];
                            }
                            if ($dec === '' && $pct !== null) {
                                $dec = $pct >= 50 ? 'Approuvée' : 'Refusée';
                            }
                        }
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
                if (!$found && function_exists('findCandidatureFolder')) {
                    try {
                        $folder = findCandidatureFolder($root, $dossier);
                        if ($folder && is_dir($folder)) {
                            $found = true;
                            $source = 'candidatures/' . basename($folder);
                            $jsonPath = $folder . DIRECTORY_SEPARATOR . 'donnees_candidat.json';
                            if (is_file($jsonPath) && $nom === '') {
                                $raw = json_decode((string) @file_get_contents($jsonPath), true);
                                if (is_array($raw)) {
                                    $nom = trim((string) ($raw['Nom Complet'] ?? $raw['nom_complet'] ?? ''));
                                }
                            }
                        }
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
                /* Hub list (même source que Admin → Tous les dossiers) */
                if (!$found && function_exists('listNouvellesCandidaturesHub')) {
                    try {
                        foreach (listNouvellesCandidaturesHub($root, true) as $item) {
                            if (!is_array($item)) {
                                continue;
                            }
                            $dItem = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) ($item['dossier'] ?? '')) ?: '');
                            if ($dItem === $dossier) {
                                $found = true;
                                $source = 'hub candidatures';
                                if ($nom === '') {
                                    $nom = trim((string) ($item['nom_complet'] ?? ''));
                                }
                                break;
                            }
                        }
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
            }

            if (!$found) {
                $connDir = $root . '/connexion/' . $dossier;
                if (is_dir($connDir)) {
                    $found = true;
                    $source = 'connexion/' . $dossier;
                }
            }

            if ($found) {
                $line = 'Dossier bourse trouvé (' . $dossier . ').';
                if ($nom !== '') {
                    $line .= ' Candidat : ' . $nom . '.';
                }
                if ($dec !== '') {
                    $line .= ' Décision : ' . $dec . '.';
                }
                if ($pct !== null) {
                    $line .= ' Score profil : ' . $pct . ' %.';
                }
                if ($fraisConf) {
                    $line .= ' Frais de dossier : confirmés / compte vérifié.';
                } elseif ($fraisPaye) {
                    $line .= ' Frais de dossier : paiement déclaré (en attente de confirmation admin).';
                } else {
                    $line .= ' Frais de dossier 20 USD : non confirmés.';
                }
                if ($locked) {
                    $line .= ' Compte actuellement verrouillé (PIN / déblocage via espace étudiant).';
                }
                $line .= ' Espace résultats : https://paisiblefly.com/verification-etudiant.php';
                if ($fileHint !== '') {
                    $line .= "\n" . $fileHint;
                }
                return $line;
            }
        }

        /* ——— Rendez-vous ——— */
        if ($prefix === 'RDV') {
            $rdv = self::findRdvByCode($dossier, $root);
            if ($rdv) {
                $nom = trim((string) ($rdv['nom'] ?? $rdv['nom_complet'] ?? ''));
                $date = trim((string) ($rdv['date_rdv'] ?? $rdv['date'] ?? ''));
                $heure = trim((string) ($rdv['heure_rdv'] ?? $rdv['heure'] ?? ''));
                $st = trim((string) ($rdv['status'] ?? $rdv['statut'] ?? ''));
                $objet = trim((string) ($rdv['objet'] ?? ''));
                $line = 'Rendez-vous trouvé (' . $dossier . ').';
                if ($nom !== '') {
                    $line .= ' Client : ' . $nom . '.';
                }
                if ($objet !== '') {
                    $line .= ' Objet : ' . $objet . '.';
                }
                if ($date !== '') {
                    $line .= ' Date : ' . $date . ($heure !== '' ? ' à ' . $heure : '') . '.';
                }
                if ($st !== '') {
                    $line .= ' Statut : ' . $st . '.';
                }
                $line .= ' Annulation : https://paisiblefly.com/annulation-rendez-vous';
                if ($fileHint !== '') {
                    $line .= "\n" . $fileHint;
                }
                return $line;
            }
        }

        /* ——— NIF ——— */
        if ($prefix === 'N') {
            $nifLib = $root . '/includes/PfNifStore.php';
            if (is_file($nifLib)) {
                require_once $nifLib;
                if (class_exists('PfNifStore', false)) {
                    try {
                        $detail = method_exists('PfNifStore', 'adminDetail')
                            ? PfNifStore::adminDetail($dossier)
                            : PfNifStore::findByCode($dossier);
                        if (is_array($detail) && $detail) {
                            $nom = trim((string) ($detail['nom_complet'] ?? ''));
                            if ($nom === '' || $nom === '—') {
                                $nom = trim(implode(' ', array_filter([
                                    (string) ($detail['prenom'] ?? ''),
                                    (string) ($detail['nom'] ?? ''),
                                    (string) ($detail['postnom'] ?? ''),
                                ])));
                            }
                            $stLabel = trim((string) ($detail['status_label'] ?? $detail['status'] ?? ''));
                            $nifVal = trim((string) ($detail['nif_value'] ?? ''));
                            $paye = !empty($detail['is_paye']);
                            $parts = array('Demande NIF trouvée (' . $dossier . ').');
                            if ($nom !== '' && $nom !== '—') {
                                $parts[] = 'Demandeur : ' . $nom;
                            }
                            if ($stLabel !== '') {
                                $parts[] = 'Statut : ' . $stLabel;
                            }
                            if ($nifVal !== '') {
                                $parts[] = 'NIF publié : disponible.';
                            } else {
                                $parts[] = 'NIF pas encore publié.';
                            }
                            $parts[] = $paye ? 'Paiement : payé.' : 'Paiement : aucun reçu déclaré.';
                            if ($fileHint !== '') {
                                $parts[] = $fileHint;
                            }
                            return implode("\n\n", $parts);
                        }
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
            }
        }

        /* ——— Passeport PB / PP / PS ——— */
        if (in_array($prefix, ['PB', 'PP', 'PS'], true)) {
            $map = [
                'PB' => ['class' => 'PfPasseportBasicStore', 'label' => 'Basic', 'confirm' => 'pb-confirmation'],
                'PP' => ['class' => 'PfPasseportPremiumStore', 'label' => 'Premium', 'confirm' => 'pp-confirmation'],
                'PS' => ['class' => 'PfPasseportStandardStore', 'label' => 'Standard', 'confirm' => 'ps-confirmation'],
            ];
            $spec = $map[$prefix];
            $class = $spec['class'];
            $file = $root . '/includes/' . $class . '.php';
            if (is_file($file)) {
                require_once $file;
                if (class_exists($class, false) && method_exists($class, 'findByCode')) {
                    try {
                        $row = $class::findByCode($dossier);
                        if (is_array($row) && $row) {
                            $payload = [];
                            if (!empty($row['payload_json'])) {
                                $decoded = json_decode((string) $row['payload_json'], true);
                                if (is_array($decoded)) {
                                    $payload = $decoded;
                                }
                            }
                            $nom = trim(implode(' ', array_filter([
                                (string) ($payload['prenom'] ?? $row['prenom'] ?? ''),
                                (string) ($payload['nom'] ?? $row['nom'] ?? ''),
                                (string) ($payload['postnom'] ?? $row['postnom'] ?? ''),
                            ])));
                            $st = trim((string) ($row['status'] ?? $payload['status'] ?? ''));
                            $pay = strtolower(trim((string) ($payload['paiement'] ?? $payload['admin_paye'] ?? '')));
                            $line = 'Dossier passeport ' . $spec['label'] . ' trouvé (' . $dossier . ').';
                            if ($nom !== '') {
                                $line .= ' Demandeur : ' . $nom . '.';
                            }
                            if ($st !== '') {
                                $line .= ' Statut : ' . $st . '.';
                            }
                            if (in_array($pay, ['paye', 'payé', '1', 'oui', 'true'], true) || !empty($row['declared_paid'])) {
                                $line .= ' Paiement : déclaré / enregistré.';
                            } else {
                                $line .= ' Paiement : non confirmé — lien QR : https://paisiblefly.com/'
                                    . $spec['confirm'] . '.php?code=' . rawurlencode($dossier);
                            }
                            $line .= ' Page passeport : https://paisiblefly.com/passeport';
                            if ($fileHint !== '') {
                                $line .= "\n" . $fileHint;
                            }
                            return $line;
                        }
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
            }
        }

        /* ——— Tombola Visa TV ——— */
        if ($prefix === 'TV') {
            $tvPaths = array(
                $gen . '/tombola/' . $dossier . '.json',
                $root . '/generated/tombola/' . $dossier . '.json',
            );
            foreach ($tvPaths as $tvPath) {
                if (!is_file($tvPath)) {
                    continue;
                }
                $tvRaw = json_decode((string) @file_get_contents($tvPath), true);
                if (is_array($tvRaw)) {
                    return self::formatTvDossierCard($dossier, $tvRaw, $fileHint);
                }
            }
        }

        /* ——— Visa V (reservez-voyage) ——— */
        if ($prefix === 'V') {
            $voyageLib = $root . '/includes/PfVoyageStore.php';
            if (is_file($voyageLib)) {
                require_once $voyageLib;
                if (class_exists('PfVoyageStore', false) && method_exists('PfVoyageStore', 'get')) {
                    try {
                        $row = PfVoyageStore::get($dossier);
                        if (is_array($row) && $row) {
                            return self::formatVDossierCard($dossier, $row);
                        }
                    } catch (Throwable $e) {
                        /* ignore */
                    }
                }
            }
            foreach ([
                $gen . '/meta_' . $dossier . '.json',
                $gen . '/meta/' . $dossier . '.json',
                $gen . '/' . $dossier . '.json',
            ] as $path) {
                if (!is_file($path)) {
                    continue;
                }
                $raw = json_decode((string) @file_get_contents($path), true);
                if (is_array($raw)) {
                    return self::formatVDossierCard($dossier, $raw);
                }
            }
        }

        /* ——— Offre d’emploi OE / Agent de Terrain AT / Agent de Bureau AB ——— */
        if (in_array($prefix, ['OE', 'AT', 'AB'], true)) {
            $jobsHit = self::lookupJobsRecord($dossier, $root, $prefix);
            if ($prefix === 'AT') {
                if (is_array($jobsHit) || $fileHint !== '') {
                    $line = 'Code agent trouvé (' . $dossier . ') — type : Agent de Terrain. '
                        . 'Ce code identifie l’agent et n’affiche pas les informations de l’offre d’emploi. '
                        . 'Pour le suivi de candidature, utilisez le code de l’offre (OE-XXX-XXX).';
                    if ($fileHint !== '') {
                        $line .= "\n" . $fileHint;
                    }
                    $line .= ' Vérification documents : ' . self::checkingUrl($dossier);
                    return $line;
                }
            } elseif (is_array($jobsHit)) {
                $pl = is_array($jobsHit['payload'] ?? null) ? $jobsHit['payload'] : [];
                if ($prefix === 'OE') {
                    return self::formatOeDossierCard($dossier, $jobsHit, $pl, $fileHint);
                }
                $nom = trim((string) ($pl['nom_complet'] ?? $jobsHit['nom_complet'] ?? $jobsHit['nom'] ?? ''));
                $st = trim((string) ($jobsHit['status'] ?? $jobsHit['statut'] ?? $pl['status'] ?? ''));
                $oe = strtoupper(trim((string) ($jobsHit['offre_code'] ?? $pl['offre_code'] ?? '')));
                $line = 'Dossier agent de bureau trouvé (' . $dossier . ').';
                if ($nom !== '') {
                    $line .= ' Candidat : ' . $nom . '.';
                }
                if ($oe !== '') {
                    $line .= ' Code offre : ' . $oe . '.';
                }
                if ($st !== '') {
                    $line .= ' Statut : ' . $st . '.';
                } else {
                    $line .= ' Statut : en cours de traitement.';
                }
                if ($fileHint !== '') {
                    $line .= "\n" . $fileHint;
                }
                return $line;
            }
        }

        /* ——— Autres services : fichiers générés / admin ——— */
        $generic = self::lookupGeneratedRecord($dossier, $root, $gen);
        if (is_array($generic)) {
            $pl = is_array($generic['payload'] ?? null) ? $generic['payload'] : [];
            $nom = trim((string) ($pl['nom_complet'] ?? $generic['nom_complet'] ?? $generic['nom'] ?? ''));
            $st = trim((string) ($generic['status'] ?? $generic['statut'] ?? $generic['decision'] ?? $pl['status'] ?? ''));
            $line = 'Référence ' . $dossier . ' trouvée — service : ' . $typeLabel . '.';
            if ($nom !== '') {
                $line .= ' Nom : ' . $nom . '.';
            }
            if ($st !== '') {
                $line .= ' Statut : ' . $st . '.';
            }
            if ($fileHint !== '') {
                $line .= "\n" . $fileHint;
            }
            $line .= ' Vérification documents : ' . self::checkingUrl($dossier);
            return $line;
        }

        if ($fileHint !== '') {
            return 'Référence ' . $dossier . ' (' . $typeLabel . ') : pas de fiche principale trouvée, mais mention dans les fichiers Keyna.'
                . "\n" . $fileHint
                . "\nVérifiez l’écriture du code ou la plateforme : " . self::checkingUrl($dossier);
        }

        return 'Référence ' . $dossier . ' (' . $typeLabel . ') introuvable. '
            . 'Vérifiez si le code a été bien écrit. La personne peut aussi le contrôler sur la plateforme de vérification documents : '
            . self::checkingUrl($dossier);
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $pl
     */
    private static function formatOeDossierCard(string $dossier, array $row, array $pl, string $fileHint = ''): string
    {
        $nom = trim((string) ($pl['nom_complet'] ?? $row['nom_complet'] ?? $row['nom'] ?? ''));
        $approved = !empty($row['agent_valide']);
        $rejected = self::oeIsRejected($row);
        $genre = strtolower(trim((string) ($pl['genre'] ?? $pl['sexe'] ?? '')));
        $femme = $genre === 'f' || strpos($genre, 'fem') !== false;
        $when = '';
        $rawAt = trim((string) ($row['agent_valide_at'] ?? ''));
        if ($rejected) {
            $rawAt = trim((string) ($row['status_at'] ?? $row['reject_mail_at'] ?? ''));
        }
        if ($rawAt !== '') {
            try {
                $when = (new DateTimeImmutable($rawAt))
                    ->setTimezone(new DateTimeZone('Africa/Kinshasa'))
                    ->format('d/m/Y H:i');
            } catch (Throwable $e) {
                $when = $rawAt;
            }
        }
        if ($rejected) {
            $v = abs((int) sprintf('%u', crc32($dossier . '|' . $nom))) % 6;
            $opens = array(
                "😢 Nous sommes sincèrement désolés.",
                "😔 Nous regrettons de vous l’annoncer.",
                "😞 Désolé, cette candidature n’a pas abouti.",
                "💔 Nous sommes navrés pour cette personne.",
                "😢😔 Nous n’avons pas pu donner une suite favorable.",
                "🙁 Avec regret, le dossier n’est pas retenu.",
            );
            $mids = array(
                "Nous sommes désolés : nous n’avons pas pu approuver sa candidature. La décision finale est réfusée.",
                "L’analyse n’a pas permis d’approuver cette candidature. Décision finale : réfusé.",
                "Des aspects constatés sur le dossier empêchent l’approbation. La décision finale est réfusée.",
                "Nous n’avons pas pu retenir cette candidature après examen. La décision finale est réfusée.",
                "Le dossier a été étudié et n’est pas approuvé. Nous sommes désolés. Décision finale : réfusé.",
                "Paisible Fly n’a pas pu approuver sa candidature. La décision finale reste réfusée.",
            );
            $line = $opens[$v] . "\n\n"
                . "Décision finale : Réfusé\n"
                . 'Code : ' . $dossier . "\n";
            if ($nom !== '') {
                $line .= 'Nom complet : ' . $nom . "\n";
            }
            if ($when !== '') {
                $line .= 'Date de rejet : ' . $when . "\n";
            }
            $line .= "\n" . $mids[$v] . "\n"
                . 'La photo ci-dessus est celle du dossier. Appuyez sur Checking pour ouvrir ce dossier.';
            return $line;
        }
        if ($approved) {
            $line = "🎉 Félicitations ! 🎊\n\n"
                . "Décision finale : Approuvé\n"
                . 'Code : ' . $dossier . "\n";
            if ($nom !== '') {
                $line .= 'Nom complet : ' . $nom . "\n";
            }
            if ($when !== '') {
                $line .= 'Date d’approbation : ' . $when . "\n";
            }
            $line .= "\nVous êtes " . ($femme ? 'retenue' : 'retenu')
                . " officiellement. La photo ci-dessus est celle du dossier.\n"
                . 'Appuyez sur Checking pour ouvrir ce dossier.';
            return $line;
        }
        $line = 'Dossier ' . $dossier . " trouvé.\n"
            . "Décision finale : pas encore prise.\n";
        if ($nom !== '') {
            $line .= 'Nom complet : ' . $nom . "\n";
        }
        $line .= "\nLe dossier n’est pas encore approuvé. "
            . 'La photo est celle de la candidature. Appuyez sur Checking pour ouvrir ce dossier.';
        return $line;
    }

    /** @param array<string,mixed> $row */
    private static function oeIsRejected(array $row): bool
    {
        $st = strtolower(trim((string) ($row['status'] ?? $row['statut'] ?? '')));
        return in_array($st, array('rejete', 'rejeté', 'refuse', 'refusé', 'réfusé', 'rejected', 'non_retenu', 'non-retenu'), true);
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function formatVDossierCard(string $dossier, array $row): string
    {
        $nom = trim((string) ($row['nom'] ?? $row['nom_complet'] ?? ''));
        $st = trim((string) ($row['status_label'] ?? $row['status'] ?? $row['statut'] ?? $row['decision'] ?? ''));
        if ($st === '') {
            $st = 'enregistré';
        }
        $line = 'Voici ce que je trouve pour ' . $dossier . "\n"
            . 'Dossier visa trouvé (' . $dossier . ').';
        if ($nom !== '') {
            $line .= ' Client : ' . $nom . '.';
        }
        $line .= ' Statut : ' . $st . '.';
        $dest = self::visaDestinationLine($row);
        if ($dest !== '') {
            $line .= "\n" . $dest;
        }
        $line .= "\n\nVeuillez cliquer sur le bouton ci-dessous pour vérifier ces informations.";
        return $line;
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function formatTvDossierCard(string $dossier, array $row, string $fileHint = ''): string
    {
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $nom = trim((string) ($row['nom'] ?? $pl['nom_complet'] ?? ''));
        $part = trim((string) ($pl['type_label'] ?? $pl['type'] ?? ''));
        $st = strtolower(trim((string) ($row['status'] ?? $row['statut'] ?? $row['status_label'] ?? '')));
        $selected = in_array($st, array('selectionne', 'sélectionné', 'selectionné', 'retenu', 'gagne', 'gagné', 'ok', 'selected'), true);
        $refused = in_array($st, array('refuse', 'refusé', 'réfusé', 'non_retenu', 'non-retenu', 'non_selectionne', 'rejete', 'rejeté', 'perdu'), true);
        if ($selected) {
            $line = "🎉 Félicitations ! 🎊\n\n"
                . "Toutes nos félicitations" . ($nom !== '' ? (' ' . $nom) : '') . " ! 🥳✨\n"
                . "Vous êtes sélectionné(e) au Jeu Concours Tombola Visa 2ème Édition. 🏆✈️\n\n"
                . 'Code : ' . $dossier . "\n";
            if ($nom !== '') {
                $line .= 'Nom complet : ' . $nom . "\n";
            }
            if ($part !== '') {
                $line .= 'Participation : ' . $part . "\n";
            }
            $line .= "Statut : Sélectionné ✅\n"
                . "Pays attribué : à savoir au bureau\n\n"
                . "La photo ci-dessus est votre photo de profil. 📸\n"
                . 'Appuyez sur Checking pour ouvrir votre dossier dédié.';
            if ($fileHint !== '') {
                $line .= "\n" . $fileHint;
            }
            return $line;
        }
        $statut = $refused ? 'Non retenu' : 'En cours';
        $line = 'Voici ce que je trouve pour ' . $dossier . "\n"
            . 'Dossier Tombola Visa trouvé (' . $dossier . ').';
        if ($nom !== '') {
            $line .= ' Participant : ' . $nom . '.';
        }
        if ($part !== '') {
            $line .= ' Participation : ' . $part . '.';
        }
        $line .= ' Statut : ' . $statut . '.';
        if ($refused) {
            $line .= "\n\nNous sommes désolés, ce dossier n’a pas été retenu pour cette édition.";
        }
        $line .= "\n\nLa photo ci-dessus est celle du dossier. Appuyez sur Checking pour ouvrir ce dossier.";
        if ($fileHint !== '') {
            $line .= "\n" . $fileHint;
        }
        return $line;
    }

    /** Ligne WhatsApp : Destination : Suisse 🇨🇭 */
    private static function visaDestinationLine(array $row): string
    {
        $raw = trim((string) ($row['destination'] ?? $row['pays'] ?? ''));
        if ($raw === '' || $raw === '—') {
            return '';
        }
        $name = $raw;
        $iso = '';
        $file = __DIR__ . '/PfKeynaDestinations.php';
        if (is_file($file)) {
            require_once $file;
            if (class_exists('PfKeynaDestinations', false)) {
                if (method_exists('PfKeynaDestinations', 'find')) {
                    $hit = PfKeynaDestinations::find($raw);
                    if (is_array($hit) && trim((string) ($hit['name'] ?? '')) !== '') {
                        $name = trim((string) $hit['name']);
                    }
                }
                if (method_exists('PfKeynaDestinations', 'flagIso')) {
                    $iso = strtolower(trim((string) PfKeynaDestinations::flagIso($name)));
                    if ($iso === 'un') {
                        $iso = '';
                    }
                }
            }
        }
        $fold = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);
        $fold = strtr($fold, array(
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a', 'î' => 'i', 'ô' => 'o', 'ù' => 'u', 'ç' => 'c',
        ));
        $aliases = array(
            'switzerland' => array('Suisse', 'ch'),
            'swiss' => array('Suisse', 'ch'),
            'la suisse' => array('Suisse', 'ch'),
            'suisse' => array('Suisse', 'ch'),
            'greece' => array('Grèce', 'gr'),
            'grece' => array('Grèce', 'gr'),
            'turkey' => array('Turquie', 'tr'),
            'france' => array('France', 'fr'),
            'canada' => array('Canada', 'ca'),
            'belgique' => array('Belgique', 'be'),
            'belgium' => array('Belgique', 'be'),
            'espagne' => array('Espagne', 'es'),
            'spain' => array('Espagne', 'es'),
        );
        foreach ($aliases as $k => $pair) {
            if ($fold === $k || strpos($fold, $k) !== false) {
                $name = $pair[0];
                if ($iso === '') {
                    $iso = $pair[1];
                }
                break;
            }
        }
        $flag = self::isoToFlagEmoji($iso);
        return 'Destination : ' . $name . ($flag !== '' ? ' ' . $flag : '');
    }

    private static function isoToFlagEmoji(string $iso): string
    {
        $iso = strtolower(trim($iso));
        if (!preg_match('/^[a-z]{2}$/', $iso)) {
            return '';
        }
        $out = '';
        foreach (str_split($iso) as $ch) {
            $cp = 0x1F1E6 + (ord($ch) - 97);
            $out .= html_entity_decode('&#' . $cp . ';', ENT_NOQUOTES, 'UTF-8');
        }
        return $out;
    }

    public static function visaCandidatePhotoUrl(string $code): string
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^V-\d{3}-\d{3}$/', $code)) {
            return '';
        }
        return 'https://paisiblefly.com/api/photo-dossier.php?dossier=' . rawurlencode($code);
    }

    public static function jobsCandidatePhotoUrl(string $code): string
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^OE-\d{3}-\d{3}$/', $code)) {
            return '';
        }
        return 'https://paisiblefly.com/api/photo-jobs.php?code=' . rawurlencode($code);
    }

    public static function nifCandidatePhotoUrl(string $code): string
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^N-\d{3}-\d{3}$/', $code)) {
            return '';
        }
        return 'https://paisiblefly.com/checking?code=' . rawurlencode($code) . '&photo=1';
    }

    public static function tombolaCandidatePhotoUrl(string $code): string
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            return '';
        }
        /* Même URL publique que les mails / PDF — Meta + upload local WhatsApp. */
        return 'https://paisiblefly.com/checking?code=' . rawurlencode($code) . '&photo=1';
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function lookupJobsRecord(string $code, string $root, string $prefix): ?array
    {
        $dir = rtrim($root, '/\\') . '/generated/jobs';
        $direct = $dir . '/' . $code . '.json';
        if (is_file($direct)) {
            $raw = json_decode((string) @file_get_contents($direct), true);
            if (is_array($raw)) {
                return $raw;
            }
        }
        if ($prefix !== 'OE' || !is_dir($dir)) {
            return null;
        }
        foreach (glob($dir . '/AT-*.json') ?: [] as $jobFile) {
            $row = json_decode((string) @file_get_contents($jobFile), true);
            if (!is_array($row)) {
                continue;
            }
            $oe = strtoupper((string) ($row['offre_code'] ?? ''));
            if ($oe === '' && is_array($row['payload'] ?? null)) {
                $oe = strtoupper((string) ($row['payload']['offre_code'] ?? ''));
            }
            if ($oe === $code) {
                return $row;
            }
        }
        return null;
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function lookupGeneratedRecord(string $code, string $root, string $gen): ?array
    {
        $paths = [
            $gen . '/meta_' . $code . '.json',
            $gen . '/meta/' . $code . '.json',
            $gen . '/' . $code . '.json',
            $gen . '/rappels/' . $code . '.json',
            $root . '/generated/' . $code . '.json',
            $root . '/generated/meta_' . $code . '.json',
            $root . '/generated/nif/' . $code . '.json',
            $root . '/generated/jobs/' . $code . '.json',
            $root . '/generated/tombola/' . $code . '.json',
            $gen . '/tombola/' . $code . '.json',
            $root . '/appointments/' . $code . '.json',
            $root . '/generated/appointments/' . $code . '.json',
        ];
        foreach ($paths as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) @file_get_contents($path), true);
            if (is_array($raw)) {
                return $raw;
            }
        }
        return null;
    }

    /**
     * Réponse client claire à partir du résumé interne (sans hallucination LLM).
     */
    public static function formatDossierClientReply(string $dossier, string $summary): string
    {
        $dossier = strtoupper(trim($dossier));
        $summary = trim($summary);
        if ($summary === '') {
            return '';
        }
        $low = function_exists('mb_strtolower')
            ? mb_strtolower($summary, 'UTF-8')
            : strtolower($summary);
        $prefix = explode('-', $dossier)[0] ?? '';

        if (strpos($low, 'existe plus') !== false || strpos($low, 'radi') !== false && strpos($low, 'compte') !== false) {
            return "Le dossier {$dossier} n’existe plus (compte radié). Vous pouvez contacter support@paisiblefly.com ou déposer une nouvelle candidature : https://paisiblefly.com/formulaire-bourse.php";
        }
        if (strpos($low, 'code reconnu') !== false || strpos($low, 'en cours de mise en place') !== false || strpos($low, 'en préparation') !== false) {
            $label = self::dossierTypeLabel($prefix);
            return "Votre code **{$dossier}** correspond bien au service « {$label} ».\n"
                . trim(preg_replace('/^Code reconnu\s*:\s*[^.]*\.\s*/iu', '', $summary) ?? $summary);
        }
        if ($prefix === 'N' && strpos($low, 'demande nif') !== false
            && strpos($low, 'introuvable') === false && strpos($low, 'non trouvé') === false) {
            $body = trim((string) preg_replace('#https?://\S+#iu', '', $summary));
            $body = str_replace(array('**', '__'), '', $body);
            $body = trim((string) preg_replace("/[ \t]+\n/u", "\n", $body));
            $body = trim((string) preg_replace("/\n{3,}/", "\n\n", $body));
            if (stripos($body, 'Voici ce que je trouve') !== 0) {
                $body = 'Voici ce que je trouve pour ' . $dossier . " :\n\n" . $body;
            }
            return $body;
        }
        if (strpos($low, 'introuvable') !== false || strpos($low, 'non trouvé') !== false || strpos($low, 'invalide') !== false) {
            return "Je n’ai pas trouvé d’information pour **{$dossier}**. Vérifiez si le code a été bien écrit. "
                . "Vous pouvez aussi le contrôler vous-même sur notre plateforme de vérification documents : "
                . self::checkingUrl($dossier);
        }
        /* « trouvé » / « trouve » sans dépendre de l’accent UTF-8 du fichier source */
        $isFound = (strpos($low, 'trouv') !== false)
            || (strpos($low, 'dossier bourse') !== false)
            || (strpos($low, 'rendez-vous') !== false)
            || (strpos($low, 'demande nif') !== false)
            || (strpos($low, 'passeport') !== false)
            || (strpos($low, 'offre') !== false)
            || (strpos($low, 'code promo') !== false)
            || (strpos($low, 'visa') !== false)
            || (strpos($low, 'approuv') !== false)
            || (strpos($low, 'refus') !== false)
            || (strpos($low, 'score profil') !== false)
            || (strpos($low, 'frais de dossier') !== false);
        if (!$isFound && $summary !== '') {
            $isFound = true;
        }
        if (!$isFound) {
            return '';
        }
        $line = preg_replace('/\s*Espace r[eé]sultats\s*:.*/iu', '', $summary) ?? $summary;
        $line = preg_replace('/\s*Annulation\s*:.*/iu', '', $line) ?? $line;
        $line = preg_replace('/\s*Suivi\s*:.*/iu', '', $line) ?? $line;
        $line = trim($line);
        /* Mise en avant des infos clés (le chat affiche en grand via pf-emph) */
        $px = self::dossierPrefixPattern();
        $line = preg_replace(
            '/\b((?:' . $px . ')-\d{3}-\d{2,3})\b/i',
            '**$1**',
            $line
        ) ?? $line;
        $line = preg_replace(
            '/\b(Candidat|Client|Demandeur|Nom(?:\s+complet)?|Objet|Décision|Statut|Date|Heure|Score(?:\s+profil)?)\s*:\s*([^.]+)/iu',
            '$1 : **$2**',
            $line
        ) ?? $line;
        $out = (in_array($prefix, ['OE', 'V', 'TV'], true))
            ? $line
            : ("Voici ce que je trouve pour **{$dossier}** :\n" . $line);
        if ($prefix === 'RDV') {
            $out .= "\n\nAnnuler / reporter : https://paisiblefly.com/annulation-rendez-vous";
        } elseif ($prefix === 'N') {
            $out .= "\n\nSuivi NIF : https://paisiblefly.com/recherche-nif";
        } elseif (in_array($prefix, ['PB', 'PP', 'PS'], true)) {
            $out .= "\n\nPasseport : https://paisiblefly.com/passeport";
        } elseif (in_array($prefix, ['CF', 'TM', 'SC', 'TC', 'TA'], true)) {
            $out .= "\n\nFret & Transfert : https://paisiblefly.com/fret-transfert";
        } elseif (in_array($prefix, ['EXC', 'EEC', 'DV'], true)) {
            $out .= "\n\nImmigration : https://paisiblefly.com/immigration — Contact : https://paisiblefly.com/contacts";
        } elseif (in_array($prefix, ['B', 'T'], true)) {
            $out .= "\n\nPour consulter le détail / PIN : https://paisiblefly.com/verification-etudiant.php";
        } elseif ($prefix === 'TV') {
            $out .= "\n\nTombola Visa : https://paisiblefly.com/tombola-visa";
        }
        if (!in_array($prefix, ['OE', 'V', 'TV'], true) && stripos($out, '/checking') === false) {
            $out .= "\n\nPlateforme de vérification : " . self::checkingUrl($dossier);
        }
        return $out;
    }

    /** Boutons UI selon le type de code. Checking en premier (WhatsApp / Messenger). */
    public static function dossierUiButtons(string $dossier): array
    {
        $dossier = self::normalizeDossierCode($dossier);
        $prefix = strtoupper(explode('-', trim($dossier))[0] ?? '');
        $out = [
            ['label' => 'Checking', 'url' => self::checkingUrl($dossier), 'action' => 'link'],
        ];
        $extra = [];
        if ($prefix === 'RDV') {
            $extra[] = ['label' => 'Annulation RDV', 'url' => 'https://paisiblefly.com/annulation-rendez-vous', 'action' => 'link'];
            $extra[] = ['label' => 'Rendez-vous', 'url' => 'https://paisiblefly.com/rendez-vous', 'action' => 'link'];
        } elseif ($prefix === 'N') {
            $extra[] = ['label' => 'Recherche NIF', 'url' => 'https://paisiblefly.com/recherche-nif', 'action' => 'link'];
        } elseif (in_array($prefix, ['PB', 'PP', 'PS'], true)) {
            $extra[] = ['label' => 'Passeport', 'url' => 'https://paisiblefly.com/passeport', 'action' => 'link'];
        } elseif ($prefix === 'CP') {
            $extra[] = ['label' => 'Nos destinations', 'url' => 'https://paisiblefly.com/nos-destinations', 'action' => 'link'];
        } elseif (in_array($prefix, ['CF', 'TM', 'SC', 'TC', 'TA'], true)) {
            $extra[] = ['label' => 'Fret & Transfert', 'url' => 'https://paisiblefly.com/fret-transfert', 'action' => 'link'];
        } elseif (in_array($prefix, ['EXC', 'EEC', 'DV'], true)) {
            $extra[] = ['label' => 'Immigration', 'url' => 'https://paisiblefly.com/immigration', 'action' => 'link'];
        } elseif (in_array($prefix, ['B', 'T'], true)) {
            $extra[] = ['label' => 'Bourse (résultats)', 'url' => 'https://paisiblefly.com/verification-etudiant.php', 'action' => 'link'];
        } elseif ($prefix === 'TV') {
            $extra[] = ['label' => 'Tombola Visa', 'url' => 'https://paisiblefly.com/tombola-visa', 'action' => 'link'];
        }
        foreach ($extra as $b) {
            if (count($out) >= 3) {
                break;
            }
            $out[] = $b;
        }
        return $out;
    }

    /**
     * Diagnostic chemins dossier (admin / debug).
     * @return array<string,mixed>
     */
    public static function diagnoseDossierLookup(string $dossier, $cfg = null): array
    {
        $dossier = strtoupper(trim(preg_replace('/\s+/', '', $dossier) ?? $dossier));
        if (preg_match('/^(B|T)-?(\d{3})-?(\d{3})$/', $dossier, $m)) {
            $dossier = $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        $root = dirname(__DIR__);
        if (is_array($cfg) && !empty($cfg['paths']['root'])) {
            $root = (string) $cfg['paths']['root'];
        }
        $gen = self::generatedDir($cfg);
        $paths = [
            $gen . '/meta_' . $dossier . '.json',
            $gen . '/rappels/' . $dossier . '.json',
            $root . '/generated/meta_' . $dossier . '.json',
            $root . '/generated/rappels/' . $dossier . '.json',
            $root . '/formulaire-bourse/generated/meta_' . $dossier . '.json',
            $root . '/formulaire-bourse/generated/rappels/' . $dossier . '.json',
            $root . '/connexion/' . $dossier,
        ];
        $checks = [];
        foreach ($paths as $p) {
            $checks[] = [
                'path' => $p,
                'exists' => is_file($p) || is_dir($p),
                'type' => is_dir($p) ? 'dir' : (is_file($p) ? 'file' : 'missing'),
                'size' => is_file($p) ? (int) filesize($p) : null,
            ];
        }
        $exists = false;
        $deleted = false;
        if (is_file($root . '/includes/PfAccountDelete.php')) {
            require_once $root . '/includes/PfAccountDelete.php';
            if (class_exists('PfAccountDelete', false)) {
                $deleted = method_exists('PfAccountDelete', 'isDeleted') ? PfAccountDelete::isDeleted($dossier, $cfg) : false;
                $exists = method_exists('PfAccountDelete', 'existsOnServer') ? PfAccountDelete::existsOnServer($dossier, $cfg) : false;
            }
        }
        $folder = null;
        if (is_file($root . '/includes/CandidatureArchive.php')) {
            require_once $root . '/includes/CandidatureArchive.php';
            if (function_exists('findCandidatureFolder')) {
                $folder = findCandidatureFolder($root, $dossier);
            }
        }
        $brief = self::lookupDossierBrief($dossier, $cfg, 'pub');
        return [
            'success' => true,
            'dossier' => $dossier,
            'root' => $root,
            'generated' => $gen,
            'exists_on_server' => $exists,
            'is_deleted' => $deleted,
            'candidature_folder' => $folder,
            'paths' => $checks,
            'brief' => $brief,
            'client_reply' => self::formatDossierClientReply($dossier, $brief),
            'php' => PHP_VERSION,
            'opcache_enabled' => function_exists('opcache_get_status') ? !empty(opcache_get_status(false)['opcache_enabled']) : false,
        ];
    }

    /**
     * Cherche le code dossier dans les fichiers KB admin (gestion des fichiers Keyna).
     */
    private static function lookupDossierInAgentFiles(string $dossier, $cfg = null, string $agentId = 'site'): string
    {
        try {
            $d = self::load($cfg, $agentId);
        } catch (Throwable $e) {
            return '';
        }
        $files = self::normalizeFiles($d['files'] ?? []);
        if (!$files) {
            return '';
        }
        $hits = [];
        $needle = strtoupper($dossier);
        $digits = preg_replace('/\D/', '', $needle);
        foreach ($files as $f) {
            $name = (string) ($f['name'] ?? $f['file'] ?? '');
            $file = (string) ($f['file'] ?? '');
            $path = self::filesDir($cfg, $agentId) . '/' . $file;
            if (!is_file($path) || filesize($path) > 400000) {
                continue;
            }
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($ext, ['txt', 'md', 'csv', 'json', 'log'], true)) {
                /* Nom de fichier seulement */
                $blobName = strtoupper($name . ' ' . $file);
                if (strpos($blobName, $needle) !== false || ($digits !== '' && strpos($blobName, $digits) !== false)) {
                    $hits[] = 'Fichier KB « ' . ($name !== '' ? $name : $file) . ' » mentionne ce dossier.';
                }
                continue;
            }
            $txt = (string) @file_get_contents($path);
            if ($txt === '') {
                continue;
            }
            if (stripos($txt, $needle) === false && ($digits === '' || strpos($txt, $digits) === false)) {
                continue;
            }
            $snippet = '';
            $pos = stripos($txt, $needle);
            if ($pos === false && $digits !== '') {
                $pos = strpos($txt, $digits);
            }
            if ($pos !== false) {
                $start = max(0, $pos - 80);
                $snippet = trim(preg_replace('/\s+/', ' ', substr($txt, $start, 220)) ?? '');
            }
            $hits[] = 'Fichier KB « ' . ($name !== '' ? $name : $file) . ' »'
                . ($snippet !== '' ? (' : …' . $snippet . '…') : ' (référence trouvée).');
            if (count($hits) >= 3) {
                break;
            }
        }
        if (!$hits) {
            return '';
        }
        return 'Infos complémentaires (gestion fichiers Keyna) :' . "\n- " . implode("\n- ", $hits);
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function findRdvByCode(string $code, string $root): ?array
    {
        $dir = $root . '/appointments';
        if (!is_dir($dir)) {
            return null;
        }
        $normalize = static function (string $raw): string {
            $raw = trim($raw);
            if ($raw === '') {
                return '';
            }
            $c = strtoupper(preg_replace('/[^A-Z0-9]/', '', $raw) ?? '');
            if (preg_match('/^RDV(\d{6})$/', $c, $m)) {
                return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
            }
            if (preg_match('/^(\d{6})$/', $c, $m)) {
                return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
            }
            if (preg_match('/RDV.*?(\d{3}).*?(\d{3})/i', $raw, $m)) {
                return 'RDV-' . $m[1] . '-' . $m[2];
            }
            return '';
        };
        $want = $normalize($code);
        $wantDigits = preg_replace('/\D/', '', $want !== '' ? $want : $code) ?? '';
        if ($want === '' && $wantDigits === '') {
            return null;
        }

        $tryFile = static function (string $path) use ($want, $wantDigits, $normalize): ?array {
            if ($path === '' || !is_file($path)) {
                return null;
            }
            $data = json_decode((string) @file_get_contents($path), true);
            if (!is_array($data)) {
                return null;
            }
            $got = $normalize((string) ($data['code'] ?? $data['rdv_code'] ?? ''));
            $gotDigits = preg_replace('/\D/', '', $got !== '' ? $got : (string) ($data['code'] ?? '')) ?? '';
            if ($want !== '' && $got === $want) {
                return $data;
            }
            if ($wantDigits !== '' && strlen($wantDigits) === 6 && $gotDigits === $wantDigits) {
                return $data;
            }
            return null;
        };

        $indexFile = $dir . '/_codes_index.json';
        if (is_file($indexFile)) {
            $index = json_decode((string) @file_get_contents($indexFile), true);
            if (is_array($index)) {
                if ($want !== '' && !empty($index[$want])) {
                    $hit = $tryFile($dir . '/' . ltrim((string) $index[$want], '/\\'));
                    if ($hit) {
                        return $hit;
                    }
                }
                foreach ($index as $k => $fname) {
                    $kNorm = $normalize((string) $k);
                    $kDig = preg_replace('/\D/', '', $kNorm !== '' ? $kNorm : (string) $k) ?? '';
                    if (($want !== '' && $kNorm === $want) || ($wantDigits !== '' && $kDig === $wantDigits)) {
                        $hit = $tryFile($dir . '/' . ltrim((string) $fname, '/\\'));
                        if ($hit) {
                            return $hit;
                        }
                    }
                }
            }
        }

        /* Fichier direct RDV-XXX-XXX.json */
        if ($want !== '') {
            $direct = $tryFile($dir . '/' . $want . '.json');
            if ($direct) {
                return $direct;
            }
        }

        $files = @scandir($dir);
        if (!is_array($files)) {
            return null;
        }
        foreach ($files as $f) {
            if ($f === '.' || $f === '..' || $f === '_codes_index.json' || !preg_match('/\.json$/i', $f)) {
                continue;
            }
            $hit = $tryFile($dir . '/' . $f);
            if ($hit) {
                return $hit;
            }
            if ($wantDigits !== '' && stripos($f, $wantDigits) !== false) {
                $data = json_decode((string) @file_get_contents($dir . '/' . $f), true);
                if (is_array($data)) {
                    return $data;
                }
            }
        }
        return null;
    }

    /**
     * Notification cloche admin (chat Keyna).
     */
    public static function notifyAdminEvent(string $type, string $body = ''): bool
    {
        $lib = __DIR__ . '/PfAdminNotif.php';
        if (!is_file($lib)) {
            return false;
        }
        require_once $lib;
        if (!class_exists('PfAdminNotif', false)) {
            return false;
        }
        $type = strtolower(trim($type));
        if ($type === 'new_client') {
            return PfAdminNotif::push([
                'id' => 'agent:new:' . date('YmdHis') . ':' . substr(md5((string) microtime(true)), 0, 6),
                'type' => 'agent_client',
                'title' => 'Nouveau client — Keyna',
                'body' => $body !== '' ? $body : 'Un visiteur a démarré une conversation avec Keyna Lundvall.',
                'action' => '',
            ]);
        }
        if ($type === 'satisfied') {
            return PfAdminNotif::push([
                'id' => 'agent:ok:' . date('YmdHis') . ':' . substr(md5((string) microtime(true)), 0, 6),
                'type' => 'agent_satisfied',
                'title' => 'Client servi à 100%',
                'body' => $body !== '' ? $body : 'Un client a confirmé être satisfait après l’assistance Keyna.',
                'action' => '',
            ]);
        }
        if ($type === 'human_urgent' || $type === 'human') {
            return PfAdminNotif::push([
                'id' => 'agent:human:' . date('YmdHis') . ':' . substr(md5((string) microtime(true)), 0, 6),
                'type' => 'agent_human',
                'title' => 'Assistance humaine demandée',
                'body' => $body !== '' ? $body : 'Un client souhaite une assistance humaine urgente (chat Keyna).',
                'action' => '',
            ]);
        }
        if ($type === 'keyna_transfer_msg' || $type === 'keyna_leave_msg') {
            return PfAdminNotif::push([
                'id' => 'agent:kmsg:' . date('YmdHis') . ':' . substr(md5((string) microtime(true)), 0, 6),
                'type' => 'agent_human',
                'title' => 'Message transféré de Keyna',
                'body' => $body !== '' ? $body : 'Un client a laissé un message via Keyna pour l’administration.',
                'action' => '',
            ]);
        }
        return false;
    }

    /**
     * @param list<array{role:string,content:string}> $messages
     */
    private static function callOpenAiCompatible(
        string $apiKey,
        string $baseUrl,
        string $model,
        string $system,
        array $messages,
        float $temperature,
        int $maxTokens,
        string $orgId = ''
    ): string {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL requis pour l’Agent AI.');
        }
        $baseUrl = rtrim($baseUrl, '/');
        if (substr($baseUrl, -3) !== '/v1' && strpos($baseUrl, '/openai/v1') === false) {
            /* Azure / custom peuvent déjà contenir le chemin complet */
        }
        $url = $baseUrl . '/chat/completions';
        $payloadMessages = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) {
            $payloadMessages[] = $m;
        }
        $body = [
            'model' => $model,
            'messages' => $payloadMessages,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ];
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ];
        if ($orgId !== '') {
            $headers[] = 'OpenAI-Organization: ' . $orgId;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 90,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Erreur réseau LLM : ' . ($err ?: 'inconnu'));
        }
        $json = json_decode((string) $raw, true);
        if ($code >= 400 || !is_array($json)) {
            $msg = is_array($json) ? (string) ($json['error']['message'] ?? $json['message'] ?? '') : '';
            throw new RuntimeException($msg !== '' ? $msg : ('Erreur LLM HTTP ' . $code));
        }
        $text = (string) ($json['choices'][0]['message']['content'] ?? '');
        if ($text === '') {
            throw new RuntimeException('Réponse LLM vide.');
        }
        return $text;
    }

    /**
     * @param list<array{role:string,content:string}> $messages
     */
    private static function callAnthropic(
        string $apiKey,
        string $model,
        string $system,
        array $messages,
        float $temperature,
        int $maxTokens
    ): string {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL requis pour l’Agent AI.');
        }
        $url = 'https://api.anthropic.com/v1/messages';
        $body = [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'temperature' => $temperature,
            'system' => $system,
            'messages' => $messages,
        ];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-api-key: ' . $apiKey,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 60,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Erreur réseau Anthropic : ' . ($err ?: 'inconnu'));
        }
        $json = json_decode((string) $raw, true);
        if ($code >= 400 || !is_array($json)) {
            $msg = is_array($json) ? (string) ($json['error']['message'] ?? '') : '';
            throw new RuntimeException($msg !== '' ? $msg : ('Erreur Anthropic HTTP ' . $code));
        }
        $parts = $json['content'] ?? [];
        $text = '';
        if (is_array($parts)) {
            foreach ($parts as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'text') {
                    $text .= (string) ($part['text'] ?? '');
                }
            }
        }
        if ($text === '') {
            throw new RuntimeException('Réponse Anthropic vide.');
        }
        return $text;
    }
}
