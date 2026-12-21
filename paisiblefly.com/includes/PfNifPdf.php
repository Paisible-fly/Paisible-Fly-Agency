<?php
/**
 * PDF récapitulatif demande NIF — 1 seule page (mise en page d’origine).
 * Seule l’URL du QR pointe vers checking.
 */
class PfNifPdf
{
    public const CHECK_BASE = 'https://paisiblefly.com/checking';
    public const SEARCH_URL = 'https://paisiblefly.com/checking';

    public static function checkUrl(string $code): string
    {
        $code = strtoupper(trim($code));
        return 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
    }

    public static function qrUrl(string $code): string
    {
        return self::checkUrl($code);
    }

    /**
     * @param array<string,string> $data
     * @return string chemin absolu du PDF
     */
    public static function generate(array $data, string $code): string
    {
        $dir = dirname(__DIR__) . '/generated/nif/pdf';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
        $path = $dir . '/' . $safe . '-recap.pdf';

        if (self::loadTcpdf()) {
            try {
                self::buildWithTcpdf($data, $code, $path);
                if (is_file($path) && filesize($path) > 400) {
                    return $path;
                }
            } catch (Throwable $e) {
            }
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

    /** Logo circulaire (cache local PNG). */
    private static function ensureRoundLogo(): ?string
    {
        $dir = dirname(__DIR__) . '/generated/nif';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $out = $dir . '/logo-round.png';
        if (is_file($out) && filesize($out) > 500) {
            return $out;
        }
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        $localLogo = dirname(__DIR__) . '/logo.jpg';
        $srcBin = is_file($localLogo) ? @file_get_contents($localLogo) : false;
        if ($srcBin === false || $srcBin === '') {
            $srcBin = @file_get_contents('https://paisiblefly.com/logo.jpg');
        }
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

        /* Masque circulaire */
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
        $pdf->SetTitle('Récapitulatif NIF ' . $code);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->AddPage();

        $pageH = 297.0;
        $footerH = 14.0;
        $qrH = 26.0;
        $tableTop = 33.0;
        $qrY = $pageH - $footerH - $qrH;

        $pdf->SetFillColor(13, 27, 62);
        $pdf->Rect(0, 0, 210, 24, 'F');
        $logo = self::ensureRoundLogo();
        if ($logo !== null) {
            $pdf->Image($logo, 8, 4, 16, 16, 'PNG', '', '', false, 300, '', false, false, 0, false, false, false);
        }
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('dejavusans', '', 8);
        $pdf->SetXY(28, 3.2);
        $pdf->Cell(174, 4, 'PAISIBLE FLY — AGENCY', 0, 1, 'L');
        $pdf->SetX(28);
        $pdf->SetTextColor(247, 214, 24);
        $pdf->SetFont('dejavusans', 'B', 16);
        $pdf->Cell(110, 8, 'DEMANDE NIF', 0, 0, 'L');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('dejavusans', 'B', 12);
        $pdf->Cell(64, 8, $code, 0, 1, 'R');

        $pdf->SetFillColor(0, 127, 255);
        $pdf->Rect(0, 24, 70, 2.2, 'F');
        $pdf->SetFillColor(247, 214, 24);
        $pdf->Rect(70, 24, 70, 2.2, 'F');
        $pdf->SetFillColor(206, 16, 33);
        $pdf->Rect(140, 24, 70, 2.2, 'F');
        $pdf->SetFillColor(240, 244, 255);
        $pdf->Rect(0, 26.2, 210, 6.2, 'F');
        $pdf->SetTextColor(108, 117, 125);
        $pdf->SetFont('dejavusans', '', 8);
        $pdf->SetXY(8, 27.2);
        $pdf->Cell(194, 4, 'Imprimez et conservez ce document · ' . date('d/m/Y H:i') . ' · Kinshasa', 0, 0, 'L');

        $rows = self::rows($data);
        $n = max(1, count($rows));
        $photo = self::photoJpeg((string) ($data['photo_path'] ?? ''));
        $photoW = $photo !== null ? 38.0 : 0.0;
        $photoGap = $photo !== null ? 3.0 : 0.0;
        $tableW = 194.0 - $photoW - $photoGap;
        $labelW = 46.0;
        $valW = $tableW - $labelW;
        $avail = max(40.0, $qrY - 3.0 - $tableTop);
        $rowH = $avail / $n;
        foreach ($rows as $i => $row) {
            $y = $tableTop + ($i * $rowH);
            $fill = ($i % 2 === 0);
            $pdf->SetFillColor($fill ? 250 : 255, $fill ? 251 : 255, $fill ? 252 : 255);
            $pdf->SetDrawColor(233, 236, 239);
            $pdf->SetTextColor(108, 117, 125);
            $pdf->SetFont('dejavusans', 'B', 8);
            $pdf->MultiCell($labelW, $rowH, $row[0], 1, 'L', true, 0, 8, $y, true, 0, false, true, $rowH, 'M');
            $pdf->SetTextColor(13, 27, 62);
            $pdf->SetFont('dejavusans', '', 8);
            $pdf->MultiCell($valW, $rowH, self::fit($row[1], 70), 1, 'L', true, 1, 8 + $labelW, $y, true, 0, false, true, $rowH, 'M');
        }
        if ($photo !== null) {
            $photoX = 8 + $tableW + $photoGap;
            $photoBoxH = min(56.0, $avail);
            $pdf->SetDrawColor(13, 27, 62);
            $pdf->Rect($photoX, $tableTop, $photoW, $photoBoxH, 'D');
            $pdf->Image($photo, $photoX + 1.2, $tableTop + 1.2, $photoW - 2.4, $photoBoxH - 2.4, '', '', '', false, 300, '', false, false, 0, 'CM');
        }

        $pdf->SetFillColor(250, 251, 252);
        $pdf->SetDrawColor(233, 236, 239);
        $pdf->Rect(8, $qrY, 194, $qrH - 2, 'DF');
        $pdf->write2DBarcode(self::qrUrl($code), 'QRCODE,M', 12, $qrY + 2, 20, 20, [
            'border' => 0,
            'vpadding' => 0,
            'hpadding' => 0,
            'fgcolor' => [13, 27, 62],
            'bgcolor' => [255, 255, 255],
            'module_width' => 1,
            'module_height' => 1,
        ], 'N');
        $pdf->SetXY(36, $qrY + 5);
        $pdf->SetTextColor(13, 27, 62);
        $pdf->SetFont('dejavusans', 'B', 9);
        $pdf->Cell(160, 5, 'Scannez pour ouvrir ce dossier', 0, 1, 'L');
        $pdf->SetX(36);
        $pdf->SetFont('dejavusans', '', 8);
        $pdf->Cell(160, 4, self::checkUrl($code), 0, 1, 'L');

        $footerY = $pageH - $footerH;
        $pdf->SetFillColor(13, 27, 62);
        $pdf->Rect(0, $footerY, 210, $footerH, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('dejavusans', 'B', 8);
        $pdf->SetXY(8, $footerY + 2);
        $pdf->Cell(0, 3.5, 'Paisible Fly – Agency', 0, 1, 'L');
        $pdf->SetX(8);
        $pdf->SetFont('dejavusans', '', 7);
        $pdf->Cell(0, 3.2, '110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa', 0, 1, 'L');
        $pdf->SetX(8);
        $pdf->Cell(0, 3.2, 'infos@paisiblefly.com · https://paisiblefly.com', 0, 1, 'L');

        $pdf->Output($path, 'F');
    }

    private static function qrPng(string $url, string $pdfPath): ?string
    {
        if (!class_exists('TCPDF2DBarcode', false)) {
            $file = dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
        if (!class_exists('TCPDF2DBarcode', false)) {
            return null;
        }
        try {
            $bar = new TCPDF2DBarcode($url, 'QRCODE,M');
            $bin = $bar->getBarcodePngData(4, 4, [11, 61, 110]);
        } catch (Throwable $e) {
            return null;
        }
        if (!is_string($bin) || $bin === '') {
            return null;
        }
        $dest = dirname($pdfPath) . '/' . preg_replace('/[^A-Z0-9\-]/', '', basename($pdfPath, '.pdf')) . '-qr.png';
        if (@file_put_contents($dest, $bin) === false) {
            return null;
        }
        return $dest;
    }

    /**
     * Page HTML/CSS du même gabarit que les autres PDF de formulaire.
     * @param list<array{0:string,1:string}> $rows
     */
    private static function sheetHtml(string $code, array $rows, ?string $photo, ?string $logo, ?string $qrPng): string
    {
        $e = static function (string $s): string {
            return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        };
        $img = static function (?string $file, int $w): string {
            if ($file === null || !is_file($file)) {
                return '';
            }
            $src = str_replace('\\', '/', $file);
            return '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" width="' . $w . '" />';
        };
        $body = '';
        foreach ($rows as $i => $row) {
            $bg = $i % 2 === 0 ? '#fafbfc' : '#ffffff';
            $body .= '<tr>'
                . '<td width="38%" style="background-color:' . $bg . ';color:#6c757d;font-weight:bold;font-size:8px;padding:3px 6px;border-bottom:1px solid #f0f2f5;">' . $e($row[0]) . '</td>'
                . '<td width="62%" style="background-color:' . $bg . ';color:#0D1B3E;font-size:8px;padding:3px 6px;border-bottom:1px solid #f0f2f5;">' . $e(self::fit($row[1], 70)) . '</td>'
                . '</tr>';
        }
        $photoCell = $img($photo, 78);
        if ($photoCell === '') {
            $photoCell = '<span style="color:#6c757d;font-size:8px;">Photo</span>';
        }
        $logoCell = $img($logo, 42);
        $qrCell = $img($qrPng, 72);
        $check = $e(self::checkUrl($code));
        return '<style>table{border-collapse:collapse;} td{vertical-align:middle;}</style>'
            . '<table width="100%" cellpadding="0" cellspacing="0">'
            . '<tr><td width="78%" style="background-color:#0D1B3E;color:#ffffff;padding:8px 10px;">'
            . '<div style="color:#ffffff;font-size:8px;letter-spacing:1px;">PAISIBLE FLY — AGENCY</div>'
            . '<div style="color:#F7D618;font-size:16px;font-weight:bold;">DEMANDE NIF</div>'
            . '<div style="color:#ffffff;font-size:11px;font-weight:bold;">' . $e($code) . '</div>'
            . '</td><td width="22%" align="right" style="background-color:#0D1B3E;padding:6px;">' . $logoCell . '</td></tr>'
            . '<tr><td colspan="2" style="padding:0;font-size:1px;">'
            . '<table width="100%" cellpadding="0" cellspacing="0"><tr>'
            . '<td width="34%" style="background-color:#007FFF;height:4px;"></td>'
            . '<td width="33%" style="background-color:#F7D618;height:4px;"></td>'
            . '<td width="33%" style="background-color:#CE1021;height:4px;"></td>'
            . '</tr></table></td></tr>'
            . '<tr><td colspan="2" style="background-color:#f0f4ff;color:#6c757d;font-size:8px;padding:4px 8px;">'
            . 'Imprimez et conservez ce document · ' . $e(date('d/m/Y H:i')) . ' · Kinshasa'
            . '</td></tr></table>'
            . '<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:6px;">'
            . '<tr><td width="78%" style="padding-right:6px;">'
            . '<table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e9ecef;">' . $body . '</table>'
            . '</td><td width="22%" align="center" style="border:1px solid #0D1B3E;padding:4px;">' . $photoCell . '</td></tr></table>'
            . '<table width="100%" cellpadding="4" cellspacing="0" style="margin-top:8px;border:1px solid #e9ecef;background-color:#fafbfc;">'
            . '<tr><td width="22%" align="center">' . $qrCell . '</td>'
            . '<td width="78%" style="color:#0D1B3E;font-size:8px;"><b>Scannez pour ouvrir ce dossier</b><br />' . $check . '</td></tr></table>'
            . '<table width="100%" cellpadding="6" cellspacing="0" style="margin-top:8px;">'
            . '<tr><td style="background-color:#0D1B3E;color:#ffffff;font-size:7px;">'
            . '<b>Paisible Fly – Agency</b><br />110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa<br />'
            . 'infos@paisiblefly.com · https://paisiblefly.com'
            . '</td></tr></table>';
    }

    private static function fit(string $text, int $maxChars): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        if ($text === '') {
            return '—';
        }
        if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $maxChars) {
            return mb_substr($text, 0, $maxChars - 1, 'UTF-8') . '…';
        }
        return $text;
    }

    /** Photo portrait en JPEG, sans pièce d’identité. */
    private static function photoJpeg(string $path): ?string
    {
        if ($path === '' || !is_file($path)) {
            return null;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg'], true)) {
            return $path;
        }
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $bin = @file_get_contents($path);
        if ($bin === false || $bin === '') {
            return null;
        }
        $im = @imagecreatefromstring($bin);
        if (!$im) {
            return null;
        }
        $tmp = sys_get_temp_dir() . '/nif-photo-' . md5($path) . '.jpg';
        imagejpeg($im, $tmp, 82);
        imagedestroy($im);
        return is_file($tmp) ? $tmp : null;
    }

    /** @param array<string,mixed> $data @return list<array{0:string,1:string}> */
    public static function rows(array $data): array
    {
        $map = [
            'Nom' => 'nom',
            'Post-nom' => 'postnom',
            'Prénom' => 'prenom',
            'Sexe' => 'sexe',
            'E-mail' => 'email',
            'Téléphone' => 'telephone',
            'Lieu de naissance' => 'lieu_naissance',
            'Date de naissance' => 'date_naissance',
            'État civil' => 'etat_civil',
            'Nationalité' => 'nationalite',
            'Personnes à charge' => 'nb_charge',
            'Province' => 'province',
            'Ville' => 'ville',
            'Commune' => 'commune',
            'Quartier' => 'quartier',
            'Avenue & numéro' => 'avenue',
            'Type de pièce' => 'type_piece',
            'N° de pièce' => 'numero_piece',
            'Lieu de délivrance' => 'lieu_delivrance',
            'Date de délivrance' => 'date_delivrance',
            'Nom du père' => 'nom_pere',
            'Nom de la mère' => 'nom_mere',
            'Paiement' => 'paiement',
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

    /**
     * Fallback PDF 1 page + image QR distante.
     * @param array<string,string> $data
     */
    private static function buildSimplePdf(array $data, string $code, string $path): void
    {
        /* Tente d’embarquer un QR via API publique */
        $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . rawurlencode(self::qrUrl($code));
        $qrBin = @file_get_contents($qrUrl);
        $qrPath = dirname($path) . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '-qr.png';
        if ($qrBin !== false && $qrBin !== '') {
            @file_put_contents($qrPath, $qrBin);
        }

        if (self::loadTcpdf() && is_file($qrPath)) {
            /* Si TCPDF devient dispo après, sinon texte */
        }

        $lines = [];
        $lines[] = 'PAISIBLE FLY - AGENCY';
        $lines[] = 'Recapitulatif NIF (1 page) - ' . $code;
        $lines[] = 'Date : ' . date('d/m/Y H:i');
        $lines[] = str_repeat('-', 68);
        foreach (self::rows($data) as $row) {
            $lines[] = self::ascii($row[0]) . ' : ' . self::ascii($row[1]);
        }
        $lines[] = str_repeat('-', 68);
        $lines[] = 'QR : ouvrez ' . self::checkUrl($code);
        $lines[] = 'Pied de page : 110 Av. Lokolela, Kinshasa | infos@paisiblefly.com';

        $content = "BT /F1 9 Tf 36 800 Td 11 TL\n";
        foreach ($lines as $i => $line) {
            $esc = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            if ($i === 0) {
                $content .= "(" . $esc . ") Tj\n";
            } else {
                $content .= "T* (" . $esc . ") Tj\n";
            }
        }
        $content .= "ET";

        $objects = [];
        $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>';
        $objects[] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $i => $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $obj . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xref . "\n%%EOF";
        file_put_contents($path, $pdf);
    }

    private static function ascii(string $s): string
    {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        return $t !== false ? $t : preg_replace('/[^\x20-\x7E]/', '?', $s);
    }
}
