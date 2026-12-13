<?php
/**
 * Notification du Numéro Impôt — modèle : templates/Notification-Nif.pdf
 */
class PfNifNotificationPdf
{
    /**
     * @param array{
     *   nif:string,
     *   date_fr:string,
     *   date_line?:string,
     *   ref:string,
     *   nom_complet:string,
     *   adresse:string,
     *   code?:string
     * } $meta
     * @return string chemin absolu du PDF généré
     */
    public static function generate(array $meta, string $code): string
    {
        $dir = dirname(__DIR__) . '/generated/nif/notifications';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code));
        $out = $dir . '/' . $safe . '-notification.pdf';

        if (!self::loadTcpdf()) {
            throw new RuntimeException('TCPDF introuvable pour générer la notification NIF.');
        }

        $root = dirname(__DIR__);
        $tplDir = $root . '/templates';
        if (!is_dir($tplDir)) {
            @mkdir($tplDir, 0755, true);
        }

        /* Priorité : Notification-Nif.pdf (nouveau modèle) — JAMAIS l’ancien PNG */
        $tplPdf = self::resolveTemplatePdf($tplDir);
        if ($tplPdf === '') {
            throw new RuntimeException(
                'Modèle manquant : uploadez templates/Notification-Nif.pdf sur le serveur.'
            );
        }
        if (!self::loadFpdi()) {
            throw new RuntimeException(
                'FPDI/TCPDF introuvable : impossible d’utiliser Notification-Nif.pdf.'
            );
        }
        try {
            self::buildFromPdfTemplate($tplPdf, $meta, $out);
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Échec lecture du modèle ' . basename($tplPdf) . ' : ' . $e->getMessage()
                . ' — vérifiez que le PDF n’est pas protégé.',
                0,
                $e
            );
        }
        return $out;
    }

    /** Cherche Notification-Nif.pdf (et variantes) dans templates/. */
    private static function resolveTemplatePdf(string $tplDir): string
    {
        $preferred = [
            'Notification-Nif.pdf',
            'Notification-nif.pdf',
            'notification-nif.pdf',
            'NOTIFICATION-NIF.PDF',
            'Nif.pdf',
            'nif.pdf',
        ];
        foreach ($preferred as $name) {
            $path = $tplDir . '/' . $name;
            if (is_file($path) && filesize($path) > 500) {
                return $path;
            }
        }
        /* Scan insensible à la casse (Hostinger Linux) */
        foreach (glob($tplDir . '/*.{pdf,PDF}', GLOB_BRACE) ?: [] as $f) {
            $base = strtolower(basename((string) $f));
            if (preg_match('/^notification[-_]?nif\.pdf$/', $base)
                || preg_match('/^nif\.pdf$/', $base)) {
                return (string) $f;
            }
        }
        return '';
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

    private static function loadFpdi(): bool
    {
        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)) {
            return true;
        }
        foreach ([
            dirname(__DIR__) . '/vendor/setasign/autoload.php',
            dirname(__DIR__) . '/vendor/setasign/fpdi/autoload.php',
        ] as $auto) {
            if (is_file($auto)) {
                require_once $auto;
            }
        }
        return class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', true)
            || class_exists('\\setasign\\Fpdi\\Fpdi', true);
    }

    /** @param array<string,string> $meta */
    private static function buildFromPdfTemplate(string $tplPdf, array $meta, string $out): void
    {
        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)
            || class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', true)) {
            $pdf = new \setasign\Fpdi\Tcpdf\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        } else {
            $pdf = new \setasign\Fpdi\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        }
        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Paisible Fly – Agency');
        $pdf->SetTitle('Notification NIF');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);
        $pdf->setSourceFile($tplPdf);
        $tplId = $pdf->importPage(1);
        $size = $pdf->getTemplateSize($tplId);
        $pdf->AddPage($size['orientation'] ?? 'P', [$size['width'], $size['height']]);
        $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);
        self::overlay($pdf, $meta, (float) ($size['width'] ?? 210), (float) ($size['height'] ?? 297));
        $pdf->Output($out, 'F');
    }

    /** @param array<string,string> $meta */
    private static function buildFromImage(string $img, string $type, array $meta, string $out): void
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Paisible Fly – Agency');
        $pdf->SetTitle('Notification NIF');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->Image($img, 0, 0, 210, 297, $type, '', '', false, 300, '', false, false, 0, false);
        self::overlay($pdf, $meta, 210.0, 297.0);
        $pdf->Output($out, 'F');
    }

    /**
     * Positions calibrées (A4 mm). 1 cm = 10 mm.
     * @param array<string,string> $meta
     */
    private static function overlay($pdf, array $meta, float $pageW, float $pageH): void
    {
        $sx = $pageW / 210.0;
        $sy = $pageH / 297.0;
        $nif = trim((string) ($meta['nif'] ?? ''));
        $dateFr = trim((string) ($meta['date_fr'] ?? ''));
        $dateLine = trim((string) ($meta['date_line'] ?? ''));
        if ($dateLine === '') {
            $dateLine = 'Kinshasa, le ' . ($dateFr !== '' ? $dateFr : date('d/m/Y'));
        }
        $ref = trim((string) ($meta['ref'] ?? ''));
        $nom = trim((string) ($meta['nom_complet'] ?? ''));
        $adresse = trim((string) ($meta['adresse'] ?? ''));

        /* ——— Date : coin haut droit, texte complet, plus grand ——— */
        $dateY = 28.0;
        $dateX = 118.0;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(115 * $sx, 24 * $sy, 90 * $sx, 12 * $sy, 'F');
        $pdf->SetTextColor(20, 20, 20);
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY($dateX * $sx, $dateY * $sy);
        $pdf->Cell(85 * $sx, 6 * $sy, $dateLine, 0, 0, 'R');

        /* ——— Réf. : 1 cm sous la date, plus grand ——— */
        $refY = $dateY + 10.0;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(95 * $sx, ($refY - 1.5) * $sy, 110 * $sx, 8 * $sy, 'F');
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY(100 * $sx, $refY * $sy);
        $pdf->Cell(102 * $sx, 5.5 * $sy, $ref, 0, 0, 'R');

        /* ——— Objet : NIF +2 cm à droite (transparent, sans fond blanc) ——— */
        $objetX = 20.0 + 20.0; /* +2 cm depuis la base initiale */
        $objetY = 88.0;
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY($objetX * $sx, $objetY * $sy);
        $pdf->Cell(70 * $sx, 5.5 * $sy, $nif, 0, 0, 'L', false);

        /* ——— Nom + adresse : +1 cm gauche, plus haut, plus grand ——— */
        $nomX = 118.0 - 10.0;
        $nomY = 80.0;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(100 * $sx, 76 * $sy, 100 * $sx, 22 * $sy, 'F');
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY($nomX * $sx, $nomY * $sy);
        $pdf->MultiCell(90 * $sx, 5 * $sy, $nom, 0, 'L', false, 1);
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetX($nomX * $sx);
        $pdf->MultiCell(90 * $sx, 4.4 * $sy, $adresse, 0, 'L', false, 1);

        /* ——— NIF dans le paragraphe : +2 cm à gauche (transparent) ——— */
        $paraX = 118.0 - 20.0; /* −2 cm */
        $paraY = 131.8;
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY($paraX * $sx, $paraY * $sy);
        $pdf->Cell(80 * $sx, 5.5 * $sy, $nif, 0, 0, 'L', false);
    }
}
