<?php
declare(strict_types=1);
// =============================================================================
//  CONFIGURATION — modifiez uniquement cette section
// =============================================================================
define('SMTP_HOST', 'smtp.hostinger.com');
define('SMTP_PORT', 465);
define('SMTP_USER', 'infos@paisiblefly.com');
define('SMTP_PASS', 'VOTRE_MOT_DE_PASSE');   // ← remplacez ici
define('MAIL_TO',   'infos@paisiblefly.com');
define('MAIL_NAME', 'PaisibleFly');

// =============================================================================
//  SMTP — client SMTPS minimal (aucune dépendance externe)
// =============================================================================
function smtp_send(array $cfg): bool|string
{
    $sock = @fsockopen('ssl://' . SMTP_HOST, SMTP_PORT, $errno, $errstr, 15);
    if (!$sock) return "Connexion SMTP impossible : $errstr ($errno)";

    $rd = fn() => fgets($sock, 1024);
    $cm = function (string $c) use ($sock, $rd): string {
        fwrite($sock, $c . "\r\n");
        return $rd();
    };

    $rd();                                  // greeting
    $cm('EHLO localhost');
    $cm('AUTH LOGIN');
    $cm(base64_encode(SMTP_USER));
    $r = $cm(base64_encode(SMTP_PASS));
    if (!str_starts_with($r, '235')) { fclose($sock); return "Auth SMTP échouée : $r"; }

    $cm('MAIL FROM:<' . SMTP_USER . '>');
    $cm('RCPT TO:<' . MAIL_TO . '>');
    $cm('DATA');

    $bnd  = 'PART_' . md5(uniqid());
    $hdrs = implode("\r\n", [
        'MIME-Version: 1.0',
        "Content-Type: multipart/mixed; boundary=\"$bnd\"",
        'From: Formulaire Schengen <' . SMTP_USER . '>',
        'To: ' . MAIL_NAME . ' <' . MAIL_TO . '>',
        'Subject: ' . $cfg['subject'],
        'Date: ' . date('r'),
        $cfg['reply_to'] ? 'Reply-To: ' . $cfg['reply_to'] : '',
    ]);

    $body = "--$bnd\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n" . $cfg['html'] . "\r\n";
    foreach ($cfg['attach'] as $a) {
        $b64   = chunk_split(base64_encode($a['data']));
        $body .= "--$bnd\r\n"
               . "Content-Type: {$a['mime']}; name=\"{$a['name']}\"\r\n"
               . "Content-Transfer-Encoding: base64\r\n"
               . "Content-Disposition: attachment; filename=\"{$a['name']}\"\r\n\r\n"
               . $b64 . "\r\n";
    }
    $body .= "--$bnd--";

    $msg = preg_replace('/^\.$/m', '..', $hdrs . "\r\n\r\n" . $body);
    fwrite($sock, $msg . "\r\n.\r\n");
    $r = $rd();
    $cm('QUIT');
    fclose($sock);
    return str_starts_with($r, '250') ? true : "Envoi échoué : $r";
}

// =============================================================================
//  HANDLER AJAX (?action=submit)
// =============================================================================
if (($_GET['action'] ?? '') === 'submit') {
    header('Content-Type: application/json');

    $cl = fn(string $v) => htmlspecialchars(trim($v), ENT_QUOTES, 'UTF-8');
    $cb = fn(string $k) => isset($_POST[$k]) ? '&#9745;' : '&#9744;';

    // Champs texte
    $fields = [
        'f1','f2','f3','f4','f5','f6c','f6n','f6o','f7','f9x','f10','f11','f12x',
        'f13','f14','f15','f16','f17','f18s','f18f','f18d','f18n','f18t','f18l',
        'f19a','f19e','f19p','f20pn','f20pu','f21','f22','f24','f25','f26',
        'f27ar','f27de','f28d','f28v','f29i','f29f','f29u',
        'f30','f30a','f31','f31c','f31p','f32mo','f32so','f32s2','pd',
        'ard','arn','abn','apb','arm',
    ];
    $f = [];
    foreach ($fields as $k) $f[$k] = $cl($_POST[$k] ?? '');

    // Cases à cocher
    $checks = [
        'f8m','f8f','f9s','f9m','f9r','f9p','f9d','f9w',
        'f12a','f12b','f12c','f12d','f12e','f12f',
        'f20n','f20y',
        'f23a','f23b','f23c','f23d','f23e','f23f','f23g','f23h','f23i',
        'f27a','f27b','f27c','f28n','f28y',
        'f32a','f32s','f32ca','f32ch','f32cr','f32pa','f32pt','f32om',
        'f32si','f32sc','f32ac','f32ae','f32p2','f32o2',
        'aae','aap','aai','aab','aao',
        'dt','dm','di','dd','da',
        'vr','va','vc','vl',
    ];
    foreach ($checks as $k) $f[$k] = $cb($k);

    // Photo
    $att = [];
    if (!empty($_FILES['photo']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','webp'], true) && $_FILES['photo']['size'] < 5 * 1024 * 1024) {
            $att[] = ['data' => file_get_contents($_FILES['photo']['tmp_name']), 'name' => 'photo.' . $ext, 'mime' => 'image/' . $ext];
        }
    }

    // Signature
    $sd = $_POST['sd'] ?? '';
    if (!empty($sd) && str_starts_with($sd, 'data:image/png;base64,')) {
        $att[] = ['data' => base64_decode(substr($sd, 22)), 'name' => 'signature.png', 'mime' => 'image/png'];
    }

    // Email HTML
    $who = trim($f['f3'] . ' ' . $f['f1']) ?: 'Inconnu';
    $sig = !empty($sd) ? '<em>(signature en pièce jointe)</em>' : '<em>Non fournie</em>';

    ob_start(); ?>
    <!DOCTYPE html><html><head><meta charset="UTF-8">
    <style>
      body { font-family: Arial, sans-serif; font-size: 12px; }
      h1   { font-size: 15px; color: #003399; text-align: center; border-bottom: 2px solid #003399; padding-bottom: 8px; }
      h2   { font-size: 12px; color: #003399; border-bottom: 1px solid #ddd; padding-bottom: 2px; margin: 12px 0 4px; }
      table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
      td    { padding: 4px 8px; border: 1px solid #ddd; font-size: 11px; vertical-align: top; }
      td.l  { background: #f0f4ff; font-weight: bold; width: 38%; }
    </style>
    </head><body>
    <h1>&#127466;&#127482; Demande de visa Schengen &mdash; <?= $who ?></h1>

    <h2>Identité</h2>
    <table>
      <tr><td class="l">1. Nom</td><td><?= $f['f1'] ?></td></tr>
      <tr><td class="l">2. Nom naissance</td><td><?= $f['f2'] ?></td></tr>
      <tr><td class="l">3. Prénom</td><td><?= $f['f3'] ?></td></tr>
      <tr><td class="l">4. Date naissance</td><td><?= $f['f4'] ?></td></tr>
      <tr><td class="l">5. Lieu naissance</td><td><?= $f['f5'] ?></td></tr>
      <tr><td class="l">6. Pays naissance</td><td><?= $f['f6c'] ?></td></tr>
      <tr><td class="l">Nationalité naissance</td><td><?= $f['f6n'] ?></td></tr>
      <tr><td class="l">Autres nationalités</td><td><?= $f['f6o'] ?></td></tr>
      <tr><td class="l">7. Nationalité actuelle</td><td><?= $f['f7'] ?></td></tr>
      <tr><td class="l">8. Sexe</td><td>M <?= $f['f8m'] ?> &nbsp; F <?= $f['f8f'] ?></td></tr>
      <tr><td class="l">9. État civil</td><td>Célibataire <?= $f['f9s'] ?> &bull; Marié <?= $f['f9m'] ?> &bull; Union <?= $f['f9r'] ?> &bull; Séparé <?= $f['f9p'] ?> &bull; Divorcé <?= $f['f9d'] ?> &bull; Veuf <?= $f['f9w'] ?></td></tr>
      <tr><td class="l">10. Mineur / tuteur</td><td><?= $f['f10'] ?></td></tr>
      <tr><td class="l">11. N° identité</td><td><?= $f['f11'] ?></td></tr>
    </table>

    <h2>Document de voyage</h2>
    <table>
      <tr><td class="l">12. Type</td><td>Ordinaire <?= $f['f12a'] ?> &bull; Diplomatique <?= $f['f12b'] ?> &bull; Officiel <?= $f['f12c'] ?> &bull; Service <?= $f['f12d'] ?> &bull; Spécial <?= $f['f12e'] ?> <?= $f['f12x'] ?></td></tr>
      <tr><td class="l">13. Numéro</td><td><?= $f['f13'] ?></td></tr>
      <tr><td class="l">14. Délivrance</td><td><?= $f['f14'] ?></td></tr>
      <tr><td class="l">15. Valable jusqu'au</td><td><?= $f['f15'] ?></td></tr>
      <tr><td class="l">16. Pays délivrance</td><td><?= $f['f16'] ?></td></tr>
      <tr><td class="l">17. Autorité</td><td><?= $f['f17'] ?></td></tr>
    </table>

    <h2>Coordonnées</h2>
    <table>
      <tr><td class="l">19. Adresse</td><td><?= $f['f19a'] ?></td></tr>
      <tr><td class="l">Email</td><td><?= $f['f19e'] ?></td></tr>
      <tr><td class="l">Téléphone</td><td><?= $f['f19p'] ?></td></tr>
      <tr><td class="l">20. Autre résidence</td><td>Non <?= $f['f20n'] ?> &bull; Oui <?= $f['f20y'] ?> &mdash; <?= $f['f20pn'] ?> <?= $f['f20pu'] ?></td></tr>
    </table>

    <h2>Emploi</h2>
    <table>
      <tr><td class="l">21. Profession</td><td><?= $f['f21'] ?></td></tr>
      <tr><td class="l">22. Employeur</td><td><?= $f['f22'] ?></td></tr>
    </table>

    <h2>Voyage</h2>
    <table>
      <tr><td class="l">23. Motif</td><td>Tourisme <?= $f['f23a'] ?> &bull; Affaires <?= $f['f23b'] ?> &bull; Famille <?= $f['f23c'] ?> &bull; Culturel <?= $f['f23d'] ?> &bull; Sports <?= $f['f23e'] ?> &bull; Officiel <?= $f['f23f'] ?> &bull; Médical <?= $f['f23g'] ?> &bull; Études <?= $f['f23h'] ?> &bull; Transit <?= $f['f23i'] ?></td></tr>
      <tr><td class="l">24. Informations complémentaires</td><td><?= $f['f24'] ?></td></tr>
      <tr><td class="l">25. Destination</td><td><?= $f['f25'] ?></td></tr>
      <tr><td class="l">26. 1ère entrée</td><td><?= $f['f26'] ?></td></tr>
      <tr><td class="l">27. Entrées</td><td>Une <?= $f['f27a'] ?> &bull; Deux <?= $f['f27b'] ?> &bull; Multiples <?= $f['f27c'] ?></td></tr>
      <tr><td class="l">Arrivée</td><td><?= $f['f27ar'] ?></td></tr>
      <tr><td class="l">Départ</td><td><?= $f['f27de'] ?></td></tr>
      <tr><td class="l">28. Empreintes</td><td>Non <?= $f['f28n'] ?> &bull; Oui <?= $f['f28y'] ?> &mdash; <?= $f['f28d'] ?> <?= $f['f28v'] ?></td></tr>
      <tr><td class="l">29. Autorisation finale</td><td><?= $f['f29i'] ?> | <?= $f['f29f'] ?> &rarr; <?= $f['f29u'] ?></td></tr>
    </table>

    <h2>Hébergement &amp; Frais</h2>
    <table>
      <tr><td class="l">30. Invitant</td><td><?= $f['f30'] ?><br><?= $f['f30a'] ?></td></tr>
      <tr><td class="l">31. Entreprise</td><td><?= $f['f31'] ?><br><?= $f['f31c'] ?></td></tr>
      <tr><td class="l">32. Frais couverts</td><td>Demandeur <?= $f['f32a'] ?> &bull; Parrain <?= $f['f32s'] ?><br>Espèces <?= $f['f32ca'] ?> &bull; Chèques <?= $f['f32ch'] ?> &bull; Carte <?= $f['f32cr'] ?></td></tr>
    </table>

    <h2>Signature</h2>
    <table>
      <tr><td class="l">Lieu et date</td><td><?= $f['pd'] ?></td></tr>
      <tr><td class="l">Signature</td><td><?= $sig ?></td></tr>
    </table>

    <p style="font-size:10px;color:#888;text-align:center;margin-top:16px">
      Envoyé le <?= date('d/m/Y à H:i:s') ?> &mdash; PaisibleFly Formulaire Schengen
    </p>
    </body></html>
    <?php
    $html = ob_get_clean();

    $res = smtp_send([
        'subject'  => 'Visa Schengen — ' . $who . ' — ' . date('d/m/Y H:i'),
        'html'     => $html,
        'reply_to' => $f['f19e'] ?: '',
        'attach'   => $att,
    ]);

    if ($res === true) {
        echo json_encode(['ok' => true, 'message' => 'Email envoyé avec succès !']);
    } else {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $res]);
    }
    exit;
}

// =============================================================================
//  TRADUCTIONS — 8 langues
// =============================================================================
$allLangs = ['fr', 'en', 'es', 'pt', 'de', 'it', 'ar', 'zh'];

$flags = [
    'fr' => '&#127467;&#127479;',
    'en' => '&#127468;&#127463;',
    'es' => '&#127466;&#127480;',
    'pt' => '&#127477;&#127481;',
    'de' => '&#127465;&#127466;',
    'it' => '&#127470;&#127481;',
    'ar' => '&#127462;&#127466;',
    'zh' => '&#127464;&#127475;',
];

$names = [
    'fr' => 'Français',
    'en' => 'English',
    'es' => 'Español',
    'pt' => 'Português',
    'de' => 'Deutsch',
    'it' => 'Italiano',
    'ar' => 'العربية',
    'zh' => '中文',
];

// Clé commune à toutes les langues (libellés officiels bilingues FR/EN conservés)
// Seuls les éléments d'interface sont traduits.
$T = [];

// --- FRANÇAIS ----------------------------------------------------------------
$T['fr'] = [
    'title1'    => 'Demande de visa Schengen',
    'title2'    => 'Application for Schengen Visa',
    'free'      => 'Imprimé gratuit &bull; This application form is free',
    'photo'     => 'PHOTO',
    'photo_hint'=> 'Cliquez pour télécharger',
    'adm1'      => 'PARTIE RÉSERVÉE À L\'ADMINISTRATION',
    'adm2'      => 'FOR OFFICIAL USE ONLY',
    'req_date'  => 'Date de la demande :',
    'req_num'   => 'Numéro de la demande de visa :',
    'sub_at'    => 'Demande présentée à :',
    'embassy'   => 'Ambassade / Consulat',
    'provider'  => 'Prestataire de services',
    'interm'    => 'Intermédiaire commercial',
    'border'    => 'Frontière (nom)',
    'other'     => 'Autres',
    'proc_by'   => 'Dossier traité par :',
    'docs'      => 'Documents présentés :',
    'doc_t'     => 'Document de voyage',
    'doc_m'     => 'Moyens de subsistance',
    'doc_i'     => 'Invitation',
    'doc_tr'    => 'Moyen de transport',
    'doc_ins'   => 'Assurance médicale',
    'remarks'   => 'Remarques :',
    'visa_dec'  => 'Décision concernant le visa :',
    'refused'   => 'Refusé',
    'visa_a'    => 'VISA A',
    'visa_c'    => 'VISA C',
    'visa_ltd'  => 'Validité territoriale limitée',
    // Libellés des champs (bilingues officiels)
    'f1'        => '1. Nom(s) de famille / Surname(s) :',
    'f2'        => '2. Nom(s) de naissance / Surname at birth :',
    'f3'        => '3. Prénom(s) / First name(s) :',
    'f4'        => '4. Date de naissance / Date of birth :',
    'f5'        => '5. Lieu de naissance / Place of birth :',
    'f6c'       => '6. Pays de naissance / Country of birth :',
    'f6n'       => 'Nationalité de naissance / Nationality at birth :',
    'f6o'       => 'Autres nationalités / Other nationalities :',
    'f7'        => '7. Nationalité actuelle / Current nationality :',
    'f8'        => '8. Sexe / Sex :',
    'male'      => 'Masculin / Male',
    'female'    => 'Féminin / Female',
    'f9'        => '9. État civil / Marital status :',
    'ms_single' => 'Célibataire / Single',
    'ms_mar'    => 'Marié(e) / Married',
    'ms_reg'    => 'Union enregistrée / Registered union',
    'ms_sep'    => 'Séparé(e) / Separated',
    'ms_div'    => 'Divorcé(e) / Divorced',
    'ms_wid'    => 'Veuf / Veuve / Widow-er',
    'ms_oth'    => 'Autres / Other :',
    'f10'       => '10. En cas de mineur : autorité parentale / tuteur légal / In case of minor :',
    'f11'       => '11. Numéro du document national d\'identité / National identity number :',
    'f12'       => '*12. Type de document de voyage / Travel document type :',
    'p1'        => 'Passeport ordinaire / Ordinary passport',
    'p2'        => 'Passeport diplomatique / Diplomatic passport',
    'p3'        => 'Passeport officiel / Official passport',
    'p4'        => 'Passeport de service / Service passport',
    'p5'        => 'Passeport spécial / Special passport',
    'p6'        => 'Autre (précisez) / Other :',
    'f13'       => '13. Numéro / Travel document number :',
    'f14'       => '14. Date de délivrance / Date of issue :',
    'f15'       => '15. Valable jusqu\'au / Valid until :',
    'f16'       => '16. Délivré par (pays) / Issued by (country) :',
    'f17'       => '*17. Autorité ayant délivré le document / Issuing authority :',
    'f18'       => '*18. Données personnelles du membre de la famille UE/EEE/CH :',
    'sl'        => 'Nom / Surname :',
    'fl'        => 'Prénom / First name :',
    'dl'        => 'Date naissance / DOB :',
    'nl'        => 'Nationalité / Nationality :',
    'tl'        => 'N° doc. voyage / Travel doc. :',
    'll'        => 'Lien / Relationship :',
    'f19'       => '19. Adresse postale et e-mail / Home address and e-mail :',
    'ph_l'      => 'Téléphone / Telephone :',
    'f20'       => '20. Résidence dans un autre pays / Residence in another country :',
    'no'        => 'Non / No',
    'yes'       => 'Oui / Yes',
    'permit_l'  => 'Permis de résidence / Residence permit',
    'num_l'     => 'n°',
    'valid_l'   => 'valable jusqu\'au',
    'f21'       => '*21. Profession actuelle / Current occupation :',
    'f22'       => '*22. Employeur, adresse et téléphone / Employer, address and telephone :',
    'f23'       => '23. Motif(s) du voyage / Main purpose(s) of the journey :',
    'pur1'      => 'Tourisme / Tourism',
    'pur2'      => 'Affaires / Business',
    'pur3'      => 'Visite famille / amis / Visiting family or friends',
    'pur4'      => 'Culturel / Cultural',
    'pur5'      => 'Sports / Sports',
    'pur6'      => 'Visite officielle / Official visit',
    'pur7'      => 'Médical / Medical reasons',
    'pur8'      => 'Études / Study',
    'pur9'      => 'Transit aéroportuaire / Airport transit',
    'f24'       => '24. Informations complémentaires / Additional information :',
    'f25'       => '25. État(s) membre(s) de destination / Member State(s) of main destination :',
    'f26'       => '26. État membre de première entrée / Member State of first entry :',
    'f27'       => '27. Nombre d\'entrées / Number of entries :',
    'en1'       => 'Une / One entry',
    'en2'       => 'Deux / Two entries',
    'en3'       => 'Multiples / Multiple entries',
    'arr_l'     => 'Date d\'arrivée prévue / Intended arrival :',
    'dep_l'     => 'Date de départ prévue / Intended departure :',
    'f28'       => '28. Empreintes déjà enregistrées / Fingerprints collected previously :',
    'fp0'       => 'NON / no',
    'fp1'       => 'OUI / yes',
    'dik_l'     => 'Date si connue / Date if known :',
    'vn_l'      => 'N° visa / Visa number :',
    'f29'       => '29. Autorisation d\'entrée destination finale / Entry permit :',
    'ib_l'      => 'Délivré par / Issued by :',
    'vf_l'      => 'De / From :',
    'ut_l'      => 'Jusqu\'au / Until :',
    'f30'       => '*30. Nom(s) et prénom(s) de la / des personne(s) invitante(s) / Inviting person(s) :',
    'addr_l'    => 'Adresse et e-mail / Address and e-mail :',
    'f31'       => '*31. Nom et adresse de l\'entreprise invitante / Inviting company :',
    'cont_l'    => 'Personne de contact / Contact person :',
    'org_ph_l'  => 'Téléphone / Telephone :',
    'f32'       => '*32. Les frais de voyage et de séjour sont couverts / Cost of stay is covered :',
    'by_self'   => 'par le demandeur / by applicant',
    'by_spon'   => 'par un parrain / by a sponsor :',
    'means_l'   => 'Moyens de subsistance / Means :',
    'cash'      => 'Espèces / Cash',
    'cheques'   => 'Chèques voyage / Traveller\'s cheques',
    'credit'    => 'Carte de crédit / Credit card',
    'p_accom'   => 'Hébergement prépayé / Pre-paid accommodation',
    'p_trans'   => 'Transport prépayé / Pre-paid transport',
    'other_m'   => 'Autres / Other',
    'in_boxes'  => 'indiqué aux cases 30 / 31',
    'other_sp'  => 'autre / other',
    'accom_p'   => 'Hébergement fourni / Accommodation provided',
    'all_exp'   => 'Tous frais couverts / All expenses covered',
    'pd_l'      => 'Lieu et date / Place and date :',
    'sig_l'     => 'Signature (mineur : autorité parentale / for minors : legal guardian) :',
    'sig_draw'  => 'Signez ici avec la souris ou le doigt',
    'sig_clear' => 'Effacer',
    'sig_ok'    => 'Valider',
    'btn_pdf'   => 'Enregistrer en PDF',
    'btn_email' => 'Envoyer le formulaire',
    'sending'   => 'Envoi en cours\u2026',
    'ok_msg'    => 'Formulaire envoy\u00e9 avec succ\u00e8s\u00a0!',
    'err_msg'   => 'Erreur lors de l\u2019envoi. V\u00e9rifiez le mot de passe SMTP.',
    'leg1'      => 'Je suis conscient(e) et j\'accepte que toute information volontairement fausse ou incomplète peut entraîner un refus de visa, l\'annulation d\'un visa déjà accordé ou des poursuites judiciaires en vertu de la législation de l\'État membre dans lequel la demande est déposée.',
    'leg2'      => 'Je fournis les données personnelles nécessaires à l\'examen de ma demande. Elles seront traitées conformément au règlement (CE) n° 767/2008 (règlement VIS). Je m\'engage à quitter le territoire des États membres avant l\'expiration du visa accordé. La possession d\'un visa ne constitue qu\'une des conditions d\'entrée sur le territoire européen des États membres.',
    'fn1'       => '* Les membres de la famille d\'un ressortissant UE/EEE/CH ne remplissent pas les rubriques 21, 22, 30, 31 et 32 (marquées *).',
    'fn2'       => '* Les rubriques 1 à 3 doivent être remplies conformément aux données figurant dans le document de voyage.',
];

// --- ENGLISH -----------------------------------------------------------------
$T['en'] = [
    'title1'    => 'Application for Schengen Visa',
    'title2'    => 'Demande de visa Schengen',
    'free'      => 'This application form is free &bull; Imprim&eacute; gratuit',
    'photo'     => 'PHOTO',
    'photo_hint'=> 'Click to upload',
    'adm1'      => 'FOR OFFICIAL USE ONLY',
    'adm2'      => 'PARTIE R&Eacute;SERV&Eacute;E &Agrave; L\'ADMINISTRATION',
    'req_date'  => 'Date of application:',
    'req_num'   => 'Visa application number:',
    'sub_at'    => 'Application lodged at:',
    'embassy'   => 'Embassy / Consulate',
    'provider'  => 'Service provider',
    'interm'    => 'Commercial intermediary',
    'border'    => 'Border (name)',
    'other'     => 'Other',
    'proc_by'   => 'File handled by:',
    'docs'      => 'Documents presented:',
    'doc_t'     => 'Travel document',
    'doc_m'     => 'Means of subsistence',
    'doc_i'     => 'Invitation',
    'doc_tr'    => 'Means of transport',
    'doc_ins'   => 'Travel medical insurance',
    'remarks'   => 'Remarks:',
    'visa_dec'  => 'Visa decision:',
    'refused'   => 'Refused',
    'visa_a'    => 'VISA A',
    'visa_c'    => 'VISA C',
    'visa_ltd'  => 'Limited territorial validity',
    'f1'        => '1. Surname(s):',
    'f2'        => '2. Surname at birth:',
    'f3'        => '3. First name(s):',
    'f4'        => '4. Date of birth:',
    'f5'        => '5. Place of birth:',
    'f6c'       => '6. Country of birth:',
    'f6n'       => 'Nationality at birth:',
    'f6o'       => 'Other nationalities:',
    'f7'        => '7. Current nationality:',
    'f8'        => '8. Sex:',
    'male'      => 'Male',
    'female'    => 'Female',
    'f9'        => '9. Marital status:',
    'ms_single' => 'Single',
    'ms_mar'    => 'Married',
    'ms_reg'    => 'Registered union',
    'ms_sep'    => 'Separated',
    'ms_div'    => 'Divorced',
    'ms_wid'    => 'Widow-er',
    'ms_oth'    => 'Other:',
    'f10'       => '10. In case of minor: parental authority / legal guardian:',
    'f11'       => '11. National identity number:',
    'f12'       => '*12. Travel document type:',
    'p1'        => 'Ordinary passport',
    'p2'        => 'Diplomatic passport',
    'p3'        => 'Official passport',
    'p4'        => 'Service passport',
    'p5'        => 'Special passport',
    'p6'        => 'Other (specify):',
    'f13'       => '13. Travel document number:',
    'f14'       => '14. Date of issue:',
    'f15'       => '15. Valid until:',
    'f16'       => '16. Issued by (country):',
    'f17'       => '*17. Issuing authority:',
    'f18'       => '*18. EU / EEA / CH family member personal data:',
    'sl'        => 'Surname:',
    'fl'        => 'First name:',
    'dl'        => 'Date of birth:',
    'nl'        => 'Nationality:',
    'tl'        => 'Travel document number:',
    'll'        => 'Family relationship:',
    'f19'       => '19. Home address and e-mail:',
    'ph_l'      => 'Telephone:',
    'f20'       => '20. Residence in a country other than current nationality:',
    'no'        => 'No',
    'yes'       => 'Yes',
    'permit_l'  => 'Residence permit',
    'num_l'     => 'number',
    'valid_l'   => 'valid until',
    'f21'       => '*21. Current occupation:',
    'f22'       => '*22. Employer, address and telephone:',
    'f23'       => '23. Main purpose(s) of the journey:',
    'pur1'      => 'Tourism',
    'pur2'      => 'Business',
    'pur3'      => 'Visiting family or friends',
    'pur4'      => 'Cultural',
    'pur5'      => 'Sports',
    'pur6'      => 'Official visit',
    'pur7'      => 'Medical reasons',
    'pur8'      => 'Study',
    'pur9'      => 'Airport transit',
    'f24'       => '24. Additional information on purpose of stay:',
    'f25'       => '25. Member State(s) of main destination:',
    'f26'       => '26. Member State of first entry:',
    'f27'       => '27. Number of entries requested:',
    'en1'       => 'One entry',
    'en2'       => 'Two entries',
    'en3'       => 'Multiple entries',
    'arr_l'     => 'Intended date of arrival:',
    'dep_l'     => 'Intended date of departure:',
    'f28'       => '28. Fingerprints collected previously for a Schengen visa:',
    'fp0'       => 'NO',
    'fp1'       => 'YES',
    'dik_l'     => 'Date if known:',
    'vn_l'      => 'Visa sticker number:',
    'f29'       => '29. Entry permit for final country of destination:',
    'ib_l'      => 'Issued by:',
    'vf_l'      => 'Valid from:',
    'ut_l'      => 'Until:',
    'f30'       => '*30. Surname and first name of inviting person(s):',
    'addr_l'    => 'Address and e-mail:',
    'f31'       => '*31. Name and address of inviting company / organisation:',
    'cont_l'    => 'Contact person:',
    'org_ph_l'  => 'Telephone:',
    'f32'       => '*32. Cost of travelling and living during the stay is covered:',
    'by_self'   => 'by the applicant',
    'by_spon'   => 'by a sponsor:',
    'means_l'   => 'Means of subsistence:',
    'cash'      => 'Cash',
    'cheques'   => "Traveller's cheques",
    'credit'    => 'Credit card',
    'p_accom'   => 'Pre-paid accommodation',
    'p_trans'   => 'Pre-paid transport',
    'other_m'   => 'Other',
    'in_boxes'  => 'indicated in boxes 30 or 31',
    'other_sp'  => 'other',
    'accom_p'   => 'Accommodation provided',
    'all_exp'   => 'All expenses covered',
    'pd_l'      => 'Place and date:',
    'sig_l'     => 'Signature (for minors: parental authority / legal guardian):',
    'sig_draw'  => 'Sign here with mouse or finger',
    'sig_clear' => 'Clear',
    'sig_ok'    => 'Confirm',
    'btn_pdf'   => 'Save as PDF',
    'btn_email' => 'Send form',
    'sending'   => 'Sending\u2026',
    'ok_msg'    => 'Form sent successfully!',
    'err_msg'   => 'Error sending. Please check the SMTP password.',
    'leg1'      => 'I am aware of and consent to the following: the collection of the data required by this application form and the taking of my photograph and fingerprints are mandatory for the examination of the application; and any personal data concerning me will be processed by the competent visa authority in accordance with Regulation (EC) No 767/2008 (VIS Regulation).',
    'leg2'      => 'I undertake to leave the territory of the Member States before the expiry of the visa, if granted. I have been informed that possession of a visa is only one of the prerequisites for entry into the European territory of the Member States.',
    'fn1'       => '* Family members of EU / EEA / CH citizens shall not fill in fields 21, 22, 30, 31 and 32 (marked *).',
    'fn2'       => '* Fields 1-3 shall be filled in in accordance with the data in the travel document.',
];

// --- ESPAÑOL -----------------------------------------------------------------
$T['es'] = [
    'title1'    => 'Solicitud de visado Schengen',
    'title2'    => 'Application for Schengen Visa',
    'free'      => 'Impreso gratuito &bull; This application form is free',
    'photo'     => 'FOTO',
    'photo_hint'=> 'Haga clic para cargar',
    'adm1'      => 'FOR OFFICIAL USE ONLY',
    'adm2'      => 'RESERVADO A LA ADMINISTRACIÓN',
    'req_date'  => 'Fecha de solicitud:',
    'req_num'   => 'Número de solicitud de visado:',
    'sub_at'    => 'Solicitud presentada en:',
    'embassy'   => 'Embajada / Consulado',
    'provider'  => 'Proveedor de servicios',
    'interm'    => 'Intermediario comercial',
    'border'    => 'Frontera (nombre)',
    'other'     => 'Otros',
    'proc_by'   => 'Expediente tramitado por:',
    'docs'      => 'Documentos presentados:',
    'doc_t'     => 'Documento de viaje',
    'doc_m'     => 'Medios de subsistencia',
    'doc_i'     => 'Invitación',
    'doc_tr'    => 'Medio de transporte',
    'doc_ins'   => 'Seguro médico de viaje',
    'remarks'   => 'Observaciones:',
    'visa_dec'  => 'Decisión sobre el visado:',
    'refused'   => 'Denegado',
    'visa_a'    => 'VISADO A',
    'visa_c'    => 'VISADO C',
    'visa_ltd'  => 'Validez territorial limitada',
    'f1'        => '1. Apellido(s) / Surname(s):',
    'f2'        => '2. Apellido de nacimiento / Surname at birth:',
    'f3'        => '3. Nombre(s) / First name(s):',
    'f4'        => '4. Fecha de nacimiento / Date of birth:',
    'f5'        => '5. Lugar de nacimiento / Place of birth:',
    'f6c'       => '6. País de nacimiento / Country of birth:',
    'f6n'       => 'Nacionalidad de nacimiento / Nationality at birth:',
    'f6o'       => 'Otras nacionalidades / Other nationalities:',
    'f7'        => '7. Nacionalidad actual / Current nationality:',
    'f8'        => '8. Sexo / Sex:',
    'male'      => 'Masculino / Male',
    'female'    => 'Femenino / Female',
    'f9'        => '9. Estado civil / Marital status:',
    'ms_single' => 'Soltero/a / Single',
    'ms_mar'    => 'Casado/a / Married',
    'ms_reg'    => 'Unión registrada / Registered union',
    'ms_sep'    => 'Separado/a / Separated',
    'ms_div'    => 'Divorciado/a / Divorced',
    'ms_wid'    => 'Viudo/a / Widow-er',
    'ms_oth'    => 'Otros / Other:',
    'f10'       => '10. En caso de menor: autoridad parental / tutor legal / In case of minor:',
    'f11'       => '11. Número de documento nacional de identidad / National identity number:',
    'f12'       => '*12. Tipo de documento de viaje / Travel document type:',
    'p1'        => 'Pasaporte ordinario / Ordinary passport',
    'p2'        => 'Pasaporte diplomático / Diplomatic',
    'p3'        => 'Pasaporte oficial / Official',
    'p4'        => 'Pasaporte de servicio / Service',
    'p5'        => 'Pasaporte especial / Special',
    'p6'        => 'Otro (especifique) / Other:',
    'f13'       => '13. Número / Number:',
    'f14'       => '14. Fecha de expedición / Date of issue:',
    'f15'       => '15. Válido hasta / Valid until:',
    'f16'       => '16. Expedido por (país) / Issued by:',
    'f17'       => '*17. Autoridad expedidora / Issuing authority:',
    'f18'       => '*18. Datos del familiar ciudadano UE/EEE/CH:',
    'sl'        => 'Apellido(s):',
    'fl'        => 'Nombre(s):',
    'dl'        => 'Fecha de nacimiento:',
    'nl'        => 'Nacionalidad:',
    'tl'        => 'N.º doc. viaje:',
    'll'        => 'Parentesco:',
    'f19'       => '19. Domicilio y correo electrónico / Home address and e-mail:',
    'ph_l'      => 'Teléfono / Telephone:',
    'f20'       => '20. Residencia en otro país / Residence in another country:',
    'no'        => 'No',
    'yes'       => 'Sí',
    'permit_l'  => 'Permiso de residencia',
    'num_l'     => 'n.º',
    'valid_l'   => 'válido hasta',
    'f21'       => '*21. Profesión actual / Current occupation:',
    'f22'       => '*22. Empleador, dirección y teléfono / Employer, address and telephone:',
    'f23'       => '23. Motivo(s) del viaje / Main purpose(s) of the journey:',
    'pur1'      => 'Turismo / Tourism',
    'pur2'      => 'Negocios / Business',
    'pur3'      => 'Visita familiar o amigos / Visiting family or friends',
    'pur4'      => 'Cultural / Cultural',
    'pur5'      => 'Deportes / Sports',
    'pur6'      => 'Visita oficial / Official visit',
    'pur7'      => 'Motivos médicos / Medical',
    'pur8'      => 'Estudios / Study',
    'pur9'      => 'Tránsito aeroportuario / Airport transit',
    'f24'       => '24. Información adicional / Additional information:',
    'f25'       => '25. Estado(s) miembro(s) de destino / Member State(s) of destination:',
    'f26'       => '26. Estado miembro de primera entrada / Member State of first entry:',
    'f27'       => '27. Número de entradas / Number of entries:',
    'en1'       => 'Una / One entry',
    'en2'       => 'Dos / Two entries',
    'en3'       => 'Múltiples / Multiple entries',
    'arr_l'     => 'Fecha prevista de llegada / Intended arrival:',
    'dep_l'     => 'Fecha prevista de salida / Intended departure:',
    'f28'       => '28. Huellas dactilares registradas anteriormente:',
    'fp0'       => 'NO',
    'fp1'       => 'SÍ',
    'dik_l'     => 'Fecha si se conoce:',
    'vn_l'      => 'N.º de visado:',
    'f29'       => '29. Autorización de entrada en el país de destino final:',
    'ib_l'      => 'Expedido por:',
    'vf_l'      => 'Válido desde:',
    'ut_l'      => 'Hasta:',
    'f30'       => '*30. Nombre(s) de la(s) persona(s) que invita(n) / Inviting person(s):',
    'addr_l'    => 'Dirección y correo electrónico:',
    'f31'       => '*31. Nombre y dirección de la empresa u organización que invita:',
    'cont_l'    => 'Persona de contacto:',
    'org_ph_l'  => 'Teléfono de la empresa:',
    'f32'       => '*32. Los gastos del viaje y estancia son sufragados:',
    'by_self'   => 'por el propio solicitante',
    'by_spon'   => 'por un patrocinador:',
    'means_l'   => 'Medios de subsistencia:',
    'cash'      => 'Efectivo / Cash',
    'cheques'   => 'Cheques de viaje',
    'credit'    => 'Tarjeta de crédito',
    'p_accom'   => 'Alojamiento prepagado',
    'p_trans'   => 'Transporte prepagado',
    'other_m'   => 'Otros',
    'in_boxes'  => 'indicado en casillas 30 / 31',
    'other_sp'  => 'otro',
    'accom_p'   => 'Alojamiento proporcionado',
    'all_exp'   => 'Todos los gastos cubiertos',
    'pd_l'      => 'Lugar y fecha / Place and date:',
    'sig_l'     => 'Firma (menor: autoridad parental / tutor legal):',
    'sig_draw'  => 'Firme aquí con el ratón o el dedo',
    'sig_clear' => 'Borrar',
    'sig_ok'    => 'Confirmar',
    'btn_pdf'   => 'Guardar en PDF',
    'btn_email' => 'Enviar formulario',
    'sending'   => 'Enviando\u2026',
    'ok_msg'    => '¡Formulario enviado con éxito!',
    'err_msg'   => 'Error al enviar. Verifique la contraseña SMTP.',
    'leg1'      => 'Soy consciente y acepto que cualquier información falsa o incompleta puede dar lugar a la denegación del visado, su revocación posterior o a diligencias penales con arreglo a la legislación del Estado miembro en que se presenta la solicitud.',
    'leg2'      => 'Me comprometo a abandonar el territorio de los Estados miembros antes de que expire el visado que se me conceda. He sido informado/a de que la posesión de un visado es únicamente uno de los requisitos de entrada al territorio europeo de los Estados miembros.',
    'fn1'       => '* Los miembros de la familia de un nacional de la UE/EEE/CH no deberán rellenar las casillas 21, 22, 30, 31 y 32 (marcadas *).',
    'fn2'       => '* Las casillas 1 a 3 deberán rellenarse con los datos que figuren en el documento de viaje.',
];

// --- PORTUGUÊS ---------------------------------------------------------------
$T['pt'] = [
    'title1'    => 'Pedido de visto Schengen',
    'title2'    => 'Application for Schengen Visa',
    'free'      => 'Formulário gratuito &bull; This application form is free',
    'photo'     => 'FOTO',
    'photo_hint'=> 'Clique para carregar',
    'adm1'      => 'FOR OFFICIAL USE ONLY',
    'adm2'      => 'RESERVADO À ADMINISTRAÇÃO',
    'req_date'  => 'Data do pedido:',
    'req_num'   => 'Número do pedido de visto:',
    'sub_at'    => 'Pedido apresentado em:',
    'embassy'   => 'Embaixada / Consulado',
    'provider'  => 'Prestador de serviços',
    'interm'    => 'Intermediário comercial',
    'border'    => 'Fronteira (nome)',
    'other'     => 'Outros',
    'proc_by'   => 'Processo tratado por:',
    'docs'      => 'Documentos apresentados:',
    'doc_t'     => 'Documento de viagem',
    'doc_m'     => 'Meios de subsistência',
    'doc_i'     => 'Convite',
    'doc_tr'    => 'Meio de transporte',
    'doc_ins'   => 'Seguro médico de viagem',
    'remarks'   => 'Observações:',
    'visa_dec'  => 'Decisão sobre o visto:',
    'refused'   => 'Recusado',
    'visa_a'    => 'VISTO A',
    'visa_c'    => 'VISTO C',
    'visa_ltd'  => 'Validade territorial limitada',
    'f1'        => '1. Apelido(s) / Surname(s):',
    'f2'        => '2. Apelido de nascimento / Surname at birth:',
    'f3'        => '3. Nome(s) / First name(s):',
    'f4'        => '4. Data de nascimento / Date of birth:',
    'f5'        => '5. Local de nascimento / Place of birth:',
    'f6c'       => '6. País de nascimento / Country of birth:',
    'f6n'       => 'Nacionalidade de nascimento / Nationality at birth:',
    'f6o'       => 'Outras nacionalidades / Other nationalities:',
    'f7'        => '7. Nacionalidade atual / Current nationality:',
    'f8'        => '8. Sexo / Sex:',
    'male'      => 'Masculino / Male',
    'female'    => 'Feminino / Female',
    'f9'        => '9. Estado civil / Marital status:',
    'ms_single' => 'Solteiro/a / Single',
    'ms_mar'    => 'Casado/a / Married',
    'ms_reg'    => 'União registada / Registered union',
    'ms_sep'    => 'Separado/a / Separated',
    'ms_div'    => 'Divorciado/a / Divorced',
    'ms_wid'    => 'Viúvo/a / Widow-er',
    'ms_oth'    => 'Outros / Other:',
    'f10'       => '10. Em caso de menor: autoridade parental / tutor legal:',
    'f11'       => '11. Número de documento de identidade nacional:',
    'f12'       => '*12. Tipo de documento de viagem / Travel document type:',
    'p1'        => 'Passaporte comum / Ordinary passport',
    'p2'        => 'Passaporte diplomático / Diplomatic',
    'p3'        => 'Passaporte oficial / Official',
    'p4'        => 'Passaporte de serviço / Service',
    'p5'        => 'Passaporte especial / Special',
    'p6'        => 'Outro (especifique) / Other:',
    'f13'       => '13. Número / Number:',
    'f14'       => '14. Data de emissão / Date of issue:',
    'f15'       => '15. Válido até / Valid until:',
    'f16'       => '16. Emitido por (país) / Issued by:',
    'f17'       => '*17. Autoridade emissora / Issuing authority:',
    'f18'       => '*18. Dados do familiar cidadão UE/EEE/CH:',
    'sl'        => 'Apelido(s):',
    'fl'        => 'Nome(s):',
    'dl'        => 'Data de nascimento:',
    'nl'        => 'Nacionalidade:',
    'tl'        => 'N.º doc. viagem:',
    'll'        => 'Parentesco:',
    'f19'       => '19. Morada e endereço de e-mail:',
    'ph_l'      => 'Telefone:',
    'f20'       => '20. Residência noutro país / Residence in another country:',
    'no'        => 'Não',
    'yes'       => 'Sim',
    'permit_l'  => 'Título de residência',
    'num_l'     => 'n.º',
    'valid_l'   => 'válido até',
    'f21'       => '*21. Profissão atual:',
    'f22'       => '*22. Entidade patronal, morada e telefone:',
    'f23'       => '23. Motivo(s) da viagem / Main purpose(s) of the journey:',
    'pur1'      => 'Turismo / Tourism',
    'pur2'      => 'Negócios / Business',
    'pur3'      => 'Visita familiar / amigos',
    'pur4'      => 'Cultural / Cultural',
    'pur5'      => 'Desporto / Sports',
    'pur6'      => 'Visita oficial',
    'pur7'      => 'Motivos médicos',
    'pur8'      => 'Estudos / Study',
    'pur9'      => 'Trânsito aeroportuário',
    'f24'       => '24. Informações complementares:',
    'f25'       => '25. Estado(s) membro(s) de destino:',
    'f26'       => '26. Estado membro de primeira entrada:',
    'f27'       => '27. Número de entradas:',
    'en1'       => 'Uma entrada',
    'en2'       => 'Duas entradas',
    'en3'       => 'Múltiplas entradas',
    'arr_l'     => 'Data prevista de chegada:',
    'dep_l'     => 'Data prevista de partida:',
    'f28'       => '28. Impressões digitais recolhidas anteriormente:',
    'fp0'       => 'NÃO',
    'fp1'       => 'SIM',
    'dik_l'     => 'Data se conhecida:',
    'vn_l'      => 'N.º de visto:',
    'f29'       => '29. Autorização de entrada no país de destino final:',
    'ib_l'      => 'Emitido por:',
    'vf_l'      => 'Válido de:',
    'ut_l'      => 'Até:',
    'f30'       => '*30. Nome(s) da(s) pessoa(s) que convida(m):',
    'addr_l'    => 'Morada e e-mail:',
    'f31'       => '*31. Nome e morada da empresa / organização que convida:',
    'cont_l'    => 'Pessoa de contacto:',
    'org_ph_l'  => 'Telefone da empresa:',
    'f32'       => '*32. As despesas de viagem e estadia são cobertas:',
    'by_self'   => 'pelo próprio requerente',
    'by_spon'   => 'por um patrocinador:',
    'means_l'   => 'Meios de subsistência:',
    'cash'      => 'Numerário / Cash',
    'cheques'   => 'Cheques de viagem',
    'credit'    => 'Cartão de crédito',
    'p_accom'   => 'Alojamento pré-pago',
    'p_trans'   => 'Transporte pré-pago',
    'other_m'   => 'Outros',
    'in_boxes'  => 'indicado nas casillas 30 / 31',
    'other_sp'  => 'outro',
    'accom_p'   => 'Alojamento fornecido',
    'all_exp'   => 'Todas as despesas cobertas',
    'pd_l'      => 'Local e data / Place and date:',
    'sig_l'     => 'Assinatura (menor: autoridade parental / tutor legal):',
    'sig_draw'  => 'Assine aqui com o rato ou o dedo',
    'sig_clear' => 'Apagar',
    'sig_ok'    => 'Confirmar',
    'btn_pdf'   => 'Guardar em PDF',
    'btn_email' => 'Enviar formulário',
    'sending'   => 'A enviar\u2026',
    'ok_msg'    => 'Formulário enviado com sucesso!',
    'err_msg'   => 'Erro ao enviar. Verifique a palavra-passe SMTP.',
    'leg1'      => 'Estou consciente e aceito que qualquer informação falsa ou incompleta pode dar lugar à recusa do visto, à sua revogação ou a procedimentos penais nos termos da legislação do Estado-Membro onde o pedido é apresentado.',
    'leg2'      => 'Comprometo-me a abandonar o território dos Estados-Membros antes de o visto expirar. Fui informado/a de que a posse de um visto constitui apenas uma das condições de entrada no território europeu dos Estados-Membros.',
    'fn1'       => '* Os membros da família de um nacional da UE/EEE/CH não devem preencher os campos 21, 22, 30, 31 e 32 (assinalados com *).',
    'fn2'       => '* Os campos 1 a 3 devem ser preenchidos de acordo com os dados do documento de viagem.',
];

// --- DEUTSCH -----------------------------------------------------------------
$T['de'] = [
    'title1'    => 'Antrag auf Schengen-Visum',
    'title2'    => 'Application for Schengen Visa',
    'free'      => 'Dieses Formular ist kostenlos &bull; This application form is free',
    'photo'     => 'FOTO',
    'photo_hint'=> 'Klicken zum Hochladen',
    'adm1'      => 'FOR OFFICIAL USE ONLY',
    'adm2'      => 'NUR FÜR AMTLICHEN GEBRAUCH',
    'req_date'  => 'Datum des Antrags:',
    'req_num'   => 'Nummer des Visumantrags:',
    'sub_at'    => 'Antrag eingereicht bei:',
    'embassy'   => 'Botschaft / Konsulat',
    'provider'  => 'Dienstleister',
    'interm'    => 'Handelsvertreter',
    'border'    => 'Grenze (Name)',
    'other'     => 'Sonstige',
    'proc_by'   => 'Akte bearbeitet von:',
    'docs'      => 'Vorgelegte Dokumente:',
    'doc_t'     => 'Reisedokument',
    'doc_m'     => 'Lebensunterhaltsmittel',
    'doc_i'     => 'Einladung',
    'doc_tr'    => 'Transportmittel',
    'doc_ins'   => 'Reisekrankenversicherung',
    'remarks'   => 'Bemerkungen:',
    'visa_dec'  => 'Entscheidung über das Visum:',
    'refused'   => 'Abgelehnt',
    'visa_a'    => 'VISUM A',
    'visa_c'    => 'VISUM C',
    'visa_ltd'  => 'Beschränkte territoriale Gültigkeit',
    'f1'        => '1. Familienname(n) / Surname(s):',
    'f2'        => '2. Geburtsname / Surname at birth:',
    'f3'        => '3. Vorname(n) / First name(s):',
    'f4'        => '4. Geburtsdatum / Date of birth:',
    'f5'        => '5. Geburtsort / Place of birth:',
    'f6c'       => '6. Geburtsland / Country of birth:',
    'f6n'       => 'Staatsangehörigkeit bei Geburt / Nationality at birth:',
    'f6o'       => 'Weitere Staatsangehörigkeiten / Other nationalities:',
    'f7'        => '7. Derzeitige Staatsangehörigkeit / Current nationality:',
    'f8'        => '8. Geschlecht / Sex:',
    'male'      => 'Männlich / Male',
    'female'    => 'Weiblich / Female',
    'f9'        => '9. Familienstand / Marital status:',
    'ms_single' => 'Ledig / Single',
    'ms_mar'    => 'Verheiratet / Married',
    'ms_reg'    => 'Eingetragene Partnerschaft / Registered union',
    'ms_sep'    => 'Getrennt / Separated',
    'ms_div'    => 'Geschieden / Divorced',
    'ms_wid'    => 'Verwitwet / Widow-er',
    'ms_oth'    => 'Sonstige / Other:',
    'f10'       => '10. Bei Minderjährigen: elterliche Sorge / Vormund:',
    'f11'       => '11. Nationale Personalausweisnummer:',
    'f12'       => '*12. Art des Reisedokuments / Travel document type:',
    'p1'        => 'Gewöhnlicher Reisepass / Ordinary passport',
    'p2'        => 'Diplomatischer Reisepass / Diplomatic',
    'p3'        => 'Amtlicher Reisepass / Official',
    'p4'        => 'Dienstreisepass / Service',
    'p5'        => 'Sonderreisepass / Special',
    'p6'        => 'Sonstiges Reisedokument (angeben) / Other:',
    'f13'       => '13. Nummer / Number:',
    'f14'       => '14. Ausstellungsdatum / Date of issue:',
    'f15'       => '15. Gültig bis / Valid until:',
    'f16'       => '16. Ausgestellt von (Land) / Issued by:',
    'f17'       => '*17. Ausstellende Behörde / Issuing authority:',
    'f18'       => '*18. Daten des EU/EWR/CH-Familienangehörigen:',
    'sl'        => 'Familienname(n):',
    'fl'        => 'Vorname(n):',
    'dl'        => 'Geburtsdatum:',
    'nl'        => 'Staatsangehörigkeit:',
    'tl'        => 'Reisedokumentnummer:',
    'll'        => 'Verwandtschaft:',
    'f19'       => '19. Wohnanschrift und E-Mail-Adresse:',
    'ph_l'      => 'Telefonnummer:',
    'f20'       => '20. Aufenthalt in einem anderen Land als dem der aktuellen Staatsangehörigkeit:',
    'no'        => 'Nein',
    'yes'       => 'Ja',
    'permit_l'  => 'Aufenthaltsgenehmigung',
    'num_l'     => 'Nr.',
    'valid_l'   => 'gültig bis',
    'f21'       => '*21. Derzeitiger Beruf:',
    'f22'       => '*22. Arbeitgeber, Anschrift und Telefonnummer:',
    'f23'       => '23. Hauptreisezweck / Main purpose(s) of the journey:',
    'pur1'      => 'Tourismus / Tourism',
    'pur2'      => 'Geschäftlich / Business',
    'pur3'      => 'Besuch von Familie / Freunden',
    'pur4'      => 'Kulturell / Cultural',
    'pur5'      => 'Sport / Sports',
    'pur6'      => 'Offizieller Besuch',
    'pur7'      => 'Medizinische Gründe',
    'pur8'      => 'Studium / Study',
    'pur9'      => 'Flughafentransit',
    'f24'       => '24. Ergänzende Angaben zum Aufenthaltszweck:',
    'f25'       => '25. Hauptziel-Mitgliedstaat(en):',
    'f26'       => '26. Mitgliedstaat der ersten Einreise:',
    'f27'       => '27. Anzahl der beantragten Einreisen:',
    'en1'       => 'Eine Einreise',
    'en2'       => 'Zwei Einreisen',
    'en3'       => 'Mehrfache Einreisen',
    'arr_l'     => 'Voraussichtliches Einreisedatum:',
    'dep_l'     => 'Voraussichtliches Ausreisedatum:',
    'f28'       => '28. Früher erhobene Fingerabdrücke für ein Schengen-Visum:',
    'fp0'       => 'NEIN',
    'fp1'       => 'JA',
    'dik_l'     => 'Datum falls bekannt:',
    'vn_l'      => 'Visum-Nr.:',
    'f29'       => '29. Einreiseerlaubnis für das endgültige Bestimmungsland:',
    'ib_l'      => 'Ausgestellt von:',
    'vf_l'      => 'Gültig ab:',
    'ut_l'      => 'Bis:',
    'f30'       => '*30. Name(n) der einladenden Person(en):',
    'addr_l'    => 'Anschrift und E-Mail:',
    'f31'       => '*31. Name und Anschrift des einladenden Unternehmens:',
    'cont_l'    => 'Kontaktperson:',
    'org_ph_l'  => 'Telefon des Unternehmens:',
    'f32'       => '*32. Die Kosten für Reise und Aufenthalt werden getragen:',
    'by_self'   => 'vom Antragsteller selbst',
    'by_spon'   => 'von einem Sponsor:',
    'means_l'   => 'Existenzmittel:',
    'cash'      => 'Bargeld / Cash',
    'cheques'   => 'Reiseschecks',
    'credit'    => 'Kreditkarte',
    'p_accom'   => 'Vorausbezahlte Unterkunft',
    'p_trans'   => 'Vorausbezahlter Transport',
    'other_m'   => 'Sonstige',
    'in_boxes'  => 'angegeben in Feld 30 / 31',
    'other_sp'  => 'Sonstige',
    'accom_p'   => 'Unterkunft bereitgestellt',
    'all_exp'   => 'Alle Kosten übernommen',
    'pd_l'      => 'Ort und Datum / Place and date:',
    'sig_l'     => 'Unterschrift (Minderjährige: elterliche Sorge / Vormund):',
    'sig_draw'  => 'Hier mit Maus oder Finger unterschreiben',
    'sig_clear' => 'Löschen',
    'sig_ok'    => 'Bestätigen',
    'btn_pdf'   => 'Als PDF speichern',
    'btn_email' => 'Formular senden',
    'sending'   => 'Wird gesendet\u2026',
    'ok_msg'    => 'Formular erfolgreich gesendet!',
    'err_msg'   => 'Fehler beim Senden. Bitte SMTP-Passwort prüfen.',
    'leg1'      => 'Mir ist bekannt und ich erkenne an, dass die Angabe falscher oder unvollständiger Informationen zur Ablehnung des Visums, zu seiner nachträglichen Annullierung oder zu strafrechtlicher Verfolgung nach dem Recht des Mitgliedstaats führen kann, in dem der Antrag gestellt wird.',
    'leg2'      => 'Ich verpflichte mich, das Hoheitsgebiet der Mitgliedstaaten vor Ablauf des erteilten Visums zu verlassen. Ich bin darüber informiert worden, dass der Besitz eines Visums nur eine der Einreisevoraussetzungen in das europäische Hoheitsgebiet der Mitgliedstaaten darstellt.',
    'fn1'       => '* Familienangehörige von EU/EWR/CH-Staatsangehörigen müssen die Felder 21, 22, 30, 31 und 32 (mit * markiert) nicht ausfüllen.',
    'fn2'       => '* Die Felder 1 bis 3 sind entsprechend den Angaben im Reisedokument auszufüllen.',
];

// --- ITALIANO ----------------------------------------------------------------
$T['it'] = [
    'title1'    => 'Domanda di visto Schengen',
    'title2'    => 'Application for Schengen Visa',
    'free'      => 'Modulo gratuito &bull; This application form is free',
    'photo'     => 'FOTO',
    'photo_hint'=> 'Clicca per caricare',
    'adm1'      => 'FOR OFFICIAL USE ONLY',
    'adm2'      => 'RISERVATO ALL\'AMMINISTRAZIONE',
    'req_date'  => 'Data della domanda:',
    'req_num'   => 'Numero della domanda di visto:',
    'sub_at'    => 'Domanda presentata presso:',
    'embassy'   => 'Ambasciata / Consolato',
    'provider'  => 'Fornitore di servizi',
    'interm'    => 'Intermediario commerciale',
    'border'    => 'Frontiera (nome)',
    'other'     => 'Altri',
    'proc_by'   => 'Pratica trattata da:',
    'docs'      => 'Documenti presentati:',
    'doc_t'     => 'Documento di viaggio',
    'doc_m'     => 'Mezzi di sostentamento',
    'doc_i'     => 'Invito',
    'doc_tr'    => 'Mezzo di trasporto',
    'doc_ins'   => 'Assicurazione medica di viaggio',
    'remarks'   => 'Osservazioni:',
    'visa_dec'  => 'Decisione relativa al visto:',
    'refused'   => 'Rifiutato',
    'visa_a'    => 'VISTO A',
    'visa_c'    => 'VISTO C',
    'visa_ltd'  => 'Validità territoriale limitata',
    'f1'        => '1. Cognome(i) / Surname(s):',
    'f2'        => '2. Cognome alla nascita / Surname at birth:',
    'f3'        => '3. Nome(i) / First name(s):',
    'f4'        => '4. Data di nascita / Date of birth:',
    'f5'        => '5. Luogo di nascita / Place of birth:',
    'f6c'       => '6. Paese di nascita / Country of birth:',
    'f6n'       => 'Cittadinanza alla nascita / Nationality at birth:',
    'f6o'       => 'Altre cittadinanze / Other nationalities:',
    'f7'        => '7. Cittadinanza attuale / Current nationality:',
    'f8'        => '8. Sesso / Sex:',
    'male'      => 'Maschile / Male',
    'female'    => 'Femminile / Female',
    'f9'        => '9. Stato civile / Marital status:',
    'ms_single' => 'Celibe / Nubile / Single',
    'ms_mar'    => 'Coniugato/a / Married',
    'ms_reg'    => 'Unione registrata / Registered union',
    'ms_sep'    => 'Separato/a / Separated',
    'ms_div'    => 'Divorziato/a / Divorced',
    'ms_wid'    => 'Vedovo/a / Widow-er',
    'ms_oth'    => 'Altro / Other:',
    'f10'       => '10. In caso di minore: autorità parentale / tutore legale:',
    'f11'       => '11. Numero del documento di identità nazionale:',
    'f12'       => '*12. Tipo di documento di viaggio / Travel document type:',
    'p1'        => 'Passaporto ordinario / Ordinary passport',
    'p2'        => 'Passaporto diplomatico / Diplomatic',
    'p3'        => 'Passaporto ufficiale / Official',
    'p4'        => 'Passaporto di servizio / Service',
    'p5'        => 'Passaporto speciale / Special',
    'p6'        => 'Altro documento (specificare) / Other:',
    'f13'       => '13. Numero / Number:',
    'f14'       => '14. Data di rilascio / Date of issue:',
    'f15'       => '15. Valido fino al / Valid until:',
    'f16'       => '16. Rilasciato da (paese) / Issued by:',
    'f17'       => '*17. Autorità di rilascio / Issuing authority:',
    'f18'       => '*18. Dati del familiare cittadino UE/SEE/CH:',
    'sl'        => 'Cognome(i):',
    'fl'        => 'Nome(i):',
    'dl'        => 'Data di nascita:',
    'nl'        => 'Cittadinanza:',
    'tl'        => 'N. doc. viaggio:',
    'll'        => 'Grado di parentela:',
    'f19'       => '19. Domicilio e indirizzo e-mail:',
    'ph_l'      => 'Numero di telefono:',
    'f20'       => '20. Residenza in un paese diverso da quello di cittadinanza:',
    'no'        => 'No',
    'yes'       => 'Sì',
    'permit_l'  => 'Permesso di soggiorno',
    'num_l'     => 'n.',
    'valid_l'   => 'valido fino al',
    'f21'       => '*21. Professione attuale:',
    'f22'       => '*22. Datore di lavoro, indirizzo e telefono:',
    'f23'       => '23. Motivo / i del viaggio / Main purpose(s) of the journey:',
    'pur1'      => 'Turismo / Tourism',
    'pur2'      => 'Affari / Business',
    'pur3'      => 'Visita a familiari / amici',
    'pur4'      => 'Culturale / Cultural',
    'pur5'      => 'Sport / Sports',
    'pur6'      => 'Visita ufficiale',
    'pur7'      => 'Motivi medici',
    'pur8'      => 'Studi / Study',
    'pur9'      => 'Transito aeroportuale',
    'f24'       => '24. Informazioni supplementari:',
    'f25'       => '25. Stato(i) membro(i) di destinazione principale:',
    'f26'       => '26. Stato membro di primo ingresso:',
    'f27'       => '27. Numero di ingressi richiesti:',
    'en1'       => 'Un ingresso',
    'en2'       => 'Due ingressi',
    'en3'       => 'Ingressi multipli',
    'arr_l'     => 'Data prevista di arrivo:',
    'dep_l'     => 'Data prevista di partenza:',
    'f28'       => '28. Impronte digitali già registrate per un visto Schengen:',
    'fp0'       => 'NO',
    'fp1'       => 'SÌ',
    'dik_l'     => 'Data se nota:',
    'vn_l'      => 'N. visto:',
    'f29'       => '29. Autorizzazione di ingresso nel paese di destinazione finale:',
    'ib_l'      => 'Rilasciato da:',
    'vf_l'      => 'Valido dal:',
    'ut_l'      => 'Fino al:',
    'f30'       => '*30. Cognome(i) e nome(i) della/e persona/e invitante/i:',
    'addr_l'    => 'Indirizzo e e-mail:',
    'f31'       => '*31. Nome e indirizzo dell\'impresa / organizzazione invitante:',
    'cont_l'    => 'Persona di contatto:',
    'org_ph_l'  => 'Telefono dell\'impresa:',
    'f32'       => '*32. Le spese di viaggio e soggiorno sono coperte:',
    'by_self'   => 'dal richiedente stesso',
    'by_spon'   => 'da un garante:',
    'means_l'   => 'Mezzi di sostentamento:',
    'cash'      => 'Contanti / Cash',
    'cheques'   => 'Assegni di viaggio',
    'credit'    => 'Carta di credito',
    'p_accom'   => 'Alloggio prepagato',
    'p_trans'   => 'Trasporto prepagato',
    'other_m'   => 'Altro',
    'in_boxes'  => 'indicato nelle caselle 30 / 31',
    'other_sp'  => 'altro',
    'accom_p'   => 'Alloggio fornito',
    'all_exp'   => 'Tutte le spese coperte',
    'pd_l'      => 'Luogo e data / Place and date:',
    'sig_l'     => 'Firma (per i minori: autorità parentale / tutore legale):',
    'sig_draw'  => 'Firmi qui con il mouse o il dito',
    'sig_clear' => 'Cancella',
    'sig_ok'    => 'Confermare',
    'btn_pdf'   => 'Salva come PDF',
    'btn_email' => 'Invia modulo',
    'sending'   => 'Invio in corso\u2026',
    'ok_msg'    => 'Modulo inviato con successo!',
    'err_msg'   => 'Errore durante l\'invio. Verificare la password SMTP.',
    'leg1'      => 'Sono consapevole e accetto che le informazioni deliberatamente false o incomplete possono comportare il rifiuto del visto, la revoca di un visto già concesso o l\'avvio di procedimenti penali ai sensi della legislazione dello Stato membro in cui la domanda è presentata.',
    'leg2'      => 'Mi impegno a lasciare il territorio degli Stati membri prima della scadenza del visto. Sono stato/a informato/a che il possesso di un visto costituisce solo uno dei requisiti di ingresso nel territorio europeo degli Stati membri.',
    'fn1'       => '* I familiari di un cittadino dell\'UE/SEE/CH non devono compilare i campi 21, 22, 30, 31 e 32 (contrassegnati con *).',
    'fn2'       => '* I campi 1-3 devono essere compilati conformemente ai dati contenuti nel documento di viaggio.',
];

// --- ARABIC ------------------------------------------------------------------
$T['ar'] = [
    'title1'    => 'طلب تأشيرة شنغن',
    'title2'    => 'Application for Schengen Visa',
    'free'      => 'هذا النموذج مجاني &bull; This application form is free',
    'photo'     => 'صورة',
    'photo_hint'=> 'انقر للتحميل',
    'adm1'      => 'FOR OFFICIAL USE ONLY',
    'adm2'      => 'للاستخدام الرسمي فقط',
    'req_date'  => 'تاريخ الطلب:',
    'req_num'   => 'رقم طلب التأشيرة:',
    'sub_at'    => 'تقديم الطلب في:',
    'embassy'   => 'سفارة / قنصلية',
    'provider'  => 'مزود الخدمة',
    'interm'    => 'وسيط تجاري',
    'border'    => 'الحدود (الاسم)',
    'other'     => 'أخرى',
    'proc_by'   => 'الملف تمت معالجته من قِبَل:',
    'docs'      => 'الوثائق المقدمة:',
    'doc_t'     => 'وثيقة السفر',
    'doc_m'     => 'وسائل الإعاشة',
    'doc_i'     => 'دعوة',
    'doc_tr'    => 'وسيلة النقل',
    'doc_ins'   => 'تأمين طبي للسفر',
    'remarks'   => 'ملاحظات:',
    'visa_dec'  => 'القرار المتعلق بالتأشيرة:',
    'refused'   => 'مرفوض',
    'visa_a'    => 'تأشيرة A',
    'visa_c'    => 'تأشيرة C',
    'visa_ltd'  => 'صلاحية إقليمية محدودة',
    'f1'        => '1. اسم العائلة / Surname(s):',
    'f2'        => '2. اسم العائلة عند الولادة / Surname at birth:',
    'f3'        => '3. الاسم الشخصي / First name(s):',
    'f4'        => '4. تاريخ الميلاد / Date of birth:',
    'f5'        => '5. مكان الميلاد / Place of birth:',
    'f6c'       => '6. بلد الميلاد / Country of birth:',
    'f6n'       => 'الجنسية عند الولادة / Nationality at birth:',
    'f6o'       => 'جنسيات أخرى / Other nationalities:',
    'f7'        => '7. الجنسية الحالية / Current nationality:',
    'f8'        => '8. الجنس / Sex:',
    'male'      => 'ذكر / Male',
    'female'    => 'أنثى / Female',
    'f9'        => '9. الحالة الاجتماعية / Marital status:',
    'ms_single' => 'أعزب / عزباء / Single',
    'ms_mar'    => 'متزوج/ة / Married',
    'ms_reg'    => 'شراكة مسجلة / Registered union',
    'ms_sep'    => 'منفصل/ة / Separated',
    'ms_div'    => 'مطلق/ة / Divorced',
    'ms_wid'    => 'أرمل/ة / Widow-er',
    'ms_oth'    => 'أخرى / Other:',
    'f10'       => '10. في حالة القاصر: السلطة الأبوية / الوصي القانوني:',
    'f11'       => '11. رقم وثيقة الهوية الوطنية / National identity number:',
    'f12'       => '*12. نوع وثيقة السفر / Travel document type:',
    'p1'        => 'جواز سفر عادي / Ordinary passport',
    'p2'        => 'جواز سفر دبلوماسي / Diplomatic',
    'p3'        => 'جواز سفر رسمي / Official',
    'p4'        => 'جواز سفر خدمة / Service',
    'p5'        => 'جواز سفر خاص / Special',
    'p6'        => 'وثيقة سفر أخرى (حدد) / Other:',
    'f13'       => '13. رقم الوثيقة / Number:',
    'f14'       => '14. تاريخ الإصدار / Date of issue:',
    'f15'       => '15. صالح حتى / Valid until:',
    'f16'       => '16. صادر عن (البلد) / Issued by:',
    'f17'       => '*17. الجهة المصدِرة / Issuing authority:',
    'f18'       => '*18. بيانات فرد الأسرة المواطن في الاتحاد الأوروبي / منطقة شنغن:',
    'sl'        => 'اسم العائلة:',
    'fl'        => 'الاسم الشخصي:',
    'dl'        => 'تاريخ الميلاد:',
    'nl'        => 'الجنسية:',
    'tl'        => 'رقم وثيقة السفر:',
    'll'        => 'صلة القرابة:',
    'f19'       => '19. العنوان البريدي وعنوان البريد الإلكتروني:',
    'ph_l'      => 'رقم الهاتف:',
    'f20'       => '20. الإقامة في بلد غير بلد الجنسية الحالية:',
    'no'        => 'لا',
    'yes'       => 'نعم',
    'permit_l'  => 'تصريح إقامة',
    'num_l'     => 'رقم',
    'valid_l'   => 'صالح حتى',
    'f21'       => '*21. المهنة الحالية:',
    'f22'       => '*22. صاحب العمل، العنوان والهاتف:',
    'f23'       => '23. الغرض الرئيسي من الرحلة / Main purpose(s) of the journey:',
    'pur1'      => 'السياحة / Tourism',
    'pur2'      => 'الأعمال / Business',
    'pur3'      => 'زيارة العائلة أو الأصدقاء',
    'pur4'      => 'ثقافي / Cultural',
    'pur5'      => 'رياضة / Sports',
    'pur6'      => 'زيارة رسمية',
    'pur7'      => 'أسباب طبية',
    'pur8'      => 'الدراسة / Study',
    'pur9'      => 'العبور الجوي',
    'f24'       => '24. معلومات إضافية حول الغرض من الإقامة:',
    'f25'       => '25. الدولة (الدول) الأعضاء الرئيسية للوجهة:',
    'f26'       => '26. دولة العضو لأول دخول:',
    'f27'       => '27. عدد الدخولات المطلوبة:',
    'en1'       => 'دخول واحد',
    'en2'       => 'دخولان',
    'en3'       => 'دخولات متعددة',
    'arr_l'     => 'تاريخ الوصول المتوقع:',
    'dep_l'     => 'تاريخ المغادرة المتوقع:',
    'f28'       => '28. بصمات الأصابع المسجلة سابقًا لتأشيرة شنغن:',
    'fp0'       => 'لا',
    'fp1'       => 'نعم',
    'dik_l'     => 'التاريخ إن عُلم:',
    'vn_l'      => 'رقم التأشيرة:',
    'f29'       => '29. تصريح الدخول إلى بلد الوجهة النهائية:',
    'ib_l'      => 'صادر عن:',
    'vf_l'      => 'صالح من:',
    'ut_l'      => 'حتى:',
    'f30'       => '*30. اسم (أسماء) الشخص (الأشخاص) الداعي(ن):',
    'addr_l'    => 'العنوان البريدي والبريد الإلكتروني:',
    'f31'       => '*31. اسم وعنوان الشركة / المنظمة الداعية:',
    'cont_l'    => 'الشخص المسؤول عن الاتصال:',
    'org_ph_l'  => 'هاتف الشركة:',
    'f32'       => '*32. تكاليف السفر والإقامة مغطاة من قِبَل:',
    'by_self'   => 'المتقدم نفسه',
    'by_spon'   => 'كفيل:',
    'means_l'   => 'وسائل الإعاشة:',
    'cash'      => 'نقد / Cash',
    'cheques'   => 'شيكات سياحية',
    'credit'    => 'بطاقة ائتمان',
    'p_accom'   => 'إقامة مدفوعة مسبقًا',
    'p_trans'   => 'نقل مدفوع مسبقًا',
    'other_m'   => 'أخرى',
    'in_boxes'  => 'مشار إليها في الخانتين 30 / 31',
    'other_sp'  => 'أخرى',
    'accom_p'   => 'إقامة مقدمة للمتقدم',
    'all_exp'   => 'جميع النفقات مغطاة',
    'pd_l'      => 'المكان والتاريخ / Place and date:',
    'sig_l'     => 'التوقيع (للقاصرين: توقيع الوصي القانوني):',
    'sig_draw'  => 'وقّع هنا بالماوس أو بالإصبع',
    'sig_clear' => 'مسح',
    'sig_ok'    => 'تأكيد',
    'btn_pdf'   => 'حفظ كـ PDF',
    'btn_email' => 'إرسال النموذج',
    'sending'   => 'جارٍ الإرسال\u2026',
    'ok_msg'    => 'تم إرسال النموذج بنجاح!',
    'err_msg'   => 'خطأ في الإرسال. تحقق من كلمة مرور SMTP.',
    'leg1'      => 'أنا على علم بأن أي معلومات كاذبة أو غير مكتملة عن قصد قد تؤدي إلى رفض التأشيرة أو إلغائها أو الملاحقة القضائية وفقًا لتشريعات الدولة العضو التي تقدمت فيها بالطلب.',
    'leg2'      => 'أتعهد بمغادرة أراضي الدول الأعضاء قبل انتهاء صلاحية التأشيرة الممنوحة. لقد أُخطرت بأن حيازة التأشيرة لا تعدو كونها أحد شروط الدخول إلى الأراضي الأوروبية للدول الأعضاء.',
    'fn1'       => '* لا يلتزم أفراد عائلة مواطن من الاتحاد الأوروبي / المنطقة الاقتصادية الأوروبية / سويسرا بتعبئة الخانات 21 و22 و30 و31 و32 (المحددة بعلامة *).',
    'fn2'       => '* يجب تعبئة الخانات 1 إلى 3 وفقًا للبيانات الواردة في وثيقة السفر.',
];

// --- 中文 ---------------------------------------------------------------------
$T['zh'] = [
    'title1'    => '申根签证申请表',
    'title2'    => 'Application for Schengen Visa',
    'free'      => '本申请表免费 &bull; This application form is free',
    'photo'     => '照片',
    'photo_hint'=> '点击上传',
    'adm1'      => 'FOR OFFICIAL USE ONLY',
    'adm2'      => '仅供官方使用',
    'req_date'  => '申请日期：',
    'req_num'   => '签证申请编号：',
    'sub_at'    => '申请提交地点：',
    'embassy'   => '大使馆 / 领事馆',
    'provider'  => '服务提供商',
    'interm'    => '商业中间人',
    'border'    => '边境（名称）',
    'other'     => '其他',
    'proc_by'   => '档案处理人：',
    'docs'      => '提交的文件：',
    'doc_t'     => '旅行证件',
    'doc_m'     => '生活费来源',
    'doc_i'     => '邀请函',
    'doc_tr'    => '交通方式',
    'doc_ins'   => '旅行医疗保险',
    'remarks'   => '备注：',
    'visa_dec'  => '签证决定：',
    'refused'   => '拒绝',
    'visa_a'    => 'A类签证',
    'visa_c'    => 'C类签证',
    'visa_ltd'  => '有限地域有效性',
    'f1'        => '1. 姓氏 / Surname(s)：',
    'f2'        => '2. 出生时的姓氏 / Surname at birth：',
    'f3'        => '3. 名字 / First name(s)：',
    'f4'        => '4. 出生日期 / Date of birth：',
    'f5'        => '5. 出生地点 / Place of birth：',
    'f6c'       => '6. 出生国 / Country of birth：',
    'f6n'       => '出生时的国籍 / Nationality at birth：',
    'f6o'       => '其他国籍 / Other nationalities：',
    'f7'        => '7. 现有国籍 / Current nationality：',
    'f8'        => '8. 性别 / Sex：',
    'male'      => '男 / Male',
    'female'    => '女 / Female',
    'f9'        => '9. 婚姻状况 / Marital status：',
    'ms_single' => '未婚 / Single',
    'ms_mar'    => '已婚 / Married',
    'ms_reg'    => '登记伴侣关系 / Registered union',
    'ms_sep'    => '分居 / Separated',
    'ms_div'    => '离婚 / Divorced',
    'ms_wid'    => '丧偶 / Widow-er',
    'ms_oth'    => '其他 / Other：',
    'f10'       => '10. 未成年人情况：监护人 / 法定监护人：',
    'f11'       => '11. 国家身份证号码 / National identity number：',
    'f12'       => '*12. 旅行证件类型 / Travel document type：',
    'p1'        => '普通护照 / Ordinary passport',
    'p2'        => '外交护照 / Diplomatic',
    'p3'        => '公务护照 / Official',
    'p4'        => '因公护照 / Service',
    'p5'        => '特种护照 / Special',
    'p6'        => '其他旅行证件（请注明）/ Other：',
    'f13'       => '13. 证件号码 / Number：',
    'f14'       => '14. 签发日期 / Date of issue：',
    'f15'       => '15. 有效期至 / Valid until：',
    'f16'       => '16. 签发国 / Issued by：',
    'f17'       => '*17. 签发机关 / Issuing authority：',
    'f18'       => '*18. 欧盟 / 欧经区 / 瑞士公民家庭成员个人信息：',
    'sl'        => '姓氏：',
    'fl'        => '名字：',
    'dl'        => '出生日期：',
    'nl'        => '国籍：',
    'tl'        => '旅行证件号：',
    'll'        => '亲属关系：',
    'f19'       => '19. 家庭住址及电子邮箱：',
    'ph_l'      => '电话号码：',
    'f20'       => '20. 在现有国籍国以外的国家居住：',
    'no'        => '否',
    'yes'       => '是',
    'permit_l'  => '居留许可',
    'num_l'     => '编号',
    'valid_l'   => '有效期至',
    'f21'       => '*21. 目前职业：',
    'f22'       => '*22. 雇主、地址及电话：',
    'f23'       => '23. 旅行的主要目的 / Main purpose(s) of the journey：',
    'pur1'      => '旅游 / Tourism',
    'pur2'      => '商务 / Business',
    'pur3'      => '探亲访友',
    'pur4'      => '文化 / Cultural',
    'pur5'      => '体育 / Sports',
    'pur6'      => '官方访问',
    'pur7'      => '医疗 / Medical',
    'pur8'      => '学习 / Study',
    'pur9'      => '机场中转',
    'f24'       => '24. 停留目的补充信息：',
    'f25'       => '25. 主要目的地成员国：',
    'f26'       => '26. 首次入境的成员国：',
    'f27'       => '27. 申请入境次数：',
    'en1'       => '单次入境',
    'en2'       => '两次入境',
    'en3'       => '多次入境',
    'arr_l'     => '预计抵达日期：',
    'dep_l'     => '预计离境日期：',
    'f28'       => '28. 此前申请申根签证时已采集指纹：',
    'fp0'       => '否',
    'fp1'       => '是',
    'dik_l'     => '日期（如已知）：',
    'vn_l'      => '签证贴纸号：',
    'f29'       => '29. 最终目的地国的入境许可：',
    'ib_l'      => '签发机关：',
    'vf_l'      => '有效期自：',
    'ut_l'      => '至：',
    'f30'       => '*30. 邀请人姓名：',
    'addr_l'    => '地址及电子邮箱：',
    'f31'       => '*31. 邀请公司 / 组织名称及地址：',
    'cont_l'    => '联系人：',
    'org_ph_l'  => '公司电话：',
    'f32'       => '*32. 旅行及在期间生活费由以下方式支付：',
    'by_self'   => '申请人本人',
    'by_spon'   => '担保人：',
    'means_l'   => '生活费来源：',
    'cash'      => '现金 / Cash',
    'cheques'   => '旅行支票',
    'credit'    => '信用卡',
    'p_accom'   => '预付住宿',
    'p_trans'   => '预付交通',
    'other_m'   => '其他',
    'in_boxes'  => '在第30 / 31项中注明',
    'other_sp'  => '其他',
    'accom_p'   => '为申请人提供住宿',
    'all_exp'   => '支付全部费用',
    'pd_l'      => '地点和日期 / Place and date：',
    'sig_l'     => '签名（未成年人：监护人签名）：',
    'sig_draw'  => '请在此处用鼠标或手指签名',
    'sig_clear' => '清除',
    'sig_ok'    => '确认',
    'btn_pdf'   => '保存为PDF',
    'btn_email' => '提交表格',
    'sending'   => '发送中\u2026',
    'ok_msg'    => '表格发送成功！',
    'err_msg'   => '发送错误，请检查SMTP密码。',
    'leg1'      => '本人知悉并同意：故意提供虚假或不完整信息可能导致签证被拒绝、已批准签证被撤销或依据申请提交所在成员国的法律受到追诉。',
    'leg2'      => '本人承诺在所获签证到期前离开成员国领土。本人已被告知，持有签证仅是进入欧洲成员国领土的条件之一。',
    'fn1'       => '* 欧盟 / 欧经区 / 瑞士公民的家庭成员无需填写第21、22、30、31和32项（标有*号）。',
    'fn2'       => '* 第1至3项应按旅行证件中的数据填写。',
];

// =============================================================================
//  LANGUE ACTIVE
// =============================================================================
$lang = in_array($_GET['lang'] ?? '', $allLangs, true) ? $_GET['lang'] : 'fr';
$u    = $T[$lang];
$isRtl = ($lang === 'ar');
$t    = fn(string $k): string => $u[$k] ?? $k;
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?= htmlspecialchars($t('title1')) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Caveat:wght@400;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
/* ── Reset & Base ─────────────────────────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body {
    background: #e8e8e8;
    font-family: 'Inter', sans-serif;
    font-size: 13px;
    color: #222;
    min-height: 100vh;
}

/* ── Language bar ──────────────────────────────────────────────────────────── */
.lang-bar {
    position: fixed; top: 0; left: 0; right: 0; z-index: 100;
    background: #1a1a2e;
    display: flex; flex-wrap: wrap; gap: 6px;
    padding: 8px 16px;
    box-shadow: 0 2px 8px rgba(0,0,0,.35);
}
.lang-bar a {
    text-decoration: none;
    background: rgba(255,255,255,.1);
    color: #fff;
    border-radius: 20px;
    padding: 4px 12px;
    font-size: 13px;
    font-weight: 500;
    transition: background .2s;
    white-space: nowrap;
}
.lang-bar a:hover  { background: rgba(255,255,255,.25); }
.lang-bar a.active { background: #4361ee; }

/* ── Page wrapper ──────────────────────────────────────────────────────────── */
.page-wrap { max-width: 900px; margin: 68px auto 100px; padding: 0 12px; }

/* ── Form card ─────────────────────────────────────────────────────────────── */
.form-card { background: #fff; padding: 28px 32px; box-shadow: 0 4px 24px rgba(0,0,0,.18); }

/* ── Header ────────────────────────────────────────────────────────────────── */
.hdr { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
.hdr-title { text-align: center; vertical-align: middle; }
.hdr-title h1 { font-size: 14px; font-weight: 700; line-height: 1.4; }
.hdr-title h2 { font-size: 13px; font-weight: 700; line-height: 1.4; }
.hdr-title .free { font-size: 11px; font-style: italic; color: #555; margin-top: 2px; }

/* ── Photo box ─────────────────────────────────────────────────────────────── */
.photo-box {
    width: 115px; height: 140px;
    border: 2px dashed #777;
    display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    cursor: pointer; text-align: center;
    background: #fafafa; color: #555;
    font-size: 12px; gap: 6px; overflow: hidden;
}
.photo-box img   { width: 100%; height: 100%; object-fit: cover; }
.photo-box input { display: none; }

/* ── Form tables ───────────────────────────────────────────────────────────── */
.ft     { width: 100%; border-collapse: collapse; }
.ft td  { border: 1px solid #aaa; padding: 4px 6px; vertical-align: top; }

/* ── Field label ───────────────────────────────────────────────────────────── */
.lbl {
    font-size: 9.5px; color: #444;
    line-height: 1.3; display: block; margin-bottom: 2px;
}

/* ── Handwriting inputs ────────────────────────────────────────────────────── */
input[type=text],
input[type=email],
input[type=date],
input[type=tel],
textarea {
    font-family: 'Caveat', cursive;
    font-size: 15px;
    color: #0a3d8f;
    border: none;
    border-bottom: 1px solid #666;
    background: transparent;
    width: 100%;
    outline: none;
    padding: 1px 2px;
    resize: none;
}
input:focus, textarea:focus {
    border-bottom-color: #0a3d8f;
    background: rgba(10,61,143,.04);
}
textarea { height: 36px; line-height: 1.3; }

/* ── Checkbox groups ───────────────────────────────────────────────────────── */
.cbg { display: flex; flex-wrap: wrap; gap: 5px 12px; margin-top: 3px; }
.cbg label { display: flex; align-items: center; gap: 4px; font-size: 10px; cursor: pointer; }
input[type=checkbox] { width: 12px; height: 12px; cursor: pointer; flex-shrink: 0; }

/* ── Admin box ─────────────────────────────────────────────────────────────── */
.admin-box {
    border: 1.5px solid #555;
    padding: 6px 8px;
    font-size: 9px;
    line-height: 1.6;
    background: #fafafa;
}
.admin-box h3 { font-size: 10px; font-weight: 700; text-align: center; margin-bottom: 4px; line-height: 1.4; }
.admin-input {
    font-family: 'Caveat', cursive;
    font-size: 14px; color: #0a3d8f;
    border: none; border-bottom: 1px solid #aaa;
    background: transparent; outline: none;
    width: 100%; margin-bottom: 4px;
}
.admin-line { border-bottom: 1px solid #ccc; margin: 2px 0 4px; min-height: 14px; }

/* ── Legal text ────────────────────────────────────────────────────────────── */
.legal {
    border: 1px solid #aaa;
    padding: 8px 10px;
    font-size: 8.5px;
    color: #333;
    line-height: 1.5;
    margin-top: 6px;
}
.legal p { margin-bottom: 5px; }

/* ── Signature pad ─────────────────────────────────────────────────────────── */
.sig-wrap { margin-top: 4px; }
#sig-canvas {
    border: 1px solid #aaa;
    cursor: crosshair;
    background: #fff;
    width: 100%; height: 80px;
    display: block;
    touch-action: none;
}
#sig-preview {
    max-width: 100%; height: 80px;
    object-fit: contain;
    display: none;
    border: 1px solid #aaa;
}
.sig-btns { display: flex; gap: 6px; margin-top: 4px; }
.sig-btns button {
    font-size: 11px; padding: 3px 10px;
    border: 1px solid #aaa; border-radius: 3px;
    cursor: pointer; background: #f5f5f5;
}
.sig-btns button:hover { background: #e0e0e0; }

/* ── Footer notes ──────────────────────────────────────────────────────────── */
.footer-notes {
    font-size: 8px; color: #444;
    border-top: 1px solid #ccc;
    padding-top: 6px; margin-top: 10px; line-height: 1.5;
}

/* ── Action bar ────────────────────────────────────────────────────────────── */
.action-bar {
    position: fixed; bottom: 0; left: 0; right: 0;
    background: rgba(255,255,255,.96);
    backdrop-filter: blur(8px);
    border-top: 1px solid #ddd;
    display: flex; justify-content: center; gap: 16px;
    padding: 12px 20px; z-index: 100;
    box-shadow: 0 -2px 12px rgba(0,0,0,.1);
}
.btn-pdf {
    background: #1a1a2e; color: #fff;
    border: none; border-radius: 8px;
    padding: 10px 28px; font-size: 15px;
    cursor: pointer; font-weight: 600;
}
.btn-pdf:hover { background: #2d2d5e; }
.btn-email {
    background: #2d6a4f; color: #fff;
    border: none; border-radius: 8px;
    padding: 10px 28px; font-size: 15px;
    cursor: pointer; font-weight: 600;
}
.btn-email:hover    { background: #1b4332; }
.btn-email:disabled { background: #aaa; cursor: not-allowed; }

/* ── Toast notifications ───────────────────────────────────────────────────── */
.toast {
    position: fixed; bottom: 80px;
    left: 50%; transform: translateX(-50%);
    padding: 10px 24px; border-radius: 8px;
    font-size: 14px; font-weight: 600; z-index: 200;
    box-shadow: 0 4px 16px rgba(0,0,0,.2);
    animation: fadeIn .3s ease;
    white-space: nowrap;
}
.toast.ok { background: #2d6a4f; color: #fff; }
.toast.er { background: #c62828; color: #fff; }
@keyframes fadeIn {
    from { opacity: 0; transform: translateX(-50%) translateY(10px); }
    to   { opacity: 1; transform: translateX(-50%) translateY(0);    }
}

/* ── RTL support ───────────────────────────────────────────────────────────── */
[dir=rtl] .lang-bar       { flex-direction: row-reverse; }
[dir=rtl] .cbg            { flex-direction: row-reverse; }
[dir=rtl] input,
[dir=rtl] textarea         { direction: rtl; text-align: right; }
[dir=rtl] .admin-box      { text-align: right; }
[dir=rtl] .action-bar     { flex-direction: row-reverse; }
[dir=rtl] .hdr-title      { text-align: center; }

/* ── Print ─────────────────────────────────────────────────────────────────── */
@media print {
    .lang-bar, .action-bar { display: none !important; }
    .page-wrap  { margin: 0; padding: 0; }
    .form-card  { box-shadow: none; padding: 16px; }
}
</style>
</head>
<body>

<!-- ══ LANGUAGE BAR ══════════════════════════════════════════════════════════ -->
<nav class="lang-bar">
<?php foreach ($allLangs as $l): ?>
    <a href="?lang=<?= $l ?>" class="<?= $l === $lang ? 'active' : '' ?>">
        <?= $flags[$l] ?> <?= htmlspecialchars($names[$l]) ?>
    </a>
<?php endforeach; ?>
</nav>

<!-- ══ FORM ══════════════════════════════════════════════════════════════════ -->
<div class="page-wrap">
<form id="main-form" method="POST" enctype="multipart/form-data">
<input type="hidden" name="sd" id="sig-data">

<div class="form-card" id="form-print">

    <!-- ── HEADER ──────────────────────────────────────────────────────────── -->
    <table class="hdr">
    <tbody><tr>
        <!-- EU Flag -->
        <td style="width:85px;vertical-align:middle;">
            <svg width="72" height="48" viewBox="0 0 72 48" style="display:block;border:1px solid #ccc;">
                <rect width="72" height="48" fill="#003399"/>
                <?php
                for ($i = 0; $i < 12; $i++) {
                    $a  = ($i * 30 - 90) * M_PI / 180;
                    $cx = round(36 + 14 * cos($a), 2);
                    $cy = round(24 + 14 * sin($a), 2);
                    echo "<polygon points='0,-3.5 0.8,-1 2.8,-1 1.2,0.6 1.8,2.8 0,1.6 -1.8,2.8 -1.2,0.6 -2.8,-1 -0.8,-1'"
                       . " fill='#FFCC00' transform='translate($cx,$cy)'/>";
                }
                ?>
            </svg>
        </td>
        <!-- Titles -->
        <td class="hdr-title">
            <h1><?= htmlspecialchars($t('title1')) ?></h1>
            <h2><?= htmlspecialchars($t('title2')) ?></h2>
            <div class="free"><?= $t('free') ?></div>
        </td>
        <!-- Photo -->
        <td style="width:120px;vertical-align:middle;text-align:right;">
            <div class="photo-box" id="photo-box">
                <div id="photo-icon">
                    <div style="font-size:28px;">📷</div>
                    <div style="font-weight:700;font-size:13px;"><?= htmlspecialchars($t('photo')) ?></div>
                    <div style="font-size:10px;color:#888;"><?= htmlspecialchars($t('photo_hint')) ?></div>
                </div>
                <img id="photo-preview" style="display:none;" alt="">
                <input type="file" id="photo-input" name="photo" accept="image/*">
            </div>
        </td>
    </tr></tbody>
    </table>

    <!-- ── MAIN GRID : LEFT (fields) + RIGHT (admin) ───────────────────────── -->
    <table class="ft"><tbody><tr>

        <!-- ===== LEFT COLUMN — FORM FIELDS ================================== -->
        <td style="width:70%;vertical-align:top;padding:0;">
        <table class="ft" style="border:none;"><tbody>

            <!-- F1 Surname -->
            <tr><td style="border-left:none;border-right:none;border-top:none;">
                <span class="lbl"><?= htmlspecialchars($t('f1')) ?></span>
                <input type="text" name="f1" placeholder="…">
            </td></tr>

            <!-- F2 Surname at birth -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f2')) ?></span>
                <input type="text" name="f2" placeholder="…">
            </td></tr>

            <!-- F3 First name -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f3')) ?></span>
                <input type="text" name="f3" placeholder="…">
            </td></tr>

            <!-- F4 DOB | F5 POB | F7 Nationality -->
            <tr><td style="border-left:none;border-right:none;padding:0;">
                <table class="ft" style="border:none;"><tbody><tr>
                    <td style="width:38%;border-left:none;border-top:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f4')) ?></span>
                        <input type="date" name="f4">
                    </td>
                    <td style="width:30%;border-top:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f5')) ?></span>
                        <input type="text" name="f5" placeholder="…">
                    </td>
                    <td style="width:32%;border-top:none;border-right:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f7')) ?></span>
                        <input type="text" name="f7" placeholder="…">
                    </td>
                </tr></tbody></table>
            </td></tr>

            <!-- F6 Country/Nationality of birth -->
            <tr><td style="border-left:none;border-right:none;padding:0;">
                <table class="ft" style="border:none;"><tbody><tr>
                    <td style="border-left:none;border-top:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f6c')) ?></span>
                        <input type="text" name="f6c" placeholder="…">
                    </td>
                    <td style="border-top:none;border-right:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f6n')) ?></span>
                        <input type="text" name="f6n" placeholder="…">
                        <span class="lbl" style="margin-top:4px;"><?= htmlspecialchars($t('f6o')) ?></span>
                        <input type="text" name="f6o" placeholder="…">
                    </td>
                </tr></tbody></table>
            </td></tr>

            <!-- F8 Sex | F9 Marital status -->
            <tr><td style="border-left:none;border-right:none;padding:0;">
                <table class="ft" style="border:none;"><tbody><tr>
                    <td style="width:24%;border-left:none;border-top:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f8')) ?></span>
                        <div class="cbg">
                            <label><input type="checkbox" name="f8m"> <?= htmlspecialchars($t('male')) ?></label>
                            <label><input type="checkbox" name="f8f"> <?= htmlspecialchars($t('female')) ?></label>
                        </div>
                    </td>
                    <td style="border-top:none;border-right:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f9')) ?></span>
                        <div class="cbg">
                            <label><input type="checkbox" name="f9s"> <?= htmlspecialchars($t('ms_single')) ?></label>
                            <label><input type="checkbox" name="f9m"> <?= htmlspecialchars($t('ms_mar'))    ?></label>
                            <label><input type="checkbox" name="f9r"> <?= htmlspecialchars($t('ms_reg'))    ?></label>
                            <label><input type="checkbox" name="f9p"> <?= htmlspecialchars($t('ms_sep'))    ?></label>
                            <label><input type="checkbox" name="f9d"> <?= htmlspecialchars($t('ms_div'))    ?></label>
                            <label><input type="checkbox" name="f9w"> <?= htmlspecialchars($t('ms_wid'))    ?></label>
                        </div>
                        <label style="font-size:10px;display:flex;align-items:center;gap:4px;margin-top:3px;">
                            <input type="checkbox" name="f9xc">
                            <?= htmlspecialchars($t('ms_oth')) ?>
                            <input type="text" name="f9x" style="width:100px;">
                        </label>
                    </td>
                </tr></tbody></table>
            </td></tr>

            <!-- F10 Minor -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f10')) ?></span>
                <textarea name="f10"></textarea>
            </td></tr>

            <!-- F11 National ID -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f11')) ?></span>
                <input type="text" name="f11" placeholder="…">
            </td></tr>

            <!-- F12 Travel document type -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f12')) ?></span>
                <div class="cbg">
                    <label><input type="checkbox" name="f12a"> <?= htmlspecialchars($t('p1')) ?></label>
                    <label><input type="checkbox" name="f12b"> <?= htmlspecialchars($t('p2')) ?></label>
                    <label><input type="checkbox" name="f12c"> <?= htmlspecialchars($t('p3')) ?></label>
                    <label><input type="checkbox" name="f12d"> <?= htmlspecialchars($t('p4')) ?></label>
                    <label><input type="checkbox" name="f12e"> <?= htmlspecialchars($t('p5')) ?></label>
                </div>
                <label style="font-size:10px;display:flex;align-items:center;gap:4px;margin-top:3px;">
                    <input type="checkbox" name="f12f">
                    <?= htmlspecialchars($t('p6')) ?>
                    <input type="text" name="f12x" style="flex:1;">
                </label>
            </td></tr>

            <!-- F13 Number | F14 Issue | F15 Expiry | F16 Country -->
            <tr><td style="border-left:none;border-right:none;padding:0;">
                <table class="ft" style="border:none;"><tbody><tr>
                    <td style="border-left:none;border-top:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f13')) ?></span>
                        <input type="text" name="f13" placeholder="…">
                    </td>
                    <td style="border-top:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f14')) ?></span>
                        <input type="date" name="f14">
                    </td>
                    <td style="border-top:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f15')) ?></span>
                        <input type="date" name="f15">
                    </td>
                    <td style="border-top:none;border-right:none;">
                        <span class="lbl"><?= htmlspecialchars($t('f16')) ?></span>
                        <input type="text" name="f16" placeholder="…">
                    </td>
                </tr></tbody></table>
            </td></tr>

            <!-- F17 Issuing authority -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f17')) ?></span>
                <input type="text" name="f17" placeholder="…">
            </td></tr>

            <!-- F18 EU family member -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f18')) ?></span>
                <table style="width:100%;border-collapse:collapse;margin-top:4px;"><tbody>
                    <tr>
                        <td style="width:33%;padding:2px 4px;border:1px solid #ccc;">
                            <span class="lbl"><?= htmlspecialchars($t('sl')) ?></span>
                            <input type="text" name="f18s" placeholder="…">
                        </td>
                        <td style="width:33%;padding:2px 4px;border:1px solid #ccc;">
                            <span class="lbl"><?= htmlspecialchars($t('fl')) ?></span>
                            <input type="text" name="f18f" placeholder="…">
                        </td>
                        <td style="width:34%;padding:2px 4px;border:1px solid #ccc;">
                            <span class="lbl"><?= htmlspecialchars($t('dl')) ?></span>
                            <input type="date" name="f18d">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:2px 4px;border:1px solid #ccc;">
                            <span class="lbl"><?= htmlspecialchars($t('nl')) ?></span>
                            <input type="text" name="f18n" placeholder="…">
                        </td>
                        <td style="padding:2px 4px;border:1px solid #ccc;">
                            <span class="lbl"><?= htmlspecialchars($t('tl')) ?></span>
                            <input type="text" name="f18t" placeholder="…">
                        </td>
                        <td style="padding:2px 4px;border:1px solid #ccc;">
                            <span class="lbl"><?= htmlspecialchars($t('ll')) ?></span>
                            <input type="text" name="f18l" placeholder="…">
                        </td>
                    </tr>
                </tbody></table>
            </td></tr>

            <!-- F19 Address / email / phone -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f19')) ?></span>
                <textarea name="f19a" style="height:28px;"></textarea>
                <div style="display:flex;gap:8px;margin-top:3px;">
                    <div style="flex:1;">
                        <input type="email" name="f19e" placeholder="email@…">
                    </div>
                    <div style="flex:1;">
                        <span class="lbl"><?= htmlspecialchars($t('ph_l')) ?></span>
                        <input type="tel" name="f19p" placeholder="+…">
                    </div>
                </div>
            </td></tr>

            <!-- F20 Other residence -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f20')) ?></span>
                <div class="cbg">
                    <label><input type="checkbox" name="f20n"> <?= htmlspecialchars($t('no'))  ?></label>
                    <label><input type="checkbox" name="f20y"> <?= htmlspecialchars($t('yes')) ?></label>
                </div>
                <div style="display:flex;gap:8px;margin-top:3px;align-items:center;font-size:10px;flex-wrap:wrap;">
                    <span><?= htmlspecialchars($t('permit_l')) ?></span>
                    <span><?= htmlspecialchars($t('num_l'))    ?></span>
                    <input type="text" name="f20pn" style="width:100px;">
                    <span><?= htmlspecialchars($t('valid_l'))  ?></span>
                    <input type="date" name="f20pu" style="width:140px;">
                </div>
            </td></tr>

            <!-- F21 Occupation -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f21')) ?></span>
                <input type="text" name="f21" placeholder="…">
            </td></tr>

            <!-- F22 Employer -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f22')) ?></span>
                <textarea name="f22"></textarea>
            </td></tr>

            <!-- F23 Purpose -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f23')) ?></span>
                <div class="cbg">
                    <label><input type="checkbox" name="f23a"> <?= htmlspecialchars($t('pur1')) ?></label>
                    <label><input type="checkbox" name="f23b"> <?= htmlspecialchars($t('pur2')) ?></label>
                    <label><input type="checkbox" name="f23c"> <?= htmlspecialchars($t('pur3')) ?></label>
                    <label><input type="checkbox" name="f23d"> <?= htmlspecialchars($t('pur4')) ?></label>
                    <label><input type="checkbox" name="f23e"> <?= htmlspecialchars($t('pur5')) ?></label>
                    <label><input type="checkbox" name="f23f"> <?= htmlspecialchars($t('pur6')) ?></label>
                    <label><input type="checkbox" name="f23g"> <?= htmlspecialchars($t('pur7')) ?></label>
                    <label><input type="checkbox" name="f23h"> <?= htmlspecialchars($t('pur8')) ?></label>
                    <label><input type="checkbox" name="f23i"> <?= htmlspecialchars($t('pur9')) ?></label>
                </div>
            </td></tr>

            <!-- F24 Additional info -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f24')) ?></span>
                <textarea name="f24"></textarea>
            </td></tr>

            <!-- F25 Main destination -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f25')) ?></span>
                <input type="text" name="f25" placeholder="…">
            </td></tr>

            <!-- F26 First entry state -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f26')) ?></span>
                <input type="text" name="f26" placeholder="…">
            </td></tr>

            <!-- F27 Number of entries + dates -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f27')) ?></span>
                <div class="cbg">
                    <label><input type="checkbox" name="f27a"> <?= htmlspecialchars($t('en1')) ?></label>
                    <label><input type="checkbox" name="f27b"> <?= htmlspecialchars($t('en2')) ?></label>
                    <label><input type="checkbox" name="f27c"> <?= htmlspecialchars($t('en3')) ?></label>
                </div>
                <div style="display:flex;gap:16px;margin-top:4px;font-size:10px;flex-wrap:wrap;">
                    <div>
                        <span class="lbl"><?= htmlspecialchars($t('arr_l')) ?></span>
                        <input type="date" name="f27ar">
                    </div>
                    <div>
                        <span class="lbl"><?= htmlspecialchars($t('dep_l')) ?></span>
                        <input type="date" name="f27de">
                    </div>
                </div>
            </td></tr>

            <!-- F28 Fingerprints -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f28')) ?></span>
                <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;margin-top:3px;">
                    <div class="cbg">
                        <label><input type="checkbox" name="f28n"> <?= htmlspecialchars($t('fp0')) ?></label>
                        <label><input type="checkbox" name="f28y"> <?= htmlspecialchars($t('fp1')) ?></label>
                    </div>
                    <div style="font-size:10px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                        <span><?= htmlspecialchars($t('dik_l')) ?></span>
                        <input type="date" name="f28d" style="width:140px;">
                        <span><?= htmlspecialchars($t('vn_l')) ?></span>
                        <input type="text" name="f28v" style="width:100px;">
                    </div>
                </div>
            </td></tr>

            <!-- F29 Entry permit -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f29')) ?></span>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;font-size:10px;margin-top:3px;">
                    <span><?= htmlspecialchars($t('ib_l')) ?></span>
                    <input type="text" name="f29i" style="width:110px;">
                    <span><?= htmlspecialchars($t('vf_l')) ?></span>
                    <input type="date" name="f29f" style="width:140px;">
                    <span><?= htmlspecialchars($t('ut_l')) ?></span>
                    <input type="date" name="f29u" style="width:140px;">
                </div>
            </td></tr>

            <!-- F30 Inviting person -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f30')) ?></span>
                <textarea name="f30"></textarea>
                <span class="lbl" style="margin-top:3px;"><?= htmlspecialchars($t('addr_l')) ?></span>
                <textarea name="f30a"></textarea>
            </td></tr>

            <!-- F31 Inviting company -->
            <tr><td style="border-left:none;border-right:none;">
                <span class="lbl"><?= htmlspecialchars($t('f31')) ?></span>
                <textarea name="f31"></textarea>
                <span class="lbl" style="margin-top:3px;"><?= htmlspecialchars($t('cont_l')) ?></span>
                <textarea name="f31c"></textarea>
                <span class="lbl" style="margin-top:3px;"><?= htmlspecialchars($t('org_ph_l')) ?></span>
                <input type="tel" name="f31p" placeholder="+…">
            </td></tr>

            <!-- F32 Costs -->
            <tr><td style="border-left:none;border-right:none;border-bottom:none;">
                <span class="lbl"><?= htmlspecialchars($t('f32')) ?></span>
                <!-- By applicant -->
                <div class="cbg" style="margin-top:3px;">
                    <label><input type="checkbox" name="f32a"> <?= htmlspecialchars($t('by_self')) ?></label>
                </div>
                <div style="margin-top:4px;">
                    <span class="lbl"><?= htmlspecialchars($t('means_l')) ?></span>
                    <div class="cbg">
                        <label><input type="checkbox" name="f32ca"> <?= htmlspecialchars($t('cash'))    ?></label>
                        <label><input type="checkbox" name="f32ch"> <?= htmlspecialchars($t('cheques')) ?></label>
                        <label><input type="checkbox" name="f32cr"> <?= htmlspecialchars($t('credit'))  ?></label>
                        <label><input type="checkbox" name="f32pa"> <?= htmlspecialchars($t('p_accom')) ?></label>
                        <label><input type="checkbox" name="f32pt"> <?= htmlspecialchars($t('p_trans')) ?></label>
                        <label>
                            <input type="checkbox" name="f32om">
                            <?= htmlspecialchars($t('other_m')) ?>
                            <input type="text" name="f32mo" style="width:70px;">
                        </label>
                    </div>
                </div>
                <!-- By sponsor -->
                <div style="margin-top:4px;">
                    <label style="font-size:10px;display:flex;align-items:center;gap:4px;">
                        <input type="checkbox" name="f32s">
                        <?= htmlspecialchars($t('by_spon')) ?>
                    </label>
                    <div class="cbg" style="margin-top:3px;margin-left:14px;">
                        <label><input type="checkbox" name="f32si"> <?= htmlspecialchars($t('in_boxes')) ?></label>
                        <label>
                            <input type="checkbox" name="f32sc">
                            <?= htmlspecialchars($t('other_sp')) ?>
                            <input type="text" name="f32so" style="width:70px;">
                        </label>
                    </div>
                    <div style="margin-top:3px;margin-left:14px;">
                        <span class="lbl"><?= htmlspecialchars($t('means_l')) ?></span>
                        <div class="cbg">
                            <label><input type="checkbox" name="f32ac"> <?= htmlspecialchars($t('accom_p'))  ?></label>
                            <label><input type="checkbox" name="f32ae"> <?= htmlspecialchars($t('all_exp'))  ?></label>
                            <label><input type="checkbox" name="f32p2"> <?= htmlspecialchars($t('p_trans'))  ?></label>
                            <label>
                                <input type="checkbox" name="f32o2">
                                <?= htmlspecialchars($t('other_m')) ?>
                                <input type="text" name="f32s2" style="width:70px;">
                            </label>
                        </div>
                    </div>
                </div>
            </td></tr>

        </tbody></table>
        </td>

        <!-- ===== RIGHT COLUMN — ADMIN BOX =================================== -->
        <td style="width:30%;vertical-align:top;">
        <div class="admin-box">
            <h3><?= htmlspecialchars($t('adm1')) ?><br><?= htmlspecialchars($t('adm2')) ?></h3>

            <span class="lbl"><?= htmlspecialchars($t('req_date')) ?></span>
            <input type="date" name="ard" class="admin-input">
            <div class="admin-line"></div>

            <span class="lbl"><?= htmlspecialchars($t('req_num')) ?></span>
            <input type="text" name="arn" class="admin-input" placeholder="…">
            <div class="admin-line"></div>

            <span class="lbl"><?= htmlspecialchars($t('sub_at')) ?></span>
            <div class="cbg" style="flex-direction:column;gap:3px;margin-top:3px;">
                <label><input type="checkbox" name="aae"> <?= htmlspecialchars($t('embassy'))  ?></label>
                <label><input type="checkbox" name="aap"> <?= htmlspecialchars($t('provider')) ?></label>
                <label><input type="checkbox" name="aai"> <?= htmlspecialchars($t('interm'))   ?></label>
                <label>
                    <input type="checkbox" name="aab">
                    <?= htmlspecialchars($t('border')) ?>
                    <input type="text" name="abn"
                           style="width:55px;font-family:Caveat,cursive;font-size:13px;color:#0a3d8f;
                                  border:none;border-bottom:1px solid #aaa;background:transparent;outline:none;">
                </label>
            </div>
            <div style="font-size:9px;color:#888;margin-top:2px;">……………………………</div>
            <label style="font-size:10px;"><input type="checkbox" name="aao"> <?= htmlspecialchars($t('other')) ?></label>
            <div class="admin-line"></div>

            <span class="lbl"><?= htmlspecialchars($t('proc_by')) ?></span>
            <input type="text" name="apb" class="admin-input" placeholder="…">
            <div class="admin-line"></div>

            <span class="lbl"><?= htmlspecialchars($t('docs')) ?></span>
            <div class="cbg" style="flex-direction:column;gap:3px;margin-top:3px;">
                <label><input type="checkbox" name="dt"> <?= htmlspecialchars($t('doc_t'))   ?></label>
                <label><input type="checkbox" name="dm"> <?= htmlspecialchars($t('doc_m'))   ?></label>
                <label><input type="checkbox" name="di"> <?= htmlspecialchars($t('doc_i'))   ?></label>
                <label><input type="checkbox" name="dd"> <?= htmlspecialchars($t('doc_tr'))  ?></label>
                <label><input type="checkbox" name="da"> <?= htmlspecialchars($t('doc_ins')) ?></label>
            </div>
            <div class="admin-line"></div>

            <span class="lbl"><?= htmlspecialchars($t('remarks')) ?></span>
            <textarea name="arm"
                      style="width:100%;height:50px;font-family:Caveat,cursive;font-size:13px;
                             color:#0a3d8f;border:1px solid #aaa;background:transparent;
                             outline:none;resize:none;padding:2px;"></textarea>
            <div class="admin-line"></div>

            <span class="lbl"><?= htmlspecialchars($t('visa_dec')) ?></span>
            <div class="cbg" style="flex-direction:column;gap:3px;margin-top:3px;">
                <label><input type="checkbox" name="vr"> <?= htmlspecialchars($t('refused'))  ?></label>
                <label><input type="checkbox" name="va"> <?= htmlspecialchars($t('visa_a'))   ?></label>
                <label><input type="checkbox" name="vc"> <?= htmlspecialchars($t('visa_c'))   ?></label>
                <label><input type="checkbox" name="vl"> <?= htmlspecialchars($t('visa_ltd')) ?></label>
            </div>
        </div>
        </td>

    </tr></tbody></table>

    <!-- ── LEGAL TEXT ──────────────────────────────────────────────────────── -->
    <div class="legal">
        <p><?= $t('leg1') ?></p>
        <p><?= $t('leg2') ?></p>
    </div>

    <!-- ── SIGNATURE ROW ───────────────────────────────────────────────────── -->
    <table class="ft" style="margin-top:4px;"><tbody><tr>
        <td style="width:50%;border-left:none;border-bottom:none;">
            <span class="lbl"><?= htmlspecialchars($t('pd_l')) ?></span>
            <input type="text" name="pd" placeholder="…">
        </td>
        <td style="width:50%;border-right:none;border-bottom:none;">
            <span class="lbl"><?= htmlspecialchars($t('sig_l')) ?></span>
            <div class="sig-wrap">
                <canvas id="sig-canvas"></canvas>
                <img id="sig-preview" alt="Signature">
                <div class="sig-btns">
                    <button type="button" id="btn-clear"><?= htmlspecialchars($t('sig_clear')) ?></button>
                    <button type="button" id="btn-save" ><?= htmlspecialchars($t('sig_ok'))    ?></button>
                </div>
            </div>
        </td>
    </tr></tbody></table>

    <!-- ── FOOTER NOTES ────────────────────────────────────────────────────── -->
    <div class="footer-notes">
        <p><?= $t('fn1') ?></p>
        <p style="margin-top:3px;"><?= $t('fn2') ?></p>
        <p style="text-align:center;margin-top:6px;font-style:italic;">4</p>
    </div>

</div><!-- /form-card -->
</form>
</div><!-- /page-wrap -->

<!-- ══ ACTION BAR ════════════════════════════════════════════════════════════ -->
<div class="action-bar">
    <button type="button" class="btn-pdf" onclick="window.print()">
        <?= htmlspecialchars($t('btn_pdf')) ?>
    </button>
    <button type="button" class="btn-email" id="btn-email"
            data-sending="<?= htmlspecialchars($t('sending')) ?>"
            data-ok="<?= htmlspecialchars($t('ok_msg')) ?>"
            data-er="<?= htmlspecialchars($t('err_msg')) ?>">
        <?= htmlspecialchars($t('btn_email')) ?>
    </button>
</div>

<script>
// =============================================================================
//  Photo preview
// =============================================================================
(function () {
    var box = document.getElementById('photo-box'),
        inp = document.getElementById('photo-input'),
        img = document.getElementById('photo-preview'),
        ico = document.getElementById('photo-icon');

    box.addEventListener('click', function () { inp.click(); });
    inp.addEventListener('change', function () {
        if (!inp.files[0]) return;
        img.src = URL.createObjectURL(inp.files[0]);
        img.style.display = 'block';
        ico.style.display = 'none';
    });
}());

// =============================================================================
//  Signature pad
// =============================================================================
(function () {
    var canvas = document.getElementById('sig-canvas'),
        preview = document.getElementById('sig-preview'),
        hidden  = document.getElementById('sig-data'),
        btnClear = document.getElementById('btn-clear'),
        btnSave  = document.getElementById('btn-save');

    if (!canvas) return;

    var ctx     = canvas.getContext('2d');
    var drawing = false;
    var hasLine = false;

    function resize() {
        var r   = canvas.getBoundingClientRect();
        var dpr = window.devicePixelRatio || 1;
        canvas.width  = r.width  * dpr;
        canvas.height = r.height * dpr;
        ctx.scale(dpr, dpr);
        ctx.strokeStyle = '#0a3d8f';
        ctx.lineWidth   = 2;
        ctx.lineCap     = 'round';
        ctx.lineJoin    = 'round';
    }
    resize();
    window.addEventListener('resize', resize);

    function getPos(e) {
        var r = canvas.getBoundingClientRect();
        var s = e.touches ? e.touches[0] : e;
        return { x: s.clientX - r.left, y: s.clientY - r.top };
    }

    canvas.addEventListener('mousedown', function (e) {
        drawing = true;
        var p = getPos(e);
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
    });
    canvas.addEventListener('mousemove', function (e) {
        if (!drawing) return;
        var p = getPos(e);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
        hasLine = true;
    });
    canvas.addEventListener('mouseup',    function () { drawing = false; });
    canvas.addEventListener('mouseleave', function () { drawing = false; });

    canvas.addEventListener('touchstart', function (e) {
        e.preventDefault();
        drawing = true;
        var p = getPos(e);
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
    }, { passive: false });
    canvas.addEventListener('touchmove', function (e) {
        e.preventDefault();
        if (!drawing) return;
        var p = getPos(e);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
        hasLine = true;
    }, { passive: false });
    canvas.addEventListener('touchend', function () { drawing = false; });

    btnClear.addEventListener('click', function () {
        var r = canvas.getBoundingClientRect();
        ctx.clearRect(0, 0, r.width, r.height);
        hasLine = false;
        hidden.value = '';
        preview.style.display = 'none';
        canvas.style.display  = 'block';
        btnSave.style.display = 'inline-block';
    });

    btnSave.addEventListener('click', function () {
        if (!hasLine) return;
        hidden.value = canvas.toDataURL('image/png');
        preview.src = hidden.value;
        preview.style.display = 'block';
        canvas.style.display  = 'none';
        btnSave.style.display = 'none';
    });
}());

// =============================================================================
//  Toast
// =============================================================================
function showToast(msg, type) {
    var old = document.querySelector('.toast');
    if (old) old.remove();
    var el = document.createElement('div');
    el.className = 'toast ' + (type || 'ok');
    el.textContent = msg;
    document.body.appendChild(el);
    setTimeout(function () { el.remove(); }, 4500);
}

// =============================================================================
//  Send form via AJAX
// =============================================================================
(function () {
    var btn = document.getElementById('btn-email');
    btn.addEventListener('click', async function () {
        btn.disabled = true;
        var orig = btn.textContent;
        btn.textContent = btn.dataset.sending;

        var fd = new FormData(document.getElementById('main-form'));
        fd.set('sd', document.getElementById('sig-data').value);

        try {
            var res = await fetch('?action=submit', { method: 'POST', body: fd });
            var j   = await res.json();
            if (j.ok) showToast(j.message || btn.dataset.ok, 'ok');
            else      showToast(j.error   || btn.dataset.er, 'er');
        } catch (err) {
            showToast(btn.dataset.er, 'er');
        } finally {
            btn.disabled    = false;
            btn.textContent = orig;
        }
    });
}());
</script>
</body>
</html>
