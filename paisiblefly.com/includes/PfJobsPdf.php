<?php
/**
 * PDF candidature Agent de Terrain — 1 page, photo, QR checking.
 */
class PfJobsPdf
{
    public static function build(array $rows, string $code, string $checkUrl, string $subtitle = 'Formulaire de recrutement : Agent de Terrain', string $photoPath = ''): string
    {
        $logo = self::jpegFile(__DIR__ . '/../logo.jpg');
        if ($logo === null) {
            $logo = self::jpegFile('https://paisiblefly.com/logo.jpg');
        }
        $photo = $photoPath !== '' ? self::jpegFile($photoPath, 220, 280) : null;
        $qrImg = $checkUrl !== '' ? self::qrReliable($checkUrl) : null;
        $matrix = [];
        $ops = self::page($rows, $code, $checkUrl, $matrix, $logo, $photo, $subtitle, $qrImg);
        return self::render($ops, $logo, $photo, $qrImg);
    }

    /**
     * Lettre de sélection (24 h) — PDF annexé au mail, phrases variées, QR rendez-vous.
     */
    public static function buildSelectionLetter(string $nom, string $code, int $variant = 0, string $rdvUrl = 'https://paisiblefly.com/rendez-vous', string $photoPath = ''): string
    {
        $logo = self::jpegFile(__DIR__ . '/../logo.jpg');
        if ($logo === null) {
            $logo = self::jpegFile('https://paisiblefly.com/logo.jpg');
        }
        $photo = $photoPath !== '' ? self::jpegFile($photoPath, 220, 280) : null;
        $qrImg = $rdvUrl !== '' ? self::qrReliable($rdvUrl) : null;
        $matrix = array();
        if ($qrImg === null && $rdvUrl !== '') {
            try {
                $qrFile = __DIR__ . '/PfQr.php';
                if (is_file($qrFile)) {
                    require_once $qrFile;
                    if (class_exists('PfQr', false)) {
                        $matrix = PfQr::matrix($rdvUrl);
                    }
                }
            } catch (Throwable $e) {
                $matrix = array();
            }
        }
        $ops = self::selectionPage($nom, $code, $variant, $rdvUrl, $logo, $qrImg, $matrix, $photo);
        return self::render($ops, $logo, $photo, $qrImg);
    }

    /** Lettre d’approbation jointe au mail de décision finale. */
    public static function buildApprovalLetter(string $nom, string $code, string $role, bool $femme, int $variant, string $photoPath = '', string $checkCode = ''): string
    {
        $logo = self::jpegFile(__DIR__ . '/../logo.jpg');
        if ($logo === null) {
            $logo = self::jpegFile('https://paisiblefly.com/logo.jpg');
        }
        $photo = $photoPath !== '' ? self::jpegFile($photoPath, 520, 680) : null;
        $oe = strtoupper(trim($checkCode));
        if (!preg_match('/^OE-\d{3}-\d{3}$/', $oe)) {
            $oe = preg_match('/^OE-\d{3}-\d{3}$/', strtoupper($code)) ? strtoupper($code) : '';
        }
        $checkUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode($oe !== '' ? $oe : strtoupper($code));
        $qrImg = self::qrReliable($checkUrl);
        $matrix = array();
        if ($qrImg === null) {
            try {
                $qrFile = __DIR__ . '/PfQr.php';
                if (is_file($qrFile)) {
                    require_once $qrFile;
                    if (class_exists('PfQr', false)) {
                        $matrix = PfQr::matrix($checkUrl);
                    }
                }
            } catch (Throwable $e) {
                $matrix = array();
            }
        }
        $ops = self::approvalPage($nom, $code, $role, $femme, $variant, $logo, $photo, $qrImg, $matrix, $checkUrl);
        return self::render($ops, $logo, $photo, $qrImg);
    }

    /** Lettre de non-retenue jointe au mail de rejet. Le QR ouvre checking.php. */
    public static function buildRefusalLetter(string $nom, string $code, string $role, bool $femme, int $variant, string $photoPath = '', string $checkCode = ''): string
    {
        $logo = self::jpegFile(__DIR__ . '/../logo.jpg');
        if ($logo === null) {
            $logo = self::jpegFile('https://paisiblefly.com/logo.jpg');
        }
        $photo = $photoPath !== '' ? self::jpegFile($photoPath, 520, 680) : null;
        $oe = strtoupper(trim($checkCode));
        if (!preg_match('/^OE-\d{3}-\d{3}$/', $oe)) {
            $oe = preg_match('/^OE-\d{3}-\d{3}$/', strtoupper($code)) ? strtoupper($code) : '';
        }
        $checkUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode($oe !== '' ? $oe : strtoupper($code));
        $qrImg = self::qrReliable($checkUrl);
        $matrix = array();
        if ($qrImg === null) {
            try {
                $qrFile = __DIR__ . '/PfQr.php';
                if (is_file($qrFile)) {
                    require_once $qrFile;
                    if (class_exists('PfQr', false)) {
                        $matrix = PfQr::matrix($checkUrl);
                    }
                }
            } catch (Throwable $e) {
                $matrix = array();
            }
        }
        $ops = self::refusalPage($nom, $code, $role, $femme, $variant, $logo, $photo, $qrImg, $matrix, $checkUrl);
        return self::render($ops, $logo, $photo, $qrImg);
    }

    /**
     * @param list<array{0:string,1:string}> $rows
     * @param list<list<int>> $matrix
     * @param array{data:string,w:int,h:int}|null $logo
     * @param array{data:string,w:int,h:int}|null $photo
     */
    private static function page(array $rows, string $code, string $checkUrl, array $matrix, ?array $logo, ?array $photo, string $subtitle, ?array $qrImg = null): string
    {
        $pageW = 595.0;
        $pageH = 842.0;
        $map = [];
        foreach ($rows as $row) {
            $map[trim((string) $row[0])] = trim((string) $row[1]);
        }
        $offre = $map['Code de l’offre'] ?? $map["Code de l'offre"] ?? '';
        $ops = '';

        $ops .= "0.043 0.239 0.431 rg\n0 " . self::n($pageH - 78) . " {$pageW} 78 re f\n";
        $ops .= "0.757 0.071 0.122 rg\n0 " . self::n($pageH - 82) . " {$pageW} 4 re f\n";
        if ($logo) {
            $ls = 44.0;
            $lx = 18.0;
            $ly = $pageH - 64.0;
            $cx = $lx + $ls / 2;
            $cy = $ly + $ls / 2;
            $ops .= "1 1 1 rg\n" . self::circlePath($cx, $cy, $ls / 2) . "f\n";
            $ops .= "q\n" . self::circlePath($cx, $cy, $ls / 2) . "W n\n";
            $ops .= self::n($ls) . ' 0 0 ' . self::n($ls) . ' ' . self::n($lx) . ' ' . self::n($ly) . " cm /Im1 Do\nQ\n";
            $ops .= "1 1 1 RG\n1.15 w\n" . self::circlePath($cx, $cy, $ls / 2) . "S\n";
        }
        $ops .= "1 1 1 rg\nBT /F2 16 Tf 1 0 0 1 76 " . self::n($pageH - 38) . " Tm (PAISIBLE FLY - AGENCY) Tj ET\n";
        $ops .= "0.78 0.88 0.96 rg\nBT /F1 9 Tf 1 0 0 1 76 " . self::n($pageH - 54) . " Tm (" . self::esc(self::latin($subtitle)) . ") Tj ET\n";
        $ops .= "0.78 0.88 0.96 rg\nBT /F1 8 Tf 1 0 0 1 76 " . self::n($pageH - 68) . " Tm (Document officiel  ·  1 page) Tj ET\n";

        $photoX = 468;
        $photoY = 598;
        $photoW = 96;
        $photoH = 118;
        $ops .= "0.93 0.95 0.97 rg\n" . self::n($photoX - 3) . ' ' . self::n($photoY - 3) . ' ' . self::n($photoW + 6) . ' ' . self::n($photoH + 6) . " re f\n";
        $ops .= "0.043 0.239 0.431 RG\n1.2 w\n" . self::n($photoX - 3) . ' ' . self::n($photoY - 3) . ' ' . self::n($photoW + 6) . ' ' . self::n($photoH + 6) . " re S\n";
        if ($photo) {
            $ops .= self::fitImage('/Im2', $photo['w'], $photo['h'], $photoX, $photoY, $photoW, $photoH);
        } else {
            $ops .= "0.65 0.72 0.80 rg\nBT /F1 8 Tf 1 0 0 1 " . self::n($photoX + 28) . ' ' . self::n($photoY + 54) . " Tm (PHOTO) Tj ET\n";
        }

        $tombola = stripos($subtitle, 'tombola') !== false;
        $bureau = stripos($subtitle, 'bureau') !== false;
        $passed = strtoupper($code);
        $agentCode = strtoupper(trim((string) ($map['Code agent'] ?? '')));
        $agentRx = $bureau ? '/^AB-\d{3}-\d{3}$/' : '/^AT-\d{3}-\d{3}$/';
        if (!$tombola && !preg_match($agentRx, $agentCode) && preg_match($agentRx, $passed)) {
            $agentCode = $passed;
        }
        if ($tombola) {
            $titleLines = self::wrap(self::latin("RECEPISSE D'INSCRIPTION - JEU CONCOURS TOMBOLA VISA 2eme Ed. 2027"), 72);
            $ty = 726.0;
            $ops .= "0.043 0.239 0.431 rg\n";
            foreach (array_slice($titleLines, 0, 2) as $line) {
                $ops .= 'BT /F2 9 Tf 1 0 0 1 22 ' . self::n($ty) . ' Tm (' . self::esc($line) . ") Tj ET\n";
                $ty -= 13;
            }
        }
        $chipY = $tombola ? 668.0 : 688.0;
        if ($tombola) {
            $ops .= self::chip(22, $chipY, 150, 28, 'EDITION', '2027');
            $ops .= self::chip(180, $chipY, 250, 28, 'DOSSIER', $passed !== '' ? $passed : '—');
        } else {
            $ops .= self::chip(22, $chipY, 210, 28, 'CODE OFFRE', $offre !== '' ? $offre : '—');
            $ops .= self::chip(240, $chipY, 210, 28, 'CODE AGENT', $agentCode !== '' ? $agentCode : '—');
        }

        $left = 22.0;
        $colW = 424.0;
        $y = $tombola ? 640.0 : 668.0;
        $ops .= self::section($left, $y, $colW, $tombola ? 'CANDIDAT' : 'IDENTITE');
        $y -= 18;

        if ($tombola) {
            $pairs = [];
            foreach ($rows as $row) {
                $k = trim((string) ($row[0] ?? ''));
                if ($k === '' || stripos($k, 'Code') === 0) {
                    continue;
                }
                $pairs[] = [$k, (string) ($row[1] ?? '')];
            }
            if (count($pairs) > 16) {
                $pairs = array_slice($pairs, 0, 16);
            }
        } elseif ($bureau) {
            $pairs = [
                ['Date', $map['Date'] ?? ''],
                ['Poste', $map['Poste'] ?? ''],
                ['Genre', $map['Genre'] ?? ''],
                ['Nom complet', $map['Nom complet'] ?? ''],
                ['Datte de naissance', $map['Datte de naissance'] ?? ''],
                ['Age', $map['Âge'] ?? $map['Age'] ?? ''],
                ['Telephone', $map['Téléphone'] ?? $map['Telephone'] ?? ''],
                ['WhatsApp', $map['WhatsApp'] ?? ''],
                ['E-mail', $map['E-mail'] ?? ''],
                ['Adresse', $map['Adresse actuelle'] ?? ''],
                ['Niveau d\'etudes', $map['Niveau d’études'] ?? $map["Niveau d'études"] ?? ''],
                ['Secteur', $map['Secteur d’activité'] ?? $map["Secteur d'activité"] ?? ''],
                ['Commune', $map['Commune'] ?? ''],
            ];
        } else {
            $pairs = [
                ['Date', $map['Date'] ?? ''],
                ['Genre', $map['Genre'] ?? ''],
                ['Nom complet', $map['Nom complet'] ?? ''],
                ['Age', $map['Âge'] ?? $map['Age'] ?? ''],
                ['Telephone', $map['Téléphone'] ?? $map['Telephone'] ?? ''],
                ['WhatsApp', $map['WhatsApp'] ?? ''],
                ['E-mail', $map['E-mail'] ?? ''],
                ['Adresse', $map['Adresse actuelle'] ?? ''],
                ['Niveau d\'etudes', $map['Niveau d’études'] ?? $map["Niveau d'études"] ?? ''],
                ['Secteur', $map['Secteur d’activité'] ?? $map["Secteur d'activité"] ?? ''],
                ['Commune', $map['Commune'] ?? ''],
            ];
        }
        foreach ($pairs as $pair) {
            $ops .= self::kv($left, $y, $colW, $pair[0], $pair[1]);
            $y -= $tombola ? 18 : ($bureau ? 20 : 22);
        }

        if (!$tombola) {
        $y -= 6;
        $ops .= self::section($left, $y, $colW, 'CAPACITES');
        $y -= 18;
        if ($bureau) {
            $caps = [
                ['Etes-vous comptable de travaille sous pression ?', $map['Etes-vous comptable de travaille sous pression ?'] ?? ''],
                ['Etes-vous en mesure de respecter les heures de service ?', $map['Etes-vous en mesure de respecter les heures de service ?'] ?? ''],
                ['Vous etes capable de faire de live ou marketing pour les offres de l’agence ?', $map['Vous êtes capable de faire de live ou marketing pour les offres de l’agence ?'] ?? ''],
                ['Vous etes digne de confiance ?', $map['Vous êtes digne de confiance ?'] ?? ''],
            ];
        } else {
            $caps = [
                ['Agent de terrain', $map['Capable de travailler comme agent de terrain'] ?? ''],
                ['Marketing ambulant', $map['Expérience marketing ambulant / relationnel'] ?? ''],
                ['Experience similaire', $map['A déjà travaillé dans ces activités'] ?? ''],
                ['Travail sous pression', $map['Travail sous pression / promotion des offres'] ?? ''],
                ['Disponibilite', $map['Disponible toute la journée / heures de service'] ?? ''],
            ];
        }
        foreach ($caps as $cap) {
            if ($bureau) {
                $ops .= self::kvQuestion($left, $y, $colW, $cap[0], $cap[1] !== '' ? $cap[1] : '—');
                $y -= 28;
            } else {
                $ops .= self::kv($left, $y, $colW, $cap[0], $cap[1] !== '' ? $cap[1] : '—');
                $y -= 20;
            }
        }

        $y -= 6;
        $ops .= self::section($left, $y, $colW, 'LETTRE DE MOTIVATION');
        $y -= 16;
        $mot = self::latin((string) ($map['Lettre de motivation'] ?? ''));
        $mlines = self::wrap($mot, 78);
        if (count($mlines) > 6) {
            $mlines = array_slice($mlines, 0, 6);
            $mlines[5] = rtrim($mlines[5], '.') . '...';
        }
        $boxH = max(52, count($mlines) * 12 + 14);
        $ops .= "0.97 0.98 0.99 rg\n" . self::n($left) . ' ' . self::n($y - $boxH) . ' ' . self::n($colW) . ' ' . self::n($boxH) . " re f\n";
        $ops .= "0.85 0.89 0.93 RG\n0.6 w\n" . self::n($left) . ' ' . self::n($y - $boxH) . ' ' . self::n($colW) . ' ' . self::n($boxH) . " re S\n";
        $ly = $y - 14;
        $ops .= "0.06 0.09 0.16 rg\n";
        foreach ($mlines as $line) {
            $ops .= 'BT /F1 9 Tf 1 0 0 1 ' . self::n($left + 8) . ' ' . self::n($ly) . ' Tm (' . self::esc($line) . ") Tj ET\n";
            $ly -= 12;
        }
        }

        if ($tombola) {
            $ops .= "0.35 0.45 0.55 rg\nBT /F1 7 Tf 1 0 0 1 22 64 Tm (Paisible Fly - Agency  ·  document officiel du jeu concours.) Tj ET\n";
            $ops .= "BT /F1 7 Tf 1 0 0 1 22 52 Tm (Genere le " . self::esc(date('d/m/Y H:i')) . ". Ce recepisse ne constitue pas un visa.) Tj ET\n";
        }

        $qrSize = 118.0;
        $qrX = 448.0;
        $qrY = 50.0;
        if ($qrImg) {
            $ops .= "1 1 1 rg\n" . self::n($qrX - 4) . ' ' . self::n($qrY - 4) . ' ' . self::n($qrSize + 8) . ' ' . self::n($qrSize + 8) . " re f\n";
            $ops .= self::fitImage('/Im3', $qrImg['w'], $qrImg['h'], $qrX, $qrY, $qrSize, $qrSize);
        } elseif ($matrix) {
            $ops .= self::qr($matrix, $qrX, $qrY, $qrSize);
        }

        $ops .= "0.043 0.239 0.431 rg\n0 0 {$pageW} 42 re f\n";
        $ops .= "1 1 1 rg\nBT /F1 7 Tf 1 0 0 1 22 26 Tm (110, Av. Lokolela, Immeuble Voici l'homme, 2eme niveau - Kinshasa) Tj ET\n";
        $ops .= "BT /F1 7 Tf 1 0 0 1 22 14 Tm (infos@paisiblefly.com  ·  +243 84 444 4486  ·  paisiblefly.com) Tj ET\n";
        $ops .= $tombola
            ? "BT /F1 7 Tf 1 0 0 1 360 14 Tm (QR : verification du dossier) Tj ET\n"
            : "BT /F1 7 Tf 1 0 0 1 400 14 Tm (QR : suivi checking) Tj ET\n";
        return $ops;
    }

    /**
     * @param array{data:string,w:int,h:int}|null $logo
     * @param array{data:string,w:int,h:int}|null $qrImg
     * @param list<list<int>> $matrix
     * @param array{data:string,w:int,h:int}|null $photo
     */
    private static function selectionPage(string $nom, string $code, int $variant, string $rdvUrl, ?array $logo, ?array $qrImg, array $matrix = array(), ?array $photo = null): string
    {
        $pageW = 595.0;
        $pageH = 842.0;
        $v = abs($variant) % 6;
        $nom = trim($nom) !== '' ? trim($nom) : 'Candidat(e)';
        $code = strtoupper(trim($code));
        $greets = array(
            'Bonjour, ' . $nom . ',',
            'Madame, Monsieur ' . $nom . ',',
            'Cher(e) ' . $nom . ',',
            'Bonjour ' . $nom . ',',
            $nom . ',',
            'À l’attention de ' . $nom . ',',
        );
        $opens = array(
            'Nous avons bien examiné votre candidature et avons la joie de vous informer que votre dossier n° ' . $code . ' pour le poste d’Agent de terrain a été sélectionné.',
            'Après étude attentive de votre dossier, nous avons le plaisir de vous confirmer que la candidature n° ' . $code . ' (poste : Agent de terrain) a été retenue.',
            'Votre dossier n° ' . $code . ' a retenu toute notre attention : vous êtes sélectionné(e) pour le poste d’Agent de terrain.',
            'Nous vous annonçons avec satisfaction que votre candidature n° ' . $code . ' au poste d’Agent de terrain a été acceptée à cette étape.',
            'Au terme de l’examen de votre dossier n° ' . $code . ', nous vous confirmons votre sélection pour le poste d’Agent de terrain.',
            'C’est avec un réel plaisir que nous vous indiquons que le dossier n° ' . $code . ' (Agent de terrain) figure parmi les candidatures retenues.',
        );
        $mids = array(
            'Afin de finaliser la procédure, nous vous prions de bien vouloir vous présenter sous 24 heures à nos locaux situés au n° 110, avenue Lokolela, Commune de Kinshasa, muni(e) des pièces suivantes :',
            'Pour clôturer cette étape, merci de vous rendre dans les 24 heures à notre siège (n° 110, avenue Lokolela, Kinshasa) en apportant les documents ci-dessous :',
            'La suite se déroule au bureau. Présentez-vous dans un délai de 24 heures au n° 110, avenue Lokolela, Commune de Kinshasa, avec les pièces suivantes :',
            'Nous vous invitons à passer sous 24 heures à l’adresse n° 110, avenue Lokolela, Kinshasa, muni(e) des justificatifs listés :',
            'Pour valider votre sélection, venez déposer votre dossier papier dans les 24 heures au n° 110, avenue Lokolela, Commune de Kinshasa. Pièces à présenter :',
            'Merci de vous présenter sous 24 heures à nos bureaux (n° 110, avenue Lokolela, Kinshasa) en vous munissant des documents suivants :',
        );
        $bullets = array(
            array('Votre CV dûment signé au stylo', 'Une pièce d’identité en cours de validité (carte d’électeur ou passeport)', 'Votre lettre de motivation'),
            array('Le curriculum vitae, signé à la main au stylo', 'Une pièce d’identité valide (carte d’électeur ou passeport)', 'La lettre de motivation'),
            array('Un CV imprimé et signé au stylo', 'Une carte d’électeur ou un passeport encore valable', 'Votre lettre de motivation originale'),
            array('Votre CV paraphé au stylo', 'Une pièce d’identité valide (électeur ou passeport)', 'La lettre de motivation'),
            array('CV physique, signé au stylo', 'Pièce d’identité en cours de validité (électeur / passeport)', 'Lettre de motivation'),
            array('Le CV signé manuscritement au stylo', 'Une pièce d’identité valide (carte d’électeur ou passeport)', 'Votre lettre de motivation'),
        );
        $qrs = array(
            'Veuillez scanner le code QR pour prendre rendez-vous avant de passer déposer votre dossier.',
            'Scannez ce code QR afin de réserver un créneau avant votre passage au bureau.',
            'Le rendez-vous se prend en scannant le QR code ci-contre, avant le dépôt du dossier.',
            'Merci de scanner le QR code pour fixer le rendez-vous, puis de vous présenter avec vos pièces.',
            'Avant de venir, scannez le QR code pour prendre rendez-vous et déposer ensuite votre dossier.',
            'Utilisez le QR code pour programmer votre visite ; le dépôt se fait uniquement sur rendez-vous.',
        );
        $heads = array(
            'SUITE RÉSERVÉE À VOTRE CANDIDATURE',
            'DÉCISION FAVORABLE — CONVOCATION',
            'CANDIDATURE RETENUE — ÉTAPE SUIVANTE',
            'CONVOCATION AU BUREAU — 24 HEURES',
            'SÉLECTION — DÉPÔT DU DOSSIER',
            'LETTRE DE SÉLECTION — AGENT DE TERRAIN',
        );

        $ops = '';
        $ops .= "0.043 0.239 0.431 rg\n0 " . self::n($pageH - 96) . " {$pageW} 96 re f\n";
        $ops .= "0.757 0.071 0.122 rg\n0 " . self::n($pageH - 100) . " {$pageW} 4 re f\n";
        if ($logo) {
            $ls = 52.0;
            $lx = 22.0;
            $ly = $pageH - 78.0;
            $cx = $lx + $ls / 2;
            $cy = $ly + $ls / 2;
            $ops .= "1 1 1 rg\n" . self::circlePath($cx, $cy, $ls / 2) . "f\n";
            $ops .= "q\n" . self::circlePath($cx, $cy, $ls / 2) . "W n\n";
            $ops .= self::n($ls) . ' 0 0 ' . self::n($ls) . ' ' . self::n($lx) . ' ' . self::n($ly) . " cm /Im1 Do\nQ\n";
            $ops .= "1 1 1 RG\n1.2 w\n" . self::circlePath($cx, $cy, $ls / 2) . "S\n";
        }
        $ops .= "1 1 1 rg\nBT /F2 18 Tf 1 0 0 1 88 " . self::n($pageH - 42) . " Tm (PAISIBLE FLY - AGENCY) Tj ET\n";
        $ops .= "0.82 0.90 0.97 rg\nBT /F1 9 Tf 1 0 0 1 88 " . self::n($pageH - 58) . " Tm (Ressources humaines  ·  Recrutement Agent de terrain) Tj ET\n";
        $ops .= "0.82 0.90 0.97 rg\nBT /F1 8 Tf 1 0 0 1 88 " . self::n($pageH - 74) . " Tm (Document officiel  ·  " . self::esc(self::latin($heads[$v])) . ") Tj ET\n";
        $ops .= "1 1 1 rg\nBT /F2 10 Tf 1 0 0 1 430 " . self::n($pageH - 48) . " Tm (" . self::esc(self::latin($code)) . ") Tj ET\n";
        $ops .= "0.82 0.90 0.97 rg\nBT /F1 8 Tf 1 0 0 1 430 " . self::n($pageH - 64) . " Tm (" . date('d/m/Y') . ") Tj ET\n";

        $photoW = 102.0;
        $photoH = 124.0;
        $photoX = 456.0;
        $photoY = 586.0;
        $ops .= "0.93 0.95 0.97 rg\n" . self::n($photoX - 4) . ' ' . self::n($photoY - 16) . ' ' . self::n($photoW + 8) . ' ' . self::n($photoH + 22) . " re f\n";
        $ops .= "0.043 0.239 0.431 RG\n1.2 w\n" . self::n($photoX - 4) . ' ' . self::n($photoY - 16) . ' ' . self::n($photoW + 8) . ' ' . self::n($photoH + 22) . " re S\n";
        $ops .= "0.043 0.239 0.431 rg\nBT /F1 6 Tf 1 0 0 1 " . self::n($photoX + 18) . ' ' . self::n($photoY - 11) . " Tm (PHOTO DU CANDIDAT) Tj ET\n";
        if ($photo) {
            $ops .= self::fitImage('/Im2', $photo['w'], $photo['h'], $photoX, $photoY, $photoW, $photoH);
        } else {
            $ops .= "0.88 0.91 0.94 rg\n" . self::n($photoX) . ' ' . self::n($photoY) . ' ' . self::n($photoW) . ' ' . self::n($photoH) . " re f\n";
            $ops .= "0.45 0.52 0.60 rg\nBT /F1 8 Tf 1 0 0 1 " . self::n($photoX + 24) . ' ' . self::n($photoY + 58) . " Tm (PHOTO) Tj ET\n";
        }

        $y = 668.0;
        $ops .= "0.043 0.239 0.431 rg\nBT /F4 13 Tf 1 0 0 1 36 " . self::n($y) . " Tm (" . self::esc(self::latin('Objet : Suite réservée à votre candidature')) . ") Tj ET\n";
        $y -= 16;
        $ops .= "0.35 0.42 0.50 rg\nBT /F3 11 Tf 1 0 0 1 36 " . self::n($y) . " Tm (" . self::esc(self::latin('Dossier n° ' . $code . '  —  Poste : Agent de terrain')) . ") Tj ET\n";
        $y -= 8;
        $ops .= "0.757 0.071 0.122 RG\n1.6 w\n36 " . self::n($y) . " m 430 " . self::n($y) . " l S\n";
        $y -= 32;

        $wrapBeside = 68;
        $ops .= "0.06 0.09 0.16 rg\nBT /F4 12 Tf 1 0 0 1 36 " . self::n($y) . " Tm (" . self::esc(self::latin($greets[$v])) . ") Tj ET\n";
        $y -= 22;
        foreach (self::wrap(self::latin($opens[$v]), $wrapBeside) as $line) {
            $ops .= "0.08 0.12 0.20 rg\nBT /F3 11 Tf 1 0 0 1 36 " . self::n($y) . " Tm (" . self::esc($line) . ") Tj ET\n";
            $y -= 15;
        }
        $y -= 10;
        foreach (self::wrap(self::latin($mids[$v]), $wrapBeside) as $line) {
            $ops .= "0.08 0.12 0.20 rg\nBT /F3 11 Tf 1 0 0 1 36 " . self::n($y) . " Tm (" . self::esc($line) . ") Tj ET\n";
            $y -= 15;
        }
        $y -= 12;

        $ops .= "0.97 0.98 0.99 rg\n36 " . self::n($y - 86) . " 390 92 re f\n";
        $ops .= "0.85 0.89 0.93 RG\n0.8 w\n36 " . self::n($y - 86) . " 390 92 re S\n";
        $ops .= "0.043 0.239 0.431 rg\nBT /F4 10 Tf 1 0 0 1 48 " . self::n($y - 8) . " Tm (" . self::esc(self::latin('Pièces à présenter')) . ") Tj ET\n";
        $by = $y - 28;
        foreach ($bullets[$v] as $b) {
            $ops .= "0.757 0.071 0.122 rg\n44 " . self::n($by + 3) . " 4 4 re f\n";
            $ops .= "0.08 0.12 0.20 rg\nBT /F3 10 Tf 1 0 0 1 54 " . self::n($by) . " Tm (" . self::esc(self::latin($b)) . ") Tj ET\n";
            $by -= 18;
        }

        $qrSize = 108.0;
        $qrX = 448.0;
        $qrY = 78.0;
        $ops .= "0.97 0.98 1 rg\n" . self::n($qrX - 8) . ' ' . self::n($qrY - 18) . " 140 140 re f\n";
        $ops .= "0.043 0.239 0.431 RG\n1.1 w\n" . self::n($qrX - 8) . ' ' . self::n($qrY - 18) . " 140 140 re S\n";
        if ($qrImg) {
            $ops .= "1 1 1 rg\n" . self::n($qrX) . ' ' . self::n($qrY) . ' ' . self::n($qrSize) . ' ' . self::n($qrSize) . " re f\n";
            $ops .= self::fitImage('/Im3', $qrImg['w'], $qrImg['h'], $qrX, $qrY, $qrSize, $qrSize);
        } elseif ($matrix) {
            $ops .= self::qr($matrix, $qrX, $qrY, $qrSize);
        }
        $ops .= "0.043 0.239 0.431 rg\nBT /F2 7 Tf 1 0 0 1 " . self::n($qrX - 4) . ' ' . self::n($qrY - 12) . " Tm (SCANNEZ POUR LE RENDEZ-VOUS) Tj ET\n";

        $qy = 188.0;
        foreach (self::wrap(self::latin($qrs[$v]), 68) as $line) {
            $ops .= "0.08 0.12 0.20 rg\nBT /F3 11 Tf 1 0 0 1 36 " . self::n($qy) . " Tm (" . self::esc($line) . ") Tj ET\n";
            $qy -= 15;
        }
        $qy -= 6;
        $ops .= "0.35 0.42 0.50 rg\nBT /F1 8 Tf 1 0 0 1 36 " . self::n($qy) . " Tm (" . self::esc(self::latin('Lien : ' . $rdvUrl)) . ") Tj ET\n";
        $qy -= 26;
        $ops .= "0.08 0.12 0.20 rg\nBT /F3 11 Tf 1 0 0 1 36 " . self::n($qy) . " Tm (" . self::esc(self::latin('Cordialement,')) . ") Tj ET\n";
        $qy -= 16;
        $ops .= "0.043 0.239 0.431 rg\nBT /F4 11 Tf 1 0 0 1 36 " . self::n($qy) . " Tm (Paisible Fly - Agency  ·  Ressources humaines) Tj ET\n";

        $ops .= "0.043 0.239 0.431 rg\n0 0 {$pageW} 54 re f\n";
        $ops .= "0.757 0.071 0.122 rg\n0 54 {$pageW} 3 re f\n";
        $ops .= "1 1 1 rg\nBT /F2 8 Tf 1 0 0 1 22 34 Tm (110, Av. Lokolela  ·  Immeuble Voici l'homme, 2e niveau  ·  Kinshasa) Tj ET\n";
        $ops .= "BT /F1 7.5 Tf 1 0 0 1 22 20 Tm (infos@paisiblefly.com  ·  +243 84 444 4486  ·  paisiblefly.com) Tj ET\n";
        $ops .= "BT /F1 7 Tf 1 0 0 1 22 8 Tm (Document confidentiel  ·  ne pas photocopier sans autorisation) Tj ET\n";
        return $ops;
    }

    /**
     * @param array{data:string,w:int,h:int}|null $logo
     */
    /**
     * @param array{data:string,w:int,h:int}|null $logo
     * @param array{data:string,w:int,h:int}|null $photo
     * @param array{data:string,w:int,h:int}|null $qrImg
     * @param list<list<int>> $matrix
     */
    private static function approvalPage(string $nom, string $code, string $role, bool $femme, int $variant, ?array $logo, ?array $photo = null, ?array $qrImg = null, array $matrix = array(), string $checkUrl = ''): string
    {
        $pageW = 595.0;
        $pageH = 842.0;
        $v = abs($variant) % 6;
        $nom = trim($nom) !== '' ? trim($nom) : 'Candidat';
        $code = strtoupper(trim($code));
        $bureau = stripos($role, 'bureau') !== false;
        $poste = $bureau ? 'Agent de bureau' : 'Agent de terrain';
        $posteUp = $bureau ? 'AGENT DE BUREAU' : 'AGENT DE TERRAIN';
        $civil = $femme ? 'Madame' : 'Monsieur';
        $greets = array(
            $civil . ' ' . $nom . ',',
            $civil . ', ' . $nom . ',',
            'A l\'attention de ' . $civil . ' ' . $nom . ',',
            $civil . ' ' . $nom . ',',
            'Cher ' . $civil . ' ' . $nom . ',',
            $civil . ' ' . $nom . ',',
        );
        $objets = array(
            'LETTRE D\'APPROBATION DE CANDIDATURE AU POSTE D\'' . $posteUp . ' N° ' . $code,
            'CONFIRMATION D\'APPROBATION — CANDIDATURE AU POSTE D\'' . $posteUp . ' N° ' . $code,
            'LETTRE OFFICIELLE D\'APPROBATION — POSTE D\'' . $posteUp . ' — DOSSIER ' . $code,
            'AVIS FAVORABLE ET APPROBATION DE LA CANDIDATURE D\'' . $posteUp . ' N° ' . $code,
            'DECISION D\'APPROBATION DE LA CANDIDATURE AU POSTE D\'' . $posteUp . ' N° ' . $code,
            'LETTRE D\'AGREMENT DE LA CANDIDATURE — ' . $posteUp . ' — N° ' . $code,
        );
        $opens = array(
            'Apres etude de votre candidature et examen des informations fournies dans le cadre de notre processus de recrutement, nous avons le plaisir de vous informer que votre candidature au poste d\'' . $poste . ' au sein de Paisible Fly - Agency a recu un avis favorable.',
            'Au terme de l\'examen de votre dossier et des elements transmis durant le recrutement, nous vous annoncons que votre candidature pour le poste d\'' . $poste . ' aupres de Paisible Fly - Agency est jugee favorable.',
            'Nous avons analyse votre candidature ainsi que les renseignements communiques. Nous avons le plaisir de vous dire que le poste d\'' . $poste . ' au sein de Paisible Fly - Agency vous est accorde par un avis favorable.',
            'L\'etude de votre dossier de recrutement est achevee. Les informations presentees ont convaincu l\'agence : votre candidature au poste d\'' . $poste . ' recoit un avis favorable.',
            'Apres avoir examine avec attention votre candidature et les pieces du dossier, Paisible Fly - Agency a le plaisir de retenir un avis favorable pour le poste d\'' . $poste . '.',
            'Le processus de recrutement a permis d\'etudier votre candidature. Nous vous informons avec satisfaction que le poste d\'' . $poste . ' au sein de Paisible Fly - Agency fait l\'objet d\'un avis favorable.',
        );
        $confirms = array(
            'Par la presente, la Direction Generale vous confirme l\'approbation de votre candidature et vous felicite pour cette etape franchie.',
            'La Direction Generale vous notifie, par cette lettre, l\'approbation officielle de votre candidature et vous adresse ses felicitations.',
            'Nous vous confirmons par ecrit l\'approbation de votre candidature. La Direction Generale vous felicite d\'avoir franchi cette etape.',
            'Cette lettre vaut confirmation : votre candidature est approuvee. La Direction Generale vous felicite pour ce resultat.',
            'La Direction Generale valide votre candidature et tient a vous feliciter pour l\'etape que vous venez de reussir.',
            'Nous avons l\'honneur de confirmer l\'approbation de votre candidature. Recevez les felicitations de la Direction Generale.',
        );
        $missionLead = array(
            'En qualite d\'' . $poste . ', vos principales missions consisteront notamment a :',
            'Une fois en fonction comme ' . $poste . ', vous aurez notamment pour missions :',
            'Dans l\'exercice du poste d\'' . $poste . ', vos attributions comprendront en particulier :',
            'Au titre d\'' . $poste . ', il vous sera demande notamment de :',
            'Vos responsabilites d\'' . $poste . ' porteront surtout sur les points suivants :',
            'En tant qu\'' . $poste . ', vous serez charge(e) notamment de :',
        );
        $terrain = array(
            array('Assurer la prospection et la recherche de nouveaux clients.', 'Presenter les services et offres de Paisible Fly - Agency.', 'Developper et entretenir les relations avec les clients et partenaires.', 'Collecter et transmettre les informations relatives aux activites commerciales.', 'Contribuer a la visibilite et au developpement de l\'agence sur le terrain.', 'Respecter les orientations, les consignes et les objectifs fixes par la Direction.'),
            array('Rechercher de nouveaux clients par une prospection reguliere.', 'Faire connaitre les services et les offres de Paisible Fly - Agency.', 'Entretenir des relations suivies avec les clients et les partenaires.', 'Recueillir les informations commerciales et les transmettre a l\'agence.', 'Renforcer la presence de l\'agence sur le terrain.', 'Appliquer les consignes, les orientations et les objectifs de la Direction.'),
            array('Prospecter afin d\'identifier de nouveaux clients.', 'Exposer clairement les offres et services de l\'agence.', 'Maintenir de bonnes relations avec la clientele et les partenaires.', 'Remonter les informations liees a l\'activite commerciale.', 'Participer au rayonnement de Paisible Fly sur le terrain.', 'Suivre les directives et les objectifs donnes par la Direction.'),
            array('Mener la recherche de clients nouveaux.', 'Presenter avec soin l\'offre de Paisible Fly - Agency.', 'Soigner la relation avec les clients et les partenaires.', 'Transmettre a l\'agence les informations commerciales utiles.', 'Aider au developpement de la visibilite sur le terrain.', 'Observer les regles et les buts fixes par la Direction.'),
            array('Assurer une prospection active aupres de nouveaux clients.', 'Valoriser les services proposes par Paisible Fly - Agency.', 'Conserver des liens durables avec clients et partenaires.', 'Collecter les donnees d\'activite et les faire remonter.', 'Porter la presence de l\'agence la ou le terrain l\'exige.', 'Respecter le cadre fixe par la Direction.'),
            array('Chercher de nouvelles clienteles par la prospection.', 'Expliquer les services et offres de l\'agence.', 'Developper la confiance des clients et des partenaires.', 'Faire suivre les informations commerciales a la Direction.', 'Concourir a la croissance de l\'agence sur le terrain.', 'Tenir compte des orientations et des objectifs recus.'),
        );
        $bureauSet = array(
            array('Accueillir et orienter les personnes recues au bureau.', 'Presenter les services et offres de Paisible Fly - Agency.', 'Traiter les dossiers et les demandes avec rigueur.', 'Collecter et transmettre les informations utiles a la Direction.', 'Contribuer au bon fonctionnement et a l\'image de l\'agence.', 'Respecter les orientations, les consignes et les objectifs fixes par la Direction.'),
            array('Recevoir le public et l\'orienter correctement.', 'Faire connaitre les services de Paisible Fly - Agency.', 'Suivre les dossiers confies au bureau.', 'Remonter a la Direction les informations necessaires.', 'Veiller a la qualite du service au sein de l\'agence.', 'Appliquer les consignes et les objectifs de la Direction.'),
            array('Assurer l\'accueil des visiteurs au bureau.', 'Exposer les offres de l\'agence avec clarte.', 'Prendre en charge le traitement des dossiers.', 'Transmettre les elements utiles a la Direction.', 'Soutenir l\'organisation quotidienne du bureau.', 'Suivre les directives fixees par la Direction.'),
            array('Orienter les clients des leur arrivee au bureau.', 'Presenter avec soin les services de l\'agence.', 'Tenir a jour les dossiers qui vous sont confies.', 'Communiquer les informations importantes a la Direction.', 'Participer a la bonne marche du bureau.', 'Observer les regles etablies par la Direction.'),
            array('Garantir un accueil clair et professionnel.', 'Valoriser les offres de Paisible Fly - Agency.', 'Examiner et faire avancer les dossiers du bureau.', 'Faire remonter les informations de suivi.', 'Contribuer a l\'image serieuse de l\'agence.', 'Respecter le cadre donne par la Direction.'),
            array('Accueillir les demandes recues au bureau.', 'Expliquer les services proposes par l\'agence.', 'Assurer le suivi administratif des dossiers.', 'Transmettre sans retard les informations a la Direction.', 'Aider au developpement de l\'activite de bureau.', 'Tenir compte des objectifs fixes par la Direction.'),
        );
        $bullets = $bureau ? $bureauSet[$v] : $terrain[$v];
        $afters = array(
            'La presente approbation constitue une confirmation favorable de votre candidature. Les modalites pratiques de prise de fonction, les conditions de collaboration ainsi que les eventuelles formalites administratives vous seront communiquees par la Direction.',
            'Cette approbation confirme que votre candidature est retenue. La Direction vous precisera ensuite la prise de fonction, les conditions de collaboration et les formalites administratives utiles.',
            'Le present document confirme l\'issue favorable de votre candidature. Les modalites d\'entree en fonction, le cadre de collaboration et les formalites vous seront indiques par la Direction.',
            'Votre candidature est donc confirmee de facon favorable. La Direction reviendra vers vous pour la prise de poste, les conditions de travail et les formalites a accomplir.',
            'Cette lettre etablit la confirmation favorable de votre dossier. Les details de prise de fonction, de collaboration et d\'administration vous seront adresses par la Direction.',
            'L\'approbation ci-dessus confirme votre candidature. La Direction vous communiquera les modalites de debut, les conditions de collaboration et les formalites administratives.',
        );
        $trusts = array(
            'Nous comptons sur votre professionnalisme, votre engagement, votre discipline et votre sens des responsabilites pour contribuer a l\'evolution de notre entreprise.',
            'L\'agence compte sur votre serieux, votre implication, votre discipline et votre sens du devoir pour accompagner sa croissance.',
            'Nous nous appuyons sur votre professionnalisme, votre engagement et votre rigueur afin de faire progresser l\'entreprise.',
            'Votre sens des responsabilites, votre discipline et votre engagement seront essentiels a l\'evolution de Paisible Fly - Agency.',
            'Nous attendons de vous professionnalisme, discipline et engagement, au service du developpement de l\'agence.',
            'Votre rigueur, votre engagement et votre sens des responsabilites aideront l\'entreprise a avancer.',
        );
        $ends = array(
            'Veuillez recevoir, ' . $civil . ', nos sinceres felicitations.',
            'Nous vous prions d\'agreer, ' . $civil . ', l\'expression de nos felicitations.',
            'Recevez, ' . $civil . ', nos felicitations les plus sinceres.',
            'Nous vous adressons, ' . $civil . ', nos felicitations distinguees.',
            'Agreez, ' . $civil . ', nos sinceres felicitations.',
            'Veuillez agreer, ' . $civil . ', nos felicitations cordiales.',
        );

        $ops = '';
        $ops .= "0.043 0.239 0.431 rg\n0 " . self::n($pageH - 78) . " {$pageW} 78 re f\n";
        $ops .= "0.757 0.071 0.122 rg\n0 " . self::n($pageH - 82) . " {$pageW} 4 re f\n";
        if ($logo) {
            $ls = 46.0;
            $lx = 18.0;
            $ly = $pageH - 66.0;
            $cx = $lx + $ls / 2;
            $cy = $ly + $ls / 2;
            $ops .= "1 1 1 rg\n" . self::circlePath($cx, $cy, $ls / 2) . "f\n";
            $ops .= "q\n" . self::circlePath($cx, $cy, $ls / 2) . "W n\n";
            $ops .= self::n($ls) . ' 0 0 ' . self::n($ls) . ' ' . self::n($lx) . ' ' . self::n($ly) . " cm /Im1 Do\nQ\n";
            $ops .= "1 1 1 RG\n1.15 w\n" . self::circlePath($cx, $cy, $ls / 2) . "S\n";
        }
        $ops .= "1 1 1 rg\nBT /F2 15 Tf 1 0 0 1 76 " . self::n($pageH - 32) . " Tm (PAISIBLE FLY - AGENCY) Tj ET\n";
        $ops .= "0.86 0.92 0.98 rg\nBT /F1 9 Tf 1 0 0 1 76 " . self::n($pageH - 48) . " Tm (Direction Generale) Tj ET\n";
        $ops .= "0.86 0.92 0.98 rg\nBT /F1 8 Tf 1 0 0 1 76 " . self::n($pageH - 62) . " Tm (Kinshasa, Republique Democratique du Congo) Tj ET\n";

        $photoX = 456.0;
        $photoY = $pageH - 268.0;
        $photoW = 112.0;
        $photoH = 140.0;
        $ops .= "1 1 1 rg\n" . self::n($photoX - 3) . ' ' . self::n($photoY - 3) . ' ' . self::n($photoW + 6) . ' ' . self::n($photoH + 6) . " re f\n";
        $ops .= "0.043 0.239 0.431 RG\n1.6 w\n" . self::n($photoX - 3) . ' ' . self::n($photoY - 3) . ' ' . self::n($photoW + 6) . ' ' . self::n($photoH + 6) . " re S\n";
        if ($photo) {
            $ops .= self::coverImage('/Im2', $photo['w'], $photo['h'], $photoX, $photoY, $photoW, $photoH);
        } else {
            $ops .= "0.90 0.93 0.96 rg\n" . self::n($photoX) . ' ' . self::n($photoY) . ' ' . self::n($photoW) . ' ' . self::n($photoH) . " re f\n";
            $ops .= "0.45 0.52 0.60 rg\nBT /F1 8 Tf 1 0 0 1 " . self::n($photoX + 36) . ' ' . self::n($photoY + 64) . " Tm (PHOTO) Tj ET\n";
        }

        $y = $pageH - 132;
        $ops .= "0.043 0.239 0.431 rg\n";
        foreach (self::wrap(self::latin('Objet : ' . $objets[$v]), 62) as $line) {
            $ops .= 'BT /F4 11 Tf 1 0 0 1 40 ' . self::n($y) . ' Tm (' . self::esc($line) . ") Tj ET\n";
            $y -= 14;
        }
        $y -= 8;
        $ops .= "0.757 0.071 0.122 RG\n1.2 w\n40 " . self::n($y) . " m 450 " . self::n($y) . " l S\n";
        $y -= 28;
        $ops .= "0.06 0.09 0.16 rg\nBT /F4 12 Tf 1 0 0 1 40 " . self::n($y) . " Tm (" . self::esc(self::latin($greets[$v])) . ") Tj ET\n";
        $y -= 22;
        foreach (array($opens[$v], $confirms[$v], $missionLead[$v]) as $block) {
            $wide = $y < ($photoY - 6);
            foreach (self::wrap(self::latin($block), $wide ? 90 : 62) as $line) {
                $ops .= "0.08 0.12 0.20 rg\nBT /F3 11 Tf 1 0 0 1 40 " . self::n($y) . " Tm (" . self::esc($line) . ") Tj ET\n";
                $y -= 14;
            }
            $y -= 8;
        }
        foreach ($bullets as $b) {
            $ops .= "0.043 0.239 0.431 rg\n48 " . self::n($y + 3) . " 4 4 re f\n";
            $ops .= "0.08 0.12 0.20 rg\nBT /F3 10.5 Tf 1 0 0 1 60 " . self::n($y) . " Tm (" . self::esc(self::latin($b)) . ") Tj ET\n";
            $y -= 15;
        }
        $y -= 8;
        foreach (array($afters[$v], $trusts[$v], $ends[$v]) as $block) {
            foreach (self::wrap(self::latin($block), 92) as $line) {
                $ops .= "0.08 0.12 0.20 rg\nBT /F3 11 Tf 1 0 0 1 40 " . self::n($y) . " Tm (" . self::esc($line) . ") Tj ET\n";
                $y -= 14;
            }
            $y -= 8;
        }
        $y -= 12;
        if ($y < 210) {
            $y = 210;
        }
        $ops .= "0.043 0.239 0.431 rg\nBT /F4 11 Tf 1 0 0 1 40 " . self::n($y) . " Tm (Pour Paisible Fly - Agency) Tj ET\n";
        $y -= 14;
        $ops .= "BT /F4 11 Tf 1 0 0 1 40 " . self::n($y) . " Tm (La Direction Generale) Tj ET\n";

        $qrSize = 124.0;
        $qrX = 438.0;
        $qrY = 64.0;
        $ops .= "1 1 1 rg\n" . self::n($qrX - 6) . ' ' . self::n($qrY - 16) . ' ' . self::n($qrSize + 12) . ' ' . self::n($qrSize + 22) . " re f\n";
        $ops .= "0.043 0.239 0.431 RG\n1 w\n" . self::n($qrX - 6) . ' ' . self::n($qrY - 16) . ' ' . self::n($qrSize + 12) . ' ' . self::n($qrSize + 22) . " re S\n";
        if ($qrImg) {
            $ops .= self::fitImage('/Im3', $qrImg['w'], $qrImg['h'], $qrX, $qrY, $qrSize, $qrSize);
        } elseif ($matrix) {
            $ops .= self::qr($matrix, $qrX, $qrY, $qrSize);
        }
        $ops .= "0.043 0.239 0.431 rg\nBT /F1 6.5 Tf 1 0 0 1 " . self::n($qrX - 2) . ' ' . self::n($qrY - 12) . " Tm (Verifier le dossier) Tj ET\n";

        $ops .= "0.043 0.239 0.431 rg\n0 0 {$pageW} 48 re f\n";
        $ops .= "0.757 0.071 0.122 rg\n0 48 {$pageW} 3 re f\n";
        $ops .= "1 1 1 rg\nBT /F2 8 Tf 1 0 0 1 22 28 Tm (110, Av. Lokolela  ·  Immeuble Voici l'homme, 2e niveau  ·  Kinshasa) Tj ET\n";
        $ops .= "BT /F1 7.5 Tf 1 0 0 1 22 14 Tm (infos@paisiblefly.com  ·  +243 84 444 4486  ·  paisiblefly.com) Tj ET\n";
        return $ops;
    }

    private static function refusalPage(string $nom, string $code, string $role, bool $femme, int $variant, ?array $logo, ?array $photo = null, ?array $qrImg = null, array $matrix = array(), string $checkUrl = ''): string
    {
        $pageW = 595.0;
        $pageH = 842.0;
        $v = abs($variant) % 6;
        $nom = trim($nom) !== '' ? trim($nom) : 'Candidat';
        $code = strtoupper(trim($code));
        $bureau = stripos($role, 'bureau') !== false;
        $poste = $bureau ? 'Agent de bureau' : 'Agent de terrain';
        $posteUp = $bureau ? 'AGENT DE BUREAU' : 'AGENT DE TERRAIN';
        $civil = $femme ? 'Madame' : 'Monsieur';
        $greets = array(
            $civil . ' ' . $nom . ',',
            $civil . ', ' . $nom . ',',
            'A l\'attention de ' . $civil . ' ' . $nom . ',',
            $civil . ' ' . $nom . ',',
            'Cher ' . $civil . ' ' . $nom . ',',
            $civil . ' ' . $nom . ',',
        );
        $objets = array(
            'LETTRE DE NON-RETENUE — CANDIDATURE AU POSTE D\'' . $posteUp . ' N° ' . $code,
            'DECISION DE REFUS — DOSSIER NON RETENU — ' . $posteUp . ' N° ' . $code,
            'AVIS DEFAVORABLE APRES ANALYSE — POSTE D\'' . $posteUp . ' — ' . $code,
            'LETTRE OFFICIELLE : CANDIDATURE NON RETENUE — ' . $posteUp . ' N° ' . $code,
            'NOTIFICATION DE REFUS APRES EXAMEN DU DOSSIER ' . $code . ' — ' . $posteUp,
            'DECISION FINALE REFUSEE — CANDIDATURE D\'' . $posteUp . ' N° ' . $code,
        );
        $opens = array(
            'Apres analyse de votre candidature au poste d\'' . $poste . ', le dossier n\'a pas ete retenu. Les elements examines ne permettent pas de donner une suite favorable.',
            'L\'examen du dossier de candidature au poste d\'' . $poste . ' est termine. Au regard de l\'analyse menee, votre candidature n\'est pas retenue.',
            'Nous avons etudie votre dossier pour le poste d\'' . $poste . '. A l\'issue de cette analyse, la candidature n\'est pas retenue.',
            'Le processus d\'examen de votre candidature d\'' . $poste . ' est clos. Les constats releves ne permettent pas de retenir le dossier.',
            'Votre candidature au poste d\'' . $poste . ' a ete analysee avec attention. Le dossier n\'est pas retenu a l\'issue de cet examen.',
            'Apres etude du dossier presente pour le poste d\'' . $poste . ', Paisible Fly - Agency ne retient pas cette candidature.',
        );
        $aspects = array(
            'Des aspects constates sur le dossier, notamment le niveau des informations transmises et l\'adequation avec le poste, ne repondent pas aux criteres retenus pour cette offre.',
            'L\'analyse a releve des points sur la personne et sur le dossier : le profil presente et les pieces communiquees ne correspondent pas a ce que le poste exige.',
            'Plusieurs elements constates durant l\'examen, tant sur le parcours indique que sur le contenu du dossier, ne permettent pas une approbation.',
            'Les aspects observes sur le dossier et sur la candidature ne rejoignent pas les attentes fixees pour ce recrutement.',
            'L\'etude a fait apparaitre des ecarts entre le dossier depose et les exigences du poste. Ces constats conduisent a un refus.',
            'Des observations faites sur les informations du dossier et sur le profil du candidat ne permettent pas de retenir la candidature.',
        );
        $closes = array(
            'Nous sommes desoles de ne pas pouvoir approuver cette candidature. La decision finale est : Refuse.',
            'Nous regrettons de vous notifier ce resultat. Decision finale : Refuse. Le dossier n\'est pas approuve.',
            'Avec regret, nous vous informons que la decision finale est Refuse. La candidature n\'a pas pu etre approuvee.',
            'Nous sommes navres de cette issue. La decision finale portant sur ce dossier est Refuse.',
            'Paisible Fly - Agency est desolee de ne pas donner une suite favorable. Decision finale : Refuse.',
            'Nous vous presentons nos regrets. Apres analyse, la decision finale est Refuse.',
        );
        $ends = array(
            'Veuillez recevoir, ' . $civil . ', l\'expression de nos regrets.',
            'Nous vous prions d\'agreer, ' . $civil . ', nos salutations distinguees.',
            'Recevez, ' . $civil . ', nos salutations et nos regrets.',
            'Nous vous adressons, ' . $civil . ', nos salutations respectueuses.',
            'Agreez, ' . $civil . ', l\'assurance de nos regrets.',
            'Veuillez agreer, ' . $civil . ', nos salutations.',
        );

        $ops = '';
        $ops .= "0.043 0.239 0.431 rg\n0 " . self::n($pageH - 78) . " {$pageW} 78 re f\n";
        $ops .= "0.757 0.071 0.122 rg\n0 " . self::n($pageH - 82) . " {$pageW} 4 re f\n";
        if ($logo) {
            $ls = 46.0;
            $lx = 18.0;
            $ly = $pageH - 66.0;
            $cx = $lx + $ls / 2;
            $cy = $ly + $ls / 2;
            $ops .= "1 1 1 rg\n" . self::circlePath($cx, $cy, $ls / 2) . "f\n";
            $ops .= "q\n" . self::circlePath($cx, $cy, $ls / 2) . "W n\n";
            $ops .= self::n($ls) . ' 0 0 ' . self::n($ls) . ' ' . self::n($lx) . ' ' . self::n($ly) . " cm /Im1 Do\nQ\n";
            $ops .= "1 1 1 RG\n1.15 w\n" . self::circlePath($cx, $cy, $ls / 2) . "S\n";
        }
        $ops .= "1 1 1 rg\nBT /F2 15 Tf 1 0 0 1 76 " . self::n($pageH - 32) . " Tm (PAISIBLE FLY - AGENCY) Tj ET\n";
        $ops .= "0.86 0.92 0.98 rg\nBT /F1 9 Tf 1 0 0 1 76 " . self::n($pageH - 48) . " Tm (Direction Generale) Tj ET\n";
        $ops .= "0.86 0.92 0.98 rg\nBT /F1 8 Tf 1 0 0 1 76 " . self::n($pageH - 62) . " Tm (Kinshasa, Republique Democratique du Congo) Tj ET\n";

        $photoX = 456.0;
        $photoY = $pageH - 268.0;
        $photoW = 112.0;
        $photoH = 140.0;
        $ops .= "1 1 1 rg\n" . self::n($photoX - 3) . ' ' . self::n($photoY - 3) . ' ' . self::n($photoW + 6) . ' ' . self::n($photoH + 6) . " re f\n";
        $ops .= "0.757 0.071 0.122 RG\n1.6 w\n" . self::n($photoX - 3) . ' ' . self::n($photoY - 3) . ' ' . self::n($photoW + 6) . ' ' . self::n($photoH + 6) . " re S\n";
        if ($photo) {
            $ops .= self::coverImage('/Im2', $photo['w'], $photo['h'], $photoX, $photoY, $photoW, $photoH);
        } else {
            $ops .= "0.90 0.93 0.96 rg\n" . self::n($photoX) . ' ' . self::n($photoY) . ' ' . self::n($photoW) . ' ' . self::n($photoH) . " re f\n";
            $ops .= "0.45 0.52 0.60 rg\nBT /F1 8 Tf 1 0 0 1 " . self::n($photoX + 36) . ' ' . self::n($photoY + 64) . " Tm (PHOTO) Tj ET\n";
        }

        $y = $pageH - 132;
        $ops .= "0.55 0.05 0.12 rg\n";
        foreach (self::wrap(self::latin('Objet : ' . $objets[$v]), 62) as $line) {
            $ops .= 'BT /F4 11 Tf 1 0 0 1 40 ' . self::n($y) . ' Tm (' . self::esc($line) . ") Tj ET\n";
            $y -= 14;
        }
        $y -= 8;
        $ops .= "0.757 0.071 0.122 RG\n1.2 w\n40 " . self::n($y) . " m 450 " . self::n($y) . " l S\n";
        $y -= 22;
        $ops .= "0.55 0.05 0.12 rg\nBT /F4 12 Tf 1 0 0 1 40 " . self::n($y) . " Tm (Decision finale : Refuse) Tj ET\n";
        $y -= 24;
        $ops .= "0.06 0.09 0.16 rg\nBT /F4 12 Tf 1 0 0 1 40 " . self::n($y) . " Tm (" . self::esc(self::latin($greets[$v])) . ") Tj ET\n";
        $y -= 22;
        foreach (array($opens[$v], $aspects[$v], $closes[$v]) as $block) {
            $wide = $y < ($photoY - 6);
            foreach (self::wrap(self::latin($block), $wide ? 90 : 62) as $line) {
                $ops .= "0.08 0.12 0.20 rg\nBT /F3 11 Tf 1 0 0 1 40 " . self::n($y) . " Tm (" . self::esc($line) . ") Tj ET\n";
                $y -= 14;
            }
            $y -= 8;
        }
        foreach (self::wrap(self::latin($ends[$v]), 92) as $line) {
            $ops .= "0.08 0.12 0.20 rg\nBT /F3 11 Tf 1 0 0 1 40 " . self::n($y) . " Tm (" . self::esc($line) . ") Tj ET\n";
            $y -= 14;
        }
        $y -= 16;
        if ($y < 210) {
            $y = 210;
        }
        $ops .= "0.043 0.239 0.431 rg\nBT /F4 11 Tf 1 0 0 1 40 " . self::n($y) . " Tm (Pour Paisible Fly - Agency) Tj ET\n";
        $y -= 14;
        $ops .= "BT /F4 11 Tf 1 0 0 1 40 " . self::n($y) . " Tm (La Direction Generale) Tj ET\n";

        $qrSize = 124.0;
        $qrX = 438.0;
        $qrY = 64.0;
        $ops .= "1 1 1 rg\n" . self::n($qrX - 6) . ' ' . self::n($qrY - 16) . ' ' . self::n($qrSize + 12) . ' ' . self::n($qrSize + 22) . " re f\n";
        $ops .= "0.757 0.071 0.122 RG\n1 w\n" . self::n($qrX - 6) . ' ' . self::n($qrY - 16) . ' ' . self::n($qrSize + 12) . ' ' . self::n($qrSize + 22) . " re S\n";
        if ($qrImg) {
            $ops .= self::fitImage('/Im3', $qrImg['w'], $qrImg['h'], $qrX, $qrY, $qrSize, $qrSize);
        } elseif ($matrix) {
            $ops .= self::qr($matrix, $qrX, $qrY, $qrSize);
        }
        $ops .= "0.55 0.05 0.12 rg\nBT /F1 6.5 Tf 1 0 0 1 " . self::n($qrX - 2) . ' ' . self::n($qrY - 12) . " Tm (Verifier le dossier) Tj ET\n";

        $ops .= "0.043 0.239 0.431 rg\n0 0 {$pageW} 48 re f\n";
        $ops .= "0.757 0.071 0.122 rg\n0 48 {$pageW} 3 re f\n";
        $ops .= "1 1 1 rg\nBT /F2 8 Tf 1 0 0 1 22 28 Tm (110, Av. Lokolela  ·  Immeuble Voici l'homme, 2e niveau  ·  Kinshasa) Tj ET\n";
        $ops .= "BT /F1 7.5 Tf 1 0 0 1 22 14 Tm (infos@paisiblefly.com  ·  +243 84 444 4486  ·  paisiblefly.com) Tj ET\n";
        return $ops;
    }

    private static function roundPath(float $x, float $y, float $w, float $h, float $r): string
    {
        $r = min($r, $w / 2, $h / 2);
        $k = $r * 0.5522847498;
        return self::n($x + $r) . ' ' . self::n($y) . " m\n"
            . self::n($x + $w - $r) . ' ' . self::n($y) . " l\n"
            . self::n($x + $w - $r + $k) . ' ' . self::n($y) . ' ' . self::n($x + $w) . ' ' . self::n($y + $r - $k) . ' ' . self::n($x + $w) . ' ' . self::n($y + $r) . " c\n"
            . self::n($x + $w) . ' ' . self::n($y + $h - $r) . " l\n"
            . self::n($x + $w) . ' ' . self::n($y + $h - $r + $k) . ' ' . self::n($x + $w - $r + $k) . ' ' . self::n($y + $h) . ' ' . self::n($x + $w - $r) . ' ' . self::n($y + $h) . " c\n"
            . self::n($x + $r) . ' ' . self::n($y + $h) . " l\n"
            . self::n($x + $r - $k) . ' ' . self::n($y + $h) . ' ' . self::n($x) . ' ' . self::n($y + $h - $r + $k) . ' ' . self::n($x) . ' ' . self::n($y + $h - $r) . " c\n"
            . self::n($x) . ' ' . self::n($y + $r) . " l\n"
            . self::n($x) . ' ' . self::n($y + $r - $k) . ' ' . self::n($x + $r - $k) . ' ' . self::n($y) . ' ' . self::n($x + $r) . ' ' . self::n($y) . " c\n"
            . "h\n";
    }

    private static function circlePath(float $cx, float $cy, float $r): string
    {
        $k = $r * 0.5522847498;
        return self::n($cx - $r) . ' ' . self::n($cy) . " m\n"
            . self::n($cx - $r) . ' ' . self::n($cy + $k) . ' ' . self::n($cx - $k) . ' ' . self::n($cy + $r) . ' ' . self::n($cx) . ' ' . self::n($cy + $r) . " c\n"
            . self::n($cx + $k) . ' ' . self::n($cy + $r) . ' ' . self::n($cx + $r) . ' ' . self::n($cy + $k) . ' ' . self::n($cx + $r) . ' ' . self::n($cy) . " c\n"
            . self::n($cx + $r) . ' ' . self::n($cy - $k) . ' ' . self::n($cx + $k) . ' ' . self::n($cy - $r) . ' ' . self::n($cx) . ' ' . self::n($cy - $r) . " c\n"
            . self::n($cx - $k) . ' ' . self::n($cy - $r) . ' ' . self::n($cx - $r) . ' ' . self::n($cy - $k) . ' ' . self::n($cx - $r) . ' ' . self::n($cy) . " c\n"
            . "h\n";
    }

    private static function section(float $x, float $y, float $w, string $title): string
    {
        $ops = "0.043 0.239 0.431 rg\nBT /F2 9 Tf 1 0 0 1 " . self::n($x) . ' ' . self::n($y) . ' Tm (' . self::esc($title) . ") Tj ET\n";
        $ops .= "0.757 0.071 0.122 RG\n1.4 w\n" . self::n($x) . ' ' . self::n($y - 4) . " m " . self::n($x + $w) . ' ' . self::n($y - 4) . " l S\n";
        return $ops;
    }

    private static function kvQuestion(float $x, float $y, float $w, string $label, string $value): string
    {
        $lab = self::wrap(self::latin($label), 78);
        if (count($lab) > 2) {
            $lab = array_slice($lab, 0, 2);
        }
        $h = count($lab) > 1 ? 26.0 : 20.0;
        $ops = "0.96 0.97 0.98 rg\n" . self::n($x) . ' ' . self::n($y - 8) . ' ' . self::n($w) . ' ' . self::n($h) . " re f\n";
        $ly = $y + 4;
        $ops .= "0.35 0.45 0.55 rg\n";
        foreach ($lab as $line) {
            $ops .= 'BT /F1 7 Tf 1 0 0 1 ' . self::n($x + 8) . ' ' . self::n($ly) . ' Tm (' . self::esc($line) . ") Tj ET\n";
            $ly -= 9;
        }
        $ops .= "0.043 0.239 0.431 rg\nBT /F2 9 Tf 1 0 0 1 " . self::n($x + $w - 42) . ' ' . self::n($y + 2) . ' Tm (' . self::esc(self::latin($value)) . ") Tj ET\n";
        return $ops;
    }

    private static function kv(float $x, float $y, float $w, string $label, string $value): string
    {
        $ops = "0.96 0.97 0.98 rg\n" . self::n($x) . ' ' . self::n($y - 6) . ' ' . self::n($w) . " 20 re f\n";
        $ops .= "0.35 0.45 0.55 rg\nBT /F1 7.5 Tf 1 0 0 1 " . self::n($x + 8) . ' ' . self::n($y + 6) . ' Tm (' . self::esc(self::latin($label)) . ") Tj ET\n";
        $val = self::wrap(self::latin($value !== '' ? $value : '—'), 52);
        $ops .= "0.043 0.239 0.431 rg\nBT /F2 9 Tf 1 0 0 1 " . self::n($x + 148) . ' ' . self::n($y + 5) . ' Tm (' . self::esc($val[0] ?? '—') . ") Tj ET\n";
        return $ops;
    }

    private static function chip(float $x, float $y, float $w, float $h, string $lab, string $val): string
    {
        $ops = "0.97 0.98 1 rg\n" . self::n($x) . ' ' . self::n($y) . ' ' . self::n($w) . ' ' . self::n($h) . " re f\n";
        $ops .= "0.757 0.071 0.122 RG\n1 w\n" . self::n($x) . ' ' . self::n($y) . ' ' . self::n($w) . ' ' . self::n($h) . " re S\n";
        $ops .= "0.45 0.12 0.14 rg\nBT /F1 6 Tf 1 0 0 1 " . self::n($x + 8) . ' ' . self::n($y + 16) . ' Tm (' . self::esc($lab) . ") Tj ET\n";
        $ops .= "0.757 0.071 0.122 rg\nBT /F2 11 Tf 1 0 0 1 " . self::n($x + 8) . ' ' . self::n($y + 5) . ' Tm (' . self::esc(self::latin($val)) . ") Tj ET\n";
        return $ops;
    }

    /** @param list<list<int>> $matrix */
    private static function qr(array $matrix, float $x, float $y, float $size): string
    {
        $n = count($matrix);
        if ($n < 1) {
            return '';
        }
        $pad = 6.0;
        $mod = ($size - $pad * 2) / $n;
        $ops = "1 1 1 rg\n" . self::n($x - 5) . ' ' . self::n($y - 5) . ' ' . self::n($size + 10) . ' ' . self::n($size + 10) . " re f\n";
        $ops .= "0 0 0 rg\n";
        $overlap = max(0.25, $mod * 0.08);
        for ($row = 0; $row < $n; $row++) {
            for ($col = 0; $col < $n; $col++) {
                if (empty($matrix[$row][$col])) {
                    continue;
                }
                $rx = $x + $pad + $col * $mod;
                $ry = $y + $pad + ($n - 1 - $row) * $mod;
                $ops .= self::n($rx) . ' ' . self::n($ry) . ' ' . self::n($mod + $overlap) . ' ' . self::n($mod + $overlap) . " re f\n";
            }
        }
        return $ops;
    }

    /** @return array{data:string,w:int,h:int}|null */
    private static function jpegFile(string $path, int $maxW = 0, int $maxH = 0): ?array
    {
        if ($path === '') {
            return null;
        }
        if (preg_match('#^https://#i', $path)) {
            $ctx = stream_context_create(array('http' => array('timeout' => 8), 'https' => array('timeout' => 8)));
            $raw = (string) @file_get_contents($path, false, $ctx);
        } elseif (is_file($path) && is_readable($path)) {
            $raw = (string) @file_get_contents($path);
        } else {
            return null;
        }
        if ($raw === '') {
            return null;
        }
        $im = null;
        if (function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring($raw);
        }
        if (!$im && function_exists('imagecreatefromjpeg') && preg_match('/\.(jpe?g)$/i', $path)) {
            $im = @imagecreatefromjpeg($path);
        }
        if (!$im && function_exists('imagecreatefrompng') && preg_match('/\.png$/i', $path)) {
            $im = @imagecreatefrompng($path);
        }
        if (!$im && function_exists('imagecreatefromwebp') && preg_match('/\.webp$/i', $path)) {
            $im = @imagecreatefromwebp($path);
        }
        if ($im) {
            $w = imagesx($im);
            $h = imagesy($im);
            if ($maxW > 0 && $maxH > 0 && ($w > $maxW || $h > $maxH)) {
                $ratio = min($maxW / $w, $maxH / $h);
                $nw = max(1, (int) round($w * $ratio));
                $nh = max(1, (int) round($h * $ratio));
                $dst = imagecreatetruecolor($nw, $nh);
                if ($dst) {
                    $white = imagecolorallocate($dst, 255, 255, 255);
                    imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
                    imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    imagedestroy($im);
                    $im = $dst;
                    $w = $nw;
                    $h = $nh;
                }
            }
            ob_start();
            imagejpeg($im, null, 84);
            $jpg = (string) ob_get_clean();
            imagedestroy($im);
            if ($jpg !== '') {
                return ['data' => $jpg, 'w' => $w, 'h' => $h];
            }
        }
        return self::jpegRaw($raw);
    }

    /** @return array{data:string,w:int,h:int}|null */
    private static function jpegRaw(string $raw): ?array
    {
        if (strlen($raw) < 4 || $raw[0] !== "\xFF" || $raw[1] !== "\xD8") {
            return null;
        }
        $len = strlen($raw);
        $i = 2;
        $w = 0;
        $h = 0;
        while ($i + 8 < $len) {
            if ($raw[$i] !== "\xFF") {
                $i++;
                continue;
            }
            $marker = ord($raw[$i + 1]);
            if ($marker === 0xD8 || $marker === 0xD9) {
                $i += 2;
                continue;
            }
            if ($i + 3 >= $len) {
                break;
            }
            $seg = (ord($raw[$i + 2]) << 8) + ord($raw[$i + 3]);
            if (($marker >= 0xC0 && $marker <= 0xC3) || ($marker >= 0xC5 && $marker <= 0xC7) || ($marker >= 0xC9 && $marker <= 0xCB) || ($marker >= 0xCD && $marker <= 0xCF)) {
                $h = (ord($raw[$i + 5]) << 8) + ord($raw[$i + 6]);
                $w = (ord($raw[$i + 7]) << 8) + ord($raw[$i + 8]);
                break;
            }
            if ($seg < 2) {
                break;
            }
            $i += 2 + $seg;
        }
        if ($w < 1 || $h < 1) {
            return null;
        }
        return ['data' => $raw, 'w' => $w, 'h' => $h];
    }

    private static function coverImage(string $name, int $iw, int $ih, float $x, float $y, float $boxW, float $boxH): string
    {
        if ($iw < 1 || $ih < 1) {
            return '';
        }
        $scale = max($boxW / $iw, $boxH / $ih);
        $dw = $iw * $scale;
        $dh = $ih * $scale;
        $dx = $x - ($dw - $boxW) / 2;
        $dy = $y - ($dh - $boxH) / 2;
        return "q\n" . self::n($x) . ' ' . self::n($y) . ' ' . self::n($boxW) . ' ' . self::n($boxH) . " re W n\n"
            . self::n($dw) . ' 0 0 ' . self::n($dh) . ' ' . self::n($dx) . ' ' . self::n($dy) . ' cm ' . $name . " Do\nQ\n";
    }

    private static function fitImage(string $name, int $iw, int $ih, float $x, float $y, float $boxW, float $boxH): string
    {
        if ($iw < 1 || $ih < 1) {
            return '';
        }
        $scale = min($boxW / $iw, $boxH / $ih);
        $dw = $iw * $scale;
        $dh = $ih * $scale;
        $dx = $x + ($boxW - $dw) / 2;
        $dy = $y + ($boxH - $dh) / 2;
        return 'q ' . self::n($dw) . ' 0 0 ' . self::n($dh) . ' ' . self::n($dx) . ' ' . self::n($dy) . ' cm ' . $name . " Do Q\n";
    }

    /** @return array{data:string,w:int,h:int}|null */
    private static function qrReliable(string $url): ?array
    {
        try {
            $qrFile = __DIR__ . '/PfQr.php';
            if (is_file($qrFile)) {
                require_once $qrFile;
                if (class_exists('PfQr', false)) {
                    $matrix = PfQr::matrix($url);
                    $img = self::qrToJpeg($matrix, 8);
                    if ($img) {
                        return $img;
                    }
                }
            }
        } catch (Throwable $e) {
        }
        return null;
    }

    /** @return array{data:string,w:int,h:int}|null */
    private static function qrFromTcpdf(string $url): ?array
    {
        $loaded = false;
        foreach ([
            dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf.php',
            dirname(__DIR__) . '/formulaire-bourse/vendor/tecnickcom/tcpdf/tcpdf.php',
        ] as $file) {
            if (!is_file($file)) {
                continue;
            }
            require_once $file;
            $bar = dirname($file) . '/tcpdf_barcodes_2d.php';
            if (is_file($bar)) {
                require_once $bar;
            }
            $loaded = true;
            break;
        }
        if (!$loaded || !class_exists('TCPDF2DBarcode', false)) {
            return null;
        }
        try {
            $qr = new TCPDF2DBarcode($url, 'QRCODE,M');
            $png = $qr->getBarcodePngData(8, 8, [0, 0, 0]);
            if (!is_string($png) || $png === '') {
                return null;
            }
            return self::binToJpeg($png);
        } catch (Throwable $e) {
            return null;
        }
    }

    /** @return array{data:string,w:int,h:int}|null */
    private static function pngToJpeg(string $apiUrl): ?array
    {
        $ctx = stream_context_create(['http' => ['timeout' => 8], 'https' => ['timeout' => 8]]);
        $bin = @file_get_contents($apiUrl, false, $ctx);
        if (!is_string($bin) || $bin === '') {
            return null;
        }
        return self::binToJpeg($bin);
    }

    /** @return array{data:string,w:int,h:int}|null */
    private static function binToJpeg(string $bin): ?array
    {
        if (function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring($bin);
            if ($im) {
                $w = imagesx($im);
                $h = imagesy($im);
                $bg = imagecreatetruecolor($w, $h);
                if ($bg) {
                    $white = imagecolorallocate($bg, 255, 255, 255);
                    imagefilledrectangle($bg, 0, 0, $w, $h, $white);
                    imagecopy($bg, $im, 0, 0, 0, 0, $w, $h);
                    imagedestroy($im);
                    $im = $bg;
                }
                ob_start();
                imagejpeg($im, null, 92);
                $jpg = (string) ob_get_clean();
                imagedestroy($im);
                if ($jpg !== '') {
                    return ['data' => $jpg, 'w' => $w, 'h' => $h];
                }
            }
        }
        return self::jpegRaw($bin);
    }

    /**
     * @param list<list<int>> $matrix
     * @return array{data:string,w:int,h:int}|null
     */
    private static function qrToJpeg(array $matrix, int $scale = 10): ?array
    {
        if (!function_exists('imagecreatetruecolor') || count($matrix) < 8) {
            return null;
        }
        $n = count($matrix);
        $px = $n * $scale;
        $im = imagecreatetruecolor($px, $px);
        if (!$im) {
            return null;
        }
        $white = imagecolorallocate($im, 255, 255, 255);
        $black = imagecolorallocate($im, 0, 0, 0);
        imagefilledrectangle($im, 0, 0, $px, $px, $white);
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if (empty($matrix[$r][$c])) {
                    continue;
                }
                imagefilledrectangle($im, $c * $scale, $r * $scale, ($c + 1) * $scale - 1, ($r + 1) * $scale - 1, $black);
            }
        }
        ob_start();
        imagejpeg($im, null, 92);
        $jpg = (string) ob_get_clean();
        imagedestroy($im);
        if ($jpg === '') {
            return null;
        }
        return ['data' => $jpg, 'w' => $px, 'h' => $px];
    }

    /** @return array{data:string,w:int,h:int}|null */
    private static function qrFromApi(string $url): ?array
    {
        $api = 'https://api.qrserver.com/v1/create-qr-code/?size=240x240&ecc=M&data=' . rawurlencode($url);
        $bin = @file_get_contents($api);
        if (!is_string($bin) || $bin === '') {
            return null;
        }
        if (function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring($bin);
            if ($im) {
                $w = imagesx($im);
                $h = imagesy($im);
                $bg = imagecreatetruecolor($w, $h);
                if ($bg) {
                    $white = imagecolorallocate($bg, 255, 255, 255);
                    imagefilledrectangle($bg, 0, 0, $w, $h, $white);
                    imagecopy($bg, $im, 0, 0, 0, 0, $w, $h);
                    imagedestroy($im);
                    $im = $bg;
                }
                ob_start();
                imagejpeg($im, null, 92);
                $jpg = (string) ob_get_clean();
                imagedestroy($im);
                if ($jpg !== '') {
                    return ['data' => $jpg, 'w' => $w, 'h' => $h];
                }
            }
        }
        return self::jpegRaw($bin);
    }

    /** @param array{data:string,w:int,h:int}|null $logo @param array{data:string,w:int,h:int}|null $photo @param array{data:string,w:int,h:int}|null $qrImg */
    private static function render(string $stream, ?array $logo, ?array $photo, ?array $qrImg = null): string
    {
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $fontId = 5;
        $boldId = 6;
        $timesId = 7;
        $timesBoldId = 8;
        $next = 9;
        $logoId = 0;
        $photoId = 0;
        $qrId = 0;
        if ($logo) {
            $logoId = $next++;
        }
        if ($photo) {
            $photoId = $next++;
        }
        if ($qrImg) {
            $qrId = $next++;
        }
        $xobj = '';
        if ($logoId || $photoId || $qrId) {
            $xobj = ' /XObject <<';
            if ($logoId) {
                $xobj .= ' /Im1 ' . $logoId . ' 0 R';
            }
            if ($photoId) {
                $xobj .= ' /Im2 ' . $photoId . ' 0 R';
            }
            if ($qrId) {
                $xobj .= ' /Im3 ' . $qrId . ' 0 R';
            }
            $xobj .= ' >>';
        }
        $objs[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objs[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 '
            . $fontId . ' 0 R /F2 ' . $boldId . ' 0 R /F3 ' . $timesId . ' 0 R /F4 ' . $timesBoldId . ' 0 R >>' . $xobj . ' >> /Contents 4 0 R >>';
        $objs[4] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        $objs[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[6] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objs[7] = '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>';
        $objs[8] = '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold /Encoding /WinAnsiEncoding >>';
        if ($logo && $logoId) {
            $objs[$logoId] = '<< /Type /XObject /Subtype /Image /Width ' . $logo['w'] . ' /Height ' . $logo['h']
                . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($logo['data'])
                . " >>\nstream\n" . $logo['data'] . "\nendstream";
        }
        if ($photo && $photoId) {
            $objs[$photoId] = '<< /Type /XObject /Subtype /Image /Width ' . $photo['w'] . ' /Height ' . $photo['h']
                . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($photo['data'])
                . " >>\nstream\n" . $photo['data'] . "\nendstream";
        }
        if ($qrImg && $qrId) {
            $objs[$qrId] = '<< /Type /XObject /Subtype /Image /Width ' . $qrImg['w'] . ' /Height ' . $qrImg['h']
                . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($qrImg['data'])
                . " >>\nstream\n" . $qrImg['data'] . "\nendstream";
        }
        ksort($objs, SORT_NUMERIC);
        $out = "%PDF-1.4\n";
        $xref = [0];
        foreach ($objs as $id => $body) {
            $xref[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $maxId = (int) max(array_keys($objs));
        $startxref = strlen($out);
        $out .= "xref\n0 " . ($maxId + 1) . "\n";
        $out .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $out .= sprintf("%010d 00000 n \n", $xref[$i] ?? 0);
        }
        $out .= "trailer << /Size " . ($maxId + 1) . " /Root 1 0 R >>\nstartxref\n" . $startxref . "\n%%EOF";
        return $out;
    }

    private static function latin(string $s): string
    {
        $latin = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        if (!is_string($latin) || $latin === '') {
            $latin = preg_replace('/[^\x20-\x7E]/', '?', $s) ?? $s;
        }
        return $latin;
    }

    /** @return list<string> */
    private static function wrap(string $text, int $width): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if ($text === '') {
            return ['-'];
        }
        $words = explode(' ', $text);
        $lines = [];
        $cur = '';
        foreach ($words as $w) {
            $try = $cur === '' ? $w : ($cur . ' ' . $w);
            if (strlen($try) > $width && $cur !== '') {
                $lines[] = $cur;
                $cur = $w;
            } else {
                $cur = $try;
            }
        }
        if ($cur !== '') {
            $lines[] = $cur;
        }
        return $lines ?: ['-'];
    }

    private static function esc(string $s): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    private static function n(float $n): string
    {
        return rtrim(rtrim(sprintf('%.2f', $n), '0'), '.');
    }
}
