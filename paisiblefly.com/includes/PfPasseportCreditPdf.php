<?php
/**
 * PDF récapitulatif Passeport à crédit — 1 page A4 (logo + QR vers checking.php)
 */
require_once __DIR__ . '/PfPasseportCreditStore.php';

class PfPasseportCreditPdf
{
    /**
     * @param array<string,string> $data
     * @return string chemin absolu du PDF
     */
    public static function generate(array $data, string $code): string
    {
        $dir = PfPasseportCreditStore::dataDir() . '/pdf';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
        $path = $dir . '/' . $safe . '-formulaire.pdf';

        if (self::loadTcpdf()) {
            self::buildWithTcpdf($data, $code, $path);
            return $path;
        }
        self::buildSimplePdf($data, $code, $path);
        return $path;
    }

    private static function loadTcpdf(): bool
    {
        if (class_exists('TCPDF', false)) {
            return true;
        }
        $candidates = [
            dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf.php',
            dirname(__DIR__) . '/formulaire-bourse/vendor/tecnickcom/tcpdf/tcpdf.php',
        ];
        foreach ($candidates as $file) {
            if (is_file($file)) {
                require_once $file;
                return class_exists('TCPDF', false);
            }
        }
        return false;
    }

    private static function ensureRoundLogo(): ?string
    {
        $dir = PfPasseportCreditStore::dataDir();
        $out = $dir . '/logo-round.png';
        if (is_file($out) && filesize($out) > 500) {
            return $out;
        }
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        $srcBin = @file_get_contents('https://paisiblefly.com/logo.jpg');
        if ($srcBin === false || $srcBin === '') {
            return null;
        }
        $src = @imagecreatefromstring($srcBin);
        if (!$src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $size = min($w, $h);
        $sx = (int) (($w - $size) / 2);
        $sy = (int) (($h - $size) / 2);
        $dim = 256;
        $dst = imagecreatetruecolor($dim, $dim);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $dim, $dim, $transparent);
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $dim, $dim, $size, $size);
        $mask = imagecreatetruecolor($dim, $dim);
        imagealphablending($mask, false);
        imagesavealpha($mask, true);
        $clear = imagecolorallocatealpha($mask, 0, 0, 0, 127);
        $solid = imagecolorallocatealpha($mask, 0, 0, 0, 0);
        imagefilledrectangle($mask, 0, 0, $dim, $dim, $clear);
        imagefilledellipse($mask, (int) ($dim / 2), (int) ($dim / 2), $dim - 2, $dim - 2, $solid);
        $final = imagecreatetruecolor($dim, $dim);
        imagealphablending($final, false);
        imagesavealpha($final, true);
        imagefilledrectangle($final, 0, 0, $dim, $dim, $transparent);
        for ($x = 0; $x < $dim; $x++) {
            for ($y = 0; $y < $dim; $y++) {
                $a = (imagecolorat($mask, $x, $y) >> 24) & 0x7F;
                if ($a < 100) {
                    $rgb = imagecolorat($dst, $x, $y);
                    $r = ($rgb >> 16) & 0xFF;
                    $g = ($rgb >> 8) & 0xFF;
                    $b = $rgb & 0xFF;
                    imagesetpixel($final, $x, $y, imagecolorallocatealpha($final, $r, $g, $b, 0));
                }
            }
        }
        imagepng($final, $out);
        imagedestroy($src);
        imagedestroy($dst);
        imagedestroy($mask);
        imagedestroy($final);
        return is_file($out) ? $out : null;
    }

    /** @param array<string,string> $data */
    private static function buildWithTcpdf(array $data, string $code, string $path): void
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Paisible Fly – Agency');
        $pdf->SetTitle('Formulaire Passeport à crédit ' . $code);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(8, 6, 8);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->AddPage();

        /* En-tête compact type formulaire */
        $pdf->SetFillColor(13, 27, 62);
        $pdf->Rect(0, 0, 210, 22, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetXY(10, 2.5);
        $pdf->Cell(120, 3.5, 'REPUBLIQUE DEMOCRATIQUE DU CONGO', 0, 1, 'L');
        $pdf->SetFont('helvetica', 'B', 13);
        $pdf->SetX(10);
        $pdf->SetTextColor(247, 214, 24);
        $pdf->Cell(42, 6, 'PASSEPORT', 0, 0, 'L');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(55, 6, 'A CREDIT', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(247, 214, 24);
        $pdf->Cell(0, 6, $code, 0, 1, 'R');

        $logo = self::ensureRoundLogo();
        if ($logo !== null) {
            $pdf->Image($logo, 186, 3, 14, 14, 'PNG', '', '', false, 300, '', false, false, 0, false, false, false);
        }

        /* Bandeau tricolore + frais */
        $pdf->SetFillColor(0, 127, 255);
        $pdf->Rect(0, 22, 70, 2.2, 'F');
        $pdf->SetFillColor(247, 214, 24);
        $pdf->Rect(70, 22, 70, 2.2, 'F');
        $pdf->SetFillColor(206, 16, 33);
        $pdf->Rect(140, 22, 70, 2.2, 'F');

        $priceLabel = trim((string) ($data['prix_service'] ?? ''));
        if ($priceLabel === '') {
            $priceLabel = PfPasseportCreditStore::priceFor('credit', (string) ($data['localisation'] ?? ''));
        }
        $pdf->SetFillColor(255, 248, 220);
        $pdf->SetTextColor(13, 27, 62);
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->SetXY(8, 26);
        $pdf->Cell(194, 5.5, 'Frais : ' . $priceLabel . '  ·  Imprimez et conservez ce document  ·  ' . date('d/m/Y H:i'), 0, 1, 'L', true);

        $rows = self::rows($data);
        $n = max(1, count($rows));

        /* Zone tableau : y 33 → yMax avant QR/footer (page unique) */
        $tableTop = 33.0;
        $qrH = 24.0;
        $footerH = 12.0;
        $gap = 2.5;
        $pageH = 297.0;
        $yMaxTable = $pageH - $footerH - $qrH - $gap - 2.0;
        $avail = max(40.0, $yMaxTable - $tableTop);
        $rowH = min(5.0, max(3.35, $avail / $n));

        $pdf->SetY($tableTop);
        $pdf->SetFillColor(248, 248, 248);
        $pdf->SetDrawColor(220, 220, 220);
        $pdf->SetTextColor(30, 30, 30);
        $labelW = 48;
        $valW = 146;
        foreach ($rows as $i => $row) {
            $fill = ($i % 2 === 0);
            $pdf->SetFont('helvetica', 'B', 6.4);
            $pdf->Cell($labelW, $rowH, $row[0], 1, 0, 'L', $fill);
            $pdf->SetFont('helvetica', '', 6.4);
            $val = self::fitText($row[1], 78);
            $pdf->Cell($valW, $rowH, $val, 1, 1, 'L', $fill);
        }

        $qrY = (float) $pdf->GetY() + $gap;
        $maxQrY = $pageH - $footerH - $qrH - 1.0;
        if ($qrY > $maxQrY) {
            $qrY = $maxQrY;
        }

        $qrUrl = 'https://paisiblefly.com/checking-scan?code=' . rawurlencode($code);
        $pdf->SetDrawColor(200, 200, 200);
        $pdf->SetFillColor(250, 250, 250);
        $pdf->RoundedRect(8, $qrY, 194, $qrH, 2.5, '1111', 'DF');

        $style = [
            'border' => 0,
            'vpadding' => 0,
            'hpadding' => 0,
            'fgcolor' => [13, 27, 62],
            'bgcolor' => [255, 255, 255],
            'module_width' => 1,
            'module_height' => 1,
        ];
        $pdf->write2DBarcode($qrUrl, 'QRCODE,M', 12, $qrY + 2.5, 19, 19, $style, 'N');

        $pdf->SetXY(36, $qrY + 3);
        $pdf->SetTextColor(13, 27, 62);
        $pdf->SetFont('helvetica', 'B', 8.5);
        $pdf->Cell(0, 4, 'Scannez pour suivre votre dossier', 0, 1, 'L');
        $pdf->SetX(36);
        $pdf->SetFont('helvetica', '', 6.8);
        $pdf->SetTextColor(70, 70, 70);
        $pdf->MultiCell(160, 3.2,
            "QR = confirmation de paiement puis suivi.  Reference : " . $code . "\n" . $qrUrl,
            0, 'L');

        $footerY = $pageH - $footerH;
        $pdf->SetFillColor(13, 27, 62);
        $pdf->Rect(0, $footerY, 210, $footerH, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->SetXY(8, $footerY + 2);
        $pdf->Cell(100, 3.5, 'Paisible Fly – Agency', 0, 0, 'L');
        $pdf->SetFont('helvetica', '', 6.2);
        $pdf->Cell(0, 3.5, '+243 84 444 4486 · infos@paisiblefly.com', 0, 1, 'R');
        $pdf->SetX(8);
        $pdf->Cell(0, 3.2, '110, Av. Lokolela, Immeuble Voici l\'homme, 2eme niveau – Kinshasa · Document confidentiel', 0, 1, 'L');

        $pdf->Output($path, 'F');
    }

    private static function fitText(string $text, int $maxChars): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        if (function_exists('mb_strlen') && mb_strlen($text) > $maxChars) {
            return mb_substr($text, 0, $maxChars - 1) . '…';
        }
        if (strlen($text) > $maxChars) {
            return substr($text, 0, $maxChars - 1) . '...';
        }
        return $text;
    }

    /** @param array<string,string> $data */
    private static function rows(array $data): array
    {
        $map = [
            'Ville / localisation' => 'localisation',
            'Déjà payé' => 'deja-paye',
            'E-mail' => 'email',
            'Type de document' => 'doc-type',
            'Type de demande' => 'request-type',
            'Passeport existant' => 'has-passport',
            'N° passeport précédent' => 'passport-number',
            'NIF' => 'nif',
            'Nom' => 'nom',
            'Post-nom' => 'post-nom',
            'Prénom' => 'prenom',
            'Sexe' => 'sexe',
            'État civil' => 'etat-civil',
            'Date de naissance' => 'date-naissance',
            'Lieu de naissance' => 'lieu-naissance',
            'Nationalité actuelle' => 'nationalite-actuelle',
            "Nationalité d'origine" => 'nationalite-origine',
            'Pays de naissance' => 'pays-naissance',
            'Profession' => 'profession',
            'Groupe ethnique' => 'groupe-ethique',
            'Couleur des yeux' => 'couleur-yeux',
            'Taille (cm)' => 'taille',
            'Signe particulier' => 'signe-particulier',
            "Pays d'origine" => 'pays-origine',
            'Province' => 'province',
            'Territoire' => 'territoire',
            'Secteur' => 'secteur',
            'Père — nom' => 'pere-nom',
            'Père — post-nom' => 'pere-postnom',
            'Père — prénom' => 'pere-prenom',
            'Mère — nom' => 'mere-nom',
            'Mère — post-nom' => 'mere-postnom',
            'Mère — prénom' => 'mere-prenom',
            'Téléphone' => 'telephone',
            'Pays de résidence' => 'pays-residence',
            'Adresse' => 'adresse-residence',
        ];
        $out = [];
        foreach ($map as $label => $key) {
            $v = trim((string) ($data[$key] ?? ''));
            if ($v === '') {
                continue;
            }
            $out[] = [$label, $v];
        }
        return $out;
    }

    /** @param array<string,string> $data */
    private static function buildSimplePdf(array $data, string $code, string $path): void
    {
        $lines = ["Paisible Fly - Agency", "Passeport à crédit", "Dossier: $code", ""];
        foreach (self::rows($data) as $r) {
            $lines[] = $r[0] . ': ' . $r[1];
        }
        $lines[] = '';
        $lines[] = 'Suivi: ' . 'https://paisiblefly.com/checking-scan?code=' . rawurlencode($code);
        $lines[] = 'Imprimez et conservez ce document.';
        $content = implode("\n", $lines);
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $content);
        $pdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n"
            . "2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n"
            . "3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>endobj\n"
            . "4 0 obj<< /Length " . (strlen($escaped) + 60) . " >>stream\nBT /F1 9 Tf 36 760 Td 11 TL (" . str_replace("\n", ") Tj T* (", $escaped) . ") Tj ET\nendstream\nendobj\n"
            . "5 0 obj<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>endobj\n"
            . "xref\n0 6\n0000000000 65535 f \ntrailer<< /Size 6 /Root 1 0 R >>\nstartxref\n0\n%%EOF";
        @file_put_contents($path, $pdf);
    }
}
