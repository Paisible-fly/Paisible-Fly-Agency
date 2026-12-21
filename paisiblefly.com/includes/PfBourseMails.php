<?php
/**
 * Emails transactionnels — candidature bourse Paisible Fly.
 *
 * IMPORTANT : le mail agence « intégral » (tous les champs du formulaire)
 * est fourni par submissionAgencyFull() — ne pas le remplacer par un résumé court.
 */

class PfBourseMails
{
    public const AGENCY = 'infos@paisiblefly.com';
    public const FROM_CANDIDAT = 'Paisible Fly – Agency';
    public const FROM_SYSTEM = 'Système Paisible Fly';
    public const WA_CHANNEL = 'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22';
    public const VERIFY_URL = 'https://paisiblefly.com/verification-etudiant.php';

    public const SOCIAL = [
        'facebook'  => 'https://www.facebook.com/share/18wJabAkjM/?mibextid=wwXIfr',
        'instagram' => 'https://instagram.com/@paisible.fly',
        'tiktok'    => 'https://tiktok.com/@paisible_fly',
        'whatsapp'  => 'https://www.whatsapp.com/channel/0029VbBVBEZ7IUYOHThmce22',
    ];

    /** Délais relatifs (secondes) : étape 1 depuis soumission, puis depuis l’envoi de l’étape précédente. */
    public const SEQUENCE_GAPS = [
        1 => 17280,  // 4h48
        2 => 34560,  // 9h36
        3 => 51840,  // 14h24
        4 => 69120,  // 19h12
        5 => 86400,  // 24h00
    ];

    /** Cumuls depuis soumission (référence / docs) si chaque étape part à l’heure. */
    public const SEQUENCE_OFFSETS = [
        1 => 17280,   // 4h48
        2 => 51840,   // 14h24
        3 => 103680,  // 28h48
        4 => 172800,  // 48h
        5 => 259200,  // 72h
    ];

    public static function h($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    public static function wrap($title, $innerHtml)
    {
        $y = date('Y');
        return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . self::h($title) . '</title>'
            . '<style type="text/css">'
            . '@keyframes pfGlow{0%,100%{box-shadow:0 6px 18px rgba(201,162,39,.35);}50%{box-shadow:0 8px 28px rgba(201,162,39,.65);}}'
            . '.pf-btn{display:inline-block!important;background:linear-gradient(135deg,#c9a227 0%,#e8c547 50%,#c9a227 100%)!important;'
            . 'color:#1a1a2e!important;text-decoration:none!important;font-weight:700!important;font-size:15px!important;'
            . 'padding:14px 36px!important;border-radius:10px!important;letter-spacing:.4px!important;'
            . 'box-shadow:0 6px 18px rgba(201,162,39,.4)!important;transition:all .3s ease!important;'
            . 'animation:pfGlow 2.4s ease-in-out infinite!important;border:none!important;}'
            . '.pf-btn:hover{background:linear-gradient(135deg,#e8c547 0%,#f5d76e 50%,#e8c547 100%)!important;'
            . 'box-shadow:0 10px 32px rgba(232,197,71,.7)!important;transform:translateY(-2px)!important;}'
            . '.pf-social a{display:inline-block!important;width:52px!important;height:52px!important;line-height:52px!important;'
            . 'border-radius:50%!important;text-align:center!important;text-decoration:none!important;margin:0 8px 12px!important;'
            . 'font-size:13px!important;font-weight:700!important;color:#fff!important;transition:all .3s ease!important;'
            . 'box-shadow:0 4px 14px rgba(0,0,0,.18)!important;}'
            . '.pf-social a:hover{transform:scale(1.12)!important;box-shadow:0 8px 24px rgba(201,162,39,.55)!important;filter:brightness(1.12)!important;}'
            . '.pf-social .fb{background:#1877F2!important;}.pf-social .ig{background:linear-gradient(45deg,#f09433,#e6683c,#dc2743,#cc2366,#bc1888)!important;}'
            . '.pf-social .tt{background:#010101!important;}.pf-social .wa{background:#25D366!important;}'
            . 'p{margin:0 0 15px 0!important;line-height:1.7!important;}'
            . '</style></head><body style="margin:0;padding:0;background:#f0f2f5;font-family:Segoe UI,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f0f2f5;padding:28px 12px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 8px 32px rgba(26,26,46,.1);">'
            . '<tr><td style="background:linear-gradient(135deg,#1a1a2e 0%,#16213e 60%,#0f3460 100%);padding:28px 32px;text-align:center;">'
            . '<div style="font-size:22px;font-weight:700;color:#c9a227;letter-spacing:.5px;">Paisible Fly – Agency</div>'
            . '<div style="font-size:12px;color:rgba(255,255,255,.7);margin-top:6px;">Bourses d\'études &amp; mobilité internationale</div>'
            . '</td></tr>'
            . '<tr><td style="padding:32px 36px 24px;color:#2d2d3a;font-size:15px;">'
            . $innerHtml
            . '</td></tr>'
            . '<tr><td style="padding:18px 32px;background:#f8f9fb;border-top:1px solid #e8eaef;text-align:center;">'
            . '<p style="margin:0 0 6px 0;font-size:12px;color:#8892a0;">Paisible Fly – Agency · <a href="mailto:infos@paisiblefly.com" style="color:#c9a227;text-decoration:none;">infos@paisiblefly.com</a></p>'
            . '<p style="margin:0;font-size:11px;color:#aab2bd;">© ' . $y . ' — Message automatique, merci de ne pas répondre.</p>'
            . '</td></tr></table></td></tr></table></body></html>';
    }

    public static function p($text)
    {
        return '<p style="margin:0 0 15px 0;line-height:1.7;color:#2d2d3a;">' . $text . '</p>';
    }

    public static function btn($url, $label)
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:28px 0;"><tr><td align="center">'
            . '<a class="pf-btn" href="' . self::h($url) . '" target="_blank" rel="noopener" '
            . 'style="display:inline-block;background:linear-gradient(135deg,#c9a227,#e8c547,#c9a227);color:#1a1a2e;'
            . 'text-decoration:none;font-weight:700;font-size:15px;padding:14px 36px;border-radius:10px;'
            . 'box-shadow:0 6px 18px rgba(201,162,39,.4);">'
            . self::h($label) . '</a></td></tr></table>';
    }

    public static function socialBlock()
    {
        $s = self::SOCIAL;
        return '<div class="pf-social" style="text-align:center;margin:28px 0 12px;">'
            . '<a class="fb" href="' . self::h($s['facebook']) . '" target="_blank" rel="noopener" '
            . 'style="display:inline-block;width:52px;height:52px;line-height:52px;border-radius:50%;background:#1877F2;color:#fff;'
            . 'text-decoration:none;font-size:12px;font-weight:700;margin:0 8px 12px;box-shadow:0 4px 14px rgba(0,0,0,.18);">FB</a>'
            . '<a class="ig" href="' . self::h($s['instagram']) . '" target="_blank" rel="noopener" '
            . 'style="display:inline-block;width:52px;height:52px;line-height:52px;border-radius:50%;'
            . 'background:linear-gradient(45deg,#f09433,#e6683c,#dc2743,#cc2366,#bc1888);color:#fff;'
            . 'text-decoration:none;font-size:12px;font-weight:700;margin:0 8px 12px;box-shadow:0 4px 14px rgba(0,0,0,.18);">IG</a>'
            . '<a class="tt" href="' . self::h($s['tiktok']) . '" target="_blank" rel="noopener" '
            . 'style="display:inline-block;width:52px;height:52px;line-height:52px;border-radius:50%;background:#010101;color:#fff;'
            . 'text-decoration:none;font-size:12px;font-weight:700;margin:0 8px 12px;box-shadow:0 4px 14px rgba(0,0,0,.18);">TT</a>'
            . '<a class="wa" href="' . self::h($s['whatsapp']) . '" target="_blank" rel="noopener" '
            . 'style="display:inline-block;width:52px;height:52px;line-height:52px;border-radius:50%;background:#25D366;color:#fff;'
            . 'text-decoration:none;font-size:11px;font-weight:700;margin:0 8px 12px;box-shadow:0 4px 14px rgba(0,0,0,.18);">WA</a>'
            . '</div>';
    }

    private static function pack($subject, $innerHtml)
    {
        $html = self::wrap($subject, $innerHtml);
        $alt = html_entity_decode(
            preg_replace('/\s+/', ' ', strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html))),
            ENT_QUOTES,
            'UTF-8'
        );
        return [
            'subject' => $subject,
            'html'    => $html,
            'alt'     => trim((string) $alt),
        ];
    }

    /* ─── 1A Candidat immédiat ─── */
    public static function submissionCandidate($nom, $dossier)
    {
        $subject = 'Accusé de Réception – Inscription Bourse';
        $inner = self::p('Welcome ! Bonjour cher(e) <strong>' . self::h($nom) . '</strong>,')
            . self::p('nous vous accusons réception de votre dossier. Votre inscription sous le numéro <strong style="color:#c9a227;">'
                . self::h($dossier) . '</strong> a été enregistrée avec succès.')
            . self::p('Pour ne plus rien manquer de nos informations, offres et opportunités de voyage à travers le monde, '
                . 'veuillez rejoindre notre chaîne WhatsApp en cliquant sur le bouton ci-dessous.')
            . self::btn(self::WA_CHANNEL, 'Suivez-nous')
            . self::p('<span style="font-size:13px;color:#6b7280;">Votre PDF d\'accusé de réception est joint à cet e-mail.</span>');
        return self::pack($subject, $inner);
    }

    /**
     * Mail agence COMPLET (A→Z) — ne pas supprimer / remplacer.
     * Affiche toutes les données textuelles du formulaire + métadonnées.
     */
    public static function submissionAgencyFull(array $data, $dossier)
    {
        $rows = '';
        $add = function ($label, $value) use (&$rows) {
            $v = trim((string) $value);
            if ($v === '') {
                return;
            }
            $rows .= '<tr>'
                . '<td style="padding:10px 12px;border-bottom:1px solid #eef0f4;font-size:12px;color:#6b7280;width:38%;vertical-align:top;font-weight:600;">'
                . self::h($label) . '</td>'
                . '<td style="padding:10px 12px;border-bottom:1px solid #eef0f4;font-size:13px;color:#1a1a2e;vertical-align:top;">'
                . nl2br(self::h($v)) . '</td></tr>';
        };

        $add('Numéro de dossier', $dossier);
        $add('Date / heure (Kinshasa)', $data['submitted_at'] ?? date('d/m/Y H:i:s'));
        $add('Nom', $data['nom'] ?? '');
        $add('Post-nom', $data['postnom'] ?? '');
        $add('Prénom', $data['prenom'] ?? '');
        $add('Sexe', $data['sexe'] ?? '');
        $add('Date de naissance', $data['date_naissance'] ?? '');
        $add('Lieu de naissance', $data['lieu_naissance'] ?? '');
        $add('Nationalité', $data['nationalite'] ?? '');
        $add('État civil', $data['etat_civil'] ?? '');
        $add('Email', $data['email'] ?? '');
        $add('Téléphone', $data['telephone'] ?? '');
        $add('WhatsApp', $data['whatsapp'] ?? '');
        $add('Adresse actuelle', $data['adresse'] ?? '');
        $add('Ville', $data['ville'] ?? '');
        $add('Province', $data['province'] ?? '');
        $add('Pays de résidence', $data['pays_residence'] ?? '');
        $add('Niveau d\'études', $data['niveau_etudes'] ?? '');
        $add('Établissement', $data['etablissement'] ?? '');
        $add('Filière / Domaine', $data['filiere'] ?? ($data['domaine'] ?? ''));
        $add('Année académique', $data['annee_academique'] ?? '');
        $add('Moyenne / Mention', $data['moyenne'] ?? ($data['mention'] ?? ''));
        $add('Pays souhaité', $data['pays_souhaite'] ?? ($data['pays_etudes'] ?? ''));
        $add('Université / programme', $data['universite'] ?? ($data['programme'] ?? ''));
        $add('Langue d\'études', $data['langue'] ?? '');
        $add('Motivation', $data['motivation'] ?? ($data['lettre_motivation'] ?? ''));
        $add('Projet professionnel', $data['projet'] ?? ($data['projet_professionnel'] ?? ''));
        $add('Expérience', $data['experience'] ?? '');
        $add('Langues parlées', $data['langues_parlees'] ?? '');
        $add('Personne de contact', $data['contact_urgence_nom'] ?? ($data['personne_contact'] ?? ''));
        $add('Tél. contact', $data['contact_urgence_tel'] ?? '');
        $add('Comment avez-vous connu Paisible Fly ?', $data['source'] ?? ($data['connu_via'] ?? ''));
        $add('Message / remarques', $data['message'] ?? ($data['remarques'] ?? ''));
        $add('IP', $data['ip'] ?? '');
        $add('User-Agent', $data['user_agent'] ?? '');

        // Champs restants non listés (évite de perdre une info du formulaire)
        $known = [
            'submitted_at', 'nom', 'postnom', 'prenom', 'sexe', 'date_naissance', 'lieu_naissance',
            'nationalite', 'etat_civil', 'email', 'telephone', 'whatsapp', 'adresse', 'ville', 'province',
            'pays_residence', 'niveau_etudes', 'etablissement', 'filiere', 'domaine', 'annee_academique',
            'moyenne', 'mention', 'pays_souhaite', 'pays_etudes', 'universite', 'programme', 'langue',
            'motivation', 'lettre_motivation', 'projet', 'projet_professionnel', 'experience',
            'langues_parlees', 'contact_urgence_nom', 'personne_contact', 'contact_urgence_tel',
            'source', 'connu_via', 'message', 'remarques', 'ip', 'user_agent', 'dossier', 'dossier_number',
            'photo_path', 'photo_filename', 'pdf_path', 'accept_terms', 'csrf',
        ];
        foreach ($data as $k => $v) {
            if (in_array($k, $known, true)) {
                continue;
            }
            if (is_array($v) || is_object($v)) {
                continue;
            }
            $add(ucwords(str_replace('_', ' ', (string) $k)), $v);
        }

        $subject = 'Nouveau dépôt de dossier - Numéro : ' . $dossier;
        $inner = self::p('Vous venez de recevoir une <strong>nouvelle demande de bourse d\'études</strong> sur votre site.')
            . self::p('Ci-dessous l\'intégralité des informations fournies dans le formulaire de candidature.')
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" '
            . 'style="border:1px solid #e8eaef;border-radius:10px;overflow:hidden;margin:8px 0 20px;">'
            . $rows . '</table>'
            . self::p('La photo d\'identité est jointe à cet e-mail. Consultez aussi le dossier sur le tableau de bord.');

        return self::pack($subject, $inner);
    }

    /** Résumé court (CDC) — n’utilise que si besoin ; préférer submissionAgencyFull. */
    public static function submissionAgency($nomComplet, $email, $telephone, $dossier)
    {
        $subject = 'Nouveau dépôt de dossier - Numéro : ' . $dossier;
        $inner = self::p('Vous venez de recevoir une nouvelle demande de bourse d\'études sur votre site.')
            . self::p('<strong>Candidat(e) :</strong>')
            . '<ul style="margin:0 0 15px 20px;padding:0;line-height:1.8;color:#2d2d3a;">'
            . '<li style="margin-bottom:6px;"><strong>Nom :</strong> ' . self::h($nomComplet) . '</li>'
            . '<li style="margin-bottom:6px;"><strong>Mail :</strong> ' . self::h($email) . '</li>'
            . '<li style="margin-bottom:6px;"><strong>Téléphone :</strong> ' . self::h($telephone) . '</li>'
            . '<li style="margin-bottom:6px;"><strong>N° dossier :</strong> ' . self::h($dossier) . '</li>'
            . '</ul>'
            . self::p('Si vous souhaitez voir plus de détails, veuillez vérifier son dossier complet sur le tableau de bord.');
        return self::pack($subject, $inner);
    }

    /* ─── Séquence 5 rappels ─── */
    public static function step1Analyse()
    {
        $inner = self::p('Cher(e) candidat(e),')
            . self::p('nous sommes actuellement en train d\'analyser votre dossier. Prière de patienter, '
                . 'cette étape prend généralement moins de 24 heures.');
        return self::pack('Analyse de votre dossier', $inner);
    }

    public static function step2Traitement()
    {
        $inner = self::p('Merci pour votre patience.')
            . self::p('Nous traitons actuellement votre profil avec le plus grand soin afin de maximiser vos chances de réussite. '
                . 'Veuillez patienter avant d\'accéder à votre compte principal.');
        return self::pack('Traitement de votre profil', $inner);
    }

    public static function step3Reseaux()
    {
        $inner = self::p('Coucou ! J\'espère que vous allez bien.')
            . self::p('Sachez que l\'analyse de votre dossier progresse de manière très positive, '
                . 'et nous avons hâte de partager les résultats avec vous dans quelques heures.')
            . self::p('En attendant, nous vous invitons à rester connecté(e) avec nous en rejoignant nos réseaux sociaux ci-dessous.')
            . self::socialBlock();
        return self::pack('Restez actif et suivez notre actualité en ligne', $inner);
    }

    public static function step4Evaluation()
    {
        $inner = self::p('Soyez prêt(e) !')
            . self::p('Vos résultats seront bientôt disponibles en ligne. '
                . 'Nous vous souhaitons d\'avance bonne chance pour cette dernière ligne droite.');
        return self::pack('Évaluation de votre dossier en cours', $inner);
    }

    public static function step5Decision($dossier, $verifyUrl = null)
    {
        $url = $verifyUrl ?: self::VERIFY_URL;
        $inner = self::p('Très cher(e) candidat(e),')
            . self::p('votre dossier a été analysé minutieusement. Nous avons l\'honneur de vous annoncer '
                . 'que vous pouvez désormais vérifier vos résultats en cliquant sur le bouton ci-dessous.')
            . self::btn($url, 'Se connecter')
            . self::p('<strong>Note importante :</strong> Pour vous connecter, vous devez utiliser votre numéro de dossier '
                . '<strong style="color:#c9a227;">' . self::h($dossier) . '</strong> ainsi que l\'adresse email fournie lors de votre inscription. '
                . 'Bonne chance à vous !');
        return self::pack('Décision finale disponible', $inner);
    }

    public static function subjectForStep($step)
    {
        $map = [
            1 => 'Analyse de votre dossier',
            2 => 'Traitement de votre profil',
            3 => 'Restez actif et suivez notre actualité en ligne',
            4 => 'Évaluation de votre dossier en cours',
            5 => 'Décision finale disponible',
        ];
        return $map[(int) $step] ?? ('Rappel dossier – étape ' . $step);
    }

    public static function bodyForStep($step, $dossier, $verifyUrl = null)
    {
        $tpl = self::sequenceMail($step, '', $dossier, $verifyUrl);
        return $tpl['html'];
    }

    /**
     * Format attendu par cron-rappels.php
     * @return array{subject:string,html:string,alt:string}
     */
    public static function sequenceMail($step, $nomComplet, $dossier, $verifyUrl = null)
    {
        switch ((int) $step) {
            case 1: return self::step1Analyse();
            case 2: return self::step2Traitement();
            case 3: return self::step3Reseaux();
            case 4: return self::step4Evaluation();
            case 5: return self::step5Decision($dossier, $verifyUrl);
            default: return self::step1Analyse();
        }
    }
}
