<?php
/**
 * Générateur PDF — Accusé de réception Paisible Fly
 * Fond = templates/Accuse_de_reception.pdf (+ overlay texte / photo aux coordonnées mm).
 */

require_once dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf.php';

class PdfGenerator
{
    private $config;
    private $assetsDir;
    /** @var string[] */
    private $tempFiles = [];

    /** Chemin modèle relatif à public_html */
    public const TEMPLATE_NAME = 'Accuse_de_reception.pdf';

    public function __construct($config)
    {
        $this->config = $config;
        $this->assetsDir = $config['paths']['assets'] ?? (dirname(__DIR__) . '/assets');
    }

    public function __destruct()
    {
        foreach ($this->tempFiles as $tmp) {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public function generate($data, $photoPath, $dossierNumber)
    {
        $generatedDir = $this->config['paths']['generated'];
        if (!is_dir($generatedDir)) {
            mkdir($generatedDir, 0755, true);
        }

        // Vider le cache image (plus de PNG)
        $this->clearTemplateCache($generatedDir);

        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) ($data['nom_complet'] ?? 'candidat'));
        $filename = "accuse_{$dossierNumber}_{$safeName}.pdf";
        $outputPath = $generatedDir . '/' . $filename;

        $submittedAt = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));
        $templatePdf = $this->resolveTemplatePdf();

        $this->logPdf(
            'MODE=PDF_ONLY root=' . $this->rootPath()
            . ' | templatePdf=' . ($templatePdf ?: 'NON')
            . ' | fpdi=' . ($this->canUseFpdi($templatePdf) ? 'OUI' : 'NON')
        );

        if (!$templatePdf) {
            throw new RuntimeException(
                'Modele PDF introuvable. Placez Accuse_de_reception.pdf dans public_html/templates/'
            );
        }
        if (!$this->canUseFpdi($templatePdf)) {
            throw new RuntimeException(
                'FPDI introuvable. Uploadez le dossier public_html/vendor/setasign/fpdi/'
            );
        }

        try {
            $this->generateWithFpdi($outputPath, $templatePdf, $data, $dossierNumber, $submittedAt);
            $this->logPdf('OK FPDI + ' . basename($templatePdf) . ' (textes seuls, sans PNG, sans photo)');
        } catch (Throwable $e) {
            $this->logPdf('ECHEC FPDI: ' . $e->getMessage());
            throw new RuntimeException(
                'Impossible d\'utiliser Accuse_de_reception.pdf : ' . $e->getMessage()
                . ' — Verifiez que le PDF n\'est pas protege/compresse de facon incompatible, et que vendor/setasign/fpdi/ est complet.'
            );
        }

        if (!is_file($outputPath)) {
            throw new RuntimeException('Échec écriture PDF : ' . $outputPath);
        }

        $this->writeDossierMeta($generatedDir, $dossierNumber, $data, $submittedAt, $filename);
        $this->archiveCandidatureFolder($data, $photoPath, $dossierNumber, $outputPath);

        return $outputPath;
    }

    private function clearTemplateCache($generatedDir)
    {
        $dir = rtrim((string) $generatedDir, '/\\');
        foreach ([
            $dir . '/Accuse_de_reception_cache.jpg',
            $dir . '/Accuse_de_reception_cache.png',
            $dir . '/Accuse_de_reception_cache.jpeg',
        ] as $f) {
            if (is_file($f)) {
                @unlink($f);
                $this->logPdf('CACHE SUPPRIME: ' . basename($f));
            }
        }
    }

    private function logPdf($line)
    {
        $gen = (string) ($this->config['paths']['generated'] ?? ($this->rootPath() . '/generated'));
        if (!is_dir($gen)) {
            @mkdir($gen, 0755, true);
        }
        @file_put_contents(
            rtrim($gen, '/\\') . '/pdf-debug.log',
            '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    private function rootPath()
    {
        return (string) ($this->config['paths']['root']
            ?? dirname($this->config['paths']['generated'] ?? dirname(__DIR__)));
    }

    /**
     * @return string|null chemin absolu du PDF modèle
     */
    private function resolveTemplatePdf()
    {
        $root = rtrim($this->rootPath(), '/\\');
        $candidates = [
            $root . '/templates/' . self::TEMPLATE_NAME,
            $root . '/Templates/' . self::TEMPLATE_NAME,
            $root . '/' . self::TEMPLATE_NAME,
            dirname(__DIR__) . '/templates/' . self::TEMPLATE_NAME,
            dirname(__DIR__) . '/Templates/' . self::TEMPLATE_NAME,
        ];
        foreach ($candidates as $path) {
            if (is_file($path) && filesize($path) > 1000) {
                $this->logPdf('PDF MODELE: ' . $path);
                return $path;
            }
        }
        // Recherche souple
        foreach ([$root . '/templates', $root . '/Templates', dirname(__DIR__) . '/templates'] as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/*[Aa]ccuse*.pdf') ?: [] as $path) {
                if (is_file($path) && filesize($path) > 1000) {
                    $this->logPdf('PDF MODELE GLOB: ' . $path);
                    return $path;
                }
            }
        }
        $this->logPdf('PDF MODELE INTROUVABLE');
        return null;
    }

    private function canUseFpdi($templatePdf)
    {
        if (!$templatePdf || !is_file($templatePdf)) {
            return false;
        }
        $this->loadFpdi();
        return class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)
            || class_exists('\\setasign\\Fpdi\\Fpdi', false);
    }

    private function loadFpdi()
    {
        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)) {
            return;
        }
        $autoloads = [
            dirname(__DIR__) . '/vendor/setasign/fpdi/autoload.php',
            $this->rootPath() . '/vendor/setasign/fpdi/autoload.php',
            dirname(__DIR__) . '/vendor/setasign/fpdi/src/autoload.php',
            $this->rootPath() . '/vendor/autoload.php',
        ];
        foreach ($autoloads as $auto) {
            if (is_file($auto)) {
                require_once $auto;
            }
        }
    }

    /**
     * @deprecated conversion PDF désactivée (timeouts Hostinger). Utiliser JPG/PNG ou FPDI.
     */
    private function resolveTemplateBackground($templatePdf)
    {
        return $this->resolveTemplateImageOnly();
    }

    private function generateFallbackPlain($outputPath, array $data, $dossierNumber, DateTime $submittedAt)
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Paisible Fly Agency');
        $pdf->SetTitle('Accusé de Réception - ' . ($data['nom_complet'] ?? ''));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(0, 0, 210, 297, 'F');
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(26, 26, 26);
        $pdf->SetXY(10, 20);
        $pdf->Cell(190, 8, 'ACCUSE DE RECEPTION — Paisible Fly', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetTextColor(180, 40, 40);
        $pdf->SetXY(10, 32);
        $pdf->MultiCell(190, 5, "ATTENTION: modele graphique introuvable.\nPlacez le fichier Accuse_de_reception.png dans public_html/templates/", 0, 'C');
        $this->overlayFields($pdf, $data, $dossierNumber, $submittedAt);
        $pdf->Output($outputPath, 'F');
    }

    private function generateWithFpdi($outputPath, $templatePdf, array $data, $dossierNumber, DateTime $submittedAt)
    {
        $this->loadFpdi();
        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)) {
            $pdf = new \setasign\Fpdi\Tcpdf\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        } else {
            $pdf = new \setasign\Fpdi\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        }

        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Paisible Fly Agency');
        $pdf->SetTitle('Accusé de Réception - ' . ($data['nom_complet'] ?? ''));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);

        $pdf->setSourceFile($templatePdf);
        $tplId = $pdf->importPage(1);
        $size = $pdf->getTemplateSize($tplId);
        $pdf->AddPage($size['orientation'] ?? 'P', [$size['width'], $size['height']]);
        $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);

        $this->overlayFields($pdf, $data, $dossierNumber, $submittedAt);
        $pdf->Output($outputPath, 'F');
    }

    private function generateWithBackgroundImage($outputPath, $bgImage, array $data, $dossierNumber, DateTime $submittedAt)
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Paisible Fly Agency');
        $pdf->SetTitle('Accusé de Réception - ' . ($data['nom_complet'] ?? ''));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();

        $pdf->Image($bgImage, 0, 0, 210, 297, '', '', '', false, 300, '', false, false, 0, false);

        $this->overlayFields($pdf, $data, $dossierNumber, $submittedAt);
        $pdf->Output($outputPath, 'F');
    }

    /**
     * Superpose uniquement les infos texte (pas de photo) sur le modèle.
     */
    private function overlayFields($pdf, array $data, $dossierNumber, DateTime $submittedAt)
    {
        $pdf->SetTextColor(26, 26, 26);
        $pdf->SetFont('helvetica', 'B', 9.5);

        // Alignement soigné sur les lignes du modèle (X = 62 mm)
        $rows = [
            72.5  => (string) ($data['nom_complet'] ?? ''),
            79.0  => (string) ($data['email'] ?? ''),
            85.5  => (string) ($data['telephone'] ?? ''),
            92.0  => (string) ($data['programme'] ?? ''),
            98.5  => (string) ($data['filiere'] ?? ''),
            105.0 => (string) ($data['pourcentage'] ?? ''),
        ];
        foreach ($rows as $y => $value) {
            $pdf->SetXY(62, $y);
            $pdf->Cell(80, 4.2, $this->clipText($pdf, $value, 80), 0, 0, 'L', false, '', 0, false, 'T', 'M');
        }

        $pdf->SetTextColor(211, 47, 47);
        $pdf->SetFont('helvetica', 'B', 9.5);
        $pdf->SetXY(62, 111.5);
        $pdf->Cell(80, 4.2, (string) $dossierNumber, 0, 0, 'L', false, '', 0, false, 'T', 'M');

        $pdf->SetTextColor(26, 26, 26);
        $pdf->SetFont('helvetica', 'B', 9.5);
        $pdf->SetXY(158, 236);
        $pdf->Cell(45, 4.2, $submittedAt->format('d/m/Y'), 0, 0, 'L');
        $pdf->SetXY(158, 243.5);
        $pdf->Cell(45, 4.2, $submittedAt->format('H:i'), 0, 0, 'L');
    }

    private function clipText($pdf, $text, $maxWidthMm)
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
        if ($text === '') {
            return '';
        }
        while ($pdf->GetStringWidth($text) > $maxWidthMm && mb_strlen($text) > 3) {
            $text = mb_substr($text, 0, -1);
        }
        return $text;
    }

    /**
     * Place la photo dans le cadre sans distorsion (contain + centrage).
     */
    private function placeContainImage($pdf, $srcPath, $boxX, $boxY, $boxW, $boxH)
    {
        if (!$srcPath || !is_file($srcPath)) {
            return;
        }
        $ready = $this->ensureJpegOrPng($srcPath);
        if (!$ready) {
            return;
        }
        $info = @getimagesize($ready);
        if (!$info || empty($info[0]) || empty($info[1])) {
            $pdf->Image($ready, $boxX, $boxY, $boxW, $boxH, '', '', '', false, 300, '', false, false, 0, false);
            return;
        }
        $srcW = (float) $info[0];
        $srcH = (float) $info[1];
        $srcRatio = $srcW / $srcH;
        $boxRatio = $boxW / $boxH;

        if ($srcRatio > $boxRatio) {
            $drawW = $boxW;
            $drawH = $boxW / $srcRatio;
        } else {
            $drawH = $boxH;
            $drawW = $boxH * $srcRatio;
        }
        $x = $boxX + ($boxW - $drawW) / 2;
        $y = $boxY + ($boxH - $drawH) / 2;
        $pdf->Image($ready, $x, $y, $drawW, $drawH, '', '', '', false, 300, '', false, false, 0, false);
    }

    private function ensureJpegOrPng($path)
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if ($raw === false || strlen($raw) < 12) {
            return null;
        }
        if (strncmp($raw, "\xFF\xD8\xFF", 3) === 0 || strncmp($raw, "\x89PNG", 4) === 0) {
            return $path;
        }
        if (strncmp($raw, 'GIF8', 4) === 0 || (strncmp($raw, 'RIFF', 4) === 0 && substr($raw, 8, 4) === 'WEBP')) {
            $img = @imagecreatefromstring($raw);
            if (!$img) {
                return null;
            }
            $tmp = sys_get_temp_dir() . '/pf_pdf_' . bin2hex(random_bytes(6)) . '.jpg';
            imagejpeg($img, $tmp, 92);
            imagedestroy($img);
            $this->tempFiles[] = $tmp;
            return $tmp;
        }
        return null;
    }

    private function archiveCandidatureFolder(array $data, $photoPath, $dossierNumber, $pdfPath)
    {
        $root = $this->rootPath();
        $archiveFile = rtrim((string) $root, '/\\') . '/includes/CandidatureArchive.php';
        if (!is_file($archiveFile)) {
            $archiveFile = dirname(__DIR__) . '/includes/CandidatureArchive.php';
        }
        if (is_file($archiveFile)) {
            require_once $archiveFile;
        }

        $result = null;
        if (function_exists('archiveCandidatureComplete')) {
            $result = archiveCandidatureComplete(
                $root,
                $data,
                $dossierNumber,
                is_string($photoPath) ? $photoPath : '',
                $pdfPath
            );
        }

        if (empty($result['ok'])) {
            $base = is_dir($root . '/Candidatures')
                ? ($root . '/Candidatures')
                : ($root . '/candidatures');
            if (!is_dir($base)) {
                @mkdir($base, 0755, true);
            }
            $slug = preg_replace('/[^a-zA-Z0-9]+/', '_', (string) ($data['nom_complet'] ?? 'Candidat'));
            $slug = trim((string) $slug, '_') ?: 'Candidat';
            $safe = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $dossierNumber));
            $folder = $base . '/' . $slug . '_' . $safe;
            if (!is_dir($folder)) {
                @mkdir($folder, 0755, true);
            }
            $payload = [
                'Nom Complet'     => (string) ($data['nom_complet'] ?? ''),
                'E-Mail'          => (string) ($data['email'] ?? ''),
                'Téléphone'       => (string) ($data['telephone'] ?? ''),
                'Programme'       => (string) ($data['programme'] ?? ''),
                'Filière'         => (string) ($data['filiere'] ?? ''),
                'Pourcentage (%)' => (string) ($data['pourcentage'] ?? ''),
                'N° Dossier'      => $safe,
                '_meta' => [
                    'source'       => 'PdfGenerator',
                    'pdf_fichier'  => basename((string) $pdfPath),
                    'submitted_at' => date('c'),
                    'template'     => self::TEMPLATE_NAME,
                ],
            ];
            @file_put_contents(
                $folder . '/donnees_candidat.json',
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                LOCK_EX
            );
            if ($photoPath && is_file($photoPath)) {
                $ext = strtolower(pathinfo($photoPath, PATHINFO_EXTENSION)) ?: 'jpg';
                if ($ext === 'jpeg') {
                    $ext = 'jpg';
                }
                @copy($photoPath, $folder . '/' . $safe . '.' . $ext);
            }
            $result = ['ok' => true, 'folder' => $folder];
        }

        @file_put_contents(
            ($this->config['paths']['generated'] ?? $root . '/generated') . '/archive-debug.log',
            date('c') . ' PDF-TEMPLATE dossier=' . $dossierNumber
                . ' ok=' . (!empty($result['ok']) ? '1' : '0')
                . ' folder=' . ($result['folder'] ?? '')
                . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    private function writeDossierMeta($generatedDir, $dossierNumber, array $data, DateTime $submittedAt, $pdfFilename)
    {
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber));
        if ($safe === '') {
            return;
        }
        $pct = (int) preg_replace('/\D/', '', (string) ($data['pourcentage'] ?? '0'));
        $meta = [
            'dossier_number'   => $safe,
            'nom_complet'      => (string) ($data['nom_complet'] ?? ''),
            'email'            => strtolower(trim((string) ($data['email'] ?? ''))),
            'telephone'        => (string) ($data['telephone'] ?? ''),
            'programme'        => (string) ($data['programme'] ?? ''),
            'filiere'          => (string) ($data['filiere'] ?? ''),
            'pourcentage'      => $pct,
            'date_soumission'  => $submittedAt->format('d / m / Y'),
            'heure_soumission' => $submittedAt->format('H : i'),
            'submitted_at'     => $submittedAt->format('c'),
            'pdf_fichier'      => $pdfFilename,
            'pdf_template'     => self::TEMPLATE_NAME,
        ];
        $path = rtrim($generatedDir, '/\\') . '/meta_' . $safe . '.json';
        @file_put_contents(
            $path,
            json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }
}
