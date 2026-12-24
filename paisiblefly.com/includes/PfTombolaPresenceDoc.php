<?php
/**
 * Tombola Visa — document officiel envoyé au clic sur Présence.
 * Données du candidat, e-mail HTML, PDF TCPDF.
 */
declare(strict_types=1);

class PfTombolaPresenceDoc
{
    public const SUBJECT = 'Documents Tombola Visa';

    /**
     * @param array<string,mixed> $row
     * @return array{ok:bool,detail:string,file:string}
     */
    public static function send(array $row, string $code): array
    {
        $candidate = self::candidate($row, $code);
        $pdf = self::pdfBinary($candidate);
        $dir = self::storeDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Le dossier du PDF n’a pas pu être créé.');
        }
        $file = $dir . '/' . $candidate['code'] . '.pdf';
        if (@file_put_contents($file, $pdf, LOCK_EX) === false) {
            throw new RuntimeException('Le PDF n’a pas pu être enregistré.');
        }
        self::deliverMail($candidate, $pdf);
        return array(
            'ok' => true,
            'detail' => 'Document PDF envoyé à ' . $candidate['email'] . '.',
            'file' => $file,
        );
    }

    public static function publicError(Throwable $e): string
    {
        $msg = trim($e->getMessage());
        $known = array(
            'Aucune adresse e-mail',
            'TCPDF',
            'Pays attribué',
            'Le PDF',
            'Le dossier du PDF',
        );
        foreach ($known as $needle) {
            if ($msg !== '' && stripos($msg, $needle) !== false) {
                return $msg;
            }
        }
        return 'L’e-mail n’a pas pu être envoyé. Le dossier reste dans Présence approuvé : désactivez Présence, puis réactivez-la pour renvoyer le document.';
    }

    /**
     * @param array<string,mixed> $row
     * @return array{code:string,name:string,name_upper:string,email:string,country:string,flag:string,date:string,year:string,when:string,fee:string,fee_note:string,kind:string,children:bool}
     */
    private static function candidate(array $row, string $code): array
    {
        $code = strtoupper(trim($code));
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $name = trim((string) ($pl['nom_complet'] ?? ($row['nom'] ?? '')));
        if ($name === '') {
            $name = 'Candidat';
        }
        $email = trim((string) ($pl['email'] ?? ($row['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Aucune adresse e-mail valide sur ce dossier.');
        }
        $country = trim((string) ($row['pays_attribue'] ?? ''));
        if ($country !== '' && self::fold($country) === 'dubai') {
            $country = 'Japon';
        }
        if ($country === '') {
            throw new RuntimeException('Pays attribué introuvable pour ce dossier.');
        }
        $whenRaw = trim((string) ($row['approuve_at'] ?? ''));
        if ($whenRaw === '') {
            $whenRaw = trim((string) ($row['presence_at'] ?? ''));
        }
        $when = self::frenchDate($whenRaw);
        $fee = self::visaFee($country);
        $kind = strtolower(trim((string) ($pl['type'] ?? 'individuel')));
        if (!in_array($kind, array('individuel', 'couple', 'famille', 'enfants_uniquement'), true)) {
            $kind = 'individuel';
        }
        return array(
            'code' => $code,
            'name' => $name,
            'name_upper' => self::upper($name),
            'email' => $email,
            'country' => $country,
            'flag' => self::flagIso($country),
            'date' => $when['date'],
            'year' => $when['year'],
            'when' => trim($when['date'] . ' ' . $when['year']),
            'fee' => $fee['amount'],
            'fee_note' => $fee['note'],
            'kind' => $kind,
            'children' => $kind === 'famille' || $kind === 'enfants_uniquement',
        );
    }

    /** @return array{date:string,year:string} */
    private static function frenchDate(string $raw): array
    {
        $ts = strtotime($raw);
        if ($ts === false) {
            $ts = time();
        }
        $months = array(
            1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
            5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
            9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
        );
        $month = $months[(int) date('n', $ts)] ?? '';
        return array(
            'date' => (int) date('j', $ts) . ' ' . $month,
            'year' => date('Y', $ts),
        );
    }

    private static function upper(string $value): string
    {
        if (function_exists('mb_strtoupper')) {
            return mb_strtoupper($value, 'UTF-8');
        }
        return strtoupper($value);
    }

    private static function fold(string $value): string
    {
        $value = function_exists('mb_strtolower') ? mb_strtolower(trim($value), 'UTF-8') : strtolower(trim($value));
        return strtr($value, array(
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a', 'ù' => 'u', 'û' => 'u',
            'ô' => 'o', 'î' => 'i', 'ï' => 'i', 'ç' => 'c',
        ));
    }

    private static function flagIso(string $country): string
    {
        $map = array(
            'suisse' => 'ch',
            'egypte' => 'eg',
            'algerie' => 'dz',
            'russie' => 'ru',
            'maroc' => 'ma',
            'coree du sud' => 'kr',
            'bresil' => 'br',
            'dubai' => 'jp',
            'turquie' => 'tr',
            'canada' => 'ca',
            'japon' => 'jp',
        );
        return $map[self::fold($country)] ?? '';
    }

    /** @return array{amount:string,note:string} */
    private static function visaFee(string $country): array
    {
        $map = array(
            'suisse' => array('102 $', 'à payer le jour du rendez-vous à l’ambassade'),
            'bresil' => array('150 $', ''),
            'japon' => array('120 $', ''),
            'turquie' => array('250 $', ''),
            'coree du sud' => array('50 $', ''),
            'algerie' => array('100 $', ''),
            'russie' => array('120 $', ''),
            'egypte' => array('100 $', ''),
        );
        $hit = $map[self::fold($country)] ?? null;
        if ($hit === null) {
            return array('amount' => '', 'note' => 'Montant communiqué par l’agence');
        }
        return array('amount' => $hit[0], 'note' => $hit[1]);
    }

    /** @param array{code:string,name:string,name_upper:string,email:string,country:string,flag:string,date:string,year:string,when:string,fee:string,fee_note:string} $c */
    private static function deliverMail(array $c, string $pdf): void
    {
        $mailFile = __DIR__ . '/PfMail.php';
        if (!is_file($mailFile)) {
            throw new RuntimeException('Le service e-mail est introuvable.');
        }
        require_once $mailFile;
        if (!class_exists('PfMail', false) || !method_exists('PfMail', 'sendHtml')) {
            throw new RuntimeException('Le service e-mail est indisponible.');
        }
        PfMail::sendHtml(
            $c['email'],
            $c['name'],
            self::SUBJECT,
            self::emailHtml($c),
            array(),
            $pdf,
            'Tombola-Visa-' . $c['code'] . '.pdf',
            'application/pdf'
        );
    }

    /** @param array{code:string,name:string,name_upper:string,email:string,country:string,when:string} $c */
    private static function emailHtml(array $c): string
    {
        $name = htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8');
        $code = htmlspecialchars($c['code'], ENT_QUOTES, 'UTF-8');
        $country = htmlspecialchars($c['country'], ENT_QUOTES, 'UTF-8');
        $when = htmlspecialchars($c['when'], ENT_QUOTES, 'UTF-8');
        $css = '<style type="text/css">'
            . 'body{margin:0;padding:0;background:#eef3f8;}'
            . 'a{color:#0b3d6e;}'
            . '</style>';
        return '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . $css
            . '</head><body style="margin:0;padding:0;background:#eef3f8;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f8;margin:0;padding:0;">'
            . '<tr><td align="center" style="padding:28px 12px;">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #e2e8f0;">'
            . '<tr><td style="background:#0b3d6e;padding:22px 28px 18px;">'
            . '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:13px;letter-spacing:.16em;color:#e8c56b;font-weight:700;">PAISIBLE FLY</div>'
            . '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:22px;line-height:1.25;color:#ffffff;font-weight:800;margin-top:4px;">Documents Tombola Visa</div>'
            . '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:13px;color:#dbe7f5;margin-top:6px;">2ème édition · Jeu concours</div>'
            . '</td></tr>'
            . '<tr><td style="height:4px;background:#c8102e;font-size:0;line-height:0;">&nbsp;</td></tr>'
            . '<tr><td style="padding:28px 28px 8px;font-family:Segoe UI,Arial,sans-serif;font-size:16px;line-height:1.6;color:#1e293b;">'
            . 'Cher candidat <strong style="color:#0b3d6e;">' . $name . '</strong>, votre dossier est désormais payé et vous disposez d’un délai de <strong>14 jours</strong> pour commencer vos démarches. Veuillez télécharger le document PDF ci-joint afin de consulter tous les détails.'
            . '</td></tr>'
            . '<tr><td style="padding:8px 28px 22px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;">'
            . '<tr><td style="padding:16px 18px;font-family:Segoe UI,Arial,sans-serif;">'
            . '<div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#64748b;font-weight:700;">Votre dossier</div>'
            . '<div style="margin-top:8px;font-size:18px;font-weight:800;color:#0b3d6e;">' . $code . '</div>'
            . '<div style="margin-top:6px;font-size:14px;color:#334155;">Pays attribué : <strong>' . $country . '</strong></div>'
            . '<div style="margin-top:4px;font-size:14px;color:#334155;">Approuvé le ' . $when . '</div>'
            . '<div style="margin-top:12px;display:inline-block;background:#0b3d6e;color:#ffffff;font-size:13px;font-weight:700;padding:8px 12px;border-radius:999px;">PDF en pièce jointe</div>'
            . '</td></tr></table>'
            . '</td></tr>'
            . '<tr><td style="padding:4px 28px 26px;font-family:Segoe UI,Arial,sans-serif;font-size:13px;line-height:1.55;color:#64748b;">'
            . 'Paisible Fly – Agency<br>119, Av. Lokolela, 2ème niveau, Immeuble Voici l’homme, Kinshasa – RDC<br>'
            . '+243 84 444 4486 · <a href="mailto:infos@paisiblefly.com" style="color:#0b3d6e;text-decoration:none;">infos@paisiblefly.com</a> · www.paisiblefly.com'
            . '</td></tr>'
            . '</table>'
            . '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:11px;color:#94a3b8;padding-top:12px;">Message automatique — merci de ne pas répondre à cet e-mail.</div>'
            . '</td></tr></table></body></html>';
    }

    /** @param array{code:string,name:string,name_upper:string,email:string,country:string,flag:string,date:string,year:string,when:string,fee:string,fee_note:string} $c */
    private static function pdfBinary(array $c): string
    {
        $tcpdf = self::tcpdfPath();
        if ($tcpdf === '') {
            throw new RuntimeException('TCPDF introuvable. Le PDF n’a pas pu être généré.');
        }
        require_once $tcpdf;
        if (!class_exists('TCPDF', false) || !class_exists('PfTombolaPresencePdf', false)) {
            throw new RuntimeException('TCPDF introuvable. Le PDF n’a pas pu être généré.');
        }
        $pdf = new PfTombolaPresencePdf('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->logo = self::emblemPath();
        $pdf->checkUrl = 'https://paisiblefly.com/checking.php?code=' . rawurlencode($c['code']);
        $pdf->SetCreator('Paisible Fly – Agency');
        $pdf->SetAuthor('Paisible Fly – Agency');
        $pdf->SetTitle('Tombola Visa ' . $c['code']);
        $pdf->setPrintHeader(true);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(14, 46, 14);
        $pdf->SetHeaderMargin(0);
        $pdf->SetFooterMargin(8);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->SetFont('dejavusans', '', 10.5);
        $pdf->writeHTML(self::pdfHtml($c), true, false, true, false, '');
        $bin = $pdf->Output('', 'S');
        if (!is_string($bin) || $bin === '') {
            throw new RuntimeException('Le PDF n’a pas pu être généré.');
        }
        return $bin;
    }

    /** @param array{code:string,name_upper:string,country:string,flag:string,date:string,year:string,when:string,fee:string,fee_note:string,kind?:string,children?:bool} $c */
    private static function pdfHtml(array $c): string
    {
        $name = htmlspecialchars($c['name_upper'], ENT_QUOTES, 'UTF-8');
        $code = htmlspecialchars($c['code'], ENT_QUOTES, 'UTF-8');
        $country = htmlspecialchars($c['country'], ENT_QUOTES, 'UTF-8');
        $date = htmlspecialchars($c['date'], ENT_QUOTES, 'UTF-8');
        $year = htmlspecialchars($c['year'], ENT_QUOTES, 'UTF-8');
        $flag = self::flagImg($c['flag']);
        $feeLine = $c['fee'] !== '' ? htmlspecialchars($c['fee'], ENT_QUOTES, 'UTF-8') : '';
        if ($c['fee_note'] !== '') {
            $note = htmlspecialchars($c['fee_note'], ENT_QUOTES, 'UTF-8');
            $feeLine = $feeLine !== '' ? $feeLine . ' (' . $note . ')' : $note;
        }
        if ($feeLine === '') {
            $feeLine = 'Montant communiqué par l’agence';
        }
        $suisse = self::fold($c['country']) === 'suisse';
        $japon = self::fold($c['country']) === 'japon';
        $compact = $suisse || $japon;
        $withChildren = !empty($c['children']);
        if ($japon) {
            $docs = self::japonDocs();
        } elseif ($suisse) {
            $docs = self::suisseDocs();
        } else {
            $docs = array(
                'Passeport en cours de validité (6 mois minimum)',
                'Bulletin de paie des 3 derniers mois',
                'Lettre de congé signée par l’employeur',
                'Contrat de travail et attestation de service si nécessaire',
                'Relevé bancaire des 3 ou 6 derniers mois',
            );
        }
        $docSize = $compact ? '6.7pt' : '10.5pt';
        $docLead = $compact ? '1.12' : '1.45';
        $docPad = $compact ? '0px' : '3px';
        $docHtml = '';
        foreach ($docs as $doc) {
            $docHtml .= '<tr><td width="12" valign="top" style="color:#0b3d6e;font-size:' . $docSize . ';font-weight:bold;">•</td>'
                . '<td style="font-size:' . $docSize . ';color:#1e293b;line-height:' . $docLead . ';padding-bottom:' . $docPad . ';">'
                . htmlspecialchars($doc, ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }
        $minorHtml = '';
        if ($withChildren) {
            $childDocs = $suisse ? self::suisseMinorDocs() : self::childDocs();
            $minorHtml = '<p style="font-family:dejavusans,sans-serif;font-size:' . ($compact ? '7.6pt' : '11pt') . ';font-weight:bold;color:#0b3d6e;margin:2px 0 1px;">Documents des enfants</p>'
                . '<table cellpadding="0" cellspacing="0" border="0" width="100%">';
            foreach ($childDocs as $doc) {
                $minorHtml .= '<tr><td width="12" valign="top" style="color:#0b3d6e;font-size:' . $docSize . ';font-weight:bold;">•</td>'
                    . '<td style="font-size:' . $docSize . ';color:#1e293b;line-height:' . $docLead . ';padding-bottom:' . $docPad . ';">'
                    . htmlspecialchars($doc, ENT_QUOTES, 'UTF-8') . '</td></tr>';
            }
            $minorHtml .= '</table>';
        }
        if ($suisse) {
            $minorHtml .= '<p style="font-family:dejavusans,sans-serif;font-size:7.3pt;color:#1e293b;line-height:1.22;margin:2px 0 1px;">'
                . 'La personne qui n’a pas ces documents, à l’exclusion du relevé bancaire, doit payer <strong>150 $</strong> pour ses documents.'
                . '</p>';
        }
        $h = 'font-family:dejavusans,sans-serif;';
        $titleSize = $compact ? '12pt' : '15pt';
        $bodySize = $compact ? '7.4pt' : '10.5pt';
        $nameSize = $compact ? '10.5pt' : '16pt';
        $headSize = $compact ? '8.2pt' : '11pt';
        $feeSize = $compact ? '7.4pt' : '10.5pt';
        $boxPad = $compact ? '3' : '8';
        return '<table cellpadding="0" cellspacing="0" border="0" width="100%"><tr>'
            . '<td width="50%" style="' . $h . 'font-size:' . ($compact ? '10pt' : '12pt') . ';font-weight:bold;color:#0b3d6e;">Jeu Concours</td>'
            . '<td width="50%" align="right" style="' . $h . 'font-size:' . ($compact ? '10pt' : '12pt') . ';font-weight:bold;color:#0b3d6e;">2ème Édition</td>'
            . '</tr></table>'
            . '<p style="' . $h . 'text-align:center;font-size:' . $titleSize . ';font-weight:bold;color:#0b3d6e;letter-spacing:1.2px;margin:' . ($compact ? '2px 0 1px' : '8px 0 4px') . ';">T O M B O L A &nbsp;-&nbsp; V I S A</p>'
            . '<p style="' . $h . 'font-size:' . $bodySize . ';color:#1e293b;line-height:' . ($compact ? '1.22' : '1.5') . ';text-align:justify;margin:' . ($compact ? '2px 0' : '8px 0') . ';">'
            . 'Cher candidat<br><span style="font-size:' . $nameSize . ';font-weight:bold;color:#0b3d6e;">' . $name . '</span>, '
            . 'ce document est un document officiel de l’agence <strong>Paisible Fly</strong> qui prouve votre admissibilité au jeu concours, enregistré sous le numéro <strong>' . $code . '</strong> depuis le <strong>' . $date . '</strong> <strong>' . $year . '</strong>. '
            . 'À cet effet, nous vous communiquons les détails concernant le pays sélectionné.'
            . '</p>'
            . '<table cellpadding="' . $boxPad . '" cellspacing="0" border="0" width="100%" style="background-color:#f8fafc;border:1px solid #dbe4f0;">'
            . '<tr><td width="56" valign="middle">' . $flag . '</td>'
            . '<td valign="middle" style="' . $h . 'font-size:' . $bodySize . ';color:#1e293b;">'
            . '<strong style="color:#0b3d6e;">Pays attribué :</strong> <strong>' . $country . '</strong><br>'
            . '<strong style="color:#0b3d6e;">Code enregistré :</strong> <strong>' . $code . '</strong>'
            . '</td></tr></table>'
            . '<p style="' . $h . 'font-size:' . $headSize . ';font-weight:bold;color:#0b3d6e;margin:' . ($compact ? '3px 0 1px' : '8px 0 2px') . ';">Documents' . ($japon ? ' de base (à fournir par le demandeur)' : ($suisse ? ' de base (tous les demandeurs)' : '')) . '</p>'
            . '<table cellpadding="0" cellspacing="0" border="0" width="100%">' . $docHtml . '</table>'
            . $minorHtml
            . '<p style="' . $h . 'font-size:' . $headSize . ';font-weight:bold;color:#0b3d6e;margin:' . ($compact ? '2px 0 1px' : '6px 0 2px') . ';">Frais demandés</p>'
            . ($japon
                ? '<p style="' . $h . 'font-size:' . $feeSize . ';color:#1e293b;line-height:1.22;margin:0 0 1px;"><strong>Frais d’ouverture de dossier :</strong> <strong>100 $</strong></p>'
                    . '<p style="' . $h . 'font-size:' . $feeSize . ';color:#1e293b;line-height:1.22;margin:0 0 1px;"><strong>Frais de Visa :</strong> <strong>120 $</strong></p>'
                    . '<p style="' . $h . 'font-size:' . $feeSize . ';color:#1e293b;line-height:1.22;margin:0;"><strong>Assurance voyage :</strong> <strong>80 $</strong></p>'
                : '<p style="' . $h . 'font-size:' . $feeSize . ';color:#1e293b;line-height:' . ($compact ? '1.22' : '1.5') . ';margin:0 0 1px;"><strong>Frais d’ouverture de dossier :</strong> <strong>100 $</strong>, exigibles à l’agence avant de débuter vos démarches (obligatoire).</p>'
                    . '<p style="' . $h . 'font-size:' . $feeSize . ';color:#1e293b;line-height:' . ($compact ? '1.22' : '1.5') . ';margin:0;"><strong>Frais de visa :</strong> <strong>' . $feeLine . '</strong></p>')
            . '<p style="' . $h . 'font-size:' . $headSize . ';font-weight:bold;color:#9a3412;margin:' . ($compact ? '2px 0 1px' : '6px 0 2px') . ';">Date limite</p>'
            . '<table cellpadding="' . ($compact ? '3' : '8') . '" cellspacing="0" border="0" width="100%" style="background-color:#fff7ed;border:1px solid #fdba74;">'
            . '<tr><td style="' . $h . 'font-size:' . $feeSize . ';color:#7c2d12;line-height:' . ($compact ? '1.22' : '1.5') . ';">'
            . 'La date limite pour repasser à l’agence afin de commencer vos démarches est fixée à <strong>14 jours</strong>. Vous devez donc vous présenter au bureau avant l’expiration de ce délai de 14 jours. Si vous ne vous présentez pas dans ce délai, votre sélection sera <strong>complètement annulée</strong> et, pour recommencer, vous devrez participer à nouveau au jeu.'
            . '</td></tr></table>';
    }

    /** @return list<string> */
    private static function japonDocs(): array
    {
        return array(
            'Passeport valide + copie de la page d’identité.',
            'Photo d’identité : format passeport (45 mm × 35 mm ou 2 in × 1,4 in), récente (moins de 6 mois), à ne pas agrafer.',
            'Formulaire de demande de visa (Visa application form) dûment rempli.',
            'Pièce d’identité / état civil : copie de la carte d’identité (carte d’électeur, permis de conduire, carte de service, etc.) ou fiche d’individualité de l’état civil.',
            'Certificat de bonne conduite, vie et mœurs et de civisme (établi dans la commune de résidence).',
            'Attestation de composition familiale (établie dans la commune de résidence).',
            'Réservation de billet d’avion aller-retour (itinéraire ; ne pas acheter le billet avant décision).',
            'Hébergement : réservation d’hôtel couvrant tout le séjour ou note attestant le lieu d’hébergement.',
            'Programme de séjour détaillé (Itinerary in Japan) : activités quotidiennes et dates concordant avec le vol et l’hébergement, avec les justificatifs ayant servi à l’établir.',
            'Situation financière : relevé bancaire couvrant les 3 derniers mois, y compris les dates restantes du mois en cours.',
            'Salarié : 3 dernières fiches de paie + attestation de service originale et lettre de congé.',
            'Commerçant / indépendant : dernière preuve de paiement des IPR + originaux de l’Identification Nationale et du RCCM (copies si vous souhaitez récupérer les originaux).',
            'Carte jaune.',
            'Casier judiciaire.',
        );
    }

    /** @return list<string> */
    private static function childDocs(): array
    {
        return array(
            'Passeport valide de chaque enfant + copie de la page d’identité.',
            'Photo d’identité de chaque enfant, format passeport, récente, à ne pas agrafer.',
            'Acte de naissance de chaque enfant.',
            'Autorisation parentale signée par les parents, avec copies de leurs pièces d’identité.',
            'Carte jaune de chaque enfant.',
        );
    }

    /** @return list<string> */
    private static function suisseDocs(): array
    {
        return array(
            'Formulaire de demande de visa Schengen : rempli en ligne, c’est l’agence qui va le faire avec vous.',
            'Formulaire « Données familiales » : formulaire complémentaire demandé par l’Ambassade à Kinshasa, vous allez le remplir à l’ambassade.',
            'Passeport biométrique : signé, valable encore au moins 3 mois après la date prévue de sortie de l’espace Schengen, avec au moins 2 pages vierges, accompagné de photocopies (pages d’identité, visas antérieurs, etc.).',
            'Photo d’identité : récente, format passeport sur fond neutre (à joindre selon les consignes, sans agrafer).',
            'Réservation de billet d’avion aller-retour : c’est l’agence qui va le faire, pas le client.',
            'Assurance maladie de voyage Schengen : couverture minimale de 30 000 €, valable pour l’ensemble de l’espace Schengen (Suisse incluse) sur toute la durée du séjour, généralement avec une marge supplémentaire selon les directives consulaires.',
            'Titre de séjour / statut en RDC : pour les ressortissants étrangers résidant en RDC (ou en République du Congo selon le cas).',
            'État civil : selon la situation (par ex. acte/certificat de mariage pour les personnes mariées).',
            'Relevé bancaire : à fournir par le demandeur.',
        );
    }

    /** @return list<string> */
    private static function suisseMinorDocs(): array
    {
        return array(
            'Copie intégrale de l’acte de naissance.',
            'Autorisation de sortie signée par les parents (avec copies de leurs pièces d’identité / passeports et signatures sur le formulaire selon les règles de l’Ambassade).',
            'Justificatifs financiers, professionnels et scolaires des parents.',
        );
    }

    private static function flagImg(string $iso): string
    {
        $path = self::flagPath($iso);
        $bin = ($path !== '' && is_file($path)) ? (string) @file_get_contents($path) : '';
        if ($bin === '' || strncmp($bin, "\x89PNG", 4) !== 0) {
            $label = htmlspecialchars(strtoupper($iso), ENT_QUOTES, 'UTF-8');
            return '<table cellpadding="4" cellspacing="0"><tr><td style="background-color:#0b3d6e;color:#ffffff;font-size:8pt;font-weight:bold;">' . ($label !== '' ? $label : 'PAYS') . '</td></tr></table>';
        }
        // Data URI: TCPDF rewrite les chemins absolus dès que DOCUMENT_ROOT est défini, et le drapeau disparaît.
        $src = 'data:image/png;base64,' . base64_encode($bin);
        return '<img src="' . $src . '" width="46" height="30" alt="">';
    }

    private static function flagPath(string $iso): string
    {
        $iso = strtolower(preg_replace('/[^a-z]/', '', $iso) ?? '');
        if (strlen($iso) !== 2) {
            return '';
        }
        $bundled = __DIR__ . '/tombola-flags/' . $iso . '.png';
        if (is_file($bundled) && filesize($bundled) > 80) {
            return $bundled;
        }
        $dir = dirname(__DIR__) . '/generated/tombola/flags';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return '';
        }
        $path = $dir . '/' . $iso . '.png';
        if (is_file($path) && filesize($path) > 80) {
            return $path;
        }
        $ctx = stream_context_create(array(
            'http' => array(
                'timeout' => 6,
                'header' => "User-Agent: PaisibleFly/1.0\r\nAccept: image/png\r\n",
            ),
            'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
        ));
        $bin = @file_get_contents('https://flagcdn.com/w80/' . $iso . '.png', false, $ctx);
        if (!is_string($bin) || strlen($bin) < 80 || strncmp($bin, "\x89PNG", 4) !== 0) {
            return '';
        }
        if (@file_put_contents($path, $bin, LOCK_EX) === false) {
            return '';
        }
        return $path;
    }

    private static function emblemPath(): string
    {
        $src = dirname(__DIR__) . '/logo.jpg';
        if (!is_file($src)) {
            return self::logoPath();
        }
        $dir = self::storeDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return $src;
        }
        $out = $dir . '/logo-mark.jpg';
        if (is_file($out) && filesize($out) > 800 && filemtime($out) >= filemtime($src)) {
            return $out;
        }
        if (!function_exists('imagecreatefromjpeg') || !function_exists('imagejpeg')) {
            return $src;
        }
        $im = @imagecreatefromjpeg($src);
        if (!$im) {
            return $src;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $cropY = (int) round($h * 0.02);
        $cropH = (int) round($h * 0.70);
        $dst = imagecreatetruecolor($w, $cropH);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $w, $cropH, $white);
        imagecopy($dst, $im, 0, 0, 0, $cropY, $w, $cropH);
        imagejpeg($dst, $out, 90);
        imagedestroy($im);
        imagedestroy($dst);
        return is_file($out) ? $out : $src;
    }

    private static function logoPath(): string
    {
        foreach (array('logo.jpg', 'logo-blanc.png', 'assets/images/logo.jpg') as $name) {
            $path = dirname(__DIR__) . '/' . $name;
            if (is_file($path)) {
                return $path;
            }
        }
        return '';
    }

    private static function tcpdfPath(): string
    {
        $root = dirname(__DIR__);
        foreach (array(
            $root . '/vendor/tecnickcom/tcpdf/tcpdf.php',
            $root . '/includes/vendor/tecnickcom/tcpdf/tcpdf.php',
            $root . '/formulaire-bourse/vendor/tecnickcom/tcpdf/tcpdf.php',
        ) as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return '';
    }

    private static function storeDir(): string
    {
        return dirname(__DIR__) . '/generated/tombola/presence';
    }
}

$pfTvPresenceTcpdf = '';
foreach (array(
    dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf.php',
    dirname(__DIR__) . '/includes/vendor/tecnickcom/tcpdf/tcpdf.php',
    dirname(__DIR__) . '/formulaire-bourse/vendor/tecnickcom/tcpdf/tcpdf.php',
) as $pfTvPresenceTcpdfCand) {
    if (is_file($pfTvPresenceTcpdfCand)) {
        $pfTvPresenceTcpdf = $pfTvPresenceTcpdfCand;
        break;
    }
}
if ($pfTvPresenceTcpdf !== '') {
    require_once $pfTvPresenceTcpdf;
}
if (class_exists('TCPDF', false)) {
class PfTombolaPresencePdf extends TCPDF
{
    public string $logo = '';
    public string $checkUrl = '';

    public function Header(): void
    {
        $this->tcpdflink = false;
        $this->SetTextColor(26, 26, 26);
        $this->SetFont('dejavusans', 'B', 16);
        $this->SetXY(12, 6);
        $markW = $this->GetStringWidth('PAISIBLE');
        $this->Cell($markW, 7, 'PAISIBLE', 0, 0, 'L');
        $this->SetTextColor(239, 107, 107);
        $this->Cell($this->GetStringWidth('FLY') + 1, 7, 'FLY', 0, 1, 'L');
        $this->SetTextColor(120, 120, 120);
        $this->SetFont('dejavusans', '', 8);
        $this->SetX(12);
        $this->Cell(90, 4.2, 'A g e n c e   d e   v o y a g e', 0, 1, 'L');
        $this->SetTextColor(35, 35, 35);
        $this->SetFont('dejavusans', '', 7.2);
        $lines = array(
            '110, Av. Lokolela, Q/ Pende Commune de Kinshasa',
            'Fax : +243 84 444 4486',
            'RCCM : CD/KNG/RCCM/26-A-05706',
            'N° Impôt : D232443X',
            'Identification Nationale : 01-G4201-N13517R',
        );
        foreach ($lines as $line) {
            $this->SetX(12);
            $this->Cell(120, 3.5, $line, 0, 1, 'L');
        }
        $this->SetDrawColor(239, 107, 107);
        $this->SetLineWidth(0.4);
        $this->Line(12, 42, 198, 42);
        if ($this->logo !== '' && is_file($this->logo)) {
            $this->Image($this->logo, 158, 5, 38, 34, '', '', '', false, 300, '', false, false, 0, 'CM');
        }
    }

    public function Footer(): void
    {
        $this->tcpdflink = false;
        $size = 22.0;
        $x = 210 - 12 - $size;
        $y = 297 - 7 - $size;
        $this->SetDrawColor(226, 232, 240);
        $this->SetLineWidth(0.3);
        $this->Line(12, $y - 2, 198, $y - 2);
        $this->SetFont('dejavusans', '', 7.5);
        $this->SetTextColor(71, 85, 105);
        $this->SetXY(12, $y + 4);
        $this->MultiCell(148, 4, "Scannez le code pour ouvrir la vérification du dossier.\nLe chrono de 14 jours s’affiche sur la page.", 0, 'L');
        if ($this->checkUrl !== '') {
            $this->write2DBarcode($this->checkUrl, 'QRCODE,M', $x, $y, $size, $size, array(
                'border' => false,
                'padding' => 0,
                'fgcolor' => array(17, 24, 39),
                'bgcolor' => array(255, 255, 255),
            ), 'N');
        }
    }
}
}
