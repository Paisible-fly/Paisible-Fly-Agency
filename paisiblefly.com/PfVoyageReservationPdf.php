<?php
/**
 * PDF 1 page — récapitulatif réservation voyage + 2 QR (compte + checking).
 */
class PfVoyageReservationPdf
{
    public const FOLLOW_URL = 'https://paisiblefly.com/utilisateurs';

    public static function checkUrl(string $code): string
    {
        return 'https://paisiblefly.com/checking-scan?code=' . rawurlencode($code);
    }

    /**
     * @param array<string,mixed> $row
     * @return string chemin du PDF
     */
    public static function generate(array $row): string
    {
        $code = strtoupper((string) ($row['code'] ?? ''));
        $dir = dirname(__DIR__) . '/generated/voyage-reservations';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?? $code;
        $path = $dir . '/' . $safe . '.pdf';
        if (!self::loadTcpdf()) {
            throw new RuntimeException('TCPDF introuvable.');
        }
        self::build($row, $code, $path);
        return $path;
    }

    public static function pathForCode(string $code): string
    {
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code)) ?? '';
        return dirname(__DIR__) . '/generated/voyage-reservations/' . $safe . '.pdf';
    }

    private static function loadTcpdf(): bool
    {
        if (class_exists('TCPDF', false)) {
            return true;
        }
        foreach ([
            dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf.php',
            dirname(__DIR__) . '/formulaire-bourse/vendor/tecnickcom/tcpdf/tcpdf.php',
        ] as $file) {
            if (is_file($file)) {
                require_once $file;
                return class_exists('TCPDF', false);
            }
        }
        return false;
    }

    private static function logoPath(): ?string
    {
        foreach ([
            dirname(__DIR__) . '/generated/nif/logo-round.png',
            dirname(__DIR__) . '/generated/voyage-reservations/logo-round.png',
        ] as $p) {
            if (is_file($p) && filesize($p) > 400) {
                return $p;
            }
        }
        $dir = dirname(__DIR__) . '/generated/voyage-reservations';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $out = $dir . '/logo-round.png';
        $bin = @file_get_contents('https://paisiblefly.com/logo.jpg');
        if ($bin === false || $bin === '') {
            return null;
        }
        if (!function_exists('imagecreatetruecolor')) {
            file_put_contents($out, $bin);
            return is_file($out) ? $out : null;
        }
        $src = @imagecreatefromstring($bin);
        if (!$src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $size = min($w, $h);
        $dim = 220;
        $dst = imagecreatetruecolor($dim, $dim);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $tr = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $dim, $dim, $tr);
        imagecopyresampled($dst, $src, 0, 0, (int) (($w - $size) / 2), (int) (($h - $size) / 2), $dim, $dim, $size, $size);
        imagepng($dst, $out);
        imagedestroy($src);
        imagedestroy($dst);
        return is_file($out) ? $out : null;
    }

    /** @param array<string,mixed> $row */
    private static function build(array $row, string $code, string $path): void
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Paisible Fly – Agency');
        $pdf->SetAuthor('Paisible Fly – Agency');
        $pdf->SetTitle('Réservation voyage ' . $code);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 22);
        $pdf->AddPage();

        $pdf->SetFillColor(6, 16, 42);
        $pdf->Rect(0, 0, 210, 28, 'F');
        $logo = self::logoPath();
        if ($logo !== null) {
            $pdf->Image($logo, 12, 5, 18, 18, '', '', '', false, 300, '', false, false, 0);
        }
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetXY(34, 6);
        $pdf->Cell(120, 7, 'PAISIBLE FLY – AGENCY', 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(228, 195, 90);
        $pdf->SetX(34);
        $pdf->Cell(120, 5, 'Réservation de voyage  ·  Kinshasa, RDC', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(0, 5, $code, 0, 1, 'R');

        $pdf->SetFillColor(201, 162, 39);
        $pdf->Rect(0, 28, 210, 2.2, 'F');

        $pdf->SetY(34);
        $pdf->SetTextColor(11, 61, 110);
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->Cell(0, 7, 'Récapitulatif de réservation', 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 4, 'Document à conserver. Date : ' . date('d/m/Y H:i'), 0, 1, 'L');

        $rows = self::majorRows($row);
        $pdf->Ln(3);
        $pdf->SetDrawColor(226, 232, 240);
        $pdf->SetFillColor(248, 250, 252);
        $labelW = 58;
        $valW = 128;
        $rowH = 6.2;
        foreach ($rows as $i => $pair) {
            $fill = ($i % 2 === 0);
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetTextColor(71, 85, 105);
            $pdf->Cell($labelW, $rowH, $pair[0], 1, 0, 'L', $fill);
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetTextColor(15, 23, 42);
            $pdf->Cell($valW, $rowH, self::fit($pair[1], 78), 1, 1, 'L', $fill);
        }

        $pdf->Ln(8);
        $qrY = (float) $pdf->GetY();
        $qrH = 46;
        if ($qrY > 228) {
            $pdf->AddPage();
            $qrY = 20;
        }
        $style = [
            'border' => 0, 'vpadding' => 0, 'hpadding' => 0,
            'fgcolor' => [6, 16, 42], 'bgcolor' => [255, 255, 255],
            'module_width' => 1, 'module_height' => 1,
        ];
        $checkUrl = self::checkUrl($code);

        $pdf->SetFillColor(248, 250, 252);
        $pdf->SetDrawColor(201, 162, 39);
        $pdf->RoundedRect(12, $qrY, 90, $qrH, 2, '1111', 'DF');
        $pdf->write2DBarcode(self::FOLLOW_URL, 'QRCODE,M', 16, $qrY + 7, 32, 32, $style, 'N');
        $pdf->SetXY(50, $qrY + 9);
        $pdf->SetTextColor(6, 16, 42);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->MultiCell(48, 4, "Créer un compte\nespace utilisateur", 0, 'L');
        $pdf->SetXY(50, $qrY + 22);
        $pdf->SetFont('helvetica', '', 6.4);
        $pdf->SetTextColor(71, 85, 105);
        $pdf->MultiCell(48, 3.2, "Scannez pour ouvrir :\n" . self::FOLLOW_URL, 0, 'L');

        $pdf->SetFillColor(248, 250, 252);
        $pdf->SetDrawColor(201, 162, 39);
        $pdf->RoundedRect(108, $qrY, 90, $qrH, 2, '1111', 'DF');
        $pdf->write2DBarcode($checkUrl, 'QRCODE,M', 112, $qrY + 7, 32, 32, $style, 'N');
        $pdf->SetXY(146, $qrY + 9);
        $pdf->SetTextColor(6, 16, 42);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->MultiCell(48, 4, "Vérifier l’état\ndu dossier " . $code, 0, 'L');
        $pdf->SetXY(146, $qrY + 22);
        $pdf->SetFont('helvetica', '', 6.4);
        $pdf->SetTextColor(71, 85, 105);
        $pdf->MultiCell(48, 3.2, "Scannez : résultats checking\nsans bouton de fermeture.", 0, 'L');

        $pdf->SetFillColor(6, 16, 42);
        $pdf->Rect(0, 280, 210, 17, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetXY(12, 283);
        $pdf->Cell(110, 4, 'Paisible Fly – Agency', 0, 0, 'L');
        $pdf->SetFont('helvetica', '', 7);
        $pdf->Cell(0, 4, 'infos@paisiblefly.com  ·  www.paisiblefly.com', 0, 1, 'R');
        $pdf->SetX(12);
        $pdf->SetTextColor(203, 213, 225);
        $pdf->Cell(0, 4, '110, Av. Lokolela, Kinshasa – RDC  ·  Document confidentiel', 0, 1, 'L');

        $pdf->Output($path, 'F');
    }

    private static function fit(string $text, int $max): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $max) {
            return mb_substr($text, 0, $max - 1, 'UTF-8') . '…';
        }
        return $text;
    }

    /** @param array<string,mixed> $row @return list<array{0:string,1:string}> */
    private static function majorRows(array $row): array
    {
        $cj = is_array($row['conjoint'] ?? null) ? $row['conjoint'] : [];
        $enfants = is_array($row['enfants'] ?? null) ? $row['enfants'] : [];
        $nEnf = count($enfants);
        $tel = trim((string) ($row['dial'] ?? '') . ' ' . (string) ($row['telephone'] ?? ''));
        $out = [
            ['Code', (string) ($row['code'] ?? '')],
            ['Nom complet', (string) ($row['nom'] ?? '')],
            ['Téléphone', $tel],
            ['E-mail', (string) ($row['email'] ?? '')],
            ['Adresse', (string) ($row['adresse'] ?? '')],
            ['Date de naissance', (string) ($row['date_naissance'] ?? '')],
            ['Âge', (string) ($row['age'] ?? '')],
            ['Genre', (string) ($row['genre'] ?? '')],
            ['État civil', (string) ($row['etat_civil'] ?? '')],
            ['Pays / destination', (string) ($row['pays'] ?? '')],
            ['Destination', (string) ($row['destination'] ?? '')],
            ['Type de visa', (string) ($row['type_visa'] ?? '')],
            ['Voyage avec', (string) ($row['type_voyage'] ?? '')],
            ['Passeport', (string) ($row['passeport'] ?? '')],
            ['N° passeport', (string) ($row['num_passeport'] ?? '')],
            ['Statut', (string) ($row['status'] ?? 'recu')],
            ['Soumis le', (string) ($row['created_at'] ?? '')],
        ];
        if (!empty($row['offre_code'])) {
            $out[] = ['Offre spéciale', (string) $row['offre_code'] . ' — ' . (string) ($row['offre_country'] ?? '')];
        }
        if (trim((string) ($cj['nom'] ?? '')) !== '') {
            $out[] = ['Conjoint(e)', (string) ($cj['nom'])];
            $out[] = ['Conjoint naissance', (string) ($cj['dob'] ?? '')];
            $out[] = ['Conjoint genre', (string) ($cj['genre'] ?? '')];
            $out[] = ['Conjoint passeport', trim((string) ($cj['passeport'] ?? '') . ' ' . (string) ($cj['num'] ?? ''))];
            $out[] = ['Conjoint documents', (string) ($cj['documents'] ?? '')];
        }
        if ($nEnf > 0) {
            $out[] = ['Nombre d’enfants', (string) $nEnf];
            foreach ($enfants as $i => $e) {
                if (!is_array($e)) {
                    continue;
                }
                $n = $i + 1;
                $out[] = ['Enfant ' . $n, trim((string) ($e['nom'] ?? '') . ' · ' . (string) ($e['genre'] ?? '') . ' · ' . (string) ($e['dob'] ?? ''))];
                $out[] = ['Enfant ' . $n . ' passeport', trim((string) ($e['passeport'] ?? '') . ' ' . (string) ($e['num'] ?? ''))];
            }
        }
        return $out;
    }
}
