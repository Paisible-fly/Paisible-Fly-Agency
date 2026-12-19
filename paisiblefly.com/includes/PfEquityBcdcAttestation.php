<?php
/**
 * Attestation de paiement Equity BCDC — overlay sur templates/Attestation_EquityBCDC.pdf
 * + e-mail client (pièce jointe PDF).
 */

class PfEquityBcdcAttestation
{
    public const TEMPLATE_NAME = 'Attestation_EquityBCDC.pdf';
    public const USERS_URL = 'https://paisiblefly.com/utilisateurs';
    public const TITRE_COMPTE = '27421600';
    public const MONTANT = 'USD 75,00 (DOLLARS AMERICAINS soixante-quinze)';

    public static function rootDir(): string
    {
        return dirname(__DIR__);
    }

    public static function resolveTemplate(): ?string
    {
        $candidates = [
            self::rootDir() . '/templates/' . self::TEMPLATE_NAME,
            self::rootDir() . '/' . self::TEMPLATE_NAME,
            self::rootDir() . '/assets/' . self::TEMPLATE_NAME,
        ];
        foreach ($candidates as $p) {
            if (is_file($p)) {
                return $p;
            }
        }
        return null;
    }

    public static function generatedDir(): string
    {
        $dir = self::rootDir() . '/generated/bcdc';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** Kinshasa → KINSHASA SIEGE ; Lubumbashi → LUBUMBASHI ; Kolwezi → KOLWEZI */
    public static function agenceLabel(string $faitA): string
    {
        $s = mb_strtolower(trim($faitA), 'UTF-8');
        if (strpos($s, 'kinshasa') !== false) {
            return 'KINSHASA SIEGE';
        }
        if (strpos($s, 'lubumbashi') !== false) {
            return 'LUBUMBASHI';
        }
        if (strpos($s, 'kolwezi') !== false) {
            return 'KOLWEZI';
        }
        $clean = preg_replace('/,\s*le\s*$/iu', '', trim($faitA));
        return mb_strtoupper(trim((string) $clean), 'UTF-8');
    }

    /** Ligne « Fait à {ville}, le {date} » */
    public static function lieuDateLine(string $faitA, string $dateFr): string
    {
        $ville = trim($faitA);
        $ville = preg_replace('/,\s*le\s*$/iu', '', $ville);
        $ville = trim((string) $ville, " \t,");
        if ($ville === '') {
            $ville = 'Kinshasa';
        }
        return 'Fait à ' . $ville . ', le ' . $dateFr;
    }

    public static function formatDateFr(string $isoOrFr): string
    {
        $s = trim($isoOrFr);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return $m[3] . '/' . $m[2] . '/' . $m[1];
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $s)) {
            return $s;
        }
        try {
            $dt = new DateTime($s, new DateTimeZone('Africa/Kinshasa'));
            return $dt->format('d/m/Y');
        } catch (Throwable $e) {
            return $s !== '' ? $s : date('d/m/Y');
        }
    }

    /** Date ISO anglaise YYYY-MM-DD (pour contenu QR) */
    public static function formatDateEn(string $isoOrFr): string
    {
        $s = trim($isoOrFr);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $s, $m)) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        try {
            $dt = new DateTime($s, new DateTimeZone('Africa/Kinshasa'));
            return $dt->format('Y-m-d');
        } catch (Throwable $e) {
            return date('Y-m-d');
        }
    }

    /** Texte scanné du QR : NOM 75 USD, KI… - YYYY-MM-DD */
    public static function qrScanText(string $nomMaj, string $codeKi, string $dateEn): string
    {
        $nom = trim(preg_replace('/\s+/', ' ', $nomMaj));
        $ki = trim($codeKi);
        return $nom . ' 75 USD, ' . $ki . ' - ' . $dateEn;
    }

    public static function bodyText(string $agence, string $dateFr, string $nomMaj, string $codeKi): string
    {
        return 'EQUITY BANQUE COMMERCIALE DU CONGO SA, Agence de ' . $agence
            . ', atteste avoir encaissé en date du ' . $dateFr
            . ' d\'ordre de ' . $nomMaj
            . ', la somme de ' . self::MONTANT
            . ' en paiement de la déclaration/Versement n° ' . $codeKi
            . ' du ' . $dateFr
            . ' au titre de ' . self::TITRE_COMPTE . '.';
    }

    /**
     * @return array{path:string,filename:string,sig_id:string}
     */
    public static function generatePdf(array $payload): array
    {
        $template = self::resolveTemplate();
        if (!$template) {
            throw new RuntimeException(
                'Modèle introuvable. Placez Attestation_EquityBCDC.pdf dans public_html/templates/'
            );
        }

        $tcpdf = self::rootDir() . '/vendor/tecnickcom/tcpdf/tcpdf.php';
        if (!is_file($tcpdf)) {
            throw new RuntimeException('TCPDF introuvable (vendor/tecnickcom/tcpdf).');
        }
        require_once $tcpdf;
        self::loadFpdi();
        if (!class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)
            && !class_exists('\\setasign\\Fpdi\\Fpdi', false)) {
            throw new RuntimeException('FPDI introuvable (vendor/setasign/fpdi).');
        }

        $dossier = strtoupper(trim((string) ($payload['dossier'] ?? '')));
        $bankCode = trim((string) ($payload['bank_code'] ?? ''));
        $codeKi = trim((string) ($payload['code_ki'] ?? ''));
        $faitA = trim((string) ($payload['fait_a'] ?? ''));
        $dateFr = self::formatDateFr((string) ($payload['date'] ?? ''));
        $nomMaj = mb_strtoupper(trim((string) ($payload['nom_complet'] ?? '')), 'UTF-8');
        if ($nomMaj === '' || $nomMaj === '—') {
            $nomMaj = 'CLIENT';
        }
        if ($bankCode === '') {
            throw new RuntimeException('Code banque manquant.');
        }
        if ($codeKi === '') {
            throw new RuntimeException('Code KI manquant.');
        }
        if ($faitA === '') {
            throw new RuntimeException('Lieu « Fait à » manquant.');
        }

        $agence = self::agenceLabel($faitA);
        $lieuLine = self::lieuDateLine($faitA, $dateFr);
        $dateEn = self::formatDateEn((string) ($payload['date'] ?? ''));
        $body = self::bodyText($agence, $dateFr, $nomMaj, $codeKi);
        $sigId = self::uniqueSigId($dossier, $bankCode, $codeKi);
        $sigPath = self::createSignaturePng($sigId, $nomMaj);

        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)) {
            $pdf = new \setasign\Fpdi\Tcpdf\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        } else {
            $pdf = new \setasign\Fpdi\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        }
        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Equity BCDC / Paisible Fly');
        $pdf->SetTitle('Attestation de paiement — ' . $dossier);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);

        $pdf->setSourceFile($template);
        $tplId = $pdf->importPage(1);
        $size = $pdf->getTemplateSize($tplId);
        $w = (float) ($size['width'] ?? 210);
        $h = (float) ($size['height'] ?? 297);
        $pdf->AddPage($size['orientation'] ?? 'P', [$w, $h]);
        $pdf->useTemplate($tplId, 0, 0, $w, $h);

        /* Masquer placeholders | et QR du modèle vierge */
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(95, 92, 20, 12, 'F');
        $pdf->Rect(88, 198, 34, 14, 'F');

        /* Code en haut à droite — un peu à gauche, taille 10 */
        $pdf->SetTextColor(20, 20, 20);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY($w - 112, 26);
        $pdf->Cell(90, 6, $bankCode, 0, 0, 'R');

        /* Corps du texte — descendu de 2 cm, taille 13 */
        $pdf->SetFont('times', '', 13);
        $pdf->SetXY(24, 98);
        $pdf->MultiCell($w - 48, 7.0, $body, 0, 'J', false, 1);

        /* Fait à + lieu + date — un peu à gauche */
        $pdf->SetFont('helvetica', '', 11);
        $pdf->SetXY(44, 168);
        $pdf->Cell($w - 66, 7, $lieuLine, 0, 0, 'R');

        /* QR un peu plus bas + contenu scannable */
        try {
            $qrPayload = self::qrScanText($nomMaj, $codeKi, $dateEn);
            $pdf->write2DBarcode($qrPayload, 'QRCODE,M', ($w - 32) / 2, 200, 32, 32, [
                'border' => 0,
                'padding' => 1,
                'fgcolor' => [20, 20, 20],
                'bgcolor' => [255, 255, 255],
            ], 'N');
        } catch (Throwable $e) {
            /* ignore QR si indisponible */
        }

        /* Signature unique — bas droite, à côté du cachet */
        if ($sigPath && is_file($sigPath)) {
            $pdf->Image($sigPath, 138, 218, 54, 24, 'PNG', '', '', false, 300, '', false, false, 0, false);
        }

        $safeDos = preg_replace('/[^A-Z0-9\-]/', '', $dossier) ?: 'DOSSIER';
        $filename = 'Attestation_EquityBCDC_' . $safeDos . '_' . date('YmdHis') . '.pdf';
        $outPath = self::generatedDir() . '/' . $filename;
        ob_start();
        $pdf->Output($outPath, 'F');
        ob_end_clean();

        if ($sigPath && is_file($sigPath)) {
            @unlink($sigPath);
        }
        if (!is_file($outPath)) {
            throw new RuntimeException('Échec écriture PDF attestation.');
        }

        return [
            'path' => $outPath,
            'filename' => $filename,
            'sig_id' => $sigId,
        ];
    }

    private static function uniqueSigId(string $dossier, string $bankCode, string $codeKi): string
    {
        $entropy = microtime(true) . '|' . (
            function_exists('random_bytes') ? bin2hex(random_bytes(16)) : (uniqid('', true) . mt_rand())
        );
        return hash('sha256', $dossier . '|' . $bankCode . '|' . $codeKi . '|' . $entropy);
    }

    /** Signature d’entreprise élégante — unique à chaque envoi (jamais un nom de personne) */
    private static function createSignaturePng(string $sigId, string $hintName = ''): string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return '';
        }
        unset($hintName);
        $w = 900;
        $h = 320;
        $im = imagecreatetruecolor($w, $h);
        imagesavealpha($im, true);
        $transparent = imagecolorallocatealpha($im, 0, 0, 0, 127);
        imagefill($im, 0, 0, $transparent);

        /* Seed fort : chaque envoi = morphologie différente */
        $seedHex = hash('sha256', $sigId . '|' . microtime(true) . '|' . mt_rand());
        $seed = abs(hexdec(substr($seedHex, 0, 8)));
        mt_srand($seed);

        $variant = $seed % 6;
        $inkPalette = [
            [18, 48, 118],
            [12, 58, 140],
            [22, 42, 105],
            [10, 55, 128],
            [28, 50, 112],
            [14, 62, 135],
        ];
        $ink = $inkPalette[$variant];
        $baseY = 145.0 + mt_rand(-18, 18);
        $x0 = 36.0 + mt_rand(0, 28);
        $span = 480 + mt_rand(0, 120);
        $amp1 = 28 + mt_rand(8, 28);
        $amp2 = 10 + mt_rand(4, 18);
        $freq1 = 1.05 + (mt_rand(0, 40) / 100);
        $freq2 = 2.1 + (mt_rand(0, 50) / 100);
        $phase = (mt_rand(0, 62) / 10);

        /* Trait principal fluide (signature autorisée) */
        $main = [];
        $len = 14 + mt_rand(0, 4);
        for ($i = 0; $i < $len; $i++) {
            $t = $i / max(1, $len - 1);
            $wave = sin($t * M_PI * $freq1 + $phase) * $amp1
                + sin($t * M_PI * $freq2 + $phase * 0.6) * $amp2
                + (($variant % 2) ? cos($t * M_PI * 0.8) * 6 : 0);
            $main[] = [
                $x0 + $t * $span + sin($t * 8 + $variant) * 3,
                $baseY + $wave,
            ];
        }
        self::drawBezierPolyline($im, $main, $ink, 2.9 + ($variant * 0.12));

        /* Boucles d’autorité (nombre et forme selon variant) */
        $loops = 2 + ($variant % 3);
        $lx = $x0 + 50 + mt_rand(0, 60);
        for ($L = 0; $L < $loops; $L++) {
            $hgt = 26 + mt_rand(8, 26);
            $wid = 28 + mt_rand(10, 28);
            $dir = ($L + $variant) % 2 === 0 ? 1 : -1;
            self::drawBezierPolyline($im, [
                [$lx, $baseY + 8 * $dir],
                [$lx + $wid * 0.35, $baseY - $hgt * $dir],
                [$lx + $wid * 0.85, $baseY - $hgt * 0.25 * $dir],
                [$lx + $wid * 0.4, $baseY + ($hgt * 0.45) * $dir],
                [$lx + $wid * 1.05, $baseY - 4 * $dir],
            ], $ink, 2.2 + ($L * 0.12));
            $lx += $wid + 18 + mt_rand(4, 22);
        }

        /* Soulignement élégant */
        $fx = $x0 + 220 + mt_rand(0, 80);
        $fy = $baseY + 26 + mt_rand(0, 10);
        self::drawBezierPolyline($im, [
            [$fx, $fy],
            [$fx + 40, $fy + 10 + ($variant % 3)],
            [$fx + 95, $fy - 4],
            [$fx + 150, $fy + 8],
            [$fx + 210 + mt_rand(0, 40), $fy - 2],
        ], $ink, 1.75);

        /* Paraphe finale (style corporate) — position unique */
        $sx = $w - 210 - mt_rand(0, 40);
        $sy = $baseY - 8 + mt_rand(-20, 16);
        if ($variant < 3) {
            self::drawBezierPolyline($im, [
                [$sx, $sy + 22],
                [$sx + 10, $sy - 42],
                [$sx + 42, $sy - 18],
                [$sx + 14, $sy + 2],
                [$sx + 48, $sy + 16],
                [$sx + 70, $sy - 8],
            ], $ink, 2.45);
            self::drawBezierPolyline($im, [
                [$sx + 78, $sy + 18],
                [$sx + 88, $sy - 38],
                [$sx + 120, $sy - 12],
                [$sx + 92, $sy + 4],
                [$sx + 128, $sy + 14],
            ], $ink, 2.3);
        } else {
            self::drawBezierPolyline($im, [
                [$sx + 10, $sy + 16],
                [$sx + 30, $sy - 36],
                [$sx + 70, $sy - 6],
                [$sx + 40, $sy + 20],
                [$sx + 95, $sy - 14],
                [$sx + 130, $sy + 10],
            ], $ink, 2.55);
        }

        /* Petite boucle cachet */
        $px = $w - 78 - mt_rand(0, 20);
        $py = 52 + mt_rand(0, 28);
        $rx = 20 + mt_rand(0, 10);
        $ry = 12 + mt_rand(0, 8);
        $arc = [];
        $a0 = 180 + mt_rand(0, 30);
        $a1 = $a0 + 170 + mt_rand(0, 40);
        for ($a = $a0; $a <= $a1; $a += 8) {
            $rad = deg2rad($a);
            $arc[] = [$px + cos($rad) * $rx, $py + sin($rad) * $ry];
        }
        self::drawBezierPolyline($im, $arc, $ink, 2.05);

        $path = self::generatedDir() . '/sig_' . preg_replace('/[^a-f0-9]/', '', $sigId) . '_' . substr($seedHex, 8, 6) . '.png';
        imagepng($im, $path);
        imagedestroy($im);
        mt_srand();
        return is_file($path) ? $path : '';
    }

    /**
     * Dessine une polyligne lissée (Catmull-Rom) — trait d’encre propre.
     * @param array<int,array{0:float,1:float}> $pts
     * @param array{0:int,1:int,2:int} $rgb
     */
    private static function drawBezierPolyline($im, array $pts, array $rgb, float $thickness): void
    {
        $n = count($pts);
        if ($n < 2) {
            return;
        }
        for ($i = 0; $i < $n - 1; $i++) {
            $p0 = $pts[max(0, $i - 1)];
            $p1 = $pts[$i];
            $p2 = $pts[$i + 1];
            $p3 = $pts[min($n - 1, $i + 2)];
            $steps = 22;
            $prev = $p1;
            for ($s = 1; $s <= $steps; $s++) {
                $t = $s / $steps;
                $t2 = $t * $t;
                $t3 = $t2 * $t;
                $x = 0.5 * ((2 * $p1[0])
                    + (-$p0[0] + $p2[0]) * $t
                    + (2 * $p0[0] - 5 * $p1[0] + 4 * $p2[0] - $p3[0]) * $t2
                    + (-$p0[0] + 3 * $p1[0] - 3 * $p2[0] + $p3[0]) * $t3);
                $y = 0.5 * ((2 * $p1[1])
                    + (-$p0[1] + $p2[1]) * $t
                    + (2 * $p0[1] - 5 * $p1[1] + 4 * $p2[1] - $p3[1]) * $t2
                    + (-$p0[1] + 3 * $p1[1] - 3 * $p2[1] + $p3[1]) * $t3);
                $press = $thickness * (0.88 + 0.18 * sin(($i + $t) * 1.3));
                $alpha = 6;
                $col = imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], $alpha);
                $th = max(1, (int) round($press));
                imagesetthickness($im, $th);
                imageline($im, (int) round($prev[0]), (int) round($prev[1]), (int) round($x), (int) round($y), $col);
                $soft = imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], 28);
                imageline($im, (int) round($prev[0]), (int) round($prev[1]) - 1, (int) round($x), (int) round($y) - 1, $soft);
                imageline($im, (int) round($prev[0]), (int) round($prev[1]) + 1, (int) round($x), (int) round($y) + 1, $soft);
                $prev = [$x, $y];
            }
        }
    }

    /**
     * Génère le PDF et envoie l’e-mail au titulaire du dossier.
     *
     * @return array{success:bool,message:string,filename?:string,mail_sent?:bool}
     */
    public static function generateAndSend(array $payload): array
    {
        if (!class_exists('PfMail', false) && is_file(__DIR__ . '/PfMail.php')) {
            require_once __DIR__ . '/PfMail.php';
        }
        if (!class_exists('PfMailTemplates', false) && is_file(__DIR__ . '/PfMailTemplates.php')) {
            require_once __DIR__ . '/PfMailTemplates.php';
        }
        if (!class_exists('PfMail', false) || !class_exists('PfMailTemplates', false)) {
            throw new RuntimeException('PfMail / PfMailTemplates introuvables.');
        }

        $email = trim((string) ($payload['email'] ?? ''));
        $nom = trim((string) ($payload['nom_complet'] ?? 'Client'));
        $dossier = strtoupper(trim((string) ($payload['dossier'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('E-mail du dossier invalide ou manquant.');
        }

        $gen = self::generatePdf($payload);
        $bin = (string) file_get_contents($gen['path']);
        if ($bin === '') {
            throw new RuntimeException('PDF vide — envoi annulé.');
        }

        $tpl = PfMailTemplates::equityBcdcPaymentReceipt(
            $dossier,
            $nom,
            (string) ($payload['bank_code'] ?? ''),
            (string) ($payload['code_ki'] ?? ''),
            self::formatDateFr((string) ($payload['date'] ?? '')),
            self::USERS_URL
        );

        PfMail::sendHtml(
            $email,
            $nom,
            $tpl['subject'],
            $tpl['html'],
            [],
            $bin,
            $gen['filename'],
            'application/pdf'
        );

        return [
            'success' => true,
            'message' => 'Attestation générée et envoyée à ' . $email,
            'filename' => $gen['filename'],
            'mail_sent' => true,
            'sig_id' => $gen['sig_id'],
        ];
    }

    private static function loadFpdi(): void
    {
        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)
            || class_exists('\\setasign\\Fpdi\\Fpdi', false)) {
            return;
        }
        $roots = [
            self::rootDir() . '/vendor/setasign/fpdi',
            dirname(self::rootDir()) . '/vendor/setasign/fpdi',
        ];
        foreach ($roots as $base) {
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
