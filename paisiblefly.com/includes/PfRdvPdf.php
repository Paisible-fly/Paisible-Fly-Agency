<?php
/**
 * PDF 1 page — confirmation rendez-vous (modèle d’origine).
 * Seule l’URL du QR pointe vers checking.
 */
class PfRdvPdf
{
    public const CHECK_BASE = 'https://paisiblefly.com/checking-scan';

    public static function checkUrl(string $code): string
    {
        $code = strtoupper(trim($code));
        return 'https://paisiblefly.com/checking-scan?code=' . rawurlencode($code);
    }

    public static function dir(): string
    {
        $dir = dirname(__DIR__) . '/generated/rdv-pdfs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Deny from all\n");
        }
        return $dir;
    }

    public static function pathForCode(string $code): string
    {
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code)) ?? '';
        return self::dir() . '/' . $safe . '.pdf';
    }

    public static function normalizeCode(string $raw): string
    {
        $c = strtoupper(preg_replace('/[^A-Z0-9]/', '', $raw) ?? '');
        if (preg_match('/^RDV(\d{6})$/', $c, $m)) {
            return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
        }
        if (preg_match('/^(\d{6})$/', $c, $m)) {
            return 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
        }
        if (preg_match('/^RDV-?(\d{3})-?(\d{3})$/', strtoupper($raw), $m)) {
            return 'RDV-' . $m[1] . '-' . $m[2];
        }
        return '';
    }

    /** @return array<string,mixed>|null */
    public static function loadAppointment(string $code): ?array
    {
        $code = self::normalizeCode($code);
        if ($code === '') {
            return null;
        }
        $root = dirname(__DIR__);
        foreach ([$root . '/appointments', $root . '/generated/appointments'] as $dir) {
            $dir = rtrim($dir, '/\\') . '/';
            $indexFile = $dir . '_codes_index.json';
            if (is_file($indexFile)) {
                $index = json_decode((string) @file_get_contents($indexFile), true);
                if (is_array($index) && !empty($index[$code])) {
                    $json = $dir . ltrim((string) $index[$code], '/\\');
                    if (is_file($json)) {
                        $row = json_decode((string) @file_get_contents($json), true);
                        if (is_array($row)) {
                            return $row;
                        }
                    }
                }
            }
            $direct = $dir . $code . '.json';
            if (is_file($direct)) {
                $row = json_decode((string) @file_get_contents($direct), true);
                if (is_array($row)) {
                    return $row;
                }
            }
        }
        return null;
    }

    public static function formatDayDate(string $iso): string
    {
        $iso = trim($iso);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m)) {
            return $iso !== '' ? $iso : '—';
        }
        $ts = strtotime($iso . ' 12:00:00');
        if ($ts === false) {
            return $m[3] . '/' . $m[2] . '/' . $m[1];
        }
        $days = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        return ucfirst($days[(int) date('w', $ts)] ?? '') . ' ' . date('d/m/Y', $ts);
    }

    /** @param array<string,mixed> $appt */
    public static function generate(array $appt): string
    {
        $code = self::normalizeCode((string) ($appt['code'] ?? ''));
        if ($code === '') {
            throw new RuntimeException('Code rendez-vous manquant pour le PDF.');
        }
        if (!self::loadTcpdf()) {
            throw new RuntimeException('TCPDF introuvable.');
        }
        $path = self::pathForCode($code);
        self::build($appt, $code, $path);
        if (!is_file($path) || filesize($path) < 200) {
            throw new RuntimeException('PDF rendez-vous non généré.');
        }
        return $path;
    }

    /** @param array<string,mixed> $appt */
    public static function generateIcs(array $appt): string
    {
        $code = self::normalizeCode((string) ($appt['code'] ?? ''));
        $date = preg_replace('/\D/', '', (string) ($appt['date_rdv'] ?? '')) ?? '';
        $heure = preg_replace('/\D/', '', (string) ($appt['heure_rdv'] ?? '')) ?? '0000';
        $heure = substr(str_pad($heure, 4, '0'), 0, 4);
        $stamp = $date . 'T' . $heure . '00';
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Paisible Fly//RDV//FR\r\nBEGIN:VEVENT\r\n"
            . 'UID:' . $code . "@paisiblefly.com\r\n"
            . 'DTSTART:' . $stamp . "\r\n"
            . 'SUMMARY:Rendez-vous Paisible Fly ' . $code . "\r\n"
            . 'DESCRIPTION:' . str_replace(["\r", "\n"], ' ', (string) ($appt['objet'] ?? '')) . "\r\n"
            . "LOCATION:110 Av. Lokolela\\, Kinshasa\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $path = self::dir() . '/' . $code . '.ics';
        @file_put_contents($path, $ics);
        return $path;
    }

    public static function streamDownload(string $code): void
    {
        $code = self::normalizeCode($code);
        $appt = $code !== '' ? self::loadAppointment($code) : null;
        if ($appt === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Rendez-vous introuvable.';
            exit;
        }
        try {
            $path = self::generate($appt);
        } catch (Throwable $e) {
            $path = self::pathForCode($code);
        }
        if (!is_file($path)) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'PDF indisponible.';
            exit;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $code . '-rendez-vous.pdf"');
        header('Content-Length: ' . (string) filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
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
            dirname(__DIR__) . '/logo.jpg',
        ] as $p) {
            if (is_file($p) && filesize($p) > 400) {
                return $p;
            }
        }
        return null;
    }

    private static function fit(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (function_exists('mb_strlen') && mb_strlen($text) > $max) {
            return mb_substr($text, 0, $max - 1) . '…';
        }
        if (strlen($text) > $max) {
            return substr($text, 0, $max - 1) . '…';
        }
        return $text;
    }

    /** @param array<string,mixed> $appt */
    private static function build(array $appt, string $code, string $path): void
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Paisible Fly – Agency');
        $pdf->SetAuthor('Paisible Fly – Agency');
        $pdf->SetTitle('Rendez-vous ' . $code);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 10, 12);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->AddPage();

        $pdf->SetFillColor(11, 61, 110);
        $pdf->Rect(0, 0, 210, 28, 'F');
        $logo = self::logoPath();
        if ($logo !== null) {
            $pdf->Image($logo, 12, 5, 18, 18, '', '', '', false, 300, '', false, false, 0);
        }
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetXY($logo ? 34 : 12, 6);
        $pdf->Cell(120, 8, 'PAISIBLE FLY – AGENCY', 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetTextColor(253, 216, 53);
        $pdf->SetX($logo ? 34 : 12);
        $pdf->Cell(120, 6, 'Confirmation de rendez-vous  ·  Kinshasa, RDC', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(0, 6, $code, 0, 1, 'R');

        $pdf->SetFillColor(245, 124, 0);
        $pdf->Rect(0, 28, 210, 2.2, 'F');

        $pdf->SetY(34);
        $pdf->SetTextColor(11, 61, 110);
        $pdf->SetFont('helvetica', 'B', 13);
        $pdf->Cell(0, 7, 'Votre rendez-vous est confirmé', 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 8.5);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 5, 'Document à imprimer et à présenter à l’accueil.  ·  1 page', 0, 1, 'L');

        $dossier = trim((string) ($appt['dossier'] ?? ''));
        $rows = [
            ['Jour et date', self::formatDayDate((string) ($appt['date_rdv'] ?? ''))],
            ['Heure', trim((string) ($appt['heure_rdv'] ?? '')) ?: '—'],
            ['Code rendez-vous', $code],
            ['Nom complet', trim((string) ($appt['nom'] ?? '')) ?: '—'],
            ['Adresse e-mail', trim((string) ($appt['email'] ?? '')) ?: '—'],
            ['Téléphone', trim((string) ($appt['telephone'] ?? '')) ?: '—'],
            ['Objet', trim((string) ($appt['objet'] ?? '')) ?: '—'],
        ];
        if ($dossier !== '') {
            $rows[] = ['Code du dossier', $dossier];
        }

        $pdf->Ln(3);
        $pdf->SetDrawColor(226, 232, 240);
        $y0 = (float) $pdf->GetY();
        $rowH = 9.2;
        foreach ($rows as $i => $pair) {
            $fill = ($i % 2 === 0);
            $pdf->SetFillColor($fill ? 248 : 255, $fill ? 250 : 255, $fill ? 252 : 255);
            $pdf->SetXY(12, $y0 + ($i * $rowH));
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetTextColor(71, 85, 105);
            $pdf->Cell(48, $rowH, $pair[0], 1, 0, 'L', true);
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetTextColor(15, 23, 42);
            $pdf->Cell(90, $rowH, self::fit($pair[1], 52), 1, 0, 'L', true);
        }

        $boxH = max(count($rows) * $rowH, 52);
        $qrX = 154;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(11, 61, 110);
        $pdf->RoundedRect($qrX, $y0, 44, $boxH, 2.5, '1111', 'D');
        $style = [
            'border' => 0, 'vpadding' => 1, 'hpadding' => 1,
            'fgcolor' => [11, 61, 110], 'bgcolor' => [255, 255, 255],
            'module_width' => 1, 'module_height' => 1,
        ];
        $pdf->write2DBarcode(self::checkUrl($code), 'QRCODE,M', $qrX + 6, $y0 + 4, 32, 32, $style, 'N');
        $pdf->SetXY($qrX + 2, $y0 + 37);
        $pdf->SetFont('helvetica', 'B', 6.5);
        $pdf->SetTextColor(11, 61, 110);
        $pdf->MultiCell(40, 3.2, "Scannez pour ouvrir\nles détails du RDV", 0, 'C');

        $noteY = $y0 + $boxH + 8;
        $pdf->SetFillColor(255, 247, 237);
        $pdf->SetDrawColor(253, 186, 116);
        $pdf->RoundedRect(12, $noteY, 186, 22, 2.5, '1111', 'DF');
        $pdf->SetXY(16, $noteY + 3);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(154, 52, 18);
        $pdf->Cell(0, 5, 'LIEU DU RENDEZ-VOUS — À PRÉSENTER À L’ACCUEIL', 0, 1, 'L');
        $pdf->SetX(16);
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(120, 53, 15);
        $pdf->MultiCell(178, 4, '110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa. Tél. fixe : +243 84 444 4486. Imprimez ce document. Scannez le QR pour voir le statut en ligne.', 0, 'L');

        $pdf->SetFillColor(11, 61, 110);
        $pdf->Rect(0, 277, 210, 20, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 8.5);
        $pdf->SetXY(12, 280);
        $pdf->Cell(110, 5, 'Paisible Fly – Agency', 0, 0, 'L');
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(0, 5, '+243 84 444 4486', 0, 1, 'R');
        $pdf->SetX(12);
        $pdf->SetTextColor(203, 213, 225);
        $pdf->Cell(0, 5, '110, Av. Lokolela, Immeuble Voici l’homme, 2ème niveau – Kinshasa  ·  Document confidentiel', 0, 1, 'L');

        $pdf->Output($path, 'F');
    }
}
