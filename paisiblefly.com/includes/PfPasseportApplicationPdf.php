<?php
/**
 * PDF « Demande de e-passeport / Application_code »
 * Page 1 = note de perception (KI + date d’émission)
 * Page 2 = formulaire officiel (données client)
 *
 * Généré à la soumission PB/PP/PS (stocké admin, pas d’e-mail).
 * Finalisé + envoyé au client quand admin enregistre le KI et active « Validé statut ».
 */

class PfPasseportApplicationPdf
{
    public const TEMPLATE_PAGE1 = 'Application_code.pdf';
    public const TEMPLATE_PAGE2 = 'Formulaire_passeport.pdf';

    public static function rootDir(): string
    {
        return dirname(__DIR__);
    }

    public static function resolveTemplate(string $name): ?string
    {
        foreach ([
            self::rootDir() . '/templates/' . $name,
            self::rootDir() . '/' . $name,
        ] as $p) {
            if (is_file($p)) {
                return $p;
            }
        }
        return null;
    }

    /** @param array<string,mixed> $data */
    public static function generateDraft(array $data, string $code): string
    {
        return self::build($data, $code, '', '', false);
    }

    /** @param array<string,mixed> $data */
    public static function generateFinal(array $data, string $code, string $codeKi, string $dateEmissionIso): string
    {
        $dateFr = self::formatEmissionDate($dateEmissionIso);
        return self::build($data, $code, $codeKi, $dateFr, true);
    }

    public static function formatEmissionDate(string $isoOrFr): string
    {
        $s = trim($isoOrFr);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return $m[3] . ' /  ' . $m[2] . '  / ' . $m[1];
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $s, $m)) {
            return $m[1] . ' /  ' . $m[2] . '  / ' . $m[3];
        }
        try {
            $dt = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));
            if ($s !== '') {
                $dt = new DateTime($s, new DateTimeZone('Africa/Kinshasa'));
            }
            return $dt->format('d') . ' /  ' . $dt->format('m') . '  / ' . $dt->format('Y');
        } catch (Throwable $e) {
            $dt = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));
            return $dt->format('d') . ' /  ' . $dt->format('m') . '  / ' . $dt->format('Y');
        }
    }

    /** @param array<string,mixed> $data */
    private static function build(array $data, string $code, string $codeKi, string $dateFr, bool $final): string
    {
        $outDir = self::outputDirForCode($code);
        if (!is_dir($outDir)) {
            @mkdir($outDir, 0755, true);
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code)) ?: 'DOSSIER';
        $path = $outDir . '/' . $safe . '-application' . ($final ? '-final' : '') . '.pdf';

        $tcpdf = self::rootDir() . '/vendor/tecnickcom/tcpdf/tcpdf.php';
        if (!is_file($tcpdf)) {
            throw new RuntimeException('TCPDF introuvable.');
        }
        require_once $tcpdf;
        self::loadFpdi();
        if (!class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)
            && !class_exists('\\setasign\\Fpdi\\Fpdi', false)) {
            throw new RuntimeException('FPDI introuvable (vendor/setasign/fpdi).');
        }

        $tpl1 = self::resolveTemplate(self::TEMPLATE_PAGE1);
        $tpl2 = self::resolveTemplate(self::TEMPLATE_PAGE2);
        if (!$tpl1) {
            throw new RuntimeException('Placez templates/Application_code.pdf sur le serveur.');
        }

        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)) {
            $pdf = new \setasign\Fpdi\Tcpdf\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        } else {
            $pdf = new \setasign\Fpdi\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        }
        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Paisible Fly – Agency');
        $pdf->SetTitle('Demande de e-passeport — ' . $safe);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);

        /* ——— Page 1 : note de perception ——— */
        $pageCount1 = $pdf->setSourceFile($tpl1);
        $id1 = $pdf->importPage(1);
        $size1 = $pdf->getTemplateSize($id1);
        $w1 = (float) ($size1['width'] ?? 210);
        $h1 = (float) ($size1['height'] ?? 297);
        $pdf->AddPage($size1['orientation'] ?? 'P', [$w1, $h1]);
        $pdf->useTemplate($id1, 0, 0, $w1, $h1);
        self::overlayPage1($pdf, $w1, $h1, $codeKi, $dateFr);

        /* ——— Page 2 : formulaire officiel ——— */
        if ($tpl2 && is_file($tpl2)) {
            $pageCount2 = $pdf->setSourceFile($tpl2);
            $id2 = $pdf->importPage(1);
            $size2 = $pdf->getTemplateSize($id2);
            $w2 = (float) ($size2['width'] ?? 210);
            $h2 = (float) ($size2['height'] ?? 297);
            $pdf->AddPage($size2['orientation'] ?? 'P', [$w2, $h2]);
            $pdf->useTemplate($id2, 0, 0, $w2, $h2);
            self::overlayPage2($pdf, $w2, $h2, $data, $codeKi, $dateFr);
            /* Si le modèle Formulaire a d’autres pages (QR vide…), les joindre */
            for ($i = 2; $i <= $pageCount2; $i++) {
                $idi = $pdf->importPage($i);
                $sizei = $pdf->getTemplateSize($idi);
                $pdf->AddPage($sizei['orientation'] ?? 'P', [$sizei['width'], $sizei['height']]);
                $pdf->useTemplate($idi, 0, 0, $sizei['width'], $sizei['height']);
            }
        } elseif ($pageCount1 >= 2) {
            $pdf->setSourceFile($tpl1);
            $id2 = $pdf->importPage(2);
            $size2 = $pdf->getTemplateSize($id2);
            $pdf->AddPage($size2['orientation'] ?? 'P', [$size2['width'], $size2['height']]);
            $pdf->useTemplate($id2, 0, 0, $size2['width'], $size2['height']);
            self::overlayPage2($pdf, (float) $size2['width'], (float) $size2['height'], $data, $codeKi, $dateFr);
        }

        $pdf->Output($path, 'F');
        if (!is_file($path) || filesize($path) < 50) {
            throw new RuntimeException('Échec écriture PDF Application.');
        }
        return $path;
    }

    /**
     * Page 1 — positions VALIDÉES (ne pas modifier sans demande explicite).
     * Portrait : KI (16,113) · Date (93,117) · police 13 bold
     */
    private static function overlayPage1($pdf, float $w, float $h, string $codeKi, string $dateFr): void
    {
        $pdf->SetTextColor(15, 15, 15);
        $landscape = $w > $h;

        /* KI — positions figées page 1 */
        if ($codeKi !== '') {
            $pdf->SetFont('helvetica', 'B', 13);
            if ($landscape) {
                $pdf->SetXY(14, 98);
                $pdf->Cell(90, 7, $codeKi, 0, 0, 'L');
            } else {
                $pdf->SetXY(16, 113);
                $pdf->Cell(95, 7, $codeKi, 0, 0, 'L');
            }
        }

        /* Date — positions figées page 1 */
        if ($dateFr !== '') {
            $pdf->SetFont('helvetica', 'B', 13);
            if ($landscape) {
                $pdf->SetXY(93, 117);
                $pdf->Cell(80, 7, $dateFr, 0, 0, 'L');
            } else {
                $pdf->SetXY(93, 117);
                $pdf->Cell(80, 7, $dateFr, 0, 0, 'L');
            }
        }
    }

    /**
     * Remplit la page formulaire (3 colonnes).
     * @param array<string,mixed> $data
     */
    private static function overlayPage2($pdf, float $w, float $h, array $data, string $codeKi, string $dateFr): void
    {
        $g = static function (array $d, string ...$keys): string {
            foreach ($keys as $k) {
                $v = trim((string) ($d[$k] ?? ''));
                if ($v !== '') {
                    return $v;
                }
            }
            return '';
        };

        $nom = mb_strtoupper($g($data, 'nom'), 'UTF-8');
        $postnom = mb_strtoupper($g($data, 'post-nom', 'postnom'), 'UTF-8');
        $prenom = mb_strtoupper($g($data, 'prenom'), 'UTF-8');
        $genre = mb_strtoupper($g($data, 'sexe', 'genre'), 'UTF-8');
        $natAct = mb_strtoupper($g($data, 'nationalite-actuelle', 'nationalite_actuelle'), 'UTF-8');
        $natOri = mb_strtoupper($g($data, 'nationalite-origine', 'nationalite_origine'), 'UTF-8');
        $dob = self::fmtDateShort($g($data, 'date-naissance', 'date_naissance'));
        $paysNais = mb_strtoupper($g($data, 'pays-naissance', 'pays_naissance'), 'UTF-8');
        $lieuNais = mb_strtoupper($g($data, 'lieu-naissance', 'lieu_naissance'), 'UTF-8');
        $etat = mb_strtoupper($g($data, 'etat-civil', 'etat_civil'), 'UTF-8');
        $prof = mb_strtoupper($g($data, 'profession'), 'UTF-8');
        $ethnie = mb_strtoupper($g($data, 'groupe-ethique', 'groupe-ethnique', 'groupe_ethique'), 'UTF-8');
        $taille = $g($data, 'taille', 'taille-cm', 'taille_cm');
        $yeux = mb_strtoupper($g($data, 'couleur-yeux', 'couleur_yeux'), 'UTF-8');
        $signe = mb_strtoupper($g($data, 'signes-particuliers', 'signe-particulier', 'signes_particuliers'), 'UTF-8');
        $paysOri = mb_strtoupper($g($data, 'pays-origine', 'pays_origine'), 'UTF-8');
        $prov = mb_strtoupper($g($data, 'province', 'province-origine', 'province_origine'), 'UTF-8');
        $terr = mb_strtoupper($g($data, 'territoire', 'territoire-origine', 'territoire_origine'), 'UTF-8');
        $secteur = mb_strtoupper($g($data, 'secteur', 'secteur-origine', 'commune-origine'), 'UTF-8');
        $pereNom = mb_strtoupper($g($data, 'pere-nom', 'pere_nom'), 'UTF-8');
        $perePost = mb_strtoupper($g($data, 'pere-postnom', 'pere_postnom'), 'UTF-8');
        $perePre = mb_strtoupper($g($data, 'pere-prenom', 'pere_prenom'), 'UTF-8');
        $mereNom = mb_strtoupper($g($data, 'mere-nom', 'mere_nom'), 'UTF-8');
        $merePost = mb_strtoupper($g($data, 'mere-postnom', 'mere_postnom'), 'UTF-8');
        $merePre = mb_strtoupper($g($data, 'mere-prenom', 'mere_prenom'), 'UTF-8');
        $adresse = mb_strtoupper($g($data, 'adresse', 'adresse-residence', 'adresse_residence'), 'UTF-8');
        $paysRes = mb_strtoupper($g($data, 'pays-residence', 'pays_residence'), 'UTF-8');
        $email = $g($data, 'contact-email', 'email');
        $tel = $g($data, 'telephone', 'contact-telephone');

        /* Colonnes approximatives du modèle (A4 portrait) */
        $x1 = 38;  /* valeurs col. gauche */
        $x2 = 95;  /* centre */
        $x3 = 152; /* droite */
        $y0 = 68;  /* première ligne de champs */
        $dy = 7.15;

        $pdf->SetTextColor(20, 20, 20);
        $pdf->SetFont('helvetica', 'B', 9.5);

        $put = static function ($pdf, float $x, float $y, string $text, float $maxW = 48): void {
            if ($text === '') {
                return;
            }
            $text = self::shortenCountry($text);
            $pdf->SetXY($x, $y);
            $pdf->Cell($maxW, 5, self::clip($text, 36), 0, 0, 'L');
        };

        /* Ligne 1 : Nom | Postnom | Prénom */
        $put($pdf, 17, 75, $nom);       /* Nom : figé */
        $put($pdf, 116, 76, $postnom);  /* Post-nom : +1 droite */
        $put($pdf, 207, 75, $prenom, 28); /* Prénom : +5 droite, +1 haut */
        /* Genre | Nat. actuelle | Nat. origine */
        $put($pdf, 21, 85.15, $genre);     /* Genre : +1 bas */
        $put($pdf, 104, 86.15, $natAct);   /* Nat. actuelle : +1 gauche */
        $put($pdf, 193, 86.15, $natOri);   /* Nat. origine : +1 droite */
        /* DOB | Pays naiss. | Lieu naiss. */
        $pdf->SetFont('helvetica', 'B', 10);
        $put($pdf, 38, 93.3, $dob);        /* Date naiss. : +2 haut, taille 10 */
        $pdf->SetFont('helvetica', 'B', 9.5);
        $put($pdf, 101, 95.3, $paysNais);  /* Pays naiss. : +1 droite */
        $put($pdf, 222, 95.3, $lieuNais, 28); /* Lieu naiss. : +15 droite */
        /* État civil | Profession | Ethnie */
        $put($pdf, 23, 103.45, $etat);         /* État civil : +1 haut */
        $put($pdf, 113, 104.45, $prof);        /* Profession : +15 bas, +18 droite */
        $put($pdf, 217, 104.45, $ethnie);      /* Groupe ethnique : +15 haut, +5 droite */
        /* Taille | Yeux | Signes */
        $put($pdf, 38, 113.6, $taille !== '' ? $taille . ' cm' : ''); /* Taille : figé */
        $put($pdf, 110, 113.6, $yeux);         /* Couleur yeux : figé */
        $put($pdf, 212, 113.6, $signe, 52);    /* Signe particulier : +10 droite */
        /* Pays ori. | Province | Territoire */
        $put($pdf, 38, 123.75, $paysOri);      /* Pays d'origine : +20 bas */
        $put($pdf, 80, 123.75, $prov);         /* Province : +5 bas */
        $put($pdf, 152, 124.75, $terr);        /* Territoire : +1 haut */
        /* Secteur */
        $put($pdf, 217, 123.68, $secteur, 52); /* Secteur : +1 bas, +15 droite */
        /* Père */
        $put($pdf, 38, 132.48, $pereNom);      /* Nom père : figé */
        $put($pdf, 130, 132.48, $perePost);    /* Postnom père : +5 droite */
        $put($pdf, 232, 132.48, $perePre, 28); /* Prénom père : figé */
        /* Mère */
        $put($pdf, 38, 141.63, $mereNom);      /* Nom mère : figé */
        $put($pdf, 140, 141.63, $merePost);    /* Postnom mère : figé */
        $put($pdf, 227, 141.63, $merePre, 28); /* Prénom mère : +10 droite */
        /* Adresse | Pays résidence | Email | Téléphone */
        $pdf->SetFont('helvetica', 'B', 8);
        $put($pdf, 11, 153.78, $adresse, 55);   /* Adresse : taille 8 */
        $pdf->SetFont('helvetica', 'B', 9.5);
        $put($pdf, 99, 153.78, $paysRes);       /* Pays rés. : figé */
        $put($pdf, 152, 154.78, $email, 52);    /* Email : figé */
        $put($pdf, 227, 153.78, $tel, 40);      /* Téléphone : figé */

        /* Pied : KI horizontal au-dessus « CODE QR PERSONNEL » + date d’émission */
        $pdf->SetFont('helvetica', 'B', 9);
        if ($codeKi !== '') {
            $pdf->SetXY(18, 248);
            $pdf->Cell(55, 5, $codeKi, 0, 0, 'L');
        }
        if ($dateFr !== '') {
            $pdf->SetXY(78, 248);
            $pdf->Cell(55, 5, $dateFr, 0, 0, 'C');
        }
    }

    private static function clip(string $text, int $maxChars): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if (mb_strlen($text, 'UTF-8') <= $maxChars) {
            return $text;
        }
        return mb_substr($text, 0, $maxChars - 1, 'UTF-8') . '…';
    }

    /** Abrège « République Démocratique du Congo » → RD. Congo (économie d’espace). */
    private static function shortenCountry(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $repl = preg_replace(
            '/\bR[EÉ]PUBLIQUE\s+D[EÉ]MOCRATIQUE\s+(DU\s+)?CONGO\b/iu',
            'RD. Congo',
            $text
        );
        return is_string($repl) ? $repl : $text;
    }

    private static function fmtDateShort(string $raw): string
    {
        $s = trim($raw);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return $m[3] . '/' . $m[2] . '/' . $m[1];
        }
        return $s;
    }

    private static function outputDirForCode(string $code): string
    {
        $code = strtoupper(trim($code));
        $prefix = substr($code, 0, 2);
        $map = [
            'PB' => 'PfPasseportBasicStore',
            'PS' => 'PfPasseportStandardStore',
            'PP' => 'PfPasseportPremiumStore',
        ];
        $class = $map[$prefix] ?? null;
        if ($class) {
            $file = __DIR__ . '/' . $class . '.php';
            if (!class_exists($class, false) && is_file($file)) {
                require_once $file;
            }
            if (class_exists($class, false) && method_exists($class, 'dataDir')) {
                $dir = $class::dataDir() . '/pdf';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                return $dir;
            }
        }
        $dir = self::rootDir() . '/generated/passeport-application';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    private static function loadFpdi(): void
    {
        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)
            || class_exists('\\setasign\\Fpdi\\Fpdi', false)) {
            return;
        }
        foreach ([
            self::rootDir() . '/vendor/setasign/fpdi',
            dirname(self::rootDir()) . '/vendor/setasign/fpdi',
        ] as $base) {
            $auto = $base . '/autoload.php';
            if (!is_file($auto)) {
                continue;
            }
            require_once $auto;
            if (@class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', true)) {
                return;
            }
            $tcpdfFpdi = $base . '/Tcpdf/Fpdi.php';
            if (is_file($tcpdfFpdi)) {
                require_once $tcpdfFpdi;
                return;
            }
        }
    }
}
